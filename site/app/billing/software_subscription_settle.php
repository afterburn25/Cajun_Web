<?php
/** Authenticated recurring transaction reconciliation and invoice renewal. */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/billing/software_charge_guard.php';
require_once CWP_CODE_ROOT.'/app/billing/software_charge.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_fulfill.php';
require_once CWP_CODE_ROOT.'/app/billing/authorize_net_webhooks.php';
require_once CWP_CODE_ROOT.'/app/billing/software_payment_review.php';
require_once CWP_CODE_ROOT.'/app/billing/software_subscriptions.php';
require_once CWP_CODE_ROOT.'/app/billing/finance_subscription.php';
require_once CWP_CODE_ROOT.'/app/billing/finance_charge.php';
require_once CWP_CODE_ROOT.'/app/billing/finance_payment_review.php';
require_once CWP_CODE_ROOT.'/app/hosting/payments.php';

/** Compatibility wrapper retaining strict amount rejection in recurring settlement. */
function software_anet_cents(mixed $amount): int {
    $cents = software_charge_exact_cents($amount);
    if ($cents === null) throw new RuntimeException('Unrecognized gateway transaction amount.');
    return $cents;
}

/** Transaction details are fetched directly from Authorize.net after a signed notification. */
function software_subscription_settle(array $details,string $transactionId,string $account): string {
    if(!software_commerce_ready()||!ledger_ready())throw new RuntimeException('Payments not prepared.');
    unset($GLOBALS['cwp_settings']);
    $gateway=software_anet_settings();
    if(!hash_equals(software_subscription_account($gateway),$account)){
        throw new RuntimeException('The payment account changed before subscription settlement.');
    }
    $verified=software_anet_subscription_charge_details($details,$transactionId);
    if($gateway['mode']!=='production')return 'sandbox_verified';
    $id=$verified['subscription_id'];
    if(db()->inTransaction())throw new LogicException('Subscription settlement must own the transaction.');
    $notifyInvoice=null;$renewalReview=false;
    db()->beginTransaction();
    try{
        $sub=one('SELECT * FROM '.table('software_subscriptions').' WHERE gateway_subscription_id=? FOR UPDATE',[$id]);
        if(!$sub) {db()->commit();return 'unknown_subscription';}
        software_subscription_require_account($sub,$account);
        software_subscription_require_account($sub,software_subscription_account($gateway));
        $invoice=(int)$sub['invoice_id'];
        $previous=one('SELECT subscription_invoice_id FROM '.table('software_subscription_receipts').' WHERE gateway_transaction_id=? FOR UPDATE',[$transactionId]);
        if($previous){
            if((int)$previous['subscription_invoice_id']!==$invoice
                ||$verified['invoice_number']!==substr('CWP-'.$invoice,0,20)
                ||$verified['amount_cents']!==(int)$sub['amount_cents']){
                throw new RuntimeException('Subscription receipt does not match this payment.');
            }
            db()->commit();return 'replay';
        }
        $history=one('SELECT invoice_id,gateway_transaction_id FROM '.table('software_subscription_receipts').
            ' WHERE subscription_invoice_id=? ORDER BY id LIMIT 1 FOR UPDATE',[$invoice]);
        $phase=software_subscription_settlement_phase((string)$sub['status'],(bool)$history);
        if($phase===null){db()->commit();return 'subscription_not_settleable';}
        $order=one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
        $original=one('SELECT i.*,j.client_id,c.active,c.name AS client_name FROM '.table('studio_invoices').' i '.
            'JOIN '.table('studio_jobs').' j ON j.id=i.job_id JOIN '.table('studio_clients').' c ON c.id=j.client_id '.
            'WHERE i.id=? FOR UPDATE',[$invoice]);
        $term=[1=>'month',12=>'year'][(int)$sub['interval_months']]??null;
        if(!$order||!$term||$order['billing_term']!==$term||!$original
            ||(int)$sub['client_id']!==(int)$original['client_id']
            ||(int)$original['amount_cents']!==(int)$sub['amount_cents']
            ||$verified['amount_cents']!==(int)$sub['amount_cents']
            ||$verified['invoice_number']!==substr('CWP-'.$invoice,0,20)){
            throw new RuntimeException('Subscription owner, term, invoice or payment amount disagrees with gateway.');
        }
        software_payment_saved_quote($order,software_order_policy_snapshot($order),$original);
        $first=(bool)$phase['first'];
        if($first){
            $i=$original;$balance=ledger_balance($i);
            if($i['status']!=='issued'||$balance['paid_cents']!==0
                ||$balance['due_cents']!==(int)$sub['amount_cents']){
                throw new RuntimeException('First-period invoice changed before gateway confirmation.');
            }
            $invoiceId=(int)$i['id'];
        }else{
            // Verify the first settlement without treating later review activity as a new purchase.
            $payment=$history&&(int)$history['invoice_id']===$invoice
                ?one('SELECT invoice_hash FROM '.table('invoice_payments').' WHERE invoice_id=? AND external_hash=? AND kind=? AND method=?'.
                    ' AND client_id=? AND job_id=? AND amount_cents=? AND currency=? FOR UPDATE',
                    [$invoice,hash('sha256','authorize-net|'.$history['gateway_transaction_id']),'gateway','authorize_net',
                     $sub['client_id'],$original['job_id'],$sub['amount_cents'],'USD']):null;
            if(!$payment||!hash_equals((string)$payment['invoice_hash'],ledger_invoice_hash($original))){
                throw new RuntimeException('Renewal cannot verify the original gateway receipt.');
            }
            $grants=all('SELECT e.license_id,e.unit_number,e.license_type,e.expires_at,e.updates_until,l.customer_id,l.product_id,l.is_active,l.is_master'.
                ' FROM '.table('software_entitlements').' e JOIN '.table('website_licenses').' l ON l.id=e.license_id'.
                ' WHERE e.invoice_id=? ORDER BY e.unit_number FOR UPDATE',[$invoice]);
            if(count($grants)!==(int)$order['quantity'])throw new RuntimeException('Renewal entitlement history is incomplete.');
            foreach($grants as $index=>$grant){
                if((int)$grant['unit_number']!==$index+1||(int)$grant['customer_id']!==(int)$sub['client_id']
                    ||$grant['product_id']!==$order['sku']){
                    throw new RuntimeException('Renewal license does not match the original order.');
                }
            }
            $now=gmdate('Y-m-d H:i:s');$reference='SWR-'.strtoupper(bin2hex(random_bytes(6)));
            query('INSERT INTO '.table('studio_invoices').' (job_id,reference,title,amount_cents,currency,instructions,created_at) VALUES (?,?,?,?,?,?,?)',
                [$original['job_id'],$reference,'Software renewal · '.$original['title'],(int)$sub['amount_cents'],'USD',
                    'Verified recurring Authorize.net charge '.$transactionId,$now]);
            $invoiceId=(int)db()->lastInsertId();$i=ledger_invoice($invoiceId);
        }
        $ref=hash('sha256','authorize-net|'.$transactionId);
        $entry=ledger_insert($i,0,'gateway',(int)$sub['amount_cents'],'authorize_net',
            'Verified subscription transaction '.$transactionId,gmdate('Y-m-d'),null,null,$ref);
        query('UPDATE '.table('studio_invoices').' SET status=?,paid_note=?,paid_at=? WHERE id=?',
            ['paid','Verified gateway receipt '.$entry,gmdate('Y-m-d H:i:s'),$invoiceId]);
        query('INSERT INTO '.table('software_subscription_receipts').' (subscription_invoice_id,gateway_transaction_id,invoice_id,created_at) VALUES (?,?,?,?)',
            [$original['id'],$transactionId,$invoiceId,gmdate('Y-m-d H:i:s')]);
        $paidAt=software_subscription_gateway_time($details['transaction']['submitTimeUTC']??null);
        $clearHold=software_subscription_payment_can_clear_hold($sub,$paidAt);
        $lastPaidAt=$sub['billing_last_payment_at'];
        if($paidAt!==null&&($lastPaidAt===null||$paidAt>$lastPaidAt))$lastPaidAt=$paidAt;
        query('UPDATE '.table('software_subscriptions').' SET billing_access_hold=?,billing_access_hold_at=?,billing_last_payment_at=? WHERE id=?',
            [$clearHold?0:$sub['billing_access_hold'],$clearHold?null:$sub['billing_access_hold_at'],$lastPaidAt,$sub['id']]);
        if($first){
            query('INSERT INTO '.table('software_notices').' (invoice_id,client_id,status,created_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE invoice_id=invoice_id',
                [$invoiceId,$sub['client_id'],'pending',gmdate('Y-m-d H:i:s')]);
            $nextStatus=$clearHold?software_subscription_post_payment_status((string)$sub['status'],true,false):(string)$sub['status'];
            if($nextStatus!==(string)$sub['status']){
                query('UPDATE '.table('software_subscriptions').' SET status=? WHERE id=?',[$nextStatus,$sub['id']]);
                if($nextStatus==='active'&&in_array((string)$sub['status'],['payment_failed','billing_suspended'],true)){
                    license_audit(0,'subscription.billing.resume',
                        'Verified recurring transaction '.$transactionId.' restored billing for software invoice '.$original['id']);
                }
            }
            $notifyInvoice=$invoiceId;
        }else{
            $duration=(int)$sub['interval_months'];
            if(!in_array($duration,[1,12],true))throw new RuntimeException('Invalid subscription renewal interval.');
            foreach($grants as $g){
                $plan=software_subscription_renewal_grant_plan($g);
                if($plan['review'])$renewalReview=true;
                if(!$plan['extend'])throw new RuntimeException('Verified renewal plan refused paid-through extension.');
                $now=new DateTimeImmutable('now',new DateTimeZone('UTC'));
                $extended=software_subscription_extend_expiry((string)$g['expires_at'],$duration,$now);
                query('UPDATE '.table('software_entitlements').' SET expires_at=?,updates_until=? WHERE license_id=?',
                    [$extended,$extended,$g['license_id']]);
            }
            $nextStatus=$clearHold?software_subscription_post_payment_status((string)$sub['status'],false,$renewalReview):(string)$sub['status'];
            if($nextStatus!==(string)$sub['status']){
                query('UPDATE '.table('software_subscriptions').' SET status=? WHERE id=?',[$nextStatus,$sub['id']]);
            }
            if(!$clearHold){
                license_audit(0,'subscription.renewal.held',
                    'Verified recurring transaction '.$transactionId.' paid invoice '.$invoiceId.
                    ' and extended the entitlement, but the billing access hold remains in effect');
            }elseif($renewalReview){
                license_audit(0,'subscription.renewal.review',
                    'Verified recurring transaction '.$transactionId.' paid invoice '.$invoiceId.
                    ' and extended paid-through entitlement, but at least one software license remains manually suspended or revoked; owner review is required before access can resume');
            }else{
                if($nextStatus==='active'&&in_array((string)$sub['status'],['payment_failed','billing_suspended'],true)){
                    license_audit(0,'subscription.billing.resume',
                        'Verified recurring transaction '.$transactionId.' restored billing for software invoice '.$original['id']);
                }
                query('INSERT INTO '.table('software_notices').' (invoice_id,client_id,status,created_at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE invoice_id=invoice_id',
                    [$invoiceId,$sub['client_id'],'pending',gmdate('Y-m-d H:i:s')]);
                $notifyInvoice=$invoiceId;
            }
        }
        db()->commit();
    }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
    if($notifyInvoice!==null){
        try{
            if($first){
                license_fulfill_invoice($notifyInvoice);
            }else{
                require_once CWP_CODE_ROOT.'/app/licenses/software_notices.php';
                software_delivery_notice_send($notifyInvoice);
            }
        }catch(Throwable $e){report_error($e);}
    }
    if(!$clearHold)return 'payment_recorded_hold';
    return $first?'first_payment_recorded':($renewalReview?'renewal_recorded_review':'renewal_recorded');
}

/** Owner recovery for a verified recurring transaction whose webhook could not settle locally. */
function software_subscription_charge_reconcile(int $invoice,string $transactionId,#[\SensitiveParameter]string $password):string{
    if(support_current())throw new RuntimeException('Recurring payment reconciliation is unavailable during support access.');
    if(!software_commerce_ready()||!ledger_ready())throw new RuntimeException('Prepare software payments and billing first.');
    if($invoice<1||!preg_match('/^[0-9]{5,30}$/D',$transactionId)){
        throw new InvalidArgumentException('Enter the software invoice and verified recurring transaction ID.');
    }
    staff_require('staff.manage');
    staff_owner($password); // authenticate before gateway readback
    $sub=one('SELECT * FROM '.table('software_subscriptions').' WHERE invoice_id=?',[$invoice]);
    if(!$sub||$sub['gateway_subscription_id']===null){
        throw new RuntimeException('Reconcile the gateway subscription identity before reconciling its charges.');
    }
    $gateway=software_anet_settings();
    $account=software_subscription_account($gateway);
    software_subscription_require_account($sub,$account);
    $details=software_anet_execute('getTransactionDetailsRequest',['transId'=>$transactionId],$gateway);
    $verified=software_anet_subscription_charge_details($details,$transactionId);
    if((string)$verified['subscription_id']!==(string)$sub['gateway_subscription_id']
        ||(int)$verified['amount_cents']!==(int)$sub['amount_cents']
        ||(string)$verified['invoice_number']!==substr('CWP-'.$invoice,0,20)){
        throw new RuntimeException('Recurring transaction does not exactly match this software subscription invoice.');
    }
    if($gateway['mode']!=='production'){
        staff_locked(function()use($password,$invoice,$transactionId):void{
            $actor=staff_owner($password);
            license_audit((int)$actor['id'],'subscription.charge.reconcile.sandbox',
                'Sandbox recurring transaction '.$transactionId.' verified for software invoice '.$invoice.'; no paid transition');
        });
        return 'sandbox_verified';
    }
    staff_locked(function()use($password,$invoice,$transactionId):void{
        $actor=staff_owner($password);
        license_audit((int)$actor['id'],'subscription.charge.reconcile.begin',
            'Owner authorized recurring transaction reconciliation for software invoice '.$invoice.
            ' transaction '.$transactionId);
    });
    $state=software_subscription_settle($details,$transactionId,$account);
    try{
        staff_locked(function()use($password,$invoice,$transactionId,$state):void{
            $actor=staff_owner($password);
            license_audit((int)$actor['id'],'subscription.charge.reconcile',
                'Software invoice '.$invoice.' recurring transaction '.$transactionId.' reconciled as '.$state);
        });
    }catch(Throwable $auditError){report_error($auditError);}
    return $state;
}

/** Verify a sandbox capture against local state without mutating payment or entitlement records. */
function software_sandbox_capture_verify(array $details,string $transactionId,?string $account=null):string{
    if(!preg_match('/^[0-9]{5,30}$/D',$transactionId))throw new InvalidArgumentException('Invalid gateway transaction ID.');
    $tx=$details['transaction']??null;
    if(!is_array($tx))throw new RuntimeException('Sandbox transaction readback is invalid.');
    if(isset($tx['subscription']['id'])){
        $verified=software_anet_subscription_charge_details($details,$transactionId);
        $sub=one('SELECT * FROM '.table('software_subscriptions').
            ' WHERE gateway_subscription_id=?',[$verified['subscription_id']]);
        if(!$sub)return 'sandbox_subscription_unmatched';
        software_subscription_require_account($sub,$account??'');
        if((string)$sub['gateway_subscription_id']!==(string)$verified['subscription_id']
            ||(int)$sub['amount_cents']!==(int)$verified['amount_cents']
            ||(string)$verified['invoice_number']!==substr('CWP-'.(int)$sub['invoice_id'],0,20)){
            throw new RuntimeException('Sandbox recurring transaction does not match local subscription state.');
        }
        return 'sandbox_subscription_verified';
    }
    $invoiceNumber=(string)($tx['order']['invoiceNumber']??'');
    if(!preg_match('/^CWP-([1-9][0-9]{0,14})$/D',$invoiceNumber,$match))return 'sandbox_payment_unmatched';
    $invoice=(int)$match[1];
    $charge=one('SELECT amount_cents,transaction_id FROM '.table('software_charges').' WHERE invoice_id=?',[$invoice]);
    if(!$charge)return 'sandbox_payment_unmatched';
    if($charge['transaction_id']!==null&&!hash_equals((string)$charge['transaction_id'],$transactionId)){
        throw new RuntimeException('Sandbox transaction disagrees with retained local transaction identity.');
    }
    if(!software_charge_confirmed($details,$transactionId,$invoice,(int)$charge['amount_cents'])){
        throw new RuntimeException('Sandbox one-time transaction does not exactly match local invoice and amount.');
    }
    return 'sandbox_payment_verified';
}

function authorize_net_webhook_gateway():array{
    $available=[];
    try{$available[]=software_anet_settings();}catch(RuntimeException){}
    try{if(hosting_payments_ready())$available[]=hosting_anet_settings();}catch(RuntimeException){}
    if(!$available)throw new RuntimeException('No enabled Authorize.Net product gateway matches this endpoint.');
    $first=$available[0];$account=gateway_receipt_account_hash($first['login']);
    foreach($available as $gateway)if($gateway['mode']!==$first['mode']||!hash_equals($account,gateway_receipt_account_hash($gateway['login'])))throw new RuntimeException('Enabled product gateways use different Authorize.Net accounts or environments. Use a single webhook identity.');
    return $first;
}
/** Preserve the product revision while the shared endpoint retains one signing identity. */
function authorize_net_webhook_hosting_gateway(array $transport):?array{
    try{$hosting=hosting_payments_ready()?hosting_anet_settings():null;}catch(RuntimeException){return null;}
    if($hosting===null||$hosting['mode']!==$transport['mode']||!hash_equals(gateway_receipt_account_hash($hosting['login']),gateway_receipt_account_hash($transport['login'])))return null;
    return $hosting;
}
function software_webhook_process(string $raw,string $signature):string{
    $gateway=authorize_net_webhook_gateway();
    $hostingGateway=authorize_net_webhook_hosting_gateway($gateway);
    $execute=fn(string $method,array $request):array=>authorize_net_execute_configured('Webhook',$method,$request,$gateway);
    require_once CWP_CODE_ROOT.'/app/billing/payments.php';
    $secret=one('SELECT credentials FROM '.table('payment_gateways').' WHERE environment=?',[$gateway['mode']]);
    if(!$secret)throw new RuntimeException('Gateway credentials missing.');
    $keys=payments_unseal($gateway['mode'],$secret['credentials']);
    if(!hash_equals((string)$gateway['login'],(string)$keys['api_login_id'])
        ||!hash_equals((string)$gateway['key'],(string)$keys['transaction_key'])
        ||!software_anet_signature_matches($raw,$signature,(string)$keys['signature_key'])){
        throw new InvalidArgumentException('Invalid webhook signature.');
    }
    $event=software_anet_event_details($raw);
    if($gateway['mode']==='sandbox'){
        if(in_array($event['type'],[
            'net.authorize.payment.refund.created',
            'net.authorize.payment.void.created'
        ],true)){
            if(($event['entity']??'')!=='transaction')throw new InvalidArgumentException('Invalid payment event entity.');
            $txId=$event['resource_id'];
            if(!preg_match('/^[0-9]{5,30}$/D',$txId))throw new InvalidArgumentException('Invalid gateway transaction ID.');
            $details=$execute('getTransactionDetailsRequest',['transId'=>$txId]);
            $hosting=$hostingGateway===null?'hosting_reversal_unmatched':hosting_payment_webhook_reversal_review($details,$txId,$event['type'],$event['event_id'],$hostingGateway);
            if($hosting!=='hosting_reversal_unmatched')return $hosting;
            $finance=license_finance_payment_reversal_review($details,$txId,$event['type']);
            if($finance!=='finance_reversal_unmatched')return $finance;
            software_anet_reversal_details($details,$txId,$event['type']);
            return 'sandbox_reversal_verified';
        }
        if(str_starts_with($event['type'],'net.authorize.customer.subscription.')){
            $subscriptionId=software_anet_subscription_event_id($event);
            if(license_finance_subscription_known_gateway_id($subscriptionId)){
                return 'sandbox_finance_subscription_event';
            }
            return 'sandbox_subscription_event';
        }
        if(in_array($event['type'],[
            'net.authorize.payment.authcapture.created',
            'net.authorize.payment.priorAuthCapture.created',
            'net.authorize.payment.capture.created'
        ],true)){
            if(($event['entity']??'')!=='transaction')throw new InvalidArgumentException('Invalid payment event entity.');
            $txId=$event['resource_id'];
            if(!preg_match('/^[0-9]{5,30}$/D',$txId))throw new InvalidArgumentException('Invalid gateway transaction ID.');
            $details=$execute('getTransactionDetailsRequest',['transId'=>$txId]);
            if(isset($details['transaction']['subscription']['id'])){
                $sid=(string)$details['transaction']['subscription']['id'];
                if(license_finance_subscription_known_gateway_id($sid)){
                    return license_finance_subscription_settle($details,$txId);
                }
            }else{
                $hosting=$hostingGateway===null?'hosting_payment_unmatched':hosting_payment_webhook_capture_review($details,$txId,$hostingGateway);
                if($hosting!=='hosting_payment_unmatched')return $hosting;
                $finance=license_finance_charge_webhook_review($details,$txId);
                if($finance!=='finance_payment_unmatched')return $finance;
            }
            return software_sandbox_capture_verify($details,$txId,software_subscription_account($gateway));
        }
        return 'sandbox_event';
    }

    if(in_array($event['type'],[
        'net.authorize.payment.refund.created',
        'net.authorize.payment.void.created'
    ],true)){
        if(($event['entity']??'')!=='transaction')throw new InvalidArgumentException('Invalid payment event entity.');
        $txId=$event['resource_id'];
        if(!preg_match('/^[0-9]{5,30}$/D',$txId))throw new InvalidArgumentException('Invalid gateway transaction ID.');
        $details=$execute('getTransactionDetailsRequest',['transId'=>$txId]);
        $hosting=$hostingGateway===null?'hosting_reversal_unmatched':hosting_payment_webhook_reversal_review($details,$txId,$event['type'],$event['event_id'],$hostingGateway);
        if($hosting!=='hosting_reversal_unmatched')return $hosting;
        $finance=license_finance_payment_reversal_review($details,$txId,$event['type']);
        if($finance!=='finance_reversal_unmatched')return $finance;
        return software_payment_reversal_review($details,$txId,$event['type']);
    }

    if(str_starts_with($event['type'],'net.authorize.customer.subscription.')){
        $subscriptionId=software_anet_subscription_event_id($event);
        if(license_finance_subscription_known_gateway_id($subscriptionId)){
            return license_finance_subscription_lifecycle_review($event['type'],$subscriptionId);
        }
        return software_subscription_lifecycle_review($event['type'],$subscriptionId,software_subscription_account($gateway),$event['event_id'],$event['event_date']);
    }

    if(!in_array($event['type'],[
        'net.authorize.payment.authcapture.created',
        'net.authorize.payment.priorAuthCapture.created',
        'net.authorize.payment.capture.created'
    ],true))return 'ignored';
    if(($event['entity']??'')!=='transaction')throw new InvalidArgumentException('Invalid payment event entity.');
    $txId=$event['resource_id'];
    if(!preg_match('/^[0-9]{5,30}$/D',$txId))throw new InvalidArgumentException('Invalid gateway transaction ID.');
    $details=$execute('getTransactionDetailsRequest',['transId'=>$txId]);
    if(isset($details['transaction']['subscription']['id'])){
        $sid=(string)$details['transaction']['subscription']['id'];
        if(license_finance_subscription_known_gateway_id($sid)){
            return license_finance_subscription_settle($details,$txId);
        }
        return software_subscription_settle($details,$txId,software_subscription_account($gateway));
    }
    $hosting=$hostingGateway===null?'hosting_payment_unmatched':hosting_payment_webhook_capture_review($details,$txId,$hostingGateway);
    if($hosting!=='hosting_payment_unmatched')return $hosting;
    $finance=license_finance_charge_webhook_review($details,$txId);
    if($finance!=='finance_payment_unmatched')return $finance;
    return software_charge_capture_webhook_review($details,$txId);
}

<?php
/** Owner-reviewed recovery from a retained schedule or original receipt, using read-only merchant lookups. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/app/billing/software_subscription_settle.php';

function software_subscription_original_receipt(int $invoice,string $sid,string $tx):array {
    if(!db()->inTransaction())throw new LogicException('Original receipt review requires a transaction.');
    $sub=one('SELECT * FROM '.table('software_subscriptions').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
    if(!$sub||$sub['gateway_account_sha256']!==null||$sub['gateway_subscription_id']!==$sid
        ||!in_array($sub['status'],['active','payment_failed','billing_suspended','cancelled','cancelling'],true)
        ||($sub['status']==='cancelling'&&$sub['billing_closed_at']!==null)){
        throw new \AdminCorrectiveException('Only a previously linked, unbound subscription with paid history can be reviewed.');
    }
    $order=one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
    $i=one('SELECT i.*,j.client_id FROM '.table('studio_invoices').' i JOIN '.table('studio_jobs').' j ON j.id=i.job_id WHERE i.id=? FOR UPDATE',[$invoice]);
    $receipt=one('SELECT * FROM '.table('software_subscription_receipts').' WHERE subscription_invoice_id=? ORDER BY id LIMIT 1 FOR UPDATE',[$invoice]);
    $entries=all('SELECT * FROM '.table('invoice_payments').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
    $amount=(int)$sub['amount_cents'];$client=(int)$sub['client_id'];
    $term=[1=>'month',12=>'year'][(int)$sub['interval_months']]??null;
    if(!$term||!$order||$order['billing_term']!==$term||(int)$order['client_id']!==$client
        ||!$i||(int)$i['client_id']!==$client||$i['status']!=='paid'||$i['currency']!=='USD'||(int)$i['amount_cents']!==$amount
        ||!$receipt||(int)$receipt['invoice_id']!==$invoice||$receipt['gateway_transaction_id']!==$tx
        ||count($entries)!==1||$entries[0]['kind']!=='gateway'||$entries[0]['method']!=='authorize_net'
        ||(int)$entries[0]['client_id']!==$client||(int)$entries[0]['job_id']!==(int)$i['job_id']
        ||$amount<1||(int)$entries[0]['amount_cents']!==$amount||$entries[0]['currency']!=='USD'
        ||$entries[0]['external_hash']!==hash('sha256','authorize-net|'.$tx)||ledger_balance($i)['paid_cents']!==$amount
        ||software_subscription_has_review($invoice)){
        throw new \AdminCorrectiveException('The original subscription, paid invoice and unreversed gateway receipt must agree.');
    }
    software_payment_saved_quote($order,software_order_policy_snapshot($order),$i);
    return compact('sub','order','i','receipt','entries');
}

function software_subscription_unpaid_enrollment(int $invoice,string $sid,string $tx):array {
    if(!db()->inTransaction())throw new LogicException('Enrollment review requires a transaction.');
    $sub=one('SELECT * FROM '.table('software_subscriptions').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
    // A failed or suspended first payment must retain its original hold and audit evidence.
    // An ambiguous attempt also needs independent production first-payment evidence.
    if(!$sub||$sub['gateway_account_sha256']!==null||$sub['gateway_subscription_id']!==$sid
        ||!in_array($sub['status'],['pending_first_payment','creating','review','payment_failed','billing_suspended','cancelling'],true)
        ||($tx===''&&in_array($sub['status'],['creating','review','cancelling'],true))||$sub['billing_closed_at']!==null){
        throw new \AdminCorrectiveException('Check the retained subscription reference and original production enrollment. Uncertain attempts require the first settled transaction.');
    }
    $event=null;
    if(in_array($sub['status'],['payment_failed','billing_suspended'],true)){
        $kind=$sub['status']==='payment_failed'?'failed':'suspended';
        $detail='Software invoice '.$invoice.' gateway subscription '.$sid.' event net.authorize.customer.subscription.'.$kind.' -> '.$sub['status'];
        $event=one('SELECT id FROM '.table('audit').' WHERE action=? AND BINARY detail=? ORDER BY id LIMIT 1 FOR UPDATE',
            ['license.subscription.lifecycle',$detail]);
        if(!$event&&$kind==='suspended'){
            $event=one('SELECT id FROM '.table('audit').' WHERE action=? AND BINARY detail IN (?,?) ORDER BY id LIMIT 1 FOR UPDATE',[
                'license.subscription.enroll.reconcile',
                'Software invoice '.$invoice.' reconciled finalized subscription '.$sid.' from local pending_first_payment to billing_suspended after gateway suspended',
                'Software invoice '.$invoice.' reconciled finalized subscription '.$sid.' from local payment_failed to billing_suspended after gateway suspended',
            ]);
        }
        if((int)$sub['billing_access_hold']!==1||(!$event&&$tx==='')){
            throw new \AdminCorrectiveException('Restore the original billing hold and failure history or verify the first settled transaction with the hold intact.');
        }
    }
    $order=one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
    $i=one('SELECT i.*,j.client_id FROM '.table('studio_invoices').' i JOIN '.table('studio_jobs').' j ON j.id=i.job_id WHERE i.id=? FOR UPDATE',[$invoice]);
    $term=[1=>'month',12=>'year'][(int)$sub['interval_months']]??null;
    $amount=(int)$sub['amount_cents'];
    if(!$term||!$order||!$i||$order['billing_term']!==$term||(int)$order['client_id']!==(int)$sub['client_id']
        ||$i['status']!=='issued'||$amount<1||(int)$i['amount_cents']!==$amount||ledger_balance($i)['due_cents']!==$amount
        ||one('SELECT id FROM '.table('invoice_payments').' WHERE invoice_id=? FOR UPDATE',[$invoice])
        ||one('SELECT invoice_id FROM '.table('software_subscription_receipts').' WHERE subscription_invoice_id=? OR invoice_id=? FOR UPDATE',[$invoice,$invoice])
        ||software_subscription_has_review($invoice)){
        throw new \AdminCorrectiveException('Review the original unpaid order, invoice and account history before linking.');
    }
    software_payment_saved_quote($order,software_order_policy_snapshot($order),$i);
    if($tx!==''){
        if(one('SELECT invoice_id FROM '.table('software_subscription_receipts').' WHERE gateway_transaction_id=? FOR UPDATE',[$tx])
            ||one('SELECT invoice_id FROM '.table('invoice_payments').' WHERE external_hash=? FOR UPDATE',[hash('sha256','authorize-net|'.$tx)])){
            throw new \AdminCorrectiveException('This payment has already been recorded.');
        }
        foreach(['software_payment_reversals','software_payment_disputes'] as $name){
            if(one('SELECT id FROM '.table($name).' WHERE original_transaction_id=? FOR UPDATE',[$tx])){
                throw new \AdminCorrectiveException('Review the first payment dispute or reversal before linking.');
            }
        }
    }
    return compact('sub','order','i','event');
}

function software_subscription_verify_original(int $invoice,string $sid,string $tx,bool $unpaid=false):void {
    if(support_current())throw new \AdminCorrectiveException('Merchant verification is unavailable during support access.');
    if($invoice<1||!preg_match('/^[0-9]{1,25}$/D',$sid)||(!($unpaid&&$tx==='')&&!preg_match('/^[0-9]{5,30}$/D',$tx))){
        throw new InvalidArgumentException('Enter the original invoice, subscription and transaction identifiers.');
    }
    $owner=staff_owner('');
    $ownerId=$owner['id'];$version=$owner['auth_version'];
    if(!ledger_ready())throw new \AdminCorrectiveException('Open Invoice payments and review the ledger setup and backup requirements before verifying the original merchant.');
    if(!software_commerce_ready()||!software_subscription_binding_ready()){
        throw new \AdminCorrectiveException('Prepare the software subscription and ledger records first.');
    }
    $snapshot=fn()=>$unpaid?software_subscription_unpaid_enrollment($invoice,$sid,$tx):software_subscription_original_receipt($invoice,$sid,$tx);
    $before=staff_transaction($snapshot);
    $sub=$before['sub'];
    unset($GLOBALS['cwp_settings']);
    $gateway=software_anet_settings();
    if($gateway['mode']!=='production')throw new \AdminCorrectiveException('Only an original production receipt can establish the merchant account.');
    $account=software_subscription_account($gateway);
    $amount=(int)$sub['amount_cents'];
    if($tx!==''){
        $details=software_anet_execute('getTransactionDetailsRequest',['transId'=>$tx],$gateway);
        $charge=software_anet_subscription_charge_details($details,$tx);
        $t=$details['transaction'];
        if((($unpaid||$sub['status']==='cancelling')&&!in_array($t['subscription']['payNum']??null,[1,'1'],true))
            ||(!is_string($t['subscription']['id'])&&!is_int($t['subscription']['id']))
            ||(!is_string($t['transId'])&&!is_int($t['transId']))
                ||$charge['subscription_id']!==$sid||$charge['invoice_number']!=='CWP-'.$invoice||$charge['amount_cents']!==$amount
            ||$charge['transaction_status']!=='settledSuccessfully'||($t['transactionType']??'')!=='authCaptureTransaction'
            ||software_charge_exact_cents($t['settleAmount']??null)!==$amount
            ||(array_key_exists('currencyCode',$t)&&$t['currencyCode']!=='USD')){
            throw new \AdminCorrectiveException('The gateway must confirm the exact original settled subscription payment.');
        }
    }
    $arb=software_anet_execute('ARBGetSubscriptionRequest',['subscriptionId'=>$sid,'includeTransactions'=>false],$gateway);
    $created=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$sub['created_at'],new DateTimeZone('UTC'));
    $start=$arb['subscription']['paymentSchedule']['startDate']??null;
    if(!$created||$created->format('Y-m-d H:i:s')!==$sub['created_at']
        ||!in_array($start,[$created->modify('+2 days')->format('Y-m-d'),$created->modify('+3 days')->format('Y-m-d')],true)
        ||(string)($arb['subscription']['id']??$sid)!==$sid||(string)($arb['subscriptionId']??$sid)!==$sid){
        throw new \AdminCorrectiveException('The gateway subscription or enrollment window differs from the original.');
    }
    if($sub['status']==='cancelling'){
        foreach([$arb,$arb['subscription']] as $record){
            foreach(['subscriptionId','id'] as $key){
                if(!array_key_exists($key,$record))continue;
                $value=$record[$key];
                if((!is_string($value)&&!is_int($value))||(string)$value!==$sid){
                    throw new \AdminCorrectiveException('The gateway returned a different subscription reference.');
                }
            }
        }
    }
    software_anet_subscription_profile_details($arb,$sid,$invoice,$amount,(int)$sub['interval_months'],$start);
    staff_locked(fn()=>staff_transaction(function()use($ownerId,$version,$invoice,$sid,$tx,$before,$account,$gateway,$snapshot,$unpaid):void{
        unset($GLOBALS['cwp_settings']);
        $actor=staff_owner('');
        if($actor['id']!==$ownerId||$actor['auth_version']!==$version
            ||support_current()||$snapshot()!==$before||software_anet_settings()!==$gateway){
            throw new \AdminCorrectiveException('Owner, subscription or merchant details changed during verification.');
        }
        $changed=query('UPDATE '.table('software_subscriptions').' SET gateway_account_sha256=? WHERE id=? AND gateway_account_sha256 IS NULL',[$account,$before['sub']['id']]);
        if($changed->rowCount()!==1)throw new \AdminCorrectiveException('Subscription account changed. Review it again.');
        license_audit((int)$actor['id'],'subscription.account.verify','Original merchant verified for software invoice '.$invoice.' subscription '.$sid.($unpaid?' before local settlement':'').' receipt '.($tx===''?'pending':$tx));
    }));
}

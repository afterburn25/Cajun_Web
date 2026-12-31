<?php
/** Gateway charge fences: never issue a second charge after an uncertain result. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/app/billing/software_orders.php';
require_once CWP_CODE_ROOT.'/app/billing/ledger.php';
require_once CWP_CODE_ROOT.'/app/billing/authorize_net_client.php';
require_once CWP_CODE_ROOT.'/app/billing/authorize_net_contract.php';

/**
 * Lock the current invoice and project before reserving either kind of payment.
 * The customer's saved quote controls the obligation, even if future prices change.
 * Do not apply this check to a gateway result already in flight.
 */
function software_payment_obligation(array $order,array $policy):array{
    if(!db()->inTransaction())throw new LogicException('Software payment requires the reservation transaction.');
    $invoice=one('SELECT i.*,j.client_id,c.active,c.name AS client_name FROM '.table('studio_invoices').' i '.
        'JOIN '.table('studio_jobs').' j ON j.id=i.job_id JOIN '.table('studio_clients').' c ON c.id=j.client_id '.
        'WHERE i.id=? FOR UPDATE',[$order['invoice_id']]);
    return software_payment_review_details($order,$policy,$invoice,true);
}

/** Validate the historical obligation without applying today's catalog or account eligibility. */
function software_payment_saved_quote(array $order,array $policy,?array $invoice):array{
    $quote=json_decode($order['snapshot'],true,24,JSON_THROW_ON_ERROR);
    $error='Software order and invoice details no longer match. Review the original purchase before payment.';
    $integer=static function(mixed $value)use($error):int{
        if(is_int($value)&&$value>=0)return $value;
        if(is_string($value)&&preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/',$value)&&(string)(int)$value===$value)return (int)$value;
        throw new RuntimeException($error);
    };
    if(!$invoice||!is_array($quote)||(int)$invoice['id']!==(int)$order['invoice_id']
        ||!in_array($order['billing_term'],['once','month','year'],true)
        ||(int)$invoice['client_id']!==(int)$order['client_id']
        ||$invoice['currency']!=='USD'||($quote['currency']??null)!=='USD'
        ||($quote['sku']??null)!==$order['sku']||($quote['term']??null)!==$order['billing_term']
        ||$integer($quote['id']??null)!==(int)$order['product_id']
        ||($quote['title']??null)!==$invoice['title']){
        throw new RuntimeException($error);
    }
    $unit=$integer($quote['amount_cents']??null);
    $setup=$integer($quote['setup_cents']??null);
    $quantity=$integer($quote['quantity']??null);
    $total=$integer($quote['total_cents']??null);
    $revision=$integer($quote['revision']??null);
    $recurring=$order['billing_term']!=='once';
    if($quantity<1||$quantity>25||$quantity!==(int)$order['quantity']||$revision<1
        ||$unit<1||$unit>99999999||$setup>99999999||($recurring&&$setup!==0)
        ||$total!==$unit*$quantity+$setup||$total>99999999||$total!==(int)$invoice['amount_cents']){
        throw new RuntimeException($error);
    }
    // Before policy snapshots, checkout hashed exactly six values. Never apply
    // that format to a policy-bearing order or infer it from a failed hash.
    $request=[(int)$order['client_id'],(int)$order['product_id'],$revision,$quantity,$order['domain'],$recurring];
    if(array_key_exists('software_policy',$quote)){
        // Internal callers can omit the optional policy revision.
        $matches=false;
        foreach([$policy['revision'],null] as $policyRevision){
            $hash=hash('sha256',json_encode([...$request,$policyRevision],JSON_THROW_ON_ERROR));
            if(hash_equals($order['request_hash'],$hash))$matches=true;
        }
    }else{
        $matches=!array_key_exists('software_edition_rules',$quote)
            &&hash_equals($order['request_hash'],hash('sha256',json_encode($request,JSON_THROW_ON_ERROR)));
    }
    if(!$matches)throw new RuntimeException($error);
    return $quote;
}

/** Read-only portal preflight. Reservation independently repeats this with locked rows. */
function software_payment_review_details(array $order,array $policy,?array $invoice,bool $lock=false):array{
    if(!$invoice||(int)$invoice['active']!==1){
        throw new RuntimeException('Software order and invoice details no longer match. Review the original purchase before payment.');
    }
    $quote=software_payment_saved_quote($order,$policy,$invoice);
    $recurring=$order['billing_term']!=='once';
    $rules=software_product_model_entitlement_rules_for_product((int)$order['product_id'],false,$lock);
    if($rules!==null||isset($quote['software_edition_rules'])||array_key_exists('software_package',$quote)){
        // Older normalized invoices without a package pin require a fresh review.
        if(!$rules||!software_order_edition_eligible($rules,$policy,$quote)
            ||$rules!==software_order_edition_rules_snapshot($order)
            ||($quote['software_package']??null)!==software_order_package($quote,$lock)){
            throw new RuntimeException('Software edition or installer changed. Review the offer before payment.');
        }
    }
    if($recurring){
        software_order_check_subscription((int)$order['client_id'],(int)$order['product_id'],
            $quote['software_package']['group_id']??null,$order['domain'],(int)$order['invoice_id'],$lock);
    }
    return $invoice;
}

function software_charge_prepare(int $invoice,int $clientId,string $requestKey):int{
    if(!software_commerce_ready()||!ledger_ready())throw new RuntimeException('Software checkout is not prepared.');
    if(!preg_match('/^[a-f0-9]{64}$/D',$requestKey))throw new InvalidArgumentException('Invalid checkout request.');
    if(db()->inTransaction())throw new LogicException('Charge preparation requires its own transaction.');
    db()->beginTransaction();
    try{
        software_current_client($clientId);
        $order=one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=? AND client_id=? FOR UPDATE',[$invoice,$clientId]);
        if(!$order)throw new InvalidArgumentException('Order does not belong to this customer.');
        if($order['billing_term']!=='once')throw new RuntimeException('Recurring plans must use subscription checkout, not a single-payment charge.');
        $policy=software_order_policy_snapshot($order);
        if(!software_dependencies_satisfied($clientId,$policy['dependency_skus'])){
            throw new RuntimeException('Required software dependencies are no longer licensed. Review the order before charging.');
        }
        $i=software_payment_obligation($order,$policy);$balance=ledger_balance($i);
        if($i['status']!=='issued'||$balance['paid_cents']!==0||$balance['due_cents']!==(int)$i['amount_cents'])
            throw new RuntimeException('Payment amount or invoice state changed. Reload.');
        $existing=one('SELECT * FROM '.table('software_charges').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
        $now=gmdate('Y-m-d H:i:s');
        if($existing){
            if((int)$existing['client_id']!==$clientId||(int)$existing['amount_cents']!==(int)$i['amount_cents']){
                throw new RuntimeException('The prior charge does not match this purchase. Reconcile it before retrying.');
            }
            if(!in_array($existing['status'],['declined','sandbox_test'],true)){
                throw new RuntimeException('A gateway attempt already exists. Its outcome must be reconciled before another charge.');
            }
            query('UPDATE '.table('software_charges').' SET status=?,request_key=?,transaction_id=NULL,updated_at=? WHERE id=?',
                ['processing',$requestKey,$now,$existing['id']]);
        }else{
            query('INSERT INTO '.table('software_charges').' (invoice_id,client_id,amount_cents,status,request_key,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
                [$invoice,$clientId,$i['amount_cents'],'processing',$requestKey,$now,$now]);
        }
        query('INSERT INTO '.table('software_charge_attempts').' (invoice_id,request_key,amount_cents,status,created_at,updated_at) VALUES (?,?,?,?,?,?)',
            [$invoice,$requestKey,$i['amount_cents'],'processing',$now,$now]);
        db()->commit();return (int)$i['amount_cents'];
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function software_charge_mark(int $invoice,string $state,?string $transactionId=null):void{
    if(!in_array($state,['declined','uncertain','review','sandbox_test'],true))throw new InvalidArgumentException('Unsupported payment outcome.');
    if(db()->inTransaction())throw new LogicException('Charge outcome marking must own the transaction.');
    db()->beginTransaction();
    try{
        $charge=one('SELECT * FROM '.table('software_charges').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
        if(!$charge||$charge['status']!=='processing'){db()->commit();return;}
        $now=gmdate('Y-m-d H:i:s');
        query('UPDATE '.table('software_charge_attempts').' SET status=?,transaction_id=?,updated_at=? WHERE request_key=? AND status=?',
            [$state,$transactionId,$now,$charge['request_key'],'processing']);
        query('UPDATE '.table('software_charges').' SET status=?,transaction_id=?,updated_at=? WHERE id=?',
            [$state,$transactionId,$now,$charge['id']]);
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}

/** Defensive readback: gateway approved response is verified against invoice and payment rail. */
function software_charge_confirmed(array $details,string $transactionId,int $invoice,int $cents):bool{
    return software_anet_one_time_charge_confirmed($details,$transactionId,$invoice,$cents);
}

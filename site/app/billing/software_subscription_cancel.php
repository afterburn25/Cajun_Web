<?php
/** Client-owned ARB cancellation, independent from paid-up license access. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/app/billing/software_charge_guard.php';

function software_subscription_cancel_locked(int $subscriptionId,int $clientId,int $invoice,array $expected):array{
    if(!db()->inTransaction())throw new LogicException('Cancellation identity requires a transaction.');
    if($subscriptionId<1||$clientId<1||$invoice<1)throw new InvalidArgumentException('Invalid subscription cancellation identity.');
    $sub=one('SELECT s.*,o.created_at AS order_created_at,o.billing_term FROM '.table('software_subscriptions').' s JOIN '.table('software_orders').' o ON o.invoice_id=s.invoice_id WHERE s.id=? AND s.invoice_id=? AND s.client_id=? AND o.client_id=? FOR UPDATE',
        [$subscriptionId,$invoice,$clientId,$clientId]);
    if(!$sub)throw new RuntimeException('Subscription cancellation ownership is inconsistent.');
    foreach(['id','client_id','invoice_id','gateway_subscription_id','gateway_account_sha256','amount_cents',
        'interval_months','created_at','consented_at','order_created_at','billing_term'] as $field){
        if(!array_key_exists($field,$expected)||!array_key_exists($field,$sub)||$sub[$field]!==$expected[$field]){
            throw new RuntimeException('Subscription cancellation enrollment changed.');
        }
    }
    return $sub;
}

function software_subscription_cancel_mark_review(array $expected):string{
    if(db()->inTransaction())throw new LogicException('Subscription cancellation review owns its transaction.');
    db()->beginTransaction();
    try{
        $current=software_subscription_cancel_locked((int)$expected['id'],(int)$expected['client_id'],(int)$expected['invoice_id'],$expected);
        if($current['status']==='cancelling'){
            query('UPDATE '.table('software_subscriptions').' SET status=? WHERE id=? AND status=?',
                ['review',$current['id'],'cancelling']);
        }
        db()->commit();
        return $current['status']==='cancelled'?'cancelled':'review';
    }catch(Throwable $e){
        if(db()->inTransaction())db()->rollBack();
        report_error($e);
        return 'review';
    }
}

function software_subscription_cancel_finalize(int $subscriptionId,int $clientId,int $invoice,array $expected):string{
    if(support_current())throw new RuntimeException('Subscription cancellation unavailable during support access.');
    if(db()->inTransaction())throw new LogicException('Subscription cancellation finalization owns its transaction.');
    db()->beginTransaction();
    try{
        $sub=software_subscription_cancel_locked($subscriptionId,$clientId,$invoice,$expected);
        if($sub['status']==='cancelling'){
            query('UPDATE '.table('software_subscriptions').' SET status=?,billing_closed_at=COALESCE(billing_closed_at,UTC_TIMESTAMP(6)) WHERE id=?',
                ['cancelled',$subscriptionId]);
            $sub['status']='cancelled';
        }
        if($sub['status']!=='cancelled'){
            license_audit($clientId,'subscription.cancel.review',
                'Gateway confirmed cancellation but subscription '.$subscriptionId.' changed state concurrently; owner review retained');
            db()->commit();return 'review';
        }
        license_audit($clientId,'subscription.cancel',
            'Cancelled recurring subscription '.$subscriptionId.' for invoice '.$invoice);
        db()->commit();return 'cancelled';
    }catch(Throwable $e){
        if(db()->inTransaction())db()->rollBack();
        throw $e;
    }
}

function software_subscription_cancel(array $client,int $invoice):string{
    if(support_current()||!software_commerce_ready())throw new RuntimeException('Subscription cancellation unavailable.');
    if(db()->inTransaction())throw new LogicException('Subscription cancellation owns its transaction.');
    try{
        $gateway=software_anet_settings();
    }catch(RuntimeException $e){
        // Configuration belongs to the merchant. No cancellation was dispatched.
        $ref=report_error($e);
        throw new RuntimeException('We could not confirm cancellation. Renewals may continue. Contact billing with reference '.$ref.'.');
    }
    db()->beginTransaction();
    try{
        software_current_client((int)$client['id']);
        $sub=one('SELECT s.*,o.created_at AS order_created_at,o.billing_term FROM '.table('software_subscriptions').' s JOIN '.table('software_orders').' o ON o.invoice_id=s.invoice_id WHERE s.invoice_id=? AND s.client_id=? AND o.client_id=? FOR UPDATE',
            [$invoice,(int)$client['id'],(int)$client['id']]);
        if(!$sub)throw new RuntimeException('This subscription does not belong to you.');
        if(!in_array($sub['status'],['active','payment_failed','billing_suspended','pending_first_payment','sandbox_test'],true)){
            db()->commit();return 'not_active';
        }
        if(!is_string($sub['gateway_subscription_id'])||!preg_match('/^[0-9]{1,25}$/D',$sub['gateway_subscription_id'])){
            throw new RuntimeException('Gateway subscription is not verified.');
        }
        software_subscription_require_account($sub,software_subscription_account($gateway));
        query('UPDATE '.table('software_subscriptions').' SET status=? WHERE id=?',
            ['cancelling',$sub['id']]);
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    try{
        $id=$sub['gateway_subscription_id'];
        $mode=$sub['status']==='sandbox_test'?'sandbox':'production';
        $months=match($sub['billing_term']){'month'=>1,'year'=>12,default=>0};
        if($gateway['mode']!==$mode||$months===0||$months!==(int)$sub['interval_months']){
            throw new RuntimeException('Subscription environment or billing term needs review.');
        }
        // Both reads must identify the same enrollment, even across the UTC day boundary.
        $read=static function()use($gateway,$id,$sub,$invoice):array{
            $details=software_anet_execute('ARBGetSubscriptionRequest',[
                'subscriptionId'=>$id,'includeTransactions'=>false
            ],$gateway);
            foreach(['id','subscriptionId'] as $key){
                if(!array_key_exists($key,$details['subscription']??[]))continue;
                $returned=$details['subscription'][$key];
                if((!is_string($returned)&&!is_int($returned))||(string)$returned!==$id){
                    throw new RuntimeException('Unexpected gateway subscription identity.');
                }
            }
            $gatewayStart=(string)($details['subscription']['paymentSchedule']['startDate']??'');
            $created=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$sub['created_at'],new DateTimeZone('UTC'));
            $errors=DateTimeImmutable::getLastErrors();
            if($created===false||($errors!==false&&($errors['warning_count']||$errors['error_count']))){
                throw new RuntimeException('Local subscription creation timestamp is invalid.');
            }
            $allowedStarts=[
                $created->modify('+2 days')->format('Y-m-d'),
                $created->modify('+3 days')->format('Y-m-d'),
            ];
            if(!in_array($gatewayStart,$allowedStarts,true)){
                throw new RuntimeException('Gateway subscription start date is outside the original enrollment window.');
            }
            $profile=software_anet_subscription_profile_details(
                $details,(string)$sub['gateway_subscription_id'],$invoice,(int)$sub['amount_cents'],
                (int)$sub['interval_months'],$gatewayStart
            );
            return [$profile['status'],$gatewayStart];
        };
        [$state,$start]=$read();
        if($state==='canceled'){
            return software_subscription_cancel_finalize((int)$sub['id'],(int)$client['id'],$invoice,$sub);
        }
        if(!in_array($state,['active','suspended'],true)){
            return software_subscription_cancel_mark_review($sub);
        }
        // The gateway read may outlive a session, order edit or webhook.
        db()->beginTransaction();
        try{
            software_current_client((int)$client['id']);
            $current=software_subscription_cancel_locked((int)$sub['id'],(int)$client['id'],$invoice,$sub);
            if($current['status']!=='cancelling')throw new RuntimeException('Cancellation reservation changed.');
            db()->commit();
        }catch(Throwable $e){
            if(db()->inTransaction())db()->rollBack();
            throw $e;
        }
        $response=software_anet_execute('ARBCancelSubscriptionRequest',['subscriptionId'=>$id],$gateway);
        if(($response['messages']['resultCode']??'')==='Ok'&&$read()===['canceled',$start]){
            return software_subscription_cancel_finalize((int)$sub['id'],(int)$client['id'],$invoice,$sub);
        }
        return software_subscription_cancel_mark_review($sub);
    }catch(Throwable $e){
        $state=software_subscription_cancel_mark_review($sub);
        report_error($e);
        return $state;
    }
}

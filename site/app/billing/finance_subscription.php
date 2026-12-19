<?php
/** Finite Authorize.Net recurring enrollment and settlement for signed website financing. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/database/migrations/license_finance_gateway_migrate.php';
require_once CWP_CODE_ROOT.'/app/billing/finance_authorize_net.php';
require_once CWP_CODE_ROOT.'/app/licenses/finance_installments.php';
require_once CWP_CODE_ROOT.'/app/billing/finance_recovery.php';

function license_finance_subscription_contract(array $offer):array{
    $terms=license_finance_offer_terms($offer);
    return license_financing_subscription_contract((string)$terms['cadence'],(int)$terms['installment_amount_cents'],
        (int)$offer['installments'],(string)$terms['anchor'],0,gmdate('Y-m-d'));
}
function license_finance_subscription_replacement_contract(array $offer):array{
    if(!db()->inTransaction()){
        return staff_locked(fn()=>staff_transaction(fn()=>license_finance_subscription_replacement_contract(
            license_finance_offer_row((string)$offer['id'],null,true))));
    }
    if((string)($offer['status']??'')!=='signed')throw new AdminCorrectiveException('Finance agreement must be signed first.');
    license_finance_recovery_offer_clear((string)$offer['id']);
    $schedule=recurring_billing_row((string)$offer['schedule_id']);
    $doc=recurring_billing_validate($schedule);
    $terms=\CajunWebPro\Foundation\RecurringBilling\RecurringBillingTerms::fromArray($doc->data()['terms']);
    $installments=(int)$offer['installments'];
    if($installments<1||$installments>360)throw new RuntimeException('Signed installment count is invalid.');
    $offset=null;
    for($period=0;$period<$installments;$period++){
        $map=one('SELECT * FROM '.table('recurring_billing_invoices').' WHERE schedule_id=? AND period_index=?',
            [$offer['schedule_id'],$period]);
        if(!$map){$offset??=$period;continue;}
        license_finance_recovery_invoice_clear((int)$map['invoice_id']);
        $validated=recurring_billing_invoice_validate($map,$doc);
        $invoice=ledger_invoice((int)$validated['id']);
        if(recurring_billing_invoice_snapshot($invoice)!==recurring_billing_invoice_snapshot($validated)){
            throw new RuntimeException('Financing replacement invoice ledger ownership changed.');
        }
        $balance=ledger_balance($invoice);
        if($invoice['status']==='paid'&&(int)$balance['due_cents']===0){
            if($offset!==null)throw new AdminCorrectiveException('A later financing installment already has payment. Reconcile the remaining schedule before restoring automatic billing.');
            continue;
        }
        if($invoice['status']!=='issued'||(int)$balance['paid_cents']!==0||(int)$balance['revision']!==0
            ||(int)$balance['due_cents']!==(int)$invoice['amount_cents']){
            throw new AdminCorrectiveException('A remaining financing installment has payment history. Reconcile it before restoring automatic billing.');
        }
        $offset??=$period;
    }
    if($offset===null)throw new AdminCorrectiveException('All signed financing installments are already paid.');
    $period=$terms->period($offset);$start=(string)$period['start'];
    if($start<=gmdate('Y-m-d')){
        throw new AdminCorrectiveException('Pay every currently due financing installment before restoring automatic billing.');
    }
    // The original anchor is normally in the past after catch-up. Validate the
    // next unpaid signed period instead of applying initial-enrollment timing.
    $signed=license_finance_offer_terms($offer);
    return license_financing_subscription_contract((string)$signed['cadence'],(int)$signed['installment_amount_cents'],
        $installments,$start,$offset,gmdate('Y-m-d'));
}
function license_finance_subscription_history_row(string $gatewayId):?array{
    if(!preg_match('/^[0-9]{1,25}$/D',$gatewayId))return null;
    $row=one('SELECT * FROM '.table('license_finance_subscription_history').' WHERE gateway_subscription_id=?',[$gatewayId]);
    return $row?:null;
}
function license_finance_subscription_known_gateway_id(string $gatewayId):bool{
    if(!license_finance_gateway_ready()||!preg_match('/^[0-9]{1,25}$/D',$gatewayId))return false;
    return (bool)one('SELECT id FROM '.table('license_finance_subscriptions').' WHERE gateway_subscription_id=?',[$gatewayId])
        ||(bool)one('SELECT id FROM '.table('license_finance_subscription_history').' WHERE gateway_subscription_id=?',[$gatewayId])
        ||(license_finance_recovery_ready()&&(bool)one('SELECT id FROM '.table('license_finance_replacement_attempts').' WHERE gateway_subscription_id=?',[$gatewayId]));
}

function license_finance_subscription_row(string $offerId,bool $lock=false):?array{
    if(!license_finance_gateway_ready())return null;
    $row=one('SELECT * FROM '.table('license_finance_subscriptions').' WHERE offer_id=?'.($lock?' FOR UPDATE':''),[$offerId]);
    return $row?:null;
}
function license_finance_subscription_mark_review(string $offerId,?string $gatewayId=null,bool $retirementRequired=false):void{
    if(!license_finance_gateway_ready())return;
    staff_locked(fn()=>staff_transaction(function()use($offerId,$gatewayId,$retirementRequired):void{
        $row=license_finance_subscription_row($offerId,true);if(!$row)return;
        if($gatewayId!==null){
            if(!preg_match('/^[0-9]{1,25}$/D',$gatewayId))throw new InvalidArgumentException('Invalid financing subscription identity.');
            if($row['gateway_subscription_id']===null)query('UPDATE '.table('license_finance_subscriptions').' SET gateway_subscription_id=? WHERE id=?',[$gatewayId,$row['id']]);
            elseif((string)$row['gateway_subscription_id']!==$gatewayId)throw new RuntimeException('Financing subscription already retains a different gateway identity.');
        }
        if(!in_array((string)$row['status'],['active','cancelled','paid_off','sandbox_test','retirement_pending'],true)){
            // A finalization rollback must not turn a known obsolete candidate
            // into ordinary established-ID review and lose its cancellation.
            $state=$retirementRequired&&$gatewayId!==null?'retirement_pending':'review';
            query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',[$state,gmdate('Y-m-d H:i:s'),$row['id']]);
        }
    }));
}
function license_finance_subscription_finalize(string $offerId,string $gatewayId,array $contract,array $profiles,string $state,
    #[\SensitiveParameter]?string $ownerPassword=null):string{
    if(!preg_match('/^[0-9]{1,25}$/D',$gatewayId)||!in_array($state,['pending_first_payment','sandbox_test','retirement_pending'],true)){
        throw new InvalidArgumentException('Invalid financed subscription finalization.');
    }
    $result=staff_locked(fn()=>staff_transaction(function()use($offerId,$gatewayId,$contract,$profiles,$state,$ownerPassword):string{
        if($ownerPassword!==null)staff_owner($ownerPassword);
        $row=license_finance_subscription_row($offerId,true);
        if(!$row)throw new RuntimeException('Financing subscription reservation disappeared.');
        if($row['gateway_subscription_id']!==null&&(string)$row['gateway_subscription_id']!==$gatewayId){
            throw new RuntimeException('Financing subscription retains a different gateway identity.');
        }
        if(!in_array((string)$row['status'],['creating','review'],true)){
            if((string)$row['status']===$state&&(string)$row['gateway_subscription_id']===$gatewayId)return $state;
            throw new RuntimeException('Financing subscription state changed before finalization.');
        }
        $initialAttempt=$row['gateway_subscription_id']===null||(string)$row['status']==='creating';
        $other=one('SELECT offer_id FROM '.table('license_finance_subscriptions').' WHERE gateway_subscription_id=? AND offer_id<>? FOR UPDATE',[$gatewayId,$offerId]);
        if($other)throw new RuntimeException('Gateway financing subscription is already assigned to another agreement.');
        $offer=license_finance_offer_row($offerId,null,true);
        if(license_finance_subscription_payoff_due($offer,true))$state='review';
        elseif($initialAttempt){
            // Receipts can commit after reservation while provider I/O is in
            // flight. Recheck every covered installment before accepting a new
            // full contract. Existing established-ID reconciliation is separate.
            try{license_finance_subscription_enrollment_offer($offerId,null,true,$state==='sandbox_test');}
            catch(RuntimeException){$state='retirement_pending';}
        }
        query('UPDATE '.table('license_finance_subscriptions').' SET gateway_subscription_id=?,customer_profile_id=?,payment_profile_id=?,interval_months=?,amount_cents=?,total_occurrences=?,period_offset=?,start_date=?,status=?,updated_at=? WHERE id=?',
            [$gatewayId,$profiles['customer_profile_id']??'', $profiles['payment_profile_id']??'',$contract['months'],$contract['amount_cents'],$contract['occurrences'],
             (int)($contract['period_offset']??0),$contract['start_date'],$state,gmdate('Y-m-d H:i:s'),$row['id']]);
        license_audit(0,'financing.subscription.created','Finance agreement '.$offerId.' gateway subscription '.$gatewayId.' state '.$state);
        return $state;
    }));
    // Retain the external identity before any cancellation request. A failed
    // cancellation must never roll back the reservation or the recorded payoff.
    if($result==='retirement_pending')return license_finance_subscription_replacement_retire($offerId,$ownerPassword);
    return $result==='review'?license_finance_subscription_payoff_retire($offerId,$ownerPassword):$result;
}
/** Permanent payoff or a fully verified ledger, including payment-before-sync races. */
function license_finance_subscription_payoff_due(array $offer,bool $lock=false):bool{
    if(!db()->inTransaction()){
        return staff_locked(fn()=>staff_transaction(fn()=>license_finance_subscription_payoff_due(
            license_finance_offer_row((string)$offer['id'],null,true),true)));
    }
    $plan=one('SELECT f.*,l.customer_id AS client_id,j.client_id AS project_client_id FROM '.table('license_financing').
        ' f JOIN '.table('website_licenses').' l ON l.id=f.license_id JOIN '.table('studio_jobs').' j ON j.id=? WHERE f.license_id=?'.($lock?' FOR UPDATE':''),
        [$offer['job_id'],$offer['license_id']]);
    $terms=license_finance_offer_terms($offer);
    if(!$plan||(string)$offer['status']!=='signed'||(int)$plan['client_id']!==(int)$offer['client_id']
        ||(int)$plan['project_client_id']!==(int)$offer['client_id']||(string)$plan['schedule_id']!==(string)$offer['schedule_id']
        ||(int)$plan['installments']!==(int)$offer['installments']||!hash_equals((string)$plan['terms_sha256'],(string)$terms['schedule_terms_sha256'])){
        throw new RuntimeException('Financing payoff ownership or signed schedule changed.');
    }
    if($plan['paid_off_at']!==null){
        if((string)$plan['state']!=='paid_off')throw new RuntimeException('Paid-off financing state is inconsistent.');
        return true;
    }
    if(!license_finance_offer_initial_paid($offer))return false;
    [, $schedule]=license_financing_schedule($plan);
    $evaluation=license_financing_evaluate(license_financing_periods($plan,$schedule),(int)$plan['installments'],(int)$plan['grace_days'],gmdate('Y-m-d'));
    return $evaluation['state']==='paid_off';
}
/** Retire only the retained subscription for a verified paid-off agreement. */
function license_finance_subscription_payoff_retire(string $offerId,#[\SensitiveParameter]?string $ownerPassword=null):string{
    if(!license_finance_gateway_ready())return 'not_prepared';
    try{
        $reserved=staff_locked(fn()=>staff_transaction(function()use($offerId,$ownerPassword):?array{
            if($ownerPassword!==null)staff_owner($ownerPassword);
            $row=license_finance_subscription_row($offerId,true);
            if(!$row)return null;
            $offer=license_finance_offer_row($offerId,null,true);
            if(!license_finance_subscription_payoff_due($offer,true))return null;
            // Enrollment may still be in flight. Its finalizer retains the ID
            // and checks the ledger again; do not invalidate its reservation.
            if($row['gateway_subscription_id']===null)return null;
            $row['status']='review';$row['updated_at']=gmdate('Y-m-d H:i:s');
            query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',
                [$row['status'],$row['updated_at'],$row['id']]);
            return $row;
        }));
        if($reserved===null)return 'review';
        // A disabled or unprepared gateway cannot verify terminal state; the
        // reserved review status is retried once gateway settings return.
        try{$settings=license_finance_recovery_subscription_settings($reserved);}catch(Throwable){return 'review';}
        $terminal=license_finance_anet_retire_paid_off_subscription($offerId,$reserved,
            fn(string $method,array $request):array=>license_finance_anet_execute($method,$request,$settings));
        return staff_locked(fn()=>staff_transaction(function()use($offerId,$reserved,$terminal,$ownerPassword):string{
            if($ownerPassword!==null)staff_owner($ownerPassword);
            $row=license_finance_subscription_row($offerId,true);
            // Readback is useful only for the same retained identity/contract.
            if($row!==$reserved)throw new RuntimeException('Financing subscription changed during payoff retirement.');
            $offer=license_finance_offer_row($offerId,null,true);
            if(!license_finance_subscription_payoff_due($offer,true))throw new RuntimeException('Financing payoff changed during retirement.');
            $attempt=license_finance_recovery_open($offerId,true);
            if($attempt&&(string)$attempt['old_gateway_subscription_id']===(string)$row['gateway_subscription_id']){
                // Payoff retires the known predecessor, not an unresolved create.
                query('UPDATE '.table('license_finance_replacement_attempts').' SET predecessor_terminal_status=?,retirement_required=1,updated_at=? WHERE id=?',
                    [$terminal,gmdate('Y-m-d H:i:s'),$attempt['id']]);
                license_audit(0,'financing.replacement.payoff.pending','Finance agreement '.$offerId.' predecessor verified '.$terminal.'; successor reservation '.$attempt['id'].' still requires recovery');
                return 'review';
            }
            query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',
                ['paid_off',gmdate('Y-m-d H:i:s'),$row['id']]);
            license_audit(0,'financing.subscription.payoff.retired',
                'Finance agreement '.$offerId.' paid-off gateway subscription '.$row['gateway_subscription_id'].' verified '.$terminal);
            return 'paid_off';
        }));
    }catch(Throwable $e){report_error($e);return 'review';}
}
/** Sandbox observations never pay an invoice, but may exercise the matching profile enrollment. */
function license_finance_subscription_sandbox_initial(array $offer):bool{
    if(license_finance_anet_settings()['mode']!=='sandbox'||!ledger_ready()||$offer['activation_invoice_id']===null)return false;
    $invoice=ledger_invoice((int)$offer['activation_invoice_id']);$balance=ledger_balance($invoice);
    if($invoice['status']!=='issued'||(int)$balance['paid_cents']!==0||(int)$balance['revision']!==0)return false;
    $charge=one('SELECT c.*,a.invoice_id AS attempt_invoice,a.amount_cents AS attempt_amount,a.status AS attempt_status,a.transaction_id AS attempt_transaction FROM '.table('license_finance_charges').
        ' c JOIN '.table('license_finance_charge_attempts').' a ON a.request_key=c.request_key WHERE c.invoice_id=?'.(db()->inTransaction()?' FOR UPDATE':''),[$invoice['id']]);
    return $charge&&(string)$charge['offer_id']===(string)$offer['id']
        &&(int)$charge['amount_cents']===(int)$offer['initial_payment_cents']
        &&(int)$charge['attempt_invoice']===(int)$invoice['id']&&(int)$charge['attempt_amount']===(int)$charge['amount_cents']
        &&$charge['status']==='sandbox_test'&&$charge['attempt_status']==='sandbox_test'
        &&preg_match('/^[0-9]{5,30}$/D',(string)$charge['transaction_id'])===1
        &&hash_equals((string)$charge['transaction_id'],(string)$charge['attempt_transaction']);
}
/** Read-only admission; locked admission also checks authoritative installment balances. */
function license_finance_subscription_enrollment_offer(string $offerId,?int $clientId=null,bool $lock=false,bool $sandboxProfile=false):array{
    if(!license_finance_gateway_ready())throw new AdminCorrectiveException('Prepare financing gateway storage first.');
    if(support_current()||array_key_exists('support',$_GET))throw new AdminCorrectiveException('Financing enrollment is unavailable during support access.');
    if($clientId!==null)service_plans_current_client($clientId);
    $offer=license_finance_offer_row($offerId,$clientId,$lock);
    $clientId=(int)$offer['client_id'];
    $client=one('SELECT active FROM '.table('studio_clients').' WHERE id=?'.($lock?' FOR UPDATE':''),[$clientId]);
    if(!$client||(int)$client['active']!==1)throw new AdminCorrectiveException('Financing customer is unavailable.');
    if(!license_finance_offer_initial_paid($offer)&&(!$sandboxProfile||!license_finance_subscription_sandbox_initial($offer))){
        throw new AdminCorrectiveException('Complete the signed agreement initial payment first.');
    }
    $plan=one('SELECT f.*,l.customer_id AS client_id,j.client_id AS project_client_id FROM '.table('license_financing').
        ' f JOIN '.table('website_licenses').' l ON l.id=f.license_id JOIN '.table('studio_jobs').' j ON j.id=? WHERE f.license_id=?'.($lock?' FOR UPDATE':''),
        [$offer['job_id'],$offer['license_id']]);
    $terms=license_finance_offer_terms($offer);
    if(!$plan||(int)$plan['client_id']!==$clientId||(int)$plan['project_client_id']!==$clientId
        ||(string)$plan['schedule_id']!==(string)$offer['schedule_id']||(int)$plan['installments']!==(int)$offer['installments']
        ||!hash_equals((string)$plan['terms_sha256'],(string)$terms['schedule_terms_sha256'])){
        throw new RuntimeException('Financing enrollment ownership or schedule changed.');
    }
    if($plan['paid_off_at']!==null||(string)$plan['state']==='paid_off')throw new AdminCorrectiveException('Paid-off financing cannot enroll more automatic installments.');
    if(!in_array((string)$plan['state'],['pending_initial','active','grace'],true))throw new AdminCorrectiveException('Review financing access before enrolling automatic installments.');
    [, $schedule]=license_financing_schedule($plan);
    if($schedule->phase()!=='running')throw new AdminCorrectiveException('The signed financing schedule is no longer running.');
    if($lock){
        if(!db()->inTransaction()||!ledger_ready())throw new RuntimeException('Financing installment ledger is unavailable.');
        license_finance_recovery_offer_clear($offerId);
        // Payment commits before best-effort state synchronization. Never infer
        // an unpaid obligation from the projected financing state alone.
        $periods=license_financing_periods($plan,$schedule);
        $evaluation=license_financing_evaluate($periods,(int)$offer['installments'],(int)$terms['grace_days'],gmdate('Y-m-d'));
        if(!in_array($evaluation['state'],['active','grace'],true))throw new AdminCorrectiveException('Review current financing installment balances before automatic enrollment.');
        $maps=all('SELECT invoice_id FROM '.table('recurring_billing_invoices').' WHERE schedule_id=? AND period_index<? ORDER BY period_index FOR UPDATE',[$offer['schedule_id'],(int)$offer['installments']]);
        foreach($maps as $map){
            // A zero ledger balance does not resolve an already admitted charge.
            license_finance_recovery_invoice_clear((int)$map['invoice_id']);
            $invoice=ledger_invoice((int)$map['invoice_id']);$balance=ledger_balance($invoice);
            // Initial enrollment schedules every signed period. Any existing
            // partial/full receipt needs reconciliation, never another full ARB.
            if($invoice['status']!=='issued'||(int)$balance['paid_cents']!==0)throw new AdminCorrectiveException('Existing installment payments require review before automatic enrollment.');
        }
    }
    return $offer;
}
function license_finance_subscription_reserve(array $offer,array $contract,array $profiles,?int $clientId=null):void{
    staff_locked(fn()=>staff_transaction(function()use($offer,$contract,$profiles,$clientId):void{
        $current=license_finance_subscription_enrollment_offer((string)$offer['id'],$clientId,true,$clientId===null);
        if(!hash_equals((string)$current['terms_sha256'],(string)$offer['terms_sha256'])
            ||license_finance_subscription_contract($current)!==$contract){
            throw new AdminCorrectiveException('Financing enrollment changed. Review the current agreement.');
        }
        $existing=license_finance_subscription_row((string)$offer['id'],true);
        if($existing){
            if(in_array((string)$existing['status'],['creating','review'],true))throw new AdminCorrectiveException('A financing subscription attempt already exists and must be reconciled.');
            throw new AdminCorrectiveException('This finance agreement already has a recurring payment subscription.');
        }
        $now=gmdate('Y-m-d H:i:s');
        query('INSERT INTO '.table('license_finance_subscriptions').' (offer_id,gateway_subscription_id,customer_profile_id,payment_profile_id,interval_months,amount_cents,total_occurrences,period_offset,replacement_count,start_date,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$offer['id'],null,$profiles['customer_profile_id']??'',$profiles['payment_profile_id']??'',$contract['months'],$contract['amount_cents'],$contract['occurrences'],
             (int)($contract['period_offset']??0),0,$contract['start_date'],'creating',$now,$now]);
    }));
}
function license_finance_subscription_create_profile(string $offerId,array $profiles):string{
    if(!license_finance_gateway_ready())throw new AdminCorrectiveException('Prepare financing gateway storage first.');
    if(!preg_match('/^[0-9]{1,20}$/D',(string)($profiles['customer_profile_id']??''))
        ||!preg_match('/^[0-9]{1,20}$/D',(string)($profiles['payment_profile_id']??''))){
        throw new InvalidArgumentException('Verified customer payment profile is required.');
    }
    $offer=license_finance_subscription_enrollment_offer($offerId,null,false,true);
    $contract=license_finance_subscription_contract($offer);license_finance_subscription_reserve($offer,$contract,$profiles);
    $gatewayId=null;
    try{
        $request=license_finance_anet_arb_profile_request($offerId,$contract['amount_cents'],$contract['start_date'],$contract['months'],$contract['occurrences'],
            (string)$profiles['customer_profile_id'],(string)$profiles['payment_profile_id']);
        $reply=license_finance_anet_execute('ARBCreateSubscriptionRequest',$request);
        $id=$reply['subscriptionId']??null;
        if(($reply['messages']['resultCode']??'')!=='Ok'||(!is_string($id)&&!is_int($id))||!preg_match('/^[0-9]{1,25}$/D',(string)$id)){
            license_finance_subscription_mark_review($offerId);return 'review';
        }
        $gatewayId=(string)$id;
        $details=license_finance_anet_execute('ARBGetSubscriptionRequest',['subscriptionId'=>$gatewayId,'includeTransactions'=>false]);
        license_finance_anet_subscription_readback($details,$offerId,$gatewayId,$contract['amount_cents'],$contract['months'],$contract['occurrences'],$contract['start_date']);
        $mode=license_finance_anet_settings()['mode'];
        return license_finance_subscription_finalize($offerId,$gatewayId,$contract,$profiles,$mode==='sandbox'?'sandbox_test':'pending_first_payment');
    }catch(Throwable $e){
        if($gatewayId!==null){
            try{return license_finance_subscription_finalize($offerId,$gatewayId,$contract,$profiles,'retirement_pending');}
            catch(Throwable $retirementError){report_error($retirementError);}
        }
        try{license_finance_subscription_mark_review($offerId,$gatewayId,$gatewayId!==null);}catch(Throwable $reviewError){report_error($reviewError);}
        report_error($e);return 'review';
    }
}
function license_finance_subscription_enroll_opaque(string $offerId,int $clientId,string $descriptor,#[\SensitiveParameter]string $nonce):string{
    if(support_current())throw new AdminCorrectiveException('Financing enrollment is unavailable during support access.');
    software_anet_nonce($descriptor,$nonce);
    $offer=license_finance_subscription_enrollment_offer($offerId,$clientId);
    $contract=license_finance_subscription_contract($offer);$profiles=['customer_profile_id'=>'','payment_profile_id'=>''];
    license_finance_subscription_reserve($offer,$contract,$profiles,$clientId);$gatewayId=null;
    try{
        $reply=license_finance_anet_execute('ARBCreateSubscriptionRequest',
            license_finance_anet_arb_opaque_request($offerId,$contract['amount_cents'],$contract['start_date'],$contract['months'],$contract['occurrences'],$descriptor,$nonce));
        $id=$reply['subscriptionId']??null;
        if(($reply['messages']['resultCode']??'')!=='Ok'||(!is_string($id)&&!is_int($id))||!preg_match('/^[0-9]{1,25}$/D',(string)$id)){
            license_finance_subscription_mark_review($offerId);return 'review';
        }
        $gatewayId=(string)$id;
        $details=license_finance_anet_execute('ARBGetSubscriptionRequest',['subscriptionId'=>$gatewayId,'includeTransactions'=>false]);
        $verified=license_finance_anet_subscription_readback($details,$offerId,$gatewayId,$contract['amount_cents'],$contract['months'],$contract['occurrences'],$contract['start_date']);
        $profile=$details['subscription']['profile']??[];
        if(is_array($profile)&&preg_match('/^[0-9]{1,20}$/D',(string)($profile['customerProfileId']??''))
            &&preg_match('/^[0-9]{1,20}$/D',(string)($profile['customerPaymentProfileId']??''))){
            $profiles=['customer_profile_id'=>(string)$profile['customerProfileId'],'payment_profile_id'=>(string)$profile['customerPaymentProfileId']];
        }
        $mode=license_finance_anet_settings()['mode'];
        return license_finance_subscription_finalize($offerId,$gatewayId,$contract,$profiles,$mode==='sandbox'?'sandbox_test':'pending_first_payment');
    }catch(Throwable $e){
        if($gatewayId!==null){
            try{return license_finance_subscription_finalize($offerId,$gatewayId,$contract,$profiles,'retirement_pending');}
            catch(Throwable $retirementError){report_error($retirementError);}
        }
        try{license_finance_subscription_mark_review($offerId,$gatewayId,$gatewayId!==null);}catch(Throwable $reviewError){report_error($reviewError);}
        report_error($e);return 'review';
    }
}
function license_finance_subscription_replacement_reserve(string $offerId,?array $contract=null,?int $clientId=null,#[\SensitiveParameter]?array $settings=null):array{
    $settings??=license_finance_anet_settings();
    return staff_locked(fn()=>staff_transaction(function()use($offerId,$contract,$clientId,$settings):array{
        if($clientId!==null)service_plans_current_client($clientId);
        $row=license_finance_subscription_row($offerId,true);
        if(!$row||$row['gateway_subscription_id']===null)throw new AdminCorrectiveException('Suspended financing subscription is unavailable.');
        if((string)$row['status']!=='billing_suspended')throw new AdminCorrectiveException('Automatic financing replacement is available only after confirmed billing suspension.');
        $offer=license_finance_offer_row($offerId,$clientId,true);
        $currentContract=license_finance_subscription_replacement_contract($offer);
        if($contract!==null&&$currentContract!==$contract){
            throw new AdminCorrectiveException('Remaining financing periods changed before replacement reservation.');
        }
        license_finance_recovery_reserve($offer,$row,$currentContract,$settings);
        query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',
            ['replacing',gmdate('Y-m-d H:i:s'),$row['id']]);
        $row['status']='replacing';
        return $row;
    }));
}
function license_finance_subscription_replacement_review(string $offerId,string $oldGatewayId):void{
    try{
        staff_locked(fn()=>staff_transaction(function()use($offerId,$oldGatewayId):void{
            $row=license_finance_subscription_row($offerId,true);
            if(!$row||!hash_equals((string)($row['gateway_subscription_id']??''),$oldGatewayId))return;
            license_finance_recovery_review($offerId,$oldGatewayId);
            if((string)$row['status']==='replacing'||license_finance_recovery_open($offerId,true)){
                query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',
                    ['review',gmdate('Y-m-d H:i:s'),$row['id']]);
            }
        }));
    }catch(Throwable $reviewError){report_error($reviewError);}
}
function license_finance_subscription_replacement_declined(string $offerId,string $oldGatewayId):void{
    staff_locked(fn()=>staff_transaction(function()use($offerId,$oldGatewayId):void{
        $row=license_finance_subscription_row($offerId,true);
        if(!$row||!hash_equals((string)($row['gateway_subscription_id']??''),$oldGatewayId)
            ||!in_array((string)$row['status'],['replacing','review'],true))throw new RuntimeException('Financing replacement state changed.');
        $attempt=license_finance_recovery_open($offerId,true);
        if(!$attempt||$attempt['dispatched_at']===null||$attempt['gateway_subscription_id']!==null){
            throw new RuntimeException('Financing replacement decline does not match a dispatched reservation.');
        }
        query('UPDATE '.table('license_finance_replacement_attempts').' SET state=?,open_offer_id=NULL,updated_at=? WHERE id=?',
            ['rejected',gmdate('Y-m-d H:i:s'),$attempt['id']]);
        query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',
            ['billing_suspended',gmdate('Y-m-d H:i:s'),$row['id']]);
        license_audit(0,'financing.replacement.rejected','Finance agreement '.$offerId.' reservation '.$attempt['id'].' received an explicit pre-create validation rejection');
    }));
}
/** Bind an already-created replacement to its signed periods even after full payoff. */
function license_finance_subscription_signed_remaining_contract(array $offer,int $offset):array{
    if($offset<0||$offset>=(int)$offer['installments'])throw new RuntimeException('Replacement financing period offset is invalid.');
    $signed=license_finance_offer_terms($offer);
    $doc=recurring_billing_validate(recurring_billing_row((string)$offer['schedule_id']));
    $terms=\CajunWebPro\Foundation\RecurringBilling\RecurringBillingTerms::fromArray($doc->data()['terms']);
    $period=$terms->period($offset);
    if((int)$period['amount_cents']!==(int)$signed['installment_amount_cents'])throw new RuntimeException('Replacement financing amount differs from the signed schedule.');
    return ['months'=>license_finance_cadence_months((string)$signed['cadence']),
        'amount_cents'=>(int)$signed['installment_amount_cents'],'occurrences'=>(int)$offer['installments']-$offset,
        'period_offset'=>$offset,'start_date'=>(string)$period['start']];
}
function license_finance_subscription_replacement_finalize(string $offerId,string $oldGatewayId,string $newGatewayId,
    array $contract,array $profiles,string $state,string $retiredStatus,#[\SensitiveParameter]?string $ownerPassword=null):string{
    if(!in_array($retiredStatus,['canceled','expired','terminated'],true))throw new InvalidArgumentException('Prior financing subscription must be permanently retired.');
    if(!preg_match('/^[0-9]{1,25}$/D',$oldGatewayId)||!preg_match('/^[0-9]{1,25}$/D',$newGatewayId)
        ||hash_equals($oldGatewayId,$newGatewayId)||!in_array($state,['pending_first_payment','sandbox_test','retirement_pending'],true)){
        throw new InvalidArgumentException('Invalid financing replacement subscription identity.');
    }
    $result=staff_locked(fn()=>staff_transaction(function()use($offerId,$oldGatewayId,$newGatewayId,$contract,$profiles,$state,$retiredStatus,$ownerPassword):string{
        if($ownerPassword!==null)staff_owner($ownerPassword);
        $row=license_finance_subscription_row($offerId,true);
        if(!$row||!hash_equals((string)($row['gateway_subscription_id']??''),$oldGatewayId)){
            throw new RuntimeException('Financing replacement reservation changed.');
        }
        $lockedOffer=license_finance_offer_row($offerId,null,true);
        $attempt=license_finance_recovery_open($offerId,true);
        if(!$attempt||$attempt['dispatched_at']===null||(string)$attempt['gateway_subscription_id']!==$newGatewayId
            ||license_finance_recovery_contract($attempt,$lockedOffer,$row)!==$contract){
            throw new RuntimeException('The original financing replacement reservation is unavailable or changed.');
        }
        $paidOff=license_finance_subscription_payoff_due($lockedOffer,true);
        if(!in_array((string)$row['status'],$paidOff?['replacing','review','paid_off','retirement_pending']:['replacing','review','retirement_pending'],true)){
            throw new RuntimeException('Financing replacement reservation changed.');
        }
        $currentContract=license_finance_subscription_signed_remaining_contract($lockedOffer,(int)($contract['period_offset']??-1));
        foreach(['months','amount_cents','occurrences','start_date','period_offset'] as $field){
            if(($currentContract[$field]??null)!==($contract[$field]??null)){
                throw new AdminCorrectiveException('Remaining financing periods changed during replacement enrollment. Reconcile the gateway result before continuing.');
            }
        }
        if(!$paidOff){
            if((int)$attempt['retirement_required']===1)$state='retirement_pending';
            try{
                if(license_finance_subscription_replacement_contract($lockedOffer)!==$contract)$state='retirement_pending';
            }catch(RuntimeException){$state='retirement_pending';}
        }
        if(one('SELECT offer_id FROM '.table('license_finance_subscriptions').' WHERE gateway_subscription_id=? AND offer_id<>? FOR UPDATE',
            [$newGatewayId,$offerId])
            ||one('SELECT offer_id FROM '.table('license_finance_subscription_history').' WHERE gateway_subscription_id=? FOR UPDATE',[$newGatewayId])){
            throw new RuntimeException('Replacement gateway subscription is already assigned.');
        }
        $now=gmdate('Y-m-d H:i:s');
        query('INSERT INTO '.table('license_finance_subscription_history').' (offer_id,gateway_subscription_id,customer_profile_id,payment_profile_id,interval_months,amount_cents,total_occurrences,period_offset,start_date,terminal_status,replaced_by_gateway_subscription_id,replaced_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
            [$offerId,$oldGatewayId,(string)$row['customer_profile_id'],(string)$row['payment_profile_id'],
             (int)$row['interval_months'],(int)$row['amount_cents'],(int)$row['total_occurrences'],(int)$row['period_offset'],
             (string)$row['start_date'],$retiredStatus,$newGatewayId,$now]);
        if($paidOff)$state='review'; // Retain the candidate before attempting its verified retirement.
        query('UPDATE '.table('license_finance_subscriptions').' SET gateway_subscription_id=?,customer_profile_id=?,payment_profile_id=?,interval_months=?,amount_cents=?,total_occurrences=?,period_offset=?,replacement_count=replacement_count+1,start_date=?,status=?,updated_at=? WHERE id=?',
            [$newGatewayId,$profiles['customer_profile_id']??'', $profiles['payment_profile_id']??'',
             $contract['months'],$contract['amount_cents'],$contract['occurrences'],$contract['period_offset'],
             $contract['start_date'],$state,$now,$row['id']]);
        query('UPDATE '.table('license_finance_replacement_attempts').' SET state=?,open_offer_id=NULL,predecessor_terminal_status=?,retirement_required=?,updated_at=? WHERE id=?',
            ['bound',$retiredStatus,($paidOff||$state==='retirement_pending')?1:(int)$attempt['retirement_required'],$now,$attempt['id']]);
        license_audit(0,'financing.subscription.replaced',
            'Finance agreement '.$offerId.' replaced suspended gateway subscription '.$oldGatewayId.' with '.$newGatewayId.
            '; remaining period offset '.(int)$contract['period_offset'].'; occurrences '.(int)$contract['occurrences']);
        return $state;
    }));
    if($result==='retirement_pending')return license_finance_subscription_replacement_retire($offerId,$ownerPassword);
    return $result==='review'?license_finance_subscription_payoff_retire($offerId,$ownerPassword):$result;
}
/** Retire a retained replacement whose original contract can no longer be used. */
function license_finance_subscription_replacement_retire(string $offerId,#[\SensitiveParameter]?string $ownerPassword=null):string{
    try{
        $reserved=staff_locked(fn()=>staff_transaction(function()use($offerId,$ownerPassword):array{
            if($ownerPassword!==null)staff_owner($ownerPassword);
            $row=license_finance_subscription_row($offerId,true);
            if(!$row||(string)$row['status']!=='retirement_pending')throw new RuntimeException('Replacement retirement state changed.');
            license_finance_offer_row($offerId,null,true);
            return $row;
        }));
        // The adapter verifies the exact retained contract and terminal readback.
        // Its active-cancellation policy also applies to this obsolete candidate.
        try{$settings=license_finance_recovery_subscription_settings($reserved);}catch(Throwable){return 'review';}
        $terminal=license_finance_anet_retire_paid_off_subscription($offerId,$reserved,
            fn(string $method,array $request):array=>license_finance_anet_execute($method,$request,$settings));
        return staff_locked(fn()=>staff_transaction(function()use($offerId,$ownerPassword,$reserved,$terminal):string{
            if($ownerPassword!==null)staff_owner($ownerPassword);
            if(license_finance_subscription_row($offerId,true)!==$reserved)throw new RuntimeException('Replacement changed during retirement.');
            $offer=license_finance_offer_row($offerId,null,true);
            $state=license_finance_subscription_payoff_due($offer,true)?'paid_off':'billing_suspended';
            query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',[$state,gmdate('Y-m-d H:i:s'),$reserved['id']]);
            license_audit(0,'financing.subscription.replacement.retired','Finance agreement '.$offerId.' obsolete replacement '.$reserved['gateway_subscription_id'].' verified '.$terminal);
            return $state;
        }));
    }catch(Throwable $e){report_error($e);return 'review';}
}
function license_finance_subscription_reenroll_opaque(string $offerId,int $clientId,string $descriptor,#[\SensitiveParameter]string $nonce):string{
    if(support_current())throw new AdminCorrectiveException('Financing re-enrollment is unavailable during support access.');
    if(!license_finance_gateway_ready())throw new AdminCorrectiveException('Prepare financing gateway storage first.');
    service_plans_current_client($clientId);
    software_anet_nonce($descriptor,$nonce);
    $offer=license_finance_offer_row($offerId,$clientId);
    if((string)$offer['status']!=='signed')throw new AdminCorrectiveException('Finance agreement must be signed first.');
    $plan=license_financing_sync((int)$offer['license_id']);
    if(!$plan||!in_array((string)$plan['state'],['active','grace'],true)){
        throw new AdminCorrectiveException('Catch up the financing obligation before restoring automatic payments.');
    }
    $contract=license_finance_subscription_replacement_contract($offer);
    $settings=license_finance_anet_settings();
    $old=license_finance_subscription_replacement_reserve($offerId,$contract,$clientId,$settings);
    $oldGatewayId=(string)$old['gateway_subscription_id'];$newGatewayId=null;
    $profiles=['customer_profile_id'=>'','payment_profile_id'=>''];
    try{
        $retiredStatus=license_finance_anet_retire_subscription($offerId,$old,
            fn(string $method,array $request):array=>license_finance_anet_execute($method,$request,$settings));
        $afterRetirement=license_financing_sync((int)$offer['license_id']);
        if(!license_finance_recovery_dispatch($offerId,$oldGatewayId,$retiredStatus,$settings,$clientId)){
            // The old contract is terminal, but this replacement was refused.
            // Preserve the established caller review outcome without changing
            // the durable unsent reservation or its verified retirement state.
            return license_finance_subscription_row($offerId)['status']==='paid_off'?'paid_off':'review';
        }
        $reply=license_finance_anet_execute('ARBCreateSubscriptionRequest',
            license_finance_anet_arb_opaque_request($offerId,$contract['amount_cents'],$contract['start_date'],$contract['months'],$contract['occurrences'],$descriptor,$nonce),$settings);
        $id=$reply['subscriptionId']??null;
        if(($reply['messages']['resultCode']??'')!=='Ok'||(!is_string($id)&&!is_int($id))||!preg_match('/^[0-9]{1,25}$/D',(string)$id)){
            // Only explicit request-validation rejections establish that no new
            // subscription was created. Unknown, duplicate and internal errors
            // still require reconciliation, even when resultCode is Error.
            $messages=$reply['messages']['message']??null;
            $rejected=($reply['messages']['resultCode']??'')==='Error'
                &&!array_key_exists('subscriptionId',$reply)&&is_array($messages)
                &&array_is_list($messages)&&count($messages)>0;
            if($rejected)foreach($messages as $message){
                if(!is_array($message)||!in_array($message['code']??null,
                    ['E00003','E00013','E00014','E00015','E00016','E00017','E00018','E00019'],true)){
                    $rejected=false;break;
                }
            }
            if($rejected){
                license_finance_subscription_replacement_declined($offerId,$oldGatewayId);
                return 'billing_suspended';
            }
            // No verified new identity means the create result needs reconciliation.
            // Do not permit another create while a prior subscription may exist.
            license_finance_subscription_replacement_review($offerId,$oldGatewayId);
            return 'review';
        }
        $newGatewayId=(string)$id;
        license_finance_recovery_observe($offerId,$oldGatewayId,$newGatewayId);
        $details=license_finance_anet_execute('ARBGetSubscriptionRequest',['subscriptionId'=>$newGatewayId,'includeTransactions'=>false],$settings);
        license_finance_anet_subscription_readback($details,$offerId,$newGatewayId,$contract['amount_cents'],$contract['months'],$contract['occurrences'],$contract['start_date']);
        $profile=$details['subscription']['profile']??[];
        if(is_array($profile)&&preg_match('/^[0-9]{1,20}$/D',(string)($profile['customerProfileId']??''))
            &&preg_match('/^[0-9]{1,20}$/D',(string)($profile['customerPaymentProfileId']??''))){
            $profiles=['customer_profile_id'=>(string)$profile['customerProfileId'],'payment_profile_id'=>(string)$profile['customerPaymentProfileId']];
        }
        $mode=$settings['mode'];
        return license_finance_subscription_replacement_finalize($offerId,$oldGatewayId,$newGatewayId,$contract,$profiles,
            $mode==='sandbox'?'sandbox_test':'pending_first_payment',$retiredStatus);
    }catch(Throwable $e){
        // Retain a known create result even when readback or remaining-payment
        // validation fails. Verify and retire it before admitting another create.
        if($newGatewayId!==null&&isset($retiredStatus)){
            try{
                license_financing_sync((int)$offer['license_id']);
                return license_finance_subscription_replacement_finalize($offerId,$oldGatewayId,$newGatewayId,$contract,$profiles,
                    'retirement_pending',$retiredStatus);
            }catch(Throwable $payoffError){report_error($payoffError);}
        }
        license_finance_subscription_replacement_review($offerId,$oldGatewayId);
        if($newGatewayId!==null){
            try{license_audit(0,'financing.subscription.replacement.review',
                'Finance agreement '.$offerId.' replacement candidate '.$newGatewayId.
                ' for suspended subscription '.$oldGatewayId.' requires reconciliation');}
            catch(Throwable $auditError){report_error($auditError);}
        }
        report_error($e);
        return 'review';
    }
}

function license_finance_subscription_reconcile(string $offerId,string $gatewayId,#[\SensitiveParameter]string $password):string{
    if(support_current())throw new AdminCorrectiveException('Financing subscription reconciliation is unavailable during support access.');
    if(!license_finance_gateway_ready())throw new AdminCorrectiveException('Prepare financing gateway storage first.');
    license_finance_offer_id($offerId);
    if(!preg_match('/^[0-9]{1,25}$/D',$gatewayId))throw new InvalidArgumentException('Enter the verified Authorize.Net subscription ID.');
    $actor=staff_owner($password);
    $offer=license_finance_offer_row($offerId);
    if((string)$offer['status']!=='signed')throw new AdminCorrectiveException('Finance agreement is not signed.');
    $row=license_finance_subscription_row($offerId);
    if(!$row)throw new AdminCorrectiveException('Financing subscription reservation is missing.');

    $currentId=(string)($row['gateway_subscription_id']??'');
    $local=(string)$row['status'];
    $replacement=$currentId!==''&&!hash_equals($currentId,$gatewayId);
    $reservedAttempt=license_finance_recovery_open($offerId);
    if(!$replacement&&$reservedAttempt&&$reservedAttempt['state']==='prepared'&&$reservedAttempt['dispatched_at']===null){
        return license_finance_recovery_abandon_prepared($offerId,$password);
    }
    if(!$replacement&&$currentId!==''&&$local==='retirement_pending'){
        return license_finance_subscription_replacement_retire($offerId,$password);
    }
    if(!$replacement&&$currentId!==''&&license_finance_subscription_payoff_due($offer)){
        return license_finance_subscription_payoff_retire($offerId,$password);
    }
    if($replacement)return license_finance_recovery_reconcile($offerId,$gatewayId,$password);
    if(license_finance_recovery_open($offerId))return 'review';
    $contract=[
        'months'=>(int)$row['interval_months'],
        'amount_cents'=>(int)$row['amount_cents'],
        'occurrences'=>(int)$row['total_occurrences'],
        'start_date'=>(string)$row['start_date'],
        'period_offset'=>(int)$row['period_offset'],
    ];
    if($contract['months']<1||$contract['amount_cents']<1||$contract['occurrences']<1
        ||$contract['period_offset']<0||$contract['period_offset']>=(int)$offer['installments']){
        throw new RuntimeException('Retained financing subscription contract is invalid.');
    }

    if(in_array($local,['active','pending_first_payment','sandbox_test'],true)
        &&hash_equals($currentId,$gatewayId))return 'already_linked';
    if(!in_array($local,['creating','replacing','review','payment_failed','billing_suspended'],true)){
        throw new AdminCorrectiveException('This financing subscription state cannot be reconciled.');
    }

    $details=license_finance_anet_execute('ARBGetSubscriptionRequest',['subscriptionId'=>$gatewayId,'includeTransactions'=>false]);
    $verified=license_finance_anet_subscription_readback(
        $details,$offerId,$gatewayId,$contract['amount_cents'],$contract['months'],$contract['occurrences'],$contract['start_date']
    );
    $profile=$details['subscription']['profile']??[];
    $profiles=[
        'customer_profile_id'=>(string)($row['customer_profile_id']??''),
        'payment_profile_id'=>(string)($row['payment_profile_id']??'')
    ];
    if(is_array($profile)&&preg_match('/^[0-9]{1,20}$/D',(string)($profile['customerProfileId']??''))
        &&preg_match('/^[0-9]{1,20}$/D',(string)($profile['customerPaymentProfileId']??''))){
        $profiles=[
            'customer_profile_id'=>(string)$profile['customerProfileId'],
            'payment_profile_id'=>(string)$profile['customerPaymentProfileId']
        ];
    }
    $mode=license_finance_anet_settings()['mode'];
    $gatewayStatus=(string)$verified['status'];


    if($mode!=='production'){
        license_audit((int)$actor['id'],'financing.subscription.reconcile.sandbox',
            'Sandbox finance subscription '.$gatewayId.' verified for agreement '.$offerId);
        return 'sandbox_verified';
    }
    if($gatewayStatus==='active'){
        if(in_array($local,['payment_failed','billing_suspended'],true)){
            $state=$local; // gateway profile status alone is not evidence that an overdue invoice was paid.
            license_audit((int)$actor['id'],'financing.subscription.reconcile.review',
                'Finance agreement '.$offerId.' gateway subscription is active but local '.$local.
                ' remains until a payment transaction is verified');
        }elseif($local==='replacing'){
            $state='review';
            staff_locked(fn()=>staff_transaction(function()use($offerId,$password,$row,$actor,$gatewayId,$state):void{
                staff_owner($password);
                $current=license_finance_subscription_row($offerId,true);
                if(!$current||(string)$current['id']!==(string)$row['id']
                    ||(string)($current['gateway_subscription_id']??'')!==(string)($row['gateway_subscription_id']??'')
                    ||(string)$current['status']!==(string)$row['status']){
                    throw new AdminCorrectiveException('Financing subscription changed during gateway verification. Retry reconciliation.');
                }
                query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',
                    ['review',gmdate('Y-m-d H:i:s'),$current['id']]);
                license_audit((int)$actor['id'],'financing.subscription.reconcile',
                    'Finance agreement '.$offerId.' reconciled to gateway subscription '.$gatewayId.' status '.$state);
            }));
            return $state;
        }else{
            $state=license_finance_subscription_finalize($offerId,$gatewayId,$contract,$profiles,'pending_first_payment',$password);
        }
    }else{
        $state=match($gatewayStatus){'suspended'=>'billing_suspended','expired','canceled'=>'cancelled',default=>'review'};
        staff_locked(fn()=>staff_transaction(function()use($offerId,$gatewayId,$profiles,$state,$password,$row,$actor):void{
            staff_owner($password);
            $current=license_finance_subscription_row($offerId,true);
            if(!$current)throw new RuntimeException('Financing subscription reservation disappeared.');
            // The remote read happened outside the lock. Preserve a replacement
            // or lifecycle transition that committed while it was in flight.
            if((string)$current['id']!==(string)$row['id']
                ||(string)($current['gateway_subscription_id']??'')!==(string)($row['gateway_subscription_id']??'')
                ||(string)$current['status']!==(string)$row['status']){
                throw new AdminCorrectiveException('Financing subscription changed during gateway verification. Retry reconciliation.');
            }
            query('UPDATE '.table('license_finance_subscriptions').' SET gateway_subscription_id=?,customer_profile_id=?,payment_profile_id=?,status=?,updated_at=? WHERE id=?',
                [$gatewayId,$profiles['customer_profile_id'],$profiles['payment_profile_id'],$state,gmdate('Y-m-d H:i:s'),$current['id']]);
            license_audit((int)$actor['id'],'financing.subscription.reconcile',
                'Finance agreement '.$offerId.' reconciled to gateway subscription '.$gatewayId.' status '.$state);
        }));
        return $state;
    }
    license_audit((int)$actor['id'],'financing.subscription.reconcile',
        'Finance agreement '.$offerId.' reconciled to gateway subscription '.$gatewayId.' status '.$state);
    return $state;
}

function license_finance_subscription_charge_reconcile(string $transactionId,#[\SensitiveParameter]string $password):string{
    if(support_current())throw new AdminCorrectiveException('Financing recurring-charge reconciliation is unavailable during support access.');
    if(!license_finance_gateway_ready())throw new AdminCorrectiveException('Prepare financing gateway storage first.');
    if(!preg_match('/^[0-9]{5,30}$/D',$transactionId))throw new InvalidArgumentException('Enter a verified recurring financing transaction ID.');
    $actor=staff_owner($password);
    $details=license_finance_anet_execute('getTransactionDetailsRequest',['transId'=>$transactionId]);
    $verified=license_finance_anet_subscription_details($details,$transactionId);
    if(!license_finance_subscription_known_gateway_id((string)$verified['subscription_id'])){
        throw new AdminCorrectiveException('Verified recurring transaction is not linked to a financing agreement.');
    }
    $state=license_finance_subscription_settle($details,$transactionId,true,$password);
    license_audit((int)$actor['id'],'financing.subscription.charge.reconcile','Financing recurring transaction '.$transactionId.' reconciled as '.$state);
    return $state;
}

function license_finance_subscription_lifecycle_review(string $eventType,string $gatewayId):string{
    if(!license_finance_gateway_ready()||!preg_match('/^[0-9]{1,25}$/D',$gatewayId))return 'unknown_subscription';
    return staff_locked(fn()=>staff_transaction(function()use($eventType,$gatewayId):string{
        $sub=one('SELECT * FROM '.table('license_finance_subscriptions').' WHERE gateway_subscription_id=? FOR UPDATE',[$gatewayId]);
        if(!$sub){
            if(one('SELECT id FROM '.table('license_finance_subscription_history').' WHERE gateway_subscription_id=?',[$gatewayId])){
                return 'historical_subscription';
            }
            return 'unknown_subscription';
        }
        $current=(string)$sub['status'];
        // Delayed events for this gateway identity cannot reopen a terminal
        // contract or clear a reversal/replacement fence.
        if(in_array($current,['review','paid_off','cancelled','reversal_recovery','replacing','retirement_pending'],true))return 'replay';
        if($current==='billing_suspended'&&$eventType==='net.authorize.customer.subscription.failed')return 'replay';
        $target=match($eventType){
            'net.authorize.customer.subscription.failed'=>'payment_failed',
            'net.authorize.customer.subscription.suspended'=>'billing_suspended',
            'net.authorize.customer.subscription.terminated'=>'review',
            'net.authorize.customer.subscription.cancelled',
            'net.authorize.customer.subscription.expired'=>'cancelled',
            default=>null
        };
        if($target===null)return 'ignored';
        if($current===$target)return 'replay';
        query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',[$target,gmdate('Y-m-d H:i:s'),$sub['id']]);
        license_audit(0,'financing.subscription.lifecycle','Finance agreement '.$sub['offer_id'].' gateway '.$gatewayId.' event '.$eventType.' -> '.$target);
        return 'finance_subscription_'.$target;
    }));
}
function license_finance_subscription_settle(array $details,string $transactionId,bool $ownerReconcile=false,
    #[\SensitiveParameter]?string $ownerPassword=null):string{
    if($ownerReconcile)staff_owner($ownerPassword??'');
    if(!license_finance_gateway_ready()||!ledger_ready())throw new AdminCorrectiveException('Financing settlement is not prepared.');
    $verified=license_finance_anet_subscription_details($details,$transactionId);
    $gateway=license_finance_anet_settings();
    $sub=one('SELECT * FROM '.table('license_finance_subscriptions').' WHERE gateway_subscription_id=?',[$verified['subscription_id']]);
    if(!$sub){
        if(license_finance_subscription_history_row((string)$verified['subscription_id'])){
            if($gateway['mode']==='production')license_finance_recovery_collection($verified,$transactionId,$gateway,$ownerReconcile?$ownerPassword:null);
            return 'historical_subscription_transaction';
        }
        if($gateway['mode']==='production'&&license_finance_subscription_known_gateway_id((string)$verified['subscription_id'])
            &&license_finance_recovery_collection($verified,$transactionId,$gateway,$ownerReconcile?$ownerPassword:null))return 'finance_subscription_review_required';
        return 'unknown_subscription';
    }
    if($gateway['mode']!=='production')return 'sandbox_finance_subscription_verified';
    $targetStatus=license_financing_subscription_settlement_status((string)$sub['status'],$ownerReconcile);
    if($targetStatus===null||(license_finance_recovery_ready()
        &&one('SELECT id FROM '.table('license_finance_collection_reviews').' WHERE gateway_transaction_id=?',[$transactionId]))){
        license_finance_recovery_collection($verified,$transactionId,$gateway,$ownerReconcile?$ownerPassword:null);
        return 'finance_subscription_review_required';
    }
    $offer=license_finance_offer_row((string)$sub['offer_id']);
    try{$period=license_financing_period_from_replacement_pay_num(
        (int)$verified['pay_num'],(int)$sub['total_occurrences'],(int)$sub['period_offset'],(int)$offer['installments']
    );}
    catch(InvalidArgumentException $e){throw new AdminCorrectiveException('Verified financing subscription charge does not match the retained installment contract.',0,$e);}
    if((int)$verified['amount_cents']!==(int)$sub['amount_cents'])throw new AdminCorrectiveException('Verified financing subscription charge does not match the retained installment amount.');
    $invoiceId=null;$offerId=(string)$sub['offer_id'];$reviewRequired=false;
    staff_locked(function()use($transactionId,$verified,$period,$offerId,$ownerReconcile,$ownerPassword,$gateway,&$invoiceId,&$reviewRequired):void{
        staff_transaction(function()use($transactionId,$verified,$period,$offerId,$ownerReconcile,$ownerPassword,$gateway,&$invoiceId,&$reviewRequired):void{
            if($ownerReconcile)staff_owner($ownerPassword??'');
            $sub=one('SELECT * FROM '.table('license_finance_subscriptions').' WHERE offer_id=? FOR UPDATE',[$offerId]);
            if(!$sub||!hash_equals((string)$sub['gateway_subscription_id'],(string)$verified['subscription_id']))throw new RuntimeException('Financing subscription identity changed.');
            $targetStatus=license_financing_subscription_settlement_status((string)$sub['status'],$ownerReconcile);
            $old=one('SELECT invoice_id,period_index,offer_id FROM '.table('license_finance_subscription_receipts').' WHERE gateway_transaction_id=? FOR UPDATE',[$transactionId]);
            if($old){
                if((int)$old['period_index']!==$period||(string)$old['offer_id']!==$offerId)throw new RuntimeException('Gateway financing transaction was reused for another installment.');
                $invoiceId=(int)$old['invoice_id'];return;
            }
            $offer=license_finance_offer_row($offerId,null,true);
            if($period<0||$period>=(int)$offer['installments'])throw new RuntimeException('Replacement financing subscription maps outside the signed installment count.');
            if($targetStatus===null||license_finance_recovery_open($offerId,true)
                ||(license_finance_recovery_ready()&&one('SELECT id FROM '.table('license_finance_collection_reviews').' WHERE gateway_transaction_id=? FOR UPDATE',[$transactionId]))){
                $map=one('SELECT invoice_id FROM '.table('recurring_billing_invoices').' WHERE schedule_id=? AND period_index=?',[$offer['schedule_id'],$period]);
                license_finance_recovery_collection_tx($sub,$offer,$verified,$transactionId,$period,$map?(int)$map['invoice_id']:null,$gateway,'subscription_recovery_pending');
                $reviewRequired=true;return;
            }
            $schedule=recurring_billing_row((string)$offer['schedule_id']);$doc=recurring_billing_validate($schedule);
            $issued=license_finance_issue_period_tx($offer,$doc,$period,time());
            if((int)($issued['invoice_id']??0)<1)throw new RuntimeException('Financing installment invoice is unavailable.');
            $invoiceId=(int)$issued['invoice_id'];$invoice=ledger_invoice($invoiceId);$balance=ledger_balance($invoice);
            if($invoice['status']!=='issued'||$balance['paid_cents']!==0||$balance['due_cents']!==(int)$sub['amount_cents']){
                license_finance_recovery_collection_tx($sub,$offer,$verified,$transactionId,$period,$invoiceId,$gateway,'installment_balance_changed');
                query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',['retirement_pending',gmdate('Y-m-d H:i:s'),$sub['id']]);
                $reviewRequired=true;return;
            }
            $external=hash('sha256','authorize-net|'.$transactionId);
            $entry=ledger_insert($invoice,0,'gateway',(int)$sub['amount_cents'],'authorize_net',
                'Verified financing subscription transaction '.$transactionId,gmdate('Y-m-d'),null,null,$external);
            $now=gmdate('Y-m-d H:i:s');
            query('UPDATE '.table('studio_invoices').' SET status=?,paid_note=?,paid_at=? WHERE id=?',
                ['paid','Verified financing gateway receipt '.$entry,$now,$invoiceId]);
            query('UPDATE '.table('payment_requests')." SET status='superseded' WHERE invoice_id=? AND status='prepared'",[$invoiceId]);
            query('INSERT INTO '.table('license_finance_subscription_receipts').' (offer_id,gateway_transaction_id,period_index,invoice_id,created_at) VALUES (?,?,?,?,?)',
                [$offerId,$transactionId,$period,$invoiceId,$now]);
            query('UPDATE '.table('license_finance_subscriptions').' SET status=?,updated_at=? WHERE id=?',[$targetStatus,$now,$sub['id']]);
            license_audit(0,'financing.subscription.payment','Finance agreement '.$offerId.' period '.$period.' paid by gateway transaction '.$transactionId);
        });
    });
    if($reviewRequired){
        if(license_finance_subscription_row($offerId)['status']==='retirement_pending')license_finance_subscription_replacement_retire($offerId);
        return 'finance_subscription_review_required';
    }
    $offer=license_finance_offer_row($offerId);$plan=license_financing_sync((int)$offer['license_id'],null,true);
    if(($plan['state']??'')==='paid_off'){
        license_finance_subscription_payoff_retire($offerId);
    }
    return 'finance_subscription_payment_recorded';
}

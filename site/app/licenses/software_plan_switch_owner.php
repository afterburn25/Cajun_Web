<?php
/** Owner-authenticated, unrouted quote creation for retained paid software grants. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}

require_once CWP_CODE_ROOT.'/database/migrations/software_plan_switch_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
require_once CWP_CODE_ROOT.'/app/billing/catalog.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_plan_switch_client.php';

use CajunWebPro\Foundation\Software\PlanSwitch;
use CajunWebPro\Foundation\Software\PlanSwitchStore;
use CajunWebPro\Foundation\Software\PlanSwitchReplay;

/**
 * Persist a quote from actual license and catalog records, not submitted SKU,
 * price or customer attributes. Recurring sources must have retained single-unit
 * order, active subscription and verified payment history; a manual expiry is
 * insufficient. This is quote admission only, not a payment or cutover permit.
 *
 * The caller must supply explicit commercial policy fields and a stable quote
 * identity. The supplied policy digest is a binding, not proof of approval.
 * No HTTP action, payment, license grant, or subscription change is made.
 */
function software_plan_switch_owner_quote(string $id,int $clientId,int $licenseId,
    int $targetProductId,int $targetCatalogRevision,int $targetPolicyRevision,array $policy):PlanSwitch{
    if($clientId<1||$licenseId<1||$targetProductId<1||$targetCatalogRevision<1||$targetPolicyRevision<1){
        throw new InvalidArgumentException('Select the exact customer, license and current target offer.');
    }
    return staff_locked(fn()=>staff_transaction(function()use($id,$clientId,$licenseId,$targetProductId,$targetCatalogRevision,$targetPolicyRevision,$policy):PlanSwitch{
        if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before preparing a plan switch.');
        $owner=staff_owner('');
        staff_require('catalog.manage');
        if(($owner['role']??null)!=='owner')throw new RuntimeException('A currently authorized owner account is required.');
        if(!software_plan_switch_ready()||!catalog_ready())throw new RuntimeException('Plan switch storage is unavailable.');
        $client=one('SELECT id,active FROM '.table('studio_clients').' WHERE id=? FOR UPDATE',[$clientId]);
        if(!$client||(int)$client['active']!==1)throw new InvalidArgumentException('Select an active customer.');
        $source=software_plan_switch_source($clientId,$licenseId);
        $target=catalog_quote($targetProductId,$targetCatalogRevision,1,true);
        $targetPolicyRow=one('SELECT revision FROM '.table('software_product_policies').' WHERE product_id=? FOR UPDATE',[$targetProductId]);
        if($target['family']!=='software'||(int)$target['setup_cents']!==0||!$targetPolicyRow
            ||(int)$targetPolicyRow['revision']!==$targetPolicyRevision){
            throw new RuntimeException('Select a current software offer with a matching licensing policy and no setup charge.');
        }
        $targetPolicy=software_product_policy_current_snapshot(software_product_policy($targetProductId));
        if($targetPolicy['revision']!==$targetPolicyRevision
            ||!software_dependencies_satisfied($clientId,$targetPolicy['dependency_skus'])){
            throw new RuntimeException('Target licensing policy or required dependencies are unavailable.');
        }
        $quote=PlanSwitch::quote($id,$clientId,
            $source,
            ['product_id'=>$targetProductId,'sku'=>(string)$target['sku'],'cadence'=>(string)$target['term'],
                'policy_revision'=>$targetPolicyRevision,'amount_cents'=>(int)$target['amount_cents'],'currency'=>(string)$target['currency']],
            $policy,'owner:'.(int)$owner['id'],gmdate('Y-m-d\TH:i:s\Z'));
        $store=new PlanSwitchStore(db(),config()['db']['prefix']);
        if($store->load($id,$clientId)!==null)throw new RuntimeException('Plan switch quote identity already exists; review the retained quote.');
        $store->create($quote);
        license_audit((int)$owner['id'],'software.plan_switch.quote','Plan switch '.$id.' quote '.$quote->quoteHash());
        return $quote;
    }));
}

/**
 * Withdraw only an exact, unpaid quote. This does not cancel a subscription,
 * refund a payment or modify an entitlement. HTTP POST/CSRF is a future route
 * responsibility. Pending or uncertain payments must remain reviewable.
 */
function software_plan_switch_owner_cancel(string $id,int $clientId,int $revision,string $hash):int{
    if($clientId<1||!in_array($revision,[1,2],true)||!preg_match('/^[a-f0-9]{64}$/D',$hash)){
        throw new InvalidArgumentException('Review the exact unpaid plan switch before withdrawing it.');
    }
    return staff_locked(fn()=>staff_transaction(function()use($id,$clientId,$revision,$hash):int{
        if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before withdrawing a plan switch.');
        $owner=staff_owner('');
        staff_require('catalog.manage');
        if(($owner['role']??null)!=='owner')throw new RuntimeException('A currently authorized owner account is required.');
        if(!software_plan_switch_ready())throw new RuntimeException('Plan switch storage is unavailable.');
        $store=new PlanSwitchStore(db(),config()['db']['prefix']);
        $switch=$store->load($id,$clientId);
        if($switch===null||count($switch->history())!==$revision||!hash_equals($switch->quoteHash(),$hash)
            ||!in_array($switch->state(),[PlanSwitch::QUOTED,PlanSwitch::ACCEPTED],true)){
            throw new RuntimeException('The unpaid plan switch is unavailable or has changed.');
        }
        $switch->cancel('owner:'.(int)$owner['id'],gmdate('Y-m-d\TH:i:s\Z'));
        $next=$store->append($revision,$switch);
        license_audit((int)$owner['id'],'software.plan_switch.cancel','Plan switch '.$id.' quote '.$hash);
        return $next;
    }));
}


/**
 * Build or recheck a read-only payment admission review. The returned digest
 * binds the exact accepted state, retained payment authority and current target.
 * It is NOT a payment authorization, attempt reservation or gateway instruction.
 * Only zero-adjustment quotes are supported until charge/credit policy is approved.
 * Future reservation must repeat these checks in its own locked transaction,
 * reserve a unique attempt and exact source, then independently qualify gateway
 * origin, amount, schedule and cutover. Never dispatch from this review alone.
 */
function software_plan_switch_owner_payment_review(string $id,int $clientId,int $revision,string $hash,
    int $catalogRevision,?string $expectedReviewHash=null):array{
    return software_plan_switch_owner_payment_admit($id,$clientId,$revision,$hash,$catalogRevision,$expectedReviewHash,false);
}

/**
 * Persist one inspected first-attempt reservation, NOT a gateway instruction.
 * An identical repeated request is refused: the durable journal is the record
 * to recover and reconcile, never permission to submit a second payment.
 * No HTTP route, payment request, invoice, old-subscription change, or grant.
 */
function software_plan_switch_owner_payment_reserve(string $id,int $clientId,int $revision,string $hash,
    int $catalogRevision,string $expectedReviewHash):array{
    return software_plan_switch_owner_payment_admit($id,$clientId,$revision,$hash,$catalogRevision,$expectedReviewHash,true);
}

/**
 * Claim a reservation once after recomputing the original accepted review
 * against locked current authority. No external dispatch or new invoice.
 * The retained claim is a conservative stop/reconcile marker if interrupted.
 */
function software_plan_switch_owner_payment_claim(string $id,int $clientId,int $revision,string $hash,
    int $catalogRevision,string $expectedReviewHash,string $attemptId):array{
    return software_plan_switch_owner_payment_admit($id,$clientId,$revision,$hash,$catalogRevision,$expectedReviewHash,false,$attemptId);
}

/**
 * Retain a non-payable billing intent after the final locked review.
 * A held intent is exclusively for a future switch-specific invoice path;
 * do not send it to ordinary checkout or initiate settlement.
 */
function software_plan_switch_owner_payment_hold_billing(string $id,int $clientId,int $revision,string $hash,
    int $catalogRevision,string $expectedReviewHash,string $attemptId):array{
    return software_plan_switch_owner_payment_admit($id,$clientId,$revision,$hash,$catalogRevision,$expectedReviewHash,false,$attemptId,true);
}

/** Create one persisted held invoice and journal binding in the same transaction. */
function software_plan_switch_owner_payment_bind_invoice(string $id,int $clientId,int $revision,string $hash,
    int $catalogRevision,string $expectedReviewHash,string $attemptId):array{
    return software_plan_switch_owner_payment_admit($id,$clientId,$revision,$hash,$catalogRevision,$expectedReviewHash,false,$attemptId,false,true);
}

/** Internal transaction boundary shared by review, reservation, claim, billing hold and invoice. */
function software_plan_switch_owner_payment_admit(string $id,int $clientId,int $revision,string $hash,
    int $catalogRevision,?string $expectedReviewHash,bool $reserve,?string $claimAttemptId=null,bool $holdBilling=false,bool $bindInvoice=false):array{
    $claim=$claimAttemptId!==null;
    if($clientId<1||$revision!==($bindInvoice?5:($holdBilling?4:($claim?3:2)))||(($holdBilling||$bindInvoice)&&!$claim)||($holdBilling&&$bindInvoice)||$catalogRevision<1||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,95}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
        ||($claim&&($reserve||!preg_match('/^[a-f0-9]{64}$/D',$claimAttemptId)))||(($reserve||$claim)&&$expectedReviewHash===null)||($expectedReviewHash!==null&&!preg_match('/^[a-f0-9]{64}$/D',$expectedReviewHash))){
        throw new InvalidArgumentException('Review the exact accepted plan switch before preparing payment.');
    }
    return staff_locked(fn()=>staff_transaction(function()use($id,$clientId,$revision,$hash,$catalogRevision,$expectedReviewHash,$reserve,$claim,$claimAttemptId,$holdBilling,$bindInvoice):array{
        if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before reviewing plan switch payment.');
        $owner=staff_owner('');
        staff_require('catalog.manage');
        if(($owner['role']??null)!=='owner')throw new RuntimeException('A currently authorized owner account is required.');
        if(!software_plan_switch_ready()||!catalog_ready()||!ledger_ready())throw new RuntimeException('Plan switch payment review storage is unavailable.');
        if($bindInvoice&&!software_plan_switch_invoice_ready())throw new RuntimeException('Held plan switch invoice storage is unavailable.');
        $client=one('SELECT id,active FROM '.table('studio_clients').' WHERE id=? FOR UPDATE',[$clientId]);
        if(!$client||(int)$client['active']!==1)throw new InvalidArgumentException('Select an active customer.');
        $store=new PlanSwitchStore(db(),config()['db']['prefix']);
        // Lock the current customer history, and compare each replayed object
        // against the locking read so an earlier consistent read is not trusted.
        $rows=all('SELECT switch_id,revision,quote_hash,history_hash,state FROM '.table('software_plan_switches')
            .' WHERE client_id=? ORDER BY switch_id LIMIT 201 FOR UPDATE',[$clientId]);
        if(count($rows)>200)throw new RuntimeException('Plan switch history requires separate owner review.');
        $switches=[];$checkpoints=[];
        foreach($rows as $row){
            $candidate=$store->load((string)$row['switch_id'],$clientId);
            if($candidate===null)throw new RuntimeException('Plan switch history changed; reload and review.');
            $checkpoint=PlanSwitchReplay::snapshot($candidate)['checkpoint'];
            if(count($candidate->history())!==(int)$row['revision']||$candidate->state()!==$row['state']
                ||!hash_equals($checkpoint['quote_hash'],(string)$row['quote_hash'])
                ||!hash_equals($checkpoint['history_hash'],(string)$row['history_hash'])){
                throw new RuntimeException('Plan switch history changed; reload and review.');
            }
            $switches[$candidate->id]=$candidate;$checkpoints[$candidate->id]=$checkpoint;
        }
        $switch=$switches[$id]??null;
        $expectedState=$claim?PlanSwitch::PAYMENT_PENDING:PlanSwitch::ACCEPTED;
        if(!$switch||$switch->state()!==$expectedState||count($switch->history())!==$revision
            ||!hash_equals($switch->quoteHash(),$hash)||$switch->consent()===null
            ||$switch->consent()['client_id']!==$clientId||!hash_equals($switch->consent()['quote_hash'],$hash)){
            throw new RuntimeException($bindInvoice?'The held billing intent is unavailable or has changed.':($holdBilling?'The claimed payment attempt is unavailable or has changed.':($claim?'The unclaimed payment reservation is unavailable or has changed.':'The accepted plan switch is unavailable or has changed.')));
        }
        $reviewHistoryHash=$checkpoints[$id]['history_hash'];
        if($claim){
            $reservation=$switch->paymentReservation();
            $dispatchClaim=$switch->paymentDispatchClaim();
            $billingIntent=$switch->paymentBillingIntent();
            if($reservation===null||($bindInvoice?($dispatchClaim===null||$billingIntent===null||$switch->paymentHeldInvoice()!==null)
                :($holdBilling?($dispatchClaim===null||$billingIntent!==null):$dispatchClaim!==null))
                ||!hash_equals($reservation['attempt_id'],$claimAttemptId)
                ||!hash_equals($reservation['review_hash'],$expectedReviewHash)
                ||$reservation['actor']!=='owner:'.(int)$owner['id']){
                throw new RuntimeException('Payment dispatch claim differs from the reviewed reservation.');
            }
            // Replay has already authenticated the entire prefix against the
            // locking checkpoint. Reconstruct the original consent checkpoint
            // rather than treating a new reservation revision as that review.
            $reviewHistoryHash=hash('sha256',json_encode(array_slice($switch->history(),0,2),
                JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        }
        if(gmdate('Y-m-d\TH:i:s\Z') >= $switch->policy['effective_at']){
            throw new RuntimeException('Plan switch quote has expired; request a new quote.');
        }
        if($switch->policy['proration']!=='none'||$switch->policy['proration_charge_cents']!==0||$switch->policy['credit_cents']!==0){
            throw new RuntimeException('Adjusted plan switch payments need a separately approved charge and credit policy.');
        }
        foreach($switches as $other){
            if($other->id!==$id&&$other->source['license_id']===$switch->source['license_id']
                &&(in_array($other->state(),[PlanSwitch::PAYMENT_PENDING,PlanSwitch::PAYMENT_REVIEW,PlanSwitch::PAID,PlanSwitch::APPLIED],true)
                    ||($other->state()===PlanSwitch::ACCEPTED&&count($other->history())>2))){
                throw new RuntimeException('Another plan switch has payment history for this license; reconcile it first.');
            }
        }
        try{$binding=software_plan_switch_source_binding($clientId,$switch->source['license_id']);}
        catch(RuntimeException|InvalidArgumentException $e){
            throw new RuntimeException('The source license changed; request a new quote.',0,$e);
        }
        if($binding['source']!==$switch->source)throw new RuntimeException('The source license changed; request a new quote.');
        $target=$switch->target;
        $product=catalog_quote($target['product_id'],$catalogRevision,1,true);
        $policyRow=one('SELECT * FROM '.table('software_product_policies').' WHERE product_id=? FOR UPDATE',[$target['product_id']]);
        if(!$policyRow||$product['sku']!==$target['sku']||$product['family']!=='software'
            ||$product['term']!==$target['cadence']||$product['currency']!==$target['currency']
            ||(int)$product['amount_cents']!==$target['amount_cents']||(int)$product['setup_cents']!==0
            ||(int)$policyRow['revision']!==$target['policy_revision']){
            throw new RuntimeException('The target offer changed; request a new quote.');
        }
        $targetPolicy=software_product_policy_current_snapshot(software_product_policy($target['product_id']));
        if($targetPolicy['revision']!==$target['policy_revision']
            ||!software_dependencies_satisfied($clientId,$targetPolicy['dependency_skus'])){
            throw new RuntimeException('Target licensing policy or required dependencies are unavailable.');
        }
        $review=['format'=>'cwp-plan-switch-payment-review-v1','switch_id'=>$id,'client_id'=>$clientId,
            'owner_id'=>(int)$owner['id'],'revision'=>2,'quote_hash'=>$hash,
            'history_hash'=>$reviewHistoryHash,'source_binding_sha256'=>$binding['sha256'],
            'target_catalog_revision'=>$catalogRevision,
            'target_catalog_sha256'=>hash('sha256',json_encode($product,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),
            'target_policy_sha256'=>hash('sha256',json_encode([$policyRow,$targetPolicy],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)),
            'commercial_policy_hash'=>$switch->policy['policy_hash'],'currency'=>$target['currency'],
            'target_cadence'=>$target['cadence'],'target_period_amount_cents'=>$target['amount_cents']];
        $reviewHash=hash('sha256',json_encode($review,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        if($expectedReviewHash!==null&&!hash_equals($reviewHash,$expectedReviewHash)){
            throw new RuntimeException('Plan switch payment review changed; review the current records again.');
        }
        if($bindInvoice){
            $switch->bindHeldInvoice($claimAttemptId,'owner:'.(int)$owner['id'],gmdate('Y-m-d\TH:i:s\Z'));
            $next=$store->append($revision,$switch);
            $invoice=$store->verifyHeldInvoice($switch);
            if($invoice===null)throw new LogicException('Held invoice binding history is missing.');
            license_audit((int)$owner['id'],'software.plan_switch.bind_invoice','Plan switch '.$id.' held invoice '.$invoice['invoice_id']);
            return ['switch_id'=>$id,'quote_hash'=>$hash,'revision'=>$next,'state'=>$switch->state(),
                'reservation'=>$switch->paymentReservation(),'claim'=>$switch->paymentDispatchClaim(),
                'billing_intent'=>$switch->paymentBillingIntent(),'held_invoice'=>$invoice];
        }
        if($holdBilling){
            $switch->holdPaymentBilling($claimAttemptId,'owner:'.(int)$owner['id'],gmdate('Y-m-d\TH:i:s\Z'));
            $next=$store->append($revision,$switch);
            $intent=$switch->paymentBillingIntent();
            if($intent===null)throw new LogicException('Held billing intent history is missing.');
            license_audit((int)$owner['id'],'software.plan_switch.hold_billing','Plan switch '.$id.' intent '.$intent['intent_id']);
            return ['switch_id'=>$id,'quote_hash'=>$hash,'revision'=>$next,'state'=>$switch->state(),
                'reservation'=>$switch->paymentReservation(),'claim'=>$switch->paymentDispatchClaim(),'billing_intent'=>$intent];
        }
        if($claim){
            $switch->claimPaymentDispatch($claimAttemptId,'owner:'.(int)$owner['id'],gmdate('Y-m-d\TH:i:s\Z'));
            $next=$store->append($revision,$switch);
            $claimed=$switch->paymentDispatchClaim();
            if($claimed===null)throw new LogicException('Payment dispatch claim history is missing.');
            license_audit((int)$owner['id'],'software.plan_switch.claim','Plan switch '.$id.' attempt '.$claimAttemptId);
            return ['switch_id'=>$id,'quote_hash'=>$hash,'revision'=>$next,'state'=>$switch->state(),
                'reservation'=>$switch->paymentReservation(),'claim'=>$claimed];
        }
        if(!$reserve)return $review+['review_hash'=>$reviewHash];
        // Still under the owner/customer/history/source/catalog locks. No
        // provider action or dispatch token may be generated by this call.
        $switch->reservePayment($reviewHash,'owner:'.(int)$owner['id'],gmdate('Y-m-d\TH:i:s\Z'));
        $next=$store->append($revision,$switch);
        $reservation=$switch->paymentReservation();
        if($reservation===null)throw new LogicException('Payment reservation history is missing.');
        license_audit((int)$owner['id'],'software.plan_switch.reserve','Plan switch '.$id.' attempt '.$reservation['attempt_id']);
        return ['switch_id'=>$id,'quote_hash'=>$hash,'revision'=>$next,'state'=>$switch->state(),
            'reservation'=>$reservation];
    }));
}


/**
 * Read the historical reservation and dispatch claim after a lost response,
 * even if commerce has subsequently drifted. This is recovery information
 * only: current state may require separate reconciliation, never a new charge.
 */
function software_plan_switch_owner_payment_status(string $id,int $clientId,string $hash,string $attemptId):array{
    if($clientId<1||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,95}$/D',$id)
        ||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!preg_match('/^[a-f0-9]{64}$/D',$attemptId)){
        throw new InvalidArgumentException('Review the exact plan switch and payment attempt.');
    }
    return staff_locked(fn()=>staff_transaction(function()use($id,$clientId,$hash,$attemptId):array{
        if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before reviewing plan switch payment.');
        $owner=staff_owner('');
        staff_require('catalog.manage');
        if(($owner['role']??null)!=='owner')throw new RuntimeException('A currently authorized owner account is required.');
        if(!software_plan_switch_ready())throw new RuntimeException('Plan switch payment review storage is unavailable.');
        $row=one('SELECT revision,quote_hash,history_hash,state FROM '.table('software_plan_switches')
            .' WHERE switch_id=? AND client_id=? FOR UPDATE',[$id,$clientId]);
        $store=new PlanSwitchStore(db(),config()['db']['prefix']);
        $switch=$row?$store->load($id,$clientId):null;
        if(!$switch||!hash_equals($switch->quoteHash(),$hash)){
            throw new RuntimeException('The payment reservation is unavailable or has changed.');
        }
        $checkpoint=PlanSwitchReplay::snapshot($switch)['checkpoint'];
        if(count($switch->history())!==(int)$row['revision']||$switch->state()!==$row['state']
            ||!hash_equals($checkpoint['quote_hash'],(string)$row['quote_hash'])
            ||!hash_equals($checkpoint['history_hash'],(string)$row['history_hash'])){
            throw new RuntimeException('Plan switch history changed; reload and review.');
        }
        $reservation=$switch->paymentReservation();
        if($reservation===null||!hash_equals($reservation['attempt_id'],$attemptId)){
            throw new RuntimeException('The payment reservation is unavailable or has changed.');
        }
        $invoice=$switch->paymentHeldInvoice();
        if($invoice!==null&&!software_plan_switch_invoice_ready()){
            throw new RuntimeException('Held plan switch invoice storage is unavailable.');
        }
        if(software_plan_switch_invoice_ready())$invoice=$store->verifyHeldInvoice($switch);
        return ['switch_id'=>$id,'quote_hash'=>$hash,'revision'=>(int)$row['revision'],'state'=>$switch->state(),
            'reservation'=>$reservation,'claim'=>$switch->paymentDispatchClaim(),'billing_intent'=>$switch->paymentBillingIntent(),
            'held_invoice'=>$invoice,'payment_evidence'=>$switch->paymentEvidence()];
    }));
}

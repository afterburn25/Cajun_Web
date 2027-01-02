<?php
/** Owner-authenticated quote creation for retained paid software grants. */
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
 * A client-attributed journal transition alone can also come from an internal
 * quote. Require the exact primary customer receipt created by portal consent.
 * A matching receipt is never proof of payment or permission to change access.
 */
function software_plan_switch_portal_consent(PlanSwitch $switch,bool $lock):bool{
    if($lock&&!db()->inTransaction())throw new LogicException('Consent verification requires the billing transaction.');
    $decision=$switch->history()[1]??null;
    if(!$decision||$decision['action']!=='accept'||$decision['actor']!=='client:'.$switch->clientId
        ||$decision['evidence']!==$switch->quoteHash())return false;
    $detail=$switch->id.' '.$switch->quoteHash();
    $rows=all('SELECT user_id,action,detail FROM '.table('audit')
        .' WHERE user_id=? AND action IN (?,?) AND detail=? AND CAST(detail AS BINARY)=CAST(? AS BINARY)'
        .' LIMIT 2'.($lock?' FOR UPDATE':''),
        [$switch->clientId,'license.software.plan_switch.portal_accept','license.software.plan_switch.portal_decline',$detail,$detail]);
    return count($rows)===1&&$rows[0]['action']==='license.software.plan_switch.portal_accept';
}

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
    int $targetProductId,int $targetCatalogRevision,int $targetPolicyRevision,array $policy,bool $portal=false):PlanSwitch{
    return software_plan_switch_owner_process($id,$clientId,$licenseId,$targetProductId,$targetCatalogRevision,
        $targetPolicyRevision,$policy,$portal,false,null)['quote'];
}

/** Both passes resolve the same locked records. Only the second may persist a quote. */
function software_plan_switch_owner_process(string $id,int $clientId,int $licenseId,int $targetProductId,
    int $targetCatalogRevision,int $targetPolicyRevision,array $policy,bool $portal,bool $preview,?array $review):array{
    if($clientId<1||$licenseId<1||$targetProductId<1||$targetCatalogRevision<1||$targetPolicyRevision<1){
        throw new InvalidArgumentException('Select the exact customer, license and current target offer.');
    }
    return staff_locked(fn()=>staff_transaction(function()use($id,$clientId,$licenseId,$targetProductId,$targetCatalogRevision,$targetPolicyRevision,$policy,$portal,$preview,$review):array{
        if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before preparing a plan switch.');
        $owner=staff_owner('');
        staff_require('catalog.manage');
        if(($owner['role']??null)!=='owner')throw new RuntimeException('A currently authorized owner account is required.');
        if(!software_plan_switch_ready()||!catalog_ready())throw new RuntimeException('Plan switch storage is unavailable.');
        $client=one('SELECT id,active,name,email,auth_version FROM '.table('studio_clients').' WHERE id=? FOR UPDATE',[$clientId]);
        if(!$client||(int)$client['active']!==1)throw new InvalidArgumentException('Select an active customer.');
        $binding=software_plan_switch_source_binding($clientId,$licenseId);
        $source=$binding['source'];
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
        $delivery=software_plan_switch_delivery($target,$targetPolicy,true,$clientId,$source);
        if($delivery!==null&&!$portal)throw new RuntimeException('Share the current edition terms for customer review.');
        $sites=software_plan_switch_recurring_sites($delivery,$target['term']);
        if($preview&&$sites!==null)$policy['recurring_sites']=$sites;
        if($preview&&$portal)$policy['policy_hash']=software_plan_switch_portal_digest($id,$target,$targetPolicy,$delivery);
        $shareable=trim((string)$target['terms'])!==''&&is_string($policy['policy_hash']??null)
            &&hash_equals(software_plan_switch_portal_digest($id,$target,$targetPolicy,$delivery),$policy['policy_hash']);
        if($portal!==$shareable||($policy['recurring_sites']??null)!==$sites){
            throw new RuntimeException('Review the current catalog terms and licensing policy before sharing the quote.');
        }
        $quote=PlanSwitch::quote($id,$clientId,
            $source,
            ['product_id'=>$targetProductId,'sku'=>(string)$target['sku'],'cadence'=>(string)$target['term'],
                'policy_revision'=>$targetPolicyRevision,'amount_cents'=>(int)$target['amount_cents'],'currency'=>(string)$target['currency']],
            $policy,'owner:'.(int)$owner['id'],gmdate('Y-m-d\TH:i:s\Z'));
        $store=new PlanSwitchStore(db(),config()['db']['prefix']);
        if($store->load($id,$clientId)!==null)throw new RuntimeException('Plan switch quote identity already exists; review the retained quote.');
        $snapshot=[
            'owner'=>(int)$owner['id'],'authority'=>hash('sha256',(string)$owner['auth_version']),
            'customer'=>$client['name'],'email'=>$client['email'],'client_version'=>hash('sha256',(string)$client['auth_version']),
            'source'=>$binding,'offer'=>$target,'delivery'=>$delivery,'licensing'=>$targetPolicy,'policy'=>$policy,'id'=>$id,'client_id'=>$clientId
        ];
        if($preview)return ['quote'=>$quote,'snapshot'=>$snapshot];
        if($review!==null&&$snapshot!==$review)throw new AdminCorrectiveException('The customer, license or offer changed. Prepare a fresh review.');
        $store->create($quote);
        license_audit((int)$owner['id'],'software.plan_switch.quote','Plan switch '.$id.' quote '.$quote->quoteHash());
        return ['quote'=>$quote];
    }));
}

/**
 * Withdraw only an exact, unpaid quote. This does not cancel a subscription,
 * refund a payment or modify an entitlement. The administration controller checks POST and CSRF. Pending or uncertain payments must remain reviewable.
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

/** Pin an authenticated sandbox merchant before any readback or later dispatch design. */
function software_plan_switch_owner_payment_bind_sandbox(string $id,int $clientId,int $revision,string $hash,
    int $catalogRevision,string $expectedReviewHash,string $attemptId,int $gatewayRevision):array{
    return software_plan_switch_owner_payment_admit($id,$clientId,$revision,$hash,$catalogRevision,$expectedReviewHash,false,$attemptId,false,false,$gatewayRevision);
}

/**
 * A null review means preview only. Confirmation replays all four transitions
 * under a single lock and transaction. Nothing here sends a provider request.
 */
function software_plan_switch_portal_invoice(string $id,int $clientId,string $hash,?string $reviewHash=null):array{
    $commit=$reviewHash!==null;
    return software_plan_switch_owner_payment_admit($id,$clientId,2,$hash,null,$reviewHash,$commit,null,false,false,null,$commit);
}

/** Only the original owner can select sandbox reporting for a reviewed portal hold.
 * The merchant pin cannot be repurposed as evidence of a production payment.
 */
function software_plan_switch_portal_sandbox_bind(string $id,int $clientId,string $hash,string $attempt,
    int $gatewayRevision,string $account):array{
    if(PHP_SAPI!=='cli'&&!https_request())throw new AdminCorrectiveException('Sandbox reporting requires HTTPS.');
    if(!preg_match('/^[a-f0-9]{64}$/D',$account))throw new InvalidArgumentException('Review the current sandbox account.');
    $status=software_plan_switch_owner_payment_status($id,$clientId,$hash,$attempt);
    if($status['revision']!==6||!$status['held_invoice']||$status['sandbox_binding']!==null){
        throw new AdminCorrectiveException('Review the current unbound held invoice.');
    }
    return software_plan_switch_owner_payment_admit($id,$clientId,6,$hash,null,$status['reservation']['review_hash'],
        false,$attempt,false,false,$gatewayRevision,null,$account);
}

/** Internal transaction boundary shared by review, reservation, claim, billing hold and invoice. */
function software_plan_switch_owner_payment_admit(string $id,int $clientId,int $revision,string $hash,
    ?int $catalogRevision,?string $expectedReviewHash,bool $reserve,?string $claimAttemptId=null,bool $holdBilling=false,bool $bindInvoice=false,?int $sandboxRevision=null,?bool $portalInvoice=null,?string $portalAccount=null):array{
    if($portalAccount!==null&&($sandboxRevision===null||$portalInvoice!==null)){
        throw new InvalidArgumentException('Sandbox reporting requires an exact merchant binding.');
    }
    if($portalInvoice!==null&&($revision!==2||$claimAttemptId!==null||$holdBilling||$bindInvoice||$sandboxRevision!==null
        ||$reserve!==$portalInvoice||$reserve!==($expectedReviewHash!==null))){
        throw new InvalidArgumentException('Review the accepted quote before preparing a held invoice.');
    }
    // Keep the single-step service and the portal path on the same checks.
    $step=static function(int $revision,bool $reserve,?string $claimAttemptId,bool $holdBilling,bool $bindInvoice)
        use($id,$clientId,$hash,$catalogRevision,$expectedReviewHash,$sandboxRevision,$portalInvoice,$portalAccount):array{
        $claim=$claimAttemptId!==null;$bindSandbox=$sandboxRevision!==null;
        if($clientId<1||$revision!==($bindSandbox?6:($bindInvoice?5:($holdBilling?4:($claim?3:2))))||(($holdBilling||$bindInvoice||$bindSandbox)&&!$claim)||((int)$holdBilling+(int)$bindInvoice+(int)$bindSandbox>1)||($bindSandbox&&$sandboxRevision<1)||($portalInvoice===null&&$portalAccount===null&&$catalogRevision<1)||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,95}$/D',$id)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
            ||($claim&&($reserve||!preg_match('/^[a-f0-9]{64}$/D',$claimAttemptId)))||(($reserve||$claim)&&$expectedReviewHash===null)||($expectedReviewHash!==null&&!preg_match('/^[a-f0-9]{64}$/D',$expectedReviewHash))){
            throw new InvalidArgumentException('Review the exact accepted plan switch before preparing payment.');
        }
        if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before reviewing plan switch payment.');
        $owner=staff_owner('');
        staff_require('catalog.manage');
        if(($owner['role']??null)!=='owner')throw new RuntimeException('A currently authorized owner account is required.');
        if(!software_plan_switch_ready()||!catalog_ready()||!ledger_ready())throw new RuntimeException('Plan switch payment review storage is unavailable.');
        if(($portalInvoice!==null||$bindInvoice||$bindSandbox)&&!software_plan_switch_invoice_ready())throw new RuntimeException('Held plan switch invoice storage is unavailable.');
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
            throw new RuntimeException($bindSandbox?'The held invoice is unavailable or has changed.':($bindInvoice?'The held billing intent is unavailable or has changed.':($holdBilling?'The claimed payment attempt is unavailable or has changed.':($claim?'The unclaimed payment reservation is unavailable or has changed.':'The accepted plan switch is unavailable or has changed.'))));
        }
        if(($portalInvoice!==null||$portalAccount!==null)&&!software_plan_switch_portal_consent($switch,true)){
            throw new AdminCorrectiveException('The customer acceptance receipt could not be verified. Preserve the quote for review.');
        }
        $reviewHistoryHash=$checkpoints[$id]['history_hash'];
        if($claim){
            $reservation=$switch->paymentReservation();
            $dispatchClaim=$switch->paymentDispatchClaim();
            $billingIntent=$switch->paymentBillingIntent();
            $heldInvoice=$switch->paymentHeldInvoice();
            if($reservation===null||($bindSandbox?($dispatchClaim===null||$billingIntent===null||$heldInvoice===null||$switch->paymentSandboxBinding()!==null)
                :($bindInvoice?($dispatchClaim===null||$billingIntent===null||$heldInvoice!==null)
                :($holdBilling?($dispatchClaim===null||$billingIntent!==null):$dispatchClaim!==null)))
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
        // A stored site pin or a newly registered site must never bypass portal revalidation
        // when the internal reservation service is called directly.
        if(software_plan_switch_site_review_required($switch)||$portalInvoice!==null||$portalAccount!==null
            ||software_product_model_entitlement_rules_for_product($target['product_id'],false,true)!==null){
            $offer=software_plan_switch_portal_offer($switch,true);
            if(!$offer)throw new AdminCorrectiveException('The accepted terms are no longer current. Request a new quote.');
            if($portalInvoice!==null||$portalAccount!==null)$catalogRevision=(int)$offer[0]['revision'];
        }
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
        if($bindSandbox){
            $context=software_plan_switch_sandbox_context($sandboxRevision);
            if($portalAccount!==null&&!hash_equals($context['account_sha256'],$portalAccount)){
                throw new AdminCorrectiveException('The sandbox merchant changed. Review the account again.');
            }
            software_plan_switch_sandbox_reference_assert($heldInvoice);
            $switch->bindSandboxReadback($claimAttemptId,$context['account_sha256'],$sandboxRevision,
                'owner:'.(int)$owner['id'],gmdate('Y-m-d\TH:i:s\Z'));
            $next=$store->append($revision,$switch);
            $binding=$switch->paymentSandboxBinding();
            if($binding===null)throw new LogicException('Sandbox readback binding history is missing.');
            license_audit((int)$owner['id'],'software.plan_switch.bind_sandbox','Plan switch '.$id.' sandbox binding '.$binding['sha256']);
            return ['switch_id'=>$id,'quote_hash'=>$hash,'revision'=>$next,'state'=>$switch->state(),
                'held_invoice'=>$heldInvoice,'sandbox_binding'=>$binding];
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
        if(!$reserve){
            if($portalInvoice===false)$review+=['source_license'=>$switch->source['license_id'],
                'target_sku'=>$target['sku'],'terms'=>$product['terms'],'effective_at'=>$switch->policy['effective_at']];
            return $review+['review_hash'=>$reviewHash];
        }
        // Still under the owner/customer/history/source/catalog locks. No
        // provider action or dispatch token may be generated by this call.
        $switch->reservePayment($reviewHash,'owner:'.(int)$owner['id'],gmdate('Y-m-d\TH:i:s\Z'));
        $next=$store->append($revision,$switch);
        $reservation=$switch->paymentReservation();
        if($reservation===null)throw new LogicException('Payment reservation history is missing.');
        license_audit((int)$owner['id'],'software.plan_switch.reserve','Plan switch '.$id.' attempt '.$reservation['attempt_id']);
        return ['switch_id'=>$id,'quote_hash'=>$hash,'revision'=>$next,'state'=>$switch->state(),
            'reservation'=>$reservation];
    };
    return staff_locked(fn()=>staff_transaction(static function()use($step,$revision,$reserve,$claimAttemptId,$holdBilling,$bindInvoice,$portalInvoice):array{
        $result=$step($revision,$reserve,$claimAttemptId,$holdBilling,$bindInvoice);
        if($portalInvoice!==true)return $result;
        $attempt=$result['reservation']['attempt_id'];
        $step(3,false,$attempt,false,false);
        $step(4,false,$attempt,true,false);
        return $step(5,false,$attempt,false,true);
    }));
}


/**
 * Read the historical reservation and dispatch claim after a lost response,
 * even if commerce has subsequently drifted. This is recovery information
 * only: current state may require separate reconciliation, never a new charge.
 */
function software_plan_switch_owner_payment_status(string $id,int $clientId,string $hash,string $attemptId):array{
    return staff_locked(fn()=>staff_transaction(function()use($id,$clientId,$hash,$attemptId):array{
        [$switch,$invoice]=software_plan_switch_attempt_locked($id,$clientId,$hash,$attemptId);
        $reservation=$switch->paymentReservation();
        return ['switch_id'=>$id,'quote_hash'=>$hash,'revision'=>count($switch->history()),'state'=>$switch->state(),
            'reservation'=>$reservation,'claim'=>$switch->paymentDispatchClaim(),'billing_intent'=>$switch->paymentBillingIntent(),
            'portal_consent'=>$invoice!==null&&software_plan_switch_portal_consent($switch,false),
            'quoted_rights'=>software_plan_switch_quoted_rights($switch),
            'held_invoice'=>$invoice,'sandbox_binding'=>$switch->paymentSandboxBinding(),'payment_evidence'=>$switch->paymentEvidence()];
    }));
}

// Both inspection and escalation recheck the journal and immutable invoice under lock.
function software_plan_switch_attempt_locked(string $id,int $clientId,string $hash,string $attemptId):array{
    if(!db()->inTransaction())throw new LogicException('Plan switch review requires a transaction.');
    if($clientId<1||!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,95}$/D',$id)
        ||!preg_match('/^[a-f0-9]{64}$/D',$hash)||!preg_match('/^[a-f0-9]{64}$/D',$attemptId)){
        throw new InvalidArgumentException('Review the exact plan switch and payment attempt.');
    }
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
    return [$switch,$invoice,$owner,$store];
}

function software_plan_switch_review_reasons():array{
    return ['unconfirmed'=>'Payment outcome unknown','duplicate'=>'Possible duplicate payment',
        'dispute'=>'Dispute or reversal reported','source'=>'Existing subscription or license changed'];
}

/** Recover the controlled reason only when it matches this precise owner event. */
function software_plan_switch_review_label(array $record):?string{
    if($record['state']!==PlanSwitch::PAYMENT_REVIEW||!$record['held_invoice'])return null;
    foreach(software_plan_switch_review_reasons() as $code=>$label){
        $digest=hash('sha256',implode('|',['cwp-switch-review-v1',$record['quote_hash'],$record['reservation']['attempt_id'],
            $record['held_invoice']['sha256'],$record['revision']-1,$record['reservation']['actor'],$code]));
        if(hash_equals($digest,(string)($record['payment_evidence']['sha256']??'')))return $label;
    }
    return null;
}

/** An owner can stop an uncertain attempt. Only independent settlement evidence can resolve it. */
function software_plan_switch_flag_payment(string $id,int $clientId,string $hash,string $attemptId,
    string $invoiceHash,int $revision,string $reason):void{
    if(!isset(software_plan_switch_review_reasons()[$reason])||!in_array($revision,[6,7],true)
        ||!preg_match('/^[0-9a-f]{64}$/D',$invoiceHash)){
        throw new InvalidArgumentException('Select a reason and review the exact held invoice.');
    }
    staff_locked(fn()=>staff_transaction(function()use($id,$clientId,$hash,$attemptId,$invoiceHash,$revision,$reason):void{
        [$switch,$invoice,$owner,$store]=software_plan_switch_attempt_locked($id,$clientId,$hash,$attemptId);
        $actor='owner:'.(int)$owner['id'];
        if($switch->paymentReservation()['actor']!==$actor||$switch->state()!==PlanSwitch::PAYMENT_PENDING
            ||count($switch->history())!==$revision||!$invoice||$invoice['payable']!==false
            ||!hash_equals($invoice['sha256'],$invoiceHash)||!hash_equals($invoice['attempt_id'],$attemptId)){
            throw new AdminCorrectiveException('The held invoice changed or is already under review. Reload its history.');
        }
        $evidence=hash('sha256',implode('|',['cwp-switch-review-v1',$hash,$attemptId,$invoiceHash,$revision,$actor,$reason]));
        $switch->recordPayment('unknown',$evidence,$actor,gmdate('Y-m-d\TH:i:s\Z'));
        $store->append($revision,$switch);
        license_audit((int)$owner['id'],'software.plan_switch.review','Attempt '.$attemptId.' reason '.$reason.' evidence '.$evidence);
    }));
}

/** Redacted owner projection. Never copy credentials into the form or session. */
function software_plan_switch_sandbox_public_context(int $revision):array{
    return staff_locked(fn()=>staff_transaction(static function()use($revision):array{
        if(support_current()||array_key_exists('support',$_GET)||staff_owner('')['role']!=='owner'){
            throw new AdminCorrectiveException('Leave support and sign in as owner.');
        }
        staff_require('catalog.manage');
        $gateway=software_plan_switch_sandbox_context($revision);
        return ['revision'=>$gateway['revision'],'account_sha256'=>$gateway['account_sha256']];
    }));
}

/** Server-side context only; never include credentials in journal, output or audit. */
function software_plan_switch_sandbox_context(int $expectedRevision):array{
    require_once CWP_CODE_ROOT.'/app/billing/payments.php';
    if(!db()->inTransaction())throw new LogicException('Sandbox gateway context needs its owning transaction.');
    if(!payments_ready())throw new RuntimeException('Sandbox readback gateway is unavailable.');
    $mode=one('SELECT value FROM '.table('settings').' WHERE name=? FOR UPDATE',['software_gateway_mode']);
    if(($mode['value']??null)!=='sandbox')throw new RuntimeException('Sandbox readback requires sandbox gateway mode.');
    $row=one('SELECT credentials,revision,validation FROM '.table('payment_gateways').' WHERE environment=? FOR UPDATE',['sandbox']);
    if(!$row||(int)$row['revision']!==$expectedRevision||$row['validation']!=='authenticated'||$row['credentials']===''){
        throw new RuntimeException('Review the currently authenticated sandbox gateway revision.');
    }
    $credentials=payments_unseal('sandbox',(string)$row['credentials']);
    if(!is_string($credentials['api_login_id']??null)||$credentials['api_login_id']===''
        ||!is_string($credentials['transaction_key']??null)||$credentials['transaction_key']===''){
        throw new RuntimeException('Sandbox readback gateway is unavailable.');
    }
    return ['account_sha256'=>hash('sha256','sandbox|'.$credentials['api_login_id']),
        'revision'=>$expectedRevision,'credentials'=>$credentials];
}

/** The short provider invoice field must be unambiguous across all retained invoices. */
function software_plan_switch_sandbox_reference_assert(array $invoice):void{
    if(!db()->inTransaction()||!software_plan_switch_invoice_ready())throw new RuntimeException('Held plan switch invoice storage is unavailable.');
    $rows=all('SELECT switch_id,invoice_id FROM '.table('software_plan_switch_invoices')
        .' WHERE invoice_id LIKE ? LIMIT 2 FOR UPDATE',[substr($invoice['invoice_id'],0,18).'%']);
    if(count($rows)!==1||$rows[0]['switch_id']!==$invoice['switch_id']||$rows[0]['invoice_id']!==$invoice['invoice_id']){
        throw new RuntimeException('Sandbox merchant invoice reference is ambiguous; preserve and review it.');
    }
}

/** Pure redacted proof validation. This cannot mark an invoice or switch paid. */
function software_plan_switch_sandbox_proof(array $binding,#[SensitiveParameter]string $transactionId,#[SensitiveParameter]?array $merchant,#[SensitiveParameter]?array $details):array{
    require_once CWP_CODE_ROOT.'/app/billing/authorize.php';
    require_once CWP_CODE_ROOT.'/app/billing/authorize_net_contract.php';
    if(($binding['environment']??null)!=='sandbox'||($binding['currency']??null)!=='USD'
        ||!authorize_sandbox_ok($merchant)||($merchant['isTestMode']??null)!==false||($merchant['currencies']??null)!==['USD']){
        throw new RuntimeException('Sandbox merchant could not be verified as USD-only with test mode off.');
    }
    $tx=$details['transaction']??null;
    if(!preg_match('/^[1-9][0-9]{0,19}$/D',$transactionId)||!authorize_sandbox_ok($details)||!is_array($tx)
        ||($tx['transId']??null)!==$transactionId||($tx['transactionType']??null)!=='authCaptureTransaction'
        ||($tx['transactionStatus']??null)!=='settledSuccessfully'||!in_array($tx['responseCode']??null,[1,'1'],true)
        ||($tx['order']['invoiceNumber']??null)!==$binding['merchant_reference']
        ||($tx['customer']['id']??null)!==$binding['customer_reference']
        ||software_charge_exact_cents($tx['authAmount']??null)!==$binding['amount_cents']
        ||software_charge_exact_cents($tx['settleAmount']??null)!==$binding['amount_cents']
        ||!empty($tx['splitTenderId'])||isset($tx['subscription'])
        ||(array_key_exists('currencyCode',$tx)&&$tx['currencyCode']!=='USD')){
        throw new RuntimeException('Sandbox transaction is not an exact settled readback for this held invoice.');
    }
    $proof=['format'=>'cwp-plan-switch-sandbox-settlement-review-v1','environment'=>'sandbox',
        'binding_sha256'=>$binding['sha256'],'account_sha256'=>$binding['account_sha256'],
        'gateway_revision'=>$binding['gateway_revision'],'client_id'=>$binding['client_id'],
        'attempt_id'=>$binding['attempt_id'],'invoice_id'=>$binding['invoice_id'],'invoice_sha256'=>$binding['invoice_sha256'],
        'merchant_reference'=>$binding['merchant_reference'],'amount_cents'=>$binding['amount_cents'],'currency'=>'USD',
        'transaction_sha256'=>hash('sha256','authorize-net|sandbox|'.$binding['account_sha256'].'|'.$transactionId),
        'transaction_status'=>'settledSuccessfully','settlement_authorized'=>false];
    return $proof+['sha256'=>hash('sha256',json_encode($proof,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))];
}

/**
 * Only the redacted sandbox audit records for this exact immutable binding.
 * A second distinct proof can mean a duplicate settlement. Never infer that
 * a charge is safe from missing, expired or repeated observations.
 */
function software_plan_switch_sandbox_observations(string $attempt,string $binding):array{
    if(!preg_match('/^[a-f0-9]{64}$/D',$attempt)||!preg_match('/^[a-f0-9]{64}$/D',$binding)){
        throw new InvalidArgumentException('Invalid sandbox observation identity.');
    }
    $prefix='Attempt '.$attempt.' binding '.$binding.' proof ';
    $rows=all('SELECT CAST(detail AS BINARY) AS evidence,MAX(created_at) AS observed FROM '.table('audit')
        .' WHERE action=? AND detail LIKE ? GROUP BY CAST(detail AS BINARY) ORDER BY observed DESC LIMIT 2',
        ['license.software.plan_switch.sandbox_match',$prefix.'%']);
    $invalid=false;
    foreach($rows as $row){
        if(!str_starts_with($row['evidence'],$prefix)
            ||!preg_match('/^[a-f0-9]{64}$/D',substr($row['evidence'],strlen($prefix))))$invalid=true;
    }
    return ['last'=>$rows[0]['observed']??null,'review'=>$invalid||count($rows)>1];
}

/**
 * Read-only gateway reporting. Optional local audit retains only reference hashes.
 * The provider responses
 * are never stored or returned. Reauthenticate and compare before/after
 * network reads; neither success nor failure authorizes payment, retry, grant
 * or subscription enrollment. The optional transport is CLI fixture-only.
 */
function software_plan_switch_owner_sandbox_readback(string $id,int $clientId,string $hash,string $attemptId,
    #[SensitiveParameter]string $transactionId,#[SensitiveParameter]string $password,?callable $transport=null,
    bool $auditMatch=false):array{
    if($transport!==null&&PHP_SAPI!=='cli')throw new LogicException('Fixture transport is CLI-only.');
    if(PHP_SAPI!=='cli'&&!https_request())throw new RuntimeException('Sandbox readback requires HTTPS.');
    if(!preg_match('/^[1-9][0-9]{0,19}$/D',$transactionId))throw new InvalidArgumentException('Review the exact sandbox transaction ID.');
    require_once CWP_CODE_ROOT.'/app/billing/payments.php';
    $before=software_plan_switch_owner_payment_status($id,$clientId,$hash,$attemptId);
    $binding=$before['sandbox_binding'];
    if($binding===null||$before['held_invoice']===null
        ||!in_array($before['state'],[PlanSwitch::PAYMENT_PENDING,PlanSwitch::PAYMENT_REVIEW],true)){
        throw new RuntimeException('A retained sandbox readback binding is required.');
    }
    $context=static function()use($password,$binding,$before):array{
        return staff_locked(fn()=>staff_transaction(function()use($password,$binding,$before):array{
            if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before reviewing plan switch payment.');
            $actor=payments_owner($password);staff_require('catalog.manage');
            if(($actor['role']??null)!=='owner'||$binding['actor']!=='owner:'.(int)$actor['id']){
                throw new RuntimeException('The original reviewed owner is required for sandbox readback.');
            }
            $current=software_plan_switch_sandbox_context($binding['gateway_revision']);
            if(!hash_equals($binding['account_sha256'],$current['account_sha256'])){
                throw new RuntimeException('Sandbox gateway account changed; preserve and review the attempt.');
            }
            software_plan_switch_sandbox_reference_assert($before['held_invoice']);
            return $current;
        }));
    };
    $initial=$context();
    $merchant=authorize_sandbox_call('getMerchantDetailsRequest',$initial['credentials'],[],$transport);
    if(!authorize_sandbox_ok($merchant)||($merchant['isTestMode']??null)!==false||($merchant['currencies']??null)!==['USD']){
        throw new RuntimeException('Sandbox merchant could not be verified as USD-only with test mode off.');
    }
    // The merchant lookup can outlive the owner session or the reviewed gateway revision.
    if(software_plan_switch_owner_payment_status($id,$clientId,$hash,$attemptId)!==$before||$context()!==$initial){
        throw new RuntimeException('Plan switch or sandbox gateway changed during readback; review it again.');
    }
    $details=authorize_sandbox_call('getTransactionDetailsRequest',$initial['credentials'],['transId'=>$transactionId],$transport);
    $proof=software_plan_switch_sandbox_proof($binding,$transactionId,$merchant,$details);
    $after=software_plan_switch_owner_payment_status($id,$clientId,$hash,$attemptId);
    if($after!==$before||$context()!==$initial){
        throw new RuntimeException('Plan switch or sandbox gateway changed during readback; review it again.');
    }
    if($auditMatch){
        // Re-lock the exact record after network I/O. A match is only an observation,
        // never a payment event. Keep simulated observations out of real audit results.
        staff_locked(fn()=>staff_transaction(static function()use($before,$binding,$proof,$transport):void{
            $owner=staff_owner('');
            staff_require('catalog.manage');
            if(support_current()||array_key_exists('support',$_GET)||$owner['role']!=='owner'
                ||$binding['actor']!=='owner:'.(int)$owner['id']){
                throw new AdminCorrectiveException('The original owner is required to record a sandbox observation.');
            }
            $id=$before['switch_id'];
            $row=one('SELECT revision,state,quote_hash FROM '.table('software_plan_switches')
                .' WHERE switch_id=? AND client_id=? FOR UPDATE',[$id,$binding['client_id']]);
            $invoice=one('SELECT invoice_id,attempt_id,document_hash FROM '.table('software_plan_switch_invoices')
                .' WHERE switch_id=? AND client_id=? FOR UPDATE',[$id,$binding['client_id']]);
            $store=new PlanSwitchStore(db(),config()['db']['prefix']);
            $switch=$store->load($id,$binding['client_id']);
            if(!$row||!$invoice||!$switch||$row['state']!==$before['state']||(int)$row['revision']!==$before['revision']
                ||$row['quote_hash']!==$before['quote_hash']||$switch->paymentSandboxBinding()!==$binding
                ||$store->verifyHeldInvoice($switch)!==$before['held_invoice']
                ||$invoice['attempt_id']!==$binding['attempt_id']||$invoice['invoice_id']!==$binding['invoice_id']
                ||$invoice['document_hash']!==$binding['invoice_sha256']
                ||software_plan_switch_sandbox_context($binding['gateway_revision'])['account_sha256']!==$binding['account_sha256']){
                throw new AdminCorrectiveException('The held invoice or gateway changed during reporting.');
            }
            software_plan_switch_sandbox_reference_assert($before['held_invoice']);
            $action=$transport===null?'software.plan_switch.sandbox_match':'software.plan_switch.fixture_match';
            $detail='Attempt '.$binding['attempt_id'].' binding '.$binding['sha256'].' proof '.$proof['sha256'];
            if(!one('SELECT id FROM '.table('audit').' WHERE action=? AND detail=? LIMIT 1',['license.'.$action,$detail])){
                license_audit((int)$owner['id'],$action,$detail);
            }
        }));
    }
    return $proof;
}

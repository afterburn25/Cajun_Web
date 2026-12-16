<?php
/** Owner-authenticated, unrouted quote creation for retained perpetual grants. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}

require_once CWP_CODE_ROOT.'/database/migrations/software_plan_switch_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
require_once CWP_CODE_ROOT.'/app/billing/catalog.php';

use CajunWebPro\Foundation\Software\PlanSwitch;
use CajunWebPro\Foundation\Software\PlanSwitchStore;

/**
 * Persist a quote from actual license and catalog records, not submitted SKU,
 * price or customer attributes. This first slice intentionally supports only
 * standard perpetual predecessors. Recurring paid-through proof requires a
 * separate retained-order/subscription binding and is not inferred from term
 * or a manually issued expiry.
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
        $license=one('SELECT l.customer_id,l.product_id,l.is_active,l.is_master,e.license_type,e.expires_at '
            .'FROM '.table('website_licenses').' l JOIN '.table('software_entitlements').' e ON e.license_id=l.id '
            .'WHERE l.id=? FOR UPDATE',[$licenseId]);
        if(!$license||(int)$license['customer_id']!==$clientId||(int)$license['is_active']!==1||(int)$license['is_master']!==0){
            throw new InvalidArgumentException('Select an active software license belonging to this customer.');
        }
        $sourceProduct=one('SELECT id,sku,family,term FROM '.table('catalog_products').' WHERE sku=? FOR UPDATE',[$license['product_id']]);
        if(!$sourceProduct||$sourceProduct['family']!=='software'||$sourceProduct['term']!=='once'
            ||$license['license_type']!=='standard'||$license['expires_at']!==null){
            throw new RuntimeException('Only an active perpetual software predecessor is supported by this quote adapter.');
        }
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
            ['license_id'=>$licenseId,'product_id'=>(int)$sourceProduct['id'],'sku'=>(string)$sourceProduct['sku'],
                'cadence'=>'once','paid_through'=>null,'perpetual'=>true],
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

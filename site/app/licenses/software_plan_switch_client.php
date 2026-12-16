<?php
/** Unrouted, current-primary-client decision adapter; no billing or grant actions. */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

require_once CWP_CODE_ROOT.'/database/migrations/software_plan_switch_migrate.php';
require_once CWP_CODE_ROOT.'/app/billing/software_client.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';

use CajunWebPro\Foundation\Software\PlanSwitch;
use CajunWebPro\Foundation\Software\PlanSwitchStore;

/**
 * Record only a decision on an already stored quote. The HTTP caller must
 * separately enforce POST and CSRF. No route is registered in this slice.
 * Future payment admission must independently revalidate all commercial
 * policy, catalog and entitlement bindings before reserving an attempt.
 */
function software_plan_switch_client_decide(string $id,int $revision,string $hash,string $decision): int {
    if(!in_array($decision,['accept','decline'],true)||$revision!==1
        ||!preg_match('/^[a-f0-9]{64}$/D',$hash)){
        throw new InvalidArgumentException('Review the exact plan switch quote before deciding.');
    }
    return staff_transaction(function()use($id,$revision,$hash,$decision):int{
        $client=software_current_client((int)($_SESSION['client_id']??0));
        if(!software_plan_switch_ready())throw new RuntimeException('Plan switch storage is unavailable.');
        $clientId=(int)$client['id'];
        $store=new PlanSwitchStore(db(),config()['db']['prefix']);
        $switch=$store->load($id,$clientId);
        if($switch===null||$switch->state()!==PlanSwitch::QUOTED
            ||count($switch->history())!==$revision||!hash_equals($switch->quoteHash(),$hash)){
            throw new RuntimeException('Plan switch quote is unavailable or has changed.');
        }
        $now=gmdate('Y-m-d\TH:i:s\Z');
        if($decision==='accept'){
            if($now >= $switch->policy['effective_at'])throw new RuntimeException('Plan switch quote has expired; request a new quote.');
            $source=$switch->source;
            $license=one('SELECT l.customer_id,l.product_id,l.is_active,l.is_master,e.license_type,e.expires_at '
                .'FROM '.table('website_licenses').' l JOIN '.table('software_entitlements').' e ON e.license_id=l.id '
                .'WHERE l.id=? FOR UPDATE',[$source['license_id']]);
            $expiry=$license&&$license['expires_at']!==null
                ?str_replace(' ','T',(string)$license['expires_at']).'Z':null;
            if(!$license||(int)$license['customer_id']!==$clientId||(int)$license['is_active']!==1
                ||(int)$license['is_master']!==0||$license['product_id']!==$source['sku']
                ||$expiry!==$source['paid_through']
                ||($source['perpetual']?$license['license_type']!=='standard':
                    ($license['license_type']!=='temporary'||$expiry===null||$expiry<=$now))){
                throw new RuntimeException('The source license changed; request a new quote.');
            }
            $target=$switch->target;
            $product=one('SELECT sku,family,status,term,currency,amount_cents,setup_cents FROM '.table('catalog_products').' WHERE id=? FOR UPDATE',[$target['product_id']]);
            $policy=one('SELECT revision FROM '.table('software_product_policies').' WHERE product_id=? FOR UPDATE',[$target['product_id']]);
            if(!$product||!$policy||$product['sku']!==$target['sku']||$product['family']!=='software'
                ||$product['status']!=='published'||$product['term']!==$target['cadence']
                ||$product['currency']!==$target['currency']||(int)$product['amount_cents']!==$target['amount_cents']
                ||(int)$product['setup_cents']!==0||(int)$policy['revision']!==$target['policy_revision']){
                throw new RuntimeException('The target offer changed; request a new quote.');
            }
            $switch->accept($clientId,$hash,$now);
        }else{
            $switch->decline($clientId,$hash,$now);
        }
        $next=$store->append($revision,$switch);
        license_audit($clientId,'software.plan_switch.'.$decision,'Plan switch '.$id.' quote '.$hash);
        return $next;
    });
}

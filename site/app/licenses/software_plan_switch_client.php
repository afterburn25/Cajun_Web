<?php
/** Current-primary-client decision adapter; no billing or grant actions. */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

require_once CWP_CODE_ROOT.'/database/migrations/software_plan_switch_migrate.php';
require_once CWP_CODE_ROOT.'/app/billing/software_client.php';
require_once CWP_CODE_ROOT.'/app/billing/software_subscriptions.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
require_once CWP_CODE_ROOT.'/app/billing/ledger.php';
require_once CWP_CODE_ROOT.'/app/billing/software_charge_guard.php';

use CajunWebPro\Foundation\Software\PlanSwitch;
use CajunWebPro\Foundation\Software\PlanSwitchStore;

/** Historical terms only. These do not establish current access or payment. */
function software_plan_switch_quoted_rights(PlanSwitch $quote):string{
    if($quote->source['perpetual'])return 'The existing perpetual license is retained.';
    $utc=static fn(string $at):string=>str_replace('T',' ',substr($at,0,19)).' UTC';
    return 'Paid through '.$utc($quote->source['paid_through']).'. Overlap through '.$utc($quote->policy['overlap_until']).'. '
        .($quote->policy['retain_source_access']?'Existing access continues after overlap.':'Existing access ends after overlap.');
}

/** Display only. Use the replayed invoice even when the catalog has changed. */
function software_plan_switch_hold_schedule(array $invoice):array{
    $utc=static fn(string $at):string=>str_replace('T',' ',substr($at,0,19)).' UTC';
    return [
        'cadence'=>match($invoice['cadence']){'once'=>'One-time','month'=>'Monthly','year'=>'Annual'},
        'created'=>$utc($invoice['created_at']),
        'proposed'=>$utc($invoice['effective_at']),
        'start_reached'=>$invoice['effective_at']<=gmdate('Y-m-d\TH:i:s\Z'),
    ];
}

/**
 * Read a source from retained commerce authority, inside the quote/decision
 * transaction. A temporary expiration alone is NOT proof of recurring payment.
 * No gateway request, entitlement write or subscription mutation is allowed.
 */
function software_plan_switch_source_binding(int $clientId,int $licenseId):array{
    if(!db()->inTransaction())throw new LogicException('Plan switch source requires the enclosing transaction.');
    // Take the subscription lock before its entitlement, as renewal settlement
    // does. The unlocked hint is never trusted as authority.
    $hint=one('SELECT invoice_id FROM '.table('software_entitlements').' WHERE license_id=?',[$licenseId]);
    $sub=$hint&&$hint['invoice_id']!==null
        ?one('SELECT * FROM '.table('software_subscriptions').' WHERE invoice_id=? FOR UPDATE',[$hint['invoice_id']]):null;
    $license=one('SELECT l.customer_id,l.product_id,l.is_active,l.is_master,e.license_type,e.expires_at,e.updates_until,e.invoice_id,e.unit_number,e.policy_revision,e.max_installations '
        .'FROM '.table('website_licenses').' l JOIN '.table('software_entitlements').' e ON e.license_id=l.id '
        .'WHERE l.id=? FOR UPDATE',[$licenseId]);
    if(!$license||(int)$license['customer_id']!==$clientId||(int)$license['is_active']!==1||(int)$license['is_master']!==0){
        throw new InvalidArgumentException('Select an active software license belonging to this customer.');
    }
    $product=one('SELECT id,sku,family,term FROM '.table('catalog_products').' WHERE sku=? FOR UPDATE',[$license['product_id']]);
    $invalid='Only an active perpetual or verified paid recurring software predecessor is supported.';
    if(!$product||$product['family']!=='software'||!in_array($product['term'],['once','month','year'],true)){
        throw new RuntimeException($invalid);
    }
    $term=(string)$product['term'];
    $proof=['invoice_id'=>$license['invoice_id']===null?null:(int)$license['invoice_id'],
        'unit_number'=>$license['unit_number']===null?null:(int)$license['unit_number'],
        'license_policy_revision'=>(int)$license['policy_revision'],
        'max_installations'=>(int)$license['max_installations'],'updates_until'=>$license['updates_until'],
        'recurring'=>null];
    $expiry=$license['expires_at']===null?null:str_replace(' ','T',(string)$license['expires_at']).'Z';
    if($term==='once'){
        if($license['license_type']!=='standard'||$expiry!==null)throw new RuntimeException($invalid);
    }else{
        if($license['license_type']!=='temporary'||$expiry===null||$expiry<=gmdate('Y-m-d\TH:i:s\Z')
            ||$license['updates_until']!==$license['expires_at'])throw new RuntimeException($invalid);
        $error='Recurring predecessor requires an active, single-license subscription with verified paid history.';
        $invoice=(int)$license['invoice_id'];
        if(!ledger_ready()||$invoice<1||(int)$license['unit_number']!==1||!$sub
            ||(int)$sub['invoice_id']!==$invoice||(int)$sub['client_id']!==$clientId
            ||$sub['status']!=='active'||software_subscription_access_suspended($sub)
            ||$sub['billing_closed_at']!==null||!preg_match('/^[0-9]{1,25}$/D',(string)$sub['gateway_subscription_id'])
            ||(int)$sub['interval_months']!==($term==='month'?1:12)||(int)$sub['amount_cents']<1){
            throw new RuntimeException($error);
        }
        $order=one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
        if(!$order||(int)$order['quantity']!==1||(int)$order['product_id']!==(int)$product['id']
            ||(int)$order['client_id']!==$clientId||$order['sku']!==$product['sku']||$order['billing_term']!==$term){
            throw new RuntimeException($error);
        }
        $binding=software_paid_order_binding($clientId,(string)$product['sku'],$invoice,1,true,(string)$order['domain']);
        if((int)$binding['product']['id']!==(int)$product['id'])throw new RuntimeException($error);
        $snapshot=json_decode((string)$order['snapshot'],true,24,JSON_THROW_ON_ERROR);
        $amount=(int)$sub['amount_cents'];
        if((int)($snapshot['quantity']??0)!==1||(int)($snapshot['total_cents']??0)!==$amount
            ||($snapshot['currency']??null)!=='USD'||!array_key_exists('setup_cents',$snapshot)||(int)$snapshot['setup_cents']!==0){
            throw new RuntimeException($error);
        }
        // Refuse ambiguous multi-grant orders and any retained reversal/dispute.
        $grants=all('SELECT license_id FROM '.table('software_entitlements').' WHERE invoice_id=? FOR UPDATE',[$invoice]);
        if(count($grants)!==1||(int)$grants[0]['license_id']!==$licenseId)throw new RuntimeException($error);
        $merchant=$sub['gateway_account_sha256']??null;
        if(!is_string($merchant)||!preg_match('/^[a-f0-9]{64}$/D',$merchant)
            ||software_subscription_has_review($invoice))throw new RuntimeException($error);
        $receipts=all('SELECT id,invoice_id,gateway_transaction_id FROM '.table('software_subscription_receipts')
            .' WHERE subscription_invoice_id=? ORDER BY id FOR UPDATE',[$invoice]);
        if(!$receipts||(int)$receipts[0]['invoice_id']!==$invoice)throw new RuntimeException($error);
        $receiptProof=[];
        foreach($receipts as $receipt){
            $i=one('SELECT i.*,j.client_id FROM '.table('studio_invoices').' i JOIN '.table('studio_jobs').' j ON j.id=i.job_id '
                .'WHERE i.id=? FOR UPDATE',[$receipt['invoice_id']]);
            if(!$i||(int)$i['client_id']!==$clientId||$i['status']!=='paid'||$i['currency']!=='USD'
                ||(int)$i['amount_cents']!==$amount||!preg_match('/^[0-9]{5,30}$/D',(string)$receipt['gateway_transaction_id'])){
                throw new RuntimeException($error);
            }
            if((int)$i['id']===$invoice){
                software_payment_saved_quote($order,software_order_policy_snapshot($order),$i);
            }
            $entries=all('SELECT id,client_id,job_id,kind,method,amount_cents,currency,external_hash,invoice_hash FROM '
                .table('invoice_payments').' WHERE invoice_id=? FOR UPDATE',[$i['id']]);
            if(count($entries)!==1)throw new RuntimeException($error);
            $entry=$entries[0];
            if((int)$entry['client_id']!==$clientId||(int)$entry['job_id']!==(int)$i['job_id']
                ||$entry['kind']!=='gateway'||$entry['method']!=='authorize_net'||(int)$entry['amount_cents']!==$amount
                ||$entry['currency']!=='USD'||!hash_equals(hash('sha256','authorize-net|'.$receipt['gateway_transaction_id']),(string)$entry['external_hash'])
                ||!hash_equals(ledger_invoice_hash($i),(string)$entry['invoice_hash'])){
                throw new RuntimeException($error);
            }
            $receiptProof[]=['receipt_id'=>(int)$receipt['id'],'invoice_id'=>(int)$receipt['invoice_id'],
                'ledger_id'=>(int)$entry['id'],'external_hash'=>(string)$entry['external_hash'],
                'invoice_hash'=>(string)$entry['invoice_hash']];
        }
        $proof['recurring']=['order_id'=>(int)$order['id'],'order_snapshot_sha256'=>hash('sha256',(string)$order['snapshot']),
            'order_request_hash'=>(string)$order['request_hash'],'order_domain_sha256'=>hash('sha256',(string)$order['domain']),
            'subscription_id'=>(int)$sub['id'],'merchant_sha256'=>$merchant,
            'gateway_identity_sha256'=>hash('sha256',(string)$sub['gateway_subscription_id']),
            'amount_cents'=>$amount,'interval_months'=>(int)$sub['interval_months'],'receipts'=>$receiptProof];
    }
    $source=['license_id'=>$licenseId,'product_id'=>(int)$product['id'],'sku'=>(string)$product['sku'],
        'cadence'=>$term,'paid_through'=>$expiry,'perpetual'=>$term==='once'];
    $digest=hash('sha256',json_encode([
        'format'=>'cwp-plan-switch-source-v1','customer_id'=>$clientId,'source'=>$source,'proof'=>$proof],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    if($term!=='once')$source['history_sha256']=$digest;
    return ['source'=>$source,'sha256'=>$digest];
}

function software_plan_switch_source(int $clientId,int $licenseId):array{
    return software_plan_switch_source_binding($clientId,$licenseId)['source'];
}

/**
 * Reuse initial-checkout verification. A recurring standalone change with registered
 * sites binds them to the exact product. Older unscoped records remain replayable.
 */
function software_plan_switch_delivery(array $product,array $policy,bool $lock,int $clientId,array $source,?string $self=null):?array{
    require_once CWP_CODE_ROOT.'/app/billing/software_orders.php';
    $rules=software_product_model_entitlement_rules_for_product((int)$product['id'],false,$lock);
    if($rules===null&&$product['term']==='once')return null;
    if($rules!==null&&!software_order_edition_eligible($rules,$policy,$product)){
        throw new RuntimeException('Review the edition and licensing policy before switching.');
    }
    $installer=$rules===null?null:software_order_package($product,$lock);
    $suffix=$lock?' FOR UPDATE':'';
    $license=one('SELECT l.product_id,e.invoice_id FROM '.table('website_licenses').' l '
        .'JOIN '.table('software_entitlements').' e ON e.license_id=l.id '
        .'WHERE l.id=? AND l.customer_id=? AND l.is_master=0'.$suffix,[$source['license_id'],$clientId]);
    if(!$license||$license['product_id']!==$source['sku'])throw new RuntimeException('Review the source license before switching.');
    // Only a recurring predecessor's own schedule is eligible for the separate cutover process.
    $exclude=$source['perpetual']?0:(int)$license['invoice_id'];
    $rows=all('SELECT domain FROM '.table('license_domains').' WHERE license_id=? AND is_active=1 ORDER BY domain'.$suffix,
        [$source['license_id']]);
    if(!$rows&&$rules===null)return null;
    if(!$rows||count($rows)>($rules['max_installations']??$policy['max_installations'])){
        throw new RuntimeException('Review the registered sites and target installation limit before switching.');
    }
    $sites=[];
    foreach($rows as $row){
        $site=SoftwareLicensePolicy::domain($row['domain']);
        if(in_array($site,$sites,true))throw new RuntimeException('Review duplicate site registrations before switching.');
        if($product['term']!=='once')software_order_check_subscription($clientId,(int)$product['id'],$installer['group_id']??null,$site,$exclude,$lock,$self);
        $sites[]=$site;
    }
    sort($sites,SORT_STRING);
    if($rules===null)return ['standalone_product_id'=>(int)$product['id'],'sites'=>$sites];
    return ['edition'=>$rules,'installer'=>$installer,'sites'=>$sites];
}

function software_plan_switch_recurring_sites(?array $delivery,string $term):?array{
    if($delivery===null||$term==='once')return null;
    $keys=[];
    foreach($delivery['sites'] as $site){
        $keys[]=isset($delivery['standalone_product_id'])
            ?software_order_standalone_site_key($delivery['standalone_product_id'],$site)
            :software_order_site_key($delivery['installer']['group_id'],$site);
    }
    sort($keys,SORT_STRING);
    return $keys;
}

function software_plan_switch_delivery_summary(array $delivery):string{
    if(isset($delivery['standalone_product_id']))return 'Registered sites for this change: '.implode(', ',$delivery['sites']).'.';
    $rules=$delivery['edition'];
    return 'Installer '.$delivery['installer']['version'] .'. Registered sites for this change: '.implode(', ',$delivery['sites']).'. '
        .'Activation limit '.$rules['max_activations'].'. Staging domains allowed '.$rules['staging_domains']
        .'. Development domains allowed '.$rules['development_domains'].'.'
        .($rules['license_duration_days']>0?' License duration '.$rules['license_duration_days'].' days.':'');
}

/** Domain-separate owner opt-in from historical internal quotes. */
function software_plan_switch_portal_digest(string $id,array $product,array $policy,?array $delivery=null):string{
    if(trim((string)$product['terms'])==='')throw new InvalidArgumentException('The offer needs published terms.');
    $format='portal-plan-switch-v1';
    if($delivery!==null){
        $format='portal-plan-switch-v3';
        $policy=['licensing'=>$policy,'delivery'=>$delivery];
    }
    return hash('sha256',json_encode([$format,$id,(int)$product['id'],
        (int)$product['revision'],$product['sku'],$product['title'],$product['term'],
        $product['currency'],(int)$product['amount_cents'],$product['terms'],$policy],JSON_THROW_ON_ERROR));
}

function software_plan_switch_site_review_required(PlanSwitch $switch):bool{
    if(!db()->inTransaction())throw new LogicException('Site review requires a transaction.');
    return isset($switch->policy['recurring_sites'])||($switch->target['cadence']!=='once'
        &&one('SELECT id FROM '.table('license_domains').' WHERE license_id=? AND is_active=1 LIMIT 1 FOR UPDATE',
            [$switch->source['license_id']]));
}

/** Check inside the decision transaction even if the customer just loaded the page. */
function software_plan_switch_portal_offer(PlanSwitch $quote,bool $lock):?array{
    $target=$quote->target;
    $suffix=$lock?' FOR UPDATE':'';
    $offer=one('SELECT id,sku,title,term,currency,amount_cents,revision,terms FROM '.table('catalog_products')
        ." WHERE id=? AND family='software' AND status='published' AND setup_cents=0".$suffix,[$target['product_id']]);
    if(!$offer||trim($offer['terms'])===''||$offer['sku']!==$target['sku']||$offer['term']!==$target['cadence']
        ||$offer['currency']!=='USD'||$target['currency']!=='USD'||(int)$offer['amount_cents']!==$target['amount_cents'])return null;
    $row=one('SELECT revision FROM '.table('software_product_policies').' WHERE product_id=?'.$suffix,[$target['product_id']]);
    if(!$row||(int)$row['revision']!==$target['policy_revision'])return null;
    $policy=software_product_policy_current_snapshot(software_product_policy($target['product_id']));
    try{$delivery=software_plan_switch_delivery($offer,$policy,$lock,$quote->clientId,$quote->source,$quote->id);}
    catch(PDOException $error){throw $error;}
    catch(RuntimeException|InvalidArgumentException){return null;}
    if(($quote->policy['recurring_sites']??null)!==software_plan_switch_recurring_sites($delivery,$offer['term']))return null;
    if(!hash_equals($quote->policy['policy_hash'],software_plan_switch_portal_digest($quote->id,$offer,$policy,$delivery)))return null;
    return [$offer,$policy,$delivery];
}

/**
 * Record only a decision on an already stored quote. The HTTP caller must
 * separately enforce POST and CSRF. The portal also requires exact, reviewable commercial terms.
 * Future payment admission must independently revalidate all commercial
 * policy, catalog and entitlement bindings before reserving an attempt.
 */
function software_plan_switch_client_decide(string $id,int $revision,string $hash,string $decision,bool $portal=false): int {
    if(!in_array($decision,['accept','decline'],true)||$revision!==1
        ||!preg_match('/^[a-f0-9]{64}$/D',$hash)){
        throw new InvalidArgumentException('Review the exact plan switch quote before deciding.');
    }
    return staff_transaction(function()use($id,$revision,$hash,$decision,$portal):int{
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
        if($portal||PHP_SAPI!=='cli'||($decision==='accept'
            &&(software_plan_switch_site_review_required($switch)
                ||software_product_model_entitlement_rules_for_product($switch->target['product_id'],false,true)!==null))){
            $offer=software_plan_switch_portal_offer($switch,true);
            if(!$offer||($decision==='accept'&&!software_dependencies_satisfied($clientId,$offer[1]['dependency_skus']))){
                throw new RuntimeException('The terms or eligibility changed. Request a new quote.');
            }
        }
        if($decision==='accept'){
            if($now >= $switch->policy['effective_at'])throw new RuntimeException('Plan switch quote has expired; request a new quote.');
            $source=$switch->source;
            try{$current=software_plan_switch_source($clientId,$source['license_id']);}
            catch(RuntimeException|InvalidArgumentException $e){
                throw new RuntimeException('The source license changed; request a new quote.',0,$e);
            }
            if($current!==$source)throw new RuntimeException('The source license changed; request a new quote.');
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
        // Internal quotes can also have client-attributed transitions. Record
        // portal provenance only after the exact shared offer and decision pass.
        if($portal)license_audit($clientId,'software.plan_switch.portal_'.$decision,$id.' '.$hash);
        return $next;
    });
}

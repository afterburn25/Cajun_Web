<?php
/** Customer-owned software checkout orders on the existing studio ledger. */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/database/migrations/software_commerce_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_license_policy.php';
require_once CWP_CODE_ROOT.'/app/billing/catalog.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
require_once CWP_CODE_ROOT.'/app/billing/software_client.php';

/**
 * Pin only public release identity and byte evidence. Listings check availability
 * cheaply. Order creation and first payment both verify bytes under row locks.
 */
function software_order_package(array $product,bool $lock):array{
    if($lock&&!db()->inTransaction())throw new LogicException('Package verification requires a transaction.');
    $error='The software installer is unavailable or changed. Please review the offer before payment.';
    $sku=(string)$product['sku'];
    if($sku!==strtoupper(trim($sku)))throw new RuntimeException($error);
    $asset=software_product_model_release_asset($sku,null,true,$product,$lock);
    if(!$asset)throw new RuntimeException($error);
    require_once CWP_CODE_ROOT.'/app/licenses/software_assets.php';
    $path=software_asset_resolve_path($asset['file_path']);
    $bytes=(int)$asset['byte_size'];
    if(!$path||$bytes<22||$bytes>300*1024*1024||!preg_match('/^[a-f0-9]{64}$/D',$asset['sha256'])){
        throw new RuntimeException($error);
    }
    clearstatcache(true,$path);
    if(!is_readable($path)||filesize($path)!==$bytes
        ||($lock&&!hash_equals($asset['sha256'],(string)hash_file('sha256',$path)))){
        throw new RuntimeException($error);
    }
    return ['group_id'=>(int)$asset['group_id'],'release_id'=>(int)$asset['release_id'],
        'asset_id'=>(int)$asset['id'],'version'=>$asset['version'],'byte_size'=>$bytes,'sha256'=>$asset['sha256']];
}

/** Reject a sale before payment if issuance could not honor the purchased policy. */
function software_order_edition_eligible(array $rules,array $policy,array $product):bool{
    if(($product['term']??'')!=='once'&&(int)$rules['license_duration_days']>0)return false;
    return $rules['domain_mode']==='required'
        &&$rules['max_installations']===$policy['max_installations']
        &&$rules['update_months']===$policy['update_months'];
}

final class SoftwareSubscriptionOverlap extends RuntimeException {}
final class SoftwareSwitchOverlap extends RuntimeException {}

function software_order_site_key(int $groupId,string $domain):string{
    return hash('sha256','recurring-site-v1|'.$groupId.'|'.SoftwareLicensePolicy::domain($domain));
}

function software_order_standalone_site_key(int $productId,string $domain):string{
    return hash('sha256','recurring-product-site-v1|'.$productId.'|'.SoftwareLicensePolicy::domain($domain));
}

/** Check the interval between a payment reservation and a recorded subscription. */
function software_order_check_switches(int $clientId,int $productId,?int $groupId,string $domain,bool $lock,?string $self):void{
    require_once CWP_CODE_ROOT.'/database/migrations/software_plan_switch_migrate.php';
    if(!software_plan_switch_checkout_ready())return;
    $store=new \CajunWebPro\Foundation\Software\PlanSwitchStore(db(),config()['db']['prefix']);
    $productKey=software_order_standalone_site_key($productId,$domain);
    $key=$groupId===null?$productKey:software_order_site_key($groupId,$domain);
    foreach($store->recurringHolds($clientId,$lock) as $hold){
        if($hold->id===$self)continue;
        $sameProduct=(int)$hold->target['product_id']===$productId;
        if(isset($hold->policy['recurring_sites'])){
            $sites=$hold->policy['recurring_sites'];
            if(!in_array($key,$sites,true)&&!($sameProduct&&in_array($productKey,$sites,true)))continue;
        }elseif($groupId===null){
            // Historical standalone reservations did not pin a domain.
            if(!$sameProduct)continue;
        }else{
            // Older holds cannot prove which sites were reviewed. Keep their product group on hold.
            $mapping=one('SELECT e.group_id FROM '.table('software_product_offers').' f JOIN '.
                table('software_product_editions').' e ON e.id=f.edition_id WHERE f.product_id=?'.($lock?' FOR UPDATE':''),
                [$hold->target['product_id']]);
            if(!$sameProduct&&(!$mapping||(int)$mapping['group_id']!==$groupId))continue;
        }
        throw new SoftwareSwitchOverlap('Review the pending plan change with billing before enrolling for this site.');
    }
}

/**
 * A second invoice must not start another billing schedule for the same site.
 * Both order creation and enrollment already hold the primary customer's row
 * through commit. Re-read subscription state with locks at those boundaries.
 */
function software_order_check_subscription(int $clientId,int $productId,?int $groupId,string $domain,int $invoiceId,bool $lock,?string $self=null):void{
    if($lock&&!db()->inTransaction())throw new LogicException('Subscription admission requires a transaction.');
    $site=SoftwareLicensePolicy::domain($domain);
    if($productId<1||($groupId!==null&&$groupId<1))throw new LogicException('Invalid recurring software identity.');
    if(!software_subscription_binding_ready())throw new RuntimeException('Prepare subscription account records before enrolling.');
    software_order_check_switches($clientId,$productId,$groupId,$domain,$lock,$self);
    $alias='www.'.$site;
    // Older installations can sell standalone products before the edition tables exist.
    $groupJoins=$groupId===null?'':'LEFT JOIN '.table('software_product_offers').' f ON f.product_id=o.product_id '.
        'LEFT JOIN '.table('software_product_editions').' e ON e.id=f.edition_id ';
    $rows=all('SELECT o.product_id,o.snapshot,'.($groupId===null?'NULL':'e.group_id').' AS group_id,'.
        's.status,s.client_id,s.billing_closed_at,s.created_at,'.
        's.gateway_subscription_id,s.gateway_account_sha256,UTC_TIMESTAMP(6) AS checked_at FROM '.table('software_orders').' o '.
        'JOIN '.table('software_subscriptions').' s ON s.invoice_id=o.invoice_id '.$groupJoins.
        'LEFT JOIN '.table('software_entitlements').' t ON t.invoice_id=o.invoice_id '.
        'LEFT JOIN '.table('license_domains').' d ON d.license_id=t.license_id AND d.is_active=1 AND d.domain IN (?,?) '.
        'WHERE o.client_id=? AND o.invoice_id<>? AND (o.domain IN (?,?) OR d.id IS NOT NULL)'.
        ($lock?' FOR UPDATE':''),[$site,$alias,$clientId,$invoiceId,$site,$alias]);
    foreach($rows as $row){
        // Exact product identity survives a missing or changed mapping. Grouped offers also
        // share an exclusion across editions and cadences, including historical package pins.
        if((int)$row['product_id']!==$productId){
            if($groupId===null)continue;
            $prior=json_decode($row['snapshot'],true,24,JSON_THROW_ON_ERROR);
            if((int)$row['group_id']!==$groupId&&(int)($prior['software_package']['group_id']??0)!==$groupId)continue;
        }
        if((int)$row['client_id']===$clientId&&$row['status']==='cancelled'
            &&$row['billing_closed_at']!==null&&$row['billing_closed_at']>=$row['created_at']
            &&$row['billing_closed_at']<=$row['checked_at']
            &&preg_match('/^[0-9]{1,25}$/D',(string)$row['gateway_subscription_id'])
            &&preg_match('/^[a-f0-9]{64}$/D',(string)$row['gateway_account_sha256']))continue;
        throw new SoftwareSubscriptionOverlap('Review the existing subscription for this software and domain with billing before enrolling again.');
    }
}

function software_order_offer(array $product):bool {
    if(!catalog_software_setup_allowed($product))return false;
    $legacySku=preg_match('/^(SOFTWARE|WEBSITE|APP)-[A-Z0-9_-]+$/D',(string)($product['sku']??''))===1;
    if(!(($product['family']??'')==='software'||$legacySku)
        ||!in_array($product['term']??'', ['once','month','year'],true)
        ||(int)($product['id']??0)<1)return false;
    try{
        $productId=(int)$product['id'];
        $policy=software_product_policy($productId);
        $rules=software_product_model_entitlement_rules_for_product($productId,false);
        if($rules!==null){
            if(software_product_model_entitlement_rules_for_product($productId,true)===null)return false;
            software_order_package($product,false);
            if(!software_order_edition_eligible($rules,$policy,$product))return false;
        }
        return $policy['revision']>0;
    }
    catch(Throwable){return false;}
}
function software_order_policy_snapshot(array $order):array {
    $quote=json_decode((string)($order['snapshot']??''),true,24,JSON_THROW_ON_ERROR);
    if(!is_array($quote))throw new RuntimeException('Software order snapshot is invalid.');
    $policy=array_key_exists('software_policy',$quote)
        ?$quote['software_policy']
        :software_product_policy_defaults();
    if(!is_array($policy))throw new RuntimeException('Software order policy snapshot is invalid.');
    return software_product_policy_purchase_snapshot($policy);
}
function software_order_edition_rules_snapshot(array $order):?array{
    $quote=json_decode((string)($order['snapshot']??''),true,24,JSON_THROW_ON_ERROR);
    if(!is_array($quote))throw new RuntimeException('Software order snapshot is invalid.');
    $rules=$quote['software_edition_rules']??null;
    if($rules===null)return null;
    if(!is_array($rules))throw new RuntimeException('Software order edition-rule snapshot is invalid.');
    return software_product_model_rules($rules);
}

function software_order_place(array $client,int $productId,int $revision,int $quantity,
    string $domain,string $key,bool $subscribe,?int $policyRevision=null):int {
    if(!software_commerce_ready() || !catalog_ready())throw new RuntimeException('Software ordering is unavailable.');
    if(support_current())throw new RuntimeException('Purchases cannot be made in support mode.');
    if($quantity<1||$quantity>25||!preg_match('/^[a-f0-9]{64}$/D',$key)){
        throw new InvalidArgumentException('Invalid order request.');
    }
    $domain=SoftwareLicensePolicy::domain($domain);
    $clientId=(int)$client['id'];
    if(!db()->inTransaction()){
        db()->beginTransaction();
    }else throw new LogicException('Software checkout must own the transaction.');
    try{
        $account=software_current_client($clientId);
        if($policyRevision!==null&&$policyRevision<0)throw new InvalidArgumentException('Invalid software policy revision.');
        $hash=hash('sha256',json_encode([$clientId,$productId,$revision,$quantity,$domain,$subscribe,$policyRevision],JSON_THROW_ON_ERROR));
        $previous=one('SELECT * FROM '.table('software_orders').' WHERE request_key=? FOR UPDATE',[$key]);
        if($previous){
            if((int)$previous['client_id']!==$clientId||!hash_equals($previous['request_hash'],$hash))
                throw new RuntimeException('Order request was already used for a different purchase.');
            db()->commit();return (int)$previous['invoice_id'];
        }
        $quote=catalog_quote($productId,$revision,$quantity,true);
        if(!software_order_offer($quote))throw new InvalidArgumentException('Choose a published software product.');
        $policy=software_product_policy_current_snapshot(software_product_policy($productId));
        $editionRules=software_product_model_entitlement_rules_for_product($productId,false,true);
        if($editionRules!==null){
            if(!software_order_edition_eligible($editionRules,$policy,$quote)){
                throw new RuntimeException('Review the software edition and licensing policy before ordering.');
            }
            $quote['software_package']=software_order_package($quote,true);
        }
        if($quote['term']!=='once'){
            software_order_check_subscription($clientId,$productId,$quote['software_package']['group_id']??null,$domain,0,true);
        }
        if($policyRevision!==null&&(int)$policy['revision']!==$policyRevision){
            throw new RuntimeException('This software licensing policy changed. Reload and review the current entitlement terms.');
        }
        if(!software_dependencies_satisfied($clientId,$policy['dependency_skus'])){
            throw new RuntimeException('This software requires another active licensed product. Review the listed dependencies before ordering.');
        }
        if($quote['term']==='once'&&$subscribe)throw new InvalidArgumentException('One-time software does not use recurring billing consent.');
        if($quote['term']!=='once'&&!$subscribe)throw new InvalidArgumentException('Confirm the subscription period and recurring price.');
        if($quote['term']!=='once'&&(int)$quote['setup_cents']!==0)throw new InvalidArgumentException('Recurring software offers must have no one-time setup fee.');
        $quote['software_policy']=$policy;
        $quote['software_edition_rules']=$editionRules;
        $job=one('SELECT id FROM '.table('studio_jobs').' WHERE client_id=? AND title=? ORDER BY id LIMIT 1',
            [$clientId,'Software purchases']);
        $now=gmdate('Y-m-d H:i:s');
        if(!$job){
            query('INSERT INTO '.table('studio_jobs').' (client_id,title,summary,stage,milestones,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
                [$clientId,'Software purchases','Purchased software and license administration','care','', $now,$now]);
            $jobId=(int)db()->lastInsertId();
        }else $jobId=(int)$job['id'];
        $reference='SW-'.strtoupper(bin2hex(random_bytes(6)));
        query('INSERT INTO '.table('studio_invoices').' (job_id,reference,title,amount_cents,currency,instructions,created_at) VALUES (?,?,?,?,?,?,?)',
            [$jobId,$reference,$quote['title'],$quote['total_cents'],'USD',
                'Payment is required before license issuance. Checkout uses tokenized Authorize.net card submission.', $now]);
        $invoiceId=(int)db()->lastInsertId();
        query('INSERT INTO '.table('software_orders').' (client_id,invoice_id,product_id,sku,quantity,domain,request_key,request_hash,snapshot,billing_term,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
            [$clientId,$invoiceId,$productId,$quote['sku'],$quantity,$domain,$key,$hash,
                json_encode($quote,JSON_THROW_ON_ERROR),$quote['term'],$now]);
        db()->commit();return $invoiceId;
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}

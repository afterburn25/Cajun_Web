<?php
/**
 * Session-backed, non-mutating administration flow for software-license review.
 *
 * The current catalog can expose normalized software -> edition -> offer
 * relationships. Preserved products without that relationship remain available
 * as separate compatibility groups without parsing their title or SKU.
 */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/licenses/software_license_policy.php';

const SOFTWARE_LICENSE_WIZARD_SESSION = 'software_license_wizard_v1';
const SOFTWARE_LICENSE_MASTER_INTENT_SESSION = 'software_license_master_intent_v1';
const SOFTWARE_LICENSE_MASTER_RECEIPTS_SESSION = 'software_license_master_receipts_v1';

function software_license_wizard_identity(string $value,string $label):string{
    $value=trim($value);
    if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,79}$/D',$value)){
        throw new InvalidArgumentException($label.' identity is invalid.');
    }
    return $value;
}

function software_license_wizard_label(string $value,string $label,int $max=120):string{
    $value=trim(preg_replace('/\s+/u',' ',$value)??'');
    if($value===''||strlen($value)>$max||str_contains($value,"\0")){
        throw new InvalidArgumentException($label.' is invalid.');
    }
    return $value;
}

function software_license_wizard_term_label(string $term):string{
    return match($term){'once'=>'One-time','month'=>'Monthly','year'=>'Annual',default=>throw new InvalidArgumentException('Software billing term is invalid.')};
}

/** Validate the exact normalized edition-rule contract; ungrouped fallback has null rules. */
function software_license_wizard_rules(mixed $rules,bool $required=false):?array{
    if($rules===null){
        if($required)throw new RuntimeException('Normalized software edition rules are missing.');
        return null;
    }
    $ranges=['max_installations'=>[1,25],'max_activations'=>[1,100],'license_duration_days'=>[0,3650],
        'update_months'=>[0,120],'support_months'=>[0,120],'staging_domains'=>[0,25],'development_domains'=>[0,25],
        'revision'=>[1,2147483647]];
    $expected=['domain_mode',...array_keys($ranges)];$actual=is_array($rules)?array_keys($rules):[];sort($expected);sort($actual);
    if(!is_array($rules)||$actual!==$expected||!is_string($rules['domain_mode']??null)
        ||!in_array($rules['domain_mode'],['required','optional','none'],true)){
        throw new RuntimeException('Normalized software edition rules are invalid.');
    }
    $normalized=['domain_mode'=>$rules['domain_mode']];
    foreach($ranges as $name=>[$minimum,$maximum]){
        if(!is_int($rules[$name]??null)||$rules[$name]<$minimum||$rules[$name]>$maximum){
            throw new RuntimeException('Normalized software edition rules are invalid.');
        }
        $normalized[$name]=$rules[$name];
    }
    return $normalized;
}

/**
 * @param array $products Current catalog rows: id, sku, title, term.
 * @param array $relationships Optional normalized rows containing software_key,
 * software_name, edition_key, edition_name, product_id, billing_term and rules.
 */
function software_license_wizard_catalog(array $products,array $relationships=[]):array{
    if(!array_is_list($products)||count($products)>500||!array_is_list($relationships)||count($relationships)>1500){
        throw new InvalidArgumentException('Software license catalog is invalid.');
    }
    $byId=[];
    foreach($products as $product){
        if(!is_array($product))throw new InvalidArgumentException('Software license catalog is invalid.');
        $id=$product['id']??null;$sku=$product['sku']??null;$title=$product['title']??null;$term=$product['term']??null;
        if(!is_int($id)&&!(is_string($id)&&preg_match('/^[1-9][0-9]{0,9}$/D',$id)))throw new InvalidArgumentException('Software product identity is invalid.');
        $id=(int)$id;
        if($id<1||isset($byId[$id])||!is_string($sku)||!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$sku)
            ||!is_string($title)||!is_string($term))throw new InvalidArgumentException('Software product identity is invalid.');
        $licensePolicy=$product['license_policy']??null;
        if($licensePolicy!==null&&(!is_array($licensePolicy)||!is_int($licensePolicy['revision']??null)
            ||!is_int($licensePolicy['max_installations']??null)||!is_int($licensePolicy['update_months']??null))){
            throw new InvalidArgumentException('Software product policy is invalid.');
        }
        $byId[$id]=['id'=>$id,'sku'=>$sku,'title'=>software_license_wizard_label($title,'Software name'),
            'term'=>$term,'term_label'=>software_license_wizard_term_label($term),'license_policy'=>$licensePolicy];
    }

    if(!$relationships){
        foreach($byId as $id=>$product){
            $relationships[]=[
                'software_key'=>'product:'.$id,'software_name'=>$product['title'],
                'edition_key'=>'product:'.$id,'edition_name'=>$product['title'],
                'product_id'=>$id,'billing_term'=>$product['term'],'rules'=>null,
            ];
        }
    }

    $groups=[];$assigned=[];
    foreach($relationships as $relationship){
        if(!is_array($relationship))throw new InvalidArgumentException('Software relationship is invalid.');
        $softwareKey=software_license_wizard_identity((string)($relationship['software_key']??''),'Software');
        $editionKey=software_license_wizard_identity((string)($relationship['edition_key']??''),'Edition');
        $softwareName=software_license_wizard_label((string)($relationship['software_name']??''),'Software name');
        $editionName=software_license_wizard_label((string)($relationship['edition_name']??''),'Edition name');
        $rules=software_license_wizard_rules($relationship['rules']??null);
        $productId=$relationship['product_id']??null;
        if(!is_int($productId)&&!(is_string($productId)&&preg_match('/^[1-9][0-9]{0,9}$/D',$productId))){
            throw new InvalidArgumentException('Software offering identity is invalid.');
        }
        $productId=(int)$productId;$product=$byId[$productId]??null;
        if(!$product||isset($assigned[$productId]))throw new InvalidArgumentException('Software offering relationship is incomplete or duplicated.');
        $relationshipTerm=(string)($relationship['billing_term']??'');
        if($relationshipTerm!==$product['term'])throw new InvalidArgumentException('Software offering billing term does not match its catalog product.');
        if(isset($groups[$softwareKey])&&$groups[$softwareKey]['name']!==$softwareName){
            throw new InvalidArgumentException('Software relationship has inconsistent names.');
        }
        $groups[$softwareKey]??=['key'=>$softwareKey,'name'=>$softwareName,'editions'=>[]];
        $edition=&$groups[$softwareKey]['editions'][$editionKey];
        if(isset($edition)&&($edition['name']!==$editionName||$edition['rules']!==$rules))throw new InvalidArgumentException('Edition relationship has inconsistent names or license rules.');
        $edition??=['key'=>$editionKey,'name'=>$editionName,'rules'=>$rules,'offers'=>[]];
        if(isset($edition['offers'][$product['sku']]))throw new InvalidArgumentException('Software edition contains a duplicate offering.');
        $edition['offers'][$product['sku']]=$product+['software_key'=>$softwareKey,'edition_key'=>$editionKey,'rules'=>$rules];
        $byId[$productId]=$edition['offers'][$product['sku']];
        unset($edition);$assigned[$productId]=true;
    }
    if(count($assigned)!==count($byId))throw new InvalidArgumentException('Software relationship does not cover every available product.');
    uasort($groups,static fn(array $a,array $b):int=>strnatcasecmp($a['name'],$b['name']));
    foreach($groups as &$group){
        uasort($group['editions'],static fn(array $a,array $b):int=>strnatcasecmp($a['name'],$b['name']));
        foreach($group['editions'] as &$edition){
            uasort($edition['offers'],static fn(array $a,array $b):int=>['once'=>0,'month'=>1,'year'=>2][$a['term']]<=>['once'=>0,'month'=>1,'year'=>2][$b['term']]);
        }unset($edition);
    }unset($group);
    return ['groups'=>$groups,'products'=>array_column($byId,null,'sku')];
}

function software_license_wizard_exact_sku(string $value,bool $allowEmpty=true):string{
    $value=strtoupper(trim($value));
    if($value===''&&$allowEmpty)return '';
    if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$value)){
        throw new InvalidArgumentException('Enter an exact available software SKU.');
    }
    return $value;
}

function software_license_wizard_session_sku():string{
    $stored=$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]??null;
    if(!is_array($stored)||!is_string($stored['catalog_sku']??null))return '';
    try{return software_license_wizard_exact_sku($stored['catalog_sku']);}catch(Throwable){return '';}
}

/** Build a bounded issuance catalog from normalized relationships and preserved compatibility products. */
function software_license_wizard_current_catalog(string $exactSku=''):array{
    require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';
    $exactSku=software_license_wizard_exact_sku($exactSku);
    $source=software_product_admin_search('',false);
    if($exactSku!==''&&!array_filter($source,static fn(array $row):bool=>($row['sku']??null)===$exactSku)){
        $exact=one('SELECT id,sku,title,family,term,status FROM '.table('catalog_products').
            " WHERE sku=? AND status<>'retired' AND (family='software' OR sku LIKE 'WEBSITE-%' OR sku LIKE 'SOFTWARE-%' OR sku LIKE 'APP-%')",[$exactSku]);
        if(!$exact)throw new InvalidArgumentException('That software product is unavailable or retired.');
        $source[]=$exact;
    }
    $products=[];$relationships=[];$normalized=function_exists('software_product_model_for_product');
    $exactReady=$exactSku==='';
    foreach($source as $product){
        try{$product['license_policy']=software_product_policy_current_snapshot(software_product_policy((int)$product['id']));}
        catch(Throwable){continue;/* An invalid policy remains visible in policy repair, not issuance. */}
        if($exactSku!==''&&($product['sku']??null)===$exactSku)$exactReady=true;
        $products[]=$product;
        if($normalized){
            $model=software_product_model_for_product((int)$product['id']);
            if($model===null){
                $relationships[]=['software_key'=>'product:'.$product['id'],'software_name'=>$product['title'],
                    'edition_key'=>'product:'.$product['id'],'edition_name'=>$product['title'],
                    'product_id'=>(int)$product['id'],'billing_term'=>$product['term'],'rules'=>null];
            }else{
                $group=$model['group']??null;$edition=$model['edition']??null;$offer=$model['offer']??null;
                if(!is_array($group)||!is_array($edition)||!is_array($offer)
                    ||!is_string($group['group_key']??null)||!is_string($group['name']??null)
                    ||!is_string($edition['edition_key']??null)||!is_string($edition['name']??null)
                    ||!is_int($offer['product_id']??null)||!is_string($offer['billing_term']??null)
                    ||$offer['product_id']!==(int)$product['id']){
                    throw new RuntimeException('Normalized software relationship is invalid.');
                }
                $relationships[]=['software_key'=>$group['group_key'],'software_name'=>$group['name'],
                    'edition_key'=>$edition['edition_key'],'edition_name'=>$edition['name'],
                    'product_id'=>$offer['product_id'],'billing_term'=>$offer['billing_term'],
                    'rules'=>software_license_wizard_rules($edition['rules']??null,true)];
            }
        }
    }
    if(!$exactReady)throw new AdminCorrectiveException('That software product needs a valid owner-reviewed license policy before issuance.');
    return software_license_wizard_catalog($products,$relationships);
}

/** Exact owner review for one internal master grant; no key is created here. */
function software_license_master_review(int $customerId,string $sku,string $licensee,string $purpose):array{
    require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';
    if(!software_commerce_ready())throw new AdminCorrectiveException('Software licensing is not prepared.');
    $customer=one('SELECT id,name FROM '.table('studio_clients').' WHERE id=? AND active=1',[$customerId]);
    if(!$customer)throw new InvalidArgumentException('Choose an active customer reference.');
    $licensee=trim($licensee)===''?(string)$customer['name']:software_license_wizard_label($licensee,'Licensee',190);
    $purpose=software_license_wizard_label($purpose,'Master license purpose',200);
    if(strlen($purpose)<10)throw new InvalidArgumentException('Master license purpose is required (10–200 characters).');
    SoftwareLicensePolicy::issue(SoftwareLicensePolicy::MASTER,$licensee,null,null,true,
        new DateTimeImmutable('now',new DateTimeZone('UTC')));
    $sku=strtoupper(trim($sku));
    if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$sku))throw new InvalidArgumentException('Unknown software SKU.');
    $product=one('SELECT id,sku,title,family,status,term FROM '.table('catalog_products').' WHERE sku=?',[$sku]);
    if(!$product||!catalog_is_software_product($product)||$product['status']==='retired'){
        throw new InvalidArgumentException('Choose an active registered software product.');
    }
    $term=(string)$product['term'];
    software_license_wizard_term_label($term);
    $policy=software_product_policy_current_snapshot(software_product_policy((int)$product['id']));
    return [
        'customer'=>['id'=>(int)$customer['id'],'name'=>(string)$customer['name']],
        'product'=>['id'=>(int)$product['id'],'sku'=>(string)$product['sku'],'title'=>(string)$product['title'],'billing_term'=>$term],
        'license'=>['type'=>SoftwareLicensePolicy::MASTER,'licensee'=>$licensee],
        'purpose'=>$purpose,
        'policy'=>['revision'=>$policy['revision'],'module_key'=>$policy['module_key'],'dependency_skus'=>$policy['dependency_skus'],
            'update_months'=>$policy['update_months'],'max_installations'=>$policy['max_installations']],
    ];
}

function software_license_master_review_hash(array $review):string{
    return hash('sha256',json_encode($review,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
}

function software_license_master_intent_validate(mixed $stored):array{
    if(!is_array($stored)||!is_string($stored['token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$stored['token'])
        ||!is_int($stored['created_at']??null)||!in_array($stored['status']??null,['open','issuing'],true)
        ||!is_array($stored['review']??null)||!is_string($stored['review_hash']??null)
        ||!preg_match('/^[a-f0-9]{64}$/D',$stored['review_hash'])){
        throw new AdminCorrectiveException('That internal master review is invalid. Start again.');
    }
    $review=$stored['review'];$customer=$review['customer']??null;$product=$review['product']??null;
    $license=$review['license']??null;$policy=$review['policy']??null;
    if(!is_array($customer)||!is_int($customer['id']??null)||$customer['id']<1||!is_string($customer['name']??null)
        ||!is_array($product)||!is_int($product['id']??null)||$product['id']<1||!is_string($product['sku']??null)
        ||!is_string($product['title']??null)||!is_string($product['billing_term']??null)
        ||!is_array($license)||($license['type']??null)!==SoftwareLicensePolicy::MASTER||!is_string($license['licensee']??null)
        ||!is_string($review['purpose']??null)||strlen($review['purpose'])<10||strlen($review['purpose'])>200
        ||!is_array($policy)||!is_int($policy['revision']??null)||$policy['revision']<1
        ||!hash_equals($stored['review_hash'],software_license_master_review_hash($review))){
        throw new AdminCorrectiveException('That internal master review is invalid. Start again.');
    }
    software_license_wizard_term_label($product['billing_term']);
    return $stored;
}

function software_license_master_intent_store(array $review,?int $createdAt=null):array{
    $intent=['token'=>bin2hex(random_bytes(32)),'created_at'=>$createdAt??time(),'status'=>'open','review'=>$review,
        'review_hash'=>software_license_master_review_hash($review)];
    $_SESSION[SOFTWARE_LICENSE_MASTER_INTENT_SESSION]=software_license_master_intent_validate($intent);
    return $intent;
}

function software_license_master_intent_current():?array{
    if(!array_key_exists(SOFTWARE_LICENSE_MASTER_INTENT_SESSION,$_SESSION))return null;
    return software_license_master_intent_validate($_SESSION[SOFTWARE_LICENSE_MASTER_INTENT_SESSION]);
}

function software_license_master_intent_reset():void{unset($_SESSION[SOFTWARE_LICENSE_MASTER_INTENT_SESSION]);}

function software_license_master_intent_matches_state(array $intent,array $state):bool{
    try{$intent=software_license_master_intent_validate($intent);}catch(Throwable){return false;}
    $review=$intent['review'];$licensee=$state['licensee_name']!==''?$state['licensee_name']:$review['customer']['name'];
    return $intent['status']==='open'&&($state['step']??0)===6&&($state['license_type']??'')===SoftwareLicensePolicy::MASTER
        &&($state['product_id']??'')===$review['product']['sku']&&(int)($state['customer_id']??0)===$review['customer']['id']
        &&$licensee===$review['license']['licensee']&&($state['master_purpose']??'')===$review['purpose'];
}

/** Claim once in the current locked PHP session; durable tuple idempotence is checked in the DB transaction. */
function software_license_master_intent_claim(string $token,?int $now=null):array{
    if(!preg_match('/^[a-f0-9]{64}$/D',$token))throw new AdminCorrectiveException('That internal master review is invalid. Start again.');
    $receipts=$_SESSION[SOFTWARE_LICENSE_MASTER_RECEIPTS_SESSION]??[];
    if(is_array($receipts)&&is_array($receipts[$token]??null)&&is_int($receipts[$token]['license_id']??null)){
        return ['state'=>'consumed','license_id'=>$receipts[$token]['license_id']];
    }
    $intent=software_license_master_intent_current();
    if($intent===null||!hash_equals($intent['token'],$token))throw new AdminCorrectiveException('That internal master review expired. Start again.');
    $now=$now??time();
    if($intent['created_at']>$now+60||$now-$intent['created_at']>1800){software_license_master_intent_reset();throw new AdminCorrectiveException('That internal master review expired. Start again.');}
    if($intent['status']!=='open')throw new AdminCorrectiveException('That internal master review is already being processed.');
    $intent['status']='issuing';$_SESSION[SOFTWARE_LICENSE_MASTER_INTENT_SESSION]=$intent;
    return ['state'=>'claimed','intent'=>$intent];
}

function software_license_master_intent_release(string $token):void{
    $intent=$_SESSION[SOFTWARE_LICENSE_MASTER_INTENT_SESSION]??null;
    if(is_array($intent)&&($intent['token']??null)===$token&&($intent['status']??null)==='issuing'){
        $intent['status']='open';$_SESSION[SOFTWARE_LICENSE_MASTER_INTENT_SESSION]=$intent;
    }
}

function software_license_master_intent_record(string $token,int $licenseId,?int $at=null):void{
    if(!preg_match('/^[a-f0-9]{64}$/D',$token)||$licenseId<1)throw new LogicException('Invalid internal master receipt.');
    $stored=$_SESSION[SOFTWARE_LICENSE_MASTER_RECEIPTS_SESSION]??[];$receipts=[];
    if(is_array($stored))foreach($stored as $receiptToken=>$receipt){
        if(is_string($receiptToken)&&preg_match('/^[a-f0-9]{64}$/D',$receiptToken)&&is_array($receipt)
            &&is_int($receipt['license_id']??null)&&$receipt['license_id']>0&&is_int($receipt['recorded_at']??null)){
            $receipts[$receiptToken]=['license_id'=>$receipt['license_id'],'recorded_at'=>$receipt['recorded_at']];
        }
    }
    $receipts[$token]=['license_id'=>$licenseId,'recorded_at'=>$at??time()];
    uasort($receipts,static fn(array $a,array $b):int=>(int)$a['recorded_at']<=>(int)$b['recorded_at']);
    if(count($receipts)>20)$receipts=array_slice($receipts,-20,null,true);
    $_SESSION[SOFTWARE_LICENSE_MASTER_RECEIPTS_SESSION]=$receipts;
    software_license_master_intent_reset();
}

/** Must run inside the locked issuance transaction; returns an exact prior tuple without disclosing its key. */
function software_license_master_existing_id(array $review):?int{
    if(!db()->inTransaction())throw new LogicException('Master idempotence check requires the issuance transaction.');
    $rows=all('SELECT l.id,e.licensee,e.purpose FROM '.table('website_licenses').' l JOIN '.table('software_entitlements').' e ON e.license_id=l.id'.
        ' WHERE l.customer_id=? AND l.product_id=? AND l.is_master=1 AND e.license_type=?'.
        ' AND e.policy_revision=? ORDER BY l.id DESC LIMIT 101 FOR UPDATE',[
            $review['customer']['id'],$review['product']['sku'],SoftwareLicensePolicy::MASTER,$review['policy']['revision'],
        ]);
    if(count($rows)>100)throw new RuntimeException('Too many matching internal master records require owner recovery before another key can be issued.');
    foreach($rows as $row){
        if(is_string($row['licensee']??null)&&is_string($row['purpose']??null)
            &&hash_equals($review['license']['licensee'],$row['licensee'])&&hash_equals($review['purpose'],$row['purpose'])){
            return (int)$row['id'];
        }
    }
    return null;
}

function software_license_wizard_default_state():array{
    return ['token'=>bin2hex(random_bytes(32)),'step'=>1,'software_key'=>'','edition_key'=>'','product_id'=>'',
        'catalog_sku'=>'','license_type'=>'standard','customer_id'=>0,'licensee_name'=>'','domain'=>'','expires_at'=>'','master_purpose'=>''];
}

function software_license_wizard_product(array $catalog,string $sku):array{
    $product=$catalog['products'][$sku]??null;
    if(!is_array($product))throw new InvalidArgumentException('Choose an available software offering.');
    return $product;
}

function software_license_wizard_selected(array $catalog,array $state):array{
    $group=$catalog['groups'][$state['software_key']]??null;
    $edition=is_array($group)?($group['editions'][$state['edition_key']]??null):null;
    $product=is_array($edition)?($edition['offers'][$state['product_id']]??null):null;
    if(!is_array($group)||!is_array($edition)||!is_array($product))throw new InvalidArgumentException('Choose the software, edition and billing option again.');
    return ['software'=>$group,'edition'=>$edition,'product'=>$product];
}

function software_license_wizard_selected_for_product(array $catalog,string $sku):array{
    $product=software_license_wizard_product($catalog,$sku);
    return software_license_wizard_selected($catalog,['software_key'=>$product['software_key']??'',
        'edition_key'=>$product['edition_key']??'','product_id'=>$sku]);
}

/** Enforce the normalized dimensions supported by the current manual-entitlement resolver. */
function software_license_wizard_rules_assert(array $product,string $kind,?string $domain,?string $expires,
    ?DateTimeImmutable $now=null):void{
    $rules=software_license_wizard_rules($product['rules']??null);
    if($rules===null||$kind===SoftwareLicensePolicy::MASTER)return;
    $policy=$product['license_policy']??null;
    if(is_array($policy)&&($policy['max_installations']!==$rules['max_installations']||$policy['update_months']!==$rules['update_months'])){
        throw new AdminCorrectiveException('This edition’s installation or update rules differ from its current entitlement policy. Reconcile them before manual issuance.');
    }
    if($rules['domain_mode']!=='required'){
        throw new AdminCorrectiveException('This edition uses optional or domain-free licensing, which manual issuance cannot safely represent yet. Complete resolver and entitlement storage integration first.');
    }
    SoftwareLicensePolicy::domain($domain??'');
    $days=$rules['license_duration_days'];
    if($days>0){
        if($kind===SoftwareLicensePolicy::STANDARD){
            throw new AdminCorrectiveException('This edition has a finite license-duration limit and cannot be issued as a perpetual standard license.');
        }
        if($expires===null||trim($expires)==='')throw new InvalidArgumentException('This edition requires a finite expiration within '.$days.' days.');
        $value=str_replace('T',' ',trim($expires));if(strlen($value)===16)$value.=':00';
        $utc=new DateTimeZone('UTC');$expiration=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,$utc);
        $errors=DateTimeImmutable::getLastErrors();
        if(!$expiration||($errors!==false&&($errors['warning_count']>0||$errors['error_count']>0))){
            throw new InvalidArgumentException('Use a valid UTC expiration.');
        }
        $now=($now??new DateTimeImmutable('now',$utc))->setTimezone($utc);
        if($expiration>$now->modify('+'.$days.' days')){
            throw new InvalidArgumentException('This edition limits manual licenses to '.$days.' days from issuance.');
        }
    }
    // The complete normalized rule document is snapshotted with the new
    // entitlement. Runtime installation and lifetime-activation limits use
    // that immutable copy; support/environment allowances remain retained
    // entitlement metadata for the licensed product.
}

function software_license_wizard_normalize_state(array $catalog,mixed $stored):array{
    $default=software_license_wizard_default_state();
    if(!is_array($stored)||!is_string($stored['token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$stored['token'])
        ||!is_int($stored['step']??null)||$stored['step']<1||$stored['step']>6)return $default;
    foreach(['software_key'=>80,'edition_key'=>80,'product_id'=>60,'catalog_sku'=>60,'license_type'=>20,'licensee_name'=>190,
        'domain'=>253,'expires_at'=>19,'master_purpose'=>200] as $key=>$limit){
        if(!is_string($stored[$key]??null)||strlen($stored[$key])>$limit||str_contains($stored[$key],"\0"))return $default;
    }
    if(!is_int($stored['customer_id']??null)||$stored['customer_id']<0)return $default;
    $state=$default;
    foreach(array_keys($default) as $key)if(array_key_exists($key,$stored))$state[$key]=$stored[$key];
    $state['token']=$stored['token'];$state['step']=$stored['step'];
    if($state['catalog_sku']!==''){
        try{$state['catalog_sku']=software_license_wizard_exact_sku($state['catalog_sku'],false);}
        catch(Throwable){return $default;}
        if(!isset($catalog['products'][$state['catalog_sku']]))return $default;
    }
    if($state['software_key']!==''&&!isset($catalog['groups'][$state['software_key']]))return $default;
    if($state['edition_key']!==''){
        $group=$catalog['groups'][$state['software_key']]??null;
        if(!is_array($group)||!isset($group['editions'][$state['edition_key']]))return $default;
    }
    if($state['product_id']!==''){
        try{$selected=software_license_wizard_selected($catalog,$state);}
        catch(Throwable){return $default;}
        if(($selected['product']['sku']??null)!==$state['product_id'])return $default;
    }
    return $state;
}

function software_license_wizard_state(array $catalog):array{
    $state=software_license_wizard_normalize_state($catalog,$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]??null);
    $_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$state;
    return $state;
}

function software_license_wizard_reset():void{
    unset($_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]);
    software_license_master_intent_reset();
}

function software_license_wizard_post_text(array $input,string $name,int $max):string{
    $value=$input[$name]??'';
    if(!is_string($value)||strlen($value)>$max||str_contains($value,"\0"))throw new InvalidArgumentException('Check '.str_replace('_',' ',$name).'.');
    return trim($value);
}

function software_license_wizard_bound_state(array $catalog,array $input,?int $requiredStep=null):array{
    $state=software_license_wizard_state($catalog);
    $token=software_license_wizard_post_text($input,'wizard_token',64);
    if(!hash_equals($state['token'],$token))throw new AdminCorrectiveException('This license wizard changed in another tab. Reload and review the current selections.');
    $postedStep=$input['wizard_step']??null;
    if(!is_string($postedStep)||!preg_match('/^[1-6]$/D',$postedStep)||(int)$postedStep!==$state['step']){
        throw new AdminCorrectiveException('This license wizard step is stale. Reload and review the current selections.');
    }
    if($requiredStep!==null&&($requiredStep<1||$requiredStep>6||(int)$postedStep!==$requiredStep)){
        throw new AdminCorrectiveException('This license wizard step is stale. Reload and review the current selections.');
    }
    return $state;
}

function software_license_wizard_transition(array $catalog,array $input):array{
    $state=software_license_wizard_bound_state($catalog,$input);
    $move=software_license_wizard_post_text($input,'wizard_move',12);
    if($move==='restart')return software_license_wizard_default_state();
    if($move==='back'){$state['step']=max(1,$state['step']-1);return $state;}
    if($move!=='next'||$state['step']===6)throw new InvalidArgumentException('Choose a valid license wizard action.');

    if($state['step']===1){
        $lookup=software_license_wizard_exact_sku(software_license_wizard_post_text($input,'catalog_sku',60));
        if($lookup!==''){
            $product=software_license_wizard_product($catalog,$lookup);
            $key=(string)($product['software_key']??'');
        }else{
            $key=software_license_wizard_post_text($input,'software_key',80);
            if(!isset($catalog['groups'][$key]))throw new InvalidArgumentException('Choose available software or enter its exact SKU.');
            $product=null;
            foreach($catalog['groups'][$key]['editions'] as $edition){
                foreach($edition['offers'] as $offer){$product=$offer;break 2;}
            }
            if(!is_array($product))throw new AdminCorrectiveException('That software has no available offering.');
            $lookup=(string)$product['sku'];
        }
        if(!isset($catalog['groups'][$key]))throw new InvalidArgumentException('Choose available software or enter its exact SKU.');
        $state['catalog_sku']=$lookup;$state['software_key']=$key;$state['edition_key']=$state['product_id']='';
    }elseif($state['step']===2){
        $key=software_license_wizard_post_text($input,'edition_key',80);
        $group=$catalog['groups'][$state['software_key']]??null;
        if(!is_array($group)||!isset($group['editions'][$key]))throw new InvalidArgumentException('Choose an available edition.');
        $state['edition_key']=$key;$state['product_id']='';
    }elseif($state['step']===3){
        $sku=strtoupper(software_license_wizard_post_text($input,'product_id',60));
        $type=software_license_wizard_post_text($input,'license_type',20);
        $candidate=$state;$candidate['product_id']=$sku;
        $selected=software_license_wizard_selected($catalog,$candidate);$term=$selected['product']['term'];
        if(!in_array($type,['standard','trial','temporary','master'],true))throw new InvalidArgumentException('Choose a supported license type.');
        if(in_array($term,['month','year'],true)&&$type!=='temporary'&&$type!=='master'){
            throw new InvalidArgumentException('Monthly and annual manual licenses require a finite paid-through expiration. Automatic renewal is created only by customer-authorized checkout.');
        }
        $state['product_id']=$sku;$state['license_type']=$type;
        if($type==='master'){$state['domain']=$state['expires_at']='';}
    }elseif($state['step']===4){
        $customer=$input['customer_id']??null;
        if(!is_string($customer)||!preg_match('/^[1-9][0-9]{0,9}$/D',$customer))throw new InvalidArgumentException('Choose an active customer.');
        $state['customer_id']=(int)$customer;
        $state['licensee_name']=software_license_wizard_post_text($input,'licensee_name',190);
    }else{
        $selected=software_license_wizard_selected($catalog,$state);
        if($state['license_type']==='master'){
            $purpose=software_license_wizard_post_text($input,'master_purpose',200);
            if(strlen($purpose)<10)throw new InvalidArgumentException('Describe the controlled internal staging or QA purpose (10–200 characters).');
            SoftwareLicensePolicy::issue(SoftwareLicensePolicy::MASTER,
                $state['licensee_name']!==''?$state['licensee_name']:'CajunWebPro internal staging',null,null,true,
                new DateTimeImmutable('now',new DateTimeZone('UTC')));
            $state['master_purpose']=$purpose;$state['domain']=$state['expires_at']='';
        }else{
            $domain=software_license_wizard_post_text($input,'domain',253);
            SoftwareLicensePolicy::domain($domain);
            $expiry=software_license_wizard_post_text($input,'expires_at',19);
            if($expiry!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?$/D',$expiry))throw new InvalidArgumentException('Use a valid UTC expiration.');
            if($state['license_type']==='standard'&&$expiry!=='')throw new InvalidArgumentException('Lifetime licenses do not use an expiration.');
            if($state['license_type']!=='standard'&&$expiry==='')throw new InvalidArgumentException('Trial and temporary licenses require a future expiration.');
            if(in_array($selected['product']['term'],['month','year'],true)&&$state['license_type']!=='temporary'){
                throw new InvalidArgumentException('This recurring billing option requires a temporary paid-through manual license.');
            }
            $normalizedExpiry=$expiry===''?null:str_replace('T',' ',$expiry).(strlen($expiry)===16?':00':'');
            software_license_wizard_rules_assert($selected['product'],$state['license_type'],$domain,$normalizedExpiry);
            SoftwareLicensePolicy::issue($state['license_type'],
                $state['licensee_name']!==''?$state['licensee_name']:'Selected customer',$domain,$normalizedExpiry,true,
                new DateTimeImmutable('now',new DateTimeZone('UTC')));
            $state['domain']=$domain;$state['expires_at']=$expiry;$state['master_purpose']='';
        }
    }
    $state['step']++;
    return $state;
}

function software_license_wizard_review_values(array $catalog,array $state):array{
    if(($state['step']??0)!==6)throw new AdminCorrectiveException('Complete every license wizard step before review.');
    $selected=software_license_wizard_selected($catalog,$state);
    $master=($state['license_type']??'')===SoftwareLicensePolicy::MASTER;
    $renewal=$master
        ?'Internal master key associated with the '.strtolower($selected['product']['term_label']).' catalog offer; no purchase, subscription, or renewal is created'
        :($selected['product']['term']==='once'?'One-time; no automatic renewal':'Manual paid-through access only; no automatic renewal is created');
    return $selected+['state'=>$state,'billing_label'=>$selected['product']['term_label'],'renewal'=>$renewal];
}

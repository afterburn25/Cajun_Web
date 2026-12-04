<?php
/**
 * Session-backed, non-mutating administration flow for software-license review.
 *
 * The current catalog stores independent product/offering rows and does not yet
 * persist the generic software -> edition -> offer relationship. This adapter
 * therefore treats each current product as one software/edition without parsing
 * its title or SKU. A future normalized relationship provider can pass explicit
 * rows to software_license_wizard_catalog() without changing the wizard UI.
 */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/licenses/software_license_policy.php';

const SOFTWARE_LICENSE_WIZARD_SESSION = 'software_license_wizard_v1';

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

/**
 * @param array $products Current catalog rows: id, sku, title, term.
 * @param array $relationships Optional normalized rows containing software_key,
 * software_name, edition_key, edition_name, product_id and billing_term.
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
        $byId[$id]=['id'=>$id,'sku'=>$sku,'title'=>software_license_wizard_label($title,'Software name'),
            'term'=>$term,'term_label'=>software_license_wizard_term_label($term)];
    }

    if(!$relationships){
        foreach($byId as $id=>$product){
            $relationships[]=[
                'software_key'=>'product:'.$id,'software_name'=>$product['title'],
                'edition_key'=>'product:'.$id,'edition_name'=>$product['title'],
                'product_id'=>$id,'billing_term'=>$product['term'],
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
        if(isset($edition)&&$edition['name']!==$editionName)throw new InvalidArgumentException('Edition relationship has inconsistent names.');
        $edition??=['key'=>$editionKey,'name'=>$editionName,'offers'=>[]];
        if(isset($edition['offers'][$product['sku']]))throw new InvalidArgumentException('Software edition contains a duplicate offering.');
        $edition['offers'][$product['sku']]=$product+['software_key'=>$softwareKey,'edition_key'=>$editionKey];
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

/** Current fail-closed adapter; normalized relationships are integration-owned. */
function software_license_wizard_current_catalog():array{
    require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';
    $products=[];$relationships=[];$normalized=function_exists('software_product_model_for_product');
    foreach(software_product_admin_search('',false) as $product){
        try{software_product_policy_current_snapshot(software_product_policy((int)$product['id']));}
        catch(Throwable){continue;/* An invalid policy remains visible in policy repair, not issuance. */}
        $products[]=$product;
        if($normalized){
            $model=software_product_model_for_product((int)$product['id']);
            if($model===null){
                $relationships[]=['software_key'=>'product:'.$product['id'],'software_name'=>$product['title'],
                    'edition_key'=>'product:'.$product['id'],'edition_name'=>$product['title'],
                    'product_id'=>(int)$product['id'],'billing_term'=>$product['term']];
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
                    'product_id'=>$offer['product_id'],'billing_term'=>$offer['billing_term']];
            }
        }
    }
    return software_license_wizard_catalog($products,$relationships);
}

function software_license_wizard_default_state():array{
    return ['token'=>bin2hex(random_bytes(32)),'step'=>1,'software_key'=>'','edition_key'=>'','product_id'=>'',
        'license_type'=>'standard','customer_id'=>0,'licensee_name'=>'','domain'=>'','expires_at'=>'','master_purpose'=>''];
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

function software_license_wizard_normalize_state(array $catalog,mixed $stored):array{
    $default=software_license_wizard_default_state();
    if(!is_array($stored)||!is_string($stored['token']??null)||!preg_match('/^[a-f0-9]{64}$/D',$stored['token'])
        ||!is_int($stored['step']??null)||$stored['step']<1||$stored['step']>6)return $default;
    foreach(['software_key'=>80,'edition_key'=>80,'product_id'=>60,'license_type'=>20,'licensee_name'=>190,
        'domain'=>253,'expires_at'=>19,'master_purpose'=>200] as $key=>$limit){
        if(!is_string($stored[$key]??null)||strlen($stored[$key])>$limit||str_contains($stored[$key],"\0"))return $default;
    }
    if(!is_int($stored['customer_id']??null)||$stored['customer_id']<0)return $default;
    $state=$default;
    foreach(array_keys($default) as $key)if(array_key_exists($key,$stored))$state[$key]=$stored[$key];
    $state['token']=$stored['token'];$state['step']=$stored['step'];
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

function software_license_wizard_reset():void{unset($_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]);}

function software_license_wizard_post_text(array $input,string $name,int $max):string{
    $value=$input[$name]??'';
    if(!is_string($value)||strlen($value)>$max||str_contains($value,"\0"))throw new InvalidArgumentException('Check '.str_replace('_',' ',$name).'.');
    return trim($value);
}

function software_license_wizard_transition(array $catalog,array $input):array{
    $state=software_license_wizard_state($catalog);
    $token=software_license_wizard_post_text($input,'wizard_token',64);
    if(!hash_equals($state['token'],$token))throw new RuntimeException('This license wizard changed in another tab. Reload and review the current selections.');
    $postedStep=$input['wizard_step']??null;
    if(!is_string($postedStep)||!preg_match('/^[1-6]$/D',$postedStep)||(int)$postedStep!==$state['step']){
        throw new RuntimeException('This license wizard step is stale. Reload and review the current selections.');
    }
    $move=software_license_wizard_post_text($input,'wizard_move',12);
    if($move==='restart')return software_license_wizard_default_state();
    if($move==='back'){$state['step']=max(1,$state['step']-1);return $state;}
    if($move!=='next'||$state['step']===6)throw new InvalidArgumentException('Choose a valid license wizard action.');

    if($state['step']===1){
        $key=software_license_wizard_post_text($input,'software_key',80);
        if(!isset($catalog['groups'][$key]))throw new InvalidArgumentException('Choose available software.');
        $state['software_key']=$key;$state['edition_key']=$state['product_id']='';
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
    if(($state['step']??0)!==6)throw new RuntimeException('Complete every license wizard step before review.');
    $selected=software_license_wizard_selected($catalog,$state);
    return $selected+['state'=>$state,'billing_label'=>$selected['product']['term_label'],
        'renewal'=>$selected['product']['term']==='once'?'One-time; no automatic renewal':'Manual paid-through access only; no automatic renewal is created'];
}

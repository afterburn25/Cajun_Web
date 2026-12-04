<?php
/** Generic software group, edition, offer, shared-package and wizard-draft model. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/database/migrations/software_product_model_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';

function software_product_model_group_key(string $value):string{
    $value=strtoupper(trim($value));
    if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$value)){
        throw new InvalidArgumentException('Software identity may use letters, numbers, underscores and dashes.');
    }
    return $value;
}

function software_product_model_edition_key(string $value):string{
    $value=strtoupper(trim($value));
    if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,59}$/D',$value)){
        throw new InvalidArgumentException('Edition identity may use letters, numbers, underscores and dashes.');
    }
    return $value;
}

function software_product_model_term(string $value):string{
    if(!in_array($value,['once','month','year'],true)){
        throw new InvalidArgumentException('Choose one-time, monthly or annual billing.');
    }
    return $value;
}

function software_product_model_rules(array $row):array{
    $domain=(string)($row['domain_mode']??'');
    $installations=(int)($row['max_installations']??0);
    $activations=(int)($row['max_activations']??0);
    $duration=(int)($row['license_duration_days']??-1);
    $updates=(int)($row['update_months']??-1);
    $support=(int)($row['support_months']??-1);
    $staging=(int)($row['staging_domains']??-1);
    $development=(int)($row['development_domains']??-1);
    $revision=(int)($row['revision']??0);
    if(!in_array($domain,['none','optional','required'],true)
        ||$installations<1||$installations>25||$activations<1||$activations>100
        ||$duration<0||$duration>3650||$updates<0||$updates>120||$support<0||$support>120
        ||$staging<0||$staging>25||$development<0||$development>25||$revision<1){
        throw new RuntimeException('Software edition licensing rules need review.');
    }
    return [
        'domain_mode'=>$domain,'max_installations'=>$installations,'max_activations'=>$activations,
        'license_duration_days'=>$duration,'update_months'=>$updates,'support_months'=>$support,
        'staging_domains'=>$staging,'development_domains'=>$development,'revision'=>$revision,
    ];
}

function software_product_model_group(int $groupId,bool $lock=false):array{
    if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
    if($groupId<1)throw new InvalidArgumentException('Choose a software product.');
    $suffix=$lock?' FOR UPDATE':'';
    $group=one('SELECT * FROM '.table('software_product_groups').' WHERE id=?'.$suffix,[$groupId]);
    if(!$group)throw new InvalidArgumentException('Software product not found.');
    if(!in_array($group['status'],['draft','active','retired'],true)
        ||!in_array($group['visibility'],['private','public'],true)
        ||($group['status']==='retired')!==($group['retired_at']!==null)
        ||(int)$group['revision']<1){
        throw new RuntimeException('Software product organization needs review.');
    }
    software_product_model_group_key((string)$group['group_key']);
    if(trim((string)$group['name'])===''||strlen((string)$group['name'])>120
        ||strlen((string)$group['description'])>65535||strlen((string)$group['image_ref'])>500){
        throw new RuntimeException('Software product details need review.');
    }

    $editions=all('SELECT * FROM '.table('software_product_editions').' WHERE group_id=? ORDER BY sort_order,id'.($lock?' FOR UPDATE':''),[$groupId]);
    if(count($editions)>50)throw new RuntimeException('Software product has too many editions.');
    $editionIds=[];$editionKeys=[];
    foreach($editions as &$edition){
        $id=(int)$edition['id'];$key=software_product_model_edition_key((string)$edition['edition_key']);
        if($id<1||isset($editionIds[$id])||isset($editionKeys[$key])
            ||!in_array($edition['status'],['active','retired'],true)
            ||trim((string)$edition['name'])===''||strlen((string)$edition['name'])>120
            ||strlen((string)$edition['description'])>65535||(int)$edition['revision']<1){
            throw new RuntimeException('Software edition details need review.');
        }
        $editionIds[$id]=count($editionIds);$editionKeys[$key]=true;
        $edition['id']=$id;$edition['group_id']=$groupId;$edition['edition_key']=$key;$edition['offers']=[];
    }
    unset($edition);

    if($editionIds){
        $ids=array_keys($editionIds);$marks=implode(',',array_fill(0,count($ids),'?'));
        $rules=all('SELECT * FROM '.table('software_edition_rules').' WHERE edition_id IN ('.$marks.')'.($lock?' FOR UPDATE':''),$ids);
        $seenRules=[];
        foreach($rules as $rule){
            $editionId=(int)$rule['edition_id'];
            if(!isset($editionIds[$editionId])||isset($seenRules[$editionId])){
                throw new RuntimeException('Software edition licensing rules need recovery.');
            }
            $seenRules[$editionId]=true;
            $editions[$editionIds[$editionId]]['rules']=software_product_model_rules($rule);
        }
        if(count($seenRules)!==count($editionIds))throw new RuntimeException('Software edition licensing rules are incomplete.');
    }

    if($editionIds){
        $ids=array_keys($editionIds);$marks=implode(',',array_fill(0,count($ids),'?'));
        $offers=all(
            'SELECT o.*,p.sku,p.title,p.family,p.term AS catalog_term,p.status AS catalog_status,p.currency,p.amount_cents,p.setup_cents,p.revision AS product_revision '.
            'FROM '.table('software_product_offers').' o LEFT JOIN '.table('catalog_products').' p ON p.id=o.product_id WHERE o.edition_id IN ('.$marks.') ORDER BY o.edition_id,o.sort_order,o.id'.($lock?' FOR UPDATE':''),
            $ids
        );
        $seenProducts=[];$seenTerms=[];
        foreach($offers as $offer){
            $editionId=(int)$offer['edition_id'];$productId=(int)$offer['product_id'];
            $term=software_product_model_term((string)$offer['billing_term']);
            $enabled=(int)$offer['enabled'];$trial=(int)$offer['trial_days'];
            if(!isset($editionIds[$editionId])||$productId<1||isset($seenProducts[$productId])
                ||isset($seenTerms[$editionId.'.'.$term])||!in_array($enabled,[0,1],true)
                ||$trial<0||$trial>365||$offer['sku']===null
                ||!catalog_is_software_product($offer)||(string)$offer['catalog_term']!==$term
                ||!in_array($offer['catalog_status'],['draft','published','retired'],true)
                ||(string)$offer['currency']!=='USD'||(int)$offer['product_revision']<1){
                throw new RuntimeException('Software billing offer needs review.');
            }
            $seenProducts[$productId]=true;$seenTerms[$editionId.'.'.$term]=true;
            $offer['id']=(int)$offer['id'];$offer['edition_id']=$editionId;$offer['product_id']=$productId;
            $offer['billing_term']=$term;$offer['enabled']=$enabled===1;$offer['trial_days']=$trial;
            $editions[$editionIds[$editionId]]['offers'][]=$offer;
        }
    }

    $packages=all(
        'SELECT b.group_id,b.asset_id,b.package_kind,b.sort_order,a.sku,a.version,a.title,a.sha256,a.byte_size,a.is_published,a.released_at '.
        'FROM '.table('software_product_packages').' b LEFT JOIN '.table('software_assets').' a ON a.id=b.asset_id WHERE b.group_id=? ORDER BY b.package_kind,b.sort_order,b.asset_id'.($lock?' FOR UPDATE':''),
        [$groupId]
    );
    if(count($packages)>500)throw new RuntimeException('Software product has too many package releases.');
    foreach($packages as &$package){
        if(!in_array($package['package_kind'],['full','upgrade'],true)||$package['sku']===null
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)$package['sha256'])||(int)$package['byte_size']<22
            ||!in_array((int)$package['is_published'],[0,1],true)){
            throw new RuntimeException('Software package relationship needs review.');
        }
        $package['group_id']=$groupId;$package['asset_id']=(int)$package['asset_id'];
        $package['is_published']=(int)$package['is_published']===1;
    }
    unset($package);

    $group['id']=$groupId;$group['revision']=(int)$group['revision'];
    $group['editions']=$editions;$group['packages']=$packages;
    return $group;
}

/** Return an explicit grouping context, or null for a preserved ungrouped product. */
function software_product_model_for_product(int $productId):?array{
    if($productId<1)throw new InvalidArgumentException('Choose a software product.');
    if(!software_product_model_ready())return null;
    $binding=one(
        'SELECT e.group_id FROM '.table('software_product_offers').' o JOIN '.table('software_product_editions').' e ON e.id=o.edition_id WHERE o.product_id=?',
        [$productId]
    );
    if(!$binding)return null;
    $group=software_product_model_group((int)$binding['group_id']);
    foreach($group['editions'] as $edition)foreach($edition['offers'] as $offer){
        if((int)$offer['product_id']===$productId)return ['group'=>$group,'edition'=>$edition,'offer'=>$offer];
    }
    throw new RuntimeException('Software product relationship needs recovery.');
}

function software_product_draft_document(array $document):string{
    try{$json=json_encode($document,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
    catch(JsonException){throw new InvalidArgumentException('Software draft contains unsupported values.');}
    if(strlen($json)>131072)throw new InvalidArgumentException('Software draft is too large.');
    return $json;
}

function software_product_draft_key(string $value):string{
    $value=strtolower(trim($value));
    if(!preg_match('/^[a-f0-9]{64}$/D',$value))throw new InvalidArgumentException('Reload the software draft.');
    return $value;
}

function software_product_draft_load(string $requestKey):array{
    if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
    if(support_current())throw new RuntimeException('Leave support mode before managing software drafts.');
    $actor=staff_require('catalog.manage');staff_require('staff.manage');staff_owner('');
    $key=software_product_draft_key($requestKey);
    $row=one('SELECT * FROM '.table('software_product_drafts').' WHERE request_key=? AND actor_id=?',[$key,(int)$actor['id']]);
    if(!$row)throw new InvalidArgumentException('Software draft not found.');
    try{$row['document']=json_decode((string)$row['document'],true,64,JSON_THROW_ON_ERROR);}
    catch(JsonException){throw new RuntimeException('Software draft needs recovery.');}
    if(!is_array($row['document'])||!in_array($row['state'],['editing','complete','discarded'],true)||(int)$row['revision']<1){
        throw new RuntimeException('Software draft needs recovery.');
    }
    $row['revision']=(int)$row['revision'];
    return $row;
}

/** Create or optimistically update one owner-private draft without exposing it to another administrator. */
function software_product_draft_save(string $requestKey,int $expectedRevision,array $document):array{
    $encoded=software_product_draft_document($document);
    if($expectedRevision<0)throw new InvalidArgumentException('Software draft revision is invalid.');
    $key=$requestKey===''?bin2hex(random_bytes(32)):software_product_draft_key($requestKey);
    return staff_locked(fn()=>staff_transaction(function()use($key,$expectedRevision,$encoded):array{
        if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
        if(support_current())throw new RuntimeException('Leave support mode before managing software drafts.');
        $actor=staff_require('catalog.manage');staff_require('staff.manage');staff_owner('');
        $row=one('SELECT * FROM '.table('software_product_drafts').' WHERE request_key=? FOR UPDATE',[$key]);
        $now=gmdate('Y-m-d H:i:s');
        if(!$row){
            if($expectedRevision!==0)throw new RuntimeException('Software draft changed. Reload its latest version.');
            query('INSERT INTO '.table('software_product_drafts').' (request_key,actor_id,state,document,revision,created_at,updated_at) VALUES (?,?,?,?,1,?,?)',
                [$key,(int)$actor['id'],'editing',$encoded,$now,$now]);
            $revision=1;
        }else{
            if((int)$row['actor_id']!==(int)$actor['id'])throw new RuntimeException('Software draft belongs to another administrator.');
            if($row['state']!=='editing')throw new RuntimeException('Completed or discarded software drafts cannot be changed.');
            if((int)$row['revision']!==$expectedRevision)throw new RuntimeException('Software draft changed. Reload its latest version.');
            $revision=$expectedRevision+1;
            query('UPDATE '.table('software_product_drafts').' SET document=?,revision=?,updated_at=? WHERE request_key=?',
                [$encoded,$revision,$now,$key]);
        }
        license_audit((int)$actor['id'],'software.product_draft.save','Software product draft '.$key.' revision '.$revision);
        return ['request_key'=>$key,'revision'=>$revision,'state'=>'editing','document'=>json_decode($encoded,true,64,JSON_THROW_ON_ERROR)];
    }));
}

function software_product_draft_discard(string $requestKey,int $expectedRevision):void{
    $key=software_product_draft_key($requestKey);
    staff_locked(fn()=>staff_transaction(function()use($key,$expectedRevision):void{
        if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
        if(support_current())throw new RuntimeException('Leave support mode before managing software drafts.');
        $actor=staff_require('catalog.manage');staff_require('staff.manage');staff_owner('');
        $row=one('SELECT actor_id,state,revision FROM '.table('software_product_drafts').' WHERE request_key=? FOR UPDATE',[$key]);
        if(!$row||(int)$row['actor_id']!==(int)$actor['id'])throw new InvalidArgumentException('Software draft not found.');
        if($row['state']!=='editing'||(int)$row['revision']!==$expectedRevision){
            throw new RuntimeException('Software draft changed. Reload its latest version.');
        }
        query('UPDATE '.table('software_product_drafts').' SET state=?,revision=?,updated_at=? WHERE request_key=?',
            ['discarded',$expectedRevision+1,gmdate('Y-m-d H:i:s'),$key]);
        license_audit((int)$actor['id'],'software.product_draft.discard','Discarded software product draft '.$key);
    }));
}

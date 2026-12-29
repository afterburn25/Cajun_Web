<?php
/** Generic software group, edition, offer, shared-package and wizard-draft model. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/database/migrations/software_product_model_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';

function software_product_model_group_key(string $value):string{
    $value=strtoupper(trim($value));
    if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,59}$/D',$value)){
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

/** Internal record loader. Route-facing code must use an authorized wrapper below. */
function software_product_model_group_record(int $groupId,bool $lock=false):array{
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
    $canonicalKey=software_product_model_group_key((string)$group['group_key']);
    if(!hash_equals($canonicalKey,(string)$group['group_key'])){
        throw new RuntimeException('Software product identity needs review.');
    }
    $group['group_key']=$canonicalKey;
    if(trim((string)$group['name'])===''||strlen((string)$group['name'])>120
        ||strlen((string)$group['description'])>65535||strlen((string)$group['image_ref'])>500){
        throw new RuntimeException('Software product details need review.');
    }

    $editions=all('SELECT * FROM '.table('software_product_editions').' WHERE group_id=? ORDER BY sort_order,id'.($lock?' FOR UPDATE':''),[$groupId]);
    if(count($editions)>50)throw new RuntimeException('Software product has too many editions.');
    $editionIds=[];$editionKeys=[];
    foreach($editions as &$edition){
        $id=(int)$edition['id'];$storedKey=(string)$edition['edition_key'];$key=software_product_model_edition_key($storedKey);
        if($id<1||isset($editionIds[$id])||isset($editionKeys[$key])
            ||!hash_equals($key,$storedKey)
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
    $packageIdentity=null;
    foreach($packages as &$package){
        if(!in_array($package['package_kind'],['full','upgrade'],true)||$package['sku']===null
            ||!preg_match('/^[a-f0-9]{64}$/D',(string)$package['sha256'])||(int)$package['byte_size']<22
            ||!in_array((int)$package['is_published'],[0,1],true)){
            throw new RuntimeException('Software package relationship needs review.');
        }
        if(!preg_match('/^SOFTWARE-PACKAGE-([A-F0-9]{24})-(FULL|UPGRADE)$/D',(string)$package['sku'],$identity)
            ||strtolower($identity[2])!==$package['package_kind']
            ||($packageIdentity!==null&&!hash_equals($packageIdentity,$identity[1]))
            ||one('SELECT group_id FROM '.table('software_product_packages').' WHERE asset_id=? AND group_id<>? LIMIT 1',[(int)$package['asset_id'],$groupId])){
            throw new RuntimeException('Software package role relationship needs review.');
        }
        $packageIdentity=$identity[1];
        $package['group_id']=$groupId;$package['asset_id']=(int)$package['asset_id'];
        $package['is_published']=(int)$package['is_published']===1;
    }
    unset($package);

    $releases=all(
        'SELECT * FROM '.table('software_product_releases').' WHERE group_id=? ORDER BY created_at,id'.($lock?' FOR UPDATE':''),
        [$groupId]
    );
    if(count($releases)>500)throw new RuntimeException('Software product has too many release records.');
    $packageKinds=[];
    foreach($packages as $package)$packageKinds[(int)$package['asset_id'].'.'.$package['package_kind']]=(string)$package['version'];
    foreach($releases as &$release){
        $full=(int)$release['full_asset_id'];$upgrade=$release['upgrade_asset_id']===null?null:(int)$release['upgrade_asset_id'];
        if(!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',(string)$release['version'])
            ||strlen((string)$release['release_notes'])>65535||strlen((string)$release['installation_instructions'])>65535
            ||!in_array($release['status'],['draft','published','retired'],true)
            ||!isset($packageKinds[$full.'.full'])||!hash_equals((string)$release['version'],$packageKinds[$full.'.full'])
            ||($upgrade!==null&&(!isset($packageKinds[$upgrade.'.upgrade'])
                ||!hash_equals((string)$release['version'],$packageKinds[$upgrade.'.upgrade'])))){
            throw new RuntimeException('Software release record needs review.');
        }
        $release['id']=(int)$release['id'];$release['group_id']=$groupId;
        $release['full_asset_id']=$full;$release['upgrade_asset_id']=$upgrade;
    }
    unset($release);

    $group['id']=$groupId;$group['revision']=(int)$group['revision'];
    $group['editions']=$editions;$group['packages']=$packages;$group['releases']=$releases;
    return $group;
}

function software_product_model_admin_require():array{
    if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before viewing private software organization.');
    $actor=staff_require('catalog.manage');staff_require('staff.manage');staff_owner('');
    return $actor;
}

/**
 * Bounded read-only administration projection for the licensing overview.
 * This intentionally excludes rules, packages and releases; those have their
 * own focused screens and must not turn one overview into per-product reads.
 */
function software_product_model_admin_summary(string $search='',int $page=1):array{
    software_product_model_admin_require();
    if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');

    if($page<1||$page>42949673||strlen($search)>480||!preg_match('/\A[^\x00-\x1F\x7F]{0,120}\z/u',$search)){
        throw new InvalidArgumentException('Invalid software overview filter.');
    }
    // Literal matching also handles product names containing percent and underscore.
    $where=$search===''?'':' WHERE LOCATE(?,g.name)>0 OR EXISTS (SELECT 1 FROM '.table('software_product_editions').
        ' e WHERE e.group_id=g.id AND LOCATE(?,e.name)>0)';
    $params=$search===''?[]:[$search,$search];
    // Only compare whole catalog codes. Return a match flag, never an internal identifier.
    $code=strtoupper($search);
    if(preg_match('/\A[A-Z0-9][A-Z0-9_-]{1,59}\z/',$code)){
        $where.=' OR g.id IN (SELECT se.group_id FROM '.table('catalog_products').' cp'
            .' JOIN '.table('software_product_offers').' so ON so.product_id=cp.id'
            .' JOIN '.table('software_product_editions').' se ON se.id=so.edition_id'
            ." WHERE cp.sku=? AND CAST(cp.sku AS BINARY)=? AND cp.family='software' AND cp.status IN ('draft','published') AND so.enabled=1)";
        $params[]=$code;$params[]=$code;
    }else{$code=null;}
    $groups=all('SELECT id,name,description,status,visibility,revision FROM '.table('software_product_groups').
        ' g'.$where.' ORDER BY id DESC LIMIT 101 OFFSET '.(($page-1)*100),$params);
    $truncated=count($groups)>100;if($truncated)$groups=array_slice($groups,0,100);
    $groupIndexes=[];$summary=[];
    foreach($groups as $group){
        $id=(int)($group['id']??0);$name=(string)($group['name']??'');$description=(string)($group['description']??'');
        if($id<1||isset($groupIndexes[$id])||trim($name)===''||strlen($name)>120||strlen($description)>65535
            ||!in_array($group['status']??null,['draft','active','retired'],true)
            ||!in_array($group['visibility']??null,['private','public'],true)||(int)($group['revision']??0)<1){
            throw new RuntimeException('Software product summary needs review.');
        }
        $groupIndexes[$id]=count($summary);
        $summary[]=['name'=>$name,'description'=>$description,'status'=>$group['status'],'visibility'=>$group['visibility'],'editions'=>[]];
    }
    if(!$groupIndexes)return ['groups'=>[],'truncated'=>$truncated];

    $groupIds=array_keys($groupIndexes);$groupMarks=implode(',',array_fill(0,count($groupIds),'?'));
    $editions=all('SELECT id,group_id,name,status,revision FROM '.table('software_product_editions').' WHERE group_id IN ('.$groupMarks.') ORDER BY group_id,sort_order,id LIMIT 5001',$groupIds);
    if(count($editions)>5000)throw new RuntimeException('Software product summary is too large.');
    $editionIndexes=[];$perGroup=[];
    foreach($editions as $edition){
        $id=(int)($edition['id']??0);$groupId=(int)($edition['group_id']??0);$name=(string)($edition['name']??'');
        if($id<1||isset($editionIndexes[$id])||!isset($groupIndexes[$groupId])||trim($name)===''||strlen($name)>120
            ||!in_array($edition['status']??null,['active','retired'],true)||(int)($edition['revision']??0)<1
            ||(($perGroup[$groupId]??0)+1)>50){
            throw new RuntimeException('Software edition summary needs review.');
        }
        $groupIndex=$groupIndexes[$groupId];$editionIndex=count($summary[$groupIndex]['editions']);
        $editionIndexes[$id]=[$groupIndex,$editionIndex];$perGroup[$groupId]=($perGroup[$groupId]??0)+1;
        $summary[$groupIndex]['editions'][]=['name'=>$name,'status'=>$edition['status'],'offers'=>[]];
    }
    if(!$editionIndexes)return ['groups'=>$summary,'truncated'=>$truncated];

    $editionIds=array_keys($editionIndexes);$editionMarks=implode(',',array_fill(0,count($editionIds),'?'));
    $offers=all('SELECT o.id,o.edition_id,o.billing_term,o.enabled,o.trial_days,p.sku,p.family,p.term AS catalog_term,p.status AS catalog_status,p.currency,p.amount_cents,p.setup_cents,p.revision AS product_revision FROM '.table('software_product_offers').' o JOIN '.table('catalog_products')." p ON p.id=o.product_id WHERE o.edition_id IN (".$editionMarks.") AND o.enabled=1 AND p.status<>'retired' ORDER BY o.edition_id,o.sort_order,o.id LIMIT 15001",$editionIds);
    if(count($offers)>15000)throw new RuntimeException('Software billing summary is too large.');
    $perEdition=[];$terms=[];
    foreach($offers as $offer){
        $editionId=(int)($offer['edition_id']??0);$term=(string)($offer['billing_term']??'');$trial=(int)($offer['trial_days']??-1);
        $amount=$offer['amount_cents']??null;
        $setup=$offer['setup_cents']??null;
        if((!is_int($setup)&&!is_string($setup))||!preg_match('/\A(?:0|[1-9][0-9]{0,7})\z/',(string)$setup)){
            throw new RuntimeException('Software setup fee needs review.');
        }
        if(!isset($editionIndexes[$editionId])||($offer['enabled']??null)!=1
            ||!in_array($term,['once','month','year'],true)||isset($terms[$editionId.'.'.$term])
            ||(($perEdition[$editionId]??0)+1)>3||$trial<0||$trial>365
            ||!catalog_is_software_product($offer)||($offer['catalog_term']??null)!==$term
            ||!in_array($offer['catalog_status']??null,['draft','published'],true)||($offer['currency']??null)!=='USD'
            ||(int)($offer['product_revision']??0)<1
            ||($amount!==null&&!is_int($amount)&&!(is_string($amount)&&preg_match('/^[0-9]+$/D',$amount)))){
            throw new RuntimeException('Software billing summary needs review.');
        }
        $amount=$amount===null?null:(int)$amount;if($amount!==null&&$amount<0)throw new RuntimeException('Software billing summary needs review.');
        [$groupIndex,$editionIndex]=$editionIndexes[$editionId];$terms[$editionId.'.'.$term]=true;$perEdition[$editionId]=($perEdition[$editionId]??0)+1;
        $summary[$groupIndex]['editions'][$editionIndex]['offers'][]=[
            'code_match'=>$code!==null&&$offer['sku']===$code,
            'billing_term'=>$term,'catalog_status'=>$offer['catalog_status'],'amount_cents'=>$amount,'trial_days'=>$trial,'setup_cents'=>(int)$setup,
        ];
    }
    return ['groups'=>$summary,'truncated'=>$truncated];
}

function software_product_model_group(int $groupId,bool $lock=false):array{
    software_product_model_admin_require();
    return software_product_model_group_record($groupId,$lock);
}

/** Return an explicit grouping context, or null for a preserved ungrouped product. */
function software_product_model_for_product(int $productId):?array{
    if($productId<1)throw new InvalidArgumentException('Choose a software product.');
    software_product_model_admin_require();
    if(!software_product_model_ready()){
        if((string)setting('software_product_model_version')!==''||(string)setting('software_product_model_pending')!==''
            ||software_product_model_table_present('software_product_groups')){
            throw new RuntimeException('Software product organization storage needs owner review.');
        }
        return null;
    }
    $binding=one(
        'SELECT e.group_id FROM '.table('software_product_offers').' o JOIN '.table('software_product_editions').' e ON e.id=o.edition_id WHERE o.product_id=?',
        [$productId]
    );
    if(!$binding)return null;
    $group=software_product_model_group_record((int)$binding['group_id']);
    foreach($group['editions'] as $edition)foreach($edition['offers'] as $offer){
        if((int)$offer['product_id']===$productId)return ['group'=>$group,'edition'=>$edition,'offer'=>$offer];
    }
    throw new RuntimeException('Software product relationship needs recovery.');
}

/** Immutable entitlement-rule source for one explicit normalized offer. */
function software_product_model_entitlement_rules_for_product(int $productId,bool $sellableOnly=false,bool $lock=false):?array{
    if($productId<1)throw new InvalidArgumentException('Software product is required.');
    if(!software_product_model_ready()){
        if(setting('software_product_model_version')!==''||setting('software_product_model_pending')!==''
            ||software_product_model_table_present('software_product_groups')){
            throw new RuntimeException('Software product organization needs recovery before checkout or issuance.');
        }
        return null;
    }
    $rows=all('SELECT er.*,o.id AS offer_id,o.enabled AS offer_enabled,e.status AS edition_status,'.
        'g.status AS group_status,g.visibility AS group_visibility FROM '.table('software_product_offers').' o '.
        'JOIN '.table('software_product_editions').' e ON e.id=o.edition_id '.
        'JOIN '.table('software_product_groups').' g ON g.id=e.group_id '.
        'LEFT JOIN '.table('software_edition_rules').' er ON er.edition_id=e.id '.
        'WHERE o.product_id=? LIMIT 2'.($lock?' FOR UPDATE':''),[$productId]);
    if($rows===[])return null;
    if(count($rows)!==1||$rows[0]['edition_id']===null){
        throw new RuntimeException('Software entitlement-rule relationship needs recovery.');
    }
    if($sellableOnly&&((int)$rows[0]['offer_enabled']!==1||$rows[0]['edition_status']!=='active'
        ||$rows[0]['group_status']!=='active'||$rows[0]['group_visibility']!=='public'))return null;
    return software_product_model_rules($rows[0]);
}

/** Customer-safe full-package lookup for one exact catalog offer; never infer groups from SKU text. */
function software_product_model_release_asset(string $sku,?string $version=null,bool $publishedOnly=true,
    ?array $checkout=null,bool $lock=false):?array{
    $sku=strtoupper(trim($sku));
    if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$sku)
        ||($version!==null&&!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',$version))){
        throw new InvalidArgumentException('Software release identity is invalid.');
    }
    if(!software_product_model_ready()){
        if((string)setting('software_product_model_version')!==''||(string)setting('software_product_model_pending')!==''
            ||software_product_model_table_present('software_product_groups')){
            throw new RuntimeException('Software product organization storage needs owner review.');
        }
        return null;
    }
    // Current storefront availability must not revoke a previously issued
    // paid-through entitlement. Customer resolution is bound to the exact
    // offer relationship and still requires a published release and asset.
    $conditions=$publishedOnly
        ?" AND r.status='published' AND a.is_published=1 AND a.released_at IS NOT NULL"
        :'';
    $parameters=[$sku];$versionCondition='';
    if($version!==null){$versionCondition=' AND r.version=?';$parameters[]=$version;}
    if($checkout!==null){
        // Apply storefront restrictions only to new sales, never to existing license holders.
        $conditions.=" AND c.id=? AND BINARY c.sku=? AND c.status='published' AND c.term=? AND o.billing_term=c.term".
            " AND o.enabled=1 AND e.status='active' AND g.status='active' AND g.visibility='public'";
        array_push($parameters,(int)$checkout['id'],$checkout['sku'],$checkout['term']);
    }
    $rows=all('SELECT a.*,g.id AS group_id,r.id AS release_id,\'full\' AS package_kind FROM '.table('catalog_products').' c '.
        'JOIN '.table('software_product_offers').' o ON o.product_id=c.id '.
        'JOIN '.table('software_product_editions').' e ON e.id=o.edition_id '.
        'JOIN '.table('software_product_groups').' g ON g.id=e.group_id '.
        'JOIN '.table('software_product_releases').' r ON r.group_id=g.id '.
        'JOIN '.table('software_product_packages').' p ON p.group_id=g.id AND p.package_kind=\'full\' AND p.asset_id=r.full_asset_id '.
        'JOIN '.table('software_assets').' a ON a.id=p.asset_id AND a.version=r.version WHERE c.sku=?'.
        $versionCondition.$conditions.' ORDER BY r.created_at DESC,r.id DESC LIMIT 2'.($lock?' FOR UPDATE':''),$parameters);
    if($rows===[])return null;
    if($version!==null&&count($rows)!==1)throw new RuntimeException('Software release relationship needs recovery.');
    return $rows[0];
}

/** Publish or withdraw every package role for one normalized release as a single reviewed unit. */
function software_product_model_release_visibility(int $releaseId,bool $customerVisible,#[\SensitiveParameter]string $password):bool{
    if($releaseId<1)throw new InvalidArgumentException('Choose a software release.');
    require_once CWP_CODE_ROOT.'/app/licenses/software_assets.php';
    return staff_locked(fn()=>staff_transaction(function()use($releaseId,$customerVisible,$password):bool{
        $actor=software_product_model_admin_require();staff_owner($password);
        $release=one('SELECT * FROM '.table('software_product_releases').' WHERE id=? FOR UPDATE',[$releaseId]);
        if(!$release)throw new InvalidArgumentException('Software release not found.');
        $group=one('SELECT * FROM '.table('software_product_groups').' WHERE id=? FOR UPDATE',[(int)$release['group_id']]);
        if(!$group||($customerVisible&&$group['status']==='retired'))throw new RuntimeException('Retired software cannot publish a release.');
        $graph=software_product_model_group_record((int)$group['id']);
        $graphRelease=null;foreach($graph['releases'] as $candidate)if((int)$candidate['id']===$releaseId){$graphRelease=$candidate;break;}
        if($graphRelease===null)throw new RuntimeException('Software release relationship needs recovery.');
        $ids=[(int)$release['full_asset_id']];if($release['upgrade_asset_id']!==null)$ids[]=(int)$release['upgrade_asset_id'];
        sort($ids,SORT_NUMERIC);$assets=[];
        foreach($ids as $id){
            $asset=one('SELECT * FROM '.table('software_assets').' WHERE id=? FOR UPDATE',[$id]);
            if(!$asset||!hash_equals((string)$release['version'],(string)$asset['version']))throw new RuntimeException('Software release package evidence needs recovery.');
            $binding=one('SELECT package_kind FROM '.table('software_product_packages').' WHERE group_id=? AND asset_id=?',[(int)$group['id'],$id]);
            $expectedKind=$id===(int)$release['full_asset_id']?'full':'upgrade';
            if(!$binding||$binding['package_kind']!==$expectedKind)throw new RuntimeException('Software release package evidence needs recovery.');
            if($customerVisible){
                $path=software_asset_resolve_path((string)$asset['file_path']);
                $digest=$path===null?false:hash_file('sha256',$path);
                if($path===null||filesize($path)!==(int)$asset['byte_size']
                    ||!is_string($digest)||!hash_equals((string)$asset['sha256'],$digest)){
                    throw new RuntimeException('Software release package bytes need recovery before publication.');
                }
            }
            $assets[]=$asset;
        }
        $target=$customerVisible?'published':'draft';
        $otherPublished=!$customerVisible&&(bool)one("SELECT id FROM ".table('software_product_releases')." WHERE group_id=? AND status='published' AND id<>? LIMIT 1",[(int)$group['id'],$releaseId]);
        $retired=$group['status']==='retired';
        $groupStatus=$retired?'retired':(($customerVisible||$otherPublished)?'active':'draft');
        $groupVisibility=$retired?'private':(($customerVisible||$otherPublished)?'public':'private');
        $already=$release['status']===$target&&$group['status']===$groupStatus&&$group['visibility']===$groupVisibility;
        foreach($assets as $asset)$already=$already&&((int)$asset['is_published']===($customerVisible?1:0));
        if($already)return false;
        $now=gmdate('Y-m-d H:i:s');
        foreach($assets as $asset){
            if($customerVisible)query('UPDATE '.table('software_assets').' SET is_published=1,released_at=COALESCE(released_at,?) WHERE id=?',[$now,(int)$asset['id']]);
            else query('UPDATE '.table('software_assets').' SET is_published=0 WHERE id=?',[(int)$asset['id']]);
        }
        query('UPDATE '.table('software_product_releases').' SET status=?,updated_by=?,updated_at=? WHERE id=?',[$target,(int)$actor['id'],$now,$releaseId]);
        if($group['status']!==$groupStatus||$group['visibility']!==$groupVisibility){
            query('UPDATE '.table('software_product_groups').' SET status=?,visibility=?,revision=revision+1,updated_by=?,updated_at=? WHERE id=?',
                [$groupStatus,$groupVisibility,(int)$actor['id'],$now,(int)$group['id']]);
        }
        license_audit((int)$actor['id'],'software.product_release.visibility','Normalized release '.$releaseId.' changed to '.$target);
        return true;
    }));
}

function software_product_model_image_ref(mixed $value):string{
    if($value===null)return '';
    if(!is_string($value))throw new InvalidArgumentException('Software image reference is invalid.');
    $value=trim($value);
    if(strlen($value)>255||str_contains($value,"\0")
        ||($value!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,254}$/D',$value))){
        throw new InvalidArgumentException('Software image reference is invalid.');
    }
    return $value;
}

function software_product_model_datetime(mixed $value,string $label):?string{
    if($value===null||$value==='')return null;
    if(!is_string($value))throw new InvalidArgumentException($label.' is invalid.');
    $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new DateTimeZone('UTC'));
    $errors=DateTimeImmutable::getLastErrors();
    if(!$date||($errors!==false&&($errors['warning_count']||$errors['error_count']))
        ||$date->format('Y-m-d H:i:s')!==$value){
        throw new InvalidArgumentException($label.' is invalid.');
    }
    return $value;
}

/**
 * Persist one already-validated wizard plan inside the caller's staff lock and
 * transaction. Catalog rows, policies and assets must exist and be locked;
 * this boundary only records their explicit generic relationships.
 */
function software_product_model_create_in_transaction(array $contract,array $productIdsBySku,
    array $packageAssets,int $actorId,array $draftCompletion):array{
    $mutex='cwp-staff-'.substr(hash('sha256',config()['db']['name'].'|'.config()['db']['prefix']),0,40);
    if(!db()->inTransaction()||(int)query('SELECT COALESCE(IS_USED_LOCK(?),0)=CONNECTION_ID()',[$mutex])->fetchColumn()!==1){
        throw new LogicException('Software product organization requires the owning account transaction.');
    }
    if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
    if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before creating software products.');
    $actor=staff_require('catalog.manage');staff_require('staff.manage');staff_owner('');
    if((int)$actor['id']!==$actorId||$actorId<1)throw new RuntimeException('Software product actor changed.');
    $group=$contract['group']??null;$editions=$contract['editions']??null;
    $release=$contract['release']??null;$plannedPackages=$contract['packages']??null;
    if(!is_array($group)||!is_array($editions)||!array_is_list($editions)||!is_array($productIdsBySku)
        ||!is_array($packageAssets)||!is_array($release)||!is_array($plannedPackages)
        ||count($editions)<1||count($editions)>50){
        throw new InvalidArgumentException('Software creation plan is invalid.');
    }
    software_product_model_exact_keys($contract,['editions','format','group','offers','packages','policy','release'],'Software creation plan');
    software_product_model_exact_keys($group,['description','group_key','image_ref','name','status','support_ends_at','visibility'],'Software group plan');
    software_product_model_exact_keys($packageAssets,['full','upgrade'],'Software package evidence');
    software_product_model_exact_keys($draftCompletion,['document_hash','draft_key','expected_revision'],'Software draft completion');
    $draftKey=software_product_draft_key((string)($draftCompletion['draft_key']??''));
    $draftRevision=$draftCompletion['expected_revision']??null;
    $draftHash=$draftCompletion['document_hash']??null;
    if(!is_int($draftRevision)||$draftRevision<1||!is_string($draftHash)||!preg_match('/^[a-f0-9]{64}$/D',$draftHash)){
        throw new InvalidArgumentException('Software draft completion is invalid.');
    }
    $draftRow=one('SELECT actor_id,state,document,revision FROM '.table('software_product_drafts').' WHERE request_key=? FOR UPDATE',[$draftKey]);
    if(!$draftRow||(int)$draftRow['actor_id']!==$actorId||!hash_equals($draftHash,hash('sha256',(string)$draftRow['document']))){
        throw new RuntimeException('Software draft no longer matches the reviewed creation plan.');
    }
    try{$reviewedDraft=json_decode((string)$draftRow['document'],true,64,JSON_THROW_ON_ERROR);}
    catch(JsonException $error){throw new RuntimeException('Software draft needs recovery.',0,$error);}
    if(!is_array($reviewedDraft)||(software_product_model_draft($reviewedDraft)['completed_step']??null)!==4){
        throw new RuntimeException('Software draft is not ready for creation.');
    }
    if(!function_exists('software_onboarding_wizard_contract')
        ||software_onboarding_wizard_contract($reviewedDraft)!==$contract){
        throw new RuntimeException('Software creation plan no longer matches its locked draft.');
    }
    if($draftRow['state']==='complete'){
        $completion=software_product_draft_complete_in_transaction($draftKey,$draftRevision,[],$actorId);
        $created=software_product_model_group_record((int)$completion['group_id'],true);
        $created['completion']=$completion;return $created;
    }
    if($draftRow['state']!=='editing'||(int)$draftRow['revision']!==$draftRevision){
        throw new RuntimeException('Software draft changed. Reload its latest version.');
    }
    if(($contract['format']??null)!==2||!is_array($contract['offers'])||!array_is_list($contract['offers'])
        ||!is_array($contract['policy']))throw new InvalidArgumentException('Software creation plan is invalid.');
    software_product_model_exact_keys($contract['policy'],['dependencies','module_key'],'Software policy plan');
    $moduleKey=$contract['policy']['module_key']??null;$dependencyText=$contract['policy']['dependencies']??null;
    if(!is_string($moduleKey)||($moduleKey!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/D',$moduleKey))
        ||!is_string($dependencyText)||strlen($dependencyText)>1200){
        throw new InvalidArgumentException('Software policy plan is invalid.');
    }
    $dependencySkus=preg_split('/[\s,]+/',strtoupper(trim($dependencyText)),-1,PREG_SPLIT_NO_EMPTY)?:[];
    if(count($dependencySkus)>25)throw new InvalidArgumentException('Software policy plan is invalid.');
    $dependencySkus=array_values(array_unique($dependencySkus));sort($dependencySkus,SORT_STRING);
    foreach($dependencySkus as $dependencySku)if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$dependencySku)){
        throw new InvalidArgumentException('Software policy plan is invalid.');
    }
    $reviewedVariants=[];
    foreach($contract['offers'] as $variant){
        if(!is_array($variant))throw new InvalidArgumentException('Software offer review is invalid.');
        software_product_model_exact_keys($variant,[
            'amount_cents','billing_term','catalog','edition_description','edition_key','edition_name',
            'rules','sku','trial_days',
        ],'Software offer review');
        $reviewedSku=$variant['sku']??null;
        if(!is_string($reviewedSku)||isset($reviewedVariants[$reviewedSku])||!is_array($variant['catalog']??null)
            ||!is_array($variant['rules']??null))throw new InvalidArgumentException('Software offer review is invalid.');
        $reviewedVariants[$reviewedSku]=$variant;
    }
    software_product_model_exact_keys($release,['installation_instructions','release_notes','upgrade_enabled','version'],'Software release plan');
    software_product_model_exact_keys($plannedPackages,['full','upgrade'],'Software package plan');
    $version=$release['version']??null;$releaseNotes=$release['release_notes']??null;
    $instructions=$release['installation_instructions']??null;$upgradeEnabled=$release['upgrade_enabled']??null;
    if(!is_string($version)||!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',$version)
        ||!is_string($releaseNotes)||strlen($releaseNotes)>65535
        ||!is_string($instructions)||strlen($instructions)>65535||!is_bool($upgradeEnabled)){
        throw new InvalidArgumentException('Software release plan is invalid.');
    }
    foreach(['full','upgrade'] as $kind){
        $plan=$plannedPackages[$kind]??null;
        if(!is_array($plan))throw new InvalidArgumentException('Software package plan is invalid.');
        software_product_model_exact_keys($plan,['asset_required','enabled','role','version'],'Software package plan');
        $expectedEnabled=$kind==='full'||$upgradeEnabled;
        if(($plan['role']??null)!==$kind||($plan['version']??null)!==$version
            ||($plan['enabled']??null)!==$expectedEnabled||($plan['asset_required']??null)!==$expectedEnabled){
            throw new InvalidArgumentException('Software package plan is invalid.');
        }
    }
    $key=software_product_model_group_key((string)($group['group_key']??''));
    $name=trim((string)($group['name']??''));$description=trim((string)($group['description']??''));
    $image=software_product_model_image_ref($group['image_ref']??null);
    $support=software_product_model_datetime($group['support_ends_at']??null,'Software end-of-support date');
    if($name===''||strlen($name)>120||$description===''||strlen($description)>65535
        ||($group['status']??null)!=='draft'||($group['visibility']??null)!=='private'){
        throw new InvalidArgumentException('New software products must have a name and description and start as private drafts.');
    }
    if(one('SELECT id FROM '.table('software_product_groups').' WHERE group_key=? FOR UPDATE',[$key])){
        throw new InvalidArgumentException('A software product already uses this stable identity.');
    }
    $now=gmdate('Y-m-d H:i:s');
    query('INSERT INTO '.table('software_product_groups').' (group_key,name,description,image_ref,status,visibility,support_ends_at,retired_at,revision,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,1,?,?,?,?)',
        [$key,$name,$description,$image,'draft','private',$support,null,$actorId,$actorId,$now,$now]);
    $groupId=(int)db()->lastInsertId();$usedProducts=[];$offerCount=0;$enabledOffers=0;
    foreach($editions as $editionIndex=>$edition){
        if(!is_array($edition))throw new InvalidArgumentException('Software edition plan is invalid.');
        software_product_model_exact_keys($edition,['description','edition_key','name','offers','rules','sort_order'],'Software edition plan');
        $editionKey=software_product_model_edition_key((string)($edition['edition_key']??''));
        $editionName=trim((string)($edition['name']??''));$editionDescription=trim((string)($edition['description']??''));
        $sort=$edition['sort_order']??null;$offers=$edition['offers']??null;$rules=$edition['rules']??null;
        if($editionName===''||strlen($editionName)>120||strlen($editionDescription)>65535
            ||!is_int($sort)||$sort<0||$sort>65535||!is_array($offers)||!array_is_list($offers)
            ||count($offers)<1||count($offers)>3||!is_array($rules)){
            throw new InvalidArgumentException('Software edition plan is invalid.');
        }
        software_product_model_exact_keys($rules,[
            'development_domains','domain_mode','license_duration_days','max_activations','max_installations',
            'revision','staging_domains','support_months','update_months',
        ],'Software edition rules');
        query('INSERT INTO '.table('software_product_editions').' (group_id,edition_key,name,description,status,sort_order,revision,created_at,updated_at) VALUES (?,?,?,?,?,?,1,?,?)',
            [$groupId,$editionKey,$editionName,$editionDescription,'active',$sort,$now,$now]);
        $editionId=(int)db()->lastInsertId();$runtimeRules=$rules;$runtimeRules['revision']=1;
        $normalizedRules=software_product_model_rules($runtimeRules);
        query('INSERT INTO '.table('software_edition_rules').' (edition_id,domain_mode,max_installations,max_activations,license_duration_days,update_months,support_months,staging_domains,development_domains,revision,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?,1,?,?)',
            [$editionId,$normalizedRules['domain_mode'],$normalizedRules['max_installations'],$normalizedRules['max_activations'],
             $normalizedRules['license_duration_days'],$normalizedRules['update_months'],$normalizedRules['support_months'],
             $normalizedRules['staging_domains'],$normalizedRules['development_domains'],$actorId,$now]);
        $terms=[];
        foreach($offers as $offer){
            if(!is_array($offer)||!is_array($offer['catalog']??null)||!is_bool($offer['enabled']??null)
                ||!is_int($offer['trial_days']??null)||$offer['trial_days']<0||$offer['trial_days']>365){
                throw new InvalidArgumentException('Software billing offer plan is invalid.');
            }
            software_product_model_exact_keys($offer,['billing_term','catalog','enabled','trial_days'],'Software billing offer plan');
            $term=software_product_model_term((string)($offer['billing_term']??''));
            $sku=strtoupper(trim((string)($offer['catalog']['sku']??'')));
            if(isset($terms[$term])||!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$sku)
                ||($offer['catalog']['term']??null)!==$term||!isset($productIdsBySku[$sku])
                ||!is_int($productIdsBySku[$sku])||$productIdsBySku[$sku]<1){
                throw new InvalidArgumentException('Software billing offer plan is invalid.');
            }
            if($offer['enabled']&&$term!=='once'&&$normalizedRules['license_duration_days']>0){
                throw new InvalidArgumentException('Recurring software offers must use billing-cadence expiration rather than a fixed edition duration.');
            }
            $variant=$reviewedVariants[$sku]??null;
            if(!is_array($variant)||($variant['edition_key']??null)!==$editionKey
                ||($variant['edition_name']??null)!==$editionName||($variant['edition_description']??null)!==$editionDescription
                ||($variant['billing_term']??null)!==$term||($variant['trial_days']??null)!==$offer['trial_days']
                ||($variant['rules']??null)!==$rules||($variant['catalog']??null)!==$offer['catalog']){
                throw new InvalidArgumentException('Software offer review changed before creation.');
            }
            $productId=$productIdsBySku[$sku];
            if(isset($usedProducts[$productId]))throw new InvalidArgumentException('A catalog offer cannot belong to two software editions.');
            $product=one('SELECT id,sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision FROM '.table('catalog_products').' WHERE id=? FOR UPDATE',[$productId]);
            $expectedProduct=catalog_product_input($offer['catalog']);
            if(!$product||!hash_equals($sku,(string)$product['sku'])||!catalog_is_software_product($product)
                ||$product['status']!=='draft'||$product['term']!==$term||(int)$product['revision']!==1){
                throw new RuntimeException('Created catalog offer no longer matches the reviewed software plan.');
            }
            foreach($expectedProduct as $field=>$expectedValue){
                $actualValue=$product[$field]??null;
                if(in_array($field,['amount_cents','setup_cents','cost_cents','sort_order'],true)){
                    $actualValue=$actualValue===null?null:(int)$actualValue;
                }else{$actualValue=(string)$actualValue;}
                if($actualValue!==$expectedValue)throw new RuntimeException('Created catalog offer no longer matches the reviewed commercial plan.');
            }
            $storedPolicy=one('SELECT * FROM '.table('software_product_policies').' WHERE product_id=? FOR UPDATE',[$productId]);
            if(!$storedPolicy)throw new RuntimeException('Created software offer has no retained licensing policy.');
            $policy=software_product_policy($productId);
            $actualDependencies=$policy['dependency_skus']??null;
            if(is_array($actualDependencies))sort($actualDependencies,SORT_STRING);
            if(($policy['module_key']??null)!==$moduleKey||$actualDependencies!==$dependencySkus
                ||($policy['update_months']??null)!==$normalizedRules['update_months']
                ||($policy['max_installations']??null)!==$normalizedRules['max_installations']
                ||($policy['revision']??null)!==1){
                throw new RuntimeException('Created software offer no longer matches the reviewed licensing policy.');
            }
            $terms[$term]=true;$usedProducts[$productId]=true;$offerCount++;
            if($offer['enabled'])$enabledOffers++;
            query('INSERT INTO '.table('software_product_offers').' (edition_id,product_id,billing_term,enabled,trial_days,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
                [$editionId,$productId,$term,$offer['enabled']?1:0,(int)$offer['trial_days'],count($terms)*10,$now,$now]);
        }
    }
    if($offerCount!==count($productIdsBySku)||$enabledOffers<1){
        throw new InvalidArgumentException('Software creation plan must bind every created offer and enable at least one.');
    }
    if($offerCount!==count($reviewedVariants))throw new InvalidArgumentException('Software offer review is incomplete.');
    $boundAssets=[];$packageIdentity=null;
    foreach(['full','upgrade'] as $kind){
        $descriptor=$packageAssets[$kind]??null;
        $assetId=is_array($descriptor)?($descriptor['id']??null):null;
        if($assetId===null){if($kind==='full')throw new InvalidArgumentException('A full installation package is required.');continue;}
        if(!is_array($descriptor))throw new InvalidArgumentException('Software package plan is invalid.');
        software_product_model_exact_keys($descriptor,['byte_size','id','sha256','version'],'Software package evidence');
        if(!is_int($assetId)||$assetId<1||isset($boundAssets[$assetId])
            ||!is_string($descriptor['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$descriptor['sha256'])
            ||!is_int($descriptor['byte_size']??null)||$descriptor['byte_size']<22||($descriptor['version']??null)!==$version){
            throw new InvalidArgumentException('Software package evidence is invalid.');
        }
        $asset=one('SELECT id,sku,version,sha256,byte_size,is_published FROM '.table('software_assets').' WHERE id=? FOR UPDATE',[$assetId]);
        if(!$asset||(int)$asset['is_published']!==0||!hash_equals($version,(string)$asset['version'])
            ||!hash_equals($descriptor['sha256'],(string)$asset['sha256'])
            ||(int)$asset['byte_size']!==$descriptor['byte_size']){
            throw new RuntimeException('Software package no longer matches the private reviewed plan.');
        }
        if(!preg_match('/^SOFTWARE-PACKAGE-([A-F0-9]{24})-(FULL|UPGRADE)$/D',(string)$asset['sku'],$identity)
            ||$identity[2]!==strtoupper($kind)
            ||($packageIdentity!==null&&!hash_equals($packageIdentity,$identity[1]))){
            throw new RuntimeException('Software package role identity no longer matches the reviewed plan.');
        }
        if(one('SELECT group_id FROM '.table('software_product_packages').' WHERE asset_id=? LIMIT 1 FOR UPDATE',[$assetId])){
            throw new RuntimeException('Software package is already bound to another product group.');
        }
        $packageIdentity=$identity[1];
        $boundAssets[$assetId]=true;
        query('INSERT INTO '.table('software_product_packages').' (group_id,asset_id,package_kind,sort_order,created_at) VALUES (?,?,?,?,?)',
            [$groupId,$assetId,$kind,$kind==='full'?10:20,$now]);
    }
    if($upgradeEnabled!==isset($boundAssets[(int)($packageAssets['upgrade']['id']??0)])){
        throw new InvalidArgumentException('The reviewed upgrade-package choice does not match retained package evidence.');
    }
    $fullAssetId=(int)$packageAssets['full']['id'];
    $upgradeAssetId=$upgradeEnabled?(int)$packageAssets['upgrade']['id']:null;
    query('INSERT INTO '.table('software_product_releases').' (group_id,version,release_notes,installation_instructions,full_asset_id,upgrade_asset_id,status,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,\'draft\',?,?,?,?)',
        [$groupId,$version,$releaseNotes,$instructions,$fullAssetId,$upgradeAssetId,$actorId,$actorId,$now,$now]);
    $releaseId=(int)db()->lastInsertId();
    $completion=software_product_draft_complete_in_transaction($draftKey,$draftRevision,[
        'format'=>1,'group_id'=>$groupId,'product_ids'=>array_values($productIdsBySku),
        'asset_ids'=>array_values(array_map('intval',array_keys($boundAssets))),'release_id'=>$releaseId,
    ],$actorId);
    license_audit($actorId,'software.product_model.create','Software group '.$groupId.' '.$key.' with '.$offerCount.' explicit draft offers');
    $created=software_product_model_group_record($groupId,true);$created['completion']=$completion;return $created;
}

function software_product_model_exact_keys(array $value,array $allowed,string $label):void{
    $actual=array_keys($value);sort($actual,SORT_STRING);sort($allowed,SORT_STRING);
    if($actual!==$allowed)throw new InvalidArgumentException($label.' contains unsupported fields.');
}

function software_product_model_draft_rules(array $rules):array{
    software_product_model_exact_keys($rules,[
        'development_domains','domain_mode','license_duration_days','max_activations',
        'max_installations','revision','staging_domains','support_months','update_months',
    ],'Software edition rules');
    if(($rules['revision']??null)!==0)throw new InvalidArgumentException('Software draft rule revision is invalid.');
    $copy=$rules;$copy['revision']=1;$validated=software_product_model_rules($copy);$validated['revision']=0;
    return $validated;
}

/** Finite owner-draft document; reject arbitrary session or future fields. */
function software_product_model_draft(array $document):array{
    software_product_model_exact_keys($document,[
        'completed_step','description','editions','format','image_ref','name','offers',
        'policy','release','request_key','saved_at','visibility',
    ],'Software draft');
    if(($document['format']??null)!==1||!is_int($document['completed_step']??null)
        ||$document['completed_step']<0||$document['completed_step']>4
        ||($document['visibility']??null)!=='draft'||!is_string($document['name']??null)
        ||trim($document['name'])!==$document['name']||strlen($document['name'])>120
        ||!is_string($document['description']??null)||strlen($document['description'])>1000
        ||!is_array($document['editions']??null)||!array_is_list($document['editions'])
        ||count($document['editions'])>6||!is_array($document['offers']??null)
        ||!array_is_list($document['offers'])||count($document['offers'])>18
        ||!is_array($document['policy']??null)||!is_array($document['release']??null)){
        throw new InvalidArgumentException('Software draft is invalid.');
    }
    $document['image_ref']=software_product_model_image_ref($document['image_ref']??'');
    $editionKeys=[];$editions=[];
    foreach($document['editions'] as $index=>$edition){
        if(!is_array($edition))throw new InvalidArgumentException('Software draft edition is invalid.');
        software_product_model_exact_keys($edition,['description','key','name','rules'],'Software draft edition');
        $key='edition-'.($index+1);
        if(($edition['key']??null)!==$key||!is_string($edition['name']??null)
            ||trim($edition['name'])===''||strlen($edition['name'])>60
            ||!is_string($edition['description']??null)||strlen($edition['description'])>300
            ||!is_array($edition['rules']??null)){
            throw new InvalidArgumentException('Software draft edition is invalid.');
        }
        $editionKeys[$key]=true;$edition['rules']=software_product_model_draft_rules($edition['rules']);$editions[]=$edition;
    }
    $offers=[];$offerKeys=[];$perEdition=[];
    foreach($document['offers'] as $offer){
        if(!is_array($offer))throw new InvalidArgumentException('Software draft offer is invalid.');
        software_product_model_exact_keys($offer,['amount_cents','billing_term','edition_key','trial_days'],'Software draft offer');
        $key=$offer['edition_key']??null;$term=$offer['billing_term']??null;
        if(!is_string($key)||!isset($editionKeys[$key])||!is_string($term)
            ||!in_array($term,['once','month','year'],true)||!is_int($offer['amount_cents']??null)
            ||$offer['amount_cents']<1||$offer['amount_cents']>99999999
            ||!is_int($offer['trial_days']??null)||$offer['trial_days']<0||$offer['trial_days']>365
            ||isset($offerKeys[$key.'|'.$term])){
            throw new InvalidArgumentException('Software draft offer is invalid.');
        }
        $offerKeys[$key.'|'.$term]=true;$perEdition[$key]=true;$offers[]=$offer;
    }
    software_product_model_exact_keys($document['policy'],['dependencies','module_key'],'Software draft policy');
    if(!is_string($document['policy']['module_key']??null)
        ||($document['policy']['module_key']!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/D',$document['policy']['module_key']))
        ||!is_string($document['policy']['dependencies']??null)||strlen($document['policy']['dependencies'])>1200){
        throw new InvalidArgumentException('Software draft policy is invalid.');
    }
    software_product_model_exact_keys($document['release'],[
        'installation_instructions','release_notes','upgrade_enabled','version',
    ],'Software draft release');
    if(!is_string($document['release']['version']??null)||strlen($document['release']['version'])>40
        ||!is_string($document['release']['release_notes']??null)||strlen($document['release']['release_notes'])>4000
        ||!is_string($document['release']['installation_instructions']??null)||strlen($document['release']['installation_instructions'])>8000
        ||!is_bool($document['release']['upgrade_enabled']??null)){
        throw new InvalidArgumentException('Software draft release is invalid.');
    }
    $request=$document['request_key']??null;$saved=$document['saved_at']??null;
    if(!is_string($request)||($request!==''&&!preg_match('/^[a-f0-9]{64}$/D',$request))
        ||!is_string($saved)||software_product_model_datetime($saved,'Software draft save time')!==$saved){
        throw new InvalidArgumentException('Software draft identity is invalid.');
    }
    if($document['completed_step']>=1&&($document['name']===''||$document['description']===''||$editions===[])){
        throw new InvalidArgumentException('Software draft product information is incomplete.');
    }
    if($document['completed_step']>=2&&(count($perEdition)!==count($editionKeys))){
        throw new InvalidArgumentException('Software draft pricing is incomplete.');
    }
    if($document['completed_step']>=4&&(!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',$document['release']['version'])||$request==='')){
        throw new InvalidArgumentException('Software draft package review is incomplete.');
    }
    $document['editions']=$editions;$document['offers']=$offers;
    return $document;
}

function software_product_draft_document(array $document):string{
    $document=software_product_model_draft($document);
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

function software_product_draft_result(array $result):array{
    software_product_model_exact_keys($result,['asset_ids','completed_at','format','group_id','product_ids','release_id'],'Software draft result');
    if(($result['format']??null)!==1||!is_int($result['group_id']??null)||$result['group_id']<1
        ||!is_int($result['release_id']??null)||$result['release_id']<1
        ||!is_array($result['product_ids']??null)||!array_is_list($result['product_ids'])
        ||!is_array($result['asset_ids']??null)||!array_is_list($result['asset_ids'])
        ||count($result['product_ids'])<1||count($result['product_ids'])>150
        ||count($result['asset_ids'])<1||count($result['asset_ids'])>2
        ||!is_string($result['completed_at']??null)
        ||software_product_model_datetime($result['completed_at'],'Software draft completion time')!==$result['completed_at']){
        throw new InvalidArgumentException('Software draft result is invalid.');
    }
    foreach(['product_ids','asset_ids'] as $field){
        $seen=[];foreach($result[$field] as $id){
            if(!is_int($id)||$id<1||isset($seen[$id]))throw new InvalidArgumentException('Software draft result is invalid.');
            $seen[$id]=true;
        }
    }
    return $result;
}

function software_product_draft_load(string $draftKey):array{
    $actor=software_product_model_admin_require();
    if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
    $key=software_product_draft_key($draftKey);
    $row=one('SELECT * FROM '.table('software_product_drafts').' WHERE request_key=? AND actor_id=?',[$key,(int)$actor['id']]);
    if(!$row)throw new InvalidArgumentException('Software draft not found.');
    try{
        $decoded=json_decode((string)$row['document'],true,64,JSON_THROW_ON_ERROR);
        if(!is_array($decoded))throw new RuntimeException('Software draft needs recovery.');
        $row['document']=software_product_model_draft($decoded);
        if($row['state']==='complete'){
            $result=json_decode((string)$row['result'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($result))throw new RuntimeException('Software draft needs recovery.');
            $row['result']=software_product_draft_result($result);
        }elseif(in_array($row['state'],['editing','discarded'],true)&&$row['result']===null){$row['result']=null;}
        else{throw new RuntimeException('Software draft needs recovery.');}
    }catch(Throwable $error){
        if($error instanceof RuntimeException&&$error->getMessage()==='Software draft needs recovery.')throw $error;
        throw new RuntimeException('Software draft needs recovery.',0,$error);
    }
    if((int)$row['revision']<1)throw new RuntimeException('Software draft needs recovery.');
    $row['revision']=(int)$row['revision'];
    return $row;
}

/** Owner-scoped bounded resume list; malformed retained rows fail closed for recovery. */
function software_product_draft_list():array{
    $actor=software_product_model_admin_require();
    if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
    $rows=all('SELECT request_key,state,document,revision,updated_at FROM '.table('software_product_drafts').
        " WHERE actor_id=? AND state='editing' ORDER BY updated_at DESC,request_key LIMIT 50",[(int)$actor['id']]);
    foreach($rows as &$row){
        try{$document=json_decode((string)$row['document'],true,64,JSON_THROW_ON_ERROR);}
        catch(JsonException $error){throw new RuntimeException('Software draft needs recovery.',0,$error);}
        if(!is_array($document))throw new RuntimeException('Software draft needs recovery.');
        $row['document']=software_product_model_draft($document);$row['revision']=(int)$row['revision'];
        if($row['revision']<1)throw new RuntimeException('Software draft needs recovery.');
    }
    unset($row);return $rows;
}

/** Create or optimistically update one owner-private draft without exposing it to another administrator. */
function software_product_draft_save(string $draftKey,int $expectedRevision,array $document):array{
    if($expectedRevision<0)throw new InvalidArgumentException('Software draft revision is invalid.');
    $key=$draftKey===''?bin2hex(random_bytes(32)):software_product_draft_key($draftKey);
    return staff_locked(fn()=>staff_transaction(function()use($key,$expectedRevision,$document):array{
        $actor=software_product_model_admin_require();
        if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
        $row=one('SELECT * FROM '.table('software_product_drafts').' WHERE request_key=? FOR UPDATE',[$key]);
        $now=gmdate('Y-m-d H:i:s');
        $document['saved_at']=$now;$encoded=software_product_draft_document($document);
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

function software_product_draft_discard(string $draftKey,int $expectedRevision):void{
    $key=software_product_draft_key($draftKey);
    staff_locked(fn()=>staff_transaction(function()use($key,$expectedRevision):void{
        $actor=software_product_model_admin_require();
        if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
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

/** Atomically retain a nonsecret completion receipt with the graph-creation transaction. */
function software_product_draft_complete_in_transaction(string $draftKey,int $expectedRevision,array $result,int $actorId):array{
    $mutex='cwp-staff-'.substr(hash('sha256',config()['db']['name'].'|'.config()['db']['prefix']),0,40);
    if(!db()->inTransaction()||(int)query('SELECT COALESCE(IS_USED_LOCK(?),0)=CONNECTION_ID()',[$mutex])->fetchColumn()!==1){
        throw new LogicException('Software draft completion requires the owning account transaction.');
    }
    $actor=software_product_model_admin_require();
    if((int)$actor['id']!==$actorId||$actorId<1)throw new RuntimeException('Software draft actor changed.');
    if(!software_product_model_ready())throw new RuntimeException('Prepare software product organization first.');
    $key=software_product_draft_key($draftKey);
    $row=one('SELECT * FROM '.table('software_product_drafts').' WHERE request_key=? FOR UPDATE',[$key]);
    if(!$row||(int)$row['actor_id']!==$actorId)throw new InvalidArgumentException('Software draft not found.');
    if($row['state']==='complete'){
        try{$stored=json_decode((string)$row['result'],true,32,JSON_THROW_ON_ERROR);}
        catch(JsonException $error){throw new RuntimeException('Software draft completion needs recovery.',0,$error);}
        if(!is_array($stored))throw new RuntimeException('Software draft completion needs recovery.');
        return software_product_draft_result($stored);
    }
    if($row['state']!=='editing'||(int)$row['revision']!==$expectedRevision||$row['result']!==null){
        throw new RuntimeException('Software draft changed. Reload its latest version.');
    }
    $result['completed_at']=gmdate('Y-m-d H:i:s');$result=software_product_draft_result($result);
    $encoded=json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    query('UPDATE '.table('software_product_drafts').' SET state=\'complete\',result=?,revision=?,updated_at=? WHERE request_key=?',
        [$encoded,$expectedRevision+1,$result['completed_at'],$key]);
    license_audit($actorId,'software.product_draft.complete','Completed software product draft '.$key.' as group '.$result['group_id']);
    return $result;
}

<?php
/** Guided, owner-private software package onboarding. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/database/migrations/software_onboarding_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_assets.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';

function software_onboarding_require():array{
    if(!software_onboarding_ready())throw new RuntimeException('Prepare guided software uploads first.');
    if(support_current())throw new RuntimeException('Leave support mode before managing software packages.');
    staff_require('catalog.manage');staff_require('staff.manage');
    return staff_owner('');
}
function software_onboarding_request_key(string $value):string{
    $value=strtolower(trim($value));
    if(!preg_match('/^[a-f0-9]{64}$/D',$value))throw new InvalidArgumentException('Reload the software upload request.');
    return $value;
}
function software_onboarding_metadata_value(mixed $value,int $limit):string{
    if(!is_string($value))return '';
    $value=trim(preg_replace('/\s+/u',' ',$value)??'');
    return strlen($value)<=$limit?$value:'';
}
/** Read a small allowlisted JSON manifest from the validated ZIP; never include or execute package code. */
function software_onboarding_metadata(string $path,array $inspection):array{
    $result=['title'=>'','version'=>'','embedded_sku'=>'','module_key'=>'','compatibility'=>'Not detected in supported package metadata.','source'=>'No supported metadata detected.'];
    $candidates=[];
    foreach($inspection['members'] as $member){
        $clean=rtrim((string)$member,'/');
        if(substr_count($clean,'/')>1)continue;
        $base=strtolower(basename($clean));
        if(in_array($base,['cajunwebpro.json','package.json','composer.json'],true))$candidates[$base][]=$clean;
    }
    $zip=new ZipArchive();if($zip->open($path,ZipArchive::RDONLY)!==true)return $result;
    try{
        foreach(['cajunwebpro.json','package.json','composer.json'] as $base){
            if(count($candidates[$base]??[])!==1)continue;
            $raw=$zip->getFromName($candidates[$base][0],262145,ZipArchive::FL_UNCHANGED);
            if(!is_string($raw)||strlen($raw)>262144)continue;
            try{$doc=json_decode($raw,true,32,JSON_THROW_ON_ERROR);}catch(Throwable){continue;}
            if(!is_array($doc))continue;
            $extra=is_array($doc['extra']['cajunwebpro']??null)?$doc['extra']['cajunwebpro']:[];
            $cwp=is_array($doc['cajunwebpro']??null)?$doc['cajunwebpro']:[];
            $title=software_onboarding_metadata_value($doc['title']??$doc['displayName']??$doc['name']??'',120);
            if(str_contains($title,'/'))$title=substr($title,strrpos($title,'/')+1);
            $version=software_onboarding_metadata_value($doc['version']??'',40);
            $sku=strtoupper(software_onboarding_metadata_value($doc['sku']??$doc['product_id']??$cwp['sku']??$extra['sku']??'',60));
            $module=software_onboarding_metadata_value($doc['module_key']??$cwp['module_key']??$extra['module_key']??'',80);
            if($version!==''&&!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',$version))$version='';
            if($sku!==''&&!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$sku))$sku='';
            if($module!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/D',$module))$module='';
            $compat=[];
            foreach(['engines','require'] as $key)if(is_array($doc[$key]??null))foreach($doc[$key] as $name=>$constraint){
                if(is_string($name)&&is_string($constraint)&&strlen($name)<=40&&strlen($constraint)<=80)$compat[]=$name.' '.$constraint;
            }
            $result=['title'=>$title,'version'=>$version,'embedded_sku'=>$sku,'module_key'=>$module,
                'compatibility'=>$compat?implode('; ',array_slice($compat,0,12)):'Not detected in supported package metadata.',
                'source'=>'Read from '.$base.' without executing package code.'];
            return $result;
        }
    }finally{$zip->close();}
    return $result;
}
function software_onboarding_copy_upload(string $source,string $target):void{
    $in=@fopen($source,'rb');$out=@fopen($target,'x+b');
    if(!$in||!$out){if(is_resource($in))fclose($in);if(is_resource($out))fclose($out);throw new RuntimeException('The private package staging file could not be created.');}
    try{
        $limit=300*1024*1024;$copied=stream_copy_to_stream($in,$out,$limit+1);
        if(!is_int($copied)||$copied<22||$copied>$limit||!feof($in))throw new InvalidArgumentException('ZIP must be between 22 bytes and 300 MB.');
        fflush($out);if(function_exists('fsync'))fsync($out);
    }catch(Throwable $e){fclose($in);fclose($out);@unlink($target);throw $e;}
    fclose($in);fclose($out);
}
/** Core staging entry used by the HTTP action and native tests. */
function software_onboarding_stage(string $source,string $originalName,bool $requireHttpUpload=true,int $targetProductId=0,array $wizard=[]):array{
    $actor=software_onboarding_require();
    software_onboarding_cleanup_expired();
    if($targetProductId<0||$targetProductId>9999999)throw new InvalidArgumentException('Choose an existing software product.');
    if($requireHttpUpload&&!is_uploaded_file($source))throw new InvalidArgumentException('Choose a ZIP from this device and upload it again.');
    $originalName=basename(str_replace('\\','/',$originalName));
    if($originalName===''||strlen($originalName)>255||strtolower(pathinfo($originalName,PATHINFO_EXTENSION))!=='zip')
        throw new InvalidArgumentException('Choose one ZIP package.');
    $root=software_asset_private_root();$directory=$root.DIRECTORY_SEPARATOR.'software-onboarding'.DIRECTORY_SEPARATOR.'staging';
    if(!is_dir($directory)&&!mkdir($directory,0700,true)&&!is_dir($directory))throw new RuntimeException('Private software staging is unavailable.');
    $key=bin2hex(random_bytes(32));$target=$directory.DIRECTORY_SEPARATOR.$key.'.zip';
    software_onboarding_copy_upload($source,$target);
    try{
        $inspection=software_asset_inspect($target);$metadata=software_onboarding_metadata($target,$inspection);$metadata['target_product_id']=$targetProductId;
        if($wizard!==[])$metadata['wizard']=software_onboarding_wizard_stored($wizard);
        $now=gmdate('Y-m-d H:i:s');
        staff_locked(fn()=>staff_transaction(function()use($key,$actor,$originalName,$inspection,$metadata,$now,$targetProductId):void{
            software_onboarding_require();
            if($targetProductId>0){
                $target=one('SELECT id FROM '.table('catalog_products')." WHERE id=? AND family='software' FOR UPDATE",[$targetProductId]);
                if(!$target)throw new InvalidArgumentException('Choose an existing software product.');
            }
            query('INSERT INTO '.table('software_upload_requests').' (request_key,actor_id,state,original_name,stored_path,sha256,byte_size,metadata,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$key,(int)$actor['id'],'review',$originalName,$inspection['reference'],$inspection['sha256'],$inspection['byte_size'],json_encode($metadata,JSON_THROW_ON_ERROR),$now,$now]);
            license_audit((int)$actor['id'],'software.onboarding.upload','Validated private ZIP request '.$key.' ('.$inspection['byte_size'].' bytes)');
        }));
    }catch(Throwable $e){@unlink($target);throw $e;}
    return software_onboarding_request($key);
}
function software_onboarding_upload_file(string $field='package',int $targetProductId=0,array $wizard=[]):array{
    $file=$_FILES[$field]??null;
    if(!is_array($file)||is_array($file['error']??null)||!is_int($file['error']??null))throw new InvalidArgumentException('Choose one ZIP package.');
    $error=$file['error'];
    if($error!==UPLOAD_ERR_OK)throw new InvalidArgumentException(match($error){
        UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE=>'The ZIP exceeds this server’s upload limit.',
        UPLOAD_ERR_PARTIAL=>'The ZIP upload was interrupted. Choose it again to retry.',
        UPLOAD_ERR_NO_FILE=>'Choose a ZIP package.',
        UPLOAD_ERR_NO_TMP_DIR,UPLOAD_ERR_CANT_WRITE=>'The server cannot stage uploads right now.',
        UPLOAD_ERR_EXTENSION=>'The server refused this upload.',default=>'The ZIP upload did not complete.'});
    if(!is_string($file['tmp_name']??null)||!is_string($file['name']??null))throw new InvalidArgumentException('Choose one ZIP package.');
    return software_onboarding_stage($file['tmp_name'],$file['name'],true,$targetProductId,$wizard);
}
function software_onboarding_request(string $key,bool $lock=false):array{
    $actor=software_onboarding_require();$key=software_onboarding_request_key($key);
    $row=one('SELECT * FROM '.table('software_upload_requests').' WHERE request_key=? AND actor_id=?'.($lock?' FOR UPDATE':''),[$key,(int)$actor['id']]);
    if(!$row)throw new InvalidArgumentException('Software upload request not found.');
    try{$row['metadata']=json_decode((string)$row['metadata'],true,32,JSON_THROW_ON_ERROR);}catch(Throwable){throw new RuntimeException('Software upload metadata needs recovery.');}
    if(!is_array($row['metadata']))throw new RuntimeException('Software upload metadata needs recovery.');
    return $row;
}
function software_onboarding_generated_sku(string $title):string{
    $ascii=strtoupper(preg_replace('/[^A-Za-z0-9]+/','-',trim($title))??'');$ascii=trim($ascii,'-');
    if($ascii==='')$ascii='PACKAGE';
    $identity=hash('sha256',function_exists('mb_strtolower')?mb_strtolower(trim($title),'UTF-8'):strtolower(trim($title)));
    return substr('SOFTWARE-'.$ascii,0,50).'-'.strtoupper(substr($identity,0,8));
}

/**
 * Session-backed draft for the five-step administrator experience. The
 * session is convenience state only: the exact validated plan is copied to
 * the private upload request before package review and creation.
 */
function software_onboarding_wizard_seed():array{
    return [
        'format'=>1,'completed_step'=>0,'name'=>'','description'=>'','visibility'=>'draft',
        'editions'=>[['key'=>'edition-1','name'=>'Standard','description'=>'']],
        'offers'=>[],'policy'=>['module_key'=>'','dependencies'=>'','update_months'=>0,'max_installations'=>2],
        'release'=>['version'=>''],'request_key'=>'','saved_at'=>'',
    ];
}
function software_onboarding_wizard_session():array{
    $draft=$_SESSION['software_product_wizard']??null;
    if(!is_array($draft)||($draft['format']??null)!==1)return software_onboarding_wizard_seed();
    try{return software_onboarding_wizard_stored($draft,false);}catch(Throwable){
        unset($_SESSION['software_product_wizard']);return software_onboarding_wizard_seed();
    }
}
function software_onboarding_wizard_store(array $draft):array{
    software_onboarding_require();
    $draft=software_onboarding_wizard_stored($draft,false);$draft['saved_at']=gmdate('Y-m-d H:i:s');
    $_SESSION['software_product_wizard']=$draft;return $draft;
}
function software_onboarding_wizard_clear():void{
    software_onboarding_require();unset($_SESSION['software_product_wizard']);
}
function software_onboarding_wizard_scalar(mixed $value,int $limit,string $label,bool $required=false):string{
    if(!is_string($value))throw new InvalidArgumentException('Review '.$label.'.');
    $value=trim(preg_replace('/\s+/u',' ',$value)??'');
    if(($required&&$value==='')||strlen($value)>$limit||str_contains($value,"\0"))throw new InvalidArgumentException('Review '.$label.'.');
    return $value;
}
function software_onboarding_wizard_slug(string $value,int $limit):string{
    $slug=strtoupper(trim(preg_replace('/[^A-Za-z0-9]+/','-',$value)??'','-'));
    if($slug==='')throw new InvalidArgumentException('Use at least one letter or number in each software and edition name.');
    if(strlen($slug)<=$limit)return $slug;
    return rtrim(substr($slug,0,$limit-9),'-').'-'.strtoupper(substr(hash('sha256',$slug),0,8));
}
function software_onboarding_wizard_variant_sku(string $name,string $edition,string $term):string{
    if(!in_array($term,['once','month','year'],true))throw new InvalidArgumentException('Choose a supported billing option.');
    $suffix=$term==='once'?'':'-'.strtoupper($term);
    $editionSlug=software_onboarding_wizard_slug($edition,20);
    $available=60-strlen('SOFTWARE--'.$editionSlug.$suffix);
    if($available<10)throw new InvalidArgumentException('Edition name is too long for a stable software identity.');
    return 'SOFTWARE-'.software_onboarding_wizard_slug($name,$available).'-'.$editionSlug.$suffix;
}
function software_onboarding_wizard_editions(array $input):array{
    $editions=[];$seen=[];
    for($index=0;$index<6;$index++){
        $raw=$input['edition_name_'.$index]??'';
        if(!is_string($raw))throw new InvalidArgumentException('Review the edition names.');
        $name=software_onboarding_wizard_scalar($raw,60,'the edition names');
        if($name==='')continue;
        $fold=function_exists('mb_strtolower')?mb_strtolower($name,'UTF-8'):strtolower($name);
        if(isset($seen[$fold]))throw new InvalidArgumentException('Each edition needs a different name.');
        $seen[$fold]=true;
        $description=software_onboarding_wizard_scalar($input['edition_description_'.$index]??'',300,'the edition description');
        $editions[]=['key'=>'edition-'.(count($editions)+1),'name'=>$name,'description'=>$description];
    }
    if(!$editions)throw new InvalidArgumentException('Add at least one software edition.');
    return $editions;
}
function software_onboarding_wizard_cents(mixed $value,string $label):int{
    if(!is_string($value)||!preg_match('/^(?:0|[1-9][0-9]{0,5})(?:\.[0-9]{1,2})?$/D',trim($value)))
        throw new InvalidArgumentException('Enter a valid '.$label.' in USD.');
    $cents=gcents(trim($value));
    if(!is_int($cents)||$cents<1||$cents>99999999)throw new InvalidArgumentException('Enter a valid '.$label.' in USD.');
    return $cents;
}
function software_onboarding_wizard_step(array $input):array{
    software_onboarding_require();$draft=software_onboarding_wizard_session();
    $step=gint($input,'wizard_step',1,4);$target=gint($input,'wizard_target',1,5,$step);
    if($target>$step+1)throw new InvalidArgumentException('Complete each software step in order.');
    if($step===1){
        $draft['name']=software_onboarding_wizard_scalar($input['software_name']??'',120,'the software name',true);
        $draft['description']=software_onboarding_wizard_scalar($input['software_description']??'',1000,'the software description',true);
        $visibility=software_onboarding_wizard_scalar($input['visibility']??'draft',20,'product visibility',true);
        if($visibility!=='draft')throw new InvalidArgumentException('New software must remain a private draft until its release and commercial terms are reviewed.');
        $nextEditions=software_onboarding_wizard_editions($input);
        $sameEditionShape=array_map(static fn(array $edition):array=>[$edition['key'],$edition['name']],$draft['editions']??[])
            ===array_map(static fn(array $edition):array=>[$edition['key'],$edition['name']],$nextEditions);
        $draft['visibility']='draft';$draft['editions']=$nextEditions;
        if(!$sameEditionShape){$draft['offers']=[];$draft['completed_step']=1;}
        else $draft['completed_step']=max((int)$draft['completed_step'],1);
    }elseif($step===2){
        if((int)$draft['completed_step']<1)throw new InvalidArgumentException('Complete product information first.');
        $offers=[];
        foreach($draft['editions'] as $index=>$edition){
            $enabled=0;
            foreach(['once','month','year'] as $term){
                if(($input['offer_'.$index.'_'.$term]??'')!=='1')continue;
                $offers[]=['edition_key'=>$edition['key'],'billing_term'=>$term,
                    'amount_cents'=>software_onboarding_wizard_cents($input['price_'.$index.'_'.$term]??'',strtolower($edition['name'].' '.$term.' price'))];
                $enabled++;
            }
            if($enabled===0)throw new InvalidArgumentException('Enable at least one billing option for '.$edition['name'].'.');
        }
        $draft['offers']=$offers;$draft['completed_step']=max((int)$draft['completed_step'],2);
    }elseif($step===3){
        if((int)$draft['completed_step']<2)throw new InvalidArgumentException('Complete pricing and billing first.');
        $module=software_onboarding_wizard_scalar($input['module_key']??'',80,'the advanced module key');
        if($module!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/D',$module))throw new InvalidArgumentException('Use only letters, numbers, dots, dashes and underscores in the module key.');
        $dependencies=software_onboarding_wizard_scalar($input['dependencies']??'',1200,'the dependency list');
        $draft['policy']=['module_key'=>$module,'dependencies'=>$dependencies,
            'update_months'=>gint($input,'update_months',0,120,0),
            'max_installations'=>gint($input,'max_installations',1,25,2)];
        $draft['completed_step']=max((int)$draft['completed_step'],3);
    }else{
        if((int)$draft['completed_step']<3)throw new InvalidArgumentException('Complete licensing rules first.');
        $version=software_onboarding_wizard_scalar($input['version']??'',40,'the release version',true);
        if(!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',$version))throw new InvalidArgumentException('Enter a supported release version.');
        $draft['release']['version']=$version;
    }
    return software_onboarding_wizard_store($draft);
}
/** Exact, finite plan copied to private staging; never accept arbitrary session keys. */
function software_onboarding_wizard_stored(array $draft,bool $requireComplete=true):array{
    $seed=software_onboarding_wizard_seed();
    $name=software_onboarding_wizard_scalar($draft['name']??'',120,'the software name',$requireComplete);
    $description=software_onboarding_wizard_scalar($draft['description']??'',1000,'the software description',$requireComplete);
    if(($draft['visibility']??'draft')!=='draft')throw new InvalidArgumentException('Software visibility is invalid.');
    $storedEditions=$draft['editions']??[];
    if(!is_array($storedEditions))throw new InvalidArgumentException('Software editions are invalid.');
    $editions=[];$keys=[];
    foreach($storedEditions as $index=>$edition){
        if(!is_array($edition)||$index>5)throw new InvalidArgumentException('Software editions are invalid.');
        $editionName=software_onboarding_wizard_scalar($edition['name']??'',60,'the edition name',true);
        $key='edition-'.($index+1);$keys[$key]=true;
        $editions[]=['key'=>$key,'name'=>$editionName,
            'description'=>software_onboarding_wizard_scalar($edition['description']??'',300,'the edition description')];
    }
    if($requireComplete&&!$editions)throw new InvalidArgumentException('Add at least one software edition.');
    $storedOffers=$draft['offers']??[];
    if(!is_array($storedOffers))throw new InvalidArgumentException('Software pricing is invalid.');
    $offers=[];$seen=[];
    foreach($storedOffers as $offer){
        if(!is_array($offer)||!isset($keys[$offer['edition_key']??''])
            ||!in_array($offer['billing_term']??null,['once','month','year'],true)
            ||!is_int($offer['amount_cents']??null)||$offer['amount_cents']<1||$offer['amount_cents']>99999999)
            throw new InvalidArgumentException('Software pricing is invalid.');
        $identity=$offer['edition_key'].'|'.$offer['billing_term'];
        if(isset($seen[$identity]))throw new InvalidArgumentException('A billing option was entered twice.');
        $seen[$identity]=true;$offers[]=['edition_key'=>$offer['edition_key'],'billing_term'=>$offer['billing_term'],'amount_cents'=>$offer['amount_cents']];
    }
    if($requireComplete){
        foreach($keys as $key=>$_)if(!array_filter($offers,static fn(array $offer):bool=>$offer['edition_key']===$key))
            throw new InvalidArgumentException('Every edition needs an enabled billing option.');
    }
    $policy=$draft['policy']??[];
    if(!is_array($policy))throw new InvalidArgumentException('Software licensing rules are invalid.');
    $module=software_onboarding_wizard_scalar($policy['module_key']??'',80,'the advanced module key');
    if($module!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/D',$module))throw new InvalidArgumentException('Software module key is invalid.');
    $dependencies=software_onboarding_wizard_scalar($policy['dependencies']??'',1200,'the dependency list');
    $updates=$policy['update_months']??0;$installations=$policy['max_installations']??2;
    if(!is_int($updates)||$updates<0||$updates>120||!is_int($installations)||$installations<1||$installations>25)
        throw new InvalidArgumentException('Software licensing rules are invalid.');
    $release=$draft['release']??[];$version=is_array($release)?software_onboarding_wizard_scalar($release['version']??'',40,'the release version',$requireComplete):'';
    if($version!==''&&!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',$version))throw new InvalidArgumentException('Software release version is invalid.');
    $completed=$draft['completed_step']??0;if(!is_int($completed)||$completed<0||$completed>4)$completed=0;
    $request=is_string($draft['request_key']??null)&&preg_match('/^[a-f0-9]{64}$/D',$draft['request_key'])?$draft['request_key']:'';
    return ['format'=>1,'completed_step'=>$completed,'name'=>$name,'description'=>$description,'visibility'=>'draft',
        'editions'=>$editions,'offers'=>$offers,'policy'=>['module_key'=>$module,'dependencies'=>$dependencies,
            'update_months'=>$updates,'max_installations'=>$installations],
        'release'=>['version'=>$version],'request_key'=>$request,
        'saved_at'=>is_string($draft['saved_at']??null)?substr($draft['saved_at'],0,19):$seed['saved_at']];
}
function software_onboarding_wizard_upload_file(string $field,array $input):array{
    $draft=software_onboarding_wizard_step($input);
    if((int)$draft['completed_step']<3)throw new InvalidArgumentException('Complete the first three software steps before uploading a package.');
    $request=software_onboarding_upload_file($field,0,$draft);
    $draft['completed_step']=4;$draft['request_key']=$request['request_key'];software_onboarding_wizard_store($draft);
    return $request;
}
/** Explicit creation contract. This return value is authoritative only inside the owning transaction. */
function software_onboarding_wizard_contract(array $wizard):array{
    $wizard=software_onboarding_wizard_stored($wizard);
    $editions=[];foreach($wizard['editions'] as $index=>$edition)$editions[$edition['key']]=[
        'edition_key'=>$edition['key'],'name'=>$edition['name'],'description'=>$edition['description'],
        'sort_order'=>$index*10,'offers'=>[]];
    $variants=[];$skus=[];
    foreach($wizard['offers'] as $offer){
        $edition=$editions[$offer['edition_key']];$sku=software_onboarding_wizard_variant_sku($wizard['name'],$edition['name'],$offer['billing_term']);
        $title=$wizard['name'].' — '.$edition['name'];
        if(strlen($title)>120)throw new InvalidArgumentException('Shorten the software or edition name so the customer-facing offering name fits.');
        if(isset($skus[$sku]))throw new InvalidArgumentException('The selected names produce duplicate software identities.');
        $catalog=['sku'=>$sku,'title'=>$title,'family'=>'software','status'=>'draft',
            'term'=>$offer['billing_term'],'currency'=>'USD','amount'=>number_format($offer['amount_cents']/100,2,'.',''),
            'setup'=>'0.00','cost'=>'','provider_ref'=>'','summary'=>$wizard['description'],
            'features'=>$edition['description'],'terms'=>'','sort_order'=>(string)count($variants)*10];
        $normalizedOffer=['billing_term'=>$offer['billing_term'],'enabled'=>true,'trial_days'=>0,'catalog'=>$catalog];
        $editions[$offer['edition_key']]['offers'][]=$normalizedOffer;
        $skus[$sku]=true;$variants[]=['edition_key'=>$edition['edition_key'],'edition_name'=>$edition['name'],
            'edition_description'=>$edition['description'],'billing_term'=>$offer['billing_term'],
            'amount_cents'=>$offer['amount_cents'],'sku'=>$sku,'catalog'=>$catalog];
    }
    return ['format'=>1,'group'=>[
            'group_key'=>strtolower(software_onboarding_wizard_slug($wizard['name'],40)),
            'name'=>$wizard['name'],'description'=>$wizard['description'],'image_ref'=>null,
            'status'=>'draft','visibility'=>'private','support_ends_at'=>null,
        ],'editions'=>array_values($editions),'offers'=>$variants,'policy'=>$wizard['policy'],
        'packages'=>['full'=>['version'=>$wizard['release']['version'],'role'=>'full'],'upgrade'=>null],
        'release'=>$wizard['release']];
}
function software_onboarding_finish_wizard(array $request,array $inspection):array{
    $contract=software_onboarding_wizard_contract($request['metadata']['wizard']??[]);
    $actor=software_onboarding_require();$products=[];$assets=[];
    foreach($contract['offers'] as $offer)if(one('SELECT id FROM '.table('catalog_products').' WHERE sku=? FOR UPDATE',[$offer['sku']]))
        throw new InvalidArgumentException('A generated software offering already exists. Review the existing product instead of creating a duplicate.');
    foreach($contract['offers'] as $offer){
        $productId=catalog_save_in_transaction(0,0,$offer['catalog']);
        software_product_policy_save_in_transaction($productId,0,$contract['policy']['module_key'],
            $contract['policy']['dependencies'],$contract['policy']['update_months'],$contract['policy']['max_installations'],'');
        $assetId=software_asset_insert_in_transaction($offer['sku'],$contract['release']['version'],
            $contract['group']['name'].' universal installation',$inspection,'',false);
        $products[]=$productId;$assets[]=$assetId;
    }
    $created=['format'=>1,'authority'=>'audit_only','runtime_grouping'=>false,
        'product_ids'=>$products,'asset_ids'=>$assets,
        'offer_count'=>count($products),'created_at'=>gmdate('Y-m-d H:i:s')];
    $metadata=$request['metadata'];$metadata['created']=$created;
    $now=gmdate('Y-m-d H:i:s');query('UPDATE '.table('software_upload_requests')." SET state='complete',product_id=?,asset_id=?,metadata=?,last_error='',updated_at=?,completed_at=? WHERE id=?",
        [$products[0],$assets[0],json_encode($metadata,JSON_THROW_ON_ERROR),$now,$now,(int)$request['id']]);
    license_audit((int)$actor['id'],'software.onboarding.wizard.create',
        'Created software group with '.count($products).' draft offerings and one shared package checksum from request '.$request['request_key']);
    return ['product_id'=>$products[0],'asset_id'=>$assets[0],'product_ids'=>$products,'asset_ids'=>$assets,
        'variant_count'=>count($products),'reused'=>false];
}
function software_onboarding_record_failure(string $requestKey,Throwable $error):void{
    try{
        if(!software_onboarding_ready())return;$actor=software_onboarding_require();$key=software_onboarding_request_key($requestKey);
        $message=trim(preg_replace('/\s+/u',' ',$error->getMessage())??'Software onboarding failed.');
        if($message==='')$message='Software onboarding failed.';$message=substr($message,0,500);
        staff_locked(fn()=>staff_transaction(fn()=>query("UPDATE ".table('software_upload_requests')." SET last_error=?,updated_at=? WHERE request_key=? AND actor_id=? AND state='review'",
            [$message,gmdate('Y-m-d H:i:s'),$key,(int)$actor['id']])));
    }catch(Throwable){/* Preserve the original failure; history recording is best-effort only. */}
}
function software_onboarding_finish(string $requestKey,array $input):array{
    try{return staff_locked(fn()=>staff_transaction(function()use($requestKey,$input):array{
        $actor=software_onboarding_require();$request=software_onboarding_request($requestKey,true);
        if($request['state']==='complete'){
            $created=is_array($request['metadata']['created']??null)?$request['metadata']['created']:null;
            return ['product_id'=>(int)$request['product_id'],'asset_id'=>(int)$request['asset_id'],
                'product_ids'=>$created['product_ids']??[(int)$request['product_id']],
                'asset_ids'=>$created['asset_ids']??[(int)$request['asset_id']],
                'variant_count'=>(int)($created['offer_count']??1),'reused'=>true];
        }
        if($request['state']!=='review')throw new RuntimeException('This software upload is not ready to save.');
        $title=gtext($input,'title',120);$version=gtext($input,'version',40);$productId=gint($input,'product_id',0,2147483647);
        $boundProductId=(int)($request['metadata']['target_product_id']??0);
        $resolved=software_asset_resolve_path((string)$request['stored_path']);
        if($resolved===null)throw new RuntimeException('The staged ZIP is missing. Upload it again; no product was changed.');
        $inspection=software_asset_inspect($resolved);
        if(!hash_equals((string)$request['sha256'],$inspection['sha256'])||(int)$request['byte_size']!==$inspection['byte_size'])
            throw new RuntimeException('The staged ZIP changed. Upload it again; no product was changed.');
        if(isset($request['metadata']['wizard']))return software_onboarding_finish_wizard($request,$inspection);
        if($title===''||!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',$version))throw new InvalidArgumentException('Review the software name and enter a supported version.');
        if($boundProductId>0&&$productId!==$boundProductId)throw new InvalidArgumentException('This upload is bound to its selected software product. Start a new upload to choose another product.');
        $metadata=$request['metadata'];$embedded=(string)($metadata['embedded_sku']??'');
        $product=null;$newProduct=false;
        if($productId>0){
            $product=one('SELECT * FROM '.table('catalog_products').' WHERE id=? FOR UPDATE',[$productId]);
            if(!$product||$product['family']!=='software')throw new InvalidArgumentException('Choose an existing software product.');
            if($embedded!==''&&!hash_equals($embedded,(string)$product['sku']))throw new InvalidArgumentException('The package SKU does not match the selected product.');
        }else{
            $sku=$embedded!==''?$embedded:software_onboarding_generated_sku($title);
            $product=one('SELECT * FROM '.table('catalog_products').' WHERE sku=? FOR UPDATE',[$sku]);
            if($product){
                if($product['family']!=='software')throw new RuntimeException('The package SKU is already assigned to a non-software product.');
                $same=one('SELECT id,sha256 FROM '.table('software_assets').' WHERE sku=? AND version=? FOR UPDATE',[$sku,$version]);
                if(!$same||!hash_equals((string)$same['sha256'],$inspection['sha256']))
                    throw new RuntimeException('This software identity already exists. Select that product before adding a version.');
                $productId=(int)$product['id'];
            }else{
                $productId=catalog_save_in_transaction(0,0,['sku'=>$sku,'title'=>$title,'family'=>'software','status'=>'draft','term'=>'once','currency'=>'USD','amount'=>'','setup'=>'0.00','cost'=>'','provider_ref'=>'','summary'=>'','features'=>'','terms'=>'','sort_order'=>'0']);
                $product=one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[$productId]);$newProduct=true;
            }
        }
        $sku=(string)$product['sku'];
        $existing=one('SELECT id,sha256 FROM '.table('software_assets').' WHERE sku=? AND version=? FOR UPDATE',[$sku,$version]);
        if($existing){
            if(!hash_equals((string)$existing['sha256'],$inspection['sha256']))throw new RuntimeException('That version already exists with different package bytes. Use a new version.');
            $assetId=(int)$existing['id'];$reused=true;
        }else{
            if(!$newProduct&&software_product_policy($productId)['revision']===0){
                software_product_policy_save_in_transaction($productId,0,(string)($metadata['module_key']??''),'',0,2,'');
            }elseif($newProduct){
                software_product_policy_save_in_transaction($productId,0,(string)($metadata['module_key']??''),'',0,2,'');
            }
            $assetId=software_asset_insert_in_transaction($sku,$version,$title,$inspection,'',false);$reused=false;
        }
        $now=gmdate('Y-m-d H:i:s');
        query('UPDATE '.table('software_upload_requests')." SET state='complete',product_id=?,asset_id=?,last_error='',updated_at=?,completed_at=? WHERE id=?",
            [$productId,$assetId,$now,$now,(int)$request['id']]);
        license_audit((int)$actor['id'],'software.onboarding.save','Saved draft software product '.$productId.' with private asset '.$assetId.($reused?' (existing bytes)':''));
        return ['product_id'=>$productId,'asset_id'=>$assetId,'reused'=>$reused];
    }));}catch(Throwable $error){software_onboarding_record_failure($requestKey,$error);throw $error;}
}

/** Delete only expired, unfinished staging bytes while retaining their audit rows. */
function software_onboarding_cleanup_expired(bool $requireOwner=true):int{
    if(!software_onboarding_ready())return 0;
    if(!$requireOwner&&PHP_SAPI!=='cli')throw new RuntimeException('Scheduled software cleanup is available only to the local CLI job runner.');
    return staff_locked(function()use($requireOwner):int{
        if($requireOwner)software_onboarding_require();
        $cutoff=gmdate('Y-m-d H:i:s',time()-172800);$removed=0;
        foreach(all("SELECT id,stored_path FROM ".table('software_upload_requests')." WHERE state='review' AND updated_at<? ORDER BY id LIMIT 50",[$cutoff]) as $row){
            $file=software_asset_resolve_path((string)$row['stored_path']);$deleted=$file===null||@unlink($file);
            if($file!==null&&$deleted)$removed++;
            staff_transaction(fn()=>query($deleted
                ?"UPDATE ".table('software_upload_requests')." SET state='expired',last_error='Staged package expired before save.',updated_at=? WHERE id=? AND state='review'"
                :"UPDATE ".table('software_upload_requests')." SET last_error='Expired staging cleanup could not remove the private ZIP.' WHERE id=? AND state='review'",
                $deleted?[gmdate('Y-m-d H:i:s'),(int)$row['id']]:[(int)$row['id']]));
        }
        return $removed;
    });
}

<?php
/** Guided, owner-private software package onboarding. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/database/migrations/software_onboarding_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_assets.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_product_model.php';

function software_onboarding_require():array{
    if(!software_onboarding_ready())throw new AdminCorrectiveException('Prepare guided software uploads first.');
    if(support_current()||array_key_exists('support',$_GET))throw new AdminCorrectiveException('Leave support mode before managing software packages.');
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
        $limit=300*1024*1024;$expected=fstat($in)['size']??null;
        $copied=stream_copy_to_stream($in,$out,$limit+1);
        // A file stream can complete a bounded copy without setting EOF until the next read.
        if(!is_int($copied)||$copied<22||$copied>$limit||$copied!==$expected||fread($in,1)!==''||!feof($in)){
            throw new InvalidArgumentException('ZIP must be between 22 bytes and 300 MB.');
        }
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
        if($wizard!==[]){
            $metadata['wizard']=software_onboarding_wizard_stored($wizard);
            $metadata['wizard_plan_hash']=software_onboarding_wizard_plan_hash($metadata['wizard']);
        }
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
function software_onboarding_wizard_rule_defaults():array{
    return ['domain_mode'=>'required','max_installations'=>2,'max_activations'=>25,'license_duration_days'=>0,
        'update_months'=>0,'support_months'=>0,'staging_domains'=>0,'development_domains'=>0,'revision'=>0];
}
function software_onboarding_wizard_seed():array{
    return [
        'format'=>1,'completed_step'=>0,'name'=>'','description'=>'','image_ref'=>'','visibility'=>'draft',
        'editions'=>[['key'=>'edition-1','name'=>'Standard','description'=>'','rules'=>software_onboarding_wizard_rule_defaults()]],
        'offers'=>[],'policy'=>['module_key'=>'','dependencies'=>''],
        'release'=>['version'=>'','release_notes'=>'','installation_instructions'=>'','upgrade_enabled'=>false],
        'request_key'=>'','saved_at'=>'',
    ];
}
function software_onboarding_wizard_session():array{
    $identity=$_SESSION['software_product_wizard_identity']??null;
    if(is_array($identity)&&software_product_model_ready()){
        $key=$identity['request_key']??null;$revision=$identity['revision']??null;$hash=$identity['document_hash']??null;
        if(!is_string($key)||!is_int($revision)||$revision<1||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)){
            throw new RuntimeException('The saved software draft identity needs recovery.');
        }
        $row=software_product_draft_load($key);
        if($row['state']!=='editing'||$row['revision']!==$revision){
            throw new AdminCorrectiveException('The saved software draft changed. Reload its latest version.');
        }
        $encoded=software_product_draft_document($row['document']);
        if(!hash_equals($hash,hash('sha256',$encoded)))throw new RuntimeException('The saved software draft needs recovery.');
        $_SESSION['software_product_wizard']=$row['document'];
        return software_onboarding_wizard_stored($row['document'],false);
    }
    $draft=$_SESSION['software_product_wizard']??null;
    if(!is_array($draft)||($draft['format']??null)!==1)return software_onboarding_wizard_seed();
    try{return software_onboarding_wizard_stored($draft,false);}catch(Throwable){
        unset($_SESSION['software_product_wizard']);return software_onboarding_wizard_seed();
    }
}
function software_onboarding_wizard_binding_identity(array $draft):array{
    $draft=software_onboarding_wizard_stored($draft,false);
    $identity=$_SESSION['software_product_wizard_identity']??null;
    if($identity===null){
        if($draft['saved_at']===''){
            try{$encoded=json_encode($draft,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
            catch(JsonException){throw new InvalidArgumentException('Software draft contains unsupported values.');}
            if(strlen($encoded)>131072)throw new InvalidArgumentException('Software draft is too large.');
        }else{$encoded=software_product_draft_document($draft);}
        return ['draft_key'=>'','revision'=>0,
            'document_hash'=>hash('sha256',$encoded)];
    }
    $key=is_array($identity)?($identity['request_key']??null):null;
    $revision=is_array($identity)?($identity['revision']??null):null;
    $hash=is_array($identity)?($identity['document_hash']??null):null;
    if(!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)||!is_int($revision)||$revision<1
        ||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
        ||!hash_equals($hash,hash('sha256',software_product_draft_document($draft)))){
        throw new RuntimeException('The saved software draft identity needs recovery.');
    }
    return ['draft_key'=>$key,'revision'=>$revision,'document_hash'=>$hash];
}
function software_onboarding_wizard_form_binding(array $draft):array{
    software_onboarding_require();$identity=software_onboarding_wizard_binding_identity($draft);
    $token=bin2hex(random_bytes(32));$tokens=$_SESSION['software_product_wizard_form_tokens']??[];
    if(!is_array($tokens))$tokens=[];
    $tokens[$token]=['draft_key'=>$identity['draft_key'],'revision'=>$identity['revision'],
        'document_hash'=>$identity['document_hash'],'issued_at'=>time()];
    if(count($tokens)>96)$tokens=array_slice($tokens,-96,null,true);
    $_SESSION['software_product_wizard_form_tokens']=$tokens;
    return $identity+['form_token'=>$token];
}
function software_onboarding_wizard_post_recovery_allowed():bool{
    return ($GLOBALS['software_onboarding_wizard_bound_post']??false)===true;
}
function software_onboarding_wizard_bound_draft(array $input):array{
    $GLOBALS['software_onboarding_wizard_bound_post']=false;
    software_onboarding_require();$token=$input['wizard_form_token']??null;
    $tokens=$_SESSION['software_product_wizard_form_tokens']??[];
    $bound=is_string($token)&&preg_match('/^[a-f0-9]{64}$/D',$token)&&is_array($tokens)
        ?($tokens[$token]??null):null;
    if(is_string($token)&&is_array($tokens)&&array_key_exists($token,$tokens)){
        unset($tokens[$token]);$_SESSION['software_product_wizard_form_tokens']=$tokens;
    }
    $key=$input['wizard_draft_key']??null;$revision=$input['wizard_draft_revision']??null;
    $hash=$input['wizard_document_hash']??null;
    if(!is_array($bound)||!is_int($bound['issued_at']??null)||$bound['issued_at']<time()-1800
        ||!is_string($key)||($key!==''&&!preg_match('/^[a-f0-9]{64}$/D',$key))
        ||!is_string($revision)||!preg_match('/^(?:0|[1-9][0-9]{0,9})$/D',$revision)
        ||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
        ||!hash_equals((string)($bound['draft_key']??''),$key)
        ||(int)($bound['revision']??-1)!==(int)$revision
        ||!is_string($bound['document_hash']??null)||!hash_equals($bound['document_hash'],$hash)){
        throw new InvalidArgumentException('This software wizard form is stale. Reload the current draft before changing it.');
    }
    $draft=software_onboarding_wizard_session();$current=software_onboarding_wizard_binding_identity($draft);
    if(!hash_equals($current['draft_key'],$key)||$current['revision']!==(int)$revision
        ||!hash_equals($current['document_hash'],$hash)){
        throw new InvalidArgumentException('This software wizard form is stale. Reload the current draft before changing it.');
    }
    $GLOBALS['software_onboarding_wizard_bound_post']=true;
    return $draft;
}
function software_onboarding_wizard_store(array $draft):array{
    software_onboarding_require();
    $draft=software_onboarding_wizard_stored($draft,false);$draft['saved_at']=gmdate('Y-m-d H:i:s');
    if(!software_product_model_ready())throw new AdminCorrectiveException('Prepare software product organization before saving a software draft.');
    $identity=$_SESSION['software_product_wizard_identity']??[];
    $key=is_array($identity)&&is_string($identity['request_key']??null)?$identity['request_key']:'';
    $revision=is_array($identity)&&is_int($identity['revision']??null)?$identity['revision']:0;
    $saved=software_product_draft_save($key,$revision,$draft);$draft=$saved['document'];
    $encoded=software_product_draft_document($draft);
    $_SESSION['software_product_wizard_identity']=[
        'request_key'=>$saved['request_key'],'revision'=>$saved['revision'],'document_hash'=>hash('sha256',$encoded),
    ];
    $_SESSION['software_product_wizard']=$draft;unset($_SESSION['software_product_wizard_form_tokens']);return $draft;
}
function software_onboarding_wizard_clear():void{
    software_onboarding_require();unset($_SESSION['software_product_wizard'],$_SESSION['software_product_wizard_identity'],
        $_SESSION['software_product_wizard_form_tokens']);
}
function software_onboarding_wizard_discard(array $input):void{
    software_onboarding_wizard_bound_draft($input);$identity=$_SESSION['software_product_wizard_identity']??null;
    if(is_array($identity)&&is_string($identity['request_key']??null)&&is_int($identity['revision']??null)){
        software_product_draft_discard($identity['request_key'],$identity['revision']);
    }
    software_onboarding_wizard_clear();
}
function software_onboarding_wizard_resume(string $draftKey,array $input):array{
    software_onboarding_wizard_bound_draft($input);$row=software_product_draft_load($draftKey);
    if($row['state']!=='editing')throw new InvalidArgumentException('Choose an editable software draft.');
    $encoded=software_product_draft_document($row['document']);
    $_SESSION['software_product_wizard']=$row['document'];
    $_SESSION['software_product_wizard_identity']=[
        'request_key'=>$row['request_key'],'revision'=>$row['revision'],'document_hash'=>hash('sha256',$encoded),
    ];
    unset($_SESSION['software_product_wizard_form_tokens']);
    return software_onboarding_wizard_stored($row['document'],false);
}
function software_onboarding_wizard_draft_completion(array $draft):array{
    $identity=$_SESSION['software_product_wizard_identity']??null;
    if(!is_array($identity)||!is_string($identity['request_key']??null)||!is_int($identity['revision']??null)
        ||!is_string($identity['document_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$identity['document_hash'])){
        throw new AdminCorrectiveException('Save the reviewed software draft before creating it.');
    }
    $row=software_product_draft_load($identity['request_key']);$encoded=software_product_draft_document($row['document']);
    if($row['state']!=='editing'||$row['revision']!==$identity['revision']
        ||!hash_equals($identity['document_hash'],hash('sha256',$encoded))
        ||software_onboarding_wizard_plan_hash($row['document'])!==software_onboarding_wizard_plan_hash($draft)){
        throw new AdminCorrectiveException('The saved software draft changed. Reload and review it before creation.');
    }
    return ['draft_key'=>$identity['request_key'],'expected_revision'=>$identity['revision'],'document_hash'=>$identity['document_hash']];
}
function software_onboarding_wizard_scalar(mixed $value,int $limit,string $label,bool $required=false):string{
    if(!is_string($value))throw new InvalidArgumentException('Review '.$label.'.');
    $value=trim(preg_replace('/\s+/u',' ',$value)??'');
    if(($required&&$value==='')||strlen($value)>$limit||str_contains($value,"\0"))throw new InvalidArgumentException('Review '.$label.'.');
    return $value;
}
function software_onboarding_wizard_text(mixed $value,int $limit,string $label):string{
    if(!is_string($value))throw new InvalidArgumentException('Review '.$label.'.');
    $value=trim(str_replace(["\r\n","\r"],"\n",$value));
    if(strlen($value)>$limit||str_contains($value,"\0"))throw new InvalidArgumentException('Review '.$label.'.');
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
function software_onboarding_wizard_image_ref(mixed $value):string{
    $reference=software_onboarding_wizard_scalar($value,255,'the image or icon reference');
    if($reference!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,254}$/D',$reference))
        throw new InvalidArgumentException('Use a reviewed media-library identifier, not a URL or file path.');
    return $reference;
}
function software_onboarding_wizard_step(array $input):array{
    $draft=software_onboarding_wizard_bound_draft($input);
    $step=gint($input,'wizard_step',1,4);
    // Every wizard resubmission invalidates the reviewed package binding before
    // validating another field or reading another upload. A failed Step 4
    // replacement must never leave the previous request eligible for creation.
    if($draft['request_key']!==''){
        $draft['request_key']='';$draft['completed_step']=min((int)$draft['completed_step'],3);
        $draft=software_onboarding_wizard_store($draft);
    }
    $target=gint($input,'wizard_target',1,5,$step);
    if($target>$step+1)throw new InvalidArgumentException('Complete each software step in order.');
    if($step===1){
        $draft['name']=software_onboarding_wizard_scalar($input['software_name']??'',120,'the software name',true);
        $draft['description']=software_onboarding_wizard_scalar($input['software_description']??'',1000,'the software description',true);
        $draft['image_ref']=software_onboarding_wizard_image_ref($input['image_ref']??'');
        $visibility=software_onboarding_wizard_scalar($input['visibility']??'draft',20,'product visibility',true);
        if($visibility!=='draft')throw new InvalidArgumentException('New software must remain a private draft until its release and commercial terms are reviewed.');
        $nextEditions=software_onboarding_wizard_editions($input);
        $sameEditionShape=array_map(static fn(array $edition):array=>[$edition['key'],$edition['name']],$draft['editions']??[])
            ===array_map(static fn(array $edition):array=>[$edition['key'],$edition['name']],$nextEditions);
        foreach($nextEditions as $index=>&$edition)$edition['rules']=$sameEditionShape
            ?($draft['editions'][$index]['rules']??software_onboarding_wizard_rule_defaults())
            :software_onboarding_wizard_rule_defaults();
        unset($edition);
        $draft['visibility']='draft';$draft['editions']=$nextEditions;
        if(!$sameEditionShape)$draft['offers']=[];
        $draft['completed_step']=1;
    }elseif($step===2){
        if((int)$draft['completed_step']<1)throw new InvalidArgumentException('Complete product information first.');
        $offers=[];
        foreach($draft['editions'] as $index=>$edition){
            $enabled=0;
            foreach(['once','month','year'] as $term){
                $trialEnabled=($input['trial_'.$index.'_'.$term]??'')==='1';
                $trialRaw=$input['trial_days_'.$index.'_'.$term]??'';
                if(($input['offer_'.$index.'_'.$term]??'')!=='1'){
                    if($trialEnabled||(is_string($trialRaw)&&trim($trialRaw)!==''))
                        throw new InvalidArgumentException('Enable the billing option before configuring its trial.');
                    continue;
                }
                if(!$trialEnabled&&is_string($trialRaw)&&trim($trialRaw)!=='')
                    throw new InvalidArgumentException('Enable the trial before entering its duration.');
                $offers[]=['edition_key'=>$edition['key'],'billing_term'=>$term,
                    'amount_cents'=>software_onboarding_wizard_cents($input['price_'.$index.'_'.$term]??'',strtolower($edition['name'].' '.$term.' price')),
                    'trial_days'=>$trialEnabled?gint($input,'trial_days_'.$index.'_'.$term,1,365):0];
                $enabled++;
            }
            if($enabled===0)throw new InvalidArgumentException('Enable at least one billing option for '.$edition['name'].'.');
        }
        $draft['offers']=$offers;$draft['completed_step']=2;
    }elseif($step===3){
        if((int)$draft['completed_step']<2)throw new InvalidArgumentException('Complete pricing and billing first.');
        $module=software_onboarding_wizard_scalar($input['module_key']??'',80,'the advanced module key');
        if($module!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/D',$module))throw new InvalidArgumentException('Use only letters, numbers, dots, dashes and underscores in the module key.');
        $dependencies=software_onboarding_wizard_scalar($input['dependencies']??'',1200,'the dependency list');
        foreach($draft['editions'] as $index=>&$edition){
            $domain=software_onboarding_wizard_scalar($input['domain_mode_'.$index]??'required',20,'the domain restriction',true);
            if(!in_array($domain,['none','optional','required'],true))throw new InvalidArgumentException('Choose a supported domain restriction.');
            $edition['rules']=['domain_mode'=>$domain,
                'max_installations'=>gint($input,'max_installations_'.$index,1,25,2),
                'max_activations'=>gint($input,'max_activations_'.$index,1,100,25),
                'license_duration_days'=>gint($input,'license_duration_days_'.$index,0,3650,0),
                'update_months'=>gint($input,'update_months_'.$index,0,120,0),
                'support_months'=>gint($input,'support_months_'.$index,0,120,0),
                'staging_domains'=>gint($input,'staging_domains_'.$index,0,25,0),
                'development_domains'=>gint($input,'development_domains_'.$index,0,25,0),'revision'=>0];
        }unset($edition);
        $draft['policy']=['module_key'=>$module,'dependencies'=>$dependencies];
        $draft['completed_step']=3;
    }else{
        if((int)$draft['completed_step']<3)throw new InvalidArgumentException('Complete licensing rules first.');
        $version=software_onboarding_wizard_scalar($input['version']??'',40,'the release version',true);
        if(!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',$version))throw new InvalidArgumentException('Enter a supported release version.');
        $draft['release']=['version'=>$version,
            'release_notes'=>software_onboarding_wizard_text($input['release_notes']??'',4000,'the release notes'),
            'installation_instructions'=>software_onboarding_wizard_text($input['installation_instructions']??'',8000,'the installation instructions'),
            'upgrade_enabled'=>($input['upgrade_enabled']??'')==='1'];
    }
    $draft['request_key']='';
    return software_onboarding_wizard_store($draft);
}
function software_onboarding_wizard_rules(mixed $rules):array{
    if(!is_array($rules))throw new InvalidArgumentException('Software edition rules are invalid.');
    $expected=['domain_mode','max_installations','max_activations','license_duration_days','update_months',
        'support_months','staging_domains','development_domains','revision'];
    $actual=array_keys($rules);sort($expected,SORT_STRING);sort($actual,SORT_STRING);
    if($actual!==$expected)throw new InvalidArgumentException('Software edition rules are invalid.');
    $domain=$rules['domain_mode']??null;$installations=$rules['max_installations']??null;
    $activations=$rules['max_activations']??null;$duration=$rules['license_duration_days']??null;
    $updates=$rules['update_months']??null;$support=$rules['support_months']??null;
    $staging=$rules['staging_domains']??null;$development=$rules['development_domains']??null;$revision=$rules['revision']??null;
    if(!in_array($domain,['none','optional','required'],true)||!is_int($installations)||$installations<1||$installations>25
        ||!is_int($activations)||$activations<1||$activations>100||!is_int($duration)||$duration<0||$duration>3650
        ||!is_int($updates)||$updates<0||$updates>120||!is_int($support)||$support<0||$support>120
        ||!is_int($staging)||$staging<0||$staging>25||!is_int($development)||$development<0||$development>25
        ||!is_int($revision)||$revision!==0)throw new InvalidArgumentException('Software edition rules are invalid.');
    return ['domain_mode'=>$domain,'max_installations'=>$installations,'max_activations'=>$activations,
        'license_duration_days'=>$duration,'update_months'=>$updates,'support_months'=>$support,
        'staging_domains'=>$staging,'development_domains'=>$development,'revision'=>0];
}
/** Exact, finite plan copied to private staging; never accept arbitrary session keys. */
function software_onboarding_wizard_stored(array $draft,bool $requireComplete=true):array{
    $seed=software_onboarding_wizard_seed();
    $name=software_onboarding_wizard_scalar($draft['name']??'',120,'the software name',$requireComplete);
    $description=software_onboarding_wizard_scalar($draft['description']??'',1000,'the software description',$requireComplete);
    $imageRef=software_onboarding_wizard_image_ref($draft['image_ref']??'');
    if(($draft['visibility']??'draft')!=='draft')throw new InvalidArgumentException('Software visibility is invalid.');
    $storedEditions=$draft['editions']??[];
    if(!is_array($storedEditions))throw new InvalidArgumentException('Software editions are invalid.');
    $editions=[];$keys=[];
    foreach($storedEditions as $index=>$edition){
        if(!is_array($edition)||$index>5)throw new InvalidArgumentException('Software editions are invalid.');
        $editionName=software_onboarding_wizard_scalar($edition['name']??'',60,'the edition name',true);
        $key='edition-'.($index+1);$keys[$key]=true;
        $editions[]=['key'=>$key,'name'=>$editionName,
            'description'=>software_onboarding_wizard_scalar($edition['description']??'',300,'the edition description'),
            'rules'=>software_onboarding_wizard_rules($edition['rules']??software_onboarding_wizard_rule_defaults())];
    }
    if($requireComplete&&!$editions)throw new InvalidArgumentException('Add at least one software edition.');
    $storedOffers=$draft['offers']??[];
    if(!is_array($storedOffers))throw new InvalidArgumentException('Software pricing is invalid.');
    $offers=[];$seen=[];
    foreach($storedOffers as $offer){
        if(!is_array($offer)||!isset($keys[$offer['edition_key']??''])
            ||!in_array($offer['billing_term']??null,['once','month','year'],true)
            ||!is_int($offer['amount_cents']??null)||$offer['amount_cents']<1||$offer['amount_cents']>99999999
            ||!is_int($offer['trial_days']??0)||($offer['trial_days']??0)<0||($offer['trial_days']??0)>365)
            throw new InvalidArgumentException('Software pricing is invalid.');
        $identity=$offer['edition_key'].'|'.$offer['billing_term'];
        if(isset($seen[$identity]))throw new InvalidArgumentException('A billing option was entered twice.');
        $seen[$identity]=true;$offers[]=['edition_key'=>$offer['edition_key'],'billing_term'=>$offer['billing_term'],
            'amount_cents'=>$offer['amount_cents'],'trial_days'=>$offer['trial_days']??0];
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
    $release=$draft['release']??[];$version=is_array($release)?software_onboarding_wizard_scalar($release['version']??'',40,'the release version',$requireComplete):'';
    if($version!==''&&!preg_match('/^[0-9A-Za-z][0-9A-Za-z._-]{0,39}$/D',$version))throw new InvalidArgumentException('Software release version is invalid.');
    $releaseNotes=is_array($release)?software_onboarding_wizard_text($release['release_notes']??'',4000,'the release notes'):'';
    $instructions=is_array($release)?software_onboarding_wizard_text($release['installation_instructions']??'',8000,'the installation instructions'):'';
    $upgrade=is_array($release)?($release['upgrade_enabled']??false):false;
    if(!is_bool($upgrade))throw new InvalidArgumentException('Software package roles are invalid.');
    $completed=$draft['completed_step']??0;if(!is_int($completed)||$completed<0||$completed>4)$completed=0;
    $request=is_string($draft['request_key']??null)&&preg_match('/^[a-f0-9]{64}$/D',$draft['request_key'])?$draft['request_key']:'';
    return ['format'=>1,'completed_step'=>$completed,'name'=>$name,'description'=>$description,'image_ref'=>$imageRef,'visibility'=>'draft',
        'editions'=>$editions,'offers'=>$offers,'policy'=>['module_key'=>$module,'dependencies'=>$dependencies,
        ],
        'release'=>['version'=>$version,'release_notes'=>$releaseNotes,'installation_instructions'=>$instructions,
            'upgrade_enabled'=>$upgrade],'request_key'=>$request,
        'saved_at'=>is_string($draft['saved_at']??null)?substr($draft['saved_at'],0,19):$seed['saved_at']];
}
function software_onboarding_wizard_package_roles(array $release):array{
    $version=$release['version']??null;$upgrade=$release['upgrade_enabled']??null;
    if(!is_string($version)||!is_bool($upgrade))throw new InvalidArgumentException('Software package roles are invalid.');
    return [
        'full'=>['enabled'=>true,'version'=>$version,'role'=>'full','asset_required'=>true],
        'upgrade'=>['enabled'=>$upgrade,'version'=>$version,'role'=>'upgrade','asset_required'=>$upgrade],
    ];
}
function software_onboarding_wizard_plan_hash(array $wizard):string{
    $stored=software_onboarding_wizard_stored($wizard,false);
    $plan=['format'=>3,'name'=>$stored['name'],'description'=>$stored['description'],'image_ref'=>$stored['image_ref'],
        'visibility'=>$stored['visibility'],'editions'=>$stored['editions'],'offers'=>$stored['offers'],
        'policy'=>$stored['policy'],'release'=>$stored['release'],
        'packages'=>software_onboarding_wizard_package_roles($stored['release'])];
    return hash('sha256',json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
}
function software_onboarding_wizard_request_plan_matches(array $request,array $draft):bool{
    $stored=software_onboarding_wizard_stored($draft,false);
    $requestHash=$request['metadata']['wizard_plan_hash']??null;$bound=$request['metadata']['wizard']??null;
    return is_string($requestHash)&&preg_match('/^[a-f0-9]{64}$/D',$requestHash)===1
        &&is_array($bound)&&hash_equals($requestHash,software_onboarding_wizard_plan_hash($bound))
        &&hash_equals($requestHash,software_onboarding_wizard_plan_hash($stored));
}
function software_onboarding_wizard_request_matches(array $request,array $draft):bool{
    $stored=software_onboarding_wizard_stored($draft,false);
    return software_onboarding_wizard_request_plan_matches($request,$stored)
        &&is_string($request['request_key']??null)&&$stored['request_key']!==''
        &&hash_equals($stored['request_key'],$request['request_key']);
}
function software_onboarding_wizard_upload_file(string $field,array $input):array{
    $draft=software_onboarding_wizard_step($input);
    if((int)$draft['completed_step']<3)throw new InvalidArgumentException('Complete the first three software steps before uploading a package.');
    $full=software_onboarding_upload_file($field,0,$draft);$upgrade=null;
    if($draft['release']['upgrade_enabled'])$upgrade=software_onboarding_upload_file('upgrade_package',0,$draft);
    staff_locked(fn()=>staff_transaction(function()use($full,$upgrade):void{
        $actor=software_onboarding_require();$now=gmdate('Y-m-d H:i:s');
        $pairs=[['request'=>$full,'role'=>'full','counterpart'=>$upgrade['request_key']??null]];
        if($upgrade)$pairs[]=['request'=>$upgrade,'role'=>'upgrade','counterpart'=>$full['request_key']];
        foreach($pairs as $pair){
            $row=one('SELECT id,actor_id,state,metadata FROM '.table('software_upload_requests').' WHERE id=? FOR UPDATE',[(int)$pair['request']['id']]);
            if(!$row||(int)$row['actor_id']!==(int)$actor['id']||$row['state']!=='review')throw new RuntimeException('The reviewed package request changed before its role was retained.');
            $metadata=json_decode((string)$row['metadata'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($metadata))throw new RuntimeException('Software upload metadata needs recovery.');
            $metadata['package_role']=$pair['role'];$metadata['counterpart_request_key']=$pair['counterpart'];
            query('UPDATE '.table('software_upload_requests').' SET metadata=?,updated_at=? WHERE id=?',
                [json_encode($metadata,JSON_THROW_ON_ERROR),$now,(int)$row['id']]);
        }
    }));
    $draft['completed_step']=4;$draft['request_key']=$full['request_key'];software_onboarding_wizard_store($draft);
    $identity=$_SESSION['software_product_wizard_identity']??null;
    if(!is_array($identity))throw new RuntimeException('The saved software draft identity needs recovery.');
    staff_locked(fn()=>staff_transaction(function()use($full,$upgrade,$identity):void{
        $actor=software_onboarding_require();$now=gmdate('Y-m-d H:i:s');
        foreach(array_filter([$full,$upgrade]) as $request){
            $row=one('SELECT id,actor_id,state,metadata FROM '.table('software_upload_requests').' WHERE id=? FOR UPDATE',[(int)$request['id']]);
            if(!$row||(int)$row['actor_id']!==(int)$actor['id']||$row['state']!=='review')throw new RuntimeException('The reviewed package request changed before its draft proof was retained.');
            $metadata=json_decode((string)$row['metadata'],true,32,JSON_THROW_ON_ERROR);
            if(!is_array($metadata))throw new RuntimeException('Software upload metadata needs recovery.');
            $metadata['draft_key']=$identity['request_key'];$metadata['draft_revision']=$identity['revision'];
            $metadata['draft_document_hash']=$identity['document_hash'];
            query('UPDATE '.table('software_upload_requests').' SET metadata=?,updated_at=? WHERE id=?',
                [json_encode($metadata,JSON_THROW_ON_ERROR),$now,(int)$row['id']]);
        }
    }));
    return software_onboarding_request($full['request_key']);
}
/** Explicit creation contract. This return value is authoritative only inside the owning transaction. */
function software_onboarding_wizard_contract(array $wizard):array{
    $wizard=software_onboarding_wizard_stored($wizard);
    $editions=[];foreach($wizard['editions'] as $index=>$edition)$editions[$edition['key']]=[
        'edition_key'=>software_product_model_edition_key($edition['key']),'name'=>$edition['name'],'description'=>$edition['description'],
        'sort_order'=>$index*10,'rules'=>$edition['rules'],'offers'=>[]];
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
        $normalizedOffer=['billing_term'=>$offer['billing_term'],'enabled'=>true,'trial_days'=>$offer['trial_days'],'catalog'=>$catalog];
        $editions[$offer['edition_key']]['offers'][]=$normalizedOffer;
        $skus[$sku]=true;$variants[]=['edition_key'=>software_product_model_edition_key($edition['edition_key']),'edition_name'=>$edition['name'],
            'edition_description'=>$edition['description'],'billing_term'=>$offer['billing_term'],
            'amount_cents'=>$offer['amount_cents'],'trial_days'=>$offer['trial_days'],'rules'=>$edition['rules'],
            'sku'=>$sku,'catalog'=>$catalog];
    }
    return ['format'=>2,'group'=>[
            'group_key'=>strtolower(software_onboarding_wizard_slug($wizard['name'],40)),
            'name'=>$wizard['name'],'description'=>$wizard['description'],'image_ref'=>$wizard['image_ref']!==''?$wizard['image_ref']:null,
            'status'=>'draft','visibility'=>'private','support_ends_at'=>null,
        ],'editions'=>array_values($editions),'offers'=>$variants,'policy'=>[
            'module_key'=>$wizard['policy']['module_key'],'dependencies'=>$wizard['policy']['dependencies'],
        ],'packages'=>software_onboarding_wizard_package_roles($wizard['release']),
        'release'=>$wizard['release']];
}
function software_onboarding_wizard_persistence_blockers(array $contract):array{
    return [];
}
function software_onboarding_finish_wizard(array $request,array $inspection):array{
    $contract=software_onboarding_wizard_contract($request['metadata']['wizard']??[]);
    $draft=software_onboarding_wizard_session();
    if(!software_onboarding_wizard_request_matches($request,$draft))
        throw new AdminCorrectiveException('The software plan changed after package validation. Upload the full package again and review the new exact plan.');
    $blockers=software_onboarding_wizard_persistence_blockers($contract);
    if($blockers)throw new RuntimeException('This plan needs normalized persistence before creation: '.implode(' ',$blockers));
    if(($request['metadata']['package_role']??null)!=='full')throw new RuntimeException('The reviewed full-package role needs recovery.');
    $upgradeRequest=null;$upgradeInspection=null;$counterpart=$request['metadata']['counterpart_request_key']??null;
    if($contract['packages']['upgrade']['enabled']){
        if(!is_string($counterpart))throw new AdminCorrectiveException('The reviewed upgrade package is missing.');
        $upgradeRequest=software_onboarding_request($counterpart,true);
        if($upgradeRequest['state']!=='review'||($upgradeRequest['metadata']['package_role']??null)!=='upgrade'
            ||($upgradeRequest['metadata']['counterpart_request_key']??null)!==$request['request_key']
            ||!software_onboarding_wizard_request_plan_matches($upgradeRequest,$draft)){
            throw new AdminCorrectiveException('The reviewed upgrade-package role changed. Upload both packages again.');
        }
        $upgradePath=software_asset_resolve_path((string)$upgradeRequest['stored_path']);
        if($upgradePath===null)throw new AdminCorrectiveException('The staged upgrade ZIP is missing. Upload both packages again.');
        $upgradeInspection=software_asset_inspect($upgradePath);
        if(!hash_equals((string)$upgradeRequest['sha256'],$upgradeInspection['sha256'])
            ||(int)$upgradeRequest['byte_size']!==$upgradeInspection['byte_size']){
            throw new AdminCorrectiveException('The staged upgrade ZIP changed. Upload both packages again.');
        }
    }elseif($counterpart!==null){throw new RuntimeException('The reviewed package roles need recovery.');}
    $draftCompletion=software_onboarding_wizard_draft_completion($draft);
    foreach([$request,$upgradeRequest] as $boundRequest)if($boundRequest!==null){
        if(($boundRequest['metadata']['draft_key']??null)!==$draftCompletion['draft_key']
            ||($boundRequest['metadata']['draft_revision']??null)!==$draftCompletion['expected_revision']
            ||($boundRequest['metadata']['draft_document_hash']??null)!==$draftCompletion['document_hash']){
            throw new RuntimeException('The reviewed package no longer matches the saved software draft.');
        }
    }
    $actor=software_onboarding_require();$products=[];$productIdsBySku=[];
    foreach($contract['offers'] as $offer)if(one('SELECT id FROM '.table('catalog_products').' WHERE sku=? FOR UPDATE',[$offer['sku']]))
        throw new InvalidArgumentException('A generated software offering already exists. Review the existing product instead of creating a duplicate.');
    foreach($contract['offers'] as $offer){
        $productId=catalog_save_in_transaction(0,0,$offer['catalog']);
        software_product_policy_save_in_transaction($productId,0,$contract['policy']['module_key'],
            $contract['policy']['dependencies'],$offer['rules']['update_months'],$offer['rules']['max_installations'],'');
        $products[]=$productId;$productIdsBySku[$offer['sku']]=$productId;
    }
    $identity=strtoupper(substr(hash('sha256',$contract['group']['group_key'].'|'.software_onboarding_wizard_plan_hash($draft)),0,24));
    $fullAssetId=software_asset_insert_in_transaction('SOFTWARE-PACKAGE-'.$identity.'-FULL',$contract['release']['version'],
        $contract['group']['name'].' universal full installation',$inspection,'',false,true);
    $upgradeAssetId=$upgradeInspection===null?null:software_asset_insert_in_transaction(
        'SOFTWARE-PACKAGE-'.$identity.'-UPGRADE',$contract['release']['version'],
        $contract['group']['name'].' universal upgrade',$upgradeInspection,'',false,true);
    $evidence=['full'=>['id'=>$fullAssetId,'version'=>$contract['release']['version'],'sha256'=>$inspection['sha256'],'byte_size'=>$inspection['byte_size']],
        'upgrade'=>$upgradeAssetId===null?null:['id'=>$upgradeAssetId,'version'=>$contract['release']['version'],
            'sha256'=>$upgradeInspection['sha256'],'byte_size'=>$upgradeInspection['byte_size']]];
    $model=software_product_model_create_in_transaction($contract,$productIdsBySku,$evidence,(int)$actor['id'],$draftCompletion);
    $assets=$model['completion']['asset_ids'];
    $created=['format'=>2,'authority'=>'normalized_product_model','runtime_grouping'=>true,
        'group_id'=>(int)$model['id'],'release_id'=>(int)$model['completion']['release_id'],
        'product_ids'=>$products,'asset_ids'=>$assets,'offer_count'=>count($products),'created_at'=>gmdate('Y-m-d H:i:s')];
    $metadata=$request['metadata'];$metadata['created']=$created;
    $now=gmdate('Y-m-d H:i:s');query('UPDATE '.table('software_upload_requests')." SET state='complete',product_id=?,asset_id=?,metadata=?,last_error='',updated_at=?,completed_at=? WHERE id=?",
        [$products[0],$fullAssetId,json_encode($metadata,JSON_THROW_ON_ERROR),$now,$now,(int)$request['id']]);
    if($upgradeRequest){
        $upgradeMetadata=$upgradeRequest['metadata'];$upgradeMetadata['created']=$created;
        query('UPDATE '.table('software_upload_requests')." SET state='complete',product_id=?,asset_id=?,metadata=?,last_error='',updated_at=?,completed_at=? WHERE id=?",
            [$products[0],$upgradeAssetId,json_encode($upgradeMetadata,JSON_THROW_ON_ERROR),$now,$now,(int)$upgradeRequest['id']]);
    }
    license_audit((int)$actor['id'],'software.onboarding.wizard.create',
        'Created normalized software group '.$model['id'].' with '.count($products).' draft offerings from request '.$request['request_key']);
    return ['product_id'=>$products[0],'asset_id'=>$fullAssetId,'product_ids'=>$products,'asset_ids'=>$assets,
        'group_id'=>(int)$model['id'],'release_id'=>(int)$model['completion']['release_id'],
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
                'group_id'=>isset($created['group_id'])?(int)$created['group_id']:null,
                'release_id'=>isset($created['release_id'])?(int)$created['release_id']:null,
                'variant_count'=>(int)($created['offer_count']??1),'reused'=>true];
        }
        if($request['state']!=='review')throw new RuntimeException('This software upload is not ready to save.');
        $title=gtext($input,'title',120);$version=gtext($input,'version',40);$productId=gint($input,'product_id',0,2147483647);
        $boundProductId=(int)($request['metadata']['target_product_id']??0);
        $resolved=software_asset_resolve_path((string)$request['stored_path']);
        if($resolved===null)throw new AdminCorrectiveException('The staged ZIP is missing. Upload it again; no product was changed.');
        $inspection=software_asset_inspect($resolved);
        if(!hash_equals((string)$request['sha256'],$inspection['sha256'])||(int)$request['byte_size']!==$inspection['byte_size'])
            throw new AdminCorrectiveException('The staged ZIP changed. Upload it again; no product was changed.');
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
                    throw new AdminCorrectiveException('This software identity already exists. Select that product before adding a version.');
                $productId=(int)$product['id'];
            }else{
                $productId=catalog_save_in_transaction(0,0,['sku'=>$sku,'title'=>$title,'family'=>'software','status'=>'draft','term'=>'once','currency'=>'USD','amount'=>'','setup'=>'0.00','cost'=>'','provider_ref'=>'','summary'=>'','features'=>'','terms'=>'','sort_order'=>'0']);
                $product=one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[$productId]);$newProduct=true;
            }
        }
        $sku=(string)$product['sku'];
        $existing=one('SELECT id,sha256 FROM '.table('software_assets').' WHERE sku=? AND version=? FOR UPDATE',[$sku,$version]);
        if($existing){
            if(!hash_equals((string)$existing['sha256'],$inspection['sha256']))throw new AdminCorrectiveException('That version already exists with different package bytes. Use a new version.');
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

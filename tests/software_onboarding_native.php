<?php
/** Guided software onboarding checks, disposable MariaDB and private storage only. */
declare(strict_types=1);
require_once __DIR__.'/current_owner_authority.php';
if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test')exit(2);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require __DIR__.'/../site/database/schema/base.php';
$GLOBALS['cwp_config']=require __DIR__.'/../test-runtime/config-fixture.php';
$GLOBALS['cwp_config']['db']['prefix']='swon_';
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'GET'];
start_session();$count=0;
if(($argv[1]??'')==='finish-worker'){
    $_SESSION=['uid'=>1,'auth_version'=>str_repeat('d',32),'login_at'=>time(),'last_activity'=>time()];
    require_once CWP_CODE_ROOT.'/app/licenses/software_onboarding.php';
    $key=$argv[2]??'';$title=$argv[3]??'';$version=$argv[4]??'';$receipt=$argv[5]??'';
    if(!preg_match('/^[a-f0-9]{64}$/D',$key)||!is_dir(dirname($receipt)))exit(2);
    file_put_contents($receipt.'.ready','ready');
    $deadline=microtime(true)+15;while(!is_file($receipt.'.go')&&microtime(true)<$deadline)usleep(20000);
    if(!is_file($receipt.'.go'))throw new RuntimeException('Concurrent onboarding start signal timed out.');
    try{$result=software_onboarding_finish($key,['product_id'=>'0','title'=>$title,'version'=>$version]);echo json_encode(['ok'=>true]+$result,JSON_THROW_ON_ERROR).PHP_EOL;}
    catch(Throwable $e){echo json_encode(['ok'=>false,'type'=>get_class($e),'message'=>$e->getMessage()],JSON_THROW_ON_ERROR).PHP_EOL;}
    exit;
}
function soon_ok(bool $pass,string $name):void{global $count;if(!$pass)throw new RuntimeException($name);$count++;echo 'PASS '.$name.PHP_EOL;}
function soon_deny(callable $work,string $name):void{try{$work();}catch(InvalidArgumentException|RuntimeException|LogicException){soon_ok(true,$name);return;}soon_ok(false,$name);}
function soon_zip(string $path,array $manifest,string $payload='payload'):void{
    $zip=new ZipArchive();if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)throw new RuntimeException('Could not create onboarding ZIP fixture.');
    $zip->addFromString('cajunwebpro.json',json_encode($manifest,JSON_THROW_ON_ERROR));$zip->addFromString('src/app.php','<?php // '.$payload);$zip->close();
}
function soon_wizard_bound(array $input):array{
    $binding=software_onboarding_wizard_form_binding(software_onboarding_wizard_session());
    return soon_wizard_binding_input($binding,$input);
}
function soon_wizard_binding_input(array $binding,array $input=[]):array{
    return array_merge($input,[
        'wizard_draft_key'=>$binding['draft_key'],
        'wizard_draft_revision'=>(string)$binding['revision'],
        'wizard_document_hash'=>$binding['document_hash'],
        'wizard_form_token'=>$binding['form_token'],
    ]);
}
try{
    foreach(schema_statements('swon_') as $sql)db()->exec($sql);
    foreach(default_settings() as $key=>$value)save_setting($key,$value);
    foreach(['studio_schema_version'=>'2','catalog_schema_version'=>'1','license_schema_version'=>'3','license_invoice_cutover'=>'0','invoice_ledger_schema_version'=>'1'] as $key=>$value)save_setting($key,$value);
    $now=gmdate('Y-m-d H:i:s');$password='Synthetic onboarding owner';
    query('INSERT INTO '.table('users').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
        ['Owner','onboarding-owner@example.invalid',password_hash($password,PASSWORD_DEFAULT),str_repeat('d',32),$now]);
    staff_seed_owner(1);$_SESSION=['uid'=>1,'auth_version'=>str_repeat('d',32),'login_at'=>time(),'last_activity'=>time()];
    require_once CWP_CODE_ROOT.'/database/migrations/software_commerce_migrate.php';
    require_once CWP_CODE_ROOT.'/app/licenses/software_onboarding.php';
    require_once CWP_CODE_ROOT.'/includes/layout/admin.php';
    require_once CWP_CODE_ROOT.'/admin/controllers/studio.php';
    require_once CWP_CODE_ROOT.'/admin/views/software_onboarding.php';
    $jobSource=file_get_contents(CWP_CODE_ROOT.'/app/jobs/run.php');
    soon_ok(is_string($jobSource)&&str_contains($jobSource,'software_onboarding_cleanup_expired(false)'),'Shared-host CLI runner invokes bounded software staging expiry without browser authority');
    software_commerce_prepare($password);
    software_product_model_prepare($password);
    soon_ok(software_product_model_ready(),'Owner preparation creates generic software product organization storage');
    soon_ok(!software_onboarding_ready(),'Guided uploads require explicit owner preparation');
    software_onboarding_prepare();soon_ok(software_onboarding_ready(),'Owner preparation creates durable upload staging');
    software_onboarding_prepare();soon_ok(software_onboarding_ready(),'Guided upload preparation is idempotent');
    $requestTable=chr(96).config()['db']['prefix'].'software_upload_requests'.chr(96);db()->exec('ALTER TABLE '.$requestTable.' DROP INDEX asset_lookup');
    soon_ok(!software_onboarding_ready(),'Readiness fails closed when durable staging indexes are incomplete');
    soon_deny(fn()=>software_onboarding_prepare(),'Established incomplete staging is preserved for owner review');
    db()->exec('ALTER TABLE '.$requestTable.' ADD INDEX asset_lookup (asset_id)');soon_ok(software_onboarding_ready(),'Restored staging metadata returns readiness without changing data');
    soon_deny(fn()=>software_asset_insert_in_transaction('SOFTWARE-NOLOCK','1.0','No lock',[],'',false),'Asset composition refuses a caller without the owning transaction');
    soon_deny(fn()=>software_product_policy_save_in_transaction(1,0,'','',0,2,''),'Policy composition refuses a caller without the owning transaction');

    software_onboarding_wizard_clear();$seed=software_onboarding_wizard_session();
    $registryBindings=[];for($index=0;$index<97;$index++)$registryBindings[]=software_onboarding_wizard_form_binding($seed);
    $registry=$_SESSION['software_product_wizard_form_tokens']??[];
    soon_ok(is_array($registry)&&count($registry)===96
        &&!isset($registry[$registryBindings[0]['form_token']])
        &&isset($registry[$registryBindings[96]['form_token']]),
        'Wizard form-token registry retains only the newest 96 exact bindings');
    $expired=software_onboarding_wizard_form_binding($seed);
    $_SESSION['software_product_wizard_form_tokens'][$expired['form_token']]['issued_at']=time()-1801;
    soon_deny(fn()=>software_onboarding_wizard_bound_draft(soon_wizard_binding_input($expired)),
        'Expired wizard form token cannot authorize a draft mutation');
    soon_ok(!software_onboarding_wizard_post_recovery_allowed(),
        'Expired token cannot authorize posted-value recovery into a fresh form');
    $replay=software_onboarding_wizard_form_binding($seed);
    software_onboarding_wizard_bound_draft(soon_wizard_binding_input($replay));
    soon_ok(software_onboarding_wizard_post_recovery_allowed(),
        'Exact one-use binding authorizes validation recovery after authentication');
    soon_deny(fn()=>software_onboarding_wizard_bound_draft(soon_wizard_binding_input($replay)),
        'Consumed wizard form token cannot be replayed');
    soon_ok(!software_onboarding_wizard_post_recovery_allowed(),
        'Rejected token replay clears posted-value recovery authority');
    software_onboarding_wizard_clear();
    $duplicatePost=soon_wizard_bound([
        'wizard_step'=>'1','wizard_target'=>'1','software_name'=>'Recovered & Product',
        'software_description'=>'Authenticated validation recovery.','image_ref'=>'','visibility'=>'draft',
        // Deliberately stale: populated recovered fields remain authoritative
        // for presentation after the exact one-use binding is authenticated.
        'edition_count'=>'1','edition_name_0'=>'Lite','edition_description_0'=>'Entry edition',
        'edition_name_1'=>'Lite','edition_description_1'=>'Professional edition',
    ]);
    $duplicateError='';
    try{software_onboarding_wizard_step($duplicatePost);soon_ok(false,'Duplicate edition validation reaches the recovery response');}
    catch(InvalidArgumentException $error){$duplicateError=$error->getMessage();soon_ok($duplicateError==='Each edition needs a different name.',
        'Duplicate edition validation reaches the recovery response');}
    $previousPost=$_POST;$_POST=['action'=>'catalog_software_wizard_step']+$duplicatePost;
    ob_start();software_onboarding_wizard_admin_view($duplicateError);$duplicateHtml=(string)ob_get_clean();$_POST=$previousPost;
    preg_match_all('/<div class="workspace-card software-edition-card"[^>]*>/', $duplicateHtml,$editionTags);
    $hiddenTags=array_filter($editionTags[0]??[],static fn(string $tag):bool=>preg_match('/\shidden(?:\s|>)/',$tag)===1);
    soon_ok(str_contains($duplicateHtml,'name="software_name" type="text" value="Recovered &amp; Product"')
        &&substr_count($duplicateHtml,'type="text" value="Lite"')===2,
        'Authenticated duplicate response escapes and recovers every posted product value');
    soon_ok(str_contains($duplicateHtml,'name="edition_count" value="2" data-software-edition-count')
        &&count($editionTags[0]??[])===6&&count($hiddenTags)===4
        &&!str_contains($editionTags[0][0]??'',' hidden')&&!str_contains($editionTags[0][1]??'',' hidden'),
        'Authenticated duplicate response server-renders both populated edition slots and hides the remaining four');
    foreach(['wizard_draft_key','wizard_draft_revision','wizard_document_hash'] as $field){
        $binding=software_onboarding_wizard_form_binding($seed);$tampered=soon_wizard_binding_input($binding);
        $tampered[$field]=$field==='wizard_draft_key'?str_repeat('a',64):($field==='wizard_draft_revision'?'1':str_repeat('b',64));
        soon_deny(fn()=>software_onboarding_wizard_bound_draft($tampered),
            'Wizard binding refuses tampered '.$field);
    }
    software_onboarding_wizard_clear();$seed=software_onboarding_wizard_session();
    $tabA=software_onboarding_wizard_form_binding($seed);$tabB=software_onboarding_wizard_form_binding($seed);
    $stepOne=static fn(array $binding,string $name):array=>array_merge([
        'wizard_step'=>'1','wizard_target'=>'1','software_name'=>$name,
        'software_description'=>'Same-session wizard object binding acceptance.','image_ref'=>'','visibility'=>'draft',
        'edition_count'=>'1','edition_name_0'=>'Standard','edition_description_0'=>'Default edition',
    ],[
        'wizard_draft_key'=>$binding['draft_key'],'wizard_draft_revision'=>(string)$binding['revision'],
        'wizard_document_hash'=>$binding['document_hash'],'wizard_form_token'=>$binding['form_token'],
    ]);
    $draftX=software_onboarding_wizard_step($stepOne($tabA,'Two-tab draft X'));
    $identityX=$_SESSION['software_product_wizard_identity'];
    soon_deny(fn()=>software_onboarding_wizard_step($stepOne($tabB,'Stale seed overwrite')),
        'A second unsaved tab cannot overwrite the first tab newly persisted draft');
    $rowX=software_product_draft_load($identityX['request_key']);
    soon_ok($rowX['state']==='editing'&&$rowX['document']['name']==='Two-tab draft X',
        'Refused unsaved-tab replay preserves the exact first persisted draft');

    software_onboarding_wizard_clear();$draftY=software_onboarding_wizard_step(soon_wizard_bound([
        'wizard_step'=>'1','wizard_target'=>'1','software_name'=>'Two-tab draft Y',
        'software_description'=>'Resume and discard binding acceptance.','image_ref'=>'','visibility'=>'draft',
        'edition_count'=>'1','edition_name_0'=>'Standard','edition_description_0'=>'Default edition',
    ]));
    $identityY=$_SESSION['software_product_wizard_identity'];
    $staleYStep=software_onboarding_wizard_form_binding($draftY);$staleYDiscard=software_onboarding_wizard_form_binding($draftY);
    $resumeX=software_onboarding_wizard_form_binding($draftY);
    $resumedX=software_onboarding_wizard_resume($identityX['request_key'],[
        'wizard_draft_key'=>$resumeX['draft_key'],'wizard_draft_revision'=>(string)$resumeX['revision'],
        'wizard_document_hash'=>$resumeX['document_hash'],'wizard_form_token'=>$resumeX['form_token'],
    ]);
    soon_ok($resumedX['name']==='Two-tab draft X'
        &&$_SESSION['software_product_wizard_identity']['request_key']===$identityX['request_key'],
        'A bound resume switches to the exact selected saved draft');
    $staleStep=$stepOne($staleYStep,'Rejected stale draft Y');$staleError='';
    try{software_onboarding_wizard_step($staleStep);soon_ok(false,'A stale tab cannot submit values for a different resumed draft');}
    catch(InvalidArgumentException $error){$staleError=$error->getMessage();soon_ok(str_contains($staleError,'form is stale'),
        'A stale tab cannot submit values for a different resumed draft');}
    soon_ok(!software_onboarding_wizard_post_recovery_allowed(),
        'Stale object rejection cannot rebind its posted values to the resumed draft');
    $previousPost=$_POST;$_POST=['action'=>'catalog_software_wizard_step']+$staleStep;
    ob_start();software_onboarding_wizard_admin_view($staleError);$staleHtml=(string)ob_get_clean();$_POST=$previousPost;
    soon_ok(str_contains($staleHtml,'value="Two-tab draft X"')
        &&!str_contains($staleHtml,'value="Rejected stale draft Y"'),
        'Stale error response redisplays authoritative resumed-draft values instead of rejected input');
    $followup=software_onboarding_wizard_step(soon_wizard_bound([
        'wizard_step'=>'1','wizard_target'=>'1','software_name'=>'Two-tab draft X',
        'software_description'=>'Same-session wizard object binding acceptance.','image_ref'=>'','visibility'=>'draft',
        'edition_count'=>'1','edition_name_0'=>'Standard','edition_description_0'=>'Default edition',
    ]));
    soon_ok($followup['name']==='Two-tab draft X'
        &&software_product_draft_load($identityY['request_key'])['document']['name']==='Two-tab draft Y',
        'Fresh follow-up submission cannot copy rejected stale values across drafts');
    soon_deny(fn()=>software_onboarding_wizard_discard([
        'wizard_draft_key'=>$staleYDiscard['draft_key'],'wizard_draft_revision'=>(string)$staleYDiscard['revision'],
        'wizard_document_hash'=>$staleYDiscard['document_hash'],'wizard_form_token'=>$staleYDiscard['form_token'],
    ]),'A stale tab cannot discard a different draft resumed in the same session');
    soon_ok(software_product_draft_load($identityX['request_key'])['state']==='editing'
        &&software_product_draft_load($identityY['request_key'])['state']==='editing',
        'Refused stale discard preserves both same-session drafts');
    $discardX=software_onboarding_wizard_form_binding(software_onboarding_wizard_session());
    software_onboarding_wizard_discard([
        'wizard_draft_key'=>$discardX['draft_key'],'wizard_draft_revision'=>(string)$discardX['revision'],
        'wizard_document_hash'=>$discardX['document_hash'],'wizard_form_token'=>$discardX['form_token'],
    ]);
    soon_ok(software_product_draft_load($identityX['request_key'])['state']==='discarded'
        &&software_product_draft_load($identityY['request_key'])['state']==='editing',
        'Bound discard changes only the draft displayed by its exact form');
    $seedBinding=software_onboarding_wizard_form_binding(software_onboarding_wizard_session());
    software_onboarding_wizard_resume($identityY['request_key'],[
        'wizard_draft_key'=>$seedBinding['draft_key'],'wizard_draft_revision'=>(string)$seedBinding['revision'],
        'wizard_document_hash'=>$seedBinding['document_hash'],'wizard_form_token'=>$seedBinding['form_token'],
    ]);

    $temporary=sys_get_temp_dir().DIRECTORY_SEPARATOR.'cwp-onboarding-'.bin2hex(random_bytes(5));mkdir($temporary,0700,true);
    $first=$temporary.DIRECTORY_SEPARATOR.'first.zip';soon_zip($first,['title'=>'Native Onboard','version'=>'1.2.3','sku'=>'SOFTWARE-NATIVE-ONBOARD','module_key'=>'native-onboard','require'=>['php'=>'>=8.2']]);
    $request=software_onboarding_stage($first,'native-onboard.zip',false);
    soon_ok($request['state']==='review'&&$request['metadata']['title']==='Native Onboard'&&$request['metadata']['version']==='1.2.3','Supported metadata prefills name and version without code execution');
    soon_ok($request['metadata']['embedded_sku']==='SOFTWARE-NATIVE-ONBOARD'&&str_contains($request['metadata']['compatibility'],'php >=8.2'),'Embedded product identity and declared compatibility are preserved honestly');
    $saved=software_onboarding_finish($request['request_key'],['product_id'=>'0','title'=>'Native Onboard','version'=>'1.2.3']);
    $product=one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[$saved['product_id']]);$asset=one('SELECT * FROM '.table('software_assets').' WHERE id=?',[$saved['asset_id']]);
    soon_ok($product['sku']==='SOFTWARE-NATIVE-ONBOARD'&&$product['status']==='draft'&&$product['amount_cents']===null&&$product['terms']==='','New software stays draft without invented price or terms');
    soon_ok((int)$asset['is_published']===0&&$asset['released_at']===null&&!preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~',(string)$asset['file_path']),'Package is owner-private and stores only a relative private reference');
    $policy=software_product_policy((int)$product['id']);soon_ok($policy['module_key']==='native-onboard'&&$policy['max_installations']===2&&$policy['update_months']===0,'Default license settings and detected module key save atomically');
    soon_ok(software_asset_resolve_path((string)$asset['file_path'])!==null,'Saved private asset resolves to the exact retained ZIP');

    $wizard=software_onboarding_wizard_seed();
    $wizard['completed_step']=3;$wizard['name']='Wizard Suite';$wizard['description']='Generic wizard-created software family.';
    $wizard['editions']=[
        ['key'=>'edition-1','name'=>'Lite','description'=>'Entry edition','rules'=>software_onboarding_wizard_rule_defaults()],
        ['key'=>'edition-2','name'=>'Pro','description'=>'Professional edition','rules'=>software_onboarding_wizard_rule_defaults()],
    ];
    $wizard['offers']=[];
    foreach($wizard['editions'] as $edition)foreach(['once'=>4900,'month'=>900,'year'=>9000] as $term=>$amount)$wizard['offers'][]=[
        'edition_key'=>$edition['key'],'billing_term'=>$term,'amount_cents'=>$amount,'trial_days'=>0];
    foreach($wizard['editions'] as &$edition){$edition['rules']['max_installations']=3;$edition['rules']['update_months']=12;}unset($edition);
    $wizard['policy']=['module_key'=>'wizard-suite','dependencies'=>''];
    $wizard['release']=['version'=>'2.0.0','release_notes'=>'','installation_instructions'=>'','upgrade_enabled'=>false];
    $wizard=software_onboarding_wizard_store($wizard);
    $wizardZip=$temporary.DIRECTORY_SEPARATOR.'wizard-universal.zip';soon_zip($wizardZip,['title'=>'Wizard Suite','version'=>'2.0.0'],'universal');
    $wizardRequest=software_onboarding_stage($wizardZip,'wizard-universal.zip',false,0,$wizard);
    $wizard['completed_step']=4;$wizard['request_key']=$wizardRequest['request_key'];$wizard=software_onboarding_wizard_store($wizard);
    $identity=$_SESSION['software_product_wizard_identity'];$metadata=$wizardRequest['metadata'];
    $metadata['package_role']='full';$metadata['counterpart_request_key']=null;
    $metadata['draft_key']=$identity['request_key'];$metadata['draft_revision']=$identity['revision'];
    $metadata['draft_document_hash']=$identity['document_hash'];
    query('UPDATE '.table('software_upload_requests').' SET metadata=? WHERE id=?',
        [json_encode($metadata,JSON_THROW_ON_ERROR),(int)$wizardRequest['id']]);
    $wizardRequest=software_onboarding_request($wizardRequest['request_key']);
    soon_ok(($wizardRequest['metadata']['wizard_plan_hash']??'')===software_onboarding_wizard_plan_hash($wizard)
        &&software_onboarding_wizard_request_matches($wizardRequest,$wizard),
        'Validated upload is bound to the canonical pre-upload commercial and licensing plan');
    $createBinding=software_onboarding_wizard_form_binding($wizard);
    $createDraft=software_onboarding_wizard_bound_draft(soon_wizard_binding_input($createBinding));
    soon_ok($createDraft['request_key']===$wizardRequest['request_key']
        &&software_onboarding_wizard_post_recovery_allowed(),
        'Final create boundary consumes an exact reviewed-draft form binding before persistence');
    $wizardCreated=software_onboarding_finish($wizardRequest['request_key'],[]);
    soon_ok($wizardCreated['variant_count']===6&&count($wizardCreated['product_ids'])===6
        &&count($wizardCreated['asset_ids'])===1&&$wizardCreated['group_id']>0&&$wizardCreated['release_id']>0,
        'Wizard atomically creates two editions, all six generic billing offers and one shared package release');
    $wizardGroup=software_product_model_group_record((int)$wizardCreated['group_id']);
    soon_ok(count($wizardGroup['editions'])===2
        &&array_map(static fn(array $edition):array=>array_column($edition['offers'],'billing_term'),$wizardGroup['editions'])
            ===[['once','month','year'],['once','month','year']]
        &&count($wizardGroup['packages'])===1&&count($wizardGroup['releases'])===1,
        'Created graph retains both edition policies, one-time, monthly and annual offers, and the shared universal package');
    $wizardReplay=software_onboarding_finish($wizardRequest['request_key'],[]);
    soon_ok($wizardReplay['reused']&&$wizardReplay['group_id']===$wizardCreated['group_id']
        &&$wizardReplay['release_id']===$wizardCreated['release_id']
        &&(int)query('SELECT COUNT(*) FROM '.table('catalog_products')." WHERE sku LIKE 'SOFTWARE-WIZARD-SUITE-%'")->fetchColumn()===6,
        'Completed wizard replay returns the retained graph and creates no duplicate offer');
    software_onboarding_wizard_clear();$wizard['request_key']=$wizardRequest['request_key'];
    $_SESSION['software_product_wizard']=$wizard;
    try{software_onboarding_wizard_step(soon_wizard_bound([
        'wizard_step'=>'4','wizard_target'=>'5','version'=>'not a version','release_notes'=>'Invalid replacement',
        'installation_instructions'=>'Do not retain the old binding',
    ]));soon_ok(false,'Failed replacement validation cannot retain the previous package binding');}
    catch(InvalidArgumentException $error){
        $failedValidation=software_onboarding_wizard_session();
        soon_ok(str_contains($error->getMessage(),'supported release version')&&$failedValidation['request_key']===''
            &&$failedValidation['completed_step']===3
            &&!software_onboarding_wizard_request_matches($wizardRequest,$failedValidation),
            'Failed Step-4 validation invalidates stale creation authority before validating release fields');
    }
    software_onboarding_wizard_clear();$wizard['request_key']=$wizardRequest['request_key'];
    $_SESSION['software_product_wizard']=$wizard;
    $_FILES['package']=['error'=>UPLOAD_ERR_NO_FILE,'tmp_name'=>'','name'=>''];
    try{software_onboarding_wizard_upload_file('package',soon_wizard_bound([
        'wizard_step'=>'4','wizard_target'=>'5','version'=>'2.0.1','release_notes'=>'Replacement notes',
        'installation_instructions'=>'Replacement instructions','upgrade_enabled'=>'1',
    ]));soon_ok(false,'Failed replacement upload cannot retain the previous package binding');}
    catch(InvalidArgumentException $error){
        $failedReplacement=software_onboarding_wizard_session();$retainedRequest=software_onboarding_request($wizardRequest['request_key']);
        soon_ok(str_contains($error->getMessage(),'Choose a ZIP package')&&$failedReplacement['request_key']===''
            &&$failedReplacement['completed_step']===3
            &&$failedReplacement['release']===['version'=>'2.0.1','release_notes'=>'Replacement notes',
                'installation_instructions'=>'Replacement instructions','upgrade_enabled'=>true]
            &&$retainedRequest['state']==='complete'&&!software_onboarding_wizard_request_matches($retainedRequest,$failedReplacement),
            'Failed replacement upload preserves completed private history but invalidates stale creation authority');
    }finally{unset($_FILES['package']);}
    $fill=[];$params=[];$tuple='('.implode(',',array_fill(0,17,'?')).')';
    for($i=0;$i<501;$i++){
        $fill[]=$tuple;$label=str_pad((string)$i,3,'0',STR_PAD_LEFT);
        array_push($params,'SOFTWARE-FILLER-'.$label,'AAA filler '.$label,'software','draft','once','USD',null,0,null,'','','','',0,1,$now,$now);
    }
    query('INSERT INTO '.table('catalog_products').' (sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision,created_at,updated_at) VALUES '.implode(',',$fill),$params);
    $boundChoice=software_onboarding_product_choices((int)$product['id']);
    soon_ok($boundChoice===[(string)$product['id']=>'Native Onboard · SOFTWARE-NATIVE-ONBOARD'],'Bound review fetches its exact product title and SKU even outside the capped general list');

    $concurrent=$temporary.DIRECTORY_SEPARATOR.'concurrent.zip';soon_zip($concurrent,['title'=>'Concurrent Product','version'=>'2.0.0']);
    $concurrentRequests=[software_onboarding_stage($concurrent,'concurrent-a.zip',false),software_onboarding_stage($concurrent,'concurrent-b.zip',false)];
    $race=$temporary.DIRECTORY_SEPARATOR.'race';$workers=[];
    foreach($concurrentRequests as $index=>$candidate){
        $receipt=$race.'-'.$index;
        $process=proc_open([PHP_BINARY,__FILE__,'finish-worker',$candidate['request_key'],'Concurrent Product','2.0.0',$receipt],
            [0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',$receipt.'.out','w'],2=>['file',$receipt.'.err','w']],$pipes);
        if(!is_resource($process))throw new RuntimeException('Concurrent onboarding worker did not start.');$workers[]=[$process,$receipt];
    }
    $ready=[];$deadline=microtime(true)+15;do{$ready=array_filter($workers,fn($worker)=>is_file($worker[1].'.ready'));if(count($ready)===2)break;usleep(20000);}while(microtime(true)<$deadline);
    if(count($ready)!==2)throw new RuntimeException('Concurrent onboarding workers did not become ready.');
    foreach($workers as $worker)file_put_contents($worker[1].'.go','go');$raceResults=[];
    foreach($workers as [$process,$receipt]){
        $deadline=microtime(true)+15;do{$status=proc_get_status($process);if(!$status['running'])break;usleep(20000);}while(microtime(true)<$deadline);
        if($status['running']){proc_terminate($process);throw new RuntimeException('Concurrent onboarding worker did not finish.');}
        proc_close($process);$stderr=file_get_contents($receipt.'.err');if($stderr!=='')throw new RuntimeException('Concurrent onboarding diagnostics: '.$stderr);
        $raceResults[]=json_decode(file_get_contents($receipt.'.out'),true,32,JSON_THROW_ON_ERROR);
    }
    soon_ok(count(array_filter($raceResults,fn($result)=>$result['ok']))===2&&count(array_filter($raceResults,fn($result)=>$result['reused']))===1,'Simultaneous creation serializes to one product and one immutable asset');
    soon_ok((int)query('SELECT COUNT(*) FROM '.table('catalog_products')." WHERE title='Concurrent Product'")->fetchColumn()===1&&(int)query('SELECT COUNT(*) FROM '.table('software_assets')." WHERE title='Concurrent Product'")->fetchColumn()===1,'Concurrent SKU creation leaves no duplicate database rows');

    $repeat=software_onboarding_stage($first,'native-onboard-again.zip',false);$same=software_onboarding_finish($repeat['request_key'],['product_id'=>'0','title'=>'Renamed display input','version'=>'1.2.3']);
    soon_ok($same['reused']&&$same['product_id']===$saved['product_id']&&$same['asset_id']===$saved['asset_id'],'Identical package replay resolves to the existing immutable product version');
    soon_ok((int)query('SELECT COUNT(*) FROM '.table('catalog_products')." WHERE sku='SOFTWARE-NATIVE-ONBOARD'")->fetchColumn()===1&&(int)query('SELECT COUNT(*) FROM '.table('software_assets')." WHERE sku='SOFTWARE-NATIVE-ONBOARD' AND version='1.2.3'")->fetchColumn()===1,'Replay creates no duplicate product or asset');

    $changed=$temporary.DIRECTORY_SEPARATOR.'changed.zip';soon_zip($changed,['title'=>'Native Onboard','version'=>'1.2.3','sku'=>'SOFTWARE-NATIVE-ONBOARD'],'different');
    $changedRequest=software_onboarding_stage($changed,'changed.zip',false);
    soon_deny(fn()=>software_onboarding_finish($changedRequest['request_key'],['product_id'=>(string)$saved['product_id'],'title'=>'Native Onboard','version'=>'1.2.3']),'Different bytes cannot replace an existing version');
    soon_ok((int)query('SELECT COUNT(*) FROM '.table('software_assets')." WHERE sku='SOFTWARE-NATIVE-ONBOARD'")->fetchColumn()===1,'Rejected replacement preserves the immutable package row');

    $next=$temporary.DIRECTORY_SEPARATOR.'next.zip';soon_zip($next,['title'=>'Native Onboard','version'=>'1.2.4','sku'=>'SOFTWARE-NATIVE-ONBOARD'],'next');
    $nextRequest=software_onboarding_stage($next,'next.zip',false);$nextSaved=software_onboarding_finish($nextRequest['request_key'],['product_id'=>(string)$saved['product_id'],'title'=>'Native Onboard','version'=>'1.2.4']);
    soon_ok(!$nextSaved['reused']&&(int)query('SELECT COUNT(*) FROM '.table('software_assets')." WHERE sku='SOFTWARE-NATIVE-ONBOARD'")->fetchColumn()===2,'Existing product accepts a distinct reviewed version without changing its SKU');

    $bound=$temporary.DIRECTORY_SEPARATOR.'bound.zip';soon_zip($bound,['title'=>'Changed Display Name','version'=>'1.2.5'],'bound');
    $boundRequest=software_onboarding_stage($bound,'bound.zip',false,(int)$saved['product_id']);
    soon_ok((int)$boundRequest['metadata']['target_product_id']===(int)$saved['product_id'],'Add-version staging durably binds the selected software product');
    soon_deny(fn()=>software_onboarding_finish($boundRequest['request_key'],['product_id'=>'0','title'=>'Changed Display Name','version'=>'1.2.5']),'Bound version upload cannot switch to a new product during review');
    $boundSaved=software_onboarding_finish($boundRequest['request_key'],['product_id'=>(string)$saved['product_id'],'title'=>'Changed Display Name','version'=>'1.2.5']);
    soon_ok($boundSaved['product_id']===$saved['product_id']&&(int)query('SELECT COUNT(*) FROM '.table('catalog_products')." WHERE title='Changed Display Name'")->fetchColumn()===0,'Metadata-free version remains attached to its selected product');

    $missing=$temporary.DIRECTORY_SEPARATOR.'missing.zip';soon_zip($missing,['title'=>'Missing Stage','version'=>'1.0.0']);$missingRequest=software_onboarding_stage($missing,'missing.zip',false);
    $missingFile=software_asset_resolve_path((string)$missingRequest['stored_path']);if($missingFile===null)throw new RuntimeException('Missing-file fixture did not stage.');unlink($missingFile);
    $productsBefore=(int)query('SELECT COUNT(*) FROM '.table('catalog_products'))->fetchColumn();$assetsBefore=(int)query('SELECT COUNT(*) FROM '.table('software_assets'))->fetchColumn();
    soon_deny(fn()=>software_onboarding_finish($missingRequest['request_key'],['product_id'=>'0','title'=>'Missing Stage','version'=>'1.0.0']),'Missing staged storage fails before any catalog mutation');
    soon_ok((int)query('SELECT COUNT(*) FROM '.table('catalog_products'))->fetchColumn()===$productsBefore&&(int)query('SELECT COUNT(*) FROM '.table('software_assets'))->fetchColumn()===$assetsBefore,'Missing storage leaves products and assets unchanged');

    $rollback=$temporary.DIRECTORY_SEPARATOR.'rollback.zip';soon_zip($rollback,['title'=>'Rollback Product','version'=>'1.0.0']);$rollbackRequest=software_onboarding_stage($rollback,'rollback.zip',false);
    $bad=$rollbackRequest['metadata'];$bad['module_key']=str_repeat('x',81);query('UPDATE '.table('software_upload_requests').' SET metadata=? WHERE id=?',[json_encode($bad,JSON_THROW_ON_ERROR),(int)$rollbackRequest['id']]);
    soon_deny(fn()=>software_onboarding_finish($rollbackRequest['request_key'],['product_id'=>'0','title'=>'Rollback Product','version'=>'1.0.0']),'Late policy validation rolls back the product and asset together');
    soon_ok(!one("SELECT id FROM ".table('catalog_products')." WHERE title='Rollback Product'")&&!one("SELECT id FROM ".table('software_assets')." WHERE title='Rollback Product'"),'Failed atomic save leaves no partial database rows');
    $rollbackRow=software_onboarding_request($rollbackRequest['request_key']);soon_ok($rollbackRow['state']==='review'&&$rollbackRow['last_error']!==''&&software_asset_resolve_path((string)$rollbackRow['stored_path'])!==null,'Failed save retains precise history and a recoverable staged request rather than an orphan');

    $expired=$temporary.DIRECTORY_SEPARATOR.'expired.zip';soon_zip($expired,['title'=>'Expired Stage','version'=>'1.0.0']);$expiredRequest=software_onboarding_stage($expired,'expired.zip',false);
    query('UPDATE '.table('software_upload_requests').' SET updated_at=? WHERE id=?',[gmdate('Y-m-d H:i:s',time()-172801),(int)$expiredRequest['id']]);
    soon_ok(software_onboarding_cleanup_expired()===1,'Expired unfinished private staging is removed under current owner authority');
    $expiredRow=one('SELECT state,last_error FROM '.table('software_upload_requests').' WHERE id=?',[(int)$expiredRequest['id']]);
    soon_ok($expiredRow['state']==='expired'&&$expiredRow['last_error']!==''&&software_asset_resolve_path((string)$expiredRequest['stored_path'])===null,'Expired cleanup retains useful history without orphaned bytes');

    $scheduled=$temporary.DIRECTORY_SEPARATOR.'scheduled.zip';soon_zip($scheduled,['title'=>'Scheduled Expiry','version'=>'1.0.0']);$scheduledRequest=software_onboarding_stage($scheduled,'scheduled.zip',false);
    query('UPDATE '.table('software_upload_requests').' SET updated_at=? WHERE id=?',[gmdate('Y-m-d H:i:s',time()-172801),(int)$scheduledRequest['id']]);
    $_SESSION=[];soon_ok(software_onboarding_cleanup_expired(false)===1,'Scheduled maintenance expires abandoned staging without an interactive session');
    $_SESSION=['uid'=>1,'auth_version'=>str_repeat('d',32),'login_at'=>time(),'last_activity'=>time()];
    soon_ok(one('SELECT state FROM '.table('software_upload_requests').' WHERE id=?',[(int)$scheduledRequest['id']])['state']==='expired','Scheduled cleanup retains the expired request history and removes only its staging bytes');

    soon_deny(fn()=>cwp_test_owner_revoked(fn()=>software_onboarding_finish($rollbackRequest['request_key'],['product_id'=>'0','title'=>'Denied','version'=>'1.0.1'])),'Revoked owner authority is rechecked at the mutation boundary');
    echo 'Software onboarding native: '.$count.' checks passed'.PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'FAIL: '.get_class($e).': '.$e->getMessage().PHP_EOL);exit(1);}

<?php
/** Native acceptance for the generic software product model on disposable SQL only. */
declare(strict_types=1);

$testDatabase=getenv('CWP_TEST_DATABASE');$testHost=getenv('CWP_TEST_HOST');$testPort=getenv('CWP_TEST_PORT');
if(PHP_SAPI!=='cli'||$testDatabase!=='cwp_product_model_test'||$testHost!=='127.0.0.1'
    ||!is_string($testPort)||!preg_match('/^[1-9][0-9]{0,4}$/D',$testPort)||(int)$testPort>65535)exit(2);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require __DIR__.'/../site/database/schema/base.php';
require __DIR__.'/../site/database/schema/software_commerce_schema.php';
require __DIR__.'/../site/database/schema/software_product_model_schema.php';
$testConfig=require __DIR__.'/../test-runtime/config-fixture.php';$testDb=$testConfig['db']??null;
if(!is_array($testConfig)||!is_array($testDb)
    ||($testDb['host']??null)!==$testHost||($testDb['name']??null)!==$testDatabase
    ||(int)($testDb['port']??0)!==(int)$testPort
    ||($testDb['user']??null)!==getenv('CWP_TEST_USER')||($testDb['pass']??null)!==getenv('CWP_TEST_PASSWORD'))exit(2);
$testPrefix='spmn_'.bin2hex(random_bytes(6)).'_';
$testConfig['db']['prefix']=$testPrefix;$GLOBALS['cwp_config']=$testConfig;
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'GET'];
start_session();$checks=0;

function spmn_ok(bool $pass,string $name):void{
    global $checks;if(!$pass)throw new RuntimeException($name);$checks++;echo 'PASS '.$name.PHP_EOL;
}
function spmn_refuse(callable $work,string $name,string $message=''):void{
    try{$work();}
    catch(Throwable $error){
        if($error instanceof PDOException)throw $error;
        if($message!==''&&!str_contains($error->getMessage(),$message))throw new RuntimeException($name.' wrong refusal: '.$error->getMessage(),0,$error);
        spmn_ok(true,$name);return;
    }
    throw new RuntimeException($name.' unexpectedly succeeded.');
}
function spmn_transaction(callable $work):mixed{
    return staff_locked(function()use($work):mixed{
        db()->beginTransaction();
        try{$result=$work();db()->commit();return $result;}
        catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
    });
}
function spmn_catalog(string $sku,string $term,string $amount):array{
    return ['sku'=>$sku,'title'=>'Native Product Model — Pro','family'=>'software','status'=>'draft','term'=>$term,
        'currency'=>'USD','amount'=>$amount,'setup'=>'0.00','cost'=>'','provider_ref'=>'','summary'=>'Synthetic native product model',
        'features'=>'Synthetic Pro edition','terms'=>'','sort_order'=>'10'];
}
function spmn_product(array $catalog,array $rules,string $module='native.model'):int{
    $data=catalog_product_input($catalog);$now=gmdate('Y-m-d H:i:s');
    query('INSERT INTO '.table('catalog_products').' (sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)',[
        $data['sku'],$data['title'],$data['family'],$data['status'],$data['term'],$data['currency'],$data['amount_cents'],
        $data['setup_cents'],$data['cost_cents'],$data['provider_ref'],$data['summary'],$data['features'],$data['terms'],$data['sort_order'],$now,$now,
    ]);
    $id=(int)db()->lastInsertId();
    query('INSERT INTO '.table('software_product_policies').' (product_id,module_key,dependencies,update_months,max_installations,revision,updated_by,updated_at) VALUES (?,?,?,?,?,1,1,?)',
        [$id,$module,'[]',$rules['update_months'],$rules['max_installations'],$now]);
    return $id;
}
function spmn_asset(string $sku,string $version,string $hash,int $bytes):int{
    query('INSERT INTO '.table('software_assets').' (sku,version,title,file_path,sha256,byte_size,is_published,released_at,created_at) VALUES (?,?,?,?,?,?,0,NULL,?)',
        [$sku,$version,'Synthetic private package','synthetic-private.zip',$hash,$bytes,gmdate('Y-m-d H:i:s')]);
    return (int)db()->lastInsertId();
}
function spmn_zip(string $path,string $role):array{
    $zip=new ZipArchive();
    if($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){
        throw new RuntimeException('Could not create product-model ZIP fixture.');
    }
    $zip->addFromString('package.json',json_encode(['name'=>'native-product-model','version'=>'1.0.0','role'=>$role],JSON_THROW_ON_ERROR));
    $zip->addFromString('payload/'.$role.'.txt','Synthetic '.$role.' package payload.');
    $zip->close();$size=filesize($path);$digest=hash_file('sha256',$path);
    if(!is_int($size)||$size<22||!is_string($digest))throw new RuntimeException('Product-model ZIP fixture evidence is unavailable.');
    return ['sha256'=>$digest,'byte_size'=>$size];
}
function spmn_draft(string $request,string $name='Native Product Model'):array{
    return ['format'=>1,'completed_step'=>4,'name'=>$name,'description'=>'Synthetic native product model graph',
        'image_ref'=>'','visibility'=>'draft','editions'=>[['key'=>'edition-1','name'=>'Pro','description'=>'Synthetic Pro edition',
            'rules'=>['domain_mode'=>'required','max_installations'=>2,'max_activations'=>3,'license_duration_days'=>0,
                'update_months'=>12,'support_months'=>12,'staging_domains'=>1,'development_domains'=>1,'revision'=>0]]],
        'offers'=>[
            ['edition_key'=>'edition-1','billing_term'=>'once','amount_cents'=>9900,'trial_days'=>0],
            ['edition_key'=>'edition-1','billing_term'=>'month','amount_cents'=>900,'trial_days'=>0],
            ['edition_key'=>'edition-1','billing_term'=>'year','amount_cents'=>9000,'trial_days'=>0],
        ],
        'policy'=>['module_key'=>'native.model','dependencies'=>''],'release'=>['version'=>'1.0.0',
            'release_notes'=>'Synthetic native release','installation_instructions'=>'Install the synthetic package.',
            'upgrade_enabled'=>true],'request_key'=>$request,'saved_at'=>'2026-01-01 00:00:00'];
}

$baseSchema=schema_statements($testPrefix);$commerceSchema=software_commerce_schema($testPrefix);
$modelSchema=software_product_model_schema($testPrefix);$cleanupAllowed=false;
try{
    if((string)db()->query('SELECT DATABASE()')->fetchColumn()!==$testDatabase){
        throw new RuntimeException('Native test connection is not the exact disposable database.');
    }
    $targetTables=[$testPrefix.'spmn_delete_guard',$testPrefix.'software_plan_switches',$testPrefix.'software_upload_requests'];
    foreach(array_merge(array_keys($baseSchema),array_keys($commerceSchema),array_keys($modelSchema)) as $name)$targetTables[]=$testPrefix.$name;
    $placeholders=implode(',',array_fill(0,count($targetTables),'?'));
    $existing=all('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME IN ('.$placeholders.')',
        array_merge([$testDatabase],$targetTables));
    if($existing!==[])throw new RuntimeException('Unique native-test tables already exist; refusing destructive cleanup.');
    $cleanupAllowed=true;
    foreach($baseSchema as $sql)db()->exec($sql);
    foreach($commerceSchema as $sql)db()->exec($sql);
    foreach($modelSchema as $sql)db()->exec($sql);
    foreach(default_settings() as $key=>$value)save_setting($key,$value);
    foreach(['studio_schema_version'=>'2','catalog_schema_version'=>'1','license_schema_version'=>'3','license_invoice_cutover'=>'0',
        'software_commerce_version'=>'4','software_commerce_pending'=>'','software_product_model_version'=>'2','software_product_model_pending'=>''] as $key=>$value)save_setting($key,$value);
    $now=gmdate('Y-m-d H:i:s');$auth=str_repeat('a',32);
    query('INSERT INTO '.table('users').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
        ['Owner','product-model@example.invalid',password_hash('Synthetic product model owner',PASSWORD_DEFAULT),$auth,$now]);
    staff_seed_owner(1);$_SESSION=['uid'=>1,'auth_version'=>$auth,'login_at'=>time(),'last_activity'=>time()];
    require_once CWP_CODE_ROOT.'/app/support/sessions.php';
    require_once CWP_CODE_ROOT.'/app/licenses/software_onboarding.php';
    require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
    require_once CWP_CODE_ROOT.'/app/billing/software_orders.php';
    require_once CWP_CODE_ROOT.'/app/billing/ledger.php';
    require_once CWP_CODE_ROOT.'/app/licenses/software_fulfill.php';
    require_once CWP_CODE_ROOT.'/app/licenses/software_asset_access.php';

    if(!software_product_model_ready()){
        $diagnosticTables=array_map(static fn(string $name):string=>$testPrefix.$name,array_keys($modelSchema));
        $diagnosticMarks=implode(',',array_fill(0,count($diagnosticTables),'?'));
        $diagnostic=['server'=>(string)db()->getAttribute(PDO::ATTR_SERVER_VERSION),
            'tables'=>all('SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('.$diagnosticMarks.') ORDER BY TABLE_NAME',$diagnosticTables),
            'columns'=>all('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,CHARACTER_SET_NAME,COLLATION_NAME,EXTRA FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name IN ('.$diagnosticMarks.') ORDER BY TABLE_NAME,ORDINAL_POSITION',$diagnosticTables),
            'indexes'=>all('SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name IN ('.$diagnosticMarks.') ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX',$diagnosticTables)];
        fwrite(STDERR,'STORAGE_DIAGNOSTIC '.json_encode($diagnostic,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES).PHP_EOL);
    }
    spmn_ok(software_commerce_ready()&&software_product_model_ready(),
        'Exact native storage is ready without migration or schema drift');

    $rules=['domain_mode'=>'required','max_installations'=>2,'max_activations'=>3,'license_duration_days'=>0,
        'update_months'=>12,'support_months'=>12,'staging_domains'=>1,'development_domains'=>1,'revision'=>0];
    $draftKey=bin2hex(random_bytes(32));$draft=spmn_draft($draftKey);$contract=software_onboarding_wizard_contract($draft);
    $productIds=[];foreach($contract['offers'] as $variant){
        $productIds[$variant['sku']]=spmn_product($variant['catalog'],$rules);
    }
    $fullAsset=spmn_asset('SOFTWARE-PACKAGE-AAAAAAAAAAAAAAAAAAAAAAAA-FULL','1.0.0',str_repeat('b',64),2200);
    $upgradeAsset=spmn_asset('SOFTWARE-PACKAGE-AAAAAAAAAAAAAAAAAAAAAAAA-UPGRADE','1.0.0',str_repeat('c',64),1100);
    $assets=['full'=>['id'=>$fullAsset,'version'=>'1.0.0','sha256'=>str_repeat('b',64),'byte_size'=>2200],
        'upgrade'=>['id'=>$upgradeAsset,'version'=>'1.0.0','sha256'=>str_repeat('c',64),'byte_size'=>1100]];
    $saved=software_product_draft_save($draftKey,0,$draft);
    $draftRow=one('SELECT document FROM '.table('software_product_drafts').' WHERE request_key=?',[$draftKey]);
    $completion=['draft_key'=>$draftKey,'expected_revision'=>$saved['revision'],'document_hash'=>hash('sha256',(string)$draftRow['document'])];

    $before=(int)query('SELECT COUNT(*) FROM '.table('software_product_groups'))->fetchColumn();$tampered=$completion;
    $tampered['document_hash']=str_repeat('0',64);
    spmn_refuse(fn()=>spmn_transaction(fn()=>software_product_model_create_in_transaction($contract,$productIds,$assets,1,$tampered)),
        'Tampered draft proof cannot begin graph creation','no longer matches');
    spmn_ok((int)query('SELECT COUNT(*) FROM '.table('software_product_groups'))->fetchColumn()===$before,
        'Refused graph creation leaves no partial group rows');

    $swapped=['full'=>$assets['upgrade'],'upgrade'=>$assets['full']];
    spmn_refuse(fn()=>spmn_transaction(fn()=>software_product_model_create_in_transaction($contract,$productIds,$swapped,1,$completion)),
        'Swapped full and upgrade identities cannot create a product graph','role identity');
    spmn_ok((int)query('SELECT COUNT(*) FROM '.table('software_product_groups'))->fetchColumn()===$before,
        'Refused package-role swap leaves no partial group rows');

    $created=spmn_transaction(fn()=>software_product_model_create_in_transaction($contract,$productIds,$assets,1,$completion));
    // A shared package is stored under its package SKU, never the individual offer SKU.
    foreach($contract['offers'] as $boundOffer){
        $boundId=$productIds[$boundOffer['sku']];$boundInput=$boundOffer['catalog'];
        $readBound=static fn()=>[
            one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[$boundId]),
            one('SELECT * FROM '.table('software_product_offers').' WHERE product_id=?',[$boundId]),
            all('SELECT * FROM '.table('catalog_revisions').' WHERE product_id=? ORDER BY revision',[$boundId]),
            one('SELECT * FROM '.table('software_product_policies').' WHERE product_id=?',[$boundId]),
        ];
        $boundBefore=$readBound();$term=$boundInput['term'];
        foreach(['sku'=>'SOFTWARE-OTHER-DRAFT','term'=>$term==='year'?'month':'year'] as $field=>$replacement){
            spmn_refuse(fn()=>catalog_save($boundId,1,array_replace($boundInput,[$field=>$replacement])),
                'Mapped draft '.$term.' preserves '.$field.' before any purchases','immutable');
        }
        spmn_ok($boundBefore===$readBound(),'Rejected '.$term.' identity edits preserve catalog, revisions, policy and edition binding');
    }
    spmn_ok($created['group_key']==='NATIVE-PRODUCT-MODEL'&&count($created['editions'])===1
        &&count($created['editions'][0]['offers'])===3&&count($created['packages'])===2&&count($created['releases'])===1,
        'One locked transaction creates the exact group, edition, three-term offers, packages and release graph');
    spmn_ok(array_column($created['editions'][0]['offers'],'billing_term')===['once','month','year']
        &&$created['editions'][0]['rules']['max_activations']===3
        &&$created['editions'][0]['rules']['staging_domains']===1,
        'Loaded graph retains exact generic cadence and normalized licensing dimensions');
    $groupId=(int)$created['id'];$releaseId=(int)$created['releases'][0]['id'];
    $replayed=spmn_transaction(fn()=>software_product_model_create_in_transaction($contract,$productIds,$assets,1,$completion));
    spmn_ok((int)$replayed['id']===$groupId&&(int)query('SELECT COUNT(*) FROM '.table('software_product_groups'))->fetchColumn()===1
        &&(int)query('SELECT COUNT(*) FROM '.table('software_product_offers'))->fetchColumn()===3,
        'Completed draft replay returns its retained graph without duplicate rows');
    $receipt=software_product_draft_load($draftKey)['result'];
    spmn_ok($receipt['group_id']===$groupId&&$receipt['release_id']===$releaseId
        &&array_keys($receipt)===['format','group_id','product_ids','asset_ids','release_id','completed_at']
        &&!str_contains(json_encode($receipt,JSON_THROW_ON_ERROR),'key'),
        'Completion receipt is bounded, nonsecret and exact');

    foreach($productIds as $sku=>$productId){
        $resolved=software_product_model_for_product($productId);
        spmn_ok($resolved!==null&&$resolved['group']['group_key']==='NATIVE-PRODUCT-MODEL'
            &&$resolved['edition']['edition_key']==='EDITION-1'&&$resolved['offer']['sku']===$sku,
            'Exact product identity resolves its normalized offer '.$sku);
    }
    $modelOffer=one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[reset($productIds)]);
    save_setting('software_product_model_pending','synthetic interrupted model');
    try{spmn_ok(!software_order_offer($modelOffer),
        'Interrupted normalized model preparation cannot fall open to legacy checkout semantics');}
    finally{save_setting('software_product_model_pending','');}
    save_setting('software_product_model_version','');
    try{spmn_ok(!software_order_offer($modelOffer),
        'Retained normalized tables with missing settings cannot fall open to legacy checkout semantics');}
    finally{save_setting('software_product_model_version','2');}
    db()->beginTransaction();
    try{
        query('DELETE FROM '.table('software_edition_rules').' WHERE edition_id=?',[(int)$created['editions'][0]['id']]);
        spmn_ok(!software_order_offer($modelOffer),
            'Normalized offer with missing edition rules cannot fall open to legacy checkout semantics');
    }finally{db()->rollBack();}
    $privateRoot=(string)$testConfig['storage'];$fullName='native-full-'.bin2hex(random_bytes(4)).'.zip';
    $upgradeName='native-upgrade-'.bin2hex(random_bytes(4)).'.zip';
    $fullEvidence=spmn_zip($privateRoot.DIRECTORY_SEPARATOR.$fullName,'full');
    $upgradeEvidence=spmn_zip($privateRoot.DIRECTORY_SEPARATOR.$upgradeName,'upgrade');
    query('UPDATE '.table('software_assets').' SET file_path=?,sha256=?,byte_size=? WHERE id=?',
        [$fullName,$fullEvidence['sha256'],$fullEvidence['byte_size'],$fullAsset]);
    query('UPDATE '.table('software_assets').' SET file_path=?,sha256=?,byte_size=? WHERE id=?',
        [$upgradeName,$upgradeEvidence['sha256'],$upgradeEvidence['byte_size'],$upgradeAsset]);
    spmn_ok(software_product_model_release_visibility($releaseId,true,'Synthetic product model owner'),
        'Reviewed publication revalidates retained package bytes and publishes every package role atomically');
    $visible=software_product_model_group_record($groupId);
    spmn_ok($visible['status']==='active'&&$visible['visibility']==='public'
        &&$visible['releases'][0]['status']==='published'
        &&count(array_filter($visible['packages'],static fn(array $package):bool=>$package['is_published']))===2,
        'Published release has one consistent active group and two customer-visible packages');

    query('INSERT INTO '.table('studio_clients').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
        ['Normalized Customer','normalized-customer@example.invalid',password_hash('Synthetic customer',PASSWORD_DEFAULT),str_repeat('c',32),$now]);
    $clientId=(int)db()->lastInsertId();$yearSku='';
    $yearProductId=0;foreach($productIds as $sku=>$productId)if(str_ends_with($sku,'-YEAR')){$yearSku=$sku;$yearProductId=$productId;break;}
    if($yearSku==='')throw new RuntimeException('Annual normalized offer fixture is missing.');
    save_setting('invoice_ledger_schema_version','1');
    query("UPDATE ".table('catalog_products')." SET status='published' WHERE id IN (".implode(',',array_fill(0,count($productIds),'?')).')',array_values($productIds));
    $_SESSION['client_id']=$clientId;$_SESSION['client_auth']=str_repeat('c',32);
    $_SESSION['client_login']=time();$_SESSION['client_last']=time();
    $client=one('SELECT * FROM '.table('studio_clients').' WHERE id=?',[$clientId]);
    require_once CWP_CODE_ROOT.'/app/billing/software_charge_guard.php';
    $fullPath=$privateRoot.DIRECTORY_SEPARATOR.$fullName;
    $original=file_get_contents($fullPath);
    $changed=$original;$changed[0]='X';
    require_once CWP_CODE_ROOT.'/app/licenses/software_plan_switch_owner.php';
    software_plan_switch_prepare();
    query('UPDATE '.table('catalog_products').' SET terms=? WHERE id=?',['Annual edition terms',$yearProductId]);
    $onceSku=one('SELECT sku FROM '.table('catalog_products')." WHERE term='once' AND id IN (".implode(',',array_map('intval',array_values($productIds))).')')['sku'];
    $source=spmn_transaction(fn()=>software_grant_create($clientId,$onceSku,SoftwareLicensePolicy::STANDARD,
        'Normalized Customer','perpetual-source.example.com',null,1));
    $sourceId=(int)$source['id'];
    $terms=['effective_at'=>gmdate('Y-m-d\TH:i:s\Z',time()+86400),'overlap_until'=>null,
        'proration'=>'none','proration_charge_cents'=>0,'credit_cents'=>0,'retain_source_access'=>true];
    $switchId='installer-switch-001';
    $preview=software_plan_switch_owner_process($switchId,$clientId,$sourceId,$yearProductId,1,1,$terms,true,true,null);
    $review=$preview['snapshot'];
    spmn_ok($review['delivery']['installer']['sha256']===$fullEvidence['sha256']
        &&str_contains(software_plan_switch_delivery_summary($review['delivery']),'1.0.0')
        &&!str_contains(json_encode($review,JSON_THROW_ON_ERROR),$fullName),
        'Owner switch review pins the annual installer and edition without disclosing private storage');
    $share=fn()=>software_plan_switch_owner_process($switchId,$clientId,$sourceId,$yearProductId,1,1,$review['policy'],true,false,$review);
    $editionId=(int)$created['editions'][0]['id'];
    $limits=fn(int $n)=>query('UPDATE '.table('software_edition_rules').' SET max_activations=? WHERE edition_id=?',[$n,$editionId]);
    try{
        $limits(4);
        spmn_refuse($share,'Changed activation limit prevents sharing stale terms','Review the current catalog terms');
    }finally{$limits(3);}
    foreach(['max_installations'=>1,'update_months'=>6,'domain_mode'=>'optional'] as $field=>$value){
        $originalValue=$review['delivery']['edition'][$field];
        try{
            query('UPDATE '.table('software_edition_rules').' SET '.$field.'=? WHERE edition_id=?',[$value,$editionId]);
            spmn_ok(!software_order_offer($modelOffer),'Unfulfillable edition hidden from checkout for '.$field);
            spmn_refuse($share,'Unfulfillable switch terms refused for '.$field,'Review the edition');
        }finally{query('UPDATE '.table('software_edition_rules').' SET '.$field.'=? WHERE edition_id=?',[$originalValue,$editionId]);}
    }
    $originalSite='perpetual-source.example.com';
    $setSite=fn(string $site)=>query('UPDATE '.table('license_domains').' SET domain=? WHERE license_id=?',[$site,$sourceId]);
    spmn_ok($review['delivery']['sites']===[$originalSite]&&str_contains(software_plan_switch_delivery_summary($review['delivery']),$originalSite),
        'Owner and customer see the exact site covered by consent');
    try{
        $setSite('replacement.example.com');
        spmn_refuse($share,'Changed registration blocks sharing the old review','Review the current catalog terms');
    }finally{$setSite($originalSite);}
    $switch=$share()['quote'];
    $accept=fn()=>software_plan_switch_client_decide($switchId,1,$switch->quoteHash(),'accept',true);
    $counts=fn()=>array_map(static fn(string $name)=>(int)one('SELECT COUNT(*) AS n FROM '.table($name))['n'],
        ['studio_invoices','software_orders','software_charges','software_subscriptions']);
    $beforeSwitch=$counts();
    try{
        $setSite('replacement.example.com');
        spmn_ok(software_plan_switch_portal_offer($switch,false)===null,'Domain replacement hides stale consent');
        spmn_refuse($accept,'Changed site cannot inherit plan consent','terms or eligibility changed');
    }finally{$setSite($originalSite);}
    try{
        query('UPDATE '.table('license_domains').' SET is_active=0 WHERE license_id=?',[$sourceId]);
        spmn_refuse($accept,'No active site cannot authorize a domain-required switch','terms or eligibility changed');
    }finally{query('UPDATE '.table('license_domains').' SET is_active=1 WHERE license_id=?',[$sourceId]);}
    try{
        file_put_contents($fullPath,$changed);
        spmn_refuse($accept,'Changed installer bytes block plan acceptance','terms or eligibility changed');
        query('UPDATE '.table('software_assets').' SET sha256=? WHERE id=?',[hash('sha256',$changed),$fullAsset]);
        spmn_ok(software_plan_switch_portal_offer($switch,false)===null,'Replacement package hides stale plan switch consent');
        spmn_refuse($accept,'Replacement package cannot inherit customer consent','terms or eligibility changed');
    }finally{
        file_put_contents($fullPath,$original);
        query('UPDATE '.table('software_assets').' SET sha256=? WHERE id=?',[$fullEvidence['sha256'],$fullAsset]);
    }
    spmn_ok($accept()===2,'Original package and terms restore the exact customer decision');
    $payment=fn()=>software_plan_switch_owner_payment_review($switchId,$clientId,2,$switch->quoteHash(),1);
    $admission=$payment();
    try{
        $setSite('replacement.example.com');
        spmn_refuse(fn()=>software_plan_switch_owner_payment_reserve($switchId,$clientId,2,$switch->quoteHash(),1,$admission['review_hash']),
            'Changed site invalidates a reviewed payment reservation','accepted terms');
    }finally{$setSite($originalSite);}
    try{
        file_put_contents($fullPath,$changed);
        spmn_refuse(fn()=>software_plan_switch_owner_payment_reserve($switchId,$clientId,2,$switch->quoteHash(),1,$admission['review_hash']),
            'Installer corruption after accepted review blocks reservation','accepted terms');
    }finally{file_put_contents($fullPath,$original);}
    try{
        $limits(4);
        spmn_refuse($payment,'Changed edition after acceptance prevents internal payment review','accepted terms');
    }finally{$limits(3);}
    $retained=spmn_transaction(fn()=>software_plan_switch_source_binding($clientId,$sourceId));
    spmn_ok($beforeSwitch===$counts()&&$retained===$review['source']&&$retained['source']['perpetual']&&$payment()===$admission,
        'Plan decision and failed review preserve perpetual access and all billing counts');
    $place=fn()=>software_order_place($client,$yearProductId,1,1,'blocked.example.com',hash('sha256','unavailable installer'),true,1);
    $before=$counts();
    try{
        unlink($fullPath);
        spmn_ok(!software_order_offer($modelOffer),'Missing full installer hides the offer despite an available upgrade ZIP');
        spmn_refuse($place,'Missing full installer blocks new annual orders','published software product');
        file_put_contents($fullPath,$changed);
        spmn_refuse($place,'Same-length installer corruption blocks order creation','installer is unavailable');
    }finally{file_put_contents($fullPath,$original);}
    spmn_ok($before===$counts(),'Refused orders leave invoice and payment tables untouched');
    $monthId=(int)one('SELECT id FROM '.table('catalog_products')." WHERE term='month' AND id IN (".implode(',',array_map('intval',array_values($productIds))).')')['id'];
    $feeError='Recurring software offers must have no one-time setup fee.';
    $beforeFee=$counts();
    foreach(['month'=>$monthId,'year'=>$yearProductId] as $period=>$feeId){
        $saved=one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[$feeId]);
        $fields=array_replace($saved,['amount'=>'10.00','summary'=>'Test software','terms'=>'Test terms','setup'=>'1.25','cost'=>'']);
        spmn_refuse(fn()=>catalog_save($feeId,1,$fields),$period.' publication rejects setup fees',$feeError);
        spmn_ok(catalog_product_input(array_replace($fields,['status'=>'draft']))['setup_cents']===125
            &&catalog_product_input(array_replace($fields,['status'=>'retired']))['setup_cents']===125
            &&catalog_product_input(array_replace($fields,['setup'=>'0.00']))['setup_cents']===0,
            $period.' private review retains the fee and zero is publishable');
        spmn_refuse(fn()=>catalog_product_input(array_replace($fields,['family'=>'addon','sku'=>'APP-LEGACY'])),
            $period.' legacy software identity cannot bypass fee review',$feeError);
        spmn_ok(catalog_product_input(array_replace($fields,['family'=>'maintenance','sku'=>'CARE-TEST']))['setup_cents']===125,
            $period.' unrelated care plans retain their setup fees');
        query('UPDATE '.table('catalog_products').' SET setup_cents=125 WHERE id=?',[$feeId]);
        try{
            $legacy=one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[$feeId]);
            spmn_ok(!software_order_offer($legacy)&&!in_array($saved['sku'],array_column(catalog_public(),'sku'),true),
                $period.' incompatible historical offer is absent from new sales');
            spmn_refuse(fn()=>catalog_quote($feeId,1,1),$period.' fee blocks new quote',$feeError);
            spmn_refuse(fn()=>software_order_place($client,$feeId,1,1,'fee.example.com',hash('sha256','fee-'.$period),true,1),
                $period.' stale form cannot create an invoice',$feeError);
        }finally{query('UPDATE '.table('catalog_products').' SET setup_cents=? WHERE id=?',[$saved['setup_cents'],$feeId]);}
        spmn_ok(one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[$feeId])===$saved
            &&software_order_offer($saved)&&$counts()===$beforeFee,$period.' corrected offer is eligible with history intact');
    }
    $month=fn(string $domain,string $nonce)=>software_order_place($client,$monthId,1,1,$domain,hash('sha256',$nonce),true,1);
    $earlierInvoice=$month('www.paid.example.com','earlier monthly offer');
    $earlierOrder=one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=?',[$earlierInvoice]);
    $paidInvoice=software_order_place($client,$yearProductId,1,1,'paid.example.com',hash('sha256','native annual normalized paid order'),true,1);
    $paidInvoiceRow=ledger_invoice($paidInvoice);
    $pending=one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=?',[$paidInvoice]);
    $pin=json_decode($pending['snapshot'],true,24,JSON_THROW_ON_ERROR)['software_package'];
    spmn_ok($pin['asset_id']===(int)$fullAsset&&$pin['release_id']===(int)$releaseId
        &&$pin['sha256']===$fullEvidence['sha256']&&!str_contains($pending['snapshot'],$fullName),
        'Order pins the approved full installer without retaining its private path');
    $verify=static function(array $order):array{
        db()->beginTransaction();
        try{return software_payment_obligation($order,software_order_policy_snapshot($order));}
        finally{db()->rollBack();}
    };
    $onceId=(int)one('SELECT id FROM '.table('catalog_products')." WHERE term='once' AND id IN (".implode(',',array_map('intval',array_values($productIds))).')')['id'];
    query('UPDATE '.table('catalog_products').' SET setup_cents=125 WHERE id=?',[$onceId]);
    try{
        $feeQuote=catalog_quote($onceId,1,3);
        spmn_ok(software_order_offer($feeQuote)&&$feeQuote['total_cents']===(int)$feeQuote['amount_cents']*3+125,
            'One-time software adds the setup fee once per order');
        query('UPDATE '.table('catalog_products').' SET setup_cents=125 WHERE id=?',[$monthId]);
        try{
            spmn_ok($month('www.paid.example.com','earlier monthly offer')===$earlierInvoice,
                'An incompatible current fee does not erase a previously issued order');
        }finally{query('UPDATE '.table('catalog_products').' SET setup_cents=0 WHERE id=?',[$monthId]);}
    }finally{query('UPDATE '.table('catalog_products').' SET setup_cents=0 WHERE id=?',[$onceId]);}
    $onceInvoice=software_order_place($client,$onceId,1,1,'perpetual.example.com',hash('sha256','perpetual'),false,1);
    $before=$counts();
    try{
        file_put_contents($fullPath,$changed);
        spmn_refuse(fn()=>$verify($pending),'Annual reservation rejects changed bytes before enrollment','installer is unavailable');
        spmn_refuse(fn()=>software_charge_prepare($onceInvoice,$clientId,hash('sha256','blocked charge')),
            'Perpetual checkout refuses corrupt bytes before creating a charge','installer is unavailable');
        query('UPDATE '.table('software_assets').' SET sha256=? WHERE id=?',[hash('sha256',$changed),$fullAsset]);
        spmn_refuse(fn()=>$verify($pending),'Replacement with matching new digest cannot reuse an old invoice','installer changed');
    }finally{
        file_put_contents($fullPath,$original);
        query('UPDATE '.table('software_assets').' SET sha256=? WHERE id=?',[$fullEvidence['sha256'],$fullAsset]);
    }
    try{
        query('UPDATE '.table('software_assets').' SET is_published=0 WHERE id=?',[$fullAsset]);
        spmn_refuse(fn()=>$verify($pending),'Withdrawn full package stops an unpaid order','installer is unavailable');
        spmn_refuse($place,'Withdrawn full package stops new orders','published software product');
    }finally{query('UPDATE '.table('software_assets').' SET is_published=1 WHERE id=?',[$fullAsset]);}
    $unpinned=$pending;$oldQuote=json_decode($pending['snapshot'],true,24,JSON_THROW_ON_ERROR);
    unset($oldQuote['software_package']);$unpinned['snapshot']=json_encode($oldQuote,JSON_THROW_ON_ERROR);
    spmn_refuse(fn()=>$verify($unpinned),'Pre-pin normalized orders require review before initial payment','installer changed');
    spmn_ok($before===$counts()&&(int)$verify($pending)['id']===$paidInvoice,
        'No failed reservation leaves a payment attempt and restored original installer passes');

    db()->beginTransaction();
    try{
        ledger_insert($paidInvoiceRow,0,'gateway',(int)$paidInvoiceRow['amount_cents'],'authorize_net',
            'Synthetic verified annual normalized payment',gmdate('Y-m-d'));
        query('UPDATE '.table('studio_invoices').' SET status=?,paid_at=? WHERE id=?',['paid',gmdate('Y-m-d H:i:s'),$paidInvoice]);
        db()->commit();
    }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
    $paidGrant=software_fulfill_paid_order($paidInvoice);$paidReplay=software_fulfill_paid_order($paidInvoice);
    $paidEntitlement=one('SELECT * FROM '.table('software_entitlements').' WHERE license_id=?',[(int)$paidGrant['id']]);
    $paidRules=json_decode((string)$paidEntitlement['edition_rules'],true,24,JSON_THROW_ON_ERROR);
    $paidSubscription=one('SELECT * FROM '.table('software_subscriptions').' WHERE invoice_id=?',[$paidInvoice]);
    $beforeOverlap=$counts();
    try{
        $setSite('paid.example.com');
        spmn_refuse(fn()=>software_plan_switch_owner_process('competing-quote-001',$clientId,$sourceId,$yearProductId,1,1,$terms,true,true,null),
            'A perpetual source cannot open another subscription on a billed site','existing subscription');
    }finally{$setSite($originalSite);}
    $lifecycle=static function(string $state,?string $closed=null)use($paidInvoice):void{
        query('UPDATE '.table('software_subscriptions').' SET status=?,billing_closed_at=? WHERE invoice_id=?',
            [$state,$closed,$paidInvoice]);
    };
    try{
        foreach(['active','creating','pending_first_payment','payment_failed','billing_suspended','cancelling','review','cancelled'] as $state){
            $lifecycle($state);
            spmn_refuse(fn()=>$month('WWW.PAID.EXAMPLE.COM','overlap '.$state),'Same-site annual to monthly overlap refused for '.$state,'existing subscription');
            spmn_refuse(fn()=>$verify($earlierOrder),'Earlier alternate invoice cannot bypass '.$state.' billing','existing subscription');
        }
        $lifecycle('active');
        spmn_refuse(fn()=>software_order_place($client,$yearProductId,1,1,'paid.example.com',hash('sha256','new key same plan'),true,1),
            'Fresh request key cannot duplicate annual billing','existing subscription');
        spmn_refuse(fn()=>software_payment_review_details($earlierOrder,software_order_policy_snapshot($earlierOrder),
            ledger_invoice($earlierInvoice)+['active'=>1,'client_id'=>$clientId]),
            'Unlocked portal preflight detects an alternate billing schedule','existing subscription');
        $lifecycle('active',gmdate('Y-m-d H:i:s'));
        spmn_refuse(fn()=>$verify($earlierOrder),'Closure date alone cannot authorize a second billing schedule','existing subscription');
        $lifecycle('active');
        spmn_ok(software_order_place($client,$yearProductId,1,1,'paid.example.com',hash('sha256','native annual normalized paid order'),true,1)===$paidInvoice,
            'Exact original order replay returns its invoice without starting a new subscription');
        license_register_domain((int)$paidGrant['id'],'alternate.example.com',1);
        spmn_refuse(fn()=>$month('alternate.example.com','second active domain'),'Active secondary domain cannot start parallel billing','existing subscription');
        license_deactivate_domain((int)$paidGrant['id'],'alternate.example.com',1);
        spmn_ok($beforeOverlap===$counts(),'All overlapping reservations leave the prior invoices and billing records intact');
        $lifecycle('cancelled',gmdate('Y-m-d H:i:s'));
        spmn_refuse(fn()=>$verify($earlierOrder),'Unbound cancellation cannot authorize a second schedule','existing subscription');
        query('UPDATE '.table('software_subscriptions').' SET gateway_subscription_id=?,gateway_account_sha256=? WHERE invoice_id=?',
            ['85710123',hash('sha256','synthetic merchant'),$paidInvoice]);
        $lifecycle('cancelled',gmdate('Y-m-d H:i:s',time()+86400));
        spmn_refuse(fn()=>$verify($earlierOrder),'Future closure cannot authorize fresh enrollment','existing subscription');
        $lifecycle('cancelled',gmdate('Y-m-d H:i:s'));
        spmn_ok((int)$verify($earlierOrder)['id']===$earlierInvoice,'Recorded billing closure permits independent fresh enrollment review');
    }finally{
        $lifecycle($paidSubscription['status'],$paidSubscription['billing_closed_at']);
        query('UPDATE '.table('software_subscriptions').' SET gateway_subscription_id=?,gateway_account_sha256=? WHERE invoice_id=?',
            [$paidSubscription['gateway_subscription_id'],$paidSubscription['gateway_account_sha256'],$paidInvoice]);
    }
    $priorInvoice=$month($originalSite,'before switch reservation');
    $priorOrder=one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=?',[$priorInvoice]);
    $beforeHold=$counts();
    $reserve=software_plan_switch_owner_payment_reserve($switchId,$clientId,2,$switch->quoteHash(),1,$admission['review_hash']);
    $claim=fn()=>software_plan_switch_owner_payment_claim($switchId,$clientId,3,$switch->quoteHash(),1,
        $admission['review_hash'],$reserve['reservation']['attempt_id']);
    spmn_ok($reserve['revision']===3&&$beforeHold===$counts(),'Switch reservation does not start billing');
    spmn_refuse(fn()=>$verify($priorOrder),'Older invoice cannot enroll against a reserved switch','pending plan change');
    spmn_refuse(fn()=>$month('WWW.PERPETUAL-SOURCE.EXAMPLE.COM','alias while reserved'),'Alias cannot start competing billing','pending plan change');
    $reservedRow=one('SELECT * FROM '.table('software_plan_switches').' WHERE switch_id=?',[$switchId]);
    $storageReview='Review plan switch storage before enrolling.';
    try{
        save_setting('software_plan_switch_version','');
        spmn_refuse(fn()=>$verify($priorOrder),'Missing switch marker blocks existing invoice enrollment',$storageReview);
        spmn_refuse(fn()=>$month($originalSite,'restore while reserved'),'Missing switch marker blocks a second order',$storageReview);
        save_setting('software_plan_switch_version','1');
        setting('software_plan_switch_version');
        query('DELETE FROM '.table('settings').' WHERE name=?',['software_plan_switch_version']);
        spmn_refuse(fn()=>$verify($priorOrder),'Stale settings cannot hide missing switch markers',$storageReview);
    }finally{save_setting('software_plan_switch_version','1');}
    spmn_refuse(fn()=>$verify($priorOrder),'Restored marker still respects the reservation','pending plan change');
    spmn_ok($beforeHold===$counts()&&$reservedRow===one('SELECT * FROM '.table('software_plan_switches').' WHERE switch_id=?',[$switchId]),
        'Incomplete restore preserves reservation and billing records');
    $otherSource=spmn_transaction(fn()=>software_grant_create($clientId,$onceSku,SoftwareLicensePolicy::STANDARD,
        'Normalized Customer',$originalSite,null,1));
    spmn_refuse(fn()=>software_plan_switch_owner_process('other-source-001',$clientId,(int)$otherSource['id'],$yearProductId,1,1,$terms,true,true,null),
        'Another license cannot reserve a competing switch on the same site','pending plan change');
    try{
        $setSite('moved.example.com');
        spmn_refuse(fn()=>$verify($priorOrder),'A site move cannot erase the original reservation','pending plan change');
        spmn_refuse($claim,'Site move blocks claim of the original reservation','accepted terms');
    }finally{$setSite($originalSite);}
    $claimed=$claim();
    spmn_ok($claimed['revision']===4&&$beforeHold===$counts(),'Exact reservation can be claimed after restoration without a charge');
    spmn_refuse(fn()=>$verify($priorOrder),'Claimed reservation still blocks competing enrollment','pending plan change');
    $otherInvoice=$month('separate.example.com','independent monthly site');
    $otherOrder=one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=?',[$otherInvoice]);
    spmn_ok((int)$verify($otherOrder)['id']===$otherInvoice,'Another site remains eligible for a monthly plan');
    require_once CWP_CODE_ROOT.'/portal/views/software.php';
    require_once CWP_CODE_ROOT.'/app/billing/authorize_net_contract.php';
    $cancelMerchant=['mode'=>'sandbox','login'=>'synthetic_overlap'];
    $cancelRow=['gateway_subscription_id'=>'85710123','gateway_account_sha256'=>software_subscription_account($cancelMerchant)];
    spmn_ok(software_portal_can_cancel($cancelRow,$cancelMerchant),'Matching merchant and reference allow cancellation review');
    foreach([null,'','abc',"123\n",str_repeat('1',26)] as $i=>$reference){
        spmn_ok(!software_portal_can_cancel(['gateway_subscription_id'=>$reference]+$cancelRow,$cancelMerchant),
            'Unusable cancellation reference requires billing assistance '.$i);
    }
    spmn_ok(!software_portal_can_cancel($cancelRow,null)
        &&!software_portal_can_cancel($cancelRow,['mode'=>'production']+$cancelMerchant)
        &&!software_portal_can_cancel($cancelRow,['login'=>'another']+$cancelMerchant)
        &&!software_portal_can_cancel(['gateway_account_sha256'=>null]+$cancelRow,$cancelMerchant),
        'Unconfigured, mismatched and unbound merchants require billing assistance');
    foreach(['payment_failed','billing_suspended','cancelled','review','cancelling'] as $billingState){
        $blocked=software_subscription_access_suspended(['status'=>$billingState,'billing_access_hold'=>
            in_array($billingState,['payment_failed','billing_suspended'],true)?0:1]);
        $label=software_portal_subscription_label($billingState,null,$blocked,true);
        spmn_ok(str_contains($label,'Payment hold blocks access.')&&!str_contains($label,'access remains')
            &&!str_contains($label,'Cancelled on '),'Portal respects payment hold during '.$billingState);
    }
    // A standalone product can coexist with normalized products on this same installation.
    $standaloneId=spmn_product(spmn_catalog('SOFTWARE-STANDALONE-YEAR','year','6.00'),$rules,'standalone.year');
    query('UPDATE '.table('catalog_products').' SET status=?,title=?,terms=? WHERE id=?',['published','Independent annual license','Standalone renewal terms',$standaloneId]);
    $standalone=fn(string $domain,string $nonce)=>software_order_place($client,$standaloneId,1,1,$domain,hash('sha256',$nonce),true,1);
    $first=$standalone('standalone.example.com','standalone submitted');
    $second=$standalone('WWW.STANDALONE.EXAMPLE.COM','standalone earlier');
    $free=$standalone('standalone-free.example.com','standalone separate domain');
    $otherProduct=$month('standalone.example.com','independent edition on standalone domain');
    $readOrder=static fn(int $id)=>one('SELECT * FROM '.table('software_orders').' WHERE invoice_id=?',[$id]);
    $standaloneSwitch=static function(string $id,int $license)use($clientId,$standaloneId,$terms):array{
        $args=[$id,$clientId,$license,$standaloneId,1,1];
        $preview=software_plan_switch_owner_process(...[...$args,$terms,true,true,null])['snapshot'];
        $quote=software_plan_switch_owner_process(...[...$args,$preview['policy'],true,false,$preview])['quote'];
        spmn_ok(isset($quote->policy['recurring_sites'])&&count($quote->policy['recurring_sites'])===1
            &&str_contains(software_plan_switch_delivery_summary($preview['delivery']),$preview['delivery']['sites'][0]),
            'Standalone switch binds the displayed site '.$id);
        software_plan_switch_client_decide($id,1,$quote->quoteHash(),'accept',true);
        return [$quote,software_plan_switch_owner_payment_review($id,$clientId,2,$quote->quoteHash(),1)];
    };
    $racingGrant=spmn_transaction(fn()=>software_grant_create($clientId,$onceSku,SoftwareLicensePolicy::STANDARD,
        'Normalized Customer','standalone.example.com',null,1));
    [$race,$beforeRace]=$standaloneSwitch('standalone-race-001',(int)$racingGrant['id']);
    $older=$readOrder($second);
    $independent=$readOrder($otherProduct);
    spmn_ok((int)$verify($older)['id']===$second,'Standalone annual invoice is payable before a schedule exists');
    query('INSERT INTO '.table('software_subscriptions').' (invoice_id,client_id,interval_months,amount_cents,status,consented_at,created_at,gateway_account_sha256) VALUES (?,?,?,?,?,?,?,?)',
        [$first,$clientId,12,(int)ledger_invoice($first)['amount_cents'],'review',$now,$now,hash('sha256','standalone fixture')]);
    $noOverlap=$counts();
    spmn_refuse(fn()=>software_plan_switch_owner_payment_reserve('standalone-race-001',$clientId,2,
        $race->quoteHash(),1,$beforeRace['review_hash']),'Standalone schedule arriving after consent blocks reservation','accepted terms');
    foreach(['creating','pending_first_payment','active','payment_failed','billing_suspended','cancelling','cancelled','review'] as $state){
        query('UPDATE '.table('software_subscriptions').' SET status=? WHERE invoice_id=?',[$state,$first]);
        spmn_refuse(fn()=>$standalone('www.standalone.example.com','new annual '.$state),
            'Standalone annual order blocks unresolved '.$state,'existing subscription');
        spmn_refuse(fn()=>$verify($older),'Standalone annual enrollment blocks unresolved '.$state,'existing subscription');
    }
    spmn_ok((int)$verify($readOrder($free))['id']===$free&&(int)$verify($independent)['id']===$otherProduct
        &&$standalone('standalone.example.com','standalone submitted')===$first&&$counts()===$noOverlap,
        'Standalone overlap preserves exact retries, unrelated products and separate domains without a second invoice');

    [$heldStandalone,$inspected]=$standaloneSwitch('standalone-held-001',(int)$otherSource['id']);
    $reserveStandalone=static fn()=>software_plan_switch_owner_payment_reserve('standalone-held-001',$clientId,2,
        $heldStandalone->quoteHash(),1,$inspected['review_hash']);
    $changeRegistration=static fn(string $site,int $active)=>query(
        'UPDATE '.table('license_domains').' SET domain=?,is_active=? WHERE license_id=?',[$site,$active,(int)$otherSource['id']]);
    try{
        $changeRegistration('changed-standalone.example.com',1);
        spmn_refuse($reserveStandalone,'Changed site invalidates standalone consent','accepted terms');
        $changeRegistration($originalSite,0);
        spmn_refuse($reserveStandalone,'Removed site invalidates standalone consent','accepted terms');
    }finally{$changeRegistration($originalSite,1);}
    $standaloneHold=$reserveStandalone();
    spmn_refuse(fn()=>$standalone($originalSite,'standalone after switch'),
        'Held standalone plan change blocks overlapping checkout','pending plan change');
    spmn_refuse(fn()=>software_plan_switch_owner_process('standalone-competing-001',$clientId,$sourceId,
        $standaloneId,1,1,$terms,true,true,null),'Another license cannot switch to the same standalone schedule','pending plan change');
    spmn_ok((int)$verify($readOrder($free))['id']===$free&&$counts()===$noOverlap,
        'Standalone plan change does not block another registered site or alter invoices');
    $standaloneClaim=software_plan_switch_owner_payment_claim('standalone-held-001',$clientId,3,$heldStandalone->quoteHash(),1,
        $inspected['review_hash'],$standaloneHold['reservation']['attempt_id']);
    spmn_ok($standaloneClaim['revision']===4&&$counts()===$noOverlap,'Standalone claim recognizes its own reservation without billing');

    // A manual paid-through grant has no gateway schedule. A first settled
    // purchase on that exact SKU and site must retain its unused calendar time.
    $conversionDates=[];$conversionInvoices=[];
    $leap=(int)gmdate('Y')+1;
    while(!checkdate(2,29,$leap))$leap++;
    $monthSku=one('SELECT sku FROM '.table('catalog_products').' WHERE id=?',[$monthId])['sku'];
    foreach([[$monthId,$monthSku,1,$leap.'-01-31',$leap.'-02-29'],
             [$yearProductId,$yearSku,12,$leap.'-02-29',($leap+1).'-02-28']] as [$productId,$sku,$months,$until,$expected]){
        $site='manual-'.$months.'.example.com';
        $until.=' 18:40:22';$expected.=' 18:40:22';
        $conversionDates[]=$expected;
        $subscriptions=static fn()=>(int)query('SELECT COUNT(*) FROM '.table('software_subscriptions'))->fetchColumn();
        $initial=$subscriptions();
        $manual=spmn_transaction(fn()=>software_grant_create($clientId,$sku,SoftwareLicensePolicy::TEMPORARY,
            'Normalized Customer',$site,$until,1));
        $fetch=static fn()=>one('SELECT l.license_key,e.* FROM '.table('software_entitlements').' e JOIN '.
            table('website_licenses').' l ON l.id=e.license_id WHERE e.license_id=?',[$manual['id']]);
        $prior=$fetch();
        spmn_ok($prior['invoice_id']===null&&$prior['unit_number']===null&&$prior['expires_at']===$until
            &&$subscriptions()===$initial,'Manual '.$months.' month grant is finite and creates no subscription');
        $purchase=software_order_place($client,$productId,1,1,$site,hash('sha256','manual conversion '.$site),true,1);
        spmn_refuse(fn()=>software_fulfill_paid_order($purchase),'Unpaid conversion refuses '.$months.' month order','verified full payment');
        spmn_ok($fetch()===$prior&&$subscriptions()===$initial,'Unpaid order preserves manual '.$months.' month grant');
        $conversionInvoices[$months]=$purchase;
        $receipt=ledger_invoice($purchase);
        spmn_transaction(function()use($receipt,$purchase,$months){
            ledger_insert($receipt,0,'gateway',(int)$receipt['amount_cents'],'authorize_net',
                'Synthetic verified manual conversion '.$months,gmdate('Y-m-d'));
            query('UPDATE '.table('studio_invoices').' SET status=?,paid_at=? WHERE id=?',['paid',gmdate('Y-m-d H:i:s'),$purchase]);
        });
        $converted=software_fulfill_paid_order($purchase);
        $after=$fetch();
        spmn_ok((int)$converted['id']===(int)$manual['id']&&$after['license_key']===$prior['license_key']
            &&$after['expires_at']===$expected&&$after['updates_until']===$expected
            &&(int)$after['invoice_id']===$purchase&&(int)$after['unit_number']===1
            &&$after['created_at']===$prior['created_at']&&$after['issued_by']===$prior['issued_by'],
            'Paid '.$months.' month conversion retains key and unused time with calendar clamping');
        $again=software_fulfill_paid_order($purchase);
        $schedule=one('SELECT * FROM '.table('software_subscriptions').' WHERE invoice_id=?',[$purchase]);
        spmn_ok((int)$again['id']===(int)$manual['id']&&$fetch()===$after&&$subscriptions()===$initial+1
            &&(int)$schedule['interval_months']===$months&&$schedule['gateway_subscription_id']===null
            &&$schedule['status']==='awaiting_gateway_setup',
            'Replayed '.$months.' month conversion adds no second term or gateway enrollment');
    }

    require_once CWP_CODE_ROOT.'/app/licenses/software_catalog_lifecycle.php';
    $testDraft=spmn_catalog('SOFTWARE-DRAFT-CARE','month','12.50');
    $draftId=catalog_save(0,0,$testDraft);
    $life=static fn(string $action,int $rev,string $confirm)=>software_catalog_lifecycle(
        $draftId,$rev,$testDraft['sku'],$action,$confirm);
    $draftState=static fn()=>[
        one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[$draftId]),
        one('SELECT * FROM '.table('software_product_policies').' WHERE product_id=?',[$draftId]),
        all('SELECT * FROM '.table('catalog_revisions').' WHERE product_id=? ORDER BY revision',[$draftId]),
        all('SELECT * FROM '.table('audit').' ORDER BY id'),
    ];
    $initialDraft=$draftState();
    $deleteDraft=static fn()=>$life('delete',1,$testDraft['sku']);
    spmn_refuse(fn()=>$life('delete',1,'wrong'),'Delete requires exact typed SKU','exact SKU');
    spmn_refuse(fn()=>$life('retire',1,''),'Retirement needs confirmation','Confirm the current');
    spmn_refuse(fn()=>$life('restore',1,'1'),'Restore only accepts retired products','Confirm the current');
    spmn_refuse(fn()=>software_catalog_lifecycle($draftId,1,'OTHER','delete','OTHER'),'Posted SKU cannot redirect deletion','changed');
    $_GET['support']='';
    try{spmn_refuse($deleteDraft,'Support context blocks deleting an unused draft','Leave client support');}
    finally{unset($_GET['support']);}
    query('UPDATE '.table('staff_profiles').' SET role=?,permissions=? WHERE user_id=1',['administrator','["catalog.manage"]']);
    try{spmn_refuse($deleteDraft,'Catalog administrator cannot delete an unused draft','does not have access');}
    finally{query('UPDATE '.table('staff_profiles').' SET role=?,permissions=? WHERE user_id=1',['owner','[]']);}
    spmn_ok($draftState()===$initialDraft,'Rejected operations retain the full draft, policy, revisions and audit');
    $dependent=catalog_save(0,0,spmn_catalog('SOFTWARE-DRAFT-DEPENDENT','once','1.00'));
    software_product_policy_save($dependent,1,'',$testDraft['sku'],0,2,'');
    spmn_refuse($deleteDraft,'Incoming dependency preserves draft identity','Only unused');
    software_product_policy_save($dependent,2,'','',0,2,'');
    spmn_refuse(fn()=>software_catalog_lifecycle($dependent,1,'SOFTWARE-DRAFT-DEPENDENT','delete','SOFTWARE-DRAFT-DEPENDENT'),
        'An edited policy survives even after reverting its values','Only unused');
    $life('retire',1,'1');
    spmn_refuse($deleteDraft,'A stale confirmation cannot remove a retired product','changed');
    $life('restore',2,'1');
    $restored=$draftState();
    $original=$initialDraft[0];$original['revision']=$restored[0]['revision'];$original['updated_at']=$restored[0]['updated_at'];
    spmn_ok($restored[0]===$original&&(int)$restored[0]['revision']===3&&$restored[1]===$initialDraft[1]
        &&count($restored[2])===3,'Restoration returns the exact private product and its policy without publication');
    // A database constraint can reject the final delete after the policy removal.
    // Confirm the original policy, revision chain and audit survive the rollback.
    db()->exec('CREATE TABLE '.table('spmn_delete_guard').' (product_id INT UNSIGNED PRIMARY KEY, FOREIGN KEY(product_id) REFERENCES '.
        table('catalog_products').'(id) ON DELETE RESTRICT) ENGINE=InnoDB');
    try{
        query('INSERT INTO '.table('spmn_delete_guard').' (product_id) VALUES (?)',[$draftId]);
        $refusedByDatabase=false;
        try{$life('delete',3,$testDraft['sku']);}
        catch(PDOException $error){if((int)($error->errorInfo[1]??0)!==1451)throw $error;$refusedByDatabase=true;}
        spmn_ok($refusedByDatabase&&!db()->inTransaction()&&$draftState()===$restored,
            'Late product deletion failure rolls back policy removal, archived revision and audit');
    }finally{db()->exec('DROP TABLE '.table('spmn_delete_guard'));}
    $life('delete',3,$testDraft['sku']);
    $removed=$draftState();
    spmn_ok(!$removed[0]&&!$removed[1]&&count($removed[2])===4&&array_slice($removed[2],0,3)===$restored[2]
        &&json_decode($removed[2][3]['snapshot'],true,32,JSON_THROW_ON_ERROR)['policy']===$initialDraft[1]
        &&end($removed[3])['action']==='catalog.software.delete','Deletion archives the exact policy and preserves every revision');
    spmn_refuse(fn()=>$life('delete',3,$testDraft['sku']),'Deletion replay is refused','changed');
    $priorSale=spmn_catalog('SOFTWARE-PAST-LISTING','once','7.00');
    $priorId=catalog_save(0,0,$priorSale);
    catalog_save($priorId,1,array_replace($priorSale,['terms'=>'Single installation','status'=>'published']));
    software_catalog_lifecycle($priorId,2,$priorSale['sku'],'retire','1');
    software_catalog_lifecycle($priorId,3,$priorSale['sku'],'restore','1');
    spmn_refuse(fn()=>software_catalog_lifecycle($priorId,4,$priorSale['sku'],'delete',$priorSale['sku']),
        'A previous publication cannot become deletable by restoration','Only unused');

    software_onboarding_prepare();
    $uploadSku='SOFTWARE-PRIVATE-UPLOAD';
    $uploadId=catalog_save(0,0,spmn_catalog($uploadSku,'once','2.00'));
    $staged=software_onboarding_stage($privateRoot.DIRECTORY_SEPARATOR.$fullName,'review.zip',false,$uploadId);
    spmn_ok($staged['sha256']===$fullEvidence['sha256']&&(int)$staged['byte_size']===$fullEvidence['byte_size']
        &&$staged['product_id']===null&&$staged['metadata']['target_product_id']===$uploadId&&$staged['state']==='review',
        'Private upload review retains its target solely in metadata');
    spmn_refuse(fn()=>software_catalog_lifecycle($uploadId,1,$uploadSku,'delete',$uploadSku),
        'Pending ZIP review protects its target even with no product_id column binding','Only unused');
    spmn_ok(software_onboarding_request($staged['request_key'])===$staged
        &&(bool)one('SELECT id FROM '.table('catalog_products').' WHERE id=?',[$uploadId]),
        'Refusal keeps both the target draft and staged ZIP request');

    $otherDraft=catalog_save(0,0,spmn_catalog('SOFTWARE-OTHER-DRAFT','once','2.00'));
    software_catalog_lifecycle($otherDraft,1,'SOFTWARE-OTHER-DRAFT','delete','SOFTWARE-OTHER-DRAFT');
    spmn_ok(!one('SELECT id FROM '.table('catalog_products').' WHERE id=?',[$otherDraft])
        &&software_onboarding_request($staged['request_key'])===$staged,'Unrelated staged review permits a clean draft deletion');

    if(getenv('CWP_TEST_OVERLAP_BROWSER')==='1'){
        $browserId=catalog_save(0,0,spmn_catalog('SOFTWARE-LIFECYCLE-WEB','once','8.00'));
        require_once CWP_CODE_ROOT.'/app/billing/payments.php';
        $_SERVER['DOCUMENT_ROOT']=CWP_ROOT;
        save_setting('payments_schema_version','2');
        save_setting('software_gateway_mode','sandbox');
        if(file_exists($privateRoot.'/payment-master.key'))throw new RuntimeException('Use empty disposable test storage.');
        $sealed=payments_seal('sandbox',['api_login_id'=>'synthetic_overlap','transaction_key'=>'1234567890abcdef',
            'signature_key'=>str_repeat('a',128),'public_client_key'=>'synthetic-public']);
        query('INSERT INTO '.table('payment_gateways').' (environment,credentials,revision,validation,updated_at) VALUES (?,?,?,?,?)',
            ['sandbox',$sealed,1,'authenticated',gmdate('Y-m-d H:i:s')]);
        $browserGrant=spmn_transaction(fn()=>software_grant_create($clientId,$onceSku,SoftwareLicensePolicy::STANDARD,
            'Normalized Customer','review.example.com',null,1));
        $browserArgs=['site-review-001',$clientId,(int)$browserGrant['id'],$yearProductId,1,1];
        $browserReview=software_plan_switch_owner_process(...[...$browserArgs,$terms,true,true,null])['snapshot'];
        software_plan_switch_owner_process(...[...$browserArgs,$browserReview['policy'],true,false,$browserReview]);
        // Push a cancellable subscription past the previous 100-order cutoff.
        $browserMerchant=software_subscription_account($cancelMerchant);
        query('UPDATE '.table('software_subscriptions').' SET gateway_subscription_id=?,gateway_account_sha256=? WHERE invoice_id=?',
            ['85710123',$browserMerchant,$paidInvoice]);
        $lifecycle('active');
        for($n=1;$n<=101;$n++){
            software_order_place($client,$onceId,1,1,'purchase-'.$n.'.example.com',hash('sha256','history '.$n),false,1);
        }
        query('INSERT INTO '.table('studio_clients').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
            ['Other account','other-history@example.invalid',password_hash(bin2hex(random_bytes(20)),PASSWORD_DEFAULT),str_repeat('d',32),$now]);
        $otherClient=(int)db()->lastInsertId();
        query('INSERT INTO '.table('studio_jobs').' (client_id,title,summary,stage,milestones,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
            [$otherClient,'Private history','','care','',$now,$now]);
        $otherJob=(int)db()->lastInsertId();
        for($n=1;$n<=39;$n++){
            $foreign=$n===39;
            query('INSERT INTO '.table('studio_invoices').' (job_id,reference,title,amount_cents,currency,instructions,created_at) VALUES (?,?,?,?,?,?,?)',
                [$foreign?$otherJob:$paidInvoiceRow['job_id'],$foreign?'OTHER-PRIVATE-RENEWAL':sprintf('RENEW-%03d',$n),
                    'Annual renewal fixture',$paidInvoiceRow['amount_cents'],'USD','',$now]);
            $receiptInvoice=(int)db()->lastInsertId();
            query('INSERT INTO '.table('software_subscription_receipts').' (subscription_invoice_id,gateway_transaction_id,invoice_id,created_at) VALUES (?,?,?,?)',
                [$paidInvoice,(string)(870000+$n),$receiptInvoice,$now]);
        }
        $historyState=static fn()=>[all('SELECT * FROM '.table('software_subscriptions').' ORDER BY id'),
            all('SELECT * FROM '.table('software_subscription_receipts').' ORDER BY id')];
        $cancelledAt=gmdate('Y-m-d H:i:s');
        // Cancellation does not release a pre-existing payment hold.
        foreach($conversionInvoices as $months=>$conversionInvoice){
            query('UPDATE '.table('software_subscriptions').' SET status=?,billing_closed_at=?,billing_access_hold=?,billing_access_hold_at=? WHERE invoice_id=?',
                ['cancelled',$cancelledAt,$months===1?1:0,$months===1?$cancelledAt:null,$conversionInvoice]);
        }
        $originalHistory=$historyState();
        $beforeHttp=$counts();
        spmn_transaction(fn()=>software_grant_create($clientId,$yearSku,SoftwareLicensePolicy::TEMPORARY,
            'Normalized Customer','nonrenewing.example.com',gmdate('Y-m-d H:i:s',time()+86400*7),1));
        save_setting('contacts_schema_version','1');
        query('INSERT INTO '.table('studio_contacts').' (client_id,name,email,password_hash,auth_version,permissions,created_at) VALUES (?,?,?,?,?,?,?)',
            [$clientId,'Billing contact','billing-contact@example.invalid',password_hash('Synthetic billing contact',PASSWORD_DEFAULT),
             bin2hex(random_bytes(16)),json_encode(['billing']),$now]);
        $process=proc_open(['python3',__DIR__.'/software_overlap_browser.py',(string)$monthId,$testPrefix,$cancelledAt,(string)$paidInvoice,(string)$earlierInvoice,(string)$otherProduct,(string)$browserId,...$conversionDates],
            [0=>STDIN,1=>STDOUT,2=>STDERR],$pipes);
        if(!is_resource($process))throw new RuntimeException('Unable to start overlap browser test.');
        spmn_ok(proc_close($process)===0&&$counts()===$beforeHttp,
            'Installed portal blocks overlapping billing, preserves the separate site and creates no invoice');
        spmn_ok(!one('SELECT id FROM '.table('catalog_products').' WHERE id=?',[$browserId])
            &&!one('SELECT product_id FROM '.table('software_product_policies').' WHERE product_id=?',[$browserId])
            &&(int)one('SELECT COUNT(*) AS n FROM '.table('catalog_revisions').' WHERE product_id=?',[$browserId])['n']===4,
            'Browser draft deletion persists with four retained revisions');
        $decision=one('SELECT state,revision FROM '.table('software_plan_switches').' WHERE switch_id=? AND client_id=?',['site-review-001',$clientId]);
        spmn_ok($decision['state']==='declined'&&(int)$decision['revision']===2&&$counts()===$beforeHttp,
            'Installed customer declined the site-specific offer without changing billing');
        spmn_ok($historyState()===$originalHistory&&count($originalHistory[1])===39,
            'Browsing long order and renewal histories preserves all subscriptions and receipts');
        query('UPDATE '.table('software_subscriptions').' SET gateway_subscription_id=?,gateway_account_sha256=? WHERE invoice_id=?',
            [$paidSubscription['gateway_subscription_id'],$paidSubscription['gateway_account_sha256'],$paidInvoice]);
        $lifecycle($paidSubscription['status'],$paidSubscription['billing_closed_at']);
    }
    $paidAsset=one('SELECT * FROM '.table('software_assets').' WHERE id=?',[$fullAsset]);
    [$historyAssets]=software_asset_page_for_license($clientId,(int)$paidGrant['id'],null);
    if(!in_array((int)$fullAsset,array_map('intval',array_column($historyAssets,'id')),true))
        throw new RuntimeException('Normalized paid license history omitted the published full package.');
    spmn_ok((int)$paidReplay['id']===(int)$paidGrant['id']&&(int)$paidEntitlement['invoice_id']===$paidInvoice
        &&$paidRules['max_activations']===3&&(int)$paidEntitlement['max_activations']===3
        &&(int)$paidSubscription['interval_months']===12
        &&software_asset_entitlement_authorized($clientId,(int)$paidGrant['id'],$paidAsset)!==null,
        'Verified annual normalized purchase snapshots exact rules, authorizes the shared package and replays without a second license');
    db()->beginTransaction();
    try{
        $historicalTrial=software_grant_create($clientId,$yearSku,SoftwareLicensePolicy::TEMPORARY,'Normalized Customer',
            'history-one.example.com',gmdate('Y-m-d H:i:s',time()+86400*7),1);
        query('UPDATE '.table('software_entitlements').' SET edition_rules=NULL,max_activations=NULL WHERE license_id=?',[(int)$historicalTrial['id']]);
        db()->commit();
    }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
    foreach(['history-two.example.com','history-three.example.com','history-four.example.com'] as $historicalDomain){
        $activeDomain=one('SELECT domain FROM '.table('license_domains').' WHERE license_id=? AND is_active=1 ORDER BY id DESC LIMIT 1',[(int)$historicalTrial['id']]);
        license_deactivate_domain((int)$historicalTrial['id'],(string)$activeDomain['domain'],1);
        license_register_domain((int)$historicalTrial['id'],$historicalDomain,1);
    }
    $historyInvoice=software_order_place($client,$yearProductId,1,1,'history-four.example.com',
        hash('sha256','native annual historical activation upgrade'),true,1);
    $historyInvoiceRow=ledger_invoice($historyInvoice);
    db()->beginTransaction();
    try{
        ledger_insert($historyInvoiceRow,0,'gateway',(int)$historyInvoiceRow['amount_cents'],'authorize_net',
            'Synthetic verified historical activation upgrade payment',gmdate('Y-m-d'));
        query('UPDATE '.table('studio_invoices').' SET status=?,paid_at=? WHERE id=?',['paid',gmdate('Y-m-d H:i:s'),$historyInvoice]);
        db()->commit();
    }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
    spmn_refuse(fn()=>software_fulfill_paid_order($historyInvoice),
        'Paid conversion refuses a historical trial that already exceeds the purchased lifetime activation limit','lifetime activation limit');
    $historicalAfter=one('SELECT license_type,invoice_id,unit_number,edition_rules,max_activations FROM '.table('software_entitlements').' WHERE license_id=?',[(int)$historicalTrial['id']]);
    spmn_ok($historicalAfter['license_type']===SoftwareLicensePolicy::TEMPORARY&&$historicalAfter['invoice_id']===null
        &&$historicalAfter['unit_number']===null&&$historicalAfter['edition_rules']===null
        &&$historicalAfter['max_activations']===null
        &&(int)query('SELECT COUNT(*) FROM '.table('software_entitlements').' WHERE invoice_id=?',[$historyInvoice])->fetchColumn()===0
        &&(int)query('SELECT COUNT(*) FROM '.table('license_domains').' WHERE license_id=?',[(int)$historicalTrial['id']])->fetchColumn()===4,
        'Refused paid conversion preserves the historical key, entitlement and complete domain history without minting a paid license');
    db()->beginTransaction();
    try{$grant=software_grant_create($clientId,$yearSku,SoftwareLicensePolicy::TEMPORARY,'Normalized Customer',
        'first.example.com',gmdate('Y-m-d H:i:s',time()+86400*30),1);db()->commit();}
    catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
    $entitlement=one('SELECT * FROM '.table('software_entitlements').' WHERE license_id=?',[(int)$grant['id']]);
    $retainedRules=json_decode((string)$entitlement['edition_rules'],true,24,JSON_THROW_ON_ERROR);
    spmn_ok($retainedRules['revision']===1&&$retainedRules['max_activations']===3
        &&(int)$entitlement['max_installations']===2&&(int)$entitlement['max_activations']===3,
        'Annual manual issuance snapshots the complete normalized edition rules and exact limits');
    license_register_domain((int)$grant['id'],'second.example.com',1);
    license_deactivate_domain((int)$grant['id'],'first.example.com',1);
    license_register_domain((int)$grant['id'],'third.example.com',1);
    license_deactivate_domain((int)$grant['id'],'second.example.com',1);
    spmn_refuse(fn()=>license_register_domain((int)$grant['id'],'fourth.example.com',1),
        'Snapshotted lifetime activation limit refuses a fourth distinct installation','lifetime activation');

    $retainedRecords=static function():array{
        $records=[];
        foreach(['website_licenses','software_entitlements','software_subscriptions','software_subscription_receipts',
            'software_orders','software_charges','studio_invoices','invoice_payments','software_product_policies'] as $name){
            $records[$name]=all('SELECT * FROM '.table($name).' ORDER BY 1');
        }
        return $records;
    };
    $beforeRetire=$retainedRecords();
    software_catalog_lifecycle($yearProductId,1,$yearSku,'retire','1');
    spmn_refuse(fn()=>catalog_quote($yearProductId,2,1),'Retiring the paid annual product stops new sales','product or price changed');
    spmn_ok($retainedRecords()===$beforeRetire&&software_asset_entitlement_authorized($clientId,(int)$paidGrant['id'],$paidAsset)!==null,
        'Retiring a paid offer retains download access, paid rights and all billing records');
    software_catalog_lifecycle($yearProductId,2,$yearSku,'restore','1');
    spmn_refuse(fn()=>catalog_quote($yearProductId,3,1),'Restoring a paid offer requires separate publication','product or price changed');
    spmn_refuse(fn()=>software_catalog_lifecycle($yearProductId,3,$yearSku,'delete',$yearSku),
        'Mapped paid software is protected from deletion','Only unused');
    spmn_ok($retainedRecords()===$beforeRetire&&software_asset_entitlement_authorized($clientId,(int)$paidGrant['id'],$paidAsset)!==null,
        'Restored paid offer retains license, subscription history and access');

    db()->beginTransaction();
    try{
        $retiredAt=gmdate('Y-m-d H:i:s');
        query("UPDATE ".table('software_assets')." SET is_published=1,released_at=? WHERE id IN (?,?)",[$retiredAt,$fullAsset,$upgradeAsset]);
        query("UPDATE ".table('software_product_releases')." SET status='published' WHERE id=?",[$releaseId]);
        query("UPDATE ".table('software_product_offers')." SET enabled=0 WHERE edition_id=?",[(int)$created['editions'][0]['id']]);
        query("UPDATE ".table('software_product_editions')." SET status='retired' WHERE id=?",[(int)$created['editions'][0]['id']]);
        query("UPDATE ".table('software_product_groups')." SET status='retired',visibility='private',retired_at=? WHERE id=?",[$retiredAt,$groupId]);
        $retained=software_product_model_release_asset((string)array_key_first($productIds),'1.0.0',true);
        spmn_ok((int)($retained['id']??0)===$fullAsset,
            'Retired group, edition and disabled offer preserve its exact published package for issued entitlements');
    }finally{db()->rollBack();}

    $retiredAt=gmdate('Y-m-d H:i:s');
    query("UPDATE ".table('software_product_offers')." SET enabled=0 WHERE edition_id=?",[(int)$created['editions'][0]['id']]);
    query("UPDATE ".table('software_product_editions')." SET status='retired' WHERE id=?",[(int)$created['editions'][0]['id']]);
    query("UPDATE ".table('software_product_groups')." SET status='retired',visibility='private',retired_at=? WHERE id=?",[$retiredAt,$groupId]);
    spmn_ok(software_product_model_release_visibility($releaseId,false,'Synthetic product model owner'),
        'Retired software permits an explicit reviewed security withdrawal without reactivation');
    $withdrawn=software_product_model_group_record($groupId);
    spmn_ok($withdrawn['status']==='retired'&&$withdrawn['visibility']==='private'
        &&$withdrawn['releases'][0]['status']==='draft'
        &&count(array_filter($withdrawn['packages'],static fn(array $package):bool=>$package['is_published']))===0,
        'Security withdrawal preserves retirement and removes every package from customer visibility');
    $unbound=spmn_product(spmn_catalog('SOFTWARE-NATIVE-UNBOUND','once','1.00'),$rules);
    spmn_ok(software_product_model_for_product($unbound)===null,
        'Preserved unbound software product remains explicit null rather than inferred grouping');

    $GLOBALS['cwp_support']=['id'=>'synthetic-support'];
    try{spmn_refuse(fn()=>software_product_model_for_product(reset($productIds)),
        'Support context cannot inspect private software organization','Leave support mode');}
    finally{unset($GLOBALS['cwp_support']);}
    query("UPDATE ".table('staff_profiles')." SET role='administrator',permissions='[]' WHERE user_id=1");
    try{spmn_refuse(fn()=>software_product_model_for_product(reset($productIds)),
        'Non-owner without current catalog authority cannot inspect private organization','does not have access');}
    finally{query("UPDATE ".table('staff_profiles')." SET role='owner',permissions='[]' WHERE user_id=1");}

    $firstProduct=reset($productIds);
    db()->beginTransaction();
    try{
        query('UPDATE '.table('catalog_products').' SET term=? WHERE id=?',['month',$firstProduct]);
        spmn_refuse(fn()=>software_product_model_group_record($groupId),
            'Catalog cadence drift fails the complete graph closed','offer needs review');
    }finally{db()->rollBack();}
    db()->beginTransaction();
    try{
        query('DELETE FROM '.table('software_edition_rules').' WHERE edition_id=?',[$created['editions'][0]['id']]);
        spmn_refuse(fn()=>software_product_model_group_record($groupId),
            'Missing normalized rule row fails the complete graph closed','rules are incomplete');
    }finally{db()->rollBack();}
    db()->beginTransaction();
    try{
        query('UPDATE '.table('software_assets').' SET sha256=? WHERE id=?',['invalid',$fullAsset]);
        spmn_refuse(fn()=>software_product_model_group_record($groupId),
            'Malformed package evidence fails the complete graph closed','package relationship needs review');
    }finally{db()->rollBack();}

    $discardKey=bin2hex(random_bytes(32));$discarded=software_product_draft_save($discardKey,0,spmn_draft($discardKey,'Discard Fixture'));
    spmn_refuse(fn()=>software_product_draft_save($discardKey,0,spmn_draft($discardKey,'Stale Fixture')),
        'Stale optimistic draft revision is refused','changed');
    software_product_draft_discard($discardKey,$discarded['revision']);$discardedRow=software_product_draft_load($discardKey);
    spmn_ok($discardedRow['state']==='discarded'&&$discardedRow['result']===null
        &&(int)query('SELECT COUNT(*) FROM '.table('software_product_drafts').' WHERE request_key=?',[$discardKey])->fetchColumn()===1,
        'Discard preserves private draft history without a completion receipt');

    echo 'Software product model native: '.$checks.' checks passed'.PHP_EOL;
}finally{
    foreach([$fullName??null,$upgradeName??null] as $fixtureName){
        if(is_string($fixtureName)&&isset($privateRoot)&&is_file($privateRoot.DIRECTORY_SEPARATOR.$fixtureName)){
            unlink($privateRoot.DIRECTORY_SEPARATOR.$fixtureName);
        }
    }
    if($cleanupAllowed){
        $cleanupErrors=[];
        foreach([['software_plan_switches','software_upload_requests'],array_reverse(array_keys($modelSchema)),array_reverse(array_keys($commerceSchema)),array_reverse(array_keys($baseSchema))] as $names){
            foreach($names as $name){try{db()->exec('DROP TABLE IF EXISTS '.table($name));}catch(Throwable $error){$cleanupErrors[]=$name;}}
        }
        if($cleanupErrors!==[])throw new RuntimeException('Native cleanup failed for: '.implode(', ',$cleanupErrors));
    }
}

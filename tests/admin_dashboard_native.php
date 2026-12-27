<?php
/** Native dashboard projection fixture; synthetic local records only. */
declare(strict_types=1);

if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test')exit(2);
// Model an installed document root independently of the source checkout.
$installedRoot=sys_get_temp_dir().'/cwp-dashboard-'.bin2hex(random_bytes(16));
if(!mkdir($installedRoot,0700))throw new RuntimeException('Cannot create installed dashboard fixture');
register_shutdown_function(static function()use($installedRoot):void{
    if(is_file($installedRoot.'/install.php'))unlink($installedRoot.'/install.php');
    rmdir($installedRoot);
});
define('CWP_ROOT',$installedRoot);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require __DIR__.'/../site/database/schema/base.php';
require_once __DIR__.'/../site/app/backups/records.php';
require_once __DIR__.'/../site/database/migrations/software_commerce_migrate.php';
require_once __DIR__.'/../site/database/migrations/software_product_model_migrate.php';
require_once __DIR__.'/../site/app/licenses/software_product_model.php';
require_once __DIR__.'/../site/app/settings/database_schemas.php';

$private=__DIR__.'/../test-runtime/admin-dashboard-native-private';
if(!is_dir($private))mkdir($private,0700,true);
$GLOBALS['cwp_config']=[
    'site_url'=>'http://127.0.0.1:8091/existing',
    'storage'=>realpath($private),
    'key'=>str_repeat('synthetic-dashboard-key-',4),
    'db'=>[
        'host'=>getenv('CWP_TEST_HOST')?:'127.0.0.1',
        'port'=>(int)(getenv('CWP_TEST_PORT')?:33306),
        'name'=>'cwp_test',
        'user'=>getenv('CWP_TEST_USER')?:'cwp_test',
        'pass'=>getenv('CWP_TEST_PASSWORD')?:'local-ci-only',
        'prefix'=>'dashboardci_',
    ],
];
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/admin/index.php','REQUEST_METHOD'=>'GET'];
$_SERVER['DOCUMENT_ROOT']=realpath(__DIR__.'/../site');

function icon(string $name,string $class=''):string{return '<i></i>';}
function badge(string $label):string{return '<span>'.esc($label).'</span>';}
function dashboard_render(array $actor):string{ob_start();$user=$actor;require __DIR__.'/../site/admin/views/dashboard.php';return (string)ob_get_clean();}
function dashboard_ok(string $name,bool $passed):void{if(!$passed)throw new RuntimeException($name);echo 'PASS '.$name.PHP_EOL;}
function dashboard_checklist_item(string $html,string $label):string{
    $position=strpos($html,$label);
    if($position===false)return '';
    $start=strrpos(substr($html,0,$position),'<a class="readiness-row"');
    $end=strpos($html,'</a>',$position);
    return $start===false||$end===false?'':substr($html,$start,$end+4-$start);
}
function dashboard_checklist_complete(string $html,string $label):bool{
    return str_contains(dashboard_checklist_item($html,$label),'<i class="done"');
}
function dashboard_checklist_href(string $html,string $label,string $view):bool{
    return str_contains(dashboard_checklist_item($html,$label),'href="'.esc(admin_url($view)).'"');
}

$tables=array_values(array_unique(array_merge(
    ['provider_check_results','provider_checks','provider_revisions','provider_profiles','backup_drills','backups'],
    array_keys(software_commerce_schema('dashboardci_')),
    array_keys(software_product_model_schema('dashboardci_')),
    ['catalog_products','website_licenses','payment_gateways','staff_profiles','users','studio_versions','studio_invoices','studio_messages','studio_jobs','studio_clients','audit','leads','testimonials','services','projects','settings']
)));
try{
    db()->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach($tables as $name)db()->exec('DROP TABLE IF EXISTS '.table($name));
    db()->exec('SET FOREIGN_KEY_CHECKS=1');
    $schema=schema_statements('dashboardci_');
    foreach(['settings','projects','services','testimonials','leads','audit','catalog_products'] as $name)db()->exec($schema[$name]);
    foreach(default_settings() as $name=>$value)save_setting($name,$value);
    save_setting('studio_schema_version','0');
    save_setting('email_mode','smtp');
    save_setting('mail_from','studio@example.invalid');
    $now=gmdate('Y-m-d H:i:s');
    $actor=['id'=>7,'name'=>'Synthetic dashboard staff','role'=>'administrator','auth_version'=>str_repeat('7',32),'permissions'=>'["website.manage","clients.manage"]'];
    $_SESSION=['uid'=>7,'auth_version'=>$actor['auth_version']];

    $preMigration=dashboard_render($actor);
    dashboard_ok('Client permission does not read absent pre-migration workspace tables',!str_contains($preMigration,'Active clients'));

    foreach(['studio_clients','studio_jobs','studio_messages','studio_versions','studio_invoices'] as $name)db()->exec($schema[$name]);
    save_setting('studio_schema_version','2');
    query('INSERT INTO '.table('studio_clients').' (name,email,auth_version,created_at) VALUES (?,?,?,?)',['Synthetic client','dashboard-client@example.invalid',str_repeat('a',32),$now]);
    query('INSERT INTO '.table('studio_jobs').' (client_id,title,summary,milestones,created_at,updated_at) VALUES (1,?,?,?,?,?)',['Synthetic project','Summary','Milestones',$now,$now]);
    query('INSERT INTO '.table('studio_versions')." (job_id,kind,version_no,title,body,decision,feedback,created_at) VALUES (1,'design',1,'Old pending','Body','pending','',?)",[$now]);
    query('INSERT INTO '.table('studio_versions')." (job_id,kind,version_no,title,body,decision,feedback,created_at) VALUES (1,'design',2,'Approved successor','Body','approved','',?)",[$now]);
    query('INSERT INTO '.table('studio_versions')." (job_id,kind,version_no,title,body,decision,feedback,created_at) VALUES (1,'proposal',1,'Current pending','Body','pending','',?)",[$now]);
    $current=dashboard_render($actor);
    dashboard_ok('Only the latest version per project and kind contributes to pending review attention',str_contains($current,'1 design or proposal version awaiting a decision')&&!str_contains($current,'2 design or proposal versions'));

    dashboard_ok('Non-owner dashboard hides transport evidence',!str_contains($current,'Email transport'));

    foreach(['users','staff_profiles','payment_gateways','provider_profiles','provider_revisions','provider_checks','provider_check_results'] as $name)db()->exec($schema[$name]);
    $backupSchema=backups_schema('dashboardci_');
    foreach(['backups','backup_drills'] as $name)db()->exec($backupSchema[$name]);
    db()->exec($schema['website_licenses']);
    foreach(software_commerce_schema('dashboardci_') as $statement)db()->exec($statement);
    foreach(software_product_model_schema('dashboardci_') as $statement)db()->exec($statement);
    $owner=['id'=>7,'name'=>'Synthetic dashboard owner','email'=>'dashboard-owner@example.invalid','password_hash'=>password_hash('Synthetic-dashboard-owner-1!',PASSWORD_DEFAULT),'auth_version'=>str_repeat('9',32),'role'=>'owner','enabled'=>1,'permissions'=>'[]'];
    $limited=['id'=>8,'name'=>'Synthetic dashboard administrator','email'=>'dashboard-admin@example.invalid','password_hash'=>password_hash('Synthetic-dashboard-admin-1!',PASSWORD_DEFAULT),'auth_version'=>str_repeat('8',32),'role'=>'administrator','enabled'=>1,'permissions'=>'["website.manage","clients.manage"]'];
    foreach([$owner,$limited] as $identity){
        query('INSERT INTO '.table('users').' (id,name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?,?)',[$identity['id'],$identity['name'],$identity['email'],$identity['password_hash'],$identity['auth_version'],$now]);
        query('INSERT INTO '.table('staff_profiles').' (user_id,role,enabled,permissions) VALUES (?,?,?,?)',[$identity['id'],$identity['role'],$identity['enabled'],$identity['permissions']]);
    }
    foreach(['staff_schema_version'=>'1','payments_schema_version'=>'2','backups_schema_version'=>'2','software_commerce_version'=>'3','provider_settings_schema_version'=>'1'] as $name=>$value)save_setting($name,$value);
    $_SESSION=['uid'=>8,'auth_version'=>$limited['auth_version']];
    $limitedHtml=dashboard_render($limited);
    dashboard_ok('Non-owner administrators do not receive owner-only commercial readiness evidence',
        dashboard_checklist_item($limitedHtml,'Sandbox payment connection tested')===''
        &&dashboard_checklist_item($limitedHtml,'Software licensing catalog created')===''
        &&dashboard_checklist_item($limitedHtml,'Backup restoration drill verified')===''
        &&dashboard_checklist_item($limitedHtml,'Provider connection currently verified')==='');

    $_SESSION=['uid'=>7,'auth_version'=>$owner['auth_version']];
    $ownerEmpty=dashboard_render($owner);
    $firstGeneration=str_repeat('a',32);
    $currentGeneration=str_repeat('b',32);
    log_event('email.configure','Configuration '.$firstGeneration.'; transport smtp');
    log_event('email.test','Configuration '.$firstGeneration);
    save_setting('email_configuration_generation',$currentGeneration);
    log_event('email.configure','Configuration '.$currentGeneration.'; transport smtp');
    log_event('email.test','Configuration '.$firstGeneration);
    dashboard_ok('Late acceptance for a previous configuration cannot complete the owner checklist',
        !dashboard_checklist_complete(dashboard_render($owner),'Email transport test accepted'));
    log_event('email.test','Configuration '.$currentGeneration);
    dashboard_ok('Readiness requires an accepted test for the exact current configuration',
        dashboard_checklist_complete(dashboard_render($owner),'Email transport test accepted'));
    save_setting('email_mode','mail');
    dashboard_ok('Evidence for a different configured transport cannot complete readiness',
        !dashboard_checklist_complete(dashboard_render($owner),'Email transport test accepted'));
    dashboard_ok('Owner checklist executes all commercial readiness branches without inventing completion',
        dashboard_checklist_item($ownerEmpty,'Sandbox payment connection tested')!==''
        &&dashboard_checklist_item($ownerEmpty,'Software licensing catalog created')!==''
        &&dashboard_checklist_item($ownerEmpty,'Backup restoration drill verified')!==''
        &&dashboard_checklist_item($ownerEmpty,'Provider connection currently verified')!==''
        &&!dashboard_checklist_complete($ownerEmpty,'Sandbox payment connection tested')
        &&!dashboard_checklist_complete($ownerEmpty,'Software licensing catalog created')
        &&!dashboard_checklist_complete($ownerEmpty,'Backup restoration drill verified')
        &&!dashboard_checklist_complete($ownerEmpty,'Provider connection currently verified'));
    dashboard_ok('Owner commercial readiness items use their exact administration destinations',
        dashboard_checklist_href($ownerEmpty,'Sandbox payment connection tested','payment-settings')
        &&dashboard_checklist_href($ownerEmpty,'Software licensing catalog created','studio-licenses')
        &&dashboard_checklist_href($ownerEmpty,'Backup restoration drill verified','backups')
        &&dashboard_checklist_href($ownerEmpty,'Provider connection currently verified','provider-settings'));

    query('INSERT INTO '.table('payment_gateways').' (environment,credentials,revision,validation,validated_at,updated_at) VALUES (?,?,?,?,?,?)',['sandbox','synthetic-dashboard-ciphertext',1,'authenticated',$now,$now]);
    $paymentReady=dashboard_render($owner);
    dashboard_ok('Only retained authenticated sandbox metadata completes payment readiness',dashboard_checklist_complete($paymentReady,'Sandbox payment connection tested'));

    foreach([
        [1,'SOFTWARE-DASHBOARD-LITE','Dashboard Lite','once'],
        [2,'SOFTWARE-DASHBOARD-LITE-MONTH','Dashboard Lite monthly','month'],
        [3,'SOFTWARE-DASHBOARD-LITE-YEAR','Dashboard Lite annual','year'],
    ] as [$id,$sku,$title,$term]){
        query('INSERT INTO '.table('catalog_products').' (id,sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$id,$sku,$title,'software','draft',$term,'USD',null,0,null,'','Synthetic dashboard product','[]','Synthetic terms',$id,1,$now,$now]);
        query('INSERT INTO '.table('software_product_policies').' (product_id,module_key,dependencies,update_months,max_installations,revision,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?)',
            [$id,'synthetic.dashboard',$id===3?'[1]':'[]',12,2,1,7,$now]);
    }
    $legacySoftware=dashboard_render($owner);
    dashboard_ok('Retained software policies alone do not invent a complete generic catalog',
        !dashboard_checklist_complete($legacySoftware,'Software licensing catalog created'));
    $currentCommerceVersion=database_schema_versions()['software_commerce_version']??null;
    dashboard_ok('The authoritative current software commerce schema is v4',$currentCommerceVersion==='4');
    save_setting('software_commerce_version',$currentCommerceVersion);
    save_setting('software_product_model_version','2');
    save_setting('software_product_model_pending','');
    query('INSERT INTO '.table('software_assets').' (id,sku,version,title,file_path,sha256,byte_size,is_published,released_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [1,'SOFTWARE-PACKAGE-ABCDEF0123456789ABCDEF01-FULL','1.0.0','Universal full package','private/dashboard.zip',str_repeat('a',64),123,0,null,$now]);
    query('INSERT INTO '.table('software_product_groups').' (id,group_key,name,description,image_ref,status,visibility,support_ends_at,retired_at,revision,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [1,'DASHBOARD-SYNTHETIC','Dashboard synthetic','Generic dashboard fixture','','draft','private',null,null,1,7,7,$now,$now]);
    query('INSERT INTO '.table('software_product_editions').' (id,group_id,edition_key,name,description,status,sort_order,revision,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [1,1,'LITE','Lite','Synthetic Lite edition','active',1,1,$now,$now]);
    query('INSERT INTO '.table('software_edition_rules').' (edition_id,domain_mode,max_installations,max_activations,license_duration_days,update_months,support_months,staging_domains,development_domains,revision,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [1,'required',2,2,0,12,12,1,1,1,7,$now]);
    foreach([[1,'once',1],[2,'month',2]] as [$productId,$term,$sort]){
        query('INSERT INTO '.table('software_product_offers').' (edition_id,product_id,billing_term,enabled,trial_days,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
            [1,$productId,$term,1,0,$sort,$now,$now]);
    }
    query('INSERT INTO '.table('software_product_packages').' (group_id,asset_id,package_kind,sort_order,created_at) VALUES (?,?,?,?,?)',[1,1,'full',1,$now]);
    query('INSERT INTO '.table('software_product_releases').' (group_id,version,release_notes,installation_instructions,full_asset_id,upgrade_asset_id,status,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [1,'1.0.0','Synthetic release','Synthetic installation',1,null,'draft',7,7,$now,$now]);
    dashboard_ok('One-time and monthly offers without annual remain incomplete',
        !dashboard_checklist_complete(dashboard_render($owner),'Software licensing catalog created'));
    query('INSERT INTO '.table('software_product_offers').' (edition_id,product_id,billing_term,enabled,trial_days,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?)',
        [1,3,'year',1,0,3,$now,$now]);
    $nativeDependency=one('SELECT dependencies FROM '.table('software_product_policies').' WHERE product_id=?',[3]);
    dashboard_ok('A complete three-term edition with a native non-empty dependency policy and shared release completes licensing readiness',
        ($nativeDependency['dependencies']??null)==='[1]'
        &&dashboard_checklist_complete(dashboard_render($owner),'Software licensing catalog created'));
    for($groupId=2;$groupId<=31;$groupId++){
        query('INSERT INTO '.table('software_product_groups').' (id,group_key,name,description,image_ref,status,visibility,support_ends_at,retired_at,revision,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$groupId,'INCOMPLETE-'.$groupId,'Incomplete '.$groupId,'Synthetic incomplete graph','','draft','private',null,null,1,7,7,$now,$now]);
    }
    $boundedSoftware=dashboard_render($owner);
    dashboard_ok('More than twenty-five newer incomplete groups stop the dashboard review with truthful incomplete guidance',
        !dashboard_checklist_complete($boundedSoftware,'Software licensing catalog created')
        &&str_contains($boundedSoftware,'bounded dashboard review reached its 25-group'));
    query('DELETE FROM '.table('software_product_groups').' WHERE id>=2');
    query('UPDATE '.table('software_product_policies').' SET max_installations=1 WHERE product_id=3');
    dashboard_ok('A policy that disagrees with edition rules removes licensing readiness',
        !dashboard_checklist_complete(dashboard_render($owner),'Software licensing catalog created'));
    query('UPDATE '.table('software_product_policies').' SET max_installations=2 WHERE product_id=3');

    $backupId=str_repeat('b',32);
    query('INSERT INTO '.table('backups').' (id,kind,manifest,manifest_hash,items,archive_file,bytes,request_key,request_hash,status,retain_until,created_by,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',[$backupId,'full','{}',hash('sha256','{}'),0,'synthetic-dashboard.zip',0,str_repeat('c',64),str_repeat('d',64),'complete','2099-01-01',7,$now]);
    query('INSERT INTO '.table('backup_drills').' (id,backup_id,actor_id,result,verified,missing,mismatched,elapsed_ms,started_at,finished_at) VALUES (?,?,?,?,?,?,?,?,?,?)',[str_repeat('e',32),$backupId,7,'verified',1,0,0,1,$now,$now]);
    $backupReady=dashboard_render($owner);
    dashboard_ok('A retained verified restoration drill completes backup readiness',dashboard_checklist_complete($backupReady,'Backup restoration drill verified'));

    $profileId=str_repeat('f',32);
    query('INSERT INTO '.table('provider_profiles').' (id,provider_code,environment,revision,label,credentials,enabled,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',[$profileId,'twenty-i','live',3,'Synthetic dashboard provider','synthetic-sealed-credentials',1,7,$now]);
    $recordCheck=static function(string $id,int $revision,int $epoch,string $state,string $code)use($profileId,$now):void{
        query('INSERT INTO '.table('provider_checks').' (id,profile_id,profile_revision,actor_id,started_at,started_epoch) VALUES (?,?,?,?,?,?)',[$id,$profileId,$revision,7,$now,$epoch]);
        query('INSERT INTO '.table('provider_check_results').' (id,state,result_code,finished_at,elapsed_ms) VALUES (?,?,?,?,?)',[$id,$state,$code,$now,1]);
    };
    $recordCheck(str_repeat('1',32),2,100,'verified','connected');
    dashboard_ok('A successful check for a stale provider revision does not complete readiness',!dashboard_checklist_complete(dashboard_render($owner),'Provider connection currently verified'));
    $recordCheck(str_repeat('2',32),3,200,'verified','connected');
    dashboard_ok('The latest successful check for the current profile revision completes readiness',dashboard_checklist_complete(dashboard_render($owner),'Provider connection currently verified'));
    $recordCheck(str_repeat('3',32),3,300,'failed','authentication_failed');
    dashboard_ok('A newer failed provider check supersedes an older successful check',!dashboard_checklist_complete(dashboard_render($owner),'Provider connection currently verified'));
    $recordCheck(str_repeat('4',32),3,400,'verified','connected');
    dashboard_ok('A newer current verified provider check restores readiness',dashboard_checklist_complete(dashboard_render($owner),'Provider connection currently verified'));
    $recordCheck(str_repeat('5',32),3,400,'verified','connected');
    dashboard_ok('Tied latest provider attempts remain ambiguous and do not complete readiness',!dashboard_checklist_complete(dashboard_render($owner),'Provider connection currently verified'));
    query('DELETE FROM '.table('provider_check_results').' WHERE id=?',[str_repeat('5',32)]);
    query('DELETE FROM '.table('provider_checks').' WHERE id=?',[str_repeat('5',32)]);
    dashboard_ok('Removing the synthetic tie exposes the unique latest verified provider evidence',dashboard_checklist_complete(dashboard_render($owner),'Provider connection currently verified'));
    for($profile=1;$profile<=25;$profile++){
        query('INSERT INTO '.table('provider_profiles').' (id,provider_code,environment,revision,label,credentials,enabled,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?,?)',
            [str_pad(dechex($profile),32,'0',STR_PAD_LEFT),'fixture-'.$profile,'live',1,'Unverified fixture '.$profile,'synthetic-sealed-credentials',1,7,$now]);
    }
    dashboard_ok('A current verified provider outside the first twenty-five identifiers still completes readiness',
        dashboard_checklist_complete(dashboard_render($owner),'Provider connection currently verified'));

    save_setting('contact_email','dashboard@example.invalid');
    save_setting('phone','555-0100');
    save_setting('site_published','1');
    $_SERVER['HTTPS']='on';
    query('INSERT INTO '.table('projects').' (slug,title,category,summary,description,challenge,solution,deliverables,status,is_demo,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        ['dashboard-readiness','Synthetic client project','Web','Summary','Description','Challenge','Solution','Deliverables','published',0,$now,$now]);
    if(!touch(CWP_ROOT.'/install.php'))throw new RuntimeException('Cannot stage installer fixture');
    dashboard_ok('An installer still present keeps the removal task incomplete',
        !dashboard_checklist_complete(dashboard_render($owner),'Installer removed'));
    if(!unlink(CWP_ROOT.'/install.php'))throw new RuntimeException('Cannot remove installer fixture');
    $incomplete=dashboard_render($owner);
    dashboard_ok('Only the mismatched email transport remains incomplete',
        str_contains($incomplete,'aria-valuemax="10" aria-valuenow="9"')
        &&substr_count($incomplete,'class="readiness-row"')===10
        &&substr_count($incomplete,'<i class="done"')===9
        &&!dashboard_checklist_complete($incomplete,'Email transport test accepted')
        &&dashboard_checklist_href($incomplete,'Email transport test accepted','email')
        &&str_contains($incomplete,'<strong>Next:</strong> A saved delivery method is not enough'));
    save_setting('email_mode','smtp');
    $complete=dashboard_render($owner);
    dashboard_ok('All ten owner items complete without another next action or an inbox delivery claim',
        str_contains($complete,'aria-valuemax="10" aria-valuenow="10"')
        &&substr_count($complete,'<i class="done"')===10
        &&!str_contains($complete,'<strong>Next:</strong>')
        &&str_contains(dashboard_checklist_item($complete,'Email transport test accepted'),'Confirm receipt in the inbox separately.'));
    save_setting('email_configuration_generation',str_repeat('c',32));
    $stale=dashboard_render($owner);
    dashboard_ok('A new email configuration returns the checklist to nine complete items',
        str_contains($stale,'aria-valuemax="10" aria-valuenow="9"')
        &&!dashboard_checklist_complete($stale,'Email transport test accepted')
        &&str_contains($stale,'<strong>Next:</strong> A saved delivery method is not enough'));
}finally{
    try{
        db()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach($tables as $name)db()->exec('DROP TABLE IF EXISTS '.table($name));
        db()->exec('SET FOREIGN_KEY_CHECKS=1');
    }catch(Throwable){/* Preserve the original fixture failure. */}
}

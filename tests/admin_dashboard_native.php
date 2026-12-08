<?php
/** Native dashboard projection fixture; synthetic local records only. */
declare(strict_types=1);

if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test')exit(2);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require __DIR__.'/../site/database/schema/base.php';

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

$tables=['studio_versions','studio_invoices','studio_messages','studio_jobs','studio_clients','audit','leads','testimonials','services','projects','settings'];
try{
    db()->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach($tables as $name)db()->exec('DROP TABLE IF EXISTS '.table($name));
    db()->exec('SET FOREIGN_KEY_CHECKS=1');
    $schema=schema_statements('dashboardci_');
    foreach(['settings','projects','services','testimonials','leads','audit'] as $name)db()->exec($schema[$name]);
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

    log_event('email.test');
    log_event('email.configure','Transport smtp');
    $reconfigured=dashboard_render($actor);
    dashboard_ok('A later mail reconfiguration invalidates stale accepted-test readiness',str_contains($reconfigured,'Configured; test not retained'));
    log_event('email.test');
    $retested=dashboard_render($actor);
    dashboard_ok('A test accepted after the latest configuration restores readiness',str_contains($retested,'Accepted test retained'));
}finally{
    try{
        db()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach($tables as $name)db()->exec('DROP TABLE IF EXISTS '.table($name));
        db()->exec('SET FOREIGN_KEY_CHECKS=1');
    }catch(Throwable){/* Preserve the original fixture failure. */}
}

<?php
/** Disposable dashboard browser fixture. Never part of an installation package. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'
    ||getenv('CWP_TEST_DATABASE')!=='cwp_test'
    ||getenv('CWP_TEST_HOST')!=='127.0.0.1'
)exit(2);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require __DIR__.'/../site/database/schema/base.php';
$private=__DIR__.'/../test-runtime/private';
@mkdir($private.'/media',0700,true);
$config=[
    'site_url'=>'http://127.0.0.1:8091/existing',
    'storage'=>realpath($private),
    'key'=>str_repeat('synthetic-dashboard-key-',4),
    'db'=>[
        'host'=>'127.0.0.1',
        'port'=>(int)(getenv('CWP_TEST_PORT')?:3306),
        'name'=>'cwp_test',
        'user'=>getenv('CWP_TEST_USER'),
        'pass'=>getenv('CWP_TEST_PASSWORD'),
        'prefix'=>'ci_',
    ],
];
$GLOBALS['cwp_config']=$config;
if(all('SHOW TABLES'))throw new RuntimeException('Dashboard fixture requires an empty disposable database.');
foreach(schema_statements('ci_') as $sql)db()->exec($sql);
foreach(default_settings() as $key=>$value)save_setting($key,$value);
save_setting('email_mode','smtp');
save_setting('email_configuration_generation',str_repeat('b',32));
save_setting('staff_schema_version','1');
$now=gmdate('Y-m-d H:i:s');
foreach([
    [1,'Dashboard owner','owner@example.invalid','Synthetic owner passphrase 2026','owner',[]],
    [2,'Website administrator','website-staff@example.invalid','Synthetic staff browser passphrase','administrator',['website.manage']],
    [3,'Client administrator','client-staff@example.invalid','Synthetic staff browser passphrase','administrator',['clients.manage']],
] as [$id,$name,$email,$password,$role,$permissions]){
    query('INSERT INTO '.table('users').' (id,name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?,?)',[
        $id,$name,$email,password_hash($password,PASSWORD_DEFAULT),str_repeat((string)$id,32),$now,
    ]);
    query('INSERT INTO '.table('staff_profiles').' (user_id,role,enabled,permissions) VALUES (?,?,1,?)',[
        $id,$role,json_encode($permissions,JSON_THROW_ON_ERROR),
    ]);
}
query('INSERT INTO '.table('audit').' (user_id,action,detail,created_at) VALUES (1,?,?,?)',[
    'email.configure','Configuration '.str_repeat('b',32).'; transport smtp',$now,
]);
query('INSERT INTO '.table('audit').' (user_id,action,detail,created_at) VALUES (1,?,?,?)',[
    'email.test','Configuration '.str_repeat('a',32),$now,
]);
// Keep the supplied design concepts distinct from real client work.
foreach(default_projects() as $i=>$project){
    query('INSERT INTO '.table('projects')." (slug,title,category,summary,description,challenge,solution,deliverables,cover,status,is_demo,featured,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,'published',1,1,?,?,?)",[...$project,$i,$now,$now]);
}
foreach(default_services() as $i=>$service){
    query('INSERT INTO '.table('services').' (slug,title,summary,body,icon,sort_order) VALUES (?,?,?,?,?,?)',[...$service,$i]);
}
foreach([
    ['Reed & Finch','reeds@example.invalid','Website redesign','new'],
    ['Canal Street Books','books@example.invalid','Online bookstore','contacted'],
    ['Cypress Garden Studio','garden@example.invalid','Portfolio','new'],
] as $i=>[$name,$email,$service,$status]){
    query('INSERT INTO '.table('leads')." (reference,request_key,name,email,service,budget,timeline,message,consent,ip_hash,status,notes,created_at) VALUES (?,?,?,?,?,'Discuss','Next month',?,1,?,?,?,?)",[
        'DEMO-'.($i+1),hash('sha256',$email),$name,$email,$service,'Please send a project outline.',str_repeat('a',64),$status,'Private planning notes',$now,
    ]);
}
query('INSERT INTO '.table('studio_clients').' (name,email,auth_version,created_at) VALUES (?,?,?,?)',['Bayou Print Shop','print@example.invalid',str_repeat('b',32),$now]);
query('INSERT INTO '.table('studio_jobs').' (client_id,title,summary,milestones,created_at,updated_at) VALUES (1,?,?,?,?,?)',['Print shop website','Local print services','Review the new portfolio',$now,$now]);
query('INSERT INTO '.table('studio_versions')." (job_id,kind,version_no,title,body,decision,feedback,created_at) VALUES (1,'design',1,'Portfolio layout','Draft gallery','pending','',?)",[$now]);
file_put_contents(__DIR__.'/../test-runtime/config-fixture.php','<?php return '.var_export($config,true).';');
echo json_encode(['passed'=>true,'scope'=>'Synthetic loopback dashboard fixture only'],JSON_THROW_ON_ERROR).PHP_EOL;

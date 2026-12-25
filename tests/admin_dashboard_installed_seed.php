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
    [4,'Scheduling staff','request-staff@example.invalid','Synthetic staff browser passphrase','administrator',[]],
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
// Exercise real pagination, literal wildcard searches and long unbroken contact details.
for($n=1;$n<=31;$n++){
    $reference=sprintf('CWP-INQ-%03d',$n);
    $name=$n===31?'River & Finch':'Studio prospect '.$n;
    $email=$n===31?str_repeat('r',60).'@example.invalid':'prospect'.$n.'@example.invalid';
    query('INSERT INTO '.table('leads').' (reference,request_key,name,email,company,service,budget,timeline,message,consent,ip_hash,status,notes,notification_status,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[
        $reference,hash('sha256',$reference),$name,$email,$n===31?'River_100%=':'',
        'Website redesign','Flexible','Next month','Please review our portfolio.',1,
        str_repeat('a',64),'qualified','','not_configured',$now,
    ]);
}
file_put_contents(__DIR__.'/../test-runtime/config-fixture.php','<?php return '.var_export($config,true).';');
echo json_encode(['passed'=>true,'scope'=>'Synthetic loopback dashboard fixture only'],JSON_THROW_ON_ERROR).PHP_EOL;

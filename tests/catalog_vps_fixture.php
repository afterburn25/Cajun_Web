<?php
/** Set up only the dedicated, empty browser namespace in a disposable site copy. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test'||getenv('CWP_TEST_HOST')!=='127.0.0.1'
    ||getenv('CWP_TEST_USER')!=='cwp_test'||!ctype_digit((string)getenv('CWP_TEST_PORT')))exit(2);
define('CWP_BOOT',true);
require __DIR__.'/site/includes/bootstrap.php';
require CWP_CODE_ROOT.'/database/schema/base.php';
$cfg=require __DIR__.'/fixture.php';
if($cfg['db']['name']!=='cwp_test'||$cfg['db']['host']!=='127.0.0.1'
    ||$cfg['db']['user']!=='cwp_test'||(int)$cfg['db']['port']!==(int)getenv('CWP_TEST_PORT')
    ||$cfg['site_url']!=='http://127.0.0.1:8091/existing'||file_exists(__DIR__.'/site/config.php'))exit(2);
$prefix='vpsdraftci_';$cfg['db']['prefix']=$prefix;$GLOBALS['cwp_config']=$cfg;
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'GET'];
start_session();
if(all('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen($prefix),$prefix]))exit(2);
foreach(schema_statements($prefix) as $sql)db()->exec($sql);
foreach(default_settings() as $k=>$v)save_setting($k,$v);
foreach(['studio_schema_version'=>'2','catalog_schema_version'=>'1'] as $k=>$v)save_setting($k,$v);
query('INSERT INTO '.table('users').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
    ['Synthetic catalog owner','vps-owner@example.invalid',password_hash('Synthetic setup only',PASSWORD_DEFAULT),bin2hex(random_bytes(16)),gmdate('Y-m-d H:i:s')]);
staff_seed_owner(1);
$out=fopen(__DIR__.'/site/config.php','xb');
fwrite($out,'<?php return '.var_export($cfg,true).';');
fclose($out);

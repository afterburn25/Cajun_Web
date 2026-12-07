<?php
/** Native transactional evidence for administrator outbound-email configuration. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test'||getenv('CWP_TEST_HOST')!=='127.0.0.1')exit(2);
define('CWP_BOOT',true);require __DIR__.'/../site/includes/bootstrap.php';require __DIR__.'/../site/database/schema/base.php';
$GLOBALS['cwp_config']=require __DIR__.'/../test-runtime/config-fixture.php';$GLOBALS['cwp_config']['db']['prefix']='emailcfg_';
$private=__DIR__.'/../test-runtime/admin-email-configuration-private';if(!is_dir($private))mkdir($private,0700,true);$GLOBALS['cwp_config']['storage']=realpath($private);
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'POST','DOCUMENT_ROOT'=>realpath(__DIR__.'/../site')];start_session();
$checks=[];$complete=false;$action='native-test';$user=['id'=>1];require __DIR__.'/../site/admin/controllers/mail.php';
function emailcfg_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function emailcfg_settings():array{return all('SELECT name,value FROM '.table('settings').' ORDER BY name');}
function emailcfg_values(string $mode='smtp'):array{return ['email_mode'=>$mode,'smtp_host'=>'smtp.changed.example.invalid','smtp_port'=>'587','smtp_security'=>'tls','smtp_user'=>'synthetic-user','mail_from'=>'sender@example.invalid','notification_email'=>'owner@example.invalid'];}
function emailcfg_fail_audit():void{db()->exec("CREATE TRIGGER emailcfg_fail_configure BEFORE INSERT ON emailcfg_audit FOR EACH ROW BEGIN IF NEW.action='email.configure' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic email configure failure'; END IF; END");}
try{
    foreach(schema_statements('emailcfg_') as $sql)db()->exec($sql);
    foreach(default_settings() as $key=>$value)save_setting($key,$value);
    query('INSERT INTO '.table('users').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',['Synthetic owner','owner@example.invalid',password_hash('Synthetic owner passphrase',PASSWORD_DEFAULT),bin2hex(random_bytes(16)),gmdate('Y-m-d H:i:s')]);
    staff_seed_owner(1);$_SESSION=['uid'=>1];save_setting('email_mode','disabled');save_setting('smtp_host','smtp.original.example.invalid');save_setting('smtp_password',encrypt_secret('Original synthetic password'));save_setting('email_configuration_generation',str_repeat('0',32));
    query('INSERT INTO '.table('audit').' (user_id,action,detail,created_at) VALUES (1,?,?,?)',['email.test','Configuration '.str_repeat('0',32),gmdate('Y-m-d H:i:s')]);
    $before=emailcfg_settings();$beforeCipher=setting('smtp_password');emailcfg_fail_audit();$error=null;
    try{email_configuration_save(1,emailcfg_values(),'Replacement synthetic password',false);}catch(PDOException $e){$error=$e;}finally{db()->exec('DROP TRIGGER emailcfg_fail_configure');}
    emailcfg_ok('Required audit failure rolls back every setting and replacement credential',$error!==null&&str_contains($error->getMessage(),'synthetic email configure failure')&&emailcfg_settings()===$before&&setting('smtp_password')===$beforeCipher&&!db()->inTransaction());
    emailcfg_ok('Failed save records no configure audit and preserves earlier test evidence',(int)query("SELECT COUNT(*) FROM ".table('audit')." WHERE action='email.configure'")->fetchColumn()===0&&(int)query("SELECT COUNT(*) FROM ".table('audit')." WHERE action='email.test'")->fetchColumn()===1);
    emailcfg_fail_audit();$error=null;
    try{email_configuration_save(1,emailcfg_values(),'',true);}catch(PDOException $e){$error=$e;}finally{db()->exec('DROP TRIGGER emailcfg_fail_configure');}
    emailcfg_ok('Required audit failure also rolls back an explicit credential clear',$error!==null&&emailcfg_settings()===$before&&setting('smtp_password')===$beforeCipher&&!db()->inTransaction());
    email_configuration_save(1,emailcfg_values(),'Replacement synthetic password',false);$replacement=setting('smtp_password');$generation=setting('email_configuration_generation');
    emailcfg_ok('Successful save commits settings, protected credential, generation and one actor-bound audit',setting('email_mode')==='smtp'&&$replacement!==''&&$replacement!==$beforeCipher&&decrypt_secret($replacement)==='Replacement synthetic password'&&preg_match('/\A[a-f0-9]{32}\z/D',$generation)&&(int)query("SELECT COUNT(*) FROM ".table('audit')." WHERE action='email.configure' AND user_id=1 AND detail=?",['Configuration '.$generation.'; transport smtp'])->fetchColumn()===1);
    email_configuration_save(1,emailcfg_values('mail'),'',false);
    emailcfg_ok('Blank credential input preserves the existing protected value',setting('smtp_password')===$replacement&&setting('email_mode')==='mail');
    email_configuration_save(1,emailcfg_values('disabled'),'',true);
    emailcfg_ok('Explicit credential clear commits with its matching audit',setting('smtp_password')===''&&setting('email_mode')==='disabled'&&(int)query("SELECT COUNT(*) FROM ".table('audit')." WHERE action='email.configure'")->fetchColumn()===3);
    $testedGeneration=setting('email_configuration_generation');$transportCalls=0;$changed=false;
    try{email_configuration_test(1,function()use(&$transportCalls):string{$transportCalls++;email_configuration_save(1,emailcfg_values('smtp'),'',false);return 'accepted';});}catch(RuntimeException $e){$changed=str_contains($e->getMessage(),'changed while the test was running');}
    emailcfg_ok('Concurrent reconfiguration prevents old transport acceptance from satisfying the new generation',$changed&&$transportCalls===1&&setting('email_configuration_generation')!==$testedGeneration&&(int)query("SELECT COUNT(*) FROM ".table('audit')." WHERE action='email.test' AND detail LIKE 'Configuration %'")->fetchColumn()===1);
    $currentGeneration=setting('email_configuration_generation');email_configuration_test(1,function()use(&$transportCalls):string{$transportCalls++;return 'accepted';});
    emailcfg_ok('Current transport acceptance records only its exact configuration generation',$transportCalls===2&&(int)query("SELECT COUNT(*) FROM ".table('audit')." WHERE action='email.test' AND detail=?",['Configuration '.$currentGeneration])->fetchColumn()===1);
    $before=emailcfg_settings();$rejected=false;try{email_configuration_save(1,['email_mode'=>'smtp','unexpected'=>'value'],'',false);}catch(LogicException){$rejected=true;}emailcfg_ok('Save helper refuses an incomplete or expanded settings document before mutation',$rejected&&emailcfg_settings()===$before&&!db()->inTransaction());
    $rejected=false;try{email_configuration_audit(1,'smtp',str_repeat('a',32));}catch(LogicException){$rejected=true;}emailcfg_ok('Configuration audit cannot run outside its settings transaction',$rejected);
    $complete=true;
}catch(Throwable $e){$checks[]=['name'=>get_class($e).': '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine(),'passed'=>false];}
$complete=$complete&&!in_array(false,array_column($checks,'passed'),true);$out=__DIR__.'/../qa/admin-email-configuration-native.json';file_put_contents($out,json_encode(['passed'=>$complete,'source_sha'=>getenv('CWP_SOURCE_SHA'),'scope'=>'Disposable native database transaction and synthetic callbacks only; no mail transport or customer message','checks'=>$checks],JSON_PRETTY_PRINT)."\n");echo json_encode(['passed'=>$complete,'checks'=>count($checks),'failure'=>$complete?null:end($checks)])."\n";exit($complete?0:1);

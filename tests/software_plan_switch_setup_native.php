<?php
/** Installed migration authority and recovery, disposable local database only. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test'||getenv('CWP_TEST_HOST')!=='127.0.0.1'
    ||getenv('CWP_TEST_USER')!=='cwp_test'||!ctype_digit((string)getenv('CWP_TEST_PORT')))exit(2);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require CWP_CODE_ROOT.'/database/schema/base.php';
require_once CWP_CODE_ROOT.'/database/migrations/software_plan_switch_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
require_once __DIR__.'/current_owner_authority.php';

use CajunWebPro\Foundation\Software\PlanSwitch;
use CajunWebPro\Foundation\Software\PlanSwitchStore;

$cfg=require __DIR__.'/../test-runtime/config-fixture.php';
if($cfg['db']['name']!=='cwp_test'||$cfg['db']['host']!=='127.0.0.1'
    ||$cfg['db']['user']!=='cwp_test'||(int)$cfg['db']['port']!==(int)getenv('CWP_TEST_PORT'))exit(2);
$prefix='pssetupci_';$cfg['db']['prefix']=$prefix;$GLOBALS['cwp_config']=$cfg;
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'GET'];
start_session();
$checks=0;
function pss_ok(string $name,bool $ok):void{
    global $checks;if(!$ok)throw new RuntimeException('FAIL '.$name);
    $checks++;echo 'PASS '.$name.PHP_EOL;
}
function pss_session(int $id):void{
    $_SESSION=['uid'=>$id,'auth_version'=>str_repeat((string)$id,32),'login_at'=>time(),'last_activity'=>time()];
    $_GET=[];
}
function pss_refuse(string $name,callable $work,string $message):void{
    $before=cwp_test_authority_snapshot();$error=null;
    try{$work();}catch(Throwable $e){$error=$e;}
    pss_ok($name,$error instanceof RuntimeException||$error instanceof InvalidArgumentException);
    pss_ok($name.' exact refusal and retained state',$error->getMessage()===$message
        && !db()->inTransaction() && cwp_test_authority_snapshot()===$before);
}
$existing=all('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen($prefix),$prefix]);
if($existing!==[])throw new RuntimeException('Synthetic setup namespace must start absent.');
try{
    foreach(schema_statements($prefix) as $sql)db()->exec($sql);
    foreach(default_settings() as $k=>$v)save_setting($k,$v);
    foreach(['studio_schema_version'=>'2','catalog_schema_version'=>'1','license_schema_version'=>'3','license_invoice_cutover'=>'0','invoice_ledger_schema_version'=>'1'] as $k=>$v)save_setting($k,$v);
    foreach([1,2] as $id){
        query('INSERT INTO '.table('users').' (id,name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?,?)',
            [$id,'Synthetic setup actor '.$id,'ps-setup-'.$id.'@example.invalid',password_hash('Synthetic setup only',PASSWORD_DEFAULT),str_repeat((string)$id,32),gmdate('Y-m-d H:i:s')]);
    }
    staff_seed_owner(1);
    query('INSERT INTO '.table('staff_profiles')." (user_id,role,enabled,permissions) VALUES (2,'administrator',1,?)",
        [json_encode(['catalog.manage','clients.manage'],JSON_THROW_ON_ERROR)]);
    pss_session(1);
    software_commerce_prepare('');
    pss_ok('Fresh plan-switch setup is optional and not ready',!software_plan_switch_ready());
    pss_session(2);
    pss_refuse('Catalog administrator cannot prepare plan-switch storage',fn()=>software_plan_switch_prepare(),
        'Your account does not have access to this action.');
    pss_session(1);
    $revoked=false;
    try{cwp_test_owner_revoked(fn()=>software_plan_switch_prepare());}catch(RuntimeException $e){$revoked=true;}
    pss_ok('Revoked owner refusal preserves schema and records',$revoked);
    $store=new PlanSwitchStore(db(),$prefix);
    db()->exec($store->schema());
    pss_refuse('Unmarked existing storage is not adopted',fn()=>software_plan_switch_prepare(),
        'Unrecognized or populated plan switch storage; preserve and review it.');
    save_setting('software_plan_switch_pending','1');
    software_plan_switch_prepare();
    pss_ok('Interrupted empty storage resumes with exact ready markers',software_plan_switch_ready()
        && setting('software_plan_switch_version')==='1' && setting('software_plan_switch_pending')==='');
    $audit=(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.setup'])->fetchColumn();
    pss_ok('Successful preparation has one completion audit',$audit===1);
    $before=cwp_test_authority_snapshot();
    software_plan_switch_prepare();
    pss_ok('Repeated owner preparation is a no-op',cwp_test_authority_snapshot()===$before);
    db()->exec('ALTER TABLE '.table('software_plan_switches').' ADD COLUMN unexpected INT NULL');
    pss_ok('Drifted schema is not ready',!software_plan_switch_ready());
    pss_refuse('Established drifted storage is preserved',fn()=>software_plan_switch_prepare(),
        'Established plan switch storage is inconsistent; preserve and review it.');
    db()->exec('ALTER TABLE '.table('software_plan_switches').' DROP COLUMN unexpected');
    pss_ok('Restored schema returns to ready',software_plan_switch_ready());
    // Exercise a separate fresh setup after deleting only this empty synthetic table.
    db()->exec('DROP TABLE '.table('software_plan_switches'));
    save_setting('software_plan_switch_version','');save_setting('software_plan_switch_pending','');
    software_plan_switch_prepare();
    pss_ok('Fresh owner preparation creates exact storage and clears pending marker',software_plan_switch_ready());
    pss_ok('Fresh owner preparation records begin and completion',
        (int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.setup.begin'])->fetchColumn()===1
        &&(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.setup'])->fetchColumn()===2);
}finally{
    if(db()->inTransaction())db()->rollBack();
    db()->exec('SET FOREIGN_KEY_CHECKS=0');
    try{
        foreach(all('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen($prefix),$prefix]) as $row){
            $name=$row['TABLE_NAME'];if(!str_starts_with($name,$prefix)||!preg_match('/^[a-zA-Z0-9_]+$/D',$name))throw new RuntimeException('Unexpected synthetic table.');
            db()->exec('DROP TABLE '.chr(96).$name.chr(96));
        }
    }finally{db()->exec('SET FOREIGN_KEY_CHECKS=1');}
}
echo 'Installed software plan switch preparation: PASS '.$checks.' checks'.PHP_EOL;

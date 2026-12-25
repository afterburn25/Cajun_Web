<?php
/** Disposable SQL acceptance for the persisted inquiry pipeline. */
declare(strict_types=1);

if (PHP_SAPI!=='cli' || getenv('CWP_TEST_DATABASE')!=='cwp_test' || getenv('CWP_TEST_HOST')!=='127.0.0.1') exit(2);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require __DIR__.'/../site/database/schema/base.php';
require_once __DIR__.'/../site/app/marketing/pipeline.php';
$GLOBALS['cwp_config']=require __DIR__.'/../test-runtime/config-fixture.php';
$GLOBALS['cwp_config']['db']['prefix']='plci_';
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/admin/index.php','REQUEST_METHOD'=>'POST'];
start_session();

$checks=[];$password='Synthetic pipeline owner passphrase';
function pl_ok(string $name,bool $ok): void {global $checks;$checks[]=['name'=>$name,'passed'=>$ok];if(!$ok)throw new RuntimeException($name);}
function pl_deny(string $name,callable $work): void {try{$work();}catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException)throw $e;pl_ok($name,true);return;}pl_ok($name,false);}
function pl_actor(int $id=1): void {$user=one('SELECT * FROM '.table('users').' WHERE id=?',[$id]);$_SESSION=['uid'=>$id,'auth_version'=>$user['auth_version'],'login_at'=>time(),'last_activity'=>time()];$_GET=[];}
function pl_lead(string $name='Synthetic pipeline prospect'): int {$key=bin2hex(random_bytes(10));query('INSERT INTO '.table('leads')." (reference,request_key,name,email,service,budget,timeline,message,consent,ip_hash,status,notes,created_at) VALUES (?,?,?,?,?,'Agreed','Flexible','Synthetic pipeline goals',1,?,'new','Original notes',?)",[$key,hash('sha256',$key),$name,$key.'@example.invalid','Website project',str_repeat('0',64),gmdate('Y-m-d H:i:s')]);return (int)db()->lastInsertId();}
function pl_state(int $lead): array {return ['lead'=>one('SELECT status,notes FROM '.table('leads').' WHERE id=?',[$lead]),'follow'=>setting('growth_follow_'.$lead),'history'=>all('SELECT lead_id,from_stage,to_stage,actor_id FROM '.table('lead_stage_history').' WHERE lead_id=? ORDER BY id',[$lead])];}
function pl_parallel(int $lead,array $targets): array {
    db()->beginTransaction();one('SELECT id FROM '.table('leads').' WHERE id=? FOR UPDATE',[$lead]);$running=[];
    foreach($targets as $target){$pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'worker',(string)$lead,$target],[1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($process))throw new RuntimeException('Cannot start pipeline worker.');$running[]=[$process,$pipes,$target];}
    foreach($running as [$process,$pipes])pl_ok('Pipeline worker reaches held inquiry lock',fgets($pipes[1])==="ready\n");
    db()->commit();$results=[];
    foreach($running as [$process,$pipes,$target]){$output=trim(stream_get_contents($pipes[1]));$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);pl_ok('Concurrent pipeline worker exits cleanly',proc_close($process)===0&&$error==='');$results[]=$output;}
    sort($results);return $results;
}

if (($argv[1]??'')==='worker') {
    pl_actor();echo "ready\n";flush();
    try{pipeline_transition((int)$argv[2],(string)$argv[3],'Concurrent retained notes','2030-01-02');echo 'saved-'.$argv[3];}
    catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException)throw $e;echo 'rejected';}
    exit;
}

try {
    $prefix=config()['db']['prefix'];
    foreach(all('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen($prefix),$prefix]) as $entry){$name=(string)$entry['TABLE_NAME'];if(!preg_match('/^plci_[a-z_]+$/D',$name))throw new RuntimeException('Unsafe synthetic pipeline table.');db()->exec('SET FOREIGN_KEY_CHECKS=0');db()->exec('DROP TABLE `'.$name.'`');db()->exec('SET FOREIGN_KEY_CHECKS=1');}
    $schema=schema_statements($prefix);foreach(['settings','users','leads','audit'] as $name)db()->exec($schema[$name]);foreach(staff_schema($prefix) as $sql)db()->exec($sql);
    foreach(default_settings() as $key=>$value)if($key!=='pipeline_schema_version')save_setting($key,$value);
    for($id=1;$id<=3;$id++)query('INSERT INTO '.table('users').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',['Pipeline staff '.$id,'pipeline'.$id.'@example.invalid',password_hash($password,PASSWORD_DEFAULT),bin2hex(random_bytes(16)),gmdate('Y-m-d H:i:s')]);
    staff_seed_owner(1);query('INSERT INTO '.table('staff_profiles')." (user_id,role,enabled,permissions) VALUES (2,'administrator',1,?)",[json_encode(['website.manage'])]);query('INSERT INTO '.table('staff_profiles')." (user_id,role,enabled,permissions) VALUES (3,'administrator',1,?)",[json_encode(['clients.manage'])]);pl_actor();
    pl_ok('Canonical pipeline models have byte-exact shipping mirrors',hash_file('sha256',__DIR__.'/../foundation/pipeline/PipelineStage.php')===hash_file('sha256',CWP_CODE_ROOT.'/includes/foundation/pipeline/PipelineStage.php')&&hash_file('sha256',__DIR__.'/../foundation/pipeline/PipelineBoard.php')===hash_file('sha256',CWP_CODE_ROOT.'/includes/foundation/pipeline/PipelineBoard.php')&&hash_file('sha256',__DIR__.'/../foundation/pipeline/LeadRecord.php')===hash_file('sha256',CWP_CODE_ROOT.'/includes/foundation/pipeline/LeadRecord.php'));
    $lead=pl_lead();pipeline_transition($lead,'new','Updated before history','2030-01-01');pl_ok('Same-stage notes and follow-up remain available before optional history setup',one('SELECT notes FROM '.table('leads').' WHERE id=?',[$lead])['notes']==='Updated before history'&&setting('growth_follow_'.$lead)==='2030-01-01');
    $before=one('SELECT status,notes FROM '.table('leads').' WHERE id=?',[$lead]);pl_deny('Stage changes refuse to discard history before storage is ready',fn()=>pipeline_transition($lead,'contacted','Must roll back','2030-01-02'));pl_ok('Unprepared move refusal preserves inquiry and follow-up',one('SELECT status,notes FROM '.table('leads').' WHERE id=?',[$lead])===$before&&setting('growth_follow_'.$lead)==='2030-01-01');
    $_GET['support']='synthetic';pl_deny('Support context cannot prepare pipeline storage',fn()=>pipeline_migrate($password));unset($_GET['support']);pl_ok('Support refusal creates no marker or table',setting('pipeline_schema_version')===''&&!one('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$prefix.'lead_stage_history']));
    db()->exec(pipeline_schema($prefix)['lead_stage_history']);pl_deny('Unmarked existing history storage is never adopted',fn()=>pipeline_migrate($password));pl_ok('Unrecognized exact storage remains intact and unmarked',setting('pipeline_schema_version')===''&&(bool)one('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$prefix.'lead_stage_history']));db()->exec('DROP TABLE '.table('lead_stage_history'));
    save_setting('pipeline_schema_version','preparing-1');db()->exec(pipeline_schema($prefix)['lead_stage_history']);query('INSERT INTO '.table('lead_stage_history').' (lead_id,from_stage,to_stage,actor_id,created_at) VALUES (?,?,?,?,?)',[$lead,'new','contacted',1,gmdate('Y-m-d H:i:s')]);pl_deny('Interrupted populated history is preserved and refused',fn()=>pipeline_migrate($password));pl_ok('Populated interrupted row and marker are unchanged',setting('pipeline_schema_version')==='preparing-1'&&(int)query('SELECT COUNT(*) FROM '.table('lead_stage_history'))->fetchColumn()===1);query('DELETE FROM '.table('lead_stage_history'));pipeline_migrate($password);pl_ok('Exact empty interrupted storage resumes to current',pipeline_ready()&&pipeline_history($lead)===[]);
    db()->exec('ALTER TABLE '.table('lead_stage_history').' DROP INDEX history_recorded');pl_deny('Current migration refuses a missing required index',fn()=>pipeline_migrate($password));db()->exec('ALTER TABLE '.table('lead_stage_history').' ADD INDEX history_recorded(created_at)');pipeline_migrate($password);
    pl_deny('Illegal stage jump is refused from locked current state',fn()=>pipeline_transition($lead,'won','Illegal private note','2030-01-03'));pl_ok('Illegal jump leaves no fabricated history',pl_state($lead)['history']===[]);
    pipeline_transition($lead,'contacted','Private first note','2030-01-04');$state=pl_state($lead);pl_ok('Legal move stores exact source, target and current actor',count($state['history'])===1&&$state['history'][0]===['lead_id'=>$lead,'from_stage'=>'new','to_stage'=>'contacted','actor_id'=>1]&&$state['lead']['status']==='contacted');pl_ok('Stage history never duplicates private notes',!str_contains(json_encode($state['history'],JSON_THROW_ON_ERROR),'Private first note'));
    pipeline_transition($lead,'contacted','Same stage note','2030-01-05');pl_ok('Same-stage update creates no fake transition',count(pl_state($lead)['history'])===1&&pl_state($lead)['lead']['notes']==='Same stage note');
    $before=pl_state($lead);db()->exec('CREATE TRIGGER plci_history_fail BEFORE INSERT ON '.table('lead_stage_history')." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic history refusal'");try{pipeline_transition($lead,'qualified','Rollback note','2030-01-06');pl_ok('History write failure is not swallowed',false);}catch(PDOException){pl_ok('History write failure is not swallowed',true);}finally{db()->exec('DROP TRIGGER plci_history_fail');}pl_ok('History failure rolls back lead and follow-up atomically',pl_state($lead)===$before);
    pl_actor(3);pl_deny('Client-only staff cannot mutate inquiries',fn()=>pipeline_transition($lead,'qualified','Denied','2030-01-06'));pl_actor(2);$_GET['support']='synthetic';pl_deny('Support selector denies pipeline mutation',fn()=>pipeline_transition($lead,'qualified','Denied','2030-01-06'));unset($_GET['support']);$_SESSION['auth_version']='stale';pl_deny('Stale staff session denies pipeline mutation',fn()=>pipeline_transition($lead,'qualified','Denied','2030-01-06'));pl_actor();
    $race=pl_parallel($lead,['qualified','spam']);
    // The worker requests have committed independently of this process's settings cache.
    unset($GLOBALS['cwp_settings']);
    pl_actor();pl_ok('Concurrent incompatible moves accept only one locked source transition',$race===['rejected','saved-qualified']||$race===['rejected','saved-spam']);$state=pl_state($lead);pl_ok('Concurrent history remains an ordered legal path',count($state['history'])===2&&$state['history'][1]['from_stage']==='contacted'&&$state['history'][1]['to_stage']===$state['lead']['status']);
    try{query('DELETE FROM '.table('users').' WHERE id=1');pl_ok('History actor cannot be deleted',false);}catch(PDOException){pl_ok('History actor cannot be deleted',true);}pl_ok('Restricted actor remains attributed',(int)one('SELECT COUNT(*) AS total FROM '.table('users').' WHERE id=1')['total']===1);
    $unrelated=pl_lead('Unrelated pipeline prospect');$historyCount=(int)query('SELECT COUNT(*) FROM '.table('lead_stage_history').' WHERE lead_id=?',[$lead])->fetchColumn();pl_ok('Concurrent winner commits its follow-up before deletion',
        one('SELECT value FROM '.table('settings').' WHERE name=?',['growth_follow_'.$lead])['value']==='2030-01-02'
        && setting('growth_follow_'.$lead)==='2030-01-02');reviews_delete_lead($lead);pl_ok('Explicit inquiry deletion cascades only its stage history',$historyCount===2&&!one('SELECT id FROM '.table('leads').' WHERE id=?',[$lead])&&(int)query('SELECT COUNT(*) FROM '.table('lead_stage_history').' WHERE lead_id=?',[$lead])->fetchColumn()===0&&(bool)one('SELECT id FROM '.table('leads').' WHERE id=?',[$unrelated]));pl_ok('Explicit inquiry deletion removes orphan follow-up setting',
        setting('growth_follow_'.$lead)===''&&!one('SELECT value FROM '.table('settings').' WHERE name=?',['growth_follow_'.$lead]));
} catch(Throwable $e) {
    if(db()->inTransaction())db()->rollBack();$checks[]=['name'=>'Unexpected: '.$e->getMessage(),'passed'=>false];fwrite(STDERR,(string)$e."\n");
}
@mkdir(__DIR__.'/../qa',0700,true);$passed=!array_filter($checks,fn(array $check):bool=>!$check['passed']);file_put_contents(__DIR__.'/../qa/pipeline-native-results.json',json_encode(['passed'=>$passed,'php'=>PHP_VERSION,'database_version'=>isset($GLOBALS['cwp_db'])?query('SELECT VERSION()')->fetchColumn():'','scope'=>'Disposable synthetic inquiry, staff and history records only; no customer messages, payments, provider operations or deployment.','checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");echo count($checks).' native pipeline checks: '.($passed?'PASS':'FAIL')."\n";exit($passed?0:1);

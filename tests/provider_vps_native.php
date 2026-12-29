<?php
/** Disposable native database; shared reader with synthetic transport, never a provider account. */
declare(strict_types=1);


if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test'||getenv('CWP_TEST_HOST')!=='127.0.0.1'
    ||getenv('CWP_TEST_USER')!=='cwp_test'||!ctype_digit((string)getenv('CWP_TEST_PORT')))exit(2);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require __DIR__.'/../site/database/schema/base.php';
require __DIR__.'/../site/admin/controllers/providers.php';
use CajunWebPro\Foundation\Provider\{HttpTransport,ProviderCredential,TransportRequest,TransportResponse};
use CajunWebPro\Foundation\TwentyIInventory\{InventoryRead,InventorySnapshot};
use CajunWebPro\Foundation\TwentyIInventoryReader\InventoryReader;
$private=__DIR__.'/../test-runtime/provider-vps-private';@mkdir($private,0700,true);@mkdir(__DIR__.'/../qa',0700,true);
$GLOBALS['cwp_config']=['site_url'=>'http://127.0.0.1:8091/existing','storage'=>realpath($private),'key'=>str_repeat('synthetic-cloud-providers-',3),'db'=>['host'=>getenv('CWP_TEST_HOST')?:'127.0.0.1','port'=>(int)(getenv('CWP_TEST_PORT')?:33306),'name'=>'cwp_test','user'=>getenv('CWP_TEST_USER')?:'cwp_test','pass'=>getenv('CWP_TEST_PASSWORD')?:'local-ci-only','prefix'=>'pvsi_']];
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'GET'];$_SERVER['DOCUMENT_ROOT']=realpath(__DIR__.'/../site');start_session();
$checks=[];$password='Synthetic provider owner passphrase';$secret='SYNTHETIC_CLOUD_PROVIDER_KEY';$calls=0;$dnsCalls=0;$body='["provider-A","007","Provider_A"]';$status=200;
function cp_ok(string $name,bool $ok):void{global $checks;$checks[]=['name'=>$name,'passed'=>$ok];if(!$ok)throw new RuntimeException($name);}
function cp_deny(string $name,callable $fn):void{try{$fn();}catch(InvalidArgumentException|RuntimeException|LogicException $e){if($e instanceof PDOException)throw $e;cp_ok($name,true);return;}cp_ok($name,false);}
function cp_actor(int $id=1):void{$u=one('SELECT * FROM '.table('users').' WHERE id=?',[$id]);$_SESSION=['uid'=>$id,'auth_version'=>$u['auth_version'],'login_at'=>time(),'last_activity'=>time()];}
function cp_count(string $name):int{return(int)query('SELECT COUNT(*) FROM '.table($name))->fetchColumn();}
function cp_profile():string{global $password,$secret;return provider_settings_save('',0,'Cloud provider fixture',true,$secret,$password);}
/** Exercise the real cooldown without rewriting retained proof or production clocks. */
function cp_next():string{global $profile;$last=(int)query('SELECT MAX(started_epoch) FROM '.table('provider_refreshes').' WHERE profile_id=?',[$profile])->fetchColumn();$wait=$last+31-time();if($wait>0)sleep($wait);return $profile;}
function cp_dns():string{global $dnsCalls;++$dnsCalls;if(db()->inTransaction())throw new LogicException('DNS inside transaction');return '8.8.8.8';}
final class CpTransport implements HttpTransport{
    public function __construct(private $authorize){}
    public function send(TransportRequest $request):TransportResponse{
        global $calls,$body,$status,$expected,$secret;($this->authorize)();
        if(db()->inTransaction()||$request->url!==$expected||$request->headers!==['Authorization'=>'Bearer '.base64_encode($secret),'Accept'=>'application/json']||$request->method!=='GET'||$request->body!==null)throw new LogicException('Wrong VPS route');
        ++$calls;return new TransportResponse($status,[],$body);
    }
}
function cp_read(array $row,string $key,string $address,callable $authorize,string $operation):InventorySnapshot{
    global $secret;if($key!==$secret||$address!=='8.8.8.8')throw new LogicException('Wrong credential/address');
    return InventoryReader::read(new CpTransport($authorize),new ProviderCredential('twenty-i',$row['id'],function()use($authorize,$key){$authorize();return $key;}),$operation,0,time());
}
try{
    foreach(schema_statements('pvsi_') as $name=>$sql)if(!str_starts_with($name,'provider_'))db()->exec($sql);
    save_setting('studio_schema_version','2');foreach(default_settings() as $key=>$value)save_setting($key,$value);
    for($i=1;$i<=3;$i++)query('INSERT INTO '.table('users').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',['Provider staff '.$i,'providers'.$i.'@example.invalid',password_hash($password,PASSWORD_DEFAULT),bin2hex(random_bytes(16)),gmdate('Y-m-d H:i:s')]);
    staff_seed_owner(1);foreach([2=>'administrator',3=>'owner'] as $id=>$role)query('INSERT INTO '.table('staff_profiles').' (user_id,role,enabled,permissions) VALUES (?,?,1,?)',[$id,$role,json_encode(array_keys(staff_permissions()))]);
    cp_actor();provider_settings_migrate($password);provider_inventory_migrate($password);
    $fixed=new \CajunWebPro\Foundation\TwentyI\FixedHttpTransport('8.8.8.8',fn()=>null);
    $validate=new ReflectionMethod($fixed,'validate');
    $headers=['Authorization'=>'Bearer '.base64_encode('synthetic-key'),'Accept'=>'application/json'];
    $verify=fn($url,$payload=null)=>$validate->invoke($fixed,new TransportRequest('GET',$url,$headers,$payload,15.0));
    foreach(['vps','managed_vps'] as $path){
        $url='https://api.20i.com/'.$path;
        $verify($url);
        cp_deny('Reject body on '.$path,fn()=>$verify($url,'{}'));
        foreach(['/1/start','/1/stop','/1/vnc','/1','?x=1','/../package'] as $suffix)
            cp_deny('Reject '.$path.$suffix,fn()=>$verify($url.$suffix));
        cp_deny('Reject alternate host '.$path,fn()=>$verify('https://other.invalid/'.$path));
    }
    $profile=cp_profile();
    $refresh=fn(string $op)=>provider_inventory_refresh($profile,1,$password,'cp_dns','cp_read',$op);
    $regular=InventoryRead::VPS_LIST;$managed=InventoryRead::MANAGED_VPS_LIST;
    cp_deny('No implicit preparation',fn()=>$refresh($regular));
    cp_actor(2);
    cp_deny('Non-owner cannot prepare',fn()=>provider_vps_prepare($password));
    cp_actor();
    $_SESSION['auth_version']=str_repeat('0',32);
    cp_deny('Revoked owner cannot prepare',fn()=>provider_vps_prepare($password));
    cp_actor();
    cp_ok('Refused before DDL and network',!provider_vps_exists()&&!$calls&&!$dnsCalls);
    provider_vps_prepare($password);provider_vps_prepare($password);
    cp_ok('Repeated preparation',provider_vps_ready());
    cp_deny('Wrong revision',fn()=>provider_inventory_refresh($profile,2,$password,'cp_dns','cp_read',$regular));
    cp_deny('Unknown read',fn()=>$refresh('vps.start'));
    cp_actor(2);
    cp_deny('Staff read refused',fn()=>$refresh($regular));
    cp_actor();
    $_SESSION['auth_version']=str_repeat('0',32);
    cp_deny('Revoked owner cannot refresh',fn()=>$refresh($regular));
    cp_actor();
    cp_ok('No unapproved credential use',!$calls&&!$dnsCalls);
    $expected='https://api.20i.com/vps';
    $body='[{"id":317,"name":"never-save","password":"never-save"},{"id":317},{"id":null},{"id":"678"}]';
    cp_ok('Regular list is partial',$refresh($regular)==='partial'&&$calls===1);
    [$last,$saved,$ids,$matches]=provider_vps_view($profile,$regular);
    cp_ok('Numeric identities only',$matches&&$ids===[317,678]&&(int)$saved['skipped']===2&&$saved['coverage']==='unknown');
    cp_ok('Separate managed history',provider_vps_view($profile,$managed)===[null,null,[],false]);
    cp_deny('One shared cooldown',fn()=>$refresh($managed));
    cp_ok('Cooldown prevented transport',$calls===1);
    foreach(["UPDATE ".table('provider_observation_vps')." SET identifiers='[1,2]'",
        "UPDATE ".table('provider_refresh_results')." SET package_count=5",
        "DELETE FROM ".table('provider_observation_vps')] as $n=>$sql){
        db()->beginTransaction();
        try{db()->exec($sql);cp_deny('Reject damaged history '.$n,fn()=>provider_vps_view($profile,$regular));}
        finally{db()->rollBack();}
    }
    $expected='https://api.20i.com/managed_vps';
    $body='[{"id":901},{"id":724},{"id":null}]';
    cp_next();
    cp_ok('First managed observation is partial',$refresh($managed)==='partial'&&$calls===2);
    $comparison=['stale'];
    [, $prior,$priorIds]=provider_vps_view($profile,$managed,$comparison);
    cp_ok('One per operation is insufficient for comparison',$comparison===null&&$priorIds===[901,724]);
    $body='[{"id":317},{"id":901}]';
    cp_next();
    cp_ok('Managed list',$refresh($managed)==='complete'&&$calls===3);
    [, $current,$currentIds]=provider_vps_view($profile,$managed,$comparison);
    cp_ok('Same account managed observations retain uncertainty and both directions',
        $comparison===['previous_at'=>$prior['started_at'],'previous_skipped'=>1,'partial'=>true,
            'both'=>1,'later_only'=>[317],'earlier_only'=>[724]]);
    foreach(['profile_revision'=>2,'key_fingerprint'=>str_repeat('0',64),'profile_id'=>'another','operation'=>$regular] as $key=>$changed){
        cp_ok('Do not compare a different '.$key,provider_vps_compare($current,$currentIds,array_replace($prior,[$key=>$changed]),$priorIds)===null);
    }
    $reordered=provider_vps_compare($current,$currentIds,$prior,array_reverse($currentIds));
    cp_ok('List order is immaterial',$reordered['both']===2&&!$reordered['earlier_only']&&!$reordered['later_only']);
    $empty=provider_vps_compare($current,[],$prior,$priorIds);
    cp_ok('Empty later list preserves earlier observations',$empty['earlier_only']===$priorIds&&$empty['both']===0);
    db()->beginTransaction();
    try{
        query('UPDATE '.table('provider_observation_vps').' SET identifiers=? WHERE id=?',['[99,100]',$prior['id']]);
        cp_deny('Reject damaged comparison even with intact latest list',fn()=>provider_vps_view($profile,$managed));
    }finally{db()->rollBack();}
    cp_actor(2);
    cp_deny('Staff cannot compare VPS observations',fn()=>provider_vps_view($profile,$managed));
    cp_actor();
    cp_ok('Rendering and comparison make no requests',$calls===3);
    cp_ok('Managed history isolated',provider_vps_view($profile,$managed)[2]===[317,901]&&provider_vps_view($profile,$regular)[2]===[317,678]);
    $serialized=json_encode([all('SELECT * FROM '.table('provider_observation_vps')),all('SELECT * FROM '.table('provider_refresh_results')),all('SELECT * FROM '.table('audit'))]);
    cp_ok('No provider body or key retained',!str_contains($serialized,$secret)&&!str_contains($serialized,'never-save'));
    cp_ok('No cloud or hosting assignments',!cp_count('provider_observation_cloud')&&!cp_count('provider_observation_packages')&&!cp_count('provider_package_links'));
    $status=403;$body='never-save';
    cp_next();
    cp_ok('Authentication failure',$refresh($managed)==='unavailable'&&$calls===4);
    [$latest,$saved,$ids,$matches]=provider_vps_view($profile,$managed,$historical);
    cp_ok('Failed refresh preserves comparison as history only',!$matches&&$historical===$comparison);
    cp_ok('Retain earlier managed list',$ids===[317,901]&&$latest['reason']==='authentication'&&$latest['id']!==$saved['id']);
    provider_settings_save($profile,1,'Rotated account',true,'SYNTHETIC_REPLACEMENT_KEY',$password);
    cp_ok('Rotation marks both histories stale',!provider_vps_view($profile,$managed)[3]&&!provider_vps_view($profile,$regular)[3]);
    $report=['scope'=>'Disposable SQL and synthetic fixed transport. No live account access.','checks'=>$checks];
    file_put_contents(__DIR__.'/../qa/vps-native.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo count($checks)." VPS inventory checks passed\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n".$e->getTraceAsString()."\n");exit(1);}

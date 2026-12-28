<?php
/** Closed cancellation test. Actual cancellation and settings comparison, modeled SQL and no network. */
declare(strict_types=1);
namespace CancelProof;
use RuntimeException;
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);
$dir=__DIR__.'/../site/app/billing/';
require $dir.'authorize_net_contract.php';
function load_body(string $file,string $function,string $end):void{
    $source=file_get_contents($file);
    $start=strpos($source,'function '.$function.'(');
    if($start===false)throw new RuntimeException('Missing application function');
    $stop=$end===''?strlen($source):strpos($source,$end,$start);
    if($stop===false)throw new RuntimeException('Unexpected application boundary');
    eval('namespace CancelProof; use \RuntimeException;use \InvalidArgumentException;use \LogicException;use \Throwable;use \DateTimeImmutable;use \DateTimeZone;'.substr($source,$start,$stop-$start));
}
load_body($dir.'authorize_net_client.php','software_anet_execute','/** Shared transport');
load_body($dir.'software_subscription_cancel.php','software_subscription_cancel_locked','');
final class Tx {
    public bool $held=false;
    function inTransaction():bool{return $this->held;}
    function beginTransaction():void{$this->held=true;}
    function commit():void{$this->held=false;}
    function rollBack():void{$this->held=false;}
}
function db():Tx{return $GLOBALS['tx'];}
function support_current():bool{return false;}
function software_commerce_ready():bool{return true;}
function software_current_client(int $id):void{if($id!==2||!db()->inTransaction()||$GLOBALS['revoked'])throw new RuntimeException('Wrong client');}
function software_anet_settings():array{
    if($GLOBALS['scenario']==='unconfigured')throw new RuntimeException('Merchant setup detail');
    return $GLOBALS['cfg'];
}
function table(string $name):string{return $name;}
function one(string $sql,array $params):array{
    if(!db()->inTransaction()||!str_contains($sql,'FOR UPDATE')||!in_array($params,[[42,2,2],[7,42,2,2]],true)){
        throw new RuntimeException('Unexpected enrollment read');
    }
    return $GLOBALS['row'];
}
function query(string $sql,array $params):void{
    if(!db()->inTransaction()||!in_array($params,[['cancelling',7],['cancelled',7],['review',7,'cancelling']],true)){
        throw new RuntimeException('Unexpected mutation');
    }
    $GLOBALS['row']['status']=$params[0];
}
function license_audit(int $id,string $event,string $message):void{$GLOBALS['events'][]=$event;}
function report_error(\Throwable $e):string{$GLOBALS['diagnostic']=$e->getMessage();return 'ABCDEF12';}
function authorize_net_execute_configured(string $label,string $method,array $request,array $cfg):array{
    global $calls,$scenario,$profile,$row;
    $calls[]=$method;
    if(db()->inTransaction()||$row['status']!=='cancelling'||$cfg!==$GLOBALS['cfg']||$label!=='Software'
        ||$request['subscriptionId']!=='456')throw new RuntimeException('Wrong transport boundary');
    if($method==='ARBCancelSubscriptionRequest'){
        if($scenario==='lost')throw new RuntimeException('Lost reply');
        if($scenario!=='still_active')$profile['status']='canceled';
        if($scenario==='changed_after')$profile['paymentSchedule']['startDate']='2026-12-04';
        return ['messages'=>['resultCode'=>'Ok']];
    }
    if($method!=='ARBGetSubscriptionRequest'||$request['includeTransactions']!==false)throw new RuntimeException('Unexpected transport');
    if($scenario==='rotate')$GLOBALS['cfg']['login']='other';
    if($scenario==='rotate_key')$GLOBALS['cfg']['key']='replaced';
    if($scenario==='switch_mode')$GLOBALS['cfg']['mode']='sandbox';
    if($scenario==='lost_read')throw new RuntimeException('Read interrupted');
    if($scenario==='lost_confirmation'&&count($calls)===3)throw new RuntimeException('Confirmation interrupted');
    if($scenario==='revoked')$GLOBALS['revoked']=true;
    if($scenario==='order_drift')$row['billing_term']='year';
    if($scenario==='replacement')$row['gateway_subscription_id']='789';
    if($scenario==='consent_drift')$row['consented_at']='2026-12-02 00:00:00';
    if(count($calls)===3){
        if($scenario==='late_replacement')$row['gateway_subscription_id']='789';
        if($scenario==='late_merchant')$row['gateway_account_sha256']=str_repeat('a',64);
        if($scenario==='late_order')$row['order_created_at']='2026-12-02 00:00:00';
        if($scenario==='late_revocation')$GLOBALS['revoked']=true;
    }
    if($scenario==='race')$row['status']='review';
    return ['messages'=>['resultCode'=>'Ok'],'subscription'=>$profile];
}
$get='ARBGetSubscriptionRequest';$cancel='ARBCancelSubscriptionRequest';
$drift=['order_drift','replacement','consent_drift','late_replacement','late_merchant','late_order'];
$cases=[...$drift,'unconfigured','revoked','late_revocation','other_account','legacy','invalid_account','lost_read','lost_confirmation','rotate_key','switch_mode','suspended','wrong_invoice','wrong_amount','wrong_interval','wrong_start','wrong_id','wrong_mode','bad_term','expired','rotate','race',
    'already_canceled','lost','still_active','changed_after','monthly','annual','sandbox'];
foreach($cases as $scenario){
    $revoked=false;$events=[];$calls=[];$tx=new Tx();$diagnostic='';
    $cfg=['mode'=>$scenario==='sandbox'?'sandbox':'production','login'=>'test','key'=>'fixture'];
    $months=$scenario==='annual'?12:1;
    $row=['consented_at'=>'2026-12-01 00:00:00','order_created_at'=>'2026-12-01 00:00:00','id'=>7,'invoice_id'=>42,'client_id'=>2,'gateway_subscription_id'=>'456','amount_cents'=>1200,
        'billing_term'=>$months===12?'year':'month','interval_months'=>$months,'created_at'=>'2026-12-01 00:00:00',
        'status'=>in_array($scenario,['sandbox','wrong_mode'],true)?'sandbox_test':'active'];
    $row['gateway_account_sha256']=software_subscription_account($cfg);
    if($scenario==='unconfigured'){
        $before=$row;
        try{software_subscription_cancel(['id'=>2],42);throw new \LogicException('Unconfigured gateway allowed');}
        catch(RuntimeException $e){
            if($e->getMessage()!=='We could not confirm cancellation. Renewals may continue. Contact billing with reference ABCDEF12.'
                ||$diagnostic!=='Merchant setup detail'||$calls||$events||$tx->held||$row!==$before)throw $e;
        }
        continue;
    }
    if(in_array($scenario,['other_account','legacy','invalid_account'],true)){
        if($scenario==='other_account')$cfg['login']='another';
        if($scenario==='legacy')$row['gateway_account_sha256']=null;
        if($scenario==='invalid_account')$row['gateway_account_sha256']='broken';
        try{software_subscription_cancel(['id'=>2],42);throw new \LogicException('Account mismatch allowed');}
        catch(RuntimeException $e){
            if(!str_contains($e->getMessage(),'merchant account requires verification')||$calls||$tx->held||$row['status']!=='active')throw $e;
        }
        continue;
    }
    $profile=['name'=>'CajunWebPro software 42','order'=>['invoiceNumber'=>'CWP-42'],'amount'=>'12.00','status'=>'active',
        'paymentSchedule'=>['startDate'=>'2026-12-03','totalOccurrences'=>9999,'interval'=>['length'=>$months,'unit'=>'months']]];
    $expected=[$get];$state='review';
    switch($scenario){
        case 'wrong_invoice':$profile['order']['invoiceNumber']='CWP-43';break;
        case 'wrong_amount':$profile['amount']='12.01';break;
        case 'wrong_interval':$profile['paymentSchedule']['interval']['length']=12;break;
        case 'wrong_start':$profile['paymentSchedule']['startDate']='2026-12-09';break;
        case 'wrong_id':$profile['id']='789';break;
        case 'wrong_mode':$expected=[];break;
        case 'bad_term':$row['billing_term']='year';$expected=[];break;
        case 'expired':$profile['status']='expired';break;
        case 'already_canceled':$profile['status']='canceled';$state='cancelled';break;
        case 'lost':$expected=[$get,$cancel];break;
        case 'late_replacement':case 'late_merchant':case 'late_order':case 'lost_confirmation':case 'still_active':case 'changed_after':$expected=[$get,$cancel,$get];break;
        case 'suspended':$profile['status']='suspended';$expected=[$get,$cancel,$get];$state='cancelled';break;
        case 'late_revocation':case 'monthly':case 'annual':case 'sandbox':$expected=[$get,$cancel,$get];$state='cancelled';break;
    }
    $actual=software_subscription_cancel(['id'=>2],42);
    $stored=in_array($scenario,$drift,true)?'cancelling':$state;
    if($row['status']!==$stored||$events!==($state==='cancelled'?['subscription.cancel']:[])){
        throw new RuntimeException($scenario.' unexpected stored state or cancellation audit '.$diagnostic);
    }
    if($actual!==$state||$calls!==$expected||$tx->held)throw new RuntimeException($scenario.' '.$actual.' '.implode(',',$calls).' '.$diagnostic);
}
echo 'PASS '.count($cases)." cancellation contracts, closed transport\n";

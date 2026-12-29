<?php
/** Render the shipping inventory template with isolated rows and no provider traffic. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);
define('CWP_CODE_ROOT',sys_get_temp_dir().'/cwp-assign-'.bin2hex(random_bytes(10)));
set_error_handler(static function(int $n,string $message):never {throw new ErrorException($message,0,$n);});
function esc($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function badge($v){return esc($v);}
function admin_input(...$args){}
function admin_action($action){echo '<input name="action" value="'.esc($action).'">';}
function provider_inventory_ready(){return true;}
function provider_inventory_latest(){return provider_inventory_observation()+['reason'=>''];}
function provider_inventory_observation(){
    return ['id'=>'snapshot','started_at'=>'2026-12-01 12:00:00','profile_revision'=>2,'state'=>'complete','coverage'=>'observed','skipped'=>0];
}
function provider_inventory_packages(){
    return [['package_id'=>456,'name'=>'example.invalid','enabled'=>1,'created_at'=>'2026-11-20',
             'names'=>['example.invalid'],'package_labels'=>[],'stack_users'=>[]]];
}
function provider_inventory_clients(){
    ++$GLOBALS['clientReads'];
    return $GLOBALS['customers'];
}
function provider_inventory_links(){return [];}
function provider_inventory_domain_links(){return [];}
function provider_inventory_link_events(){return [];}
function provider_inventory_domain_link_events(){return [];}
function provider_inventory_history(){return [];}
function render_assignments(array $record):string{
    $profileId='profile';
    ob_start();
    try{
        require __DIR__.'/../site/admin/views/provider_workspace/services.php';
        return ob_get_contents();
    }finally{ob_end_clean();}
}
function verify_assignment(bool $pass,string $message):void{
    if(!$pass)throw new RuntimeException($message);
    echo "PASS $message\n";
}
$clientReads=0;
$customers=[['id'=>1,'name'=>'Explicit selection only','email'=>'first@example.invalid']];
$ready=['revision'=>2,'enabled'=>1,'has_credentials'=>true];
mkdir(CWP_CODE_ROOT.'/admin/views',0700,true);
$schedule=CWP_CODE_ROOT.'/admin/views/provider_schedule.php';
file_put_contents($schedule,'');
try{
    foreach(['paused'=>['enabled'=>0],'missing key'=>['has_credentials'=>false],'stale'=>['revision'=>3]] as $reason=>$override){
        $html=render_assignments($override+$ready);
        verify_assignment(str_contains($html,'Client assignments are paused.')&&str_contains($html,'example.invalid')
            &&!str_contains($html,'name="client_id"')&&!str_contains($html,'first@example.invalid')
            &&$clientReads===0,'Show inventory without loading customer choices for '.$reason);
    }
    $html=render_assignments($ready);
    verify_assignment($clientReads===1&&substr_count($html,'<select name="client_id" required><option value="">Choose a client</option>')===2
        &&substr_count($html,'first@example.invalid')===2,'Package and domain both require an explicit customer even with one active account');
    $customers=[];
    $html=render_assignments($ready);
    verify_assignment(str_contains($html,'No active client accounts')&&!str_contains($html,'name="client_id"'),'Explain missing active clients');
}finally{
    unlink($schedule);rmdir(CWP_CODE_ROOT.'/admin/views');rmdir(CWP_CODE_ROOT.'/admin');rmdir(CWP_CODE_ROOT);
}

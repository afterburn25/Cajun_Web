<?php
declare(strict_types=1);

$view=(string)file_get_contents(dirname(__DIR__).'/site/admin/views/provider_workspace/services.php');
$checks=[];
$check=static function(bool $condition,string $label) use (&$checks): void {
    if(!$condition){
        fwrite(STDERR,"FAIL: {$label}\n");
        exit(1);
    }
    $checks[]=$label;
};

$sectionStart=strpos($view,'<section id="provider-refresh-history"');
$sectionEnd=$sectionStart===false?false:strpos($view,'</section>',$sectionStart);
$section=($sectionStart!==false&&$sectionEnd!==false)?substr($view,$sectionStart,$sectionEnd-$sectionStart):'';
$timeMarkup=<<<'SOURCE'
<time datetime="<?=esc(str_replace(' ','T',$row['started_at']).'Z')?>">
SOURCE;

$check($sectionStart!==false&&$sectionEnd!==false,'saved refresh history has one named section');
$check(str_contains($section,'aria-labelledby="provider-refresh-history-title"')&&str_contains($section,'id="provider-refresh-history-title"'),'history section has a matching accessible heading');
$check(str_contains($section,'Results describe the recorded read, not current provider health.'),'visible copy distinguishes saved evidence from live health');
$check(str_contains($section,'<caption class="sr-only">Saved package inventory refresh history</caption>'),'history table has a descriptive caption');
$check(substr_count($section,'scope="col"')===5,'all five history columns are scoped');
foreach(['Started','Outcome','Saved result','Settings','Owner'] as $label){
    $check(str_contains($section,'data-label="'.$label.'"'),$label.' cells retain responsive labels');
}
$check(str_contains($section,'data-provider-refresh-history-row'),'history rows expose a stable installed-view marker');
$check(str_contains($view,'array_slice($history,0,20)')&&str_contains($view,'min(20,count($history))'),'history display remains bounded to twenty saved rows');
$check(str_contains($section,$timeMarkup),'saved UTC start time has machine-readable markup');
$check(str_contains($section,"badge(\$row['state'])"),'retained refresh state still uses the shared status badge');
$check(str_contains($section,"in_array(\$row['state'],['complete','partial'],true)"),'complete and partial results retain saved package counts');
$check(str_contains($section,"str_replace('_',' ',\$row['reason'])"),'non-success reason remains escaped and human-readable');
$check(str_contains($section,"(int)\$row['profile_revision']")&&str_contains($section,"esc(\$row['actor_name']??'Former owner')"),'settings revision and saved actor remain visible');
$check(substr_count($section,'#provider-refresh-history')===2,'both page controls return focus to refresh history');
$check(str_contains($section,"['section'=>'services','refresh_page'=>\$refreshPage-1]")&&str_contains($section,"['section'=>'services','refresh_page'=>\$refreshPage+1]"),'pagination retains the services workspace and adjacent pages');
$check(!str_contains($section,'<form')&&!str_contains($section,'admin_action(')&&!str_contains($section,'current_password'),'read-only history introduces no mutation or credential form');
$check(preg_match('/\b(?:curl_exec|stream_socket_client|provider_execute|shell_exec|ssh2_connect)\s*\(/',$section)===0,'history contains no provider transport shell or SSH execution');
$check(str_contains($view,"admin_action('provider_inventory_refresh')"),'existing explicit inventory refresh action remains present');
$check(str_contains($view,"require CWP_CODE_ROOT.'/admin/views/provider_schedule.php'"),'existing separate schedule view inclusion remains unchanged');

echo json_encode([
    'status'=>'passed',
    'checks'=>count($checks),
    'test'=>basename(__FILE__),
],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";

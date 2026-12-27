<?php
declare(strict_types=1);

$view=(string)file_get_contents(dirname(__DIR__).'/site/admin/views/service_observations.php');
$checks=[];
$check=static function(bool $condition,string $label) use (&$checks): void {
    if(!$condition){
        fwrite(STDERR,"FAIL: {$label}\n");
        exit(1);
    }
    $checks[]=$label;
};

$sectionStart=strpos($view,'<section data-service-observations-page');
$toolbar=strpos($view,'<div class="admin-toolbar">');
$renderer=strpos($view,'service_observations_admin_render();');
$sectionEnd=strrpos($view,'</section>');

$check(str_contains($view,"if(!defined('CWP_BOOT'))"),'direct view access guard remains installed');
$check(str_contains($view,"require_once CWP_CODE_ROOT.'/app/providers/service_observations_views.php'"),'established observation renderer remains the only required view dependency');
$check($sectionStart!==false&&$sectionEnd!==false,'observations page has one explicit section landmark');
$check(str_contains($view,'aria-labelledby="service-observations-page-title"')&&str_contains($view,'id="service-observations-page-title"'),'page landmark and visible heading are linked');
$check(str_contains($view,'<span class="eyebrow">HOSTING EVIDENCE</span>'),'visible page header identifies the evidence scope');
$check(str_contains($view,'Saved hosting observations'),'page has a concise visible title');
$check(str_contains($view,'without treating saved evidence as live service state'),'visible introduction distinguishes saved evidence from live state');
$check(str_contains($view,'href="#service-observations"')&&str_contains($view,'Review assignments'),'local action targets the established assignment-history section');
$check($sectionStart<$toolbar&&$toolbar<$renderer&&$renderer<$sectionEnd,'header and jump action precede the unchanged renderer inside the landmark');
$check(substr_count($view,'service_observations_admin_render();')===1,'established observation renderer executes exactly once');
$check(substr_count($view,'data-service-observations-page')===1,'page landmark marker is unique');
$check(!str_contains($view,'<form')&&!str_contains($view,'name="action"')&&!str_contains($view,'current_password'),'wrapper introduces no mutation or credential form');
$check(!str_contains($view,'$_GET')&&!str_contains($view,'$_POST')&&!str_contains($view,'query(')&&!str_contains($view,'all('),'wrapper reads no request or database state');
$check(!str_contains($view,'provider_settings_manager(')&&!str_contains($view,'staff_locked(')&&!str_contains($view,'support_'),'wrapper introduces no provider authorization or support behavior');
$check(preg_match('/\b(?:curl_exec|stream_socket_client|provider_execute|shell_exec|ssh2_connect)\s*\(/',$view)===0,'wrapper contains no provider transport shell or SSH execution');

echo json_encode([
    'status'=>'passed',
    'checks'=>count($checks),
    'test'=>basename(__FILE__),
],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";

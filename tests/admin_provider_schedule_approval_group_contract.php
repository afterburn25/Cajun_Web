<?php
declare(strict_types=1);

$view=(string)file_get_contents(dirname(__DIR__).'/site/admin/views/provider_schedule.php');
$checks=[];
$check=static function(bool $condition,string $label) use (&$checks): void {
    if(!$condition){
        fwrite(STDERR,"FAIL: {$label}\n");
        exit(1);
    }
    $checks[]=$label;
};

$formStart=strpos($view,'<form method="post" data-schedule-enable>');
$fieldsetStart=strpos($view,'<fieldset aria-describedby="schedule-approval-help">',$formStart===false?0:$formStart);
$legend=strpos($view,'<legend>Scheduled read approval</legend>',$fieldsetStart===false?0:$fieldsetStart);
$help=strpos($view,'<p class="hint" id="schedule-approval-help">',$legend===false?0:$legend);
$interval=strpos($view,'<select name="schedule_interval">',$help===false?0:$help);
$consent=strpos($view,"admin_check('schedule_reviewed'",$interval===false?0:$interval);
$fieldsetEnd=strpos($view,'</fieldset>',$consent===false?0:$consent);
$password=strpos($view,"admin_input('current_password'",$fieldsetEnd===false?0:$fieldsetEnd);
$button=strpos($view,'>Approve scheduled reads</button>',$password===false?0:$password);

$check($formStart!==false,'retained schedule approval form remains installed');
$check($fieldsetStart!==false&&$legend!==false&&$help!==false,'approval choices have a visible legend and linked description');
$check($formStart<$fieldsetStart&&$fieldsetStart<$legend&&$legend<$help,'approval group begins inside the retained form');
$check($help<$interval&&$interval<$consent&&$consent<$fieldsetEnd,'interval and explicit consent are inside one semantic group');
$check($fieldsetEnd<$password&&$password<$button,'owner reauthentication and submit action remain outside the choice group');
$check(substr_count($view,'aria-describedby="schedule-approval-help"')===1&&substr_count($view,'id="schedule-approval-help"')===1,'approval help relationship is unique');
$check(str_contains($view,'Saving approval does not run a provider request.'),'visible guidance distinguishes approval from provider execution');
$check(str_contains($view,"[900=>'Every 15 minutes',1800=>'Every 30 minutes',3600=>'Every hour',21600=>'Every 6 hours',86400=>'Every day']"),'all retained schedule intervals remain unchanged');
$check(str_contains($view,'I approve repeated read-only hosting list requests using this saved connection and my current owner access'),'explicit retained approval text remains unchanged');
foreach(['prepare','recover','enable','disable','run'] as $action){
    $check(str_contains($view,"admin_action('provider_inventory_schedule_{$action}')"),"provider_inventory_schedule_{$action} action remains present");
}
$check(str_contains($view,'name="schedule_sequence"')&&str_contains($view,'name="profile_id"')&&str_contains($view,'name="revision"'),'schedule identity and revision bindings remain present');
$check(preg_match('/\b(?:curl_exec|stream_socket_client|provider_execute|shell_exec|ssh2_connect)\s*\(/',$view)===0,'view contains no provider transport SSH or shell execution');
$check(substr_count($view,'<fieldset')===1&&substr_count($view,'</fieldset>')===1,'slice introduces exactly one balanced fieldset');

echo json_encode([
    'status'=>'passed',
    'checks'=>count($checks),
    'test'=>basename(__FILE__),
],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";

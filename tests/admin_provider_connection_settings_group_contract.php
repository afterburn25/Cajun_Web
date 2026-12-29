<?php
declare(strict_types=1);

define('CWP_BOOT',true);
function esc(mixed $value): string { return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function badge(string $value): string { return '<span>'.esc($value).'</span>'; }
function admin_action(string $action): void { echo '<input type="hidden" name="action" value="'.esc($action).'">'; }
function admin_input(string $name,string $label,mixed $value='',string $type='text',string $attributes=''): void {
    echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$attributes.'></label>';
}
function admin_check(string $name,string $label,mixed $checked=false): void { echo '<label><input name="'.esc($name).'" type="checkbox"'.($checked?' checked':'').'>'.esc($label).'</label>'; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="fixture">'; }
function provider_checks_history(string $profileId,int $page): array { return []; }
function provider_settings_history(string $profileId,int $page): array { return []; }
function provider_checks_message(string $code): string { return $code; }
function admin_url(string $route,array $parameters=[]): string { return '/admin/'.rawurlencode($route); }

function provider_connection_render(bool $hasSavedKey): string {
    $profileId='fixture-profile';
    $revision=$hasSavedKey?7:0;
    $values=['label'=>'Fixture connection','enabled'=>true];
    $record=$hasSavedKey?[
        'enabled'=>1,
        'revision'=>7,
        'has_credentials'=>true,
        'general_key'=>'FORBIDDEN-SAVED-KEY',
    ]:null;
    $_GET=[];
    ob_start();
    require dirname(__DIR__).'/site/admin/views/provider_workspace/connection.php';
    return (string)ob_get_clean();
}

$view=(string)file_get_contents(dirname(__DIR__).'/site/admin/views/provider_workspace/connection.php');
$checks=[];
$check=static function(bool $condition,string $label) use (&$checks): void {
    if(!$condition){
        fwrite(STDERR,"FAIL: {$label}\n");
        exit(1);
    }
    $checks[]=$label;
};

$formStart=strpos($view,'<form method="post" data-provider-editor>');
$fieldsetStart=strpos($view,'<fieldset aria-describedby="provider-connection-settings-help">',$formStart===false?0:$formStart);
$legend=strpos($view,'<legend>Connection settings to save</legend>',$fieldsetStart===false?0:$fieldsetStart);
$nameInput=strpos($view,"admin_input('label','Connection name'",$legend===false?0:$legend);
$keyInput=strpos($view,"admin_input('general_key'",$nameInput===false?0:$nameInput);
$checkInput=strpos($view,"admin_check('enabled'",$keyInput===false?0:$keyInput);
$fieldsetEnd=strpos($view,'</fieldset>',$checkInput===false?0:$checkInput);
$password=strpos($view,"admin_input('current_password'",$fieldsetEnd===false?0:$fieldsetEnd);
$submit=strpos($view,'>Save 20i settings</button>',$password===false?0:$password);
$unsafeDirectKey=<<<'SOURCE'
admin_input('general_key','General API key',$record
SOURCE;
$unsafeRenderedKey=<<<'SOURCE'
value="<?=esc($record['general_key']
SOURCE;
$requiredPassword=<<<'SOURCE'
'required autocomplete="current-password"'
SOURCE;

$check($formStart!==false,'retained provider settings editor remains installed');
$check($fieldsetStart!==false&&$legend!==false,'saved connection controls have a visible semantic group');
$check(str_contains($view,'aria-describedby="provider-connection-settings-help"')&&str_contains($view,'id="provider-connection-settings-help"'),'settings group has one linked description');
$check(str_contains($view,'enter the required General API key')&&str_contains($view,'A saved key value is never displayed.'),'visible guidance distinguishes first setup from saved-key replacement');
$check($formStart<$fieldsetStart&&$fieldsetStart<$legend&&$legend<$nameInput,'settings group begins inside the retained editor before its fields');
$check($nameInput<$keyInput&&$keyInput<$checkInput&&$checkInput<$fieldsetEnd,'name replacement-key and explicit-check controls remain in one group');
$check($fieldsetEnd<$password&&$password<$submit,'owner reauthentication and submit action remain outside the editable settings group');
$check(substr_count($view,'<fieldset')===1&&substr_count($view,'</fieldset>')===1,'slice introduces exactly one balanced fieldset');
$check(str_contains($view,"admin_action('provider_settings_save')"),'settings save retains the admin CSRF action helper');
$check(str_contains($view,'name="profile_id"')&&str_contains($view,'name="revision"'),'profile and optimistic revision bindings remain installed');
$check(str_contains($view,"?'Replacement General API key (blank keeps saved key)':'General API key','','password'"),'key input remains an empty password replacement field');
$check(!str_contains($view,$unsafeDirectKey)&&!str_contains($view,$unsafeRenderedKey),'saved key bytes are never rendered into the form');
$check(str_contains($view,'It is never shown again or refilled after an error.'),'existing credential non-display warning remains visible');
$check(str_contains($view,$requiredPassword),'owner reauthentication remains required');
$fresh=provider_connection_render(false);
$saved=provider_connection_render(true);
$check(str_contains($fresh,'enter the required General API key')&&!str_contains($fresh,'optionally replace its General API key'),'first setup says the General API key is required rather than optional');
$check(str_contains($fresh,'>General API key<input')&&preg_match('/<input[^>]*name="general_key"[^>]*\brequired\b/',$fresh)===1,'first setup renders the required General API key field');
$check(str_contains($saved,'optionally replace its General API key')&&!str_contains($saved,'enter the required General API key'),'saved-key setup alone offers optional replacement');
$check(str_contains($saved,'Replacement General API key (blank keeps saved key)')&&preg_match('/<input[^>]*name="general_key"[^>]*\brequired\b/',$saved)===0,'saved-key replacement stays blank and optional');
$check(!str_contains($fresh,'FORBIDDEN-SAVED-KEY')&&!str_contains($saved,'FORBIDDEN-SAVED-KEY'),'neither state renders stored credential bytes');
foreach(['provider_settings_check','provider_settings_disable','provider_settings_enable','provider_settings_clear'] as $action){
    $check(str_contains($view,$action),"{$action} control remains present");
}
$check(preg_match('/\b(?:curl_exec|stream_socket_client|provider_execute|shell_exec|ssh2_connect)\s*\(/',$view)===0,'view contains no provider transport shell or SSH execution');

echo json_encode([
    'status'=>'passed',
    'checks'=>count($checks),
    'test'=>basename(__FILE__),
],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";

<?php
declare(strict_types=1);

$view=(string)file_get_contents(dirname(__DIR__).'/site/admin/views/studio/clients.php');
$checks=[];
$check=static function(bool $condition,string $label) use (&$checks): void {
    if(!$condition){
        fwrite(STDERR,"FAIL: {$label}\n");
        exit(1);
    }
    $checks[]=$label;
};

$existingLegend=<<<'SOURCE'
echo '<fieldset><legend>Permissions for '.esc($ct['name']).'</legend>';
SOURCE;
$newLegend=<<<'SOURCE'
echo '<fieldset><legend>New contact permissions for '.esc($c['name']).'</legend>';
SOURCE;

$check(substr_count($view,"echo '<fieldset><legend>")===2,'both contact permission groups render fieldsets');
$check(substr_count($view,"echo '</fieldset>';admin_check('enabled'")===2,'each permission group closes before the separate enabled control');
$check(str_contains($view,$existingLegend),'saved contact permission legend includes the escaped contact name');
$check(str_contains($view,$newLegend),'new contact permission legend includes the escaped client name');
$check(!str_contains($view,"Permissions for '.\$ct['name']"),'saved contact names never enter legends unescaped');
$check(!str_contains($view,"permissions for '.\$c['name']"),'client names never enter new-contact legends unescaped');
$check(substr_count($view,'foreach(contact_permissions()')===2,'both retained permission option loops remain present');
$check(str_contains($view,"in_array(\$perm,\$ctPerms,true),\$perm"),'saved contact permissions retain their selected-state binding');
$check(str_contains($view,"admin_check('perms[]',\$label,false,\$perm)"),'new contact permissions remain initially unselected');
foreach(['studio_contact','studio_contact_invite'] as $action){
    $check(str_contains($view,"admin_action('{$action}')"),"{$action} remains protected by the retained admin action helper");
}
$check(str_contains($view,"studio_hidden('expected',\$ct['auth_version'])"),'saved contact optimistic authorization token remains bound');
$check(str_contains($view,"studio_hidden('client_id',\$c['id'])"),'new contacts remain bound to the current client');
$check(!str_contains($view,'<script'),'view introduces no client-side behavior dependency');

echo json_encode([
    'status'=>'passed',
    'checks'=>count($checks),
    'test'=>basename(__FILE__),
],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";

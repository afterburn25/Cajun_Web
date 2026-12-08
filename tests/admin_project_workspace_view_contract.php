<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$view=(string)file_get_contents($root.'/site/admin/views/studio/job.php');
$controller=(string)file_get_contents($root.'/site/admin/controllers/studio.php');
$router=(string)file_get_contents($root.'/site/admin/controllers/router.php');

$checks=[];
$check=static function(bool $ok,string $label) use (&$checks): void {
    if(!$ok){
        fwrite(STDERR,"FAIL: {$label}\n");
        exit(1);
    }
    $checks[]=$label;
};

$check(str_contains($router,"\$view==='studio-job'"),'project route retains private no-store handling');
foreach(['data-project-header','data-project-summary','data-project-editor','data-project-versions','data-project-conversation','data-project-invoices'] as $landmark){
    $check(str_contains($view,$landmark),"installed view exposes {$landmark}");
}
$check(str_contains($view,'role="group" aria-label="Project record totals"'),'record totals have a named group landmark');
$check(substr_count($view,'class="metric"')===4,'summary presents exactly four record totals');
$check(str_contains($view,"SELECT id,name,active FROM "),'client summary reads only required client fields');
$check(!str_contains($view,'SELECT id,name,email,active FROM '),'client email is not read for the project summary');
foreach(['studio_versions','studio_messages','studio_files','studio_invoices'] as $table){
    $check(str_contains($view,"SELECT COUNT(*) AS n FROM '.table('{$table}').' WHERE job_id=?"),"{$table} total is project-scoped");
}
$check(str_contains($view,"admin_url('studio-clients')"),'back link uses the retained client workspace route');
$check(str_contains($view,"admin_url('deliveries',['job_id'=>\$id])"),'deliveries action remains project-scoped');
$check(str_contains($view,"esc(\$j['title'])")&&str_contains($view,"badge((string)\$j['stage'])"),'project title is escaped and stage uses the shared badge');
$check(str_contains($view,"require CWP_CODE_ROOT.'/admin/views/studio/private_notes.php'"),'private staff notes remain installed');
$check(str_contains($view,"staff_can('payments.manage')"),'payment administration remains permission-gated');
foreach(['studio_job','studio_publish','studio_message','studio_upload','studio_invoice','studio_paid'] as $action){
    $check(str_contains($view,"admin_action('{$action}')"),"{$action} form retains CSRF action binding");
}
$check(substr_count($view,'<form ')===substr_count($view,'admin_action('),'every project form retains an admin action token');
$check(str_contains($view,'No card charging or recurring billing is enabled.'),'view does not claim live charging capability');
$check(str_contains($view,'I independently verified that payment was received.'),'manual payment recording retains explicit verification');
$check(str_contains($controller,'Project ownership cannot be transferred through this form.'),'controller retains project ownership-transfer guard');

echo json_encode([
    'status'=>'passed',
    'checks'=>count($checks),
    'test'=>basename(__FILE__),
],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";

<?php
/** Portable source contract for the read-only operational dashboard slice. */
declare(strict_types=1);

$root=dirname(__DIR__);
$view=file_get_contents($root.'/site/admin/views/dashboard.php');
if($view===false)throw new RuntimeException('Dashboard source is unavailable.');
$checks=[];
$ok=static function(bool $condition,string $name)use(&$checks):void{
    if(!$condition)throw new RuntimeException('FAIL '.$name);
    $checks[]=$name;echo 'PASS '.$name.PHP_EOL;
};

$ok(str_contains($view,"staff_can('clients.manage',\$user)")
    &&str_contains($view,"staff_can('catalog.manage',\$user)")
    &&str_contains($view,"staff_can('payments.manage',\$user)")
    &&str_contains($view,"staff_can('staff.manage',\$user)"),
    'Operational projections are explicitly scoped to current staff permissions');
$clientsGuard=strpos($view,'if($canReadStudio){');
$clientQuery=strpos($view,"table('studio_clients')");
$ownerGuard=strpos($view,'if($isOwner){');
$ownerChecklist=strpos($view,"['Email transport test accepted'");
$ok($clientsGuard!==false&&$clientQuery!==false&&$clientsGuard<$clientQuery
    &&$ownerGuard!==false&&$ownerChecklist!==false&&$ownerGuard<$ownerChecklist,
    'Prepared client storage and owner-only evidence are not queried or rendered outside their authority boundaries');
$ok(str_contains($view,"stage IN ('discovery','design','development','review','care')")
    &&str_contains($view,"status='issued'")
    &&str_contains($view,"v.decision='pending'")
    &&str_contains($view,'newer.version_no>v.version_no')
    &&str_contains($view,'invite_expires<?'),
    'Dashboard tasks derive from retained project, invoice, latest-review and invitation state');
$ok(str_contains($view,"status='published' AND is_demo=0")
    &&str_contains($view,"t.action='email.test'")
    &&str_contains($view,"c.action='email.configure'")
    &&str_contains($view,'t.id>COALESCE')
    &&str_contains($view,"['validation']??'')==='authenticated'")
    &&str_contains($view,"result='verified'")
    &&str_contains($view,"r.state='verified'")
    &&str_contains($view,"r.result_code='connected'"),
    'Setup completion requires concrete content, transport, payment, backup and provider evidence');
$ok(str_contains($view,"setting('software_commerce_version')==='3'")
    &&str_contains($view,"table('software_product_policies')")
    &&str_contains($view,'at least one retained product policy'),
    'Software checklist distinguishes prepared storage from an actual retained catalog policy');
$ok(str_contains($view,'information_schema.tables')
    &&str_contains($view,"preg_match('/^[a-z_]+$/D',\$name)")
    &&str_contains($view,"ORDER BY id LIMIT 25")
    &&str_contains($view,'latest.profile_id=p.id')
    &&str_contains($view,'tied.started_epoch=c.started_epoch')
    &&!str_contains($view,'provider_checks_current_success('),
    'Optional setup probes validate finite table identities and use one bounded current-provider projection');
$ok(str_contains($view,'$studioReady=studio_ready();')
    &&str_contains($view,'$canReadStudio=$canClients&&$studioReady;')
    &&!str_contains($view,'report_error($error)'),
    'Pre-migration workspace reads are gated and unavailable optional evidence stays quiet');
$ok(str_contains($view,'aria-label="Website totals"')
    &&str_contains($view,'aria-labelledby="attention-title"')
    &&str_contains($view,'aria-labelledby="setup-title"')
    &&str_contains($view,'<span class="sr-only">'),
    'Operational totals, attention tasks and checklist state have accessible labels');
$ok(str_contains($view,'No immediate tasks in your accessible workspace.')
    &&str_contains($view,'This checklist reads retained application evidence.')
    &&str_contains($view,'it does not enable production charging.'),
    'Empty and help text state the read-only and production boundaries accurately');
$ok(!preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i',$view)
    &&!str_contains($view,'admin_action(')
    &&!str_contains($view,'send_message(')
    &&!str_contains($view,'authorize_')
    &&!str_contains($view,'provider_gateway'),
    'Dashboard slice performs no mutation, message, gateway or provider operation');
$ok(!str_contains($view,'SELECT credentials')&&!str_contains($view,'password_hash')
    &&!str_contains($view,'license_key')&&!str_contains($view,'private_note'),
    'Dashboard selects or renders no credential, license-key or private billing fields');

echo json_encode(['passed'=>true,'count'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;

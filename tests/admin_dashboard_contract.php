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
    &&str_contains($view,"staff_can('staff.manage',\$user)")
    &&str_contains($view,'$emailAccepted=$isOwner&&')
    &&str_contains($view,'<?php if($isOwner):?><div><dt>Email transport</dt>'),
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
    &&str_contains($view,'$invitationCutoff=time();')
    &&substr_count($view,'[$invitationCutoff]')===2
    &&str_contains($view,'invite_expires>=?')
    &&str_contains($view,'invite_expires<?')
    &&!str_contains($view,'[time()]'),
    'Dashboard tasks derive from retained project, invoice, latest-review and invitation state');
$ok(str_contains($view,"status='published' AND is_demo=0")
    &&str_contains($view,"action='email.test' AND detail=?")
    &&str_contains($view,"action='email.configure' AND detail=?")
    &&str_contains($view,"setting('email_configuration_generation','')")
    &&str_contains($view,"'Configuration '.\$generation.'; transport '.\$emailMode")
    &&str_contains($view,"(int)(\$evidence['test_id']??0)>\$configured")
    &&str_contains($view,"['validation']??'')==='authenticated'")
    &&str_contains($view,"result='verified'")
    &&str_contains($view,"r.state='verified'")
    &&str_contains($view,"r.result_code='connected'"),
    'Setup completion requires concrete content, transport, payment, backup and provider evidence');
$ok(str_contains($view,'function admin_dashboard_software_graph_complete')
    &&str_contains($view,'function admin_dashboard_software_catalog_status')
    &&str_contains($view,'software_commerce_ready()')
    &&str_contains($view,'software_product_model_ready()')
    &&str_contains($view,'software_product_model_group_record($id)')
    &&str_contains($view,"ORDER BY id DESC LIMIT 26")
    &&str_contains($view,'$more=count($groups)>25;$groups=array_slice($groups,0,25)')
    &&str_contains($view,"\$work=['groups'=>0,'graph_items'=>0,'policies'=>0,'capped'=>false]")
    &&str_contains($view,"if(\$graphItems>1000-\$work['graph_items'])")
    &&str_contains($view,"if(\$work['policies']>=150)")
    &&str_contains($view,'$policyGraphRows=[]')
    &&str_contains($view,'software_product_policy_read((int)$offer[\'product_id\'],$policyGraphRows)')
    &&str_contains($view,"if(count(\$policyGraphRows)>=500){\$work['capped']=true;return false;}")
    &&str_contains($view,"if(\$work['capped'])break")
    &&str_contains($view,"['once','month','year']")
    &&str_contains($view,"isset(\$terms['once'],\$terms['month'],\$terms['year'])")
    &&str_contains($view,"if((\$edition['status']??null)==='retired')continue")
    &&str_contains($view,"count(\$edition['offers'])!==3")
    &&str_contains($view,"in_array(\$release['status']??null,['draft','published'],true)")
    &&str_contains($view,"(\$package['package_kind']??null)==='full'")
    &&str_contains($view,"\$release['full_asset_id']")
    &&!str_contains($view,'software_product_policy((int)$offer[\'product_id\'])')
    &&str_contains($view,'Software licensing catalog created')
    &&str_contains($view,'one-time, monthly and annual offers')
    &&str_contains($view,'Readiness remains incomplete; review the full catalog here.'),
    'Software checklist requires a globally bounded complete normalized generic product graph and truthful cap guidance');
$ok(str_contains($view,'information_schema.tables')
    &&str_contains($view,"preg_match('/^[a-z_]+$/D',\$name)")
    &&str_contains($view,'SELECT p.id FROM \'.table(\'provider_profiles\')." p JOIN "')
    &&!str_contains($view,"ORDER BY id LIMIT 25")
    &&str_contains($view,'latest.profile_id=p.id')
    &&str_contains($view,'tied.started_epoch=c.started_epoch')
    &&!str_contains($view,'provider_checks_current_success('),
    'Optional setup probes validate finite table identities and use one result-bounded indexed current-provider projection');
$ok(str_contains($view,'$studioReady=studio_ready();')
    &&str_contains($view,'$canReadStudio=$canClients&&$studioReady;')
    &&!str_contains($view,'report_error($error)'),
    'Pre-migration workspace reads are gated and unavailable optional evidence stays quiet');
$ok(str_contains($view,'aria-label="Website totals"')
    &&str_contains($view,'aria-labelledby="attention-title"')
    &&str_contains($view,'aria-labelledby="setup-title"')
    &&str_contains($view,'<span class="sr-only">')
    &&str_contains($view,'role="progressbar"')
    &&str_contains($view,'<strong>Next:</strong>'),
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
    &&!str_contains($view,'license_key')&&!str_contains($view,'private_note')
    &&!str_contains($view,'SELECT *')
    &&str_contains($view,"SELECT id,name,service,status,created_at FROM '.table('leads')")
    &&str_contains($view,"SELECT id,title,cover,media_id,status,is_demo FROM '.table('projects')"),
    'Dashboard uses bounded projections and selects no credential, license-key or private billing fields');

$browserCases=file_get_contents($root.'/tests/admin_dashboard_cases.py');
$installedBrowser=file_get_contents($root.'/tests/admin_dashboard_installed.py');
$installedSeed=file_get_contents($root.'/tests/admin_dashboard_installed_seed.php');
if($browserCases===false||$installedBrowser===false||$installedSeed===false)throw new RuntimeException('Dashboard browser contract is unavailable.');
$ok(str_contains($browserCases,"(1440, 1000, 'Desktop')")
    &&str_contains($browserCases,"(1024, 768, 'Tablet')")
    &&str_contains($browserCases,"(390, 844, 'Mobile')")
    &&str_contains($browserCases,"(320, 800, 'Narrow')")
    &&str_contains($browserCases,'Anonymous dashboard request is redirected')
    &&str_contains($browserCases,'Website-only staff receive the routed dashboard')
    &&str_contains($browserCases,'Client-only staff are redirected from the dashboard to their authorized client workspace')
    &&str_contains($browserCases,"'Email transport' not in website_page.text")
    &&str_contains($browserCases,'performs no cross-origin request')
    &&str_contains($browserCases,'JavaScript dashboard and passive same-origin loads leave retained evidence unchanged')
    &&str_contains($browserCases,"'activity_reads':")
    &&str_contains($browserCases,"'mail_notice_states':")
    &&str_contains($browserCases,'at least 44 CSS pixels'),
    'Dashboard browser slice cannot omit routed authority, four viewports, target size or passive-network evidence');
$ok(str_contains($installedBrowser,'from admin_dashboard_cases import run_browser')
    &&str_contains($installedBrowser,"shutil.copytree(ROOT / 'site', INSTALLED)")
    &&str_contains($installedBrowser,"[php, '-S', '127.0.0.1:8091'")
    &&str_contains($installedBrowser,"'transport': 'real loopback HTTP, exact installed application source, native database, Chromium'")
    &&str_contains($installedSeed,"getenv('CWP_TEST_DATABASE')!=='cwp_test'")
    &&str_contains($installedSeed,"'scope'=>'Synthetic loopback dashboard fixture only'")
    &&str_contains($browserCases,"'Admin-Dashboard-' + label + '.png'")
    &&str_contains($browserCases,"'admin-dashboard-browser-results.json'")
    &&str_contains($installedBrowser,"'installed-results.json'"),
    'Dedicated installed harness preserves synthetic scope, screenshots and read-only results');

echo json_encode(['passed'=>true,'count'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;

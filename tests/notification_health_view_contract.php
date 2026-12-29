<?php
/** Offline contract for administration-only notification freshness and System health presentation. */
declare(strict_types=1);

// Ubuntu packages tokenizer as a shared PHP module. The pinned minimal
// CLI job disables ini files. Load only that module from PHP's own directory.
if (PHP_SAPI === 'cli' && PHP_OS_FAMILY === 'Linux' && php_ini_loaded_file() === false
    && !extension_loaded('tokenizer') && function_exists('dl')) {
    dl('tokenizer.so');
}
if (!extension_loaded('tokenizer') || !function_exists('token_get_all')) {
    throw new RuntimeException('Notification health checks require the PHP tokenizer extension.');
}

function health_contract_function_body(string $source,string $name):?string{
    $tokens=token_get_all($source);$seeking=false;$found=false;$opened=false;$depth=0;$body='';
    foreach($tokens as $token){
        if(!$found){
            if(is_array($token)&&$token[0]===T_FUNCTION){$seeking=true;continue;}
            if($seeking&&is_array($token)&&$token[0]===T_STRING){$found=$token[1]===$name;$seeking=false;}
            continue;
        }
        $text=is_array($token)?$token[1]:$token;
        if(!$opened){if($text==='{'){$opened=true;$depth=1;}continue;}
        if($text==='{')$depth++;
        elseif($text==='}'&&--$depth===0)return $body;
        $body.=$text;
    }
    return null;
}
function health_contract_router_boot_bound(string $source):bool{
    $boot=strpos($source,'boot();');
    $gate=strpos($source,"if(\$view==='health'){");
    $session=$gate===false?false:strpos($source,'$healthActor=admin_user();',$gate);
    $actions=$session===false?false:strpos($source,"require CWP_CODE_ROOT.'/admin/controllers/actions.php';",$session);
    $permission=$actions===false?false:strpos($source,'$permission=staff_view_permission($view);',$actions);
    $render=$permission===false?false:strpos($source,"elseif(\$view==='health'){require CWP_CODE_ROOT.'/admin/views/health.php';",$permission);
    return substr_count($source,'boot();')===1&&$boot!==false&&$gate!==false&&$session!==false&&$actions!==false&&$permission!==false&&$render!==false
        &&$boot<$gate&&$gate<$session&&$session<$actions&&$actions<$permission&&$permission<$render;
}

$root = dirname(__DIR__);
$view = file_get_contents($root.'/site/admin/views/health.php');
$metrics = file_get_contents($root.'/site/app/notifications/metrics.php');
$router = file_get_contents($root.'/site/admin/controllers/router.php');
$adminAuth = file_get_contents($root.'/site/includes/auth/admin.php');
$staffAccounts = file_get_contents($root.'/site/app/staff/accounts.php');
$securityHeaders = file_get_contents($root.'/site/includes/security/http.php');
$runtime = file_get_contents($root.'/site/includes/runtime.php');
$adminLayout = file_get_contents($root.'/site/includes/layout/admin.php');
$csrf = file_get_contents($root.'/site/includes/security/csrf.php');
$actions = file_get_contents($root.'/site/admin/controllers/actions.php');
$maintenance = file_get_contents($root.'/site/admin/controllers/maintenance.php');
if ($view === false || $metrics === false || $router === false || $adminAuth === false || $staffAccounts === false
    || $securityHeaders === false || $runtime === false || $adminLayout === false || $csrf === false
    || $actions === false || $maintenance === false) {
    fwrite(STDERR, "FAIL: notification health sources unavailable\n");
    exit(1);
}
$healthGate = strpos($router, "if(\$view==='health'){");
$healthActorRead = $healthGate === false ? false : strpos($router, '$healthActor=admin_user();', $healthGate);
$healthDirectRefusal = $healthActorRead === false ? false : strpos($router, "if(!\$healthActor||!admin_session_matches(\$healthActor))fail_page('Access unavailable.',403);", $healthActorRead);
$actionsDispatch = $healthDirectRefusal === false ? false : strpos($router, "require CWP_CODE_ROOT.'/admin/controllers/actions.php';", $healthDirectRefusal);
$ordinaryAdminRedirect = $healthDirectRefusal === false ? false : strpos($router, '$user=require_admin();', $healthDirectRefusal);
$viewPermissionLookup = $ordinaryAdminRedirect === false ? false : strpos($router, '$permission=staff_view_permission($view);', $ordinaryAdminRedirect);
$viewPermissionDenial = $viewPermissionLookup === false ? false : strpos($router, 'if($permission!==null&&!staff_can($permission,$user))', $viewPermissionLookup);
$healthView = $viewPermissionDenial === false ? false : strpos($router, "elseif(\$view==='health'){require CWP_CODE_ROOT.'/admin/views/health.php';", $viewPermissionDenial);
$bootStart = strpos($runtime, 'function boot(bool $session=true): void {');
$bootSecurity = $bootStart === false ? false : strpos($runtime, 'security_headers();', $bootStart);
$bootConfig = $bootSecurity === false ? false : strpos($runtime, "if(!is_file(CWP_ROOT . '/config.php'))", $bootSecurity);
$adminActionStart = strpos($adminLayout, 'function admin_action(string $action): void {');
$adminActionEnd = $adminActionStart === false ? false : strpos($adminLayout, '}', $adminActionStart);
$adminActionCsrf = $adminActionStart === false ? false : strpos($adminLayout, 'csrf_field()', $adminActionStart);
$adminActionName = $adminActionCsrf === false ? false : strpos($adminLayout, 'name="action"', $adminActionCsrf);
$postDispatch = strpos($actions, "if(\$_SERVER['REQUEST_METHOD']==='POST'){");
$csrfGate = $postDispatch === false ? false : strpos($actions, 'check_csrf();', $postDispatch);
$actionRead = $csrfGate === false ? false : strpos($actions, "\$action=posted('action',60);", $csrfGate);
$actionPermission = $actionRead === false ? false : strpos($actions, '$permission=staff_action_permission($action);', $actionRead);
$actionPermissionDenial = $actionPermission === false ? false : strpos($actions, 'if($permission!==null)staff_require($permission);', $actionPermission);
$maintenanceDispatch = $actionPermissionDenial === false ? false : strpos($actions, "require CWP_CODE_ROOT.'/admin/controllers/maintenance.php';", $actionPermissionDenial);
$maintenancePermissionStart = strpos($staffAccounts, "if(str_starts_with(\$action,'staff_')||in_array(\$action,[");
$maintenancePermissionEnd = $maintenancePermissionStart === false ? false : strpos($staffAccounts, "return 'staff.manage';", $maintenancePermissionStart);
$maintenancePermissionMap = $maintenancePermissionStart === false || $maintenancePermissionEnd === false
    ? '' : substr($staffAccounts, $maintenancePermissionStart, $maintenancePermissionEnd + strlen("return 'staff.manage';") - $maintenancePermissionStart);
$bootBody=health_contract_function_body($runtime,'boot');
$securityBody=health_contract_function_body($securityHeaders,'security_headers');
$noStoreHeader="header('Cache-Control: no-store, private');";
$routerWithoutBoot=str_replace('boot();','',$router,$removedBoots);
$routerWithDisplacedBoot=$routerWithoutBoot."\nboot();\n";
$securityWithoutNoStore=str_replace($noStoreHeader,'',$securityHeaders,$removedNoStoreHeaders);
$securityWithDisplacedNoStore=$securityWithoutNoStore."\n".$noStoreHeader."\n";

$checks = [
    'Health view loads the retained metrics implementation' => str_contains($view, "require_once CWP_CODE_ROOT.'/app/notifications/metrics.php'"),
    'Health route refuses a missing or mismatched direct administrator session before actions or ordinary login redirects' => $healthGate !== false && $healthActorRead !== false && $healthDirectRefusal !== false && $actionsDispatch !== false && $ordinaryAdminRedirect !== false && $healthDirectRefusal < $actionsDispatch && $actionsDispatch < $ordinaryAdminRedirect,
    'Direct administrator matching rejects support query and active support context' => str_contains($adminAuth, "array_key_exists('support', \$_GET)") && str_contains($adminAuth, "function_exists('support_current') && support_current()"),
    'Health permission mapping reaches the current staff denial before rendering' => str_contains($staffAccounts, "in_array(\$view,['email','health','studio-upgrade'],true))return 'staff.manage';")
        && $ordinaryAdminRedirect !== false && $viewPermissionLookup !== false && $viewPermissionDenial !== false && $healthView !== false
        && $ordinaryAdminRedirect < $viewPermissionLookup && $viewPermissionLookup < $viewPermissionDenial && $viewPermissionDenial < $healthView,
    'Router boot precedes the complete health session action permission and render path' => $removedBoots===1
        && health_contract_router_boot_bound($router)
        && !health_contract_router_boot_bound($routerWithoutBoot)
        && !health_contract_router_boot_bound($routerWithDisplacedBoot),
    'Invoked security header body owns private no-store before configuration work' => $bootStart !== false && $bootSecurity !== false && $bootConfig !== false
        && $bootStart < $bootSecurity && $bootSecurity < $bootConfig
        && is_string($bootBody) && substr_count($bootBody,'security_headers();')===1
        && is_string($securityBody) && substr_count($securityBody,$noStoreHeader)===1
        && $removedNoStoreHeaders===1
        && !str_contains((string)health_contract_function_body($securityWithoutNoStore,'security_headers'),$noStoreHeader)
        && !str_contains((string)health_contract_function_body($securityWithDisplacedNoStore,'security_headers'),$noStoreHeader),
    'Every health maintenance form receives the shared CSRF field before its action name' => $adminActionStart !== false && $adminActionEnd !== false && $adminActionCsrf !== false && $adminActionName !== false
        && $adminActionStart < $adminActionCsrf && $adminActionCsrf < $adminActionName && $adminActionName < $adminActionEnd
        && str_contains($csrf, 'function csrf_field(): string') && str_contains($csrf, 'name="csrf"'),
    'POST CSRF and current staff permission checks precede maintenance dispatch' => $postDispatch !== false && $csrfGate !== false && $actionRead !== false
        && $actionPermission !== false && $actionPermissionDenial !== false && $maintenanceDispatch !== false
        && $postDispatch < $csrfGate && $csrfGate < $actionRead && $actionRead < $actionPermission
        && $actionPermission < $actionPermissionDenial && $actionPermissionDenial < $maintenanceDispatch
        && str_contains($csrf, "hash_equals(csrf(),\$_POST['csrf'])"),
    'All four health maintenance actions require staff management authority' => $maintenancePermissionMap !== ''
        && array_reduce(['installer_cleanup','storage_repair','clear_limits','media_cleanup'],
            static fn(bool $safe, string $action): bool => $safe && str_contains($maintenancePermissionMap, "'".$action."'"), true),
    'Health view labels and links the operational freshness section' => str_contains($view, 'id="operational-freshness"') && str_contains($view, 'id="operational-freshness-heading">Operational freshness</h2>') && str_contains($view, 'href="#operational-freshness"'),
    'Health view takes one render-time reference for every status' => substr_count($view, '$metricNow = time()') === 1,
    'Health view reads every persisted metric sample once' => substr_count($view, '$metrics = metric_samples()') === 1,
    'Health view evaluates each sample against its own maximum age' => str_contains($view, "status(\$metricNow, \$metric['max_age'])"),
    'Health view never presents an expired value as current' => str_contains($view, "currentValue(\$metricNow, \$metric['max_age'])"),
    'Health view explains stale value suppression' => str_contains($view, 'Recorded value held back — outside freshness window'),
    'Health view distinguishes fresh stale and absent badges' => str_contains($view, "\$status === 'fresh' ? 'passed' : (\$status === 'stale' ? 'needs_attention' : 'absent')"),
    'Health view escapes labels and metric identifiers' => str_contains($view, "esc(\$metric['label'])") && str_contains($view, "esc(\$metric['sample']->kind)"),
    'Health view renders recorded timestamps explicitly as UTC' => str_contains($view, "gmdate('Y-m-d H:i', \$metric['sample']->checkedAt).' UTC'"),
    'Metrics use stored row times rather than render time' => str_contains($metrics, 'metric_epoch($audit[\'last\']??null)') && !str_contains($metrics, 'new MetricSample(\'audit.activity\',$audit&&$audit[\'n\']?$audit[\'n\'].\' recorded actions\':null,time())'),
    'Notification delivery count is truthfully labeled as records, never dispatch attempts' => str_contains($metrics, "\$delivery['n'].' delivery records'") && !str_contains($metrics, 'recorded attempts'),
    'Unprepared delivery and notification features remain honestly absent' => substr_count($metrics, "new MetricSample('delivery.published',null,null)") === 1 && substr_count($metrics, "new MetricSample('notification.deliveries',null,null)") === 1,
    'The view performs no notification delivery or provider action' => !preg_match('/notification_(?:emit|outbox|mark|migrate)|provider_[a-z_]+\s*\(/', $view),
    'System summary is derived from rendered probes metrics and audit rows' => str_contains($view, '$healthyPaths = count(array_filter($probes') && str_contains($view, '$freshSignals = count(array_filter(') && str_contains($view, 'count($auditRows).\' recent administration \''),
    'Core values avoid claiming external uptime or synthetic live health' => str_contains($view, 'not an external uptime monitor') && str_contains($view, '>CURRENT VALUES</span>') && !str_contains($view, '>LIVE CHECKS</span>'),
    'Unreadable configuration permissions are not misreported as mode 0000' => str_contains($view, "\$configBits = @fileperms(CWP_ROOT.'/config.php');") && str_contains($view, "\$configPerm = \$configBits === false ? 'Unavailable'") && !str_contains($view, "sprintf('%o', fileperms(CWP_ROOT.'/config.php'))"),
    'Installed values probe details and audit data remain escaped' => str_contains($view, '<?=esc($value)?>') && str_contains($view, "esc(\$probe['path'])") && str_contains($view, "esc(\$probe['message'])") && str_contains($view, "esc(\$probe['owner'] ?? 'unknown')") && str_contains($view, "esc(\$probe['group'] ?? 'unknown')") && str_contains($view, "esc(\$probe['mode'])") && str_contains($view, "esc(\$audit['created_at'])") && str_contains($view, "esc(\$audit['action'])") && str_contains($view, "esc(\$audit['detail'] !== '' ? \$audit['detail'] : '—')"),
    'Health presentation never inspects environment variables or emits configuration arrays' => !preg_match('/\b(?:getenv|phpinfo)\s*\(|\$_(?:ENV|SERVER)\b|(?:var_dump|print_r)\s*\(\s*config\s*\(/', $view),
    'Every System health section has an in-page navigation target' => substr_count($view, 'href="#') === 6 && substr_count($view, 'aria-labelledby=') === 6 && str_contains($view, 'href="#launch-protection"') && str_contains($view, 'id="launch-protection"'),
    'Every section uses existing contextual help beside its heading' => substr_count($view, 'admin_component_help(') === 6 && substr_count($view, '<div class="admin-heading-row">') === 6,
    'All health data tables expose captions and scoped headers' => substr_count($view, '<caption class="sr-only">') === 3 && substr_count($view, 'scope="col"') === 11 && substr_count($view, 'scope="row"') === 3,
    'All health data tables are named keyboard-scroll regions' => substr_count($view, 'class="table-wrap" role="region"') === 3 && substr_count($view, 'tabindex="0"') === 3,
    'Maintenance actions retain their original names and controller boundaries' => substr_count($view, "admin_action('installer_cleanup')") === 1 && substr_count($view, "admin_action('storage_repair')") === 1 && substr_count($view, "admin_action('clear_limits')") === 1 && substr_count($view, "admin_action('media_cleanup')") === 1 && str_contains($maintenance, "if(\$action==='installer_cleanup')") && str_contains($maintenance, "if(\$action==='storage_repair')") && str_contains($maintenance, "if(\$action==='clear_limits')") && str_contains($maintenance, "if(\$action==='media_cleanup')"),
    'Unused media cleanup retains exact destructive confirmation' => str_contains($view, 'data-confirm="Permanently remove media files not used by any portfolio project?"'),
    'Opening System health adds no write query or external operation' => !preg_match('/\b(?:INSERT\s+INTO|UPDATE\s+[a-z_]+\s+SET|DELETE\s+FROM|curl_[a-z_]+\s*\(|mail\s*\(|provider_[a-z_]+\s*\()/i', $view),
    'The activity table represents a real empty retained history' => str_contains($view, 'if (!$auditRows)') && str_contains($view, 'No retained administration activity is available yet.'),
];

$failed = array_keys(array_filter($checks, static fn(bool $passed): bool => !$passed));
if ($failed) {
    fwrite(STDERR, "FAIL: ".count($failed)." notification health contract checks\n - ".implode("\n - ", $failed)."\n");
    exit(1);
}

echo 'PASS: '.count($checks)." notification health contract checks; offline and no external operations.\n";

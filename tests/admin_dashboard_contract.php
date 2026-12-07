<?php
declare(strict_types=1);

$fixtureRoot = sys_get_temp_dir() . '/cwp-dashboard-contract-' . bin2hex(random_bytes(6));
if (!mkdir($fixtureRoot, 0700, true)) { throw new RuntimeException('Could not create dashboard fixture'); }
define('CWP_BOOT', true);
define('CWP_ROOT', $fixtureRoot);

$checks = 0;
function dashboard_ok(bool $condition, string $message): void {
    global $checks;
    if (!$condition) { throw new RuntimeException($message); }
    $checks++;
}
function esc(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function table(string $name): string { return 'ci_' . $name; }
function one(string $sql, array $params = []): array {
    global $fixtureAudit;
    if (str_contains($sql, 'FROM ci_audit')) {
        if ($params !== ['Configuration ' . str_repeat('a', 32), 'Configuration ' . str_repeat('a', 32) . '; transport smtp']) { throw new RuntimeException('Dashboard audit query is not bound to the exact current configuration generation.'); }
        return $fixtureAudit;
    }
    if (str_contains($sql, "ci_leads WHERE status='new'")) { return ['n' => 2]; }
    if (str_contains($sql, "ci_projects WHERE status='published' AND is_demo=0")) { return ['n' => 1]; }
    foreach (['projects' => 7, 'leads' => 5, 'services' => 3, 'testimonials' => 2] as $table => $count) {
        if (str_contains($sql, 'FROM ci_' . $table)) { return ['n' => $count]; }
    }
    throw new RuntimeException('Unexpected dashboard query: ' . $sql);
}
function all(string $sql): array {
    if (str_contains($sql, 'FROM ci_leads')) {
        return [[
            'id' => 4,
            'name' => '<Dashboard Client>',
            'service' => 'Website design',
            'created_at' => '2026-12-07 12:00:00',
            'status' => 'new',
        ]];
    }
    if (str_contains($sql, 'FROM ci_projects')) {
        return [[
            'id' => 8,
            'title' => '<Published Project>',
            'is_demo' => 0,
            'status' => 'published',
        ]];
    }
    throw new RuntimeException('Unexpected dashboard list query: ' . $sql);
}
function setting(string $name, string $default = ''): string {
    global $fixtureSettings;
    if (!array_key_exists($name, $fixtureSettings)) {
        return $default;
    }
    return $fixtureSettings[$name];
}
function https_request(): bool { return true; }
function admin_url(string $view, array $query = []): string { return '/admin/index.php?' . http_build_query(['view' => $view, ...$query]); }
function page_url(string $page): string { return '/index.php?page=' . rawurlencode($page); }
function asset(string $path): string { return '/assets/' . rawurlencode($path); }
function image_url(array $project): string { return '/media/project-' . (int)$project['id'] . '.png'; }
function icon(string $name): string { return '<svg aria-hidden="true" data-icon="' . esc($name) . '"></svg>'; }
function format_date(string $date): string { return substr($date, 0, 10); }
function badge(string $status): string { return '<span class="status-badge ' . esc($status) . '">' . esc($status) . '</span>'; }

$user = ['name' => 'Owner Person'];
$fixtureSettings = ['email_mode' => 'smtp', 'email_configuration_generation' => str_repeat('a', 32), 'contact_email' => '', 'site_published' => '0'];
$fixtureAudit = ['test_id' => 0, 'configure_id' => 9];
$render = static function () use (&$user): string {
    ob_start();
    require dirname(__DIR__) . '/site/admin/views/dashboard.php';
    return (string)ob_get_clean();
};
$html = $render();

try {
    dashboard_ok(str_contains($html, '<h2 id="setup-checklist-title">Setup checklist</h2>'), 'Dashboard must present the setup checklist as an explicit operational section.');
    dashboard_ok(str_contains($html, 'role="progressbar"')
        && str_contains($html, 'aria-valuemin="0"')
        && str_contains($html, 'aria-valuemax="6"')
        && str_contains($html, 'aria-valuenow="3"')
        && str_contains($html, '>3 OF 6 COMPLETE</span>'),
        'Checklist progress must come from the six actual setup checks.');
    dashboard_ok(substr_count($html, 'class="readiness-row"') === 6
        && substr_count($html, 'Complete</span>') === 3
        && substr_count($html, 'Needs attention</span>') === 3,
        'Every checklist task must expose its actual complete or needs-attention state.');
    dashboard_ok(str_contains($html, '<strong>Next:</strong> Send an email delivery test, then confirm that the message arrives in the administrator inbox.'),
        'The first incomplete actual task must provide one concrete next action.');
    dashboard_ok(str_contains($html, '<strong>7</strong>')
        && str_contains($html, '<strong>2</strong>')
        && str_contains($html, '<strong>3</strong>'),
        'Dashboard metric cards must render fixture database counts rather than placeholders.');
    dashboard_ok(str_contains($html, '&lt;Dashboard Client&gt;')
        && str_contains($html, 'alt="&lt;Published Project&gt;"')
        && !str_contains($html, '<Dashboard Client>'),
        'Dashboard data must remain escaped in conversations and portfolio content.');
    dashboard_ok(str_contains($html, 'aria-label="Secure connection: Complete"')
        && str_contains($html, 'aria-label="Email transport test accepted: Needs attention"'),
        'Checklist rows must announce their state without relying on symbols or color.');
    dashboard_ok(str_contains($html, '/admin/index.php?view=email')
        && str_contains($html, '/admin/index.php?view=health')
        && str_contains($html, '/admin/index.php?view=settings'),
        'Incomplete setup tasks must retain their existing corrective destinations.');
    dashboard_ok(str_contains($html, 'An accepted email transport test is not proof of inbox delivery. Confirm receipt in the administrator inbox and spam folder.'),
        'The dashboard must not claim that transport acceptance proves inbox delivery.');
    $fixtureAudit = ['test_id' => 10, 'configure_id' => 9];
    $acceptedHtml = $render();
    dashboard_ok(str_contains($acceptedHtml, 'aria-valuenow="4"')
        && str_contains($acceptedHtml, 'aria-label="Email transport test accepted: Complete"'),
        'An accepted email.test event after the latest configuration must complete only the transport-test task.');
    $fixtureSettings = ['email_mode' => 'smtp', 'email_configuration_generation' => str_repeat('a', 32), 'contact_email' => 'public@example.invalid', 'site_published' => '1'];
    $completeHtml = $render();
    dashboard_ok(str_contains($completeHtml, 'aria-valuenow="6"')
        && str_contains($completeHtml, '>6 OF 6 COMPLETE</span>')
        && str_contains($completeHtml, 'Essential setup is complete. Recheck email delivery, backups, and integrations before important launches.')
        && !str_contains($completeHtml, '<strong>Next:</strong>'),
        'A fully configured fixture must report completion without inventing another setup task.');
} finally {
    rmdir($fixtureRoot);
}

echo json_encode(['passed' => true, 'checks' => $checks], JSON_PRETTY_PRINT) . "\n";

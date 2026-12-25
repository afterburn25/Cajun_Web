<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

require_once CWP_CODE_ROOT.'/app/notifications/metrics.php';

$paths = [CWP_ROOT, config()['storage'], config()['storage'].'/media'];
$probes = [];
foreach ($paths as $path) $probes[] = writable_probe($path, false, 0700);
$server = (string)db()->getAttribute(PDO::ATTR_SERVER_VERSION);
$configBits = @fileperms(CWP_ROOT.'/config.php');
$configPerm = $configBits === false ? 'Unavailable' : substr(sprintf('%o', $configBits), -4);
$metrics = metric_samples();
$metricNow = time();
$auditRows = all('SELECT * FROM '.table('audit').' ORDER BY id DESC LIMIT 30');
$healthyPaths = count(array_filter($probes, static fn(array $probe): bool => (bool)$probe['ok']));
$freshSignals = count(array_filter(
    $metrics,
    static fn(array $metric): bool => $metric['sample']->status($metricNow, $metric['max_age']) === 'fresh'
));
?>
<p class="admin-intro">Review current application, hosting-storage and recorded operational signals. Checks run when this page loads; maintenance actions run only when you deliberately submit their protected forms.</p>
<?php admin_component_context_panel(
    'Current system summary',
    'These figures come from the checks and retained records shown below.',
    [
        $healthyPaths.' of '.count($probes).' file-operation checks passed',
        $freshSignals.' of '.count($metrics).' recorded operational signals are fresh',
        count($auditRows).' recent administration '.(count($auditRows) === 1 ? 'event' : 'events').' shown',
    ]
); ?>
<nav class="button-row" aria-label="System health sections">
    <a class="btn outline small" href="#core-systems">Core systems</a>
    <a class="btn outline small" href="#launch-protection">Launch protection</a>
    <a class="btn outline small" href="#file-operations">File operations</a>
    <a class="btn outline small" href="#housekeeping">Housekeeping</a>
    <a class="btn outline small" href="#operational-freshness">Freshness</a>
    <a class="btn outline small" href="#administration-activity">Activity</a>
</nav>

<div class="health-grid">
    <section class="admin-card" id="core-systems" aria-labelledby="core-systems-heading">
        <div class="card-header">
            <div class="admin-heading-row">
                <h2 id="core-systems-heading">Core systems</h2>
                <?php admin_component_help('Core systems', 'Values are read from this installed application and its current PHP and database connections.', [
                    'why' => 'This is a configuration summary, not an external uptime monitor.',
                    'consequence' => 'No credentials or private configuration values are displayed.',
                ]); ?>
            </div>
            <span class="chip">CURRENT VALUES</span>
        </div>
        <dl class="health-list">
            <?php foreach ([
                'Application' => CWP_VERSION,
                'PHP version' => PHP_VERSION,
                'Database server' => $server,
                'Transport' => https_request() ? 'HTTPS' : 'Loopback HTTP — development only',
                'PHP worker UID' => function_exists('posix_geteuid') ? (string)posix_geteuid() : 'Not exposed by host',
                'Configuration mode' => $configPerm,
                'Install lock' => is_file(CWP_ROOT.'/.installed.php') ? 'Present (plus config guard)' : 'Config guard active; secondary lock absent',
                'Installer file' => is_file(CWP_ROOT.'/install.php') ? 'Present but blocked' : 'Removed',
                'Email delivery' => setting('email_mode'),
            ] as $key => $value): ?>
                <div><dt><?=esc($key)?></dt><dd><?=esc($value)?></dd></div>
            <?php endforeach; ?>
        </dl>
    </section>

    <section class="admin-card" id="launch-protection" aria-labelledby="launch-protection-heading">
        <div class="card-header">
            <div class="admin-heading-row">
                <h2 id="launch-protection-heading">Launch protection</h2>
                <?php admin_component_help('Launch protection', 'The application blocks installer execution after configuration. Physical cleanup removes leftover installer files only.', [
                    'effect' => 'Removing installer files does not update or deploy the application.',
                ]); ?>
            </div>
        </div>
        <p class="hint">config.php blocks installer execution before any setup action is accepted. The additional installation marker keeps re-uploaded copies disabled.</p>
        <form method="post" action="<?=esc(admin_url('health'))?>" aria-describedby="installer-cleanup-help">
            <?php admin_action('installer_cleanup'); ?>
            <button class="btn outline small" type="submit">Remove Installer Files ↻</button>
        </form>
        <p class="hint" id="installer-cleanup-help">This attempts local cleanup only. It does not run an installer or change application data.</p>
        <h3 class="subheading">Server configuration</h3>
        <p class="hint">Apache/LiteSpeed protection rules are included. On nginx, deny direct access to app/, storage/, config.php, .installed.php, install-key.php and proxy-config.php. See the supplied nginx example. PHP guards provide a second layer, not a substitute for correct hosting isolation.</p>
    </section>
</div>

<section class="admin-card" id="file-operations" aria-labelledby="file-operations-heading">
    <div class="card-header">
        <div class="admin-heading-row">
            <h2 id="file-operations-heading">File ownership &amp; write operations</h2>
            <?php admin_component_help('File-operation checks', 'Each row reports a real create, read, append, rename and delete probe for the named local path.', [
                'effect' => 'Repair attempts mode 0700 only on the two private application-storage directories.',
                'external' => 'Operating-system ownership and ACL changes still belong with your host.',
            ]); ?>
        </div>
        <form method="post" action="<?=esc(admin_url('health'))?>" aria-describedby="storage-repair-help">
            <?php admin_action('storage_repair'); ?>
            <button class="btn outline small" type="submit">Repair Private Storage ↻</button>
        </form>
    </div>
    <p class="hint" id="storage-repair-help">These are real create, read, append, rename and delete tests. A non-writable application root after installation can be intentional; only private media storage needs ongoing file writes. Database content editing does not require writable PHP source files.</p>
    <div class="table-wrap" role="region" aria-label="File ownership and write-operation results" tabindex="0">
        <table>
            <caption class="sr-only">File ownership and local write-operation results</caption>
            <thead><tr><th scope="col">Directory</th><th scope="col">Owner</th><th scope="col">Group</th><th scope="col">Mode</th><th scope="col">File operations</th></tr></thead>
            <tbody>
            <?php foreach ($probes as $probe): ?>
                <tr>
                    <th scope="row" class="path-cell"><?=esc($probe['path'])?><small><?=esc($probe['message'])?></small></th>
                    <td><?=esc($probe['owner'] ?? 'unknown')?></td>
                    <td><?=esc($probe['group'] ?? 'unknown')?></td>
                    <td><?=esc($probe['mode'])?></td>
                    <td><?=badge($probe['ok'] ? 'passed' : 'needs_attention')?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="notice info">PHP cannot take ownership away from another operating-system account. If a check fails, give your host the exact directory and worker UID shown here. Ask for a matching owner/group or targeted ACL—not world-writable permissions. The repair action only attempts mode 0700 on the two application-storage directories.</div>
</section>

<section class="admin-card" id="housekeeping" aria-labelledby="housekeeping-heading">
    <div class="card-header">
        <div class="admin-heading-row">
            <h2 id="housekeeping-heading">Housekeeping</h2>
            <?php admin_component_help('Housekeeping', 'These actions remove only their named expired security records or unused media files.', [
                'effect' => 'Inquiry records are never removed by these actions.',
                'consequence' => 'Unused-media cleanup retains its explicit destructive confirmation.',
            ]); ?>
        </div>
    </div>
    <div class="maintenance-actions" aria-describedby="housekeeping-help">
        <form method="post" action="<?=esc(admin_url('health'))?>">
            <?php admin_action('clear_limits'); ?>
            <button class="btn outline small" type="submit">Remove Expired Security Records</button>
        </form>
        <form method="post" action="<?=esc(admin_url('health'))?>" data-confirm="Permanently remove media files not used by any portfolio project?">
            <?php admin_action('media_cleanup'); ?>
            <button class="btn outline small" type="submit">Remove Unused Media</button>
        </form>
    </div>
    <p class="hint spaced" id="housekeeping-help">No inquiry records are removed by these housekeeping actions. Review and delete inquiries individually when appropriate.</p>
</section>

<section class="admin-card" id="operational-freshness" aria-labelledby="operational-freshness-heading">
    <div class="card-header">
        <div class="admin-heading-row">
            <h2 id="operational-freshness-heading">Operational freshness</h2>
            <?php admin_component_help('Operational freshness', 'Statuses compare retained record times with each signal’s own freshness window.', [
                'why' => 'Fresh means a qualifying retained record is inside its configured window.',
                'effect' => 'Stale values remain recorded but are not presented as current.',
                'consequence' => 'Absent can mean a feature is not prepared or has no qualifying record.',
            ]); ?>
        </div>
    </div>
    <p class="hint">Each figure uses the recorded time of the newest underlying row, never the time this page rendered. Features that are not enabled show absent; quiet tables show stale instead of an invented current value.</p>
    <div class="table-wrap" role="region" aria-label="Recorded operational signal freshness" tabindex="0">
        <table>
            <caption class="sr-only">Recorded operational signal freshness</caption>
            <thead><tr><th scope="col">Signal</th><th scope="col">Recorded</th><th scope="col">Status</th></tr></thead>
            <tbody>
            <?php foreach ($metrics as $metric): $status = $metric['sample']->status($metricNow, $metric['max_age']); ?>
                <tr>
                    <th scope="row"><?=esc($metric['label'])?><small><?=esc($metric['sample']->kind)?></small></th>
                    <td><?=$metric['sample']->checkedAt === null ? '—' : esc(gmdate('Y-m-d H:i', $metric['sample']->checkedAt).' UTC')?><small><?=esc($metric['sample']->currentValue($metricNow, $metric['max_age']) ?? ($status === 'stale' ? 'Recorded value held back — outside freshness window' : ''))?></small></td>
                    <td><?=badge($status === 'fresh' ? 'passed' : ($status === 'stale' ? 'needs_attention' : 'absent'))?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="admin-card" id="administration-activity" aria-labelledby="administration-activity-heading">
    <div class="card-header">
        <div class="admin-heading-row">
            <h2 id="administration-activity-heading">Recent administration activity</h2>
            <?php admin_component_help('Administration activity', 'The newest 30 retained audit rows are shown in UTC. Opening this page does not create an audit event.', [
                'effect' => 'No rows means no retained activity is available in this installation.',
            ]); ?>
        </div>
    </div>
    <div class="table-wrap" role="region" aria-label="Newest retained administration activity" tabindex="0">
        <table>
            <caption class="sr-only">Newest retained administration audit events</caption>
            <thead><tr><th scope="col">Time (UTC)</th><th scope="col">Action</th><th scope="col">Details</th></tr></thead>
            <tbody>
            <?php if (!$auditRows): ?>
                <tr><td colspan="3">No retained administration activity is available yet.</td></tr>
            <?php else: foreach ($auditRows as $audit): ?>
                <tr><td><?=esc($audit['created_at'])?></td><th scope="row"><?=esc($audit['action'])?></th><td><?=esc($audit['detail'] !== '' ? $audit['detail'] : '—')?></td></tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</section>

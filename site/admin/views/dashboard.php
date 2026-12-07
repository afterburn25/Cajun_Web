<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

$counts = [];
foreach (['projects', 'leads', 'services', 'testimonials'] as $tab) {
    $counts[$tab] = (int)one('SELECT COUNT(*) AS n FROM ' . table($tab))['n'];
}
$fresh = (int)one(
    'SELECT COUNT(*) AS n FROM ' . table('leads') . " WHERE status='new'"
)['n'];
?>
<section class="studio-welcome">
  <div>
    <span class="eyebrow">WELCOME BACK, <?=esc(strtoupper(explode(' ', $user['name'])[0]))?></span>
    <h2>Your next chapter<br>is <span class="gold-text">in your hands.</span></h2>
    <p>Fine-tune your content. Showcase your work.<br>Turn new conversations into your next great project.</p>
    <a class="btn gold small" href="<?=esc(admin_url('project'))?>">Add a Project +</a>
  </div>
  <div class="studio-emblem"><img src="<?=esc(asset('emblem.png'))?>" alt="" width="250" height="300"></div>
</section>

<section class="metric-grid" aria-label="Website totals">
<?php foreach ([
    ['layers', 'Portfolio projects', $counts['projects'], 'projects'],
    ['mail', 'New inquiries', $fresh, 'leads'],
    ['code', 'Services', $counts['services'], 'services'],
    ['quote', 'Testimonials', $counts['testimonials'], 'testimonials'],
] as [$ic, $label, $n, $link]): ?>
  <a class="metric" href="<?=esc(admin_url($link))?>">
    <div><?=icon($ic)?><span aria-hidden="true">↗</span></div>
    <strong><?=$n?></strong>
    <p><?=$label?></p>
  </a>
<?php endforeach; ?>
</section>

<div class="dashboard-columns">
  <section class="admin-card">
    <div class="card-header"><h2>Recent conversations</h2><a href="<?=esc(admin_url('leads'))?>">View all ↗</a></div>
<?php $recent = all('SELECT * FROM ' . table('leads') . ' ORDER BY id DESC LIMIT 5'); ?>
<?php if (!$recent): ?>
    <div class="quiet-empty">
      <?=icon('mail')?>
      <h3>Your next inquiry starts here.</h3>
      <p>Messages from your project form will appear in this private inbox.</p>
      <a href="<?=esc(page_url('contact'))?>" target="_blank" rel="noopener">Open project form ↗</a>
    </div>
<?php else: ?>
<?php foreach ($recent as $lead): ?>
    <a class="recent-row" href="<?=esc(admin_url('lead', ['id' => $lead['id']]))?>">
      <div><strong><?=esc($lead['name'])?></strong><span><?=esc($lead['service'])?> · <?=format_date($lead['created_at'])?></span></div>
      <?=badge($lead['status'])?>
    </a>
<?php endforeach; ?>
<?php endif; ?>
  </section>

<?php
$realProjects = (int)one(
    'SELECT COUNT(*) AS n FROM ' . table('projects') . " WHERE status='published' AND is_demo=0"
)['n'];
$emailMode = setting('email_mode', 'disabled');
$emailGeneration = setting('email_configuration_generation', '');
$emailGenerationValid = preg_match('/\A[a-f0-9]{32}\z/D', $emailGeneration) === 1;
$emailAudit = $emailGenerationValid ? one(
    'SELECT MAX(CASE WHEN action=\'email.test\' AND detail=? THEN id ELSE 0 END) AS test_id,'
    . ' MAX(CASE WHEN action=\'email.configure\' AND detail=? THEN id ELSE 0 END) AS configure_id'
    . ' FROM ' . table('audit') . " WHERE action IN ('email.test','email.configure')",
    ['Configuration ' . $emailGeneration, 'Configuration ' . $emailGeneration . '; transport ' . $emailMode]
) : ['test_id' => 0, 'configure_id' => 0];
$emailTransportAccepted = $emailMode !== 'disabled'
    && (int)($emailAudit['configure_id'] ?? 0) > 0
    && (int)($emailAudit['test_id'] ?? 0) > (int)($emailAudit['configure_id'] ?? 0);
$setupChecks = [
    [
        'label' => 'Secure connection',
        'complete' => https_request(),
        'link' => 'health',
        'next' => 'Enable HTTPS before accepting administrator or customer sign-ins.',
    ],
    [
        'label' => 'Installer removed',
        'complete' => !is_file(CWP_ROOT . '/install.php'),
        'link' => 'health',
        'next' => 'Remove the installer after confirming this installation is complete.',
    ],
    [
        'label' => 'Email transport test accepted',
        'complete' => $emailTransportAccepted,
        'link' => 'email',
        'next' => 'Send an email delivery test, then confirm that the message arrives in the administrator inbox.',
    ],
    [
        'label' => 'Public business email added',
        'complete' => setting('contact_email') !== '',
        'link' => 'settings',
        'next' => 'Add the public business email shown on your website.',
    ],
    [
        'label' => 'Client work added',
        'complete' => $realProjects > 0,
        'link' => 'projects',
        'next' => 'Publish at least one real client project for your portfolio.',
    ],
    [
        'label' => 'Search indexing enabled',
        'complete' => setting('site_published') === '1',
        'link' => 'settings',
        'next' => 'Review your content and privacy notice, then enable search indexing.',
    ],
];
$setupComplete = count(array_filter(
    $setupChecks,
    static fn(array $check): bool => $check['complete']
));
$setupTotal = count($setupChecks);
$nextSetupTask = null;
foreach ($setupChecks as $check) {
    if (!$check['complete']) { $nextSetupTask = $check; break; }
}
?>
  <section class="admin-card launch-checklist" aria-labelledby="setup-checklist-title">
    <div class="card-header">
      <h2 id="setup-checklist-title">Setup checklist</h2>
      <span class="chip" role="progressbar" aria-label="Setup checklist progress" aria-valuemin="0" aria-valuemax="<?=$setupTotal?>" aria-valuenow="<?=$setupComplete?>"><?=$setupComplete?> OF <?=$setupTotal?> COMPLETE</span>
    </div>
<?php foreach ($setupChecks as $check): ?>
    <a class="readiness-row" href="<?=esc(admin_url($check['link']))?>" aria-label="<?=esc($check['label'] . ': ' . ($check['complete'] ? 'Complete' : 'Needs attention'))?>">
      <i class="<?=$check['complete'] ? 'done' : ''?>" aria-hidden="true"><?=$check['complete'] ? '✓' : '○'?></i>
      <span><?=$check['label']?></span>
      <span class="sr-only"><?=$check['complete'] ? 'Complete' : 'Needs attention'?></span>
      <b aria-hidden="true">↗</b>
    </a>
<?php endforeach; ?>
<?php if ($nextSetupTask): ?>
    <p class="hint"><strong>Next:</strong> <?=esc($nextSetupTask['next'])?></p>
<?php else: ?>
    <p class="hint">Essential setup is complete. Recheck email delivery, backups, and integrations before important launches.</p>
<?php endif; ?>
    <p class="hint">An accepted email transport test is not proof of inbox delivery. Confirm receipt in the administrator inbox and spam folder.</p>
  </section>
</div>

<section class="admin-card">
  <div class="card-header"><h2>Portfolio collection</h2><a href="<?=esc(admin_url('projects'))?>">Manage portfolio ↗</a></div>
  <div class="admin-project-grid">
<?php $projects = all('SELECT * FROM ' . table('projects') . ' ORDER BY sort_order,id LIMIT 3'); ?>
<?php foreach ($projects as $project): ?>
    <a class="admin-project-tile" href="<?=esc(admin_url('project', ['id' => $project['id']]))?>">
      <img src="<?=esc(image_url($project))?>" alt="<?=esc($project['title'])?>" width="500" height="280" loading="lazy">
      <div><h3><?=esc($project['title'])?></h3><span><?=$project['is_demo'] ? 'Design concept' : 'Client project'?> · <?=esc($project['status'])?></span></div>
    </a>
<?php endforeach; ?>
<?php if (!$projects): ?><p class="hint">Add your first portfolio project to start this collection.</p><?php endif; ?>
  </div>
</section>

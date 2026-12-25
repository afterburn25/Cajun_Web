<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

$revisions=all('SELECT * FROM '.table('studio_revisions').' ORDER BY id DESC LIMIT 100');
$settingLabels=[
    'growth_intro'=>'Homepage introduction',
    'growth_faq'=>'Frequently asked questions',
    'growth_packages'=>'Package descriptions',
    'growth_prices'=>'Price guidance',
    'growth_package_0'=>'First package',
    'growth_package_1'=>'Second package',
    'growth_package_2'=>'Third package',
];
?>
<section class="admin-summary-panel" aria-labelledby="content-history-summary">
    <div class="card-header">
        <div>
            <h2 id="content-history-summary">Saved content history</h2>
            <p>Review the newest recorded website-content changes without altering the current website.</p>
        </div>
        <?php admin_component_help(
            'How content history works',
            'Each save records the value before and after the change. History remains read-only.',
            [
                'why'=>'This record lets you compare an earlier value with the content currently saved.',
                'effect'=>'Restoring writes the Before value as a new revision. It never removes the original record.',
                'consequence'=>'Another administrator can change current content while this page is open. The restore is refused until you reload and review that newer value.',
            ]
        ); ?>
    </div>
    <dl class="health-list">
        <div><dt>Revisions loaded</dt><dd><?=count($revisions)?> newest record<?=count($revisions)===1?'':'s'?></dd></div>
        <div><dt>Restore behavior</dt><dd>Records a new revision</dd></div>
        <div><dt>Current-content protection</dt><dd>Refuses stale restores</dd></div>
    </dl>
</section>

<?php if(!$revisions): ?>
    <?php admin_component_empty_state(
        'No content revisions yet',
        'A revision will appear here after an administrator saves website sales content.',
        admin_url('studio-content'),
        'Open sales content'
    ); ?>
<?php else: ?>
    <p class="admin-intro">Up to 100 of the newest revisions are shown, newest first. Expand a change to compare saved text before choosing whether to restore it.</p>
    <div class="workspace-grid" aria-label="Website content revisions">
    <?php foreach($revisions as $r):
        $id=(int)$r['id'];
        $settingName=(string)$r['setting_name'];
        $label=$settingLabels[$settingName]??'Website content';
        $diff=studio_revision_diff($r);
        $changed=$diff->changedLineCount();
        $same=$diff->identical();
        $changeSummary=$changed>0
            ?$changed.' line occurrence'.($changed===1?'':'s').' added or removed — '.count($diff->added).' added, '.count($diff->removed).' removed; line order may also differ'
            :'Line order or repetition changed — review the full saved values';
        $heading='content-revision-'.$id;
    ?>
        <article class="workspace-card" aria-labelledby="<?=esc($heading)?>">
            <header class="card-header">
                <div>
                    <h2 id="<?=esc($heading)?>"><?=esc($label)?></h2>
                    <p class="hint">Saved <?=esc((string)$r['created_at'])?> UTC</p>
                </div>
                <span class="status-badge <?=$same?'published':'pending'?>"><?=$same?'No text change':'Content changed'?></span>
            </header>

            <?php if($same): ?>
                <p>No content changed in this revision. A previous restore re-applied identical text.</p>
            <?php else: ?>
                <details>
                    <summary><?=esc($changeSummary)?></summary>
                    <?php if($changed>0): ?>
                        <pre class="history-text history-diff" aria-label="Lines added and removed from this revision"><?php foreach($diff->removed as $line)echo '<span class="diff-remove">− '.esc($line).'</span>';foreach($diff->added as $line)echo '<span class="diff-add">+ '.esc($line).'</span>';?></pre>
                    <?php endif; ?>
                    <details>
                        <summary>Full saved values — compare Before and After</summary>
                        <h3>Before this revision</h3>
                        <pre class="history-text"><?=esc($r['old_value'])?></pre>
                        <h3>After this revision</h3>
                        <pre class="history-text"><?=esc($r['new_value'])?></pre>
                    </details>
                </details>
            <?php endif; ?>

            <form method="post" aria-label="Restore <?=esc($label)?> from <?=esc((string)$r['created_at'])?> UTC, revision <?=esc((string)$id)?>">
                <?php admin_action('studio_restore_content');
                studio_hidden('id',$id);
                studio_hidden('expected',hash('sha256',setting($r['setting_name'])));
                admin_check('confirm','Restore the Before value as a new revision.',false); ?>
                <p class="hint">This keeps every existing revision. If current content changed after this page loaded, the restore will be refused.</p>
                <button class="btn outline" type="submit" aria-label="Restore the Before value for <?=esc($label)?> saved <?=esc((string)$r['created_at'])?> UTC, revision <?=esc((string)$id)?>">Restore the Before value</button>
            </form>
        </article>
    <?php endforeach; ?>
    </div>
<?php endif;

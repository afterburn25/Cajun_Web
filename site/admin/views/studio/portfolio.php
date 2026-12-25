<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

$projectRows=all('SELECT id,title FROM '.table('projects').' ORDER BY id DESC LIMIT 101');
$projectsMore=count($projectRows)>100;
$projects=array_slice($projectRows,0,100);
$portfolio=[];
$configuredProjects=0;
$assignedMediaIds=[];
foreach($projects as $project){
    $previews=gjson('growth_portfolio_'.$project['id']);
    $captureCount=0;
    foreach(['desktop','mobile','before'] as $capture){
        $captureId=$previews[$capture]??'';
        if($captureId!=='')$captureCount++;
        if(is_string($captureId)&&preg_match('/^[a-f0-9]{32}$/D',$captureId))$assignedMediaIds[$captureId]=true;
    }
    if($captureCount>0||($previews['walkthrough']??'')!==''||($previews['caption']??'')!=='')$configuredProjects++;
    $portfolio[]=['project'=>$project,'previews'=>$previews,'capture_count'=>$captureCount];
}
$latestMediaRows=all('SELECT id,original_name FROM '.table('media').' ORDER BY created_at DESC,id DESC LIMIT 101');
$mediaMore=count($latestMediaRows)>100;
$mediaRows=array_slice($latestMediaRows,0,100);
$knownMediaIds=array_fill_keys(array_map('strval',array_column($mediaRows,'id')),true);
$missingAssignedIds=array_values(array_diff(array_keys($assignedMediaIds),array_keys($knownMediaIds)));
if($missingAssignedIds){
    $placeholders=implode(',',array_fill(0,count($missingAssignedIds),'?'));
    foreach(all('SELECT id,original_name FROM '.table('media').' WHERE id IN ('.$placeholders.') ORDER BY created_at DESC,id DESC',$missingAssignedIds) as $assignedMedia){
        $assignedId=(string)$assignedMedia['id'];
        if(!isset($knownMediaIds[$assignedId])){$mediaRows[]=$assignedMedia;$knownMediaIds[$assignedId]=true;}
    }
}
$media=[''=>'Not set']+array_column($mediaRows,'original_name','id');
$projectCount=(int)(one('SELECT COUNT(*) AS n FROM '.table('projects'))['n']??0);
$mediaCount=(int)(one('SELECT COUNT(*) AS n FROM '.table('media'))['n']??0);
?>
<section class="admin-card" aria-labelledby="portfolio-library-title">
<div class="card-header">
<h2 id="portfolio-library-title">Portfolio capture library</h2>
<span class="chip">PUBLIC MEDIA</span>
</div>
<p class="hint">Upload a finished website capture once, then assign it to the correct desktop, mobile, or before position below.</p>
<form method="post" enctype="multipart/form-data" aria-label="Upload a public portfolio capture">
<?php admin_action('studio_media'); ?>
<label for="portfolio-capture-upload">Portfolio image <span aria-hidden="true">*</span>
<input id="portfolio-capture-upload" type="file" name="image" accept=".png,.jpg,.jpeg,.webp" aria-describedby="portfolio-upload-help" required>
</label>
<p class="hint" id="portfolio-upload-help">PNG, JPEG, or WebP, up to 6 MB. The image becomes public portfolio media. Keep contracts, drafts, and other client documents in the private client workspace.</p>
<div class="button-row"><button class="btn gold" type="submit">Upload capture</button></div>
</form>
<?php if($mediaCount===0): ?><p class="notice info" role="status">No portfolio captures are stored yet. Upload a public image before assigning a capture.</p><?php elseif($mediaMore): ?><p class="hint">Selectors show the newest 100 of <?=$mediaCount?> stored images, plus any older captures already assigned to the projects shown below. Older unassigned media remains stored.</p><?php endif; ?>
</section>

<section class="admin-context-panel" aria-labelledby="portfolio-guidance-title">
<h2 id="portfolio-guidance-title">Before you assign captures</h2>
<p>Choose only genuine views of the named project. Leave a position set to Not set when that view is unavailable; do not reuse a desktop image as a mobile or before capture.</p>
<ul>
<li>Desktop and mobile identify the layout shown in the image.</li>
<li>Before is for an authentic earlier version supplied or approved for public display.</li>
<li>A walkthrough link must use HTTPS and should open a public, reviewed presentation.</li>
</ul>
</section>

<div class="metric-grid" aria-label="Portfolio preview totals">
<article class="metric"><div><span>PROJECTS</span></div><strong><?=$projectCount?></strong><p>Saved portfolio projects</p></article>
<article class="metric"><div><span>MEDIA</span></div><strong><?=$mediaCount?></strong><p>Stored uploaded images</p></article>
<article class="metric"><div><span>CONFIGURED</span></div><strong><?=$configuredProjects?></strong><p>Configured projects shown</p></article>
</div>

<?php if(!$projects): ?>
<?php admin_component_empty_state('No portfolio projects yet','Create a portfolio project before assigning desktop, mobile, or before captures.',admin_url('project'),'Add project'); ?>
<?php else: ?>
<?php if($projectsMore): ?><p class="hint">Showing the latest 100 of <?=$projectCount?> saved projects. Older projects remain stored and unchanged.</p><?php endif; ?>
<div class="workspace-grid" aria-label="Project preview assignments">
<?php foreach($portfolio as $entry): $project=$entry['project'];$previews=$entry['previews'];$projectId=(int)$project['id']; ?>
<section class="admin-card" id="portfolio-project-<?=$projectId?>" aria-labelledby="portfolio-project-title-<?=$projectId?>">
<div class="card-header">
<h2 id="portfolio-project-title-<?=$projectId?>"><?=esc($project['title'])?></h2>
<span class="chip"><?=(int)$entry['capture_count']?> OF 3 CAPTURES</span>
</div>
<form method="post" aria-label="<?=esc('Edit preview assignments for '.$project['title'].', project #'.$projectId)?>">
<?php admin_action('studio_portfolio');studio_hidden('id',$projectId); ?>
<div class="field-grid">
<?php admin_select('desktop','Desktop capture',$media,$previews['desktop']??''); ?>
<?php admin_select('mobile','Mobile capture',$media,$previews['mobile']??''); ?>
</div>
<?php admin_select('before','Before capture',$media,$previews['before']??''); ?>
<div class="field-grid">
<?php admin_input('walkthrough','HTTPS walkthrough link (optional)',$previews['walkthrough']??'','url','maxlength="500" placeholder="https://…"'); ?>
<?php admin_input('caption','Capture description or date (optional)',$previews['caption']??'','text','maxlength="500"'); ?>
</div>
<p class="hint">Saving changes only updates this project’s public preview assignments. It does not publish a draft project or send a customer message.</p>
<button class="btn gold" type="submit" aria-label="<?=esc('Save preview assignments for '.$project['title'].', project #'.$projectId)?>">Save project previews</button>
</form>
</section>
<?php endforeach; ?>
</div>
<?php endif; ?>

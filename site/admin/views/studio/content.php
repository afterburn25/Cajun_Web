<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

$contentSections=[
    'growth_intro'=>['Homepage introduction','Homepage introduction','Bring your brand to life with purposeful design and development.'],
    'growth_faq'=>['Frequently asked questions','FAQ items: JSON question/answer pairs',json_encode(growth_faq(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)],
    'growth_packages'=>['Fallback service packages','Package items: JSON title/summary/inclusions',json_encode(growth_packages(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)],
];
$introLoaded=setting('growth_intro',(string)$contentSections['growth_intro'][2]);
$introCharacters=preg_match_all('/./us',$introLoaded,$introMatch);
if($introCharacters===false)$introCharacters=strlen($introLoaded);
$contentOverview=[
    ['key'=>'growth_intro','title'=>'Homepage introduction','detail'=>$introCharacters.' characters loaded'],
    ['key'=>'growth_faq','title'=>'Frequently asked questions','detail'=>count(growth_faq()).' public-safe rows resolved'],
    ['key'=>'growth_packages','title'=>'Fallback service packages','detail'=>count(growth_packages()).' public-safe rows resolved'],
];
$contentSectionCount=count($contentOverview);
?>
<div class="admin-toolbar"><div><p class="admin-intro">Review the three public sales-content sections, then open only the editor you intend to change.</p><p class="hint">Structured row counts reflect the public-safe resolved values. Viewing this page does not publish, restore or send anything.</p></div><a class="btn outline small" href="<?=esc(admin_url('studio-history'))?>">Open content history</a></div>
<section class="admin-summary-panel" aria-labelledby="content-sections-title">
    <div class="card-header"><div><h2 id="content-sections-title">Content sections</h2><p class="hint">Each section saves independently and retains revision history.</p></div><span class="chip"><?=$contentSectionCount?> SECTIONS</span></div>
    <div class="table-wrap" role="region" aria-labelledby="content-sections-title" tabindex="0"><table>
        <caption class="sr-only">Public sales-content sections and their currently loaded values</caption>
        <thead><tr><th scope="col">Section</th><th scope="col">Current content</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
        <tbody><?php foreach($contentOverview as $overview): ?><tr><td data-label="Section"><?=esc($overview['title'])?></td><td data-label="Current content"><?=esc($overview['detail'])?></td><td data-label="Action"><a class="row-link" href="#content-<?=esc(str_replace('_','-',$overview['key']))?>" aria-label="<?=esc('Open editor: '.$overview['title'])?>">Open editor ↓</a></td></tr><?php endforeach; ?></tbody>
    </table></div>
</section>
<?php foreach($contentSections as $name=>[$heading,$label,$fallback]): $headingId='content-'.str_replace('_','-',$name); ?>
<section class="workspace-card" id="<?=esc($headingId)?>" aria-labelledby="<?=esc($headingId)?>-title" tabindex="-1" data-admin-deep-link-target><h2 id="<?=esc($headingId)?>-title"><?=esc($heading)?></h2><form method="post"><?php admin_action('studio_content');studio_hidden('setting_name',$name);studio_hidden('expected',hash('sha256',setting($name)));admin_textarea('value',$label,setting($name,$fallback),10,24000);?><button class="btn gold">Save this section</button></form></section>
<?php endforeach;

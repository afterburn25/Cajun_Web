<?php
/** Read-only orientation for the existing owner-controlled licensing workflow. */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
$catalogPrepared=catalog_ready();
$softwareOverviewGroups=[];$softwareOverviewTotal=0;$softwareOverviewIssue=false;$softwareOverviewReady=false;
if($ready&&$catalogPrepared&&$softwareReady
    &&function_exists('software_product_model_ready')&&function_exists('software_product_model_group')
    &&software_product_model_ready()){
    $softwareOverviewReady=true;
    try{
        $count=one('SELECT COUNT(*) AS total FROM '.table('software_product_groups'));
        $softwareOverviewTotal=(int)($count['total']??0);
        $groupRows=all('SELECT id FROM '.table('software_product_groups').' ORDER BY name,id LIMIT 100');
        foreach($groupRows as $groupRow)$softwareOverviewGroups[]=software_product_model_group((int)$groupRow['id']);
    }catch(Throwable $exception){
        $softwareOverviewGroups=[];$softwareOverviewIssue=true;
        if(function_exists('report_error'))report_error($exception);
    }
}
?>
<section class="workspace-card" id="licensing-overview" aria-labelledby="licensing-overview-title">
<div class="card-header"><div><span class="eyebrow">Software licensing workspace</span><h2 id="licensing-overview-title">Licenses &amp; software</h2><p>Create software products, issue customer licenses, manage installation domains and publish versioned downloads. Website financing is a separate workflow below.</p></div><div class="admin-page-actions"><a class="btn gold" href="<?=esc(admin_url('catalog',['software_wizard_step'=>1]))?>#software-onboarding">Add software</a><?php if($ready): ?><a class="btn outline" href="#license-create">Create license</a><?php endif; ?></div></div>
<div class="workspace-grid" aria-label="Licensing setup status">
<article><h3>1. License storage</h3><p data-license-readiness="base"><?=$ready?'Prepared':'Setup required'?></p><p>Existing website licenses and domain history.</p></article>
<article><h3>2. Software catalog</h3><p data-license-readiness="catalog"><?=$catalogPrepared?'Prepared':'Setup required'?></p><p>Product SKUs, prices and publication.</p></article>
<article><h3>3. Software entitlements</h3><p data-license-readiness="software"><?=$softwareReady?'Prepared':'Setup required'?></p><p>Standard, trial, temporary and internal master licenses.</p></article>
</div>
<?php if(!$ready): ?><p class="notice info"><strong>Next step:</strong> prepare licensing storage below. Existing customer and license records are retained by the guarded setup process.</p>
<?php elseif(!$catalogPrepared): ?><p class="notice info"><strong>Next step:</strong> prepare the service catalog, then return here to prepare software commerce.</p>
<?php elseif(!$softwareReady): ?><p class="notice info"><strong>Next step:</strong> choose Prepare software commerce below. This enables software records; it does not activate card payments.</p>
<?php else: ?><p class="notice info"><strong>Licensing storage is prepared.</strong> Choose a registered software product and customer in Issue a customer license. You will review the domain, current policy and approved release before any key is created.</p><?php endif; ?>
<nav class="button-row" aria-label="Licensing workspace sections">
<a class="btn outline" href="<?=esc(admin_url('catalog',['product_family'=>'software']))?>">Software products &amp; prices</a>
<?php if($ready): ?><a class="btn outline" href="#license-register">License register</a><a class="btn outline" href="#licensing-financing">Website financing</a><?php endif; ?>
<?php if($ready&&$softwareReady): ?><a class="btn outline" href="#software-policies">Software policies</a><a class="btn outline" href="#software-downloads">Downloads &amp; releases</a><a class="btn outline" href="#software-payments">Payment settings</a><?php endif; ?>
</nav>
<?php if($softwareOverviewReady): ?>
<section aria-labelledby="software-overview-title">
<div class="card-header"><div><h3 id="software-overview-title">Software, editions &amp; billing options</h3><p class="hint">A read-only summary of organized software and enabled catalog offerings. Prices and availability come from the saved catalog.</p></div><span class="chip"><?=esc((string)$softwareOverviewTotal)?> SOFTWARE PRODUCT<?=($softwareOverviewTotal===1?'':'S')?></span></div>
<?php if($softwareOverviewIssue): ?><p class="notice warning"><strong>Software summary needs review.</strong> Open Software products &amp; prices to inspect the saved catalog. No product, price, policy or license was changed.</p>
<?php elseif(!$softwareOverviewGroups): ?><div class="empty-state"><h4>No organized software yet</h4><p>Use Add software to create editions, billing options, licensing rules and shared packages in one guided flow.</p><a class="btn gold" href="<?=esc(admin_url('catalog',['software_wizard_step'=>1]))?>#software-onboarding">Add software</a></div>
<?php else: ?>
<?php if($softwareOverviewTotal>100): ?><p class="notice info">Showing the first 100 of <?=esc((string)$softwareOverviewTotal)?> organized software products. Open Software products &amp; prices to search the complete catalog.</p><?php endif; ?>
<?php foreach($softwareOverviewGroups as $software): ?>
<article class="admin-summary-panel" aria-label="<?=esc((string)$software['name'])?> software summary">
<div class="card-header"><div><h4><?=esc((string)$software['name'])?></h4><?php if(trim((string)$software['description'])!==''): ?><p><?=esc((string)$software['description'])?></p><?php endif; ?></div><span class="status-badge <?=($software['status']==='active'?'active':($software['status']==='retired'?'expired':'pending'))?>"><?=esc(ucfirst((string)$software['status']))?> · <?=esc(ucfirst((string)$software['visibility']))?></span></div>
<div class="table-wrap"><table><thead><tr><th scope="col">Edition</th><th scope="col">Enabled billing options</th><th scope="col">Status</th></tr></thead><tbody>
<?php foreach($software['editions'] as $edition): ?><tr><th scope="row"><?=esc((string)$edition['name'])?></th><td><?php $enabledOffers=array_values(array_filter($edition['offers'],static fn(array $offer):bool=>($offer['enabled']??false)===true&&($offer['catalog_status']??'retired')!=='retired'));if(!$enabledOffers): ?><span class="hint">No billing options enabled</span><?php else: ?><div class="button-row"><?php foreach($enabledOffers as $offer): $termLabel=match($offer['billing_term']){'once'=>'One-time','month'=>'Monthly','year'=>'Annual'};$amount=$offer['amount_cents'];$price=$amount===null?'Price not set':((is_int($amount)||(is_string($amount)&&preg_match('/^[0-9]+$/D',$amount)))?'$'.number_format((int)$amount/100,2):'Price needs review'); ?><span class="chip"><?=esc($termLabel)?> · <?=esc($price)?><?php if($offer['billing_term']==='month'): ?> / month<?php elseif($offer['billing_term']==='year'): ?> / year<?php endif; ?><?php if(($offer['catalog_status']??'')!=='published'): ?> · <?=esc(ucfirst((string)$offer['catalog_status']))?><?php endif; ?><?php if((int)($offer['trial_days']??0)>0): ?> · <?=esc((string)$offer['trial_days'])?>-day trial<?php endif; ?></span><?php endforeach; ?></div><?php endif; ?></td><td><span class="status-badge <?=($edition['status']==='active'?'active':'expired')?>"><?=esc(ucfirst((string)$edition['status']))?></span></td></tr><?php endforeach; ?>
</tbody></table></div></article>
<?php endforeach; ?>
<?php endif; ?>
</section>
<?php endif; ?>
<p class="hint">For a new product, use Add software in Catalog &amp; licensing. Its SKU is an internal product code created automatically. Standard licenses do not expire; trial and temporary licenses need an expiration. Internal master keys use a separate owner-only section and must not be delivered to customers.</p>
<p class="hint">Customer purchases, licenses and authorized downloads appear in My Software in the client portal. Administrator client-review access does not become a customer purchase session. Live card charging remains separately gated; a prepared license database does not mean checkout is live.</p>
</section>

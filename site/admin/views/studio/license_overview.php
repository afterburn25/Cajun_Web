<?php
/** Read-only orientation for the existing owner-controlled licensing workflow. */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
$catalogPrepared=catalog_ready();
$softwareOverviewGroups=[];$softwareOverviewTruncated=false;$softwareOverviewIssue=false;$softwareOverviewReady=false;
if($ready&&$catalogPrepared&&$softwareReady
    &&function_exists('software_product_model_admin_summary')){
    $softwareOverviewReady=true;
    try{
        $overviewSearch=$_GET['overview_search']??'';
        $overviewPage=$_GET['overview_page']??'1';
        if(!is_string($overviewSearch)||!is_string($overviewPage)||!preg_match('/\A[1-9][0-9]{0,7}\z/',$overviewPage)
            ||(int)$overviewPage>42949673||strlen($overviewSearch)>480||!preg_match('/\A[^\x00-\x1F\x7F]{0,120}\z/u',$overviewSearch)){
            $overviewSearch='';$overviewPage='1';
        }
        $overviewSearch=trim($overviewSearch);
        $overviewPage=(int)$overviewPage;
        $softwareOverview=software_product_model_admin_summary($overviewSearch,$overviewPage);
        $softwareOverviewGroups=$softwareOverview['groups'];$softwareOverviewTruncated=$softwareOverview['truncated'];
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
<div class="card-header"><div><h3 id="software-overview-title">Software, editions &amp; billing options</h3><p class="hint">A read-only summary of organized software and enabled catalog offerings. Prices and availability come from the saved catalog.</p></div><span class="chip"><?=esc((string)count($softwareOverviewGroups))?> SOFTWARE PRODUCT<?=count($softwareOverviewGroups)===1?'':'S'?></span></div>
<?php if($softwareOverviewIssue): ?><p class="notice warning"><strong>Software summary needs review.</strong> Open Software products &amp; prices to inspect the saved catalog. No product, price, policy or license was changed.</p>
<?php else: ?>
<form method="get" action="<?=esc(admin_url('studio-licenses'))?>#software-overview-title" class="button-row" role="search" aria-label="Software overview">
<input type="hidden" name="view" value="studio-licenses">
<label>Product name, edition or exact product code <input type="search" aria-describedby="offer-search-help" name="overview_search" maxlength="120" value="<?=esc($overviewSearch)?>"></label>
<button class="btn outline" type="submit">Find software</button>
<span class="hint" id="offer-search-help">Use the product code (SKU) for a specific billing option. Never enter a license key.</span>
<?php if($overviewSearch!==''||$overviewPage>1): ?><a href="<?=esc(admin_url('studio-licenses'))?>#software-overview-title">All software</a><?php endif; ?>
</form>
<?php if($overviewPage>1||$softwareOverviewTruncated): ?>
<nav class="button-row" aria-label="Software overview pages">
<?php foreach([-1=>'Newer products',1=>'Older products'] as $direction=>$caption):
    if($direction<0?$overviewPage===1:!$softwareOverviewTruncated)continue;
    $overviewLink=admin_url('studio-licenses',['overview_page'=>$overviewPage+$direction,'overview_search'=>$overviewSearch]); ?>
<a class="btn outline" href="<?=esc($overviewLink)?>#software-overview-title"><?=esc($caption)?></a>
<?php endforeach; ?><span>Page <?=$overviewPage?></span></nav>
<?php endif; ?>
<?php if(!$softwareOverviewGroups&&($overviewSearch!==''||$overviewPage>1)): ?><p class="notice info">No matching software on this page. Try another name or return to all software.</p>
<?php elseif(!$softwareOverviewGroups): ?><div class="empty-state"><h4>No organized software yet</h4><p>Use Add software to create editions, billing options, licensing rules and shared packages in one guided flow.</p><a class="btn gold" href="<?=esc(admin_url('catalog',['software_wizard_step'=>1]))?>#software-onboarding">Add software</a></div>
<?php else: ?>
<p class="hint">Prices are for one license in USD. A recurring offer requires zero setup fees.</p>
<?php foreach($softwareOverviewGroups as $software): ?>
<article class="admin-summary-panel" aria-label="<?=esc((string)$software['name'])?> software summary">
<div class="card-header"><div><h4><?=esc((string)$software['name'])?></h4><?php if(trim((string)$software['description'])!==''): ?><p><?=esc((string)$software['description'])?></p><?php endif; ?></div><span class="status-badge <?=($software['status']==='active'?'active':($software['status']==='retired'?'expired':'pending'))?>"><?=esc(ucfirst((string)$software['status']))?> · <?=esc(ucfirst((string)$software['visibility']))?></span></div>
<div class="table-wrap"><table><thead><tr><th scope="col">Edition</th><th scope="col">Enabled billing options</th><th scope="col">Status</th></tr></thead><tbody>
<?php foreach($software['editions'] as $edition): ?><tr><th scope="row"><?=esc((string)$edition['name'])?></th><td><?php if(!$edition['offers']): ?><span class="hint">No billing options enabled</span><?php else: ?><div class="button-row"><?php foreach($edition['offers'] as $offer): $termLabel=match($offer['billing_term']){'once'=>'One-time','month'=>'Monthly','year'=>'Annual'};$amount=$offer['amount_cents'];$price=$amount===null?'Price not set':'$'.number_format($amount/100,2); ?><span class="overview-offer"><?php if(!empty($offer['code_match'])): ?><strong data-offer-match>Matching product code</strong><?php endif; ?><span class="chip"><?=esc($termLabel)?> · <?=esc($price)?><?php if($offer['billing_term']==='month'): ?> / month<?php elseif($offer['billing_term']==='year'): ?> / year<?php endif; ?><?php if($offer['catalog_status']!=='published'): ?> · <?=esc(ucfirst((string)$offer['catalog_status']))?><?php endif; ?><?php if($offer['trial_days']>0): ?> · <?=esc((string)$offer['trial_days'])?>-day trial<?php endif; ?></span>
<?php if($offer['setup_cents']>0): ?>
<span class="hint">$<?=number_format($offer['setup_cents']/100,2)?> setup<?php if($offer['billing_term']!=='once'): ?>. <strong>Recurring setup must be zero.</strong><?php elseif($amount!==null): ?>, $<?=number_format(($offer['setup_cents']+$amount)/100,2)?> total<?php endif; ?></span>
<?php endif; ?></span><?php endforeach; ?></div><?php endif; ?></td><td><span class="status-badge <?=($edition['status']==='active'?'active':'expired')?>"><?=esc(ucfirst((string)$edition['status']))?></span></td></tr><?php endforeach; ?>
</tbody></table></div></article>
<?php endforeach; ?>
<?php endif; ?>
<?php endif; ?>
</section>
<?php endif; ?>
<p class="hint">For a new product, use Add software in Catalog &amp; licensing. Its SKU is an internal product code created automatically. Standard licenses do not expire; trial and temporary licenses need an expiration. Internal master keys use a separate owner-only section and must not be delivered to customers.</p>
<p class="hint">Customer purchases, licenses and authorized downloads appear in My Software in the client portal. Administrator client-review access does not become a customer purchase session. Live card charging remains separately gated; a prepared license database does not mean checkout is live.</p>
</section>

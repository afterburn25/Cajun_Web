<?php
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
use CajunWebPro\Foundation\TwentyIInventory\InventoryRead;
provider_settings_manager();
?>
<section class="workspace-card" id="vps-inventory">
<h2>VPS inventory</h2>
<p>Check one list at a time. Each refresh sends one read request to your saved 20i account. Wait at least 30 seconds between requests.</p>
<p>Only server IDs are saved. Coverage is unknown. Missing IDs do not prove a server was deleted. These lists do not assign clients or authorize purchases.</p>
<?php if(!provider_inventory_ready()): ?>
<p>Prepare hosting inventory first.</p>
<?php else: try {
if(!provider_vps_ready()): ?>
<form method="post">
<?php admin_action('provider_inventory_vps_prepare'); ?>
<button class="btn gold">Prepare VPS inventory</button></form>
<?php elseif(!$record): ?>
<p>Save a 20i connection to refresh VPS inventory.</p>
<?php else:
foreach([[InventoryRead::VPS_LIST,'list','VPS'],[InventoryRead::MANAGED_VPS_LIST,'managed','Managed VPS']] as [$vpsOperation,$vpsAction,$vpsLabel]):
    [$vpsLatest,$vpsSaved,$vpsIds,$vpsMatches]=provider_vps_view($profileId,$vpsOperation,$vpsComparison); ?>
<h3><?=esc($vpsLabel)?></h3>
<?php if($vpsLatest):
    $vpsReason=match($vpsLatest['reason']??''){
        'authentication'=>'20i refused access. Check the saved key and account permissions.',
        'rate_limited'=>'20i limited requests. Wait before trying again.',
        ''=>'',
        default=>'The list could not be refreshed. Check the connection before trying again.',
    }; ?>
<p>Latest attempt <?=esc($vpsLatest['started_at'])?> UTC &middot; <?=esc($vpsLatest['state']??'no recorded result')?></p>
<?php if($vpsReason!==''): ?><p><?=esc($vpsReason)?></p><?php endif; ?>
<?php endif; ?>
<?php if($vpsSaved): ?>
<p>Observed <?=esc($vpsSaved['started_at'])?> UTC on account revision <?=(int)$vpsSaved['profile_revision']?>.</p>
<?php if(!$vpsMatches||$vpsLatest['id']!==$vpsSaved['id']): ?>
<p class="notice error">Historical list. This observation is over 15 minutes old, or the latest attempt or connection has changed.</p>
<?php endif; ?>
<?php if($vpsSaved['state']==='partial'): ?><p>Partial list. Skipped <?=(int)$vpsSaved['skipped']?> entries.</p><?php endif; ?>
<?php if($vpsIds): ?>
<details><summary>View <?=count($vpsIds)?> observed IDs</summary>
<p style="overflow-wrap:anywhere"><?=esc(implode(', ',$vpsIds))?></p></details>
<?php else: ?><p>No IDs were validated in this response.</p><?php endif; ?>
<?php if($vpsComparison!==null): ?>
<div data-vps-comparison="<?=esc($vpsAction)?>">
<h4>Changes between saved lists</h4>
<p>Compared with <?=esc($vpsComparison['previous_at'])?> UTC on the same account revision.
IDs in both lists: <?=(int)$vpsComparison['both']?>.</p>
<?php if($vpsComparison['partial']): ?>
<p>At least one list was partial. Earlier entries skipped: <?=(int)$vpsComparison['previous_skipped']?>.</p>
<?php endif; ?>
<?php foreach(['later_only'=>'Only in the later list','earlier_only'=>'Only in the earlier list'] as $side=>$heading): ?>
<p style="overflow-wrap:anywhere;max-height:12rem;overflow:auto"<?=$vpsComparison[$side]&&count($vpsComparison[$side])>20?' tabindex="0"':''?>><strong><?=esc($heading)?> (<?=count($vpsComparison[$side])?>)</strong><br>
<?=esc($vpsComparison[$side]?implode(', ',$vpsComparison[$side]):'None')?></p>
<?php endforeach; ?>
<p>Check the provider account before acting. These differences do not prove creation or deletion.</p>
</div>
<?php endif; ?>
<?php else: ?><p>No saved list.</p><?php endif; ?>
<?php if((int)$record['enabled']===1&&$record['has_credentials']): ?>
<form method="post">
<?php admin_action('provider_inventory_vps_'.$vpsAction); ?>
<input type="hidden" name="profile_id" value="<?=esc($profileId)?>">
<input type="hidden" name="revision" value="<?=(int)$record['revision']?>">
<button class="btn outline">Refresh <?=esc($vpsLabel)?> list</button></form>
<?php endif; endforeach; endif;
} catch(RuntimeException $e){if($e instanceof PDOException)throw $e; ?>
<p class="notice error" role="alert">VPS history could not be verified. Restore inventory storage before refreshing.</p>
<?php } endif; ?>
</section>

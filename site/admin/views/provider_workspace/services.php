<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
?>
<div class="provider-hub-group-heading" id="twentyi-hosting"><span class="eyebrow">02 / HOSTING</span><h2>Hosting packages &amp; client links</h2><p>View hosting accounts already created at 20i and link them to clients. This is not your list of plans for sale; use Import 20i plans for the plan catalog.</p></div>
<section class="workspace-card" data-provider-inventory><h2>Hosting package inventory</h2>
<p>An explicit refresh performs one authenticated package-list read against the saved 20i profile and keeps the validated result. Observations are scoped to this saved profile and never claim to be complete account coverage.</p>
<?php if(!$record): ?>
<p>Save your 20i connection in the Connection workspace before refreshing existing services.</p>
<?php elseif(!provider_inventory_ready()): ?>
<p>Prepare durable inventory storage first. Back up your database before adding these tables.</p>
<form method="post"><?php admin_action('provider_inventory_prepare'); ?><?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn gold">Prepare inventory storage</button></form>
<?php else:
$latest=provider_inventory_latest($profileId);$observation=provider_inventory_observation($profileId);
$packages=$observation?provider_inventory_packages($observation['id']):[];
$links=[];foreach(provider_inventory_links($profileId) as $link)$links[(int)$link['package_id']]=$link;
$assignmentReady=$observation&&(int)$record['enabled']===1&&!empty($record['has_credentials'])
    &&(int)$observation['profile_revision']===(int)$record['revision'];
$clients=$assignmentReady?provider_inventory_clients():[];
?>
<?php if($latest): ?><p>Last refresh: <?=badge($latest['state'])?> <?=esc($latest['started_at'])?> UTC · <?=esc($latest['actor_name']??'Former owner')?> · Saved version <?=(int)$latest['profile_revision']?><?php if($latest['reason']!==''): ?> · <?=esc(str_replace('_',' ',$latest['reason']))?><?php endif; ?></p>
<?php if($observation&&(int)$observation['profile_revision']!==(int)$record['revision']): ?><p class="hint">The saved observation below was made under an earlier settings version; refresh under the current version before relying on it.</p><?php endif; ?>
<?php else: ?><p>No inventory refresh has been recorded.</p><?php endif; ?>
<?php if((int)$record['enabled']===1&&$record['has_credentials']): ?>
<form method="post" data-provider-refresh><?php admin_action('provider_inventory_refresh'); ?>
<input type="hidden" name="profile_id" value="<?=esc($profileId)?>"><input type="hidden" name="revision" value="<?=(int)$record['revision']?>">
<?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn gold">Refresh package inventory</button></form>
<p class="hint">One bounded request per refresh. Wait 30 seconds between refreshes; each owner can start up to 20 per hour.</p>
<?php else: ?><p>Save a General API key and allow explicit checks before refreshing inventory.</p><?php endif; ?>
<?php if($observation): ?>
<?php if(!$assignmentReady): ?>
<p class="hint">Client assignments are paused. Enable the connection and refresh inventory under the current settings before linking a package or domain.</p>
<?php elseif(!$clients): ?>
<p class="hint">No active client accounts are available for new links.</p>
<?php endif; ?>
<h3>Observed packages<?=$observation['id']!==($latest['id']??null)?' — earlier than the latest refresh':''?></h3>
<p><?=esc($observation['started_at'])?> UTC · <?=esc($observation['state'])?> · coverage <?=esc($observation['coverage'])?><?php if($observation['skipped']>0): ?> · <?=(int)$observation['skipped']?> skipped<?php endif; ?></p>
<?php if($observation['state']==='partial'): ?><p class="hint">Some reported packages were skipped because they did not match the documented shape. Absence from a partial observation does not prove a package was removed.</p><?php endif; ?>
<?php foreach($packages as $package): $linked=$links[(int)$package['package_id']]??null; ?>
<article class="workspace-card" id="provider-package-<?=(int)$package['package_id']?>"><h3><?=esc($package['name'])?> <span class="workspace-status">#<?=(int)$package['package_id']?></span></h3>
<p><?=esc($package['package_type_name']??'Type unreported')?> · <?=esc((int)$package['enabled']===1?'Enabled':'Disabled')?> · Created <?=esc($package['created_at'])?><?php if($package['names']): ?> · <?=esc(implode(', ',$package['names']))?><?php endif; ?></p>
<?php if($package['package_labels']||$package['stack_users']): ?><p class="hint"><?php if($package['package_labels']): ?>Labels: <?=esc(implode(', ',$package['package_labels']))?><?php endif; ?><?php if($package['stack_users']): ?> Stack users: <?=esc(implode(', ',$package['stack_users']))?><?php endif; ?></p><?php endif; ?>
<?php if($linked): $linkStale=!provider_inventory_link_context_matches($linked,$record,$observation); ?><p><?=badge('linked')?> <?=esc($linked['client_name'])?> · linked <?=esc($linked['linked_at'])?> UTC by <?=esc($linked['linked_by_name']??'Former owner')?><?=$linkStale?' · '.badge('requires re-approval'):''?></p>
<?php if($linkStale): ?><p class="hint">Provider settings changed after this link was approved, so the client view is suspended. Verify this package still belongs to the intended client under the current provider account, then re-approve it.</p>
<?php if($assignmentReady): ?><form method="post"><?php admin_action('provider_inventory_relink'); ?><input type="hidden" name="link_id" value="<?=esc($linked['id'])?>"><input type="hidden" name="revision" value="<?=(int)$record['revision']?>"><?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Re-approve link</button></form><?php else: ?><p class="hint">Refresh the inventory under the current settings before re-approving.</p><?php endif; ?>
<?php endif; ?>
<form method="post"><?php admin_action('provider_inventory_unlink'); ?><input type="hidden" name="link_id" value="<?=esc($linked['id'])?>"><?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Unlink service</button></form>
<?php elseif($clients): ?><form method="post"><?php admin_action('provider_inventory_link'); ?>
<input type="hidden" name="profile_id" value="<?=esc($profileId)?>"><input type="hidden" name="revision" value="<?=(int)$record['revision']?>"><input type="hidden" name="package_id" value="<?=(int)$package['package_id']?>">
<label>Client account<select name="client_id" required><option value="">Choose a client</option><?php foreach($clients as $client): ?><option value="<?=(int)$client['id']?>"><?=esc($client['name'].' · '.$client['email'])?></option><?php endforeach; ?></select></label>
<?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Link to client</button></form>
<?php endif; ?></article>
<?php endforeach; ?>
<?php $observedIds=[];foreach($packages as $package)$observedIds[(int)$package['package_id']]=true;
$staleLinks=[];foreach($links as $linked)if(!isset($observedIds[(int)$linked['package_id']]))$staleLinks[]=$linked;
if($staleLinks): ?><h3>Linked services not in the latest observation</h3>
<p class="hint">These mappings were approved earlier but the package was absent from the last good read. Absence does not prove the package was removed; refresh again or unlink the mapping.</p>
<?php foreach($staleLinks as $linked): ?><article class="workspace-card"><h3>Service #<?=(int)$linked['package_id']?></h3>
<p><?=badge('linked')?> <?=esc($linked['client_name'])?> · linked <?=esc($linked['linked_at'])?> UTC by <?=esc($linked['linked_by_name']??'Former owner')?><?=(int)$linked['profile_revision']!==(int)$record['revision']?' · '.badge('requires re-approval'):''?></p>
<?php if((int)$linked['profile_revision']!==(int)$record['revision']): ?><p class="hint">Provider settings changed after this link was approved. It can be re-approved only if the package appears in a current observation; otherwise remove it.</p><?php endif; ?>
<form method="post"><?php admin_action('provider_inventory_unlink'); ?><input type="hidden" name="link_id" value="<?=esc($linked['id'])?>"><?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Unlink service</button></form></article>
<?php endforeach; ?><?php endif; ?>
<?php $domainLinks=[];foreach(provider_inventory_domain_links($profileId) as $dl)$domainLinks[$dl['domain']]=$dl;
$observedDomains=[];foreach($packages as $package)foreach($package['names'] as $name){$d=strtolower(trim((string)$name));if($d!=='')$observedDomains[$d][(int)$package['package_id']]=true;}
ksort($observedDomains);
if($observedDomains||$domainLinks): ?><h3>Observed domains</h3>
<p class="hint">Domain links assign one observed hosting name to a client independently of the hosting package. These links do not establish registrar ownership or renewal rights. Moving to another package requires removing the old link and explicitly approving the new binding.</p>
<?php foreach($observedDomains as $d=>$pkgIds): foreach(array_keys($pkgIds) as $pkgId): $linked=$domainLinks[$d]??null;$bindingChanged=$linked&&(int)$linked['package_id']!==$pkgId;$linkStale=$linked&&!provider_inventory_link_context_matches($linked,$record,$observation); ?>
<article class="workspace-card"><h3><?=esc($d)?> <span class="workspace-status">package #<?=$pkgId?></span></h3>
<?php if($linked): ?><p><?=badge($bindingChanged?'different package':($linkStale?'requires re-approval':'linked'))?> <?=esc($linked['client_name'])?> · Approved package #<?=(int)$linked['package_id']?> · approved settings version <?=(int)$linked['profile_revision']?> · Current settings version <?=(int)$record['revision']?> · linked <?=esc($linked['linked_at'])?> UTC by <?=esc($linked['linked_by_name']??'Former owner')?></p>
<?php if($bindingChanged): ?><p class="hint">This domain is observed on package #<?=$pkgId?>, but its approval remains on package #<?=(int)$linked['package_id']?>. This package is not approved for that client. Unlink the old binding, verify the intended client and current provider context, then explicitly link the new package.</p>
<?php elseif($linkStale): ?><p class="hint">The approved provider context does not match this current observation, so this link requires re-approval. Verify the domain still belongs to the intended client, then re-approve it.</p>
<?php if($assignmentReady): ?><form method="post"><?php admin_action('provider_inventory_domain_relink'); ?><input type="hidden" name="link_id" value="<?=esc($linked['id'])?>"><input type="hidden" name="revision" value="<?=(int)$record['revision']?>"><?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Re-approve domain link</button></form><?php else: ?><p class="hint">Refresh the inventory under the current settings before re-approving.</p><?php endif; ?>
<?php endif; ?>
<form method="post"><?php admin_action('provider_inventory_domain_unlink'); ?><input type="hidden" name="link_id" value="<?=esc($linked['id'])?>"><?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Unlink domain</button></form>
<?php elseif($clients): ?><form method="post"><?php admin_action('provider_inventory_domain_link'); ?>
<input type="hidden" name="profile_id" value="<?=esc($profileId)?>"><input type="hidden" name="revision" value="<?=(int)$record['revision']?>"><input type="hidden" name="package_id" value="<?=$pkgId?>"><input type="hidden" name="domain" value="<?=esc($d)?>">
<label>Client account<select name="client_id" required><option value="">Choose a client</option><?php foreach($clients as $client): ?><option value="<?=(int)$client['id']?>"><?=esc($client['name'].' · '.$client['email'])?></option><?php endforeach; ?></select></label>
<?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Link domain to client</button></form>
<?php endif; ?></article>
<?php endforeach; endforeach; ?>
<?php $staleDomains=array_diff(array_keys($domainLinks),array_keys($observedDomains));if($staleDomains): ?><h4>Linked domains not in the latest observation</h4>
<p class="hint">These domain mappings were approved earlier but the name is absent from the last good read. Absence does not prove the domain was removed; refresh again or unlink the mapping.</p>
<?php foreach($staleDomains as $d): $linked=$domainLinks[$d]; ?><article class="workspace-card"><h3><?=esc($d)?> · Approved package #<?=(int)$linked['package_id']?></h3>
<p><?=badge('linked')?> <?=esc($linked['client_name'])?> · linked <?=esc($linked['linked_at'])?> UTC by <?=esc($linked['linked_by_name']??'Former owner')?><?=(int)$linked['profile_revision']!==(int)$record['revision']?' · '.badge('requires re-approval'):''?></p>
<form method="post"><?php admin_action('provider_inventory_domain_unlink'); ?><input type="hidden" name="link_id" value="<?=esc($linked['id'])?>"><?php admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Unlink domain</button></form></article>
<?php endforeach; ?><?php endif; ?>
<?php endif; ?>
<?php endif; ?>
<?php
// Both histories remain available when the latest observation is missing.
// Retain only validated history page numbers when switching between lists.
$historyPages=[];
foreach(['package_page','domain_page','refresh_page'] as $key){
    $raw=$_GET[$key]??null;
    if(is_string($raw)&&preg_match('/^[1-9][0-9]{0,5}$/D',$raw)&&(int)$raw<=100000)$historyPages[$key]=(int)$raw;
}
foreach(['package','domain'] as $kind):
    $pageKey=$kind.'_page';$eventPage=$historyPages[$pageKey]??1;
    $events=$kind==='package'?provider_inventory_link_events($profileId,$eventPage):provider_inventory_domain_link_events($profileId,$eventPage);
    if(!$events&&$eventPage===1)continue;
    $sectionId='provider-'.$kind.'-history';
    $pageUrl=static fn(int $page):string=>admin_url('provider-settings',['section'=>'services',$pageKey=>$page]+$historyPages).'#'.$sectionId;
?>
<section id="<?=$sectionId?>" tabindex="-1" aria-label="<?=ucfirst($kind)?> assignment history">
<div class="provider-hub-group-heading">
<?php if($kind==='package'): ?><h3>Link history</h3><?php else: ?><h3>Domain link history</h3><?php endif; ?>
<p class="hint">Saved local assignments, newest first. Linking or unlinking does not change the provider service.</p></div>
<?php if(!$events): ?><p>No assignments on this page.</p><?php endif; ?>
<?php foreach(array_slice($events,0,20) as $event): ?>
<p data-assignment-event><?=esc($event['recorded_at'])?> UTC · <?=esc(match($event['event']){'link'=>'Linked','relink'=>'Re-approved','unlink'=>'Unlinked',default=>'Unknown action'})?> <?php if($kind==='domain'): ?><?=esc($event['domain'])?> · <?php endif; ?>package #<?=(int)$event['package_id']?>
 · <?=esc($event['client_name']??'Former client')?> · <?=esc($event['actor_name']??'Former owner')?></p>
<?php endforeach; ?>
<nav class="button-row" aria-label="<?=ucfirst($kind)?> history pages">
<?php if($eventPage>1): ?><a class="btn outline" href="<?=esc($pageUrl(1))?>">Latest <?=$kind?> links</a>
<a class="btn outline" href="<?=esc($pageUrl($eventPage-1))?>">Newer <?=$kind?> links</a><?php endif; ?>
<span>Page <?=$eventPage?></span>
<?php if(count($events)>20&&$eventPage<100000): ?><a class="btn outline" href="<?=esc($pageUrl($eventPage+1))?>">Older <?=$kind?> links</a><?php endif; ?>
</nav></section>
<?php endforeach; ?>
<?php $refreshPage=max(1,min((int)($_GET['refresh_page']??1),100000));$history=provider_inventory_history($profileId,$refreshPage);if($history): ?>
<section id="provider-refresh-history" data-provider-refresh-history aria-labelledby="provider-refresh-history-title">
<div class="card-header"><div><h3 id="provider-refresh-history-title">Refresh history</h3><p class="hint">Saved package-inventory refresh evidence, newest first. Results describe the recorded read, not current provider health.</p></div><span class="chip"><?=min(20,count($history))?> shown</span></div>
<div class="table-wrap"><table>
<caption class="sr-only">Saved package inventory refresh history</caption>
<thead><tr><th scope="col">Started</th><th scope="col">Outcome</th><th scope="col">Saved result</th><th scope="col">Settings</th><th scope="col">Owner</th></tr></thead><tbody>
<?php foreach(array_slice($history,0,20) as $row): ?><tr data-provider-refresh-history-row>
<td data-label="Started"><time datetime="<?=esc(str_replace(' ','T',$row['started_at']).'Z')?>"><?=esc($row['started_at'])?> UTC</time></td>
<td data-label="Outcome"><?=badge($row['state'])?></td>
<td data-label="Saved result"><?php if(in_array($row['state'],['complete','partial'],true)): ?><?=(int)$row['package_count']?> package<?=((int)$row['package_count']===1?'':'s')?><?=$row['skipped']>0?' · '.(int)$row['skipped'].' skipped':''?><?php elseif($row['reason']!==''): ?><?=esc(str_replace('_',' ',$row['reason']))?><?php else: ?>No package inventory saved<?php endif; ?></td>
<td data-label="Settings">Version <?=(int)$row['profile_revision']?></td>
<td data-label="Owner"><?=esc($row['actor_name']??'Former owner')?></td>
</tr><?php endforeach; ?>
</tbody></table></div>
<nav class="button-row" aria-label="Refresh history pages"><?php if($refreshPage>1): ?><a class="btn outline" href="<?=esc(admin_url('provider-settings',['section'=>'services','refresh_page'=>$refreshPage-1]))?>#provider-refresh-history">Newer refreshes</a><?php endif; ?><?php if(count($history)>20): ?><a class="btn outline" href="<?=esc(admin_url('provider-settings',['section'=>'services','refresh_page'=>$refreshPage+1]))?>#provider-refresh-history">Older refreshes</a><?php endif; ?></nav>
</section>
<?php endif; ?>
<?php endif; ?></section>
<?php require CWP_CODE_ROOT.'/admin/views/provider_schedule.php'; ?>

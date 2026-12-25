<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
$filter=is_string($_GET['status']??null)?$_GET['status']:'active';if (!in_array($filter,['active','all','requested','confirmed','declined','cancelled'],true))$filter='active';
$search=is_string($_GET['q']??null)?trim($_GET['q']):'';$search=substr($search,0,80);while($search!==''&&preg_match('//u',$search)!==1)$search=substr($search,0,-1);
$page=max(1,min((int)($_GET['page']??1),100000));$params=[];$conditions=[];
if ($filter==='active') {$conditions[]="a.status IN ('requested','confirmed') AND a.ends_at>?";$params[] = time();}elseif ($filter!=='all') {$conditions[]='a.status=?';$params[]=$filter;}
if ($search!=='') {$conditions[]="(l.name LIKE ? ESCAPE '=' OR l.email LIKE ? ESCAPE '=' OR l.reference LIKE ? ESCAPE '=')";$pattern='%'.strtr($search,['='=>'==','%'=>'=%','_'=>'=_']).'%';array_push($params,$pattern,$pattern,$pattern);}
$where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
$rows=all('SELECT a.lead_id,a.status,a.starts_at,a.ends_at,a.timezone,l.name,l.email,l.reference FROM '.table('appointments').' a JOIN '.table('leads').' l ON l.id=a.lead_id'.$where.' ORDER BY a.starts_at,a.id LIMIT 26 OFFSET '.(($page-1)*25),$params);$settings=appointments_settings();
$visible=array_slice($rows,0,25);$requested=count(array_filter($visible,static fn(array $row):bool=>$row['status']==='requested'));$confirmed=count(array_filter($visible,static fn(array $row):bool=>$row['status']==='confirmed'));
?>
<div class="admin-toolbar">
    <div><p class="admin-intro">Review consultation requests, saved decisions and upcoming studio appointments without implying that a customer message or calendar invitation was sent.</p><?php admin_help('Consultation calendar','Pending requests reserve their offered time until staff confirm, decline, cancel or reschedule them. Contact the prospect separately about every decision.'); ?></div>
</div>
<section class="admin-summary-panel" aria-labelledby="consultation-summary-title">
    <div class="card-header"><div><h2 id="consultation-summary-title">Calendar status</h2><p class="hint"><?=count($visible)?> appointment<?=count($visible)===1?'':'s'?> on this page · <?=$requested?> pending · <?=$confirmed?> confirmed</p></div><?=badge((int)$settings['enabled']?'enabled':'disabled')?></div>
    <p><?=(int)$settings['enabled']?'Public slot requests are enabled.':'Public slot requests are disabled; visitors can still send time preferences.'?> Pending requests hold their time until a staff decision.</p>
</section>
<form class="filter-form admin-card" method="get" action="<?=esc(site_url('admin/index.php'))?>"><input type="hidden" name="view" value="consultations"><?php admin_input('q','Search name, email or inquiry',$search,'search','maxlength="80" autocomplete="off"'); ?><?php admin_select('status','Show appointments',['active'=>'Upcoming active','all'=>'All appointments','requested'=>'Pending requests','confirmed'=>'Confirmed','declined'=>'Declined','cancelled'=>'Cancelled'],$filter); ?><button class="btn outline small">Apply filters</button></form>
<?php if (!$visible): empty_admin($search!==''?'No appointments match these filters.':'No appointments in this view.','Open a Consultation request from Inquiries to schedule an older request.',admin_url('leads'),'Open inquiries'); else: ?>
<div class="admin-card table-wrap" role="region" aria-label="Consultation appointments" tabindex="0"><table>
    <caption class="sr-only">Consultation appointments matching the selected filters</caption>
    <thead><tr><th scope="col">Prospect</th><th scope="col">Appointment</th><th scope="col">Status</th><th scope="col">Inquiry</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody><?php foreach ($visible as $row): ?><tr>
        <td data-label="Prospect"><strong><?=esc($row['name'])?></strong><small><?=esc($row['email'])?></small></td>
        <td data-label="Appointment"><?=esc(appointments_label((int)$row['starts_at'],(int)$row['ends_at'],$row['timezone']))?><small><?=esc($row['timezone'])?></small></td>
        <td data-label="Status"><?=badge($row['status'])?></td>
        <td data-label="Inquiry"><?=esc($row['reference'])?></td>
        <td data-label="Actions"><a class="row-link" href="<?=esc(admin_url('consultation',['id'=>$row['lead_id']]))?>" aria-label="Open consultation for <?=esc($row['name'])?>, inquiry <?=esc($row['reference'])?>">Open ↗</a></td>
    </tr><?php endforeach; ?></tbody>
</table></div>
<?php endif; ?>
<nav class="pagination" aria-label="Appointment pages"><span>Page <?=$page?></span><?php if ($page>1): ?><a href="<?=esc(admin_url('consultations',['page'=>$page-1,'status'=>$filter,'q'=>$search]))?>">← Previous</a><?php endif; ?><?php if (count($rows)>25): ?><a href="<?=esc(admin_url('consultations',['page'=>$page+1,'status'=>$filter,'q'=>$search]))?>">Next →</a><?php endif; ?></nav>

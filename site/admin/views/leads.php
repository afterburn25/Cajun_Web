<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

$status=is_string($_GET['status']??null)?$_GET['status']:'';
$searchRaw=is_string($_GET['q']??null)?$_GET['q']:'';
$search='';$searchMatch=[];
if(preg_match('//u',$searchRaw)===1&&preg_match('/\A.{0,100}/us',$searchRaw,$searchMatch)===1)$search=(string)$searchMatch[0];
$pg=max(1,(int)($_GET['p']??1));$where='1=1';$params=[];
$allowedStatuses=['new','contacted','qualified','proposal','won','closed','spam'];
$statusOptions=[''=>'All statuses','new'=>'New','contacted'=>'Contacted','qualified'=>'Qualified','proposal'=>'Proposal sent','won'=>'Won','closed'=>'Closed','spam'=>'Spam'];
if(!in_array($status,$allowedStatuses,true))$status='';
$statusFiltered=$status!=='';
if($statusFiltered){$where.=' AND status=?';$params[]=$status;}
if($search!==''){$where.=" AND (name LIKE ? ESCAPE '=' OR email LIKE ? ESCAPE '=' OR company LIKE ? ESCAPE '=' OR reference LIKE ? ESCAPE '=')";$searchLike=strtr($search,['='=>'==','%'=>'=%','_'=>'=_']);for($i=0;$i<4;$i++)$params[]='%'.$searchLike.'%';}
$count=(int)one('SELECT COUNT(*) AS n FROM '.table('leads').' WHERE '.$where,$params)['n'];
$pages=max(1,(int)ceil($count/30));$pg=min($pg,$pages);
$rows=all('SELECT id,name,company,email,service,budget,status,notification_status,created_at FROM '.table('leads').' WHERE '.$where.' ORDER BY id DESC LIMIT 30 OFFSET '.(($pg-1)*30),$params);
$filtered=$statusFiltered||$search!=='';
$countLabel=$count===1?'1 inquiry':$count.' inquiries';
?>
<div class="admin-toolbar">
    <div>
        <p class="admin-intro">Review every saved website inquiry, its notification outcome and the next studio follow-up. Each inquiry is stored before email notification is attempted.</p>
        <?php admin_component_help('Inquiry records','Search the saved prospect details and open an inquiry to update its working status or private studio notes.',['effect'=>'Filters change only this administration list. They do not edit, notify, convert or delete an inquiry.','consequence'=>'An accepted notification means the configured mail service accepted the message; it does not confirm inbox delivery.']); ?>
    </div>
    <form method="post" action="<?=esc(admin_url('leads'))?>"><?php admin_action('leads_export');?><button class="btn outline small" type="submit">Export All Inquiries ↓</button></form>
</div>

<section class="admin-summary-panel" aria-labelledby="inquiry-queue-title">
    <div class="card-header"><div><h2 id="inquiry-queue-title">Inquiry queue</h2><p class="hint"><?=$countLabel?> · Page <?=$pg?> of <?=$pages?></p></div><span class="chip"><?=$filtered?'FILTERED':'ALL INQUIRIES'?></span></div>
</section>

<form class="filter-form admin-card" method="get" action="<?=esc(site_url('admin/index.php'))?>" role="search" aria-label="Filter inquiries">
    <input type="hidden" name="view" value="leads">
    <div class="inquiry-filter__search" style="flex:2 1 0;min-width:0"><?php admin_component_input('inquiry-filter','q','Find an inquiry',$search,'search',['placeholder'=>'Name, company, email or reference','maxlength'=>100]); ?></div>
    <div class="inquiry-filter__status" style="flex:1 1 0;min-width:0"><?php admin_component_select('inquiry-filter','status','Status',$statusOptions,$status); ?></div>
    <div class="admin-field inquiry-filter__actions"><div class="admin-page-actions"><button class="btn outline small" type="submit">Filter →</button><?php if($filtered):?><a class="btn outline small" href="<?=esc(admin_url('leads'))?>">Clear filters</a><?php endif;?></div></div>
</form>

<?php if(!$rows):
    if($filtered)admin_component_empty_state('No inquiries match these filters.','Try a different name, company, email, reference or status.',admin_url('leads'),'Clear filters');
    else admin_component_empty_state('No inquiries in this view.','New conversations from your website will appear here.');
else: ?>
<div class="admin-card table-wrap" role="region" aria-labelledby="inquiry-table-caption" tabindex="0"><table>
    <caption class="sr-only" id="inquiry-table-caption">Saved inquiries, requested projects, statuses and notification outcomes</caption>
    <thead><tr><th scope="col">Name / Business</th><th scope="col">Project</th><th scope="col">Status</th><th scope="col">Notification</th><th scope="col">Received</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
    <tbody><?php foreach($rows as $l):?><tr>
        <td data-label="Name / Business"><strong><?=esc($l['name'])?></strong><small><?=esc($l['company']?:$l['email'])?></small></td>
        <td data-label="Project"><?=esc($l['service'])?><small><?=esc($l['budget'])?></small></td>
        <td data-label="Status"><?=badge($l['status'])?></td>
        <td data-label="Notification"><?=badge($l['notification_status'])?></td>
        <td data-label="Received"><?=esc(format_date($l['created_at']))?></td>
        <td data-label="Actions"><a class="row-link" href="<?=esc(admin_url('lead',['id'=>$l['id']]))?>" aria-label="Open inquiry from <?=esc($l['name'])?>, record <?=esc($l['id'])?>">Open ↗</a></td>
    </tr><?php endforeach;?></tbody>
</table></div>
<nav class="pagination" aria-label="Inquiry pages"><span><?=$countLabel?> · Page <?=$pg?> of <?=$pages?></span><?php if($pg>1):?><a href="<?=esc(admin_url('leads',['status'=>$status,'q'=>$search,'p'=>$pg-1]))?>">← Previous</a><?php endif;if($pg<$pages):?><a href="<?=esc(admin_url('leads',['status'=>$status,'q'=>$search,'p'=>$pg+1]))?>">Next →</a><?php endif;?></nav>
<?php endif;

<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

$id=gint($_GET,'id',1,2147483647);
$j=studio_job($id);
$projectClient=one('SELECT id,name,active FROM '.table('studio_clients').' WHERE id=?',[$j['client_id']]);
$versionCount=(int)(one('SELECT COUNT(*) AS n FROM '.table('studio_versions').' WHERE job_id=?',[$id])['n']??0);
$messageCount=(int)(one('SELECT COUNT(*) AS n FROM '.table('studio_messages').' WHERE job_id=?',[$id])['n']??0);
$fileCount=(int)(one('SELECT COUNT(*) AS n FROM '.table('studio_files').' WHERE job_id=?',[$id])['n']??0);
$invoiceCount=(int)(one('SELECT COUNT(*) AS n FROM '.table('studio_invoices').' WHERE job_id=?',[$id])['n']??0);
?>
<div class="admin-toolbar" data-project-header>
  <p>Review the project history, client conversation, private files, approval versions and billing records in one protected workspace.</p>
  <div class="admin-page-actions"><a class="btn outline small" href="<?=esc(admin_url('studio-clients'))?>">Back to clients</a><a class="btn gold small" href="<?=esc(admin_url('deliveries',['job_id'=>$id]))?>">Website deliveries →</a></div>
</div>
<section class="admin-card" data-project-summary>
  <div class="card-header"><h2><?=esc($j['title'])?></h2><?=badge((string)$j['stage'])?></div>
  <dl class="lead-facts">
    <div><dt>Client</dt><dd><?=esc($projectClient['name']??'Unavailable client')?></dd></div>
    <div><dt>Client access</dt><dd><?=isset($projectClient['active'])&&((int)$projectClient['active']===1)?'Active':'Inactive'?></dd></div>
    <div><dt>Created</dt><dd><?=esc((string)($j['created_at']??'Not recorded'))?> UTC</dd></div>
    <div><dt>Last updated</dt><dd><?=esc((string)($j['updated_at']??'Not recorded'))?> UTC</dd></div>
  </dl>
</section>
<div class="metric-grid" role="group" aria-label="Project record totals">
  <div class="metric"><div><span>Versions</span></div><strong><?=$versionCount?></strong><p>Published reviews and proposals</p></div>
  <div class="metric"><div><span>Messages</span></div><strong><?=$messageCount?></strong><p>Recorded client conversation</p></div>
  <div class="metric"><div><span>Files</span></div><strong><?=$fileCount?></strong><p>Private project documents</p></div>
  <div class="metric"><div><span>Invoices</span></div><strong><?=$invoiceCount?></strong><p>Manual project invoices</p></div>
</div>
<section data-project-editor>
<?php try{
    if(project_progress_mode()){
        [$page,$focus]=project_progress_query($_GET);$progress=project_progress_staff_get($id,$page,$focus);project_progress_editor($progress);project_progress_timeline($progress,true,$focus);
    }else{
        echo '<p class="notice info">Dated history is not enabled. An owner can enable it in Version &amp; database.</p>';?>
        <section class="workspace-card"><form method="post"><?php admin_action('studio_job');studio_hidden('id',$id);studio_hidden('client_id',$j['client_id']);admin_input('title','Project title',$j['title']);admin_select('stage','Stage',studio_stages(),$j['stage']);admin_textarea('summary','Summary',$j['summary']);admin_textarea('milestones','Milestones',$j['milestones']);?><button class="btn gold">Save project</button></form></section>
    <?php }
}catch(InvalidArgumentException|RuntimeException $e){
    if($e instanceof PDOException){report_error($e);$message='Project history is unavailable. Existing details were preserved.';}else $message=$e->getMessage();
    echo '<p class="notice error" role="alert">'.esc($message).'</p>';
}?>
</section>
<?php require CWP_CODE_ROOT.'/admin/views/studio/private_notes.php'; ?>
<div class="workspace-grid">
  <section class="workspace-card" data-project-versions><h2>Publish a design or proposal version</h2><p>Published versions are immutable. To revise, publish a new version; pending older versions cannot be approved.</p><form method="post"><?php admin_action('studio_publish');studio_hidden('job_id',$id);admin_select('kind','Review type',['design'=>'Design','proposal'=>'Proposal'],'design');admin_input('title','Version title','','text','required');admin_textarea('body','Design details / proposal scope','',8,30000);admin_input('preview_url','HTTPS preview link (optional)','','url');?><button class="btn gold">Publish new version</button></form><?php foreach(all('SELECT * FROM '.table('studio_versions').' WHERE job_id=? ORDER BY id DESC',[$id]) as $version)echo '<div class="workspace-version" id="review-'.(int)$version['id'].'"><strong>'.esc($version['kind'].' v'.$version['version_no'].' · '.$version['title']).'</strong><p>'.esc($version['decision']).' · '.esc($version['feedback']).'</p></div>';?></section>
  <section class="workspace-card" data-project-conversation><h2>Conversation</h2><?php foreach(all((contacts_ready()?'SELECT m.*,ct.name AS contact_name FROM '.table('studio_messages').' m LEFT JOIN '.table('studio_contacts').' ct ON m.author_type=\'contact\' AND ct.id=m.author_id WHERE m.job_id=? ORDER BY (m.id=?) DESC,m.id DESC LIMIT 100':'SELECT * FROM '.table('studio_messages').' WHERE job_id=? ORDER BY (id=?) DESC,id DESC LIMIT 100'),[$id,(int)($_GET['focus_message']??0)]) as $message)echo '<div class="workspace-message" id="message-'.(int)$message['id'].'"><small>'.esc(($message['author_type']==='contact'?($message['contact_name']??'contact').' (contact)':$message['author_type']).' · '.$message['created_at']).' UTC</small>'.esc($message['body']).'</div>';?><form method="post"><?php admin_action('studio_message');studio_hidden('job_id',$id);admin_textarea('body','Message');?><button class="btn gold">Save message to workspace</button></form><h3>Private files</h3><?php foreach(all('SELECT * FROM '.table('studio_files').' WHERE job_id=?',[$id]) as $file)echo '<p id="file-'.esc($file['id']).'"><a href="'.esc(admin_url('studio-job',['id'=>$id,'file'=>$file['id']])).'">'.esc($file['original_name']).' ↓</a></p>';?><form method="post" enctype="multipart/form-data"><?php admin_action('studio_upload');studio_hidden('job_id',$id);?><label>PDF, PNG or JPEG, up to 8 MB<input name="document" type="file" required accept=".pdf,.png,.jpg,.jpeg"></label><button class="btn outline">Upload privately</button></form></section>
</div>
<section class="workspace-card" data-project-invoices><h2>Manual invoices</h2><?php catalog_project_entry($id);if(payments_ready()&&staff_can('payments.manage'))echo '<p><a href="'.esc(admin_url('payments')).'">Prepare an invoice payment request</a></p>';?><p>No card charging or recurring billing is enabled. Mark paid only after independently verifying payment.</p><form method="post"><?php admin_action('studio_invoice');studio_hidden('job_id',$id);admin_input('title','Invoice title');admin_input('amount','Amount in USD (for example 125.00)');admin_textarea('instructions','Payment instructions');?><button class="btn gold">Issue invoice</button></form><?php foreach(all('SELECT * FROM '.table('studio_invoices').' WHERE job_id=? ORDER BY id DESC',[$id]) as $invoice):?><div class="workspace-version" id="invoice-<?=(int)$invoice['id']?>"><h3><?=esc($invoice['reference'].' · '.$invoice['title'])?></h3><p>$<?=gmoney((int)$invoice['amount_cents'])?> USD · <?=esc($invoice['status'])?></p><?php catalog_invoice_view($invoice);catalog_void_form($invoice);if(ledger_ready()&&staff_can('payments.manage'))echo '<p><a href="'.esc(admin_url('invoice-payments',['invoice_id'=>$invoice['id']])).'">Review balance and payment history</a></p>';if(!ledger_ready()&&$invoice['status']==='issued'&&(!catalog_snapshot((int)$invoice['id'])||staff_can('catalog.manage'))):?><form method="post"><?php admin_action('studio_paid');studio_hidden('job_id',$id);studio_hidden('invoice_id',$invoice['id']);admin_input('paid_note','Verified payment reference');admin_check('confirm','I independently verified that payment was received.',false);?><button class="btn outline">Record received payment</button></form><?php endif;?></div><?php endforeach;?></section>

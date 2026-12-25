<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

$requestedSearch=is_string($_GET['q']??null)?$_GET['q']:'';
$clientSearch=!str_contains($requestedSearch,"\0")&&preg_match('//u',$requestedSearch)===1?trim($requestedSearch):'';
if($clientSearch!==''&&preg_match('/^.{0,120}/us',$clientSearch,$match)===1)$clientSearch=$match[0];
$requestedStatus=is_string($_GET['status']??null)?$_GET['status']:'';
$clientStatus=in_array($requestedStatus,['active','inactive'],true)?$requestedStatus:'';
$focusClient=is_string($_GET['client']??null)&&ctype_digit($_GET['client'])?min(2147483647,(int)$_GET['client']):0;
$clientWhere=[];$clientValues=[];
if($clientStatus!=='')$clientWhere[]='active='.(($clientStatus==='active')?'1':'0');
if($clientSearch!==''){
    $literalSearch=strtr($clientSearch,['='=>'==','%'=>'=%','_'=>'=_']);
    $clientWhere[]="(name LIKE ? ESCAPE '=' OR email LIKE ? ESCAPE '=')";
    $clientValues[]='%'.$literalSearch.'%';$clientValues[]='%'.$literalSearch.'%';
}
$visibleClients=all('SELECT id,name,email,active,auth_version,CASE WHEN invite_hash IS NULL THEN 0 ELSE 1 END AS invitation_pending FROM '.table('studio_clients').($clientWhere?' WHERE '.implode(' AND ',$clientWhere):'').' ORDER BY id DESC LIMIT 100',$clientValues);
$contactsAvailable=contacts_ready();$jobsByClient=[];$contactsByClient=[];$jobsMoreByClient=[];$contactsMoreByClient=[];
foreach($visibleClients as $client){
    $clientId=(int)$client['id'];
    $clientJobs=all('SELECT id,client_id,title,stage FROM '.table('studio_jobs').' WHERE client_id=? ORDER BY id DESC LIMIT 101',[$clientId]);
    $jobsMoreByClient[$clientId]=count($clientJobs)>100;$jobsByClient[$clientId]=array_slice($clientJobs,0,100);
    if($contactsAvailable){
        $clientContacts=all('SELECT id,client_id,name,email,permissions,enabled,auth_version,CASE WHEN invite_hash IS NULL THEN 0 ELSE 1 END AS invitation_pending FROM '.table('studio_contacts').' WHERE client_id=? ORDER BY id LIMIT 101',[$clientId]);
        $contactsMoreByClient[$clientId]=count($clientContacts)>100;$contactsByClient[$clientId]=array_slice($clientContacts,0,100);
    }
}
$clientCount=(int)(one('SELECT COUNT(*) AS n FROM '.table('studio_clients'))['n']??0);
$activeClients=(int)(one('SELECT COUNT(*) AS n FROM '.table('studio_clients').' WHERE active=1')['n']??0);
$projectCount=(int)(one('SELECT COUNT(*) AS n FROM '.table('studio_jobs'))['n']??0);
$contactCount=$contactsAvailable?(int)(one('SELECT COUNT(*) AS n FROM '.table('studio_contacts'))['n']??0):null;

if(isset($GLOBALS['cwp_client_attempt'])){
    $attempt=$GLOBALS['cwp_client_attempt'];
    echo '<section class="admin-card" data-client-unsaved><h2>Your unsaved client details</h2><p>Copy any details you want to keep. The forms below show the currently saved accounts.</p><dl class="lead-facts"><div><dt>Name</dt><dd>'.esc($attempt['name']).'</dd></div><div><dt>Email</dt><dd>'.esc($attempt['email']).'</dd></div><div><dt>Requested access</dt><dd>'.($attempt['active']?'Active':'Inactive').'</dd></div></dl></section>';
}
if(isset($_SESSION['studio_invite_link'])){
    $link=$_SESSION['studio_invite_link'];unset($_SESSION['studio_invite_link']);
    echo '<div class="notice info" role="status"><strong>Private invitation displayed once.</strong> Copy and share this link directly; this page does not send customer email: <a rel="noreferrer" href="'.esc($link).'">'.esc($link).'</a></div>';
}
?>
<div class="admin-toolbar" data-client-projects-header>
  <div><p>Manage customer access and the projects connected to each account. Invitations are displayed once and are never emailed automatically.</p><p class="hint">The list shows at most the latest 100 matching clients, newest first. Older records remain stored.</p></div>
  <div class="admin-page-actions"><a class="btn outline small" href="<?=esc(admin_url('studio-clients',['new_client'=>1]))?>#add-client">Add client</a><a class="btn gold small" href="<?=esc(admin_url('studio-clients',['new_project'=>1]))?>#add-project">Create project</a></div>
</div>
<div class="metric-grid" aria-label="Client and project totals">
  <div class="metric"><div><span>Clients</span></div><strong><?=$clientCount?></strong><p>Saved customer accounts</p></div>
  <div class="metric"><div><span>Active</span></div><strong><?=$activeClients?></strong><p>Accounts allowed to sign in</p></div>
  <div class="metric"><div><span>Projects</span></div><strong><?=$projectCount?></strong><p>Projects across all clients</p></div>
  <div class="metric"><div><span>Contacts</span></div><strong><?=$contactCount===null?'—':$contactCount?></strong><p><?=$contactsAvailable?'Saved additional contacts':'Contact storage not prepared'?></p></div>
</div>
<div class="workspace-grid" data-client-project-create>
  <details class="admin-card" id="add-client"<?=(isset($_GET['new_client'])||isset($GLOBALS['cwp_client_attempt']))?' open':''?>>
    <summary>Add a client account</summary>
    <p class="hint">Create the account first, then generate a private invitation only when you are ready to share it directly.</p>
    <form method="post"><?php admin_action('studio_client');studio_hidden('id',0);studio_hidden('expected','');admin_input('name','Name','','text','required maxlength="120"');admin_input('email','Email','','email','required maxlength="190"');?><button class="btn gold">Create client</button></form>
  </details>
  <details class="admin-card" id="add-project"<?=isset($_GET['new_project'])?' open':''?>>
    <summary>Create a client project</summary>
    <p class="hint">Projects remain private to authorized administrators and the assigned client account.</p>
    <?php try{
      $projectProgress=project_progress_mode();$projectClientWhere=$projectProgress?['active=1']:[];$projectClientValues=[];
      if($clientSearch!==''){$projectClientWhere[]="(name LIKE ? ESCAPE '=' OR email LIKE ? ESCAPE '=')";$projectClientValues=['%'.$literalSearch.'%','%'.$literalSearch.'%'];}
      $projectClientRows=all('SELECT id,name FROM '.table('studio_clients').($projectClientWhere?' WHERE '.implode(' AND ',$projectClientWhere):'').' ORDER BY name,id LIMIT 101',$projectClientValues);
      $projectClientsMore=count($projectClientRows)>100;$projectClientOptions=array_column(array_slice($projectClientRows,0,100),'name','id');
      if($projectProgress)project_progress_editor(null,$projectClientOptions);else{?>
      <form method="post"><?php admin_action('studio_job');studio_hidden('id',0);admin_select('client_id','Client',$projectClientOptions,'');admin_input('title','Project title','','text','required maxlength="160"');admin_select('stage','Stage',studio_stages(),'discovery');admin_textarea('summary','Summary');admin_textarea('milestones','Milestones');?><button class="btn gold">Create project</button></form>
      <?php }if($projectClientsMore):?><p class="hint">More than 100 <?=$projectProgress?'active ':''?>clients<?=$clientSearch!==''?' match the current search':''?>. Showing the first 100 alphabetically; use Search clients below to narrow the choices.</p><?php endif;
    }catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException)report_error($e);echo '<p class="notice error" role="alert">Project creation is unavailable until project history storage is reviewed.</p>';}?>
  </details>
</div>
<form method="get" class="admin-card filter-form" data-client-filters>
  <input type="hidden" name="view" value="studio-clients">
  <?php admin_input('q','Search clients',$clientSearch,'search','maxlength="120" placeholder="Name or email"');admin_select('status','Account status',[''=>'All accounts','active'=>'Active','inactive'=>'Inactive'],$clientStatus);?>
  <button class="btn outline">Filter clients</button>
</form>
<?php if(!$visibleClients): ?>
  <div class="admin-empty" data-client-empty><h2>No matching clients</h2><p><?=($clientSearch!==''||$clientStatus!=='')?'Clear or adjust the filters to return to the saved client list.':'Create the first client account to begin a private project workspace.'?></p><a class="btn gold small" href="<?=esc(($clientSearch!==''||$clientStatus!=='')?admin_url('studio-clients'):admin_url('studio-clients',['new_client'=>1]).'#add-client')?>"><?=($clientSearch!==''||$clientStatus!=='')?'Clear filters':'Add the first client'?></a></div>
<?php else: ?>
  <div class="admin-card table-wrap" data-client-table>
    <table><caption class="sr-only">Filtered client accounts</caption><thead><tr><th scope="col">Client</th><th scope="col">Access</th><th scope="col">Projects</th><th scope="col">Contacts</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead><tbody>
    <?php foreach($visibleClients as $client):$clientId=(int)$client['id'];$clientJobs=$jobsByClient[$clientId]??[];$clientContacts=$contactsByClient[$clientId]??[];?>
      <tr><td data-label="Client"><strong><?=esc($client['name'])?></strong><small><?=esc($client['email'])?></small></td><td data-label="Access"><?=badge((int)$client['active']===1?'active':'inactive')?><small><?=(int)$client['active']===1?((int)$client['invitation_pending']===1?'Invitation pending':'Sign-in enabled'):'Disabled'?></small></td><td data-label="Projects"><?=count($clientJobs)?><?=($jobsMoreByClient[$clientId]??false)?'+':''?></td><td data-label="Contacts"><?=$contactsAvailable?(count($clientContacts).(($contactsMoreByClient[$clientId]??false)?'+':'')):'—'?></td><td data-label="Actions"><a class="row-link" aria-label="<?=esc('Manage client '.$client['name'].', record #'.$clientId)?>" href="<?=esc(admin_url('studio-clients',['client'=>$clientId,'q'=>$clientSearch,'status'=>$clientStatus]))?>#client-<?=$clientId?>">Manage →</a></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
  <h2 class="subheading">Client account details</h2>
  <div data-client-details>
  <?php foreach($visibleClients as $index=>$client):$clientId=(int)$client['id'];$clientJobs=$jobsByClient[$clientId]??[];$open=$focusClient===$clientId||($focusClient===0&&$index===0);?>
    <details class="workspace-card" id="client-<?=$clientId?>" data-client-card<?=$open?' open':''?>>
      <summary aria-label="<?=esc('Client details for '.$client['name'].', record #'.$clientId)?>"><strong><?=esc($client['name'])?></strong> · <?=esc($client['email'])?> · <?=count($clientJobs)?><?=($jobsMoreByClient[$clientId]??false)?'+':''?> project<?=count($clientJobs)===1&&!($jobsMoreByClient[$clientId]??false)?'':'s'?></summary>
      <form method="post" aria-label="<?=esc('Edit client '.$client['name'].', record #'.$clientId)?>"><?php admin_action('studio_client');studio_hidden('id',$client['id']);studio_hidden('expected',$client['auth_version']);admin_input('name','Name',$client['name']);admin_input('email','Email',$client['email'],'email');admin_check('active','Active account',$client['active']);?><button class="btn outline" aria-label="<?=esc('Save client '.$client['name'].', record #'.$clientId.' and revoke old sessions')?>">Save and revoke old sessions</button></form>
      <form method="post" aria-label="<?=esc('Create a private invitation for client '.$client['name'].', record #'.$clientId)?>"><?php admin_action('studio_invite');studio_hidden('id',$client['id']);studio_hidden('expected',$client['auth_version']);?><button class="btn gold" aria-label="<?=esc('Create a private invitation for client '.$client['name'].', record #'.$clientId.' (no email)')?>">Create private invitation (no email)</button></form>
      <?php if((int)$client['active']===1){ob_start();support_open_form($clientId);$supportForm=(string)ob_get_clean();echo preg_replace_callback('/<button\\b/',static fn(array $match):string=>'<button aria-label="'.esc('Open client portal for '.$client['name'].', record #'.$clientId).'"',$supportForm,1)??$supportForm;} ?>
      <?php if($clientJobs): ?><h3>Projects</h3><div class="recent-list"><?php foreach($clientJobs as $job):$jobId=(int)$job['id'];?><div class="recent-row"><div><strong><?=esc($job['title'])?></strong><span><?=esc(ucfirst((string)$job['stage']))?></span></div><a class="row-link" aria-label="<?=esc('Open project '.$job['title'].', record #'.$jobId.' for client '.$client['name'].', record #'.$clientId)?>" href="<?=esc(admin_url('studio-job',['id'=>$jobId]))?>">Open project →</a></div><?php endforeach;?></div><?php if($jobsMoreByClient[$clientId]??false):?><p class="hint">Showing the newest 100 projects for this client.</p><?php endif;else:?><p class="hint">No projects are assigned to this client yet.</p><?php endif; ?>
      <h3>Additional contacts</h3>
      <?php if(!$contactsAvailable): ?><p class="hint">Additional contact management is unavailable until its storage is ready. The primary client account is unchanged.</p>
      <?php else: ?>
        <?php if(!($contactsByClient[(int)$client['id']]??[])): ?><p class="hint">No additional contacts are saved for this client.</p><?php endif; ?>
        <?php foreach($contactsByClient[(int)$client['id']]??[] as $contact):$contactId=(int)$contact['id'];$contactPerms=contact_perms_decode($contact['permissions']);?>
          <div class="workspace-version"><form method="post" aria-label="<?=esc('Edit contact '.$contact['name'].', record #'.$contactId.' for client record #'.$clientId)?>"><?php admin_action('studio_contact');studio_hidden('id',$contactId);studio_hidden('client_id',$clientId);studio_hidden('expected',$contact['auth_version']);admin_input('name','Contact name',$contact['name'],'text','required maxlength="120"');admin_input('email','Contact email',$contact['email'],'email','required maxlength="190"');echo '<fieldset><legend>Permissions for '.esc($contact['name']).'</legend>';foreach(contact_permissions() as $permission=>$label)admin_check('perms[]',$label,in_array($permission,$contactPerms,true),$permission);echo '</fieldset>';admin_check('enabled','Enabled',(int)$contact['enabled']===1);?><button class="btn outline" aria-label="<?=esc('Save contact '.$contact['name'].', record #'.$contactId.' for client record #'.$clientId.' and revoke old sessions')?>">Save contact and revoke old sessions</button></form><form method="post" aria-label="<?=esc('Create a private invitation for contact '.$contact['name'].', record #'.$contactId.' for client record #'.$clientId)?>"><?php admin_action('studio_contact_invite');studio_hidden('id',$contactId);studio_hidden('client_id',$clientId);studio_hidden('expected',$contact['auth_version']);?><button class="btn gold" aria-label="<?=esc('Create a private invitation for contact '.$contact['name'].', record #'.$contactId.' for client record #'.$clientId.' (no email)')?>">Create private contact invitation (no email)</button></form><p class="hint"><?=esc($contact['email'])?> · <?=esc($contactPerms?implode(', ',$contactPerms):'No additional permissions')?> · <?=(int)$contact['enabled']===1?((int)$contact['invitation_pending']===1?'Invitation pending':'Sign-in enabled'):'Disabled'?></p></div>
        <?php endforeach; ?>
        <?php if($contactsMoreByClient[$clientId]??false):?><p class="hint">Showing the first 100 saved contacts for this client.</p><?php endif; ?>
        <details class="workspace-version"><summary aria-label="<?=esc('Add a contact for client '.$client['name'].', record #'.$clientId)?>">Add a contact for <?=esc($client['name'])?></summary><form method="post" aria-label="<?=esc('Create a contact for client '.$client['name'].', record #'.$clientId)?>"><?php admin_action('studio_contact');studio_hidden('id',0);studio_hidden('client_id',$clientId);studio_hidden('expected','');admin_input('name','Contact name','','text','required maxlength="120"');admin_input('email','Contact email','','email','required maxlength="190"');echo '<fieldset><legend>New contact permissions for '.esc($client['name']).'</legend>';foreach(contact_permissions() as $permission=>$label)admin_check('perms[]',$label,false,$permission);echo '</fieldset>';admin_check('enabled','Enabled',true);?><button class="btn gold" aria-label="<?=esc('Create a contact for client '.$client['name'].', record #'.$clientId)?>">Create contact</button></form></details>
      <?php endif; ?>
    </details>
  <?php endforeach; ?>
  </div>
<?php endif; ?>

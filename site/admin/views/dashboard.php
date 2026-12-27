<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

if(!function_exists('admin_dashboard_software_graph_complete')){
    /**
     * @param array<string,mixed> $group
     * @param array<int,array<string,mixed>|null> $policyGraphRows
     */
    function admin_dashboard_software_graph_complete(array $group,array &$work,array &$policyGraphRows):bool{
        if(!in_array($group['status']??null,['draft','active'],true)
            ||!is_array($group['editions']??null)||!is_array($group['packages']??null)
            ||!is_array($group['releases']??null))return false;
        $graphItems=count($group['editions'])+count($group['packages'])+count($group['releases']);
        foreach($group['editions'] as $edition){
            if(!is_array($edition)||!is_array($edition['offers']??null))return false;
            $graphItems+=count($edition['offers']);
        }
        if($graphItems>1000-$work['graph_items']){$work['capped']=true;return false;}
        $work['graph_items']+=$graphItems;
        $fullPackages=[];
        foreach($group['packages'] as $package){
            if(is_array($package)&&($package['package_kind']??null)==='full'&&(int)($package['asset_id']??0)>0){
                $fullPackages[(int)$package['asset_id']]=true;
            }
        }
        if(!$fullPackages)return false;
        $releaseReady=false;
        foreach($group['releases'] as $release){
            if(is_array($release)&&in_array($release['status']??null,['draft','published'],true)
                &&isset($fullPackages[(int)($release['full_asset_id']??0)])){$releaseReady=true;break;}
        }
        if(!$releaseReady)return false;
        $activeEditions=0;$anyEnabled=false;
        foreach($group['editions'] as $edition){
            if(!is_array($edition))return false;
            if(($edition['status']??null)==='retired')continue;
            if(($edition['status']??null)!=='active'||!is_array($edition['rules']??null)
                ||!is_array($edition['offers']??null)||count($edition['offers'])!==3)return false;
            $activeEditions++;$rules=$edition['rules'];$terms=[];
            foreach($edition['offers'] as $offer){
                if(!is_array($offer)||!in_array($offer['billing_term']??null,['once','month','year'],true)
                    ||(int)($offer['product_id']??0)<1||!is_bool($offer['enabled']??null))return false;
                $term=(string)$offer['billing_term'];
                if(isset($terms[$term]))return false;
                $terms[$term]=true;$anyEnabled=$anyEnabled||$offer['enabled'];
                if($work['policies']>=150){$work['capped']=true;return false;}
                $work['policies']++;
                try{$policy=software_product_policy_read((int)$offer['product_id'],$policyGraphRows);}
                catch(Throwable){
                    if(count($policyGraphRows)>=500)$work['capped']=true;
                    return false;
                }
                if(count($policyGraphRows)>=500){$work['capped']=true;return false;}
                if((int)($policy['revision']??0)<1
                    ||(int)($policy['max_installations']??0)!==(int)($rules['max_installations']??-1)
                    ||(int)($policy['update_months']??-1)!==(int)($rules['update_months']??-2))return false;
            }
            if(count($terms)!==3||!isset($terms['once'],$terms['month'],$terms['year']))return false;
        }
        return $activeEditions>0&&$anyEnabled;
    }
}

if(!function_exists('admin_dashboard_software_catalog_status')){
    /** @return array{complete:bool,capped:bool} */
    function admin_dashboard_software_catalog_status():array{
        if(!function_exists('software_commerce_ready')){
            require_once CWP_CODE_ROOT.'/database/migrations/software_commerce_migrate.php';
        }
        if(!function_exists('software_product_model_ready')){
            require_once CWP_CODE_ROOT.'/app/licenses/software_product_model.php';
        }
        if(!software_commerce_ready()||!software_product_model_ready())return ['complete'=>false,'capped'=>false];
        $work=['groups'=>0,'graph_items'=>0,'policies'=>0,'capped'=>false];$policyGraphRows=[];
        try{$groups=all("SELECT id FROM ".table('software_product_groups')." WHERE status IN ('draft','active') ORDER BY id DESC LIMIT 26");}
        catch(Throwable){return ['complete'=>false,'capped'=>false];}
        if(count($groups)>26)return ['complete'=>false,'capped'=>true];
        $more=count($groups)>25;$groups=array_slice($groups,0,25);$next=PHP_INT_MAX;
        foreach($groups as $candidate){
            if($work['capped'])break;
            $id=(int)($candidate['id']??0);
            if($id<1||$id>=$next)return ['complete'=>false,'capped'=>false];
            $next=$id;$work['groups']++;
            try{
                if(admin_dashboard_software_graph_complete(software_product_model_group_record($id),$work,$policyGraphRows)){
                    return ['complete'=>true,'capped'=>false];
                }
            }catch(Throwable){/* An incomplete or malformed graph cannot establish readiness. */}
        }
        return ['complete'=>false,'capped'=>$more||$work['capped']];
    }
}
if(!function_exists('admin_dashboard_software_catalog_complete')){
    function admin_dashboard_software_catalog_complete():bool{
        return admin_dashboard_software_catalog_status()['complete'];
    }
}

$canClients=staff_can('clients.manage',$user);
$canCatalog=staff_can('catalog.manage',$user);
$canPayments=staff_can('payments.manage',$user);
$isOwner=staff_can('staff.manage',$user);
$studioReady=studio_ready();
$canReadStudio=$canClients&&$studioReady;
$fresh=(int)one("SELECT COUNT(*) AS n FROM ".table('leads')." WHERE status='new'")['n'];
$portfolio=(int)one('SELECT COUNT(*) AS n FROM '.table('projects'))['n'];
$services=(int)one('SELECT COUNT(*) AS n FROM '.table('services'))['n'];
$testimonials=(int)one('SELECT COUNT(*) AS n FROM '.table('testimonials'))['n'];
$realProjects=(int)one("SELECT COUNT(*) AS n FROM ".table('projects')." WHERE status='published' AND is_demo=0")['n'];

$activeClients=$activeProjects=$outstandingInvoices=$pendingReviews=$pendingInvites=$expiredInvites=0;
if($canReadStudio){
    $invitationCutoff=time();
    $activeClients=(int)one('SELECT COUNT(*) AS n FROM '.table('studio_clients').' WHERE active=1')['n'];
    $activeProjects=(int)one("SELECT COUNT(*) AS n FROM ".table('studio_jobs')." WHERE stage IN ('discovery','design','development','review','care')")['n'];
    $outstandingInvoices=(int)one("SELECT COUNT(*) AS n FROM ".table('studio_invoices')." WHERE status='issued'")['n'];
    $pendingReviews=(int)one("SELECT COUNT(*) AS n FROM ".table('studio_versions')." v WHERE v.decision='pending' AND NOT EXISTS (SELECT 1 FROM ".table('studio_versions')." newer WHERE newer.job_id=v.job_id AND newer.kind=v.kind AND newer.version_no>v.version_no)")['n'];
    $pendingInvites=(int)one('SELECT COUNT(*) AS n FROM '.table('studio_clients').' WHERE active=1 AND invite_hash IS NOT NULL AND invite_expires>=?',[$invitationCutoff])['n'];
    $expiredInvites=(int)one('SELECT COUNT(*) AS n FROM '.table('studio_clients').' WHERE active=1 AND invite_hash IS NOT NULL AND invite_expires<?',[$invitationCutoff])['n'];
}

$metrics=[
    ['layers','Portfolio projects',$portfolio,'projects'],
    ['mail','New inquiries',$fresh,'leads'],
    ['code','Services',$services,'services'],
    ['quote','Testimonials',$testimonials,'testimonials'],
];

$attention=[];
if($fresh>0)$attention[]=['New project inquiries',$fresh.' waiting for review','leads'];
if($canReadStudio&&$pendingReviews>0)$attention[]=['Pending client reviews',$pendingReviews.' design or proposal version'.($pendingReviews===1?'':'s').' awaiting a decision','studio-clients'];
if($canReadStudio&&$outstandingInvoices>0)$attention[]=['Outstanding invoices',$outstandingInvoices.' issued invoice'.($outstandingInvoices===1?'':'s').' not recorded as paid or void',$canPayments?'invoice-payments':'studio-clients'];
if($canReadStudio&&$expiredInvites>0)$attention[]=['Expired client invitations',$expiredInvites.' invitation'.($expiredInvites===1?' needs':'s need').' a deliberate reissue','studio-clients'];
if($isOwner&&is_file(CWP_ROOT.'/install.php'))$attention[]=['Installer file remains on the server','The installer is blocked, but its physical file still needs removal','health'];

$tableExists=static function(string $name):bool{
    if(!preg_match('/^[a-z_]+$/D',$name))return false;
    return one('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',
        [config()['db']['prefix'].$name])!==null;
};
$probe=static function(callable $check):bool{
    try{return $check()===true;}
    catch(Throwable){return false;}
};
$emailMode=$isOwner?setting('email_mode','disabled'):'disabled';
$emailAccepted=$isOwner&&$probe(static function()use($emailMode):bool{
    if(!in_array($emailMode,['smtp','mail'],true))return false;
    $generation=setting('email_configuration_generation','');
    if(!preg_match('/\A[a-f0-9]{32}\z/D',$generation))return false;
    $evidence=one(
        "SELECT MAX(CASE WHEN action='email.test' AND detail=? THEN id ELSE 0 END) AS test_id,"
        ." MAX(CASE WHEN action='email.configure' AND detail=? THEN id ELSE 0 END) AS configure_id"
        .' FROM '.table('audit')." WHERE action IN ('email.test','email.configure')",
        ['Configuration '.$generation,'Configuration '.$generation.'; transport '.$emailMode]
    );
    $configured=(int)($evidence['configure_id']??0);
    return $configured>0&&(int)($evidence['test_id']??0)>$configured;
});
$sandboxAuthenticated=$isOwner&&$probe(static function():bool{
    return payments_ready()&&(payments_gateway('sandbox')['validation']??'')==='authenticated';
});
$backupVerified=$isOwner&&$probe(static function()use($tableExists):bool{
    return function_exists('backups_ready')&&backups_ready()&&$tableExists('backup_drills')
        &&one("SELECT id FROM ".table('backup_drills')." WHERE result='verified' ORDER BY finished_at DESC LIMIT 1")!==null;
});
$softwareCatalogState=['complete'=>false,'capped'=>false];
if($isOwner){
    try{$softwareCatalogState=admin_dashboard_software_catalog_status();}
    catch(Throwable){/* Unavailable optional evidence remains incomplete. */}
}
$softwareCatalog=$softwareCatalogState['complete'];
$providerConnected=$isOwner&&$probe(static function()use($tableExists):bool{
    if(!function_exists('provider_settings_ready')||!provider_settings_ready()
        ||!$tableExists('provider_checks')||!$tableExists('provider_check_results'))return false;
    return one('SELECT p.id FROM '.table('provider_profiles')." p JOIN ".table('provider_checks').' c ON c.id=(SELECT latest.id FROM '.table('provider_checks').' latest WHERE latest.profile_id=p.id ORDER BY latest.started_epoch DESC,latest.id DESC LIMIT 1) JOIN '.table('provider_check_results')." r ON r.id=c.id WHERE p.enabled=1 AND p.credentials<>'' AND c.profile_revision=p.revision AND r.state='verified' AND r.result_code='connected' AND r.finished_at IS NOT NULL AND NOT EXISTS (SELECT 1 FROM ".table('provider_checks').' tied WHERE tied.profile_id=p.id AND tied.started_epoch=c.started_epoch AND tied.id<>c.id) LIMIT 1')!==null;
});

$setup=[
    ['Business contact details',setting('contact_email')!==''&&setting('phone')!=='','settings','Add a public email and phone number used by this installation.'],
    ['Published client work',$realProjects>0,'projects','Publish at least one real client project; design concepts do not satisfy this item.'],
    ['Search indexing',setting('site_published')==='1','settings','Enable indexing only after reviewing content and the privacy notice.'],
];
if($isOwner){
    $setup[]=['Secure connection',https_request(),'health','Enable HTTPS before accepting administrator or customer sign-ins.'];
    $setup[]=['Installer removed',!is_file(CWP_ROOT.'/install.php'),'health','Remove the installer after confirming this installation is complete.'];
    $setup[]=['Email transport test accepted',$emailAccepted,'email','A saved delivery method is not enough; this requires a retained accepted test. Confirm receipt in the inbox separately.'];
    $setup[]=['Sandbox payment connection tested',$sandboxAuthenticated,'payment-settings','Requires a current successful sandbox authentication check; it does not enable production charging.'];
    $softwareGuidance=$softwareCatalogState['capped']
        ?'The bounded dashboard review reached its 25-group, 1,000 graph-item, 150 top-level policy-read, or 500 policy-graph-row limit. Readiness remains incomplete; review the full catalog here.'
        :'Requires one current generic product graph with licensing rules, one-time, monthly and annual offers, plus a shared full-package release.';
    $setup[]=['Software licensing catalog created',$softwareCatalog,'studio-licenses',$softwareGuidance];
    $setup[]=['Backup restoration drill verified',$backupVerified,'backups','Requires a retained successful integrity drill, not only backup settings.'];
    $setup[]=['Provider connection currently verified',$providerConnected,'provider-settings','Requires a successful check for the current enabled profile revision.'];
}
$setupDone=count(array_filter($setup,static fn(array $item):bool=>$item[1]));
$nextSetupTask=null;
foreach($setup as $item){
    if(!$item[1]){$nextSetupTask=$item;break;}
}
?>
<section class="studio-welcome"><div><span class="eyebrow">WELCOME BACK, <?=esc(strtoupper(explode(' ',$user['name'])[0]))?></span><h2>Your work,<br><span class="gold-text">at a glance.</span></h2><p>Review current activity, handle work that needs attention and continue setup from one place.</p><div class="button-row"><a class="btn gold small" href="<?=esc(admin_url($canClients?'studio-clients':'project'))?>"><?=$canClients?'Clients & projects':'Add a project'?> →</a><?php if($canCatalog):?><a class="btn outline small" href="<?=esc(admin_url('catalog'))?>">Manage products</a><?php endif;?></div></div><div class="studio-emblem"><img src="<?=esc(asset('emblem.png'))?>" alt="" width="250" height="300"></div></section>

<section class="metric-grid" aria-label="Website totals"><?php foreach($metrics as [$ic,$label,$number,$link]):?><a class="metric" href="<?=esc(admin_url($link))?>"><div><?=icon($ic)?><span aria-hidden="true">↗</span></div><strong><?=number_format($number)?></strong><p><?=esc($label)?></p></a><?php endforeach;?></section>

<div class="dashboard-columns">
<section class="admin-card" aria-labelledby="attention-title"><div class="card-header"><h2 id="attention-title">Tasks requiring attention</h2><span class="chip"><?=count($attention)?> OPEN</span></div><?php if(!$attention):?><div class="quiet-empty"><?=icon('shield')?><h3>No immediate tasks in your accessible workspace.</h3><p>New inquiries, pending reviews, issued invoices and installation warnings will appear here when action is needed.</p></div><?php else:foreach($attention as [$label,$detail,$link]):?><a class="recent-row" href="<?=esc(admin_url($link))?>"><div><strong><?=esc($label)?></strong><span><?=esc($detail)?></span></div><span aria-hidden="true">→</span></a><?php endforeach;endif;?></section>

<section class="admin-card launch-checklist" aria-labelledby="setup-title">
  <div class="card-header">
    <h2 id="setup-title">Getting started</h2>
    <span class="chip" role="progressbar" aria-label="Setup checklist progress" aria-valuemin="0" aria-valuemax="<?=count($setup)?>" aria-valuenow="<?=$setupDone?>"><?=$setupDone?> / <?=count($setup)?> COMPLETE</span>
  </div>
<?php foreach($setup as [$label,$complete,$link,$description]): ?>
  <a class="readiness-row" href="<?=esc(admin_url($link))?>"><i class="<?=$complete?'done':''?>" aria-hidden="true"><?=$complete?'✓':'○'?></i><span><strong><?=esc($label)?></strong><small><?=esc($description)?></small></span><b aria-hidden="true">↗</b><span class="sr-only"><?=$complete?'Complete':'Incomplete'?></span></a>
<?php endforeach; ?>
<?php if($nextSetupTask): ?>
  <p class="hint"><strong>Next:</strong> <?=esc($nextSetupTask[3])?></p>
<?php endif; ?>
  <p class="hint">This checklist reads retained application evidence. It does not change settings, send messages, contact providers or enable production payments.</p>
</section>
</div>

<div class="dashboard-columns">
<section class="admin-card"><div class="card-header"><h2>Recent conversations</h2><a href="<?=esc(admin_url('leads'))?>">View all ↗</a></div><?php $recent=all('SELECT id,name,service,status,created_at FROM '.table('leads').' ORDER BY id DESC LIMIT 5');if(!$recent):?><div class="quiet-empty"><?=icon('mail')?><h3>Your next inquiry starts here.</h3><p>Messages from your project form will appear in this private inbox.</p><a href="<?=esc(page_url('contact'))?>" target="_blank" rel="noopener">Open project form ↗</a></div><?php else:foreach($recent as $lead):?><a class="recent-row" href="<?=esc(admin_url('lead',['id'=>$lead['id']]))?>"><div><strong><?=esc($lead['name'])?></strong><span><?=esc($lead['service'])?> · <?=format_date($lead['created_at'])?></span></div><?=badge($lead['status'])?></a><?php endforeach;endif;?></section>
<section class="admin-card"><div class="card-header"><h2>Workspace status</h2></div><dl class="health-list"><?php if($canReadStudio):?><div><dt>Active clients</dt><dd><?=number_format($activeClients)?></dd></div><div><dt>Active projects</dt><dd><?=number_format($activeProjects)?></dd></div><div><dt>Outstanding invoices</dt><dd><?=number_format($outstandingInvoices)?></dd></div><div><dt>Pending client invitations</dt><dd><?=number_format($pendingInvites)?></dd></div><?php endif;?><div><dt>Website mode</dt><dd><?=setting('site_published')==='1'?'Search indexing enabled':'Private preview'?></dd></div><?php if($isOwner):?><div><dt>Email transport</dt><dd><?=$emailAccepted?'Accepted test retained':(setting('email_mode')==='disabled'?'Disabled':'Configured; test not retained')?></dd></div><?php endif;?><div><dt>Connection</dt><dd><?=https_request()?'HTTPS':'HTTP development / review required'?></dd></div></dl></section>
</div>

<section class="admin-card"><div class="card-header"><h2>Portfolio collection</h2><a href="<?=esc(admin_url('projects'))?>">Manage portfolio ↗</a></div><div class="admin-project-grid"><?php $projects=all('SELECT id,title,cover,media_id,status,is_demo FROM '.table('projects').' ORDER BY sort_order,id LIMIT 3');foreach($projects as $project):?><a class="admin-project-tile" href="<?=esc(admin_url('project',['id'=>$project['id']]))?>"><img src="<?=esc(image_url($project))?>" alt="<?=esc($project['title'])?>" width="500" height="280" loading="lazy"><div><h3><?=esc($project['title'])?></h3><span><?=$project['is_demo']?'Design concept':'Client project'?> · <?=esc($project['status'])?></span></div></a><?php endforeach;if(!$projects):?><p class="hint">Add your first portfolio project to start this collection.</p><?php endif;?></div></section>

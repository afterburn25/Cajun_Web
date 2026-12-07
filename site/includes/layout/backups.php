<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/backups/archive.php';

function backups_page(array $user): void {
    $canManage=staff_can('staff.manage',$user);
    if(!backups_ready()){
        echo '<section class="workspace-card"><h2>Prepare backup storage</h2><p>Adds the backups record table and a private archive directory outside the web root. Snapshots cover the deployable source tree plus a consistent database export — configuration files, private key files, private storage and customer uploads are excluded. The database export contains private business and account data: protect this archive and keep your encryption keys separately for recovery.</p>';
        if($canManage){echo '<form method="post">';admin_action('backups_setup');admin_check('confirm','I understand restores apply deployed files only; the database export is preserved for operator-guided recovery.',false);echo '<button class="btn gold">Prepare backup storage</button></form>';}else echo '<p>Ask an owner to prepare backup storage.</p>';
        echo '</section>';return;
    }
    if(!$canManage){echo '<section class="workspace-card"><h2>Backup history unavailable</h2><p>An active owner session is required to view private backup records and archive controls.</p></section>';return;}
    $preview=is_string($_GET['preview']??null)?$_GET['preview']:'';
    if($preview!==''){backups_preview_section($preview);}
    ?><section class="workspace-card"><h2>Create a backup snapshot</h2><p>Records every deployable file's hash plus a consistent database export, stored in a private ZIP archive. Restores can only rewind files the manifest covers; database rows and private storage are not touched.</p>
    <?php if($canManage):?><form method="post"><?php admin_action('backups_create');echo '<input type="hidden" name="request_key" value="'.bin2hex(random_bytes(32)).'">';admin_input('retain_days','Keep for (days, 7–365)','90','number','required min="7" max="365"');admin_textarea('notes','Backup notes','',3,5000);admin_check('confirm','This snapshot contains deployable files and a database export — no configuration files, key files or private storage. The database export contains private account data.',false);?><button class="btn gold">Create backup</button></form><?php endif;?>
    <div class="card-header"><div><h2 id="stored-backups-title">Stored backups</h2><p class="hint">Saved archive and restore-drill facts from the newest 100 records.</p></div></div><?php
    $rows=all('SELECT id,created_at,retain_until,items,bytes,manifest,status,restored_at FROM '.table('backups').' ORDER BY created_at DESC,id DESC LIMIT 100');
    $drills=[];
    if($rows){
        $backupIds=array_map(static fn(array $row):string=>(string)$row['id'],$rows);
        $placeholders=implode(',',array_fill(0,count($backupIds),'?'));
        $drillSql='SELECT d.backup_id,d.result,d.verified,d.missing,d.mismatched,d.finished_at FROM '.table('backup_drills').' d LEFT JOIN '.table('backup_drills').' newer ON newer.backup_id=d.backup_id AND (newer.finished_at>d.finished_at OR (newer.finished_at=d.finished_at AND newer.id>d.id)) WHERE d.backup_id IN ('.$placeholders.') AND newer.id IS NULL ORDER BY d.backup_id ASC';
        foreach(all($drillSql,$backupIds) as $d)$drills[$d['backup_id']]=$d;
    }
    $today=gmdate('Y-m-d');
    if(!$rows):admin_component_empty_state('No backups have been recorded','Create a private recovery checkpoint when the deployed files and database are in a known-good state.');
    else:?><div class="table-wrap" role="region" aria-labelledby="stored-backups-caption" tabindex="0"><table><caption id="stored-backups-caption">Newest <?=count($rows)?> recorded backup archive<?=count($rows)===1?'':'s'?></caption><thead><tr><th scope="col">Snapshot</th><th scope="col">Contents</th><th scope="col">Retention</th><th scope="col">Verification</th><th scope="col">Actions</th></tr></thead><tbody><?php foreach($rows as $row):
        $expired=strcmp((string)$row['retain_until'],$today)<0;
        $manifest=json_decode((string)$row['manifest'],true);
        $rownotes=is_array($manifest)&&is_string($manifest['notes']??null)?$manifest['notes']:'';
        $rowdb=backups_database($row);$status=(string)$row['status'];$drill=$drills[$row['id']]??null;
        ?><tr data-backup-history-row><td data-label="Snapshot"><strong>Backup <?=esc(substr((string)$row['id'],0,8))?></strong><small><time datetime="<?=esc(str_replace(' ','T',(string)$row['created_at']).'Z')?>"><?=esc((string)$row['created_at'])?> UTC</time></small><?php if($rownotes!==''):?><small><?=esc($rownotes)?></small><?php endif;?></td>
        <td data-label="Contents"><?=(int)$row['items']?> deployable items<?php if($rowdb!==null):?><small><?=(int)$rowdb['tables']?> tables / <?=(int)$rowdb['rows']?> rows exported</small><?php endif;?><small><?=esc(number_format((int)$row['bytes']/1048576,1))?> MiB</small></td>
        <td data-label="Retention"><time datetime="<?=esc((string)$row['retain_until'])?>"><?=esc((string)$row['retain_until'])?></time><?php if($expired):?><small><span class="status-badge failed">Past retention</span></small><?php else:?><small><span class="status-badge active">Retained</span></small><?php endif;?></td>
        <td data-label="Verification"><?php if($status==='applied'):?><span class="status-badge active">Restored</span><small><time datetime="<?=esc(str_replace(' ','T',(string)$row['restored_at']).'Z')?>"><?=esc((string)$row['restored_at'])?> UTC</time></small><?php elseif($status==='restoring'):?><span class="status-badge pending">Restore in progress</span><?php elseif($status==='failed'):?><span class="status-badge failed">Last restore failed</span><?php else:?><span class="status-badge"><?=esc($status)?></span><?php endif;?><?php if(is_array($drill)):?><small>Restore drill <time datetime="<?=esc(str_replace(' ','T',(string)$drill['finished_at']).'Z')?>"><?=esc((string)$drill['finished_at'])?> UTC</time>: <?=$drill['result']==='verified'?'<strong>verified</strong> — all '.(int)$drill['verified'].' items extracted and matched':'<strong>'.esc((string)$drill['result']).'</strong> — '.(int)$drill['verified'].' verified, '.(int)$drill['missing'].' missing, '.(int)$drill['mismatched'].' mismatched'?>.</small><?php else:?><small>No restore drill recorded.</small><?php endif;?></td>
        <td data-label="Actions"><div class="button-row"><a class="btn outline small" href="<?=esc(admin_url('backups',['download'=>$row['id']]))?>" aria-label="Download archive for backup <?=esc((string)$row['id'])?>">Download archive</a><a class="btn outline small" href="<?=esc(admin_url('backups',['preview'=>$row['id']]))?>" aria-label="Preview restore for backup <?=esc((string)$row['id'])?>">Preview restore</a><form method="post" style="display:contents"><?php admin_action('backups_drill');echo '<input type="hidden" name="backup" value="'.esc((string)$row['id']).'">';?><button class="btn outline small" type="submit" aria-label="Run restore drill for backup <?=esc((string)$row['id'])?>">Run restore drill</button></form></div></td></tr><?php endforeach;?></tbody></table></div><?php endif;
    if($canManage):?><details><summary>Prune expired backups</summary><p>Deletes archives and records past their retention date. Nothing within retention is removed.</p><form method="post"><?php admin_action('backups_prune');admin_check('confirm','Remove only backups past their retention date.',false);?><button class="btn outline">Remove expired backups</button></form></details><?php endif;?></section><?php
}

function backups_preview_section(string $id): void {
    try{$row=backups_row($id);$plan=backups_preview($row);}catch(InvalidArgumentException|RuntimeException $e){echo '<section class="workspace-card"><p class="notice error">'.esc($e->getMessage()).'</p></section>';return;}
    $counts=['missing'=>0,'differs'=>0,'identical'=>0];
    foreach($plan->impact as $item)$counts[$item['current']]++;
    echo '<section class="workspace-card"><h2>Restore preview — backup '.esc(substr($row['id'],0,8)).'</h2>';
    echo '<p>Live comparison of recorded hashes against current files: <strong>'.$counts['differs'].'</strong> would change, <strong>'.$counts['missing'].'</strong> would be restored as missing, <strong>'.$counts['identical'].'</strong> already match and are left alone.</p>';
    $db=backups_database($row);
    if($db!==null)echo '<p>This archive also preserves a consistent database export ('.(int)$db['tables'].' tables, '.(int)$db['rows'].' rows). File restores never apply it; database recovery is a separate operator-guided step.</p>';
    echo '<details><summary>Items that would change</summary><ul class="backup-impact">';
    foreach($plan->impact as $item)if($item['current']!=='identical')echo '<li><code>'.esc($item['item']).'</code> — '.$item['current'].'</li>';
    echo '</ul></details>';
    if($plan->manifest->expired(time())){echo '<p class="notice warning">This backup is past its retention date; it cannot be restored. Create a fresh archive.</p></section>';return;}
    echo '<p>Restoring overwrites changed deployable files in place. To proceed, type <code>'.esc(backups_restore_phrase($row)).'</code> and confirm the reviewed impact using your current owner session.</p>';
    echo '<form method="post">';admin_action('backups_restore');echo '<input type="hidden" name="backup" value="'.esc($row['id']).'">';admin_input('phrase','Type the confirmation phrase','','text','required maxlength="60"');admin_check('confirm','I reviewed the impact list and accept that changed files will be overwritten.',false);echo '<button class="btn gold">Restore this backup</button></form><p><a class="btn outline small" href="'.esc(admin_url('backups')).'">Back to backup list</a></p></section>';
}

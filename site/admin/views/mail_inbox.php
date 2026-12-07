<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
?>
<section class="workspace-card" data-mail-inbox>
<a href="<?=esc(admin_url('mailboxes'))?>">← My email accounts</a>
<h2><?=esc($record['label'])?></h2><p><?=esc($record['address'])?> · <?=esc($folder)?> · Saved version <?=(int)$record['revision']?></p>
<p>Load the newest 20 headers from a listed server folder. This view shows sender, subject and reported date. Select Open message to read one message. Attachments and sending remain unavailable in this view. Use My email drafts to prepare a separate message. Loading headers leaves read flags unchanged.</p>
<?php if(!mail_inbox_ready()): ?>
<p class="notice">An owner must prepare inbox reading in Email accounts first.</p>
<?php else: ?>
<form method="get" data-folder-choice><input type="hidden" name="view" value="mail-inbox"><input type="hidden" name="account_id" value="<?=esc($accountId)?>">
<label>Folder<select name="folder"><?php foreach(mail_inbox_folders() as $choice): ?><option value="<?=esc($choice)?>"<?=$choice===$folder?' selected':''?>><?=esc($choice)?></option><?php endforeach; ?></select></label>
<button class="btn outline">Choose folder</button></form>
<form method="post" data-inbox-read><?php admin_action('mail_inbox_read'); ?>
<input type="hidden" name="account_id" value="<?=esc($accountId)?>"><input type="hidden" name="revision" value="<?=(int)$record['revision']?>"><input type="hidden" name="folder" value="<?=esc($folder)?>">
<button class="btn gold">Load recent headers</button></form>
<p class="hint">Allow 15 seconds between requests for this account. Each administrator can request up to 120 folder views per hour. This page does not refresh automatically.</p>
<?php if($result===null): ?><p>No headers loaded for this page.</p>
<?php elseif($result['code']!=='ok'): ?><p class="notice error" role="alert"><?=esc(mail_inbox_message($result['code']))?></p>
<?php else: $batch=$result['batch']; ?>
<p class="notice" data-inbox-loaded><?=esc($batch['folder'])?> · Loaded <?=esc($result['loaded_at'])?> UTC · <?=count($batch['messages'])?> of <?=(int)$batch['total']?> messages at the time of the request.</p>
<?php if(!$batch['messages']): ?><p data-inbox-empty>The server reported an empty folder.</p><?php else: ?>
<div class="admin-card table-wrap" role="region" aria-labelledby="loaded-headers-heading" tabindex="0"><table>
<caption id="loaded-headers-heading" class="sr-only">Loaded <?=esc($batch['folder'])?> message headers</caption>
<thead><tr><th scope="col">Server status</th><th scope="col">Message</th><th scope="col">Sender</th><th scope="col">Reported date</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
<tbody><?php foreach($batch['messages'] as $message): ?>
<tr data-inbox-uid="<?=esc($message['uid'])?>">
<td><?=esc($message['seen']?'Read on server':'Unread on server')?></td>
<td><strong><?=esc($message['subject']!==''?$message['subject']:'(No subject)')?></strong><?php if($message['headers_truncated']): ?><small>A long header has been shortened for this view.</small><?php endif; ?></td>
<td><?=esc($message['from']!==''?$message['from']:'Not provided')?></td>
<td><?=esc($message['date']!==''?$message['date']:'Not provided')?></td>
<td><?php if(mail_messages_ready()): $messageRoute=['account_id'=>$accountId,'revision'=>(string)$record['revision'],'uidvalidity'=>$batch['uidvalidity'],'uid'=>$message['uid'],'folder'=>$batch['folder']]; ?>
<form method="post" action="<?=esc(admin_url('mail-message',$messageRoute))?>" data-open-message><?php admin_action('mail_message_read'); ?>
<?php foreach($messageRoute as $key=>$value): ?><input type="hidden" name="<?=esc($key)?>" value="<?=esc($value)?>"><?php endforeach; ?>
<button class="btn outline">Open message<span class="sr-only">: <?=esc($message['subject']!==''?$message['subject']:'(No subject)')?> · UID <?=esc($message['uid'])?></span></button></form>
<?php else: ?><p class="hint">An owner must prepare message reading before you can open this message.</p><?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<?php endif; ?>
<?php $historyPage=max(1,min((int)($_GET['p']??1),100000));$history=mail_inbox_history($accountId,$historyPage); ?>
<h3>Your recent folder requests</h3><p class="hint">This history keeps request outcomes and counts. Message headers are not saved in the history.</p>
<?php if(!$history): ?><p>No folder requests recorded.</p><?php endif; ?>
<?php foreach(array_slice($history,0,20) as $entry): ?>
<article class="workspace-card"><h4><?=esc($entry['outcome']==='success'?'Headers loaded':($entry['outcome']==='failed'?'Request failed':'Result not recorded'))?></h4>
<p><?=esc($entry['started_at'])?> UTC · <?=esc($entry['folder'])?> · Version <?=(int)$entry['account_revision']?><?php if((int)$entry['account_revision']!==(int)$record['revision']): ?> · Historical settings<?php endif; ?></p>
<p><?=esc(mail_inbox_message($entry['result_code']??''))?><?php if($entry['outcome']==='success'): ?> <?=(int)$entry['message_count']?> of <?=(int)$entry['mailbox_total']?> headers.<?php endif; ?></p></article>
<?php endforeach; ?>
<nav aria-label="Folder request history pages"><?php if($historyPage>1): ?><a class="btn outline" href="<?=esc(admin_url('mail-inbox',['account_id'=>$accountId,'folder'=>$folder,'p'=>$historyPage-1]))?>">Newer requests</a><?php endif; ?><?php if(count($history)>20): ?><a class="btn outline" href="<?=esc(admin_url('mail-inbox',['account_id'=>$accountId,'folder'=>$folder,'p'=>$historyPage+1]))?>">Older requests</a><?php endif; ?></nav>
<?php endif; ?></section>

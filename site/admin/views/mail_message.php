<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
?>
<section data-mail-message aria-labelledby="mail-message-title">
<div class="admin-toolbar">
    <div>
        <a class="text-link" href="<?=esc(admin_url('mail-inbox',['account_id'=>$accountId,'folder'=>$route['folder']]))?>">← Recent folder headers</a>
        <h2 id="mail-message-title"><?=esc($record['label'])?></h2>
        <p class="admin-intro"><?=esc($record['address'])?> · <?=esc($route['folder'])?> · Saved version <?=(int)$record['revision']?></p>
    </div>
    <a class="btn outline small" href="<?=esc(admin_url('mail-notices'))?>">Recent email notices</a>
</div>

<?php admin_component_context_panel(
    'Exact message reading',
    'Load this one message without changing its server read flag. The request remains bound to the selected account, saved revision, folder and exact internal server message reference.',
    [
        'Remote images and automatic refresh are disabled.',
        'Formatted content is sanitized and displayed in an isolated sandbox.',
        'Messages over 256 KiB, including attachments, must be opened in your regular email app.',
    ]
); ?>

<?php if(!mail_messages_ready()): ?>
    <?php admin_component_notice('warning','Message reading is not prepared','An owner must prepare message reading in Email accounts first.',[
        ['href'=>admin_url('mailboxes'),'label'=>'Open email accounts'],
    ]); ?>
<?php else: ?>
<div class="editor-layout">
<div>
<section class="admin-form-section" aria-labelledby="message-request-title">
    <header><h2 id="message-request-title">Load this message</h2><p>Contact the configured incoming server only when you select the button below.</p></header>
    <form method="post" data-message-read><?php admin_action('mail_message_read'); ?>
        <?php foreach($route as $key=>$value): ?><input type="hidden" name="<?=esc($key)?>" value="<?=esc($value)?>"><?php endforeach; ?>
        <button class="btn gold" type="submit"><?=$result===null?'Load message':'Load message again'?></button>
    </form>
    <p class="hint">Allow 2 seconds between requests for this account. Each account and administrator can make up to 240 message requests per hour. This page does not refresh automatically.</p>
</section>

<?php if($mailCopyAllowed): ?>
<section class="admin-form-section" data-mail-copy-controls aria-labelledby="message-copy-title">
    <header><h2 id="message-copy-title">Copy into a protected draft</h2><p>Prepare a reply or forward from the exact message without sending anything.</p></header>
    <p class="hint">Reply or Forward performs one exact message read and immediately saves only bounded derived text in your private draft. Raw MIME, hidden recipients, and attachments are not saved. Nothing is submitted or sent.</p>
    <p class="hint">Choose this directly instead of Load message to use one request. If you loaded the message first, allow the unchanged two-second interval before copying it.</p>
    <?php if($replySenders): ?>
    <form method="post" action="<?=esc(admin_url('mail-message',$route+['sender_page'=>$senderPage]))?>" data-mail-copy-form>
        <?=csrf_field()?><?php foreach($route as $key=>$value): ?><input type="hidden" name="<?=esc($key)?>" value="<?=esc($value)?>"><?php endforeach; ?>
        <input type="hidden" name="draft_id" value="<?=esc(bin2hex(random_bytes(16)))?>">
        <label>From account<select name="sender" required><?php foreach($replySenders as $senderAccount): ?><option value="<?=esc($senderAccount['id'].':'.$senderAccount['revision'])?>"><?=esc($senderAccount['label'].' · '.$senderAccount['address'])?></option><?php endforeach; ?></select></label>
        <div class="button-row"><button class="btn gold" name="action" value="mail_message_reply">Reply</button><button class="btn outline" name="action" value="mail_message_reply_all">Reply all</button><button class="btn outline" name="action" value="mail_message_forward">Forward</button></div>
    </form>
    <?php else: ?><?php admin_component_notice('warning','No current sending account','No current Send-capable account appears on this page. An owner can review your email account assignments.'); ?><?php endif; ?>
    <nav class="pagination" aria-label="Sending account pages"><span>Sending account page <?=$senderPage?></span><?php if($senderPage>1): ?><a class="btn outline small" href="<?=esc(admin_url('mail-message',$route+['sender_page'=>$senderPage-1]))?>">Previous sending accounts</a><?php endif; ?><?php if($moreReplySenders): ?><a class="btn outline small" href="<?=esc(admin_url('mail-message',$route+['sender_page'=>$senderPage+1]))?>">More sending accounts</a><?php endif; ?></nav>
</section>
<?php elseif($route['folder']!=='INBOX'): ?>
    <?php admin_component_notice('info','Draft copy is limited to INBOX','Reply, Reply all, and Forward into protected drafts are available only from INBOX.'); ?>
<?php elseif(!$mailCopyReady): ?>
    <?php admin_component_notice('warning','Protected draft storage is not prepared','An owner must prepare local drafts and protected Reply/Forward storage before copied-message drafting is available.'); ?>
<?php else: ?>
    <?php admin_component_notice('warning','Send permission is required','Current email Send permission is required to create a copied-message draft.'); ?>
<?php endif; ?>

<?php if($result===null): ?>
    <?php admin_component_empty_state('No message loaded for this page','Select Load message when you are ready to make one explicit, recorded server request.'); ?>
<?php elseif($result['code']!=='ok'): ?>
    <?php admin_component_notice('error','Message could not be loaded',mail_message_outcome($result['code'])); ?>
<?php else: $content=$result['content']; ?>
<article class="admin-card" data-message-content aria-labelledby="loaded-message-title">
    <div class="card-header"><div><h2 id="loaded-message-title"><?=esc($content['subject']!==''?$content['subject']:'(No subject)')?></h2><p class="hint">Loaded <?=esc($result['loaded_at'])?> UTC · Reading never changes the server flag.</p></div><span class="status-badge <?=$content['seen']?'success':'warning'?>"><?=esc($content['seen']?'Read on server':'Unread on server')?></span></div>
    <?php if(mail_flags_ready()): ?>
    <form method="post" data-message-flag><?php admin_action('mail_message_flag'); ?>
        <?php foreach($route as $key=>$value): ?><input type="hidden" name="<?=esc($key)?>" value="<?=esc($value)?>"><?php endforeach; ?>
        <input type="hidden" name="mark" value="<?=esc($content['seen']?'unread':'read')?>">
        <button class="btn outline small" type="submit"><?=$content['seen']?'Mark unread on server':'Mark read on server'?></button>
    </form>
    <p class="hint">Marking contacts the server once and is recorded. Allow 5 seconds between flag requests for this account.</p>
    <?php endif; ?>
    <dl><dt>From</dt><dd><?=esc($content['from']!==''?$content['from']:'Not provided')?></dd><dt>Date from message</dt><dd><?=esc($content['date']!==''?$content['date']:'Not provided')?></dd></dl>
    <?php if($content['headers_truncated']): ?><p class="hint">A long header has been shortened for this view.</p><?php endif; ?>
    <?php if($content['text']!==null): ?><section aria-labelledby="plain-message-title"><h3 id="plain-message-title">Plain text</h3><pre class="message-plain" data-message-plain><?=esc($content['text'])?></pre></section><?php endif; ?>
    <?php if($content['html']!==null): ?><section aria-labelledby="formatted-message-title"><h3 id="formatted-message-title">Formatted message</h3><p class="hint">Basic formatting is shown in an isolated view. Links open a new tab only when you select them.</p>
        <iframe class="message-formatted" data-message-formatted title="Formatted email message" sandbox="allow-popups allow-popups-to-escape-sandbox" referrerpolicy="no-referrer" srcdoc="<?=esc(mail_message_document($content['html']))?>"></iframe></section>
    <?php elseif($content['has_html']&&!$content['format_available']): ?><div data-message-format-unavailable><?php admin_component_notice('warning','Formatted content is unavailable','Use the plain text above, when provided, or open the message in your regular email app.'); ?></div><?php endif; ?>
    <?php if($content['text']===null&&$content['html']===null&&!$content['has_html']): ?><div data-message-no-body><?php admin_component_empty_state('No supported inline text was provided','Attachment contents are not displayed.'); ?></div><?php endif; ?>
    <?php if($content['additional_inline_parts']>0): ?><p class="hint"><?=(int)$content['additional_inline_parts']?> additional inline parts are not displayed.</p><?php endif; ?>
    <?php if($content['attachments']): ?><section aria-labelledby="message-attachments-title"><h3 id="message-attachments-title">Attachments</h3><p class="hint">Each download is another recorded message read and still leaves the server read flag unchanged. Files download instead of opening in the browser.</p>
        <ul data-message-attachments><?php foreach($content['attachments'] as $index=>$attachment): ?><li><form method="post" action="<?=esc(admin_url('mail-message',$route))?>" data-mail-attachment><?=csrf_field()?><?php foreach($route as $key=>$value): ?><input type="hidden" name="<?=esc($key)?>" value="<?=esc($value)?>"><?php endforeach; ?><input type="hidden" name="attachment" value="<?=(int)$index?>"><button class="btn outline small" name="action" value="mail_message_attachment" aria-label="<?=esc('Download attachment '.($index+1).': '.$attachment['name'])?>"><?=esc($attachment['name'])?> (<?=(int)$attachment['size']?> bytes)</button></form></li><?php endforeach; ?></ul>
    </section><?php endif; ?>
</article>
<?php endif; ?>

<?php $historyPage=max(1,min((int)($_GET['p']??1),100000));$history=mail_message_history($accountId,$historyPage);$visibleHistory=array_slice($history,0,20); ?>
<section class="admin-card" aria-labelledby="message-history-title">
    <div class="card-header"><div><h2 id="message-history-title">Your recent message requests</h2><p class="hint">History keeps outcomes and message identifiers. Subjects, senders and message contents are not saved.</p></div><span class="chip"><?=count($visibleHistory)?> SHOWN</span></div>
    <?php if(!$visibleHistory): ?><?php admin_component_empty_state('No message requests recorded','Your successful and failed requests will appear here without storing message content.'); ?><?php endif; ?>
    <?php foreach($visibleHistory as $entry): ?>
    <article class="workspace-card" data-message-history-record><div class="card-header"><h3><?=esc($entry['outcome']==='success'?'Message loaded':($entry['outcome']==='failed'?'Request failed':'Result not recorded'))?></h3><span class="status-badge <?=esc($entry['outcome']==='success'?'success':($entry['outcome']==='failed'?'error':'warning'))?>"><?=esc($entry['outcome']==='success'?'Complete':($entry['outcome']==='failed'?'Failed':'Incomplete'))?></span></div>
        <p><time datetime="<?=esc(str_replace(' ','T',$entry['started_at']).'Z')?>"><?=esc($entry['started_at'])?> UTC</time> · <?=esc($entry['folder'])?> · Version <?=(int)$entry['account_revision']?><?php if((int)$entry['account_revision']!==(int)$record['revision']): ?> · Historical settings<?php endif; ?></p><p><?=esc(mail_message_outcome($entry['result_code']??''))?></p>
    </article><?php endforeach; ?>
    <nav class="pagination" aria-label="Message request history pages"><span>History page <?=$historyPage?></span><?php if($historyPage>1): ?><a class="btn outline small" href="<?=esc(admin_url('mail-message',$route+['p'=>$historyPage-1]))?>">Newer requests</a><?php endif; ?><?php if(count($history)>20): ?><a class="btn outline small" href="<?=esc(admin_url('mail-message',$route+['p'=>$historyPage+1]))?>">Older requests</a><?php endif; ?></nav>
</section>

<?php if(mail_flags_ready()): $flagHistory=mail_flags_history($accountId);$visibleFlagHistory=$flagHistory; ?>
<section class="admin-card" aria-labelledby="flag-history-title">
    <div class="card-header"><div><h2 id="flag-history-title">Your recent flag requests</h2><p class="hint">History keeps outcomes and message identifiers. Message contents are never saved.</p></div><span class="chip"><?=count($visibleFlagHistory)?> SHOWN</span></div>
    <?php if(!$visibleFlagHistory): ?><?php admin_component_empty_state('No flag requests recorded','Your explicit server read-state changes will appear here.'); ?><?php endif; ?>
    <?php foreach($visibleFlagHistory as $entry): ?>
    <article class="workspace-card" data-flag-history-record><div class="card-header"><h3><?=esc($entry['outcome']==='success'?'Flag '.((int)$entry['mark_seen']===1?'read':'unread').((int)($entry['applied']??0)===0&&$entry['result_code']==='unchanged'?' already set':' changed'):($entry['outcome']==='uncertain'?'Flag change unconfirmed':($entry['outcome']==='failed'?'Flag request failed':'Result not recorded')))?></h3><span class="status-badge <?=esc($entry['outcome']==='success'?'success':($entry['outcome']==='failed'?'error':'warning'))?>"><?=esc($entry['outcome']==='success'?'Complete':($entry['outcome']==='failed'?'Failed':'Review'))?></span></div>
        <p><time datetime="<?=esc(str_replace(' ','T',$entry['started_at']).'Z')?>"><?=esc($entry['started_at'])?> UTC</time> · <?=esc($entry['folder'])?> · Version <?=(int)$entry['account_revision']?><?php if((int)$entry['account_revision']!==(int)$record['revision']): ?> · Historical settings<?php endif; ?></p><p><?=esc(mail_flag_outcome($entry['result_code']??''))?></p>
    </article><?php endforeach; ?>
</section>
<?php endif; ?>
</div>

<aside>
    <?php admin_component_context_panel('Safety boundaries','This page makes explicit, bounded mailbox requests only.',[
        'Loading message text never changes the server read flag.',
        'Attachments download only after a separate recorded request.',
        'Reply and Forward create protected local drafts; nothing is sent from this screen.',
    ],'success'); ?>
    <section class="admin-card" aria-labelledby="message-identity-title"><div class="card-header"><h2 id="message-identity-title">Message context</h2><?php admin_component_help('Exact server identity','Every action remains bound to the selected account revision, folder and internal server message reference.'); ?></div>
        <dl><dt>Account</dt><dd><?=esc($record['label'])?></dd><dt>Address</dt><dd><?=esc($record['address'])?></dd><dt>Folder</dt><dd><?=esc($route['folder'])?></dd><dt>Saved version</dt><dd><?=(int)$record['revision']?></dd></dl>
    </section>
</aside>
</div>
<?php endif; ?>
</section>

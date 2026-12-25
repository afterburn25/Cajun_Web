<?php
/** Portable render/source contract for the exact-message administration view. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');

$checks=[];$fixtureReady=true;$fixtureFlagsReady=false;$fixtureMessageHistory=[];$fixtureFlagHistory=[];
function ammv_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="fixture-csrf"><input type="hidden" name="action" value="'.esc($action).'">';}
function csrf_field():string{return '<input type="hidden" name="csrf" value="fixture-csrf">';}
function admin_component_context_panel(string $title,string $text,array $items=[],string $kind='info'):void{echo '<aside class="admin-context-panel '.esc($kind).'"><h2>'.esc($title).'</h2><p>'.esc($text).'</p><ul>';foreach($items as $item)echo '<li>'.esc($item).'</li>';echo '</ul></aside>';}
function admin_component_notice(string $kind,string $title,string $message,array $actions=[]):void{echo '<section class="admin-component-notice '.esc($kind).'" role="'.($kind==='error'?'alert':'status').'"><strong>'.esc($title).'</strong><p>'.esc($message).'</p>';foreach($actions as $action)echo '<a href="'.esc($action['href']??'').'">'.esc($action['label']??'').'</a>';echo '</section>';}
function admin_component_empty_state(string $title,string $text,string $href='',string $action=''):void{echo '<section class="admin-component-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p></section>';}
function admin_component_help(string $label,string $summary,array $details=[],string $href='',string $link=''):void{echo '<details><summary aria-label="Help: '.esc($label).'">?</summary><p>'.esc($summary).'</p></details>';}
function mail_messages_ready():bool{global $fixtureReady;return $fixtureReady;}
function mail_flags_ready():bool{global $fixtureFlagsReady;return $fixtureFlagsReady;}
function mail_message_outcome(string $code):string{return ['ok'=>'Message loaded safely.','timeout'=>'The incoming server did not answer.','connection'=>'The incoming server could not be reached.'][$code]??'Result not recorded.';}
function mail_flag_outcome(string $code):string{return ['ok'=>'The server read state changed.','unchanged'=>'The server already reported this read state.','flags'=>'The server refused the flag change.'][$code]??'Result not recorded.';}
function mail_message_document(string $html):string{return '<!doctype html><html><body><p>Sanitized formatted body</p></body></html>';}
function mail_message_history(string $accountId,int $page=1):array{global $fixtureMessageHistory;return $fixtureMessageHistory;}
function mail_flags_history(string $accountId):array{global $fixtureFlagHistory;return $fixtureFlagHistory;}
function ammv_visible_text(string $html):string{
    $text=html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    return trim((string)preg_replace('/\s+/u',' ',$text));
}
/** @param list<array<string,mixed>> $history @param list<array<string,mixed>> $flagHistory */
function ammv_render(bool $ready,?array $readResult,array $history=[],bool $flagsReady=false,array $flagHistory=[],array $options=[],array $get=[]):string{
    global $fixtureReady,$fixtureFlagsReady,$fixtureMessageHistory,$fixtureFlagHistory;
    $fixtureReady=$ready;$fixtureFlagsReady=$flagsReady;$fixtureMessageHistory=$history;$fixtureFlagHistory=$flagHistory;
    $accountId='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    $route=['account_id'=>$accountId,'revision'=>'7','folder'=>$options['folder']??'INBOX','uidvalidity'=>'1234','uid'=>'82'];
    $record=['label'=>'Support <mailbox>','address'=>'support&team@example.invalid','revision'=>7];$result=$readResult;
    $mailCopyAllowed=$options['copy_allowed']??true;$mailCopyReady=$options['copy_ready']??true;
    $replySenders=$options['senders']??[['id'=>'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb','revision'=>3,'label'=>'Sender <primary>','address'=>'sender&team@example.invalid']];
    $senderPage=(int)($options['sender_page']??1);$moreReplySenders=(bool)($options['more_senders']??false);$_GET=$get;
    ob_start();require CWP_CODE_ROOT.'/admin/views/mail_message.php';return (string)ob_get_clean();
}

try{
    $unprepared=ammv_render(false,null);
    ammv_ok('Unprepared message reading gives one real setup destination',str_contains($unprepared,'Message reading is not prepared')&&str_contains($unprepared,'view=mailboxes')&&!str_contains($unprepared,'data-message-read'));
    ammv_ok('Account identity is escaped before preparation',str_contains($unprepared,'Support &lt;mailbox&gt;')&&str_contains($unprepared,'support&amp;team@example.invalid')&&!str_contains($unprepared,'Support <mailbox>'));

    $history=[
        ['outcome'=>'success','started_at'=>'2026-12-04 17:30:00','folder'=>'INBOX','account_revision'=>7,'result_code'=>'ok'],
        ['outcome'=>'failed','started_at'=>'2026-12-03 10:00:00','folder'=>'Sent <unsafe>','account_revision'=>6,'result_code'=>'timeout'],
    ];
    $initial=ammv_render(true,null,$history,false,[],['sender_page'=>2,'more_senders'=>true],['p'=>'2']);
    ammv_ok('Exact route identity remains on the read action',str_contains($initial,'data-message-read')&&str_contains($initial,'value="mail_message_read"')&&str_contains($initial,'name="csrf" value="fixture-csrf"')&&str_contains($initial,'name="account_id" value="aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"')&&str_contains($initial,'name="revision" value="7"')&&str_contains($initial,'name="folder" value="INBOX"')&&str_contains($initial,'name="uidvalidity" value="1234"')&&str_contains($initial,'name="uid" value="82"'));
    $initialVisible=ammv_visible_text($initial);
    ammv_ok('Technical message identity stays action-bound instead of becoming ordinary terminology',str_contains($initialVisible,'internal server message reference')&&preg_match('/\bUID(?:VALIDITY)?\b/u',$initialVisible)===0);
    ammv_ok('Request limits and explicit-contact behavior remain visible',str_contains($initial,'Allow 2 seconds')&&str_contains($initial,'up to 240 message requests per hour')&&str_contains($initial,'does not refresh automatically'));
    ammv_ok('Protected-copy actions retain CSRF, sender revision and draft identity',str_contains($initial,'data-mail-copy-controls')&&str_contains($initial,'data-mail-copy-form')&&str_contains($initial,'name="draft_id"')&&str_contains($initial,'value="mail_message_reply"')&&str_contains($initial,'value="mail_message_reply_all"')&&str_contains($initial,'value="mail_message_forward"')&&str_contains($initial,'value="bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb:3"'));
    ammv_ok('Sending-account text and pagination remain escaped and exact',str_contains($initial,'Sender &lt;primary&gt; · sender&amp;team@example.invalid')&&str_contains($initial,'Sending account page 2')&&str_contains($initial,'Previous sending accounts')&&str_contains($initial,'More sending accounts'));
    ammv_ok('Initial state truthfully reports no loaded message',str_contains($initial,'No message loaded for this page')&&!str_contains($initial,'data-message-content'));
    ammv_ok('Message history is escaped, machine-readable and historically fenced',str_contains($initial,'datetime="2026-12-04T17:30:00Z"')&&str_contains($initial,'Sent &lt;unsafe&gt;')&&!str_contains($initial,'Sent <unsafe>')&&str_contains($initial,'Historical settings')&&str_contains($initial,'History page 2'));
    ammv_ok('Every visible message history row preserves the installed workspace-card selector',substr_count($initial,'<article class="workspace-card" data-message-history-record>')===2);
    ammv_ok('History stores no subject sender or content claim',str_contains($initial,'Subjects, senders and message contents are not saved')&&!str_contains($initial,'SYNTHETIC PRIVATE'));

    $scoped=ammv_render(true,null,[$history[0]]);
    ammv_ok('A staff-scoped history projection renders exactly one installed-acceptance card',substr_count($scoped,'<article class="workspace-card"')===1&&str_contains($scoped,'Message loaded safely.'));
    ammv_ok('Scoped history cannot leak an omitted request',!str_contains($scoped,'Sent &lt;unsafe&gt;')&&!str_contains($scoped,'The incoming server did not answer.'));

    $content=['seen'=>false,'subject'=>'Unsafe <subject>','from'=>'Sender & Person <sender@example.invalid>','date'=>'Thu <unsafe>','headers_truncated'=>true,
        'text'=>'Plain <script>alert(1)</script> & text','html'=>'<script>unsafe()</script><p>body</p>','has_html'=>true,'format_available'=>true,
        'additional_inline_parts'=>2,'attachments'=>[
            ['name'=>'unsafe <file>.txt','size'=>123],
            ['name'=>'unsafe <file>.txt','size'=>123],
        ]];
    $result=['code'=>'ok','loaded_at'=>'2026-12-04 18:00:00','content'=>$content];
    $flagHistory=[['outcome'=>'success','started_at'=>'2026-12-04 18:01:00','folder'=>'INBOX','account_revision'=>7,'mark_seen'=>1,'applied'=>1,'result_code'=>'ok']];
    $loaded=ammv_render(true,$result,[$history[0]],true,$flagHistory);
    ammv_ok('Loaded headers and plaintext remain escaped',str_contains($loaded,'Unsafe &lt;subject&gt;')&&str_contains($loaded,'Sender &amp; Person &lt;sender@example.invalid&gt;')&&str_contains($loaded,'Thu &lt;unsafe&gt;')&&str_contains($loaded,'Plain &lt;script&gt;alert(1)&lt;/script&gt; &amp; text')&&!str_contains($loaded,'<script>unsafe()'));
    ammv_ok('Loaded server state and explicit flag action remain exact',str_contains($loaded,'Unread on server')&&str_contains($loaded,'data-message-flag')&&str_contains($loaded,'value="mail_message_flag"')&&str_contains($loaded,'name="mark" value="read"')&&str_contains($loaded,'Mark read on server')&&str_contains($loaded,'Allow 5 seconds'));
    ammv_ok('Formatted message retains isolated sandbox and referrer policy',str_contains($loaded,'data-message-formatted')&&str_contains($loaded,'sandbox="allow-popups allow-popups-to-escape-sandbox"')&&str_contains($loaded,'referrerpolicy="no-referrer"')&&str_contains($loaded,'Sanitized formatted body'));
    ammv_ok('Attachment download keeps exact identity, CSRF, index and action',str_contains($loaded,'data-message-attachments')&&str_contains($loaded,'data-mail-attachment')&&str_contains($loaded,'name="attachment" value="0"')&&str_contains($loaded,'value="mail_message_attachment"')&&str_contains($loaded,'unsafe &lt;file&gt;.txt (123 bytes)'));
    ammv_ok('Repeated attachment downloads have distinct escaped attachment-specific names',str_contains($loaded,'aria-label="Download attachment 1: unsafe &lt;file&gt;.txt"')&&str_contains($loaded,'aria-label="Download attachment 2: unsafe &lt;file&gt;.txt"')&&!str_contains($loaded,'aria-label="Download attachment 1: unsafe <file>.txt"')&&substr_count($loaded,'aria-label="Download attachment ')===2);
    ammv_ok('Additional-part and truncated-header guidance remain truthful',str_contains($loaded,'A long header has been shortened')&&str_contains($loaded,'2 additional inline parts are not displayed'));
    ammv_ok('Flag history is separate, scoped and content-free',str_contains($loaded,'Your recent flag requests')&&str_contains($loaded,'data-flag-history-record')&&str_contains($loaded,'Flag read changed')&&str_contains($loaded,'Message contents are never saved'));
    ammv_ok('Safety guidance distinguishes loading draft copy and sending',str_contains($loaded,'Loading message text never changes the server read flag')&&str_contains($loaded,'Attachments download only after a separate recorded request')&&str_contains($loaded,'nothing is sent from this screen'));

    $flagBoundary=[];
    for($index=0;$index<21;$index++)$flagBoundary[]=['outcome'=>'success','started_at'=>'2026-12-04 18:'.str_pad((string)$index,2,'0',STR_PAD_LEFT).':00','folder'=>'INBOX','account_revision'=>7,'mark_seen'=>$index%2,'applied'=>1,'result_code'=>'ok'];
    $boundedFlags=ammv_render(true,null,[],true,$flagBoundary);
    ammv_ok('The complete bounded flag-history reader result remains visible',substr_count($boundedFlags,'data-flag-history-record')===21&&str_contains($boundedFlags,'21 SHOWN'));

    $failure=ammv_render(true,['code'=>'timeout']);
    ammv_ok('Read failure is accessible and never invents content',str_contains($failure,'role="alert"')&&str_contains($failure,'Message could not be loaded')&&str_contains($failure,'The incoming server did not answer.')&&!str_contains($failure,'data-message-content'));
    $unavailable=$content;$unavailable['text']='Fallback';$unavailable['html']=null;$unavailable['format_available']=false;
    $formatBlocked=ammv_render(true,['code'=>'ok','loaded_at'=>'2026-12-04 18:00:00','content'=>$unavailable]);
    ammv_ok('Unavailable formatted content retains its installed selector and safe fallback',str_contains($formatBlocked,'data-message-format-unavailable')&&str_contains($formatBlocked,'Formatted content is unavailable')&&str_contains($formatBlocked,'Fallback'));
    $emptyBody=$content;$emptyBody['text']=null;$emptyBody['html']=null;$emptyBody['has_html']=false;$emptyBody['format_available']=false;$emptyBody['attachments']=[];$emptyBody['additional_inline_parts']=0;
    $noBody=ammv_render(true,['code'=>'ok','loaded_at'=>'2026-12-04 18:00:00','content'=>$emptyBody]);
    ammv_ok('Missing inline content remains distinct from a failed request',str_contains($noBody,'data-message-no-body')&&str_contains($noBody,'No supported inline text was provided')&&str_contains($noBody,'Attachment contents are not displayed'));
    $sent=ammv_render(true,null,[],false,[],['folder'=>'Sent','copy_allowed'=>false]);
    ammv_ok('Non-INBOX route cannot expose copied-draft actions',str_contains($sent,'available only from INBOX')&&!str_contains($sent,'data-mail-copy-form'));

    $source=file_get_contents(CWP_CODE_ROOT.'/admin/views/mail_message.php');if($source===false)throw new RuntimeException('source unavailable');
    ammv_ok('View retains its direct-access boot guard',str_contains($source,"if (!defined('CWP_BOOT'))"));
    ammv_ok('View remains presentation-only',preg_match('/\b(?:query|mail_message_read|mail_message_attachment|mail_message_record|redirect|curl_exec)\s*\(/',$source)===0);
    ammv_ok('Existing installed-browser selectors remain exact',str_contains($source,'data-mail-message')&&str_contains($source,'data-message-read')&&str_contains($source,'data-message-content')&&str_contains($source,'data-message-plain')&&str_contains($source,'data-message-formatted')&&str_contains($source,'data-message-attachments')&&str_contains($source,'data-mail-attachment')&&str_contains($source,'data-message-flag')&&str_contains($source,'data-mail-copy-controls')&&str_contains($source,'data-mail-copy-form'));
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." mail-message view checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." mail-message view checks; exact identities, isolated content, drafts, attachments and history verified.\n";

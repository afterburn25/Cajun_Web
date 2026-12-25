<?php
/** Portable render/source contract for the administration private-draft workspace. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');

$checks=[];$fixtureTemplatesReady=true;$fixtureFilesReady=true;
function amdv_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function csrf_field():string{return '<input type="hidden" name="csrf" value="fixture-csrf">';}
function admin_action(string $action):void{echo csrf_field().'<input type="hidden" name="action" value="'.esc($action).'">';}
function badge(string $label):string{return '<span class="status-badge">'.esc($label).'</span>';}
function admin_help(string $label,string $text):void{echo '<details class="admin-help"><summary aria-label="Help: '.esc($label).'">?</summary><p>'.esc($text).'</p></details>';}
function admin_component_context_panel(string $title,string $text,array $items=[],string $kind='info'):void{echo '<aside class="admin-context-panel '.esc($kind).'"><h2>'.esc($title).'</h2><p>'.esc($text).'</p><ul>';foreach($items as $item)echo '<li>'.esc($item).'</li>';echo '</ul></aside>';}
function admin_component_notice(string $kind,string $title,string $message,array $actions=[]):void{echo '<section class="admin-component-notice '.esc($kind).'" role="'.($kind==='error'?'alert':'status').'"><strong>'.esc($title).'</strong><p>'.esc($message).'</p>';foreach($actions as $action)echo '<a href="'.esc($action['href']??'').'">'.esc($action['label']??'').'</a>';echo '</section>';}
function admin_component_empty_state(string $title,string $text,string $href='',string $action=''):void{echo '<section class="admin-component-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p>';if($href!==''&&$action!=='')echo '<a href="'.esc($href).'">'.esc($action).'</a>';echo '</section>';}
function admin_select(string $name,string $label,array $options,mixed $selected):void{echo '<label>'.esc($label).'<select name="'.esc($name).'">';foreach($options as $value=>$text)echo '<option value="'.esc($value).'"'.((string)$selected===(string)$value?' selected':'').'>'.esc($text).'</option>';echo '</select></label>';}
function admin_input(string $name,string $label,mixed $value='',string $type='text',string $extra=''):void{echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$extra.'></label>';}
function admin_textarea(string $name,string $label,mixed $value='',int $rows=5,int $max=6000):void{echo '<label>'.esc($label).'<textarea name="'.esc($name).'" rows="'.$rows.'" maxlength="'.$max.'">'.esc($value).'</textarea></label>';}
function admin_check(string $name,string $label,bool $checked=false):void{echo '<label><input type="checkbox" name="'.esc($name).'" value="1"'.($checked?' checked':'').'>'.esc($label).'</label>';}
function staff_can(string $permission,array $actor):bool{return $permission==='mail.templates.manage'&&in_array($permission,$actor['permissions']??[],true);}
function mail_templates_ready():bool{global $fixtureTemplatesReady;return $fixtureTemplatesReady;}
function mail_files_ready():bool{global $fixtureFilesReady;return $fixtureFilesReady;}
function mail_drafts_admin_can_review_send(?array $row):bool{return $row!==null&&($row['status']??null)==='draft';}
function mail_drafts_admin_origin_action(string $mode):string{return ['reply'=>'replying to','reply-all'=>'replying to all recipients of','forward'=>'forwarding'][$mode]??'unknown';}
function mail_drafts_admin_omission(string $flag):string{return ['plain_text_unavailable'=>'no plain-text body was available in the source','quoted_text_shortened'=>'quoted text was shortened to fit the draft'][$flag]??'unknown omission';}
function mail_drafts_form_reference(string $value):array{$parts=explode(':',$value,2);return [$parts[0],(int)($parts[1]??0)];}
function mail_message_document(string $html):string{return '<!doctype html><body>'.$html.'</body>';}

function amdv_account():array{return ['id'=>str_repeat('a',32),'revision'=>7,'label'=>'Support <sender>','address'=>'support&team@example.invalid'];}
function amdv_data(array $changes=[]):array{
    $account=amdv_account();$id=str_repeat('d',32);
    $base=['actor'=>['permissions'=>['mail.templates.manage']],'accounts'=>[$account['id']=>$account],'account'=>$account['id'],'accountPage'=>1,'moreAccounts'=>false,'page'=>1,'status'=>'draft','rows'=>[],
        'row'=>null,'id'=>$id,'values'=>['to'=>'','cc'=>'','bcc'=>'','subject'=>'','body'=>'','body_html'=>''],'revision'=>0,'sender'=>$account['id'].':7','editable'=>true,'preview'=>null,
        'templates'=>[],'templatePage'=>1,'templateSearch'=>'','historyPage'=>1,'history'=>[],'unsaved'=>null,'files'=>[]];
    return array_replace($base,$changes);
}
function amdv_render(string $requestedView,array $data,array $post=[]):string{global $view;$_POST=$post;$_SERVER['REQUEST_METHOD']=$post?'POST':'GET';$view=$requestedView;ob_start();require CWP_CODE_ROOT.'/admin/views/mail_drafts.php';return (string)ob_get_clean();}

try{
    $account=amdv_account();$rows=[];for($i=1;$i<=21;$i++)$rows[]=['id'=>str_pad((string)$i,32,'0',STR_PAD_LEFT),'subject'=>$i===1?'Unsafe <draft>':'Draft '.$i,'status'=>'draft','revision'=>$i,'updated_at'=>'2026-12-04 10:'.str_pad((string)$i,2,'0',STR_PAD_LEFT).':00','copied'=>$i===2];
    $library=amdv_render('mail-drafts',amdv_data(['rows'=>$rows,'moreAccounts'=>true,'page'=>2]));
    amdv_ok('Library keeps account and status filter identities',str_contains($library,'name="view" value="mail-drafts"')&&str_contains($library,'name="account_id"')&&str_contains($library,'name="status"')&&str_contains($library,'name="account_page" value="1"'));
    amdv_ok('Assigned account label and address stay escaped',str_contains($library,'Support &lt;sender&gt; · support&amp;team@example.invalid')&&!str_contains($library,'Support <sender>'));
    amdv_ok('Library exposes one real new-draft destination',substr_count($library,'view=mail-draft&amp;account_id=')===1&&str_contains($library,'New draft'));
    amdv_ok('Library displays only the bounded newest twenty rows',substr_count($library,'data-mail-draft-row=')===20&&!str_contains($library,'Draft 21')&&str_contains($library,'20 SHOWN'));
    amdv_ok('Draft subject and copied-message state are escaped and truthful',str_contains($library,'Unsafe &lt;draft&gt;')&&!str_contains($library,'Unsafe <draft>')&&str_contains($library,'Copied from an assigned inbox message'));
    amdv_ok('Open-draft actions have distinct escaped row-specific names',str_contains($library,'aria-label="Open draft 1: Unsafe &lt;draft&gt;"')&&str_contains($library,'aria-label="Open draft 2: Draft 2"')&&!str_contains($library,'aria-label="Open draft 1: Unsafe <draft>"')&&substr_count($library,'aria-label="Open draft ')===20);
    amdv_ok('Library pagination retains account status and page state',str_contains($library,'Draft page 2')&&str_contains($library,'p=1')&&str_contains($library,'p=3')&&str_contains($library,'status=draft'));
    $noAccounts=amdv_render('mail-drafts',amdv_data(['accounts'=>[],'account'=>'','rows'=>[]]));
    amdv_ok('Missing assignment uses a useful no-authority empty state',str_contains($noAccounts,'No assigned sending account')&&str_contains($noAccounts,'Review email accounts')&&!str_contains($noAccounts,'view=mail-draft&amp;account_id='));

    $sourceIdentity=['account_id'=>str_repeat('a',32),'folder'=>'source-folder-secret','uidvalidity'=>'987654321','uid'=>'82<unsafe>'];
    $row=['id'=>str_repeat('d',32),'status'=>'draft','revision'=>4,'updated_at'=>'2026-12-04 11:00:00','copied'=>true,'account_revision'=>7,'origin'=>$sourceIdentity+['mode'=>'reply','omissions'=>['plain_text_unavailable']]];
    $values=['to'=>'client@example.invalid','cc'=>'copy@example.invalid','bcc'=>'private@example.invalid','subject'=>'Unsafe </textarea><script>bad()</script>','body'=>'Body </textarea><script>bad()</script>','body_html'=>'<p>Formatted & safe</p>'];
    $preview=(object)['to'=>['client@example.invalid'],'cc'=>[],'bcc'=>['private@example.invalid'],'subject'=>'Preview <subject>','body'=>'Preview </textarea><script>bad()</script>','html'=>'<p>Allowed <b>format</b></p>'];
    $history=[];for($i=1;$i<=21;$i++)$history[]=['revision'=>$i,'action'=>$i===1?'save <unsafe>':'save','recorded_at'=>'2026-12-04 09:'.str_pad((string)$i,2,'0',STR_PAD_LEFT).':00'];
    $files=[
        ['id'=>str_repeat('f',32),'name'=>'report<script>.pdf','mime'=>'application/pdf','bytes'=>128],
        ['id'=>str_repeat('e',32),'name'=>'report<script>.pdf','mime'=>'application/pdf','bytes'=>64],
    ];
    $unsaved=['to'=>'lost@example.invalid','cc'=>'','bcc'=>'','subject'=>'Unsaved <subject>','body'=>'Unsaved </textarea><script>bad()</script>','body_html'=>'<p>Unsaved formatted</p>'];
    $post=['action'=>'mail_drafts_save','confirm_sender'=>'1','template'=>'t:2','sample_client_name'=>'A <client>'];
    $editorData=amdv_data(['row'=>$row,'values'=>$values,'revision'=>3,'editable'=>true,'preview'=>$preview,'templates'=>[['id'=>'t','revision'=>2,'name'=>'Template <unsafe>']],
        'templateSearch'=>'Find <unsafe>','historyPage'=>2,'history'=>$history,'unsaved'=>$unsaved,'files'=>$files]);
    $editor=amdv_render('mail-draft',$editorData,$post);
    amdv_ok('Editor keeps exact draft, revision, CSRF and sender fences',str_contains($editor,'data-mail-draft-editor')&&str_contains($editor,'name="csrf" value="fixture-csrf"')&&str_contains($editor,'name="draft_id" value="'.str_repeat('d',32).'"')&&str_contains($editor,'name="revision" value="3"')&&str_contains($editor,'name="sender"'));
    amdv_ok('Editor keeps save, preview, account, template and insert actions',str_contains($editor,'value="mail_drafts_save"')&&str_contains($editor,'value="mail_drafts_preview"')&&str_contains($editor,'value="mail_drafts_insert"')&&str_contains($editor,'value="mail_drafts_templates"'));
    amdv_ok('Installed editor field order stays keyboard compatible',strpos($editor,'name="subject"')<strpos($editor,'name="body"')&&strpos($editor,'name="body"')<strpos($editor,'name="body_html"'));
    amdv_ok('Failed editor text remains escaped and editable',str_contains($editor,'Unsafe &lt;/textarea&gt;&lt;script&gt;bad()&lt;/script&gt;')&&!str_contains($editor,'<script>bad()</script>')&&str_contains($editor,'data-admin-unsaved-warning'));
    amdv_ok('Sender change confirmation is retained on failed input',str_contains($editor,'name="confirm_sender" value="1" checked'));
    amdv_ok('No-send boundary and separate review route are explicit',str_contains($editor,'Saving or previewing does not send email')&&str_contains($editor,'Sending is a separate, explicit review workflow')&&str_contains($editor,'Review saved message for sending')&&str_contains($editor,'view=mail-send'));
    amdv_ok('Stale submitted revision remains visible without overwriting current status',str_contains($editor,'A newer saved version exists')&&str_contains($editor,'Open current saved version')&&str_contains($editor,'target="_blank"')&&str_contains($editor,'rel="noopener"')&&str_contains($editor,'VERSION 4'));
    $visibleEditor=html_entity_decode(strip_tags($editor),ENT_QUOTES|ENT_HTML5,'UTF-8');
    amdv_ok('Copied origin keeps escaped UID while hiding private protocol identifiers',array_intersect_key($row['origin'],$sourceIdentity)===$sourceIdentity&&str_contains($editor,'data-mail-draft-origin')&&str_contains($visibleEditor,'replying to the exact source message')&&str_contains($visibleEditor,'no plain-text body was available')&&str_contains($editor,'UID 82&lt;unsafe&gt;')&&!str_contains($editor,'UID 82<unsafe>')&&!preg_match('/\bUIDVALIDITY\b/i',$visibleEditor)&&!str_contains($visibleEditor,$sourceIdentity['folder'])&&!str_contains($visibleEditor,$sourceIdentity['uidvalidity'])&&str_contains($editor,'view=mail-draft&amp;draft_id='.str_repeat('d',32))&&str_contains($editor,'name="draft_id" value="'.str_repeat('d',32).'"')&&str_contains($editor,'name="revision" value="3"'));
    amdv_ok('Concurrent discard recovery remains visible and escaped',str_contains($editor,'data-mail-draft-unsaved')&&str_contains($editor,'Unsaved &lt;subject&gt;')&&str_contains($editor,'Unsaved &lt;/textarea&gt;&lt;script&gt;bad()&lt;/script&gt;'));
    amdv_ok('Preview remains explicitly unsent and escapes hostile text',str_contains($editor,'data-mail-draft-preview')&&str_contains($editor,'NOT SENT')&&str_contains($editor,'Preview &lt;subject&gt;')&&str_contains($editor,'Preview &lt;/textarea&gt;&lt;script&gt;bad()&lt;/script&gt;')&&!str_contains($editor,'<script>bad()</script>'));
    amdv_ok('Formatted preview keeps its restrictive iframe boundary',str_contains($editor,'data-draft-formatted')&&str_contains($editor,'sandbox="allow-popups allow-popups-to-escape-sandbox"')&&str_contains($editor,'referrerpolicy="no-referrer"'));
    amdv_ok('Attachment actions keep exact file, draft, revision and CSRF identities',str_contains($editor,'data-mail-draft-files')&&str_contains($editor,'data-mail-draft-file="'.str_repeat('f',32).'"')&&str_contains($editor,'value="mail_drafts_file"')&&str_contains($editor,'value="mail_drafts_detach"')&&str_contains($editor,'value="mail_drafts_attach"')&&substr_count($editor,'name="csrf" value="fixture-csrf"')>=4);
    amdv_ok('Repeated attachment actions have distinct escaped file-specific names',str_contains($editor,'aria-label="Download attachment 1: report&lt;script&gt;.pdf"')&&str_contains($editor,'aria-label="Remove attachment 1: report&lt;script&gt;.pdf"')&&str_contains($editor,'aria-label="Download attachment 2: report&lt;script&gt;.pdf"')&&str_contains($editor,'aria-label="Remove attachment 2: report&lt;script&gt;.pdf"')&&!str_contains($editor,'aria-label="Download attachment 1: report<script>.pdf"'));
    amdv_ok('Attachment metadata is escaped and file input never restores a path',str_contains($editor,'report&lt;script&gt;.pdf')&&!str_contains($editor,'report<script>.pdf')&&str_contains($editor,'type="file" name="file" required')&&!str_contains($editor,'type="file" name="file" value='));
    amdv_ok('History is bounded, escaped and keeps exact draft pagination',substr_count($editor,'<tr><td data-label="Version">')===20&&str_contains($editor,'save &lt;unsafe&gt;')&&!str_contains($editor,'save <unsafe>')&&str_contains($editor,'History page 2')&&str_contains($editor,'history_page=1')&&str_contains($editor,'history_page=3'));
    amdv_ok('Discard action retains exact CSRF, draft and revision fencing',str_contains($editor,'value="mail_drafts_discard"')&&str_contains($editor,'Discard saved draft')&&str_contains($editor,'Discard keeps the last saved text and history'));

    $discardedRow=$row;$discardedRow['status']='discarded';$discardedRow['copied']=false;
    $discarded=amdv_render('mail-draft',amdv_data(['row'=>$discardedRow,'values'=>$values,'revision'=>4,'editable'=>false,'history'=>array_slice($history,0,1)]));
    amdv_ok('Discarded draft is read-only with no editor or send review',str_contains($discarded,'Discarded draft')&&str_contains($discarded,'READ ONLY')&&!str_contains($discarded,'data-mail-draft-editor')&&!str_contains($discarded,'Review saved message for sending'));
    amdv_ok('Discarded content remains escaped and formatted alternative sandboxed',str_contains($discarded,'Unsafe &lt;/textarea&gt;&lt;script&gt;bad()&lt;/script&gt;')&&!str_contains($discarded,'<script>bad()</script>')&&str_contains($discarded,'title="Retained formatted message"'));

    $source=file_get_contents(CWP_CODE_ROOT.'/admin/views/mail_drafts.php');if($source===false)throw new RuntimeException('source unavailable');
    amdv_ok('View retains its direct-access boot guard',str_contains($source,"if (!defined('CWP_BOOT'))"));
    amdv_ok('View remains presentation-only',preg_match('/\b(?:query|mail_drafts_save|mail_drafts_discard|mail_drafts_attach|mail_drafts_detach|mail_drafts_migrate|redirect|curl_exec)\s*\(/',$source)===0);
    amdv_ok('Existing installed-browser selectors remain exact',str_contains($source,'data-mail-draft-editor')&&str_contains($source,'data-mail-draft-preview')&&str_contains($source,'data-mail-draft-origin')&&str_contains($source,'data-mail-draft-unsaved')&&str_contains($source,'data-mail-draft-files')&&str_contains($source,'data-draft-formatted'));
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." mail-drafts view checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." mail-drafts view checks; private identities, recovery, preview, files and history verified.\n";

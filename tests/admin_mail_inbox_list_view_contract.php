<?php
/** Portable contract for the loaded-header list in mail inbox administration. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');
$checks=[];$mailListReady=true;$mailListMessagesReady=true;
function amil_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="fixture-csrf"><input type="hidden" name="action" value="'.esc($action).'">';}
function mail_inbox_ready():bool{global $mailListReady;return $mailListReady;}
function mail_messages_ready():bool{global $mailListMessagesReady;return $mailListMessagesReady;}
function mail_inbox_folders():array{return ['INBOX','Sent'];}
function mail_inbox_message(string $code):string{return ['ok'=>'Recent folder headers loaded.','timeout'=>'The mail server did not answer.'][$code]??'No final result was recorded.';}
function mail_inbox_history(string $accountId,int $page):array{return [];}
/** @param array<string,mixed>|null $result */
function amil_render(?array $result,bool $messagesReady=true):string{
 global $mailListMessagesReady;$mailListMessagesReady=$messagesReady;$_GET=[];
 $accountId='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';$folder='INBOX';$record=['label'=>'Support <mailbox>','address'=>'support&team@example.invalid','revision'=>7];
 ob_start();require CWP_CODE_ROOT.'/admin/views/mail_inbox.php';return (string)ob_get_clean();
}

$result=['code'=>'ok','loaded_at'=>'2026-12-05 18:00:00','batch'=>[
 'folder'=>'INBOX <unsafe>','total'=>5,'uidvalidity'=>'1234','messages'=>[
  ['uid'=>'82','seen'=>false,'subject'=>'Unsafe <subject>','from'=>'Sender & Person <sender@example.invalid>','date'=>'Fri, 05 Dec 2026 17:59:00 +0000','headers_truncated'=>true],
  ['uid'=>'83','seen'=>true,'subject'=>'','from'=>'','date'=>'','headers_truncated'=>false],
  ['uid'=>'84','seen'=>true,'subject'=>'Unsafe <subject>','from'=>'Second sender <second@example.invalid>','date'=>'Fri, 05 Dec 2026 18:00:00 +0000','headers_truncated'=>false],
 ],
]];
$html=amil_render($result);
amil_ok('Loaded list is an accessible responsive table region',str_contains($html,'class="admin-card table-wrap" role="region"')&&str_contains($html,'tabindex="0"')&&str_contains($html,'<caption id="loaded-headers-heading" class="sr-only">Loaded INBOX &lt;unsafe&gt; message headers</caption>')&&substr_count($html,'scope="col"')===5);
amil_ok('Each actual header remains one semantic row with exact UID',substr_count($html,'data-inbox-uid=')===3&&str_contains($html,'data-inbox-uid="82"')&&str_contains($html,'data-inbox-uid="83"')&&str_contains($html,'data-inbox-uid="84"'));
amil_ok('Provider header values remain escaped',str_contains($html,'Unsafe &lt;subject&gt;')&&str_contains($html,'Sender &amp; Person &lt;sender@example.invalid&gt;')&&!str_contains($html,'Unsafe <subject>'));
amil_ok('Server read state remains display-only',str_contains($html,'Unread on server')&&str_contains($html,'Read on server')&&!str_contains($html,'mail_message_flag'));
amil_ok('Missing and truncated headers stay truthful',str_contains($html,'A long header has been shortened for this view.')&&str_contains($html,'(No subject)')&&substr_count($html,'Not provided')>=2);
amil_ok('Open actions retain CSRF and immutable message identity',substr_count($html,'data-open-message')===3&&substr_count($html,'name="csrf"')===4&&str_contains($html,'name="action" value="mail_message_read"')&&str_contains($html,'name="uidvalidity" value="1234"')&&str_contains($html,'name="uid" value="82"'));
amil_ok('Open labels distinguish duplicate and missing subjects by exact UID',str_contains($html,'Open message<span class="sr-only">: Unsafe &lt;subject&gt; · UID 82</span>')&&str_contains($html,'Open message<span class="sr-only">: (No subject) · UID 83</span>')&&str_contains($html,'Open message<span class="sr-only">: Unsafe &lt;subject&gt; · UID 84</span>'));

$blocked=amil_render($result,false);
amil_ok('Unprepared message reading keeps rows but renders no open action',substr_count($blocked,'data-inbox-uid=')===3&&!str_contains($blocked,'data-open-message')&&str_contains($blocked,'An owner must prepare message reading before you can open this message.'));
$empty=$result;$empty['batch']['messages']=[];$empty['batch']['total']=0;$emptyHtml=amil_render($empty);
amil_ok('Server-empty result remains distinct and has no empty table',str_contains($emptyHtml,'data-inbox-empty')&&str_contains($emptyHtml,'server reported an empty folder')&&!str_contains($emptyHtml,'loaded-headers-heading'));
$initial=amil_render(null);
amil_ok('Initial state remains no-request state',str_contains($initial,'No headers loaded for this page.')&&!str_contains($initial,'loaded-headers-heading'));

$source=file_get_contents(CWP_CODE_ROOT.'/admin/views/mail_inbox.php');
amil_ok('Owned inbox view remains readable',$source!==false);
if($source!==false){
 amil_ok('Existing request and message actions remain the only actions',substr_count($source,"admin_action('mail_inbox_read')")===1&&substr_count($source,"admin_action('mail_message_read')")===1);
 amil_ok('View adds no retrieval send draft delete or provider execution',preg_match('/\b(?:mail_inbox_read|mail_send|mail_reply|mail_draft|mail_delete|curl_exec|stream_socket_client)\s*\(/',$source)===0);
 amil_ok('Existing installed-browser selectors remain available',array_reduce(['data-mail-inbox','data-folder-choice','data-inbox-read','data-inbox-loaded','data-inbox-empty','data-inbox-uid','data-open-message'],static fn(bool $ok,string $needle):bool=>$ok&&str_contains($source,$needle),true));
}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." mail inbox list checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." mail inbox list checks; read-only header presentation and message identities verified.\n";

<?php
/** Portable presentation contract for bounded mail-account administration lists. */
declare(strict_types=1);

if(PHP_SAPI!=='cli')exit(2);

function mav_render_worker(string $scenario,string $root):never {
    define('CWP_BOOT',true);
    $GLOBALS['mav_scenario']=$scenario;$GLOBALS['mav_actor']=['id'=>7];
    function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
    function badge(string $label):string{return '<span class="status-badge">'.esc($label).'</span>';}
    function admin_component_help(string $label,string $summary,array $details=[],string $href='',string $linkLabel=''):void{
        $detailLabels=['why'=>'Why it matters','when'=>'When to use it','effect'=>'What changes','consequence'=>'Important consequence','external'=>'External setup'];
        if(array_diff(array_keys($details),array_keys($detailLabels)))throw new AssertionError('Unsupported contextual-help detail key.');
        echo '<details class="admin-context-help" role="note"><summary aria-label="Help: '.esc($label).'">?</summary><p>'.esc($summary).'</p><dl>';
        foreach($detailLabels as $key=>$heading){
            if(!isset($details[$key])||!is_string($details[$key])||trim($details[$key])==='')continue;
            echo '<div><dt>'.esc($heading).'</dt><dd>'.esc(trim($details[$key])).'</dd></div>';
        }
        echo '</dl></details>';
    }
    function empty_admin(string $title,string $text,string $link='',string $button='Add your first item'):void{echo '<div class="admin-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p>';if($link!=='')echo '<a class="btn gold" href="'.esc($link).'">'.esc($button).'</a>';echo '</div>';}
    function admin_action(string $action):void{echo '<input type="hidden" name="action" value="'.esc($action).'">';}
    function admin_input(string $name,string $label,mixed $value='',string $type='text',string $attributes=''):void{echo '<label>'.esc($label).'<input type="'.esc($type).'" name="'.esc($name).'" value=""></label>';}
    function mail_drafts_admin_access(array $actor):bool{return true;}
    function mail_notices_access(array $actor):bool{return true;}
    function mail_inbox_ready():bool{return true;}
    function mail_messages_ready():bool{return true;}
    function mail_flags_ready():bool{return true;}
    function mail_notices_ready():bool{return true;}
    function mail_submissions_ready():bool{return true;}
    function mail_copies_ready():bool{return true;}
    function mail_accounts_assigned(int $page):array {
        if(str_contains($GLOBALS['mav_scenario'],'empty'))return [];
        $rows=[
            ['id'=>'read','label'=>'Shared "Inbox" & <Team>','address'=>'read@example.invalid','can_read'=>1,'can_send'=>0,'expires_at'=>null,'credentials'=>'PRIVATE_ASSIGNMENT_SECRET'],
            ['id'=>'send','label'=>'Shared "Inbox" & <Team>','address'=>'send@example.invalid','can_read'=>0,'can_send'=>1,'expires_at'=>1893456000],
            ['id'=>'both','label'=>'Shared "Inbox" & <Team>','address'=>'read@example.invalid','can_read'=>1,'can_send'=>1,'expires_at'=>1893542400],
        ];
        for($i=4;$i<=21;$i++)$rows[]=['id'=>'assigned-'.$i,'label'=>'Assigned '.$i,'address'=>'a'.$i.'@example.invalid','can_read'=>1,'can_send'=>0,'expires_at'=>null];
        return $rows;
    }
    function mail_accounts_list(int $page):array {
        if(str_contains($GLOBALS['mav_scenario'],'empty'))return [];
        $rows=[
            ['id'=>'enabled','label'=>'Owner <Inbox>','address'=>'owner@example.invalid','enabled'=>1,'revision'=>4,'credentials'=>'PRIVATE_ACCOUNT_SECRET'],
            ['id'=>'disabled','label'=>'Owner <Inbox>','address'=>'owner@example.invalid','enabled'=>0,'revision'=>9,'credentials'=>'ANOTHER_PRIVATE_SECRET'],
        ];
        for($i=3;$i<=21;$i++)$rows[]=['id'=>'account-'.$i,'label'=>'Account '.$i,'address'=>'account'.$i.'@example.invalid','enabled'=>1,'revision'=>$i,'credentials'=>'PRIVATE_'.$i];
        return $rows;
    }

    $_GET=[];$view=str_starts_with($scenario,'assigned')?'mailboxes':'mail-accounts';
    if(str_ends_with($scenario,'page2'))$_GET['p']='2';
    $actor=$GLOBALS['mav_actor'];
    include $root.'/site/admin/views/mail_accounts.php';
    exit(0);
}

if(($argv[1]??'')==='render')mav_render_worker((string)($argv[2]??''),dirname(__DIR__));

$checks=[];
function mav_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];}
/** @return array{html:string,error:string,status:int} */
function mav_render(string $scenario):array {
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'render',$scenario],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))return ['html'=>'','error'=>'Unable to start render worker.','status'=>2];
    fclose($pipes[0]);$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    return ['html'=>$html===false?'':$html,'error'=>$error===false?'':$error,'status'=>proc_close($process)];
}

$manager=mav_render('manager');$html=$manager['html'];
mav_ok('Manager list renders cleanly',$manager['status']===0&&$manager['error']==='');
mav_ok('Mail capability copy covers every saved draft representation',str_contains($html,'Send saved plaintext drafts after submission storage is prepared. A draft can also include a formatted HTML alternative alongside the plain text.')
    &&str_contains($html,'Open individual messages after message reading is prepared.')
    &&str_contains($html,'Bounded message attachments download only through an explicit authorized request.')
    &&!str_contains($html,'Reading and sending messages remain unavailable'));
mav_ok('Manager help separates saving, connection checks and assignment',str_contains($html,'Help: Email account safety')&&str_contains($html,'does not test a connection')&&str_contains($html,'separate staff assignment')&&str_contains($html,'Stored passwords are encrypted and never displayed or refilled.'));
mav_ok('Manager list truthfully reports the bounded loaded page',str_contains($html,'Page 1 · 20 accounts loaded')&&!str_contains($html,'Account 21'));
mav_ok('Manager list uses an accessible responsive table',str_contains($html,'class="admin-card table-wrap" role="region"')&&str_contains($html,'aria-labelledby="saved-mail-title"')&&str_contains($html,'tabindex="0"'));
mav_ok('Manager rows preserve escaped identity, status and revision',str_contains($html,'Owner &lt;Inbox&gt;')&&!str_contains($html,'Owner <Inbox>')&&str_contains($html,'>enabled<')&&str_contains($html,'>disabled<')&&str_contains($html,'<td>4</td>')&&str_contains($html,'<td>9</td>'));
mav_ok('Exact duplicate manager identities have distinct escaped settings actions',str_contains($html,'view=mail-account&amp;account_id=enabled')&&str_contains($html,'aria-label="Open settings for Owner &lt;Inbox&gt; · owner@example.invalid · account 1 on this page"')&&str_contains($html,'view=mail-account&amp;account_id=disabled')&&str_contains($html,'aria-label="Open settings for Owner &lt;Inbox&gt; · owner@example.invalid · account 2 on this page"'));
mav_ok('Manager list never renders stored credentials',!str_contains($html,'PRIVATE_ACCOUNT_SECRET')&&!str_contains($html,'ANOTHER_PRIVATE_SECRET')&&!str_contains($html,'PRIVATE_21'));
mav_ok('Manager pagination retains the next bounded page',str_contains($html,'aria-label="Email account pages"')&&str_contains($html,'view=mail-accounts&amp;p=2')&&str_contains($html,'>Next<'));

$assigned=mav_render('assigned');$html=$assigned['html'];
mav_ok('Assigned mailbox guidance includes plaintext and optional formatted drafts',str_contains($html,'Send saved plaintext drafts after submission storage is prepared. A draft can also include a formatted HTML alternative alongside the plain text.'));
mav_ok('Assigned list renders cleanly',$assigned['status']===0&&$assigned['error']==='');
mav_ok('Assigned help explains access, expiry and credential privacy',str_contains($html,'Help: Assigned email access')&&str_contains($html,'background server action')&&str_contains($html,'assignment can expire')&&str_contains($html,'passwords are never shown'));
mav_ok('Assigned list reports only the displayed bounded rows',str_contains($html,'Page 1 · 20 available accounts loaded')&&!str_contains($html,'Assigned 21'));
mav_ok('Read-only assignment exposes only its distinct inbox action',str_contains($html,'aria-label="Open inbox for Shared &quot;Inbox&quot; &amp; &lt;Team&gt; · read@example.invalid · account 1 on this page"')&&!str_contains($html,'aria-label="Create draft for Shared &quot;Inbox&quot; &amp; &lt;Team&gt; · read@example.invalid · account 1 on this page"'));
mav_ok('Duplicate send assignment exposes distinct escaped draft and submission actions',str_contains($html,'aria-label="Open drafts for Shared &quot;Inbox&quot; &amp; &lt;Team&gt; · send@example.invalid · account 2 on this page"')&&str_contains($html,'aria-label="Create draft for Shared &quot;Inbox&quot; &amp; &lt;Team&gt; · send@example.invalid · account 2 on this page"')&&str_contains($html,'aria-label="Open submission history for Shared &quot;Inbox&quot; &amp; &lt;Team&gt; · send@example.invalid · account 2 on this page"'));
mav_ok('Exact duplicate assigned identities have distinct inbox actions',substr_count($html,'aria-label="Open inbox for Shared &quot;Inbox&quot; &amp; &lt;Team&gt; · read@example.invalid')===2&&str_contains($html,'aria-label="Open inbox for Shared &quot;Inbox&quot; &amp; &lt;Team&gt; · read@example.invalid · account 3 on this page"'));
mav_ok('Assigned access and UTC expiry are truthful',str_contains($html,'Assigned: Read</td>')&&str_contains($html,'Assigned: Send</td>')&&str_contains($html,'Assigned: Read and Send')&&str_contains($html,'2030-01-01 00:00:00 UTC'));
mav_ok('Assigned list never renders credential material',!str_contains($html,'PRIVATE_ASSIGNMENT_SECRET'));
mav_ok('Assigned workspace retains authorized draft, submission and notice destinations',str_contains($html,'view=mail-drafts')&&str_contains($html,'view=mail-submissions')&&str_contains($html,'view=mail-notices'));

$managerEmpty=mav_render('manager-empty');$html=$managerEmpty['html'];
mav_ok('True manager empty state offers the existing safe add path',$managerEmpty['status']===0&&str_contains($html,'No email accounts have been saved.')&&str_contains($html,'view=mail-account')&&str_contains($html,'Add email account'));
$assignedEmpty=mav_render('assigned-empty');$html=$assignedEmpty['html'];
mav_ok('True assignment empty state explains explicit owner grant',$assignedEmpty['status']===0&&str_contains($html,'No currently available email accounts are assigned to you.')&&str_contains($html,'grant your administrator profile Read or Send access'));
$pageEmpty=mav_render('manager-empty-page2');$html=$pageEmpty['html'];
mav_ok('Later empty page remains truthful and links backward',$pageEmpty['status']===0&&str_contains($html,'No email accounts on this page.')&&str_contains($html,'view=mail-accounts&amp;p=1')&&str_contains($html,'Previous page'));

$source=file_get_contents(dirname(__DIR__).'/site/admin/views/mail_accounts.php');
mav_ok('Owned mail-account view is readable',$source!==false);
if($source!==false){
    $listing=explode("<?php else:\n    \$accountId=",$source,2)[0];
    mav_ok('List help uses only production-supported detail keys',preg_match("/['\"](?:expiry|credentials|assignments)['\"]\s*=>/",$listing)===0&&str_contains($listing,"['when'=>")&&str_contains($listing,"['effect'=>")&&substr_count($listing,"'consequence'=>")===2);
    mav_ok('List redesign adds no storage, connection or message operation',preg_match('/\b(?:INSERT|UPDATE|DELETE FROM|mail_accounts_save|mail_connections_check|send_message|curl_)\s*\(/i',$listing)===0);
    mav_ok('Existing bounded readers and pagination sentinel remain authoritative',str_contains($listing,'mail_accounts_assigned($page)')&&str_contains($listing,'mail_accounts_list($page)')&&substr_count($listing,'array_slice($rows,0,20)')>=2&&str_contains($source,'count($rows)>20'));
}

$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." mail-account list checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." mail-account list checks; bounded data, credential privacy, access truth and accessibility verified.\n";

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');

$checks=[];
function activity_history_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function site_url(string $path=''):string{return '/'.ltrim($path,'/');}
function csrf_field():string{return '<input type="hidden" name="csrf" value="fixture-csrf">';}
function admin_component_empty_state(string $title,string $text,string $href='',string $action=''):void{echo '<section data-empty><h2>'.esc($title).'</h2><p>'.esc($text).'</p></section>';}
require CWP_CODE_ROOT.'/includes/layout/activity.php';
function activity_history_render(array $feed,int $count,bool $unread):string{ob_start();activity_admin_history($feed,$count,$unread);return (string)ob_get_clean();}

try{
    $feed=['rows'=>[
        ['event_key'=>'message:41','kind'=>'message','project_title'=>'Project <One>','item_title'=>'Client & owner reply','occurred_at'=>'2026-12-04 10:00:00','read_at'=>null],
        ['event_key'=>'message:42','kind'=>'message','project_title'=>'Project <One>','item_title'=>'','occurred_at'=>'2026-12-04 10:00:00','read_at'=>'2026-12-04 10:01:00'],
    ],'next'=>'message:42'];
    $html=activity_history_render($feed,2,false);
    activity_history_ok('Administration history uses a named keyboard-focusable four-column region',str_contains($html,'role="region"')&&str_contains($html,'aria-labelledby="project-updates-caption"')&&str_contains($html,'tabindex="0"')&&substr_count($html,'scope="col"')===4);
    activity_history_ok('Unread summary is derived from supplied saved count',str_contains($html,'aria-label="2 unread project updates"')&&str_contains($html,'>2 UNREAD</span>'));
    activity_history_ok('All and unread filters retain exact routes and current state',str_contains($html,'href="/admin/index.php?view=activity" aria-current="page"')&&str_contains($html,'view=activity&amp;filter=unread'));
    activity_history_ok('Visible history retains one bulk and exact per-event read controls',substr_count($html,'name="action" value="activity_mark"')===3&&substr_count($html,'name="csrf" value="fixture-csrf"')===3&&str_contains($html,'Mark visible project updates read')&&str_contains($html,'>Mark read</button>')&&str_contains($html,'>Mark unread</button>'));
    activity_history_ok('Rows preserve escaped identities text and destinations',str_contains($html,'data-event-key="message:41"')&&str_contains($html,'Project &lt;One&gt;')&&str_contains($html,'Client &amp; owner reply')&&!str_contains($html,'Project <One>')&&str_contains($html,'view=activity&amp;open=message%3A41'));
    activity_history_ok('Duplicate visible row actions have exact distinct escaped accessible names',str_contains($html,'aria-label="Open Client message for Project &lt;One&gt; recorded 2026-12-04 10:00:00 UTC (message:41)"')&&str_contains($html,'aria-label="Open Client message for Project &lt;One&gt; recorded 2026-12-04 10:00:00 UTC (message:42)"')&&str_contains($html,'aria-label="Mark read: Client message for Project &lt;One&gt; recorded 2026-12-04 10:00:00 UTC (message:41)"')&&str_contains($html,'aria-label="Mark unread: Client message for Project &lt;One&gt; recorded 2026-12-04 10:00:00 UTC (message:42)"'));
    activity_history_ok('Saved status and explicit machine-readable UTC times remain visible',substr_count($html,'workspace-status">Unread')===1&&substr_count($html,'workspace-status">Read')===1&&substr_count($html,'datetime="2026-12-04T10:00:00Z"')===2&&substr_count($html,'2026-12-04 10:00:00 UTC')>=2);
    activity_history_ok('Cursor pagination preserves all-filter and exact saved cursor',str_contains($html,'filter=all&amp;before=message%3A42')&&str_contains($html,'Older updates'));
    ob_start();activity_form('client',['message:41'],'read','Mark read');$clientForm=(string)ob_get_clean();
    activity_history_ok('Optional accessible names leave the existing client read form contract unchanged',str_contains($clientForm,'action="/portal/index.php?activity=1"')&&str_contains($clientForm,'name="keys" value="[&quot;message:41&quot;]"')&&str_contains($clientForm,'name="state" value="read"')&&str_contains($clientForm,'>Mark read</button>')&&!str_contains($clientForm,'aria-label='));

    $empty=activity_history_render(['rows'=>[],'next'=>''],0,true);
    activity_history_ok('Unread empty state is inert and view-scoped',str_contains($empty,'No unread project updates in this view')&&str_contains($empty,'This page contains no unread project updates.')&&!str_contains($empty,'caught up')&&!str_contains($empty,'name="action" value="activity_mark"')&&!str_contains($empty,'<table>'));
    $racedUnread=activity_history_render(['rows'=>[],'next'=>'message:40'],7,true);
    activity_history_ok('Zero-row unread view does not overclaim during count or cursor races',str_contains($racedUnread,'7 UNREAD')&&str_contains($racedUnread,'No unread project updates in this view')&&str_contains($racedUnread,'Newer or older authorized pages may contain other activity.')&&str_contains($racedUnread,'before=message%3A40')&&!str_contains($racedUnread,'caught up'));
    $cursorEmpty=activity_history_render(['rows'=>[],'next'=>'decision:39'],4,false);
    activity_history_ok('Zero-row all view remains neutral when other authorized pages exist',str_contains($cursorEmpty,'No project updates in this view')&&str_contains($cursorEmpty,'Newer or older pages may contain other activity.')&&str_contains($cursorEmpty,'before=decision%3A39')&&!str_contains($cursorEmpty,'No project updates yet'));
    $capped=activity_history_render(['rows'=>[],'next'=>''],100,false);
    activity_history_ok('Capped summary avoids claiming an exact count',str_contains($capped,'aria-label="99 or more unread project updates"')&&str_contains($capped,'>99+ UNREAD</span>'));

    $source=(string)file_get_contents(CWP_CODE_ROOT.'/includes/layout/activity.php');
    activity_history_ok('Accepted setup and read-state validation remain exact',str_contains($source,"posted('password',1000)")&&str_contains($source,"in_array(\$state,['read','unread'],true)")&&str_contains($source,"json_decode(posted('keys',3000),true)"));
    activity_history_ok('Project summary uses the project unread model rather than combined ticket total',str_contains($source,'$count=activity_count($audience)')&&!str_contains($source,"\$count=workspace_activity_summary(\$audience)['count']"));
    activity_history_ok('Client activity copy and message labels retain accepted audience expressions',str_contains($source,"\$audience==='client'?', invoices, payments and website releases':' and client decisions'")&&str_contains($source,"'message'=>\$audience==='client'?'Studio message':'Client message'"));
    preg_match('/function activity_admin_history.*?function activity_render/s',$source,$helper);
    activity_history_ok('Presentation helper adds no audit persistence export purge billing messaging network or destructive execution',isset($helper[0])&&preg_match('/\b(?:activity_mark|query|export|purge|delete|unlink|payment|mail|send_message|curl_exec)\s*\(/i',$helper[0])===0);
}catch(Throwable $e){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected exception: '.$e->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." activity-history list checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." activity-history list checks; saved-data, authority and no-execution boundaries verified.\n";

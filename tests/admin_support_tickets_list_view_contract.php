<?php
/** Portable presentation contract for the bounded support-ticket administration queue. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);

function st_fixture_item(string $id,string $subject,string $client,string $status,?int $assignee,int $unread,int $updated):array {
    return ['id'=>$id,'subject'=>$subject,'client_id'=>7,'client_name'=>$client,'status'=>$status,'assignee_id'=>$assignee,'revision'=>3,'updated_at'=>$updated,'read'=>['unread'=>$unread]];
}
function st_render_worker(string $scenario,string $root):never {
    define('CWP_BOOT',true);$GLOBALS['st_scenario']=$scenario;
    function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
    function support_tickets_form_number(array $values,string $name,int $maximum,int $minimum=0):int{$value=(int)($values[$name]??0);if($value<$minimum||$value>$maximum)throw new InvalidArgumentException('invalid number');return $value;}
    function support_tickets_form_text(array $values,string $name,int $maximum,bool $multiline=false,bool $empty=false):string{return is_string($values[$name]??null)?(string)$values[$name]:'';}
    function support_tickets_staff_page(int $page=0,?string $status=null,?int $client=null,?int $assignee=null):array {
        return match($GLOBALS['st_scenario']){
            'queue'=>['items'=>[
                st_fixture_item(str_repeat('a',32),'Login <problem>','Café & Co','open',4,2,1764921600),
                st_fixture_item(str_repeat('b',32),'Billing question','Bayou Studio','resolved',null,0,1764835200),
                st_fixture_item(str_repeat('c',32),'Domain handoff','Cypress Studio','pending',104,1,1764748800),
                st_fixture_item(str_repeat('d',32),'Login <problem>','Café & Co','open',null,0,1764662400),
            ],'more'=>true,'page'=>$page],
            'bounded-assignee'=>['items'=>[st_fixture_item(str_repeat('c',32),'Domain handoff','Cypress Studio','pending',104,1,1764748800)],'more'=>false,'page'=>$page],
            default=>['items'=>[],'more'=>false,'page'=>$page],
        };
    }
    function support_tickets_staff_choices():array{return ['items'=>[['id'=>4,'name'=>'Alex <Support>']],'more'=>true];}
    function admin_select(string $name,string $label,array $options,mixed $selected):void{echo '<label>'.esc($label).'<select name="'.esc($name).'">';foreach($options as $value=>$text)echo '<option value="'.esc($value).'"'.((string)$selected===(string)$value?' selected':'').'>'.esc($text).'</option>';echo '</select></label>';}
    function admin_input(string $name,string $label,mixed $value,string $type='text',string $attributes=''):void{echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$attributes.'></label>';}
    function admin_component_help(string $label,string $summary,array $details=[],string $href='',string $linkLabel=''):void{echo '<details role="note"><summary aria-label="Help: '.esc($label).'">?</summary><p>'.esc($summary).'</p>';foreach($details as $detail)echo '<p>'.esc($detail).'</p>';echo '</details>';}
    function badge(string $label):string{return '<span class="status-badge">'.esc($label).'</span>';}
    function icon(string $name):string{return '<span data-icon="'.esc($name).'">icon</span>';}
    function empty_admin(string $title,string $text,string $link='',string $button=''):void{echo '<div class="admin-empty">'.icon('layers').'<h2>'.esc($title).'</h2><p>'.esc($text).'</p>';if($link!=='')echo '<a href="'.esc($link).'">'.esc($button).'</a>';echo '</div>';}
    $_GET=[];$view='tickets';
    if($scenario==='queue')$_GET=['p'=>'1','status'=>'open','client'=>'7','assignee'=>'4'];
    elseif($scenario==='bounded-assignee')$_GET=['assignee'=>'104'];
    elseif($scenario==='filtered-empty')$_GET=['status'=>'closed'];
    include $root.'/site/admin/views/tickets.php';exit(0);
}
if(($argv[1]??'')==='render')st_render_worker((string)($argv[2]??''),dirname(__DIR__));

$checks=[];
function st_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];}
/** @return array{html:string,error:string,status:int} */
function st_render(string $scenario):array{$pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'render',$scenario],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);if(!is_resource($process))return ['html'=>'','error'=>'process','status'=>2];fclose($pipes[0]);$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);return ['html'=>$html===false?'':$html,'error'=>$error===false?'':$error,'status'=>proc_close($process)];}

$queue=st_render('queue');$html=$queue['html'];
st_ok('Queue render exits cleanly',$queue['status']===0&&$queue['error']==='');
st_ok('Ticket workspace identifies the current destination',str_contains($html,'aria-label="Support ticket workspace"')&&preg_match('/aria-current="page"[^>]+view=tickets/',$html)===1);
st_ok('Privacy help distinguishes public replies and private notes',str_contains($html,'Help: Support conversation privacy')&&str_contains($html,'Private staff notes remain hidden')&&str_contains($html,'does not send a message or change a ticket'));
st_ok('Real filters preserve selected status client and staff',str_contains($html,'name="status"')&&str_contains($html,'value="open" selected')&&str_contains($html,'name="client" type="number" value="7"')&&str_contains($html,'value="4" selected'));
st_ok('Bounded queue scope and real count are explicit',str_contains($html,'up to 10 conversations')&&str_contains($html,'Page 2 currently contains 4 conversations.'));
st_ok('Stored subject client and staff values are escaped',str_contains($html,'Login &lt;problem&gt;')&&!str_contains($html,'Login <problem>')&&str_contains($html,'Café &amp; Co')&&str_contains($html,'Alex &lt;Support&gt;'));
st_ok('Table retains real status unread and UTC update facts',str_contains($html,'<span class="status-badge">open</span>')&&str_contains($html,'>2</td>')&&str_contains($html,'2025-12-05 08:00:00 UTC'));
st_ok('Unassigned state remains explicit',str_contains($html,'Billing question')&&str_contains($html,'Unassigned'));
st_ok('Row outside the bounded chooser avoids guessing staff lifecycle',str_contains($html,'Domain handoff')&&str_contains($html,'Assigned staff not in current chooser')&&!str_contains($html,'Former or unavailable'));
st_ok('Queue is an accessible responsive table region',str_contains($html,'class="admin-card table-wrap" role="region"')&&str_contains($html,'tabindex="0"')&&str_contains($html,'<th scope="col">Assigned staff</th>'));
st_ok('Duplicate subjects retain distinct escaped ticket actions',str_contains($html,'ticket='.str_repeat('a',32))&&str_contains($html,'aria-label="Review ticket '.str_repeat('a',32).': Login &lt;problem&gt; for Café &amp; Co"')&&str_contains($html,'ticket='.str_repeat('d',32))&&str_contains($html,'aria-label="Review ticket '.str_repeat('d',32).': Login &lt;problem&gt; for Café &amp; Co"'));
st_ok('Pagination preserves current filters and direction',str_contains($html,'rel="prev"')&&str_contains($html,'rel="next"')&&str_contains($html,'status=open&amp;client=7&amp;assignee=4'));
st_ok('Read-only queue introduces no mutation form',!str_contains($html,'method="post"')&&!str_contains($html,'name="action"'));

$bounded=st_render('bounded-assignee');$html=$bounded['html'];
st_ok('Selected assignee outside the bounded chooser remains filterable without guessed history',$bounded['status']===0&&$bounded['error']===''&&str_contains($html,'value="104" selected')&&str_contains($html,'Assigned staff not in current chooser')&&!str_contains($html,'Previously assigned'));
st_ok('Help discloses bounded staff-name scope',str_contains($html,'bounded current assignment chooser')&&str_contains($html,'without guessing why it is absent'));

$filtered=st_render('filtered-empty');$html=$filtered['html'];
st_ok('Filtered empty render exits cleanly',$filtered['status']===0&&$filtered['error']==='');
st_ok('Filtered empty state explains reset without data change',str_contains($html,'No conversations match these filters.')&&str_contains($html,'No ticket has been changed.')&&str_contains($html,'Clear filters'));
$empty=st_render('empty');$html=$empty['html'];
st_ok('True empty state uses the existing conversation path',$empty['status']===0&&str_contains($html,'No client conversations yet.')&&str_contains($html,'Open a conversation only when an active client needs tracked support.')&&str_contains($html,'view=ticket-new'));

$source=file_get_contents(dirname(__DIR__).'/site/admin/views/tickets.php');
st_ok('Owned ticket view remains readable',$source!==false);
if($source!==false){$listing=explode("if(\$view==='ticket-new')",$source,2)[0];st_ok('Queue retains the authoritative bounded staff reader',str_contains($listing,'support_tickets_staff_page($page,$status?:null,$client,$assignee)'));st_ok('Queue adds no storage network or customer-message behavior',preg_match('/\b(?:INSERT|UPDATE|DELETE FROM|curl_|mail\s*\(|send_message)\b/i',$listing)===0);}

$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." support-ticket list checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." support-ticket list checks; bounded privacy, filters, data, accessibility and empty states verified.\n";

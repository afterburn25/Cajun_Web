<?php
/** Portable render and source contract for consultation list/detail views. */
declare(strict_types=1);

define('CWP_BOOT',true);
$root=dirname(__DIR__);$checks=[];
function ac_ok(string $label,bool $passed):void{global $checks;$checks[]=['name'=>$label,'passed'=>$passed];}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function table(string $name):string{return 'ci_'.$name;}
function site_url(string $path):string{return '/'.$path;}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function admin_help(string $label,string $text):void{echo '<details><summary aria-label="Help: '.esc($label).'">?</summary><p>'.esc($text).'</p></details>';}
function badge(string $label):string{return '<span class="status-badge '.esc($label).'">'.esc(str_replace('_',' ',$label)).'</span>';}
function empty_admin(string $title,string $text,string $link='',string $button=''):void{echo '<div class="admin-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p><a href="'.esc($link).'">'.esc($button).'</a></div>';}
function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="synthetic"><input type="hidden" name="action" value="'.esc($action).'">';}
function admin_input(string $name,string $label,mixed $value='',string $type='text',string $extra=''):void{echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$extra.'></label>';}
function admin_select(string $name,string $label,array $options,mixed $selected):void{echo '<label>'.esc($label).'<select name="'.esc($name).'">';foreach($options as $value=>$text)echo '<option value="'.esc($value).'" '.((string)$selected===(string)$value?'selected':'').'>'.esc($text).'</option>';echo '</select></label>';}
$acRows=[];$acSettings=[];$acDetail=[];$acOffered=[];
function all(string $sql,array $params=[]):array{global $acRows;return $acRows;}
function appointments_settings():array{global $acSettings;return $acSettings;}
function appointments_get(int $id,int $page=1):array{global $acDetail;return $acDetail;}
function appointments_public():array{global $acOffered;return $acOffered;}
function appointments_value(array $values,string $key,string $default=''):string{return is_string($values[$key]??null)?substr($values[$key],0,500):$default;}
function appointments_label(int $start,int $end,string $zone):string{return 'Jan 10, 2030 09:00–09:30 '.$zone;}
function appointments_slot_select(array $offered,string $value):void{admin_select('slot','Requested time (studio time zone)',[''=>'Choose an offered time','1894266000'=>'Jan 10, 2030 09:00'],$value);}
function appointments_zone_select(string $value):void{admin_select('timezone','Your display time zone',['UTC'=>'UTC','America/Chicago'=>'America/Chicago'],$value);}
/** @param array<string,mixed> $variables */
function ac_render(string $path,array $variables=[]):string{extract($variables,EXTR_SKIP);ob_start();include $path;return (string)ob_get_clean();}

$future=time()+86400;
$acRows=[
 ['id'=>1,'lead_id'=>7,'name'=>'Pending <Prospect>','email'=>'pending@example.invalid','reference'=>'CONS-0007','starts_at'=>$future,'ends_at'=>$future+1800,'timezone'=>'America/Chicago','status'=>'requested'],
 ['id'=>2,'lead_id'=>8,'name'=>'Confirmed Prospect','email'=>'confirmed@example.invalid','reference'=>'CONS-0008','starts_at'=>$future+3600,'ends_at'=>$future+5400,'timezone'=>'UTC','status'=>'confirmed'],
];
$acSettings=['enabled'=>1];$_GET=[];$_POST=[];
$queue=ac_render($root.'/site/admin/views/appointments.php');
ac_ok('Queue renders bounded actual page counts',str_contains($queue,'2 appointments on this page · 1 pending · 1 confirmed'));
ac_ok('Queue escapes identity and labels its exact link',str_contains($queue,'Pending &lt;Prospect&gt;')&&!str_contains($queue,'Pending <Prospect>')&&str_contains($queue,'aria-label="Open consultation for Pending &lt;Prospect&gt;, inquiry CONS-0007"'));
ac_ok('Queue uses an accessible responsive table',str_contains($queue,'class="admin-card table-wrap"')&&str_contains($queue,'<caption class="sr-only">')&&substr_count($queue,'scope="col"')===5);
ac_ok('Queue retains every bounded status filter',array_reduce(['active','all','requested','confirmed','declined','cancelled'],static fn(bool $ok,string $value):bool=>$ok&&str_contains($queue,'value="'.$value.'"'),true));
ac_ok('Queue states the no-message boundary',str_contains($queue,'Help: Consultation calendar')&&str_contains($queue,'Contact the prospect separately'));

$lead=['reference'=>'CONS-0007','name'=>'Pending <Prospect>','email'=>'pending@example.invalid','consent'=>1];
$row=['id'=>1,'lead_id'=>7,'starts_at'=>$future,'ends_at'=>$future+1800,'timezone'=>'America/Chicago','status'=>'requested','revision'=>4];
$history=[['revision'=>4,'action'=>'requested','recorded_at'=>'2030-01-09 12:00:00','actor_name'=>'Studio Owner','actor_id'=>1,'snapshot'=>json_encode($row,JSON_THROW_ON_ERROR)]];
$acDetail=['lead'=>$lead,'row'=>$row,'history'=>$history];$acOffered=['enabled'=>true,'timezone'=>'America/Chicago','slots'=>[['start'=>$future+7200,'label'=>'Next available']]];
$_GET=['id'=>'7'];$_POST=[];$detail=ac_render($root.'/site/admin/views/appointment.php');
ac_ok('Detail escapes stored identity and renders consent',str_contains($detail,'Pending &lt;Prospect&gt;')&&!str_contains($detail,'Pending <Prospect>')&&str_contains($detail,'consent recorded'));
ac_ok('Detail retains all exact mutation actions',array_reduce(['appointments_confirm','appointments_reschedule','appointments_decline','appointments_cancel'],static fn(bool $ok,string $action):bool=>$ok&&substr_count($detail,'value="'.$action.'"')===1,true));
ac_ok('Every mutation retains id and revision fencing',substr_count($detail,'name="id" value="7"')===4&&substr_count($detail,'name="revision" value="4"')===4);
ac_ok('Both queue destinations keep the inquiry identity',str_contains($queue,'view=consultation&amp;id=7')&&str_contains($queue,'view=consultation&amp;id=8'));
ac_ok('Confirmation explains the session recheck and collects no unused credentials',
    str_contains($detail,'rechecking your current administrator session')&&!str_contains($detail,'name="current_password"')
    &&!str_contains($detail,'name="owner_password"')&&!str_contains($detail,'type="password"'));
$authority=file_get_contents(dirname(__DIR__).'/site/app/marketing/appointments.php');
ac_ok('Confirmation still rejects an invalid administrator session',
    is_string($authority)&&str_contains($authority,"if (\$action==='confirm') {\n            if (!admin_session_matches(\$actor)) throw new InvalidArgumentException("));
ac_ok('Availability settings still use owner credential verification',
    is_string($authority)&&str_contains($authority,'$actor=staff_owner($password)'));
ac_ok('Detail states no messaging or invitation occurs',str_contains($detail,'no confirmation, cancellation message or calendar invitation is sent'));
ac_ok('Detail sections and history are labelled',str_contains($detail,'aria-labelledby="consultation-record-title"')&&str_contains($detail,'aria-labelledby="consultation-confirm-title"')&&str_contains($detail,'Immutable saved versions'));

$queueSource=file_get_contents($root.'/site/admin/views/appointments.php');$detailSource=file_get_contents($root.'/site/admin/views/appointment.php');
ac_ok('View sources are readable',$queueSource!==false&&$detailSource!==false);
if($queueSource!==false&&$detailSource!==false){
 ac_ok('List and history remain bounded',str_contains($queueSource,'LIMIT 26 OFFSET')&&str_contains($detailSource,"array_slice(\$data['history'],0,20)"));
 ac_ok('Views contain no messaging provider or gateway execution',preg_match('/\b(?:send_message|mail|curl_exec|stream_socket_client|provider_[a-z_]+|authorize_[a-z_]+)\s*\(/',implode("\n",[$queueSource,$detailSource]))===0);
}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." consultation view checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." consultation view checks; rendering and boundaries verified.\n";

<?php
/** Portable render and source contract for the consultation detail administration view. */
declare(strict_types=1);

if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);
$root=dirname(__DIR__);$checks=[];$fixtureData=[];$fixtureOffered=[];
function acd_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function admin_help(string $label,string $text):void{echo '<details class="admin-help"><summary aria-label="Help: '.esc($label).'">?</summary><div role="note"><strong>'.esc($label).'</strong><p>'.esc($text).'</p></div></details>';}
function badge(string $label):string{return '<span class="status-badge '.esc(preg_replace('/[^a-z_]/','',$label)).'">'.esc(str_replace('_',' ',$label)).'</span>';}
function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="fixture-csrf"><input type="hidden" name="action" value="'.esc($action).'">';}
function appointments_get(int $id,int $page=1):array{global $fixtureData;return $fixtureData;}
function appointments_public():array{global $fixtureOffered;return $fixtureOffered;}
function appointments_value(array $values,string $key,string $default=''):string{return is_string($values[$key]??null)?substr($values[$key],0,500):$default;}
function appointments_label(int $start,int $end,string $zone):string{return 'Jan 10, 2030 09:00–09:30 '.$zone;}
function appointments_slot_select(array $offered,string $value):void{echo '<label>Requested time<select name="slot"><option value="">Choose an offered time</option><option value="1894266000"'.($value==='1894266000'?' selected':'').'>Jan 10, 2030</option></select></label>';}
function appointments_zone_select(string $value):void{echo '<label>Display time zone<select name="timezone"><option value="UTC"'.($value==='UTC'?' selected':'').'>UTC</option><option value="America/Chicago"'.($value==='America/Chicago'?' selected':'').'>America/Chicago</option></select></label>';}
function acd_render(array $get,array $post,array $data,array $offered):string{global $fixtureData,$fixtureOffered;$fixtureData=$data;$fixtureOffered=$offered;$_GET=$get;$_POST=$post;ob_start();require dirname(__DIR__).'/site/admin/views/appointment.php';return (string)ob_get_clean();}

$future=time()+86400;$lead=['reference'=>'CONS-<007>','name'=>'Pending <Prospect>','email'=>'pending&prospect@example.invalid','consent'=>1];
$row=['id'=>1,'lead_id'=>7,'starts_at'=>$future,'ends_at'=>$future+1800,'timezone'=>'America/Chicago','status'=>'requested','revision'=>4];
$snapshot=json_encode(['status'=>'requested','starts_at'=>$future,'ends_at'=>$future+1800,'timezone'=>'America/Chicago'],JSON_THROW_ON_ERROR);
$history=[['revision'=>4,'action'=>'requested <unsafe>','recorded_at'=>'2030-01-09 12:00:00','actor_name'=>'Owner <One>','actor_id'=>1,'snapshot'=>$snapshot]];
$offered=['enabled'=>true,'timezone'=>'America/Chicago','slots'=>[['start'=>$future+7200,'label'=>'Next available']]];
$detail=acd_render(['id'=>'7'],[],['lead'=>$lead,'row'=>$row,'history'=>$history],$offered);
acd_ok('Detail escapes contact inquiry and history identities',str_contains($detail,'Pending &lt;Prospect&gt;')&&!str_contains($detail,'Pending <Prospect>')&&str_contains($detail,'CONS-&lt;007&gt;')&&str_contains($detail,'Owner &lt;One&gt;')&&!str_contains($detail,'requested <unsafe>'));
acd_ok('Detail presents truthful consent and separate appointment status',str_contains($detail,'status-badge consent_recorded')&&str_contains($detail,'Contact consent: Recorded')&&str_contains($detail,'Appointment status and the inquiry sales status remain separate'));
acd_ok('Detail retains exact requested-state actions',array_reduce(['appointments_confirm','appointments_reschedule','appointments_decline','appointments_cancel'],static fn(bool $ok,string $action):bool=>$ok&&substr_count($detail,'name="action" value="'.$action.'"')===1,true));
acd_ok('Every requested-state mutation retains CSRF id and revision fencing',substr_count($detail,'name="csrf" value="fixture-csrf"')===4&&substr_count($detail,'name="id" value="7"')===4&&substr_count($detail,'name="revision" value="4"')===4);
acd_ok('Detail uses accessible unique decision sections',array_reduce(['consultation-contact-title','consultation-record-title','consultation-confirm-title','consultation-reschedule-title','consultation-release-title','consultation-history-title'],static fn(bool $ok,string $id):bool=>$ok&&substr_count($detail,'id="'.$id.'"')===1,true));
acd_ok('Detail states internal calendar and no-message boundaries',str_contains($detail,'studio scheduling decisions only')&&str_contains($detail,'no confirmation, cancellation message or calendar invitation is sent')&&str_contains($detail,'It does not notify the prospect'));
acd_ok('Current administrator session is rechecked without credential reentry',str_contains($detail,'rechecking your current administrator session')&&!str_contains($detail,'name="current_password"')&&!str_contains($detail,'name="owner_password"')&&!str_contains($detail,'type="password"'));
acd_ok('History is labeled immutable and renders saved status',str_contains($detail,'Immutable saved versions, newest first')&&str_contains($detail,'status-badge requested')&&str_contains($detail,'History page 1'));

$adopt=acd_render(['id'=>'7'],['id'=>'7','slot'=>'1894266000','timezone'=>'UTC'],['lead'=>$lead,'row'=>null,'history'=>[]],$offered);
acd_ok('Unscheduled inquiry exposes only the adopt action',substr_count($adopt,'name="action" value="appointments_adopt"')===1&&!str_contains($adopt,'appointments_confirm')&&!str_contains($adopt,'appointments_cancel'));
acd_ok('Adopt retry retains submitted nonsecret slot and zone',preg_match('/name="slot"[^>]*>.*value="1894266000" selected/s',$adopt)===1&&preg_match('/name="timezone"[^>]*>.*value="UTC" selected/s',$adopt)===1);
acd_ok('Adopt form retains exact inquiry and default revision fences',substr_count($adopt,'name="csrf" value="fixture-csrf"')===1&&str_contains($adopt,'name="id" value="7"')&&str_contains($adopt,'name="revision" value="1"'));
acd_ok('Adopt copy does not overclaim confirmation',str_contains($adopt,'Saving creates a pending studio record')&&str_contains($adopt,'It does not confirm the time with the prospect'));

$unavailable=acd_render(['id'=>'7'],[],['lead'=>$lead,'row'=>null,'history'=>[]],['enabled'=>false,'timezone'=>'UTC','slots'=>[]]);
acd_ok('Unavailable scheduling renders no mutation form',!str_contains($unavailable,'name="action"')&&str_contains($unavailable,'An owner must enable suitable availability'));

$closed=$row;$closed['status']='cancelled';
$closedDetail=acd_render(['id'=>'7'],[],['lead'=>$lead,'row'=>$closed,'history'=>$history],$offered);
acd_ok('Closed record exposes history without active mutation controls',!str_contains($closedDetail,'name="action"')&&!str_contains($closedDetail,'data-appointment-confirm')&&!str_contains($closedDetail,'data-appointment-reschedule')&&str_contains($closedDetail,'Appointment history'));

$longHistory=[];for($i=1;$i<=21;$i++)$longHistory[]=['revision'=>$i,'action'=>'saved','recorded_at'=>'2030-01-09 12:00:00','actor_name'=>null,'actor_id'=>0,'snapshot'=>$snapshot];
$paged=acd_render(['id'=>'7','history_page'=>'2'],[],['lead'=>$lead,'row'=>$closed,'history'=>$longHistory],$offered);
acd_ok('History pagination preserves exact inquiry and bounded page',str_contains($paged,'History page 2')&&str_contains($paged,'view=consultation&amp;id=7&amp;history_page=1')&&str_contains($paged,'view=consultation&amp;id=7&amp;history_page=3')&&substr_count($paged,'<details class="workspace-card">')===20);

$source=file_get_contents($root.'/site/admin/views/appointment.php');
acd_ok('Consultation detail source is readable',$source!==false);
if($source!==false){
    acd_ok('Detail preserves one native data read and bounded history rendering',substr_count($source,'appointments_get(')===1&&str_contains($source,"array_slice(\$data['history'],0,20)"));
    acd_ok('Detail contains no customer message calendar or provider transport calls',preg_match('/\b(?:send_message|mail|curl_exec|stream_socket_client|provider_[a-z_]+)\s*\(/',$source)===0);
    acd_ok('Detail source contains no repeated administrator credential controls',!str_contains($source,"admin_input('current_password'")&&!str_contains($source,"admin_input('owner_password'"));
}

$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." consultation detail checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." consultation detail checks; action, identity and communication boundaries verified.\n";

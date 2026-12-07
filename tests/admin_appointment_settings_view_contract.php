<?php
/** Portable render/source contract for the consultation availability administration view. */
declare(strict_types=1);

if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);
define('CWP_CODE_ROOT',dirname(__DIR__).'/site');

$checks=[];
function aasv_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view='',array $params=[]):string{$query=['view'=>$view]+$params;return '/admin/index.php?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);}
function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="synthetic-csrf"><input type="hidden" name="action" value="'.esc($action).'">';}
function admin_help(string $label,string $text):void{echo '<details class="admin-help"><summary aria-label="Help: '.esc($label).'">?</summary><div role="note"><strong>'.esc($label).'</strong><p>'.esc($text).'</p></div></details>';}
function appointments_value(array $values,string $key,string $default=''):string{return is_string($values[$key]??null)?substr($values[$key],0,500):$default;}
function table(string $name):string{return 'cwp_'.$name;}

$storedSettings=[
    'id'=>'1','revision'=>'7','timezone'=>'America/Chicago','slot_minutes'=>'45','buffer_minutes'=>'20','notice_minutes'=>'180','enabled'=>'1',
    'rules'=>json_encode([
        ['day'=>1,'start'=>540,'end'=>1020],
        ['day'=>3,'start'=>600,'end'=>1080],
        ['day'=>5,'start'=>720,'end'=>1440],
    ],JSON_THROW_ON_ERROR),
    'updated_by'=>'1','updated_at'=>'2026-12-04 12:00:00',
];
function appointments_settings():array{global $storedSettings;return $storedSettings;}

$history=[];
for($index=0;$index<21;$index++){
    $history[]=[
        'revision'=>7-$index,
        'snapshot'=>json_encode([
            'timezone'=>$index===0?'America/Chicago <unsafe>':'UTC',
            'slot_minutes'=>45,
            'buffer_minutes'=>20,
            'notice_minutes'=>180,
            'enabled'=>$index===0?1:0,
            'rules'=>$index===1?'[]':json_encode([['day'=>1,'start'=>540,'end'=>1020]],JSON_THROW_ON_ERROR),
        ],JSON_THROW_ON_ERROR),
        'actor_id'=>$index===2?0:5,
        'actor_name'=>$index===0?'Owner <script>':($index===2?null:'Studio owner'),
        'recorded_at'=>'2026-12-04 12:00:00',
    ];
}
function all(string $sql,array $params=[]):array{global $history;return $history;}

require_once CWP_CODE_ROOT.'/includes/layout/admin_components.php';

try{
    $source=file_get_contents(CWP_CODE_ROOT.'/admin/views/appointment_settings.php');
    $controller=file_get_contents(CWP_CODE_ROOT.'/admin/controllers/appointments.php');
    $service=file_get_contents(CWP_CODE_ROOT.'/app/marketing/appointments.php');
    if($source===false||$controller===false||$service===false)throw new RuntimeException('Consultation availability sources unavailable.');

    $_POST=[];$_GET=[];
    ob_start();require CWP_CODE_ROOT.'/admin/views/appointment_settings.php';$html=(string)ob_get_clean();

    aasv_ok('View retains its boot guard',str_contains($source,"if (!defined('CWP_BOOT'))"));
    aasv_ok('One settings form keeps the existing secure action',substr_count($html,'<form ')===1&&substr_count($html,'name="csrf"')===1&&substr_count($html,'name="action" value="appointments_configure"')===1);
    aasv_ok('Existing installed-workflow readiness marker remains visible',str_contains($html,'Studio availability'));
    aasv_ok('Optimistic settings revision remains exact',substr_count($html,'name="revision"')===1&&str_contains($html,'name="revision" value="7"')&&str_contains($controller,'appointments_configure($revision,$_POST'));
    aasv_ok('All retained top-level availability fields render once',array_reduce(['timezone','slot_minutes','buffer_minutes','notice_minutes','enabled'],static fn(bool $ok,string $field):bool=>$ok&&substr_count($html,'name="'.$field.'"')===1,true));
    aasv_ok('All seven weekdays keep their enable and time inputs',array_reduce(range(0,6),static fn(bool $ok,int $day):bool=>$ok&&substr_count($html,'name="hours['.$day.'][enabled]"')===1&&substr_count($html,'name="hours['.$day.'][start]"')===1&&substr_count($html,'name="hours['.$day.'][end]"')===1,true));
    aasv_ok('Stored weekday choices and end-of-day time render exactly',preg_match('/name="hours\[1\]\[enabled\]"[^>]*checked/',$html)===1&&str_contains($html,'value="09:00"')&&str_contains($html,'value="24:00"'));
    aasv_ok('HH:MM fields retain colon-capable text input on mobile',preg_match('/name="hours\[0\]\[start\]"[^>]*type="text"[^>]*maxlength="5"[^>]*placeholder="09:00"/',$html)===1&&preg_match('/name="hours\[0\]\[end\]"[^>]*type="text"[^>]*maxlength="5"[^>]*placeholder="17:00"/',$html)===1&&!preg_match('/name="hours\[[0-6]\]\[(?:start|end)\]"[^>]*inputmode="numeric"/',$html));
    aasv_ok('Time zone and timing limits retain native form constraints',preg_match('/name="timezone"[^>]*required/',$html)===1&&preg_match('/name="slot_minutes"[^>]*required/',$html)===1&&preg_match('/name="buffer_minutes"[^>]*max="120"/',$html)===1&&preg_match('/name="notice_minutes"[^>]*max="10080"/',$html)===1);
    aasv_ok('Current saved configuration drives truthful summary metrics',str_contains($html,'<strong>Enabled</strong>')&&str_contains($html,'<strong>America/Chicago</strong>')&&str_contains($html,'<strong>45 min</strong>')&&str_contains($html,'<strong>3</strong>')&&str_contains($html,'Weekdays configured'));
    aasv_ok('Help and field descriptions are keyboard and screen-reader reachable',substr_count($html,'class="admin-context-help"')>=7&&substr_count($html,'aria-describedby=')>=18&&str_contains($html,'role="note"'));
    aasv_ok('Unsaved-change protection is explicitly enabled for the form',str_contains($html,'data-appointment-settings data-admin-unsaved-warning'));
    aasv_ok('Normal settings GET has no rejected-save status or dirty marker',!str_contains($html,'availability-recovery-status')&&!str_contains($html,'data-admin-recovered-state'));
    aasv_ok('Save boundary truthfully describes session and concurrency checks',str_contains($html,'current authenticated owner session is rechecked')&&str_contains($html,'stale settings version')&&str_contains($service,'staff_owner($password)')&&str_contains($service,"(int)\$current['revision']!==\$revision"));
    aasv_ok('Buffer guidance matches retained-appointment conflict rejection',str_contains($html,'A larger buffer is rejected if it would conflict with appointments that are already scheduled.')&&str_contains($service,'That buffer conflicts with existing appointments.'));
    aasv_ok('No obsolete repeated-password control is rendered',!str_contains($html,'name="current_password"')&&!str_contains($source,"admin_input('current_password'"));
    aasv_ok('Messaging and calendar boundaries remain explicit',str_contains($html,'no invitation, confirmation or cancellation message is sent')&&str_contains($html,'does not send messages or connect a calendar'));
    aasv_ok('Existing appointments and retained history are not presented as deleted',str_contains($html,'Existing inquiries and appointments are retained')&&str_contains($html,'does not delete or cancel appointments')&&str_contains($html,'Saving creates a retained availability-history entry'));
    aasv_ok('History renders actual saved values and escapes stored text',str_contains($html,'Version 7')&&str_contains($html,'Monday · 09:00 – 17:00')&&str_contains($html,'America/Chicago &lt;unsafe&gt;')&&str_contains($html,'Owner &lt;script&gt;')&&!str_contains($html,'Owner <script>'));
    aasv_ok('History preserves empty-rule guidance and initial actor fallback',str_contains($html,'No weekdays were offered in this version.')&&str_contains($html,'Initial setup'));
    aasv_ok('History page one exposes only the valid older-page control',str_contains($html,'Page 1')&&!str_contains($html,'Newer history')&&str_contains($html,'history_page=2')&&str_contains($html,'Older history'));
    aasv_ok('View remains presentation and read-query only',!preg_match('/\b(?:query|redirect|mail|curl_exec|stream_socket_client)\s*\(/',$source)&&substr_count($source,'all(')===1);

    $storedSettings['enabled']='0';
    $_POST=[];$_GET=[];
    ob_start();require CWP_CODE_ROOT.'/admin/views/appointment_settings.php';$disabled=(string)ob_get_clean();
    aasv_ok('Disabled calendar reports preserved rules as configured rather than offered',str_contains($disabled,'<strong>Disabled</strong>')&&str_contains($disabled,'<strong>3</strong>')&&str_contains($disabled,'Weekdays configured')&&!str_contains($disabled,'Days currently offered'));
    aasv_ok('Disabled calendar preserves every saved weekday input',preg_match('/name="hours\[1\]\[enabled\]"[^>]*checked/',$disabled)===1&&preg_match('/name="hours\[3\]\[enabled\]"[^>]*checked/',$disabled)===1&&preg_match('/name="hours\[5\]\[enabled\]"[^>]*checked/',$disabled)===1&&preg_match('/name="enabled"[^>]*checked/',$disabled)!==1);
    $storedSettings['enabled']='1';

    $_POST=[
        'action'=>'appointments_configure','revision'=>'6','timezone'=>'Europe/London','slot_minutes'=>'60','buffer_minutes'=>'30','notice_minutes'=>'240','enabled'=>'1',
        'hours'=>[0=>['enabled'=>'1','start'=>'08:15','end'=>'16:45'],2=>['enabled'=>'1','start'=>'09:30','end'=>'17:30']],
        'current_password'=>'must-never-render','unrelated_secret'=>'also-never-render',
    ];
    $_GET=['history_page'=>'2'];
    ob_start();require CWP_CODE_ROOT.'/admin/views/appointment_settings.php';$recovery=(string)ob_get_clean();
    aasv_ok('Failed save recovers submitted top-level values',str_contains($recovery,'value="Europe/London" selected')&&str_contains($recovery,'value="60" selected')&&str_contains($recovery,'name="buffer_minutes" type="number" value="30"')&&str_contains($recovery,'name="notice_minutes" type="number" value="240"'));
    aasv_ok('Failed save recovers only submitted weekday choices',preg_match('/name="hours\[0\]\[enabled\]"[^>]*checked/',$recovery)===1&&str_contains($recovery,'value="08:15"')&&preg_match('/name="hours\[1\]\[enabled\]"[^>]*checked/',$recovery)!==1&&!str_contains($recovery,'value="09:00"'));
    aasv_ok('Failed save keeps enabled choice and stale revision until explicit reload',preg_match('/name="enabled"[^>]*checked/',$recovery)===1&&str_contains($recovery,'name="revision" value="6"')&&str_contains($recovery,'If availability changed, reload before resubmitting.'));
    aasv_ok('Failed save identifies retained values to assistive technology',substr_count($recovery,'id="availability-recovery-status"')===1&&str_contains($recovery,'role="status"')&&str_contains($recovery,'aria-describedby="availability-recovery-status"')&&str_contains($recovery,'submitted availability was not saved'));
    aasv_ok('Rejected save requests shared initial-dirty handling',substr_count($recovery,'data-admin-recovered-state')===1&&str_contains($recovery,'data-admin-unsaved-warning data-admin-recovered-state'));
    aasv_ok('Secrets and unrelated submitted fields never render',!str_contains($recovery,'must-never-render')&&!str_contains($recovery,'also-never-render'));
    aasv_ok('History page two retains bounded bidirectional navigation',str_contains($recovery,'Page 2')&&str_contains($recovery,'history_page=1')&&str_contains($recovery,'Newer history')&&str_contains($recovery,'history_page=3')&&str_contains($recovery,'Older history'));

    $_POST=[
        'action'=>'appointments_configure','revision'=>'7','timezone'=>'Rejected & zone','slot_minutes'=>'75',
        'buffer_minutes'=>str_repeat('8',13),'notice_minutes'=>str_repeat('9',13),'enabled'=>'1',
        'hours'=>[0=>['enabled'=>'1','start'=>'123456','end'=>'abcdef']],
    ];
    $_GET=[];
    ob_start();require CWP_CODE_ROOT.'/admin/views/appointment_settings.php';$invalidRecovery=(string)ob_get_clean();
    aasv_ok('Rejected finite select values remain visible without becoming accepted service values',str_contains($invalidRecovery,'value="Rejected &amp; zone" selected')&&str_contains($invalidRecovery,'Submitted value: Rejected &amp; zone — choose a valid studio time zone')&&str_contains($invalidRecovery,'value="75" selected')&&str_contains($invalidRecovery,'Submitted value: 75 — choose an offered consultation length'));
    aasv_ok('Recovery refuses values beyond the service byte limits',!str_contains($invalidRecovery,str_repeat('8',13))&&!str_contains($invalidRecovery,str_repeat('9',13))&&!str_contains($invalidRecovery,'value="123456"')&&!str_contains($invalidRecovery,'value="abcdef"')&&str_contains($invalidRecovery,'name="buffer_minutes" type="number" value="20"')&&str_contains($invalidRecovery,'name="notice_minutes" type="number" value="180"'));
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}

$passed=!array_filter($checks,static fn(array $check):bool=>!$check['passed']);
echo json_encode(['passed'=>$passed,'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($passed?0:1);

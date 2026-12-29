<?php
/** Portable render/source contract for the consultation appointment list. */
declare(strict_types=1);

if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);

$root=dirname(__DIR__);
$checks=[];
function aclv_ok(string $label,bool $passed):void{global $checks;$checks[]=['name'=>$label,'passed'=>$passed];if(!$passed)throw new RuntimeException($label);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function table(string $name):string{return 'ci_'.$name;}
function site_url(string $path):string{return '/'.$path;}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params,'','&',PHP_QUERY_RFC3986);}
function admin_help(string $label,string $text):void{echo '<details class="admin-help"><summary aria-label="Help: '.esc($label).'">?</summary><div role="note"><strong>'.esc($label).'</strong><p>'.esc($text).'</p></div></details>';}
function badge(string $label):string{return '<span class="status-badge '.esc($label).'">'.esc(str_replace('_',' ',$label)).'</span>';}
function empty_admin(string $title,string $text,string $link='',string $button=''):void{echo '<div class="admin-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p><a href="'.esc($link).'">'.esc($button).'</a></div>';}
function admin_input(string $name,string $label,mixed $value='',string $type='text',string $extra=''):void{echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$extra.'></label>';}
function admin_select(string $name,string $label,array $options,mixed $selected):void{echo '<label>'.esc($label).'<select name="'.esc($name).'">';foreach($options as $value=>$text)echo '<option value="'.esc($value).'" '.((string)$selected===(string)$value?'selected':'').'>'.esc($text).'</option>';echo '</select></label>';}

$aclvRows=[];$aclvSettings=[];$aclvSql='';$aclvParams=[];
function all(string $sql,array $params=[]):array{global $aclvRows,$aclvSql,$aclvParams;$aclvSql=$sql;$aclvParams=$params;return $aclvRows;}
function appointments_settings():array{global $aclvSettings;return $aclvSettings;}
function appointments_label(int $start,int $end,string $zone):string{return 'Jan 10, 2030 09:00–09:30 '.$zone;}
/** @param array<string,mixed> $variables */
function aclv_render(string $path,array $variables=[]):string{extract($variables,EXTR_SKIP);ob_start();include $path;return (string)ob_get_clean();}

try{
    $source=file_get_contents($root.'/site/admin/views/appointments.php');
    if($source===false)throw new RuntimeException('Consultation list source unavailable.');
    $future=time()+86400;
    $aclvRows=[
        ['id'=>1,'lead_id'=>7,'name'=>'Pending <Prospect>','email'=>'pending@example.invalid','reference'=>'CONS-0007','starts_at'=>$future,'ends_at'=>$future+1800,'timezone'=>'America/Chicago','status'=>'requested'],
        ['id'=>2,'lead_id'=>8,'name'=>'Pending <Prospect>','email'=>'confirmed@example.invalid','reference'=>'CONS-<0008>&','starts_at'=>$future+3600,'ends_at'=>$future+5400,'timezone'=>'UTC','status'=>'confirmed'],
    ];
    $aclvSettings=['enabled'=>1];
    $_GET=['status'=>'requested','q'=>'  Prospect  ','page'=>'1'];
    $html=aclv_render($root.'/site/admin/views/appointments.php');

    aclv_ok('List keeps its boot guard',str_contains($source,"if (!defined('CWP_BOOT'))"));
    aclv_ok('List renders actual on-page counts and configured state',str_contains($html,'2 appointments on this page · 1 pending · 1 confirmed')&&str_contains($html,'status-badge enabled'));
    aclv_ok('List escapes prospect identity in text and accessible labels',str_contains($html,'Pending &lt;Prospect&gt;')&&!str_contains($html,'Pending <Prospect>'));
    aclv_ok('Duplicate HTML-sensitive prospect names retain distinguishable escaped inquiry-reference labels',substr_count($html,'<strong>Pending &lt;Prospect&gt;</strong>')===2&&str_contains($html,'aria-label="Open consultation for Pending &lt;Prospect&gt;, inquiry CONS-0007"')&&str_contains($html,'aria-label="Open consultation for Pending &lt;Prospect&gt;, inquiry CONS-&lt;0008&gt;&amp;"')&&!str_contains($html,'CONS-<0008>&'));
    aclv_ok('List uses a keyboard-accessible responsive table',str_contains($html,'class="admin-card table-wrap" role="region" aria-label="Consultation appointments" tabindex="0"')&&str_contains($html,'<caption class="sr-only">')&&substr_count($html,'scope="col"')===5);
    aclv_ok('List retains every supported status filter',array_reduce(['active','all','requested','confirmed','declined','cancelled'],static fn(bool $ok,string $value):bool=>$ok&&str_contains($html,'value="'.$value.'"'),true));
    aclv_ok('List search is trimmed, complete-character bounded and escaped',str_contains($source,"substr(\$search,0,80)")&&str_contains($source,"while(\$search!==''&&preg_match('//u',\$search)!==1)")&&str_contains($html,'name="q" type="search" value="Prospect"')&&str_contains($html,'maxlength="80"'));
    aclv_ok('List query selects only rendered appointment and prospect fields',str_contains($aclvSql,'SELECT a.lead_id,a.status,a.starts_at,a.ends_at,a.timezone,l.name,l.email,l.reference FROM ')&&!str_contains($aclvSql,'a.*'));
    aclv_ok('List query uses bound status and explicit literal-search semantics',str_contains($aclvSql,'a.status=?')&&substr_count($aclvSql,"LIKE ? ESCAPE '='")===3&&$aclvParams===['requested','%Prospect%','%Prospect%','%Prospect%']);
    aclv_ok('Filter targets the established administration route',str_contains($html,'method="get" action="/admin/index.php"')&&str_contains($html,'name="view" value="consultations"'));
    aclv_ok('List states the no-message boundary and separate staff decision',str_contains($html,'without implying that a customer message or calendar invitation was sent')&&str_contains($html,'Contact the prospect separately about every decision'));
    aclv_ok('Pagination is bounded and truthful on page one',str_contains($html,'Page 1')&&!str_contains($html,'← Previous')&&!str_contains($html,'Next →')&&str_contains($source,'LIMIT 26 OFFSET'));

    $aclvRows=[];
    for($index=1;$index<=26;$index++)$aclvRows[]=['id'=>$index,'lead_id'=>$index,'name'=>'Needle '.$index,'email'=>'needle'.$index.'@example.invalid','reference'=>'CONS-'.str_pad((string)$index,4,'0',STR_PAD_LEFT),'starts_at'=>$future+$index*3600,'ends_at'=>$future+$index*3600+1800,'timezone'=>'UTC','status'=>'confirmed'];
    $_GET=['status'=>'all','q'=>'Needle','page'=>'1'];
    $paged=aclv_render($root.'/site/admin/views/appointments.php');
    aclv_ok('List renders twenty-five rows and preserves filters in next-page navigation',substr_count($paged,'class="row-link"')===25&&str_contains($paged,'view=consultations&amp;page=2&amp;status=all&amp;q=Needle')&&str_contains($paged,'Next →'));

    $aclvRows=[];$_GET=['status'=>'all','q'=>'50%_=','page'=>'1'];
    aclv_render($root.'/site/admin/views/appointments.php');
    aclv_ok('Percent underscore and escape characters remain literal bound search text',$aclvParams===['%50=%=_==%','%50=%=_==%','%50=%=_==%']&&substr_count($aclvSql,"LIKE ? ESCAPE '='")===3);

    $complete=str_repeat('é',39);$aclvRows=[];$_GET=['status'=>'all','q'=>$complete.'€tail','page'=>'1'];
    $multibyte=aclv_render($root.'/site/admin/views/appointments.php');
    aclv_ok('Multibyte search is cut only at a complete UTF-8 boundary',preg_match('//u',$multibyte)===1&&str_contains($multibyte,'name="q" type="search" value="'.$complete.'"')&&$aclvParams===['%'.$complete.'%','%'.$complete.'%','%'.$complete.'%']);

    $aclvRows=[];$aclvSettings=['enabled'=>0];$_GET=['status'=>'bogus','q'=>'<missing>','page'=>'100001'];
    $empty=aclv_render($root.'/site/admin/views/appointments.php');
    aclv_ok('Invalid status and high page inputs are safely bounded',str_contains($empty,'value="active" selected')&&str_contains($empty,'Page 100000'));
    aclv_ok('Filtered empty state is truthful and escapes the query',str_contains($empty,'No appointments match these filters.')&&str_contains($empty,'value="&lt;missing&gt;"')&&str_contains($empty,'view=leads')&&!str_contains($empty,'<tbody>'));
    aclv_ok('Disabled public requests remain truthful',str_contains($empty,'status-badge disabled')&&str_contains($empty,'Public slot requests are disabled; visitors can still send time preferences.'));
    aclv_ok('List remains a read-only projection',!preg_match('/\b(?:query|redirect|send_message|curl_exec|stream_socket_client|provider_[a-z_]+)\s*\(/',$source)&&substr_count($source,'all(')===1);
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}

$passed=!array_filter($checks,static fn(array $check):bool=>!$check['passed']);
echo json_encode(['passed'=>$passed,'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($passed?0:1);

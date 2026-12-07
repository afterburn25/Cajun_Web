<?php
/** Portable rendering contract for the sales-content section index. */
declare(strict_types=1);

if(PHP_SAPI!=='cli')exit(2);

/** @return array<string,string> */
function acsl_fixture_settings():array{return [
    'growth_intro'=>'Stored <public> café introduction',
    'growth_faq'=>'[["Stored question?","Stored answer."]]',
    'growth_packages'=>'[["Stored package","Stored summary","Stored inclusion"]]',
];}

function acsl_worker(string $root):never {
    define('CWP_BOOT',true);
    $GLOBALS['acsl_settings']=acsl_fixture_settings();
    function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    function setting(string $name,string $fallback=''):string{return is_string($GLOBALS['acsl_settings'][$name]??null)?$GLOBALS['acsl_settings'][$name]:$fallback;}
    function growth_faq():array{return [['Question one?','Answer one.'],['Question two?','Answer two.']];}
    function growth_packages():array{return [['Package one','Summary','Inclusions']];}
    function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
    function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="fixture"><input type="hidden" name="action" value="'.esc($action).'">';}
    function studio_hidden(string $name,mixed $value):void{echo '<input type="hidden" name="'.esc($name).'" value="'.esc($value).'">';}
    function admin_textarea(string $name,string $label,mixed $value='',int $rows=5,int $maxlength=8500):void{echo '<label>'.esc($label).'<textarea name="'.esc($name).'" rows="'.$rows.'" maxlength="'.$maxlength.'">'.esc($value).'</textarea></label>';}
    include $root.'/site/admin/views/studio/content.php';
    exit(0);
}

if(($argv[1]??'')==='render')acsl_worker(dirname(__DIR__));

$checks=[];
function acsl_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];}
/** @return array{html:string,error:string,status:int} */
function acsl_render():array {
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'render'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))return ['html'=>'','error'=>'Unable to start render worker.','status'=>2];
    fclose($pipes[0]);$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    return ['html'=>$html===false?'':$html,'error'=>$error===false?'':$error,'status'=>proc_close($process)];
}

$render=acsl_render();$html=$render['html'];
acsl_ok('Content section index renders cleanly',$render['status']===0&&$render['error']==='');
acsl_ok('Toolbar explains the read-only list boundary',str_contains($html,'Review the three public sales-content sections')&&str_contains($html,'Viewing this page does not publish, restore or send anything.'));
acsl_ok('History navigation retains the existing protected route',str_contains($html,'href="/admin/index.php?view=studio-history"')&&str_contains($html,'Open content history'));
acsl_ok('Section index is a named focusable responsive table',str_contains($html,'class="table-wrap" role="region" aria-labelledby="content-sections-title" tabindex="0"')&&str_contains($html,'<caption class="sr-only">')&&substr_count($html,'scope="col"')===3);
$introCharacters=preg_match_all('/./us',acsl_fixture_settings()['growth_intro'],$introMatch);
acsl_ok('Index contains exactly the three retained content sections',substr_count($html,'>Open editor ↓</a>')===3&&str_contains($html,'Homepage introduction')&&str_contains($html,'Frequently asked questions')&&str_contains($html,'Fallback service packages')&&str_contains($html,'>3 SECTIONS</span>'));
acsl_ok('Introduction count derives from Unicode characters in the loaded editor value',$introCharacters!==false&&str_contains($html,$introCharacters.' characters loaded'));
acsl_ok('Structured counts derive from public-safe resolved rows',str_contains($html,'2 public-safe rows resolved')&&str_contains($html,'1 public-safe rows resolved'));
acsl_ok('Index links have distinct accessible editor names',str_contains($html,'aria-label="Open editor: Homepage introduction"')&&str_contains($html,'aria-label="Open editor: Frequently asked questions"')&&str_contains($html,'aria-label="Open editor: Fallback service packages"'));
acsl_ok('Index anchors target stable labelled focus destinations',str_contains($html,'href="#content-growth-intro"')&&str_contains($html,'id="content-growth-intro" aria-labelledby="content-growth-intro-title" tabindex="-1" data-admin-deep-link-target')&&str_contains($html,'id="content-growth-faq"')&&str_contains($html,'id="content-growth-packages"')&&substr_count($html,'data-admin-deep-link-target')===3);
acsl_ok('Existing editors remain three independent POST forms',substr_count($html,'<form method="post">')===3&&substr_count($html,'name="action" value="studio_content"')===3&&substr_count($html,'name="csrf" value="fixture"')===3);
foreach(['growth_intro','growth_faq','growth_packages'] as $name){
    acsl_ok('Setting identity remains exact: '.$name,substr_count($html,'name="setting_name" value="'.$name.'"')===1);
    acsl_ok('Concurrency hash remains bound to stored setting: '.$name,str_contains($html,'name="expected" value="'.hash('sha256',acsl_fixture_settings()[$name]).'"'));
}
acsl_ok('Every editor retains the existing value bound and save label',substr_count($html,'name="value" rows="10" maxlength="24000"')===3&&substr_count($html,'>Save this section</button>')===3);
acsl_ok('Stored editor content remains Unicode-safe and escaped',str_contains($html,'Stored &lt;public&gt; café introduction')&&!str_contains($html,'Stored <public> café introduction')&&str_contains($html,'Stored question?')&&str_contains($html,'Stored package'));

$root=dirname(__DIR__);$source=file_get_contents($root.'/site/admin/views/studio/content.php');
acsl_ok('Owned content view is readable',$source!==false);
if($source!==false){
    acsl_ok('View keeps the three controller-approved setting names',str_contains($source,"'growth_intro'")&&str_contains($source,"'growth_faq'")&&str_contains($source,"'growth_packages'"));
    acsl_ok('View retains exact action, expected hash and 24000-byte editor boundary',str_contains($source,"admin_action('studio_content')")&&str_contains($source,"studio_hidden('expected',hash('sha256',setting(\$name)))")&&str_contains($source,"admin_textarea('value',\$label,setting(\$name,\$fallback),10,24000)"));
    acsl_ok('View derives summary count and binds distinct links to existing deep-link focus targets',str_contains($source,'$contentSectionCount=count($contentOverview);')&&str_contains($source,"esc('Open editor: '.\$overview['title'])")&&str_contains($source,'tabindex="-1" data-admin-deep-link-target'));
    acsl_ok('View adds no persistence, upload, message or network operation',preg_match('/\b(?:query|save_setting|studio_revision_save|upload_image|move_uploaded_file|send_message|mail\s*\(|curl_)\s*\(/i',$source)===0);
}

$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." content section list checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." content section list checks; actual loaded counts, editor identity, concurrency and read-only boundaries verified.\n";

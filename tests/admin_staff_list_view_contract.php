<?php
/** Portable rendering contract for the administrator team-list presentation. */
declare(strict_types=1);

if(PHP_SAPI!=='cli')exit(2);

function asl_render_worker(string $scenario,string $root):never {
    define('CWP_BOOT',true);
    $_SESSION=[];
    $GLOBALS['asl_rows']=$scenario==='empty'?[]:[
        ['id'=>7,'name'=>'Owner <Primary>','email'=>'owner+primary@example.invalid','password_hash'=>'PRIVATE_OWNER_HASH','role'=>'owner','enabled'=>1,'permissions'=>'[]'],
        ['id'=>8,'name'=>'Alex <Team>','email'=>'alex@example.invalid','password_hash'=>'PRIVATE_ADMIN_HASH','role'=>'administrator','enabled'=>1,'permissions'=>'["clients.manage"]'],
        ['id'=>9,'name'=>'Alex <Team>','email'=>'pending@example.invalid','password_hash'=>'','role'=>'administrator','enabled'=>1,'permissions'=>'[]'],
        ['id'=>10,'name'=>'Former Owner','email'=>'former@example.invalid','password_hash'=>'PRIVATE_DISABLED_HASH','role'=>'owner','enabled'=>0,'permissions'=>'[]'],
    ];
    function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    function table(string $name):string{return 'cwp_'.$name;}
    function all(string $sql,array $params=[]):array{return $GLOBALS['asl_rows'];}
    function staff_ready():bool{return true;}
    function staff_permissions():array{return ['clients.manage'=>'Manage clients','support.tickets'=>'Manage support tickets'];}
    function admin_head(string $title,string $view,array $user):void{echo '<main data-title="'.esc($title).'" data-view="'.esc($view).'">';}
    function admin_foot():void{echo '</main>';}
    function admin_action(string $action):void{echo '<input type="hidden" name="action" value="'.esc($action).'">';}
    function studio_hidden(string $name,mixed $value):void{echo '<input type="hidden" name="'.esc($name).'" value="'.esc($value).'">';}
    function admin_input(string $name,string $label,mixed $value='',string $type='text',string $attributes=''):void{echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$attributes.'></label>';}
    function admin_select(string $name,string $label,array $options,mixed $selected=''):void{echo '<label>'.esc($label).'<select name="'.esc($name).'">';foreach($options as $value=>$text)echo '<option value="'.esc($value).'"'.((string)$value===(string)$selected?' selected':'').'>'.esc($text).'</option>';echo '</select></label>';}
    function admin_check(string $name,string $label,mixed $checked=false):void{echo '<label><input type="checkbox" name="'.esc($name).'"'.($checked?' checked':'').'>'.esc($label).'</label>';}

    require $root.'/site/admin/controllers/staff.php';
    staff_admin_render(['id'=>7,'name'=>'Owner <Primary>'], $scenario==='error'?'Example render error':'');
    exit(0);
}

if(($argv[1]??'')==='render')asl_render_worker((string)($argv[2]??''),dirname(__DIR__));

$checks=[];
function asl_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];}
/** @return array{html:string,error:string,status:int} */
function asl_render(string $scenario):array {
    $pipes=[];$process=proc_open([PHP_BINARY,__FILE__,'render',$scenario],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($process))return ['html'=>'','error'=>'Unable to start render worker.','status'=>2];
    fclose($pipes[0]);$html=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
    return ['html'=>$html===false?'':$html,'error'=>$error===false?'':$error,'status'=>proc_close($process)];
}

$render=asl_render('team');$html=$render['html'];
asl_ok('Team list renders cleanly',$render['status']===0&&$render['error']==='');
asl_ok('Summary is labelled for assistive technology',str_contains($html,'class="admin-summary-panel" aria-labelledby="staff-summary-title"')&&str_contains($html,'id="staff-summary-title">Team access summary'));
asl_ok('Summary counts are derived from the complete saved team',str_contains($html,'<dt>Administrators</dt><dd>4</dd>')&&str_contains($html,'<dt>Ready to sign in</dt><dd>2</dd>')&&str_contains($html,'<dt>Setup needed</dt><dd>1</dd>')&&str_contains($html,'<dt>Disabled</dt><dd>1</dd>')&&str_contains($html,'<dt>Owners</dt><dd>2</dd>'));
asl_ok('Summary truthfully states its read-only effect',str_contains($html,'Viewing this page does not create links, send email or change access.'));
asl_ok('Semantic team collection and each card have stable accessible labels',str_contains($html,'<section class="workspace-grid" aria-labelledby="staff-team-title">')&&str_contains($html,'aria-labelledby="staff-member-7"')&&str_contains($html,'id="staff-member-7" aria-label="Administrator Owner &lt;Primary&gt;, record #7, your account"')&&str_contains($html,'</section><p class="hint">Access changes invalidate'));
asl_ok('Current account is distinguished in its heading',str_contains($html,'Owner &lt;Primary&gt; · Your account'));
asl_ok('Names and addresses remain escaped',str_contains($html,'Owner &lt;Primary&gt;')&&!str_contains($html,'Owner <Primary>')&&substr_count($html,'Alex &lt;Team&gt;')>=2&&!str_contains($html,'Alex <Team>'));
asl_ok('Cards expose truthful role descriptions',str_contains($html,'Owner — all administration controls')&&str_contains($html,'Administrator — selected access only'));
asl_ok('Cards distinguish ready, setup-needed and disabled status',substr_count($html,'>Ready to sign in</span>')===2&&str_contains($html,'>Password setup needed</span>')&&str_contains($html,'>Disabled</span>'));
asl_ok('Password hashes never render',!str_contains($html,'PRIVATE_OWNER_HASH')&&!str_contains($html,'PRIVATE_ADMIN_HASH')&&!str_contains($html,'PRIVATE_DISABLED_HASH'));
asl_ok('Existing save controls remain for add and every account',substr_count($html,'name="action" value="staff_save"')===5&&str_contains($html,'name="id" value="0"')&&str_contains($html,'Save access and revoke old sessions'));
asl_ok('Setup-link controls remain limited to enabled other accounts',substr_count($html,'name="action" value="staff_invite"')===2&&substr_count($html,'Create / replace setup link')===2);
asl_ok('Duplicate HTML-sensitive administrator names retain distinct edit forms and controls',str_contains($html,'aria-label="Edit administrator Alex &lt;Team&gt;, record #8"')&&str_contains($html,'aria-label="Edit administrator Alex &lt;Team&gt;, record #9"')&&str_contains($html,'aria-label="Save access for administrator Alex &lt;Team&gt;, record #8 and revoke old sessions"')&&str_contains($html,'aria-label="Save access for administrator Alex &lt;Team&gt;, record #9 and revoke old sessions"'));
asl_ok('Duplicate administrator setup-link controls retain distinct escaped record identities',substr_count($html,'aria-label="Create or replace setup link for administrator Alex &lt;Team&gt;, record #8"')===2&&substr_count($html,'aria-label="Create or replace setup link for administrator Alex &lt;Team&gt;, record #9"')===2&&!str_contains($html,'aria-label="Create or replace setup link for administrator Alex <Team>'));
asl_ok('No setup link is created merely by viewing the list',!str_contains($html,'data-staff-invite'));

$empty=asl_render('empty');$emptyHtml=$empty['html'];
asl_ok('Empty saved-team fixture renders cleanly',$empty['status']===0&&$empty['error']==='');
asl_ok('Empty summary stays truthful',str_contains($emptyHtml,'<dt>Administrators</dt><dd>0</dd>')&&str_contains($emptyHtml,'id="staff-team-title">Your team · 0</h2>')&&!str_contains($emptyHtml,'aria-labelledby="staff-member-'));
asl_ok('Add-administrator workflow remains available with an empty fixture',substr_count($emptyHtml,'name="action" value="staff_save"')===1&&str_contains($emptyHtml,'Create administrator'));

$source=file_get_contents(dirname(__DIR__).'/site/admin/controllers/staff.php');
asl_ok('Owned staff controller is readable',$source!==false);
if($source!==false){
    $renderSource=explode('function staff_admin_render', $source,2)[1]??'';
    $renderSource=explode('function staff_setup_render', $renderSource,2)[0];
    asl_ok('Read-only renderer contains no data mutation or message dispatch',preg_match('/\b(?:INSERT\s+INTO|UPDATE\s+[a-z_]|DELETE\s+FROM|REPLACE\s+INTO)\b|\b(?:mail|notification)_.*(?:send|dispatch)\s*\(/i',$renderSource)===0);
    asl_ok('Renderer retains the existing deterministic staff query',str_contains($renderSource,"ORDER BY u.id")&&str_contains($renderSource,"JOIN '.table('staff_profiles')"));
    asl_ok('Mutation handler retains owner verification, CSRF and rate limiting',str_contains($source,'check_csrf();$actor=require_admin();')&&str_contains($source,"consume_rate('staff-management-'.\$actor['id'],20,900)")&&str_contains($source,"staff_save(gint(\$_POST,'id',0,2147483647)")&&str_contains($source,"staff_invite(gint(\$_POST,'id',1,2147483647),\$password)"));
}

$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." staff list checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." staff list checks; actual-data summaries, safe controls, escaping and accessibility verified.\n";

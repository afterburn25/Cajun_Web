<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');

$checks=[];$fixtureRows=[];$listCalls=[];
function email_template_list_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function admin_input(string $name,string $label,mixed $value='',string $type='text',string $extra=''):void{echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$extra.'></label>';}
function admin_select(string $name,string $label,array $options,mixed $selected):void{echo '<label>'.esc($label).'<select name="'.esc($name).'">';foreach($options as $value=>$text)echo '<option value="'.esc($value).'"'.((string)$selected===(string)$value?' selected':'').'>'.esc($text).'</option>';echo '</select></label>';}
function badge(string $status):string{return '<span class="status-badge '.esc($status).'">'.esc($status).'</span>';}
function admin_component_empty_state(string $title,string $text,string $href='',string $action=''):void{echo '<section data-empty><h2>'.esc($title).'</h2><p>'.esc($text).'</p>'.($href!==''?'<a href="'.esc($href).'">'.esc($action).'</a>':'').'</section>';}
function mail_templates_list(string $filter='all',string $search='',int $page=1):array{global $fixtureRows,$listCalls;$listCalls[]=[$filter,$search,$page];return $fixtureRows;}
function email_template_list_render(array $rows,array $get=[]):array{global $fixtureRows,$listCalls;$fixtureRows=$rows;$listCalls=[];$view='mail-templates';$_GET=$get;$_POST=[];$_SERVER['REQUEST_METHOD']='GET';ob_start();require CWP_CODE_ROOT.'/admin/views/mail_templates.php';return [(string)ob_get_clean(),$listCalls];}

try{
    $rows=[
        ['id'=>'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa','name'=>'Welcome <client>','subject'=>'Hello & welcome','status'=>'active','visibility'=>'shared','revision'=>3],
        ['id'=>'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb','name'=>'Project update','subject'=>'Your project','status'=>'draft','visibility'=>'personal','revision'=>1],
    ];
    [$html,$calls]=email_template_list_render($rows,['status'=>'active','search'=>'Welcome <client>','p'=>'2']);
    email_template_list_ok('List lookup preserves exact filter search and bounded page',count($calls)===1&&$calls[0]===['active','Welcome <client>',2]);
    email_template_list_ok('Filters preserve escaped search selected status and route identity',str_contains($html,'value="Welcome &lt;client&gt;"')&&str_contains($html,'value="active" selected')&&str_contains($html,'name="view" value="mail-templates"'));
    email_template_list_ok('Search copy truthfully describes the existing name-only boundary',str_contains($html,'Search template names')&&str_contains($html,'Find by template name')&&str_contains($html,'placeholder="Template name"')&&!str_contains($html,'names and subjects')&&!str_contains($html,'Name or subject'));
    email_template_list_ok('Five-column template table is a named keyboard-focusable region',str_contains($html,'role="region"')&&str_contains($html,'aria-labelledby="email-template-list-caption"')&&str_contains($html,'tabindex="0"')&&substr_count($html,'scope="col"')===5);
    email_template_list_ok('Every visible template appears once with escaped saved text',substr_count($html,'data-email-template-row')===2&&str_contains($html,'Welcome &lt;client&gt;')&&!str_contains($html,'Welcome <client>')&&str_contains($html,'Hello &amp; welcome'));
    email_template_list_ok('Status visibility and revision remain saved-data derived',str_contains($html,'status-badge active')&&str_contains($html,'status-badge draft')&&str_contains($html,'Shared with template staff')&&str_contains($html,'Only you')&&str_contains($html,'data-label="Version">3'));
    email_template_list_ok('Visible count and page caption avoid invented global totals',str_contains($html,'2 SHOWN')&&str_contains($html,'Email templates available on page 2')&&!str_contains($html,'TOTAL'));
    email_template_list_ok('Open links retain exact identities and distinct escaped accessible names',str_contains($html,'href="/admin/index.php?view=mail-template&amp;template_id=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa" aria-label="Open template Welcome &lt;client&gt;">Open template</a>')&&str_contains($html,'href="/admin/index.php?view=mail-template&amp;template_id=bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb" aria-label="Open template Project update">Open template</a>')&&substr_count($html,'aria-label="Open template ')===2&&!str_contains($html,'aria-label="Open template Welcome <client>"'));
    email_template_list_ok('Pagination preserves filter search page and exact routes',str_contains($html,'view=mail-templates&amp;status=active&amp;search=Welcome+%3Cclient%3E&amp;p=1')&&!str_contains($html,'>Next</a>'));
    email_template_list_ok('Library explicitly preserves the no-send boundary',str_contains($html,'This library does not send email'));

    $twentyOne=[];
    for($index=1;$index<=21;$index++)$twentyOne[]=['id'=>str_pad(dechex($index),32,'0',STR_PAD_LEFT),'name'=>'Draft '.$index,'subject'=>'Subject '.$index,'status'=>'draft','visibility'=>'personal','revision'=>$index];
    [$paged,$pagedCalls]=email_template_list_render($twentyOne,['status'=>'draft','search'=>'Release notes','p'=>'3']);
    email_template_list_ok('Twenty-one-row page renders only the bounded first twenty',substr_count($paged,'data-email-template-row')===20&&str_contains($paged,'20 SHOWN')&&!str_contains($paged,'Draft 21</strong>'));
    email_template_list_ok('Next and Previous links preserve status search and exact page',count($pagedCalls)===1&&$pagedCalls[0]===['draft','Release notes',3]&&str_contains($paged,'view=mail-templates&amp;status=draft&amp;search=Release+notes&amp;p=2')&&str_contains($paged,'view=mail-templates&amp;status=draft&amp;search=Release+notes&amp;p=4')&&str_contains($paged,'>Previous</a>')&&str_contains($paged,'>Next</a>'));

    [$empty]=email_template_list_render([]);
    email_template_list_ok('Empty view is page-scoped and offers only the established create route',str_contains($empty,'No templates on this page')&&str_contains($empty,'return to a previous page')&&str_contains($empty,'data-empty')&&str_contains($empty,'view=mail-template')&&!str_contains($empty,'<tbody>'));

    $source=(string)file_get_contents(CWP_CODE_ROOT.'/admin/views/mail_templates.php');
    email_template_list_ok('Editor preview lifecycle and history branches remain present',str_contains($source,'$record?\'mail_templates_edit\':\'mail_templates_create\'')&&str_contains($source,'value="mail_templates_preview"')&&str_contains($source,"admin_action('mail_templates_duplicate')")&&str_contains($source,'mail_templates_history('));
    $listSource=substr($source,0,(int)strpos($source,'<?php else:'));
    email_template_list_ok('List branch adds no template save preview send test persistence messaging or network execution',preg_match('/\b(?:mail_templates_create|mail_templates_edit|mail_templates_preview|send|test|query|mail|curl_exec)\s*\(/i',$listSource)===0);
    $modelSource=(string)file_get_contents(CWP_CODE_ROOT.'/app/mail/templates.php');
    if(!preg_match('/function mail_templates_list\(.*?\n\}/s',$modelSource,$modelMatch))throw new RuntimeException('mail_templates_list source unavailable');
    email_template_list_ok('Real model binds search to escaped template name only',str_contains($modelMatch[0],"AND name LIKE ? ESCAPE '!'")&&str_contains($modelMatch[0],"str_replace(['!','%','_'],['!!','!%','!_'],\$search)")&&!str_contains($modelMatch[0],'subject LIKE'));
    email_template_list_ok('Real model preserves status validation and 21-row page sentinel',str_contains($modelMatch[0],"['all','draft','active','archived']")&&str_contains($modelMatch[0],'LIMIT 21 OFFSET')&&str_contains($modelMatch[0],'($page-1)*20'));
}catch(Throwable $e){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected exception: '.$e->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." email-template list checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." email-template list checks; saved-data and no-send boundaries verified.\n";

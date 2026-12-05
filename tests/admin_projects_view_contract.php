<?php
/** Portable presentation contract for the administration portfolio project list. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');
$checks=[];$fixtureProjects=[];
function apv_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function table(string $name):string{return 'ci_'.$name;}
function all(string $sql,array $params=[]):array{global $fixtureProjects;return $fixtureProjects;}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function image_url(array $project):string{return '/media/'.(int)($project['id']??0).'.jpg';}
function badge(string $status):string{return '<span class="status-badge '.esc($status).'">'.esc($status).'</span>';}
function admin_component_help(string $label,string $summary,array $details=[],string $href='',string $link=''):void{echo '<details class="admin-context-help"><summary aria-label="Help: '.esc($label).'">?</summary><div role="note"><strong>'.esc($label).'</strong><p>'.esc($summary).'</p>';foreach($details as $detail)echo '<p>'.esc((string)$detail).'</p>';echo '</div></details>';}
function admin_component_empty_state(string $title,string $text,string $href='',string $action=''):void{echo '<section class="admin-component-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p>';if($href!==''&&$action!=='')echo '<a href="'.esc($href).'">'.esc($action).'</a>';echo '</section>';}
function apv_row(int $id,string $title,string $category,string $summary,string $status,int $concept,int $featured,int $order):array{return ['id'=>$id,'title'=>$title,'category'=>$category,'summary'=>$summary,'status'=>$status,'is_demo'=>$concept,'featured'=>$featured,'sort_order'=>$order,'updated_at'=>'2026-12-'.str_pad((string)min(28,$id),2,'0',STR_PAD_LEFT).' 10:00:00'];}
function apv_render(array $projects,array $query):string{ob_start();admin_projects_render($projects,admin_projects_filters($query));return (string)ob_get_clean();}

try{
    $fixtureProjects=[
        apv_row(1,'Client <Launch>','Commerce & Retail','Store redesign','published',0,1,1),
        apv_row(2,'Concept Study','Editorial','Magazine direction','draft',1,0,2),
        apv_row(3,'Quiet Site','','Accessible business website','published',0,0,3),
    ];
    $_GET=[];ob_start();require CWP_CODE_ROOT.'/admin/views/projects.php';$initial=(string)ob_get_clean();
    apv_ok('Portfolio list uses a shared toolbar, help and real summary panel',str_contains($initial,'class="admin-toolbar"')&&str_contains($initial,'class="admin-summary-panel"')&&str_contains($initial,'aria-label="Help: Portfolio publication"'));
    apv_ok('Summary counts derive from the complete retained project set',str_contains($initial,'>3 TOTAL</span>')&&preg_match('/<dt>Published<\/dt><dd>2<\/dd>/', $initial)===1&&preg_match('/<dt>Draft<\/dt><dd>1<\/dd>/', $initial)===1&&preg_match('/<dt>Featured<\/dt><dd>1<\/dd>/', $initial)===1&&preg_match('/<dt>Concepts<\/dt><dd>1<\/dd>/', $initial)===1);
    apv_ok('Add-project action retains the exact existing route',str_contains($initial,'href="/admin/index.php?view=project">Add project'));
    apv_ok('Filter form retains the projects view and bounded search, status and type controls',str_contains($initial,'class="filter-form" method="get"')&&str_contains($initial,'name="view" value="projects"')&&str_contains($initial,'name="q" maxlength="100"')&&str_contains($initial,'name="status"')&&str_contains($initial,'name="type"'));
    apv_ok('Accessible table retains every project and scoped column heading',str_contains($initial,'<caption class="sr-only">Website portfolio projects</caption>')&&substr_count($initial,'scope="col"')===7&&substr_count($initial,'data-project-id=')===3);
    apv_ok('Project and edit links retain exact numeric identities',substr_count($initial,'view=project&amp;id=1')===2&&substr_count($initial,'view=project&amp;id=2')===2&&substr_count($initial,'view=project&amp;id=3')===2);
    apv_ok('Dynamic title and category content is escaped',str_contains($initial,'Client &lt;Launch&gt;')&&str_contains($initial,'Commerce &amp; Retail')&&!str_contains($initial,'Client <Launch>'));
    apv_ok('Missing category receives a truthful unset state',str_contains($initial,'<span class="hint">Not set</span>'));
    apv_ok('Status, type, featured placement and exact order remain visible',str_contains($initial,'status-badge published')&&str_contains($initial,'status-badge draft')&&str_contains($initial,'Client work · Featured')&&str_contains($initial,'>Concept</td>')&&str_contains($initial,'>3</td>'));
    apv_ok('Retained UTC update timestamps are explicitly qualified without changing display format',str_contains($initial,'<th scope="col">Updated (UTC)</th>')&&str_contains($initial,'datetime="2026-12-01T10:00:00Z"')&&str_contains($initial,'>2026-12-01 10:00:00</time>'));
    apv_ok('List help states filters do not mutate records or public visibility',str_contains($initial,'Status and type filters do not change project records or public visibility.'));

    $search=apv_render($fixtureProjects,['q'=>'Retail']);
    apv_ok('Search matches retained category text and narrows the real result count',str_contains($search,'1 of 3 projects match this view.')&&str_contains($search,'Client &lt;Launch&gt;')&&!str_contains($search,'Concept Study')&&!str_contains($search,'Quiet Site'));
    $summarySearch=apv_render($fixtureProjects,['q'=>'accessible business']);
    apv_ok('Search also matches the retained summary without displaying it as invented copy',str_contains($summarySearch,'Quiet Site')&&!str_contains($summarySearch,'Client &lt;Launch&gt;')&&!str_contains($summarySearch,'Accessible business website</td>'));
    $draft=apv_render($fixtureProjects,['status'=>'draft']);
    apv_ok('Status filter selects only exact draft records',str_contains($draft,'Concept Study')&&!str_contains($draft,'Client &lt;Launch&gt;')&&!str_contains($draft,'Quiet Site'));
    $client=apv_render($fixtureProjects,['type'=>'client']);
    apv_ok('Type filter separates client work from clearly identified concepts',str_contains($client,'Client &lt;Launch&gt;')&&str_contains($client,'Quiet Site')&&!str_contains($client,'Concept Study'));
    $compound=apv_render($fixtureProjects,['q'=>'study','status'=>'draft','type'=>'concept']);
    apv_ok('Combined filters remain conjunctive and preserve submitted selections',str_contains($compound,'Concept Study')&&str_contains($compound,'value="study"')&&str_contains($compound,'value="draft" selected')&&str_contains($compound,'value="concept" selected'));
    $none=apv_render($fixtureProjects,['q'=>'does not exist']);
    apv_ok('No-match state distinguishes filters from an empty portfolio',str_contains($none,'No projects match these filters.')&&str_contains($none,'Clear filters')&&!str_contains($none,'Your portfolio starts here.')&&!str_contains($none,'<table>'));
    $empty=apv_render([],[]);
    apv_ok('True empty portfolio offers the existing creation route without fake rows',str_contains($empty,'Your portfolio starts here.')&&str_contains($empty,'view=project')&&!str_contains($empty,'Project library')&&!str_contains($empty,'<table>'));

    $many=[];for($id=1;$id<=30;$id++)$many[]=apv_row($id,'Project '.$id,'Category','Summary','published',0,0,$id);
    $first=apv_render($many,[]);
    apv_ok('Pagination shows exactly the first twenty-five retained ordered rows',substr_count($first,'data-project-id=')===25&&str_contains($first,'data-project-id="1"')&&str_contains($first,'data-project-id="25"')&&!str_contains($first,'data-project-id="26"'));
    apv_ok('First page exposes only the neutral next-page destination',str_contains($first,'Page 1 of 2')&&str_contains($first,'view=projects&amp;page=2')&&str_contains($first,'Next page')&&!str_contains($first,'Previous page'));
    $second=apv_render($many,['page'=>'2','status'=>'published']);
    apv_ok('Second page retains filters, neutral previous navigation and the remaining five rows',substr_count($second,'data-project-id=')===5&&str_contains($second,'data-project-id="26"')&&str_contains($second,'data-project-id="30"')&&str_contains($second,'view=projects&amp;status=published')&&str_contains($second,'Previous page')&&!str_contains($second,'status=published&amp;page=1'));
    $clamped=apv_render($many,['page'=>'999999']);
    apv_ok('Out-of-range pages clamp to the final real page',str_contains($clamped,'Page 2 of 2')&&substr_count($clamped,'data-project-id=')===5);

    $bad=admin_projects_filters(['q'=>"bad\xff",'status'=>'retired','type'=>'unknown','page'=>'-4']);
    apv_ok('Malformed filters fail closed to the complete first page',$bad===['q'=>'','status'=>'all','type'=>'all','page'=>1]);
    $long=admin_projects_filters(['q'=>str_repeat('é',150)]);
    apv_ok('Valid multibyte search is retained without splitting and capped at one hundred characters',preg_match('//u',$long['q'])===1&&substr_count($long['q'],'é')===100);

    $source=file_get_contents(CWP_CODE_ROOT.'/admin/views/projects.php');if($source===false)throw new RuntimeException('Projects view source unavailable.');
    apv_ok('View retains direct-access protection and the exact ordered source query',str_contains($source,"if (!defined('CWP_BOOT'))")&&str_contains($source,"all('SELECT * FROM '.table('projects').' ORDER BY sort_order,id')"));
    apv_ok('List remains read-only with no mutation, billing, mail or provider operation',!str_contains($source,'admin_action(')&&preg_match('/\b(?:query|save_setting|mail|payment|provider|curl_exec)\s*\(/',$source)===0);
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." administration projects view checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." administration projects view checks; portfolio truth, filters, pagination and read-only boundaries verified.\n";

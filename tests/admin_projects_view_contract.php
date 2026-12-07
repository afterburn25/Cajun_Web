<?php
/** Portable presentation and bounded-query contract for the administration project list. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');
$checks=[];$fixtureProjects=[];$fixtureFilteredCount=null;$fixturePageRows=null;$queryLog=[];
function apv_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function table(string $name):string{return 'ci_'.$name;}
function one(string $sql,array $params=[]):?array{
    global $fixtureProjects,$fixtureFilteredCount,$queryLog;$queryLog[]=['kind'=>'one','sql'=>$sql,'params'=>$params];
    if(str_contains($sql,' AS total,')){
        return [
            'total'=>count($fixtureProjects),
            'published'=>count(array_filter($fixtureProjects,static fn(array $row):bool=>($row['status']??'')==='published')),
            'draft'=>count(array_filter($fixtureProjects,static fn(array $row):bool=>($row['status']??'')==='draft')),
            'featured'=>count(array_filter($fixtureProjects,static fn(array $row):bool=>!empty($row['featured']))),
            'concepts'=>count(array_filter($fixtureProjects,static fn(array $row):bool=>!empty($row['is_demo']))),
        ];
    }
    return ['n'=>$fixtureFilteredCount??count($fixtureProjects)];
}
function all(string $sql,array $params=[]):array{global $fixtureProjects,$fixturePageRows,$queryLog;$queryLog[]=['kind'=>'all','sql'=>$sql,'params'=>$params];return $fixturePageRows??$fixtureProjects;}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function site_url(string $path=''):string{return '/'.$path;}
function asset(string $name):string{return '/assets/'.$name;}
require_once CWP_CODE_ROOT.'/app/media/images.php';
function badge(string $status):string{return '<span class="status-badge '.esc($status).'">'.esc($status).'</span>';}
function admin_component_help(string $label,string $summary,array $details=[],string $href='',string $link=''):void{echo '<details class="admin-context-help"><summary aria-label="Help: '.esc($label).'">?</summary><div role="note"><strong>'.esc($label).'</strong><p>'.esc($summary).'</p>';foreach($details as $detail)echo '<p>'.esc((string)$detail).'</p>';echo '</div></details>';}
function admin_component_empty_state(string $title,string $text,string $href='',string $action=''):void{echo '<section class="admin-component-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p>';if($href!==''&&$action!=='')echo '<a href="'.esc($href).'">'.esc($action).'</a>';echo '</section>';}
function apv_row(int $id,string $title,string $category,string $summary,string $status,int $concept,int $featured,int $order,string $mediaId='',string $cover=''):array{return ['id'=>$id,'title'=>$title,'category'=>$category,'summary'=>$summary,'status'=>$status,'is_demo'=>$concept,'featured'=>$featured,'sort_order'=>$order,'updated_at'=>'2026-12-'.str_pad((string)min(28,$id),2,'0',STR_PAD_LEFT).' 10:00:00','media_id'=>$mediaId,'cover'=>$cover];}
function apv_summary(array $rows):array{return ['total'=>count($rows),'published'=>count(array_filter($rows,static fn(array $row):bool=>$row['status']==='published')),'draft'=>count(array_filter($rows,static fn(array $row):bool=>$row['status']==='draft')),'featured'=>count(array_filter($rows,static fn(array $row):bool=>!empty($row['featured']))),'concepts'=>count(array_filter($rows,static fn(array $row):bool=>!empty($row['is_demo'])))];}
function apv_result(array $rows,int $total,int $page=1,int $pages=1,bool $previous=false,bool $next=false):array{return ['rows'=>$rows,'filtered_total'=>$total,'page'=>$page,'pages'=>$pages,'has_previous'=>$previous,'has_next'=>$next];}
function apv_render(array $summary,array $result,array $filters=[]):string{ob_start();admin_projects_render($summary,$result,admin_projects_filters($filters));return (string)ob_get_clean();}

try{
    $fixtureProjects=[
        apv_row(1,'Client <Launch>','Commerce & Retail','Store redesign','published',0,1,1,'upload/a b','project-construction.webp'),
        apv_row(2,'Concept Study','Editorial','Magazine direction','draft',1,0,2,'','project-wellness.webp'),
        apv_row(3,'Quiet Site','','Accessible business website','published',0,0,3,'','untrusted-cover.svg'),
    ];
    $_GET=[];ob_start();require CWP_CODE_ROOT.'/admin/views/projects.php';$initial=(string)ob_get_clean();
    apv_ok('Portfolio list uses a shared toolbar, help and real summary panel',str_contains($initial,'class="admin-toolbar"')&&str_contains($initial,'class="admin-summary-panel"')&&str_contains($initial,'aria-label="Help: Portfolio publication"'));
    apv_ok('Summary counts derive from the aggregate result',str_contains($initial,'>3 TOTAL</span>')&&preg_match('/<dt>Published<\/dt><dd>2<\/dd>/', $initial)===1&&preg_match('/<dt>Draft<\/dt><dd>1<\/dd>/', $initial)===1&&preg_match('/<dt>Featured<\/dt><dd>1<\/dd>/', $initial)===1&&preg_match('/<dt>Concepts<\/dt><dd>1<\/dd>/', $initial)===1);
    apv_ok('Add-project action retains the exact existing route',str_contains($initial,'href="/admin/index.php?view=project">Add project'));
    apv_ok('Filter form retains the projects view and bounded search status and type controls',str_contains($initial,'class="filter-form" method="get"')&&str_contains($initial,'name="view" value="projects"')&&str_contains($initial,'name="q" maxlength="100"')&&str_contains($initial,'name="status"')&&str_contains($initial,'name="type"'));
    apv_ok('Accessible table retains every returned project and scoped column heading',str_contains($initial,'<caption class="sr-only">Website portfolio projects</caption>')&&substr_count($initial,'scope="col"')===7&&substr_count($initial,'data-project-id=')===3);
    apv_ok('Project and edit links retain exact numeric identities',substr_count($initial,'view=project&amp;id=1')===2&&substr_count($initial,'view=project&amp;id=2')===2&&substr_count($initial,'view=project&amp;id=3')===2);
    apv_ok('Repeated project actions expose escaped stable record identities',str_contains($initial,'aria-label="Open project Client &lt;Launch&gt;, record #1"')&&str_contains($initial,'aria-label="Edit project Client &lt;Launch&gt;, record #1"')&&str_contains($initial,'aria-label="Edit project Concept Study, record #2"')&&str_contains($initial,'aria-label="Edit project Quiet Site, record #3"'));
    apv_ok('Dynamic title and category content is escaped',str_contains($initial,'Client &lt;Launch&gt;')&&str_contains($initial,'Commerce &amp; Retail')&&!str_contains($initial,'Client <Launch>'));
    apv_ok('Uploaded media takes precedence over a retained seed cover',str_contains($initial,'src="/media/index.php?id=upload%2Fa%20b"')&&!str_contains($initial,'src="/assets/project-construction.webp"'));
    apv_ok('Allowed seed cover remains visible without uploaded media',str_contains($initial,'src="/assets/project-wellness.webp"'));
    apv_ok('Unknown or missing cover safely resolves to the established placeholder',str_contains($initial,'src="/assets/project-placeholder.svg"')&&!str_contains($initial,'untrusted-cover.svg'));
    apv_ok('Missing category receives a truthful unset state',str_contains($initial,'<span class="hint">Not set</span>'));
    apv_ok('Status type featured placement and exact order remain visible',str_contains($initial,'status-badge published')&&str_contains($initial,'status-badge draft')&&str_contains($initial,'Client work · Featured')&&str_contains($initial,'>Concept</td>')&&str_contains($initial,'>3</td>'));
    apv_ok('Retained UTC update timestamps are explicitly qualified',str_contains($initial,'<th scope="col">Updated (UTC)</th>')&&str_contains($initial,'datetime="2026-12-01T10:00:00Z"')&&str_contains($initial,'>2026-12-01 10:00:00</time>'));

    $duplicates=[
        apv_row(41,'Shared <Project>','First category','First retained project','draft',0,0,41),
        apv_row(42,'Shared <Project>','Second category','Second retained project','draft',0,0,42),
    ];
    $duplicateHtml=apv_render(apv_summary($duplicates),apv_result($duplicates,2));
    apv_ok('Duplicate HTML-sensitive project titles retain distinct safe open and edit names',str_contains($duplicateHtml,'aria-label="Open project Shared &lt;Project&gt;, record #41"')&&str_contains($duplicateHtml,'aria-label="Open project Shared &lt;Project&gt;, record #42"')&&str_contains($duplicateHtml,'aria-label="Edit project Shared &lt;Project&gt;, record #41"')&&str_contains($duplicateHtml,'aria-label="Edit project Shared &lt;Project&gt;, record #42"')&&!str_contains($duplicateHtml,'aria-label="Edit project Shared <Project>'));

    $sql=array_column($queryLog,'sql');
    apv_ok('Runtime summary uses one aggregate query rather than loading records',str_starts_with($sql[0],'SELECT COUNT(*) AS total,')&&str_contains($sql[0],'SUM(CASE WHEN')&&!str_contains($sql[0],'SELECT *'));
    apv_ok('Runtime filter total uses a count query',str_starts_with($sql[1],'SELECT COUNT(*) AS n FROM ci_projects'));
    apv_ok('Runtime page query selects displayed and image-resolution columns with stable bounded lookahead',str_starts_with($sql[2],'SELECT id,title,category,status,is_demo,featured,sort_order,updated_at,media_id,cover FROM ci_projects')&&str_contains($sql[2],' ORDER BY sort_order,id LIMIT 26 OFFSET 0')&&!str_contains($sql[2],'SELECT *')&&!str_contains($sql[2],'description')&&!str_contains($sql[2],'challenge')&&!str_contains($sql[2],'solution'));

    $compound=admin_projects_filters(['q'=>'100%_match=','status'=>'draft','type'=>'concept','page'=>'2']);
    [$where,$params]=admin_projects_where($compound);
    apv_ok('Compound filters produce exact parameterized status type and literal search predicates',str_contains($where,'status=?')&&str_contains($where,'COALESCE(is_demo,0)=1')&&str_contains($where,"LIKE ? ESCAPE '='")&&$params===['draft','%100=%=_match==%']);
    $clientWhere=admin_projects_where(admin_projects_filters(['type'=>'client']));
    apv_ok('Client filter treats only non-concept records as client work',str_contains($clientWhere[0],'COALESCE(is_demo,0)=0')&&$clientWhere[1]===[]);

    $many=[];for($id=1;$id<=26;$id++)$many[]=apv_row($id,'Project '.$id,'Category','Summary','published',0,0,$id);
    $fixtureFilteredCount=30;$fixturePageRows=$many;$queryLog=[];
    $firstPage=admin_projects_page(admin_projects_filters([]));
    apv_ok('First page consumes only the bounded lookahead and exposes twenty-five rows',count($firstPage['rows'])===25&&$firstPage['has_next']===true&&$firstPage['has_previous']===false&&$firstPage['pages']===2);
    apv_ok('First page query remains a fixed twenty-six-row lookahead',str_contains($queryLog[1]['sql'],'LIMIT 26 OFFSET 0'));
    $firstHtml=apv_render(['total'=>30,'published'=>30,'draft'=>0,'featured'=>0,'concepts'=>0],$firstPage);
    apv_ok('First page renders truthful total pagination and only the next destination',str_contains($firstHtml,'25')&&str_contains($firstHtml,'Page 1 of 2')&&str_contains($firstHtml,'Next page')&&!str_contains($firstHtml,'Previous page')&&!str_contains($firstHtml,'data-project-id="26"'));

    $fixturePageRows=array_slice($many,0,5);$queryLog=[];
    $lastPage=admin_projects_page(admin_projects_filters(['page'=>'999999','status'=>'published']));
    apv_ok('Out-of-range page clamps from the filtered count before querying',$lastPage['page']===2&&$lastPage['has_previous']===true&&$lastPage['has_next']===false&&count($lastPage['rows'])===5&&str_contains($queryLog[1]['sql'],'LIMIT 26 OFFSET 25'));
    apv_ok('Stable filtered page forwards the exact predicate parameter to count and rows',$queryLog[0]['params']===['published']&&$queryLog[1]['params']===['published']);
    $lastHtml=apv_render(['total'=>30,'published'=>30,'draft'=>0,'featured'=>0,'concepts'=>0],$lastPage,['page'=>'2','status'=>'published']);
    apv_ok('Last page retains filters and exposes only neutral previous navigation',str_contains($lastHtml,'Page 2 of 2')&&str_contains($lastHtml,'view=projects&amp;status=published')&&str_contains($lastHtml,'Previous page')&&!str_contains($lastHtml,'Next page'));

    $none=apv_render(apv_summary($fixtureProjects),apv_result([],0),['q'=>'does not exist']);
    apv_ok('No-match state distinguishes filters from an empty portfolio',str_contains($none,'No projects match these filters.')&&str_contains($none,'Clear filters')&&!str_contains($none,'Your portfolio starts here.')&&!str_contains($none,'<table>'));
    $empty=apv_render(['total'=>0,'published'=>0,'draft'=>0,'featured'=>0,'concepts'=>0],apv_result([],0));
    apv_ok('True empty portfolio offers the existing creation route without fake rows',str_contains($empty,'Your portfolio starts here.')&&str_contains($empty,'view=project')&&!str_contains($empty,'Project library')&&!str_contains($empty,'<table>'));

    $bad=admin_projects_filters(['q'=>str_repeat('x',500)."\xff",'status'=>'retired','type'=>'unknown','page'=>'-4']);
    apv_ok('Invalid UTF-8 is rejected before any byte or character cap',$bad===['q'=>'','status'=>'all','type'=>'all','page'=>1]);
    $twoByte=admin_projects_filters(['q'=>str_repeat('é',150)]);
    apv_ok('Two-byte search stays valid and caps at one hundred complete characters',preg_match('//u',$twoByte['q'])===1&&substr_count($twoByte['q'],'é')===100&&strlen($twoByte['q'])===200);
    $threeByte=admin_projects_filters(['q'=>str_repeat('€',150)]);
    apv_ok('Three-byte search stays valid and caps without splitting a euro character',preg_match('//u',$threeByte['q'])===1&&substr_count($threeByte['q'],'€')===100&&strlen($threeByte['q'])===300);

    $source=file_get_contents(CWP_CODE_ROOT.'/admin/views/projects.php');if($source===false)throw new RuntimeException('Projects view source unavailable.');
    apv_ok('View retains direct-access protection and stable bounded page ordering',str_contains($source,"if (!defined('CWP_BOOT'))")&&str_contains($source,"' ORDER BY sort_order,id LIMIT '.(\$perPage+1).' OFFSET '.\$offset"));
    apv_ok('View has no unbounded project record query',!str_contains($source,"all('SELECT * FROM '.table('projects')")&&!str_contains($source,'SELECT * FROM '));
    apv_ok('List remains read-only with no mutation billing mail or provider operation',!str_contains($source,'admin_action(')&&preg_match('/\b(?:query|save_setting|mail|payment|provider|curl_exec)\s*\(/',$source)===0);
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." administration projects view checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." administration projects view checks; bounded queries, UTF-8 filters, pagination and read-only boundaries verified.\n";

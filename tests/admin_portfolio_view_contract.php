<?php
declare(strict_types=1);

define('CWP_BOOT',true);

$portfolioProjects=[];
$portfolioMedia=[];
$portfolioSettings=[];
$checks=0;

function portfolio_ok(bool $condition,string $message):void{
    global $checks;
    if(!$condition)throw new RuntimeException($message);
    $checks++;
}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function table(string $name):string{return 'cwp_'.$name;}
function all(string $sql,array $params=[]):array{
    global $portfolioProjects,$portfolioMedia;
    if(str_contains($sql,'cwp_media')){
        $rows=str_contains($sql,'WHERE id IN')?array_values(array_filter($portfolioMedia,static fn(array $row):bool=>in_array((string)$row['id'],$params,true))):$portfolioMedia;
        $idDirection=str_contains($sql,'created_at DESC,id DESC')?'desc':(str_contains($sql,'created_at DESC,id ASC')?'asc':'none');
        usort($rows,static function(array $left,array $right)use($idDirection):int{
            $byTime=strcmp((string)($right['created_at']??''),(string)($left['created_at']??''));
            if($byTime!==0)return $byTime;
            return match($idDirection){'desc'=>strcmp((string)$right['id'],(string)$left['id']),'asc'=>strcmp((string)$left['id'],(string)$right['id']),default=>0};
        });
        return str_contains($sql,'WHERE id IN')?$rows:array_slice($rows,0,101);
    }
    if(str_contains($sql,'cwp_projects'))return array_slice($portfolioProjects,0,101);
    throw new RuntimeException('Unexpected portfolio view query: '.$sql);
}
function one(string $sql,array $params=[]):?array{
    global $portfolioProjects,$portfolioMedia;
    if(str_contains($sql,'cwp_projects'))return ['n'=>count($portfolioProjects)];
    if(str_contains($sql,'cwp_media'))return ['n'=>count($portfolioMedia)];
    throw new RuntimeException('Unexpected portfolio count query: '.$sql);
}
function gjson(string $name):array{
    global $portfolioSettings;
    return $portfolioSettings[$name]??[];
}
function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="fixture"><input type="hidden" name="action" value="'.esc($action).'">';}
function studio_hidden(string $name,mixed $value):void{echo '<input type="hidden" name="'.esc($name).'" value="'.esc($value).'">';}
function admin_select(string $name,string $label,array $options,mixed $selected):void{
    echo '<label>'.esc($label).'<select name="'.esc($name).'">';
    foreach($options as $value=>$text)echo '<option value="'.esc($value).'"'.((string)$selected===(string)$value?' selected':'').'>'.esc($text).'</option>';
    echo '</select></label>';
}
function admin_input(string $name,string $label,mixed $value='',string $type='text',string $extra=''):void{
    echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$extra.'></label>';
}
function admin_url(string $view,array $query=[]):string{return '/admin?view='.rawurlencode($view);}
function admin_component_empty_state(string $title,string $text,string $href='',string $action=''):void{
    echo '<div class="admin-component-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p>';
    if($href!=='')echo '<a href="'.esc($href).'">'.esc($action).'</a>';
    echo '</div>';
}
function portfolio_render(array $projects,array $media,array $settings):string{
    global $portfolioProjects,$portfolioMedia,$portfolioSettings;
    $portfolioProjects=$projects;$portfolioMedia=$media;$portfolioSettings=$settings;
    ob_start();
    try{include dirname(__DIR__).'/site/admin/views/studio/portfolio.php';return (string)ob_get_clean();}
    catch(Throwable $error){ob_end_clean();throw $error;}
}

$source=file_get_contents(dirname(__DIR__).'/site/admin/views/studio/portfolio.php');
portfolio_ok(is_string($source)&&str_contains($source,"declare(strict_types=1)"),'Portfolio view retains strict types.');
portfolio_ok(str_contains($source,"admin_action('studio_media')")&&str_contains($source,"admin_action('studio_portfolio')"),'Upload and assignment forms retain their protected actions.');
portfolio_ok(str_contains($source,"accept=\".png,.jpg,.jpeg,.webp\"")&&str_contains($source,'enctype="multipart/form-data"'),'Upload form retains the bounded public image formats and multipart transport.');
portfolio_ok(str_contains($source,"studio_hidden('id',\$projectId)")&&str_contains($source,"gjson('growth_portfolio_"),'Assignments remain bound to the existing project setting and project identifier.');
portfolio_ok(str_contains($source,"['desktop','mobile','before']")&&str_contains($source,"admin_select('desktop'")&&str_contains($source,"admin_select('mobile'")&&str_contains($source,"admin_select('before'"),'All three existing capture roles remain available.');
portfolio_ok(str_contains($source,"admin_input('walkthrough'")&&str_contains($source,"'url','maxlength=\"500\"")&&str_contains($source,"admin_input('caption'"),'Walkthrough and caption fields retain their bounded controller-compatible inputs.');
portfolio_ok(str_contains($source,'admin-context-panel')&&str_contains($source,'admin-card')&&str_contains($source,'metric-grid'),'The page uses the shared administration design vocabulary.');
portfolio_ok(str_contains($source,'aria-describedby="portfolio-upload-help"')&&str_contains($source,'aria-labelledby="portfolio-guidance-title"'),'Upload help and assignment guidance have programmatic relationships.');
portfolio_ok(substr_count($source,'LIMIT 101')===2&&substr_count($source,'array_slice(')===2&&str_contains($source,'count($projectRows)>100')&&str_contains($source,'count($latestMediaRows)>100'),'Project and recent-media reads use one sentinel row and cap their ordinary rendered sets at 100.');
portfolio_ok(str_contains($source,"WHERE id IN (")&&str_contains($source,'$missingAssignedIds'),'The bounded media selector also retrieves older captures already assigned to visible projects instead of silently clearing them.');
portfolio_ok(substr_count($source,"ORDER BY created_at DESC,id DESC")===2
    &&str_contains($source,"SELECT id,original_name FROM '.table('media').' ORDER BY created_at DESC,id DESC LIMIT 101")
    &&str_contains($source,"WHERE id IN ('.\$placeholders.') ORDER BY created_at DESC,id DESC"),'Recent and recovered assigned media use the same stable newest-first timestamp and identifier order.');
portfolio_ok(str_contains($source,"SELECT COUNT(*) AS n FROM '.table('projects')")&&str_contains($source,"SELECT COUNT(*) AS n FROM '.table('media')"),'Displayed global totals come from retained database records rather than placeholders.');

$mediaId='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
$output=portfolio_render(
    [
        ['id'=>12,'title'=>'River & Oak <script>unsafe</script>'],
        ['id'=>8,'title'=>'River & Oak <script>unsafe</script>'],
    ],
    [
        ['id'=>$mediaId,'original_name'=>'desktop <unsafe>.png'],
        ['id'=>'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb','original_name'=>'mobile.jpg'],
    ],
    [
        'growth_portfolio_12'=>['desktop'=>$mediaId,'mobile'=>'','before'=>'','walkthrough'=>'https://example.test/tour?x=1&y=2','caption'=>'Launch <day>'],
        'growth_portfolio_8'=>[],
    ]
);
portfolio_ok(substr_count($output,'name="action" value="studio_media"')===1&&substr_count($output,'name="action" value="studio_portfolio"')===2,'The rendered page includes one upload action and one protected assignment action per project.');
portfolio_ok(substr_count($output,'name="csrf"')===3,'Every rendered write form includes the CSRF helper output.');
portfolio_ok(substr_count($output,'name="desktop"')===2&&substr_count($output,'name="mobile"')===2&&substr_count($output,'name="before"')===2,'Every project renders all existing capture selectors.');
portfolio_ok(str_contains($output,'River &amp; Oak &lt;script&gt;unsafe&lt;/script&gt;')&&!str_contains($output,'<script>unsafe</script>'),'Project names are escaped in headings and accessible form labels.');
portfolio_ok(str_contains($output,'desktop &lt;unsafe&gt;.png')&&str_contains($output,'value="'.$mediaId.'" selected'),'Media labels are escaped and saved assignments remain selected.');
portfolio_ok(str_contains($output,'value="https://example.test/tour?x=1&amp;y=2"')&&str_contains($output,'value="Launch &lt;day&gt;"'),'Saved walkthrough and caption values render safely.');
portfolio_ok(str_contains($output,'<strong>2</strong><p>Saved portfolio projects</p>')&&str_contains($output,'<strong>2</strong><p>Stored uploaded images</p>')&&str_contains($output,'<strong>1</strong><p>Configured projects shown</p>'),'Summary totals truthfully report actual project, shared media, and visible configuration fixtures.');
portfolio_ok(str_contains($output,'1 OF 3 CAPTURES')&&str_contains($output,'0 OF 3 CAPTURES'),'Each project reports its real assigned-capture count.');
portfolio_ok(str_contains($output,'aria-label="Edit preview assignments for River &amp; Oak &lt;script&gt;unsafe&lt;/script&gt;, project #12"')
    &&str_contains($output,'aria-label="Edit preview assignments for River &amp; Oak &lt;script&gt;unsafe&lt;/script&gt;, project #8"')
    &&str_contains($output,'aria-label="Save preview assignments for River &amp; Oak &lt;script&gt;unsafe&lt;/script&gt;, project #12"')
    &&str_contains($output,'aria-label="Save preview assignments for River &amp; Oak &lt;script&gt;unsafe&lt;/script&gt;, project #8"'),'Duplicate HTML-sensitive project titles retain distinct escaped action names through stable project IDs.');
portfolio_ok(str_contains($output,'does not publish a draft project or send a customer message'),'The save boundary is explained without claiming publication or messaging.');
portfolio_ok(str_contains($output,'type="file"')&&str_contains($output,'required')&&str_contains($output,'id="portfolio-upload-help"'),'The upload remains required and its constraints are visibly explained.');

$empty=portfolio_render([],[],[]);
portfolio_ok(str_contains($empty,'No portfolio projects yet')&&str_contains($empty,'href="/admin?view=project"'),'The empty state directs the administrator to the real project creation route.');
portfolio_ok(!str_contains($empty,'name="action" value="studio_portfolio"')&&str_contains($empty,'name="action" value="studio_media"'),'An empty portfolio keeps capture upload available without rendering unbound assignment forms.');

$noMedia=portfolio_render([['id'=>1,'title'=>'Unassigned project']],[],[]);
portfolio_ok(str_contains($noMedia,'role="status">No portfolio captures are stored yet.')&&substr_count($noMedia,'>Not set</option>')===3,'A project without stored media receives an honest status and only the safe unassigned capture choice.');

$tiedTimestamp='2026-12-06 20:00:00';
$tied=portfolio_render(
    [['id'=>15,'title'=>'Equal-time project']],
    [
        ['id'=>'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa','original_name'=>'Equal A.png','created_at'=>$tiedTimestamp],
        ['id'=>'cccccccccccccccccccccccccccccccc','original_name'=>'Equal C.png','created_at'=>$tiedTimestamp],
        ['id'=>'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb','original_name'=>'Equal B.png','created_at'=>$tiedTimestamp],
    ],
    []
);
$tiedC=strpos($tied,'Equal C.png');$tiedB=strpos($tied,'Equal B.png');$tiedA=strpos($tied,'Equal A.png');
portfolio_ok($tiedC!==false&&$tiedB!==false&&$tiedA!==false&&$tiedC<$tiedB&&$tiedB<$tiedA,'Equal-timestamp recent media is rendered in deterministic descending identifier order.');

$manyProjects=[];$manyMedia=[];$manySettings=[];
for($index=102;$index>=1;$index--){
    $manyProjects[]=['id'=>$index,'title'=>'Bounded project '.$index];
    $mediaKey=str_pad(dechex($index),32,'0',STR_PAD_LEFT);
    $manyMedia[]=['id'=>$mediaKey,'original_name'=>'Bounded media '.$index.'.png','created_at'=>$tiedTimestamp];
}
$olderAssignedId=str_pad(dechex(1),32,'0',STR_PAD_LEFT);
$secondOlderAssignedId=str_pad(dechex(2),32,'0',STR_PAD_LEFT);
$manySettings['growth_portfolio_102']=['desktop'=>$olderAssignedId,'mobile'=>$secondOlderAssignedId];
$bounded=portfolio_render($manyProjects,$manyMedia,$manySettings);
$assignedTwo=strpos($bounded,'Bounded media 2.png');$assignedOne=strpos($bounded,'Bounded media 1.png');
portfolio_ok(substr_count($bounded,'name="action" value="studio_portfolio"')===100
    &&!str_contains($bounded,'id="portfolio-project-2"')
    &&str_contains($bounded,'Showing the latest 100 of 102 saved projects.')
    &&str_contains($bounded,'Selectors show the newest 100 of 102 stored images')
    &&str_contains($bounded,'value="'.$olderAssignedId.'" selected')
    &&str_contains($bounded,'value="'.$secondOlderAssignedId.'" selected')
    &&$assignedTwo!==false&&$assignedOne!==false&&$assignedTwo<$assignedOne,'The rendered project set is capped at 100 while older equal-timestamp assigned captures are retained in deterministic descending identifier order.');

echo json_encode(['passed'=>true,'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;

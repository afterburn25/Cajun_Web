<?php
/** Portable render/source contract for the append-only Studio content-history view. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');

$checks=[];$historyRows=[];$historyQuery='';$currentSettings=[
    'growth_intro'=>'Current <homepage> text',
    'growth_faq'=>'Current FAQ text',
];
function ash_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function table(string $name):string{return 'fixture_'.$name;}
function all(string $sql,array $params=[]):array{global $historyRows,$historyQuery;$historyQuery=$sql;return $historyRows;}
function setting(string $name,string $fallback=''):string{global $currentSettings;return is_string($currentSettings[$name]??null)?$currentSettings[$name]:$fallback;}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="fixture-csrf"><input type="hidden" name="action" value="'.esc($action).'">';}
function studio_hidden(string $name,mixed $value):void{echo '<input type="hidden" name="'.esc($name).'" value="'.esc($value).'">';}
function admin_check(string $name,string $label,mixed $checked,string $value='1'):void{echo '<label class="check"><input type="checkbox" name="'.esc($name).'" value="'.esc($value).'"'.($checked?' checked':'').'>'.esc($label).'</label>';}
function admin_component_help(string $label,string $summary,array $details=[]):void{echo '<details class="admin-context-help"><summary aria-label="Help: '.esc($label).'">?</summary><div role="note"><strong>'.esc($label).'</strong><p>'.esc($summary).'</p>';foreach($details as $text)echo '<p>'.esc($text).'</p>';echo '</div></details>';}
function admin_component_empty_state(string $title,string $text,string $href='',string $action=''):void{echo '<section class="admin-component-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p><a href="'.esc($href).'">'.esc($action).'</a></section>';}

final class HistoryDiffFixture{
    /** @param list<string> $added @param list<string> $removed */
    public function __construct(public array $added,public array $removed,private bool $same,private int $changed){}
    public function changedLineCount():int{return $this->changed;}
    public function identical():bool{return $this->same;}
}
function studio_revision_diff(array $row):HistoryDiffFixture{
    return (int)$row['id']===9
        ?new HistoryDiffFixture(['After & value'],['Before <tag>'],false,2)
        :new HistoryDiffFixture([],[],true,0);
}
function ash_render(array $rows):string{global $historyRows;$historyRows=$rows;ob_start();require CWP_CODE_ROOT.'/admin/views/studio/history.php';return (string)ob_get_clean();}

try{
    $rows=[
        ['id'=>9,'setting_name'=>'growth_intro','old_value'=>"Before <tag>\nSame",'new_value'=>"After & value\nSame",'author_id'=>771,'created_at'=>'2026-12-04 13:05:06 <saved> & reviewed'],
        ['id'=>8,'setting_name'=>'growth_faq','old_value'=>'Same FAQ','new_value'=>'Same FAQ','author_id'=>772,'created_at'=>'2026-12-03 11:02:03'],
        ['id'=>7,'setting_name'=>'growth_intro','old_value'=>'Earlier homepage','new_value'=>'Earlier homepage','author_id'=>773,'created_at'=>'2026-12-04 13:05:06 <saved> & reviewed'],
    ];
    $html=ash_render($rows);
    ash_ok('View retains the exact bounded newest-first history query',$GLOBALS['historyQuery']==='SELECT * FROM fixture_studio_revisions ORDER BY id DESC LIMIT 100');
    ash_ok('Real loaded-record summary and retained-page bound are explicit',str_contains($html,'3 newest records')&&str_contains($html,'Up to 100 of the newest revisions are shown, newest first.'));
    ash_ok('Human content labels replace technical setting identifiers',str_contains($html,'Homepage introduction')&&str_contains($html,'Frequently asked questions')&&!str_contains($html,'growth_intro')&&!str_contains($html,'growth_faq'));
    ash_ok('Every revision has one uniquely labelled article and restore form',substr_count($html,'<article class="workspace-card" aria-labelledby="content-revision-')===3&&substr_count($html,'<form method="post" aria-label="Restore ')===3);
    ash_ok('Every restore retains CSRF, exact action, revision id and current-value fence',substr_count($html,'name="csrf" value="fixture-csrf"')===3&&substr_count($html,'name="action" value="studio_restore_content"')===3&&str_contains($html,'name="id" value="9"')&&str_contains($html,'name="id" value="8"')&&str_contains($html,'name="id" value="7"')&&str_contains($html,'name="expected" value="'.hash('sha256',$GLOBALS['currentSettings']['growth_intro']).'"')&&str_contains($html,'name="expected" value="'.hash('sha256',$GLOBALS['currentSettings']['growth_faq']).'"'));
    ash_ok('Restore confirmation is explicit and unchecked',substr_count($html,'name="confirm" value="1"')===3&&!str_contains($html,'name="confirm" value="1" checked'));
    ash_ok('Same-setting and same-time restore forms have exact distinct escaped names',str_contains($html,'aria-label="Restore Homepage introduction from 2026-12-04 13:05:06 &lt;saved&gt; &amp; reviewed UTC, revision 9"')&&str_contains($html,'aria-label="Restore Homepage introduction from 2026-12-04 13:05:06 &lt;saved&gt; &amp; reviewed UTC, revision 7"')&&!str_contains($html,'aria-label="Restore Homepage introduction from 2026-12-04 13:05:06 <saved> & reviewed'));
    ash_ok('Restore buttons keep visible copy and have exact distinct revision-specific accessible names',substr_count($html,'>Restore the Before value</button>')===3&&substr_count($html,'aria-label="Restore the Before value for ')===3&&str_contains($html,'aria-label="Restore the Before value for Homepage introduction saved 2026-12-04 13:05:06 &lt;saved&gt; &amp; reviewed UTC, revision 9"')&&str_contains($html,'aria-label="Restore the Before value for Frequently asked questions saved 2026-12-03 11:02:03 UTC, revision 8"')&&str_contains($html,'aria-label="Restore the Before value for Homepage introduction saved 2026-12-04 13:05:06 &lt;saved&gt; &amp; reviewed UTC, revision 7"')&&!str_contains($html,'aria-label="Restore the Before value for Homepage introduction saved 2026-12-04 13:05:06 <saved> & reviewed'));
    ash_ok('Append-only and stale-current protections are accurately explained',str_contains($html,'It never removes the original record.')&&substr_count($html,'This keeps every existing revision.')===3&&substr_count($html,'the restore will be refused.')>=3);
    ash_ok('Changed revision reports occurrence-aware totals and exact direction',str_contains($html,'2 line occurrences added or removed — 1 added, 1 removed; line order may also differ')&&str_contains($html,'aria-label="Lines added and removed from this revision"'));
    ash_ok('Diff and full values are escaped without changing saved text',str_contains($html,'− Before &lt;tag&gt;')&&str_contains($html,'+ After &amp; value')&&str_contains($html,"Before &lt;tag&gt;\nSame")&&str_contains($html,"After &amp; value\nSame")&&!str_contains($html,'Before <tag>'));
    ash_ok('Identical revision stays truthful and distinct from changed content',str_contains($html,'No text change')&&str_contains($html,'A previous restore re-applied identical text.')&&str_contains($html,'Content changed'));
    ash_ok('Saved times are escaped and labelled UTC',str_contains($html,'Saved 2026-12-04 13:05:06 &lt;saved&gt; &amp; reviewed UTC')&&str_contains($html,'from 2026-12-03 11:02:03 UTC')&&!str_contains($html,'<saved> & reviewed'));
    ash_ok('Private author identifiers are not rendered',!str_contains($html,'author_id')&&!str_contains($html,'>Author<')&&!str_contains($html,'>Author ID<'));
    ash_ok('Keyboard and screen-reader help is available',str_contains($html,'class="admin-context-help"')&&str_contains($html,'aria-label="Help: How content history works"')&&str_contains($html,'role="note"'));

    $empty=ash_render([]);
    ash_ok('Empty history renders one useful state with a real next action',str_contains($empty,'No content revisions yet')&&str_contains($empty,'view=studio-content')&&str_contains($empty,'Open sales content')&&!str_contains($empty,'studio_restore_content'));
    ash_ok('Empty state reports zero real rows without a fake revision card',str_contains($empty,'0 newest records')&&!str_contains($empty,'<article class="workspace-card"'));

    $source=file_get_contents(CWP_CODE_ROOT.'/admin/views/studio/history.php');if($source===false)throw new RuntimeException('source unavailable');
    ash_ok('View retains its direct-access boot guard',str_contains($source,"if (!defined('CWP_BOOT'))"));
    ash_ok('View remains presentation-only',preg_match('/\b(?:query|save_setting|studio_revision_save|unlink|mail|curl_exec)\s*\(/',$source)===0&&!str_contains(strtoupper($source),'DELETE FROM'));
    ash_ok('View does not derive history or actions from request input',!str_contains($source,'$_GET')&&!str_contains($source,'$_POST'));
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." history-view checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." history-view checks; read-only history and append-only restore boundaries verified.\n";

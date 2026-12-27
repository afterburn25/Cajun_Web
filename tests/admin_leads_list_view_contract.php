<?php
/** Portable render and source contract for the administration inquiry list. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');
$checks=[];$fixtureRows=[];$captured=[];
function allv_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
require CWP_CODE_ROOT.'/includes/layout/admin_components.php';
function table(string $name):string{return 'ci_'.$name;}
function one(string $sql,array $params=[]):array{global $fixtureRows,$captured;$captured[]=['kind'=>'one','sql'=>$sql,'params'=>$params];return ['n'=>count($fixtureRows)];}
function all(string $sql,array $params=[]):array{global $fixtureRows,$captured;$captured[]=['kind'=>'all','sql'=>$sql,'params'=>$params];return $fixtureRows;}
function admin_url(string $view,array $params=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$params);}
function site_url(string $path):string{return '/'.$path;}
function admin_action(string $action):void{echo '<input type="hidden" name="csrf" value="synthetic-csrf"><input type="hidden" name="action" value="'.esc($action).'">';}
function badge(string $label):string{return '<span class="status-badge '.esc($label).'">'.esc($label).'</span>';}
function format_date(mixed $value):string{return 'Formatted '.(string)$value;}
function allv_render(array $rows,array $query=[]):string{global $fixtureRows,$captured;$fixtureRows=$rows;$captured=[];$_GET=$query;ob_start();require CWP_CODE_ROOT.'/admin/views/leads.php';return (string)ob_get_clean();}

try{
    $rows=[
        ['id'=>32,'name'=>'Prospect <One>','company'=>'Acme & Co','email'=>'one@example.invalid','service'=>'Website review','budget'=>'Agreed','status'=>'qualified','notification_status'=>'accepted','created_at'=>'2026-12-01 10:00:00'],
        ['id'=>31,'name'=>'Prospect <One>','company'=>'','email'=>'two@example.invalid','service'=>'Consultation request','budget'=>'Flexible','status'=>'new','notification_status'=>'failed','created_at'=>'2026-12-01 09:00:00'],
    ];
    $html=allv_render($rows,['status'=>'qualified','q'=>'<Acme>','p'=>'1']);
    allv_ok('Toolbar retains one CSRF-bound export action',substr_count($html,'name="action" value="leads_export"')===1&&substr_count($html,'name="csrf"')===1&&str_contains($html,'Export All Inquiries'));
    allv_ok('Shared accessible inquiry help explains non-mutating filters and notification limits',str_contains($html,'class="admin-context-help"')&&str_contains($html,'Help: Inquiry records')&&str_contains($html,'Filters change only this administration list.')&&str_contains($html,'does not confirm inbox delivery.'));
    allv_ok('Summary retains exact filtered count and page facts',substr_count($html,'2 inquiries · Page 1 of 1')===2&&str_contains($html,'>FILTERED</span>'));
    allv_ok('Search form retains installed selectors, route, bounded recovered value and all seven statuses',str_contains($html,'class="filter-form admin-card"')&&str_contains($html,'action="/admin/index.php"')&&str_contains($html,'name="view" value="leads"')&&preg_match('/<input[^>]+name="q"[^>]+value="&lt;Acme&gt;"[^>]+maxlength="100"/', $html)===1&&substr_count($html,'<option value=')===8&&str_contains($html,'value="qualified" selected'));
    allv_ok('Shared field wrappers retain the desktop two-to-one filter proportion without fixed widths',str_contains($html,'class="inquiry-filter__search" style="flex:2 1 0;min-width:0"')&&str_contains($html,'class="inquiry-filter__status" style="flex:1 1 0;min-width:0"')&&preg_match_all('/class="admin-field(?: |")/',$html)===3&&!str_contains($html,'inquiry-filter__search" style="width:')&&!str_contains($html,'inquiry-filter__status" style="width:'));
    allv_ok('Filter actions align through the same component field rhythm and retain responsive form semantics',str_contains($html,'class="admin-field inquiry-filter__actions"><div class="admin-page-actions"><button class="btn outline small" type="submit">Filter')&&preg_match('/<label for="([^"]+)">Find an inquiry.*?<input id="\1" name="q" type="search"/s',$html)===1&&preg_match('/<label for="([^"]+)">Status.*?<select id="\1" name="status"/s',$html)===1&&!str_contains($html,'<label><div class="admin-field'));
    allv_ok('Filtered result offers the exact clear-list route',str_contains($html,'href="/admin/index.php?view=leads">Clear filters</a>'));
    allv_ok('Accessible table retains a named keyboard-scroll region, six scoped headings and every real row',str_contains($html,'class="admin-card table-wrap" role="region" aria-labelledby="inquiry-table-caption" tabindex="0"')&&str_contains($html,'<caption class="sr-only" id="inquiry-table-caption">')&&substr_count($html,'scope="col"')===6&&substr_count($html,'<tr>')===3);
    allv_ok('Stored prospect, company and fallback email text remain escaped',str_contains($html,'Prospect &lt;One&gt;')&&str_contains($html,'Acme &amp; Co')&&str_contains($html,'two@example.invalid')&&!str_contains($html,'Prospect <One>'));
    allv_ok('Project, budget, status and notification values remain visible',str_contains($html,'Website review')&&str_contains($html,'Agreed')&&str_contains($html,'status-badge qualified')&&str_contains($html,'status-badge accepted')&&str_contains($html,'status-badge failed'));
    allv_ok('Formatted timestamps and numeric record routes remain exact and escaped',str_contains($html,'Formatted 2026-12-01 10:00:00')&&str_contains($html,'view=lead&amp;id=32'));
    allv_ok('Duplicate HTML-sensitive prospect names retain distinguishable escaped action labels',substr_count($html,'<strong>Prospect &lt;One&gt;</strong>')===2&&str_contains($html,'aria-label="Open inquiry from Prospect &lt;One&gt;, record 32"')&&str_contains($html,'aria-label="Open inquiry from Prospect &lt;One&gt;, record 31"')&&!str_contains($html,'aria-label="Open inquiry from Prospect <One>'));
    allv_ok('Filtered SQL and search parameters retain exact status and four-column literal matching semantics',($captured[0]['params']??null)===['qualified','%<Acme>%','%<Acme>%','%<Acme>%','%<Acme>%']&&str_contains((string)($captured[0]['sql']??''),'status=?')&&substr_count((string)($captured[0]['sql']??''),"LIKE ? ESCAPE '='")===4);
    allv_ok('List query retains newest-first thirty-row pagination and excludes inquiry payloads',str_contains((string)($captured[1]['sql']??''),'SELECT id,name,company,email,service,budget,status,notification_status,created_at FROM ci_leads')&&str_contains((string)($captured[1]['sql']??''),'ORDER BY id DESC LIMIT 30 OFFSET 0')&&!str_contains((string)($captured[1]['sql']??''),'SELECT *')&&!str_contains((string)($captured[1]['sql']??''),'message')&&!str_contains((string)($captured[1]['sql']??''),'notes')&&($captured[1]['params']??null)===($captured[0]['params']??null));

    allv_render($rows,['q'=>'%_=']);
    allv_ok('LIKE wildcard and escape characters are searched literally across all four fields',($captured[0]['params']??null)===array_fill(0,4,'%=%=_==%')&&substr_count((string)($captured[0]['sql']??''),"LIKE ? ESCAPE '='")===4);
    allv_render($rows,['q'=>str_repeat('€',101)]);
    allv_ok('Three-byte UTF-8 search is capped at one hundred complete characters',count($captured[0]['params']??[])===4&&substr_count((string)$captured[0]['params'][0],'€')===100&&strlen((string)$captured[0]['params'][0])===302);
    $invalidUtf8="\xF0\x28\x8C\x28";$invalidHtml=allv_render($rows,['q'=>$invalidUtf8]);
    allv_ok('Malformed UTF-8 search fails closed without entering SQL or recovered controls',($captured[0]['params']??null)===[]&&str_contains($invalidHtml,'name="q" type="search" value=""'));

    $many=[];for($id=61;$id>=1;$id--)$many[]=['id'=>$id,'name'=>'Lead '.$id,'company'=>'','email'=>'lead'.$id.'@example.invalid','service'=>'Website review','budget'=>'','status'=>'new','notification_status'=>'disabled','created_at'=>'2026-12-01 00:00:00'];
    $page=allv_render($many,['status'=>'new','q'=>'Needle','p'=>'2']);
    allv_ok('Pagination retains submitted search and status on both routes',str_contains($page,'view=leads&amp;status=new&amp;q=Needle&amp;p=1')&&str_contains($page,'view=leads&amp;status=new&amp;q=Needle&amp;p=3')&&str_contains($page,'61 inquiries · Page 2 of 3'));
    allv_ok('Second-page query uses the exact retained thirty-row offset',str_contains((string)($captured[1]['sql']??''),'ORDER BY id DESC LIMIT 30 OFFSET 30'));

    $filteredEmpty=allv_render([],['q'=>'missing']);
    allv_ok('Filtered empty state gives a safe corrective path',str_contains($filteredEmpty,'No inquiries match these filters.')&&str_contains($filteredEmpty,'Clear filters')&&!str_contains($filteredEmpty,'No inquiries in this view.'));
    $empty=allv_render([],[]);
    allv_ok('True empty state remains distinct and invents no inquiry',str_contains($empty,'No inquiries in this view.')&&str_contains($empty,'New conversations from your website will appear here.')&&!str_contains($empty,'<table>'));

    $one=allv_render([$rows[0]],[]);
    allv_ok('Single-record summaries use the truthful singular label',substr_count($one,'1 inquiry · Page 1 of 1')===2&&!str_contains($one,'1 inquiries'));

    $invalid=allv_render($many,['status'=>'unknown','q'=>str_repeat('x',110),'p'=>'2']);
    allv_ok('Unsupported status is canonicalized before query, controls and rendered state',!str_contains((string)($captured[0]['sql']??''),'status=?')&&strlen((string)($captured[0]['params'][0]??''))===102&&str_contains($invalid,'value="" selected')&&!str_contains($invalid,'value="unknown"')&&str_contains($invalid,'>FILTERED</span>'));
    allv_ok('Malformed status cannot survive into multi-page navigation',str_contains($invalid,'61 inquiries · Page 2 of 3')&&str_contains($invalid,'view=leads&amp;status=&amp;q=')&&str_contains($invalid,'&amp;p=1')&&str_contains($invalid,'&amp;p=3')&&!str_contains($invalid,'status=unknown'));

    $source=file_get_contents(CWP_CODE_ROOT.'/admin/views/leads.php');if($source===false)throw new RuntimeException('Inquiry list source unavailable.');
    allv_ok('View retains direct-access protection and bounded lead list query',str_contains($source,"if (!defined('CWP_BOOT'))")&&str_contains($source,"table('leads')")&&str_contains($source,'SELECT id,name,company,email,service,budget,status,notification_status,created_at FROM ')&&str_contains($source,'ORDER BY id DESC LIMIT 30 OFFSET '));
    allv_ok('View retains only the established export mutation boundary',substr_count($source,"admin_action('leads_export')")===1&&preg_match('/\b(?:query|notify_lead|mail|payment|provider|curl_exec)\s*\(/',$source)===0);
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." administration inquiry-list checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." administration inquiry-list checks; retained filters, export, records and pagination verified.\n";

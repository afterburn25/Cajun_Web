<?php
/** Portable read-only contract for the generic software/edition/offering overview. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(2);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');
$ready=true;$catalogPrepared=true;$softwareReady=true;$queries=[];
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view='dashboard',array $query=[]):string{return '/admin/index.php?'.http_build_query(['view'=>$view]+$query);}
function table(string $name):string{return 'fixture_'.$name;}
function catalog_ready():bool{return $GLOBALS['catalogPrepared'];}
function software_product_model_ready():bool{return true;}
function one(string $sql,array $arguments=[]):?array{$GLOBALS['queries'][]=['sql'=>$sql,'arguments'=>$arguments];if($sql==='SELECT COUNT(*) AS total FROM fixture_software_product_groups')return ['total'=>1];throw new LogicException('Unexpected scalar query.');}
function all(string $sql,array $arguments=[]):array{$GLOBALS['queries'][]=['sql'=>$sql,'arguments'=>$arguments];if($sql==='SELECT id FROM fixture_software_product_groups ORDER BY name,id LIMIT 100')return [['id'=>41]];throw new LogicException('Unexpected list query.');}
function software_product_model_group(int $id,bool $lock=false):array{
    if($id!==41||$lock)throw new LogicException('Unexpected group read.');
    return ['id'=>41,'name'=>'Future <Suite>','description'=>'Generic & configurable','status'=>'active','visibility'=>'private','editions'=>[
        ['id'=>51,'name'=>'Lite & Simple','status'=>'active','offers'=>[
            ['id'=>61,'enabled'=>true,'catalog_status'=>'published','billing_term'=>'once','amount_cents'=>4999,'trial_days'=>0,'sku'=>'SECRET-ONCE'],
            ['id'=>62,'enabled'=>false,'catalog_status'=>'published','billing_term'=>'month','amount_cents'=>999,'trial_days'=>0,'sku'=>'SECRET-MONTH'],
            ['id'=>63,'enabled'=>true,'catalog_status'=>'draft','billing_term'=>'year','amount_cents'=>null,'trial_days'=>14,'sku'=>'SECRET-YEAR'],
        ]],
    ]];
}
$checks=[];function loc_ok(string $name,bool $passed):void{global $checks;$checks[]=['name'=>$name,'passed'=>$passed];if(!$passed)throw new RuntimeException($name);}
try{
    ob_start();require CWP_CODE_ROOT.'/admin/views/studio/license_overview.php';$html=(string)ob_get_clean();
    loc_ok('Overview preserves the established licensing workspace marker',str_contains($html,'Software licensing workspace'));
    loc_ok('Overview uses the existing guided Add software route',str_contains($html,'view=catalog&amp;software_wizard_step=1#software-onboarding')&&str_contains($html,'>Add software</a>'));
    loc_ok('Overview uses the existing license creation anchor',str_contains($html,'href="#license-create">Create license</a>'));
    loc_ok('Actual generic software and edition names are escaped',str_contains($html,'Future &lt;Suite&gt;')&&str_contains($html,'Lite &amp; Simple')&&!str_contains($html,'Future <Suite>'));
    loc_ok('Only enabled nonretired offerings are summarized',str_contains($html,'One-time · $49.99')&&str_contains($html,'Annual · Price not set / year · Draft · 14-day trial')&&!str_contains($html,'Monthly ·'));
    loc_ok('Internal group product and offer identifiers are not exposed',!str_contains($html,'SECRET-')&&!str_contains($html,'value="41"')&&!str_contains($html,'#41'));
    loc_ok('Overview is read-only and performs only bounded SELECT reads',count($queries)===2&&array_reduce($queries,static fn(bool $safe,array $query):bool=>$safe&&str_starts_with($query['sql'],'SELECT '),true));
    $source=(string)file_get_contents(CWP_CODE_ROOT.'/admin/views/studio/license_overview.php');
    loc_ok('Overview contains no catalog mutation statement',preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE)\s+(?:INTO|FROM|fixture_|'.preg_quote("'.table('",'/').')/i',$source)!==1);
    loc_ok('Overview does not hardcode Adult Core or product SKUs',stripos($source,'adult core')===false&&stripos($source,'SOFTWARE-ADULT')===false);
}catch(Throwable $error){if(ob_get_level())ob_end_clean();$checks[]=['name'=>'Unexpected failure: '.$error->getMessage(),'passed'=>false];}
$failed=array_values(array_filter($checks,static fn(array $check):bool=>!$check['passed']));
if($failed){fwrite(STDERR,'FAIL: '.count($failed).' of '.count($checks)." license overview catalog checks\n - ".implode("\n - ",array_column($failed,'name'))."\n");exit(1);}
echo 'PASS: '.count($checks)." license overview catalog checks; generic read-only hierarchy and existing actions verified.\n";

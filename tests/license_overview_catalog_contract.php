<?php
declare(strict_types=1);

function contract_assert(bool $condition,string $message):void{
    if(!$condition)throw new RuntimeException($message);
}

/** Return one named production function, renamed so its real body can be exercised here. */
function contract_extract_function(string $source,string $name,string $replacement):string{
    $tokens=token_get_all($source);$capture=false;$seenName=false;$depth=0;$bodyStarted=false;$code='';
    for($index=0,$count=count($tokens);$index<$count;$index++){
        $token=$tokens[$index];$text=is_array($token)?$token[1]:$token;
        if(!$capture){
            if(!is_array($token)||$token[0]!==T_FUNCTION)continue;
            $candidate='';
            for($look=$index+1;$look<$count;$look++){
                $next=$tokens[$look];
                if(is_array($next)&&in_array($next[0],[T_WHITESPACE,T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG,T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG],true))continue;
                if(is_array($next)&&$next[0]===T_STRING)$candidate=$next[1];
                break;
            }
            if($candidate!==$name)continue;
            $capture=true;
        }
        if(is_array($token)&&$token[0]===T_STRING&&$token[1]===$name&&!$seenName){$text=$replacement;$seenName=true;}
        $code.=$text;
        if($text==='{'){$depth++;$bodyStarted=true;}
        elseif($text==='}'){$depth--;if($bodyStarted&&$depth===0)return $code;}
    }
    throw new RuntimeException('Could not extract '.$name.'.');
}

$modelPath=dirname(__DIR__).'/site/app/licenses/software_product_model.php';
$modelSource=file_get_contents($modelPath);
contract_assert(is_string($modelSource),'Software product model is readable.');
$reader=contract_extract_function($modelSource,'software_product_model_admin_summary','contract_software_product_model_admin_summary');

$contractAuthCalls=0;$contractReadyCalls=0;$contractQueries=[];
function software_product_model_admin_require():array{global $contractAuthCalls;$contractAuthCalls++;return ['id'=>7];}
function software_product_model_ready():bool{global $contractReadyCalls;$contractReadyCalls++;return true;}
function table(string $name):string{return 'fixture_'.$name;}
function catalog_is_software_product(array $row):bool{return ($row['family']??null)==='software';}
function all(string $sql,array $args=[]):array{
    global $contractQueries;$contractQueries[]=['sql'=>$sql,'args'=>$args];
    if(str_contains($sql,'fixture_software_product_groups'))return [
        ['id'=>42,'name'=>'Generic Suite <One>','description'=>'First & flexible','status'=>'active','visibility'=>'public','revision'=>1],
        ['id'=>41,'name'=>'Future Software','description'=>'','status'=>'draft','visibility'=>'private','revision'=>2],
    ];
    if(str_contains($sql,'fixture_software_product_editions'))return [
        ['id'=>52,'group_id'=>42,'name'=>'Professional','status'=>'active','revision'=>1],
        ['id'=>51,'group_id'=>41,'name'=>'Starter','status'=>'retired','revision'=>1],
    ];
    if(str_contains($sql,'fixture_software_product_offers'))return [
        ['id'=>63,'edition_id'=>52,'billing_term'=>'once','enabled'=>1,'trial_days'=>0,'sku'=>'SECRET-ONCE','family'=>'software','catalog_term'=>'once','catalog_status'=>'published','currency'=>'USD','amount_cents'=>19900,'setup_cents'=>550,'product_revision'=>1],
        ['id'=>62,'edition_id'=>52,'billing_term'=>'month','enabled'=>1,'trial_days'=>14,'sku'=>'SECRET-MONTH','family'=>'software','catalog_term'=>'month','catalog_status'=>'published','currency'=>'USD','amount_cents'=>1900,'setup_cents'=>0,'product_revision'=>1],
        ['id'=>61,'edition_id'=>52,'billing_term'=>'year','enabled'=>1,'trial_days'=>30,'sku'=>'SECRET-YEAR','family'=>'software','catalog_term'=>'year','catalog_status'=>'draft','currency'=>'USD','amount_cents'=>19000,'setup_cents'=>125,'product_revision'=>1],
    ];
    throw new RuntimeException('Unexpected query: '.$sql);
}

eval($reader);
$summary=contract_software_product_model_admin_summary();
contract_assert($contractAuthCalls===1,'The bulk summary authorizes exactly once.');
contract_assert($contractReadyCalls===1,'The bulk summary checks readiness exactly once.');
contract_assert(count($contractQueries)===3,'The populated summary uses exactly three bulk reads.');
contract_assert(str_contains($contractQueries[0]['sql'],'ORDER BY id DESC LIMIT 101'),'The group read is newest-first and bounded to detect a 100-group truncation.');
contract_assert(str_contains($contractQueries[1]['sql'],'LIMIT 5001'),'The edition read is bounded.');
contract_assert($contractQueries[1]['args']===[42,41],'Editions are loaded for all selected groups in one query.');
contract_assert(str_contains($contractQueries[2]['sql'],'o.enabled=1'),'Only enabled offers are read.');
contract_assert(str_contains($contractQueries[2]['sql'],"p.status<>'retired'"),'Retired catalog offerings are excluded.');
contract_assert(str_contains($contractQueries[2]['sql'],'LIMIT 15001'),'The offer read is bounded.');
contract_assert($contractQueries[2]['args']===[52,51],'Offers are loaded for all selected editions in one query.');
foreach($contractQueries as $query)contract_assert((bool)preg_match('/^SELECT\b/i',$query['sql']),'The overview reader stays read-only.');
$serialized=json_encode($summary,JSON_THROW_ON_ERROR);
contract_assert(!str_contains($serialized,'SECRET-'),'Internal SKUs never leave the summary reader.');
contract_assert(!preg_match('/"(?:id|group_id|edition_id)"\s*:/',$serialized),'Internal identifiers never leave the summary reader.');
contract_assert(($summary['groups'][0]['editions'][0]['offers'][2]['billing_term']??null)==='year','Annual offerings are retained generically.');

$contractQueries=[];
contract_software_product_model_admin_summary('50%_off',2);
contract_assert(count($contractQueries)===3&&$contractQueries[0]['args']===['50%_off','50%_off']
    &&str_contains($contractQueries[0]['sql'],'LOCATE(?,g.name)')
    &&str_contains($contractQueries[0]['sql'],'LOCATE(?,e.name)')
    &&str_contains($contractQueries[0]['sql'],'LIMIT 101 OFFSET 100'),'Bind literal search and retain the bounded page size.');
$contractQueries=[];
$matched=contract_software_product_model_admin_summary('secret-month');
contract_assert(count($contractQueries)===3&&$contractQueries[0]['args']===['secret-month','secret-month','SECRET-MONTH','SECRET-MONTH']
    &&str_contains($contractQueries[0]['sql'],'so.enabled=1')&&str_contains($contractQueries[0]['sql'],"cp.status IN ('draft','published')"),
    'Exact product code lookup retains the bounded query count and visible offer filters.');
contract_assert(array_column($matched['groups'][0]['editions'][0]['offers'],'code_match')===[false,true,false]
    &&!str_contains(json_encode($matched,JSON_THROW_ON_ERROR),'SECRET-'),'Only the matching offer is marked without returning a code.');
$contractQueries=[];
foreach([['',0],['',42949674],[str_repeat('x',121),1]] as [$name,$page]){
    try{contract_software_product_model_admin_summary($name,$page);throw new RuntimeException('Invalid filter accepted.');}
    catch(InvalidArgumentException){}
}
contract_assert(!$contractQueries,'Invalid filters never run catalog queries.');

function software_product_model_admin_summary(string $search='',int $page=1):array{global $summary;return $summary;}
function catalog_ready():bool{return true;}
function esc(string $value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function admin_url(string $view,array $query=[]):string{return '/admin.php?'.http_build_query(['view'=>$view]+$query);}
function csrf_input():string{return '<input type="hidden" name="csrf" value="fixture">';}

define('CWP_BOOT',true);
$ready=true;$catalogPrepared=true;$softwareReady=true;$licenseReady=true;$latestMigration=24;$migrationState=['current'=>24];
$beforeViewQueries=count($contractQueries);
ob_start();
require dirname(__DIR__).'/site/admin/views/studio/license_overview.php';
$html=(string)ob_get_clean();

contract_assert(count($contractQueries)===$beforeViewQueries,'Rendering performs no nested catalog reads.');
contract_assert(str_contains($html,'Software licensing workspace'),'The established workspace heading is preserved.');
contract_assert(str_contains($html,'view=catalog&amp;software_wizard_step=1#software-onboarding'),'The existing Add software route is prominent.');
contract_assert(str_contains($html,'href="#license-create"'),'The existing Create license route is prominent.');
contract_assert(str_contains($html,'Generic Suite &lt;One&gt;')&&!str_contains($html,'Generic Suite <One>'),'Saved product names are escaped.');
contract_assert(str_contains($html,'One-time · $199.00'),'One-time stored pricing is shown.');
contract_assert(str_contains($html,'Monthly · $19.00 / month · 14-day trial'),'Monthly stored pricing and trial are shown.');
contract_assert(str_contains($html,'Annual · $190.00 / year · Draft · 30-day trial'),'Annual stored pricing, status and trial are shown.');
contract_assert(str_contains($html,'$5.50 setup')&&str_contains($html,'$204.50 total'),'Include setup in a single-license one-time total.');
contract_assert(str_contains($html,'$1.25 setup')&&str_contains($html,'Recurring setup must be zero'),'Flag incompatible recurring fees.');
contract_assert(!str_contains($html,'SECRET-'),'The view does not expose catalog SKUs.');
contract_assert(!preg_match('/\b(?:group|edition|product)\s*#\s*\d+/i',$html),'The view does not expose internal identifiers.');

$viewSource=file_get_contents(dirname(__DIR__).'/site/admin/views/studio/license_overview.php');
contract_assert(is_string($viewSource),'The overview source is readable.');
contract_assert(!preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE)\b/i',$viewSource),'The overview view contains no mutation statement.');
contract_assert(!preg_match('/Adult\s+Core/i',$viewSource)&&!preg_match('/SOFTWARE-[A-Z0-9_-]+/',$viewSource),'The overview stays generic and does not hardcode product names or SKUs.');

echo "license overview catalog contract passed\n";

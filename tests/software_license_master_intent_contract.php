<?php
/** Pure/session and source contract for one-use internal master issuance. */
declare(strict_types=1);
define('CWP_BOOT',true);
define('CWP_CODE_ROOT',dirname(__DIR__).'/site');
require CWP_CODE_ROOT.'/includes/errors.php';
require CWP_CODE_ROOT.'/app/licenses/software_license_wizard.php';

$checks=0;
function mi_ok(bool $condition,string $name):void{
    global $checks;if(!$condition)throw new RuntimeException('FAIL '.$name);$checks++;echo 'PASS '.$name.PHP_EOL;
}
function mi_refuse(callable $work,string $name,string $message=''):void{
    try{$work();}catch(Throwable $error){
        if($message!==''&&!str_contains($error->getMessage(),$message))throw new RuntimeException('FAIL '.$name.' wrong message: '.$error->getMessage());
        mi_ok(true,$name);return;
    }
    throw new RuntimeException('FAIL '.$name.' accepted');
}
function mi_review():array{return [
    'customer'=>['id'=>9,'name'=>'Internal Reference'],
    'product'=>['id'=>21,'sku'=>'SOFTWARE-FIXTURE-YEAR','title'=>'Fixture Pro','billing_term'=>'year'],
    'license'=>['type'=>'master','licensee'=>'Internal QA'],
    'purpose'=>'Controlled staging release validation',
    'policy'=>['revision'=>4,'module_key'=>'fixture','dependency_skus'=>[],'update_months'=>12,'max_installations'=>2],
];}

$_SESSION=[];$review=mi_review();$intent=software_license_master_intent_store($review,1000);
mi_ok(software_license_master_intent_matches_state($intent,[
    'step'=>6,'license_type'=>'master','product_id'=>'SOFTWARE-FIXTURE-YEAR','customer_id'=>9,
    'licensee_name'=>'Internal QA','master_purpose'=>'Controlled staging release validation',
]),'Exact master intent binds product, customer, licensee and purpose');
$tampered=$intent;$tampered['review']['purpose']='Different purpose';
mi_refuse(fn()=>software_license_master_intent_validate($tampered),'Tampered exact review fails its hash binding','invalid');
mi_refuse(fn()=>software_license_master_intent_claim(str_repeat('0',64),1001),'A different token cannot claim the review','expired');
$claim=software_license_master_intent_claim($intent['token'],1001);
mi_ok($claim['state']==='claimed'&&$claim['intent']['status']==='issuing','Exact token claims the review once');
mi_refuse(fn()=>software_license_master_intent_claim($intent['token'],1001),'Concurrent replay cannot claim an issuing review','already being processed');
software_license_master_intent_release($intent['token']);
mi_ok(software_license_master_intent_current()['status']==='open','A failed transaction can safely release its unchanged review');
$claim=software_license_master_intent_claim($intent['token'],1002);
software_license_master_intent_record($intent['token'],417,1003);
mi_ok(software_license_master_intent_current()===null,'Successful issuance consumes the open intent');
$receipt=$_SESSION[SOFTWARE_LICENSE_MASTER_RECEIPTS_SESSION][$intent['token']]??null;
mi_ok($receipt===['license_id'=>417,'recorded_at'=>1003]&&!array_key_exists('key',$receipt),
    'Consumed receipt retains only nonsecret idempotence metadata');
$replay=software_license_master_intent_claim($intent['token'],1004);
mi_ok($replay===['state'=>'consumed','license_id'=>417],'Replay resolves to the prior license without minting another key');

$expired=software_license_master_intent_store($review,1000);
mi_refuse(fn()=>software_license_master_intent_claim($expired['token'],3001),'Review expires after the bounded confirmation window','expired');

$controller=file_get_contents(CWP_CODE_ROOT.'/admin/controllers/studio.php');
$view=file_get_contents(CWP_CODE_ROOT.'/admin/views/studio/licenses.php');
$helper=file_get_contents(CWP_CODE_ROOT.'/app/licenses/software_license_wizard.php');
$native=file_get_contents(__DIR__.'/software_license_master_intent_native.php');
$workflow=file_get_contents(dirname(__DIR__).'/.github/workflows/software-commerce-native-fast.yml');
mi_ok(is_string($controller)&&str_contains($controller,"elseif(\$action==='software_license_master_issue')")
    &&str_contains($controller,'software_license_master_intent_claim($token)')
    &&str_contains($controller,'software_license_master_existing_id($review)')
    &&str_contains($controller,'hash_equals((string)$intent[\'review_hash\']')
    &&str_contains($controller,"if(!\$issued['created'])"),
    'Controller binds, atomically checks and idempotently consumes the exact review');
mi_ok(str_contains($controller,"if(\$advanced){")
    &&str_contains($controller,"Use the guided software license review so the exact product, customer, rules and one-use issuance intent are preserved")
    &&str_contains($view,"admin_action('software_license_master_issue')")
    &&!str_contains($view,"admin_action('studio_license_create');studio_hidden('license_type','master')"),
    'Legacy advanced create and retained quick form cannot bypass guided one-use software review');
mi_ok(str_contains($view,'Exact internal purpose')&&str_contains($view,'Monthly catalog association')
    &&str_contains($view,'no purchase, subscription, or renewal was created')
    &&str_contains($view,'Not applicable to this internal master key'),
    'Review and confirmation show exact purpose and accurate master cadence semantics');
mi_ok(str_contains($helper,'software_license_wizard_rules_assert')
    &&str_contains($controller,'software_license_wizard_rules_assert')
    &&str_contains($helper,'complete normalized rule document is snapshotted')
    &&str_contains($controller,"\$current['edition_rules']"),
    'Supported normalized rules are enforced and passed to exact snapshot issuance');
mi_ok(is_string($native)&&str_contains($native,'$testHost!==\'127.0.0.1\'')
    &&str_contains($native,'($testDb[\'name\']??null)!==$testDatabase')
    &&str_contains($native,'$testPrefix=\'slwi_\'.bin2hex(random_bytes(6)).\'_\'')
    &&str_contains($native,'information_schema.TABLES')
    &&str_contains($native,'if($existing!==[])throw new RuntimeException')
    &&str_contains($native,'if($cleanupAllowed){'),
    'Native master issuance uses an exact disposable loopback connection and cleans only a unique empty prefix');
mi_ok(is_string($workflow)
    &&substr_count($workflow,"      - 'site/admin/controllers/studio.php'")===2
    &&substr_count($workflow,"      - 'site/admin/views/studio/licenses.php'")===2
    &&substr_count($workflow,"      - 'tests/software_license_master_intent_contract.php'")===2
    &&substr_count($workflow,"      - 'tests/software_license_wizard_contract.php'")===2
    &&str_contains($workflow,'actions/checkout@11d5960a326750d5838078e36cf38b85af677262')
    &&!str_contains($workflow,'actions/checkout@v4')
    &&str_contains($workflow,'php -n tests/software_license_master_intent_contract.php')
    &&str_contains($workflow,'php -n tests/software_license_wizard_contract.php'),
    'Focused workflow admits route, view and contracts, executes portable checks and pins checkout');

echo json_encode(['passed'=>true,'count'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;

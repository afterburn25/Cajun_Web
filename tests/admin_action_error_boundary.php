<?php
/** Portable top-level administration error disclosure and rollback contract. */
declare(strict_types=1);
define('CWP_BOOT',true);define('CWP_CODE_ROOT',dirname(__DIR__).'/site');
require_once CWP_CODE_ROOT.'/includes/errors.php';

$nextError=null;$references=0;$reported=[];$rolledBack=0;$transaction=false;$rollbackThrows=false;$checks=0;
function check_csrf():void{throw $GLOBALS['nextError'];}
function report_error(Throwable $error):string{
    $GLOBALS['reported'][]=['class'=>get_class($error),'message'=>$error->getMessage()];
    return sprintf('%08X',++$GLOBALS['references']);
}
function db():object{return new class{
    public function inTransaction():bool{return $GLOBALS['transaction'];}
    public function rollBack():void{
        $GLOBALS['rolledBack']++;
        if($GLOBALS['rollbackThrows'])throw new RuntimeException('ROLLBACK_SECRET');
        $GLOBALS['transaction']=false;
    }
};}
function aeb_ok(bool $pass,string $name):void{global $checks;if(!$pass)throw new RuntimeException($name);$checks++;echo 'PASS '.$name.PHP_EOL;}
function aeb_run(Throwable $exception,bool $transaction=false,bool $rollbackThrows=false):array{
    $GLOBALS['nextError']=$exception;$GLOBALS['transaction']=$transaction;$GLOBALS['rollbackThrows']=$rollbackThrows;
    $GLOBALS['reported']=[];$GLOBALS['rolledBack']=0;$error='';$_SERVER['REQUEST_METHOD']='POST';
    require CWP_CODE_ROOT.'/admin/controllers/actions.php';
    return ['message'=>$error,'reported'=>$GLOBALS['reported'],'rolled_back'=>$GLOBALS['rolledBack']];
}

$invalid=aeb_run(new InvalidArgumentException('Correct this field.'));
aeb_ok($invalid['message']==='Correct this field.'&&$invalid['reported']===[],'Invalid input retains an exact non-secret correction');
$corrective=aeb_run(new AdminCorrectiveException('Leave support mode first.'));
aeb_ok($corrective['message']==='Leave support mode first.'&&$corrective['reported']===[],'Explicit corrective exception retains exact guidance');

foreach([
    new RuntimeException('RUNTIME_SECRET'),new LogicException('LOGIC_SECRET'),new TypeError('TYPE_SECRET'),new Error('ERROR_SECRET'),
] as $unexpected){
    $result=aeb_run($unexpected,true);
    aeb_ok($result['rolled_back']===1&&preg_match('/^The administration action could not be completed\. Contact support with reference: [0-9A-F]{8}$/D',$result['message'])===1
        &&!str_contains($result['message'],$unexpected->getMessage())&&count($result['reported'])===1
        &&$result['reported'][0]['class']===get_class($unexpected),get_class($unexpected).' is rolled back, referenced and never disclosed');
}

$pdo=aeb_run(new PDOException('PDO_SECRET'));
aeb_ok(preg_match('/^The change could not be saved\. Check for duplicate values or database issues\. Reference: [0-9A-F]{8}$/D',$pdo['message'])===1
    &&!str_contains($pdo['message'],'PDO_SECRET')&&count($pdo['reported'])===1,'Database failure keeps its stable referenced response');

$rollback=aeb_run(new RuntimeException('ORIGINAL_SECRET'),true,true);
aeb_ok($rollback['rolled_back']===1&&preg_match('/^The administration action could not be completed safely\. Contact support with reference: [0-9A-F]{8}$/D',$rollback['message'])===1
    &&!str_contains($rollback['message'],'ORIGINAL_SECRET')&&!str_contains($rollback['message'],'ROLLBACK_SECRET')
    &&array_column($rollback['reported'],'message')===['ROLLBACK_SECRET','ORIGINAL_SECRET'],
    'Rollback failure cannot mask or disclose the original error and records both references');

$correctiveSources=[
    'app/settings/revisions.php'=>['Another session changed this content. Reload and review the newer version before saving.'],
    'app/mail/accounts.php'=>['This email account changed. Reload before saving; your submitted settings are kept below.'],
    'app/marketing/reviews.php'=>['This review changed. Reload before saving; your submitted values remain below.'],
    'app/licenses/legacy.php'=>['This invoice already has a license. Review its existing record.'],
    'app/licenses/software_license_wizard.php'=>['This license wizard step is stale. Reload and review the current selections.','Software licensing is not prepared.'],
    'app/licenses/software_onboarding.php'=>['The staged ZIP changed. Upload it again; no product was changed.','The saved software draft changed. Reload its latest version.'],
    'app/providers/force_ssl_controls.php'=>['This request already has a dispatch record. No recovery is needed.'],
    'app/providers/directory_listing_controls.php'=>['This request already has a dispatch record. No recovery is needed.'],
];
$missing=[];
foreach($correctiveSources as $file=>$messages){
    $source=file_get_contents(CWP_CODE_ROOT.'/'.$file);
    foreach($messages as $message)if(!is_string($source)||!str_contains($source,"AdminCorrectiveException('".$message."')"))$missing[]=$file.': '.$message;
}
aeb_ok($missing===[],'Maintained stale, readiness and recovery guidance uses the explicit corrective type');
$licenseSource=file_get_contents(CWP_CODE_ROOT.'/app/licenses/software_license_wizard.php');
$onboardingSource=file_get_contents(CWP_CODE_ROOT.'/app/licenses/software_onboarding.php');
aeb_ok(is_string($licenseSource)&&is_string($onboardingSource)
    &&str_contains($licenseSource,"RuntimeException('Normalized software edition rules are invalid.')")
    &&str_contains($onboardingSource,"RuntimeException('Software upload metadata needs recovery.')"),
    'Internal licensing invariants remain hidden runtime failures rather than public corrections');
$fixture=file_get_contents(dirname(__DIR__).'/tests/admin_session_no_reentry.php');
aeb_ok(is_string($fixture)&&str_contains($fixture,"require CWP_CODE_ROOT.'/includes/errors.php';"),
    'Direct session-policy fixture loads the same explicit correction type');

echo json_encode(['passed'=>true,'checks'=>$checks],JSON_PRETTY_PRINT).PHP_EOL;

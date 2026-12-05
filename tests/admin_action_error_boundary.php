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

/** Direct constant-message throws; dynamic or wrapped invariant failures stay outside this disclosure contract. */
function aeb_literal_throws(string $source):array{
    preg_match_all("/throw\\s+new\\s+(AdminCorrectiveException|RuntimeException)\\s*\\(\\s*('(?:\\\\\\\\.|[^'\\\\\\\\])*')/s",$source,$matches,PREG_SET_ORDER|PREG_OFFSET_CAPTURE);
    $throws=[];
    foreach($matches as $match){
        $literal=substr($match[2][0],1,-1);
        $throws[]=[
            'type'=>$match[1][0],
            'message'=>str_replace(["\\\\'","\\\\\\\\"],["'","\\"],$literal),
            'line'=>substr_count(substr($source,0,$match[0][1]),"\n")+1,
        ];
    }
    return $throws;
}
$liveCorrectionFiles=[
    'admin/controllers/mail_accounts.php','admin/controllers/mail_drafts.php',
    'app/mail/accounts.php','app/mail/connections.php','app/mail/copies.php','app/mail/drafts.php',
    'app/mail/files.php','app/mail/replies.php','app/mail/submissions.php',
    'app/billing/finance_authorize_net.php',
];
$administratorGuidance='/\\b(?:reload|prepare|enable|save|confirm|leave|wait|reconcile|try again|do not retry|do not resend|current .+ required|only an owner|only a saved draft|an owner must|an active administrator|your account has no|checkout is disabled|is locked until|configuration is incomplete|cURL is required|storage is unavailable|may still collect|needs reconciliation)\\b/i';
$internalInvariant='/\\b(?:damaged|inconsistent|unrecognized|unexpected|no matching successful source read|request was already used|repeated source-message content changed|different copy result|changed actor|changed state|changed content|payment number is missing|payment number is invalid|readback was not successful|does not match the signed agreement)\\b/i';
$mistyped=[];$correctiveCount=0;$runtimeCount=0;
foreach($liveCorrectionFiles as $file){
    $source=file_get_contents(CWP_CODE_ROOT.'/'.$file);
    if(!is_string($source)){$mistyped[]=$file.': unreadable';continue;}
    $throws=aeb_literal_throws($source);
    if(!array_filter($throws,fn(array $throw):bool=>$throw['type']==='AdminCorrectiveException'))$mistyped[]=$file.': no corrective throw';
    foreach($throws as $throw){
        if($throw['type']==='AdminCorrectiveException')$correctiveCount++;else $runtimeCount++;
        if($throw['type']==='RuntimeException'&&preg_match($administratorGuidance,$throw['message'])){
            $mistyped[]=$file.':'.$throw['line'].' hidden correction: '.$throw['message'];
        }
        if($throw['type']==='AdminCorrectiveException'&&preg_match($internalInvariant,$throw['message'])){
            $mistyped[]=$file.':'.$throw['line'].' disclosed invariant: '.$throw['message'];
        }
    }
}
aeb_ok($mistyped===[]&&$correctiveCount>=65&&$runtimeCount>=45,
    'All maintained live mail and finance correction families use the explicit type while invariants remain hidden');

$retainedCorrections=[
    'app/settings/revisions.php'=>'Another session changed this content. Reload and review the newer version before saving.',
    'app/marketing/reviews.php'=>'This review changed. Reload before saving; your submitted values remain below.',
    'app/licenses/legacy.php'=>'This invoice already has a license. Review its existing record.',
    'app/licenses/software_license_wizard.php'=>'This license wizard step is stale. Reload and review the current selections.',
    'app/licenses/software_onboarding.php'=>'The staged ZIP changed. Upload it again; no product was changed.',
    'app/providers/force_ssl_controls.php'=>'This request already has a dispatch record. No recovery is needed.',
    'app/providers/directory_listing_controls.php'=>'This request already has a dispatch record. No recovery is needed.',
];
$missing=[];
foreach($retainedCorrections as $file=>$message){
    $source=file_get_contents(CWP_CODE_ROOT.'/'.$file);
    if(!is_string($source)||!str_contains($source,"AdminCorrectiveException('".$message."')"))$missing[]=$file;
}
aeb_ok($missing===[],'Previously maintained stale and recovery correction families remain explicit');
$licenseSource=file_get_contents(CWP_CODE_ROOT.'/app/licenses/software_license_wizard.php');
$onboardingSource=file_get_contents(CWP_CODE_ROOT.'/app/licenses/software_onboarding.php');
$filesSource=file_get_contents(CWP_CODE_ROOT.'/app/mail/files.php');
$submissionsSource=file_get_contents(CWP_CODE_ROOT.'/app/mail/submissions.php');
$financeSource=file_get_contents(CWP_CODE_ROOT.'/app/billing/finance_authorize_net.php');
aeb_ok(is_string($licenseSource)&&is_string($onboardingSource)&&is_string($filesSource)&&is_string($submissionsSource)&&is_string($financeSource)
    &&str_contains($licenseSource,"RuntimeException('Normalized software edition rules are invalid.')")
    &&str_contains($onboardingSource,"RuntimeException('Software upload metadata needs recovery.')")
    &&str_contains($filesSource,"RuntimeException('Saved draft files are unavailable.')")
    &&str_contains($submissionsSource,"RuntimeException('The reviewed sender changed. No message was submitted.')")
    &&str_contains($submissionsSource,"RuntimeException('The reviewed draft origin changed. No message was submitted.')")
    &&str_contains($submissionsSource,"RuntimeException('The reviewed draft content changed. No message was submitted.')")
    &&str_contains($submissionsSource,"RuntimeException('The reviewed draft files changed. No message was submitted.')")
    &&str_contains($financeSource,"RuntimeException('Unrecognized financing gateway response.')"),
    'Internal licensing, mail and gateway invariants remain hidden runtime failures');
$fixtureContracts=[
    'admin_session_no_reentry.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'software_license_master_intent_contract.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'license_finance_replacement_contract.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'mail_copied_draft_storage.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'finance_replacement_payoff_gateway_cases.php'=>['use \AdminCorrectiveException;'],
    'hosting_catalog_recovery_guard.php'=>["require_once \$root.'/site/includes/errors.php';",'use \\\\AdminCorrectiveException;'],
];
$fixtureMissing=[];
foreach($fixtureContracts as $file=>$needles){
    $fixture=file_get_contents(__DIR__.'/'.$file);
    foreach($needles as $needle)if(!is_string($fixture)||!str_contains($fixture,$needle))$fixtureMissing[]=$file.': '.$needle;
}
aeb_ok($fixtureMissing===[],'Direct and namespaced extracted fixtures resolve the explicit correction type');

echo json_encode(['passed'=>true,'checks'=>$checks],JSON_PRETTY_PRINT).PHP_EOL;

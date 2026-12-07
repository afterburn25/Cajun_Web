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
$databaseSchemas=file_get_contents(CWP_CODE_ROOT.'/app/settings/database_schemas.php');
$databaseCorrection="throw new AdminCorrectiveException('Reload and review the exact database update plan before applying it.');";
$databaseInvariant="throw new RuntimeException('Reload and review the exact database update plan before applying it.');";
aeb_ok(is_string($databaseSchemas)&&substr_count($databaseSchemas,$databaseCorrection)===1&&substr_count($databaseSchemas,$databaseInvariant)===1,
    'Consumed database review is corrective while malformed review structure stays concealed');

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

/** Advance to the next token that affects the expression grammar. */
function aeb_next_code_token(array $tokens,int &$cursor):mixed{
    while(++$cursor<count($tokens)){
        $token=$tokens[$cursor];
        if(is_array($token)&&in_array($token[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true))continue;
        return $token;
    }
    return null;
}
function aeb_token_text(mixed $token):string{return is_array($token)?$token[1]:(string)$token;}
/** Return the thrown class and opening-parenthesis cursor, without accepting its arguments. */
function aeb_throw_constructor(array $tokens,int $throwIndex):?array{
    $cursor=$throwIndex;$token=aeb_next_code_token($tokens,$cursor);
    if(!is_array($token)||$token[0]!==T_NEW)return null;
    $token=aeb_next_code_token($tokens,$cursor);$class=aeb_token_text($token);
    if($class==='\\'){$part=aeb_next_code_token($tokens,$cursor);$class.=(is_array($part)&&$part[0]===T_STRING)?$part[1]:'';}
    $class=ltrim($class,'\\');
    if(!in_array($class,['AdminCorrectiveException','RuntimeException'],true))return null;
    if(aeb_token_text(aeb_next_code_token($tokens,$cursor))!=='(')return null;
    return ['class'=>$class,'cursor'=>$cursor];
}
function aeb_source_tokens(string $source):array{
    return token_get_all(str_starts_with(ltrim($source),'<?php')?$source:"<?php\n".$source);
}
/** Count every corrective throw, including constructors whose message expression is unsafe. */
function aeb_corrective_throw_count(string $source):int{
    $tokens=aeb_source_tokens($source);$count=0;
    foreach($tokens as $index=>$token){
        if(is_array($token)&&$token[0]===T_THROW&&(aeb_throw_constructor($tokens,$index)['class']??null)==='AdminCorrectiveException')$count++;
    }
    return $count;
}
/**
 * Accept only a complete single-quoted first argument and the two established
 * constructor shapes: ('message') or ('message',0,$previous).
 */
function aeb_literal_throws(string $source):array{
    $tokens=aeb_source_tokens($source);$throws=[];
    foreach($tokens as $index=>$token){
        if(!is_array($token)||$token[0]!==T_THROW)continue;
        $constructor=aeb_throw_constructor($tokens,$index);
        if($constructor===null)continue;
        $cursor=$constructor['cursor'];$argument=aeb_next_code_token($tokens,$cursor);
        if(!is_array($argument)||$argument[0]!==T_CONSTANT_ENCAPSED_STRING
            ||!str_starts_with($argument[1],"'")||!str_ends_with($argument[1],"'"))continue;
        $after=aeb_next_code_token($tokens,$cursor);
        if(aeb_token_text($after)===','){
            $code=aeb_next_code_token($tokens,$cursor);
            if(!is_array($code)||$code[0]!==T_LNUMBER||$code[1]!=='0')continue;
            if(aeb_token_text(aeb_next_code_token($tokens,$cursor))!==',')continue;
            $previous=aeb_next_code_token($tokens,$cursor);
            if(!is_array($previous)||$previous[0]!==T_VARIABLE)continue;
            $after=aeb_next_code_token($tokens,$cursor);
        }
        if(aeb_token_text($after)!==')')continue;
        $literal=substr($argument[1],1,-1);
        $throws[]=[
            'type'=>$constructor['class'],
            'message'=>str_replace(["\\'","\\\\"],["'","\\"],$literal),
            'line'=>$token[2],
        ];
    }
    return $throws;
}
function aeb_required_paths(string $source,string $pattern):array{
    preg_match_all("~require(?:_once)?\\s+CWP_CODE_ROOT\\.'/((?:".$pattern."))'~",$source,$matches);
    return array_values(array_unique($matches[1]));
}
function aeb_expand_dependencies(array $seeds,string $pattern,array &$errors):array{
    $queue=array_values(array_unique($seeds));$seen=[];
    while($queue!==[]){
        $file=array_shift($queue);
        if(isset($seen[$file]))continue;
        $source=file_get_contents(CWP_CODE_ROOT.'/'.$file);
        if(!is_string($source)){$errors[]=$file.': unreadable route dependency';continue;}
        $seen[$file]=$source;
        foreach(aeb_required_paths($source,$pattern) as $dependency)if(!isset($seen[$dependency]))$queue[]=$dependency;
    }
    ksort($seen);return $seen;
}

// Derive the maintained boundary from the live dispatcher and its recursive application includes.
$routeErrors=[];$actionsSource=file_get_contents(CWP_CODE_ROOT.'/admin/controllers/actions.php');
$routerSource=file_get_contents(CWP_CODE_ROOT.'/admin/controllers/router.php');
$controllerSources=[];$mailHandlers=[];
if(!is_string($actionsSource)||!is_string($routerSource))$routeErrors[]='administration dispatcher unreadable';
else preg_match_all('/\\b(mail_[a-z_]+_admin_action)\\(\\$action\\b/',$actionsSource,$mailHandlers);
$mailSeeds=aeb_required_paths((string)$routerSource,"app/mail/[^']+\\.php");
foreach(array_values(array_unique($mailHandlers[1]??[])) as $handler){
    $matches=[];
    foreach(glob(CWP_CODE_ROOT.'/admin/controllers/mail_*.php')?:[] as $path){
        $source=file_get_contents($path);
        if(is_string($source)&&str_contains($source,'function '.$handler.'('))$matches[]=substr(str_replace('\\','/',$path),strlen(str_replace('\\','/',CWP_CODE_ROOT))+1);
    }
    if(count($matches)!==1){$routeErrors[]=$handler.': expected one controller';continue;}
    $controllerSources[$matches[0]]=file_get_contents(CWP_CODE_ROOT.'/'.$matches[0]);$mailSeeds[]=$matches[0];
}
$mailSources=aeb_expand_dependencies($mailSeeds,"app/mail/[^']+\\.php",$routeErrors)+$controllerSources;

$studioFile='admin/controllers/studio.php';$studioSource=file_get_contents(CWP_CODE_ROOT.'/'.$studioFile);
$financeActions=[];
if(!is_string($studioSource))$routeErrors[]=$studioFile.': unreadable';
else preg_match_all('/\$action===\'(studio_license_financ(?:e|ing)[a-z_]*)\'/',$studioSource,$financeActions);
$financePattern="app/(?:billing/finance_[^']+|licenses/financing[^']*)\\.php";
$financeSources=aeb_expand_dependencies(aeb_required_paths((string)$studioSource,$financePattern),$financePattern,$routeErrors);
$financeStart=strpos((string)$studioSource,"}elseif(\$action==='studio_license_financing_setup')");
$financeEnd=$financeStart===false?false:strpos((string)$studioSource,"}elseif(in_array(\$action",$financeStart);
if($financeStart===false||$financeEnd===false)$routeErrors[]=$studioFile.': finance action block markers changed';
else{
    $financeSlice=substr((string)$studioSource,$financeStart,$financeEnd-$financeStart);
    foreach(array_values(array_unique($financeActions[1]??[])) as $action)if(!str_contains($financeSlice,"\$action==='".$action."'"))$routeErrors[]=$action.': outside maintained finance action block';
    $financeSources[$studioFile]=$financeSlice;
}
$liveSources=$mailSources+$financeSources;ksort($liveSources);
$requiredRoutedFiles=[
    'admin/controllers/mail_inbox.php','admin/controllers/mail_message.php','admin/controllers/mail_submissions.php',
    'admin/controllers/mail_templates.php','admin/controllers/studio.php',
    'app/mail/credentials.php','app/mail/templates.php','app/mail/inbox.php','app/mail/flags.php','app/mail/notices.php','app/mail/messages.php','app/mail/submission_views.php',
    'app/licenses/financing.php','app/licenses/financing_offers.php','app/billing/finance_authorize_net.php','app/billing/finance_charge.php','app/billing/finance_subscription.php',
];
$requiredFinanceActions=[
    'studio_license_financing_setup','studio_license_finance_offers_setup','studio_license_finance_gateway_setup',
    'studio_license_finance_gateway_review','studio_license_finance_charge_reconcile',
    'studio_license_finance_subscription_reconcile','studio_license_finance_subscription_charge_reconcile',
    'studio_license_finance_offer_create','studio_license_finance_offer_withdraw','studio_license_finance_offer_email',
    'studio_license_financing_bind','studio_license_financing_rights','studio_license_financing_sync',
];
foreach($requiredRoutedFiles as $file)if(!isset($liveSources[$file]))$routeErrors[]=$file.': absent from derived live route graph';
foreach($requiredFinanceActions as $action)if(!in_array($action,$financeActions[1]??[],true))$routeErrors[]=$action.': absent from studio dispatcher';
$discoveredFinanceActions=array_values(array_unique($financeActions[1]??[]));
aeb_ok($routeErrors===[]&&count($discoveredFinanceActions)===13&&count($mailSources)>=24&&count($financeSources)>=8,
    'Live dispatcher and recursive dependencies define the complete maintained mail and finance boundary');

$administratorGuidance='/\\b(?:reload|reopen|refresh your recent|prepare (?:email|inbox|message|finance agreements|financing gateway|financing settlement|local email)|enable the template|(?:enable|upgrade) financed-site licensing|wait [0-9]+ seconds|hourly (?:inbox|message|flag) request limit|leave client support to use your own templates|leave support mode before changing (?:financing|license rights)|unavailable to (?:your current administrator account|this administrator)|current email Send permission is required|only (?:its creator|an unsigned current finance offer)|production-payment gate is still locked|reconciliation is unavailable during support access|cannot be reconciled|retry reconciliation|not linked to a financing agreement|not available for email|reservation is missing|charge history is missing|does not exactly confirm|direct financing binding is retired|license already has a financing agreement|choose the active recurring financing agreement|requires a positive agreed USD installment amount|invoice payments must be prepared|commercial-rights evidence must be a separate fully paid invoice|cannot be reused as payment for commercial rights|commercial rights cannot be removed|select at least one new commercial right|already been consumed by a rights grant|credentials require (?:the PHP OpenSSL extension|verified private storage|private storage outside))\\b/i';
$internalInvariant='/\\b(?:damaged|inconsistent|unrecognized financing gateway response|unexpected|no matching successful source read|request was already used|repeated source-message content changed|different copy result|changed actor|changed state|changed content|identifier (?:collision|unavailable)|immutable submission changed|reviewed (?:sender|draft origin|draft content|draft files) changed|gateway attempt no longer matches|invoice changed during payment|reservation disappeared|retained financing subscription contract is invalid|identity changed|was reused for another installment|maps outside the signed installment count|installment invoice is unavailable)\\b/i';
$parserProbeErrors=[];
$validParserProbes=[
    'one argument'=>"throw new AdminCorrectiveException('Safe correction.');",
    'wrapped previous'=>"throw new AdminCorrectiveException('Safe correction.',0,\$previous);",
];
foreach($validParserProbes as $name=>$probe){
    if(count(aeb_literal_throws($probe))!==1||aeb_corrective_throw_count($probe)!==1)$parserProbeErrors[]='valid parser probe rejected: '.$name;
}
$unsafeParserProbes=[
    'quoted-prefix concatenation'=>"throw new AdminCorrectiveException('Safe ' . \$secret);",
    'secret variable'=>"throw new AdminCorrectiveException(\$secret);",
    'function result'=>"throw new AdminCorrectiveException(secret_message());",
    'interpolated secret'=>'throw new AdminCorrectiveException("Safe {$secret}");',
];
foreach($unsafeParserProbes as $name=>$probe){
    if(aeb_literal_throws($probe)!==[]||aeb_corrective_throw_count($probe)!==1)$parserProbeErrors[]='unsafe parser mutation accepted or missed: '.$name;
}
$mistyped=$parserProbeErrors;$correctiveCount=0;$runtimeCount=0;
foreach($liveSources as $file=>$source){
    $throws=aeb_literal_throws($source);
    $literalCorrectives=count(array_filter($throws,fn(array $throw):bool=>$throw['type']==='AdminCorrectiveException'));
    if(aeb_corrective_throw_count($source)!==$literalCorrectives)$mistyped[]=$file.': corrective exception is not an approved constant constructor';
    foreach($throws as $throw){
        if($throw['type']==='AdminCorrectiveException')$correctiveCount++;else $runtimeCount++;
        if($throw['type']==='RuntimeException'&&preg_match($administratorGuidance,$throw['message'])&&!preg_match($internalInvariant,$throw['message'])){
            $mistyped[]=$file.':'.$throw['line'].' hidden correction: '.$throw['message'];
        }
        if($throw['type']==='AdminCorrectiveException'&&preg_match($internalInvariant,$throw['message'])){
            $mistyped[]=$file.':'.$throw['line'].' disclosed invariant: '.$throw['message'];
        }
    }
}
if($mistyped!==[])throw new RuntimeException('Mistyped routed corrections: '.implode(' | ',$mistyped));
aeb_ok($correctiveCount>=100&&$runtimeCount>=100,
    'Every routed mail and finance source is inspected for explicit corrections and concealed invariants');

$omittedRegressionCases=[
    'admin/controllers/studio.php'=>[
        'The code-level financing production-payment gate is still locked.',
        'Direct financing binding is retired. Create a customer finance agreement and have the customer sign it in their portal.',
    ],
    'app/mail/credentials.php'=>[
        'Protected email credentials require the PHP OpenSSL extension. Ask your hosting administrator to enable it.',
        'Email credentials require verified private storage outside the document root. Existing storage was not moved.',
        'Email credentials require private storage outside the document root. Ask your hosting administrator to configure it.',
    ],
    'app/mail/templates.php'=>['This template changed. Reload it before saving; your submitted text has been kept below.'],
    'app/mail/inbox.php'=>['Wait 15 seconds between requests for this inbox.'],
    'app/mail/flags.php'=>['The hourly flag request limit for this account or administrator has been reached. Try again later.'],
    'app/mail/notices.php'=>['This email notice is unavailable. Refresh your recent email notices.'],
    'app/licenses/financing_offers.php'=>['The financing schedule changed. Review it before withdrawing this offer.'],
    'app/licenses/financing.php'=>[
        'Enable financed-site licensing first.',
        'Upgrade financed-site licensing before granting paid commercial rights.',
        'Invoice payments must be prepared before granting paid commercial rights.',
        'Select at least one new commercial right to grant.',
        'This paid commercial-rights invoice has already been consumed by a rights grant.',
    ],
    'app/billing/finance_charge.php'=>['Gateway transaction does not exactly confirm this financing invoice and amount.'],
    'app/billing/finance_subscription.php'=>[
        'Financing subscription changed during gateway verification. Retry reconciliation.',
        'Verified financing subscription charge does not match the retained installment contract.',
    ],
];
$regressions=[];
foreach($omittedRegressionCases as $file=>$messages){
    $source=file_get_contents(CWP_CODE_ROOT.'/'.$file);
    foreach($messages as $message)if(!is_string($source)||!str_contains($source,"AdminCorrectiveException('".$message."'"))$regressions[]=$file.': '.$message;
}
aeb_ok($regressions===[],'Previously omitted routed mail and finance correction families remain explicit');

$retainedCorrections=[
    'app/settings/revisions.php'=>'Another session changed this content. Reload and review the newer version before saving.',
    'app/marketing/reviews.php'=>'This review changed. Reload before saving; your submitted values remain below.',
    'app/billing/attempts.php'=>'Invoice not found or already recorded as paid.',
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
$financingSource=file_get_contents(CWP_CODE_ROOT.'/app/licenses/financing.php');
$credentialsSource=file_get_contents(CWP_CODE_ROOT.'/app/mail/credentials.php');
aeb_ok(is_string($licenseSource)&&is_string($onboardingSource)&&is_string($filesSource)&&is_string($submissionsSource)&&is_string($financeSource)
    &&is_string($financingSource)&&is_string($credentialsSource)
    &&str_contains($licenseSource,"RuntimeException('Normalized software edition rules are invalid.')")
    &&str_contains($onboardingSource,"RuntimeException('Software upload metadata needs recovery.')")
    &&str_contains($filesSource,"RuntimeException('Saved draft files are unavailable.')")
    &&str_contains($submissionsSource,"RuntimeException('The reviewed sender changed. No message was submitted.')")
    &&str_contains($submissionsSource,"RuntimeException('The reviewed draft origin changed. No message was submitted.')")
    &&str_contains($submissionsSource,"RuntimeException('The reviewed draft content changed. No message was submitted.')")
    &&str_contains($submissionsSource,"RuntimeException('The reviewed draft files changed. No message was submitted.')")
    &&str_contains($financeSource,"RuntimeException('Unrecognized financing gateway response.')")
    &&str_contains($financingSource,"RuntimeException('Financed-license storage is inconsistent. Restore or explicitly upgrade the database.')")
    &&str_contains($financingSource,"RuntimeException('Financing invoice ledger ownership changed.')")
    &&str_contains($credentialsSource,"RuntimeException('The email master key must be a regular private file.')")
    &&str_contains($credentialsSource,"RuntimeException('Protected email credentials are damaged.')"),
    'Internal licensing, mail and gateway invariants remain hidden runtime failures');
$fixtureContracts=[
    'admin_session_no_reentry.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'software_license_master_intent_contract.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'license_finance_replacement_contract.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'finance_charge_attempt_bindings.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'finance_reconcile_snapshot.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'finance_replacement_outcomes.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'finance_webhook_isolation.php'=>["require CWP_CODE_ROOT.'/includes/errors.php';"],
    'finance_enrollment_payoff_boundaries.php'=>['use \\\\AdminCorrectiveException;'],
    'finance_initial_receipts_boundaries.php'=>['use \\\\AdminCorrectiveException;'],
    'finance_payoff_retirement_boundaries.php'=>['use \\\\AdminCorrectiveException;'],
    'finance_payoff_retirement_settlement.php'=>['use \\\\AdminCorrectiveException;'],
    'finance_replacement_payoff_boundaries.php'=>['use \\\\AdminCorrectiveException;'],
    'finance_replacement_payoff_recovery_boundaries.php'=>['use \\\\AdminCorrectiveException;'],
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

echo json_encode([
    'passed'=>true,'checks'=>$checks,
    'parser_valid_shapes'=>array_keys($validParserProbes),
    'parser_rejected_mutations'=>array_keys($unsafeParserProbes),
],JSON_PRETTY_PRINT).PHP_EOL;

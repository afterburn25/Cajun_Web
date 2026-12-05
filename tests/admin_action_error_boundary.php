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

echo json_encode(['passed'=>true,'checks'=>$checks],JSON_PRETTY_PRINT).PHP_EOL;

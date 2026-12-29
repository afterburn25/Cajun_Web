<?php
declare(strict_types=1);

$view=(string)file_get_contents(dirname(__DIR__).'/site/admin/views/operations.php');
$checks=[];
$check=static function(bool $condition,string $label) use (&$checks): void {
    if(!$condition){
        fwrite(STDERR,"FAIL: {$label}\n");
        exit(1);
    }
    $checks[]=$label;
};

$summaryStart=strpos($view,'<dl class="health-list" data-provider-operation-history-summary');
$summaryEnd=$summaryStart===false?false:strpos($view,'</dl>',$summaryStart);
$summary=($summaryStart!==false&&$summaryEnd!==false)?substr($view,$summaryStart,$summaryEnd-$summaryStart):'';
$articleLabel=<<<'SOURCE'
<article aria-labelledby="<?=esc($historyTitle)?>">
SOURCE;
$articleTitle=<<<'SOURCE'
<h3 id="<?=esc($historyTitle)?>">
SOURCE;

$check(str_contains($view,'$historyStates=[];'),'history summary starts from the retained operation rows');
$check(str_contains($view,'foreach($history as $historyRow)'),'every retained operation contributes to the summary');
$check(str_contains($view,'ksort($historyStates,SORT_STRING);'),'status totals have deterministic ordering');
$check($summaryStart!==false&&$summaryEnd!==false,'operation status summary is installed');
$check(str_contains($summary,'aria-label="Operation history status totals"'),'status totals have an accessible group name');
$check(str_contains($summary,'foreach($historyStates as $historyState=>$historyStateCount)'),'summary renders actual retained statuses without a hardcoded status list');
$check(str_contains($summary,'badge($historyState)'),'summary uses the shared escaped status presentation');
$check(str_contains($summary,'retained record'),'summary visibly names retained record counts');
$check(str_contains($view,'They are not current provider state and do not prove that an uncertain request completed.'),'visible guidance distinguishes ledger counts from provider state');
$check(str_contains($view,'foreach($history as $historyIndex=>$row)'),'history rows retain order and receive stable page-local identities');
$check(str_contains($view,"'provider-operation-history-entry-'.(int)\$historyIndex"),'history heading IDs derive only from bounded loop position');
$check(str_contains($view,$articleLabel)&&str_contains($view,$articleTitle),'each repeated history article is named by its heading');
foreach(['idempotency_key','claimed_at','attempts','provider_code','external_id','result_message','reconciled_outcome'] as $field){
    $check(str_contains($view,'$row[\''.$field.'\']'),"retained {$field} evidence remains rendered");
}
$check(str_contains($view,"in_array(\$row['status'],['uncertain','accepted_pending'],true)"),'uncertain and accepted-pending review boundary remains unchanged');
$check(str_contains($view,'The request is never retried automatically'),'non-retry warning remains visible');
$check(str_contains($view,'name="action" value="provider_operations_reconcile"'),'existing explicit reconciliation action remains installed');
$check(!str_contains($summary,'<form')&&!str_contains($summary,'name="action"')&&!str_contains($summary,'current_password'),'read-only status summary contains no operation or credential form');
$check(preg_match('/\b(?:curl_exec|stream_socket_client|provider_execute|shell_exec|ssh2_connect)\s*\(/',$view)===0,'view contains no provider transport shell or SSH execution');

echo json_encode([
    'status'=>'passed',
    'checks'=>count($checks),
    'test'=>basename(__FILE__),
],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";

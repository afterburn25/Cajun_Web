<?php
declare(strict_types=1);
require __DIR__.'/software_plan_switch_contract.php';
require dirname(__DIR__).'/foundation/software/PlanSwitchStore.php';

use CajunWebPro\Foundation\Software\PlanSwitch;
use CajunWebPro\Foundation\Software\PlanSwitchReplay;
use CajunWebPro\Foundation\Software\PlanSwitchStore;

if (getenv('CWP_TEST_DATABASE') !== 'cwp_test' || getenv('CWP_TEST_HOST') !== '127.0.0.1'
    || getenv('CWP_TEST_USER') !== 'cwp_test' || !ctype_digit((string)getenv('CWP_TEST_PORT'))) {
    throw new RuntimeException('Disposable local test database required.');
}
function storage_connection(): PDO {
    return new PDO('mysql:host=127.0.0.1;port='.getenv('CWP_TEST_PORT').';dbname=cwp_test;charset=utf8mb4',
        'cwp_test',(string)getenv('CWP_TEST_PASSWORD'),[
            PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,
        ]);
}
$count=0;
function storage_ok(string $name,bool $ok): void {
    global $count;
    if(!$ok)throw new RuntimeException('FAIL '.$name);
    $count++;echo 'PASS '.$name.PHP_EOL;
}
function storage_refuses(callable $fn): bool {
    try{$fn();return false;}
    catch(InvalidArgumentException|LogicException|RuntimeException|JsonException){return true;}
}
function storage_snapshot(?PlanSwitch $switch): ?array {
    return $switch===null?null:PlanSwitchReplay::snapshot($switch);
}

$db=storage_connection();$other=storage_connection();
$prefix='psstci_';$table=chr(96).$prefix.'software_plan_switches'.chr(96);
$store=new PlanSwitchStore($db,$prefix);
$second=new PlanSwitchStore($other,$prefix);
$present=$db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
$present->execute([$prefix.'software_plan_switches']);
if((int)$present->fetchColumn()!==0)throw new RuntimeException('Test table must start absent.');
if(!defined('CWP_BOOT'))define('CWP_BOOT',true);
require dirname(__DIR__).'/site/database/schema/software_plan_switch_validate.php';
storage_ok('Missing schema is identified',software_plan_switch_schema_status($db,$prefix)==='absent');
storage_ok('Fresh preparation creates new storage',software_plan_switch_setup_decision('','','absent',null)==='create');
storage_ok('Interrupted preparation can recreate missing table',software_plan_switch_setup_decision('','1','absent',null)==='create');
storage_ok('Established missing table refuses setup',storage_refuses(fn()=>software_plan_switch_setup_decision('1','','absent',null)));
storage_ok('Unknown setup version refused',storage_refuses(fn()=>software_plan_switch_setup_decision('2','','absent',null)));
$db->exec($store->schema());
try {
    storage_ok('Catalog identity lookup requires a transaction',storage_refuses(fn()=>$store->referencesProduct(101,'OTHER')));
    $db->beginTransaction();
    try{
        for($n=0;$n<32;$n++)$store->create(ps_quote(sprintf('page-one-%03d',$n)));
        $last=PlanSwitch::quote('page-two-001',19,ps_source(),
            array_replace(ps_target(),['product_id'=>303,'sku'=>'SOFTWARE-ARCHIVED-YEAR']),
            ps_policy(),'owner:7','2027-01-01T00:00:00Z');
        $store->create($last);
        $last->decline(19,$last->quoteHash(),'2027-01-02T00:00:00Z');
        $store->append(1,$last);
        storage_ok('Catalog protects a quoted source product',$store->referencesProduct(101,'OTHER'));
        storage_ok('Terminal target ID on second page is protected',$store->referencesProduct(303,'OTHER'));
        storage_ok('Terminal target SKU on second page is protected',$store->referencesProduct(304,'SOFTWARE-ARCHIVED-YEAR'));
        storage_ok('A similar SKU without history stays independent',!$store->referencesProduct(304,'SOFTWARE-ARCHIVED-YEAR-2'));
    }finally{if($db->inTransaction())$db->rollBack();}
    storage_ok('Exact created schema accepted',software_plan_switch_schema_status($db,$prefix)==='valid');
    storage_ok('Unmarked table is not adopted',storage_refuses(fn()=>software_plan_switch_setup_decision('','','valid',0)));
    storage_ok('Marked empty interrupted table can resume',software_plan_switch_setup_decision('','1','valid',0)==='resume');
    storage_ok('Populated interrupted table is not adopted',storage_refuses(fn()=>software_plan_switch_setup_decision('','1','valid',1)));
    storage_ok('Established populated storage is preserved',software_plan_switch_setup_decision('1','','valid',1)==='ready');
    storage_ok('Established pending marker is inconsistent',storage_refuses(fn()=>software_plan_switch_setup_decision('1','1','valid',0)));
    storage_ok('Unknown schema refused even with pending marker',storage_refuses(fn()=>software_plan_switch_setup_decision('','1','invalid',null)));
    $db->exec('ALTER TABLE '.$table.' ADD COLUMN unexpected INT NULL');
    storage_ok('Unexpected schema column refused',software_plan_switch_schema_status($db,$prefix)==='invalid');
    $db->exec('ALTER TABLE '.$table.' DROP COLUMN unexpected');
    $db->exec('ALTER TABLE '.$table.' MODIFY revision INT NOT NULL');
    storage_ok('Signed revision refused',software_plan_switch_schema_status($db,$prefix)==='invalid');
    $db->exec('ALTER TABLE '.$table.' MODIFY revision INT UNSIGNED NOT NULL');
    $db->exec('ALTER TABLE '.$table.' DROP INDEX client_lookup');
    storage_ok('Missing customer lookup index refused',software_plan_switch_schema_status($db,$prefix)==='invalid');
    $db->exec('ALTER TABLE '.$table.' ADD INDEX client_lookup(client_id,switch_id)');
    $db->exec('ALTER TABLE '.$table.' ADD UNIQUE INDEX unexpected_unique(client_id)');
    storage_ok('Unexpected unique index refused',software_plan_switch_schema_status($db,$prefix)==='invalid');
    $db->exec('ALTER TABLE '.$table.' DROP INDEX unexpected_unique');
    storage_ok('Restored schema passes inspection',software_plan_switch_schema_status($db,$prefix)==='valid');

    $quote=ps_quote('storage-0001');
    $id=$quote->id;$hash=$quote->quoteHash();
    storage_ok('Missing record returns null',$store->load($id,19)===null);
    storage_ok('Create exact initial quote',$store->create($quote)===1);
    storage_ok('Reopen via independent connection',storage_snapshot($second->load($id,19))===storage_snapshot($quote));
    storage_ok('Another customer cannot load this record',$second->load($id,20)===null);
    storage_ok('Duplicate create refused',storage_refuses(fn()=>$store->create($quote)));
    $winner=$store->load($id,19);$stale=$second->load($id,19);
    $winner->accept(19,$hash,'2027-01-02T00:00:00Z');
    $stale->decline(19,$hash,'2027-01-02T00:00:00Z');
    storage_ok('Persist consent at revision two',$store->append(1,$winner)===2);
    storage_ok('Competing stale decision refused',storage_refuses(fn()=>$second->append(1,$stale)));
    storage_ok('Stale attempt leaves winner unchanged',storage_snapshot($second->load($id,19))===storage_snapshot($winner));
    $skip=$store->load($id,19);
    $skip->beginPayment('gateway:synthetic','2027-01-03T00:00:00Z');
    $skip->recordPayment('unknown',hash('sha256','uncertain'),'gateway:synthetic','2027-01-03T00:00:01Z');
    storage_ok('Multi-event append refused',storage_refuses(fn()=>$store->append(2,$skip)));
    $winner->beginPayment('gateway:synthetic','2027-01-03T00:00:00Z');
    storage_ok('Persist pending payment',$store->append(2,$winner)===3);
    $winner->recordPayment('unknown',hash('sha256','uncertain'),'gateway:synthetic','2027-01-03T00:00:01Z');
    storage_ok('Persist unknown payment',$store->append(3,$winner)===4);
    $recovered=$second->load($id,19);
    storage_ok('Restart retains exact unknown evidence',storage_snapshot($recovered)===storage_snapshot($winner));
    storage_ok('Recovered uncertainty blocks retry',storage_refuses(fn()=>$recovered->beginPayment('gateway:synthetic','2027-01-04T00:00:00Z')));
    $recovered->resolvePayment(true,hash('sha256','independent result'),'reviewer:8','2027-01-04T00:00:00Z');
    $other->beginTransaction();
    storage_ok('Append participates in enclosing transaction',$second->append(4,$recovered)===5);
    $other->rollBack();
    storage_ok('Rollback preserves uncertain state',storage_snapshot($store->load($id,19))===storage_snapshot($winner));
    storage_ok('Deliberate append after rollback persists readback',$second->append(4,$recovered)===5);
    $recovered->apply(hash('sha256','synthetic execution evidence'),'owner:7','2027-01-15T00:00:00Z');
    storage_ok('Persist applied history',$second->append(5,$recovered)===6);
    storage_ok('Applied history recoverable',storage_snapshot($store->load($id,19))===storage_snapshot($recovered));
    $db->prepare('UPDATE '.$table.' SET history_hash=? WHERE switch_id=?')->execute([str_repeat('0',64),$id]);
    storage_ok('Corrupted checkpoint refused',storage_refuses(fn()=>$store->load($id,19)));
    $db->prepare('UPDATE '.$table.' SET history_hash=? WHERE switch_id=?')->execute([PlanSwitchReplay::snapshot($recovered)['checkpoint']['history_hash'],$id]);
    storage_ok('Exact restoration restores history',storage_snapshot($store->load($id,19))===storage_snapshot($recovered));
    // A repeatable-read transaction deliberately retains a prior snapshot while
    // another connection commits. The losing append reaches the SQL revision
    // fence rather than merely being refused by the preliminary read.
    $race=ps_quote('storage-race-0001');$store->create($race);
    $other->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $other->beginTransaction();
    try {
        $loser=$second->load($race->id,19);
        $loser->decline(19,$race->quoteHash(),'2027-01-02T00:00:00Z');
        $race->accept(19,$race->quoteHash(),'2027-01-02T00:00:00Z');
        storage_ok('Concurrent connection commits winning decision',$store->append(1,$race)===2);
        storage_ok('Open snapshot retains original revision',count($second->load($race->id,19)->history())===1);
        $refusal=null;
        try{$second->append(1,$loser);}catch(RuntimeException $e){$refusal=$e;}
        storage_ok('Stale transaction loses SQL revision fence',$refusal!==null
            && get_class($refusal)===RuntimeException::class
            && $refusal->getMessage()==='Plan switch history changed; reload and review.');
        $other->commit();
    } finally {if($other->inTransaction())$other->rollBack();}
    storage_ok('Stale transaction commit cannot change winning record',
        storage_snapshot($second->load($race->id,19))===storage_snapshot($race));
    // Exercise the opposite case: a rolled-back update must not consume the
    // revision or prevent the independently prepared competing decision.
    $rollback=ps_quote('storage-race-0002');$store->create($rollback);
    $alternate=$second->load($rollback->id,19);
    $alternate->decline(19,$rollback->quoteHash(),'2027-01-02T00:00:00Z');
    $rollback->accept(19,$rollback->quoteHash(),'2027-01-02T00:00:00Z');
    $db->beginTransaction();
    try {
        storage_ok('Uncommitted writer advances within transaction',$store->append(1,$rollback)===2);
        storage_ok('Independent connection does not see uncommitted decision',
            $second->load($rollback->id,19)->state()===PlanSwitch::QUOTED);
        $db->rollBack();
    } finally {if($db->inTransaction())$db->rollBack();}
    storage_ok('Rollback leaves revision available to competing writer',$second->append(1,$alternate)===2);
    storage_ok('Committed alternate has exact decision history',
        storage_snapshot($store->load($rollback->id,19))===storage_snapshot($alternate));
    storage_ok('Switch identities remain case sensitive',$store->load(strtoupper($rollback->id),19)===null);
    $db->prepare('UPDATE '.$table.' SET revision=1 WHERE switch_id=?')->execute([$id]);
    storage_ok('Corrupted revision refused',storage_refuses(fn()=>$store->load($id,19)));
} finally {
    if($other->inTransaction())$other->rollBack();
    if($db->inTransaction())$db->rollBack();
    $db->exec('DROP TABLE '.$table);
}
echo 'Software plan switch storage: PASS '.$count.' checks'.PHP_EOL;

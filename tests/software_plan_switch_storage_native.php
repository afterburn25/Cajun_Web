<?php
declare(strict_types=1);

require dirname(__DIR__).'/foundation/software/PlanSwitch.php';

use CajunWebPro\Foundation\Software\PlanSwitch;
use CajunWebPro\Foundation\Software\PlanSwitchStore;

$dsn=getenv('CWP_SWITCH_TEST_DSN');
if (!$dsn || !str_starts_with($dsn,'mysql:')) {
    fwrite(STDERR,"Set CWP_SWITCH_TEST_DSN to a disposable MySQL/MariaDB database.\n");
    exit(2);
}
$pdo=new PDO($dsn,getenv('CWP_SWITCH_TEST_USER')?:'',getenv('CWP_SWITCH_TEST_PASS')?:'',[
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,
]);
$prefix='switchtest_'.bin2hex(random_bytes(6)).'_';
$store=new PlanSwitchStore($pdo,$prefix);
$quotes=$prefix.'software_switch_quotes';
$events=$prefix.'software_switch_events';
$checks=0;
function store_ok(string $label,bool $ok):void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    $checks++;
    echo "PASS $label\n";
}
function store_refused(callable $fn):bool {
    try {$fn();return false;} catch (InvalidArgumentException|LogicException|PDOException) {return true;}
}
function store_quote(string $id,int $client=19,int $license=71):PlanSwitch {
    return PlanSwitch::quote($id,$client,[
        'license_id'=>$license,'product_id'=>101,'sku'=>'SOFTWARE-EXAMPLE-MONTH',
        'cadence'=>'month','paid_through'=>'2027-02-01T00:00:00Z','perpetual'=>false,
    ],[
        'product_id'=>102,'sku'=>'SOFTWARE-EXAMPLE-YEAR','cadence'=>'year',
        'policy_revision'=>4,'amount_cents'=>12900,'currency'=>'USD',
    ],[
        'effective_at'=>'2027-01-15T00:00:00Z','overlap_until'=>'2027-02-01T00:00:00Z',
        'proration'=>'none','proration_charge_cents'=>0,'credit_cents'=>0,
        'policy_hash'=>hash('sha256','synthetic policy'),'retain_source_access'=>true,
    ],'owner:7','2027-01-01T00:00:00Z');
}
$created=[];
try {
    foreach ($store->schemaStatements() as $i=>$sql) {
        $pdo->exec($sql);
        $created[]=$i===0?$quotes:$events;
    }
    $q=store_quote('switch-test-0001');
    $store->create($q);
    store_ok('Initial quote round trips',$store->load($q->id,19)->persistenceSnapshot()===$q->persistenceSnapshot());
    store_ok('Wrong client refused',store_refused(fn()=>$store->load($q->id,20)));
    store_ok('Duplicate ID refused',store_refused(fn()=>$store->create($q)));
    store_ok('Second active predecessor refused',store_refused(fn()=>$store->create(store_quote('switch-test-0002'))));
    store_ok('Cross-client duplicate predecessor refused',store_refused(fn()=>$store->create(store_quote('switch-test-0003',20))));
    $first=$store->load($q->id,19);
    $stale=$store->load($q->id,19);
    $first->accept(19,$first->quoteHash(),'2027-01-02T00:00:00Z');
    $store->append($first,19,1);
    $stale->decline(19,$stale->quoteHash(),'2027-01-02T00:00:00Z');
    store_ok('Stale writer refused',store_refused(fn()=>$store->append($stale,19,1)));
    store_ok('Wrong-client writer refused',store_refused(fn()=>$store->append($first,20,1)));
    store_ok('Failed writes preserve accepted state',$store->load($q->id,19)->state()===PlanSwitch::ACCEPTED);
    $first->beginPayment('gateway','2027-01-03T00:00:00Z')
        ->recordPayment('unknown',hash('sha256','unknown'),'gateway','2027-01-03T00:00:01Z');
    store_ok('Multiple events cannot be appended together',store_refused(fn()=>$store->append($first,19,2)));
    $one=$store->load($q->id,19);
    $one->beginPayment('gateway','2027-01-03T00:00:00Z');$store->append($one,19,2);
    $one->recordPayment('unknown',hash('sha256','unknown'),'gateway','2027-01-03T00:00:01Z');$store->append($one,19,3);
    store_ok('Unknown payment retains active lock',store_refused(fn()=>$store->create(store_quote('switch-test-0004'))));
    $one=$store->load($q->id,19);
    store_ok('Unknown state restored',$one->state()===PlanSwitch::PAYMENT_REVIEW);
    $one->resolvePayment(false,hash('sha256','readback'),'reviewer:9','2027-01-04T00:00:00Z');$store->append($one,19,4);
    $one->cancel('owner:7','2027-01-05T00:00:00Z');$store->append($one,19,5);
    store_ok('Terminal cancellation retained',$store->load($q->id,19)->persistenceSnapshot()===$one->persistenceSnapshot());
    $next=store_quote('switch-test-0005');$store->create($next);
    store_ok('Terminal switch releases predecessor slot',$store->load($next->id,19)->state()===PlanSwitch::QUOTED);
    $pdo->beginTransaction();
    store_ok('Caller-owned transaction refused',store_refused(fn()=>$store->load($q->id,19))&&$pdo->inTransaction());
    $pdo->rollBack();
    // Force late event insertion failure using a disposable fixture trigger.
    $trigger=$prefix.'reject_event';
    $pdo->exec("CREATE TRIGGER $trigger BEFORE INSERT ON $events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='synthetic event rejection'");
    try {
        $other=store_quote('switch-test-0006',19,72);
        store_ok('Late insert failure refused',store_refused(fn()=>$store->create($other)));
        $stmt=$pdo->prepare("SELECT COUNT(*) FROM $quotes WHERE switch_id=?");$stmt->execute([$other->id]);
        store_ok('Late failure rolls back quote',(int)$stmt->fetchColumn()===0);
        $next->accept(19,$next->quoteHash(),'2027-01-02T00:00:00Z');
        store_ok('Late append failure refused',store_refused(fn()=>$store->append($next,19,1)));
        store_ok('Late append rollback leaves quote unchanged',$store->load($next->id,19)->state()===PlanSwitch::QUOTED);
    } finally {$pdo->exec("DROP TRIGGER $trigger");}
    $stmt=$pdo->prepare("UPDATE $events SET event_json=? WHERE switch_id=? AND revision=1");
    $stmt->execute(['{}',$q->id]);
    store_ok('Corrupted independent event ledger refused',store_refused(fn()=>$store->load($q->id,19)));
    echo "Plan switch storage native: PASS $checks checks\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    foreach (array_reverse($created) as $table) $pdo->exec("DROP TABLE $table");
}

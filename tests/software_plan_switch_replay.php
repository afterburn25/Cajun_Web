<?php
declare(strict_types=1);
require __DIR__.'/software_plan_switch_contract.php';
require dirname(__DIR__).'/foundation/software/PlanSwitchReplay.php';

use CajunWebPro\Foundation\Software\PlanSwitch;
use CajunWebPro\Foundation\Software\PlanSwitchReplay;

$count = 0;
function replay_ok(string $name, bool $condition): void {
    global $count;
    if (!$condition) { throw new RuntimeException('FAIL '.$name); }
    $count++;
}
function restore_snapshot(array $snapshot): PlanSwitch {
    return PlanSwitchReplay::restore($snapshot['quote'], $snapshot['history'], $snapshot['checkpoint']);
}
function replay_refuses(array $snapshot): bool {
    try { restore_snapshot($snapshot); return false; }
    catch (InvalidArgumentException | LogicException $e) { return true; }
}
function replay_rehash(array $snapshot): array {
    $snapshot['checkpoint']['history_hash'] = hash('sha256',json_encode($snapshot['history'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
    return $snapshot;
}
function replay_roundtrip(PlanSwitch $switch): bool {
    $snapshot = PlanSwitchReplay::snapshot($switch);
    $roundtrip = restore_snapshot(json_decode(json_encode($snapshot,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR));
    return PlanSwitchReplay::snapshot($roundtrip) === $snapshot
        && $roundtrip->consent() === $switch->consent()
        && $roundtrip->paymentEvidence() === $switch->paymentEvidence()
        && $roundtrip->executionEvidence() === $switch->executionEvidence();
}

$switch = ps_quote('replay-0001');
$hash = $switch->quoteHash();
replay_ok('Quoted roundtrip',replay_roundtrip($switch));
$switch->accept(19,$hash,'2027-01-02T00:00:00Z');
replay_ok('Accepted roundtrip',replay_roundtrip($switch));
$switch->beginPayment('gateway:synthetic','2027-01-03T00:00:00Z');
replay_ok('Pending roundtrip',replay_roundtrip($switch));
$switch->recordPayment('unknown',hash('sha256','unknown'),'gateway:synthetic','2027-01-03T00:00:01Z');
replay_ok('Review roundtrip',replay_roundtrip($switch));
$switch->resolvePayment(false,hash('sha256','unpaid'),'reviewer:8','2027-01-04T00:00:00Z');
replay_ok('Resolved unpaid roundtrip',replay_roundtrip($switch));
$switch->beginPayment('gateway:synthetic','2027-01-05T00:00:00Z');
$switch->recordPayment('unknown',hash('sha256','second unknown'),'gateway:synthetic','2027-01-05T00:00:01Z');
$switch->resolvePayment(true,hash('sha256','confirmed'),'reviewer:8','2027-01-06T00:00:00Z');
replay_ok('Resolved paid roundtrip',replay_roundtrip($switch));
$switch->apply(hash('sha256','execution'),'owner:7','2027-01-15T00:00:00Z');
replay_ok('Applied roundtrip',replay_roundtrip($switch));

$snapshot = PlanSwitchReplay::snapshot($switch);
$bad = $snapshot; array_pop($bad['history']);
replay_ok('Truncated history rejected',replay_refuses($bad));
$bad = $snapshot; $bad['quote']['client_id'] = 20;
replay_ok('Altered quote identity rejected',replay_refuses($bad));
$bad = $snapshot; $bad['history'][1]['actor'] = 'client:20';
replay_ok('Altered consent actor rejected even with recalculated history hash',replay_refuses(replay_rehash($bad)));
$bad = $snapshot; $bad['history'][2]['state'] = 'paid';
replay_ok('Invented state rejected even with recalculated history hash',replay_refuses(replay_rehash($bad)));
$bad = $snapshot; $bad['history'][3]['action'] = 'unknown-action';
replay_ok('Unknown action rejected even with recalculated history hash',replay_refuses(replay_rehash($bad)));
$bad = $snapshot; $bad['history'][2]['at'] = '2027-01-01T00:00:00Z';
replay_ok('Backdated transition rejected even with recalculated history hash',replay_refuses(replay_rehash($bad)));
$bad = $snapshot; $bad['checkpoint']['state'] = 'quoted';
replay_ok('Wrong checkpoint state rejected',replay_refuses($bad));

$declined = ps_quote('replay-0002');
$declined->decline(19,$declined->quoteHash(),'2027-01-02T00:00:00Z');
replay_ok('Declined roundtrip',replay_roundtrip($declined));
$cancelled = ps_quote('replay-0003');
$cancelled->cancel('owner:7','2027-01-02T00:00:00Z');
replay_ok('Cancelled roundtrip',replay_roundtrip($cancelled));
$refused = ps_quote('replay-0004');
$refused->accept(19,$refused->quoteHash(),'2027-01-02T00:00:00Z');
$refused->beginPayment('gateway:synthetic','2027-01-03T00:00:00Z');
$refused->recordPayment('refused',hash('sha256','refused'),'gateway:synthetic','2027-01-03T00:00:01Z');
replay_ok('Refused roundtrip',replay_roundtrip($refused));
$heldPolicy = ps_policy(); $heldPolicy['proration'] = 'none'; $heldPolicy['credit_cents'] = 0;
$held = PlanSwitch::quote('replay-held-0001',19,ps_source(),ps_target(),$heldPolicy,'owner:7','2027-01-01T00:00:00Z');
$held->accept(19,$held->quoteHash(),'2027-01-02T00:00:00Z');
$held->reservePayment(hash('sha256','review'),'owner:7','2027-01-03T00:00:00Z');
$attempt = $held->paymentReservation()['attempt_id'];
$held->claimPaymentDispatch($attempt,'owner:7','2027-01-03T00:00:01Z');
$held->holdPaymentBilling($attempt,'owner:7','2027-01-03T00:00:02Z');
$heldSnapshot = PlanSwitchReplay::snapshot($held);
replay_ok('Held billing roundtrip',replay_roundtrip($held)
    && restore_snapshot($heldSnapshot)->paymentBillingIntent() === $held->paymentBillingIntent());
$bad = $heldSnapshot; $bad['history'][4]['evidence'] = str_repeat('0',64);
replay_ok('Forged billing hash rejected even with recalculated history hash',replay_refuses(replay_rehash($bad)));
$bad = $heldSnapshot; $bad['history'][4]['actor'] = 'owner:8';
replay_ok('Forged billing actor rejected even with recalculated history hash',replay_refuses(replay_rehash($bad)));
$bad = $heldSnapshot; $bad['history'][4]['at'] = '2027-01-15T00:00:00Z';
replay_ok('Expired billing hold rejected even with recalculated history hash',replay_refuses(replay_rehash($bad)));
$bad = $heldSnapshot; array_splice($bad['history'],3,1);
replay_ok('Billing hold without dispatch claim rejected',replay_refuses(replay_rehash($bad)));
$held->bindHeldInvoice($attempt,'owner:7','2027-01-03T00:00:03Z');
$invoiceSnapshot=PlanSwitchReplay::snapshot($held);
replay_ok('Held invoice roundtrip uses the immutable invoice document', replay_roundtrip($held)
    && restore_snapshot($invoiceSnapshot)->paymentHeldInvoice()===$held->paymentHeldInvoice());
$bad=$invoiceSnapshot;$bad['history'][5]['evidence']=str_repeat('0',64);
replay_ok('Forged invoice digest rejected with recalculated history hash',replay_refuses(replay_rehash($bad)));
$bad=$invoiceSnapshot;$bad['history'][5]['actor']='owner:8';
replay_ok('Forged invoice actor rejected with recalculated history hash',replay_refuses(replay_rehash($bad)));
$bad=$invoiceSnapshot;array_splice($bad['history'],4,1);
replay_ok('Invoice binding without held intent rejected',replay_refuses(replay_rehash($bad)));
$held->bindSandboxReadback($attempt,hash('sha256','synthetic merchant'),1,'owner:7','2027-01-03T00:00:04Z');
$sandboxSnapshot=PlanSwitchReplay::snapshot($held);
replay_ok('Sandbox binding roundtrip retains exact invoice account and reference',replay_roundtrip($held)
    &&restore_snapshot($sandboxSnapshot)->paymentSandboxBinding()===$held->paymentSandboxBinding());
$bad=$sandboxSnapshot;$payload=json_decode($bad['history'][6]['evidence'],true,16,JSON_THROW_ON_ERROR);
$payload['merchant_reference']='PSdifferent';$bad['history'][6]['evidence']=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
replay_ok('Forged sandbox merchant reference rejected with recalculated history hash',replay_refuses(replay_rehash($bad)));
replay_ok('Sandbox proof cannot mark payment paid',ps_refuses(fn()=>$held->recordPayment('paid',hash('sha256','sandbox proof'),'gateway:synthetic','2027-01-03T00:00:05Z')));
$held->recordPayment('unknown',hash('sha256','sandbox uncertain'),'gateway:synthetic','2027-01-03T00:00:05Z');
replay_ok('Sandbox proof cannot resolve uncertain payment as paid',ps_refuses(fn()=>$held->resolvePayment(true,hash('sha256','sandbox proof'),'reviewer:8','2027-01-03T00:00:06Z')));
echo 'Software plan switch history replay: PASS '.$count." checks\n";

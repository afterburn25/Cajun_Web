<?php
declare(strict_types=1);

/**
 * Independent transition regression extension. Uses the original contract fixture
 * unchanged. No database, gateway, production state, or commercial policy changes.
 * Run: php tests/software_plan_switch_transition_regression.php
 */
require __DIR__.'/software_plan_switch_contract.php';

use CajunWebPro\Foundation\Software\PlanSwitch;

$baseline = $passed;
function ps_transition_snapshot(PlanSwitch $switch): array {
    return [$switch->state(), $switch->quoteHash(), $switch->consent(),
        $switch->paymentEvidence(), $switch->executionEvidence(), $switch->history()];
}
function ps_reject_unchanged(string $name, PlanSwitch $switch, callable $attempt): void {
    $before = ps_transition_snapshot($switch);
    ps_ok($name, ps_refuses($attempt) && ps_transition_snapshot($switch) === $before);
}

$switch = ps_quote('regression-0001');
$hash = $switch->quoteHash();
ps_reject_unchanged('Wrong-client decline leaves quote untouched', $switch,
    fn() => $switch->decline(20, $hash, '2027-01-02T00:00:00Z'));
ps_reject_unchanged('Wrong-hash decline leaves quote untouched', $switch,
    fn() => $switch->decline(19, str_repeat('0',64), '2027-01-02T00:00:00Z'));
$switch->accept(19, $hash, '2027-01-02T00:00:00Z');
ps_reject_unchanged('Unattributed payment start preserves accepted consent', $switch,
    fn() => $switch->beginPayment(' ', '2027-01-03T00:00:00Z'));
$switch->beginPayment('gateway:synthetic', '2027-01-03T00:00:00Z');
ps_reject_unchanged('Pending payment cannot be cancelled', $switch,
    fn() => $switch->cancel('owner:7','2027-01-03T00:00:01Z'));
ps_reject_unchanged('Pending payment cannot start a second attempt', $switch,
    fn() => $switch->beginPayment('gateway:synthetic','2027-01-03T00:00:01Z'));
ps_reject_unchanged('Unrecognized payment outcome leaves history untouched', $switch,
    fn() => $switch->recordPayment('other',hash('sha256','synthetic'),'gateway:synthetic','2027-01-03T00:00:01Z'));
$unknown = hash('sha256','synthetic uncertain result');
$switch->recordPayment('unknown',$unknown,'gateway:synthetic','2027-01-03T00:00:01Z');
ps_reject_unchanged('Review rejects malformed readback evidence without mutation', $switch,
    fn() => $switch->resolvePayment(true,'not-a-hash','reviewer:8','2027-01-04T00:00:00Z'));
ps_reject_unchanged('Review rejects backdated readback without mutation', $switch,
    fn() => $switch->resolvePayment(true,hash('sha256','synthetic readback'),'reviewer:8','2027-01-02T00:00:00Z'));
$readback = hash('sha256','synthetic independently confirmed payment');
$switch->resolvePayment(true,$readback,'reviewer:8','2027-01-04T00:00:00Z');
ps_ok('Confirmed payment after review reaches paid without another attempt',
    $switch->state() === PlanSwitch::PAID
    && $switch->paymentEvidence() === ['outcome'=>'paid-after-review','sha256'=>$readback,'at'=>'2027-01-04T00:00:00Z']
    && count(array_filter($switch->history(),fn($event)=>$event['action']==='begin-payment')) === 1);
ps_reject_unchanged('Paid-after-review cannot start a second payment', $switch,
    fn() => $switch->beginPayment('gateway:synthetic','2027-01-05T00:00:00Z'));
ps_reject_unchanged('Paid-after-review rejects invalid execution evidence', $switch,
    fn() => $switch->apply('bad-hash','owner:7','2027-01-15T00:00:00Z'));
$execution = hash('sha256','synthetic grant proof');
$switch->apply($execution,'owner:7','2027-01-15T00:00:00Z');
ps_ok('Successful review and cutover preserve exact prior evidence and consent',
    $switch->state() === PlanSwitch::APPLIED && $switch->quoteHash() === $hash
    && $switch->consent()['quote_hash'] === $hash
    && $switch->history()[3]['evidence'] === $unknown
    && $switch->history()[4]['evidence'] === $readback
    && $switch->executionEvidence()['sha256'] === $execution);
ps_reject_unchanged('Applied plan cannot repeat cutover', $switch,
    fn() => $switch->apply($execution,'owner:7','2027-01-15T00:00:01Z'));

$refused = ps_quote('regression-0002');
$refused->accept(19,$refused->quoteHash(),'2027-01-02T00:00:00Z');
$refused->beginPayment('gateway:synthetic','2027-01-03T00:00:00Z');
$refused->recordPayment('refused',hash('sha256','synthetic refusal'),'gateway:synthetic','2027-01-03T00:00:01Z');
ps_ok('Explicit payment refusal remains terminal', $refused->state() === PlanSwitch::PAYMENT_REFUSED);
ps_reject_unchanged('Refused payment cannot restart', $refused,
    fn() => $refused->beginPayment('gateway:synthetic','2027-01-04T00:00:00Z'));
ps_reject_unchanged('Refused payment cannot grant target', $refused,
    fn() => $refused->apply($execution,'owner:7','2027-01-15T00:00:00Z'));
ps_reject_unchanged('Refused payment cannot be treated as unknown', $refused,
    fn() => $refused->resolvePayment(true,$readback,'reviewer:8','2027-01-04T00:00:00Z'));

echo 'Software plan switch transition extension: PASS '.($passed-$baseline)." checks\n";

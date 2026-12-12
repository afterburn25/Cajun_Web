<?php
declare(strict_types=1);

require dirname(__DIR__).'/foundation/software/PlanSwitch.php';

use CajunWebPro\Foundation\Software\PlanSwitch;

$passed=0;
function ps_ok(string $name,bool $condition):void{
    global $passed;
    if(!$condition)throw new RuntimeException('FAIL '.$name);
    $passed++;echo "PASS {$name}\n";
}
function ps_refuses(callable $action):bool{
    try{$action();return false;}catch(InvalidArgumentException|LogicException){return true;}
}
function ps_source(string $cadence='month'):array{
    return [
        'license_id'=>71,'product_id'=>101,'sku'=>'SOFTWARE-ADULT-CORE-LITE-MONTH',
        'cadence'=>$cadence,'paid_through'=>$cadence==='once'?null:'2027-02-01T00:00:00Z',
        'perpetual'=>$cadence==='once',
    ];
}
function ps_target(string $cadence='year'):array{
    return [
        'product_id'=>102,'sku'=>'SOFTWARE-ADULT-CORE-LITE-YEAR','cadence'=>$cadence,
        'policy_revision'=>4,'amount_cents'=>12900,'currency'=>'USD',
    ];
}
function ps_policy():array{
    return [
        'effective_at'=>'2027-01-15T00:00:00Z','overlap_until'=>'2027-02-01T00:00:00Z',
        'proration'=>'credit','proration_charge_cents'=>0,'credit_cents'=>2500,
        'policy_hash'=>hash('sha256','owner policy revision 4'),'retain_source_access'=>true,
    ];
}
function ps_quote(string $id='switch-0001'):PlanSwitch{
    return PlanSwitch::quote($id,19,ps_source(),ps_target(),ps_policy(),'owner:7','2027-01-01T00:00:00Z');
}

$quote=ps_quote();$hash=$quote->quoteHash();
ps_ok('Quote starts immutable and owner-attributed',$quote->state()===PlanSwitch::QUOTED
    &&preg_match('/^[a-f0-9]{64}$/D',$hash)===1
    &&$quote->history()===[[
        'at'=>'2027-01-01T00:00:00Z','actor'=>'owner:7','action'=>'quote',
        'state'=>PlanSwitch::QUOTED,'evidence'=>$hash,
    ]]);
ps_ok('Different policy bytes produce a different quote identity',(function()use($hash):bool{
    $policy=ps_policy();$policy['credit_cents']=2501;
    return !hash_equals($hash,PlanSwitch::quote('switch-0001',19,ps_source(),ps_target(),$policy,'owner:7','2027-01-01T00:00:00Z')->quoteHash());
})());
ps_ok('Equivalent field order produces the same quote identity',(function()use($hash):bool{
    $source=array_reverse(ps_source(),true);$target=array_reverse(ps_target(),true);$policy=array_reverse(ps_policy(),true);
    return hash_equals($hash,PlanSwitch::quote('switch-0001',19,$source,$target,$policy,'owner:7','2027-01-01T00:00:00Z')->quoteHash());
})());
ps_ok('Consent refuses another client',ps_refuses(fn()=>ps_quote()->accept(20,$hash,'2027-01-02T00:00:00Z')));
ps_ok('Consent refuses another quote hash',ps_refuses(fn()=>ps_quote()->accept(19,str_repeat('0',64),'2027-01-02T00:00:00Z')));
ps_ok('Payment cannot begin before consent',ps_refuses(fn()=>ps_quote()->beginPayment('gateway','2027-01-02T00:00:00Z')));

$quote->accept(19,$hash,'2027-01-02T00:00:00Z');
ps_ok('Exact client consent pins the exact quote',$quote->state()===PlanSwitch::ACCEPTED
    &&$quote->consent()===['client_id'=>19,'quote_hash'=>$hash,'at'=>'2027-01-02T00:00:00Z']);
ps_ok('Accepted quote cannot be accepted twice',ps_refuses(fn()=>$quote->accept(19,$hash,'2027-01-02T00:00:01Z')));
$quote->beginPayment('gateway:authorize-net','2027-01-03T00:00:00Z');
ps_ok('Payment starts only after exact consent',$quote->state()===PlanSwitch::PAYMENT_PENDING);
ps_ok('Payment outcome requires exact evidence hash',ps_refuses(fn()=>$quote->recordPayment('paid','receipt','gateway','2027-01-03T00:00:01Z')));
ps_ok('Payment outcome requires an attributed actor',ps_refuses(fn()=>$quote->recordPayment('paid',hash('sha256','receipt'),' ','2027-01-03T00:00:01Z')));

$unknown=hash('sha256','unknown gateway response');
$quote->recordPayment('unknown',$unknown,'gateway:authorize-net','2027-01-03T00:00:01Z');
ps_ok('Unknown gateway outcome stays in owner review',$quote->state()===PlanSwitch::PAYMENT_REVIEW
    &&$quote->paymentEvidence()['outcome']==='unknown');
ps_ok('Unknown outcome cannot apply or silently retry',ps_refuses(fn()=>$quote->apply(hash('sha256','execution'),'owner:7','2027-01-15T00:00:00Z'))
    &&ps_refuses(fn()=>$quote->beginPayment('gateway','2027-01-04T00:00:00Z')));
$notPaid=hash('sha256','independent not-paid readback');
$quote->resolvePayment(false,$notPaid,'owner:7','2027-01-04T00:00:00Z');
ps_ok('Verified not-paid resolution returns to accepted without retry',$quote->state()===PlanSwitch::ACCEPTED
    &&$quote->paymentEvidence()['outcome']==='not-paid-after-review');
$quote->beginPayment('gateway:authorize-net','2027-01-05T00:00:00Z');
$paid=hash('sha256','verified target payment');
$quote->recordPayment('paid',$paid,'gateway:authorize-net','2027-01-05T00:00:01Z');
ps_ok('Verified target payment is retained before cutover',$quote->state()===PlanSwitch::PAID
    &&$quote->paymentEvidence()['sha256']===$paid);
ps_ok('Paid quote cannot apply before effective instant',ps_refuses(fn()=>$quote->apply(hash('sha256','early'),'owner:7','2027-01-14T23:59:59Z')));
$execution=hash('sha256','target grant plus renewable-state cutover evidence');
$quote->apply($execution,'owner:7','2027-01-15T00:00:00Z');
ps_ok('Exact paid quote applies at its agreed instant',$quote->state()===PlanSwitch::APPLIED
    &&$quote->executionEvidence()===['sha256'=>$execution,'at'=>'2027-01-15T00:00:00Z']);
ps_ok('Applied quote is terminal',ps_refuses(fn()=>$quote->cancel('owner:7','2027-01-16T00:00:00Z')));

$declined=ps_quote('switch-0003');$declined->decline(19,$declined->quoteHash(),'2027-01-02T00:00:00Z');
ps_ok('Customer may decline only the exact quote',$declined->state()===PlanSwitch::DECLINED
    &&ps_refuses(fn()=>$declined->beginPayment('gateway','2027-01-03T00:00:00Z')));
$cancelled=ps_quote('switch-0004');$cancelled->accept(19,$cancelled->quoteHash(),'2027-01-02T00:00:00Z')->cancel('owner:7','2027-01-02T00:00:01Z');
ps_ok('Owner may cancel before payment begins',$cancelled->state()===PlanSwitch::CANCELLED);

$perpetualSource=ps_source('once');
$perpetualSource['sku']='SOFTWARE-ADULT-CORE-LITE-ONCE';
$perpetualPolicy=ps_policy();$perpetualPolicy['overlap_until']=null;
$perpetual=PlanSwitch::quote('switch-0005',19,$perpetualSource,ps_target(),$perpetualPolicy,'owner:7','2027-01-01T00:00:00Z');
ps_ok('Perpetual predecessor is explicitly retained without cutoff',$perpetual->source['perpetual']
    &&$perpetual->policy['retain_source_access']&&$perpetual->policy['overlap_until']===null);
ps_ok('Perpetual predecessor cannot be surrendered',(function()use($perpetualSource,$perpetualPolicy):bool{
    $policy=$perpetualPolicy;$policy['retain_source_access']=false;
    return ps_refuses(fn()=>PlanSwitch::quote('switch-0006',19,$perpetualSource,ps_target(),$policy,'owner:7','2027-01-01T00:00:00Z'));
})());
ps_ok('Perpetual predecessor cannot receive invented paid-through cutoff',(function()use($perpetualSource,$perpetualPolicy):bool{
    $source=$perpetualSource;$source['paid_through']='2027-02-01T00:00:00Z';
    return ps_refuses(fn()=>PlanSwitch::quote('switch-0007',19,$source,ps_target(),$perpetualPolicy,'owner:7','2027-01-01T00:00:00Z'));
})());
ps_ok('Recurring predecessor cannot lose paid-through overlap',(function():bool{
    $policy=ps_policy();$policy['overlap_until']='2027-01-31T23:59:59Z';
    return ps_refuses(fn()=>PlanSwitch::quote('switch-0008',19,ps_source(),ps_target(),$policy,'owner:7','2027-01-01T00:00:00Z'));
})());
ps_ok('Quote requires future effective instant',(function():bool{
    $policy=ps_policy();$policy['effective_at']='2027-01-01T00:00:00Z';
    return ps_refuses(fn()=>PlanSwitch::quote('switch-0009',19,ps_source(),ps_target(),$policy,'owner:7','2027-01-01T00:00:00Z'));
})());
ps_ok('Quote refuses same product variant',(function():bool{
    $target=ps_target();$target['product_id']=101;$target['sku']='SOFTWARE-ADULT-CORE-LITE-MONTH';
    return ps_refuses(fn()=>PlanSwitch::quote('switch-0010',19,ps_source(),$target,ps_policy(),'owner:7','2027-01-01T00:00:00Z'));
})());
ps_ok('No-proration policy requires zero charge and credit',(function():bool{
    $policy=ps_policy();$policy['proration']='none';
    return ps_refuses(fn()=>PlanSwitch::quote('switch-0011',19,ps_source(),ps_target(),$policy,'owner:7','2027-01-01T00:00:00Z'));
})());
ps_ok('Charge policy cannot hide a credit',(function():bool{
    $policy=ps_policy();$policy['proration']='charge';$policy['proration_charge_cents']=500;
    return ps_refuses(fn()=>PlanSwitch::quote('switch-0012',19,ps_source(),ps_target(),$policy,'owner:7','2027-01-01T00:00:00Z'));
})());
ps_ok('Quote refuses unexpected policy fields',(function():bool{
    $policy=ps_policy();$policy['silent_default']='forbidden';
    return ps_refuses(fn()=>PlanSwitch::quote('switch-0013',19,ps_source(),ps_target(),$policy,'owner:7','2027-01-01T00:00:00Z'));
})());
ps_ok('Quote history refuses time reversal',(function():bool{
    $switch=ps_quote('switch-0014');
    return ps_refuses(fn()=>$switch->accept(19,$switch->quoteHash(),'2026-12-31T23:59:59Z'));
})());

// All other quote fields remain identical in these identity checks.
foreach ([
    ['policy','policy_hash',hash('sha256','other owner policy')],
    ['policy','effective_at','2027-01-16T00:00:00Z'],
    ['target','policy_revision',5],
    ['target','amount_cents',12901],
    ['source','paid_through','2027-01-31T00:00:00Z'],
] as [$part,$field,$value]) {
    $fields=['source'=>ps_source(),'target'=>ps_target(),'policy'=>ps_policy()];
    $fields[$part][$field]=$value;
    $changed=PlanSwitch::quote('switch-0001',19,$fields['source'],$fields['target'],$fields['policy'],'owner:7','2027-01-01T00:00:00Z');
    ps_ok('Quote binds '.$part.'.'.$field,!hash_equals($hash,$changed->quoteHash()));
}
foreach (['0069-01-15T00:00:00Z','2027-02-29T00:00:00Z','2027-01-15T24:00:00Z','2027-01-15T00:00:60Z'] as $invalid) {
    $policy=ps_policy();$policy['effective_at']=$invalid;
    ps_ok('Quote rejects invalid or past exact instant '.$invalid,ps_refuses(fn()=>PlanSwitch::quote('switch-0015',19,ps_source(),ps_target(),$policy,'owner:7','2027-01-01T00:00:00Z')));
}
$past=ps_quote('switch-0016');$originalHistory=$past->history();
ps_ok('Low-year consent cannot impersonate future consent',ps_refuses(fn()=>$past->accept(19,$past->quoteHash(),'0069-01-02T00:00:00Z'))
    &&$past->state()===PlanSwitch::QUOTED&&$past->history()===$originalHistory&&$past->consent()===null);
$leap=ps_policy();$leap['effective_at']='2028-02-29T00:00:00Z';$leap['overlap_until']='2028-02-29T00:00:00Z';
ps_ok('Valid leap-day quote preserves exact instant',PlanSwitch::quote('switch-0017',19,ps_source(),ps_target(),$leap,'owner:7','2027-01-01T00:00:00Z')->policy['effective_at']==='2028-02-29T00:00:00Z');

// Persistence replay is a structural guard, not evidence authentication.
function ps_restore(array $s, PlanSwitch $original): PlanSwitch {
    return PlanSwitch::restoreSnapshot($s,$original->id,$original->clientId,count($original->history()),$original->quoteHash());
}
foreach ([$quote,$declined,$cancelled,$perpetual,$past] as $original) {
    $snapshot=$original->persistenceSnapshot();
    $loaded=ps_restore(json_decode(json_encode($snapshot,JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR),$original);
    ps_ok('Snapshot round trip '.$original->state(),$loaded->persistenceSnapshot()===$snapshot
        &&$loaded->consent()===$original->consent()
        &&$loaded->paymentEvidence()===$original->paymentEvidence()
        &&$loaded->executionEvidence()===$original->executionEvidence());
}
$recovery=ps_quote('switch-0018');
$recovery->accept(19,$recovery->quoteHash(),'2027-01-02T00:00:00Z')
    ->beginPayment('gateway','2027-01-03T00:00:00Z')
    ->recordPayment('unknown',hash('sha256','uncertain'),'gateway','2027-01-03T00:00:01Z');
$loaded=ps_restore($recovery->persistenceSnapshot(),$recovery);
ps_ok('Restored unknown payment cannot retry or cut over',$loaded->state()===PlanSwitch::PAYMENT_REVIEW
    &&ps_refuses(fn()=>$loaded->beginPayment('gateway','2027-01-04T00:00:00Z'))
    &&ps_refuses(fn()=>$loaded->apply(hash('sha256','execution'),'owner:7','2027-01-15T00:00:00Z')));
$loaded->resolvePayment(true,hash('sha256','readback'),'reviewer:9','2027-01-04T00:00:00Z');
$paidRestored=ps_restore($loaded->persistenceSnapshot(),$loaded);
ps_ok('Restored reviewed payment retains evidence and may apply at effective time',$paidRestored->paymentEvidence()===$loaded->paymentEvidence()
    &&$paidRestored->apply(hash('sha256','cutover'),'owner:7','2027-01-15T00:00:00Z')->state()===PlanSwitch::APPLIED);
$refusal=ps_quote('switch-0019');
$refusal->accept(19,$refusal->quoteHash(),'2027-01-02T00:00:00Z')->beginPayment('gateway','2027-01-03T00:00:00Z')
    ->recordPayment('refused',hash('sha256','refusal'),'gateway','2027-01-03T00:00:01Z');
ps_ok('Restored refusal remains terminal',ps_refuses(fn()=>ps_restore($refusal->persistenceSnapshot(),$refusal)->beginPayment('gateway','2027-01-04T00:00:00Z')));
$snapshot=$quote->persistenceSnapshot();
foreach ([
    ['schema','unknown'],
    ['id','other-switch'],
    ['client_id',20],
    ['revision',$snapshot['revision']-1],
    ['quote_hash',str_repeat('0',64)],
    ['state',PlanSwitch::PAID],
    ['extra',true],
] as [$field,$value]) {
    $bad=$snapshot;$bad[$field]=$value;
    ps_ok('Snapshot rejects altered '.$field,ps_refuses(fn()=>ps_restore($bad,$quote)));
}
$bad=$snapshot;$bad['policy']['credit_cents']++;
ps_ok('Snapshot rejects altered quote fields',ps_refuses(fn()=>ps_restore($bad,$quote)));
$bad=$snapshot;array_pop($bad['history']);$bad['revision']--;$bad['state']=PlanSwitch::PAID;
ps_ok('Snapshot rejects rollback to truncated history',ps_refuses(fn()=>ps_restore($bad,$quote)));
foreach ([
    [0,'evidence',str_repeat('0',64)],
    [1,'actor','client:20'],
    [1,'at','0069-01-02T00:00:00Z'],
    [1,'evidence',null],
    [2,'action','apply'],
    [2,'evidence',str_repeat('a',64)],
    [3,'state',PlanSwitch::PAID],
    [3,'extra','unexpected'],
] as [$index,$field,$value]) {
    $bad=$snapshot;$bad['history'][$index][$field]=$value;
    ps_ok('Snapshot rejects forged event '.$index.'.'.$field,ps_refuses(fn()=>ps_restore($bad,$quote)));
}
$bad=$snapshot;$bad['history'][1]='not an event';
ps_ok('Snapshot rejects malformed event',ps_refuses(fn()=>ps_restore($bad,$quote)));
$bad=$snapshot;$bad['history']=array_reverse($bad['history']);
ps_ok('Snapshot rejects reordered history',ps_refuses(fn()=>ps_restore($bad,$quote)));
$reordered=$snapshot;$reordered['history']=array_map(fn($event)=>array_reverse($event,true),$snapshot['history']);
ps_ok('Snapshot accepts equivalent JSON object field order',ps_restore($reordered,$quote)->persistenceSnapshot()===$snapshot);

echo 'Software plan switch contract: PASS '.$passed." checks\n";

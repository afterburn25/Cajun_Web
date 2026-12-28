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
$siteQuote=static fn(array $keys)=>PlanSwitch::quote('switch-0001',19,ps_source(),ps_target(),
    ps_policy()+['recurring_sites'=>$keys],'owner:7','2027-01-01T00:00:00Z');
$low=str_repeat('1',64);$high=str_repeat('a',64);
ps_ok('Recurring scope participates in consent',$siteQuote([$low])->quoteHash()!==$hash
    &&$siteQuote([$low])->quoteHash()!==$siteQuote([$high])->quoteHash());
foreach([[],[$high,$low],[$low,$low],['site.example.com'],[2=>$low],array_fill(0,26,$low)] as $n=>$keys){
    ps_ok('Invalid recurring site set refused '.$n,ps_refuses(fn()=>$siteQuote($keys)));
}
$historicalQuote=static fn(array $source)=>PlanSwitch::quote('switch-0001',19,$source,ps_target(),ps_policy(),'owner:7','2027-01-01T00:00:00Z');
$sealedSource=ps_source()+['history_sha256'=>hash('sha256','retained source A')];
$sealedQuote=$historicalQuote($sealedSource);
ps_ok('A receipt-bound quote never reuses a legacy or different predecessor consent',
    $sealedQuote->quoteHash()!==$hash
    &&$sealedQuote->quoteHash()!==$historicalQuote(array_replace($sealedSource,['history_sha256'=>hash('sha256','retained source B')]))->quoteHash());
ps_ok('Receipt-bound source field order is canonical',
    $sealedQuote->quoteHash()===$historicalQuote(array_reverse($sealedSource,true))->quoteHash());
foreach([null,[],str_repeat('A',64),str_repeat('b',63),str_repeat('f',64)."\n"] as $badIndex=>$badDigest){
    ps_ok('Malformed source history refused '.$badIndex,ps_refuses(fn()=>$historicalQuote(ps_source()+['history_sha256'=>$badDigest])));
}
ps_ok('Receipt-bound sources still reject extra fields',ps_refuses(fn()=>$historicalQuote($sealedSource+['merchant'=>'unexpected'])));

ps_ok('Quote starts immutable and owner-attributed',$quote->state()===PlanSwitch::QUOTED
    &&preg_match('/^[a-f0-9]{64}$/D',$hash)===1
    &&$quote->history()===[[
        'at'=>'2027-01-01T00:00:00Z','actor'=>'owner:7','action'=>'quote',
        'state'=>PlanSwitch::QUOTED,'evidence'=>$hash,
    ]]);
ps_ok('Different policy bytes produce a different quote identity',(function()use($hash):bool{
    $policy=ps_policy();$policy['credit_cents']=2501;
    return !hash_equals($hash,PlanSwitch::quote('switch-0002',19,ps_source(),ps_target(),$policy,'owner:7','2027-01-01T00:00:00Z')->quoteHash());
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

echo 'Software plan switch contract: PASS '.$passed." checks\n";

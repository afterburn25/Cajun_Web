<?php
/** Offline subscription lifecycle state-policy tests. */
declare(strict_types=1);
define('CWP_BOOT', true);
require dirname(__DIR__).'/site/app/billing/authorize_net_contract.php';
require dirname(__DIR__).'/site/app/billing/software_subscriptions.php';

function pass(bool $ok,string $name):void{
    if(!$ok)throw new RuntimeException('FAIL '.$name);
    echo 'PASS '.$name.PHP_EOL;
}
pass(software_subscription_event_target('net.authorize.customer.subscription.failed','active')==='payment_failed',
    'Failed subscription records a recoverable payment failure');
pass(software_subscription_event_target('net.authorize.customer.subscription.suspended','active')==='billing_suspended',
    'Suspended gateway subscription records explicit billing suspension');
pass(software_subscription_event_target('net.authorize.customer.subscription.failed','billing_suspended')==='billing_suspended',
    'A later failed event cannot weaken billing suspension');
pass(software_subscription_event_target('net.authorize.customer.subscription.terminated','active')==='review',
    'Terminated subscription requires owner review');
pass(software_subscription_event_target('net.authorize.customer.subscription.cancelled','active')==='cancelled',
    'Cancelled subscription stops future renewals');
pass(software_subscription_event_target('net.authorize.customer.subscription.expired','active')==='cancelled',
    'Expired subscription stops future renewals');
pass(software_subscription_event_target('net.authorize.customer.subscription.cancelled','review')==='review',
    'Review state survives later cancellation event');
pass(software_subscription_event_target('net.authorize.customer.subscription.updated','active')===null,
    'Non-terminal update does not invent local state');

$phase=software_subscription_settlement_phase('payment_failed',true);
pass($phase!==null&&$phase['preserve_status']===false,
    'Verified renewal may recover a failed-payment state');
$phase=software_subscription_settlement_phase('billing_suspended',true);
pass($phase!==null&&$phase['preserve_status']===false,
    'Verified renewal may recover a billing-suspended state');
$phase=software_subscription_settlement_phase('review',true);
pass($phase!==null&&$phase['preserve_status']===true,
    'Dispute/reversal review stays sticky across later payments');

pass(software_subscription_post_payment_status('pending_first_payment',true,false)==='active',
    'First verified payment activates a pending subscription');
pass(software_subscription_post_payment_status('payment_failed',false,false)==='active',
    'Verified renewal clears a failed-payment state');
pass(software_subscription_post_payment_status('billing_suspended',false,false)==='active',
    'Verified renewal clears billing suspension');
pass(software_subscription_post_payment_status('billing_suspended',false,true)==='review',
    'Manual license suspension or revocation keeps renewal in owner review');
pass(software_subscription_post_payment_status('review',false,false)==='review',
    'Dispute/reversal review is never cleared by a payment alone');

pass(software_subscription_access_suspended(['status'=>'payment_failed','billing_access_hold'=>0]),
    'An existing failed-payment state immediately blocks access');
pass(software_subscription_access_suspended(['status'=>'billing_suspended','billing_access_hold'=>'1']),
    'A stored gateway suspension blocks access');
pass(software_subscription_access_suspended(['status'=>'cancelled','billing_access_hold'=>1]),
    'Cancellation cannot lift an existing failed-payment hold');
pass(software_subscription_access_suspended(['status'=>'review','billing_access_hold'=>1]),
    'Review cannot lift an existing failed-payment hold');
pass(!software_subscription_access_suspended(['status'=>'cancelled','billing_access_hold'=>0]),
    'Cancellation of a paid subscription retains paid-through access');
pass(!software_subscription_access_suspended(['status'=>'active','billing_access_hold'=>0]),
    'A verified recovery allows access when the separate license terms permit it');
pass(software_subscription_gateway_time('2026-07-02T12:05:16.1234567Z')==='2026-07-02 12:05:16.123456',
    'Gateway event time is normalized to database precision');
pass(software_subscription_gateway_time('2026-07-02T12:05:16')==='2026-07-02 12:05:16.000000',
    'UTC gateway submission time without a zone is normalized');
pass(software_subscription_gateway_time('2026-02-30T12:00:00Z')===null
    &&software_subscription_gateway_time('2026-07-02T12:05:16-02:00')===null,
    'Invalid dates and non-UTC representations cannot order billing events');
$heldAt=['billing_access_hold_at'=>'2026-07-02 12:00:00.000000'];
pass(!software_subscription_payment_can_clear_hold($heldAt,'2026-07-01 12:00:00.000000')
    &&!software_subscription_payment_can_clear_hold($heldAt,'2026-07-02 12:00:00.000000')
    &&!software_subscription_payment_can_clear_hold($heldAt,null),
    'Older, tied and undated payments cannot clear a dated hold');
pass(software_subscription_payment_can_clear_hold($heldAt,'2026-07-03 12:00:00.000000')
    &&software_subscription_payment_can_clear_hold(['billing_access_hold_at'=>null],null),
    'A newer payment clears a dated hold and undated legacy holds retain supported recovery');

pass(software_subscription_finalized_reconcile_state('active','suspended',false)==='billing_suspended',
    'Gateway suspension moves a finalized local subscription to billing suspension');
pass(software_subscription_finalized_reconcile_state('billing_suspended','suspended',false)==='same',
    'Matching billing-suspended local and gateway states remain linked');
pass(software_subscription_finalized_reconcile_state('billing_suspended','active',false)==='same',
    'Gateway recovery alone does not replace the verified-payment requirement');
pass(software_subscription_finalized_reconcile_state('active','terminated',false)==='review',
    'Gateway termination moves a finalized local subscription to review');
pass(software_subscription_finalized_reconcile_state('active','canceled',false)==='cancelled',
    'Gateway cancellation corrects a stale locally-active subscription');
pass(software_subscription_finalized_reconcile_state('cancelled','active',false)==='review',
    'Locally cancelled but gateway-active subscription requires owner review');
pass(software_subscription_finalized_reconcile_state('sandbox_test','active',true)==='same',
    'Sandbox active profile remains compatible only with sandbox local state');
pass(software_subscription_settlement_phase('sandbox_test',false)===null,
    'Non-production subscription state cannot settle a production charge');

try{
    software_subscription_settlement_phase('pending_first_payment',true);
    throw new RuntimeException('FAIL Pending subscription accepted contradictory receipt history');
}catch(RuntimeException $expected){
    if(str_starts_with($expected->getMessage(),'FAIL '))throw $expected;
    echo 'PASS Pending subscription rejects contradictory receipt history'.PHP_EOL;
}
try{
    software_subscription_settlement_phase('active',false);
    throw new RuntimeException('FAIL Active subscription accepted missing first receipt');
}catch(RuntimeException $expected){
    if(str_starts_with($expected->getMessage(),'FAIL '))throw $expected;
    echo 'PASS Active subscription rejects missing first receipt'.PHP_EOL;
}
echo 'Software subscription lifecycle contract: PASS'.PHP_EOL;

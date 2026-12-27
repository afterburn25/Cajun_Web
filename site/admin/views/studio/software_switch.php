<?php
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
(function():void{
    $owner=staff_owner('');
    if(($owner['role']??null)!=='owner')return;
    $money=static fn(int $v):string=>'USD '.intdiv($v,100).'.'.str_pad((string)($v%100),2,'0',STR_PAD_LEFT);
?>
<section class="workspace-card" id="plan-changes">
<h2>Software plan changes</h2>
<p>Only the primary customer can decide in My Software. Sharing a quote does not take payment, change access or send a message.</p>
<?php if(!software_plan_switch_ready()): ?>
<form method="post"><?php admin_action('software_switch_setup');
admin_check('confirm','Prepare optional plan change records. I have verified my backup.',false); ?>
<button class="btn outline">Prepare plan change storage</button></form>
<?php else:
    $review=software_switch_review($owner);
    if($review):
        $s=$review['snapshot'];$from=$s['source']['source'];$to=$s['offer'];$policy=$s['policy'];
?>
<h3>Review before sharing</h3>
<p><?=esc($s['customer'])?> &middot; <?=esc($s['email'])?> &middot; Customer #<?=$s['client_id']?></p>
<p>License #<?=$from['license_id']?> <?=esc($from['sku'])?> (<?=esc($from['cadence'])?>)
 &rarr; <?=esc($to['title'])?> &middot; <?=esc($to['sku'])?> (<?=esc($to['term'])?>)</p>
<p>Plan price <?=$money((int)$to['amount_cents'])?> &middot; Proration charge <?=$money($policy['proration_charge_cents'])?>
 &middot; Credit <?=$money($policy['credit_cents'])?></p>
<p>Proposed start <?=esc($policy['effective_at'])?>.
<?php if($from['perpetual']): ?>Existing perpetual rights retained.
<?php else: ?>Paid through <?=esc($from['paid_through'])?>. Overlap through <?=esc($policy['overlap_until'])?>.
Existing access after overlap <?=$policy['retain_source_access']?'retained':'ends'?>.
<?php endif; ?></p>
<p>Installation limit <?=$s['licensing']['max_installations']?>.
<?= $to['term']!=='once'?'Updates through the paid period.':($s['licensing']['update_months']?'Update months '.$s['licensing']['update_months'].'.':'No fixed update cutoff.') ?>
&nbsp;Dependencies <?=esc(implode(', ',$s['licensing']['dependency_skus'])?:'none')?>.</p>
<h4>Offer terms</h4><p><?=nl2br(esc($to['terms']))?></p>
<form method="post"><?php admin_action('software_switch_share');studio_hidden('review_token',$review['token']);
admin_check('confirm','I reviewed the customer, offer, terms, dates, adjustments and existing rights. Share this exact quote.',false); ?>
<button class="btn gold">Share reviewed quote</button></form>
<p>Review expires at <?=esc(gmdate('Y-m-d H:i:s',$review['expires']))?> UTC or the proposed start, whichever comes first.</p>
<?php endif;
    $sources=all('SELECT l.id,l.product_id,c.name,c.id AS customer_id,e.expires_at FROM '.table('website_licenses').' l JOIN '
        .table('studio_clients').' c ON c.id=l.customer_id JOIN '.table('software_entitlements').' e ON e.license_id=l.id '
        ."WHERE c.active=1 AND l.is_active=1 AND l.is_master=0 AND e.license_type IN ('standard','temporary') ORDER BY c.name,l.id");
    $targets=all('SELECT p.id,p.sku,p.term,p.amount_cents FROM '.table('catalog_products').' p JOIN '
        .table('software_product_policies').' s ON s.product_id=p.id '
        ."WHERE p.family='software' AND p.status='published' AND p.setup_cents=0 AND p.currency='USD' AND p.amount_cents>0 AND TRIM(p.terms)<>'' ORDER BY p.sku");
    if($sources&&$targets): ?>
<details <?=$review?'':'open'?>><summary>Prepare a new quote</summary>
<form method="post"><?php admin_action('software_switch_preview'); ?>
<label>Current license<select name="license_id" required><option value="">Choose a customer license</option>
<?php foreach($sources as $l): ?><option value="<?=(int)$l['id']?>"><?=esc($l['name'])?> (#<?=(int)$l['customer_id']?>) &middot; <?=esc($l['product_id'])?> #<?=(int)$l['id']?> &middot; <?=esc($l['expires_at']??'perpetual')?></option><?php endforeach; ?>
</select></label>
<label>New offer<select name="target_id" required><option value="">Choose a different product</option>
<?php foreach($targets as $p): ?><option value="<?=(int)$p['id']?>"><?=esc($p['sku'])?> &middot; <?=$money((int)$p['amount_cents'])?> (<?=esc($p['term'])?>)</option><?php endforeach; ?>
</select></label>
<p>Recurring licenses require verified paid history. Overlap must cover both the paid period and the proposed start. For perpetual licenses leave overlap blank and retain access.</p>
<label>Proposed start (UTC)<input type="datetime-local" name="effective" required></label>
<label>Overlap through (UTC)<input type="datetime-local" name="overlap"></label>
<label>Retain existing access after overlap<select name="retain" required><option value="">Choose</option><option value="yes">Yes</option><option value="no">No</option></select></label>
<label>Proration charge in USD cents (0 for none)<input name="charge" type="number" min="0" max="9999999" required></label>
<label>Credit in USD cents (0 for none)<input name="credit" type="number" min="0" max="9999999" required></label>
<button class="btn outline">Review plan change</button></form></details>
<?php else: ?><p>Prepare a customer license and a published software offer with terms, licensing policy and no setup fee to start.</p><?php endif; ?>
<?php $invoiceReady=software_plan_switch_invoice_ready();if(!$invoiceReady): ?>
<details><summary>Optional held invoice storage</summary>
<p>Quote decisions work without this step. This prepares separate records for unpaid invoices and does not enable payment or change a license.</p>
<form method="post"><?php admin_action('software_switch_invoice_setup');
admin_check('confirm','Prepare held invoice storage. I have verified my backup.',false); ?>
<button class="btn outline">Prepare held invoice storage</button></form>
</details>
<?php else: ?><p>Held invoice storage is ready. Payment remains separate.</p><?php endif; ?>
<?php if($invoiceReady):
    $pending=software_switch_invoice_review($owner);
    if($pending):$data=$pending['data']; ?>
<h3>Review a held invoice</h3>
<p>Customer #<?=$data['client_id']?> &middot; License #<?=$data['source_license']?> &middot; <?=esc($data['switch_id'])?></p>
<p><?=esc($data['target_sku'])?> &middot; <?=$money($data['target_period_amount_cents'])?> (<?=esc($data['target_cadence'])?>)
 &middot; Proposed start <?=esc($data['effective_at'])?></p>
<p><?=nl2br(esc($data['terms']))?></p>
<p>This reserves one attempt and locks this license against another switch until reconciliation.
The invoice cannot be paid through checkout. It does not authorize a charge, change access or stop renewal.
You cannot withdraw the quote after placing the hold.</p>
<form method="post"><?php admin_action('software_switch_invoice_hold');studio_hidden('review_token',$pending['token']);
admin_check('confirm','I reviewed this exact accepted quote and authorize a non-payable hold only.',false); ?>
<button class="btn outline">Place invoice on hold</button></form>
<?php endif;
    $held=all('SELECT i.switch_id,i.client_id,i.attempt_id,s.quote_hash FROM '.table('software_plan_switch_invoices').' i JOIN '
        .table('software_plan_switches')." s ON s.switch_id=i.switch_id AND s.client_id=i.client_id WHERE s.state IN ('payment-pending','payment-review') ORDER BY i.client_id,i.switch_id");
    if($held): ?><h3>Invoices awaiting reconciliation</h3>
<?php foreach($held as $item):
    try{
        $record=software_plan_switch_owner_payment_status($item['switch_id'],(int)$item['client_id'],$item['quote_hash'],$item['attempt_id']);
        $invoice=$record['held_invoice'];
        if(!$invoice||$invoice['payable']!==false)throw new RuntimeException('Held record requires review.');
    }catch(Throwable $failure){
        report_error($failure);
        echo '<p class="notice error">A held invoice could not be verified. Preserve the records for reconciliation.</p>';
        continue;
    } ?>
<details><summary>Customer #<?=$invoice['client_id']?> &middot; <?=esc($invoice['target_sku'])?> &middot; <?=$money($invoice['amount_cents'])?> on hold</summary>
<p>Quote <?=esc($item['switch_id'])?>. No payment or license change is authorized by this record.</p>
<p>Invoice <code><?=esc(chunk_split($invoice['invoice_id'],16,' '))?></code></p>
<p>Attempt <code><?=esc(chunk_split($invoice['attempt_id'],16,' '))?></code></p></details>
<?php endforeach;endif;endif; ?>
<?php $open=all('SELECT switch_id,client_id,revision,quote_hash,state FROM '.table('software_plan_switches')
    ." WHERE state IN ('quoted','accepted') ORDER BY client_id,switch_id");
if($open): ?><h3>Unpaid quotes</h3>
<?php foreach($open as $row): ?>
<?php if($row['state']==='accepted'&&(int)$row['revision']===2&&$invoiceReady):
    try{
        $candidate=(new \CajunWebPro\Foundation\Software\PlanSwitchStore(db(),config()['db']['prefix']))->load($row['switch_id'],(int)$row['client_id']);
        $eligible=$candidate&&$candidate->policy['proration']==='none'&&$candidate->policy['effective_at']>gmdate('Y-m-d\TH:i:s\Z')
            &&software_plan_switch_portal_offer($candidate,false);
    }catch(Throwable $failure){
        report_error($failure);
        echo '<p class="notice error">This quote could not be verified. Preserve the records for reconciliation.</p>';
        continue;
    }
    if($eligible): ?>
<form method="post"><?php admin_action('software_switch_invoice_review');studio_hidden('customer_id',$row['client_id']);
studio_hidden('switch_id',$row['switch_id']);studio_hidden('quote_hash',$row['quote_hash']); ?>
<button class="btn outline">Review held invoice for <?=esc($row['switch_id'])?></button></form>
<?php else: ?><p>Check accepted terms, expiry and adjustments before preparing an invoice. Adjusted payments remain unavailable.</p><?php endif;endif; ?>
<form method="post"><?php admin_action('software_switch_withdraw');
studio_hidden('customer_id',$row['client_id']);studio_hidden('switch_id',$row['switch_id']);
studio_hidden('revision',$row['revision']);studio_hidden('quote_hash',$row['quote_hash']);
admin_check('confirm','Withdraw '.$row['switch_id'].' for customer #'.$row['client_id'].' ('.$row['state'].')',false); ?>
<button class="btn outline">Withdraw quote</button></form>
<?php endforeach;endif;endif; ?>
</section>
<?php })();

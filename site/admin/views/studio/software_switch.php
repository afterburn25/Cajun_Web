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
<?php if(isset($s['delivery'])): ?><p><?=esc(software_plan_switch_delivery_summary($s['delivery']))?></p><?php endif; ?>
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
<?php
// Recovery starts from the journal. An interrupted attempt may have no invoice row.
$unmatched=all('SELECT s.switch_id,s.client_id,s.revision,s.state FROM '.table('software_plan_switches')." s
    WHERE s.state IN ('payment-pending','payment-review')"
    .($invoiceReady?' AND NOT EXISTS (SELECT 1 FROM '.table('software_plan_switch_invoices').' i
        WHERE i.switch_id=s.switch_id AND i.client_id=s.client_id)':'')
    .' ORDER BY s.client_id,s.switch_id');
if($unmatched): ?>
<aside class="notice" aria-labelledby="switch-recovery-title">
<h3 id="switch-recovery-title">Plan changes awaiting invoice verification</h3>
<p><?= $invoiceReady?'These changes have no matching held invoice.':'Held invoice storage is unavailable. These changes cannot be verified.' ?></p>
<p>Preserve the original records. Check the payment history before taking any action. Do not retry a charge or change access from this list.</p>
<ul>
<?php foreach($unmatched as $entry): ?>
<li>Customer #<?=(int)$entry['client_id']?> &middot; Revision <?=(int)$entry['revision']?><br>
Quote <code><?=esc($entry['switch_id'])?></code><br>
<strong><?=$entry['state']==='payment-review'?'Review required':'Pending'?></strong></li>
<?php endforeach; ?>
</ul>
</aside>
<?php endif; ?>
<?php if($invoiceReady):
    $pending=software_switch_invoice_review($owner);
    if($pending){
        $data=$pending['data'];
        try{
            $current=software_plan_switch_portal_invoice($data['switch_id'],$data['client_id'],$data['quote_hash']);
            if($current!==$data)throw new AdminCorrectiveException('Review changed.');
        }catch(PDOException $failure){
            throw $failure;
        }catch(RuntimeException|InvalidArgumentException $failure){
            unset($_SESSION['software_switch_invoice_review']);
            $pending=null;
            echo '<p class="notice error" role="alert">Invoice review expired or changed. Check the original quote and customer decision again.</p>';
        }
    }
    if($pending): ?>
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
    if($held):
        $sandbox=null;
        if(https_request()&&setting('software_gateway_mode')==='sandbox'){
            require_once CWP_CODE_ROOT.'/app/billing/payments.php';
            try{
                if(payments_ready()){
                    $gateway=payments_gateway('sandbox');
                    if($gateway['validation']==='authenticated'){
                        $sandbox=software_plan_switch_sandbox_public_context((int)$gateway['revision']);
                    }
                }
            }catch(Throwable $failure){
                report_error($failure);
            }
        }
        ?><h3>Invoices awaiting reconciliation</h3>
<?php foreach($held as $item):
    try{
        $record=software_plan_switch_owner_payment_status($item['switch_id'],(int)$item['client_id'],$item['quote_hash'],$item['attempt_id']);
        $invoice=$record['held_invoice'];
        if(!$invoice||$invoice['payable']!==false)throw new RuntimeException('Held record requires review.');
        $schedule=software_plan_switch_hold_schedule($invoice);
        $pin=$record['sandbox_binding'];
        $reports=$pin?software_plan_switch_sandbox_observations($item['attempt_id'],$pin['sha256']):null;
    }catch(Throwable $failure){
        report_error($failure);
        echo '<p class="notice error">A held invoice could not be verified. Preserve the records for reconciliation.</p>';
        continue;
    } ?>
<?php $needsReview=$schedule['start_reached']||$record['state']==='payment-review'||($reports['review']??false); ?>
<details<?=$needsReview?' open':''?>><summary><?php if($needsReview): ?>Reconciliation required &middot; <?php endif; ?><?php if(!$record['portal_consent']): ?>Check customer acceptance &middot; <?php endif; ?>Customer #<?=$invoice['client_id']?> &middot; <?=esc($invoice['target_sku'])?> &middot; <?=$money($invoice['amount_cents'])?> on hold</summary>
<p>Quote <?=esc($item['switch_id'])?>. No payment or license change is authorized by this record.</p>
<?php if(!$record['portal_consent']): ?>
<p class="notice error" data-consent-review>Customer acceptance could not be verified. Keep the invoice on hold. Compare the original decision and customer receipt before changing billing or access.</p>
<?php endif; ?>
<div data-switch-schedule>
<p>License #<?=(int)$invoice['source_license_id']?> &middot; <?=esc($schedule['cadence'])?> plan</p>
<p>Hold recorded <?=esc($schedule['created'])?><br>Proposed start <?=esc($schedule['proposed'])?></p>
<p data-quoted-rights>Original quote &middot; <?=esc($record['quoted_rights'])?></p>
<?php if($schedule['start_reached']): ?>
<p class="notice error">The proposed start has passed. Check the original payment and renewal records before changing access. Do not retry payment.</p>
<?php endif; ?>
</div>
<p>Invoice <code><?=esc(chunk_split($invoice['invoice_id'],16,' '))?></code></p>
<p>Attempt <code><?=esc(chunk_split($invoice['attempt_id'],16,' '))?></code></p>
<?php
    $original=$record['reservation']['actor']==='owner:'.(int)$owner['id'];
    $identity=static function()use($item):void{
        studio_hidden('customer_id',$item['client_id']);
        foreach(['switch_id','quote_hash','attempt_id'] as $name)studio_hidden($name,$item[$name]);
    };
    if($record['state']==='payment-review'): ?>
<p class="notice error" role="alert">Payment outcome under review. <?php if($reason=software_plan_switch_review_label($record)): ?><strong><?=esc($reason)?></strong>. <?php endif; ?>Preserve the invoice and existing access. Check the original merchant records before taking further action. Do not retry payment.</p>
<?php elseif($original&&$record['state']==='payment-pending'&&in_array($record['revision'],[6,7],true)): ?>
<details><summary>Flag an uncertain payment</summary>
<form method="post"><?php admin_action('software_switch_flag_payment');$identity();
studio_hidden('revision',$record['revision']);studio_hidden('invoice_hash',$invoice['sha256']); ?>
<label>Reason for review<select name="review_reason" required><option value="">Choose a reason</option>
<?php foreach(software_plan_switch_review_reasons() as $code=>$label): ?>
<option value="<?=esc($code)?>"><?=esc($label)?></option>
<?php endforeach; ?></select></label>
<?php admin_check('confirm','Keep this attempt on hold for independent review. This cannot be undone here.',false); ?>
<button class="btn outline">Mark payment for review</button>
</form></details>
<?php endif; ?>
<?php if($pin): ?>
<h4>Sandbox reporting only</h4>
<p>Invoice reference <code><?=esc($pin['merchant_reference'])?></code> &middot; Customer <code><?=esc($pin['customer_reference'])?></code>
 &middot; Gateway revision <?=(int)$pin['gateway_revision']?></p>
<?php if($reports['review']): ?>
<p class="notice error" role="alert">Multiple or inconsistent sandbox reports for this invoice. Check for duplicate settlements in the merchant account using the invoice and customer references. Preserve the hold. Do not retry payment or change access.</p>
<?php elseif($reports['last']): ?><p>Last recorded sandbox match <?=esc($reports['last'])?> UTC. Historical observation only. No payment or entitlement was approved.</p><?php endif; ?>
<?php endif; ?>
<?php if(!$original): ?><p>Only the owner who reserved this attempt can check sandbox reports.</p>
<?php elseif(!https_request()): ?><p>Sandbox reporting requires HTTPS. The invoice stays on hold.</p>
<?php elseif(!$sandbox): ?><p>Configure and authenticate an Authorize.net sandbox account in Payments and select sandbox mode for software.</p>
<?php elseif(!$pin&&!$record['portal_consent']): ?><p>Resolve the acceptance record before binding a sandbox account.</p>
<?php elseif(!$pin&&$record['revision']===6&&$record['state']==='payment-pending'): ?>
<h4>Restrict this attempt to sandbox reporting</h4>
<p>Gateway revision <?=$sandbox['revision']?> &middot; Account fingerprint <code><?=esc(substr($sandbox['account_sha256'],0,16))?></code></p>
<p>This permanent choice prevents this attempt from ever settling a real plan change. Use only for approved sandbox testing.</p>
<form method="post"><?php admin_action('software_switch_sandbox_bind');$identity();
studio_hidden('gateway_revision',$sandbox['revision']);studio_hidden('account_sha256',$sandbox['account_sha256']);
admin_check('confirm','Restrict this exact held attempt to the displayed sandbox account.',false); ?>
<button class="btn outline">Bind sandbox account</button></form>
<?php elseif($pin&&$pin['gateway_revision']===$sandbox['revision']&&hash_equals($pin['account_sha256'],$sandbox['account_sha256'])): ?>
<p>Check an existing sandbox transaction. This reads the merchant and transaction reports only. It cannot submit or retry a charge.</p>
<form method="post"><?php admin_action('software_switch_sandbox_report');$identity(); ?>
<label>Sandbox transaction ID<input type="text" name="transaction_id" inputmode="numeric" pattern="[1-9][0-9]{0,19}" maxlength="20" required autocomplete="off"></label>
<?php admin_check('confirm','Check this sandbox report and retain a redacted match in the audit log.',false); ?>
<button class="btn outline">Check sandbox settlement</button></form>
<?php else: ?><p>Account or attempt changed. Preserve the original hold for reconciliation.</p><?php endif; ?>
</details>
<?php endforeach;endif;endif; ?>
<?php $open=all('SELECT switch_id,client_id,revision,quote_hash,state FROM '.table('software_plan_switches')
    ." WHERE state IN ('quoted','accepted') ORDER BY client_id,switch_id");
if($open): ?><h3>Unpaid quotes</h3>
<?php foreach($open as $row): ?>
<?php if($row['state']==='accepted'&&(int)$row['revision']===2&&$invoiceReady):
    try{
        $candidate=(new \CajunWebPro\Foundation\Software\PlanSwitchStore(db(),config()['db']['prefix']))->load($row['switch_id'],(int)$row['client_id']);
        $consent=$candidate&&software_plan_switch_portal_consent($candidate,false);
        $eligible=$consent&&$candidate->policy['proration']==='none'&&$candidate->policy['effective_at']>gmdate('Y-m-d\TH:i:s\Z')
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
<?php elseif(!$consent): ?><p class="notice error">Customer acceptance for <?=esc($row['switch_id'])?> could not be verified. Preserve the quote for review.</p>
<?php else: ?><p>Check accepted terms, expiry and adjustments before preparing an invoice. Adjusted payments remain unavailable.</p><?php endif;endif; ?>
<form method="post"><?php admin_action('software_switch_withdraw');
studio_hidden('customer_id',$row['client_id']);studio_hidden('switch_id',$row['switch_id']);
studio_hidden('revision',$row['revision']);studio_hidden('quote_hash',$row['quote_hash']);
admin_check('confirm','Withdraw '.$row['switch_id'].' for customer #'.$row['client_id'].' ('.$row['state'].')',false); ?>
<button class="btn outline">Withdraw quote</button></form>
<?php endforeach;endif;endif; ?>
</section>
<?php })();

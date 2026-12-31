<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/licenses/service.php';
require_once CWP_CODE_ROOT.'/database/migrations/software_commerce_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/financing.php';
require_once CWP_CODE_ROOT.'/app/licenses/financing_offers.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_license_wizard.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_product_model.php';
require_once CWP_CODE_ROOT.'/database/migrations/license_finance_gateway_migrate.php';
require_once CWP_CODE_ROOT.'/admin/views/studio/subscription_lists.php';
$softwareReady=software_commerce_ready();
$financingReady=license_financing_feature_state()===true;
$financeOffersReady=license_finance_offers_ready();
$financeGatewayReady=license_finance_gateway_ready();
$financeRecoveryReady=license_finance_recovery_ready();
$ready = license_ready() && license_invoice_cutover_ready();
require CWP_CODE_ROOT.'/admin/views/studio/license_overview.php';
?>
<?php if(!$ready): ?>
<section class="workspace-card" id="licensing-setup"><h2>Prepare website licensing</h2><p>Prepare or upgrade licensing storage and preserve the boundary for older invoice reviews. Existing licenses, domains and bundles are retained. No external service is contacted.</p>
<form method="post"><?php admin_action('studio_license_setup'); ?><?php admin_input('current_password','Your current administrator password','','password','required autocomplete="current-password"'); ?><button class="btn gold">Prepare licensing storage</button></form></section>
<?php return; endif; ?>
<?php
if(!license_storage_ready()){
    echo '<div class="notice warning">Website license storage is unavailable. Preserve the original database and complete its reviewed upgrade before managing licenses.</div>';
    return;
}
$softwareEntitlementTable=(bool)one(
    'SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',
    [config()['db']['prefix'].'software_entitlements']
);

$licenseSql=$catalogPrepared
    ?'SELECT l.*,c.name AS customer_name,p.id AS product_catalog_id,p.title AS product_title FROM '.table('website_licenses').' l LEFT JOIN '.table('studio_clients').' c ON l.customer_id=c.id LEFT JOIN '.table('catalog_products').' p ON p.sku=l.product_id ORDER BY l.created_at DESC LIMIT 100'
    :'SELECT l.*,c.name AS customer_name,NULL AS product_catalog_id,NULL AS product_title FROM '.table('website_licenses').' l LEFT JOIN '.table('studio_clients').' c ON l.customer_id=c.id ORDER BY l.created_at DESC LIMIT 100';
$licenses=$ready?all($licenseSql):[];
$customers = $ready ? array_column(all('SELECT id,name FROM '.table('studio_clients').' ORDER BY name'),'name','id') : [];
$softwareCustomers=$ready?array_column(all('SELECT id,name FROM '.table('studio_clients').' WHERE active=1 ORDER BY name'),'name','id'):[];
// First-class software-family products may use any valid SKU; retain legacy prefixed products.
$products = [];
$legacyProducts=['restaurant'=>'Restaurant Website','salon'=>'Salon Website','generic'=>'Generic Business'];
try {
    foreach(all('SELECT sku,title,family FROM '.table('catalog_products')." WHERE family='software' OR sku LIKE 'WEBSITE-%' OR sku LIKE 'SOFTWARE-%' OR sku LIKE 'APP-%' ORDER BY title") as $p){
        $products[$p['sku']]=$p['title'].' ('.$p['sku'].')';
        if(($p['family']??'')!=='software'&&preg_match('/^WEBSITE-[A-Z0-9_-]+$/D',(string)$p['sku'])===1){
            $legacyProducts[$p['sku']]=$p['title'].' ('.$p['sku'].')';
        }
    }
} catch (Throwable) {}
if(!$softwareReady)$products = $legacyProducts;
$softwarePolicyProducts=[];
$softwareLicenseProducts=[];
$licenseWizardCatalog=['groups'=>[],'products'=>[]];
$licenseWizard=software_license_wizard_default_state();
$licenseMasterIntent=null;
$softwareProductSearch=is_string($_GET['software_product_search']??null)?trim($_GET['software_product_search']):'';
if(strlen($softwareProductSearch)>80||str_contains($softwareProductSearch,"\0"))$softwareProductSearch='';
if($softwareReady){
    require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';
    try{$softwarePolicyProducts=software_product_admin_search($softwareProductSearch,true);}catch(Throwable){$softwarePolicyProducts=[];}
    try{$softwareLicenseProducts=software_product_admin_search($softwareProductSearch,false);}catch(Throwable){$softwareLicenseProducts=[];}
    $softwareLicenseProducts=array_values(array_filter($softwareLicenseProducts,static function(array $product):bool{
        try{software_product_policy_current_snapshot(software_product_policy((int)$product['id']));return true;}
        catch(Throwable){return false;}
    }));
    try{$licenseWizardCatalog=software_license_wizard_current_catalog(software_license_wizard_session_sku());$licenseWizard=software_license_wizard_state($licenseWizardCatalog);$licenseMasterIntent=software_license_master_intent_current();}
    catch(Throwable){
        software_license_wizard_reset();$licenseMasterIntent=null;
        try{$licenseWizardCatalog=software_license_wizard_current_catalog();$licenseWizard=software_license_wizard_state($licenseWizardCatalog);}
        catch(Throwable){$licenseWizardCatalog=['groups'=>[],'products'=>[]];$licenseWizard=software_license_wizard_default_state();}
    }
}
$financeCandidates=$financeOffersReady?license_finance_offer_candidates():[];
$financeOffers=$financeOffersReady?license_finance_offer_list_admin():[];
$financeSchedulerLastRun=$financeOffersReady?(int)setting('finance_scheduler_last_run'):0;
$financeSchedulerLastSuccess=$financeOffersReady?(int)setting('finance_scheduler_last_success'):0;
$financeSchedulerLastState=$financeOffersReady?(string)setting('finance_scheduler_last_state'):'';
$financeSchedulerLastErrors=$financeOffersReady?(int)setting('finance_scheduler_last_errors'):0;
$financeChargeReviews=$financeGatewayReady?all('SELECT ch.invoice_id,ch.status,ch.transaction_id,o.title,c.name FROM '.table('license_finance_charges').' ch JOIN '.table('license_finance_offers').' o ON o.id=ch.offer_id JOIN '.table('studio_clients').' c ON c.id=o.client_id WHERE ch.status IN (?,?,?) ORDER BY ch.id DESC LIMIT 30',['processing','uncertain','review']):[];
$financeSubscriptionReviews=$financeGatewayReady?all('SELECT s.offer_id,s.gateway_subscription_id,s.status,o.title,c.name FROM '.table('license_finance_subscriptions').' s JOIN '.table('license_finance_offers').' o ON o.id=s.offer_id JOIN '.table('studio_clients').' c ON c.id=o.client_id WHERE s.status IN (?,?,?,?,?,?,?,?) ORDER BY s.id DESC LIMIT 30',['creating','replacing','review','payment_failed','billing_suspended','cancelled','reversal_recovery','retirement_pending']):[];
$financeReplacementReviews=$financeRecoveryReady?all('SELECT a.*,o.title,c.name FROM '.table('license_finance_replacement_attempts').' a JOIN '.table('license_finance_offers').' o ON o.id=a.offer_id JOIN '.table('studio_clients').' c ON c.id=o.client_id WHERE a.open_offer_id IS NOT NULL ORDER BY a.created_at,a.id LIMIT 30'):[];
$financeCollectionReviews=$financeRecoveryReady?all('SELECT r.*,o.title,c.name FROM '.table('license_finance_collection_reviews').' r JOIN '.table('license_finance_offers').' o ON o.id=r.offer_id JOIN '.table('studio_clients').' c ON c.id=o.client_id WHERE r.state=? ORDER BY r.id LIMIT 30',['needs_accounting']):[];
$financeMailAccounts=[];
try{
    if(mail_accounts_ready()&&mail_drafts_ready())foreach(array_slice(mail_accounts_assigned(1),0,20) as $a)if($a['can_send'])$financeMailAccounts[]=mail_drafts_account($a['id']);
}catch(Throwable){}

$licenseReview=is_array($_SESSION['software_license_review']??null)?$_SESSION['software_license_review']:null;
$licenseReviewSnapshot=is_array($licenseReview['snapshot']??null)?$licenseReview['snapshot']:null;
$licenseReviewInput=is_array($licenseReview['input']??null)?$licenseReview['input']:[];
$licenseCustomerAttempt=is_array($GLOBALS['cwp_license_customer_attempt']??null)?$GLOBALS['cwp_license_customer_attempt']:[];
$licenseCustomerAttemptName=is_string($licenseCustomerAttempt['name']??null)?$licenseCustomerAttempt['name']:'';
$licenseCustomerAttemptEmail=is_string($licenseCustomerAttempt['email']??null)?$licenseCustomerAttempt['email']:'';
$quickIssueRecovery=$error!==''&&is_string($_POST['action']??null)&&$_POST['action']==='software_license_review';
$licenseField=static function(string $name,string $fallback='')use($quickIssueRecovery,$licenseReviewInput):string{
    if($quickIssueRecovery)return is_string($_POST[$name]??null)?$_POST[$name]:$fallback;
    $reviewed=$licenseReviewInput[$name]??null;
    if(is_string($reviewed)||is_int($reviewed))return (string)$reviewed;
    return is_string($_POST[$name]??null)?$_POST[$name]:$fallback;
};
$licenseForm=[
    'product_id'=>$licenseField('product_id'),
    'customer_id'=>$licenseField('customer_id'),
    'license_type'=>$licenseField('license_type','standard'),
    'domain'=>$licenseField('domain'),
    'expires_at'=>str_replace(' ','T',substr($licenseField('expires_at'),0,16)),
];
if(isset($_SESSION['license_key_created'])){
    $created=is_array($_SESSION['license_created_confirmation']??null)?$_SESSION['license_created_confirmation']:null;
    if($created&&is_string($created['key']??null)&&hash_equals((string)$_SESSION['license_key_created'],$created['key'])){
        $package=is_array($created['package']??null)?$created['package']:null;
        ?><section class="admin-summary-panel" id="license-created" aria-labelledby="license-created-title">
        <h2 id="license-created-title">License created</h2>
        <p class="notice success"><strong>The key was created and is displayed once.</strong> No payment, automatic renewal, customer message, or provider operation was performed.</p>
        <label for="created-license-key">License key</label>
        <div class="admin-page-actions" style="justify-content:flex-start"><input id="created-license-key" type="text" readonly autocomplete="off" spellcheck="false" value="<?=esc($created['key'])?>"><button class="btn outline" type="button" data-copy-license-key aria-describedby="license-copy-status">Copy key</button></div>
        <p id="license-copy-status" class="hint" role="status" aria-live="polite">Copy this key now and store it through an approved private channel.</p>
        <dl>
        <dt><strong>Software</strong></dt><dd><?=esc((string)$created['software'])?></dd>
        <dt><strong>Edition</strong></dt><dd><?=esc((string)$created['edition'])?></dd>
        <dt><strong>Billing option</strong></dt><dd><?php if(($created['license_type']??'')===SoftwareLicensePolicy::MASTER): ?><?=esc(match($created['billing_term']??'once'){'month'=>'Monthly catalog association','year'=>'Annual catalog association',default=>'One-time catalog association'})?> · internal key only; no purchase, subscription, or renewal was created<?php else: ?><?=esc(match($created['billing_term']??'once'){'month'=>'Monthly paid-through','year'=>'Annual paid-through',default=>'One-time'})?><?=(($created['billing_term']??'once')==='once')?'':' · no automatic renewal was enrolled'?><?php endif; ?></dd>
        <dt><strong>License type</strong></dt><dd><?=esc(ucwords(str_replace('_',' ',(string)$created['license_type'])))?></dd>
        <dt><strong>Customer / reference account</strong></dt><dd><?=esc((string)$created['customer'])?></dd>
        <dt><strong>Registered domain</strong></dt><dd><?=esc(is_string($created['domain']??null)&&$created['domain']!==''?$created['domain']:'Not domain-bound')?></dd>
        <dt><strong>Expiration</strong></dt><dd><?=($created['license_type']??'')===SoftwareLicensePolicy::MASTER?'Not applicable to this internal master key':esc(is_string($created['expires_at']??null)&&$created['expires_at']!==''?$created['expires_at'].' UTC':'No expiration')?></dd>
        <?php if(($created['license_type']??'')===SoftwareLicensePolicy::MASTER): ?><dt><strong>Exact internal purpose</strong></dt><dd><?=esc((string)($created['purpose']??''))?></dd><?php endif; ?>
        <dt><strong>Activation status</strong></dt><dd><span class="status-badge active"><?=esc((string)$created['activation_status'])?></span></dd>
        <dt><strong>Installation package</strong></dt><dd><?=$package?'v'.esc((string)$package['version']).' · '.esc((string)$package['title']):'No approved customer package is currently available'?></dd>
        </dl><p><strong>Installation instructions:</strong> <?=esc((string)$created['instructions'])?></p>
        </section>
        <script nonce="<?=nonce()?>">(()=>{'use strict';const button=document.querySelector('[data-copy-license-key]'),field=document.getElementById('created-license-key'),status=document.getElementById('license-copy-status');if(!button||!field||!status)return;button.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(field.value);status.textContent='License key copied. Store it through an approved private channel.';}catch(error){field.focus();field.select();status.textContent='Automatic copy is unavailable. The key is selected; use your device copy command.';}});})();</script><?php
    }else{
        $hasSummary=is_string($_SESSION['license_created_summary']??null);
        $summary=$hasSummary?' '.esc($_SESSION['license_created_summary']).'.':'';
        echo '<div class="notice success"><strong>'.($hasSummary?'Customer license issued.':'License key created.').'</strong>'.$summary.' License key (displayed once): <code>'.esc($_SESSION['license_key_created']).'</code></div>';
    }
    unset($_SESSION['license_key_created'],$_SESSION['license_created_summary'],$_SESSION['license_created_confirmation']);
}
?>

<?php if($softwareReady&&!software_subscription_binding_ready()): ?>
<section class="workspace-card" id="subscription-storage"><h2>Prepare subscription account records</h2>
<p>Record the payment environment and merchant account for new subscriptions. Existing subscriptions need a separate account review. Paid license terms stay unchanged.</p>
<form method="post"><?php admin_action('software_commerce_setup');admin_input('current_password','Current owner password','','password','required autocomplete="current-password"');?><button class="btn gold">Prepare subscription records</button></form></section>
<?php elseif($softwareReady&&one('SELECT id FROM '.table('software_subscriptions').' WHERE gateway_account_sha256 IS NULL LIMIT 1')): ?>
<section class="workspace-card" id="subscription-review"><h2>Review existing subscription accounts</h2>
<p>Some subscriptions have no verified merchant account. Automatic renewals and cancellations through this site are on hold for those records. The gateway may still bill customers. Check the original merchant account for scheduled charges and cancellation requests before making changes. Do not enroll customers again.</p>
<?php if(staff_can('staff.manage')): ?>
<?php $merchantPage=subscription_admin_page('merchant'); ?>
<hr><h3>Invoices without a verified merchant</h3>
<p>Compare the original invoice with your merchant records. A local receipt alone cannot verify the account. Resolve missing or conflicting records separately.</p>
<?php if(!$merchantPage['rows']): ?><p>No further invoices on this page.</p><?php endif; ?>
<ul data-merchant-review>
<?php foreach($merchantPage['rows'] as $item):
    $invoice=(int)$item['invoice_id'];
    $term=[1=>'Monthly',12=>'Annual'][(int)$item['interval_months']]??'Check period';
    $receipt=$item['first_invoice']===null?'No receipt recorded':
        ((int)$item['first_invoice']===$invoice?'Original receipt recorded':'Check first receipt against invoice');
    ?>
    <li><strong>Invoice #<?=$invoice?></strong> &middot; <?=esc($term)?> &middot; <?=esc(ucfirst(str_replace('_',' ',$item['status'])))?>
    <?php if($item['billing_access_hold']): ?> &middot; Access on hold<?php endif; ?>
    <br><?=esc($receipt)?><?php if(!$item['has_reference']): ?> &middot; Missing subscription reference<?php endif; ?></li>
<?php endforeach; ?>
</ul>
<?php subscription_admin_links($merchantPage,'subscription-review','unverified invoices'); ?>
<details><summary>Verify an enrollment before the first local receipt</summary>
<p>Compare the retained subscription reference with the original production merchant records. If it is missing, restore verified enrollment evidence first. Never create a replacement subscription. For a pending first payment you can leave the transaction blank. For creating, review or interrupted cancellation, enter the first settled transaction. If cancellation was interrupted before any settlement, keep the record on hold and review it with the original merchant. Failed or suspended enrollments require the retained hold and either the original failure history or first settlement. After linking, reconcile enrollment, payments and cancellation requests separately.</p>
<form method="post"><?php admin_action('software_subscription_verify_original');
admin_input('invoice_id','Unpaid software invoice number','','number','required min="1" max="2147483647"');
admin_input('gateway_subscription_id','Retained subscription ID','','text','required pattern="[0-9]{1,25}" maxlength="25"');
admin_input('transaction_id','First transaction if settled','','text','pattern="[0-9]{5,30}" maxlength="30"'); ?>
<label><input type="checkbox" name="review_enrollment" value="confirmed" required> I verified the original production account, schedule and customer and found no unresolved dispute.</label>
<button class="btn gold">Verify and link enrollment</button>
</form></details>
<details><summary>Verify an original paid subscription</summary>
<p>Use the original production merchant records. Enter the first settled payment, even if there have been renewals. This links only the verified account and allows future events. Review any missed events separately. Keep unpaid, disputed or unmatched subscriptions in manual review.</p>
<form method="post"><?php admin_action('software_subscription_verify_original');
admin_input('invoice_id','Original software invoice number','','number','required min="1" max="2147483647"');
admin_input('gateway_subscription_id','Original Authorize.net subscription ID','','text','required pattern="[0-9]{1,25}" maxlength="25"');
admin_input('transaction_id','First settled transaction ID','','text','required pattern="[0-9]{5,30}" maxlength="30"'); ?>
<label><input type="checkbox" name="confirm_original" value="verified" required> I checked the original merchant receipt and found no unresolved dispute.</label>
<button class="btn gold">Verify and link original account</button>
</form></details>
<?php endif; ?></section>
<?php endif; ?>

<?php if(!$softwareReady): ?>
<section class="workspace-card" id="software-setup"><h2>Enable advanced software licensing</h2><p>Add trial, temporary, master and paid software tracking, customer purchases, payment checks and private downloads. Existing licenses and invoices are retained.</p><?php if(catalog_ready()): ?><form method="post"><?php admin_action('software_commerce_setup');admin_input('current_password','Current owner password','','password','required autocomplete="current-password"');?><button class="btn gold">Prepare software commerce</button></form><?php else: ?><p>Prepare the service catalog first, then return here to enable software licensing.</p><a class="btn gold" href="<?=esc(admin_url('catalog'))?>">Prepare service catalog</a><?php endif; ?></section>
<?php endif; ?>
<?php if($softwareReady&&catalog_ready()&&staff_ready()&&staff_can('staff.manage')&&staff_can('catalog.manage')
    &&!support_current()&&!array_key_exists('support',$_GET)){
    require_once CWP_CODE_ROOT.'/admin/controllers/software_switch.php';
    require CWP_CODE_ROOT.'/admin/views/studio/software_switch.php';
} ?>
<div id="licensing-financing"></div>
<?php if(!$financingReady): ?>
<section class="workspace-card"><h2>Enable financed-site licensing</h2><p>Prepare website-license payment enforcement. Only issued unpaid installments beyond the agreed grace period may suspend a site; full payoff permanently removes the payment lock.</p>
<?php if(recurring_billing_ready()): ?><form method="post"><?php admin_action('studio_license_financing_setup');admin_input('current_password','Owner password','','password','required autocomplete="current-password"');?><button class="btn gold">Prepare financed-site licensing</button></form><?php else: ?><p class="notice info">Prepare recurring billing and the invoice ledger first.</p><?php endif; ?></section>
<?php elseif(!$financeOffersReady): ?>
<section class="workspace-card"><h2>Enable client finance agreements</h2><p>Add tailored finance terms, authenticated electronic signatures, portal links, and payment handoff.</p>
<?php if(recurring_billing_ready()&&payments_ready()&&ledger_ready()): ?><form method="post"><?php admin_action('studio_license_finance_offers_setup');admin_input('current_password','Owner password','','password','required autocomplete="current-password"');?><button class="btn gold">Prepare finance agreements</button></form><?php else: ?><p class="notice info">Prepare recurring billing, payment links, and invoice payments first.</p><?php endif; ?></section>
<?php endif; ?>

<?php if($financeOffersReady): ?>
<section class="workspace-card"><h2>Create customer financing agreement</h2>
<p>The selected recurring schedule supplies the installment amount, cadence, start date, and due interval. Published finance terms are immutable; withdraw and reissue to change them.</p>
<?php if(!$financeCandidates): ?><p class="notice info">No offered installment schedules are available.</p><?php else: ?>
<form method="post"><?php admin_action('studio_license_finance_offer_create'); ?>
<label>Website license<select name="license_id" required><option value="">Choose license…</option><?php foreach($licenses as $x): if((int)($x['is_master']??0)===1)continue; ?><option value="<?=(int)$x['id']?>"><?=esc(($x['customer_name']??'Unknown').' · '.$x['product_id'].' · #'.$x['id'])?></option><?php endforeach; ?></select></label>
<label>Installment schedule<select name="schedule_id" required><option value="">Choose schedule…</option><?php foreach($financeCandidates as $x): ?><option value="<?=esc($x['id'])?>"><?=esc($x['client_name'].' · '.$x['project_title'].' · $'.number_format($x['amount_cents']/100,2).' '.$x['cadence'].' · '.$x['anchor'])?></option><?php endforeach; ?></select></label>
<?php admin_input('finance_title','Agreement title','Website financing agreement','text','required minlength="3" maxlength="190"'); ?>
<?php admin_input('cash_price','Cash price','','text','required inputmode="decimal" maxlength="20" placeholder="6500.00"'); ?>
<?php admin_input('initial_payment','Initial / down payment','','text','required inputmode="decimal" maxlength="20" placeholder="650.00"'); ?>
<?php admin_input('amount_financed','Amount financed','','text','required inputmode="decimal" maxlength="20" placeholder="5850.00"'); ?>
<?php admin_input('finance_charge','Finance charge','','text','required inputmode="decimal" maxlength="20"'); ?>
<?php admin_input('apr_percent','Stated APR (%)','','text','required inputmode="decimal" maxlength="8" placeholder="12.00"'); ?>
<?php admin_input('installments','Installments','24','number','required min="1" max="360"'); ?>
<?php admin_input('grace_days','Grace days','10','number','required min="0" max="90"'); ?>
<?php admin_input('offer_days','Signature window (days)','14','number','required min="1" max="30"'); ?>
<?php admin_input('payment_link_days','Payment-link validity (days)','14','number','required min="1" max="30"'); ?>
<label>Custom agreement terms<textarea name="agreement_text" rows="11" minlength="20" maxlength="12000" required>This agreement finances the identified website project under the displayed payment schedule. The website license remains bound to the customer account and approved domain while financing is outstanding. An actually issued installment that remains unpaid beyond the agreed grace period may temporarily suspend the licensed website until the overdue obligation is paid. Once every required financing installment is fully paid, the financing payment lock is permanently removed. Paying off financing does not grant resale, redistribution, sublicensing, white-label distribution, or source-code distribution. Domain changes in the authenticated client portal do not transfer the license to another customer.</textarea></label>
<p class="notice info"><strong>Commercial rights are not included in financing.</strong> New finance agreements are site-use only. Resale or distribution rights can be granted later only from the license record after a separate, fully paid commercial-rights invoice is verified.</p>
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?><button class="btn gold">Create finance agreement</button></form>
<p class="hint">Cash price − initial payment must equal amount financed. Installment amount × count must equal amount financed + finance charge. The stated APR and agreement language require final legal/compliance review before production use.</p>
<?php endif; ?></section>

<section class="workspace-card"><h2>Finance agreement history</h2>
<?php if(!$financeOffers): ?><p class="muted">No finance agreements yet.</p><?php endif; ?>
<?php foreach($financeOffers as $o): $ot=license_finance_offer_terms($o);$os=license_finance_offer_status($o); ?>
<article class="workspace-version"><h3><?=esc($o['title'].' · '.$o['client_name'])?></h3><p><?=esc($o['project_title'])?> · <strong><?=esc($os)?></strong> · <?=esc(license_finance_apr_label((int)$o['apr_basis_points']))?> APR · <?=(int)$o['installments']?> × $<?=esc(number_format((int)$ot['installment_amount_cents']/100,2))?></p>
<p>Portal: <code><?=esc(license_finance_offer_portal_url($o['id']))?></code></p><p>Terms: <code><?=esc($o['terms_sha256'])?></code></p>
<?php if($o['signed_at']!==null): ?><p>Signed by <?=esc((string)$o['signed_name'])?> · <?=esc((string)$o['signed_email'])?> · <?=esc((string)$o['signed_at'])?> UTC</p><?php endif; ?>
<?php if($os==='offered'): ?><form method="post"><?php admin_action('studio_license_finance_offer_withdraw'); ?><input type="hidden" name="finance_id" value="<?=esc($o['id'])?>"><?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Withdraw unsigned offer</button></form><?php endif; ?>
<?php if(in_array($os,['offered','signed'],true)&&$financeMailAccounts): ?><form method="post"><?php admin_action('studio_license_finance_offer_email'); ?><input type="hidden" name="finance_id" value="<?=esc($o['id'])?>"><label>Send from<select name="sender" required><?php foreach($financeMailAccounts as $m): ?><option value="<?=esc($m['id'].':'.$m['revision'])?>"><?=esc($m['label'].' · '.$m['address'])?></option><?php endforeach; ?></select></label><button class="btn outline">Prepare agreement email</button></form><?php endif; ?>
</article><?php endforeach; ?></section>

<section class="workspace-card"><h2>Financing automation</h2>
<p>Preferred shared-host scheduler: <code><?=esc(CWP_CODE_ROOT.'/app/jobs/run.php')?></code>. Run it at least daily; the existing combined worker automatically includes financing after this feature is prepared. Use <code><?=esc(CWP_CODE_ROOT.'/app/jobs/finance.php')?></code> only as a dedicated fallback and do not schedule both.</p>
<?php if($financeSchedulerLastRun<1): ?>
<p class="notice warning"><strong>No financing scheduler run has been observed.</strong> Configure the shared-host cron before relying on automatic installment issuance, grace-period suspension, recovery links, or payoff completion.</p>
<?php else: $financeSchedulerAge=max(0,time()-$financeSchedulerLastRun); ?>
<p>Last scheduler run: <strong><?=esc(gmdate('Y-m-d H:i:s',$financeSchedulerLastRun))?> UTC</strong> · state <strong><?=esc($financeSchedulerLastState?:'unknown')?></strong> · errors <strong><?=$financeSchedulerLastErrors?></strong><?php if($financeSchedulerLastSuccess>0): ?> · last success <strong><?=esc(gmdate('Y-m-d H:i:s',$financeSchedulerLastSuccess))?> UTC</strong><?php endif; ?></p>
<?php if($financeSchedulerLastState==='partial'||$financeSchedulerLastErrors>0): ?>
<p class="notice error">The latest financing scheduler run needs owner review. Automatic financing state may be incomplete until the underlying error is resolved and the worker succeeds.</p>
<?php elseif($financeSchedulerAge>129600): ?>
<p class="notice warning">The last observed financing scheduler run is more than 36 hours old. Check the hosting cron before relying on payment suspension or payoff automation.</p>
<?php else: ?>
<p class="notice info">Financing scheduler activity has been observed recently.</p>
<?php endif; endif; ?>
</section>
<?php endif; ?>

<?php if($financeOffersReady&&(!$financeGatewayReady||!$financeRecoveryReady)): ?>
<section class="workspace-card"><h2>Prepare financing card processing</h2><p>Create durable one-time charge and finite-subscription fencing. This setup does not enable production charging.</p><form method="post"><?php admin_action('studio_license_finance_gateway_setup');admin_input('current_password','Owner password','','password','required autocomplete="current-password"');?><button class="btn gold">Prepare finance gateway state</button></form></section>
<?php elseif($financeGatewayReady): ?>
<section class="workspace-card"><h2>Financing payment status</h2><p>Unified Authorize.Net mode: <strong><?=esc((string)setting('software_gateway_mode','disabled'))?></strong>.</p>
<?php $fCode=defined('CWP_FINANCE_PRODUCTION_PAYMENTS')&&CWP_FINANCE_PRODUCTION_PAYMENTS===true;$fReview=setting('finance_gateway_production_reviewed')==='1'; ?>
<p><strong><?=$fCode?'Finance code gate enabled':'Finance code gate locked'?></strong> · <strong><?=$fReview?'Owner review recorded':'Owner review not recorded'?></strong>.</p>
<form method="post"><?php admin_action('studio_license_finance_gateway_review'); ?><label class="check"><input type="checkbox" name="confirm" value="1" <?=$fReview?'checked':''?>>Financing-production review completed; I understand this alone does not enable live charging.</label><?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Save financing production review</button></form></section>
<?php endif; ?>
<?php if($financeGatewayReady): ?>
<section class="workspace-card"><h2>Financing payment reconciliation</h2>
<p>Use these only after independently locating the exact transaction/subscription in Authorize.Net. CajunWebPro re-fetches gateway facts before changing local state.</p>
<?php if($financeReplacementReviews): ?><h3>Unresolved replacement subscriptions</h3>
<p>These obligations remain open after payoff. Locate the existing successor in the original merchant account; recovery verifies its reserved signed contract and retires it when payments have made it obsolete. An unknown response must never be retried as another create.</p>
<?php foreach($financeReplacementReviews as $r): ?><div class="workspace-version"><p><?=esc($r['name'].' · '.$r['title'])?> · <?=esc($r['state'])?> · predecessor <?=esc($r['old_gateway_subscription_id'])?> · reserved <?=esc($r['created_at'])?> UTC</p>
<form method="post"><?php admin_action('studio_license_finance_subscription_reconcile'); ?><input type="hidden" name="finance_id" value="<?=esc($r['offer_id'])?>"><?php admin_input('gateway_subscription_id',$r['dispatched_at']===null?'Retained predecessor ID (no create was sent)':'Verified existing successor ID',(string)($r['gateway_subscription_id']??($r['dispatched_at']===null?$r['old_gateway_subscription_id']:'')),'text','required pattern="[0-9]{1,25}" maxlength="25"'); ?><?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Recover retained subscription</button></form></div><?php endforeach; endif; ?>
<?php if($financeCollectionReviews): ?><h3>Verified collections needing accounting review</h3>
<p>These gateway charges are retained separately because automatic allocation could duplicate or exceed an invoice payment. Review the original receipt and gateway transaction before recording an allocation or arranging a refund. Subscription retirement does not erase these collections or change permanent payoff.</p>
<?php foreach($financeCollectionReviews as $r): ?><div class="workspace-version"><p><?=esc($r['name'].' · '.$r['title'])?> · $<?=esc(number_format((int)$r['amount_cents']/100,2))?> · transaction <?=esc($r['gateway_transaction_id'])?> · subscription <?=esc($r['gateway_subscription_id'])?> · installment <?=(int)$r['period_index']+1?><?php if($r['invoice_id']!==null): ?> · invoice <?=(int)$r['invoice_id']?><?php endif; ?> · <?=esc($r['environment'])?></p></div><?php endforeach; endif; ?>
<p class="hint">Older ambiguous replacements without a retained original contract require manual reconciliation in the original merchant account. Existing records are preserved; an original reservation cannot be inferred safely.</p>
<h3>One-time finance charges</h3>
<?php if(!$financeChargeReviews): ?><p class="muted">No financing one-time charges require review.</p><?php endif; ?>
<?php foreach($financeChargeReviews as $r): ?><div class="workspace-version"><p><?=esc($r['name'].' · '.$r['title'])?> · invoice <?=(int)$r['invoice_id']?> · <?=esc($r['status'])?></p>
<form method="post"><?php admin_action('studio_license_finance_charge_reconcile'); ?><input type="hidden" name="invoice_id" value="<?=(int)$r['invoice_id']?>"><?php admin_input('transaction_id','Verified transaction ID',(string)($r['transaction_id']??''),'text','required pattern="[0-9]{5,30}" maxlength="30"'); ?><?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Reconcile finance charge</button></form></div><?php endforeach; ?>
<h3>Financing subscriptions</h3>
<?php if(!$financeSubscriptionReviews): ?><p class="muted">No financing subscriptions require review.</p><?php endif; ?>
<?php foreach($financeSubscriptionReviews as $r): ?><div class="workspace-version"><p><?=esc($r['name'].' · '.$r['title'])?> · <?=esc($r['status'])?></p>
<form method="post"><?php admin_action('studio_license_finance_subscription_reconcile'); ?><input type="hidden" name="finance_id" value="<?=esc($r['offer_id'])?>"><?php admin_input('gateway_subscription_id','Verified subscription ID',(string)($r['gateway_subscription_id']??''),'text','required pattern="[0-9]{1,25}" maxlength="25"'); ?><?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Reconcile subscription</button></form></div><?php endforeach; ?>
<h3>Missed recurring transaction</h3><form method="post"><?php admin_action('studio_license_finance_subscription_charge_reconcile'); ?><?php admin_input('transaction_id','Verified recurring transaction ID','','text','required pattern="[0-9]{5,30}" maxlength="30"'); ?><?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?><button class="btn outline">Reconcile recurring payment</button></form>
</section>
<?php endif; ?>
<?php if($softwareReady): ?>
<section class="workspace-card" id="software-payments">
<h2>Authorize.net payment configuration</h2>
<p>Checkout uses the existing encrypted payment credentials. Sandbox transactions can be tested but will not unlock real licenses. Production charging remains disabled until reviewed and approved.</p>
<p>Current checkout mode: <strong><?=esc((string)setting('software_gateway_mode','disabled'))?></strong></p>
<p>Authorize.net webhook endpoint: <code><?=esc(site_url('api/software-webhook.php'))?></code></p>
<p class="hint">Handled by this build: verified capture transactions, refund/void reversals, and subscription lifecycle notifications. Configure the merchant account to send only to the HTTPS endpoint shown above.</p>
<?php
$productionCodeGate=defined('CWP_SOFTWARE_PRODUCTION_PAYMENTS')&&CWP_SOFTWARE_PRODUCTION_PAYMENTS===true;
$productionOwnerReview=setting('software_gateway_production_reviewed')==='1';
?>
<p>Production activation prerequisites:
<strong><?=($productionCodeGate?'Code gate enabled':'Code gate locked')?></strong> ·
<strong><?=($productionOwnerReview?'Owner review recorded':'Owner review not recorded')?></strong>.
Both must be present before production settings can be read; this page still offers only disabled/sandbox modes.</p>
<form method="post"><?php admin_action('software_gateway_select'); ?>
<label>Payment mode<select name="gateway_mode">
<option value="disabled">Disabled — do not take card payments</option>
<option value="sandbox">Sandbox — test without fulfilling paid orders</option>
</select></label>
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn gold">Save software payment mode</button></form>
<?php if(staff_can('staff.manage')): ?>
<form method="post"><?php admin_action('software_gateway_production_review'); ?>
<input type="hidden" name="confirm" value="<?=($productionOwnerReview?'0':'1')?>">
<?php admin_input('current_password','Owner password for production review','','password','required autocomplete="current-password"'); ?>
<p class="hint">This records review only. It never adds production to the checkout-mode selector. Approval is refused unless the code-level production-payment gate is intentionally enabled in a reviewed release.</p>
<button class="btn outline"><?=($productionOwnerReview?'Clear production review':'Record production review')?></button>
</form>
<?php endif; ?>
</section>
<section class="workspace-card">
<h2>Customer domain replacement policy</h2>
<p>Set how long a customer must wait before moving the same software license again. Use 0 only if you intentionally want no cooldown.</p>
<form method="post"><?php admin_action('software_domain_policy'); ?>
<?php admin_input('domain_cooldown_hours','Cooldown hours',(string)setting('software_domain_change_cooldown_hours','24'),'number','required min="0" max="720"'); ?>
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn gold">Save domain policy</button></form>
</section>
<?php if(staff_can('staff.manage')): ?>
<section class="workspace-card" id="software-policies">
<h2>Software entitlement policies</h2>
<p>Configure rights that are snapshotted when a new software license is issued. Changing a policy does not rewrite existing customer entitlements. Update months 0 means lifetime updates while the license itself remains valid.</p>
<form method="get"><?php studio_hidden('view','studio-licenses'); ?><label>Find software by title or SKU<input type="search" name="software_product_search" maxlength="80" value="<?=esc($softwareProductSearch)?>" placeholder="Product title or exact SKU"></label><button class="btn outline">Find software</button><?php if($softwareProductSearch!==''): ?> <a class="btn outline" href="<?=esc(admin_url('studio-licenses'))?>#software-policies">Clear search</a><?php endif; ?></form>
<p class="hint">Results are limited to 100 matching products. Search makes every current or future software product reachable without rendering an unbounded administration page.</p>
<?php if(!$softwarePolicyProducts): ?><p class="muted"><?=$softwareProductSearch===''?'Create a software catalog product before defining entitlement policy.':'No software product matches this search.'?></p><?php endif; ?>
<?php foreach($softwarePolicyProducts as $policyProduct): $policy=software_product_policy_admin_state((int)$policyProduct['id']); ?>
<form method="post" style="margin-bottom:1.5rem">
<?php admin_action('software_product_policy'); ?>
<input type="hidden" name="product_id" value="<?=(int)$policyProduct['id']?>">
<input type="hidden" name="revision" value="<?=(int)$policy['revision']?>">
<h3><?=esc($policyProduct['title'].' · '.$policyProduct['sku'])?></h3>
<?php if($policy['invalid']): ?><p class="notice warning">This stored policy is malformed. The product is hidden from public sale and new issuance. Review every value below and save a replacement; existing licenses remain unchanged.</p><?php endif; ?>
<?php admin_input('module_key','Module key',(string)$policy['module_key'],'text','maxlength="80" placeholder="optional-module-key"'); ?>
<?php admin_input('dependencies','Dependency SKUs',implode(', ',$policy['dependency_skus']),'text','maxlength="1200" placeholder="SOFTWARE-BASE, SOFTWARE-ADDON"'); ?>
<label>Update entitlement months
<input type="number" name="update_months" min="0" max="120" required value="<?=(int)$policy['update_months']?>">
</label>
<label>Maximum concurrent installations
<input type="number" name="max_installations" min="1" max="25" required value="<?=(int)$policy['max_installations']?>">
</label>
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<p class="hint">Current policy revision <?=(int)$policy['revision']?>. Existing issued licenses retain their prior revision, update cutoff, and installation limit.</p>
<button class="btn gold">Save software policy</button>
</form>
<?php endforeach; ?>
</section>
<?php endif; ?>
<?php endif; ?>
<div class="workspace-grid">
<section class="workspace-card" id="license-create" aria-labelledby="license-create-title">
<h2 id="license-create-title"><?=$softwareReady?'Issue a customer license':'Create a license'?></h2>
<?php if($softwareReady): ?>
<p>Add software once, then use this guided flow to issue a separate license. Every current and future software product can use a one-time, monthly, or annual catalog term. This does not charge the customer, create automatic renewal, send a message, or contact a provider.</p>
<?php $wizardStep=(int)$licenseWizard['step'];$licenseWizardSteps=['Software','Edition','License type','Customer','Restrictions','Review'];admin_component_wizard_steps($licenseWizardSteps,$wizardStep); ?>
<?php $manageCustomersHref=base_path().'/admin/index.php?'.http_build_query(['view'=>'studio-clients']);
if(!$licenseWizardCatalog['groups']): admin_component_notice('info','No issuable software is available','Add software, save its licensing policy, and approve a customer release before issuing a license.');
else: if(!$softwareCustomers): admin_component_notice('info','No active customer is available','Create one in Step 4 below, or reactivate an existing customer in the protected client workflow.',[['href'=>$manageCustomersHref,'label'=>'Manage customers']]);endif; ?>
<section class="admin-form-section" aria-labelledby="license-wizard-step-title">
<header><h2 id="license-wizard-step-title">Step <?=$wizardStep?> of 6 — <?=esc([1=>'Select software',2=>'Select edition',3=>'Select license type',4=>'Select or create customer',5=>'Configure domain, duration and restrictions',6=>'Review and generate'][$wizardStep])?></h2>
<p><?=esc([1=>'Choose the software this key will authorize.',2=>'Choose the customer-facing edition. Current ungrouped catalog products remain separate and are never guessed from their names or internal codes.',3=>'Choose the billing option and the kind of license to create.',4=>'Associate the license with an active customer record.',5=>'Set the domain and expiration, or document the controlled purpose for an internal staging key.',6=>'Review every value. The next action still performs a fresh policy and release review before an ordinary customer key is created.'][$wizardStep])?></p></header>
<?php if($wizardStep===1): ?>
<?php $softwareOptions=[''=>'Choose from the first 100 active products…'];foreach($licenseWizardCatalog['groups'] as $group)$softwareOptions[$group['key']]=$group['name']; ?>
<form method="post" data-admin-unsaved-warning><?php admin_action('software_license_wizard');studio_hidden('wizard_token',$licenseWizard['token']);studio_hidden('wizard_step','1'); ?>
<?php admin_component_select('license-wizard-step-1','software_key','Software',$softwareOptions,$licenseWizard['software_key'],[],'Choose a current software family, or use the exact catalog SKU field below for a later eligible product.','',['summary'=>'Select the software family this license will authorize. Retired or incomplete products are not available.']); ?>
<?php admin_component_input('license-wizard-step-1','catalog_sku','Or enter an exact software SKU',(string)$licenseWizard['catalog_sku'],'text',['maxlength'=>60,'pattern'=>'[A-Za-z0-9][A-Za-z0-9_-]{1,59}','placeholder'=>'SOFTWARE-PRODUCT-YEAR'],'This bounded lookup makes future active software reachable without loading an unbounded catalog.','',['summary'=>'Use this advanced lookup only when the intended eligible product does not appear in the first 100 active software records.']); ?>
<button class="btn gold" name="wizard_move" value="next">Continue to edition</button></form>
<?php elseif($wizardStep===2): $wizardGroup=$licenseWizardCatalog['groups'][$licenseWizard['software_key']]; ?>
<?php $editionOptions=[''=>'Choose edition…'];foreach($wizardGroup['editions'] as $edition)$editionOptions[$edition['key']]=$edition['name']; ?>
<form method="post" data-admin-unsaved-warning><?php admin_action('software_license_wizard');studio_hidden('wizard_token',$licenseWizard['token']);studio_hidden('wizard_step','2'); ?>
<p class="admin-callout"><strong><?=esc($wizardGroup['name'])?></strong><br>Choose one edition. Normalized catalog relationships group billing options under their software and edition. Preserved products without a normalized relationship remain available as separate compatibility editions.</p>
<?php admin_component_select('license-wizard-step-2','edition_key','Edition',$editionOptions,$licenseWizard['edition_key'],['required'=>true],'Choose the customer-facing edition governed by its saved licensing rules.','',['summary'=>'An edition groups its one-time, monthly, and annual billing options under one licensing policy.']); ?>
<button class="btn gold" name="wizard_move" value="next">Continue to license type</button></form>
<?php elseif($wizardStep===3): $wizardGroup=$licenseWizardCatalog['groups'][$licenseWizard['software_key']];$wizardEdition=$wizardGroup['editions'][$licenseWizard['edition_key']]; ?>
<?php $billingOptions=[''=>'Choose billing option…'];foreach($wizardEdition['offers'] as $offer)$billingOptions[$offer['sku']]=$offer['term_label'];$licenseTypeOptions=['standard'=>'Lifetime customer license','trial'=>'Trial license','temporary'=>'Temporary / paid-through license','master'=>'Internal staging master (owner-only)']; ?>
<form method="post" data-admin-unsaved-warning><?php admin_action('software_license_wizard');studio_hidden('wizard_token',$licenseWizard['token']);studio_hidden('wizard_step','3'); ?>
<?php admin_component_select('license-wizard-step-3','product_id','Billing option',$billingOptions,$licenseWizard['product_id'],['required'=>true],'Monthly and annual manual keys must be finite paid-through licenses. This wizard never enrolls automatic renewal.','',['summary'=>'One-time is nonrenewing. Monthly and annual manual keys record a finite paid-through entitlement; only customer-authorized checkout can enroll automatic renewal.']); ?>
<?php admin_component_select('license-wizard-step-3','license_type','License type',$licenseTypeOptions,$licenseWizard['license_type'],['required'=>true],'Choose the entitlement category; the next steps enforce its domain and expiration rules.','',['summary'=>'Lifetime is limited to one-time products. Trial and temporary licenses expire. Internal staging masters are owner-only controlled-test keys.']); ?>
<button class="btn gold" name="wizard_move" value="next">Continue to customer</button></form>
<?php elseif($wizardStep===4): ?>
<?php $customerOptions=[''=>'Choose an active customer…'];foreach($softwareCustomers as $id=>$name)$customerOptions[(string)(int)$id]=$name; ?>
<form method="post" data-admin-unsaved-warning><?php admin_action('software_license_wizard');studio_hidden('wizard_token',$licenseWizard['token']);studio_hidden('wizard_step','4'); ?>
<?php admin_component_select('license-wizard-step-4','customer_id','Customer',$customerOptions,(string)$licenseWizard['customer_id'],['required'=>true],'Only active customer accounts appear here.','',['summary'=>'The license and its retained entitlement will belong to this customer account.']); ?>
<?php admin_component_input('license-wizard-step-4','licensee_name','Licensee display name',(string)$licenseWizard['licensee_name'],'text',['maxlength'=>190],'Optional; defaults to the selected customer.','',['summary'=>'This is the human-readable name displayed with the license; it does not change account ownership.']); ?>
<button class="btn gold" name="wizard_move" value="next"<?=$softwareCustomers?'':' disabled'?>>Continue to restrictions</button></form>
<section class="admin-form-section" aria-labelledby="license-new-customer-title"><header><h3 id="license-new-customer-title">Create and select a customer</h3><p>Create one active customer record without leaving the license wizard. This does not create a login, invitation, email, notification, payment, or license.</p></header>
<form method="post" data-admin-unsaved-warning><?php admin_action('software_license_customer_create');studio_hidden('wizard_token',$licenseWizard['token']);studio_hidden('wizard_step','4'); ?>
<?php admin_component_input('license-customer-create','new_customer_name','Customer name',$licenseCustomerAttemptName,'text',['required'=>true,'maxlength'=>120,'autocomplete'=>'name'],'Use the customer or organization name that should own the future license.','',['summary'=>'This creates an active customer record only. Account access still requires the separate protected invitation workflow.']); ?>
<?php admin_component_input('license-customer-create','new_customer_email','Customer email',$licenseCustomerAttemptEmail,'email',['required'=>true,'maxlength'=>190,'autocomplete'=>'email'],'The email must not already belong to a customer or additional contact. No message is sent.','',['summary'=>'The address identifies the customer account. Creating it here never sends an invitation, verification, or other message.']); ?>
<div class="admin-page-actions" style="justify-content:flex-start"><button class="btn gold">Create and select customer</button><a class="btn outline" href="<?=esc(admin_url('studio-clients'))?>">Manage or reactivate customers</a></div></form></section>
<?php elseif($wizardStep===5): $wizardSelected=software_license_wizard_selected($licenseWizardCatalog,$licenseWizard);$wizardRules=$wizardSelected['edition']['rules'];$wizardRulesBlocked=$licenseWizard['license_type']!=='master'&&is_array($wizardRules)&&$wizardRules['domain_mode']!=='required'; ?>
<form method="post" data-admin-unsaved-warning><?php admin_action('software_license_wizard');studio_hidden('wizard_token',$licenseWizard['token']);studio_hidden('wizard_step','5'); ?>
<?php if($licenseWizard['license_type']==='master'): ?>
<p class="notice warning"><strong>Internal staging master.</strong> This product-specific key authorizes any domain and must never be delivered through a customer portal, bundle, email, or public document.</p>
<?php admin_component_input('license-wizard-step-5','master_purpose','Owner-reviewed purpose',(string)$licenseWizard['master_purpose'],'text',['minlength'=>10,'maxlength'=>200,'required'=>true,'placeholder'=>'Internal QA or release validation'],'Required for owner review before this controlled key can be issued.','',['summary'=>'Record the exact internal QA or release-validation purpose. This owner-only key is domain-free and must not be delivered through a customer portal, bundle, message, or public document.']); ?>
<?php else: ?>
<?php admin_component_input('license-wizard-step-5','domain','Registered domain',(string)$licenseWizard['domain'],'text',['maxlength'=>253,'required'=>true,'placeholder'=>'example.com'],'Domain Lock restricts this license to the specified website. Use the customer’s ASCII/Punycode domain without a path.','',['summary'=>'The saved edition policy requires the license to match this registered installation domain. Do not include a scheme or path.']); ?>
<?php admin_component_input('license-wizard-step-5','expires_at','Expiration in UTC',(string)$licenseWizard['expires_at'],'datetime-local',$licenseWizard['license_type']==='standard'?[]:['required'=>true],$licenseWizard['license_type']==='standard'?'Lifetime licenses must leave this blank.':'Required and must be in the future.','',['summary'=>'Trial and temporary licenses require a future expiration. Monthly and annual customer keys use it as the paid-through cutoff; it does not schedule or collect a renewal. A lifetime one-time license must leave it blank.']); ?>
<?php if(is_array($wizardRules)&&$wizardRules['domain_mode']!=='required'): ?><p class="notice warning">This edition uses optional or domain-free licensing. Current manual entitlement storage cannot represent that rule safely, so issuance remains unavailable pending resolver integration.</p>
<?php elseif(is_array($wizardRules)&&$wizardRules['license_duration_days']>0): ?><p class="notice info">This edition limits a manual license to <?=(int)$wizardRules['license_duration_days']?> days from issuance. Choose Trial or Temporary and keep the expiration within that cap.</p><?php endif; ?>
<?php if(is_array($wizardRules)&&$wizardRules['domain_mode']==='required'): ?><p class="notice info">The exact edition rule revision, installation and lifetime-activation limits, update/support periods, and environment allowances will be retained with this license.</p><?php endif; ?>
<?php admin_component_context_panel('Installation and update limits','The installation limit caps concurrent active installations. Update entitlement controls which published releases remain eligible. Both come from the reviewed edition policy and are snapshotted when the license is issued.',['The final review loads the current saved product policy and latest approved release.','This wizard does not override those owner-reviewed rules.']); ?>
<?php endif; ?><button class="btn gold" name="wizard_move" value="next"<?=$wizardRulesBlocked?' disabled':''?>>Continue to review</button></form>
<?php else: $wizardReview=software_license_wizard_review_values($licenseWizardCatalog,$licenseWizard);$wizardCustomer=$softwareCustomers[$licenseWizard['customer_id']]??null; ?>
<div class="admin-summary-panel"><h3>License summary</h3><dl>
<dt><strong>Software</strong></dt><dd><?=esc($wizardReview['software']['name'])?></dd><dt><strong>Edition</strong></dt><dd><?=esc($wizardReview['edition']['name'])?></dd><dt><strong>Billing option</strong></dt><dd><?=esc($wizardReview['billing_label'])?></dd><dt><strong>License type</strong></dt><dd><?=esc($licenseWizard['license_type']==='master'?'Internal staging master':ucfirst((string)$licenseWizard['license_type']))?></dd><dt><strong>Customer / reference account</strong></dt><dd><?=esc((string)($wizardCustomer??'Customer is no longer active'))?></dd><dt><strong>Domain</strong></dt><dd><?=esc($licenseWizard['domain']!==''?$licenseWizard['domain']:'Not domain-bound')?></dd><dt><strong>Expiration</strong></dt><dd><?=esc($licenseWizard['license_type']==='master'?'Not applicable to this internal master key':($licenseWizard['expires_at']!==''?$licenseWizard['expires_at'].' UTC':'No expiration'))?></dd><dt><strong>Renewal</strong></dt><dd><?=esc($wizardReview['renewal'])?></dd>
<?php if($licenseWizard['license_type']==='master'): ?><dt><strong>Exact internal purpose</strong></dt><dd><?=esc($licenseWizard['master_purpose'])?></dd><?php endif; ?>
</dl>
<?php if($wizardCustomer===null): ?><p class="notice warning">The selected customer is no longer active. Go back and choose an active customer.</p>
<?php elseif($licenseWizard['license_type']==='master'&&is_array($licenseMasterIntent)&&software_license_master_intent_matches_state($licenseMasterIntent,$licenseWizard)): ?><form method="post"><?php admin_action('software_license_master_issue');studio_hidden('master_review_token',$licenseMasterIntent['token']);admin_input('current_password','Current owner password','','password','required autocomplete="current-password"');admin_check('confirm','I reviewed this exact product, reference customer, licensee, purpose and current policy. Issue one internal key without a purchase, subscription, message or provider operation.',false);?><button class="btn gold">Issue this exact internal staging key</button></form>
<?php elseif($licenseWizard['license_type']==='master'): ?><p class="notice warning">This internal master review expired or changed. Go back and review the restrictions again before issuing a key.</p>
<?php else: ?><form method="post"><?php admin_action('software_license_review');studio_hidden('product_id',$licenseWizard['product_id']);studio_hidden('customer_id',(string)$licenseWizard['customer_id']);studio_hidden('license_type',$licenseWizard['license_type']);studio_hidden('licensee_name',$licenseWizard['licensee_name']);studio_hidden('domain',$licenseWizard['domain']);studio_hidden('expires_at',$licenseWizard['expires_at']);?><p class="hint">Continue to a fresh exact policy/release review. A key is created only after the separate confirmation on that review.</p><button class="btn gold">Continue to exact policy review</button></form><?php endif; ?></div>
<?php endif; ?>
<?php if($wizardStep>1): ?><form method="post" class="admin-page-actions" style="justify-content:flex-start;margin-top:16px"><?php admin_action('software_license_wizard');studio_hidden('wizard_token',$licenseWizard['token']);studio_hidden('wizard_step',(string)$wizardStep);?><button class="btn outline" name="wizard_move" value="back">Previous</button><button class="btn outline" name="wizard_move" value="restart">Start over</button></form><?php endif; ?>
</section>
<?php endif; ?>
<details<?=$quickIssueRecovery?' open':''?>><summary>Advanced quick issue for experienced administrators</summary><p class="hint">This retained one-page path uses the same exact review and issuance controls. The guided wizard above is recommended for ordinary administration.</p>
<?php if(!$softwareLicenseProducts): ?><p class="notice info"><strong><?=$softwareProductSearch===''?'No registered software is available.':'No active software product matches this search.'?></strong> <?=$softwareProductSearch===''?'<a href="'.esc(admin_url('catalog',['software_wizard_step'=>1])).'#software-onboarding">Add software with the guided wizard</a>, then return here.':'Clear or refine the software search above.'?></p>
<?php elseif(!$softwareCustomers): ?><p class="notice info"><strong>No active customer is available.</strong> <a href="<?=esc(admin_url('studio-clients'))?>">Create or reactivate a customer</a>, then return here.</p>
<?php else: ?>
<form method="post" data-customer-license-review>
<?php admin_action('software_license_review'); ?>
<label for="software_license_product">1. Software product</label>
<select name="product_id" id="software_license_product" required>
<option value="">Choose registered software…</option>
<?php foreach($softwareLicenseProducts as $product): ?><option value="<?=esc($product['sku'])?>" data-billing-term="<?=esc($product['term'])?>"<?=$licenseForm['product_id']===$product['sku']?' selected':''?>><?=esc($product['title'].' · '.ucfirst($product['term']).' · '.$product['sku'])?></option><?php endforeach; ?>
</select>
<details><summary>What is a software product?</summary><p>It is the reusable product record containing files, versions and license settings. A customer license is one customer's separate right to use that product.</p></details>
<label for="software_license_customer">2. Customer</label>
<select name="customer_id" id="software_license_customer" required data-license-customer>
<option value="">Choose an active customer…</option>
<?php foreach($softwareCustomers as $id=>$name): ?><option value="<?=esc($id)?>" data-customer-name="<?=esc($name)?>"<?=$licenseForm['customer_id']===(string)$id?' selected':''?>><?=esc($name)?></option><?php endforeach; ?>
</select>
<p class="hint">The licensee name is filled from the selected customer; it is shown on the review step before issuance.</p>
<label>3. License type<select name="license_type" data-license-type><option value="standard"<?=$licenseForm['license_type']==='standard'?' selected':''?>>Standard — no expiration (one-time product)</option><option value="trial"<?=$licenseForm['license_type']==='trial'?' selected':''?>>Trial — expires</option><option value="temporary"<?=$licenseForm['license_type']==='temporary'?' selected':''?>>Temporary paid-through grant — expires</option></select></label>
<p class="hint">For a monthly or annual product, choose Temporary and record the already-authorized paid-through expiration. This owner-issued grant is nonrenewing; use customer checkout for automatic renewal.</p>
<label>Installation domain<input type="text" name="domain" maxlength="253" required value="<?=esc($licenseForm['domain'])?>" placeholder="example.com"></label>
<label>Expiration in UTC <span class="hint">Required for trial and temporary; leave blank for standard.</span><input type="datetime-local" name="expires_at" value="<?=esc($licenseForm['expires_at'])?>" data-license-expiry></label>
<details><summary>What will be reviewed?</summary><p>The next step shows the exact customer, product, domain, type, expiry, current installation/update policy, dependencies and latest approved customer release before any key is created.</p></details>
<button class="btn gold">Review customer license</button>
</form>
<?php endif; ?>
</details>
<?php if($licenseReviewSnapshot): $reviewPolicy=$licenseReviewSnapshot['policy'];$reviewRelease=$licenseReviewSnapshot['release']; ?>
<article class="workspace-version" aria-labelledby="license-review-title">
<h3 id="license-review-title">4. Review exact customer license</h3>
<dl>
<dt><strong>Software product</strong></dt><dd><a href="<?=esc(admin_url('catalog',['id'=>$licenseReviewSnapshot['product']['id']]))?>#product-editor"><?=esc($licenseReviewSnapshot['product']['title'])?></a> · <?=esc($licenseReviewSnapshot['product']['sku'])?></dd>
<dt><strong>Billing cadence</strong></dt><dd><?=esc(match($licenseReviewSnapshot['product']['billing_term']){'month'=>'Monthly','year'=>'Annual',default=>'One-time'})?><?=$licenseReviewSnapshot['product']['billing_term']==='once'?'':' · owner-issued paid-through grant; automatic renewal is not enrolled by this action'?></dd>
<dt><strong>Customer</strong></dt><dd>#<?=(int)$licenseReviewSnapshot['customer']['id']?> · <?=esc($licenseReviewSnapshot['customer']['name'])?>
<?php if(isset($licenseReviewSnapshot['customer']['email'])): ?><br><?=esc($licenseReviewSnapshot['customer']['email'])?><?php endif; ?></dd>
<dt><strong>Domain</strong></dt><dd><?=esc($licenseReviewSnapshot['license']['domain'])?></dd>
<dt><strong>Type / licensee</strong></dt><dd><?=esc(ucfirst($licenseReviewSnapshot['license']['type']))?> · <?=esc($licenseReviewSnapshot['license']['licensee'])?></dd>
<dt><strong>Expires</strong></dt><dd><?=esc($licenseReviewSnapshot['license']['expires_at']??'Never')?></dd>
<dt><strong>License settings</strong></dt><dd><?=(int)$reviewPolicy['max_installations']?> concurrent installation<?=((int)$reviewPolicy['max_installations']===1?'':'s')?> · <?=$reviewPolicy['update_months']===0?'lifetime updates':(int)$reviewPolicy['update_months'].' months of updates'?> · revision <?=(int)$reviewPolicy['revision']?></dd>
<dt><strong>Required software</strong></dt><dd><?=$reviewPolicy['dependency_skus']?esc(implode(', ',$reviewPolicy['dependency_skus'])):'None'?></dd>
<dt><strong>Approved customer release</strong></dt><dd><?=$reviewRelease?'v'.esc($reviewRelease['version']).' · '.esc($reviewRelease['title']):'No customer-visible release yet'?></dd>
<?php if(isset($reviewRelease['sha256'])): ?>
<dt><strong>Package SHA-256</strong></dt><dd><code style="overflow-wrap:anywhere"><?=esc($reviewRelease['sha256'])?></code></dd>
<?php endif; ?>
</dl>
<?php if(!$reviewRelease): ?><p class="notice warning"><strong>License issuance is unavailable until a customer release is approved.</strong> <a href="<?=esc(admin_url('catalog',['software_product'=>$licenseReviewSnapshot['product']['id']]))?>#software-existing-package-tools">Add another version</a> or review an existing private release below.</p>
<?php else: ?><form method="post"><?php admin_action('software_license_issue');studio_hidden('review_token',$licenseReview['token']);admin_check('confirm','I reviewed this customer, product, billing cadence, domain and license policy. Issue this license without a charge, automatic renewal, or message.',false);?><button class="btn gold">5. Issue reviewed license</button></form><?php endif; ?>
<form method="post"><?php admin_action('software_license_review_clear');?><button class="btn outline">Start over</button></form>
</article>
<?php endif; ?>
<?php if(staff_can('staff.manage')): ?><details><summary>Internal master license (owner-only)</summary><p>Use the guided wizard above and choose “Internal staging master.” It binds one exact product, reference customer, licensee, purpose and current policy to a one-use owner review before any key is created.</p></details><?php endif; ?>
<?php else: ?>
<form method="post"><?php admin_action('studio_license_create'); ?>
<label for="customer_id">Customer</label><select name="customer_id" id="customer_id" required><option value="">Choose a customer…</option><?php foreach($customers as $id=>$name): ?><option value="<?=esc($id)?>"><?=esc($name)?></option><?php endforeach; ?></select>
<label for="product_id">Product</label><select name="product_id" id="product_id" required><option value="">Choose a product…</option><?php foreach($products as $key=>$name): ?><option value="<?=esc($key)?>"><?=esc($name)?></option><?php endforeach; ?></select>
<?php if(staff_can('staff.manage')): ?><label><input type="checkbox" name="master" value="1"> Master key — internal testing only</label><?php endif; ?><button class="btn gold">Generate license key</button></form>
<?php endif; ?>
</section>
<?php if($softwareReady): ?>
<section class="workspace-card">
<h2>Create a legacy website license</h2>
<p>Use this only for the original Website Core license types. Software-family products use the advanced software form above so update, installation, dependency, and version entitlements are recorded.</p>
<form method="post">
<?php admin_action('studio_license_create'); ?>
<label for="legacy_customer_id">Customer</label>
<select name="customer_id" id="legacy_customer_id" required>
<option value="">Choose a customer…</option>
<?php foreach($customers as $id=>$name): ?>
<option value="<?= esc($id) ?>"><?= esc($name) ?></option>
<?php endforeach; ?>
</select>
<label for="legacy_product_id">Legacy website product</label>
<select name="product_id" id="legacy_product_id" required>
<option value="">Choose a legacy website product…</option>
<?php foreach($legacyProducts as $key=>$name): ?>
<option value="<?= esc($key) ?>"><?= esc($name) ?></option>
<?php endforeach; ?>
</select>
<?php if(staff_can('staff.manage')): ?>
<label><input type="checkbox" name="master" value="1"> Master key — internal testing only</label>
<?php endif; ?>
<button class="btn outline">Generate legacy website key</button>
</form>
</section>
<?php endif; ?>
</div>

<?php if($softwareReady && staff_can('staff.manage')): ?>
<section class="workspace-card" id="software-downloads"><h2>Publish a software download</h2>
<p>Place a versioned release ZIP in the server's private storage first; never expose a direct public file path or ZIP-inside-ZIP. This form validates the archive and records its SHA-256.</p>
<form method="post"><?php admin_action('software_asset_publish'); ?>
<?php admin_input('sku','Registered software product SKU','','text','required maxlength="60"'); ?>
<?php admin_input('version','Release version','','text','required maxlength="40"'); ?>
<?php admin_input('title','Download title','','text','required maxlength="120"'); ?>
<?php admin_input('private_path','Absolute path under private storage','','text','required maxlength="500"'); ?>
<label><input type="checkbox" name="customer_visible" value="1" checked> Make this version available to entitled customers immediately</label>
<p class="hint">Uncheck to register and verify the immutable ZIP as owner-private. Visibility can be changed later; the recorded file, checksum, size, SKU and version remain immutable.</p>
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn gold">Record verified ZIP</button></form>
<?php $softwareAssets=all('SELECT id,sku,version,title,sha256,byte_size,is_published,released_at,created_at FROM '.table('software_assets').' ORDER BY id DESC LIMIT 50');$productModelReady=software_product_model_ready(); ?>
<?php if($softwareAssets): ?><h3>Versioned software releases</h3><?php endif; ?>
<?php foreach($softwareAssets as $asset): ?>
<?php $normalizedRelease=$productModelReady?one('SELECT id,status FROM '.table('software_product_releases').' WHERE full_asset_id=? OR upgrade_asset_id=? LIMIT 2',[(int)$asset['id'],(int)$asset['id']]):null; ?>
<div class="workspace-card">
<p><strong><?=esc($asset['title'])?></strong> · <?=esc($asset['sku'])?> v<?=esc($asset['version'])?> · <?=number_format((int)$asset['byte_size'])?> bytes</p>
<p><?=((int)$asset['is_published']===1?'Customer-visible':'Owner-private')?> · SHA-256 <code><?=esc($asset['sha256'])?></code> · recorded <?=esc($asset['created_at'])?> UTC<?php if($asset['released_at']!==null): ?> · first customer release <?=esc($asset['released_at'])?> UTC<?php else: ?> · never customer-released<?php endif; ?></p>
<form method="post"><?php admin_action($normalizedRelease?'software_product_release_visibility':'software_asset_visibility'); ?>
<?php if($normalizedRelease): ?><input type="hidden" name="release_id" value="<?=(int)$normalizedRelease['id']?>"><?php else: ?><input type="hidden" name="asset_id" value="<?=(int)$asset['id']?>"><?php endif; ?>
<input type="hidden" name="customer_visible" value="<?=((int)$asset['is_published']===1?'0':'1')?>">
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn outline"><?=((int)$asset['is_published']===1?'Make owner-private':'Make customer-visible')?><?=$normalizedRelease?' (all package roles)':''?></button>
</form>
</div>
<?php endforeach; ?>
</section>
<?php
$notices=all('SELECT n.*,COALESCE(o.sku,origin.sku) AS sku,c.name FROM '.table('software_notices').' n LEFT JOIN '.table('software_orders').' o ON o.invoice_id=n.invoice_id LEFT JOIN '.table('software_subscription_receipts').' r ON r.invoice_id=n.invoice_id LEFT JOIN '.table('software_orders').' origin ON origin.invoice_id=r.subscription_invoice_id JOIN '.table('studio_clients').' c ON c.id=n.client_id WHERE COALESCE(o.id,origin.id) IS NOT NULL ORDER BY n.id DESC LIMIT 30');
?>
<section class="workspace-card"><h2>Reconcile a paid software order</h2>
<p>Retry only an independently verified fully paid invoice. Duplicate licenses and duplicate email notices are refused or reused by the fulfillment service.</p>
<form method="post"><?php admin_action('software_order_fulfill_retry'); ?>
<?php admin_input('invoice_id','Paid software invoice ID','','number','required min="1"'); ?>
<?php admin_input('current_password','Owner password','','password','required'); ?>
<button class="btn outline">Recheck paid order fulfillment</button></form></section>
<section class="workspace-card"><h2>Customer software delivery notices</h2>
<?php foreach($notices as $n): ?>
<div class="workspace-card">
<p><?=esc($n['name'].' · '.$n['sku'])?> · Invoice <?=(int)$n['invoice_id']?> · <?=esc($n['status'])?> · attempts <?=(int)$n['attempts']?> / 10</p>
<?php if($n['last_attempt']!==null): ?><p class="hint">Last attempt <?=esc($n['last_attempt'])?> UTC<?php if($n['last_error']!==''): ?> · <?=esc($n['last_error'])?><?php endif; ?></p><?php endif; ?>
<?php if($n['status']!=='sent'&&(int)$n['attempts']<10): ?>
<form method="post"><?php admin_action('software_notice_retry'); ?>
<input type="hidden" name="invoice_id" value="<?=(int)$n['invoice_id']?>">
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn outline">Retry delivery email</button></form>
<?php elseif($n['status']!=='sent'): ?>
<p class="notice info">Retry budget exhausted. Review mail configuration before resetting the budget.</p>
<form method="post"><?php admin_action('software_notice_reset'); ?>
<input type="hidden" name="invoice_id" value="<?=(int)$n['invoice_id']?>">
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn outline">Reset retry budget</button></form>
<?php endif; ?>
</div>
<?php endforeach; ?>
</section>
<?php
$chargeReviews=all('SELECT ch.invoice_id,ch.status,ch.transaction_id,o.sku,c.name FROM '.table('software_charges').' ch JOIN '.table('software_orders').' o ON o.invoice_id=ch.invoice_id JOIN '.table('studio_clients').' c ON c.id=ch.client_id WHERE ch.status IN (?,?,?) ORDER BY ch.id DESC LIMIT 30',
    ['processing','uncertain','review']);
$reversals=all('SELECT r.*,COALESCE(direct_order.sku,subscription_order.sku) AS sku,c.name FROM '.table('software_payment_reversals').' r LEFT JOIN '.table('software_orders').' direct_order ON direct_order.invoice_id=r.invoice_id LEFT JOIN '.table('software_orders').' subscription_order ON subscription_order.invoice_id=r.subscription_invoice_id LEFT JOIN '.table('studio_clients').' c ON c.id=COALESCE(direct_order.client_id,subscription_order.client_id) ORDER BY r.id DESC LIMIT 30');
$disputes=all('SELECT d.*,COALESCE(direct_order.sku,subscription_order.sku) AS sku,c.name FROM '.table('software_payment_disputes').' d LEFT JOIN '.table('software_orders').' direct_order ON direct_order.invoice_id=d.invoice_id LEFT JOIN '.table('software_orders').' subscription_order ON subscription_order.invoice_id=d.subscription_invoice_id LEFT JOIN '.table('studio_clients').' c ON c.id=COALESCE(direct_order.client_id,subscription_order.client_id) ORDER BY d.id DESC LIMIT 30');
$subscriptionReviewsPage=subscription_admin_page('payment_review');
$subscriptionReviews=$subscriptionReviewsPage['rows'];
$subscriptionChargeCandidatesPage=subscription_admin_page('reconciliation');
$subscriptionChargeCandidates=$subscriptionChargeCandidatesPage['rows'];
?>
<section class="workspace-card"><h2>Uncertain one-time charge reconciliation</h2>
<p>Use this only after confirming the transaction ID in Authorize.net. CajunWebPro re-fetches the gateway transaction and requires the exact invoice number and amount before any paid transition. Sandbox verification never fulfills software.</p>
<?php if(!$chargeReviews): ?><p class="muted">No one-time software charges currently require reconciliation.</p><?php endif; ?>
<?php foreach($chargeReviews as $r): ?>
<div class="workspace-card">
<p><?=esc($r['name'].' · '.$r['sku'])?> · Invoice <?=(int)$r['invoice_id']?> · local state <?=esc($r['status'])?><?php if($r['transaction_id']!==null): ?> · recorded transaction <?=esc($r['transaction_id'])?><?php endif; ?></p>
<form method="post"><?php admin_action('software_charge_reconcile'); ?>
<input type="hidden" name="invoice_id" value="<?=(int)$r['invoice_id']?>">
<?php admin_input('transaction_id','Verified Authorize.net transaction ID',(string)($r['transaction_id']??''),'text','required pattern="[0-9]{5,30}" maxlength="30"'); ?>
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn gold">Reconcile verified charge</button>
</form>
</div>
<?php endforeach; ?>
</section>
<section class="workspace-card"><h2>Merchant dispute / chargeback review</h2>
<p>Credit-card disputes are recorded from independently verified merchant-service-provider evidence. Recording a case places the linked payment or subscription into review; it does not automatically revoke paid-through access.</p>
<form method="post"><?php admin_action('software_dispute_record'); ?>
<?php admin_input('original_transaction_id','Original gateway transaction ID','','text','required pattern="[0-9]{5,30}" maxlength="30"'); ?>
<?php admin_input('case_reference','Merchant dispute case reference','','text','required minlength="5" maxlength="100"'); ?>
<?php admin_input('evidence','Verified MSP evidence / disposition','','text','required minlength="10" maxlength="500"'); ?>
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn gold">Record dispute for review</button></form>
<?php if(!$disputes): ?><p class="muted">No merchant disputes recorded.</p><?php endif; ?>
<?php foreach($disputes as $d): ?>
<p><?=esc(($d['name']??'Unknown customer').' · '.($d['sku']??'Unknown software'))?> · case <?=esc($d['case_reference'])?> · original <?=esc($d['original_transaction_id'])?> · <?=esc($d['evidence'])?></p>
<?php endforeach; ?>
</section>
<section class="workspace-card"><h2>Payment reversal review</h2>
<p>Verified refunds and voids are recorded here for owner review. CajunWebPro does not automatically revoke already-paid access from a reversal notification.</p>
<?php if(!$reversals): ?><p class="muted">No verified software payment reversals recorded.</p><?php endif; ?>
<?php foreach($reversals as $r): ?>
<p><?=esc(($r['name']??'Unknown customer').' · '.($r['sku']??'Unknown software'))?> · <?=esc($r['kind'])?> · event <?=esc($r['gateway_transaction_id'])?> · original <?=esc($r['original_transaction_id'])?><?php if($r['amount_cents']!==null): ?> · $<?=esc(number_format((int)$r['amount_cents']/100,2))?><?php endif; ?></p>
<?php endforeach; ?>
</section>
<section class="workspace-card" id="subscription-transactions"><h2>Recurring transaction reconciliation</h2>
<p>If a signed recurring-payment webhook was missed or arrived before the local ARB identity was linked, enter the verified Authorize.net transaction ID here. CajunWebPro re-fetches transaction details and requires the exact subscription ID, original invoice reference, and amount. Sandbox readback never grants paid access.</p>
<?php if(!$subscriptionChargeCandidates&&$subscriptionChargeCandidatesPage['cursor']!==null): ?><p>No further records on this page.</p><?php elseif(!$subscriptionChargeCandidates): ?><p class="muted">No linked software subscriptions are available for recurring transaction reconciliation.</p><?php endif; ?>
<?php foreach($subscriptionChargeCandidates as $r): ?>
<div class="workspace-card">
<p><?=esc($r['name'].' · '.$r['sku'])?> · Original invoice <?=(int)$r['invoice_id']?> · local state <?=esc($r['status'])?> · Gateway subscription <?=esc((string)$r['gateway_subscription_id'])?></p>
<form method="post"><?php admin_action('software_subscription_charge_reconcile'); ?>
<input type="hidden" name="invoice_id" value="<?=(int)$r['invoice_id']?>">
<?php admin_input('transaction_id','Verified recurring transaction ID','','text','required pattern="[0-9]{5,30}" maxlength="30"'); ?>
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn gold">Reconcile recurring transaction</button>
</form>
</div>
<?php endforeach; ?>
<?php subscription_admin_links($subscriptionChargeCandidatesPage,'subscription-transactions','recurring transactions'); ?>
</section>
<section class="workspace-card" id="subscription-payments"><h2>Subscription payment review</h2>
<p>Interrupted enrollment, interrupted cancellation, failed, suspended, terminated, or reversed recurring payments remain here until an owner resolves the billing state. Paid-through access is not silently revoked.</p>
<?php if(!$subscriptionReviews&&$subscriptionReviewsPage['cursor']!==null): ?><p>No further records on this page.</p><?php elseif(!$subscriptionReviews): ?><p class="muted">No software subscriptions currently require review.</p><?php endif; ?>
<?php foreach($subscriptionReviews as $r): ?>
<div class="workspace-card">
<p><?=esc($r['name'].' · '.$r['sku'])?> · Original invoice <?=(int)$r['invoice_id']?> · local state <?=esc($r['status'])?><?php if($r['gateway_subscription_id']!==null): ?> · Gateway subscription <?=esc((string)$r['gateway_subscription_id'])?><?php endif; ?></p>
<?php if($r['status']==='cancelling'): ?>
<p>Cancellation has not been confirmed locally. Renewals may continue. Check the existing gateway record without sending a second cancellation.</p>
<?php if($r['gateway_subscription_id']!==null): ?>
<form method="post"><?php admin_action('software_subscription_reconcile'); ?>
<input type="hidden" name="verify_cancellation" value="1">
<input type="hidden" name="invoice_id" value="<?=(int)$r['invoice_id']?>">
<input type="hidden" name="gateway_subscription_id" value="<?=esc($r['gateway_subscription_id'])?>">
<button class="btn gold">Verify cancellation for invoice <?=(int)$r['invoice_id']?></button>
</form>
<?php else: ?><p>The original gateway reference is missing. Review the merchant records before proceeding.</p><?php endif; ?>
<?php else: ?>
<form method="post"><?php admin_action('software_subscription_reconcile'); ?>
<input type="hidden" name="invoice_id" value="<?=(int)$r['invoice_id']?>">
<?php admin_input('gateway_subscription_id','Verified Authorize.net subscription ID',(string)($r['gateway_subscription_id']??''),'text','required pattern="[0-9]{1,25}" maxlength="25"'); ?>
<?php admin_input('current_password','Owner password','','password','required autocomplete="current-password"'); ?>
<button class="btn gold">Reconcile gateway subscription</button>
</form>
<?php endif; ?>
</div>
<?php endforeach; ?>
<?php subscription_admin_links($subscriptionReviewsPage,'subscription-payments','payment reviews'); ?>
</section>
<?php endif; ?>
<h2 id="license-register">License register</h2>
<div class="workspace-grid">
<?php foreach($licenses as $lic): ?>
<?php
$domains=license_domains((int)$lic['id']);
$history=all('SELECT action,detail,created_at FROM '.table('audit').' WHERE action LIKE ? AND (detail LIKE ? OR detail LIKE ?) ORDER BY id DESC LIMIT 20',
    ['license.%','License '.(int)$lic['id'].' %','Software license '.(int)$lic['id'].' %']);
$isSoftwareEntitlement=$softwareEntitlementTable
    &&(bool)one('SELECT license_id FROM '.table('software_entitlements').' WHERE license_id=?',[$lic['id']]);
$meta=null;$observations=[];$lifecycle=null;$billingHold=false;$financePlan=$financingReady?license_financing_plan((int)$lic['id']):null;
if($softwareReady&&$isSoftwareEntitlement){
    $meta=one('SELECT e.license_type,e.licensee,e.expires_at,e.updates_until,e.max_installations,e.policy_revision,e.purpose,e.issued_by,e.invoice_id,e.unit_number, ' .
        's.status AS subscription_status,s.billing_access_hold FROM '.table('software_entitlements').' e ' .
        'LEFT JOIN '.table('software_subscriptions').' s ON s.invoice_id=e.invoice_id AND s.client_id=? WHERE e.license_id=?',
        [(int)$lic['customer_id'],$lic['id']]);
    if($meta){require_once CWP_CODE_ROOT.'/app/licenses/software_usage.php';require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';$observations=software_usage_recent((int)$lic['id'],10);$lifecycle=software_grant_lifecycle((int)$lic['id']);}
    if($meta&&$meta['subscription_status']!==null){
        $billingHold=software_subscription_access_suspended(['status'=>$meta['subscription_status'],
            'billing_access_hold'=>$meta['billing_access_hold']]);
    }
}
?>
<section class="workspace-card">
<dl>
<dt><strong>License key</strong></dt>
<dd><code><?= esc(substr($lic['license_key'],0,8)) ?>…</code></dd>
<dt><strong>Customer</strong></dt>
<dd><?= esc($lic['customer_name'] ?? 'Unknown') ?></dd>
<dt><strong>Product</strong></dt>
<dd><?php if((int)($lic['product_catalog_id']??0)>0): ?><a href="<?=esc(admin_url('catalog',['id'=>$lic['product_catalog_id']]))?>#product-editor"><?=esc($lic['product_title']??$lic['product_id'])?></a> · <?php endif; ?><?=esc($lic['product_id'])?></dd>
<dt><strong>Status</strong></dt><?php $ls=$lifecycle['state']??((int)$lic['is_active']===1?'active':'suspended');$ll=match($ls){'active'=>'Active','suspended'=>'Suspended','revoked'=>'Revoked',default=>'Inactive'}; ?><dd><span style="color:<?=$ls==='active'?'green':'red'?>"><?=esc($ll)?></span><?= (int)($lic['is_master']??0) ? ' <span style="color:#b8860b">MASTER — any domain</span>' : '' ?></dd>
<?php if($billingHold): ?><dt><strong>Billing access</strong></dt><dd>Suspended until a verified subscription payment clears.</dd><?php endif; ?>
<?php if($isSoftwareEntitlement&&!$softwareReady): ?>
<dt><strong>Software storage</strong></dt><dd><span style="color:#b8860b">Entitlement detected but software-commerce readiness is incomplete. Preserve the database and complete the reviewed recovery before changing software-specific rights.</span></dd>
<?php endif; ?>
<?php if($meta): ?>
<dt><strong>Type / licensee</strong></dt><dd><?=esc(ucfirst((string)$meta['license_type']))?> · <?=esc($meta['licensee'])?></dd>
<dt><strong>Expires</strong></dt><dd><?=esc($meta['expires_at']??'Never')?></dd>
<dt><strong>Update entitlement</strong></dt><dd><?=(int)($lic['is_master']??0)===1
    ?'Internal master · all recorded versions, including owner-private staging'
    :($meta['updates_until']===null?'Lifetime while license is valid':'Through '.esc($meta['updates_until']).' UTC')?> · policy revision <?=(int)$meta['policy_revision']?></dd>
<dt><strong>Installation limit</strong></dt><dd><?=(int)($lic['is_master']??0)===1
    ?'Internal master · seat limit not applied'
    :(int)$meta['max_installations'].' concurrent installation'.((int)$meta['max_installations']===1?'':'s')?></dd>
<?php
$releaseCutoff=(int)($lic['is_master']??0)===1?null:$meta['updates_until'];
$eligibleReleases=(int)($lic['is_master']??0)===1
    ?all('SELECT version,title,released_at FROM '.table('software_assets').' WHERE sku=? ORDER BY id DESC LIMIT 5',[$lic['product_id']])
    :all('SELECT version,title,released_at FROM '.table('software_assets').' WHERE sku=? AND is_published=1 AND released_at IS NOT NULL AND (? IS NULL OR released_at<=?) ORDER BY released_at DESC,id DESC LIMIT 5',
        [$lic['product_id'],$releaseCutoff,$releaseCutoff]);
if(!$eligibleReleases){
    $normalizedRelease=software_product_model_release_asset((string)$lic['product_id'],null,(int)($lic['is_master']??0)!==1);
    if($normalizedRelease&&($releaseCutoff===null||$normalizedRelease['released_at']===null||(string)$normalizedRelease['released_at']<=$releaseCutoff)){
        $eligibleReleases=[$normalizedRelease];
    }
}
?>
<dt><strong><?=(int)($lic['is_master']??0)===1?'Recorded releases':'Eligible customer releases'?></strong></dt>
<dd><?php if(!$eligibleReleases): ?><?=(int)($lic['is_master']??0)===1?'No recorded releases':'None published within this entitlement'?><?php else: ?><?php foreach($eligibleReleases as $index=>$release): ?><?=$index?' · ':''?>v<?=esc($release['version'])?><?php endforeach; ?><?php endif; ?></dd>
<dt><strong>Issuance source</strong></dt>
<dd><?php if((int)$meta['invoice_id']>0): ?>Verified invoice #<?=(int)$meta['invoice_id']?><?=($meta['unit_number']!==null?' · unit '.(int)$meta['unit_number']:'')?><?php else: ?>Owner/staff issued<?php endif; ?> · issuer <?=((int)$meta['issued_by']>0?'staff #'.(int)$meta['issued_by']:'system fulfillment')?></dd>
<dt><strong>Registered installations</strong></dt><dd><?=count(array_filter($domains,static fn($d)=>(int)$d['is_active']===1))?> active domain<?=count(array_filter($domains,static fn($d)=>(int)$d['is_active']===1))===1?'':'s'?><?php if($observations): ?> · <?=count($observations)?> observed validation domain<?=count($observations)===1?'':'s'?><?php endif; ?></dd>
<dt><strong>Last successful validation</strong></dt><dd><?=$observations?esc($observations[0]['last_seen']).' UTC':'No successful checks observed'?> <span class="muted">(observed check, not proof software is currently running)</span></dd>
<?php if($lifecycle&&$lifecycle['state']!=='active'): ?><dt><strong>Lifecycle reason</strong></dt><dd><?=esc($lifecycle['reason']!==''?$lifecycle['reason']:'No retained reason')?></dd><?php endif; ?>
<?php if($meta['license_type']==='master'&&staff_can('staff.manage')): ?><dt><strong>Internal purpose</strong></dt><dd><?=esc($meta['purpose'])?></dd><?php endif; ?>
<?php endif; ?>
<?php if($financePlan): ?><dt><strong>Financing</strong></dt><dd><?=esc(ucwords(str_replace('_',' ',(string)$financePlan['state'])))?> · <?=(int)$financePlan['installments']?> installments · <?=(int)$financePlan['grace_days']?>-day grace<?= $financePlan['paid_off_at']!==null?' · permanently paid off '.esc($financePlan['paid_off_at']).' UTC':'' ?></dd><dt><strong>Commercial rights</strong></dt><dd><?=esc(license_financing_rights_label($financePlan))?></dd><?php endif; ?>
<dt><strong>Created</strong></dt>
<dd><?= esc($lic['created_at']) ?></dd>
</dl>

<h3>Registered domain history</h3>
<?php if($domains): ?>
<ul>
<?php foreach($domains as $d): ?>
<li>
<?= esc($d['domain']) ?> · registered <?=esc($d['registered_at'])?> UTC<?php if(!(int)$d['is_active']&&$d['deactivated_at']!==null): ?> · deactivated <?=esc($d['deactivated_at'])?> UTC<?php endif; ?>
<?php if((int)$d['is_active']): ?>
<span style="color:green">Active</span>
<?php if(!$financePlan||$financePlan['paid_off_at']===null): ?>
<form method="post" style="display:inline">
<?php admin_action('studio_domain_deactivate'); ?>
<input type="hidden" name="license_id" value="<?= esc($lic['id']) ?>">
<input type="hidden" name="domain" value="<?= esc($d['domain']) ?>">
<button class="btn outline" type="submit">Deactivate</button>
</form>
<?php endif; ?>
<form method="post" style="display:inline">
<?php admin_action('studio_domain_replace'); ?>
<input type="hidden" name="license_id" value="<?= esc($lic['id']) ?>">
<input type="hidden" name="old_domain" value="<?= esc($d['domain']) ?>">
<input type="text" name="new_domain" placeholder="new-domain.com" style="width:13em" required>
<button class="btn outline" type="submit">Replace</button>
</form>
<?php else: ?>
<span style="color:red">Deactivated</span>
<?php endif; ?>
</li>
<?php endforeach; ?>
</ul>
<?php else: ?>
<p class="muted">No domains registered</p>
<?php endif; ?>

<form method="post">
<?php admin_action('studio_domain_add'); ?>
<input type="hidden" name="license_id" value="<?= esc($lic['id']) ?>">
<label for="domain_<?= esc($lic['id']) ?>">Add domain</label>
<input type="text" name="domain" id="domain_<?= esc($lic['id']) ?>" placeholder="example.com" required>
<button class="btn outline">Add domain</button>
</form>

<?php if($financePlan&&!$isSoftwareEntitlement&&!(int)($lic['is_master']??0)): ?><h3>Financing controls</h3><form method="post" style="display:inline"><?php admin_action('studio_license_financing_sync'); ?><input type="hidden" name="license_id" value="<?=esc($lic['id'])?>"><button class="btn outline">Refresh financing state</button></form>
<form method="post"><?php admin_action('studio_license_financing_rights'); ?><input type="hidden" name="license_id" value="<?=esc($lic['id'])?>"><label class="check"><input type="checkbox" name="allow_resale" value="1" <?=(int)$financePlan['allow_resale']===1?'checked':''?>>Resale rights</label><label class="check"><input type="checkbox" name="allow_distribution" value="1" <?=(int)$financePlan['allow_distribution']===1?'checked':''?>>Distribution rights</label><label class="check"><input type="checkbox" name="exclusive_resale" value="1" <?=(int)$financePlan['exclusive_resale']===1?'checked':''?>>Exclusive resale</label><label class="check"><input type="checkbox" name="exclusive_distribution" value="1" <?=(int)$financePlan['exclusive_distribution']===1?'checked':''?>>Exclusive distribution</label><label>Separate paid commercial-rights invoice ID<input type="number" name="rights_invoice_id" min="1" required></label><label>Agreement/payment evidence<input name="evidence" minlength="10" maxlength="200" required placeholder="Invoice purpose / signed rights addendum / payment evidence"></label><p class="hint">The evidence invoice must belong to this customer, be fully paid, and be separate from normal financing installments or the original down payment.</p><button class="btn outline">Grant additional commercial rights</button></form><?php endif; ?>
<?php if($history): ?>
<h3>License history</h3>
<ul>
<?php foreach($history as $event): ?>
<li><?=esc($event['created_at'])?> UTC · <?=esc($event['action'])?> · <?=esc($event['detail'])?></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>

<?php if($meta&&$observations): ?>
<h3>Recent successful validation observations</h3>
<ul>
<?php foreach($observations as $ob): ?>
<li><?=esc($ob['domain'])?> · first <?=esc($ob['first_seen'])?> UTC · last <?=esc($ob['last_seen'])?> UTC · <?=number_format((int)$ob['check_count'])?> bucketed check<?=((int)$ob['check_count']===1?'':'s')?></li>
<?php endforeach; ?>
</ul>
<p class="hint">Validation observations are rate-bucketed evidence of successful checks, not live usage analytics.</p>
<?php endif; ?>

<?php if(!$isSoftwareEntitlement): ?>
<?php $bundles=all('SELECT * FROM '.table('license_bundles').' WHERE license_id=? ORDER BY created_at DESC',[(int)$lic['id']]); ?>
<?php if($bundles): ?>
<h3>Generated bundles</h3>
<ul>
<?php foreach($bundles as $b): ?>
<li><?= esc($b['title']) ?> — <code><?= esc(basename($b['file_path'])) ?></code> <small><?= esc($b['created_at']) ?></small></li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
<?php else: ?>
<p class="hint">Software releases use the immutable versioned ZIP registry above; legacy Website Core bundles are intentionally unavailable for this entitlement.</p>
<?php endif; ?>

<?php if($isSoftwareEntitlement&&$softwareReady&&$lifecycle): ?><h3>Software license lifecycle</h3>
<?php if($lifecycle['state']==='active'): ?><form method="post"><?php admin_action('software_license_lifecycle'); ?><input type="hidden" name="id" value="<?=esc($lic['id'])?>"><input type="hidden" name="transition" value="suspend"><label>Suspension reason<input name="reason" minlength="5" maxlength="200" required></label><button class="btn outline">Suspend temporarily</button></form><form method="post"><?php admin_action('software_license_lifecycle'); ?><input type="hidden" name="id" value="<?=esc($lic['id'])?>"><input type="hidden" name="transition" value="revoke"><label>Revocation reason<input name="reason" minlength="5" maxlength="200" required></label><button class="btn outline">Revoke license</button></form>
<?php elseif($lifecycle['state']==='suspended'): ?><form method="post"><?php admin_action('software_license_lifecycle'); ?><input type="hidden" name="id" value="<?=esc($lic['id'])?>"><input type="hidden" name="transition" value="resume"><label>Resume reason<input name="reason" minlength="5" maxlength="200" required></label><button class="btn gold">Resume license</button></form><form method="post"><?php admin_action('software_license_lifecycle'); ?><input type="hidden" name="id" value="<?=esc($lic['id'])?>"><input type="hidden" name="transition" value="revoke"><label>Revocation reason<input name="reason" minlength="5" maxlength="200" required></label><button class="btn outline">Revoke license</button></form>
<?php else: ?><form method="post"><?php admin_action('software_license_lifecycle'); ?><input type="hidden" name="id" value="<?=esc($lic['id'])?>"><input type="hidden" name="transition" value="restore"><label>Restore reason<input name="reason" minlength="5" maxlength="200" required></label><button class="btn gold">Restore license</button></form><?php endif; ?><p class="hint">Suspension is reversible; revocation/restoration requires a current owner session. Key/domain/history are preserved.</p>
<?php else: ?>
<?php if($lic['is_active']): ?><?php if(!(int)($lic['is_master']??0) && !$isSoftwareEntitlement): ?><form method="post"><?php admin_action('studio_license_bundle'); ?><input type="hidden" name="id" value="<?=esc($lic['id'])?>"><label>Create bundle<select name="industry" required><option value="">Choose industry…</option><option value="restaurant">Restaurant</option><option value="salon">Salon</option><option value="generic">Generic Business</option></select></label><button class="btn gold">Generate bundle</button></form><?php endif; ?>
<?php if($financePlan&&$financePlan['paid_off_at']!==null): ?>
<p class="hint"><strong>Financing permanently paid:</strong> payment status can no longer suspend this license, and owner deactivation is blocked. Domain binding and commercial-rights restrictions remain in effect.</p>
<?php else: ?><form method="post"><?php admin_action('studio_license_deactivate'); ?><input type="hidden" name="id" value="<?=esc($lic['id'])?>"><button class="btn outline">Deactivate license</button></form><?php endif; ?>
<?php else: ?><form method="post"><?php admin_action('studio_license_reactivate'); ?><input type="hidden" name="id" value="<?=esc($lic['id'])?>"><button class="btn outline">Reactivate license</button></form><?php endif; ?>
<?php endif; ?></section>
<?php endforeach; ?>
</div>
<?php if(!$licenses): ?>
<p class="muted">No licenses created yet.</p>
<?php endif; ?>

<?php if(staff_can('staff.manage')): ?>
<section class="workspace-card"><h2>Review an older website invoice</h2><p>Use the original purchase records to decide whether this paid invoice already received a license. Matching customer or product names alone do not establish that history.</p>
<form method="post"><?php admin_action('studio_license_legacy_review'); ?>
<?php admin_input('invoice_id','Original paid invoice ID','','number','required min="1"'); ?>
<?php admin_input('license_id','Existing license ID, or 0 to deliberately create a new license','0','number','required min="0"'); ?>
<?php admin_input('evidence','Purchase record or reason for this exact decision','','text','required minlength="10" maxlength="200"'); ?>
<?php admin_input('current_password','Your current administrator password','','password','required autocomplete="current-password"'); ?>
<label class="check"><input type="checkbox" name="confirm" value="1" required>I verified this exact invoice and license decision against the original purchase records. Linking an existing license preserves its active or revoked status.</label><button class="btn gold">Record invoice review</button></form><p>No download is built, license reactivated, payment changed or email sent by this review.</p></section>
<?php endif; ?>

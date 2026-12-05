<?php
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}

function software_onboarding_product_choices(int $boundProductId):array{
    if($boundProductId<0||$boundProductId>9999999)throw new RuntimeException('Selected software product identity is invalid.');
    if($boundProductId>0){
        $product=one("SELECT id,sku,title FROM ".table('catalog_products')." WHERE id=? AND family='software'",[$boundProductId]);
        return [(string)$boundProductId=>$product?$product['title'].' · '.$product['sku']:'Selected software product is no longer available'];
    }
    $products=['0'=>'Create a new draft product'];
    foreach(all("SELECT id,sku,title FROM ".table('catalog_products')." WHERE family='software' ORDER BY title,id LIMIT 500") as $product)$products[(string)$product['id']]=$product['title'].' · '.$product['sku'];
    return $products;
}
function software_onboarding_posted(string $name,string $fallback=''):string{
    return is_string($_POST[$name]??null)?$_POST[$name]:$fallback;
}
function software_onboarding_wizard_offer(array $draft,string $edition,string $term):?array{
    foreach($draft['offers'] as $offer)if($offer['edition_key']===$edition&&$offer['billing_term']===$term)return $offer;
    return null;
}
function software_onboarding_wizard_steps(int $current):void{
    $labels=['Product','Pricing','Licensing','Packages','Review']; ?>
    <ol class="admin-steps" style="--admin-step-count:5" aria-label="Software product creation progress"><?php foreach($labels as $index=>$label): $step=$index+1; ?>
    <li class="<?=$step<$current?'complete':''?>" <?=$step===$current?'aria-current="step"':''?>><b><?=$step?></b><span><?=esc($label)?></span></li>
    <?php endforeach; ?></ol><?php
}
function software_onboarding_wizard_link(int $step,string $label):string{
    return '<a class="btn outline" href="'.esc(admin_url('catalog',['software_wizard_step'=>$step])).'#software-onboarding">'.esc($label).'</a>';
}
function software_onboarding_wizard_binding_fields(array $draft):void{
    $binding=software_onboarding_wizard_form_binding($draft);
    studio_hidden('wizard_draft_key',$binding['draft_key']);
    studio_hidden('wizard_draft_revision',$binding['revision']);
    studio_hidden('wizard_document_hash',$binding['document_hash']);
    studio_hidden('wizard_form_token',$binding['form_token']);
}
function software_onboarding_wizard_form_actions(int $step,int $next):void{ ?>
    <div class="admin-page-actions"><?php if($step>1)echo software_onboarding_wizard_link($step-1,'Previous'); ?>
    <button class="btn outline" name="wizard_target" value="<?=$step?>">Save as draft</button>
    <button class="btn gold" name="wizard_target" value="<?=$next?>">Continue to <?=esc(['','Product','Pricing','Licensing','Packages','Review'][$next]??'next step')?> <span aria-hidden="true">→</span></button></div><?php
}
function software_onboarding_wizard_summary(array $draft):void{
    $counts=[];foreach($draft['offers'] as $offer)$counts[$offer['edition_key']]=($counts[$offer['edition_key']]??0)+1; ?>
    <aside class="admin-summary-panel" aria-labelledby="software-summary-title"><h3 id="software-summary-title">Product summary</h3>
    <p><strong><?=count($draft['editions'])?> <?=count($draft['editions'])===1?'edition':'editions'?> · <?=count($draft['offers'])?> <?=count($draft['offers'])===1?'offering':'offerings'?> · validated package plan</strong></p>
    <ul><?php foreach($draft['editions'] as $edition): ?><li><?=esc($edition['name'])?><?=isset($counts[$edition['key']])?' · '.$counts[$edition['key']].' billing option(s)':''?></li><?php endforeach; ?></ul>
    <div class="admin-callout"><strong>Private until reviewed</strong><br>Accepted creation saves draft catalog offerings and owner-private package records. It does not publish, charge, enroll a subscription, issue a license, or message a customer.</div></aside><?php
}
function software_onboarding_wizard_admin_view(string $error):void{
    $draft=software_onboarding_wizard_session();
    $postedStep=is_string($_POST['wizard_step']??null)?(int)$_POST['wizard_step']:0;
    $requested=is_string($_GET['software_wizard_step']??null)?(int)$_GET['software_wizard_step']:0;
    $step=$postedStep>=1&&$postedStep<=5?$postedStep:($requested>=1&&$requested<=5?$requested:min(5,(int)$draft['completed_step']+1));
    if($step>(int)$draft['completed_step']+1)$step=(int)$draft['completed_step']+1;
    $step=max(1,min(5,$step));
    $wizardError=$error!==''&&str_starts_with((string)($_POST['action']??''),'catalog_software_wizard_');
    // Only a POST whose one-use token and exact current draft identity were
    // authenticated may be recovered into a newly bound form. A stale tab
    // must render the authoritative current draft, never its rejected values.
    $recoverPosted=$wizardError&&software_onboarding_wizard_post_recovery_allowed();
    ?><section class="admin-form-section" id="software-onboarding" tabindex="-1" data-admin-deep-link-target><header><h2>Create software product</h2><p>Prepare editions, billing offers, licensing rules and shared private package roles without entering internal product codes.</p></header>
    <?php software_onboarding_wizard_steps($step);if($wizardError): ?><div class="notice error" role="alert"><?=esc($error)?></div><?php endif; ?>
    <div class="workspace-grid"><div><?php
    if($step===1):
        $name=$recoverPosted?software_onboarding_posted('software_name',$draft['name']):$draft['name'];
        $description=$recoverPosted?software_onboarding_posted('software_description',$draft['description']):$draft['description'];
        $imageRef=$recoverPosted?software_onboarding_posted('image_ref',$draft['image_ref']):$draft['image_ref']; ?>
        <form method="post"><?php admin_action('catalog_software_wizard_step');software_onboarding_wizard_binding_fields($draft);studio_hidden('wizard_step',1); ?>
        <h3>Product information</h3><p>Describe the software once, then add the editions customers can choose.</p>
        <?php admin_input('software_name','Software name',$name,'text','required maxlength="120" autocomplete="off"');
        admin_textarea('software_description','Description',$description,4,1000);
        admin_input('image_ref','Image / icon reference',$imageRef,'text','maxlength="255" placeholder="reviewed-media-id"');
        admin_select('visibility','Product visibility',['draft'=>'Private draft — publish only after release review'],'draft'); ?>
        <p class="hint">Use only an identifier from a reviewed media library, never a URL or path. The identifier is retained on the normalized software product.</p>
        <?php $editionCount=max(1,min(6,count($draft['editions'])));
        if($recoverPosted&&is_string($_POST['edition_count']??null)&&preg_match('/^[1-6]$/D',$_POST['edition_count']))$editionCount=(int)$_POST['edition_count']; ?>
        <fieldset data-software-editions><legend>Available editions <?php admin_help('Editions','An edition is a customer-facing version of the same software, such as Standard or Pro. Billing choices are configured separately in the next step.'); ?></legend>
        <input type="hidden" name="edition_count" value="<?=$editionCount?>" data-software-edition-count>
        <div class="workspace-grid" id="software-edition-list" data-software-edition-list>
        <?php for($index=0;$index<6;$index++): $edition=$draft['editions'][$index]??['name'=>'','description'=>''];
            $editionName=$recoverPosted?software_onboarding_posted('edition_name_'.$index,$edition['name']):$edition['name'];
            $editionDescription=$recoverPosted?software_onboarding_posted('edition_description_'.$index,$edition['description']):$edition['description']; ?>
            <div class="workspace-card software-edition-card" data-software-edition="<?=$index?>" data-software-edition-configured="<?=$index<$editionCount?'true':'false'?>"><strong>Edition <?=$index+1?></strong><?php admin_input('edition_name_'.$index,'Edition name',$editionName,'text','maxlength="60" '.($index===0?'required':''));admin_input('edition_description_'.$index,'Short edition description',$editionDescription,'text','maxlength="300"'); ?></div>
        <?php endfor; ?></div>
        <div class="admin-page-actions" style="justify-content:flex-start"><button class="btn outline" type="button" data-software-edition-add aria-controls="software-edition-list"<?=$editionCount>=6?' hidden':''?>>Add another edition</button><span class="hint" data-software-edition-status aria-live="polite"><?=$editionCount?> of 6 edition slots shown.</span></div>
        <noscript><p class="hint">JavaScript is unavailable, so all six optional edition slots are shown. Leave unused edition names blank.</p></noscript></fieldset>
        <?php software_onboarding_wizard_form_actions(1,2); ?></form>
    <?php elseif($step===2): ?>
        <form method="post"><?php admin_action('catalog_software_wizard_step');software_onboarding_wizard_binding_fields($draft);studio_hidden('wizard_step',2); ?>
        <div class="admin-heading-row"><h3>Pricing and billing</h3><?php admin_help('Billing options','One-time creates a nonrenewing purchase option. Monthly and annual create recurring catalog options, but automatic renewal is enrolled only through customer-authorized checkout, never by this product-creation wizard.'); ?></div><p>Enable the billing choices you actually offer. Prices remain configurable and are never inferred from another edition.</p>
        <div class="table-wrap"><table><thead><tr><th>Edition</th><th>One-time</th><th>Monthly</th><th>Annual</th></tr></thead><tbody>
        <?php foreach($draft['editions'] as $index=>$edition): ?><tr><th scope="row"><?=esc($edition['name'])?></th><?php foreach(['once'=>'One-time','month'=>'Monthly','year'=>'Annual'] as $term=>$label): $offer=software_onboarding_wizard_offer($draft,$edition['key'],$term);$checked=$recoverPosted?software_onboarding_posted('offer_'.$index.'_'.$term)==='1':$offer!==null;$price=$recoverPosted?software_onboarding_posted('price_'.$index.'_'.$term):($offer?number_format($offer['amount_cents']/100,2,'.',''):'');$trial=$recoverPosted?software_onboarding_posted('trial_'.$index.'_'.$term)==='1':($offer['trial_days']??0)>0;$trialDays=$recoverPosted?software_onboarding_posted('trial_days_'.$index.'_'.$term):($offer&&$offer['trial_days']>0?(string)$offer['trial_days']:''); ?>
            <td><label class="check"><input type="checkbox" name="offer_<?=$index?>_<?=$term?>" value="1" <?=$checked?'checked':''?>> Enable <?=esc($label)?></label><label><span class="sr-only"><?=esc($edition['name'].' '.$label)?> price</span><input type="text" name="price_<?=$index?>_<?=$term?>" value="<?=esc($price)?>" inputmode="decimal" maxlength="9" placeholder="USD"></label><label class="check"><input type="checkbox" name="trial_<?=$index?>_<?=$term?>" value="1" <?=$trial?'checked':''?>> Trial</label><label><span class="sr-only"><?=esc($edition['name'].' '.$label)?> trial days</span><input type="number" name="trial_days_<?=$index?>_<?=$term?>" min="1" max="365" value="<?=esc($trialDays)?>" placeholder="Days"></label></td>
        <?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
        <div class="admin-callout"><strong>Trials remain explicit.</strong><br>Trial days are retained with the exact edition and billing offer. Publishing and conversion policy remain separate reviewed actions.</div>
        <?php software_onboarding_wizard_form_actions(2,3); ?></form>
    <?php elseif($step===3): ?>
        <form method="post"><?php admin_action('catalog_software_wizard_step');software_onboarding_wizard_binding_fields($draft);studio_hidden('wizard_step',3); ?>
        <h3>Licensing rules</h3><p>These rules are copied to every enabled edition and billing option.</p>
        <?php foreach($draft['editions'] as $index=>$edition): $rules=$edition['rules']; ?><fieldset class="workspace-card"><legend><?=esc($edition['name'])?> rules</legend><div class="workspace-grid">
        <label>Activation / installation limit <?php admin_help('Installation limit','The maximum number of concurrent active installations allowed for an issued license. Existing licenses retain the rule captured when issued.'); ?><input type="number" name="max_installations_<?=$index?>" min="1" max="25" required value="<?=esc($recoverPosted?software_onboarding_posted('max_installations_'.$index,(string)$rules['max_installations']):$rules['max_installations'])?>"></label>
        <label>Maximum lifetime activations <?php admin_help('Maximum lifetime activations','The total number of distinct domains this license may register over its lifetime. Deactivating a domain frees a concurrent installation slot but does not erase that domain from the lifetime count.'); ?><input type="number" name="max_activations_<?=$index?>" min="1" max="100" required value="<?=esc($recoverPosted?software_onboarding_posted('max_activations_'.$index,(string)$rules['max_activations']):$rules['max_activations'])?>"></label>
        <label>Update entitlement (months) <?php admin_help('Update entitlement','Use 0 for no time limit while the license remains valid, or choose up to 120 months.'); ?><input type="number" name="update_months_<?=$index?>" min="0" max="120" required value="<?=esc($recoverPosted?software_onboarding_posted('update_months_'.$index,(string)$rules['update_months']):$rules['update_months'])?>"></label>
        <label>Support entitlement (months) <?php admin_help('Support entitlement','Retained policy metadata describing the intended support period. The current runtime does not enforce support access from this value. Use 0 when no finite support period is recorded.'); ?><input type="number" name="support_months_<?=$index?>" min="0" max="120" required value="<?=esc($recoverPosted?software_onboarding_posted('support_months_'.$index,(string)$rules['support_months']):$rules['support_months'])?>"></label>
        <label>Staging domains <?php admin_help('Staging domains','Retained policy metadata for the intended number of staging domains. The current runtime does not classify staging domains or add installation slots; every registered domain still counts toward the installation and lifetime activation limits.'); ?><input type="number" name="staging_domains_<?=$index?>" min="0" max="25" required value="<?=esc($recoverPosted?software_onboarding_posted('staging_domains_'.$index,(string)$rules['staging_domains']):$rules['staging_domains'])?>"></label>
        <label>Development domains <?php admin_help('Development domains','Retained policy metadata for the intended number of development domains. The current runtime does not classify development domains or add installation slots; every registered domain still counts toward the installation and lifetime activation limits.'); ?><input type="number" name="development_domains_<?=$index?>" min="0" max="25" required value="<?=esc($recoverPosted?software_onboarding_posted('development_domains_'.$index,(string)$rules['development_domains']):$rules['development_domains'])?>"></label>
        <?php $domainMode=$recoverPosted?software_onboarding_posted('domain_mode_'.$index,$rules['domain_mode']):$rules['domain_mode']; ?><label>Domain restriction <?php admin_help('Domain restriction','Domain required is supported for customer issuance now. Optional and no-domain rules are retained for future resolver support, but customer issuance fails closed until that resolver is available.'); ?><select name="domain_mode_<?=$index?>"><option value="required" <?=$domainMode==='required'?'selected':''?>>Domain required</option><option value="optional" <?=$domainMode==='optional'?'selected':''?>>Domain optional</option><option value="none" <?=$domainMode==='none'?'selected':''?>>No domain restriction</option></select></label>
        <label>License duration days <?php admin_help('License duration','Use 0 to let the selected billing cadence or lifetime policy determine validity. A positive value sets a fixed maximum duration and cannot be combined with a recurring offer or a perpetual customer license.'); ?><input type="number" name="license_duration_days_<?=$index?>" min="0" max="3650" required value="<?=esc($recoverPosted?software_onboarding_posted('license_duration_days_'.$index,(string)$rules['license_duration_days']):$rules['license_duration_days'])?>"></label></div></fieldset><?php endforeach; ?>
        <p class="hint">Each edition keeps its complete revisioned licensing rule while existing issued licenses retain their captured terms.</p>
        <details><summary>Advanced settings</summary><?php admin_input('module_key','Module key',$recoverPosted?software_onboarding_posted('module_key',$draft['policy']['module_key']):$draft['policy']['module_key'],'text','maxlength="80" placeholder="optional-module-key"');admin_input('dependencies','Dependency product codes',$recoverPosted?software_onboarding_posted('dependencies',$draft['policy']['dependencies']):$draft['policy']['dependencies'],'text','maxlength="1200"'); ?><p class="hint">Leave these blank unless the software runtime or another licensed product requires them.</p></details>
        <?php software_onboarding_wizard_form_actions(3,4); ?></form>
    <?php elseif($step===4): ?>
        <h3>Packages and releases</h3><p>Upload the universal full installation ZIP. CajunWebPro validates paths, expansion limits, special files, case collisions and nested archives without executing package code.</p>
        <form method="post" enctype="multipart/form-data" data-software-package-upload><?php admin_action('catalog_software_wizard_upload');software_onboarding_wizard_binding_fields($draft);studio_hidden('wizard_step',4);studio_hidden('wizard_target',5); ?><input type="hidden" name="MAX_FILE_SIZE" value="314572800">
        <?php $version=$recoverPosted?software_onboarding_posted('version',$draft['release']['version']):$draft['release']['version'];
        admin_input('version','Release version',$version,'text','required maxlength="40" pattern="[0-9A-Za-z][0-9A-Za-z._-]{0,39}"');
        admin_textarea('release_notes','Release notes',$recoverPosted?software_onboarding_posted('release_notes',$draft['release']['release_notes']):$draft['release']['release_notes'],5,4000);
        admin_textarea('installation_instructions','Installation instructions',$recoverPosted?software_onboarding_posted('installation_instructions',$draft['release']['installation_instructions']):$draft['release']['installation_instructions'],6,8000); ?>
        <label>Universal full installation ZIP<input type="file" name="package" accept=".zip,application/zip" required></label><progress value="0" max="100" hidden data-upload-progress></progress><p class="hint" aria-live="polite" data-upload-status>Nothing has been uploaded.</p>
        <label class="check"><input type="checkbox" name="upgrade_enabled" value="1" <?=($recoverPosted?software_onboarding_posted('upgrade_enabled')==='1':$draft['release']['upgrade_enabled'])?'checked':''?>> This release also requires a distinct upgrade-package role</label>
        <label>Universal upgrade ZIP <span class="hint">Required when the upgrade role is enabled</span><input type="file" name="upgrade_package" accept=".zip,application/zip"></label>
        <div class="admin-callout"><strong>Full and upgrade roles stay explicit.</strong><br>Each selected ZIP is independently validated and retained once for the whole software product. File inputs are intentionally blank after any validation error.</div>
        <div class="admin-page-actions"><?=software_onboarding_wizard_link(3,'Previous')?><button class="btn gold">Validate package and continue <span aria-hidden="true">→</span></button></div></form>
    <?php else:
        $request=null;$requestError='';$key=$draft['request_key'];
        if($key!=='')try{$request=software_onboarding_request($key);if(!software_onboarding_wizard_request_matches($request,$draft)){$request=null;$requestError='The software plan changed after package validation. Upload the full package again.';}}catch(InvalidArgumentException|RuntimeException $exception){$requestError=$exception->getMessage();}
        if(!$request||$request['state']!=='review'): ?><div class="notice warning" role="alert"><?=esc($requestError?:'The private package is no longer ready. Upload it again before creating products.')?></div><?=software_onboarding_wizard_link(4,'Return to package upload')?>
        <?php else: $contract=software_onboarding_wizard_contract($request['metadata']['wizard']);$blockers=software_onboarding_wizard_persistence_blockers($contract); ?>
            <h3>Review and create</h3><p>Review the customer-facing product structure and private package evidence. Internal product codes will be generated consistently and remain available in the advanced catalog editor.</p>
            <?php $upgradeRequest=null;if($contract['packages']['upgrade']['enabled']&&is_string($request['metadata']['counterpart_request_key']??null))try{$upgradeRequest=software_onboarding_request($request['metadata']['counterpart_request_key']);}catch(Throwable){} ?>
            <dl><dt>Software</dt><dd><?=esc($contract['group']['name'])?></dd><dt>Description</dt><dd><?=esc($contract['group']['description'])?></dd><dt>Image / icon</dt><dd><?=esc($contract['group']['image_ref']??'None')?></dd><dt>Visibility</dt><dd>Private draft</dd><dt>Release</dt><dd><?=esc($contract['release']['version'])?></dd><dt>Release notes</dt><dd><?=nl2br(esc($contract['release']['release_notes']!==''?$contract['release']['release_notes']:'None'))?></dd><dt>Installation instructions</dt><dd><?=nl2br(esc($contract['release']['installation_instructions']!==''?$contract['release']['installation_instructions']:'None'))?></dd><dt>Full package</dt><dd><?=esc((string)$request['original_name'])?> · <?=esc(number_format((int)$request['byte_size']))?> bytes · SHA-256 <?=esc(substr((string)$request['sha256'],0,16))?>…</dd><dt>Upgrade package</dt><dd><?=$upgradeRequest?esc((string)$upgradeRequest['original_name']).' · '.esc(number_format((int)$upgradeRequest['byte_size'])).' bytes · SHA-256 '.esc(substr((string)$upgradeRequest['sha256'],0,16)).'…':($contract['packages']['upgrade']['enabled']?'Missing — upload both packages again':'Not enabled')?></dd></dl>
            <h4>Edition licensing rules</h4><div class="table-wrap"><table><thead><tr><th>Edition</th><th>Domain</th><th>Install / activate</th><th>Duration</th><th>Update / support</th><th>Staging / development</th></tr></thead><tbody><?php foreach($contract['editions'] as $edition): $rules=$edition['rules']; ?><tr><td><?=esc($edition['name'])?></td><td><?=esc($rules['domain_mode'])?></td><td><?=esc($rules['max_installations'].' / '.$rules['max_activations'])?></td><td><?=esc($rules['license_duration_days']===0?'Billing/lifetime':$rules['license_duration_days'].' days')?></td><td><?=esc($rules['update_months'].' / '.$rules['support_months'].' months')?></td><td><?=esc($rules['staging_domains'].' / '.$rules['development_domains'])?></td></tr><?php endforeach; ?></tbody></table></div>
            <h4>Offers</h4><div class="table-wrap"><table><thead><tr><th>Edition</th><th>Billing</th><th>Price</th><th>Trial</th></tr></thead><tbody><?php foreach($contract['offers'] as $offer): ?><tr><td><?=esc($offer['edition_name'])?></td><td><?=esc(['once'=>'One-time','month'=>'Monthly','year'=>'Annual'][$offer['billing_term']])?></td><td>$<?=esc(number_format($offer['amount_cents']/100,2))?></td><td><?=esc($offer['trial_days']>0?$offer['trial_days'].' days':'None')?></td></tr><?php endforeach; ?></tbody></table></div>
            <?php if($blockers): ?><div class="notice warning" role="alert"><strong>This exact plan cannot yet be created without losing policy.</strong><ul><?php foreach($blockers as $blocker): ?><li><?=esc($blocker)?></li><?php endforeach; ?></ul></div><p><?=software_onboarding_wizard_link(1,'Revise the plan')?></p>
            <?php else: ?><form method="post"><?php admin_action('catalog_software_wizard_create');software_onboarding_wizard_binding_fields($draft);studio_hidden('request_key',(string)$request['request_key']); ?><p class="hint">Creation is one database transaction. A failure leaves every product, policy and package row unchanged and keeps this validated request available for review.</p><div class="admin-page-actions"><?=software_onboarding_wizard_link(4,'Previous')?><button class="btn gold">Create <?=count($contract['offers'])?> draft offering(s)</button></div></form><?php endif; ?>
        <?php endif;
    endif; ?></div><?php software_onboarding_wizard_summary($draft); ?></div>
    <?php if($draft['saved_at']!==''): ?><p class="hint">Draft last saved <?=esc($draft['saved_at'])?> UTC in this signed-in administrator session.</p><?php endif; ?>
    <?php $savedDrafts=software_product_draft_list();$currentDraftKey=$_SESSION['software_product_wizard_identity']['request_key']??'';$savedDrafts=array_values(array_filter($savedDrafts,static fn(array $saved):bool=>($saved['request_key']??'')!==$currentDraftKey));if($savedDrafts): ?><details class="workspace-card"><summary>Resume another saved draft</summary><?php foreach($savedDrafts as $saved): ?><form method="post"><?php admin_action('catalog_software_wizard_resume');software_onboarding_wizard_binding_fields($draft);studio_hidden('draft_key',(string)$saved['request_key']); ?><button class="btn outline">Resume <?=esc($saved['document']['name']!==''?$saved['document']['name']:'Untitled software')?> · step <?=esc((string)$saved['document']['completed_step'])?> · <?=esc((string)$saved['updated_at'])?> UTC</button></form><?php endforeach; ?></details><?php endif; ?>
    <form method="post"><?php admin_action('catalog_software_wizard_discard');software_onboarding_wizard_binding_fields($draft);admin_check('confirm','Discard this in-progress wizard draft. The uploaded package request remains in private expiry history.',false); ?><button class="btn outline">Discard draft</button></form></section><?php
}
function software_onboarding_legacy_admin_view(string $error):void{
    $key=is_string($_GET['software_upload']??null)?$_GET['software_upload']:'';
    if($key===''&&($_POST['action']??'')==='catalog_software_save'&&is_string($_POST['request_key']??null))$key=$_POST['request_key'];
    $request=null;$requestError='';if($key!=='')try{$request=software_onboarding_request($key);}catch(InvalidArgumentException|RuntimeException $exception){$requestError=$exception->getMessage();}
    $boundProduct=is_string($_GET['software_product']??null)&&preg_match('/^[1-9][0-9]{0,9}$/D',$_GET['software_product'])===1;
    $legacyOpen=$key!==''||$boundProduct||($error!==''&&in_array((string)($_POST['action']??''),['catalog_software_upload','catalog_software_save'],true));
    ?><details class="workspace-card"<?=$legacyOpen?' open':''?>><summary>Existing product package tools (advanced)</summary><h3>Add a package version to one existing product</h3><p>This compatibility workflow preserves the established one-product package route. Ordinary new products should use the guided wizard above.</p><?php
    if($error!==''&&in_array((string)($_POST['action']??''),['catalog_software_upload','catalog_software_save'],true))echo '<div class="notice error" role="alert">'.esc($error).'</div>';
    if($requestError!=='')echo '<div class="notice error" role="alert">'.esc($requestError).'</div>';
    if(!$request||$request['state']!=='review'){ ?>
        <form method="post" enctype="multipart/form-data" data-software-package-upload><?php admin_action('catalog_software_upload');studio_hidden('software_product',is_string($_GET['software_product']??null)?(int)$_GET['software_product']:0); ?><input type="hidden" name="MAX_FILE_SIZE" value="314572800"><label>Software ZIP<input type="file" name="package" accept=".zip,application/zip" required></label><progress value="0" max="100" hidden data-upload-progress></progress><p class="hint" aria-live="polite" data-upload-status>Nothing has been uploaded.</p><button class="btn outline">Upload and review</button></form>
    <?php }else{
        $metadata=$request['metadata'];$boundProductId=(int)($metadata['target_product_id']??0);$selected=$boundProductId>0?$boundProductId:(is_string($_POST['product_id']??null)?(int)$_POST['product_id']:0);
        $products=software_onboarding_product_choices($boundProductId);
        if($selected===0&&($metadata['embedded_sku']??'')!==''){$matched=one('SELECT id FROM '.table('catalog_products').' WHERE family=? AND sku=?',['software',$metadata['embedded_sku']]);if($matched)$selected=(int)$matched['id'];}
        $title=is_string($_POST['title']??null)?$_POST['title']:(string)($metadata['title']??'');$version=is_string($_POST['version']??null)?$_POST['version']:(string)($metadata['version']??''); ?>
        <div class="notice success"><strong>Stored securely.</strong> <?=esc((string)$request['original_name'])?> · <?=esc(number_format((int)$request['byte_size']))?> bytes · checksum <?=esc(substr((string)$request['sha256'],0,16))?>…</div>
        <p class="hint"><?=esc((string)($metadata['source']??'No supported metadata detected.'))?> No package code was executed.</p>
        <form method="post"><?php admin_action('catalog_software_save');studio_hidden('request_key',(string)$request['request_key']); ?><h3>Review product details</h3><?php admin_select('product_id','Product',$products,(string)$selected);admin_input('title','Software name',$title,'text','required maxlength="120"');admin_input('version','Package version',$version,'text','required maxlength="40" pattern="[0-9A-Za-z][0-9A-Za-z._-]{0,39}"'); ?>
        <h3>Review license settings</h3><dl><dt>Package access</dt><dd>Owner-private until separately published.</dd><dt>Installations</dt><dd>2 per issued license</dd><dt>Updates</dt><dd>No time limit while the license remains valid</dd><dt>Compatibility</dt><dd><?=esc((string)($metadata['compatibility']??'Not detected in supported package metadata.'))?></dd></dl>
        <h3>Save product</h3><button class="btn outline">Save draft product</button></form>
    <?php } ?></details><?php
}
function software_onboarding_admin_view(array $user,string $error):void{
    $canManage=staff_can('staff.manage',$user); ?><section class="workspace-card" id="software-onboarding-intro"><h2>Add software</h2><p>Use the guided creation flow for a new product. Existing-product package maintenance remains available in the advanced section below.</p><?php
    if(support_current()||array_key_exists('support',$_GET)){echo '<p>Leave client support before managing private software packages.</p></section>';return;}
    if(!$canManage){echo '<p>Owner access is required for private software packages and license settings.</p></section>';return;}
    if(!software_commerce_ready()){echo '<p>Enable software commerce from Licenses &amp; software before using guided creation.</p></section>';return;}
    if(!software_onboarding_ready()||!software_product_model_ready()){ ?><p>This adds private staging and normalized software organization tables. Existing products, packages, licenses, prices and publication settings remain unchanged.</p><form method="post"><?php admin_action('catalog_software_prepare');admin_input('owner_password','Owner password','','password','required autocomplete="current-password"');admin_check('confirm','I have a current database and private-file backup.',false); ?><button class="btn gold">Enable guided software creation</button></form></section><?php return;}
    $done=is_string($_GET['onboarding_done']??null)?$_GET['onboarding_done']:'';$variants=is_string($_GET['onboarding_variants']??null)?(int)$_GET['onboarding_variants']:0;
    if($done!==''&&preg_match('/^[1-9][0-9]{0,9}$/D',$done)){ ?><div class="notice success"><strong>Draft software product saved.</strong> <?=max(1,$variants)?> offering(s) and their owner-private package bindings were saved without publishing or charging.</div><p class="button-row"><a class="btn outline" href="<?=esc(admin_url('studio-licenses'))?>#license-create">Issue a license</a><a class="btn outline" href="<?=esc(admin_url('catalog',['software_product'=>$done]))?>#software-existing-package-tools">Add another version</a><a class="btn outline" href="<?=esc(admin_url('catalog',['id'=>$done]))?>#product-editor">Review price and publication</a></p><?php }
    ?></section><?php software_onboarding_wizard_admin_view($error); ?>
    <section class="admin-form-section" id="software-existing-package-tools" tabindex="-1" data-admin-deep-link-target><header><h2>Existing software packages</h2><p>Open these advanced compatibility tools only when maintaining a product that already exists.</p></header><?php software_onboarding_legacy_admin_view($error); ?></section><?php
}

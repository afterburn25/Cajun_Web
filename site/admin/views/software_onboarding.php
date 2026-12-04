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
function software_onboarding_wizard_form_actions(int $step,int $next):void{ ?>
    <div class="admin-page-actions"><?php if($step>1)echo software_onboarding_wizard_link($step-1,'Previous'); ?>
    <button class="btn outline" name="wizard_target" value="<?=$step?>">Save as draft</button>
    <button class="btn gold" name="wizard_target" value="<?=$next?>">Continue to <?=esc(['','Product','Pricing','Licensing','Packages','Review'][$next]??'next step')?> <span aria-hidden="true">→</span></button></div><?php
}
function software_onboarding_wizard_summary(array $draft):void{
    $counts=[];foreach($draft['offers'] as $offer)$counts[$offer['edition_key']]=($counts[$offer['edition_key']]??0)+1; ?>
    <aside class="admin-summary-panel" aria-labelledby="software-summary-title"><h3 id="software-summary-title">Product summary</h3>
    <p><strong><?=count($draft['editions'])?> <?=count($draft['editions'])===1?'edition':'editions'?> · <?=count($draft['offers'])?> <?=count($draft['offers'])===1?'offering':'offerings'?> · one shared installer</strong></p>
    <ul><?php foreach($draft['editions'] as $edition): ?><li><?=esc($edition['name'])?><?=isset($counts[$edition['key']])?' · '.$counts[$edition['key']].' billing option(s)':''?></li><?php endforeach; ?></ul>
    <div class="admin-callout"><strong>Private until reviewed</strong><br>Creation saves draft catalog offerings and owner-private package records. It does not publish, charge, enroll a subscription, issue a license, or message a customer.</div></aside><?php
}
function software_onboarding_wizard_admin_view(string $error):void{
    $draft=software_onboarding_wizard_session();
    $postedStep=is_string($_POST['wizard_step']??null)?(int)$_POST['wizard_step']:0;
    $requested=is_string($_GET['software_wizard_step']??null)?(int)$_GET['software_wizard_step']:0;
    $step=$postedStep>=1&&$postedStep<=5?$postedStep:($requested>=1&&$requested<=5?$requested:min(5,(int)$draft['completed_step']+1));
    if($step>(int)$draft['completed_step']+1)$step=(int)$draft['completed_step']+1;
    $step=max(1,min(5,$step));
    $wizardError=$error!==''&&str_starts_with((string)($_POST['action']??''),'catalog_software_wizard_');
    ?><section class="admin-form-section" id="software-product-wizard"><header><h2>Create software product</h2><p>Add editions, one-time/monthly/annual offerings, shared licensing rules and one universal private installation package without entering internal product codes.</p></header>
    <?php software_onboarding_wizard_steps($step);if($wizardError): ?><div class="notice error" role="alert"><?=esc($error)?></div><?php endif; ?>
    <div class="workspace-grid"><div><?php
    if($step===1):
        $name=$wizardError?software_onboarding_posted('software_name',$draft['name']):$draft['name'];
        $description=$wizardError?software_onboarding_posted('software_description',$draft['description']):$draft['description']; ?>
        <form method="post"><?php admin_action('catalog_software_wizard_step');studio_hidden('wizard_step',1); ?>
        <h3>Product information</h3><p>Describe the software once, then add the editions customers can choose.</p>
        <?php admin_input('software_name','Software name',$name,'text','required maxlength="120" autocomplete="off"');
        admin_textarea('software_description','Description',$description,4,1000);
        admin_select('visibility','Product visibility',['draft'=>'Private draft — publish only after release review'],'draft'); ?>
        <p class="hint">Product artwork uses the existing catalog media review after creation; this wizard never guesses or publishes an image.</p>
        <fieldset><legend>Available editions <?php admin_help('Editions','An edition is a customer-facing version of the same software, such as Standard or Pro. Billing choices are configured separately in the next step.'); ?></legend>
        <?php for($index=0;$index<6;$index++): $edition=$draft['editions'][$index]??['name'=>'','description'=>''];
            $editionName=$wizardError?software_onboarding_posted('edition_name_'.$index,$edition['name']):$edition['name'];
            $editionDescription=$wizardError?software_onboarding_posted('edition_description_'.$index,$edition['description']):$edition['description']; ?>
            <div class="workspace-card"><strong>Edition <?=$index+1?></strong><?php admin_input('edition_name_'.$index,'Edition name',$editionName,'text','maxlength="60" '.($index===0?'required':''));admin_input('edition_description_'.$index,'Short edition description',$editionDescription,'text','maxlength="300"'); ?></div>
        <?php endfor; ?></fieldset>
        <?php software_onboarding_wizard_form_actions(1,2); ?></form>
    <?php elseif($step===2): ?>
        <form method="post"><?php admin_action('catalog_software_wizard_step');studio_hidden('wizard_step',2); ?>
        <h3>Pricing and billing</h3><p>Enable the billing choices you actually offer. Prices remain configurable and are never inferred from another edition.</p>
        <div class="table-wrap"><table><thead><tr><th>Edition</th><th>One-time</th><th>Monthly</th><th>Annual</th></tr></thead><tbody>
        <?php foreach($draft['editions'] as $index=>$edition): ?><tr><th scope="row"><?=esc($edition['name'])?></th><?php foreach(['once'=>'One-time','month'=>'Monthly','year'=>'Annual'] as $term=>$label): $offer=software_onboarding_wizard_offer($draft,$edition['key'],$term);$checked=$wizardError?software_onboarding_posted('offer_'.$index.'_'.$term)==='1':$offer!==null;$price=$wizardError?software_onboarding_posted('price_'.$index.'_'.$term):($offer?number_format($offer['amount_cents']/100,2,'.',''):''); ?>
            <td><label class="check"><input type="checkbox" name="offer_<?=$index?>_<?=$term?>" value="1" <?=$checked?'checked':''?>> Enable <?=esc($label)?></label><label><span class="sr-only"><?=esc($edition['name'].' '.$label)?> price</span><input type="text" name="price_<?=$index?>_<?=$term?>" value="<?=esc($price)?>" inputmode="decimal" maxlength="9" placeholder="USD"></label></td>
        <?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div>
        <div class="admin-callout"><strong>Trials need retained entitlement policy.</strong><br>Trial offers are not created by this build because current storage cannot preserve their duration and conversion rules. No trial will be implied from a zero price.</div>
        <?php software_onboarding_wizard_form_actions(2,3); ?></form>
    <?php elseif($step===3): ?>
        <form method="post"><?php admin_action('catalog_software_wizard_step');studio_hidden('wizard_step',3); ?>
        <h3>Licensing rules</h3><p>These rules are copied to every enabled edition and billing option.</p>
        <div class="workspace-grid"><label>Maximum concurrent installations <?php admin_help('Installation limit','The maximum number of active installations allowed for each issued license. Existing licenses retain the policy captured when they were issued.'); ?><input type="number" name="max_installations" min="1" max="25" required value="<?=esc($wizardError?software_onboarding_posted('max_installations',(string)$draft['policy']['max_installations']):$draft['policy']['max_installations'])?>"></label>
        <label>Update entitlement (months) <?php admin_help('Update entitlement','Use 0 for no time limit while the license remains valid, or choose up to 120 months.'); ?><input type="number" name="update_months" min="0" max="120" required value="<?=esc($wizardError?software_onboarding_posted('update_months',(string)$draft['policy']['update_months']):$draft['policy']['update_months'])?>"></label></div>
        <p class="hint">Domain restrictions and license duration are chosen when a license is issued. Automatic renewal follows the customer-authorized monthly or annual purchase, not this administrator form.</p>
        <details><summary>Advanced settings</summary><?php admin_input('module_key','Module key',$wizardError?software_onboarding_posted('module_key',$draft['policy']['module_key']):$draft['policy']['module_key'],'text','maxlength="80" placeholder="optional-module-key"');admin_input('dependencies','Dependency product codes',$wizardError?software_onboarding_posted('dependencies',$draft['policy']['dependencies']):$draft['policy']['dependencies'],'text','maxlength="1200"'); ?><p class="hint">Leave these blank unless the software runtime or another licensed product requires them.</p></details>
        <?php software_onboarding_wizard_form_actions(3,4); ?></form>
    <?php elseif($step===4): ?>
        <h3>Packages and releases</h3><p>Upload one universal full installation ZIP. CajunWebPro validates paths, expansion limits, special files, case collisions and nested archives without executing package code.</p>
        <form method="post" enctype="multipart/form-data" data-software-package-upload><?php admin_action('catalog_software_wizard_upload');studio_hidden('wizard_step',4);studio_hidden('wizard_target',5); ?><input type="hidden" name="MAX_FILE_SIZE" value="314572800">
        <?php admin_input('version','Release version',$draft['release']['version'],'text','required maxlength="40" pattern="[0-9A-Za-z][0-9A-Za-z._-]{0,39}"'); ?>
        <label>Universal full installation ZIP<input type="file" name="package" accept=".zip,application/zip" required></label><progress value="0" max="100" hidden data-upload-progress></progress><p class="hint" aria-live="polite" data-upload-status>Nothing has been uploaded.</p>
        <div class="admin-callout"><strong>One package, every enabled offering.</strong><br>The exact same private file, checksum and version are bound to each created offering. Upgrade-package roles, release notes and installation-document records require the reviewed release metadata extension and are not fabricated here.</div>
        <div class="admin-page-actions"><?=software_onboarding_wizard_link(3,'Previous')?><button class="btn gold">Validate package and continue <span aria-hidden="true">→</span></button></div></form>
    <?php else:
        $request=null;$requestError='';$key=$draft['request_key'];
        if($key!=='')try{$request=software_onboarding_request($key);}catch(InvalidArgumentException|RuntimeException $exception){$requestError=$exception->getMessage();}
        if(!$request||$request['state']!=='review'): ?><div class="notice warning" role="alert"><?=esc($requestError?:'The private package is no longer ready. Upload it again before creating products.')?></div><?=software_onboarding_wizard_link(4,'Return to package upload')?>
        <?php else: $contract=software_onboarding_wizard_contract($request['metadata']['wizard']); ?>
            <h3>Review and create</h3><p>Review the customer-facing product structure and private package evidence. Internal product codes will be generated consistently and remain available in the advanced catalog editor.</p>
            <dl><dt>Software</dt><dd><?=esc($contract['group']['name'])?></dd><dt>Description</dt><dd><?=esc($contract['group']['description'])?></dd><dt>Visibility</dt><dd>Private draft</dd><dt>Release</dt><dd><?=esc($contract['release']['version'])?></dd><dt>Package</dt><dd><?=esc((string)$request['original_name'])?> · <?=esc(number_format((int)$request['byte_size']))?> bytes · SHA-256 <?=esc(substr((string)$request['sha256'],0,16))?>…</dd></dl>
            <div class="table-wrap"><table><thead><tr><th>Edition</th><th>Billing</th><th>Price</th><th>Installations</th><th>Updates</th></tr></thead><tbody><?php foreach($contract['offers'] as $offer): ?><tr><td><?=esc($offer['edition_name'])?></td><td><?=esc(['once'=>'One-time','month'=>'Monthly','year'=>'Annual'][$offer['billing_term']])?></td><td>$<?=esc(number_format($offer['amount_cents']/100,2))?></td><td><?=esc($contract['policy']['max_installations'])?></td><td><?=esc($contract['policy']['update_months']===0?'While license is valid':$contract['policy']['update_months'].' months')?></td></tr><?php endforeach; ?></tbody></table></div>
            <form method="post"><?php admin_action('catalog_software_wizard_create');studio_hidden('request_key',(string)$request['request_key']); ?><p class="hint">Creation is one database transaction. A failure leaves every product, policy and package row unchanged and keeps this validated request available for review.</p><div class="admin-page-actions"><?=software_onboarding_wizard_link(4,'Previous')?><button class="btn gold">Create <?=count($contract['offers'])?> draft offering(s)</button></div></form>
        <?php endif;
    endif; ?></div><?php software_onboarding_wizard_summary($draft); ?></div>
    <?php if($draft['saved_at']!==''): ?><p class="hint">Draft last saved <?=esc($draft['saved_at'])?> UTC in this signed-in administrator session.</p><?php endif; ?>
    <form method="post"><?php admin_action('catalog_software_wizard_discard');admin_check('confirm','Discard this in-progress wizard draft. The uploaded package request remains in private expiry history.',false); ?><button class="btn outline">Discard draft</button></form></section><?php
}
function software_onboarding_legacy_admin_view(string $error):void{
    $key=is_string($_GET['software_upload']??null)?$_GET['software_upload']:'';
    if($key===''&&($_POST['action']??'')==='catalog_software_save'&&is_string($_POST['request_key']??null))$key=$_POST['request_key'];
    $request=null;$requestError='';if($key!=='')try{$request=software_onboarding_request($key);}catch(InvalidArgumentException|RuntimeException $exception){$requestError=$exception->getMessage();}
    ?><details class="workspace-card" open><summary>Add a package version to one existing product</summary><h2>Add software from a ZIP</h2><p>This compatibility workflow preserves the established one-product package route.</p><?php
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
    $canManage=staff_can('staff.manage',$user); ?><section class="workspace-card" id="software-onboarding"><h2>Add software from a ZIP</h2><p>The guided wizard creates a complete software family; the compatibility uploader below remains available for one existing product.</p><?php
    if(support_current()){echo '<p>Leave client support before managing private software packages.</p></section>';return;}
    if(!$canManage){echo '<p>Owner access is required for private software packages and license settings.</p></section>';return;}
    if(!software_commerce_ready()){echo '<p>Enable software commerce from Licenses &amp; software before using guided creation.</p></section>';return;}
    if(!software_onboarding_ready()){ ?><p>This adds one private staging table. Existing products, packages, licenses, prices and publication settings remain unchanged.</p><form method="post"><?php admin_action('catalog_software_prepare');admin_check('confirm','I have a current database and private-file backup.',false); ?><button class="btn gold">Enable guided software creation</button></form></section><?php return;}
    $done=is_string($_GET['onboarding_done']??null)?$_GET['onboarding_done']:'';$variants=is_string($_GET['onboarding_variants']??null)?(int)$_GET['onboarding_variants']:0;
    if($done!==''&&preg_match('/^[1-9][0-9]{0,9}$/D',$done)){ ?><div class="notice success"><strong>Draft software product saved.</strong> <?=max(1,$variants)?> offering(s) and their owner-private package bindings were saved without publishing or charging.</div><p class="button-row"><a class="btn outline" href="<?=esc(admin_url('studio-licenses'))?>#license-create">Issue a license</a><a class="btn outline" href="<?=esc(admin_url('catalog',['software_product'=>$done]))?>#software-onboarding">Add another version</a><a class="btn outline" href="<?=esc(admin_url('catalog',['id'=>$done]))?>#product-editor">Review price and publication</a></p><?php }
    software_onboarding_legacy_admin_view($error); ?></section><?php software_onboarding_wizard_admin_view($error);
}

<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/providers/catalog_import.php';
require_once CWP_CODE_ROOT.'/admin/views/catalog_import.php';
require_once CWP_CODE_ROOT.'/admin/controllers/catalog_variants.php';
require_once CWP_CODE_ROOT.'/app/billing/catalog_browse.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_onboarding.php';
require_once CWP_CODE_ROOT.'/admin/views/software_onboarding.php';
function catalog_selection(): array {
    $value=posted('product',40);if(!preg_match('/^([1-9][0-9]{0,8}):([1-9][0-9]{0,8})$/D',$value,$m))throw new InvalidArgumentException('Choose a current published service.');return [(int)$m[1],(int)$m[2]];
}
function catalog_admin_action(string $action,array $user): never {
    check_csrf();
    if(in_array($action,['catalog_software_retire','catalog_software_restore','catalog_software_delete'],true)){
        require_once CWP_CODE_ROOT.'/app/licenses/software_catalog_lifecycle.php';
        $id=gint($_POST,'id',1,9999999);
        $operation=substr($action,strlen('catalog_software_'));
        software_catalog_lifecycle($id,gint($_POST,'revision',1,9999999),posted('reviewed_sku',60),$operation,
            $operation==='delete'?posted('confirm_sku',60):posted('confirm',1));
        if($operation==='delete'){
            flash('Unused software draft deleted. Revision and audit history were retained.');
            redirect(admin_url('catalog'));
        }
        flash($operation==='retire'?'Software product retired. Existing rights were preserved.':'Software product restored as a private draft.');
        redirect(admin_url('catalog',['id'=>$id]).'#software-lifecycle');
    }
    if($action==='catalog_software_prepare'){
        if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Confirm that you have a current database and private-file backup.');
        software_product_model_prepare(posted('owner_password',1000));software_onboarding_prepare();
        flash('Guided software creation and normalized product organization enabled. Existing products, packages and licenses were preserved.');redirect(admin_url('catalog').'#software-onboarding');
    }
    if($action==='catalog_software_wizard_step'){
        $draft=software_onboarding_wizard_step($_POST);$target=gint($_POST,'wizard_target',1,5,(int)$draft['completed_step']+1);
        flash($target<=(int)$draft['completed_step']?'Software draft saved.':'Software draft saved. Continue with the next step.');
        redirect(admin_url('catalog',['software_wizard_step'=>$target]).'#software-onboarding');
    }
    if($action==='catalog_software_wizard_upload'){
        $request=software_onboarding_wizard_upload_file('package',$_POST);
        redirect(admin_url('catalog',['software_wizard_step'=>5,'software_wizard_upload'=>$request['request_key']]).'#software-onboarding');
    }
    if($action==='catalog_software_wizard_create'){
        $draft=software_onboarding_wizard_bound_draft($_POST);$requestKey=posted('request_key',64);
        if($draft['request_key']===''||!hash_equals($draft['request_key'],$requestKey))throw new InvalidArgumentException('Reload the reviewed software draft before creating it.');
        $result=software_onboarding_finish($requestKey,[]);software_onboarding_wizard_clear();
        flash($result['variant_count'].' private draft offering(s) created with the validated universal package. No product was published and no customer was charged.');
        redirect(admin_url('catalog',['id'=>$result['product_id'],'onboarding_done'=>$result['product_id'],'onboarding_variants'=>$result['variant_count']]).'#software-onboarding');
    }
    if($action==='catalog_software_wizard_discard'){
        if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Confirm discarding the current software wizard draft.');
        software_onboarding_wizard_discard($_POST);flash('Software wizard draft discarded. Private upload history remains available to bounded expiry cleanup.');
        redirect(admin_url('catalog',['software_wizard_step'=>1]).'#software-onboarding');
    }
    if($action==='catalog_software_wizard_resume'){
        $draft=software_onboarding_wizard_resume(posted('draft_key',64),$_POST);
        flash('Saved software draft loaded.');
        redirect(admin_url('catalog',['software_wizard_step'=>min(5,(int)$draft['completed_step']+1)]).'#software-onboarding');
    }
    if($action==='catalog_software_upload'){
        $request=software_onboarding_upload_file('package',gint($_POST,'software_product',0,9999999,0));redirect(admin_url('catalog',['software_upload'=>$request['request_key']]).'#software-existing-package-tools');
    }
    if($action==='catalog_software_save'){
        $result=software_onboarding_finish(posted('request_key',64),$_POST);flash($result['reused']?'The identical private package was already saved; its existing product and asset were retained.':'Draft software product and private package saved.');redirect(admin_url('catalog',['id'=>$result['product_id'],'software_product'=>$result['product_id'],'onboarding_done'=>$result['product_id']]).'#software-existing-package-tools');
    }
    if(str_starts_with($action,'catalog_import_')){
        provider_catalog_import_owner();
        if(in_array($action,['catalog_import_variant_prepare','catalog_import_variant_create'],true))provider_catalog_variant_admin_action($action);
        if($action==='catalog_import_prepare'){
            if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Confirm that you have a current backup.');
            provider_catalog_import_prepare();flash('Observed hosting type imports enabled. Existing catalog products are unchanged.');redirect(admin_url('catalog'));
        }
        if($action==='catalog_import_catalog_prepare'){
            provider_package_types_prepare(posted('owner_password',1000));flash('20i hosting catalog discovery enabled. Refresh the catalog to load its hosting types.');redirect(admin_url('catalog',['import_source'=>'package.types']));
        }
        if($action==='catalog_import_catalog_refresh'){
            $revision=posted('profile_revision',10);
            if(!preg_match('/^[1-9][0-9]{0,9}$/D',$revision)||(int)$revision>2147483647)throw new InvalidArgumentException('Reload the current hosting catalog form.');
            $state=provider_inventory_refresh(posted('profile_id',32),(int)$revision,posted('owner_password',1000),null,null,\CajunWebPro\Foundation\TwentyIInventory\InventoryRead::PACKAGE_TYPES);
            flash($state==='complete'?'20i hosting types saved. Review them below before creating local drafts.':'The hosting catalog refresh could not be completed. Existing products are unchanged; refresh again before importing from this catalog.',$state==='complete'?'success':'error');
            redirect(admin_url('catalog',['import_source'=>'package.types']));
        }
        if($action==='catalog_import_batch'){
            if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Confirm importing these hosting types as local drafts.');
            $source=posted('import_source',20)?:'package.types';$term=posted('term',10);$prefix=posted('sku_prefix',40);
            $result=provider_catalog_import_batch(posted('preview_hash',64),$term,$prefix,posted('owner_password',1000),$source,gint($_POST,'import_offset',0,8192,0));
            flash($result['created_count'].' draft(s) created. '.$result['existing_count'].' existing product(s) preserved. '.$result['remaining_count'].' type(s) remain to import.');
            $query=['import_source'=>$source,'batch_term'=>$term,'batch_prefix'=>$prefix];
            if($result['next_offset']!==null)$query['import_offset']=$result['next_offset'];
            redirect(admin_url('catalog',$query));
        }
        if($action==='catalog_import_create'){
            if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Confirm creation of this local draft.');
            $id=provider_catalog_import_create(posted('preview_hash',64),posted('type_ref',18),posted('sku',60),posted('term',10),posted('owner_password',1000),posted('import_source',20)?:'packages.list');
            flash('Observed hosting type saved as a local draft, or its existing draft retained. Review its price, terms and image. No product was published or ordered.');redirect(admin_url('catalog',['id'=>$id]));
        }
        if($action==='catalog_import_image'){
            $id=gint($_POST,'id',1,9999999);provider_catalog_import_image($id,gint($_POST,'revision',1,9999999),gint($_POST,'image_revision',0,9999999),posted('remove_image',1)==='1',posted('owner_password',1000));flash('Draft product image saved. If this product already has a published offer, changes need review before its storefront card is current.');redirect(admin_url('catalog',['id'=>$id]).'#product-image');
        }
        throw new InvalidArgumentException('Unknown catalog import action.');
    }
    if($action==='catalog_migrate'){
        if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Confirm that you have a current backup.');catalog_migrate(posted('owner_password',1000));flash('Service catalog enabled. Add your approved products and prices.');redirect(admin_url('catalog'));
    }
    catalog_require(in_array($action,['catalog_preview','catalog_issue','catalog_void'],true));
    if($action==='catalog_save'){
        $id=catalog_save(gint($_POST,'id',0,9999999),gint($_POST,'revision',0,9999999),$_POST);flash('Product saved with a new revision. Existing invoices keep their original price.');redirect(admin_url('catalog',['id'=>$id]+(($_POST['family']??null)==='vps'?['product_family'=>'vps']:[])));
    }
    if($action==='catalog_void'){
        if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Confirm cancellation of this unpaid invoice.');$job=gint($_POST,'job_id',1,9999999);catalog_transition($job,gint($_POST,'invoice_id',1,9999999),'void',posted('reason',500));flash('Invoice voided. Its price record remains available.');redirect(admin_url('studio-job',['id'=>$job]));
    }
    if(in_array($action,['catalog_preview','catalog_issue'],true)){
        [$product,$revision]=catalog_selection();$job=gint($_POST,'job_id',1,9999999);$qty=gint($_POST,'quantity',1,100);$instructions=posted('instructions',6000);
        if($action==='catalog_preview'){
            studio_job($job);$GLOBALS['catalog_preview']=catalog_quote($product,$revision,$qty);catalog_admin_render('catalog-invoice',$user,'');
        }
        if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Review and confirm the exact invoice amount and service period.');
        catalog_issue($job,$product,$revision,$qty,$instructions,posted('request_key',64));flash('Invoice issued. No payment was collected and no subscription was created.');redirect(admin_url('studio-job',['id'=>$job]));
    }
    throw new InvalidArgumentException('Unknown catalog action.');
}
function catalog_admin_render(string $view,array $user,string $error): never {
    if($view==='catalog-invoice'&&!staff_can('clients.manage',$user)){http_response_code(403);admin_head('Access unavailable','catalog',$user);echo '<p>Both catalog and client-workspace permissions are required to issue invoices.</p>';admin_foot();exit;}
    // Send the missing-product status before shared navigation can flush the response.
    $selectedId=$view==='catalog'&&is_string($_GET['id']??null)?(int)$_GET['id']:0;
    $selectedProduct=null;
    if($selectedId&&catalog_ready()){
        $selectedProduct=one('SELECT * FROM '.table('catalog_products').' WHERE id=?',[$selectedId]);
        if(!$selectedProduct){
            http_response_code(404);
            admin_head('Product not found','catalog',$user);
            echo '<p>Product not found.</p><p><a href="'.esc(admin_url('catalog')).'">Return to catalog</a></p>';
            admin_foot();exit;
        }
    }
    admin_head($view==='catalog-invoice'?'Review service invoice':'Catalog & licensing','catalog',$user);
    if(!catalog_ready()){
        if($error)echo '<div class="notice error" role="alert">'.esc($error).'</div>';
        if(!staff_ready()||!studio_ready())echo '<p>Enable administrator accounts and the client workspace first.</p>';
        elseif(staff_can('staff.manage',$user)){?><section class="workspace-card"><h2>Enable the service catalog</h2><p>Add approved service prices and issue invoices using your existing clients and projects. This creates three catalog tables; existing invoices and estimator settings stay in place.</p><form method="post"><?php admin_action('catalog_migrate');admin_input('owner_password','Your current owner password','','password','required autocomplete="current-password"');admin_check('confirm','I have a current database and file backup.',false);?><button class="btn gold">Enable service catalog</button></form></section><?php }
        else echo '<p>Ask an owner to enable the service catalog.</p>';
        admin_foot();exit;
    }
    if($view==='catalog-invoice'){
        if($error)echo '<div class="notice error" role="alert">'.esc($error).'</div>';
        $jobId=(int)($_POST['job_id']??$_GET['job_id']??0);try{$job=studio_job($jobId);}catch(InvalidArgumentException){http_response_code(404);echo '<p>Project not found.</p>';admin_foot();exit;}
        echo '<p>Project: <strong>'.esc($job['title']).'</strong>. This issues one manual invoice for the selected service period. No card charge, recurring enrollment or automatic renewal occurs. Tax and discounts are not calculated in this version; confirm that the configured price is appropriate before issuing.</p>';
        $products=[];foreach(catalog_public() as $p)$products[$p['id'].':'.$p['revision']]=$p['sku'].' · '.$p['title'].' · $'.gmoney((int)$p['amount_cents']).' + $'.gmoney((int)$p['setup_cents']).' setup · '.catalog_terms()[$p['term']];
        $input=[];foreach(['product','quantity','instructions'] as $key)$input[$key]=is_string($_POST[$key]??null)?$_POST[$key]:'';
        if(!$products)echo '<p>Publish a configured service in the catalog first.</p>';
        else{?><section class="workspace-card"><h2>Select service</h2><form method="post"><?php admin_action('catalog_preview');studio_hidden('job_id',$jobId);admin_select('product','Current published product and price',$products,$input['product']);admin_input('quantity','Units (setup fee applies once per invoice)',$input['quantity']?:'1','number','min="1" max="100" required');admin_textarea('instructions','Manual payment instructions',$input['instructions']);?><button class="btn outline">Review invoice</button></form></section><?php }
        if($p=$GLOBALS['catalog_preview']??null){?><section class="workspace-card catalog-review"><h2>Confirm exact invoice</h2><?php catalog_snapshot_view($p);?><p><?=nl2br(esc($input['instructions']))?></p><form method="post"><?php admin_action('catalog_issue');studio_hidden('job_id',$jobId);studio_hidden('product',$p['id'].':'.$p['revision']);studio_hidden('quantity',$p['quantity']);studio_hidden('instructions',$input['instructions']);studio_hidden('request_key',bin2hex(random_bytes(32)));admin_check('confirm','I reviewed the price, service period and client agreement. Issue this manual invoice.',false);?><button class="btn gold">Issue reviewed invoice</button></form></section><?php }
        echo '<p><a href="'.esc(admin_url('studio-job',['id'=>$jobId])).'">Return to project</a></p>';admin_foot();exit;
    }
    ?><p class="admin-intro">Manage products from one home. Importing, editing or uploading an image never publishes, orders, provisions or charges anything. Hosting publication and customer licensing keep their existing review and authorization boundaries.</p>
    <section class="workspace-card catalog-primary-actions" aria-labelledby="catalog-primary-actions"><h2 id="catalog-primary-actions">Start a product task</h2><div class="workspace-grid">
    <a class="catalog-primary-action" href="<?=esc(admin_url('catalog',['import_source'=>'package.types']))?>#hosting-import"><strong>Import 20i products</strong><span>Create local drafts from the saved 20i catalog. Prices, terms and publication still need review.</span></a>
    <a class="catalog-primary-action" href="<?=esc(admin_url('catalog',['software_wizard_step'=>1]))?>#software-onboarding"><strong>Add software</strong><span>Use the guided wizard for editions, billing, licensing and one shared package.</span></a>
    <?php if(staff_can('staff.manage',$user)): ?>
    <a class="catalog-primary-action" href="<?=esc(admin_url('studio-licenses'))?>#license-create"><strong>Issue customer license</strong><span>Choose registered software and a customer without repeating product setup.</span></a>
    <?php endif; ?>
    </div><p class="button-row"><a class="btn outline" href="<?=esc(admin_url('hosting-offers'))?>">Hosting offers &amp; publication</a><a class="btn outline" href="<?=esc(page_url('packages'))?>">View published services</a></p></section><?php
    $softwareWizardErrorRendered=function_exists('software_onboarding_admin_view')&&software_onboarding_admin_view($user,$error);
    if($error&&!$softwareWizardErrorRendered)echo '<div class="notice error" role="alert">'.esc($error).'</div>';
    $browseError='';
    try{$productBrowse=catalog_admin_browse($_GET);}catch(InvalidArgumentException $e){$productBrowse=catalog_admin_browse([]);$browseError=$e->getMessage();}
    $localProducts=all('SELECT * FROM '.table('catalog_products').$productBrowse['where'].' ORDER BY id DESC LIMIT 51 OFFSET '.$productBrowse['offset'],$productBrowse['params']);
    $moreProducts=count($localProducts)>50;$localProducts=array_slice($localProducts,0,50);
    $productContexts=[];$productContextError='';
    try{$productContexts=catalog_admin_product_contexts($localProducts);}catch(InvalidArgumentException|RuntimeException|LogicException $e){if($e instanceof PDOException)throw $e;$productContextError=$e->getMessage();}
    ?><section class="workspace-card" id="catalog-products"><h2>Your products</h2><p>These are products saved in CajunWebPro, newest first. Plans created at 20i appear in the importer below until you import them.</p>
    <?php if($browseError!=='')echo '<p class="notice warning">'.esc($browseError).'</p>'; ?>
    <?php if($productContextError!=='')echo '<p class="notice warning">Product readiness could not be verified: '.esc($productContextError).'</p>'; ?>
    <form method="get" class="catalog-filters"><input type="hidden" name="view" value="catalog">
    <?php admin_input('product_search','Find by product name or SKU',$productBrowse['query']['product_search'],'search','maxlength="120"');
    admin_select('product_family','Product type',[''=>'All types']+catalog_families(),$productBrowse['query']['product_family']);
    admin_select('product_status','Status',[''=>'All statuses','draft'=>'Draft','published'=>'Published','retired'=>'Retired'],$productBrowse['query']['product_status']); ?>
    <button class="btn outline">Find products</button><a href="<?=esc(admin_url('catalog'))?>#catalog-products">Clear filters</a></form>
    <?php if($productBrowse['query']['product_family']==='vps'){
        require_once CWP_CODE_ROOT.'/admin/views/catalog_vps.php';
        catalog_vps_compare($localProducts);
    }else{ ?>
        <p><a href="<?=esc(admin_url('catalog',['product_family'=>'vps','product_status'=>'draft']))?>#vps-comparison">Compare VPS drafts</a></p>
    <?php } ?>
    <div class="table-wrap"><table><thead><tr><th>Product</th><th>Readiness</th><th>Unit / setup USD</th><th>Revision</th></tr></thead><tbody>
    <?php if(!$localProducts): ?><tr><td colspan="4"><?=array_filter($productBrowse['query'])||$productBrowse['page']>1?'No products match these filters. Clear filters or return to the first page.':'No local products yet. Import 20i plans below, or create a product.'?></td></tr><?php endif; ?>
    <?php foreach($localProducts as $item): $contextVerified=isset($productContexts[(int)$item['id']]);$context=$productContexts[(int)$item['id']]??catalog_admin_product_readiness($item,null,null,false); ?><tr><td data-label="Product"><div class="catalog-product-cell"><?php if($context['image_id']!==null): ?><img class="catalog-product-thumb" src="<?=esc(site_url('media/index.php?id='.$context['image_id']))?>" alt="Artwork for <?=esc($item['title'])?>" loading="lazy" decoding="async"><?php endif; ?><span><a href="<?=esc(admin_url('catalog',['id'=>$item['id']]))?>"><?=esc($item['sku'].' · '.$item['title'])?></a><small><?=esc((catalog_families()[$item['family']]??$item['family']).' · '.$item['status'].' · '.(catalog_terms()[$item['term']]??$item['term']))?></small><?php if($context['image_label']!==null): ?><small><?=esc($context['image_label'])?><?php if($context['image_label']!=='Image ready'): ?> — <a href="<?=esc(admin_url('catalog',['id'=>$item['id']]))?>#product-image">Add image</a><?php endif; ?></small><?php endif; ?></span></div></td><td data-label="Readiness"><div class="catalog-readiness"><?php foreach($context['missing'] as $label): ?><span class="status-badge warning"><?=esc($label)?></span><?php endforeach; ?><?php if(!$contextVerified): ?><span class="status-badge warning">Readiness unavailable</span><?php elseif($context['offer_label']!==null): ?><span class="status-badge <?=$context['offer_needs_review']?'warning':'active'?>"><?=esc($context['offer_label'])?></span><a href="<?=esc(admin_url('hosting-offers',['product_id'=>$item['id']]))?>"><?=esc($context['offer_action'])?></a><?php elseif(!$context['missing']): ?><span class="status-badge active">Product details ready</span><?php endif; ?></div></td><td data-label="Unit / setup USD"><?=esc($item['amount_cents']===null?'Not configured':gmoney((int)$item['amount_cents']))?> / <?=esc(gmoney((int)$item['setup_cents']))?></td><td data-label="Revision"><?=(int)$item['revision']?></td></tr><?php endforeach; ?>
    </tbody></table></div><nav class="button-row" aria-label="Local product pages"><span>Page <?=$productBrowse['page']?></span><?php if($productBrowse['page']>1): ?><a href="<?=esc(catalog_admin_browse_url($productBrowse,$productBrowse['page']-1))?>">Previous products</a><?php endif; ?><?php if($moreProducts&&$productBrowse['page']<10000): ?><a href="<?=esc(catalog_admin_browse_url($productBrowse,$productBrowse['page']+1))?>">More products</a><?php endif; ?></nav>
    <p class="hint">Hosting storefront visibility is managed in <a href="<?=esc(admin_url('hosting-offers'))?>">Hosting offers</a>. A hosting product may remain a draft here while its separately reviewed offer is published.</p></section><?php
    $id=$selectedId;$p=$selectedProduct;
    $advancedAction=is_string($_POST['action']??null)?$_POST['action']:'';
    $newFamily=is_string($_GET['new_family']??null)?$_GET['new_family']:'';
    $vpsDraft=!$id&&($_GET['vps_draft']??null)==='1'&&$productBrowse['query']['product_family']==='vps';
    $advancedOpen=$vpsDraft||$id>0||array_key_exists('import_source',$_GET)||($newFamily!==''&&$newFamily!=='software')
        ||str_starts_with($advancedAction,'catalog_import_')||in_array($advancedAction,['catalog_save','catalog_product_retire','catalog_product_delete'],true);
    ?><details class="workspace-card catalog-advanced-tools" id="catalog-advanced-tools" tabindex="-1" data-admin-deep-link-target<?=$advancedOpen?' open':''?>><summary>Advanced and existing-product tools</summary><p class="hint">Import provider records or edit explicit SKUs and legacy product fields. New software should use the guided creation flow above.</p><?php
    provider_catalog_import_admin_view($user);
    $values=($p??[])+['sku'=>'','title'=>'','family'=>$vpsDraft?'vps':catalog_admin_new_family($_GET),'status'=>'draft','term'=>'once','currency'=>'USD','amount'=>'','setup'=>'0.00','cost'=>'','provider_ref'=>'','summary'=>'','features'=>'','terms'=>'','sort_order'=>'0','revision'=>0];
    if($p){$values['amount']=gmoney($p['amount_cents']===null?null:(int)$p['amount_cents']);$values['setup']=gmoney((int)$p['setup_cents']);$values['cost']=gmoney($p['cost_cents']===null?null:(int)$p['cost_cents']);}
    if($error&&($_POST['action']??'')==='catalog_save')foreach(array_keys($values) as $key)if(is_string($_POST[$key]??null))$values[$key]=$_POST[$key];
    $vpsEditor=$vpsDraft||($p['family']??null)==='vps';
    $familyChoices=catalog_families();if(!staff_can('staff.manage',$user))unset($familyChoices['software']); ?>
    <section class="workspace-card" id="product-editor" tabindex="-1" data-admin-deep-link-target><h2><?=$id?'Edit product':'New product'?></h2><form method="post"><?php admin_action('catalog_save');studio_hidden('id',$id);studio_hidden('revision',$values['revision']);?><div class="workspace-grid"><div><?php admin_input('sku','Unique SKU',$values['sku'],'text','required maxlength="60"');?><p class="hint">An internal product code. The guided software upload flow will create this automatically; this advanced editor still accepts an explicit unique code.</p><?php admin_input('title',$values['family']==='software'?'Software name':'Product name',$values['title'],'text','required maxlength="120"');if($vpsEditor){
        require_once CWP_CODE_ROOT.'/admin/views/catalog_vps.php';
        admin_select('family','Product family',['vps'=>'VPS (private)'],'vps');
        admin_select('status','Visibility',['draft'=>'Draft','retired'=>'Retired'],$values['status']);
        catalog_vps_editor($p,$error!==''&&$advancedAction==='catalog_save');
    }else{
        admin_select('family','Product family',$familyChoices,$values['family']);
        admin_select('status','Visibility',['draft'=>'Draft','published'=>'Published','retired'=>'Retired'],$values['status']);
    }admin_select('term','Service period',catalog_terms(),$values['term']);if(!$vpsEditor){?><p class="hint">New software must start as a private draft and receives a default license policy atomically. Use a zero setup fee for monthly and annual software. A one-time software offer may include a single setup fee per order. Software linked to an edition or referenced by orders, licenses, assets or plan change quotes keeps its SKU, family and billing term. Retire the offer to stop new sales and create a new variant for different terms. Existing licenses and support rights remain in place.</p><?php }admin_input('currency','Currency','USD','text','readonly');admin_input('amount','Unit price in USD',$values['amount'],'text','inputmode="decimal" placeholder="Not configured"');admin_input('setup','One-time setup fee in USD',$values['setup'],'text','inputmode="decimal"');?></div><div><?php admin_textarea('summary','Public summary',$values['summary'],3,1000);admin_textarea('features','Public features (one per line)',$values['features'],4,4000);admin_textarea('terms','Public service terms / included period',$values['terms'],4,4000);admin_input('sort_order','Display order',$values['sort_order'],'number','min="0" max="9999"');?><details><summary>Internal product information</summary><p>Only administrators with catalog access see these values. Enter identifiers, never provider credentials.</p><?php admin_input('cost','Internal cost in USD (optional)',$values['cost'],'text','inputmode="decimal"');admin_input('provider_ref','Internal provider product reference (optional)',$values['provider_ref'],'text','maxlength="160"');?></details></div></div><button class="btn gold">Save product</button></form></section>
    <?php if($p&&$p['family']==='software'&&staff_can('staff.manage',$user)&&!support_current()&&!array_key_exists('support',$_GET)){
        $restoring=$p['status']==='retired';
        $lifecycleFields=static function(string $operation)use($p):void{
            admin_action('catalog_software_'.$operation);
            studio_hidden('id',$p['id']);studio_hidden('revision',$p['revision']);studio_hidden('reviewed_sku',$p['sku']);
        }; ?>
        <section class="workspace-card" aria-labelledby="software-lifecycle-title" id="software-lifecycle" tabindex="-1">
            <h2 id="software-lifecycle-title">Software availability</h2>
            <p><?=esc($p['title'])?> · <?=esc($p['sku'])?> · <?=esc(ucfirst($p['status']))?> · Revision <?=(int)$p['revision']?></p>
            <p><?=$restoring?'Restore this product as a private draft. Review its terms and licensing before publishing again.':'Retiring this offer stops new sales. Existing subscriptions, licenses and paid access continue.'?></p>
            <form method="post">
                <?php $lifecycleFields($restoring?'restore':'retire'); ?>
                <label><input type="checkbox" name="confirm" value="1" required> Confirm <?=$restoring?'restoration as a draft':'retirement'?> of <?=esc($p['sku'])?></label>
                <button type="submit"><?=$restoring?'Restore as draft':'Retire product'?></button>
            </form>
            <?php if($p['status']==='draft'){ ?>
            <details><summary>Delete an unused draft</summary>
                <p>Deletion is permanent. Only never-published drafts with the original default policy and no linked records qualify. Revision and audit history stay on file.</p>
                <form method="post">
                    <?php $lifecycleFields('delete'); ?>
                    <label>Type <?=esc($p['sku'])?> to confirm deletion<input type="text" name="confirm_sku" maxlength="60" required autocomplete="off"></label>
                    <button type="submit">Delete draft permanently</button>
                </form>
            </details>
            <?php } ?>
        </section>
    <?php } ?>
    <?php if($p)provider_catalog_variant_admin_view($p,$user); ?>

    <?php if($id){?><section class="workspace-card"><h2>Price and publication history</h2><p>Last 20 saved revisions. Issued invoices keep the price and service text they were issued with.</p><?php foreach(all('SELECT r.*,u.name FROM '.table('catalog_revisions').' r LEFT JOIN '.table('users').' u ON u.id=r.actor_id WHERE r.product_id=? ORDER BY r.revision DESC LIMIT 20',[$id]) as $r){$v=json_decode($r['snapshot'],true,32,JSON_THROW_ON_ERROR);echo '<p>Revision '.(int)$r['revision'].' · '.esc($r['created_at'].' UTC · '.$r['name'].' · '.$v['status'].' · '.($v['amount_cents']===null?'No price':'$'.gmoney((int)$v['amount_cents'])).' + $'.gmoney((int)$v['setup_cents']).' setup').'</p>';}?></section><?php }
    if($p)provider_catalog_import_image_view($p,$user);
    ?></details><?php
    admin_foot();exit;
}

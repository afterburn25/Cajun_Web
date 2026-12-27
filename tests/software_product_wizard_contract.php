<?php
/** Portable source contract for the generic five-step software-product wizard. */
declare(strict_types=1);
$root=dirname(__DIR__);$checks=0;
function spw_ok(bool $pass,string $name):void{global $checks;if(!$pass)throw new RuntimeException($name);$checks++;echo 'PASS '.$name.PHP_EOL;}
function spw_deny(callable $work,string $name):void{try{$work();}catch(InvalidArgumentException|RuntimeException|LogicException){spw_ok(true,$name);return;}spw_ok(false,$name);}
function spw_source(string $path):string{global $root;$source=file_get_contents($root.'/'.$path);if(!is_string($source))throw new RuntimeException('Missing '.$path);return $source;}
function spw_require_focused_visual_sources(string $workflow,array $paths):void{
    $pushStart=strpos($workflow,"  push:\n");
    $pullStart=strpos($workflow,"  pull_request:\n");
    $dispatchStart=strpos($workflow,"  workflow_dispatch:\n");
    if($pushStart===false||$pullStart===false||$dispatchStart===false
        ||$pushStart>=$pullStart||$pullStart>=$dispatchStart)throw new RuntimeException('Invalid focused workflow event blocks.');
    $push=substr($workflow,$pushStart,$pullStart-$pushStart);
    $pull=substr($workflow,$pullStart,$dispatchStart-$pullStart);
    foreach($paths as $path){
        $needle="      - '".$path."'";
        if(substr_count($push,$needle)!==1||substr_count($pull,$needle)!==1
            ||substr_count($workflow,$needle)!==2)throw new RuntimeException('Invalid focused visual trigger '.$path.'.');
    }
}
try{
    $view=spw_source('site/admin/views/software_onboarding.php');
    $components=spw_source('site/includes/layout/admin_components.php');
    $service=spw_source('site/app/licenses/software_onboarding.php');
    $router=spw_source('site/admin/controllers/router.php');
    $studio=spw_source('site/admin/controllers/studio.php');
    $controller=spw_source('site/admin/controllers/catalog.php');
    $actions=spw_source('site/admin/controllers/actions.php');
    $adminJs=spw_source('site/assets/js/admin.js');
    $licenseView=spw_source('site/admin/views/studio/licenses.php');
    $workflow=spw_source('.github/workflows/software-onboarding-native.yml');
    $native=spw_source('tests/software_onboarding_native.php');
    $browser=spw_source('tests/software_commerce_cases.py');
    $focusedWorkflow=spw_source('.github/workflows/software-focused-acceptance.yml');
    foreach(['Product information','Pricing and billing','Licensing rules','Packages and releases','Review and create'] as $heading)
        spw_ok(str_contains($view,$heading),'Wizard renders '.$heading);
    spw_ok(str_contains($view,"admin_component_wizard_steps(['Product','Pricing','Licensing','Packages','Review'],\$current)")
        &&!str_contains($view,'class="admin-steps"'),'Wizard delegates progress to the shared accessible five-step component');
    $helpTopics=['Editions','Billing options','Installation limit','Maximum lifetime activations','Update entitlement',
        'Support entitlement','Staging domains','Development domains','Domain restriction','License duration'];
    spw_ok(!array_filter($helpTopics,static fn(string $topic):bool=>stripos($view,$topic)===false)&&substr_count($view,"'summary'=>")>=11,
        'Wizard uses shared contextual help for product, billing and every entitlement decision');
    spw_ok(str_contains($view,"'label'=>'Support entitlement'")
        &&str_contains($view,"'label'=>'License duration'"),
        'Accessible help names stay concise while visible labels retain their units');
    $lowerView=strtolower($view);
    spw_ok(str_contains($lowerView,'deactivating a domain frees a concurrent installation slot')
        &&str_contains($lowerView,'customer issuance fails closed until a selected resolver mode is supported')
        &&str_contains($lowerView,'cannot be combined with a recurring offer or a perpetual customer license'),
        'Entitlement guidance distinguishes lifetime use, resolver readiness and fixed-duration compatibility');
    spw_ok(str_contains($lowerView,'current runtime does not enforce support access from this value')
        &&substr_count($lowerView,'current runtime does not classify')===2
        &&substr_count($lowerView,'every registered domain still counts toward installation and lifetime activation limits')===2
        &&!str_contains($lowerView,'additional non-production'),
        'Policy metadata guidance does not promise unenforced support access or extra environment-domain slots');
    spw_ok(substr_count($view,'data-admin-unsaved-warning')===4
        &&str_contains($view,"admin_component_input('software-wizard-step1','software_name'")
        &&str_contains($view,"admin_component_textarea('software-wizard-step4','release_notes'")
        &&str_contains($view,"admin_component_notice('error','Could not save this step'"),
        'Every editable wizard step opts into shared fields, error notice and unsaved-change protection');
    spw_ok(str_contains($view,'function software_onboarding_wizard_error(string $error,mixed $action):bool')
        &&str_contains($view,"return \$error!==''&&is_string(\$action)&&str_starts_with(\$action,'catalog_software_wizard_');")
        &&str_contains($view,'function software_onboarding_admin_view(array $user,string $error):bool')
        &&substr_count($view,'return false;')>=4
        &&str_contains($view,"return software_onboarding_wizard_error(\$error,\$_POST['action']??null);")
        &&str_contains($controller,"\$softwareWizardErrorRendered=function_exists('software_onboarding_admin_view')&&software_onboarding_admin_view(\$user,\$error);")
        &&substr_count($controller,"if(\$error)echo '<div class=\"notice error\" role=\"alert\">'.esc(\$error).'</div>';" )===2
        &&str_contains($controller,"if(\$error&&!\$softwareWizardErrorRendered)echo '<div class=\"notice error\" role=\"alert\">'.esc(\$error).'</div>';"),
        'Only a wizard component that actually renders owns the single safe catalog error alert');
    spw_ok(str_contains($view,"'software_description','Description',\$description,['rows'=>4,'maxlength'=>1000]")
        &&str_contains($view,"'release_notes','Release notes',\$recoverPosted?software_onboarding_posted('release_notes',\$draft['release']['release_notes']):\$draft['release']['release_notes'],['rows'=>5,'maxlength'=>4000]")
        &&str_contains($view,"'installation_instructions','Installation instructions',\$recoverPosted?software_onboarding_posted('installation_instructions',\$draft['release']['installation_instructions']):\$draft['release']['installation_instructions'],['rows'=>6,'maxlength'=>8000]"),
        'Shared textareas preserve the established product and release row heights');
    spw_ok(str_contains($view,"<details><summary>Advanced settings</summary><?php admin_component_input('software-wizard-step1','image_ref'")
        &&str_contains($view,'Reviewed media identifier')&&str_contains($view,'It does not upload or fetch an image.'),
        'Optional raw media identifier is confined to an accurately described advanced boundary');
    spw_ok(str_contains($view,'data-software-editions')&&str_contains($view,'data-software-edition-count')
        &&str_contains($view,'data-software-edition-add')&&str_contains($view,'Add another edition')
        &&str_contains($view,'data-software-edition-configured='),
        'Product step renders only configured edition cards with an explicit bounded add control');
    spw_ok(str_contains($view,'function software_onboarding_recovered_edition_count(array $draft,bool $recoverPosted):int')
        &&str_contains($view,"foreach(['edition_name_','edition_description_'] as \$prefix)")
        &&str_contains($view,'$count=max($count,$index+1)')
        &&str_contains($view,'$editionCount=software_onboarding_recovered_edition_count($draft,$recoverPosted);'),
        'Authenticated validation recovery never hides a populated edition behind a stale auxiliary count');
    spw_ok(str_contains($view,"?'':' hidden'?>>")
        &&str_contains($view,'[data-software-editions] [data-software-edition][hidden]{display:block!important}')
        &&str_contains($view,'all six optional edition slots are shown')
        &&str_contains($adminJs,'cards.forEach((card,index)=>{card.hidden=index>='),
        'Server-rendered edition visibility is authoritative while no-script creation retains all six slots');
    spw_ok(str_contains($adminJs,"cards.length!==6")&&str_contains($adminJs,"next.hidden=false;sync()")
        &&str_contains($adminJs,"input.focus()")&&str_contains($adminJs,"add.hidden=visible>=cards.length"),
        'Edition add control reveals one bounded slot, updates status and moves keyboard focus');
    spw_ok(str_contains($view,'Existing product package tools (advanced)')
        &&str_contains($view,"\$legacyOpen?' open':''")
        &&str_contains($controller,"'software_wizard_upload'=>\$request['request_key']")
        &&str_contains($adminJs,"target.searchParams.has('software_wizard_upload')")
        &&str_contains($controller,'id="catalog-advanced-tools"')
        &&str_contains($controller,'Advanced and existing-product tools')
        &&str_contains($licenseView,'Advanced quick issue for experienced administrators')
        &&!str_contains($licenseView,'<details open><summary>Quick issue for experienced administrators'),
        'Compatibility upload, provider import, explicit SKU editing and quick issue stay available behind advanced boundaries without sharing the wizard review query');
    spw_ok(substr_count($controller,"#software-existing-package-tools")>=2
        &&str_contains($controller,"'software_product'=>\$result['product_id']")
        &&str_contains($licenseView,"#software-existing-package-tools\">Add another version")
        &&str_contains($view,'$key!==\'\'||$boundProduct')
        &&substr_count($view,'tabindex="-1" data-admin-deep-link-target')>=2,
        'Legacy upload, save and add-version routes visibly open and target the existing-package boundary');
    spw_ok(str_contains($controller,"['software_wizard_step'=>1]))?>#software-onboarding")
        &&str_contains($controller,"(\$newFamily!==''&&\$newFamily!=='software')")
        &&str_contains($licenseView,"['software_wizard_step'=>1])).'#software-onboarding")
        &&!str_contains($licenseView,"['new_family'=>'software']"),
        'Ordinary Add software actions target only the guided wizard instead of opening legacy catalog tools');
    spw_ok(str_contains($adminJs,"target?.matches('[data-admin-deep-link-target]')")
        &&str_contains($adminJs,'target.focus({preventScroll:true})')
        &&str_contains($controller,'id="catalog-advanced-tools" tabindex="-1" data-admin-deep-link-target')
        &&str_contains($controller,'id="product-editor" tabindex="-1" data-admin-deep-link-target'),
        'Accessible deep links move focus to their visible wizard, package or catalog target');
    spw_ok(str_contains($licenseView,"\$quickIssueRecovery=\$error!==''&&is_string(\$_POST['action']??null)&&\$_POST['action']==='software_license_review'")
        &&str_contains($licenseView,'if($quickIssueRecovery)return is_string($_POST[$name]??null)?$_POST[$name]:$fallback;')
        &&str_contains($licenseView,"<details<?=\$quickIssueRecovery?' open':''?>><summary>Advanced quick issue"),
        'Quick-issue validation errors override stale review input and reopen the current corrective form');
    spw_ok(str_contains($view,"['once'=>'One-time','month'=>'Monthly','year'=>'Annual']")
        &&str_contains($service,"in_array(\$term,['once','month','year'],true)"),'Generic pricing supports one-time, monthly and annual choices');
    spw_ok(str_contains($view,'Save as draft')&&str_contains($view,"software_onboarding_wizard_link(\$step-1,'Previous')")
        &&str_contains($service,"\$_SESSION['software_product_wizard']"),'Previous, next and session draft controls are explicit');
    spw_ok(str_contains($view,'workspace-grid software-onboarding-layout')
        &&str_contains($view,'table-wrap software-pricing-table')
        &&str_contains($view,'role="region" aria-label="Edition pricing and billing options" tabindex="0"')
        &&str_contains(spw_source('site/assets/css/admin.css'),'.software-onboarding-layout,.software-onboarding-layout>div,.software-onboarding-layout>div>form{max-width:100%;min-width:0}.software-pricing-table{width:100%;max-width:100%;min-width:0;overflow-x:auto;contain:inline-size paint;overscroll-behavior-x:contain}'),
        'Pricing matrix remains contained at narrow viewports and its intentional horizontal scroll is keyboard reachable');
    spw_ok(str_contains($browser,"p.evaluate('innerWidth')==320 and p.evaluate('innerHeight')==800")
        &&str_contains($browser,"name='Edition pricing and billing options',exact=True")
        &&str_contains($browser,"pricing_region.count()==1")
        &&str_contains($browser,"pricing_containment['activeName']=='price_1_year'")
        &&str_contains($browser,'activeRect')
        &&str_contains($browser,"const clippedLocally=node=>")
        &&str_contains($browser,"pricing_containment['documentScrollEnd']==0")
        &&str_contains($browser,"pricing_containment['regionScrollEnd']>0")
        &&str_contains($browser,"pricing_containment['offenders']==[]")
        &&str_contains($browser,"pricing_geometry['paneRight']<=pricing_geometry['gridRight']+1")
        &&str_contains($browser,"pricing_geometry['overflowX'] in ('auto','scroll')")
        &&str_contains($browser,"pricing_geometry['scroll']>pricing_geometry['client']")
        &&str_contains($browser,"pricing_geometry['scrollStart']==0 and pricing_geometry['scrollEnd']>0")
        &&str_contains($browser,"pricing_geometry['tabIndex']==0 and pricing_geometry['focused']")
        &&str_contains($browser,"p.set_viewport_size({'width':1440,'height':1000})"),
        'Installed Step 2 mobile acceptance proves grid containment without hiding the locally scrollable pricing fields');
    $stepRead=strpos($service,"\$step=gint(\$input,'wizard_step',1,4);");
    $requestClear=strpos($service,"if(\$draft['request_key']!=='')",$stepRead===false?0:$stepRead);
    $stepDemotion=strpos($service,"\$draft['completed_step']=min((int)\$draft['completed_step'],3);",$requestClear===false?0:$requestClear);
    $targetRead=strpos($service,"\$target=gint(\$input,'wizard_target',1,5,\$step);",$stepDemotion===false?0:$stepDemotion);
    $uploadFunction=strpos($service,'function software_onboarding_wizard_upload_file(');
    $uploadStep=strpos($service,'$draft=software_onboarding_wizard_step($input);',$uploadFunction===false?0:$uploadFunction);
    $uploadRead=strpos($service,'$full=software_onboarding_upload_file($field,0,$draft);',$uploadStep===false?0:$uploadStep);
    spw_ok($stepRead!==false&&$requestClear!==false&&$stepDemotion!==false&&$targetRead!==false
        &&$stepRead<$requestClear&&$requestClear<$stepDemotion&&$stepDemotion<$targetRead
        &&$uploadFunction!==false&&$uploadStep!==false&&$uploadRead!==false&&$uploadStep<$uploadRead,
        'Every Step 1-4 resubmission invalidates the prior upload binding before further validation or upload');
    spw_ok(str_contains($service,"staff_locked(fn()=>staff_transaction(")
        &&str_contains($service,'software_onboarding_finish_wizard($request,$inspection)')
        &&str_contains($service,"FOR UPDATE")
        &&str_contains($service,'software_onboarding_wizard_request_matches($request,$draft)'),
        'Final creation remains serialized, transactional and bound to the reviewed plan');
    spw_ok(str_contains($service,"software_asset_inspect(\$resolved)")
        &&str_contains($service,"software_asset_insert_in_transaction")
        &&str_contains($view,'No product was published and no customer was charged.')===false,
        'Package creation retains validated private asset composition without a false success string in the form');
    spw_ok(str_contains($service,"'visibility'=>'private'")&&str_contains($service,"'status'=>'draft'")
        &&str_contains($service,"'image_ref'=>\$wizard['image_ref']")&&str_contains($service,"'support_ends_at'=>"),
        'Normalized group projection carries explicit image and support metadata');
    spw_ok(str_contains($service,"'edition_key'=>software_product_model_edition_key(\$edition['key'])")&&str_contains($service,"'offers'=>[]")
        &&str_contains($service,"'trial_days'=>\$offer['trial_days']")&&str_contains($service,"'rules'=>\$edition['rules']")
        &&str_contains($service,"'catalog'=>\$catalog"),'Edition, rules and offer projection expose finite model-ready fields');
    foreach(['domain_mode','max_installations','max_activations','license_duration_days','update_months','support_months','staging_domains','development_domains','revision'] as $field)
        spw_ok(str_contains($service,"'".$field."'=>"),'Creation plan exposes normalized edition rule '.$field);
    spw_ok(str_contains($service,"'full'=>['enabled'=>true")&&str_contains($service,"'upgrade'=>['enabled'=>"),
        'Package projection keeps full and upgrade roles explicit');
    spw_ok(str_contains($service,"\$metadata['created']=\$created")
        &&str_contains($service,"'offer_count'=>count(\$products)")
        &&str_contains($service,"'authority'=>'normalized_product_model'")
        &&str_contains($service,"'runtime_grouping'=>true")
        &&str_contains($service,"'group_id'=>(int)\$model['id']")
        &&str_contains($service,'non-authoritative')===false,
        'Completed private request retains a finite creation receipt rather than a runtime grouping claim');
    foreach(['catalog_software_wizard_step','catalog_software_wizard_upload','catalog_software_wizard_create','catalog_software_wizard_discard','catalog_software_wizard_resume'] as $action)
        spw_ok(str_contains($controller,"\$action==='".$action."'"),'Controller routes '.$action.' through the existing CSRF boundary');
    spw_ok(str_contains($service,'software_product_draft_save(')&&str_contains($service,'software_product_draft_load(')
        &&str_contains($service,'software_product_draft_discard(')&&str_contains($view,'Resume another saved draft'),
        'Wizard drafts persist durably with optimistic save, resume and retained discard history');
    spw_ok(substr_count($view,'software_onboarding_wizard_binding_fields($draft)')>=7
        &&str_contains($view,"studio_hidden('wizard_draft_key'")
        &&str_contains($view,"studio_hidden('wizard_draft_revision'")
        &&str_contains($view,"studio_hidden('wizard_document_hash'")
        &&str_contains($view,"studio_hidden('wizard_form_token'"),
        'Every product-wizard mutation carries exact rendered draft identity and a one-use form token');
    spw_ok(str_contains($service,'function software_onboarding_wizard_bound_draft(array $input):array')
        &&str_contains($service,"\$GLOBALS['software_onboarding_wizard_bound_post']=false")
        &&str_contains($service,"\$GLOBALS['software_onboarding_wizard_bound_post']=true")
        &&str_contains($service,'unset($tokens[$token])')
        &&str_contains($service,"\$bound['issued_at']<time()-1800")
        &&str_contains($service,"if(!hash_equals(\$current['draft_key'],\$key)||\$current['revision']!==(int)\$revision")
        &&str_contains($service,'This software wizard form is stale.'),
        'Wizard service consumes bounded tokens and refuses changed session object identity before mutation');
    spw_ok(str_contains($view,'$recoverPosted=$wizardError&&software_onboarding_wizard_post_recovery_allowed();')
        &&!str_contains($view,"\$name=\$wizardError?software_onboarding_posted('software_name'")
        &&!str_contains($view,"\$version=\$wizardError?software_onboarding_posted('version'"),
        'Only an authenticated current-draft POST can recover values into a newly bound wizard form');
    spw_ok(substr_count($browser,"to_have_count(1)")>=3
        &&str_contains($browser,"duplicate_alerts=p.get_by_role('alert')")
        &&str_contains($browser,"stale_recovery.get_by_role('alert')")
        &&str_contains($browser,"stale_discard_recovery.get_by_role('alert')")
        &&str_contains($browser,'authoritative_after_stale=db(')
        &&str_contains($browser,"original_after_stale==saved_drafts")
        &&str_contains($browser,"authoritative_after_stale[0]['name']=='Browser alternate draft 1'")
        &&str_contains($browser,"stale_recovery.get_by_role('heading',name='Product information')")
        &&str_contains($browser,"authoritative_step.locator('[name=software_name]')")
        &&str_contains($browser,"expect(stale_save.get_by_role('alert')).to_have_count(0)")
        &&str_contains($browser,"int(authoritative_after_fresh_save[0]['revision'])==int(alternate['revision'])+1")
        &&str_contains($browser,"authoritative_step.locator('[name=wizard_draft_key]')")
        &&str_contains($browser,"expect(wizard.get_by_role('heading',name='Pricing and billing')).to_be_visible()")
        &&str_contains($browser,"wizard.get_by_role('link',name='Previous').click()")
        &&str_contains($browser,"expect(wizard.locator('[name=software_name]')).to_have_value('Installed Guided Product')"),
        'Installed browser acceptance requires one document alert and verifies authoritative resumed state at its current step');
    spw_ok(str_contains($controller,'$draft=software_onboarding_wizard_bound_draft($_POST);$requestKey=posted(')
        &&str_contains($controller,'software_onboarding_wizard_discard($_POST)')
        &&str_contains($controller,"software_onboarding_wizard_resume(posted('draft_key',64),\$_POST)"),
        'Create, discard and resume controllers enforce the same exact form binding as step and upload');
    spw_ok(substr_count($workflow,"'tests/software_product_wizard_contract.php'")>=1
        &&str_contains($workflow,'php8.3 tests/software_product_wizard_contract.php')
        &&str_contains($workflow,'php8.3 -n tests/software_product_wizard_contract.php')
        &&str_contains($workflow,"cancel-in-progress: \${{ github.ref != 'refs/heads/main' }}")
        &&substr_count($workflow,"      - 'site/admin/controllers/router.php'")===1
        &&substr_count($workflow,"      - 'site/admin/controllers/studio.php'")===1
        &&substr_count($workflow,"      - 'site/includes/layout/admin.php'")===1
        &&substr_count($workflow,"      - 'site/includes/layout/admin_components.php'")===1
        &&str_contains($workflow,'site/admin/controllers/router.php site/admin/controllers/studio.php site/admin/controllers/catalog.php site/admin/views/software_onboarding.php site/includes/layout/admin.php site/includes/layout/admin_components.php site/app/licenses/software_onboarding.php')
        &&str_contains($router,"require CWP_CODE_ROOT.'/includes/layout/admin.php';")
        &&str_contains($router,"require_once CWP_CODE_ROOT.'/admin/controllers/studio.php';")
        &&str_contains($router,"require_once CWP_CODE_ROOT.'/admin/controllers/catalog.php';")
        &&strpos($router,"require CWP_CODE_ROOT.'/includes/layout/admin.php';")
            <strpos($router,"require_once CWP_CODE_ROOT.'/admin/controllers/studio.php';")
        &&strpos($router,"require_once CWP_CODE_ROOT.'/admin/controllers/studio.php';")
            <strpos($router,"require_once CWP_CODE_ROOT.'/admin/controllers/catalog.php';")
        &&str_contains($studio,'function studio_hidden(string $name,mixed $value): void')
        &&str_contains($native,"require_once CWP_CODE_ROOT.'/includes/layout/admin.php';")
        &&str_contains($native,"require_once CWP_CODE_ROOT.'/admin/controllers/studio.php';")
        &&str_contains($native,"require_once CWP_CODE_ROOT.'/admin/views/software_onboarding.php';")
        &&strpos($native,"require_once CWP_CODE_ROOT.'/includes/layout/admin.php';")
            <strpos($native,"require_once CWP_CODE_ROOT.'/admin/controllers/studio.php';")
        &&strpos($native,"require_once CWP_CODE_ROOT.'/admin/controllers/studio.php';")
            <strpos($native,"require_once CWP_CODE_ROOT.'/admin/views/software_onboarding.php';"),
        'Hosted onboarding acceptance binds portable and native object-binding source without cancelling main evidence');
    spw_ok(str_contains($browser,"('Mobile',320,800)")
        &&str_contains($browser,"animations='disabled'")
        &&str_contains($browser,"not target.exists()")
        &&str_contains($browser,"hashlib.sha256(image).hexdigest()")
        &&str_contains($browser,"expected_visual_files=(5+6+1+2)*2")
        &&str_contains($browser,"Software-Product-Wizard-Step-3-Help")
        &&str_contains($browser,"Software-License-Wizard-Step-3-Help")
        &&substr_count($browser,'.admin-context-help')===4
        &&str_contains($browser,"not p.locator('.admin-sidebar').is_visible()")
        &&str_contains($browser,"p.locator('.sidebar-toggle').is_visible()")
        &&str_contains($browser,"mobile progress containment ")
        &&str_contains($browser,"boundaryOverflowX")
        &&str_contains($browser,"regionScrollEnd")
        &&str_contains($browser,'def guided_license_form(step):')
        &&str_contains($browser,'if step<6:')
        &&str_contains($browser,'button[name=wizard_move][value="next"]')
        &&str_contains($browser,'input[name=action][value="software_license_review"]')
        &&str_contains($browser,"has=p.get_by_role('button',name='Continue to exact policy review',exact=True)")
        &&substr_count($browser,'has=p.locator(\'input[name=action][value="software_license_customer_create"]\')')===2
        &&str_contains($browser,'has=stale.locator(\'input[name=action][value="software_license_customer_create"]\')')
        &&str_contains($browser,'has=p.locator(\'input[name=action][value="software_license_issue"]\')')
        &&!str_contains($browser,'has=license_wizard.locator(')
        &&!str_contains($browser,'has=stale_wizard.locator(')
        &&str_contains($browser,'license_form=guided_license_form(3)')
        &&str_contains($browser,"license_form.locator('[name=product_id]').select_option('SOFTWARE-HTTP-ACCEPT')")
        &&!str_contains($browser,"license_wizard.locator('[name=product_id]').select_option('SOFTWARE-HTTP-ACCEPT')")
        &&substr_count($browser,'capture_admin_wizard(')===15,
        'Installed acceptance captures every product and license wizard state with deterministic 320px progress containment evidence');
    spw_ok(str_contains($browser,"navigation_search=p.locator('[data-admin-nav-search]')")
        &&str_contains($browser,"catalog_group=navigation.locator('[data-nav-group=\"catalog\"]')")
        &&str_contains($browser,"Installed administration search narrows organized navigation to the matching page")
        &&str_contains($browser,"Installed administration mobile drawer Escape restores toggle focus"),
        'Installed acceptance exercises administration search disclosure restoration and mobile drawer focus');
    spw_ok(str_contains($browser,"visual_manifest=qa/'software-wizard-visual-evidence.json'")
        &&str_contains($browser,"len({item['file'] for item in wizard_visual_evidence})==expected_visual_files")
        &&str_contains($browser,"['git','rev-parse','HEAD^{tree}']")
        &&str_contains($browser,"'source_commit':source_commit")
        &&str_contains($browser,"'source_tree':source_tree")
        &&str_contains($focusedWorkflow,'qa/software-wizard-visual-evidence.json')
        &&str_contains($focusedWorkflow,'qa/Software-Product-Wizard-Step-*-Desktop.png')
        &&str_contains($focusedWorkflow,'qa/Software-License-Wizard-Confirmation-Mobile.png'),
        'Focused hosted evidence retains every named wizard capture and its exact hash manifest');
    $focusedVisualSources=[
        'site/admin/controllers/actions.php','site/admin/controllers/router.php','site/admin/controllers/studio.php',
        'site/admin/controllers/catalog.php','site/admin/views/software_onboarding.php','site/admin/views/studio/licenses.php',
        'site/app/staff/accounts.php','site/assets/css/site.css','site/assets/css/admin.css',
        'site/assets/css/admin-components.css','site/assets/css/growth.css','site/assets/css/mail-notices.css',
        'site/assets/js/site.js','site/assets/js/admin.js','site/assets/js/admin-components.js',
        'site/assets/js/activity.js','site/assets/js/mail-notices.js','site/includes/layout/admin.php',
        'site/includes/layout/admin_components.php','site/includes/urls.php','site/images/branding/logo.png',
        'site/config/defaults.php','tests/native.php','tools/build.py',
    ];
    $focusedPushStart=strpos($focusedWorkflow,"  push:\n");
    $focusedPullStart=strpos($focusedWorkflow,"  pull_request:\n");
    $focusedDispatchStart=strpos($focusedWorkflow,"  workflow_dispatch:\n");
    spw_ok($focusedPushStart!==false&&$focusedPullStart!==false&&$focusedDispatchStart!==false
        &&$focusedPushStart<$focusedPullStart&&$focusedPullStart<$focusedDispatchStart,
        'Focused visual workflow retains distinct push and pull-request filter blocks');
    $focusedPush=substr($focusedWorkflow,$focusedPushStart,$focusedPullStart-$focusedPushStart);
    $focusedPull=substr($focusedWorkflow,$focusedPullStart,$focusedDispatchStart-$focusedPullStart);
    spw_require_focused_visual_sources($focusedWorkflow,$focusedVisualSources);
    foreach($focusedVisualSources as $path){$needle="      - '".$path."'";
        spw_ok(substr_count($focusedPush,$needle)===1&&substr_count($focusedPull,$needle)===1
            &&substr_count($focusedWorkflow,$needle)===2,
            'Focused visual workflow triggers once per event for '.$path);
    }
    $mutationPath='site/images/branding/logo.png';$mutationNeedle="      - '".$mutationPath."'";
    $missing=str_replace($mutationNeedle,'',$focusedWorkflow);
    spw_deny(fn()=>spw_require_focused_visual_sources($missing,$focusedVisualSources),
        'Focused visual trigger contract refuses a missing source');
    $pullStart=strpos($focusedWorkflow,"  pull_request:\n");
    $oneSided=substr($focusedWorkflow,0,$pullStart)
        .str_replace($mutationNeedle,'',substr($focusedWorkflow,$pullStart));
    spw_deny(fn()=>spw_require_focused_visual_sources($oneSided,$focusedVisualSources),
        'Focused visual trigger contract refuses a one-sided source');
    $duplicate=str_replace($mutationNeedle,$mutationNeedle."\n".$mutationNeedle,$focusedWorkflow);
    spw_deny(fn()=>spw_require_focused_visual_sources($duplicate,$focusedVisualSources),
        'Focused visual trigger contract refuses duplicate sources');
    spw_ok(str_contains($service,"support_current()||array_key_exists('support',\$_GET)")
        &&str_contains($view,"support_current()||array_key_exists('support',\$_GET)")
        &&str_contains($actions,"str_starts_with(\$action,'catalog_software_')"),
        'Service, view and action dispatcher fail closed for resolved or explicit support context');
    spw_ok(!str_contains(strtolower($view.$service),'adult core')&&!str_contains($view.$service,'SOFTWARE-ADULT'),
        'Wizard contains no Adult Core name, SKU or price special case');
    spw_ok(!preg_match('/authorize_net|software_charge_run|software_subscription_enroll|twentyi_/i',$service),
        'Wizard service performs no gateway, subscription enrollment or provider operation');
    spw_ok(str_contains($view,'Trials remain explicit')&&str_contains($view,'Full and upgrade roles stay explicit')
        &&str_contains($view,"admin_component_input('software-wizard-step4','upgrade_package'"),
        'Normalized capabilities and separately validated package roles are explicit');
    spw_ok(str_contains($view,"\$version=\$recoverPosted?software_onboarding_posted('version'")
        &&str_contains($view,"admin_component_input('software-wizard-step4','package'")
        &&str_contains($components,"\$type !== 'file' && \$type !== 'password'"),
        'Invalid Step-4 version text is preserved while the package input remains blank');
    spw_ok(!str_contains($view,'After normalized persistence is integrated')
        &&str_contains($view,'Accepted creation saves draft catalog offerings and owner-private package records.')
        &&str_contains($view,'It does not publish, charge, enroll a subscription, issue a license, or message a customer.'),
        'Wizard describes current private normalized persistence without claiming publication or live operations');
    define('CWP_BOOT',true);define('CWP_CODE_ROOT',$root.'/site');require_once CWP_CODE_ROOT.'/app/licenses/software_onboarding.php';require_once CWP_CODE_ROOT.'/admin/views/software_onboarding.php';
    spw_ok(!software_onboarding_wizard_error('','catalog_software_wizard_step')
        &&!software_onboarding_wizard_error('Correct this field.',['catalog_software_wizard_step'])
        &&!software_onboarding_wizard_error('Correct this field.','catalog_software_upload')
        &&software_onboarding_wizard_error('Correct this field.','catalog_software_wizard_step')
        &&software_onboarding_wizard_error('Correct this field.','catalog_software_wizard_discard'),
        'Wizard error ownership accepts only a nonempty safe error and scalar guided action');
    $_SESSION=[];$seedIdentity=software_onboarding_wizard_binding_identity(software_onboarding_wizard_seed());
    spw_ok($seedIdentity['draft_key']===''&&$seedIdentity['revision']===0
        &&preg_match('/^[a-f0-9]{64}$/D',$seedIdentity['document_hash'])===1,
        'Initial unsaved wizard receives a finite stale-form binding without durable draft identity');
    $changedSeed=software_onboarding_wizard_seed();$changedSeed['name']='Changed unsaved product';
    $changedIdentity=software_onboarding_wizard_binding_identity($changedSeed);
    spw_ok(!hash_equals($seedIdentity['document_hash'],$changedIdentity['document_hash']),
        'Unsaved wizard binding covers the normalized finite draft contents');
    $invalidSavedSeed=software_onboarding_wizard_seed();$invalidSavedSeed['saved_at']='not-a-save-time';
    spw_deny(fn()=>software_onboarding_wizard_binding_identity($invalidSavedSeed),
        'A nonempty wizard save identity still requires strict durable-draft validation');
    spw_ok(str_contains($view,"admin_action('catalog_software_upload')"),
        'Catalog retains the legacy protected package-upload form after initial wizard binding');
    $draft=software_onboarding_wizard_seed();$draft['completed_step']=3;$draft['name']='Future Product';$draft['description']='Generic product description';
    $draft['editions']=[
        ['key'=>'edition-1','name'=>'Lite','description'=>'Entry edition','rules'=>software_onboarding_wizard_rule_defaults()],
        ['key'=>'edition-2','name'=>'Pro','description'=>'Professional edition','rules'=>software_onboarding_wizard_rule_defaults()],
    ];
    $draft['editions'][1]['rules']['max_installations']=5;$draft['editions'][1]['rules']['max_activations']=50;
    $draft['offers']=[];foreach($draft['editions'] as $edition)foreach(['once'=>4900,'month'=>900,'year'=>9000] as $term=>$amount)$draft['offers'][]=['edition_key'=>$edition['key'],'billing_term'=>$term,'amount_cents'=>$amount,'trial_days'=>0];
    $draft['release']=['version'=>'1.2.3','release_notes'=>'','installation_instructions'=>'','upgrade_enabled'=>false];$contract=software_onboarding_wizard_contract($draft);
    $expected=['SOFTWARE-FUTURE-PRODUCT-LITE','SOFTWARE-FUTURE-PRODUCT-LITE-MONTH','SOFTWARE-FUTURE-PRODUCT-LITE-YEAR','SOFTWARE-FUTURE-PRODUCT-PRO','SOFTWARE-FUTURE-PRODUCT-PRO-MONTH','SOFTWARE-FUTURE-PRODUCT-PRO-YEAR'];
    spw_ok(array_column($contract['offers'],'sku')===$expected&&count($contract['editions'])===2
        &&!array_filter($contract['offers'],fn(array $offer):bool=>$offer['billing_term']!==$offer['catalog']['term']),
        'Generic contract derives six exact edition and cadence rows with catalog-term parity');
    $expectedRules=['domain_mode'=>'required','max_installations'=>2,'max_activations'=>25,'license_duration_days'=>0,
        'update_months'=>0,'support_months'=>0,'staging_domains'=>0,'development_domains'=>0,'revision'=>0];
    spw_ok($contract['group']===['group_key'=>'future-product','name'=>'Future Product','description'=>'Generic product description','image_ref'=>null,'status'=>'draft','visibility'=>'private','support_ends_at'=>null]
        &&$contract['editions'][0]['rules']===$expectedRules
        &&$contract['editions'][1]['rules']===array_replace($expectedRules,['max_installations'=>5,'max_activations'=>50])
        &&$contract['packages']===['full'=>['enabled'=>true,'version'=>'1.2.3','role'=>'full','asset_required'=>true],
            'upgrade'=>['enabled'=>false,'version'=>'1.2.3','role'=>'upgrade','asset_required'=>false]],
        'Generic contract keeps private group, exact per-edition rules and package roles explicit');
    spw_ok(software_onboarding_wizard_persistence_blockers($contract)===[],
        'Normalized creation retains all reviewed edition rules without legacy blockers');
    $invalidRules=['domain_mode'=>'wildcard','max_installations'=>0,'max_activations'=>101,
        'license_duration_days'=>3651,'update_months'=>121,'support_months'=>121,
        'staging_domains'=>26,'development_domains'=>26,'revision'=>1];
    foreach($invalidRules as $field=>$invalid){$bad=$draft;$bad['editions'][0]['rules'][$field]=$invalid;
        spw_deny(fn()=>software_onboarding_wizard_contract($bad),'Contract refuses out-of-range edition rule '.$field);}
    $invalidRuleShapes=[];
    $missingRule=$draft;unset($missingRule['editions'][0]['rules']['support_months']);$invalidRuleShapes['missing dimension']=$missingRule;
    $extraRule=$draft;$extraRule['editions'][0]['rules']['future_dimension']=1;$invalidRuleShapes['extra dimension']=$extraRule;
    $noncanonicalRule=$draft;$noncanonicalRule['editions'][0]['rules']['maxInstallations']=$noncanonicalRule['editions'][0]['rules']['max_installations'];
    unset($noncanonicalRule['editions'][0]['rules']['max_installations']);$invalidRuleShapes['noncanonical dimension']=$noncanonicalRule;
    foreach($invalidRuleShapes as $label=>$bad)spw_deny(fn()=>software_onboarding_wizard_plan_hash($bad),
        'Plan hashing refuses '.$label.' before canonical normalization');

    $bound=$draft;$bound['request_key']=str_repeat('a',64);
    $request=['request_key'=>$bound['request_key'],'metadata'=>['wizard'=>$draft,'wizard_plan_hash'=>software_onboarding_wizard_plan_hash($draft)]];
    spw_ok(software_onboarding_wizard_request_matches($request,$bound),'Validated upload matches its exact pre-upload plan');
    $edits=[
        'name'=>static function(array $value):array{$value['name']='Changed Product';return $value;},
        'price'=>static function(array $value):array{$value['offers'][0]['amount_cents']++;return $value;},
        'policy'=>static function(array $value):array{$value['editions'][0]['rules']['max_activations']--;return $value;},
        'release version'=>static function(array $value):array{$value['release']['version']='1.2.4';return $value;},
        'release notes'=>static function(array $value):array{$value['release']['release_notes']='Changed notes';return $value;},
        'installation instructions'=>static function(array $value):array{$value['release']['installation_instructions']='Changed instructions';return $value;},
        'upgrade package role'=>static function(array $value):array{$value['release']['upgrade_enabled']=true;return $value;},
    ];
    foreach($edits as $label=>$edit)spw_ok(!software_onboarding_wizard_request_matches($request,$edit($bound)),
        'Upload then Previous edit to '.$label.' invalidates review and create');
    $tampered=$request;$tampered['metadata']['wizard']['offers'][0]['amount_cents']++;
    spw_ok(!software_onboarding_wizard_request_matches($tampered,$bound),'Stored upload-plan drift is also refused');
    $tamperedRelease=$request;$tamperedRelease['metadata']['wizard']['release']['release_notes']='Stored notes drift';
    spw_ok(!software_onboarding_wizard_request_matches($tamperedRelease,$bound),
        'Stored release and package-role drift is also refused');
    $cleared=$bound;$cleared['request_key']='';
    spw_ok(!software_onboarding_wizard_request_matches($request,$cleared),'Cleared request identity refuses stale Step-5 creation');
    $capabilities=$draft;$capabilities['image_ref']='media-icon';$capabilities['offers'][0]['trial_days']=14;
    $capabilities['editions'][0]['rules']['domain_mode']='optional';$capabilities['editions'][0]['rules']['license_duration_days']=365;
    $capabilities['editions'][0]['rules']['support_months']=12;$capabilities['editions'][0]['rules']['staging_domains']=2;
    $capabilities['editions'][0]['rules']['development_domains']=3;
    $capabilities['release']=['version'=>'1.2.3','release_notes'=>'Reviewed changes','installation_instructions'=>'Install privately','upgrade_enabled'=>true];
    $complete=software_onboarding_wizard_contract($capabilities);$blockers=software_onboarding_wizard_persistence_blockers($complete);
    spw_ok($complete['group']['image_ref']==='media-icon'&&$complete['offers'][0]['trial_days']===14
        &&$complete['editions'][0]['rules']['domain_mode']==='optional'&&$complete['editions'][0]['rules']['license_duration_days']===365
        &&$complete['editions'][0]['rules']['support_months']===12&&$complete['editions'][0]['rules']['staging_domains']===2
        &&$complete['editions'][0]['rules']['development_domains']===3&&$complete['packages']['upgrade']['enabled']
        &&$complete['release']['release_notes']==='Reviewed changes'&&$complete['release']['installation_instructions']==='Install privately'
        &&$blockers===[],'Complete advanced plan is preserved for normalized atomic creation');
    $missing=$draft;$missing['offers']=array_values(array_filter($missing['offers'],fn(array $offer):bool=>$offer['edition_key']!=='edition-2'));
    spw_deny(fn()=>software_onboarding_wizard_contract($missing),'Contract refuses an edition without an enabled offer');
    $duplicate=$draft;$duplicate['offers'][]=$duplicate['offers'][0];
    spw_deny(fn()=>software_onboarding_wizard_contract($duplicate),'Contract refuses duplicate edition and billing terms');
    spw_ok(software_onboarding_wizard_variant_sku('Adult Core','Lite','once')==='SOFTWARE-ADULT-CORE-LITE'
        &&software_onboarding_wizard_variant_sku('Adult Core','Lite','month')==='SOFTWARE-ADULT-CORE-LITE-MONTH'
        &&software_onboarding_wizard_variant_sku('Adult Core','Lite','year')==='SOFTWARE-ADULT-CORE-LITE-YEAR',
        'Generic naming rules produce required example SKUs without a product special case');
    echo 'Software product wizard contract: '.$checks.' checks passed'.PHP_EOL;
}catch(Throwable $error){fwrite(STDERR,'FAIL: '.$error->getMessage().PHP_EOL);exit(1);}

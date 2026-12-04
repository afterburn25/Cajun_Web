<?php
/** Portable source contract for the generic five-step software-product wizard. */
declare(strict_types=1);
$root=dirname(__DIR__);$checks=0;
function spw_ok(bool $pass,string $name):void{global $checks;if(!$pass)throw new RuntimeException($name);$checks++;echo 'PASS '.$name.PHP_EOL;}
function spw_deny(callable $work,string $name):void{try{$work();}catch(InvalidArgumentException|RuntimeException|LogicException){spw_ok(true,$name);return;}spw_ok(false,$name);}
function spw_source(string $path):string{global $root;$source=file_get_contents($root.'/'.$path);if(!is_string($source))throw new RuntimeException('Missing '.$path);return $source;}
try{
    $view=spw_source('site/admin/views/software_onboarding.php');
    $service=spw_source('site/app/licenses/software_onboarding.php');
    $controller=spw_source('site/admin/controllers/catalog.php');
    foreach(['Product information','Pricing and billing','Licensing rules','Packages and releases','Review and create'] as $heading)
        spw_ok(str_contains($view,$heading),'Wizard renders '.$heading);
    spw_ok(str_contains($view,'class="admin-steps"')&&str_contains($view,'--admin-step-count:5')
        &&str_contains($view,'aria-current="step"'),'Wizard uses the shared accessible five-step component');
    spw_ok(str_contains($view,"admin_help('Editions'")&&str_contains($view,"admin_help('Installation limit'")
        &&str_contains($view,"admin_help('Update entitlement'"),'Wizard uses keyboard and touch accessible shared help');
    spw_ok(str_contains($view,"['once'=>'One-time','month'=>'Monthly','year'=>'Annual']")
        &&str_contains($service,"in_array(\$term,['once','month','year'],true)"),'Generic pricing supports one-time, monthly and annual choices');
    spw_ok(str_contains($view,'Save as draft')&&str_contains($view,"software_onboarding_wizard_link(\$step-1,'Previous')")
        &&str_contains($service,"\$_SESSION['software_product_wizard']"),'Previous, next and session draft controls are explicit');
    spw_ok(str_contains($service,"staff_locked(fn()=>staff_transaction(")
        &&str_contains($service,'software_onboarding_finish_wizard($request,$inspection)')
        &&str_contains($service,"FOR UPDATE"),'Final creation remains serialized and transactional');
    spw_ok(str_contains($service,"software_asset_inspect(\$resolved)")
        &&str_contains($service,"software_asset_insert_in_transaction")
        &&str_contains($view,'No product was published and no customer was charged.')===false,
        'Package creation retains validated private asset composition without a false success string in the form');
    spw_ok(str_contains($service,"'visibility'=>'private'")&&str_contains($service,"'status'=>'draft'")
        &&str_contains($service,"'image_ref'=>null")&&str_contains($service,"'support_ends_at'=>null"),
        'Normalized group projection is explicit and does not invent unsupported metadata');
    spw_ok(str_contains($service,"'edition_key'=>\$edition['key']")&&str_contains($service,"'offers'=>[]")
        &&str_contains($service,"'trial_days'=>0")&&str_contains($service,"'catalog'=>\$catalog"),
        'Edition and offer projection exposes finite model-ready fields');
    spw_ok(str_contains($service,"'packages'=>['full'=>")&&str_contains($service,"'upgrade'=>null"),
        'Package projection binds the supported full role and leaves unsupported upgrade role empty');
    spw_ok(str_contains($service,"\$metadata['created']=\$created")
        &&str_contains($service,"'offer_count'=>count(\$products)")
        &&str_contains($service,"'authority'=>'audit_only'")
        &&str_contains($service,"'runtime_grouping'=>false")
        &&str_contains($service,'non-authoritative')===false,
        'Completed private request retains a finite creation receipt rather than a runtime grouping claim');
    foreach(['catalog_software_wizard_step','catalog_software_wizard_upload','catalog_software_wizard_create','catalog_software_wizard_discard'] as $action)
        spw_ok(str_contains($controller,"\$action==='".$action."'"),'Controller routes '.$action.' through the existing CSRF boundary');
    spw_ok(!str_contains(strtolower($view.$service),'adult core')&&!str_contains($view.$service,'SOFTWARE-ADULT'),
        'Wizard contains no Adult Core name, SKU or price special case');
    spw_ok(!preg_match('/authorize_net|software_charge_run|software_subscription_enroll|twentyi_/i',$service),
        'Wizard service performs no gateway, subscription enrollment or provider operation');
    spw_ok(str_contains($view,'Trial offers are not created by this build')
        &&str_contains($view,'Upgrade-package roles')&&str_contains($view,'are not fabricated here'),
        'Unsupported trial and upgrade metadata are disclosed instead of fabricated');
    define('CWP_BOOT',true);define('CWP_CODE_ROOT',$root.'/site');require_once CWP_CODE_ROOT.'/app/licenses/software_onboarding.php';
    $draft=software_onboarding_wizard_seed();$draft['completed_step']=3;$draft['name']='Future Product';$draft['description']='Generic product description';
    $draft['editions']=[['key'=>'edition-1','name'=>'Lite','description'=>'Entry edition'],['key'=>'edition-2','name'=>'Pro','description'=>'Professional edition']];
    $draft['offers']=[];foreach($draft['editions'] as $edition)foreach(['once'=>4900,'month'=>900,'year'=>9000] as $term=>$amount)$draft['offers'][]=['edition_key'=>$edition['key'],'billing_term'=>$term,'amount_cents'=>$amount];
    $draft['release']=['version'=>'1.2.3'];$contract=software_onboarding_wizard_contract($draft);
    $expected=['SOFTWARE-FUTURE-PRODUCT-LITE','SOFTWARE-FUTURE-PRODUCT-LITE-MONTH','SOFTWARE-FUTURE-PRODUCT-LITE-YEAR','SOFTWARE-FUTURE-PRODUCT-PRO','SOFTWARE-FUTURE-PRODUCT-PRO-MONTH','SOFTWARE-FUTURE-PRODUCT-PRO-YEAR'];
    spw_ok(array_column($contract['offers'],'sku')===$expected&&count($contract['editions'])===2
        &&!array_filter($contract['offers'],fn(array $offer):bool=>$offer['billing_term']!==$offer['catalog']['term']),
        'Generic contract derives six exact edition and cadence rows with catalog-term parity');
    spw_ok($contract['group']===['group_key'=>'future-product','name'=>'Future Product','description'=>'Generic product description','image_ref'=>null,'status'=>'draft','visibility'=>'private','support_ends_at'=>null]
        &&$contract['packages']===['full'=>['version'=>'1.2.3','role'=>'full'],'upgrade'=>null],
        'Generic contract keeps private draft and unsupported package fields explicit');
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

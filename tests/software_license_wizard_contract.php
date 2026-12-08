<?php
/** Pure and source-level contract for the guided administration license flow. */
declare(strict_types=1);
define('CWP_BOOT',true);
define('CWP_CODE_ROOT',dirname(__DIR__).'/site');
function esc(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
require CWP_CODE_ROOT.'/includes/errors.php';
require CWP_CODE_ROOT.'/includes/urls.php';
require CWP_CODE_ROOT.'/includes/layout/admin_components.php';
require CWP_CODE_ROOT.'/app/licenses/software_license_wizard.php';

$checks=0;
function lw_ok(bool $condition,string $name):void{
    global $checks;
    if(!$condition)throw new RuntimeException('FAIL '.$name);
    $checks++;echo 'PASS '.$name.PHP_EOL;
}
function lw_refuse(callable $work,string $name,string $message=''):void{
    try{$work();}catch(Throwable $error){
        if($message!==''&&!str_contains($error->getMessage(),$message))throw new RuntimeException('FAIL '.$name.' wrong message: '.$error->getMessage());
        lw_ok(true,$name);return;
    }
    throw new RuntimeException('FAIL '.$name.' accepted');
}
function lw_products():array{return [
    ['id'=>11,'sku'=>'SOFTWARE-FIXTURE-ONCE','title'=>'Fixture Suite','term'=>'once','status'=>'published'],
    ['id'=>12,'sku'=>'SOFTWARE-FIXTURE-MONTH','title'=>'Fixture Suite monthly','term'=>'month','status'=>'published'],
    ['id'=>13,'sku'=>'SOFTWARE-FIXTURE-YEAR','title'=>'Unrelated title','term'=>'year','status'=>'published'],
];}
function lw_rules(array $changes=[]):array{return array_replace([
    'domain_mode'=>'required','max_installations'=>2,'max_activations'=>5,'license_duration_days'=>0,
    'update_months'=>12,'support_months'=>12,'staging_domains'=>1,'development_domains'=>1,'revision'=>1,
],$changes);}

$fallback=software_license_wizard_catalog(lw_products());
lw_ok(count($fallback['groups'])===3,'Current-schema fallback keeps every independent product separate');
lw_ok(isset($fallback['groups']['product:11']['editions']['product:11']['offers']['SOFTWARE-FIXTURE-ONCE']),
    'Fallback exposes one exact product as one software, edition and offering');
lw_ok(!isset($fallback['groups']['product:11']['editions']['product:11']['offers']['SOFTWARE-FIXTURE-MONTH']),
    'Fallback never infers a relationship from similar names or SKU prefixes');

$relationships=[
    ['software_key'=>'suite','software_name'=>'Fixture Suite','edition_key'=>'lite','edition_name'=>'Lite','product_id'=>11,'billing_term'=>'once','rules'=>lw_rules()],
    ['software_key'=>'suite','software_name'=>'Fixture Suite','edition_key'=>'lite','edition_name'=>'Lite','product_id'=>12,'billing_term'=>'month','rules'=>lw_rules()],
    ['software_key'=>'suite','software_name'=>'Fixture Suite','edition_key'=>'pro','edition_name'=>'Pro','product_id'=>13,'billing_term'=>'year','rules'=>lw_rules()],
];
$catalog=software_license_wizard_catalog(lw_products(),$relationships);
lw_ok(count($catalog['groups'])===1&&count($catalog['groups']['suite']['editions'])===2,
    'Explicit normalized relationships group software and editions without parsing product text');
lw_ok(array_keys($catalog['groups']['suite']['editions']['lite']['offers'])===['SOFTWARE-FIXTURE-ONCE','SOFTWARE-FIXTURE-MONTH'],
    'Edition retains exact one-time and monthly offering identities');
lw_refuse(fn()=>software_license_wizard_catalog(lw_products(),array_replace($relationships,[
    ['software_key'=>'suite','software_name'=>'Fixture Suite','edition_key'=>'lite','edition_name'=>'Lite','product_id'=>11,'billing_term'=>'year'],
])), 'Relationship refuses a billing term different from catalog source','does not match');
lw_refuse(fn()=>software_license_wizard_catalog(lw_products(),[$relationships[0],$relationships[0],$relationships[2]]),
    'Relationship refuses duplicate product assignment','duplicated');
lw_refuse(fn()=>software_license_wizard_catalog(lw_products(),array_slice($relationships,0,2)),
    'Relationship refuses incomplete product coverage','cover every');
lw_refuse(fn()=>software_license_wizard_rules(null,true),'Bound normalized edition refuses missing rules','missing');
lw_refuse(fn()=>software_license_wizard_rules(lw_rules(['staging_domains'=>true]),true),
    'Bound normalized edition refuses non-integer allowance counts','invalid');
lw_refuse(fn()=>software_license_wizard_rules(lw_rules()+['future_dimension'=>1],true),
    'Bound normalized edition refuses unknown unenforced rule dimensions','invalid');
$finite=software_license_wizard_catalog(lw_products(),array_map(static function(array $relationship):array{
    $relationship['rules']=lw_rules(['license_duration_days'=>30]);return $relationship;
},$relationships));
lw_refuse(fn()=>software_license_wizard_rules_assert(
    software_license_wizard_selected_for_product($finite,'SOFTWARE-FIXTURE-ONCE')['product'],'standard','example.com',null),
    'Positive edition duration refuses a perpetual standard license','finite');
lw_refuse(fn()=>software_license_wizard_rules_assert(
    software_license_wizard_selected_for_product($finite,'SOFTWARE-FIXTURE-MONTH')['product'],'temporary','example.com','2026-03-15 00:00:00',
    new DateTimeImmutable('2026-01-01 00:00:00',new DateTimeZone('UTC'))),
    'Finite manual expiration cannot exceed normalized edition cap','30 days');
software_license_wizard_rules_assert(
    software_license_wizard_selected_for_product($finite,'SOFTWARE-FIXTURE-MONTH')['product'],'temporary','example.com','2026-01-30 00:00:00',
    new DateTimeImmutable('2026-01-01 00:00:00',new DateTimeZone('UTC')));
lw_ok(true,'Finite manual expiration within normalized edition cap is accepted for exact snapshot issuance');
$policyProducts=array_map(static function(array $product):array{
    $product['license_policy']=['revision'=>2,'max_installations'=>3,'update_months'=>12];return $product;
},lw_products());
$policyMismatch=software_license_wizard_catalog($policyProducts,$relationships);
lw_refuse(fn()=>software_license_wizard_rules_assert(
    software_license_wizard_selected_for_product($policyMismatch,'SOFTWARE-FIXTURE-ONCE')['product'],'standard','example.com',null),
    'Edition installation cap cannot drift from stored entitlement policy','differ');
$unsupported=software_license_wizard_catalog(lw_products(),array_map(static function(array $relationship):array{
    $relationship['rules']=lw_rules(['domain_mode'=>'optional']);return $relationship;
},$relationships));
lw_refuse(fn()=>software_license_wizard_rules_assert(
    software_license_wizard_selected_for_product($unsupported,'SOFTWARE-FIXTURE-ONCE')['product'],'standard','example.com',null),
    'Optional normalized domain mode fails closed until resolver integration','cannot safely represent');
software_license_wizard_rules_assert(
    software_license_wizard_selected_for_product($unsupported,'SOFTWARE-FIXTURE-ONCE')['product'],'master',null,null);
lw_ok(true,'Internal master explicitly bypasses customer domain and duration rules');
$supportedDimensions=software_license_wizard_selected_for_product($catalog,'SOFTWARE-FIXTURE-ONCE')['product'];
software_license_wizard_rules_assert($supportedDimensions,'standard','example.com',null);
lw_ok(true,'Activation, support, environment allowances and normalized revision are accepted for exact snapshot issuance');
$corrupt=software_license_wizard_default_state();$corrupt['software_key']=['not'=>'a string'];
lw_ok(software_license_wizard_normalize_state($catalog,$corrupt)['step']===1,
    'Corrupt session values reset safely instead of reaching array offsets');

$manualRelationships=array_map(static function(array $relationship):array{$relationship['rules']=null;return $relationship;},$relationships);
$manualCatalog=software_license_wizard_catalog(lw_products(),$manualRelationships);
$_SESSION=[];$state=software_license_wizard_state($manualCatalog);$token=$state['token'];
$state=software_license_wizard_transition($manualCatalog,['wizard_token'=>$token,'wizard_step'=>'1','wizard_move'=>'next','software_key'=>'suite']);
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$state;
$state=software_license_wizard_transition($manualCatalog,['wizard_token'=>$token,'wizard_step'=>'2','wizard_move'=>'next','edition_key'=>'lite']);
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$state;
$state=software_license_wizard_transition($manualCatalog,['wizard_token'=>$token,'wizard_step'=>'3','wizard_move'=>'next','product_id'=>'SOFTWARE-FIXTURE-ONCE','license_type'=>'standard']);
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$state;
$state=software_license_wizard_transition($manualCatalog,['wizard_token'=>$token,'wizard_step'=>'4','wizard_move'=>'next','customer_id'=>'7','licensee_name'=>'Fixture Customer']);
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$state;
$state=software_license_wizard_transition($manualCatalog,['wizard_token'=>$token,'wizard_step'=>'5','wizard_move'=>'next','domain'=>'www.example.com','expires_at'=>'']);
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$state;$review=software_license_wizard_review_values($manualCatalog,$state);
lw_ok($state['step']===6&&$review['product']['sku']==='SOFTWARE-FIXTURE-ONCE'&&$state['domain']==='www.example.com',
    'Six-step lifetime flow retains exact product, customer and domain for final review');
lw_ok($review['renewal']==='One-time; no automatic renewal','One-time summary does not imply subscription enrollment');

$many=[];for($index=1;$index<=101;$index++)$many[]=['id'=>$index,'sku'=>'SOFTWARE-BOUND-'.str_pad((string)$index,3,'0',STR_PAD_LEFT),
    'title'=>'Bound product '.$index,'term'=>'once','status'=>'published'];
$bounded=software_license_wizard_catalog($many);$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=software_license_wizard_default_state();
$boundedState=$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION];
$boundedState=software_license_wizard_transition($bounded,['wizard_token'=>$boundedState['token'],'wizard_step'=>'1','wizard_move'=>'next',
    'software_key'=>'','catalog_sku'=>'SOFTWARE-BOUND-101']);
lw_ok($boundedState['catalog_sku']==='SOFTWARE-BOUND-101'&&$boundedState['software_key']==='product:101'&&$boundedState['step']===2,
    'Exact SKU flow selects an eligible product beyond the bounded first 100');

$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=software_license_wizard_default_state();
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]['software_key']='suite';
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]['edition_key']='lite';
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]['step']=3;
$monthly=$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION];
lw_refuse(fn()=>software_license_wizard_transition($manualCatalog,['wizard_token'=>$monthly['token'],'wizard_step'=>'3','wizard_move'=>'next',
    'product_id'=>'SOFTWARE-FIXTURE-MONTH','license_type'=>'standard']),
    'Monthly manual flow refuses a perpetual license','paid-through');
$monthly=software_license_wizard_transition($manualCatalog,['wizard_token'=>$monthly['token'],'wizard_step'=>'3','wizard_move'=>'next',
    'product_id'=>'SOFTWARE-FIXTURE-MONTH','license_type'=>'temporary']);
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$monthly;
$monthly=software_license_wizard_transition($manualCatalog,['wizard_token'=>$monthly['token'],'wizard_step'=>'4','wizard_move'=>'next',
    'customer_id'=>'8','licensee_name'=>'']);
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$monthly;
$future=(new DateTimeImmutable('+7 days',new DateTimeZone('UTC')))->format('Y-m-d\TH:i');
$monthly=software_license_wizard_transition($manualCatalog,['wizard_token'=>$monthly['token'],'wizard_step'=>'5','wizard_move'=>'next',
    'domain'=>'monthly.example.com','expires_at'=>$future]);
lw_ok($monthly['step']===6&&$monthly['license_type']==='temporary',
    'Monthly manual flow accepts only a finite paid-through entitlement');
lw_refuse(function()use($manualCatalog,$monthly){$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$monthly;
    software_license_wizard_transition($manualCatalog,['wizard_token'=>str_repeat('0',64),'wizard_step'=>'6','wizard_move'=>'back']);},
    'Wizard refuses a stale or forged session token','another tab');

$customerBound=software_license_wizard_default_state();$customerBound['software_key']='suite';$customerBound['edition_key']='lite';
$customerBound['product_id']='SOFTWARE-FIXTURE-ONCE';$customerBound['license_type']='standard';$customerBound['step']=4;
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$customerBound;
$customerRead=software_license_wizard_bound_state($manualCatalog,['wizard_token'=>$customerBound['token'],'wizard_step'=>'4'],4);
lw_ok($customerRead===$customerBound&&$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]===$customerBound,
    'Inline customer creation binds exact Step 4 without mutating wizard state');
lw_refuse(fn()=>software_license_wizard_bound_state($manualCatalog,['wizard_token'=>$customerBound['token'],'wizard_step'=>'3'],4),
    'Inline customer creation refuses a stale wizard step','stale');
lw_refuse(fn()=>software_license_wizard_bound_state($manualCatalog,['wizard_token'=>str_repeat('0',64),'wizard_step'=>'4'],4),
    'Inline customer creation refuses a stale wizard token','another tab');

$master=software_license_wizard_default_state();$master['software_key']='suite';$master['edition_key']='pro';$master['product_id']='SOFTWARE-FIXTURE-YEAR';
$master['license_type']='master';$master['customer_id']=9;$master['licensee_name']='Internal QA';$master['step']=5;
$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$master;
$master=software_license_wizard_transition($manualCatalog,['wizard_token'=>$master['token'],'wizard_step'=>'5','wizard_move'=>'next',
    'master_purpose'=>'Controlled staging release validation']);
lw_ok($master['step']===6&&$master['domain']===''&&$master['expires_at']===''&&strlen($master['master_purpose'])>=10,
    'Internal staging master remains purpose-recorded and non-domain-bound');

$view=file_get_contents(CWP_CODE_ROOT.'/admin/views/studio/licenses.php');
$controller=file_get_contents(CWP_CODE_ROOT.'/admin/controllers/studio.php');
$helper=file_get_contents(CWP_CODE_ROOT.'/app/licenses/software_license_wizard.php');
$grants=file_get_contents(CWP_CODE_ROOT.'/app/licenses/software_grants.php');
$schema=file_get_contents(CWP_CODE_ROOT.'/database/schema/software_commerce_schema.php');
$customerActionStart=strpos($controller,"elseif(\$action==='software_license_customer_create')");
$customerActionEnd=strpos($controller,"}elseif(\$action==='software_license_wizard')",$customerActionStart===false?0:$customerActionStart+1);
$customerAction=$customerActionStart===false||$customerActionEnd===false?'':substr($controller,$customerActionStart,$customerActionEnd-$customerActionStart);
lw_ok(is_string($view)&&str_contains($view,'admin_component_wizard_steps($licenseWizardSteps,$wizardStep)')&&str_contains($view,'Step <?=$wizardStep?> of 6')
    &&str_contains($view,"admin_action('software_license_wizard')")&&str_contains($view,"admin_action('software_license_review')"),
    'Administration view provides six guided steps and preserves exact review action');
lw_ok(str_contains($view,'Create and select a customer')&&str_contains($view,'automatic renewal')&&str_contains($view,'data-copy-license-key'),
    'Wizard exposes customer creation boundary, renewal warning and copyable one-time confirmation');
$GLOBALS['cwp_config']=['site_url'=>'https://staging.example.test/cajun-web-pro'];
$manageCustomersHref=base_path().'/admin/index.php?'.http_build_query(['view'=>'studio-clients']);
ob_start();
admin_component_notice('info','No active customer is available','Create one in Step 4 below, or reactivate an existing customer in the protected client workflow.',[['href'=>$manageCustomersHref,'label'=>'Manage customers']]);
$noCustomerNotice=(string)ob_get_clean();
lw_ok($manageCustomersHref==='/cajun-web-pro/admin/index.php?view=studio-clients'
    &&str_contains($noCustomerNotice,'href="/cajun-web-pro/admin/index.php?view=studio-clients"')
    &&str_contains($noCustomerNotice,'>Manage customers</a>')
    &&str_contains($view,"\$manageCustomersHref=base_path().'/admin/index.php?'.http_build_query(['view'=>'studio-clients'])")
    &&str_contains($view,"[['href'=>\$manageCustomersHref,'label'=>'Manage customers']]")
    &&!str_contains($view,"[['href'=>admin_url('studio-clients'),'label'=>'Manage customers']]"),
    'No-customer notice renders a working protected root-relative action under a staging base path');
lw_ok(str_contains($view,"admin_component_select('license-wizard-step-3','product_id','Billing option'")
    &&str_contains($view,"admin_component_select('license-wizard-step-3','license_type','License type'")
    &&str_contains($view,"admin_component_input('license-wizard-step-5','expires_at','Expiration in UTC'")
    &&str_contains($view,"admin_component_input('license-wizard-step-5','master_purpose','Owner-reviewed purpose'")
    &&str_contains($view,"admin_component_context_panel('Installation and update limits'"),
    'Wizard uses shared accessible contextual help for cadence, license type, paid-through expiry, policy limits and internal-master safety');
lw_ok(substr_count($view,'data-admin-unsaved-warning')>=5
    &&str_contains($view,"studio_hidden('wizard_token',\$licenseWizard['token'])")
    &&str_contains($view,"admin_component_select('license-wizard-step-1','software_key'")
    &&str_contains($view,"admin_component_input('license-wizard-step-1','catalog_sku'")
    &&str_contains($view,"admin_component_select('license-wizard-step-2','edition_key'")
    &&str_contains($view,"admin_component_select('license-wizard-step-4','customer_id'")
    &&str_contains($view,"admin_component_input('license-wizard-step-4','licensee_name'")
    &&str_contains($view,"admin_component_input('license-wizard-step-5','domain'"),
    'Every editable wizard step retains its token-bound submitted fields and unsaved-change protection');
lw_ok(str_contains($view,"admin_action('software_license_customer_create')")
    &&str_contains($view,"studio_hidden('wizard_step','4')")
    &&str_contains($view,"admin_component_input('license-customer-create','new_customer_name'")
    &&str_contains($view,"admin_component_input('license-customer-create','new_customer_email'")
    &&str_contains($view,'This does not create a login, invitation, email, notification, payment, or license.')
    &&str_contains($view,"admin_url('studio-clients')"),
    'Step 4 offers a separately bound inline customer form while retaining protected account management');
lw_ok(str_contains($view,'Normalized catalog relationships group billing options under their software and edition.')
    &&str_contains($view,'Preserved products without a normalized relationship remain available as separate compatibility editions.')
    &&!str_contains($view,'until normalized group relationships are installed')
    &&str_contains($helper,'normalized software -> edition -> offer')
    &&str_contains($helper,'relationships. Preserved products without that relationship')
    &&!str_contains($helper,'normalized relationships are integration-owned.'),
    'Wizard describes normalized grouping and preserved compatibility products without obsolete installation claims');
lw_ok(str_contains($view,'<strong>Billing option</strong>')&&str_contains($view,'no automatic renewal was enrolled'),
    'One-time confirmation distinguishes the billing option without claiming subscription enrollment');
lw_ok(str_contains($controller,"elseif(\$action==='software_license_wizard')")
    &&str_contains($controller,"if(support_current())throw new AdminCorrectiveException('Leave client support")
    &&str_contains($controller,"staff_require('staff.manage');")
    &&str_contains($controller,"\$_SESSION['license_created_confirmation']"),
    'Wizard routing preserves support, owner authority and structured confirmation boundaries');
lw_ok($customerAction!==''
    &&str_contains($customerAction,'software_license_wizard_bound_state($catalog,$_POST,4)')
    &&str_contains($customerAction,"studio_client_save(0,'',\$name,\$email,true)")
    &&str_contains($customerAction,"\$next['token']=\$replacementToken")
    &&str_contains($customerAction,"\$next['customer_id']=\$customerId")
    &&str_contains($customerAction,'No login, invitation, email, notification, payment, or license was created.')
    &&!preg_match('/studio_new_invite|mail_|notification_/',$customerAction),
    'Inline customer action binds Step 4, forces an active audited client, rotates state and performs no messaging');
lw_ok(!str_contains(strtoupper($helper.$view.$controller),'SOFTWARE-ADULT-CORE')
    &&!str_contains(strtoupper($helper),'ADULT CORE'),
    'License wizard has no Adult Core or exact-SKU issuer special case');
lw_ok(str_contains($helper,'software_key')&&str_contains($helper,'edition_key')&&str_contains($helper,'product_id')
    &&str_contains($helper,'billing_term')&&str_contains($helper,'Preserved products without that relationship')
    &&!str_contains($helper,'explode(\'-\''),
    'Adapter names the normalized group, edition, offer and term contract without SKU parsing');
lw_ok(str_contains($helper,"function_exists('software_product_model_for_product')")
    &&str_contains($helper,'$model[\'group\']')&&str_contains($helper,'$model[\'edition\']')&&str_contains($helper,'$model[\'offer\']')
    &&str_contains($helper,'$group[\'group_key\']')&&str_contains($helper,'$edition[\'edition_key\']')
    &&str_contains($helper,'$offer[\'product_id\']')&&str_contains($helper,'$offer[\'billing_term\']'),
    'Current adapter feature-detects and translates the exact normalized product-model API');
lw_ok(str_contains($helper,'function software_license_wizard_current_catalog(string $exactSku=')
    &&str_contains($helper,"WHERE sku=? AND status<>'retired'")
    &&str_contains($view,'Or enter an exact software SKU'),
    'Bounded exact-SKU lookup reaches later products while retaining retired filtering');
lw_ok(str_contains($helper,"software_license_wizard_rules(\$edition['rules']??null,true)")
    &&str_contains($helper,"['required','optional','none']")
    &&str_contains($helper,"'license_duration_days'=>[0,3650]"),
    'Bound normalized edition requires the exact typed rules contract');
lw_ok(str_contains($helper,'complete normalized rule document is snapshotted')
    &&str_contains($view,'exact edition rule revision')
    &&is_string($grants)&&str_contains($grants,'edition_rules')&&str_contains($grants,'max_activations')
    &&is_string($schema)&&str_contains($schema,'edition_rules LONGTEXT NULL'),
    'Supported normalized dimensions are described truthfully and retained in entitlement storage');
lw_ok(!preg_match('/charge|gateway|subscription_create|send.*mail/i',$helper),
    'Wizard helper contains no charge, gateway, subscription-creation or customer-message operation');

echo json_encode(['passed'=>true,'count'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;

<?php
/** Fast source contract for the owner-only software administration dispatcher. */
declare(strict_types=1);

$root=dirname(__DIR__);
function routing_source(string $path):string{
    global $root;
    $source=file_get_contents($root.'/'.$path);
    if($source===false)throw new RuntimeException('FAIL cannot read '.$path);
    return $source;
}
function routing_ok(bool $condition,string $name):void{
    if(!$condition)throw new RuntimeException('FAIL '.$name);
    echo 'PASS '.$name.PHP_EOL;
}

$actions=routing_source('site/admin/controllers/actions.php');
$permissions=routing_source('site/app/staff/accounts.php');
$studio=routing_source('site/admin/controllers/studio.php');
$grants=routing_source('site/app/licenses/software_grants.php');
$products=routing_source('site/app/licenses/software_products.php');
$assets=routing_source('site/app/licenses/software_assets.php');
$catalog=routing_source('site/app/billing/catalog.php');
$orders=routing_source('site/app/billing/software_orders.php');
$catalogController=routing_source('site/admin/controllers/catalog.php');
$licenseView=routing_source('site/admin/views/studio/licenses.php');

routing_ok(
    str_contains($actions,"str_starts_with(\$action,'studio_')||str_starts_with(\$action,'software_')")
        &&str_contains($actions,'studio_admin_action($action,$user)'),
    'Software administration posts reach the studio controller'
);
routing_ok(
    str_contains($permissions,"if(str_starts_with(\$action,'software_'))return 'staff.manage';"),
    'Every software administration action requires owner-only staff management authority'
);

$customerCreateStart=strpos($studio,"elseif(\$action==='software_license_customer_create')");
$customerCreateEnd=strpos($studio,"}elseif(\$action==='software_license_wizard')",$customerCreateStart===false?0:$customerCreateStart+1);
$customerCreate=$customerCreateStart===false||$customerCreateEnd===false?'':substr($studio,$customerCreateStart,$customerCreateEnd-$customerCreateStart);
routing_ok($customerCreate!==''
    &&str_contains($customerCreate,"support_current()||array_key_exists('support',\$_GET)")
    &&str_contains($customerCreate,"staff_require('staff.manage');")
    &&str_contains($customerCreate,'software_license_wizard_bound_state($catalog,$_POST,4)')
    &&str_contains($customerCreate,"studio_client_save(0,'',\$name,\$email,true)")
    &&str_contains($customerCreate,"\$next['customer_id']=\$customerId")
    &&str_contains($customerCreate,"\$next['token']=\$replacementToken")
    &&str_contains($customerCreate,'$_SESSION[SOFTWARE_LICENSE_WIZARD_SESSION]=$next')
    &&str_contains($customerCreate,"['license_wizard'=>'4']")
    &&strpos($customerCreate,'software_license_wizard_bound_state(')<strpos($customerCreate,'studio_client_save(')
    &&strpos($customerCreate,'random_bytes(32)')<strpos($customerCreate,'studio_client_save(')
    &&!preg_match('/studio_new_invite|mail_|notification_/',$customerCreate),
    'Inline license customer creation is exact-Step-4 bound, forced active, replay-rotated and message-free'
);

foreach(['software_license_lifecycle','studio_license_deactivate','studio_license_reactivate'] as $action){
    $start=strpos($studio,"elseif(\$action==='".$action."')");
    routing_ok($start!==false,$action.' branch exists');
    $next=strpos($studio,"}elseif(\$action===",$start+1);
    $branch=substr($studio,$start,$next===false?null:$next-$start);
    $requirePos=strpos($branch,"require_once CWP_CODE_ROOT.'/database/migrations/software_commerce_migrate.php';");
    $readyPos=strpos($branch,'software_commerce_ready()');
    routing_ok(
        $requirePos!==false&&$readyPos!==false&&$requirePos<$readyPos,
        $action.' loads the commerce readiness boundary before calling it'
    );
}

$reviewStart=strpos($studio,"elseif(\$action==='software_license_review')");
$clearStart=strpos($studio,"}elseif(\$action==='software_license_review_clear'",$reviewStart+1);
$issueStart=strpos($studio,"}elseif(\$action==='software_license_issue'",$clearStart+1);
$lifecycleStart=strpos($studio,"}elseif(\$action==='software_license_lifecycle'",$issueStart+1);
routing_ok($reviewStart!==false&&$clearStart!==false&&$issueStart!==false&&$lifecycleStart!==false,
    'Guided review, clear and issue branches are distinct owner actions');
$reviewBranch=substr($studio,$reviewStart,$clearStart-$reviewStart);
$issueBranch=substr($studio,$issueStart,$lifecycleStart-$issueStart);
routing_ok(str_contains($reviewBranch,'software_grant_manual_review(')
    &&str_contains($reviewBranch,"\$_SESSION['software_license_review']")
    &&str_contains($reviewBranch,'software_grant_manual_review_hash($review)'),
    'Customer license review is non-mutating and stores an exact current snapshot');
routing_ok(str_contains($issueBranch,"posted('confirm',1)!=='1'")
    &&str_contains($issueBranch,"hash_equals(\$draft['token'],posted('review_token',64))")
    &&str_contains($issueBranch,'software_grant_manual_review(')
    &&str_contains($issueBranch,"\$current['release']===null")
    &&str_contains($issueBranch,'software_grant_manual_review_hash($current)')
    &&str_contains($issueBranch,'staff_locked(function()')
    &&str_contains($issueBranch,"staff_require('staff.manage');")
    &&str_contains($issueBranch,'db()->beginTransaction()')
    &&str_contains($issueBranch,'software_grant_create(')
    &&strpos($issueBranch,'staff_locked(function()')<strpos($issueBranch,'db()->beginTransaction()')
    &&strpos($issueBranch,'db()->beginTransaction()')<strpos($issueBranch,'software_grant_manual_review(')
    &&strpos($issueBranch,'software_grant_manual_review(')<strpos($issueBranch,'software_grant_create(')
    &&strpos($issueBranch,'software_grant_create(')<strpos($issueBranch,'db()->commit()'),
    'Issuance requires confirmation, exact session token and a fresh review inside the mutation transaction');
$legacyCreateStart=strpos($studio,"}elseif(\$action==='studio_license_create')");
$legacyCreateEnd=strpos($studio,"}elseif(\$action===",$legacyCreateStart+1);
$legacyCreateBranch=substr($studio,$legacyCreateStart,$legacyCreateEnd-$legacyCreateStart);
routing_ok($legacyCreateStart!==false
    &&str_contains($legacyCreateBranch,'if($advanced){')
    &&str_contains($legacyCreateBranch,'Use the guided software license review')
    &&!str_contains($legacyCreateBranch,'software_grant_create('),
    'Legacy license route cannot bypass the guided reviewed software issuance authority');
routing_ok(
    str_contains($products,'return staff_locked(fn()=>staff_transaction(fn()=>software_product_policy_save_in_transaction(')
    &&str_contains($assets,'return staff_locked(fn()=>staff_transaction(function()use($assetId,$customerVisible,$password):bool{'),
    'Policy and release-visibility mutations use the same staff mutex as final issuance review'
);
routing_ok(str_contains($grants,'function software_grant_manual_review(')
    &&str_contains($grants,'[SoftwareLicensePolicy::STANDARD,SoftwareLicensePolicy::TRIAL,SoftwareLicensePolicy::TEMPORARY]')
    &&str_contains($grants,"WHERE id=? AND active=1")
    &&str_contains($grants,'software_product_policy_current_snapshot(software_product_policy(')
    &&str_contains($grants,'software_dependencies_satisfied(')
    &&str_contains($grants,'This customer is missing required software: ')
    &&str_contains($grants,'software_customer_has_valid_product(')
    &&str_contains($grants,"is_published=1 AND released_at IS NOT NULL")
    &&str_contains($grants,'function software_grant_manual_review_hash('),
    'Review reuses current customer, product, policy, dependency and approved-release state while excluding master keys');
routing_ok(str_contains($products,'function software_product_policy_current_snapshot(')
    &&str_contains($products,"if(\$snapshot['revision']<1)")
    &&str_contains($products,'before accepting orders or issuing licenses'),
    'Current checkout and issuance require an explicitly saved owner-reviewed software policy');
routing_ok(str_contains($catalog,'function catalog_is_software_product(')
    &&str_contains($catalog,"staff_require('staff.manage');staff_owner('');")
    &&str_contains($catalog,'if($oldSoftware||$newSoftware)')
    &&str_contains($catalog,"New software products must start as private drafts")
    &&str_contains($catalog,'software_product_policy_save_in_transaction(')
    &&str_contains($catalog,"(string)\$old['term']!==\$data['term']"),
    'Advanced software creation and conversion use the canonical identity, locked owner recheck, draft gate, atomic default policy and immutable cadence');
$catalogSaveStart=strpos($catalog,'function catalog_save(');
$catalogSaveEnd=strpos($catalog,'function catalog_save_in_transaction(',$catalogSaveStart+1);
$catalogSave=substr($catalog,$catalogSaveStart,$catalogSaveEnd-$catalogSaveStart);
routing_ok(strpos($catalogSave,'$softwarePolicyReady=software_commerce_ready();')
        <strpos($catalogSave,'if($id===0&&!$softwarePolicyReady)')
    &&strpos($catalogSave,'if($id===0&&!$softwarePolicyReady)')
        <strpos($catalogSave,"if(\$id===0&&\$softwarePolicyReady&&\$candidate['status']!=='draft')")
    &&str_contains($catalogSave,'catalog_save_in_transaction($id,$expected,$input,$lockedSoftwarePolicyReady)')
    &&str_contains($catalogSave,'if(!$software||!$lockedSoftwarePolicyReady)return $productId;')
    &&!str_contains($catalogSave,'use($id,$expected,$input,$software,$softwarePolicyReady)')
    &&str_contains($catalog,'?bool &$softwarePolicyReady=null')
    &&str_contains($catalog,"\$softwarePolicyReady=function_exists('software_commerce_ready')&&software_commerce_ready();")
    &&str_contains($catalog,'Enable software commerce before creating or converting a software product.'),
    'Legacy pre-commerce software remains editable while new software uses the locked policy readiness decision and prepared commerce requires a private draft');
routing_ok(str_contains($catalog,"LIMIT 200")
    &&str_contains($catalog,"if(!catalog_table_exists('software_product_policies'))")
    &&str_contains($catalog,"!catalog_is_software_product(\$product)")
    &&str_contains($catalog,'software_product_policy_public_ready($productIds)')
    &&str_contains($products,'function software_product_policy_public_ready(')
    &&str_contains($products,'count($productIds)>200'),
    'Public software offers fail closed before policy storage and validate only bounded catalog candidates');
routing_ok(str_contains($products,'function software_product_policy_admin_state(')
    &&str_contains($products,'function software_product_policy_dependency_ids(')
    &&str_contains($products,'!is_int($id)||$id<1')
    &&str_contains($products,'!is_string($module)')
    &&str_contains($products,'function software_product_policy_graph_assert_acyclic(')
    &&str_contains($products,'count($rows)>=500')
    &&str_contains($products,'ORDER BY product_id LIMIT 1001')
    &&str_contains($licenseView,"software_product_policy_admin_state((int)\$policyProduct['id'])")
    &&str_contains($licenseView,'This stored policy is malformed.')
    &&str_contains($licenseView,"software_product_policy_current_snapshot(software_product_policy((int)\$product['id']))"),
    'Malformed policies fail closed per product while their owner repair forms remain independently available');
routing_ok(str_contains($catalogController,"unset(\$familyChoices['software'])")
    &&str_contains($products,'function software_product_admin_search(')
    &&str_contains($products,"LIMIT 100")
    &&str_contains($licenseView,'software_product_admin_search($softwareProductSearch,true)')
    &&str_contains($licenseView,'software_product_admin_search($softwareProductSearch,false)')
    &&str_contains($licenseView,'Every current and future software product can use a one-time, monthly, or annual catalog term')
    &&str_contains($licenseView,"name=\"software_product_search\"")
    &&str_contains($licenseView,'Search makes every current or future software product reachable')
    &&str_contains($products,"status<>'retired'")
    &&str_contains($licenseView,'data-billing-term=')
    &&str_contains($licenseView,'automatic renewal is not enrolled by this action'),
    'Administration exposes bounded searchable generic cadence, excludes retired issuance choices and hides software creation from non-owners');
routing_ok(str_contains($grants,"in_array(\$billingTerm,['month','year'],true)")
    &&str_contains($grants,'Monthly and annual owner-issued licenses must be temporary')
    &&str_contains($grants,'function software_paid_order_binding(')
    &&str_contains($grants,"(\$snapshot['term']??null)!==\$term")
    &&str_contains($grants,"(string)\$product['term']!==\$term")
    &&str_contains($grants,'software_paid_order_binding($clientId,$sku,$invoice,$unit,$recurring,$domain)')
    &&str_contains($grants,"(string)\$order['domain']!==\$domain")
    &&str_contains($grants,'$invoice===null')
    &&str_contains($grants,'software_product_policy_current_snapshot($purchasePolicy)')
    &&str_contains($grants,"array_key_exists('software_policy',\$snapshot)")
    &&str_contains($orders,"array_key_exists('software_policy',\$quote)")
    &&str_contains($orders,'if(!is_array($policy))')
    &&str_contains($grants,'function software_paid_order_policy(')
    &&str_contains($grants,'differs from the immutable order snapshot')
    &&str_contains($grants,"'billing_term'=>\$billingTerm"),
    'Manual issuance binds generic cadence, rejects unbound legacy snapshots, and paid create/upgrade binds exact order, snapshot and current product cadence');

echo "Software admin routing contract: PASS".PHP_EOL;

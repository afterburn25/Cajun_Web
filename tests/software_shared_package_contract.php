<?php
/** Portable security contract for normalized shared full/upgrade packages. */
declare(strict_types=1);
$root=dirname(__DIR__);$checks=0;
function ssp_source(string $path):string{global $root;$value=file_get_contents($root.'/'.$path);if(!is_string($value))throw new RuntimeException('Missing '.$path);return $value;}
function ssp_ok(bool $pass,string $name):void{global $checks;if(!$pass)throw new RuntimeException($name);$checks++;echo 'PASS '.$name.PHP_EOL;}
try{
    $access=ssp_source('site/app/licenses/software_asset_access.php');
    $assets=ssp_source('site/app/licenses/software_assets.php');
    $wizard=ssp_source('site/app/licenses/software_onboarding.php');
    $model=ssp_source('site/app/licenses/software_product_model.php');
    $portal=ssp_source('site/portal/views/software.php');
    $download=ssp_source('site/api/software-download.php');
    $sqlAccess=str_replace("\\'","'",$access);

    ssp_ok(str_contains($access,"hash_equals(\$licenseSku,\$assetSku)")
        &&str_contains($access,'software_product_model_ready()'),
        'Legacy exact-SKU packages remain supported before normalized resolution');
    foreach(["r.status='published'","p.package_kind='full'","p.package_kind='upgrade'","r.version=? LIMIT 2"] as $guard){
        ssp_ok(str_contains($sqlAccess,$guard),'Normalized resolver retains '.$guard);
    }
    foreach(["o.enabled=1","e.status='active'","g.status='active'","g.visibility='public'"] as $sellability){
        ssp_ok(!str_contains($sqlAccess,$sellability),'Issued entitlement resolution does not depend on current '.$sellability);
    }
    ssp_ok(str_contains($access,'if(count($rows)!==1')
        &&str_contains($access,"in_array(\$rows[0]['package_kind'],['full','upgrade'],true)"),
        'Ambiguous or unknown normalized package relationships fail closed');
    ssp_ok(str_contains($access,"(string)\$order['sku']!==\$licenseSku")
        &&!str_contains($access,"(string)\$order['sku']!==\$sku"),
        'Paid order authority remains bound to the licensed offer rather than internal storage identity');
    ssp_ok(str_contains($access,'software_grant_verdict($license,$domain')
        &&str_contains($access,"\$license['updates_until']!==null"),
        'Domain verdict and update cutoff remain mandatory');
    ssp_ok(str_contains($access,'array_slice($legacy,0,125)')&&str_contains($access,'array_slice($normalized,0,125)'),
        'Bounded portal discovery reserves capacity for retained and normalized products');
    ssp_ok(substr_count($access,'(e.invoice_id IS NULL),l.id LIMIT 250')===2,
        'Portal discovery prefers paid purchase-unit evidence before owner-issued access for the same package');
    ssp_ok(str_contains($portal,'software_asset_candidates_for_client($clientId)')
        &&str_contains($portal,'software_asset_entitlement_authorized($clientId'),
        'Portal discovery reuses centralized candidates and endpoint-grade authorization');

    ssp_ok(str_contains($assets,"SOFTWARE-PACKAGE-[A-F0-9]{24}")
        &&str_contains($assets,'$customerVisible||!$packageIdentity||$product||!software_product_model_ready()'),
        'Internal package identities are finite, private, unregistered and model-gated');
    ssp_ok(str_contains($assets,"SELECT group_id FROM '.table('software_product_packages').' WHERE asset_id=?")
        &&str_contains($assets,'Publish or retire a normalized software release as one reviewed unit.'),
        'Direct asset visibility cannot split a normalized release');
    ssp_ok(str_contains($model,'function software_product_model_release_visibility(')
        &&str_contains($model,"SET is_published=1,released_at=COALESCE(released_at,?)")
        &&str_contains($model,"SET is_published=0 WHERE id=?")
        &&str_contains($model,"\$groupStatus=\$retired?'retired':((\$customerVisible||\$otherPublished)?'active':'draft')")
        &&str_contains($model,"\$groupVisibility=\$retired?'private':((\$customerVisible||\$otherPublished)?'public':'private')"),
        'Normalized release publication changes group, release and every package role atomically');
    ssp_ok(str_contains($model,"SOFTWARE-PACKAGE-([A-F0-9]{24})-(FULL|UPGRADE)")
        &&str_contains($model,'Software package is already bound to another product group.'),
        'Authoritative model boundary enforces package roles and one-group ownership');

    ssp_ok(substr_count($wizard,'software_asset_insert_in_transaction(')===3,
        'Wizard retains exactly the legacy call plus one shared full and one optional upgrade insertion');
    ssp_ok(str_contains($wizard,"'SOFTWARE-PACKAGE-'.\$identity.'-FULL'")
        &&str_contains($wizard,"'SOFTWARE-PACKAGE-'.\$identity.'-UPGRADE'"),
        'Full and upgrade bytes use separate deterministic private storage identities');
    foreach(['package_role','counterpart_request_key','draft_key','draft_revision','draft_document_hash'] as $field){
        ssp_ok(str_contains($wizard,"\$metadata['".$field."']"),'Upload evidence retains exact '.$field);
    }
    ssp_ok(str_contains($wizard,'software_product_model_create_in_transaction($contract,$productIdsBySku,$evidence')
        &&str_contains($model,'software_onboarding_wizard_contract($reviewedDraft)!==$contract'),
        'Locked graph creation proves the supplied contract is the durable draft projection');
    ssp_ok(str_contains($wizard,"SET state='complete',product_id=?,asset_id=?")
        &&str_contains($wizard,"'authority'=>'normalized_product_model'")
        &&str_contains($wizard,"'runtime_grouping'=>true"),
        'Both upload completion and finite normalized creation receipt are retained atomically');

    ssp_ok(str_contains($download,"\$entitlement['product_id']??\$asset['sku']")
        &&str_contains($download,"\$entitlement['_software_package_kind']??'full'")
        &&str_contains($download,"' package '.\$packageKind.' group '"),
        'Download name and audit use customer offer identity plus normalized package context');
    ssp_ok(!preg_match('/authorize_net|software_charge_run|software_subscription_enroll|twentyi_/i',$wizard.$access),
        'Shared-package composition performs no live gateway or provider operation');
    echo 'Software shared package contract: '.$checks.' checks passed'.PHP_EOL;
}catch(Throwable $error){fwrite(STDERR,'FAIL: '.$error->getMessage().PHP_EOL);exit(1);}

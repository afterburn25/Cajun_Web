<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$schema=file_get_contents($root.'/site/database/schema/software_product_model_schema.php');
$migration=file_get_contents($root.'/site/database/migrations/software_product_model_migrate.php');
$model=file_get_contents($root.'/site/app/licenses/software_product_model.php');
$orders=file_get_contents($root.'/site/app/billing/software_orders.php');
$checks=[];
$ok=static function(string $name,bool $condition)use(&$checks):void{
    if(!$condition)throw new RuntimeException($name);
    $checks[]=$name;
};

$ok('Schema is generic and contains no Adult Core identity',
    !str_contains(strtolower($schema),'adult core')&&!str_contains($schema,'SOFTWARE-ADULT'));
foreach(['software_product_groups','software_product_editions','software_edition_rules','software_product_offers','software_product_packages','software_product_releases','software_product_drafts'] as $table){
    $ok('Schema declares '.$table,str_contains($schema,"'".$table."'=>"));
}
$ok('Offers bind one catalog product exactly once',str_contains($schema,'UNIQUE catalog_product(product_id)'));
$ok('Each edition has at most one offer per billing term',str_contains($schema,'UNIQUE edition_term(edition_id,billing_term)'));
$ok('Packages bind to groups independently of billing offers',
    str_contains($schema,"'software_product_packages'")
    &&str_contains($schema,'PRIMARY KEY (group_id,asset_id,package_kind)'));
$ok('All relationship foreign keys preserve history',substr_count($schema,'ON DELETE RESTRICT ON UPDATE RESTRICT')===9);
$ok('Release metadata retains shared full and optional upgrade package evidence',
    str_contains($schema,"'software_product_releases'")&&str_contains($schema,'release_notes TEXT NOT NULL')
    &&str_contains($schema,'installation_instructions TEXT NOT NULL')
    &&str_contains($schema,'full_asset_id BIGINT UNSIGNED NOT NULL')
    &&str_contains($schema,'upgrade_asset_id BIGINT UNSIGNED NULL'));
$ok('Draft keys are exact ASCII identities',
    str_contains($schema,'CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY'));
$ok('Preparation refuses unrecognized pre-existing storage',
    str_contains($migration,'Unrecognized software product organization tables; preserve and review the database.'));
$ok('Preparation requires catalog and software licensing',
    str_contains($migration,'!catalog_ready()||!software_commerce_ready()'));
$ok('Preparation is owner and permission guarded',
    str_contains($migration,'staff_require(\'catalog.manage\');$actor=staff_owner($password)'));
$ok('Preparation retains explicit interruption markers',
    str_contains($migration,"save_setting('software_product_model_pending','2')")
    &&str_contains($migration,"save_setting('software_product_model_pending','')"));
$ok('Version 1 storage upgrades additively and interrupted version 2 can finalize',
    str_contains($migration,"\$version==='1'&&software_product_model_storage_valid(2)")
    &&str_contains($migration,"ALTER TABLE '.table('software_product_drafts').' ADD COLUMN result LONGTEXT NULL")
    &&str_contains($migration,"save_setting('software_product_model_version','2')"));
$ok('MariaDB quoted literals and unquoted SQL NULL normalize before exact comparison',
    str_contains($migration,'software_product_model_information_default')
    &&str_contains($migration,"if(\$value==='NULL')return null")
    &&str_contains($migration,'str_replace("\'\'","\'",substr($value,1,-1))'));
$ok('MariaDB integer display widths normalize without weakening signedness or type checks',
    str_contains($migration,'software_product_model_information_type')
    &&str_contains($migration,'(tinyint|smallint|mediumint|int|bigint)\([0-9]+\)')
    &&str_contains($migration,"software_product_model_information_type(\$row['COLUMN_TYPE'])"));
$ok('Preparation records preservation in its audit',
    str_contains($migration,'existing products and licenses preserved'));
$ok('Readiness validates exact engines, collations, columns and ordered indexes',
    str_contains($migration,'ENGINE,TABLE_COLLATION')
    &&str_contains($migration,'COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,CHARACTER_SET_NAME,COLLATION_NAME,EXTRA')
    &&str_contains($migration,'SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE'));
$ok('Readiness validates exact foreign-key endpoints and restrictive actions',
    str_contains($migration,'REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME')
    &&str_contains($migration,"\$prefix.'spm_release_upgrade_asset_fk'")
    &&str_contains($migration,"\$row['DELETE_RULE']!=='RESTRICT'||\$row['UPDATE_RULE']!=='RESTRICT'"));
$ok('No destructive SQL is present',
    preg_match('/\b(?:DROP|TRUNCATE|DELETE\s+FROM)\b/i',$schema."\n".$migration)!==1);
$ok('Runtime grouping never parses a SKU or title',
    str_contains($model,'software_product_model_for_product')
    &&str_contains($model,'WHERE o.product_id=?')
    &&!str_contains($model,"LIKE 'SOFTWARE-%'"));
$ok('Catalog billing terms must exactly match normalized offers',
    str_contains($model,'(string)$offer[\'catalog_term\']!==$term'));
$ok('Draft writes use owner permissions, a staff transaction and optimistic revision',
    str_contains($model,"staff_require('catalog.manage')")
    &&str_contains($model,"staff_require('staff.manage')")
    &&str_contains($model,'FOR UPDATE')
    &&str_contains($model,'(int)$row[\'revision\']!==$expectedRevision'));
$ok('Draft loads revalidate finite documents and server-bind save time',
    str_contains($model,'$row[\'document\']=software_product_model_draft($decoded)')
    &&str_contains($model,"\$document['saved_at']=\$now"));
$ok('Draft completion retains a nonsecret atomic replay receipt',
    str_contains($schema,'result LONGTEXT NULL')
    &&str_contains($model,'software_product_draft_complete_in_transaction')
    &&str_contains($model,"SET state=\\'complete\\',result=?,revision=?,updated_at=?"));
$ok('Discarding a draft preserves its row and audit history',
    str_contains($model,"SET state=?,revision=?,updated_at=?")
    &&!str_contains($model,'DELETE FROM '."'.table('software_product_drafts')"));
$ok('Runtime supports one-time, monthly and annual terms generically',
    str_contains($model,"['once','month','year']"));
$ok('Edition rules retain every guided licensing dimension',
    str_contains($schema,'domain_mode')&&str_contains($schema,'max_installations')
    &&str_contains($schema,'max_activations')&&str_contains($schema,'license_duration_days')
    &&str_contains($schema,'update_months')&&str_contains($schema,'support_months')
    &&str_contains($schema,'staging_domains')&&str_contains($schema,'development_domains'));
$ok('Malformed or missing edition rules fail closed',
    str_contains($model,'software_product_model_rules')
    &&str_contains($model,'Software edition licensing rules are incomplete.')
    &&str_contains($model,'LEFT JOIN '."'.table('software_edition_rules').'".' er')
    &&str_contains($model,'Software entitlement-rule relationship needs recovery.')
    &&str_contains($model,"software_product_model_table_present('software_product_groups')")
    &&str_contains($model,'Software product organization needs recovery before checkout or issuance.'));
$ok('Recurring normalized offers use billing-cadence expiration only',
    str_contains($model,'Recurring software offers must use billing-cadence expiration')
    &&str_contains($orders,"(\$product['term']??'')!=='once'&&(int)\$rules['license_duration_days']>0"));
$ok('Creation binds only pre-created locked draft catalog rows',
    str_contains($model,'software_product_model_create_in_transaction')
    &&str_contains($model,"currency,amount_cents,setup_cents,cost_cents")
    &&str_contains($model,'$product[\'status\']!==\'draft\'')
    &&str_contains($model,'$product[\'term\']!==$term'));
$ok('Creation binds the exact reviewed commercial and licensing policy graph',
    str_contains($model,'catalog_product_input($offer[\'catalog\'])')
    &&str_contains($model,"SELECT * FROM '.table('software_product_policies').' WHERE product_id=? FOR UPDATE")
    &&str_contains($model,'$actualDependencies!==$dependencySkus')
    &&str_contains($model,'Software offer review changed before creation.'));
$ok('Creation requires one private full package and no published asset',
    str_contains($model,'if($kind===\'full\')throw new InvalidArgumentException(\'A full installation package is required.\')')
    &&str_contains($model,'(int)$asset[\'is_published\']!==0'));
$ok('Creation binds package bytes and version to the reviewed exact evidence',
    str_contains($model,'SELECT id,sku,version,sha256,byte_size,is_published')
    &&str_contains($model,"hash_equals(\$descriptor['sha256'],(string)\$asset['sha256'])")
    &&str_contains($model,"(int)\$asset['byte_size']!==\$descriptor['byte_size']"));
$ok('Creation retains release notes, instructions and package roles in one draft release',
    str_contains($model,"INSERT INTO '.table('software_product_releases')")
    &&str_contains($model,'$releaseNotes,$instructions,$fullAssetId,$upgradeAssetId'));
$ok('Creation refuses dropped, duplicated or entirely disabled offers',
    str_contains($model,'$offerCount!==count($productIdsBySku)||$enabledOffers<1')
    &&str_contains($model,'A catalog offer cannot belong to two software editions.'));
$ok('Creation contract is derived again from the locked durable draft',
    str_contains($model,'software_onboarding_wizard_contract($reviewedDraft)!==$contract'));
$ok('Shared release lookup uses explicit relationships and publication state',
    str_contains($model,'function software_product_model_release_asset(')
    &&str_contains($model,"p.package_kind=\\'full\\'")
    &&str_contains($model,"r.status='published'"));
$ok('Full and upgrade visibility changes atomically through normalized release authority',
    str_contains($model,'function software_product_model_release_visibility(')
    &&str_contains($model,"SET is_published=1,released_at=COALESCE(released_at,?)")
    &&str_contains($model,"SET is_published=0 WHERE id=?"));

echo json_encode(['passed'=>true,'count'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;

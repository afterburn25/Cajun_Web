<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$schema=file_get_contents($root.'/site/database/schema/software_product_model_schema.php');
$migration=file_get_contents($root.'/site/database/migrations/software_product_model_migrate.php');
$model=file_get_contents($root.'/site/app/licenses/software_product_model.php');
$checks=[];
$ok=static function(string $name,bool $condition)use(&$checks):void{
    if(!$condition)throw new RuntimeException($name);
    $checks[]=$name;
};

$ok('Schema is generic and contains no Adult Core identity',
    !str_contains(strtolower($schema),'adult core')&&!str_contains($schema,'SOFTWARE-ADULT'));
foreach(['software_product_groups','software_product_editions','software_edition_rules','software_product_offers','software_product_packages','software_product_drafts'] as $table){
    $ok('Schema declares '.$table,str_contains($schema,"'".$table."'=>"));
}
$ok('Offers bind one catalog product exactly once',str_contains($schema,'UNIQUE catalog_product(product_id)'));
$ok('Each edition has at most one offer per billing term',str_contains($schema,'UNIQUE edition_term(edition_id,billing_term)'));
$ok('Packages bind to groups independently of billing offers',
    str_contains($schema,"'software_product_packages'")
    &&str_contains($schema,'PRIMARY KEY (group_id,asset_id,package_kind)'));
$ok('All relationship foreign keys preserve history',substr_count($schema,'ON DELETE RESTRICT ON UPDATE RESTRICT')===6);
$ok('Draft keys are exact ASCII identities',
    str_contains($schema,'CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY'));
$ok('Preparation refuses unrecognized pre-existing storage',
    str_contains($migration,'Unrecognized software product organization tables; preserve and review the database.'));
$ok('Preparation requires catalog and software licensing',
    str_contains($migration,'!catalog_ready()||!software_commerce_ready()'));
$ok('Preparation is owner and permission guarded',
    str_contains($migration,'staff_require(\'catalog.manage\');$actor=staff_owner($password)'));
$ok('Preparation retains explicit interruption markers',
    str_contains($migration,"save_setting('software_product_model_pending','1')")
    &&str_contains($migration,"save_setting('software_product_model_pending','')"));
$ok('Preparation records preservation in its audit',
    str_contains($migration,'existing products and licenses preserved'));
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
    &&str_contains($model,'Software edition licensing rules are incomplete.'));

echo json_encode(['passed'=>true,'count'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;

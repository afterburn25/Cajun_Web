<?php
/** Owner-approved additive setup for generic software groups and wizard drafts. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/database/schema/software_product_model_schema.php';
require_once CWP_CODE_ROOT.'/database/migrations/software_commerce_migrate.php';
require_once CWP_CODE_ROOT.'/app/staff/accounts.php';

function software_product_model_table_present(string $name):bool{
    return (bool)one(
        'SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',
        [config()['db']['prefix'].$name]
    );
}

function software_product_model_storage_valid():bool{
    $prefix=config()['db']['prefix'];
    $columns=[
        'software_product_groups'=>['id','group_key','name','description','image_ref','status','visibility','support_ends_at','retired_at','revision','created_by','updated_by','created_at','updated_at'],
        'software_product_editions'=>['id','group_id','edition_key','name','description','status','sort_order','revision','created_at','updated_at'],
        'software_edition_rules'=>['edition_id','domain_mode','max_installations','max_activations','license_duration_days','update_months','support_months','staging_domains','development_domains','revision','updated_by','updated_at'],
        'software_product_offers'=>['id','edition_id','product_id','billing_term','enabled','trial_days','sort_order','created_at','updated_at'],
        'software_product_packages'=>['group_id','asset_id','package_kind','sort_order','created_at'],
        'software_product_drafts'=>['request_key','actor_id','state','document','revision','created_at','updated_at'],
    ];
    $physical=[];
    foreach($columns as $table=>$names)foreach($names as $name)$physical[$prefix.$table.'.'.$name]=true;
    $tables=array_map(static fn(string $name):string=>$prefix.$name,array_keys($columns));
    $marks=implode(',',array_fill(0,count($tables),'?'));
    $found=all(
        'SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name IN ('.$marks.')',
        $tables
    );
    foreach($found as $row)unset($physical[(string)$row['TABLE_NAME'].'.'.(string)$row['COLUMN_NAME']]);
    if($physical!==[])return false;

    $requiredIndexes=[
        $prefix.'software_product_groups.group_identity',
        $prefix.'software_product_editions.group_edition',
        $prefix.'software_edition_rules.PRIMARY',
        $prefix.'software_product_offers.catalog_product',
        $prefix.'software_product_offers.edition_term',
        $prefix.'software_product_packages.PRIMARY',
        $prefix.'software_product_drafts.PRIMARY',
    ];
    $foundIndexes=all(
        'SELECT DISTINCT TABLE_NAME,INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name IN ('.$marks.')',
        $tables
    );
    $have=[];
    foreach($foundIndexes as $row)$have[(string)$row['TABLE_NAME'].'.'.(string)$row['INDEX_NAME']]=true;
    foreach($requiredIndexes as $key)if(!isset($have[$key]))return false;

    $requiredConstraints=[
        $prefix.'spm_edition_group_fk',
        $prefix.'spm_rules_edition_fk',
        $prefix.'spm_offer_edition_fk',
        $prefix.'spm_offer_product_fk',
        $prefix.'spm_package_group_fk',
        $prefix.'spm_package_asset_fk',
    ];
    $foundConstraints=all(
        'SELECT CONSTRAINT_NAME,DELETE_RULE,UPDATE_RULE FROM information_schema.referential_constraints WHERE constraint_schema=DATABASE() AND constraint_name IN ('.implode(',',array_fill(0,count($requiredConstraints),'?')).')',
        $requiredConstraints
    );
    $haveConstraints=[];
    foreach($foundConstraints as $row){
        if($row['DELETE_RULE']!=='RESTRICT'||$row['UPDATE_RULE']!=='RESTRICT')return false;
        $haveConstraints[(string)$row['CONSTRAINT_NAME']]=true;
    }
    foreach($requiredConstraints as $name)if(!isset($haveConstraints[$name]))return false;
    return true;
}

function software_product_model_ready():bool{
    return setting('software_product_model_version')==='1'&&software_product_model_storage_valid();
}

function software_product_model_prepare(#[\SensitiveParameter] string $password):void{
    if(db()->inTransaction())throw new LogicException('Prepare software product organization outside a transaction.');
    staff_locked(function()use($password):void{
        if(support_current())throw new RuntimeException('Leave support mode before preparing software product organization.');
        staff_require('catalog.manage');$actor=staff_owner($password);
        if(!catalog_ready()||!software_commerce_ready()){
            throw new RuntimeException('Prepare the catalog and software licensing first.');
        }
        $version=(string)setting('software_product_model_version');
        $pending=(string)setting('software_product_model_pending');
        if(!in_array($version,['','1'],true)||!in_array($pending,['','1'],true)){
            throw new RuntimeException('Unknown software product organization history.');
        }
        if($version==='1'){
            if(!software_product_model_storage_valid()){
                throw new RuntimeException('Software product organization storage is incomplete; preserve and review the database.');
            }
            return;
        }
        $schema=software_product_model_schema(config()['db']['prefix']);
        $present=[];
        foreach(array_keys($schema) as $name)if(software_product_model_table_present($name))$present[]=$name;
        if($present!==[]&&$pending!=='1'){
            throw new RuntimeException('Unrecognized software product organization tables; preserve and review the database.');
        }
        if($pending!=='1'){
            staff_transaction(function()use($actor):void{
                save_setting('software_product_model_pending','1');
                license_audit((int)$actor['id'],'software.product_model.setup.begin','Generic software product organization preparation started');
            });
        }
        foreach($schema as $name=>$sql)if(!software_product_model_table_present($name))db()->exec($sql);
        if(!software_product_model_storage_valid()){
            throw new RuntimeException('Software product organization storage is incomplete; preserve and review the database.');
        }
        staff_transaction(function()use($actor):void{
            save_setting('software_product_model_version','1');
            save_setting('software_product_model_pending','');
            license_audit((int)$actor['id'],'software.product_model.setup','Generic software product organization enabled; existing products and licenses preserved');
        });
    });
}

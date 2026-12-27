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
function software_product_model_column_present(string $tableName,string $column):bool{
    return (bool)one(
        'SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?',
        [config()['db']['prefix'].$tableName,$column]
    );
}

function software_product_model_information_default(mixed $value):?string{
    if($value===null)return null;
    $value=(string)$value;
    // MariaDB exposes a SQL NULL default as the unquoted token NULL while a
    // literal string is quoted. Preserve that distinction before unquoting.
    if($value==='NULL')return null;
    if(strlen($value)>=2&&$value[0]==="'"&&$value[strlen($value)-1]==="'"){
        return str_replace("''","'",substr($value,1,-1));
    }
    return $value;
}

/** MariaDB retains legacy integer display widths; MySQL 8 omits them. Width is not storage semantics. */
function software_product_model_information_type(mixed $value):string{
    $value=strtolower((string)$value);
    return preg_replace('/\b(tinyint|smallint|mediumint|int|bigint)\([0-9]+\)/D','$1',$value)??$value;
}

function software_product_model_storage_valid(int $version=2):bool{
    if(!in_array($version,[1,2],true))return false;
    $prefix=config()['db']['prefix'];
    $columns=[
        'software_product_groups'=>[
            'id'=>['int unsigned','NO',null,null,null,'auto_increment'],
            'group_key'=>['varchar(60)','NO',null,'ascii','ascii_bin',''],
            'name'=>['varchar(120)','NO',null,'utf8mb4','utf8mb4_unicode_ci',''],
            'description'=>['text','NO',null,'utf8mb4','utf8mb4_unicode_ci',''],
            'image_ref'=>['varchar(500)','NO','','utf8mb4','utf8mb4_unicode_ci',''],
            'status'=>['varchar(20)','NO','draft','utf8mb4','utf8mb4_unicode_ci',''],
            'visibility'=>['varchar(20)','NO','private','utf8mb4','utf8mb4_unicode_ci',''],
            'support_ends_at'=>['datetime','YES',null,null,null,''],
            'retired_at'=>['datetime','YES',null,null,null,''],
            'revision'=>['int unsigned','NO','1',null,null,''],
            'created_by'=>['int unsigned','NO',null,null,null,''],
            'updated_by'=>['int unsigned','NO',null,null,null,''],
            'created_at'=>['datetime','NO',null,null,null,''],
            'updated_at'=>['datetime','NO',null,null,null,''],
        ],
        'software_product_editions'=>[
            'id'=>['int unsigned','NO',null,null,null,'auto_increment'],
            'group_id'=>['int unsigned','NO',null,null,null,''],
            'edition_key'=>['varchar(60)','NO',null,'ascii','ascii_bin',''],
            'name'=>['varchar(120)','NO',null,'utf8mb4','utf8mb4_unicode_ci',''],
            'description'=>['text','NO',null,'utf8mb4','utf8mb4_unicode_ci',''],
            'status'=>['varchar(20)','NO','active','utf8mb4','utf8mb4_unicode_ci',''],
            'sort_order'=>['smallint unsigned','NO','0',null,null,''],
            'revision'=>['int unsigned','NO','1',null,null,''],
            'created_at'=>['datetime','NO',null,null,null,''],
            'updated_at'=>['datetime','NO',null,null,null,''],
        ],
        'software_edition_rules'=>[
            'edition_id'=>['int unsigned','NO',null,null,null,''],
            'domain_mode'=>['varchar(12)','NO','required','ascii','ascii_bin',''],
            'max_installations'=>['smallint unsigned','NO','2',null,null,''],
            'max_activations'=>['smallint unsigned','NO','2',null,null,''],
            'license_duration_days'=>['int unsigned','NO','0',null,null,''],
            'update_months'=>['smallint unsigned','NO','0',null,null,''],
            'support_months'=>['smallint unsigned','NO','0',null,null,''],
            'staging_domains'=>['smallint unsigned','NO','0',null,null,''],
            'development_domains'=>['smallint unsigned','NO','0',null,null,''],
            'revision'=>['int unsigned','NO','1',null,null,''],
            'updated_by'=>['int unsigned','NO',null,null,null,''],
            'updated_at'=>['datetime','NO',null,null,null,''],
        ],
        'software_product_offers'=>[
            'id'=>['int unsigned','NO',null,null,null,'auto_increment'],
            'edition_id'=>['int unsigned','NO',null,null,null,''],
            'product_id'=>['int unsigned','NO',null,null,null,''],
            'billing_term'=>['varchar(10)','NO',null,'ascii','ascii_bin',''],
            'enabled'=>['tinyint unsigned','NO','0',null,null,''],
            'trial_days'=>['smallint unsigned','NO','0',null,null,''],
            'sort_order'=>['smallint unsigned','NO','0',null,null,''],
            'created_at'=>['datetime','NO',null,null,null,''],
            'updated_at'=>['datetime','NO',null,null,null,''],
        ],
        'software_product_packages'=>[
            'group_id'=>['int unsigned','NO',null,null,null,''],
            'asset_id'=>['bigint unsigned','NO',null,null,null,''],
            'package_kind'=>['varchar(10)','NO',null,'ascii','ascii_bin',''],
            'sort_order'=>['smallint unsigned','NO','0',null,null,''],
            'created_at'=>['datetime','NO',null,null,null,''],
        ],
        'software_product_releases'=>[
            'id'=>['bigint unsigned','NO',null,null,null,'auto_increment'],
            'group_id'=>['int unsigned','NO',null,null,null,''],
            'version'=>['varchar(40)','NO',null,'ascii','ascii_bin',''],
            'release_notes'=>['text','NO',null,'utf8mb4','utf8mb4_unicode_ci',''],
            'installation_instructions'=>['text','NO',null,'utf8mb4','utf8mb4_unicode_ci',''],
            'full_asset_id'=>['bigint unsigned','NO',null,null,null,''],
            'upgrade_asset_id'=>['bigint unsigned','YES',null,null,null,''],
            'status'=>['varchar(20)','NO','draft','ascii','ascii_bin',''],
            'created_by'=>['int unsigned','NO',null,null,null,''],
            'updated_by'=>['int unsigned','NO',null,null,null,''],
            'created_at'=>['datetime','NO',null,null,null,''],
            'updated_at'=>['datetime','NO',null,null,null,''],
        ],
        'software_product_drafts'=>[
            'request_key'=>['char(64)','NO',null,'ascii','ascii_bin',''],
            'actor_id'=>['int unsigned','NO',null,null,null,''],
            'state'=>['varchar(20)','NO','editing','ascii','ascii_bin',''],
            'document'=>['longtext','NO',null,'utf8mb4','utf8mb4_unicode_ci',''],
            'result'=>['longtext','YES',null,'utf8mb4','utf8mb4_unicode_ci',''],
            'revision'=>['int unsigned','NO','1',null,null,''],
            'created_at'=>['datetime','NO',null,null,null,''],
            'updated_at'=>['datetime','NO',null,null,null,''],
        ],
    ];
    if($version===1){
        unset($columns['software_product_releases'],$columns['software_product_drafts']['result']);
    }
    $tables=array_map(static fn(string $name):string=>$prefix.$name,array_keys($columns));
    $marks=implode(',',array_fill(0,count($tables),'?'));
    $foundTables=all(
        'SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('.$marks.')',
        $tables
    );
    $tableSet=[];
    foreach($foundTables as $row){
        if($row['ENGINE']!=='InnoDB'||$row['TABLE_COLLATION']!=='utf8mb4_unicode_ci')return false;
        $tableSet[(string)$row['TABLE_NAME']]=true;
    }
    if(array_keys($tableSet)!==$tables&&count($tableSet)!==count($tables))return false;
    foreach($tables as $table)if(!isset($tableSet[$table]))return false;

    $foundColumns=all(
        'SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,CHARACTER_SET_NAME,COLLATION_NAME,EXTRA '.
        'FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name IN ('.$marks.') ORDER BY TABLE_NAME,ORDINAL_POSITION',
        $tables
    );
    $actualColumns=[];
    foreach($foundColumns as $row){
        $actualColumns[(string)$row['TABLE_NAME']][(string)$row['COLUMN_NAME']]=[
            software_product_model_information_type($row['COLUMN_TYPE']),(string)$row['IS_NULLABLE'],software_product_model_information_default($row['COLUMN_DEFAULT']),
            $row['CHARACTER_SET_NAME'],$row['COLLATION_NAME'],strtolower((string)$row['EXTRA']),
        ];
    }
    foreach($columns as $table=>$expected){
        $actual=$actualColumns[$prefix.$table]??null;
        if(!is_array($actual)||array_keys($actual)!==array_keys($expected))return false;
        foreach($expected as $name=>$definition)if($actual[$name]!==$definition)return false;
    }

    $indexes=[
        'software_product_groups'=>[
            'PRIMARY'=>[0,['id']], 'group_identity'=>[0,['group_key']],
            'lifecycle_lookup'=>[1,['status','visibility']], 'support_lookup'=>[1,['support_ends_at']],
        ],
        'software_product_editions'=>[
            'PRIMARY'=>[0,['id']], 'group_edition'=>[0,['group_id','edition_key']],
            'group_edition_identity'=>[0,['group_id','id']], 'edition_lifecycle'=>[1,['group_id','status','sort_order']],
        ],
        'software_edition_rules'=>['PRIMARY'=>[0,['edition_id']]],
        'software_product_offers'=>[
            'PRIMARY'=>[0,['id']], 'catalog_product'=>[0,['product_id']],
            'edition_term'=>[0,['edition_id','billing_term']], 'offer_lookup'=>[1,['edition_id','enabled','sort_order']],
        ],
        'software_product_packages'=>[
            'PRIMARY'=>[0,['group_id','asset_id','package_kind']], 'package_asset'=>[1,['asset_id']],
            'package_lookup'=>[1,['group_id','package_kind','sort_order']],
        ],
        'software_product_releases'=>[
            'PRIMARY'=>[0,['id']], 'group_version'=>[0,['group_id','version']],
            'release_lookup'=>[1,['group_id','status','created_at']], 'release_full_asset'=>[1,['full_asset_id']],
            'release_upgrade_asset'=>[1,['upgrade_asset_id']],
        ],
        'software_product_drafts'=>[
            'PRIMARY'=>[0,['request_key']], 'actor_state'=>[1,['actor_id','state','updated_at']],
        ],
    ];
    if($version===1)unset($indexes['software_product_releases']);
    $foundIndexes=all(
        'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE '.
        'FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name IN ('.$marks.') ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX',
        $tables
    );
    $actualIndexes=[];
    foreach($foundIndexes as $row){
        if($row['SUB_PART']!==null||$row['INDEX_TYPE']!=='BTREE')return false;
        $table=(string)$row['TABLE_NAME'];$name=(string)$row['INDEX_NAME'];
        $actualIndexes[$table][$name][0]=(int)$row['NON_UNIQUE'];
        $actualIndexes[$table][$name][1][]=(string)$row['COLUMN_NAME'];
    }
    foreach($indexes as $table=>$expected){
        $actual=$actualIndexes[$prefix.$table]??null;
        if(!is_array($actual)||count($actual)!==count($expected))return false;
        foreach($expected as $name=>$definition)if(($actual[$name]??null)!==$definition)return false;
    }

    $foreignKeys=[
        $prefix.'spm_edition_group_fk'=>[$prefix.'software_product_editions','group_id',$prefix.'software_product_groups','id'],
        $prefix.'spm_rules_edition_fk'=>[$prefix.'software_edition_rules','edition_id',$prefix.'software_product_editions','id'],
        $prefix.'spm_offer_edition_fk'=>[$prefix.'software_product_offers','edition_id',$prefix.'software_product_editions','id'],
        $prefix.'spm_offer_product_fk'=>[$prefix.'software_product_offers','product_id',$prefix.'catalog_products','id'],
        $prefix.'spm_package_group_fk'=>[$prefix.'software_product_packages','group_id',$prefix.'software_product_groups','id'],
        $prefix.'spm_package_asset_fk'=>[$prefix.'software_product_packages','asset_id',$prefix.'software_assets','id'],
        $prefix.'spm_release_group_fk'=>[$prefix.'software_product_releases','group_id',$prefix.'software_product_groups','id'],
        $prefix.'spm_release_full_asset_fk'=>[$prefix.'software_product_releases','full_asset_id',$prefix.'software_assets','id'],
        $prefix.'spm_release_upgrade_asset_fk'=>[$prefix.'software_product_releases','upgrade_asset_id',$prefix.'software_assets','id'],
    ];
    if($version===1){
        unset($foreignKeys[$prefix.'spm_release_group_fk'],$foreignKeys[$prefix.'spm_release_full_asset_fk'],
            $foreignKeys[$prefix.'spm_release_upgrade_asset_fk']);
    }
    $foundConstraints=all(
        'SELECT k.CONSTRAINT_NAME,k.TABLE_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE '.
        'FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r '.
        'ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME '.
        'WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME IN ('.$marks.') AND k.REFERENCED_TABLE_NAME IS NOT NULL',
        $tables
    );
    $actualConstraints=[];
    foreach($foundConstraints as $row){
        if($row['DELETE_RULE']!=='RESTRICT'||$row['UPDATE_RULE']!=='RESTRICT')return false;
        $name=(string)$row['CONSTRAINT_NAME'];
        if(isset($actualConstraints[$name]))return false;
        $actualConstraints[$name]=[
            (string)$row['TABLE_NAME'],(string)$row['COLUMN_NAME'],
            (string)$row['REFERENCED_TABLE_NAME'],(string)$row['REFERENCED_COLUMN_NAME'],
        ];
    }
    ksort($actualConstraints,SORT_STRING);ksort($foreignKeys,SORT_STRING);
    return $actualConstraints===$foreignKeys;
}

function software_product_model_ready():bool{
    return setting('software_product_model_version')==='2'
        &&setting('software_product_model_pending')===''&&software_product_model_storage_valid(2);
}

function software_product_model_prepare(#[\SensitiveParameter] string $password):void{
    if(db()->inTransaction())throw new LogicException('Prepare software product organization outside a transaction.');
    staff_locked(function()use($password):void{
        if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before preparing software product organization.');
        staff_require('catalog.manage');$actor=staff_owner($password);
        if(!catalog_ready()||!software_commerce_ready()){
            throw new RuntimeException('Prepare the catalog and software licensing first.');
        }
        $version=(string)setting('software_product_model_version');
        $pending=(string)setting('software_product_model_pending');
        if(!in_array($version,['','1','2'],true)||!in_array($pending,['','1','2'],true)){
            throw new RuntimeException('Unknown software product organization history.');
        }
        if($version==='2'){
            if(!software_product_model_storage_valid(2)){
                throw new RuntimeException('Software product organization storage is incomplete; preserve and review the database.');
            }
            if($pending!=='')staff_transaction(function()use($actor):void{
                save_setting('software_product_model_pending','');
                license_audit((int)$actor['id'],'software.product_model.recovery','Cleared completed software product organization preparation marker');
            });
            return;
        }
        if($version==='1'&&software_product_model_storage_valid(2)){
            staff_transaction(function()use($actor):void{
                save_setting('software_product_model_version','2');save_setting('software_product_model_pending','');
                license_audit((int)$actor['id'],'software.product_model.setup','Generic software product organization version 2 recovery completed');
            });
            return;
        }
        if($version==='1'&&!software_product_model_storage_valid(1)){
            throw new RuntimeException('Software product organization storage is incomplete; preserve and review the database.');
        }
        $schema=software_product_model_schema(config()['db']['prefix']);
        $present=[];
        foreach(array_keys($schema) as $name)if(software_product_model_table_present($name))$present[]=$name;
        if($version===''&&$present!==[]&&!in_array($pending,['1','2'],true)){
            throw new RuntimeException('Unrecognized software product organization tables; preserve and review the database.');
        }
        if($pending!=='2'){
            staff_transaction(function()use($actor):void{
                save_setting('software_product_model_pending','2');
                license_audit((int)$actor['id'],'software.product_model.setup.begin','Generic software product organization version 2 preparation started');
            });
        }
        foreach($schema as $name=>$sql)if(!software_product_model_table_present($name))db()->exec($sql);
        if(!software_product_model_column_present('software_product_drafts','result')){
            db()->exec('ALTER TABLE '.table('software_product_drafts').' ADD COLUMN result LONGTEXT NULL AFTER document');
        }
        if(!software_product_model_storage_valid(2)){
            throw new RuntimeException('Software product organization storage is incomplete; preserve and review the database.');
        }
        staff_transaction(function()use($actor):void{
            save_setting('software_product_model_version','2');
            save_setting('software_product_model_pending','');
            license_audit((int)$actor['id'],'software.product_model.setup','Generic software product organization enabled; existing products and licenses preserved');
        });
    });
}

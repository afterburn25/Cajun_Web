<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

require_once CWP_CODE_ROOT.'/database/schema/pipeline_schema.php';

function pipeline_validate_storage(): void {
    $prefix=config()['db']['prefix'];$name=$prefix.'lead_stage_history';
    $engine=one('SELECT ENGINE,TABLE_COLLATION FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$name]);
    if (strtolower((string)($engine['ENGINE']??''))!=='innodb' || ($engine['TABLE_COLLATION']??null)!=='utf8mb4_unicode_ci') throw new RuntimeException('Incompatible pipeline table. Existing data was preserved.');
    $expectedColumns=[
        'id'=>['bigint unsigned','NO',null,'auto_increment',null],
        'lead_id'=>['int unsigned','NO',null,'',null],
        'from_stage'=>['varchar(20)','NO',null,'','ascii_bin'],
        'to_stage'=>['varchar(20)','NO',null,'','ascii_bin'],
        'actor_id'=>['int unsigned','NO',null,'',null],
        'created_at'=>['datetime','NO',null,'',null],
    ];
    $actualColumns=[];foreach(all('SHOW FULL COLUMNS FROM '.table('lead_stage_history')) as $column)$actualColumns[$column['Field']]=[preg_replace('/\b(tinyint|int|bigint)\([0-9]+\)/','$1',strtolower((string)$column['Type'])),$column['Null'],$column['Default'],$column['Extra'],$column['Collation']];
    if ($actualColumns!==$expectedColumns) throw new RuntimeException('Incompatible pipeline columns. Existing data was preserved.');
    $actualIndexes=[];foreach(all('SHOW INDEX FROM '.table('lead_stage_history')) as $index){if($index['Sub_part']!==null||$index['Index_type']!=='BTREE')throw new RuntimeException('Incompatible pipeline indexes. Existing data was preserved.');$actualIndexes[$index['Key_name']][0]=(int)$index['Non_unique'];$actualIndexes[$index['Key_name']][1][(int)$index['Seq_in_index']]=$index['Column_name'];}
    foreach($actualIndexes as &$index){ksort($index[1]);$index[1]=array_values($index[1]);}unset($index);ksort($actualIndexes);
    $expectedIndexes=['PRIMARY'=>[0,['id']],'history_actor'=>[1,['actor_id']],'history_recorded'=>[1,['created_at']],'lead_history'=>[1,['lead_id','id']]];ksort($expectedIndexes);
    if($actualIndexes!==$expectedIndexes)throw new RuntimeException('Incompatible pipeline indexes. Existing data was preserved.');
    $relations=all('SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.COLUMN_NAME',[$name]);
    $expected=[['actor_id',$prefix.'users','id','RESTRICT'],['lead_id',$prefix.'leads','id','CASCADE']];
    if (count($relations)!==2) throw new RuntimeException('Incompatible pipeline relationships. Existing data was preserved.');
    foreach ($expected as $i=>[$column,$parent,$parentColumn,$delete]) {
        $row=$relations[$i];
        if ($row['COLUMN_NAME']!==$column || $row['REFERENCED_TABLE_NAME']!==$parent || $row['REFERENCED_COLUMN_NAME']!==$parentColumn || $row['DELETE_RULE']!==$delete || !in_array($row['UPDATE_RULE'],['RESTRICT','NO ACTION'],true)) throw new RuntimeException('Incompatible pipeline relationships. Existing data was preserved.');
    }
}

function pipeline_migrate(#[\SensitiveParameter] string $password): void {
    staff_locked(function() use ($password): void {
        if ((function_exists('support_current') && support_current()) || array_key_exists('support',$_GET)) throw new RuntimeException('Leave support before setup.');
        $actor=staff_owner($password);$marker=setting('pipeline_schema_version');
        if (!in_array($marker,['','preparing-1','1'],true)) throw new RuntimeException('Unsupported pipeline schema version. Existing data was preserved.');
        $table=config()['db']['prefix'].'lead_stage_history';$exists=(bool)one('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',[$table]);
        if ($exists) pipeline_validate_storage();
        if ($marker==='1' && !$exists) throw new RuntimeException('Pipeline storage is missing. Existing data was preserved.');
        if ($marker==='' && $exists) throw new RuntimeException('Unrecognized pipeline storage exists. No data was adopted.');
        if ($marker==='preparing-1' && $exists && (int)query('SELECT COUNT(*) FROM '.table('lead_stage_history'))->fetchColumn()!==0) throw new RuntimeException('Interrupted pipeline storage is not empty. Existing data was preserved.');
        if ($marker!=='1') {
            if ($marker==='') staff_transaction(fn()=>save_setting('pipeline_schema_version','preparing-1'));
            if (!$exists) db()->exec(pipeline_schema(config()['db']['prefix'])['lead_stage_history']);
            pipeline_validate_storage();
            if ((int)query('SELECT COUNT(*) FROM '.table('lead_stage_history'))->fetchColumn()!==0) throw new RuntimeException('Interrupted pipeline storage is not empty. Existing data was preserved.');
            staff_transaction(function() use ($actor): void {save_setting('pipeline_schema_version','1');log_event('pipeline.setup','Additive pipeline history storage verified by '.(int)$actor['id']);});
        }
    });
}

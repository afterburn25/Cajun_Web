<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

/** Read-only schema inspection for the plan-switch storage setup. */
function software_plan_switch_schema_status(PDO $db, string $prefix, bool $invoice=false): string {
    if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,19}$/D',$prefix)
        || $db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql'
        || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION) {
        throw new InvalidArgumentException('Invalid plan switch schema inspection context.');
    }
    $name=$prefix.($invoice?'software_plan_switch_invoices':'software_plan_switches');
    $read=static function(string $sql)use($db,$name):array{
        $stmt=$db->prepare($sql);$stmt->execute([$name]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    };
    $tables=$read('SELECT TABLE_NAME,TABLE_TYPE,ENGINE,TABLE_COLLATION FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');
    if($tables===[])return 'absent';
    if(count($tables)!==1 || $tables[0]['TABLE_NAME']!==$name
        || $tables[0]['TABLE_TYPE']!=='BASE TABLE' || strcasecmp((string)$tables[0]['ENGINE'],'InnoDB')!==0
        || $tables[0]['TABLE_COLLATION']!=='utf8mb4_unicode_ci')return 'invalid';

    // Normalize display-width differences between MariaDB and MySQL. Exact
    // lengths, unsigned numeric fields, nullability and collations still matter.
    $expected=$invoice?[
        'switch_id'=>['varchar',96,'ascii_bin',false],
        'invoice_id'=>['char',64,'ascii_bin',false],
        'attempt_id'=>['char',64,'ascii_bin',false],
        'client_id'=>['int',null,null,true],
        'document_json'=>['longtext',null,'utf8mb4_unicode_ci',false],
        'document_hash'=>['char',64,'ascii_bin',false],
    ]:[
        'switch_id'=>['varchar',96,'ascii_bin',false],
        'client_id'=>['int',null,null,true],
        'revision'=>['int',null,null,true],
        'quote_json'=>['longtext',null,'utf8mb4_unicode_ci',false],
        'history_json'=>['longtext',null,'utf8mb4_unicode_ci',false],
        'quote_hash'=>['char',64,'ascii_bin',false],
        'history_hash'=>['char',64,'ascii_bin',false],
        'state'=>['varchar',24,'ascii_bin',false],
    ];
    $columns=$read('SELECT COLUMN_NAME,DATA_TYPE,COLUMN_TYPE,CHARACTER_MAXIMUM_LENGTH,COLLATION_NAME,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? ORDER BY ORDINAL_POSITION');
    if(array_column($columns,'COLUMN_NAME')!==array_keys($expected))return 'invalid';
    foreach($columns as $row){
        [$type,$length,$collation,$unsigned]=$expected[$row['COLUMN_NAME']];
        if($row['DATA_TYPE']!==$type || $row['IS_NULLABLE']!=='NO'
            || $row['COLUMN_DEFAULT']!==null || $row['EXTRA']!==''
            || $row['COLLATION_NAME']!==$collation
            || ($length!==null && (int)$row['CHARACTER_MAXIMUM_LENGTH']!==$length)
            || (str_contains(strtolower($row['COLUMN_TYPE']),'unsigned')!==$unsigned)
            || str_contains(strtolower($row['COLUMN_TYPE']),'zerofill'))return 'invalid';
    }
    $indexes=$read('SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,INDEX_TYPE,COLLATION FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? ORDER BY INDEX_NAME,SEQ_IN_INDEX');
    $actual=[];
    foreach($indexes as $row){
        if($row['SUB_PART']!==null || $row['INDEX_TYPE']!=='BTREE' || $row['COLLATION']!=='A')return 'invalid';
        $actual[$row['INDEX_NAME']][]=[(int)$row['NON_UNIQUE'],(int)$row['SEQ_IN_INDEX'],$row['COLUMN_NAME']];
    }
    ksort($actual,SORT_STRING);
    $wanted=$invoice?['PRIMARY'=>[[0,1,'switch_id']],'attempt_identity'=>[[0,1,'attempt_id']],'invoice_identity'=>[[0,1,'invoice_id']]]
        :['PRIMARY'=>[[0,1,'switch_id']],'client_lookup'=>[[1,1,'client_id'],[1,2,'switch_id']]];
    ksort($wanted,SORT_STRING);
    if($actual!==$wanted)return 'invalid';
    $constraints=$read('SELECT CONSTRAINT_TYPE FROM information_schema.table_constraints WHERE table_schema=DATABASE() AND table_name=?');
    $types=array_column($constraints,'CONSTRAINT_TYPE');sort($types,SORT_STRING);
    if($types!==($invoice?['PRIMARY KEY','UNIQUE','UNIQUE']:['PRIMARY KEY']))return 'invalid';
    return 'valid';
}

/** Pure setup decision; never adopts unmarked or populated interrupted storage. */
function software_plan_switch_setup_decision(string $version,string $pending,string $status,?int $rows): string {
    if(!in_array($version,['','1'],true)||!in_array($pending,['','1'],true)
        || !in_array($status,['absent','valid','invalid'],true)
        || ($status==='valid' ? ($rows===null||$rows<0) : $rows!==null)) {
        throw new RuntimeException('Unknown plan switch storage setup state.');
    }
    if($version==='1'){
        if($pending!==''||$status!=='valid')throw new RuntimeException('Established plan switch storage is inconsistent; preserve and review it.');
        return 'ready';
    }
    if($status==='invalid'||($status==='valid'&&($pending!=='1'||$rows!==0))){
        throw new RuntimeException('Unrecognized or populated plan switch storage; preserve and review it.');
    }
    return $status==='absent'?'create':'resume';
}

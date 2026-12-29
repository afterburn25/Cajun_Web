<?php
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
use CajunWebPro\Foundation\TwentyIInventory\{InventoryRead,InventoryResource,InventorySnapshot,InventoryProjector};
require_once CWP_CODE_ROOT.'/database/schema/catalog_validate_schema.php';

function provider_vps_operation(string $operation):bool {
    return in_array($operation,[InventoryRead::VPS_LIST,InventoryRead::MANAGED_VPS_LIST],true);
}

function provider_vps_schema(string $prefix):array {
    if(!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{1,19}$/D',$prefix))throw new InvalidArgumentException('Invalid prefix.');
    return ['provider_observation_vps'=>'CREATE TABLE `'.$prefix.'provider_observation_vps` (id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,identifiers MEDIUMTEXT CHARACTER SET ascii COLLATE ascii_bin NOT NULL,observed_epoch BIGINT UNSIGNED NOT NULL,proof CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,FOREIGN KEY (id) REFERENCES `'.$prefix.'provider_refreshes` (id) ON DELETE RESTRICT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'];
}

function provider_vps_validate():void {
    $name='provider_observation_vps';$sql=provider_vps_schema(config()['db']['prefix'])[$name];catalog_validate_schema($name,$sql,[]);
    foreach(all('SHOW FULL COLUMNS FROM '.table($name)) as $c){if($c['Extra']!==''||$c['Default']!==null||$c['Collation']!==($c['Field']==='observed_epoch'?null:'ascii_bin'))throw new RuntimeException('Incompatible VPS columns. Existing data was preserved.');}
    $indexes=all('SHOW INDEX FROM '.table($name));if(count($indexes)!==1||$indexes[0]['Key_name']!=='PRIMARY'||(int)$indexes[0]['Non_unique']!==0||$indexes[0]['Column_name']!=='id'||$indexes[0]['Sub_part']!==null||$indexes[0]['Index_type']!=='BTREE')throw new RuntimeException('Incompatible VPS indexes.');
    $relations=all('SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME AND r.TABLE_NAME=k.TABLE_NAME WHERE k.TABLE_SCHEMA=DATABASE() AND k.TABLE_NAME=? AND k.REFERENCED_TABLE_NAME IS NOT NULL',[config()['db']['prefix'].$name]);
    $r=$relations[0]??[];if(count($relations)!==1||($r['COLUMN_NAME']??'')!=='id'||$r['REFERENCED_TABLE_NAME']!==config()['db']['prefix'].'provider_refreshes'||$r['REFERENCED_COLUMN_NAME']!=='id'||!in_array($r['DELETE_RULE'],['RESTRICT','NO ACTION'],true)||!in_array($r['UPDATE_RULE'],['RESTRICT','NO ACTION'],true))throw new RuntimeException('Incompatible VPS relationships.');
}

function provider_vps_exists():bool {
    return one('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',
        [config()['db']['prefix'].'provider_observation_vps'])!==null;
}

function provider_vps_ready():bool {
    $version=one('SELECT value FROM '.table('settings').' WHERE name=?',['provider_vps_schema_version'])['value']??'';
    $exists=provider_vps_exists();
    if($version===''&&!one('SELECT id FROM '.table('audit').' WHERE action=? LIMIT 1',['provider.vps_prepared'])
        &&!one('SELECT id FROM '.table('provider_refreshes').' WHERE operation IN (?,?) LIMIT 1',[InventoryRead::VPS_LIST,InventoryRead::MANAGED_VPS_LIST])){
        if(!$exists)return false;
        provider_vps_validate();
        if(!one('SELECT id FROM '.table('provider_observation_vps').' LIMIT 1'))return false;
    }
    if(!$exists||$version!=='1')throw new RuntimeException('Restore VPS history before continuing.');
    provider_vps_validate();
    $missing=one("SELECT f.id FROM ".table('provider_refreshes')." f JOIN ".table('provider_refresh_results')." r ON r.id=f.id
        LEFT JOIN ".table('provider_observation_vps')." v ON v.id=f.id
        WHERE f.operation IN (?,?) AND r.state IN ('complete','partial') AND v.id IS NULL LIMIT 1",
        [InventoryRead::VPS_LIST,InventoryRead::MANAGED_VPS_LIST]);
    if($missing)throw new RuntimeException('VPS observation history is incomplete.');
    return true;
}

function provider_vps_prepare(#[SensitiveParameter] string $password):void {
    require_once CWP_CODE_ROOT.'/app/providers/inventory.php';
    if(db()->inTransaction())throw new LogicException('Prepare inventory outside a transaction.');
    staff_locked(function()use($password):void{
        $actor=provider_settings_owner($password);
        if(!provider_inventory_ready())throw new RuntimeException('Prepare hosting inventory first.');
        if(provider_vps_ready())return;
        if(!provider_vps_exists())foreach(provider_vps_schema(config()['db']['prefix']) as $sql)db()->exec($sql);
        provider_vps_validate();
        staff_transaction(function()use($actor):void{
            save_setting('provider_vps_schema_version','1');
            provider_settings_audit((int)$actor['id'],'vps_prepared','VPS identity storage ready');
        });
    });
}

/** Bind the numeric identities to the retained intent, account and immutable common result. */
function provider_vps_proof(array $row,string $data,int $epoch):string {
    $context=[];
    foreach(['id','profile_id','operation','started_at','state','scope','reason','coverage','finished_at','skip_reasons','key_fingerprint'] as $key)$context[]=(string)$row[$key];
    foreach(['seq','profile_revision','actor_id','started_epoch','package_count','skipped','elapsed_ms'] as $key)$context[]=(int)$row[$key];
    return hash_hmac('sha256',json_encode(['vps-identities-v1',$context,$data,$epoch],JSON_THROW_ON_ERROR),provider_settings_vault_key());
}

function provider_vps_source_sql():string {
    return 'SELECT f.*,r.state,r.scope,r.reason,r.coverage,r.finished_at,r.skip_reasons,r.key_fingerprint,r.package_count,r.skipped,r.elapsed_ms FROM '.
        table('provider_refreshes').' f LEFT JOIN '.table('provider_refresh_results').' r ON r.id=f.id ';
}

function provider_vps_record(array $started,?InventorySnapshot $snapshot):void {
    if(!db()->inTransaction())throw new LogicException('VPS observations require an inventory transaction.');
    $row=one(provider_vps_source_sql().'WHERE f.id=?',[$started['id']]);
    if(!$row||!provider_vps_operation($row['operation'])||$row['operation']!==$started['operation']||$row['profile_id']!==$started['profile_id']
        ||(int)$row['profile_revision']!==(int)$started['profile_revision']||(int)$row['actor_id']!==(int)$started['actor_id']){
        throw new LogicException('VPS refresh identity changed.');
    }
    if(!$snapshot&&!provider_inventory_observed($row['state']))return;
    if(!$snapshot||!provider_inventory_observed($row['state'])||$row['state']!==$snapshot->state
        ||$row['scope']!=='twenty-i|'.$row['profile_id'].'|'.$row['operation']||$snapshot->scope!==$row['scope']
        ||$row['coverage']!=='unknown'||$row['reason']!==''||!preg_match('/^[a-f0-9]{64}$/D',$row['key_fingerprint'])
        ||(int)$row['package_count']!==count($snapshot->packages)||(int)$row['skipped']!==$snapshot->skipped
        ||$row['skip_reasons']!==json_encode(array_values($snapshot->skipReasons),JSON_THROW_ON_ERROR)
        ||$snapshot->observedAt<(int)$row['started_epoch']||$snapshot->observedAt>time()){
        throw new LogicException('Invalid VPS inventory observation.');
    }
    $ids=[];
    foreach($snapshot->packages as $resource){
        if(!$resource instanceof InventoryResource||$resource->operation!==$row['operation']||isset($ids[$resource->id])){
            throw new LogicException('Invalid VPS identity.');
        }
        $ids[$resource->id]=$resource->id;
    }
    if(count($ids)>InventoryProjector::MAX_RESOURCES)throw new LogicException('Oversized VPS list.');
    $data=json_encode(array_values($ids),JSON_THROW_ON_ERROR);
    query('INSERT INTO '.table('provider_observation_vps').' (id,identifiers,observed_epoch,proof) VALUES (?,?,?,?)',
        [$row['id'],$data,$snapshot->observedAt,provider_vps_proof($row,$data,$snapshot->observedAt)]);
}

/** Compare observations only, never infer creation, deletion or customer ownership. */
function provider_vps_compare(array $current,array $ids,array $previous,array $prior):?array {
    if($current['profile_id']!==$previous['profile_id']||$current['operation']!==$previous['operation']
        ||(int)$current['profile_revision']!==(int)$previous['profile_revision']
        ||!hash_equals($current['key_fingerprint'],$previous['key_fingerprint']))return null;
    $now=array_fill_keys($ids,true);
    $then=array_fill_keys($prior,true);
    return ['previous_at'=>$previous['started_at'],'previous_skipped'=>(int)$previous['skipped'],
        'partial'=>$previous['state']==='partial'||$current['state']==='partial',
        'both'=>count(array_intersect_key($now,$then)),
        'later_only'=>array_keys(array_diff_key($now,$then)),
        'earlier_only'=>array_keys(array_diff_key($then,$now))];
}

function provider_vps_view(string $profileId,string $operation,?array &$comparison=null):array {
    $comparison=null;
    return staff_locked(function()use($profileId,$operation,&$comparison):array{
        provider_settings_manager();
        if(!provider_vps_operation($operation)||!provider_vps_ready())throw new RuntimeException('VPS history unavailable.');
        $sql=provider_vps_source_sql().'WHERE f.profile_id=? AND f.operation=? ';
        $latest=one($sql.'ORDER BY f.seq DESC LIMIT 1',[$profileId,$operation]);
        $history=all($sql."AND r.state IN ('complete','partial') ORDER BY f.seq DESC LIMIT 2",[$profileId,$operation]);
        if(!$history)return [$latest,null,[],false];
        $verified=static function(array $row):array {
            $doc=one('SELECT * FROM '.table('provider_observation_vps').' WHERE id=?',[$row['id']]);
            if(!$doc||!hash_equals(provider_vps_proof($row,$doc['identifiers'],(int)$doc['observed_epoch']),$doc['proof'])){
                throw new RuntimeException('VPS history verification failed.');
            }
            $values=json_decode($doc['identifiers'],true,4,JSON_THROW_ON_ERROR);
            if(!is_array($values)||!array_is_list($values)||count($values)!==(int)$row['package_count']
                ||count($values)>InventoryProjector::MAX_RESOURCES||count(array_unique($values))!==count($values)){
                throw new RuntimeException('Invalid VPS observation.');
            }
            foreach($values as $id)if(!is_int($id)||$id<1)throw new RuntimeException('Invalid VPS observation.');
            return $values;
        };
        $saved=$history[0];
        $ids=$verified($saved);
        $change=isset($history[1])?provider_vps_compare($saved,$ids,$history[1],$verified($history[1])):null;
        $profile=provider_settings_load($profileId);
        $matches=false;
        if($latest['id']===$saved['id']&&(int)$saved['started_epoch']>=time()-900&&(int)$saved['started_epoch']<=time()
            &&(int)$profile['enabled']===1&&(int)$profile['revision']===(int)$saved['profile_revision']){
            try{
                $secret=provider_settings_key_value(provider_settings_unseal($profileId,$profile['environment'],$profile['credentials']));
                $matches=hash_equals($saved['key_fingerprint'],provider_inventory_fingerprint($secret));
            }catch(InvalidArgumentException|RuntimeException $e){if($e instanceof PDOException)throw $e;}
            finally{unset($secret);}
        }
        $comparison=$change;
        return [$latest,$saved,$ids,$matches];
    });
}

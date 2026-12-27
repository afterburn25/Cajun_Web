<?php
/** Owner-approved additive software commerce database setup. */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/database/schema/software_commerce_schema.php';
require_once CWP_CODE_ROOT.'/app/staff/accounts.php';

function software_commerce_ready(): bool {
    if(setting('software_commerce_version')!=='4')return false;
    $prefix=config()['db']['prefix'];
    $required=array_keys(software_commerce_schema($prefix));
    $physical=array_map(fn(string $name):string=>$prefix.$name,$required);
    $marks=implode(',',array_fill(0,count($physical),'?'));
    $present=all(
        'SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('.$marks.')',
        $physical
    );
    $seen=[];
    foreach($present as $row)$seen[(string)$row['TABLE_NAME']]=true;
    foreach($physical as $name)if(!isset($seen[$name]))return false;

    $columns=all(
        'SELECT TABLE_NAME,COLUMN_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND '.
        '((table_name=? AND column_name IN (?,?,?,?,?,?)) OR (table_name=? AND column_name=?) OR (table_name=? AND column_name IN (?,?,?,?)) OR '.
        '(table_name=? AND column_name IN (?,?,?,?,?,?,?,?)))',
        [
            $prefix.'software_entitlements','purpose','updates_until','max_installations','max_activations','policy_revision','edition_rules',
            $prefix.'software_assets','released_at',
            $prefix.'software_subscriptions','billing_access_hold','billing_access_hold_at','billing_last_payment_at','billing_closed_at',
            $prefix.'software_product_policies','product_id','module_key','dependencies','update_months',
            'max_installations','revision','updated_by','updated_at'
        ]
    );
    $have=[];
    foreach($columns as $row)$have[(string)$row['TABLE_NAME'].'.'.(string)$row['COLUMN_NAME']]=true;
    foreach([
        $prefix.'software_entitlements.purpose',
        $prefix.'software_entitlements.updates_until',
        $prefix.'software_entitlements.max_installations',
        $prefix.'software_entitlements.max_activations',
        $prefix.'software_entitlements.policy_revision',
        $prefix.'software_entitlements.edition_rules',
        $prefix.'software_assets.released_at',
        $prefix.'software_subscriptions.billing_access_hold',
        $prefix.'software_subscriptions.billing_access_hold_at',
        $prefix.'software_subscriptions.billing_last_payment_at',
        $prefix.'software_subscriptions.billing_closed_at',
        $prefix.'software_product_policies.product_id',
        $prefix.'software_product_policies.module_key',
        $prefix.'software_product_policies.dependencies',
        $prefix.'software_product_policies.update_months',
        $prefix.'software_product_policies.max_installations',
        $prefix.'software_product_policies.revision',
        $prefix.'software_product_policies.updated_by',
        $prefix.'software_product_policies.updated_at',
    ] as $key)if(!isset($have[$key]))return false;

    $indexes=all(
        'SELECT TABLE_NAME,INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND '.
        '((table_name=? AND index_name=?) OR (table_name=? AND index_name=?))',
        [$prefix.'software_entitlements','update_lookup',$prefix.'software_assets','release_lookup']
    );
    $haveIndex=[];
    foreach($indexes as $row)$haveIndex[(string)$row['TABLE_NAME'].'.'.(string)$row['INDEX_NAME']]=true;
    return isset($haveIndex[$prefix.'software_entitlements.update_lookup'])
        &&isset($haveIndex[$prefix.'software_assets.release_lookup']);
}
function software_commerce_table_present(string $name): bool {
    return (bool)one(
        'SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',
        [config()['db']['prefix'].$name]
    );
}
function software_commerce_column_present(string $tableName,string $column): bool {
    return (bool)one(
        'SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?',
        [config()['db']['prefix'].$tableName,$column]
    );
}
function software_commerce_index_present(string $tableName,string $index): bool {
    return (bool)one(
        'SELECT INDEX_NAME FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?',
        [config()['db']['prefix'].$tableName,$index]
    );
}
function software_commerce_add_v4_entitlement_columns(): void {
    $table=chr(96).config()['db']['prefix'].'software_entitlements'.chr(96);
    if(!software_commerce_column_present('software_entitlements','updates_until')){
        db()->exec('ALTER TABLE '.$table.' ADD COLUMN updates_until DATETIME NULL AFTER expires_at');
    }
    if(!software_commerce_column_present('software_entitlements','max_installations')){
        db()->exec('ALTER TABLE '.$table.' ADD COLUMN max_installations SMALLINT UNSIGNED NOT NULL DEFAULT 2 AFTER updates_until');
    }
    if(!software_commerce_column_present('software_entitlements','policy_revision')){
        db()->exec('ALTER TABLE '.$table.' ADD COLUMN policy_revision INT UNSIGNED NOT NULL DEFAULT 0 AFTER max_installations');
    }
    if(!software_commerce_column_present('software_entitlements','max_activations')){
        db()->exec('ALTER TABLE '.$table.' ADD COLUMN max_activations SMALLINT UNSIGNED NULL AFTER max_installations');
    }
    if(!software_commerce_column_present('software_entitlements','edition_rules')){
        db()->exec('ALTER TABLE '.$table.' ADD COLUMN edition_rules LONGTEXT NULL AFTER policy_revision');
    }
    if(!software_commerce_index_present('software_entitlements','update_lookup')){
        db()->exec('ALTER TABLE '.$table.' ADD INDEX update_lookup (updates_until)');
    }
}
function software_commerce_add_v4_asset_columns(): void {
    $table=chr(96).config()['db']['prefix'].'software_assets'.chr(96);
    if(!software_commerce_column_present('software_assets','released_at')){
        db()->exec('ALTER TABLE '.$table.' ADD COLUMN released_at DATETIME NULL AFTER is_published');
    }
    if(!software_commerce_index_present('software_assets','release_lookup')){
        db()->exec('ALTER TABLE '.$table.' ADD INDEX release_lookup (sku,is_published,released_at)');
    }
    query('UPDATE '.table('software_assets').' SET released_at=created_at WHERE is_published=1 AND released_at IS NULL');
}
function software_subscription_binding_ready():bool {
    $column=one('SELECT DATA_TYPE,CHARACTER_MAXIMUM_LENGTH,COLLATION_NAME,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?',
        [config()['db']['prefix'].'software_subscriptions','gateway_account_sha256']);
    if(!$column)return false;
    if($column['DATA_TYPE']!=='char'||(int)$column['CHARACTER_MAXIMUM_LENGTH']!==64||$column['COLLATION_NAME']!=='ascii_bin'
        ||$column['IS_NULLABLE']!=='YES'||!in_array($column['COLUMN_DEFAULT'],[null,'NULL'],true)||$column['EXTRA']!==''){
        throw new RuntimeException('Unexpected subscription account storage. Preserve and review the original schema.');
    }
    return true;
}
function software_commerce_add_subscription_access_hold(): void {
    $table=table('software_subscriptions');
    if(!software_subscription_binding_ready()){
        // A current credential cannot establish which merchant originally enrolled an existing subscription.
        db()->exec('ALTER TABLE '.$table.' ADD COLUMN gateway_account_sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER gateway_subscription_id');
        if(!software_subscription_binding_ready())throw new RuntimeException('Subscription account storage was not prepared.');
    }
    if(!software_commerce_column_present('software_subscriptions','billing_access_hold')){
        db()->exec('ALTER TABLE '.$table.' ADD COLUMN billing_access_hold TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER status');
    }
    foreach(['billing_access_hold_at','billing_last_payment_at','billing_closed_at'] as $column){
        if(!software_commerce_column_present('software_subscriptions',$column))db()->exec('ALTER TABLE '.$table.' ADD COLUMN '.$column.' DATETIME(6) NULL');
    }
    query('UPDATE '.table('software_subscriptions').' SET billing_access_hold=1 WHERE billing_access_hold=0 AND status IN (?,?)',
        ['payment_failed','billing_suspended']);
}
function software_commerce_verify_v4(array $schema): void {
    foreach(array_keys($schema) as $name){
        if(!software_commerce_table_present($name)){
            throw new RuntimeException('Software v4 storage is incomplete; preserve the database.');
        }
    }
    foreach(['purpose','updates_until','max_installations','max_activations','policy_revision','edition_rules'] as $column){
        if(!software_commerce_column_present('software_entitlements',$column)){
            throw new RuntimeException('Software v4 entitlement metadata is incomplete; preserve the database.');
        }
    }
    if(!software_commerce_index_present('software_entitlements','update_lookup')){
        throw new RuntimeException('Software v4 update-entitlement index is incomplete; preserve the database.');
    }
    if(!software_commerce_column_present('software_assets','released_at')
        ||!software_commerce_index_present('software_assets','release_lookup')){
        throw new RuntimeException('Software v4 release-timestamp metadata is incomplete; preserve the database.');
    }
    foreach(['billing_access_hold','billing_access_hold_at','billing_last_payment_at','billing_closed_at'] as $column){
        if(!software_commerce_column_present('software_subscriptions',$column))throw new RuntimeException('Software subscription access metadata is incomplete; preserve the database.');
    }
    foreach(['product_id','module_key','dependencies','update_months','max_installations','revision','updated_by','updated_at'] as $column){
        if(!software_commerce_column_present('software_product_policies',$column)){
            throw new RuntimeException('Software v4 product policy metadata is incomplete; preserve the database.');
        }
    }
}
function software_commerce_prepare(string $password): void {
    if (db()->inTransaction()) throw new LogicException('Prepare outside a transaction.');
    staff_locked(function() use ($password): void {
        if (support_current()) throw new RuntimeException('Leave support mode first.');
        $actor = staff_owner($password);
        if (!studio_ready() || !license_ready() || !catalog_ready()) {
            throw new RuntimeException('Prepare client workspace, catalog and licensing first.');
        }
        $v = (string)setting('software_commerce_version');
        if (!in_array($v, ['', '1', '2', '3', '4'], true)) throw new RuntimeException('Unknown software commerce version.');
        $pending = (string)setting('software_commerce_pending');
        if (!in_array($pending, ['', '2', '3', '4'], true)) throw new RuntimeException('Unknown software setup history.');
        $schema = software_commerce_schema(config()['db']['prefix']);

        if ($v === '') {
            $present = [];
            foreach ($schema as $name => $sql) {
                if (software_commerce_table_present($name)) $present[] = $name;
            }
            // An interrupted v2/v3/v4 preparation is recognizable by its pending
            // marker. Unmarked tables could be unrelated or manually created:
            // preserve them for owner review instead of adopting them.
            if ($pending === '' && $present !== []) {
                throw new RuntimeException('Unrecognized software tables: preserve and review the existing database.');
            }
            if ($pending !== '4') {
                staff_transaction(function() use ($actor): void {
                    save_setting('software_commerce_pending', '4');
                    license_audit((int)$actor['id'], 'software.setup.begin', 'Software commerce v4 preparation started');
                });
            }
            foreach ($schema as $name => $sql) {
                if (!software_commerce_table_present($name)) {
                    db()->exec($sql);
                    continue;
                }
                $count = (int)query(
                    'SELECT COUNT(*) FROM '.chr(96).config()['db']['prefix'].$name.chr(96)
                )->fetchColumn();
                if ($count !== 0) {
                    throw new RuntimeException('Interrupted software preparation contains data: preserve and review.');
                }
            }
            software_commerce_add_v4_entitlement_columns();
            software_commerce_add_v4_asset_columns();
            software_commerce_add_subscription_access_hold();
            software_commerce_verify_v4($schema);
            staff_transaction(function() use ($actor): void {
                save_setting('software_commerce_version','4');
                save_setting('software_commerce_pending','');
                license_audit((int)$actor['id'], 'software.setup', 'Software commerce v4 enabled; prior licenses preserved');
            });
            return;
        }

        if (in_array($v,['1','2','3'],true)) {
            $v1Tables = [
                'software_entitlements','software_orders','software_assets','software_charges',
                'software_subscriptions','software_subscription_receipts','software_notices','software_usage'
            ];
            $v2Tables = array_merge($v1Tables,['software_charge_attempts','software_payment_reversals','software_payment_disputes']);
            $v3Tables = array_merge($v2Tables,['software_product_policies']);
            $requiredTables = $v==='1' ? $v1Tables : ($v==='2' ? $v2Tables : $v3Tables);
            foreach($requiredTables as $name){
                if(!software_commerce_table_present($name)){
                    throw new RuntimeException('Established software v'.$v.' tables are missing; preserve the database.');
                }
            }
            if ($pending !== '4') {
                staff_transaction(function() use ($actor,$v): void {
                    save_setting('software_commerce_pending','4');
                    license_audit((int)$actor['id'], 'software.upgrade.begin', 'Software commerce v'.$v.' to v4 upgrade started');
                });
            }
            if (!software_commerce_column_present('software_entitlements','purpose')) {
                $table=chr(96).config()['db']['prefix'].'software_entitlements'.chr(96);
                db()->exec("ALTER TABLE ".$table." ADD COLUMN purpose VARCHAR(200) NOT NULL DEFAULT '' AFTER issued_by");
            }
            foreach(['software_charge_attempts','software_payment_reversals','software_payment_disputes','software_product_policies'] as $name){
                if(!software_commerce_table_present($name))db()->exec($schema[$name]);
            }
            software_commerce_add_v4_entitlement_columns();
            software_commerce_add_v4_asset_columns();
            software_commerce_add_subscription_access_hold();

            // Existing v1-v3 rows retain lifetime updates and two installations.
            // Recurring paid-through entitlements are the exception: update access
            // follows the already-recorded paid-through expiry and will continue to
            // advance with verified renewals.
            query(
                'UPDATE '.table('software_entitlements').' e JOIN '.table('software_subscriptions').' s ON s.invoice_id=e.invoice_id '.
                'SET e.updates_until=e.expires_at WHERE e.license_type=? AND e.expires_at IS NOT NULL AND e.updates_until IS NULL',
                ['temporary']
            );

            software_commerce_verify_v4($schema);
            staff_transaction(function() use ($actor,$v): void {
                save_setting('software_commerce_version','4');
                save_setting('software_commerce_pending','');
                license_audit((int)$actor['id'], 'software.upgrade', 'Software commerce upgraded from v'.$v.' to v4');
            });
            return;
        }

        software_commerce_add_v4_entitlement_columns();
        software_commerce_add_v4_asset_columns();
        software_commerce_add_subscription_access_hold();
        software_commerce_verify_v4($schema);
        if ($pending !== '') {
            staff_transaction(function() use ($actor): void {
                save_setting('software_commerce_pending','');
                license_audit((int)$actor['id'], 'software.recovery', 'Cleared completed software v4 preparation marker');
            });
        }
    });
}

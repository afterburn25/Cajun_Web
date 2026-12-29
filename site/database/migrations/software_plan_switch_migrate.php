<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

require_once CWP_CODE_ROOT.'/database/migrations/software_commerce_migrate.php';
require_once CWP_CODE_ROOT.'/database/schema/software_plan_switch_validate.php';
require_once CWP_CODE_ROOT.'/includes/foundation/software/PlanSwitchStore.php';

use CajunWebPro\Foundation\Software\PlanSwitchStore;

/** A missing version is not proof that a site never enabled plan changes. */
function software_plan_switch_recorded(bool $invoices=false):bool{
    if($invoices){
        return (bool)one('SELECT id FROM '.table('audit').' WHERE action IN (?,?,?) LIMIT 1',
            ['license.software.plan_switch.invoice.setup','license.software.plan_switch.bind_invoice',
                'license.software.plan_switch.bind_sandbox']);
    }
    return (bool)one('SELECT id FROM '.table('audit')." WHERE action LIKE ? ESCAPE '!' AND action<>? LIMIT 1",
        ['license.software.plan!_switch.%','license.software.plan_switch.setup.begin']);
}

/** False only for a genuinely unused optional journal. Never enroll against a partial restore. */
function software_plan_switch_checkout_ready():bool{
    $error='Review plan switch storage before enrolling.';
    // Read current markers independently of any settings cached before checkout.
    $keys=['software_plan_switch_version','software_plan_switch_pending',
        'software_plan_switch_invoice_version','software_plan_switch_invoice_pending'];
    $settings=array_column(all('SELECT name,value FROM '.table('settings').' WHERE name IN (?,?,?,?)',$keys),'value','name');
    foreach($keys as $key)if(setting($key)!==($settings[$key]??''))throw new RuntimeException($error);
    $journal=$settings['software_plan_switch_version']??'';
    $invoices=$settings['software_plan_switch_invoice_version']??'';
    if(($settings['software_plan_switch_pending']??'')!==''||($settings['software_plan_switch_invoice_pending']??'')!==''){
        throw new RuntimeException($error);
    }
    $prefix=config()['db']['prefix'];
    if($journal===''){
        if($invoices!==''||software_plan_switch_schema_status(db(),$prefix)!=='absent'
            ||software_plan_switch_schema_status(db(),$prefix,true)!=='absent'||software_plan_switch_recorded()){
            throw new RuntimeException($error);
        }
        return false;
    }
    if(!software_plan_switch_ready())throw new RuntimeException($error);
    if($invoices===''){
        if(software_plan_switch_schema_status(db(),$prefix,true)!=='absent'||software_plan_switch_recorded(true)){
            throw new RuntimeException($error);
        }
    }elseif(!software_plan_switch_invoice_ready())throw new RuntimeException($error);
    return true;
}

function software_plan_switch_ready(): bool {
    return setting('software_plan_switch_version')==='1'
        && (string)setting('software_plan_switch_pending')===''
        && software_commerce_ready()
        && software_plan_switch_schema_status(db(),config()['db']['prefix'])==='valid';
}

/**
 * Owner-only additive setup. Explicit confirmation is required in the owner interface.
 * Does not create quotes, select a billing policy or activate switching.
 */
function software_plan_switch_prepare(): void {
    if(db()->inTransaction())throw new LogicException('Prepare plan switches outside a transaction.');
    staff_locked(function():void{
        if(support_current())throw new RuntimeException('Leave support mode before preparing plan switches.');
        $actor=staff_owner('');
        staff_require('catalog.manage');
        if(($actor['role']??null)!=='owner')throw new RuntimeException('An active owner account is required.');
        if(!software_commerce_ready()||!catalog_ready())throw new RuntimeException('Prepare software commerce and catalog first.');
        $prefix=config()['db']['prefix'];
        $version=(string)setting('software_plan_switch_version');
        $pending=(string)setting('software_plan_switch_pending');
        $status=software_plan_switch_schema_status(db(),$prefix);
        $rows=$status==='valid'?(int)query('SELECT COUNT(*) FROM '.table('software_plan_switches'))->fetchColumn():null;
        $decision=software_plan_switch_setup_decision($version,$pending,$status,$rows);
        if($decision==='ready')return;
        if(software_plan_switch_recorded()||setting('software_plan_switch_invoice_version')!==''
            ||setting('software_plan_switch_invoice_pending')!==''||software_plan_switch_schema_status(db(),$prefix,true)!=='absent'){
            throw new RuntimeException('Restore the original plan switch records before preparing storage.');
        }
        if($pending!=='1'){
            staff_transaction(function()use($actor):void{
                save_setting('software_plan_switch_pending','1');
                license_audit((int)$actor['id'],'software.plan_switch.setup.begin','Plan switch storage preparation started');
            });
        }
        if($decision==='create')db()->exec((new PlanSwitchStore(db(),$prefix))->schema());
        if(software_plan_switch_schema_status(db(),$prefix)!=='valid'
            || (int)query('SELECT COUNT(*) FROM '.table('software_plan_switches'))->fetchColumn()!==0){
            throw new RuntimeException('Plan switch storage is incomplete or populated; preserve and review it.');
        }
        staff_transaction(function()use($actor):void{
            save_setting('software_plan_switch_version','1');
            save_setting('software_plan_switch_pending','');
            license_audit((int)$actor['id'],'software.plan_switch.setup','Plan switch storage prepared; switching not activated');
        });
    });
}

/** Invoice preparation has independent markers; existing v1 histories stay intact. */
function software_plan_switch_invoice_ready(): bool {
    return software_plan_switch_ready()
        && setting('software_plan_switch_invoice_version')==='1'
        && (string)setting('software_plan_switch_invoice_pending')===''
        && software_plan_switch_schema_status(db(),config()['db']['prefix'],true)==='valid';
}

/** Owner-only optional setup with separate confirmation. No payable invoice is created. */
function software_plan_switch_invoice_prepare(): void {
    if(db()->inTransaction())throw new LogicException('Prepare plan switch invoices outside a transaction.');
    staff_locked(function():void{
        if(support_current()||array_key_exists('support',$_GET))throw new RuntimeException('Leave support mode before preparing plan switch invoices.');
        $actor=staff_owner('');
        staff_require('catalog.manage');
        if(($actor['role']??null)!=='owner')throw new RuntimeException('An active owner account is required.');
        if(!software_plan_switch_ready())throw new RuntimeException('Prepare plan switch storage first.');
        $prefix=config()['db']['prefix'];
        $version=(string)setting('software_plan_switch_invoice_version');
        $pending=(string)setting('software_plan_switch_invoice_pending');
        $status=software_plan_switch_schema_status(db(),$prefix,true);
        $rows=$status==='valid'?(int)query('SELECT COUNT(*) FROM '.table('software_plan_switch_invoices'))->fetchColumn():null;
        $decision=software_plan_switch_setup_decision($version,$pending,$status,$rows);
        if($decision==='ready')return;
        if(software_plan_switch_recorded(true))throw new RuntimeException('Restore the original held invoice records before preparing storage.');
        if($pending!=='1'){
            staff_transaction(function()use($actor):void{
                save_setting('software_plan_switch_invoice_pending','1');
                license_audit((int)$actor['id'],'software.plan_switch.invoice.setup.begin','Held invoice storage preparation started');
            });
        }
        if($decision==='create')db()->exec((new PlanSwitchStore(db(),$prefix))->invoiceSchema());
        if(software_plan_switch_schema_status(db(),$prefix,true)!=='valid'
            || (int)query('SELECT COUNT(*) FROM '.table('software_plan_switch_invoices'))->fetchColumn()!==0){
            throw new RuntimeException('Held invoice storage is incomplete or populated; preserve and review it.');
        }
        staff_transaction(function()use($actor):void{
            save_setting('software_plan_switch_invoice_version','1');
            save_setting('software_plan_switch_invoice_pending','');
            license_audit((int)$actor['id'],'software.plan_switch.invoice.setup','Held invoice storage prepared; payment not activated');
        });
    });
}

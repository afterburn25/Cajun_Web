<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

require_once CWP_CODE_ROOT.'/database/migrations/software_commerce_migrate.php';
require_once CWP_CODE_ROOT.'/database/schema/software_plan_switch_validate.php';
require_once CWP_CODE_ROOT.'/includes/foundation/software/PlanSwitchStore.php';

use CajunWebPro\Foundation\Software\PlanSwitchStore;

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

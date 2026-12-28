<?php
/** Extra paid-status checks on the disposable, current-clock Linux checkout. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'||PHP_OS_FAMILY!=='Linux'||getenv('CWP_TEST_HOSTING_CHECKOUT')!=='1'||getenv('CWP_TEST_DATABASE')!=='cwp_test')exit(2);
require __DIR__.'/hosting_checkout_native.php';
if(!$report['passed']||count($checks)!==85||config()['db']['prefix']!=='hcc_')exit(1);
$checks=[];
hcc_client();
$readStatus=static fn()=>hosting_payment_projection(hcc_id(30),1);
$before=hcc_state();
hcc_ok('Retained paid association is pending without provider activity',$readStatus()['payment_stage']==='paid_setup_pending');
$linkRow=one('SELECT * FROM '.table('hosting_order_links').' WHERE id=?',[hcc_id(70)]);
$orderRow=one('SELECT * FROM '.table('service_orders').' WHERE id=?',[hcc_id(70)]);
$originRow=one('SELECT * FROM '.table('audit').' WHERE action=? AND detail=?',['hosting_records.order_linked',hosting_order_links_audit_detail($linkRow)]);
if(!$orderRow||!$originRow)exit(1);
foreach([
    ['service_orders','journal_sha256',$orderRow,str_repeat('0',64)],
    ['hosting_order_links','binding_sha256',$linkRow,str_repeat('0',64)],
    ['audit','detail',$originRow,'Missing original association'],
] as [$target,$field,$savedRow,$invalid]){
    $update='UPDATE '.table($target).' SET '.$field.'=? WHERE id=?';
    query($update,[$invalid,$savedRow['id']]);
    try{
        $damaged=hcc_state();
        hcc_deny('Paid status rejects inconsistent '.$target,$readStatus);
        hcc_ok('Projection preserves damaged '.$target,$damaged===hcc_state());
    }finally{
        query($update,[$savedRow[$field],$savedRow['id']]);
    }
}
hcc_ok('Restored checkout stays pending without new commercial activity',$readStatus()['payment_stage']==='paid_setup_pending'&&hcc_state()===$before&&$calls===1);
if(count($checks)!==8)exit(1);
file_put_contents($qa.'/hosting-status-integrity.json',json_encode(['passed'=>true,'checks'=>$checks],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT));

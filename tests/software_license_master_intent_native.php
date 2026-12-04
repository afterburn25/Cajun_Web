<?php
/** Native one-use internal-master issuance boundary; disposable MariaDB only. */
declare(strict_types=1);
require_once __DIR__.'/current_owner_authority.php';
if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test')exit(2);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require __DIR__.'/../site/database/schema/base.php';
$GLOBALS['cwp_config']=require __DIR__.'/../test-runtime/config-fixture.php';
$GLOBALS['cwp_config']['db']['prefix']='slwi_';
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'GET'];
start_session();$checks=0;
function lwi_ok(bool $pass,string $name):void{global $checks;if(!$pass)throw new RuntimeException($name);$checks++;echo 'PASS '.$name.PHP_EOL;}
function lwi_deny(callable $work,string $name):void{try{$work();}catch(RuntimeException|InvalidArgumentException){lwi_ok(true,$name);return;}lwi_ok(false,$name);}
function lwi_issue(string $token,string $password,bool $forceRollback=false):array{
    $claim=software_license_master_intent_claim($token);
    if($claim['state']==='consumed')return ['created'=>false,'id'=>(int)$claim['license_id'],'replay'=>true];
    $intent=$claim['intent'];$review=$intent['review'];
    try{
        $issued=staff_locked(function()use($review,$intent,$password,$forceRollback):array{
            staff_require('staff.manage');
            if(db()->inTransaction())throw new LogicException('Master license issuance owns its transaction.');
            db()->beginTransaction();
            try{
                $existing=software_license_master_existing_id($review);
                if($existing!==null){db()->commit();return ['created'=>false,'id'=>$existing];}
                $current=software_license_master_review((int)$review['customer']['id'],(string)$review['product']['sku'],
                    (string)$review['license']['licensee'],(string)$review['purpose']);
                if(!hash_equals((string)$intent['review_hash'],software_license_master_review_hash($current))){
                    throw new RuntimeException('Master review changed.');
                }
                $result=software_grant_create((int)$current['customer']['id'],(string)$current['product']['sku'],
                    SoftwareLicensePolicy::MASTER,(string)$current['license']['licensee'],null,null,1,null,null,
                    (string)$current['purpose'],false,$current['policy'],$password);
                if($forceRollback)throw new RuntimeException('Synthetic post-insert rollback.');
                db()->commit();return ['created'=>true,'id'=>(int)$result['id'],'key'=>(string)$result['key']];
            }catch(Throwable $error){if(db()->inTransaction())db()->rollBack();throw $error;}
        });
    }catch(Throwable $error){software_license_master_intent_release($token);throw $error;}
    software_license_master_intent_record($token,(int)$issued['id']);return $issued+['replay'=>false];
}
try{
    foreach(schema_statements('slwi_') as $sql)db()->exec($sql);
    foreach(default_settings() as $key=>$value)save_setting($key,$value);
    foreach(['studio_schema_version'=>'2','catalog_schema_version'=>'1','license_schema_version'=>'3','license_invoice_cutover'=>'0','invoice_ledger_schema_version'=>'1'] as $key=>$value)save_setting($key,$value);
    $now=gmdate('Y-m-d H:i:s');$password='Synthetic master intent owner';
    query('INSERT INTO '.table('users').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
        ['Owner','master-intent@example.invalid',password_hash($password,PASSWORD_DEFAULT),str_repeat('f',32),$now]);
    staff_seed_owner(1);$_SESSION=['uid'=>1,'auth_version'=>str_repeat('f',32),'login_at'=>time(),'last_activity'=>time()];
    query('INSERT INTO '.table('studio_clients').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
        ['Internal Reference','master-reference@example.invalid','disabled',str_repeat('e',32),$now]);
    require_once CWP_CODE_ROOT.'/database/migrations/software_commerce_migrate.php';
    require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
    require_once CWP_CODE_ROOT.'/app/licenses/software_license_wizard.php';
    software_commerce_prepare($password);
    query('INSERT INTO '.table('catalog_products').' (sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        ['SOFTWARE-MASTER-INTENT','Master Intent Fixture','software','draft','year','USD',12000,0,null,'','','','',0,1,$now,$now]);
    $productId=(int)db()->lastInsertId();
    software_product_policy_save($productId,0,'master-intent','',12,2,$password);
    $review=software_license_master_review(1,'SOFTWARE-MASTER-INTENT','Internal QA','Controlled staging release validation');

    $rollback=software_license_master_intent_store($review);
    lwi_deny(fn()=>lwi_issue($rollback['token'],$password,true),'Post-insert failure rolls back the new master grant');
    lwi_ok((int)query('SELECT COUNT(*) FROM '.table('website_licenses')." WHERE product_id='SOFTWARE-MASTER-INTENT'")->fetchColumn()===0
        &&software_license_master_intent_current()['status']==='open','Rollback preserves zero rows and reopens the unchanged intent');

    lwi_deny(fn()=>cwp_test_owner_revoked(fn()=>lwi_issue($rollback['token'],$password)),
        'Revoked owner cannot consume the open master intent');
    lwi_ok((int)query('SELECT COUNT(*) FROM '.table('website_licenses')." WHERE product_id='SOFTWARE-MASTER-INTENT'")->fetchColumn()===0
        &&software_license_master_intent_current()['status']==='open','Owner refusal preserves stored state and retry intent');

    $issued=lwi_issue($rollback['token'],$password);
    lwi_ok($issued['created']&&is_string($issued['key'])&&$issued['key']!=='','First exact intent creates one displayable key');
    $receipt=$_SESSION[SOFTWARE_LICENSE_MASTER_RECEIPTS_SESSION][$rollback['token']]??null;
    lwi_ok(is_array($receipt)&&($receipt['license_id']??0)===$issued['id']&&!array_key_exists('key',$receipt),
        'Consumed receipt retains the license id without retaining the one-time key');
    $replay=lwi_issue($rollback['token'],$password);
    lwi_ok(!$replay['created']&&$replay['replay']&&$replay['id']===$issued['id']
        &&(int)query('SELECT COUNT(*) FROM '.table('website_licenses')." WHERE product_id='SOFTWARE-MASTER-INTENT'")->fetchColumn()===1,
        'Exact token replay returns the prior id without minting another key');

    $second=software_license_master_intent_store($review);$existing=lwi_issue($second['token'],$password);
    lwi_ok(!$existing['created']&&$existing['id']===$issued['id']
        &&(int)query('SELECT COUNT(*) FROM '.table('website_licenses')." WHERE product_id='SOFTWARE-MASTER-INTENT'")->fetchColumn()===1,
        'Fresh duplicate review resolves to the durable exact tuple without another license');
    echo 'Software license master intent native: '.$checks.' checks passed'.PHP_EOL;
}finally{
    foreach(['software_entitlements','software_product_policies','software_purchases','software_assets','software_activation_events','software_subscriptions','software_subscription_receipts','software_payment_attempts','software_payment_reversals','software_payment_disputes','software_delivery_outbox','software_upload_requests'] as $name){
        try{db()->exec('DROP TABLE IF EXISTS '.table($name));}catch(Throwable){}
    }
    foreach(array_reverse(array_keys(schema_statements('slwi_'))) as $name){try{db()->exec('DROP TABLE IF EXISTS '.table($name));}catch(Throwable){}}
}

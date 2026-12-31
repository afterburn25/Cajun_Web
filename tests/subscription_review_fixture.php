<?php
/** CLI-only fixture for a fresh, disposable loopback database. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_product_model_test'||getenv('CWP_TEST_HOST')!=='127.0.0.1'
    ||getenv('CWP_TEST_USER')!=='cwp_test'||!ctype_digit((string)getenv('CWP_TEST_PORT')))exit(2);
define('CWP_BOOT',true);
require __DIR__.'/site/includes/bootstrap.php';
require CWP_CODE_ROOT.'/database/schema/base.php';
require CWP_CODE_ROOT.'/database/schema/software_commerce_schema.php';
$cfg=require __DIR__.'/fixture.php';
if($cfg['db']['name']!==getenv('CWP_TEST_DATABASE')||$cfg['db']['host']!=='127.0.0.1'
    ||$cfg['db']['user']!=='cwp_test'||$cfg['db']['pass']!==getenv('CWP_TEST_PASSWORD')
    ||(int)$cfg['db']['port']!==(int)getenv('CWP_TEST_PORT')||$cfg['site_url']!=='http://127.0.0.1:8091/existing'
    ||file_exists(__DIR__.'/site/config.php'))exit(2);
$port=$argv[1]??'';
if(!preg_match('/^[1-9][0-9]{3,4}$/D',$port)||(int)$port<1024||(int)$port>65535||$port==='8091')exit(2);
$cfg['storage']=__DIR__.'/private';
$cfg['site_url']='http://127.0.0.1:'.$port.'/existing';
$prefix='srq_'.bin2hex(random_bytes(6)).'_';
$cfg['db']['prefix']=$prefix;$GLOBALS['cwp_config']=$cfg;
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:'.$port,'SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'GET'];
start_session();
if(db()->query('SELECT DATABASE()')->fetchColumn()!==getenv('CWP_TEST_DATABASE')
    ||all('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen($prefix),$prefix]))exit(2);
foreach(schema_statements($prefix)+software_commerce_schema($prefix) as $sql)db()->exec($sql);
foreach(default_settings() as $k=>$v)save_setting($k,$v);
foreach(['studio_schema_version'=>'2','catalog_schema_version'=>'1','license_schema_version'=>'3',
    'license_invoice_cutover'=>'0','invoice_ledger_schema_version'=>'1','software_commerce_version'=>'4','software_commerce_pending'=>''] as $k=>$v)save_setting($k,$v);
$now=gmdate('Y-m-d H:i:s');
foreach(['owner','assistant'] as $role){
    query('INSERT INTO '.table('users').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
        [$role,$role.'@example.invalid',password_hash('Synthetic review only',PASSWORD_DEFAULT),bin2hex(random_bytes(16)),$now]);
}
staff_seed_owner(1);
query('INSERT INTO '.table('staff_profiles').' (user_id,role,enabled,permissions) VALUES (?,?,?,?)',
    [2,'administrator',1,json_encode(['clients.manage','payments.manage','catalog.manage'])]);
query('INSERT INTO '.table('studio_clients').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
    ['Testing client','review-client@example.invalid',password_hash('Synthetic review only',PASSWORD_DEFAULT),str_repeat('c',32),$now]);
query('INSERT INTO '.table('studio_jobs').' (client_id,title,summary,stage,milestones,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
    [1,'Subscription review','','care','',$now,$now]);
for($n=1;$n<=35;$n++){
    $id=5000+$n;
    query('INSERT INTO '.table('studio_invoices').' (id,job_id,reference,title,amount_cents,currency,instructions,created_at) VALUES (?,?,?,?,?,?,?,?)',
        [$id,1,'REVIEW-'.$n,'Review fixture',1200,'USD','',$now]);
    query('INSERT INTO '.table('software_orders').' (client_id,invoice_id,product_id,sku,quantity,domain,request_key,request_hash,snapshot,billing_term,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [1,$id,1,'REVIEW-PLAN',1,'site'.$n.'.example.com',hash('sha256','review'.$n),hash('sha256','data'.$n),'{}','month',$now]);
    query('INSERT INTO '.table('software_subscriptions').' (invoice_id,client_id,gateway_subscription_id,gateway_account_sha256,interval_months,amount_cents,status,billing_access_hold,consented_at,created_at) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$id,1,$n===34?null:(string)(99100000+$n),$n===33?hash('sha256','bound'):null,1,1200,$n===35?'active':'payment_failed',$n===32?1:0,$now,$now]);
}
foreach([5035=>5035,5032=>5031] as $subscription=>$invoice){
    query('INSERT INTO '.table('software_subscription_receipts').' (subscription_invoice_id,gateway_transaction_id,invoice_id,created_at) VALUES (?,?,?,?)',
        [$subscription,(string)(77000000+$invoice),$invoice,$now]);
}
$otherPassword=stream_get_contents(STDIN,33);
if(!is_string($otherPassword)||!preg_match('/^[0-9a-f]{32}$/D',$otherPassword))exit(2);
query('INSERT INTO '.table('studio_clients').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
    ['Other','foreign@example.invalid',password_hash($otherPassword,PASSWORD_DEFAULT),str_repeat('d',32),$now]);
for($n=1;$n<=103;$n++){
    query('INSERT INTO '.table('website_licenses').' (license_key,customer_id,product_id,is_master,created_at,updated_at) VALUES (?,?,?,?,?,?)',
        ['fixture-'.$n,$n===102?2:1,($n===1||$n>=101)?'HISTORY':'OTHER',$n===103?1:0,$now,$now]);
    query('INSERT INTO '.table('software_entitlements').' (license_id,license_type,licensee,created_at) VALUES (?,?,?,?)',
        [$n,$n===103?'master':'standard',sprintf('History fixture %03d',$n),$now]);
    if($n!==101)query('INSERT INTO '.table('license_domains').' (license_id,domain,registered_at) VALUES (?,?,?)',
        [$n,'history'.$n.'.example.com',$now]);
}
$file=$cfg['storage'].'/original.zip';
for($n=1;$n<=252;$n++){
    query('INSERT INTO '.table('software_assets').' (sku,version,title,file_path,sha256,byte_size,is_published,released_at,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
        ['HISTORY','1.0.'.$n,'Archive '.$n,'original.zip',hash_file('sha256',$file),filesize($file),$n===252?0:1,$now,$now]);
}
// Synthetic private catalog estimates only. Never use fixture amounts for customer offers.
require_once CWP_CODE_ROOT.'/database/schema/software_product_model_schema.php';
foreach(software_product_model_schema($prefix) as $sql)db()->exec($sql);
save_setting('software_product_model_version','2');
save_setting('software_product_model_pending','');
for($n=1;$n<=101;$n++){
    query('INSERT INTO '.table('software_product_groups').' (group_key,name,description,created_by,updated_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
        ['private-'.$n,$n===1?'Studio archive':'Studio collection '.$n,'',1,1,$now,$now]);
}
foreach(['Starter','Professional'] as $edition){
    query('INSERT INTO '.table('software_product_editions').' (group_id,edition_key,name,description,created_at,updated_at) VALUES (?,?,?,?,?,?)',
        [1,strtolower($edition),$edition,'',$now,$now]);
    $eid=(int)db()->lastInsertId();
    foreach(['once','month','year'] as $sort=>$term){
        $sku=strtoupper('SOFTWARE-ARCHIVE-'.$edition.'-'.$term);
        query('INSERT INTO '.table('catalog_products').' (sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$sku,'Private '.$edition,'software','draft',$term,'USD',[$edition==='Starter'?2000:3000,200,2000][$sort],
             $term==='once'?525:($edition==='Professional'&&$term==='year'?100:0),null,'','','','',0,1,$now,$now]);
        query('INSERT INTO '.table('software_product_offers').' (edition_id,product_id,billing_term,enabled,sort_order,created_at,updated_at) VALUES (?,?,?,?,?,?,?)',
            [$eid,(int)db()->lastInsertId(),$term,1,$sort,$now,$now]);
    }
}
// Retain an interrupted payment with no invoice in the isolated owner inbox.
require_once CWP_CODE_ROOT.'/includes/foundation/software/PlanSwitchStore.php';
$store=new \CajunWebPro\Foundation\Software\PlanSwitchStore(db(),$prefix);
db()->exec($store->schema());
db()->exec($store->invoiceSchema());
save_setting('software_plan_switch_version','1');
save_setting('software_plan_switch_invoice_version','1');
$sample=static fn(string $id)=>\CajunWebPro\Foundation\Software\PlanSwitch::quote($id,2,
    ['license_id'=>102,'product_id'=>101,'sku'=>'SOFTWARE-STUDIO-MONTH','cadence'=>'month',
     'paid_through'=>'2027-02-01T00:00:00Z','perpetual'=>false],
    ['product_id'=>102,'sku'=>'SOFTWARE-STUDIO-YEAR','cadence'=>'year','policy_revision'=>4,'amount_cents'=>12900,'currency'=>'USD'],
    ['effective_at'=>'2027-01-15T00:00:00Z','overlap_until'=>'2027-02-01T00:00:00Z','proration'=>'none',
     'proration_charge_cents'=>0,'credit_cents'=>0,'policy_hash'=>hash('sha256','synthetic review'),'retain_source_access'=>true],
    'owner:1','2027-01-01T00:00:00Z');
db()->beginTransaction();
// Retained portal decisions, plus one internal decision with a mismatched audit hash.
foreach(range(1,7) as $i){
    $decision=$sample('decision-review-0'.$i);
    $store->create($decision);
    $choice=$i===2?'decline':'accept';
    $decision->$choice(2,$decision->quoteHash(),'2027-01-02T00:00:00Z');
    $store->append(1,$decision);
    query('INSERT INTO '.table('audit').' (user_id,action,detail,created_at) VALUES (?,?,?,?)',
        [2,'license.software.plan_switch.portal_'.$choice,$decision->id.' '.($i===7?str_repeat('b',64):$decision->quoteHash()),'2027-01-02 00:00:00']);
    if($i===3){
        $decision->cancel('owner:1','2027-01-03T00:00:00Z');
        $store->append(2,$decision);
    }
}
$store->create($sample('review-unanswered-01'));
$change=$sample('review-interrupted-01');
$store->create($change);
$change->accept(2,$change->quoteHash(),'2027-01-02T00:00:00Z');
$store->append(1,$change);
$change->beginPayment('gateway:synthetic','2027-01-03T00:00:00Z');
$store->append(2,$change);
$change->recordPayment('unknown',hash('sha256','synthetic uncertainty'),'gateway:synthetic','2027-01-04T00:00:00Z');
$store->append(3,$change);
// Use the actual journal and invoice writer. No payment gateway, clock or live catalog required.
foreach(['year'=>'2020','month'=>'2099','once'=>'2099'] as $cadence=>$year){
    $license=['year'=>103,'month'=>104,'once'=>105][$cadence];
    $hold=\CajunWebPro\Foundation\Software\PlanSwitch::quote('schedule-'.$cadence,2,
        ['license_id'=>$license,'product_id'=>101,'sku'=>'SOFTWARE-STUDIO','cadence'=>$cadence==='year'?'once':'year',
         'paid_through'=>$cadence==='year'?null:'2099-01-20T12:30:00Z','perpetual'=>$cadence==='year'],
        ['product_id'=>$license,'sku'=>'SOFTWARE-STUDIO-'.strtoupper($cadence),'cadence'=>$cadence,
         'policy_revision'=>4,'amount_cents'=>12900,'currency'=>'USD'],
        ['effective_at'=>$year.'-01-15T00:00:00Z','overlap_until'=>$cadence==='year'?null:'2099-02-02T14:45:00Z','proration'=>'none',
         'proration_charge_cents'=>0,'credit_cents'=>0,'policy_hash'=>hash('sha256','schedule'),'retain_source_access'=>$cadence!=='once'],
        'owner:1','2020-01-01T00:00:00Z');
    $store->create($hold);
    $hold->accept(2,$hold->quoteHash(),'2020-01-02T00:00:00Z');
    $store->append(1,$hold);
    $hold->reservePayment(hash('sha256','review-'.$cadence),'owner:1','2020-01-03T00:00:00Z');
    $store->append(2,$hold);
    $attempt=$hold->paymentReservation()['attempt_id'];
    $hold->claimPaymentDispatch($attempt,'owner:1','2020-01-03T00:00:01Z');
    $store->append(3,$hold);
    $hold->holdPaymentBilling($attempt,'owner:1','2020-01-03T00:00:02Z');
    $store->append(4,$hold);
    $hold->bindHeldInvoice($attempt,'owner:1','2020-01-03T00:00:03Z');
    $store->append(5,$hold);
}
db()->commit();
$out=fopen(__DIR__.'/site/config.php','xb');
fwrite($out,'<?php return '.var_export($cfg,true).';');
fclose($out);

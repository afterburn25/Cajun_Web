<?php
/** Set up only the dedicated, empty browser namespace in a disposable site copy. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test'||getenv('CWP_TEST_HOST')!=='127.0.0.1'
    ||getenv('CWP_TEST_USER')!=='cwp_test'||!ctype_digit((string)getenv('CWP_TEST_PORT')))exit(2);
define('CWP_BOOT',true);
require __DIR__.'/site/includes/bootstrap.php';
require CWP_CODE_ROOT.'/database/schema/base.php';
$cfg=require __DIR__.'/fixture.php';
if($cfg['db']['name']!=='cwp_test'||$cfg['db']['host']!=='127.0.0.1'
    ||$cfg['db']['user']!=='cwp_test'||(int)$cfg['db']['port']!==(int)getenv('CWP_TEST_PORT')
    ||$cfg['site_url']!=='http://127.0.0.1:8091/existing'||file_exists(__DIR__.'/site/config.php'))exit(2);
$prefix='obligationci_';$cfg['db']['prefix']=$prefix;$GLOBALS['cwp_config']=$cfg;
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'GET'];
start_session();
if(all('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen($prefix),$prefix]))exit(2);
foreach(schema_statements($prefix) as $sql)db()->exec($sql);
foreach(default_settings() as $k=>$v)save_setting($k,$v);
foreach(['studio_schema_version'=>'2','catalog_schema_version'=>'1'] as $k=>$v)save_setting($k,$v);
query('INSERT INTO '.table('users').' (name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?)',
    ['Synthetic catalog owner','obligation-owner@example.invalid',password_hash('Synthetic setup only',PASSWORD_DEFAULT),bin2hex(random_bytes(16)),gmdate('Y-m-d H:i:s')]);
staff_seed_owner(1);
require_once CWP_CODE_ROOT.'/app/billing/software_orders.php';
save_setting('license_schema_version','3');
save_setting('license_invoice_cutover','0');
save_setting('invoice_ledger_schema_version','1');
$_SESSION=['uid'=>1,'auth_version'=>one('SELECT auth_version FROM '.table('users').' WHERE id=1')['auth_version'],'login_at'=>time(),'last_activity'=>time()];
software_commerce_prepare('');
foreach([1,2] as $id){
    query('INSERT INTO '.table('studio_clients').' (id,name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?,?)',
        [$id,'Synthetic decision client '.$id,'ps-decision-'.$id.'@example.invalid',password_hash('Synthetic test only',PASSWORD_DEFAULT),str_repeat((string)($id+2),32),gmdate('Y-m-d H:i:s')]);
}
$products=[];
foreach([['SOFTWARE-PS-SOURCE','once',1000],['SOFTWARE-PS-TARGET','month',2000]] as [$sku,$term,$price]){
    query('INSERT INTO '.table('catalog_products').' (sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$sku,$sku,'software','published',$term,'USD',$price,0,null,'','Synthetic offer','','Synthetic terms',0,1,gmdate('Y-m-d H:i:s'),gmdate('Y-m-d H:i:s')]);
    $products[]=(int)db()->lastInsertId();
}
query('INSERT INTO '.table('software_product_policies').' (product_id,module_key,dependencies,update_months,max_installations,revision,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?)',
    [$products[1],'','[]',0,2,1,1,gmdate('Y-m-d H:i:s')]);
query('INSERT INTO '.table('software_product_policies').' (product_id,module_key,dependencies,update_months,max_installations,revision,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?)',
    [$products[0],'','[]',0,2,1,1,gmdate('Y-m-d H:i:s')]);
$make=static function(int $id,int $product,bool $subscribe,string $name):int{
    $client=one('SELECT * FROM '.table('studio_clients').' WHERE id=?',[$id]);
    $_SESSION=['client_id'=>$id,'client_auth'=>$client['auth_version'],'client_last'=>time(),'client_login'=>time()];
    $invoice=software_order_place($client,$product,1,1,$name.'.example',hash('sha256',$name),$subscribe,1);
    query('UPDATE '.table('studio_invoices').' SET reference=? WHERE id=?',[$name,$invoice]);
    return $invoice;
};
$single=$make(1,$products[0],false,'buyer-single');
$monthly=$make(1,$products[1],true,'buyer-recurring');
$private=$make(2,$products[0],false,'unrelated-invoice');
query('INSERT INTO '.table('software_subscription_receipts').' (subscription_invoice_id,gateway_transaction_id,invoice_id,created_at) VALUES (?,?,?,?)',[$monthly,'900001231',$private,gmdate('Y-m-d H:i:s')]);

require_once CWP_CODE_ROOT.'/app/billing/payments.php';
save_setting('payments_schema_version','2');
save_setting('software_gateway_mode','sandbox');
$_SERVER['DOCUMENT_ROOT']=CWP_ROOT;
$sandboxCredentials=['api_login_id'=>'synthetic_ps_sandbox','transaction_key'=>'1234567890abcdef',
    'signature_key'=>str_repeat('a',128),'public_client_key'=>'synthetic-public'];
$sealed=payments_seal('sandbox',$sandboxCredentials);
query('INSERT INTO '.table('payment_gateways').' (environment,credentials,revision,validation,updated_at) VALUES (?,?,?,?,?)',
    ['sandbox',$sealed,1,'authenticated',gmdate('Y-m-d H:i:s')]);

$out=fopen(__DIR__.'/site/config.php','xb');
fwrite($out,'<?php return '.var_export($cfg,true).';');
fclose($out);

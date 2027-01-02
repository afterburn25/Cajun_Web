<?php
/** Installed migration authority and recovery, disposable local database only. */
declare(strict_types=1);
if(PHP_SAPI!=='cli'||getenv('CWP_TEST_DATABASE')!=='cwp_test'||getenv('CWP_TEST_HOST')!=='127.0.0.1'
    ||getenv('CWP_TEST_USER')!=='cwp_test'||!ctype_digit((string)getenv('CWP_TEST_PORT')))exit(2);
define('CWP_BOOT',true);
require __DIR__.'/../site/includes/bootstrap.php';
require CWP_CODE_ROOT.'/database/schema/base.php';
require_once CWP_CODE_ROOT.'/database/migrations/software_plan_switch_migrate.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
require_once __DIR__.'/current_owner_authority.php';
require_once CWP_CODE_ROOT.'/app/billing/authorize_net_contract.php';

use CajunWebPro\Foundation\Software\PlanSwitch;
use CajunWebPro\Foundation\Software\PlanSwitchStore;

$cfg=require __DIR__.'/../test-runtime/config-fixture.php';
if($cfg['db']['name']!=='cwp_test'||$cfg['db']['host']!=='127.0.0.1'
    ||$cfg['db']['user']!=='cwp_test'||(int)$cfg['db']['port']!==(int)getenv('CWP_TEST_PORT'))exit(2);
$prefix='pssetupci_';$cfg['db']['prefix']=$prefix;$GLOBALS['cwp_config']=$cfg;
$_SERVER+=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'127.0.0.1:8091','SCRIPT_NAME'=>'/index.php','REQUEST_METHOD'=>'GET'];
start_session();
$checks=0;
function pss_ok(string $name,bool $ok):void{
    global $checks;if(!$ok)throw new RuntimeException('FAIL '.$name);
    $checks++;echo 'PASS '.$name.PHP_EOL;
}
function pss_session(int $id):void{
    $_SESSION=['uid'=>$id,'auth_version'=>str_repeat((string)$id,32),'login_at'=>time(),'last_activity'=>time()];
    $_GET=[];
}
function pss_refuse(string $name,callable $work,string $message):void{
    $before=cwp_test_authority_snapshot();$error=null;
    try{$work();}catch(Throwable $e){$error=$e;}
    pss_ok($name,$error instanceof RuntimeException||$error instanceof InvalidArgumentException);
    pss_ok($name.' exact refusal and retained state',$error->getMessage()===$message
        && !db()->inTransaction() && cwp_test_authority_snapshot()===$before);
}
$existing=all('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen($prefix),$prefix]);
if($existing!==[])throw new RuntimeException('Synthetic setup namespace must start absent.');
try{
    foreach(schema_statements($prefix) as $sql)db()->exec($sql);
    foreach(default_settings() as $k=>$v)save_setting($k,$v);
    foreach(['studio_schema_version'=>'2','catalog_schema_version'=>'1','license_schema_version'=>'3','license_invoice_cutover'=>'0','invoice_ledger_schema_version'=>'1'] as $k=>$v)save_setting($k,$v);
    foreach([1,2] as $id){
        query('INSERT INTO '.table('users').' (id,name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?,?)',
            [$id,'Synthetic setup actor '.$id,'ps-setup-'.$id.'@example.invalid',password_hash('Synthetic setup only',PASSWORD_DEFAULT),str_repeat((string)$id,32),gmdate('Y-m-d H:i:s')]);
    }
    staff_seed_owner(1);
    query('INSERT INTO '.table('staff_profiles')." (user_id,role,enabled,permissions) VALUES (2,'administrator',1,?)",
        [json_encode(['catalog.manage','clients.manage'],JSON_THROW_ON_ERROR)]);
    pss_session(1);
    software_commerce_prepare('');
    pss_ok('Fresh plan-switch setup is optional and not ready',!software_plan_switch_ready());
    pss_ok('An untouched optional setup permits ordinary subscription checks',!software_plan_switch_checkout_ready());
    $reviewStorage='Review plan switch storage before enrolling.';
    save_setting('software_plan_switch_invoice_pending','1');
    pss_refuse('Unfinished invoice storage cannot masquerade as unused',fn()=>software_plan_switch_checkout_ready(),$reviewStorage);
    save_setting('software_plan_switch_invoice_pending','');
    pss_session(2);
    pss_refuse('Catalog administrator cannot prepare plan-switch storage',fn()=>software_plan_switch_prepare(),
        'Your account does not have access to this action.');
    pss_session(1);
    $revoked=false;
    try{cwp_test_owner_revoked(fn()=>software_plan_switch_prepare());}catch(RuntimeException $e){$revoked=true;}
    pss_ok('Revoked owner refusal preserves schema and records',$revoked);
    $store=new PlanSwitchStore(db(),$prefix);
    db()->exec($store->schema());
    pss_refuse('Unmarked journal blocks recurring admission',fn()=>software_plan_switch_checkout_ready(),$reviewStorage);
    pss_refuse('Unmarked existing storage is not adopted',fn()=>software_plan_switch_prepare(),
        'Unrecognized or populated plan switch storage; preserve and review it.');
    save_setting('software_plan_switch_pending','1');
    software_plan_switch_prepare();
    pss_ok('Interrupted empty storage resumes with exact ready markers',software_plan_switch_ready()
        && setting('software_plan_switch_version')==='1' && setting('software_plan_switch_pending')==='');
    $audit=(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.setup'])->fetchColumn();
    pss_ok('Successful preparation has one completion audit',$audit===1);
    $before=cwp_test_authority_snapshot();
    software_plan_switch_prepare();
    pss_ok('Repeated owner preparation is a no-op',cwp_test_authority_snapshot()===$before);
    db()->exec('ALTER TABLE '.table('software_plan_switches').' ADD COLUMN unexpected INT NULL');
    pss_ok('Drifted schema is not ready',!software_plan_switch_ready());
    pss_refuse('Established drifted storage is preserved',fn()=>software_plan_switch_prepare(),
        'Established plan switch storage is inconsistent; preserve and review it.');
    db()->exec('ALTER TABLE '.table('software_plan_switches').' DROP COLUMN unexpected');
    pss_ok('Restored schema returns to ready',software_plan_switch_ready());
    // Exercise a separate fresh setup after deleting only this empty synthetic table.
    db()->exec('DROP TABLE '.table('software_plan_switches'));
    save_setting('software_plan_switch_version','');save_setting('software_plan_switch_pending','');
    pss_refuse('Retained setup audit alone blocks enrollment',fn()=>software_plan_switch_checkout_ready(),$reviewStorage);
    pss_refuse('Completed journal cannot be silently recreated',fn()=>software_plan_switch_prepare(),
        'Restore the original plan switch records before preparing storage.');
    // Isolate the fresh-install scenario from the earlier synthetic completion.
    // Keep its original row and restore its exact action before checking both audits.
    $originalAction='license.software.plan_switch.setup';
    $previousAudit=one('SELECT * FROM '.table('audit').' WHERE action=?',[$originalAction]);
    query('UPDATE '.table('audit').' SET action=? WHERE id=?',['fixture.prior_setup',$previousAudit['id']]);
    try{software_plan_switch_prepare();}
    finally{query('UPDATE '.table('audit').' SET action=? WHERE id=?',[$originalAction,$previousAudit['id']]);}
    pss_ok('Original synthetic completion retained',one('SELECT * FROM '.table('audit').' WHERE id=?',[$previousAudit['id']])===$previousAudit);
    pss_ok('Fresh owner preparation creates exact storage and clears pending marker',software_plan_switch_ready());
    pss_ok('Fresh owner preparation records begin and completion',
        (int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.setup.begin'])->fetchColumn()===1
        &&(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.setup'])->fetchColumn()===2);
    require_once CWP_CODE_ROOT.'/app/licenses/software_plan_switch_client.php';
    foreach([1,2] as $id){
        query('INSERT INTO '.table('studio_clients').' (id,name,email,password_hash,auth_version,created_at) VALUES (?,?,?,?,?,?)',
            [$id,'Synthetic decision client '.$id,'ps-decision-'.$id.'@example.invalid','disabled',str_repeat((string)($id+2),32),gmdate('Y-m-d H:i:s')]);
    }
    $products=[];
    foreach([['SOFTWARE-PS-SOURCE','once',1000],['SOFTWARE-PS-TARGET','month',2000],['SOFTWARE-PS-WITHDRAW','month',2000]] as [$sku,$term,$price]){
        query('INSERT INTO '.table('catalog_products').' (sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$sku,$sku,'software','published',$term,'USD',$price,0,null,'','Synthetic offer','','Synthetic terms',0,1,gmdate('Y-m-d H:i:s'),gmdate('Y-m-d H:i:s')]);
        $products[]=(int)db()->lastInsertId();
    }
    foreach([$products[1],$products[2]] as $targetId){
        query('INSERT INTO '.table('software_product_policies').' (product_id,module_key,dependencies,update_months,max_installations,revision,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?)',
            [$targetId,'','[]',0,2,1,1,gmdate('Y-m-d H:i:s')]);
    }
    $key=license_create(1,'SOFTWARE-PS-SOURCE',1);
    $license=(int)one('SELECT id FROM '.table('website_licenses').' WHERE license_key=?',[$key])['id'];
    query('INSERT INTO '.table('software_entitlements').' (license_id,license_type,licensee,expires_at,updates_until,max_installations,policy_revision,issued_by,purpose,invoice_id,unit_number,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$license,'standard','Synthetic buyer',null,null,2,1,1,'',null,null,gmdate('Y-m-d H:i:s')]);
    $createQuote=static function(string $id)use($store,$products,$license):PlanSwitch{
        $q=PlanSwitch::quote($id,1,
            ['license_id'=>$license,'product_id'=>$products[0],'sku'=>'SOFTWARE-PS-SOURCE','cadence'=>'once','paid_through'=>null,'perpetual'=>true],
            ['product_id'=>$products[1],'sku'=>'SOFTWARE-PS-TARGET','cadence'=>'month','policy_revision'=>1,'amount_cents'=>2000,'currency'=>'USD'],
            ['effective_at'=>gmdate('Y-m-d\TH:i:s\Z',time()+86400),'overlap_until'=>null,'proration'=>'none','proration_charge_cents'=>0,'credit_cents'=>0,'policy_hash'=>hash('sha256','synthetic policy'),'retain_source_access'=>true],
            'owner:1',gmdate('Y-m-d\TH:i:s\Z',time()-60));
        $store->create($q);return $q;
    };
    $login=static function(int $id):void{
        $_SESSION=['client_id'=>$id,'client_auth'=>str_repeat((string)($id+2),32),'client_last'=>time(),'client_login'=>time()];$_GET=[];
    };
    $q=$createQuote('decision-0001');$hash=$q->quoteHash();
    $login(2);
    pss_refuse('Other primary client cannot decide quote',fn()=>software_plan_switch_client_decide($q->id,1,$hash,'accept'),'Plan switch quote is unavailable or has changed.');
    $login(1);$_SESSION['client_auth']=str_repeat('0',32);
    pss_refuse('Stale client session refused',fn()=>software_plan_switch_client_decide($q->id,1,$hash,'accept'),'Your client session is no longer current. Sign in again.');
    $login(1);$_SESSION['contact_id']=123;
    pss_refuse('Contact session cannot decide quote',fn()=>software_plan_switch_client_decide($q->id,1,$hash,'accept'),'Sign in as the selected primary client outside support access.');
    $login(1);
    pss_refuse('Different quote hash refused',fn()=>software_plan_switch_client_decide($q->id,1,str_repeat('0',64),'accept'),'Plan switch quote is unavailable or has changed.');
    query('UPDATE '.table('catalog_products').' SET amount_cents=2100 WHERE id=?',[$products[1]]);
    pss_refuse('Changed offer cannot be accepted',fn()=>software_plan_switch_client_decide($q->id,1,$hash,'accept'),'The target offer changed; request a new quote.');
    query('UPDATE '.table('catalog_products').' SET amount_cents=2000 WHERE id=?',[$products[1]]);
    query('UPDATE '.table('website_licenses').' SET is_active=0 WHERE id=?',[$license]);
    pss_refuse('Suspended source cannot be accepted',fn()=>software_plan_switch_client_decide($q->id,1,$hash,'accept'),'The source license changed; request a new quote.');
    query('UPDATE '.table('website_licenses').' SET is_active=1 WHERE id=?',[$license]);
    $commerceBefore=[];
    foreach(['software_orders','software_charges','software_subscriptions','software_entitlements','website_licenses'] as $name)$commerceBefore[$name]=all('SELECT * FROM '.table($name));
    pss_ok('Exact primary client acceptance persists revision two',software_plan_switch_client_decide($q->id,1,$hash,'accept')===2);
    $accepted=$store->load($q->id,1);
    pss_ok('Stored acceptance binds exact client and quote',$accepted->state()===PlanSwitch::ACCEPTED&&$accepted->consent()['quote_hash']===$hash&&$accepted->consent()['client_id']===1);
    pss_refuse('Repeated decision cannot overwrite consent',fn()=>software_plan_switch_client_decide($q->id,1,$hash,'decline'),'Plan switch quote is unavailable or has changed.');
    $q2=$createQuote('decision-0002');
    pss_ok('Exact primary client decline persists terminal state',software_plan_switch_client_decide($q2->id,1,$q2->quoteHash(),'decline')===2&&$store->load($q2->id,1)->state()===PlanSwitch::DECLINED);
    $commerceAfter=[];foreach(array_keys($commerceBefore) as $name)$commerceAfter[$name]=all('SELECT * FROM '.table($name));
    pss_ok('Client decisions change no invoices, charges, subscriptions or licenses',$commerceAfter===$commerceBefore);
    require_once CWP_CODE_ROOT.'/app/licenses/software_plan_switch_owner.php';
    pss_session(1);
    $editTarget=['sku'=>'SOFTWARE-PS-TARGET','title'=>'Synthetic offer','family'=>'software','status'=>'published',
        'term'=>'month','currency'=>'USD','amount'=>'20.00','setup'=>'0.00','cost'=>'','summary'=>'Synthetic offer',
        'terms'=>'Synthetic terms','sort_order'=>'0','provider_ref'=>'','features'=>''];
    $saveTarget=static fn(array $change)=>catalog_save($products[1],1,array_replace($editTarget,$change));
    $preserve='A plan change references this product. Keep its SKU and billing term. Retire the offer to stop new sales.';
    pss_refuse('Quote-only target protects the original SKU',fn()=>$saveTarget(['sku'=>'SOFTWARE-PS-RENAMED']),$preserve);
    pss_refuse('Quote-only target protects the original billing cadence',fn()=>$saveTarget(['term'=>'year']),$preserve);
    pss_refuse('Retirement cannot conceal an identity change',fn()=>$saveTarget(['term'=>'year','status'=>'retired']),$preserve);
    $unused=catalog_save(0,0,array_replace($editTarget,['sku'=>'SOFTWARE-PS-UNUSED','status'=>'draft']));
    $editUnused=static fn()=>catalog_save($unused,1,array_replace($editTarget,
        ['sku'=>'SOFTWARE-PS-NEW-DRAFT','status'=>'draft','term'=>'year']));
    $savedQuote=one('SELECT quote_json FROM '.table('software_plan_switches').' WHERE switch_id=?',[$q->id]);
    query('UPDATE '.table('software_plan_switches').' SET quote_json=? WHERE switch_id=?',['{',$q->id]);
    pss_refuse('Unreadable switch history fails closed on a proposed rename',$editUnused,
        'Plan change records need review. Preserve software identities until the records are verified.');
    query('UPDATE '.table('software_plan_switches').' SET quote_json=? WHERE switch_id=?',[$savedQuote['quote_json'],$q->id]);
    pss_ok('A genuinely unused draft remains editable with quote storage installed',$editUnused()===$unused);
    $priorRecords=cwp_test_authority_snapshot();
    $retired=false;
    try{
        staff_locked(fn()=>staff_transaction(static function()use($products,$editTarget):void{
            catalog_save_in_transaction($products[1],1,array_replace($editTarget,['status'=>'retired']));
            if(one('SELECT status FROM '.table('catalog_products').' WHERE id=?',[$products[1]])['status']==='retired'){
                throw new RuntimeException('Rollback synthetic retirement probe.');
            }
        }));
    }catch(RuntimeException $e){$retired=$e->getMessage()==='Rollback synthetic retirement probe.';}
    pss_ok('Retirement with retained identity remains available and reversible in a transaction',
        $retired&&cwp_test_authority_snapshot()===$priorRecords);
    $policy=['effective_at'=>gmdate('Y-m-d\TH:i:s\Z',time()+86400),'overlap_until'=>null,
        'proration'=>'none','proration_charge_cents'=>0,'credit_cents'=>0,
        'policy_hash'=>hash('sha256','synthetic owner-reviewed policy'),'retain_source_access'=>true];
    $make=static fn(string $id,int $client=1,int $catalogRevision=1,int $policyRevision=1,?array $override=null):PlanSwitch=>
        software_plan_switch_owner_quote($id,$client,$license,$products[1],$catalogRevision,$policyRevision,$override??$policy);
    pss_session(2);
    pss_refuse('Catalog administrator cannot create owner quote',fn()=>$make('owner-quote-0001'),
        'Your account does not have access to this action.');
    pss_session(1);
    $revoked=false;
    try{cwp_test_owner_revoked(fn()=>$make('owner-quote-0001'));}catch(RuntimeException $e){$revoked=true;}
    pss_ok('Revoked owner cannot create quote or change records',$revoked);
    pss_refuse('Owner cannot bind license to another customer',fn()=>$make('owner-quote-0001',2),
        'Select an active software license belonging to this customer.');
    pss_refuse('Owner cannot quote stale catalog revision',fn()=>$make('owner-quote-0001',1,2),
        'This product or price changed. Reload and review the current offer.');
    pss_refuse('Owner cannot quote stale licensing revision',fn()=>$make('owner-quote-0001',1,1,2),
        'Select a current software offer with a matching licensing policy and no setup charge.');
    $bad=$policy;$bad['retain_source_access']=false;
    pss_refuse('Owner cannot surrender perpetual source rights',fn()=>$make('owner-quote-0001',1,1,1,$bad),
        'A perpetual predecessor must remain retained without a finite overlap cutoff.');
    query('UPDATE '.table('catalog_products').' SET term=? WHERE id=?',['month',$products[0]]);
    pss_refuse('Recurring predecessor requires separate paid-through binding',fn()=>$make('owner-quote-0001'),
        'Only an active perpetual or verified paid recurring software predecessor is supported.');
    query('UPDATE '.table('catalog_products').' SET term=? WHERE id=?',['once',$products[0]]);
    $owned=$make('owner-quote-0001');
    pss_ok('Owner quote binds persisted license and target price',
        $owned->state()===PlanSwitch::QUOTED&&$owned->source['license_id']===$license
        &&$owned->source['product_id']===$products[0]&&$owned->source['perpetual']===true
        &&$owned->target['product_id']===$products[1]&&$owned->target['amount_cents']===2000
        &&$owned->policy===$policy&&$owned->history()[0]['actor']==='owner:1'
        &&$store->load($owned->id,1)->quoteHash()===$owned->quoteHash());
    pss_refuse('Duplicate owner quote identity preserves original quote',fn()=>$make('owner-quote-0001'),
        'Plan switch quote identity already exists; review the retained quote.');
    $login(1);
    pss_ok('Primary customer accepts actual owner-created quote',
        software_plan_switch_client_decide($owned->id,1,$owned->quoteHash(),'accept')===2
        &&$store->load($owned->id,1)->state()===PlanSwitch::ACCEPTED);
    $commerceAfter=[];foreach(array_keys($commerceBefore) as $name)$commerceAfter[$name]=all('SELECT * FROM '.table($name));
    pss_ok('Owner quote and customer acceptance leave existing commercial records unchanged',$commerceBefore===$commerceAfter);
    pss_session(1);
    require_once CWP_CODE_ROOT.'/portal/views/software.php';
    $share=static function(string $id)use($products,$license,$policy):PlanSwitch{
        $offer=catalog_quote($products[1],1,1);
        $snapshot=software_product_policy_current_snapshot(software_product_policy($products[1]));
        $terms=$policy;
        $terms['policy_hash']=software_plan_switch_portal_digest($id,$offer,$snapshot);
        return software_plan_switch_owner_quote($id,1,$license,$products[1],1,1,$terms,true);
    };
    pss_refuse('Internal quote digest cannot opt into portal terms',
        fn()=>software_plan_switch_owner_quote('private-0001',1,$license,$products[1],1,1,$policy,true),
        'Review the current catalog terms and licensing policy before sharing the quote.');
    $private=$make('private-0001');
    query('UPDATE '.table('catalog_products').' SET terms=? WHERE id=?',['Example <script> & terms',$products[1]]);
    $unshared=$policy;
    $unshared['policy_hash']=software_plan_switch_portal_digest('no-opt-in-0001',catalog_quote($products[1],1,1),
        software_product_policy_current_snapshot(software_product_policy($products[1])));
    pss_refuse('Portal terms require explicit owner sharing',fn()=>$make('no-opt-in-0001',1,1,1,$unshared),
        'Review the current catalog terms and licensing policy before sharing the quote.');
    $public=$share('public-quote-0001');
    $decline=$share('public-quote-0002');
    $login(2);
    pss_ok('Other client cannot see the quote',software_portal_quotes(2)==='');
    $login(1);
    $html=software_portal_quotes(1);
    pss_ok('Only shared quotes render with exact price, escaped terms and confirmations',
        str_contains($html,$public->quoteHash())&&!str_contains($html,$private->id)
        &&str_contains($html,'USD 20.00')&&str_contains($html,'Example &lt;script&gt; &amp; terms')
        &&substr_count($html,'name="confirm"')===2&&substr_count($html,'name="csrf"')===2);
    $submit=static fn(PlanSwitch $quote,string $decision)=>software_plan_switch_client_decide($quote->id,1,$quote->quoteHash(),$decision,true);
    query('UPDATE '.table('website_licenses').' SET is_active=0 WHERE id=?',[$license]);
    $beforeStale=cwp_test_authority_snapshot();
    $staleQuotes=software_portal_quotes(1);
    pss_ok('Inactive source removes acceptance from every shared quote without mutating history',
        !str_contains($staleQuotes,'value="accept"')&&substr_count($staleQuotes,'value="decline"')===2
        &&substr_count($staleQuotes,'ask billing for a new quote')===2&&!str_contains($staleQuotes,$private->id)
        &&!str_contains($staleQuotes,'Your existing perpetual license stays in place.')
        &&!str_contains($staleQuotes,'Decide before')&&substr_count($staleQuotes,'>Decline quote</button>')===2
        &&$beforeStale===cwp_test_authority_snapshot());
    pss_refuse('A previously rendered accept form cannot override a suspended source',
        fn()=>$submit($public,'accept'),'The source license changed; request a new quote.');
    query('UPDATE '.table('website_licenses').' SET is_active=1 WHERE id=?',[$license]);
    pss_ok('A fresh request restores valid choices after source recovery',
        substr_count(software_portal_quotes(1),'value="accept"')===2);
    pss_refuse('Internal quote cannot be submitted from portal',fn()=>$submit($private,'accept'),
        'The terms or eligibility changed. Request a new quote.');
    query('UPDATE '.table('catalog_products').' SET terms=? WHERE id=?',['Changed terms',$products[1]]);
    pss_ok('Withdrawn terms hide pending offers',software_portal_quotes(1)==='');
    pss_refuse('Stale terms cannot be accepted even at same price',fn()=>$submit($public,'accept'),
        'The terms or eligibility changed. Request a new quote.');
    query('UPDATE '.table('catalog_products').' SET terms=? WHERE id=?',['Example <script> & terms',$products[1]]);
    pss_ok('Portal records separate accept and decline decisions',
        $submit($public,'accept')===2&&$submit($decline,'decline')===2
        &&$store->load($public->id,1)->state()===PlanSwitch::ACCEPTED
        &&$store->load($decline->id,1)->state()===PlanSwitch::DECLINED&&software_portal_quotes(1)==='');
    pss_refuse('Decision replay cannot reverse acceptance',fn()=>$submit($public,'decline'),
        'Plan switch quote is unavailable or has changed.');
    query('UPDATE '.table('catalog_products').' SET terms=? WHERE id=?',['Synthetic terms',$products[1]]);
    $commerceAfter=[];foreach(array_keys($commerceBefore) as $name)$commerceAfter[$name]=all('SELECT * FROM '.table($name));
    $receipts=software_portal_decisions(1,['software'=>1]);
    pss_ok('Exact shared decisions survive catalog changes without payment controls',
        str_contains($receipts,$public->id)&&str_contains($receipts,$decline->id)
        &&str_contains($receipts,'Quote accepted')&&str_contains($receipts,'Quote declined')
        &&!str_contains($receipts,'<form')&&!str_contains($receipts,$public->quoteHash()));
    pss_ok('Internal decisions and unanswered quotes have no portal receipt',
        !str_contains($receipts,$q2->id)&&!str_contains($receipts,$private->id)&&substr_count($receipts,'<article')===2);
    $login(2);
    pss_ok('Other client has no decision receipts',software_portal_decisions(2,['software'=>1])==='');
    pss_refuse('Receipt read rechecks primary identity',fn()=>software_portal_decisions(1,['software'=>1]),
        'Sign in as the selected primary client outside support access.');
    $login(1);
    pss_ok('Portal decisions retain all commerce records',$commerceBefore===$commerceAfter);
    pss_session(1);
    require_once CWP_CODE_ROOT.'/admin/controllers/software_switch.php';
    require_once CWP_CODE_ROOT.'/includes/layout/admin.php';
    require_once CWP_CODE_ROOT.'/admin/controllers/studio.php';
    ob_start();
    require CWP_CODE_ROOT.'/admin/views/studio/software_switch.php';
    $planPanel=ob_get_clean();
    pss_ok('Prepared quotes and optional held invoices have independent owner actions',
        str_contains($planPanel,'value="software_switch_preview"')
        &&str_contains($planPanel,'value="software_switch_invoice_setup"')
        &&!str_contains($planPanel,'value="software_switch_setup"'));
    $originalPost=$_POST;
    $_POST=[];
    pss_refuse('Unconfirmed invoice setup cannot write records',fn()=>software_switch_admin_action('software_switch_invoice_setup'),
        'Confirm held invoice storage preparation.');
    $_POST=$originalPost;
    pss_ok('Unconfirmed invoice setup leaves separate storage absent',!software_plan_switch_invoice_ready());
    pss_ok('Owner form normalizes UTC minute precision',software_switch_utc('2031-06-10T18:05')==='2031-06-10T18:05:00Z');
    pss_refuse('Impossible UTC date cannot roll over to another month',fn()=>software_switch_utc('2031-02-29T10:00'),
        'Choose a valid UTC date and time.');
    $preview=static fn()=>software_plan_switch_owner_process('owner-review-001',1,$license,$products[1],1,1,$policy,true,true,null);
    pss_session(2);
    pss_refuse('Catalog staff cannot preview owner plan changes',$preview,'Your account does not have access to this action.');
    pss_session(1);
    $reviewed=$preview()['snapshot'];
    pss_ok('Preview is private and does not create a quote',$store->load('owner-review-001',1)===null
        &&$reviewed['source']['source']['license_id']===$license&&$reviewed['offer']['terms']==='Synthetic terms');
    $_SESSION['software_switch_review']=['snapshot'=>$reviewed,'token'=>str_repeat('a',64),'expires'=>time()-1];
    pss_ok('Expired owner reviews cannot be shared',software_switch_review(staff_owner(''))===null
        &&!isset($_SESSION['software_switch_review']));
    $commitReview=static fn()=>software_plan_switch_owner_process('owner-review-001',1,$license,$products[1],1,1,
        $reviewed['policy'],true,false,$reviewed);
    query('UPDATE '.table('studio_clients').' SET name=? WHERE id=1',['Changed buyer']);
    pss_refuse('Changed customer blocks sharing after preview',$commitReview,
        'The customer, license or offer changed. Prepare a fresh review.');
    query('UPDATE '.table('studio_clients').' SET name=? WHERE id=1',[$reviewed['customer']]);
    query('UPDATE '.table('software_entitlements').' SET max_installations=3 WHERE license_id=?',[$license]);
    pss_refuse('Changed source entitlement blocks sharing after preview',$commitReview,
        'The customer, license or offer changed. Prepare a fresh review.');
    query('UPDATE '.table('software_entitlements').' SET max_installations=2 WHERE license_id=?',[$license]);
    $shared=$commitReview()['quote'];
    pss_ok('Confirmed owner review persists the reviewed offer',$shared->policy===$reviewed['policy']
        &&$store->load($shared->id,1)->quoteHash()===$shared->quoteHash());
    pss_refuse('Same reviewed request cannot create a second quote',$commitReview,
        'Plan switch quote identity already exists; review the retained quote.');
    $login(1);
    $submit($shared,'accept');
    pss_session(1);
    pss_refuse('Stale owner withdrawal preserves a newer customer decision',
        fn()=>software_plan_switch_owner_cancel($shared->id,1,1,$shared->quoteHash()),
        'The unpaid plan switch is unavailable or has changed.');
    pss_ok('Current owner may withdraw the exact accepted unpaid quote',
        software_plan_switch_owner_cancel($shared->id,1,2,$shared->quoteHash())===3
        &&$store->load($shared->id,1)->state()===PlanSwitch::CANCELLED);
    $withdraw=$make('owner-withdraw-0001');
    $withdrawHash=$withdraw->quoteHash();
    pss_session(2);
    pss_refuse('Catalog administrator cannot withdraw owner quote',fn()=>software_plan_switch_owner_cancel($withdraw->id,1,1,$withdrawHash),'Your account does not have access to this action.');
    pss_session(1);
    $revoked=false;
    try{cwp_test_owner_revoked(fn()=>software_plan_switch_owner_cancel($withdraw->id,1,1,$withdrawHash));}catch(RuntimeException $e){$revoked=true;}
    pss_ok('Revoked owner cannot withdraw quote',$revoked);
    pss_refuse('Wrong customer scope cannot withdraw quote',fn()=>software_plan_switch_owner_cancel($withdraw->id,2,1,$withdrawHash),'The unpaid plan switch is unavailable or has changed.');
    pss_refuse('Wrong hash cannot withdraw quote',fn()=>software_plan_switch_owner_cancel($withdraw->id,1,1,str_repeat('0',64)),'The unpaid plan switch is unavailable or has changed.');
    pss_ok('Owner withdraws exact unanswered quote',software_plan_switch_owner_cancel($withdraw->id,1,1,$withdrawHash)===2
        &&$store->load($withdraw->id,1)->state()===PlanSwitch::CANCELLED);
    $login(1);
    pss_refuse('Customer cannot accept withdrawn quote',fn()=>software_plan_switch_client_decide($withdraw->id,1,$withdrawHash,'accept'),'Plan switch quote is unavailable or has changed.');
    pss_session(1);
    pss_refuse('Stale revision cannot withdraw accepted quote',fn()=>software_plan_switch_owner_cancel($owned->id,1,1,$owned->quoteHash()),'The unpaid plan switch is unavailable or has changed.');
    pss_ok('Owner withdraws exact accepted unpaid quote',software_plan_switch_owner_cancel($owned->id,1,2,$owned->quoteHash())===3);
    $cancelled=$store->load($owned->id,1);
    pss_ok('Withdrawal preserves original consent and quote history',$cancelled->state()===PlanSwitch::CANCELLED
        &&$cancelled->consent()['quote_hash']===$owned->quoteHash()
        &&$cancelled->history()[2]['actor']==='owner:1');
    pss_refuse('Declined quote cannot be withdrawn again',fn()=>software_plan_switch_owner_cancel($q2->id,1,2,$q2->quoteHash()),'The unpaid plan switch is unavailable or has changed.');
    $pending=software_plan_switch_owner_quote('owner-withdraw-0002',1,$license,$products[2],1,1,$policy);
    $login(1);software_plan_switch_client_decide($pending->id,1,$pending->quoteHash(),'accept');
    $pending=$store->load($pending->id,1);
    $pending->beginPayment('gateway:synthetic',gmdate('Y-m-d\TH:i:s\Z'));
    $store->append(2,$pending);
    pss_session(1);
    pss_refuse('Pending payment cannot be withdrawn',fn()=>software_plan_switch_owner_cancel($pending->id,1,3,$pending->quoteHash()),'Review the exact unpaid plan switch before withdrawing it.');
    $pending->recordPayment('unknown',hash('sha256','synthetic uncertainty'),'gateway:synthetic',gmdate('Y-m-d\TH:i:s\Z'));
    $store->append(3,$pending);
    pss_refuse('Uncertain payment cannot be withdrawn',fn()=>software_plan_switch_owner_cancel($pending->id,1,4,$pending->quoteHash()),'Review the exact unpaid plan switch before withdrawing it.');
    $commerceAfter=[];foreach(array_keys($commerceBefore) as $name)$commerceAfter[$name]=all('SELECT * FROM '.table($name));
    pss_ok('Withdrawal leaves existing commerce records unchanged',$commerceAfter===$commerceBefore);

    // Real retained checkout/ledger/fulfillment records, no gateway contact.
    require_once CWP_CODE_ROOT.'/app/licenses/software_fulfill.php';
    $now=gmdate('Y-m-d H:i:s');
    query('INSERT INTO '.table('catalog_products').' (sku,title,family,status,term,currency,amount_cents,setup_cents,cost_cents,provider_ref,summary,features,terms,sort_order,revision,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        ['SOFTWARE-PS-ANNUAL','Synthetic annual','software','published','year','USD',20000,0,null,'','Synthetic offer','','Synthetic terms',0,1,$now,$now]);
    $annual=(int)db()->lastInsertId();
    query('INSERT INTO '.table('software_product_policies').' (product_id,module_key,dependencies,update_months,max_installations,revision,updated_by,updated_at) VALUES (?,?,?,?,?,?,?,?)',
        [$annual,'','[]',0,2,1,1,$now]);
    $login(1);
    pss_refuse('Unresolved legacy change blocks a new schedule for its target',
        fn()=>software_order_place(['id'=>1],$products[2],1,1,'plan-switch.example.com',hash('sha256','blocked recurring order'),true,1),
        'Review the pending plan change with billing before enrolling for this site.');
    $invoice=software_order_place(['id'=>1],$products[1],1,1,'plan-switch.example.com',hash('sha256','synthetic recurring plan switch order'),true,1);
    $paid=ledger_invoice($invoice);
    staff_transaction(function()use($invoice,$paid,$now):void{
        ledger_insert($paid,0,'gateway',(int)$paid['amount_cents'],'authorize_net','Synthetic verified recurring receipt',gmdate('Y-m-d'),null,null,hash('sha256','authorize-net|910000001'));
        query('UPDATE '.table('studio_invoices').' SET status=?,paid_at=? WHERE id=?',['paid',$now,$invoice]);
        query('INSERT INTO '.table('software_subscriptions').' (invoice_id,client_id,gateway_subscription_id,interval_months,amount_cents,status,consented_at,created_at) VALUES (?,?,?,?,?,?,?,?)',
            [$invoice,1,'910000101',1,(int)$paid['amount_cents'],'active',$now,$now]);
    });
    $grant=software_fulfill_paid_order($invoice);
    $recurringLicense=(int)$grant['id'];
    $expiry=one('SELECT expires_at FROM '.table('software_entitlements').' WHERE license_id=?',[$recurringLicense])['expires_at'];
    $recurringPolicy=$policy;
    $recurringPolicy['overlap_until']=str_replace(' ','T',$expiry).'Z';
    $recurring=static function(string $id,?array $override=null)use($recurringLicense,$annual,$recurringPolicy):PlanSwitch{
        $args=[$id,1,$recurringLicense,$annual,1,1];
        $review=software_plan_switch_owner_process(...[...$args,$override??$recurringPolicy,true,true,null])['snapshot'];
        return software_plan_switch_owner_process(...[...$args,$review['policy'],true,false,$review])['quote'];
    };
    $error='Recurring predecessor requires an active, single-license subscription with verified paid history.';
    pss_session(1);
    pss_refuse('Recurring quote cannot infer payment from temporary expiry',fn()=>$recurring('recurring-0001'),$error);
    $manualKey=license_create(1,'SOFTWARE-PS-TARGET',1);
    $manualLicense=(int)one('SELECT id FROM '.table('website_licenses').' WHERE license_key=?',[$manualKey])['id'];
    query('INSERT INTO '.table('software_entitlements').' (license_id,license_type,licensee,expires_at,updates_until,max_installations,policy_revision,issued_by,purpose,invoice_id,unit_number,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$manualLicense,'temporary','Synthetic manual buyer',$expiry,$expiry,2,1,1,'',null,null,$now]);
    pss_refuse('Manual recurring grant without paid order cannot be switched',
        fn()=>software_plan_switch_owner_quote('recurring-manual-01',1,$manualLicense,$annual,1,1,$recurringPolicy),$error);

    query('INSERT INTO '.table('software_subscription_receipts').' (subscription_invoice_id,gateway_transaction_id,invoice_id,created_at) VALUES (?,?,?,?)',
        [$invoice,'910000001',$invoice,$now]);
    pss_refuse('Unverified legacy merchant blocks recurring quotes',fn()=>$recurring('recurring-0001'),$error);
    $merchant=software_subscription_account(['mode'=>'production','login'=>'synthetic-switch']);
    $setMerchant=static fn(?string $value)=>query('UPDATE '.table('software_subscriptions').' SET gateway_account_sha256=? WHERE invoice_id=?',[$value,$invoice]);
    $setMerchant($merchant);
    $purchase=one('SELECT request_hash,snapshot,domain FROM '.table('software_orders').' WHERE invoice_id=?',[$invoice]);
    $changed=json_decode($purchase['snapshot'],true,24,JSON_THROW_ON_ERROR);
    $changed['amount_cents']=(int)$changed['amount_cents']+1;
    foreach(['request_hash'=>str_repeat('0',64),'snapshot'=>json_encode($changed,JSON_THROW_ON_ERROR),
             'domain'=>'another-site.example.com'] as $column=>$value){
        $change='UPDATE '.table('software_orders').' SET '.$column.'=? WHERE invoice_id=?';
        try{
            query($change,[$value,$invoice]);
            pss_refuse('Recurring plan switch rejects a changed '.$column,fn()=>$recurring('recurring-0001'),
                'Software order and invoice details no longer match. Review the original purchase before payment.');
        }finally{query($change,[$purchase[$column],$invoice]);}
    }
    query('INSERT INTO '.table('software_payment_disputes').' (case_reference,original_transaction_id,evidence,recorded_by,created_at) VALUES (?,?,?,?,?)',
        ['switch-missing-link','910000001','Synthetic dispute',1,$now]);
    pss_refuse('Unlinked dispute on the first payment prevents quote creation',fn()=>$recurring('recurring-0001'),$error);
    query('DELETE FROM '.table('software_payment_disputes').' WHERE case_reference=?',['switch-missing-link']);
    query('UPDATE '.table('software_subscriptions').' SET client_id=2 WHERE invoice_id=?',[$invoice]);
    pss_refuse('Subscription owned by another customer cannot be quoted',fn()=>$recurring('recurring-0001'),$error);
    query('UPDATE '.table('software_subscriptions').' SET client_id=1,interval_months=12 WHERE invoice_id=?',[$invoice]);
    pss_refuse('Subscription with changed billing interval cannot be quoted',fn()=>$recurring('recurring-0001'),$error);
    query('UPDATE '.table('software_subscriptions').' SET interval_months=1 WHERE invoice_id=?',[$invoice]);
    query('UPDATE '.table('software_orders').' SET quantity=2 WHERE invoice_id=?',[$invoice]);
    pss_refuse('Multi-license recurring order is held for separate review',fn()=>$recurring('recurring-0001'),$error);
    query('UPDATE '.table('software_orders').' SET quantity=1 WHERE invoice_id=?',[$invoice]);

    query('UPDATE '.table('invoice_payments').' SET external_hash=? WHERE invoice_id=?',[str_repeat('0',64),$invoice]);
    pss_refuse('A receipt with no matching gateway payment cannot be quoted',fn()=>$recurring('recurring-0001'),$error);
    query('UPDATE '.table('invoice_payments').' SET external_hash=? WHERE invoice_id=?',[hash('sha256','authorize-net|910000001'),$invoice]);
    $short=$recurringPolicy;$short['overlap_until']=gmdate('Y-m-d\TH:i:s\Z',time()+86400);
    pss_refuse('Recurring quote cannot shorten paid-through overlap',fn()=>$recurring('recurring-0001',$short),
        'A recurring predecessor must retain all paid-through access and explicit overlap.');
    $recurringBefore=[];
    foreach(['software_orders','software_charges','software_subscriptions','software_subscription_receipts','software_entitlements','website_licenses','studio_invoices','invoice_payments'] as $name)$recurringBefore[$name]=all('SELECT * FROM '.table($name));
    query('UPDATE '.table('software_subscriptions').' SET billing_access_hold=1,billing_access_hold_at=UTC_TIMESTAMP(6) WHERE invoice_id=?',[$invoice]);
    $sub=one('SELECT * FROM '.table('software_subscriptions').' WHERE invoice_id=?',[$invoice]);
    pss_ok('Access is suspended by the independent hold flag',software_subscription_access_suspended($sub));
    pss_refuse('An active subscription with a retained hold cannot be quoted',fn()=>$recurring('recurring-0001'),$error);
    query('UPDATE '.table('software_subscriptions').' SET billing_access_hold=0,billing_access_hold_at=NULL,billing_closed_at=UTC_TIMESTAMP(6) WHERE invoice_id=?',[$invoice]);
    pss_refuse('An inconsistent active but closed subscription cannot be quoted',fn()=>$recurring('recurring-0001'),$error);
    query('UPDATE '.table('software_subscriptions').' SET billing_closed_at=NULL WHERE invoice_id=?',[$invoice]);
    $sharedPolicy=$recurringPolicy;
    $sharedPolicy['policy_hash']=software_plan_switch_portal_digest('annual-visible-001',catalog_quote($annual,1,1),
        software_product_policy_current_snapshot(software_product_policy($annual)));
    pss_refuse('Recurring quote requires explicit site review',
        fn()=>software_plan_switch_owner_quote('annual-visible-001',1,$recurringLicense,$annual,1,1,$sharedPolicy,true),
        'Review the current catalog terms and licensing policy before sharing the quote.');
    $visibleAnnual=$recurring('annual-visible-001');
    $monthly=$recurring('recurring-0001');
    $quotedHistory=$monthly->source['history_sha256'];
    pss_ok('Recurring quote retains only the history digest',preg_match('/^[a-f0-9]{64}$/D',$quotedHistory)===1
        &&$store->load($monthly->id,1)->source['history_sha256']===$quotedHistory
        &&!str_contains(json_encode($monthly->source,JSON_THROW_ON_ERROR),$merchant));
    $acceptMonthly=static fn()=>software_plan_switch_client_decide($monthly->id,1,$monthly->quoteHash(),'accept');
    $staleSource='The source license changed; request a new quote.';
    $login(1);
    $setMerchant(null);
    pss_refuse('Missing merchant blocks recurring consent',$acceptMonthly,$staleSource);
    $setMerchant(software_subscription_account(['mode'=>'sandbox','login'=>'synthetic-switch']));
    pss_refuse('Same login in another environment cannot inherit consent',$acceptMonthly,$staleSource);
    $setMerchant($merchant);
    query('UPDATE '.table('software_subscriptions').' SET gateway_subscription_id=? WHERE invoice_id=?',['910000102',$invoice]);
    $staleAnnual=software_portal_quotes(1);
    pss_ok('Changed enrollment leaves the shared annual quote decline-only without disclosing merchant data',
        str_contains($staleAnnual,$visibleAnnual->quoteHash())&&str_contains($staleAnnual,'ask billing for a new quote')
        &&!str_contains($staleAnnual,'value="accept"')&&str_contains($staleAnnual,'value="decline"')
        &&!str_contains($staleAnnual,'910000102')&&!str_contains($staleAnnual,$merchant));
    pss_ok('A customer can decline after enrollment drift without changing the predecessor',
        $submit($visibleAnnual,'decline')===2&&$store->load($visibleAnnual->id,1)->state()===PlanSwitch::DECLINED
        &&one('SELECT gateway_subscription_id FROM '.table('software_subscriptions').' WHERE invoice_id=?',[$invoice])['gateway_subscription_id']==='910000102');
    pss_refuse('Different subscription cannot inherit an outstanding quote',$acceptMonthly,$staleSource);
    query('UPDATE '.table('software_subscriptions').' SET gateway_subscription_id=? WHERE invoice_id=?',['910000101',$invoice]);
    pss_ok('Monthly-to-annual quote binds verified paid-through and price',
        $monthly->source['license_id']===$recurringLicense&&$monthly->source['cadence']==='month'
        &&$monthly->source['perpetual']===false&&$monthly->source['paid_through']===$recurringPolicy['overlap_until']
        &&$monthly->target['cadence']==='year'&&$monthly->target['amount_cents']===20000);
    $login(1);
    query('UPDATE '.table('software_subscriptions').' SET billing_access_hold=1,billing_access_hold_at=UTC_TIMESTAMP(6) WHERE invoice_id=?',[$invoice]);
    pss_refuse('Billing hold after quote blocks acceptance',fn()=>software_plan_switch_client_decide($monthly->id,1,$monthly->quoteHash(),'accept'),
        'The source license changed; request a new quote.');
    query('UPDATE '.table('software_subscriptions').' SET billing_access_hold=0,billing_access_hold_at=NULL WHERE invoice_id=?',[$invoice]);
    query('UPDATE '.table('software_subscriptions').' SET status=? WHERE invoice_id=?',['review',$invoice]);
    pss_refuse('Subscription review after quotation blocks acceptance',fn()=>software_plan_switch_client_decide($monthly->id,1,$monthly->quoteHash(),'accept'),
        'The source license changed; request a new quote.');
    query('UPDATE '.table('software_subscriptions').' SET status=? WHERE invoice_id=?',['active',$invoice]);
    query('UPDATE '.table('software_entitlements').' SET expires_at=DATE_ADD(expires_at,INTERVAL 1 DAY),updates_until=DATE_ADD(updates_until,INTERVAL 1 DAY) WHERE license_id=?',[$recurringLicense]);
    pss_refuse('Changed paid-through after quotation requires fresh consent',fn()=>software_plan_switch_client_decide($monthly->id,1,$monthly->quoteHash(),'accept'),
        'The source license changed; request a new quote.');
    query('UPDATE '.table('software_entitlements').' SET expires_at=?,updates_until=? WHERE license_id=?',[$expiry,$expiry,$recurringLicense]);
    pss_ok('Exact customer accepts verified monthly-to-annual quote',
        software_plan_switch_client_decide($monthly->id,1,$monthly->quoteHash(),'accept')===2&&$store->load($monthly->id,1)->state()===PlanSwitch::ACCEPTED);
    $recurringAfter=[];foreach(array_keys($recurringBefore) as $name)$recurringAfter[$name]=all('SELECT * FROM '.table($name));
    pss_ok('Recurring quote and consent do not change existing billing and licenses',$recurringBefore===$recurringAfter);


    // Payment preflight is a read-only owner review, not a gateway reservation.
    $review=static fn(?string $expected=null,int $client=1,int $rev=2,?string $hash=null,int $catalogRev=1):array=>
        software_plan_switch_owner_payment_review($monthly->id,$client,$rev,$hash??$monthly->quoteHash(),$catalogRev,$expected);
    pss_session(2);
    pss_refuse('Catalog administrator cannot prepare payment review',fn()=>$review(),'Your account does not have access to this action.');
    pss_session(1);
    $revoked=false;
    try{cwp_test_owner_revoked(fn()=>$review());}catch(RuntimeException $e){$revoked=true;}
    pss_ok('Revoked owner cannot prepare payment review',$revoked);
    query('UPDATE '.table('software_subscriptions').' SET billing_access_hold=1,billing_access_hold_at=UTC_TIMESTAMP(6) WHERE invoice_id=?',[$invoice]);
    pss_refuse('Billing hold after consent blocks owner payment review',fn()=>$review(),
        'The source license changed; request a new quote.');
    query('UPDATE '.table('software_subscriptions').' SET billing_access_hold=0,billing_access_hold_at=NULL WHERE invoice_id=?',[$invoice]);
    pss_refuse('Payment review requires the exact accepted revision',fn()=>$review(null,1,1),'Review the exact accepted plan switch before preparing payment.');
    pss_refuse('Payment review cannot cross customers',fn()=>$review(null,2),'The accepted plan switch is unavailable or has changed.');
    pss_refuse('Payment review cannot use a different quote hash',fn()=>$review(null,1,2,str_repeat('0',64)),'The accepted plan switch is unavailable or has changed.');
    pss_refuse('Payment review requires the current target catalog revision',fn()=>$review(null,1,2,null,2),'This product or price changed. Reload and review the current offer.');
    $_GET=['support'=>'1'];
    pss_refuse('Support context cannot prepare payment review',fn()=>$review(),'Leave support mode before reviewing plan switch payment.');
    $_GET=[];
    $beforeReview=cwp_test_authority_snapshot();
    $reviewed=$review();
    pss_ok('Owner review binds exact consent/source/target/period price without exposing gateway IDs',
        $reviewed['quote_hash']===$monthly->quoteHash()&&$reviewed['revision']===2&&$reviewed['owner_id']===1
        &&$reviewed['target_cadence']==='year'&&$reviewed['target_period_amount_cents']===20000
        &&$reviewed['commercial_policy_hash']===$monthly->policy['policy_hash']
        &&$reviewed['commercial_policy_hash']===software_plan_switch_portal_digest($monthly->id,catalog_quote($annual,1,1),
            software_product_policy_current_snapshot(software_product_policy($annual)),
            ['standalone_product_id'=>$annual,'sites'=>['plan-switch.example.com']])
        &&preg_match('/^[a-f0-9]{64}$/D',$reviewed['source_binding_sha256'])===1
        &&preg_match('/^[a-f0-9]{64}$/D',$reviewed['review_hash'])===1
        &&!str_contains(json_encode($reviewed,JSON_THROW_ON_ERROR),'910000101')
        &&!str_contains(json_encode($reviewed,JSON_THROW_ON_ERROR),'910000001'));
    pss_ok('Exact preflight recheck is deterministic',$review($reviewed['review_hash'])===$reviewed);
    pss_ok('Review creates no payment attempt, journal transition or audit',cwp_test_authority_snapshot()===$beforeReview
        &&$store->load($monthly->id,1)->state()===PlanSwitch::ACCEPTED);
    query('UPDATE '.table('software_subscriptions').' SET gateway_subscription_id=? WHERE invoice_id=?',['910000102',$invoice]);
    pss_refuse('Changed subscription identity invalidates previously reviewed digest',fn()=>$review($reviewed['review_hash']),
        $staleSource);
    pss_refuse('Owner cannot issue a new payment review using stale customer consent',fn()=>$review(),$staleSource);
    $changedBinding=staff_transaction(fn()=>software_plan_switch_source_binding(1,$recurringLicense));
    pss_ok('Changed subscription identity produces a different source binding',
        $changedBinding['sha256']!==$reviewed['source_binding_sha256']&&$changedBinding['sha256']!==$quotedHistory);
    $setMerchant(software_subscription_account(['mode'=>'production','login'=>'different-switch']));
    query('UPDATE '.table('software_subscriptions').' SET gateway_subscription_id=? WHERE invoice_id=?',['910000101',$invoice]);
    pss_refuse('Changed merchant cannot reuse consent for the same subscription ID',fn()=>$review(),$staleSource);
    $setMerchant($merchant);
    query('UPDATE '.table('invoice_payments').' SET external_hash=? WHERE invoice_id=?',[str_repeat('0',64),$invoice]);
    pss_refuse('Missing exact gateway ledger proof blocks payment review',fn()=>$review($reviewed['review_hash']),
        'The source license changed; request a new quote.');
    query('UPDATE '.table('invoice_payments').' SET external_hash=? WHERE invoice_id=?',[hash('sha256','authorize-net|910000001'),$invoice]);
    query('UPDATE '.table('catalog_products').' SET amount_cents=21000 WHERE id=?',[$annual]);
    pss_refuse('Changed target price blocks payment review',fn()=>$review($reviewed['review_hash']),
        'The accepted terms are no longer current. Request a new quote.');
    query('UPDATE '.table('catalog_products').' SET amount_cents=20000 WHERE id=?',[$annual]);
    query('UPDATE '.table('software_product_policies').' SET revision=2 WHERE product_id=?',[$annual]);
    pss_refuse('Changed target policy revision blocks payment review',fn()=>$review($reviewed['review_hash']),
        'The accepted terms are no longer current. Request a new quote.');
    query('UPDATE '.table('software_product_policies').' SET revision=1,max_installations=3 WHERE product_id=?',[$annual]);
    pss_refuse('Changed actual policy invalidates reviewed digest even at same revision',fn()=>$review($reviewed['review_hash']),
        'The accepted terms are no longer current. Request a new quote.');
    query('UPDATE '.table('software_product_policies').' SET max_installations=2 WHERE product_id=?',[$annual]);
    pss_ok('Restored exact source and target reproduce the original review',$review($reviewed['review_hash'])===$reviewed);
    $afterReview=[];foreach(array_keys($recurringBefore) as $name)$afterReview[$name]=all('SELECT * FROM '.table($name));
    pss_ok('Payment preflight changes no billing or license records',$afterReview===$recurringBefore);

    $unaccepted=$recurring('review-unaccepted-01');
    pss_refuse('An unanswered quote is not payment-reviewable',
        fn()=>software_plan_switch_owner_payment_review($unaccepted->id,1,2,$unaccepted->quoteHash(),1),
        'The accepted plan switch is unavailable or has changed.');
    $adjustedPolicy=$recurringPolicy;$adjustedPolicy['proration']='credit';$adjustedPolicy['credit_cents']=100;
    $adjusted=$recurring('review-adjusted-01',$adjustedPolicy);
    $login(1);software_plan_switch_client_decide($adjusted->id,1,$adjusted->quoteHash(),'accept');
    pss_session(1);
    pss_refuse('Adjusted payment waits for separate commercial policy',
        fn()=>software_plan_switch_owner_payment_review($adjusted->id,1,2,$adjusted->quoteHash(),1),
        'Adjusted plan switch payments need a separately approved charge and credit policy.');
    // Construct an isolated pending competitor via the existing primitive;
    // preflight itself must never create a pending state.
    $competitor=$recurring('review-competing-01');
    $login(1);software_plan_switch_client_decide($competitor->id,1,$competitor->quoteHash(),'accept');
    $competitor=$store->load($competitor->id,1);
    $competitor->beginPayment('gateway:synthetic',gmdate('Y-m-d\TH:i:s\Z'));$store->append(2,$competitor);
    pss_session(1);
    pss_refuse('Competing payment on the same source license blocks review',fn()=>$review(),
        'Another plan switch has payment history for this license; reconcile it first.');
    $competitor->recordPayment('unknown',hash('sha256','synthetic competing uncertainty'),'gateway:synthetic',gmdate('Y-m-d\TH:i:s\Z'));
    $store->append(3,$competitor);
    pss_refuse('Uncertain competing payment remains blocked',fn()=>$review(),
        'Another plan switch has payment history for this license; reconcile it first.');


    // Use a different retained predecessor: uncertainty on the recurring
    // license above must not block an unrelated license owned by this client.
    pss_ok('Legacy pending history is not a reviewed reservation',$competitor->paymentReservation()===null
        &&$store->load($competitor->id,1)->paymentReservation()===null);
    $reserveKey=license_create(1,'SOFTWARE-PS-SOURCE',1);
    $reserveLicense=(int)one('SELECT id FROM '.table('website_licenses').' WHERE license_key=?',[$reserveKey])['id'];
    query('INSERT INTO '.table('software_entitlements').' (license_id,license_type,licensee,expires_at,updates_until,max_installations,policy_revision,issued_by,purpose,invoice_id,unit_number,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$reserveLicense,'standard','Synthetic reservation buyer',null,null,2,1,1,'',null,null,gmdate('Y-m-d H:i:s')]);
    $reserveQuote=static fn(string $id):PlanSwitch=>software_plan_switch_owner_quote($id,1,$reserveLicense,$annual,1,1,$policy);
    $first=$reserveQuote('reserve-first-01');$second=$reserveQuote('reserve-second-01');
    $login(1);
    software_plan_switch_client_decide($first->id,1,$first->quoteHash(),'accept');
    software_plan_switch_client_decide($second->id,1,$second->quoteHash(),'accept');
    pss_session(1);
    $firstReview=software_plan_switch_owner_payment_review($first->id,1,2,$first->quoteHash(),1);
    // Retain the independent legacy preflight assertions for a source without registered sites.
    $legacyReview=static fn()=>software_plan_switch_owner_payment_review($first->id,1,2,$first->quoteHash(),1,$firstReview['review_hash']);
    query('UPDATE '.table('catalog_products').' SET amount_cents=21000 WHERE id=?',[$annual]);
    pss_refuse('Legacy review: changed target price blocks payment review',$legacyReview,
        'The target offer changed; request a new quote.');
    query('UPDATE '.table('catalog_products').' SET amount_cents=20000 WHERE id=?',[$annual]);
    query('UPDATE '.table('software_product_policies').' SET revision=2 WHERE product_id=?',[$annual]);
    pss_refuse('Legacy review: changed target policy revision blocks payment review',$legacyReview,
        'The target offer changed; request a new quote.');
    query('UPDATE '.table('software_product_policies').' SET revision=1,max_installations=3 WHERE product_id=?',[$annual]);
    pss_refuse('Legacy review: changed actual policy invalidates reviewed digest even at same revision',$legacyReview,
        'Plan switch payment review changed; review the current records again.');
    query('UPDATE '.table('software_product_policies').' SET max_installations=2 WHERE product_id=?',[$annual]);
    pss_ok('Restored legacy review matches exactly',$legacyReview()===$firstReview);
    $secondReview=software_plan_switch_owner_payment_review($second->id,1,2,$second->quoteHash(),1);
    $reserve=static fn(?string $digest=null,int $client=1):array=>software_plan_switch_owner_payment_reserve(
        $first->id,$client,2,$first->quoteHash(),1,$digest??$firstReview['review_hash']);
    pss_session(2);
    pss_refuse('Catalog administrator cannot reserve payment',fn()=>$reserve(),'Your account does not have access to this action.');
    pss_session(1);
    $revoked=false;
    try{cwp_test_owner_revoked(fn()=>$reserve());}catch(RuntimeException $e){$revoked=true;}
    pss_ok('Revoked owner cannot reserve payment',$revoked);
    pss_refuse('Payment reservation cannot cross customers',fn()=>$reserve(null,2),'The accepted plan switch is unavailable or has changed.');
    pss_refuse('Payment reservation requires reviewed digest',fn()=>$reserve(str_repeat('0',64)),
        'Plan switch payment review changed; review the current records again.');
    query('UPDATE '.table('catalog_products').' SET amount_cents=21000 WHERE id=?',[$annual]);
    pss_refuse('Target change between review and reservation is refused',fn()=>$reserve(),'The target offer changed; request a new quote.');
    query('UPDATE '.table('catalog_products').' SET amount_cents=20000 WHERE id=?',[$annual]);
    $primitive=$store->load($first->id,1);
    pss_refuse('Reservation primitive refuses an invalid digest',
        fn()=>$primitive->reservePayment('bad','owner:1',gmdate('Y-m-d\TH:i:s\Z')),
        'Plan switch reservation requires an exact reviewed digest and owner actor.');
    $beforeReservation=cwp_test_authority_snapshot();
    $auditBefore=(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.reserve'])->fetchColumn();
    $attempt=$reserve();
    $retained=$store->load($first->id,1);
    $identity=$retained->paymentReservation();
    pss_ok('Reservation persists one reviewed pending transition and deterministic identity',
        $attempt['revision']===3&&$attempt['state']===PlanSwitch::PAYMENT_PENDING&&$retained->state()===PlanSwitch::PAYMENT_PENDING
        &&count($retained->history())===3&&$retained->history()[2]['action']==='reserve-payment'
        &&$retained->history()[2]['evidence']===$firstReview['review_hash']
        &&$attempt['reservation']===$identity&&$identity['review_hash']===$firstReview['review_hash']
        &&$identity['actor']==='owner:1'&&$identity['attempt_id']===hash('sha256','cwp-plan-switch-attempt-v1|'.$first->quoteHash().'|'.$firstReview['review_hash']));
    $afterReservation=cwp_test_authority_snapshot();
    $changedTables=[];
    foreach($beforeReservation['tables'] as $name=>$value)if($afterReservation['tables'][$name]!==$value)$changedTables[]=$name;
    pss_ok('Reservation changes only the append-only history and one audit, no billing or licensing',
        $changedTables===[$prefix.'audit',$prefix.'software_plan_switches']
        &&$afterReservation['files']===$beforeReservation['files']
        &&(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.reserve'])->fetchColumn()===$auditBefore+1);
    pss_refuse('Repeated exact reservation preserves first attempt',fn()=>$reserve(),'The accepted plan switch is unavailable or has changed.');
    pss_refuse('Previously reviewed competing quote cannot reserve the same license',
        fn()=>software_plan_switch_owner_payment_reserve($second->id,1,2,$second->quoteHash(),1,$secondReview['review_hash']),
        'Another plan switch has payment history for this license; reconcile it first.');
    pss_refuse('Owner cannot withdraw a reserved attempt',
        fn()=>software_plan_switch_owner_cancel($first->id,1,3,$first->quoteHash()),
        'Review the exact unpaid plan switch before withdrawing it.');

    // A durable reservation is not a dispatch claim. Recheck the exact
    // accepted review before writing a one-time claim and preserve the old
    // license and all existing billing records.
    $claim=static fn(?string $attemptId=null,?string $digest=null,int $client=1):array=>software_plan_switch_owner_payment_claim(
        $first->id,$client,3,$first->quoteHash(),1,$digest??$firstReview['review_hash'],$attemptId??$identity['attempt_id']);
    $status=static fn(?string $attemptId=null,int $client=1):array=>software_plan_switch_owner_payment_status(
        $first->id,$client,$first->quoteHash(),$attemptId??$identity['attempt_id']);
    pss_session(2);
    pss_refuse('Catalog administrator cannot claim payment dispatch',fn()=>$claim(),'Your account does not have access to this action.');
    pss_refuse('Catalog administrator cannot inspect recovery payment status',fn()=>$status(),'Your account does not have access to this action.');
    pss_session(1);
    $revoked=false;
    try{cwp_test_owner_revoked(fn()=>$claim());}catch(RuntimeException $e){$revoked=true;}
    pss_ok('Revoked owner cannot claim payment dispatch',$revoked);
    pss_refuse('Dispatch claim cannot cross customer scope',fn()=>$claim(null,null,2),'The unclaimed payment reservation is unavailable or has changed.');
    pss_refuse('Recovery status cannot cross customer scope',fn()=>$status(null,2),'The payment reservation is unavailable or has changed.');
    pss_refuse('Dispatch claim rejects a different attempt',fn()=>$claim(str_repeat('0',64)),'Payment dispatch claim differs from the reviewed reservation.');
    pss_refuse('Dispatch claim rejects a different review digest',fn()=>$claim(null,str_repeat('0',64)),'Payment dispatch claim differs from the reviewed reservation.');
    pss_refuse('Recovery status rejects a different attempt',fn()=>$status(str_repeat('0',64)),'The payment reservation is unavailable or has changed.');
    $_GET=['support'=>'1'];
    pss_refuse('Support cannot claim payment dispatch',fn()=>$claim(),'Leave support mode before reviewing plan switch payment.');
    pss_refuse('Support cannot read payment recovery status',fn()=>$status(),'Leave support mode before reviewing plan switch payment.');
    $_GET=[];
    $beforeStatus=cwp_test_authority_snapshot();
    $observed=$status();
    $renderReports=static function():string{
        ob_start();
        try{require CWP_CODE_ROOT.'/admin/views/studio/software_switch.php';return ob_get_contents();}
        finally{ob_end_clean();}
    };
    $reservationPanel=$renderReports();
    pss_ok('Pending reservation remains visible before optional invoice storage',
        str_contains($reservationPanel,'Held invoice storage is unavailable.')
        &&str_contains($reservationPanel,'Quote <code>'.esc($first->id).'</code>')
        &&str_contains($reservationPanel,'Revision 3')
        &&!str_contains($reservationPanel,$identity['attempt_id']));
    pss_ok('Recovery reads exact unclaimed reservation without payment evidence',
        $observed['revision']===3&&$observed['state']===PlanSwitch::PAYMENT_PENDING&&$observed['reservation']===$identity
        &&$observed['claim']===null&&$observed['payment_evidence']===null&&cwp_test_authority_snapshot()===$beforeStatus);
    $customerStatus=static fn(int $clientId=1):string=>staff_transaction(
        static fn():string=>software_portal_held_changes($store,$clientId));
    $login(1);
    $beforeWarning=cwp_test_authority_snapshot();
    $earlyCards=$customerStatus();
    pss_ok('Interrupted attempts share one private warning before invoice storage',
        substr_count($earlyCards,'data-plan-change-interrupted')===1&&str_contains($earlyCards,'Do not pay again.')
        &&!str_contains($earlyCards,$first->id)&&!str_contains($earlyCards,$competitor->id)
        &&!str_contains($earlyCards,$identity['attempt_id'])&&!str_contains($earlyCards,$first->quoteHash())
        &&!str_contains($earlyCards,'<form')&&!str_contains($earlyCards,'<button')&&!str_contains($earlyCards,'<a ')
        &&cwp_test_authority_snapshot()===$beforeWarning);
    $login(2);
    pss_ok('Unrelated primary customer sees no interrupted payment status',$customerStatus(2)==='');
    pss_session(1);
    query('UPDATE '.table('catalog_products').' SET amount_cents=21000 WHERE id=?',[$annual]);
    pss_refuse('Catalog drift after reservation blocks claim',fn()=>$claim(),'The target offer changed; request a new quote.');
    pss_ok('Historical recovery is available during catalog drift',$status()===$observed);
    query('UPDATE '.table('catalog_products').' SET amount_cents=20000 WHERE id=?',[$annual]);
    query('UPDATE '.table('software_entitlements').' SET max_installations=3 WHERE license_id=?',[$reserveLicense]);
    pss_refuse('Source binding drift after reservation blocks claim',fn()=>$claim(),'Plan switch payment review changed; review the current records again.');
    query('UPDATE '.table('software_entitlements').' SET max_installations=2 WHERE license_id=?',[$reserveLicense]);
    pss_refuse('Dispatch model refuses wrong reservation actor',fn()=>$retained->claimPaymentDispatch(
        $identity['attempt_id'],'owner:2',gmdate('Y-m-d\TH:i:s\Z')),'Payment dispatch claim differs from the reviewed reservation.');
    $beforeClaim=cwp_test_authority_snapshot();
    $claimAuditBefore=(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.claim'])->fetchColumn();
    $claimed=$claim();
    $retained=$store->load($first->id,1);
    $claimIdentity=$retained->paymentDispatchClaim();
    pss_ok('Claim appends exact reviewed attempt while still pending',
        $claimed['revision']===4&&$claimed['state']===PlanSwitch::PAYMENT_PENDING&&$claimed['reservation']===$identity
        &&$claimIdentity!==null&&$claimIdentity===$claimed['claim']&&$claimIdentity['attempt_id']===$identity['attempt_id']
        &&$retained->history()[3]['action']==='claim-payment-dispatch'&&$retained->paymentEvidence()===null);
    $afterClaim=cwp_test_authority_snapshot();$changedTables=[];
    foreach($beforeClaim['tables'] as $name=>$value)if($afterClaim['tables'][$name]!==$value)$changedTables[]=$name;
    pss_ok('Claim changes only the switch history and one audit; no dispatch or grant',
        $changedTables===[$prefix.'audit',$prefix.'software_plan_switches']&&$afterClaim['files']===$beforeClaim['files']
        &&(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.claim'])->fetchColumn()===$claimAuditBefore+1);
    pss_refuse('Exact repeated claim cannot create a second dispatch admission',fn()=>$claim(),'The unclaimed payment reservation is unavailable or has changed.');
    $beforeStatus=cwp_test_authority_snapshot();
    $observed=$status();
    pss_ok('Lost response recovery retains the same single claim without any writes',
        $observed['revision']===4&&$observed['claim']===$claimIdentity&&$observed['payment_evidence']===null
        &&cwp_test_authority_snapshot()===$beforeStatus);
    // Hold a dedicated, non-payable billing intent. It remains isolated
    // from ordinary checkout, invoicing, provider calls and entitlement grant.
    $hold=static fn(?string $attemptId=null,?string $digest=null,int $client=1):array=>software_plan_switch_owner_payment_hold_billing(
        $first->id,$client,4,$first->quoteHash(),1,$digest??$firstReview['review_hash'],$attemptId??$identity['attempt_id']);
    pss_ok('Claim alone has no billing intent',$observed['billing_intent']===null&&$retained->paymentBillingIntent()===null);
    pss_session(2);
    pss_refuse('Catalog administrator cannot hold upgrade billing',fn()=>$hold(),'Your account does not have access to this action.');
    pss_session(1);
    $revoked=false;
    try{cwp_test_owner_revoked(fn()=>$hold());}catch(RuntimeException $e){$revoked=true;}
    pss_ok('Revoked owner cannot hold upgrade billing',$revoked);
    pss_refuse('Billing hold cannot cross customer scope',fn()=>$hold(null,null,2),'The claimed payment attempt is unavailable or has changed.');
    pss_refuse('Billing hold rejects a different attempt',fn()=>$hold(str_repeat('0',64)),'Payment dispatch claim differs from the reviewed reservation.');
    pss_refuse('Billing hold rejects a different review digest',fn()=>$hold(null,str_repeat('0',64)),'Payment dispatch claim differs from the reviewed reservation.');
    $_GET=['support'=>'1'];
    pss_refuse('Support cannot hold upgrade billing',fn()=>$hold(),'Leave support mode before reviewing plan switch payment.');
    $_GET=[];
    query('UPDATE '.table('catalog_products').' SET amount_cents=21000 WHERE id=?',[$annual]);
    pss_refuse('Price drift after claim blocks billing hold',fn()=>$hold(),'The target offer changed; request a new quote.');
    query('UPDATE '.table('catalog_products').' SET amount_cents=20000 WHERE id=?',[$annual]);
    query('UPDATE '.table('software_entitlements').' SET max_installations=3 WHERE license_id=?',[$reserveLicense]);
    pss_refuse('Source drift after claim blocks billing hold',fn()=>$hold(),'Plan switch payment review changed; review the current records again.');
    query('UPDATE '.table('software_entitlements').' SET max_installations=2 WHERE license_id=?',[$reserveLicense]);
    pss_refuse('Billing hold model rejects a different owner',fn()=>$retained->holdPaymentBilling(
        $identity['attempt_id'],'owner:2',gmdate('Y-m-d\TH:i:s\Z')),'Billing intent differs from the claimed payment attempt.');
    $beforeHold=cwp_test_authority_snapshot();
    $holdAuditBefore=(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.hold_billing'])->fetchColumn();
    $held=$hold();
    $retained=$store->load($first->id,1);
    $billingIntent=$retained->paymentBillingIntent();
    $definition=$billingIntent;
    unset($definition['held_at'],$definition['sha256']);
    pss_ok('Billing intent records exact attempt, reviewed target, amount, currency and cadence',
        $held['revision']===5&&$held['state']===PlanSwitch::PAYMENT_PENDING&&$billingIntent===$held['billing_intent']
        &&$billingIntent['attempt_id']===$identity['attempt_id']&&$billingIntent['review_hash']===$firstReview['review_hash']
        &&$billingIntent['client_id']===1&&$billingIntent['source_license_id']===$reserveLicense
        &&$billingIntent['target_product_id']===$annual&&$billingIntent['target_sku']===$first->target['sku']
        &&$billingIntent['target_policy_revision']===1&&$billingIntent['amount_cents']===20000
        &&$billingIntent['currency']==='USD'&&$billingIntent['cadence']==='year'&&$billingIntent['payable']===false
        &&$billingIntent['purpose']==='plan-switch'&&$billingIntent['intent_id']===hash('sha256','cwp-plan-switch-held-billing-v1|'.$identity['attempt_id'])
        &&$billingIntent['sha256']===hash('sha256',json_encode($definition,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))
        &&$retained->history()[4]['evidence']===$billingIntent['sha256']&&$retained->paymentEvidence()===null);
    $afterHold=cwp_test_authority_snapshot();$changedTables=[];
    foreach($beforeHold['tables'] as $name=>$value)if($afterHold['tables'][$name]!==$value)$changedTables[]=$name;
    pss_ok('Billing hold changes only journal and audit, not payable invoice/order/license or private bytes',
        $changedTables===[$prefix.'audit',$prefix.'software_plan_switches']&&$afterHold['files']===$beforeHold['files']
        &&(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.hold_billing'])->fetchColumn()===$holdAuditBefore+1);
    pss_refuse('Repeated billing hold cannot open a second intent',fn()=>$hold(),'The claimed payment attempt is unavailable or has changed.');
    $beforeStatus=cwp_test_authority_snapshot();
    $observed=$status();
    pss_ok('Lost-response recovery retains exact held billing without writes',
        $observed['revision']===5&&$observed['billing_intent']===$billingIntent&&$observed['payment_evidence']===null
        &&cwp_test_authority_snapshot()===$beforeStatus);
    // Add isolated invoice storage without modifying or adopting old switch history.
    $bind=static fn(?string $attemptId=null,?string $digest=null,int $client=1):array=>software_plan_switch_owner_payment_bind_invoice(
        $first->id,$client,5,$first->quoteHash(),1,$digest??$firstReview['review_hash'],$attemptId??$identity['attempt_id']);
    pss_ok('Existing plan switch histories do not implicitly activate invoice storage',
        !software_plan_switch_invoice_ready()&&$observed['held_invoice']===null);
    pss_refuse('Invoice binding requires explicitly prepared storage',fn()=>$bind(),'Held plan switch invoice storage is unavailable.');
    pss_session(2);
    pss_refuse('Catalog administrator cannot prepare held invoices',fn()=>software_plan_switch_invoice_prepare(),'Your account does not have access to this action.');
    pss_session(1);
    $_GET=['support'=>'1'];
    pss_refuse('Support cannot prepare held invoices',fn()=>software_plan_switch_invoice_prepare(),'Leave support mode before preparing plan switch invoices.');
    $_GET=[];
    db()->exec($store->invoiceSchema());
    pss_refuse('Unmarked invoice store is not adopted',fn()=>software_plan_switch_invoice_prepare(),
        'Unrecognized or populated plan switch storage; preserve and review it.');
    save_setting('software_plan_switch_invoice_pending','1');
    $priorHistory=cwp_test_authority_snapshot()['tables'][$prefix.'software_plan_switches'];
    software_plan_switch_invoice_prepare();
    pss_ok('Interrupted empty invoice storage resumes without changing old histories',
        software_plan_switch_invoice_ready()&&setting('software_plan_switch_invoice_version')==='1'
        &&setting('software_plan_switch_invoice_pending')===''&&cwp_test_authority_snapshot()['tables'][$prefix.'software_plan_switches']===$priorHistory);
    $beforeSetup=cwp_test_authority_snapshot();
    software_plan_switch_invoice_prepare();
    pss_ok('Repeated invoice preparation is a no-op',cwp_test_authority_snapshot()===$beforeSetup);
    db()->exec('ALTER TABLE '.table('software_plan_switch_invoices').' ADD COLUMN unexpected INT NULL');
    pss_ok('Drifted invoice schema is unavailable',!software_plan_switch_invoice_ready());
    pss_refuse('Established drifted invoice storage is preserved',fn()=>software_plan_switch_invoice_prepare(),
        'Established plan switch storage is inconsistent; preserve and review it.');
    db()->exec('ALTER TABLE '.table('software_plan_switch_invoices').' DROP COLUMN unexpected');
    pss_ok('Restored invoice schema is ready',software_plan_switch_invoice_ready());
    pss_ok('Both complete stores permit normal history replay',software_plan_switch_checkout_ready());
    save_setting('software_plan_switch_invoice_version','');
    pss_refuse('Unmarked invoice history blocks enrollment',fn()=>software_plan_switch_checkout_ready(),$reviewStorage);
    db()->exec('RENAME TABLE '.table('software_plan_switch_invoices').' TO '.table('fixture_saved_invoices'));
    try{
        pss_refuse('Invoice completion audit alone blocks enrollment',fn()=>software_plan_switch_checkout_ready(),$reviewStorage);
        pss_refuse('Completed invoices cannot be silently recreated',fn()=>software_plan_switch_invoice_prepare(),
            'Restore the original held invoice records before preparing storage.');
    }finally{
        db()->exec('RENAME TABLE '.table('fixture_saved_invoices').' TO '.table('software_plan_switch_invoices'));
        save_setting('software_plan_switch_invoice_version','1');
    }
    pss_ok('Restoring the original invoice table and marker restores verification',software_plan_switch_checkout_ready());
    $beforeView=cwp_test_authority_snapshot();
    $intentPanel=$renderReports();
    pss_ok('Uninvoiced billing intent stays visible without payment actions or database writes',
        str_contains($intentPanel,'These changes have no matching held invoice.')
        &&str_contains($intentPanel,'Quote <code>'.esc($first->id).'</code>')
        &&str_contains($intentPanel,'Revision 5')
        &&!str_contains(explode('</aside>',explode('id="switch-recovery-title"',$intentPanel,2)[1]??'',2)[0],'<form')
        &&cwp_test_authority_snapshot()===$beforeView);
    pss_session(2);
    pss_refuse('Catalog administrator cannot bind invoice',fn()=>$bind(),'Your account does not have access to this action.');
    pss_session(1);
    $revoked=false;
    try{cwp_test_owner_revoked(fn()=>$bind());}catch(RuntimeException $e){$revoked=true;}
    pss_ok('Revoked owner cannot bind invoice',$revoked);
    pss_refuse('Invoice binding cannot cross customer scope',fn()=>$bind(null,null,2),'The held billing intent is unavailable or has changed.');
    pss_refuse('Invoice binding rejects a different attempt',fn()=>$bind(str_repeat('0',64)),'Payment dispatch claim differs from the reviewed reservation.');
    $_GET=['support'=>'1'];
    pss_refuse('Support cannot bind invoice',fn()=>$bind(),'Leave support mode before reviewing plan switch payment.');
    $_GET=[];
    query('UPDATE '.table('catalog_products').' SET amount_cents=21000 WHERE id=?',[$annual]);
    pss_refuse('Price drift after hold blocks invoice binding',fn()=>$bind(),'The target offer changed; request a new quote.');
    query('UPDATE '.table('catalog_products').' SET amount_cents=20000 WHERE id=?',[$annual]);
    query('UPDATE '.table('software_entitlements').' SET max_installations=3 WHERE license_id=?',[$reserveLicense]);
    pss_refuse('Source drift after hold blocks invoice binding',fn()=>$bind(),'Plan switch payment review changed; review the current records again.');
    query('UPDATE '.table('software_entitlements').' SET max_installations=2 WHERE license_id=?',[$reserveLicense]);
    $staged=$store->load($first->id,1);
    $staged->bindHeldInvoice($identity['attempt_id'],'owner:1',gmdate('Y-m-d\TH:i:s\Z'));
    $beforeInvoice=cwp_test_authority_snapshot();
    $refused=false;
    try{$store->append(5,$staged);}catch(LogicException $e){$refused=$e->getMessage()==='Held invoice binding requires an active transaction.';}
    pss_ok('Invoice primitive requires an enclosing transaction',$refused&&cwp_test_authority_snapshot()===$beforeInvoice);
    db()->beginTransaction();
    $store->append(5,$staged);
    pss_ok('Invoice row and journal binding exist within one transaction',
        $store->load($first->id,1)->paymentHeldInvoice()===$staged->paymentHeldInvoice());
    db()->rollBack();
    pss_ok('Rollback removes both invoice row and journal transition',cwp_test_authority_snapshot()===$beforeInvoice);
    $invoiceAuditBefore=(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.bind_invoice'])->fetchColumn();
    $bound=$bind();
    $retained=$store->load($first->id,1);
    $heldInvoice=$retained->paymentHeldInvoice();
    $invoiceDocument=$heldInvoice;unset($invoiceDocument['sha256']);
    $row=one('SELECT * FROM '.table('software_plan_switch_invoices').' WHERE switch_id=?',[$first->id]);
    pss_ok('Held invoice is uniquely and exactly bound to intent, price and journal',
        $bound['revision']===6&&$bound['state']===PlanSwitch::PAYMENT_PENDING&&$bound['held_invoice']===$heldInvoice
        &&$heldInvoice['intent_id']===$billingIntent['intent_id']&&$heldInvoice['intent_sha256']===$billingIntent['sha256']
        &&$heldInvoice['invoice_id']===hash('sha256','cwp-plan-switch-held-invoice-v1|'.$billingIntent['intent_id'])
        &&$heldInvoice['amount_cents']===20000&&$heldInvoice['currency']==='USD'&&$heldInvoice['cadence']==='year'
        &&$heldInvoice['units']===1&&$heldInvoice['status']==='held'&&$heldInvoice['payable']===false
        &&$row['invoice_id']===$heldInvoice['invoice_id']&&$row['attempt_id']===$identity['attempt_id']&&(int)$row['client_id']===1
        &&$row['document_json']===json_encode($heldInvoice,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)
        &&$row['document_hash']===$heldInvoice['sha256']
        &&$row['document_hash']===hash('sha256',json_encode($invoiceDocument,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES))
        &&$retained->history()[5]['evidence']===$heldInvoice['sha256']&&$retained->paymentEvidence()===null);
    $afterInvoice=cwp_test_authority_snapshot();$changedTables=[];
    foreach($beforeInvoice['tables'] as $name=>$value)if($afterInvoice['tables'][$name]!==$value)$changedTables[]=$name;
    pss_ok('Invoice binding only writes isolated invoice, journal and audit; no ordinary payable invoice, order or grant',
        $changedTables===[$prefix.'audit',$prefix.'software_plan_switch_invoices',$prefix.'software_plan_switches']
        &&$afterInvoice['files']===$beforeInvoice['files']
        &&(int)query('SELECT COUNT(*) FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.bind_invoice'])->fetchColumn()===$invoiceAuditBefore+1);
    $beforeView=cwp_test_authority_snapshot();
    $invoicePanel=$renderReports();
    pss_ok('An exact held invoice replaces the unmatched warning without changing history',
        !str_contains($invoicePanel,'Quote <code>'.esc($first->id).'</code>')
        &&str_contains($invoicePanel,'Quote '.esc($first->id).'. No payment or license change is authorized')
        &&cwp_test_authority_snapshot()===$beforeView);
    pss_refuse('Repeated invoice binding cannot create a second invoice',fn()=>$bind(),'The held billing intent is unavailable or has changed.');
    $beforeStatus=cwp_test_authority_snapshot();
    $observed=$status();
    pss_ok('Exact held invoice recoverable without writes',$observed['revision']===6&&$observed['held_invoice']===$heldInvoice
        &&cwp_test_authority_snapshot()===$beforeStatus);
    query('UPDATE '.table('software_plan_switch_invoices').' SET document_hash=? WHERE switch_id=?',[str_repeat('0',64),$first->id]);
    pss_refuse('Invoice readback rejects changed stored digest',fn()=>$status(),
        'Held plan switch invoice differs from the retained journal; preserve and review it.');
    query('UPDATE '.table('software_plan_switch_invoices').' SET document_hash=? WHERE switch_id=?',[$heldInvoice['sha256'],$first->id]);
    query('UPDATE '.table('software_plan_switch_invoices').' SET document_json=? WHERE switch_id=?',['{}',$first->id]);
    pss_refuse('Invoice readback rejects changed stored document',fn()=>$status(),
        'Held plan switch invoice differs from the retained journal; preserve and review it.');
    query('UPDATE '.table('software_plan_switch_invoices').' SET document_json=? WHERE switch_id=?',[$row['document_json'],$first->id]);
    pss_ok('Restored exact invoice matches the original status',$status()===$observed);
    // An accepted portal decision must never create a partial attempt.
    $conflict=$share('portal-conflict-001');
    $login(1);
    $submit($conflict,'accept');
    pss_session(1);
    pss_refuse('Separate payment history blocks a portal hold for the same source',
        fn()=>software_plan_switch_portal_invoice($conflict->id,1,$conflict->quoteHash()),
        'Another plan switch has payment history for this license; reconcile it first.');
    $portalKey=license_create(1,'SOFTWARE-PS-SOURCE',1);
    $portalLicense=(int)one('SELECT id FROM '.table('website_licenses').' WHERE license_key=?',[$portalKey])['id'];
    query('INSERT INTO '.table('software_entitlements').' (license_id,license_type,licensee,expires_at,updates_until,max_installations,policy_revision,issued_by,purpose,invoice_id,unit_number,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
        [$portalLicense,'standard','Portal hold buyer',null,null,2,1,1,'',null,null,gmdate('Y-m-d H:i:s')]);
    $portalPolicy=$policy;
    $portalPolicy['policy_hash']=software_plan_switch_portal_digest('portal-invoice-001',catalog_quote($products[1],1,1),
        software_product_policy_current_snapshot(software_product_policy($products[1])));
    $portal=software_plan_switch_owner_quote('portal-invoice-001',1,$portalLicense,$products[1],1,1,$portalPolicy,true);
    $login(1);
    $submit($portal,'accept');
    pss_session(1);
    $portalHold=static fn(?string $digest=null):array=>software_plan_switch_portal_invoice(
        $portal->id,1,$portal->quoteHash(),$digest);
    $beforePortal=cwp_test_authority_snapshot();
    $portalReview=$portalHold();
    pss_ok('Portal hold review binds the displayed terms without writing an attempt',
        $portalReview['terms']==='Synthetic terms'&&$portalReview['source_license']===$portalLicense
        &&$portalReview['target_period_amount_cents']===2000&&$beforePortal===cwp_test_authority_snapshot());
    $retain=static fn():array=>$portalHold($portalReview['review_hash']);
    $receiptDetail=$portal->id.' '.$portal->quoteHash();
    $receiptAction='license.software.plan_switch.portal_accept';
    $receiptId=(int)one('SELECT id FROM '.table('audit').' WHERE user_id=1 AND action=? AND detail=?',
        [$receiptAction,$receiptDetail])['id'];
    $changeReceipt=static fn(int $client,string $action,string $detail)=>query(
        'UPDATE '.table('audit').' SET user_id=?,action=?,detail=? WHERE id=?',[$client,$action,$detail,$receiptId]);
    $missingDecision='The customer acceptance receipt could not be verified. Preserve the quote for review.';
    $_SESSION['software_switch_invoice_review']=['token'=>str_repeat('b',64),'expires'=>time()+600,
        'authority'=>hash('sha256',(string)staff_owner('')['auth_version']),'data'=>$portalReview];
    $fresh=$renderReports();
    pss_ok('Matching receipt retains the current invoice confirmation',str_contains($fresh,'value="software_switch_invoice_hold"')
        &&str_contains($fresh,'Review held invoice for portal-invoice-001'));
    $changeReceipt(2,$receiptAction,$receiptDetail);
    $stale=$renderReports();
    pss_ok('Receipt change removes the cached confirmation and review action on refresh',
        !isset($_SESSION['software_switch_invoice_review'])&&str_contains($stale,'Invoice review expired or changed.')
        &&!str_contains($stale,'value="software_switch_invoice_hold"')&&!str_contains($stale,'Review held invoice for portal-invoice-001'));
    foreach([[2,$receiptAction,$receiptDetail,'Different customer'],[1,'license.software.plan_switch.accept',$receiptDetail,'Internal decision'],
        [1,$receiptAction,strtoupper($receiptDetail),'Different reference bytes'],[1,$receiptAction,$receiptDetail.' ','Trailing space'],
        [1,'license.software.plan_switch.portal_decline',$receiptDetail,'Declined receipt']] as [$who,$action,$detail,$reason]){
        $changeReceipt($who,$action,$detail);
        pss_refuse($reason.' prevents portal invoice review',$portalHold,$missingDecision);
        pss_refuse($reason.' after review prevents a new hold',$retain,$missingDecision);
    }
    $changeReceipt(1,$receiptAction,$receiptDetail);
    foreach(['portal_accept','portal_decline'] as $action){
        license_audit(1,'software.plan_switch.'.$action,$receiptDetail);
        $extra=(int)db()->lastInsertId();
        pss_refuse('Ambiguous decision blocks the hold '.$action,$retain,$missingDecision);
        query('DELETE FROM '.table('audit').' WHERE id=? AND detail=?',[$extra,$receiptDetail]);
    }
    pss_ok('A restored unique matching receipt returns the exact review',$portalHold()===$portalReview);
    pss_session(2);
    pss_refuse('Catalog administrator cannot place the reviewed hold',$retain,'Your account does not have access to this action.');
    pss_session(1);
    pss_refuse('Wrong review cannot reserve a payment',fn()=>$portalHold(str_repeat('0',64)),
        'Plan switch payment review changed; review the current records again.');
    query('UPDATE '.table('catalog_products').' SET terms=? WHERE id=?',['Revised terms',$products[1]]);
    pss_refuse('Same price with changed customer terms blocks initial review',$portalHold,
        'The accepted terms are no longer current. Request a new quote.');
    pss_refuse('Changed terms block the entire hold after review',$retain,
        'The accepted terms are no longer current. Request a new quote.');
    query('UPDATE '.table('catalog_products').' SET terms=? WHERE id=?',['Synthetic terms',$products[1]]);
    $beforeFault=cwp_test_authority_snapshot();
    db()->exec('CREATE TRIGGER pssetupci_test_refuse_invoice BEFORE INSERT ON '.table('software_plan_switch_invoices')
        ." FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic final invoice failure'");
    $refused=false;
    try{$retain();}catch(PDOException $e){$refused=$e->getCode()==='45000'&&str_contains($e->getMessage(),'Synthetic final invoice failure');}
    finally{db()->exec('DROP TRIGGER pssetupci_test_refuse_invoice');}
    pss_ok('Late invoice failure rolls back reservation, claim, billing intent and audits',
        $refused&&!db()->inTransaction()&&$beforeFault===cwp_test_authority_snapshot());
    $held=$retain();
    $recovered=software_plan_switch_owner_payment_status($portal->id,1,$portal->quoteHash(),$held['reservation']['attempt_id']);
    pss_ok('A single confirmed portal hold retains exactly one recoverable non-payable attempt',
        $held['revision']===6&&$held['state']===PlanSwitch::PAYMENT_PENDING
        &&$held['held_invoice']['payable']===false&&$held['held_invoice']['status']==='held'
        &&$held['held_invoice']['attempt_id']===$held['reservation']['attempt_id']
        &&$held['held_invoice']['review_hash']===$portalReview['review_hash']
        &&$recovered['held_invoice']===$held['held_invoice']&&$recovered['payment_evidence']===null
        &&$recovered['sandbox_binding']===null);
    pss_refuse('Replay cannot duplicate the held attempt',$retain,'The accepted plan switch is unavailable or has changed.');
    $login(1);
    $beforeStatus=cwp_test_authority_snapshot();
    $cards=$customerStatus();
    pss_ok('A separate uncertain attempt cannot erase verified held invoices or reveal internal identifiers',
        substr_count($cards,'data-plan-change-interrupted')===1&&!str_contains($cards,$competitor->id)
        &&str_contains($cards,'Quote reference '.$portal->id));
    pss_ok('Primary customer sees the retained invoice price without payment controls',
        str_contains($cards,'Quote reference '.$portal->id)&&str_contains($cards,'USD 20.00')
        &&str_contains($cards,'Plan change on hold')&&str_contains($cards,'Do not pay again.')
        &&!str_contains($cards,'<form')&&!str_contains($cards,'<a ')&&!str_contains($cards,'<button')
        &&!str_contains($cards,$held['held_invoice']['attempt_id'])&&!str_contains($cards,$held['held_invoice']['sha256'])
        &&!str_contains($cards,$portal->quoteHash())&&!str_contains($cards,$private->id)
        &&str_contains(software_portal_quotes(1),$cards)&&$beforeStatus===cwp_test_authority_snapshot());
    query('UPDATE '.table('catalog_products').' SET terms=? WHERE id=?',['Revised terms',$products[1]]);
    pss_ok('Catalog drift cannot hide an existing payment hold',str_contains(software_portal_quotes(1),$cards));
    query('UPDATE '.table('catalog_products').' SET terms=? WHERE id=?',['Synthetic terms',$products[1]]);
    $login(2);
    pss_ok('Another customer cannot see held changes',$customerStatus(2)==='');
    $primaryOnly='Sign in as the selected primary client outside support access.';
    pss_refuse('Another customer cannot request the original status',$customerStatus,$primaryOnly);
    $login(1);
    $_SESSION['contact_id']=1;
    pss_refuse('Delegated contacts cannot read payment holds',$customerStatus,$primaryOnly);
    pss_refuse('Delegated contacts cannot read quote decisions',fn()=>software_portal_decisions(1,['software'=>1]),$primaryOnly);
    $login(1);
    $_GET['support']='1';
    pss_refuse('Support sessions cannot read payment holds',$customerStatus,$primaryOnly);
    pss_refuse('Support sessions cannot read quote decisions',fn()=>software_portal_decisions(1,['software'=>1]),$primaryOnly);
    pss_session(1);
    // Prepare a disposable encrypted sandbox configuration. No real provider
    // operation is performed: all reporting traffic below uses a CLI fixture.
    require_once CWP_CODE_ROOT.'/app/billing/payments.php';
    save_setting('payments_schema_version','2');
    save_setting('software_gateway_mode','sandbox');
    $_SERVER['DOCUMENT_ROOT']=CWP_ROOT;
    $sandboxCredentials=['api_login_id'=>'synthetic_ps_sandbox','transaction_key'=>'1234567890abcdef',
        'signature_key'=>str_repeat('a',128),'public_client_key'=>'synthetic-public'];
    $sealed=payments_seal('sandbox',$sandboxCredentials);
    query('INSERT INTO '.table('payment_gateways').' (environment,credentials,revision,validation,updated_at) VALUES (?,?,?,?,?)',
        ['sandbox',$sealed,1,'authenticated',gmdate('Y-m-d H:i:s')]);
    $previousHttps=$_SERVER['HTTPS']??null;
    $_SERVER['HTTPS']='on';
    $formHtml=$renderReports();
    $projection=software_plan_switch_sandbox_public_context(1);
    pss_ok('Portal sandbox form offers an explicit merchant pin without rendering credentials',
        $projection===['revision'=>1,'account_sha256'=>hash('sha256','sandbox|synthetic_ps_sandbox')]
        &&str_contains($formHtml,'value="software_switch_sandbox_bind"')
        &&str_contains($formHtml,$projection['account_sha256'])
        &&!str_contains($formHtml,$sandboxCredentials['api_login_id'])&&!str_contains($formHtml,$sandboxCredentials['transaction_key'])
        &&!str_contains($formHtml,$sealed));
    $pinPortal=static fn(string $account):array=>software_plan_switch_portal_sandbox_bind(
        $portal->id,1,$portal->quoteHash(),$held['reservation']['attempt_id'],1,$account);
    $changeReceipt(2,$receiptAction,$receiptDetail);
    $unverified=software_plan_switch_owner_payment_status($portal->id,1,$portal->quoteHash(),$held['reservation']['attempt_id']);
    pss_ok('Missing portal receipt preserves the exact held invoice for reconciliation',
        $recovered['portal_consent']&&!$unverified['portal_consent']&&$unverified['held_invoice']===$held['held_invoice']
        &&$unverified['payment_evidence']===null&&str_contains($renderReports(),'data-consent-review'));
    pss_refuse('A missing receipt prevents binding another account to a portal hold',
        fn()=>$pinPortal($projection['account_sha256']),$missingDecision);
    $changeReceipt(1,$receiptAction,$receiptDetail);
    pss_refuse('Changed account fingerprint blocks portal sandbox binding',fn()=>$pinPortal(str_repeat('0',64)),
        'The sandbox merchant changed. Review the account again.');
    pss_session(2);
    pss_refuse('Catalog administrator cannot expose sandbox account projection',fn()=>software_plan_switch_sandbox_public_context(1),
        'Your account does not have access to this action.');
    pss_session(1);
    $portalPin=$pinPortal($projection['account_sha256']);
    pss_ok('Portal pins the exact authenticated sandbox to the retained held attempt',
        $portalPin['revision']===7&&$portalPin['sandbox_binding']['invoice_id']===$held['held_invoice']['invoice_id']
        &&$portalPin['sandbox_binding']['attempt_id']===$held['reservation']['attempt_id']);
    pss_refuse('A bound portal invoice cannot switch merchants',fn()=>$pinPortal($projection['account_sha256']),
        'Review the current unbound held invoice.');
    $formHtml=$renderReports();
    pss_ok('Reporting screen renders the bound invoice and customer without any checkout control',
        str_contains($formHtml,'value="software_switch_sandbox_report"')&&str_contains($formHtml,$portalPin['sandbox_binding']['merchant_reference'])
        &&str_contains($formHtml,$portalPin['sandbox_binding']['customer_reference'])&&!str_contains($formHtml,'createTransactionRequest'));
    $_SERVER['HTTPS']='off';
    $insecure=$renderReports();
    pss_ok('Plain HTTP never offers a sandbox transaction input',
        !str_contains($insecure,'value="software_switch_sandbox_report"')&&!str_contains($insecure,'value="software_switch_sandbox_bind"'));
    if($previousHttps===null)unset($_SERVER['HTTPS']);else $_SERVER['HTTPS']=$previousHttps;
    $bindSandbox=static fn(int $gatewayRevision=1,int $client=1):array=>software_plan_switch_owner_payment_bind_sandbox(
        $first->id,$client,6,$first->quoteHash(),1,$firstReview['review_hash'],$identity['attempt_id'],$gatewayRevision);
    pss_refuse('Wrong gateway revision cannot bind sandbox readback',fn()=>$bindSandbox(2),
        'Review the currently authenticated sandbox gateway revision.');
    pss_refuse('Sandbox binding cannot cross customer scope',fn()=>$bindSandbox(1,2),'The held invoice is unavailable or has changed.');
    save_setting('software_gateway_mode','production');
    pss_refuse('Production gateway mode cannot bind sandbox readback',fn()=>$bindSandbox(),'Sandbox readback requires sandbox gateway mode.');
    save_setting('software_gateway_mode','sandbox');
    pss_session(2);
    pss_refuse('Catalog administrator cannot bind sandbox readback',fn()=>$bindSandbox(),'Your account does not have access to this action.');
    pss_session(1);
    $beforeSandbox=cwp_test_authority_snapshot();
    $boundSandbox=$bindSandbox();
    $retained=$store->load($first->id,1);
    $sandboxBinding=$retained->paymentSandboxBinding();
    pss_ok('Sandbox binding retains account revision, invoice, customer and amount without secrets',
        $boundSandbox['revision']===7&&$boundSandbox['sandbox_binding']===$sandboxBinding
        &&$sandboxBinding['account_sha256']===hash('sha256','sandbox|synthetic_ps_sandbox')&&$sandboxBinding['gateway_revision']===1
        &&$sandboxBinding['invoice_id']===$heldInvoice['invoice_id']&&$sandboxBinding['invoice_sha256']===$heldInvoice['sha256']
        &&$sandboxBinding['merchant_reference']==='PS'.substr($heldInvoice['invoice_id'],0,18)
        &&$sandboxBinding['customer_reference']==='CWP1'&&$sandboxBinding['amount_cents']===20000
        &&!str_contains(json_encode($sandboxBinding,JSON_THROW_ON_ERROR),'synthetic_ps_sandbox')
        &&!str_contains(json_encode($sandboxBinding,JSON_THROW_ON_ERROR),$sandboxCredentials['transaction_key']));
    $afterSandbox=cwp_test_authority_snapshot();$changedTables=[];
    foreach($beforeSandbox['tables'] as $name=>$value)if($afterSandbox['tables'][$name]!==$value)$changedTables[]=$name;
    pss_ok('Sandbox binding changes only plan switch journal and audit',
        $changedTables===[$prefix.'audit',$prefix.'software_plan_switches']&&$beforeSandbox['files']===$afterSandbox['files']);
    pss_refuse('Repeated sandbox binding cannot reassign the merchant',fn()=>$bindSandbox(),'The held invoice is unavailable or has changed.');
    $transaction='910000123';
    $merchant=['messages'=>['resultCode'=>'Ok','message'=>[['code'=>'I00001']]],'isTestMode'=>false,'currencies'=>['USD']];
    $details=['messages'=>$merchant['messages'],'transaction'=>[
        'transId'=>$transaction,'transactionType'=>'authCaptureTransaction','transactionStatus'=>'settledSuccessfully','responseCode'=>1,
        'order'=>['invoiceNumber'=>$sandboxBinding['merchant_reference']],'customer'=>['id'=>'CWP1'],
        'authAmount'=>'200.00','settleAmount'=>'200.00']];
    $calls=[];
    $transport=static function(string $body)use(&$calls,$merchant,$details,$sandboxCredentials,$transaction):array{
        $request=json_decode($body,true,16,JSON_THROW_ON_ERROR);$method=array_key_first($request);
        $calls[]=$method;
        if(($request[$method]['merchantAuthentication']??null)!==['name'=>$sandboxCredentials['api_login_id'],'transactionKey'=>$sandboxCredentials['transaction_key']]){
            throw new RuntimeException('Unexpected synthetic merchant.');
        }
        if($method==='getMerchantDetailsRequest')return [200,json_encode($merchant,JSON_THROW_ON_ERROR)];
        if($method==='getTransactionDetailsRequest'&&($request[$method]['transId']??null)===$transaction)return [200,json_encode($details,JSON_THROW_ON_ERROR)];
        throw new RuntimeException('Unexpected synthetic reporting request.');
    };
    $readSandbox=static fn():array=>software_plan_switch_owner_sandbox_readback(
        $first->id,1,$first->quoteHash(),$identity['attempt_id'],$transaction,'',$transport);
    $beforeRead=cwp_test_authority_snapshot();
    $proof=$readSandbox();
    pss_ok('Sandbox readback uses reporting calls only and exact redacted settled proof',
        $calls===['getMerchantDetailsRequest','getTransactionDetailsRequest']&&$proof['environment']==='sandbox'
        &&$proof['binding_sha256']===$sandboxBinding['sha256']&&$proof['amount_cents']===20000
        &&$proof['invoice_id']===$heldInvoice['invoice_id']&&$proof['transaction_status']==='settledSuccessfully'
        &&$proof['settlement_authorized']===false&&!str_contains(json_encode($proof,JSON_THROW_ON_ERROR),$transaction)
        &&$status()['payment_evidence']===null&&cwp_test_authority_snapshot()===$beforeRead);
    $auditRead=static fn():array=>software_plan_switch_owner_sandbox_readback(
        $first->id,1,$first->quoteHash(),$identity['attempt_id'],$transaction,'',$transport,true);
    $calls=[];
    $audited=$auditRead();
    $auditedAgain=$auditRead();
    $matches=all('SELECT detail FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.fixture_match']);
    pss_ok('Repeated reporting is read only at the gateway with one redacted fixture observation',
        $calls===['getMerchantDetailsRequest','getTransactionDetailsRequest','getMerchantDetailsRequest','getTransactionDetailsRequest']
        &&$audited===$proof&&$auditedAgain===$proof&&count($matches)===1
        &&$matches[0]['detail']==='Attempt '.$identity['attempt_id'].' binding '.$sandboxBinding['sha256'].' proof '.$proof['sha256']
        &&!str_contains($matches[0]['detail'],$transaction)&&!str_contains($matches[0]['detail'],$sandboxCredentials['api_login_id'])
        &&!one('SELECT id FROM '.table('audit').' WHERE action=?',['license.software.plan_switch.sandbox_match'])
        &&$status()['payment_evidence']===null&&$status()['state']===PlanSwitch::PAYMENT_PENDING);
    $changedAfterReport=cwp_test_authority_snapshot();
    $touched=[];
    foreach($beforeRead['tables'] as $name=>$value)if($changedAfterReport['tables'][$name]!==$value)$touched[]=$name;
    pss_ok('Only the audit changed on a recorded sandbox match',
        $touched===[$prefix.'audit']&&$beforeRead['files']===$changedAfterReport['files']);
    // Disposable audit fixtures exercise historical rendering without a provider request.
    $observe=static fn():array=>software_plan_switch_sandbox_observations($identity['attempt_id'],$sandboxBinding['sha256']);
    pss_ok('Fixture observations cannot approve a sandbox match or raise a real conflict',
        $observe()===['last'=>null,'review'=>false]&&!str_contains($renderReports(),'Last recorded sandbox match'));
    $portalObservation=static fn():array=>software_plan_switch_sandbox_observations(
        $held['reservation']['attempt_id'],$portalPin['sandbox_binding']['sha256']);
    $originalDetail=$matches[0]['detail'];
    $recordObservation=static fn(string $detail)=>license_audit(1,'software.plan_switch.sandbox_match',$detail);
    $recordObservation($originalDetail);
    $recordObservation($originalDetail);
    $single=$observe();
    pss_ok('Duplicate audit copies of one proof are a single historical observation',
        $single['last']!==null&&!$single['review']&&str_contains($renderReports(),'Last recorded sandbox match'));
    $secondDetails=$details;
    $secondDetails['transaction']['transId']='910000125';
    $secondProof=software_plan_switch_sandbox_proof($sandboxBinding,'910000125',$merchant,$secondDetails);
    $secondDetail=str_replace($proof['sha256'],$secondProof['sha256'],$originalDetail);
    $recordObservation($secondDetail);
    $recordObservation($originalDetail);
    $conflictHtml=$renderReports();
    pss_ok('Two distinct settlements for one pinned invoice demand visible reconciliation even after replay',
        $secondDetail!==$originalDetail&&$observe()['review']&&$portalObservation()===['last'=>null,'review'=>false]
        &&substr_count($conflictHtml,'<details open><summary>Reconciliation required')===1
        &&str_contains($conflictHtml,'Check for duplicate settlements')&&!str_contains($conflictHtml,'Last recorded sandbox match')
        &&!str_contains($conflictHtml,$secondProof['sha256'])&&!str_contains($conflictHtml,'910000125')
        &&$status()['payment_evidence']===null&&$status()['state']===PlanSwitch::PAYMENT_PENDING);
    $recordObservation('Attempt '.$held['reservation']['attempt_id'].' binding '.$portalPin['sandbox_binding']['sha256'].' proof malformed');
    pss_ok('An unreadable observation never renders as a matched settlement',
        $portalObservation()['review']&&substr_count($renderReports(),'Check for duplicate settlements')===2);
    $wrongTx=static fn():array=>software_plan_switch_owner_sandbox_readback(
        $portal->id,1,$portal->quoteHash(),$held['reservation']['attempt_id'],$transaction,'',$transport,true);
    pss_refuse('A report for another attempt cannot create a match',$wrongTx,
        'Sandbox transaction is not an exact settled readback for this held invoice.');
    foreach([
        ['transactionStatus','capturedPendingSettlement'],['transId','910000124'],['responseCode',2],
        ['authAmount','199.99'],['settleAmount','200.01'],['currencyCode','EUR'],
        ['order',['invoiceNumber'=>'PSdifferent']],['customer',['id'=>'CWP2']],['splitTenderId','123'],
        ['subscription',['id'=>'123']],['transactionType','refundTransaction']
    ] as [$field,$value]){
        $altered=$details;$altered['transaction'][$field]=$value;
        pss_refuse('Sandbox proof refuses mismatched '.$field,fn()=>software_plan_switch_sandbox_proof($sandboxBinding,$transaction,$merchant,$altered),
            'Sandbox transaction is not an exact settled readback for this held invoice.');
    }
    $wrongMerchant=$merchant;$wrongMerchant['currencies']=['USD','EUR'];
    pss_refuse('Sandbox proof refuses non-USD-only merchant',fn()=>software_plan_switch_sandbox_proof($sandboxBinding,$transaction,$wrongMerchant,$details),
        'Sandbox merchant could not be verified as USD-only with test mode off.');
    query('UPDATE '.table('payment_gateways').' SET revision=2 WHERE environment=?',['sandbox']);
    $priorCalls=count($calls);
    pss_refuse('Readback refuses changed authenticated gateway revision before provider contact',fn()=>$readSandbox(),
        'Review the currently authenticated sandbox gateway revision.');
    pss_ok('Changed revision caused no reporting request',count($calls)===$priorCalls);
    query('UPDATE '.table('payment_gateways').' SET revision=1 WHERE environment=?',['sandbox']);
    $blocked=false;
    try{$retained->recordPayment('paid',$proof['sha256'],'gateway:synthetic',gmdate('Y-m-d\TH:i:s\Z'));}
    catch(LogicException $e){$blocked=$e->getMessage()==='Sandbox readback cannot settle a real plan switch.';}
    pss_ok('Even a matching sandbox proof cannot mark the journal paid',$blocked&&$retained->paymentEvidence()===null);
    // Revoke the authenticated gateway between the two reporting requests.
    $driftCalls=0;
    $driftTransport=static function(string $body)use(&$driftCalls,$transport):array{
        $driftCalls++;
        $response=$transport($body);
        query('UPDATE '.table('payment_gateways').' SET revision=2 WHERE environment=?',['sandbox']);
        return $response;
    };
    $refused=false;
    try{
        software_plan_switch_owner_sandbox_readback($first->id,1,$first->quoteHash(),$identity['attempt_id'],$transaction,'',$driftTransport,true);
    }catch(RuntimeException $e){$refused=$e->getMessage()==='Review the currently authenticated sandbox gateway revision.';}
    finally{query('UPDATE '.table('payment_gateways').' SET revision=1 WHERE environment=?',['sandbox']);}
    pss_ok('Mid-readback gateway drift prevents transaction lookup',$refused&&$driftCalls===1);
    $mark=static fn(int $revision=7,?string $document=null,string $reason='duplicate')=>
        software_plan_switch_flag_payment($first->id,1,$first->quoteHash(),$identity['attempt_id'],$document??$heldInvoice['sha256'],$revision,$reason);
    $staleHold='The held invoice changed or is already under review. Reload its history.';
    pss_ok('Owner review form pins the immutable held invoice',str_contains($renderReports(),'value="software_switch_flag_payment"')
        &&str_contains($renderReports(),$heldInvoice['sha256']));
    pss_session(2);
    pss_refuse('Delegated catalog administrator cannot flag payments',$mark,'Your account does not have access to this action.');
    pss_session(1);
    $_GET['support']='1';
    pss_refuse('Support mode blocks payment review',$mark,'Leave support mode before reviewing plan switch payment.');
    unset($_GET['support']);
    pss_refuse('Stale payment revision cannot flag a bound invoice',fn()=>$mark(6),$staleHold);
    pss_refuse('Forged invoice digest cannot flag payment',fn()=>$mark(7,str_repeat('0',64)),$staleHold);
    pss_refuse('Review cannot accept arbitrary evidence',fn()=>$mark(7,null,'paid'),'Select a reason and review the exact held invoice.');
    $beforeFlag=cwp_test_authority_snapshot();
    $mark();
    $afterFlag=cwp_test_authority_snapshot();
    foreach(['audit','software_plan_switches'] as $allowed){
        pss_ok('Escalation records '.$allowed,$afterFlag['tables'][$prefix.$allowed]!==$beforeFlag['tables'][$prefix.$allowed]);
        unset($beforeFlag['tables'][$prefix.$allowed],$afterFlag['tables'][$prefix.$allowed]);
    }
    pss_ok('Flagging changes only the journal and audit log',$beforeFlag===$afterFlag);
    $reviewEvidence=$status()['payment_evidence'];
    $reviewLog=one('SELECT user_id,detail FROM '.table('audit').' WHERE action=? ORDER BY id DESC LIMIT 1',['license.software.plan_switch.review']);
    pss_ok('Uncertain outcome retains exact actor and audit evidence',
        $reviewEvidence['outcome']==='unknown'&&(int)$reviewLog['user_id']===1
        &&$reviewLog['detail']==='Attempt '.$identity['attempt_id'].' reason duplicate evidence '.$reviewEvidence['sha256']);
    pss_ok('Owner can see the persistent review warning after reload',str_contains($renderReports(),'Payment outcome under review.')
        &&software_plan_switch_review_label($status())==='Possible duplicate payment');
    $login(1);
    $cards=$customerStatus();
    pss_ok('Customer sees the review warning without internal evidence',
        str_contains($cards,'Payment under review')&&str_contains($cards,'Quote reference '.$first->id)
        &&!str_contains($cards,'duplicate')&&!str_contains($cards,$identity['attempt_id'])
        &&!str_contains($cards,$reviewEvidence['sha256'])&&!str_contains($cards,$heldInvoice['sha256']));
    pss_session(1);
    pss_refuse('Repeated escalation cannot append a second event',$mark,$staleHold);

    $uncertain=$store->load($first->id,1);
    pss_ok('Reservation identity remains recoverable after unknown outcome',
        $uncertain->state()===PlanSwitch::PAYMENT_REVIEW&&$uncertain->paymentReservation()===$identity
        &&$uncertain->paymentDispatchClaim()===$claimIdentity&&$status()['state']===PlanSwitch::PAYMENT_REVIEW
        &&$status()['billing_intent']===$billingIntent&&$status()['held_invoice']===$heldInvoice);
    pss_refuse('Uncertain claimed attempt cannot be claimed again',fn()=>$claim(),'The unclaimed payment reservation is unavailable or has changed.');
    pss_refuse('Uncertain attempt blocks repetition',fn()=>$reserve(),'The accepted plan switch is unavailable or has changed.');
    $uncertain->resolvePayment(false,hash('sha256','synthetic verified not paid'),'gateway:synthetic',gmdate('Y-m-d\TH:i:s\Z'));
    $store->append(8,$uncertain);
    pss_ok('Reconciled-unpaid history retains original reservation and customer consent',
        $store->load($first->id,1)->paymentReservation()===$identity&&$store->load($first->id,1)->state()===PlanSwitch::ACCEPTED
        &&$status()['claim']===$claimIdentity&&$status()['billing_intent']===$billingIntent&&$status()['held_invoice']===$heldInvoice
        &&$status()['payment_evidence']['outcome']==='not-paid-after-review');
    $login(1);
    $cards=$customerStatus();
    pss_ok('Unpaid reconciliation replaces the warning without offering a retry',
        str_contains($cards,'No payment recorded')&&!str_contains($cards,'Payment under review')
        &&!str_contains($cards,'<form'));
    pss_session(1);
    pss_refuse('Reconciled unpaid attempt is not silently re-reserved',fn()=>$reserve(),'The accepted plan switch is unavailable or has changed.');
}finally{
    if(db()->inTransaction())db()->rollBack();
    db()->exec('SET FOREIGN_KEY_CHECKS=0');
    try{
        foreach(all('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND LEFT(TABLE_NAME,?)=?',[strlen($prefix),$prefix]) as $row){
            $name=$row['TABLE_NAME'];if(!str_starts_with($name,$prefix)||!preg_match('/^[a-zA-Z0-9_]+$/D',$name))throw new RuntimeException('Unexpected synthetic table.');
            db()->exec('DROP TABLE '.chr(96).$name.chr(96));
        }
    }finally{db()->exec('SET FOREIGN_KEY_CHECKS=1');}
}
echo 'Installed software plan switch preparation: PASS '.$checks.' checks'.PHP_EOL;

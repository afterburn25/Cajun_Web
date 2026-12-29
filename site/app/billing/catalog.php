<?php
/** Managed service prices and immutable snapshots on the existing project invoices. */
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/staff/accounts.php';
require_once CWP_CODE_ROOT.'/app/marketing/growth.php';
require_once CWP_CODE_ROOT.'/app/licenses/fulfill.php';

require_once CWP_CODE_ROOT.'/database/schema/catalog_schema.php';
function catalog_ready(): bool {return staff_ready()&&studio_ready()&&setting('catalog_schema_version')==='1';}
function catalog_families(): array {return ['web-design'=>'Web design','maintenance'=>'Website care','addon'=>'Additional service','software'=>'Software product','hosting'=>'Hosting (provider pending)','domain'=>'Domain (provider pending)','vps'=>'VPS (provider pending)'];}
function catalog_terms(): array {return ['once'=>'One-time service','month'=>'One month of service','year'=>'One year of service'];}
/** Canonical software identity shared by catalog, licensing, onboarding and compatibility paths. */
function catalog_is_software_product(array $product):bool{
    $family=(string)($product['family']??'');$sku=strtoupper(trim((string)($product['sku']??'')));
    return $family==='software'||preg_match('/^(?:SOFTWARE|WEBSITE|APP)-[A-Z0-9_-]+$/D',$sku)===1;
}
function catalog_audit(int $actor,string $action,string $detail): void {
    query('INSERT INTO '.table('audit').' (user_id,action,detail,created_at) VALUES (?,?,?,?)',[$actor,'catalog.'.$action,$detail,gmdate('Y-m-d H:i:s')]);
}
require_once CWP_CODE_ROOT.'/database/schema/catalog_validate_schema.php';
require_once CWP_CODE_ROOT.'/database/migrations/catalog_migrate.php';
require_once CWP_CODE_ROOT.'/app/providers/catalog_import_storage.php';
function catalog_require(bool $invoices=false): array {
    if(!catalog_ready())throw new RuntimeException('Enable the service catalog first.');
    if(support_current())throw new RuntimeException('Billing changes are unavailable during a support session.');
    $actor=staff_require('catalog.manage');if($invoices)staff_require('clients.manage');return $actor;
}
/** Existing paid orders retain their snapshots. This rule governs new sales only. */
function catalog_software_setup_allowed(array $product):bool{
    return !catalog_is_software_product($product)||($product['term']??null)==='once'
        ||in_array($product['setup_cents']??null,[0,'0'],true);
}
function catalog_product_input(array $input): array {
    $data=[];foreach(['sku'=>60,'title'=>120,'family'=>20,'status'=>20,'term'=>10,'currency'=>3,'provider_ref'=>160,'summary'=>1000,'features'=>4000,'terms'=>4000] as $key=>$limit)$data[$key]=gtext($input,$key,$limit);
    $data['sku']=strtoupper($data['sku']);
    if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$data['sku'])||$data['title']===''||!isset(catalog_families()[$data['family']])||!isset(catalog_terms()[$data['term']])||!in_array($data['status'],['draft','published','retired'],true)||$data['currency']!=='USD')throw new InvalidArgumentException('Enter a unique SKU, title, valid family, status, service period and USD currency.');
    $data['amount_cents']=gcents(gtext($input,'amount',20));$data['setup_cents']=gcents(gtext($input,'setup',20))??0;$data['cost_cents']=gcents(gtext($input,'cost',20));$data['sort_order']=gint($input,'sort_order',0,9999);
    if($data['status']==='published'&&(!in_array($data['family'],['web-design','maintenance','addon','software'],true)||($data['amount_cents']??0)<=0||$data['amount_cents']+$data['setup_cents']>99999999||$data['summary']===''||$data['terms']===''))throw new InvalidArgumentException('Publish only a configured design, care, software or additional service with a positive price, summary and agreed terms. Unit price plus setup cannot exceed 999999.99 USD. Provider products remain draft.');
    if($data['status']==='published'&&!catalog_software_setup_allowed($data)){
        throw new InvalidArgumentException('Recurring software offers must have no one-time setup fee. Set the setup fee to zero or keep the offer private.');
    }
    return $data;
}
function catalog_save(int $id,int $expected,array $input): int {
    $candidate=catalog_product_input($input); // Preserve validation before taking the existing lock.
    $software=catalog_is_software_product($candidate);
    $softwarePolicyReady=false;
    if($software){
        // Advanced software creation is an owner-only composition boundary. A
        // new product cannot become public before its package, policy, price,
        // terms and release have been reviewed independently.
        staff_require('staff.manage');staff_owner('');
        require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';
        // Existing published-version records remain editable before advanced
        // licensing is prepared, but new software cannot be created without
        // the atomic policy required for every current and future product.
        // Once commerce v3 is ready, every new product starts privately.
        $softwarePolicyReady=software_commerce_ready();
        if($id===0&&!$softwarePolicyReady){
            throw new InvalidArgumentException('Enable software commerce before creating or converting a software product.');
        }
        if($id===0&&$softwarePolicyReady&&$candidate['status']!=='draft'){
            throw new InvalidArgumentException('New software products must start as private drafts. Review licensing, package, price, terms and release before publication.');
        }
    }
    return staff_locked(fn()=>staff_transaction(function()use($id,$expected,$input,$software):int{
        $lockedSoftwarePolicyReady=false;
        $productId=catalog_save_in_transaction($id,$expected,$input,$lockedSoftwarePolicyReady);
        if(!$software||!$lockedSoftwarePolicyReady)return $productId;
        $policy=software_product_policy($productId);
        if((int)$policy['revision']===0){
            $current=one('SELECT status FROM '.table('catalog_products').' WHERE id=? FOR UPDATE',[$productId]);
            // Retirement is always non-destructive and must remain available
            // for a historical unbound product. It stops new sales but does
            // not invent policy or revoke any existing order/license history.
            if($id>0&&$current&&$current['status']==='retired')return $productId;
            if(!$current||$current['status']!=='draft'){
                throw new RuntimeException('This software product has no licensing policy. Return it to draft and let an owner attach the default policy before publication or further changes.');
            }
            software_product_policy_save_in_transaction($productId,0,'','',0,2,'');
        }
        return $productId;
    }));
}
/** Internal composition point; callers must own the current staff mutex and transaction. */
function catalog_save_in_transaction(int $id,int $expected,array $input,?bool &$softwarePolicyReady=null): int {
    $mutex='cwp-staff-'.substr(hash('sha256',config()['db']['name'].'|'.config()['db']['prefix']),0,40);
    if(!db()->inTransaction()||(int)query('SELECT COALESCE(IS_USED_LOCK(?),0)=CONNECTION_ID()',[$mutex])->fetchColumn()!==1)throw new LogicException('Catalog saving requires the owning account transaction.');
    $data=catalog_product_input($input);
        $actor=catalog_require();$old=$id?one('SELECT * FROM '.table('catalog_products').' WHERE id=? FOR UPDATE',[$id]):null;
        if(provider_catalog_import_ready()&&$id&&provider_catalog_import_record($id)&&($data['family']!=='hosting'||!in_array($data['status'],['draft','retired'],true)))throw new InvalidArgumentException('Imported hosting products must remain hosting drafts or retired products. Changing the family cannot enable publication.');
        if(($id&&!$old)||($old&&(int)$old['revision']!==$expected)||(!$id&&$expected!==0))throw new AdminCorrectiveException('This product changed. Reload and review its latest version before saving.');
        $oldSoftware=$old&&catalog_is_software_product($old);
        $newSoftware=catalog_is_software_product($data);
        // Recheck current authority after locking the persisted row. This also
        // covers conversion away from software, where the posted candidate by
        // itself no longer carries a software identity.
        $softwarePolicyReady=false;
        if($oldSoftware||$newSoftware){
            staff_require('staff.manage');staff_owner('');
            $softwarePolicyReady=function_exists('software_commerce_ready')&&software_commerce_ready();
            if((!$old||(!$oldSoftware&&$newSoftware))&&!$softwarePolicyReady){
                throw new InvalidArgumentException('Enable software commerce before creating or converting a software product.');
            }
            if((!$old||(!$oldSoftware&&$newSoftware))&&$data['status']!=='draft'
                &&$softwarePolicyReady){
                throw new InvalidArgumentException('New or converted software products must start as private drafts. Review licensing, package, price, terms and release before publication.');
            }
            if($oldSoftware&&!$newSoftware)throw new RuntimeException('Software product identity cannot be converted away. Retire it and create a new nonsoftware SKU so its policy and customer history remain reachable.');
        }
        if($old&&($oldSoftware||$newSoftware)
            &&((string)$old['sku']!==$data['sku']||(string)$old['family']!==$data['family']
                ||(string)$old['term']!==$data['term'])
            &&catalog_software_identity_used($id,(string)$old['sku'])){
            throw new AdminCorrectiveException('Software SKU, family and billing term are immutable after edition mapping or use in an order, asset or license. Retire this product and create a new SKU instead.');
        }
        if(one('SELECT id FROM '.table('catalog_products').' WHERE sku=? AND id<>?',[$data['sku'],$id]))throw new InvalidArgumentException('Another product already uses this SKU.');
        $snapshot=$data;
        if($data['family']==='vps'||($old['family']??null)==='vps'||isset($input['vps_edit'])){
            require_once CWP_CODE_ROOT.'/app/billing/catalog_vps.php';
            $snapshot=catalog_vps_revision($input,$old,$data);
        }
        $revision=$old?(int)$old['revision']+1:1;$now=gmdate('Y-m-d H:i:s');$columns=array_keys($data);$values=array_values($data);
        if($id)query('UPDATE '.table('catalog_products').' SET '.implode(',',array_map(fn($k)=>$k.'=?',$columns)).',revision=?,updated_at=? WHERE id=?',[...$values,$revision,$now,$id]);
        else {query('INSERT INTO '.table('catalog_products').' ('.implode(',',$columns).',revision,created_at,updated_at) VALUES ('.implode(',',array_fill(0,count($columns)+3,'?')).')',[...$values,$revision,$now,$now]);$id=(int)db()->lastInsertId();}
        query('INSERT INTO '.table('catalog_revisions').' (product_id,revision,snapshot,actor_id,created_at) VALUES (?,?,?,?,?)',[$id,$revision,json_encode($snapshot,JSON_THROW_ON_ERROR),$actor['id'],$now]);
        catalog_audit((int)$actor['id'],'save','Product '.$id.' revision '.$revision.' '.$data['status']);return $id;
}
/** Only customer-safe fields may be used in public cards or invoice snapshots. */
function catalog_table_exists(string $suffix):bool{
    return (bool)one('SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?',
        [config()['db']['prefix'].$suffix]);
}
function catalog_software_identity_used(int $productId,string $sku):bool{
    if(catalog_table_exists('software_orders')){
        if(one('SELECT id FROM '.table('software_orders').' WHERE product_id=? LIMIT 1',[$productId]))return true;
        // Order snapshots preserve the exact dependency SKUs disclosed at purchase.
        // Once a SKU appears in any immutable purchase snapshot, renaming it would
        // make an already-accepted dependency impossible to satisfy even if the
        // current product policy later removes that dependency.
        $needle=json_encode($sku,JSON_THROW_ON_ERROR);
        if(one('SELECT id FROM '.table('software_orders').' WHERE LOCATE(?,snapshot)>0 LIMIT 1',[$needle]))return true;
    }
    if(catalog_table_exists('software_assets')
        &&one('SELECT id FROM '.table('software_assets').' WHERE sku=? LIMIT 1',[$sku]))return true;
    if(catalog_table_exists('website_licenses')
        &&one('SELECT id FROM '.table('website_licenses').' WHERE product_id=? LIMIT 1',[$sku]))return true;
    if(catalog_table_exists('software_product_policies')){
        foreach(all('SELECT dependencies FROM '.table('software_product_policies')) as $row){
            try{$ids=json_decode((string)$row['dependencies'],true,32,JSON_THROW_ON_ERROR);}
            catch(Throwable){throw new RuntimeException('Software dependency policy is invalid; preserve product identity until reviewed.');}
            if(!is_array($ids)||!array_is_list($ids))throw new RuntimeException('Software dependency policy is invalid; preserve product identity until reviewed.');
            foreach($ids as $id)if((int)$id===$productId)return true;
        }
    }
    // A shared release uses package SKUs. Even an unsold draft can already
    // identify an edition and billing term in the owner's reviewed offer set.
    $mapped=false;
    if(catalog_table_exists('software_product_offers')){
        $mapped=(bool)one('SELECT id FROM '.table('software_product_offers').' WHERE product_id=? LIMIT 1 FOR UPDATE',[$productId]);
    }elseif(setting('software_product_model_version')!==''||setting('software_product_model_pending')!==''
        ||catalog_table_exists('software_product_groups')||catalog_table_exists('software_product_editions')){
        throw new AdminCorrectiveException('Software offer records need recovery before changing a SKU or billing term.');
    }
    // The target can have a customer quote before its first asset, order
    // or license. The catalog save and quote writer share the staff mutex.
    $unverified='Plan change records need review. Preserve software identities until the records are verified.';
    $hasJournal=catalog_table_exists('software_plan_switches');
    $hasInvoices=catalog_table_exists('software_plan_switch_invoices');
    if(!$hasJournal){
        require_once CWP_CODE_ROOT.'/database/migrations/software_plan_switch_migrate.php';
        if($hasInvoices||software_plan_switch_recorded()||setting('software_plan_switch_version')!==''||setting('software_plan_switch_pending')!==''
            ||setting('software_plan_switch_invoice_version')!==''||setting('software_plan_switch_invoice_pending')!==''){
            throw new AdminCorrectiveException($unverified);
        }
        return $mapped;
    }
    require_once CWP_CODE_ROOT.'/database/migrations/software_plan_switch_migrate.php';
    if(!software_plan_switch_ready())throw new AdminCorrectiveException($unverified);
    if($hasInvoices||setting('software_plan_switch_invoice_version')!==''||setting('software_plan_switch_invoice_pending')!==''){
        if(!software_plan_switch_invoice_ready()||one('SELECT i.switch_id FROM '.table('software_plan_switch_invoices')
            .' i LEFT JOIN '.table('software_plan_switches').' s ON s.switch_id=i.switch_id AND s.client_id=i.client_id'
            .' WHERE s.switch_id IS NULL LIMIT 1'))throw new AdminCorrectiveException($unverified);
    }
    $store=new \CajunWebPro\Foundation\Software\PlanSwitchStore(db(),config()['db']['prefix']);
    try{
        $used=$store->referencesProduct($productId,$sku);
    }catch(PDOException $e){
        throw $e;
    }catch(JsonException|LogicException|RuntimeException $e){
        throw new AdminCorrectiveException($unverified);
    }
    if($used)throw new AdminCorrectiveException('A plan change references this product. Keep its SKU and billing term. Retire the offer to stop new sales.');
    return $mapped;
}
function catalog_public_fields(): string {return 'id,sku,title,family,term,currency,amount_cents,setup_cents,summary,features,terms,revision';}
function catalog_public(): array {
    if(!catalog_ready())return [];
    $products=all('SELECT '.catalog_public_fields().' FROM '.table('catalog_products')." WHERE status='published' AND family IN ('web-design','maintenance','addon','software') ORDER BY sort_order,id LIMIT 200");
    $products=array_values(array_filter($products,'catalog_software_setup_allowed'));
    if(!$products)return $products;
    if(!catalog_table_exists('software_product_policies')){
        return array_values(array_filter($products,static fn(array $product):bool=>
            !catalog_is_software_product($product)));
    }
    $productIds=array_map('intval',array_column(array_values(array_filter($products,
        static fn(array $product):bool=>catalog_is_software_product($product))),'id'));
    if(!$productIds)return $products;
    require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';
    $configured=software_product_policy_public_ready($productIds);
    return array_values(array_filter($products,static fn(array $product):bool=>
        !catalog_is_software_product($product)||isset($configured[(int)$product['id']])));
}
function catalog_quote(int $productId,int $revision,int $quantity,bool $lock=false): array {
    if($quantity<1||$quantity>100)throw new InvalidArgumentException('Choose between 1 and 100 units.');
    $p=one('SELECT '.catalog_public_fields().' FROM '.table('catalog_products')." WHERE id=? AND status='published' AND family IN ('web-design','maintenance','addon','software')".($lock?' FOR UPDATE':''),[$productId]);
    if(!$p||(int)$p['revision']!==$revision||$p['currency']!=='USD'||!isset(catalog_terms()[$p['term']]))throw new AdminCorrectiveException('This product or price changed. Reload and review the current offer.');
    if(!catalog_software_setup_allowed($p))throw new InvalidArgumentException('Recurring software offers must have no one-time setup fee.');
    $total=(int)$p['amount_cents']*$quantity+(int)$p['setup_cents'];if((int)$p['amount_cents']<=0||$total>99999999||$total<=0)throw new InvalidArgumentException('The invoice total must be between 0.01 and 999999.99 USD.');
    return $p+['quantity'=>$quantity,'total_cents'=>$total];
}
function catalog_issue(int $jobId,int $productId,int $revision,int $quantity,string $instructions,string $key): int {
    if(!preg_match('/^[a-f0-9]{64}$/D',$key)||strlen($instructions)>6000)throw new InvalidArgumentException('Invalid invoice request.');
    return staff_locked(fn()=>staff_transaction(function() use($jobId,$productId,$revision,$quantity,$instructions,$key): int {
        $actor=catalog_require(true);$hash=hash('sha256',json_encode([$jobId,$productId,$revision,$quantity,$instructions],JSON_THROW_ON_ERROR));
        $existing=one('SELECT * FROM '.table('catalog_invoice_snapshots').' WHERE request_key=? FOR UPDATE',[$key]);
        if($existing){if((int)$existing['actor_id']!==(int)$actor['id']||!hash_equals($existing['request_hash'],$hash))throw new AdminCorrectiveException('Invoice request was already used with different details.');return (int)$existing['invoice_id'];}
        $job=one('SELECT j.id,j.client_id FROM '.table('studio_jobs').' j JOIN '.table('studio_clients').' c ON c.id=j.client_id WHERE j.id=? AND c.active=1 FOR UPDATE',[$jobId]);if(!$job)throw new InvalidArgumentException('Choose an active client project.');
        $snapshot=catalog_quote($productId,$revision,$quantity,true);$now=gmdate('Y-m-d H:i:s');
        query('INSERT INTO '.table('studio_invoices').' (job_id,reference,title,amount_cents,currency,instructions,created_at) VALUES (?,?,?,?,?,?,?)',[$jobId,'INV-'.strtoupper(bin2hex(random_bytes(6))),$snapshot['title'],$snapshot['total_cents'],'USD',$instructions,$now]);$invoice=(int)db()->lastInsertId();
        query('INSERT INTO '.table('catalog_invoice_snapshots').' (invoice_id,job_id,client_id,actor_id,request_key,request_hash,product_id,revision,quantity,snapshot,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$invoice,$jobId,$job['client_id'],$actor['id'],$key,$hash,$productId,$revision,$quantity,json_encode($snapshot,JSON_THROW_ON_ERROR),$now]);
        catalog_audit((int)$actor['id'],'invoice.issue','Invoice '.$invoice.' project '.$jobId.' product '.$productId.' revision '.$revision);return $invoice;
    }));
}
function catalog_snapshot(int $invoiceId): ?array {
    if(!catalog_ready())return null;$r=one('SELECT snapshot FROM '.table('catalog_invoice_snapshots').' WHERE invoice_id=?',[$invoiceId]);return $r?json_decode($r['snapshot'],true,32,JSON_THROW_ON_ERROR):null;
}
function catalog_transition(int $jobId,int $invoiceId,string $status,string $note): void {
    if(!in_array($status,['paid','void'],true)||strlen(trim($note))<5||strlen($note)>500)throw new InvalidArgumentException('Record a payment reference or cancellation reason (5–500 characters).');
    staff_locked(fn()=>staff_transaction(function() use($jobId,$invoiceId,$status,$note): void {
        $actor=catalog_require(true);$r=one('SELECT i.* FROM '.table('studio_invoices').' i JOIN '.table('catalog_invoice_snapshots').' s ON s.invoice_id=i.id WHERE i.id=? AND i.job_id=? FOR UPDATE',[$invoiceId,$jobId]);
        if(!$r||$r['status']!=='issued')throw new RuntimeException('Only an unpaid issued catalog invoice can be changed.');
        attempts_assert_clear($invoiceId);
        if(ledger_ready()){if($status==='paid')throw new RuntimeException('Use Invoice payments to review the remaining balance and record a receipt.');if(ledger_balance(ledger_invoice($invoiceId))['paid_cents']!==0)throw new RuntimeException('An invoice with recorded payments cannot be voided.');}
        query('UPDATE '.table('studio_invoices').' SET status=?,paid_note=?,paid_at=? WHERE id=?',[$status,$note,$status==='paid'?gmdate('Y-m-d H:i:s'):null,$invoiceId]);
        catalog_audit((int)$actor['id'],'invoice.'.$status,'Invoice '.$invoiceId.' project '.$jobId);
    }));
    if($status==='paid'){try{license_fulfill_invoice($invoiceId);}catch(Throwable){/* License fulfilment failure must not roll back the payment transition. Admin can retry from the license page. */}}
    if($status==='paid'){require_once CWP_CODE_ROOT.'/app/notifications/events.php';notification_invoice_paid($invoiceId);}
}

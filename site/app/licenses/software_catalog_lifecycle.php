<?php
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/app/licenses/software_onboarding.php';
require_once CWP_CODE_ROOT.'/app/licenses/service.php';

/** Recheck persisted ownership and product identity under the same lock as catalog edits. */
function software_catalog_lifecycle(int $id,int $revision,string $sku,string $operation,string $confirmation):void{
    if(!in_array($operation,['retire','restore','delete'],true)||$id<1||$revision<1||$sku===''){
        throw new InvalidArgumentException('Choose a current software product and action.');
    }
    staff_locked(fn()=>staff_transaction(function()use($id,$revision,$sku,$operation,$confirmation):void{
        if(array_key_exists('support',$_GET)||support_current()){
            throw new AdminCorrectiveException('Leave client support before managing licenses or software.');
        }
        catalog_require();
        $actor=(int)staff_owner('')['id'];
        $row=one('SELECT * FROM '.table('catalog_products').' WHERE id=? FOR UPDATE',[$id]);
        if(!$row||$row['family']!=='software'||$row['sku']!==$sku||(int)$row['revision']!==$revision){
            throw new AdminCorrectiveException('This software product changed. Reload the catalog and review it again.');
        }
        if($operation==='delete'){
            if($row['status']!=='draft'||!hash_equals($sku,$confirmation)){
                throw new AdminCorrectiveException('Enter the exact SKU of the unused private draft to delete it.');
            }
            $policy=software_catalog_unused_policy($row);
            // Keep the exact policy with the final revision. The active row must not survive its catalog entry.
            $archive=['status'=>'deleted','sku'=>$sku,'family'=>'software','policy'=>$policy];
            query('INSERT INTO '.table('catalog_revisions').' (product_id,revision,snapshot,actor_id,created_at) VALUES (?,?,?,?,?)',
                [$id,$revision+1,json_encode($archive,JSON_THROW_ON_ERROR),$actor,gmdate('Y-m-d H:i:s')]);
            if(query('DELETE FROM '.table('software_product_policies').' WHERE product_id=? AND revision=1',[$id])->rowCount()!==1
                ||query('DELETE FROM '.table('catalog_products')." WHERE id=? AND revision=? AND status='draft'",[$id,$revision])->rowCount()!==1){
                throw new AdminCorrectiveException('The draft changed. Reload the catalog and review it again.');
            }
        }else{
            $retire=$operation==='retire';
            if($confirmation!=='1'||!in_array($row['status'],$retire?['draft','published']:['retired'],true)){
                throw new AdminCorrectiveException('Confirm the current software product action.');
            }
            // Copy the locked record, never prices or terms posted alongside a status change.
            $input=$row;
            foreach(['amount','setup','cost'] as $field){
                $value=$row[$field.'_cents'];
                $input[$field]=gmoney($value===null?null:(int)$value);
            }
            $input['sort_order']=(string)$row['sort_order'];
            $input['status']=$retire?'retired':'draft';
            catalog_save_in_transaction($id,$revision,$input);
        }
        catalog_audit($actor,'software.'.$operation,'Software product '.$id.' SKU '.$sku.' revision '.($revision+1));
    }));
}

/** Called only under the catalog write lock. Missing evidence is never proof of non-use. */
function software_catalog_unused_policy(array $row):array{
    $id=(int)$row['id'];$sku=$row['sku'];
    $blocked='Only unused, never-published software drafts with the default policy can be deleted. Retire this product to stop sales.';
    if(!db()->inTransaction()||!license_ready()||!license_storage_ready()||!software_commerce_ready()
        ||setting('software_commerce_pending')!==''||setting('software_onboarding_pending')!==''||$row['provider_ref']!==''
        ||((setting('software_product_model_version')!==''||setting('software_product_model_pending')!==''
            ||catalog_table_exists('software_product_offers')||catalog_table_exists('software_product_groups')
            ||catalog_table_exists('software_product_editions'))&&!software_product_model_ready())
        ||((setting('software_onboarding_version')!==''||software_onboarding_table_present())&&!software_onboarding_ready())){
        throw new AdminCorrectiveException('Verify licensing and software storage before deleting a draft.');
    }
    $prefix=config()['db']['prefix'];
    foreach(['catalog_products','catalog_revisions','catalog_invoice_snapshots','audit','software_product_policies'] as $name){
        if(!one("SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=? AND engine='InnoDB'",[$prefix.$name])){
            throw new AdminCorrectiveException('Verify transactional catalog storage before deleting a draft.');
        }
    }
    $policy=one('SELECT * FROM '.table('software_product_policies').' WHERE product_id=? FOR UPDATE',[$id]);
    if(!$policy||(int)$policy['revision']!==1||$policy['module_key']!==''||$policy['dependencies']!=='[]'
        ||(int)$policy['update_months']!==0||(int)$policy['max_installations']!==2){
        throw new AdminCorrectiveException($blocked);
    }
    $history=all('SELECT revision,snapshot FROM '.table('catalog_revisions').' WHERE product_id=? ORDER BY revision FOR UPDATE',[$id]);
    if(count($history)!==(int)$row['revision'])throw new AdminCorrectiveException($blocked);
    foreach($history as $index=>$entry){
        $snapshot=json_decode($entry['snapshot'],true,32);
        if((int)$entry['revision']!==$index+1||($snapshot['family']??null)!=='software'
            ||($snapshot['sku']??null)!==$sku||($snapshot['provider_ref']??null)!==''
            ||!in_array($snapshot['status']??null,['draft','retired'],true)){
            throw new AdminCorrectiveException($blocked);
        }
    }
    if($snapshot['status']!=='draft'||catalog_software_identity_used($id,$sku)
        ||one('SELECT id FROM '.table('catalog_invoice_snapshots').' WHERE product_id=? LIMIT 1 FOR UPDATE',[$id])
        ||one('SELECT id FROM '.table('software_orders').' WHERE sku=? OR product_id=? LIMIT 1 FOR UPDATE',[$sku,$id])
        ||one('SELECT id FROM '.table('website_licenses').' WHERE product_id=? LIMIT 1 FOR UPDATE',[$sku])
        ||one('SELECT id FROM '.table('software_assets').' WHERE sku=? LIMIT 1 FOR UPDATE',[$sku])){
        throw new AdminCorrectiveException($blocked);
    }
    if(software_onboarding_table_present()){
        // During private review the upload's product_id is still NULL. Confirmation
        // follows the target stored when the ZIP was staged, even after a restart.
        $uploads=query('SELECT product_id,metadata FROM '.table('software_upload_requests').' ORDER BY id FOR UPDATE');
        while($upload=$uploads->fetch(PDO::FETCH_ASSOC)){
            $meta=json_decode($upload['metadata'],true,64);
            $target=$meta['target_product_id']??null;
            $created=$meta['created']['product_ids']??[];
            if(!is_int($target)||$target<0||!is_array($created)||$target===$id||(int)$upload['product_id']===$id
                ||($meta['embedded_sku']??'')===$sku){
                throw new AdminCorrectiveException($blocked);
            }
            foreach($created as $productId){
                if(!is_int($productId)||$productId<1||$productId===$id)throw new AdminCorrectiveException($blocked);
            }
        }
    }
    foreach(['catalog_provider_imports','catalog_provider_variants',
        'hosting_catalog_publications','hosting_storefront_publications','hosting_storefront_classifications'] as $name){
        if(!catalog_table_exists($name))continue;
        $variant=$name==='catalog_provider_variants';
        if(one('SELECT 1 FROM '.table($name).' WHERE product_id=?'.($variant?' OR canonical_product_id=?':'').' LIMIT 1 FOR UPDATE',
            $variant?[$id,$id]:[$id]))throw new AdminCorrectiveException($blocked);
    }
    return $policy;
}

<?php
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/app/billing/catalog_vps.php';

function catalog_vps_editor(?array $product,bool $retry):void {
    $values=$product?catalog_vps_read([$product])[(int)$product['id']]??null:catalog_vps_snapshot([]);
    if($values===null){
        echo '<p class="notice warning">Reload to check this VPS revision. Resource details are unavailable.</p>';
        return;
    }
    ?><fieldset><legend>Private VPS configuration</legend>
    <p>Leave unknown resources empty. These planning values do not reserve a server or verify availability.</p>
    <?php studio_hidden('vps_edit',1);
    foreach(catalog_vps_fields() as $key=>$label){
        $name='vps_'.$key;
        $value=$retry&&is_string($_POST[$name]??null)?$_POST[$name]:($values[$key]??'');
        $limit=['cores'=>64,'ram'=>512,'disk'=>8192][$key]??null;
        admin_input($name,$label,$value,$limit?'number':'text',$limit?'min="1" max="'.$limit.'" step="1"':'maxlength="120"');
    }
    ?></fieldset><?php
}

function catalog_vps_compare(array $products):void {
    $plans=array_filter($products,static fn($row)=>$row['family']==='vps'&&$row['status']==='draft');
    $resources=catalog_vps_read($plans);
    ?><section id="vps-comparison" aria-labelledby="vps-comparison-title">
    <h3 id="vps-comparison-title">Compare private VPS drafts</h3>
    <p>Only drafts on this page appear here. Prices and costs are internal estimates in USD for the listed period. No provider availability, checkout or provisioning is enabled.</p>
    <a class="btn outline" href="<?=esc(admin_url('catalog',['product_family'=>'vps','product_status'=>'draft','vps_draft'=>'1']))?>#product-editor">New VPS draft</a>
    <?php if(!$plans){echo '<p>No VPS drafts match the current filters.</p></section>';return;} ?>
    <div class="table-wrap" role="region" aria-label="VPS draft comparison" tabindex="0"><table>
    <thead><tr><th scope="col">Plan</th><th scope="col">Resources</th><th scope="col">Location and image</th><th scope="col">Period and estimates</th></tr></thead>
    <tbody><?php foreach($plans as $plan):
        $id=(int)$plan['id'];$spec=$resources[$id]??null; ?>
        <tr><td data-label="Plan"><a href="<?=esc(admin_url('catalog',['id'=>$id,'product_family'=>'vps','product_status'=>'draft']))?>#product-editor"><?=esc($plan['title'])?></a><br><?=esc($plan['sku'])?> · Rev. <?=(int)$plan['revision']?></td>
        <td data-label="Resources"><?php if($spec===null): ?>Reload to verify revision<?php else:
            foreach(['cores'=>'vCPU','ram'=>'GB RAM','disk'=>'GB storage'] as $key=>$unit)echo esc(($spec[$key]??'—').' '.$unit).'<br>';
        endif; ?></td>
        <td data-label="Location and image"><?=esc($spec['region']??'Region unknown')?><br><?=esc($spec['image']??'Image unknown')?></td>
        <td data-label="Period and estimates"><?=esc(catalog_terms()[$plan['term']]??'Period unknown')?>
        <?php foreach(['amount_cents'=>'Price','cost_cents'=>'Cost','setup_cents'=>'Setup'] as $field=>$label): ?>
            <br><?=esc($label)?> <?=($plan[$field]===null||$plan['currency']!=='USD')?'Unknown':'$'.esc(gmoney((int)$plan[$field]))?>
        <?php endforeach; ?></td></tr>
    <?php endforeach; ?></tbody></table></div></section><?php
}

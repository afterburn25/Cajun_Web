<?php
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/app/billing/catalog_vps.php';

function catalog_vps_observation_label(?array $review):string {
    if(!$review)return 'No account observation';
    return 'Observed '.$review['date'].' UTC · '.catalog_vps_access_choices()[$review['access']??'']
        .' · '.($review['remaining']===null?'Quota unknown':'Servers remaining: '.$review['remaining'])
        .' · '.catalog_vps_funding_choices()[$review['funding']??''];
}

function catalog_vps_editor(?array $product,bool $retry):void {
    $values=$product?catalog_vps_read([$product],$observations)[(int)$product['id']]??null:catalog_vps_snapshot([]);
    if($values===null){
        echo '<p class="notice warning">This VPS offer could not be verified. Reload the page. If the warning remains, compare the catalog record with its saved revision before editing.</p>';
        return;
    }
    ?><fieldset><legend>Private VPS configuration</legend>
    <p>Leave unknown resources empty. These planning values do not reserve a server or verify availability.</p>
    <?php studio_hidden('vps_edit',2);
    foreach(catalog_vps_fields() as $key=>$label){
        $name='vps_'.$key;
        $value=$retry&&is_string($_POST[$name]??null)?$_POST[$name]:($values[$key]??'');
        if($key==='management'){admin_select($name,$label,catalog_vps_management(),$value);continue;}
        $limit=catalog_vps_limits()[$key]??null;
        admin_input($name,$label,$value,$limit?'number':'text',$limit?'min="1" max="'.$limit.'" step="1"':'maxlength="120"');
    }
    $saved=$product?($observations[(int)$product['id']]??null):null;
    $posted=static fn($name,$fallback='')=>$retry&&is_string($_POST[$name]??null)?$_POST[$name]:$fallback;
    ?></fieldset>
    <fieldset><legend>Provider account review</legend>
    <p><?=esc(catalog_vps_observation_label($saved))?></p>
    <p>Record only what you saw for this offer. Leave unknowns blank. These dated notes cannot authorize a sale or reserve capacity. Clear or replace them if the offer changes.</p>
    <?php
    admin_select('vps_review','Account observation',['keep'=>'Keep current record','record'=>'Record a new observation','clear'=>'Clear from this revision'],$posted('vps_review','keep'));
    admin_input('vps_observed_date','Date checked (UTC)',$posted('vps_observed_date'),'date','max="'.gmdate('Y-m-d').'"');
    admin_select('vps_observed_access','Product access',catalog_vps_access_choices(),$posted('vps_observed_access'));
    admin_input('vps_observed_remaining','Servers remaining under quota',$posted('vps_observed_remaining'),'number','min="0" max="999999999" step="1"');
    admin_select('vps_observed_funding','Provider billing',catalog_vps_funding_choices(),$posted('vps_observed_funding'));
    ?></fieldset><?php
}

function catalog_vps_compare(array $products):void {
    $plans=array_filter($products,static fn($row)=>$row['family']==='vps'&&$row['status']==='draft');
    $resources=catalog_vps_read($plans,$observations);
    ?><section id="vps-comparison" aria-labelledby="vps-comparison-title">
    <h3 id="vps-comparison-title">Compare private VPS drafts</h3>
    <p>Only drafts on this page appear here. Prices and costs are internal estimates in USD for the listed period. No provider availability, checkout or provisioning is enabled.</p>
    <p>Capacity comparisons require the same billing period, region, image and management level. All resources must be known and none can decrease. Price differences exclude setup fees. Confirm migration support separately.</p>
    <a class="btn outline" href="<?=esc(admin_url('catalog',['product_family'=>'vps','product_status'=>'draft','vps_draft'=>'1']))?>#product-editor">New VPS draft</a>
    <?php if(!$plans){echo '<p>No VPS drafts match the current filters.</p></section>';return;} ?>
    <div class="table-wrap" role="region" aria-label="VPS draft comparison" tabindex="0"><table>
    <thead><tr><th scope="col">Plan</th><th scope="col">Resources</th><th scope="col">Location and image</th><th scope="col">Period and estimates</th><th scope="col">Larger drafts</th></tr></thead>
    <tbody><?php $units=['cores'=>'vCPU','ram'=>'GB RAM','disk'=>'GB storage','transfer'=>'GB transfer/month'];
    foreach($plans as $plan):
        $id=(int)$plan['id'];$spec=$resources[$id]??null; ?>
        <tr><td data-label="Plan"><a href="<?=esc(admin_url('catalog',['id'=>$id,'product_family'=>'vps','product_status'=>'draft']))?>#product-editor"><?=esc($plan['title'])?></a><br><?=esc($plan['sku'])?> · Rev. <?=(int)$plan['revision']?></td>
        <td data-label="Resources"><?php if($spec===null): ?>Offer unverified. Reload and check the saved revision.<?php else:
            foreach($units as $key=>$unit)echo esc(($spec[$key]??'—').' '.$unit).'<br>';
        endif; ?></td>
        <td data-label="Location and image"><?=esc($spec['region']??'Region unknown')?><br><?=esc($spec['image']??'Image unknown')?><br><?=esc(catalog_vps_management()[$spec['management']??''])?></td>
        <td data-label="Period and estimates"><?=esc(catalog_terms()[$plan['term']]??'Period unknown')?>
        <?php foreach(['amount_cents'=>'Price','cost_cents'=>'Cost','setup_cents'=>'Setup'] as $field=>$label): ?>
            <br><?=esc($label)?> <?=($plan[$field]===null||$plan['currency']!=='USD')?'Unknown':'$'.esc(gmoney((int)$plan[$field]))?>
        <?php endforeach; ?>
        <p data-vps-observation><?=esc($spec?catalog_vps_observation_label($observations[$id]??null):'Observation unavailable')?></p></td>
        <td data-label="Larger drafts"><?php
        if(!$spec||in_array(null,$spec,true))echo 'Complete resource details to compare';
        elseif($plan['term']==='once')echo 'Recurring plans only';
        else{
            $options=catalog_vps_upgrades($plan,$plans,$resources);
            if(!$options)echo 'No larger match on this page';
            foreach($options as $option){
                $price=$option['difference'];
                $changes=[];
                foreach($option['gains'] as $key=>$amount)$changes[]='+'.$amount.' '.$units[$key];
                $link=admin_url('catalog',['id'=>$option['id'],'product_family'=>'vps','product_status'=>'draft']);
                ?><p><a href="<?=esc($link)?>#product-editor"><?=esc($option['sku'])?> · Rev. <?=$option['revision']?></a><br>
                <?=esc(implode(', ',$changes))?><br><?=esc($price===null?'Price difference unknown':
                    ($price===0?'Same price':($price>0?'+':'-').'$'.gmoney(abs($price)).' per '.$plan['term']))?></p><?php
            }
        }
        ?></td></tr>
    <?php endforeach; ?></tbody></table></div></section><?php
}

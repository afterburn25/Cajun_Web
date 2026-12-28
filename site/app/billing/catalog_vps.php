<?php
/** Private planning data follows the immutable catalog revision, never the public product. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}

function catalog_vps_fields():array {
    return ['cores'=>'vCPU cores','ram'=>'Memory (GB)','disk'=>'Storage (GB)','region'=>'Region','image'=>'Operating system image',
        'transfer'=>'Monthly data transfer (GB)','management'=>'Management level'];
}

function catalog_vps_limits():array {
    return ['cores'=>64,'ram'=>512,'disk'=>8192,'transfer'=>999999999];
}

function catalog_vps_management():array {
    return [''=>'Management unknown','self'=>'Self-managed','assisted'=>'Assisted','managed'=>'Fully managed'];
}

function catalog_vps_resources(array $input):array {
    $resources=[];
    foreach(catalog_vps_fields() as $key=>$label){
        $value=$input['vps_'.$key]??null;
        if(!is_string($value)||!preg_match('/\A[^\p{C}\p{Zl}\p{Zp}]*\z/u',$value)){
            throw new AdminCorrectiveException('Check the VPS field for '.$label.'.');
        }
        $value=trim($value);
        $max=catalog_vps_limits()[$key]??null;
        if($value==='')$resources[$key]=null;
        elseif($key==='management'){
            if(!isset(catalog_vps_management()[$value]))throw new AdminCorrectiveException('Select a listed VPS management level.');
            $resources[$key]=$value;
        }elseif($max!==null){
            if(!preg_match('/\A[1-9][0-9]{0,8}\z/',$value)||(int)$value>$max){
                throw new AdminCorrectiveException('Enter a whole number from 1 to '.$max.' for '.$label.' or leave it empty.');
            }
            $resources[$key]=(int)$value;
        }else{
            if(strlen($value)>120)throw new AdminCorrectiveException('Use at most 120 bytes for '.$label.'.');
            $resources[$key]=$value;
        }
    }
    return $resources;
}

function catalog_vps_snapshot(array $snapshot):array {
    $blank=array_fill_keys(array_keys(catalog_vps_fields()),null);
    if(!array_key_exists('vps_resources',$snapshot))return $blank;
    $data=$snapshot['vps_resources'];
    // Expand only the exact previous revision shape. Never repair a partial new revision.
    if(is_array($data)&&array_keys($data)===['cores','ram','disk','region','image'])$data+=$blank;
    if(!is_array($data)||array_keys($data)!==array_keys($blank)){
        throw new AdminCorrectiveException('Review the saved VPS configuration before editing.');
    }
    $input=[];
    foreach($data as $key=>$value){
        if(!is_string($value)&&!is_int($value)&&$value!==null)throw new AdminCorrectiveException('Invalid VPS resource value.');
        $input['vps_'.$key]=(string)$value;
    }
    if(catalog_vps_resources($input)!==$data)throw new AdminCorrectiveException('Invalid VPS resource format.');
    return $data;
}

/** One bounded read for a filtered page. Never associate resources with a newer price. */
function catalog_vps_read(array $products):array {
    $expected=[];
    foreach($products as $row)if($row['family']==='vps')$expected[(int)$row['id']]=(int)$row['revision'];
    if(!$expected)return [];
    if(count($expected)>50)throw new LogicException('Too many VPS products on one page.');
    $result=[];
    $marks=implode(',',array_fill(0,count($expected),'?'));
    foreach(all('SELECT r.product_id,r.revision,r.snapshot FROM '.table('catalog_revisions').' r JOIN '.table('catalog_products').
        " p ON p.id=r.product_id AND p.revision=r.revision WHERE p.family='vps' AND p.id IN (".$marks.')',array_keys($expected)) as $row){
        $id=(int)$row['product_id'];
        if(($expected[$id]??null)!==(int)$row['revision'])continue;
        try{
            $snapshot=json_decode($row['snapshot'],true,32,JSON_THROW_ON_ERROR);
            if(is_array($snapshot)&&($snapshot['family']??null)==='vps')$result[$id]=catalog_vps_snapshot($snapshot);
        }catch(JsonException|AdminCorrectiveException){ /* Keep unavailable data distinct from unknown fields. */ }
    }
    return $result;
}

/** Called only after validating permissions and locking the previous revision. */
function catalog_vps_revision(array $input,?array $old,array $data):array {
    $previous=catalog_vps_snapshot([]);
    if(($old['family']??null)==='vps'){
        $rows=catalog_vps_read([$old]);
        $previous=$rows[(int)$old['id']]??throw new AdminCorrectiveException('The VPS revision is unavailable. Reload and verify its history before saving.');
    }
    if($data['family']!=='vps'){
        if(isset($input['vps_edit'])||array_filter($previous,static fn($v)=>$v!==null)){
            throw new AdminCorrectiveException('Keep this configuration as a VPS draft. Create a separate product for another family.');
        }
        return $data;
    }
    if(($input['vps_edit']??null)==='1'&&!array_key_exists('vps_transfer',$input)&&!array_key_exists('vps_management',$input)){
        // A form opened before the update must not clear a saved management level or allowance.
        $input['vps_transfer']=(string)$previous['transfer'];
        $input['vps_management']=(string)$previous['management'];
    }
    $data['vps_resources']=array_key_exists('vps_edit',$input)?catalog_vps_resources($input):$previous;
    return $data;
}

/** Private comparisons only. Never infer a provider migration or change of billing. */
function catalog_vps_upgrades(array $plan,array $plans,array $resources):array {
    $from=$resources[(int)$plan['id']]??null;
    if(!$from||in_array(null,$from,true)||$plan['family']!=='vps'||$plan['status']!=='draft'
        ||!in_array($plan['term'],['month','year'],true)||$plan['currency']!=='USD')return [];
    $options=[];
    foreach($plans as $target){
        $id=(int)$target['id'];
        $to=$resources[$id]??null;
        if(!$to||in_array(null,$to,true)||$id===(int)$plan['id']||$target['family']!=='vps'||$target['status']!=='draft'
            ||$target['term']!==$plan['term']||$target['currency']!==$plan['currency']
            ||$to['region']!==$from['region']||$to['image']!==$from['image']||$to['management']!==$from['management'])continue;
        $gains=[];
        foreach(catalog_vps_limits() as $key=>$limit){
            $delta=$to[$key]-$from[$key];
            if($delta<0)continue 2;
            if($delta>0)$gains[$key]=$delta;
        }
        if(!$gains)continue;
        $options[]=['id'=>$id,'sku'=>$target['sku'],'revision'=>(int)$target['revision'],'gains'=>$gains,
            'difference'=>$target['amount_cents']===null||$plan['amount_cents']===null?null:
                (int)$target['amount_cents']-(int)$plan['amount_cents']];
    }
    return $options;
}

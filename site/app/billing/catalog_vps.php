<?php
/** Private planning data follows the immutable catalog revision, never the public product. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}

function catalog_vps_fields():array {
    return ['cores'=>'vCPU cores','ram'=>'Memory (GB)','disk'=>'Storage (GB)','region'=>'Region','image'=>'Operating system image'];
}

function catalog_vps_resources(array $input):array {
    $resources=[];
    foreach(catalog_vps_fields() as $key=>$label){
        $value=$input['vps_'.$key]??null;
        if(!is_string($value)||!preg_match('/\A[^\p{C}\p{Zl}\p{Zp}]*\z/u',$value)){
            throw new AdminCorrectiveException('Check the VPS field for '.$label.'.');
        }
        $value=trim($value);
        $max=['cores'=>64,'ram'=>512,'disk'=>8192][$key]??null;
        if($value==='')$resources[$key]=null;
        elseif($max!==null){
            if(!preg_match('/\A[1-9][0-9]{0,3}\z/',$value)||(int)$value>$max){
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
    $data['vps_resources']=array_key_exists('vps_edit',$input)?catalog_vps_resources($input):$previous;
    return $data;
}

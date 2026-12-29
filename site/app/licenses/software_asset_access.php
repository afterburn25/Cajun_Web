<?php
/** Customer entitlement check for private software assets. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_product_model.php';

/** Resolve an asset only through an exact legacy SKU or one unambiguous normalized published release. */
function software_asset_license_context(array $license,array $asset):?array{
    $licenseSku=(string)($license['product_id']??'');$assetSku=(string)($asset['sku']??'');
    if($licenseSku!==''&&hash_equals($licenseSku,$assetSku))return ['kind'=>'full','group_id'=>null,'release_id'=>null];
    if(!software_product_model_ready()||!is_int($asset['id']??null)&&!ctype_digit((string)($asset['id']??'')))return null;
    $rows=all('SELECT g.id AS group_id,r.id AS release_id,p.package_kind,r.version FROM '.table('catalog_products').' c '.
        'JOIN '.table('software_product_offers').' o ON o.product_id=c.id '.
        'JOIN '.table('software_product_editions').' e ON e.id=o.edition_id '.
        'JOIN '.table('software_product_groups').' g ON g.id=e.group_id '.
        'JOIN '.table('software_product_packages').' p ON p.group_id=g.id AND p.asset_id=? '.
        'JOIN '.table('software_product_releases').' r ON r.group_id=g.id AND r.status=\'published\' '.
        'AND ((p.package_kind=\'full\' AND r.full_asset_id=p.asset_id) OR (p.package_kind=\'upgrade\' AND r.upgrade_asset_id=p.asset_id)) '.
        'WHERE c.sku=? AND r.version=? LIMIT 2',[(int)$asset['id'],$licenseSku,(string)($asset['version']??'')]);
    if(count($rows)!==1||!in_array($rows[0]['package_kind'],['full','upgrade'],true))return null;
    return ['kind'=>$rows[0]['package_kind'],'group_id'=>(int)$rows[0]['group_id'],'release_id'=>(int)$rows[0]['release_id']];
}

function software_asset_entitlement_authorized(int $clientId,int $licenseId,array $asset):?array{
    if($clientId<1||$licenseId<1||!software_commerce_ready())return null;
    $sku=(string)($asset['sku']??'');$released=$asset['released_at']??null;
    if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,59}$/D',$sku)
        ||!is_string($released)
        ||!preg_match('/^\\d{4}-\\d{2}-\\d{2} \\d{2}:\\d{2}:\\d{2}$/D',$released))return null;
    $license=one('SELECT l.*,e.invoice_id,e.unit_number,e.updates_until FROM '.table('website_licenses').' l JOIN '.table('software_entitlements').' e ON e.license_id=l.id WHERE l.id=? AND l.customer_id=? AND l.is_active=1 AND l.is_master=0',
        [$licenseId,$clientId]);
    if(!$license)return null;
    $context=software_asset_license_context($license,$asset);if($context===null)return null;
    $licenseSku=(string)$license['product_id'];
    if($license['invoice_id']!==null){
        $unit=(int)($license['unit_number']??0);
        $order=one('SELECT client_id,sku,quantity FROM '.table('software_orders').' WHERE invoice_id=?',
            [(int)$license['invoice_id']]);
        if(!$order||(int)$order['client_id']!==$clientId||(string)$order['sku']!==$licenseSku
            ||$unit<1||$unit>(int)$order['quantity'])return null;
    }elseif($license['unit_number']!==null){
        return null;
    }
    if($license['updates_until']!==null&&$released>(string)$license['updates_until'])return null;
    $domains=all('SELECT domain FROM '.table('license_domains').' WHERE license_id=? AND is_active=1 ORDER BY id LIMIT 25',[$licenseId]);
    foreach($domains as $domain){
        if(is_string($domain['domain']??null)&&software_grant_verdict($license,$domain['domain'])){
            $license['_software_package_kind']=$context['kind'];$license['_software_group_id']=$context['group_id'];
            $license['_software_release_id']=$context['release_id'];return $license;
        }
    }
    return null;
}

function software_asset_legacy_sql():string{
    return 'SELECT a.id,a.sku,a.version,a.title,a.released_at,l.id AS license_id,e.invoice_id,e.unit_number '.
        'FROM '.table('software_assets').' a JOIN '.table('website_licenses').' l ON l.product_id=a.sku '.
        'JOIN '.table('software_entitlements').' e ON e.license_id=l.id WHERE l.customer_id=? AND l.is_active=1 AND l.is_master=0 '.
        'AND a.is_published=1 AND a.released_at IS NOT NULL AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP()) '.
        'AND (e.updates_until IS NULL OR a.released_at<=e.updates_until)';
}

function software_asset_normalized_sql():string{
    return 'SELECT a.id,a.sku,a.version,a.title,a.released_at,l.id AS license_id,e.invoice_id,e.unit_number '.
        'FROM '.table('website_licenses').' l JOIN '.table('software_entitlements').' e ON e.license_id=l.id '.
        'JOIN '.table('catalog_products').' c ON c.sku=l.product_id JOIN '.table('software_product_offers').' o ON o.product_id=c.id '.
        'JOIN '.table('software_product_editions').' ed ON ed.id=o.edition_id '.
        'JOIN '.table('software_product_groups').' g ON g.id=ed.group_id '.
        'JOIN '.table('software_product_packages').' p ON p.group_id=g.id '.
        'JOIN '.table('software_product_releases').' r ON r.group_id=g.id AND r.status=\'published\' '.
        'AND ((p.package_kind=\'full\' AND r.full_asset_id=p.asset_id) OR (p.package_kind=\'upgrade\' AND r.upgrade_asset_id=p.asset_id)) '.
        'JOIN '.table('software_assets').' a ON a.id=p.asset_id AND a.version=r.version AND a.is_published=1 AND a.released_at IS NOT NULL '.
        'WHERE l.customer_id=? AND l.is_active=1 AND l.is_master=0 AND (e.expires_at IS NULL OR e.expires_at>UTC_TIMESTAMP()) '.
        'AND (e.updates_until IS NULL OR a.released_at<=e.updates_until)';
}

/** Duplicate matches count once. Discovery never grants permission to download. */
function software_asset_page_for_license(int $clientId,int $licenseId,?string $before):array{
    if($clientId<1||$licenseId<1||!software_commerce_ready())return [[],null];
    $queries=[software_asset_legacy_sql()];
    if(software_product_model_ready())$queries[]=software_asset_normalized_sql();
    $args=[];
    foreach($queries as &$sql){
        $sql.=' AND l.id=?';
        array_push($args,$clientId,$licenseId);
        if($before!==null){
            $sql.=' AND a.id<CAST(? AS UNSIGNED)';
            $args[]=$before;
        }
        $sql='(SELECT DISTINCT candidates.* FROM ('.$sql.') candidates ORDER BY id DESC LIMIT 21)';
    }
    unset($sql);
    $rows=all('SELECT * FROM ('.implode(' UNION ',$queries).') releases_for_license ORDER BY id DESC LIMIT 21',$args);
    if(count($rows)<=20)return [$rows,null];
    array_pop($rows);
    return [$rows,end($rows)['id']];
}

/** Bounded portal discovery; endpoint authorization remains authoritative. */
function software_asset_candidates_for_client(int $clientId):array{
    if($clientId<1||!software_commerce_ready())return [];
    $legacy=all(software_asset_legacy_sql().' ORDER BY a.sku,a.released_at DESC,a.id DESC,(e.invoice_id IS NULL),l.id LIMIT 250',[$clientId]);
    $normalized=[];
    if(software_product_model_ready())$normalized=all(software_asset_normalized_sql().' ORDER BY g.id,r.created_at DESC,p.sort_order,a.id,(e.invoice_id IS NULL),l.id LIMIT 250',[$clientId]);
    if($legacy===[])return array_slice($normalized,0,250);
    if($normalized===[])return array_slice($legacy,0,250);
    // Keep bounded discovery useful for both retained exact-SKU installs and
    // normalized products; endpoint authorization remains authoritative.
    return array_merge(array_slice($legacy,0,125),array_slice($normalized,0,125));
}

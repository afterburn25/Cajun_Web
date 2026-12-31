<?php
/** Bounded, read-only lists for the existing owner reconciliation forms. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}

function subscription_admin_page(string $queue):array {
    if(!staff_can('staff.manage')||support_current())throw new AdminCorrectiveException('Owner review is required.');
    $key='before_'.$queue;
    $cursor=$_GET[$key]??null;
    $invalid=$cursor!==null&&(!is_string($cursor)||!preg_match('/\A[1-9][0-9]{0,19}\z/',$cursor)
        ||(strlen($cursor)===20&&strcmp($cursor,'18446744073709551615')>0));
    if($invalid)$cursor=null;
    $limit=30;
    if($queue==='merchant'){
        $limit=10;
        // Keep unmatched records visible without displaying external identifiers.
        $sql='SELECT s.id,s.invoice_id,s.status,s.interval_months,s.billing_access_hold,
            (s.gateway_subscription_id IS NOT NULL AND s.gateway_subscription_id<>\'\') AS has_reference,
            (SELECT r.invoice_id FROM '.table('software_subscription_receipts').' r
             WHERE r.subscription_invoice_id=s.invoice_id ORDER BY r.id LIMIT 1) AS first_invoice
            FROM '.table('software_subscriptions').' s WHERE s.gateway_account_sha256 IS NULL';
        $params=[];
    }else{
        $sql='SELECT s.id,s.invoice_id,s.gateway_subscription_id,s.status,o.sku,c.name FROM '.table('software_subscriptions').
            ' s JOIN '.table('software_orders').' o ON o.invoice_id=s.invoice_id AND o.client_id=s.client_id
            JOIN '.table('studio_clients').' c ON c.id=s.client_id WHERE ';
        if($queue==='reconciliation'){
            $sql.='s.gateway_subscription_id IS NOT NULL AND s.status IN (?,?,?,?,?,?,?)';
            $params=['pending_first_payment','active','payment_failed','billing_suspended','cancelling','cancelled','review'];
        }elseif($queue==='payment_review'){
            $sql.='(s.billing_access_hold=1 OR s.status IN (?,?,?,?,?))';
            $params=['creating','payment_failed','billing_suspended','review','cancelling'];
        }else throw new LogicException('Unknown subscription list.');
    }
    if($cursor!==null){
        $sql.=' AND s.id<CAST(? AS UNSIGNED)';
        $params[]=$cursor;
    }
    $rows=all($sql.' ORDER BY s.id DESC LIMIT '.($limit+1),$params);
    $next=null;
    if(count($rows)>$limit){
        array_pop($rows);
        $next=(string)$rows[$limit-1]['id'];
    }
    return compact('rows','key','cursor','invalid','next');
}

function subscription_admin_links(array $page,string $anchor,string $label):void {
    if($page['invalid'])echo '<p role="alert">Invalid page reference. Showing the newest records.</p>';
    if($page['cursor']!==null){
        echo '<a class="btn outline" href="'.esc(admin_url('studio-licenses').'#'.$anchor).'">Newest '.esc($label).'</a> ';
    }
    if($page['next']!==null){
        $url=admin_url('studio-licenses',[$page['key']=>$page['next']]);
        echo '<a class="btn outline" href="'.esc($url.'#'.$anchor).'">Older '.esc($label).'</a>';
    }
}

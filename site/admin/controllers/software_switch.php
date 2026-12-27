<?php
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/app/licenses/software_plan_switch_owner.php';

function software_switch_review(array $owner):?array{
    $review=$_SESSION['software_switch_review']??null;
    if(!is_array($review))return null;
    $snapshot=$review['snapshot'];
    if($review['expires']<=time()||$snapshot['owner']!==(int)$owner['id']
        ||!hash_equals($snapshot['authority'],hash('sha256',(string)$owner['auth_version']))
        ||$snapshot['policy']['effective_at']<=gmdate('Y-m-d\TH:i:s\Z')){
        unset($_SESSION['software_switch_review']);
        return null;
    }
    return $review;
}

function software_switch_utc(string $value):string{
    $instant=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone('UTC'));
    if(!$instant||$instant->format('Y-m-d\TH:i')!==$value)throw new InvalidArgumentException('Choose a valid UTC date and time.');
    return $instant->format('Y-m-d\TH:i:s\Z');
}

function software_switch_invoice_review(array $owner):?array{
    $pending=$_SESSION['software_switch_invoice_review']??null;
    if(!is_array($pending))return null;
    if($pending['expires']<=time()||$pending['data']['owner_id']!==(int)$owner['id']
        ||!hash_equals($pending['authority'],hash('sha256',(string)$owner['auth_version']))
        ||$pending['data']['effective_at']<=gmdate('Y-m-d\TH:i:s\Z')){
        unset($_SESSION['software_switch_invoice_review']);
        return null;
    }
    return $pending;
}

function software_switch_admin_action(string $action):never{
    $owner=staff_owner('');
    staff_require('catalog.manage');
    if(($owner['role']??null)!=='owner'||support_current()||array_key_exists('support',$_GET)){
        throw new AdminCorrectiveException('Use your owner account outside support access.');
    }
    $confirmed=posted('confirm',1)==='1';
    if($action==='software_switch_setup'){
        if(!$confirmed)throw new InvalidArgumentException('Confirm optional storage preparation.');
        software_plan_switch_prepare();
        flash('Plan change storage is ready. No quotes have been created by setup.');
    }elseif($action==='software_switch_invoice_setup'){
        if(!$confirmed)throw new InvalidArgumentException('Confirm held invoice storage preparation.');
        software_plan_switch_invoice_prepare();
        flash('Held invoice storage is ready. No invoice was issued and no payment was taken.');
    }elseif($action==='software_switch_preview'){
        unset($_SESSION['software_switch_review']);
        $id='quote-'.bin2hex(random_bytes(16));
        $license=gint($_POST,'license_id',1,9999999);
        $source=one('SELECT customer_id FROM '.table('website_licenses').' WHERE id=?',[$license]);
        $product=gint($_POST,'target_id',1,9999999);
        $row=one('SELECT p.revision,s.revision AS policy_revision FROM '.table('catalog_products').' p JOIN '
            .table('software_product_policies').' s ON s.product_id=p.id WHERE p.id=?',[$product]);
        if(!$source||!$row)throw new InvalidArgumentException('Choose a current license and offer.');
        $overlap=posted('overlap',16);
        $retain=posted('retain',3);
        if(!in_array($retain,['yes','no'],true))throw new InvalidArgumentException('Choose whether existing access continues.');
        $charge=gint($_POST,'charge',0,9999999,-1);
        $credit=gint($_POST,'credit',0,9999999,-1);
        $policy=['effective_at'=>software_switch_utc(posted('effective',16)),
            'overlap_until'=>$overlap===''?null:software_switch_utc($overlap),
            'proration'=>$charge?($credit?'charge-and-credit':'charge'):($credit?'credit':'none'),
            'proration_charge_cents'=>$charge,'credit_cents'=>$credit,'retain_source_access'=>$retain==='yes'];
        $preview=software_plan_switch_owner_process($id,(int)$source['customer_id'],$license,$product,
            (int)$row['revision'],(int)$row['policy_revision'],$policy,true,true,null);
        $_SESSION['software_switch_review']=['token'=>bin2hex(random_bytes(32)),'expires'=>time()+600,
            'snapshot'=>$preview['snapshot']];
    }elseif($action==='software_switch_share'){
        $review=software_switch_review($owner);
        if(!$confirmed||!$review||!hash_equals($review['token'],posted('review_token',64))){
            throw new AdminCorrectiveException('Confirm the current review before sharing. Expired reviews must be prepared again.');
        }
        unset($_SESSION['software_switch_review']);
        $s=$review['snapshot'];
        software_plan_switch_owner_process($s['id'],$s['client_id'],$s['source']['source']['license_id'],
            (int)$s['offer']['id'],(int)$s['offer']['revision'],$s['licensing']['revision'],$s['policy'],true,false,$s);
        flash('Quote shared in My Software. No payment, license change or notification was triggered.');
    }elseif($action==='software_switch_invoice_review'){
        unset($_SESSION['software_switch_invoice_review']);
        $data=software_plan_switch_portal_invoice(posted('switch_id',96),gint($_POST,'customer_id',1,9999999),posted('quote_hash',64));
        $_SESSION['software_switch_invoice_review']=['token'=>bin2hex(random_bytes(32)),'expires'=>time()+600,
            'authority'=>hash('sha256',(string)$owner['auth_version']),'data'=>$data];
    }elseif($action==='software_switch_invoice_hold'){
        $pending=software_switch_invoice_review($owner);
        if(!$confirmed||!$pending||!hash_equals($pending['token'],posted('review_token',64))){
            throw new AdminCorrectiveException('Review and confirm the current held invoice first.');
        }
        unset($_SESSION['software_switch_invoice_review']);
        $data=$pending['data'];
        software_plan_switch_portal_invoice($data['switch_id'],$data['client_id'],$data['quote_hash'],$data['review_hash']);
        flash('One unpaid invoice is on hold. No payment was requested and no license changed.');
    }elseif($action==='software_switch_flag_payment'){
        if(!$confirmed)throw new InvalidArgumentException('Confirm that the payment outcome requires review.');
        software_plan_switch_flag_payment(posted('switch_id',96),gint($_POST,'customer_id',1,9999999),
            posted('quote_hash',64),posted('attempt_id',64),posted('invoice_hash',64),
            gint($_POST,'revision',6,7),posted('review_reason',20));
        flash('Payment marked for review. Keep the invoice on hold until independently reconciled. No payment or access changed.');
    }elseif(in_array($action,['software_switch_sandbox_bind','software_switch_sandbox_report'],true)){
        if(!https_request())throw new AdminCorrectiveException('Sandbox reporting requires HTTPS.');
        if(!$confirmed)throw new InvalidArgumentException('Confirm the selected sandbox reporting action.');
        $id=posted('switch_id',96);
        $client=gint($_POST,'customer_id',1,9999999);
        $hash=posted('quote_hash',64);
        $attempt=posted('attempt_id',64);
        if($action==='software_switch_sandbox_bind'){
            software_plan_switch_portal_sandbox_bind($id,$client,$hash,$attempt,
                gint($_POST,'gateway_revision',1,9999999),posted('account_sha256',64));
            flash('This attempt is permanently restricted to sandbox reporting. No transaction was requested.');
        }else{
            if(!consume_rate('software-switch-report-'.(int)$owner['id'],15,3600)){
                throw new AdminCorrectiveException('Reporting limit reached. Wait before checking another sandbox transaction.');
            }
            try{
                $proof=software_plan_switch_owner_sandbox_readback($id,$client,$hash,$attempt,posted('transaction_id',20),'',null,true);
            }catch(RuntimeException|InvalidArgumentException $e){
                throw new AdminCorrectiveException('Sandbox settlement could not be verified. Check the bound account, invoice and transaction. Preserve the hold.');
            }
            $reports=software_plan_switch_sandbox_observations($proof['attempt_id'],$proof['binding_sha256']);
            if($reports['review']||!$reports['last']){
                flash('Sandbox reports require reconciliation. Keep the invoice on hold and check the merchant records. Do not retry payment.','error');
            }else{
                flash('The sandbox settlement matched this held invoice. The observation was recorded. No real payment or license change was authorized.');
            }
        }
    }elseif($action==='software_switch_withdraw'){
        if(!$confirmed)throw new InvalidArgumentException('Confirm withdrawal of this exact unpaid quote.');
        software_plan_switch_owner_cancel(posted('switch_id',96),gint($_POST,'customer_id',1,9999999),
            gint($_POST,'revision',1,2),posted('quote_hash',64));
        flash('Quote withdrawn. Existing access and billing are unchanged.');
    }else throw new InvalidArgumentException('Unknown plan change action.');
    redirect(admin_url('studio-licenses').'#plan-changes');
}

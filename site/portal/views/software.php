<?php
/** Software lives inside the single, authenticated CajunWebPro client portal. */
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
use CajunWebPro\Foundation\Software\PlanSwitch;
require_once CWP_CODE_ROOT.'/app/billing/software_orders.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_products.php';
require_once CWP_CODE_ROOT.'/app/licenses/software_asset_access.php';

/** Keep BIGINT cursor values as canonical decimal strings, never as offsets or SQL fragments. */
function software_portal_history_query():array{
    $params=['software'=>1];
    if(array_key_exists('sw_decisions',$_GET)){
        $position=$_GET['sw_decisions'];
        if(!is_string($position)||!preg_match('/^[1-9][0-9]{0,5}\z/D',$position))fail_page('Invalid decision page.',400);
        $params['sw_decisions']=$position;
    }
    if(array_key_exists('sw_history',$_GET)){
        if($_GET['sw_history']!=='recurring')fail_page('Invalid software history filter.',400);
        $params['sw_history']='recurring';
    }
    foreach(['sw_before','sw_after','sw_invoice','sw_older','sw_newer','sw_license_before','sw_license_after','sw_release_for','sw_release_before'] as $name){
        if(!array_key_exists($name,$_GET))continue;
        $value=$_GET[$name];
        if(!is_string($value)||!preg_match('/^[1-9][0-9]{0,19}\z/D',$value)
            ||(strlen($value)===20&&strcmp($value,'18446744073709551615')>0)){
            fail_page('Invalid software history position.',400);
        }
        $params[$name]=$value;
    }
    if(isset($params['sw_before'],$params['sw_after'])||isset($params['sw_older'],$params['sw_newer'])
        ||isset($params['sw_license_before'],$params['sw_license_after'])
        ||(isset($params['sw_release_before'])&&!isset($params['sw_release_for']))
        ||isset($params['sw_invoice'])!==(isset($params['sw_older'])||isset($params['sw_newer']))){
        fail_page('Invalid software history position.',400);
    }
    return $params;
}

/** All queries supply an authenticated ownership predicate before seeking. */
function software_portal_history_page(string $sql,array $bindings,array $params,?string $invoice=null,bool $licenses=false):array{
    $orders=$invoice===null;
    [$older,$newer,$column,$size]=$orders?['sw_before','sw_after','o.id',25]:['sw_older','sw_newer','r.id',12];
    if($licenses)[$older,$newer,$column,$size]=['sw_license_before','sw_license_after','l.id',20];
    $active=$orders||($params['sw_invoice']??null)===$invoice;
    $forward=$active&&isset($params[$newer]);
    $pivot=$active?($params[$newer]??$params[$older]??null):null;
    if($pivot!==null){
        $sql.=' AND '.$column.($forward?' > ':' < ').'CAST(? AS UNSIGNED)';
        $bindings[]=$pivot;
    }
    $rows=all($sql.' ORDER BY '.$column.($forward?' ASC':' DESC').' LIMIT '.($size+1),$bindings);
    $more=count($rows)>$size;
    if($more)array_pop($rows);
    if($forward)$rows=array_reverse($rows);
    $base=array_diff_key($params,array_flip(['sw_invoice','sw_older','sw_newer']));
    if($orders)unset($base['sw_before'],$base['sw_after']);
    $anchor=$orders?'#software-orders':'#renewals-'.$invoice;
    $label=$orders?'orders':'renewals';
    if($licenses){
        $base=array_diff_key($params,array_flip([$older,$newer,'sw_release_for','sw_release_before']));
        $anchor='#software-licenses';
        $label='licenses';
    }
    $links=[];
    if($pivot!==null)$links['Latest '.$label]=$base;
    if(!$orders)$base['sw_invoice']=$invoice;
    if($rows&&($forward?$more:$pivot!==null))$links['Newer '.$label]=$base+[$newer=>$rows[0]['cursor_id']];
    if($rows&&($forward?$pivot!==null:$more))$links['Older '.$label]=$base+[$older=>$rows[count($rows)-1]['cursor_id']];
    $html=[];
    foreach($links as $text=>$query)$html[]='<a href="'.esc(studio_url($query).$anchor).'">'.$text.'</a>';
    return [$rows,$html?'<p class="software-history-links">'.implode(' · ',$html).'</p>':''];
}

/** Describe billing independently of the license lifecycle and deployment state. */
function software_portal_subscription_label(string $status,?string $closedAt,bool $held,?bool $paid=null):string{
    $label=match($status){
        'creating'=>'Enrollment pending',
        'pending_first_payment'=>'Awaiting first verified payment',
        'active'=>'Active recurring billing',
        'payment_failed'=>'Payment failed',
        'billing_suspended'=>'Billing suspended',
        'cancelling'=>'Cancellation pending',
        'cancelled'=>'Cancelled'.($closedAt===null?'':' on '.substr($closedAt,0,19).' UTC'),
        'review'=>'Billing review',
        'sandbox_test'=>'Sandbox test only',
        'awaiting_gateway_setup'=>'Gateway enrollment pending',
        default=>'Billing status: '.$status,
    };
    if($held)return $label.'. Payment hold blocks access. Contact billing for help.';
    if($paid===false){
        // Only the unpaid order establishes a first-payment lock. License cards
        // and paid orders can have an existing entitlement under review.
        $access=match($status){
            'review'=>' · software remains locked until payment is reconciled',
            'pending_first_payment'=>' · software remains locked until the first payment is verified',
            default=>'',
        };
        return $label.$access.'. This invoice is not marked paid.';
    }
    return $label.($status==='cancelled'?'. Automatic renewal is off.':'');
}

/** Preview only. The cancellation handler must recheck ownership and the locked record. */
function software_portal_can_cancel(array $subscription,?array $gateway):bool{
    if(!$gateway||!is_string($subscription['gateway_subscription_id'])
        ||!preg_match('/^[0-9]{1,25}$/D',$subscription['gateway_subscription_id']))return false;
    require_once CWP_CODE_ROOT.'/app/billing/authorize_net_contract.php';
    try{
        software_subscription_require_account($subscription,software_subscription_account($gateway));
        return true;
    }catch(RuntimeException){return false;}
}

function software_portal_render(?array $client,string $error=''):never{
    if(!$client)fail_page('Sign in to your own account to manage software.',403);
    $review=support_current()!==null;
    if(!$review)try{contact_require_permission('billing',(int)$client['id']);}catch(PDOException $e){throw $e;}catch(RuntimeException $e){fail_page($e->getMessage(),403);}
    $canPurchase=!$review&&!array_key_exists('contact_id',$_SESSION)&&!array_key_exists('contact_auth',$_SESSION);
    if($review)support_record('software.view','client',(string)$client['id']);
    header('Cache-Control: private, no-store');
    $gateway=null;
    if(software_commerce_ready()&&$canPurchase){
        try{
            require_once CWP_CODE_ROOT.'/app/billing/authorize_net_client.php';
            $gateway=software_anet_settings();
            authorize_net_security_headers($gateway['mode']);
        }catch(Throwable){$gateway=null;}
    }
    $history=software_portal_history_query();
    site_head('My Software & Licenses','portal');support_banner();
    echo '<section class="section"><div class="container">';
    echo '<p><a href="'.esc(studio_url()).'">Client workspace</a> / My Software</p><h1>Software & Licenses</h1>';
    show_flash();
    if($error!=='')echo '<p class="notice error" role="alert">'.esc($error).'</p>';
    if($review)echo '<p class="notice info">Administrator review is read-only. Licenses, orders and billing status are shown for this client; purchases, payments, downloads and installation changes require the customer account.</p>';
    if(!$canPurchase)echo '<p class="notice info">Software purchases, payments and recurring billing changes are managed by the primary client account. You can review existing licenses and invoices here.</p>';
    if(!software_commerce_ready()){
        echo '<p>Software purchases have not been enabled. Your existing hosting, domains and project records remain available.</p>';
    }else{
        $clientId=(int)$client['id'];
        if($canPurchase&&!array_key_exists('support',$_GET)){
            require_once CWP_CODE_ROOT.'/app/licenses/software_plan_switch_client.php';
            try{
                if(software_plan_switch_checkout_ready())echo software_portal_quotes($clientId);
            }catch(Throwable $exception){
                report_error($exception);
                // The quote transaction failed. Never reuse a partial render or offer a decision.
                // Independently recheck the schema, current account and complete payment history.
                $verifiedStatus='';
                try{
                    if(software_plan_switch_checkout_ready()){
                        $verifiedStatus=staff_transaction(static function()use($clientId):string{
                            $store=new \CajunWebPro\Foundation\Software\PlanSwitchStore(db(),config()['db']['prefix']);
                            return software_portal_held_changes($store,$clientId);
                        });
                    }
                }catch(Throwable $statusError){
                    report_error($statusError);
                }
                echo $verifiedStatus;
                echo $verifiedStatus===''
                    ?'<p class="notice error">Plan change status and quotes are temporarily unavailable. Check with billing before making another payment.</p>'
                    :'<p class="notice error">Plan change quotes are temporarily unavailable. Check with billing before making another payment.</p>';
            }
            try{
                echo software_portal_decisions($clientId,$history);
            }catch(Throwable $exception){
                report_error($exception);
                echo '<p class="notice error">Plan change decisions are temporarily unavailable.</p>';
            }
        }
        echo '<h2 id="software-licenses">My licenses</h2><div class="workspace-grid" data-software-licenses>';
        $canSoftwareDownloads=!$review&&contact_can('downloads');
        $summary=array_diff_key($history,array_flip(['sw_release_for','sw_release_before']));
        $selected=null;
        [$licenses,$licenseLinks]=software_portal_history_page('SELECT l.*,l.id AS cursor_id,e.invoice_id AS grant_invoice,e.license_type,e.licensee,e.expires_at,e.updates_until,e.max_installations, '
            .'s.status AS billing_status,s.billing_access_hold,s.billing_closed_at FROM '.table('website_licenses').' l '
            .'JOIN '.table('software_entitlements').' e ON e.license_id=l.id '
            .'LEFT JOIN '.table('software_subscriptions').' s ON s.invoice_id=e.invoice_id AND s.client_id=l.customer_id '
            .'WHERE l.customer_id=? AND l.is_master=0',[$clientId],$history,null,true);
        foreach($licenses as $lic){
            $expired=$lic['expires_at']!==null && $lic['expires_at']<=gmdate('Y-m-d H:i:s');
            $activeDomains=(int)query('SELECT COUNT(*) FROM '.table('license_domains').' WHERE license_id=? AND is_active=1',[$lic['id']])->fetchColumn();
            $lifecycle=software_grant_lifecycle((int)$lic['id']);
            $billingHold=$lic['billing_status']!==null&&software_subscription_access_suspended([
                'status'=>$lic['billing_status'],'billing_access_hold'=>$lic['billing_access_hold']]);
            $status=match($lifecycle['state']){
                'revoked'=>'Revoked',
                'suspended'=>'Suspended',
                default=>$billingHold?'Payment suspended':($expired?'Expired':($activeDomains===0?'Pending deployment':'Active'))
            };
            $canManageInstallations=!$review&&$lifecycle['state']==='active'&&!$expired;
            echo '<article class="workspace-card"><h3>'.esc($lic['product_id']).'</h3>';
            echo '<p>'.esc(ucfirst($lic['license_type'])).' · '.esc($status).'</p>';
            if($lic['license_type']===SoftwareLicensePolicy::TEMPORARY&&$lic['expires_at']!==null){
                if($lic['grant_invoice']===null){
                    echo '<p>Owner-issued license. This grant does not enroll you in automatic renewal.</p>';
                }elseif($lic['billing_status']!==null){
                    echo '<p>Paid through '.esc($lic['expires_at']).' UTC. See order #'.(int)$lic['grant_invoice'].' for billing status.</p>';
                }
            }
            if($lic['billing_status']!==null){
                echo '<p>Subscription: '.esc(software_portal_subscription_label($lic['billing_status'],
                    $lic['billing_closed_at'],$billingHold)).'</p>';
            }
            echo '<p>Licensed to: '.esc($lic['licensee']).'</p>';
            echo '<p>Key: <code>'.esc($lic['license_key']).'</code></p>';
            if($lic['expires_at']!==null&&($lic['license_type']!==SoftwareLicensePolicy::TEMPORARY||$lic['billing_status']===null))echo '<p>Expires '.esc($lic['expires_at']).' UTC</p>';
            if($lic['license_type']==='trial'&&$lic['expires_at']!==null&&!$expired){
                $remaining=max(0,(int)ceil((strtotime($lic['expires_at'].' UTC')-time())/86400));
                echo '<p>Trial: '.$remaining.' day'.($remaining===1?'':'s').' remaining</p>';
            }
            echo '<p>Updates: '.($lic['updates_until']===null?'Lifetime while license is valid':'through '.esc($lic['updates_until']).' UTC').'</p>';
            echo '<p>Installations: '.$activeDomains.' / '.(int)$lic['max_installations'].'</p>';
            if($canSoftwareDownloads){
                if(($history['sw_release_for']??null)===(string)$lic['id'])$selected=(int)$lic['id'];
                echo '<p><a href="'.esc(studio_url($summary+['sw_release_for'=>$lic['id']])).'#software-downloads">Browse releases for license #'.(int)$lic['id'].'</a></p>';
            }
            echo '<h4>Installation domains</h4>';
            foreach(license_domains((int)$lic['id']) as $domain){
                if(!(int)$domain['is_active'])continue;
                echo '<p>'.esc($domain['domain']).' · Active registration'.($canManageInstallations?'':' · changes paused').'</p>';
                if($canManageInstallations){
                    echo '<form method="post">'.support_csrf_field();
                    echo '<input type="hidden" name="action" value="license_domain_replace">';
                    echo '<input type="hidden" name="license_id" value="'.(int)$lic['id'].'">';
                    echo '<input type="hidden" name="old_domain" value="'.esc($domain['domain']).'">';
                    echo '<label>Move this installation<input name="new_domain" maxlength="253" required placeholder="new-domain.com"></label>';
                    echo '<button class="btn outline" type="submit">Replace domain</button></form>';
                    echo '<form method="post">'.support_csrf_field();
                    echo '<input type="hidden" name="action" value="license_domain_deactivate">';
                    echo '<input type="hidden" name="license_id" value="'.(int)$lic['id'].'">';
                    echo '<input type="hidden" name="domain" value="'.esc($domain['domain']).'">';
                    echo '<button class="btn outline" type="submit">Deactivate installation</button></form>';
                }
            }
            if($canManageInstallations&&$activeDomains<(int)$lic['max_installations']){
                echo '<form method="post">'.support_csrf_field();
                echo '<input type="hidden" name="action" value="license_domain_add">';
                echo '<input type="hidden" name="license_id" value="'.(int)$lic['id'].'">';
                echo '<label>Add installation domain<input name="domain" maxlength="253" required placeholder="another-site.com"></label>';
                echo '<button class="btn outline" type="submit">Add installation</button></form>';
            }
            $cooldown=(string)setting('software_domain_change_cooldown_hours','24');
            if($canManageInstallations){
                echo '<p class="hint">Replacing the domain deauthorizes the previous installation at its next successful license check. ';
                echo 'Domain moves are subject to the current '.esc($cooldown).'-hour replacement cooldown.</p>';
            }elseif($lifecycle['state']==='revoked'){
                echo '<p class="notice error">This license was revoked. Contact support if you believe it should be restored.</p>';
            }elseif($lifecycle['state']==='suspended'){
                echo '<p class="notice info">This license is temporarily suspended. Installation changes are paused until the owner resumes it.</p>';
            }
            require_once CWP_CODE_ROOT.'/app/licenses/software_usage.php';
            $observations=software_usage_for_customer((int)$lic['id'],$clientId);
            if($observations){
                echo '<h4>Last successful license checks</h4>';
                foreach($observations as $ob)echo '<p>'.esc($ob['domain']).' · '.esc($ob['last_seen']).' UTC</p>';
            }
            echo '</article>';
        }
        if(!$licenses)echo $licenseLinks?'<p>No licenses on this page.</p>':'<p>No issued software licenses yet.</p>';
        echo '</div>'.$licenseLinks.'<h2 id="software-downloads">Purchased downloads</h2>';
        $assets=[];$next=null;
        $filtered=isset($history['sw_release_for']);
        if($canSoftwareDownloads&&$filtered){
            echo '<p><a href="'.esc(studio_url($summary)).'#software-downloads">Download overview</a></p>';
            if($selected!==null){
                echo '<h3>License #'.$selected.'</h3>';
                [$assets,$next]=software_asset_page_for_license($clientId,$selected,$history['sw_release_before']??null);
            }
        }elseif($canSoftwareDownloads){
            $assets=software_asset_candidates_for_client($clientId);
        }
        $shown=[];$downloadCount=0;
        foreach($assets as $asset){
            if(isset($shown[(int)$asset['id']]))continue;
            if(!software_asset_entitlement_authorized($clientId,(int)$asset['license_id'],$asset))continue;
            $shown[(int)$asset['id']]=true;$downloadCount++;
            $source=(int)($asset['invoice_id']??0)>0
                ?' · purchase #'.(int)$asset['invoice_id'].(($asset['unit_number']??null)!==null?' · unit '.(int)$asset['unit_number']:'')
                :' · owner-issued license #'.(int)$asset['license_id'];
            echo '<p><a href="'.esc(site_url('api/software-download.php?id='.$asset['id'].'&license='.$asset['license_id'])).'">'.esc($asset['title'].' · v'.$asset['version']).' — Download ZIP</a>'.esc($source).'</p>';
        }
        if($downloadCount===0&&$filtered&&$canSoftwareDownloads)echo '<p>No eligible downloads on this page.</p>';
        elseif($downloadCount===0)echo $canSoftwareDownloads?'<p>No eligible software downloads yet.</p>':'<p>Your contact permissions do not include downloads.</p>';
        if($selected!==null){
            $latest=$summary+['sw_release_for'=>$selected];
            if(isset($history['sw_release_before']))echo '<p><a href="'.esc(studio_url($latest)).'#software-downloads">Latest releases</a></p>';
            if($next!==null)echo '<p><a href="'.esc(studio_url($latest+['sw_release_before'=>$next])).'#software-downloads">Older releases</a></p>';
        }
        echo '<h2 id="software-orders">Software orders and invoices</h2>';
        $recurringOnly=isset($history['sw_history']);
        echo '<p>'.($recurringOnly?'<a href="'.esc(studio_url(['software'=>1])).'#software-orders">All orders</a> · <strong>Recurring orders</strong>':
            '<strong>All orders</strong> · <a href="'.esc(studio_url(['software'=>1,'sw_history'=>'recurring'])).'#software-orders">Recurring orders</a>').'</p>';
        [$orders,$orderLinks]=software_portal_history_page('SELECT o.*,o.id AS cursor_id,i.status,i.amount_cents,i.reference,i.title AS invoice_title,i.currency AS invoice_currency,c.active AS owner_active FROM '.table('software_orders').' o JOIN '.table('studio_invoices').' i ON i.id=o.invoice_id '.
            'JOIN '.table('studio_jobs').' j ON j.id=i.job_id AND j.client_id=o.client_id '.
            'JOIN '.table('studio_clients').' c ON c.id=j.client_id WHERE o.client_id=?'.
            ($recurringOnly?" AND o.billing_term IN ('month','year')":''),[$clientId],$history);
        if(!$orders)echo '<p>No orders in this selection.</p>';
        $ticketSupport=null;
        foreach($orders as $order){
            echo '<article class="workspace-card"><h3>'.esc($order['sku']).' · '.esc($order['reference']).'</h3>';
            echo '<p>Domain: '.esc($order['domain']).' · '.esc($order['status']);
            echo ' · $'.esc(number_format((int)$order['amount_cents']/100,2));
            echo ' · <a href="'.esc(studio_url(['invoice'=>$order['invoice_id']])).'">Invoice</a></p>';
            if(in_array($order['billing_term'],['month','year'],true)){
                [$renewals,$renewalLinks]=software_portal_history_page('SELECT r.id AS cursor_id,i.id,i.reference,i.status,i.amount_cents,i.paid_at FROM '.table('software_subscription_receipts').' r JOIN '.table('studio_invoices').' i ON i.id=r.invoice_id '.
                    'JOIN '.table('studio_jobs').' j ON j.id=i.job_id AND j.client_id=? '.
                    'WHERE r.subscription_invoice_id=? AND r.invoice_id<>r.subscription_invoice_id',[$clientId,$order['invoice_id']],$history,(string)$order['invoice_id']);
                if($renewals||$renewalLinks!==''){
                    echo '<h4 id="renewals-'.(int)$order['invoice_id'].'">Renewal invoices</h4>';
                    if(!$renewals)echo '<p>No renewals at this position.</p>';
                    echo '<ul>';
                    foreach($renewals as $renewal){
                        echo '<li>'.esc($renewal['reference']).' · '.esc($renewal['status']).' · $'.esc(number_format((int)$renewal['amount_cents']/100,2));
                        if($renewal['paid_at']!==null)echo ' · paid '.esc($renewal['paid_at']).' UTC';
                        echo ' · <a href="'.esc(studio_url(['invoice'=>$renewal['id']])).'">Invoice</a></li>';
                    }
                    echo '</ul>'.$renewalLinks;
                }
                $sub=one('SELECT status,billing_access_hold,billing_closed_at,gateway_subscription_id,gateway_account_sha256 FROM '.table('software_subscriptions').' WHERE invoice_id=? AND client_id=?',[$order['invoice_id'],$clientId]);
                if($sub){
                    $invoicePaid=(string)$order['status']==='paid';
                    $subscriptionLabel=software_portal_subscription_label($sub['status'],$sub['billing_closed_at'],
                        software_subscription_access_suspended($sub),$invoicePaid);
                    echo '<p class="hint">Subscription: '.esc($subscriptionLabel).'</p>';
                }
                if($canPurchase && $sub && in_array($sub['status'],['pending_first_payment','active','payment_failed','billing_suspended','sandbox_test'],true)){
                    if(!software_portal_can_cancel($sub,$gateway)){
                        echo '<p class="notice error" data-cancellation-review>Online cancellation is unavailable. Renewals may continue. Contact billing to cancel and include invoice '.esc($order['reference']).'.';
                        $ticketSupport??=support_tickets_ready();
                        if($ticketSupport)echo ' <a href="'.esc(studio_url(['tickets'=>1])).'">Support tickets</a>';
                        echo '</p>';
                    }else{
                        echo '<form method="post">'.support_csrf_field();
                        echo '<input type="hidden" name="action" value="software_subscription_cancel">';
                        echo '<input type="hidden" name="invoice_id" value="'.(int)$order['invoice_id'].'">';
                        echo '<p class="hint">Cancellation stops future renewals. Check My licenses for access dates and any holds.</p>';
                        echo '<button class="btn outline" type="submit">Cancel future renewal payments</button></form>';
                    }
                }
            }
            if($canPurchase && $order['status']==='issued' && $gateway && $gateway['client_key']!==''){
                $recurring=in_array($order['billing_term'],['month','year'],true);
                $prior=$recurring?
                    one('SELECT status,client_id,amount_cents FROM '.table('software_subscriptions').' WHERE invoice_id=?',[$order['invoice_id']]):
                    one('SELECT status,client_id,amount_cents FROM '.table('software_charges').' WHERE invoice_id=?',[$order['invoice_id']]);
                $retryable=!$recurring&&$prior&&in_array($prior['status'],['declined','sandbox_test'],true);
                require_once CWP_CODE_ROOT.'/app/billing/software_charge_guard.php';
                $overlap=false;$heldSwitch=false;
                $consistent=!$prior||((int)$prior['client_id']===$clientId&&(int)$prior['amount_cents']===(int)$order['amount_cents']);
                if($consistent&&(!$prior||$retryable)){
                    try{
                        software_payment_review_details($order,software_order_policy_snapshot($order),[
                            'id'=>$order['invoice_id'],'client_id'=>$clientId,'active'=>$order['owner_active'],
                            'currency'=>$order['invoice_currency'],'amount_cents'=>$order['amount_cents'],'title'=>$order['invoice_title'],
                        ]);
                    }catch(SoftwareSwitchOverlap){
                        $overlap=true;$heldSwitch=true;
                    }catch(SoftwareSubscriptionOverlap){
                        $overlap=true;
                    }catch(JsonException|RuntimeException){$consistent=false;}
                }
                if($heldSwitch){
                    echo '<p class="notice warning">Enrollment paused. Ask billing to review the pending plan change for this site before paying.</p>';
                }elseif($overlap){
                    echo '<p class="notice warning">Enrollment paused. Ask billing to review the existing subscription for this software and domain before paying.</p>';
                }elseif(!$consistent){
                    echo '<p class="notice warning">Checkout paused. Ask billing to verify this invoice against your original software order before paying.</p>';
                }elseif($prior&&!$retryable){
                    echo '<p class="notice info">Payment status: '.esc($prior['status']).'. Contact billing before attempting another charge.</p>';
                }else{
                    if($retryable)echo '<p class="notice info">Previous '.esc($prior['status']).' attempt is closed. You may submit a fresh card token for this invoice.</p>';
                    echo '<form method="post" data-authorize-net data-login="'.esc($gateway['login']).'" data-client-key="'.esc($gateway['client_key']).'">';
                    echo support_csrf_field();
                    echo '<input type="hidden" name="action" value="'.($recurring?'software_subscription_enroll':'software_charge').'">';
                    echo '<input type="hidden" name="invoice_id" value="'.(int)$order['invoice_id'].'">';
                    echo '<input type="hidden" name="request_key" value="'.bin2hex(random_bytes(32)).'">';
                    echo '<input type="hidden" name="descriptor"><input type="hidden" name="payment_token">';
                    echo '<label>Card number<input data-card-number autocomplete="cc-number" inputmode="numeric" minlength="13" maxlength="23" required></label>';
                    echo '<label>Expiration month (MM)<input data-card-month autocomplete="cc-exp-month" inputmode="numeric" pattern="[0-9]{2}" maxlength="2" required></label>';
                    echo '<label>Expiration year (YY)<input data-card-year autocomplete="cc-exp-year" inputmode="numeric" pattern="[0-9]{2}" maxlength="2" required></label>';
                    echo '<label>Security code<input data-card-code autocomplete="cc-csc" inputmode="numeric" minlength="3" maxlength="4" required></label>';
                    echo '<p class="hint">Card details are sent directly to Authorize.net for tokenization and are not included in this form submission.</p>';
                    if($recurring)echo '<p class="hint">Your '.esc($order['billing_term']).' subscription bills on the gateway schedule. Creating a subscription does not authorize software until its first charge succeeds.</p>';
                    if($gateway['mode']==='sandbox')echo '<p class="notice info">Sandbox test only. This cannot settle a real invoice or issue a paid license.</p>';
                    echo '<p role="alert" data-payment-error></p>';
                    echo '<button class="btn gold" type="submit">'.($recurring?'Enroll in recurring billing':'Pay invoice securely').'</button></form>';
                }
            }elseif($order['status']==='issued'&&$canPurchase){
                echo '<p class="hint">Online card checkout is currently disabled. Your invoice remains available.</p>';
            }
            echo '</article>';
        }
        echo $orderLinks;
        if($canPurchase){echo '<h2>Purchase software</h2>';
        foreach(catalog_public() as $offer){
            if(!software_order_offer($offer))continue;
            $policy=software_product_policy((int)$offer['id']);
            echo '<article class="workspace-card"><h3>'.esc($offer['title']).'</h3><p>'.esc($offer['summary']).'</p>';
            echo '<p>$'.esc(number_format((int)$offer['amount_cents']/100,2)).' per license · '.esc(catalog_terms()[$offer['term']]).'</p>';
            if((int)$offer['setup_cents']>0)echo '<p>One-time setup fee per order: $'.esc(number_format((int)$offer['setup_cents']/100,2)).'</p>';
            if(trim((string)$offer['terms'])!=='')echo '<p><strong>Offer terms</strong><br>'.nl2br(esc($offer['terms'])).'</p>';
            echo '<p class="hint">Licensing: '.((int)$policy['update_months']===0?'updates while the license remains valid':(int)$policy['update_months'].' months of updates from issue');
            echo ' · up to '.(int)$policy['max_installations'].' concurrent installation'.((int)$policy['max_installations']===1?'':'s').' per license.</p>';
            if($policy['module_key']!=='')echo '<p class="hint">Module: <code>'.esc($policy['module_key']).'</code></p>';
            if($policy['dependency_skus'])echo '<p class="hint">Product dependencies: '.esc(implode(', ',$policy['dependency_skus'])).'. Review these requirements before purchase.</p>';
            echo '<form method="post">'.support_csrf_field().'<input type="hidden" name="action" value="software_order_buy">';
            echo '<input type="hidden" name="product_id" value="'.(int)$offer['id'].'">';
            echo '<input type="hidden" name="revision" value="'.(int)$offer['revision'].'">';
            echo '<input type="hidden" name="policy_revision" value="'.(int)$policy['revision'].'">';
            echo '<input type="hidden" name="request_key" value="'.bin2hex(random_bytes(32)).'">';
            echo '<label>Installation domain<input name="domain" maxlength="253" required placeholder="example.com"></label>';
            echo '<label>Licenses<input name="quantity" type="number" min="1" max="25" value="1" required></label>';
            if($offer['term']!=='once')echo '<p class="hint">Already subscribed on this site? Ask billing for a plan change before ordering another term.</p>';
            if($offer['term']!=='once')echo '<label><input name="subscribe" type="checkbox" value="1" required> I authorize the '.esc($offer['term']).' subscription and understand recurring charges and cancellation terms.</label>';
            echo '<button class="btn gold" type="submit">Create invoice</button></form></article>';
        }
        }
    }
    echo '</div></section>';
    if($gateway){
        $external=$gateway['mode']==='sandbox'?'https://jstest.authorize.net/v1/Accept.js':'https://js.authorize.net/v1/Accept.js';
        echo '<script nonce="'.nonce().'" defer src="'.esc($external).'"></script>';
        echo '<script nonce="'.nonce().'" defer src="'.esc(site_url('assets/js/authorize-net-checkout.js')).'"></script>';
    }
    site_foot(false);
    exit;
}

/**
 * Authenticate the primary customer in the transaction. Replay the signed-in
 * customer's journal and its separate held invoice even if catalog terms changed.
 * The current catalog supplies neither the historical amount nor payment status.
 */
function software_portal_held_changes(\CajunWebPro\Foundation\Software\PlanSwitchStore $store,int $clientId):string{
    software_current_client($clientId);
    $rows=all('SELECT switch_id FROM '.table('software_plan_switches')
        .' WHERE client_id=? AND (state IN (?,?) OR (revision>=6 AND state IN (?,?,?))) ORDER BY switch_id LIMIT 201',
        [$clientId,PlanSwitch::PAYMENT_REVIEW,PlanSwitch::PAYMENT_PENDING,PlanSwitch::ACCEPTED,PlanSwitch::PAYMENT_REFUSED,PlanSwitch::PAID]);
    if(count($rows)>200)throw new RuntimeException('Plan switch history requires separate owner review.');
    $cards='';$interrupted=false;
    foreach($rows as $row){
        $change=$store->load($row['switch_id'],$clientId);
        if(!$change)throw new RuntimeException('Plan change history changed during review.');
        $invoice=$change->paymentHeldInvoice();
        if(!$invoice){
            // A verified pending or uncertain history can predate invoice storage.
            // Keep internal quote identifiers and payment details out of this notice.
            if(in_array($change->state(),[PlanSwitch::PAYMENT_PENDING,PlanSwitch::PAYMENT_REVIEW],true)){
                $interrupted=true;
            }
            continue;
        }
        [$title,$help]=match($change->state()){
            PlanSwitch::PAYMENT_REVIEW=>['Payment under review','Billing is checking the payment outcome. Do not pay again.'],
            PlanSwitch::PAYMENT_PENDING=>['Plan change on hold','Payment has not been confirmed. Do not pay again.'],
            PlanSwitch::PAID=>['Payment confirmed','The plan change has not yet been applied. Do not pay again.'],
            PlanSwitch::PAYMENT_REFUSED=>['Payment declined','Contact billing before trying again.'],
            PlanSwitch::ACCEPTED=>['No payment recorded','Contact billing before trying again.'],
            default=>throw new RuntimeException('Plan change history changed during review.')
        };
        $schedule=software_plan_switch_hold_schedule($invoice);
        $late=$schedule['start_reached']&&in_array($change->state(),[
            PlanSwitch::PAYMENT_PENDING,PlanSwitch::PAYMENT_REVIEW,PlanSwitch::PAID
        ],true);
        $amount=$invoice['amount_cents'];
        $cards.='<article class="workspace-card" style="overflow-wrap:anywhere"><h3>'.$title.'</h3><p>License #'.(int)$invoice['source_license_id']
            .' &middot; '.esc($invoice['target_sku']).' &middot; '.esc($invoice['currency']).' '
            .intdiv($amount,100).'.'.str_pad((string)($amount%100),2,'0',STR_PAD_LEFT).'</p>'
            .'<div data-switch-schedule><p>'.esc($schedule['cadence']).' plan &middot; Hold recorded '.esc($schedule['created']).'</p>'
            .'<p>Proposed start '.esc($schedule['proposed']).'</p>'
            .'<p data-quoted-rights>Original quote &middot; '.esc(software_plan_switch_quoted_rights($change)).'</p>'
            .($late?'<p class="notice error">The proposed start has passed. Contact billing with the quote reference below.</p>':'')
            .'</div><p>'.$help.'</p><p>Quote reference '.esc($change->id).'</p></article>';
    }
    if($interrupted){
        $cards='<article class="workspace-card" data-plan-change-interrupted><h3>Plan change needs verification</h3>'
            .'<p>We could not confirm the payment status. Do not pay again. Contact billing to check your plan change.</p></article>'.$cards;
    }
    return $cards===''?'':'<section id="plan-change-status"><h2>Plan change status</h2><div class="workspace-grid">'.$cards.'</div></section>';
}

/** Read the customer's own decisions independently of the currently available offers.
 * The original decision is not a payment. Once billing starts, only the separate
 * verified payment history may describe it. Never show unanswered withdrawals.
 */
function software_portal_decisions(int $clientId,array $params):string{
    if(!software_plan_switch_ready())return '';
    return staff_transaction(function()use($clientId,$params):string{
        software_current_client($clientId);
        $page=(int)($params['sw_decisions']??1);
        if($page<1||$page>999999)throw new InvalidArgumentException('Invalid decision page.');
        $store=new \CajunWebPro\Foundation\Software\PlanSwitchStore(db(),config()['db']['prefix']);
        // Only a successfully recorded portal decision may expose the reference.
        // Retired offers can still be identified without publishing private quotes.
        $rows=all('SELECT s.switch_id FROM '.table('software_plan_switches').' s'
            .' WHERE s.client_id=? AND ((s.revision=2 AND s.state IN (?,?)) OR (s.revision=3 AND s.state=?))'
            .' AND EXISTS (SELECT 1 FROM '.table('audit').' a WHERE a.user_id=s.client_id'
            .' AND a.action=CASE WHEN s.state=? THEN ? ELSE ? END'
            ." AND CAST(a.detail AS BINARY)=CAST(CONCAT(s.switch_id,' ',s.quote_hash) AS BINARY))"
            .' ORDER BY s.switch_id LIMIT 6 OFFSET '.(($page-1)*5),
            [$clientId,PlanSwitch::ACCEPTED,PlanSwitch::DECLINED,PlanSwitch::CANCELLED,PlanSwitch::DECLINED,
                'license.software.plan_switch.portal_decline','license.software.plan_switch.portal_accept']);
        if(!$rows&&$page===1)return '';
        $cards='';
        foreach(array_slice($rows,0,5) as $row){
            $quote=$store->load($row['switch_id'],$clientId);
            if(!$quote)throw new RuntimeException('Quote history changed during review.');
            $events=$quote->history();
            $state=$quote->state();
            $withdrawn=$state===PlanSwitch::CANCELLED;
            $declined=$state===PlanSwitch::DECLINED;
            if((!$withdrawn&&!$declined&&$state!==PlanSwitch::ACCEPTED)
                ||count($events)!==($withdrawn?3:2)||$events[1]['actor']!=='client:'.$clientId
                ||$events[1]['action']!==($declined?'decline':'accept')
                ||$events[1]['evidence']!==$quote->quoteHash()){
                throw new RuntimeException('Quote decision could not be verified.');
            }
            $title=$withdrawn?'Withdrawn after acceptance':($declined?'Quote declined':'Quote accepted');
            $cards.='<article class="workspace-card" style="overflow-wrap:anywhere"><h3>'.$title.'</h3>'
                .'<p>License #'.(int)$quote->source['license_id'].' &middot; '.esc($quote->target['sku']).'</p>'
                .'<p>Quote reference '.esc($quote->id).'</p><p>'.($declined?'Declined':'Accepted').' at '.esc($events[1]['at']).'</p>'
                .($withdrawn?'<p>Withdrawn at '.esc($events[2]['at']).'</p>':'').'</article>';
        }
        unset($params['sw_decisions']);
        $links=[];
        foreach([$page-1=>'Previous decisions',$page+1=>'Next decisions'] as $number=>$label){
            if($number<1||$number>999999||($number>$page&&count($rows)<=5))continue;
            $links[]='<a href="'.esc(studio_url($params+['sw_decisions'=>$number]).'#software-decisions').'">'.$label.'</a>';
        }
        return '<section id="software-decisions"><h2>Plan change decisions</h2>'
            .'<p>Listed by quote reference. A decision alone does not authorize a payment or change your access. Quotes in billing are tracked separately.</p>'
            .($cards!==''?'<div class="workspace-grid">'.$cards.'</div>':'<p>No decisions on this page.</p>')
            .($links?'<p class="software-history-links">'.implode(' &middot; ',$links).'</p>':'').'</section>';
    });
}

/** Only verified, current quotes for the primary customer appear here. */
function software_portal_quotes(int $clientId):string{
    if(!software_plan_switch_ready())return '';
    return staff_transaction(function()use($clientId):string{
        $store=new \CajunWebPro\Foundation\Software\PlanSwitchStore(db(),config()['db']['prefix']);
        $status=software_portal_held_changes($store,$clientId);
        $html='';
        // Reuse a locked source only within this render. POST always resolves it again.
        $sources=[];
        $cadence=['once'=>'one-time','month'=>'monthly','year'=>'annual'];
        $money=static fn(int $value):string=>'USD '.intdiv($value,100).'.'.str_pad((string)($value%100),2,'0',STR_PAD_LEFT);
        $rows=all('SELECT switch_id FROM '.table('software_plan_switches')
            ." WHERE client_id=? AND state='quoted' AND revision=1 ORDER BY switch_id",[$clientId]);
        foreach($rows as $row){
            $q=$store->load($row['switch_id'],$clientId);
            if(!$q||$q->state()!=='quoted'||$q->policy['effective_at']<=gmdate('Y-m-d\TH:i:s\Z'))continue;
            $current=software_plan_switch_portal_offer($q,false);
            if(!$current)continue;
            [$offer,$policy]=$current;
            $from=$q->source;$to=$q->target;$terms=$q->policy;
            $licenseId=$from['license_id'];
            if(!array_key_exists($licenseId,$sources)){
                try{
                    $sources[$licenseId]=software_plan_switch_source($clientId,$licenseId);
                }catch(PDOException $e){
                    throw $e;
                }catch(RuntimeException|InvalidArgumentException){
                    // A change to the predecessor blocks acceptance, not an explicit decline.
                    $sources[$licenseId]=null;
                }
            }
            $eligible=$sources[$licenseId]===$from
                &&software_dependencies_satisfied($clientId,$policy['dependency_skus']);
            $html.='<article class="card"><h3>'.esc($offer['title']).'</h3><p>Reference '.esc($q->id)
                .' for license #'.$from['license_id'].' &middot; '.esc($from['sku']).' ('.$cadence[$from['cadence']].')'
                .' &rarr; '.esc($to['sku']).' ('.$cadence[$to['cadence']].')</p>'
                .'<p>Plan price '.esc($money($to['amount_cents'])).' &middot; Proration charge '.$money($terms['proration_charge_cents'])
                .' &middot; Credit '.$money($terms['credit_cents']).'</p>'
                .(!$eligible?'<p class="notice warning">This quote no longer matches your license or eligibility. You can decline it or ask billing for a new quote.'
                    :'<p>Decide before the proposed start time of '.esc($terms['effective_at']).'. '
                    .($from['perpetual']?'Your existing perpetual license stays in place.'
                    :'Paid through '.esc($from['paid_through']).'. Overlap through '.esc($terms['overlap_until']).'. '
                    .($terms['retain_source_access']?'Existing access retained.':'Existing access ends after overlap.'))).'</p>'
                .(isset($current[2])?'<p>'.esc(software_plan_switch_delivery_summary($current[2])).'</p>':'')
                .'<p>Installation limit '.(int)$policy['max_installations'].'.'
                .($to['cadence']!=='once'?' Updates through the paid period.'
                    :($policy['update_months']>0?' Updates for '.$policy['update_months'].' months.':' No fixed update cutoff.'))
                .($policy['dependency_skus']?' Requires '.esc(implode(', ',$policy['dependency_skus'])).'.':'').'</p>'
                .'<h4>Offer terms</h4><p>'.nl2br(esc($offer['terms'])).'</p>'
                .'<p>This decision records your choice only. It does not authorize payment, cancel a subscription or change access.</p>'
                .'<form method="post">'.support_csrf_field()
                .'<input type="hidden" name="action" value="software_switch_decision">'
                .'<input type="hidden" name="switch_id" value="'.esc($q->id).'">'
                .'<input type="hidden" name="revision" value="1">'
                .'<input type="hidden" name="quote_hash" value="'.esc($q->quoteHash()).'">'
                .'<fieldset><legend>Decision for '.esc($q->id).'</legend>'
                .($eligible?'<label><input type="radio" name="choice" value="accept" required> Accept quote</label>':'')
                .'<label><input type="radio" name="choice" value="decline" required> Decline quote</label>'
                .'<label><input type="checkbox" name="confirm" value="1" required> I reviewed the quote and terms above.</label>'
                .'<button class="btn" type="submit">'.($eligible?'Record decision':'Decline quote').'</button></fieldset></form></article>';
        }
        return $status.($html===''?'':'<section><h2>Plan change quotes</h2>'.$html.'</section>');
    });
}

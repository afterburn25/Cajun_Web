<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/app/providers/workspace.php';
require_once CWP_CODE_ROOT.'/app/providers/checks.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_password_reset_template.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_schedule.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_stackcp_prerequisites.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_stackcp_access.php';
require_once CWP_CODE_ROOT.'/app/providers/operations.php';
require_once CWP_CODE_ROOT.'/app/providers/inventory.php';
require_once CWP_CODE_ROOT.'/app/providers/reconcile.php';
require_once CWP_CODE_ROOT.'/app/providers/domain_search.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_mailboxes.php';

require_once CWP_CODE_ROOT.'/admin/controllers/provider_registrar.php';
require_once CWP_CODE_ROOT.'/admin/controllers/domain_renewals.php';
require_once CWP_CODE_ROOT.'/admin/controllers/domain_renewal_agreements.php';
require_once CWP_CODE_ROOT.'/admin/controllers/domain_renewal_dispatch.php';
require_once CWP_CODE_ROOT.'/admin/controllers/domain_contracts.php';
require_once CWP_CODE_ROOT.'/admin/controllers/domain_expiry.php';
require_once CWP_CODE_ROOT.'/admin/controllers/service_observations.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_package_php.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_document_roots.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_package_force_ssl.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_directory_listing.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_force_ssl_controls.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_directory_listing_controls.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_package_wordpress_installed.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_forwarding.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_registration_periods.php';

require_once CWP_CODE_ROOT.'/app/providers/cloud_sites.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_cloud_confirmation.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_cloud_site_requests.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_cloud_site_request_confirmation.php';
require_once CWP_CODE_ROOT.'/admin/controllers/provider_cloud_providers.php';
use CajunWebPro\Foundation\Provider\OperationResult;
use CajunWebPro\Foundation\TwentyI\Operations\TwentyIOperationRegister;

function provider_inventory_message(?string $code):string {
    return [
        'complete'=>'The observed package list was saved.',
        'partial'=>'A partial observation was saved; some reported packages could not be validated.',
        'unavailable'=>'No usable inventory was returned. The last good observation is unchanged.',
        'refused'=>'The refresh was refused before a usable read completed. No observation changed.',
        'credential'=>'Protected credentials could not be opened. Check the original private key and saved settings.',
        'access_changed'=>'Current access or the saved profile changed during the refresh. No observation was recorded under the stale settings.',
    ][$code??'']??'The refresh did not complete. Try again after the cooldown.';
}

function provider_inventory_admin_action(string $action):void {
    if(str_starts_with($action,'provider_inventory_cloud_request_')){provider_cloud_site_requests_admin_action($action);return;}
    if (str_starts_with($action,'provider_inventory_stackcp_access_')) provider_stackcp_access_admin_action($action);
    if (str_starts_with($action,'provider_inventory_stackcp_')) provider_stackcp_admin_action($action);
    if(str_starts_with($action,'provider_inventory_contract_'))domain_contracts_admin_action($action);
    if(str_starts_with($action,'provider_inventory_expiry_'))domain_expiry_admin_action($action);
    if(str_starts_with($action,'provider_inventory_period_'))provider_registration_period_admin_action($action);
    if(str_starts_with($action,'provider_inventory_cloud_providers_')){provider_cloud_providers_admin_action($action);return;}
    if(str_starts_with($action,'provider_inventory_php_'))provider_php_admin_action($action);
    if(str_starts_with($action,'provider_inventory_document_roots_'))provider_document_roots_admin_action($action);
    if(str_starts_with($action,'provider_inventory_force_ssl_'))provider_force_ssl_admin_action($action);
    if(str_starts_with($action,'provider_inventory_directory_indexing_'))provider_directory_indexing_admin_action($action);
    if(str_starts_with($action,'provider_inventory_wp_installed_'))provider_wp_installed_admin_action($action);
    if(str_starts_with($action,'provider_inventory_history_'))service_observations_admin_action($action);
    if(str_starts_with($action,'provider_inventory_forwarding_'))provider_forwarding_admin_action($action);
    if(in_array($action,['provider_inventory_renewal_agreements_prepare','provider_inventory_renewal_agreement_bind'],true))domain_renewal_agreements_admin_action($action);
    if(str_starts_with($action,'provider_inventory_renewal_'))domain_renewals_admin_action($action);
    if(str_starts_with($action,'provider_inventory_cloud_confirmation_')){provider_cloud_confirmation_admin_action($action);return;}
    if(str_starts_with($action,'provider_inventory_schedule_')){provider_schedule_admin_action($action);return;}
    if(str_starts_with($action,'provider_inventory_mailbox_'))provider_mailbox_admin_action($action);

    if(str_starts_with($action,'provider_inventory_registrar_')){provider_registrar_admin_action($action);return;}
    if(str_starts_with($action,'provider_inventory_domain_search_')){provider_domain_search_admin_action($action);return;}
    $password=posted('current_password',200);
    if($action==='provider_inventory_cloudsite_create'){
        $number=static function(string $name):int {$value=posted($name,10);if(!preg_match('/^[1-9][0-9]{0,9}$/D',$value)||(int)$value>4294967295)throw new InvalidArgumentException('Reload the current cloud website form.');return (int)$value;};
        $extra=posted('extra_domains',5080);$extra=$extra===''?[]:preg_split('/\r\n|\n|\r/',$extra);
        $result=provider_cloud_sites_create(posted('request_id',32),posted('link_id',32),$number('link_revision'),$number('revision'),posted('refresh_id',32),posted('domain_name',253),$extra,posted('reviewed',1)==='1',$password);
        flash($result->message,$result->status==='accepted_pending'?'success':'error');redirect(provider_workspace_url());
    }

    if($action==='provider_inventory_cloud_assignment_prepare'){
        provider_cloud_assignment_prepare($password);flash('Cloud assignment history is ready. Refresh cloud inventory before approving assignments.');redirect(admin_url('provider-settings',($_GET['focus']??null)==='cloud-assignment'?['focus'=>'cloud-assignment']:[]));
    }
    if(str_starts_with($action,'provider_inventory_vps_')){
        provider_settings_manager();
        $target=admin_url('provider-settings',['section'=>'cloud']).'#vps-inventory';
        if($action==='provider_inventory_vps_prepare'){
            provider_vps_prepare($password);
            flash('VPS inventory storage is ready.');
            redirect($target);
        }
        $operation=match($action){
            'provider_inventory_vps_list'=>\CajunWebPro\Foundation\TwentyIInventory\InventoryRead::VPS_LIST,
            'provider_inventory_vps_managed'=>\CajunWebPro\Foundation\TwentyIInventory\InventoryRead::MANAGED_VPS_LIST,
            default=>throw new InvalidArgumentException('Unknown VPS inventory action.'),
        };
        $revision=posted('revision',10);
        if(!preg_match('/\A[1-9][0-9]{0,9}\z/',$revision)||(int)$revision>2147483647)throw new InvalidArgumentException('Reload the VPS inventory form.');
        $state=provider_inventory_refresh(posted('profile_id',32),(int)$revision,$password,null,null,$operation);
        flash(match($state){
            'complete'=>'Saved the returned VPS identifiers.',
            'partial'=>'Some entries were skipped. Review the partial VPS list.',
            default=>'VPS inventory could not be refreshed. Check the latest attempt.',
        },$state==='complete'?'success':'error');
        redirect($target);
    }
    if($action==='provider_inventory_prepare'){
        provider_inventory_migrate($password);flash('20i inventory storage is ready.');redirect(provider_workspace_url());
    }
    provider_settings_manager();$id=posted('profile_id',32);
    if($action==='provider_inventory_refresh'||$action==='provider_inventory_cloud_refresh'||$action==='provider_inventory_link'||$action==='provider_inventory_relink'){
        $revision=posted('revision',10);if(!ctype_digit($revision))throw new InvalidArgumentException('Reload the current 20i form.');
    }
    if($action==='provider_inventory_refresh'){
        $code=provider_inventory_refresh($id,(int)$revision,$password);
        flash(provider_inventory_message($code),$code==='complete'?'success':'error');redirect(provider_workspace_url());
    }
    if($action==='provider_inventory_cloud_refresh'){
        $code=provider_inventory_refresh($id,(int)$revision,$password,null,null,\CajunWebPro\Foundation\TwentyIInventory\InventoryRead::CLOUD_SERVERS_LIST);
        $message=match($code){'complete'=>'The observed cloud server list was saved.','partial'=>'A partial cloud observation was saved; some returned servers could not be validated.',default=>provider_inventory_message($code)};
        flash($message,$code==='complete'?'success':'error');redirect(admin_url('provider-settings',($_GET['focus']??null)==='cloud-assignment'?['focus'=>'cloud-assignment']:[]));
    }
    if($action==='provider_inventory_link'){
        $client=(int)posted('client_id',10);$package=(int)posted('package_id',20);
        provider_inventory_link($id,$package,$client,(int)$revision,$password);flash('Service linked to the client.');redirect(provider_workspace_url());
    }
    if($action==='provider_inventory_unlink'){
        provider_inventory_unlink(posted('link_id',32),$password);flash('Service link removed.');redirect(provider_workspace_url());
    }
    if($action==='provider_inventory_relink'){
        provider_inventory_relink(posted('link_id',32),(int)$revision,$password);flash('Service link re-approved under the current provider settings.');redirect(provider_workspace_url());
    }
    if($action==='provider_inventory_domain_link'){
        $revision=posted('revision',10);if(!ctype_digit($revision))throw new InvalidArgumentException('Reload the current 20i form.');
        provider_inventory_domain_link($id,(int)posted('package_id',20),posted('domain',253),(int)posted('client_id',10),(int)$revision,$password);flash('Domain linked to the client.');redirect(provider_workspace_url());
    }
    if($action==='provider_inventory_domain_unlink'){
        provider_inventory_domain_unlink(posted('link_id',32),$password);flash('Domain link removed.');redirect(provider_workspace_url());
    }
    if($action==='provider_inventory_domain_relink'){
        $revision=posted('revision',10);if(!ctype_digit($revision))throw new InvalidArgumentException('Reload the current 20i form.');
        provider_inventory_domain_relink(posted('link_id',32),(int)$revision,$password);flash('Domain link re-approved under the current provider settings.');redirect(provider_workspace_url());
    }
    if(in_array($action,['provider_inventory_cloud_link','provider_inventory_cloud_relink','provider_inventory_cloud_unlink'],true)){
        $number=static function(string $name,int $max=4294967295):int {$value=posted($name,18);if(!preg_match('/^[1-9][0-9]{0,17}$/D',$value)||(int)$value>$max)throw new InvalidArgumentException('Reload the current cloud assignment form.');return (int)$value;};
        if($action==='provider_inventory_cloud_link')provider_cloud_link($id,$number('server_id',999999999999999999),$number('client_id'),$number('revision'),posted('refresh_id',32),$password);
        elseif($action==='provider_inventory_cloud_relink')provider_cloud_relink(posted('link_id',32),$number('link_revision'),$number('revision'),posted('refresh_id',32),$password);
        else provider_cloud_unlink(posted('link_id',32),$number('link_revision'),$password);
        flash(match($action){'provider_inventory_cloud_link'=>'Cloud server linked to the client.','provider_inventory_cloud_relink'=>'Cloud assignment re-approved under the current settings.',default=>'Cloud assignment removed. The server and billing records are unchanged.'});redirect(admin_url('provider-settings',($_GET['focus']??null)==='cloud-assignment'?['focus'=>'cloud-assignment']:[]));
    }
    throw new InvalidArgumentException('Unknown provider inventory action.');
}

function provider_settings_admin_action(string $action):void {
    $password=posted('current_password',200);
    if($action==='provider_settings_setup'){
        provider_settings_migrate($password);flash('20i settings and check history are ready.');redirect(provider_workspace_url());
    }
    provider_settings_manager();$id=posted('profile_id',32);$revision=posted('revision',10);
    if(!ctype_digit($revision))throw new InvalidArgumentException('Reload the current 20i form.');
    if($action==='provider_settings_check'){
        $code=provider_checks_check($id,(int)$revision,$password);flash(provider_checks_message($code),$code==='connected'?'success':'error');redirect(provider_workspace_url());
    }
    if($action==='provider_settings_save'){
        // Preserve the exact raw key; posted() trims non-password values.
        $secret=$_POST['general_key']??'';
        if(!is_string($secret)||strlen($secret)>4096)throw new InvalidArgumentException('Enter a General API key up to 4,096 bytes.');
        provider_settings_save($id,(int)$revision,posted('label',120),posted('enabled',1)==='1',$secret,$password);
    }else{
        $operation=match($action){'provider_settings_enable'=>'enable','provider_settings_disable'=>'disable','provider_settings_clear'=>'clear',default=>throw new InvalidArgumentException('Unknown provider settings action.')};
        provider_settings_state($id,(int)$revision,$operation,$password);
    }
    flash('20i settings saved. Check the saved connection when you are ready.');redirect(provider_workspace_url());
}
function provider_settings_admin_render(string $error):void {
    header('Referrer-Policy: no-referrer');
    try{$actor=provider_settings_manager(false);}
    catch(RuntimeException $e){if($e instanceof PDOException)throw $e;http_response_code(403);admin_head('20i access unavailable','security',require_admin());echo '<p class="notice error" role="alert">'.esc($e->getMessage()).'</p>';admin_foot();exit;}
    admin_head('20i workspace','provider-settings',$actor);
    if($error!=='')echo '<p class="notice error" role="alert">'.esc($error).'</p>';
    if(!provider_settings_ready()){
        echo '<section class="workspace-card"><h2>Prepare your 20i connection</h2><p>Save a protected General API key and keep a history of explicit connection checks. Back up your database before adding this storage.</p><form method="post">';
        admin_action('provider_settings_setup');admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"');echo '<button class="btn gold">Prepare 20i settings</button></form></section>';admin_foot();exit;
    }
    require CWP_CODE_ROOT.'/admin/views/providers.php';admin_foot();exit;
}

/**
 * Owner-approved provider write requests. Granting binds one exact
 * operation and its approved parameters for a single run; running a
 * grant supplies only the idempotency key — the approved scope can
 * never be widened at send time. Every step needs the owner's current
 * password; ambiguous outcomes record uncertain for reconciliation.
 */
function provider_operations_admin_action(string $action):void {
    $password=posted('current_password',200);
    if($action==='provider_operations_setup'){
        provider_operations_migrate($password);flash('Provider operation approval records are ready.');redirect(admin_url('provider-operations'));
    }
    provider_settings_manager();$id=posted('profile_id',32);
    if($action==='provider_operations_label_grant'){
        $package=posted('package_id',18);$label=posted('package_label',160);
        if(!preg_match('/^[1-9][0-9]{0,17}$/D',$package))throw new InvalidArgumentException('Enter a valid hosting package ID.');
        if($label===''||preg_match('/[\x00-\x1f\x7f]/',$label))throw new InvalidArgumentException('Enter a label of 1–160 bytes without control characters.');
        $ttl=posted('ttl_seconds',10);if(!ctype_digit($ttl))throw new InvalidArgumentException('Choose an approval duration.');
        $params=['resellerId'=>'*','id'=>[(int)$package],'labels'=>[(int)$package=>$label]];
        provider_operation_grant($id,'packages.update',$params,$password,(int)$ttl);
        flash('The package label change is approved for one request.');redirect(admin_url('provider-operations'));
    }
    if($action==='provider_operations_grant'){
        $raw=posted('scope_params',4096);
        $params=json_decode($raw,true);
        if(!is_array($params))throw new InvalidArgumentException('Enter the approved request fields as a JSON object.');
        $ttl=posted('ttl_seconds',10);if(!ctype_digit($ttl))throw new InvalidArgumentException('Choose a grant duration.');
        provider_operation_grant($id,posted('operation',64),$params,$password,(int)$ttl);
        flash('The operation is approved for one request.');redirect(admin_url('provider-operations'));
    }
    if($action==='provider_operations_revoke'){
        provider_operation_revoke(posted('grant_id',32),$password);
        flash('The approval was revoked.');redirect(admin_url('provider-operations'));
    }
    if($action==='provider_operations_run'){
        $revision=posted('revision',10);if(!ctype_digit($revision))throw new InvalidArgumentException('Reload the current 20i page.');
        $result=provider_operations_execute($id,(int)$revision,posted('grant_id',32),posted('idempotency_key',200),$password);
        $status=$result->status;
        flash('Operation '.$result->operation.': '.$status.' — '.$result->message,$status===OperationResult::SUCCEEDED?'success':($status===OperationResult::UNCERTAIN?'warning':'error'));
        redirect(admin_url('provider-operations'));
    }
    if($action==='provider_operations_reconcile'){
        $revision=posted('revision',10);if(!ctype_digit($revision))throw new InvalidArgumentException('Reload the current 20i page.');
        $result=provider_operations_reconcile($id,(int)$revision,posted('idempotency_key',200),$password);
        flash('Reconciliation: '.$result['outcome'].' — '.$result['message'],$result['outcome']==='observed'?'success':($result['outcome']==='inconclusive'||$result['outcome']==='unavailable'?'warning':'error'));
        redirect(admin_url('provider-operations'));
    }
    throw new InvalidArgumentException('Unknown provider operation action.');
}
function provider_operations_admin_render(string $error):void {
    header('Referrer-Policy: no-referrer');
    try{$actor=provider_settings_manager(false);}
    catch(RuntimeException $e){if($e instanceof PDOException)throw $e;http_response_code(403);admin_head('20i access unavailable','security',require_admin());echo '<p class="notice error" role="alert">'.esc($e->getMessage()).'</p>';admin_foot();exit;}
    admin_head('20i operations','provider-operations',$actor);
    if($error!=='')echo '<p class="notice error" role="alert">'.esc($error).'</p>';
    if(!provider_settings_ready()){
        echo '<section class="workspace-card"><h2>Set up your 20i connection first</h2><p>Approved provider operations need a saved, enabled connection profile. <a href="'.esc(admin_url('provider-settings')).'">Open the 20i connection page</a>.</p></section>';admin_foot();exit;
    }
    if(!provider_operations_ready()){
        echo '<section class="workspace-card"><h2>Prepare operation approvals</h2><p>Operation approvals and their durable history need this storage. Back up your database before adding it. No provider request is made by preparing storage.</p><form method="post">';
        admin_action('provider_operations_setup');admin_input('current_password','Your current owner password','','password','required autocomplete="current-password"');echo '<button class="btn gold">Prepare operation records</button></form></section>';admin_foot();exit;
    }
    require CWP_CODE_ROOT.'/admin/views/operations.php';admin_foot();exit;
}

function provider_domain_search_admin_action(string $action): void {
    provider_settings_manager();
    if($action==='provider_inventory_domain_search_prepare') {
        provider_domain_search_migrate(posted('current_password',200));flash('Domain search history is ready.');redirect(provider_workspace_url());
    }
    $number=static function(string $key,bool $zero=false):int {
        $raw=$_POST[$key]??null;
        if(!is_string($raw)||preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/',$raw)!==1||(int)$raw>2147483647||(!$zero&&(int)$raw===0))throw new InvalidArgumentException('Reload the current domain search form.');
        return (int)$raw;
    };
    if($action==='provider_inventory_domain_search_client_prepare'){
        provider_domain_client_prepare(posted('current_password',200));flash('Client domain search history is ready.');redirect(provider_workspace_url());
    }
    if($action==='provider_inventory_domain_search_client_configure'){
        $enabled=$_POST['client_search_enabled']??'0';
        if(!is_string($enabled)||!in_array($enabled,['0','1'],true))throw new InvalidArgumentException('Reload the current client search form.');
        provider_domain_client_configure($number('client_search_revision',true),$enabled==='1',posted('current_password',200));
        flash('Client domain search settings saved.');redirect(provider_workspace_url());
    }
    $id=posted('profile_id',32);$profileRevision=$number('revision');$configRevision=$number('search_revision',true);
    if($action==='provider_inventory_domain_search_configure') {
        $enabled=$_POST['search_enabled']??'0';
        if(!is_string($enabled)||!in_array($enabled,['0','1'],true))throw new InvalidArgumentException('Reload the current domain search form.');
        provider_domain_search_configure($id,$profileRevision,$configRevision,$enabled==='1',$_POST['search_tlds']??'',posted('current_password',200));
        flash('Domain search settings saved. No lookup or purchase was made.');redirect(provider_workspace_url());
    }
    if($action==='provider_inventory_domain_search_run') {
        provider_domain_search_run($id,$profileRevision,$configRevision,$_POST['domain_query']??null);
        flash('The lookup outcome is recorded in Domain search history. Availability is an observation, not a reservation.');redirect(provider_workspace_url());
    }
    throw new InvalidArgumentException('Unknown domain search action.');
}

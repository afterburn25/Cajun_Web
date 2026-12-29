<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
require_once CWP_CODE_ROOT.'/admin/controllers/auth.php';
require_once CWP_CODE_ROOT.'/app/hosting/catalog_offer_views.php';
require_once CWP_CODE_ROOT.'/app/hosting/catalog_offer_setup.php';
require_once CWP_CODE_ROOT.'/database/migrations/hosting_storefront_migrate.php';
require_once CWP_CODE_ROOT.'/includes/layout/hosting_catalog.php';

function hosting_catalog_admin_action(string $action): void {
    header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') throw new InvalidArgumentException('Use the hosting offer form.');
    check_csrf();$owner=hosting_catalog_admin_owner();
    $intent=hosting_catalog_admin_intent($action,$_POST);
    if ($action==='hosting_catalog_category_preview') {
        $GLOBALS['hosting_catalog_category_preview']=hosting_storefront_binding_preview($intent['product_id'],$intent['category_slug'])+['classification_id'=>$intent['classification_id']];
        return;
    }
    if ($action==='hosting_catalog_preview') {
        $GLOBALS['hosting_catalog_admin_preview']=hosting_catalog_preview($intent['publication_id'],$intent['product_id'],$intent['plan_id'],$intent['checkout_policy']??null);
        return;
    }
    $password=service_plans_form_text($_POST,'current_password',200);
    // Current forms use the owner session. Fail closed if a legacy form supplies a stale credential.
    if ($password!=='' && (!consume_rate(ip_key('hosting-catalog-owner'),10,900)
        || !admin_login_credentials_match($password,$owner['password_hash']))) {
        throw new InvalidArgumentException('Reload the hosting offer form and review your changes.');
    }
    if ($action==='hosting_catalog_finish_plan') {
        $created=hosting_catalog_setup_create($intent['plan_id'],$intent['activation_event_id'],$intent['mapping_id'],$intent['product_id'],$intent['review_sha256'],$intent['details'],$intent['configuration'],$intent['days'],$password);
        flash('Matching plan and hosting setup saved. Preview the offer before publishing.');
        redirect(admin_url('hosting-offers',['product_id'=>$created['product_id'],'plan_id'=>$created['plan_id']]));
    }
    if ($action==='hosting_catalog_category_bind') {
        hosting_storefront_bind($intent['classification_id'],$intent['product_id'],$intent['category_slug'],$intent['review_sha256'],$password);
        flash('Storefront category assignment saved. Publish a new offer to use the current assignment.');redirect(admin_url('hosting-offers',['product_id'=>$intent['product_id']]));
    }
    if ($action==='hosting_catalog_setup') {
        hosting_catalog_prepare($password);hosting_storefront_prepare($password);
        flash('Hosting offers and storefront categories are ready.');redirect(admin_url('hosting-offers'));
    }
    if ($action==='hosting_catalog_checkout_setup') {
        require_once CWP_CODE_ROOT.'/app/hosting/catalog_checkout.php';
        service_plans_checkout_migrate($password);recurring_billing_checkout_migrate($password);hosting_checkout_prepare($password);
        flash('Invoice checkout is ready. Choose it explicitly when publishing a new hosting offer.');redirect(admin_url('hosting-offers'));
    }
    if($action==='hosting_catalog_payment_setup'){
        require_once CWP_CODE_ROOT.'/app/hosting/payments.php';
        require_once CWP_CODE_ROOT.'/database/migrations/gateway_receipts_migrate.php';
        require_once CWP_CODE_ROOT.'/database/migrations/hosting_payments_migrate.php';
        gateway_receipts_prepare($password);hosting_payments_prepare($password);
        hosting_payment_configure($intent['gateway_mode'],$intent['production_review'],$password);
        flash($intent['gateway_mode']==='disabled'?'Hosting card checkout is disabled; invoices and history remain available.':'Hosting card checkout is configured for '.$intent['gateway_mode'].'.');
        redirect(admin_url('hosting-offers'));
    }
    if ($action==='hosting_catalog_publish') {
        hosting_catalog_publish($intent['publication_id'],$intent['product_id'],$intent['plan_id'],$intent['review_sha256'],$password,$intent['checkout_policy']??null);
        flash(isset($intent['checkout_policy'])?'Hosting offer published. Primary clients can review the terms and create their first invoice.':'Hosting offer published. Clients can request these terms.');redirect(admin_url('hosting-offers',['product_id'=>$intent['product_id']]));
    }
    if ($action==='hosting_catalog_withdraw') {
        hosting_catalog_withdraw($intent['withdrawal_id'],$intent['publication_id'],$intent['publication_sha256'],$intent['reason'],$password);
        flash('Hosting offer withdrawn. Existing requests and agreements remain in history.');redirect(admin_url('hosting-offers'));
    }
    if ($action==='hosting_catalog_convert') {
        $agreement=hosting_catalog_convert($intent['decision_id'],$intent['request_id'],$intent['request_sha256'],$intent['job_id'],$password);
        flash('Agreement offered. The client must review and agree before activation.');redirect(admin_url('service-agreement',['record'=>$agreement->data()['id']]));
    }
    hosting_catalog_close_request($intent['decision_id'],$intent['request_id'],$intent['request_sha256'],$intent['reason'],null,$password);
    flash('Hosting request declined.');redirect(admin_url('hosting-offers',['tab'=>'requests','request_id'=>$intent['request_id']]));
}
/** On a failed POST every existing identity/hash stays as submitted, including invalid/empty values. */
function hosting_catalog_admin_retry(string $action,array $fresh): array {
    if (($_POST['action']??null)!==$action) return $fresh;
    $values=hosting_catalog_admin_values($_POST);
    foreach ($fresh as $key=>$value) $fresh[$key]=$values[$key]??'';
    if (array_key_exists('checkout_mode',$fresh)&&!array_key_exists('checkout_mode',$_POST)) $fresh['checkout_mode']='request-only';
    return $fresh;
}
function hosting_catalog_admin_fields(string $action,array $fields): void {
    if (!in_array($action,hosting_catalog_admin_actions(),true)) throw new LogicException('Unknown hosting form.');
    admin_action($action);$allowed=hosting_catalog_admin_values([]);
    foreach ($fields as $key=>$value) {
        if (!array_key_exists($key,$allowed)||$key==='action'||!is_scalar($value)) throw new LogicException('Invalid hosting form field.');
        echo '<input type="hidden" name="'.esc($key).'" value="'.esc((string)$value).'">';
    }
}
function hosting_catalog_admin_confirmation(string $label): void {
    admin_input('current_password','Your current password','','password','required autocomplete="current-password"');
    admin_check('confirm',$label,false);
}
/** A damaged/unavailable read must not silently replace a failed write's submitted selection. */
function hosting_catalog_admin_preserved_submission(): void {
    $values=hosting_catalog_admin_values($_POST);$action=$values['action'];
    if (!in_array($action,hosting_catalog_admin_actions(),true)||in_array($action,['hosting_catalog_setup','hosting_catalog_checkout_setup','hosting_catalog_payment_setup'],true)) return;
    if ($action==='hosting_catalog_finish_plan') {
        // Last-resort redisplay is strictly local: even a failed database read cannot erase the form.
        hosting_catalog_setup_form(['product'=>null,'preview'=>null,'values'=>hosting_catalog_setup_values($_POST),'retry'=>true,'available'=>false,
            'notice'=>'Your entries are kept below. Saved product details are unavailable. Return to hosting offers when they are ready for review.']);
        return;
    }
    unset($values['action']);
    echo '<section class="workspace-card"><h2>Submitted selection retained</h2><p>The original selection is retained, but cannot be submitted again until its saved details are available for review.</p><form method="post">';
    hosting_catalog_admin_fields($action,$values);
    echo '<button class="btn outline" disabled>Review required</button></form></section>';
}
function hosting_catalog_admin_pagination(int $page,bool $more,array $context,string $field='p'): void {
    echo '<div class="button-row">';
    if ($page>1) echo '<a class="btn outline" href="'.esc(admin_url('hosting-offers',array_replace($context,[$field=>$page-1]))).'">Previous page</a>';
    if ($more&&$page<100000) echo '<a class="btn outline" href="'.esc(admin_url('hosting-offers',array_replace($context,[$field=>$page+1]))).'">Next page</a>';
    echo '</div>';
}
function hosting_catalog_admin_render(string $error): never {
    header('Cache-Control: no-store, private');header('Referrer-Policy: no-referrer');
    try {$actor=hosting_catalog_admin_owner();}
    catch (RuntimeException|InvalidArgumentException $e) {
        if ($e instanceof PDOException) throw $e;
        http_response_code(403);admin_head('Hosting offers','hosting-offers',admin_user());
        echo '<div class="notice error">Sign in as the current owner outside client support to manage hosting offers.</div>';admin_foot();exit;
    }
    admin_head('Hosting offers','hosting-offers',$actor);
    if ($error!=='') echo '<div class="notice error" role="alert">'.esc($error).'</div>';
    try {
        $data=hosting_catalog_admin_data($_GET,$_POST);$values=hosting_catalog_admin_values($_POST);
        $setup=hosting_catalog_setup_screen($data['product'],$_POST);
        $categoryPreview=$GLOBALS['hosting_catalog_category_preview']??null;$categoryPreviewError='';
        if ($values['action']==='hosting_catalog_category_bind') {
            try {
                $intent=hosting_catalog_admin_intent('hosting_catalog_category_preview',$_POST);
                $review=service_plans_form_hash($_POST,'category_review_sha256');$current=hosting_storefront_binding_preview($intent['product_id'],$intent['category_slug']);
                if (!hash_equals($review,$current['review_sha256'])) throw new RuntimeException('The product or storefront category changed. Start a new category review.');
                $categoryPreview=$current+['classification_id'=>$intent['classification_id']];
            } catch (RuntimeException|InvalidArgumentException|LogicException $e) {
                if ($e instanceof PDOException) throw $e;
                $categoryPreview=null;$categoryPreviewError=$e->getMessage();
            }
        }
        $preview=$GLOBALS['hosting_catalog_admin_preview']??null;$previewError='';
        if ($values['action']==='hosting_catalog_publish') {
            // Redisplay a password/transport failure only if the card still matches the submitted review.
            // Never replace a stale review hash with a newly computed value.
            try {
                $intent=hosting_catalog_admin_intent('hosting_catalog_preview',$_POST);
                $intent['review_sha256']=service_plans_form_hash($_POST,'review_sha256');
                $current=hosting_catalog_preview($intent['publication_id'],$intent['product_id'],$intent['plan_id'],$intent['checkout_policy']??null);
                if (!hash_equals($intent['review_sha256'],$current['review_sha256'])) throw new RuntimeException('The saved offer changed. Start a new preview before publishing.');
                $preview=$current;
            } catch (RuntimeException|InvalidArgumentException|LogicException $e) {
                if ($e instanceof PDOException) throw $e;
                $preview=null;$previewError=$e->getMessage();
            }
        }
        require CWP_CODE_ROOT.'/admin/views/hosting_catalog.php';
    } catch (RuntimeException|InvalidArgumentException|LogicException $e) {
        if ($e instanceof PDOException) throw $e;
        echo '<div class="notice error" role="alert">'.esc($e->getMessage()).'</div>';
        hosting_catalog_admin_preserved_submission();
        echo '<p><a href="'.esc(admin_url('hosting-offers')).'">Return to hosting offers</a></p>';
    }
    admin_foot();exit;
}

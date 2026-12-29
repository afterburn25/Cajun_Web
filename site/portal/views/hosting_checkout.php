<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
if ($result!==null) {
    $stage=match($payment['payment_stage']??'awaiting_payment'){'paid_setup_pending'=>'Paid / setup pending','active'=>'Active','service_review'=>'Paid / service records need review','payment_review'=>'Payment review required',default=>'Awaiting payment'};
    echo '<section class="workspace-card"><h2>Your hosting invoice</h2><p>Invoice '.esc($result['invoice_reference']).' is saved for $'.esc(gmoney($result['amount_cents'])).' '.esc($result['currency']).'.</p><p><strong data-hosting-payment-stage>'.esc($stage).'</strong></p>';
    if(($payment['payment_stage']??'')==='paid_setup_pending')echo '<p>Your production payment is verified. Hosting setup still requires a separate owner review and provider fulfillment.</p>';
    elseif(($payment['payment_stage']??'')==='service_review')echo '<p class="notice warning">Your payment is recorded. Contact support to verify your existing service. Do not pay again.</p>';
    elseif(($payment['payment_stage']??'')==='active')echo '<p>Your verified hosting service is active.</p>';
    elseif(($payment['payment_stage']??'')==='payment_review'||in_array($payment['charge_state']??null,['processing','uncertain','review'],true))echo '<p class="notice warning">This payment needs owner reconciliation. Do not submit another charge.</p>';
    elseif(($payment['charge_state']??null)==='declined')echo '<p class="notice info">The previous card attempt was declined and is closed. You may submit a fresh token.</p>';
    elseif(($payment['charge_state']??null)==='sandbox_test')echo '<p class="notice info">The previous sandbox test is closed. It did not pay this invoice.</p>';
    if(($payment['payment_stage']??'awaiting_payment')==='awaiting_payment'&&($payment['retryable']??false)&&$gateway!==null){
        echo '<form method="post" data-authorize-net data-login="'.esc($gateway['login']).'" data-client-key="'.esc($gateway['client_key']).'">'.csrf_field();
        hosting_checkout_portal_hidden(['action'=>'hosting_catalog_checkout_pay','request_id'=>$result['request_id'],'attempt_key'=>bin2hex(random_bytes(32))]);
        echo '<input type="hidden" name="descriptor"><input type="hidden" name="payment_token">';
        echo '<label>Card number<input data-card-number autocomplete="cc-number" inputmode="numeric" minlength="13" maxlength="23" required></label>';
        echo '<label>Expiration month (MM)<input data-card-month autocomplete="cc-exp-month" inputmode="numeric" pattern="[0-9]{2}" maxlength="2" required></label>';
        echo '<label>Expiration year (YY)<input data-card-year autocomplete="cc-exp-year" inputmode="numeric" pattern="[0-9]{2}" maxlength="2" required></label>';
        echo '<label>Security code<input data-card-code autocomplete="cc-csc" inputmode="numeric" minlength="3" maxlength="4" required></label>';
        echo '<p class="hint">Card details are tokenized directly by Authorize.Net and are never submitted to CajunWebPro.</p>';
        if($gateway['mode']==='sandbox')echo '<p class="notice info">Sandbox test only. This cannot settle the invoice or authorize hosting setup.</p>';
        echo '<p role="alert" data-payment-error></p><button class="btn gold" type="submit">Pay hosting invoice securely</button></form>';
    }elseif(($payment['payment_stage']??'awaiting_payment')==='awaiting_payment'&&!in_array($payment['charge_state']??null,['processing','uncertain','review'],true)){
        echo '<p class="hint">Online card checkout is currently unavailable. Your invoice and its instructions remain available.</p>';
    }
    echo '<div class="button-row">';
    foreach (['View invoice'=>['invoice'=>$result['invoice_id']],'View project'=>['job'=>$result['project_id']],'Service agreement'=>['agreement'=>$result['agreement_id']],'Billing schedule'=>['recurring'=>1,'job'=>$result['project_id'],'schedule'=>$result['schedule_id']]] as $label=>$target) echo '<a class="btn outline" href="'.esc(studio_url($target)).'">'.esc($label).'</a>';
    echo '<a class="btn outline" href="'.esc(studio_url(['hosting_purchases'=>1])).'">My hosting purchases</a></div></section>';return;
}
if ($review!==null) {
    $b=$review['billing'];$p=$b['first_period'];
    $last=(new DateTimeImmutable($p['end'],new DateTimeZone('UTC')))->modify('-1 day')->format('Y-m-d');
    echo '<section class="workspace-card"><h2>Confirm your plan and first invoice</h2>';hosting_catalog_card($review['offer'],'h3');
    echo '<dl><dt>Project</dt><dd>'.($review['project']['mode']==='existing'?'Existing project #'.esc((string)$review['project']['id']):'A new dedicated hosting project').'</dd><dt>First billing period</dt><dd>'.esc($p['start']).' through '.esc($last).'</dd><dt>First invoice due</dt><dd>'.esc($p['due']).'</dd><dt>Next billing period starts</dt><dd>'.esc($p['next_start']).'</dd><dt>Billing timezone</dt><dd>'.esc($b['timezone']).'</dd></dl>';
    echo '<p>Confirming saves your service agreement, starts the displayed billing period and creates an unpaid invoice for the full first period. Pay through the invoice. Hosting setup follows verified payment and owner approval.</p>';
    $expires=(new DateTimeImmutable('@'.$review['expires_at']))->setTimezone(new DateTimeZone($b['timezone']))->format('Y-m-d H:i:s T');
    echo '<p class="hint">Review valid until '.esc($expires).'. If the terms or billing date change, review them again.</p><form method="post" action="'.esc(studio_url(['hosting'=>'checkout'])).'">'.csrf_field();
    hosting_checkout_portal_hidden(['action'=>'hosting_catalog_checkout_confirm','request_id'=>$review['request_id'],'review_sha256'=>$review['review_sha256']]);
    echo '<label class="check"><input type="checkbox" name="confirm" value="1" required>I agree to this plan, its recurring billing dates and the full first-period invoice of $'.esc(gmoney($b['amount_cents'])).' '.esc($b['currency']).'.</label><button class="btn gold">Agree and create first invoice</button></form></section>';return;
}
if ($unavailable) {
    if ($attempt!==null) {
        echo '<section class="workspace-card"><h2>Submitted selection retained</h2><p>Review is required before this submission can continue. Your original selection has not been replaced.</p><form method="post">';
        hosting_checkout_portal_hidden($attempt);echo '<button class="btn outline" disabled>Review required</button></form></section>';
    }
    echo '<p><a class="btn outline" href="'.esc(studio_url(['hosting'=>'offers'])).'">Return to available plans</a></p>';return;
}
$offer=$data['offer'];$resume=array_intersect_key($data['destination'],['category'=>true,'config'=>true]);$context=['hosting'=>'checkout']+$resume+['offer'=>$values['publication_id'],'offer_sha256'=>$values['publication_sha256'],'project_search'=>$data['search']];
echo '<section class="workspace-card">';hosting_catalog_card($offer,'h2');echo '<h3>Choose the project</h3><p>Use an existing website project or create a dedicated project for this hosting service.</p><form method="get">';
foreach(['hosting'=>'checkout']+$resume+['offer'=>$values['publication_id'],'offer_sha256'=>$values['publication_sha256']] as $key=>$value)echo '<input type="hidden" name="'.esc($key).'" value="'.esc($value).'">';
echo '<label>Find an existing project<input type="search" name="project_search" maxlength="160" value="'.esc($data['search']).'"></label><button class="btn outline">Find projects</button></form><div class="button-row">';
if($data['page']>1)echo '<a class="btn outline" href="'.esc(studio_url($context+['p'=>$data['page']-1])).'">Previous projects</a>';
if($data['has_more'])echo '<a class="btn outline" href="'.esc(studio_url($context+['p'=>$data['page']+1])).'">More projects</a>';
echo '</div><form method="post" action="'.esc(studio_url($context+['p'=>$data['page']])).'">'.csrf_field();
hosting_checkout_portal_hidden(['action'=>'hosting_catalog_checkout_preview','request_id'=>$values['request_id'],'publication_id'=>$values['publication_id'],'publication_sha256'=>$values['publication_sha256']]);
echo '<label>Project choice<select name="project_mode" required>';
foreach(['new-hosting'=>'Create a dedicated hosting project','existing'=>'Use an existing project'] as $key=>$label)echo '<option value="'.esc($key).'"'.($values['project_mode']===$key?' selected':'').'>'.esc($label).'</option>';
if(!in_array($values['project_mode'],['new-hosting','existing'],true))echo '<option value="'.esc($values['project_mode']).'" selected disabled>Review your project choice</option>';
echo '</select></label><label>Existing project<select name="project_id"><option value="">Choose an existing project</option>';$found=false;
foreach($data['projects'] as $project){$selected=$values['project_id']===(string)$project['id'];$found=$found||$selected;echo '<option value="'.(int)$project['id'].'"'.($selected?' selected':'').'>'.esc($project['title']).' · #'.(int)$project['id'].'</option>';}
if($values['project_id']!==''&&!$found)echo '<option value="'.esc($values['project_id']).'" selected disabled>Previously selected project · review required</option>';
echo '</select></label><p class="hint">This step saves a review only. Your invoice is created after you agree to the displayed terms.</p><button class="btn gold">Review plan and billing dates</button></form></section>';

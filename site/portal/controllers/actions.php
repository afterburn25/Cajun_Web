<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{if($supportRequested)support_check_csrf($supportId);else check_csrf();if(!studio_ready())throw new RuntimeException('The client workspace has not been enabled. Please contact the studio.');$action=posted('action',40);
 if(support_current()){
  if(str_starts_with($action,'client_tickets_'))support_tickets_portal_action($action,$client);
  if(!in_array($action,['message','upload'],true)){support_record('action.blocked','portal','','denied');throw new RuntimeException('This action is blocked during support. Client decisions, payments and security changes require the proper independent workflow.');}
  if(!consume_rate('support-action-'.support_current()['actor']['id'],30,3600))throw new RuntimeException('Please wait before making more support changes.');
   if($action==='message')support_message($supportId,$jobId,posted('body',5000));else support_upload($supportId,$jobId);
  flash('Saved as Studio support.');redirect(studio_url(['job'=>$jobId]));
 }
 elseif($action==='public_register'){
  if($client||$identityRoute!=='register')throw new RuntimeException('Open the create-account page before submitting.');
  $destination=client_identity_destination($_GET);client_identity_register(posted('name',120),posted('email',190),$destination);
  flash('If that address can be registered, a verification link has been sent. Open it to choose your password.');
  redirect(studio_url(['resend'=>1]+$destination));
 }
 elseif($action==='public_verify'){
  if($client||$identityRoute!=='verify')throw new RuntimeException('Open the verification link before submitting.');
  $password=posted('password',72);if(!hash_equals($password,posted('confirm_password',72)))throw new InvalidArgumentException('Passwords do not match.');
  $destination=client_identity_verify($identityToken,$password);flash('Your email is verified and your client account is ready.');redirect(studio_url($destination));
 }
 elseif($action==='public_resend'){
  if($client||$identityRoute!=='resend')throw new RuntimeException('Open the resend page before submitting.');
  $destination=client_identity_destination($_GET);client_identity_resend(posted('email',190),$destination);
  flash('If that address belongs to a pending account, a new verification link has been sent.');redirect(studio_url(['resend'=>1]+$destination));
 }
 elseif($action==='public_recovery_request'){
  if($client||$identityRoute!=='forgot')throw new RuntimeException('Open the password-recovery page before submitting.');
  $destination=client_identity_destination($_GET);client_identity_recovery_request(posted('email',190),$destination);
  flash('If that address is eligible for recovery, a password reset link has been sent.');redirect(studio_url(['forgot'=>1]+$destination));
 }
 elseif($action==='public_recovery_reset'){
  if($client||$identityRoute!=='reset')throw new RuntimeException('Open the password reset link before submitting.');
  $password=posted('password',72);if(!hash_equals($password,posted('confirm_password',72)))throw new InvalidArgumentException('Passwords do not match.');
  $destination=client_identity_recovery_reset($identityToken,$password);flash('Your password was reset. Sign in with the new password to continue.');redirect(studio_url($destination));
 }
 elseif($action==='finance_offer_sign'){
  if(!$client)throw new RuntimeException('Sign in to review financing.');
  require_once CWP_CODE_ROOT.'/app/licenses/financing_offers.php';
  $result=license_finance_offer_sign(posted('finance_id',32),(int)$client['id'],posted('signer_name',190),
      isset($_POST['agree_terms'])&&$_POST['agree_terms']==='1',isset($_POST['agree_electronic'])&&$_POST['agree_electronic']==='1');
  flash('Financing agreement signed. Your exact agreement and signature evidence are retained.');
  if(($result['payment_pending']??false)===true){
      flash('Your signature is complete. The studio still needs to prepare secure payment-link infrastructure before the initial payment can be collected.','warning');
  }
  if(is_array($result['payment']??null)&&is_string($result['payment']['url']??null))redirect($result['payment']['url']);
  redirect(studio_url(['finance'=>posted('finance_id',32)]));
 }
 elseif($action==='finance_offer_decline'){
  if(!$client)throw new RuntimeException('Sign in to review financing.');
  require_once CWP_CODE_ROOT.'/app/licenses/financing_offers.php';
  $id=posted('finance_id',32);license_finance_offer_decline($id,(int)$client['id'],posted('reason',500));
  flash('Financing agreement declined. The studio can prepare revised terms if needed.');redirect(studio_url(['finance'=>$id]));
 }
 elseif($action==='finance_offer_payment'){
  if(!$client)throw new RuntimeException('Sign in to continue to financing payment.');
  require_once CWP_CODE_ROOT.'/app/licenses/financing_offers.php';
  $id=posted('finance_id',32);$payment=license_finance_offer_client_payment_prepare($id,(int)$client['id']);
  if($payment===null){flash('No initial payment is due on this agreement.');redirect(studio_url(['finance'=>$id]));}
  redirect($payment['url']);
 }
 elseif($action==='finance_subscription_enroll'){
  if(!$client)throw new RuntimeException('Sign in to set up financing installments.');
  require_once CWP_CODE_ROOT.'/app/billing/finance_subscription.php';
  $id=posted('finance_id',32);
  $status=license_finance_subscription_enroll_opaque($id,(int)$client['id'],posted('descriptor',128),posted('payment_token',8192));
  flash(match($status){
      'pending_first_payment'=>'Automatic financing installments are enrolled. Your signed schedule remains the source of each payment obligation.',
      'sandbox_test'=>'Sandbox financing subscription created for testing only. No real payment obligation was settled.',
      default=>'Automatic financing enrollment needs billing review. Do not submit another card until the studio confirms its status.'
  },in_array($status,['pending_first_payment','sandbox_test'],true)?'success':'warning');
  redirect(studio_url(['finance'=>$id]));
 }
 elseif($action==='finance_subscription_reenroll'){
  if(!$client)throw new RuntimeException('Sign in to restore financing installments.');
  require_once CWP_CODE_ROOT.'/app/billing/finance_subscription.php';
  $id=posted('finance_id',32);
  $status=license_finance_subscription_reenroll_opaque($id,(int)$client['id'],posted('descriptor',128),posted('payment_token',8192));
  flash(match($status){
      'pending_first_payment'=>'Automatic financing installments were restored for the remaining signed periods. The prior suspended subscription remains in history.',
      'sandbox_test'=>'Sandbox replacement subscription created for testing only. The prior suspended subscription remains in history and no real payment was settled.',
      'billing_suspended'=>'Automatic financing billing remains suspended. Review your recorded payments with the studio before restoring automatic installments.',
      default=>'Automatic financing replacement needs billing review. Do not submit another card until the studio confirms its status.'
  },in_array($status,['pending_first_payment','sandbox_test'],true)?'success':'warning');
  redirect(studio_url(['finance'=>$id]));
 }
 elseif($action==='software_switch_decision'){
  if(!$client||$supportRequested||array_key_exists('contact_id',$_SESSION)||array_key_exists('contact_auth',$_SESSION)
      ||(int)$client['id']!==(int)($_SESSION['client_id']??0))throw new RuntimeException('Use the primary client account to review a plan change.');
  if(posted('confirm',1)!=='1'||posted('revision',1)!=='1')throw new InvalidArgumentException('Confirm the exact quote before deciding.');
  require_once CWP_CODE_ROOT.'/app/licenses/software_plan_switch_client.php';
  $decision=posted('choice',7);
  software_plan_switch_client_decide(posted('switch_id',96),1,posted('quote_hash',64),$decision,true);
  flash(($decision==='accept'?'Quote accepted.':'Quote declined.').' No payment was taken. Your billing and licenses are unchanged.');
  redirect(studio_url(['software'=>1]));
 }
 elseif($action==='software_subscription_cancel'){
  if(!$client)throw new RuntimeException('Sign in to cancel recurring billing.');
  require_once CWP_CODE_ROOT.'/app/billing/software_subscription_cancel.php';
  $state=software_subscription_cancel($client,gint($_POST,'invoice_id',1,2147483647));
  flash($state==='cancelled'?'The gateway confirmed cancellation. Automatic renewal is off. Check My licenses for access dates and any payment holds.':'Cancellation is unconfirmed. Renewals may continue. Contact billing before trying again.');
  redirect(studio_url(['software'=>1]));
 }
 elseif($action==='software_subscription_enroll'){
  if(!$client)throw new RuntimeException('Sign in to enroll in software billing.');
  require_once CWP_CODE_ROOT.'/app/billing/software_subscription_enroll.php';
  $status=software_subscription_enroll($client,gint($_POST,'invoice_id',1,2147483647),
      posted('descriptor',128),posted('payment_token',8192));
  if($status==='pending_first_payment')flash('Subscription enrolled. Your software will unlock after the first scheduled charge is verified.');
  elseif($status==='sandbox_test')flash('Sandbox subscription enrollment recorded. This is not a real payment.');
  else flash('Subscription enrollment needs gateway review. Do not submit a second payment until reconciled.');
  redirect(studio_url(['software'=>1]));
 }
 elseif($action==='software_charge'){
  if(!$client)throw new RuntimeException('Sign in to pay your software invoice.');
  require_once CWP_CODE_ROOT.'/app/billing/software_charge.php';
  $status=software_charge_run($client,gint($_POST,'invoice_id',1,2147483647),posted('request_key',64),
      posted('descriptor',128),posted('payment_token',8192));
  if($status==='paid')flash('Payment verified. Your available software and license are in My Software.');
  elseif($status==='sandbox')flash('Sandbox transaction approved for testing only. The real invoice remains unpaid.');
  elseif($status==='declined')flash('The gateway declined the payment. No license was issued. You may retry this invoice with fresh card details.');
  else flash('The payment needs gateway reconciliation. Do not try paying again until billing confirms its outcome.');
  redirect(studio_url(['software'=>1]));
 }
 elseif($action==='software_order_buy'){
  if(!$client)throw new RuntimeException('Sign in to order software.');
  require_once CWP_CODE_ROOT.'/app/billing/software_orders.php';
  $invoiceId=software_order_place($client,gint($_POST,'product_id',1,2147483647),gint($_POST,'revision',1,2147483647),gint($_POST,'quantity',1,25),posted('domain',253),posted('request_key',64),isset($_POST['subscribe'])&&$_POST['subscribe']==='1',gint($_POST,'policy_revision',0,2147483647));
  flash('Your software invoice was created. Your download and license will be available after payment confirmation.');
  redirect(studio_url(['software'=>1]));
 }
 elseif(str_starts_with($action,'hosting_catalog_')){if(!$client)throw new RuntimeException('Sign in to continue.');hosting_catalog_portal_action($action,$client);}
 elseif(str_starts_with($action,'registration_drafts_')){if(!$client)throw new RuntimeException('Sign in to continue.');registration_drafts_client_action($action,$client);}
 elseif(str_starts_with($action,'forwarding_')){if(!$client)throw new RuntimeException('Sign in to continue.');provider_forwarding_client_action($action,$client);}
 elseif(str_starts_with($action,'cloud_website_request_')){if(!$client)throw new RuntimeException('Sign in to continue.');provider_cloud_site_requests_client_action($action,$client);}
 elseif(str_starts_with($action,'domain_renewal_')){if(!$client)throw new RuntimeException('Sign in to continue.');domain_renewals_client_action($action,$client);}
 elseif($action==='client_mailbox_create'){if(!$client)throw new RuntimeException('Sign in to continue.');provider_mailbox_client_action($client);}
 elseif($action==='client_domain_search'){if(!$client)throw new RuntimeException('Sign in to continue.');provider_domain_client_action($client);}
 elseif(str_starts_with($action,'recurring_')){if(!$client)throw new RuntimeException('Sign in to continue.');recurring_ui_action($action,(int)$client['id']);}
 elseif(str_starts_with($action,'service_agreements_')){if(!$client)throw new RuntimeException('Sign in to continue.');service_plans_portal_action($action,$client);}
 elseif(str_starts_with($action,'client_tickets_')){if(!$client)throw new RuntimeException('Sign in to continue.');support_tickets_portal_action($action,$client);}
 elseif(str_starts_with($action,'notification_client_'))notification_center_portal_action($action,$client);
 elseif($action==='activity_mark'){if(!contact_can('projects'))throw new RuntimeException('Your contact permissions do not include project access.');activity_post('client');}
 elseif($action==='account_password'){
  $account=studio_account_identity();
  $allowedIp=consume_rate(ip_key('client-account-password'),10,900);
  $allowedAccount=consume_rate(hash_hmac('sha256','client-account-password|'.$account['id'],config()['key']),5,900);
  if(!$allowedIp||!$allowedAccount)throw new RuntimeException('Too many password-change attempts. Wait 15 minutes before trying again.');
  studio_account_password_change(posted('current_password',1000),posted('password',72),posted('confirm_password',72));
  flash('Password updated. Other client sessions and unused recovery invitations were revoked.');redirect(studio_url(['account'=>1]));
 }
 elseif($action==='activate'){$password=posted('password',72);if($password!==posted('confirm_password',72))throw new InvalidArgumentException('Passwords do not match.');if(!consume_rate(ip_key('client-activate'),10,900))throw new RuntimeException('Please wait before trying again.');studio_activate(is_string($_POST['invite']??null)?$_POST['invite']:'',$password);flash('Your password is saved. Sign in below.');redirect(studio_url(client_identity_destination($_GET)));}
 elseif($action==='contact_activate'){$password=posted('password',72);if($password!==posted('confirm_password',72))throw new InvalidArgumentException('Passwords do not match.');if(!consume_rate(ip_key('client-activate'),10,900))throw new RuntimeException('Please wait before trying again.');contact_activate(is_string($_POST['cinvite']??null)?$_POST['cinvite']:'',$password);flash('Your password is saved. Sign in below.');redirect(studio_url(client_identity_destination($_GET)));}
 elseif($action==='login'){
  studio_login(strtolower(posted('email',190)),posted('password',1000));
  if(($_GET['account']??null)==='1')redirect(studio_url(['account'=>1]));
  if(array_key_exists('finance',$_GET)&&is_string($_GET['finance']))redirect(studio_url(['finance'=>$_GET['finance']]));
  if(array_key_exists('software',$_GET))redirect(studio_url(['software'=>1]));
  require_once CWP_CODE_ROOT.'/app/hosting/catalog_login.php';redirect(studio_url(hosting_catalog_login_destination($_GET)));
 }
 elseif($action==='logout'){unset($_SESSION['client_id'],$_SESSION['client_auth'],$_SESSION['client_last'],$_SESSION['client_login'],$_SESSION['contact_id'],$_SESSION['contact_auth']);session_regenerate_id(true);redirect(studio_url());}
 else{if(!$client)throw new RuntimeException('Sign in to continue.');
 if($action==='license_domain_add'){if(!contact_can('billing'))throw new RuntimeException('Your contact permissions do not include billing.');$licenseId=gint($_POST,'license_id',1,2147483647);$domain=posted('domain',255);require_once CWP_CODE_ROOT.'/app/licenses/service.php';
  if(!license_ready())throw new RuntimeException('Licensing storage is not prepared yet.');
  if(!consume_rate(ip_key('client-license'),20,3600))throw new RuntimeException('Please wait before making more license changes.');
  if(!one('SELECT id FROM '.table('website_licenses').' WHERE id=? AND customer_id=? AND is_master=0',[$licenseId,$client['id']]))throw new InvalidArgumentException('License not found.');
  require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
  if(!contact_can('billing'))throw new RuntimeException('Your contact permissions do not include billing.');
  $software=software_grant_register_domain($licenseId,$domain,(int)$client['id']);
  flash($software?'Installation domain registered.':'Domain registered.');redirect($software?studio_url(['software'=>1]):studio_url());}
 elseif($action==='license_domain_deactivate'){if(!contact_can('billing'))throw new RuntimeException('Your contact permissions do not include billing.');$licenseId=gint($_POST,'license_id',1,2147483647);$domain=posted('domain',255);require_once CWP_CODE_ROOT.'/app/licenses/service.php';
  if(!license_ready())throw new RuntimeException('Licensing storage is not prepared yet.');
  if(!consume_rate(ip_key('client-license'),20,3600))throw new RuntimeException('Please wait before making more license changes.');
  if(!one('SELECT id FROM '.table('website_licenses').' WHERE id=? AND customer_id=? AND is_master=0',[$licenseId,$client['id']]))throw new InvalidArgumentException('License not found.');
  require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
  $software=software_grant_deactivate_domain($licenseId,$domain,(int)$client['id']);
  flash($software?'Installation deactivated.':'Domain deactivated.');redirect($software?studio_url(['software'=>1]):studio_url());}
 elseif($action==='license_domain_replace'){if(!contact_can('billing'))throw new RuntimeException('Your contact permissions do not include billing.');$licenseId=gint($_POST,'license_id',1,2147483647);$old=posted('old_domain',255);$new=posted('new_domain',255);require_once CWP_CODE_ROOT.'/app/licenses/service.php';
  if(!license_ready())throw new RuntimeException('Licensing storage is not prepared yet.');
  if(!consume_rate(ip_key('client-license'),20,3600))throw new RuntimeException('Please wait before making more license changes.');
  if(!one('SELECT id FROM '.table('website_licenses').' WHERE id=? AND customer_id=? AND is_master=0',[$licenseId,$client['id']]))throw new InvalidArgumentException('License not found.');
  require_once CWP_CODE_ROOT.'/app/licenses/software_grants.php';
  software_grant_replace_domain($licenseId,$old,$new,(int)$client['id']);flash('Domain replaced — the old site goes offline at its next license check.');redirect(studio_url(['software'=>1]));}
 if($action==='proposal_decide'){if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Confirm your decision applies to this exact version.');if(!consume_rate(ip_key('client-proposal'),20,3600))throw new RuntimeException('Please wait before recording another decision.');proposal_decide(posted('proposal_id',32),posted('choice',20),posted('note',2000),$client,posted('version_id',32),posted('content_hash',64));flash('Your decision was recorded against that exact proposal version.');redirect(studio_url());}
 $job=studio_job($jobId,(int)$client['id']);$contact=studio_contact();
 if($action==='message'){if($contact&&!contact_can('projects'))throw new RuntimeException('Your contact permissions do not include project access.');$body=posted('body',5000);if(strlen($body)<2)throw new InvalidArgumentException('Write a message.');if(!consume_rate(ip_key('client-message'),30,3600))throw new RuntimeException('Please wait before sending more messages.');query('INSERT INTO '.table('studio_messages').' (job_id,author_type,author_id,body,created_at) VALUES (?,?,?,?,?)',[$jobId,$contact?'contact':'client',$contact?(int)$contact['id']:$client['id'],$body,gmdate('Y-m-d H:i:s')]);$notificationMessageId=(int)db()->lastInsertId();require_once CWP_CODE_ROOT.'/app/notifications/events.php';notification_project_message($jobId,$notificationMessageId,$contact?'contact':'client');flash('Message saved.');}
 elseif($action==='decision'){if($contact&&!contact_can('projects'))throw new RuntimeException('Your contact permissions do not include project access.');if(posted('confirm',1)!=='1')throw new InvalidArgumentException('Confirm the decision for this version.');$version=(int)posted('version',12);if(!one('SELECT id FROM '.table('studio_versions').' WHERE id=? AND job_id=?',[$version,$jobId]))throw new InvalidArgumentException('Review not found.');studio_decide((int)$client['id'],$version,posted('choice',20),posted('feedback',5000));flash('Your decision was recorded against that version.');}
 elseif($action==='upload'){if($contact&&!contact_can('projects'))throw new RuntimeException('Your contact permissions do not include project access.');if(!consume_rate(ip_key('client-upload'),10,3600))throw new RuntimeException('Upload limit reached.');studio_upload($jobId,$contact?'contact':'client');flash('File saved privately.');}
 else throw new InvalidArgumentException('Unknown action.');redirect(studio_url(['job'=>$jobId]));}
 }catch(PDOException $e){$error='Request could not be recorded. Reference: '.report_error($e);}catch(InvalidArgumentException|RuntimeException $e){$error=$e->getMessage();}catch(Throwable $e){$error='Request failed. Reference: '.report_error($e);}
}

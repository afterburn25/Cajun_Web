<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
function email_configuration_audit(int $actor,string $mode,string $generation):void {
    if(!db()->inTransaction()||$actor<1||!in_array($mode,['disabled','smtp','mail'],true)||!preg_match('/\A[a-f0-9]{32}\z/D',$generation))throw new LogicException('Email configuration audit requires its authorized settings transaction.');
    query('INSERT INTO '.table('audit').' (user_id,action,detail,created_at) VALUES (?,?,?,?)',[$actor,'email.configure','Configuration '.$generation.'; transport '.$mode,gmdate('Y-m-d H:i:s')]);
}
function email_configuration_save(int $actor,array $settings,string $password,bool $clearPassword):void {
    $expected=['email_mode','smtp_host','smtp_port','smtp_security','smtp_user','mail_from','notification_email'];
    if($actor<1||array_keys($settings)!==$expected||array_filter($settings,fn($value)=>!is_string($value)))throw new LogicException('Email configuration requires the exact validated settings document.');
    $generation=bin2hex(random_bytes(16));db()->beginTransaction();
    try{
        foreach($settings as $key=>$value)save_setting((string)$key,(string)$value);
        if($password!=='')save_setting('smtp_password',encrypt_secret($password));
        elseif($clearPassword)save_setting('smtp_password','');
        save_setting('email_configuration_generation',$generation);
        email_configuration_audit($actor,(string)$settings['email_mode'],$generation);
        db()->commit();
    }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
}
function email_configuration_test(int $actor,callable $transport):void {
    $generation=setting('email_configuration_generation','');
    if($actor<1||!preg_match('/\A[a-f0-9]{32}\z/D',$generation))throw new InvalidArgumentException('Save the email settings before sending a delivery test.');
    $status=$transport();unset($GLOBALS['cwp_settings']);$current=setting('email_configuration_generation','');
    if($status!=='accepted')throw new InvalidArgumentException('Select and save an email delivery method first.');
    if(!hash_equals($generation,$current))throw new RuntimeException('Email settings changed while the test was running. Send a new test for the current configuration.');
    query('INSERT INTO '.table('audit').' (user_id,action,detail,created_at) VALUES (?,?,?,?)',[$actor,'email.test','Configuration '.$generation,gmdate('Y-m-d H:i:s')]);
}
    if($action==='email_save'){
        $mode=posted('email_mode',20);$host=posted('smtp_host',253);$port=posted('smtp_port',5);$security=posted('smtp_security',5);$username=posted('smtp_user',190);$from=posted('mail_from',190);$recipient=posted('notification_email',190);$password=posted('smtp_password',512);
        if(!in_array($mode,['disabled','smtp','mail'],true)||!in_array($security,['tls','ssl'],true)||!in_array((int)$port,[465,587,2525],true))throw new InvalidArgumentException('Choose a valid delivery method, TLS mode and SMTP port.');
        if($mode!=='disabled'&&(!filter_var($from,FILTER_VALIDATE_EMAIL)||!filter_var($recipient,FILTER_VALIDATE_EMAIL)))throw new InvalidArgumentException('A valid sender and notification email are required.');if($mode==='smtp'&&!preg_match('/^[a-zA-Z0-9.-]+$/D',$host))throw new InvalidArgumentException('Enter a valid SMTP hostname.');
        email_configuration_save((int)$user['id'],['email_mode'=>$mode,'smtp_host'=>$host,'smtp_port'=>$port,'smtp_security'=>$security,'smtp_user'=>$username,'mail_from'=>$from,'notification_email'=>$recipient],$password,isset($_POST['clear_smtp_password']));
        flash('Email settings saved. Send a test to verify your hosting mail service.');redirect(admin_url('email'));
    }
    if($action==='email_test'){if(!consume_rate('admin-mail-test-'.$user['id'],5,3600))throw new InvalidArgumentException('The hourly mail-test limit has been reached.');email_configuration_test((int)$user['id'],fn()=>send_message($user['email'],'CajunWebPro Studio · Email delivery test',"Your CajunWebPro website sent this test using the configured email transport.\n\nWebsite: ".site_url()."\nSent: ".gmdate('c')."\n\nReceiving this message confirms delivery to this inbox."));flash('The mail service accepted the test for '.$user['email'].'. Check the inbox and spam folder to confirm delivery.');redirect(admin_url('email'));}

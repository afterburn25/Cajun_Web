<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }
$accountName=(string)$user['name'];$accountEmail=(string)$user['email'];
$recoverIdentity=static function(mixed $value,string $fallback,int $limit):string{
    return is_string($value)&&strlen($value)<=$limit?trim($value):$fallback;
};
if($error!==''&&is_string($_POST['action']??null)&&$_POST['action']==='account_save'){
    $accountName=$recoverIdentity($_POST['name']??null,$accountName,120);
    $accountEmail=$recoverIdentity($_POST['email']??null,$accountEmail,190);
}
?>
<p class="admin-intro">Manage the name, sign-in email and password for your current administrator account. Saving rechecks this authenticated session and signs out other sessions for the account.</p>
<div class="editor-layout">
    <form method="post" action="<?=esc(admin_url('security'))?>" aria-labelledby="administrator-account-heading">
        <?php admin_action('account_save');?>
        <section class="admin-card">
            <div class="card-header">
                <div class="admin-heading-row">
                    <h2 id="administrator-account-heading">Administrator account</h2>
                    <?php admin_help('Administrator account','Your name identifies this account in administration. The sign-in email is the address you will use the next time you sign in.');?>
                </div>
            </div>
            <div class="field-grid">
                <?php admin_input('name','Your name *',$accountName,'text','required maxlength="120" autocomplete="name"');?>
                <?php admin_input('email','Sign-in email *',$accountEmail,'email','required maxlength="190" autocomplete="username"');?>
            </div>
            <div class="admin-component-notice admin-component-notice--info">
                <strong>Current session verification</strong>
                <p>The save action rechecks your signed-in administrator account and secure form session. It does not ask you to repeat your existing password.</p>
            </div>
            <div class="card-header">
                <div class="admin-heading-row">
                    <h2 id="administrator-password-heading">Change password</h2>
                    <?php admin_help('Change password','Leave both password fields blank to keep the current password. Enter a new passphrase in both fields to replace it.');?>
                </div>
            </div>
            <div class="field-grid" role="group" aria-labelledby="administrator-password-heading">
                <?php admin_input('new_password','New password (optional)','','password','minlength="12" maxlength="72" autocomplete="new-password"');?>
                <?php admin_input('confirm_password','Confirm new password','','password','minlength="12" maxlength="72" autocomplete="new-password"');?>
            </div>
            <p class="hint">Use a unique passphrase of at least 12 characters. Saving the account invalidates other login sessions and password-reset or setup links.</p>
            <div class="admin-component-actions"><button class="btn gold" type="submit">Save Account →</button></div>
        </section>
    </form>
    <aside aria-label="Account security guidance">
        <section class="admin-card">
            <div class="card-header">
                <div class="admin-heading-row">
                    <h2>Your session</h2>
                    <?php admin_help('Session limits','The session ends after 30 idle minutes or eight total hours. Sign in again when either limit is reached.');?>
                </div>
                <span class="chip">CURRENT ACCOUNT</span>
            </div>
            <dl class="health-list">
                <div><dt>Idle timeout</dt><dd>30 minutes</dd></div>
                <div><dt>Maximum session</dt><dd>8 hours</dd></div>
                <div><dt>Session cookie</dt><dd>HTTP-only; secure on HTTPS</dd></div>
                <div><dt>Change protection</dt><dd>Secure form token required</dd></div>
            </dl>
        </section>
        <section class="admin-context-panel admin-context-panel--warning" aria-labelledby="account-backup-heading">
            <h2 id="account-backup-heading">Keep a recoverable backup</h2>
            <p>Keep a separate hosting backup of the database, protected config.php and private media directory. Never store backups in the public website folder.</p>
            <p>Changing this account does not replace your hosting backup or recovery plan.</p>
        </section>
    </aside>
</div>
<?php

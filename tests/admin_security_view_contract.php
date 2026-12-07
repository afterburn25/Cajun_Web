<?php
/** Portable rendering contract for the current-administrator security view. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(2);
define('CWP_BOOT', true);
define('CWP_CODE_ROOT', dirname(__DIR__).'/site');

$checks = [];
function asv_check(string $name, bool $passed): void {
    global $checks;
    $checks[] = ['name'=>$name, 'passed'=>$passed];
    if (!$passed) throw new RuntimeException($name);
}
function esc(mixed $value): string {return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');}
function admin_url(string $view=''): string {return '/admin/index.php?view='.rawurlencode($view);}
function admin_action(string $action): void {
    echo '<input type="hidden" name="csrf" value="synthetic-csrf"><input type="hidden" name="action" value="'.esc($action).'">';
}
function admin_input(string $name, string $label, mixed $value='', string $type='text', string $extra=''): void {
    if ($type === 'password' && in_array($name, ['current_password','owner_password'], true)) return;
    echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.esc($value).'" '.$extra.'></label>';
}
function admin_help(string $label, string $text): void {
    echo '<details class="admin-context-help"><summary aria-label="Help: '.esc($label).'"><span aria-hidden="true">?</span><span class="sr-only">'.esc($label).'</span></summary><div class="admin-context-help__popover" role="note"><strong>'.esc($label).'</strong><p>'.esc($text).'</p></div></details>';
}

$user = [
    'id'=>7,
    'name'=>'Owner <script>alert(1)</script>',
    'email'=>'owner+test@example.invalid" autofocus="autofocus',
    'password_hash'=>'must-never-render',
    'auth_version'=>'must-never-render-either',
];
$error='';$_POST=[];

try {
    $source = file_get_contents(CWP_CODE_ROOT.'/admin/views/security.php');
    if ($source === false) throw new RuntimeException('Security view source unavailable.');
    ob_start();
    require CWP_CODE_ROOT.'/admin/views/security.php';
    $html = (string)ob_get_clean();

    asv_check('View retains the boot guard', str_contains($source, "if (!defined('CWP_BOOT'))"));
    asv_check('View posts one account form to the existing security route', substr_count($html, '<form ') === 1 && str_contains($html, 'action="/admin/index.php?view=security"'));
    asv_check('Existing CSRF-bound account action is retained', substr_count($html, 'name="csrf"') === 1 && substr_count($html, 'name="action" value="account_save"') === 1);
    foreach (['name','email','new_password','confirm_password'] as $field) {
        asv_check('Existing account field is rendered once: '.$field, substr_count($html, 'name="'.$field.'"') === 1);
    }
    asv_check('No repeated current-password field is introduced', !str_contains($html, 'name="current_password"') && !str_contains($source, "admin_input('current_password'"));
    asv_check('Password inputs retain length and autocomplete boundaries', substr_count($html, 'minlength="12" maxlength="72" autocomplete="new-password"') === 2);
    asv_check('Identity inputs retain required length and autocomplete boundaries', str_contains($html, 'required maxlength="120" autocomplete="name"') && str_contains($html, 'required maxlength="190" autocomplete="username"'));
    asv_check('Identity labels visibly identify required fields', str_contains($html, 'Your name *') && str_contains($html, 'Sign-in email *'));
    asv_check('Administrator values remain escaped', str_contains($html, 'Owner &lt;script&gt;alert(1)&lt;/script&gt;') && str_contains($html, 'owner+test@example.invalid&quot; autofocus=&quot;autofocus') && !str_contains($html, '<script>alert(1)</script>'));
    asv_check('Credential and authorization storage never renders', !str_contains($html, 'must-never-render') && !str_contains($source, 'password_hash') && !str_contains($source, 'auth_version'));
    asv_check('Save control is an explicit submit action', str_contains($html, '<button class="btn gold" type="submit">Save Account'));
    asv_check('Account and password sections have stable accessible labels', str_contains($html, 'aria-labelledby="administrator-account-heading"') && str_contains($html, 'id="administrator-account-heading"') && str_contains($html, 'role="group" aria-labelledby="administrator-password-heading"') && str_contains($html, 'id="administrator-password-heading"'));
    asv_check('Context help remains keyboard and screen-reader reachable', substr_count($html, '<details class="admin-context-help">') === 3 && substr_count($html, '<summary aria-label="Help: ') === 3 && substr_count($html, 'class="admin-context-help__popover" role="note"') === 3);
    asv_check('Session safeguards state retained factual limits', str_contains($html, '<dt>Idle timeout</dt><dd>30 minutes</dd>') && str_contains($html, '<dt>Maximum session</dt><dd>8 hours</dd>') && str_contains($html, 'HTTP-only; secure on HTTPS') && str_contains($html, 'Secure form token required'));
    asv_check('Session revalidation and logout consequences use plain language', str_contains($html, 'rechecks your signed-in administrator account and secure form session') && str_contains($html, 'invalidates other login sessions and password-reset or setup links') && !str_contains($html, 'authorization version') && !str_contains($html, 'CSRF token'));
    asv_check('Backup guidance remains explicit and outside the public folder', str_contains($html, 'protected config.php and private media directory') && str_contains($html, 'Never store backups in the public website folder'));
    asv_check('View stays presentation-only', !preg_match('/\b(?:query|one|all|staff_account_save|password_verify|session_regenerate_id)\s*\(/', $source));

    $_POST=['action'=>'account_save','name'=>'Recovered <Owner>','email'=>'recovered+owner@example.invalid" autofocus="autofocus','new_password'=>'must-not-survive','confirm_password'=>'must-not-survive'];
    $error='Validation failed';
    ob_start();require CWP_CODE_ROOT.'/admin/views/security.php';$recovery=(string)ob_get_clean();
    asv_check('Failed save recovers only escaped safe identity input',str_contains($recovery,'Recovered &lt;Owner&gt;')&&str_contains($recovery,'recovered+owner@example.invalid&quot; autofocus=&quot;autofocus'));
    asv_check('Failed save never repopulates submitted password values',!str_contains($recovery,'must-not-survive')&&substr_count($recovery,'name="new_password" type="password" value=""')===1&&substr_count($recovery,'name="confirm_password" type="password" value=""')===1);

    $user=['id'=>7,'name'=>'Stored Owner','email'=>'stored-owner@example.invalid','password_hash'=>'stored-secret','auth_version'=>'stored-version'];
    $_POST=['action'=>'account_save','name'=>str_repeat('N',121).'oversized-name-sentinel','email'=>str_repeat('e',191).'oversized-email-sentinel','new_password'=>'oversized-password-sentinel','confirm_password'=>'oversized-password-sentinel'];
    ob_start();require CWP_CODE_ROOT.'/admin/views/security.php';$oversizedRecovery=(string)ob_get_clean();
    asv_check('Failed save refuses identity input beyond controller byte limits',str_contains($oversizedRecovery,'value="Stored Owner"')&&str_contains($oversizedRecovery,'value="stored-owner@example.invalid"')&&!str_contains($oversizedRecovery,'oversized-name-sentinel')&&!str_contains($oversizedRecovery,'oversized-email-sentinel'));
    asv_check('Oversized failed save still never recovers password values',!str_contains($oversizedRecovery,'oversized-password-sentinel')&&substr_count($oversizedRecovery,'name="new_password" type="password" value=""')===1&&substr_count($oversizedRecovery,'name="confirm_password" type="password" value=""')===1);
} catch (Throwable $error) {
    if (ob_get_level()) ob_end_clean();
    $checks[] = ['name'=>'Unexpected failure: '.$error->getMessage(), 'passed'=>false];
}

$passed = !array_filter($checks, static fn(array $check): bool => !$check['passed']);
echo json_encode(['passed'=>$passed, 'checks'=>$checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
exit($passed ? 0 : 1);

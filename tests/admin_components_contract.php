<?php
declare(strict_types=1);

define('CWP_BOOT', true);
function esc(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
require dirname(__DIR__) . '/site/includes/layout/admin_components.php';

$checks = 0;
function component_ok(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function component_render(callable $render): string {
    ob_start();
    try { $render(); return (string)ob_get_clean(); }
    catch (Throwable $error) { ob_end_clean(); throw $error; }
}
function contrast_ratio(string $foreground, string $background): float {
    $luminance = static function (string $hex): float {
        $hex = ltrim($hex, '#');
        $channels = array_map(static function (string $part): float {
            $value = hexdec($part) / 255;
            return $value <= .04045 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4;
        }, str_split($hex, 2));
        return .2126 * $channels[0] + .7152 * $channels[1] + .0722 * $channels[2];
    };
    $a = $luminance($foreground); $b = $luminance($background);
    return (max($a, $b) + .05) / (min($a, $b) + .05);
}

$help = component_render(fn() => admin_component_help(
    'Domain lock <unsafe>',
    'Restricts this license to the specified website domain.',
    ['why' => 'Use it for a single-site purchase.', 'consequence' => 'Changing it requires a new activation review.'],
    '/docs/licensing?topic=domain&safe=1',
    'Open licensing help'
));
component_ok(str_contains($help, '<details class="admin-context-help">'), 'Context help must work without JavaScript.');
component_ok(str_contains($help, 'aria-label="Help: Domain lock &lt;unsafe&gt;"') && str_contains($help, 'role="note"'), 'Context help must have an accessible name and note role.');
component_ok(!str_contains($help, '<unsafe>') && str_contains($help, 'Important consequence'), 'Context help text must be escaped and structured.');
component_ok(str_contains($help, 'href="/docs/licensing?topic=domain&amp;safe=1"'), 'Local documentation links must remain available.');

$trustedHelp = component_render(fn() => admin_component_help('Trusted guide', 'A trusted external guide.', [], 'https://docs.cajunwebpro.com/licensing'));
component_ok(str_contains($trustedHelp, 'href="https://docs.cajunwebpro.com/licensing"') && str_contains($trustedHelp, 'rel="noopener noreferrer"'), 'Allowlisted HTTPS documentation links may open safely.');

$unsafeHelp = component_render(fn() => admin_component_help('Unsafe', 'No link should render.', [], 'javascript:alert(1)'));
component_ok(!str_contains($unsafeHelp, 'javascript:') && !str_contains($unsafeHelp, '<a '), 'Unsafe help links must be rejected.');
component_ok(admin_component_safe_href('//evil.example/help') === '' && admin_component_safe_href('/\\evil.example/help') === '', 'Protocol-relative and backslash-prefixed help links must be rejected.');
component_ok(admin_component_safe_href("/docs/help\njavascript:alert(1)") === '', 'Help links containing control characters must be rejected.');
component_ok(admin_component_safe_href('https://cajunwebpro.com/docs') === '' && admin_component_safe_href('http://cajunwebpro.com/docs') === '', 'Ordinary actions must reject every absolute URL.');
component_ok(admin_component_documentation_href('https://evil.example/docs') === '' && admin_component_documentation_href('http://docs.cajunwebpro.com/docs') === '', 'Documentation links must reject arbitrary hosts and plaintext HTTP.');
component_ok(admin_component_documentation_href('https://cajunwebpro.com.evil.example/docs') === '' && admin_component_documentation_href('https://cajunwebpro.com@evil.example/docs') === '', 'Documentation allowlisting must compare the parsed exact host.');

$field = component_render(fn() => admin_component_input(
    'product-form',
    'domain_name',
    'Registered domain <name>',
    'example.test"><script>alert(1)</script>',
    'text',
    ['required' => true, 'autocomplete' => 'off', 'maxlength' => 190, 'onclick' => 'alert(1)', 'style' => 'display:none'],
    'Enter one hostname without a path.',
    'That domain is already assigned.',
    ['label' => 'Domain lock', 'summary' => 'Restricts this license to one website.']
));
component_ok(str_contains($field, 'aria-invalid="true"') && str_contains($field, 'role="alert"'), 'Invalid fields must expose their state and correction.');
component_ok(str_contains($field, 'aria-describedby=') && str_contains($field, '-hint') && str_contains($field, '-error'), 'Hints and errors must be programmatically associated.');
component_ok(str_contains($field, 'required') && str_contains($field, '(required)'), 'Required fields must have visual and screen-reader indicators.');
component_ok(!str_contains($field, '<script>') && !str_contains($field, 'onclick=') && !str_contains($field, 'style='), 'Field values and attributes must not admit HTML or event handlers.');
component_ok(str_contains($field, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Submitted values must survive validation as escaped text.');

$textarea = component_render(fn() => admin_component_textarea('product-form', 'description', 'Description', 'Safe text', ['rows' => 5, 'maxlength' => 1000]));
$unsafeRows = component_render(fn() => admin_component_textarea('product-form', 'unsafe_rows', 'Unsafe rows', '', ['rows' => '5 onclick=alert(1)']));
component_ok(str_contains($textarea, 'rows="5"') && str_contains($textarea, 'maxlength="1000"') && !str_contains($unsafeRows, 'rows='), 'Textarea rows must retain bounded layout values and reject nonnumeric attribute content.');

$password = component_render(fn() => admin_component_input('account-form', 'account_password', 'Password', 'must-not-render', 'password', ['autocomplete' => 'new-password']));
component_ok(!str_contains($password, 'must-not-render') && str_contains($password, 'autocomplete="new-password"'), 'Password values must never be reflected.');

$select = component_render(fn() => admin_component_select('license-form', 'license_type', 'License type', ['annual' => 'Annual', 'trial' => '<Trial>'], 'annual', ['required' => true]));
component_ok(str_contains($select, 'value="annual" selected') && str_contains($select, '&lt;Trial&gt;'), 'Select choices must preserve selection and escape labels.');

$check = component_render(fn() => admin_component_checkbox('license-form', 'domain_lock', 'Restrict to one domain', true, 'yes', 'Recommended for single-site licenses.'));
component_ok(str_contains($check, 'type="checkbox"') && str_contains($check, 'checked') && str_contains($check, 'aria-describedby='), 'Checkboxes must expose state and guidance.');

$summary = component_render(fn() => admin_component_error_summary('product-form', 'Review these fields', ['domain_name' => 'Enter a valid domain.', 'bad name' => 'Must be ignored.']));
component_ok(substr_count($summary, '<li>') === 1 && str_contains($summary, 'tabindex="-1"') && str_contains($summary, 'data-admin-error-summary'), 'Error summary must target only valid fields and receive focus.');
component_ok(str_contains($summary, 'href="#' . admin_component_identifier('product-form', 'domain_name') . '"'), 'Error summaries must target fields in their stable form scope.');

$sameNameA = component_render(fn() => admin_component_input('product-form', 'title', 'First title'));
$sameNameB = component_render(fn() => admin_component_input('release-form', 'title', 'Second title'));
preg_match('/\sid="([^"]+)"/', $sameNameA, $scopeA);
preg_match('/\sid="([^"]+)"/', $sameNameB, $scopeB);
component_ok(($scopeA[1] ?? '') !== '' && ($scopeB[1] ?? '') !== '' && $scopeA[1] !== $scopeB[1], 'Duplicate ordinary names in separate stable scopes must not duplicate IDs.');

$notice = component_render(fn() => admin_component_notice('error', 'Could not save', 'Correct the highlighted fields; no changes were saved.', [
    ['href' => '#product-information', 'label' => 'Review product'],
    ['href' => 'https://docs.cajunwebpro.com/licensing', 'label' => 'External links need the documentation component'],
    ['href' => 'data:text/html,unsafe', 'label' => 'Unsafe'],
]));
component_ok(str_contains($notice, 'role="alert"') && substr_count($notice, '<a ') === 1, 'Error notices must announce corrections and reject unsafe actions.');

$panel = component_render(fn() => admin_component_context_panel('Before you continue', 'External payment configuration is required.', ['No charge occurs in this wizard.', '<unsafe>'], 'warning'));
component_ok(str_contains($panel, 'admin-context-panel--warning') && str_contains($panel, '&lt;unsafe&gt;'), 'Context panels must render safe explanatory lists.');

$empty = component_render(fn() => admin_component_empty_state('No releases yet', 'Upload a verified package when it is ready.', '/admin/releases', 'Upload release'));
component_ok(str_contains($empty, 'admin-component-empty') && str_contains($empty, 'href="/admin/releases"'), 'Empty states must provide a clear safe next action.');
$unsafeEmpty = component_render(fn() => admin_component_empty_state('No releases', 'Nothing to show.', 'javascript:alert(1)', 'Unsafe'));
component_ok(!str_contains($unsafeEmpty, '<a '), 'Empty states must reject unsafe actions.');

$wizard = component_render(fn() => admin_component_wizard_steps(['Product', 'Pricing', 'Licensing', 'Packages', 'Review'], 3));
component_ok(substr_count($wizard, '<li ') === 5 && str_contains($wizard, 'aria-current="step"') && str_contains($wizard, 'Step 3 of 5'), 'Wizard progress must announce its current and total steps.');
$licenseWizard = component_render(fn() => admin_component_wizard_steps(['Software', 'Edition', 'Type', 'Customer', 'Terms', 'Review'], 1));
component_ok(str_contains($licenseWizard, 'admin-wizard-progress--6') && substr_count($licenseWizard, '<li ') === 6, 'Wizard progress must support the six-step license flow.');

$invalid = false;
try { admin_component_input('test-form', 'bad name', 'Bad'); } catch (InvalidArgumentException) { $invalid = true; }
component_ok($invalid, 'Invalid field identifiers must fail closed.');
$invalid = false;
try { admin_component_input('test-form', 'safe', 'Bad', '', 'hidden'); } catch (InvalidArgumentException) { $invalid = true; }
component_ok($invalid, 'Unsupported input types must fail closed.');
$invalid = false;
try { admin_component_input('bad scope', 'safe', 'Bad'); } catch (InvalidArgumentException) { $invalid = true; }
component_ok($invalid, 'Missing or unstable component scopes must fail closed.');

$root = dirname(__DIR__);
$php = file_get_contents($root . '/site/includes/layout/admin_components.php');
$css = file_get_contents($root . '/site/assets/css/admin-components.css');
$js = file_get_contents($root . '/site/assets/js/admin-components.js');
$layout = file_get_contents($root . '/site/includes/layout/admin.php');
$releaseCases = file_get_contents($root . '/tests/release_cases.py');
$urls = file_get_contents($root . '/site/includes/urls.php');
$directoryMap = file_get_contents($root . '/tools/directory-map.json');
component_ok(is_string($php) && str_contains($php, "declare(strict_types=1)"), 'Component source must retain strict types.');
component_ok(str_contains($php, 'the Studio layout loads this helper')
    &&str_contains($layout,"require_once CWP_CODE_ROOT.'/includes/layout/admin_components.php'")
    &&str_contains($layout,"asset('admin-components.js')")
    &&str_contains($css,'admin-context-help')
    &&str_contains($urls,"'admin-components.js'=>'assets/js/admin-components.js'")
    &&str_contains($directoryMap,'"assets/admin-components.css": "assets/css/admin-components.css"'),
    'The shared helper and both assets must be wired through the installed Studio and package map.');
component_ok(str_contains($layout, 'function admin_help(string $label,string $text): void { admin_component_help($label,$text); }')
    && !str_contains($layout, '<details class="admin-help">'),
    'Production page help must use the shared contextual-help disclosure and behavior.');
component_ok(is_string($releaseCases)
    && str_contains($releaseCases, "p.locator('.admin-title .admin-context-help')")
    && str_contains($releaseCases, 'summary[aria-label="Help: Your studio, at a glance. help"]')
    && !str_contains($releaseCases, "p.locator('.admin-title .admin-help')"),
    'Installed browser acceptance must exercise the shared contextual-help disclosure by its current selector and accessible name.');
component_ok(is_string($js) && !str_contains($js, 'innerHTML') && !str_contains($js, 'localStorage') && !str_contains($js, 'sessionStorage'), 'Enhancement JavaScript must not inject HTML or persist private form/help state.');
component_ok(str_contains($js, "event.key==='Escape'") && str_contains($js, 'beforeunload') && str_contains($js, "event.pointerType==='touch'") && str_contains($js, 'textContent') === false, 'Enhancement JavaScript must support hover, touch, Escape, and unsaved-change warnings without rewriting text.');
component_ok(str_contains($js, 'event.defaultPrevented') && str_contains($js, "'admin:form-committed'") && !str_contains($js, "form.addEventListener('formdata',clearChanged)") && str_contains($js, "querySelectorAll('[data-admin-error-summary]')"), 'Enhancements must retain dirty state for canceled FormData actions and wire every error summary.');
component_ok(is_string($css) && str_contains($css, ':focus-visible') && str_contains($css, '@media(hover:hover)') && str_contains($css, '@media(hover:none),(pointer:coarse)') && str_contains($css, '@media(max-width:760px)') && str_contains($css, 'prefers-reduced-motion'), 'Component styles must cover keyboard, hover, coarse-pointer touch, mobile, and reduced motion.');
component_ok(str_contains($css, '.admin-wizard-progress{min-width:0;max-width:100%')
    && str_contains($css, '.admin-field>input:not([type=checkbox]),.admin-field>select,.admin-field>textarea{box-sizing:border-box;width:100%;min-width:0;max-width:100%')
    && str_contains($css, '.admin-wizard-progress>ol{box-sizing:border-box;')
    && str_contains($css, '.admin-wizard-progress>ol{contain:inline-size;display:flex;width:100%;overflow-x:auto;')
    && str_contains($css, 'overscroll-behavior-inline:contain')
    && str_contains($css, '.admin-wizard-progress{overflow-x:hidden}')
    && str_contains($css, '@supports (overflow:clip){@media(max-width:760px){.admin-wizard-progress{overflow-x:clip;overflow-clip-margin:8px}}}'),
    'Shared fields and five- or six-step wizard progress must stay inside their bounded mobile containers.');
component_ok(contrast_ratio('#f4d37c', '#0a1a2b') >= 4.5 && contrast_ratio('#dce7f0', '#10263a') >= 4.5, 'Primary help colors must meet WCAG AA contrast.');

$adminCss = file_get_contents($root . '/site/assets/css/admin.css');
component_ok(is_string($adminCss)
    && str_contains($adminCss, '--admin-type-caption:10px')
    && str_contains($adminCss, '--admin-type-small:11px')
    && str_contains($adminCss, '--admin-type-control:12px')
    && str_contains($adminCss, '.admin-body .admin-sidebar nav a{min-height:44px;font-size:var(--admin-type-control)}')
    && str_contains($adminCss, '.admin-body .btn{min-height:44px;font-size:var(--admin-type-control)}'),
    'The central administration type and target tokens must keep navigation and actions readable and touchable.');
component_ok(str_contains($adminCss, '.admin-body .chip,.admin-body .status-badge{font-size:var(--admin-type-small)}')
    && str_contains($adminCss, '.admin-body th{font-size:var(--admin-type-small)}')
    && str_contains($adminCss, '.admin-body td,.admin-body td strong{font-size:var(--admin-type-control)}')
    && str_contains($adminCss, '.admin-body label,.admin-body .check{font-size:var(--admin-type-control)}')
    && str_contains($adminCss, '.admin-body input:not([type="checkbox"]):not([type="radio"]),.admin-body select,.admin-body textarea{box-sizing:border-box;min-width:0;max-width:100%}')
    && str_contains($adminCss, '.admin-body .btn{box-sizing:border-box;min-width:0;max-width:100%;white-space:normal;text-align:center;overflow-wrap:anywhere}'),
    'Tables, status indicators and form controls must share the administration readability and containment floor.');
$legacyCatalogLabel = strrpos($adminCss, '#catalog-products td[data-label]::before{content:attr(data-label)');
$catalogLabelFloor = strrpos($adminCss, '.admin-body #catalog-products td[data-label]::before{font-size:var(--admin-type-small)}');
$legacyProfile = strrpos($adminCss, '.admin-profile span{font-size:9px!important}');
$profileFloor = strrpos($adminCss, '.admin-body .admin-profile span{font-size:var(--admin-type-control)!important}');
component_ok($legacyCatalogLabel !== false && $catalogLabelFloor !== false && $catalogLabelFloor > $legacyCatalogLabel,
    'The responsive catalog table-label floor must follow and outrank its ID-scoped 8px mobile rule.');
component_ok($legacyProfile !== false && $profileFloor !== false && $profileFloor > $legacyProfile,
    'The administrator profile floor must follow the mobile important rule and use a more specific important override.');

echo json_encode(['passed' => true, 'checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;

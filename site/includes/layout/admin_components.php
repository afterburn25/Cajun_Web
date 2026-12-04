<?php
declare(strict_types=1);

if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

/**
 * Reusable Studio administration components.
 *
 * All values are escaped here. Callers pass plain text, never pre-rendered HTML.
 *
 * Integration status: these components are inert until the integration lead:
 * 1. requires this file from site/includes/layout/admin.php;
 * 2. maps both assets in site/includes/urls.php and tools/directory-map.json;
 * 3. emits asset('admin-components.css') and asset('admin-components.js') from
 *    admin_head(); and
 * 4. runs tools/build.py --refresh (regenerating
 *    site/install/bootstrap.generated.php) and refreshes release proof.
 */

/** $scope is a required, stable identifier for one rendered form/component instance. */
function admin_component_identifier(string $scope, string $name): string {
    if ($scope === '' || strlen($scope) > 80 || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:\-]*$/D', $scope) !== 1) {
        throw new InvalidArgumentException('The administration component scope is invalid.');
    }
    if ($name === '' || strlen($name) > 160 || preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:\-\[\]]*$/D', $name) !== 1) {
        throw new InvalidArgumentException('The administration field name is invalid.');
    }
    $stem = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $scope . '-' . $name) ?? 'field');
    $stem = trim(substr($stem, 0, 48), '-');
    return 'admin-' . ($stem !== '' ? $stem : 'field') . '-' . substr(hash('sha256', $scope . "\0" . $name), 0, 10);
}

function admin_component_safe_href(string $href): string {
    $href = trim($href);
    if ($href === '' || strlen($href) > 2048 || preg_match('/[\x00-\x1F\x7F\x5C]/', $href) === 1) return '';
    if ($href[0] === '#') return $href;
    if ($href[0] === '/') return str_starts_with($href, '//') ? '' : $href;
    return '';
}

function admin_component_documentation_href(string $href): string {
    $local = admin_component_safe_href($href);
    if ($local !== '') return $local;
    $href = trim($href);
    if ($href === '' || strlen($href) > 2048 || preg_match('/[\x00-\x1F\x7F\x5C]/', $href) === 1) return '';
    $parts = parse_url($href);
    if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https') return '';
    if (isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && (int)$parts['port'] !== 443)) return '';
    $trustedHosts = ['cajunwebpro.com', 'www.cajunwebpro.com', 'docs.cajunwebpro.com'];
    return in_array(strtolower((string)($parts['host'] ?? '')), $trustedHosts, true) ? $href : '';
}

function admin_component_attributes(array $attributes): string {
    $allowed = [
        'accept', 'autocomplete', 'inputmode', 'max', 'maxlength', 'min', 'minlength',
        'multiple', 'pattern', 'placeholder', 'readonly', 'required', 'step', 'disabled',
        'aria-controls', 'aria-describedby', 'aria-label', 'aria-labelledby', 'aria-live',
    ];
    $boolean = ['multiple', 'readonly', 'required', 'disabled'];
    $result = '';
    foreach ($attributes as $name => $value) {
        if (!is_string($name) || !in_array($name, $allowed, true) || $value === null || $value === false) continue;
        if (in_array($name, $boolean, true)) {
            if ($value === true || $value === 1 || $value === '1' || $value === $name) $result .= ' ' . $name;
            continue;
        }
        if (!is_scalar($value)) continue;
        $result .= ' ' . $name . '="' . esc((string)$value) . '"';
    }
    return $result;
}

function admin_component_help(
    string $label,
    string $summary,
    array $details = [],
    string $documentationHref = '',
    string $documentationLabel = 'Read the related guide'
): void {
    $detailLabels = [
        'why' => 'Why it matters',
        'when' => 'When to use it',
        'effect' => 'What changes',
        'consequence' => 'Important consequence',
        'external' => 'External setup',
    ];
    $href = admin_component_documentation_href($documentationHref);
    ?><details class="admin-context-help">
        <summary aria-label="Help: <?=esc($label)?>"><span aria-hidden="true">?</span><span class="sr-only"><?=esc($label)?></span></summary>
        <div class="admin-context-help__popover" role="note">
            <strong><?=esc($label)?></strong>
            <p><?=esc($summary)?></p>
            <?php if ($details): ?><dl><?php foreach ($detailLabels as $key => $heading):
                if (!isset($details[$key]) || !is_string($details[$key]) || trim($details[$key]) === '') continue; ?>
                <div><dt><?=esc($heading)?></dt><dd><?=esc(trim($details[$key]))?></dd></div>
            <?php endforeach; ?></dl><?php endif; ?>
            <?php if ($href !== ''): ?><a href="<?=esc($href)?>"<?=$href[0] === '/' || $href[0] === '#' ? '' : ' target="_blank" rel="noopener noreferrer"'?>><?=esc($documentationLabel)?> <span aria-hidden="true">→</span></a><?php endif; ?>
        </div>
    </details><?php
}

function admin_component_field_heading(string $id, string $label, bool $required, ?array $help): void {
    ?><div class="admin-field__heading"><label for="<?=esc($id)?>"><?=esc($label)?><?php if ($required): ?> <span class="admin-required" aria-hidden="true">*</span><span class="sr-only"> (required)</span><?php endif; ?></label><?php
    if (is_array($help) && trim((string)($help['summary'] ?? '')) !== '') {
        admin_component_help(
            (string)($help['label'] ?? $label),
            (string)$help['summary'],
            is_array($help['details'] ?? null) ? $help['details'] : [],
            is_string($help['href'] ?? null) ? $help['href'] : '',
            is_string($help['link_label'] ?? null) ? $help['link_label'] : 'Read the related guide'
        );
    }
    ?></div><?php
}

function admin_component_descriptions(string $id, string $hint, string $error): string {
    $describedBy = [];
    if ($hint !== '') $describedBy[] = $id . '-hint';
    if ($error !== '') $describedBy[] = $id . '-error';
    return implode(' ', $describedBy);
}

function admin_component_field_messages(string $id, string $hint, string $error): void {
    if ($hint !== ''): ?><p class="admin-field__hint" id="<?=esc($id)?>-hint"><?=esc($hint)?></p><?php endif;
    if ($error !== ''): ?><p class="admin-field__error" id="<?=esc($id)?>-error" role="alert"><?=esc($error)?></p><?php endif;
}

function admin_component_input(
    string $scope,
    string $name,
    string $label,
    mixed $value = '',
    string $type = 'text',
    array $attributes = [],
    string $hint = '',
    string $error = '',
    ?array $help = null
): void {
    $types = ['text', 'email', 'url', 'tel', 'number', 'date', 'datetime-local', 'search', 'password', 'file'];
    if (!in_array($type, $types, true)) throw new InvalidArgumentException('The administration input type is not supported.');
    $id = admin_component_identifier($scope, $name);
    $required = !empty($attributes['required']);
    $describedBy = admin_component_descriptions($id, $hint, $error);
    if ($describedBy !== '') $attributes['aria-describedby'] = trim($describedBy . ' ' . (string)($attributes['aria-describedby'] ?? ''));
    ?><div class="admin-field<?=$error !== '' ? ' admin-field--invalid' : ''?>"><?php
        admin_component_field_heading($id, $label, $required, $help);
        ?><input id="<?=esc($id)?>" name="<?=esc($name)?>" type="<?=esc($type)?>"<?php if ($type !== 'file' && $type !== 'password'): ?> value="<?=esc((string)$value)?>"<?php endif; ?><?=admin_component_attributes($attributes)?><?=$error !== '' ? ' aria-invalid="true"' : ''?>><?php
        admin_component_field_messages($id, $hint, $error);
    ?></div><?php
}

function admin_component_textarea(
    string $scope,
    string $name,
    string $label,
    mixed $value = '',
    array $attributes = [],
    string $hint = '',
    string $error = '',
    ?array $help = null
): void {
    $id = admin_component_identifier($scope, $name);
    $required = !empty($attributes['required']);
    $describedBy = admin_component_descriptions($id, $hint, $error);
    if ($describedBy !== '') $attributes['aria-describedby'] = trim($describedBy . ' ' . (string)($attributes['aria-describedby'] ?? ''));
    ?><div class="admin-field<?=$error !== '' ? ' admin-field--invalid' : ''?>"><?php
        admin_component_field_heading($id, $label, $required, $help);
        ?><textarea id="<?=esc($id)?>" name="<?=esc($name)?>"<?=admin_component_attributes($attributes)?><?=$error !== '' ? ' aria-invalid="true"' : ''?>><?=esc((string)$value)?></textarea><?php
        admin_component_field_messages($id, $hint, $error);
    ?></div><?php
}

function admin_component_select(
    string $scope,
    string $name,
    string $label,
    array $options,
    mixed $selected = '',
    array $attributes = [],
    string $hint = '',
    string $error = '',
    ?array $help = null
): void {
    $id = admin_component_identifier($scope, $name);
    $required = !empty($attributes['required']);
    $describedBy = admin_component_descriptions($id, $hint, $error);
    if ($describedBy !== '') $attributes['aria-describedby'] = trim($describedBy . ' ' . (string)($attributes['aria-describedby'] ?? ''));
    ?><div class="admin-field<?=$error !== '' ? ' admin-field--invalid' : ''?>"><?php
        admin_component_field_heading($id, $label, $required, $help);
        ?><select id="<?=esc($id)?>" name="<?=esc($name)?>"<?=admin_component_attributes($attributes)?><?=$error !== '' ? ' aria-invalid="true"' : ''?>><?php foreach ($options as $optionValue => $optionLabel):
            if (!is_scalar($optionValue) || !is_scalar($optionLabel)) continue; ?>
            <option value="<?=esc((string)$optionValue)?>"<?=(string)$selected === (string)$optionValue ? ' selected' : ''?>><?=esc((string)$optionLabel)?></option>
        <?php endforeach; ?></select><?php
        admin_component_field_messages($id, $hint, $error);
    ?></div><?php
}

function admin_component_checkbox(
    string $scope,
    string $name,
    string $label,
    bool $checked = false,
    string $value = '1',
    string $hint = '',
    ?array $help = null
): void {
    $id = admin_component_identifier($scope, $name);
    ?><div class="admin-field admin-field--check"><div class="admin-field__heading"><label for="<?=esc($id)?>"><input id="<?=esc($id)?>" name="<?=esc($name)?>" type="checkbox" value="<?=esc($value)?>"<?=$checked ? ' checked' : ''?><?=$hint !== '' ? ' aria-describedby="' . esc($id) . '-hint"' : ''?>> <span><?=esc($label)?></span></label><?php
    if (is_array($help) && trim((string)($help['summary'] ?? '')) !== '') admin_component_help((string)($help['label'] ?? $label), (string)$help['summary'], is_array($help['details'] ?? null) ? $help['details'] : [], is_string($help['href'] ?? null) ? $help['href'] : '');
    ?></div><?php if ($hint !== ''): ?><p class="admin-field__hint" id="<?=esc($id)?>-hint"><?=esc($hint)?></p><?php endif; ?></div><?php
}

function admin_component_notice(string $kind, string $title, string $message, array $actions = []): void {
    if (!in_array($kind, ['info', 'success', 'warning', 'error'], true)) $kind = 'info';
    $role = $kind === 'error' ? 'alert' : 'status';
    ?><section class="admin-component-notice admin-component-notice--<?=esc($kind)?>" role="<?=$role?>"><strong><?=esc($title)?></strong><p><?=esc($message)?></p><?php if ($actions): ?><div class="admin-component-actions"><?php foreach ($actions as $action):
        if (!is_array($action)) continue; $href = admin_component_safe_href((string)($action['href'] ?? '')); $label = trim((string)($action['label'] ?? '')); if ($href === '' || $label === '') continue; ?>
        <a class="btn outline small" href="<?=esc($href)?>"<?=$href[0] === '/' || $href[0] === '#' ? '' : ' target="_blank" rel="noopener noreferrer"'?>><?=esc($label)?></a>
    <?php endforeach; ?></div><?php endif; ?></section><?php
}

function admin_component_error_summary(string $scope, string $title, array $errors): void {
    static $sequence = 0;
    admin_component_identifier($scope, 'error-summary');
    $items = [];
    foreach ($errors as $name => $message) {
        if (!is_string($name) || !is_string($message) || trim($message) === '') continue;
        try { $items[] = ['id' => admin_component_identifier($scope, $name), 'message' => trim($message)]; } catch (InvalidArgumentException) { continue; }
    }
    if (!$items) return;
    $sequence++; $titleId = 'admin-error-summary-title-' . $sequence;
    ?><section class="admin-error-summary" role="alert" aria-labelledby="<?=esc($titleId)?>" tabindex="-1" data-admin-error-summary><strong id="<?=esc($titleId)?>"><?=esc($title)?></strong><p>Correct the highlighted fields and try again.</p><ul><?php foreach ($items as $item): ?><li><a href="#<?=esc($item['id'])?>"><?=esc($item['message'])?></a></li><?php endforeach; ?></ul></section><?php
}

function admin_component_context_panel(string $title, string $text, array $items = [], string $kind = 'info'): void {
    if (!in_array($kind, ['info', 'success', 'warning'], true)) $kind = 'info';
    ?><aside class="admin-context-panel admin-context-panel--<?=esc($kind)?>"><h2><?=esc($title)?></h2><p><?=esc($text)?></p><?php if ($items): ?><ul><?php foreach ($items as $item): if (!is_scalar($item) || trim((string)$item) === '') continue; ?><li><?=esc(trim((string)$item))?></li><?php endforeach; ?></ul><?php endif; ?></aside><?php
}

function admin_component_empty_state(string $title, string $text, string $href = '', string $action = ''): void {
    $safeHref = admin_component_safe_href($href);
    ?><section class="admin-component-empty"><span class="admin-component-empty__icon" aria-hidden="true">◇</span><h2><?=esc($title)?></h2><p><?=esc($text)?></p><?php if ($safeHref !== '' && trim($action) !== ''): ?><a class="btn gold" href="<?=esc($safeHref)?>"><?=esc($action)?> <span aria-hidden="true">→</span></a><?php endif; ?></section><?php
}

function admin_component_wizard_steps(array $steps, int $current): void {
    $count = count($steps);
    if ($count < 2 || $count > 8 || $current < 1 || $current > $count) throw new InvalidArgumentException('The wizard step is invalid.');
    ?><nav class="admin-wizard-progress admin-wizard-progress--<?=$count?>" aria-label="Progress"><p class="sr-only">Step <?=$current?> of <?=$count?></p><ol><?php foreach (array_values($steps) as $index => $label): $number = $index + 1; $state = $number < $current ? 'complete' : ($number === $current ? 'current' : 'upcoming'); ?>
        <li class="admin-wizard-progress__step admin-wizard-progress__step--<?=$state?>"<?=$number === $current ? ' aria-current="step"' : ''?>><span aria-hidden="true"><?=$number < $current ? '✓' : $number?></span><strong><?=esc((string)$label)?></strong></li>
    <?php endforeach; ?></ol></nav><?php
}

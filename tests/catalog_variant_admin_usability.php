<?php
declare(strict_types=1);

define('CWP_BOOT', true);

$variantUserAllowed = true;
$variantSupport = null;
$variantPreview = [];
$emptyStateCalls = [];
$checks = 0;

function variant_ok(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function variant_render(callable $render): string {
    ob_start();
    try { $render(); return (string)ob_get_clean(); }
    catch (Throwable $error) { ob_end_clean(); throw $error; }
}
function esc(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function staff_can(string $capability, array $user): bool { global $variantUserAllowed; return $capability === 'staff.manage' && $variantUserAllowed; }
function support_current(): mixed { global $variantSupport; return $variantSupport; }
function provider_catalog_variant_owner(?string $password = null): array { return ['id' => 1, 'auth_version' => 'fixture']; }
function provider_catalog_import_record(int $productId): array { return ['id' => $productId]; }
function provider_catalog_variant_preview(int $productId): array { global $variantPreview; return $variantPreview; }
function admin_url(string $view, array $query = []): string { return '/admin?'.http_build_query(['view' => $view] + $query, '', '&', PHP_QUERY_RFC3986); }
function admin_action(string $action): void { echo '<input type="hidden" name="action" value="'.esc($action).'">'; }
function studio_hidden(string $name, mixed $value): void { echo '<input type="hidden" name="'.esc($name).'" value="'.esc($value).'">'; }
function admin_input(string $name, string $label, string $value = '', string $type = 'text', string $attributes = ''): void { echo '<label>'.esc($label).'<input name="'.esc($name).'" type="'.esc($type).'" value="'.($type === 'password' ? '' : esc($value)).'"></label>'; }
function admin_select(string $name, string $label, array $options, string $selected = ''): void { echo '<label>'.esc($label).'<select name="'.esc($name).'">'; foreach ($options as $value => $text) echo '<option value="'.esc($value).'"'.((string)$value === $selected ? ' selected' : '').'>'.esc($text).'</option>'; echo '</select></label>'; }
function admin_check(string $name, string $label, bool $checked = false): void { echo '<label><input type="checkbox" name="'.esc($name).'"'.($checked ? ' checked' : '').'>'.esc($label).'</label>'; }
function admin_component_empty_state(string $title, string $text, string $href = '', string $action = ''): void { global $emptyStateCalls; $emptyStateCalls[] = compact('title', 'text', 'href', 'action'); echo '<div class="admin-component-empty"><h2>'.esc($title).'</h2><p>'.esc($text).'</p><a href="'.esc($href).'">'.esc($action).'</a></div>'; }
function catalog_terms(): array { return ['month' => 'Monthly', 'year' => 'Annual']; }
function gmoney(int $cents): string { return number_format($cents / 100, 2, '.', ''); }

require dirname(__DIR__).'/site/admin/views/catalog_variants.php';

variant_ok(provider_catalog_variant_status_presentation('draft') === ['label' => 'Draft · needs review', 'class' => 'warning'], 'Draft status must explain that review remains.');
variant_ok(provider_catalog_variant_status_presentation('retired') === ['label' => 'Retired', 'class' => ''], 'Retired status must remain explicit.');
variant_ok(provider_catalog_variant_status_presentation('unexpected') === ['label' => 'Review required', 'class' => 'warning'], 'Unknown states must fail closed into review guidance.');
variant_ok(provider_catalog_variant_next_step(['amount_cents' => null, 'status' => 'draft']) === 'Set the USD price and review the product details.', 'A missing price must not imply that other product details are missing.');
variant_ok(provider_catalog_variant_next_step(['amount_cents' => 12000, 'status' => 'draft']) === 'Review the product details before publishing its hosting offer.', 'A priced draft must still require product-detail review.');
variant_ok(provider_catalog_variant_next_step(['amount_cents' => null, 'status' => 'retired']) === 'This option is no longer available for a new hosting offer.', 'Retired status must take precedence even when price is not configured.');

$variantPreview = [
    'ready' => true,
    'selected_product' => ['id' => 17, 'revision' => 4, 'sku' => 'PLAN-MONTH', 'title' => 'Plan monthly', 'term' => 'month'],
    'origin_product' => ['id' => 17, 'sku' => 'PLAN-MONTH', 'title' => 'Shared <script>bad()</script>'],
    'review_sha256' => str_repeat('a', 64),
    'variants' => [
        ['product_id' => 17, 'title' => 'Shared monthly', 'sku' => 'PLAN-MONTH', 'term' => 'month', 'amount_cents' => null, 'media_id' => null, 'status' => 'draft'],
        ['product_id' => 18, 'title' => 'Shared annual', 'sku' => 'PLAN-YEAR', 'term' => 'year', 'amount_cents' => 12000, 'media_id' => null, 'status' => 'retired'],
    ],
];
$product = ['id' => 17];
$user = ['id' => 1];
$html = variant_render(fn() => provider_catalog_variant_admin_view($product, $user));
variant_ok(!str_contains($html, '<script>') && str_contains($html, 'Shared &lt;script&gt;bad()&lt;/script&gt;'), 'Catalog metadata must remain escaped in guidance and caption.');
variant_ok(str_contains($html, 'id="catalog-variant-guidance-17"') && str_contains($html, 'aria-describedby="catalog-variant-guidance-17"'), 'The billing-option table must reference its human-readable workflow guidance.');
variant_ok(str_contains($html, '<caption class="sr-only">Billing options for Shared &lt;script&gt;bad()&lt;/script&gt;</caption>'), 'The table must expose a plan-specific accessible caption.');
variant_ok(str_contains($html, 'class="table-wrap" role="region" aria-label="Billing options for Shared &lt;script&gt;bad()&lt;/script&gt;" tabindex="0"'), 'The narrow table must remain a named keyboard-scrollable region.');
variant_ok(substr_count($html, 'scope="col"') === 4, 'Every billing-option table header must declare column scope.');
variant_ok(substr_count($html, 'data-label="Product"') === 2 && substr_count($html, 'data-label="Service period"') === 2 && substr_count($html, 'data-label="Price"') === 2 && substr_count($html, 'data-label="Status and next step"') === 2, 'Every row must retain semantic cell-label hooks for all four columns.');
variant_ok(str_contains($html, 'Draft · needs review') && str_contains($html, 'class="status-badge warning"') && str_contains($html, '>Retired</span>'), 'Statuses must use understandable labels and existing badge styling.');
variant_ok(str_contains($html, 'Not configured') && str_contains($html, '$120.00 USD'), 'Existing exact price presentation must remain unchanged.');
variant_ok(str_contains($html, 'creating an option does not publish it or contact the provider'), 'The view must distinguish local draft creation from publication and provider activity.');
variant_ok(str_contains($html, 'Set the USD price and review the product details.') && str_contains($html, 'This option is no longer available for a new hosting offer.'), 'Each row must state only the next step supported by its preview fields.');
variant_ok(str_contains($html, 'href="/admin?view=catalog&amp;id=17"') && str_contains($html, 'href="/admin?view=catalog&amp;id=18"'), 'Existing product-review destinations must remain available.');
variant_ok(str_contains($html, '<details class="catalog-variant-create"><summary>Add a billing option</summary>'), 'The existing creation disclosure must remain available and closed on a fresh request.');

$variantPreview['variants'] = [];
$emptyStateCalls = [];
$empty = variant_render(fn() => provider_catalog_variant_admin_view($product, $user));
variant_ok(!str_contains($empty, '<table') && count($emptyStateCalls) === 1, 'An empty variant family must use one shared empty state instead of an empty table.');
variant_ok($emptyStateCalls[0] === ['title' => 'No billing options yet', 'text' => 'Reload this imported hosting plan before adding its first monthly or annual option.', 'href' => '/admin?view=catalog&id=17', 'action' => 'Reload product review'], 'The empty state must provide the exact safe recovery action.');
variant_ok(str_contains($empty, 'data-catalog-variant-create'), 'The empty state must not remove the safe add-option workflow.');

$variantUserAllowed = false;
variant_ok(variant_render(fn() => provider_catalog_variant_admin_view($product, $user)) === '', 'Users without staff management authority must see no billing-option controls.');
$variantUserAllowed = true;
$variantSupport = ['id' => 9];
variant_ok(variant_render(fn() => provider_catalog_variant_admin_view($product, $user)) === '', 'Support sessions must see no billing-option controls.');

echo json_encode(['passed' => true, 'checks' => $checks], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";

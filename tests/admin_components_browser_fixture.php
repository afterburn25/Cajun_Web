<?php
declare(strict_types=1);

define('CWP_BOOT', true);
function esc(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
require dirname(__DIR__) . '/site/includes/layout/admin_components.php';
$root = dirname(__DIR__);
$css = file_get_contents($root . '/site/assets/css/admin-components.css');
$js = file_get_contents($root . '/site/assets/js/admin-components.js');
if (!is_string($css) || !is_string($js)) throw new RuntimeException('Administration component assets are unavailable.');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Administration component fixture</title>
<style>
:root{color-scheme:dark}.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}*{box-sizing:border-box}body{margin:0;background:#070f1b;color:#dce6f1;font-family:Arial,sans-serif}.fixture{width:min(74rem,100%);margin:auto;padding:2rem}.fixture-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(16rem,1fr);gap:1.25rem}.fixture-card{min-width:0;padding:1.25rem;border:1px solid #57748f66;border-radius:.65rem;background:#0b1929}.fixture-heading{display:flex;align-items:center;gap:.4rem}.fixture-heading h1{margin:0}.btn{display:inline-flex;align-items:center;justify-content:center;min-height:2.6rem;padding:.65rem 1rem;border:1px solid #d0aa55;border-radius:.35rem;color:#f4d37c;text-decoration:none}.btn.gold{background:#e8be5c;color:#17202b}.btn.small{min-height:2.2rem}.outline{background:transparent}@media(max-width:760px){.fixture{padding:1rem}.fixture-grid{grid-template-columns:1fr}}
<?=$css?>
</style></head><body><main class="fixture">
<div class="fixture-grid"><section class="fixture-card"><div class="fixture-heading"><h1>Create software product</h1><?php admin_component_help('Create software product', 'Use one guided flow for editions, billing, licensing, and shared packages.', ['why'=>'This keeps related offerings together.','external'=>'A payment provider is required only for online purchases.']); ?></div>
<?php admin_component_wizard_steps(['Product', 'Pricing', 'Licensing', 'Packages', 'Review'], 2); ?>
<?php admin_component_error_summary('product-form', 'Review these fields', ['software_name'=>'Enter a software name.']); ?>
<form data-admin-unsaved-warning data-fixture-form="product">
<?php admin_component_input('product-form', 'software_name', 'Software name', 'Example product', 'text', ['required'=>true,'maxlength'=>120], 'Customers see this name.', 'Enter a software name.', ['summary'=>'Choose a clear customer-facing name.']); ?>
<?php admin_component_textarea('product-form', 'description', 'Description', 'A concise product description.', ['maxlength'=>1200], 'Explain who this software is for.'); ?>
<?php admin_component_select('product-form', 'visibility', 'Visibility', ['draft'=>'Private draft','published'=>'Visible to customers'], 'draft', [], 'Publishing does not enable payments.'); ?>
<?php admin_component_checkbox('product-form', 'trial_available', 'Offer a trial', false, '1', 'Trial duration and restrictions are configured in Licensing.'); ?>
<button class="btn gold" type="submit">Continue to Pricing</button><button class="btn outline" type="reset">Reset</button></form></section>
<aside class="fixture-card"><?php admin_component_error_summary('release-form', 'Review the release', ['software_name'=>'Enter a release display name.']); ?><form data-admin-unsaved-warning data-fixture-form="release"><?php admin_component_input('release-form', 'software_name', 'Release display name', 'Example release', 'text', ['required'=>true], 'This ordinary name is intentionally repeated in a separate scope.', 'Enter a release display name.'); ?></form><?php admin_component_context_panel('Product summary', 'The review step will show every edition and offering.', ['2 editions','One-time, monthly, and annual options','One shared installer']); ?><?php admin_component_notice('warning', 'No payments enabled', 'Pricing may be prepared without contacting a payment provider.'); ?></aside></div>
</main><script><?=$js?></script></body></html>

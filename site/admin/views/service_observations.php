<?php
declare(strict_types=1);
if(!defined('CWP_BOOT')){http_response_code(404);exit;}
require_once CWP_CODE_ROOT.'/app/providers/service_observations_views.php';
?>
<section data-service-observations-page aria-labelledby="service-observations-page-title">
<div class="admin-toolbar">
<div><span class="eyebrow">HOSTING EVIDENCE</span><h2 id="service-observations-page-title">Saved hosting observations</h2><p>Review assignment-scoped history sharing and retained provider reads without treating saved evidence as live service state.</p></div>
<div class="admin-page-actions"><a class="btn outline small" href="#service-observations">Review assignments ↓</a></div>
</div>
<?php service_observations_admin_render(); ?>
</section>

<?php
declare(strict_types=1);
if (!defined('CWP_BOOT')) { http_response_code(404); exit; }

if (pipeline_ready()) return;
?>
<div class="notice warning" data-pipeline-setup>
    <?=esc(pipeline_setup_message())?> You can still save notes and follow-up dates.
    <?php if (staff_can('staff.manage')): ?>
        <a href="<?=esc(admin_url('studio-upgrade'))?>">Review database updates</a>
    <?php endif; ?>
</div>

<?php
declare(strict_types=1);
/**
 * Dashboard › Waiz Cash (Learnify) / Hearn Cash (Hearnify) — Cash v2 (owner, 2026-11-19). Each page is a mount point;
 * assets/js/cash-admin.js renders it from api/cash-v2.php. Classic, re-runnable script (soft navigation).
 */
if (!function_exists('cashAdminPage')) {
    function cashAdminPage(string $app): void
    {
        $v = static fn(string $rel): int => (int) @filemtime(dirname(__DIR__, 2) . '/assets/' . $rel);
        ?>
<link rel="stylesheet" href="assets/css/cash-admin.css?v=<?= $v('css/cash-admin.css') ?>">
<div class="cx" id="cashAdmin" data-app="<?= dashEscape($app) ?>" data-api="<?= dashEscape(dashApiUrl('cash-v2.php')) ?>">
  <div class="cx-wait" role="status"><span class="cx-spin" aria-hidden="true"></span>Opening…</div>
</div>
<script src="assets/js/cash-admin.js?v=<?= $v('js/cash-admin.js') ?>"></script>
<?php
    }
}

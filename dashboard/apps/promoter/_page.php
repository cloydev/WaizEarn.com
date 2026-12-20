<?php
declare(strict_types=1);
/**
 * Dashboard › Promoters — the rebuilt manager (2026-11-19). Each page is a mount point; assets/js/promoter-admin.js
 * renders it from api/promoter.php. The script is classic and idempotent because the dashboard's soft navigation
 * runs page scripts again with Function().
 */
if (!function_exists('pmAdminPage')) {
    function pmAdminPage(string $page): void
    {
        $v = static fn(string $rel): int => (int) @filemtime(dirname(__DIR__, 2) . '/assets/' . $rel);
        ?>
<link rel="stylesheet" href="assets/css/promoter-admin.css?v=<?= $v('css/promoter-admin.css') ?>">
<div class="pma" id="pmAdmin" data-page="<?= dashEscape($page) ?>" data-api="<?= dashEscape(dashApiUrl('promoter.php')) ?>">
  <div class="pma-boot" role="status"><span class="pma-spin" aria-hidden="true"></span>Opening Promoters…</div>
</div>
<script src="assets/js/promoter-admin.js?v=<?= $v('js/promoter-admin.js') ?>"></script>
<?php
    }
}

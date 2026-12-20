<?php
declare(strict_types=1);
/**
 * Dashboard › Lorcove (2026-12-03). Each page is a mount point; assets/lorcove/lorcove-admin.js renders it from
 * api/lorcove.php. The script is classic and idempotent because the dashboard's soft navigation runs page scripts
 * again with Function(). Its icons come from one sprite, and its typeface is copied next to the stylesheet.
 */
if (!function_exists('lorcoveAdminPage')) {
    function lorcoveAdminPage(string $page): void
    {
        $v = static fn(string $rel): int => (int) @filemtime(dirname(__DIR__, 2) . '/assets/lorcove/' . $rel);
        ?>
<link rel="stylesheet" href="assets/lorcove/lorcove-admin.css?v=<?= $v('lorcove-admin.css') ?>">
<div data-lorcove-admin data-mode="adapter" data-page="<?= dashEscape($page) ?>" data-links="dashboard"
     data-api="<?= dashEscape(dashApiUrl('lorcove.php')) ?>" data-link-api="<?= dashEscape(dashApiUrl('lorcove-link.php')) ?>" data-csrf="<?= dashEscape(dashCsrfToken()) ?>"
     data-icons="assets/lorcove/icons-sprite.svg?v=<?= $v('icons-sprite.svg') ?>"
     data-logo="assets/lorcove/lorcove-light-96.webp?v=<?= $v('lorcove-light-96.webp') ?>"><p role="status">Opening Lorcove…</p></div>
<script src="assets/lorcove/lorcove-admin.js?v=<?= $v('lorcove-admin.js') ?>"></script>
<?php
    }
}

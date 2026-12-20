<?php
declare(strict_types=1);
/**
 * Company › Link Pages — Waiz Link Studio (2026-11-15).
 *
 * The page manager and the editor are one script (assets/js/link-studio.js + link-studio-editor.js); this file is the
 * mount point. The first open installs Link Studio if the public page has not done it yet (tables, starter templates,
 * the first published apps.waizearn.com page).
 */
require_once dirname(__DIR__, 2) . '/apps/lib/store.php';
$wlError = '';
try { wlInstall(); } catch (Throwable $e) { $wlError = 'Link Studio could not start: ' . $e->getMessage(); error_log('Link Studio page: ' . $e->getMessage()); }
$wlv = static fn(string $f): int => (int) @filemtime(dirname(__DIR__) . '/assets/' . $f);
?>
<link rel="stylesheet" href="assets/css/link-studio.css?v=<?= $wlv('css/link-studio.css') ?>">
<div id="wlStudio" class="ls" data-api="<?= dashEscape(dashApiUrl('link-studio.php')) ?>" aria-live="polite">
  <?php if ($wlError !== ''): ?>
    <div class="ls-empty"><h3>Link Studio is unavailable</h3><p><?= dashEscape($wlError) ?></p></div>
  <?php else: ?>
    <div class="ls-boot" role="status"><span class="ls-spin" aria-hidden="true"></span>Opening Link Studio…</div>
  <?php endif ?>
</div>
<?php if ($wlError === ''): ?>
<script src="assets/js/link-studio.js?v=<?= $wlv('js/link-studio.js') ?>"></script>
<script src="assets/js/link-studio-editor.js?v=<?= $wlv('js/link-studio-editor.js') ?>"></script>
<?php endif ?>

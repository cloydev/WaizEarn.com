<?php
/**
 * One user directory, mounted per app (2026-09-23, v2 2026-09-24).
 *
 *   $udApp = 'hearnify'; require __DIR__ . '/../partials/user-directory.php';
 *
 * Draws the header and the scope tabs (the same strip the Waiz Company
 * directory shows), then hands the page to UD.mount(), which builds the table,
 * the account sheet and the managed-account dialog. Every app gets the same
 * screen; what differs is only what that app's schema really has.
 * Backend: api/app-users.php → services/AppUserDirectoryService.php.
 */
require_once dirname(__DIR__) . '/services/AppUserDirectoryService.php';
$udApp = (string) ($udApp ?? 'learnify');
try {
    $udMeta = AppUserDirectoryService::meta($udApp);
} catch (Throwable $e) {
    echo '<div class="panel"><b>Unknown app.</b></div>';
    return;
}
$udRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
$udTabs = [
    'company-users'   => ['Waiz Company', '../images/waiz-logo-256.png'],
    'users'           => ['Learnify', '../learnify/images/learnify-logo-256.png'],
    'paldearn-users'  => ['PaldEarn', '../learnify/images/icons/paldearn.png?v=20261021'],
    'hearnify-users'  => ['Hearnify', '../hearnify/images/hearnify-logo.ico'],
    'promoters-members' => ['Promoters', '../promoters/promoters_logo_96.png'],
    'tracearn-users'  => ['Tracearn', '../tracearn/assets/logo.webp'],
];
$udCurrent = ['learnify' => 'users', 'paldearn' => 'paldearn-users', 'hearnify' => 'hearnify-users', 'tracearn' => 'tracearn-users'][$udApp] ?? 'users';
$udKit = dirname(__DIR__) . '/assets/js/ud-kit.js';
$udCm  = dirname(__DIR__) . '/assets/js/cm-kit.js';
$udFeatures = array_filter([
    'balance' => true, 'withdraw' => $udMeta['features']['withdraw'], 'auto bot' => $udMeta['features']['autobot'],
    'message' => true, 'status' => (bool) $udMeta['features']['status'], 'password' => $udMeta['features']['password'],
]);
?>
<nav class="user-scope-tabs" aria-label="Application user directories">
  <?php foreach ($udTabs as $route => [$label, $logo]): ?>
    <a class="<?= $udCurrent === $route ? 'active' : '' ?>" href="?page=<?= dashEscape($route) ?>"><img src="<?= dashEscape($logo) ?>" alt=""><?= dashEscape($label) ?></a>
  <?php endforeach ?>
</nav>

<div class="users-page-head">
  <div><span class="hero-kicker"><?= dashEscape($udMeta['kicker']) ?></span><h2>Users</h2>
    <p>Every <?= dashEscape($udMeta['label']) ?> account — search, open, and act. Each change goes through the app's own audited path.</p></div>
  <div class="directory-app-mark"><img src="<?= dashEscape($udMeta['logo']) ?>" alt=""><span><b><?= dashEscape($udMeta['label']) ?></b><small><?= $udApp==='tracearn' ? 'Local demo' : ($udMeta['auth'] === 'telegram' ? 'Telegram sign-in' : 'Username &amp; password') ?> · <?= dashEscape(implode(' · ', array_keys($udFeatures))) ?></small></span></div>
</div>

<section id="udHost"></section>

<script src="<?= dashEscape($udRoot) ?>/dashboard/assets/js/cm-kit.js?v=<?= (int) @filemtime($udCm) ?>"></script>
<script src="<?= dashEscape($udRoot) ?>/dashboard/assets/js/ud-kit.js?v=<?= (int) @filemtime($udKit) ?>"></script>
<script>
(() => {
  if (!window.CM || !window.UD) return;
  CM.configure({ root: <?= json_encode($udRoot) ?> });
  window.UD_VIEW = UD.mount(document.getElementById('udHost'), {
    app: <?= json_encode($udApp) ?>,
    csrf: <?= json_encode(dashCsrfToken()) ?>,
    api: <?= json_encode(dashApiUrl('app-users.php')) ?>,
    dummyApi: <?= json_encode(dashApiUrl('dummy-users.php')) ?>,
    broadcastsApi: <?= json_encode(dashApiUrl('broadcasts.php')) ?>,
    hfApi: <?= json_encode($udApp === 'hearnify' ? dashApiUrl('hearnify/users.php') : null) ?>,
    // ?page=hearnify-users&open=42 lands on that account's sheet.
    openId: <?= (int) ($_GET['open'] ?? 0) ?>, openTab: <?= json_encode(preg_replace('/[^a-z]/', '', (string) ($_GET['tab'] ?? ''))) ?>,
  });
})();
</script>

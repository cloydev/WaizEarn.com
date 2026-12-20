<?php
/**
 * The Announcements workspace header and tab bar (every tab renders it).
 * Icon tabs in the Commands design language; the active tab follows $route.
 * Also loads cm-kit.js — the shared UI kit every tab's modals use — once,
 * before the page's own script.
 */
$annTabs = [
    'announcements'             => ['Overview', 'grid'],
    'announcement-broadcasts'   => ['Bot Broadcast', 'megaphone'],
    'announcement-email'        => ['Email', 'mail'],
    'telegram-announcements'    => ['Telegram posts', 'send'],
    'announcement-schedules'    => ['Scheduled', 'calendar'],
    'announcement-destinations' => ['Groups & channels', 'channel'],
    'announcement-share'        => ['Share previews', 'share'],
    'announcement-popup'        => ['Popup canvas', 'palette'],
    'announcement-content'      => ['In-app content', 'cube'],
];
$annIcons = [
    'grid' => '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
    'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15 8.5a4 4 0 0 1 0 7M18 6a7.5 7.5 0 0 1 0 12"/>',
    'send' => '<path d="M21 3 10.5 13.5"/><path d="M21 3l-6.5 18-4-7.5L3 9.5z"/>',
    'mail' => '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m3.8 6.8 8.2 6.2 8.2-6.2"/>',
    'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
    'channel' => '<path d="M4 10v4M8 7v10M12 4v16M16 7v10M20 10v4"/>',
    'share' => '<circle cx="18" cy="5.5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/><path d="M8.2 10.8l7.6-4.1M8.2 13.2l7.6 4.1"/>',
    'palette' => '<path d="M12 3a9 9 0 1 0 0 18c1.4 0 2-1 2-2 0-1.5-1.5-1.8-1.5-3.2 0-1.1.9-1.8 2-1.8h2.2A4.3 4.3 0 0 0 21 9.8C21 6 17 3 12 3Z"/><circle cx="7.5" cy="11" r="1.1"/><circle cx="10" cy="7" r="1.1"/><circle cx="14.5" cy="7" r="1.1"/>',
    'cube' => '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9Z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
];
$annRoute = $route ?? 'announcements';
$annRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
$annKit = __DIR__ . '/../assets/js/cm-kit.js';
?>
<div class="announcement-head cm-head">
  <div>
    <span class="hero-kicker">COMPANY ENGAGEMENT</span>
    <h2>Announcements</h2>
    <p>Subscriber messages, channel posts, sharing and in-app content — one workspace.</p>
  </div>
</div>
<nav class="cm-annt" aria-label="Announcement management">
  <?php foreach ($annTabs as $tabRoute => [$label, $icon]): ?>
    <a class="<?= $annRoute === $tabRoute ? 'active' : '' ?>" href="?page=<?= dashEscape($tabRoute) ?>"<?= $annRoute === $tabRoute ? ' aria-current="page"' : '' ?>>
      <svg class="cm-i" viewBox="0 0 24 24" aria-hidden="true"><?= $annIcons[$icon] ?></svg><span><?= dashEscape($label) ?></span></a>
  <?php endforeach ?>
</nav>
<script src="<?= dashEscape($annRoot) ?>/dashboard/assets/js/cm-kit.js?v=<?= (int) @filemtime($annKit) ?>"></script>
<script>window.CM && CM.configure({ root: <?= json_encode($annRoot) ?> });</script>
<?php
// Can this server draw the live ranking pictures (2026-11-29)? The media pickers say so under their Live buttons.
require_once dirname(__DIR__, 2) . '/shared/rank-images.php';
$annDraw = wzriEngine();
?>
<script>window.WAIZ_LIVE_ENGINE = <?= json_encode(['ok' => (bool) $annDraw['ok'], 'why' => (string) ($annDraw['why'] ?? ''),
    // The editors show the real ranking pictures (api/live-pictures.php), not a stand-in card.
    'api' => dashApiUrl('live-pictures.php'), 'csrf' => dashCsrfToken()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>

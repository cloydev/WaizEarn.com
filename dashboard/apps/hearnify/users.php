<?php
/**
 * Hearnify listeners — the shared directory (2026-09-23, v2 2026-09-24).
 *
 * Replaces a raw list of the newest 100 with no search and no pager. What is
 * Hearnify's own — pending Hearn Cash payout review and the streak balance — is
 * the sheet's "Hearn Cash" tab, still
 * driven by api/hearnify/users.php so HearnCashService and StreakService stay
 * the only things that move a payout or a streak. The Auto Bot tab drives
 * Hearnify's AutobotService (Pulse Solo · Pulse Friends).
 */
if (!hfHasDatabase()): ?>
  <div class="module-head"><div><h2>Hearnify users</h2></div><span class="badge watch">DATABASE REQUIRED</span></div>
  <div class="panel empty"><b>Database setup required</b>Listener records load from the Hearnify database.</div>
<?php return; endif;

$udApp = 'hearnify';
require dirname(__DIR__, 2) . '/partials/user-directory.php';

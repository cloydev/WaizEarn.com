<?php
/**
 * Tracearn players — the shared directory (2026-09-23).
 *
 * Replaces the inline-row editor. Balance changes still go through
 * TracearnAdminService, which ledgers and logs them; nothing here writes a
 * balance by hand.
 */
if(!function_exists('dashAuthenticated')||!dashAuthenticated()||!isMainAdmin()){http_response_code(403);return;}
if(($_GET['scope']??'')==='players'){require __DIR__.'/district.php';return;}
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Players</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

?>
<nav class="user-scope-tabs" aria-label="Tracearn demo tools">
 <a href="?page=tracearn-users&amp;scope=players">Open game accounts ↗</a>
 <a href="?page=tracearn-control">Create or open demo player</a>
 <a href="?page=tracearn-economy">Wallet ledger</a>
 <a href="?page=tracearn-withdrawals">Review requests</a>
 <a href="?page=demo-center">Demo Center</a>
</nav>
<?php
$udApp = 'tracearn';
require dirname(__DIR__, 2) . '/partials/user-directory.php';

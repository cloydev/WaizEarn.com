<?php
/**
 * Fraud and security — spec §50.
 *
 * "Do not instantly ban on one weak signal." Every rejected trace lands here as
 * a low-severity event; the operator reads the pattern and decides. Restricting
 * earning while leaving gameplay intact is the middle option §50 asks for, and
 * it is why EconomyService refuses to mint for a non-active account while the
 * rest of the game carries on working.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Security</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$events     = TracearnAdminService::security(80);
$byKind     = \Tracearn\DB::all("SELECT kind, COUNT(*) c FROM tr_security_events WHERE created_at>=NOW()-INTERVAL 7 DAY GROUP BY kind ORDER BY c DESC");
$restricted = (int) (\Tracearn\DB::one("SELECT COUNT(*) c FROM tr_users WHERE status<>'active'")['c'] ?? 0);
$rejected   = (int) (\Tracearn\DB::one("SELECT COUNT(*) c FROM tr_route_results WHERE valid=0 AND created_at>=NOW()-INTERVAL 1 DAY")['c'] ?? 0);
$total7     = 0;
foreach ($byKind as $k) $total7 += (int) $k['c'];
?>
<div class="module-head">
  <div><h2>Security</h2><p>Signals, not verdicts. One rejected trace is noise; a pattern is worth acting on.</p></div>
  <span class="badge <?= $restricted ? 'watch' : 'safe' ?>"><?= $restricted ?> RESTRICTED</span>
</div>

<div class="metric-grid">
  <div class="metric"><span>Rejected traces (24h)</span><strong><?= number_format($rejected) ?></strong><small>failed server validation</small></div>
  <div class="metric"><span>Events (7 days)</span><strong><?= number_format($total7) ?></strong><small>all signal kinds</small></div>
  <div class="metric"><span>Restricted accounts</span><strong><?= number_format($restricted) ?></strong><small>not fully active</small></div>
  <div class="metric"><span>Top signal</span><strong><?= dashEscape((string) ($byKind[0]['kind'] ?? '—')) ?></strong><small><?= number_format((int) ($byKind[0]['c'] ?? 0)) ?> in 7 days</small></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>What each status means</h3>
  <div class="setting-list">
    <div class="setting"><span><b>Active</b><small>Plays and earns normally</small></span><span class="badge safe">DEFAULT</span></div>
    <div class="setting"><span><b>Restricted</b><small>Plays, keeps XP and progress, but mints no points — the middle option for a weak signal</small></span><span class="badge watch">EARNING OFF</span></div>
    <div class="setting"><span><b>Suspended</b><small>No access at all — for a confirmed pattern only</small></span><span class="badge danger">NO ACCESS</span></div>
  </div>
  <p style="font-size:11.5px;color:var(--muted);margin:10px 0 0">Change a status on the <b>Players</b> page.</p>
</div>

<div class="table-wrap" style="margin-top:12px"><table>
  <thead><tr><th>When</th><th>Player</th><th>Signal</th><th>Detail</th><th>Severity</th></tr></thead>
  <tbody>
  <?php if (!$events): ?>
    <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:24px">No security events recorded.</td></tr>
  <?php endif ?>
  <?php foreach ($events as $e): ?>
    <tr>
      <td><small><?= dashEscape((string) $e['created_at']) ?></small></td>
      <td><?= $e['user_id'] ? '#' . (int) $e['user_id'] : '—' ?></td>
      <td><b><?= dashEscape((string) $e['kind']) ?></b></td>
      <td><small><?= dashEscape(mb_substr((string) $e['detail'], 0, 130)) ?></small></td>
      <td><span class="status <?= $e['severity'] === 'high' ? 'cancelled' : ($e['severity'] === 'medium' ? 'pending' : 'sent') ?>"><?= dashEscape((string) $e['severity']) ?></span></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>

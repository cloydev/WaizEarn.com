<?php
/**
 * Referrals — spec §25.
 *
 * The number that matters is not "how many signups" but "how many QUALIFIED",
 * because §25 defines a friend as qualified only after they have actually
 * played. The gap between the two columns is the fraud surface: a referrer with
 * forty invites and no qualifications is farming links, and one whose invites
 * all qualified within minutes of each other is worth a look on Security.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Referrals</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$needRoutes = (int) \Tracearn\Settings::get('referral_routes');
$needLevel  = (int) \Tracearn\Settings::get('referral_level');

$total     = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_referrals')['c'] ?? 0);
$qualified = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_referrals WHERE qualified_at IS NOT NULL')['c'] ?? 0);
$referrers = (int) (\Tracearn\DB::one('SELECT COUNT(DISTINCT referrer_id) c FROM tr_referrals')['c'] ?? 0);
$rate      = $total > 0 ? round($qualified / $total * 100, 1) : 0.0;

$top = \Tracearn\DB::all(
    "SELECT u.id, u.username, u.total_routes,
            COUNT(*) AS invited,
            SUM(CASE WHEN r.qualified_at IS NOT NULL THEN 1 ELSE 0 END) AS qualified
       FROM tr_referrals r JOIN tr_users u ON u.id = r.referrer_id
      GROUP BY u.id, u.username, u.total_routes
      ORDER BY qualified DESC, invited DESC LIMIT 30"
);

$recent = \Tracearn\DB::all(
    "SELECT r.created_at, r.qualified_at,
            a.username AS referrer, b.username AS invitee,
            b.total_routes, b.level, b.status
       FROM tr_referrals r
       JOIN tr_users a ON a.id = r.referrer_id
       JOIN tr_users b ON b.id = r.invitee_id
      ORDER BY r.id DESC LIMIT 40"
);
?>
<div class="module-head">
  <div><h2>Referrals</h2><p>A friend counts only after they have played — <?= number_format($needRoutes) ?> valid routes and level <?= $needLevel ?>.</p></div>
  <span class="badge <?= $rate >= 25 ? 'safe' : ($total ? 'watch' : '') ?>"><?= $rate ?>% QUALIFY</span>
</div>

<div class="metric-grid">
  <div class="metric"><span>Invites recorded</span><strong><?= number_format($total) ?></strong><small>accounts created through a link</small></div>
  <div class="metric"><span>Qualified</span><strong><?= number_format($qualified) ?></strong><small>played enough to count</small></div>
  <div class="metric"><span>Referrers</span><strong><?= number_format($referrers) ?></strong><small>with at least one invite</small></div>
  <div class="metric"><span>Qualify rate</span><strong><?= $rate ?>%</strong><small>a very low rate suggests farming</small></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Top referrers</h3>
  <?php if (!$top): ?>
    <p style="font-size:11.5px;color:var(--muted);margin:0">No referrals yet.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Player</th><th style="text-align:right">Invited</th><th style="text-align:right">Qualified</th><th style="text-align:right">Rate</th><th style="text-align:right">Own routes</th></tr></thead>
      <tbody>
      <?php foreach ($top as $t):
          $inv = (int) $t['invited']; $q = (int) $t['qualified'];
          $r = $inv > 0 ? round($q / $inv * 100) : 0;
      ?>
        <tr>
          <td><b><?= dashEscape((string) $t['username']) ?></b></td>
          <td style="text-align:right"><?= number_format($inv) ?></td>
          <td style="text-align:right"><?= number_format($q) ?></td>
          <td style="text-align:right"><span class="badge <?= $r >= 25 ? 'safe' : 'watch' ?>"><?= $r ?>%</span></td>
          <td style="text-align:right"><?= number_format((int) $t['total_routes']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Recent invites</h3>
  <?php if (!$recent): ?>
    <p style="font-size:11.5px;color:var(--muted);margin:0">Nothing yet.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Invitee</th><th>Referrer</th><th>Progress</th><th>Status</th><th>Joined</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $r): ?>
        <tr>
          <td><b><?= dashEscape((string) $r['invitee']) ?></b></td>
          <td><?= dashEscape((string) $r['referrer']) ?></td>
          <td><?= number_format((int) $r['total_routes']) ?> routes &middot; LV <?= (int) $r['level'] ?></td>
          <td><span class="badge <?= $r['qualified_at'] ? 'safe' : 'watch' ?>"><?= $r['qualified_at'] ? 'qualified' : 'pending' ?></span></td>
          <td><small><?= dashEscape((string) $r['created_at']) ?></small></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

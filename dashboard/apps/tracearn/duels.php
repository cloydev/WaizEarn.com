<?php
/**
 * Trace Duels — spec §24, §26.
 *
 * A duel costs the operator nothing: no prize, no payout, no ledger entry. It
 * exists so two people trace the same route, and the only thing worth watching
 * here is whether that is actually happening — an open duel nobody joins is a
 * feature nobody is using, and a duel where both players fail is a route that is
 * too hard for the tier it was generated at.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Duels</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$rows = \Tracearn\DB::all(
    "SELECT d.id, d.code, d.mode, d.created_at, d.expires_at,
            o.username AS owner_name, p.username AS opp_name,
            (SELECT COUNT(*) FROM tr_duel_players x WHERE x.duel_id = d.id) AS seats,
            (SELECT COUNT(*) FROM tr_duel_players x WHERE x.duel_id = d.id AND x.finished_at IS NOT NULL) AS finished
       FROM tr_duels d
       LEFT JOIN tr_users o ON o.id = d.owner_id
       LEFT JOIN tr_users p ON p.id = d.opponent_id
      ORDER BY d.id DESC LIMIT 60"
);

$total    = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_duels')['c'] ?? 0);
$open     = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_duels WHERE opponent_id IS NULL AND expires_at > NOW()')['c'] ?? 0);
$complete = (int) (\Tracearn\DB::one(
    "SELECT COUNT(*) c FROM tr_duels d
      WHERE (SELECT COUNT(*) FROM tr_duel_players x WHERE x.duel_id=d.id AND x.finished_at IS NOT NULL) >= 2")['c'] ?? 0);
$players  = (int) (\Tracearn\DB::one('SELECT COUNT(DISTINCT user_id) c FROM tr_duel_players')['c'] ?? 0);

// §26 sits next to this: the same "are people playing together" question.
$teams    = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_teams')['c'] ?? 0);
$members  = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_team_members')['c'] ?? 0);
$board    = \Tracearn\TeamTrailService::board(10);
?>
<div class="module-head">
  <div><h2>Duels &amp; teams</h2><p>Both are social, and both are free: nothing on this page can pay a player.</p></div>
  <span class="badge safe">NO LIABILITY</span>
</div>

<div class="metric-grid">
  <div class="metric"><span>Duels created</span><strong><?= number_format($total) ?></strong><small><?= number_format($open) ?> waiting for an opponent</small></div>
  <div class="metric"><span>Completed</span><strong><?= number_format($complete) ?></strong><small>both players traced</small></div>
  <div class="metric"><span>Duel players</span><strong><?= number_format($players) ?></strong><small>distinct accounts</small></div>
  <div class="metric"><span>Teams</span><strong><?= number_format($teams) ?></strong><small><?= number_format($members) ?> members</small></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Recent duels</h3>
  <?php if (!$rows): ?>
    <p style="font-size:11.5px;color:var(--muted);margin:0">No duels yet.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>Code</th><th>Mode</th><th>Owner</th><th>Opponent</th><th>Progress</th><th>Expires</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $seats = (int) $r['seats']; $done = (int) $r['finished'];
          $state = $done >= 2 ? 'safe' : (($r['opp_name'] ?? null) ? 'watch' : '');
      ?>
        <tr>
          <td><b style="letter-spacing:.12em"><?= dashEscape((string) $r['code']) ?></b></td>
          <td><?= dashEscape((string) $r['mode']) ?></td>
          <td><?= dashEscape((string) ($r['owner_name'] ?? '—')) ?></td>
          <td><?= dashEscape((string) ($r['opp_name'] ?? 'open seat')) ?></td>
          <td><span class="badge <?= $state ?>"><?= $done ?> / <?= max(2, $seats) ?> traced</span></td>
          <td><small><?= dashEscape((string) $r['expires_at']) ?></small></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Team Trail — this week</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    Totals are summed from the weekly table, so a member who joins on Thursday brings their whole
    week with them. Budgets are configured on <b>Daily &amp; Season</b>.
  </p>
  <?php if (!$board['teams']): ?>
    <p style="font-size:11.5px;color:var(--muted);margin:0">No teams have traced this week.</p>
  <?php else: ?>
  <div class="table-wrap">
    <table class="data">
      <thead><tr><th>#</th><th>Team</th><th>Members</th><th style="text-align:right">Routes</th><th style="text-align:right">Progress</th></tr></thead>
      <tbody>
      <?php foreach ($board['teams'] as $t): ?>
        <tr><td><?= (int) $t['rank'] ?></td><td><b><?= dashEscape((string) $t['name']) ?></b></td>
            <td><?= (int) $t['members'] ?></td>
            <td style="text-align:right"><?= number_format((int) $t['routes']) ?></td>
            <td style="text-align:right"><?= (int) $t['percent'] ?>%</td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

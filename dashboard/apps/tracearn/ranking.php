<?php
/**
 * Weekly ranking — spec §22, §23.
 *
 * The prize table is FIXED, so the maximum weekly cost is simply its sum. That
 * is the number an operator needs before a week starts, and a percentage-based
 * prize pool could never provide it.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Ranking</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$week    = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['w'] ?? '')) ? (string) $_GET['w'] : \Tracearn\DB::week();
$board   = \Tracearn\RankingService::board($week);
$maxPts  = \Tracearn\RankingService::maxLiability();
$perPeso = max(1, (int) \Tracearn\Settings::get('points_per_peso'));
$current = $week === \Tracearn\DB::week();
$settled = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_rank_snapshots WHERE week=?', [$week])['c'] ?? 0);
?>
<div class="module-head">
  <div><h2>Weekly ranking</h2><p>Ordered by valid routes — never by balance, so spending cannot buy a position.</p></div>
  <span class="badge <?= $current ? 'watch' : ($settled ? 'safe' : 'watch') ?>">
    <?= $current ? 'WEEK RUNNING' : ($settled ? 'SETTLED' : 'NOT SETTLED') ?></span>
</div>

<?php if (\Tracearn\RoomService::enabled()): ?>
<div class="panel" style="margin:0 0 10px"><p style="font-size:12px;margin:0"><b>Trace Rooms are the paid weekly ranking.</b> This flat board is a view of the week and pays nothing while Rooms are on — see <a href="?page=tracearn-rooms">Rooms</a>.</p></div>
<?php endif ?>
<div class="metric-grid">
  <div class="metric"><span>Week starting</span><strong><?= dashEscape($week) ?></strong><small>Asia/Manila, Monday 00:00</small></div>
  <div class="metric"><span>Ranked players</span><strong><?= count($board) ?></strong><small>with at least one route</small></div>
  <div class="metric"><span>Max weekly liability</span><strong><?= number_format($maxPts) ?></strong><small>₱<?= number_format($maxPts / $perPeso, 2) ?> ceiling</small></div>
  <div class="metric"><span>Paid rows</span><strong><?= number_format($settled) ?></strong><small>snapshot entries</small></div>
</div>

<form method="get" style="display:flex;gap:8px;margin:12px 0">
  <input type="hidden" name="page" value="tracearn-ranking">
  <input name="w" value="<?= dashEscape($week) ?>" placeholder="YYYY-MM-DD (a Monday)" style="flex:1">
  <button class="btn" type="submit">View week</button>
  <?php if (!$current): ?>
    <button class="btn primary" type="button" id="settleBtn" data-week="<?= dashEscape($week) ?>">Settle &amp; pay</button>
  <?php endif ?>
</form>

<div class="table-wrap"><table>
  <thead><tr><th>#</th><th>Player</th><th>Routes</th><th>Perfect</th><th>Accuracy</th><th>Prize</th></tr></thead>
  <tbody>
  <?php if (!$board): ?>
    <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:24px">No routes recorded for this week.</td></tr>
  <?php endif ?>
  <?php foreach ($board as $r): ?>
    <tr>
      <td><b><?= (int) $r['rank'] ?></b></td>
      <td><?= dashEscape((string) $r['username']) ?></td>
      <td><b><?= number_format((int) $r['routes']) ?></b></td>
      <td><?= number_format((int) $r['perfects']) ?></td>
      <td><?= $r['accuracy'] ?>%</td>
      <td><?= $r['reward'] ? '<b>' . number_format((int) $r['reward']) . '</b>' : '—' ?></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table></div>

<script>
const settle = document.getElementById('settleBtn');
if (settle) settle.onclick = () => WaizUX.run({
  button: settle,
  confirm: { title: 'Settle this week?', body: 'Pays the fixed prize table to the standings above. Running it twice pays nobody twice.' },
  task: () => WaizUX.request('api/tracearn.php', { action: 'rank_settle', week: settle.dataset.week }),
  done: () => WaizUX.refresh(),
});
</script>

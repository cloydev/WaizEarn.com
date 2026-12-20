<?php
/**
 * Economy Control Centre — spec §45, plus the reward simulator from §46.
 *
 * §45 is emphatic that this is OPERATOR INFORMATION. Nothing on this page
 * changes a live reward on its own; the ratio is here to be read before a human
 * decides, never to act by itself.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
$e = TracearnAdminService::economy();
if (empty($e['ok'])): ?>
  <div class="module-head"><div><h2>Economy</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;
$s = $e['settings'];
?>
<div class="module-head">
  <div><h2>Economy control centre</h2><p>What is being minted, what is owed, and the ceiling on every configured payout.</p></div>
  <?php /* The ratio is the headline the operator actually needs. */ ?>
  <span class="badge <?= $e['ratio'] === null ? 'watch' : ($e['ratio'] <= 40 ? 'safe' : ($e['ratio'] <= 70 ? 'watch' : 'danger')) ?>">
    <?= $e['ratio'] === null ? 'REVENUE NOT SET' : 'RATIO ' . $e['ratio'] . '%' ?>
  </span>
</div>

<div class="metric-grid">
  <div class="metric"><span>Points created today</span><strong><?= number_format($e['points_today']) ?></strong><small>₱<?= number_format($e['today_php'], 2) ?> minted</small></div>
  <div class="metric"><span>Total liability</span><strong>₱<?= number_format($e['liability_php'], 2) ?></strong><small>all outstanding balances</small></div>
  <div class="metric"><span>Trace Cash outstanding</span><strong><?= number_format($e['cash_total'], 2) ?></strong><small><?= number_format($e['cash_held'], 2) ?> held in journeys</small></div>
  <div class="metric"><span>Pending withdrawals</span><strong>₱<?= number_format($e['pending_php'], 2) ?></strong><small>₱<?= number_format($e['paid_php'], 2) ?> paid to date</small></div>
  <div class="metric"><span>Daily cap per player</span><strong><?= number_format($e['daily_cap']) ?></strong><small>₱<?= number_format($e['daily_cap_php'], 2) ?> max each, per day</small></div>
  <div class="metric"><span>Max weekly ranking</span><strong><?= number_format($e['rank_max_points']) ?></strong><small>₱<?= number_format($e['rank_max_php'], 2) ?> ceiling</small></div>
  <div class="metric"><span>Max weekly season</span><strong><?= number_format($e['season_max_cash']) ?></strong><small>Trace Cash per player</small></div>
  <div class="metric"><span>Estimated revenue</span><strong>₱<?= number_format($e['revenue'], 2) ?></strong><small>daily, entered in Settings</small></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Reward liability ratio</h3>
  <p style="font-size:11.5px;color:var(--muted);line-height:1.6;margin:0 0 10px">
    Rewards minted today as a share of the daily revenue you have entered.
    <?php if ($e['ratio'] === null): ?>
      Set <b>Estimated daily revenue</b> in Settings to switch this on.
    <?php else: ?>
      Today: <b>₱<?= number_format($e['today_php'], 2) ?></b> minted against <b>₱<?= number_format($e['revenue'], 2) ?></b> revenue.
    <?php endif ?>
    This figure never changes a reward by itself — it is here so the decision stays yours.
  </p>
  <?php if ($e['ratio'] !== null): ?>
    <div class="goal-bar" style="height:8px;border-radius:99px;background:var(--surface-2);overflow:hidden">
      <i style="display:block;height:100%;width:<?= min(100, (float) $e['ratio']) ?>%;background:<?= $e['ratio'] <= 40 ? 'var(--good,#22c55e)' : ($e['ratio'] <= 70 ? '#f59e0b' : '#ef4444') ?>"></i>
    </div>
  <?php endif ?>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Reward simulator</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 10px">
    Before changing the route-meter reward, see the most it can cost in one day.
    The daily cap bounds each player, so this is a true ceiling — not a forecast.
  </p>
  <div class="form-row" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end">
    <label style="flex:1;min-width:120px"><span>Meter reward (points)</span>
      <input type="number" id="simReward" min="0" max="100000" value="<?= (int) $s['route_meter_reward'] ?>"></label>
    <label style="flex:1;min-width:120px"><span>Assumed DAU</span>
      <input type="number" id="simDau" min="1" max="1000000" value="<?= (int) $s['simulator_dau'] ?>"></label>
    <button class="btn" id="simRun" type="button">Simulate</button>
  </div>
  <div id="simOut" style="margin-top:10px;font-size:12px"></div>
</div>

<script>
document.getElementById('simRun').onclick = () => WaizUX.run({
  button: document.getElementById('simRun'),
  task: () => WaizUX.request('api/tracearn.php', {
    action: 'simulate',
    reward: Number(document.getElementById('simReward').value || 0),
    dau: Number(document.getElementById('simDau').value || 0),
  }),
  done: res => {
    const r = res.result;
    const tone = r.level === 'LOW' ? 'safe' : (r.level === 'MEDIUM' ? 'watch' : 'danger');
    document.getElementById('simOut').innerHTML =
      `<span class="badge ${tone}">${r.level}</span> &nbsp;
       <b>${r.dau.toLocaleString()}</b> players ×
       <b>${r.claims_per_user}</b> claims ×
       <b>${r.reward}</b> points =
       up to <b>₱${r.php.toLocaleString(undefined,{minimumFractionDigits:2})}</b> per day
       <small style="color:var(--muted)"> (safe threshold ₱${r.safe.toLocaleString()})</small>`;
  },
});
</script>

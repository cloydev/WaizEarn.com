<?php
/**
 * Rewards management — every value Tracearn can pay, in one place.
 *
 * §42: economic constants live in tr_settings, never scattered through PHP.
 * This page is the operator's view of that table, grouped by the loop each
 * value belongs to so a change is made in context rather than in a wall of
 * inputs.
 *
 * Saving is admin-only and audited (§73). Every field is validated again on the
 * server by Settings::save() — the constraints below are a courtesy, not the
 * enforcement.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Rewards</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$s = \Tracearn\Settings::all();
$perPeso = max(1, (int) $s['points_per_peso']);

/** One numeric field. */
function trField(string $key, string $label, string $note, $value, array $attr = []): void {
    $a = '';
    foreach ($attr as $k => $v) $a .= ' ' . $k . '="' . dashEscape((string) $v) . '"';
    echo '<label class="setting" style="display:flex;align-items:center;gap:10px">'
       . '<span style="flex:1"><b>' . dashEscape($label) . '</b><small>' . dashEscape($note) . '</small></span>'
       . '<input type="number" data-tr-setting="' . dashEscape($key) . '" value="' . dashEscape((string) $value) . '"'
       . $a . ' style="width:120px;text-align:right"></label>';
}
?>
<div class="module-head">
  <div><h2>Tracearn rewards</h2><p>Every amount the app can pay. One table, one save, fully audited.</p></div>
  <span class="badge safe"><?= number_format($perPeso) ?> PTS = ₱1</span>
</div>

<div class="panel">
  <h3>Small loop — the route meter</h3>
  <div class="setting-list">
    <?php
    trField('route_meter_target', 'Routes per claim', 'How many valid routes fill the meter', $s['route_meter_target'], ['min'=>1,'max'=>200]);
    trField('route_meter_reward', 'Claim reward (points)', 'Paid after the rewarded ad — ₱' . number_format($s['route_meter_reward'] / $perPeso, 4) . ' each', $s['route_meter_reward'], ['min'=>0,'max'=>100000]);
    trField('route_xp', 'XP per valid route', 'Progression only — never money', $s['route_xp'], ['min'=>0,'max'=>10000]);
    ?>
  </div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Daily and weekly</h3>
  <div class="setting-list">
    <?php
    trField('daily_routes_target', 'Daily Trail routes', 'Routes to complete the Daily Trail', $s['daily_routes_target'], ['min'=>1,'max'=>1000]);
    trField('daily_xp', 'Daily Trail XP', 'Reward for the Daily Trail — §18 keeps this non-monetary', $s['daily_xp'], ['min'=>0,'max'=>100000]);
    trField('weekly_routes_target', 'Weekly routes', 'Routes required for the Weekly Trail', $s['weekly_routes_target'], ['min'=>1,'max'=>100000]);
    trField('weekly_days', 'Weekly active days', 'Distinct days that must have a route', $s['weekly_days'], ['min'=>1,'max'=>7]);
    trField('weekly_perfect', 'Weekly perfect routes', 'Perfect routes required', $s['weekly_perfect'], ['min'=>0,'max'=>100000]);
    trField('weekly_claims', 'Weekly reward claims', 'Meter claims required', $s['weekly_claims'], ['min'=>0,'max'=>10000]);
    trField('weekly_cash', 'Weekly reward (Trace Cash)', 'Paid once per player per completed week', $s['weekly_cash'], ['min'=>0,'max'=>1000000]);
    ?>
  </div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Master Route journey</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 10px">
    Every one of these is shown to the player in full <b>before</b> they start and their balance is held (§17).
    Changing them does not alter a journey already running — each journey freezes its own configuration at start.
  </p>
  <div class="setting-list">
    <?php
    trField('journey_cash_target', 'Trace Cash to start', 'Held in escrow, refundable in full', $s['journey_cash_target'], ['min'=>1,'max'=>10000000]);
    trField('cash_points_rate', 'Points per Trace Cash', 'Journey payout = held cash × this', $s['cash_points_rate'], ['min'=>1,'max'=>100000]);
    trField('journey_route_target', 'Routes required', 'Counted from the journey start', $s['journey_route_target'], ['min'=>1,'max'=>1000000]);
    trField('journey_active_days', 'Active days required', 'Distinct days with at least one route', $s['journey_active_days'], ['min'=>1,'max'=>365]);
    trField('journey_perfect_target', 'Perfect routes required', '', $s['journey_perfect_target'], ['min'=>0,'max'=>1000000]);
    trField('journey_ad_claim_target', 'Reward claims required', '', $s['journey_ad_claim_target'], ['min'=>0,'max'=>100000]);
    trField('journey_final_extra_routes', 'Final path — extra routes', 'Option A of the final path', $s['journey_final_extra_routes'], ['min'=>1,'max'=>1000000]);
    trField('journey_final_invites', 'Final path — qualified invites', 'Option B of the final path', $s['journey_final_invites'], ['min'=>1,'max'=>10000]);
    ?>
  </div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Economy safety</h3>
  <div class="setting-list">
    <?php
    trField('points_per_peso', 'Points per ₱1', 'The only place this rate exists — never in the frontend', $s['points_per_peso'], ['min'=>1,'max'=>1000000]);
    trField('daily_points_cap', 'Daily points cap per player', 'Gameplay continues after the cap; only points stop (§16)', $s['daily_points_cap'], ['min'=>1,'max'=>10000000]);
    trField('minimum_redeem_points', 'Minimum withdrawal (points)', '₱' . number_format($s['minimum_redeem_points'] / $perPeso, 2), $s['minimum_redeem_points'], ['min'=>1,'max'=>100000000]);
    trField('withdraw_fee_percent', 'Withdrawal fee (%)', 'Shown to the player before they confirm', $s['withdraw_fee_percent'], ['min'=>0,'max'=>30,'step'=>'0.1']);
    trField('referral_routes', 'Routes to qualify an invite', 'Stops fresh accounts counting immediately (§25)', $s['referral_routes'], ['min'=>0,'max'=>100000]);
    trField('referral_level', 'Level to qualify an invite', '', $s['referral_level'], ['min'=>1,'max'=>500]);
    ?>
  </div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Weekly ranking prizes</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    A FIXED table (§23) — never a percentage of activity. One value per rank, highest first.
    The sum below is the most a single week can ever cost.
  </p>
  <textarea id="rankPrizes" rows="3" style="width:100%;font-family:monospace;font-size:12px"><?=
    dashEscape(implode(', ', array_map('intval', (array) $s['ranking_points']))) ?></textarea>
  <p style="font-size:11.5px;margin:8px 0 0">Maximum weekly liability:
    <b><?= number_format(array_sum(array_map('intval', (array) $s['ranking_points']))) ?> points</b>
    (₱<?= number_format(array_sum(array_map('intval', (array) $s['ranking_points'])) / $perPeso, 2) ?>)</p>
</div>

<div style="margin-top:14px;display:flex;gap:8px;align-items:center">
  <button class="btn primary" id="trSaveRewards" type="button">Save rewards</button>
  <small style="color:var(--muted)">Saved values are validated again on the server and written to the audit log.</small>
</div>

<script>
document.getElementById('trSaveRewards').onclick = () => WaizUX.run({
  button: document.getElementById('trSaveRewards'),
  confirm: { title: 'Save reward settings?', body: 'These values decide what every player is paid. The change is logged.' },
  task: () => {
    const values = {};
    document.querySelectorAll('[data-tr-setting]').forEach(i => { values[i.dataset.trSetting] = Number(i.value); });
    values.ranking_points = document.getElementById('rankPrizes').value
      .split(',').map(n => parseInt(n.trim(), 10)).filter(n => Number.isFinite(n));
    return WaizUX.request('api/tracearn.php', { action: 'save_settings', values });
  },
  done: () => WaizUX.refresh(),
});
</script>

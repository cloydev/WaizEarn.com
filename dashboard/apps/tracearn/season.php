<?php
/**
 * Daily Trail and Weekly Trail — spec §18, §20.
 *
 * Weekly configuration is FROZEN into tr_seasons the first time a week is
 * touched, so raising a target mid-week never moves the goalposts under players
 * already grinding against the old numbers.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Daily &amp; Season</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$s    = \Tracearn\Settings::all();
$week = \Tracearn\DB::week();
$db   = TracearnAdminService::db();
\Tracearn\SeasonService::ensure();

$frozenRow = \Tracearn\DB::one('SELECT config_json FROM tr_seasons WHERE week=?', [$week]);
$frozen    = json_decode((string) ($frozenRow['config_json'] ?? '{}'), true) ?: [];
$players   = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_weekly_progress WHERE week=?', [$week])['c'] ?? 0);
$claimed   = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_season_claims WHERE week=?', [$week])['c'] ?? 0);
$daily     = \Tracearn\DB::one('SELECT COUNT(*) c, COALESCE(SUM(routes),0) r, COALESCE(SUM(points_earned),0) p
                                FROM tr_daily_progress WHERE day=CURDATE()') ?: ['c' => 0, 'r' => 0, 'p' => 0];
$hrs = (int) floor(\Tracearn\SeasonService::resetsIn() / 3600);

// §26 Team Trail and §21 Long Season.
$cycle    = \Tracearn\LongSeasonService::cycleStart();
$cycleWks = \Tracearn\LongSeasonService::weeksOf($cycle);
$seasonDone = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_long_season_claims WHERE cycle_start=?', [$cycle])['c'] ?? 0);
$seasonPaid = (int) (\Tracearn\DB::one('SELECT COALESCE(SUM(points),0) s FROM tr_long_season_claims WHERE cycle_start=?', [$cycle])['s'] ?? 0);
$teamCount  = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_teams')['c'] ?? 0);
$teamPeople = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_team_members')['c'] ?? 0);
$teamPaid   = (int) (\Tracearn\DB::one('SELECT COALESCE(SUM(points),0) s FROM tr_team_shares WHERE week=?', [$week])['s'] ?? 0);
$teamBoard  = \Tracearn\TeamTrailService::board(8);

/** One numeric field, matching the Rewards page. */
if (!function_exists('trSeasonField')) {
    function trSeasonField(string $key, string $label, string $note, $value, array $attr = []): void {
        $a = '';
        foreach ($attr as $k => $v) $a .= ' ' . $k . '="' . dashEscape((string) $v) . '"';
        echo '<label class="setting" style="display:flex;align-items:center;gap:10px">'
           . '<span style="flex:1"><b>' . dashEscape($label) . '</b><small>' . dashEscape($note) . '</small></span>'
           . '<input type="number" data-tr-setting="' . dashEscape($key) . '" value="' . dashEscape((string) $value) . '"'
           . $a . ' style="width:120px;text-align:right"></label>';
    }
}
?>
<div class="module-head">
  <div><h2>Daily &amp; Weekly Trail</h2><p>Both are pure tracing. The weekly configuration freezes when the week opens.</p></div>
  <span class="badge <?= (int) $s['season_enabled'] ? 'safe' : 'watch' ?>"><?= (int) $s['season_enabled'] ? 'WEEK RUNNING' : 'PAUSED' ?></span>
</div>

<div class="metric-grid">
  <div class="metric"><span>Week starting</span><strong><?= dashEscape($week) ?></strong><small>resets in <?= $hrs ?>h</small></div>
  <div class="metric"><span>Players this week</span><strong><?= number_format($players) ?></strong><small><?= number_format($claimed) ?> claimed the reward</small></div>
  <div class="metric"><span>Routes today</span><strong><?= number_format((int) $daily['r']) ?></strong><small><?= number_format((int) $daily['c']) ?> players active</small></div>
  <div class="metric"><span>Points paid today</span><strong><?= number_format((int) $daily['p']) ?></strong><small>across all loops</small></div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>This week, as frozen</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    These are the numbers players see and are held to for the current week. Editing the targets
    on the Rewards page takes effect from <b>next</b> Monday.
  </p>
  <div class="setting-list">
    <div class="setting"><span><b>Routes</b></span><span class="badge safe"><?= number_format((int) ($frozen['routes'] ?? $s['weekly_routes_target'])) ?></span></div>
    <div class="setting"><span><b>Active days</b></span><span class="badge safe"><?= (int) ($frozen['days'] ?? $s['weekly_days']) ?></span></div>
    <div class="setting"><span><b>Perfect routes</b></span><span class="badge safe"><?= number_format((int) ($frozen['perfects'] ?? $s['weekly_perfect'])) ?></span></div>
    <div class="setting"><span><b>Reward claims</b></span><span class="badge safe"><?= number_format((int) ($frozen['claims'] ?? $s['weekly_claims'])) ?></span></div>
    <div class="setting"><span><b>Reward</b></span><span class="badge safe"><?= number_format((float) ($frozen['cash'] ?? $s['weekly_cash']), 2) ?> Trace Cash</span></div>
  </div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Daily Trail</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    §18 keeps the daily reward non-monetary on purpose — XP, not points — so the daily loop
    costs nothing and the small earning loop stays the route meter.
  </p>
  <div class="setting-list">
    <div class="setting"><span><b>Routes to complete</b></span><span class="badge safe"><?= number_format((int) $s['daily_routes_target']) ?></span></div>
    <div class="setting"><span><b>Reward</b></span><span class="badge safe"><?= number_format((int) $s['daily_xp']) ?> XP</span></div>
    <div class="setting"><span><b>Streak requirement</b></span><span class="badge safe">1 route per Manila day</span></div>
  </div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Long Season — §21</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    Four weeks of ordinary tracing. <b>It adds no new activity</b>: Season Distance is the sum of
    routes already traced, read from the weekly table. Every player worldwide is on the same cycle,
    derived by arithmetic, so there is no per-player state to drift.
  </p>
  <div class="metric-grid">
    <div class="metric"><span>Cycle</span><strong><?= dashEscape($cycle) ?></strong><small><?= dashEscape($cycleWks[0]) ?> → <?= dashEscape(end($cycleWks)) ?></small></div>
    <div class="metric"><span>Trophies claimed</span><strong><?= number_format($seasonDone) ?></strong><small>this cycle</small></div>
    <div class="metric"><span>Points paid</span><strong><?= number_format($seasonPaid) ?></strong><small><?= $seasonPaid === 0 ? 'XP only — nothing minted' : 'from the season budget' ?></small></div>
  </div>
  <div class="setting-list" style="margin-top:10px">
    <?php
    trSeasonField('long_season_distance', 'Season Distance target', 'Routes across the whole four weeks', $s['long_season_distance'], ['min'=>1,'max'=>1000000]);
    trSeasonField('long_season_xp', 'Trophy XP', 'Progression only — never money', $s['long_season_xp'], ['min'=>0,'max'=>100000]);
    trSeasonField('long_season_points', 'Trophy points', 'Leave at 0 unless the ad revenue funds it — this pays every finisher', $s['long_season_points'], ['min'=>0,'max'=>100000]);
    ?>
  </div>
</div>

<div class="panel" style="margin-top:12px">
  <h3>Team Trail — §26</h3>
  <p style="font-size:11.5px;color:var(--muted);margin:0 0 8px">
    A small cooperative weekly total. The team's routes are <b>summed from the weekly table</b>, never
    counted twice, so joining mid-week brings the whole week with you. If points are funded at all
    they come out of one <b>fixed weekly budget split between the members</b> — five people cannot
    make a team pay five times — and each share still passes the daily cap and the ledger.
  </p>
  <div class="metric-grid">
    <div class="metric"><span>Teams</span><strong><?= number_format($teamCount) ?></strong><small><?= number_format($teamPeople) ?> members</small></div>
    <div class="metric"><span>Points paid this week</span><strong><?= number_format($teamPaid) ?></strong><small><?= $teamPaid === 0 ? 'XP only — nothing minted' : 'from team budgets' ?></small></div>
    <div class="metric"><span>Max exposure / team / week</span><strong><?= number_format((int) $s['team_weekly_points']) ?></strong><small>the budget, not per member</small></div>
  </div>
  <div class="setting-list" style="margin-top:10px">
    <?php
    trSeasonField('team_max_members', 'Maximum members', 'Spec suggests 5', $s['team_max_members'], ['min'=>2,'max'=>10]);
    trSeasonField('team_weekly_target', 'Weekly team routes', 'The shared TEAM TRAIL bar', $s['team_weekly_target'], ['min'=>1,'max'=>1000000]);
    trSeasonField('team_weekly_xp', 'XP per member', 'Paid to each member on claim', $s['team_weekly_xp'], ['min'=>0,'max'=>100000]);
    trSeasonField('team_weekly_points', 'Weekly points BUDGET', 'Split between members, rounded down. 0 = cosmetics and XP only', $s['team_weekly_points'], ['min'=>0,'max'=>100000]);
    ?>
  </div>

  <?php if ($teamBoard['teams']): ?>
  <h4 style="margin:12px 0 6px;font-size:12px">This week's teams</h4>
  <table class="data"><thead><tr><th>#</th><th>Team</th><th>Members</th><th style="text-align:right">Routes</th><th style="text-align:right">Progress</th></tr></thead><tbody>
    <?php foreach ($teamBoard['teams'] as $t): ?>
    <tr><td><?= (int) $t['rank'] ?></td><td><?= dashEscape($t['name']) ?></td><td><?= (int) $t['members'] ?></td>
        <td style="text-align:right"><?= number_format((int) $t['routes']) ?></td>
        <td style="text-align:right"><?= (int) $t['percent'] ?>%</td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <?php else: ?>
  <p style="font-size:11.5px;color:var(--muted);margin:10px 0 0">No teams yet this week.</p>
  <?php endif; ?>
</div>
<div class="panel" style="margin-top:12px">
  <h3>Switches</h3>
  <div class="setting-list">
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Weekly Trail enabled</b><small>Off hides the weekly reward; daily play is unaffected</small></span>
      <input type="checkbox" data-tr-check="season_enabled"<?= (int) $s['season_enabled'] ? ' checked' : '' ?>></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Ranking enabled</b><small>Off hides the weekly board</small></span>
      <input type="checkbox" data-tr-check="rank_enabled"<?= (int) $s['rank_enabled'] ? ' checked' : '' ?>></label>
    <label class="setting" style="display:flex;align-items:center;gap:10px">
      <span style="flex:1"><b>Long Season enabled</b><small>Off hides the four-week map; nothing else changes, because §21 adds no activity of its own</small></span>
      <input type="checkbox" data-tr-check="long_season_enabled"<?= (int) $s['long_season_enabled'] ? ' checked' : '' ?>></label>
  </div>
  <div style="margin-top:10px"><button class="btn primary" type="button" id="saveSeason">Save</button></div>
</div>

<script>
document.getElementById('saveSeason').onclick = () => WaizUX.run({
  button: document.getElementById('saveSeason'),
  confirm: { title: 'Save trail settings?', body: 'Team and Long Season budgets decide what players are paid. The change is logged.' },
  task: () => {
    const values = {};
    document.querySelectorAll('[data-tr-check]').forEach(i => { values[i.dataset.trCheck] = i.checked ? 1 : 0; });
    // The Long Season and Team Trail panels are numeric fields on this same
    // page, so one Save covers everything the page shows.
    document.querySelectorAll('[data-tr-setting]').forEach(i => { values[i.dataset.trSetting] = Number(i.value); });
    return WaizUX.request('api/tracearn.php', { action: 'save_settings', values });
  },
  done: () => WaizUX.refresh(),
});
</script>

<?php
/**
 * Tracearn Control — one page, one card per thing an operator changes.
 *
 * The other Tracearn pages are for READING: the boards, the queues, the audit.
 * This one is for CHANGING, and it follows the house rule the operator set out:
 * a card grid, one modal per section, and a Save that writes only the fields in
 * front of it. Nothing scrolls past the fold before you have chosen a subject.
 *
 * Every form posts to the same `save_settings` action with only its own inputs,
 * which is what makes "save only the edited section" true rather than a claim:
 * a field that is not in the open modal is not in the request, so it cannot be
 * overwritten by a stale value the page loaded ten minutes ago.
 */
require_once dirname(__DIR__, 2) . '/services/TracearnAdminService.php';
if (!TracearnAdminService::available()): ?>
  <div class="module-head"><div><h2>Tracearn control</h2></div><span class="badge watch">UNAVAILABLE</span></div>
  <div class="panel"><p style="font-size:12px;color:var(--muted)">Tracearn is not connected. See Diagnostics.</p></div>
<?php return; endif;

$s       = \Tracearn\Settings::all();
$perPeso = max(1, (int) $s['points_per_peso']);
$money   = static fn(int $pts): string => '₱' . number_format($pts / $perPeso, 2);

$players = (int) (\Tracearn\DB::one('SELECT COUNT(*) c FROM tr_users')['c'] ?? 0);
$today   = \Tracearn\DB::one('SELECT COALESCE(SUM(routes),0) r, COALESCE(SUM(points_earned),0) p,
                                     COUNT(*) c FROM tr_daily_progress WHERE day=CURDATE()')
           ?: ['r' => 0, 'p' => 0, 'c' => 0];
$popup   = \Tracearn\PopupService::current();
$maxRank = \Tracearn\RankingService::maxLiability();

/** One numeric field. */
function trc(string $key, string $label, string $note, $value, array $attr = []): void {
    $a = '';
    foreach ($attr as $k => $v) $a .= ' ' . $k . '="' . dashEscape((string) $v) . '"';
    echo '<label>' . dashEscape($label)
       . '<input name="' . dashEscape($key) . '" type="number" value="' . dashEscape((string) $value) . '"' . $a . '>'
       . '<small>' . dashEscape($note) . '</small></label>';
}
/** One on/off field. */
function trcSwitch(string $key, string $label, string $note, $on): void {
    echo '<label class="tr-switch"><span><b>' . dashEscape($label) . '</b><small>' . dashEscape($note) . '</small></span>'
       . '<input name="' . dashEscape($key) . '" type="checkbox"' . ((int) $on ? ' checked' : '') . '></label>';
}
?>
<div class="module-head">
  <div><h2>Tracearn control</h2><p>Everything an operator changes, one subject at a time. Each Save writes only its own section.</p></div>
  <span class="badge safe"><?= number_format($perPeso) ?> PTS = ₱1</span>
</div>

<div class="metric-grid">
  <div class="metric"><span>Players</span><strong><?= number_format($players) ?></strong><small><?= number_format((int) $today['c']) ?> active today</small></div>
  <div class="metric"><span>Routes today</span><strong><?= number_format((int) $today['r']) ?></strong><small>valid traces</small></div>
  <div class="metric"><span>Points paid today</span><strong><?= number_format((int) $today['p']) ?></strong><small><?= $money((int) $today['p']) ?></small></div>
  <div class="metric"><span>Daily cap / player</span><strong><?= number_format((int) $s['daily_points_cap']) ?></strong><small><?= $money((int) $s['daily_points_cap']) ?> ceiling</small></div>
</div>

<div class="kr-grid">
  <button type="button" class="kr-card" data-kr-open="trcEconomy"><span class="kr-card-ico">💰</span><span class="kr-card-copy"><b>Economy</b><small>Conversion rate, the daily cap and the route meter.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="trcTrails"><span class="kr-card-ico">🏁</span><span class="kr-card-copy"><b>Trails</b><small>Daily, weekly, team and the four-week season.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="trcJourney"><span class="kr-card-ico">🛣</span><span class="kr-card-copy"><b>Master Route</b><small>Every stage of the long journey and its payout.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="trcRoutes"><span class="kr-card-ico">✏️</span><span class="kr-card-copy"><b>Route generation</b><small>Difficulty, corridor width and the grade bands.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="trcAds"><span class="kr-card-ico">📺</span><span class="kr-card-copy"><b>Rewarded ads</b><small>Monetag zone, daily cap and the cooldown.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="trcWithdraw"><span class="kr-card-ico">🏦</span><span class="kr-card-copy"><b>Withdrawals</b><small>Minimum, fee and the referral bar.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="trcSwitches"><span class="kr-card-ico">🎚</span><span class="kr-card-copy"><b>Switches</b><small>Turn whole systems on or off.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="trcPopup"><span class="kr-card-ico">🖼</span><span class="kr-card-copy"><b>Popup</b><small><?= $popup['enabled'] ? 'Armed — ' . dashEscape((string) ($popup['title'] ?: 'untitled')) : 'Nothing armed' ?>.</small></span><i>Open</i></button>
</div>

<!-- ============================ ECONOMY ============================= -->
<div class="dash-modal kr-modal" id="trcEconomy" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>MONEY</span><h3>Economy</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <form class="panel tr-form" data-tr-save="economy">
    <div class="section-title"><div><h3>Conversion and cap</h3>
      <p>The cap is the only thing standing between a scripted player and an unbounded bill. It clamps, it never rejects — §16.</p></div>
      <button class="button primary">Save</button></div>
    <div class="tr-fields">
      <?php
      trc('points_per_peso', 'Points per ₱1', 'Every payout is denominated in points; this is what one peso costs.', $s['points_per_peso'], ['min' => 1, 'max' => 1000000]);
      trc('daily_points_cap', 'Daily points cap', 'Per player, per Manila day. ' . $money((int) $s['daily_points_cap']) . ' each.', $s['daily_points_cap'], ['min' => 0, 'max' => 1000000]);
      trc('route_meter_target', 'Routes per claim', 'How many valid routes fill the meter (§15).', $s['route_meter_target'], ['min' => 1, 'max' => 200]);
      trc('route_meter_reward', 'Claim reward', 'Paid after the rewarded ad. ' . $money((int) $s['route_meter_reward']) . ' per claim.', $s['route_meter_reward'], ['min' => 0, 'max' => 100000]);
      trc('route_xp', 'XP per valid route', 'Progression only — never money.', $s['route_xp'], ['min' => 0, 'max' => 10000]);
      trc('cash_points_rate', 'Points per Trace Cash', 'What held Trace Cash converts to at journey completion.', $s['cash_points_rate'], ['min' => 1, 'max' => 100000]);
      ?>
    </div>
    <p class="tr-note">Worst case per player per day: <b><?= $money((int) $s['daily_points_cap']) ?></b>. With
      <?= number_format((int) $s['simulator_dau']) ?> daily players that is
      <b>₱<?= number_format((int) $s['daily_points_cap'] * (int) $s['simulator_dau'] / $perPeso, 2) ?></b> of exposure.</p>
  </form>
</div></section></div>

<!-- ============================= TRAILS ============================== -->
<div class="dash-modal kr-modal" id="trcTrails" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>LOOPS</span><h3>Trails</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <div class="tr-tabs" role="tablist">
    <button class="active" data-tr-tab="tTrailDaily">Daily</button>
    <button data-tr-tab="tTrailWeek">Weekly</button>
    <button data-tr-tab="tTrailTeam">Team</button>
    <button data-tr-tab="tTrailSeason">Season</button>
  </div>

  <form class="panel tr-form tr-tabpane active" id="tTrailDaily" data-tr-save="daily">
    <div class="section-title"><div><h3>Daily Trail</h3><p>§18 keeps the daily reward non-monetary on purpose, so the loop costs nothing.</p></div><button class="button primary">Save</button></div>
    <div class="tr-fields">
      <?php
      trc('daily_routes_target', 'Routes to complete', 'The whole daily activity.', $s['daily_routes_target'], ['min' => 1, 'max' => 10000]);
      trc('daily_xp', 'Reward (XP)', 'XP, not points — this is what keeps the daily free.', $s['daily_xp'], ['min' => 0, 'max' => 100000]);
      ?>
    </div>
  </form>

  <form class="panel tr-form tr-tabpane" id="tTrailWeek" data-tr-save="weekly">
    <div class="section-title"><div><h3>Weekly Trail</h3><p>Frozen when the week opens, so raising a target never moves the goalposts mid-week.</p></div><button class="button primary">Save</button></div>
    <div class="tr-fields">
      <?php
      trc('weekly_routes_target', 'Routes', '', $s['weekly_routes_target'], ['min' => 1, 'max' => 1000000]);
      trc('weekly_days', 'Active days', '', $s['weekly_days'], ['min' => 1, 'max' => 7]);
      trc('weekly_perfect', 'Perfect routes', '', $s['weekly_perfect'], ['min' => 0, 'max' => 100000]);
      trc('weekly_claims', 'Reward claims', '', $s['weekly_claims'], ['min' => 0, 'max' => 10000]);
      trc('weekly_cash', 'Reward (Trace Cash)', 'Not withdrawable on its own — it feeds the Master Route.', $s['weekly_cash'], ['min' => 0, 'max' => 1000000]);
      ?>
    </div>
  </form>

  <form class="panel tr-form tr-tabpane" id="tTrailTeam" data-tr-save="team">
    <div class="section-title"><div><h3>Team Trail</h3><p>The point budget is the TEAM's and is split between members — five people cannot make a team pay five times.</p></div><button class="button primary">Save</button></div>
    <div class="tr-fields">
      <?php
      trc('team_max_members', 'Maximum members', 'Spec §26 suggests 5.', $s['team_max_members'], ['min' => 2, 'max' => 10]);
      trc('team_weekly_target', 'Weekly team routes', 'The shared bar.', $s['team_weekly_target'], ['min' => 1, 'max' => 1000000]);
      trc('team_weekly_xp', 'XP per member', '', $s['team_weekly_xp'], ['min' => 0, 'max' => 100000]);
      trc('team_weekly_points', 'Weekly points BUDGET', 'Split between members, rounded down. 0 = XP and standing only.', $s['team_weekly_points'], ['min' => 0, 'max' => 100000]);
      ?>
    </div>
  </form>

  <form class="panel tr-form tr-tabpane" id="tTrailSeason" data-tr-save="season">
    <div class="section-title"><div><h3>Long Season</h3><p>Four weeks of ordinary tracing. §21: it adds no new activity at all.</p></div><button class="button primary">Save</button></div>
    <div class="tr-fields">
      <?php
      trc('long_season_distance', 'Season Distance target', 'Routes across the whole four weeks.', $s['long_season_distance'], ['min' => 1, 'max' => 1000000]);
      trc('long_season_xp', 'Trophy XP', '', $s['long_season_xp'], ['min' => 0, 'max' => 100000]);
      trc('long_season_points', 'Trophy points', 'Pays every finisher — leave at 0 unless the ad revenue funds it.', $s['long_season_points'], ['min' => 0, 'max' => 100000]);
      ?>
    </div>
  </form>
</div></section></div>

<!-- =========================== MASTER ROUTE ========================== -->
<div class="dash-modal kr-modal" id="trcJourney" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>LONG GOAL</span><h3>Master Route</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <form class="panel tr-form" data-tr-save="journey">
    <div class="section-title"><div><h3>Every stage</h3>
      <p>§17: the whole checklist is shown to the player <b>before</b> they hold a single unit of Trace Cash, and the hold is refundable in full.</p></div>
      <button class="button primary">Save</button></div>
    <div class="tr-fields">
      <?php
      trc('journey_cash_target', 'Trace Cash to start', 'Held, never spent. Pays ' . number_format((int) $s['journey_cash_target'] * (int) $s['cash_points_rate']) . ' points on completion.', $s['journey_cash_target'], ['min' => 1, 'max' => 1000000]);
      trc('journey_route_target', 'Valid routes', '', $s['journey_route_target'], ['min' => 1, 'max' => 1000000]);
      trc('journey_active_days', 'Different days', '', $s['journey_active_days'], ['min' => 1, 'max' => 365]);
      trc('journey_perfect_target', 'Perfect routes', '', $s['journey_perfect_target'], ['min' => 0, 'max' => 100000]);
      trc('journey_ad_claim_target', 'Reward claims', '', $s['journey_ad_claim_target'], ['min' => 0, 'max' => 10000]);
      trc('journey_final_extra_routes', 'FINAL PATH — routes', 'Either this…', $s['journey_final_extra_routes'], ['min' => 1, 'max' => 1000000]);
      trc('journey_final_invites', 'FINAL PATH — invites', '…or this. The player picks by doing one.', $s['journey_final_invites'], ['min' => 1, 'max' => 1000]);
      ?>
    </div>
    <p class="tr-note">Completion pays
      <b><?= $money((int) $s['journey_cash_target'] * (int) $s['cash_points_rate']) ?></b> per player,
      and deliberately bypasses the daily cap — a journey is one agreed payout, not routine minting.</p>
  </form>
</div></section></div>

<!-- ============================= ROUTES ============================== -->
<div class="dash-modal kr-modal" id="trcRoutes" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>GAMEPLAY</span><h3>Route generation</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <form class="panel tr-form" data-tr-save="routes">
    <div class="section-title"><div><h3>Shape and grading</h3><p>Nothing here touches money. It decides how hard a route is and what counts as PERFECT.</p></div><button class="button primary">Save</button></div>
    <div class="tr-fields">
      <?php
      trc('route_complexity', 'Complexity', 'Grid size and turn count.', $s['route_complexity'], ['min' => 2, 'max' => 12]);
      trc('route_width', 'Corridor width', 'A fraction of the board. Narrower is harder.', $s['route_width'], ['min' => 0.025, 'max' => 0.12, 'step' => 0.005]);
      trc('route_min_ms', 'Minimum time (ms)', 'A trace faster than this is rejected as impossible.', $s['route_min_ms'], ['min' => 500, 'max' => 60000]);
      trc('grade_perfect', 'PERFECT at (%)', '§12 suggests 95. Accuracy is linear in the corridor here, so 95 makes PERFECT nearly unreachable.', $s['grade_perfect'], ['min' => 1, 'max' => 100]);
      trc('grade_great', 'GREAT at (%)', 'Below this a valid trace grades CLEAR.', $s['grade_great'], ['min' => 1, 'max' => 100]);
      ?>
    </div>
  </form>
</div></section></div>

<!-- =============================== ADS =============================== -->
<div class="dash-modal kr-modal" id="trcAds" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>REVENUE</span><h3>Rewarded ads</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <form class="panel tr-form" data-tr-save="ads">
    <div class="section-title"><div><h3>Monetag</h3>
      <p>Rewarded video only. No automatic interstitials (retired 4 November 2026), onclick, push, vignette or direct links, in any Waiz app.</p></div>
      <button class="button primary">Save</button></div>
    <div class="tr-fields">
      <label>Monetag zone<input name="monetag_zone" value="<?= dashEscape((string) $s['monetag_zone']) ?>" maxlength="12" inputmode="numeric"><small>Blank disables ads; the reward still pays, ungated.</small></label>
      <?php
      trc('ad_placement_cap', 'Per placement per day', 'Each rewarded button\'s own daily limit. The per-player limit across all buttons (200 a day) is set in Ad Management.', $s['ad_placement_cap'], ['min' => 0, 'max' => 200]);
      trc('ad_min_gap', 'Cooldown (seconds)', 'Minimum gap between two rewarded ads.', $s['ad_min_gap'], ['min' => 0, 'max' => 86400]);
      ?>
      <?php trcSwitch('ad_enabled', 'Rewarded ads enabled', 'Off means claims pay without an ad.', $s['ad_enabled']); ?>
    </div>
  </form>
</div></section></div>

<!-- =========================== WITHDRAWALS =========================== -->
<div class="dash-modal kr-modal" id="trcWithdraw" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>PAYOUT</span><h3>Withdrawals</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <form class="panel tr-form" data-tr-save="withdraw">
    <div class="section-title"><div><h3>The bar and the fee</h3><p>Currency is resolved per player by the shared locale engine — never set here.</p></div><button class="button primary">Save</button></div>
    <div class="tr-fields">
      <?php
      trc('minimum_redeem_points', 'Minimum withdrawal', 'Currently ' . $money((int) $s['minimum_redeem_points']) . '.', $s['minimum_redeem_points'], ['min' => 1, 'max' => 100000000]);
      trc('withdraw_fee_percent', 'Fee (%)', 'Shown to the player before they confirm (§36).', $s['withdraw_fee_percent'], ['min' => 0, 'max' => 30]);
      trc('referral_routes', 'Routes to qualify a friend', '§25: a friend counts only after they have played.', $s['referral_routes'], ['min' => 0, 'max' => 100000]);
      trc('referral_level', 'Level to qualify a friend', '', $s['referral_level'], ['min' => 1, 'max' => 100]);
      trc('ascension_routes', 'Routes per Ascension', '§29 — and it never touches a balance.', $s['ascension_routes'], ['min' => 1, 'max' => 10000000]);
      ?>
    </div>
  </form>
</div></section></div>

<!-- ============================ SWITCHES ============================= -->
<div class="dash-modal kr-modal" id="trcSwitches" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>SYSTEMS</span><h3>Switches</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <form class="panel tr-form" data-tr-save="switches">
    <div class="section-title"><div><h3>On or off</h3><p>Turning a system off hides it. Nothing already earned is ever taken away.</p></div><button class="button primary">Save</button></div>
    <div class="tr-fields">
      <?php
      trcSwitch('season_enabled', 'Weekly Trail', 'Off hides the weekly reward; daily play is unaffected.', $s['season_enabled']);
      trcSwitch('rank_enabled', 'Weekly Ranking', 'Off hides the board.', $s['rank_enabled']);
      trcSwitch('long_season_enabled', 'Long Season', 'Off hides the four-week map.', $s['long_season_enabled']);
      ?>
    </div>
    <p class="tr-note">Maximum weekly ranking liability at the current prize table:
      <b><?= number_format($maxRank) ?></b> points (<?= $money($maxRank) ?>).</p>
  </form>
</div></section></div>

<!-- ============================== POPUP ============================== -->
<div class="dash-modal kr-modal" id="trcPopup" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog" ><header><div><span>ENGAGEMENT STUDIO</span><h3>Popup</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <div class="panel">
    <div class="section-title"><div><h3><?= $popup['enabled'] ? 'Armed' : 'Nothing armed' ?></h3>
      <p>A laid-out takeover, designed on the canvas. §51 allows exactly one, shown once per published version.</p></div>
      <span class="badge <?= $popup['enabled'] ? 'safe' : '' ?>"><?= $popup['enabled'] ? 'LIVE' : 'OFF' ?></span></div>
    <div class="setting-list">
      <div class="setting"><span><b>Title</b></span><span><?= dashEscape((string) ($popup['title'] ?: '—')) ?></span></div>
      <div class="setting"><span><b>Mobile blocks</b></span><span class="badge safe"><?= count($popup['layout_mobile']) ?></span></div>
      <div class="setting"><span><b>Desktop blocks</b></span><span class="badge safe"><?= count($popup['layout_desktop']) ?></span></div>
    </div>
    <div style="margin-top:10px"><a class="button primary" href="?page=announcement-popup">Open the canvas</a></div>
  </div>
</div></section></div>

<script>
(()=>{
  /* Card grid → modal. Every form is independent, so opening or closing one
     never disturbs another's unsaved fields. */
  const open=id=>{const m=document.getElementById(id);if(!m)return;
    m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
  const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{
    m.classList.remove('open');m.setAttribute('aria-hidden','true');});document.body.classList.remove('modal-open');};
  document.querySelectorAll('[data-kr-open]').forEach(b=>b.onclick=()=>open(b.dataset.krOpen));
  document.querySelectorAll('[data-kr-close]').forEach(b=>b.onclick=closeAll);
  document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});

  /* Tabs inside a modal. */
  document.querySelectorAll('[data-tr-tab]').forEach(b=>b.onclick=()=>{
    const wrap=b.closest('.kr-modal-body');
    wrap.querySelectorAll('[data-tr-tab]').forEach(x=>x.classList.toggle('active',x===b));
    wrap.querySelectorAll('.tr-tabpane').forEach(p=>p.classList.toggle('active',p.id===b.dataset.trTab));
  });

  /* Save. Only the fields inside THIS form are sent, which is what makes
     "save only the edited section" true rather than a promise — a value the
     page loaded ten minutes ago cannot overwrite someone else's change. */
  document.querySelectorAll('form[data-tr-save]').forEach(form=>{
    form.onsubmit=e=>{
      e.preventDefault();
      const btn=form.querySelector('button.primary');
      WaizUX.run({
        button: btn,
        confirm:{title:'Save '+form.dataset.trSave+'?',body:'These values decide what every player is paid. The change is logged.'},
        task: ()=>{
          const values={};
          form.querySelectorAll('input[name]').forEach(i=>{
            values[i.name] = i.type==='checkbox' ? (i.checked?1:0)
                           : (i.type==='number' ? Number(i.value) : i.value);
          });
          return WaizUX.request('api/tracearn.php',{action:'save_settings',values});
        },
        done: ()=>WaizUX.refresh(),
      });
    };
  });
})();
</script>

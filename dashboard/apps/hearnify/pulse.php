<?php
/* Dashboard › Hearnify › Pulse & Tour (2026-10-02, v2 2026-10-03). Card grid,
   one modal per section, each a single board (hf-board.js) with one Save.
   API: api/hearnify/pulse.php */
$ready = hfHasDatabase();
$s = hfSettings();
$levels = $ladder = $stops = [];
$schemaError = '';
if ($ready) {
    try {
        PulseService::ensureSchema();
        TourService::ensureSchema();
        $db = getHearnifyDB();
        $levels = $db->query('SELECT * FROM hf_pulse_levels ORDER BY level')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $ladder = $db->query('SELECT * FROM hf_pulse_invite_ladder ORDER BY level')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $stops = $db->query('SELECT * FROM hf_tour_stops ORDER BY minutes, stop_no')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $s = hfSettings();
    } catch (Throwable $e) { $schemaError = $e->getMessage(); }
}
$pc = PulseService::settings();
$gc = GiftService::settings();
$tc = TourService::settings();
$v = static fn($x): string => dashEscape(rtrim(rtrim(number_format((float) $x, 2, '.', ''), '0'), '.'));
$on = static fn($b): string => $b ? 'On' : 'Off';
$sel = static function (string $name, $value, array $opts): string {
    $o = '<select name="' . $name . '">';
    foreach ($opts as $k => $l) $o .= '<option value="' . $k . '"' . ((string) $value === (string) $k ? ' selected' : '') . '>' . $l . '</option>';
    return $o . '</select>';
};
$rate = max(1.0, (float) ($s['ph_points_per_php'] ?? 1500));
$hfpCardsOnly = true;
if ($ready && !$schemaError) require __DIR__ . '/partials/pulse-prizes.php';
?>
<style>.plx-tiles{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px}.plx-tile{display:grid;gap:4px;padding:12px 14px;border:1px solid var(--line,rgba(155,167,177,.18));border-radius:14px;background:rgba(255,255,255,.03)}.plx-tile b{font-size:13px}.plx-tile small{font-size:11.5px;line-height:1.5;color:var(--muted,#9ba9b5)}</style>
<script src="assets/js/hf-board.js?v=<?=filemtime(dirname(__DIR__, 2) . '/assets/js/hf-board.js')?>"></script>
<div class="module-head"><div><span class="hero-kicker">HEARNIFY ACTIVITIES</span><h2>Pulse &amp; Tour</h2><p>The 60-second rhythm run and its weekly Solo ranking, the Listening Tour, and the Gift drop.</p></div><span class="badge <?=$ready&&!$schemaError?'safe':'watch'?>"><?=$ready&&!$schemaError?'LIVE':'SETUP'?></span></div>
<div class="kr-grid hfr-grid">
  <button type="button" class="kr-card" data-kr-open="plGame"><span class="kr-card-ico">🎵</span><span class="kr-card-copy"><b>Pulse run</b><small><?=$pc['duration']?> s · <?=$pc['daily_runs']?>/day (+<?=$pc['extra_runs']?> by ad) · score pays 20–50 pts (Boost ×<?=$pc['boost_mult']?>) · Boost / Shield</small></span><i><?=$on($pc['enabled'])?></i></button>
  <button type="button" class="kr-card" data-kr-open="plLevels"><span class="kr-card-ico">📈</span><span class="kr-card-copy"><b>Pulse levels</b><small>XP per level and each level-up bonus.</small></span><i><?=count($levels)?></i></button>
  <button type="button" class="kr-card" data-kr-open="plLadder"><span class="kr-card-ico">👥</span><span class="kr-card-copy"><b>Invite ladder</b><small>A friend's Pulse level pays the inviter.</small></span><i><?=count(array_filter($ladder, static fn($r) => (int) $r['active'] === 1))?> on</i></button>
  <?=$ready && !$schemaError ? $hfpCards : ''?>
  <button type="button" class="kr-card" data-kr-open="plTour"><span class="kr-card-ico">🗺️</span><span class="kr-card-copy"><b>Listening Tour</b><small><?=count($stops)?> stops a week · a chest per stop, one ad each · lucky ×<?=$tc['lucky_mult']?></small></span><i><?=$on($tc['enabled'])?></i></button>
  <button type="button" class="kr-card" data-kr-open="plGift"><span class="kr-card-ico">🎁</span><span class="kr-card-copy"><b>Gift drop</b><small>After <?=intdiv($gc['idle_seconds'], 60)?> min without an ad · <?=$gc['points_min']?>–<?=$gc['points_max']?> pts · <?=$v($gc['cash_chance'])?>% ₱<?=$v($gc['cash_php'])?></small></span><i><?=$on($gc['enabled'])?></i></button>
  <button type="button" class="kr-card" data-kr-open="plStats" data-pl-stats><span class="kr-card-ico">📊</span><span class="kr-card-copy"><b>Last 7 days</b><small>Runs, power-ups, Tour chests, gifts — their ads and cost.</small></span><i>Open</i></button>
</div>
<?php if (!$ready): ?><div class="notice danger">Connect the Hearnify database first.</div><?php elseif ($schemaError): ?><div class="notice danger">Pulse tables could not be read: <?=dashEscape($schemaError)?></div><?php else: ?>

<?php /* ---------------- Pulse run ---------------- */ ?>
<div class="dash-modal kr-modal" id="plGame" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>PULSE</span><h3>The 60-second run</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body"><form class="panel hfb" data-hf-board="pulse_game">
  <div class="section-title"><div><h3>Run</h3><p>Four pads and a new melody each minute. The server generates the chart and scores every hit. Base score is normalized to 3,000; base rewards scale from 20 to 50 points. Boost multiplies score and points once (never Hearn Cash). Only collected runs count for tasks, rankings, XP and invites.</p></div>
    <div class="management-head-actions"><button class="button primary" type="submit">Save</button></div></div>
  <div class="hfb-switches">
    <label>Pulse<?=$sel('pulse_enabled', $pc['enabled'] ? 1 : 0, [1 => 'On — card on the home screen', 0 => 'Off — hidden'])?></label>
    <label>Boost (score + points)<?=$sel('pulse_boost_enabled', $pc['boost_enabled'] ? 1 : 0, [1 => 'On — one ad, once per run', 0 => 'Off'])?></label>
    <label>Shield (misses still score)<?=$sel('pulse_shield_enabled', $pc['shield_enabled'] ? 1 : 0, [1 => 'On — one ad, once per run', 0 => 'Off'])?></label>
  </div>
  <div class="table-wrap"><table class="hfb-table"><thead><tr><th>Run (s)</th><th>Runs a day</th><th>+1 runs by ad</th><th>Boost ×</th><th>Shield misses</th><th>Tempo min</th><th>Tempo max</th></tr></thead><tbody><tr>
    <td data-l="Run (s)"><input type="number" name="pulse_duration" min="60" max="60" value="60" readonly></td>
    <td data-l="Runs a day"><input type="number" name="pulse_daily_runs" min="0" max="100" value="<?=$pc['daily_runs']?>"></td>
    <td data-l="+1 by ad"><input type="number" name="pulse_extra_runs" min="0" max="20" value="<?=$pc['extra_runs']?>"></td>
    <td data-l="Boost ×"><input type="number" name="pulse_boost_mult" min="1" max="5" value="<?=$pc['boost_mult']?>"></td>
    <td data-l="Shield"><input type="number" name="pulse_shield_misses" min="1" max="50" value="<?=$pc['shield_misses']?>"></td>
    <td data-l="Tempo min"><input type="number" name="pulse_bpm_min" min="72" max="100" value="<?=$pc['bpm_min']?>"></td>
    <td data-l="Tempo max"><input type="number" name="pulse_bpm_max" min="72" max="100" value="<?=$pc['bpm_max']?>"></td>
  </tr></tbody></table></div>
  <div class="table-wrap"><table class="hfb-table"><thead><tr><th>Grade</th><th>S ≥ 92%</th><th>A ≥ 80%</th><th>B ≥ 65%</th><th>C ≥ 45%</th><th>D</th></tr></thead><tbody>
    <tr><td class="hfb-name"><b>XP</b></td><?php foreach (['s' => 'S', 'a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D'] as $k => $g): ?><td data-l="XP <?=$g?>"><input type="number" name="pulse_xp_<?=$k?>" min="0" max="1000" value="<?=(int) $pc['xp'][$g]?>"></td><?php endforeach ?></tr>
  </tbody></table></div>
  <?php $cashDay = round((float) $pc['cash_max'] * ((int) $pc['daily_runs'] + (int) $pc['extra_runs']), 2); ?>
  <div class="hfb-switches">
    <label>Hearn Cash per run<?=$sel('pulse_cash_enabled', $pc['cash_enabled'] ? 1 : 0, [1 => 'On — paid with each collected run', 0 => 'Off — points only'])?></label>
  </div>
  <div class="table-wrap"><table class="hfb-table"><thead><tr><th>Hearn Cash · lowest score (₱)</th><th>Hearn Cash · perfect run (₱)</th><th>Most per player per day</th></tr></thead><tbody><tr>
    <td data-l="Lowest ₱"><input type="number" name="pulse_cash_min" min="0" max="1000" step="0.01" value="<?=$v($pc['cash_min'])?>"></td>
    <td data-l="Perfect ₱"><input type="number" name="pulse_cash_max" min="0" max="1000" step="0.01" value="<?=$v($pc['cash_max'])?>"></td>
    <td data-l="Per day"><b>₱<?=$v($cashDay)?></b> <small>(<?=(int) $pc['daily_runs'] + (int) $pc['extra_runs']?> runs × ₱<?=$v($pc['cash_max'])?>)</small></td>
  </tr></tbody></table></div>
  <p class="hfb-help">Hearn Cash is real, withdrawable money. Each collected run pays it in a straight line from the lowest score (the first amount) to a perfect 3,000 (the second), to the centavo — Boost doubles score and points, never Hearn Cash. Players see only what they earned. A skipped or uncollected run pays nothing.</p>
  <p class="hfb-help">Points scale with the unboosted score; grades determine XP. The game shows only the earned reward, without a reward-range table. A power-up ad pauses the song and returns with ten seconds to prepare. Backgrounding the app returns with three seconds. Power-up and +1 run ads follow Ad Management's per-player pace.</p>
  <div class="form-message"></div>
</form></div></section></div>

<?php /* ---------------- Levels ---------------- */
$levelRow = static fn(array $l): string => '<tr data-row><td class="hfb-name"><input type="number" data-f="level" min="1" max="200" value="' . (int) $l['level'] . '" aria-label="Level"></td>'
    . '<td data-l="XP"><input type="number" data-f="xp_required" min="0" value="' . (int) $l['xp_required'] . '" aria-label="XP needed"></td>'
    . '<td data-l="Title"><input data-f="title" maxlength="40" value="' . dashEscape((string) $l['title']) . '" aria-label="Title"></td>'
    . '<td data-l="Bonus pts"><input type="number" data-f="reward_points" min="0" value="' . (int) $l['reward_points'] . '" aria-label="Level-up bonus"></td>'
    . '<td class="hfb-on"><button type="button" class="hfb-x" data-hfb-del aria-label="Remove level">×</button></td></tr>';
?>
<div class="dash-modal kr-modal" id="plLevels" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>PULSE</span><h3>Levels</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body"><form class="panel hfb hfb-dense" data-hf-board="pulse_levels">
  <div class="section-title"><div><h3>XP ladder</h3><p>Total XP a level needs and the points paid once on reaching it.</p></div>
    <div class="management-head-actions"><button class="button ghost" type="button" data-hfb-add>＋ Level</button><button class="button primary" type="submit">Save</button></div></div>
  <div class="table-wrap"><table class="hfb-table"><thead><tr><th>Level</th><th>XP needed</th><th>Title</th><th>Bonus pts</th><th></th></tr></thead>
    <tbody data-hfb-body><?php foreach ($levels as $l) echo $levelRow($l); ?></tbody></table></div>
  <template data-hfb-row><?=$levelRow(['level' => count($levels) + 1, 'xp_required' => 0, 'title' => 'New level', 'reward_points' => 0])?></template>
  <div class="form-message"></div>
</form></div></section></div>

<?php /* ---------------- Invite ladder ---------------- */
$ladderRow = static fn(array $r) => '<tr data-row><td class="hfb-name"><input type="number" data-f="level" min="2" max="200" value="' . (int) $r['level'] . '" aria-label="Friend level"></td>'
    . '<td data-l="Points"><input type="number" data-f="reward_points" min="0" value="' . (int) $r['reward_points'] . '" aria-label="Points"></td>'
    . '<td data-l="Hearn Cash ₱"><input type="number" step="0.01" min="0" data-f="reward_cash" value="' . dashEscape(rtrim(rtrim(number_format((float) $r['reward_cash'], 2, '.', ''), '0'), '.')) . '" aria-label="Hearn Cash"></td>'
    . '<td class="hfb-on"><input type="checkbox" data-f="active"' . (!empty($r['active']) ? ' checked' : '') . ' aria-label="On"></td>'
    . '<td class="hfb-on"><button type="button" class="hfb-x" data-hfb-del aria-label="Remove rung">×</button></td></tr>';
?>
<div class="dash-modal kr-modal" id="plLadder" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>INVITES</span><h3>Pulse invite ladder</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body"><form class="panel hfb" data-hf-board="pulse_ladder">
  <div class="section-title"><div><h3>When an invited friend reaches…</h3><p>Paid to the inviter automatically, once per friend per level, the moment the friend's collected runs reach it.</p></div>
    <div class="management-head-actions"><button class="button ghost" type="button" data-hfb-add>＋ Rung</button><button class="button primary" type="submit">Save</button></div></div>
  <div class="hfb-switches"><label>Ladder<?=$sel('pulse_invites_enabled', $pc['invites_enabled'] ? 1 : 0, [1 => 'On — pays inviters', 0 => 'Off — nothing is paid'])?></label></div>
  <div class="table-wrap"><table class="hfb-table"><thead><tr><th>Friend level</th><th>Points</th><th>+ Hearn Cash ₱</th><th class="hfb-on">On</th><th></th></tr></thead>
    <tbody data-hfb-body><?php foreach ($ladder as $r) echo $ladderRow($r); ?></tbody></table></div>
  <template data-hfb-row><?=$ladderRow(['level' => 15, 'reward_points' => 5000, 'reward_cash' => 0, 'active' => 1])?></template>
  <p class="hfb-help">Level 3 takes a friend about 12 collected runs — 12 rewarded ads.</p>
  <div class="form-message"></div>
</form></div></section></div>

<?php /* ---------------- Pulse Solo prizes (shared with Rewards) ---------------- */
$hfpCardsOnly = false;
require __DIR__ . '/partials/pulse-prizes.php';

/* ---------------- Listening Tour ---------------- */
$stopRow = static fn(array $r): string => '<tr data-row><td class="hfb-name"><input data-f="name" maxlength="40" value="' . dashEscape((string) ($r['name'] ?? 'Stop')) . '" aria-label="Stop name"></td>'
    . '<td data-l="Minutes"><input type="number" min="1" data-f="minutes" value="' . (int) ($r['minutes'] ?? 0) . '" aria-label="Minutes this week"></td>'
    . '<td data-l="Chest from"><input type="number" min="0" data-f="reward_min" value="' . (int) ($r['reward_min'] ?? 0) . '" aria-label="Chest from"></td>'
    . '<td data-l="Up to"><input type="number" min="0" data-f="reward_max" value="' . (int) ($r['reward_max'] ?? 0) . '" aria-label="Chest up to"></td>'
    . '<td class="hfb-on"><input type="checkbox" data-f="active"' . (!isset($r['active']) || $r['active'] ? ' checked' : '') . ' aria-label="On"></td>'
    . '<td class="hfb-on"><button type="button" class="hfb-x" data-hfb-del aria-label="Remove stop">×</button></td></tr>';
$tourMax = 0; foreach ($stops as $st) if ((int) $st['active'] === 1) $tourMax += (int) $st['reward_max'];
?>
<div class="dash-modal kr-modal" id="plTour" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>WEEKLY EVENT</span><h3>Listening Tour</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body"><form class="panel hfb hfb-dense" data-hf-board="tour">
  <div class="section-title"><div><h3>Stops</h3><p>Replaces the Weekly Listening Chart. Every listener travels the same stops each week (Monday–Sunday, Manila) with their claimed listening minutes — each one already behind a reward ad. Reaching a stop unlocks a chest; it opens with one rewarded ad and pays a roll between "from" and "up to", weighted toward "from" (the app shows "up to"). Unopened chests close with the week.</p></div>
    <div class="management-head-actions"><button class="button ghost" type="button" data-hfb-add>＋ Stop</button><button class="button primary" type="submit">Save</button></div></div>
  <div class="hfb-switches">
    <label>Tour<?=$sel('tour_enabled', $tc['enabled'] ? 1 : 0, [1 => 'On — on the player page', 0 => 'Off — hidden'])?></label>
    <label>Lucky stop<?=$sel('tour_lucky_enabled', $tc['lucky'] ? 1 : 0, [1 => 'On — one hidden stop a week', 0 => 'Off'])?></label>
    <label>Lucky ×<input type="number" name="tour_lucky_mult" min="1" max="5" value="<?=$tc['lucky_mult']?>"></label>
  </div>
  <div class="table-wrap"><table class="hfb-table"><thead><tr><th>Stop</th><th>Minutes this week</th><th>Chest from</th><th>Up to</th><th class="hfb-on">On</th><th></th></tr></thead>
    <tbody data-hfb-body><?php foreach ($stops as $r) echo $stopRow($r); ?></tbody></table></div>
  <template data-hfb-row><?=$stopRow(['name' => 'New stop', 'minutes' => 600, 'reward_min' => 1500, 'reward_max' => 3000, 'active' => 1])?></template>
  <p class="hfb-help">Most a listener can take in a week: <?=number_format($tourMax)?> pts ≈ ₱<?=$v($tourMax / $rate)?><?=$tc['lucky'] ? ' (one lucky chest pays ×' . $tc['lucky_mult'] . ')' : ''?> — after <?=number_format((int) max(array_merge([0], array_column($stops, 'minutes'))))?> claimed minutes, each with its own reward ad. The lucky stop is picked per listener per week from a secret salt and is never shown in advance. Change stops between weeks so this week's opened chests keep their meaning.</p>
  <div class="form-message"></div>
</form></div></section></div>

<?php /* ---------------- Gift drop ---------------- */ ?>
<div class="dash-modal kr-modal" id="plGift" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>GIFT DROP</span><h3>The idle gift</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body"><form class="panel hfb" data-hf-board="gift">
  <div class="section-title"><div><h3>When and what</h3><p>Offered only when the listener has gone the idle time without a reward ad, the last offer is the interval ago, today's limits allow it and the ad pace would allow an ad now. What is inside is rolled when it is offered. "Watch ad to claim" plays one rewarded ad.</p></div>
    <div class="management-head-actions"><button class="button primary" type="submit">Save</button></div></div>
  <div class="hfb-switches"><label>Gift drop<?=$sel('gift_enabled', $gc['enabled'] ? 1 : 0, [1 => 'On', 0 => 'Off'])?></label></div>
  <div class="table-wrap"><table class="hfb-table"><thead><tr><th>Idle (s)</th><th>Between offers (s)</th><th>After "Give up" (s)</th><th>First after open (s)</th><th>Offers/day</th><th>Claims/day</th><th>Open for (s)</th></tr></thead><tbody><tr>
    <td data-l="Idle"><input type="number" name="gift_idle_seconds" min="30" value="<?=$gc['idle_seconds']?>"></td>
    <td data-l="Interval"><input type="number" name="gift_interval_seconds" min="60" value="<?=$gc['interval_seconds']?>"></td>
    <td data-l="Give up"><input type="number" name="gift_decline_cooldown" min="60" value="<?=$gc['decline_cooldown']?>"></td>
    <td data-l="First"><input type="number" name="gift_first_delay" min="0" value="<?=$gc['first_delay']?>"></td>
    <td data-l="Offers/day"><input type="number" name="gift_daily_offers" min="0" value="<?=$gc['daily_offers']?>"></td>
    <td data-l="Claims/day"><input type="number" name="gift_daily_claims" min="0" value="<?=$gc['daily_claims']?>"></td>
    <td data-l="Open for"><input type="number" name="gift_offer_ttl" min="60" value="<?=$gc['offer_ttl']?>"></td>
  </tr></tbody></table></div>
  <div class="table-wrap"><table class="hfb-table"><thead><tr><th>Points from</th><th>to</th><th>Hearn Cash ₱</th><th>Cash chance %</th><th>Cash gifts / player / day</th><th>Cash budget / day ₱</th></tr></thead><tbody><tr>
    <td data-l="From"><input type="number" name="gift_points_min" min="0" value="<?=$gc['points_min']?>"></td>
    <td data-l="To"><input type="number" name="gift_points_max" min="0" value="<?=$gc['points_max']?>"></td>
    <td data-l="Cash"><input type="number" step="0.01" min="0" name="gift_cash_php" value="<?=$v($gc['cash_php'])?>"></td>
    <td data-l="Chance"><input type="number" step="0.01" min="0" max="100" name="gift_cash_chance" value="<?=$v($gc['cash_chance'])?>"></td>
    <td data-l="Per player"><input type="number" min="0" name="gift_cash_daily_max" value="<?=$gc['cash_daily_max']?>"></td>
    <td data-l="Budget"><input type="number" step="0.01" min="0" name="gift_cash_budget_day" value="<?=$v($gc['cash_budget_day'])?>"></td>
  </tr></tbody></table></div>
  <p class="hfb-help">Hearn Cash is withdrawable money. At <?=$v($gc['cash_chance'])?>% × ₱<?=$v($gc['cash_php'])?> a gift costs about ₱<?=$v($gc['cash_chance'] / 100 * $gc['cash_php'] + ($gc['points_min'] + $gc['points_max']) / 2 / $rate)?> on average, for one rewarded ad. Compare with the gift eCPM under "Last 7 days".</p>
  <div class="form-message"></div>
</form></div></section></div>

<?php /* ---------------- Stats ---------------- */ ?>
<div class="dash-modal kr-modal" id="plStats" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>LAST 7 DAYS</span><h3>Pulse, Tour &amp; Gift economics</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body"><div data-pl-stats-box class="panel"><p class="wz-muted">Loading…</p></div></div></section></div>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const post=async p=>{const r=await fetch('api/hearnify/pulse.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};
const done={pulse_game:'Pulse saved',pulse_levels:'Levels saved',pulse_ladder:'Ladder saved',pulse_weekly:'Solo prizes saved',tour:'Tour saved',gift:'Gift drop saved'};
document.querySelectorAll('form[data-hf-board]').forEach(f=>HfBoard.bind(f,{csrf:CSRF,url:'api/hearnify/pulse.php',done:done[f.dataset.hfBoard]||'Saved'}));
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const nf=v=>Number(v||0).toLocaleString();
async function loadStats(){
  const box=document.querySelector('[data-pl-stats-box]');if(!box)return;
  box.innerHTML='<p class="wz-muted">Loading…</p>';
  const j=await post({operation:'stats'});
  if(!j.success){box.innerHTML=`<p class="wz-muted">${esc(j.message)}</p>`;return;}
  const rate=Number(j.points_per_php||1500),php=v=>'₱'+(Number(v||0)).toFixed(2);
  const ad=k=>(j.ads||[]).find(a=>a.placement===k)||{served:0,valued:0,non_valued:0,revenue:0};
  const pr=ad('pulse_claim'),pw=ad('pulse_power'),px=ad('pulse_extra'),tc=ad('tour_chest'),gf=ad('gift_claim');
  const runPts=(j.runs||[]).reduce((a,r)=>a+Number(r.points||0),0);
  const giftPts=(j.gift||[]).reduce((a,r)=>a+Number(r.points||0),0),giftCash=(j.gift||[]).reduce((a,r)=>a+Number(r.cash||0),0);
  const t=j.tour||{},L=j.liability||{};
  const tile=(title,a,extra)=>`<div class="plx-tile"><b>${title}</b><small>${nf(a.served)} ads · ${nf(a.valued)} valued · $${Number(a.revenue||0).toFixed(3)} est.${extra?'<br>'+extra:''}</small></div>`;
  box.innerHTML=`<div class="plx-tiles">
    ${tile('Pulse · collect',pr,`${nf(runPts)} pts paid ≈ ${php(runPts/rate)}`)}
    ${tile('Pulse · Boost / Shield',pw,'')}
    ${tile('Pulse · +1 run',px,'')}
    ${tile('Tour chests',tc,`${nf(t.chests)} chests · ${nf(t.players)} listeners · ${nf(t.points)} pts ≈ ${php((t.points||0)/rate)} · ${nf(t.lucky)} lucky`)}
    ${tile('Gift drop',gf,`${nf(giftPts)} pts ≈ ${php(giftPts/rate)} + ${php(giftCash)} Hearn Cash`)}
    <div class="plx-tile"><b>Pulse invites</b><small>${nf(j.invites.paid)} rungs · ${nf(j.invites.points)} pts ≈ ${php(j.invites.points/rate)}</small></div>
    <div class="plx-tile"><b>Most a week can pay</b><small>Solo ${nf(L.weekly?.points)} pts + ${php(L.weekly?.cash)} · Friends ${nf(L.friends?.points)} pts + ${php(L.friends?.cash)}<br>Tour ${nf(L.tour_per_listener)} pts per listener (≈ ${php((L.tour_per_listener||0)/rate)})</small></div>
  </div>
  <h4 style="margin:14px 0 6px">Pulse runs by day</h4>
  <div class="table-wrap"><table class="data"><thead><tr><th>Day</th><th>Runs</th><th>Players</th><th>Avg accuracy</th><th>Boosted</th><th>Shielded</th><th>Not ranked</th><th>Points</th><th>Hearn Cash</th></tr></thead><tbody>
  ${(j.runs||[]).map(r=>`<tr><td>${esc(r.d)}</td><td>${nf(r.runs)}</td><td>${nf(r.players)}</td><td>${esc(r.acc)}%</td><td>${nf(r.boosted)}</td><td>${nf(r.shielded)}</td><td>${nf(r.flagged)}</td><td>${nf(r.points)}</td><td>${php(r.cash)}</td></tr>`).join('')||'<tr><td colspan="9" class="wz-muted">No runs yet.</td></tr>'}</tbody></table></div>
  <h4 style="margin:14px 0 6px">Gift drop by day</h4>
  <div class="table-wrap"><table class="data"><thead><tr><th>Day</th><th>Offered</th><th>Opened</th><th>Given up</th><th>Points</th><th>Hearn Cash</th></tr></thead><tbody>
  ${(j.gift||[]).map(r=>`<tr><td>${esc(r.d)}</td><td>${nf(r.offers)}</td><td>${nf(r.claims)}</td><td>${nf(r.declined)}</td><td>${nf(r.points)}</td><td>${php(r.cash)}</td></tr>`).join('')||'<tr><td colspan="6" class="wz-muted">No gifts yet.</td></tr>'}</tbody></table></div>`;
}
document.querySelector('[data-pl-stats]')?.addEventListener('click',loadStats);
})();
</script>
<?php endif ?>
<script>
(()=>{
  const open=id=>{const m=document.getElementById(id);if(!m)return;m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
  const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{m.classList.remove('open');m.setAttribute('aria-hidden','true');});document.body.classList.remove('modal-open');};
  document.querySelectorAll('[data-kr-open]').forEach(b=>b.addEventListener('click',()=>open(b.dataset.krOpen)));
  document.querySelectorAll('[data-kr-close]').forEach(b=>b.onclick=closeAll);
  document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});
})();
</script>

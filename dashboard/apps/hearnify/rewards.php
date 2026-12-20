<?php
require_once dirname(__DIR__, 3) . '/hearnify/services/EngagementService.php';
$ready = hfHasDatabase();
$daily = $streak = $weeklyTasks = $beats = [];
$weeklyComplete = null;
$s = hfSettings();
if ($ready) {
    $db = getHearnifyDB();
    try {
        // Dashboard page loads are read-only. DDL here used to metadata-lock
        // the whole Hearnify database merely by opening Rewards.
        $daily = $db->query('SELECT * FROM hf_daily_progress_rewards ORDER BY percent')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $streak = $db->query('SELECT * FROM hf_streak_badges ORDER BY days')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        // Every weekly card, on or off (the old LIMIT 4 hid "Collect 6 streaks").
        // Upload cards died with the upload feature and stay out.
        $weeklyTasks = $db->query("SELECT * FROM hf_task_definitions WHERE scope='season' AND metric<>'uploads' AND COALESCE(secondary_metric,'')<>'uploads' ORDER BY active DESC,sort_order,id")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $weeklyComplete = $db->query("SELECT * FROM hf_weekly_progress_rewards WHERE percent=100 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) { $weeklyTasks = []; $weeklyComplete = null; }
    try { $beats = $db->query('SELECT * FROM hf_beat_missions ORDER BY sort_order,mission_key')->fetchAll(PDO::FETCH_ASSOC) ?: []; }
    catch (Throwable $e) { $beats = []; }
}
// Tickets were retired on 2026-09-08 (sql/2026_09_08_streak_200_no_tickets.sql);
// a tickets reward would pay into a balance no screen shows.
$types = ['points' => 'Points', 'cash' => 'Cash', 'streak' => 'Streak'];
/** A reward-type select for a board cell. `$attr` names the field. */
$typeSelect = static function (string $value, array $opts, string $attr = 'data-f="reward_type"'): string {
    $out = '<select ' . $attr . ' aria-label="Reward type">';
    foreach ($opts as $k => $label) $out .= '<option value="' . $k . '"' . ($value === $k ? ' selected' : '') . '>' . $label . '</option>';
    return $out . '</select>';
};
$money = static fn($v): string => dashEscape(rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'));
$metricNames = ['listen_minutes' => 'Minutes listened', 'invites' => 'Friends invited', 'checkins' => 'Streaks collected',
    'get_codes' => 'Get Codes',
    'songs' => 'Songs', 'invites_total' => 'Friends invited', 'logins' => 'Days opened',
    'reward_breaks' => 'Reward ads completed', 'ads_watched' => 'Reward ads completed', 'boosts' => 'Boost activations'];
$metricName = static fn(string $m): string => $metricNames[$m] ?? str_replace('_', ' ', $m);
$placeName = static fn(int $p): string => [1 => 'Champion', 2 => 'Runner-up', 3 => 'Third place'][$p] ?? ($p <= 10 ? 'Top 10' : 'Top 30');

// Beat board totals, for the live goal badge.
$beatGoal = (int) ($s['daily_beats_target'] ?? 200);
$beatBase = 0; $beatBonus = 0;
foreach ($beats as $bm) {
    if (!(int) $bm['active']) continue;
    if ((int) $bm['is_bonus']) $beatBonus += (int) $bm['beats']; else $beatBase += (int) $bm['beats'];
}
$weeklyOn = count(array_filter($weeklyTasks, static fn($t) => (int) $t['active'] === 1));
/* Manage the active Pulse Solo board; retired boards retain payout history. */
$hfpCardsOnly = true;
if ($ready) require __DIR__ . '/partials/pulse-prizes.php';
?>
<script src="assets/js/hf-board.js?v=<?=filemtime(dirname(__DIR__, 2) . '/assets/js/hf-board.js')?>"></script>
<div class="module-head"><div><span class="hero-kicker">HEARNIFY ECONOMY</span><h2>Rewards management</h2><p>Every board is one table and one Save — the weekly Pulse prizes, tasks, missions, badges and payouts.</p></div><span class="badge <?=$ready?'safe':'watch'?>"><?=$ready?'LIVE':'SETUP'?></span></div>
<div class="kr-grid hfr-grid">
  <?=$ready ? $hfpCards : ''?>
  <a class="kr-card" href="?page=hearnify-pulse"><span class="kr-card-ico">🏁</span><span class="kr-card-copy"><b>Pulse &amp; Tour</b><small>The run itself, levels, the invite ladder, the Listening Tour and the Gift drop.</small></span><i>Open</i></a>
  <button type="button" class="kr-card" data-kr-open="hfrWeekly"><span class="kr-card-ico">🗓️</span><span class="kr-card-copy"><b>Weekly tasks</b><small>The cards, their targets, the one weekly prize and the invite bonus.</small></span><i><?=$weeklyOn?> on</i></button>
  <button type="button" class="kr-card" data-kr-open="hfrBeats"><span class="kr-card-ico">🎯</span><span class="kr-card-copy"><b>Beat missions</b><small>The daily board and the beats each mission pays.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="hfrSteps"><span class="kr-card-ico">📶</span><span class="kr-card-copy"><b>Progress rewards</b><small>What is claimed at 25, 50, 75 and 100 percent.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="hfrBadges"><span class="kr-card-ico">🔥</span><span class="kr-card-copy"><b>Streak badges</b><small>Every milestone, its icon and its reward.</small></span><i><?=count($streak)?></i></button>
  <button type="button" class="kr-card" data-kr-open="hfrFees"><span class="kr-card-ico">🏦</span><span class="kr-card-copy"><b>Payout fees</b><small>What each wallet costs, deducted before sending.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-kr-open="hfrRecoup"><span class="kr-card-ico">💿</span><span class="kr-card-copy"><b>Legacy withdrawal requests</b><small>Existing requests enter payout review without an ad requirement.</small></span><i>Legacy</i></button>
  <a class="kr-card" href="?page=hearnify-hearn-cash"><span class="kr-card-ico">💸</span><span class="kr-card-copy"><b>Hearn Cash</b><small>Withdrawal amounts, payout review and the streak currency.</small></span><i>Open</i></a>
  <a class="kr-card" href="?page=hearnify-get-code"><span class="kr-card-ico">🔑</span><span class="kr-card-copy"><b>Get Code</b><small>Sound Key fragments, the code reward and its streak.</small></span><i>Open</i></a>
  <a class="kr-card" href="?page=hearnify-tricks"><span class="kr-card-ico">💡</span><span class="kr-card-copy"><b>Tricks</b><small>Guide cards shown under Get Code in the app.</small></span><i>Open</i></a>
  <a class="kr-card" href="?page=hearnify-control"><span class="kr-card-ico">⚡</span><span class="kr-card-copy"><b>Energy &amp; limits</b><small>15-minute pool, +1 energy every 2 hours, optional +1 ad top-ups (10/day).</small></span><i>Open</i></a>
</div>
<?php if (!$ready): ?><div class="notice danger">Connect the Hearnify database first.</div><?php else: ?>

<?php /* ---------------- Weekly Pulse Solo prizes and payout history ---------------- */
$hfpCardsOnly = false;
require __DIR__ . '/partials/pulse-prizes.php'; ?>

<?php /* ---------------- Weekly tasks ---------------- */
$wp = $weeklyComplete ?: ['label' => 'Finish every weekly task', 'reward_type' => 'cash', 'reward_amount' => 250, 'active' => 1];
?>
<div class="dash-modal kr-modal" id="hfrWeekly" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>MONDAY–SUNDAY</span><h3>Weekly tasks</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
<form class="panel hfb" data-hf-board="weekly">
  <div class="section-title"><div><h3>Board</h3><p>Runs Monday 00:00 to Sunday 23:59 (Manila). Finishing every active core card pays the ONE weekly prize. The invite card pays its own bonus. Every active card shows in the app.</p></div>
    <div class="management-head-actions"><button class="button primary" type="submit">Save</button></div></div>
  <div class="table-wrap"><table class="hfb-table">
    <thead><tr><th>Card</th><th>Title</th><th>Target</th><th>Friends' min.</th><th>Pays</th><th>Amount</th><th class="hfb-on">On</th></tr></thead>
    <tbody>
    <?php if (!$weeklyTasks): ?><tr><td colspan="7" class="hfb-note">Open the Hearnify weekly tasks once to create the cards.</td></tr><?php endif ?>
    <?php foreach ($weeklyTasks as $task): $invite = (string) $task['metric'] === 'invites'; ?>
      <tr data-row>
        <td class="hfb-name"><span class="hfb-kind<?=$invite?' bonus':''?>"><?=$invite?'BONUS':'CORE'?></span><small><?=dashEscape($metricName((string) $task['metric']))?></small><input type="hidden" data-f="id" value="<?=(int) $task['id']?>"></td>
        <td data-l="Title"><input data-f="title" maxlength="100" value="<?=dashEscape((string) $task['title'])?>" aria-label="Title"></td>
        <td data-l="Target"><input type="number" min="1" data-f="target_value" value="<?=(int) $task['target_value']?>" aria-label="Target"></td>
        <td data-l="Friends' minutes"><?php if (!empty($task['secondary_metric'])): ?><input type="number" min="0" data-f="secondary_target" value="<?=(int) $task['secondary_target']?>" aria-label="Friends' listening minutes"><?php else: ?><span class="hfb-note">—</span><?php endif ?></td>
        <?php if ($invite): ?>
        <td data-l="Pays"><?=$typeSelect((string) $task['reward_type'], $types)?></td>
        <td data-l="Amount"><input type="number" step="0.01" min="0" data-f="reward_amount" value="<?=$money($task['reward_amount'])?>" aria-label="Bonus amount"></td>
        <?php else: ?>
        <td colspan="2" class="hfb-note">Counts toward the weekly prize</td>
        <?php endif ?>
        <td class="hfb-on"><input type="checkbox" data-f="active" <?=(int) $task['active']?'checked':''?> aria-label="Card on"></td>
      </tr>
    <?php endforeach ?>
      <tr data-row class="hfb-prize">
        <td class="hfb-name"><span class="hfb-kind prize">PRIZE</span><small>Every core card done</small><input type="hidden" data-f="kind" value="prize"></td>
        <td data-l="Label"><input data-f="label" maxlength="60" value="<?=dashEscape((string) $wp['label'])?>" aria-label="Prize label"></td>
        <td colspan="2" class="hfb-note">Paid once a week</td>
        <td data-l="Pays"><?=$typeSelect((string) $wp['reward_type'], $types)?></td>
        <td data-l="Amount"><input type="number" step="0.01" min="0" data-f="reward_amount" value="<?=$money($wp['reward_amount'])?>" aria-label="Prize amount"></td>
        <td class="hfb-on"><input type="checkbox" data-f="active" <?=!empty($wp['active'])?'checked':''?> aria-label="Prize on"></td>
      </tr>
    </tbody></table></div>
  <p class="hfb-help">Turn a card off to take it out of the app and out of the prize. Cash pays Hearn Cash in pesos; Streak pays streak days.</p>
  <div class="form-message"></div>
</form>
</div></section></div>

<?php /* ---------------- Beat missions ---------------- */ ?>
<div class="dash-modal kr-modal" id="hfrBeats" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>DAILY</span><h3>Beat missions</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
<form class="panel hfb" data-hf-board="beats">
  <div class="section-title"><div><h3>Board</h3><p>Resets at midnight. Every mission pays beats; base missions should add up to the daily goal, and the bonus mission sits on top.</p></div>
    <div class="management-head-actions"><span class="badge <?=$beatBase===$beatGoal?'safe':'watch'?>" id="hfrBeatTotal"><?=number_format($beatBase)?> / <?=number_format($beatGoal)?> base<?=$beatBonus?' · +'.number_format($beatBonus).' bonus':''?></span><button class="button primary" type="submit">Save</button></div></div>
  <div class="hfb-switches">
    <label>Beats for 100%<input name="daily_beats_target" type="number" min="1" value="<?=$beatGoal?>"></label>
    <label>Seconds that make a song<input name="beat_song_seconds" type="number" min="1" value="<?=(int) ($s['beat_song_seconds'] ?? 30)?>"></label>
  </div>
  <div class="table-wrap"><table class="hfb-table">
    <thead><tr><th>Mission</th><th>Title</th><th>Subtitle</th><th>Target</th><th>Beats</th><th>Award</th><th class="hfb-on">On</th></tr></thead>
    <tbody>
    <?php if (!$beats): ?><tr><td colspan="7" class="hfb-note">Open the Hearnify daily mission once to create the missions.</td></tr><?php endif ?>
    <?php foreach ($beats as $bm): $bonus = (int) $bm['is_bonus'] === 1; ?>
      <tr data-row data-bonus="<?=$bonus?1:0?>">
        <td class="hfb-name"><span class="hfb-kind<?=$bonus?' bonus':''?>"><?=$bonus?'BONUS':'BASE'?></span><small><?=dashEscape($metricName((string) $bm['metric']))?></small><input type="hidden" data-f="mission_key" value="<?=dashEscape((string) $bm['mission_key'])?>"></td>
        <td data-l="Title"><input data-f="title" maxlength="80" value="<?=dashEscape((string) $bm['title'])?>" aria-label="Title"></td>
        <td data-l="Subtitle"><input data-f="subtitle" maxlength="120" value="<?=dashEscape((string) $bm['subtitle'])?>" aria-label="Subtitle"></td>
        <td data-l="Target"><input type="number" min="1" data-f="target" value="<?=(int) $bm['target']?>" aria-label="Target"></td>
        <td data-l="Beats"><input type="number" min="0" data-f="beats" value="<?=(int) $bm['beats']?>" aria-label="Beats"></td>
        <td data-l="Award"><select data-f="award_mode" aria-label="Award"><option value="on_complete"<?=$bm['award_mode']==='on_complete'?' selected':''?>>On complete</option><option value="per_unit"<?=$bm['award_mode']==='per_unit'?' selected':''?>>Per unit</option></select></td>
        <td class="hfb-on"><input type="checkbox" data-f="active" <?=$bm['active']?'checked':''?> aria-label="Mission on"></td>
      </tr>
    <?php endforeach ?>
    </tbody></table></div>
  <p class="hfb-help">"Per unit" splits the beats across the target, so the beats must divide by it evenly. The metric each mission measures is fixed.</p>
  <div class="form-message"></div>
</form>
</div></section></div>

<?php /* ---------------- Progress rewards ---------------- */ ?>
<div class="dash-modal kr-modal" id="hfrSteps" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>PROGRESS</span><h3>Progress rewards</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
<form class="panel hfb" data-hf-board="steps">
  <div class="section-title"><div><h3>Board</h3><p>What the listener claims at each step of the daily meter.</p></div>
    <div class="management-head-actions"><button class="button primary" type="submit">Save</button></div></div>
  <div class="table-wrap"><table class="hfb-table">
    <thead><tr><th>Step</th><th>Label</th><th>Pays</th><th>Amount</th><th class="hfb-on">On</th></tr></thead>
    <tbody>
    <?php foreach ($daily as $d): ?>
      <tr data-row>
        <td class="hfb-name"><b><?=(int) $d['percent']?>%</b><small>of the day</small><input type="hidden" data-f="percent" value="<?=(int) $d['percent']?>"></td>
        <td data-l="Label"><input data-f="label" maxlength="60" value="<?=dashEscape((string) $d['label'])?>" aria-label="Label"></td>
        <td data-l="Pays"><?=$typeSelect((string) $d['reward_type'], $types)?></td>
        <td data-l="Amount"><input type="number" step="0.01" min="0" data-f="reward_amount" value="<?=$money($d['reward_amount'])?>" aria-label="Amount"></td>
        <td class="hfb-on"><input type="checkbox" data-f="active" <?=$d['active']?'checked':''?> aria-label="Step on"></td>
      </tr>
    <?php endforeach ?>
    </tbody></table></div>
  <div class="form-message"></div>
</form>
</div></section></div>

<?php /* ---------------- Streak badges ---------------- */
$badgeTypes = ['points' => 'Points', 'cash' => 'Cash'];
$badgeRow = static function (array $b) use ($typeSelect, $badgeTypes, $money): string {
    $id = (int) ($b['id'] ?? 0);
    return '<tr data-row><td data-l="Streak" class="hfb-num"><input type="hidden" data-f="id" value="' . ($id ?: '') . '"><input type="number" min="1" data-f="days" value="' . dashEscape((string) ($b['days'] ?? '')) . '" aria-label="Streak"></td>'
        . '<td data-l="Name"><input data-f="name" maxlength="60" value="' . dashEscape((string) ($b['name'] ?? '')) . '" aria-label="Badge name"></td>'
        . '<td data-l="Icon"><input data-f="icon_key" maxlength="40" value="' . dashEscape((string) ($b['icon_key'] ?? 'streak')) . '" aria-label="Icon"></td>'
        . '<td data-l="Pays">' . $typeSelect((string) ($b['reward_type'] ?? 'points'), $badgeTypes) . '</td>'
        . '<td data-l="Amount"><input type="number" step="0.01" min="0" data-f="reward_amount" value="' . $money($b['reward_amount'] ?? 0) . '" aria-label="Amount"></td>'
        . '<td class="hfb-on"><input type="checkbox" data-f="active"' . (!isset($b['active']) || $b['active'] ? ' checked' : '') . ' aria-label="Badge on"></td>'
        . '<td class="hfb-on"><button type="button" class="hfb-x" data-hfb-del="' . ($id ?: '') . '" aria-label="Delete badge" title="Delete badge">×</button></td></tr>';
};
?>
<div class="dash-modal kr-modal" id="hfrBadges" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>STREAK</span><h3>Streak badges</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
<form class="panel hfb hfb-dense" data-hf-board="badges">
  <div class="section-title"><div><h3>Board</h3><p>Each streak milestone, its badge and what it pays. Measured against streak earned.</p></div>
    <div class="management-head-actions"><button class="button ghost" type="button" data-hfb-add>＋ Badge</button><button class="button primary" type="submit">Save</button></div></div>
  <div class="table-wrap"><table class="hfb-table">
    <thead><tr><th>Streak</th><th>Name</th><th>Icon</th><th>Pays</th><th>Amount</th><th class="hfb-on">On</th><th></th></tr></thead>
    <tbody data-hfb-body>
    <?php foreach ($streak as $b) echo $badgeRow($b); ?>
    </tbody></table></div>
  <template data-hfb-row><?=$badgeRow(['days' => '', 'name' => 'New badge', 'icon_key' => 'streak', 'reward_type' => 'points', 'reward_amount' => 1000, 'active' => 1])?></template>
  <div class="form-message"></div>
</form>
</div></section></div>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const post=async p=>{const r=await fetch('api/hearnify/rewards.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};
const guard=async payload=>{const j=await post(payload);if(!j.success)throw new Error(j.message||'The action could not be completed.');return j;};

/* The boards: one form, one table, one Save each (assets/js/hf-board.js). */
const done={weekly:'Weekly tasks saved',beats:'Beat missions saved',steps:'Progress rewards saved',badges:'Streak badges saved'};
document.querySelectorAll('form[data-hf-board]').forEach(f=>HfBoard.bind(f,{csrf:CSRF,done:done[f.dataset.hfBoard]||'Saved',
  onDelete:f.dataset.hfBoard==='badges'?async(tr,b)=>{
    const o=await WaizUX.run({trigger:b,scope:tr,label:'Deleting',done:'Badge deleted',fail:'Could not delete the badge',
      confirm:{tone:'danger',icon:'trash',kicker:'REMOVE BADGE',title:'Delete this streak badge?',message:'The badge stops being awarded. Listeners who already earned it keep it on their profile.',confirmText:'Delete badge'},
      task:()=>guard({operation:'delete_badge',id:Number(b.dataset.hfbDel)})});
    return !!o.ok;}:null}));

/* Beat board: the base total follows the table as it is edited. */
const beatForm=document.querySelector('form[data-hf-board="beats"]'),beatBadge=document.getElementById('hfrBeatTotal');
if(beatForm&&beatBadge){const retotal=()=>{let base=0,bonus=0;
  beatForm.querySelectorAll('tr[data-row]').forEach(tr=>{if(!tr.querySelector('[data-f="active"]').checked)return;
    const v=Number(tr.querySelector('[data-f="beats"]').value)||0;if(tr.dataset.bonus==='1')bonus+=v;else base+=v;});
  const goal=Number(beatForm.elements.daily_beats_target.value)||0;
  beatBadge.textContent=`${base.toLocaleString()} / ${goal.toLocaleString()} base${bonus?` · +${bonus.toLocaleString()} bonus`:''}`;
  beatBadge.className='badge '+(base===goal?'safe':'watch');};
  beatForm.addEventListener('input',retotal);beatForm.addEventListener('change',retotal);}

/* The two single-form modals that remain: Advances and Fees. */
document.querySelectorAll('[data-hf-rewards]').forEach(f=>f.addEventListener('submit',async e=>{
  e.preventDefault();
  const m=f.querySelector('.form-message'),p=Object.fromEntries(new FormData(f));
  f.querySelectorAll('[type=checkbox]').forEach(x=>p[x.name]=x.checked?1:0);
  m.textContent='';m.className='form-message';
  const outcome=await WaizUX.run({
    trigger:e.submitter,
    label:'Saving',done:'Rewards saved',fail:'Could not save these rewards',
    task:()=>guard({...p,operation:f.dataset.hfRewards}),
  });
  if(outcome.ok){m.className='form-message success';m.textContent=outcome.result?.message||'Saved.';}
  else if(outcome.error){m.className='form-message error';m.textContent=outcome.error.message;}
}));

})();
</script>
<?php endif ?>

<div class="dash-modal kr-modal" id="hfrRecoup" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>LEGACY REQUESTS</span><h3>Ad-free payout review</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
<div class="notice">Older open advance requests can now be sent to payout review without watching ads. No new request uses ad-based release, and pending balances remain available to the listener until they submit the request for review.</div>
</div></section></div>
<div class="dash-modal kr-modal" id="hfrFees" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>PAYOUT</span><h3>Wallet fees</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header><div class="kr-modal-body">
<form class="panel hf-admin-form" data-hf-rewards="save_fees">
  <div class="section-title"><div><h3>What each wallet costs</h3>
    <p>Deducted from the payout and shown to the player <b>before</b> they confirm. Authored in pesos; other currencies convert and never round up, so a fee is never larger than the one set here.</p></div>
    <button class="button primary">Save</button></div>
  <div class="hf-field-grid">
    <label>GCash (₱)<input name="fee_gcash" type="number" step="0.01" min="0" value="<?=dashEscape((string)($s['fee_gcash']??10))?>"></label>
    <label>Maya (₱)<input name="fee_maya" type="number" step="0.01" min="0" value="<?=dashEscape((string)($s['fee_maya']??10))?>"></label>
    <label>GoTyme (₱)<input name="fee_gotyme" type="number" step="0.01" min="0" value="<?=dashEscape((string)($s['fee_gotyme']??10))?>"></label>
    <label>PayPal (₱)<input name="fee_paypal" type="number" step="0.01" min="0" value="<?=dashEscape((string)($s['fee_paypal']??25))?>"></label>
    <label>Anything else (₱)<input name="fee_default" type="number" step="0.01" min="0" value="<?=dashEscape((string)($s['fee_default']??10))?>"></label>
  </div>
  <p style="font-size:11.5px;color:var(--muted);margin:10px 0 0">A ₱300 Hearn Coin cash-out on GCash at ₱<?=dashEscape((string)($s['fee_gcash']??10))?> sends <b>₱<?=number_format(300-(float)($s['fee_gcash']??10),2)?></b>. The fee is capped at a tenth of any payout. The same table is on <b>Hearn Cash</b>, next to the amounts these fees come out of.</p>
  <div class="form-message"></div>
</form>
</div></section></div>

<script>
(()=>{
  /* Independent forms inside each modal, so opening or closing one never
     interferes with another's Save. */
  const open=id=>{const m=document.getElementById(id);if(!m)return;
    m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
  const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{
    m.classList.remove('open');m.setAttribute('aria-hidden','true');});document.body.classList.remove('modal-open');};
  document.querySelectorAll('[data-kr-open]').forEach(b=>b.onclick=()=>open(b.dataset.krOpen));
  document.querySelectorAll('[data-kr-close]').forEach(b=>b.onclick=closeAll);
  document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});
})();
</script>

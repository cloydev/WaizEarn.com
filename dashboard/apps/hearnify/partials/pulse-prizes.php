<?php
/**
 * Hearnify — weekly Pulse Solo prizes, managed in one place.
 *
 *   Solo     open to everyone; the week's collected Pulse runs (Mon–Sun, Manila).
 * Retired boards remain available in payout history only.
 *
 * Rendered by Hearnify › Rewards (where the retired Weekly Listening Chart and
 * Monthly Invite League cards used to be) and by Hearnify › Pulse & Tour, so
 * the prize boards and their results exist once. Each board is one table and
 * one Save (hf-board.js → api/hearnify/pulse.php). Read-only on load: no DDL.
 *
 * Every real account receives its final displayed position's prize once per week.
 * Configured Points amounts fund descending Points rewards (their total is preserved); Hearn Cash and streak
 * prizes are paid exactly as set for each place (2026-10-24).
 *
 * Two passes, because a page prints its card grid before its modals:
 *   $hfpCardsOnly = true;  require …/pulse-prizes.php;   // reads, sets $hfpCards
 *   echo $hfpCards;                                       // inside the page's grid
 *   $hfpCardsOnly = false; require …/pulse-prizes.php;   // the modals + script
 */
if (!isset($hfpRows)):
$hfpCfg = class_exists('PulseService') ? PulseService::settings() : ['weekly_enabled' => false, 'weekly_autopay' => true];
$hfpRows = ['weekly' => []];
$hfpRetiredHeld = 0;
$hfpError = '';
try {
    $hfpDb = getHearnifyDB();
    $hfpQ = $hfpDb->prepare('SELECT * FROM hf_pulse_rewards WHERE board = ? ORDER BY place');
    $hfpQ->execute(['weekly']);
    $hfpRows['weekly'] = $hfpQ->fetchAll(PDO::FETCH_ASSOC) ?: [];
    // The retired boards' results stay reachable only while a prize there still waits for a person.
    try { $hfpRetiredHeld = (int) $hfpDb->query("SELECT COUNT(*) FROM hf_rank_payouts WHERE board IN ('weekly','monthly') AND status = 'held'")->fetchColumn(); }
    catch (Throwable $e) { $hfpRetiredHeld = 0; }
} catch (Throwable $e) { $hfpError = 'The Pulse prize tables could not be read.'; error_log('pulse-prizes partial: ' . $e->getMessage()); }

$hfpNum = static fn($x): string => dashEscape(rtrim(rtrim(number_format((float) $x, 2, '.', ''), '0'), '.'));
/** Places 1–30 of a board; a place never saved shows as off with zero. */
$hfpFill = static function (array $rows): array {
    $by = []; foreach ($rows as $r) $by[(int) $r['place']] = $r;
    $out = [];
    for ($p = 1; $p <= 30; $p++) $out[$p] = $by[$p] ?? ['place' => $p, 'reward_type' => 'points', 'reward_amount' => 0, 'cash_amount' => 0, 'min_score' => 0, 'active' => 0];
    return $out;
};
$hfpType = static function (string $value, string $attr = 'data-f="reward_type"'): string {
    $o = '<select ' . $attr . ' aria-label="Pays">';
    foreach (['points' => 'Points', 'cash' => 'Cash', 'streak' => 'Streak'] as $k => $l) $o .= '<option value="' . $k . '"' . ($value === $k ? ' selected' : '') . '>' . $l . '</option>';
    return $o . '</select>';
};
$hfpPlace = static fn(int $p): string => [1 => 'Champion', 2 => 'Runner-up', 3 => 'Third place'][$p] ?? ($p <= 10 ? 'Top 10' : 'Top 30');
$hfpRow = static function (array $r, ?float $calc = null) use ($hfpNum, $hfpType, $hfpPlace): string {
    $p = (int) $r['place'];
    // What the app shows for this place when a band (equal amounts) is spread so each place differs (2026-11-25).
    $shows = $calc !== null && (string) $r['reward_type'] === 'points' && !empty($r['active']) && (int) round($calc) !== (int) round((float) $r['reward_amount'])
        ? '<small class="hfb-calc">App shows ' . number_format((float) $calc) . '</small>' : '';
    return '<tr data-row><td class="hfb-name"><b>#' . $p . '</b><small>' . $hfpPlace($p) . '</small><input type="hidden" data-f="place" value="' . $p . '"></td>'
        . '<td data-l="Pays">' . $hfpType((string) $r['reward_type']) . '</td>'
        . '<td data-l="Prize"><input type="number" step="0.01" min="0" data-f="reward_amount" value="' . $hfpNum($r['reward_amount']) . '" aria-label="Place ' . $p . ' amount">' . $shows . '</td>'
        . '<td data-l="+ Hearn Cash ₱"><input type="number" step="0.01" min="0" data-f="cash_amount" value="' . $hfpNum($r['cash_amount'] ?? 0) . '" aria-label="Place ' . $p . ' Hearn Cash"></td>'
        . '<td class="hfb-on"><input type="checkbox" data-f="active"' . (!empty($r['active']) ? ' checked' : '') . ' aria-label="Place ' . $p . ' on"></td></tr>';
};
/** "1,000 + ₱20" — the first paid place, for the card. */
$hfpFirst = static function (array $rows) use ($hfpNum): string {
    $rows=array_map(static fn($r)=>['place'=>(int)$r['place'],'type'=>(string)$r['reward_type'],'amount'=>(float)$r['reward_amount'],'cash'=>(float)($r['cash_amount']??0),'active'=>(int)$r['active']],$rows);
    if(class_exists('PulseService'))$rows=PulseService::prizeSchedule($rows);
    foreach($rows as $r)if($r['place']===1&&$r['active']&&($r['amount']>0||$r['cash']>0))
        return ($r['type']==='cash'?$hfpNum($r['amount']):number_format($r['amount'])).' '.($r['type']==='cash'?'cash':($r['type']==='streak'?'streak':'pts')).($r['cash']>0?' + ₱'.$hfpNum($r['cash']):'');
    return 'no prize set';
};
$hfpPaid = static fn(array $rows): int => count(array_filter($rows, static fn($r) => (int) $r['active'] === 1 && ((float) $r['reward_amount'] > 0 || (float) $r['cash_amount'] > 0)));
// Ad Bonus Pool + make-good (2026-10-19). Read-only.
$hfpPoolOn = class_exists('PulseService') && method_exists('PulseService', 'adPoolSettings') ? PulseService::adPoolSettings()['enabled'] : false;
$hfpMissing = 0;
try { if (isset($hfpDb)) $hfpMissing = (int) $hfpDb->query("SELECT COUNT(*) FROM hf_rank_payouts p JOIN hf_users u ON u.id = p.user_id WHERE COALESCE(u.is_dummy,0) = 0 AND p.status IN ('unmet','held') AND (p.reward_amount > 0 OR p.cash_amount > 0)")->fetchColumn(); }
catch (Throwable $e) { $hfpMissing = 0; }

$hfpCards = '<button type="button" class="kr-card" data-kr-open="plSolo"><span class="kr-card-ico">🎧</span><span class="kr-card-copy"><b>Pulse · Solo weekly</b><small>Open to everyone · 1st ' . dashEscape($hfpFirst($hfpRows['weekly'])) . ' · ' . $hfpPaid($hfpRows['weekly']) . ' paid places</small></span><i>' . (!empty($hfpCfg['weekly_enabled']) ? 'On' : 'Off') . '</i></button>'
    . '<button type="button" class="kr-card" data-kr-open="plAdPool"><span class="kr-card-ico">📺</span><span class="kr-card-copy"><b>Ad Bonus Pool</b><small>Confirmed ads fund Points and Hearn Cash. Ranks 1–3 share 30%; remaining paid ranks share 70%.</small></span><i>' . ($hfpPoolOn ? 'On' : 'Off') . '</i></button>'
    . '<button type="button" class="kr-card" data-kr-open="plMakeGood"><span class="kr-card-ico">🧾</span><span class="kr-card-copy"><b>Missing prizes</b><small>Prizes listeners were shown but never received (old minimum scores, held). Pay them once.</small></span><i>' . ($hfpMissing ? number_format($hfpMissing) . ' to pay' : 'All paid') . '</i></button>'
    . '<button type="button" class="kr-card" data-kr-open="plResults" data-pl-results="pulsew"><span class="kr-card-ico">🏆</span><span class="kr-card-copy"><b>Pulse results &amp; payouts</b><small>Every closed Pulse week — paid, held or missed.</small></span><i>Open</i></button>';
endif;

/* First pass: the cards only. */
if (!empty($hfpCardsOnly)) return;

/* Second pass: the modals and their script (after the page's card grid). */
foreach (['weekly' => ['plSolo', 'SOLO · WEEKLY', 'Solo prizes', 'Open to everyone. Score = the week\'s collected Pulse runs (Monday–Sunday, Manila). Settles on Monday.']]
         as $hfpB => [$hfpId, $hfpKick, $hfpTitle, $hfpHelp]):
    $hfpAll = $hfpFill($hfpRows[$hfpB]);
    $hfpCalc = [];
    if (class_exists('PulseService')) foreach (PulseService::prizeSchedule(array_map(static fn($r) => ['place' => (int) $r['place'], 'type' => (string) $r['reward_type'], 'amount' => (float) $r['reward_amount'], 'cash' => (float) ($r['cash_amount'] ?? 0), 'active' => (int) $r['active']], array_values($hfpAll))) as $hfpC) $hfpCalc[(int) $hfpC['place']] = (float) $hfpC['amount'];
    $hfpBand = $hfpAll[11];
?>
<div class="dash-modal kr-modal" id="<?=$hfpId?>" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span><?=$hfpKick?></span><h3><?=$hfpTitle?></h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
<?php if ($hfpError): ?><div class="notice danger"><?=dashEscape($hfpError)?></div><?php else: ?>
<form class="panel hfb hfb-dense hfb-prizes" data-hf-board="pulse_<?=$hfpB?>" data-hf-own>
  <div class="section-title"><div><h3>Board</h3><p><?=$hfpHelp?></p></div>
    <div class="management-head-actions"><button class="button primary" type="submit">Save</button></div></div>
  <div class="hfb-switches">
    <label>Ranking<select name="pulse_<?=$hfpB?>_enabled"><option value="1"<?=!empty($hfpCfg[$hfpB . '_enabled']) ? ' selected' : ''?>>On — shown and settled</option><option value="0"<?=empty($hfpCfg[$hfpB . '_enabled']) ? ' selected' : ''?>>Off — hidden</option></select></label>
    <label>Prize payment<select name="pulse_<?=$hfpB?>_autopay"><option value="1"<?=!empty($hfpCfg[$hfpB . '_autopay']) ? ' selected' : ''?>>Automatic on Monday</option><option value="0"<?=empty($hfpCfg[$hfpB . '_autopay']) ? ' selected' : ''?>>Hold for my review</option></select></label>
  </div>
  <div class="table-wrap"><table class="hfb-table">
    <thead><tr><th>Place</th><th>Pays</th><th>Prize</th><th>+ Hearn Cash ₱</th><th class="hfb-on">On</th></tr></thead>
    <tbody>
      <?php for ($p = 1; $p <= 10; $p++) echo $hfpRow($hfpAll[$p], $hfpCalc[$p] ?? null); ?>
      <tr class="hfb-band" data-band-for="#<?=$hfpId?>Band">
        <td class="hfb-name"><b>#11–30</b><small data-band-note>Budget per place</small></td>
        <td data-l="Pays"><?=$hfpType((string) $hfpBand['reward_type'], 'data-band-f="reward_type"')?></td>
        <td data-l="Amount each"><input type="number" step="0.01" min="0" data-band-f="reward_amount" value="<?=$hfpNum($hfpBand['reward_amount'])?>" aria-label="Places 11–30 amount each"></td>
        <td data-l="+ Hearn Cash ₱"><input type="number" step="0.01" min="0" data-band-f="cash_amount" value="<?=$hfpNum($hfpBand['cash_amount'] ?? 0)?>" aria-label="Places 11–30 Hearn Cash each"></td>
        <td class="hfb-on"><input type="checkbox" data-band-f="active"<?=!empty($hfpBand['active']) ? ' checked' : ''?> aria-label="Places 11–30 on"></td>
      </tr>
    </tbody></table></div>
  <details class="hfb-more"><summary>Fine-tune places 11–30 one by one</summary>
    <div class="table-wrap"><table class="hfb-table"><tbody id="<?=$hfpId?>Band">
      <?php for ($p = 11; $p <= 30; $p++) echo $hfpRow($hfpAll[$p], $hfpCalc[$p] ?? null); ?>
    </tbody></table></div></details>
  <p class="hfb-help">A place set on its own pays exactly the Points you enter here (e.g. #1 = 3,000) and the app shows that amount. Places that share one amount (#11–30, or several Top 10 places) are spread a little so each place pays more than the one below — the band's total stays the same. Cash and streak prizes, and the extra Hearn Cash on a place, are paid exactly as set. The Ad Bonus Pool adds Points and Hearn Cash on top as ads are watched. Points (or the selected reward type) and Hearn Cash are paid together to real listeners only. Switch a place off or set both amounts to zero to offer no prize there. Automatic payment credits the account on settlement; manual review holds the prize until you release it.</p>
  <div class="form-message"></div>
</form>
<?php endif ?>
</div></section></div>
<?php endforeach; ?>

<div class="dash-modal kr-modal" id="plAdPool" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>PULSE · SOLO WEEKLY</span><h3>Ad Bonus Pool</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
<form class="panel hfb" id="plPoolForm">
  <div class="section-title"><div><h3>How it works</h3><p>Configured Points amounts fund a decreasing Points ladder (their total is preserved); Hearn Cash and streak prizes stay as set. Every <b>confirmed ad</b> watched in Hearnify this week — a valued Monetag ad, or a served RichAds / AdsGram rewarded ad — adds to the Solo weekly prizes, including the ranking page's own <b>Watch ad · grow the prizes</b> button (ten-minute cooldown and 10-video daily limit per user; resets at midnight Manila). Per 1,000 ads, the current Watch Value (Company → Watch Value) funds half as Points and half as Hearn Cash, using the configured Points-per-₱ and ₱-per-US$ rates; the live tiles show the exact amounts. Each listener's first <b>50 ads a day</b> fund in full; after that each ad funds less and less (scores never change). When the week closes, <b>ranks 1–3 share 30% and the remaining paid ranks share 70%</b> of both pools, on top of each place's configured prize. Rewards decrease at every paid position: #1 &gt; #2 &gt; #3 &gt; #4, continuing down the ranking. Small boards adjust the group split to maintain this order. Rounding is kept to whole Points and hundredths of Hearn Cash.</p></div>
    <div class="management-head-actions"><button class="button primary" type="submit">Save</button></div></div>
  <div id="plPoolLive"><p class="wz-muted">Loading this week's pool…</p></div>
  <div class="hfb-switches">
    <label>Ad Bonus Pool<select name="enabled"><option value="1">On — ads grow this week's prizes</option><option value="0">Off — configured prizes only</option></select></label>
    <label>US$ per 1,000 confirmed ads<input name="usd_per_1000" type="number" min="0" max="100" step="0.01"></label>
    <label>₱ per US$<input name="php_per_usd" type="number" min="1" max="1000" step="0.01"></label>
    <label>Paid places (up to)<input name="places" type="number" min="3" max="100" step="1"></label>
  </div>
  <p class="hfb-help">Points per ₱ follow Hearnify's economy setting (Rewards → Points per ₱). Shares are paid as Points under their own ledger reference, once.</p>
  <div class="form-message"></div>
</form>
</div></section></div>

<div class="dash-modal kr-modal" id="plMakeGood" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>PAY WHAT WAS SHOWN</span><h3>Missing prizes</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
  <div class="notice">Listeners finished in these places but were never paid under older rules — a <b>minimum score / minutes</b> left the place “unmet”, or the prize was <b>held</b> (autopay off). Managed (dummy) accounts are never included. Each prize is paid exactly once and the listener sees it in Hearnify.</div>
  <div class="panel" id="plMakeGoodBody"><p class="wz-muted">Scanning…</p></div>
</div></section></div>

<div class="dash-modal kr-modal" id="plResults" aria-hidden="true"><div class="modal-backdrop" data-kr-close></div>
<section class="modal-dialog wide"><header><div><span>RESULTS</span><h3>Closed Pulse weeks</h3></div><button type="button" class="icon-button" data-kr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
  <div class="hfr-tabs"><?php foreach (['pulsew' => 'Pulse · Solo', 'pulsef' => 'Archived invite payouts'] + ($hfpRetiredHeld ? ['weekly' => 'Archived listening payouts', 'monthly' => 'Archived league payouts'] : []) as $k => $l): ?><button type="button" class="button ghost" data-pl-results-tab="<?=$k?>"><?=$l?></button><?php endforeach ?></div>
  <?php if ($hfpRetiredHeld): ?><p class="hfb-help"><?=$hfpRetiredHeld?> prize<?=$hfpRetiredHeld === 1 ? '' : 's'?> from the retired boards still wait<?=$hfpRetiredHeld === 1 ? 's' : ''?> for you — pay them from their tab.</p><?php endif ?>
  <div data-pl-results-box class="panel"><p class="wz-muted">Choose a board.</p></div>
</div></section></div>
<style>.hfr-period{margin:0 0 10px;padding:10px 12px;border:1px solid rgba(127,127,160,.28);border-radius:12px}.hfr-period summary{cursor:pointer;line-height:1.6}.hfr-period .table-wrap{margin-top:8px}.hfr-period .button{margin-top:10px}.hfr-tabs{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 10px}</style>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const post=async p=>{const r=await fetch('api/hearnify/pulse.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};
/* These boards save to the Pulse API on whichever page shows them; bound first,
   so a page's own generic binding (hf-board.js binds a form once) leaves them alone. */
const done={pulse_weekly:'Solo prizes saved'};
document.querySelectorAll('form[data-hf-own]').forEach(f=>HfBoard.bind(f,{csrf:CSRF,url:'api/hearnify/pulse.php',done:done[f.dataset.hfBoard]||'Saved'}));
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const nf=v=>Number(v||0).toLocaleString();
const tone={paid:'safe',held:'watch',pending:'watch',unmet:''};
async function loadResults(board){
  const box=document.querySelector('[data-pl-results-box]');if(!box)return;
  document.querySelectorAll('[data-pl-results-tab]').forEach(t=>t.classList.toggle('primary',t.dataset.plResultsTab===board));
  box.innerHTML='<p class="wz-muted">Loading…</p>';
  let j;try{j=await post({operation:'results',board});}catch(_){j={success:false};}
  if(!j.success){box.innerHTML=`<p class="wz-muted">${esc(j.message||'Could not load.')}</p>`;return;}
  const periods=j.periods||[];
  if(!periods.length){box.innerHTML='<p class="wz-muted">No week of this board has closed yet.</p>';return;}
  const unit=board==='weekly'?'Minutes':board==='monthly'?'Friends':'Score';
  const val=s=>board==='weekly'?s.minutes:board==='monthly'?s.invites:s.score;
  box.innerHTML=periods.map((p,i)=>{const pays=p.payouts||[],held=pays.filter(x=>x.status==='held').length;
    const body=`<div class="table-wrap"><table class="data"><thead><tr><th>#</th><th>Who</th><th class="hfr-num">${unit}</th><th>Prize</th></tr></thead><tbody>
      ${(Array.isArray(p.standings)?p.standings:[]).map(s=>{const pay=pays.find(x=>Number(x.user_id)===Number(s.uid)),saved=s.prize&&typeof s.prize==='object'?s.prize:{},type=String(saved.type||'points'),amount=Number(saved.amount||0),bonus=Number(s.bonus??saved.bonus??0),cash=Number(saved.cash||0),hasFrozen=amount>0||bonus>0||cash>0;
        const fallback=[amount?nf(amount+(type==='points'?bonus:0))+' '+type:'',bonus&&type!=='points'?nf(bonus)+' Points':'',cash?'₱'+nf(cash):''].filter(Boolean).join(' + ');
        const fallbackStatus=s.payout_status==='unmet'?'unmet':hasFrozen?'pending':'';
        const recorded=pay?`#${nf(pay.rank_position)} · ${nf(Number(pay.reward_amount)+(pay.reward_type==='points'?Number(pay.bonus_points||0):0))} ${esc(pay.reward_type)}${pay.reward_type!=='points'&&Number(pay.bonus_points||0)>0?' + '+nf(pay.bonus_points)+' Points':''}${Number(pay.cash_amount||0)>0?' + ₱'+nf(pay.cash_amount):''} <span class="badge ${tone[pay.status]||''}">${esc(String(pay.status).toUpperCase())}</span>${pay.note?`<br><small class="wz-muted">${esc(pay.note)}</small>`:''}`:'';
        const frozen=hasFrozen?`${fallback} <span class="badge ${tone[fallbackStatus]||''}">${esc(fallbackStatus.toUpperCase())}</span><br><small class="wz-muted">${fallbackStatus==='pending'?'Frozen prize awaiting payout record.':'This position did not qualify for a prize.'}</small>`:'<span class="wz-muted">No prize configured</span>';
        return `<tr><td>${nf(s.rank)}</td><td><span>${esc(s.name)}${s.bot?' <span class="badge">BOT</span>':''}</span></td><td class="hfr-num">${nf(val(s))}</td><td><span class="hfr-prize">${recorded||frozen}</span></td></tr>`;}).join('')||'<tr><td colspan="4" class="wz-muted">Nobody played.</td></tr>'}
      </tbody></table></div>`;
    return `<details class="hfr-period"${i===0?' open':''}><summary><b>${esc(p.key)}</b> <span class="wz-muted">${esc(String(p.starts_at).slice(0,10))} → ${esc(String(p.ends_at).slice(0,10))} · ${nf(p.participants)} ranked</span>${held?` <span class="badge watch">${held} HELD</span>`:''}</summary>${body}
      ${held?`<button type="button" class="button primary" data-release="${esc(board)}|${esc(p.key)}">Pay ${held} held prize${held===1?'':'s'}</button>`:''}</details>`;}).join('');
  box.querySelectorAll('[data-release]').forEach(b=>b.onclick=()=>{const [bd,key]=b.dataset.release.split('|');WaizUX.run({trigger:b,label:'Paying',done:'Prizes paid',fail:'Could not pay them',
    confirm:{tone:'primary',icon:'bolt',kicker:'RELEASE PRIZES',title:`Pay every held prize of ${key}?`,message:'Each winner is credited now and sees it the next time they open Hearnify.',confirmText:'Pay now'},
    task:async()=>{const j=await post({operation:'release_held',board:bd,period_key:key});if(!j.success)throw new Error(j.message||'Could not pay.');return j;},after:()=>loadResults(bd)});});
}
document.querySelectorAll('[data-pl-results]').forEach(b=>b.addEventListener('click',()=>loadResults(b.dataset.plResults)));

/* Ad Bonus Pool */
const BOARD={pulsew:'Pulse · Solo',pulsef:'Pulse · Friends',weekly:'Listening chart',monthly:'Invite league',roomw:'Rooms weekly',roomm:'Rooms monthly'};
async function loadPool(){
  const box=document.getElementById('plPoolLive'),f=document.getElementById('plPoolForm');if(!box||!f)return;
  const j=await post({operation:'adpool'}).catch(()=>({success:false}));
  if(!j.success){box.innerHTML=`<p class="wz-muted">${esc(j.message||'Could not load.')}</p>`;return;}
  const s=j.settings||{},p=j.pool||{},sh=j.shares||[],cash=j.cash_shares_php||[];
  f.elements.enabled.value=s.enabled?'1':'0';f.elements.usd_per_1000.value=s.usd_per_1000;f.elements.php_per_usd.value=s.php_per_usd;f.elements.places.value=s.places;
  box.innerHTML=`<div class="management-summary"><article><small>This week (${esc(j.period||'')})</small><strong>${nf(p.ads)}</strong><span>confirmed ads</span></article>
    <article><small>Points pool</small><strong class="metric-good">${nf(p.points)}</strong><span>Points · ≈ ₱${nf(p.peso)}</span></article>
    <article><small>Hearn Cash pool</small><strong class="metric-good">₱${nf(p.cash_pool_php)}</strong><span>paid with weekly prizes</span></article>
    <article><small>Per 1,000 ads</small><strong>${nf(p.per_1000)} pts + ₱${nf(p.cash_per_1000_php)}</strong><span>based on current Watch Value</span></article></div>
    ${sh.length?`<p class="wz-muted" style="margin:6px 0 12px">If the week closed now: ${sh.slice(0,6).map((v,i)=>`#${i+1} +${nf(v)} pts + ₱${nf(cash[i]||0)}`).join(' · ')}${sh.length>6?' …':''} · ${nf(j.participants)} listeners</p>`:''}`;
}
const pf=document.getElementById('plPoolForm');
if(pf)pf.addEventListener('submit',async e=>{e.preventDefault();const msg=pf.querySelector('.form-message');msg.textContent='';msg.className='form-message';
  const settings={enabled:Number(pf.elements.enabled.value),usd_per_1000:Number(pf.elements.usd_per_1000.value),php_per_usd:Number(pf.elements.php_per_usd.value),places:Number(pf.elements.places.value)};
  const o=await WaizUX.run({trigger:e.submitter,label:'Saving',done:'Saved',fail:'Could not save',task:async()=>{const j=await post({operation:'adpool_save',settings});if(!j.success)throw new Error(j.message||'Could not save.');return j;}});
  if(o.ok){msg.className='form-message success';msg.textContent=o.result.message||'Saved.';loadPool();}else if(o.error){msg.className='form-message error';msg.textContent=o.error.message;}});

/* Missing prizes */
async function loadMakeGood(){
  const box=document.getElementById('plMakeGoodBody');if(!box)return;box.innerHTML='<p class="wz-muted">Scanning…</p>';
  const j=await post({operation:'makegood_scan'}).catch(()=>({success:false}));
  if(!j.success){box.innerHTML=`<p class="wz-muted">${esc(j.message||'Could not scan.')}</p>`;return;}
  if(!Number(j.count)){box.innerHTML='<div class="notice success">Every prize shown to a real listener has been paid.</div>';return;}
  box.innerHTML=`<div class="management-summary">${(j.groups||[]).map(g=>`<article><small>${esc(BOARD[g.board]||g.board)} · ${esc(g.status)}</small><strong class="metric-warn">${nf(g.count)}</strong><span>${nf(g.points)} pts${Number(g.cash)?' · ₱'+nf(g.cash):''}${Number(g.tickets)?' · '+nf(g.tickets)+' tickets':''}</span></article>`).join('')}
    <article><small>Total</small><strong>${nf(j.points)}</strong><span>pts · ₱${nf(j.cash)} · ${nf(j.players)} listeners</span></article></div>
    <div class="table-wrap"><table class="data"><thead><tr><th>Week</th><th>#</th><th>Listener</th><th>Why</th><th style="text-align:right">To pay</th></tr></thead><tbody>
    ${(j.rows||[]).map(r=>`<tr><td>${esc(r.period_key)} <small class="wz-muted">${esc(BOARD[r.board]||r.board)}</small></td><td>${nf(r.rank)}</td><td>${esc(r.player)}</td><td>${esc(r.status==='held'?'Held (autopay was off)':'Unmet under an old minimum')}${r.note?`<br><small class="wz-muted">${esc(r.note)}</small>`:''}</td><td style="text-align:right">${[Number(r.amount)?nf(r.amount)+' '+esc(r.type):'',Number(r.cash)?'₱'+nf(r.cash):''].filter(Boolean).join(' + ')}</td></tr>`).join('')}
    </tbody></table></div>
    <div class="management-head-actions" style="margin-top:12px"><button type="button" class="button primary" id="plPayMissing">Pay ${nf(j.count)} missing prize${Number(j.count)===1?'':'s'}</button></div>`;
  document.getElementById('plPayMissing').onclick=e=>WaizUX.run({trigger:e.currentTarget,label:'Paying',done:'Paid',fail:'Could not pay',
    confirm:{tone:'primary',icon:'bolt',kicker:'PAY WHAT WAS SHOWN',title:`Pay ${nf(j.count)} missing prize${Number(j.count)===1?'':'s'} to ${nf(j.players)} listener${Number(j.players)===1?'':'s'}?`,
      message:`${nf(j.points)} Points and ₱${nf(j.cash)} Hearn Cash in total. Each prize is credited exactly once and the listener sees it in Hearnify. Managed accounts are not included.`,confirmText:'Pay them'},
    task:async()=>{const r=await post({operation:'makegood_pay'});if(!r.success)throw new Error(r.message||'Could not pay.');return r;},after:()=>loadMakeGood()});
}
document.querySelectorAll('[data-kr-open="plAdPool"]').forEach(b=>b.addEventListener('click',loadPool));
document.querySelectorAll('[data-kr-open="plMakeGood"]').forEach(b=>b.addEventListener('click',loadMakeGood));
document.querySelectorAll('[data-pl-results-tab]').forEach(b=>b.addEventListener('click',()=>loadResults(b.dataset.plResultsTab)));
})();
</script>

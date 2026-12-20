<?php
/**
 * Learnify → Rankings (replaced the Weekly Keys Ranking on 2026-09-11).
 *
 *   WEEKLY RANKING         each player's own new correct answers, Monday → Sunday.
 * Retired invite boards remain available in payout history only.
 *
 * Quiz and first-attempt exam answers count; ad-skips, the correction bonus
 * and 1v1 battles never do. Five tier budgets fund decreasing POINTS prizes for places 1–30 when a board
 * closes; Waiz Cash and XP are paid exactly as set for each place (2026-10-24). Settlement, payouts and every number here come from
 * shared/learnify-rankings.php — the same code the app runs.
 * One card per section, one modal per card; a save only touches its board.
 */
$wlrReady = function_exists('wlrSettings');
$wlrCfg = $wlrReady ? wlrSettings(true) : [];
$wlrLive = ['weekly' => ['period' => [], 'rows' => []]];
$wlrHeld = 0;
if ($wlrReady) {
    try {
        wlrSettleDue();
        $wlrLive['weekly'] = wlrLiveStandings('weekly', 30);
        $wlrHeld = (int) getDB()->query("SELECT COUNT(*) FROM waiz_rank_payouts WHERE status = 'held'")->fetchColumn();
    } catch (Throwable $e) { error_log('Rankings page: ' . $e->getMessage()); }
}
$wlrBoards = ['weekly' => 'Weekly Ranking'];
// Ad Bonus Pool + make-good (2026-10-19)
$wlrPool = ['enabled' => false, 'ads' => 0, 'points' => 0, 'peso' => 0];
$wlrMissing = ['count' => 0, 'points' => 0, 'players' => 0];
if ($wlrReady && function_exists('wlrAdPool')) {
    try {
        $wlrPool = wlrAdPool(getDB(), wlrWeek());
        $mg = wlrMakeGoodScan(null, 1);
        $wlrMissing = ['count' => array_sum(array_column($mg['kinds'], 'count')), 'points' => (int) $mg['total_points'], 'players' => (int) $mg['players']];
    } catch (Throwable $e) { error_log('Rankings page pool: ' . $e->getMessage()); }
}
?>
<style>
.wlr-tier-table{width:100%;border-collapse:separate;border-spacing:0 6px}
.wlr-tier-table th{font-size:11px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;opacity:.7;text-align:left;padding:0 6px}
.wlr-tier-table td{padding:0 6px;vertical-align:middle}
.wlr-tier-table input[type=number]{width:100%;min-width:72px}
.wlr-tier-name b{display:block}.wlr-tier-name small{opacity:.7}
.wlr-switches{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin:0 0 12px}
.wlr-two{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px}
.wlr-standings{list-style:none;margin:8px 0 0;padding:0;display:grid;gap:5px}
.wlr-standings li{display:grid;grid-template-columns:36px minmax(0,1fr) auto;gap:8px;align-items:center;padding:7px 10px;border:1px solid rgba(127,127,160,.25);border-radius:10px;font-size:13px}
.wlr-standings li b{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.wlr-standings li small{opacity:.7}
.wlr-period{margin:0 0 10px;padding:10px 12px;border:1px solid rgba(127,127,160,.28);border-radius:12px}
.wlr-period summary{cursor:pointer;line-height:1.6}
.wlr-period .table-wrap{margin-top:8px}
.wlr-period .button{margin-top:10px}
.wlr-tabs{display:flex;gap:6px;margin:0 0 12px}
.wlr-tabs button.on{outline:2px solid currentColor}
</style>

<div class="management-head">
  <div><span class="hero-kicker">LEARNIFY · ECONOMY</span><h2>Rankings</h2>
  <p><b>Weekly</b> ranks each player's own new correct answers, Monday to Sunday (Manila). Quiz and first-attempt exam answers count; ad-skips, the correction bonus and <b>1v1 battles never do</b>. Places 1–30 receive decreasing calculated <b>Points</b> when a week closes (configured Waiz Cash and XP stay in place), <b>plus the Ad Bonus Pool</b>: confirmed ads fund both Points and Waiz Cash, split evenly from the current Watch Value. Both parts are shared 30% among the top three and 70% among remaining paid ranks, with a larger share for every higher place.</p></div>
  <div class="management-head-actions"><button class="button ghost" type="button" id="wlrSettleNow">Settle closed periods now</button></div>
</div>

<?php if (!$wlrReady): ?>
<div class="notice danger">The rankings engine (shared/learnify-rankings.php) is not loaded. Upload it with functions.php.</div>
<?php else: ?>
<div class="notice">Ranking prizes pay each final position its calculated Points plus the Waiz Cash and XP set for its tier. Activity earning limits do not reduce these prizes.</div>
<section class="management-summary">
  <?php foreach ($wlrBoards as $b => $name): $p = $wlrLive[$b]['period']; $on = !empty($wlrCfg[$b]['enabled']); $closed = !empty($wlrLive[$b]['closed']); ?>
  <article><small><?=$name?></small><strong><?=number_format(count($wlrLive[$b]['rows']))?></strong><span><?=dashEscape((string) ($p['label'] ?? ''))?> · <?=$closed ? 'closed' : ($on ? 'on' : 'off')?> · autopay <?=!empty($wlrCfg[$b]['autopay']) ? 'on' : 'off'?></span></article>
  <?php endforeach ?>
  <article><small>Held prizes</small><strong class="<?=$wlrHeld ? 'metric-warn' : 'metric-good'?>"><?=number_format($wlrHeld)?></strong><span>waiting for your release</span></article>
  <article><small>Ad bonus pool · this week</small><strong class="metric-good"><?=number_format((int) $wlrPool['points'])?></strong><span><?=number_format((int) $wlrPool['ads'])?> confirmed ads · ≈ ₱<?=number_format((float) $wlrPool['peso'], 2)?><?=$wlrPool['enabled'] ? '' : ' · off'?></span></article>
  <article><small>Missing prizes</small><strong class="<?=$wlrMissing['count'] ? 'metric-warn' : 'metric-good'?>"><?=number_format((int) $wlrMissing['count'])?></strong><span><?=number_format((int) $wlrMissing['points'])?> pts · <?=number_format((int) $wlrMissing['players'])?> players</span></article>
</section>

<div class="kr-grid">
  <button type="button" class="kr-card" data-wlr-open="wlrWeekly"><span class="kr-card-ico">⚡</span><span class="kr-card-copy"><b>Weekly Ranking prizes</b><small>1st, 2nd, 3rd, 4–10, 11–30 — Points, Waiz Cash and XP, paid by final position.</small></span><i><?=!empty($wlrLive['weekly']['closed']) ? 'Closed' : (!empty($wlrCfg['weekly']['enabled']) ? 'On' : 'Off')?></i></button>
  <button type="button" class="kr-card" data-wlr-open="wlrAdPool"><span class="kr-card-ico">📺</span><span class="kr-card-copy"><b>Ad Bonus Pool</b><small>Confirmed ads fund Points and Waiz Cash. Ranks 1–3 share 30%; remaining paid ranks share 70%.</small></span><i><?=$wlrPool['enabled'] ? number_format((int) $wlrPool['points']) . ' pts · ' . number_format((float) ($wlrPool['cash_pool_wc'] ?? 0), 2) . ' WC' : 'Off'?></i></button>
  <button type="button" class="kr-card" data-wlr-open="wlrMakeGood"><span class="kr-card-ico">🧾</span><span class="kr-card-copy"><b>Missing prizes</b><small>Prizes players were shown but never fully received (old minimums, held, old daily limit). Pay them once.</small></span><i><?=$wlrMissing['count'] ? number_format((int) $wlrMissing['count']) . ' to pay' : 'All paid'?></i></button>
  <button type="button" class="kr-card" data-wlr-open="wlrLive"><span class="kr-card-ico">📊</span><span class="kr-card-copy"><b>Live standings</b><small>This week's correct answers, with real usernames and ids.</small></span><i>Open</i></button>
  <button type="button" class="kr-card" data-wlr-open="wlrResults" data-wlr-results="weekly"><span class="kr-card-ico">🏆</span><span class="kr-card-copy"><b>Results &amp; payouts</b><small>Every closed week — paid, held or missed.</small></span><i><?=$wlrHeld ? number_format($wlrHeld) . ' held' : 'Open'?></i></button>
</div>

<?php foreach ($wlrBoards as $b => $name): $c = $wlrCfg[$b]; $closed = !empty($wlrLive[$b]['closed']); ?>
<div class="dash-modal kr-modal" id="wlr<?=ucfirst($b)?>" aria-hidden="true"><div class="modal-backdrop" data-wlr-close></div>
<section class="modal-dialog wide"><header><div><span>WEEKLY</span><h3><?=$name?></h3></div><button type="button" class="icon-button" data-wlr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
<form class="panel" data-wlr-board="<?=$b?>">
  <div class="section-title"><div><h3>Board</h3><p>Runs Monday 00:00 to Sunday 23:59 (Manila). A player scores their own new correct answers.</p></div>
    <div class="management-head-actions"><button class="button ghost" type="button" data-wlr-close-board="<?=$b?>"<?=$closed ? ' disabled' : ''?>><?=$closed ? 'Closed for this period' : 'Close current ranking'?></button><button class="button primary" type="submit">Save</button></div></div>
  <?php if ($closed): ?><div class="notice danger"><b>This ranking is closed.</b> Its standings and prizes are frozen. Member controls and matching Auto Bot drops are disabled until the next week, which opens automatically.</div><?php endif ?>
  <div class="wlr-switches">
    <label>Ranking<select name="enabled"><option value="1"<?=$c['enabled'] ? ' selected' : ''?>>On — shown in the app and settled</option><option value="0"<?=!$c['enabled'] ? ' selected' : ''?>>Off — hidden, nothing settles</option></select></label>
    <label>Prize payment<select name="autopay"><option value="1"<?=$c['autopay'] ? ' selected' : ''?>>Automatic when the board closes</option><option value="0"<?=!$c['autopay'] ? ' selected' : ''?>>Hold for my review</option></select></label>
    <?php /* Places 31–100 (answer conversion) retired 2026-11-15: the ranking is places 1–30 only. */ ?>
  </div>
  <div class="table-wrap"><table class="wlr-tier-table">
    <thead><tr><th>Places</th><th>Points budget / place</th><th>Waiz Cash / place</th><th>XP / place</th><th>On</th></tr></thead>
    <tbody>
    <?php foreach ($c['tiers'] as $key => $t): ?>
      <tr data-tier="<?=dashEscape($key)?>">
        <td class="wlr-tier-name"><b>#<?=$t['rank_from'] === $t['rank_to'] ? $t['rank_from'] : $t['rank_from'] . '–' . $t['rank_to']?></b><small><?=dashEscape($t['label'])?></small></td>
        <td><input type="number" min="0" step="1" data-f="points" value="<?=(int) $t['points']?>" aria-label="Points"></td>
        <td><input type="number" min="0" step="0.01" data-f="wc" value="<?=dashEscape((string) $t['wc'])?>" aria-label="Waiz Cash"></td>
        <td><input type="number" min="0" step="1" data-f="xp" value="<?=(int) $t['xp']?>" aria-label="XP"></td>
        <td><input type="checkbox" data-f="active" <?=$t['active'] ? 'checked' : ''?> aria-label="Tier on"></td>
      </tr>
    <?php endforeach ?>
    </tbody></table></div>
  <p class="ranking-help">Points: a tier with one place pays exactly what you enter here (e.g. #1 = 5,000) and the app shows that amount. A tier with several places (Top 10, Top 30) is spread a little so each place pays more than the one below — the tier's total stays the same. Configured Waiz Cash and XP are paid exactly as set for every place in a tier. Only real players rank. Final rewards pay in full outside activity earning limits.<?=$b === 'weekly' ? ' The Ad Bonus Pool adds its Points and Waiz Cash shares on top of each place\'s configured prize.' : ''?></p>
  <div class="form-message"></div>
</form>
</div></section></div>
<?php endforeach ?>

<div class="dash-modal kr-modal" id="wlrLive" aria-hidden="true"><div class="modal-backdrop" data-wlr-close></div>
<section class="modal-dialog wide"><header><div><span>RIGHT NOW</span><h3>Live standings</h3></div><button type="button" class="icon-button" data-wlr-close aria-label="Close">×</button></header>
<div class="kr-modal-body"><div class="wlr-two">
<?php foreach ($wlrBoards as $b => $name): $rows = $wlrLive[$b]['rows']; ?>
  <section class="panel compact"><div class="section-title"><div><h3><?=$name?></h3><p><?=dashEscape((string) ($wlrLive[$b]['period']['label'] ?? ''))?> · top <?=count($rows)?></p></div></div>
  <?php if (!$rows): ?><div class="empty-cell">Nobody has scored yet.</div><?php else: ?>
  <ol class="wlr-standings"><?php foreach ($rows as $r): ?>
    <li><strong>#<?=(int) $r['rank']?></strong><span><b><?=dashEscape((string) $r['username'])?></b><small> · id <?=(int) $r['user_id']?></small></span><span><?=number_format((int) $r['score'])?> ✓</span></li>
  <?php endforeach ?></ol>
  <?php endif ?></section>
<?php endforeach ?>
</div></div></section></div>

<div class="dash-modal kr-modal" id="wlrAdPool" aria-hidden="true"><div class="modal-backdrop" data-wlr-close></div>
<section class="modal-dialog wide"><header><div><span>WEEKLY RANKING</span><h3>Ad Bonus Pool</h3></div><button type="button" class="icon-button" data-wlr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
<form class="panel" id="wlrPoolForm">
  <div class="section-title"><div><h3>How it works</h3><p>Every <b>confirmed ad</b> watched in Learnify this week — a valued Monetag ad, or a served AdsGram / RichAds rewarded ad — adds to the Weekly Ranking prizes, including the ranking page's own <b>Watch ad · grow the prizes</b> button (ten-minute cooldown and 10-video daily limit per user; resets at midnight Manila). Per 1,000 ads, the current Watch Value (Company → Watch Value) funds half as Points and half as Waiz Cash, converted using the current Points-per-₱ and ₱-per-US$ settings; the live tiles show the exact amounts. Each player's first <b>50 ads a day</b> fund in full; after that each ad funds less and less (scores never change). When the week closes, <b>ranks 1–3 share 30% and the remaining paid ranks share 70%</b> of both pools. Rewards decrease at every paid position: #1 &gt; #2 &gt; #3 &gt; #4, continuing down the ranking. Small boards adjust the group split to maintain this order. Rounding is kept to whole Points and hundredths of Waiz Cash.</p></div>
    <div class="management-head-actions"><button class="button primary" type="submit">Save</button></div></div>
  <div class="wlr-live-pool" id="wlrPoolLive"><p class="wz-muted">Loading this week's pool…</p></div>
  <div class="wlr-switches">
    <label>Ad Bonus Pool<select name="enabled"><option value="1">On — ads grow this week's prizes</option><option value="0">Off — configured prizes only</option></select></label>
    <label>US$ per 1,000 confirmed ads<input name="usd_per_1000" type="number" min="0" max="100" step="0.01"></label>
    <label>₱ per US$<input name="php_per_usd" type="number" min="1" max="1000" step="0.01"></label>
    <label>Points per ₱<input name="points_per_php" type="number" min="1" step="1"></label>
    <label>Paid places (up to · the ranking pays 1–30)<input name="places" type="number" min="3" max="30" step="1"></label>
  </div>
  <div class="form-message"></div>
</form>
</div></section></div>

<div class="dash-modal kr-modal" id="wlrMakeGood" aria-hidden="true"><div class="modal-backdrop" data-wlr-close></div>
<section class="modal-dialog wide"><header><div><span>PAY WHAT WAS SHOWN</span><h3>Missing prizes</h3></div><button type="button" class="icon-button" data-wlr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
  <div class="notice">Players saw these prizes for their final place but never fully received them under older rules: a <b>per-place minimum</b> that left the place “unmet”, <b>held</b> prizes (autopay was off) and Points cut by the old <b>daily earning limit</b>. Managed (dummy) accounts are never included. Each prize is paid exactly once by the Learnify app and the player is told.</div>
  <div class="panel" id="wlrMakeGoodBody"><p class="wz-muted">Scanning…</p></div>
</div></section></div>

<div class="dash-modal kr-modal" id="wlrResults" aria-hidden="true"><div class="modal-backdrop" data-wlr-close></div>
<section class="modal-dialog wide"><header><div><span>SETTLED</span><h3>Results &amp; payouts</h3></div><button type="button" class="icon-button" data-wlr-close aria-label="Close">×</button></header>
<div class="kr-modal-body">
  <div class="wlr-tabs"><button type="button" class="button ghost on" data-wlr-tab="weekly">Weekly</button><button type="button" class="button ghost" data-wlr-tab="monthly">Archived invite payouts</button></div>
  <div id="wlrResultsBody"><p class="wz-muted">Loading…</p></div>
</div></section></div>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>,$=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const nf=v=>Number(v||0).toLocaleString(undefined,{maximumFractionDigits:2});
const post=async p=>{const r=await fetch('api/waizearn-management.php',{method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});
  const j=await r.json().catch(()=>({success:false,message:'The server did not answer.'}));
  if(!j.success)throw new Error(j.message||'That could not be completed.');return j;};
const open=id=>{const m=$(id);if(!m)return;m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{m.classList.remove('open');m.setAttribute('aria-hidden','true');});document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-wlr-open]').forEach(b=>b.onclick=()=>{open(b.dataset.wlrOpen);if(b.dataset.wlrResults)loadResults(b.dataset.wlrResults);
  if(b.dataset.wlrOpen==='wlrAdPool')loadPool();if(b.dataset.wlrOpen==='wlrMakeGood')loadMakeGood();});

/* Ad Bonus Pool: live numbers + settings */
async function loadPool(){
  const box=$('wlrPoolLive'),f=$('wlrPoolForm');
  let j;try{j=await post({action:'ranking_adpool'});}catch(err){box.innerHTML=`<p class="wz-muted">${esc(err.message)}</p>`;return;}
  const s=j.settings||{},p=j.pool||{};
  f.elements.enabled.value=s.enabled?'1':'0';f.elements.usd_per_1000.value=s.usd_per_1000;f.elements.php_per_usd.value=s.php_per_usd;f.elements.points_per_php.value=s.points_per_php;f.elements.places.value=s.places;
  const sh=(j.shares||[]);
  const cash=(j.cash_shares_wc||[]);
  box.innerHTML=`<div class="management-summary"><article><small>This week (${esc(j.period||'')})</small><strong>${nf(p.ads)}</strong><span>confirmed ads</span></article>
    <article><small>Points pool</small><strong class="metric-good">${nf(p.points)}</strong><span>Points · ≈ ₱${nf(p.peso)}</span></article>
    <article><small>Waiz Cash pool</small><strong class="metric-good">${nf(p.cash_pool_wc)} WC</strong><span>≈ ₱${nf(p.cash_peso)}</span></article>
    <article><small>Per 1,000 ads</small><strong>${nf(p.per_1000)} pts + ${nf(p.cash_per_1000_wc)} WC</strong><span>based on current Watch Value</span></article></div>
    ${sh.length?`<p class="wz-muted" style="margin:6px 0 12px">If the week closed now: ${sh.slice(0,6).map((v,i)=>`#${i+1} +${nf(v)} pts + ${nf(cash[i]||0)} WC`).join(' · ')}${sh.length>6?' …':''} · ${nf(j.participants)} players</p>`:''}`;
}
const pf=$('wlrPoolForm');
if(pf)pf.addEventListener('submit',async e=>{e.preventDefault();const msg=pf.querySelector('.form-message');msg.textContent='';msg.className='form-message';
  const settings={enabled:Number(pf.elements.enabled.value),usd_per_1000:Number(pf.elements.usd_per_1000.value),php_per_usd:Number(pf.elements.php_per_usd.value),points_per_php:Number(pf.elements.points_per_php.value),places:Number(pf.elements.places.value)};
  const o=await WaizUX.run({trigger:e.submitter,label:'Saving',done:'Saved',fail:'Could not save',task:()=>post({action:'ranking_adpool_save',settings})});
  if(o.ok){msg.className='form-message success';msg.textContent=o.result.message||'Saved.';loadPool();}else if(o.error){msg.className='form-message error';msg.textContent=o.error.message;}});

/* Missing prizes: scan, then pay once */
const KIND={unmet:'Unmet under an old minimum',held:'Held (autopay was off)',short:'Paid short (old daily limit)'};
async function loadMakeGood(){
  const box=$('wlrMakeGoodBody');box.innerHTML='<p class="wz-muted">Scanning…</p>';
  let j;try{j=await post({action:'ranking_makegood_scan'});}catch(err){box.innerHTML=`<p class="wz-muted">${esc(err.message)}</p>`;return;}
  const k=j.kinds||{},n=Object.values(k).reduce((a,x)=>a+Number(x.count||0),0);
  if(!n){box.innerHTML='<div class="notice success">Every prize shown to a real player has been paid in full.</div>';return;}
  box.innerHTML=`<div class="management-summary">${Object.keys(KIND).map(key=>`<article><small>${KIND[key]}</small><strong class="${Number((k[key]||{}).count)?'metric-warn':'metric-good'}">${nf((k[key]||{}).count)}</strong><span>${nf((k[key]||{}).points)} pts${Number((k[key]||{}).wc)?' · '+nf(k[key].wc)+' WC':''}${Number((k[key]||{}).xp)?' · '+nf(k[key].xp)+' XP':''}</span></article>`).join('')}
    <article><small>Total</small><strong>${nf(j.total_points)}</strong><span>pts · ${nf(j.total_wc)} WC · ${nf(j.players)} players</span></article></div>
    <div class="table-wrap"><table class="data"><thead><tr><th>Week</th><th>#</th><th>Player</th><th>Why</th><th style="text-align:right">To pay</th></tr></thead><tbody>
    ${(j.rows||[]).map(r=>`<tr><td>${esc(r.period_key)} <small class="wz-muted">${esc(r.board)}</small></td><td>${nf(r.rank)}</td><td>${esc(r.player)}</td><td>${esc(KIND[r.kind]||r.kind)}${r.note?`<br><small class="wz-muted">${esc(r.note)}</small>`:''}</td><td style="text-align:right">${[Number(r.points)?nf(r.points)+' pts':'',Number(r.wc)?nf(r.wc)+' WC':'',Number(r.xp)?nf(r.xp)+' XP':''].filter(Boolean).join(' + ')}</td></tr>`).join('')}
    </tbody></table></div>
    <div class="management-head-actions" style="margin-top:12px"><button type="button" class="button primary" id="wlrPayMissing">Pay ${nf(n)} missing prize${n===1?'':'s'}</button></div>`;
  $('wlrPayMissing').onclick=e=>WaizUX.run({trigger:e.currentTarget,label:'Paying',done:'Queued',fail:'Could not pay',
    confirm:{tone:'primary',icon:'bolt',kicker:'PAY WHAT WAS SHOWN',title:`Pay ${nf(n)} missing prize${n===1?'':'s'} to ${nf(j.players)} player${Number(j.players)===1?'':'s'}?`,
      message:`${nf(j.total_points)} Points${Number(j.total_wc)?', '+nf(j.total_wc)+' Waiz Cash':''}${Number(j.total_xp)?', '+nf(j.total_xp)+' XP':''} in total. Each prize is credited exactly once by the Learnify app, through its normal reward path, and the player is notified. Managed accounts are not included.`,confirmText:'Pay them'},
    task:()=>post({action:'ranking_makegood_pay'}),after:()=>loadMakeGood()});
}
document.querySelectorAll('[data-wlr-close]').forEach(b=>b.onclick=closeAll);
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});

document.querySelectorAll('[data-wlr-board]').forEach(form=>form.addEventListener('submit',async e=>{
  e.preventDefault();
  const board=form.dataset.wlrBoard,msg=form.querySelector('.form-message');msg.textContent='';msg.className='form-message';
  const tiers={};
  form.querySelectorAll('tr[data-tier]').forEach(tr=>{const t={};tr.querySelectorAll('[data-f]').forEach(i=>{t[i.dataset.f]=i.type==='checkbox'?(i.checked?1:0):Number(i.value||0);});tiers[tr.dataset.tier]=t;});
  const settings={enabled:Number(form.elements.enabled.value),autopay:Number(form.elements.autopay.value),tiers};
  if(form.elements.convert_enabled)settings.convert_enabled=Number(form.elements.convert_enabled.value);
  if(form.elements.convert_ppa)settings.convert_ppa=Number(form.elements.convert_ppa.value||0);
  const o=await WaizUX.run({trigger:e.submitter,label:'Saving',done:'Saved',fail:'Could not save',
    task:()=>post({action:'ranking_save',board,settings}),after:'refresh'});
  if(o.ok){msg.className='form-message success';msg.textContent=o.result.message||'Saved.';}
  else if(o.error){msg.className='form-message error';msg.textContent=o.error.message;}
}));

document.querySelectorAll('[data-wlr-close-board]').forEach(btn=>btn.onclick=()=>WaizUX.run({
  trigger:btn,label:'Closing',done:'Closed',fail:'Could not close',
  confirm:{tone:'danger',icon:'bolt',kicker:'FREEZE RANKING',title:`Close the current ${btn.dataset.wlrCloseBoard} ranking?`,
    message:'This immediately freezes today’s standings, creates the prizes using the configured payment rule, stops the matching Auto Bot ranking drops, and disables this board for members. It cannot reopen until the next natural period.',confirmText:'Close and freeze'},
  task:()=>post({action:'ranking_close',board:btn.dataset.wlrCloseBoard}),after:'refresh'}));

const settle=$('wlrSettleNow');
if(settle)settle.onclick=()=>WaizUX.run({trigger:settle,label:'Settling',done:'Settled',fail:'Could not settle',
  confirm:{tone:'primary',icon:'bolt',kicker:'RANKINGS',title:'Settle every closed week now?',
    message:'This runs the automatic settlement right away: closed periods are frozen and their prizes queued for the Learnify app, which credits them within moments (or held, if autopay is off). A period is only ever settled once.',confirmText:'Settle now'},
  task:()=>post({action:'ranking_settle'}),after:'refresh'});

let resultsBoard='weekly';
const tone={paid:'safe',held:'watch',paying:'watch',pending:'watch',unmet:''};
async function loadResults(board){
  resultsBoard=board;
  document.querySelectorAll('[data-wlr-tab]').forEach(t=>t.classList.toggle('on',t.dataset.wlrTab===board));
  const box=$('wlrResultsBody');box.innerHTML='<p class="wz-muted">Loading…</p>';
  let j;try{j=await post({action:'ranking_results',board});}catch(err){box.innerHTML=`<p class="wz-muted">${esc(err.message)}</p>`;return;}
  const periods=j.periods||[];
  if(!periods.length){box.innerHTML=`<p class="wz-muted">No week has closed since the rankings went live.</p>`;return;}
  box.innerHTML=periods.map((p,i)=>{const pays=p.payouts||[],held=pays.filter(x=>x.status==='held').length;
    return `<details class="wlr-period"${i===0?' open':''}><summary><b>${esc(p.key)}</b> <span class="wz-muted">${esc(String(p.starts_at).slice(0,10))} → ${esc(String(p.ends_at).slice(0,10))} · ${nf(p.participants)} ranked · ${esc(p.status)}</span>${held?` <span class="badge watch">${held} HELD</span>`:''}</summary>
      <div class="table-wrap"><table class="data"><thead><tr><th>#</th><th>Player</th><th style="text-align:right">${board==='weekly'?'Correct':'Friends · correct'}</th><th>Prize</th><th>Status</th></tr></thead><tbody>
      ${(p.standings||[]).map(s=>{const pay=pays.find(x=>Number(x.rank_pos)===Number(s.rank)),frozen=s.prize&&typeof s.prize==='object'?s.prize:{};
        const points=pay?Number(pay.reward_points||0):Number(frozen.points||0),wc=pay?Number(pay.reward_wc||0):Number(frozen.wc||0),xp=pay?Number(pay.reward_xp||0):Number(frozen.xp||0);
        const hasFrozen=points>0||wc>0||xp>0,trimmed=pay&&pay.credited_points!=null&&Number(pay.credited_points)<Number(pay.reward_points);
        const prize=([points?nf(points)+' pts':'',wc?nf(wc)+' WC':'',xp?nf(xp)+' XP':''].filter(Boolean).join(' + ')||'—')+(trimmed?`<br><small class="wz-muted">${nf(pay.credited_points)} pts credited — daily earning limit</small>`:'');
        const status=pay?pay.status:(s.payout_status==='unmet'?'unmet':hasFrozen?'pending':'');
        const note=pay?.note||(!pay&&status==='pending'?'Frozen prize awaiting payout.':'');
        return `<tr><td>${nf(s.rank)}</td><td>${esc(s.username||s.name)} <small class="wz-muted">#${nf(s.uid)}</small></td><td style="text-align:right">${board==='weekly'?nf(s.score):nf(s.friends)+' · '+nf(s.score)}</td><td>${prize}</td><td>${status?`<span class="badge ${tone[status]||''}">${esc(String(status).toUpperCase())}</span>${note?`<br><small class="wz-muted">${esc(note)}</small>`:''}`:'—'}</td></tr>`;}).join('')||'<tr><td colspan="5" class="wz-muted">Nobody ranked.</td></tr>'}
      </tbody></table></div>
      ${held?`<button type="button" class="button primary" data-release="${esc(board)}|${esc(p.key)}">Release ${held} held prize${held===1?'':'s'}</button>`:''}</details>`;}).join('');
  box.querySelectorAll('[data-release]').forEach(b=>b.onclick=()=>{const [bd,key]=b.dataset.release.split('|');WaizUX.run({
    trigger:b,label:'Releasing',done:'Released',fail:'Could not release them',
    confirm:{tone:'primary',icon:'bolt',kicker:'RELEASE PRIZES',title:`Release every held prize of ${key}?`,message:'Each prize is credited by the Learnify app within moments, through its normal reward path, and the winner is notified there.',confirmText:'Release'},
    task:()=>post({action:'ranking_release',board:bd,period_key:key}),after:()=>loadResults(bd)});});
}
document.querySelectorAll('[data-wlr-tab]').forEach(t=>t.onclick=()=>loadResults(t.dataset.wlrTab));
})();
</script>
<?php endif ?>

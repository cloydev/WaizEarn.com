<?php
/**
 * Hearn Cash — payout amounts, fees, the withdrawal rule (task stages or the
 * payout line), streak conversion, and review status.
 *
 * Card grid, one modal per section, each section saving only itself. The whole
 * page is rendered from a single `load` call so an edit in one modal cannot
 * write a stale value from another.
 */
?>
<div class="module-head">
  <div><span class="hero-kicker">HEARNIFY MONEY</span><h2>Hearn Cash</h2>
     <p>Withdrawal amounts, disclosed fees, the withdrawal stages, and streak conversion.</p></div>
  <span class="badge <?=hfHasDatabase()?'safe':'watch'?>" id="hcBadge"><?=hfHasDatabase()?'LIVE':'SETUP'?></span>
</div>

<?php if (!hfHasDatabase()): ?>
<div class="panel empty"><b>Database setup required</b>Hearn Cash loads from the dedicated Hearnify database.</div>
<?php else: ?>
<script src="assets/js/hf-board.js?v=<?=filemtime(dirname(__DIR__, 2) . '/assets/js/hf-board.js')?>"></script>

<div class="kr-grid" id="hcGrid"><p class="wz-muted">Loading…</p></div>

<div class="dash-modal kr-modal" id="hcAmounts" aria-hidden="true"><div class="modal-backdrop" data-hc-close></div>
<section class="modal-dialog wide"><header><div><span>PAYOUT</span><h3>Amounts &amp; fees</h3></div>
<button type="button" class="icon-button" data-hc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="hcAmountsBody"><p class="wz-muted">Loading…</p></div></section></div>

<div class="dash-modal kr-modal" id="hcQueue" aria-hidden="true"><div class="modal-backdrop" data-hc-close></div>
<section class="modal-dialog wide"><header><div><span>WITHDRAWAL</span><h3>Payout review</h3></div>
<button type="button" class="icon-button" data-hc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="hcQueueBody"><p class="wz-muted">Loading…</p></div></section></div>

<div class="dash-modal kr-modal" id="hcStreak" aria-hidden="true"><div class="modal-backdrop" data-hc-close></div>
<section class="modal-dialog wide"><header><div><span>CURRENCY</span><h3>Streak</h3></div>
<button type="button" class="icon-button" data-hc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="hcStreakBody"><p class="wz-muted">Loading…</p></div></section></div>

<div class="dash-modal kr-modal" id="hcBadges" aria-hidden="true"><div class="modal-backdrop" data-hc-close></div>
<section class="modal-dialog wide"><header><div><span>LADDER</span><h3>Streak badges</h3></div>
<button type="button" class="icon-button" data-hc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="hcBadgesBody"><p class="wz-muted">Loading…</p></div></section></div>

<div class="dash-modal kr-modal" id="hcStages" aria-hidden="true"><div class="modal-backdrop" data-hc-close></div>
<section class="modal-dialog wide"><header><div><span>WITHDRAWAL RULE</span><h3>Withdrawal stages</h3></div>
<button type="button" class="icon-button" data-hc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="hcStagesBody"><p class="wz-muted">Loading…</p></div></section></div>

<div class="dash-modal kr-modal" id="hcGate" aria-hidden="true"><div class="modal-backdrop" data-hc-close></div>
<section class="modal-dialog wide"><header><div><span>FIRST COME, FIRST SERVED</span><h3>Payout line &amp; fund</h3></div>
<button type="button" class="icon-button" data-hc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="hcGateBody"><p class="wz-muted">Loading…</p></div></section></div>

<style>
/* Page-local only: the shared sheet has no table compact enough for a
   twenty-currency conversion grid or a two-column descent comparison. */
.hc-tiny{font-size:11.5px;color:var(--muted);margin:8px 0 0;line-height:1.6}
/* Payout line & fund (2026-10-23) */
.hcf-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-top:12px}
.hcf-stat{display:grid;gap:2px;padding:12px;border-radius:12px;border:1px solid rgba(127,127,160,.22)}
.hcf-stat small{font-size:11px;color:var(--muted);font-weight:700}
.hcf-stat b{font-size:20px;font-variant-numeric:tabular-nums}
.hcf-stat em{font-style:normal;font-size:11px;color:var(--muted)}
tr.hcf-due td{background:rgba(34,197,94,.08)}
/* Withdrawal stages (2026-10-24) */
.hcs-table input{width:100%;min-width:64px}
.hcs-preview{display:grid;gap:8px;margin-top:10px}
.hcs-preview div{display:grid;gap:3px;padding:10px 12px;border-radius:12px;border:1px solid rgba(127,127,160,.22)}
.hcs-preview b{font-size:12.5px}
.hcs-preview span{font-size:12px;line-height:1.5}
.hcs-preview small{font-size:11.5px;color:var(--muted);line-height:1.5}
.hcs-head-actions{display:flex;align-items:center;gap:10px}
.hcs-head-actions .form-message{margin:0}
.hc-scroll{max-height:260px;overflow:auto;border:1px solid rgba(127,127,160,.22);border-radius:12px}
.hc-scroll table{width:100%;border-collapse:collapse;font-size:12px}
.hc-scroll th,.hc-scroll td{padding:6px 9px;border-bottom:1px solid rgba(127,127,160,.14);white-space:nowrap}
.hc-scroll thead th{position:sticky;top:0;background:var(--panel,#191f24);z-index:1}
.hc-twin{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;margin-top:10px}
.hc-run{border:1px solid rgba(127,127,160,.24);border-radius:12px;padding:10px}
.hc-run h4{margin:0 0 6px;font-size:12px;letter-spacing:.08em;text-transform:uppercase}
.hc-run table{width:100%;border-collapse:collapse;font-size:12px}
.hc-run td{padding:3px 0;border-bottom:1px solid rgba(127,127,160,.10)}
.hc-run td:last-child{text-align:right;font-variant-numeric:tabular-nums}
.hc-secret{border:1px solid rgba(239,68,68,.45);background:rgba(239,68,68,.07);border-radius:12px;padding:10px 12px;margin:0 0 12px}
.hc-secret b{display:block;font-size:12px;letter-spacing:.08em;text-transform:uppercase}
.hc-secret p{margin:5px 0 0;font-size:12px;line-height:1.6;color:var(--muted)}
</style>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const API='api/hearnify/hearn-cash.php';
const $=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const nf=v=>Number(v||0).toLocaleString();
const post=async(p,url='api/hearnify/hearn-cash.php')=>{
  const r=await fetch(url,{method:'POST',credentials:'same-origin',
    headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});
  return r.json();};
const guard=async(p,url)=>{const j=await post(p,url);if(!j.success)throw new Error(j.message||'That change could not be saved.');return j;};

const open=id=>{const m=$(id);m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{m.classList.remove('open');m.setAttribute('aria-hidden','true');});document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-hc-close]').forEach(b=>b.onclick=closeAll);
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});

let D=null;

/* Every section is a board (assets/js/hf-board.js): one form, one Save. */
/* A save reloads the page data and repaints every modal; the reply is put
   back on the repainted form so the admin still sees what happened. */
const reloadWith=id=>res=>load().then(()=>{const m=$(id)?.querySelector('.form-message');
  if(m){m.className='form-message success';m.textContent=res?.message||'Saved.';}});

function paintGrid(){
  const s=D.settings;
  const card=(id,ico,title,sub)=>`<button type="button" class="kr-card" data-hc-open="${id}"><span class="kr-card-ico">${ico}</span><span class="kr-card-copy"><b>${title}</b><small>${sub}</small></span><i>Open</i></button>`;
  $('hcGrid').innerHTML=
    card('hcStages','🪜','Withdrawal progress',s.hearn_payout_model==='tasks'?`${Object.keys(D.stages||{}).length||10} levels · ${nf(D.live.tasks)} request${Number(D.live.tasks)===1?'':'s'} in progress`:'Off — new requests use the payout line')+
    card('hcAmounts','💸','Amounts &amp; fees',`${D.tiers.length} amounts · ${esc(D.tiers[0]?.label||'')} minimum`)+
    card('hcQueue','📋','Payout review','Requests reviewed after validation')+
    card('hcStreak','🔥','Streak currency',`${nf(s.streak_convert_cost)} → ${esc(D.convert_label)} · ${nf(D.live.streak_out)} held`)+
    card('hcBadges','🏆','Streak badges',`${D.badges.length} rungs · top ${nf(D.badges.length?D.badges[D.badges.length-1].days:0)}`)+
    card('hcGate','🏦','Payout line & fund',(s.hearn_payout_model==='fund'?'':'Not used for new requests · ')+`₱${Number(D.fund?.available_php||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2})} available · ${nf(D.live.queued)} waiting`);
  document.querySelectorAll('[data-hc-open]').forEach(b=>b.onclick=()=>open(b.dataset.hcOpen));
}

/* ---------- amounts & fees: one board, one Save ---------- */
function paintAmounts(){
  const head=D.tiers.map(t=>`<th style="text-align:right">${esc(t.label)}</th>`).join('');
  const feeName=k=>k==='default'?'Anything else':({gcash:'GCash',maya:'Maya',gotyme:'GoTyme',paypal:'PayPal'}[k]||k.toUpperCase());
  $('hcAmountsBody').innerHTML=`
  <form class="panel hfb" data-hf-board="amounts" id="hcAmountsForm">
    <div class="section-title"><div><h3>Board</h3>
      <p>Authored in pesos, converted per region. The first amount is the minimum. Fees are deducted before sending, shown before the player confirms, never rounded up and never more than a tenth of a payout.</p></div>
      <div class="management-head-actions"><button class="button primary" type="submit">Save</button></div></div>
    <div class="hfb-switches"><label style="grid-column:1/-1">Withdrawal amounts in pesos · blank = shipped ladder (${esc(D.shipped)})
      <input name="hearn_tiers_php" placeholder="${esc(D.shipped)}" value="${esc(D.settings.hearn_tiers_php)}"></label></div>
    <div class="table-wrap"><table class="hfb-table">
      <thead><tr><th>Wallet fee</th>${D.fees.map(f=>`<th>${esc(feeName(f.key))}</th>`).join('')}</tr></thead>
      <tbody><tr><td class="hfb-name"><b>₱ per payout</b><small>deducted before sending</small></td>
        ${D.fees.map(f=>`<td data-l="${esc(feeName(f.key))}"><input name="fee_${esc(f.key)}" type="number" step="0.01" min="0" value="${esc(f.php)}" aria-label="${esc(feeName(f.key))} fee" title="${esc(f.sample)}"></td>`).join('')}
      </tr></tbody></table></div>
    <details class="hfb-more"><summary>Amounts in every region (${D.regions.length})</summary>
      <div class="hc-scroll"><table class="data"><thead><tr><th>Region</th>${head}</tr></thead><tbody>
        ${D.regions.map(r=>`<tr><td><b>${esc(r.code)}</b></td>${r.amounts.map(a=>`<td style="text-align:right">${esc(a)}</td>`).join('')}</tr>`).join('')}
      </tbody></table></div></details>
    <p class="hfb-help">Transfers are marked paid only after payout review and an administrator enters the provider reference.</p>
    <div class="form-message"></div>
  </form>`;
  const releaseNote=$('#hcAmountsForm .hfb-help');
  if(releaseNote)releaseNote.textContent='A request enters payout review after the balance and payout details are validated. A transfer is complete only after it is marked paid.';
  HfBoard.bind($('hcAmountsForm'),{url:API,csrf:CSRF,done:'Amounts and fees saved',after:reloadWith('hcAmountsForm')});
}

/* ---------- the queue ---------- */
function paintQueue(){
  $('hcQueueBody').innerHTML='<section class="panel hfb"><h3>Withdrawal progress</h3><p>'+(D.settings.hearn_payout_model==='tasks'
    ?'New requests move through the withdrawal progress levels shown to the player before they request (10; requests made before 2026-11-13 were moved onto the new levels once, keeping the share of the way they had reached). When the last level is done — or the invite fast-track is met — the request comes here for manual review and the Hearn Cash is debited. A player may also take the part their own ads funded (Withdraw now, TON wallet only); that payout arrives here too. Only a confirmed transfer with its reference is marked paid.'
    :'New requests wait in the payout line until the fund covers them, then come here for manual review and the Hearn Cash is debited; only a confirmed transfer with its reference is marked paid.')+'</p></section>';
}

/* ---------- withdrawal progress (2026-10-24; ten levels since 2026-11-12): the rule for new requests ---------- */
// 2026-11-13: the owner's levels use Daily mission days, bonus tasks, Weekly Tasks and Weekly Ranking Top 30 finishes; the
// boost is friends alone (their songs / Pulse rounds are optional extras). Song days, Get Codes and Pulse rounds stay available.
const STAGE_COLS=[['daily_days','Daily mission days'],['bonus_tasks','Bonus tasks'],['weekly','Weekly Tasks (weeks)'],['rank30','Top 30 finishes'],
  ['song_days','Song days'],['songs_per_day','Songs a day'],['get_codes','Get Codes'],['pulse','Pulse rounds'],
  ['invites','Boost: friends'],['friend_songs','…their songs (optional)'],['friend_pulse','…their Pulse rounds (optional)']];
function paintStages(){
  const s=D.settings,st=D.stages||{},pv=D.stage_preview||[],live=D.live||{};
  const row=n=>`<tr><td class="hfb-name"><b>Level ${n}</b><small>${pv[n-1]?nf(pv[n-1].fastest_days)+'+ days by tasks':''}</small></td>${STAGE_COLS.map(([k,l])=>
    `<td data-l="${esc(l)}"><input type="number" min="0" step="1" name="s${n}_${k}" value="${esc(st[n]?.[k]??0)}" aria-label="Stage ${n} · ${esc(l)}"></td>`).join('')}</tr>`;
  $('hcStagesBody').innerHTML=`
  <form class="panel hfb" id="hcStagesForm">
    <div class="section-title"><div><h3>Rule for new requests</h3>
      <p>Progress levels: a request reaches payout review after ten levels of Hearnify activity, each with an optional friends boost (Watch Value &amp; Funding sets the invite fast-track and Withdraw now). Payout line: requests wait for the ad-funded fund, first come, first served. Every request keeps the rule and numbers it was made with.</p></div>
      <div class="management-head-actions hcs-head-actions"><span class="form-message"></span><button class="button primary" type="submit">Save</button></div></div>
    <div class="hfb-switches"><label>Rule<select name="hearn_payout_model">
      <option value="tasks"${s.hearn_payout_model==='tasks'?' selected':''}>Task stages (recommended)</option>
      <option value="fund"${s.hearn_payout_model==='fund'?' selected':''}>Payout line &amp; fund</option></select></label></div>
    <div class="table-wrap"><table class="hfb-table hcs-table"><thead><tr><th>For ₱600</th>${STAGE_COLS.map(([,l])=>`<th>${esc(l)}</th>`).join('')}</tr></thead>
      <tbody>${Object.keys(st).map(Number).sort((a,b)=>a-b).map(row).join('')}</tbody></table></div>
    <p class="hfb-help">0 = not required. Every task set in a stage is required; the boost (friends and their totals) finishes the stage at once instead. ₱1,200 doubles every count and ₱4,800 multiplies it by 8 — songs a day stay as set. A song is one claimed listening reward (a verified 60-second ring); energy allows about 37 a day. A friend counts after joining during the stage and finishing 3 verified listens.</p>
    <div class="hcf-stats">${Object.keys(live.by_stage||{}).map(Number).sort((a,b)=>a-b).map(n=>`<div class="hcf-stat"><small>On level ${n}</small><b>${nf(live.by_stage?.[n])}</b></div>`).join('')}</div>
  </form>
  <div class="panel hfb"><h3>What a ₱600 request shows the player</h3><div class="hcs-preview">${pv.map(p=>`<div><b>Level ${p.n} · ${nf(p.fastest_days)}+ day${Number(p.fastest_days)===1?'':'s'} by tasks</b>
    <span>${p.tasks.map(t=>esc(t.label)).join(' + ')}</span>${p.boost?`<small>Boost: ${esc(p.boost.label)}</small>`:''}</div>`).join('')}</div>
    <p class="wz-muted">"Days by tasks" uses today's daily limits (Get Codes and Pulse rounds per day, one Weekly Tasks board a week). A friends boost can finish a stage sooner; raising those daily limits, or lowering the counts here, shortens the stages for everyone.</p></div>`;
  $('hcStagesForm').onsubmit=async e=>{
    e.preventDefault();const form=e.currentTarget,button=form.querySelector('button[type=submit]'),message=form.querySelector('.form-message');
    button.disabled=true;message.className='form-message';message.textContent='Saving…';
    try{const result=await guard({operation:'save_stages',...Object.fromEntries(new FormData(form))});await load();
      const m=$('hcStagesForm')?.querySelector('.form-message');if(m){m.className='form-message success';m.textContent=result.message;}}
    catch(error){message.className='form-message error';message.textContent=error.message;}
    finally{button.disabled=false;}
  };
}



/* ---------- streak: the dials and the invite ladder, one board ---------- */
const rungRow=r=>`<tr data-row>
  <td class="hfb-name"><b>#<span data-rung-label>${esc(r.rung)}</span></b><small>rung</small><input type="hidden" data-f="rung" value="${esc(r.rung)}"></td>
  <td data-l="Friends invited"><input type="number" min="0" data-f="invites" value="${esc(r.invites)}" aria-label="Friends invited"></td>
  <td data-l="Pays streak"><input type="number" min="0" data-f="streak_reward" value="${esc(r.streak_reward)}" aria-label="Streak paid"></td>
  <td data-l="+ Beats"><input type="number" min="0" max="200" data-f="beats" value="${esc(r.beats)}" aria-label="Beats"></td>
  <td class="hfb-on"><input type="checkbox" data-f="active" ${Number(r.active)?'checked':''} aria-label="Rung on"></td>
  <td class="hfb-on"><button type="button" class="hfb-x" data-hfb-del="${esc(r.rung)}" aria-label="Delete rung" title="Delete rung">×</button></td></tr>`;
function paintStreak(){
  const s=D.settings;
  $('hcStreakBody').innerHTML=`
  <form class="panel hfb hfb-dense" data-hf-board="streak" id="hcStreakForm">
    <div class="section-title"><div><h3>Board</h3>
      <p>Streak is earned daily and from the invite ladder. It can be converted to Hearn Cash — ${nf(s.streak_convert_cost)} streak converts to <b>${esc(D.convert_label)}</b> in the Philippines. It does not change payout review order.</p></div>
      <div class="management-head-actions"><button class="button ghost" type="button" data-hfb-add>＋ Rung</button><button class="button primary" type="submit">Save</button></div></div>
    <div class="hfb-switches">
      <label>Streak per check-in<input name="checkin_streak" type="number" min="0" max="100" value="${esc(s.checkin_streak)}"></label>
      <label>Streak per conversion<input name="streak_convert_cost" type="number" min="1" max="1000" value="${esc(s.streak_convert_cost)}"></label>
      <label>Conversion pays ₱<input name="streak_convert_php" type="number" step="0.01" min="0" value="${esc(s.streak_convert_php)}"></label>
      <label>Warn after days away<input name="streak_absence_warn_days" type="number" min="1" max="60" value="${esc(s.streak_absence_warn_days)}"></label>
      <label>Zero the balance after<input name="streak_absence_reset_days" type="number" min="2" max="365" value="${esc(s.streak_absence_reset_days)}"></label>
    </div>
    <div class="table-wrap"><table class="hfb-table">
      <thead><tr><th>Invite ladder</th><th>Friends invited</th><th>Pays streak</th><th>+ Beats</th><th class="hfb-on">On</th><th></th></tr></thead>
      <tbody data-hfb-body>${D.ladder.length?D.ladder.map(rungRow).join(''):'<tr data-hfb-empty><td colspan="6" class="hfb-note">No rungs yet.</td></tr>'}</tbody></table></div>
    <template data-hfb-row>${rungRow({rung:'',invites:'',streak_reward:1,beats:30,active:1})}</template>
    <p class="hfb-help">The daily mission re-arms at the next rung after each claim. Invites are counted lifetime and qualified. The reset day is always held above the warning day.</p>
    <div class="form-message"></div>
  </form>`;
  HfBoard.bind($('hcStreakForm'),{url:API,csrf:CSRF,done:'Streak saved',after:reloadWith('hcStreakForm'),
    onAdd:(tr,body)=>{const next=[...body.querySelectorAll('[data-f="rung"]')].reduce((m,x)=>Math.max(m,Number(x.value)||0),0)+1;
      tr.querySelector('[data-f="rung"]').value=next;tr.querySelector('[data-rung-label]').textContent=next;},
    onDelete:async(tr,b)=>{const o=await WaizUX.run({trigger:b,scope:tr,label:'Deleting',done:'Rung removed',fail:'Could not remove it',
      confirm:{tone:'danger',icon:'trash',kicker:'REMOVE RUNG',title:'Delete rung '+b.dataset.hfbDel+'?',
        message:'Listeners who already claimed it keep the streak they were paid.',confirmText:'Delete rung'},
      task:()=>guard({operation:'delete_rung',rung:Number(b.dataset.hfbDel)})});return !!o.ok;}});
}

/* ---------- badges ----------
   Written through the rewards endpoint that already owns this table: one
   writer per table, even when two pages show it. */
const badgeRow=b=>`<tr data-row>
  <td data-l="Streak"><input type="hidden" data-f="id" value="${esc(b.id||'')}"><input type="number" min="1" data-f="days" value="${esc(b.days)}" aria-label="Streak"></td>
  <td data-l="Name"><input data-f="name" maxlength="60" value="${esc(b.name)}" aria-label="Badge name"></td>
  <td data-l="Icon"><input data-f="icon_key" maxlength="40" value="${esc(b.icon_key)}" aria-label="Icon"></td>
  <td data-l="Pays"><select data-f="reward_type" aria-label="Reward type"><option value="points"${b.reward_type==='points'?' selected':''}>Points</option><option value="cash"${b.reward_type==='cash'?' selected':''}>Cash</option></select></td>
  <td data-l="Amount"><input type="number" step="0.01" min="0" data-f="reward_amount" value="${esc(Number(b.reward_amount))}" aria-label="Amount"></td>
  <td class="hfb-on"><input type="checkbox" data-f="active" ${Number(b.active)?'checked':''} aria-label="Badge on"></td>
  <td class="hfb-on"><button type="button" class="hfb-x" data-hfb-del="${esc(b.id||'')}" aria-label="Delete badge" title="Delete badge">×</button></td></tr>`;
function paintBadges(){
  $('hcBadgesBody').innerHTML=`
  <form class="panel hfb hfb-dense" data-hf-board="badges" id="hcBadgesForm">
    <div class="section-title"><div><h3>Board</h3>
      <p>Measured against streak EARNED, so the ladder keeps climbing past the day counter's own cap.</p></div>
      <div class="management-head-actions"><button class="button ghost" type="button" id="hcExtend">Extend to 10,000</button><button class="button ghost" type="button" data-hfb-add>＋ Badge</button><button class="button primary" type="submit">Save</button></div></div>
    <div class="table-wrap"><table class="hfb-table">
      <thead><tr><th>Streak</th><th>Name</th><th>Icon</th><th>Pays</th><th>Amount</th><th class="hfb-on">On</th><th></th></tr></thead>
      <tbody data-hfb-body>${D.badges.length?D.badges.map(badgeRow).join(''):'<tr data-hfb-empty><td colspan="7" class="hfb-note">No badges yet.</td></tr>'}</tbody></table></div>
    <template data-hfb-row>${badgeRow({id:'',days:'',name:'New badge',icon_key:'streak',reward_type:'points',reward_amount:1000,active:1})}</template>
    <div class="form-message"></div>
  </form>`;
  HfBoard.bind($('hcBadgesForm'),{url:'api/hearnify/rewards.php',csrf:CSRF,done:'Streak badges saved',after:reloadWith('hcBadgesForm'),
    onDelete:async(tr,b)=>{const o=await WaizUX.run({trigger:b,scope:tr,label:'Deleting',done:'Badge deleted',fail:'Could not delete the badge',
      confirm:{tone:'danger',icon:'trash',kicker:'REMOVE BADGE',title:'Delete this streak badge?',message:'The badge stops being awarded. Listeners who already earned it keep it on their profile.',confirmText:'Delete badge'},
      task:()=>guard({operation:'delete_badge',id:Number(b.dataset.hfbDel)},'api/hearnify/rewards.php')});return !!o.ok;}});
  $('hcExtend').onclick=()=>WaizUX.run({trigger:$('hcExtend'),label:'Extending',done:'Ladder extended',fail:'Could not extend the ladder',
    confirm:{tone:'primary',icon:'bolt',kicker:'BADGE LADDER',title:'Add the rungs up to 10,000?',
      message:'Only missing rungs are added — anything you have already renamed or repriced is left alone.',confirmText:'Extend ladder'},
    task:()=>guard({operation:'extend_badges'}),after:()=>load()});
}

/* ---------- payout status ---------- */
/* The payout line (2026-10-23): one public line, first come, first served, paid from a fund that confirmed
   ads grow (plus recorded top-ups). No invites, no listening targets, no draws. */
function paintGate(){
  const s=D.settings,f=D.fund||{},line=D.line||[];
  const php=v=>'₱'+Number(v||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
  const stat=(k,v,sub)=>`<div class="hcf-stat"><small>${k}</small><b>${v}</b>${sub?`<em>${sub}</em>`:''}</div>`;
  $('hcGateBody').innerHTML=`<div class="panel hfb">
    ${s.hearn_payout_model==='fund'?'':'<p class="hc-tiny"><b>Not used for new requests</b> — the rule is set to task stages (Withdrawal stages). Requests already in the line still move here.</p>'}
    <h3>How it works</h3><p>Every withdrawal request joins one line in the order it was made. Each confirmed rewarded ad in Hearnify adds ₱1 ÷ ${nf(s.queue_fund_ads_per_php)} to the fund. When the fund covers the request at the front, it moves to payout review (its Hearn Cash is debited then) and the next request moves up. Players see their real position, the amount ahead of them and the fund. Nothing else is required.</p>
    <div class="hcf-stats">${stat('Available now',php(f.available_php))}${stat('From ads',php(f.earned_php),nf(f.ads)+' ads since '+esc(String(f.start||'').slice(0,10)))}${stat('Your top-ups',php(f.topup_php))}${stat('Paid to the line',php(f.spent_php))}</div></div>
  <div class="panel hfb"><h3>The line</h3>${line.length?`<div class="table-wrap"><table><thead><tr><th>#</th><th>Listener</th><th style="text-align:right">Amount</th><th style="text-align:right">Running total</th><th>Waiting since</th></tr></thead><tbody>${line.map(r=>`<tr${Number(r.cumulative_php)<=Number(f.available_php)?' class="hcf-due"':''}><td>${nf(r.position)}</td><td>${esc(r.first_name||r.username||('#'+r.user_id))}</td><td style="text-align:right">${php(r.tier_php)}</td><td style="text-align:right">${php(r.cumulative_php)}</td><td>${esc(String(r.created_at||'').slice(0,16))}</td></tr>`).join('')}</tbody></table></div><p class="wz-muted">Rows the fund already covers are paid on the next pass (any app open, or the scheduler).</p>`:'<p class="wz-muted">Nobody is waiting.</p>'}</div>
  <form class="panel hfb" id="hcGateForm"><h3>Fund rate</h3>
    <div class="hfb-switches"><label>Confirmed ads that add ₱1<input name="queue_fund_ads_per_php" type="number" min="0.01" max="100000" step="0.0001" value="${esc(s.queue_fund_ads_per_php)}" required></label></div>
    <p class="wz-muted">33.3333 = 20,000 ads fund ₱600 (≈ ₱0.03 per ad). A lower number moves the line faster — that difference is paid by you.</p>
    <button class="button primary" type="submit">Save rate</button><div class="form-message"></div></form>
  <form class="panel hfb" id="hcTopupForm"><h3>Top up the fund</h3>
    <div class="hfb-switches"><label>Amount (₱)<input name="amount_php" type="number" min="1" max="1000000" step="0.01" required></label>
      <label>Reason (kept in the log)<input name="reason" type="text" minlength="5" maxlength="160" required></label></div>
    <p class="wz-muted">Adds your money to the fund and moves the line at once, front first. Top-ups are recorded and never taken back.</p>
    <button class="button primary" type="submit">Top up</button><div class="form-message"></div></form>`;
  const wire=(id,op)=>{$(id).onsubmit=async e=>{
    e.preventDefault();const form=e.currentTarget,button=form.querySelector('button'),message=form.querySelector('.form-message');
    button.disabled=true;
    try{const result=await guard({operation:op,...Object.fromEntries(new FormData(form))});await load();
      const m=$(id)?.querySelector('.form-message');if(m){m.className='form-message success';m.textContent=result.message;}}
    catch(error){message.className='form-message error';message.textContent=error.message;}
    finally{button.disabled=false;}
  };};
  wire('hcGateForm','save_fund');wire('hcTopupForm','fund_topup');
}

async function load(){
  const j=await post({operation:'load'});
  if(!j.success){$('hcGrid').innerHTML=`<div class="notice danger">${esc(j.message||'Could not load Hearn Cash.')}</div>`;
    $('hcBadge').textContent='ERROR';$('hcBadge').className='badge danger';return;}
  D=j;
  paintGrid();paintAmounts();paintQueue();paintStages();paintStreak();paintBadges();paintGate();
}
load();
})();
</script>
<?php endif ?>

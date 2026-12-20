<?php
/**
 * Hearnify Get Code — fragment funnel manager.
 *
 * Learnify's funnel counts link claims. Hearnify's is music-native: a code is
 * broken into fragments and each one is earned by a verified listen on a
 * different track. This page tunes that and shows who is
 * part-way through; it can never complete a code for anyone.
 */
?>
<div class="module-head">
  <div><span class="hero-kicker">HEARNIFY FUNNEL</span><h2>Get Code</h2>
    <p>A code assembled from fragments hidden inside real listening.</p></div>
  <span class="badge" id="gcBadge">LOADING</span>
</div>

<?php if (!hfHasDatabase()): ?>
<div class="panel empty"><b>Database setup required</b>Get Code loads from the dedicated Hearnify database.</div>
<?php else: ?>

<section class="gc-console" id="gcConsole"><p class="wz-muted">Loading Get Code management…</p></section>
<div class="kr-grid" id="gcGrid"><p class="wz-muted">Loading…</p></div>

<div class="dash-modal kr-modal" id="gcRules" aria-hidden="true"><div class="modal-backdrop" data-gc-close></div>
<section class="modal-dialog wide"><header><div><span>MECHANIC</span><h3>Fragments</h3></div>
<button type="button" class="icon-button" data-gc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="gcRulesBody"><p class="wz-muted">Loading…</p></div></section></div>

<div class="dash-modal kr-modal" id="gcReward" aria-hidden="true"><div class="modal-backdrop" data-gc-close></div>
<section class="modal-dialog wide"><header><div><span>PAYOUT</span><h3>Reward &amp; pacing</h3></div>
<button type="button" class="icon-button" data-gc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="gcRewardBody"><p class="wz-muted">Loading…</p></div></section></div>

<div class="dash-modal kr-modal" id="gcRuns" aria-hidden="true"><div class="modal-backdrop" data-gc-close></div>
<section class="modal-dialog wide"><header><div><span>LIVE</span><h3>Mid-code</h3></div>
<button type="button" class="icon-button" data-gc-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="gcRunsBody"><p class="wz-muted">Loading…</p></div></section></div>

<style>
/* Page-local: the card preview has to look like the app's own sheet, which the
   shared dashboard sheet has no equivalent for. */
.gc-tiny{font-size:11.5px;color:var(--muted);margin:8px 0 0;line-height:1.6}
.gc-console{display:grid;grid-template-columns:minmax(0,1.1fr) repeat(3,minmax(120px,.6fr));gap:10px;margin:0 0 12px}
.gc-hero{position:relative;overflow:hidden;border:1px solid rgba(127,127,160,.26);border-radius:16px;padding:15px;
  background:linear-gradient(135deg,rgba(80,192,164,.12),rgba(139,92,246,.14));box-shadow:0 12px 26px rgba(22,29,35,.08)}
.gc-hero:after{content:"";position:absolute;right:-34px;top:-42px;width:120px;height:120px;border-radius:999px;background:rgba(80,192,164,.16)}
.gc-hero small,.gc-stat small{display:block;color:var(--muted);font-size:10px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}
.gc-hero h3{margin:4px 0 6px;font-size:20px;line-height:1.1}.gc-hero p{margin:0;color:var(--muted);font-size:12px;line-height:1.55}
.gc-hero-badges{display:flex;gap:6px;flex-wrap:wrap;margin-top:10px}.gc-hero-badges span{padding:5px 8px;border-radius:999px;background:rgba(127,127,160,.14);font-size:11px;font-weight:800}
.gc-stat{border:1px solid rgba(127,127,160,.22);border-radius:14px;padding:12px;background:var(--panel,#fff);min-width:0}
.gc-stat b{display:block;margin-top:4px;font-size:18px}.gc-stat em{display:block;margin-top:2px;color:var(--muted);font-style:normal;font-size:11px}
@media(max-width:900px){.gc-console{grid-template-columns:1fr 1fr}.gc-hero{grid-column:1/-1}}
@media(max-width:560px){.gc-console{grid-template-columns:1fr}}
/* Facts, not fields. These two numbers used to be inputs whose values the save
   discarded; shown this way nothing looks editable that is not. */
.gc-fixed{list-style:none;display:grid;gap:6px;margin:10px 0 0;padding:0;font-size:12px}
.gc-fixed li{display:flex;gap:8px;align-items:baseline;flex-wrap:wrap;color:var(--muted);
  border-left:2px solid rgba(139,92,246,.45);padding:2px 0 2px 9px}
.gc-fixed b{color:var(--text,#fff);font-weight:700}
.gc-fixed em{font-style:normal;font-size:10.5px;letter-spacing:.06em;text-transform:uppercase;opacity:.72}
.gc-slots{display:flex;gap:6px;flex-wrap:wrap;margin:10px 0 0}
.gc-slot{width:38px;height:44px;border-radius:10px;display:grid;place-items:center;
  border:1px dashed rgba(139,92,246,.55);background:rgba(139,92,246,.10);
  font-weight:800;font-size:15px;letter-spacing:.04em;color:var(--muted)}
.gc-slot.on{border-style:solid;background:rgba(139,92,246,.28);color:#fff}
.gc-preview{border:1px solid rgba(127,127,160,.24);border-radius:14px;padding:12px;margin-top:10px;
  background:linear-gradient(180deg,rgba(139,92,246,.10),transparent)}
.gc-preview h4{margin:0;font-size:13px}
.gc-steps{display:grid;gap:6px;margin:10px 0 0;font-size:12px}
.gc-steps div{display:flex;gap:8px;align-items:center;color:var(--muted)}
.gc-steps b{color:var(--text,#fff);font-weight:700}
.gc-bar{height:5px;border-radius:99px;background:rgba(127,127,160,.22);overflow:hidden;min-width:70px}
.gc-bar i{display:block;height:100%;background:#8b5cf6}
.gc-runs table{width:100%;border-collapse:collapse;font-size:12px}
.gc-runs td,.gc-runs th{padding:6px 8px;border-bottom:1px solid rgba(127,127,160,.14);text-align:left}
</style>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const $=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const nf=v=>Number(v||0).toLocaleString();
const post=async p=>{const r=await fetch('api/hearnify/get-code.php',{method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};
const guard=async p=>{const j=await post(p);if(!j.success)throw new Error(j.message||'That change could not be saved.');return j;};

const open=id=>{const m=$(id);m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{m.classList.remove('open');m.setAttribute('aria-hidden','true');});document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-gc-close]').forEach(b=>b.onclick=closeAll);
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});

let D=null;

function wire(form,done){
  form.addEventListener('submit',async e=>{
    e.preventDefault();
    const m=form.querySelector('.form-message'),p=Object.fromEntries(new FormData(form));
    form.querySelectorAll('[type=checkbox]').forEach(x=>p[x.name]=x.checked?1:0);
    m.textContent='';m.className='form-message';
    const outcome=await WaizUX.run({trigger:e.submitter,label:'Saving',done:'Saved',fail:'Could not save',
      task:()=>guard({...p,operation:'save_settings'}),after:done||null});
    if(outcome.ok){m.className='form-message success';m.textContent=outcome.result?.message||'Saved.';}
    else if(outcome.error){m.className='form-message error';m.textContent=outcome.error.message;}
  });
}

function paintGrid(){
  const s=D.settings;
  $('gcConsole').innerHTML=`<article class="gc-hero">
      <small>LIVE GET CODE MANAGER</small><h3>${s.code_enabled?'Fragment funnel is open':'Fragment funnel is closed'}</h3>
      <p>Users assemble one code from verified listens. Each piece needs a different song; the optional per-fragment ad gate is controlled below.</p>
      <div class="gc-hero-badges"><span>${nf(s.code_fragments)} fragments</span><span>${nf(s.code_fragment_seconds)}s each</span><span>${s.code_ad_per_fragment?'Ad-gated':'No ad gate'}</span></div>
    </article>
    <article class="gc-stat"><small>In Progress</small><b>${nf(D.stats.open)}</b><em>open runs now</em></article>
    <article class="gc-stat"><small>Reward</small><b>${nf(s.code_reward_points)}</b><em>coin${Number(s.code_reward_cash_php)>0?` + ${esc(D.reward_label)}`:''}${Number(s.code_reward_streak)>0?` + ${nf(s.code_reward_streak)} streak`:''}</em></article>
    <article class="gc-stat"><small>Daily Limit</small><b>${nf(s.code_daily_max)}</b><em>${nf(D.stats.claimed_today)} claimed today</em></article>`;
  const card=(id,ico,title,sub)=>`<button type="button" class="kr-card" data-gc-open="${id}">
    <span class="kr-card-ico">${ico}</span><span class="kr-card-copy"><b>${title}</b><small>${sub}</small></span>
    <i>${id==='gcRules'?(s.code_enabled?'Live':'Off'):'Open'}</i></button>`;
  $('gcGrid').innerHTML=
    card('gcRules','\u{1f9e9}','Fragments',`${nf(s.code_fragments)}×${nf(s.code_fragment_length)} · ${nf(s.code_fragment_seconds)}s verified each`)+
    card('gcReward','\u{1f381}','Reward &amp; pacing',`${nf(s.code_reward_points)} pts · ${nf(s.code_daily_max)}/day · ${nf(s.code_expiry_hours)}h to finish`)+
    card('gcRuns','\u{1f441}','Mid-code',`${nf(D.stats.open)} in progress · ${nf(D.stats.claimed_today)} claimed today`);
  document.querySelectorAll('[data-gc-open]').forEach(b=>b.onclick=()=>{open(b.dataset.gcOpen);if(b.dataset.gcOpen==='gcRuns')loadRuns('open');});
  $('gcBadge').textContent=s.code_enabled?'LIVE':'OFF';
  $('gcBadge').className='badge '+(s.code_enabled?'safe':'watch');
}

/* The card the app will draw, from the same numbers the app will read. */
function previewHtml(){
  const s=D.settings,n=Math.max(2,Math.min(8,Number(s.code_fragments)||4));
  const len=Math.max(2,Math.min(6,Number(s.code_fragment_length)||3));
  const sample=['HRN','FYA','BCD','KLM','PQR','STV','WXZ','JGD'];
  const letters=Array.from({length:n},(_,i)=>(sample[i]||'HRN').slice(0,len).padEnd(len,'X'));
  const mins=Math.round(n*Number(s.code_fragment_seconds)/60);
  return `<div class="gc-preview">
    <h4>\u{1f9e9} Code drop</h4>
    <div class="gc-slots">${letters.map((c,i)=>`<span class="gc-slot${i<2?' on':''}">${i<2?esc(c):'?'.repeat(len)}</span>`).join('')}</div>
    <div class="gc-steps">
      <div><b>${nf(s.code_fragment_seconds)}s</b> verified listening reveals one piece</div>
      <div><b>${s.code_unique_tracks?'A different track':'Any track'}</b> for every piece</div>
      <div><b>${s.code_ad_per_fragment?'Rewarded ad':'No ad required'}</b> for each reveal</div>
      <div><b>${nf(mins)} min</b> of real listening for a full code</div>
    </div></div>`;
}

function paintRules(){
  const s=D.settings;
  $('gcRulesBody').innerHTML=`
  <form class="panel hf-admin-form" id="gcRulesForm">
    <div class="section-title"><div><h3>How a code is assembled</h3>
      <p>Each fragment is released by the app's own verified-listening signal. Ads are not required.</p></div>
      <button class="button primary">Save</button></div>
    <div class="hf-field-grid">
      <label>Get Code<select name="code_enabled"><option value="1"${s.code_enabled?' selected':''}>On</option><option value="0"${!s.code_enabled?' selected':''}>Off — hidden on the home screen</option></select></label>
      <label>Fragments per code<input name="code_fragments" type="number" min="2" max="8" value="${esc(s.code_fragments)}"></label>
      <label>Letters per fragment<input name="code_fragment_length" type="number" min="2" max="6" value="${esc(s.code_fragment_length)}"></label>
    </div>
    <ul class="gc-fixed">
      <li><b>${nf(s.code_fragment_seconds)}s</b> of verified listening per fragment <em>Rewards → Listening &amp; Cash</em></li>
      <li><b>One fragment per track</b> <em>enforced by the table, not a setting</em></li>
    </ul>
    ${previewHtml()}
    <div class="form-message"></div>
  </form>`;
  wire($('gcRulesForm'),()=>load());
  // Redraw the preview as the dials move, so the operator sees the card change.
  ['code_fragments','code_fragment_length'].forEach(name=>{
    const el=$('gcRulesForm').elements[name];if(!el)return;
    el.addEventListener('input',()=>{
      const f=$('gcRulesForm'),p=Object.fromEntries(new FormData(f));
      D.settings.code_fragments=Number(p.code_fragments)||D.settings.code_fragments;
      D.settings.code_fragment_length=Number(p.code_fragment_length)||D.settings.code_fragment_length;
      f.querySelector('.gc-preview').outerHTML=previewHtml();
    });
  });
}

function paintReward(){
  const s=D.settings;
  $('gcRewardBody').innerHTML=`
  <form class="panel hf-admin-form" id="gcRewardForm">
    <div class="section-title"><div><h3>What a finished code pays</h3>
      <p>Cash is authored in pesos and converted per region. Streak can be converted to Hearn Cash; it does not affect payout review order.</p></div>
      <button class="button primary">Save</button></div>
    <div class="hf-field-grid">
      <label>Hearn Coin<input name="code_reward_points" type="number" min="0" value="${esc(s.code_reward_points)}"></label>
      <label>Hearn Cash (₱)<input name="code_reward_cash_php" type="number" step="0.01" min="0" value="${esc(s.code_reward_cash_php)}"></label>
      <label>Streak<input name="code_reward_streak" type="number" min="0" max="100" value="${esc(s.code_reward_streak)}"></label>
      <label>Codes per day<input name="code_daily_max" type="number" min="1" max="50" value="${esc(s.code_daily_max)}"></label>
      <label>Rewarded ad per fragment<select name="code_ad_per_fragment"><option value="1"${Number(s.code_ad_per_fragment)?' selected':''}>On — verify each reveal</option><option value="0"${Number(s.code_ad_per_fragment)?'':' selected'}>Off — reveals are ad-free</option></select></label>
      <label>Cooldown after a claim (min)<input name="code_cooldown_minutes" type="number" min="0" max="10080" value="${esc(s.code_cooldown_minutes)}"></label>
      <label>Hours to finish a code<input name="code_expiry_hours" type="number" min="1" max="720" value="${esc(s.code_expiry_hours)}"></label>
    </div>
    <p class="gc-tiny">A full code costs about <b>${nf(Math.round(Number(s.code_fragments)*Number(s.code_fragment_seconds)/60))} minutes</b> of verified listening and pays
      <b>${nf(s.code_reward_points)}</b> Hearn Coin${Number(s.code_reward_cash_php)>0?` + <b>${esc(D.reward_label)}</b>`:''}${Number(s.code_reward_streak)>0?` + <b>${nf(s.code_reward_streak)}</b> streak`:''}.</p>
    <div class="form-message"></div>
  </form>`;
  wire($('gcRewardForm'),()=>load());
}

async function loadRuns(status){
  const box=$('gcRunsBody');
  box.innerHTML='<p class="wz-muted">Loading…</p>';
  const j=await post({operation:'runs',status});
  if(!j.success){box.innerHTML=`<p class="wz-muted">${esc(j.message||'Could not load runs.')}</p>`;return;}
  box.innerHTML=`<div class="panel gc-runs"><div class="section-title"><div><h3>Runs</h3>
      <p>The code itself is never loaded here — a code that can be read is a code that can be handed out.</p></div>
      <button class="button ghost" type="button" id="gcStale">Close stale runs</button></div>
    <nav class="wz-tabs">${['open','claimed','expired'].map(t=>`<button type="button" class="${t===j.status?'on':''}" data-gc-tab="${t}">${t[0].toUpperCase()+t.slice(1)}</button>`).join('')}</nav>
    <table><thead><tr><th>Listener</th><th>Progress</th><th>Started</th><th></th></tr></thead><tbody>
    ${j.runs.length?j.runs.map(r=>`<tr>
      <td><b>${esc(r.who)}</b><br><small class="wz-muted">#${nf(r.user_id)}</small></td>
      <td><span class="gc-bar" style="display:inline-block;width:80px;vertical-align:middle"><i style="width:${Math.min(100,r.percent)}%"></i></span>
        <small>${nf(r.found)}/${nf(r.required)}</small></td>
      <td><small>${esc(String(r.started_at||'').slice(0,16))}</small></td>
      <td>${r.status==='open'?`<button type="button" class="button ghost danger-text" data-gc-expire="${r.id}">Expire</button>`:''}</td></tr>`).join('')
      :'<tr><td colspan="4" class="wz-muted">Nobody is mid-code.</td></tr>'}
    </tbody></table></div>`;
  box.querySelectorAll('[data-gc-tab]').forEach(b=>b.onclick=()=>loadRuns(b.dataset.gcTab));
  box.querySelectorAll('[data-gc-expire]').forEach(b=>b.onclick=()=>WaizUX.run({
    trigger:b,scope:b.closest('tr'),label:'Expiring',done:'Run expired',fail:'Could not expire it',
    confirm:{tone:'warn',icon:'status',kicker:'EXPIRE RUN',title:'Expire this code run?',
      message:'The fragments found so far are discarded and the listener can start a new code. Nothing is credited.',confirmText:'Expire run'},
    task:()=>guard({operation:'expire_run',id:Number(b.dataset.gcExpire)}),after:()=>loadRuns(j.status)}));
  $('gcStale').onclick=()=>WaizUX.run({trigger:$('gcStale'),label:'Closing',done:'Stale runs closed',fail:'Could not close them',
    task:()=>guard({operation:'expire_stale'}),after:()=>loadRuns(j.status)});
}

async function load(){
  const j=await post({operation:'load'});
  if(!j.success){$('gcGrid').innerHTML=`<div class="notice danger">${esc(j.message||'Could not load Get Code.')}</div>`;
    $('gcBadge').textContent='ERROR';$('gcBadge').className='badge danger';return;}
  D=j;paintGrid();paintRules();paintReward();
}
load();
})();
</script>
<?php endif ?>

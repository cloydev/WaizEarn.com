<?php
/**
 * Hearnify Control — every tunable number in one place.
 *
 * These all lived in hf_reward_settings and were editable only through
 * phpMyAdmin. Card-grid + one modal per group, per the dashboard convention,
 * and each field is range-clamped server side so a live economy cannot be
 * tuned into a hole.
 */
?>
<div class="module-head">
  <div><span class="hero-kicker">HEARNIFY</span><h2>Control</h2>
    <p>The listening loop, energy, streak, boosts, payouts and ads — all the numbers the app runs on.</p></div>
</div>

<?php if (!hfHasDatabase()): ?>
<div class="panel empty"><b>Database setup required</b>Control loads from the dedicated Hearnify database.</div>
<?php else: ?>
<script src="assets/js/hf-board.js?v=<?=filemtime(dirname(__DIR__, 2) . '/assets/js/hf-board.js')?>"></script>

<div class="kr-grid" id="hcxGrid"><p class="wz-muted">Loading…</p></div>

<div class="dash-modal kr-modal" id="hcxModal" aria-hidden="true"><div class="modal-backdrop" data-hcx-close></div>
<section class="modal-dialog wide"><header><div><span id="hcxKicker">SETTINGS</span><h3 id="hcxTitle">Settings</h3></div>
<button type="button" class="icon-button" data-hcx-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="hcxBody"><p class="wz-muted">Loading…</p></div></section></div>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const $=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const post=async p=>{const r=await fetch('api/hearnify/control.php',{method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};

let FIELDS=[],GROUPS={};
const ICON={listening:'♫',energy:'⚡',streak:'\u{1f525}',boost:'✨',
            songboost:'\u{1f4c8}',payouts:'\u{1f4b8}',ads:'\u{1f4fa}'};

const open=()=>{const m=$('hcxModal');m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const close=()=>{const m=$('hcxModal');m.classList.remove('open');m.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-hcx-close]').forEach(b=>b.onclick=close);
document.addEventListener('keydown',e=>{if(e.key==='Escape')close();});

async function load(){
  const j=await post({operation:'list'});
  FIELDS=j.fields||[];GROUPS=j.groups||{};
  $('hcxGrid').innerHTML=Object.entries(GROUPS).map(([g,label])=>{
    const n=FIELDS.filter(f=>f.group===g).length;
    return `<button type="button" class="kr-card" data-hcx-group="${esc(g)}">
      <span class="kr-card-ico">${ICON[g]||'⚙'}</span>
      <span class="kr-card-copy"><b>${esc(label)}</b><small>${n} setting${n===1?'':'s'}</small></span>
      <i>Open</i></button>`;}).join('');
  // The streak ladder is rows, not settings, so it gets its own card.
  $('hcxGrid').insertAdjacentHTML('beforeend',
    `<button type="button" class="kr-card" id="hcxLadderCard">
       <span class="kr-card-ico">\u{1f3c6}</span>
       <span class="kr-card-copy"><b>Streak ladder</b><small>What each streak day pays.</small></span>
       <i>Open</i></button>`);
  // Not settings rows either: one is a flag file, the other a device verdict.
  $('hcxGrid').insertAdjacentHTML('beforeend',
    `<a class="kr-card" href="?page=hearnify-access">
       <span class="kr-card-ico">\u{1f6e1}</span>
       <span class="kr-card-copy"><b>Access &amp; guard</b><small>Maintenance, the admin bypass and the ad-block guard.</small></span>
       <i>Open</i></a>`);
  document.getElementById('hcxLadderCard').onclick=showLadder;
  document.querySelectorAll('[data-hcx-group]').forEach(b=>b.onclick=()=>showGroup(b.dataset.hcxGroup));
}

function showGroup(g){
  const rows=FIELDS.filter(f=>f.group===g);
  $('hcxKicker').textContent='HEARNIFY';
  $('hcxTitle').textContent=GROUPS[g]||'Settings';
  $('hcxBody').innerHTML=`
    <form class="panel hf-admin-form" id="hcxForm">
      <div class="section-title"><div><h3>${esc(GROUPS[g]||'')}</h3>
        <p class="wz-muted">Every value is range-checked on the server, so a number that would outrun ad revenue is refused rather than saved.</p></div>
        <button class="button primary" type="submit">Save</button></div>
      <div class="hfc-card-grid">
        ${rows.map(f=>`<label>${esc(f.label)}
          <input data-key="${esc(f.key)}" type="number" step="${f.key.startsWith('fee_')?'0.01':'1'}"
                 min="${f.min}" max="${f.max}" value="${esc(f.value)}">
          ${f.help?`<span class="wz-muted" style="text-transform:none;letter-spacing:0;font-weight:600">${esc(f.help)}</span>`:''}
          <span class="wz-muted" style="text-transform:none;letter-spacing:0">Allowed ${f.min}–${f.max}</span>
        </label>`).join('')}
      </div>
      <div class="form-message" id="hcxMsg"></div>
    </form>`;
  $('hcxForm').onsubmit=async e=>{
    e.preventDefault();
    const btn=e.target.querySelector('button[type=submit]'),msg=$('hcxMsg');
    btn.disabled=true;const label=btn.textContent;btn.textContent='Saving…';
    msg.className='form-message';msg.textContent='';
    try{
      const values={};
      e.target.querySelectorAll('[data-key]').forEach(i=>{values[i.dataset.key]=i.value;});
      const j=await post({operation:'save',values});
      if(!j.success)throw new Error(j.message||'Could not save.');
      msg.className='form-message ok';msg.textContent=j.message;
      await load();
    }catch(err){msg.className='form-message bad';msg.textContent=err.message;}
    finally{btn.disabled=false;btn.textContent=label;}
  };
  open();
}
async function showLadder(){
  /*
   * The streak ladder IS the streak-badge table, so it is the same board as
   * Rewards › Streak badges and Hearn Cash › Streak badges, saved through the
   * one writer (api/hearnify/rewards.php save_board). The old editor here
   * deleted every badge and re-inserted it (icons lost) and refused any day
   * above 200 — so it could not save the 10,000-day ladder at all.
   */
  const j=await post({operation:'streak_list'});
  const rows=j.rows||[], rate=Number(j.rate||1500);
  const peso=(type,amt)=>type==='cash'?Number(amt||0):Number(amt||0)/rate;
  $('hcxKicker').textContent='HEARNIFY';
  $('hcxTitle').textContent='Streak ladder';
  const line=b=>`<tr data-row>
      <td data-l="Streak"><input type="hidden" data-f="id" value="${esc(b.id||'')}"><input type="number" min="1" data-f="days" value="${esc(b.days)}" aria-label="Streak"></td>
      <td data-l="Name"><input data-f="name" maxlength="60" value="${esc(b.name||'')}" aria-label="Badge name"></td>
      <td data-l="Icon"><input data-f="icon_key" maxlength="40" value="${esc(b.icon_key||'streak')}" aria-label="Icon"></td>
      <td data-l="Pays"><select data-f="reward_type" aria-label="Reward type"><option value="points"${b.reward_type==='points'?' selected':''}>Points</option><option value="cash"${b.reward_type==='cash'?' selected':''}>Cash</option></select></td>
      <td data-l="Amount"><input type="number" step="0.01" min="0" data-f="reward_amount" value="${esc(Number(b.reward_amount))}" aria-label="Amount"></td>
      <td class="hfb-note" data-peso>≈ ₱${peso(b.reward_type,b.reward_amount).toFixed(2)}</td>
      <td class="hfb-on"><input type="checkbox" data-f="active" ${Number(b.active)?'checked':''} aria-label="Rung on"></td>
      <td class="hfb-on"><button type="button" class="hfb-x" data-hfb-del="${esc(b.id||'')}" aria-label="Delete rung" title="Delete rung">×</button></td></tr>`;
  $('hcxBody').innerHTML=`
    <form class="panel hfb hfb-dense" data-hf-board="badges" id="hcxLadder">
      <div class="section-title"><div><h3>Board</h3>
        <p>What each streak milestone pays. The same ladder as Rewards › Streak badges — one table, saved in one place.</p></div>
        <div class="management-head-actions"><span class="badge" id="hcxTotal"></span><button class="button ghost" type="button" data-hfb-add>＋ Rung</button><button class="button primary" type="submit">Save</button></div></div>
      <div class="table-wrap"><table class="hfb-table">
        <thead><tr><th>Streak</th><th>Name</th><th>Icon</th><th>Pays</th><th>Amount</th><th>Worth</th><th class="hfb-on">On</th><th></th></tr></thead>
        <tbody data-hfb-body>${rows.length?rows.map(line).join(''):'<tr data-hfb-empty><td colspan="8" class="hfb-note">No rungs yet.</td></tr>'}</tbody></table></div>
      <template data-hfb-row>${line({id:'',days:'',name:'New rung',icon_key:'streak',reward_type:'points',reward_amount:1000,active:1})}</template>
      <p class="hfb-help">Worth is the peso value at ${rate.toLocaleString()} points = ₱1.</p>
      <div class="form-message"></div>
    </form>`;
  const form=$('hcxLadder');
  const retotal=()=>{let t=0;form.querySelectorAll('tr[data-row]').forEach(tr=>{
    const v=peso(tr.querySelector('[data-f=reward_type]').value,tr.querySelector('[data-f=reward_amount]').value);
    tr.querySelector('[data-peso]').textContent='≈ ₱'+v.toFixed(2);
    if(tr.querySelector('[data-f=active]').checked)t+=v;});
    $('hcxTotal').textContent='Whole ladder ≈ ₱'+t.toLocaleString(undefined,{maximumFractionDigits:2});};
  form.addEventListener('input',retotal);form.addEventListener('change',retotal);retotal();
  HfBoard.bind(form,{url:'api/hearnify/rewards.php',csrf:CSRF,done:'Streak ladder saved',
    onDelete:async(tr,b)=>{const o=await WaizUX.run({trigger:b,scope:tr,label:'Deleting',done:'Rung deleted',fail:'Could not delete the rung',
      confirm:{tone:'danger',icon:'trash',kicker:'REMOVE RUNG',title:'Delete this streak rung?',message:'The badge stops being awarded. Listeners who already earned it keep it on their profile.',confirmText:'Delete rung'},
      task:async()=>{const r=await fetch('api/hearnify/rewards.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},
        body:JSON.stringify({operation:'delete_badge',id:Number(b.dataset.hfbDel),csrf_token:CSRF})});const x=await r.json();
        if(!x.success)throw new Error(x.message||'Could not delete.');return x;}});
      if(o.ok)setTimeout(retotal,0);return !!o.ok;}});
  open();
}
load();
})();
</script>
<?php endif ?>

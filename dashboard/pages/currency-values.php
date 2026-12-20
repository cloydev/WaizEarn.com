<?php
/**
 * Currency Values.
 *
 * One card per currency, one modal to edit it — the admin never scrolls a wall
 * of inputs. Every card shows the number that actually matters: what the
 * minimum withdrawal becomes in that currency.
 *
 * Reads/writes reward setting `currency_rates` through
 * get_currency_rates / save_currency_rate / reset_currency_rate. The seeded
 * rates in waiz-locale.php stay as the documented baseline, so Reset always works.
 */
?>
<div class="module-head"><div><span class="hero-kicker">MONEY</span><h2>Currency Values</h2><p>What ₱1 is worth in every currency the apps pay out in. Points never change — 1,000 points is always ₱1 — only the currency it is shown and paid in.</p></div><span class="badge safe" id="cvBadge">LOADING</span></div>

<p class="rw-note">Amounts round in the direction that protects the business: a <b>goal</b> rounds up so the player always reaches the peso value, a <b>payout</b> rounds down so we never hand over more than we owe. A rate or step that would break either rule is refused when you save.</p>

<div class="rw-grid" id="cvGrid"><div class="directory-loading"><span></span>Loading currencies…</div></div>

<div class="dash-modal rw-modal" id="cdModal" aria-hidden="true">
  <div class="modal-backdrop" data-cd-close></div>
  <section class="modal-dialog rw-dialog" role="dialog" aria-modal="true">
    <header><div><span>EVERY PLAYER</span><h3>Default language &amp; currency</h3></div>
      <button type="button" class="icon-button" data-cd-close aria-label="Close">×</button></header>
    <form id="cdForm" class="rw-modal-body" autocomplete="off">
      <p class="rw-note">These defaults apply to apps that allow company overrides. <b>Learnify and Hearnify always start in English, preserve each player's language choice, and show the currency of their detected country.</b> Their money values still use the rates on this page.</p>
      <div class="rw-fields">
        <label class="rw-field"><span>Default language</span><select id="cdLang"></select>
          <small>Leave on “Follow the country” to keep the automatic behaviour.</small></label>
        <label class="rw-field"><span>Default currency</span><select id="cdCur"></select>
          <small>Leave on “Follow the country” to keep the automatic behaviour.</small></label>
      </div>
      <label class="rw-check wide"><input type="checkbox" id="cdLock">
        <span><b>Apply to players who already chose</b>
        <small>Off: this is only the starting point, and anyone who picked a language keeps it. On: everybody is moved onto these values.</small></span></label>
      <div class="rw-head"><b>What players will see</b></div>
      <div class="rw-fields" id="cdPreview"></div>
    </form>
    <footer class="rw-modal-foot">
      <span class="form-message" id="cdMsg"></span>
      <button class="button ghost" type="button" data-cd-close>Cancel</button>
      <button class="button primary" id="cdSave" type="submit" form="cdForm">Save default</button>
    </footer>
  </section>
</div>

<div class="dash-modal rw-modal" id="cvModal" aria-hidden="true">
  <div class="modal-backdrop" data-cv-close></div>
  <section class="modal-dialog rw-dialog" role="dialog" aria-modal="true" aria-labelledby="cvTitle">
    <header><div><span id="cvKicker">CURRENCY</span><h3 id="cvTitle">Edit</h3></div>
      <button type="button" class="icon-button" data-cv-close aria-label="Close">×</button></header>
    <form id="cvForm" class="rw-modal-body" autocomplete="off">
      <input type="hidden" id="cvCode">
      <div class="rw-fields">
        <label class="rw-field"><span>Units per ₱1</span>
          <input id="cvRate" type="number" step="any" min="0" required>
          <small id="cvRateHint">How much of this currency one peso is worth.</small></label>
        <label class="rw-field"><span>Rounding step</span>
          <input id="cvStep" type="number" step="0.000001" min="0.000001" required>
          <small>Every amount lands on a multiple of this, so players never see decimals.</small></label>
      </div>
      <div class="rw-head"><b>Live preview</b><small>Recalculated as you type, using the same maths the apps use.</small></div>
      <div class="rw-fields" id="cvPreview"></div>
      <p class="rw-note" id="cvWarn" hidden></p>
    </form>
    <footer class="rw-modal-foot">
      <span class="form-message" id="cvMsg"></span>
      <button class="button ghost danger-text" type="button" id="cvReset">Reset to default</button>
      <button class="button ghost" type="button" data-cv-close>Cancel</button>
      <button class="button primary" id="cvSave" type="submit" form="cvForm">Save currency</button>
    </footer>
  </section>
</div>

<script>
(()=>{
const $=id=>document.getElementById(id);
const esc=s=>{const d=document.createElement('div');d.textContent=String(s??'');return d.innerHTML;};
let list=[], refPhp=600, current=null, defaults=null;

async function wz(action,payload={}){
  const fd=new FormData(); fd.append('admin_action',action);
  Object.entries(payload).forEach(([k,v])=>fd.append(k,v));
  const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});
  const t=await r.text();
  try{return JSON.parse(t);}catch(_){return {success:false,message:'Unexpected response from the dashboard.'};}
}
const openM=id=>{const m=$(id);m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeM=id=>{const m=$(id);m.classList.remove('open');m.setAttribute('aria-hidden','true');
  if(!document.querySelector('.dash-modal.open'))document.body.classList.remove('modal-open');};

/* Mirrors waiz-locale.php so the preview never disagrees with the server. */
const fmt=(amount,c)=>{
  const decimals=Number(c.dec||0);
  const n=Number(amount||0).toLocaleString('en-US',{minimumFractionDigits:decimals,maximumFractionDigits:decimals});
  const gap=c.space?' ':'';
  return c.pos==='after' ? (n+gap+c.symbol) : (c.symbol+gap+n);
};
const roundTo=(v,step,dir)=>{
  step=Math.max(0.000001,step); if(v<=0)return 0;
  let out=(dir==='payout'?Math.floor(v/step+1e-9):Math.ceil(v/step-1e-9))*step;
  return Math.round(out*1000000)/1000000;
};

function renderGrid(){
  const d=defaults||{};
  const forced=(d.language||d.currency)
    ? `${d.language?esc(d.language):'auto'} · ${d.currency?esc(d.currency):'auto'}${d.lock?' · locked':''}`
    : 'Following each country';
  // The default panel leads the grid: it changes what every other card means.
  $('cvGrid').innerHTML=`<button type="button" class="rw-card cv-default" id="cvDefaultCard">
      <span class="rw-ico">🌐</span>
      <span class="rw-copy"><b>Default language &amp; currency</b>
        <small>Override the country a player connects from — show everyone one language and one currency.</small></span>
      <em>${forced}</em></button>`
    + list.map(c=>`<button type="button" class="rw-card" data-cv="${esc(c.code)}">
      <span class="rw-ico cv-flagwrap"><span class="wz-flag wz-flag-${esc(c.flag_cc||'unknown')}" role="img" aria-label="${esc(c.name)}"></span></span>
      <span class="rw-copy"><b>${esc(c.code)} · ${esc(c.name)}</b>
        <small>${esc(c.preview.one_php)} · minimum cash out ${esc(c.preview.require)}</small></span>
      <em>${c.customised?'Edited':'Default'}</em></button>`).join('');
  document.querySelectorAll('[data-cv]').forEach(b=>b.onclick=()=>openCurrency(b.dataset.cv));
  $('cvDefaultCard').onclick=openDefaults;
}

function preview(){
  if(!current)return;
  const rate=Number($('cvRate').value||0), step=Math.max(0.000001,Number($('cvStep').value||1));
  const precision=(String(step).split('.')[1]||'').length;
  const c={symbol:current.symbol,pos:current.pos,space:current.space,dec:Math.max(Number(current.dec||0),precision)};
  const rows=[];
  if(rate>0){
    const req=roundTo(refPhp*rate,step,'require'), pay=roundTo(refPhp*rate,step,'payout');
    const back=pay/rate, needed=req/rate;
    // The true rate, not the step-rounded one, and inverted when the currency
    // is worth more than a peso so it never reads as "€0".
    rows.push(rate>=1
      ? ['₱1 is worth', fmt(Math.round(rate*100)/100,c)]
      : [`1 ${current.code} is worth`, '₱'+(1/rate).toLocaleString('en-US',{maximumFractionDigits:0})]);
    rows.push([`Minimum cash out (₱${refPhp.toLocaleString()})`, fmt(req,c)]);
    rows.push(['We pay out', fmt(pay,c)]);
    rows.push(['That payout costs us', '₱'+back.toLocaleString('en-US',{maximumFractionDigits:2})]);
    rows.push(['Player must earn', '₱'+needed.toLocaleString('en-US',{maximumFractionDigits:0})]);
    const over=(needed-refPhp)/refPhp*100;
    const warn=$('cvWarn');
    if(back>refPhp+0.011){
      warn.hidden=false; warn.className='rw-note cv-bad';
      warn.textContent='This pays out more than the peso value — it would lose money on every withdrawal. Lower the step or the rate.';
    } else if(over>25){
      warn.hidden=false; warn.className='rw-note cv-bad';
      warn.textContent=`This step inflates a ₱${refPhp.toLocaleString()} goal to ₱${Math.round(needed).toLocaleString()} of earnings. Use a smaller step.`;
    } else if(over>8){
      warn.hidden=false; warn.className='rw-note cv-warn';
      warn.textContent=`Rounding up adds ${over.toFixed(1)}% to the goal. That is normal for a coarse step, just be aware of it.`;
    } else warn.hidden=true;
  }
  $('cvPreview').innerHTML=rows.map(([k,v])=>`<div class="rw-readout"><span>${esc(k)}</span><b>${esc(v)}</b></div>`).join('');
}

function openCurrency(code){
  current=list.find(c=>c.code===code); if(!current)return;
  $('cvTitle').textContent=`${current.code} · ${current.name}`;
  $('cvKicker').textContent=current.customised?'EDITED VALUE':'DEFAULT VALUE';
  $('cvRate').value=current.rate;
  $('cvStep').value=current.step;
  $('cvRateHint').textContent=current.code==='PHP'
    ? 'The peso is the base currency. Its value is fixed at 1 and cannot be changed.'
    : current.code==='USD' ? 'USD uses the fixed platform rate: $1 = ₱60.'
    : `How much ${current.name} one peso is worth.`;
  const locked=current.code==='PHP';
  $('cvRate').disabled=locked||current.code==='USD'; $('cvStep').disabled=locked;
  $('cvSave').disabled=locked; $('cvReset').hidden=locked||!current.customised;
  $('cvMsg').textContent=''; $('cvMsg').className='form-message';
  preview(); openM('cvModal');
}
['cvRate','cvStep'].forEach(id=>$(id).addEventListener('input',preview));

$('cvForm').onsubmit=async e=>{
  e.preventDefault(); if(!current)return;
  const msg=$('cvMsg'), code=current.code;
  msg.className='form-message'; msg.textContent='';
  const outcome=await WaizUX.run({
    trigger:$('cvSave'),
    label:'Saving',done:`${code} rate saved`,fail:'Could not save this currency',
    working:`Rate ${$('cvRate').value} · step ${$('cvStep').value}`,
    task:()=>WaizUX.legacyAction('save_currency_rate',{code,rate:$('cvRate').value,step:$('cvStep').value}),
    after:async()=>{await load();setTimeout(()=>closeM('cvModal'),700);},
  });
  if(outcome.ok){msg.className='form-message success';msg.textContent=outcome.result?.message||'Saved.';}
  else if(outcome.error){msg.className='form-message error';msg.textContent=outcome.error.message;}
};
$('cvReset').onclick=async e=>{
  if(!current)return;
  const msg=$('cvMsg'); msg.className='form-message'; msg.textContent='';
  const outcome=await WaizUX.run({
    trigger:e.currentTarget,
    label:'Resetting',done:`${current.code} reset to default`,fail:'Could not reset this currency',
    confirm:{
      tone:'warn',icon:'coins',kicker:'RESTORE DEFAULT',
      title:`Reset ${current.code} to its default rate?`,
      message:'The conservative built-in rate and redeem step come back. Any custom values you tuned for this currency are lost.',
      confirmText:'Reset to default',
      facts:[['Currency',current.code||'—'],['Current rate',String(current.rate??'—')],['Current step',String(current.step??'—')]],
    },
    task:()=>WaizUX.legacyAction('reset_currency_rate',{code:current.code}),
    after:async()=>{await load();setTimeout(()=>closeM('cvModal'),700);},
  });
  if(outcome.ok){msg.className='form-message success';msg.textContent=outcome.result?.message||'Reset.';}
  else if(outcome.error){msg.className='form-message error';msg.textContent=outcome.error.message;}
};
document.querySelectorAll('[data-cv-close]').forEach(b=>b.onclick=()=>closeM('cvModal'));
document.addEventListener('keydown',e=>{
  if(e.key!=='Escape')return;
  const open=[...document.querySelectorAll('.rw-modal.open')].pop();
  if(open)closeM(open.id);
});

function cdPreview(){
  const lang=$('cdLang').value, cur=$('cdCur').value, lock=$('cdLock').checked;
  const rows=[
    ['A player in Japan', lang||cur ? `${lang||'japanese'} · ${cur||'JPY'}` : 'japanese · JPY'],
    ['A player in Cambodia', lang||cur ? `${lang||'khmer'} · ${cur||'KHR'}` : 'khmer · KHR'],
    ['Someone who already chose', lock ? 'moved onto the default' : 'keeps their language; currency follows the default or country'],
  ];
  $('cdPreview').innerHTML=rows.map(([k,v])=>`<div class="rw-readout"><span>${esc(k)}</span><b>${esc(v)}</b></div>`).join('');
}
function openDefaults(){
  const d=defaults||{};
  $('cdLang').innerHTML='<option value="">Follow the country</option>'
    +(d.languages||[]).map(l=>`<option value="${esc(l.key)}">${esc(l.native)} · ${esc(l.label)}</option>`).join('');
  $('cdCur').innerHTML='<option value="">Follow the country</option>'
    +(d.currencies||[]).map(c=>`<option value="${esc(c.code)}">${esc(c.code)} · ${esc(c.name)}</option>`).join('');
  $('cdLang').value=d.language||''; $('cdCur').value=d.currency||''; $('cdLock').checked=!!d.lock;
  $('cdMsg').textContent=''; $('cdMsg').className='form-message';
  cdPreview(); openM('cdModal');
}
['cdLang','cdCur','cdLock'].forEach(id=>$(id).addEventListener('change',cdPreview));
$('cdForm').onsubmit=async e=>{
  e.preventDefault();
  const msg=$('cdMsg'), locking=$('cdLock').checked;
  msg.className='form-message'; msg.textContent='';
  const outcome=await WaizUX.run({
    trigger:$('cdSave'),
    label:'Saving',done:'Locale defaults saved',fail:'Could not save the locale defaults',
    confirm:locking?{
      tone:'warn',icon:'coins',kicker:'LOCK EVERY ACCOUNT',
      title:'Force this language and currency on everyone?',
      message:'Locking overrides what each user picked and what their region resolves to. Every balance in the apps is re-labelled with this currency.',
      confirmText:'Lock it in',
      facts:[['Language',$('cdLang').value],['Currency',$('cdCur').value]],
      note:'Unlock again from this same panel if the rollout goes wrong.',
    }:null,
    task:()=>WaizUX.legacyAction('save_locale_defaults',{language:$('cdLang').value,currency:$('cdCur').value,lock:locking?1:0}),
    after:async()=>{await load();setTimeout(()=>closeM('cdModal'),900);},
  });
  if(outcome.ok){msg.className='form-message success';msg.textContent=outcome.result?.message||'Saved.';}
  else if(outcome.error){msg.className='form-message error';msg.textContent=outcome.error.message;}
};
document.querySelectorAll('[data-cd-close]').forEach(b=>b.onclick=()=>closeM('cdModal'));

async function load(){
  const j=await wz('get_currency_rates');
  if(!j.success){
    $('cvGrid').innerHTML=`<div class="notice danger">${esc(j.message||'Could not load currencies.')}</div>`;
    $('cvBadge').textContent='ERROR'; $('cvBadge').className='badge danger'; return;
  }
  list=j.currencies||[]; refPhp=Number(j.reference_php||600);
  const dj=await wz('get_locale_defaults');
  defaults=dj.success?dj.defaults:{};
  $('cvBadge').textContent=`${list.length} CURRENCIES`;
  renderGrid();
}
load();
})();
</script>

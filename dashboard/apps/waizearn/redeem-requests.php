<?php
/* The payout marks are resolved from waiz-locale.php so this queue can never
   disagree with what the player picked inside the apps. */
if (function_exists('waizLocaleEngine')) waizLocaleEngine();
$rdMarks = [];
if (function_exists('waizWalletMethodMarks')) {
    foreach (waizWalletMethodMarks() as $k => $m) {
        $rdMarks[$k] = ['label' => $m['label'], 'icon' => waizWalletMethodIcon($k)];
    }
    $rdMarks['wallet'] = ['label' => 'Wallet', 'icon' => waizWalletMethodIcon('')];
}
?>
<div class="module-head"><div><span class="hero-kicker">CASH OUT QUEUE</span><h2>Redeem requests</h2><p>Learnify and PaldEarn payout requests in one queue. Approving marks the payout confirmed; declining refunds the points with your note.</p></div><span class="badge safe" id="rdCount">…</span></div>

<section class="wz-toolbar">
  <input id="rdSearch" type="search" placeholder="Search username, ID, or account…">
  <select id="rdFilter"><option value="pending" selected>Pending</option><option value="all">All</option><option value="success">Confirmed</option><option value="declined">Declined</option></select>
  <button class="button primary" id="rdSearchBtn">Search</button>
  <div class="wz-toolbar-bulk"><button class="button secondary" id="rdScriptsBtn">Decline scripts</button></div>
</section>

<div class="wz-queue-grid" id="rdGrid"><div class="directory-loading"><span></span>Loading redeem requests…</div></div>

<div class="dash-modal" id="rdDeclineModal" aria-hidden="true"><div class="modal-backdrop" data-rdd-close></div>
<section class="modal-dialog"><header><div><span>DECLINE + REFUND</span><h3 id="rddTitle">Decline request</h3></div><button type="button" class="icon-button" data-rdd-close aria-label="Close">×</button></header>
<form id="rddForm" class="wz-form">
 <label>Saved decline scripts<select id="rddScript"><option value="">— Write my own note —</option></select></label>
 <label>Note sent to the user<textarea id="rddNote" rows="4" maxlength="500" placeholder="Why this payout was declined"></textarea></label>
 <div class="form-message" id="rddMessage"></div>
 <footer><button class="button danger-button" type="submit">Decline &amp; refund points</button></footer>
</form></section></div>

<div class="dash-modal" id="rdScriptsModal" aria-hidden="true"><div class="modal-backdrop" data-rds-close></div>
<section class="modal-dialog"><header><div><span>REUSABLE NOTES</span><h3>Decline scripts</h3></div><button type="button" class="icon-button" data-rds-close aria-label="Close">×</button></header>
<div class="wz-form"><div id="rdsList" class="wz-script-list"></div>
<form id="rdsForm"><input type="hidden" id="rdsId" value="0">
 <label>Title<input id="rdsTitle" maxlength="120" required placeholder="e.g. Wrong GCash number"></label>
 <label>Script text<textarea id="rdsText" rows="3" maxlength="500" required></textarea></label>
 <div class="form-message" id="rdsMessage"></div>
 <footer><button class="button primary" type="submit">Save script</button></footer>
</form></div></section></div>

<script>
(()=>{const $=id=>document.getElementById(id);let rows=[],scripts=[],declining=null,decliningCard=null;
async function wz(action,payload={}){const fd=new FormData();fd.append('admin_action',action);Object.entries(payload).forEach(([k,v])=>fd.append(k,v));const r=await fetch('../dashboard.php',{method:'POST',body:fd,credentials:'same-origin'});return r.json();}
function esc(s){const d=document.createElement('div');d.textContent=String(s??'');return d.innerHTML;}
const openM=id=>{const m=$(id);m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeM=id=>{const m=$(id);m.classList.remove('open');m.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');};
const RD_MARKS=<?= json_encode($rdMarks, JSON_UNESCAPED_SLASHES) ?>;
/* Mirrors waizWalletMethodKey() in waiz-locale.php: the queue stores loose
   text like "GoTyme Bank" or "paymaya", and both sides must land on the
   same mark. Icon only, with the name kept in alt/title for anyone who does
   not recognise it. */
function markKey(m){const k=String(m||'').toLowerCase().replace(/[^a-z]/g,'');
  if(!k)return'wallet';
  if(k.includes('gcash'))return'gcash';
  if(k.includes('maya'))return'maya';
  if(k.includes('paypal'))return'paypal';
  if(k.includes('gotyme'))return'gotyme';
  if(k.includes('bank'))return'bank';
  return RD_MARKS[k]?k:'wallet';}
function methodMark(m){const e=RD_MARKS[markKey(m)]||RD_MARKS.wallet;
  const name=esc(m||e&&e.label||'Wallet');
  if(!e)return `<b>${name}</b>`;
  return `<img class="wz-wallet-mark" src="${e.icon}" alt="${name}" title="${name}" loading="lazy">`;}
/* Which app a request came from is a mark, not a word: the queue mixes
   Learnify and PaldEarn rows and the logo is recognised faster. */
const RC_APPS={waiz:{name:"Learnify",icon:"../learnify/images/learnify-logo-256.png"},
  paldearn:{name:"PaldEarn",icon:"../learnify/images/icons/paldearn.png?v=20261021"},
  hearnify:{name:"Hearnify",icon:"../hearnify/images/hearnify-logo-256.png"}};
function appIcon(key){const a=RC_APPS[String(key||"waiz").toLowerCase()]||RC_APPS.waiz;return a.icon;}
function appMark(key){const a=RC_APPS[String(key||"waiz").toLowerCase()]||RC_APPS.waiz;
  return `<img class="wz-app-mark" src="${a.icon}" alt="${esc(a.name)}" title="${esc(a.name)}" loading="lazy">`;}
function money(r){const c=String(r.currency||'PHP').toUpperCase(),v=Number(r.php_value??r.pesos??0);return `${c==='USD'?'$':'₱'}${v.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})}`;}
/* Resolving a request must not make it leave the screen or send the queue
   back to the server. Update the record where it sits and repaint — morphing
   turns that one card into its resolved state and touches nothing else. */
function resolveRow(row,status,comment){
  row.status=status;
  row.updated_at=new Date().toLocaleString('sv-SE').replace('T',' ');
  if(comment)row.comment=comment;
  paint();
  WaizUX.syncBadges();
}
function paint(){
  $('rdCount').textContent=`${rows.filter(r=>String(r.status).toLowerCase()==='pending').length} PENDING`;
  if(!rows.length){$('rdGrid').innerHTML='<div class="panel empty"><b>Queue is clear</b>No redeem requests match this filter.</div>';return;}
  WaizUX.patch($('rdGrid'),rows.map((r,i)=>{const st=String(r.status).toLowerCase();
    return `<article class="panel wz-card ${st}" data-key="rd${r.id}">
    <header><span class="wz-card-logo">${r.avatar&&r.avatar!=='default'?`<img src="../${esc(r.avatar)}" alt="" onerror="this.replaceWith(Object.assign(new Image(),{src:appIcon(r.source_app),className:'wz-card-applogo'}))">`:`<img class="wz-card-applogo" src="${appIcon(r.source_app)}" alt="">`}</span>
      <div><b>${esc(r.username||'User')} ${appMark(r.source_app)}</b><small>#${esc(r.user_id)} · ${esc(r.created_at||'')}</small></div>
      <span class="cloud-pill ${st==='pending'?'disconnected':st==='success'||st==='approved'?'connected':'failed'}">${esc(st.toUpperCase())}</span></header>
    <div class="wz-redeem-facts">
      <span><small>PAYOUT</small><b>${money(r)}</b></span>
      <span><small>POINTS</small><b>${Number(r.points||0).toLocaleString()}</b></span>
      <span><small>METHOD</small>${methodMark(r.method)}</span>
      <span><small>ACCOUNT</small><b>${esc(r.acc_number||r.account_number||'—')}</b>${r.account_name?`<i>${esc(r.account_name)}</i>`:''}</span>
    </div>
    ${r.comment?`<p class="wz-muted">Note: ${esc(r.comment)}</p>`:''}
    <footer class="wz-card-actions">
      ${st==='pending'?`<button class="button primary" data-rd-approve="${i}">Approve payout</button><button class="button ghost danger-text" data-rd-decline="${i}">Decline + refund</button>`:`<small class="wz-muted">Resolved ${esc(r.updated_at||'')}</small>`}
    </footer></article>`;}).join(''));
  document.querySelectorAll('[data-rd-approve]').forEach(b=>b.onclick=async()=>{
    const r=rows[b.dataset.rdApprove],card=b.closest('.wz-card');
    // The transfer's reference is recorded with the approval (2026-10-21).
    const ref=await WaizUX.prompt({kicker:'PAYMENT REFERENCE',title:`Reference of the ${money(r)} transfer`,message:'Send the money first, then paste the reference shown by GCash, Maya, PayPal or the TON wallet.',label:'Payment reference',placeholder:'e.g. 9012 345 678901',maxlength:120,confirmText:'Continue'});
    if(ref===null||!ref.trim())return;
    WaizUX.run({
      trigger:b,scope:card,
      label:'Approving',done:'Payout approved',fail:'Could not approve the payout',
      subtitle:`${money(r)} · ${r.username||'user'}`,
      confirm:{
        tone:'success',icon:'cash',kicker:'RELEASE PAYOUT',
        title:`Approve ${money(r)} for ${r.username||'this user'}?`,
        message:'Approving records the payout as sent and closes the request. Mark it approved only after the money has actually left your account.',
        confirmText:'Yes, money was sent',
        facts:[['User',`${r.username||'User'} · #${r.user_id}`],['Payout',money(r)],['Points held',Number(r.points||0).toLocaleString()],['Method',(RD_MARKS[markKey(r.method)]||{}).label||String(r.method||'—')],['Account',[r.acc_number||r.account_number||'—',r.account_name||''].filter(Boolean).join(' · ')],['Requested',r.created_at||'—']],
        note:'Approved payouts cannot be reversed from the dashboard.',
      },
      task:()=>WaizUX.legacyAction('update_redeem',{tx_id:r.id,status:'success',comment:'',row_key:r.row_key||'',payment_ref:ref.trim()}),
      after:()=>resolveRow(r,'success'),
    });
  });
  document.querySelectorAll('[data-rd-decline]').forEach(b=>b.onclick=()=>{declining=rows[b.dataset.rdDecline];decliningCard=b.closest('.wz-card');$('rddTitle').textContent=`Decline ${declining.username}'s ${money(declining)} request`;$('rddNote').value='';$('rddMessage').textContent='';paintScriptSelect();openM('rdDeclineModal');});
}
function paintScriptSelect(){$('rddScript').innerHTML='<option value="">— Write my own note —</option>'+scripts.map((s,i)=>`<option value="${i}">${esc(s.title)}</option>`).join('');}
function paintScriptList(){$('rdsList').innerHTML=scripts.length?scripts.map((s,i)=>`<article><div><b>${esc(s.title)}</b><small>${esc(s.script_text||s.text||'')}</small></div><span><button class="button ghost" data-rds-edit="${i}">Edit</button><button class="button ghost danger-text" data-rds-del="${i}">Delete</button></span></article>`).join(''):'<p class="wz-muted">No saved scripts yet.</p>';
  document.querySelectorAll('[data-rds-edit]').forEach(b=>b.onclick=()=>{const s=scripts[b.dataset.rdsEdit];$('rdsId').value=s.id;$('rdsTitle').value=s.title;$('rdsText').value=s.script_text||s.text||'';});
  document.querySelectorAll('[data-rds-del]').forEach(b=>b.onclick=()=>{
    const s=scripts[b.dataset.rdsDel];
    WaizUX.run({
      trigger:b,scope:b.closest('article'),
      label:'Deleting',done:'Script deleted',fail:'Could not delete the script',
      confirm:{tone:'danger',icon:'trash',kicker:'REMOVE SCRIPT',title:`Delete “${s.title}”?`,message:'The script disappears from the decline picker. Requests already declined keep the note they were sent.',confirmText:'Delete script'},
      task:()=>WaizUX.legacyAction('delete_decline_script',{script_id:s.id}),
      after:loadScripts,
    });
  });}
async function loadScripts(){const j=await wz('get_decline_scripts');scripts=j.scripts||[];paintScriptSelect();paintScriptList();}
async function load(){
  if(!$('rdGrid').dataset.uxLoaded)$('rdGrid').innerHTML=WaizUX.skeleton(3);
  try{
    const j=await wz('get_redeem_requests',{search:$('rdSearch').value.trim(),filter:$('rdFilter').value});
    rows=j.requests||[];paint();$('rdGrid').dataset.uxLoaded='1';
  }catch(error){
    $('rdGrid').innerHTML='<div class="notice danger">The queue could not be loaded. Check your connection and search again.</div>';
    WaizUX.fail(error,'Could not load the queue');
  }
}
$('rddScript').addEventListener('change',()=>{const s=scripts[$('rddScript').value];if(s)$('rddNote').value=s.script_text||s.text||'';});
$('rddForm').onsubmit=async e=>{
  e.preventDefault();if(!declining)return;
  const request=declining,card=decliningCard,note=$('rddNote').value.trim(),message=$('rddMessage');
  message.className='form-message';message.textContent='';
  const outcome=await WaizUX.run({
    trigger:e.submitter,scope:card,
    label:'Refunding',done:'Declined and refunded',fail:'Could not decline the request',
    subtitle:`${money(request)} back to ${request.username||'the user'}`,
    task:()=>WaizUX.legacyAction('update_redeem',{tx_id:request.id,status:'declined',comment:note,row_key:request.row_key||''}),
    after:()=>{
      closeM('rdDeclineModal');
      resolveRow(request,'declined',note);
      declining=null;decliningCard=null;
    },
  });
  if(!outcome.ok&&outcome.error){message.className='form-message error';message.textContent=outcome.error.message;}
};
$('rdsForm').onsubmit=async e=>{
  e.preventDefault();
  const message=$('rdsMessage');message.className='form-message';message.textContent='';
  const outcome=await WaizUX.run({
    trigger:e.submitter,
    label:'Saving',done:'Script saved',fail:'Could not save the script',
    task:()=>WaizUX.legacyAction('save_decline_script',{script_id:$('rdsId').value,title:$('rdsTitle').value.trim(),script_text:$('rdsText').value.trim(),active:1}),
    after:loadScripts,
  });
  if(outcome.ok){$('rdsId').value=0;$('rdsTitle').value='';$('rdsText').value='';}
  else if(outcome.error){message.className='form-message error';message.textContent=outcome.error.message;}
};
$('rdScriptsBtn').onclick=()=>openM('rdScriptsModal');
document.querySelectorAll('[data-rdd-close]').forEach(el=>el.onclick=()=>closeM('rdDeclineModal'));
document.querySelectorAll('[data-rds-close]').forEach(el=>el.onclick=()=>closeM('rdScriptsModal'));
$('rdSearchBtn').onclick=load;$('rdFilter').onchange=load;
$('rdSearch').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();load();}});
load();loadScripts();
})();
</script>

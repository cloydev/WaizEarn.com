<?php
/**
 * Hearnify access — stage, admin bypass, and the ad-block guard.
 *
 * The stage itself (live / maintenance / coming soon) is owned by Mini App Hub,
 * so it is shown here and linked, never edited twice. The maintenance WINDOW
 * posts to api/maintenance.php, the same endpoint the Applications page uses.
 * What this page owns is the part that is Hearnify's alone: who may walk past a
 * closed door, and what happens to a device that filters ads.
 */
?>
<div class="module-head">
  <div><span class="hero-kicker">HEARNIFY ACCESS</span><h2>Access &amp; guard</h2>
    <p>Who gets in while the app is closed, and who is kept out for blocking ads.</p></div>
  <span class="badge" id="acBadge">LOADING</span>
</div>

<?php if (!hfHasDatabase()): ?>
<div class="panel empty"><b>Database setup required</b>Access settings live in the dedicated Hearnify database.</div>
<?php else: ?>

<div class="kr-grid" id="acGrid"><p class="wz-muted">Loading…</p></div>

<div class="dash-modal kr-modal" id="acStage" aria-hidden="true"><div class="modal-backdrop" data-ac-close></div>
<section class="modal-dialog wide"><header><div><span>DOOR</span><h3>Maintenance &amp; coming soon</h3></div>
<button type="button" class="icon-button" data-ac-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="acStageBody"><p class="wz-muted">Loading…</p></div></section></div>

<div class="dash-modal kr-modal" id="acDemo" aria-hidden="true"><div class="modal-backdrop" data-ac-close></div>
<section class="modal-dialog wide"><header><div><span>BYPASS</span><h3>Admin demo access</h3></div>
<button type="button" class="icon-button" data-ac-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="acDemoBody"><p class="wz-muted">Loading…</p></div></section></div>

<div class="dash-modal kr-modal" id="acGuard" aria-hidden="true"><div class="modal-backdrop" data-ac-close></div>
<section class="modal-dialog wide"><header><div><span>DNS / ad filter</span><h3>Ad-block guard</h3></div>
<button type="button" class="icon-button" data-ac-close aria-label="Close">×</button></header>
<div class="kr-modal-body" id="acGuardBody"><p class="wz-muted">Loading…</p></div></section></div>

<style>
/* Page-local: the pinned admin indicator has no equivalent in the shared sheet,
   and it is the one thing an operator needs to SEE before switching it on. */
.ac-tiny{font-size:11.5px;color:var(--muted);margin:8px 0 0;line-height:1.6}
.ac-phone{position:relative;width:170px;height:250px;border-radius:20px;margin:10px auto 0;
  border:1px solid rgba(148,163,184,.24);background:linear-gradient(180deg,#0f1524,#090d16);overflow:hidden}
.ac-phone .app{position:absolute;inset:14px;border-radius:12px;background:rgba(139,92,246,.10);
  display:grid;place-items:center;color:#7d8aa5;font-size:10px;letter-spacing:.14em;text-transform:uppercase}
.ac-pin{position:absolute;top:50%;transform:translateY(-50%);writing-mode:vertical-rl;
  padding:9px 4px;font-size:9px;font-weight:800;letter-spacing:.16em;text-transform:uppercase;
  background:#8b5cf6;color:#fff}
.ac-pin.left{left:0;border-radius:0 8px 8px 0}
.ac-pin.right{right:0;border-radius:8px 0 0 8px}
.ac-verdicts table{width:100%;border-collapse:collapse;font-size:12px}
.ac-verdicts td,.ac-verdicts th{padding:5px 8px;border-bottom:1px solid rgba(127,127,160,.14);text-align:left}
.ac-dns{border:1px solid rgba(127,127,160,.24);border-radius:12px;padding:10px 12px;margin-top:10px}
.ac-dns b{font-size:12px}
.ac-dns ol{margin:6px 0 0 18px;padding:0;font-size:12px;line-height:1.7;color:var(--muted)}
</style>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
const $=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const nf=v=>Number(v||0).toLocaleString();
const post=async(p,url='api/hearnify/access.php')=>{const r=await fetch(url,{method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};
const guard=async(p,url)=>{const j=await post(p,url);if(!j.success)throw new Error(j.message||'That change could not be saved.');return j;};

const open=id=>{const m=$(id);m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{m.classList.remove('open');m.setAttribute('aria-hidden','true');});document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-ac-close]').forEach(b=>b.onclick=closeAll);
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});

let D=null;
const STAGE={active:'Live',maintenance:'Maintenance',coming_soon:'Coming soon'};

function wire(form,operation,url,done){
  form.addEventListener('submit',async e=>{
    e.preventDefault();
    const m=form.querySelector('.form-message'),p=Object.fromEntries(new FormData(form));
    form.querySelectorAll('[type=checkbox]').forEach(x=>p[x.name]=x.checked?1:0);
    m.textContent='';m.className='form-message';
    // api/maintenance.php has no operation field — it is one endpoint, one job.
    if(operation)p.operation=operation;
    const outcome=await WaizUX.run({trigger:e.submitter,label:'Saving',done:'Saved',fail:'Could not save',
      task:()=>guard(p,url),after:done||null});
    if(outcome.ok){m.className='form-message success';m.textContent=outcome.result?.message||'Saved.';}
    else if(outcome.error){m.className='form-message error';m.textContent=outcome.error.message;}
  });
}

function paintGrid(){
  const s=D.settings,mt=D.maintenance;
  const stage=mt.on?'maintenance':D.stage.status;
  const card=(id,ico,title,sub,tag)=>`<button type="button" class="kr-card" data-ac-open="${id}">
    <span class="kr-card-ico">${ico}</span><span class="kr-card-copy"><b>${title}</b><small>${sub}</small></span><i>${tag}</i></button>`;
  $('acGrid').innerHTML=
    card('acStage','\u{1f6a7}','Stage',`Hub says ${esc(STAGE[D.stage.status]||D.stage.status)}${mt.on?' · flag file is ON':''}`,esc(STAGE[stage]||stage))+
    card('acDemo','\u{1f511}','Admin bypass',`${s.admin_demo_ids?nf(s.admin_demo_ids.split(',').length)+' admin ids':'No ids yet'} · badge ${esc(s.admin_stage_badge_side)}`,s.admin_demo_bypass?'On':'Off')+
    card('acGuard','\u{1f6e1}','Ad-block guard',`${nf(s.adguard_min_failures)} failed probes · ${esc(s.adguard_dns_label||'no DNS named')}`,s.adguard_enabled?(s.adguard_block_mode==='warn'?'Warn':'Block'):'Off');
  document.querySelectorAll('[data-ac-open]').forEach(b=>b.onclick=()=>{open(b.dataset.acOpen);if(b.dataset.acOpen==='acGuard')loadVerdicts();});
  $('acBadge').textContent=(STAGE[stage]||stage).toUpperCase();
  $('acBadge').className='badge '+(stage==='active'?'safe':'watch');
}

function dtLocal(ts){if(!ts)return '';const d=new Date(ts*1000);
  const p=n=>String(n).padStart(2,'0');
  return `${d.getFullYear()}-${p(d.getMonth()+1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`;}

function paintStage(){
  const mt=D.maintenance;
  $('acStageBody').innerHTML=`
  <div class="panel"><div class="section-title"><div><h3>Stage</h3>
      <p>Live, maintenance or coming soon is one field, owned by Mini App Hub — it greys the card on the public site and closes the app in the same move.</p></div>
      <a class="button ghost" href="?page=waizhub">Open Mini App Hub</a></div>
    <p class="ac-tiny">Hub currently says <b>${esc(STAGE[D.stage.status]||D.stage.status)}</b>${D.stage.until?` until ${esc(new Date(D.stage.until*1000).toLocaleString())}`:''}.</p></div>
  <form class="panel hf-admin-form" id="acMaintForm">
    <div class="section-title"><div><h3>Maintenance window</h3>
      <p>File-backed, so it still answers when the Hearnify database is the thing being worked on. An expired reopen time lets the app back in by itself.</p></div>
      <button class="button primary">Save</button></div>
    <input type="hidden" name="app" value="hearnify">
    <div class="hf-field-grid">
      <label>Closed<select name="on"><option value="1"${mt.on?' selected':''}>Yes — show the maintenance screen</option><option value="0"${!mt.on?' selected':''}>No — open</option></select></label>
      <label>Starts<input name="starts_at" type="datetime-local" value="${dtLocal(mt.starts_at)}"></label>
      <label>Reopens<input name="until" type="datetime-local" value="${dtLocal(mt.until)}"></label>
      <label>Message<input name="message" maxlength="200" value="${esc(mt.message||'')}" placeholder="Back at 6pm"></label>
    </div>
    <div class="form-message"></div>
  </form>`;
  wire($('acMaintForm'),'','api/maintenance.php',()=>load());
}

function paintDemo(){
  const s=D.settings;
  $('acDemoBody').innerHTML=`
  <form class="panel hf-admin-form" id="acDemoForm">
    <div class="section-title"><div><h3>Who walks past a closed door</h3>
      <p>Whoever is fixing the app has to be able to open it. These Telegram ids get the full working app while everyone else gets the maintenance screen — and they see, pinned to the edge of the screen, that the app is closed.</p></div>
      <button class="button primary">Save</button></div>
    <div class="hf-field-grid">
      <label>Admin bypass<select name="admin_demo_bypass"><option value="1"${s.admin_demo_bypass?' selected':''}>On</option><option value="0"${!s.admin_demo_bypass?' selected':''}>Off — nobody bypasses</option></select></label>
      <label>Pinned indicator<select name="admin_stage_badge"><option value="1"${s.admin_stage_badge?' selected':''}>Show it</option><option value="0"${!s.admin_stage_badge?' selected':''}>Hide it</option></select></label>
      <label>Which edge<select name="admin_stage_badge_side"><option value="right"${s.admin_stage_badge_side==='right'?' selected':''}>Right</option><option value="left"${s.admin_stage_badge_side==='left'?' selected':''}>Left</option></select></label>
      <label class="wide">Telegram ids<input name="admin_demo_ids" value="${esc(s.admin_demo_ids)}" placeholder="123456789, 987654321"></label>
    </div>
    <div class="ac-phone" id="acPhone"></div>
    <p class="ac-tiny">On this computer the app also opens as a demo with <code>?demo=1</code>, and as a real account with <code>?demo=1&amp;demo_as=&lt;telegram id&gt;</code> — the same mechanism Learnify uses, localhost only.
      <a href="../hearnify/index.php?demo=1" target="_blank" rel="noopener">Open Hearnify as demo</a></p>
    <div class="form-message"></div>
  </form>`;
  wire($('acDemoForm'),'save_demo',undefined,()=>load());
  const f=$('acDemoForm');
  const drawPhone=()=>{
    const on=f.elements.admin_stage_badge.value==='1',side=f.elements.admin_stage_badge_side.value;
    const label=(D.maintenance.on||D.stage.status==='maintenance')?'Maintenance':(D.stage.status==='coming_soon'?'Coming soon':'Live');
    $('acPhone').innerHTML=`<div class="app">Hearnify runs normally</div>${on?`<span class="ac-pin ${esc(side)}">${esc(label)} · admin</span>`:''}`;
  };
  ['admin_stage_badge','admin_stage_badge_side'].forEach(n=>f.elements[n].onchange=drawPhone);
  drawPhone();
}

function paintGuard(){
  const s=D.settings;
  $('acGuardBody').innerHTML=`
  <form class="panel hf-admin-form" id="acGuardForm">
    <div class="section-title"><div><h3>Blocked ads, blocked app</h3>
      <p>A device on an ad-filtering DNS or VPN earns from us without ever loading an ad. The guard probes the ad hosts the app really uses and <b>one control host on our own origin</b> — a verdict is only reached when the control succeeds and the ad probes fail, so an offline phone is never mistaken for a filtered one.</p></div>
      <button class="button primary">Save</button></div>
    <div class="hf-field-grid">
      <label>Guard<select name="adguard_enabled"><option value="1"${s.adguard_enabled?' selected':''}>On</option><option value="0"${!s.adguard_enabled?' selected':''}>Off</option></select></label>
      <label>When blocked<select name="adguard_block_mode">
        <option value="block"${s.adguard_block_mode==='block'?' selected':''}>Block the app</option>
        <option value="warn"${s.adguard_block_mode==='warn'?' selected':''}>Warn only — keep earning off</option></select></label>
      <label>Failed probes before a verdict<input name="adguard_min_failures" type="number" min="2" max="8" value="${esc(s.adguard_min_failures)}"></label>
      <label>Re-probe after (min)<input name="adguard_grace_minutes" type="number" min="1" max="1440" value="${esc(s.adguard_grace_minutes)}"></label>
      <label class="wide">Ad hosts to probe<input name="adguard_probe_hosts" value="${esc(s.adguard_probe_hosts)}" placeholder="libtl.com, richinfo.co"></label>
      <label class="wide">Control URL <span>(our own origin — blank uses the app's default)</span><input name="adguard_control_url" value="${esc(s.adguard_control_url)}" placeholder="/hearnify/images/icons/check.ico"></label>
      <label>Recommended DNS<input name="adguard_dns_label" maxlength="60" value="${esc(s.adguard_dns_label)}"></label>
      <label>Primary<input name="adguard_dns_primary" maxlength="60" value="${esc(s.adguard_dns_primary)}"></label>
      <label>Secondary<input name="adguard_dns_secondary" maxlength="60" value="${esc(s.adguard_dns_secondary)}"></label>
    </div>
    <div class="ac-dns"><b>What the blocked player is told</b>
      <ol><li>Change your DNS to <b id="acDnsName">${esc(s.adguard_dns_label)}</b> — <b id="acDnsIp">${esc(s.adguard_dns_primary)}</b> and <b id="acDnsIp2">${esc(s.adguard_dns_secondary)}</b>.</li>
        <li>Fully close Telegram, not just this window.</li>
        <li>Open Telegram again and start Hearnify.</li></ol></div>
    <p class="ac-tiny">Admin and demo sessions bypass the guard entirely. The verdict is recorded server-side; the client is never the only judge.</p>
    <div class="form-message"></div>
  </form>
  <div class="panel ac-verdicts"><div class="section-title"><div><h3>Recent verdicts</h3>
      <p>Last 40 recorded decisions, newest first. An empty list means nobody has been judged yet.</p></div></div>
    <div id="acVerdicts"><p class="wz-muted">Loading…</p></div></div>`;
  wire($('acGuardForm'),'save_adguard',undefined,()=>load());
  const f=$('acGuardForm');
  // The instruction block is what a locked-out player actually reads, so it
  // updates as the DNS is typed rather than after a save.
  [['adguard_dns_label','acDnsName'],['adguard_dns_primary','acDnsIp'],['adguard_dns_secondary','acDnsIp2']]
    .forEach(([field,target])=>{f.elements[field].oninput=()=>{$(target).textContent=f.elements[field].value;};});
}

async function loadVerdicts(){
  const box=$('acVerdicts');if(!box)return;
  const j=await post({operation:'verdicts'});
  if(!j.success){box.innerHTML=`<p class="wz-muted">${esc(j.message||'Could not load verdicts.')}</p>`;return;}
  box.innerHTML=j.verdicts.length?`<table><thead><tr><th>Listener</th><th>Verdict</th><th>When</th></tr></thead><tbody>
    ${j.verdicts.map(v=>`<tr><td>${esc(v.who)}</td>
      <td><span class="badge ${v.severity==='high'?'danger':(v.severity==='watch'?'watch':'')}">${esc(v.event_type)}</span></td>
      <td><small>${esc(String(v.created_at||'').slice(0,16))}</small></td></tr>`).join('')}</tbody></table>`
    :'<p class="wz-muted">Nobody has been judged yet.</p>';
}

async function load(){
  const j=await post({operation:'load'});
  if(!j.success){$('acGrid').innerHTML=`<div class="notice danger">${esc(j.message||'Could not load access settings.')}</div>`;
    $('acBadge').textContent='ERROR';$('acBadge').className='badge danger';return;}
  D=j;paintGrid();paintStage();paintDemo();paintGuard();
}
load();
})();
</script>
<?php endif ?>

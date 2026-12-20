<?php
require_once dirname(__DIR__) . '/services/CloudConnectService.php';
$cloudApps = CloudConnectService::APPS;
$cloudState = [];
foreach (array_keys($cloudApps) as $cloudApp)
    foreach (['database', 'storage'] as $cloudKind)
        $cloudState[$cloudApp][$cloudKind] = CloudConnectService::masked(CloudConnectService::get($cloudApp, $cloudKind));
$storages = CloudConnectService::storageList();
$appLogos = ['waizearn' => '../learnify/images/learnify-logo-256.png', 'paldearn' => '../learnify/images/icons/paldearn.png?v=20261021', 'hearnify' => '../hearnify/images/hearnify-logo.ico', 'tracearn' => '../tracearn/assets/logo.webp'];
$statusLabel = ['connected' => 'Connected', 'failed' => 'Failed', 'disconnected' => 'Not verified'];
?>
<div class="module-head"><div><span class="hero-kicker">CLOUD INFRASTRUCTURE</span><h2>Database &amp; Storage</h2><p>Connect each app to its database (Cloudflare D1, a Worker API, or a direct MySQL host like Hostinger) and to file storage. Everything is verified live before it is used.</p></div><span class="badge safe">LIVE VERIFY</span></div>

<section class="panel speed-panel">
  <div class="section-title"><div><h3>Speed check</h3><p>Times every database, folder and service the dashboard uses, on this server. Run it on the live site when it feels slow.</p></div>
    <button class="button primary" type="button" id="speedRun">Run</button></div>
  <div id="speedOut" class="speed-grid" hidden></div>
</section>
<style>
.speed-panel{margin-bottom:14px}
.speed-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px}
.speed-row{display:grid;grid-template-columns:10px 1fr auto;gap:8px;align-items:start;padding:9px 10px;border:1px solid var(--line,#343e47);border-radius:12px}
.speed-row i{width:10px;height:10px;border-radius:50%;margin-top:4px;background:#3fbf7f}
.speed-row.slow i{background:#e0a53a}.speed-row.bad i{background:#e0566b}
.speed-row b{font-size:12px}.speed-row small{display:block;margin-top:2px;font-size:11px;color:var(--muted,#93a0ab);word-break:break-word}
.speed-row em{font-style:normal;font-size:11px;font-weight:800;font-variant-numeric:tabular-nums}
</style>
<script>
(()=>{const btn=document.getElementById('speedRun'),out=document.getElementById('speedOut');if(!btn)return;
const esc=s=>String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
btn.onclick=async()=>{btn.disabled=true;btn.textContent='Checking…';out.hidden=false;out.innerHTML='<p class="wz-muted">Timing each dependency on this server…</p>';
  try{const r=await fetch('api/cloud-connections.php',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({operation:'speed_check',csrf_token:window.DASH_CSRF||''})});
    const j=await r.json();if(!j.success)throw new Error(j.message||'Check failed');
    out.innerHTML=j.rows.map(x=>`<div class="speed-row ${esc(x.state)}"><i></i><div><b>${esc(x.label)}</b><small>${esc(x.note)}</small></div><em>${x.ms?esc(x.ms)+' ms':''}</em></div>`).join('');
    window.WaizUX?.toast?.({type:j.bad?'warn':'success',title:j.bad?`${j.bad} problem${j.bad>1?'s':''} found`:'Everything is fast',message:j.bad?'The red rows are what slows the dashboard.':'No slow dependency on this server.'});
  }catch(e){out.innerHTML=`<p class="wz-muted">${esc(e.message)}</p>`;}
  finally{btn.disabled=false;btn.textContent='Run';}};
})();
</script>

<div class="cloud-app-grid">
<?php foreach ($cloudApps as $appKey => $appName): $db = $cloudState[$appKey]['database']; $st = $cloudState[$appKey]['storage']; ?>
  <article class="panel cloud-app-card" data-cloud-app="<?=$appKey?>">
    <header><img src="<?=dashEscape($appLogos[$appKey])?>" alt=""><div><b><?=dashEscape($appName)?></b><small>Database &amp; storage</small></div></header>
    <div class="cloud-pill-row">
      <span class="cloud-pill <?=dashEscape($db['status'] ?? 'none')?>" data-pill="<?=$appKey?>-database">Database · <?=$statusLabel[$db['status'] ?? ''] ?? 'Not set'?></span>
      <span class="cloud-pill <?=dashEscape($st['status'] ?? 'none')?>" data-pill="<?=$appKey?>-storage">Storage · <?=$statusLabel[$st['status'] ?? ''] ?? 'Not set'?></span>
    </div>
    <button class="button secondary" data-cloud-configure="<?=$appKey?>">Configure</button>
  </article>
<?php endforeach ?>
</div>

<section class="panel">
  <div class="section-title"><div><h3>Connected storages</h3><p>Every storage target across your apps. Local uses this server's disk; cloud uses an S3-compatible bucket.</p></div></div>
  <div class="table-wrap"><table><thead><tr><th>App</th><th>Name</th><th>Type</th><th>Target</th><th>Status</th><th>Last check</th><th></th></tr></thead><tbody>
  <?php if ($storages): foreach ($storages as $row): ?>
    <tr>
      <td><b><?=dashEscape($row['app_name'])?></b></td>
      <td><?=dashEscape($row['label'])?></td>
      <td><span class="cloud-chip"><?=$row['provider'] === 'local' ? 'Local disk' : 'Cloud (S3/R2)'?></span></td>
      <td><code><?=dashEscape($row['target'])?></code></td>
      <td><span class="cloud-pill <?=dashEscape($row['status'])?>"><?=$statusLabel[$row['status']] ?? 'Not set'?></span><?php if ($row['error']): ?><small class="cloud-err"><?=dashEscape($row['error'])?></small><?php endif ?></td>
      <td><?=dashEscape((string)($row['checked'] ?: '—'))?></td>
      <td><button class="button ghost" data-cloud-configure="<?=dashEscape($row['app'])?>" data-cloud-kind="storage">Edit</button></td>
    </tr>
  <?php endforeach; else: ?><tr><td colspan="7" class="empty-cell">No storage connected yet — open an app above and choose Storage.</td></tr><?php endif ?>
  </tbody></table></div>
</section>

<section class="panel">
  <div class="section-title"><div><h3>How each provider connects</h3></div></div>
  <ul class="cloud-help">
    <li><b>MySQL host (Hostinger / cPanel)</b> — host, port, database name, username, password. The app's tables are created automatically the first time a user opens it. Remote MySQL must be enabled and this server's IP allowlisted in your hosting panel.</li>
    <li><b>Cloudflare D1</b> — Account ID, Database ID, and an API token with <i>D1 Read/Edit</i>. Verified with <code>SELECT 1</code>.</li>
    <li><b>Worker API</b> — your Worker URL plus its secret key. Verified with <code>GET {url}/health</code>, queried with <code>POST {url}/query</code>.</li>
    <li><b>Cloudflare R2</b> — Account ID, bucket, Access Key ID and Secret. <b>Local disk</b> stores uploads on this server instead.</li>
  </ul>
</section>

<!-- Configure modal -->
<div class="dash-modal cloud-modal" id="cloudModal" aria-hidden="true">
  <div class="modal-backdrop" data-cloud-close></div>
  <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="cloudModalTitle">
    <header><div><span>CONNECTION</span><h3 id="cloudModalTitle">Configure</h3></div>
      <button type="button" class="icon-button" data-cloud-close aria-label="Close">×</button></header>
    <div class="cloud-modal-body">
      <div class="cloud-tabs" role="tablist"><button class="active" data-cloud-tab="database">Database</button><button data-cloud-tab="storage">Storage</button></div>
      <p class="cloud-note">Credentials are encrypted before they are stored. Secrets are never shown again — leave a secret field blank to keep the saved one.</p>
      <form id="cloudForm" autocomplete="off">
        <div id="cloudFields" class="cloud-field-grid"></div>
        <div class="cloud-steps" id="cloudSteps" hidden>
          <div class="cloud-step" data-step="save"><i></i><span>Saving credentials</span></div>
          <div class="cloud-step" data-step="reach"><i></i><span>Reaching the host</span></div>
          <div class="cloud-step" data-step="verify"><i></i><span>Verifying access</span></div>
          <div class="cloud-bar"><b id="cloudBar"></b></div>
        </div>
        <div class="cloud-result" id="cloudResult" hidden></div>
      </form>
    </div>
    <footer class="cloud-modal-foot">
      <button class="button ghost" data-cloud-close type="button">Cancel</button>
      <button class="button primary" id="cloudSaveVerify" type="submit" form="cloudForm">Save &amp; Verify</button>
    </footer>
  </section>
</div>

<script>
window.DASH_CLOUD={csrf:<?=json_encode(dashCsrfToken())?>,state:<?=json_encode($cloudState,JSON_UNESCAPED_SLASHES|JSON_HEX_TAG)?>,apps:<?=json_encode($cloudApps)?>};
(()=>{const C=window.DASH_CLOUD;let app=null,kind='database';
const $=id=>document.getElementById(id);
const FIELDS={
  mysql:[['db_host','Host','e.g. srv1234.hstgr.io or localhost'],['db_port','Port','3306'],['db_name','Database name','u450699559_hearnify'],['db_user','Username','u450699559_user'],['db_pass','Password','__secret__']],
  cloudflare_d1:[['account_id','Cloudflare Account ID','023e105f4ecef8ad9ca31a8372d0c353'],['database_id','D1 Database ID','UUID from D1 → Settings'],['api_token','API token (D1 read/edit)','__secret__']],
  worker:[['worker_url','Worker API URL','https://your-worker.workers.dev'],['api_key','Worker secret key','__secret__']],
  cloudflare_r2:[['storage_name','Storage name','e.g. Hearnify audio'],['account_id','Cloudflare Account ID','023e105f…'],['bucket_name','Bucket name','hearnify-audio'],['access_key_id','Access Key ID','from the R2 API token'],['secret_access_key','Secret Access Key','__secret__'],['endpoint_url','Endpoint URL (optional)','https://<account>.r2.cloudflarestorage.com'],['public_base_url','Public base URL (optional)','https://cdn.example.com']],
  local:[['storage_name','Storage name','e.g. Server uploads'],['local_path','Folder path (blank = uploads/)','/home/user/public_html/uploads']]
};
const PROVIDERS={database:[['mysql','MySQL host (Hostinger / cPanel)'],['cloudflare_d1','Cloudflare D1'],['worker','Worker API']],
                 storage:[['local','Local disk (this server)'],['cloudflare_r2','Cloudflare R2 / S3']]};
const currentRow=()=>(C.state[app]||{})[kind]||null;
function renderFields(){
  const row=currentRow(),provider=row?.provider||PROVIDERS[kind][0][0],config=row?.config||{};
  let html=`<label class="cloud-provider">Provider<select id="cloudProvider">${PROVIDERS[kind].map(([v,l])=>`<option value="${v}" ${provider===v?'selected':''}>${l}</option>`).join('')}</select></label>`;
  for(const [name,label,hint] of (FIELDS[provider]||[])){
    const secret=hint==='__secret__',value=secret?'':(config[name]||'');
    html+=`<label>${label}<input name="${name}" ${secret?'type="password"':''} value="${String(value).replace(/"/g,'&quot;')}" placeholder="${secret?(config[name]==='__SET__'?'Saved — blank keeps current':'Enter the secret'):hint}"></label>`;
  }
  $('cloudFields').innerHTML=html;
  $('cloudProvider').onchange=()=>{const r=currentRow();
    C.state[app]=C.state[app]||{};C.state[app][kind]={provider:$('cloudProvider').value,status:r?.status||null,config:r?.config||{}};renderFields();};
  $('cloudResult').hidden=true;$('cloudSteps').hidden=true;
}
function openModal(a,k){app=a;kind=k||'database';
  $('cloudModalTitle').textContent=`Configure ${C.apps[a]}`;
  document.querySelectorAll('[data-cloud-tab]').forEach(t=>t.classList.toggle('active',t.dataset.cloudTab===kind));
  renderFields();
  const m=$('cloudModal');m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');}
function closeModal(){const m=$('cloudModal');m.classList.remove('open');m.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');}
document.querySelectorAll('[data-cloud-configure]').forEach(b=>b.onclick=()=>openModal(b.dataset.cloudConfigure,b.dataset.cloudKind));
document.querySelectorAll('[data-cloud-close]').forEach(b=>b.onclick=closeModal);
document.querySelectorAll('[data-cloud-tab]').forEach(t=>t.onclick=()=>{kind=t.dataset.cloudTab;
  document.querySelectorAll('[data-cloud-tab]').forEach(x=>x.classList.toggle('active',x===t));renderFields();});
async function api(payload){const r=await fetch('api/cloud-connections.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...payload,csrf_token:C.csrf})});return r.json();}
function setPill(a,k,status,label){const pill=document.querySelector(`[data-pill="${a}-${k}"]`);if(!pill)return;
  pill.className=`cloud-pill ${status}`;pill.textContent=`${k==='database'?'Database':'Storage'} · ${label}`;}
function step(name,state){const el=document.querySelector(`.cloud-step[data-step="${name}"]`);if(el)el.className=`cloud-step ${state}`;}
$('cloudForm').onsubmit=async e=>{
  e.preventDefault();if(!app)return;
  const button=$('cloudSaveVerify'),result=$('cloudResult'),steps=$('cloudSteps'),bar=$('cloudBar');
  const config=Object.fromEntries(new FormData(e.currentTarget));
  const provider=$('cloudProvider').value;
  button.disabled=true;result.hidden=true;steps.hidden=false;
  ['save','reach','verify'].forEach(n=>step(n,''));
  step('save','doing');bar.style.width='18%';
  try{
    const saved=await api({operation:'save',app,kind,provider,config});
    if(!saved.success)throw Error(saved.message||'Save failed');
    step('save','done');step('reach','doing');bar.style.width='52%';
    setPill(app,kind,'disconnected','Verifying…');
    const test=await api({operation:'test',app,kind});
    step('reach','done');step('verify',test.connected?'done':'fail');bar.style.width='100%';
    result.hidden=false;
    if(test.connected){result.className='cloud-result ok';result.innerHTML=`<b>✓ Connected</b><span>${test.message}${test.latency_ms?` (${test.latency_ms} ms)`:''}</span>`;setPill(app,kind,'connected','Connected');C.state[app]=C.state[app]||{};C.state[app][kind]={provider,status:'connected',config};WaizUX.notify('Connection verified','success',`${app} ${kind}${test.latency_ms?` · ${test.latency_ms} ms`:''}`);}
    else{result.className='cloud-result bad';result.innerHTML=`<b>✕ Not connected</b><span>${test.message||'The service did not respond.'}</span>`;setPill(app,kind,'failed','Failed');WaizUX.notify('Not connected','error',test.message||'The service did not respond.');}
  }catch(err){steps.hidden=true;result.hidden=false;result.className='cloud-result bad';result.innerHTML=`<b>✕ Failed</b><span>${err.message}</span>`;WaizUX.fail(err,'Connection failed');}
  finally{button.disabled=false;}
};
})();
</script>

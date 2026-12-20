<?php
/**
 * Hearnify → Music Provider (Audius).
 *
 * Every song in Hearnify streams from Audius. This is where the operator
 * connects their own Audius account ("Log in with Audius" — its songs lead
 * every listener's queue), lists featured artists, playlists and songs,
 * switches the catalogue on or off, and tests the connection. The two callback
 * links the Audius developer app needs are printed with copy buttons.
 *
 * Secrets never render: the API key shows only its last four characters, the
 * bearer token only whether it is set. Both live in protected/audius.local.php.
 */
$hfmS        = hfSettings();
$hfmCb       = hfAudiusCallbackUrls();
$hfmKey      = (string) hfConfig('audius_api_key', '');
$hfmBearer   = (string) hfConfig('audius_bearer_token', '') !== '';
$hfmSwitch   = (int) ($hfmS['audius_enabled'] ?? 1) === 1;
$hfmConfigOn = (bool) hfConfig('music_provider_enabled', true);
$hfmLive     = hfAudiusEnabled() && $hfmKey !== '';
$hfmAcct     = [
    'id'     => trim((string) ($hfmS['audius_account_id'] ?? '')),
    'handle' => trim((string) ($hfmS['audius_account_handle'] ?? '')),
    'name'   => trim((string) ($hfmS['audius_account_name'] ?? '')),
];
$hfmFeatured = array_values(array_filter(array_map('trim', preg_split('/\s+/', (string) ($hfmS['audius_featured'] ?? '')) ?: [])));
$hfmExtraCb  = !in_array($hfmCb['current'], [$hfmCb['public'], $hfmCb['local']], true);
$hfmReady    = hfHasDatabase();
?>
<style>
.hfm-status{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin:0 0 16px}
.hfm-tile{padding:13px 15px;border:1px solid rgba(127,127,160,.28);border-radius:14px;background:rgba(127,127,160,.07)}
.hfm-tile small{display:block;font-size:10.5px;font-weight:800;letter-spacing:.09em;text-transform:uppercase;opacity:.7}
.hfm-tile b{display:flex;align-items:center;gap:7px;margin-top:5px;font-size:16px;overflow-wrap:anywhere}
.hfm-tile em{display:block;margin-top:3px;font-size:12px;font-style:normal;opacity:.78}
.hfm-dot{flex:none;width:9px;height:9px;border-radius:50%;background:#9ba7b1}
.hfm-dot.on{background:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.2)}
.hfm-dot.off{background:#ef4444;box-shadow:0 0 0 3px rgba(239,68,68,.18)}
.hfm-copy{display:flex;gap:8px;align-items:stretch;margin:6px 0 14px}
.hfm-copy input{flex:1;min-width:0;font:12.5px/1.4 ui-monospace,Consolas,monospace}
.hfm-label{display:block;margin-top:4px;font-size:11px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;opacity:.75}
.hfm-list{margin:10px 0 0;padding:0;list-style:none;display:grid;gap:6px}
.hfm-list li{display:flex;justify-content:space-between;gap:10px;padding:9px 11px;border:1px solid rgba(127,127,160,.28);border-radius:10px;font-size:13px}
.hfm-list li b{overflow-wrap:anywhere}
.hfm-steps{margin:10px 0 0 18px;padding:0;font-size:13px;line-height:1.65}
.hfm-acct{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:14px;background:rgba(124,58,237,.1);border:1px solid rgba(124,58,237,.3);margin:0 0 12px}
.hfm-acct i{flex:none;display:grid;place-items:center;width:42px;height:42px;border-radius:50%;background:linear-gradient(135deg,#7c3aed,#db2777);color:#fff;font-style:normal;font-weight:900}
.hfm-acct span{min-width:0}.hfm-acct b{display:block}.hfm-acct small{opacity:.75}
.hfm-out{margin-top:12px}
</style>

<div class="module-head"><div><span class="hero-kicker">HEARNIFY CATALOGUE</span><h2>Music provider</h2>
  <p>Every song in Hearnify streams from <b>Audius</b>. Connect your Audius account so your own music leads every listener’s queue, add featured artists, playlists or songs, and test the connection.</p></div>
  <span class="badge <?=$hfmLive?'safe':'watch'?>"><?=$hfmLive?'LIVE':($hfmKey===''?'NO API KEY':'PAUSED')?></span></div>

<section class="hfm-status" aria-label="Music provider status">
  <div class="hfm-tile"><small>Catalogue</small>
    <b><i class="hfm-dot <?=$hfmLive?'on':'off'?>"></i><?=$hfmLive?'Streaming':'Not streaming'?></b>
    <em><?=!$hfmConfigOn?'Disabled by HEARNIFY_MUSIC_PROVIDER_ENABLED':($hfmSwitch?'Switched on':'Switched off here')?></em></div>
  <div class="hfm-tile"><small>Developer app</small>
    <b><i class="hfm-dot <?=$hfmKey!==''?'on':'off'?>"></i><?=$hfmKey!==''?'Key ••••'.dashEscape(substr($hfmKey,-4)):'No API key'?></b>
    <em><?=$hfmBearer?'Bearer token set (server-only)':'No bearer token'?></em></div>
  <div class="hfm-tile"><small>Your Audius account</small>
    <b><i class="hfm-dot <?=$hfmAcct['id']!==''?'on':''?>"></i><?=$hfmAcct['id']!==''?dashEscape($hfmAcct['handle']!==''?'@'.$hfmAcct['handle']:$hfmAcct['name']):'Not connected'?></b>
    <em><?=$hfmAcct['id']!==''?'Its songs lead every queue':'Log in with Audius to connect'?></em></div>
  <div class="hfm-tile"><small>Featured sources</small>
    <b><?=number_format(count($hfmFeatured))?></b>
    <em>Artists, playlists and songs played first</em></div>
</section>

<?php if (!$hfmReady): ?>
<div class="notice danger">Connect the Hearnify database first — settings are stored there.</div>
<?php else: ?>
<div class="kr-grid">
  <button type="button" class="kr-card" data-hfm-open="hfmConnect"><span class="kr-card-ico">🔗</span><span class="kr-card-copy"><b>Your Audius account</b><small>Log in with Audius so your own songs play first.</small></span><i><?=$hfmAcct['id']!==''?'Connected':'Connect'?></i></button>
  <button type="button" class="kr-card" data-hfm-open="hfmFeatured"><span class="kr-card-ico">⭐</span><span class="kr-card-copy"><b>Featured music</b><small>Artists, playlists and songs at the top of every queue.</small></span><i><?=number_format(count($hfmFeatured))?></i></button>
  <button type="button" class="kr-card" data-hfm-open="hfmSwitch"><span class="kr-card-ico">🎚</span><span class="kr-card-copy"><b>Catalogue switch &amp; test</b><small>Pause streaming, or check Audius end to end.</small></span><i><?=$hfmSwitch?'On':'Off'?></i></button>
  <button type="button" class="kr-card" data-hfm-open="hfmCallbacks"><span class="kr-card-ico">↩</span><span class="kr-card-copy"><b>Callback links</b><small>The Redirect URIs to paste into the Audius developer app.</small></span><i>Copy</i></button>
</div>

<div class="dash-modal kr-modal" id="hfmConnect" aria-hidden="true"><div class="modal-backdrop" data-hfm-close></div>
<section class="modal-dialog wide"><header><div><span>AUDIUS ACCOUNT</span><h3>Your Audius account</h3></div><button type="button" class="icon-button" data-hfm-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <?php if ($hfmAcct['id'] !== ''): ?>
  <div class="hfm-acct"><i><?=dashEscape(mb_strtoupper(mb_substr($hfmAcct['name'] !== '' ? $hfmAcct['name'] : $hfmAcct['handle'], 0, 1)))?></i>
    <span><b><?=dashEscape($hfmAcct['name'] !== '' ? $hfmAcct['name'] : '@' . $hfmAcct['handle'])?></b><small><?=$hfmAcct['handle'] !== '' ? '@' . dashEscape($hfmAcct['handle']) . ' · ' : ''?>id <?=dashEscape($hfmAcct['id'])?></small></span></div>
  <p class="wz-muted">This account’s newest songs play first in Hearnify, ahead of featured music and this week’s trending. Upload new songs on Audius and they appear here within 15 minutes.</p>
  <div class="panel-actions" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">
    <button type="button" class="button secondary" id="hfmLogin">Switch account</button>
    <button type="button" class="button ghost danger-text" id="hfmDisconnect">Disconnect</button>
  </div>
  <?php else: ?>
  <p>Sign in with the Audius account that holds <b>your</b> music. Hearnify keeps only its public id, handle and name — never a password or token — and puts its songs first in every listener’s queue.</p>
  <ol class="hfm-steps">
    <li>Make sure both callback links are added under <b>Redirect URIs</b> in the Audius developer app (see <em>Callback links</em>).</li>
    <li>Press <b>Log in with Audius</b>, approve, and you come straight back here.</li>
  </ol>
  <div style="margin-top:14px"><button type="button" class="button primary" id="hfmLogin"<?=$hfmKey===''?' disabled':''?>>Log in with Audius</button>
  <?php if ($hfmKey === ''): ?><p class="wz-muted" style="margin-top:8px">Add the API key to <code>protected/audius.local.php</code> first.</p><?php endif ?></div>
  <?php endif ?>
</div></section></div>

<div class="dash-modal kr-modal" id="hfmFeatured" aria-hidden="true"><div class="modal-backdrop" data-hfm-close></div>
<section class="modal-dialog wide"><header><div><span>CATALOGUE</span><h3>Featured music</h3></div><button type="button" class="icon-button" data-hfm-close aria-label="Close">×</button></header><div class="kr-modal-body">
<form class="panel" id="hfmFeaturedForm">
  <div class="section-title"><div><h3>Played first, for everyone</h3>
    <p>One per line: an artist (<code>@handle</code> or <code>https://audius.co/handle</code>), or paste any Audius <b>playlist, album or song link</b> — it is resolved when you save. Up to 20.</p></div>
    <button class="button primary" type="submit">Save</button></div>
  <textarea name="audius_featured" rows="7" style="width:100%;font:13px/1.5 ui-monospace,Consolas,monospace" placeholder="@yourartist&#10;https://audius.co/yourartist/playlist/best-of-2026&#10;https://audius.co/yourartist/your-new-song"><?=dashEscape(implode("\n", $hfmFeatured))?></textarea>
  <div class="form-message"></div>
</form>
<?php if ($hfmFeatured): ?>
<ul class="hfm-list"><?php foreach ($hfmFeatured as $src): ?><li><b><?=dashEscape($src)?></b><small><?=str_starts_with($src,'playlist:')?'Playlist / album':(str_starts_with($src,'track:')?'Song':'Artist')?></small></li><?php endforeach ?></ul>
<?php endif ?>
</div></section></div>

<div class="dash-modal kr-modal" id="hfmSwitch" aria-hidden="true"><div class="modal-backdrop" data-hfm-close></div>
<section class="modal-dialog wide"><header><div><span>CATALOGUE</span><h3>Catalogue switch &amp; test</h3></div><button type="button" class="icon-button" data-hfm-close aria-label="Close">×</button></header><div class="kr-modal-body">
<form class="panel" id="hfmSwitchForm">
  <div class="section-title"><div><h3>Streaming</h3><p>Pausing stops every song in the app — the player opens empty. Use it only for an Audius outage or a rights issue.</p></div><button class="button primary" type="submit">Save</button></div>
  <label>Audius catalogue<select name="audius_enabled">
    <option value="1"<?=$hfmSwitch?' selected':''?>>On — listeners hear Audius music</option>
    <option value="0"<?=!$hfmSwitch?' selected':''?>>Off — pause streaming</option></select></label>
  <div class="form-message"></div>
</form>
<div class="panel" style="margin-top:12px"><div class="section-title"><div><h3>Live test</h3><p>Fetches trending, every featured source and your account, and signs one stream URL.</p></div><button type="button" class="button secondary" id="hfmTest">Run test</button></div>
  <div class="hfm-out" id="hfmTestOut"></div></div>
</div></section></div>

<div class="dash-modal kr-modal" id="hfmCallbacks" aria-hidden="true"><div class="modal-backdrop" data-hfm-close></div>
<section class="modal-dialog wide"><header><div><span>AUDIUS DEVELOPER APP</span><h3>Callback links</h3></div><button type="button" class="icon-button" data-hfm-close aria-label="Close">×</button></header><div class="kr-modal-body">
  <p>In the Audius developer dashboard open the <b>Hearnify</b> app → <b>Redirect URIs</b>, and add <b>both</b> links below (replace <code>https://example.com/callback</code>).</p>
  <span class="hfm-label">Public domain (live)</span>
  <div class="hfm-copy"><input id="hfmCbPublic" readonly value="<?=dashEscape($hfmCb['public'])?>"><button type="button" class="button secondary" data-hfm-copy="hfmCbPublic">Copy</button></div>
  <span class="hfm-label">Local (XAMPP)</span>
  <div class="hfm-copy"><input id="hfmCbLocal" readonly value="<?=dashEscape($hfmCb['local'])?>"><button type="button" class="button secondary" data-hfm-copy="hfmCbLocal">Copy</button></div>
  <?php if ($hfmExtraCb): ?>
  <span class="hfm-label">This dashboard’s address (add it too)</span>
  <div class="hfm-copy"><input id="hfmCbCurrent" readonly value="<?=dashEscape($hfmCb['current'])?>"><button type="button" class="button secondary" data-hfm-copy="hfmCbCurrent">Copy</button></div>
  <?php endif ?>
  <p class="wz-muted">Sign-in uses OAuth 2.0 with PKCE. The code Audius returns is exchanged once, server-side; no Audius token is ever stored.</p>
</div></section></div>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>,$=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const post=async p=>{const r=await fetch('api/hearnify/audius.php',{method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});
  const j=await r.json().catch(()=>({success:false,message:'The server did not answer.'}));
  if(!j.success)throw new Error(j.message||'That could not be completed.');return j;};
const open=id=>{const m=$(id);if(!m)return;m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{m.classList.remove('open');m.setAttribute('aria-hidden','true');});document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-hfm-open]').forEach(b=>b.onclick=()=>open(b.dataset.hfmOpen));
document.querySelectorAll('[data-hfm-close]').forEach(b=>b.onclick=closeAll);
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeAll();});

document.querySelectorAll('[data-hfm-copy]').forEach(b=>b.onclick=async()=>{const input=$(b.dataset.hfmCopy);
  try{await navigator.clipboard.writeText(input.value);}catch(_){input.select();document.execCommand('copy');}
  b.textContent='Copied ✓';setTimeout(()=>{b.textContent='Copy';},1600);});

const login=$('hfmLogin');
if(login)login.onclick=async()=>{const out=await WaizUX.run({trigger:login,label:'Opening Audius',done:'Redirecting to Audius',
  fail:'Could not start the sign-in',task:()=>post({operation:'oauth_start'})});
  if(out.ok&&out.result.url)location.href=out.result.url;};
const disc=$('hfmDisconnect');
if(disc)disc.onclick=()=>WaizUX.run({trigger:disc,label:'Disconnecting',done:'Disconnected',fail:'Could not disconnect',
  confirm:{tone:'danger',icon:'trash',kicker:'AUDIUS ACCOUNT',title:'Disconnect this Audius account?',
    message:'Its songs stop leading the queue. Featured sources you listed keep playing.',confirmText:'Disconnect'},
  task:()=>post({operation:'disconnect'}),after:'refresh'});

const form=(id,op)=>{const f=$(id);if(!f)return;f.addEventListener('submit',async e=>{e.preventDefault();
  const m=f.querySelector('.form-message'),p=Object.fromEntries(new FormData(f));m.textContent='';m.className='form-message';
  const o=await WaizUX.run({trigger:e.submitter,label:'Saving',done:'Saved',fail:'Could not save',task:()=>post({...p,operation:op})});
  if(o.ok){m.className='form-message success';m.textContent=o.result.message||'Saved.';}
  else if(o.error){m.className='form-message error';m.textContent=o.error.message;}});};
form('hfmFeaturedForm','save_featured');
form('hfmSwitchForm','save_switch');

const test=$('hfmTest');
if(test)test.onclick=async()=>{const box=$('hfmTestOut');box.innerHTML='';
  const o=await WaizUX.run({trigger:test,label:'Testing Audius',done:'Test finished',fail:'Test failed',task:()=>post({operation:'test'})});
  if(!o.ok){box.innerHTML=`<p class="notice danger">${esc(o.error?.message||'Failed.')}</p>`;return;}
  const r=o.result,ok=v=>v?'<span class="badge safe">OK</span>':'<span class="badge watch">CHECK</span>';
  box.innerHTML=`<ul class="hfm-list">
    <li><b>Trending this week</b><span>${r.trending.length} songs ${ok(r.trending.length>0)}</span></li>
    <li><b>Signed stream URL</b><span>${ok(r.stream)}</span></li>
    ${r.account_tracks===null?'':`<li><b>Your account</b><span>${r.account_tracks} songs ${ok(r.account_tracks>0)}</span></li>`}
    ${r.sources.map(s=>`<li><b>${esc(s.source)}</b><span>${s.tracks<0?'not found':s.tracks+' songs'} ${ok(s.tracks>0)}</span></li>`).join('')}
    <li><b>Time</b><span>${Number(r.ms).toLocaleString()} ms${r.ms<400?' (cached)':''}</span></li></ul>
    ${r.trending.length?`<p class="wz-muted" style="margin-top:8px">Now trending: ${r.trending.map(t=>esc(t.title)+' — '+esc(t.artist)).join(' · ')}</p>`:''}`;};
})();
</script>
<?php endif ?>

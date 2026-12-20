<?php
/**
 * Browser Play (2026-12-17): learnify / hearnify / paldearn.waizearn.com/play (shared/web-play).
 *
 * One tab per site: who can sign in (off / preview with testers / on), Google sign-in, the optional Telegram link,
 * Monetag (the site's MultiTag and its Direct Links: Open → wait → Claim reward), the Brave and ad-blocker guard,
 * then what is still missing before "on" and what the browser ledger shows (claims, value, the 1,000-ad funding
 * cycle, guard results). Admins only (api/browser-play.php). The Telegram Mini Apps never read these settings.
 */
$bpApi = dashApiUrl('browser-play.php');
$bpAdmin = getDashboardAuthRole() === 'admin';
?>
<div class="module-head"><div><span class="hero-kicker">WEB APPS</span><h2>Browser Play</h2><p>Learnify, Hearnify and Pald Earn in any browser at <b>&lt;app&gt;.waizearn.com/play</b>: Google sign-in, the site's own Monetag MultiTag, and rewards that pay after a Direct Link: open, wait, then Claim reward. The Telegram Mini Apps do not change.</p></div>
  <a class="button secondary" id="bpOpen" href="https://learnify.waizearn.com/play" target="_blank" rel="noopener">Open site ↗</a></div>
<?php if (!$bpAdmin): ?>
<p class="rw-note">Only admins can open Browser Play.</p>
<?php return; endif; ?>

<div class="bp-tabs" role="tablist" id="bpTabs" aria-label="Site">
  <button type="button" role="tab" data-app="learnify" aria-selected="true" aria-controls="bpPanel">Learnify <span class="bp-mode">·</span></button>
  <button type="button" role="tab" data-app="hearnify" aria-selected="false" aria-controls="bpPanel" tabindex="-1">Hearnify <span class="bp-mode">·</span></button>
  <button type="button" role="tab" data-app="paldearn" aria-selected="false" aria-controls="bpPanel" tabindex="-1">Pald Earn <span class="bp-mode">·</span></button>
</div>

<div id="bpPanel" role="tabpanel" aria-label="Site settings and activity">
<section class="panel bp-status" id="bpStatus" aria-live="polite"><div class="directory-loading"><span></span>Loading…</div></section>

<div class="bp-grid">
  <form class="bp-form" id="bpForm" novalidate>
    <section class="panel bp-card">
      <h3>Who can sign in</h3>
      <div class="bp-seg" role="radiogroup" aria-label="Mode">
        <label><input type="radio" name="mode" value="off"><span>Off</span></label>
        <label><input type="radio" name="mode" value="preview"><span>Preview</span></label>
        <label><input type="radio" name="mode" value="on"><span>On</span></label>
      </div>
      <p class="bp-hint" id="bpModeHint"></p>
      <label>Testers for preview <textarea name="testers" rows="3" spellcheck="false" autocomplete="off" placeholder="One Google email per line"></textarea></label>
    </section>

    <section class="panel bp-card">
      <h3>Sign-in</h3>
      <label>Google client ID <input name="google_client_id" spellcheck="false" autocomplete="off" placeholder="123456789012-abc….apps.googleusercontent.com"></label>
      <p class="bp-hint">Google Cloud › Credentials › OAuth client ID (Web application). Authorised JavaScript origin: <code data-bp-origin>https://learnify.waizearn.com</code></p>
      <label>Telegram bot (optional) <input name="telegram_bot" spellcheck="false" autocomplete="off" placeholder="bot username, without @"></label>
      <p class="bp-hint">Lets players link their Mini App account. Use the app's own bot, the one its Mini App runs on: the login is checked with that bot's token. In BotFather: /setdomain → <code data-bp-host>learnify.waizearn.com</code></p>
    </section>

    <section class="panel bp-card">
      <h3>Monetag</h3>
      <label>MultiTag <textarea name="multitag" rows="3" class="bp-mono" spellcheck="false" autocomplete="off" placeholder='&lt;script src="https://…/tag.min.js" data-zone="…" async data-cfasync="false"&gt;&lt;/script&gt;'></textarea></label>
      <p class="bp-hint">The MultiTag Monetag gave for <span data-bp-host>learnify.waizearn.com</span>. It loads for signed-in players only. Never Lorcove's zone 323783.</p>
      <label>Direct Links <textarea name="direct_links" rows="4" class="bp-mono" spellcheck="false" autocomplete="off" placeholder="https://… one per line, up to 10"></textarea></label>
      <div class="bp-nums">
        <label>Wait before Claim <span class="bp-unit"><input name="dwell_seconds" type="number" min="5" max="120" step="1" inputmode="numeric"><em>seconds</em></span></label>
        <label>Pause between claims <span class="bp-unit"><input name="cooldown_seconds" type="number" min="0" max="600" step="1" inputmode="numeric"><em>seconds</em></span></label>
        <label>Claims per player per day <span class="bp-unit"><input name="daily_claims" type="number" min="1" max="1000" step="1" inputmode="numeric"><em>claims</em></span></label>
      </div>
      <p class="bp-hint">Each reward button opens one Direct Link in a new tab; Claim reward unlocks after the wait.</p>
    </section>

    <section class="panel bp-card">
      <h3>Rewards</h3>
      <div class="bp-nums">
        <label>Browser rewards vs the Mini App <span class="bp-unit"><input name="reward_percent" type="number" min="100" max="200" step="1" inputmode="numeric" aria-describedby="bpRewardHint"><em>%</em></span></label>
        <label>Funding per claim vs the Watch Value <span class="bp-unit"><input name="funding_percent" type="number" min="50" max="200" step="1" inputmode="numeric" aria-describedby="bpRewardHint"><em>%</em></span></label>
      </div>
      <p class="bp-hint" id="bpRewardHint"><b id="bpRewardX">2×</b> the Telegram Mini App: each claim pays one Mini App ad's reward × this. Funding is what a claim is booked as (Pald Earn counts it as money Monetag owes): keep it at what Monetag really pays, 110 % = +10 %. Round and mission bonuses follow the funding, so they stay paid for by their own claims.</p>
    </section>

    <section class="panel bp-card">
      <h3>Protection</h3>
      <label class="bp-check"><input type="checkbox" name="guard_brave"> Block Brave</label>
      <label class="bp-check"><input type="checkbox" name="guard_adblock"> Block ad blockers and DNS filters that stop Monetag</label>
      <p class="bp-hint">Blocked players keep their wallet, cash-outs and history. Only claiming stops until the check passes.</p>
      <label>Help link (optional) <input name="support_url" type="url" spellcheck="false" autocomplete="off" placeholder="https://t.me/…"></label>
    </section>

    <div class="bp-save"><button class="button" type="submit" id="bpSave">Save</button><span class="form-message" id="bpMsg" role="status"></span></div>
  </form>

  <div class="bp-side"><!-- a div, never <aside>: the dashboard styles every aside as its sidebar (sticky, 100vh; off-screen on phones) -->
    <section class="panel bp-card"><h3>Before you switch on</h3><ul class="bp-checklist" id="bpChecklist"></ul></section>
    <section class="panel bp-card"><h3>Today</h3><div id="bpTodayBody"></div></section>
    <section class="panel bp-card" id="bpTrend" hidden><h3>Claims, last 14 days</h3><div id="bpTrendBody"></div></section>
    <section class="panel bp-card" id="bpGuard" hidden><h3>Guard, last 24 hours</h3><div id="bpGuardBody"></div></section>
    <p class="rw-note">Missions: every default daily and weekly mission is paid for by the ads its own claims bring. shared/web-play/tests/earn-test.php checks this for all three apps.</p>
  </div>
</div>
</div>

<style>
#bpOpen{flex:none;white-space:nowrap}
#bpPanel [hidden]{display:none!important}
.bp-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:4px 0 12px}
.bp-tabs button{display:inline-flex;align-items:center;gap:8px;padding:8px 14px;border-radius:999px;border:1px solid var(--line,#2e373f);background:transparent;color:var(--text,#f2f5f7);font:600 13px/1.2 inherit;cursor:pointer}
.bp-tabs button[aria-selected="true"]{border-color:var(--accent,#81dac1);background:rgba(129,218,193,.12)}
.bp-tabs button:focus-visible,.bp-col:focus-visible,.bp-form :focus-visible{outline:2px solid var(--accent,#81dac1);outline-offset:2px}
.bp-mode{padding:2px 7px;border-radius:999px;border:1px solid var(--line,#2e373f);color:var(--muted,#95a0a9);font-size:11px;font-weight:600}
.bp-mode[data-mode="on"]{border-color:rgba(53,207,154,.45);color:var(--green,#35cf9a)}
.bp-mode[data-mode="preview"]{border-color:rgba(242,189,85,.45);color:var(--gold,#f2bd55)}
.bp-status{display:grid;gap:6px}
.bp-status-main{display:flex;align-items:flex-start;gap:10px}
.bp-status-main b{display:block;font-size:15px}
.bp-status-main span{color:var(--muted,#95a0a9);font-size:13px}
.bp-status a{color:var(--accent,#81dac1)}
.bp-dot{flex:none;width:10px;height:10px;margin-top:5px;border-radius:50%;background:var(--muted,#95a0a9)}
.bp-dot[data-mode="on"]{background:var(--green,#35cf9a)}
.bp-dot[data-mode="preview"]{background:var(--gold,#f2bd55)}
.bp-note{margin:0;color:var(--text,#f2f5f7);font-size:13px}
.bp-note.bp-warn{color:var(--gold,#f2bd55)}
.bp-meta{margin:0;color:var(--muted,#95a0a9);font-size:12px}
.bp-error{margin:0;color:var(--red,#f06b7c);font-size:13px}
.bp-grid{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(0,1fr);gap:12px;align-items:start}
.bp-card{display:grid;gap:10px}
.bp-grid>*,.bp-side>*,.bp-card>*{min-width:0}
.bp-card h3{margin:0;font-size:14px}
.bp-form label{display:grid;gap:6px;color:var(--muted,#95a0a9);font-size:12px;font-weight:600}
.bp-form input:not([type=checkbox]):not([type=radio]),.bp-form textarea{width:100%;box-sizing:border-box;min-height:0;border:1px solid var(--line,#2e373f);border-radius:8px;background:rgba(0,0,0,.22);color:var(--text,#f2f5f7);padding:9px 10px;font:13px/1.4 inherit}
.bp-form textarea{resize:vertical}
.bp-form .bp-mono{font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:12px}
.bp-hint{margin:-4px 0 0;color:var(--muted,#95a0a9);font-size:12px;line-height:1.45}
.bp-hint code{font-size:12px;color:var(--text,#f2f5f7);overflow-wrap:anywhere}
.bp-seg{display:inline-flex;gap:4px;padding:4px;border:1px solid var(--line,#2e373f);border-radius:10px;justify-self:start}
.bp-seg label{display:block;position:relative}
.bp-seg input{position:absolute;inset:0;opacity:0;margin:0;cursor:pointer}
.bp-seg span{display:block;padding:7px 18px;border-radius:7px;color:var(--muted,#95a0a9);font-size:13px;font-weight:600}
.bp-seg input:checked+span{background:var(--accent,#81dac1);color:#0b0e11}
.bp-seg input:focus-visible+span{outline:2px solid var(--accent,#81dac1);outline-offset:2px}
.bp-nums{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;align-items:end}
.bp-hint b{color:var(--text,#f2f5f7)}
.bp-unit{display:flex;align-items:center;gap:8px}
.bp-unit em{font-style:normal;color:var(--muted,#95a0a9);font-size:12px;font-weight:500}
.bp-form .bp-check{display:flex;align-items:center;gap:9px;color:var(--text,#f2f5f7);font-size:13px;font-weight:500}
.bp-check input{width:16px;height:16px;margin:0;accent-color:var(--accent,#81dac1)}
.bp-save{display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:4px 0 12px}
.bp-save .button{min-width:150px}
#bpMsg{font-size:13px;min-height:0}
#bpMsg[data-tone="ok"]{color:var(--green,#35cf9a)}
#bpMsg[data-tone="err"]{color:var(--red,#f06b7c)}
.bp-side{display:grid;gap:0}
.bp-checklist{list-style:none;margin:0;padding:0;display:grid;gap:9px}
.bp-checklist li{display:grid;grid-template-columns:22px minmax(0,1fr) auto;gap:8px;align-items:start}
.bp-checklist b{display:block;font-size:13px}
.bp-checklist li div span{color:var(--muted,#95a0a9);font-size:12px;overflow-wrap:anywhere}
.bp-mark{display:inline-grid;place-items:center;width:20px;height:20px;border-radius:50%;font-size:12px;font-weight:700;border:1px solid var(--line,#2e373f);color:var(--muted,#95a0a9)}
[data-state="ok"] .bp-mark,[data-kind="passed"] .bp-mark{border-color:rgba(53,207,154,.5);color:var(--green,#35cf9a)}
[data-state="todo"] .bp-mark,[data-kind="brave"] .bp-mark{border-color:rgba(242,189,85,.5);color:var(--gold,#f2bd55)}
[data-kind="blocked"] .bp-mark{border-color:rgba(240,107,124,.5);color:var(--red,#f06b7c)}
.bp-state{font-size:11px;font-weight:600;color:var(--muted,#95a0a9);padding-top:3px}
[data-state="todo"] .bp-state{color:var(--gold,#f2bd55)}
.bp-tiles{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
.bp-tile{display:grid;align-content:start;gap:2px;padding:10px 12px;border:1px solid var(--line-soft,rgba(155,167,177,.14));border-radius:9px}
.bp-tile span{color:var(--muted,#95a0a9);font-size:12px}
.bp-tile b{font-size:21px;font-weight:650;line-height:1.2}
.bp-tile small{color:var(--muted,#95a0a9);font-size:11px}
.bp-meter{display:grid;gap:6px;margin-top:4px}
.bp-meter-head{display:flex;justify-content:space-between;gap:8px;font-size:12px;color:var(--muted,#95a0a9)}
.bp-meter-head b{color:var(--text,#f2f5f7);font-variant-numeric:tabular-nums}
.bp-meter-track{height:8px;border-radius:999px;background:rgba(129,218,193,.16);overflow:hidden}
.bp-meter-track i{display:block;height:100%;width:0;border-radius:999px;background:var(--accent,#81dac1)}
.bp-chart{display:grid;grid-template-columns:auto minmax(0,1fr);gap:8px}
.bp-axis{display:flex;flex-direction:column;justify-content:space-between;height:130px;color:var(--muted,#95a0a9);font-size:11px;text-align:right;font-variant-numeric:tabular-nums}
.bp-axis span{transform:translateY(-50%)}
.bp-axis span:last-child{transform:translateY(50%)}
.bp-plot{position:relative}
.bp-grid-lines{position:absolute;inset:0 0 18px;display:flex;flex-direction:column;justify-content:space-between;pointer-events:none}
.bp-grid-lines i{display:block;height:1px;background:var(--line-soft,rgba(155,167,177,.14))}
.bp-cols{position:relative;display:grid;grid-template-columns:repeat(14,minmax(0,1fr));height:148px}
.bp-col{display:grid;grid-template-rows:1fr 18px;justify-items:center;align-items:end;padding:0;border:0;background:transparent;color:var(--muted,#95a0a9);cursor:default;font:11px/18px inherit}
.bp-col i{display:block;width:min(24px,70%);min-height:0;border-radius:4px 4px 0 0;background:rgba(149,160,169,.5)}
.bp-col.is-today i{background:var(--accent,#81dac1)}
.bp-col:hover i{filter:brightness(1.25)}
.bp-tip{position:absolute;top:-6px;z-index:2;display:grid;gap:2px;max-width:240px;padding:8px 10px;border:1px solid var(--line,#2e373f);border-radius:8px;background:var(--surface,#171d22);box-shadow:0 8px 24px rgba(0,0,0,.35);font-size:12px;pointer-events:none;transform:translateY(-100%)}
.bp-tip span{color:var(--muted,#95a0a9)}
.bp-table summary{cursor:pointer;color:var(--accent,#81dac1);font-size:12px;margin-top:8px}
.bp-table-wrap{max-width:100%;overflow-x:auto;margin-top:8px}
.bp-table table{width:100%;border-collapse:collapse;font-size:12px;font-variant-numeric:tabular-nums;white-space:nowrap}
.bp-table th,.bp-table td{padding:5px 6px;border-bottom:1px solid var(--line-soft,rgba(155,167,177,.14));text-align:right}
.bp-table thead th{text-transform:none;letter-spacing:normal;font-weight:600;color:var(--muted,#95a0a9)}
.bp-table th[scope="row"],.bp-table thead th:first-child{text-align:left;font-weight:500}
.bp-segbar{display:flex;gap:2px;height:8px}
.bp-segbar i{display:block;min-width:4px;border-radius:999px;background:var(--muted,#95a0a9)}
.bp-segbar i[data-kind="passed"]{background:var(--green,#35cf9a)}
.bp-segbar i[data-kind="brave"]{background:var(--gold,#f2bd55)}
.bp-segbar i[data-kind="blocked"]{background:var(--red,#f06b7c)}
.bp-guard-list{list-style:none;margin:10px 0 6px;padding:0;display:grid;gap:7px}
.bp-guard-list li{display:grid;grid-template-columns:22px minmax(0,1fr) auto;gap:8px;align-items:center;font-size:13px}
.bp-guard-list b{font-variant-numeric:tabular-nums}
@media (max-width:980px){.bp-grid{grid-template-columns:minmax(0,1fr)}}
@media (max-width:359px){.bp-tiles{grid-template-columns:minmax(0,1fr)}}
@media (max-width:520px){.bp-nums{grid-template-columns:minmax(0,1fr)}.bp-tile b{font-size:19px}.bp-seg{display:flex;justify-self:stretch}.bp-seg label{flex:1}.bp-seg span{text-align:center;padding:7px 8px}.bp-save .button{width:100%;max-width:none}}
</style>
<script>
(function(){
  const api=<?= json_encode($bpApi) ?>, csrf=<?= json_encode(dashCsrfToken()) ?>;
  const $=id=>document.getElementById(id);
  const form=$('bpForm');
  if(!form)return;
  const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const MODES={off:'Off',preview:'Preview',on:'On'};
  const MODE_HINT={off:'/play answers as a missing page. Nothing changes for players.',preview:'Only the testers below can sign in. Use it to try the site on its real address.',on:'Everyone can sign in with Google and earn in the browser.'};
  const REASONS={brave:'Brave',blocked:'Ad blocker or DNS filter'};
  const APPS=['learnify','hearnify','paldearn'];
  let app='learnify', data=null, dirty=false, busy=false, seq=0;
  try{const s=sessionStorage.getItem('bp.site');if(APPS.includes(s))app=s;}catch(e){}
  const num=n=>Number(n||0).toLocaleString('en-US');
  const plural=(n,w)=>num(n)+' '+w+(Number(n)===1?'':'s');
  const usd=v=>{v=Number(v||0);return '$'+(v===0?'0.00':v<1?v.toFixed(4):v.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2}));};
  const when=t=>new Date(t*1000).toLocaleString('en-US',{month:'short',day:'numeric',year:'numeric',hour:'numeric',minute:'2-digit'});
  const dayLabel=d=>new Date(d+'T12:00:00+08:00').toLocaleDateString('en-US',{weekday:'short',month:'short',day:'numeric',timeZone:'Asia/Manila'});
  const shortDay=d=>new Date(d+'T12:00:00+08:00').toLocaleDateString('en-US',{month:'short',day:'numeric',timeZone:'Asia/Manila'});
  async function call(payload){
    const r=await fetch(api,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({...payload,csrf_token:csrf})});
    const j=await r.json().catch(()=>({success:false,message:'The server did not answer.'}));
    if(!j.success)throw new Error(j.message||'Request failed.');
    return j;
  }
  function msg(t,tone){const m=$('bpMsg');m.textContent=t||'';m.dataset.tone=tone||'';}
  /** "200" → "2×", "150" → "1.5×": the multiplier the Rewards hint names (the server keeps 100–200). */
  function rewardX(){
    const v=Number(form.elements.reward_percent.value);
    $('bpRewardX').textContent=Number.isFinite(v)&&v>0?(Math.round(v)/100).toFixed(2).replace(/\.?0+$/,'')+'×':'—';
  }
  function tabs(){
    document.querySelectorAll('#bpTabs [data-app]').forEach(b=>{
      const on=b.dataset.app===app;b.setAttribute('aria-selected',on?'true':'false');b.tabIndex=on?0:-1;
      const m=data&&data.sites&&data.sites[b.dataset.app]?data.sites[b.dataset.app].mode:'';
      const s=b.querySelector('.bp-mode');if(s&&m){s.textContent=MODES[m]||m;s.dataset.mode=m;}
    });
  }
  async function load(){
    const my=++seq;tabs();msg('');
    $('bpStatus').innerHTML='<div class="directory-loading"><span></span>Loading…</div>';
    try{const j=await call({action:'get',app});if(my===seq)render(j.data);}
    catch(e){if(my===seq)$('bpStatus').innerHTML='<p class="bp-error">'+esc(e.message)+'</p>';}
  }
  function render(d){
    data=d;dirty=false;tabs();
    const s=d.settings,f=form.elements;
    f.mode.value=s.mode;
    f.testers.value=(s.testers||[]).join('\n');
    f.google_client_id.value=s.google_client_id||'';
    f.telegram_bot.value=s.telegram_bot||'';
    f.multitag.value=s.multitag||'';
    f.direct_links.value=(s.direct_links||[]).join('\n');
    ['dwell_seconds','cooldown_seconds','daily_claims','reward_percent','funding_percent'].forEach(k=>{f[k].value=s[k];});
    rewardX();
    f.guard_brave.checked=!!s.guard_brave;f.guard_adblock.checked=!!s.guard_adblock;
    f.support_url.value=s.support_url||'';
    document.querySelectorAll('[data-bp-origin]').forEach(n=>{n.textContent='https://'+d.app+'.waizearn.com';});
    document.querySelectorAll('[data-bp-host]').forEach(n=>{n.textContent=d.app+'.waizearn.com';});
    $('bpSave').textContent='Save '+d.name;
    $('bpOpen').href=d.url;
    modeHint();status();checklist();today();trend();guard();
  }
  function modeHint(){$('bpModeHint').textContent=MODE_HINT[form.elements.mode.value||'off'];}
  function status(){
    const d=data,live=d.live_mode,c=d.checklist,t=d.settings.testers.length;
    const line={off:'The site\'s /play page is hidden.',preview:'Only '+num(t)+' tester'+(t===1?'':'s')+' can sign in at',on:'Everyone can sign in at'}[live];
    let h='<div class="bp-status-main"><span class="bp-dot" data-mode="'+esc(live)+'" aria-hidden="true"></span><div><b>'+esc(d.name)+' · '+esc(MODES[live]||live)+'</b><span>'+esc(line)+(live==='off'?'':' <a href="'+esc(d.url)+'" target="_blank" rel="noopener">'+esc(d.url.replace('https://',''))+'</a>')+'</span></div></div>';
    if(d.env_on)h+='<p class="bp-note">The server environment (WAIZ_WEB_PLAY) keeps this site on, whatever you choose here.</p>';
    if(live!=='off'&&!c.ready)h+='<p class="bp-note bp-warn">Still missing: '+esc(c.missing.join(', '))+'.</p>';
    else if(live==='off'&&c.ready)h+='<p class="bp-note">Everything needed is set. Choose Preview to try it with your own Google account, then On.</p>';
    if(d.updated_at)h+='<p class="bp-meta">Last saved '+esc(when(d.updated_at))+(d.updated_by?' by '+esc(d.updated_by):'')+'</p>';
    $('bpStatus').innerHTML=h;
  }
  function checklist(){
    $('bpChecklist').innerHTML=data.checklist.items.map(i=>{
      const st=i.ok?'ok':(i.need?'todo':'opt');
      return '<li data-state="'+st+'"><span class="bp-mark" aria-hidden="true">'+(i.ok?'✓':(i.need?'!':'–'))+'</span><div><b>'+esc(i.label)+'</b><span>'+esc(i.detail)+'</span></div><span class="bp-state">'+(i.ok?'Done':(i.need?'Needed':'Optional'))+'</span></li>';
    }).join('');
  }
  function today(){
    const r=data.report,a=data.accounts,tiles=[];
    if(r.ready)tiles.push(['Claims today',num(r.today.claims)],['Players today',num(r.today.players)],['Value today',usd(r.today.usd)]);
    tiles.push(['Google accounts',num(a.accounts),num(a.linked)+' linked to Telegram · '+num(a.new_today)+' new today']);
    let h='<div class="bp-tiles">'+tiles.map(t=>'<div class="bp-tile"><span>'+esc(t[0])+'</span><b>'+esc(t[1])+'</b>'+(t[2]?'<small>'+esc(t[2])+'</small>':'')+'</div>').join('')+'</div>';
    if(r.ready){
      const c=r.cycle;
      h+='<div class="bp-meter"><div class="bp-meter-head"><span>Funding cycle '+num(c.number)+'</span><b>'+num(c.done)+' / '+num(c.size)+' ads</b></div><div class="bp-meter-track" role="meter" aria-valuemin="0" aria-valuemax="'+c.size+'" aria-valuenow="'+c.done+'" aria-label="Funding cycle '+c.number+': '+c.done+' of '+c.size+' ads"><i></i></div></div>';
      h+='<p class="bp-meta">All time: '+plural(r.all.claims,'claim')+' · '+plural(r.all.players,'player')+' · '+usd(r.all.usd)+(r.paid_today.length?'. Paid today: '+esc(r.paid_today.map(p=>num(p.amount)+' '+p.label).join(', ')):'')+'</p>';
    }else h+='<p class="bp-note">'+esc(r.note)+'</p>';
    const box=$('bpTodayBody');box.innerHTML=h;
    const bar=box.querySelector('.bp-meter-track i');if(bar)bar.style.width=Math.min(100,r.cycle.done/r.cycle.size*100).toFixed(1)+'%';
  }
  function niceMax(v){
    if(v<=4)return 4;
    const p=Math.pow(10,Math.floor(Math.log10(v)));
    for(const m of(p===1?[1,2,4,10]:[1,2,4,5,10]))if(m*p>=v)return m*p;
    return 10*p;
  }
  function trend(){
    const r=data.report,box=$('bpTrendBody');
    $('bpTrend').hidden=!r.ready;
    if(!r.ready){box.innerHTML='';return;}
    const rows=r.series,top=niceMax(Math.max(0,...rows.map(x=>x.claims))),last=rows.length-1;
    let h='<div class="bp-chart"><div class="bp-axis" aria-hidden="true"><span>'+num(top)+'</span><span>'+num(top/2)+'</span><span>0</span></div><div class="bp-plot"><div class="bp-grid-lines" aria-hidden="true"><i></i><i></i><i></i></div><div class="bp-cols" role="group" aria-label="Claims per day, last 14 days. Arrow keys move between days.">';
    rows.forEach((x,i)=>{
      h+='<button type="button" class="bp-col'+(i===last?' is-today':'')+'" data-i="'+i+'" tabindex="'+(i===last?0:-1)+'" aria-label="'+esc(dayLabel(x.day)+': '+plural(x.claims,'claim')+', '+plural(x.players,'player')+', '+usd(x.usd))+'"><i data-h="'+(x.claims/top*100).toFixed(1)+'"></i><span aria-hidden="true">'+((last-i)%2===0?Number(x.day.slice(8)):'')+'</span></button>';
    });
    h+='</div><div class="bp-tip" hidden></div></div></div>';
    h+='<details class="bp-table"><summary>Show as table</summary><div class="bp-table-wrap"><table><thead><tr><th scope="col">Day</th><th scope="col">Claims</th><th scope="col">Players</th><th scope="col">Value</th><th scope="col">Sponsor</th><th scope="col">Rounds</th><th scope="col">Missions</th></tr></thead><tbody>'
      +rows.slice().reverse().map(x=>'<tr><th scope="row">'+esc(shortDay(x.day))+'</th><td>'+num(x.claims)+'</td><td>'+num(x.players)+'</td><td>'+usd(x.usd)+'</td><td>'+num(x.sponsor)+'</td><td>'+num(x.runs)+'</td><td>'+num(x.missions)+'</td></tr>').join('')+'</tbody></table></div></details>';
    box.innerHTML=h;
    box.querySelectorAll('.bp-col i').forEach(i=>{i.style.height=i.dataset.h+'%';});
    const tip=box.querySelector('.bp-tip'),plot=box.querySelector('.bp-plot'),cols=[...box.querySelectorAll('.bp-col')];
    const show=b=>{
      const x=rows[+b.dataset.i];
      tip.innerHTML='<b>'+esc(dayLabel(x.day))+'</b><span>'+plural(x.claims,'claim')+' · '+plural(x.players,'player')+' · '+usd(x.usd)+'</span><span>Sponsor '+num(x.sponsor)+' · Rounds '+num(x.runs)+' · Missions '+num(x.missions)+'</span>';
      tip.hidden=false;
      const pr=plot.getBoundingClientRect(),br=b.getBoundingClientRect();
      tip.style.left=Math.max(0,Math.min(br.left-pr.left+br.width/2-tip.offsetWidth/2,pr.width-tip.offsetWidth))+'px';
    };
    const hide=()=>{tip.hidden=true;};
    cols.forEach((b,i)=>{
      b.addEventListener('pointerenter',()=>show(b));b.addEventListener('pointerleave',hide);
      b.addEventListener('focus',()=>show(b));b.addEventListener('blur',hide);
      b.addEventListener('keydown',e=>{
        const j={ArrowRight:Math.min(last,i+1),ArrowLeft:Math.max(0,i-1),Home:0,End:last}[e.key];
        if(j===undefined)return;
        e.preventDefault();cols.forEach(c=>{c.tabIndex=-1;});cols[j].tabIndex=0;cols[j].focus();
      });
    });
  }
  function guard(){
    const r=data.report,box=$('bpGuardBody');
    $('bpGuard').hidden=!r.ready;
    if(!r.ready){box.innerHTML='';return;}
    const g=r.guard,parts=[['passed','Passed',g.passed,'✓']].concat(Object.entries(g.blocked||{}).map(([k,n])=>[k==='brave'?'brave':'blocked',REASONS[k]||k,n,'!']));
    const total=parts.reduce((s,p)=>s+p[2],0);
    if(!total){box.innerHTML='<p class="bp-note">No player was checked in the last 24 hours.</p>';return;}
    let h='<div class="bp-segbar" role="img" aria-label="'+esc(parts.map(p=>p[1]+' '+p[2]).join(', '))+'">'+parts.filter(p=>p[2]>0).map(p=>'<i data-kind="'+esc(p[0])+'" data-w="'+(p[2]/total*100).toFixed(2)+'"></i>').join('')+'</div>';
    h+='<ul class="bp-guard-list">'+parts.map(p=>'<li data-kind="'+esc(p[0])+'"><span class="bp-mark" aria-hidden="true">'+p[3]+'</span><span>'+esc(p[1])+'</span><b>'+num(p[2])+'</b></li>').join('')+'</ul>';
    h+='<p class="bp-meta">Signed-in players by their latest check. A blocked player can still open the wallet and history.</p>';
    box.innerHTML=h;
    box.querySelectorAll('.bp-segbar i').forEach(i=>{i.style.flex='0 0 calc('+i.dataset.w+'% - 2px)';});
  }
  form.addEventListener('input',e=>{dirty=true;modeHint();if(e.target&&e.target.name==='reward_percent')rewardX();});
  form.addEventListener('change',()=>{dirty=true;modeHint();});
  form.addEventListener('submit',async e=>{
    e.preventDefault();
    if(busy||!data)return;
    const f=form.elements;
    const settings={mode:f.mode.value,testers:f.testers.value,google_client_id:f.google_client_id.value.trim(),telegram_bot:f.telegram_bot.value.trim(),
      multitag:f.multitag.value.trim(),direct_links:f.direct_links.value,dwell_seconds:f.dwell_seconds.value,cooldown_seconds:f.cooldown_seconds.value,
      daily_claims:f.daily_claims.value,reward_percent:f.reward_percent.value,funding_percent:f.funding_percent.value,guard_brave:f.guard_brave.checked,guard_adblock:f.guard_adblock.checked,support_url:f.support_url.value.trim()};
    if(settings.mode==='on'&&data.live_mode!=='on'&&!confirm('Open '+data.name+' browser play to everyone?'))return;
    busy=true;$('bpSave').disabled=true;msg('Saving…','');
    try{const j=await call({action:'save',app,settings});render(j.data);msg(j.message||'Saved.','ok');}
    catch(err){msg(err.message,'err');}
    finally{busy=false;$('bpSave').disabled=false;}
  });
  const tabBtns=[...document.querySelectorAll('#bpTabs [data-app]')];
  tabBtns.forEach((b,i)=>{
    b.addEventListener('click',()=>{
      if(b.dataset.app===app)return;
      if(dirty&&!confirm('Discard your unsaved changes to '+(data?data.name:'this site')+'?'))return;
      app=b.dataset.app;try{sessionStorage.setItem('bp.site',app);}catch(e){}
      load();
    });
    b.addEventListener('keydown',e=>{
      const j={ArrowRight:(i+1)%tabBtns.length,ArrowLeft:(i+tabBtns.length-1)%tabBtns.length}[e.key];
      if(j===undefined)return;
      e.preventDefault();tabBtns[j].focus();
    });
  });
  window.addEventListener('beforeunload',e=>{if(dirty&&document.body.contains(form)){e.preventDefault();e.returnValue='';}});
  load();
})();
</script>

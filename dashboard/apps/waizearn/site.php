<?php
/**
 * Waiz Earn — Public Website.
 *
 * Everything a visitor sees on waizearn.com, including the app cards.
 *
 * The app editor here posts to dashboard/api/waizhub.php — the SAME endpoint
 * Mini App Hub uses — so wh_apps keeps exactly one writer. Two screens, one
 * form, one table. Copy, trust chips, activity and links live in
 * wh_site_settings and are owned by this page.
 *
 * Card grid, one modal per section, per the dashboard convention.
 */
?>
<div class="module-head">
  <div><span class="hero-kicker">WAIZ EARN</span><h2>Public website</h2>
    <p>What visitors see on waizearn.com &mdash; the headline, the trust row, the live activity panel and the community links.</p></div>
  <a class="badge" href="../" target="_blank" rel="noopener">Open the site &nearr;</a>
</div>

<div class="panel" style="margin-bottom:16px">
  <div class="section-title"><div><h3>Two places, on purpose</h3>
    <p class="wz-muted" style="text-transform:none;letter-spacing:0">
      The app cards on the public page are edited in <b>one place only: Mini App Hub &rsaquo; Applications</b>.
      Name, logo, tagline, badge, card effect, accent, status and featured placement live there, beside a live
      preview of the hub card AND of this page's chooser card, so the stage and the website can never disagree.<br>
      Setting an app to <b>Maintenance</b> does both things at once: the card stops being clickable on the site,
      and the app itself shows its Maintenance screen when someone opens it from Telegram.<br>
      Leave any text box <b>blank</b> to use the translated wording. Typing something overrides it in every language,
      so only override what genuinely needs your own words.
    </p></div></div>
</div>

<div class="kr-grid" id="wsGrid"><p class="wz-muted">Loading&hellip;</p></div>

<div class="dash-modal kr-modal" id="wsModal" aria-hidden="true"><div class="modal-backdrop" data-ws-close></div>
<section class="modal-dialog wide"><header><div><span id="wsKicker">WEBSITE</span><h3 id="wsTitle">Section</h3></div>
<button type="button" class="icon-button" data-ws-close aria-label="Close">&times;</button></header>
<div class="kr-modal-body" id="wsBody"><p class="wz-muted">Loading&hellip;</p></div></section></div>

<script>
(()=>{const CSRF=<?=json_encode(dashCsrfToken())?>;
// App logos are stored relative to the hub (app/), not the web root, so
// '../' alone 404s. This is the same base the Mini App Hub resolves against.
const HUBROOT=<?= json_encode(defined('WH_BASE_PATH') ? rtrim(WH_BASE_PATH,'/') : '../app') ?>;
const logoSrc = p => (HUBROOT ? HUBROOT + '/' : '../app/') + String(p||'').replace(/^\/+/, '');
const $=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const post=async p=>{const r=await fetch('api/waizearn/site.php',{method:'POST',credentials:'same-origin',
  headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});return r.json();};

let FIELDS=[],GROUPS={};
const ICON={hero:'✦',trust:'🛡',activity:'📈',links:'✈',page:'⚙'};

const open=()=>{const m=$('wsModal');m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const close=()=>{const m=$('wsModal');m.classList.remove('open');m.setAttribute('aria-hidden','true');document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-ws-close]').forEach(b=>b.onclick=close);
document.addEventListener('keydown',e=>{if(e.key==='Escape')close();});

async function load(){
  const j=await post({operation:'list'});
  if(!j.success){$('wsGrid').innerHTML=`<p class="wz-muted">${esc(j.message||'Could not load.')}</p>`;return;}
  FIELDS=j.fields||[];GROUPS=j.groups||{};
  $('wsGrid').innerHTML=Object.entries(GROUPS).map(([g,label])=>{
    const rows=FIELDS.filter(f=>f.group===g);
    const overridden=rows.filter(f=>f.type!=='bool'&&f.type!=='int'&&f.value!=='').length;
    const off=rows.filter(f=>f.type==='bool'&&f.value==='0').length;
    const bits=[`${rows.length} setting${rows.length===1?'':'s'}`];
    if(overridden) bits.push(`${overridden} overridden`);
    if(off) bits.push(`${off} off`);
    return `<button type="button" class="kr-card" data-ws-group="${esc(g)}">
      <span class="kr-card-ico">${ICON[g]||'⚙'}</span>
      <span class="kr-card-copy"><b>${esc(label)}</b><small>${esc(bits.join(' · '))}</small></span>
      <i>Open</i></button>`;}).join('');
  document.querySelectorAll('[data-ws-group]').forEach(b=>b.onclick=()=>showGroup(b.dataset.wsGroup));
  // The app cards and the live preview. Both call api/waizhub.php, which is the
  // only writer for wh_apps, so editing here and in Mini App Hub is the same
  // form against the same endpoint rather than a second copy of the schema.
  $('wsGrid').insertAdjacentHTML('beforeend',
    `<button type="button" class="kr-card" id="wsPreviewCard">
       <span class="kr-card-ico">&#128241;</span>
       <span class="kr-card-copy"><b>Preview</b><small>The real page and the Waiz apps modal, as a visitor sees them.</small></span>
       <i>Open</i></button>`);
  $('wsPreviewCard').onclick = showPreview;
}

function control(f){
  const id=`ws_${f.key}`;
  if(f.type==='bool')
    return `<label>${esc(f.label)}
      <select id="${id}" data-key="${esc(f.key)}">
        <option value="1"${f.value!=='0'?' selected':''}>On</option>
        <option value="0"${f.value==='0'?' selected':''}>Off</option>
      </select>
      ${f.help?`<span class="wz-muted" style="text-transform:none;letter-spacing:0">${esc(f.help)}</span>`:''}</label>`;
  if(f.type==='select'){
    const opts=f.options||{},cur=f.value||Object.keys(opts)[0]||'';
    return `<label>${esc(f.label)}
      <select id="${id}" data-key="${esc(f.key)}">
        ${Object.entries(opts).map(([v,l])=>`<option value="${esc(v)}"${cur===v?' selected':''}>${esc(l)}</option>`).join('')}
      </select>
      ${f.help?`<span class="wz-muted" style="text-transform:none;letter-spacing:0">${esc(f.help)}</span>`:''}</label>`;
  }
  if(f.type==='int')
    return `<label>${esc(f.label)}
      <input id="${id}" data-key="${esc(f.key)}" type="number" min="3" max="12" value="${esc(f.value||'5')}">
      ${f.help?`<span class="wz-muted" style="text-transform:none;letter-spacing:0">${esc(f.help)}</span>`:''}</label>`;
  if(f.type==='area')
    return `<label style="grid-column:1/-1">${esc(f.label)}
      <textarea id="${id}" data-key="${esc(f.key)}" rows="2" maxlength="${f.max}"
        placeholder="Blank = use the translated wording">${esc(f.value)}</textarea>
      ${f.help?`<span class="wz-muted" style="text-transform:none;letter-spacing:0">${esc(f.help)}</span>`:''}</label>`;
  return `<label>${esc(f.label)}
    <input id="${id}" data-key="${esc(f.key)}" type="${f.type==='url'?'url':'text'}" maxlength="${f.max}"
      value="${esc(f.value)}" placeholder="${f.type==='url'?'https://…':'Blank = translated wording'}">
    ${f.help?`<span class="wz-muted" style="text-transform:none;letter-spacing:0">${esc(f.help)}</span>`:''}</label>`;
}

function showGroup(g){
  const rows=FIELDS.filter(f=>f.group===g);
  $('wsKicker').textContent='PUBLIC WEBSITE';
  $('wsTitle').textContent=GROUPS[g]||'Section';
  $('wsBody').innerHTML=`
    <form class="panel hf-admin-form" id="wsForm">
      <div class="section-title"><div><h3>${esc(GROUPS[g]||'')}</h3>
        <p class="wz-muted">Saving writes only this section. A blank text box restores the translated wording.</p></div>
        <button class="button primary" type="submit">Save</button></div>
      <div class="hfc-card-grid">${rows.map(control).join('')}</div>
      <div class="hfc-card-flags">
        <button type="button" class="button" id="wsReset">Reset this section</button>
        <span class="wz-muted">Clears overrides and turns everything back on.</span>
      </div>
      <div class="form-message" id="wsMsg"></div>
    </form>`;

  $('wsForm').onsubmit=async e=>{
    e.preventDefault();
    const btn=e.target.querySelector('button[type=submit]'),msg=$('wsMsg');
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

  $('wsReset').onclick=async()=>{
    const msg=$('wsMsg');
    try{
      const j=await post({operation:'reset_group',group:g});
      if(!j.success)throw new Error(j.message||'Could not reset.');
      msg.className='form-message ok';msg.textContent=j.message;
      await load(); showGroup(g);
    }catch(err){msg.className='form-message bad';msg.textContent=err.message;}
  };

  open();
}
/* ── Explore Waiz apps ────────────────────────────────────────────────────
   The same fields Mini App Hub edits, posted to the same endpoint. Status is
   the one with teeth: maintenance greys the card on the site AND puts the app
   itself behind its Maintenance screen when opened from Telegram. */
const hub = async p => {
  const r = await fetch('api/waizhub.php', {method:'POST',credentials:'same-origin',
    headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});
  return r.json();
};
const STATUS_LABEL = {active:'Live', maintenance:'Maintenance', coming_soon:'Hidden'};

/* The app-card editor that lived here was a second copy of Mini App Hub ›
   Applications over the same wh_apps table. It was removed so there is exactly
   one editor; the Preview below still reads the rows through hub(). */

/* ── Preview ──────────────────────────────────────────────────────────────
   The real page in a device frame, plus a safety check over the live app rows.
   A drawing of the modal would go stale the moment anything changed, and a
   checklist that only ever says "pass" is decoration — every row below is a
   condition that has actually broken this page. */
async function showPreview(){
  $('wsKicker').textContent='PUBLIC WEBSITE';
  $('wsTitle').textContent='Preview';
  $('wsBody').innerHTML='<p class="wz-muted">Loading&hellip;</p>';
  open();

  const j = await hub({operation:'apps'});
  const rows = j.rows || [];
  const live = rows.filter(r=>Number(r.is_active)===1 && r.status==='active');
  const shown = rows.filter(r=>Number(r.is_active)===1 && r.status!=='coming_soon');

  // Each check returns [ok, headline, detail]. 'warn' is a third state: not
  // broken, but worth an operator's eye before release.
  const noDest   = live.filter(r=>!String(r.bot_username||'').trim());
  const longTags = shown.filter(r=>String(r.tagline||'').length>60);
  const noLogo   = shown.filter(r=>!String(r.logo_url||'').trim());
  const rec      = rows.filter(r=>Number(r.is_recommended)===1);
  const maint    = shown.filter(r=>r.status==='maintenance');

  const checks = [
    [live.length>0 ? 'ok':'bad', 'At least one app is openable',
      live.length ? `${live.length} live` : 'Nothing on the page can be opened'],
    [noDest.length===0 ? 'ok':'bad', 'Every live app has a destination',
      noDest.length ? `${noDest.map(r=>r.name).join(', ')} has no bot username` : 'All live apps link somewhere'],
    [noLogo.length===0 ? 'ok':'warn', 'Every visible app has a logo',
      noLogo.length ? `${noLogo.map(r=>r.name).join(', ')} has none` : `${shown.length} with artwork`],
    [longTags.length===0 ? 'ok':'warn', 'Taglines fit their card',
      longTags.length ? `${longTags.length} over 60 characters` : 'All within 60 characters'],
    [rec.length<=1 ? 'ok':'bad', 'At most one recommended app',
      rec.length===1 ? `${rec[0].name}` : (rec.length===0 ? 'None set — the chooser picks the first' : `${rec.length} set`)],
    [maint.length===0 ? 'ok':'warn', 'Nothing is in maintenance',
      maint.length ? `${maint.map(r=>r.name).join(', ')} — card blocked and the app shows its Maintenance screen` : 'All visible apps open normally'],
  ];

  const ico = s => s==='ok' ? '<span style="color:var(--green,#43d69e)">&#10003;</span>'
              : s==='warn' ? '<span style="color:var(--gold,#f5b942)">!</span>'
              : '<span style="color:var(--danger,#f97066)">&times;</span>';

  $('wsBody').innerHTML=`
    <div class="ws-preview-grid">
      <div>
        <div class="section-title"><div><h3>Phone</h3>
          <p class="wz-muted">Live, not a screenshot. Press <b>Apps</b> inside it to open the Waiz apps modal.</p></div></div>
        <div class="ws-device"><iframe src="../" title="Waiz Earn, phone preview" loading="lazy"></iframe></div>
      </div>

      <div class="panel">
        <div class="section-title"><div><h3>Layout safety check</h3></div>
          <span class="badge">${shown.length} shown &middot; ${live.length} openable</span></div>
        <div class="ws-checks">
          ${checks.map(c=>`<div class="ws-check">
            <span class="ws-check-ico">${ico(c[0])}</span>
            <span><b>${esc(c[1])}</b><small>${esc(c[2])}</small></span>
          </div>`).join('')}
        </div>

        <div class="section-title" style="margin-top:16px"><div><h3>Widths</h3>
          <p class="wz-muted">Reload the frame at a size to check nothing scrolls sideways.</p></div></div>
        <div class="ws-widths">
          ${[['360','Small phone'],['390','Phone'],['430','Large phone'],['768','Tablet'],['1280','Desktop']]
            .map(w=>`<button type="button" class="button" data-w="${w[0]}">${w[1]} &middot; ${w[0]}</button>`).join('')}
        </div>
        <p class="wz-muted" id="wsWidthNote" style="text-transform:none;letter-spacing:0;margin-top:8px">
          Showing 390&nbsp;px.
        </p>
        <div class="hfc-card-flags" style="margin-top:12px">
          <a class="button primary" href="../" target="_blank" rel="noopener">Open the real site</a>
        </div>
      </div>
    </div>`;

  const frame = () => $('wsBody').querySelector('.ws-device iframe');
  $('wsBody').querySelectorAll('[data-w]').forEach(b=>b.onclick=()=>{
    const w = Number(b.dataset.w);
    const dev = $('wsBody').querySelector('.ws-device');
    dev.style.width = w + 'px';
    // Scale the frame down when it is wider than the column, so a desktop
    // width can be inspected without the dashboard itself scrolling sideways.
    const room = dev.parentElement.clientWidth;
    const scale = w > room ? (room / w) : 1;
    const f = frame();
    f.style.width = w + 'px';
    f.style.transform = scale < 1 ? `scale(${scale.toFixed(3)})` : 'none';
    f.style.transformOrigin = 'top left';
    dev.style.width = Math.round(w * scale) + 'px';
    dev.style.height = Math.round(780 * scale) + 'px';
    $('wsWidthNote').textContent = scale < 1
      ? `Showing ${w} px, scaled to ${Math.round(scale*100)}% to fit.`
      : `Showing ${w} px.`;
  });
}
load();
})();
</script>

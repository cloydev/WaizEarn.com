<?php
/**
 * Waiz Prism — the @waizearn_bot launcher, managed from Company.
 *
 * Seven doors, one modal each. Every list keeps its rows in a JS Map keyed by
 * id and never in an HTML attribute: serialising a row into `data-x='{...}'`
 * breaks the moment a label contains an apostrophe, which silently killed the
 * Edit buttons on the ticker and the action buttons.
 *
 * Listeners are bound inside the element being rendered, never on `document`,
 * so re-opening a modal cannot accumulate duplicates.
 */
require_once dirname(__DIR__, 3) . '/app/bootstrap.php';
require_once dirname(__DIR__, 3) . '/waiz-locale.php';
// The hub's bot (2026-12-19): @waizearn_bot, or @ChooseWaizEarn_Bot once moved in the "Hub bot" door (shared/hub-bot.php).
require_once dirname(__DIR__, 3) . '/shared/hub-bot.php';
$whHubBotNow = waizHubUsername();
$whHubMoved = waizHubMoved();

$whReady = true;
$whCounts = ['apps' => 0, 'buttons' => 0, 'ticker' => 0, 'earners' => 0, 'launches' => 0];
try {
    whEnsureSchema();
    $db = whDb();
    $whCounts['apps']     = (int) $db->query('SELECT COUNT(*) FROM wh_apps WHERE is_active = 1')->fetchColumn();
    $whCounts['buttons']  = (int) $db->query('SELECT COUNT(*) FROM wh_action_buttons WHERE is_active = 1')->fetchColumn();
    $whCounts['ticker']   = (int) $db->query('SELECT COUNT(*) FROM wh_ticker_lines WHERE is_active = 1')->fetchColumn();
    $whCounts['earners']  = (int) $db->query('SELECT COUNT(*) FROM wh_earners WHERE is_visible = 1')->fetchColumn();
    $whCounts['launches'] = (int) $db->query('SELECT COUNT(*) FROM wh_launch_log')->fetchColumn();
} catch (Throwable $e) {
    $whReady = false;
    error_log('Waiz hub page: ' . $e->getMessage());
}
$whFxAge = $whReady ? whFxAgeHours() : -1;
/* The card previews link the real stylesheets, which are cached for 30 days. Each
   link carries the file's own version, exactly as the pages do: without it a browser
   kept the stylesheet from before a design existed, and every picker looked broken. */
$whAssetV = [];
/* 2026-11-04: the main index no longer uses these card designs (Crystal Odyssey chooser), so only the hub sheets are previewed. */
foreach (['app/assets/css/tokens.css', 'app/assets/css/stage.css'] as $whRel) {
    $whPath = dirname(__DIR__, 3) . '/' . $whRel;
    $whAssetV[$whRel] = is_file($whPath) ? (string) filemtime($whPath) : '0';
}
$whCardRev = function_exists('whCardDesignRevision') ? whCardDesignRevision() : 2;

$whDoors = [
    ['id'=>'whOverview','ico'=>'◈','name'=>'Overview','blurb'=>'Launches per app, earners and rate age.','count'=>number_format($whCounts['launches']),'kicker'=>'HUB','title'=>'Overview'],
    ['id'=>'whBot','ico'=>'🤖','name'=>'Hub bot','blurb'=>$whHubMoved?'The hub opens on @'.$whHubBotNow.'.':'Move the hub to @'.WAIZ_HUB_BOT_USERNAME.': token, checks, move.','count'=>$whHubMoved?'Moved':'Set up','kicker'=>'TELEGRAM','title'=>'Hub bot'],
    ['id'=>'whApps','ico'=>'💎','name'=>'Apps','blurb'=>'The cards on the stage and where they launch.','count'=>number_format($whCounts['apps']),'kicker'=>'STAGE','title'=>'Applications'],
    ['id'=>'whEarners','ico'=>'🏆','name'=>'Earners','blurb'=>'The rail, and the per-app ledger behind it.','count'=>number_format($whCounts['earners']),'kicker'=>'RAIL','title'=>'Earners'],
    ['id'=>'whTicker','ico'=>'◇','name'=>'Ticker','blurb'=>'Floating lines with live currency tokens.','count'=>number_format($whCounts['ticker']),'kicker'=>'PROMO','title'=>'Ticker lines'],
    ['id'=>'whButtons','ico'=>'✈','name'=>'Buttons','blurb'=>'At most two reach the screen.','count'=>number_format($whCounts['buttons']),'kicker'=>'ACTIONS','title'=>'Action buttons'],
    ['id'=>'whSettings','ico'=>'⚙','name'=>'Settings','blurb'=>'Conversion rates, rail label, currency.','count'=>'Open','kicker'=>'ECONOMY','title'=>'Hub settings'],
    ['id'=>'whDesign','ico'=>'🪐','name'=>'Orbit design','blurb'=>'The hub\'s look: heading, first app, card subtitles, effects, dock links.','count'=>'Open','kicker'=>'DESIGN','title'=>'Orbit Command design'],
    ['id'=>'whPreview','ico'=>'📱','name'=>'Preview','blurb'=>'The real app, with a layout safety check.','count'=>'Open','kicker'=>'DEVICE','title'=>'Live preview'],
];
?>
<div class="module-head"><div><span class="hero-kicker">ORBIT COMMAND</span><h2>Mini App Hub</h2><p>The @<?= htmlspecialchars($whHubBotNow, ENT_QUOTES) ?> launcher: its apps, earners, ticker, buttons and design.</p></div>
<span class="badge <?= $whReady ? 'safe' : 'warn' ?>"><?= $whReady ? $whCounts['apps'] . ' APPS LIVE' : 'SETUP' ?></span></div>

<?php if (!$whReady): ?>
<div class="panel empty"><b>Hub tables unavailable</b>The hub could not reach its database. Check the connection and reload.</div>
<?php else: ?>

<?php if ($whFxAge > 48): ?>
<div class="notice warn">Exchange rates are <?= (int) $whFxAge ?> hours old. Non-peso visitors are seeing stale conversions — refresh them in Settings.</div>
<?php endif ?>

<div class="kr-grid">
  <?php foreach ($whDoors as $d): ?>
  <button type="button" class="kr-card" data-wh-open="<?= $d['id'] ?>">
    <span class="kr-card-ico"><?= $d['ico'] ?></span>
    <span class="kr-card-copy"><b><?= $d['name'] ?></b><small><?= $d['blurb'] ?></small></span>
    <i><?= $d['count'] ?></i></button>
  <?php endforeach ?>
</div>

<?php foreach ($whDoors as $d): ?>
<div class="dash-modal kr-modal" id="<?= $d['id'] ?>" aria-hidden="true"><div class="modal-backdrop" data-wh-close></div>
<section class="modal-dialog wide" role="dialog" aria-modal="true">
  <header><div><span><?= $d['kicker'] ?></span><h3><?= $d['title'] ?></h3></div>
  <button type="button" class="icon-button" data-wh-close aria-label="Close">×</button></header>
  <div class="kr-modal-body" id="<?= $d['id'] ?>Body"><div class="wh-skeleton"><i></i><i></i><i></i></div></div>
</section></div>
<?php endforeach ?>

<script>
(()=>{
const CSRF=<?= json_encode(dashCsrfToken()) ?>;
const HUB=<?= json_encode(rtrim(WH_BASE_PATH,'/')) ?>;
/* The public site's root (HUB is its /app folder): the chooser preview loads the
   public page's own stylesheets from here. */
const SITE=<?= json_encode(rtrim(str_replace('\\','/',dirname(rtrim(WH_BASE_PATH,'/'))),'/')) ?>;
const HUB_LANGS=<?= json_encode(array_map(static fn($r) => $r['label'], waizLanguageTable()), JSON_UNESCAPED_UNICODE) ?>;
const ICONS=<?= json_encode(array_combine(whIconKeys(), array_map('whIconSprite', whIconKeys()))) ?>;
/* Card design and stage layout options — the same list the API validates against. */
const CARD=<?= json_encode(whCardOptions(), JSON_UNESCAPED_UNICODE) ?>;
const CARD_LAYOUT=<?= json_encode(whCardLayoutOptions(), JSON_UNESCAPED_UNICODE) ?>;
let LAYOUT=<?= json_encode(whCardLayout()) ?>;
/* Stylesheet versions for the previews, and the design revision both stylesheets declare. */
const ASSET_V=<?= json_encode($whAssetV) ?>;
const CARD_REV=<?= (int) $whCardRev ?>;
const hubCss=f=>`${HUB}/assets/css/${f}?v=${ASSET_V['app/assets/css/'+f]||0}`;
const siteCss=f=>`${SITE}/assets/waiz/css/${f}?v=${ASSET_V['assets/waiz/css/'+f]||0}`;
const DESIGN_KEYS=Object.keys(CARD);
const designOf=r=>Object.fromEntries(DESIGN_KEYS.map(k=>[k,(r&&CARD[k].options[r[k]])?r[k]:CARD[k].default]));
const designClasses=d=>`effect-${d.card_effect} style-${d.card_style} size-${d.card_size} enter-${d.entrance_anim} hover-${d.hover_effect} badge-${d.badge_style}`;
const layoutAttrs=(l,chooser)=>`data-layout="${esc(chooser?l.chooser_layout:l.card_layout)}" data-gap="${esc(l.card_gap)}" data-radius="${esc(l.card_radius)}" data-motion="${esc(l.card_motion)}" data-speed="${esc(l.card_speed)}"`;
const optLabel=(field,v)=>((CARD[field]||CARD_LAYOUT[field])?.options?.[v]||[v])[0];
const optSelect=(id,field,value,src)=>{const o=(src||CARD)[field];
  return `<select id="${id}" data-field="${field}">${Object.entries(o.options).map(([v,[label]])=>`<option value="${esc(v)}"${value===v?' selected':''}>${esc(label)}</option>`).join('')}</select>`;};
/* One-tap designs. Each sets all six fields; the operator can still adjust any of them. */
const PRESETS=[
  {name:'Classic glass',d:{card_style:'glass',card_effect:'none',card_size:'standard',entrance_anim:'rise',hover_effect:'lift',badge_style:'pill'}},
  {name:'Neon night',d:{card_style:'neon',card_effect:'neon',card_size:'standard',entrance_anim:'zoom',hover_effect:'glow',badge_style:'glow'}},
  {name:'Holo premium',d:{card_style:'gradient',card_effect:'holo',card_size:'large',entrance_anim:'flip',hover_effect:'tilt',badge_style:'ribbon'}},
  {name:'Aurora spotlight',d:{card_style:'glass',card_effect:'aurora',card_size:'wide',entrance_anim:'slide',hover_effect:'tilt',badge_style:'corner'}},
  {name:'Minimal clean',d:{card_style:'minimal',card_effect:'none',card_size:'compact',entrance_anim:'fade',hover_effect:'scale',badge_style:'pill'}},
  {name:'Celebration',d:{card_style:'gradient',card_effect:'rainbow',card_size:'standard',entrance_anim:'bounce',hover_effect:'scale',badge_style:'glow'}},
];

const $=id=>document.getElementById(id);
const esc=v=>{const d=document.createElement('div');d.textContent=String(v??'');return d.innerHTML;};
const nf=v=>Number(v||0).toLocaleString();
const peso=v=>'₱'+Number(v||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});
const manilaInput=ts=>{
  if(!Number(ts))return '';
  const p=Object.fromEntries(new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Manila',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(new Date(Number(ts)*1000)).filter(x=>x.type!=='literal').map(x=>[x.type,x.value]));
  return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
};
const post=async p=>{
  const r=await fetch('api/waizhub.php',{method:'POST',credentials:'same-origin',
    headers:{'Content-Type':'application/json'},body:JSON.stringify({...p,csrf_token:CSRF})});
  return r.json();
};

/* Rows live here, keyed by id. Nothing is ever serialised into an attribute —
   one apostrophe in a label was enough to break an Edit button. */
const STORE={apps:new Map(),buttons:new Map(),ticker:new Map(),earners:new Map()};
let APP_LIST=[],RATES={points_per_peso:1000,waizcash_per_peso:2},ICON_KEYS=[],BUILTIN={};

const open=id=>{const m=$(id);m.classList.add('open');m.setAttribute('aria-hidden','false');document.body.classList.add('modal-open');};
const closeAll=()=>{document.querySelectorAll('.kr-modal').forEach(m=>{m.classList.remove('open');m.setAttribute('aria-hidden','true');});
  document.body.classList.remove('modal-open');};
document.querySelectorAll('[data-wh-close]').forEach(b=>b.onclick=closeAll);
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&document.querySelector('.kr-modal.open'))closeAll();});

const swatch=(a,b)=>`<i class="wh-dot" style="--a:${esc(a)};--b:${esc(b||a)}"></i>`;
const skeleton='<div class="wh-skeleton"><i></i><i></i><i></i></div>';
const empty=(t,s)=>`<div class="wh-empty"><b>${esc(t)}</b><span>${esc(s)}</span></div>`;

/* One editor panel per modal, opened beneath the list it belongs to. */
function editor(host,title,body,onSave,saveLabel){
  host.innerHTML=`<div class="wh-editor">
    <header><b>${esc(title)}</b><button type="button" class="wh-x" data-cancel aria-label="Cancel">×</button></header>
    <div class="wh-editor-body">${body}</div>
    <footer><span class="form-message" data-msg></span>
      <button class="button ghost" type="button" data-cancel>Cancel</button>
      <button class="button primary" type="button" data-save>${esc(saveLabel||'Save')}</button>
    </footer></div>`;
  host.querySelectorAll('[data-cancel]').forEach(b=>b.onclick=()=>{host.innerHTML='';});
  host.querySelector('[data-save]').onclick=e=>onSave(e.currentTarget,host);
  host.scrollIntoView({behavior:'smooth',block:'nearest'});
  const first=host.querySelector('input,select,textarea');
  if(first)first.focus();
  return host;
}
const fail=(host,msg)=>{const m=host.querySelector('[data-msg]');if(m){m.textContent=msg;m.className='form-message error';}};

/* ===================================================== OVERVIEW ========= */
async function paintOverview(){
  const box=$('whOverviewBody');
  const j=await post({operation:'overview'});
  if(!j.success)throw new Error(j.message);
  const spark=s=>{
    const max=Math.max(1,...s);
    const pts=s.map((v,i)=>`${i*16},${24-(v/max)*21}`).join(' ');
    return `<svg class="wh-spark" viewBox="0 0 96 24" preserveAspectRatio="none"><polyline points="${pts}"/></svg>`;
  };
  const stale=j.fx_age_hours<0||j.fx_age_hours>48;
  box.innerHTML=`
    <div class="wh-stats">
      <div><small>Total launches</small><b>${nf(j.launches_total)}</b></div>
      <div><small>Visible earners</small><b>${nf(j.earners)}</b></div>
      <div class="${stale?'bad':''}"><small>Exchange rates</small><b>${j.fx_age_hours<0?'never':j.fx_age_hours+'h old'}</b></div>
    </div>

    <div class="modal-section-title"><span>Launches per app</span><small>Last 7 days</small></div>
    <div class="wh-list">
      ${(j.apps||[]).map(a=>`<article class="wh-item">
        <span class="wh-item-lead">${swatch(a.accent_hex)}</span>
        <span class="wh-item-copy"><b>${esc(a.name)}</b>
          <small>${nf(a.launches)} total &middot; ${nf(a.week)} this week</small></span>
        <span class="wh-item-side" style="--a:${esc(a.accent_hex)}">${spark(a.series||[0,0,0,0,0,0,0])}</span>
      </article>`).join('')||empty('No apps yet','Add one from the Apps door.')}
    </div>

    <div class="modal-section-title"><span>Recent changes</span><small>Every hub edit is recorded</small></div>
    ${(j.audit||[]).length?`<div class="wh-log">${j.audit.map(a=>`<article>
      <i></i><span><b>${esc(String(a.action).replace(/_/g,' '))}${a.target?' · '+esc(a.target):''}</b>
      <small>${esc(a.actor)} · ${esc(String(a.created_at).slice(0,16))}${a.detail?' · '+esc(a.detail):''}</small></span>
    </article>`).join('')}</div>`:empty('Nothing changed yet','Edits you make here will be listed.')}`;
}

/* ========================================================= APPS ========= */
async function paintApps(){
  const box=$('whAppsBody');
  const j=await post({operation:'apps'});
  if(!j.success)throw new Error(j.message);
  STORE.apps.clear();
  (j.rows||[]).forEach(r=>STORE.apps.set(String(r.id),r));
  BUILTIN=j.builtin_balances||{};
  const rows=j.rows||[];

  const pill=a=>{
    if(Number(a.is_active)!==1)return '<span class="wh-pill off">OFF</span>';
    if(a.status==='maintenance'){const until=Number(a.status_until||a.maintenance?.until||0);return `<span class="wh-pill warn">MAINTENANCE${until?` · <i data-hub-countdown="${until}">scheduled</i>`:''}</span>`;}
    if(a.maintenance?.scheduled)return `<span class="wh-pill" title="Scheduled maintenance">CLOSES ${new Date(Number(a.maintenance.starts_at)*1000).toLocaleString()}</span>`;
    if(a.status==='coming_soon'){const until=Number(a.status_until||0);return `<span class="wh-pill warn">COMING SOON${until?` · <i data-hub-countdown="${until}">scheduled</i>`:''}</span>`;}
    return '<span class="wh-pill live">LIVE</span>';
  };
  /* A live app whose members' balances are not in the members' total says so. */
  const isLive=a=>Number(a.is_active)===1&&(a.status==='active'||a.status==='maintenance');
  const balPill=a=>isLive(a)&&!a.balance_ok
    ?`<span class="wh-pill warn" title="${esc(a.balance_error||'')}">BALANCES NOT COUNTED</span>`:'';
  const balLine=a=>a.balance_ok?`balances counted (${a.balance_origin==='built-in'?'built in':'set here'})`
    :(isLive(a)?'balances NOT counted — open Edit':'balances counted once live');

  box.innerHTML=`
    <p class="wh-note">Order here is the order on the stage (unless <b>Card order</b> below says otherwise). A card set to maintenance or coming soon stays visible but cannot be opened.</p>
    <details class="wh-layout-panel" id="whLayoutPanel">
      <summary><span><b>Stage layout &amp; motion</b><small>Layout, spacing, corners and animation for every card on the hub stage. The main index uses its own chooser and follows only the card order.</small></span><em id="whLayoutSummary"></em></summary>
      <div class="wh-layout-body">
        <div class="wh-layout-form">
          <div class="form-grid two">${Object.keys(CARD_LAYOUT).map(k=>`<label>${esc(CARD_LAYOUT[k].label)}${optSelect('lay_'+k,k,LAYOUT[k],CARD_LAYOUT)}<small class="wh-opt-note" data-note-for="lay_${k}"></small></label>`).join('')}</div>
          <div class="kr-modal-foot"><span class="form-message" id="whLayoutMsg"></span>
            <button class="button ghost" type="button" id="whLayoutReset">Defaults</button>
            <button class="button primary" type="button" id="whLayoutSave">Save layout</button></div>
        </div>
        <div class="wh-layout-preview">
          <div class="modal-section-title"><span>Live stage</span><small>The real hub with these settings, before saving</small></div>
          <div class="wh-phone mini"><iframe id="whLayoutFrame" title="Stage layout preview" loading="lazy"></iframe></div>
        </div>
      </div>
    </details>
    <div class="wh-list" id="whAppRows">
      ${rows.map((a,i)=>`<article class="wh-item${Number(a.is_active)===1?'':' dim'}" data-id="${a.id}">
        <span class="wh-item-lead"><img class="wh-thumb" src="${HUB}/${esc(a.logo_url)}" alt="" onerror="this.style.visibility='hidden'"></span>
        <span class="wh-item-copy"><b>${swatch(a.accent_hex)}${esc(a.name)}${a.badge_label?` <em class="wh-badge">${esc(a.badge_label)}</em>`:''}${a.card_effect&&a.card_effect!=='none'?` <em class="wh-badge effect">${esc(a.card_effect)} effect</em>`:''}${Number(a.is_recommended||0)===1?' <em class="wh-badge featured">FEATURED FIRST</em>':''}</b>
          <small>@${esc(a.bot_username)} &middot; ${esc(a.tagline||'no tagline')} &middot; ${esc(balLine(a))}</small>
          <small class="wh-design-line">${esc(DESIGN_KEYS.map(k=>optLabel(k,designOf(a)[k])).join(' · '))}</small></span>
        <span class="wh-item-side">
          ${pill(a)}${balPill(a)}
          <span class="wh-move">
            <button class="rc-act" type="button" data-up ${i===0?'disabled':''} title="Move up">&uarr;</button>
            <button class="rc-act" type="button" data-down ${i===rows.length-1?'disabled':''} title="Move down">&darr;</button>
          </span>
          <button class="rc-act" type="button" data-edit>Edit</button>
          <button class="rc-act no" type="button" data-del>Delete</button>
        </span>
      </article>`).join('')||empty('No apps yet','Add the first one below.')}
    </div>
    <div class="kr-modal-foot"><button class="button primary" type="button" id="whAppNew">Add an app</button></div>
    <div id="whAppEditor"></div>`;

  box.querySelectorAll('#whAppRows .wh-item').forEach(el=>{
    const id=el.dataset.id, a=STORE.apps.get(id);
    el.querySelector('[data-edit]').onclick=()=>appEditor(a);
    el.querySelector('[data-up]').onclick=()=>moveApp(id,-1);
    el.querySelector('[data-down]').onclick=()=>moveApp(id,1);
    el.querySelector('[data-del]').onclick=ev=>WaizUX.run({
      trigger:ev.currentTarget,scope:el,label:'Removing',done:'App removed',fail:'Could not remove it',
      confirm:{tone:'danger',icon:'trash',kicker:'REMOVE APP',title:`Delete ${a.name} from the hub?`,
        message:'The card disappears from the stage and every ledger row naming it is removed. The app itself is untouched.',
        confirmText:'Delete from hub'},
      task:async()=>{const r=await post({operation:'delete_app',id:Number(id)});
        if(!r.success)throw new Error(r.message||'Failed.'); await paintApps(); return r;},
    });
  });
  $('whAppNew').onclick=()=>appEditor(null);
  bindLayoutPanel(j);
  const paintTimes=()=>box.querySelectorAll('[data-hub-countdown]').forEach(el=>{const n=Math.max(0,Math.floor(Number(el.dataset.hubCountdown)-Date.now()/1000));const h=Math.floor(n/3600),m=Math.floor(n%3600/60),s=n%60;el.textContent=n?(h?`${h}h ${m}m`:`${m}m ${s}s`):'reopening';});
  paintTimes();const timer=setInterval(()=>{if(!document.body.contains(box)){clearInterval(timer);return;}paintTimes();},1000);
}

/* Stage layout & motion: seven stage-wide settings, previewed in the real hub
   (preview mode accepts unsaved layout values) and saved through save_settings. */
function bindLayoutPanel(j){
  if(j&&j.card_layout)LAYOUT=j.card_layout;
  const panel=$('whLayoutPanel');if(!panel)return;
  const keys=Object.keys(CARD_LAYOUT);
  const current=()=>Object.fromEntries(keys.map(k=>[k,$('lay_'+k).value]));
  const notes=()=>keys.forEach(k=>{const n=panel.querySelector(`[data-note-for="lay_${k}"]`);
    if(n)n.textContent=(CARD_LAYOUT[k].options[$('lay_'+k).value]||['',''])[1];});
  const summary=()=>{const c=current();
    $('whLayoutSummary').textContent=`${optLabel('card_layout',c.card_layout)} · ${optLabel('card_sort',c.card_sort)} · motion ${optLabel('card_motion',c.card_motion).toLowerCase()}`;};
  let t=0;
  const frame=()=>{clearTimeout(t);t=setTimeout(()=>{const f=$('whLayoutFrame');if(!f||!panel.open)return;
    const q=new URLSearchParams({preview:'1',demo:'1',...current()});f.src=`${HUB}/index.php?${q}`;},260);};
  panel.addEventListener('change',e=>{if(!e.target.id?.startsWith('lay_'))return;
    LAYOUT={...LAYOUT,...current()};notes();summary();frame();});
  panel.addEventListener('toggle',()=>{if(panel.open)frame();});
  $('whLayoutReset').onclick=()=>{keys.forEach(k=>{$('lay_'+k).value=CARD_LAYOUT[k].default;});LAYOUT={...LAYOUT,...current()};notes();summary();frame();};
  $('whLayoutSave').onclick=e=>WaizUX.run({
    trigger:e.currentTarget,scope:panel,label:'Saving',done:'Layout saved',fail:'Could not save the layout',
    task:async()=>{const r=await post({operation:'save_settings',...current()});
      if(!r.success)throw new Error(r.message||'Failed.');
      LAYOUT={...LAYOUT,...current()};$('whLayoutMsg').textContent='Saved — the hub stage uses this layout; the main index follows the card order.';return r;},
  });
  notes();summary();
}

async function moveApp(id,dir){
  const order=[...STORE.apps.values()].sort((a,b)=>a.sort_order-b.sort_order).map(a=>Number(a.id));
  const i=order.indexOf(Number(id)), j=i+dir;
  if(i<0||j<0||j>=order.length)return;
  [order[i],order[j]]=[order[j],order[i]];
  const r=await post({operation:'reorder_apps',order});
  if(!r.success){WaizUX.alert({tone:'warn',icon:'alert',kicker:'NOT MOVED',title:'That order was not saved',message:r.message||'Try again.'});return;}
  await paintApps();
}

function appEditor(a){
  const host=$('whAppEditor');
  /* Members' balances: the saved source, or blank to use the built-in one. */
  let bal={};
  try{bal=a?.balance_source?JSON.parse(a.balance_source)||{}:{};}catch(e){bal={};}
  const built=BUILTIN[a?.slug||'']||null;
  const skipText=src=>Object.entries(src?.exclude||{}).map(([c,v])=>`${c} = ${(v||[]).join(', ')}`).join('; ');
  const body=`<div class="wh-split">
    <div class="wh-form">
      <div class="form-grid two">
        <label>Name <i class="req">required</i><input id="apName" maxlength="60" value="${esc(a?.name||'')}" placeholder="Learnify"></label>
        <label>Slug <i class="req">required</i><input id="apSlug" maxlength="40" value="${esc(a?.slug||'')}" placeholder="learnify"></label>
        <label>Bot username<input id="apBot" maxlength="64" value="${esc(a?.bot_username||'')}" placeholder="learnifyapp_bot"></label>
        <label>startapp payload<input id="apStart" maxlength="64" value="${esc(a?.startapp||'hub')}"></label>
        <label class="wz-switch"><input type="checkbox" id="apStartEnabled"${!a||Number(a.startapp_enabled)!==0?' checked':''}><i></i>
          <span><b>Use startapp payload</b><small>On launches the Mini App directly. Off opens the bot chat so the user must press Start.</small></span></label>
        <label>Mini App short name <small class="wh-hint">t.me/bot/<b>name</b> opens the app itself; blank opens the bot chat</small>
          <input id="apShort" maxlength="32" value="${esc(a?.app_short_name||'')}" placeholder="waizapp"></label>
        <label>Tagline <small class="wh-hint">one short sentence, max 60</small><input id="apTag" maxlength="60" value="${esc(a?.tagline||'')}" placeholder="Learn &amp; Earn"></label>
        <label>Badge <small class="wh-hint">blank hides it</small><input id="apBadge" maxlength="14" value="${esc(a?.badge_label||'')}" placeholder="NEW"></label>

        <label>Languages <small class="wh-hint">comma-separated supported languages</small>
          <input id="apLanguages" maxlength="255" value="${esc(a?.supported_languages||'english')}" list="whLanguageList"></label>
        <label>Availability <small class="wh-hint">regions served by this app</small>
          <input id="apRegions" maxlength="255" value="${esc(a?.availability_regions||'Global')}" placeholder="Global"></label>
        <label>Points per ₱1<input id="apPointsRate" type="number" min="0.0001" step="0.0001" value="${esc(a?.points_per_peso||1000)}"></label>
        <label>Cash units per ₱1<input id="apCashRate" type="number" min="0.0001" step="0.0001" value="${esc(a?.cash_per_peso||2)}"></label>
      </div>

      <div class="modal-section-title"><span>Card design</span><small>Style, size, animation and effects — both previews follow every change</small></div>
      <div class="wh-presets" role="group" aria-label="Quick designs">
        ${PRESETS.map((p,i)=>`<button type="button" class="wh-preset" data-preset="${i}">${esc(p.name)}</button>`).join('')}
        <button type="button" class="wh-preset ghost" id="apReplay" title="Play the entrance animation again">↻ Replay entrance</button>
      </div>
      <div class="form-grid two wh-design-grid">
        ${[['apStyle','card_style'],['apSize','card_size'],['apEffect','card_effect'],['apEnter','entrance_anim'],['apHover','hover_effect'],['apBadgeStyle','badge_style']]
          .map(([id,f])=>`<label>${esc(CARD[f].label)}${optSelect(id,f,designOf(a)[f])}<small class="wh-opt-note" data-note-for="${id}"></small></label>`).join('')}
      </div>

      <div class="modal-section-title"><span>Members' balances</span><small>Added into “paid out to members so far”</small></div>
      <p class="wh-note" id="apBalNote"></p>
      <div class="form-grid two">
        <label>Database<select id="apBalDb">
          <option value="own"${(bal.db||built?.db||'own')!=='main'?' selected':''}>Its own database</option>
          <option value="main"${(bal.db||built?.db)==='main'?' selected':''}>The platform database</option>
        </select></label>
        <label>Users table<input id="apBalTable" maxlength="64" value="${esc(bal.table||'')}" placeholder="${esc(built?.table||'e.g. nx_users')}"></label>
        <label>Points balance column<input id="apBalPoints" maxlength="64" value="${esc(bal.points||'')}" placeholder="${esc(built?.points||'e.g. points')}"></label>
        <label>Cash balance column <small class="wh-hint">optional</small><input id="apBalCash" maxlength="64" value="${esc(bal.cash||'')}" placeholder="${esc(built?built.cash||'none':'e.g. cash_balance')}"></label>
        <label>Telegram ID column <small class="wh-hint">optional</small><input id="apBalTg" maxlength="64" value="${esc(bal.telegram||'')}" placeholder="${esc(built?.telegram||'e.g. telegram_id')}"></label>
        <label>Staff flag column <small class="wh-hint">optional · 1 never counts</small><input id="apBalStaff" maxlength="64" value="${esc(bal.staff||'')}" placeholder="${esc(built?built.staff||'none':'e.g. is_admin')}"></label>
      </div>
      <label>Skip rows where <small class="wh-hint">optional · column = values, another rule after ;</small>
        <input id="apBalSkip" maxlength="400" value="${esc(skipText(bal))}" placeholder="${esc(skipText(built)||'status = banned, suspended')}"></label>
      <div style="display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-top:8px">
        <button type="button" class="rc-act" id="apBalTest">Test these balances</button>
        <span class="form-message" id="apBalOut"></span>
      </div>

      <div class="modal-section-title"><span>Logo</span><small>PNG or WebP keeps transparency</small></div>
      <div class="wh-logo">
        <img id="apLogoImg" src="${HUB}/${esc(a?.logo_url||'assets/img/apps/prism.svg')}" alt="" onerror="this.style.visibility='hidden'">
        <div><input id="apLogo" maxlength="255" value="${esc(a?.logo_url||'assets/img/apps/prism.svg')}">
          <button type="button" class="rc-act" id="apPick">Upload an image</button>
          <input type="file" id="apFile" accept="image/png,image/webp,image/avif,image/jpeg" hidden></div>
      </div>

      <div class="modal-section-title"><span>Appearance &amp; status</span><small>The accent tints the whole card</small></div>
      <div class="form-grid two">
        <label>Accent<span class="wh-accent"><input id="apAccent" type="color" value="${esc(a?.accent_hex||'#7B4DFF')}"><input id="apHex" maxlength="7" value="${esc(a?.accent_hex||'#7B4DFF')}"></span></label>
        <label>Status<select id="apStatus">
          <option value="active"${(a?.status||'active')==='active'?' selected':''}>Active — opens normally</option>
          <option value="maintenance"${a?.status==='maintenance'?' selected':''}>Maintenance — visible, cannot open</option>
          <option value="coming_soon"${a?.status==='coming_soon'?' selected':''}>Coming soon — visible, cannot open</option>
        </select></label>
        <label id="apStatusUntilWrap">Open automatically <small class="wh-hint">optional · Asia/Manila time</small>
          <input id="apStatusUntil" type="datetime-local" value="${esc(manilaInput(a?.status_until||a?.maintenance?.until||0))}"></label>
      </div>
      <label class="wz-switch"><input type="checkbox" id="apActive"${!a||Number(a.is_active)===1?' checked':''}><i></i>
        <span><b>Show on the stage</b><small>Turn off to hide the card entirely</small></span></label>
      <label class="wz-switch"><input type="checkbox" id="apFeatured"${Number(a?.is_recommended||0)===1?' checked':''}><i></i>
        <span><b>Feature first on main index</b><small>Puts this app first, so the main index opens with it selected; the Badge field adds a small label to its card</small></span></label>
      <datalist id="whLanguageList">${Object.entries(HUB_LANGS).map(([key,label])=>`<option value="${esc(key)}">${esc(label)}</option>`).join('')}</datalist>
    </div>

    <div class="wh-preview-col" id="apPreview">
      <p class="wh-note wh-design-health" id="apDesignHealth" hidden></p>
      <div class="modal-section-title"><span>Mini App Hub preview</span><small>The stage, with this card live</small></div>
      <div class="wh-card-preview wh-frame-wrap"><iframe class="wh-frame" id="apPrevHub" title="Mini App Hub stage preview" loading="eager"></iframe></div>
      <p class="wh-note wh-frame-note" id="apPrevHubNote"></p>
      <div class="modal-section-title"><span>Main index</span><small>The public app chooser</small></div>
      <p class="wh-note">Since 4 November 2026 the main index uses the Crystal Odyssey chooser with its own artwork, so the card designs above apply to the hub stage only. On the main index, <b>Show on the stage</b>, status, order, <b>Feature first</b> and the <b>Badge</b> label still apply.</p>
      <p class="wh-note wh-live-links">Saved designs: <a href="${HUB}/index.php?preview=1&amp;demo=1" target="_blank" rel="noopener">open the hub stage ↗</a> · <a href="${SITE}/" target="_blank" rel="noopener">open the main index ↗</a></p>
    </div>
  </div>`;

  editor(host,a?`Edit ${a.name}`:'New app',body,(btn,h)=>WaizUX.run({
    trigger:btn,scope:h,label:'Saving',done:'App saved',fail:'Could not save that app',
    task:async()=>{
      const r=await post({operation:'save_app',id:a?.id||0,
        name:$('apName').value,slug:$('apSlug').value,bot_username:$('apBot').value,
        startapp:$('apStart').value,startapp_enabled:$('apStartEnabled').checked?1:0,
        app_short_name:$('apShort').value,tagline:$('apTag').value,badge_label:$('apBadge').value,
        card_effect:$('apEffect').value,card_style:$('apStyle').value,card_size:$('apSize').value,
        entrance_anim:$('apEnter').value,hover_effect:$('apHover').value,badge_style:$('apBadgeStyle').value,
        is_recommended:$('apFeatured').checked?1:0,
        supported_languages:$('apLanguages').value,availability_regions:$('apRegions').value,
        points_per_peso:$('apPointsRate').value,cash_per_peso:$('apCashRate').value,
        balance_source:balanceSource(),
        logo_url:$('apLogo').value,accent_hex:$('apHex').value,status:$('apStatus').value,
        status_until:$('apStatusUntil').value,
        sort_order:a?.sort_order||STORE.apps.size+1,is_active:$('apActive').checked?1:0});
      if(!r.success){fail(h,r.message||'Failed.');throw new Error(r.message||'Failed.');}
      await paintApps(); return r;},
  }),a?'Save changes':'Add app');

  /* Two live previews, each drawn with the REAL stylesheets and markup of the
     page it previews — app/index.php's stage card and the public index's
     "choose an app" row (includes/waiz/partials/dialogs.php) — so a badge, an
     effect, an accent or a status reads here exactly as members will see it.
     The other apps are drawn from their saved rows, so position is real too. */
  const logoSrc=v=>{v=String(v||'');return /^(https?:)?\//.test(v)?v:HUB+'/'+v;};
  const langs=v=>String(v||'').split(',').map(s=>s.trim()).filter(Boolean);
  const fromRow=r=>({id:String(r.id),name:r.name||r.slug,tagline:r.tagline||'',badge:r.badge_label||'',
    effect:r.card_effect||'none',design:designOf(r),accent:r.accent_hex||'#7B4DFF',logo:r.logo_url||'',status:r.status||'active',
    active:Number(r.is_active)===1,featured:Number(r.is_recommended||0)===1,bot:r.bot_username||'',
    regions:r.availability_regions||'Global',languages:langs(r.supported_languages||'english'),sort:Number(r.sort_order||0),until:Number(r.status_until||0)});
  const fromForm=()=>({id:String(a?.id||'new'),name:$('apName').value.trim()||'App name',tagline:$('apTag').value.trim(),
    badge:$('apBadge').value.trim(),effect:$('apEffect').value,
    design:designOf({card_effect:$('apEffect').value,card_style:$('apStyle').value,card_size:$('apSize').value,
      entrance_anim:$('apEnter').value,hover_effect:$('apHover').value,badge_style:$('apBadgeStyle').value}),
    accent:/^#[0-9a-f]{6}$/i.test($('apHex').value)?$('apHex').value:'#7B4DFF',logo:$('apLogo').value.trim(),
    status:$('apStatus').value,active:$('apActive').checked,featured:$('apFeatured').checked,
    bot:$('apBot').value.trim(),regions:$('apRegions').value.trim()||'Global',languages:langs($('apLanguages').value),
    until:$('apStatusUntil').value?Math.floor(new Date($('apStatusUntil').value+'+08:00').getTime()/1000):0,
    sort:Number(a?.sort_order||STORE.apps.size+1),editing:true});
  const lineup=()=>{
    const me=fromForm();
    const list=[...STORE.apps.values()].filter(r=>!a||String(r.id)!==String(a.id)).map(fromRow);
    list.push(me);list.sort((x,y)=>x.sort-y.sort);
    return {me,list};
  };
  const mount=(id,sheets,style)=>new Promise(res=>{
    const f=$(id);if(!f){res();return;}
    f.addEventListener('load',()=>res(),{once:true});
    f.srcdoc=`<!doctype html><html lang="en" data-theme="dark" data-preview-motion><head><meta charset="utf-8">
      <meta name="viewport" content="width=device-width,initial-scale=1">
      ${sheets.map(h=>`<link rel="stylesheet" href="${esc(h)}">`).join('')}
      <style>html,body{min-height:0!important;height:auto!important;margin:0}${style}</style></head>
      <body><div id="pv"></div></body></html>`;
  });
  /* Each preview is laid out at a real phone width (390 px, where members see
     it) and scaled down to the column, so a narrow editor never re-wraps a card
     into a shape no member will ever see. */
  const PHONE=390;
  const fit=(id,max)=>{
    const f=$(id),d=f?.contentDocument,pv=d?.getElementById('pv');if(!pv)return;
    const wrap=f.parentElement,scale=Math.min(1,(wrap.clientWidth||PHONE)/PHONE);
    f.style.width=PHONE+'px';f.style.transformOrigin='0 0';f.style.transform=`scale(${scale})`;
    const se=d.scrollingElement;
    const full=Math.ceil(pv.getBoundingClientRect().bottom+se.scrollTop+parseFloat(d.defaultView.getComputedStyle(d.body).paddingBottom||0))+6;
    const h=Math.min(max,Math.max(90,full));
    f.style.height=h+'px';wrap.style.height=Math.ceil(h*scale)+'px';
    const mine=d.querySelector('.is-editing');
    if(mine&&full>max)se.scrollTop=Math.max(0,mine.getBoundingClientRect().top+se.scrollTop-24);
  };
  const ready=Promise.all([
    mount('apPrevHub',[hubCss('tokens.css'),hubCss('stage.css')],
      `body{padding:14px 12px 16px;color:var(--paper);font-family:var(--font-ui);
        background:radial-gradient(120% 80% at 50% 0%,rgba(123,77,255,.24),transparent 62%),var(--ink-900)}
      .app-card{animation:cardFloat 5.4s ease-in-out calc(var(--index,0) * -.9s) infinite;cursor:default}
      .app-card::after{display:none}
      #pv.replay .app-card{animation:cardIn .48s cubic-bezier(.22,.8,.22,1) calc(120ms + var(--index,0) * 65ms) backwards}
      #pv.replay .app-card.enter-fade{animation-name:cardFade}
      #pv.replay .app-card.enter-zoom{animation-name:cardZoom}
      #pv.replay .app-card.enter-slide{animation-name:cardSlide}
      #pv.replay .app-card.enter-flip{animation-name:cardFlip}
      #pv.replay .app-card.enter-bounce{animation-name:cardBounce}
      #pv.replay .app-card.enter-none{animation:none}
      .app-card.is-editing{outline:1.5px dashed color-mix(in srgb,var(--a1) 70%,#fff);outline-offset:3px}
      .app-card.is-hidden{opacity:.38}
      #pv{position:relative;z-index:1}`),
    mount('apPrevSite',[siteCss('tokens.css'),siteCss('base.css'),siteCss('components.css'),siteCss('index.css')],
      `body{padding:14px 12px 16px;background:var(--bg-elev)}
      .chooser-row{cursor:default}
      #pv.replay .chooser-row.enter-rise{animation:crRise .42s cubic-bezier(.22,.8,.22,1) calc(var(--i,0) * 55ms) backwards}
      #pv.replay .chooser-row.enter-fade{animation:crFade .42s ease calc(var(--i,0) * 55ms) backwards}
      #pv.replay .chooser-row.enter-zoom{animation:crZoom .42s cubic-bezier(.22,.8,.22,1) calc(var(--i,0) * 55ms) backwards}
      #pv.replay .chooser-row.enter-slide{animation:crSlide .45s cubic-bezier(.22,.8,.22,1) calc(var(--i,0) * 55ms) backwards}
      #pv.replay .chooser-row.enter-flip{animation:crFlip .5s cubic-bezier(.22,.8,.22,1) calc(var(--i,0) * 55ms) backwards}
      #pv.replay .chooser-row.enter-bounce{animation:crBounce .6s cubic-bezier(.22,.8,.22,1) calc(var(--i,0) * 55ms) backwards}
      .chooser-row.is-editing{outline:1.5px dashed color-mix(in srgb,var(--ac) 70%,#fff);outline-offset:2px}
      .chooser-label:first-child{margin-top:0}
      /* The public page's decorative body layer paints over any row that is not
         positioned; on the real page the rows sit in a top-layer <dialog>. */
      #pv{position:relative;z-index:1}`),
  ]);
  const ARROW='<svg class="ic" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h13"/><path d="m12 5 7 7-7 7"/></svg>';

  const paintHub=()=>{
    const d=$('apPrevHub')?.contentDocument,pv=d?.getElementById('pv');if(!pv)return;
    const {me,list}=lineup();
    // The stage lists every app switched on; maintenance and coming-soon cards stay visible, locked.
    const shown=list.filter(x=>x.active||x.editing);
    const card=(x,i)=>{const live=x.status==='active';
      return `<span class="app-card ${designClasses(x.design)}${live?'':' is-locked'}${x.editing?' is-editing':''}${x.active?'':' is-hidden'}"
        style="--index:${i};--a1:${esc(x.accent)};--a2:${esc(x.accent)}">
        <span class="app-fx" aria-hidden="true"></span><span class="app-logo-wrap">${x.logo
          ?`<img class="app-logo" src="${esc(logoSrc(x.logo))}" alt="" width="54" height="54" onerror="this.style.visibility='hidden'">`
          :`<span class="app-logo-fallback" aria-hidden="true">${esc(x.name.charAt(0).toUpperCase())}</span>`}</span>
        <strong class="app-name">${esc(x.name)}</strong>
        ${x.tagline?`<span class="app-type">${esc(x.tagline)}</span>`:''}
        <span class="app-go" aria-hidden="true">&rsaquo;</span>
        ${x.status!=='active'?`<span class="app-state">${x.status==='maintenance'?'Maintenance':'Coming soon'}</span>`:''}
        ${x.status!=='active'&&x.until?`<span class="app-return">${x.status==='maintenance'?'Back':'Opens'} ${new Date(x.until*1000).toLocaleString()}</span>`:''}
        ${x.badge?`<span class="app-badge">${esc(x.badge)}</span>`:''}
      </span>`;};
    pv.innerHTML=`<div class="app-grid entrance-done" data-count="${shown.length}" ${layoutAttrs(LAYOUT)}>${shown.map(card).join('')}</div>`;
    const effectNote=`${CARD.card_style.options[me.design.card_style][0]} · ${CARD.card_size.options[me.design.card_size][0]} — ${CARD.card_effect.options[me.design.card_effect][1]}`;
    $('apPrevHubNote').textContent=!me.active
      ?'“Show on the stage” is off — this card is hidden from the hub (drawn faded here).'
      :me.status==='maintenance'?'Visible on the stage but locked: members see Maintenance and cannot open it.'
      :me.status==='coming_soon'?'Visible on the stage but locked: members see Soon.':effectNote;
    fit('apPrevHub',460);
  };

  const paintSite=()=>{
    const d=$('apPrevSite')?.contentDocument,pv=d?.getElementById('pv');if(!pv)return;
    const {me,list}=lineup();
    // waizPublicApps(): switched on AND active, maintenance or coming soon (a coming-soon card shows, locked, with its status).
    const pub=list.filter(x=>x.active&&(x.status==='active'||x.status==='maintenance'||x.status==='coming_soon'));
    const openable=x=>x.active&&x.status==='active'&&x.bot!=='';
    const featured=pub.find(x=>x.featured&&openable(x))||pub.find(openable)||null;
    const others=pub.filter(x=>!featured||x.id!==featured.id);
    const meta=x=>`${esc(x.regions||'Global')} · ${x.languages.length} ${x.languages.length===1?'language':'languages'}`;
    const logo=x=>`<img src="${esc(logoSrc(x.logo))}" width="42" height="42" alt="" onerror="this.style.visibility='hidden'">`;
    const ed=x=>x.editing?' is-editing':'';
    const featuredRow=featured?`<p class="chooser-label">Online</p><div class="chooser-list is-featured" ${layoutAttrs(LAYOUT,true)}>
      <div class="chooser-row ${designClasses(featured.design)}${ed(featured)}" style="--ac:${esc(featured.accent)};--i:0"><span class="cr-fx" aria-hidden="true"></span>${logo(featured)}
        <span class="cr-tx">${featured.badge?`<span class="chooser-effect ${featured.badge.toLowerCase()==='new'?'is-new':''}">${esc(featured.badge)}</span>`:''}
          <b>${esc(featured.name)}</b><small>${esc(featured.tagline)}</small><small class="app-meta">${meta(featured)}</small></span>
        <span class="badge is-ok"><span class="dot is-live"></span>Online</span><span class="app-go">${ARROW}</span></div></div>`:'';
    let rowIndex=0;
    const row=x=>{rowIndex++;const tone=x.status==='active'?'is-ok':(x.status==='maintenance'?'is-warn':'');
      return `<div class="chooser-row ${designClasses(x.design)}${ed(x)}" style="--ac:${esc(x.accent)};--i:${rowIndex}"${openable(x)?'':' aria-disabled="true"'}><span class="cr-fx" aria-hidden="true"></span>${logo(x)}
        <span class="cr-tx">${x.badge?`<span class="chooser-effect ${x.badge.toLowerCase()==='new'?'is-new':''}">${esc(x.badge)}</span>`:''}
          <b>${esc(x.name)}</b><small>${esc(x.tagline)}</small><small class="app-meta">${meta(x)}</small></span>
        <span class="badge ${tone}">${x.status==='active'?'Online':(x.status==='maintenance'?'Maintenance':'Coming soon')}</span>${openable(x)?`<span class="app-go">${ARROW}</span>`:''}</div>`;};
    pv.innerHTML=featuredRow+`<p class="chooser-label">Explore Waiz apps</p><div class="chooser-list is-grid" ${layoutAttrs(LAYOUT,true)}>${others.map(row).join('')}</div>`;
    const listed=pub.some(x=>x.editing);
    $('apPrevSiteNote').textContent=!me.active?'Not on the public page: “Show on the stage” is off.'
      :me.status==='coming_soon'?'Listed as “Coming soon”: the card shows on the public page but cannot open yet.'
      :!me.bot?'Listed, but with no bot username the card cannot open.'
      :listed&&featured&&featured.editing&&!me.featured?'Shown first because it is the first available app. Turn on “Feature first” to keep this placement when order changes.'
      :'';
    fit('apPrevSite',720);
  };
  const draw=()=>{ready.then(()=>{paintHub();paintSite();});};
  const statusFields=()=>{
    const locked=$('apStatus').value!=='active';
    $('apStatusUntilWrap').hidden=!locked;
    $('apStatusUntil').disabled=!locked;
    if(locked&&!$('apStatusUntil').min)$('apStatusUntil').min=manilaInput(Math.floor((Date.now()+60000)/1000));
  };
  const designNotes=()=>host.querySelectorAll('.wh-design-grid select').forEach(s=>{
    const n=host.querySelector(`[data-note-for="${s.id}"]`);if(!n)return;
    const note=(CARD[s.dataset.field].options[s.value]||['',''])[1];
    // A badge style has nothing to dress while the Badge field is blank.
    n.textContent=s.id==='apBadgeStyle'&&!$('apBadge').value.trim()?`${note} Type a Badge label (e.g. NEW) above to see it.`:note;});
  host.querySelectorAll('[data-preset]').forEach(b=>b.onclick=()=>{
    const p=PRESETS[Number(b.dataset.preset)];if(!p)return;
    const ids={card_style:'apStyle',card_size:'apSize',card_effect:'apEffect',entrance_anim:'apEnter',hover_effect:'apHover',badge_style:'apBadgeStyle'};
    Object.entries(p.d).forEach(([f,v])=>{const el=$(ids[f]);if(el)el.value=v;});
    host.querySelectorAll('[data-preset]').forEach(x=>x.classList.toggle('on',x===b));
    designNotes();draw();replay();
  });
  const replay=()=>ready.then(()=>['apPrevHub','apPrevSite'].forEach(id=>{
    const pv=$(id)?.contentDocument?.getElementById('pv');if(!pv)return;
    pv.classList.remove('replay');void pv.offsetWidth;pv.classList.add('replay');
    setTimeout(()=>pv.classList.remove('replay'),1600);}));
  $('apReplay').onclick=replay;
  /* Hover tilt, previewed with the same motion the hub stage and main.js use. */
  ready.then(()=>['apPrevHub','apPrevSite'].forEach(id=>{
    const d=$(id)?.contentDocument;if(!d)return;
    const settle=except=>d.querySelectorAll('[data-tilting]').forEach(c=>{if(c!==except){c.style.transform='';c.removeAttribute('data-tilting');}});
    d.addEventListener('pointermove',e=>{
      const card=e.target.closest?.('.hover-tilt');settle(card);
      if(!card||card.classList.contains('is-locked')||card.getAttribute('aria-disabled')==='true'||card.closest('[data-motion="off"]'))return;
      const r=card.getBoundingClientRect(),x=(e.clientX-r.left)/r.width-.5,y=(e.clientY-r.top)/r.height-.5;
      const stage=card.classList.contains('app-card');
      card.dataset.tilting='1';
      card.style.transform=stage?`perspective(520px) rotateX(${(-y*12).toFixed(2)}deg) rotateY(${(x*14).toFixed(2)}deg)`
        :`perspective(640px) rotateX(${(-y*8).toFixed(2)}deg) rotateY(${(x*10).toFixed(2)}deg)`;
      card.style.setProperty('--mx',((x+.5)*100).toFixed(1)+'%');card.style.setProperty('--my',((y+.5)*100).toFixed(1)+'%');
    });
    d.addEventListener('pointerleave',()=>settle(null));
  }));
  /* Say whether a design CAN show: the server's own files, then this browser's copy
     of each stylesheet (both declare --wh-card-design). Never a silent "no change". */
  const cssRev=id=>{const d=$(id)?.contentDocument;if(!d)return 0;
    return parseInt(d.defaultView.getComputedStyle(d.documentElement).getPropertyValue('--wh-card-design'),10)||0;};
  (async()=>{
    await ready;
    const box=$('apDesignHealth');if(!box)return;
    const r=await post({operation:'design_check'}).catch(()=>null);
    const serverOld=(r&&r.success?r.files:[]).filter(f=>!f.ok).map(f=>f.file);
    const browserOld=[['apPrevHub','app/assets/css/stage.css']]
      .filter(([id,file])=>cssRev(id)<CARD_REV&&!serverOld.includes(file)).map(([,file])=>file);
    const list=files=>files.map(f=>`<code>${esc(f)}</code>`).join(', ');
    box.hidden=false;
    if(serverOld.length){
      box.className='wh-note warn wh-design-health';
      box.innerHTML=`<b>Designs cannot show yet.</b> This server still has an older ${list(serverOld)}. Upload ${serverOld.length===1?'that file':'those files'}, then reload this page.`;
    }else if(browserOld.length){
      box.className='wh-note warn wh-design-health';
      box.innerHTML=`<b>This browser is holding an old stylesheet</b> (${list(browserOld)}). Press Ctrl+F5 to reload the dashboard.`;
    }else{
      box.className='wh-note ok wh-design-health';
      box.textContent='✓ Design files are up to date. Every change shows in the hub preview at once; Save puts it on the hub stage.'
        +(matchMedia('(prefers-reduced-motion: reduce)').matches?' Animations are off on this device, so members like you see the still version; the previews keep playing so you can judge each effect.':'');
    }
  })();
  host.addEventListener('change',e=>{if(e.target.closest('.wh-design-grid')){designNotes();host.querySelectorAll('[data-preset]').forEach(x=>x.classList.remove('on'));}});
  statusFields();
  designNotes();
  // Scoped to the editor, so re-opening never stacks duplicate listeners.
  host.addEventListener('input',e=>{
    if(e.target.id==='apAccent')$('apHex').value=e.target.value.toUpperCase();
    if(e.target.id==='apHex'&&/^#[0-9a-f]{6}$/i.test(e.target.value))$('apAccent').value=e.target.value;
    if(e.target.id==='apLogo'){const i=$('apLogoImg');i.src=HUB+'/'+e.target.value;i.style.visibility='visible';}
    if(e.target.id==='apBadge')designNotes();
    draw();
  });
  host.addEventListener('change',()=>{statusFields();draw();});

  /* Members' balances: blank fields mean "built in" (or "not counted" for an
     app that has no built-in source). The note says which, for this slug. */
  const balanceSource=()=>{
    const v=id=>($(id).value||'').trim();
    if(!v('apBalTable')&&!v('apBalPoints')&&!v('apBalCash'))return '';
    const exclude={};
    v('apBalSkip').split(';').forEach(rule=>{
      const at=rule.indexOf('='); if(at<1)return;
      const col=rule.slice(0,at).trim(), vals=rule.slice(at+1).split(',').map(s=>s.trim()).filter(Boolean);
      if(col&&vals.length)exclude[col]=vals;
    });
    return JSON.stringify({db:$('apBalDb').value,table:v('apBalTable'),points:v('apBalPoints'),cash:v('apBalCash'),
      telegram:v('apBalTg'),staff:v('apBalStaff'),exclude});
  };
  const balNote=()=>{
    const s=($('apSlug').value||'').trim(), b=BUILTIN[s];
    $('apBalNote').innerHTML=b
      ?`Built in: counted automatically from <code>${esc(b.table)}</code> (${esc([b.points,b.cash].filter(Boolean).join(' + '))}). Fill these only to read it from somewhere else.`
      :`Name the table and the columns that hold this app's balances, then press <b>Test</b>. With “Its own database” the connection is read from <code>protected/${esc(s||'<slug>')}.local.php</code>, the same shape as <code>protected/tracearn.local.php</code>. Until this is set, the app is not counted in “paid out to members so far”.`;
  };
  $('apSlug').addEventListener('input',balNote);
  balNote();
  $('apBalTest').onclick=async()=>{
    const out=$('apBalOut');
    out.className='form-message'; out.textContent='Reading…';
    const r=await post({operation:'test_balance_source',slug:$('apSlug').value,balance_source:balanceSource(),
      points_per_peso:$('apPointsRate').value,cash_per_peso:$('apCashRate').value});
    if(!r.success){out.className='form-message error';out.textContent=r.message||'Those balances could not be read.';return;}
    out.textContent=`${r.origin==='built-in'?'Built in · ':''}${nf(r.points)} points · ${nf(r.cash)} cash · ${nf(r.holders)} members = ${r.money}`;
  };

  $('apPick').onclick=()=>$('apFile').click();
  $('apFile').onchange=async e=>{
    const f=e.target.files&&e.target.files[0]; if(!f)return;
    const fd=new FormData();
    fd.append('operation','upload_logo'); fd.append('slug',$('apSlug').value||'app');
    fd.append('csrf_token',CSRF); fd.append('logo',f);
    const res=await fetch('api/waizhub.php',{method:'POST',credentials:'same-origin',body:fd});
    const r=await res.json().catch(()=>({success:false,message:'Upload failed.'}));
    if(!r.success){WaizUX.alert({tone:'warn',icon:'alert',kicker:'NOT UPLOADED',title:'That logo was not saved',message:r.message||'Try another file.'});return;}
    $('apLogo').value=r.logo_url;
    const i=$('apLogoImg'); i.src=r.url; i.style.visibility='visible';
    draw(); WaizUX.toast({title:r.message});
  };
  draw();
}

/* ====================================================== EARNERS ========= */
async function paintEarners(){
  const box=$('whEarnersBody');
  const j=await post({operation:'earners'});
  if(!j.success)throw new Error(j.message);
  STORE.earners.clear();
  (j.rows||[]).forEach(r=>STORE.earners.set(String(r.id),r));
  APP_LIST=j.apps||[]; RATES=j.rates||RATES;

  box.innerHTML=`
    <p class="wh-note">The rail sums every app for one person, matched on Telegram ID.
      <b>Sync</b> replaces typed figures with the balances those accounts actually hold.
      Rates: ${nf(RATES.points_per_peso)} points and ${nf(RATES.waizcash_per_peso)} Waiz Cash to ₱1.</p>

    <div class="wh-list" id="whEarnerRows">
      ${(j.rows||[]).map(e=>`<article class="wh-item${Number(e.is_visible)===1?'':' dim'}" data-id="${e.id}">
        <span class="wh-item-lead"><i class="wh-thumb ghost">${esc(String(e.display_name).replace(/^@/,'').slice(0,1).toUpperCase())}</i></span>
        <span class="wh-item-copy"><b>${esc(e.masked)}${Number(e.is_pinned_top)===1?' <em class="wh-badge gold">PINNED #1</em>':''}</b>
          <small>${e.telegram_id?'TG '+esc(e.telegram_id):'no Telegram link'} &middot; ${nf(e.app_count)} app(s) &middot; ${e.source==='synced'?'synced':'manual'}</small></span>
        <span class="wh-item-side">
          <b class="wh-money">${peso(e.peso)}</b>
          <button class="rc-act" type="button" data-edit>Ledger</button>
          <button class="rc-act no" type="button" data-del>Delete</button>
        </span>
      </article>`).join('')||empty('No earners yet','Sync from the live apps to fill the rail.')}
    </div>

    <div class="kr-modal-foot">
      <button class="button primary" type="button" id="whSync">Sync from live apps</button>
      <button class="button ghost" type="button" id="whEarnerNew">Add manually</button>
      <button class="button ghost" type="button" id="whCsv">Import CSV</button>
    </div>
    <div id="whEarnerEditor"></div>`;

  box.querySelectorAll('#whEarnerRows .wh-item').forEach(el=>{
    const id=el.dataset.id, e=STORE.earners.get(id);
    el.querySelector('[data-edit]').onclick=()=>ledgerEditor(id);
    el.querySelector('[data-del]').onclick=ev=>WaizUX.run({
      trigger:ev.currentTarget,scope:el,label:'Removing',done:'Earner removed',fail:'Could not remove them',
      confirm:{tone:'danger',icon:'trash',kicker:'REMOVE EARNER',title:`Delete ${e.masked}?`,
        message:'They leave the rail and every ledger row for them is removed.',confirmText:'Delete earner'},
      task:async()=>{const r=await post({operation:'delete_earner',id:Number(id)});
        if(!r.success)throw new Error(r.message||'Failed.'); await paintEarners(); return r;},
    });
  });

  $('whSync').onclick=e=>WaizUX.run({
    trigger:e.currentTarget,label:'Syncing',done:'Earners synced',fail:'Could not sync',
    confirm:{tone:'primary',icon:'bolt',kicker:'LIVE SYNC',title:'Pull real balances from the three apps?',
      message:'Each matching account gets the balance it actually holds, replacing anything typed by hand for that app. Accounts are matched on Telegram ID.',
      confirmText:'Sync now'},
    task:async()=>{const r=await post({operation:'sync_live',limit:25});
      if(!r.success)throw new Error(r.message||'Failed.'); await paintEarners(); return r;},
  });
  $('whEarnerNew').onclick=async()=>{
    const r=await post({operation:'save_earner',display_name:'New earner',is_visible:1});
    if(!r.success){WaizUX.alert({tone:'warn',icon:'alert',kicker:'NOT ADDED',title:'Could not add an earner',message:r.message||''});return;}
    await paintEarners();
    ledgerEditor(String(r.id));
  };
  $('whCsv').onclick=()=>editor($('whEarnerEditor'),'Import CSV',
    `<label>One row per app<br><code>telegram_id,display_name,app_slug,points,waiz_cash</code>
      <textarea id="erCsv" rows="7" placeholder="123456,juan_dc,learnify,100000,120"></textarea></label>`,
    (btn,h)=>WaizUX.run({
      trigger:btn,scope:h,label:'Importing',done:'Rows imported',fail:'Could not import that',
      task:async()=>{const r=await post({operation:'import_csv',csv:$('erCsv').value});
        if(!r.success){fail(h,r.message||'Failed.');throw new Error(r.message||'Failed.');}
        await paintEarners(); return r;},
    }),'Import');
}

async function ledgerEditor(id){
  const j=await post({operation:'earner_detail',id:Number(id)});
  if(!j.success){WaizUX.alert({tone:'warn',icon:'alert',kicker:'NOT FOUND',title:'That earner could not be opened',message:j.message||''});return;}
  const e=j.earner, byApp=Object.fromEntries((j.ledger||[]).map(r=>[String(r.app_id),r]));
  const host=$('whEarnerEditor');

  const body=`<div class="form-grid two">
      <label>Display name <i class="req">required</i><input id="erName" maxlength="48" value="${esc(e.display_name)}"></label>
      <label>Telegram ID <small class="wh-hint">numeric; how apps are matched</small><input id="erTg" value="${esc(e.telegram_id||'')}"></label>
    </div>
    <label class="wz-switch"><input type="checkbox" id="erPin"${Number(e.is_pinned_top)===1?' checked':''}><i></i>
      <span><b>Force into slot 1</b><small>Only one earner can hold the top card</small></span></label>
    <label class="wz-switch"><input type="checkbox" id="erVis"${Number(e.is_visible)===1?' checked':''}><i></i>
      <span><b>Visible on the rail</b><small>Hidden earners keep their ledger</small></span></label>

    <div class="modal-section-title"><span>Per-app ledger</span><small>The peso column updates as you type</small></div>
    <div class="wh-ledger">
      <div class="wh-ledger-head"><span>App</span><span>Points</span><span>Waiz Cash</span><span>Peso</span></div>
      ${APP_LIST.map(a=>{const r=byApp[String(a.id)]||{};return `
      <div class="wh-ledger-row">
        <span class="wh-ledger-app">${swatch(a.accent_hex)}${esc(a.name)}</span>
        <input class="erPts" data-app="${a.id}" type="number" min="0" value="${Number(r.points||0)}">
        <input class="erCash" data-app="${a.id}" type="number" min="0" step="0.01" value="${Number(r.waiz_cash||0)}">
        <span class="wh-money" data-peso="${a.id}">₱0.00</span>
      </div>`;}).join('')}
    </div>
    <div class="wh-total"><span>Combined</span><b id="erTotal">₱0.00</b></div>`;

  editor(host,`Ledger for ${e.display_name}`,body,(btn,h)=>WaizUX.run({
    trigger:btn,scope:h,label:'Saving',done:'Earner saved',fail:'Could not save that earner',
    task:async()=>{
      const s=await post({operation:'save_earner',id:e.id,display_name:$('erName').value,
        telegram_id:$('erTg').value,is_pinned_top:$('erPin').checked?1:0,is_visible:$('erVis').checked?1:0});
      if(!s.success){fail(h,s.message||'Failed.');throw new Error(s.message||'Failed.');}
      for(const a of APP_LIST){
        await post({operation:'save_ledger',earner_id:e.id,app_id:a.id,
          points:host.querySelector(`.erPts[data-app="${a.id}"]`).value,
          waiz_cash:host.querySelector(`.erCash[data-app="${a.id}"]`).value});
      }
      await paintEarners(); return s;},
  }),'Save ledger');

  const recalc=()=>{
    const ppp=Number(RATES.points_per_peso||1000), cpp=Number(RATES.waizcash_per_peso||2);
    let total=0;
    APP_LIST.forEach(a=>{
      const p=Number(host.querySelector(`.erPts[data-app="${a.id}"]`)?.value||0);
      const c=Number(host.querySelector(`.erCash[data-app="${a.id}"]`)?.value||0);
      const v=(ppp>0?p/ppp:0)+(cpp>0?c/cpp:0);
      total+=v;
      const cell=host.querySelector(`[data-peso="${a.id}"]`);
      if(cell)cell.textContent=peso(v);
    });
    const t=$('erTotal'); if(t)t.textContent=peso(total);
  };
  host.addEventListener('input',ev=>{
    if(ev.target.classList.contains('erPts')||ev.target.classList.contains('erCash'))recalc();
  });
  recalc();
}

/* ======================================================= TICKER ========= */
async function paintTicker(){
  const box=$('whTickerBody');
  const j=await post({operation:'ticker'});
  if(!j.success)throw new Error(j.message);
  STORE.ticker.clear();
  (j.rows||[]).forEach(r=>STORE.ticker.set(String(r.id),r));

  box.innerHTML=`
    <p class="wh-note">One short line at a time, floating above the app chooser; lines fade out and back in as they rotate.
      Tokens: <code>{peso}</code> the amount you type · <code>{paid_total}</code> what every member holds now across all apps (points + cash at each app's rate) · <code>{paid_month}</code> / <code>{paid_week}</code> value credited this month / week · <code>{withdrawn_total}</code> settled withdrawals · <code>{app}</code> the first app.
      Every figure shows in the visitor's own currency, and a line whose figure is 0 stays hidden. The public website shows these same lines under its buttons.</p>
    <div id="whBalTotal">${skeleton}</div>
    <div class="wh-list" id="whTickRows">
      ${(j.rows||[]).map(t=>`<article class="wh-item${Number(t.is_active)===1?'':' dim'}" data-id="${t.id}">
        <span class="wh-item-copy wide"><b>${esc(t.template)}</b>
          <span class="wh-preview-pair">
            <span><em>PH</em>${esc(t.preview_ph)}</span>
            <span><em>US</em>${esc(t.preview_us)}</span>
          </span></span>
        <span class="wh-item-side">
          <button class="rc-act" type="button" data-edit>Edit</button>
          <button class="rc-act no" type="button" data-del>Delete</button>
        </span>
      </article>`).join('')||empty('No ticker lines','Add one so the chooser has a promotional line.')}
    </div>
    <div class="kr-modal-foot"><button class="button primary" type="button" id="whTickNew">Add a line</button></div>
    <div id="whTickEditor"></div>`;

  box.querySelectorAll('#whTickRows .wh-item').forEach(el=>{
    const id=el.dataset.id, t=STORE.ticker.get(id);
    el.querySelector('[data-edit]').onclick=()=>tickerEditor(t);
    el.querySelector('[data-del]').onclick=ev=>WaizUX.run({
      trigger:ev.currentTarget,scope:el,label:'Removing',done:'Line removed',fail:'Could not remove it',
      confirm:{tone:'danger',icon:'trash',kicker:'REMOVE LINE',title:'Delete this ticker line?',
        message:'It stops appearing in the rotation.',confirmText:'Delete line'},
      task:async()=>{const r=await post({operation:'delete_ticker',id:Number(id)});
        if(!r.success)throw new Error(r.message||'Failed.'); await paintTicker(); return r;},
    });
  });
  $('whTickNew').onclick=()=>tickerEditor(null);

  /* The members' total behind {paid_total}: every live app, and any that is not
     counted, with the reason — so a new app can never be missed quietly. */
  post({operation:'balances'}).then(b=>{
    const el=$('whBalTotal'); if(!el)return;
    if(!b||!b.success){el.innerHTML=empty('Members’ total unavailable',(b&&b.message)||'Try again.');return;}
    const bad=b.problems||[];
    el.innerHTML=`
      <div class="modal-section-title"><span>Members’ total · ${esc(b.money)}</span><small>{paid_total}: every live app, points + cash at its rate</small></div>
      <div class="wh-stats">
        ${(b.apps||[]).map(a=>`<div><small>${esc(a.name)} · ${nf(a.holders)} members</small><b>${esc(a.money)}</b></div>`).join('')}
        ${bad.map(p=>`<div class="bad"><small>${esc(p.name)} · not counted</small><b>—</b></div>`).join('')}
      </div>
      ${bad.length?`<p class="wh-note">${bad.map(p=>`<b>${esc(p.name)}</b>: ${esc(p.why)} Open Apps → ${esc(p.name)} → Members’ balances.`).join('<br>')}</p>`:''}`;
  }).catch(()=>{const el=$('whBalTotal'); if(el)el.innerHTML='';});
}

function tickerEditor(t){
  const host=$('whTickEditor');
  const body=`<label>Line <i class="req">max 90</i>
      <input id="tkTpl" maxlength="90" value="${esc(t?.template||'')}" placeholder="Earn up to {peso} / month {local}"></label>
    <div class="form-grid two">
      <label>Peso value <small class="wh-hint">fills {peso}</small><input id="tkPeso" type="number" step="0.01" value="${esc(t?.peso_value??'')}"></label>
      <label>Order<input id="tkOrder" type="number" value="${Number(t?.sort_order||1)}"></label>
    </div>
    <label class="wz-switch"><input type="checkbox" id="tkActive"${!t||Number(t.is_active)===1?' checked':''}><i></i>
      <span><b>Active</b><small>Inactive lines never rotate in</small></span></label>
    <div class="modal-section-title"><span>Preview</span><small>As a PH and a US visitor read it</small></div>
    <div class="wh-promo-preview" id="tkPreview"></div>`;

  editor(host,t?'Edit line':'New line',body,(btn,h)=>WaizUX.run({
    trigger:btn,scope:h,label:'Saving',done:'Line saved',fail:'Could not save that line',
    task:async()=>{const r=await post({operation:'save_ticker',id:t?.id||0,template:$('tkTpl').value,
        peso_value:$('tkPeso').value,sort_order:$('tkOrder').value,is_active:$('tkActive').checked?1:0});
      if(!r.success){fail(h,r.message||'Failed.');throw new Error(r.message||'Failed.');}
      await paintTicker(); return r;},
  }),t?'Save line':'Add line');

  const draw=()=>{
    const v=Number($('tkPeso').value||0);
    const php='₱'+v.toLocaleString(undefined,{minimumFractionDigits:v<100?2:0,maximumFractionDigits:v<100?2:0});
    // Figures show in the visitor's own currency, so {local} adds nothing now.
    const usdV=v*0.0172, usd='$'+usdV.toLocaleString(undefined,{maximumFractionDigits:usdV<1000?2:0});
    // The real-figure tokens are filled on the server; the saved line's PH/US
    // preview in the list above shows the actual amounts.
    const line=p=>esc($('tkTpl').value||'').split('{peso}').join(p).split('{local}').join('')
      .split('{paid_total}').join('[members\' total]').split('{paid_month}').join('[credited this month]')
      .split('{paid_week}').join('[credited this week]').split('{withdrawn_total}').join('[withdrawn]')
      .split('{app}').join('Learnify').replace(/\s{2,}/g,' ').trim();
    $('tkPreview').innerHTML=`
      <div class="wh-promo"><i>◈</i><span>${line(php)||'<em>Your line appears here</em>'}</span><b>PH</b></div>
      <div class="wh-promo"><i>◈</i><span>${line(usd)||'<em>Your line appears here</em>'}</span><b>US</b></div>`;
  };
  host.addEventListener('input',draw);
  draw();
}

/* ====================================================== BUTTONS ========= */
async function paintButtons(){
  const box=$('whButtonsBody');
  const j=await post({operation:'buttons'});
  if(!j.success)throw new Error(j.message);
  STORE.buttons.clear();
  (j.rows||[]).forEach(r=>STORE.buttons.set(String(r.id),r));
  ICON_KEYS=j.icons||[];
  const active=(j.rows||[]).filter(b=>Number(b.is_active)===1).length;

  box.innerHTML=`
    ${active>2?`<div class="notice warn">Only 2 buttons show on screen. The other ${active-2} move into the More sheet.</div>`:''}
    <p class="wh-note">The first two active buttons appear under the leaderboard. Icons are inline SVG, never emoji.</p>
    <div class="wh-list" id="whBtnRows">
      ${(j.rows||[]).map((b,i)=>`<article class="wh-item${Number(b.is_active)===1?'':' dim'}" data-id="${b.id}">
        <span class="wh-item-lead"><i class="wh-ico">${ICONS[b.icon_key]||''}</i></span>
        <span class="wh-item-copy"><b>${esc(b.label)}</b>
          <small>${esc(b.variant)} &middot; ${esc(b.link_type)}${Number(b.is_active)===1&&i>1?' &middot; in the More sheet':''}</small>
          <small class="wh-url">${esc(b.url)}</small></span>
        <span class="wh-item-side">
          <button class="rc-act" type="button" data-edit>Edit</button>
          <button class="rc-act no" type="button" data-del>Delete</button>
        </span>
      </article>`).join('')||empty('No buttons','Add one so the hub has a community link.')}
    </div>
    <div class="kr-modal-foot"><button class="button primary" type="button" id="whBtnNew">Add a button</button></div>
    <div id="whBtnEditor"></div>`;

  box.querySelectorAll('#whBtnRows .wh-item').forEach(el=>{
    const id=el.dataset.id, b=STORE.buttons.get(id);
    el.querySelector('[data-edit]').onclick=()=>buttonEditor(b);
    el.querySelector('[data-del]').onclick=ev=>WaizUX.run({
      trigger:ev.currentTarget,scope:el,label:'Removing',done:'Button removed',fail:'Could not remove it',
      confirm:{tone:'danger',icon:'trash',kicker:'REMOVE BUTTON',title:`Delete ${b.label}?`,
        message:'It disappears from the hub immediately.',confirmText:'Delete button'},
      task:async()=>{const r=await post({operation:'delete_button',id:Number(id)});
        if(!r.success)throw new Error(r.message||'Failed.'); await paintButtons(); return r;},
    });
  });
  $('whBtnNew').onclick=()=>buttonEditor(null);
}

function buttonEditor(b){
  const host=$('whBtnEditor');
  const body=`<div class="form-grid two">
      <label>Label <i class="req">max 28</i><input id="btLabel" maxlength="28" value="${esc(b?.label||'')}" placeholder="TG CHANNEL UPDATES"></label>
      <label>URL <i class="req">required</i><input id="btUrl" maxlength="255" value="${esc(b?.url||'')}" placeholder="https://t.me/waizearn"></label>
    </div>
    <div class="modal-section-title"><span>Icon</span><small>Inline SVG, never emoji</small></div>
    <div class="wh-icons">${ICON_KEYS.map(k=>`<label class="wh-icon">
      <input type="radio" name="btIcon" value="${esc(k)}"${(b?.icon_key||'send')===k?' checked':''}>
      <span>${ICONS[k]||''}<small>${esc(k)}</small></span></label>`).join('')}</div>
    <div class="form-grid two">
      <label>Link type<select id="btType">
        <option value="telegram"${(b?.link_type||'telegram')==='telegram'?' selected':''}>Telegram</option>
        <option value="external"${b?.link_type==='external'?' selected':''}>External</option></select></label>
      <label>Style<select id="btVariant">
        <option value="primary"${(b?.variant||'primary')==='primary'?' selected':''}>Primary — gradient edge</option>
        <option value="ghost"${b?.variant==='ghost'?' selected':''}>Ghost — hairline only</option></select></label>
      <label>Order<input id="btOrder" type="number" value="${Number(b?.sort_order||1)}"></label>
    </div>
    <label class="wz-switch"><input type="checkbox" id="btActive"${!b||Number(b.is_active)===1?' checked':''}><i></i>
      <span><b>Active</b><small>Beyond two, the extras move into the More sheet</small></span></label>
    <div class="modal-section-title"><span>Preview</span><small>As the hub draws it</small></div>
    <div class="wh-btn-preview" id="btPreview"></div>`;

  editor(host,b?'Edit button':'New button',body,(btn,h)=>WaizUX.run({
    trigger:btn,scope:h,label:'Saving',done:'Button saved',fail:'Could not save that button',
    task:async()=>{const r=await post({operation:'save_button',id:b?.id||0,label:$('btLabel').value,
        url:$('btUrl').value,icon_key:host.querySelector('[name=btIcon]:checked')?.value||'send',
        link_type:$('btType').value,variant:$('btVariant').value,sort_order:$('btOrder').value,
        is_active:$('btActive').checked?1:0});
      if(!r.success){fail(h,r.message||'Failed.');throw new Error(r.message||'Failed.');}
      if(r.warning)WaizUX.toast({title:r.warning});
      await paintButtons(); return r;},
  }),b?'Save button':'Add button');

  const draw=()=>{
    const key=host.querySelector('[name=btIcon]:checked')?.value||'send';
    $('btPreview').innerHTML=`<span class="wh-btn ${esc($('btVariant').value)}">
      ${ICONS[key]||''}<b>${esc($('btLabel').value||'BUTTON LABEL')}</b></span>`;
  };
  host.addEventListener('input',draw);
  host.addEventListener('change',draw);
  draw();
}

/* ===================================================== SETTINGS ========= */
async function paintSettings(){
  const box=$('whSettingsBody');
  const j=await post({operation:'settings'});
  if(!j.success)throw new Error(j.message);
  const s=j.settings||{};
  const stale=j.fx_age_hours<0||j.fx_age_hours>48;

  box.innerHTML=`
    <div class="modal-section-title"><span>Conversion</span><small>What one peso is worth in each currency</small></div>
    <div class="form-grid two">
      <label>Points per ₱1<input id="whPpp" type="number" min="1" step="1" value="${esc(s.points_per_peso||1000)}"></label>
      <label>Waiz Cash per ₱1<input id="whCpp" type="number" min="0.01" step="0.01" value="${esc(s.waizcash_per_peso||2)}"></label>
    </div>
    <div class="wh-example" id="whExample"></div>

    <div class="modal-section-title"><span>The rail</span><small>The label and the figures must describe the same period</small></div>
    <div class="form-grid two">
      <label>Rail label<input id="whRailLabel" maxlength="40" value="Top Earners · Last Week" readonly></label>
      <label>Period the figures cover<select id="whRailPeriod"><option value="last_week" selected>Completed Monday–Sunday week</option></select></label>
      <label>Rows shown<input id="whRailRows" type="number" min="1" max="6" value="${esc(s.rail_rows||3)}"></label>
      <label>Max apps on the stage<input id="whMaxStage" type="number" min="1" max="6" value="${esc(s.max_stage_apps||6)}"></label>
    </div>
    <p class="wh-note">Refreshes on Monday using last week’s recorded earnings and paid ranking prizes. Both the hub and main site use the same period.</p>

    <div class="modal-section-title"><span>Copy &amp; currency</span><small>The only editable words on the screen</small></div>
    <div class="form-grid two">
      <label>Chooser heading<input id="whStageTitle" maxlength="40" value="${esc(s.stage_title||'Choose Your Earning App')}"></label>
      <label>Disclaimer<input id="whDisclaimer" maxlength="80" value="${esc(s.disclaimer||'')}"></label>
    </div>
    <label class="wz-switch"><input type="checkbox" id="whShowLocal"${(s.show_local_currency||'1')==='1'?' checked':''}><i></i>
      <span><b>Show a local conversion</b><small>Non-PH visitors see ≈ their own currency beside the peso</small></span></label>

    <div class="modal-section-title"><span>Exchange rates</span><small>${j.fx_count} currencies · ${j.fx_age_hours<0?'never fetched':j.fx_age_hours+' hours old'}</small></div>
    ${stale?'<div class="notice warn">These rates are stale. Non-peso visitors are seeing old conversions.</div>':''}

    <div class="kr-modal-foot">
      <button class="button primary" type="button" id="whSaveSettings">Save settings</button>
      <button class="button ghost" type="button" id="whRefreshFx">Refresh rates now</button>
    </div>`;

  const example=()=>{
    const ppp=Number($('whPpp').value||1000), cpp=Number($('whCpp').value||2);
    const a=ppp>0?100000/ppp:0, b=cpp>0?120/cpp:0;
    $('whExample').innerHTML=`<span>100,000 points</span><b>${peso(a)}</b>
      <span>+ 120 Waiz Cash</span><b>${peso(b)}</b>
      <span class="tot">Combined</span><b class="tot">${peso(a+b)}</b>`;
  };
  box.addEventListener('input',e=>{if(e.target.id==='whPpp'||e.target.id==='whCpp')example();});
  example();
  // Keep the label honest: picking a period rewrites a label that is still one
  // of the stock labels, and leaves a custom one alone.
  const railLabels={last_week:'Top Earners · Last Week',last_month:'Top earners since last month',
    month:'Top earners this month',lifetime:'All-time earned'};
  $('whRailPeriod').addEventListener('change',()=>{
    const l=$('whRailLabel'),cur=l.value.trim();
    if(!cur||cur==='Top Earners'||Object.values(railLabels).includes(cur))l.value=railLabels[$('whRailPeriod').value]||cur;
  });

  $('whSaveSettings').onclick=e=>WaizUX.run({
    trigger:e.currentTarget,label:'Saving',done:'Settings saved',fail:'Could not save those settings',
    task:async()=>{const r=await post({operation:'save_settings',
        points_per_peso:$('whPpp').value,waizcash_per_peso:$('whCpp').value,
        rail_label:$('whRailLabel').value,rail_period:$('whRailPeriod').value,
        rail_rows:$('whRailRows').value,max_stage_apps:$('whMaxStage').value,
        stage_title:$('whStageTitle').value,disclaimer:$('whDisclaimer').value,
        show_local_currency:$('whShowLocal').checked?1:0});
      if(!r.success)throw new Error(r.message||'Failed.'); return r;},
  });
  $('whRefreshFx').onclick=e=>WaizUX.run({
    trigger:e.currentTarget,label:'Refreshing',done:'Rates refreshed',fail:'Could not reach the rate service',
    task:async()=>{const r=await post({operation:'refresh_fx'});
      if(!r.success)throw new Error(r.message||'Failed.'); await paintSettings(); return r;},
  });
}

/* ================================================== ORBIT DESIGN ========= */
/* Orbit Command (2026-11-04): the hub's design settings, previewed live in the real hub (preview mode applies
   unsaved values) and saved through save_settings. Data — apps, links, earners, payouts — is edited in the
   other sections; this only shapes how the console presents it. */
const ORBIT_DEFAULTS=<?= json_encode(whOrbitDefaults(), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) ?>;
async function paintDesign(){
  const box=$('whDesignBody');
  const j=await post({operation:'settings'});
  if(!j.success)throw new Error(j.message);
  const s={...ORBIT_DEFAULTS};
  Object.keys(ORBIT_DEFAULTS).forEach(k=>{const v=(j.settings||{})[k];if(v!==undefined&&v!==null&&String(v)!=='')s[k]=String(v);});
  const sel=(id,val,opts)=>`<select id="${id}">${opts.map(([v,l])=>`<option value="${esc(v)}"${String(val)===v?' selected':''}>${esc(l)}</option>`).join('')}</select>`;
  box.innerHTML=`
    <div class="wh-preview-wrap">
      <div class="wh-phone"><iframe id="whOrbitFrame" title="Orbit Command preview" loading="lazy"></iframe></div>
      <div class="wh-safety">
        <div class="modal-section-title"><span>Design</span><small>Orbit Command is the hub's design since 4 Nov 2026</small></div>
        <div class="form-grid two">
          <label>Hub design${sel('od_hub_design',s.hub_design,[['orbit','Orbit Command'],['prism','Prism (previous stage)']])}</label>
          <label>First app on a fresh visit${sel('od_orbit_default_app',s.orbit_default_app,[['paldearn','Pald Earn'],['learnify','Learnify'],['hearnify','Hearnify'],['tracearn','Tracearn'],['slumberloot','SlumberLoot'],['fusearn','Fusearn']])}</label>
          <label>Heading, line 1<input id="od_orbit_title_1" maxlength="28" value="${esc(s.orbit_title_1)}"></label>
          <label>Heading, line 2 (italic)<input id="od_orbit_title_2" maxlength="28" value="${esc(s.orbit_title_2)}"></label>
        </div>
        <div class="modal-section-title"><span>App cards</span><small>One short purpose line per app — no earning claims</small></div>
        <div class="form-grid two">
          <label>Learnify subtitle<input id="od_orbit_sub_learnify" maxlength="40" value="${esc(s.orbit_sub_learnify)}"></label>
          <label>Pald Earn subtitle<input id="od_orbit_sub_paldearn" maxlength="40" value="${esc(s.orbit_sub_paldearn)}"></label>
          <label>Hearnify subtitle<input id="od_orbit_sub_hearnify" maxlength="40" value="${esc(s.orbit_sub_hearnify)}"></label>
          <label>Tracearn subtitle<input id="od_orbit_sub_tracearn" maxlength="40" value="${esc(s.orbit_sub_tracearn)}"></label>
          <label>SlumberLoot subtitle<input id="od_orbit_sub_slumberloot" maxlength="40" value="${esc(s.orbit_sub_slumberloot)}"></label>
          <label>Fusearn subtitle<input id="od_orbit_sub_fusearn" maxlength="40" value="${esc(s.orbit_sub_fusearn)}"></label>
          <label>Button label<input id="od_orbit_cta" maxlength="18" value="${esc(s.orbit_cta)}"></label>
        </div>
        <div class="modal-section-title"><span>Effects &amp; panels</span><small>Players can still choose Reduced or Off in the hub menu</small></div>
        <div class="form-grid two">
          <label>Default effects${sel('od_orbit_effects',s.orbit_effects,[['full','Full — adaptive scenes and card transitions (default)'],['reduced','Reduced — no drift or orbit'],['off','Off — static']])}</label>
          <label>Platform payouts strip${sel('od_orbit_show_payouts',s.orbit_show_payouts,[['1','Shown (withdrawals sent, all apps)'],['0','Hidden']])}</label>
        </div>
        <div class="modal-section-title"><span>Dock links</span><small>Community uses the first button in Buttons</small></div>
        <div class="form-grid two">
          <label>Creators<input id="od_orbit_creators_url" maxlength="300" value="${esc(s.orbit_creators_url)}" placeholder="https://t.me/…"></label>
          <label>Help<input id="od_orbit_help_url" maxlength="300" value="${esc(s.orbit_help_url)}" placeholder="https://waizearn.com/help.php"></label>
        </div>
        <p class="wh-note">Links must be Telegram (https://t.me/…) or Waiz Earn (https://waizearn.com/…). An emptied text field goes back to its default.</p>
        <div class="kr-modal-foot">
          <button class="button primary" type="button" id="whOrbitSave">Save design</button>
          <button class="button ghost" type="button" id="whOrbitReset">Reset to defaults</button>
          <span class="form-message" id="whOrbitMsg" role="status"></span>
        </div>
      </div>
    </div>`;
  const keys=Object.keys(ORBIT_DEFAULTS);
  const current=()=>Object.fromEntries(keys.map(k=>[k,($('od_'+k)||{}).value??'']));
  let t=0;
  const frame=()=>{clearTimeout(t);t=setTimeout(()=>{const f=$('whOrbitFrame');if(!f)return;
    const q=new URLSearchParams({preview:'1',demo:'1',...current()});f.src=`${HUB}/index.php?${q}`;},280);};
  box.addEventListener('input',e=>{if(e.target.id&&e.target.id.startsWith('od_'))frame();});
  box.addEventListener('change',e=>{if(e.target.id&&e.target.id.startsWith('od_'))frame();});
  $('whOrbitReset').onclick=()=>{keys.forEach(k=>{const el=$('od_'+k);if(el)el.value=ORBIT_DEFAULTS[k];});frame();$('whOrbitMsg').textContent='Defaults restored in the form — press Save design to keep them.';};
  $('whOrbitSave').onclick=e=>WaizUX.run({
    trigger:e.currentTarget,label:'Saving',done:'Design saved',fail:'Could not save the design',
    task:async()=>{const r=await post({operation:'save_settings',...current()});
      if(!r.success)throw new Error(r.message||'Failed.');$('whOrbitMsg').textContent='Saved — the hub shows this design now.';return r;},
  });
  frame();
}
/* ====================================================== PREVIEW ========= */
async function paintPreview(){
  const box=$('whPreviewBody');
  const j=await post({operation:'safety'});
  box.innerHTML=`<div class="wh-preview-wrap">
    <div class="wh-phone"><iframe id="whFrame" src="${HUB}/index.php?preview=1&demo=1"
         title="Waiz Earn hub preview" loading="lazy"></iframe></div>
    <div class="wh-safety">
      <div class="modal-section-title"><span>Layout safety check</span><small>${j.apps} active apps</small></div>
      <div class="wh-checks">${(j.checks||[]).map(c=>`
        <div class="wh-check ${c.ok?'ok':(c.warn?'warn':'bad')}">
          <i>${c.ok?'✓':(c.warn?'!':'✕')}</i>
          <span><b>${esc(c.label)}</b><small>${esc(c.detail)}</small></span>
        </div>`).join('')}</div>

      <div class="modal-section-title"><span>Stage stress test</span><small>Force an app count to prove it lays out</small></div>
      <div class="wh-stress">${[3,4,5,6,7].map(n=>`<button class="rc-act" type="button" data-stress="${n}">${n} apps</button>`).join('')}
        <button class="rc-act" type="button" data-stress="purse">Signed in</button></div>
      <p class="wh-note" id="whStressOut">Pick a count to reload the frame with that many cards.</p>
    </div>
  </div>`;

  box.querySelectorAll('[data-stress]').forEach(b=>b.onclick=()=>{
    const v=b.dataset.stress;
    const q=v==='purse'?'&purse=1':`&apps=${v}`;
    $('whFrame').src=`${HUB}/index.php?preview=1&demo=1${q}`;
    $('whStressOut').textContent=v==='purse'
      ? 'Showing the signed-in layout: balance card, per-app amounts and your rank.'
      : `Showing ${v} apps. Past the ceiling the chooser becomes a horizontal snap rail rather than growing taller.`;
  });
}

/* ====================================================== hub bot ======= */
/* The hub's own bot (owner, 2026-12-19: "that mini app hub we will transfer to the ChooseWaizEarn_Bot"). api/hub-bot.php
   saves the token (checked with getMe; it never comes back here), connects the webhook and moves the hub — or back. */
const UXK=()=>window.WaizUX||null;
const botApi=async(action,body)=>{
  const r=await fetch('api/hub-bot.php?do='+encodeURIComponent(action),body
    ?{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify({...body,csrf_token:CSRF})}
    :{credentials:'same-origin'});
  let j=null;try{j=await r.json();}catch(_){}
  if(!j)throw new Error('The server did not answer. Try again.');
  return j;
};
const botAsk=async(o)=>{const ux=UXK();if(ux&&ux.confirm){const r=await ux.confirm(o);return !!(r&&r.confirmed);}return window.confirm(o.title);};
const botSay=(title,type,message)=>{const ux=UXK();if(ux&&ux.toast)ux.toast({type:type||'success',title,message:message||''});};
async function paintBot(){
  const j=await botApi('status');
  if(!j.success)throw new Error(j.message||'Could not read the hub bot.');
  drawBot(j.hub);
}
function drawBot(s,note){
  const box=$('whBotBody');
  const checks=s.checks||[], ok=k=>!!(checks.find(c=>c.key===k)||{}).ok;
  const target='@'+(s.saved?s.username:s.target), old='@'+s.old_bot;
  const needOk=s.saved&&checks.filter(c=>c.need).every(c=>c.ok);
  box.innerHTML=`<div class="whb">
    <div class="whb-route" role="img" aria-label="${s.moved?esc(target)+' opens the hub':esc(old)+' opens the hub now'}">
      <div class="whb-node${s.moved?'':' on'}"><small>${s.moved?'BEFORE':'OPENS THE HUB NOW'}</small><b>${esc(old)}</b></div>
      <span class="whb-arrow" aria-hidden="true">→</span>
      <div class="whb-node${s.moved?' on':''}"><small>${s.moved?'OPENS THE HUB NOW':'HUB BOT'}</small><b>${esc(target)}</b></div>
    </div>
    <p class="wh-note">${s.moved
      ?`Moved ${esc(s.moved_at)}. Every hub link — Choose App, agent invite links, the invite card's Forward, tutorials and rankings — opens <b>${esc(target)}</b>. Links already shared with ${esc(old)} keep working.`
      :`The hub still opens on <b>${esc(old)}</b>. Work through the steps — players see no change until you press <b>Move the hub</b>, and you can move it back at any time.`}</p>
    <div class="whb-steps">
      <section class="whb-step${s.saved&&ok('token')?' done':''}"><h4>Bot token</h4>
        <p class="wh-note">${s.saved
          ?`Saved ${esc(s.saved_at)} · <b>@${esc(s.username)}</b>. The token stays on this server and is never shown again.`
          :`@BotFather › /mybots › <b>${esc(s.target)}</b> › API Token. It is checked with Telegram before it is saved.`}</p>
        <div class="whb-row"><input type="password" id="whHbToken" autocomplete="off" spellcheck="false" aria-label="Bot token"
            placeholder="${s.saved?'Paste a new token to replace it':'123456789:AA… from @BotFather'}"${s.moved?' disabled':''}>
          <button class="button ${s.saved?'ghost':'primary'}" type="button" id="whHbSave"${s.moved?' disabled':''}>${s.saved?'Replace':'Save token'}</button>
          ${s.saved&&!s.moved?'<button class="button ghost" type="button" id="whHbForget">Forget</button>':''}</div>
      </section>
      <section class="whb-step${needOk?' done':''}"><h4>Checks</h4>
        ${s.saved?`<ul class="whb-checks">${checks.map(c=>`<li class="${c.ok?'ok':''}${c.need?'':' opt'}"><i aria-hidden="true">${c.ok?'✓':(c.need?'✕':'!')}</i>
            <div><b>${esc(c.label)}</b>${c.need?'':'<em> · optional</em>'}<small>${esc(c.help)}</small></div></li>`).join('')}</ul>
          <div class="whb-row"><button class="button ghost" type="button" id="whHbRecheck">Check again</button></div>`
          :'<p class="wh-note">They appear once the token is saved: the token, the bot\'s Main Mini App (the hub) and its webhook.</p>'}
      </section>
      <section class="whb-step${ok('webhook')?' done':''}"><h4>Connect</h4>
        <p class="wh-note">Points the bot's webhook at <code>${esc(s.webhook_url)}</code>, so it answers <b>/start</b> and agent links (/start wpa_…), and publishes its command menu.</p>
        <div class="whb-row"><button class="button ${ok('webhook')?'ghost':'primary'}" type="button" id="whHbConnect"${s.saved?'':' disabled'}>${ok('webhook')?'Connect again':'Connect webhook'}</button></div>
      </section>
      <section class="whb-step${s.moved?' done':''}"><h4>${s.moved?'Moved':'Move the hub'}</h4>
        <p class="wh-note">${s.moved
          ?`To undo it, move the hub back: every link names ${esc(old)} again at once.`
          :`Possible when every required check is green. Keep ${esc(old)}'s Main Mini App on the hub for a few days after the move, so links already shared still land, before it becomes a game.`}</p>
        <div class="whb-row">${s.moved
          ?`<button class="button ghost" type="button" id="whHbBack">Move back to ${esc(old)}</button>`
          :`<button class="button primary" type="button" id="whHbMove"${s.ready?'':' disabled'}>Move the hub to ${esc(target)}</button>`}
          <span class="form-message${note&&note.bad?' error':''}" id="whHbMsg" role="status">${note?esc(note.text):''}</span></div>
      </section>
    </div>
    <div class="modal-section-title"><span>Links</span><small>${s.moved?'What players open now':'What players open after the move'}</small></div>
    <div class="whb-links">${(s.links||[]).map(l=>`<div class="whb-link"><span>${esc(l.label)}</span><code title="${esc(l.url)}">${esc(String(l.url).replace('https://',''))}</code>
      <button class="button ghost" type="button" data-hb-copy="${esc(l.url)}">Copy</button></div>`).join('')}</div>
    <div class="modal-section-title"><span>Stays on ${esc(old)}</span><small>The move does not touch these</small></div>
    <ul class="whb-stays"><li>Its groups and channels — moderation, topics, /groupchats, auto-replies and announcements.</li>
      <li>Its subscribers and their updates.</li>
      <li>Agent links already shared (t.me/${esc(s.old_bot)}?start=wpa_…) still count for the agent; their Choose App opens the hub where it is now.</li></ul>
  </div>`;
  const msg=(text,bad)=>{const m=$('whHbMsg');if(m){m.textContent=text;m.className='form-message'+(bad?' error':'');}};
  const act=async(btn,action,body,done)=>{
    btn.disabled=true;msg('Working…');
    try{const j=await botApi(action,body);
      if(!j.success){msg(j.message||'That did not work.',true);botSay('Hub bot','error',j.message||'');btn.disabled=false;return;}
      drawBot(j.hub,{text:done});botSay(done,'success');}
    catch(e){msg(e.message||'Try again.',true);btn.disabled=false;}
  };
  box.querySelectorAll('[data-hb-copy]').forEach(b=>b.onclick=async()=>{
    try{await navigator.clipboard.writeText(b.dataset.hbCopy);b.textContent='Copied';setTimeout(()=>{b.textContent='Copy';},1400);}catch(_){b.textContent='Select it';}
  });
  const save=$('whHbSave');
  if(save)save.onclick=()=>{const f=$('whHbToken');const token=(f.value||'').trim();
    if(!token){msg('Paste the token from @BotFather first.',true);f.focus();return;}
    f.value='';act(save,'save',{token},'Token saved — now check and connect');};
  const forget=$('whHbForget');
  if(forget)forget.onclick=async()=>{if(!await botAsk({tone:'danger',icon:'alert',kicker:'HUB BOT',title:'Forget the saved token?',message:'The hub stays on '+old+'. You can save a token again later.',confirmText:'Forget'}))return;act(forget,'forget',{},'Token removed');};
  const re=$('whHbRecheck');if(re)re.onclick=()=>{re.disabled=true;paintBot().catch(e=>{msg(e.message,true);re.disabled=false;});};
  const con=$('whHbConnect');if(con)con.onclick=()=>act(con,'connect',{},'Webhook connected');
  const mv=$('whHbMove');
  if(mv)mv.onclick=async()=>{if(!await botAsk({tone:'primary',icon:'question',kicker:'MOVE THE HUB',title:'Open the hub on '+target+'?',
      message:'Choose App, agent invite links, the invite card\'s Forward, tutorials and rankings will name '+target+' from now on. Links already shared with '+old+' keep working.',confirmText:'Move the hub'}))return;
    act(mv,'move',{live:1},'The hub now opens on '+target);};
  const back=$('whHbBack');
  if(back)back.onclick=async()=>{if(!await botAsk({tone:'warn',icon:'alert',kicker:'MOVE BACK',title:'Open the hub on '+old+' again?',
      message:'Every hub link names '+old+' again at once. The saved token stays, so you can move again later.',confirmText:'Move back'}))return;
    act(back,'move',{live:0},'The hub opens on '+old+' again');};
}

/* ========================================================= wiring ======= */
const LOADERS={whOverview:paintOverview,whBot:paintBot,whApps:paintApps,whEarners:paintEarners,
               whTicker:paintTicker,whButtons:paintButtons,whSettings:paintSettings,whDesign:paintDesign,whPreview:paintPreview};

document.querySelectorAll('[data-wh-open]').forEach(b=>b.onclick=async()=>{
  const id=b.dataset.whOpen;
  $(id+'Body').innerHTML=skeleton;
  open(id);
  try{ await LOADERS[id](); }
  catch(err){ $(id+'Body').innerHTML=`<div class="wh-empty bad"><b>Could not load that section</b><span>${esc(err.message||'Try again.')}</span></div>`; }
});
})();
</script>
<?php endif ?>

/*
 * Orbit Command — hub interactions (2026-11-04, waiz-orbit-command/prompt.md).
 *
 * The page is complete without this file. It adds:
 *  - one authoritative selectedAppId: a tab activation sets the tab state, the panel's labels, the launch link
 *    and the theme together; the old card content is inert while it fades, so a tap can never open the app
 *    whose title just left. Scenes and card art are decoded off-thread and a request token drops stale ones;
 *    at most two scene layers exist at any time;
 *  - the Telegram bridge (one adapter, capability checks, plain-browser fallback), launch logging, Back button
 *    for the sheets;
 *  - Effects Auto / Reduced / Off, sound (off by default) and haptics, ambient pause when hidden or inactive.
 */

const root = document.documentElement;
const boot = (() => { try { return JSON.parse(document.getElementById('ocBoot')?.textContent || '{}'); } catch { return {}; } })();
const apps = Array.isArray(boot.apps) ? boot.apps : [];
const byId = new Map(apps.map((a) => [a.id, a]));
let tg = window.Telegram?.WebApp || null;
const mqReduce = matchMedia('(prefers-reduced-motion: reduce)');
const store = {
  get(k) { try { return localStorage.getItem(k); } catch { return null; } },
  set(k, v) { try { localStorage.setItem(k, v); } catch { /* private mode */ } },
};
const $ = (s, c = document) => c.querySelector(s);
const $$ = (s, c = document) => Array.from(c.querySelectorAll(s));

/* ------------------------------------------------------------ Telegram --- */
const tgAtLeast = (v) => { try { return !!tg && typeof tg.isVersionAtLeast === 'function' && tg.isVersionAtLeast(v); } catch { return false; } };
function tgSetup() {
  if (!tg) return;
  try { tg.expand?.(); } catch { /* older clients */ }
  if (tgAtLeast('6.1')) { try { tg.setHeaderColor('#060a14'); tg.setBackgroundColor('#060a14'); } catch { /* optional */ } }
  if (tgAtLeast('7.10')) { try { tg.setBottomBarColor?.('#060a14'); } catch { /* optional */ } }
  try { tg.onEvent?.('activated', () => setPaused(false)); tg.onEvent?.('deactivated', () => setPaused(true)); } catch { /* optional */ }
}
function openLink(url, type) {
  if (!url) return;
  if (tg && type !== 'local') {
    try {
      if (/^https:\/\/(t|telegram)\.me\//i.test(url) && typeof tg.openTelegramLink === 'function') { tg.openTelegramLink(url); return; }
      if (/^https?:/i.test(url) && typeof tg.openLink === 'function') { tg.openLink(url); return; }
    } catch { /* fall back to navigation */ }
  }
  location.href = url;
}
function logLaunch(slug) {
  if (!slug || boot.preview) return;
  try {
    fetch(`${boot.base || '.'}/api/launch.php`, {
      method: 'POST', credentials: 'same-origin', keepalive: true,
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ slug, initData: tg?.initData || '' }),
    }).catch(() => {});
  } catch { /* logging never blocks a launch */ }
}

/* --------------------------------------------------------- preferences --- */
function effectsPref() { const v = store.get('oc_effects'); return v === 'reduced' || v === 'off' ? v : 'auto'; }
function applyEffects() {
  const p = effectsPref();
  const operator = ['full', 'reduced', 'off'].includes(boot.effects) ? boot.effects : 'off';
  const lighter = mqReduce.matches || window.WaizWorlds?.light();
  root.toggleAttribute('data-wz-auto-lite', p === 'auto' && operator === 'full' && !!lighter && !mqReduce.matches);
  root.dataset.effects = p === 'auto' ? (lighter && operator === 'full' ? 'reduced' : operator) : p;
}
const motionOK = () => root.dataset.effects === 'full' && !mqReduce.matches && !window.WaizWorlds?.light();
const soundOn = () => store.get('oc_sound') === 'on';
const hapticsOn = () => store.get('oc_haptics') !== 'off';
let audio = null;
function tick() {
  if (!soundOn()) return;
  try {
    audio = audio || new (window.AudioContext || window.webkitAudioContext)();
    const o = audio.createOscillator(), g = audio.createGain(), t = audio.currentTime;
    o.type = 'sine'; o.frequency.setValueAtTime(880, t); o.frequency.exponentialRampToValueAtTime(1320, t + 0.06);
    g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.05, t + 0.01); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.12);
    o.connect(g).connect(audio.destination); o.start(t); o.stop(t + 0.14);
  } catch { /* sound is optional */ }
}
function feedback() {
  tick();
  if (hapticsOn()) { try { tg?.HapticFeedback?.selectionChanged?.(); } catch { /* optional */ } }
}
function setPaused(p) { if (p) root.dataset.paused = ''; else delete root.dataset.paused; }
document.addEventListener('visibilitychange', () => setPaused(document.hidden));
mqReduce.addEventListener?.('change', applyEffects);

/* ------------------------------------------------------------- the tabs --- */
const tabs = $$('.oc-tab');
const plate = $('.oc-tab-plate');
const panel = $('#ocPanel');
const body = panel ? $('[data-card-body]', panel) : null;
let cardImg = panel ? $('.oc-card-img', panel) : null;
const mark = panel ? $('[data-card-mark]', panel) : null;
let selectedId = boot.selected || (apps[0] && apps[0].id) || '';
let token = 0;
const worlds = window.WaizWorlds?.mount($('.oc-scene'), panel, true);

const decoded = new Map();
const painted = new Set();
function decode(src, srcset, sizes, priority = 'auto') {
  const key = srcset || src;
  if (decoded.has(key)) return decoded.get(key);
  const img = new Image();
  img.decoding = 'async';
  img.fetchPriority = priority;
  if (sizes) img.sizes = sizes;
  if (srcset) img.srcset = srcset;
  img.src = src;
  const p = (img.decode ? img.decode() : new Promise((res, rej) => { img.onload = res; img.onerror = rej; })).then(() => { painted.add(key); return img; });
  p.catch(() => decoded.delete(key));
  decoded.set(key, p);
  return p;
}
// Keep the original responsive selection for the first rendered scene.
// Constrain secondary bitmaps on small-memory devices.
const compactArt = window.WaizWorlds?.light();
const phone = matchMedia('(max-width:480px)');
const smallArt = a => phone.matches || (compactArt && a.id !== boot.selected);
const sceneSet = a => smallArt(a) ? a.bg['640'] + ' 640w' :
  a.bg['640'] + ' 640w, ' + a.bg['960'] + ' 960w, ' + a.bg['1600'] + ' 1600w';
const cardSet = a => smallArt(a) ? a.card['720'] + ' 720w' :
  a.card['720'] + ' 720w, ' + a.card['1280'] + ' 1280w';
const SCENE_SIZES = '(min-width: 760px) 720px, 100vw';
const CARD_SIZES = '(min-width: 760px) 680px, calc(100vw - 32px)';

function el(tag, cls, text) { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; }
function iconClone(selector) { const n = document.querySelector(selector); return n ? n.cloneNode(true) : null; }

function fill(app) {
  if (!body) return;
  $('[data-card-title]', body).textContent = app.name;
  $('[data-card-sub]', body).textContent = app.sub;
  let badge = $('[data-card-badge]', panel);
  if (app.badge) {
    if (!badge) { badge = el('span', 'oc-badge'); badge.dataset.cardBadge = ''; panel.insertBefore(badge, body); }
    badge.textContent = app.badge;
  } else badge?.remove();
  const act = $('[data-card-act]', body);
  const cta = $('.oc-cta', act);
  if (app.live) {
    let link = cta;
    if (!link) {
      link = el('a', 'oc-cta');
      link.dataset.launch = '';
      link.rel = 'noopener';
      link.dataset.linkType = boot.demo ? 'local' : 'telegram';
      link.append(iconClone('.oc-dock-main svg') || '', el('span', '', boot.cta || 'Open app'), iconClone('.oc-menu-list .go') || '');
      act.replaceChildren(link);
    }
    link.href = app.url;
    link.dataset.slug = app.slug;
    link.setAttribute('aria-label', `${boot.cta || 'Open app'} — ${app.name}`);
  } else {
    const p = el('p', 'oc-status');
    p.setAttribute('role', 'status');
    p.append(el('b', '', app.statusLine || 'Coming soon'));
    if (app.until && app.until * 1000 > Date.now()) { const s = el('span'); s.dataset.countdown = String(app.until); p.append(' ', s); }
    act.replaceChildren(p);
    countdowns();
  }
  if (mark) {
    // Reuse the matching tab icon until the full-size logo is decoded.
    const thumb = tabs.find(t => t.dataset.app === app.id)?.querySelector('img');
    if (!painted.has(app.logo) && thumb?.naturalWidth) {
      mark.src = thumb.currentSrc || thumb.src;
      mark.style.visibility = '';
    } else {
      mark.style.visibility = 'hidden';
    }
    if (app.logo) decode(app.logo, '', '', 'high').then(img => {
      if (selectedId !== app.id) return;
      mark.src = img.src;
      mark.style.visibility = '';
    }).catch(() => { /* Keep the tab icon if the full logo is unavailable. */ });
  }
  if (!observeSize || panel.classList.contains('is-tall')) checkTallSoon();
}

function renderCard(app, my, direction) {
  if (!body) return;
  // Commit label, availability, destination and mark together even on a slow connection.
  fill(app);
  worlds?.switchTo(app.id, direction, panel);
  if (!cardImg) return;
  const art = decode(app.card['720'], cardSet(app), CARD_SIZES, 'high');
  const pending = !painted.has(cardSet(app));
  panel.classList.toggle('oc-await-art', pending);
  if (pending) cardImg.style.visibility = 'hidden';
  art.then(img => {
    if (my !== token) return;
    panel.classList.remove('oc-await-art');
    img.className = 'oc-card-img';
    img.alt = ''; img.width = 720; img.height = 330;
    img.style.visibility = '';
    if (cardImg !== img) {
      (cardImg.closest('picture') || cardImg).replaceWith(img);
      cardImg = img;
    }
  }).catch(() => { if (my === token) cardImg.style.visibility = 'hidden'; });
}

let sceneFade;
function swapScene(app, my) {
  const scene = $('.oc-scene');
  if (!scene) return;
  decode(app.bg['960'], sceneSet(app), SCENE_SIZES, 'high').then(next => {
    if (my !== token) return;
    const olds = $$('.oc-scene-img', scene);
    const base = sceneFade && (sceneFade.effect?.getComputedTiming().progress || 0) < .5 ? olds[0] : olds.at(-1);
    sceneFade?.cancel();
    sceneFade = null;
    for (const old of olds) if (old !== base) (old.closest('picture') || old).remove();
    if (next === base) return;
    next.alt = ''; next.width = 960; next.height = 540;
    next.className = 'oc-scene-img is-on';
    scene.insertBefore(next, $('.oc-atmo', scene));
    const cinematic = motionOK();
    if (base && (cinematic || (root.hasAttribute('data-wz-auto-lite') && !mqReduce.matches)) && next.animate) {
      const current = sceneFade = next.animate([{opacity:0}, {opacity:1}],
        {duration:cinematic ? 380 : 190, easing:'cubic-bezier(.22,.8,.32,1)'});
      current.onfinish = () => {
        if (sceneFade !== current) return;
        sceneFade = null;
        (base.closest('picture') || base).remove();
      };
    } else if (base) (base.closest('picture') || base).remove();
  }).catch(() => {
    if (my !== token) return;
    sceneFade?.cancel();
    sceneFade = null;
    $$('.oc-scene-img', scene).forEach(old => (old.closest('picture') || old).remove());
  });
}

function select(id, { user = false, focus = false, swipe = 0 } = {}) {
  const app = byId.get(id);
  if (!app) return;
  const same = id === selectedId;
  const direction = swipe || (apps.indexOf(app) >= apps.indexOf(byId.get(selectedId)) ? 1 : -1);
  selectedId = id;
  // A second tap on the incoming tab must not cancel its pending image decode or content swap.
  const my = same ? token : ++token;
  tabs.forEach((t, i) => {
    const on = t.dataset.app === id;
    t.setAttribute('aria-selected', on ? 'true' : 'false');
    t.tabIndex = on ? 0 : -1;
    if (on) {
      plate?.style.setProperty('--i', String(i));
      panel?.setAttribute('aria-labelledby', t.id);
      if (focus) t.focus({ preventScroll: true });
    }
  });
  root.dataset.app = id;
  if (!same) {
    renderCard(app, my, direction);
    swapScene(app, my);
    if (tabs.length < 4 && motionOK()) plate?.querySelector('b')?.animate?.(
      [{transform:'translateX(-120%)'},{transform:'translateX(120%)'}], {duration:400});
  }
  if (user) {
    feedback();
    try { document.cookie = `oc_app=${encodeURIComponent(app.slug)}; Max-Age=15552000; Path=/; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`; } catch { /* optional */ }
    try { const u = new URL(location.href); u.searchParams.set('app', app.slug); history.replaceState(history.state, '', u); } catch { /* optional */ }
  }
}

tabs.forEach((t) => {
  t.addEventListener('click', (e) => {
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.button > 0) return;
    e.preventDefault();
    select(t.dataset.app, { user: true });
  });
  t.addEventListener('keydown', (e) => {
    const i = tabs.indexOf(t);
    let n = -1;
    if (e.key === 'ArrowRight') n = (i + 1) % tabs.length;
    else if (e.key === 'ArrowLeft') n = (i - 1 + tabs.length) % tabs.length;
    else if (tabs.length > 3 && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
      const cols = Number(getComputedStyle(t.closest('.oc-tabs')).getPropertyValue('--n'));
      if (cols >= tabs.length) return;
      n = i >= cols ? i - cols : Math.min(i + cols, tabs.length - 1);
    }
    else if (e.key === 'Home') n = 0;
    else if (e.key === 'End') n = tabs.length - 1;
    else if (e.key === ' ' ) { e.preventDefault(); select(t.dataset.app, { user: true }); return; }
    if (n < 0) return;
    e.preventDefault();
    select(tabs[n].dataset.app, { user: true, focus: true });
  });
});
// Swipe the artwork without taking over scrolling, zoom or a launch button.
if (panel && tabs.length > 1) {
  let drag = null;
  panel.addEventListener('pointerdown', e => {
    if (e.pointerType !== 'touch' || !e.isPrimary || e.target.closest('a, button, input')) return;
    drag = {id:e.pointerId, x:e.clientX, y:e.clientY, active:false, motion:motionOK()};
  });
  panel.addEventListener('pointermove', e => {
    if (!drag || drag.id !== e.pointerId) return;
    const dx = e.clientX - drag.x, dy = e.clientY - drag.y;
    if (!drag.active) {
      if (Math.max(Math.abs(dx), Math.abs(dy)) < 8) return;
      if (Math.abs(dx) <= Math.abs(dy) * 1.2) { drag = null; return; }
      drag.active = true;
      panel.classList.add('oc-dragging');
    }
    if (drag.motion) panel.style.translate = Math.min(44, Math.max(-44, dx * .24)) + 'px 0';
  });
  function release(e) {
    if (!drag || drag.id !== e.pointerId) return;
    const from = drag;
    drag = null;
    if (!from.active) return;
    panel.classList.remove('oc-dragging');
    panel.style.removeProperty('translate');
    const dx = e.clientX - from.x;
    if (e.type !== 'pointerup' || Math.abs(dx) < 42) return;
    const step = dx < 0 ? 1 : -1;
    const i = tabs.findIndex(t => t.dataset.app === selectedId);
    select(tabs[(i + step + tabs.length) % tabs.length].dataset.app, {user:true, swipe:step});
  }
  for (const type of ['pointerup','pointercancel','lostpointercapture']) panel.addEventListener(type, release);
}

const initialIndex = tabs.findIndex((t) => t.dataset.app === selectedId);
if (plate && initialIndex >= 0) plate.style.setProperty('--i', String(initialIndex));

// Same queue as the homepage. Skip nonessential downloads on metered connections.
function warmApp(index) {
  const a = apps[index];
  return Promise.all([
    decode(a.bg['960'], sceneSet(a), SCENE_SIZES, 'low'),
    decode(a.card['720'], cardSet(a), CARD_SIZES, 'low'),
    decode(a.logo, '', '', 'low'),
  ]);
}
window.WaizWorlds?.prepare(apps.length, Math.max(0, initialIndex), warmApp);

/* Enlarged text that no longer fits the art's ratio switches the card to its CSS frame. Measured in the normal
   layout first and decided in the same task, so nothing flashes and the two layouts cannot flip back and forth. */
function checkTall() {
  if (!panel) return;
  panel.classList.remove('is-tall');
  const w = panel.offsetWidth, h = panel.offsetHeight;
  if (w && h > (w * 330 / 720) * 1.04) panel.classList.add('is-tall');
}
let tallTimer = 0;
const checkTallSoon = () => { clearTimeout(tallTimer); tallTimer = setTimeout(checkTall, 150); };
addEventListener('resize', checkTallSoon, { passive: true });
document.fonts?.ready?.then(checkTall);
const observeSize = panel && 'ResizeObserver' in window ? new ResizeObserver(([entry]) => {
  const {width, height} = entry.contentRect;
  if (width && height > width * 330 / 720 * 1.04) panel.classList.add('is-tall');
}) : null;
if (observeSize) observeSize.observe(panel);

/* The frame's two travelling lights follow its outline in real pixels (cut corners top-left and bottom-right). */
const frame = $('.oc-shell-frame'), edge = $('[data-oc-edge]');
if (frame && edge && 'ResizeObserver' in window) {
  new ResizeObserver(() => {
    const w = frame.offsetWidth, h = frame.offsetHeight, c = 20;
    if (!w || !h) return;
    edge.setAttribute('viewBox', `0 0 ${w} ${h}`);
    const d = `M${c} .75H${w - .75}V${h - c}L${w - c} ${h - .75}H.75V${c}Z`;
    edge.querySelectorAll('path').forEach((pa) => pa.setAttribute('d', d));
  }).observe(frame);
}

/* A slight lean toward a fine pointer (at most 1.5°), never on touch, never with reduced effects. */
if (panel && matchMedia('(hover: hover) and (pointer: fine)').matches) {
  panel.addEventListener('pointermove', (e) => {
    if (!motionOK() || panel.classList.contains('is-tall')) return;
    const r = panel.getBoundingClientRect();
    const x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
    panel.style.setProperty('--ry', `${(x * 3).toFixed(2)}deg`);
    panel.style.setProperty('--rx', `${(-y * 3).toFixed(2)}deg`);
  });
  panel.addEventListener('pointerleave', () => { panel.style.removeProperty('--rx'); panel.style.removeProperty('--ry'); });
}

/* --------------------------------------------------------------- links --- */
document.addEventListener('click', (e) => {
  const a = e.target.closest?.('a[data-link-type]');
  if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.button > 0) return;
  if (a.hasAttribute('data-launch')) logLaunch(a.dataset.slug);
  if (a.dataset.linkType === 'local') return; // demo links: ordinary navigation
  e.preventDefault();
  openLink(a.href, a.dataset.linkType);
});

/* -------------------------------------------------------------- sheets --- */
let opener = null;
const backHandler = () => { const d = $('dialog.oc-sheet[open]'); if (d) closeSheet(d); };
function openSheet(id) {
  const d = document.getElementById(id);
  if (!d || typeof d.showModal !== 'function') return;
  $$('dialog.oc-sheet[open]').forEach((x) => { if (x !== d) closeSheet(x, true); });
  if (d.open) return;
  opener = opener || document.activeElement;
  d.showModal();
  $$(`[aria-controls="${id}"]`).forEach((b) => b.setAttribute('aria-expanded', 'true'));
  $('[data-close-sheet]', d)?.focus();
  if (tg?.BackButton && tgAtLeast('6.1')) { try { tg.BackButton.onClick(backHandler); tg.BackButton.show(); } catch { /* optional */ } }
}
function closeSheet(d, immediate = false) {
  if (!d?.open) return;
  const finish = () => { d.classList.remove('is-closing'); if (d.open) d.close(); };
  if (immediate || root.dataset.effects === 'off' || mqReduce.matches) finish();
  else { d.classList.add('is-closing'); setTimeout(finish, 180); }
}
$$('dialog.oc-sheet').forEach((d) => {
  d.addEventListener('cancel', (e) => { e.preventDefault(); closeSheet(d); });
  d.addEventListener('click', (e) => { if (e.target === d) closeSheet(d); });
  d.addEventListener('close', () => {
    $$(`[aria-controls="${d.id}"]`).forEach((b) => b.setAttribute('aria-expanded', 'false'));
    if (!$('dialog.oc-sheet[open]')) {
      if (tg?.BackButton && tgAtLeast('6.1')) { try { tg.BackButton.offClick(backHandler); tg.BackButton.hide(); } catch { /* optional */ } }
      if (opener && opener.isConnected) opener.focus({ preventScroll: true });
      opener = null;
    }
  });
});
document.addEventListener('click', (e) => {
  const o = e.target.closest?.('[data-open-sheet]');
  if (o) { e.preventDefault(); openSheet(o.dataset.openSheet); return; }
  const c = e.target.closest?.('[data-close-sheet]');
  if (c) closeSheet(c.closest('dialog'));
});

/* Preferences in the menu. */
const fx = $$('input[name="ocEffects"]');
fx.forEach((r) => { r.checked = r.value === effectsPref(); r.addEventListener('change', () => { if (r.checked) { store.set('oc_effects', r.value); applyEffects(); } }); });
const snd = $('input[name="ocSound"]');
if (snd) { snd.checked = soundOn(); snd.addEventListener('change', () => { store.set('oc_sound', snd.checked ? 'on' : 'off'); if (snd.checked) tick(); }); }
const hap = $('input[name="ocHaptics"]');
if (hap) { hap.checked = hapticsOn(); hap.addEventListener('change', () => store.set('oc_haptics', hap.checked ? 'on' : 'off')); }

/* ----------------------------------------------------- figures and lines --- */
function money() {
  const n = $('.oc-pay-amt[data-amount]');
  if (!n) return;
  const v = Number(n.dataset.amount), cur = n.dataset.currency || 'PHP';
  if (!Number.isFinite(v) || v < 0) { n.textContent = '—'; return; }
  let fmt;
  try { fmt = new Intl.NumberFormat(navigator.language || 'en', { style: 'currency', currency: cur, minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
  catch { return; /* keep the server's label */ }
  if (!motionOK() || v === 0) { n.textContent = fmt.format(v); return; }
  const t0 = performance.now(), dur = 1100;
  const step = (now) => {
    const k = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - k, 3);
    n.textContent = fmt.format(k < 1 ? v * e : v);
    if (k < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
}
let cdTimer = 0;
function countdowns() {
  const nodes = $$('[data-countdown]');
  clearInterval(cdTimer);
  if (!nodes.length) return;
  const run = () => nodes.forEach((n) => {
    const s = Math.max(0, Math.floor(Number(n.dataset.countdown) - Date.now() / 1000));
    if (!s) { n.textContent = '· opening…'; if (!n.dataset.reloading) { n.dataset.reloading = '1'; setTimeout(() => location.reload(), 900); } return; }
    const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60);
    n.textContent = '· back in ' + (d ? `${d}d ${h}h` : h ? `${h}h ${m}m` : `${m}m ${s % 60}s`);
  });
  run();
  cdTimer = setInterval(run, 1000);
}
function promo() {
  const lines = Array.isArray(boot.ticker) ? boot.ticker : [];
  const t = $('#ocPromoText');
  if (!t || lines.length < 2) return;
  let i = 0;
  setInterval(() => {
    if (document.hidden || root.dataset.effects === 'off') return;
    i = (i + 1) % lines.length;
    if (!motionOK()) { t.textContent = lines[i]; return; }
    t.classList.add('is-swap');
    setTimeout(() => { t.textContent = lines[i]; t.classList.remove('is-swap'); }, 260);
  }, 6500);
}

/* ---------------------------------------------------------------- start --- */
applyEffects();
if (!observeSize) checkTall();
money();
countdowns();
promo();
setPaused(document.hidden);
// Paint and bind the controls independently of the third-party script.
// Deferred startapp handlers still follow the bridge in document order.
function attachBridge() {
  tg = window.Telegram?.WebApp || null;
  if (!tg) return;
  tgSetup();
  try { tg.onEvent?.('viewportChanged', checkTallSoon); } catch { /* optional */ }
  if ($('dialog.oc-sheet[open]') && tgAtLeast('6.1')) {
    try { tg.BackButton?.onClick(backHandler); tg.BackButton?.show(); } catch { /* optional */ }
  }
  try { tg.ready?.(); } catch { /* older clients */ }
}
if (tg) attachBridge();
else $('#ocBridge')?.addEventListener('load', attachBridge, {once:true});

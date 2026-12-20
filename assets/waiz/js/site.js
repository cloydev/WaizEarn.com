/*
 * Waiz Earn — site shell (ES module, deferred by the browser).
 *
 * Every public page loads this one file. It owns preferences, the two dialogs,
 * the header state, reveal-on-scroll, Back links and countdowns, then imports
 * the page's own modules listed in <html data-modules>. Modules never import
 * each other (a bare import would drop the ?v= version and run a second copy);
 * they share state through window.Waiz instead.
 *
 * Storage keys (all localStorage, all listed on cookies.php):
 *   waiz_theme_mode  system | dark | light   (waiz_theme mirrors dark | light for older pages)
 *   waiz_textsize    default | large | larger
 *   waiz_contrast    normal | high
 *   waiz_motion      normal | reduced
 *   waiz_underline   off | on
 *   waiz_effects     full | reduced | off     (new 2026-11-04; off by default 2026-11-05, full by default again since 2026-12-08)
 *   waiz_sound       off | on                 (new 2026-11-04, off by default)
 */

const root = document.documentElement;
const VERSION = new URL(import.meta.url).searchParams.get('v') || '1';
const $ = (s, c = document) => c.querySelector(s);
const $$ = (s, c = document) => Array.from(c.querySelectorAll(s));

const store = {
  get(k) { try { return localStorage.getItem(k); } catch { return null; } },
  set(k, v) { try { localStorage.setItem(k, v); } catch { /* private mode: the page still works */ } },
  del(k) { try { localStorage.removeItem(k); } catch { /* ignore */ } },
};

let i18n = {};
try { i18n = JSON.parse($('#waizI18n')?.textContent || '{}'); } catch { i18n = {}; }
const tr = (key, vars = {}) => String(i18n[key] ?? key).replace(/:(\w+)/g, (m, k) => (k in vars ? vars[k] : m));

/* ---------------------------------------------------------------- prefs --- */
const mqReduce = matchMedia('(prefers-reduced-motion: reduce)');
const mqLight = matchMedia('(prefers-color-scheme: light)');
const ATTRS = [
  ['textsize', 'waiz_textsize', 'data-textsize', 'default'],
  ['contrast', 'waiz_contrast', 'data-contrast', 'normal'],
  ['motion', 'waiz_motion', 'data-motion', 'normal'],
  ['underline', 'waiz_underline', 'data-underline', 'off'],
  ['effects', 'waiz_effects', 'data-effects', 'full'],
];
/* Effects: full unless this phone could not keep up with them (shared/waiz-motion.js keeps that verdict for a week);
   a mode chosen in Preferences always wins. */
const autoEffects = () => {
  if (root.dataset.modules?.split(' ').includes('chooser')) return 'full';
  try { const w = Number(localStorage.getItem('wm-weak')); return w > 0 && Date.now() - w < 6048e5 ? 'off' : 'full'; } catch { return 'full'; }
};

/* ?theme=light|dark renders one theme for review without saving it; a choice in Preferences ends the override. */
let themeOverride = (() => { const q = new URLSearchParams(location.search).get('theme'); return q === 'light' || q === 'dark' ? q : ''; })();
const prefs = {
  themeMode() { return themeOverride || store.get('waiz_theme_mode') || store.get('waiz_theme') || 'dark'; },
  motionOK() { return !mqReduce.matches && root.getAttribute('data-motion') !== 'reduced'; },
  effects() { return this.motionOK() ? (root.getAttribute('data-effects') || 'full') : 'off'; },
  /* Things that move by themselves (carousel turns, slideshow, scene fades) need motion AND effects. */
  autoMotion() { return this.motionOK() && this.effects() !== 'off'; },
  soundOn() { return store.get('waiz_sound') === 'on'; },
};

function applyTheme() {
  const mode = prefs.themeMode();
  const resolved = mode === 'system' ? (mqLight.matches ? 'light' : 'dark') : (mode === 'light' ? 'light' : 'dark');
  if (root.dataset.theme !== resolved) root.setAttribute('data-theme', resolved);
  const meta = $('#themeColorMeta');
  if (meta) meta.setAttribute('content', resolved === 'light' ? '#F7F3EC' : '#050914');
}

function applyAttr(storeKey, attr, def) {
  const v = store.get(storeKey);
  // The lite styles key on data-effects="off", so effects keep their attribute even at the default.
  if (attr === 'data-effects') {
    const mode = v || autoEffects();
    if (root.dataset.effects !== mode) root.setAttribute(attr, mode);
    return;
  }
  if (v && v !== def) root.setAttribute(attr, v); else root.removeAttribute(attr);
}

function applyAll() {
  applyTheme();
  ATTRS.forEach(([, k, a, d]) => applyAttr(k, a, d));
  syncForm();
  syncChips();
  document.dispatchEvent(new CustomEvent('waiz:prefs', { detail: { effects: prefs.effects(), motion: prefs.motionOK(), sound: prefs.soundOn() } }));
}

root.addEventListener('wm:weak', () => { if (!store.get('waiz_effects')) applyAll(); });

const form = $('[data-prefs-form]');
function syncForm() {
  if (!form) return;
  const set = (name, value) => { const r = form.querySelector(`input[name="${name}"][value="${value}"]`); if (r) r.checked = true; };
  set('theme', prefs.themeMode());
  set('textsize', store.get('waiz_textsize') || 'default');
  set('effects', store.get('waiz_effects') || autoEffects());
  const sw = (name, on) => { const c = form.querySelector(`input[name="${name}"]`); if (c) c.checked = on; };
  sw('contrast', store.get('waiz_contrast') === 'high');
  sw('motion', store.get('waiz_motion') === 'reduced');
  sw('underline', store.get('waiz_underline') === 'on');
  sw('sound', prefs.soundOn());
  const note = form.querySelector('[data-effects-note]');
  if (note) note.textContent = mqReduce.matches ? tr('effects_forced') : tr('effects_note');
  form.querySelectorAll('input[name="effects"]').forEach((r) => { r.disabled = mqReduce.matches; });
}

function syncChips() {
  const mode = prefs.themeMode();
  const themeChip = $('[data-chip="theme"] span');
  if (themeChip) themeChip.textContent = tr('theme_chip', { mode: tr('theme_' + mode) });
  const fx = $('[data-chip="effects"] span');
  if (fx) fx.textContent = tr('effects_chip', { mode: tr('effects_' + prefs.effects()).toLowerCase() });
  const snd = $('[data-chip="sound"]');
  if (snd) { snd.toggleAttribute('data-on', prefs.soundOn()); const s = snd.querySelector('span'); if (s) s.textContent = prefs.soundOn() ? tr('sound_on') : tr('sound_off'); }
}

form?.addEventListener('change', (e) => {
  const t = e.target;
  if (!(t instanceof HTMLInputElement)) return;
  switch (t.name) {
    case 'theme': themeOverride = ''; store.set('waiz_theme_mode', t.value); if (t.value !== 'system') store.set('waiz_theme', t.value); break;
    case 'textsize': store.set('waiz_textsize', t.value); break;
    case 'effects': store.set('waiz_effects', t.value); break;
    case 'contrast': store.set('waiz_contrast', t.checked ? 'high' : 'normal'); break;
    case 'motion': store.set('waiz_motion', t.checked ? 'reduced' : 'normal'); break;
    case 'underline': store.set('waiz_underline', t.checked ? 'on' : 'off'); break;
    case 'sound': store.set('waiz_sound', t.checked ? 'on' : 'off'); if (t.checked) window.Waiz.sound?.unlock?.(); break;
    default: return;
  }
  applyAll();
});
$('[data-prefs-reset]')?.addEventListener('click', () => {
  ['waiz_theme_mode', 'waiz_theme', 'waiz_textsize', 'waiz_contrast', 'waiz_motion', 'waiz_underline', 'waiz_effects', 'waiz_sound'].forEach((k) => store.del(k));
  applyAll();
  const s = $('[data-prefs-status]');
  if (s) s.textContent = tr('reset_done');
});
mqLight.addEventListener?.('change', () => { if (prefs.themeMode() === 'system') applyTheme(); });
mqReduce.addEventListener?.('change', applyAll);

/* -------------------------------------------------------------- dialogs --- */
const reduceNow = () => !prefs.motionOK();
let openerStack = [];

function openDialog(id, focusSection) {
  const dlg = document.getElementById(id);
  if (!dlg || typeof dlg.showModal !== 'function') return;
  // One sheet at a time: opening preferences from the menu replaces the menu.
  $$('dialog.sheet[open]').forEach((d) => { if (d !== dlg) closeDialog(d, true); });
  if (dlg.open) return;
  openerStack.push(document.activeElement);
  dlg.showModal();
  document.dispatchEvent(new CustomEvent('waiz:dialog', { detail: { open: true, id } }));
  $$(`[aria-controls="${id}"][aria-expanded]`).forEach((b) => b.setAttribute('aria-expanded', 'true'));
  let target = null;
  if (focusSection) {
    const sec = dlg.querySelector('#prefs-' + focusSection);
    if (sec) {
      sec.scrollIntoView({ block: 'start' });
      target = sec.querySelector('input:checked') || sec.querySelector('input, a, button');
    }
  }
  (target || dlg.querySelector('[data-close-dialog]'))?.focus();
}

function closeDialog(dlg, immediate = false) {
  if (!dlg?.open) return;
  const finish = () => {
    dlg.classList.remove('is-closing');
    if (dlg.open) dlg.close();
  };
  if (immediate || reduceNow()) { finish(); return; }
  dlg.classList.add('is-closing');
  setTimeout(finish, 190);
}

$$('dialog.sheet').forEach((dlg) => {
  dlg.addEventListener('close', () => {
    dlg.classList.remove('is-closing');
    $$(`[aria-controls="${dlg.id}"][aria-expanded]`).forEach((b) => b.setAttribute('aria-expanded', 'false'));
    const opener = openerStack.pop();
    if (opener && opener.isConnected && typeof opener.focus === 'function' && !$('dialog.sheet[open]')) opener.focus();
    document.dispatchEvent(new CustomEvent('waiz:dialog', { detail: { open: false, id: dlg.id } }));
  });
  // Escape: animate out instead of the instant native close.
  dlg.addEventListener('cancel', (e) => { e.preventDefault(); closeDialog(dlg); });
  // A click on the backdrop (outside the panel) closes.
  dlg.addEventListener('click', (e) => { if (e.target === dlg) closeDialog(dlg); });
});

document.addEventListener('click', (e) => {
  const opener = e.target.closest('[data-open-dialog]');
  if (opener) { e.preventDefault(); openDialog(opener.getAttribute('data-open-dialog'), opener.getAttribute('data-prefs-focus')); return; }
  const closer = e.target.closest('[data-close-dialog]');
  if (closer) { closeDialog(closer.closest('dialog')); return; }
  const menuLink = e.target.closest('[data-menu-link]');
  if (menuLink) {
    const dlg = menuLink.closest('dialog');
    // Same-page anchors close the menu first so the target is not hidden behind it.
    if (dlg) closeDialog(dlg, true);
  }
});

/* --------------------------------------------------------------- header --- */
const header = $('#siteHeader');
if (header) {
  let ticking = false;
  const update = () => { header.classList.toggle('is-stuck', window.scrollY > 8); ticking = false; };
  window.addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(update); } }, { passive: true });
  // Read the scroll position in the first frame, not while the page is still being built (scrollY forces a layout).
  requestAnimationFrame(update);

  // The bar's edge lights trace its outline in real pixels, so they travel at one speed all the way round.
  const bar = $('.hdr-inner', header), edge = $('[data-hdr-edge]', header);
  if (bar && edge && 'ResizeObserver' in window) {
    new ResizeObserver(() => {
      const w = bar.offsetWidth, h = bar.offsetHeight;
      if (!w || !h) return;
      const c = parseFloat(getComputedStyle(bar).getPropertyValue('--cut')) || 16;
      edge.setAttribute('viewBox', `0 0 ${w} ${h}`);
      const d = `M${c} .75H${w - c}L${w - .75} ${h / 2}L${w - c} ${h - .75}H${c}L.75 ${h / 2}Z`;
      edge.querySelectorAll('path').forEach((p) => p.setAttribute('d', d));
    }).observe(bar);
  }

  // A lit plate slides to the link under the pointer (or keyboard focus) and settles back on the current page.
  const nav = $('.hdr-nav', header);
  if (nav) {
    const ind = document.createElement('span');
    ind.className = 'nav-ind';
    ind.setAttribute('aria-hidden', 'true');
    nav.prepend(ind);
    let placed = false;
    const moveTo = (a) => {
      if (!a || !a.offsetWidth) { nav.classList.remove('has-ind'); return; }
      if (!placed) { // the first placement appears in place instead of sliding in from the left edge
        placed = true;
        ind.style.transition = 'none';
        requestAnimationFrame(() => requestAnimationFrame(() => { ind.style.transition = ''; }));
      }
      nav.style.setProperty('--ind-x', a.offsetLeft + 'px');
      nav.style.setProperty('--ind-w', a.offsetWidth + 'px');
      nav.classList.add('has-ind');
    };
    const settle = () => moveTo(nav.querySelector('a[aria-current]'));
    nav.addEventListener('pointerover', (e) => { const a = e.target.closest('a'); if (a) moveTo(a); });
    nav.addEventListener('pointerleave', settle);
    nav.addEventListener('focusin', (e) => { const a = e.target.closest('a'); if (a) moveTo(a); });
    nav.addEventListener('focusout', (e) => { if (!nav.contains(e.relatedTarget)) settle(); });
    if ('ResizeObserver' in window) new ResizeObserver(settle).observe(nav); else requestAnimationFrame(settle);
  }
}

/* ----------------------------------------------- Telegram button sparks --- */
/* A small burst of light where an "Open in Telegram" button is pressed. Decoration only. */
document.addEventListener('pointerdown', (e) => {
  const b = e.target.closest?.('.btn-tg');
  if (!b || prefs.effects() === 'off') return;
  const r = b.getBoundingClientRect();
  const burst = document.createElement('span');
  burst.className = 'tg-burst';
  burst.setAttribute('aria-hidden', 'true');
  burst.style.left = `${e.clientX - r.left}px`;
  burst.style.top = `${e.clientY - r.top}px`;
  for (let i = 0; i < 10; i++) {
    const s = document.createElement('i');
    s.style.setProperty('--a', `${i * 36 + Math.random() * 18}deg`);
    s.style.setProperty('--d', `${26 + Math.random() * 28}px`);
    burst.appendChild(s);
  }
  b.appendChild(burst);
  setTimeout(() => burst.remove(), 900);
}, { passive: true });

/* -------------------------------------------------------- footer groups --- */
const mqWide = matchMedia('(min-width: 900px)');
const groups = $$('.ft-group');
const syncGroups = () => groups.forEach((g) => { g.open = mqWide.matches; });
syncGroups();
mqWide.addEventListener?.('change', syncGroups);
groups.forEach((g) => g.querySelector('summary')?.addEventListener('click', (e) => { if (mqWide.matches) e.preventDefault(); }));

/* Close the footer language list on Escape or an outside click. */
const langMenu = $('.lang-menu');
if (langMenu) {
  document.addEventListener('click', (e) => { if (langMenu.open && !langMenu.contains(e.target)) langMenu.open = false; });
  langMenu.addEventListener('keydown', (e) => { if (e.key === 'Escape' && langMenu.open) { langMenu.open = false; langMenu.querySelector('summary')?.focus(); } });
}

/* ----------------------------------------------------------- back links --- */
/* A real link home in the markup; a history step only when there is same-origin history behind this page. */
let sameOrigin = false;
try { sameOrigin = !!document.referrer && new URL(document.referrer).origin === location.origin && history.length > 1; } catch { sameOrigin = false; }
if (sameOrigin) $$('[data-back]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); history.back(); }));

/* --------------------------------------------------------------- reveal --- */
const reveals = $$('.reveal, .reveal-steps');
if (reveals.length) {
  if (!('IntersectionObserver' in window) || !prefs.autoMotion()) {
    reveals.forEach((el) => el.classList.add('is-in'));
  } else {
    const io = new IntersectionObserver((entries) => {
      entries.forEach((en) => { if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); } });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    reveals.forEach((el) => io.observe(el));
  }
}

/* ----------------------------------------------------------- countdowns --- */
const countdowns = $$('[data-waiz-countdown]');
if (countdowns.length) {
  const tick = () => countdowns.forEach((el) => {
    const s = Math.max(0, Math.floor(Number(el.dataset.waizCountdown || 0) - Date.now() / 1000));
    if (!s) { el.textContent = '…'; return; }
    const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60);
    el.textContent = (el.dataset.waizCountdownPrefix || '') + ' ' + (d ? `${d}d ${h}h` : h ? `${h}h ${m}m` : `${m}m ${s % 60}s`);
  });
  tick();
  setInterval(tick, 1000);
}

/* --------------------------------------------------------- shared state --- */
window.Waiz = Object.assign(window.Waiz || {}, { store, prefs, tr, version: VERSION });
applyAll();

/* ------------------------------------------------------- page modules --- */
const modules = (root.getAttribute('data-modules') || '').split(/\s+/).filter((m) => /^[a-z]+$/.test(m) && m !== 'prefs');
for (const m of modules) {
  import(new URL(`./${m}.js?v=${VERSION}`, import.meta.url).href).catch((err) => console.warn('Waiz module failed:', m, err));
}

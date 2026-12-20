// Browser play (2026-12-16) — the shared client of learnify., hearnify. and paldearn.waizearn.com/play.
//
// One page, no build step, strict CSP (no inline handlers or style attributes: dynamic values go through the CSSOM).
// It talks only to this site's /auth/* and /web-api/* routes (shared/web-play/router.php) and loads the site's own
// module (/play/play.js) for the app's look, its game and its wallet. No rewarded video, task ads or RichAds: every
// reward is claimed through a sponsor link (a Monetag Direct Link) that the person opens themselves; the server times it.
const B = window.WZ_PLAY || {};
const root = document.getElementById('app');
let CSRF = B.csrf || '';
let S = null;           // /web-api/session
let A = null;           // the app module
let ST = null;          // the last earn.state
let stAt = 0;           // when ST arrived (ms)
let coolUntil = 0;      // claim cooldown end (ms)
let view = '';
let roundCleanup = null;
let guardAt = 0;
let refreshing = null;
let blocked = '';       // the sponsor check failed ('brave' | 'blocked'): earning views are locked, the wallet stays open

// ------------------------------------------------------------------------------------------------------- helpers
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const $ = (sel, el = document) => el.querySelector(sel);
const $$ = (sel, el = document) => [...el.querySelectorAll(sel)];
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
const icon = (name, cls = '') => `<svg class="i ${cls}" aria-hidden="true" focusable="false"><use href="#i-${name}"/></svg>`;
const nf = (v, max = 2) => new Intl.NumberFormat(undefined, { maximumFractionDigits: max }).format(v);
const setP = (el, name, v) => el && el.style.setProperty(name, String(v));

/** Smallest units of an asset → "0.026 Waiz Cash" (the asset table comes from the server). */
function units(asset, n, withLabel = true) {
  const a = (ST?.assets || A?.assets || {})[asset] || { label: asset, div: 1, dec: 0 };
  const v = Number(n || 0) / (a.div || 1);
  const dec = Number(a.dec || 0);
  const max = v !== 0 && Math.abs(v) < 1 ? dec + 1 : (dec || (Math.abs(v) < 10 && v % 1 ? 1 : 0));
  return nf(v, max) + (withLabel ? ' ' + a.label : '');
}
/** The label alone ("Waiz Cash"), where a number and its unit are set apart. */
const unitLabel = (asset) => ((ST?.assets || A?.assets || {})[asset] || { label: asset }).label;
/** Browser rewards as a % of the Telegram app's (200 = 2×). An older server sends only boost (the extra %). */
function rewardPct(s) {
  const p = Number(s?.reward_pct ?? (100 + Number(s?.boost ?? 0)));
  return Number.isFinite(p) && p > 0 ? p : 100;
}
/** "2×" for whole multiples, "+50%" otherwise, '' when the browser pays the same as Telegram. */
function boostText(s) {
  const p = rewardPct(s);
  return p <= 100 ? '' : p % 100 === 0 ? p / 100 + '×' : '+' + (p - 100) + '%';
}
/** How one claim compares with an ad in the Telegram app, in words. */
function payLine(s) {
  const p = rewardPct(s);
  if (p <= 100) return 'pays like an ad in the Telegram app';
  if (p === 200) return 'pays twice what an ad pays in the Telegram app';
  return p % 100 === 0 ? `pays ${p / 100}× what an ad pays in the Telegram app` : `pays like an ad in the Telegram app, plus ${p - 100}%`;
}
/** {asset: units} → "+27 Points · +22 XP" */
function rewardText(obj, sep = ' · ') {
  return Object.entries(obj || {}).filter(([, n]) => Number(n) > 0).map(([a, n]) => '+' + units(a, n)).join(sep);
}
function left(sec) {
  sec = Math.max(0, Math.round(sec));
  if (sec >= 86400) return Math.floor(sec / 86400) + 'd ' + Math.floor((sec % 86400) / 3600) + 'h';
  if (sec >= 3600) return Math.floor(sec / 3600) + 'h ' + Math.floor((sec % 3600) / 60) + 'm';
  if (sec >= 60) return Math.floor(sec / 60) + 'm ' + (sec % 60 ? (sec % 60) + 's' : '');
  return sec + 's';
}
/** Unix seconds, "YYYY-MM-DD HH:MM:SS" (UTC) or ISO → a local date and time. */
function when(t) {
  let d;
  if (typeof t === 'number') d = new Date(t * 1000);
  else { const s = String(t || ''); d = new Date(/^\d{4}-\d\d-\d\d[ T]\d\d:\d\d(:\d\d)?$/.test(s) ? s.replace(' ', 'T') + 'Z' : s); }
  return isNaN(d) ? '' : d.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}

// ------------------------------------------------------------------------------------------------------- icons
const ICONS = {
  home: 'M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z',
  bolt: 'M13 2 4 14h7l-1 8 9-12h-7z',
  play: 'M6.5 7h11a4.5 4.5 0 0 1 4.5 4.5v1a4.5 4.5 0 0 1-8.1 2.7L13.5 15h-3l-.4.2A4.5 4.5 0 0 1 2 12.5v-1A4.5 4.5 0 0 1 6.5 7zM7 9.5v4M5 11.5h4M16 11h.01M18 13h.01',
  target: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 17a5 5 0 1 0 0-10 5 5 0 0 0 0 10zM12 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2z',
  wallet: 'M3 7.5A2.5 2.5 0 0 1 5.5 5H17v3.5M3 7.5v10A2.5 2.5 0 0 0 5.5 20H20a1 1 0 0 0 1-1v-9a1 1 0 0 0-1-1H5.5A2.5 2.5 0 0 1 3 7.5zM16.5 14.5h.01',
  clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',
  check: 'M5 12.5l4.5 4.5L19 7.5',
  lock: 'M6 11h12v9.5H6zM8.5 11V8a3.5 3.5 0 0 1 7 0v3',
  chevron: 'M9 6l6 6-6 6',
  close: 'M6 6l12 12M18 6 6 18',
  user: 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0',
  logout: 'M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H3',
  telegram: 'M21.5 4.5 2.5 11.8l6.2 2.2 2.3 6.5 3.4-4.2 5.6 4.2zM8.7 14l12.8-9.5',
  history: 'M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 2',
  help: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.5 9.3a2.5 2.5 0 0 1 5 .4c0 1.6-2.5 2-2.5 3.6M12 17h.01',
  shield: 'M12 3 5 6v5.5c0 4.3 3 8 7 9.5 4-1.5 7-5.2 7-9.5V6z',
  external: 'M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5',
  gift: 'M4 11h16v9H4zM3 7h18v4H3zM12 7v13M12 7c-1.5-2.8-5-3.7-5.5-1.8S9 7 12 7zm0 0c1.5-2.8 5-3.7 5.5-1.8S15 7 12 7z',
  star: 'M12 3.3l2.6 5.4 5.9.8-4.3 4.1 1 5.9-5.2-2.8-5.2 2.8 1-5.9-4.3-4.1 5.9-.8z',
  calendar: 'M4 6h16v14H4zM4 10.5h16M8.5 3.5v4M15.5 3.5v4',
  megaphone: 'M3.5 10v4h3l7 4V6l-7 4zM16.5 9a4 4 0 0 1 0 6M19 6.5a7.5 7.5 0 0 1 0 11',
  sparkle: 'M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8zM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8z',
  refresh: 'M20 12a8 8 0 1 1-2.3-5.7L20 8.5M20 3.5v5h-5',
  copy: 'M9 9h11v11H9zM5 15H4V4h11v1',
  info: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 11v5.5M12 7.6h.01',
  alert: 'M12 3.5 2.5 20h19zM12 10v4.5M12 17.2h.01',
  globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM3 12h18M12 3c2.5 2.6 3.7 5.6 3.7 9s-1.2 6.4-3.7 9c-2.5-2.6-3.7-5.6-3.7-9S9.5 5.6 12 3z',
  quit: 'M6 6l12 12M18 6 6 18',
};
function sprite() {
  if ($('#wz-sprite')) return;
  const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  s.id = 'wz-sprite'; s.setAttribute('aria-hidden', 'true'); s.classList.add('sr');
  s.innerHTML = Object.entries(ICONS).map(([k, d]) => `<symbol id="i-${k}" viewBox="0 0 24 24"><path d="${d}"/></symbol>`).join('');
  document.body.prepend(s);
}

// ---------------------------------------------------------------------------------------------------------- http
async function http(path, body, retried = false) {
  const opt = body === undefined
    ? { method: 'GET', credentials: 'same-origin', headers: { Accept: 'application/json' } }
    : { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(body) };
  let res;
  try { res = await fetch(path, opt); }
  catch { throw Object.assign(new Error(navigator.onLine === false ? 'You are offline. Reconnect and try again.' : 'The connection dropped. Try again.'), { code: 'NETWORK' }); }
  let j = null;
  try { j = await res.json(); } catch { /* not JSON */ }
  const code = j?.error?.code || '';
  if (res.status === 401 && code === 'SIGNED_OUT') { location.replace('/play'); throw Object.assign(new Error('Signed out.'), { code: 'SIGNED_OUT' }); }
  if (code === 'PREVIEW_ONLY') { screenPreview(j.error.message); throw Object.assign(new Error(j.error.message), { code }); }
  // Signed in again in another tab: this page's CSRF secret is stale. Nothing ran on the server; refresh it and retry once.
  if (code === 'CSRF' && body !== undefined && !retried) {
    const s = await http('/web-api/session');
    CSRF = s.csrf || CSRF; S = s;
    return http(path, body, true);
  }
  if (!res.ok || !j?.ok) {
    const e = new Error(j?.error?.message || (res.status >= 500 ? 'This could not finish. Nothing was lost — try again in a moment.' : 'That did not work. Try again.'));
    e.code = code || (res.status >= 500 ? 'SERVER' : 'REQUEST_FAILED'); e.status = res.status; e.payload = j?.error || {}; e.detail = j?.error?.detail || {};
    throw e;
  }
  return j.data;
}
const call = (action, data = {}) => http('/web-api/call', { action, ...data });

// ---------------------------------------------------------------------------------------------------- feedback
function toast(msg, tone = '') {
  $('.toast')?.remove();
  const t = document.createElement('div');
  t.className = 'toast' + (tone ? ' ' + tone : ''); t.setAttribute('role', tone === 'bad' ? 'alert' : 'status'); t.textContent = msg;
  document.body.append(t);
  setTimeout(() => t.remove(), 4200);
}
/** "+27 Points" rising from where the reward was claimed (after the server confirmed it). */
function floatText(from, text) {
  if (!from?.isConnected || !text) return;
  const r = from.getBoundingClientRect(), el = document.createElement('div');
  el.className = 'floaty num'; el.textContent = text; el.setAttribute('aria-hidden', 'true');
  document.body.append(el);
  const w = el.offsetWidth, h = el.offsetHeight;
  const x = Math.min(innerWidth - w - 8, Math.max(8, r.left + r.width / 2 - w / 2)), y = Math.max(60, r.top - h - 8);
  setP(el, '--x', x + 'px'); setP(el, '--y', y + 'px');
  el.animate([{ opacity: 0, transform: 'translateY(6px) scale(.9)' }, { opacity: 1, transform: 'translateY(-4px) scale(1)', offset: .2 }, { opacity: 0, transform: 'translateY(-30px)' }],
    { duration: reduced() ? 1 : 1100, easing: 'ease-out' }).finished.then(() => el.remove(), () => el.remove());
}
function countUp(el, from, to, fmt) {
  if (!el) return;
  if (reduced() || from === to) { el.textContent = fmt(to); return; }
  const t0 = performance.now();
  (function f(t) { const k = Math.min(1, (t - t0) / 600), e = 1 - (1 - k) ** 3; el.textContent = fmt(from + (to - from) * e); if (k < 1 && el.isConnected) requestAnimationFrame(f); })(t0);
}
/** A button's action, once at a time, with a busy state. Errors become a toast. */
function busy(btn, fn) {
  return async (ev) => {
    ev?.preventDefault?.();
    if (!btn || btn.getAttribute('aria-busy') === 'true') return;
    btn.setAttribute('aria-busy', 'true'); btn.disabled = true;
    const label = btn.innerHTML; btn.innerHTML = '<span class="spin" aria-hidden="true"></span><span>' + (btn.dataset.busy || 'Working…') + '</span>';
    try { await fn(); } catch (e) { if (!['SIGNED_OUT', 'PREVIEW_ONLY'].includes(e.code)) toast(e.message, 'bad'); }
    finally { if (btn.isConnected) { btn.removeAttribute('aria-busy'); btn.disabled = false; btn.innerHTML = label; } }
  };
}

// ------------------------------------------------------------------------------------------------------ dialogs
/** A <dialog> (focus trap, Escape) — a bottom sheet on phones when sheet = true. */
function dialog(html, { sheet = false, label = 'Dialog' } = {}) {
  const d = document.createElement('dialog');
  d.className = 'wz-dlg' + (sheet ? ' sheet' : '');
  d.setAttribute('aria-label', label);
  d.innerHTML = html;
  document.body.append(d);
  d.addEventListener('close', () => d.remove());
  d.addEventListener('click', (e) => { if (e.target === d) d.close(); });   // a tap on the backdrop closes
  $$('[data-close]', d).forEach((b) => b.addEventListener('click', () => d.close()));
  d.showModal();
  ($('h2[tabindex]', d) || $('[autofocus]', d))?.focus();
  return d;
}
const dlgHead = (title) => `<div class="dlg-head"><h2 tabindex="-1">${esc(title)}</h2><button class="icon-btn" data-close aria-label="Close">${icon('close')}</button></div>`;
function message(title, text) {
  dialog(`${dlgHead(title)}<p class="muted">${esc(text)}</p><button class="btn block" data-close>OK</button>`, { label: title });
}
/** Yes / no in the page's own dialog. Only the yes button answers yes. */
function ask(title, text, yes, no = 'Cancel', { danger = false } = {}) {
  return new Promise((resolve) => {
    const d = dialog(`${dlgHead(title)}<p class="muted">${esc(text)}</p>
      <div class="grid two"><button class="btn ghost" data-close>${esc(no)}</button><button class="btn ${danger ? 'danger' : ''}" id="dlg-yes">${esc(yes)}</button></div>`, { label: title });
    let answer = false;
    $('#dlg-yes', d).addEventListener('click', () => { answer = true; d.close(); });
    d.addEventListener('close', () => resolve(answer));
  });
}
/** The receipt address (needed before every cash-out, as in the Mini App). A suggested correction is its own choice. */
function askEmail(err, retry, typed = '') {
  const sug = err.code === 'EMAIL_TYPO' ? String(err.payload?.suggest || '') : '';
  const d = dialog(`${dlgHead('Where should we send your receipt?')}
    <p class="muted">${esc(err.message)}</p>
    ${sug ? `<button class="btn block ghost" type="button" id="use-sug">Use ${esc(sug)}</button>` : ''}
    <form class="form" id="em" novalidate><label class="field">Email address<input name="email" type="email" autocomplete="email" required value="${esc(typed)}"></label>
      ${sug ? '<label class="check"><input type="checkbox" name="sure"> The address above is correct. Keep it.</label>' : ''}
      <button class="btn block">Continue</button></form>`, { label: 'Receipt email' });
  $('#use-sug', d)?.addEventListener('click', () => { d.close(); retry(sug, false); });
  $('#em', d).addEventListener('submit', (ev) => {
    ev.preventDefault();
    const f = new FormData(ev.target), email = String(f.get('email') || '').trim();
    if (!email) return;
    d.close();
    retry(email, !!f.get('sure') && email === typed);
  });
}
const EMAIL_CODES = ['RECEIPT_EMAIL_REQUIRED', 'EMAIL_INVALID', 'EMAIL_TYPO', 'EMAIL_REQUIRED'];

// ------------------------------------------------------------------------------------------------- full screens
function screen(html) {
  document.body.classList.remove('wz-playing');
  root.innerHTML = `<div class="screen"><div class="card screen-card">${html}</div></div>`;
  $('h1', root)?.focus();
}
function screenPreview(text) {
  screen(`<div class="icon-big">${icon('lock')}</div><h1 tabindex="-1">Browser play is in preview</h1><p>${esc(text)}</p>
    <div class="actions"><a class="btn block" href="/">Back to the website</a></div>`);
}
function screenError(text, retry) {
  screen(`<div class="icon-big bad">${icon('alert')}</div><h1 tabindex="-1">Cannot open right now</h1><p>${esc(text)}</p>
    <div class="actions"><button class="btn block" id="re">${icon('refresh')} Try again</button></div>`);
  $('#re').addEventListener('click', retry || (() => location.reload()));
}

// -------------------------------------------------------------------------------------------------------- guest
// Two doors, like the app's own launcher (2026-12-19): play here with Google, or open the same app in Telegram.
function guest() {
  const g = B.google, tg = String(B.telegram || ''), boost = boostText(B);
  const art = A?.guestArt || '/assets/img/scene-1280.webp';
  // The desktop art panel is half the screen and taller than wide: the site's portrait scene fills it without cropping
  // the scene down to its empty middle. The phone banner (wide and short) keeps the landscape one.
  const tall = A?.guestArtTall || art.replace(/scene-1280\.webp$/, 'scene-m900.webp');
  root.innerHTML = `<div class="guest">
    <div class="guest-art" aria-hidden="true"><img src="${esc(tall)}" alt="" width="900" height="1600" loading="lazy" decoding="async"><p class="cap">${esc(A?.tagline || '')}</p></div>
    <div class="guest-main"><div class="guest-card">
      <div class="guest-banner" aria-hidden="true"><img src="${esc(art)}" alt="" width="1280" height="800" decoding="async"></div>
      <div class="guest-top">
        <span class="guest-mark"><img class="logo-big" src="/assets/img/logo.webp" alt="" width="72" height="72"></span>
        ${boost ? `<span class="guest-boost">${icon('bolt', 'sm')}<span><b>${esc(boost)}</b> rewards in the browser</span></span>` : ''}
      </div>
      <h1 tabindex="-1">Play ${esc(B.name)} your way</h1>
      <p class="lead">${esc(A?.guestLead || 'Sign in with Google to earn on any computer or phone.')}</p>
      <div class="doors">
        <section class="door is-web" aria-labelledby="door-web">
          <p class="door-h"><span class="door-ic">${icon('globe')}</span><span class="door-tx"><b id="door-web">Play in your browser</b><small>Sign in once with Google, on any computer or phone</small></span></p>
          ${g ? '<div class="gsi-box" id="gsi" aria-label="Sign in with Google"></div><p class="fine" id="gsi-msg" role="status"></p>'
              : '<p class="note warn" role="status">Browser sign-in is being set up for this site. Keep playing in Telegram for now.</p>'}
        </section>
        ${tg ? `<p class="doors-or" aria-hidden="true"><span>or</span></p>
        <a class="door is-tg" href="${esc(tg)}" rel="noopener">
          <span class="door-ic">${icon('telegram')}</span><span class="door-tx"><b>Open in Telegram</b><small>The ${esc(B.name)} Mini App, nothing to install</small></span>${icon('chevron', 'go')}
        </a>` : ''}
      </div>
      ${B.preview ? '<p class="note warn" role="status">Browser play is in preview: only invited testers can sign in for now.</p>' : ''}
      <ul class="perks">
        <li>${icon('gift')}<span><b>Sponsored rewards</b>Open a sponsor, wait a few seconds, claim. ${boost ? 'Each one ' + esc(payLine(B)) + '. ' : ''}No videos.</span></li>
        <li>${icon('telegram')}<span><b>Same account as Telegram</b>Already playing there? Connect once and keep your balance and history.</span></li>
        <li>${icon('shield')}<span><b>Private and safe</b>Google confirms it is you. We never see your password.</span></li>
      </ul>
      <p class="fine">Guests see no ads. Signing in shows sponsored rewards. <a href="/">Back to the ${esc(B.name)} website</a></p>
    </div></div></div>`;
  $('h1', root).focus();
  if (!g) return;
  const msg = $('#gsi-msg');
  let tries = 0;
  const ready = () => {
    const id = window.google?.accounts?.id;
    if (!id) { if (++tries > 75) msg.textContent = 'Google sign-in could not load. Check your connection or blockers, then reload.'; else setTimeout(ready, 200); return; }
    id.initialize({ client_id: g.client_id, nonce: g.nonce, auto_select: false, cancel_on_tap_outside: true, ux_mode: 'popup', use_fedcm_for_button: true,
      callback: async (r) => {
        msg.textContent = 'Signing you in…';
        try { await http('/auth/google', { credential: r.credential, nonce: g.nonce }); location.replace('/play'); }
        catch (e) { msg.textContent = e.message; if (['NONCE_INVALID', 'TOKEN_EXPIRED'].includes(e.code)) setTimeout(() => location.reload(), 2500); }
      } });
    const box = $('#gsi');
    id.renderButton(box, { theme: 'filled_blue', size: 'large', text: 'continue_with', shape: 'pill', logo_alignment: 'left', width: Math.min(360, Math.max(240, box.clientWidth || 320)) });
  };
  ready();
}

// ------------------------------------------------------------------------------------------------- first choice
function choose() {
  const canLink = !!(B.telegram_widget || S.link?.bot), canStart = !!S.start_available;
  if (B.telegram_widget) loadTgWidget().catch(() => {});
  screen(`<img class="logo-big" src="/assets/img/logo.webp" alt="" width="72" height="72">
    <h1 tabindex="-1">Welcome to ${esc(B.name)}</h1>
    <p>${S.google ? 'Signed in as <b>' + esc(S.google) + '</b>. ' : ''}How would you like to continue? Nothing changes until you choose.</p>
    <div class="choice">
      <section class="card flat"><div class="thumb">${icon('telegram')}</div><h2>I play in Telegram</h2>
        <p class="muted small">Connect your Telegram account once. This browser then opens the same player, balance and history.</p>
        <button class="btn ghost block" id="go-link" ${canLink ? '' : 'disabled'}>Connect Telegram</button>
        ${canLink ? '' : '<p class="muted small">Connecting Telegram opens soon.</p>'}</section>
      <section class="card flat"><div class="thumb">${icon('sparkle')}</div><h2>I am new here</h2>
        <p class="muted small">Create your player right here. You can connect a Telegram account later.</p>
        <button class="btn block" id="go-start" ${canStart ? '' : 'disabled'}>Start in browser</button></section>
    </div>
    <button class="link-btn" id="out">${icon('logout', 'sm')} Sign out</button>`);
  $('.screen-card').classList.add('wide');
  $('#go-link').addEventListener('click', () => connectTelegram());
  const st = $('#go-start');
  st.dataset.busy = 'Creating your player…';
  st.addEventListener('click', busy(st, async () => { await http('/web-api/start', {}); await boot(); }));
  $('#out').addEventListener('click', signOut);
}

// ---------------------------------------------------------------------------------------------- Telegram links
let tgReady = null;
/** Telegram's own login script (only its auth popup is used: no inline code, works under the page's CSP). */
function loadTgWidget() {
  if (!B.telegram_widget?.id) return Promise.reject(new Error('off'));
  return tgReady ??= new Promise((resolve, reject) => {
    if (window.Telegram?.Login?.auth) return resolve();
    const s = document.createElement('script');
    s.src = 'https://telegram.org/js/telegram-widget.js?22'; s.async = true;
    s.onload = () => (window.Telegram?.Login?.auth ? resolve() : reject(new Error('unavailable')));
    s.onerror = () => { tgReady = null; reject(new Error('blocked')); };
    document.head.append(s);
  });
}
/** Must run inside the tap (the Telegram window is a popup). */
function connectTelegram() {
  if (B.telegram_widget?.id && window.Telegram?.Login?.auth) {
    window.Telegram.Login.auth({ bot_id: B.telegram_widget.id, request_access: false }, (user) => {
      if (!user) return toast('Telegram did not confirm. Try again.');
      widgetProve(user);
    });
    return;
  }
  if (S?.link?.bot) return linkFlow();
  if (B.telegram_widget?.id) { loadTgWidget().then(() => toast('Telegram is ready. Tap Connect again.')).catch(() => message('Telegram could not load', 'Something blocked Telegram’s sign-in window. Allow pop-ups for this site and try again.')); return; }
  message('Not available yet', 'Connecting Telegram is not set up for this site yet.');
}
async function widgetProve(user) {
  let p;
  try { p = await http('/web-api/link/widget', { auth: user }); }
  catch (e) { if (e.code === 'REAUTH_REQUIRED') return reauth(e.message); return message('Could not connect', e.message); }
  confirmLink(p, null);
}
/** The last step of both flows: the person sees the masked account and confirms here. */
function confirmLink(p, d) {
  const pv = p.preview || {};
  const html = `${dlgHead('Use this Telegram account?')}
    <div class="note"><b>${esc(pv.telegram || '')}</b>${pv.player ? ` · player <b>${esc(pv.player.name)}</b>${pv.player.joined ? ', since ' + esc(pv.player.joined) : ''}` : ' · no player yet'}</div>
    <p class="muted small">${pv.has_player ? 'This browser will open that same player, with its balance and history.' : 'Your browser player will be connected to this Telegram account.'}</p>
    <div id="lk-msg" role="status"></div>
    <div class="grid two"><button class="btn ghost" data-close>Cancel</button><button class="btn" id="lk-ok">Yes, connect</button></div>`;
  if (d) { d.innerHTML = html; $$('[data-close]', d).forEach((b) => b.addEventListener('click', () => d.close())); }
  else d = dialog(html, { label: 'Connect Telegram' });
  const ok = $('#lk-ok', d);
  ok.dataset.busy = 'Connecting…';
  ok.addEventListener('click', busy(ok, async () => {
    let r;
    try { r = await http('/web-api/link/confirm', { confirm: p.confirm }); }
    catch (e) { if (e.code === 'REAUTH_REQUIRED') { d.close(); return reauth(e.message); } $('#lk-msg', d).innerHTML = `<p class="note bad" role="alert">${esc(e.message)}</p>`; return; }
    if (r.state === 'review') { $('#lk-msg', d).innerHTML = '<p class="note warn" role="alert">Both your browser player and your Telegram player have progress. Our team will review it. Nothing was merged and both balances are safe.</p>'; ok.remove(); return; }
    d.close(); toast('Telegram connected.'); await boot();
  }));
}
/** Connect through the site's login bot: open the bot, confirm there, finish here. */
async function linkFlow() {
  let c;
  try { c = await http('/web-api/link/start', {}); }
  catch (e) { if (e.code === 'REAUTH_REQUIRED') return reauth(e.message); return message('Cannot connect right now', e.message); }
  const d = dialog(`${dlgHead('Connect Telegram')}
    <ol class="rules"><li>${icon('telegram', 'sm')}<span>Open Telegram with the button and press <b>Start</b>.</span></li>
      <li>${icon('check', 'sm')}<span>Press <b>Yes, connect</b> in the bot’s message.</span></li><li>${icon('refresh', 'sm')}<span>Come back here to finish.</span></li></ol>
    <a class="btn block" href="${esc(c.url)}" target="_blank" rel="noopener noreferrer">${icon('external')} Open Telegram</a>
    <p class="muted small row" id="lk-state" role="status"><span class="spin" aria-hidden="true"></span> Waiting for Telegram…</p>`, { label: 'Connect Telegram' });
  let stop = false;
  d.addEventListener('close', () => { stop = true; });
  const until = Date.now() + (c.expires_in || 600) * 1000, state = $('#lk-state', d);
  while (!stop) {
    await sleep(document.hidden ? 4000 : 2000);
    if (stop) return;
    if (Date.now() > until) { state.textContent = 'This link expired. Close and start again.'; return; }
    let p;
    try { p = await http('/web-api/link/prove', { challenge: c.challenge }); }
    catch (e) { if (e.code === 'NETWORK') continue; state.textContent = e.message; return; }
    if (p.stage === 'asked') state.textContent = 'Now press “Yes, connect” in Telegram.';
    if (p.stage === 'declined') { state.textContent = 'You pressed “No” in Telegram. Nothing was connected.'; return; }
    if (p.stage === 'confirmed') return confirmLink(p, d);
  }
}
function reauth(text) {
  const d = dialog(`${dlgHead('Sign in again')}<p class="muted">${esc(text)}</p>
    <div class="grid two"><button class="btn ghost" data-close>Cancel</button><button class="btn" id="re-in">Sign in again</button></div>`, { label: 'Sign in again' });
  $('#re-in', d).addEventListener('click', async () => { try { await http('/auth/logout', {}); } catch { /* ignore */ } location.replace('/play'); });
}
async function signOut() {
  try { await http('/auth/logout', {}); } catch { /* the server clears what it can */ }
  location.replace('/play');
}

// ---------------------------------------------------------------------------------------------------- the guard
/** Can this browser reach a URL? (no-cors: opaque on success, a TypeError when a blocker or DNS stops it) */
async function reach(url, ms = 7000) {
  const ac = new AbortController(), t = setTimeout(() => ac.abort(), ms);
  try { await fetch(url, { mode: 'no-cors', cache: 'no-store', credentials: 'omit', referrerPolicy: 'no-referrer', signal: ac.signal }); return true; }
  catch { return false; } finally { clearTimeout(t); }
}
async function isBrave() { try { return !!(navigator.brave && await navigator.brave.isBrave()); } catch { return false; } }
/** Brave first, then the sponsor's own hosts (the MultiTag script and the site worker's script), against a same-site control. */
async function probe() {
  const g = B.guard || {};
  if (g.brave && await isBrave()) return { ok: false, reason: 'brave' };
  const urls = g.probes || [];
  if (!g.adblock || !urls.length) return { ok: true, reason: urls.length ? 'off' : 'no_probe' };
  for (let attempt = 0; attempt < 3; attempt++) {
    const res = await Promise.all(urls.map((u) => reach(u)));
    if (res.every(Boolean)) return { ok: true, reason: 'ok' };
    if (!(await reach('/favicon.ico?wzprobe=' + Date.now(), 5000))) { await sleep(1500); continue; }   // offline, not blocked
    if (attempt < 2) { await sleep(900 * (attempt + 1)); continue; }
    return { ok: false, reason: 'blocked' };
  }
  return { ok: false, reason: 'offline' };
}
async function guard(report = true) {
  const g = await probe();
  guardAt = Date.now();
  if (report && S?.player && g.reason !== 'offline') { try { await call('earn.guard', { ok: g.ok, reason: g.reason }); } catch { /* the next claim asks again */ } }
  return g;
}
function screenBlocked(reason) {
  const host = location.host;
  // A player keeps their money: the wallet, cash-outs and history stay open while earning is locked (never held back).
  blocked = reason === 'offline' ? '' : reason;
  const funds = S?.player && blocked ? `<button class="btn block ghost" id="funds">${icon('wallet')} Wallet and history</button>` : '';
  if (reason === 'brave') {
    screen(`<div class="icon-big bad">${icon('shield')}</div><h1 tabindex="-1">Brave is not supported</h1>
      <p>Brave’s built-in Shields block the sponsor that pays for your rewards, even when they look switched off. Open this page in Chrome, Edge, Firefox or Safari to keep earning.</p>
      <div class="actions"><button class="btn block" id="cp">${icon('copy')} Copy page link</button>${funds}<button class="btn block ghost" id="out">${icon('logout')} Sign out</button></div>`);
    $('#cp').addEventListener('click', async () => { try { await navigator.clipboard.writeText(location.origin + '/play'); toast('Link copied. Paste it in another browser.'); } catch { toast(location.origin + '/play'); } });
  } else if (reason === 'offline') {
    screen(`<div class="icon-big">${icon('globe')}</div><h1 tabindex="-1">You are offline</h1><p>Reconnect to the internet and we will continue where you left off.</p>
      <div class="actions"><button class="btn block" id="again">${icon('refresh')} Try again</button><button class="btn block ghost" id="out">${icon('logout')} Sign out</button></div>`);
  } else {
    screen(`<div class="icon-big bad">${icon('shield')}</div><h1 tabindex="-1">Your connection blocks our sponsor</h1>
      <p>Rewards here are paid by our sponsor’s ads (Monetag). Something on this device or network blocks them, so rewards cannot be paid.</p>
      <ol class="steps"><li>Turn off ad blockers and tracking protection for <b>${esc(host)}</b>, then reload.</li>
        <li>Android: Settings › Network › <b>Private DNS</b> set to an ad-blocking server (for example <b>dns.adguard.com</b>)? Set it to <b>Automatic</b>.</li>
        <li>Pause ad-blocking apps and VPNs (AdGuard, Blokada, NextDNS, 1.1.1.1 for Families).</li></ol>
      <div class="actions"><button class="btn block" id="again">${icon('refresh')} Check again</button>${funds}<button class="btn block ghost" id="out">${icon('logout')} Sign out</button></div>`);
  }
  $('#out')?.addEventListener('click', signOut);
  $('#funds')?.addEventListener('click', () => { shell(); view = ''; go('wallet', true); });
  const again = $('#again');
  again?.addEventListener('click', busy(again, async () => { const g = await guard(true); if (g.ok) await boot(); else toast('Still blocked. Check the steps above.', 'bad'); }));
}

// ----------------------------------------------------------------------------------------------- shell + routes
const TABS = [['home', 'Home', 'home'], ['earn', 'Earn', 'bolt'], ['play', 'Play', 'play'], ['missions', 'Missions', 'target'], ['wallet', 'Wallet', 'wallet']];
function shell() {
  document.body.classList.remove('wz-playing');
  const initial = (S.google || B.name || '?').trim().charAt(0).toUpperCase();
  root.innerHTML = `<div class="wz-shell">
    <nav class="wz-nav" aria-label="Main">
      <a class="wz-brand" href="#home"><img src="/assets/img/logo.webp" alt="" width="36" height="36"><span>${esc(B.name)}</span></a>
      ${TABS.map(([id, label, ic]) => `<a class="wz-tab" href="#${id}" data-tab="${id}">${icon(ic)}<span>${label}</span><b class="wz-badge" hidden></b></a>`).join('')}
      <button class="wz-tab wz-rail-acct" data-acct type="button">${icon('user')}<span>Account</span></button>
    </nav>
    <header class="wz-top">
      <img class="wz-logo" src="/assets/img/logo.webp" alt="" width="30" height="30"><b class="wz-name">${esc(B.name)}</b>
      <span class="wz-spacer"></span>
      <a class="wz-bal" href="#wallet" aria-label="Your balance — open the wallet"><img id="wz-bal-ic" src="" alt="" width="26" height="26"><b class="num" id="wz-bal">…</b><small id="wz-bal-u"></small></a>
      <button class="wz-avatar" data-acct type="button" aria-label="Account">${esc(initial)}</button>
    </header>
    <main class="wz-main" id="wz-main" tabindex="-1"></main></div>`;
  $$('[data-acct]').forEach((b) => b.addEventListener('click', account));
  $$('.wz-tab[data-tab]').forEach((a) => a.addEventListener('click', (e) => { if (location.hash === '#' + a.dataset.tab) { e.preventDefault(); go(a.dataset.tab, true); } }));
}
const VIEWS = { home: viewHome, earn: viewEarn, play: viewPlay, missions: viewMissions, wallet: viewWallet, activity: viewActivity };
async function go(tab, force = false) {
  if (!VIEWS[tab]) tab = 'home';
  if (tab === view && !force) return;
  if (roundCleanup) { try { roundCleanup(); } catch { /* ignore */ } roundCleanup = null; }
  document.body.classList.remove('wz-playing');
  view = tab;
  if (location.hash !== '#' + tab) history.replaceState(null, '', '#' + tab);
  $$('.wz-tab[data-tab]').forEach((a) => (a.dataset.tab === tab ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current')));
  const main = $('#wz-main');
  if (!main) return;
  if (blocked && ['home', 'earn', 'play', 'missions'].includes(tab)) { viewLocked(main); ($('h1', main) || main).focus({ preventScroll: true }); window.scrollTo(0, 0); return; }
  main.innerHTML = '<div class="skel h-hero"></div><div class="skel h-row"></div><div class="skel h-card"></div>';
  try {
    if (['home', 'earn', 'play', 'missions'].includes(tab) && (!ST || Date.now() - stAt > 30000)) await refresh();
    else if (!ST) refresh().catch(() => {});   // the header balance, without holding up this screen
    if (view !== tab) return;
    await VIEWS[tab](main);
  } catch (e) {
    if (['SIGNED_OUT', 'PREVIEW_ONLY'].includes(e.code) || view !== tab) return;
    main.innerHTML = `<div class="note bad" role="alert">${esc(e.message)}</div><button class="btn ghost" id="retry">${icon('refresh')} Try again</button>`;
    $('#retry', main).addEventListener('click', () => go(tab, true));
  }
  if (view === tab) ($('h1', main) || main).focus({ preventScroll: true });
  window.scrollTo(0, 0);
}
/** An earning view while the sponsor check fails: why, how to fix it, and the way to the wallet (always open). */
function viewLocked(main) {
  const brave = blocked === 'brave';
  main.innerHTML = `<div class="wz-view-title"><div><h1 tabindex="-1">${brave ? 'Brave is not supported' : 'Earning is paused'}</h1>
      <p class="muted small">${brave ? 'Open this page in Chrome, Edge, Firefox or Safari to earn.' : 'Something on this device or network blocks our sponsor.'}</p></div></div>
    <section class="card"><p>Your wallet, cash-outs and history stay open. Earning comes back as soon as the sponsor check passes.</p>
      <div class="actions">${brave ? '' : `<button class="btn block" id="lk-again">${icon('refresh')} Check again</button>`}<a class="btn block ghost" href="#wallet">${icon('wallet')} Open wallet</a></div></section>`;
  const again = $('#lk-again', main);
  again?.addEventListener('click', busy(again, async () => {
    const g = await guard(true);
    if (g.ok) { blocked = ''; await go(view, true); } else toast('Still blocked. Turn off ad blockers or private DNS, then check again.', 'bad');
  }));
}
/** The earning state (balances, tickets, missions, cycle). One request at a time. */
function refresh() {
  return refreshing ??= call('earn.state').then((s) => { applyState(s); return s; }).finally(() => { refreshing = null; });
}
function applyState(s) {
  const old = ST;
  ST = s; stAt = Date.now();
  coolUntil = Date.now() + (s.today?.cooldown || 0) * 1000;
  const h = A.headline(s.balances || {}, s);
  const bal = $('#wz-bal');
  if (bal) {
    $('#wz-bal-ic').src = h.icon; $('#wz-bal-u').textContent = h.short || '';
    const before = old ? Number(A.headline(old.balances || {}, old).raw) : NaN;
    if (!isNaN(before) && before !== Number(h.raw)) countUp(bal, before, Number(h.raw), (v) => h.format(v)); else bal.textContent = h.value;
  }
  const badge = (tab, n, dot) => { const b = $(`.wz-tab[data-tab="${tab}"] .wz-badge`); if (!b) return; b.hidden = !n; b.classList.toggle('dot', !!dot); b.textContent = dot ? '' : (n > 99 ? '99+' : String(n || '')); b.setAttribute('aria-label', dot ? 'ready' : n + ' ready'); };
  const ready = [...(s.missions?.day || []), ...(s.missions?.week || [])].filter((m) => m.ticket).length;
  badge('missions', ready, false);
  badge('play', (s.runs || []).filter((r) => r.ticket).length, true);
  badge('earn', s.sponsor && !(s.today?.cooldown > 0) ? 1 : 0, true);
}
/** After a claim or a finished round: fresh state, then the current screen again (tickets come from the server). */
async function after() {
  try { await refresh(); } catch { /* keep the screen */ }
  if (['home', 'earn', 'missions', 'play'].includes(view) && !document.body.classList.contains('wz-playing')) {
    const main = $('#wz-main');
    if (main) { const y = window.scrollY; await VIEWS[view](main); window.scrollTo(0, y); }
  }
}

// ----------------------------------------------------------------------------------- the sponsor ticket button
/**
 * One reward button: Open sponsor (a real link, new tab) → the server times the visit → Claim. The countdown comes from
 * the server (opened_at + dwell); nothing here decides a payment.
 */
function ticket(t, { reward = null, label = 'Open sponsor', hint = true, onPaid = null } = {}) {
  const wrap = document.createElement('div');
  wrap.className = 'tk';
  const dwell = ST?.dwell || 15;
  let deadline = t.opened ? Date.now() + Math.max(0, t.ready_in) * 1000 : 0;
  let phase = '', busyNow = false, timer = 0, total = dwell;
  const rtext = reward ? rewardText(reward) : '';
  const live = document.createElement('span');
  live.className = 'sr'; live.setAttribute('aria-live', 'polite');
  const now = () => Date.now();
  const which = () => (busyNow ? 'busy' : !t.opened ? 'open' : deadline > now() ? 'wait' : coolUntil > now() ? 'cool' : 'claim');
  function paint() {
    const p = which();
    if (p !== phase) {
      phase = p;
      if (p === 'open') {
        wrap.innerHTML = `<a class="btn block" href="${esc(t.url)}" target="_blank" rel="noopener" data-open>${icon('external')}<span>${esc(label)}</span>${rtext ? `<span class="chip-r num">${esc(rtext)}</span>` : ''}</a>`
          + (hint ? `<p class="tk-hint">${icon('info', 'sm')} Opens in a new tab · keep it open ${dwell} s, then claim here</p>` : '');
        const a = $('[data-open]', wrap);
        a.addEventListener('click', opened);
        a.addEventListener('auxclick', (e) => { if (e.button === 1) opened(); });
      } else if (p === 'wait') {
        wrap.innerHTML = `<button class="btn block ghost" disabled aria-disabled="true"><span class="spin" aria-hidden="true"></span><span class="num" data-t></span><i class="fill"></i></button>`
          + (hint ? `<a class="tk-hint" href="${esc(t.url)}" target="_blank" rel="noopener">${icon('external', 'sm')} Sponsor tab closed? Open it again</a>` : '');
        live.textContent = 'Reward ready to claim in ' + Math.ceil((deadline - now()) / 1000) + ' seconds.';
      } else if (p === 'cool') {
        wrap.innerHTML = `<button class="btn block ghost" disabled aria-disabled="true">${icon('clock')}<span class="num" data-t></span></button>`;
      } else if (p === 'claim') {
        wrap.innerHTML = `<button class="btn block gold" data-claim>${icon('gift')}<span>Claim${rtext ? ' ' + esc(rtext) : ' reward'}</span></button>`;
        $('[data-claim]', wrap).addEventListener('click', claim);
        live.textContent = 'Reward ready to claim.';
      } else {
        wrap.innerHTML = '<button class="btn block gold" disabled aria-busy="true"><span class="spin" aria-hidden="true"></span><span>Claiming…</span></button>';
      }
      wrap.append(live);
    }
    const tEl = $('[data-t]', wrap);
    if (p === 'wait' && tEl) {
      const s = Math.ceil((deadline - now()) / 1000);
      tEl.textContent = 'Claim in ' + s + ' s';
      setP($('.fill', wrap), '--k', Math.min(1, Math.max(0, 1 - (deadline - now()) / (total * 1000))).toFixed(3));
    }
    if (p === 'cool' && tEl) tEl.textContent = 'Next reward in ' + Math.ceil((coolUntil - now()) / 1000) + ' s';
    clearTimeout(timer);
    if (wrap.isConnected || !phase) timer = (p === 'wait' || p === 'cool') ? setTimeout(paint, 250) : 0;
  }
  function opened() {
    if (t.opened) return;
    t.opened = true; deadline = now() + dwell * 1000; total = dwell;
    setTimeout(paint, 0);
    call('earn.opened', { ticket: t.id }).then((r) => { deadline = now() + Math.max(0, r.ready_in) * 1000; total = Math.max(total, r.ready_in); paint(); })
      .catch((e) => { if (e.code === 'NETWORK') return; toast(e.message, 'bad'); after(); });
  }
  async function claim() {
    const btn = $('[data-claim]', wrap);
    busyNow = true; paint();
    try {
      let r;
      try { r = await call('earn.claim', { ticket: t.id }); }
      catch (e) {
        if (e.code !== 'GUARD_REQUIRED') throw e;
        const g = await guard(true);
        if (!g.ok) { screenBlocked(g.reason); return; }
        r = await call('earn.claim', { ticket: t.id });
      }
      busyNow = false;
      if (r.repeat) toast('Already claimed — it is in your balance.');
      else { floatText(wrap, rewardText(r.paid) || 'Claimed'); toast('Claimed ' + (rewardText(r.paid, ', ') || 'your reward') + '.'); }
      if (onPaid) onPaid(r);
      await after();
    } catch (e) {
      busyNow = false;
      if (e.code === 'TOO_SOON') deadline = now() + (Number(e.detail?.ready_in) || 3) * 1000;
      else if (e.code === 'COOLDOWN') coolUntil = now() + (Number(e.detail?.ready_in) || 5) * 1000;
      else if (['TICKET_EXPIRED', 'ALREADY_CLAIMED', 'NOT_OPENED', 'NOT_FINISHED', 'MISSION_ENDED', 'DAILY_LIMIT', 'NOT_FOUND'].includes(e.code)) { toast(e.message, 'bad'); await after(); return; }
      else if (!['SIGNED_OUT', 'PREVIEW_ONLY'].includes(e.code)) toast(e.message, 'bad');
      phase = ''; paint();
      if (btn?.isConnected) btn.focus();
    }
  }
  paint();
  // Restart the countdown once the element is on the page (built before insertion).
  requestAnimationFrame(() => { phase = ''; paint(); });
  return wrap;
}
/** The locked button when no ticket can be handed out (guard, daily limit or not set up). */
function lockedTicket() {
  const el = document.createElement('div');
  el.className = 'tk';
  let text = 'Sponsored rewards are being set up. Check back soon.', ic = 'clock';
  if (ST?.available && ST?.today?.left === 0) { text = 'Daily limit reached · new rewards in ' + left(ST?.missions?.resets?.day || 0); ic = 'lock'; }
  else if (ST?.available && !ST?.guard?.ok) { text = 'Checking your connection…'; ic = 'shield'; }
  el.innerHTML = `<button class="btn block ghost" disabled aria-disabled="true">${icon(ic)}<span>${esc(text)}</span></button>`;
  return el;
}
const slot = (el, node) => { el.replaceChildren(node); return node; };

// ------------------------------------------------------------------------------------------------------- views
function heroHtml(s) {
  const h = A.headline(s.balances || {}, s);
  return `<section class="card hero" aria-labelledby="hero-l">
      <img class="hero-icon" src="${esc(h.icon)}" alt="" width="52" height="52">
      <span class="eyebrow" id="hero-l">Your balance</span>
      <div class="hero-amt"><b class="num">${esc(h.value)}</b><span>${esc(h.unit)}</span></div>
      <div class="chips">${(h.sub || []).map((x) => `<span class="chip">${x.icon ? `<img src="${esc(x.icon)}" alt="" width="18" height="18">` : ''}<span class="num">${esc(x.text)}</span></span>`).join('')}
        ${boostText(s) ? `<span class="boost">${icon('bolt', 'sm')} ${esc(boostText(s))} vs Telegram</span>` : ''}</div>
    </section>`;
}
function statsHtml(s) {
  const cool = Math.max(0, Math.ceil((coolUntil - Date.now()) / 1000));
  const next = !s.available ? 'Soon' : s.today.left === 0 ? 'Tomorrow' : cool > 0 ? left(cool) : 'Ready';
  return `<div class="grid three">
      <div class="stat">${icon('bolt')}<div><b class="num">${nf(s.today.claims)}/${nf(s.today.limit)}</b><span>Today</span></div></div>
      <div class="stat">${icon('clock')}<div><b>${esc(next)}</b><span>Next reward</span></div></div>
      <div class="stat">${icon('target')}<div><b class="num">${nf(s.cycle.done)}/${nf(s.cycle.size)}</b><span>Ads funded</span></div></div>
    </div>`;
}
function sponsorCard(s, { steps = false } = {}) {
  const sec = document.createElement('section');
  sec.className = 'card sponsor-card';
  const per = rewardText(s.per_claim);
  sec.innerHTML = `<div class="reward-line"><div><span class="eyebrow">Sponsored reward</span><div><b class="num">${esc(per || '—')}</b></div></div><span class="chip acc">${icon('megaphone', 'sm')} Sponsor</span></div>
    ${steps ? `<ol class="tk-steps" aria-label="How it works"><li data-s="open">${icon('external')}Open sponsor</li><li data-s="wait">${icon('clock')}Wait ${esc(s.dwell)} s</li><li data-s="claim">${icon('gift')}Claim</li></ol>` : ''}
    <div data-slot></div>`;
  const node = s.sponsor ? ticket(s.sponsor, { reward: null, label: 'Open sponsor' }) : lockedTicket();
  slot($('[data-slot]', sec), node);
  if (steps) {
    // The stepper follows the button: open → wait → claim.
    const mark = () => {
      if (!sec.isConnected) return;
      const p = $('[data-claim]', node) ? 'claim' : $('[data-t]', node) ? 'wait' : $('[data-open]', node) ? 'open' : '';
      const order = ['open', 'wait', 'claim'], at = order.indexOf(p);
      $$('.tk-steps li', sec).forEach((li, i) => { li.classList.toggle('on', i === at); li.classList.toggle('done', at > i); });
      setTimeout(mark, 400);
    };
    requestAnimationFrame(mark);
  }
  return sec;
}
async function viewHome(main) {
  const s = ST;
  const act = A.activity;
  const ready = [...(s.missions?.day || []), ...(s.missions?.week || [])].filter((m) => m.ticket).length;
  const pending = (s.runs || []).filter((r) => r.ticket).length;
  main.innerHTML = `<h1 class="sr" tabindex="-1">${esc(B.name)} home</h1>
    <div class="cols"><div>${heroHtml(s)}<div data-sponsor></div></div>
    <div>${statsHtml(s)}
      <div class="grid two">
        <a class="card flat tile" href="#play"><img src="${esc(act.icon)}" alt="" width="40" height="40"><b>${esc(act.name)}</b><span class="muted small">${pending ? pending + ' reward' + (pending > 1 ? 's' : '') + ' to claim' : esc(rewardText(s.activity?.max_reward) || 'Play a round')}</span></a>
        <a class="card flat tile" href="#missions">${icon('target', 'lg')}<b>Missions</b><span class="muted small">${ready ? ready + ' ready to claim' : 'Daily and weekly'}</span></a>
      </div></div></div>`;
  $('[data-sponsor]', main).replaceWith(sponsorCard(s));
}
async function viewEarn(main) {
  const s = ST;
  const runs = (s.runs || []).filter((r) => r.ticket);
  main.innerHTML = `<div class="wz-view-title"><div><h1 tabindex="-1">Earn</h1><p class="muted small">Sponsored rewards in ${esc(A.unitName || 'your balance')}${rewardPct(s) > 100 ? ': each claim ' + esc(payLine(s)) : ''}.</p></div></div>
    <div class="cols"><div><div data-sponsor></div>
      ${runs.length ? `<section class="card"><div class="card-head"><h2>${icon('play')} Round rewards</h2><span class="chip gold">${runs.length} ready</span></div><div data-runs class="grid"></div></section>` : ''}
    </div><div>
      <section class="card"><div class="card-head"><h2>${icon('bolt')} Today</h2><span class="muted small num">${nf(s.today.claims)} of ${nf(s.today.limit)}</span></div>
        <div class="meter" data-m="${s.today.limit ? s.today.claims / s.today.limit : 0}"><i></i></div>
        <p class="muted small">${s.today.left > 0 ? nf(s.today.left) + ' rewards left today. ' : 'You reached today’s limit. '}Telegram ads and browser rewards share one daily limit. New day in ${esc(left(s.missions?.resets?.day || 0))} (Manila time).</p></section>
      <section class="card"><div class="card-head"><h2>${icon('target')} Funding cycle ${nf(s.cycle.number)}</h2><span class="muted small num">${nf(s.cycle.done)} / ${nf(s.cycle.size)} ads</span></div>
        <div class="meter gold" data-m="${s.cycle.done / s.cycle.size}"><i></i></div>
        <p class="muted small">Every reward you claim is one sponsor ad. Like in the Telegram app, rewards are paid from what those ads earn: ${nf(s.cycle.size)} ads per cycle.</p></section>
      <section class="card flat"><h2>${icon('info')} Good to know</h2>
        <ul class="rules"><li>${icon('check', 'sm')}<span>Keep the sponsor page open for ${esc(s.dwell)} seconds, then come back to claim.</span></li>
          <li>${icon('check', 'sm')}<span>Small fractions are never lost: they carry over to your next reward.</span></li>
          <li>${icon('check', 'sm')}<span>Ad blockers, private DNS and Brave stop sponsored rewards.</span></li></ul></section>
    </div></div>`;
  $('[data-sponsor]', main).replaceWith(sponsorCard(s, { steps: true }));
  const box = $('[data-runs]', main);
  runs.forEach((r) => {
    const row = document.createElement('div');
    row.className = 'grid';
    row.innerHTML = `<div class="row spread"><span><b>${esc(A.activity.name)}</b> <span class="muted small">${esc(A.activity.scoreText ? A.activity.scoreText(r) : 'Score ' + r.score)}</span></span><span class="chip gold num">${esc(rewardText(r.reward) || 'Round reward')}</span></div>`;
    row.append(ticket(r.ticket, { reward: null, label: 'Open sponsor to claim', hint: false }));
    box.append(row);
  });
  meters(main);
}
function meters(el) { requestAnimationFrame(() => $$('.meter[data-m]', el).forEach((m) => setP($('i', m), '--p', Math.min(1, Math.max(0, Number(m.dataset.m) || 0)).toFixed(4)))); }

const METRIC_ICON = { runs: 'play', score: 'star', sponsor: 'megaphone', days: 'calendar', perfect: 'sparkle', claims: 'bolt', missions: 'target' };
let missionTab = 'day';
async function viewMissions(main) {
  const s = ST, list = s.missions?.[missionTab] || [];
  const resets = s.missions?.resets?.[missionTab] || 0;
  main.innerHTML = `<div class="wz-view-title"><div><h1 tabindex="-1">Missions</h1><p class="muted small">Finish a mission, then claim it through a sponsor. ${missionTab === 'day' ? 'New daily missions' : 'New weekly missions'} in ${esc(left(resets))}.</p></div></div>
    <div class="seg" role="group" aria-label="Mission period"><button type="button" data-p="day" aria-pressed="${missionTab === 'day'}">Daily</button><button type="button" data-p="week" aria-pressed="${missionTab === 'week'}">Weekly</button></div>
    <section class="card" aria-live="polite">${list.length ? '' : '<p class="muted">No missions right now. Check back soon.</p>'}<div data-list></div></section>`;
  $$('.seg button', main).forEach((b) => b.addEventListener('click', () => { missionTab = b.dataset.p; viewMissions(main); }));
  const box = $('[data-list]', main);
  list.forEach((m) => {
    const row = document.createElement('article');
    row.className = 'mission' + (m.claimed ? ' claimed' : '');
    const art = A.missionArt?.[m.metric];
    row.innerHTML = `<div class="thumb">${art ? `<img src="${esc(art)}" alt="" width="30" height="30">` : icon(METRIC_ICON[m.metric] || 'target')}</div>
      <div><h3>${esc(m.title)}${m.claimed ? ` <span class="tag ok">${icon('check', 'sm')} Claimed</span>` : m.done ? ' <span class="tag warn">Ready</span>' : ''}</h3>
        <p class="desc">${esc(m.text)}</p>
        <div class="prog"><div class="meter ${m.done ? 'ok' : ''}" data-m="${m.target ? m.progress / m.target : 0}"><i></i></div><b class="num">${nf(m.progress)}/${nf(m.target)}</b></div>
        <div class="act"><span class="chip gold num">${esc(rewardText(m.reward) || '—')}</span><div data-tk></div></div></div>`;
    const tk = $('[data-tk]', row);
    if (m.ticket) tk.replaceWith(ticket(m.ticket, { label: 'Open sponsor to claim', hint: false }));
    else tk.remove();
    box.append(row);
  });
  meters(main);
}

async function viewPlay(main) {
  const s = ST, act = A.activity, a = s.activity || {};
  const runs = (s.runs || []).filter((r) => r.ticket);
  const out = a.today >= a.limit;
  main.innerHTML = `<div class="wz-view-title"><div><h1 tabindex="-1">${esc(act.name)}</h1><p class="muted small">${esc(act.blurb)}</p></div></div>
    <div class="cols"><div><section class="card play-intro">
      <div class="play-art"><img src="${esc(act.icon)}" alt="" width="96" height="96"></div>
      <ul class="rules">${act.rules.map((r) => `<li>${icon('check', 'sm')}<span>${esc(r)}</span></li>`).join('')}
        <li>${icon('gift', 'sm')}<span>Each finished round is claimed through a sponsor: the ad reward${rewardText(a.max_reward) ? ' plus up to ' + esc(rewardText(a.max_reward)) : ''}.</span></li></ul>
      <div class="row spread"><span class="muted small num">Rounds today: ${nf(a.today || 0)} / ${nf(a.limit || 0)}</span></div>
      <button class="btn block" id="start" ${out ? 'disabled' : ''}>${icon('play')} ${out ? 'All rounds played today' : esc(act.cta || 'Start round')}</button>
    </section></div><div>
      ${runs.length ? `<section class="card"><div class="card-head"><h2>${icon('gift')} Rewards to claim</h2><span class="chip gold">${runs.length}</span></div><div data-runs class="grid"></div></section>`
        : `<section class="card flat"><h2>${icon('info')} How rounds pay</h2><p class="muted small">Finish a round, open the sponsor from the result screen and claim. Finished rounds stay claimable here for 24 hours.</p></section>`}
    </div></div>`;
  const st = $('#start', main);
  st.dataset.busy = 'Starting…';
  st.addEventListener('click', busy(st, () => startRound(main)));
  const box = $('[data-runs]', main);
  runs.forEach((r) => {
    const row = document.createElement('div');
    row.className = 'grid';
    row.innerHTML = `<div class="row spread"><span class="muted small">${esc(act.scoreText ? act.scoreText(r) : 'Score ' + r.score)}</span><span class="chip gold num">${esc(rewardText(r.reward) || 'Round reward')}</span></div>`;
    row.append(ticket(r.ticket, { label: 'Open sponsor to claim', hint: false }));
    box.append(row);
  });
}
async function startRound(main) {
  const act = A.activity;
  const r = await call('run.start');
  document.body.classList.add('wz-playing');
  main.innerHTML = `<section class="card"><div class="hud"><div class="grow"><b id="hud-l">${esc(act.name)}</b><div class="meter"><i id="hud-m"></i></div></div>
      <span class="chip num" id="hud-v"></span><button class="icon-btn" id="quit" aria-label="Quit round">${icon('quit')}</button></div></section>
    <section class="card stage" id="stage" aria-live="polite"></section>`;
  main.focus({ preventScroll: true });
  const ctx = {
    run: r.run,
    step: (data) => call('run.step', { run: r.run, data }),
    hud: ({ label, value, p } = {}) => { if (label != null) $('#hud-l').textContent = label; if (value != null) $('#hud-v').textContent = value; if (p != null) setP($('#hud-m'), '--p', Math.min(1, Math.max(0, p)).toFixed(4)); },
    done: (res) => { if (roundCleanup) { try { roundCleanup(); } catch { /* ignore */ } roundCleanup = null; } roundResult(main, res); },
    fail: (e) => { document.body.classList.remove('wz-playing'); toast(e.message, 'bad'); go('play', true); },
  };
  $('#quit').addEventListener('click', async () => {
    if (!(await ask('Quit this round?', 'This round ends without a reward. You can start a new one right away.', 'Quit round', 'Keep playing', { danger: true }))) return;
    go('play', true);
  });
  roundCleanup = act.mount($('#stage'), r, ctx) || null;
}
function roundResult(main, res) {
  document.body.classList.remove('wz-playing');
  if (res.state) applyState(res.state);
  const act = A.activity;
  const info = act.result ? act.result(res) : { title: 'Round complete', big: String(res.score ?? ''), sub: '' };
  main.innerHTML = `<section class="card result">
      ${info.art || ''}<h1 tabindex="-1">${esc(info.title)}</h1>
      <div class="big num">${esc(info.big)}</div><p class="muted">${esc(info.sub || '')}</p>
      <div class="chips">${rewardText(res.reward) ? `<span class="chip gold num">${esc(rewardText(res.reward))}</span>` : ''}<span class="chip">${icon('megaphone', 'sm')} + sponsored reward</span>${boostText(ST) ? `<span class="boost">${icon('bolt', 'sm')} ${esc(boostText(ST))}</span>` : ''}</div>
      <div data-tk></div>
      <div class="grid two"><button class="btn ghost" id="again">${icon('refresh')} Play again</button><a class="btn ghost" href="#home">${icon('home')} Home</a></div>
    </section>`;
  const box = $('[data-tk]', main);
  box.replaceWith(res.ticket ? ticket(res.ticket, { label: 'Open sponsor to claim' }) : lockedTicket());
  const again = $('#again', main);
  again.dataset.busy = 'Starting…';
  again.addEventListener('click', busy(again, () => startRound(main)));
  $('h1', main).focus();
}

async function viewWallet(main) {
  await A.wallet(main, api);
}

let actTab = 'web';
async function viewActivity(main, before = 0, list = null) {
  const extra = A.history;
  if (!list) {
    main.innerHTML = `<div class="wz-view-title"><div><h1 tabindex="-1">Activity</h1><p class="muted small">Newest first.</p></div></div>
      ${extra ? `<div class="seg" role="group" aria-label="History"><button type="button" data-a="web" aria-pressed="${actTab === 'web'}">Browser rewards</button><button type="button" data-a="app" aria-pressed="${actTab === 'app'}">${esc(extra.label)}</button></div>` : ''}
      <section class="card" data-box></section>`;
    $$('.seg button', main).forEach((b) => b.addEventListener('click', () => { actTab = b.dataset.a; viewActivity(main); }));
  }
  const box = $('[data-box]', main);
  if (actTab === 'app' && extra) { await extra.render(box, api); return; }
  const d = await call('earn.history', before ? { before } : {});
  if (d.assets && ST) ST.assets = { ...ST.assets, ...d.assets };
  const KIND = { sponsor: ['Sponsored reward', 'megaphone'], run: ['Round reward', 'play'], mission: ['Mission reward', 'target'] };
  const items = d.rows.map((x) => {
    const [name, ic] = KIND[x.kind] || [x.label || 'Reward', 'gift'];
    return `<li><span class="thumb">${icon(ic)}</span><span class="grow"><span class="t">${esc(x.kind === 'mission' ? x.label : name)}</span><span class="m">${esc(when(x.at))}</span></span>
      <span class="amt plus num parts">${Object.entries(x.paid || {}).filter(([, n]) => Number(n) > 0).map(([a, n]) => `<span>${esc('+' + units(a, n, false))} <span class="u">${esc(unitLabel(a))}</span></span>`).join('') || '—'}</span></li>`;
  }).join('');
  if (!list) {
    box.innerHTML = d.rows.length ? `<ul class="list" data-list>${items}</ul>` : `<p class="muted">No browser rewards yet. Claim your first one on the Earn screen.</p>`;
    list = $('[data-list]', box);
  } else list.insertAdjacentHTML('beforeend', items);
  $('[data-more]', box)?.remove();
  if (d.more && list) {
    list.insertAdjacentHTML('afterend', '<button class="btn ghost block" data-more>Show older</button>');
    const more = $('[data-more]', box);
    more.addEventListener('click', busy(more, () => viewActivity(main, d.rows[d.rows.length - 1].id, list)));
  }
}

// ----------------------------------------------------------------------------------------------------- account
async function account() {
  try { S = await http('/web-api/session'); CSRF = S.csrf || CSRF; } catch { /* use what we have */ }
  if (B.telegram_widget) loadTgWidget().catch(() => {});
  const linked = !!S.player?.telegram, origin = S.player?.origin;
  const canLink = !!(B.telegram_widget || S.link?.bot);
  const d = dialog(`${dlgHead('Account')}
    <div class="row nowrap"><span class="wz-avatar">${esc((S.google || '?').charAt(0).toUpperCase())}</span><span><b>${esc(S.google || 'Google account')}</b><br><span class="muted small">Signed in with Google</span></span></div>
    <section class="card flat"><div class="card-head"><h2>${icon('telegram')} Telegram</h2>${linked ? `<span class="tag ok">${icon('check', 'sm')} Connected</span>` : '<span class="tag">Not connected</span>'}</div>
      ${linked ? (origin === 'telegram' ? '<p class="muted small">Telegram and this browser open the same player.</p><button class="btn ghost block small" id="unlink">Disconnect this Google account</button>'
        : '<p class="muted small">This player started in the browser, so its Telegram connection stays. Contact support to change it.</p>')
        : `<p class="muted small">Connect to use the same player in the Telegram app.</p><button class="btn block small" id="link" ${canLink ? '' : 'disabled'}>Connect Telegram</button>${canLink ? '' : '<p class="muted small">Not set up for this site yet.</p>'}`}
    </section>
    <ul class="menu-list">
      <li><a href="#activity" data-close>${icon('history')}<span>Activity</span>${icon('chevron', 'sm')}</a></li>
      <li><button type="button" id="how">${icon('help')}<span>How rewards work</span>${icon('chevron', 'sm')}</button></li>
      ${A.support ? `<li><a href="#support" data-close>${icon('info')}<span>${esc(A.support.label || 'Support')}</span>${icon('chevron', 'sm')}</a></li>` : ''}
      ${B.support_url ? `<li><a href="${esc(B.support_url)}" target="_blank" rel="noopener">${icon('info')}<span>Support</span>${icon('external', 'sm')}</a></li>` : ''}
      <li><a href="/">${icon('globe')}<span>${esc(B.name)} website</span>${icon('chevron', 'sm')}</a></li>
      <li><button type="button" id="out">${icon('logout')}<span>Sign out</span></button></li>
    </ul>`, { sheet: true, label: 'Account' });
  $('#link', d)?.addEventListener('click', () => { d.close(); connectTelegram(); });
  $('#how', d).addEventListener('click', () => { d.close(); howItWorks(); });
  $('#out', d).addEventListener('click', signOut);
  const un = $('#unlink', d);
  un?.addEventListener('click', busy(un, async () => {
    if (!(await ask('Disconnect Google?', 'Your player stays in Telegram with everything in it. You can connect again later.', 'Disconnect', 'Keep', { danger: true }))) return;
    try { await http('/web-api/unlink', {}); location.replace('/play'); }
    catch (e) { if (e.code === 'REAUTH_REQUIRED') { d.close(); return reauth(e.message); } throw e; }
  }));
}
function howItWorks() {
  const s = ST || {};
  dialog(`${dlgHead('How browser rewards work')}
    <ol class="rules">
      <li>${icon('external', 'sm')}<span><b>Open a sponsor.</b> Every reward button opens one sponsor page from Monetag in a new tab. You tap it yourself: nothing opens on its own.</span></li>
      <li>${icon('clock', 'sm')}<span><b>Keep it open ${esc(s.dwell || 15)} seconds.</b> Our server times the visit; then the button turns into Claim.</span></li>
      <li>${icon('gift', 'sm')}<span><b>Claim.</b> Each claim is one ad and ${esc(payLine(s))}. Fractions carry over.</span></li>
      <li>${icon('target', 'sm')}<span><b>Missions and rounds</b> are claimed the same way, so every reward is paid for by a sponsor.</span></li>
      <li>${icon('shield', 'sm')}<span><b>Fair limits.</b> Telegram ads and browser rewards share one daily limit. Ad blockers, private DNS and Brave stop sponsored rewards.</span></li>
    </ol>
    <button class="btn block" data-close>Got it</button>`, { label: 'How rewards work' });
}

// -------------------------------------------------------------------------------------------- the module's API
const api = { B, call, http, esc, $, $$, icon, toast, dialog, dlgHead, ask, message, busy, askEmail, EMAIL_CODES, units, rewardText, when, left, nf, sleep,
  floatText, countUp, setP, meters, ticket, go, refresh, after, state: () => ST, session: () => S };

// -------------------------------------------------------------------------------------------------------- boot
async function boot() {
  sprite();
  if (!A) {
    try { A = (await import(B.assets?.app || '/play/play.js')).default(api); }
    catch (e) { return screenError('This page could not load completely. Check your connection and reload.'); }
    if (A.support) VIEWS.support = (main) => A.support.render(main, api);
  }
  if (B.guest) return guest();
  try { S = await http('/web-api/session'); }
  catch (e) { if (['SIGNED_OUT', 'PREVIEW_ONLY'].includes(e.code)) return; return screenError(e.message, () => boot()); }
  CSRF = S.csrf || CSRF;
  // Signed in: the sponsor check comes first (Brave, ad blockers, blocking DNS), before any account is created or used.
  screen(`<div class="icon-big">${icon('shield')}</div><h1 tabindex="-1">Checking your connection…</h1><p>This takes a moment.</p><span class="spin" aria-hidden="true"></span>`);
  const g = await guard(!!S.player);
  if (!g.ok) return screenBlocked(g.reason);
  blocked = '';
  if (!S.player) return choose();
  shell();
  view = '';
  const tab = location.hash.slice(1);
  await go(VIEWS[tab] ? tab : 'home', true);
}
window.addEventListener('hashchange', () => { const t = location.hash.slice(1); if (VIEWS[t] && $('#wz-main')) go(t); });
// Back from the sponsor tab, or after a while away: fresh tickets, and the sponsor check again every 20 minutes.
document.addEventListener('visibilitychange', async () => {
  if (document.hidden || B.guest || !S?.player || !$('#wz-main') || document.body.classList.contains('wz-playing')) return;
  if (Date.now() - guardAt > 20 * 60000) { const g = await guard(true); if (!g.ok) return screenBlocked(g.reason); }
  if (Date.now() - stAt > 60000) after();
});
window.addEventListener('offline', () => { if (!$('.offline')) document.body.insertAdjacentHTML('beforeend', '<div class="offline" role="status">You are offline. We will reconnect automatically.</div>'); });
window.addEventListener('online', () => { $('.offline')?.remove(); if ($('#wz-main')) after(); });
// A page restored from the back-forward cache re-checks its session (it may have signed out in another tab).
window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });
boot();

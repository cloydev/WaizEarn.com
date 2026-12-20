<?php
/**
 * Commands manager — what every bot replies (Bot Broadcast › Commands).
 *
 * Rebuilt 2026-09-22 after "I input everything and it doesn't save":
 *   - saving is database-only and answers at once; the Telegram menu is pushed
 *     by a separate `publish` call shown as a sync chip with Retry;
 *   - one modal, three levels: bots → one bot (Replies · Menu · Profile) → one
 *     reply editor with a pinned footer and a live Telegram preview;
 *   - every failure is spelled out next to the Save button, never only in a
 *     toast that disappears.
 * Backend: dashboard/api/start-cards.php + services/StartCardService.php.
 */
// Site root as a web path ("" live, "/waiz" on XAMPP), from wherever the
// dashboard entry script sits. The API path can be overridden by a test harness.
$cmRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
$cmConfig = [
    'api'   => (string) ($GLOBALS['WAIZ_CM_API'] ?? dashApiUrl('start-cards.php')),
    'dest'  => dashApiUrl('destinations.php'),   // channel post check for "Forward a channel post" (2026-11-15)
    'root'  => $cmRoot,
    'csrf'  => dashCsrfToken(),
    'group' => defined('WAIZ_EARN_GROUP_URL') ? (string) WAIZ_EARN_GROUP_URL : 'https://t.me/waizearn',
    'logos' => [
        'learnify' => $cmRoot . '/learnify/images/learnify-logo-64.png',
        'company'  => $cmRoot . '/images/waiz-logo-64.png',
        'hearnify' => $cmRoot . '/hearnify/images/hearnify-logo-256.png',
        'paldearn' => $cmRoot . '/learnify/images/icons/paldearn.png?v=20261021',
        'tracearn' => $cmRoot . '/tracearn/assets/logo.webp',
        'promoters' => $cmRoot . '/promoters/promoters_logo_96.png',
    ],
];
?>
<div class="dash-modal cm-modal" id="cmModal" aria-hidden="true">
  <div class="modal-backdrop" data-cm-close></div>
  <section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="cmHead" tabindex="-1">
    <header class="cm-top">
      <button type="button" class="cm-ib" data-cm-back hidden aria-label="Back"></button>
      <div class="cm-top-id"><span id="cmKicker">BOT REPLIES</span><h3 id="cmHead">Commands</h3></div>
      <button type="button" class="cm-sync" id="cmSync" hidden></button>
      <button type="button" class="cm-ib" data-cm-refresh title="Reload" aria-label="Reload"></button>
      <button type="button" class="cm-ib" data-cm-x aria-label="Close"></button>
    </header>
    <div class="cm-body" id="cmBody"></div>
    <footer class="cm-foot" id="cmFoot" hidden></footer>
    <input type="file" id="cmFile" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" multiple hidden>
  </section>
</div>
<style>
/* Up to five images / videos per reply and "Forward a channel post" (2026-11-15). */
#cmModal .cm-mcount{margin-left:6px;font-style:normal;font-weight:800;color:var(--muted)}
#cmModal .cm-mlist{display:grid;grid-template-columns:repeat(auto-fill,minmax(96px,1fr));gap:8px;padding:2px;border-radius:12px;transition:background .15s}
#cmModal .cm-mlist.over{background:color-mix(in srgb,var(--accent) 10%,transparent)}
#cmModal .cm-mitem{position:relative;margin:0;min-height:96px;overflow:hidden;border:1px solid var(--line-soft,#2b343c);border-radius:11px;background:#0f1418}
#cmModal .cm-mitem img,#cmModal .cm-mitem video{display:block;width:100%;height:100%;max-height:140px;min-height:96px;object-fit:contain}
#cmModal .cm-mitem-k{position:absolute;left:6px;bottom:6px;display:grid;place-items:center;width:22px;height:22px;border-radius:50%;background:rgba(0,0,0,.6);color:#fff}
#cmModal .cm-mitem-k .cm-i{width:12px;height:12px}
#cmModal .cm-mitem-n{position:absolute;left:6px;top:6px;min-width:20px;height:20px;padding:0 6px;border-radius:999px;background:rgba(0,0,0,.65);color:#fff;font-size:11px;font-weight:800;line-height:20px;text-align:center}
#cmModal .cm-mitem-acts{position:absolute;right:5px;top:5px;display:flex;gap:4px}
#cmModal .cm-mitem-acts button{display:grid;place-items:center;width:24px;height:24px;padding:0;border:0;border-radius:8px;background:rgba(0,0,0,.65);color:#fff;cursor:pointer}
#cmModal .cm-mitem-acts button.danger:hover{background:#c0392b}
#cmModal .cm-mitem-acts .cm-i{width:14px;height:14px}
#cmModal .cm-mitem .cm-mtile-badge{top:auto;bottom:6px;left:6px}
#cmModal .cm-mitem.add{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px;padding:10px;border:1.5px dashed #3e4953;color:var(--muted);font:inherit;text-align:center;cursor:pointer}
#cmModal .cm-mitem.add:hover{border-color:var(--accent);color:var(--text,#e8ecef)}
#cmModal .cm-mitem.add b{font-size:12px}
#cmModal .cm-mitem.add small{font-size:11px;opacity:.8}
#cmModal .cm-mnote{display:flex;gap:6px;align-items:flex-start;margin:8px 0 0;font-size:12px;color:var(--muted)}
#cmModal .cm-mnote .cm-i{flex:none;width:14px;height:14px;margin-top:2px}
#cmModal #cmMedia .cm-up{margin-top:8px}
#cmModal .cm-fwd-row{display:flex;gap:8px;align-items:center;min-width:0}
#cmModal .cm-fwd-row input{flex:1;min-width:0}
#cmModal .cm-fwd-row .cm-btn{flex:none}
#cmModal .cm-fwd-note{display:block;margin-top:6px;font-size:12px;line-height:1.45;color:var(--muted,#8a94a6)}
#cmModal .cm-fwd-note.ok{color:var(--ok,#1f9d61)}
#cmModal .cm-fwd-note.warn{color:var(--warn,#b7791f)}
#cmModal .cm-fwd-note.bad{color:var(--bad,#d64545)}
#cmModal .cm-ph-fwd{align-self:flex-start;display:flex;align-items:center;gap:6px;width:min(100%,330px);padding:9px 11px;border-left:3px solid var(--accent);border-radius:10px;background:#1f262c;color:#cfd6dc;font-size:12px}
#cmModal .cm-ph-fwd .cm-i{width:14px;height:14px}
</style>
<script>
(() => {
'use strict';
const CFG = <?= json_encode($cmConfig, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const modal = document.getElementById('cmModal');
if (!modal) return;
const $ = (sel, root = modal) => root.querySelector(sel);
const $$ = (sel, root = modal) => [...root.querySelectorAll(sel)];
const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const clone = (v) => JSON.parse(JSON.stringify(v));
const chars = (s) => [...String(s || '')].length;
/* dashboard-ux.js loads AFTER page scripts on a direct visit, so WaizUX is
   looked up each time it is used, never captured at start-up. */
const UXo = () => window.WaizUX || null;
const toast = (type, title, message = '') => UXo() ? UXo().toast({ type, title, message, duration: type === 'error' || type === 'warn' ? 9000 : 5000 }) : null;

const body = $('#cmBody'), foot = $('#cmFoot'), head = $('#cmHead'), kicker = $('#cmKicker'), syncEl = $('#cmSync'), fileInput = $('#cmFile');

/* ---------------------------------------------------------------- icons */
const I = {
  back: '<path d="M15 5l-7 7 7 7"/>', chev: '<path d="M9 5l7 7-7 7"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>',
  sync: '<path d="M20 11a8 8 0 0 0-14.3-4.9L4 8"/><path d="M4 4v4h4"/><path d="M4 13a8 8 0 0 0 14.3 4.9L20 16"/><path d="M20 20v-4h-4"/>',
  plus: '<path d="M12 5v14M5 12h14"/>', slash: '<rect x="3.5" y="3.5" width="17" height="17" rx="4"/><path d="M14.5 7.5l-5 9"/>',
  calendar: '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
  trophy: '<path d="M8 4h8v5a4 4 0 0 1-8 0z"/><path d="M8 6H4.5a3 3 0 0 0 3.5 4M16 6h3.5a3 3 0 0 1-3.5 4M12 13v4M8.5 20.5h7M10 17h4v3.5h-4z"/>',
  play: '<path d="M8 5.5v13l10-6.5z"/>', check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
  alert: '<path d="M12 3.8 21.5 20h-19z"/><path d="M12 10v4M12 17h.01"/>',
  key: '<circle cx="8" cy="15" r="4"/><path d="M10.8 12.2 20 3M16 7l2.5 2.5M14 9l2 2"/>',
  info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
  list: '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>',
  pin: '<path d="M9 4h6l-1 6 3 3H7l3-3z"/><path d="M12 13v7"/>', up: '<path d="M6 15l6-6 6 6"/>', down: '<path d="M6 9l6 6 6-6"/>',
  image: '<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-8.5 8.5"/>',
  video: '<rect x="3" y="6" width="13" height="12" rx="2.5"/><path d="M16 10.5l5-3v9l-5-3z"/>',
  text: '<path d="M5 6.5V5h14v1.5M12 5v14M9 19h6"/>',
  grid: '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
  send: '<path d="M21 3 10.5 13.5"/><path d="M21 3l-6.5 18-4-7.5L3 9.5z"/>',
  copy: '<rect x="8.5" y="8.5" width="12" height="12" rx="2.5"/><path d="M15.5 8.5V6A2.5 2.5 0 0 0 13 3.5H6A2.5 2.5 0 0 0 3.5 6v7A2.5 2.5 0 0 0 6 15.5h2.5"/>',
  trash: '<path d="M4 7h16M9.5 7V4.8h5V7M6.5 7l1 13h9l1-13"/><path d="M10.5 11v5.5M13.5 11v5.5"/>',
  upload: '<path d="M12 15V4M7.5 8.5 12 4l4.5 4.5"/><path d="M4 15v3.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5V15"/>',
  msg: '<path d="M4 5.5h16v10H9l-5 4z"/>',
  link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
  share: '<circle cx="18" cy="5.5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/><path d="M8.2 10.8l7.6-4.1M8.2 13.2l7.6 4.1"/>',
  forward: '<path d="M14 5l7 7-7 7"/><path d="M21 12H9a6 6 0 0 0-6 6v1"/>',
  rocket: '<path d="M5 15c-1.5 1.5-2 4.5-2 6 1.5 0 4.5-.5 6-2"/><path d="M9 15l-3-3c1.5-5 5.5-9 13-9 0 7.5-4 11.5-9 13z"/><circle cx="14.5" cy="9.5" r="1.8"/>',
  ext: '<path d="M14 4h6v6"/><path d="M20 4 11 13"/><path d="M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"/>',
  lock: '<rect x="5" y="11" width="14" height="9.5" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
  menu: '<path d="M4 7h16M4 12h16M4 17h16"/>',
  gift: '<rect x="3.5" y="8" width="17" height="4" rx="1"/><path d="M5 12v8h14v-8M12 8v12"/><path d="M12 8c-1.5-3-5-3.5-5-1s3.5 1 5 1 5 1.5 5-1-3.5-2-5 1z"/>',
  chat: '<path d="M20 11.5a7.5 7.5 0 0 1-11 6.6L4 19.5l1.4-4.5A7.5 7.5 0 1 1 20 11.5z"/>',
  star: '<path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z"/>',
  eyeoff: '<path d="M3 3l18 18"/><path d="M10.6 5.1A9.7 9.7 0 0 1 12 5c5 0 9 4.5 10 7-.4 1-1.3 2.4-2.6 3.7M6.6 6.6C4.4 8 2.9 10.2 2 12c1 2.5 5 7 10 7 1.8 0 3.4-.6 4.8-1.4"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
};
const ico = (name, cls = '') => `<svg class="cm-i ${cls}" viewBox="0 0 24 24" aria-hidden="true">${I[name] || I.info}</svg>`;
const colsIcon = (n) => `<svg viewBox="0 0 20 12" aria-hidden="true">${Array.from({ length: n }, (_, i) => { const w = (20 - (n - 1) * 2) / n; return `<rect x="${(i * (w + 2)).toFixed(2)}" y="1" width="${w.toFixed(2)}" height="10" rx="2"/>`; }).join('')}</svg>`;
$('[data-cm-back]').innerHTML = ico('back');
$('[data-cm-refresh]').innerHTML = ico('sync');
$('[data-cm-x]').innerHTML = ico('x');

const logo = (bot, label, cls = '') => `<span class="cm-logo ${cls}" data-letter="${esc(String(label || bot || '?').trim().charAt(0).toUpperCase())}">${CFG.logos[bot] ? `<img src="${esc(CFG.logos[bot])}" alt="" loading="lazy">` : ''}</span>`;
const bindLogos = (root) => $$('.cm-logo img', root).forEach((img) => img.addEventListener('error', () => img.remove(), { once: true }));
// A live ranking picture ("live:rank:<app>", 2026-11-29) shows as its stand-in card from the shared kit (cm-kit.js).
const liveOf = (path) => (window.CM && CM.liveApp ? CM.liveApp(path) : '');
const mediaUrl = (path) => liveOf(path) ? CM.liveSrc(path) : /^https?:\/\//i.test(path) ? path : CFG.root + '/' + String(path || '').replace(/^(\.\.\/|\.\/|\/)+/, '');

/* ---------------------------------------------------------------- state */
const S = { rows: [], bot: null, view: 'bots', tab: 'replies', draft: null, dirty: false, sync: {}, profile: {}, menuDraft: null, flash: '', loaded: false };
const row = () => S.rows.find((r) => r.bot === S.bot) || null;
const pubTimers = {};

/* ---------------------------------------------------------------- transport */
async function api(operation, payload = {}, timeout = 20000) {
  const ctl = new AbortController();
  const timer = setTimeout(() => ctl.abort(), timeout);
  try {
    const r = await fetch(CFG.api, {
      method: 'POST', credentials: 'same-origin', signal: ctl.signal,
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CFG.csrf },
      body: JSON.stringify({ ...payload, operation, csrf_token: CFG.csrf }),
    });
    const text = await r.text();
    let j;
    try { j = JSON.parse(text); }
    catch (_) {
      if (r.redirected || /<form|sign in|password/i.test(text)) throw new Error('Your dashboard session ended. Reload the page and sign in again.');
      throw new Error(`The server answered with a page instead of data (HTTP ${r.status}). A PHP error or the host firewall blocked the request.`);
    }
    if (j && j.success === false && !j.message && j.error) j.message = j.error.message + (r.status === 403 ? ' (security token — reload the page)' : '');
    return j;
  } catch (e) {
    if (e && e.name === 'AbortError') throw new Error(`No answer after ${Math.round(timeout / 1000)} s. Check the connection, then press Reload.`);
    if (e instanceof TypeError) throw new Error('Could not reach the dashboard. Check your connection.');
    throw e;
  } finally { clearTimeout(timer); }
}
async function must(operation, payload, timeout) {
  const j = await api(operation, payload, timeout);
  if (!j || !j.success) throw new Error((j && j.message) || 'The action failed.');
  return j;
}

/* ---------------------------------------------------------------- open / close */
function openModal() {
  modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false');
  document.body.classList.add('modal-open');
  // Focus inside the dialog so Esc and Ctrl+S reach its key handler.
  if (!modal.contains(document.activeElement)) $('.cm-dialog').focus({ preventScroll: true });
  if (!S.loaded) load(); else paint();
}
function closeModal() {
  modal.classList.remove('open'); modal.setAttribute('aria-hidden', 'true');
  if (!document.querySelector('.dash-modal.open')) document.body.classList.remove('modal-open');
}
async function confirmLeave() {
  if (S.view !== 'edit' || !S.dirty) return true;
  const ok = UXo() ? await UXo().confirm({ tone: 'warn', icon: 'alert', kicker: 'UNSAVED CHANGES', title: 'Discard this edit?', message: 'Your changes to /' + (S.draft?.command || '') + ' were not saved.', confirmText: 'Discard', cancelText: 'Keep editing' }) : window.confirm('Discard unsaved changes?');
  if (!ok) return false;
  dropDraftUpload();
  S.dirty = false;
  return true;
}
function dropDraftUpload() {
  // Files uploaded in this edit and never saved are removed; saved ones are kept (the server checks again).
  const d = S.draft;
  if (!d) return;
  (d.media || []).forEach((m) => { if (!(d.savedMediaList || []).includes(m.path)) api('remove_image', { image_path: m.path }).catch(() => {}); });
}
async function tryClose() { if (await confirmLeave()) { if (S.view === 'edit') { S.view = 'bot'; S.draft = null; } closeModal(); } }
async function goBack() {
  if (S.view === 'edit') { if (!(await confirmLeave())) return; S.view = 'bot'; S.draft = null; return paint(); }
  if (S.view === 'bot') { S.view = 'bots'; S.bot = null; return paint(); }
}
$$('[data-cm-close],[data-cm-x]').forEach((b) => b.addEventListener('click', tryClose));
$('[data-cm-back]').addEventListener('click', goBack);
$('[data-cm-refresh]').addEventListener('click', async () => { if (await confirmLeave()) { if (S.view === 'edit') { S.view = 'bot'; S.draft = null; } S.profile = {}; load(); } });
modal.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && !document.querySelector('.ux-dialog-host')) { e.preventDefault(); tryClose(); }
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && S.view === 'edit') { e.preventDefault(); save(); }
});

/* ---------------------------------------------------------------- data */
async function load(silent = false, quiet = false) {
  if (!silent) { foot.hidden = true; body.innerHTML = '<div class="cm-skel"><i></i><i></i><i></i><i></i></div>'; }
  try {
    const j = await must('list', {}, 25000);
    S.rows = j.rows || []; S.loaded = true;
    updatePageCard();
    if (modal.classList.contains('open')) paint();
    return true;
  } catch (e) {
    if (silent) { if (!quiet) toast('warn', 'List not refreshed', e.message); return false; }
    body.innerHTML = `<div class="cm-alert bad">${ico('alert')}<span><b>Could not load the bots.</b> ${esc(e.message)}</span><button type="button" class="cm-btn" data-retry>${ico('sync')}<span>Retry</span></button></div>`;
    $('[data-retry]').onclick = () => load();
    return false;
  }
}
function updatePageCard() {
  const el = document.getElementById('sbStartCount');
  if (!el) return;
  const n = S.rows.reduce((sum, r) => sum + (r.configured ? 1 : 0) + (r.commands || []).length, 0);
  el.textContent = n + ' repl' + (n === 1 ? 'y' : 'ies');
}
/* Up to five images / videos per reply — two or more go as one Telegram album — and a channel post the reply forwards
   first (owner, 2026-11-15: "Media 0/1 should be Media 0/5" · "paste the WaizEarn channel post link"). A reply saved
   before keeps its single file as a one-item list. */
const MEDIA_MAX = 5;
const mediaList = (list, path, type) => (Array.isArray(list) ? list : (path ? [{ path, type }] : []))
  .filter((m) => m && m.path).slice(0, MEDIA_MAX).map((m) => ({ path: String(m.path), type: m.type === 'video' ? 'video' : 'image' }));
const postLink = (s) => /^(https?:\/\/)?(www\.)?(t|telegram)\.me\/(c\/\d+|s\/[A-Za-z][A-Za-z0-9_]{3,31}|[A-Za-z][A-Za-z0-9_]{3,31})(\/\d+)+\/?(\?.*)?$/i.test(String(s || '').trim());
function replies(r) {
  const list = [];
  if (r.configured) list.push({ command: 'start', isStart: true, title: r.title || '', body: r.body || '', media: mediaList(r.media, r.image_path, r.media_type), forward_link: r.forward_link || '', buttons: clone(r.buttons || []), columns: Number(r.button_columns) || 1, enabled: !!r.enabled, description: 'Open the app' });
  (r.commands || []).forEach((c) => list.push({ command: c.command_name, isStart: false, title: c.title || '', body: c.body || '', media: mediaList(c.media, c.media_path, c.media_type), forward_link: c.forward_link || '', buttons: clone(c.buttons || []), columns: Number(c.button_columns) || 1, enabled: !!Number(c.is_enabled), description: c.command_description || '' }));
  list.forEach((c) => { c.media_path = c.media[0]?.path || ''; c.media_type = c.media[0]?.type || 'none'; });
  return list;
}
function menuState(r) {
  if (!r.ready) return { cls: 'off', icon: 'key', label: 'No token', tip: 'Add this bot\'s API token to publish replies.' };
  if (S.sync[r.bot]) return { cls: 'busy', icon: 'sync', label: 'Syncing…', tip: 'Updating the Telegram menu…' };
  const m = r.menu || {};
  if (m.in_sync) return { cls: 'ok', icon: 'check', label: 'Synced', tip: 'Telegram shows exactly what is saved' + (m.synced_at ? ' · ' + m.synced_at : '') };
  if (m.ok === false) return { cls: 'bad', icon: 'alert', label: 'Not synced', tip: m.message || 'Telegram refused the last update.' };
  return { cls: 'stale', icon: 'sync', label: 'Sync', tip: 'Saved changes are not on Telegram yet.' };
}

/* ---------------------------------------------------------------- publish */
function queuePublish(bot, delay = 500) {
  const r = S.rows.find((x) => x.bot === bot);
  if (!r || !r.ready) { paintSync(); return; }
  if (r.menu) r.menu.in_sync = false;
  clearTimeout(pubTimers[bot]);
  S.sync[bot] = true; paintSync();
  pubTimers[bot] = setTimeout(() => publish(bot), delay);
}
async function publish(bot, loud = false) {
  clearTimeout(pubTimers[bot]);
  S.sync[bot] = true; paintSync(); paintMenuStatus();
  const r = S.rows.find((x) => x.bot === bot);
  try {
    const j = await must('publish', { bot }, 45000);
    if (r && j.menu) r.menu = j.menu;
    if (!j.published) toast('warn', 'Saved — Telegram menu not updated', j.warning);
    else if (loud) toast('success', 'Telegram menu updated', `${j.count} command${j.count === 1 ? '' : 's'} · ${j.telegram_ms} ms`);
  } catch (e) {
    if (r) r.menu = { ...(r.menu || {}), in_sync: false, ok: false, message: e.message };
    toast('warn', 'Saved — Telegram menu not updated', e.message);
  } finally {
    delete S.sync[bot];
    paintSync(); paintMenuStatus();
    if (S.view === 'bots' && modal.classList.contains('open')) paintBots();
  }
}
syncEl.addEventListener('click', () => { const r = row(); if (r && r.ready && !S.sync[r.bot]) publish(r.bot, true); });

/* ---------------------------------------------------------------- painting */
function setHead(k, title, back) { kicker.textContent = k; head.textContent = title; $('[data-cm-back]').hidden = !back; }
function paint() {
  foot.hidden = true; foot.innerHTML = '';
  if (S.view === 'edit' && S.draft && row()) return paintEditor();
  if (S.view === 'bot' && row()) return paintBot();
  S.view = 'bots';
  return paintBots();
}
function paintSync() {
  const r = row();
  if (!r || S.view === 'bots' || !modal.classList.contains('open')) { syncEl.hidden = true; return; }
  const m = menuState(r);
  syncEl.hidden = false;
  syncEl.className = 'cm-sync ' + m.cls;
  syncEl.title = m.tip;
  syncEl.disabled = m.cls === 'busy' || m.cls === 'off';
  syncEl.innerHTML = `${ico(m.icon)}<span>${esc(m.cls === 'bad' ? 'Retry sync' : m.cls === 'stale' ? 'Sync menu' : m.label)}</span>`;
}

/* Level 1 — bots */
function paintBots() {
  setHead('BOT REPLIES', 'Commands', false);
  paintSync();
  body.innerHTML = `
    <p class="cm-intro">${ico('info')}<span>Pick a bot. Every reply that is <b>on</b> also appears in that bot's Telegram menu.</span></p>
    <div class="cm-bots">${S.rows.map((r) => {
      const cmds = r.commands || [];
      const on = cmds.filter((c) => Number(c.is_enabled)).length + (r.configured && r.enabled ? 1 : 0);
      const total = cmds.length + (r.configured ? 1 : 0);
      const m = menuState(r);
      const start = r.configured ? (r.enabled ? ['ok', 'check', '/start is on'] : ['mute', 'eyeoff', '/start is off']) : ['warn', 'alert', 'No /start reply yet'];
      return `<button type="button" class="cm-bot${r.ready ? '' : ' is-off'}" data-bot="${esc(r.bot)}">
        <span class="cm-bot-top">${logo(r.bot, r.label)}<span class="cm-bot-id" title="${esc(r.label)} · @${esc(r.username || r.bot)}"><b>${esc(r.label)}</b><small>@${esc(r.username || '—')}</small></span>${ico('chev', 'cm-bot-go')}</span>
        <span class="cm-bot-stats">
          <span class="cm-stat" title="${on} on · ${total} saved">${ico('slash')}<b>${on}</b><small>/ ${total}</small></span>
          <span class="cm-stat ${start[0]}" title="${start[2]}">${ico(start[1])}<small>/start</small></span>
          <span class="cm-stat ${m.cls}" title="${esc(m.tip)}">${ico(m.icon)}<small>${esc(m.label)}</small></span>
        </span></button>`;
    }).join('') || '<p class="cm-empty">No bot is configured.</p>'}</div>`;
  bindLogos(body);
  $$('[data-bot]').forEach((b) => b.onclick = () => { S.bot = b.dataset.bot; S.view = 'bot'; S.tab = 'replies'; S.menuDraft = null; paint(); });
}

/* Level 2 — one bot */
function paintBot() {
  const r = row();
  setHead('@' + (r.username || r.bot), r.label, true);
  paintSync();
  const tabs = [['replies', 'slash', 'Replies'], ['menu', 'list', 'Menu'], ['profile', 'user', 'Profile']];
  body.innerHTML = `
    ${r.ready ? '' : `<div class="cm-alert warn">${ico('key')}<span><b>No bot token.</b> Replies save here, but Telegram receives them only after the token is added.</span></div>`}
    <nav class="cm-tabs" role="tablist">${tabs.map(([k, i, l]) => `<button type="button" role="tab" aria-selected="${S.tab === k}" class="${S.tab === k ? 'on' : ''}" data-tab="${k}">${ico(i)}<span>${l}</span></button>`).join('')}</nav>
    <div id="cmPane"></div>`;
  $$('[data-tab]').forEach((b) => b.onclick = () => { S.tab = b.dataset.tab; paintBot(); });
  const pane = $('#cmPane');
  if (S.tab === 'menu') return paintMenu(pane, r);
  if (S.tab === 'profile') return paintProfile(pane, r);
  return paintReplies(pane, r);
}

const TEMPLATES = [
  { name: 'help', icon: 'info', hint: 'Lists this bot\'s commands' },
  { name: 'invite', icon: 'share', hint: 'Personal invite link + Share' },
  { name: 'rewards', icon: 'gift', hint: 'Sends members into the app' },
  { name: 'support', icon: 'chat', hint: 'Links to your community' },
  { name: 'about', icon: 'star', hint: 'What this app is' },
];
function template(name, r) {
  const menu = (r.menu && r.menu.commands) || [];
  switch (name) {
    case 'help': return { title: 'How can I help, {name}?', description: 'What this bot can do', body: menu.length ? menu.map((c) => `/${c.command} — ${c.description}`).join('\n') : '/start — open the app', buttons: [{ type: 'open_app', text: '🚀 Open app' }], columns: 1 };
    case 'invite': return { title: 'Invite friends, earn together', description: 'Your personal invite link', body: 'Share your personal link — every friend who joins through it is counted for you.\n\n{start}', buttons: [{ type: 'share_invite', text: '📨 Share invite' }, { type: 'open_app', text: '🚀 Open app' }], columns: 2 };
    case 'rewards': return { title: 'Your rewards are waiting', description: 'Open your rewards', body: 'Open the app to see your balance, rankings and today\'s rewards.', buttons: [{ type: 'open_app', text: '🎁 Open rewards' }], columns: 1 };
    case 'support': return { title: 'Need help, {name}?', description: 'Talk to the team', body: 'Our team and community are here. Tap below to reach us.', buttons: [{ type: 'link', text: '💬 Community', url: CFG.group }], columns: 1 };
    case 'about': return { title: 'About ' + r.label, description: 'What ' + r.label + ' is', body: r.label + ' runs right inside Telegram. Tap below to open it.', buttons: [{ type: 'open_app', text: 'Open ' + r.label }], columns: 1 };
  }
  return {};
}

function paintReplies(pane, r) {
  const list = replies(r);
  const cmds = list.filter((c) => !c.isStart);
  const existing = new Set(list.map((c) => c.command));
  pane.innerHTML = `
    <div class="cm-list">
      ${r.configured ? '' : `<button type="button" class="cm-row cm-ghost" data-new-start>${ico('plus')}<span><b>/start</b><small>Create the welcome reply — the first thing every member sees</small></span></button>`}
      ${list.map((c) => rowHtml(c, cmds)).join('')}
      ${cmds.length ? '' : `<p class="cm-empty sm">${ico('slash')}No commands yet — name one below or pick a quick start.</p>`}
    </div>
    <form class="cm-add" id="cmAdd" autocomplete="off" novalidate>
      <span class="cm-add-slash">/</span>
      <input id="cmAddName" maxlength="32" placeholder="new_command" aria-label="New command name" spellcheck="false" autocapitalize="off">
      <button type="submit" class="cm-btn primary">${ico('plus')}<span>Add</span></button>
    </form>
    <div class="cm-templates"><small>Quick start</small>${TEMPLATES.filter((t) => !existing.has(t.name)).map((t) => `<button type="button" class="cm-chip" data-tpl="${t.name}" title="${esc(t.hint)}">${ico(t.icon)}/${t.name}</button>`).join('') || '<small style="text-transform:none;letter-spacing:0">All added</small>'}</div>`;
  if (S.flash) { const el = pane.querySelector(`[data-cmd="${CSS.escape(S.flash)}"]`); if (el) { el.classList.add('flash'); el.scrollIntoView({ block: 'nearest' }); } S.flash = ''; }

  const ns = $('[data-new-start]', pane);
  if (ns) ns.onclick = () => openEditor('start', { isNew: true, template: { title: 'Welcome to ' + r.label + ', {name}!', body: 'Tap the button below to open the app.', buttons: [{ type: 'open_app', text: '🚀 Open ' + r.label }], columns: 1 } });
  const nameIn = $('#cmAddName', pane);
  nameIn.addEventListener('input', () => { const v = nameIn.value.toLowerCase().replace(/^\/+/, '').replace(/[^a-z0-9_]/g, ''); if (v !== nameIn.value) nameIn.value = v; nameIn.classList.remove('cm-bad'); });
  $('#cmAdd', pane).onsubmit = (e) => {
    e.preventDefault();
    const name = nameIn.value.trim();
    if (!/^[a-z0-9_]{1,32}$/.test(name)) { nameIn.classList.add('cm-bad'); nameIn.focus(); toast('error', 'Name the command', 'Use lowercase letters, numbers or underscores — e.g. help.'); return; }
    if (name === 'start') { if (r.configured) openEditor('start'); else ns?.click(); return; }
    if (existing.has(name)) { openEditor(name); return; }
    openEditor(name, { isNew: true });
  };
  $$('[data-tpl]', pane).forEach((b) => b.onclick = () => openEditor(b.dataset.tpl, { isNew: true, template: template(b.dataset.tpl, r) }));
  $$('.cm-row[data-cmd]', pane).forEach((el) => {
    const cmd = el.dataset.cmd;
    $('[data-edit]', el).onclick = () => openEditor(cmd);
    $('[data-toggle]', el).onchange = (e) => toggle(cmd, e.target.checked, e.target);
    $('[data-test]', el).onclick = () => testSend(cmd);
    const dup = $('[data-dup]', el); if (dup) dup.onclick = () => duplicate(cmd);
    $('[data-del]', el).onclick = (e) => del(cmd, e.currentTarget);
    $$('[data-move]', el).forEach((b) => b.onclick = () => move(cmd, Number(b.dataset.move)));
  });
}
function rowHtml(c, cmds) {
  const idx = cmds.findIndex((x) => x.command === c.command);
  const media = c.media || [];
  const kind = media.length > 1 ? ['image', media.length + ' images / videos (one album)'] : media.length ? (media[0].type === 'video' ? ['video', 'Video'] : ['image', 'Image']) : c.forward_link ? ['forward', 'Forwards a channel post'] : ['text', 'Text only'];
  const n = (c.buttons || []).filter((b) => String(b.text || '').trim()).length;
  return `<article class="cm-row${c.enabled ? '' : ' is-off'}" data-cmd="${esc(c.command)}">
    <span class="cm-move">${c.isStart ? `<i class="cm-pin" title="/start is always first">${ico('pin')}</i>` : `<button type="button" data-move="-1" ${idx <= 0 ? 'disabled' : ''} title="Move up" aria-label="Move /${esc(c.command)} up">${ico('up')}</button><button type="button" data-move="1" ${idx >= cmds.length - 1 ? 'disabled' : ''} title="Move down" aria-label="Move /${esc(c.command)} down">${ico('down')}</button>`}</span>
    <button type="button" class="cm-row-main" data-edit title="Edit /${esc(c.command)}">
      <code>/${esc(c.command)}</code>
      <span class="cm-row-title">${esc(c.title || (c.forward_link ? 'Forwards a channel post' : 'Untitled'))}</span>
      <span class="cm-row-meta"><i title="${kind[1]}">${ico(kind[0])}${media.length > 1 ? media.length : ''}</i>${c.forward_link && media.length ? `<i title="Forwards a channel post first">${ico('forward')}</i>` : ''}<i title="${n} button${n === 1 ? '' : 's'}">${ico('grid')}${n}</i></span>
    </button>
    <label class="cm-switch" title="${c.enabled ? 'On — members get this reply' : 'Off — no reply, not in the menu'}"><input type="checkbox" data-toggle ${c.enabled ? 'checked' : ''} aria-label="/${esc(c.command)} on or off"><i></i></label>
    <span class="cm-row-acts">
      <button type="button" class="cm-ib" data-test title="Send a test to Telegram" aria-label="Test /${esc(c.command)}">${ico('send')}</button>
      ${c.isStart ? '' : `<button type="button" class="cm-ib" data-dup title="Duplicate" aria-label="Duplicate /${esc(c.command)}">${ico('copy')}</button>`}
      <button type="button" class="cm-ib danger" data-del title="Delete" aria-label="Delete /${esc(c.command)}">${ico('trash')}</button>
    </span>
  </article>`;
}

/* Row actions */
async function toggle(cmd, on, input) {
  const r = row();
  input.disabled = true;
  try {
    await must('toggle', { bot: r.bot, command: cmd, enabled: on ? 1 : 0 });
    if (cmd === 'start') r.enabled = on;
    else { const c = (r.commands || []).find((x) => x.command_name === cmd); if (c) c.is_enabled = on ? 1 : 0; }
    const el = input.closest('.cm-row');
    if (el) { el.classList.toggle('is-off', !on); input.closest('.cm-switch').title = on ? 'On — members get this reply' : 'Off — no reply, not in the menu'; }
    queuePublish(r.bot);
  } catch (e) {
    input.checked = !on;
    toast('error', '/' + cmd + ' not changed', e.message);
  } finally { input.disabled = false; }
}
async function move(cmd, dir) {
  const r = row(), list = r.commands || [];
  const i = list.findIndex((c) => c.command_name === cmd), j = i + dir;
  if (i < 0 || j < 0 || j >= list.length) return;
  [list[i], list[j]] = [list[j], list[i]];
  S.flash = cmd; paintBot();
  try {
    const res = await must('reorder', { bot: r.bot, order: list.map((c) => c.command_name) });
    if (Array.isArray(res.commands)) r.commands = res.commands;
    queuePublish(r.bot, 900);
  } catch (e) {
    [list[i], list[j]] = [list[j], list[i]]; paintBot();
    toast('error', 'Order not saved', e.message);
  }
}
function del(cmd, trigger) {
  const r = row();
  const run = async () => { const j = await must('delete_command', { bot: r.bot, command: cmd }); await load(true); queuePublish(r.bot); return { ...j, message: 'Leaving the Telegram menu…' }; };
  const confirm = { tone: 'danger', icon: 'trash', kicker: 'DELETE REPLY', title: 'Delete /' + cmd + '?', message: cmd === 'start' ? 'New members get no welcome reply until /start is created again.' : 'The bot stops answering it and it leaves the Telegram menu.', confirmText: 'Delete' };
  if (UXo()) UXo().run({ trigger, label: 'Deleting', done: '/' + cmd + ' deleted', fail: 'Not deleted', confirm, task: run });
  else if (window.confirm(confirm.title)) run().catch((e) => alert(e.message));
}
function duplicate(cmd) {
  const r = row();
  const src = replies(r).find((c) => c.command === cmd);
  if (!src) return;
  const taken = new Set(replies(r).map((c) => c.command));
  let name = (cmd + '_copy').slice(0, 32), n = 2;
  while (taken.has(name)) name = (cmd.slice(0, 26) + '_copy' + n++).slice(0, 32);
  openEditor(name, { isNew: true, from: src });
}
async function testSend(cmd) {
  const r = row();
  if (!r.ready) { toast('warn', 'No bot token', 'This bot cannot send anything until its token is added.'); return; }
  let last = '';
  try { last = localStorage.getItem('cm.testChat') || ''; } catch (_) {}
  const answer = UXo() ? await UXo().prompt({
    kicker: 'SEND TEST', icon: 'send', title: 'Send /' + cmd + ' to Telegram',
    message: '@' + r.username + ' sends the saved reply exactly as members get it. The account must have pressed Start on this bot.',
    confirmText: 'Send test',
    field: { label: 'Telegram user ID', type: 'text', value: last, placeholder: 'e.g. 123456789', required: true, hint: 'The numeric ID, not the @username.' },
  }) : { value: window.prompt('Telegram user ID', last) };
  if (!answer || answer.value == null) return;
  const id = String(answer.value).trim();
  if (!/^-?\d{4,20}$/.test(id)) { toast('error', 'That is not a Telegram ID', 'Use the numeric ID, e.g. 123456789.'); return; }
  try { localStorage.setItem('cm.testChat', id); } catch (_) {}
  const task = () => must('test_send', { bot: r.bot, command: cmd, chat_id: id }, 150000);
  if (UXo()) await UXo().run({ label: 'Sending test', done: 'Test sent', fail: 'Test not delivered', working: '/' + cmd + ' → ' + id, task });
  else task().then((j) => alert(j.message)).catch((e) => alert(e.message));
}

/* Menu tab */
function menuStatusHtml(r) {
  const m = menuState(r), menu = r.menu || {};
  const detail = m.cls === 'ok' ? (menu.message || 'In sync') + (menu.synced_at ? ' · ' + menu.synced_at : '')
    : m.cls === 'bad' ? (menu.message || 'Telegram refused the update')
    : m.cls === 'off' ? 'Add the bot token first'
    : m.cls === 'busy' ? 'Talking to Telegram…' : 'Saved changes are waiting to be published';
  return `<div class="cm-status ${m.cls}">${ico(m.icon)}<span><b>${esc(m.label === 'Sync' ? 'Not published yet' : m.label)}</b><small>${esc(detail)}</small></span>${r.ready ? `<button type="button" class="cm-btn" data-sync-now ${m.cls === 'busy' ? 'disabled' : ''}>${ico('sync')}<span>Sync now</span></button>` : ''}</div>`;
}
function paintMenuStatus() {
  const slot = $('#cmMenuStatus'); const r = row();
  if (!slot || !r) return;
  slot.innerHTML = menuStatusHtml(r);
  const b = $('[data-sync-now]', slot); if (b) b.onclick = () => publish(r.bot, true);
}
function paintMenu(pane, r) {
  const m = r.menu || {};
  if (!S.menuDraft || S.menuDraft.bot !== r.bot) S.menuDraft = { bot: r.bot, mode: m.mode || 'commands', app_text: m.app_text || 'Open', app_url: m.app_url || '' };
  const d = S.menuDraft;
  const modes = [['commands', 'list', 'Commands', 'Opens the command list'], ['app', 'rocket', 'Open app', 'A button that launches your Mini App'], ['keep', 'lock', 'Keep', 'Leave BotFather\'s setting untouched']];
  pane.innerHTML = `<div class="cm-menu">
    <section class="cm-card">
      <header class="cm-card-h">${ico('list')}<b>Command menu</b><small>${(m.commands || []).length} listed</small></header>
      <div class="cm-tgmenu">${(m.commands || []).map((c) => `<div><code>/${esc(c.command)}</code><span>${esc(c.description)}</span></div>`).join('') || '<p class="cm-empty sm">Nothing is on — Telegram shows no menu.</p>'}</div>
      <div id="cmMenuStatus"></div>
      <p class="cm-hint">${ico('info')}<span>Order and descriptions come from the Replies tab. Use the arrows there to reorder.</span></p>
    </section>
    <section class="cm-card">
      <header class="cm-card-h">${ico('menu')}<b>Menu button</b><small>left of the message box</small></header>
      <div class="cm-modes">${modes.map(([k, i, l, h]) => `<button type="button" class="cm-mode${d.mode === k ? ' on' : ''}" data-mode="${k}" aria-pressed="${d.mode === k}">${ico(i)}<b>${l}</b><small>${h}</small></button>`).join('')}</div>
      <div class="cm-appf"${d.mode === 'app' ? '' : ' hidden'}>
        <label class="cm-f"><span>${ico('text')}Button label</span><input id="cmAppText" maxlength="64" value="${esc(d.app_text)}" placeholder="Open"></label>
        <label class="cm-f"><span>${ico('link')}Mini App address</span><input id="cmAppUrl" value="${esc(d.app_url)}" placeholder="https://…" inputmode="url" spellcheck="false"></label>
      </div>
      <div class="cm-card-f"><button type="button" class="cm-btn primary" id="cmMenuSave">${ico('check')}<span>Save &amp; sync</span></button></div>
    </section></div>`;
  paintMenuStatus();
  $$('[data-mode]', pane).forEach((b) => b.onclick = () => {
    d.mode = b.dataset.mode;
    $$('[data-mode]', pane).forEach((x) => { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', String(x === b)); });
    $('.cm-appf', pane).hidden = d.mode !== 'app';
  });
  const t = $('#cmAppText', pane), u = $('#cmAppUrl', pane);
  t.oninput = () => { d.app_text = t.value; t.classList.remove('cm-bad'); };
  u.oninput = () => { d.app_url = u.value; u.classList.remove('cm-bad'); };
  $('#cmMenuSave', pane).onclick = async (e) => {
    if (d.mode === 'app') {
      if (!d.app_text.trim()) { t.classList.add('cm-bad'); t.focus(); toast('error', 'Label the button', 'e.g. "Open".'); return; }
      if (!/^https:\/\/\S+$/i.test(d.app_url.trim())) { u.classList.add('cm-bad'); u.focus(); toast('error', 'HTTPS address needed', 'Telegram only opens Mini Apps over HTTPS.'); return; }
    }
    const task = async () => { const j = await must('menu_settings', { bot: r.bot, mode: d.mode, app_text: d.app_text.trim(), app_url: d.app_url.trim() }); if (r.menu) Object.assign(r.menu, { mode: d.mode, app_text: d.app_text.trim(), app_url: d.app_url.trim(), in_sync: false }); return j; };
    const out = UXo() ? await UXo().run({ trigger: e.currentTarget, label: 'Saving', done: 'Menu button saved', fail: 'Not saved', task }) : await task().then(() => ({ ok: true }));
    if (out.ok && r.ready) publish(r.bot, true);
  };
}

/* Profile tab */
async function paintProfile(pane, r) {
  if (!r.ready) { pane.innerHTML = `<div class="cm-alert warn">${ico('key')}<span>The profile lives on Telegram. Add this bot's token to edit it.</span></div>`; return; }
  const p = S.profile[r.bot];
  if (!p) {
    pane.innerHTML = '<div class="cm-skel"><i></i><i></i></div>';
    try {
      const j = await must('profile_get', { bot: r.bot }, 30000);
      S.profile[r.bot] = { ...j.profile, _orig: { ...j.profile } };
    } catch (e) {
      if (S.bot !== r.bot || S.tab !== 'profile') return;
      pane.innerHTML = `<div class="cm-alert bad">${ico('alert')}<span><b>Could not read the profile.</b> ${esc(e.message)}</span><button type="button" class="cm-btn" data-retry>${ico('sync')}<span>Retry</span></button></div>`;
      $('[data-retry]', pane).onclick = () => paintProfile(pane, r);
      return;
    }
    if (S.bot !== r.bot || S.tab !== 'profile' || S.view !== 'bot') return;
    return paintProfile(pane, r);
  }
  pane.innerHTML = `<div class="cm-prof">
    <form class="cm-card" id="cmProf" autocomplete="off" novalidate>
      <header class="cm-card-h">${ico('user')}<b>Bot profile</b><small>saved on Telegram</small></header>
      <label class="cm-f"><span>${ico('user')}Name <em data-c="name"></em></span><input name="name" maxlength="64" value="${esc(p.name)}"></label>
      <label class="cm-f"><span>${ico('text')}Short bio <em data-c="short_description"></em></span><textarea name="short_description" rows="2" maxlength="120">${esc(p.short_description)}</textarea></label>
      <label class="cm-f"><span>${ico('msg')}Intro · empty chat <em data-c="description"></em></span><textarea name="description" rows="5" maxlength="512">${esc(p.description)}</textarea></label>
      <p class="cm-hint">${ico('info')}<span>Telegram rate-limits name changes — change the name rarely.</span></p>
      <div class="cm-card-f"><button type="submit" class="cm-btn primary">${ico('check')}<span>Save to Telegram</span></button></div>
    </form>
    <aside class="cm-phone cm-intro-pv" id="cmProfPv"></aside></div>`;
  const form = $('#cmProf', pane);
  const limits = { name: 64, short_description: 120, description: 512 };
  const sync = () => {
    Object.keys(limits).forEach((k) => { p[k] = form.elements[k].value; const em = $(`[data-c="${k}"]`, form); em.textContent = chars(p[k]) + '/' + limits[k]; em.classList.toggle('over', chars(p[k]) > limits[k]); });
    $('#cmProfPv', pane).innerHTML = `${logo(r.bot, p.name || r.label)}<h4>${esc(p.name || r.label)}</h4><p class="cm-pv-bio">${esc(p.short_description || '@' + r.username)}</p>
      <div class="cm-pv-card"><b>What can this bot do?</b>${esc(p.description || 'No intro yet — members see an empty chat.')}</div><span class="cm-pv-start">START</span>`;
    bindLogos($('#cmProfPv', pane));
  };
  form.addEventListener('input', sync); sync();
  form.onsubmit = async (e) => {
    e.preventDefault();
    const task = async () => {
      const j = await must('profile_save', { bot: r.bot, name: p.name.trim(), short_description: p.short_description.trim(), description: p.description.trim(), name_changed: p.name.trim() !== (p._orig.name || '') ? 1 : 0 }, 40000);
      p._orig = { name: p.name.trim(), short_description: p.short_description.trim(), description: p.description.trim() };
      return j;
    };
    if (UXo()) await UXo().run({ trigger: form.querySelector('[type=submit]'), label: 'Saving', done: 'Profile updated', fail: 'Telegram refused the profile', task });
    else task().then((j) => alert(j.message)).catch((err) => alert(err.message));
  };
}

/* ---------------------------------------------------------------- level 3 — editor */
const BTYPES = { open_app: ['Auto Start', 'rocket'], tutorial: ['Tutorial Page', 'play'], share_invite: ['Share', 'share'], forward: ['Share this post', 'forward'], link: ['Link', 'link'] };
/* Tutorial Page (2026-11-25): the app opens and shows where its tutorials are; "company" = @waizearn_bot's Choose App Tutorial page. */
const TUTORIAL_APPS = ['paldearn', 'learnify', 'hearnify', 'company'];
/* One action dropdown (owner, 2026-11-24): "Auto Start <app>" for this bot's app and every other app, then Share / Share this post / Link. */
const APPNAME = { company: 'Waiz Earn', learnify: 'Learnify', paldearn: 'Pald Earn', hearnify: 'Hearnify', tracearn: 'Tracearn', promoters: 'Promoters' };
const actionOptions = (b, self, others) => Object.keys(BTYPES).map((t) => t === 'open_app'
  ? `<option value="open_app|"${b.type === 'open_app' && !b.target_app ? ' selected' : ''}>Auto Start ${esc(APPNAME[self?.bot] || self?.label || 'this bot\'s app')}</option>`
    + others.map((x) => `<option value="open_app|${esc(x.bot)}"${b.type === 'open_app' && b.target_app === x.bot ? ' selected' : ''}>Auto Start ${esc(APPNAME[x.bot] || x.label)}</option>`).join('')
  : t === 'tutorial'
    ? TUTORIAL_APPS.map((a) => `<option value="tutorial|${a}"${b.type === 'tutorial' && b.target_app === a ? ' selected' : ''}>${a === 'company' ? 'Choose App Tutorial' : esc(APPNAME[a]) + ' Tutorial Page'}</option>`).join('')
    : `<option value="${t}|"${b.type === t ? ' selected' : ''}>${BTYPES[t][0]}</option>`).join('');
function openEditor(cmd, opts = {}) {
  const r = row();
  const saved = replies(r).find((c) => c.command === cmd);
  const src = opts.from || (!opts.isNew ? saved : null);
  const isStart = cmd === 'start';
  const d = src ? clone(src) : { title: '', body: '', media: [], forward_link: '', buttons: [], columns: 1, enabled: true, description: '' };
  if (opts.template) Object.assign(d, clone(opts.template));
  d.command = cmd; d.isStart = isStart;
  d.isNew = !!opts.isNew || !saved;
  d.original = d.isNew ? '' : cmd;
  d.media = mediaList(d.media, d.media_path, d.media_type);
  d.forward_link = String(d.forward_link || '');
  d.savedMediaList = d.isNew ? [] : (saved ? (saved.media || []).map((m) => m.path) : []);
  // A duplicate starts with the same files; they are shared, never re-uploaded (and never removed by this edit).
  if (opts.from) d.savedMediaList = d.media.map((m) => m.path);
  syncFirst(d);
  d.buttons = (d.buttons || []).map((b) => ({ type: b.type === 'share' ? 'share_invite' : (b.type || 'link'), text: b.text || '', url: b.url || '', target_app: b.target_app || '' }));
  if (!d.buttons.length && d.isNew && !opts.template && !opts.from) d.buttons = [{ type: 'open_app', text: '🚀 Open app', url: '', target_app: '' }];
  d.enabled = d.enabled !== false;
  d.columns = Math.max(1, Math.min(4, Number(d.columns) || 1));
  S.draft = d; S.dirty = !!(opts.template || opts.from); S.view = 'edit';
  paint();
  setTimeout(() => { const f = d.isNew && !isStart && !opts.template && !opts.from ? $('#cmTitle') : null; if (f) f.focus(); }, 30);
}
function paintEditor() {
  const r = row(), d = S.draft;
  setHead(d.isNew ? 'NEW REPLY' : 'EDIT REPLY', '/' + (d.command || '…') + ' · ' + r.label, true);
  paintSync();
  body.innerHTML = `<div class="cm-edit">
    <form class="cm-form" id="cmForm" autocomplete="off" novalidate>
      <div class="cm-f-top">
        <label class="cm-f"><span>${ico('slash')}Command</span><div class="cm-name" id="cmNameBox"><b>/</b><input id="cmName" maxlength="32" value="${esc(d.command)}" ${d.isStart ? 'readonly title="/start is fixed"' : ''} spellcheck="false" autocapitalize="off" aria-label="Command name"></div></label>
        <label class="cm-switch" title="On: members get this reply"><input type="checkbox" id="cmOn" ${d.enabled ? 'checked' : ''}><i></i><span id="cmOnLbl">${d.enabled ? 'On' : 'Off'}</span></label>
      </div>
      ${d.isStart ? '' : `<label class="cm-f"><span>${ico('list')}Menu description <em>optional · uses the title</em></span><input id="cmDesc" maxlength="256" value="${esc(d.description)}" placeholder="${esc(d.title || 'Shown next to the command in the Telegram menu')}"></label>`}
      <label class="cm-f"><span>${ico('text')}Title <em class="req">${d.isStart ? 'required' : 'required unless a post is forwarded'}</em></span><input id="cmTitle" maxlength="160" value="${esc(d.title)}" placeholder="Bold first line of the reply"></label>
      <label class="cm-f"><span>${ico('msg')}Message <em id="cmCount"></em></span><textarea id="cmText" rows="6" placeholder="Hi {name}! …">${esc(d.body)}</textarea></label>
      <div class="cm-tokens" aria-label="Insert a token">${[['{name}', 'user', 'The member\'s name'], ['{start}', 'link', 'Their personal invite link'], ['{share}', 'share', 'A Telegram share link'], ['{date}', 'calendar', 'The day it is sent — e.g. Aug 17, 2026']].map(([t, i, l]) => `<button type="button" class="cm-chip" data-token="${t}" title="${esc(l)}">${ico(i)}${t}</button>`).join('')}</div>

      <div class="cm-f"><span>${ico('forward')}Forward a channel post <em>optional</em></span>
        <div class="cm-fwd-row"><input id="cmFwd" maxlength="300" inputmode="url" spellcheck="false" autocomplete="off" value="${esc(d.forward_link)}" placeholder="https://t.me/waizearn/123" aria-describedby="cmFwdNote"><button type="button" class="cm-btn ghost" id="cmFwdCheck">${ico('check')}<span>Check</span></button></div>
        <small class="cm-fwd-note" id="cmFwdNote">${esc(FWD_HELP(d))}</small></div>

      <div class="cm-sec"><span>${ico('image')}Media <em class="cm-mcount" id="cmMediaCount">${d.media.length}/${MEDIA_MAX}</em></span><em>Up to ${MEDIA_MAX} · JPG · PNG · WebP ≤10 MB · MP4 · MOV ≤45 MB</em></div>
      <div class="cm-media" id="cmMedia"></div>

      <div class="cm-sec"><span>${ico('grid')}Buttons</span>
        <span class="cm-seg" id="cmCols" role="radiogroup" aria-label="Buttons per row">${[1, 2, 3, 4].map((n) => `<button type="button" role="radio" aria-checked="${d.columns === n}" data-cols="${n}" class="${d.columns === n ? 'on' : ''}" title="${n} per row">${colsIcon(n)}</button>`).join('')}</span></div>
      <div class="cm-btns" id="cmBtns"></div>
      <button type="button" class="cm-btn ghost cm-add-btn" id="cmAddBtn">${ico('plus')}<span>Button</span></button>
    </form>
    <aside class="cm-side">
      <div class="cm-phone" id="cmPreview"></div>
      <p class="cm-hint">${ico('info')}<span><b>Share</b> opens Telegram’s share window with the member’s own invite link — people only (Share previews › Recipients).</span></p>
    </aside></div>`;
  foot.hidden = false;
  foot.innerHTML = `<span class="cm-msg" id="cmMsg" role="status"></span>
    ${d.isNew ? '' : `<button type="button" class="cm-btn ghost" id="cmTest" title="Save if needed, then send to your Telegram">${ico('send')}<span>Test</span></button>`}
    <button type="button" class="cm-btn ghost" id="cmCancel">Cancel</button>
    <button type="button" class="cm-btn primary" id="cmSave">${ico('check')}<span>Save</span></button>`;
  paintMedia(); paintButtons(); preview(true); bindEditor();
}
function dirty() { S.dirty = true; msg('', ''); }
function msg(type, text) { const el = $('#cmMsg'); if (!el) return; el.className = 'cm-msg' + (type ? ' ' + type : ''); el.textContent = text; }
let lastField = 'cmText';
function bindEditor() {
  const d = S.draft;
  const name = $('#cmName');
  if (!d.isStart) name.addEventListener('input', () => {
    const v = name.value.toLowerCase().replace(/^\/+/, '').replace(/[^a-z0-9_]/g, '');
    if (v !== name.value) name.value = v;
    d.command = v; $('#cmNameBox').classList.remove('cm-bad'); dirty();
    head.textContent = '/' + (v || '…') + ' · ' + row().label; preview();
  });
  $('#cmOn').onchange = (e) => { d.enabled = e.target.checked; $('#cmOnLbl').textContent = d.enabled ? 'On' : 'Off'; dirty(); preview(); };
  const desc = $('#cmDesc');
  if (desc) desc.oninput = () => { d.description = desc.value; dirty(); };
  const title = $('#cmTitle'), text = $('#cmText');
  title.oninput = () => { d.title = title.value; title.classList.remove('cm-bad'); if (desc) desc.placeholder = d.title || 'Shown next to the command in the Telegram menu'; dirty(); preview(); };
  text.oninput = () => { d.body = text.value; text.classList.remove('cm-bad'); dirty(); preview(); };
  title.onfocus = () => { lastField = 'cmTitle'; };
  text.onfocus = () => { lastField = 'cmText'; };
  const fwd = $('#cmFwd');
  fwd.oninput = () => { d.forward_link = fwd.value.trim(); fwd.classList.remove('cm-bad'); fwdNote('', ''); dirty(); preview(); };
  $('#cmFwdCheck').onclick = () => checkPost();
  $$('[data-token]').forEach((b) => b.onclick = () => {
    const el = $('#' + lastField) || text;
    const s = el.selectionStart ?? el.value.length, e = el.selectionEnd ?? el.value.length;
    el.value = el.value.slice(0, s) + b.dataset.token + el.value.slice(e);
    el.focus(); el.selectionStart = el.selectionEnd = s + b.dataset.token.length;
    el.dispatchEvent(new Event('input'));
  });
  $$('[data-cols]').forEach((b) => b.onclick = () => {
    d.columns = Number(b.dataset.cols);
    $$('[data-cols]').forEach((x) => { x.classList.toggle('on', x === b); x.setAttribute('aria-checked', String(x === b)); });
    dirty(); preview();
  });
  $('#cmAddBtn').onclick = () => {
    if (d.buttons.length >= 16) { msg('error', 'A reply holds at most 16 buttons (4 × 4).'); return; }
    d.buttons.push({ type: 'open_app', text: '', url: '', target_app: '' });
    dirty(); paintButtons(); preview();
    const rows = $$('.cm-brow'); rows[rows.length - 1]?.querySelector('[data-k="text"]')?.focus();
  };
  $('#cmSave').onclick = () => save();
  $('#cmCancel').onclick = goBack;
  const test = $('#cmTest');
  if (test) test.onclick = async () => { if (S.dirty) { const ok = await save({ stay: true }); if (!ok) return; } testSend(S.draft.command); };
}

/* channel post */
function FWD_HELP(d) {
  return 'The bot forwards this post first — the whole album when it is one — then sends this reply'
    + (d && d.isStart ? '.' : ' (title and message are optional when a post is set).') + ' In Telegram: open the post › Copy link.';
}
function fwdNote(cls, text) { const n = $('#cmFwdNote'); if (!n) return; n.className = 'cm-fwd-note' + (cls ? ' ' + cls : ''); n.textContent = text || FWD_HELP(S.draft); }
/** Ask the server whether the bot has seen the post (and whether it is an album) — nothing is sent. */
async function checkPost() {
  const link = String(S.draft?.forward_link || '').trim();
  if (!link) return fwdNote('warn', 'Paste a channel post link first.');
  if (!postLink(link)) return fwdNote('bad', 'That is not a channel post link. It looks like https://t.me/waizearn/123.');
  const btn = $('#cmFwdCheck'); if (btn) btn.disabled = true; fwdNote('', 'Checking…');
  try {
    const fd = new FormData(); fd.append('operation', 'channel_link_check'); fd.append('csrf_token', CFG.csrf); fd.append('link', link);
    const res = await fetch(CFG.dest, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-CSRF-Token': CFG.csrf, Accept: 'application/json' } });
    const j = await res.json().catch(() => null);
    if (!j) throw new Error('The check did not answer (HTTP ' + res.status + ').');
    if (j.success === false && !('ok' in j)) throw new Error(j.message || 'The check failed.');
    fwdNote(!j.ok ? 'bad' : j.seen ? 'ok' : 'warn', j.message || '');
  } catch (e) { fwdNote('bad', e.message); }
  finally { if (btn && btn.isConnected) btn.disabled = false; }
}

/* media: up to five images / videos, in send order (the first one leads the album) */
function syncFirst(d) { d.media_path = d.media[0]?.path || ''; d.media_type = d.media[0]?.type || 'none'; }
let uploadingMedia = false;
function paintMedia() {
  const d = S.draft, box = $('#cmMedia');
  if (!box) return;
  const count = $('#cmMediaCount'); if (count) count.textContent = d.media.length + '/' + MEDIA_MAX;
  box.innerHTML = `<div class="cm-mlist" data-drop>${d.media.map((m, i) => {
      const src = esc(mediaUrl(m.path)), live = liveOf(m.path);
      return `<figure class="cm-mitem" title="${esc(live ? CM.LIVE_RANKS[live].label + ' · Live — drawn when it is sent' : m.path.split('/').pop())}">
        ${m.type === 'video' ? `<video src="${src}" muted playsinline preload="metadata"></video><i class="cm-mitem-k">${ico('play')}</i>` : `<img src="${src}" alt="">`}${live ? '<i class="cm-mtile-badge">LIVE</i>' : ''}
        <span class="cm-mitem-n">${i + 1}</span>
        <span class="cm-mitem-acts">${i > 0 ? `<button type="button" data-mmove="${i}" title="Send earlier" aria-label="Move media ${i + 1} earlier">${ico('back')}</button>` : ''}<button type="button" class="danger" data-mrm="${i}" title="Remove" aria-label="Remove media ${i + 1}">${ico('x')}</button></span></figure>`;
    }).join('')}
    ${d.media.length < MEDIA_MAX ? `<button type="button" class="cm-mitem add" data-media-pick>${ico('upload')}<b>${d.media.length ? 'Add more' : 'Add images or videos'}</b><small>Click or drop · ${MEDIA_MAX - d.media.length} left</small></button>` : ''}</div>
    ${d.media.length > 1 ? `<p class="cm-mnote">${ico('info')}<span>${d.media.length} files go out as one album. Telegram shows buttons only on a message, so the words and buttons follow the album.</span></p>` : ''}
    ${window.CM && CM.LIVE_RANKS ? `<div class="cm-mlive"><span class="cm-mlive-h">${ico('trophy')}Live ranking image <em>drawn with the latest ranking when it is sent</em></span>
      <div class="cm-mlive-row">${Object.entries(CM.LIVE_RANKS).map(([app, t]) => { const on = d.media.some((m) => liveOf(m.path) === app);
        return `<button type="button" class="cm-chip cm-live-chip${on ? ' on' : ''}" data-live="${app}" aria-pressed="${on}"${!on && d.media.length >= MEDIA_MAX ? ' disabled' : ''} title="${on ? 'Added — click to remove' : 'Add this live picture'}">${ico(on ? 'check' : 'plus')}${esc(t.label)} <b>Live</b></button>`; }).join('')}</div>${CM.liveWarn ? CM.liveWarn() : ''}</div>` : ''}`;
  $$('[data-media-pick]', box).forEach((b) => b.onclick = () => { if (uploadingMedia) return; fileInput.value = ''; fileInput.click(); });
  // Live ranking pictures (2026-11-29): nothing to upload — the server draws it when the reply is sent.
  $$('[data-live]', box).forEach((b) => b.onclick = () => {
    const app = b.dataset.live, at = d.media.findIndex((m) => liveOf(m.path) === app);
    if (at >= 0) d.media.splice(at, 1);
    else if (d.media.length >= MEDIA_MAX) { msg('error', 'A reply holds at most ' + MEDIA_MAX + ' images or videos. Remove one to add another.'); return; }
    else d.media.push({ path: 'live:rank:' + app, type: 'image' });
    syncFirst(d); dirty(); paintMedia(); preview(true);
  });
  $$('[data-mrm]', box).forEach((b) => b.onclick = () => {
    const i = Number(b.dataset.mrm), m = d.media[i]; if (!m) return;
    if (!d.savedMediaList.includes(m.path)) api('remove_image', { image_path: m.path }).catch(() => {});
    d.media.splice(i, 1); syncFirst(d); dirty(); paintMedia(); preview(true);
  });
  $$('[data-mmove]', box).forEach((b) => b.onclick = () => {
    const i = Number(b.dataset.mmove); if (i < 1) return;
    [d.media[i - 1], d.media[i]] = [d.media[i], d.media[i - 1]]; syncFirst(d); dirty(); paintMedia(); preview(true);
  });
  const zone = $('[data-drop]', box);
  if (zone) {
    zone.addEventListener('dragover', (e) => { e.preventDefault(); zone.classList.add('over'); });
    zone.addEventListener('dragleave', () => zone.classList.remove('over'));
    zone.addEventListener('drop', (e) => { e.preventDefault(); zone.classList.remove('over'); uploadMany([...(e.dataTransfer?.files || [])]); });
  }
}
fileInput.multiple = true;
fileInput.addEventListener('change', () => { const files = [...(fileInput.files || [])]; fileInput.value = ''; uploadMany(files); });
/** Upload the picked files one after another (each with its own progress bar) into the free places. */
async function uploadMany(files) {
  const d = S.draft;
  if (!d || !files.length) return;
  if (uploadingMedia) { msg('error', 'Wait for the current upload to finish.'); return; }
  const room = MEDIA_MAX - d.media.length;
  if (room <= 0) { msg('error', 'A reply holds at most ' + MEDIA_MAX + ' images or videos. Remove one to add another.'); return; }
  uploadingMedia = true;
  let added = 0;
  try {
    for (const file of files.slice(0, room)) {
      if (S.draft !== d) break;
      if (await upload(file)) added++; else break;
    }
  } finally {
    uploadingMedia = false;
    if (S.draft === d) {
      paintMedia(); preview(true);
      if (added) msg('ok', (added > 1 ? added + ' files' : 'File') + ' attached — Save to keep ' + (added > 1 ? 'them' : 'it') + '.' + (files.length > room ? ' Only ' + room + ' more fit, so the rest were skipped.' : ''));
    }
  }
}
/** One file → uploads/start-cards; resolves true when it was added to the draft. */
function upload(file) {
  return new Promise((resolve) => {
    const d = S.draft, r = row();
    if (!d || !r) return resolve(false);
    if (!/^(image\/(jpeg|png|webp)|video\/(mp4|quicktime))$/i.test(file.type)) { msg('error', file.name + ': use a JPG, PNG, WebP, MP4 or MOV file.'); return resolve(false); }
    const image = file.type.startsWith('image/'), cap = image ? 10 : 45;
    if (file.size > cap * 1048576) { msg('error', file.name + ': ' + (image ? 'images' : 'videos') + ' can be up to ' + cap + ' MB (this one is ' + (file.size / 1048576).toFixed(1) + ' MB).'); return resolve(false); }
    const box = $('#cmMedia');
    box.insertAdjacentHTML('beforeend', `<div class="cm-up"><i></i><span>${ico('upload')} Uploading ${esc(file.name)} · <b data-pct>0%</b></span></div>`);
    const up = box.lastElementChild, bar = $('i', up), pct = $('[data-pct]', up);
    const fd = new FormData();
    fd.append('operation', 'upload_media'); fd.append('bot', r.bot); fd.append('csrf_token', CFG.csrf); fd.append('media', file);
    const xhr = new XMLHttpRequest();
    xhr.open('POST', CFG.api);
    xhr.withCredentials = true;
    xhr.setRequestHeader('X-CSRF-Token', CFG.csrf);
    xhr.timeout = 240000;
    xhr.upload.onprogress = (e) => { if (!e.lengthComputable) return; const p = Math.round(e.loaded / e.total * 100); bar.style.setProperty('--p', p + '%'); pct.textContent = p + '%'; };
    xhr.onload = () => {
      let j = null; try { j = JSON.parse(xhr.responseText); } catch (_) {}
      if (S.draft !== d) { if (j && j.success) api('remove_image', { image_path: j.media_path }).catch(() => {}); return resolve(false); }
      up.remove();
      if (!j || !j.success) { msg('error', (j && (j.message || j.error?.message)) || `Upload failed (HTTP ${xhr.status}). The file may exceed the server's upload limit.`); return resolve(false); }
      if (d.media.length >= MEDIA_MAX) { api('remove_image', { image_path: j.media_path }).catch(() => {}); return resolve(false); }
      d.media.push({ path: j.media_path, type: j.media_type === 'video' ? 'video' : 'image' });
      syncFirst(d); dirty(); paintMedia(); preview(true);
      resolve(true);
    };
    xhr.onerror = xhr.ontimeout = () => { up.remove(); if (S.draft === d) msg('error', 'The upload of ' + file.name + ' did not finish — check the connection and try again.'); resolve(false); };
    xhr.send(fd);
  });
}

/* buttons */
function paintButtons() {
  const d = S.draft, box = $('#cmBtns');
  if (!box) return;
  const others = S.rows.filter((x) => x.bot !== S.bot);
  box.innerHTML = d.buttons.length ? d.buttons.map((b, i) => `<div class="cm-brow" data-i="${i}">
      <span class="cm-bico" title="${BTYPES[b.type]?.[0] || 'Link'}">${ico(BTYPES[b.type]?.[1] || 'link')}</span>
      <input data-k="text" maxlength="64" value="${esc(b.text)}" placeholder="Button label" aria-label="Button ${i + 1} label">
      <select data-k="action" aria-label="Button ${i + 1} action">${actionOptions(b, row(), others)}</select>
      ${b.type === 'link' ? `<input data-k="url" value="${esc(b.url)}" placeholder="https://… or {start}" aria-label="Button ${i + 1} link" inputmode="url" spellcheck="false">`
        : `<span class="cm-bnote">${b.type === 'tutorial' ? 'Opens the app and shows where its tutorials are' : b.type === 'open_app' ? 'Opens the app with their own invite link' : b.type === 'share_invite' ? 'App invite card · their own link' : 'This reply · their own link'}</span>`}
      <span class="cm-bmove"><button type="button" data-bmove="-1" ${i === 0 ? 'disabled' : ''} title="Move left/up" aria-label="Move button up">${ico('up')}</button><button type="button" data-bmove="1" ${i === d.buttons.length - 1 ? 'disabled' : ''} title="Move right/down" aria-label="Move button down">${ico('down')}</button></span>
      <button type="button" class="cm-ib danger" data-bdel title="Remove" aria-label="Remove button">${ico('x')}</button>
    </div>`).join('') : '<p class="cm-empty sm">No buttons — the reply is text only.</p>';
  $$('.cm-brow', box).forEach((el) => {
    const i = Number(el.dataset.i), b = d.buttons[i];
    $$('[data-k]', el).forEach((input) => {
      const k = input.dataset.k;
      const handler = () => {
        input.classList.remove('cm-bad'); dirty();
        if (k === 'action') {
          const [t, app] = String(input.value).split('|');
          b.type = BTYPES[t] ? t : 'link'; b.target_app = b.type === 'open_app' ? (app || '') : b.type === 'tutorial' ? (TUTORIAL_APPS.includes(app) ? app : TUTORIAL_APPS[0]) : ''; if (b.type !== 'link') b.url = '';
          paintButtons();
        } else b[k] = input.value;
        preview();
      };
      input.addEventListener(input.tagName === 'SELECT' ? 'change' : 'input', handler);
    });
    $('[data-bdel]', el).onclick = () => { d.buttons.splice(i, 1); dirty(); paintButtons(); preview(); };
    $$('[data-bmove]', el).forEach((btn) => btn.onclick = () => { const j = i + Number(btn.dataset.bmove); if (j < 0 || j >= d.buttons.length) return; [d.buttons[i], d.buttons[j]] = [d.buttons[j], d.buttons[i]]; dirty(); paintButtons(); preview(); });
  });
}

/* preview */
function preview(full = false) {
  const d = S.draft, r = row(), box = $('#cmPreview');
  if (!box || !d || !r) return;
  const used = chars(d.title) + (d.body ? 2 + chars(d.body) : 0), limit = d.media_path ? 1024 : 4096;
  const count = $('#cmCount');
  if (count) { count.textContent = used + ' / ' + limit; count.className = used > limit ? 'over' : ''; count.title = d.media_path ? 'Telegram caps a media caption at 1024 characters' : 'Telegram caps a message at 4096 characters'; }
  const mediaKey = (d.media || []).map((m) => m.path).join('|') + '#' + (d.forward_link ? 1 : 0);
  if (full || box.dataset.media !== mediaKey) {
    box.dataset.media = mediaKey;
    const src = esc(mediaUrl(d.media_path));
    const album = d.media.length > 1 ? `<span class="cm-ph-album">${ico('image')}${d.media.length}</span>` : '';
    box.innerHTML = `<div class="cm-ph-head">${logo(r.bot, r.label, 'sm')}<span><b>${esc(r.label)}</b><small>bot</small></span></div>
      <div class="cm-ph-chat"><div class="cm-ph-out"></div>
        ${d.forward_link ? `<div class="cm-ph-fwd">${ico('forward')}<span>Forwarded channel post</span></div>` : ''}
        <div class="cm-ph-in">${d.media_path ? `<div class="cm-ph-media">${d.media_type === 'video' ? `<video src="${src}" muted playsinline controls preload="metadata"></video>` : `<img src="${src}" alt="">`}${album}</div>` : ''}<div class="cm-ph-text"></div></div>
        <div class="cm-ph-kb"></div></div><div class="cm-ph-off" hidden>${ico('eyeoff')}Off — members get no reply</div>`;
    bindLogos(box);
  }
  const invite = 'https://t.me/' + (r.username || 'bot') + '?startapp=A1B2C3';
  const fill = (s) => esc(s).replace(/\{name\}/g, '<span class="cm-tok">Juan</span>').replace(/\{start\}/g, `<span class="cm-tok-link">${esc(invite)}</span>`).replace(/\{share\}/g, '<span class="cm-tok-link">t.me/share/url?…</span>').replace(/\{date\}/gi, () => `<span class="cm-tok">${esc(window.CM && CM.dateToken ? CM.dateToken() : '{date}')}</span>`).replace(/\n/g, '<br>');
  $('.cm-ph-out', box).textContent = '/' + (d.command || 'command');
  const words = d.title.trim() || d.body.trim() || !d.forward_link || d.isStart;
  $('.cm-ph-text', box).parentElement.hidden = !words && !d.media_path;
  $('.cm-ph-text', box).hidden = !words;
  $('.cm-ph-text', box).innerHTML = `${d.title.trim() ? `<b>${fill(d.title.trim())}</b>` : '<b class="ghost">Title</b>'}${d.body.trim() ? '<br><br>' + fill(d.body.trim()) : ''}<span class="cm-ph-time">12:00</span>`;
  const btns = d.buttons.filter((b) => String(b.text || '').trim());
  const kb = $('.cm-ph-kb', box);
  kb.style.setProperty('--cols', d.columns);
  kb.innerHTML = btns.map((b) => `<span title="${esc(BTYPES[b.type]?.[0] || '')}">${esc(b.text.trim())}${ico(b.type === 'link' || b.type === 'open_app' ? 'ext' : 'forward')}</span>`).join('');
  kb.hidden = !btns.length;
  $('.cm-ph-off', box).hidden = d.enabled;
}

/* validate + save */
function validate(d, r) {
  if (!d.isStart) {
    if (!/^[a-z0-9_]{1,32}$/.test(d.command)) return ['cmNameBox', 'Name the command with lowercase letters, numbers or underscores.'];
    if (d.command === 'start') return ['cmNameBox', '/start has its own welcome reply — pick another name.'];
    if ((d.isNew || d.command !== d.original) && replies(r).some((c) => c.command === d.command)) return ['cmNameBox', '/' + d.command + ' already exists for this bot.'];
  }
  const fwd = String(d.forward_link || '').trim();
  if (fwd && !postLink(fwd)) return ['cmFwd', 'Paste a channel post link, like https://t.me/waizearn/123 (in Telegram: open the post › Copy link).'];
  // Without words a command can still forward a post; /start always greets in words.
  if (!d.title.trim() && (d.isStart || !fwd || d.body.trim())) return ['cmTitle', fwd && !d.isStart ? 'Add a title for the message, or clear the message to send only the channel post.' : 'Add a title — it is the bold first line of the reply.'];
  if (uploadingMedia) return ['cmMedia', 'Wait for the upload to finish, then save.'];
  const used = chars(d.title.trim()) + (d.body.trim() ? 2 + chars(d.body.trim()) : 0), limit = d.media_path ? 1024 : 4096;
  if (used > limit) return ['cmText', `Too long for Telegram: ${used} of ${limit} characters${d.media_path ? ' with media' : ''}.`];
  for (let i = 0; i < d.buttons.length; i++) {
    const b = d.buttons[i];
    const text = String(b.text || '').trim(), url = String(b.url || '').trim();
    if (!text && (url || (b.type !== 'open_app' && b.type !== 'link'))) return [{ i, k: 'text' }, `Button ${i + 1} needs a label.`];
    if (text && b.type === 'link' && !/^(https:\/\/\S+|\{start\}|\{share\})$/i.test(url)) return [{ i, k: 'url' }, `Button ${i + 1} ("${text.slice(0, 24)}") needs an https:// link, {start} or {share}.`];
  }
  return null;
}
function markBad(target) {
  let el = null;
  if (typeof target === 'string') el = $('#' + target);
  else el = $(`.cm-brow[data-i="${target.i}"] [data-k="${target.k}"]`);
  if (!el) return;
  el.classList.add('cm-bad');
  const focusable = el.matches('input,textarea,select') ? el : el.querySelector('input');
  focusable?.focus();
  el.scrollIntoView({ block: 'center', behavior: 'smooth' });
}
async function save({ stay = false } = {}) {
  const r = row(), d = S.draft;
  if (!r || !d) return false;
  const bad = validate(d, r);
  if (bad) { msg('error', bad[1]); markBad(bad[0]); return false; }
  const buttons = d.buttons.filter((b) => String(b.text || '').trim()).map((b) => ({ type: b.type, text: b.text.trim(), url: b.type === 'link' ? b.url.trim() : '', target_app: b.type === 'open_app' || b.type === 'tutorial' ? (b.target_app || '') : '' }));
  // The whole list (up to five, in send order) plus the first file in the old single fields for older servers.
  const media = d.media.map((m) => ({ path: m.path, type: m.type }));
  const forward_link = String(d.forward_link || '').trim();
  const payload = d.isStart
    ? { bot: r.bot, title: d.title.trim(), body: d.body.trim(), media, forward_link, image_path: d.media_path, media_type: d.media_type === 'video' ? 'video' : 'image', is_enabled: d.enabled ? 1 : 0, buttons, button_columns: d.columns }
    : { bot: r.bot, command: d.command, original: d.original, is_new: d.isNew ? 1 : 0, command_description: d.description.trim(), title: d.title.trim(), body: d.body.trim(), media, forward_link, media_path: d.media_path, media_type: d.media_path ? d.media_type : 'none', is_enabled: d.enabled ? 1 : 0, buttons, button_columns: d.columns };
  msg('', 'Saving…');
  const btn = $('#cmSave');
  const task = async () => ({ ...(await must(d.isStart ? 'save' : 'save_command', payload, 20000)), message: r.ready ? 'Publishing to the Telegram menu…' : 'Saved here — add the bot token to publish.' });
  const out = UXo()
    ? await UXo().run({ trigger: btn, label: 'Saving', done: '/' + d.command + ' saved', fail: '/' + d.command + ' not saved', working: '@' + r.username, task })
    : await task().then((result) => ({ ok: true, result }), (error) => ({ ok: false, error }));
  if (!out.ok) { msg('error', out.error ? out.error.message : 'Not saved.'); return false; }
  S.dirty = false;
  d.isNew = false; d.original = d.command; d.savedMediaList = d.media.map((m) => m.path);
  S.flash = d.command;
  if (!stay) { S.view = 'bot'; S.tab = 'replies'; S.draft = null; }
  await load(true);
  if (stay) { paint(); msg('ok', 'Saved.'); }
  queuePublish(r.bot, 200);
  return true;
}

/* ---------------------------------------------------------------- entry */
const card = document.getElementById('sbStartCard');
if (card) card.onclick = openModal;
load(true, true);   // warm the list so the card shows its count and the modal opens instantly
})();
</script>

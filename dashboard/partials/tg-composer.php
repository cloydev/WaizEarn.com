<?php
/**
 * Telegram post composer — groups & channels, now / once / weekly.
 * One modal shared by Telegram posts and Scheduled (window.TGC.open(row?)),
 * rebuilt 2026-09-22 in the Commands design language with a live preview.
 *
 * Buttons: up to 8 links + an optional Share button. Groups and channels
 * cannot hold web_app buttons, so Share opens the bot (t.me/<bot>?start=share)
 * and each reader receives their own invite card with Telegram's Share window
 * (people only) — see shared/bot-share.php.
 * Backend: api/announcements.php (schedule_save, compose_snapshot).
 * Fires `tgc:saved` on document after a successful save.
 */
if (!defined('WAIZ_TGC_LOADED')):
define('WAIZ_TGC_LOADED', true);
require_once dirname(__DIR__) . '/services/AnnouncementManagementService.php';
$tgcRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
$tgcBots = [];
try {
    require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
    require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
    foreach (waizBotRegistry() as $slug => $meta) $tgcBots[] = ['slug' => (string) $slug, 'label' => (string) $meta['label'], 'username' => (string) $meta['username'], 'ready' => waizBotToken((string) $slug) !== ''];
} catch (Throwable $e) { error_log('Composer bots: ' . $e->getMessage()); }
?>
<div class="dash-modal cm-modal" id="tgcModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="tgcHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span id="tgcKicker">CHANNEL POST</span><h3 id="tgcHead">New Telegram post</h3></div><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="tgcX"></button></header>
  <div class="cm-body"><div class="cm-edit">
    <form class="cm-form" id="tgcForm" autocomplete="off" novalidate>
      <div class="cm-f"><span data-i="send">Publishing bot</span><div class="cm-botpick" id="tgcBots"></div></div>
      <label class="cm-f"><span data-i="text">Title <em id="tgcTitleC"></em></span><input id="tgcTitle" maxlength="160" placeholder="Bold first line"></label>
      <label class="cm-f"><span data-i="msg">Description <em id="tgcDescC"></em></span><textarea id="tgcDesc" rows="6" maxlength="3000" placeholder="Details — {datetoday} · {timenow}"></textarea></label>
      <div class="cm-tokens"><button type="button" class="cm-chip" data-tok="{date}" data-ti="calendar" title="The day it is posted — e.g. Aug 17, 2026 (a scheduled post shows its scheduled day)">{date}</button><button type="button" class="cm-chip" data-tok="{datetoday}" data-ti="calendar">{datetoday}</button><button type="button" class="cm-chip" data-tok="{timenow}" data-ti="clock">{timenow}</button></div>
      <div id="tgcMedia"></div>
      <div class="cm-gen"><button type="button" id="tgcGenTop3" data-gi="trophy"><span><b>Weekly Top 3</b><small>Live podium image</small></span></button><button type="button" id="tgcGenExam" data-gi="exam"><span><b>Exam roster</b><small>Today’s participants</small></span></button></div>
      <div id="tgcButtons"></div>
      <p class="cm-hint">Posts sent by @waizearn_bot require at least one button. Buttons can open any https:// link, and the text can include links and @usernames.</p>
      <label class="cm-switch"><input type="checkbox" id="tgcShare"><i></i><span><b style="display:inline">Share button</b> · opens the bot, which hands each reader their own invite card (people only)</span></label>
      <input id="tgcShareText" maxlength="64" placeholder="📤 Share" value="📤 Share" hidden>
      <div class="cm-f"><span data-i="clock">Delivery · Asia/Manila</span><div id="tgcMode"></div>
        <input id="tgcWhen" type="datetime-local" style="margin-top:6px" hidden>
        <div id="tgcWeekly" style="margin-top:6px;display:grid;gap:6px" hidden><div class="cm-days" id="tgcDays"></div><input id="tgcTime" type="time" value="09:00"></div></div>
      <div class="cm-f"><span data-i="channel">Destinations <em id="tgcDestC"></em></span><div class="cm-picks" id="tgcDests"></div></div>
    </form>
    <aside class="cm-side"><div class="cm-phone" id="tgcPreview"></div><div class="cm-kv" id="tgcFacts" style="margin-top:10px"></div></aside>
  </div></div>
  <footer class="cm-foot"><span class="cm-msg" id="tgcMsg" role="status"></span>
    <button type="button" class="cm-btn ghost" data-cm-dismiss>Cancel</button>
    <button type="button" class="cm-btn primary" id="tgcSave"></button></footer>
</section></div>
<script>
(() => {
  if (!window.CM) return;
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('announcements.php')) ?>;
  const BOTS = <?= json_encode($tgcBots, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  const { esc, ico, nf } = CM;
  const $ = (s) => document.querySelector(s);
  document.querySelectorAll('#tgcModal [data-i]').forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.i)));
  document.querySelectorAll('#tgcModal [data-ti]').forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.ti)));
  document.querySelectorAll('#tgcModal [data-gi]').forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.gi)));
  $('#tgcX').innerHTML = ico('x');
  const WD = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
  $('#tgcDays').innerHTML = [1, 2, 3, 4, 5, 6, 0].map((d) => `<label><input type="checkbox" value="${d}"><span>${WD[d]}</span></label>`).join('');
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'June', 'July', 'Aug', 'Sept', 'Oct', 'Nov', 'Dec'];
  function manila() { const p = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', month: 'numeric', day: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true }).formatToParts(new Date()).reduce((a, x) => (a[x.type] = x.value, a), {}); return { date: `${MONTHS[Number(p.month) - 1]} ${Number(p.day)}`, time: `${p.hour}:${p.minute} ${String(p.dayPeriod || '').toUpperCase()}` }; }
  // {date} "Aug 17, 2026" (2026-11-29): the post's own day — a one-time schedule shows its scheduled day.
  const tokens = (t) => { const n = manila(); return CM.dateWords(String(t || '').replace(/\{datetoday\}/gi, n.date).replace(/\{timenow\}/gi, n.time), S.mode === 'once' && $('#tgcWhen').value ? $('#tgcWhen').value : undefined); };

  let DESTS = [], S = { id: 0, bot: '', mode: 'now', selected: new Set() }, media, btns, seg;
  const modal = CM.modal($('#tgcModal'), { onSave: () => save() });
  media = CM.mediaPicker($('#tgcMedia'), { max: 5, imageMb: 10, videoMb: 25, live: true, onChange: () => { modal.dirty = true; preview(); }, onExtraRemoved: (k) => genState(k, false) });
  // Open app · Share · Link on every post button (2026-11-14). Channels and groups cannot hold web_app buttons, so the server
  // turns Open app into the app's t.me link and Share into the bot's share link (functions.php telegramAnnouncementButtonsFromInput).
  btns = CM.buttons($('#tgcButtons'), { types: ['open_app', 'tutorial', 'share_invite', 'link'], max: 8, noColumns: true,
    bots: () => BOTS.filter((b) => b.slug !== S.bot && b.ready).map((b) => ({ slug: b.slug, label: b.label })),
    self: () => BOTS.find((b) => b.slug === S.bot) || { slug: S.bot }, onChange: () => { modal.dirty = true; preview(); } });
  const meta = (slug) => BOTS.find((b) => b.slug === slug) || { slug, label: slug, username: slug };
  const ready = (d) => Number(d.active) === 1 && Number(d.can_post) === 1;
  const forBot = () => DESTS.filter((d) => String(d.bot || 'learnify') === S.bot);

  async function loadDests() {
    try { const r = await fetch(API, { credentials: 'same-origin' }); const j = await r.json(); DESTS = (j && j.data && j.data.destinations) || []; }
    catch (_) { DESTS = []; }
  }
  function paintBots() {
    $('#tgcBots').innerHTML = BOTS.map((b) => { const n = DESTS.filter((d) => d.bot === b.slug && ready(d)).length; return `<button type="button" data-bot="${esc(b.slug)}" class="${S.bot === b.slug ? 'on' : ''}" ${b.ready ? '' : 'disabled'}>${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>${b.ready ? n + ' destination' + (n === 1 ? '' : 's') : 'no token'}</small></span></button>`; }).join('');
    CM.bindLogos($('#tgcBots'));
    $('#tgcBots').querySelectorAll('[data-bot]').forEach((b) => b.onclick = () => { if (S.bot !== b.dataset.bot) { S.bot = b.dataset.bot; S.selected.clear(); btns?.repaint(); } paintBots(); paintDests(); preview(); });
  }
  function paintDests() {
    const rows = forBot(), ok = rows.filter(ready);
    $('#tgcDestC').textContent = `${S.selected.size} of ${ok.length} selected`;
    $('#tgcDests').innerHTML = rows.length ? (ok.length > 1 ? `<div class="cm-filters"><button type="button" class="cm-chip" data-all>${ico('check')}Select all</button><button type="button" class="cm-chip" data-none>${ico('x')}Clear</button></div>` : '')
      + rows.map((d) => { const id = String(d.chat_id), on = S.selected.has(id), r = ready(d); return `<label class="cm-pick${on ? ' on' : ''}${r ? '' : ' off'}"><input type="checkbox" data-t="${esc(id)}" ${on ? 'checked' : ''} ${r ? '' : 'disabled'}>${ico(String(d.chat_type) === 'channel' ? 'channel' : 'users')}<span><b>${esc(d.title || d.username || id)}</b><small>${esc(d.chat_type || 'chat')} · ${nf(d.member_count)} members</small></span><span class="cm-pill ${r ? 'ok' : 'warn'}">${r ? 'Ready' : 'Check bot'}</span></label>`; }).join('')
      : `<p class="cm-empty sm">${ico('channel')}No group or channel verified for @${esc(meta(S.bot).username)} — add one under Groups & channels.</p>`;
    $('#tgcDests').querySelectorAll('[data-t]').forEach((c) => c.onchange = () => { c.checked ? S.selected.add(c.dataset.t) : S.selected.delete(c.dataset.t); modal.dirty = true; paintDests(); preview(); });
    const all = $('#tgcDests [data-all]'); if (all) all.onclick = () => { ok.forEach((d) => S.selected.add(String(d.chat_id))); paintDests(); preview(); };
    const none = $('#tgcDests [data-none]'); if (none) none.onclick = () => { S.selected.clear(); paintDests(); preview(); };
  }
  function paintMode() {
    seg = CM.seg($('#tgcMode'), [['now', 'Now', 'send'], ['once', 'Once', 'calendar'], ['weekly', 'Weekly', 'repeat']], S.mode, (v) => { S.mode = v; modeUi(); modal.dirty = true; preview(); });
    modeUi();
  }
  function modeUi() {
    $('#tgcWhen').hidden = S.mode !== 'once'; $('#tgcWeekly').hidden = S.mode !== 'weekly';
    $('#tgcWhen').min = new Date(Date.now() + 60000 + 8 * 3600000).toISOString().slice(0, 16);
    $('#tgcSave').innerHTML = S.mode === 'now' ? ico('send') + '<span>Publish now</span>' : S.mode === 'weekly' ? ico('repeat') + '<span>Save weekly</span>' : ico('calendar') + '<span>Schedule</span>';
  }
  function allButtons() {
    const list = btns.get();
    if ($('#tgcShare').checked) list.push({ type: 'share_invite', text: $('#tgcShareText').value.trim() || '📤 Share' });
    return list;
  }
  function whenText() {
    const days = [...document.querySelectorAll('#tgcDays input:checked')].map((c) => WD[Number(c.value)]);
    return S.mode === 'now' ? 'Immediately' : S.mode === 'weekly' ? (days.length ? `Every ${days.join(', ')} · ${$('#tgcTime').value || '09:00'}` : 'Pick weekdays') : ($('#tgcWhen').value ? $('#tgcWhen').value.replace('T', ' ') : 'Pick a date');
  }
  function preview() {
    const b = meta(S.bot), t = $('#tgcTitle').value, d = $('#tgcDesc').value;
    $('#tgcTitleC').textContent = [...t].length + '/160'; $('#tgcDescC').textContent = [...d].length + '/3000';
    CM.preview($('#tgcPreview'), { slug: S.bot, label: b.label, username: b.username, context: S.selected.size ? S.selected.size + ' destination' + (S.selected.size === 1 ? '' : 's') : 'channel post', title: tokens(t.trim()), body: tokens(d.trim()), media: media.first(), mediaCount: media.count(), buttons: allButtons(), columns: 1, time: S.mode === 'now' ? manila().time : '' });
    $('#tgcFacts').innerHTML = [['Destinations', S.selected.size || 'none'], ['Media', media.count() || 'none'], ['Buttons', allButtons().length || 'none'], ['Delivery', whenText()]].map(([k, v]) => `<div><small>${esc(k)}</small><b>${esc(String(v))}</b></div>`).join('');
  }
  ['#tgcTitle', '#tgcDesc', '#tgcWhen', '#tgcTime', '#tgcShareText'].forEach((s) => $(s).addEventListener('input', () => { modal.dirty = true; preview(); }));
  $('#tgcShare').addEventListener('change', () => { $('#tgcShareText').hidden = !$('#tgcShare').checked; modal.dirty = true; preview(); });
  $('#tgcDays').addEventListener('change', () => { modal.dirty = true; preview(); });
  document.querySelectorAll('#tgcModal [data-tok]').forEach((b) => b.onclick = () => {
    const el = $('#tgcDesc'), a = el.selectionStart ?? el.value.length, z = el.selectionEnd ?? a;
    el.value = el.value.slice(0, a) + b.dataset.tok + el.value.slice(z); el.focus(); el.selectionStart = el.selectionEnd = a + b.dataset.tok.length; el.dispatchEvent(new Event('input'));
  });

  /* ---------- live images ---------- */
  const genBtn = (k) => $(k === 'top3' ? '#tgcGenTop3' : '#tgcGenExam');
  function genState(k, on, label) { const b = genBtn(k); b.classList.toggle('on', !!on); b.querySelector('small').textContent = label || (on ? 'Attached ✓ — tap to remove' : (k === 'top3' ? 'Live podium image' : 'Today’s participants')); }
  const rr = (c, x, y, w, h, r) => { c.beginPath(); c.roundRect(x, y, w, h, r); c.closePath(); };
  const fit = (c, text, max) => { let s = String(text || 'Player'); while (c.measureText(s).width > max && s.length > 1) s = s.slice(0, -2) + '…'; return s; };
  const toFile = (canvas, name) => new Promise((res) => canvas.toBlob((b) => res(b ? new File([b], name, { type: 'image/png' }) : null), 'image/png'));
  async function snapshot() { const fd = new FormData(); fd.append('action', 'compose_snapshot'); fd.append('csrf_token', CSRF); return CM.must(API, fd, { timeout: 30000 }); }
  async function generate(k, worker) {
    const b = genBtn(k);
    if (b.dataset.busy) return;
    if (media.hasExtra(k)) { media.setExtra(k, null); genState(k, false); return; }
    if (media.count() >= 5) { CM.status($('#tgcMsg'), 'error', 'Up to 5 media files.'); return; }
    b.dataset.busy = '1'; genState(k, false, 'Building…');
    try { await worker(); genState(k, true); }
    catch (e) { genState(k, false); CM.status($('#tgcMsg'), 'error', e.message || 'The image could not be built.'); }
    finally { delete b.dataset.busy; }
  }
  $('#tgcGenTop3').onclick = () => generate('top3', async () => {
    const res = await snapshot(), rows = Array.isArray(res?.standings?.rows) ? res.standings.rows.slice(0, 3) : [];
    if (!rows.length) throw new Error('Nobody has scored in this week’s Weekly Ranking yet.');
    const W = 1080, H = 1080, cv = document.createElement('canvas'); cv.width = W; cv.height = H; const c = cv.getContext('2d');
    const bg = c.createLinearGradient(0, 0, W, H); bg.addColorStop(0, '#071429'); bg.addColorStop(.5, '#110b35'); bg.addColorStop(1, '#071429'); c.fillStyle = bg; c.fillRect(0, 0, W, H);
    for (let i = 0; i < 55; i++) { c.fillStyle = 'rgba(196,181,253,' + (0.15 + (i % 4) * .09) + ')'; c.beginPath(); c.arc((i * 83) % W, (i * 151) % H, 2 + (i % 3), 0, Math.PI * 2); c.fill(); }
    c.fillStyle = '#fff'; c.font = '800 46px Arial'; c.fillText('🏆  Weekly Ranking · Top 3', 55, 85);
    c.fillStyle = '#9cc8ff'; c.font = '700 25px Arial'; c.textAlign = 'right'; c.fillText(String(res?.standings?.label || 'This week').toUpperCase(), 1025, 82); c.textAlign = 'left';
    const ord = [rows[1] || null, rows[0] || null, rows[2] || null], x = [75, 390, 705], py0 = [805, 695, 805], col = ['#20c8bb', '#f6ac14', '#f57623'], rank = [2, 1, 3];
    ord.forEach((u, i) => {
      const cx = x[i] + 150, cy = i === 1 ? 360 : 430;
      if (u) { c.fillStyle = 'rgba(10,18,42,.92)'; c.beginPath(); c.arc(cx, cy, 105, 0, Math.PI * 2); c.fill(); c.lineWidth = 9; c.strokeStyle = col[i]; c.stroke(); c.fillStyle = col[i] + '22'; c.beginPath(); c.arc(cx, cy, 89, 0, Math.PI * 2); c.fill();
        c.fillStyle = '#e9f4ff'; c.font = '800 76px Arial'; c.textAlign = 'center'; c.fillText((u.username || '?').trim().slice(0, 1).toUpperCase(), cx, cy + 26);
        c.font = '800 29px Arial'; c.fillStyle = '#fff'; c.fillText(fit(c, CM.maskName(u.username), 250), cx, cy + 150); c.fillStyle = '#ffe16d'; c.font = '800 34px Arial'; c.fillText('✓ ' + Number(u.score || 0).toLocaleString() + ' correct', cx, cy + 205);
        if (i === 1) { c.font = '54px Arial'; c.fillText('👑', cx, cy - 120); } }
      else { c.fillStyle = 'rgba(148,163,184,.18)'; c.beginPath(); c.arc(cx, cy, 105, 0, Math.PI * 2); c.fill(); c.fillStyle = '#94a3b8'; c.font = '700 27px Arial'; c.textAlign = 'center'; c.fillText('Waiting for player', cx, cy + 8); }
      const py = py0[i], ph = H - py - 55, pg = c.createLinearGradient(0, py, 0, H); pg.addColorStop(0, col[i]); pg.addColorStop(1, '#10213e');
      c.fillStyle = pg; rr(c, x[i], py, 300, ph, 30); c.fill(); c.fillStyle = 'rgba(255,255,255,.2)'; rr(c, x[i] + 12, py + 12, 276, 16, 8); c.fill();
      c.fillStyle = i === 1 ? '#20202d' : '#fff'; c.font = '900 53px Arial'; c.textAlign = 'center'; c.fillText(String(rank[i]), cx, py + 78);
    });
    c.textAlign = 'center'; c.fillStyle = 'rgba(203,213,225,.85)'; c.font = '600 20px Arial'; c.fillText('Live standings · updated when this announcement was created', W / 2, 1042);
    const file = await toFile(cv, 'weekly-ranking-top-3.png'); if (!file) throw new Error('The browser could not render the image.');
    media.setExtra('top3', file, 'Weekly Top 3');
    if (!$('#tgcTitle').value.trim()) $('#tgcTitle').value = '🏆 Weekly Ranking — Top 3';
    if (!$('#tgcDesc').value.trim()) $('#tgcDesc').value = 'Weekly Ranking — ' + (res?.standings?.label || 'this week') + '\n\n' + rows.map((r) => '#' + r.pos + ' ' + CM.maskName(r.username) + ' — ✓ ' + Number(r.score).toLocaleString() + ' correct').join('\n') + '\n\nEvery correct quiz answer counts. Climb the board before Monday!';
    preview();
  });
  $('#tgcGenExam').onclick = () => generate('exam', async () => {
    const res = (await snapshot())?.exam || {};
    if (!res.success) throw new Error(res.message || 'Could not load the current exam.');
    const W = 1080, H = 1080, cv = document.createElement('canvas'); cv.width = W; cv.height = H; const c = cv.getContext('2d'), count = Number(res.participant_count || 0), roster = Array.isArray(res.participants) ? res.participants : [];
    const bg = c.createLinearGradient(0, 0, W, H); bg.addColorStop(0, '#07152f'); bg.addColorStop(.5, '#171044'); bg.addColorStop(1, '#062336'); c.fillStyle = bg; c.fillRect(0, 0, W, H);
    for (let i = 0; i < 60; i++) { c.fillStyle = 'rgba(191,219,254,' + (.08 + (i % 4) * .04) + ')'; c.beginPath(); c.arc((i * 151) % W, (i * 83) % H, 2 + i % 3, 0, Math.PI * 2); c.fill(); }
    const heading = res.active ? 'Join Today’s Exam' : 'Join This Week’s Exam';
    c.fillStyle = '#b9d8ff'; c.font = '800 24px Arial'; c.fillText('LEARNIFY  •  LIVE WEEKLY EVENT', 62, 84); c.fillStyle = '#fff'; c.font = '900 60px Arial'; c.fillText(heading, 62, 155);
    c.fillStyle = '#a9c5e8'; c.font = '600 29px Arial'; c.fillText(fit(c, res.topic || 'Weekly Learnify Challenge', 850), 62, 205);
    c.fillStyle = 'rgba(5,12,32,.66)'; rr(c, 62, 250, 956, 565, 30); c.fill(); c.strokeStyle = 'rgba(147,197,253,.24)'; c.lineWidth = 2; c.stroke();
    c.fillStyle = '#fff'; c.font = '900 34px Arial'; c.fillText(count + ' participant' + (count === 1 ? '' : 's') + ' joined', 105, 318); c.fillStyle = '#9fc0e8'; c.font = '600 21px Arial'; c.fillText('Current roster • ' + res.exam_date, 105, 353);
    if (!roster.length) { c.fillStyle = 'rgba(148,163,184,.16)'; rr(c, 105, 398, 870, 280, 22); c.fill(); c.fillStyle = '#e2e8f0'; c.font = '800 35px Arial'; c.textAlign = 'center'; c.fillText('Be the first to join!', 540, 515); c.fillStyle = '#9fb1ca'; c.font = '600 24px Arial'; c.fillText('Tap Join Exam below to reserve your spot.', 540, 560); c.textAlign = 'left'; }
    else { const shown = roster.slice(0, 12); shown.forEach((p, i) => { const x = 105 + (i % 3) * 292, y = 390 + Math.floor(i / 3) * 105, hue = (i * 47 + 190) % 360; c.fillStyle = 'rgba(255,255,255,.055)'; rr(c, x, y, 275, 82, 16); c.fill(); c.fillStyle = 'hsl(' + hue + ',78%,58%)'; c.beginPath(); c.arc(x + 40, y + 41, 26, 0, Math.PI * 2); c.fill(); c.fillStyle = '#071429'; c.font = '900 23px Arial'; c.textAlign = 'center'; c.fillText((p.username || '?').trim().slice(0, 1).toUpperCase(), x + 40, y + 49); c.fillStyle = '#fff'; c.font = '800 21px Arial'; c.textAlign = 'left'; c.fillText(fit(c, CM.maskName(p.username), 170), x + 79, y + 35); c.fillStyle = '#a9c5e8'; c.font = '700 15px Arial'; c.fillText('Batch ' + Number(p.batch_no || 1) + ' • ' + String(p.status || 'joined').toUpperCase(), x + 79, y + 59); });
      if (count > shown.length) { c.fillStyle = '#a9c5e8'; c.font = '700 21px Arial'; c.textAlign = 'center'; c.fillText('+' + (count - shown.length) + ' more participants', 540, 780); c.textAlign = 'left'; } }
    const by = 870, g = c.createLinearGradient(0, by, 0, by + 118); g.addColorStop(0, '#35d4ad'); g.addColorStop(1, '#0e9d7c'); c.fillStyle = g; rr(c, 130, by, 820, 118, 30); c.fill();
    c.fillStyle = '#052b25'; c.font = '900 42px Arial'; c.textAlign = 'center'; c.fillText('JOIN EXAM', 540, 942); c.font = '700 20px Arial'; c.fillText('Open Learnify and reserve your place', 540, 975); c.textAlign = 'left';
    const file = await toFile(cv, 'current-exam-participants.png'); if (!file) throw new Error('The browser could not render the image.');
    media.setExtra('exam', file, 'Exam roster');
    if (!$('#tgcTitle').value.trim()) $('#tgcTitle').value = '📝 ' + heading;
    if (!$('#tgcDesc').value.trim()) $('#tgcDesc').value = 'Current joined participants: ' + count + '\n\nTap the button below to join the exam and reserve your spot.';
    if (!btns.get().length) btns.set([{ type: 'link', text: 'Join Exam', url: res.join_url || 'https://waizearn.com/learnify/' }]);
    preview();
  });

  /* ---------- open / save ---------- */
  async function open(row) {
    await loadDests();
    const r = row || {};
    S = { id: Number(r.id || 0), bot: String(r.bot || (BOTS.find((b) => b.ready) || BOTS[0] || {}).slug || 'learnify'), mode: r.id ? (String(r.schedule_type) === 'weekly' ? 'weekly' : 'once') : 'now', selected: new Set((r.target_ids || []).map(String)) };
    $('#tgcKicker').textContent = r.id ? 'EDIT POST #' + r.id : 'CHANNEL POST';
    $('#tgcHead').textContent = r.id ? (r.title || 'Telegram post') : 'New Telegram post';
    $('#tgcTitle').value = r.title || ''; $('#tgcDesc').value = r.description || '';
    const saved = Array.isArray(r.buttons) ? r.buttons : [];
    // A post saved before typed buttons: its share button (no type) becomes the Share switch again.
    const shareRow = saved.find((b) => !b.type && (/[?&]start=share$/.test(String(b.url || '')) || /t\.me\/share\/url/.test(String(b.url || ''))));
    btns.set(saved.filter((b) => b !== shareRow).map((b) => ({ type: b.type || 'link', text: b.text, url: b.type && b.type !== 'link' ? '' : b.url, target_app: b.target_app || '' })));
    $('#tgcShare').checked = !!shareRow; $('#tgcShareText').hidden = !shareRow; $('#tgcShareText').value = shareRow ? shareRow.text : '📤 Share';
    media.reset(Array.isArray(r.media_items) ? r.media_items.slice(0, 5) : []);
    genState('top3', false); genState('exam', false);
    $('#tgcWhen').value = r.scheduled_at && S.mode === 'once' ? String(r.scheduled_at).replace(' ', 'T').slice(0, 16) : '';
    $('#tgcTime').value = String(r.schedule_time || '09:00').slice(0, 5);
    const days = new Set((r.weekly_days || []).map(String));
    document.querySelectorAll('#tgcDays input').forEach((c) => { c.checked = days.has(c.value); });
    paintBots(); paintDests(); paintMode(); preview(); CM.status($('#tgcMsg'), '', '');
    modal.dirty = false; modal.open(); setTimeout(() => $('#tgcTitle').focus({ preventScroll: true }), 30);
  }
  async function save() {
    const fail = (m, el) => { CM.status($('#tgcMsg'), 'error', m); if (el) { el.classList.add('cm-bad'); el.focus(); el.scrollIntoView({ block: 'center', behavior: 'smooth' }); } };
    if (!$('#tgcTitle').value.trim()) return fail('Add a title.', $('#tgcTitle'));
    const bad = btns.validate(); if (bad) { btns.mark(bad); return fail(bad.message); }
    const links = btns.get();
    if (S.bot === 'company' && !allButtons().length) return fail('@waizearn_bot posts need at least one button.');
    if (links.length + ($('#tgcShare').checked ? 1 : 0) > 8) return fail('Telegram posts hold up to 8 buttons (Share counts as one).');
    const days = [...document.querySelectorAll('#tgcDays input:checked')].map((c) => c.value);
    if (S.mode === 'once') { const v = $('#tgcWhen').value; if (!v) return fail('Pick a date and time.', $('#tgcWhen')); if (Date.parse(v + ':00+08:00') <= Date.now()) return fail('The time must be in the future (Asia/Manila).', $('#tgcWhen')); }
    if (S.mode === 'weekly' && !days.length) return fail('Pick at least one weekday.');
    if (!S.selected.size) return fail('Select at least one destination.');
    const b = meta(S.bot), now = S.mode === 'now';
    const ok = await CM.confirm({ tone: now ? 'warn' : 'info', icon: now ? 'megaphone' : 'clock', kicker: now ? 'PUBLISH NOW' : S.mode === 'weekly' ? 'REPEAT WEEKLY' : 'SCHEDULE', title: now ? `Publish to ${S.selected.size} destination${S.selected.size === 1 ? '' : 's'} now?` : 'Save this schedule?',
      message: now ? 'The post goes out immediately and cannot be recalled from the dashboard.' : 'It is delivered automatically at the time below.', confirmText: now ? 'Publish' : 'Save',
      facts: [['Bot', '@' + b.username], ['Destinations', String(S.selected.size)], ['Media', String(media.count() || 'none')], ['Buttons', String(allButtons().length || 'none')], ['When', whenText()]] });
    if (!ok) return;
    const fd = new FormData();
    const put = (k, v) => fd.append(k, v);
    put('action', 'schedule_save'); put('csrf_token', CSRF); put('id', String(S.id)); put('bot', S.bot);
    put('title', $('#tgcTitle').value.trim()); put('description', $('#tgcDesc').value.trim());
    [...S.selected].forEach((id) => put('target_ids[]', id));
    put('delivery_mode', S.mode); put('schedule_type', S.mode === 'weekly' ? 'weekly' : 'once');
    put('scheduled_at', S.mode === 'once' ? $('#tgcWhen').value : '');
    days.forEach((d) => put('weekly_days[]', d)); put('schedule_time', S.mode === 'weekly' ? $('#tgcTime').value : '');
    if (links[0]) { put('button1_text', links[0].text); put('button1_url', links[0].url); }
    if (links[1]) { put('button2_text', links[1].text); put('button2_url', links[1].url); }
    put('buttons_extra', links.slice(2).map((x) => `${x.text} | ${x.url}`).join('\n'));
    put('buttons_json', JSON.stringify(links));   // typed buttons (Open app · Share · Link) win on the server; the fields above are for older servers
    put('share_enabled', $('#tgcShare').checked ? '1' : '0'); put('share_button_text', $('#tgcShareText').value.trim() || '📤 Share'); put('share_url', ''); put('share_text', '');
    put('media_existing', JSON.stringify(media.saved()));
    media.files().forEach((f) => put('media[]', f));
    const out = await CM.run({ trigger: $('#tgcSave'), label: now ? 'Publishing' : 'Saving', done: now ? 'Published' : 'Schedule saved', fail: 'Not saved',
      working: media.files().length ? `Uploading ${media.files().length} file(s)…` : `${S.selected.size} destination(s)`, task: () => CM.must(API, fd, { timeout: 180000 }) });
    if (!out.ok) { if (out.error) CM.status($('#tgcMsg'), 'error', out.error.message); return; }
    modal.dirty = false; await modal.close(true);
    document.dispatchEvent(new CustomEvent('tgc:saved', { detail: out.result }));
  }
  $('#tgcSave').onclick = save;
  window.TGC = { open };
})();
</script>
<?php endif; ?>

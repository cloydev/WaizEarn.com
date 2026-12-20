<?php
/**
 * Announcements › Bot Broadcast — private messages from one bot to its
 * subscribers (everyone, or one person), now or scheduled.
 *
 * Rebuilt 2026-09-22 in the Commands design language: KPI strip, action tiles
 * and one modal per job — Compose (live Telegram preview), History (stop,
 * retry, delete), Audience, Webhook health and Keep sending. Commands and
 * Automatic updates keep their own partials.
 * Backend: api/broadcasts.php (+ api/start-cards.php for webhooks).
 */
require_once dirname(__DIR__, 2) . '/telegram_user_notifications.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
$bbRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
// Automatic updates now belong to every bot (shared/bot-autopilot.php), so the
// tile counts what is switched on across all of them, not Learnify's one flag.
require_once dirname(__DIR__, 2) . '/shared/bot-autopilot.php';
$bbAutoOn = 0;
require_once dirname(__DIR__, 2) . '/shared/bot-replies.php';
$bbReplyOn = 0;
try {
    foreach (array_keys(waizBotRegistry()) as $bbSlug) {
        foreach (waizAutoRows($bbSlug) as $bbRow) if (!empty($bbRow['enabled'])) $bbAutoOn++;
        foreach (waizReplyList($bbSlug) as $bbRow) if (!empty($bbRow['enabled'])) $bbReplyOn++;
    }
} catch (Throwable $e) { error_log('Bot tiles: ' . $e->getMessage()); }
?>
<?php require dirname(__DIR__) . '/partials/announcement-tabs.php'; ?>
<div class="cm-page" id="bbPage">
  <div class="cm-kpis" id="bbKpis"><div class="cm-kpi"><span><b>…</b><small>Loading</small></span></div></div>
  <div class="cm-tiles">
    <button type="button" class="cm-tile" id="bbCompose" data-i="megaphone"><span><b>Compose</b><small>Everyone or one person · media · buttons</small></span><em>New</em></button>
    <button type="button" class="cm-tile" id="sbStartCard" data-i="list"><span><b>Commands</b><small>/start and every bot reply</small></span><em id="sbStartCount">Open</em></button>
    <button type="button" class="cm-tile" id="bbHistCard" data-i="clock"><span><b>History</b><small>Delivery, stop, retry, delete</small></span><em id="bbHistCount">—</em></button>
    <button type="button" class="cm-tile" id="bbAudCard" data-i="users"><span><b>Audience</b><small>Who each bot can reach</small></span><em id="bbAudCount">—</em></button>
    <button type="button" class="cm-tile" id="bbHookCard" data-i="plug"><span><b>Webhook health</b><small>Can each bot receive messages?</small></span><em id="bbHookState">Check</em></button>
    <button type="button" class="cm-tile" id="bbRunCard" data-i="send"><span><b>Keep sending</b><small>Broadcasts + one-time payout review invites, including approved Pald Earn payouts via @paldearn_bot</small></span><em id="bbQueue">—</em></button>
    <button type="button" class="cm-tile" id="botStatsCard" data-i="grid"><span><b>Insights</b><small>Growth, delivery and what answered</small></span><em>Look</em></button>
    <button type="button" class="cm-tile" id="botReplyCard" data-i="msg"><span><b>Auto-replies</b><small>Answer members who write in their own words</small></span><em class="<?= $bbReplyOn ? 'ok' : '' ?>"><?= $bbReplyOn ? (int) $bbReplyOn . ' on' : 'Setup' ?></em></button>
    <button type="button" class="cm-tile" id="botAutoCard" data-i="bolt"><span><b>Automatic updates</b><small>Every bot's own events · rankings, charts, leagues</small></span><em class="<?= $bbAutoOn ? 'ok' : '' ?>"><?= $bbAutoOn ? (int) $bbAutoOn . ' on' : 'Setup' ?></em></button>
    <button type="button" class="cm-tile" id="botCleanCard" data-i="broom"><span><b>Chat cleanup</b><small>Every bot · delete all its messages in private chats, or send /start to everyone</small></span><em>Open</em></button>
  </div>
  <section class="cm-panel"><div class="cm-panel-h" data-i="megaphone"><b>Recent</b><small id="bbRecentNote"></small><span class="cm-grow"></span><button type="button" class="cm-btn ghost" id="bbRecentAll">All</button></div>
    <div class="cm-panel-b"><div class="cm-lis" id="bbRecent"><div class="cm-skel"><i></i><i></i></div></div></div></section>
</div>

<?php require dirname(__DIR__) . '/partials/bot-auto-updates.php'; ?>
<?php require dirname(__DIR__) . '/partials/bot-replies.php'; ?>
<?php require dirname(__DIR__) . '/partials/bot-insights.php'; ?>
<?php require dirname(__DIR__) . '/partials/bot-commands.php'; ?>
<?php require dirname(__DIR__) . '/partials/bot-cleanup.php'; /* Chat cleanup (2026-11-29): delete all messages · send /start */ ?>

<!-- Compose -->
<div class="dash-modal cm-modal" id="bbModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="bbHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>PRIVATE MESSAGE</span><h3 id="bbHead">New broadcast</h3></div><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" data-x></button></header>
  <div class="cm-body"><div class="cm-edit">
    <form class="cm-form" id="bbForm" autocomplete="off" novalidate>
      <div class="cm-f"><span data-i="send">Sending bot</span><div class="cm-botpick" id="bbBots"></div></div>
      <div class="cm-f"><span data-i="users">Who receives it</span><div id="bbMode"></div></div>
      <div class="cm-f" id="bbOneWrap" hidden><span data-i="search">Find one person</span>
        <input id="bbSearch" type="search" placeholder="Username, user code or Telegram ID" autocomplete="off">
        <div class="cm-people" id="bbPeople" style="margin-top:6px"></div></div>
      <label class="cm-f"><span data-i="text">Title <em id="bbTitleC"></em></span><input id="bbTitle" maxlength="160" placeholder="Hi {username}, big news!"></label>
      <label class="cm-f"><span data-i="msg">Message <em id="bbBodyC"></em></span><textarea id="bbBody" rows="6" maxlength="3000" placeholder="Write the message. {username} becomes each person's name."></textarea></label>
      <div class="cm-tokens"><button type="button" class="cm-chip" data-token="{username}" data-ti="user">{username}</button><button type="button" class="cm-chip" data-token="{invite_link}" data-ti="link">{invite_link}</button><button type="button" class="cm-chip" data-token="{date}" data-ti="calendar" title="The day it goes out — e.g. Aug 17, 2026">{date}</button></div>
      <div id="bbMedia"></div>
      <div id="bbButtons"></div>
      <div class="cm-f"><span data-i="clock">When</span><div id="bbWhenSeg"></div>
        <input id="bbWhen" type="datetime-local" style="margin-top:6px" hidden></div>
      <div class="cm-sw-grid">
        <label class="cm-sw"><span class="cm-switch"><input type="checkbox" id="bbSilent"><i></i></span><span><b>Silent</b><small>arrives without a sound</small></span></label>
        <label class="cm-sw"><span class="cm-switch"><input type="checkbox" id="bbProtect"><i></i></span><span><b>Protected</b><small>cannot be forwarded or saved</small></span></label>
      </div>
    </form>
    <aside class="cm-side"><div class="cm-phone" id="bbPreview"></div>
      <p class="cm-hint" data-i="info"><span>Telegram delivers only to people who pressed Start on the bot. Large audiences go out in batches.</span></p></aside>
  </div></div>
  <footer class="cm-foot"><span class="cm-msg" id="bbMsg" role="status"></span>
    <button type="button" class="cm-btn ghost" data-cm-dismiss>Cancel</button>
    <button type="button" class="cm-btn primary" id="bbSend"></button></footer>
</section></div>

<!-- History -->
<div class="dash-modal cm-modal" id="bbHistModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="bbHistHead" tabindex="-1">
  <header class="cm-top"><button type="button" class="cm-ib" id="bbHistBack" hidden aria-label="Back"></button><div class="cm-top-id"><span>DELIVERY</span><h3 id="bbHistHead">History</h3></div>
    <button type="button" class="cm-ib" id="bbHistReload" aria-label="Reload"></button><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" data-x></button></header>
  <div class="cm-body" id="bbHistBody"></div>
</section></div>

<!-- Audience -->
<div class="dash-modal cm-modal" id="bbAudModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="bbAudHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>REACHABLE PEOPLE</span><h3 id="bbAudHead">Audience</h3></div><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" data-x></button></header>
  <div class="cm-body" id="bbAudBody"></div>
</section></div>

<!-- Webhook health -->
<div class="dash-modal cm-modal" id="bbHookModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="bbHookHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>INCOMING MESSAGES</span><h3 id="bbHookHead">Webhook health</h3></div>
    <button type="button" class="cm-ib" id="bbHookReload" aria-label="Check again"></button><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" data-x></button></header>
  <div class="cm-body"><div class="cm-stack"><p class="cm-intro" data-i="info"><span>Telegram calls this address when a member sends <b>/start</b>, a command or taps Share. <b>Repair</b> reinstalls it and pushes the command menu again.</span></p><div class="cm-lis" id="bbHookRows"></div></div></div>
</section></div>

<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const ROOT = <?= json_encode($bbRoot) ?>;
  const API = <?= json_encode(dashApiUrl('broadcasts.php')) ?>, HOOK = <?= json_encode(dashApiUrl('start-cards.php')) ?>;
  const { esc, ico, nf } = CM;
  const $ = (s, r = document) => r.querySelector(s);
  const post = (body, timeout) => CM.must(API, body instanceof FormData ? body : { ...body, csrf_token: CSRF }, { timeout: timeout || 30000, csrf: CSRF });
  document.querySelectorAll('#bbPage [data-i], #bbModal [data-i], #bbHookModal [data-i]').forEach((el) => {
    if (el.classList.contains('cm-tile') || el.classList.contains('cm-panel-h')) el.insertAdjacentHTML('afterbegin', ico(el.dataset.i));
    else el.insertAdjacentHTML('afterbegin', ico(el.dataset.i));
  });
  document.querySelectorAll('[data-ti]').forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.ti)));
  document.querySelectorAll('[data-x]').forEach((el) => el.innerHTML = ico('x'));
  $('#bbHistBack').innerHTML = ico('back'); $('#bbHistReload').innerHTML = ico('sync'); $('#bbHookReload').innerHTML = ico('sync');

  let BOTS = [], QUEUE = 0, HISTORY = [];
  // ?bot=<slug> preselects that bot in the composer; &compose=1 opens the composer (links from an app's own console).
  const URLQ = new URLSearchParams(location.search);
  const botMeta = (slug) => BOTS.find((b) => b.slug === slug) || { slug, label: slug, username: slug };
  const STATUS = {
    scheduled: ['info', 'calendar', 'Scheduled'], sending: ['info', 'send', 'Sending'], sent: ['ok', 'check', 'Sent'],
    sent_with_errors: ['warn', 'alert', 'Sent · errors'], failed: ['bad', 'alert', 'Failed'], cancelled: ['mute', 'x', 'Cancelled'],
  };

  /* ---------------- data ---------------- */
  async function loadOverview() {
    try {
      const j = await post({ operation: 'overview' });
      BOTS = j.bots || []; QUEUE = j.queue || 0;
    } catch (e) { CM.toast('warn', 'Audience not loaded', e.message); }
    paintKpis();
  }
  async function loadHistory() {
    try { HISTORY = (await post({ operation: 'list' })).broadcasts || []; }
    catch (e) { CM.toast('warn', 'History not loaded', e.message); }
    paintRecent(); paintKpis();
    if (histModal.el.classList.contains('open') && !histDetail) paintHistory();
  }
  function paintKpis() {
    const reach = BOTS.reduce((n, b) => n + (b.ready ? b.eligible : 0), 0);
    const sent = HISTORY.reduce((n, r) => n + Number(r.sent_count || 0), 0);
    const failing = HISTORY.filter((r) => Number(r.failed_count) > 0 && r.status !== 'cancelled').length;
    const scheduled = HISTORY.filter((r) => r.status === 'scheduled').length;
    $('#bbKpis').innerHTML = [
      ['users', nf(reach), 'reachable across bots', ''],
      ['send', nf(sent), 'messages delivered (last 40)', sent ? 'ok' : ''],
      ['calendar', scheduled, 'scheduled', ''],
      ['alert', failing, 'with failed deliveries', failing ? 'bad' : 'ok'],
      ['clock', nf(QUEUE), 'waiting in the queue', QUEUE ? 'warn' : 'ok'],
    ].map(([i, n, l, c]) => `<div class="cm-kpi ${c}">${ico(i)}<span><b>${esc(String(n))}</b><small>${esc(l)}</small></span></div>`).join('');
    $('#bbAudCount').textContent = nf(reach);
    $('#bbQueue').textContent = QUEUE ? nf(QUEUE) + ' queued' : 'Clear';
    $('#bbQueue').className = QUEUE ? 'warn' : 'ok';
    $('#bbHistCount').textContent = HISTORY.length ? HISTORY.length + '' : 'None';
  }
  function rowHtml(r) {
    const s = STATUS[r.status] || ['mute', 'info', r.status];
    const b = botMeta(r.bot);
    const one = Number(r.target_telegram_id) > 0;
    const counts = r.status === 'scheduled' ? `<span>${ico('calendar')}${esc(CM.when(r.scheduled_at))}</span>`
      : `<span>${ico('check')}${nf(r.sent_count)}</span>${Number(r.pending_count) ? `<span>${ico('clock')}${nf(r.pending_count)}</span>` : ''}${Number(r.failed_count) ? `<span style="color:#ffa0ad">${ico('alert')}${nf(r.failed_count)}</span>` : ''}`;
    return `<div class="cm-li clickable" data-open="${Number(r.id)}">${CM.logo(r.bot, b.label, 'sm')}
      <div class="cm-li-main"><b>${esc(r.title || 'Broadcast')}</b><small><span>${ico(one ? 'user' : 'users')}${esc(one ? (r.target_label || 'one person') : 'everyone')}</span>${counts}<span>${esc(CM.ago(r.created_at))}</span></small></div>
      <div class="cm-li-acts"><span class="cm-pill ${s[0]}">${ico(s[1])}${esc(s[2])}</span></div></div>`;
  }
  function paintRecent() {
    const list = HISTORY.slice(0, 5);
    $('#bbRecentNote').textContent = HISTORY.length ? `${HISTORY.length} in history` : '';
    $('#bbRecent').innerHTML = list.length ? list.map(rowHtml).join('') : `<p class="cm-empty sm">${ico('megaphone')}No broadcasts yet — press Compose.</p>`;
    CM.bindLogos($('#bbRecent'));
    $('#bbRecent').querySelectorAll('[data-open]').forEach((el) => el.onclick = () => { histModal.open(); openDetail(Number(el.dataset.open)); });
  }

  /* ---------------- compose ---------------- */
  const modal = CM.modal($('#bbModal'), { onSave: () => send() });
  let S = { bot: '', mode: 'all', target: null, when: 'now' }, media, btns, searchTimer = 0;
  media = CM.mediaPicker($('#bbMedia'), { max: 5, imageMb: 10, videoMb: 25, live: true, onChange: () => { modal.dirty = true; preview(); } });
  btns = CM.buttons($('#bbButtons'), { max: 16, columns: 2, bots: () => BOTS.filter((b) => b.slug !== S.bot), self: () => BOTS.find((b) => b.slug === S.bot) || { slug: S.bot }, onChange: () => { modal.dirty = true; preview(); } });
  CM.seg($('#bbWhenSeg'), [['now', 'Send now', 'send'], ['later', 'Schedule', 'calendar']], 'now', (v) => { S.when = v; $('#bbWhen').hidden = v !== 'later'; if (v === 'later' && !$('#bbWhen').value) { const d = new Date(Date.now() + 3600e3); d.setMinutes(0, 0, 0); $('#bbWhen').value = new Date(d - d.getTimezoneOffset() * 60e3).toISOString().slice(0, 16); } label(); preview(); });
  function paintBots() {
    $('#bbBots').innerHTML = BOTS.map((b) => `<button type="button" data-bot="${esc(b.slug)}" class="${S.bot === b.slug ? 'on' : ''}" ${b.ready ? '' : 'disabled title="No bot token"'}>${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>${b.ready ? nf(b.eligible) + ' reachable' : 'no token'}</small></span></button>`).join('') || '<p class="cm-empty sm">No bots configured.</p>';
    CM.bindLogos($('#bbBots'));
    $('#bbBots').querySelectorAll('[data-bot]').forEach((b) => b.onclick = () => { S.bot = b.dataset.bot; S.target = null; paintBots(); paintMode(); if ($('#bbSearch').value.trim()) search(); btns.repaint(); label(); preview(); });
  }
  function paintMode() {
    const b = botMeta(S.bot);
    CM.seg($('#bbMode'), [['all', `Everyone · ${nf(b.eligible || 0)}`, 'users'], ['one', 'One person', 'user']], S.mode, (v) => { S.mode = v; $('#bbOneWrap').hidden = v !== 'one'; if (v === 'one') setTimeout(() => $('#bbSearch').focus(), 20); label(); preview(); });
    $('#bbOneWrap').hidden = S.mode !== 'one';
  }
  async function search() {
    const term = $('#bbSearch').value.trim();
    if (term.length < 2) { $('#bbPeople').innerHTML = ''; return; }
    $('#bbPeople').innerHTML = '<p class="cm-empty sm">Searching…</p>';
    try {
      const rows = (await post({ operation: 'search', term, bot: S.bot })).results || [];
      $('#bbPeople').innerHTML = rows.length ? rows.map((r) => `<button type="button" class="cm-person${S.target && S.target.telegram_id === r.telegram_id ? ' on' : ''}" data-tg="${Number(r.telegram_id)}" data-label="${esc(r.label)}" ${r.reachable ? '' : 'disabled'}>
          ${CM.logo(r.app === 'subscriber' ? S.bot : r.app, r.label, 'sm')}<span><b>${esc(r.label)}</b><small>${esc(r.ref)} · ${esc(r.app)}</small></span>
          <span class="cm-pill ${r.started ? 'ok' : r.reachable ? 'info' : 'mute'}">${r.started ? 'Started bot' : r.reachable ? 'Linked' : 'Not reachable'}</span></button>`).join('') : '<p class="cm-empty sm">Nobody matches.</p>';
      CM.bindLogos($('#bbPeople'));
      $('#bbPeople').querySelectorAll('[data-tg]').forEach((b) => b.onclick = () => { S.target = { telegram_id: Number(b.dataset.tg), label: b.dataset.label }; search(); label(); preview(); });
    } catch (e) { $('#bbPeople').innerHTML = `<p class="cm-empty sm">${esc(e.message)}</p>`; }
  }
  $('#bbSearch').addEventListener('input', () => { clearTimeout(searchTimer); searchTimer = setTimeout(search, 260); });
  function label() {
    const b = botMeta(S.bot);
    $('#bbSend').innerHTML = S.when === 'later' ? ico('calendar') + '<span>Schedule</span>'
      : S.mode === 'one' ? ico('send') + `<span>${S.target ? 'Send to ' + esc(S.target.label) : 'Pick a person'}</span>`
      : ico('send') + `<span>Send to ${nf(b.eligible || 0)}</span>`;
  }
  function preview() {
    const b = botMeta(S.bot);
    const sample = S.mode === 'one' && S.target ? S.target.label : 'juan_dc';
    const invite = 'https://t.me/' + (b.username || 'bot') + '?startapp=A1B2C3';
    // {date}: the day it goes out — the scheduled day when it is scheduled (2026-11-29).
    const day = S.when === 'later' && $('#bbWhen').value ? $('#bbWhen').value : undefined;
    const fill = (v) => CM.dateWords(String(v || '').replace(/\{username\}/g, sample).replace(/\{invite_link\}/g, invite), day);
    const t = $('#bbTitle').value, m = $('#bbBody').value;
    $('#bbTitleC').textContent = [...t].length + '/160'; $('#bbBodyC').textContent = [...m].length + '/3000';
    CM.preview($('#bbPreview'), { slug: S.bot, label: b.label || 'Bot', username: b.username, context: 'private chat', title: fill(t.trim()), body: fill(m.trim()),
      media: media.first(), mediaCount: media.count(), buttons: btns.get().map((x) => ({ ...x, text: fill(x.text) })), columns: btns.columns(),
      note: S.when === 'later' ? 'Scheduled · ' + ($('#bbWhen').value || 'pick a time').replace('T', ' ') : (S.mode === 'one' ? (S.target ? 'Only ' + S.target.label + ' receives it' : 'Pick who receives it') : nf(b.eligible || 0) + ' people will receive it'), noteIcon: S.when === 'later' ? 'calendar' : 'users' });
  }
  ['#bbTitle', '#bbBody', '#bbWhen'].forEach((s) => $(s).addEventListener('input', () => { modal.dirty = true; preview(); if (s === '#bbWhen') label(); }));
  document.querySelectorAll('#bbModal [data-token]').forEach((b) => b.onclick = () => {
    const el = document.activeElement === $('#bbTitle') ? $('#bbTitle') : $('#bbBody');
    const s = el.selectionStart ?? el.value.length, e = el.selectionEnd ?? s;
    el.value = el.value.slice(0, s) + b.dataset.token + el.value.slice(e); el.focus(); el.selectionStart = el.selectionEnd = s + b.dataset.token.length;
    el.dispatchEvent(new Event('input'));
  });
  function openCompose() {
    if (!BOTS.length) { CM.toast('warn', 'Bots not loaded yet', 'Try again in a moment.'); loadOverview(); return; }
    const want = URLQ.get('bot');
    S = { bot: ((want && BOTS.find((b) => b.slug === want && b.ready)) || BOTS.find((b) => b.ready) || BOTS[0]).slug, mode: 'all', target: null, when: 'now' };
    $('#bbTitle').value = ''; $('#bbBody').value = ''; $('#bbSearch').value = ''; $('#bbPeople').innerHTML = ''; $('#bbWhen').value = ''; $('#bbWhen').hidden = true;
    $('#bbSilent').checked = false; $('#bbProtect').checked = false;
    media.reset([]); btns.set([{ type: 'share_invite', text: '📤 Share' }, { type: 'open_app', text: '🚀 Open app' }], 2);
    CM.seg($('#bbWhenSeg'), [['now', 'Send now', 'send'], ['later', 'Schedule', 'calendar']], 'now', (v) => { S.when = v; $('#bbWhen').hidden = v !== 'later'; if (v === 'later' && !$('#bbWhen').value) { const d = new Date(Date.now() + 3600e3); d.setMinutes(0, 0, 0); $('#bbWhen').value = new Date(d - d.getTimezoneOffset() * 60e3).toISOString().slice(0, 16); } label(); preview(); });
    paintBots(); paintMode(); label(); preview(); CM.status($('#bbMsg'), '', '');
    modal.dirty = false; modal.open(); setTimeout(() => $('#bbTitle').focus({ preventScroll: true }), 30);
  }
  async function send() {
    const b = botMeta(S.bot), title = $('#bbTitle').value.trim(), body = $('#bbBody').value.trim();
    const fail = (msg, el) => { CM.status($('#bbMsg'), 'error', msg); if (el) { el.classList.add('cm-bad'); el.focus(); } };
    if (!b.ready) return fail('This bot has no token yet.');
    if (!title) return fail('Add a title.', $('#bbTitle'));
    if (!body) return fail('Write the message.', $('#bbBody'));
    if (S.mode === 'one' && !S.target) return fail('Search and pick who receives it.', $('#bbSearch'));
    const bad = btns.validate(); if (bad) { btns.mark(bad); return fail(bad.message); }
    let when = '';
    if (S.when === 'later') { when = $('#bbWhen').value; if (!when || new Date(when) <= new Date()) return fail('Pick a future date and time.', $('#bbWhen')); }
    const audience = S.mode === 'one' ? S.target.label : nf(b.eligible) + ' people';
    const ok = await CM.confirm({ tone: when ? 'info' : 'warn', icon: when ? 'clock' : 'megaphone', kicker: when ? 'SCHEDULE' : 'SEND NOW', title: when ? 'Schedule this broadcast?' : `Send to ${audience} now?`,
      message: when ? 'It goes out automatically at the time below. You can cancel it from History until then.' : 'Delivery starts immediately. Telegram messages cannot be recalled.',
      confirmText: when ? 'Schedule' : 'Send now',
      facts: [['Bot', '@' + b.username], ['To', audience], ['Media', String(media.count() || 'none')], ['Buttons', String(btns.get().length || 'none')], ['When', when ? when.replace('T', ' ') : 'Now']] });
    if (!ok) return;
    const fd = new FormData();
    Object.entries({ operation: 'save', csrf_token: CSRF, bot: S.bot, title, message: body, scheduled_at: when ? when.replace('T', ' ') + ':00' : '',
      target_telegram_id: S.mode === 'one' ? S.target.telegram_id : 0, target_label: S.mode === 'one' ? S.target.label : '',
      silent: $('#bbSilent').checked ? 1 : 0, protect: $('#bbProtect').checked ? 1 : 0,
      button_columns: btns.columns(), buttons_json: JSON.stringify(btns.get()) }).forEach(([k, v]) => fd.append(k, v));
    // Live ranking pictures (2026-11-29): drawn by the server when the broadcast goes out.
    fd.append('media_live', JSON.stringify(media.saved().filter((m) => m.live).map((m) => m.path)));
    media.files().forEach((f) => fd.append('media[]', f));
    const out = await CM.run({ trigger: $('#bbSend'), label: when ? 'Scheduling' : 'Sending', done: when ? 'Scheduled' : 'Broadcast sent', fail: 'Not sent',
      working: media.files().length ? `Uploading ${media.files().length} file(s)…` : '@' + b.username, task: () => post(fd, 180000) });
    if (!out.ok) { if (out.error) CM.status($('#bbMsg'), 'error', out.error.message); return; }
    modal.dirty = false; await modal.close(true);
    loadHistory(); loadOverview();
  }
  $('#bbSend').onclick = send;
  $('#bbCompose').onclick = openCompose;

  /* ---------------- history ---------------- */
  const histModal = CM.modal($('#bbHistModal'), { onClose: () => { histDetail = null; } });
  let histFilter = 'all', histDetail = null;
  function paintHistory() {
    histDetail = null;
    $('#bbHistBack').hidden = true; $('#bbHistHead').textContent = 'History';
    const counts = { all: HISTORY.length };
    HISTORY.forEach((r) => { const k = r.status === 'sent_with_errors' ? 'failed' : r.status; counts[k] = (counts[k] || 0) + 1; });
    const list = HISTORY.filter((r) => histFilter === 'all' || r.status === histFilter || (histFilter === 'failed' && (r.status === 'sent_with_errors' || Number(r.failed_count) > 0)));
    $('#bbHistBody').innerHTML = `<div class="cm-stack"><div class="cm-filters">${[['all', 'All'], ['scheduled', 'Scheduled'], ['sending', 'Sending'], ['sent', 'Sent'], ['failed', 'Errors'], ['cancelled', 'Cancelled']].map(([k, l]) => `<button type="button" class="cm-chip${histFilter === k ? ' on' : ''}" data-f="${k}">${esc(l)} <em class="cm-count">${counts[k] || 0}</em></button>`).join('')}</div>
      <div class="cm-lis">${list.length ? list.map(rowHtml).join('') : `<p class="cm-empty sm">${ico('clock')}Nothing here.</p>`}</div></div>`;
    CM.bindLogos($('#bbHistBody'));
    $('#bbHistBody').querySelectorAll('[data-f]').forEach((b) => b.onclick = () => { histFilter = b.dataset.f; paintHistory(); });
    $('#bbHistBody').querySelectorAll('[data-open]').forEach((el) => el.onclick = () => openDetail(Number(el.dataset.open)));
  }
  function openDetail(id) {
    const r = HISTORY.find((x) => Number(x.id) === id); if (!r) return paintHistory();
    histDetail = id;
    const b = botMeta(r.bot), s = STATUS[r.status] || ['mute', 'info', r.status];
    const one = Number(r.target_telegram_id) > 0;
    $('#bbHistBack').hidden = false; $('#bbHistHead').textContent = r.title || 'Broadcast';
    const first = (r.media || [])[0];
    $('#bbHistBody').innerHTML = `<div class="cm-edit"><div class="cm-stack">
        <div class="cm-kv"><div><small>Status</small><b><span class="cm-pill ${s[0]}">${ico(s[1])}${esc(s[2])}</span></b></div><div><small>Bot</small><b>@${esc(b.username || r.bot)}</b></div>
          <div><small>To</small><b>${esc(one ? (r.target_label || 'one person') + ' · ' + r.target_telegram_id : 'Every subscriber')}</b></div>
          <div><small>Delivered</small><b>${nf(r.sent_count)}</b></div><div><small>Waiting</small><b>${nf(r.pending_count)}</b></div><div><small>Failed</small><b>${nf(r.failed_count)}</b></div>
          <div><small>Created</small><b>${esc(CM.when(r.created_at))}</b></div><div><small>${r.status === 'scheduled' ? 'Goes out' : 'Started'}</small><b>${esc(CM.when(r.scheduled_at) || '—')}</b></div></div>
        ${r.error_text ? `<div class="cm-alert bad">${ico('alert')}<span>${esc(r.error_text)}</span></div>` : ''}
        <div class="cm-card-f" style="justify-content:flex-start;flex-wrap:wrap">
          ${['scheduled', 'sending'].includes(r.status) ? `<button type="button" class="cm-btn" data-act="stop">${ico('pause')}<span>${r.status === 'scheduled' ? 'Cancel' : 'Stop sending'}</span></button>` : ''}
          ${Number(r.failed_count) > 0 && r.status !== 'cancelled' ? `<button type="button" class="cm-btn" data-act="retry">${ico('repeat')}<span>Retry ${nf(r.failed_count)} failed</span></button>` : ''}
          <button type="button" class="cm-btn" data-act="reuse">${ico('copy')}<span>Send again</span></button>
          <button type="button" class="cm-btn ghost" data-act="delete" style="color:#ffa0ad">${ico('trash')}<span>Delete</span></button></div></div>
      <aside class="cm-side"><div class="cm-phone" id="bbDetailPv"></div></aside></div>`;
    CM.preview($('#bbDetailPv'), { slug: r.bot, label: b.label, username: b.username, context: 'as delivered', title: r.title, body: r.message,
      media: first ? { src: CM.media(first.url), kind: first.kind || 'image' } : null, mediaCount: (r.media || []).length, buttons: r.buttons || [], columns: r.button_columns });
    $('#bbHistBody').querySelectorAll('[data-act]').forEach((btn) => btn.onclick = () => act(btn, btn.dataset.act, r));
  }
  async function act(trigger, action, r) {
    if (action === 'reuse') { await histModal.close(true); openCompose(); S.bot = r.bot; $('#bbTitle').value = r.title || ''; $('#bbBody').value = r.message || ''; btns.set(r.buttons || [], r.button_columns); paintBots(); paintMode(); label(); preview(); modal.dirty = true; return; }
    const cfg = {
      stop: { label: 'Stopping', done: 'Stopped', confirm: { tone: 'warn', icon: 'alert', kicker: 'STOP', title: r.status === 'scheduled' ? 'Cancel this scheduled broadcast?' : 'Stop sending?', message: 'Messages already delivered stay in Telegram.', confirmText: r.status === 'scheduled' ? 'Cancel broadcast' : 'Stop' } },
      retry: { label: 'Retrying', done: 'Sent again', confirm: null },
      delete: { label: 'Deleting', done: 'Deleted', confirm: { tone: 'danger', icon: 'trash', kicker: 'DELETE', title: 'Remove this broadcast from history?', message: 'Anything still queued for it is dropped. Delivered messages stay in Telegram.', confirmText: 'Delete' } },
    }[action];
    const out = await CM.run({ trigger, label: cfg.label, done: cfg.done, fail: 'Not done', confirm: cfg.confirm, task: () => post({ operation: action, id: r.id }, 120000) });
    if (!out.ok) return;
    await loadHistory(); loadOverview();
    if (action === 'delete') paintHistory(); else openDetail(Number(r.id));
  }
  $('#bbHistBack').onclick = paintHistory;
  $('#bbHistReload').onclick = () => loadHistory();
  $('#bbHistCard').onclick = () => { histModal.open(); paintHistory(); loadHistory(); };
  $('#bbRecentAll').onclick = () => { histModal.open(); paintHistory(); };

  /* ---------------- audience ---------------- */
  const audModal = CM.modal($('#bbAudModal'));
  function paintAudience() {
    $('#bbAudBody').innerHTML = `<div class="cm-stack"><div class="cm-lis">${BOTS.map((b) => `<div class="cm-li">${CM.logo(b.slug, b.label)}
        <div class="cm-li-main"><b>${esc(b.label)} <small style="display:inline;color:var(--muted)">@${esc(b.username)}</small></b>
          <small><span>${ico('check')}${nf(b.active)} started the bot</span>${b.inactive ? `<span>${ico('eyeoff')}${nf(b.inactive)} blocked / unreachable</span>` : ''}${b.app_users ? `<span>${ico('users')}+ ${nf(b.known_users)} linked app accounts</span>` : ''}${b.app_players ? `<span>${ico('users')}+ ${nf(b.app_players)} players of the app</span>` : ''}</small></div>
        <div class="cm-li-acts"><span class="cm-pill ${b.ready ? 'ok' : 'warn'}">${b.ready ? nf(b.eligible) + ' reachable' : 'no token'}</span></div></div>`).join('')}</div>
      <p class="cm-hint">${ico('info')}<span>Telegram lets a bot message only people who pressed Start on it. Learnify and the company bot also reach every account with a linked Telegram ID; Hearnify, Pald Earn and Tracearn broadcasts also reach every player of their own app (nobody who blocked the bot). Delivery keeps going in the background until everyone is reached — online or not. A person Telegram refuses for good is marked unreachable for that bot only.</span></p></div>`;
    CM.bindLogos($('#bbAudBody'));
  }
  $('#bbAudCard').onclick = () => { paintAudience(); audModal.open(); loadOverview().then(paintAudience); };

  /* ---------------- webhook health ---------------- */
  const hookModal = CM.modal($('#bbHookModal'));
  const hookPost = (body, timeout) => CM.must(HOOK, { ...body, csrf_token: CSRF }, { timeout: timeout || 30000 });
  /* Telegram keeps the LAST webhook error until a newer one replaces it, so a 500 from hours ago (an upload in progress)
     read like a live outage. Each error now carries its age; one older than an hour is shown as past. */
  const hookAgo = (t) => { const s = Math.max(0, Math.floor(Date.now() / 1000) - Number(t || 0)); return s < 90 ? 'just now' : s < 5400 ? Math.round(s / 60) + ' min ago' : s < 129600 ? Math.round(s / 3600) + ' h ago' : Math.round(s / 86400) + ' d ago'; };
  function hookErrors(r) {
    const old = (t) => !t || Date.now() / 1000 - Number(t) > 3600, out = [];
    if (r.last_error) out.push(`<span class="cm-li-err${old(r.last_error_at) ? ' old' : ''}">${r.last_error_at ? (old(r.last_error_at) ? 'Earlier, ' : 'Now, ') + hookAgo(r.last_error_at) + ': ' : ''}${esc(r.last_error)}</span>`);
    if (r.crash) out.push(`<span class="cm-li-err${old(r.crash.at) ? ' old' : ''}">Crash ${hookAgo(r.crash.at)}, answered OK: ${esc(r.crash.message)} · ${esc(r.crash.place)}</span>`);
    return out.join('');
  }
  function hookRow(r) {
    const st = r.pending ? 'checking' : (r.active ? 'ok' : r.connected === false ? 'bad' : 'warn');
    const pill = { checking: ['info', 'sync', 'Checking…'], ok: ['ok', 'check', 'Active'], warn: ['warn', 'alert', 'Needs repair'], bad: ['bad', 'key', r.reason && /token/i.test(r.reason) ? 'No token' : 'Offline'] }[st];
    return `<div class="cm-li" data-hook="${esc(r.bot)}">${CM.logo(r.bot, r.label || r.bot)}
      <div class="cm-li-main"><b>${esc(r.label || r.bot)} <small style="display:inline;color:var(--muted)">@${esc(r.username || '')}</small></b>
        <small>${r.pending ? '<span>Asking Telegram…</span>' : `<span>${esc(r.reason || '')}</span>${r.commands !== undefined ? `<span>${ico('list')}${Number(r.commands)} in menu</span>` : ''}${r.pending_updates ? `<span>${ico('clock')}${Number(r.pending_updates)} waiting</span>` : ''}`}</small>
        ${hookErrors(r)}</div>
      <div class="cm-li-acts"><span class="cm-pill ${pill[0]}">${ico(pill[1])}${esc(pill[2])}</span>${r.pending || st === 'bad' && /token/i.test(r.reason || '') ? '' : `<button type="button" class="cm-btn ${st === 'ok' ? 'ghost' : ''}" data-install="${esc(r.bot)}">${ico('sync')}<span>${st === 'ok' ? 'Reinstall' : 'Repair'}</span></button>`}</div></div>`;
  }
  async function hookLoad() {
    const box = $('#bbHookRows');
    let list;
    try { list = (await hookPost({ operation: 'webhook_bots' })).rows || []; }
    catch (e) { box.innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; return; }
    box.innerHTML = list.map((b) => hookRow({ ...b, pending: true })).join(''); CM.bindLogos(box);
    let active = 0, done = 0;
    await Promise.allSettled(list.map(async (b) => {
      let r;
      try { const j = await hookPost({ operation: 'webhook_one', bot: b.bot }, 40000); r = { ...j.status, pending_updates: j.status.pending }; delete r.pending; }
      catch (e) { r = { ...b, reason: e.message, active: false }; delete r.pending; }
      done++; if (r.active) active++;
      const slot = box.querySelector(`[data-hook="${CSS.escape(b.bot)}"]`);
      if (slot) { slot.outerHTML = hookRow(r); CM.bindLogos(box); const btn = box.querySelector(`[data-install="${CSS.escape(b.bot)}"]`); if (btn) btn.onclick = () => install(btn); }
      $('#bbHookState').textContent = active + '/' + list.length + ' active' + (done < list.length ? '…' : '');
      $('#bbHookState').className = done < list.length ? '' : active === list.length ? 'ok' : 'warn';
    }));
  }
  async function install(btn) {
    const out = await CM.run({ trigger: btn, label: 'Repairing', done: 'Webhook installed', fail: 'Telegram refused', task: () => hookPost({ operation: 'webhook_install', bot: btn.dataset.install }, 60000) });
    if (out.ok) hookLoad();
  }
  $('#bbHookCard').onclick = () => { hookModal.open(); hookLoad(); };
  $('#bbHookReload').onclick = hookLoad;

  /* ---------------- keep sending ---------------- */
  $('#bbRunCard').onclick = async () => {
    const out = await CM.run({ trigger: null, label: 'Sending', done: 'Batch done', fail: 'Batch failed', task: () => post({ operation: 'process' }, 150000) });
    if (out.ok) { QUEUE = out.result.queue; paintKpis(); loadHistory(); }
  };

  loadOverview().then(() => { if (!$('#bbModal').classList.contains('open')) paintBots(); if (URLQ.get('compose') === '1') openCompose(); });
  loadHistory();
})();
</script>

<?php
/**
 * Bot Broadcast › Automatic updates — the messages a bot sends by itself.
 *
 * Rebuilt 2026-09-23: every bot has its own board, not just Learnify. Hearnify
 * announces the weekly Pulse (Solo and Friends), PaldEarn
 * and Tracearn their weekly boards, Learnify keeps its rankings, exam and
 * BrainPass — and any bot can carry extra updates the operator writes (daily,
 * chosen weekdays, or a day of the month).
 *
 * One board = one Save. Each update owns its time, title, message, image and
 * buttons, and can be test-sent to a single Telegram id or fired at the whole
 * audience without waiting for its schedule.
 * Backend: api/auto-updates.php → shared/bot-autopilot.php.
 */
?>
<div class="dash-modal cm-modal" id="botAutoModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="bautoHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>AUTOMATIC · PRIVATE</span><h3 id="bautoHead">Automatic updates</h3></div>
    <button type="button" class="cm-ib" id="bautoReload" aria-label="Reload"></button>
    <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="bautoX"></button></header>
  <div class="cm-body"><div class="cm-edit">
    <form class="cm-form" id="bautoForm" autocomplete="off" novalidate>
      <div class="cm-f"><span id="bautoBotsH">Bot</span><div class="cm-botpick" id="bautoBots"></div></div>
      <p class="cm-intro" id="bautoIntro"></p>
      <div class="cm-sec" id="bautoListH"><span>Updates</span><button type="button" class="cm-chip" id="bautoAdd"></button></div>
      <div class="cm-lis" id="bautoEvents"></div>
      <div id="bautoEditor"></div>
      <div class="cm-media" id="bautoImg"></div>
      <div id="bautoButtons"></div>
      <p class="cm-hint"><span>Each update you switch on goes out once per period to whoever you choose under <b>Who receives it</b>: the bot’s subscribers, all of its groups &amp; channels, or only the ones you pick. Weekly starts send on Monday; closing notices send Sunday at 23:00 Manila time. At most 3 automatic messages reach one member a day; the inactive-listener reminder still waits for 3 days away. Every update includes an Open button for its app and Other Earning App.</span></p>
      <div class="cm-tokens" id="bautoTokens"></div>
    </form>
    <aside class="cm-side">
      <div class="cm-phone" id="bautoPreview"></div>
      <div class="cm-card-f" style="justify-content:flex-start;flex-wrap:wrap;margin-top:8px">
        <button type="button" class="cm-btn" id="bautoTest"></button>
        <button type="button" class="cm-btn ghost" id="bautoNow"></button></div>
      <p class="cm-hint" id="bautoHint"></p>
    </aside>
  </div></div>
  <footer class="cm-foot"><span class="cm-msg" id="bautoMsg" role="status"></span>
    <button type="button" class="cm-btn ghost" data-cm-dismiss>Cancel</button>
    <button type="button" class="cm-btn primary" id="bautoSave"></button></footer>
</section></div>
<style>
#botAutoModal .cm-mgrid{grid-template-columns:repeat(3,minmax(0,1fr))}
#botAutoModal .cm-mtile.add{min-height:96px;width:100%;aspect-ratio:auto;border-style:dashed}
#botAutoModal .cm-mtile:not(.add){max-height:140px;aspect-ratio:auto;min-height:96px}
#botAutoModal .cm-mtile img,#botAutoModal .cm-mtile video{object-fit:contain}
/* Sunday ranking pictures (2026-11-29): made automatically, shown 4:3 */
#botAutoModal .bauto-pics{display:grid;gap:10px}
#botAutoModal .bauto-pgrid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
#botAutoModal .bauto-pgrid a{display:block;aspect-ratio:4/3;border-radius:12px;overflow:hidden;border:1px solid var(--line,rgba(255,255,255,.12));background:rgba(127,127,127,.08)}
#botAutoModal .bauto-pgrid img{width:100%;height:100%;object-fit:cover;display:block}
#botAutoModal .bauto-pgrid .cm-empty{grid-column:1/-1}
#botAutoModal .bauto-pgrid figure{position:relative;margin:0}
#botAutoModal .bauto-pgrid figcaption{margin-top:4px;font-size:11px;font-weight:700;color:var(--muted,#9aa6b2);text-align:center}
#botAutoModal .bauto-pmiss{display:grid;place-items:center;align-content:center;gap:4px;aspect-ratio:4/3;border:1.5px dashed rgba(255,255,255,.18);border-radius:12px;color:var(--muted,#9aa6b2);font-size:11.5px;text-align:center;padding:8px}
#botAutoModal .bauto-pmiss .cm-i{width:20px;height:20px;opacity:.7}
#botAutoModal .bauto-pics .cm-btn{justify-self:start}
@media (max-width:560px){#botAutoModal .bauto-pgrid{grid-template-columns:1fr}}
</style>
<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('auto-updates.php')) ?>;
  if (!window.CM) return;
  const { esc, ico, nf } = CM;
  const $ = (s, r = document) => r.querySelector(s);

  /* ---- state --------------------------------------------------------- */
  let BOTS = [], bot = '', rows = [], tokens = {}, reach = 0, ready = true, CHATS = [], PICTURES = null;
  let open = '', btns = null, loaded = false;
  const DAYS = [['1', 'Mon'], ['2', 'Tue'], ['3', 'Wed'], ['4', 'Thu'], ['5', 'Fri'], ['6', 'Sat'], ['7', 'Sun']];
  const KINDS = [['daily', 'Check daily', 'repeat'], ['weekly', 'Weekly', 'calendar'], ['monthly', 'Monthly', 'calendar']];
  const SAMPLE = {
    '{username}': 'juan_dc', '{app}': () => (BOTS.find((b) => b.slug === bot) || {}).label || 'the app',
    '{date}': () => CM.dateToken(), '{week}': () => CM.weekToken(), '{days_left}': '4',   // "Aug 17, 2026" · "Nov 23 to Nov 29"
    '{season}': 'Season Task requirements this week:\n• 300 correct answers in a day on 3 days\n• Finish the Daily Mission on 5 days',
    '{rewards}': '#1 ₱15,000 (15,000,000 points)\n#2 ₱10,000\n#3 ₱5,000', '{prize1}': '₱15,000', '{prize2}': '₱10,000', '{prize3}': '₱5,000',
    '{prizes}': '#1 50,000 points + ₱500\n#2 30,000 points\n#3 20,000 points', '{rank}': '7', '{minutes}': '142', '{participants}': '318', '{score}': '2,400', '{routes}': '18',
    // "Ended · results" events: masked names, as members will read them.
    '{period}': 'Sep 14 – Sep 20', '{top3}': '🥇 m******h · 50\n🥈 a*a · 40\n🥉 j******a · 30', '{final_line}': 'You finished #7 with 18.',
  };
  const fill = (v) => Object.entries(SAMPLE).reduce((t, [k, val]) => t.split(k).join(typeof val === 'function' ? val() : val), String(v || ''));
  const row = () => rows.find((r) => r.event_key === open) || rows[0] || null;
  const botMeta = (slug) => BOTS.find((b) => b.slug === slug) || { slug, label: slug, username: slug };
  const dirty = () => modal.dirty;
  const touch = () => { modal.dirty = true; };

  const modal = CM.modal($('#botAutoModal'), { onSave: () => save(), onClose: () => { picker?.reset([]); } });

  /* ---- chrome -------------------------------------------------------- */
  $('#bautoX').innerHTML = ico('x'); $('#bautoReload').innerHTML = ico('sync');
  $('#bautoSave').innerHTML = ico('check') + '<span>Save</span>';
  $('#bautoAdd').innerHTML = ico('plus') + 'Add update';
  $('#bautoTest').innerHTML = ico('send') + '<span>Send test</span>';
  $('#bautoNow').innerHTML = ico('megaphone') + '<span>Send now</span>';
  $('#bautoBotsH').insertAdjacentHTML('afterbegin', ico('send'));
  $('#bautoListH').querySelector('span').insertAdjacentHTML('afterbegin', ico('bell'));
  $('#bautoHint').innerHTML = ico('info') + '<span>Times are Philippine time. Each update goes out once per period even if the worker was late, and prize or rank tokens are filled per member.</span>';

  /* ---- load ---------------------------------------------------------- */
  async function load(slug, force) {
    if (!force && dirty() && slug !== bot) {
      const ok = await CM.confirm({ tone: 'warn', icon: 'alert', kicker: 'UNSAVED CHANGES', title: 'Leave this bot?', message: 'The updates you changed here were not saved.', confirmText: 'Leave', cancelText: 'Keep editing' });
      if (!ok) return;
    }
    $('#bautoEvents').innerHTML = '<div class="cm-skel"><i></i><i></i></div>';
    try {
      // The API base already carries a query string inside the test harness.
      const url = slug ? API + (API.includes('?') ? '&' : '?') + 'bot=' + encodeURIComponent(slug) : API;
      const j = await CM.must(url, {}, { method: 'GET' });
      apply(j);
    } catch (e) {
      $('#bautoEvents').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`;
    }
  }
  function apply(j) {
    if (j.bots) BOTS = j.bots;
    bot = j.bot; rows = j.events || []; tokens = j.tokens || {}; reach = Number(j.reach || 0); ready = j.ready !== false; CHATS = j.chats || []; PICTURES = j.pictures || null;
    if (!rows.find((r) => r.event_key === open)) open = rows.length ? rows[0].event_key : '';
    loaded = true; modal.dirty = false;
    paintBots(); paintAll(); CM.status($('#bautoMsg'), '', '');
  }
  function paintAll() { paintIntro(); paintEvents(); paintEditor(); paintImage(); paintButtons(); paintTokens(); preview(); }

  /* ---- bot picker ---------------------------------------------------- */
  function paintBots() {
    $('#bautoBots').innerHTML = BOTS.map((b) => `<button type="button" data-bot="${esc(b.slug)}" class="${bot === b.slug ? 'on' : ''}" ${b.ready ? '' : 'disabled title="No bot token"'}>
      ${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>${b.ready ? (b.events ? b.events + ' events' : 'custom only') : 'no token'}</small></span></button>`).join('') || '<p class="cm-empty sm">No bots configured.</p>';
    CM.bindLogos($('#bautoBots'));
    $('#bautoBots').querySelectorAll('[data-bot]').forEach((b) => b.onclick = () => load(b.dataset.bot));
  }
  function paintIntro() {
    const b = botMeta(bot), on = rows.filter((r) => r.enabled).length;
    $('#bautoIntro').innerHTML = ico(ready ? 'info' : 'alert') + `<span>Sent by <b>@${esc(b.username || bot)}</b> to the audience each update chooses — <b>${nf(reach)}</b> subscribers reachable, <b>${CHATS.length}</b> ${CHATS.length === 1 ? 'group/channel' : 'groups & channels'}. <b>${on}</b> of ${rows.length} ${on === 1 ? 'update is' : 'updates are'} on.${ready ? '' : ' This bot has no API token yet, so nothing can go out.'}</span>`;
  }

  /* ---- event list ---------------------------------------------------- */
  function whenText(r) {
    if (!r.custom) return r.when;
    if (r.schedule_kind === 'daily') return 'Every day';
    if (r.schedule_kind === 'monthly') return 'Day ' + (r.month_day || 1) + ' of the month';
    const list = String(r.weekdays || '').split(',').filter(Boolean).map((d) => (DAYS.find(([v]) => v === d) || [, d])[1]);
    return list.length ? 'Every ' + list.join(', ') : 'Pick a day';
  }
  function paintEvents() {
    $('#bautoEvents').innerHTML = rows.length ? rows.map((r) => `<div class="cm-li clickable${r.enabled ? '' : ' is-off'}${open === r.event_key ? ' on' : ''}" data-ev="${esc(r.event_key)}">${ico(r.icon || 'bell')}
      <div class="cm-li-main"><b>${esc(r.label)}${r.custom ? ' <small style="display:inline;color:var(--muted)">custom</small>' : ''}</b>
        <small><span>${ico('calendar')}${esc(whenText(r))}</span>${r.schedule_kind === 'condition' ? '' : `<span>${ico('clock')}${esc(r.send_time || '—')}</span>`}${Number(r.last_count) ? `<span>${ico('check')}${nf(r.last_count)} last time</span>` : ''}</small></div>
      <div class="cm-li-acts"><label class="cm-switch" title="${r.enabled ? 'On' : 'Off'}" data-stop><input type="checkbox" data-on="${esc(r.event_key)}" ${r.enabled ? 'checked' : ''}><i></i></label></div></div>`).join('')
      : `<p class="cm-empty sm">${ico('bell')}This bot has no app events — press <b>Add update</b> to write one.</p>`;
    $('#bautoEvents').querySelectorAll('[data-ev]').forEach((el) => el.addEventListener('click', (ev) => { if (ev.target.closest('[data-stop]')) return; open = el.dataset.ev; paintAll(); }));
    $('#bautoEvents').querySelectorAll('[data-on]').forEach((c) => c.addEventListener('change', () => {
      const r = rows.find((x) => x.event_key === c.dataset.on); if (!r) return;
      r.enabled = c.checked; touch(); paintEvents(); paintIntro(); preview();
    }));
  }

  /* ---- editor -------------------------------------------------------- */
  function paintEditor() {
    const r = row();
    if (!r) { $('#bautoEditor').innerHTML = ''; return; }
    const sched = r.custom ? `<div class="cm-f"><span>${ico('repeat')}Repeats</span><div id="bautoKind"></div>
        <div id="bautoWhen" style="margin-top:6px"></div></div>` : '';
    $('#bautoEditor').innerHTML = `<div class="cm-card" style="display:grid;gap:10px">
      <div class="cm-card-h" style="margin:0">${ico(r.icon || 'bell')}<b>${esc(r.label)}</b><small>${esc(r.custom ? 'your own update' : r.when)}</small>
        ${r.custom ? `<span class="cm-grow"></span><button type="button" class="cm-ib danger" data-del title="Remove this update">${ico('trash')}</button>` : ''}</div>
      ${r.custom ? `<label class="cm-f"><span>${ico('text')}Name</span><input data-k="label" maxlength="120" value="${esc(r.label)}" placeholder="What this update is for"></label>` : ''}
      ${sched}
      ${r.schedule_kind === 'condition' ? `<p class="cm-hint">${ico('bolt')}<span>Checked when it happens; sent once each time it happens (at most 3 automatic messages per member a day).</span></p>`
        : `<label class="cm-f"><span>${ico('clock')}Send at · Manila</span><input type="time" data-k="send_time" value="${esc(r.send_time || '08:00')}" ${r.fixed_time ? 'disabled' : ''}></label>`}
      <label class="cm-f"><span>${ico('text')}Title</span><input data-k="title" maxlength="160" value="${esc(r.title || '')}" placeholder="What members see in bold"></label>
      <label class="cm-f"><span>${ico('msg')}Message <em>${[...String(r.body || '')].length}/3000</em></span><textarea data-k="body" rows="6" maxlength="3000" placeholder="Write the update. Tokens below are filled per member.">${esc(r.body || '')}</textarea></label>
      <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="silent" ${r.silent ? 'checked' : ''}><i></i></span><span><b>Silent</b><small>Arrives without a sound</small></span></label>
      ${r.schedule_kind === 'condition' ? '' : `<div class="cm-f bauto-aud"><span>${ico('users')}Who receives it</span>
        <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="subscribers" ${r.subscribers !== false ? 'checked' : ''}><i></i></span><span><b>Subscribers</b><small>Everyone who started @${esc(botMeta(bot).username || bot)} · ${nf(reach)} reachable</small></span></label>
        <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="groups" ${r.groups !== false ? 'checked' : ''}><i></i></span><span><b>Groups &amp; channels</b><small>All of them, or only the ones you pick below</small></span></label>
        <div id="bautoGroups"></div></div>`}</div>`;
    $('#bautoEditor').querySelectorAll('[data-k]').forEach((el) => el.addEventListener(el.type === 'checkbox' ? 'change' : 'input', () => {
      r[el.dataset.k] = el.type === 'checkbox' ? el.checked : el.value; touch();
      if (el.dataset.k === 'send_time' || el.dataset.k === 'label') paintEvents();
      if (el.dataset.k === 'groups') paintGroups(r);
      preview();
    }));
    paintGroups(r);
    const del = $('#bautoEditor [data-del]');
    if (del) del.onclick = async () => {
      const ok = await CM.confirm({ tone: 'danger', icon: 'trash', kicker: 'REMOVE', title: 'Remove “' + r.label + '”?', message: 'It stops being sent as soon as you save.', confirmText: 'Remove' });
      if (!ok) return;
      rows = rows.filter((x) => x.event_key !== r.event_key); open = rows.length ? rows[0].event_key : ''; touch(); paintAll();
    };
    if (r.custom) {
      CM.seg($('#bautoKind'), KINDS, r.schedule_kind === 'monthly' ? 'monthly' : r.schedule_kind === 'daily' ? 'daily' : 'weekly', (v) => { r.schedule_kind = v; touch(); paintEditor(); paintEvents(); preview(); });
      paintWhen(r);
    }
  }
  /* Who receives it › groups (2026-11-25): "All" = every group & channel the bot may post to (also ones added later);
     picking chats limits the update to them. */
  const groupIds = (r) => (Array.isArray(r.group_ids) ? r.group_ids : []).map(String);
  function paintGroups(r) {
    const host = $('#bautoGroups'); if (!host) return;
    if (r.groups === false) { host.innerHTML = ''; return; }
    if (!CHATS.length) { host.innerHTML = `<p class="cm-hint">${ico('info')}<span>@${esc(botMeta(bot).username || bot)} is in no group or channel it may post to yet — connect one in <b>Groups &amp; channels</b>.</span></p>`; return; }
    const picked = groupIds(r).filter((id) => CHATS.some((c) => String(c.chat_id) === id));
    host.innerHTML = `<div class="cm-tokens" role="group" aria-label="Groups and channels">
      <button type="button" class="cm-chip${picked.length ? '' : ' on'}" data-g="" aria-pressed="${picked.length ? 'false' : 'true'}">${ico('globe')}All ${CHATS.length}</button>
      ${CHATS.map((c) => `<button type="button" class="cm-chip${picked.includes(String(c.chat_id)) ? ' on' : ''}" data-g="${esc(c.chat_id)}" aria-pressed="${picked.includes(String(c.chat_id)) ? 'true' : 'false'}" title="${esc(c.chat_id)}">${esc(c.title)}</button>`).join('')}</div>`;
    host.querySelectorAll('[data-g]').forEach((b) => b.onclick = () => {
      const id = b.dataset.g;
      if (!id) r.group_ids = [];
      else { const set = new Set(picked); set.has(id) ? set.delete(id) : set.add(id); r.group_ids = [...set]; }
      touch(); paintGroups(r); preview();
    });
  }
  function paintWhen(r) {
    const host = $('#bautoWhen'); if (!host) return;
    if (r.schedule_kind === 'monthly') {
      host.innerHTML = `<label class="cm-f"><span>${ico('calendar')}Day of the month <em>1–28</em></span><input type="number" min="1" max="28" data-md value="${Number(r.month_day) || 1}"></label>`;
      host.querySelector('[data-md]').addEventListener('input', (e) => { r.month_day = Math.max(1, Math.min(28, Number(e.target.value) || 1)); touch(); paintEvents(); preview(); });
      return;
    }
    if (r.schedule_kind === 'daily') { host.innerHTML = ''; return; }
    const picked = String(r.weekdays || '').split(',').filter(Boolean);
    host.innerHTML = `<div class="cm-tokens">${DAYS.map(([v, l]) => `<button type="button" class="cm-chip${picked.includes(v) ? ' on' : ''}" data-d="${v}">${esc(l)}</button>`).join('')}</div>`;
    host.querySelectorAll('[data-d]').forEach((b) => b.onclick = () => {
      const set = new Set(String(r.weekdays || '').split(',').filter(Boolean));
      set.has(b.dataset.d) ? set.delete(b.dataset.d) : set.add(b.dataset.d);
      r.weekdays = [...set].sort().join(','); touch(); paintWhen(r); paintEvents(); preview();
    });
  }

  /* ---- media: up to five images / videos per update (one album) — 2026-11-15 ---- */
  // Files upload as soon as they are picked, so each update's list always holds saved https:// addresses.
  const MEDIA_MAX = 5;
  const mediaOf = (r) => (Array.isArray(r.media) ? r.media : (r.image_url ? [{ url: r.image_url, kind: 'image' }] : []))
    .filter((m) => m && m.url).slice(0, MEDIA_MAX);
  let picker = null, uploading = false;
  // Our own uploads are shown from this server (the saved address names the public site, which a local copy lacks).
  // A live ranking picture ("live:rank:<app>", 2026-11-29) shows as its stand-in card (CM.media).
  const view = (u) => CM.liveApp(u) ? CM.media(u) : /^https?:\/\/[^/]+\/uploads\//i.test(String(u || '')) ? CM.media(String(u).replace(/^https?:\/\/[^/]+\//i, '')) : String(u || '');
  function paintImage() {
    const r = row(); if (!r) { $('#bautoImg').innerHTML = ''; picker = null; return; }
    r.media = mediaOf(r);
    if (r.images) { picker = null; paintPictures(r); return; }
    picker = CM.mediaPicker($('#bautoImg'), { max: MEDIA_MAX, saved: r.media.map((m) => ({ url: view(m.url), kind: m.kind, path: m.url })),
      accept: 'image/jpeg,image/png,image/gif,image/webp,video/mp4,video/quicktime', imageMb: 10, videoMb: 45, live: true, onChange: () => mediaChanged(r) });
  }
  /* The Sunday ranking pictures (2026-11-29): drawn by the server when the update goes out — Pald Earn (Global), Learnify,
     Hearnify — and kept here; "Make pictures now" draws this week's at once to check them. */
  // Always the three apps in sending order; one that could not be drawn says so (2026-11-29: Hearnify was missing).
  const PIC_APPS = [['paldearn', 'Pald Earn (Global)'], ['learnify', 'Learnify'], ['hearnify', 'Hearnify']];
  let PIC_ERR = '';
  function paintPictures(r) {
    const list = mediaOf(r), eng = PICTURES, byApp = {};
    list.forEach((m) => { const a = (/rank-([a-z]+)-/.exec(String(m.url)) || [])[1]; if (a && !byApp[a]) byApp[a] = m; });
    $('#bautoImg').innerHTML = `<div class="cm-card bauto-pics">
      <div class="cm-card-h" style="margin:0">${ico('image')}<b>Pictures · made automatically</b><small>Pald Earn (Global) · Learnify · Hearnify</small></div>
      ${eng && !eng.ok ? `<div class="cm-alert bad">${ico('alert')}<span>${esc(eng.why)}</span></div>` : ''}
      ${PIC_ERR ? `<div class="cm-alert bad">${ico('alert')}<span>${esc(PIC_ERR)}</span></div>` : ''}
      <p class="cm-hint">${ico('info')}<span>Each picture is that app's ranking page in 4:3 — top 3 on the podium and places 4–30 with photo, masked name, score and prize. They are drawn again, from the rankings at that moment, every time this update is sent; these are the latest ones made.</span></p>
      <div class="bauto-pgrid">${PIC_APPS.map(([a, label]) => byApp[a]
          ? `<figure><a href="${esc(view(byApp[a].url))}" target="_blank" rel="noopener" title="Open the ${esc(label)} picture"><img src="${esc(view(byApp[a].url))}" alt="${esc(label)} ranking picture" loading="lazy"></a><figcaption>${esc(label)}</figcaption></figure>`
          : `<figure><div class="bauto-pmiss">${ico('image')}<b>${esc(label)}</b><small>${list.length ? 'Not made — see the reason above' : 'Not made yet'}</small></div><figcaption>${esc(label)}</figcaption></figure>`).join('')}</div>
      <button type="button" class="cm-btn" id="bautoPics">${ico('sync')}<span>Make pictures now</span></button></div>`;
    $('#bautoPics').onclick = () => makePictures(r);
  }
  async function makePictures(r) {
    if (dirty()) { CM.status($('#bautoMsg'), 'error', 'Save your changes first — then make the pictures.'); return; }
    const out = await CM.run({ trigger: $('#bautoPics'), label: 'Making pictures', done: 'Pictures made', fail: 'Not made',
      task: () => CM.must(API, { action: 'pictures', bot, event_key: r.event_key, csrf_token: CSRF }, { timeout: 150000, csrf: CSRF }) });
    if (!out.ok) { PIC_ERR = out.error ? out.error.message : ''; paintPictures(r); if (out.error) CM.status($('#bautoMsg'), 'error', out.error.message); return; }
    PIC_ERR = String(out.result.pictures_error || '');
    apply(out.result); CM.status($('#bautoMsg'), PIC_ERR ? 'error' : 'ok', out.result.message || 'Pictures made.');
  }
  async function mediaChanged(r) {
    if (!picker || row() !== r) return;
    const kept = picker.saved().filter((m) => m.path).map((m) => ({ url: m.path, kind: m.kind === 'video' ? 'video' : 'image' }));
    const list = picker.files();
    r.media = kept; r.image_url = kept[0]?.url || ''; touch(); preview();
    if (!list.length || uploading) return;
    uploading = true; $('#bautoSave').disabled = true;
    try {
      const up = [];
      for (let i = 0; i < list.length; i++) {
        CM.status($('#bautoMsg'), '', list.length > 1 ? `Uploading ${i + 1} of ${list.length}…` : 'Uploading…');
        const fd = new FormData();
        fd.append('action', 'upload_media'); fd.append('bot', bot); fd.append('csrf_token', CSRF); fd.append('media', list[i]);
        const res = await CM.must(API, fd, { timeout: 120000, csrf: CSRF });
        up.push({ url: res.url, kind: res.kind === 'video' ? 'video' : 'image' });
      }
      r.media = [...kept, ...up].slice(0, MEDIA_MAX); r.image_url = r.media[0]?.url || '';
      CM.status($('#bautoMsg'), 'ok', (up.length > 1 ? up.length + ' files' : 'File') + ' added — Save to keep ' + (up.length > 1 ? 'them.' : 'it.'));
    } catch (e) { CM.status($('#bautoMsg'), 'error', e.message); }
    finally { uploading = false; $('#bautoSave').disabled = false; if (row() === r) paintImage(); preview(); }
  }

  /* ---- buttons (one set per update) ----------------------------------- */
  function paintButtons() {
    const r = row(); if (!r) { $('#bautoButtons').innerHTML = ''; return; }
    // Open app · Share · Link (2026-11-14): Open app and Share become each person's own button when the update is sent.
    btns = CM.buttons($('#bautoButtons'), {
      types: ['open_app', 'tutorial', 'ranking', 'share_invite', 'link'], max: 8, columns: Number(r.button_columns) || 1,
      value: (r.buttons || []).map((b) => ({ type: b.type || 'link', text: b.text, url: b.url || '', target_app: b.target_app || '' })),
      bots: () => (typeof BOTS !== 'undefined' ? BOTS : []).filter((b) => b.slug !== bot).map((b) => ({ slug: b.slug, label: b.label })),
      self: () => (typeof BOTS !== 'undefined' ? BOTS : []).find((b) => b.slug === bot) || { slug: bot },
      onChange: () => { const cur = row(); if (!cur) return; cur.buttons = btns.get(); cur.button_columns = btns.columns(); touch(); preview(); },
    });
  }

  /* ---- tokens --------------------------------------------------------- */
  const TOKEN_ICON = { '{username}': 'user', '{app}': 'cube', '{date}': 'calendar', '{week}': 'calendar', '{days_left}': 'clock', '{season}': 'list', '{rewards}': 'trophy', '{prizes}': 'trophy', '{prize1}': 'trophy', '{prize2}': 'trophy', '{prize3}': 'trophy', '{rank}': 'trophy', '{minutes}': 'clock', '{participants}': 'users', '{score}': 'bolt', '{routes}': 'globe', '{period}': 'calendar', '{top3}': 'trophy', '{final_line}': 'user' };
  function paintTokens() {
    $('#bautoTokens').innerHTML = Object.entries(tokens).map(([t, hint]) => `<button type="button" class="cm-chip" data-t="${esc(t)}" title="${esc(hint)}">${ico(TOKEN_ICON[t] || 'text')}${esc(t)}</button>`).join('');
    $('#bautoTokens').querySelectorAll('[data-t]').forEach((b) => b.onclick = () => {
      const el = $('#bautoEditor textarea'), r = row(); if (!el || !r) return;
      const a = el.selectionStart ?? el.value.length, z = el.selectionEnd ?? a;
      el.value = el.value.slice(0, a) + b.dataset.t + el.value.slice(z);
      el.focus(); el.selectionStart = el.selectionEnd = a + b.dataset.t.length;
      el.dispatchEvent(new Event('input'));
    });
  }

  /* ---- preview -------------------------------------------------------- */
  function audienceText(r) {
    if (r.schedule_kind === 'condition') return nf(reach) + ' people';
    const parts = [];
    if (r.subscribers !== false) parts.push(nf(reach) + ' people');
    if (r.groups !== false) {
      const n = groupIds(r).filter((id) => CHATS.some((c) => String(c.chat_id) === id)).length || CHATS.length;
      if (n) parts.push(n + (n === 1 ? ' group/channel' : ' groups/channels'));
    }
    return parts.join(' + ') || 'nobody — choose who receives it';
  }
  function preview() {
    const r = row(), b = botMeta(bot);
    if (!r) { $('#bautoPreview').innerHTML = ''; return; }
    const list = mediaOf(r), first = list[0];
    const launch = b.launch_buttons || [];
    const buttons = (r.buttons || []).filter((x) => !launch.some((l) => l.text === String(x.text || '').trim() || l.url === x.url));
    CM.preview($('#bautoPreview'), { slug: bot, label: b.label || 'Bot', username: b.username, context: 'private · automatic',
      title: '🔔 ' + fill(r.title), body: fill(r.body), media: first ? { src: view(first.url), kind: first.kind } : null, mediaCount: list.length,
      buttons: buttons.map((x) => ({ ...x, type: x.type || 'link' })), columns: Number(r.button_columns) || 1,
      navigationButtons: launch,
      note: r.enabled ? (r.schedule_kind === 'condition' ? whenText(r) : whenText(r) + ' · ' + (r.send_time || '')) + ' → ' + audienceText(r) : 'Off — this update is not sent',
      noteIcon: r.enabled ? 'clock' : 'eyeoff' });
    $('#bautoTest').disabled = $('#bautoNow').disabled = !ready;
  }

  /* ---- save ----------------------------------------------------------- */
  function collect() {
    return rows.map((r) => ({
      event_key: r.event_key, label: r.label, schedule_kind: r.schedule_kind,
      weekdays: String(r.weekdays || '').split(',').filter(Boolean), month_day: Number(r.month_day) || 1,
      send_time: r.send_time || '08:00', title: r.title || '', body: r.body || '',
      media: mediaOf(r), image_url: mediaOf(r)[0]?.url || '',
      buttons: r.buttons || [], button_columns: Number(r.button_columns) || 1,
      silent: !!r.silent, groups: r.groups !== false, enabled: !!r.enabled,
      subscribers: r.subscribers !== false, group_ids: r.groups !== false ? groupIds(r) : [],
    }));
  }
  function validate() {
    for (const r of rows) {
      if (r.enabled && !String(r.title || '').trim()) return [r, 'Give “' + r.label + '” a title before switching it on.'];
      if (r.enabled && r.schedule_kind !== 'condition' && r.subscribers === false && r.groups === false) return [r, '“' + r.label + '” has nobody to receive it — switch on Subscribers or Groups & channels.'];
      if (r.schedule_kind !== 'condition' && !/^([01]\d|2[0-3]):[0-5]\d$/.test(r.send_time || '')) return [r, '“' + r.label + '” needs a send time.'];
      if (r.custom && r.schedule_kind === 'weekly' && !String(r.weekdays || '').split(',').filter(Boolean).length) return [r, '“' + r.label + '” needs at least one weekday.'];
      for (const b of r.buttons || []) {
        if (!String(b.text || '').trim()) return [r, 'A button on “' + r.label + '” has no label.'];
        // Only a Link carries an address; Open app and Share become each person's own button when the update is sent.
        if ((b.type || 'link') === 'link' && !/^https:\/\/\S+$/i.test(String(b.url || '').trim())) return [r, 'A link button on “' + r.label + '” needs an https:// address.'];
      }
    }
    return null;
  }
  async function save() {
    if (uploading) { CM.status($('#bautoMsg'), 'warn', 'Wait for the upload to finish, then save.'); return; }
    const bad = validate();
    if (bad) { open = bad[0].event_key; paintAll(); CM.status($('#bautoMsg'), 'error', bad[1]); return; }
    const fd = new FormData();
    fd.append('action', 'save'); fd.append('bot', bot); fd.append('csrf_token', CSRF);
    fd.append('events', JSON.stringify(collect()));   // each update's media list (up to five, already uploaded)
    const out = await CM.run({ trigger: $('#bautoSave'), label: 'Saving', done: 'Automatic updates saved', fail: 'Not saved', task: () => CM.must(API, fd, { timeout: 90000, csrf: CSRF }) });
    if (!out.ok) { if (out.error) CM.status($('#bautoMsg'), 'error', out.error.message); return; }
    apply(out.result); CM.status($('#bautoMsg'), 'ok', 'Saved.'); paintTile();
  }

  /* ---- send now / test ------------------------------------------------ */
  async function fire(action, trigger) {
    const r = row(); if (!r) return;
    if (dirty()) { CM.status($('#bautoMsg'), 'error', 'Save your changes first — a send uses the saved version.'); return; }
    let telegramId = 0;
    if (action === 'test') {
      let saved = ''; try { saved = localStorage.getItem('waizAutoTestId') || ''; } catch (e) {}
      const asked = await (window.WaizUX ? WaizUX.prompt({ icon: 'send', kicker: 'TEST', title: 'Send this update to one person', message: 'Their numeric Telegram id. Nobody else receives it.', confirmText: 'Send test',
        field: { type: 'text', label: 'Telegram id', value: saved, placeholder: '123456789', maxlength: 20, inputmode: 'numeric' } }) : Promise.resolve(window.prompt('Telegram id')));
      telegramId = Number(String(asked || '').trim());
      if (!telegramId) return;
      try { localStorage.setItem('waizAutoTestId', String(telegramId)); } catch (e) {}
    } else {
      const ok = await CM.confirm({ tone: 'warn', icon: 'megaphone', kicker: 'SEND NOW', title: 'Send “' + r.label + '” now?',
        message: 'It goes out immediately, on top of its normal schedule, to the audience chosen under Who receives it (subscribers get at most 3 automatic messages a day). Use Send test to see it on your own phone. Telegram messages cannot be recalled.', confirmText: 'Send now', cancelText: 'Cancel',
        facts: [['Bot', '@' + (botMeta(bot).username || bot)], ['Update', r.label], ['Audience', audienceText(r)]] });
      if (!ok) return;
    }
    const out = await CM.run({ trigger, label: action === 'test' ? 'Sending test' : 'Sending', done: action === 'test' ? 'Test sent' : 'On its way', fail: 'Not sent',
      task: () => CM.must(API, { action, bot, event_key: r.event_key, telegram_id: telegramId, csrf_token: CSRF }, { timeout: 120000, csrf: CSRF }) });
    if (!out.ok) { if (out.error) CM.status($('#bautoMsg'), 'error', out.error.message); return; }
    apply(out.result); CM.status($('#bautoMsg'), 'ok', out.result.message || 'Sent.');
  }
  $('#bautoTest').onclick = () => fire('test', $('#bautoTest'));
  $('#bautoNow').onclick = () => fire('run', $('#bautoNow'));

  /* ---- add a custom update -------------------------------------------- */
  $('#bautoAdd').onclick = () => {
    let n = 1, key;
    do { key = 'custom_' + n++; } while (rows.some((r) => r.event_key === key));
    rows.push({ event_key: key, label: 'New update', icon: 'bell', custom: true, schedule_kind: 'weekly', weekdays: '1', month_day: 1,
      when: 'Every Mon', send_time: '09:00', title: '', body: '', image_url: '', media: [], buttons: [], button_columns: 1, silent: false, groups: true, subscribers: false, group_ids: [], enabled: false, last_count: 0 });
    open = key; touch(); paintAll();
    setTimeout(() => $('#bautoEditor [data-k="label"]')?.select(), 30);
  };

  /* ---- tile + open ----------------------------------------------------- */
  function paintTile() {
    const pill = document.querySelector('#botAutoCard em'); if (!pill) return;
    const on = rows.filter((r) => r.enabled).length;
    pill.textContent = on ? on + ' on' : 'Setup';
    pill.className = on ? 'ok' : '';
  }
  $('#bautoReload').onclick = () => load(bot, false);
  $('#bautoSave').onclick = save;
  const card = document.getElementById('botAutoCard');
  if (card) card.onclick = () => { modal.open(); if (!loaded) load(''); else { paintBots(); paintAll(); } };
})();
</script>

<?php
/**
 * Announcements › Telegram posts — posts to verified groups and channels.
 *
 * Rebuilt 2026-09-22 in the Commands design language: KPI strip, tiles and one
 * modal per job. The composer, the destination manager and the schedule list
 * are shared partials (tg-composer / tg-destinations / tg-schedules) also used
 * by the Scheduled and Groups & channels tabs.
 * Backend: api/announcements.php, api/destinations.php.
 */
require_once dirname(__DIR__) . '/services/AnnouncementManagementService.php';
$ann = ['destinations' => [], 'schedules' => [], 'scheduler' => []];
try { $ann = AnnouncementManagementService::snapshot(); } catch (Throwable $e) { error_log('Telegram posts page: ' . $e->getMessage()); }
$tgRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
?>
<?php require dirname(__DIR__) . '/partials/announcement-tabs.php'; ?>
<div class="cm-page" id="tgPage">
  <div class="cm-kpis" id="tgKpis"></div>
  <div class="cm-tiles">
    <button type="button" class="cm-tile" id="tgNew" data-i="send"><span><b>New post</b><small>Text · media · buttons · now or later</small></span><em>Compose</em></button>
    <button type="button" class="cm-tile" id="tgDestCard" data-i="channel"><span><b>Destinations</b><small>Verify groups & channels, switches</small></span><em id="tgDestPill">—</em></button>
    <button type="button" class="cm-tile" id="tgSchedCard" data-i="calendar"><span><b>Scheduled</b><small>Edit, cancel or delete posts</small></span><em id="tgSchedPill">—</em></button>
    <button type="button" class="cm-tile" id="tgSyncCard" data-i="sync"><span><b>Sync & scheduler</b><small>Webhook repair · run a pass now</small></span><em id="tgSyncPill">—</em></button>
    <button type="button" class="cm-tile" id="tgPollCard" data-i="grid"><span><b>Polls & quizzes</b><small>Telegram's own vote · live results</small></span><em id="tgPollPill">Ask</em></button>
    <button type="button" class="cm-tile" id="tgRcptCard" data-i="receipt"><span><b>Payout receipts</b><small>Proof of approved cash-outs</small></span><em>Setup</em></button>
  </div>
  <section class="cm-panel"><div class="cm-panel-h" data-i="clock"><b>Recent posts</b><small id="tgRecentNote"></small><span class="cm-grow"></span><button type="button" class="cm-btn ghost" id="tgAllPosts">All</button></div>
    <div class="cm-panel-b"><div class="cm-lis" id="tgRecent"></div></div></section>
</div>

<?php require dirname(__DIR__) . '/partials/tg-composer.php'; ?>
<?php require dirname(__DIR__) . '/partials/tg-destinations.php'; ?>
<?php require dirname(__DIR__) . '/partials/tg-group-tools.php'; ?>
<?php require dirname(__DIR__) . '/partials/tg-schedules.php'; ?>
<?php require dirname(__DIR__) . '/partials/tg-post-actions.php'; ?>
<?php require dirname(__DIR__) . '/partials/tg-polls.php'; ?>

<div class="dash-modal cm-modal" id="tgDestModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="tgDestHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>VERIFIED CHATS</span><h3 id="tgDestHead">Destinations</h3></div><button type="button" class="cm-ib" data-cm-dismiss data-x aria-label="Close"></button></header>
  <div class="cm-body" id="tgDestBody"></div></section></div>

<div class="dash-modal cm-modal" id="tgSchedModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="tgSchedHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>DELIVERY CALENDAR</span><h3 id="tgSchedHead">Scheduled posts</h3></div><button type="button" class="cm-ib" data-cm-dismiss data-x aria-label="Close"></button></header>
  <div class="cm-body" id="tgSchedBody"></div></section></div>

<div class="dash-modal cm-modal" id="tgSyncModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog sm" role="dialog" aria-modal="true" aria-labelledby="tgSyncHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>CONNECTION</span><h3 id="tgSyncHead">Sync & scheduler</h3></div><button type="button" class="cm-ib" data-cm-dismiss data-x aria-label="Close"></button></header>
  <div class="cm-body"><div class="cm-stack">
    <div class="cm-f"><span data-i="send">Bot</span><div class="cm-botpick" id="tgSyncBots"></div></div>
    <div class="cm-card-f" style="justify-content:flex-start;margin:0"><button type="button" class="cm-btn primary" id="tgSyncBtn" data-bi="sync"><span>Repair webhook</span></button><button type="button" class="cm-btn" id="tgRunBtn" data-bi="bolt"><span>Run scheduler now</span></button></div>
    <div class="cm-kv" id="tgSyncOut"></div>
    <p class="cm-hint" data-i="info"><span>Repair reinstalls the bot’s webhook and command menu. Run scheduler publishes any post whose time has passed without waiting for cron.</span></p>
  </div></div></section></div>

<div class="dash-modal cm-modal" id="tgRcptModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="tgRcptHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>APPROVAL AUTOMATION</span><h3 id="tgRcptHead">Payout receipts</h3></div><button type="button" class="cm-ib" data-cm-dismiss data-x aria-label="Close"></button></header>
  <div class="cm-body"><div class="cm-stack" id="tgRcptBody"><div class="cm-skel"><i></i><i></i></div></div></div>
  <footer class="cm-foot"><span class="cm-msg" id="tgRcptMsg"></span><button type="button" class="cm-btn ghost" data-cm-dismiss>Cancel</button><button type="button" class="cm-btn primary" id="tgRcptSave" data-bi="check"><span>Save</span></button></footer>
</section></div>

<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('announcements.php')) ?>;
  let DATA = <?= json_encode(['destinations' => $ann['destinations'] ?? [], 'schedules' => $ann['schedules'] ?? [], 'scheduler' => $ann['scheduler'] ?? [], 'bots' => $ann['bots'] ?? []], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  const { esc, ico, nf } = CM;
  const $ = (s) => document.querySelector(s);
  document.querySelectorAll('#tgPage [data-i], #tgSyncModal [data-i]').forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.i)));
  document.querySelectorAll('[data-bi]').forEach((el) => el.insertAdjacentHTML('afterbegin', ico(el.dataset.bi)));
  document.querySelectorAll('#tgDestModal [data-x], #tgSchedModal [data-x], #tgSyncModal [data-x], #tgRcptModal [data-x]').forEach((el) => el.innerHTML = ico('x'));
  const post = (action, fields = {}) => { const fd = new FormData(); fd.append('action', action); fd.append('csrf_token', CSRF); Object.entries(fields).forEach(([k, v]) => Array.isArray(v) ? v.forEach((x) => fd.append(k + '[]', x)) : fd.append(k, v)); return CM.must(API, fd, { timeout: 60000 }); };
  const ready = (d) => Number(d.active) === 1 && Number(d.can_post) === 1;
  const botMeta = (slug) => (DATA.bots || []).find((b) => b.slug === slug) || { slug, label: slug, username: slug };
  async function reload() {
    try { const r = await fetch(API, { credentials: 'same-origin' }); const j = await r.json(); if (j && j.success) DATA = j.data; } catch (_) {}
    paint();
  }
  function paint() {
    const S = DATA.schedules || [], h = DATA.scheduler || {};
    const pending = S.filter((r) => ['scheduled', 'sending', 'draft'].includes(String(r.status))).length;
    const failed = S.filter((r) => r.status === 'failed').length, sent = S.filter((r) => r.status === 'sent').length;
    const dests = (DATA.destinations || []).filter(ready).length;
    $('#tgKpis').innerHTML = [
      ['channel', dests, 'verified destinations', dests ? 'ok' : 'warn'], ['calendar', pending, 'pending posts', ''],
      ['check', sent, 'published', sent ? 'ok' : ''], ['alert', failed, 'need attention', failed ? 'bad' : 'ok'],
      ['clock', h.healthy ? 'Online' : 'Stale', 'scheduler', h.healthy ? 'ok' : 'warn'],
    ].map(([i, n, l, c]) => `<div class="cm-kpi ${c}">${ico(i)}<span><b>${esc(String(n))}</b><small>${esc(l)}</small></span></div>`).join('');
    $('#tgDestPill').textContent = dests + ' ready'; $('#tgDestPill').className = dests ? 'ok' : 'warn';
    $('#tgSchedPill').textContent = pending + ' pending'; $('#tgSchedPill').className = failed ? 'bad' : '';
    $('#tgSyncPill').textContent = h.healthy ? 'Online' : 'Stale'; $('#tgSyncPill').className = h.healthy ? 'ok' : 'warn';
    const recent = S.filter((r) => ['sent', 'failed', 'sending'].includes(String(r.status))).slice(0, 5);
    $('#tgRecentNote').textContent = S.length ? S.length + ' posts' : '';
    const ST = { sent: ['ok', 'check', 'Published'], failed: ['bad', 'alert', 'Failed'], sending: ['info', 'send', 'Sending'] };
    $('#tgRecent').innerHTML = recent.length ? recent.map((r) => { const s = ST[r.status], b = botMeta(String(r.bot || 'learnify')); return `<div class="cm-li">${CM.logo(b.slug, b.label, 'sm')}<div class="cm-li-main"><b>${esc(r.title || 'Post')}</b><small><span>${ico('channel')}${(r.target_ids || []).length}</span><span>${esc(CM.when(r.last_sent_at || r.updated_at || r.scheduled_at))}</span><span>@${esc(b.username)}</span></small></div><div class="cm-li-acts"><span class="cm-pill ${s[0]}">${ico(s[1])}${s[2]}</span></div>${r.error_text ? `<span class="cm-li-err">${esc(r.error_text)}</span>` : ''}</div>`; }).join('') : `<p class="cm-empty sm">${ico('send')}No posts yet — press New post.</p>`;
    CM.bindLogos($('#tgRecent'));
  }
  document.addEventListener('tgc:saved', reload);
  $('#tgNew').onclick = () => TGC.open();

  const destModal = CM.modal($('#tgDestModal'), { onClose: reload });
  $('#tgDestCard').onclick = () => { destModal.open(); TGD.mount($('#tgDestBody')); };
  const schedModal = CM.modal($('#tgSchedModal'), { onClose: reload });
  const openSched = () => { schedModal.open(); TGS.mount($('#tgSchedBody'), { filter: 'pending', onLoad: (d) => { DATA = d; paint(); } }); };
  $('#tgSchedCard').onclick = openSched; $('#tgAllPosts').onclick = () => { schedModal.open(); TGS.mount($('#tgSchedBody'), { filter: 'all', onLoad: (d) => { DATA = d; paint(); } }); };

  /* sync & scheduler */
  const syncModal = CM.modal($('#tgSyncModal'));
  let syncBot = '';
  function paintSyncBots() {
    const bots = DATA.bots || [];
    if (!syncBot) syncBot = (bots.find((b) => b.ready) || bots[0] || {}).slug || '';
    $('#tgSyncBots').innerHTML = bots.map((b) => `<button type="button" data-bot="${esc(b.slug)}" class="${b.slug === syncBot ? 'on' : ''}" ${b.ready ? '' : 'disabled'}>${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>@${esc(b.username)}</small></span></button>`).join('');
    CM.bindLogos($('#tgSyncBots'));
    $('#tgSyncBots').querySelectorAll('[data-bot]').forEach((b) => b.onclick = () => { syncBot = b.dataset.bot; paintSyncBots(); });
  }
  $('#tgSyncCard').onclick = () => { paintSyncBots(); $('#tgSyncOut').innerHTML = ''; syncModal.open(); };
  $('#tgSyncBtn').onclick = async (e) => {
    const out = await CM.run({ trigger: e.currentTarget, label: 'Repairing', done: 'Connected', fail: 'Telegram refused', task: () => post('bot_sync', { bot: syncBot }) });
    if (out.ok) { const j = out.result; $('#tgSyncOut').innerHTML = [['Webhook', j.webhook || '—'], ['Waiting updates', nf(j.pending)], ['Menu', (j.commands || []).length + ' commands'], ['Last error', j.last_error || 'none']].map(([k, v]) => `<div><small>${esc(k)}</small><b style="font-size:11.5px">${esc(String(v))}</b></div>`).join(''); }
  };
  $('#tgRunBtn').onclick = async (e) => { const out = await CM.run({ trigger: e.currentTarget, label: 'Running', done: 'Scheduler pass done', fail: 'Scheduler failed', task: () => post('scheduler_run') }); if (out.ok) reload(); };

  /* payout receipts */
  const rcptModal = CM.modal($('#tgRcptModal'), { onSave: () => $('#tgRcptSave').click() });
  let R = null;
  async function openReceipts() {
    rcptModal.open(); $('#tgRcptBody').innerHTML = '<div class="cm-skel"><i></i><i></i></div>'; CM.status($('#tgRcptMsg'), '', '');
    try { R = (await post('redeem_receipt_get')).settings; } catch (e) { $('#tgRcptBody').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; return; }
    R.targets = new Set((R.target_ids || []).map(String));
    paintReceipts(); rcptModal.dirty = false;
  }
  function paintReceipts() {
    const bots = DATA.bots || [], rows = (DATA.destinations || []).filter((d) => d.bot === R.bot && ready(d));
    $('#tgRcptBody').innerHTML = `<p class="cm-intro">${ico('info')}<span>When an admin approves a cash-out in any app, its bot sends the receipt once — never to the broadcast list. Group receipts mask the member.</span></p>
      <div class="cm-f"><span>${ico('send')}Sending bot</span><div class="cm-botpick">${bots.map((b) => `<button type="button" data-bot="${esc(b.slug)}" class="${b.slug === R.bot ? 'on' : ''}" ${b.ready ? '' : 'disabled'}>${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>@${esc(b.username)}</small></span></button>`).join('')}</div></div>
      <div class="cm-sw-grid">
        <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="group_enabled" ${R.group_enabled ? 'checked' : ''}><i></i></span><span><b>Post to groups & channels</b><small>Public proof · member masked</small></span></label>
        <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="user_enabled" ${R.user_enabled ? 'checked' : ''}><i></i></span><span><b>Tell the member privately</b><small>If they started this bot</small></span></label>
        <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="decline_enabled" ${R.decline_enabled ? 'checked' : ''}><i></i></span><span><b>Private decline notice</b><small>Declines are never public</small></span></label></div>
      <div class="cm-f"><span>${ico('channel')}Receipt destinations <em>${R.targets.size} selected</em></span><div class="cm-picks">${rows.length ? rows.map((d) => { const id = String(d.chat_id), on = R.targets.has(id); return `<label class="cm-pick${on ? ' on' : ''}"><input type="checkbox" data-t="${esc(id)}" ${on ? 'checked' : ''}>${ico(String(d.chat_type) === 'channel' ? 'channel' : 'users')}<span><b>${esc(d.title || id)}</b><small>${esc(d.chat_type || 'chat')} · ${nf(d.member_count)} members</small></span><span class="cm-pill ok">Ready</span></label>`; }).join('') : `<p class="cm-empty sm">${ico('channel')}No verified destination for this bot.</p>`}</div></div>`;
    CM.bindLogos($('#tgRcptBody'));
    $('#tgRcptBody').querySelectorAll('[data-bot]').forEach((b) => b.onclick = () => { R.bot = b.dataset.bot; R.targets = new Set(); rcptModal.dirty = true; paintReceipts(); });
    $('#tgRcptBody').querySelectorAll('[data-k]').forEach((c) => c.onchange = () => { R[c.dataset.k] = c.checked; rcptModal.dirty = true; });
    $('#tgRcptBody').querySelectorAll('[data-t]').forEach((c) => c.onchange = () => { c.checked ? R.targets.add(c.dataset.t) : R.targets.delete(c.dataset.t); rcptModal.dirty = true; paintReceipts(); });
  }
  $('#tgRcptSave').onclick = async (e) => {
    if (!R) return;
    if (!R.group_enabled && !R.user_enabled && !R.decline_enabled) { CM.status($('#tgRcptMsg'), 'error', 'Turn on at least one receipt.'); return; }
    if (R.group_enabled && !R.targets.size) { CM.status($('#tgRcptMsg'), 'error', 'Pick at least one destination, or turn off group receipts.'); return; }
    const out = await CM.run({ trigger: e.currentTarget, label: 'Saving', done: 'Receipts saved', fail: 'Not saved', task: () => post('redeem_receipt_save', { bot: R.bot, group_enabled: R.group_enabled ? 1 : 0, user_enabled: R.user_enabled ? 1 : 0, decline_enabled: R.decline_enabled ? 1 : 0, target_ids: [...R.targets] }) });
    if (out.ok) { rcptModal.dirty = false; CM.status($('#tgRcptMsg'), 'ok', out.result.message || 'Saved.'); const pill = $('#tgRcptCard em'); if (pill) { pill.textContent = 'On'; pill.className = 'ok'; } }
    else if (out.error) CM.status($('#tgRcptMsg'), 'error', out.error.message);
  };
  $('#tgRcptCard').onclick = openReceipts;
  // Telegram's native vote (tg-polls.php): the bot asks, Telegram counts.
  $('#tgPollCard').onclick = () => window.TGQ && TGQ.open({ reload: true });
  paint();
})();
</script>

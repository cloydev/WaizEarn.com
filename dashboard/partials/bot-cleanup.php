<?php
/**
 * Bot Broadcast › Chat cleanup (owner, 2026-11-29): for every bot, "a button delete all message of bot in subscriber like all
 * bot sended message like auto update, the user commands and bot replies to user will delete all, then a button which when
 * admin click it send our bots a message from commands /start".
 *
 * One window, a bot picker and two jobs: Delete all messages (the bot's messages and what people sent it, in every private
 * chat — Telegram allows it for messages less than 48 hours old) and Send the /start message (the bot's /start card to every
 * subscriber). Progress is live while the window is open; the minute scheduler finishes a job when it is closed.
 * Backend: api/bot-cleanup.php → shared/bot-dm-tools.php.
 */
?>
<div class="dash-modal cm-modal" id="botCleanModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="bcleanHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>PRIVATE CHATS · EVERY BOT</span><h3 id="bcleanHead">Chat cleanup</h3></div>
    <button type="button" class="cm-ib" id="bcleanReload" aria-label="Reload"></button>
    <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="bcleanX"></button></header>
  <div class="cm-body"><div class="bclean-body">
    <div class="cm-f"><span id="bcleanBotsH">Bot</span><div class="cm-botpick" id="bcleanBots"></div></div>
    <div class="bclean-grid" id="bcleanCards"><div class="cm-skel"><i></i><i></i></div></div>
    <p class="cm-hint" id="bcleanHint"></p>
  </div></div>
  <footer class="cm-foot"><span class="cm-msg" id="bcleanMsg" role="status"></span>
    <button type="button" class="cm-btn ghost" data-cm-dismiss>Close</button></footer>
</section></div>
<style>
#botCleanModal .bclean-body{display:grid;gap:14px;padding:4px 2px}
#botCleanModal .bclean-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
#botCleanModal .bclean-card{display:grid;gap:12px;align-content:start;padding:18px;border-radius:18px;border:1px solid var(--line,rgba(127,127,127,.22));background:var(--card,rgba(127,127,127,.06))}
#botCleanModal .bclean-card.danger{border-color:rgba(239,68,68,.35)}
#botCleanModal .bclean-h{display:flex;align-items:center;gap:12px}
#botCleanModal .bclean-ic{flex:0 0 auto;display:grid;place-items:center;width:44px;height:44px;border-radius:14px;background:rgba(99,102,241,.14);color:#6366f1}
#botCleanModal .danger .bclean-ic{background:rgba(239,68,68,.14);color:#ef4444}
#botCleanModal .bclean-ic svg{width:22px;height:22px}
#botCleanModal .bclean-h b{display:block;font-size:16px}
#botCleanModal .bclean-h small{display:block;color:var(--muted,#8a8fa3);font-size:12.5px;line-height:1.35;margin-top:2px}
#botCleanModal .bclean-facts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px}
#botCleanModal .bclean-facts span{padding:10px;border-radius:12px;background:rgba(127,127,127,.08);display:grid;gap:2px;min-width:0}
#botCleanModal .bclean-facts b{font-size:18px;font-variant-numeric:tabular-nums}
#botCleanModal .bclean-facts small{color:var(--muted,#8a8fa3);font-size:11.5px;line-height:1.3}
#botCleanModal .bclean-bar{height:8px;border-radius:99px;background:rgba(127,127,127,.18);overflow:hidden}
#botCleanModal .bclean-bar i{display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,#6366f1,#22c55e);transition:width .4s}
#botCleanModal .danger .bclean-bar i{background:linear-gradient(90deg,#f97316,#ef4444)}
#botCleanModal .bclean-run{display:grid;gap:6px;font-size:13px}
#botCleanModal .bclean-run em{font-style:normal;color:var(--muted,#8a8fa3)}
#botCleanModal .bclean-card .cm-btn{justify-self:start}
#botCleanModal .bclean-quote{padding:10px 12px;border-radius:12px;border-left:3px solid #6366f1;background:rgba(99,102,241,.08);font-size:13px;line-height:1.45}
#botCleanModal .bclean-quote b{display:block}
@media (max-width:760px){#botCleanModal .bclean-grid{grid-template-columns:1fr}#botCleanModal .bclean-facts{grid-template-columns:repeat(3,minmax(0,1fr))}}
</style>
<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('bot-cleanup.php')) ?>;
  if (!window.CM) return;
  const { esc, ico, nf } = CM;
  const $ = (s, r = document) => r.querySelector(s);
  let BOTS = [], bot = '', S = null, admin = false, loaded = false, polling = 0;
  const modal = CM.modal($('#botCleanModal'), { onClose: () => { clearTimeout(polling); polling = 0; } });
  const isOpen = () => $('#botCleanModal').classList.contains('open') || $('#botCleanModal').getAttribute('aria-hidden') === 'false';

  $('#bcleanX').innerHTML = ico('x'); $('#bcleanReload').innerHTML = ico('sync');
  $('#bcleanBotsH').insertAdjacentHTML('afterbegin', ico('send'));
  $('#bcleanHint').innerHTML = ico('info') + '<span>Telegram gives a bot no way to read a chat, so every private message is remembered by its number from the moment this update was installed — and Telegram lets a bot delete a message only while it is less than 48 hours old. Older ones stay in people\'s chats. Nobody is blocked or removed, and both jobs keep running after you close this window.</span>';

  const meta = (slug) => BOTS.find((b) => b.slug === slug) || { slug, label: slug, username: slug };
  const when = (ts) => ts ? new Date(ts * 1000).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';

  async function load(slug) {
    $('#bcleanCards').innerHTML = '<div class="cm-skel"><i></i><i></i></div>';
    try {
      const url = API + (API.includes('?') ? '&' : '?') + 'bot=' + encodeURIComponent(slug || '');
      apply(await CM.must(url, {}, { method: 'GET' }));
    } catch (e) { $('#bcleanCards').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; }
  }
  function apply(j) {
    if (j.bots) BOTS = j.bots;
    if (typeof j.admin === 'boolean') admin = j.admin;
    S = j.status || S; bot = S ? S.bot : bot; loaded = true;
    paintBots(); paintCards(); keepGoing();
  }
  function paintBots() {
    $('#bcleanBots').innerHTML = BOTS.map((b) => `<button type="button" data-bot="${esc(b.slug)}" class="${bot === b.slug ? 'on' : ''}" ${b.ready ? '' : 'disabled title="No bot token"'}>
      ${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>${b.ready ? '@' + esc(b.username || b.slug) : 'no token'}</small></span></button>`).join('');
    CM.bindLogos($('#bcleanBots'));
    $('#bcleanBots').querySelectorAll('[data-bot]').forEach((b) => b.onclick = () => { if (b.dataset.bot !== bot) { clearTimeout(polling); polling = 0; load(b.dataset.bot); } });
  }
  const running = (job) => job && job.status === 'running';
  function progress(job, kind) {
    if (!job) return '';
    const total = Math.max(1, Number(job.total) || 1), done = Math.min(total, Number(job.chats_done) || 0), pct = Math.round(done / total * 100);
    const label = { running: 'Running', done: 'Finished', stopped: 'Stopped', failed: 'Stopped by an error' }[job.status] || job.status;
    const nums = kind === 'wipe'
      ? `${nf(job.deleted)} deleted · ${nf(job.kept)} kept by Telegram${Number(job.failed) ? ' · ' + nf(job.failed) + ' chats unreachable' : ''}`
      : `${nf(job.sent)} sent${Number(job.failed) ? ' · ' + nf(job.failed) + ' could not be reached' : ''}`;
    return `<div class="bclean-run"><div class="bclean-bar"><i style="width:${running(job) ? Math.max(3, pct) : 100}%"></i></div>
      <span><b>${esc(label)}</b> · ${nf(done)} of ${nf(total)} ${kind === 'wipe' ? 'chats' : 'people'} · ${esc(nums)}</span>
      ${job.note ? `<em>${esc(job.note)}</em>` : ''}${!running(job) && job.finished_at ? `<em>${esc(when(Number(job.finished_at)))}</em>` : ''}</div>`;
  }
  function paintCards() {
    if (!S) return;
    const m = meta(bot), st = S.stats || {}, wipe = S.jobs?.wipe, start = S.jobs?.start, card = S.start_card;
    const lock = !admin ? ' disabled title="Only the main admin"' : (!S.ready ? ' disabled title="No bot token"' : '');
    $('#bcleanCards').innerHTML = `
      <section class="bclean-card danger">
        <div class="bclean-h"><span class="bclean-ic">${ico('broom')}</span><span><b>Delete all messages</b><small>Everything @${esc(m.username || bot)} sent in private chats — automatic updates, replies — and the commands people sent it, in every subscriber's chat.</small></span></div>
        <div class="bclean-facts"><span><b>${nf(st.messages || 0)}</b><small>can be deleted now</small></span><span><b>${nf(st.chats || 0)}</b><small>chats</small></span><span><b>${nf(st.older || 0)}</b><small>older than 48 h (Telegram keeps them)</small></span></div>
        ${progress(wipe, 'wipe')}
        ${running(wipe) ? `<button type="button" class="cm-btn" data-stop="${Number(wipe.id)}"${lock}>${ico('pause')}<span>Stop</span></button>`
          : `<button type="button" class="cm-btn danger" data-go="wipe"${lock}${(st.messages || 0) > 0 ? '' : ' disabled'}>${ico('trash')}<span>Delete all messages</span></button>`}
        ${S.log_since ? `<p class="cm-hint">${ico('clock')}<span>Messages are remembered since ${esc(when(Number(S.log_since)))}.</span></p>` : ''}
      </section>
      <section class="bclean-card">
        <div class="bclean-h"><span class="bclean-ic">${ico('rocket')}</span><span><b>Send the /start message</b><small>@${esc(m.username || bot)}'s /start message — exactly what someone gets after pressing Start, with their own invite link — to every subscriber.</small></span></div>
        ${card ? `<div class="bclean-quote"><b>${esc(card.title)}</b>${esc(card.body || '')}</div>` : `<div class="cm-alert bad">${ico('alert')}<span>This bot has no /start message switched on. Set it in <b>Commands</b> first.</span></div>`}
        <div class="bclean-facts"><span><b>${nf(S.audience || 0)}</b><small>subscribers</small></span><span><b>${start && running(start) ? nf(start.sent) : '—'}</b><small>sent in this run</small></span><span><b>≈ ${Math.max(1, Math.ceil((S.audience || 0) / 700))} min</b><small>to reach everyone</small></span></div>
        ${progress(start, 'start')}
        ${running(start) ? `<button type="button" class="cm-btn" data-stop="${Number(start.id)}"${lock}>${ico('pause')}<span>Stop</span></button>`
          : `<button type="button" class="cm-btn primary" data-go="start"${lock}${card && (S.audience || 0) > 0 ? '' : ' disabled'}>${ico('send')}<span>Send /start to everyone</span></button>`}
      </section>`;
    $('#bcleanCards').querySelectorAll('[data-go]').forEach((b) => b.onclick = () => go(b.dataset.go, b));
    $('#bcleanCards').querySelectorAll('[data-stop]').forEach((b) => b.onclick = () => stop(Number(b.dataset.stop), b));
  }
  async function go(kind, trigger) {
    const m = meta(bot), st = S.stats || {};
    let confirm = '';
    if (kind === 'wipe') {
      const ok = await CM.confirm({ tone: 'danger', icon: 'broom', kicker: 'DELETE ALL MESSAGES', title: 'Delete every message of @' + (m.username || bot) + '?',
        message: 'Its updates and replies, and what people sent it, disappear from every private chat. Telegram keeps messages older than 48 hours. This cannot be undone.',
        facts: [['Bot', '@' + (m.username || bot)], ['Messages', nf(st.messages || 0)], ['Chats', nf(st.chats || 0)]], typeToConfirm: 'DELETE', confirmText: 'Delete all messages' });
      if (!ok) return;
      confirm = 'DELETE';
    } else {
      const ok = await CM.confirm({ tone: 'warn', icon: 'rocket', kicker: 'SEND /START', title: 'Send the /start message to everyone?',
        message: 'Every subscriber of @' + (m.username || bot) + ' gets the /start message now, as if they pressed Start. Telegram messages cannot be recalled.',
        facts: [['Bot', '@' + (m.username || bot)], ['Subscribers', nf(S.audience || 0)]], confirmText: 'Send to everyone' });
      if (!ok) return;
    }
    const out = await CM.run({ trigger, label: kind === 'wipe' ? 'Deleting' : 'Sending', done: 'Started', fail: 'Not started',
      task: () => CM.must(API, { action: 'start', bot, kind, confirm, csrf_token: CSRF }, { timeout: 60000, csrf: CSRF }) });
    if (!out.ok) { if (out.error) CM.status($('#bcleanMsg'), 'error', out.error.message); return; }
    apply(out.result); CM.status($('#bcleanMsg'), 'ok', out.result.message || 'Started.');
  }
  async function stop(id, trigger) {
    const out = await CM.run({ trigger, label: 'Stopping', done: 'Stopped', fail: 'Not stopped', task: () => CM.must(API, { action: 'stop', job: id, csrf_token: CSRF }, { timeout: 30000, csrf: CSRF }) });
    if (!out.ok) { if (out.error) CM.status($('#bcleanMsg'), 'error', out.error.message); return; }
    apply(out.result);
  }
  /* While the window is open, the running job is carried on from here (one step at a time). */
  function keepGoing() {
    clearTimeout(polling); polling = 0;
    const job = [S?.jobs?.wipe, S?.jobs?.start].find(running);
    if (!job || !isOpen()) return;
    polling = setTimeout(async () => {
      try { apply(await CM.must(API, { action: 'step', job: Number(job.id), csrf_token: CSRF }, { timeout: 60000, csrf: CSRF })); }
      catch (e) { CM.status($('#bcleanMsg'), 'warn', e.message); polling = setTimeout(keepGoing, 5000); }
    }, 1200);
  }
  $('#bcleanReload').onclick = () => load(bot);
  const tile = document.getElementById('botCleanCard');
  if (tile) tile.onclick = () => { modal.open(); load(loaded ? bot : ''); };
})();
</script>

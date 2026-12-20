<?php
/**
 * Polls & quizzes — window.TGQ.open() (2026-09-23).
 *
 * Telegram's native vote: members tap an answer inside the chat and Telegram
 * counts it. A quiz marks one answer correct and can explain why. Results come
 * back on the webhook, so the bars here are live, not a guess.
 * Backend: api/polls.php → shared/bot-polls.php.
 */
if (!defined('WAIZ_TGQ_LOADED')):
define('WAIZ_TGQ_LOADED', true);
?>
<div class="dash-modal cm-modal" id="tgqModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="tgqHead" tabindex="-1">
  <header class="cm-top"><button type="button" class="cm-ib" id="tgqBack" hidden aria-label="Back"></button>
    <div class="cm-top-id"><span>TELEGRAM POLL</span><h3 id="tgqHead">Polls</h3></div>
    <button type="button" class="cm-ib" id="tgqReload" aria-label="Reload"></button>
    <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="tgqX"></button></header>
  <div class="cm-body" id="tgqBody"></div>
  <footer class="cm-foot" id="tgqFoot" hidden><span class="cm-msg" id="tgqMsg" role="status"></span>
    <button type="button" class="cm-btn ghost" id="tgqCancel">Cancel</button>
    <button type="button" class="cm-btn" id="tgqSave"></button>
    <button type="button" class="cm-btn primary" id="tgqSend"></button></footer>
</section></div>
<script>
(() => {
  if (!window.CM) return;
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('polls.php')) ?>;
  const { esc, ico, nf } = CM;
  const $ = (s, r = document) => r.querySelector(s);
  const qa = (s, r = document) => [...r.querySelectorAll(s)];
  const post = (body) => CM.must(API, { ...body, csrf_token: CSRF }, { csrf: CSRF, timeout: 120000 });

  let BOTS = [], bot = '', polls = [], destinations = [], reach = 0, view = 'list', D = null, loaded = false;
  const modal = CM.modal($('#tgqModal'), { onSave: () => view === 'edit' && save() });
  $('#tgqX').innerHTML = ico('x'); $('#tgqReload').innerHTML = ico('sync'); $('#tgqBack').innerHTML = ico('back');
  $('#tgqSave').innerHTML = ico('check') + '<span>Save draft</span>';
  $('#tgqSend').innerHTML = ico('send') + '<span>Publish</span>';

  const blank = () => ({ id: 0, question: '', options: ['', ''], kind: 'regular', correct_option: 0, explanation: '',
    is_anonymous: true, allows_multiple: false, open_minutes: 0, target_ids: [], to_subscribers: false, status: 'draft', sends: [], totals: [], voters: 0 });

  async function load(slug) {
    $('#tgqBody').innerHTML = '<div class="cm-skel"><i></i><i></i></div>';
    try {
      const url = slug ? API + (API.includes('?') ? '&' : '?') + 'bot=' + encodeURIComponent(slug) : API;
      apply(await CM.must(url, {}, { method: 'GET' }));
    } catch (e) { $('#tgqBody').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; }
  }
  function apply(j) {
    if (j.bots) BOTS = j.bots;
    bot = j.bot; polls = j.polls || []; destinations = j.destinations || []; reach = Number(j.reach || 0);
    loaded = true; modal.dirty = false;
    if (view === 'edit' && D && D.id) { const fresh = polls.find((p) => p.id === D.id); if (fresh) D = fresh.status === 'draft' ? { ...fresh } : null; if (!D) view = 'list'; }
    paint();
  }

  /* ---- list ----------------------------------------------------------- */
  function bars(p) {
    const max = Math.max(1, ...(p.totals || [0]));
    return `<div class="cm-poll-bars">${(p.options || []).map((o, i) => {
      const n = Number((p.totals || [])[i] || 0), pct = Math.round((n / Math.max(1, p.voters || 1)) * 100);
      return `<div class="cm-poll-bar${p.kind === 'quiz' && i === p.correct_option ? ' right' : ''}"><span><b>${esc(o)}</b><em>${nf(n)}${p.voters ? ' · ' + pct + '%' : ''}</em></span><i style="width:${Math.round((n / max) * 100)}%"></i></div>`;
    }).join('')}</div>`;
  }
  function paintList() {
    $('#tgqFoot').hidden = true; $('#tgqBack').hidden = true; $('#tgqHead').textContent = 'Polls & quizzes';
    const STATUS = { draft: ['mute', 'text', 'Draft'], sent: ['ok', 'check', 'Live'], closed: ['info', 'lock', 'Closed'], failed: ['bad', 'alert', 'Failed'] };
    $('#tgqBody').innerHTML = `<div class="cm-stack">
      <div class="cm-botpick">${BOTS.map((b) => `<button type="button" data-bot="${esc(b.slug)}" class="${b.slug === bot ? 'on' : ''}" ${b.ready ? '' : 'disabled title="No bot token"'}>${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>${b.ready ? polls.length + ' polls' : 'no token'}</small></span></button>`).join('')}</div>
      <p class="cm-intro">${ico('info')}<span>Telegram counts the votes itself and shows every member the running result. A <b>quiz</b> marks one answer correct. ${destinations.length ? nf(destinations.length) + ' destination(s)' : 'No destinations yet'} · ${nf(reach)} private subscribers.</span></p>
      <div class="cm-card-f" style="justify-content:flex-start"><button type="button" class="cm-btn primary" data-new>${ico('plus')}<span>New poll</span></button></div>
      <div class="cm-lis">${polls.length ? polls.map((p) => {
        const s = STATUS[p.status] || STATUS.draft;
        return `<div class="cm-li clickable" data-open="${p.id}">${ico(p.kind === 'quiz' ? 'exam' : 'grid')}
          <div class="cm-li-main"><b>${esc(p.question)}</b><small><span>${ico('list')}${(p.options || []).length} answers</span>${p.voters ? `<span>${ico('users')}${nf(p.voters)} voted</span>` : ''}<span>${ico('channel')}${(p.sends || []).length || (p.target_ids || []).length}</span>${p.to_subscribers ? `<span>${ico('user')}subscribers</span>` : ''}<span>${esc(CM.ago(p.sent_at || p.created_at))}</span></small></div>
          <div class="cm-li-acts"><span class="cm-pill ${s[0]}">${ico(s[1])}${esc(s[2])}</span></div></div>`;
      }).join('') : `<p class="cm-empty sm">${ico('grid')}No polls yet — press <b>New poll</b> to ask your members something.</p>`}</div></div>`;
    CM.bindLogos($('#tgqBody'));
    qa('#tgqBody [data-bot]').forEach((b) => b.onclick = () => load(b.dataset.bot));
    $('#tgqBody [data-new]').onclick = () => { D = blank(); view = 'edit'; paint(); };
    qa('#tgqBody [data-open]').forEach((el) => el.onclick = () => {
      const p = polls.find((x) => x.id === Number(el.dataset.open));
      if (!p) return;
      D = { ...p }; view = p.status === 'draft' ? 'edit' : 'detail'; paint();
    });
  }

  /* ---- one poll, after it went out -------------------------------------- */
  function paintDetail() {
    $('#tgqFoot').hidden = true; $('#tgqBack').hidden = false; $('#tgqHead').textContent = D.question;
    $('#tgqBody').innerHTML = `<div class="cm-stack">
      <div class="cm-kv"><div><small>Type</small><b>${D.kind === 'quiz' ? 'Quiz' : 'Poll'}</b></div><div><small>Votes</small><b>${nf(D.voters)}</b></div>
        <div><small>Answers</small><b>${(D.options || []).length}</b></div><div><small>Status</small><b>${esc(D.status)}</b></div>
        <div><small>Published</small><b>${esc(CM.when(D.sent_at) || '—')}</b></div><div><small>Votes visible to</small><b>${D.is_anonymous ? 'nobody (anonymous)' : 'the chat'}</b></div></div>
      ${bars(D)}
      <div class="cm-sec"><span>${ico('channel')}Where it is</span></div>
      <div class="cm-lis">${(D.sends || []).map((s) => `<div class="cm-li">${ico('channel')}
        <div class="cm-li-main"><b>${esc(s.title)}</b><small>${s.error_text ? `<span style="color:#ffa0ad">${esc(s.error_text)}</span>` : `<span>${ico('users')}${nf(s.voters)} voted</span>${s.closed ? `<span>${ico('lock')}closed</span>` : ''}`}</small></div>
        <div class="cm-li-acts">${s.link ? `<a class="cm-ib" href="${esc(s.link)}" target="_blank" rel="noopener" title="Open in Telegram">${ico('ext')}</a>` : ''}</div></div>`).join('') || `<p class="cm-empty sm">Nowhere yet.</p>`}</div>
      <div class="cm-card-f" style="justify-content:flex-start;flex-wrap:wrap">
        ${D.status === 'sent' ? `<button type="button" class="cm-btn" data-act="close">${ico('lock')}<span>Close the vote</span></button>` : ''}
        <button type="button" class="cm-btn ghost" data-act="reuse">${ico('copy')}<span>Ask again</span></button>
        <button type="button" class="cm-btn ghost" data-act="delete" style="color:#ffa0ad">${ico('trash')}<span>Delete</span></button></div>
      <p class="cm-msg" id="tgqMsg2" role="status"></p></div>`;
    qa('#tgqBody [data-act]').forEach((b) => b.onclick = () => detailAct(b, b.dataset.act));
  }
  async function detailAct(trigger, action) {
    if (action === 'reuse') { D = { ...blank(), question: D.question, options: [...D.options], kind: D.kind, correct_option: D.correct_option, explanation: D.explanation, target_ids: [...(D.target_ids || [])], to_subscribers: D.to_subscribers }; view = 'edit'; paint(); return; }
    const cfg = {
      close: { label: 'Closing', done: 'Vote closed', confirm: { tone: 'warn', icon: 'lock', kicker: 'CLOSE', title: 'Close this vote?', message: 'Nobody can vote any more. The result stays visible in the chat.', confirmText: 'Close it' } },
      delete: { label: 'Deleting', done: 'Poll deleted', confirm: { tone: 'danger', icon: 'trash', kicker: 'DELETE', title: 'Delete this poll?', message: 'It is removed from the dashboard, and from Telegram where that is still allowed.', confirmText: 'Delete' } },
    }[action];
    const out = await CM.run({ trigger, label: cfg.label, done: cfg.done, fail: 'Not done', confirm: cfg.confirm, task: () => post({ action, id: D.id }) });
    if (!out.ok) { if (out.error) CM.status($('#tgqMsg2'), 'error', out.error.message); return; }
    if (action === 'delete') { view = 'list'; D = null; }
    apply(out.result);
    if (view === 'detail' && D) { const fresh = polls.find((p) => p.id === D.id); if (fresh) D = fresh; paint(); }
  }

  /* ---- composer ---------------------------------------------------------- */
  function paintEdit() {
    $('#tgqFoot').hidden = false; $('#tgqBack').hidden = false;
    $('#tgqHead').textContent = D.id ? 'Edit draft' : 'New poll';
    $('#tgqSend').innerHTML = ico('send') + `<span>Publish${D.target_ids.length || D.to_subscribers ? '' : ' — pick where'}</span>`;
    $('#tgqBody').innerHTML = `<div class="cm-edit">
      <form class="cm-form" novalidate>
        <div class="cm-f"><span>${ico('grid')}Type</span><div id="tgqKind"></div></div>
        <label class="cm-f"><span>${ico('msg')}Question <em>${[...D.question].length}/300</em></span><input data-k="question" maxlength="300" value="${esc(D.question)}" placeholder="Which reward should we add next?"></label>
        <div class="cm-sec"><span>${ico('list')}Answers <em class="cm-count">${D.options.length}/10</em></span>${D.kind === 'quiz' ? '<em>tap the circle to mark the right one</em>' : ''}</div>
        <div class="cm-btns">${D.options.map((o, i) => `<div class="cm-brow" data-i="${i}">
          ${D.kind === 'quiz' ? `<button type="button" class="cm-ib${D.correct_option === i ? ' on' : ''}" data-right="${i}" title="Mark as the correct answer">${ico(D.correct_option === i ? 'check' : 'info')}</button>` : `<span class="cm-bico">${i + 1}</span>`}
          <input data-opt="${i}" maxlength="100" value="${esc(o)}" placeholder="Answer ${i + 1}">
          <button type="button" class="cm-ib danger" data-rmopt="${i}" ${D.options.length <= 2 ? 'disabled' : ''} aria-label="Remove">${ico('x')}</button></div>`).join('')}</div>
        <div class="cm-btn-add"><button type="button" class="cm-chip" data-addopt ${D.options.length >= 10 ? 'disabled' : ''}>${ico('plus')}Add an answer</button></div>
        ${D.kind === 'quiz' ? `<label class="cm-f"><span>${ico('info')}Explain the answer <em>optional</em></span><input data-k="explanation" maxlength="200" value="${esc(D.explanation)}" placeholder="Shown after they answer"></label>` : ''}
        <div class="cm-sw-grid">
          <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="is_anonymous" ${D.is_anonymous ? 'checked' : ''}><i></i></span><span><b>Anonymous</b><small>nobody sees who voted</small></span></label>
          ${D.kind === 'regular' ? `<label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="allows_multiple" ${D.allows_multiple ? 'checked' : ''}><i></i></span><span><b>Several answers</b><small>they can pick more than one</small></span></label>` : ''}
        </div>
        <div class="cm-f"><span>${ico('clock')}Stop voting after</span><div id="tgqOpen"></div></div>
        <div class="cm-sec"><span>${ico('channel')}Where it goes</span></div>
        <div class="cm-sw-grid">${destinations.map((d) => `<label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-dest="${d.chat_id}" ${D.target_ids.includes(d.chat_id) ? 'checked' : ''}><i></i></span><span><b>${esc(d.title)}</b><small>${esc(d.chat_type)}</small></span></label>`).join('') || '<p class="cm-empty sm">No destinations — add one in Groups & channels.</p>'}
          <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="to_subscribers" ${D.to_subscribers ? 'checked' : ''}><i></i></span><span><b>Every subscriber</b><small>${nf(reach)} private chats</small></span></label></div>
      </form>
      <aside class="cm-side"><div class="cm-phone" id="tgqPreview"></div>
        <p class="cm-hint">${ico('info')}<span>A poll cannot be edited once it is out — close it and ask again. Telegram allows up to 10 answers.</span></p></aside></div>`;
    CM.seg($('#tgqKind'), [['regular', 'Poll', 'grid'], ['quiz', 'Quiz', 'exam']], D.kind, (v) => { D.kind = v; if (v === 'quiz') D.allows_multiple = false; modal.dirty = true; paintEdit(); });
    CM.seg($('#tgqOpen'), [['0', 'No limit', 'check'], ['5', '5 min', 'clock'], ['10', '10 min', 'clock']], String(D.open_minutes || 0), (v) => { D.open_minutes = Number(v); modal.dirty = true; preview(); });
    qa('#tgqBody [data-k]').forEach((el) => el.addEventListener(el.type === 'checkbox' ? 'change' : 'input', () => { D[el.dataset.k] = el.type === 'checkbox' ? el.checked : el.value; modal.dirty = true; preview(); }));
    qa('#tgqBody [data-opt]').forEach((el) => el.addEventListener('input', () => { D.options[Number(el.dataset.opt)] = el.value; modal.dirty = true; preview(); }));
    qa('#tgqBody [data-right]').forEach((b) => b.onclick = () => { D.correct_option = Number(b.dataset.right); modal.dirty = true; paintEdit(); });
    qa('#tgqBody [data-rmopt]').forEach((b) => b.onclick = () => { if (D.options.length <= 2) return; D.options.splice(Number(b.dataset.rmopt), 1); if (D.correct_option >= D.options.length) D.correct_option = 0; modal.dirty = true; paintEdit(); });
    $('#tgqBody [data-addopt]').onclick = () => { if (D.options.length >= 10) return; D.options.push(''); modal.dirty = true; paintEdit(); qa('#tgqBody [data-opt]').pop()?.focus(); };
    qa('#tgqBody [data-dest]').forEach((c) => c.onchange = () => {
      const id = Number(c.dataset.dest);
      D.target_ids = c.checked ? [...new Set([...D.target_ids, id])] : D.target_ids.filter((x) => x !== id);
      modal.dirty = true; paintFootLabel(); preview();
    });
    preview();
  }
  function paintFootLabel() { $('#tgqSend').innerHTML = ico('send') + `<span>Publish${D.target_ids.length || D.to_subscribers ? '' : ' — pick where'}</span>`; }
  function preview() {
    const b = BOTS.find((x) => x.slug === bot) || { label: bot, username: bot };
    const body = D.options.map((o, i) => `${D.kind === 'quiz' && i === D.correct_option ? '◉' : '○'} ${o || 'Answer ' + (i + 1)}`).join('\n')
      + '\n\n' + (D.is_anonymous ? 'Anonymous poll' : 'Poll') + (D.allows_multiple ? ' · several answers' : '') + (D.open_minutes ? ' · closes in ' + D.open_minutes + ' min' : '');
    CM.preview($('#tgqPreview'), { slug: bot, label: b.label, username: b.username, context: D.kind === 'quiz' ? 'quiz' : 'poll',
      title: D.question || 'Your question', body, buttons: [],
      note: (D.target_ids.length ? D.target_ids.length + ' destination(s)' : 'No destination') + (D.to_subscribers ? ' + ' + nf(reach) + ' subscribers' : ''), noteIcon: 'channel' });
    paintFootLabel();
  }

  function check() {
    if (!String(D.question || '').trim()) return 'Write the question first.';
    if (D.options.filter((o) => String(o).trim()).length < 2) return 'A poll needs at least two answers.';
    if (!D.target_ids.length && !D.to_subscribers) return 'Choose where the poll goes.';
    return '';
  }
  function body() {
    return { bot, id: D.id || 0, question: D.question, options: D.options.filter((o) => String(o).trim()), kind: D.kind,
      correct_option: D.correct_option, explanation: D.explanation, is_anonymous: D.is_anonymous ? 1 : 0,
      allows_multiple: D.allows_multiple ? 1 : 0, open_minutes: D.open_minutes || 0,
      target_ids: D.target_ids, to_subscribers: D.to_subscribers ? 1 : 0 };
  }
  async function save(silent) {
    const bad = check();
    if (bad) { CM.status($('#tgqMsg'), 'error', bad); return null; }
    const out = await CM.run({ trigger: silent ? null : $('#tgqSave'), label: 'Saving', done: 'Draft saved', fail: 'Not saved', task: () => post({ action: 'save', ...body() }) });
    if (!out.ok) { if (out.error) CM.status($('#tgqMsg'), 'error', out.error.message); return null; }
    const id = Number(out.result.id || D.id);
    apply(out.result);
    const fresh = polls.find((p) => p.id === id);
    if (fresh) { D = { ...fresh }; view = 'edit'; paint(); }
    CM.status($('#tgqMsg'), 'ok', 'Saved.');
    return id;
  }
  async function send() {
    const id = await save(true);
    if (!id) return;
    const ok = await CM.confirm({ tone: 'warn', icon: 'send', kicker: 'PUBLISH', title: 'Send this ' + (D.kind === 'quiz' ? 'quiz' : 'poll') + ' now?',
      message: 'It appears in the chosen chats immediately. A poll cannot be edited afterwards.', confirmText: 'Publish',
      facts: [['Question', D.question.slice(0, 40)], ['Answers', String(D.options.filter((o) => o.trim()).length)], ['Destinations', String(D.target_ids.length)], ['Subscribers', D.to_subscribers ? nf(reach) : 'no']] });
    if (!ok) return;
    const out = await CM.run({ trigger: $('#tgqSend'), label: 'Publishing', done: 'Poll published', fail: 'Not published', task: () => post({ action: 'send', id }) });
    if (!out.ok) { if (out.error) CM.status($('#tgqMsg'), 'error', out.error.message); return; }
    apply(out.result);
    const fresh = polls.find((p) => p.id === id);
    D = fresh || null; view = fresh ? 'detail' : 'list'; paint();
    CM.toast('success', 'Poll published', out.result.message || '');
  }
  $('#tgqSave').onclick = () => save(false);
  $('#tgqSend').onclick = send;
  $('#tgqCancel').onclick = () => { view = 'list'; D = null; modal.dirty = false; paint(); };
  $('#tgqBack').onclick = () => { view = 'list'; D = null; modal.dirty = false; paint(); };
  $('#tgqReload').onclick = () => load(bot);

  function paint() { view === 'edit' ? paintEdit() : view === 'detail' ? paintDetail() : paintList(); }
  window.TGQ = { open(opts = {}) { view = 'list'; D = null; modal.open(); if (!loaded || opts.reload) load(opts.bot || ''); else paint(); } };
})();
</script>
<?php endif; ?>

<?php
/**
 * Bot Broadcast › Auto-replies — what the bot answers when a member writes in
 * their own words (2026-09-23). Same card as a command reply (title, message,
 * media, buttons), triggered by words instead of a slash command.
 *
 * One list per bot, one Save. "Try a message" runs the real matcher on the
 * server, so the operator sees which rule would answer before anyone writes.
 * Backend: api/auto-replies.php → shared/bot-replies.php.
 */
?>
<div class="dash-modal cm-modal" id="botReplyModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="brHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>AUTOMATIC · PRIVATE</span><h3 id="brHead">Auto-replies</h3></div>
    <button type="button" class="cm-ib" id="brReload" aria-label="Reload"></button>
    <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="brX"></button></header>
  <div class="cm-body"><div class="cm-edit">
    <form class="cm-form" id="brForm" autocomplete="off" novalidate>
      <div class="cm-f"><span id="brBotsH">Bot</span><div class="cm-botpick" id="brBots"></div></div>
      <p class="cm-intro" id="brIntro"></p>
      <div class="cm-sec" id="brListH"><span>Replies</span><button type="button" class="cm-chip" id="brAdd"></button></div>
      <div class="cm-lis" id="brRows"></div>
      <div id="brEditor"></div>
      <div class="cm-media" id="brMedia"></div>
      <div id="brButtons"></div>
    </form>
    <aside class="cm-side">
      <div class="cm-phone" id="brPreview"></div>
      <label class="cm-f" style="margin-top:8px"><span id="brTryH">Try a message</span>
        <input id="brTry" placeholder="how do i withdraw?" autocomplete="off"></label>
      <p class="cm-msg" id="brTryOut" role="status"></p>
      <p class="cm-hint" id="brHint"></p>
    </aside>
  </div></div>
  <footer class="cm-foot"><span class="cm-msg" id="brMsg" role="status"></span>
    <button type="button" class="cm-btn ghost" data-cm-dismiss>Cancel</button>
    <button type="button" class="cm-btn primary" id="brSave"></button></footer>
</section></div>
<style>
#botReplyModal .cm-mgrid{grid-template-columns:repeat(3,minmax(0,1fr))}
#botReplyModal .cm-mtile.add{min-height:96px;width:100%;aspect-ratio:auto;border-style:dashed}
#botReplyModal .cm-mtile:not(.add){max-height:140px;aspect-ratio:auto;min-height:96px}
#botReplyModal .cm-mtile img,#botReplyModal .cm-mtile video{object-fit:contain}
#botReplyModal .br-fwd-row{display:flex;gap:8px;align-items:center;min-width:0}
#botReplyModal .br-fwd-row input{flex:1;min-width:0}
#botReplyModal .br-fwd-row .cm-btn{flex:none}
#botReplyModal .br-fwd-note{display:block;margin-top:6px;font-size:12px;line-height:1.45;color:var(--muted,#8a94a6)}
#botReplyModal .br-fwd-note.ok{color:var(--ok,#1f9d61)}
#botReplyModal .br-fwd-note.warn{color:var(--warn,#b7791f)}
#botReplyModal .br-fwd-note.bad{color:var(--bad,#d64545)}
</style>
<script>
(() => {
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('auto-replies.php')) ?>;
  const UPLOAD = <?= json_encode(dashApiUrl('start-cards.php')) ?>;
  const DEST = <?= json_encode(dashApiUrl('destinations.php')) ?>;
  // Up to five images / videos per reply (two or more go as one album) and a channel post the reply forwards first —
  // owner, 2026-11-15: "Media 0/1 should be Media 0/5" · "paste the WaizEarn channel post link, the bot forwards it".
  const MEDIA_MAX = 5;
  const mediaOf = (r) => (Array.isArray(r.media) ? r.media : (r.media_path ? [{ path: r.media_path, type: r.media_type }] : []))
    .filter((m) => m && m.path).slice(0, MEDIA_MAX);
  const postLink = (s) => /^(https?:\/\/)?(www\.)?(t|telegram)\.me\/(c\/\d+|s\/[A-Za-z][A-Za-z0-9_]{3,31}|[A-Za-z][A-Za-z0-9_]{3,31})(\/\d+)+\/?(\?.*)?$/i.test(String(s || '').trim());
  const FWD_HELP = 'The bot forwards this post first — the whole album when it is one — then sends the title and message (both optional when a post is set). In Telegram: open the post › Copy link.';
  let picker = null, uploading = false;
  if (!window.CM) return;
  const { esc, ico, nf } = CM;
  const $ = (s, r = document) => r.querySelector(s);
  const qa = (s, r = document) => [...r.querySelectorAll(s)];

  let BOTS = [], bot = '', rows = [], modes = {}, ready = true, hits = 0, open = 0, btns = null, loaded = false, tryTimer = 0;
  const MODE_ICON = { contains: 'search', exact: 'check', starts: 'text', any: 'sparkle' };
  const row = () => rows.find((r) => r.uid === open) || rows[0] || null;
  const botMeta = (slug) => BOTS.find((b) => b.slug === slug) || { slug, label: slug, username: slug };
  const touch = () => { modal.dirty = true; };
  let uid = 1;

  const modal = CM.modal($('#botReplyModal'), { onSave: () => save() });

  $('#brX').innerHTML = ico('x'); $('#brReload').innerHTML = ico('sync');
  $('#brSave').innerHTML = ico('check') + '<span>Save</span>';
  $('#brAdd').innerHTML = ico('plus') + 'Add reply';
  $('#brBotsH').insertAdjacentHTML('afterbegin', ico('send'));
  $('#brTryH').insertAdjacentHTML('afterbegin', ico('search'));
  $('#brListH').querySelector('span').insertAdjacentHTML('afterbegin', ico('msg'));
  $('#brHint').innerHTML = ico('info') + '<span>The bot tries these in order and sends the first one that fits. Members must have started the bot; replies need the webhook, which Webhook health repairs.</span>';

  /* ---- load ---------------------------------------------------------- */
  async function load(slug) {
    if (modal.dirty && slug && slug !== bot) {
      const ok = await CM.confirm({ tone: 'warn', icon: 'alert', kicker: 'UNSAVED CHANGES', title: 'Leave this bot?', message: 'The replies you changed here were not saved.', confirmText: 'Leave', cancelText: 'Keep editing' });
      if (!ok) return;
    }
    $('#brRows').innerHTML = '<div class="cm-skel"><i></i><i></i></div>';
    try {
      const url = slug ? API + (API.includes('?') ? '&' : '?') + 'bot=' + encodeURIComponent(slug) : API;
      apply(await CM.must(url, {}, { method: 'GET' }));
    } catch (e) { $('#brRows').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; }
  }
  function apply(j) {
    if (j.bots) BOTS = j.bots;
    bot = j.bot; modes = j.modes || {}; ready = j.ready !== false; hits = Number(j.hits || 0);
    rows = (j.replies || []).map((r) => ({ ...r, uid: uid++ }));
    if (!rows.find((r) => r.uid === open)) open = rows.length ? rows[0].uid : 0;
    loaded = true; modal.dirty = false;
    paintBots(); paintAll(); CM.status($('#brMsg'), '', ''); CM.status($('#brTryOut'), '', '');
  }
  function paintAll() { paintIntro(); paintRows(); paintEditor(); paintMedia(); paintButtons(); preview(); }

  function paintBots() {
    $('#brBots').innerHTML = BOTS.map((b) => `<button type="button" data-bot="${esc(b.slug)}" class="${bot === b.slug ? 'on' : ''}" ${b.ready ? '' : 'disabled title="No bot token"'}>
      ${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>${b.ready ? '@' + esc(b.username) : 'no token'}</small></span></button>`).join('');
    CM.bindLogos($('#brBots'));
    qa('#brBots [data-bot]').forEach((b) => b.onclick = () => load(b.dataset.bot));
  }
  function paintIntro() {
    const on = rows.filter((r) => r.enabled).length;
    $('#brIntro').innerHTML = ico(ready ? 'info' : 'alert') + `<span><b>@${esc(botMeta(bot).username || bot)}</b> answers on its own: <b>${on}</b> of ${rows.length} ${on === 1 ? 'reply is' : 'replies are'} on${hits ? `, used <b>${nf(hits)}</b> ${hits === 1 ? 'time' : 'times'} so far` : ''}.${ready ? '' : ' This bot has no API token yet.'}</span>`;
  }

  /* ---- list ----------------------------------------------------------- */
  function words(r) { return (r.keywords || []).slice(0, 4).join(', ') + ((r.keywords || []).length > 4 ? ' +' + ((r.keywords || []).length - 4) : ''); }
  function paintRows() {
    $('#brRows').innerHTML = rows.length ? rows.map((r, i) => `<div class="cm-li clickable${r.enabled ? '' : ' is-off'}${open === r.uid ? ' on' : ''}" data-uid="${r.uid}">${ico(MODE_ICON[r.match_mode] || 'msg')}
      <div class="cm-li-main"><b>${esc(r.label || 'Reply')}</b>
        <small><span>${esc(modes[r.match_mode] || r.match_mode)}</span>${r.match_mode === 'any' ? '' : `<span>${ico('key')}${esc(words(r) || 'no words yet')}</span>`}${Number(r.hits) ? `<span>${ico('check')}${nf(r.hits)}</span>` : ''}</small></div>
      <div class="cm-li-acts">
        <span class="cm-bmove"><button type="button" data-m="-1" ${i === 0 ? 'disabled' : ''} aria-label="Move up">${ico('up')}</button><button type="button" data-m="1" ${i === rows.length - 1 ? 'disabled' : ''} aria-label="Move down">${ico('down')}</button></span>
        <label class="cm-switch" title="${r.enabled ? 'On' : 'Off'}" data-stop><input type="checkbox" data-on="${r.uid}" ${r.enabled ? 'checked' : ''}><i></i></label></div></div>`).join('')
      : `<p class="cm-empty sm">${ico('msg')}No auto-replies yet — press <b>Add reply</b> and the bot stops ignoring questions.</p>`;
    qa('#brRows [data-uid]').forEach((el) => el.addEventListener('click', (ev) => {
      if (ev.target.closest('[data-stop]') || ev.target.closest('[data-m]')) return;
      open = Number(el.dataset.uid); paintAll();
    }));
    qa('#brRows [data-on]').forEach((c) => c.addEventListener('change', () => {
      const r = rows.find((x) => x.uid === Number(c.dataset.on)); if (!r) return;
      r.enabled = c.checked; touch(); paintRows(); paintIntro(); preview();
    }));
    qa('#brRows [data-m]').forEach((b) => b.onclick = (ev) => {
      ev.stopPropagation();
      const el = b.closest('[data-uid]'), i = rows.findIndex((r) => r.uid === Number(el.dataset.uid)), j = i + Number(b.dataset.m);
      if (i < 0 || j < 0 || j >= rows.length) return;
      [rows[i], rows[j]] = [rows[j], rows[i]]; touch(); paintRows();
    });
  }

  /* ---- editor ---------------------------------------------------------- */
  function paintEditor() {
    const r = row();
    if (!r) { $('#brEditor').innerHTML = ''; return; }
    $('#brEditor').innerHTML = `<div class="cm-card" style="display:grid;gap:10px">
      <div class="cm-card-h" style="margin:0">${ico(MODE_ICON[r.match_mode] || 'msg')}<b>${esc(r.label || 'Reply')}</b><small>${esc(modes[r.match_mode] || '')}</small>
        <span class="cm-grow"></span><button type="button" class="cm-ib danger" data-del title="Remove this reply">${ico('trash')}</button></div>
      <label class="cm-f"><span>${ico('text')}Name <em>only you see this</em></span><input data-k="label" maxlength="120" value="${esc(r.label || '')}" placeholder="Withdrawal question"></label>
      <div class="cm-f"><span>${ico('search')}Answer when the message…</span><div id="brMode"></div></div>
      ${r.match_mode === 'any' ? `<p class="cm-hint">${ico('sparkle')}<span>This one answers everything no other reply caught. Keep it last and keep it friendly.</span></p>`
        : `<label class="cm-f"><span>${ico('key')}Words to listen for <em>one per line</em></span><textarea data-k="keywords" rows="3" placeholder="withdraw&#10;cash out&#10;payout">${esc((r.keywords || []).join('\n'))}</textarea></label>`}
      <label class="cm-f"><span>${ico('text')}Title <em>optional when a post is forwarded</em></span><input data-k="title" maxlength="160" value="${esc(r.title || '')}" placeholder="How withdrawals work"></label>
      <label class="cm-f"><span>${ico('msg')}Message <em>${[...String(r.body || '')].length}/3000</em></span><textarea data-k="body" rows="5" maxlength="3000" placeholder="Explain it the way you would in chat. {name} becomes their name.">${esc(r.body || '')}</textarea></label>
      <div class="cm-tokens"><button type="button" class="cm-chip" data-t="{name}">${ico('user')}{name}</button><button type="button" class="cm-chip" data-t="{start}">${ico('link')}{start}</button><button type="button" class="cm-chip" data-t="{date}" title="The day it is sent — e.g. Aug 17, 2026">${ico('calendar')}{date}</button></div>
      <div class="cm-f"><span>${ico('share')}Forward a channel post <em>optional</em></span>
        <div class="br-fwd-row"><input data-k="forward_link" maxlength="300" inputmode="url" spellcheck="false" autocomplete="off" value="${esc(r.forward_link || '')}" placeholder="https://t.me/waizearn/123"><button type="button" class="cm-btn ghost" data-fwd-check>${ico('check')}Check</button></div>
        <small class="br-fwd-note" id="brFwdNote">${FWD_HELP}</small></div></div>`;
    qa('#brEditor [data-k]').forEach((el) => el.addEventListener('input', () => {
      const k = el.dataset.k;
      if (k === 'keywords') r.keywords = el.value.split('\n').map((w) => w.trim()).filter(Boolean);
      else r[k] = k === 'forward_link' ? el.value.trim() : el.value;
      touch();
      if (k === 'forward_link') fwdNote('', '');
      if (k === 'label' || k === 'keywords') paintRows();
      preview();
    }));
    $('#brEditor [data-fwd-check]').onclick = () => checkPost(r);
    $('#brEditor [data-del]').onclick = async () => {
      const ok = await CM.confirm({ tone: 'danger', icon: 'trash', kicker: 'REMOVE', title: 'Remove “' + (r.label || 'this reply') + '”?', message: 'The bot stops answering those words as soon as you save.', confirmText: 'Remove' });
      if (!ok) return;
      rows = rows.filter((x) => x.uid !== r.uid); open = rows.length ? rows[0].uid : 0; touch(); paintAll();
    };
    qa('#brEditor [data-t]').forEach((b) => b.onclick = () => {
      const el = $('#brEditor [data-k="body"]');
      const a = el.selectionStart ?? el.value.length, z = el.selectionEnd ?? a;
      el.value = el.value.slice(0, a) + b.dataset.t + el.value.slice(z);
      el.focus(); el.selectionStart = el.selectionEnd = a + b.dataset.t.length;
      el.dispatchEvent(new Event('input'));
    });
    CM.seg($('#brMode'), Object.entries(modes).map(([v, l]) => [v, l.replace(/^Is |^Contains /, (m) => m), MODE_ICON[v] || 'msg']), r.match_mode, (v) => {
      if (v === 'any' && rows.some((x) => x !== r && x.match_mode === 'any')) { CM.status($('#brMsg'), 'error', 'Only one reply can answer anything else.'); paintEditor(); return; }
      r.match_mode = v; touch(); paintEditor(); paintRows(); preview();
    });
  }

  /* ---- media: up to five images / videos (one album) ----------------------- */
  // Files upload as soon as they are picked (as the single picker did), so the list always holds saved paths.
  function syncFirst(r) { r.media_path = r.media[0]?.path || ''; r.media_type = r.media[0]?.type || 'none'; }
  function paintMedia() {
    const r = row(); if (!r) { $('#brMedia').innerHTML = ''; picker = null; return; }
    r.media = mediaOf(r);
    picker = CM.mediaPicker($('#brMedia'), { max: MEDIA_MAX, saved: r.media.map((m) => ({ url: CM.media(m.path), kind: m.type, path: m.path })),
      accept: 'image/jpeg,image/png,image/webp,video/mp4,video/quicktime', videoMb: 45, live: true, onChange: () => mediaChanged(r) });
  }
  async function mediaChanged(r) {
    if (!picker || row() !== r) return;
    const kept = picker.saved().filter((m) => m.path).map((m) => ({ path: m.path, type: m.kind === 'video' ? 'video' : 'image' }));
    const files = picker.files();
    r.media = kept; syncFirst(r); touch(); preview();
    if (!files.length || uploading) return;
    uploading = true; $('#brSave').disabled = true;
    try {
      const up = [];
      for (let i = 0; i < files.length; i++) {
        CM.status($('#brMsg'), '', files.length > 1 ? `Uploading ${i + 1} of ${files.length}…` : 'Uploading…');
        const fd = new FormData();
        fd.append('operation', 'upload_media'); fd.append('bot', bot); fd.append('csrf_token', CSRF); fd.append('media', files[i]);
        const res = await CM.must(UPLOAD, fd, { timeout: 120000, csrf: CSRF });
        up.push({ path: res.media_path, type: res.media_type === 'video' ? 'video' : 'image' });
      }
      r.media = [...kept, ...up].slice(0, MEDIA_MAX); syncFirst(r);
      CM.status($('#brMsg'), 'ok', up.length > 1 ? up.length + ' files added — Save to keep them.' : 'Media added — Save to keep it.');
    } catch (e) { CM.status($('#brMsg'), 'error', e.message); }
    finally { uploading = false; $('#brSave').disabled = false; if (row() === r) paintMedia(); preview(); }
  }

  /* ---- channel post ---------------------------------------------------------- */
  function fwdNote(cls, text) { const n = $('#brFwdNote'); if (!n) return; n.className = 'br-fwd-note' + (cls ? ' ' + cls : ''); n.textContent = text || FWD_HELP; }
  /** Ask the server whether the bot has seen the post (and whether it is an album) — nothing is sent. */
  async function checkPost(r) {
    const link = String(r.forward_link || '').trim();
    if (!link) return fwdNote('warn', 'Paste a channel post link first.');
    if (!postLink(link)) return fwdNote('bad', 'That is not a channel post link. It looks like https://t.me/waizearn/123.');
    const btn = $('#brEditor [data-fwd-check]'); if (btn) btn.disabled = true; fwdNote('', 'Checking…');
    try {
      const fd = new FormData(); fd.append('operation', 'channel_link_check'); fd.append('csrf_token', CSRF); fd.append('link', link);
      const j = await CM.must(DEST, fd, { timeout: 20000, csrf: CSRF });
      fwdNote(!j.ok ? 'bad' : j.seen ? 'ok' : 'warn', j.message || '');
    } catch (e) { fwdNote('bad', e.message); }
    finally { if (btn && btn.isConnected) btn.disabled = false; }
  }

  /* ---- buttons ----------------------------------------------------------- */
  function paintButtons() {
    const r = row(); if (!r) { $('#brButtons').innerHTML = ''; return; }
    btns = CM.buttons($('#brButtons'), {
      // Tutorial (2026-11-25): open Pald Earn, Learnify or Hearnify on its "How to Earn" tutorial.
      types: ['open_app', 'tutorial', 'share_invite', 'forward', 'link'],
      max: 8, columns: Number(r.button_columns) || 1, value: r.buttons || [],
      bots: () => BOTS.filter((b) => b.slug !== bot).map((b) => ({ slug: b.slug, label: b.label })),
      self: () => BOTS.find((b) => b.slug === bot) || { slug: bot },
      onChange: () => { const cur = row(); if (!cur) return; cur.buttons = btns.get(); cur.button_columns = btns.columns(); touch(); preview(); },
    });
  }

  /* ---- preview + try ------------------------------------------------------ */
  function preview() {
    const r = row(), b = botMeta(bot);
    if (!r) { $('#brPreview').innerHTML = ''; return; }
    const list = mediaOf(r), first = list[0];
    const fill = (v) => CM.dateWords(String(v || '').split('{name}').join('juan_dc'));
    const fwd = String(r.forward_link || '').trim();
    CM.preview($('#brPreview'), { slug: bot, label: b.label || 'Bot', username: b.username, context: 'private chat',
      command: r.match_mode === 'any' ? 'anything else' : ((r.keywords || [])[0] || 'their message'),
      title: r.title ? fill(r.title) : (fwd ? null : ''), body: fill(r.body), media: first ? { src: CM.media(first.path), kind: first.type === 'video' ? 'video' : 'image' } : null, mediaCount: list.length,
      buttons: r.buttons || [], columns: Number(r.button_columns) || 1,
      note: !r.enabled ? 'Off — this reply is not used' : fwd ? 'On — forwards the linked channel post first, then this' : 'On — sent the moment a member writes it', noteIcon: r.enabled ? (fwd ? 'share' : 'check') : 'eyeoff' });
  }
  $('#brTry').addEventListener('input', () => {
    clearTimeout(tryTimer);
    const text = $('#brTry').value.trim();
    if (!text) { CM.status($('#brTryOut'), '', ''); return; }
    if (modal.dirty) { CM.status($('#brTryOut'), 'warn', 'Save first — this tries the saved replies.'); return; }
    tryTimer = setTimeout(async () => {
      try {
        const j = await CM.must(API, { action: 'try', bot, text, csrf_token: CSRF }, { csrf: CSRF, timeout: 15000 });
        CM.status($('#brTryOut'), j.matched ? 'ok' : 'warn', j.message);
        if (j.matched) { const hit = rows.find((r) => r.id === j.matched); if (hit) { open = hit.uid; paintAll(); } }
      } catch (e) { CM.status($('#brTryOut'), 'error', e.message); }
    }, 320);
  });

  /* ---- save ---------------------------------------------------------------- */
  function collect() {
    return rows.map((r) => {
      const media = mediaOf(r);
      return { id: r.id || 0, label: r.label, match_mode: r.match_mode, keywords: r.keywords || [],
        title: r.title || '', body: r.body || '', media, media_path: media[0]?.path || '', media_type: media[0]?.type || 'none',
        forward_link: String(r.forward_link || '').trim(),
        buttons: r.buttons || [], button_columns: Number(r.button_columns) || 1, enabled: !!r.enabled };
    });
  }
  async function save() {
    if (uploading) { CM.status($('#brMsg'), 'warn', 'Wait for the upload to finish, then save.'); return; }
    for (const r of rows) {
      const fwd = String(r.forward_link || '').trim(), title = String(r.title || '').trim(), body = String(r.body || '').trim();
      if (fwd && !postLink(fwd)) { open = r.uid; paintAll(); CM.status($('#brMsg'), 'error', '“' + (r.label || 'A reply') + '”: paste a channel post link, like https://t.me/waizearn/123.'); return; }
      if (r.enabled && !title && (!fwd || body)) { open = r.uid; paintAll(); CM.status($('#brMsg'), 'error', '“' + (r.label || 'A reply') + '” needs a title' + (fwd ? ' for its message (or clear the message to send only the post).' : ' (or a channel post to forward) before it can be on.')); return; }
      if (r.enabled && r.match_mode !== 'any' && !(r.keywords || []).length) { open = r.uid; paintAll(); CM.status($('#brMsg'), 'error', '“' + (r.label || 'A reply') + '” needs at least one word to listen for.'); return; }
    }
    const bad = btns && btns.validate(); if (bad) { btns.mark(bad); CM.status($('#brMsg'), 'error', bad.message); return; }
    const out = await CM.run({ trigger: $('#brSave'), label: 'Saving', done: 'Auto-replies saved', fail: 'Not saved',
      task: () => CM.must(API, { action: 'save', bot, replies: collect(), csrf_token: CSRF }, { csrf: CSRF, timeout: 45000 }) });
    if (!out.ok) { if (out.error) CM.status($('#brMsg'), 'error', out.error.message); return; }
    apply(out.result); CM.status($('#brMsg'), 'ok', 'Saved.'); paintTile();
  }

  /* ---- add + tile ------------------------------------------------------------ */
  $('#brAdd').onclick = () => {
    const r = { uid: uid++, id: 0, label: 'New reply', match_mode: 'contains', keywords: [], title: '', body: '',
      media_path: '', media_type: 'none', media: [], forward_link: '', buttons: [], button_columns: 1, enabled: false, hits: 0 };
    rows.push(r); open = r.uid; touch(); paintAll();
    setTimeout(() => $('#brEditor [data-k="label"]')?.select(), 30);
  };
  function paintTile() {
    const pill = document.querySelector('#botReplyCard em'); if (!pill) return;
    const on = rows.filter((r) => r.enabled).length;
    pill.textContent = on ? on + ' on' : 'Setup';
    pill.className = on ? 'ok' : '';
  }
  $('#brReload').onclick = () => load(bot);
  $('#brSave').onclick = save;
  const card = document.getElementById('botReplyCard');
  if (card) card.onclick = () => { modal.open(); if (!loaded) load(''); else { paintBots(); paintAll(); } };
})();
</script>

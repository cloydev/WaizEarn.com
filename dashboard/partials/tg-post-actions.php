<?php
/**
 * Manage a published post — window.TGP.open(post, onChange) (2026-09-23).
 *
 * Everything Telegram still allows after a post has gone out, per destination:
 * pin or unpin it, fix the wording, remove it, or copy it into a channel that
 * never got it. Mounted next to the schedules list (tg-schedules.php), which
 * shows the Manage button on published posts.
 * Backend: api/announcements.php → shared/bot-posts.php.
 */
if (!defined('WAIZ_TGP_LOADED')):
define('WAIZ_TGP_LOADED', true);
?>
<div class="dash-modal cm-modal" id="tgpModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog md" role="dialog" aria-modal="true" aria-labelledby="tgpHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>PUBLISHED POST</span><h3 id="tgpHead">Manage post</h3></div>
    <button type="button" class="cm-ib" id="tgpReload" aria-label="Reload"></button>
    <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="tgpX"></button></header>
  <div class="cm-body" id="tgpBody"></div>
</section></div>
<script>
(() => {
  if (!window.CM) return;
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const API = <?= json_encode(dashApiUrl('announcements.php')) ?>;
  const { esc, ico, nf } = CM;
  const $ = (s, r = document) => r.querySelector(s);
  const qa = (s, r = document) => [...r.querySelectorAll(s)];
  const post = (fields) => { const fd = new FormData(); fd.append('csrf_token', CSRF); Object.entries(fields).forEach(([k, v]) => fd.append(k, typeof v === 'object' ? JSON.stringify(v) : v)); return CM.must(API, fd, { timeout: 90000 }); };

  let P = null, rows = [], picked = new Set(), destinations = [], onChange = null, editing = false;
  const modal = CM.modal($('#tgpModal'));
  $('#tgpX').innerHTML = ico('x'); $('#tgpReload').innerHTML = ico('sync');

  async function load() {
    $('#tgpBody').innerHTML = '<div class="cm-skel"><i></i><i></i></div>';
    try {
      const j = await post({ action: 'post_deliveries', id: P.id });
      rows = j.deliveries || [];
      picked = new Set(rows.filter((r) => r.can_manage).map((r) => r.chat_id));
      paint();
    } catch (e) { $('#tgpBody').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; }
  }

  function chatRow(r) {
    const state = r.status === 'deleted' ? ['mute', 'trash', 'Removed'] : r.can_manage ? (r.pinned ? ['ok', 'key', 'Pinned'] : ['ok', 'check', 'Published']) : r.status === 'failed' ? ['bad', 'alert', 'Failed'] : ['warn', 'info', 'No message id'];
    return `<label class="cm-li${r.can_manage ? ' clickable' : ' is-off'}">
      ${r.can_manage ? `<span class="cm-switch"><input type="checkbox" data-pick="${r.chat_id}" ${picked.has(r.chat_id) ? 'checked' : ''}><i></i></span>` : ico(r.chat_type === 'channel' ? 'channel' : 'users')}
      <div class="cm-li-main"><b>${esc(r.title)}</b><small>${r.username ? `<span>@${esc(r.username)}</span>` : ''}${r.sent_at ? `<span>${ico('clock')}${esc(CM.when(r.sent_at))}</span>` : ''}${r.delete_expired ? `<span>${ico('alert')}older than 48 h — cannot be deleted</span>` : ''}${r.error_text ? `<span>${esc(r.error_text)}</span>` : ''}</small></div>
      <div class="cm-li-acts">${r.link ? `<a class="cm-ib" href="${esc(r.link)}" target="_blank" rel="noopener" title="Open in Telegram">${ico('ext')}</a>` : ''}<span class="cm-pill ${state[0]}">${ico(state[1])}${esc(state[2])}</span></div></label>`;
  }

  function paint() {
    const live = rows.filter((r) => r.can_manage);
    const missing = destinations.filter((d) => d.can_post && !rows.some((r) => r.chat_id === d.chat_id && r.can_manage));
    $('#tgpHead').textContent = P.title || 'Manage post';
    $('#tgpBody').innerHTML = `<div class="cm-stack">
      <p class="cm-intro">${ico('info')}<span>Acts on the message Telegram already delivered. Pick the destinations below — a bot can delete its own post for 48 hours, and needs pin rights to pin.</span></p>
      <div class="cm-lis" id="tgpRows">${rows.length ? rows.map(chatRow).join('') : `<p class="cm-empty sm">${ico('channel')}This post has no recorded deliveries.</p>`}</div>
      ${live.length ? `<div class="cm-card-f" style="justify-content:flex-start;flex-wrap:wrap">
        <button type="button" class="cm-btn" data-act="pin">${ico('key')}<span>Pin</span></button>
        <button type="button" class="cm-btn ghost" data-act="unpin">${ico('eyeoff')}<span>Unpin</span></button>
        <button type="button" class="cm-btn ghost" data-act="editopen">${ico('text')}<span>Edit wording</span></button>
        <button type="button" class="cm-btn ghost" data-act="delete" style="color:#ffa0ad">${ico('trash')}<span>Remove from Telegram</span></button>
      </div>` : ''}
      ${editing ? `<div class="cm-card" style="display:grid;gap:10px">
        <div class="cm-card-h" style="margin:0">${ico('text')}<b>Edit the published wording</b><small>changes the message in place</small></div>
        <label class="cm-f"><span>${ico('text')}Title</span><input id="tgpTitle" maxlength="160" value="${esc(P.title || '')}"></label>
        <label class="cm-f"><span>${ico('msg')}Message</span><textarea id="tgpBodyText" rows="5" maxlength="3000">${esc(P.description || '')}</textarea></label>
        <div class="cm-card-f"><button type="button" class="cm-btn ghost" data-act="editcancel">${ico('x')}<span>Cancel</span></button>
          <button type="button" class="cm-btn primary" data-act="edit">${ico('check')}<span>Update in Telegram</span></button></div></div>` : ''}
      ${missing.length ? `<div class="cm-card" style="display:grid;gap:8px">
        <div class="cm-card-h" style="margin:0">${ico('forward')}<b>Send it somewhere else</b><small>the same post, copied as new</small></div>
        <div class="cm-sw-grid">${missing.map((d) => `<label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-into="${d.chat_id}"><i></i></span><span><b>${esc(d.title)}</b><small>${esc(d.chat_type)}${d.username ? ' · @' + esc(d.username) : ''}</small></span></label>`).join('')}</div>
        <div class="cm-card-f"><button type="button" class="cm-btn" data-act="copy">${ico('send')}<span>Copy there</span></button></div></div>` : ''}
      <p class="cm-msg" id="tgpMsg" role="status"></p></div>`;
    qa('#tgpBody [data-pick]').forEach((c) => c.onchange = () => { c.checked ? picked.add(Number(c.dataset.pick)) : picked.delete(Number(c.dataset.pick)); });
    qa('#tgpBody [data-act]').forEach((b) => b.onclick = () => act(b, b.dataset.act));
  }

  async function act(trigger, action) {
    if (action === 'editopen') { editing = true; paint(); return; }
    if (action === 'editcancel') { editing = false; paint(); return; }
    const chat_ids = [...picked];
    if (action !== 'copy' && !chat_ids.length) { CM.status($('#tgpMsg'), 'error', 'Pick at least one destination first.'); return; }
    const fields = { action: 'post_action', id: P.id, post_action: action, chat_ids };
    if (action === 'edit') {
      fields.post_action = 'edit';
      fields.title = $('#tgpTitle').value.trim();
      fields.body = $('#tgpBodyText').value.trim();
      if (!fields.title) { CM.status($('#tgpMsg'), 'error', 'The post still needs a title.'); return; }
    }
    if (action === 'copy') {
      fields.into = qa('#tgpBody [data-into]:checked').map((c) => Number(c.dataset.into));
      if (!fields.into.length) { CM.status($('#tgpMsg'), 'error', 'Choose where to send it.'); return; }
    }
    const confirmFor = {
      delete: { tone: 'danger', icon: 'trash', kicker: 'REMOVE', title: 'Remove this post from Telegram?', message: 'Members lose it from the chat. This cannot be undone, and a bot can only do it within 48 hours.', confirmText: 'Remove' },
      copy: { tone: 'warn', icon: 'send', kicker: 'SEND', title: 'Copy this post to the chosen destinations?', message: 'It is published there immediately, exactly as it looks now.', confirmText: 'Copy there' },
    }[action] || null;
    const out = await CM.run({ trigger, confirm: confirmFor,
      label: { pin: 'Pinning', unpin: 'Unpinning', delete: 'Removing', edit: 'Updating', copy: 'Copying' }[action] || 'Working',
      done: { pin: 'Pinned', unpin: 'Unpinned', delete: 'Removed', edit: 'Updated', copy: 'Copied' }[action] || 'Done',
      fail: 'Telegram refused', task: () => post(fields) });
    if (!out.ok) { if (out.error) CM.status($('#tgpMsg'), 'error', out.error.message); return; }
    if (action === 'edit') { P.title = fields.title; P.description = fields.body; editing = false; }
    rows = out.result.deliveries || rows;
    picked = new Set(rows.filter((r) => r.can_manage).map((r) => r.chat_id));
    paint();
    CM.status($('#tgpMsg'), out.result.problems && out.result.problems.length ? 'warn' : 'ok', out.result.message || 'Done.');
    if (onChange) onChange();
  }

  $('#tgpReload').onclick = load;
  window.TGP = {
    open(postRow, opts = {}) {
      P = { id: Number(postRow.id), title: String(postRow.title || ''), description: String(postRow.description || '') };
      destinations = opts.destinations || [];
      onChange = opts.onChange || null;
      editing = false;
      modal.open(); load();
    },
  };
})();
</script>
<?php endif; ?>

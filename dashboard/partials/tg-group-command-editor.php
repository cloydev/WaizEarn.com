<?php
/** Rich replies for one group, using the shared command-manager controls. */
if (!defined('WAIZ_GCE_LOADED')):
define('WAIZ_GCE_LOADED', true);
?>
<div class="dash-modal cm-modal" id="gceModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="gceHead" tabindex="-1">
  <header class="cm-top"><button type="button" class="cm-ib" data-cm-dismiss aria-label="Back to group replies" id="gceBack"></button><div class="cm-top-id"><span id="gceKicker">EDIT GROUP REPLY</span><h3 id="gceHead"></h3></div><span class="cm-grow"></span><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close editor" id="gceX"></button></header>
  <div class="cm-body" id="gceBody"></div>
  <footer class="cm-foot"><span class="cm-msg" id="gceMsg" role="status"></span><button type="button" class="cm-btn ghost" id="gceTest"></button><button type="button" class="cm-btn ghost" data-cm-dismiss>Cancel</button><button type="button" class="cm-btn primary" id="gceSave"></button></footer>
</section></div>
<style>
#gceModal .cm-form{display:grid;gap:14px;min-width:0}
#gceModal .cm-mgrid{grid-template-columns:repeat(3,minmax(0,1fr))}
#gceModal .cm-mtile.add{min-height:96px;width:100%;aspect-ratio:auto;border-style:dashed}
#gceModal .cm-mtile:not(.add){max-height:140px;aspect-ratio:auto;min-height:96px}
#gceModal .cm-mtile img,#gceModal .cm-mtile video{object-fit:contain}
#gceModal.is-saving .modal-backdrop{pointer-events:none}
#gceModal .cm-f-top{align-items:end}
#gceModal [hidden]{display:none!important}
#gceModal .gce-fwd-row{display:flex;gap:8px;align-items:center;min-width:0}
#gceModal .gce-fwd-row input{flex:1;min-width:0}
#gceModal .gce-fwd-row .cm-btn{flex:none}
#gceModal .gce-fwd-note{display:block;margin-top:6px;font-size:12px;line-height:1.45;color:var(--muted,#8a94a6)}
#gceModal .gce-fwd-note.ok{color:var(--ok,#1f9d61)}
#gceModal .gce-fwd-note.warn{color:var(--warn,#b7791f)}
#gceModal .gce-fwd-note.bad{color:var(--bad,#d64545)}
#gceModal .gce-replace{display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid var(--line,rgba(140,150,180,.3));border-radius:12px;cursor:pointer}
#gceModal .gce-replace input{margin-top:3px;width:18px;height:18px;flex:none}
#gceModal .gce-replace b{display:block;font-size:13.5px}
#gceModal .gce-replace small{display:block;margin-top:2px;font-size:12px;line-height:1.45;color:var(--muted,#8a94a6)}
</style>
<script>
(() => {
  if (!window.CM || window.GCE) return;
  const {esc,ico} = CM, $ = s => document.querySelector(s);
  const UPLOAD = <?= json_encode(dashApiUrl('start-cards.php')) ?>;
  const DEST = <?= json_encode(dashApiUrl('destinations.php')) ?>;
  // Up to five images / videos per reply (two or more go as one album) and an optional channel post to forward — 2026-11-14.
  const MEDIA_MAX = 5;
  const mediaOf = (row) => (Array.isArray(row.media) ? row.media : (row.media_path ? [{path: row.media_path, type: row.media_type}] : []))
    .filter((m) => m && m.path).slice(0, MEDIA_MAX);
  const postLink = (s) => /^(https?:\/\/)?(www\.)?(t|telegram)\.me\/(c\/\d+|s\/[A-Za-z][A-Za-z0-9_]{3,31}|[A-Za-z][A-Za-z0-9_]{3,31})(\/\d+)+\/?(\?.*)?$/i.test(String(s || '').trim());
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const host = $('#gceModal');
  let d, options, picker, keyboard, busy = false, lastField = 'gceText';
  const modal = CM.modal(host, {onSave: () => save(), onClose: () => { picker?.reset([]); options?.onClose?.(); }});
  $('#gceBack').innerHTML = ico('back'); $('#gceX').innerHTML = ico('x');
  $('#gceSave').innerHTML = ico('check') + 'Save'; $('#gceTest').innerHTML = ico('send') + 'Test';
  host.addEventListener('keydown', e => { if (busy && (e.key === 'Escape' || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's'))) { e.preventDefault(); e.stopImmediatePropagation(); } }, true);
  function changed() { modal.dirty = true; $('#gceTest').disabled = true; CM.status($('#gceMsg'), '', ''); preview(); }
  function preview() {
    const fill = s => String(s || '').replace(/\{name\}/g,'Juan').replace(/\{username\}/g,'@juan_dc').replace(/\{chat\}/g,options.title).replace(/\{invite_link\}|\{start\}/g,'https://t.me/' + options.username + '?startapp=your_invite').replace(/\{share\}/g,'https://t.me/' + options.username + '?start=share').replace(/\{commands\}/g,(options.helpCommands || '').replace(/^\/help — [^\n]*/, () => '/help — ' + (d.description || 'Show commands and rules').replace(/[\r\n]/g,' '))).replace(/\{rules\}/g,options.helpRules || '').replace(/\{date\}/gi,() => CM.dateToken());
    $('#gceHead').textContent = (options.isAuto ? d.label || 'Automatic reply' : '/' + (d.command || '…')) + ' · ' + options.title;
    const length = d.title.length + d.reply_text.length + (d.title && d.reply_text ? 2 : 0);
    $('#gceCount').textContent = length + ' / 4000';
    CM.preview($('#gcePreview'), {slug:options.bot, label:options.title, context:'@' + options.username + (options.isAuto ? ' · automatic group reply' : options.privateReplies ? ' · private reply' : ' · group reply'), command:options.isAuto ? (d.keywords?.[0] || options.topics?.[d.topic] || 'Member question') : '/' + (d.command || 'command'), title:d.title ? fill(d.title) : null, body:fill(d.reply_text), media:picker?.first(), mediaCount:picker?.count() || 0, buttons:keyboard?.get() || [], columns:keyboard?.columns() || 1, note:options.isAuto ? (d.enabled ? 'On when automatic replies are enabled. Moderation and cooldowns apply.' : 'Off — this reply will not be sent.') : 'Share invite opens your private bot chat. Open app launches your own app session.'});
  }
  function paint() {
    $('#gceKicker').textContent = options.isAuto ? 'AUTOMATIC GROUP REPLY' : options.isNew ? 'NEW GROUP REPLY' : 'EDIT GROUP REPLY';
    const tokens = options.isHelp || options.isRules ? ['{name}','{username}','{chat}','{commands}','{rules}','{start}','{share}','{date}'] : ['{name}','{username}','{chat}','{start}','{share}','{date}'];
    $('#gceBody').innerHTML = `<div class="cm-edit"><form class="cm-form" id="gceForm" autocomplete="off" novalidate>
      <div class="cm-f-top">${options.isAuto ? `<label class="cm-f"><span>${ico('text')}Reply name</span><input id="gceLabel" maxlength="100" value="${esc(d.label || '')}" placeholder="How to earn"></label>` : `<label class="cm-f"><span>${ico('list')}Command</span><div class="cm-name"><b>/</b><input id="gceName" maxlength="32" value="${esc(d.command)}" spellcheck="false" autocapitalize="off" aria-label="Command name" ${options.isHelp || options.isRules ? 'disabled' : ''}></div></label>`}${options.isHelp ? '<span class="cm-chip">Always on while group replies are on</span>' : `<label class="cm-switch"><input id="gceOn" type="checkbox" ${d.enabled ? 'checked' : ''}><i></i><span>On</span></label>`}</div>
      ${options.isAuto ? `<label class="cm-f"><span>Detect messages by</span><select id="gceMatch">${[['topic','Common English / Tagalog question'],['contains','Contains a whole phrase'],['exact','Exact message'],['starts','Starts with a phrase']].map(([v,l])=>`<option value="${v}" ${d.match_mode===v?'selected':''}>${l}</option>`).join('')}</select></label><label class="cm-f" id="gceTopicField" ${d.match_mode==='topic'?'':'hidden'}><span>Question topic</span><select id="gceTopic">${Object.entries(options.topics || {}).map(([v,l])=>`<option value="${v}" ${d.topic===v?'selected':''}>${esc(l)}</option>`).join('')}</select></label><label class="cm-f" id="gceWordsField" ${d.match_mode==='topic'?'hidden':''}><span>Trigger phrases · one per line</span><textarea id="gceWords" rows="3" placeholder="how to earn&#10;paano kumita">${esc((d.keywords || []).join('\n'))}</textarea><em>Whole phrases ignore case and punctuation. Custom phrases run before common question topics.</em></label>` : ''}
      <label class="cm-f"><span>${ico('text')}Title <em class="req">required unless a post is forwarded</em></span><input id="gceTitle" maxlength="160" value="${esc(d.title)}" placeholder="Hi {name}! 👋" required></label>
      ${options.isAuto ? '' : `<label class="cm-f"><span>${ico('list')}Menu description <em>uses the title when empty</em></span><input id="gceDescription" maxlength="100" value="${esc(d.description)}" placeholder="Shown beside this command in Telegram"></label>`}
      <label class="cm-f"><span>${ico('msg')}Message <em id="gceCount"></em></span><textarea id="gceText" rows="7" maxlength="4000" placeholder="Write a helpful group reply">${esc(d.reply_text)}</textarea></label>
      <div class="cm-tokens">${tokens.map(t=>`<button type="button" class="cm-chip" data-gce-token="${t}">${ico(t === '{share}' ? 'share' : t === '{date}' ? 'calendar' : (t === '{commands}' || t === '{rules}' ? 'list' : 'user'))}${t}</button>`).join('')}</div>
      <div class="cm-f"><span>${ico('share')}Forward a channel post <em>optional</em></span>
        <div class="gce-fwd-row"><input id="gceForward" maxlength="300" inputmode="url" spellcheck="false" autocomplete="off" value="${esc(d.forward_link || '')}" placeholder="https://t.me/waizearn/123" aria-describedby="gceFwdNote"><button type="button" class="cm-btn ghost" id="gceFwdCheck">${ico('check')}Check</button></div>
        <small class="gce-fwd-note" id="gceFwdNote">The bot forwards this post first — the whole album when it is one — then sends the title and message below (both optional when a post is set). In Telegram: open the post › Copy link.</small></div>
      <div id="gceMedia"></div><div id="gceButtons"></div>
      ${options.isAuto ? `<label class="gce-replace"><input type="checkbox" id="gceReplace" ${Number(d.replace)?'checked':''}><span><b>Replace the previous answer</b><small>The bot deletes its last copy of this reply in the group, then posts the new one — the chat never fills up with repeats.</small></span></label>` : ''}
      <p class="cm-hint">${options.isAuto ? `Sent as a reply to the matching member message in ${esc(options.title || 'this group')}. With a channel post set, the bot forwards that post first. Long descriptions follow the image or video in a separate message.` : options.privateReplies ? (options.isHelp || options.isRules ? 'This reply is sent privately. Use {commands} and {rules} for the current list and rules. Your saved text is used as written; these tokens are optional.' : `This Group command answers privately in @${esc(options.username)}. The group shows a short reminder.`) : (options.isHelp ? 'Use {commands} and {rules} to insert the enabled group commands and current moderation rules whenever /help is sent. Remove either token if you want a fully custom reply.' : `Available only in this group through @${esc(options.username)}.`)}</p>
      </form><aside class="cm-side"><div class="cm-phone" id="gcePreview"></div></aside></div>`;
    picker = CM.mediaPicker($('#gceMedia'), {max:MEDIA_MAX, saved:mediaOf(d).map((m) => ({url:CM.media(m.path), kind:m.type, path:m.path})), accept:'image/jpeg,image/png,image/webp,video/mp4,video/quicktime', videoMb:45, live:true, onChange:changed});
    keyboard = CM.buttons($('#gceButtons'), {value:d.buttons, columns:d.button_columns, types:['open_app','tutorial','share_invite','link'], bots:()=> (options.bots || []).filter((b) => b.slug !== options.bot), self:()=> (options.bots || []).find((b) => b.slug === options.bot) || {slug:options.bot}, onChange:changed});
    for (const [id,key] of [['gceName','command'],['gceTitle','title'],['gceDescription','description'],['gceText','reply_text']]) {
      if (!$('#' + id)) continue;
      $('#' + id).oninput = e => { d[key] = e.target.value; changed(); };
    }
    if (options.isAuto) {
      $('#gceLabel').oninput = e => {d.label=e.target.value;changed();};
      $('#gceWords').oninput = e => {d.keywords=e.target.value.split('\n').map(w=>w.trim()).filter(Boolean);changed();};
      $('#gceTopic').onchange = e => {d.topic=e.target.value;changed();};
      if ($('#gceReplace')) $('#gceReplace').onchange = e => { d.replace = e.target.checked ? 1 : 0; changed(); };
      $('#gceMatch').onchange = e => {d.match_mode=e.target.value;$('#gceTopicField').hidden=d.match_mode!=='topic';$('#gceWordsField').hidden=d.match_mode==='topic';changed();};
      d.topic = $('#gceTopic').value;
    }
    if ($('#gceOn')) {
      $('#gceOn').onchange = e => { d.enabled = e.target.checked ? 1 : 0; e.target.parentElement.querySelector('span').textContent = d.enabled ? 'On' : 'Off'; changed(); };
      $('#gceOn').parentElement.querySelector('span').textContent = d.enabled ? 'On' : 'Off';
    }
    $('#gceForward').oninput = (e) => { d.forward_link = e.target.value.trim(); fwdNote('', ''); changed(); };
    $('#gceFwdCheck').onclick = () => checkPost();
    for (const id of ['gceTitle','gceText']) $('#' + id).onfocus = () => { lastField = id; };
    host.querySelectorAll('[data-gce-token]').forEach(b => b.onclick = () => {
      const el = $('#' + lastField), a = el.selectionStart ?? el.value.length, z = el.selectionEnd ?? a;
      el.setRangeText(b.dataset.gceToken, a, z, 'end'); el.focus(); el.dispatchEvent(new Event('input'));
    });
    $('#gceForm').onsubmit = e => { e.preventDefault(); save(); };
    $('#gceTest').disabled = !!options.isNew || options.canTest === false;
    $('#gceTest').hidden = !!options.isAuto;
    preview();
  }
  function fail(message, id) { CM.status($('#gceMsg'),'error',message); if (id) $(id).focus(); }
  const FWD_HELP = 'The bot forwards this post first — the whole album when it is one — then sends the title and message below (both optional when a post is set). In Telegram: open the post › Copy link.';
  function fwdNote(cls, text) { const n = $('#gceFwdNote'); if (!n) return; n.className = 'gce-fwd-note' + (cls ? ' ' + cls : ''); n.textContent = text || FWD_HELP; }
  /** Ask the server whether the bot has seen the post (and whether it is an album) — nothing is sent. */
  async function checkPost() {
    const link = String(d?.forward_link || '').trim();
    if (!link) return fwdNote('warn', 'Paste a channel post link first.');
    if (!postLink(link)) return fwdNote('bad', 'That is not a channel post link. It looks like https://t.me/waizearn/123.');
    const btn = $('#gceFwdCheck'); btn.disabled = true; fwdNote('', 'Checking…');
    try {
      const fd = new FormData(); fd.append('operation', 'channel_link_check'); fd.append('csrf_token', CSRF); fd.append('link', link);
      const r = await CM.must(DEST, fd, {timeout: 20000});
      fwdNote(!r.ok ? 'bad' : r.seen ? 'ok' : 'warn', r.message || '');
    } catch (e) { fwdNote('bad', e.message); }
    finally { if (btn.isConnected) btn.disabled = false; }
  }
  async function save() {
    if (busy || !d) return;
    d.command = String(d.command || '').trim().toLowerCase().replace(/^\/+/, '');
    d.title = d.title.trim(); d.reply_text = d.reply_text.trim();
    if (options.isAuto) {
      d.label=String(d.label || '').trim();
      if (!d.label) return fail('Give this reply a name.','#gceLabel');
      if (d.match_mode!=='topic' && !d.keywords?.length) return fail('Add at least one trigger phrase.','#gceWords');
    } else if (!/^[a-z][a-z0-9_]{0,31}$/.test(d.command)) return fail('Use a command name of 1–32 letters, numbers or underscores, starting with a letter.','#gceName');
    if (d.command === 'help' && !options.isHelp) return fail('Edit the built-in /help reply from the top of the group replies list.','#gceName');
    if (options.isHelp) { d.command='help'; d.enabled=1; }
    if (options.isRules) d.command='rules';
    d.forward_link = String(d.forward_link || '').trim();
    if (d.forward_link && !postLink(d.forward_link)) return fail('Paste a channel post link, like https://t.me/waizearn/123.','#gceForward');
    if (!d.title && !d.forward_link) return fail('Add a title for this reply, or a channel post to forward.','#gceTitle');
    if ((d.title + (d.reply_text ? '\n\n' + d.reply_text : '')).length > 4000) return fail('Keep the title and message within 4000 characters.','#gceText');
    if (!options.isAuto && /\r|\n/.test(d.description)) return fail('Use a single line for the menu description.','#gceDescription');
    const err = keyboard.validate(); if (err) { keyboard.mark(err); return fail(err.message); }
    busy = true; host.classList.add('is-saving'); $('#gceForm').inert = true;
    host.querySelectorAll('header button,footer button').forEach(b=>b.disabled=true);
    try {
      // Kept files first (in order), then the new ones, uploaded one by one. The first also fills media_path for
      // older readers of the card.
      const kept = picker.saved().filter((m) => m.path).map((m) => ({path: m.path, type: m.kind === 'video' ? 'video' : 'image'}));
      const files = picker.files(), uploaded = [];
      for (let i = 0; i < files.length; i++) {
        CM.status($('#gceMsg'),'', files.length > 1 ? `Uploading media ${i + 1} of ${files.length}…` : 'Uploading media…');
        const data = new FormData(); data.append('operation','upload_media'); data.append('bot', options.bot); data.append('csrf_token',CSRF); data.append('media',files[i]);
        const result = await CM.must(UPLOAD, data, {timeout:120000});
        uploaded.push({path: result.media_path, type: result.media_type});
      }
      d.media = [...kept, ...uploaded].slice(0, MEDIA_MAX);
      d.media_path = d.media[0]?.path || ''; d.media_type = d.media[0]?.type || 'none';
      if (uploaded.length) picker.reset(d.media.map((m) => ({url: CM.media(m.path), kind: m.type, path: m.path})));
      d.buttons = keyboard.get(); d.button_columns = keyboard.columns();
      if (!options.isAuto) d.description = d.description.trim() || d.title.replace(/\s+/g,' ').slice(0,100);
      CM.status($('#gceMsg'),'','Saving reply…');
      const ok = await options.onSave(structuredClone(d));
      if (!ok) throw new Error('The reply could not be saved. Check the group settings and try again.');
      modal.dirty = false; await modal.close(true);
    } catch (e) { fail(e.message); }
    finally { busy=false; host.classList.remove('is-saving'); $('#gceForm').inert=false; host.querySelectorAll('header button,footer button').forEach(b=>b.disabled=false); $('#gceTest').disabled=modal.dirty || !!options.isNew || options.canTest === false; }
  }
  $('#gceSave').onclick = save;
  $('#gceTest').onclick = async () => {
    if (modal.dirty || busy) return;
    busy=true; host.classList.add('is-saving');
    host.querySelectorAll('header button,footer button').forEach(b=>b.disabled=true);
    try {
      const out=await options.onTest?.(options.row.command, $('#gceTest'));
      if (out?.ok) CM.status($('#gceMsg'),'ok',options.privateReplies ? 'Opened the saved command in your private bot chat.' : 'Saved reply sent to this group.');
      else if (out?.error) fail(out.error.message);
    } finally { busy=false; host.classList.remove('is-saving'); host.querySelectorAll('header button,footer button').forEach(b=>b.disabled=false); }
  };
  window.GCE = { open(opts) {
    if (busy) return;
    options=opts; d=structuredClone(opts.row);
    d.title = d.title || ''; d.reply_text = d.reply_text || ''; d.buttons=d.buttons || []; d.enabled=Number(d.enabled) ? 1 : 0;
    d.forward_link = d.forward_link || ''; d.media = mediaOf(d);
    picker=null; keyboard=null; lastField='gceText'; modal.dirty=false;
    paint(); modal.open(); CM.status($('#gceMsg'),'','');
    if (opts.isNew) { modal.dirty=true; $(opts.isAuto ? '#gceLabel' : '#gceName').focus(); }
  }};
})();
</script>
<?php endif; ?>

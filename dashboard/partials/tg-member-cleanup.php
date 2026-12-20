<?php if (!defined('WAIZ_TGM_LOADED')): define('WAIZ_TGM_LOADED', true); ?>
<div class="dash-modal cm-modal" id="tgmModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="tgmTitle" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>WAIZEARN CHAT</span><h3 id="tgmTitle">Delete a member’s messages</h3></div><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="tgmClose"></button></header>
  <div class="cm-body">
    <!-- Owner 2026-11-26: "admin can select all members instead of a member's ID" — All members wipes every message (nobody banned). -->
    <div class="cm-tabs" role="tablist" aria-label="Whose messages" id="tgmMode"><button type="button" role="tab" class="on" aria-selected="true" data-tgm-mode="one">One member</button><button type="button" role="tab" aria-selected="false" data-tgm-mode="all">All members</button></div>
    <div id="tgmAll" hidden><p class="cm-hint">Every member’s messages in General and all topics — admins’ and bots’ too — like a new group. Nobody is banned. Telegram keeps messages older than 48 hours.</p>
      <button type="button" class="cm-btn danger" id="tgmWipe" style="margin-top:12px">Wipe all messages…</button></div>
    <div id="tgmOne"><p class="cm-hint">Choose the exact member. Telegram will permanently ban them and delete their messages in this group. Admins and bots are protected.</p>
    <form id="tgmLookup" style="display:grid;gap:12px;margin-top:12px"><label class="cm-f"><span>Telegram user ID</span><input name="user_id" inputmode="numeric" pattern="[1-9][0-9]*" maxlength="16" required autocomplete="off" placeholder="Numeric user ID"></label>
    <p class="cm-hint">Enter the member’s numeric Telegram ID. Private /id shows your own ID. For a spam post with an unknown sender ID, a group admin can reply to that post with /ban_spam to ban its sender and revoke their messages.</p><button type="submit" class="cm-btn primary">Look up member</button></form>
    <div id="tgmMember" style="margin-top:16px" aria-live="polite"></div></div>
  </div><footer class="cm-foot"><span class="cm-msg" id="tgmMessage" role="status"></span><button type="button" class="cm-btn danger" id="tgmDelete" disabled>Delete messages & ban member</button></footer>
</section></div>
<script>
(() => {
  if (!window.CM) return;
  const $ = s => document.querySelector(s), { esc, ico } = CM;
  const DEST = <?= json_encode(dashApiUrl('destinations.php')) ?>, CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const post = (operation, fields = {}) => CM.must(DEST, { operation, bot: 'company', chat_id: '-1004416172735', csrf_token: CSRF, ...fields }, { timeout: 90000 });
  let selected = null, confirmation = '', busy = false;
  const modal = CM.modal($('#tgmModal'));
  $('#tgmClose').innerHTML = ico('x');
  function reset() { selected = null; confirmation = ''; $('#tgmMember').textContent = ''; $('#tgmDelete').disabled = true; }
  $('#tgmLookup').user_id.oninput = reset;
  $('#tgmLookup').onsubmit = async event => {
    event.preventDefault(); if (busy) return;
    reset(); busy = true; const button = event.currentTarget.querySelector('button'); button.disabled = true;
    const requestedId = $('#tgmLookup').user_id.value.trim();
    CM.status($('#tgmMessage'), 'info', 'Verifying the member and bot permissions…');
    try {
      const response = await post('member_cleanup_preview', { user_id: requestedId });
      if ($('#tgmLookup').user_id.value.trim() !== requestedId) { CM.status($('#tgmMessage'), 'warn', 'The ID changed. Look up the member again.'); return; }
      selected = response.member; confirmation = response.confirmation;
      $('#tgmMember').innerHTML = `<div class="cm-card"><b>${esc(selected.name)}</b><p>${selected.username ? '@' + esc(selected.username) + ' · ' : ''}User ID: ${esc(selected.id)}</p><p class="cm-hint">All messages from this member will be targeted, including ordinary messages they sent.</p></div>`;
      $('#tgmDelete').disabled = false; CM.status($('#tgmMessage'), 'info', 'Check the name and ID before continuing.');
    } catch (error) { CM.status($('#tgmMessage'), 'error', error.message); }
    finally { busy = false; button.disabled = false; }
  };
  $('#tgmDelete').onclick = async () => {
    if (busy || !selected || !confirmation) return;
    busy = true; const target = { ...selected }, ticket = confirmation;
    $('#tgmDelete').disabled = true;
    $('#tgmLookup').user_id.disabled = true;
    $('#tgmLookup').querySelector('button').disabled = true;
    try {
      const ok = await CM.confirm({ tone: 'danger', icon: 'broom', title: 'Delete messages and ban ' + target.name + '?',
        message: 'User ID ' + target.id + '. Permanently bans this member in WAIZEARN CHAT and asks Telegram to delete all their messages, including older posts and ordinary messages. This cannot be undone. Other members’ messages are not targeted.', confirmText: 'Delete & ban this member' });
      if (!ok) return;
      CM.status($('#tgmMessage'), 'info', 'Sending this member cleanup to Telegram…');
      const response = await post('member_cleanup', { user_id: target.id, confirmation: ticket });
      reset(); CM.status($('#tgmMessage'), 'ok', response.message);
    } catch (error) { CM.status($('#tgmMessage'), 'error', error.message); }
    finally { busy = false; $('#tgmDelete').disabled = !selected; $('#tgmLookup').user_id.disabled = false; $('#tgmLookup').querySelector('button').disabled = false; }
  };
  // One member (ID → ban + delete) or All members (wipe every message, nobody banned — tg-group-wipe.php).
  const mode = (m) => {
    document.querySelectorAll('[data-tgm-mode]').forEach((b) => { const on = b.dataset.tgmMode === m; b.classList.toggle('on', on); b.setAttribute('aria-selected', String(on)); });
    $('#tgmOne').hidden = m !== 'one'; $('#tgmAll').hidden = m !== 'all'; $('#tgmDelete').hidden = m !== 'one';
    CM.status($('#tgmMessage'), 'info', '');
  };
  document.querySelectorAll('[data-tgm-mode]').forEach((b) => b.addEventListener('click', () => { if (!busy) mode(b.dataset.tgmMode); }));
  $('#tgmWipe').onclick = () => {
    if (!window.TGW) { CM.status($('#tgmMessage'), 'error', 'Reload the page and try again.'); return; }
    modal.close(true); TGW.open({ bot: 'company', chat_id: '-1004416172735', title: 'WAIZEARN CHAT' });
  };
  window.TGM = { open: () => { if (!busy) { reset(); $('#tgmLookup').reset(); mode('one'); CM.status($('#tgmMessage'), 'info', ''); } modal.open(); } };
})();
</script>
<?php endif; ?>

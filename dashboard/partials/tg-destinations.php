<?php
/**
 * Groups & channels — one component, two homes: the Groups & channels tab
 * (inline) and Telegram posts › Destinations (modal). window.TGD.mount(el).
 *
 * A destination is a (chat, bot) pair: the same chat can be verified under two
 * bots, each with its own switches, so a post never goes out twice. Switches
 * that need an admin right the bot lacks are shown locked, never as a toggle
 * that silently does nothing. Backend: api/destinations.php (list, switches,
 * unlink) + api/announcements.php (add, check).
 */
if (!defined('WAIZ_TGD_LOADED')):
define('WAIZ_TGD_LOADED', true);
$tgdRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
?>
<script>
(() => {
  if (!window.CM) return;
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const DEST = <?= json_encode(dashApiUrl('destinations.php')) ?>, ANN = <?= json_encode(dashApiUrl('announcements.php')) ?>;
  const { esc, ico, nf } = CM;
  const SWITCHES = [
    ['active', 'Receive posts', 'Posts and campaigns reach this chat', null, 'send'],
    ['receipt_enabled', 'Payout receipts', 'Approved cash-outs post proof here', 'can_post', 'receipt'],
    ['auto_delete_join', 'Clear join notices', '“X joined” service messages', 'can_delete_messages', 'broom'],
    ['auto_delete_left', 'Clear leave notices', '“X left” service messages', 'can_delete_messages', 'broom'],
    ['auto_delete_forwards', 'Remove outside forwards', 'Deletes posts forwarded from outside Waiz Earn with a short warning; posts from your connected channels, groups and bots stay, and nobody is ever banned for forwarding', 'can_delete_messages', 'broom'],
    ['auto_delete_buttons', 'Remove outside button posts', 'Deletes button and inline-bot posts from outside Waiz Earn with a short warning; our own invite cards stay; admins are exempt', 'can_delete_messages', 'shield'],
    ['bot_only', 'Bot-only chat', 'Deletes regular member posts; admins and bot posts remain', 'can_delete_messages', 'lock'],
    ['auto_delete_links', 'Clear link posts', 'Removes member links according to this chat’s link policy', 'can_delete_messages', 'shield'],
    // Groups with topics run by @waizearn_bot only (2026-11-26).
    ['general_admin_only', 'General: admins only', 'In a group with topics, member posts in General are removed with a short pointer to the topics; admins, the linked channel and its comments stay', 'can_delete_messages', 'lock'],
  ];
  // "General: admins only" belongs to @waizearn_bot's supergroups; every other row keeps its usual switches.
  const switchesFor = (r, slug) => SWITCHES.filter(([k]) => k !== 'general_admin_only' || (slug === 'company' && String(r.chat_type) === 'supergroup'));
  const annPost = (action, fields) => { const fd = new FormData(); fd.append('action', action); fd.append('csrf_token', CSRF); Object.entries(fields).forEach(([k, v]) => fd.append(k, v)); return CM.must(ANN, fd, { timeout: 40000 }); };
  const destPost = (body, options = {}) => CM.must(DEST, { ...body, csrf_token: CSRF }, { timeout: 30000, ...options });

  function mount(host, opts = {}) {
    let ROWS = [], BOTS = [], CASHOUTS = '', CHATS = {}, bot = opts.bot || '', open = '';
    const CHAT_LANGS = [['global', '🌐 Global · WaizEarn chat'], ['tagalog', '🇵🇭 Tagalog chat'], ['english', '🇬🇧 English chat'], ['indo', '🇮🇩 Indo chat'], ['russian', '🇷🇺 Russian chat']];
    host.innerHTML = '<div class="cm-skel"><i></i><i></i><i></i></div>';
    async function load() {
      try { const j = await destPost({ operation: 'list' }); ROWS = j.rows || []; BOTS = j.bots || []; CASHOUTS = j.social_cashouts || ''; CHATS = j.social_chats || {}; }
      catch (e) { host.innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; return; }
      if (!bot || !BOTS.some((b) => b.slug === bot)) bot = (BOTS.find((b) => b.ready) || BOTS[0] || {}).slug || '';
      paint(); opts.onChange && opts.onChange(ROWS);
    }
    function paint() {
      const meta = BOTS.find((b) => b.slug === bot) || { label: bot, username: bot, ready: false };
      const rows = ROWS.filter((r) => r.bot === bot);
      const ready = (r) => Number(r.active) === 1 && Number(r.can_post) === 1;
      host.innerHTML = `<div class="cm-stack" style="display:grid;gap:12px">
        <div class="cm-card" style="display:grid;gap:8px"><div class="cm-card-h"><b>PAYOUTS channel</b><small>Learnify · Hearnify · PaldEarn</small></div><p class="cm-empty sm">Join to continue asks for 3 things: Waiz Earn Community, SlumberLoot and a WaizEarn Chat language topic. PALDEARN stays a Social task with its Points. PAYOUTS (proof of payouts, formerly CASHOUTS) is never required and is not a Social task: the apps show it only in Settings and on the redeem/withdraw page. Saving its channel here is optional.</p><form class="cm-add" data-social-cashouts><select name="chat_id" aria-label="PAYOUTS channel" required><option value="">Choose a verified channel</option>${[...new Map(ROWS.filter(r=>Number(r.chat_id)<0&&ready(r)).map(r=>[String(r.chat_id),r])).values()].map(r=>`<option value="${esc(r.chat_id)}" ${String(r.chat_id)===CASHOUTS?'selected':''}>${esc(r.title||r.chat_id)} · ${esc(r.chat_id)}</option>`).join('')}</select><button type="submit" class="cm-btn primary">Save</button></form></div>
        <div class="cm-card" style="display:grid;gap:8px"><div class="cm-card-h"><b>Join a Chat · language chats</b><small>Learnify · Hearnify · PaldEarn</small></div><p class="cm-empty sm">The apps show these in Join to continue › “Select your chat language”, and @waizearn_bot sends them for /groupchats. Joining any one of them counts. Leave a language empty to hide it. Use a topic link of @waizearnchat (open the topic › Copy link, e.g. https://t.me/waizearnchat/3866), https://t.me/… or @username — add the bots to any other chat so they can verify its members. General stays for announcements: members chat in the topics.</p><form data-social-chats style="display:grid;gap:7px">${CHAT_LANGS.map(([k, label]) => `<label style="display:grid;grid-template-columns:minmax(120px,170px) 1fr;gap:8px;align-items:center;font-size:12px"><span>${esc(label)}</span><input name="${k}" value="${esc(CHATS[k] || '')}" placeholder="${k === 'global' ? 'https://t.me/waizearnchat/… (topic link)' : 'https://t.me/waizearnchat/… or @username'}" autocomplete="off" spellcheck="false"></label>`).join('')}<button type="submit" class="cm-btn primary" style="justify-self:end">Save</button></form></div>
        <div class="cm-botpick">${BOTS.map((b) => { const n = ROWS.filter((r) => r.bot === b.slug && ready(r)).length; return `<button type="button" data-bot="${esc(b.slug)}" class="${b.slug === bot ? 'on' : ''}">${CM.logo(b.slug, b.label, 'sm')}<span><b>${esc(b.label)}</b><small>${b.ready ? n + ' ready' : 'no token'}</small></span></button>`; }).join('')}</div>
        <div class="cm-card" style="display:grid;gap:8px">
          <div class="cm-card-h" style="margin:0">${ico('plus')}<b>Add a group or channel</b><small>for @${esc(meta.username || bot)}</small></div>
          <ol class="cm-steps" style="margin:0;padding-left:18px;color:var(--muted);font-size:11.5px;line-height:1.6"><li>Add <b>@${esc(meta.username || bot)}</b> as an administrator who can post.</li><li>Enter the @username or chat ID below, then Verify.</li></ol>
          <form class="cm-add" data-add style="margin:0"><span class="cm-add-slash">${ico('channel')}</span><input name="chat" placeholder="@channel or -1001234567890" autocomplete="off" spellcheck="false" ${meta.ready ? '' : 'disabled'}><button type="submit" class="cm-btn primary" ${meta.ready ? '' : 'disabled'}>${ico('check')}<span>Verify</span></button></form>
        </div>
        <div class="cm-lis">${rows.length ? rows.map((r) => row(r, ready(r))).join('') : `<p class="cm-empty sm">${ico('channel')}Nothing connected to @${esc(meta.username || bot)} yet.</p>`}</div></div>`;
      CM.bindLogos(host);
      host.querySelector('[data-social-cashouts]').onsubmit=e=>{e.preventDefault();CM.run({trigger:e.target.querySelector('button'),label:'Saving',done:'PAYOUTS channel saved',fail:'Not saved',task:()=>destPost({operation:'social_cashouts_save',chat_id:e.target.chat_id.value}),after:load});};
      host.querySelector('[data-social-chats]').onsubmit=e=>{e.preventDefault();const links={};CHAT_LANGS.forEach(([k])=>{links[k]=e.target.elements[k].value.trim();});CM.run({trigger:e.target.querySelector('button'),label:'Saving',done:'Chat links saved',fail:'Not saved',task:()=>destPost({operation:'social_chats_save',links}),after:load});};
      host.querySelectorAll('[data-bot]').forEach((b) => b.onclick = () => { bot = b.dataset.bot; open = ''; paint(); });
      host.querySelector('[data-add]').onsubmit = (e) => { e.preventDefault(); add(e.target.chat, e.target.querySelector('button')); };
      host.querySelectorAll('[data-row]').forEach((el) => bindRow(el));
    }
    function row(r, ok) {
      const id = String(r.chat_id), expanded = open === id;
      const rowSwitches = switchesFor(r, bot);
      const onCount = rowSwitches.filter(([k]) => Number(r[k]) === 1).length;
      const needsDelete = (Number(r.welcome_enabled) === 1 && Number(r.welcome_replace) === 1) || ['auto_delete_join', 'auto_delete_left', 'auto_delete_forwards', 'ban_forwarders', 'auto_delete_buttons', 'bot_only', 'auto_delete_links', 'auto_delete_words', 'moderation_enabled', 'anti_flood'].some(k => Number(r[k]) === 1);
      const needsMute = Number(r.moderation_enabled) === 1 || Number(r.anti_flood) === 1 || Number(r.suspend_forward_spam) === 1 || Number(r.ban_forwarders) === 1;
      const pending = (needsDelete && Number(r.can_delete_messages) !== 1) || (needsMute && Number(r.can_restrict_members) !== 1);
      return `<div class="cm-li" data-row="${esc(id)}" style="grid-template-columns:auto minmax(0,1fr) auto;align-items:start">
        ${ico(String(r.chat_type) === 'channel' ? 'channel' : 'users')}
        <div class="cm-li-main"><b>${esc(r.title || r.username || id)}</b>
          <small><span>${esc(String(r.chat_type || 'chat'))}</span><span>${ico('users')}${nf(r.member_count)}</span><span>ID ${esc(id)}</span>${r.checked_at ? `<span>${ico('sync')}${esc(CM.ago(r.checked_at))}</span>` : ''}<span>${ico('check')}${onCount}/${rowSwitches.length} on</span></small>
          ${bot === 'company' && id === '-1004416172735' ? `<div style="display:grid;gap:6px;margin-top:8px"><button type="button" class="cm-btn danger" data-member-cleanup ${Number(r.can_delete_messages) === 1 && Number(r.can_restrict_members) === 1 ? '' : 'disabled'}>${ico('broom')} Delete a member’s messages</button><small>Select a member, then delete their messages and permanently ban them. Uses your existing bot.</small><button type="button" class="cm-btn danger" data-wipe ${Number(r.can_delete_messages) === 1 ? '' : 'disabled'}>${ico('broom')} Wipe all messages</button><small>Every member’s messages in General and all topics, like a new group. Nobody is banned.</small><button type="button" class="cm-btn ghost" data-repair-commands>${ico('sync')} Repair group commands</button><button type="button" class="cm-btn ghost" data-help-health>${ico('check')} Check editable replies · R5</button><small data-help-status role="status">Help with earning, withdrawals and other WaizEarn questions is answered privately.</small><button type="button" class="cm-btn ghost" data-clean-spam ${Number(r.can_delete_messages) === 1 && (!Number(r.ban_forwarders) || Number(r.can_restrict_members) === 1) ? '' : 'disabled'}>Retry recorded spam cleanup</button></div>` : ''}
          ${expanded ? `<div class="cm-sw-grid" style="margin-top:8px">${rowSwitches.map(([k, l, h, need]) => { const rights = Array.isArray(need) ? need : (need ? [need] : []); const missing = rights.filter(right => Number(r[right]) !== 1); const wrongChat = k === 'ban_forwarders' && String(r.chat_type) !== 'supergroup'; const blocked = missing.length > 0 || wrongChat; const hint = blocked ? (wrongChat ? 'Requires a supergroup' : 'Needs ' + missing.map(right => ({can_delete_messages:'Delete messages',can_restrict_members:'Restrict members',can_post:'Post messages'}[right] || right)).join(' and ')) : (k === 'auto_delete_links' && Number(r.admin_only_links) === 1 ? 'Only administrators and @waizearn_bot may post links or promotional handles' : h); return `<label class="cm-sw${blocked ? ' blocked' : ''}" title="${esc(hint)}"><span class="cm-switch"><input type="checkbox" data-sw="${k}" ${Number(r[k]) === 1 ? 'checked' : ''} ${blocked && Number(r[k]) !== 1 ? 'disabled' : ''}><i></i></span><span><b>${esc(l)}</b><small>${esc(hint)}</small></span></label>`; }).join('')}</div>` : ''}</div>
        <div class="cm-li-acts"><span class="cm-pill ${ok && !pending ? 'ok' : 'warn'}" title="${pending ? 'Moderation is waiting for administrator permissions' : ''}">${pending ? 'Needs admin rights' : (ok ? 'Ready' : 'Check bot')}</span>
          ${Number(r.receipt_enabled) === 1 ? `<button type="button" class="cm-ib on" data-test-receipt title="Send a test receipt to this chat">${ico('receipt')}</button>` : ''}
          <button type="button" class="cm-ib${Number(r.welcome_enabled) === 1 || Number(r.approve_requests) === 1 ? ' on' : ''}" data-tools title="Manage moderation, group commands, welcome and access">${ico('users')}</button>
          ${String(r.chat_type) === 'supergroup' ? `<button type="button" class="cm-ib danger" data-wipe title="Wipe all messages — General and every topic" aria-label="Wipe all messages" ${Number(r.can_delete_messages) === 1 ? '' : 'disabled'}>${ico('broom')}</button>` : ''}
          <button type="button" class="cm-ib" data-toggle title="${expanded ? 'Hide switches' : 'Switches'}">${ico(expanded ? 'up' : 'dots')}</button>
          <button type="button" class="cm-ib" data-check title="Check permissions & members">${ico('sync')}</button>
          ${Number(r.protected_connection) === 1 ? `<span class="cm-pill" title="Protected discussion connection">${ico('lock')}</span>` : `<button type="button" class="cm-ib danger" data-unlink title="Unlink from this bot">${ico('trash')}</button>`}</div></div>`;
    }
    function bindRow(el) {
      const id = el.dataset.row;
      el.querySelector('[data-toggle]').onclick = () => { open = open === id ? '' : id; paint(); };
      // Greeting new members, approving join requests and handing out invite
      // links live in their own modal (tg-group-tools.php).
      el.querySelector('[data-tools]').onclick = () => {
        const r = ROWS.find((x) => String(x.chat_id) === id && x.bot === bot);
        if (r && window.TGG) TGG.open(r, { bot, bots: BOTS, onChange: load });
        else CM.toast('warn', 'Group tools not loaded', 'Reload the page and try again.');
      };
      // A sample receipt through this bot, with Telegram's own answer when it cannot post (2026-10-23).
      el.querySelector('[data-test-receipt]')?.addEventListener('click', (e) => CM.run({ trigger: e.currentTarget, label: 'Sending', done: 'Test receipt posted', fail: 'The test receipt was not posted',
        task: () => destPost({ operation: 'test_receipt', chat_id: id, bot }), after: load }));
      el.querySelector('[data-check]').onclick = (e) => CM.run({ trigger: e.currentTarget, label: 'Checking', done: 'Refreshed', fail: 'Telegram could not verify it', task: () => annPost('destination_check', { chat_id: id, bot }), after: load });
      el.querySelector('[data-member-cleanup]')?.addEventListener('click', () => {
        if (window.TGM) TGM.open(); else CM.toast('error', 'Member cleanup unavailable', 'Reload the page and try again.');
      });
      // Wipe all messages (2026-11-26): everyone's messages in General and every topic (tg-group-wipe.php).
      el.querySelectorAll('[data-wipe]').forEach((b) => b.addEventListener('click', () => {
        const r = ROWS.find((x) => String(x.chat_id) === id && x.bot === bot);
        if (window.TGW && r) TGW.open({ bot, chat_id: id, title: r.title || r.username || id });
        else CM.toast('error', 'Wipe unavailable', 'Reload the page and try again.');
      }));
      el.querySelector('[data-repair-commands]')?.addEventListener('click', e => CM.run({ trigger: e.currentTarget, label: 'Repairing', done: 'Help guides published', fail: 'Repair incomplete',
        task: () => destPost({ operation: 'repair_group_commands', chat_id: id, bot }, { timeout: 120000 }), after: load }));
      el.querySelector('[data-help-health]')?.addEventListener('click', async e => {
        const button = e.currentTarget, status = el.querySelector('[data-help-status]'); button.disabled = true;
        status.textContent = 'Checking the live private-help handler…';
        try {
          const response = await destPost({ operation: 'command_health', chat_id: id, bot }, { timeout: 45000 });
          status.textContent = response.message;
          CM.toast(response.health.ready ? 'success' : 'warn', response.health.ready ? 'Editable replies R5 confirmed' : 'Help needs attention', response.message);
        } catch (error) { status.textContent = error.message; }
        finally { button.disabled = false; }
      });
      el.querySelector('[data-clean-spam]')?.addEventListener('click', (e) => CM.run({
        trigger: e.currentTarget, label: 'Cleaning', done: 'Cleanup completed', fail: 'Cleanup stopped',
        confirm: { tone: 'danger', icon: 'broom', title: 'Clean recorded member spam in WAIZEARN CHAT?', message: 'Deletes recorded member links, outside forwards and button posts. Nobody is banned for forwarding. Current admins and the company bot are protected.', confirmText: 'Clean spam' },
        task: async () => {
          let after = 0, through = 0, accepted = 0, banned = 0, protectedPosts = 0, failed = 0;
          for (let batch = 0; batch < 100; batch++) {
            const j = await destPost({ operation: 'cleanup_spam', chat_id: id, bot, after, through_id: through }, { timeout: 120000 });
            accepted += Number(j.accepted || 0); banned += Number(j.banned || 0); protectedPosts += Number(j.protected || 0); failed += Number(j.failed || 0);
            if (j.done) return { success: true, message: accepted || protectedPosts || failed ? `Telegram accepted cleanup for ${accepted} recorded posts; ${protectedPosts} protected posts skipped; ${failed} lookups failed. Already missing posts are skipped by Telegram.` : 'No eligible recorded member spam was found. For unrecorded older spam, reply to the original post with /ban_spam.' };
            if (Number(j.next_after) <= after) throw new Error('Cleanup did not advance. Retry after checking permissions.');
            after = Number(j.next_after); through = Number(j.through_id);
          }
          return { success: true, message: `Telegram accepted ${accepted} recorded posts for cleanup. Click again to process any remaining spam.` };
        }, after: load
      }));
      el.querySelector('[data-unlink]')?.addEventListener('click', (e) => CM.run({ trigger: e.currentTarget, label: 'Unlinking', done: 'Unlinked', fail: 'Not unlinked',
        confirm: { tone: 'danger', icon: 'trash', kicker: 'UNLINK', title: 'Unlink this chat from @' + ((BOTS.find((b) => b.slug === bot) || {}).username || bot) + '?', message: 'That bot stops posting here. Nothing changes inside Telegram, and other bots keep their own link.', confirmText: 'Unlink' },
        task: () => destPost({ operation: 'remove', chat_id: id, bot }), after: load }));
      el.querySelectorAll('[data-sw]').forEach((c) => c.onchange = async () => {
        const want = c.checked ? 1 : 0; c.disabled = true;
        try { const j = await destPost({ operation: 'set_switch', chat_id: id, bot, key: c.dataset.sw, value: want }); CM.toast('success', j.message || 'Saved'); const r = ROWS.find((x) => String(x.chat_id) === id && x.bot === bot); if (r) r[c.dataset.sw] = want; paint(); opts.onChange && opts.onChange(ROWS); }
        catch (e) { c.checked = !want; c.disabled = false; CM.toast('error', 'Not changed', e.message); }
      });
    }
    async function add(input, btn) {
      const chat = input.value.trim();
      if (!/^(-?\d{5,20}|@[A-Za-z0-9_]{5,32})$/.test(chat)) { input.classList.add('cm-bad'); input.focus(); CM.toast('error', 'Check the chat', 'Use @username or the numeric chat ID (e.g. -1001234567890).'); return; }
      const out = await CM.run({ trigger: btn, label: 'Verifying', done: 'Destination verified', fail: 'Not verified', working: 'Asking Telegram about ' + chat + '…', task: () => annPost('destination_add', { chat, bot }) });
      if (out.ok) { input.value = ''; load(); }
    }
    load();
    return { reload: load, rows: () => ROWS, bots: () => BOTS };
  }
  window.TGD = { mount };
})();
</script>
<?php require __DIR__ . '/tg-member-cleanup.php'; require __DIR__ . '/tg-group-wipe.php'; endif; ?>

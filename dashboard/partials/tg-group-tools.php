<?php
/**
 * Group tools — window.TGG.open(row, onChange) (2026-09-23).
 *
 * What the bot does inside one group or channel: greet new members (and clear
 * the greeting again), approve join requests by itself, and hand out a fresh
 * invite link with a name, an expiry or a member limit.
 * Opened from a destination row (tg-destinations.php).
 * Backend: api/destinations.php → shared/bot-groups.php.
 */
if (!defined('WAIZ_TGG_LOADED')):
define('WAIZ_TGG_LOADED', true);
require_once dirname(__DIR__, 2) . '/shared/waizearn-help-center.php';
require_once dirname(__DIR__, 2) . '/shared/bot-group-auto-replies.php';
?>
<div class="dash-modal cm-modal" id="tggModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="tggHead" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span>GROUP TOOLS</span><h3 id="tggHead">Group tools</h3></div>
    <button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="tggX"></button></header>
  <div class="cm-body"><div class="cm-edit">
    <form class="cm-form" id="tggForm" autocomplete="off" novalidate><div id="tggFields"></div></form>
    <aside class="cm-side">
      <div class="cm-phone" id="tggPreview"></div>
      <div id="tggInvite" style="margin-top:10px"></div>
    </aside>
  </div></div>
  <footer class="cm-foot"><span class="cm-msg" id="tggMsg" role="status"></span>
    <button type="button" class="cm-btn ghost" data-cm-dismiss>Cancel</button>
    <button type="button" class="cm-btn primary" id="tggSave"></button></footer>
</section></div>
<style>
#tggFields{display:grid;gap:12px}
#tggModal.command-list .cm-edit{grid-template-columns:1fr}
#tggModal.command-list .cm-side{display:none}
#tggModal .tgg-command-add{display:flex;align-items:center;gap:8px;padding:8px;border:1px solid var(--line-soft);border-radius:12px;background:#0f1418}
#tggModal .tgg-command-add input{flex:1;min-width:0}
#tggModal .tgg-command-quick{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
#tggCommands{display:grid;gap:8px}
#tggCommands .cm-row{grid-template-columns:22px minmax(0,1fr) auto auto}
#tggModal .tgg-scope{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
#tggModal .cm-sw{gap:10px}
#tggModal .cm-sw>.cm-switch{flex:none}
#tggModal [data-panel="moderation"] .cm-hint{display:block}
#tggModal .cm-f>em{display:block;margin-top:5px;color:var(--muted);font-size:11px;font-style:normal;font-weight:400;line-height:1.5}
#tggModal.is-saving .modal-backdrop{pointer-events:none}
#tggModal [data-auto-edit]{display:block;min-width:0;text-align:left}
#tggModal [data-auto-edit] small{display:block;overflow-wrap:anywhere}
</style>
<script>
(() => {
  if (!window.CM) return;
  const CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const DEST = <?= json_encode(dashApiUrl('destinations.php')) ?>;
  const UPLOAD = <?= json_encode(dashApiUrl('start-cards.php')) ?>;
  const AUTO_TOPICS = <?= json_encode(waizGroupAutoTopics()) ?>;
  const { esc, ico, nf } = CM;
  const $ = (s, r = document) => r.querySelector(s);
  const qa = (s, r = document) => [...r.querySelectorAll(s)];
  const post = (body) => CM.must(DEST, { ...body, csrf_token: CSRF }, { timeout: 40000 });

  let S = null, chatId = 0, bot = '', onChange = null, link = null, tab = 'moderation', saving = false, commandTab = 'replies', lastSaveError = '', botChoices = [];
  // Welcome & access media and buttons: one picker and one button editor per message; a chosen file waits in pend until Save uploads it.
  let pickers = {}, keyboards = {}, pend = { welcome: null, approve_dm: null }, previewTarget = 'welcome', restoring = false;
  const units = (s) => [...String(s)].reduce((n, c) => n + (c.codePointAt(0) > 0xffff ? 2 : 1), 0);
  const modal = CM.modal($('#tggModal'), { onSave: () => save() });
  $('#tggModal').addEventListener('click', e=>{if(saving && e.target.closest('[data-cm-dismiss]')){e.preventDefault();e.stopImmediatePropagation();}},true);
  $('#tggModal').addEventListener('keydown', e=>{if(saving && e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();}},true);
  $('#tggX').innerHTML = ico('x');
  $('#tggSave').innerHTML = ico('check') + '<span>Save</span>';

  async function load() {
    S = null; $('#tggSave').disabled = true;
    $('#tggFields').innerHTML = '<div class="cm-skel"><i></i><i></i></div>';
    try { S = (await post({ operation: 'group_get', chat_id: chatId, bot })).settings; $('#tggSave').disabled = false; paint(); }
    catch (e) { $('#tggFields').innerHTML = `<div class="cm-alert bad">${ico('alert')}<span>${esc(e.message)}</span></div>`; }
  }

  function paint() {
    $('#tggHead').textContent = S.title || 'Group tools';
    const locked = (ok, why) => ok ? '' : ` title="${esc(why)}"`;
    $('#tggFields').innerHTML = `
      <p class="cm-intro">${ico('users')}<span><b>${esc(S.title)}</b>${S.username ? ' · @' + esc(S.username) : ''} — ${nf(S.member_count)} members${S.joined_count ? `, ${nf(S.joined_count)} greeted` : ''}${S.approved_count ? `, ${nf(S.approved_count)} let in` : ''}.</span></p>

      <div id="tggTabs"></div>
      <section data-panel="moderation">${moderationFields()}</section>
      <section data-panel="commands">${commandFields()}</section>
      <section data-panel="automatic">${automaticFields()}</section>
      <section data-panel="access" style="display:grid;gap:12px">
      <div class="cm-card" style="display:grid;gap:10px" data-rich="welcome">
        <div class="cm-card-h" style="margin:0">${ico('megaphone')}<b>Welcome new members</b><small>posted in the chat</small>
          <span class="cm-grow"></span><label class="cm-switch"${locked(S.can_post, 'The bot cannot post here yet')}><input type="checkbox" data-k="welcome_enabled" ${S.welcome_enabled ? 'checked' : ''} ${S.can_post ? '' : 'disabled'}><i></i></label></div>
        <label class="cm-f"><span>${ico('text')}Title <em>optional · shown in bold</em></span><input data-k="welcome_title" maxlength="160" value="${esc(S.welcome_title || '')}" placeholder="Welcome to {chat}! 👋"></label>
        <label class="cm-f"><span>${ico('msg')}Greeting</span><textarea data-k="welcome_text" rows="4" maxlength="1500">${esc(S.welcome_text)}</textarea></label>
        <div class="cm-tokens">${[['{name}', 'user'], ['{username}', 'user'], ['{chat}', 'users'], ['{count}', 'grid'], ['{date}', 'calendar']].map(([t, i]) => `<button type="button" class="cm-chip" data-t="${t}">${ico(i)}${t}</button>`).join('')}</div>
        <div data-media="welcome"></div>
        <div data-buttons="welcome"></div>
        <p class="cm-hint">${ico('info')}<span>With an image or video, the title and greeting become its caption (up to 1,024 characters). Open app starts each member’s own app session; Share invite opens your bot’s share card.</span></p>
        <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="welcome_replace" ${S.welcome_replace ? 'checked' : ''} ${S.can_delete_messages || S.welcome_replace ? '' : 'disabled'}><i></i></span><span><b>Keep only the latest welcome</b><small>Delete the bot’s previous welcome before greeting the next member. A batch of new members gets one shared greeting.</small></span></label>
        <div class="cm-f"><span>${ico('broom')}Clear the greeting again</span><div id="tggClear"></div>
          <em class="cm-hint-sm" style="color:var(--muted);font-size:11px">${S.can_delete_messages ? 'Keeps the chat readable when many people join.' : 'Needs the “Delete messages” admin right.'}</em></div>
      </div>

      <div class="cm-card" style="display:grid;gap:10px" data-rich="approve_dm">
        <div class="cm-card-h" style="margin:0">${ico('key')}<b>Join requests</b><small>private groups and channels</small>
          <span class="cm-grow"></span><label class="cm-switch"><input type="checkbox" data-k="approve_requests" ${S.approve_requests ? 'checked' : ''}><i></i></label></div>
        <p class="cm-hint">${ico('info')}<span>With this on, the bot lets people in the moment they ask — nobody waits in a queue that is never opened. The bot needs the “Add members” admin right.</span></p>
        <label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="approve_dm" ${S.approve_dm ? 'checked' : ''}><i></i></span><span><b>Say hello privately</b><small>only reaches people who started the bot</small></span></label>
        <label class="cm-f"><span>${ico('text')}Title <em>optional · shown in bold</em></span><input data-k="approve_dm_title" maxlength="160" value="${esc(S.approve_dm_title || '')}" placeholder="You are in, {name}! 🎉"></label>
        <label class="cm-f"><span>${ico('msg')}Private message</span><textarea data-k="approve_dm_text" rows="3" maxlength="1500">${esc(S.approve_dm_text)}</textarea></label>
        <div class="cm-tokens">${[['{name}', 'user'], ['{username}', 'user'], ['{chat}', 'users'], ['{date}', 'calendar']].map(([t, i]) => `<button type="button" class="cm-chip" data-t="${t}">${ico(i)}${t}</button>`).join('')}</div>
        <div data-media="approve_dm"></div>
        <div data-buttons="approve_dm"></div>
        <p class="cm-hint">${ico('info')}<span>Sent privately right after the bot lets someone in. Open app here is that person’s own app link. Remove every button to send the message without any.</span></p>
      </div></section>`;
    CM.seg($('#tggTabs'), [['moderation', 'Moderation', 'shield'], ['commands', 'Group commands', 'menu'], ...(isAutoChat() ? [['automatic', 'Automatic replies', 'msg']] : []), ['access', 'Welcome & access', 'users']], tab, (v) => { tab = v; showTab(); });
    bindCommands(); bindAutomatic(); showTab();
    qa('#tggFields [data-k]').forEach((el) => el.addEventListener(el.type === 'checkbox' ? 'change' : 'input', () => {
      S[el.dataset.k] = el.type === 'checkbox' ? el.checked : el.value;
      modal.dirty = true; preview();
    }));
    const lastField = { welcome: 'welcome_text', approve_dm: 'approve_dm_text' };
    qa('#tggFields [data-rich] [data-k$="_title"], #tggFields [data-rich] [data-k$="_text"]').forEach((el) => el.addEventListener('focus', () => { lastField[el.closest('[data-rich]').dataset.rich] = el.dataset.k; }));
    qa('#tggFields [data-t]').forEach((b) => b.onclick = () => {
      const el = $('#tggFields [data-k="' + lastField[b.closest('[data-rich]')?.dataset.rich || 'welcome'] + '"]');
      const a = el.selectionStart ?? el.value.length, z = el.selectionEnd ?? a;
      el.value = el.value.slice(0, a) + b.dataset.t + el.value.slice(z);
      el.focus(); el.selectionStart = el.selectionEnd = a + b.dataset.t.length;
      el.dispatchEvent(new Event('input'));
    });
    CM.seg($('#tggClear'), [['0', 'Keep it', 'check'], ['2', 'After 2 min', 'clock'], ['10', 'After 10 min', 'clock'], ['60', 'After 1 hour', 'clock']], String(S.welcome_delete_min || 0), (v) => { S.welcome_delete_min = Number(v); modal.dirty = true; });
    if (!S.can_delete_messages) qa('#tggClear [data-v]').forEach((b) => { if (b.dataset.v !== '0') b.disabled = true; });
    paintRich();
    paintInvite(); preview();
  }

  /* Up to five images / videos (two or more go as one album — 2026-11-14) and a button grid for the welcome and for the
     private approval message. S[key + '_media'] is the saved list; the first item also fills *_media_path. */
  const RICH_MEDIA_MAX = 5;
  const richMedia = (key) => (Array.isArray(S[key + '_media']) ? S[key + '_media'] : (S[key + '_media_path'] ? [{ path: S[key + '_media_path'], type: S[key + '_media_type'] }] : []))
    .filter((m) => m && m.path).slice(0, RICH_MEDIA_MAX);
  const richSetMedia = (key, list) => { S[key + '_media'] = list; S[key + '_media_path'] = list[0]?.path || ''; S[key + '_media_type'] = list[0]?.type || 'none'; };
  function paintRich() {
    pickers = {}; keyboards = {};
    for (const key of ['welcome', 'approve_dm']) {
      const card = $(`#tggFields [data-rich="${key}"]`);
      if (!card) continue;
      const aim = () => { if (previewTarget !== key) { previewTarget = key; preview(); } };
      card.addEventListener('focusin', aim);
      card.addEventListener('pointerdown', aim);
      const picker = pickers[key] = CM.mediaPicker($(`[data-media="${key}"]`, card), { max: RICH_MEDIA_MAX, saved: richMedia(key).map((m) => ({ url: CM.media(m.path), kind: m.type, path: m.path })),
        accept: 'image/jpeg,image/png,image/webp,video/mp4,video/quicktime', videoMb: 45, live: true, onChange: () => {
          if (restoring) return;
          pend[key] = picker.files();
          richSetMedia(key, picker.saved().filter((m) => m.path).map((m) => ({ path: m.path, type: m.kind === 'video' ? 'video' : 'image' })));
          modal.dirty = true; previewTarget = key; preview();
        } });
      // Files chosen before the panel redrew (switching tabs) are still waiting to be uploaded.
      const waiting = Array.isArray(pend[key]) ? pend[key] : (pend[key] ? [pend[key]] : []);
      if (waiting.length) { restoring = true; waiting.forEach((f, i) => picker.setExtra('pending' + i, f, f.name)); restoring = false; }
      keyboards[key] = CM.buttons($(`[data-buttons="${key}"]`, card), { value: S[key + '_buttons'] || [], columns: S[key + '_button_columns'] || 1,
        types: ['open_app', 'tutorial', 'share_invite', 'link'], bots: () => botChoices.filter((b) => b.slug !== bot).map((b) => ({ slug: b.slug, label: b.label })),
        self: () => botChoices.find((b) => b.slug === bot) || { slug: bot }, onChange: () => {
          S[key + '_buttons'] = keyboards[key].get(); S[key + '_button_columns'] = keyboards[key].columns();
          modal.dirty = true; previewTarget = key; preview();
        } });
    }
  }

  function showTab() {
    $('#tggModal').classList.toggle('command-list', tab === 'commands' || tab === 'automatic');
    qa('#tggFields [data-panel]').forEach(el => { el.style.display = el.dataset.panel === tab ? 'grid' : 'none'; el.style.gap = '12px'; });
    $('#tggInvite').style.display = tab === 'access' ? '' : 'none'; preview();
  }
  function moderationFields() {
    const group = ['group', 'supergroup'].includes(S.chat_type);
    const canMute = S.chat_type === 'supergroup' && S.can_restrict_members && S.can_delete_messages;
    return `<div class="cm-card" style="display:grid;gap:12px">
      <div class="cm-card-h"><b>Member moderation</b><small>For this chat and this bot</small></div>
      ${isAutoChat() ? '<p class="cm-hint">Use the Automatic replies tab to turn question detection on or off and edit its messages, media and buttons.</p>' : ''}
      <p class="cm-hint">${!Number(S.auto_delete_links) ? 'Link cleanup is currently off. Enable Clear link posts in the destination switches.' : (S.admin_only_links ? 'Only administrators and the company bot may post links. Member exceptions are disabled for this chat.' : 'Approved sender IDs may post links only when every link matches an approved target below.')} Administrators and automatic channel discussion posts are exempt. ${S.ban_forwarders ? 'A member forward triggers a permanent ban; Telegram also removes all messages from that member in this supergroup.' : 'Cleanup starts as new messages arrive; Telegram does not let bots enumerate old chat history.'}</p>
      <div class="cm-sw-grid">${[
        ['moderation_enabled', 'Warn & restrict repeat offenders', '3 violations in 24 hours: mention warning. 6: mute for 12 hours.', canMute],
        ['auto_delete_words', 'Filter inappropriate words', 'Delete text and captions matching the list below.', group && S.can_delete_messages],
        ['anti_flood', 'Stop rapid spam', '8 messages within 10 seconds: mute for 12 hours.', canMute]
      ].map(([key, title, hint, allowed]) => `<label class="cm-sw${allowed ? '' : ' blocked'}"><span class="cm-switch"><input type="checkbox" data-k="${key}" ${S[key] ? 'checked' : ''} ${allowed || S[key] ? '' : 'disabled'}><i></i></span><span><b>${title}</b><small>${hint}</small></span></label>`).join('')}</div>
      ${canMute ? '' : `<p class="cm-alert warn">12-hour mutes need a supergroup and the bot’s Delete messages and Restrict members admin rights. Grant permissions in Telegram, then use Check permissions on this destination.</p>`}
      <p class="cm-hint">Forwarded posts: ${S.auto_delete_forwards ? 'posts forwarded from outside Waiz Earn are removed with a short warning (one per member every 10 minutes, cleared after 2 minutes).' : 'outside forwards are allowed — turn on “Remove outside forwards” in this destination’s switches to remove them.'} Posts forwarded from your connected channels, groups and bots always stay. Members are never restricted or banned for forwarding.</p>
      ${S.admin_only_links ? '' : `<label class="cm-f"><span>Approved link senders · Telegram user IDs</span><textarea data-k="link_allowed_users" rows="3" maxlength="1100" placeholder="One numeric Telegram user ID per line">${esc(S.link_allowed_users)}</textarea><em>Only these senders may share approved links while Clear link posts is on. Usernames are not accepted.</em></label>
      <label class="cm-f"><span>Approved WaizEarn links · hosts or exact paths</span><textarea data-k="link_allowed_domains" rows="4" maxlength="3000" placeholder="waizearn.com&#10;t.me/waizearn">${esc(S.link_allowed_domains)}</textarea><em>One target per line. A host such as waizearn.com allows its pages; t.me/waizearn allows that Telegram page. Any other link is removed.</em></label>`}
      ${bot === 'company' && String(chatId) === '-1004416172735' ? '<p class="cm-hint">Use Delete recorded spam in Groups & channels for recent recorded posts. To remove an older unrecorded spam sender, reply to their original forward, link or button post with /ban_spam as a group admin. This permanently bans the sender and revokes their other messages.</p>' : ''}
      <label class="cm-f"><span>Blocked words & phrases</span><textarea data-k="blocked_words" rows="6" maxlength="4000" placeholder="One word or phrase per line">${esc(S.blocked_words)}</textarea><em>One per line or comma-separated. Whole words, case-insensitive; ordinary words containing these letters remain allowed.</em></label>
      <p class="cm-hint">The bot sends one short warning on the third violation. A successful 12-hour restriction blocks text, media and other messages. Receive posts only controls announcements; moderation runs independently.</p>
    </div>`;
  }
  // Automatic replies: any group or discussion this bot manages (2026-11-15; WAIZEARN CHAT only before), never a channel.
  function isAutoChat() { return !!S && ['group', 'supergroup'].includes(S.chat_type); }
  function automaticFields() {
    if (!isAutoChat()) return '';
    const list=S.faq_replies || [];
    return `<label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="faq_enabled" ${S.faq_enabled?'checked':''} ${S.can_post || S.faq_enabled?'':'disabled'}><i></i></span><span><b>Automatic replies on</b><small>Detect member messages and reply in ${esc(S.title || 'this group')}. A reply can forward a channel post.</small></span></label>
      <p class="cm-hint">Edit a reply to add a title, description, image or video and multiple buttons. Custom phrases run first, in the order below, followed by common English and Tagalog questions. Only the first matching reply is sent.</p>
      <div class="cm-lis">${list.map((r,i)=>`<div class="cm-li${Number(r.enabled)?'':' is-off'}"><span>${ico(r.media_path ? (r.media_type==='video'?'video':'image') : 'msg')}</span><button type="button" class="cm-row-main" data-auto-edit="${i}"><b>${esc(r.label)}</b><small>${esc(r.match_mode==='topic' ? AUTO_TOPICS[r.topic] || r.topic : (r.keywords || []).join(', '))}</small></button><span class="cm-li-acts"><label class="cm-switch" title="${esc(r.label)} on/off"><input type="checkbox" data-auto-on="${i}" ${Number(r.enabled)?'checked':''}><i></i></label><span class="cm-row-acts"><button type="button" class="cm-ib" data-auto-move="${i}" data-direction="-1" aria-label="Move reply up" ${i===0?'disabled':''}>${ico('up')}</button><button type="button" class="cm-ib" data-auto-move="${i}" data-direction="1" aria-label="Move reply down" ${i===list.length-1?'disabled':''}>${ico('down')}</button><button type="button" class="cm-ib danger" data-auto-delete="${i}" aria-label="Delete reply">${ico('trash')}</button></span></span></div>`).join('')}</div>
      <button type="button" class="cm-btn" id="tggAutoAdd" ${list.length>=40?'disabled':''}>${ico('plus')}Add automatic reply</button>
      <label class="cm-f"><span>Try a member message · saved replies</span><input id="tggAutoTry" maxlength="600" placeholder="How to earn?" autocomplete="off"></label>
      <button type="button" class="cm-btn ghost" id="tggAutoCheck">${ico('search')}Check matching reply</button><p class="cm-msg" id="tggAutoResult" role="status"></p>
      <p class="cm-hint">A member can receive one reply every 45 seconds. The same reply waits 60 seconds, and the group waits 8 seconds between automatic replies. Moderated, forwarded, edited and bot messages are skipped. Keep the bot as a group administrator so Telegram delivers member messages.</p>`;
  }
  function bindAutomatic() {
    if (!isAutoChat()) return;
    const list=()=>S.faq_replies || [];
    qa('[data-auto-edit]', $('#tggFields')).forEach(b=>b.onclick=()=>openAutomatic(Number(b.dataset.autoEdit)));
    qa('[data-auto-on]', $('#tggFields')).forEach(b=>b.onchange=()=>commitAutomatic(()=>{list()[Number(b.dataset.autoOn)].enabled=b.checked?1:0;}));
    qa('[data-auto-move]', $('#tggFields')).forEach(b=>b.onclick=()=>commitAutomatic(()=>{const i=Number(b.dataset.autoMove),j=i+Number(b.dataset.direction);if(j>=0 && j<list().length)[S.faq_replies[i],S.faq_replies[j]]=[S.faq_replies[j],S.faq_replies[i]];}));
    qa('[data-auto-delete]', $('#tggFields')).forEach(b=>b.onclick=async()=>{
      const i=Number(b.dataset.autoDelete);
      if (!await CM.confirm({tone:'danger',title:'Delete “'+list()[i].label+'”?',message:'The bot will stop sending this automatic reply.',confirmText:'Delete'})) return;
      await commitAutomatic(()=>S.faq_replies.splice(i,1));
    });
    $('#tggAutoAdd').onclick=()=>openAutomatic(-1);
    $('#tggAutoCheck').onclick=async e=>{
      if (modal.dirty) {CM.status($('#tggAutoResult'),'warn','Save your changes first to test the saved replies.');return;}
      const text=$('#tggAutoTry').value.trim();
      if (!text) {CM.status($('#tggAutoResult'),'warn','Enter a member message.');return;}
      const currentChat=chatId,currentBot=bot;
      const out=await CM.run({toast:false,trigger:e.currentTarget,label:'Checking',task:()=>post({operation:'group_try_faq',chat_id:chatId,bot,text})});
      if (chatId!==currentChat || bot!==currentBot || !$('#tggAutoResult')) return;
      CM.status($('#tggAutoResult'),out.ok ? (out.result.matched?'ok':'warn') : 'error',out.ok ? out.result.message : out.error?.message || 'Could not check the message.');
    };
  }
  async function commitAutomatic(change) {
    if (saving) return false;
    const before=structuredClone(S.faq_replies),wasDirty=modal.dirty;
    change();modal.dirty=true;
    if (await save()) return true;
    S.faq_replies=before;modal.dirty=wasDirty;paint();CM.status($('#tggMsg'),'error',lastSaveError);return false;
  }
  function openAutomatic(index) {
    if (saving || !isAutoChat()) return;
    if (index<0 && (S.faq_replies || []).length>=40) return;
    const row=index>=0 ? S.faq_replies[index] : {id:'custom_'+Array.from(crypto.getRandomValues(new Uint8Array(10)),b=>b.toString(16).padStart(2,'0')).join(''),label:'',match_mode:'contains',topic:'earn',keywords:[],title:'',reply_text:'',enabled:1,media_path:'',media_type:'none',buttons:[],button_columns:1};
    GCE.open({row,isAuto:true,isNew:index<0,canTest:false,topics:AUTO_TOPICS,title:S.title,bot,username:(botChoices.find(b=>b.slug===bot)?.username || bot),bots:botChoices.map(b=>({slug:b.slug,label:b.label})),onSave:async draft=>{
      const ok=await commitAutomatic(()=>{if(index<0)S.faq_replies.push(draft);else S.faq_replies[index]=draft;});
      if(!ok)throw new Error(lastSaveError || 'The automatic reply could not be saved.');return true;
    },onClose:()=>$('#tggAutoAdd')?.focus()});
  }
  const quickReplies = {
    start: ['Welcome to WaizEarn, {name}! 👋', 'Explore Waiz apps, ask questions, and team up with others in PaldEarn. Keep it friendly and respect everyone.', 'Welcome and getting started'],
    invite: ['Invite friends', 'Open the app and use its Invite page to copy your personal referral link. Share it privately with friends; promotional links are removed from this discussion.', 'How to invite friends'],
    rewards: ['Your rewards', 'Open the app to see your points, available rewards and cash-out requirements.', 'Check rewards and cash-outs'],
    support: ['Need help, {name}?', 'Feel free to ask questions about WaizEarn here. Never share your password, login code or private account details.', 'Ask for help'],
    about: ['About WaizEarn', 'Explore our connected earning apps. Play, learn and complete activities, then check the app for available rewards.', 'About WaizEarn']
  };
  function helpCommandLines() {
    const help=S.commands.find(c=>c.command==='help');
    return ['/help — ' + (help?.description || 'Show commands and rules'), ...(S.commands || []).filter(c => c.command !== 'help' && Number(c.enabled)).map(c => '/' + c.command + ' — ' + c.description)].join('\n');
  }
  function helpRuleLines() {
    const rules = ['Use one command every 5 seconds. Repeated command spam is removed.'];
    if (S.bot_only) rules.push('Only administrators and the bot may post.');
    if (S.auto_delete_forwards || S.ban_forwarders) rules.push('Posts forwarded from outside Waiz Earn are removed with a warning. Sharing from our official channels and groups is always welcome.');
    if (S.auto_delete_links) rules.push(S.admin_only_links ? 'Only administrators and the company bot may post links or promotional handles.' : 'Links are removed except approved WaizEarn links shared by approved Telegram user IDs.');
    if (S.auto_delete_buttons) rules.push('Posts with buttons from outside Waiz Earn are removed with a warning; our own invite cards are welcome.');
    if (S.auto_delete_words) rules.push('Inappropriate words are removed.');

    if (S.moderation_enabled) rules.push('3 violations in 24 hours: warning. 6 violations: 12-hour mute.');
    if (S.anti_flood) rules.push('8 messages in 10 seconds: 12-hour mute.');
    return rules.join('\n');
  }
  function commandFields() {
    const group = ['group', 'supergroup'].includes(S.chat_type);
    const all = S.commands || [];
    const list = all.map((c, i) => ({c, i})).filter(({c}) => !['help','rules'].includes(c.command));
    const help = all.find(c => c.command === 'help');
    const rules = all.find(c => c.command === 'rules');
    return `<div class="tgg-scope"><span class="cm-chip">${ico('users')}This group · @${esc((botChoices.find(b=>b.slug===bot)?.username || bot))}</span><span class="cm-grow"></span><label class="cm-sw"><span class="cm-switch"><input type="checkbox" data-k="commands_enabled" ${S.commands_enabled ? 'checked' : ''} ${group && S.can_post ? '' : 'disabled'}><i></i></span>Commands on</label><button type="button" class="cm-sync" id="tggPublish" ${group ? '' : 'disabled'}>${ico('sync')}Publish saved menu</button></div>
      <div id="tggReplyTabs"></div>
      <div id="tggCommands">
        <button type="button" class="cm-row cm-ghost" data-edit-help><span>${ico('info')}</span><span><b>/help</b><small>${esc(help ? (commandTab === 'menu' ? help.description : help.title || help.description) : 'Commands and current rules · click to edit')}</small></span></button>
        <button type="button" class="cm-row cm-ghost" data-edit-rules><span>${ico('list')}</span><span><b>/rules</b><small>${esc(rules ? (commandTab === 'menu' ? rules.description : rules.title || rules.description) : 'Community rules · click to edit')}</small></span></button>
        ${list.map(({c,i},position)=>`<div class="cm-row${Number(c.enabled) ? '' : ' is-off'}" data-command-row="${i}"><span>${ico(c.media_path ? (c.media_type === 'video' ? 'video' : 'image') : 'text')}</span><button type="button" class="cm-row-main" data-edit-command="${i}"><code>/${esc(c.command)}</code><span class="cm-row-title">${esc(commandTab === 'menu' ? c.description : c.title || c.description)}</span><span class="cm-row-meta">${(c.buttons || []).length ? ico('grid') + ' ' + c.buttons.length : ''}</span></button><label class="cm-switch" title="Enable /${esc(c.command)}"><input type="checkbox" data-command-on="${i}" ${Number(c.enabled) ? 'checked' : ''}><i></i></label><span class="cm-row-acts">${commandTab === 'menu' ? `<button type="button" class="cm-ib" data-move-command="${i}" data-direction="-1" aria-label="Move /${esc(c.command)} up" ${position===0?'disabled':''}>${ico('up')}</button><button type="button" class="cm-ib" data-move-command="${i}" data-direction="1" aria-label="Move /${esc(c.command)} down" ${position===list.length-1?'disabled':''}>${ico('down')}</button>` : `<button type="button" class="cm-ib" data-test-command="${i}" aria-label="Test /${esc(c.command)}">${ico('send')}</button><button type="button" class="cm-ib danger" data-remove-command="${i}" aria-label="Delete /${esc(c.command)}">${ico('trash')}</button>`}</span></div>`).join('')}
        ${!list.length ? '<p class="cm-empty">No custom replies yet — name one below or pick a quick start.</p>' : ''}
      </div>
      <div class="tgg-command-add"><span class="cm-add-slash">/</span><input id="tggNewCommand" maxlength="32" placeholder="new_command" aria-label="New command name" spellcheck="false"><button type="button" class="cm-btn primary" id="tggAddCommand" ${group && list.length < 30 ? '' : 'disabled'}>${ico('plus')}Add</button></div>
      <div class="tgg-command-quick"><small>QUICK START</small>${Object.keys(quickReplies).map(name=>`<button type="button" class="cm-chip" data-quick-command="${name}">${ico(name==='invite'?'share':'info')}/${name}</button>`).join('')}</div>
      <p class="cm-hint">${bot === 'company' && String(chatId) === '-1004416172735' ? 'These enabled replies also work when typed directly in private chat with @waizearn_bot. No matching entry under Bots → Commands or a configured /start card is required. Save updates the private replies automatically. The group keeps its command menu and shows one replaceable reminder. Test opens the command privately. Edit /help and /rules above. Saved replies use your own title, message, media and buttons. Include {commands} or {rules} only when you want dynamic content.' : (group ? 'Titles, messages, media and buttons belong only to this group and bot. Save a reply before sending a test to the group. Edit /help to customize its reply; {commands} and {rules} insert the current list and rules.' : 'Choose a group or discussion to configure member commands.')}</p>
      <p class="cm-hint">Command protection: one command per person every 5 seconds, shared across all commands and topics. Repeated commands are removed for members; 3 violations warn and 6 mute for 12 hours when Warn & restrict is enabled. Administrators have the same reply cooldown without strikes.</p>`;
  }
  async function saveCommandDraft(index, draft) {
    if (S.commands.some((c,i)=>i!==index && c.command===draft.command)) throw new Error('This group already has /' + draft.command + '. Choose another name.');
    const before=structuredClone(S.commands), wasDirty=modal.dirty;
    if (index < 0) S.commands.push(draft); else S.commands[index]=draft;
    modal.dirty=true;
    const ok = await save();
    if (!ok) { S.commands=before; modal.dirty=wasDirty; throw new Error(lastSaveError || 'The group settings could not be saved.'); }
    return true;
  }
  function openCommand(index, name = '', template = false) {
    if (!['group','supergroup'].includes(S.chat_type)) return;
    const requestedName = index >= 0 ? S.commands[index].command : name;
    if (requestedName === 'help') { openHelp(); return; }
    if (requestedName === 'rules') { openRules(); return; }
    if (index < 0 && S.commands.filter(c => !['help','rules'].includes(c.command)).length >= 30) { CM.status($('#tggMsg'),'error','Add at most 30 group commands.'); return; }
    const row = index >= 0 ? S.commands[index] : {command:name, description:'', title:'', reply_text:'', media_path:'',media_type:'none',buttons:[],button_columns:1,enabled:1};
    if (template && quickReplies[name]) {
      [row.title,row.reply_text,row.description]=quickReplies[name];
      row.buttons=[{type:'open_app',text:'🚀 Open app',url:'',target_app:''}];
      if (name === 'invite') row.buttons.push({type:'share_invite',text:'Share invite',url:'',target_app:''});
    }
    GCE.open({row, isNew:index<0, privateReplies:bot === 'company' && String(chatId) === '-1004416172735', title:S.title, bot, username: (botChoices.find(b=>b.slug===bot)?.username || bot), bots: botChoices.map(b=>({slug:b.slug,label:b.label})),
      onSave: draft => saveCommandDraft(index,draft), onTest:testCommand, onClose:()=>$('#tggFields [data-edit-command="'+index+'"]')?.focus()});
  }
  function openHelp() {
    if (!['group','supergroup'].includes(S.chat_type)) return;
    const index=S.commands.findIndex(c=>c.command==='help');
    const row=index>=0 ? S.commands[index] : {command:'help',description:'Show commands and rules',title:'Group commands',reply_text:'{commands}\n\nGroup rules\n{rules}',media_path:'',media_type:'none',buttons:[],button_columns:1,enabled:1};
    GCE.open({row,isNew:false,isHelp:true,privateReplies:bot === 'company' && String(chatId) === '-1004416172735',canTest:index>=0,title:S.title,bot,username:(botChoices.find(b=>b.slug===bot)?.username || bot),bots:botChoices.map(b=>({slug:b.slug,label:b.label})),helpCommands:helpCommandLines(),helpRules:helpRuleLines(),
      onSave:draft=>saveCommandDraft(index,{...draft,command:'help',enabled:1}),onTest:testCommand,onClose:()=>$('#tggFields [data-edit-help]')?.focus()});
  }
  function openRules() {
    if (!['group','supergroup'].includes(S.chat_type)) return;
    const index=S.commands.findIndex(c=>c.command==='rules');
    const row=index>=0 ? S.commands[index] : {command:'rules',description:'Read the community rules',title:'Community rules',reply_text:'{rules}',media_path:'',media_type:'none',buttons:[],button_columns:1,enabled:1};
    GCE.open({row,isNew:false,isRules:true,privateReplies:bot === 'company' && String(chatId) === '-1004416172735',canTest:index>=0,title:S.title,bot,username:(botChoices.find(b=>b.slug===bot)?.username || bot),bots:botChoices.map(b=>({slug:b.slug,label:b.label})),helpCommands:helpCommandLines(),helpRules:helpRuleLines(),
      onSave:draft=>saveCommandDraft(index,{...draft,command:'rules'}),onTest:testCommand,onClose:()=>$('#tggFields [data-edit-rules]')?.focus()});
  }
  function bindCommands() {
    CM.seg($('#tggReplyTabs'), [['replies','Replies','msg'],['menu','Menu','list']], commandTab, value=>{commandTab=value;paint();});
    $('[data-edit-help]', $('#tggFields')).onclick=openHelp;
    $('[data-edit-rules]', $('#tggFields')).onclick=openRules;
    qa('[data-edit-command]', $('#tggFields')).forEach(b=>b.onclick=()=>openCommand(Number(b.dataset.editCommand)));
    qa('[data-command-on]', $('#tggFields')).forEach(b=>b.onchange=()=>commitCommands(()=>{S.commands[Number(b.dataset.commandOn)].enabled=b.checked?1:0;}));
    qa('[data-remove-command]', $('#tggFields')).forEach(b=>b.onclick=async()=>{
      const i=Number(b.dataset.removeCommand);
      if (!await CM.confirm({tone:'danger',title:'Delete /'+S.commands[i].command+' from this group?',message:'This removes its saved reply and group menu entry.',confirmText:'Delete'})) return;
      await commitCommands(()=>S.commands.splice(i,1));
    });
    qa('[data-test-command]', $('#tggFields')).forEach(b=>b.onclick=()=>testCommand(S.commands[Number(b.dataset.testCommand)].command,b));
    qa('[data-move-command]', $('#tggFields')).forEach(b=>b.onclick=()=>commitCommands(()=>{const i=Number(b.dataset.moveCommand),indices=S.commands.map((c,n)=>['help','rules'].includes(c.command)?-1:n).filter(n=>n>=0),position=indices.indexOf(i),j=indices[position+Number(b.dataset.direction)];if(j!==undefined)[S.commands[i],S.commands[j]]=[S.commands[j],S.commands[i]];}));
    qa('[data-quick-command]', $('#tggFields')).forEach(b=>b.onclick=()=>{const name=b.dataset.quickCommand,index=S.commands.findIndex(c=>c.command===name);openCommand(index,name,index<0);});
    const add=()=>openCommand(-1,$('#tggNewCommand').value.trim().toLowerCase().replace(/^\/+/,''));
    $('#tggAddCommand').onclick=add;
    $('#tggNewCommand').onkeydown=e=>{if(e.key==='Enter'){e.preventDefault();add();}};
    $('#tggPublish').onclick=publish;
  }
  async function commitCommands(change) {
    if (saving) return;
    const before=structuredClone(S.commands), wasDirty=modal.dirty;
    change(); modal.dirty=true;
    if (!await save()) { S.commands=before; modal.dirty=wasDirty; paint(); }
  }
  async function testCommand(command, trigger) {
    if (bot === 'company' && String(chatId) === '-1004416172735') {
      const commandLink = new URL(<?= json_encode(waizHelpCommandLink(), JSON_UNESCAPED_SLASHES) ?>);
      commandLink.searchParams.set('start', 'group_' + command);
      window.open(commandLink.href, '_blank', 'noopener,noreferrer');
      CM.status($('#tggMsg'), 'info', 'Opened /' + command + ' in @waizearn_bot. Tap Start if Telegram asks; the bot will reply with the saved guide.');
      return { ok: true };
    }
    const out=await CM.run({toast:false,trigger,label:'Sending',done:'Test sent',fail:'Test not sent',confirm:{title:'Send /'+command+' to '+S.title+'?',message:'The saved reply will be visible to everyone in this group. Personalized tokens use a sample Admin member.',confirmText:'Send test'},task:()=>post({operation:'group_test_command',chat_id:chatId,bot,command})});
    if (out.ok) CM.status($('#tggMsg'),'ok','Saved reply sent to this group.');
    else if (out.error) CM.status($('#tggMsg'),'error',out.error.message);
    return out;
  }
  async function publish() {
    if (!S || !['group', 'supergroup'].includes(S.chat_type)) return;
    const result = await CM.run({ toast:false, trigger: $('#tggPublish'), label: 'Publishing', done: 'Group menu published', fail: 'Saved menu not published', task: () => post({ operation: 'group_publish', chat_id: chatId, bot }) });
    if (!result.ok) CM.status($('#tggMsg'), 'error', 'Replies saved. Menu publish failed; use Publish saved menu to retry.');
    else CM.status($('#tggMsg'), 'ok', 'Saved · group menu published.');
  }

  function preview() {
    if (!S) return;
    if (tab === 'commands') {
      const list = (S.commands || []).filter(c => c.command !== 'help' && Number(c.enabled) === 1);
      CM.preview($('#tggPreview'), { slug: bot, label: S.title || 'Group', context: 'group chat', title: null,
        body: 'Group commands\n/help — Show commands and rules' + list.map(c => '\n/' + c.command + ' — ' + c.description).join(''), buttons: [],
        note: S.commands_enabled ? (bot === 'company' && String(chatId) === '-1004416172735' ? 'Full replies in @waizearn_bot privately · group reminder only' : 'Available only in this group') : 'Group commands are off', noteIcon: S.commands_enabled ? 'check' : 'eyeoff' });
      return;
    }
    if (tab === 'moderation') {
      CM.preview($('#tggPreview'), { slug: bot, label: S.title || 'Group', context: 'group chat', title: null,
        body: '@juan_dc, warning 3/6: stop links, inappropriate words and command spam. Continued spam means a 12-hour mute.', buttons: [],
        note: 'Example warning · username is mentioned', noteIcon: 'shield' });
      return;
    }
    const fill = (v) => CM.dateWords(String(v || '').split('{name}').join('Juan').split('{username}').join('@juan_dc').split('{chat}').join(S.title || 'the group').split('{count}').join(nf((S.member_count || 0) + 1)));
    if (previewTarget === 'approve_dm') {
      const me = botChoices.find((b) => b.slug === bot) || {};
      CM.preview($('#tggPreview'), { slug: bot, label: me.label || 'Bot', username: me.username || bot, context: 'private message',
        title: S.approve_dm_title ? fill(S.approve_dm_title) : null, body: fill(S.approve_dm_text), media: pickers.approve_dm?.first() || null,
        buttons: keyboards.approve_dm ? keyboards.approve_dm.get() : (S.approve_dm_buttons || []), columns: keyboards.approve_dm ? keyboards.approve_dm.columns() : (S.approve_dm_button_columns || 1),
        note: !S.approve_requests ? 'Join requests are not approved by the bot' : (S.approve_dm ? 'Sent privately when the bot lets someone in · only reaches people who started the bot' : 'Off — no private message'),
        noteIcon: S.approve_requests && S.approve_dm ? 'check' : 'eyeoff' });
      return;
    }
    CM.preview($('#tggPreview'), { slug: bot, label: S.title || 'Group', username: S.username || '', context: S.chat_type === 'channel' ? 'channel' : 'group chat',
      // Without a title, null keeps the preview from drawing a placeholder for one.
      title: S.welcome_title ? fill(S.welcome_title) : null, body: fill(S.welcome_text), media: pickers.welcome?.first() || null,
      buttons: keyboards.welcome ? keyboards.welcome.get() : (S.welcome_buttons || []), columns: keyboards.welcome ? keyboards.welcome.columns() : (S.welcome_button_columns || 1),
      note: S.welcome_enabled ? (S.welcome_replace ? 'Replaces the previous bot welcome' + (S.welcome_delete_min ? ' · clears after ' + S.welcome_delete_min + ' min' : '') : (S.welcome_delete_min ? 'Sent on join · cleared after ' + S.welcome_delete_min + ' min' : 'Sent when someone joins')) : 'Off — nobody is greeted',
      noteIcon: S.welcome_enabled ? 'check' : 'eyeoff' });
  }

  function paintInvite() {
    $('#tggInvite').innerHTML = `<div class="cm-card" style="display:grid;gap:8px">
      <div class="cm-card-h" style="margin:0">${ico('link')}<b>Invite link</b><small>name it to measure it</small></div>
      <label class="cm-f"><span>${ico('text')}Name</span><input id="tggLinkName" maxlength="32" placeholder="Facebook campaign"></label>
      <div class="cm-f"><span>${ico('clock')}Stops working</span><div id="tggLinkExp"></div></div>
      <label class="cm-f"><span>${ico('users')}Member limit <em>0 = no limit</em></span><input id="tggLinkMax" type="number" min="0" max="99999" value="0"></label>
      <label class="cm-sw"><span class="cm-switch"><input type="checkbox" id="tggLinkAsk"><i></i></span><span><b>Ask to join</b><small>each person has to be approved</small></span></label>
      <div class="cm-card-f"><button type="button" class="cm-btn" id="tggLinkMake">${ico('plus')}<span>Create link</span></button></div>
      ${link ? `<div class="cm-thumb" style="align-items:flex-start"><span class="cm-thumb-id" style="min-width:0"><b>${esc(link.name || 'Invite link')}</b><small style="overflow-wrap:anywhere">${esc(link.link)}</small></span>
        <button type="button" class="cm-ib" id="tggLinkCopy" title="Copy">${ico('copy')}</button>
        <button type="button" class="cm-ib danger" id="tggLinkKill" title="Revoke">${ico('trash')}</button></div>` : ''}</div>`;
    CM.seg($('#tggLinkExp'), [['0', 'Never', 'check'], ['24', 'A day', 'clock'], ['168', 'A week', 'calendar']], '0', () => {});
    $('#tggLinkMake').onclick = async (e) => {
      const out = await CM.run({ trigger: e.currentTarget, label: 'Creating', done: 'Invite link ready', fail: 'Telegram refused',
        task: () => post({ operation: 'invite_create', chat_id: chatId, bot, name: $('#tggLinkName').value.trim(),
          hours: Number($('#tggLinkExp').querySelector('.on')?.dataset.v || 0), member_limit: Number($('#tggLinkMax').value || 0), request_approval: $('#tggLinkAsk').checked ? 1 : 0 }) });
      if (!out.ok) { if (out.error) CM.status($('#tggMsg'), 'error', out.error.message); return; }
      link = out.result; paintInvite();
    };
    if (link) {
      $('#tggLinkCopy').onclick = async () => { try { await navigator.clipboard.writeText(link.link); CM.toast('success', 'Copied'); } catch (_) { CM.toast('warn', 'Copy it by hand', link.link); } };
      $('#tggLinkKill').onclick = async (e) => {
        const out = await CM.run({ trigger: e.currentTarget, label: 'Revoking', done: 'Link revoked', fail: 'Not revoked',
          confirm: { tone: 'danger', icon: 'trash', kicker: 'REVOKE', title: 'Stop this link working?', message: 'Anyone holding it can no longer join with it. People already in the chat stay.', confirmText: 'Revoke' },
          task: () => post({ operation: 'invite_revoke', chat_id: chatId, bot, link: link.link }) });
        if (out.ok) { link = null; paintInvite(); }
      };
    }
  }

  function richProblem() {
    for (const key of ['welcome', 'approve_dm']) {
      const err = keyboards[key]?.validate();
      if (err) return { key, err, message: err.message };
      const words = (S[key + '_title'] || '') + '\n\n' + (S[key === 'welcome' ? 'welcome_text' : 'approve_dm_text'] || '');
      const waiting = Array.isArray(pend[key]) ? pend[key].length : (pend[key] ? 1 : 0);
      // One image or video carries the words as its caption (1,024 characters); an album sends them as a message.
      if (richMedia(key).length + waiting === 1 && units(words) > 1024) return { key, message: (key === 'welcome' ? 'Welcome' : 'Private message') + ': with one image or video, keep the title and text within 1,024 characters (Telegram’s caption limit) — or add a second one to send them as an album.' };
      if (richMedia(key).length + waiting > RICH_MEDIA_MAX) return { key, message: `Add at most ${RICH_MEDIA_MAX} images or videos.` };
    }
    return null;
  }
  async function uploadPending() {
    for (const key of ['welcome', 'approve_dm']) {
      const waiting = Array.isArray(pend[key]) ? pend[key] : (pend[key] ? [pend[key]] : []);
      if (!waiting.length) continue;
      const list = richMedia(key);
      for (const file of waiting) {
        const data = new FormData();
        data.append('operation', 'upload_media'); data.append('bot', bot); data.append('csrf_token', CSRF); data.append('media', file);
        const up = await CM.must(UPLOAD, data, { timeout: 120000 });
        list.push({ path: up.media_path, type: up.media_type });
      }
      richSetMedia(key, list.slice(0, RICH_MEDIA_MAX)); pend[key] = null;
    }
  }
  async function save() {
    if (!S || saving) return false;
    const problem = richProblem();
    if (problem) {
      if (tab !== 'access') { tab = 'access'; paint(); }
      if (problem.err) keyboards[problem.key]?.mark(problem.err);
      lastSaveError = problem.message; CM.status($('#tggMsg'), 'error', problem.message);
      return false;
    }
    saving = true;
    $('#tggModal').classList.add('is-saving');
    $('#tggForm').inert = true;
    const out = await CM.run({ toast:false, trigger: $('#tggSave'), label: 'Saving', done: 'Group tools saved', fail: 'Not saved',
      task: async () => { await uploadPending(); return post({ operation: 'group_save', chat_id: chatId, bot, welcome_enabled: S.welcome_enabled ? 1 : 0, welcome_replace: S.welcome_replace ? 1 : 0, welcome_text: S.welcome_text,
        welcome_title: S.welcome_title || '', welcome_media: richMedia('welcome'), approve_dm_media: richMedia('approve_dm'), welcome_media_path: S.welcome_media_path || '', welcome_media_type: S.welcome_media_type || 'none', welcome_buttons: S.welcome_buttons || [], welcome_button_columns: S.welcome_button_columns || 1,
        approve_dm_title: S.approve_dm_title || '', approve_dm_media_path: S.approve_dm_media_path || '', approve_dm_media_type: S.approve_dm_media_type || 'none', approve_dm_buttons: S.approve_dm_buttons || [], approve_dm_button_columns: S.approve_dm_button_columns || 1,
        welcome_delete_min: S.welcome_delete_min || 0, approve_requests: S.approve_requests ? 1 : 0, approve_dm: S.approve_dm ? 1 : 0, approve_dm_text: S.approve_dm_text,
        moderation_enabled: S.moderation_enabled ? 1 : 0, auto_delete_words: S.auto_delete_words ? 1 : 0, anti_flood: S.anti_flood ? 1 : 0, blocked_words: S.blocked_words,
        suspend_forward_spam: 0, link_allowed_users: S.link_allowed_users, link_allowed_domains: S.link_allowed_domains,
        commands_enabled: S.commands_enabled ? 1 : 0, faq_enabled: S.faq_enabled ? 1 : 0, commands: S.commands || [], commands_revision: S.commands_revision || '',
        ...(isAutoChat() ? {faq_replies:S.faq_replies || [],faq_revision:S.faq_revision || ''} : {}) }); } });
    if (!out.ok) { saving=false; $('#tggModal').classList.remove('is-saving'); $('#tggForm').inert=false; lastSaveError=out.error?.message || 'Could not save the group settings.'; CM.status($('#tggMsg'), 'error', lastSaveError); return false; }
    lastSaveError='';
    S = out.result.settings; modal.dirty = false; paint(); CM.status($('#tggMsg'), 'ok', 'Saved.');
    if (onChange) onChange();
    if (tab === 'automatic') { saving=false; $('#tggModal').classList.remove('is-saving'); $('#tggForm').inert=false; return true; }
    $('#tggForm').inert=true; $('#tggSave').disabled=true;
    try { await publish(); } finally { saving=false; $('#tggModal').classList.remove('is-saving'); $('#tggForm').inert=false; $('#tggSave').disabled=false; }
    return true;
  }
  $('#tggSave').onclick = save;
  $('#tggForm').onsubmit = (e) => { e.preventDefault(); save(); };

  window.TGG = {
    open(row, opts = {}) {
      tab = row.chat_type === 'channel' ? 'access' : 'moderation'; commandTab='replies';
      pend = { welcome: null, approve_dm: null }; previewTarget = 'welcome';
      chatId = Number(row.chat_id); bot = String(row.bot || opts.bot || ''); botChoices=opts.bots || []; onChange = opts.onChange || null; link = null;
      CM.status($('#tggMsg'), '', '');
      modal.dirty = false; modal.open(); load();
    },
  };
})();
</script>
<?php require __DIR__ . '/tg-group-command-editor.php'; endif; ?>

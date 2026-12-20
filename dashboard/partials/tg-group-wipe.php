<?php if (!defined('WAIZ_TGW_LOADED')): define('WAIZ_TGW_LOADED', true); ?>
<?php /* Wipe all messages (owner, 2026-11-26): the whole group, General, or one topic (from the list or by its link,
         e.g. https://t.me/waizearnchat/3866; …/1 = General) — and how much:
           Last 48 hours       the topic stays; Telegram lets bots delete only messages from the last 48 hours.
           Everything, any age the bot deletes the topic with ALL its messages and creates it again (same name and icon,
                               new number) — the only way a bot can remove older messages. General can never be deleted.
         Opened from a group's row in Groups & channels and from "Delete a member's messages" › All members.
         Server: shared/bot-group-wipe.php + shared/bot-group-messages.php. */ ?>
<div class="dash-modal cm-modal" id="tgwModal" aria-hidden="true"><div class="modal-backdrop" data-cm-dismiss></div>
<section class="modal-dialog cm-dialog" role="dialog" aria-modal="true" aria-labelledby="tgwTitle" tabindex="-1">
  <header class="cm-top"><div class="cm-top-id"><span id="tgwChat">GROUP</span><h3 id="tgwTitle">Wipe all messages</h3></div><button type="button" class="cm-ib" data-cm-dismiss aria-label="Close" id="tgwClose"></button></header>
  <div class="cm-body">
    <div class="tgw-target" id="tgwTargetBox" hidden>
      <label class="cm-f"><span>What to wipe</span><select id="tgwTarget"></select></label>
      <label class="cm-f" id="tgwLinkBox" hidden><span>Topic link</span><input id="tgwLink" autocomplete="off" spellcheck="false" maxlength="120" placeholder="https://t.me/waizearnchat/3866"></label>
      <fieldset class="tgw-how" id="tgwHowBox" hidden>
        <legend>How much</legend>
        <label class="tgw-opt"><input type="radio" name="tgwHow" value="recent" checked><span><b>Last 48 hours</b><small id="tgwRecentSub">The topics stay as they are. Telegram lets bots delete only messages from the last 48 hours.</small></span></label>
        <label class="tgw-opt" id="tgwAllOpt"><input type="radio" name="tgwHow" value="all"><span><b>Everything, any age</b><small id="tgwAllSub">The bot deletes the topic with ALL its messages and creates it again with the same name — like new. Its link number changes.</small></span></label>
      </fieldset>
      <label class="cm-f" id="tgwNameBox" hidden><span>Topic name — to create it again</span><input id="tgwName" autocomplete="off" maxlength="128"></label>
    </div>
    <div class="tgw-pending" id="tgwPending" hidden></div>
    <p class="cm-hint" id="tgwLead">Deletes every message the bot can still delete in this group — General and every topic, from every member, admin and bot, pinned posts too. Nobody is banned or removed, and the topics stay.</p>
    <div class="cm-card tgw-note"><b>What Telegram keeps</b><p id="tgwKeep">Telegram lets bots delete only messages from the last 48 hours, and never the “topic created” notices. Older messages stay — unless you choose “Everything, any age”, which resets topics. General itself can never be deleted.</p></div>
    <div class="tgw-prog" id="tgwProg" hidden><div class="tgw-bar" role="progressbar" aria-label="Wipe progress" aria-valuemin="0" aria-valuemax="100"><i id="tgwBar"></i></div><p class="cm-hint" id="tgwInfo" aria-live="polite"></p></div>
  </div>
  <footer class="cm-foot"><span class="cm-msg" id="tgwMessage" role="status"></span><button type="button" class="cm-btn ghost" id="tgwStop" hidden>Stop</button><button type="button" class="cm-btn danger" id="tgwGo">Wipe all messages</button></footer>
</section></div>
<style>
#tgwModal .tgw-target{display:grid;gap:10px;margin-bottom:12px}
#tgwModal .tgw-target select,#tgwModal .tgw-target input:not([type=radio]){width:100%}
#tgwModal .tgw-how{display:grid;gap:8px;margin:0;padding:0;border:0;min-width:0}
#tgwModal .tgw-how legend{padding:0;margin-bottom:6px;font-size:12px;color:var(--muted)}
#tgwModal .tgw-opt{display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border:1px solid var(--line-soft,rgba(255,255,255,.1));border-radius:12px;background:rgba(255,255,255,.02);cursor:pointer}
#tgwModal .tgw-opt:has(input:checked){border-color:rgba(242,120,138,.55);background:rgba(242,120,138,.07)}
#tgwModal .tgw-opt.off{opacity:.5;cursor:not-allowed}
/* company.css styles every .cm-dialog input except checkboxes (width 100%, height 34px…) — radios stay radios here. */
#tgwModal .tgw-opt input[type=radio]{flex:0 0 18px;width:18px;min-width:18px;height:18px;min-height:0;margin:2px 0 0;padding:0;border:0;border-radius:50%;background:none;box-shadow:none;accent-color:#f2788a}
#tgwModal .tgw-opt span{display:grid;gap:2px;min-width:0}
#tgwModal .tgw-opt b{font-size:13px}
#tgwModal .tgw-opt small{color:var(--muted);font-size:12px;line-height:1.4}
#tgwModal .tgw-pending{display:grid;gap:8px;margin-bottom:12px}
#tgwModal .tgw-pending .cm-card{display:flex;gap:10px;align-items:center;justify-content:space-between}
#tgwModal .tgw-note{margin-top:12px;display:grid;gap:4px}
#tgwModal .tgw-note p{margin:0;color:var(--muted);font-size:12px;line-height:1.45}
#tgwModal .tgw-prog{margin-top:14px;display:grid;gap:8px}
#tgwModal .tgw-bar{height:10px;border-radius:999px;background:rgba(255,255,255,.08);overflow:hidden}
#tgwModal .tgw-bar i{display:block;height:100%;width:0;border-radius:inherit;background:linear-gradient(90deg,#f2788a,#ffb36b);transition:width .4s ease}
@media (prefers-reduced-motion:reduce){#tgwModal .tgw-bar i{transition:none}}
</style>
<script>
(() => {
  if (!window.CM) return;
  const $ = s => document.querySelector(s), { ico } = CM;
  const DEST = <?= json_encode(dashApiUrl('destinations.php')) ?>, CSRF = <?= json_encode(dashCsrfToken()) ?>;
  const modal = CM.modal($('#tgwModal'));
  $('#tgwClose').innerHTML = ico('x');
  const nf = new Intl.NumberFormat('en-US');
  let target = null, job = null, targets = null, running = false, stopAsked = false;
  const post = (operation, fields = {}) => CM.must(DEST, { operation, bot: target.bot, chat_id: target.chat_id, csrf_token: CSRF, ...fields }, { timeout: 60000 });
  const STATE = { running: 'Wiping', done: 'Finished', stopped: 'Stopped', failed: 'Stopped by an error' };
  const LEAD_ALL = 'Deletes every message the bot can still delete in this group — General and every topic, from every member, admin and bot, pinned posts too. Nobody is banned or removed, and the topics stay.';
  const how = () => (document.querySelector('input[name=tgwHow]:checked') || {}).value || 'recent';
  /** The picked target: { value sent to the server, label, topic (or null), link?, general?, whole? }. */
  function picked() {
    const v = $('#tgwTarget').value || 'all';
    if (!targets || v === 'all') return { value: 'all', label: 'all messages', whole: true, counts: null };
    if (v === 'general') return { value: 'general', label: 'General', general: true, counts: targets.general };
    if (v === 'link') return { value: $('#tgwLink').value.trim(), label: 'that topic', link: true, counts: null };
    const t = (targets.topics || []).find((x) => 'topic:' + x.thread_id === v);
    return { value: v, label: t ? t.name : 'that topic', topic: t || null, counts: t || null };
  }
  /** Topics a whole-group reset can create again (their name is known); the rest are listed as skipped. */
  const resettable = () => (targets && targets.topics || []).filter((t) => t.topic_name);
  function paintTarget() {
    const p = picked(), forum = !!(targets && targets.forum), box = $('#tgwTargetBox');
    $('#tgwLinkBox').hidden = !p.link;
    const canAll = !!(targets && targets.rights && targets.rights.topics);
    $('#tgwHowBox').hidden = !forum || !!p.general;
    const allOpt = $('#tgwAllOpt'), allInput = allOpt.querySelector('input');
    allInput.disabled = !canAll; allOpt.classList.toggle('off', !canAll);
    if (!canAll && allInput.checked) document.querySelector('input[name=tgwHow][value=recent]').checked = true;
    const everything = forum && !p.general && how() === 'all';
    $('#tgwAllSub').textContent = !canAll ? 'Give the bot the “Manage topics” admin right in this group to use this (it needs it to create a topic again).'
      : p.whole ? 'Resets every topic below — all their messages, any age — then deletes what Telegram allows in General (last 48 hours). Topic link numbers change.'
      : 'The bot deletes the topic with ALL its messages and creates it again with the same name — like new. Its link number changes.';
    $('#tgwNameBox').hidden = !(everything && !p.whole);
    if (!$('#tgwNameBox').hidden && !$('#tgwName').dataset.touched) $('#tgwName').value = (p.topic && p.topic.topic_name) || '';
    if (!targets || box.hidden) { $('#tgwLead').textContent = LEAD_ALL; }
    else if (everything && p.whole) {
      const ok = resettable(), skip = (targets.topics || []).filter((t) => !t.topic_name);
      $('#tgwLead').textContent = 'Resets ' + (ok.length ? ok.map((t) => t.name).join(', ') : 'no topic yet') + ' — every message in them, any age — and deletes General’s messages from the last 48 hours. ' +
        (skip.length ? 'Skipped (the bot has not seen their name yet — reset each one on its own): ' + skip.map((t) => t.name).join(', ') + '. ' : '') +
        'Saved language-chat links move to the new topics by themselves. Nobody is banned.';
    } else if (everything) {
      $('#tgwLead').textContent = (p.link ? 'The topic of this link' : p.label) + ' is deleted with every message in it — any age, pinned ones too — and created again at once with the same name and icon. Its link changes to a new number; saved language-chat links move with it by themselves. Nobody is banned.';
    } else if (p.whole) $('#tgwLead').textContent = LEAD_ALL + ' This also reaches messages from before the bot started logging topics.';
    else if (p.link) $('#tgwLead').textContent = 'Paste a topic link of this group — for example ' + (targets.username ? 'https://t.me/' + targets.username + '/3866' : 'https://t.me/<group>/3866') + ' (…/1 is General). Only that topic is wiped.';
    else {
      const c = p.counts || { recent: 0, older: 0 };
      $('#tgwLead').textContent = 'Deletes the messages the bot saw in ' + p.label + ' during the last 48 hours — everyone’s, pinned ones too: up to ' + nf.format(c.recent) + ' now' +
        (c.older ? ', while ' + nf.format(c.older) + ' older stay' : '') + '. Other topics are not touched. Nobody is banned.' +
        (p.general ? ' General itself can never be deleted, so its older posts stay.' : '') +
        (targets.complete ? '' : ' The bot logs topics since ' + (targets.since ? new Date(targets.since * 1000).toLocaleString() : 'this update') + '; for earlier messages use Whole group.');
    }
    if (!job || job.status !== 'running') $('#tgwGo').textContent = everything ? (p.whole ? 'Wipe everything' : 'Reset ' + (p.link ? 'this topic' : p.label)) : (p.whole ? 'Wipe all messages' : 'Wipe ' + p.label);
  }
  function paintPending() {
    const list = (targets && targets.pending) || [], host = $('#tgwPending');
    host.replaceChildren(); host.hidden = !list.length;
    for (const r of list) {
      const card = document.createElement('div'); card.className = 'cm-card';
      const text = document.createElement('span'); text.textContent = '“' + r.name + '” was deleted but not created again' + (r.last_error ? ' (' + r.last_error + ')' : '') + '.';
      const btn = document.createElement('button'); btn.type = 'button'; btn.className = 'cm-btn primary'; btn.textContent = 'Create it again';
      btn.onclick = async () => {
        btn.disabled = true;
        try { const j = await post('group_topic_recreate', { reset_id: r.id }); CM.status($('#tgwMessage'), 'ok', '“' + j.reset.name + '” is back, empty: ' + (j.reset.link || 'topic ' + j.reset.new) + '.'); refreshTargets(); }
        catch (e) { CM.status($('#tgwMessage'), 'error', e.message); btn.disabled = false; }
      };
      card.append(text, btn); host.append(card);
    }
  }
  function fillTargets(t) {
    targets = t || null;
    const box = $('#tgwTargetBox'), sel = $('#tgwTarget'), keep = sel.value;
    sel.replaceChildren();
    box.hidden = !targets || !targets.forum;
    paintPending();
    if (box.hidden) { paintTarget(); return; }
    const add = (value, text) => { const o = document.createElement('option'); o.value = value; o.textContent = text; sel.append(o); };
    add('all', 'Whole group — General and every topic');
    add('general', 'General' + (targets.general.recent ? ' · ' + nf.format(targets.general.recent) + ' recent' : ''));
    for (const x of targets.topics || []) add('topic:' + x.thread_id, x.name + (x.recent ? ' · ' + nf.format(x.recent) + ' recent' : '') + (x.link ? ' · ' + x.link.replace('https://', '') : ''));
    add('link', 'Another topic — paste its link');
    if ([...sel.options].some((o) => o.value === keep)) sel.value = keep;
    paintTarget();
  }
  $('#tgwTarget').addEventListener('change', () => { delete $('#tgwName').dataset.touched; paintTarget(); });
  $('#tgwLink').addEventListener('input', paintTarget);
  $('#tgwName').addEventListener('input', () => { $('#tgwName').dataset.touched = '1'; });
  document.querySelectorAll('input[name=tgwHow]').forEach((r) => r.addEventListener('change', paintTarget));
  function paint(w) {
    job = w || null;
    const go = $('#tgwGo'), stop = $('#tgwStop'), lock = !!(w && w.status === 'running');
    $('#tgwTarget').disabled = $('#tgwLink').disabled = $('#tgwName').disabled = lock;
    document.querySelectorAll('input[name=tgwHow]').forEach((r) => { r.disabled = lock || (r.value === 'all' && !(targets && targets.rights && targets.rights.topics)); });
    if (!w) { $('#tgwProg').hidden = true; stop.hidden = true; paintTarget(); return; }
    $('#tgwProg').hidden = false;
    $('#tgwBar').style.width = Math.max(2, Number(w.percent) || 0) + '%';
    $('#tgwBar').parentElement.setAttribute('aria-valuenow', String(Number(w.percent) || 0));
    const what = w.scope === 'all' ? (Number(w.percent) || 0) + '% of the message IDs checked' : (Number(w.percent) || 0) + '% of ' + nf.format(w.messages || 0) + ' messages';
    $('#tgwInfo').textContent = [(w.target || 'General and every topic') + ' · ' + (STATE[w.status] || w.status) + ' · ' + what,
      w.kept ? nf.format(w.kept) + ' kept by Telegram (older than 48 hours or a “topic created” notice)' : '',
      w.status === 'done' && w.reached_old ? 'reached messages older than 48 hours' : '', w.last_error || ''].filter(Boolean).join(' · ');
    if (w.status === 'running') go.textContent = 'Continue wiping'; else paintTarget();
    stop.hidden = w.status !== 'running';
  }
  function finished(extra) {
    if (!job) return;
    const more = extra ? ' ' + extra : '';
    // After topic resets ("Everything, any age") only General — and any topic not reset — can still hold older messages.
    if (job.status === 'done' && extra) CM.status($('#tgwMessage'), 'ok', 'Done. ' + extra + ' Only General (no one can delete General) and topics not reset keep messages older than 48 hours.');
    else if (job.status === 'done') CM.status($('#tgwMessage'), 'ok', 'Done — every message Telegram lets the bot delete in ' + (job.scope === 'all' ? 'this group' : job.target) + ' is gone' + (job.reached_old || job.kept ? '. Messages older than 48 hours stay (Telegram rule).' : '.') + more);
    else if (job.status === 'failed') CM.status($('#tgwMessage'), 'error', 'Stopped: ' + (job.last_error || 'Telegram refused') + '. Check the bot’s Delete messages right, then continue.' + more);
    else if (job.status === 'stopped') CM.status($('#tgwMessage'), 'warn', 'Stopped. Messages already deleted stay deleted.' + more);
  }
  async function refreshTargets() {
    try { const r = await post('group_wipe_status'); fillTargets(r.targets); } catch (e) {}
  }
  async function drive(extra) {
    if (running || !job || job.status !== 'running') return;
    running = true; stopAsked = false; $('#tgwGo').disabled = true;
    CM.status($('#tgwMessage'), 'info', 'Deleting… you can close this — the server finishes the wipe either way.');
    try {
      while (job && job.status === 'running' && !stopAsked && $('#tgwModal').getAttribute('aria-hidden') !== 'true') {
        const r = await post('group_wipe_step', { id: job.id });
        paint(r.wipe);
        if (r.wipe && r.wipe.busy) await new Promise(res => setTimeout(res, 2500));
      }
      finished(extra);
      if (job && job.status !== 'running') refreshTargets();
    } catch (e) { CM.status($('#tgwMessage'), 'error', e.message); }
    finally { running = false; $('#tgwGo').disabled = false; }
  }
  /** "Everything, any age": reset topics (each deleted with all its messages and created again). */
  async function resetTopics(list) {
    const done = [], failed = [];
    for (let i = 0; i < list.length; i++) {
      const t = list[i];
      CM.status($('#tgwMessage'), 'info', 'Resetting ' + (t.label || t.name || 'the topic') + (list.length > 1 ? ' (' + (i + 1) + '/' + list.length + ')' : '') + '…');
      try { const j = await post('group_topic_reset', Object.assign({ confirm: 'WIPE', name: t.name || '' }, t.link ? { link: t.link } : { thread: t.thread })); done.push(j.reset); }
      catch (e) { failed.push((t.label || t.name || 'topic') + ': ' + e.message); }
    }
    return { done, failed };
  }
  const resetSummary = (r) => [r.done.length ? r.done.map((x) => '“' + x.name + '” is new' + (x.link ? ' (' + x.link.replace('https://', '') + ')' : '')).join(', ') + '.' : '',
    r.done.some((x) => x.links_updated) ? 'Saved language-chat links moved with them.' : '', r.failed.length ? 'Not reset — ' + r.failed.join('; ') : ''].filter(Boolean).join(' ');
  $('#tgwGo').onclick = async () => {
    if (running || !target) return;
    if (job && job.status === 'running') return drive();
    const p = picked(), everything = !!(targets && targets.forum) && !p.general && how() === 'all';
    if (p.link && !p.value) { CM.status($('#tgwMessage'), 'warn', 'Paste the topic link first.'); $('#tgwLink').focus(); return; }
    if (everything && !p.whole && !$('#tgwName').value.trim()) { CM.status($('#tgwMessage'), 'warn', 'Type the topic’s name so the bot can create it again.'); $('#tgwName').focus(); return; }
    const whole = p.whole;
    const kicker = everything ? 'EVERYTHING, ANY AGE' : whole ? 'WIPE ALL MESSAGES' : 'WIPE ' + String(p.label).toUpperCase();
    const title = everything ? (whole ? 'Wipe everything in ' + target.title + '?' : 'Reset ' + (p.link ? 'this topic' : p.label) + ' in ' + target.title + '?')
      : whole ? 'Wipe ' + target.title + '?' : 'Wipe ' + p.label + ' in ' + target.title + '?';
    const message = everything
      ? (whole ? 'Resets ' + resettable().length + ' topic(s) — every message in them, any age, pinned ones too — and deletes General’s messages from the last 48 hours. Topic link numbers change (saved language-chat links follow). General’s older posts stay: no one can delete General. Nobody is banned. This cannot be undone.'
               : 'Deletes the topic with every message in it — any age — and creates it again as “' + $('#tgwName').value.trim() + '”. Its link number changes (saved language-chat links follow). Nobody is banned. This cannot be undone.')
      : whole ? 'Deletes every message Telegram still lets the bot delete — General and every topic, from everyone (admins and bots too). Messages older than 48 hours and “topic created” notices stay. Nobody is banned. This cannot be undone.'
      : 'Deletes the messages the bot saw in ' + p.label + ' during the last 48 hours — from everyone (admins and bots too). Other topics are not touched. Older messages stay. Nobody is banned. This cannot be undone.';
    const ok = await CM.confirm({ tone: 'danger', icon: 'broom', kicker, title, message, typeToConfirm: 'WIPE', confirmText: $('#tgwGo').textContent });
    if (!ok) return;
    try {
      if (everything && !whole) {
        $('#tgwGo').disabled = true;
        const r = await resetTopics([p.link ? { link: p.value, label: 'the topic', name: $('#tgwName').value.trim() } : { thread: p.topic.thread_id, label: p.label, name: $('#tgwName').value.trim() }]);
        CM.status($('#tgwMessage'), r.failed.length ? 'error' : 'ok', resetSummary(r));
        $('#tgwGo').disabled = false; delete $('#tgwName').dataset.touched;
        refreshTargets();
        return;
      }
      let extra = '';
      if (everything && whole) {
        $('#tgwGo').disabled = true;
        const r = await resetTopics(resettable().map((t) => ({ thread: t.thread_id, label: t.name, name: t.topic_name })));
        extra = resetSummary(r);
        $('#tgwGo').disabled = false;
      }
      CM.status($('#tgwMessage'), 'info', 'Starting…');
      const r = await post('group_wipe_start', { confirm: 'WIPE', target: p.value });
      paint(r.wipe); drive(extra);
    } catch (e) { CM.status($('#tgwMessage'), 'error', e.message); $('#tgwGo').disabled = false; }
  };
  $('#tgwStop').onclick = async () => {
    if (!job || job.status !== 'running') return;
    stopAsked = true;
    try { const r = await post('group_wipe_stop', { id: job.id }); paint(r.wipe); finished(); }
    catch (e) { CM.status($('#tgwMessage'), 'error', e.message); }
  };
  /** TGW.open({ bot, chat_id, title }) */
  window.TGW = { open: async (t) => {
    if (running) { modal.open(); return; }
    target = { bot: String(t.bot), chat_id: String(t.chat_id), title: String(t.title || t.chat_id) };
    $('#tgwChat').textContent = target.title; targets = null; $('#tgwTargetBox').hidden = true; $('#tgwLink').value = ''; $('#tgwName').value = ''; delete $('#tgwName').dataset.touched;
    document.querySelector('input[name=tgwHow][value=recent]').checked = true;
    paint(null); CM.status($('#tgwMessage'), 'info', '');
    modal.open();
    try { const r = await post('group_wipe_status'); fillTargets(r.targets); paint(r.wipe); if (r.wipe && r.wipe.status === 'running') drive(); else finished(); }
    catch (e) { CM.status($('#tgwMessage'), 'error', e.message); }
  } };
})();
</script>
<?php endif; ?>

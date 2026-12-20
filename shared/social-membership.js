/* Shared Social UI. Opening a link never changes membership or pays a reward. */
(() => {
  'use strict';
  const script = document.currentScript;
  const base = new URL('../', script.src);
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const mark = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4 10 12-5v14L4 14zM4 10H2v4h2m3 1 1 6h3l-1-5m9-8 2-2m-2 6h3m-3 4 2 2"/></svg>';
  let options, state, gate, tasks, busy = false, ready, resolveReady, lastCheck = 0, lastStatusCheck = 0, refreshing = false;
  const started = new Set();
  /* The modal's words (2026-11-13). An app whose translator works by key (Pald Earn) mounts with
     options.tx(english, vars); Learnify and Hearnify translate the finished DOM, so English passes through. */
  const tx = (s, vars) => {
    let out = typeof options?.tx === 'function' ? String(options.tx(s, vars) ?? s) : s;
    if (vars) for (const [k, v] of Object.entries(vars)) out = out.split('{' + k + '}').join(String(v));
    return out;
  };
  const asset = path => { try { const u = new URL(path, base); return ['http:','https:'].includes(u.protocol) ? u.href : new URL('images/logo.png',base).href; } catch { return ''; } };
  function openUrl(url) {
    const u = new URL(url);
    if (!['https:','http:'].includes(u.protocol)) return;
    const tg = window.Telegram?.WebApp;
    if (u.hostname === 't.me' && tg?.openTelegramLink) tg.openTelegramLink(u.href);
    else if (tg?.openLink) tg.openLink(u.href);
    else window.open(u.href, '_blank', 'noopener,noreferrer');
  }
  function dialog(kind) {
    const d = document.createElement('dialog');
    // Join to continue has its own design (wzg-*, 2026-11-26); the Social & apps modal keeps wzs-*.
    d.className = kind === 'gate' ? 'wzg' : `wzs-modal wzs-${kind}`;d.dataset.app = options.app;
    d.setAttribute('aria-labelledby',`wzs-${kind}-title`);
    // Escape never closes the gate; it only closes its language sheet.
    d.addEventListener('cancel', e => { if (kind === 'gate') { e.preventDefault(); closeSheet(); } });
    document.body.append(d);return d;
  }
  function showError(d, text) { const p=d?.querySelector('[data-wzs-message]');if(p){p.textContent=text;p.hidden=!text;} }
  async function readState(operation) {
    if(operation==='status')lastStatusCheck=Date.now();
    const r=await options.request(operation);
    if(!r?.ok || !Array.isArray(r.tasks))throw new Error(r?.msg || tx('Membership could not be checked. Please retry.'));
    return r;
  }
  function row(task, required = false) {
    const claimed = task.claimed, joined = task.joined;
    let action = required ? (task.completed_for_onboarding ? 'Completed' : joined ? 'Joined' : 'Join') : claimed ? 'Claimed' : task.kind === 'visit' ? 'Visit' : joined ? 'Claim' : started.has(task.key) ? 'Check' : 'Start';
    const chatLabel = ['group','supergroup'].includes(task.chat_type) ? 'group' : 'channel';
    // Short enough to sit beside the reward chip on a phone (2026-11-13); the intro already says joins are verified.
    const sub = required ? (task.state === 'unavailable' ? 'Verification unavailable · retry' : `Telegram ${chatLabel}`) : task.kind === 'channel' ? `Telegram ${chatLabel}` : task.kind === 'app' ? 'Sign in with Telegram' : task.key === 'tiktok' ? 'Visit · no reward' : 'Explore this app';
    // "Join a Chat": when the bot could not write first, its language chats open right here instead.
    const picker = task.key === 'waizearn_chat' && chats && !joined ? `<div class="wzs-chats" role="group" aria-label="${esc(tx('Choose your chat language'))}"><small>${esc(tx('Choose your chat language'))}</small>${chats.map(c => `<button type="button" data-wzs-chat="${esc(c.url)}" data-no-i18n>${esc(c.label)}</button>`).join('')}</div>` : '';
    return `<article class="wzs-row${joined || (!required && claimed) ? ' is-done' : ''}"><img src="${esc(asset(task.logo))}" alt="" width="44" height="44"><span class="wzs-copy"><b data-no-i18n>${esc(task.title)}</b><small>${esc(tx(sub))}</small>${!required && task.points > 0 ? `<em class="wzs-reward"><span aria-hidden="true">✦</span> +${Number(task.points)}<span class="wzs-unit">${esc(tx(' Points'))}</span></em>` : ''}</span><button type="button" data-wzs-key="${esc(task.key)}" ${required && joined || !required && claimed ? 'disabled' : ''}>${(required ? joined : claimed) ? '<span aria-hidden="true">✓</span> ' : ''}${esc(tx(action))}</button></article>${picker}`;
  }
  /* "Join a Chat" (owner, 2026-11-24): like /start, this app's own bot sends "Select your group chat language"
     (Global WaizEarn chat, Tagalog, English, Indo, Russian) and its chat opens. A member who never started
     the bot cannot be written to first, so the same chats are listed inside the modal instead. */
  let chats = null, chatBusy = false;
  const repaint = () => { if (gate?.open) paintGate(); if (tasks?.open) paintTasks(); };
  const bindChats = root => root.querySelectorAll('[data-wzs-chat]').forEach(b => b.onclick = () => openUrl(b.dataset.wzsChat));
  async function joinChat(task, button) {
    if (chatBusy) return;
    chatBusy = true; started.add(task.key);
    if (button) { button.disabled = true; button.textContent = tx('Opening…'); }
    let r = null;
    try { r = await options.request('chat_menu'); } catch {}
    chatBusy = false;
    if (r?.sent && /^[A-Za-z][A-Za-z0-9_]{4,31}$/.test(r.bot || '')) { chats = null; repaint(); openUrl('https://t.me/' + r.bot); return; }
    chats = Array.isArray(r?.chats) && r.chats.length ? r.chats.filter(c => /^https:\/\/t\.me\//.test(c.url || '')) : [];
    if (!chats.length) chats = [{ key: 'global', label: '🌐 GLOBAL CHAT · WaizEarn', url: task.url }];
    repaint();
  }
  /* Join to continue (owner, 2026-11-26): exactly three cards — Waiz Earn Community, SlumberLoot, then "Select your
     chat language", which opens a language sheet with the WaizEarn Chat topics. Each card is checked with Telegram
     when the member comes back (and a few times after a tap); opening a link never marks a card done. The modal is
     built once and then updated in place, so its motion stays smooth. */
  const ICON = {
    hero: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8.5 8.5 0 0 1-12.3 7.6L3.5 21l1.4-5.1A8.5 8.5 0 1 1 21 12z"/><path d="m8.6 12.2 2.4 2.4 4.6-4.8"/></svg>',
    check: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.4 4.4L19 7.5"/></svg>',
    go: '<svg class="wzg-go" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>',
    globe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.6 2.6 3.9 5.6 3.9 9s-1.3 6.4-3.9 9c-2.6-2.6-3.9-5.6-3.9-9S9.4 5.6 12 3z"/></svg>',
    // v3 (2026-11-26): the Telegram plane on the big button, its arrow, the hint's refresh mark and the trust line's lock.
    tg: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.4 4.3 18.3 19c-.2 1-.9 1.3-1.8.8l-4.7-3.5-2.3 2.2c-.3.3-.5.5-1 .5l.3-4.8 8.7-7.9c.4-.3-.1-.5-.6-.2L6.2 13 1.6 11.6c-1-.3-1-1 .2-1.5L20.1 3c.9-.3 1.6.2 1.3 1.3z"/></svg>',
    arrow: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>',
    sync: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12a8 8 0 0 1-14.1 5.2M4 12a8 8 0 0 1 14.1-5.2"/><path d="M18.5 3v4h-4M5.5 21v-4h4"/></svg>',
    lock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2.5"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>',
  };
  /* Windows has no flag emoji (a flag shows as two letters), so the language flags are drawn here; any other flag keeps
     its emoji. */
  const FLAGS = {
    PH: '<svg viewBox="0 0 30 20" aria-hidden="true"><path fill="#0038a8" d="M0 0h30v10H0z"/><path fill="#ce1126" d="M0 10h30v10H0z"/><path fill="#fff" d="M0 0l17.3 10L0 20z"/><circle cx="6" cy="10" r="2.7" fill="#fcd116"/></svg>',
    GB: '<svg viewBox="0 0 60 30" aria-hidden="true" preserveAspectRatio="none"><path fill="#012169" d="M0 0h60v30H0z"/><path stroke="#fff" stroke-width="6" d="M0 0l60 30M60 0L0 30"/><path stroke="#c8102e" stroke-width="2.4" d="M0 0l60 30M60 0L0 30"/><path stroke="#fff" stroke-width="10" d="M30 0v30M0 15h60"/><path stroke="#c8102e" stroke-width="6" d="M30 0v30M0 15h60"/></svg>',
    ID: '<svg viewBox="0 0 30 20" aria-hidden="true"><path fill="#e70011" d="M0 0h30v10H0z"/><path fill="#fff" d="M0 10h30v10H0z"/></svg>',
    RU: '<svg viewBox="0 0 30 20" aria-hidden="true"><path fill="#fff" d="M0 0h30v6.7H0z"/><path fill="#0039a6" d="M0 6.7h30v6.6H0z"/><path fill="#d52b1e" d="M0 13.3h30V20H0z"/></svg>',
  };
  const flagCode = f => { const c = [...String(f || '')].map(x => x.codePointAt(0)); return c.length === 2 && c.every(n => n >= 0x1F1E6 && n <= 0x1F1FF) ? String.fromCharCode(c[0] - 0x1F1A5, c[1] - 0x1F1A5) : ''; };
  const flag = (f, cls) => f === '🌐' ? `<span class="${cls} wzg-globe" aria-hidden="true">${ICON.globe}</span>`
    : FLAGS[flagCode(f)] ? `<span class="${cls} wzg-pic" aria-hidden="true">${FLAGS[flagCode(f)]}</span>` : `<span class="${cls}" aria-hidden="true">${esc(f || '💬')}</span>`;
  const LANG_KEY = 'wzs_chat_lang', POLL = [6000, 15000, 30000, 60000];
  let pollTimer = 0, chatCache = [];
  const savedLang = () => { try { return localStorage.getItem(LANG_KEY) || ''; } catch { return ''; } };
  const saveLang = key => { try { localStorage.setItem(LANG_KEY, key); } catch {} };
  // Text is (re)written only when its English changes: Learnify and Hearnify translate the DOM after it is written.
  const say = (el, s, vars) => { if (!el) return; const k = s + (vars ? JSON.stringify(vars) : ''); if (el.dataset.en === k) return; el.dataset.en = k; el.textContent = tx(s, vars); };
  const gateTasks = () => (state?.tasks || []).filter(t => t.required).sort((a, b) => (a.gate || 9) - (b.gate || 9));
  function chatList() {
    const list = Array.isArray(state?.chats) ? state.chats.filter(c => /^https:\/\/t\.me\//.test(c.url || '')) : [];
    if (list.length) return chatCache = list;
    // The server stops sending the list once everything is confirmed: the success moment keeps the last one.
    if (chatCache.length) return chatCache;
    const t = (state?.tasks || []).find(x => x.key === 'waizearn_chat');
    return t ? [{ key: 'global', flag: '🌐', name: 'WaizEarn Chat', sub: '@waizearnchat', url: t.url }] : [];
  }
  /* v3 (owner, 2026-11-26: "change the entire Join to Continue modal design … more better than the old"): a guided
     timeline — a progress ring around the mark, the steps on a rail, the NEXT step opened with one big button and a
     hint, finished steps folded with a check, a live "checking automatically" line, and confetti when all are done. */
  function buildGate() {
    gate.dataset.built = '1';
    gate.innerHTML = `<div class="wzg-aura" aria-hidden="true"><i></i><i></i></div>
      <div class="wzg-body">
        <header class="wzg-head">
          <div class="wzg-ring" data-g="ring" role="progressbar" aria-valuemin="0">
            <svg viewBox="0 0 100 100" aria-hidden="true"><defs><linearGradient id="wzg-grad" x1="0" y1="0" x2="1" y2="1"><stop offset="0" style="stop-color:var(--g-acc)"/><stop offset="1" style="stop-color:var(--g-acc2)"/></linearGradient></defs><circle class="wzg-ring-bg" cx="50" cy="50" r="44"/><circle class="wzg-ring-fg" data-g="ring-fg" cx="50" cy="50" r="44" pathLength="100"/></svg>
            <span class="wzg-mark">${ICON.hero}</span><span class="wzg-count" data-g="count" data-no-i18n></span>
          </div>
          <p class="wzg-eyebrow" data-g="eyebrow"></p><h2 id="wzs-gate-title" data-g="title"></h2><p class="wzg-intro" data-g="intro"></p>
        </header>
        <p class="wzg-left" data-g="left" aria-live="polite"></p>
        <ol class="wzg-steps" data-g="steps"></ol>
        <p class="wzg-msg" data-wzs-message role="status" hidden></p>
        <p class="wzg-auto" data-g="auto" hidden><i aria-hidden="true"></i><span data-g="auto-t"></span></p>
        <button type="button" class="wzg-cta" data-wzs-check></button>
        <p class="wzg-foot">${ICON.lock}<span data-g="foot"></span></p>
      </div>
      <section class="wzg-sheet" data-g="sheet" role="dialog" aria-modal="true" aria-labelledby="wzg-sheet-title" hidden>
        <div class="wzg-scrim" data-g="scrim"></div>
        <div class="wzg-panel"><span class="wzg-grab" aria-hidden="true"></span>
          <div class="wzg-panel-head"><h3 id="wzg-sheet-title" data-g="sheet-title"></h3><button type="button" class="wzg-x" data-g="sheet-x">×</button></div>
          <p class="wzg-panel-intro" data-g="sheet-intro"></p>
          <div class="wzg-langs" data-g="langs"></div>
        </div>
      </section>`;
    const $ = k => gate.querySelector(`[data-g="${k}"]`);
    say($('eyebrow'), 'WELCOME TO {app}', {app: options.app.toUpperCase()});
    say($('title'), 'Join to continue');
    say($('intro'), 'Three quick steps — we check each one automatically.');
    say($('foot'), 'Telegram-verified · free · takes about 30 seconds');
    say($('auto-t'), 'Checking automatically');
    say($('sheet-title'), 'Select your chat language');
    say($('sheet-intro'), 'Join the WaizEarn Chat topic for your language. One chat is enough.');
    $('sheet-x').setAttribute('aria-label', tx('Close'));
    $('sheet-x').onclick = closeSheet;
    $('scrim').onclick = closeSheet;
    gate.querySelector('[data-wzs-check]').onclick = () => { if (state?.unlocked) release(); else check(true); };
  }
  function stepHtml(t, i) {
    const chat = t.key === 'waizearn_chat';
    return `<li class="wzg-step" data-key="${esc(t.key)}" style="--i:${i}">`
      + `<span class="wzg-node" aria-hidden="true"><b>${i + 1}</b>${ICON.check}</span>`
      + `<div class="wzg-card"><div class="wzg-row">`
      + `<span class="wzg-logo${t.logo ? '' : ' wzg-noimg'}"><i class="wzg-fb" aria-hidden="true" data-no-i18n>${esc(String(t.title || '?').trim().charAt(0).toUpperCase())}</i>${t.logo ? `<img src="${esc(asset(t.logo))}" alt="" width="46" height="46" decoding="async" referrerpolicy="no-referrer">` : ''}</span>`
      + `<span class="wzg-copy"><em class="wzg-badge" data-g="badge"></em><b data-g="name"${chat ? '' : ' data-no-i18n'}>${chat ? '' : esc(t.title)}</b><small data-g="sub"></small>${chat ? '<span class="wzg-extra" data-g="extra"></span>' : ''}</span>`
      + `<button type="button" class="wzg-act" data-wzg-key="${esc(t.key)}"><span class="wzg-tick" aria-hidden="true">${ICON.check}</span><span data-g="act"></span></button>`
      + `</div><div class="wzg-expand">`
      + `<button type="button" class="wzg-big" data-wzg-key="${esc(t.key)}">${chat ? ICON.globe : ICON.tg}<span data-g="big"></span>${chat ? '' : `<b data-no-i18n>${esc(t.title)}</b>`}${ICON.arrow}</button>`
      + `<p class="wzg-hint">${ICON.sync}<span data-g="hint"></span></p>`
      + `</div></div></li>`;
  }
  function bindSteps(box) {
    box.querySelectorAll('.wzg-logo img').forEach(img => {
      const fail = () => img.closest('.wzg-logo')?.classList.add('wzg-noimg');
      img.addEventListener('error', fail);
      if (img.complete && !img.naturalWidth) fail();
    });
    box.querySelectorAll('[data-wzg-key]').forEach(b => b.onclick = () => {
      const t = (state?.tasks || []).find(x => x.key === b.dataset.wzgKey);
      if (!t || t.joined) return;
      if (t.key === 'waizearn_chat') { openSheet(); return; }
      started.add(t.key); paintGate(); openUrl(t.url); autoCheck();
    });
  }
  function paintGate() {
    if(!gate?.open)return;
    if(!gate.dataset.built)buildGate();
    gate.classList.toggle('wzg-busy', busy);
    const list = gateTasks(), box = gate.querySelector('[data-g="steps"]');
    const keys = list.map(t => t.key).join(',') || '-';
    if (box.dataset.keys !== keys) {
      box.dataset.keys = keys;
      box.innerHTML = list.length ? list.map(stepHtml).join('') : `<li class="wzg-loading" role="status">${esc(tx('Checking your memberships…'))}</li>`;
      bindSteps(box);
    }
    const doneCount = list.filter(t => t.joined).length;
    const left = state?.unlocked ? 0 : (state?.required_left ?? list.length - doneCount);
    const next = list.find(t => !t.joined), picked = chatList().find(c => c.key === savedLang());
    const win = gate.classList.contains('wzg-win');
    for (const li of box.querySelectorAll('.wzg-step')) {
      const t = list.find(x => x.key === li.dataset.key);
      if (!t) continue;
      const chat = t.key === 'waizearn_chat';
      li.classList.toggle('wzg-done', !!t.joined || win);
      li.classList.toggle('wzg-next', !win && !t.joined && t === next);
      if (chat) say(li.querySelector('[data-g="name"]'), t.title || 'Select your chat language');
      const sub = li.querySelector('[data-g="sub"]');
      const warn = !t.joined && (t.state === 'unavailable' || (t.state === 'not_joined' && started.has(t.key)));
      say(sub, !t.joined && t.state === 'unavailable' ? 'Verification unavailable · retry' : warn ? 'Not joined yet'
        : t.sub || (['group','supergroup'].includes(t.chat_type) ? 'Telegram group' : 'Telegram channel'));
      sub.classList.toggle('wzg-warn', warn);
      const btn = li.querySelector('.wzg-act');
      btn.disabled = !!t.joined || win;
      say(btn.querySelector('[data-g="act"]'), t.joined || win ? 'Joined' : chat ? 'Choose' : 'Join');
      say(li.querySelector('[data-g="badge"]'), 'Next step');
      // The opened step: one big button ("Join <name>" / "Choose your chat language") and where it leads.
      say(li.querySelector('[data-g="big"]'), chat ? 'Choose your chat language' : 'Join');
      say(li.querySelector('[data-g="hint"]'), 'Opens Telegram — come back here and we’ll check it for you.');
      const big = li.querySelector('.wzg-big');
      if (big) big.disabled = !!t.joined || win;
      const extra = li.querySelector('[data-g="extra"]');
      if (extra) {
        const html = picked ? `<span class="wzg-pick">${flag(picked.flag, 'wzg-mini')}<span data-no-i18n>${esc(picked.name || picked.label || '')}</span></span>`
          : `<span class="wzg-flags" aria-hidden="true">${chatList().map(c => flag(c.flag, 'wzg-mini')).join('')}</span>`;
        if (extra.dataset.html !== html) { extra.dataset.html = html; extra.innerHTML = html; }
      }
    }
    // The ring: how many of the steps are confirmed.
    const total = list.length, done = state?.unlocked || win ? total : doneCount;
    const ring = gate.querySelector('[data-g="ring"]'), fg = gate.querySelector('[data-g="ring-fg"]');
    if (fg) fg.style.strokeDashoffset = String(total ? 100 - Math.round(done / total * 100) : 100);
    ring.setAttribute('aria-valuemax', String(total)); ring.setAttribute('aria-valuenow', String(done));
    const count = gate.querySelector('[data-g="count"]');
    if (count) count.textContent = total ? `${done}/${total}` : '…';
    say(gate.querySelector('[data-g="title"]'), win ? 'You’re all set!' : 'Join to continue');
    const leftEl = gate.querySelector('[data-g="left"]');
    if (list.length) say(leftEl, left ? '{n} left to join' : 'All memberships confirmed', left ? {n: left} : null);
    leftEl.classList.toggle('wzg-all', !left && list.length > 0);
    // "Checking automatically" while the member is away in Telegram (after a tap) and nothing is confirmed yet.
    const auto = gate.querySelector('[data-g="auto"]');
    if (auto) auto.hidden = !(pollTimer && left > 0 && !busy);
    const cta = gate.querySelector('[data-wzs-check]');
    cta.disabled = busy;
    // Nothing loaded yet (the check failed): the button retries instead of promising the app.
    const ctaKey = busy ? 'busy' : !list.length ? 'retry' : left ? 'again' : 'go';
    cta.classList.toggle('wzg-quiet', ctaKey === 'again' || ctaKey === 'retry');
    if (cta.dataset.k !== ctaKey) {
      cta.dataset.k = ctaKey;
      cta.innerHTML = busy ? `<span class="wzg-spin" aria-hidden="true"></span><span>${esc(tx('Checking membership…'))}</span>`
        : `<span>${esc(tx(ctaKey === 'retry' ? 'Retry' : left ? 'I’ve joined — check again' : 'Continue to app'))}</span>`;
    }
    if (!gate.querySelector('[data-g="sheet"]').hidden) paintSheet();
  }
  function paintSheet() {
    const box = gate?.querySelector('[data-g="langs"]');
    if (!box) return;
    const picked = savedLang();
    const html = chatList().map((c, i) => `<button type="button" class="wzg-lang${c.key === picked ? ' wzg-picked' : ''}" data-wzg-lang="${esc(c.key)}" style="--i:${i}">${flag(c.flag, 'wzg-flag')}<span class="wzg-lang-tx"><b data-no-i18n>${esc(c.name || c.label || '')}</b><small data-no-i18n>${esc(c.sub || '')}</small></span>${c.key === picked ? `<em>${esc(tx('Your chat'))}</em>` : ICON.go}</button>`).join('');
    if (box.dataset.html === html) return;
    box.dataset.html = html; box.innerHTML = html;
    box.querySelectorAll('[data-wzg-lang]').forEach(b => b.onclick = () => pickLang(b.dataset.wzgLang));
  }
  function openSheet() {
    const sheet = gate?.querySelector('[data-g="sheet"]');
    if (!sheet || !sheet.hidden) return;
    paintSheet();
    sheet.classList.remove('wzg-closing'); sheet.hidden = false; gate.classList.add('wzg-sheet-on');
    (sheet.querySelector('.wzg-picked') || sheet.querySelector('.wzg-lang'))?.focus({preventScroll: true});
  }
  function closeSheet() {
    const sheet = gate?.querySelector('[data-g="sheet"]');
    if (!sheet || sheet.hidden || sheet.classList.contains('wzg-closing')) return;
    sheet.classList.add('wzg-closing'); gate.classList.remove('wzg-sheet-on');
    setTimeout(() => { sheet.hidden = true; sheet.classList.remove('wzg-closing'); }, 200);
    gate.querySelector('[data-wzg-key="waizearn_chat"]')?.focus({preventScroll: true});
  }
  function pickLang(key) {
    const c = chatList().find(x => x.key === key);
    if (!c) return;
    saveLang(key); started.add('waizearn_chat');
    closeSheet(); paintGate();
    openUrl(c.url); autoCheck();
  }
  // After a tap the member is usually in Telegram for a moment: check again a few times while the gate is open.
  function autoCheck() {
    clearTimeout(pollTimer);
    let n = 0;
    const tick = () => {
      if (!gate?.open) { pollTimer = 0; return; }
      if (!document.hidden && !busy) check();
      if (++n < POLL.length) pollTimer = setTimeout(tick, POLL[n] - POLL[n - 1]);
      else { pollTimer = 0; paintGate(); }   // the last check: the "checking automatically" line goes away
    };
    pollTimer = setTimeout(tick, POLL[0]);
    paintGate();
  }
  // All three confirmed while the gate is open: the ring closes, confetti, "You're all set!", then the app.
  function finish() {
    if (!gate?.open) { release(); return; }
    if (gate.classList.contains('wzg-win')) return;
    clearTimeout(pollTimer); pollTimer = 0;
    gate.classList.add('wzg-win'); closeSheet(); paintGate();
    if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
      const box = document.createElement('div'); box.className = 'wzg-confetti'; box.setAttribute('aria-hidden', 'true');
      const colors = ['var(--g-acc)', 'var(--g-acc2)', 'var(--g-ok)', '#ffffff', '#ff7ab6', '#7cc4ff'];
      for (let i = 0; i < 46; i++) {
        const p = document.createElement('i'), a = Math.random() * Math.PI * 2, d = 90 + Math.random() * 170;
        p.style.cssText = `--x:${Math.round(Math.cos(a) * d)}px;--y:${Math.round(Math.sin(a) * d * .75 + 80)}px;--r:${Math.round(Math.random() * 720 - 360)}deg;--c:${colors[i % colors.length]};--d:${(Math.random() * .12).toFixed(2)}s`;
        box.append(p);
      }
      gate.append(box);
    }
    setTimeout(release, 1500);
  }
  function release() {
    clearTimeout(pollTimer);
    const g = gate; gate = null;
    if (g) {
      const calm = matchMedia('(prefers-reduced-motion: reduce)').matches;
      if (g.open && !calm) { g.classList.add('wzg-out'); setTimeout(() => { try { g.close(); } catch {} g.remove(); }, 260); }
      else { try { g.close(); } catch {} g.remove(); }
    }
    resolveReady?.(state);resolveReady=null;
  }
  async function check(force=false) {
    if(busy || !options)return;
    if(!force && Date.now()-lastCheck<3000)return;
    busy=true;paintGate();
    try {
      state=await readState('verify');lastCheck=Date.now();
      if(state.demo || state.unlocked)finish();
      else { paintGate();if(!state.telegram_connected)showError(gate,tx('Open this app from its Telegram bot to verify your membership.'));else if(state.tasks.some(t=>t.required&&t.state==='unavailable'))showError(gate,tx('We couldn’t confirm a membership yet. Please retry in a moment.')); }
      if(tasks?.open)paintTasks();
    } catch(e) { paintGate();showError(gate,e.message || tx('Could not check Telegram. Please retry.')); }
    finally { busy=false; if(gate?.open){const text=gate.querySelector('[data-wzs-message]')?.textContent;paintGate();showError(gate,text);} }
  }
  function paintTasks() {
    if(!tasks)return;
    // A channel without Points (SlumberLoot, 2026-11-26) is a Join to continue card only: nothing to claim here.
    const social=(state?.tasks || []).filter(t=>(t.kind==='channel'&&t.points>0)||t.key==='tiktok');
    const exclusive=(state?.tasks || []).filter(t=>t.target_app);
    const section=(title,rows)=>`<section class="wzs-section"><header><h3>${esc(tx(title))}</h3><small>${esc(tx('{a}/{b} claimed', {a: rows.filter(t=>t.claimed).length, b: rows.filter(t=>t.points>0).length}))}</small></header><div class="wzs-list">${rows.map(t=>row(t)).join('')}</div></section>`;
    tasks.innerHTML=`<header class="wzs-head"><div><p class="wzs-eyebrow">${esc(tx('CONNECT & DISCOVER'))}</p><h2 id="wzs-tasks-title">${esc(tx('Social & apps'))}</h2></div><button type="button" class="wzs-close" aria-label="Close Social tasks">×</button></header><p class="wzs-intro">${esc(tx('Verified joins. One reward per task, in this app.'))}</p>${section('Social',social)}${exclusive.length?section('Exclusive',exclusive):''}<p class="wzs-message" data-wzs-message role="status" hidden></p><small class="wzs-foot">${esc(tx('Opening a link does not claim Points. Telegram rewards require membership; app rewards require a signed-in account.'))}</small>`;
    tasks.querySelector('.wzs-close').onclick=()=>tasks.close();
    bindChats(tasks);
    tasks.querySelectorAll('[data-wzs-key]').forEach(b=>b.onclick=async()=>{
      const t=state.tasks.find(t=>t.key===b.dataset.wzsKey);
      if(t.kind==='visit'){openUrl(t.url);return;}
      if(!t.joined&&!started.has(t.key)){if(t.key==='waizearn_chat'){joinChat(t,b);return;}started.add(t.key);openUrl(t.url);paintTasks();return;}
      if(busy)return;busy=true;b.disabled=true;b.textContent=tx('Checking…');
      try{
        const r=await options.request('claim',t.key);
        if(r.join_required){tasks.close();busy=false;await requireJoin();return;}
        if(r.ok){state=await readState('status');await options.onRefresh?.();paintTasks();}
        showError(tasks,r.msg || tx(r.ok?'Reward added.':'Not confirmed yet.'));
      }catch(e){showError(tasks,e.message||tx('The reward could not be confirmed. Try again.'));}
      finally{busy=false;if(b.isConnected){b.disabled=false;b.textContent=tx(t.joined?'Claim':'Check');}}
    });
  }
  async function openTasks() {
    if(!options)return;
    if(gate?.open){gate.focus();return;}
    if(!tasks){tasks=dialog('tasks');tasks.addEventListener('click',e=>{if(e.target===tasks)tasks.close();});}
    tasks.innerHTML=`<div class="wzs-loading" role="status">${esc(tx('Loading Social tasks…'))}</div>`;
    if(!tasks.open)tasks.showModal();
    try{state=await readState('status');if(!state.demo&&!state.unlocked){tasks.close();await requireJoin();return;}paintTasks();}
    catch(e){tasks.innerHTML=`<h2 id="wzs-tasks-title">${esc(tx('Could not load'))}</h2><p>${esc(e.message)}</p><button type="button" class="wzs-continue">${esc(tx('Retry'))}</button><button type="button" class="wzs-close" aria-label="Close">×</button>`;tasks.querySelector('.wzs-continue').onclick=openTasks;tasks.querySelector('.wzs-close').onclick=()=>tasks.close();}
  }
  async function requireJoin() {
    if(!options)return;
    try{state=await readState('status');if(state.demo||state.unlocked){release();return;}}catch{}
    await check(true);
    if(state?.demo||state?.unlocked){release();return;}
    if(!gate){gate=dialog('gate');gate.showModal();paintGate();}
  }
  async function mount(config) {
    if(options)return ready;
    options=config;ready=new Promise(resolve=>resolveReady=resolve);
    // Check the saved account before creating a modal, so returning users never see a flash.
    try {
      state=await readState('status');
      if(state.demo||state.unlocked){release();return ready;}
      await check(true);
      if(state?.unlocked){release();return ready;}
    }catch{}
    if(!gate){gate=dialog('gate');gate.showModal();}paintGate();
    if(!state)showError(gate,tx('Membership could not be checked. Please retry.'));
    return ready;
  }
  document.addEventListener('click',e=>{if(e.target.closest?.('[data-waiz-social-open]')){e.preventDefault();openTasks();}});
  const resumed=async()=>{
    if(!options||document.hidden)return;
    if(gate?.open){check();return;}
    if(busy||refreshing||Date.now()-lastStatusCheck<30000)return;
    refreshing=true;
    try{await requireJoin();}finally{refreshing=false;}
  };
  window.addEventListener('focus',resumed);window.addEventListener('pageshow',resumed);document.addEventListener('visibilitychange',resumed);
  window.WaizSocial={mount,openTasks,requireJoin,get locked(){return !!gate?.open;}};
})();

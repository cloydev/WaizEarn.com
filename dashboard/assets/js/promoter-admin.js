/* Dashboard › Promoters — the rebuilt manager (2026-11-19).
   One script renders every Promoters page (data-page on #pmAdmin) from api/promoter.php. It is a classic script that
   is safe to run again: dashboard-nav.js re-executes page scripts after each soft navigation. Names, bios, captions,
   notes and URLs come from members and TikTok, so text only ever goes in with textContent (never innerHTML). */
(() => {
  'use strict';
  const root = document.getElementById('pmAdmin');
  if (!root || root.dataset.ready === '1') return;
  root.dataset.ready = '1';
  const API = root.dataset.api || 'api/promoter.php';
  const PAGE = root.dataset.page || 'overview';
  const TZ = 'Asia/Manila';
  const QS = new URLSearchParams(location.search);
  let USD_PER_PHP = 1 / 60;

  // ------------------------------------------------------------------ DOM kit
  const ICONS = {
    ok: '<path d="M20 6 9 17l-5-5"/>',
    warn: '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>',
    bad: '<circle cx="12" cy="12" r="9"/><path d="m15 9-6 6M9 9l6 6"/>',
    info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    mute: '<circle cx="12" cy="12" r="9"/><path d="M8 12h8"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    play: '<path d="m8 5 11 7-11 7Z"/>',
    ext: '<path d="M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"/>',
    bolt: '<path d="M13 2 4 14h7l-1 8 9-12h-7Z"/>',
    tiktok: '<path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.5 2.6 2.4 4.4 5 4.6"/>',
    clip: '<rect x="6" y="2.5" width="12" height="19" rx="2.5"/><path d="m10.5 9.5 4 2.5-4 2.5Z"/>',
    agent: '<circle cx="9" cy="8" r="3"/><path d="M3.5 20v-2a5.5 5.5 0 0 1 11 0v2"/><path d="M16 5.3a3 3 0 0 1 0 5.4M17 14a5 5 0 0 1 3.5 4.8V20"/>',
    wallet: '<path d="M4 6.5h14a2 2 0 0 1 2 2V19H4a2 2 0 0 1-2-2V6.5a3 3 0 0 1 3-3h12"/><path d="M15 11h5v5h-5a2.5 2.5 0 0 1 0-5Z"/>',
    download: '<path d="M12 4v11M7 10l5 5 5-5M5 20h14"/>',
    refresh: '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    bot: '<rect x="4" y="7" width="16" height="13" rx="3"/><path d="M12 3v4M8 12h.01M16 12h.01M8 16h8"/>',
    coins: '<ellipse cx="12" cy="6" rx="7.5" ry="3"/><path d="M4.5 6v5c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3V6M4.5 11v5c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3v-5"/>',
    log: '<path d="M5 4h14v17H5z"/><path d="M8 2h8v4H8zM8 10h8M8 14h8M8 18h5"/>',
    star: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9Z"/>',
  };
  function icon(name, cls) {
    const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    for (const [k, v] of [['viewBox', '0 0 24 24'], ['fill', 'none'], ['stroke', 'currentColor'], ['stroke-width', '1.9'], ['stroke-linecap', 'round'],
      ['stroke-linejoin', 'round'], ['aria-hidden', 'true'], ['focusable', 'false'], ['class', cls || 'pma-ic']]) s.setAttribute(k, v);
    s.innerHTML = ICONS[name] || ''; // constant markup only
    return s;
  }
  function el(tag, attrs, ...kids) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') n.className = v;
      else if (k === 'text') n.textContent = String(v);
      else if (k === 'on') for (const [ev, fn] of Object.entries(v)) n.addEventListener(ev, fn);
      else if (k === 'dataset') Object.assign(n.dataset, v);
      else if (k === 'value' || k === 'checked' || k === 'disabled' || k === 'selected' || k === 'hidden') n[k] = v;
      else n.setAttribute(k, v === true ? '' : String(v));
    }
    for (const k of kids.flat(Infinity)) if (k != null && k !== false && k !== '') n.append(k instanceof Node ? k : String(k));
    return n;
  }
  const safeUrl = (u) => (typeof u === 'string' && /^https:\/\/[^\s<>"']+$/i.test(u) ? u : null);
  const initial = (s) => (String(s || '?').trim().charAt(0) || '?').toUpperCase();

  // ------------------------------------------------------------------ formatting
  const nf = new Intl.NumberFormat('en-US');
  const num = (n) => nf.format(Number(n) || 0);
  function compact(n) {
    n = Number(n) || 0;
    const a = Math.abs(n);
    if (a < 10000) return nf.format(n);
    const [d, u] = a >= 1e9 ? [1e9, 'B'] : a >= 1e6 ? [1e6, 'M'] : [1e3, 'K'];
    return (n / d).toFixed(a / d >= 100 ? 0 : 1).replace(/\.0$/, '') + u;
  }
  function usd(micro) {
    const v = (Number(micro) || 0) / 1e6, a = Math.abs(v);
    return (v < 0 ? '−' : '') + '$' + a.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: a > 0 && a < 1 ? 4 : 2 });
  }
  const peso = (micro) => '₱' + ((Number(micro) || 0) / 1e6 / USD_PER_PHP).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const utc = (s) => (s ? new Date(String(s).replace(' ', 'T') + 'Z') : null);
  const dtf = new Intl.DateTimeFormat('en-US', { timeZone: TZ, month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  const df = new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', month: 'short', day: 'numeric' });
  const dfy = new Intl.DateTimeFormat('en-US', { timeZone: 'UTC', month: 'short', day: 'numeric', year: 'numeric' });
  function when(s) { const d = utc(s); return d && !isNaN(d) ? dtf.format(d) : '—'; }
  function day(s, year) { if (!s) return '—'; const d = new Date(String(s).slice(0, 10) + 'T12:00:00Z'); return isNaN(d) ? String(s) : (year ? dfy : df).format(d); }
  function ago(s) {
    const d = utc(s);
    if (!d || isNaN(d)) return 'never';
    const sec = Math.round((Date.now() - d.getTime()) / 1000);
    if (sec < 45) return 'just now';
    if (sec < 3600) return Math.round(sec / 60) + ' min ago';
    if (sec < 86400) return Math.round(sec / 3600) + ' h ago';
    if (sec < 86400 * 30) return Math.round(sec / 86400) + ' d ago';
    return when(s);
  }
  function range(a, b) {
    if (!a || !b) return '—';
    const x = new Date(a + 'T12:00:00Z'), y = new Date(b + 'T12:00:00Z');
    return x.getUTCMonth() === y.getUTCMonth() ? df.format(x) + '–' + y.getUTCDate() : df.format(x) + ' – ' + df.format(y);
  }
  function cycleLabel(key) {
    const m = /^(\d{4})-(\d{2})-([AB])$/.exec(String(key || ''));
    if (!m) return String(key || '—');
    const y = +m[1], mo = +m[2], last = new Date(Date.UTC(y, mo, 0)).getUTCDate(), mm = String(mo).padStart(2, '0');
    return m[3] === 'A' ? range(`${y}-${mm}-01`, `${y}-${mm}-15`) : range(`${y}-${mm}-16`, `${y}-${mm}-${last}`);
  }
  const ACTIONS = {
    'tiktok.approve': 'TikTok approved', 'tiktok.decline': 'TikTok declined', 'tiktok.to_admin': 'TikTok check needs you', 'tiktok.followers': 'Followers updated',
    'clip.submit': 'Clip sent', 'clip.approve': 'Clip approved', 'clip.decline': 'Clip declined', 'clip.recount': 'Recount asked', 'clip.flags': 'Clip visibility',
    'agent.apply': 'Agent application', 'agent.approve': 'Agent approved', 'agent.decline': 'Agent declined', 'agent.update': 'Agent updated', 'agent.handle': 'Link name changed',
    'invite.override': 'Invite override', 'payouts.cycle': 'Payout cycle ran', 'payout.paid': 'Payout paid', 'payout.returned': 'Payout returned',
    'payout.processing': 'Payout processing', 'member.adjust': 'Balance adjusted', 'member.status': 'Member status', 'settings.save': 'Settings saved',
    'campaign.save': 'Campaign saved', 'wallet.save': 'Wallet saved', 'ledger.void': 'Credit voided', 'mission.claim': 'Mission claimed', 'legacy.migrate': 'Old balances carried over',
    'member.join': 'New member', 'settle.day': 'Agent day settled', 'tiktok.submit': 'TikTok check asked',
    'support.message': 'Support message', 'support.reply': 'Support reply', 'support.open': 'Support reopened', 'support.closed': 'Support closed',
    'agent.waived': 'Made agent (no invite goal)', 'old.purged': 'Old programme removed',
    'manager.on': 'Made manager', 'manager.off': 'Manager removed', 'manager.update': 'Manager updated',
    // the manager desk (2026-11-27)
    'desk.on': 'Manager desk opened', 'desk.off': 'Manager desk closed', 'desk.pin_set': 'Desk PIN created', 'desk.pin_reset': 'Desk PIN reset',
    'desk.unlock': 'Desk unlocked', 'desk.locked': 'Desk locked (wrong PINs)', 'desk.paid': 'Desk: withdrawal paid', 'desk.declined': 'Desk: withdrawal declined',
    'desk.reveal': 'Desk: payout account shown',
  };
  const actionText = (a) => ACTIONS[a] || String(a || '');
  const plural = (n, word) => num(n) + ' ' + word + (Number(n) === 1 ? '' : 's');
  function actorName(a) {
    const s = String(a || '');
    if (s === '' || s === 'system') return 'System';
    const m = /^(admin|member):(.+)$/.exec(s);
    return m ? (m[1] === 'admin' ? 'Admin ' : 'Member #') + m[2] : s;
  }
  const RESULTS = { found: 'Code found', code_missing: 'Code not in the bio', no_account: 'No such account', unreadable: 'TikTok did not answer', '': 'Not read yet' };
  const VERDICTS = { existing_user: 'Already a Waiz user', emulator: 'Emulator', same_device: "Agent's own device", same_phone: "Agent's phone", same_network: "Agent's own network", multi_account: 'Phone of another account' };
  const APPS = { paldearn: 'Pald Earn', learnify: 'Learnify', hearnify: 'Hearnify', hub: 'Waiz hub', web: 'Website' };
  const appsText = (s) => String(s || '').split(',').filter(Boolean).map((k) => APPS[k] || k).join(', ') || '—';
  const DECLINE_TIKTOK = [
    ['The code is not in the bio of this TikTok account.', 'The code is not in the bio'],
    ['This TikTok account does not belong to you.', 'Not their account'],
    ['This TikTok account is private, banned or empty.', 'Private, banned or empty account'],
    ['We could not confirm that this TikTok account is yours.', 'Could not confirm'],
  ];
  const DECLINE_CLIP = [
    ['This clip does not meet the campaign rules.', 'Breaks the campaign rules'],
    ['This video is not from your verified TikTok account.', 'Not from their account'],
    ['Apps.WaizEarn.com is not in your TikTok bio.', 'Link not in the bio'],
    ['The video shows fake or edited earnings.', 'Fake or edited earnings'],
    ['The views do not look real.', 'Views do not look real'],
    ['This video was already submitted.', 'Already submitted'],
  ];

  // ------------------------------------------------------------------ server
  async function api(action, params, body) {
    const q = new URLSearchParams(Object.assign({ action }, params || {}));
    const url = API + (API.includes('?') ? '&' : '?') + q.toString();
    const csrf = window.DASH_CSRF || '';
    const init = body
      ? { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(Object.assign({ action, csrf_token: csrf }, body)) }
      : { credentials: 'same-origin', headers: { Accept: 'application/json' } };
    let res;
    try { res = await fetch(url, init); } catch (_) { throw new Error('No connection to the dashboard. Check the network and try again.'); }
    const type = res.headers.get('content-type') || '';
    if (!type.includes('json')) throw new Error(res.redirected || res.ok ? 'Your dashboard session ended. Sign in again.' : 'The server answered ' + res.status + '.');
    const j = await res.json().catch(() => null);
    if (!j) throw new Error('The server sent an unreadable answer.');
    if (!res.ok || j.success === false) {
      const e = new Error(j.message || (j.error && j.error.message) || 'That did not work.');
      e.fields = (j.error && j.error.field_errors) || {};
      e.code = j.error && j.error.code;
      throw e;
    }
    return j.data;
  }
  const get = (action, params) => api(action, params, null);
  const post = (action, body) => api(action, null, body || {});

  // ------------------------------------------------------------------ feedback
  let toastTimer = 0;
  function toast(msg, kind) {
    let t = root.querySelector(':scope > .pma-toast');
    if (!t) { t = el('div', { class: 'pma-toast', role: 'status', 'aria-live': 'polite' }); root.append(t); }
    t.className = 'pma-toast ' + (kind || 'ok');
    t.replaceChildren(icon(kind === 'bad' ? 'bad' : 'ok'), el('span', { text: msg }));
    t.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { t.hidden = true; }, kind === 'bad' ? 6500 : 3400);
  }
  /** Run one change with its button disabled; a failure is shown and resolves null. */
  async function act(button, fn, okMsg) {
    if (button) button.disabled = true;
    try {
      const r = await fn();
      if (okMsg) toast(typeof okMsg === 'function' ? okMsg(r) : okMsg);
      return r || {};
    } catch (e) { toast(e.message, 'bad'); return null; }
    finally { if (button && button.isConnected) button.disabled = false; }
  }
  function chip(kind, text, ic) {
    const map = { ok: 'ok', warn: 'warn', bad: 'bad', info: 'clock', mute: 'mute' };
    return el('span', { class: 'pma-chip ' + kind }, icon(ic || map[kind] || 'mute'), text);
  }
  const empty = (title, text) => el('div', { class: 'pma-empty' }, el('b', { text: title }), text ? el('span', { text }) : null);
  function copyBtn(text, label) {
    const b = el('button', { type: 'button', class: 'pma-copy', text: label || 'Copy' });
    b.addEventListener('click', async () => {
      try { await navigator.clipboard.writeText(String(text)); b.textContent = 'Copied'; setTimeout(() => { b.textContent = label || 'Copy'; }, 1400); }
      catch (_) { toast('This browser blocked copying. Select the text instead.', 'bad'); }
    });
    return b;
  }
  function avatar(url, name) {
    const u = safeUrl(url);
    const fallback = () => el('span', { class: 'pma-ava x', text: initial(name), 'aria-hidden': 'true' });
    if (!u) return fallback();
    const img = el('img', { class: 'pma-ava', src: u, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' });
    img.addEventListener('error', () => img.replaceWith(fallback()));
    return img;
  }
  function memberBtn(id, name, sub) {
    const b = el('button', { type: 'button', class: 'pma-link', text: name || 'Member #' + id, title: 'Open member' });
    b.addEventListener('click', () => memberDialog(id));
    return sub ? [b, el('small', { text: sub })] : b;
  }
  const td = (label, content, cls) => el('td', { 'data-label': label, class: cls || null }, el('div', null, content));
  function table(cols, tbody) {
    return el('div', { class: 'pma-scroll' }, el('table', { class: 'pma-table' },
      el('thead', null, el('tr', null, cols.map((c) => Array.isArray(c) ? el('th', { class: c[1], text: c[0] }) : el('th', { text: c })))), tbody));
  }
  let tipEl = null;
  function tip(target, build) {
    const hide = () => { if (tipEl) tipEl.hidden = true; };
    const show = (x, y) => {
      const [title, value, rows] = build();
      if (!tipEl || !tipEl.isConnected) { tipEl = el('div', { class: 'pma-tip', role: 'tooltip' }); root.append(tipEl); }
      tipEl.replaceChildren(el('span', { text: title }), el('b', null, el('i'), value), ...rows.map(([k, v]) => el('span', null, k + ': ', el('strong', { text: v }))));
      tipEl.hidden = false;
      const r = tipEl.getBoundingClientRect();
      tipEl.style.left = Math.max(8, Math.min(window.innerWidth - r.width - 8, x + 14)) + 'px';
      tipEl.style.top = Math.max(8, y - r.height - 12) + 'px';
    };
    target.addEventListener('pointermove', (e) => show(e.clientX, e.clientY));
    target.addEventListener('pointerleave', hide);
    target.addEventListener('focus', () => { const r = target.getBoundingClientRect(); show(r.left + Math.min(220, r.width / 2), r.top); });
    target.addEventListener('blur', hide);
  }

  /**
   * A modal form. fields: {name, label, type (text|number|select|textarea|check), options, value, hint, required, placeholder}.
   * With onSubmit(values) the dialog stays open until the server accepts; field errors from the server land on the field.
   */
  function ask({ title, text, fields = [], ok = 'Save', tone = 'pri', onSubmit = null, wide = false }) {
    return new Promise((resolve) => {
      const dlg = el('dialog', { class: 'pma-dlg' + (wide ? ' wide' : '') });
      const form = el('form', { method: 'dialog', novalidate: true });
      const inputs = {}, errs = {};
      form.append(el('h3', { text: title }));
      if (text) form.append(text instanceof Node ? text : el('p', { text }));
      for (const f of fields) {
        let input;
        if (f.type === 'select') input = el('select', { name: f.name }, f.options.map(([v, l]) => el('option', { value: v, text: l, selected: String(f.value ?? '') === String(v) })));
        else if (f.type === 'textarea') input = el('textarea', { name: f.name, placeholder: f.placeholder || null, maxlength: f.max || 2000, value: f.value ?? '' });
        else if (f.type === 'check') input = el('input', { type: 'checkbox', name: f.name, checked: !!f.value });
        else input = el('input', { type: f.type || 'text', name: f.name, placeholder: f.placeholder || null, value: f.value ?? '', step: f.step || null, min: f.min ?? null, inputmode: f.inputmode || null, autocomplete: 'off', maxlength: f.max || null });
        inputs[f.name] = input;
        errs[f.name] = el('small', { class: 'pma-err', hidden: true });
        form.append(f.type === 'check'
          ? el('div', { class: 'pma-field' }, el('label', { class: 'pma-check' }, input, f.label), f.hint ? el('small', { text: f.hint }) : null, errs[f.name])
          : el('label', { class: 'pma-field' }, el('span', { text: f.label }), input, f.hint ? el('small', { text: f.hint }) : null, errs[f.name]));
      }
      const formErr = el('p', { class: 'pma-err', role: 'alert', hidden: true });
      const okBtn = el('button', { type: 'submit', class: 'pma-btn ' + tone, text: ok });
      form.append(formErr, el('footer', null, el('button', { type: 'button', class: 'pma-btn ghost', text: 'Cancel', on: { click: () => dlg.close('') } }), okBtn));
      let done = null;
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const out = {};
        let bad = false;
        for (const f of fields) {
          const i = inputs[f.name];
          const v = f.type === 'check' ? i.checked : i.value.trim();
          const msg = f.required && v === '' ? (f.requiredText || 'This is needed.') : '';
          errs[f.name].hidden = !msg; errs[f.name].textContent = msg; i.setAttribute('aria-invalid', msg ? 'true' : 'false');
          if (msg) bad = true;
          out[f.name] = v;
        }
        if (bad) return;
        if (!onSubmit) { done = out; dlg.close('ok'); return; }
        okBtn.disabled = true; formErr.hidden = true;
        try { done = (await onSubmit(out)) || out; dlg.close('ok'); }
        catch (err) {
          let mapped = false;
          for (const [k, m] of Object.entries(err.fields || {})) if (errs[k]) { errs[k].hidden = false; errs[k].textContent = m; inputs[k].setAttribute('aria-invalid', 'true'); mapped = true; }
          if (!mapped) { formErr.hidden = false; formErr.textContent = err.message; }
        } finally { okBtn.disabled = false; }
      });
      dlg.addEventListener('close', () => { resolve(dlg.returnValue === 'ok' ? done : null); dlg.remove(); });
      dlg.append(form);
      root.append(dlg);
      dlg.showModal();
      const first = form.querySelector('input:not([type=checkbox]),select,textarea');
      if (first) first.focus();
    });
  }

  // ------------------------------------------------------------------ frame
  const TABS = [['overview', 'Overview'], ['reviews', 'Reviews', (b) => (b.profiles || 0) + (b.clips || 0)], ['agents', 'Agents', (b) => b.apps || 0],
    ['payouts', 'Payouts', (b) => b.payouts || 0], ['members', 'Members'], ['support', 'Support', (b) => b.support || 0], ['builds', 'App requests', (b) => b.builds || 0],
    ['promos', 'Promotions', (b) => b.promos || 0], ['settings', 'Settings', (b) => b.anon || 0]];
  function frame(title, lede, actions) {
    const tabs = el('nav', { class: 'pma-tabs', 'aria-label': 'Promoters sections' },
      TABS.map(([k, label]) => el('a', { href: '?page=promoters-' + k, 'aria-current': k === PAGE ? 'page' : null, dataset: { tab: k } }, label)));
    const main = el('div', { class: 'pma-main', style: 'display:grid;gap:16px;min-width:0' });
    root.replaceChildren(el('header', { class: 'pma-head' }, el('img', { src: '../promoters/promoters_logo_96.png', alt: '', width: 40, height: 40 }),
      el('div', { class: 'pma-title' }, el('h2', { text: title }), el('p', { text: lede })), el('div', { class: 'pma-acts' }, actions || [])), tabs, main);
    return main;
  }
  let badgeSink = null;
  function paintBadges(b) {
    for (const [k, , f] of TABS) {
      if (!f) continue;
      const a = root.querySelector('.pma-tabs a[data-tab="' + k + '"]');
      if (!a) continue;
      a.querySelector('.pma-n')?.remove();
      const n = f(b);
      if (n > 0) a.append(el('span', { class: 'pma-n', 'aria-label': n + ' waiting', text: n > 99 ? '99+' : String(n) }));
    }
    if (badgeSink) badgeSink(b);
  }
  const refreshBadges = () => get('badges').then(paintBadges).catch(() => {});
  /** Load into a box; while reloading, the old content stays (dimmed) so nothing jumps. */
  async function load(box, fn, render) {
    box.classList.add('pma-busy');
    if (!box.firstChild) box.append(el('div', { class: 'pma-wait', role: 'status' }, el('span', { class: 'pma-spin', 'aria-hidden': 'true' }), 'Loading…'));
    try {
      const d = await fn();
      box.classList.remove('pma-busy');
      box.replaceChildren();
      render(d);
      return d;
    } catch (e) {
      box.classList.remove('pma-busy');
      box.replaceChildren(el('div', { class: 'pma-fail', role: 'alert' }, icon('bad'), el('span', { class: 'pma-grow', text: e.message }),
        el('button', { type: 'button', class: 'pma-btn sm', text: 'Try again', on: { click: () => load(box, fn, render) } })));
      return null;
    }
  }
  function every(ms, fn) {
    const t = setInterval(() => {
      if (!root.isConnected) { clearInterval(t); return; }
      if (document.hidden || root.querySelector('dialog[open]') || root.contains(document.activeElement) && /INPUT|SELECT|TEXTAREA/.test(document.activeElement.tagName)) return;
      fn();
    }, ms);
  }
  function seg(items, current, onPick) {
    const box = el('div', { class: 'pma-seg', role: 'group' });
    for (const [k, label, countKey] of items) {
      const b = el('button', { type: 'button', 'aria-pressed': String(k === current), dataset: { k } }, label, countKey ? el('span', { class: 'pma-n', hidden: true, dataset: { count: countKey } }) : null);
      b.addEventListener('click', () => { box.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', String(x === b))); onPick(k); });
      box.append(b);
    }
    return box;
  }
  function paintSegCounts(box, b) {
    box.querySelectorAll('[data-count]').forEach((s) => { const n = b[s.dataset.count] || 0; s.hidden = n <= 0; s.textContent = n > 99 ? '99+' : String(n); });
  }
  function select(options, value, label, onChange) {
    const s = el('select', { 'aria-label': label }, options.map(([v, l]) => el('option', { value: v, text: l, selected: v === value })));
    s.addEventListener('change', () => onChange(s.value));
    return s;
  }
  async function runWorker(btn, after) {
    const r = await act(btn, () => post('worker_run'));
    if (!r) return null;
    const rep = r.report || {};
    toast(rep.skipped ? 'Another pass is running. Try again in a minute.' : 'Background checks ran (' + Object.keys(rep).length + ' tasks).');
    if (after) after(rep);
    return rep;
  }

  // ------------------------------------------------------------------ overview
  async function overview() {
    const runBtn = el('button', { type: 'button', class: 'pma-btn' }, icon('bolt'), 'Run checks now');
    const main = frame('Promoters', 'TikTok promoters and agents: reviews, invites, money and payouts.', [runBtn,
      el('a', { class: 'pma-btn ghost', href: 'https://t.me/waizearnpromoters_bot', target: '_blank', rel: 'noopener noreferrer' }, icon('bot'), 'Open the bot')]);
    const box = el('div', { style: 'display:grid;gap:16px;min-width:0' });
    main.append(box);
    const refresh = () => load(box, () => get('overview'), (d) => drawOverview(box, d));
    runBtn.addEventListener('click', () => runWorker(runBtn, refresh));
    await refresh();
    every(60000, refresh);
  }
  function drawOverview(box, d) {
    USD_PER_PHP = Number(d.usd_per_php) > 0 ? Number(d.usd_per_php) : USD_PER_PHP;
    paintBadges(d.badges || {});
    const s = d.settings || {};
    const kp = (label, value, sub) => el('div', { class: 'pma-kpi' }, el('span', { text: label }), el('b', { text: value }), sub ? el('small', { text: sub }) : null);
    box.append(
      el('p', { class: 'pma-sec', text: 'People' }),
      el('div', { class: 'pma-kpis' },
        kp('Members', compact(d.members), '+' + num(d.members_today) + ' today'),
        kp('TikTok verified', compact(d.tiktok_verified), 'accounts confirmed'),
        kp('Agents', compact(d.agents), 'approved'),
        kp('Invites today', compact(d.invites_today), num(d.counted_today) + ' counted today'),
        kp("Friends' ads today", compact(d.invitee_ads_today), 'by counted friends'),
        kp('Flagged invites', compact(d.flagged_7d), 'last 7 days')),
      el('p', { class: 'pma-sec', text: 'Money' }),
      el('div', { class: 'pma-kpis' },
        kp('Owed now', usd(d.available_micro), 'available balances'),
        kp('On hold', usd(d.hold_micro), 'released after the hold'),
        kp('Open payouts', usd(d.open_payouts_micro), num(d.open_payouts) + (Number(d.open_payouts) === 1 ? ' payout' : ' payouts') + ' to send'),
        kp('Paid out', usd(d.paid_micro), 'all time')),
      el('div', { class: 'pma-grid' }, queueCard(d), earningsCard(d, s)),
      el('div', { class: 'pma-grid' }, cycleCard(d, s), systemCard(d), activityCard(d.events || [])));
  }
  function card(title, sub, ...body) {
    return el('section', { class: 'pma-card' }, el('header', null, el('h3', { text: title }), sub ? el('p', { text: sub }) : null), ...body);
  }
  function queueCard(d) {
    const q = d.queues || {};
    const row = (ic, label, n, sub, href) => el('a', { class: 'pma-row', href }, icon(ic), el('div', { class: 'pma-grow' }, el('b', { text: label }), el('small', { text: sub })),
      n > 0 ? chip('warn', 'Needs you') : chip('ok', 'Clear'), el('span', { class: 'pma-count', text: num(n) }));
    return card('Needs you', 'Decisions waiting', el('div', { class: 'pma-rows' },
      row('tiktok', 'TikTok profiles', q.profiles || 0, num(q.checking || 0) + ' still checking by themselves', '?page=promoters-reviews'),
      row('clip', 'Clips to review', q.clips || 0, 'enter the views shown on TikTok', '?page=promoters-reviews&tab=clips'),
      row('agent', 'Agent applications', q.apps || 0, 'members with enough counted invites', '?page=promoters-agents'),
      row('wallet', 'Payouts to check', q.payout_review || 0, num(d.open_payouts) + ' open in total', '?page=promoters-payouts'),
      row('info', 'Support messages', (d.badges || {}).support || 0, 'members waiting for an answer', '?page=promoters-support')));
  }
  function earningsCard(d, s) {
    const rows = d.settlements || [];
    const c = card('Paid to agents · last 14 days', usd(Math.round((s.agent_rate_usd ?? 0.5) * 1e6)) + ' per 1,000 ads (base)');
    if (!rows.length) { c.append(empty('No day settled yet', "Each day is settled after 01:00 Manila: agents earn from the confirmed ads their counted friends watched.")); return c; }
    const max = Math.max(1, ...rows.map((r) => r.amount_micro));
    const tb = el('tbody');
    for (const r of rows) {
      const w = r.amount_micro > 0 ? Math.max(0.015, r.amount_micro / max) : 0;
      const tr = el('tr', { tabindex: 0, 'aria-label': `${day(r.day)}: ${usd(r.amount_micro)} to ${r.agents} agents for ${num(r.ads)} ads` },
        el('td', { text: day(r.day) }),
        el('td', { class: 'pma-bcell' }, el('div', { class: 'pma-btrack' }, el('span', { class: 'pma-bfill' + (w ? '' : ' z'), style: '--w:' + w.toFixed(4) }), el('span', { class: 'pma-bval', text: usd(r.amount_micro) }))),
        el('td', { text: num(r.ads) }),
        el('td', { text: num(r.agents) }));
      tip(tr, () => [day(r.day, true), usd(r.amount_micro), [["Friends' ads", num(r.ads)], ['Agents paid', num(r.agents)], ['Busy-day factor', Math.round((r.factor || 0) * 100) + '%']]]);
      tb.append(tr);
    }
    c.append(el('div', { class: 'pma-scroll' }, el('table', { class: 'pma-bars' },
      el('thead', null, el('tr', null, el('th', { text: 'Day' }), el('th', { text: 'Paid to agents' }), el('th', { text: "Friends' ads" }), el('th', { text: 'Agents' }))), tb)));
    return c;
  }
  function cycleCard(d, s) {
    const c = d.cycle || {};
    return card('Next automatic payout', 'Every 15 days',
      el('dl', { class: 'pma-dl', style: 'margin-top:0' },
        el('dt', { text: 'This period' }), el('dd', { text: range(c.start, c.end) }),
        el('dt', { text: 'Runs on' }), el('dd', { text: day(c.run, true) }),
        el('dt', { text: 'Arrives by' }), el('dd', { text: day(c.arrive, true) + ' · ' + (s.business_days ?? 3) + ' business days' }),
        el('dt', { text: 'Who is paid' }), el('dd', { text: 'Members with ' + usd(Math.round((s.min_payout_usd ?? 5) * 1e6)) + ' or more available and a saved wallet. Less rolls over.' })),
      el('div', { style: 'margin-top:14px' }, el('a', { class: 'pma-btn sm', href: '?page=promoters-payouts' }, icon('wallet'), 'Open payouts')));
  }
  function systemCard(d) {
    const w = utc(d.worker_at);
    const worker = !w ? chip('warn', 'Never ran') : Date.now() - w.getTime() < 15 * 60000 ? chip('ok', 'Running') : chip('warn', 'Late');
    const ok = utc(d.tiktok_ok_at), bad = utc(d.tiktok_fail_at);
    const tk = !ok && !bad ? chip('mute', 'Not used yet') : ok && (!bad || ok >= bad) ? chip('ok', 'Reading') : chip('warn', 'Blocked now');
    const pg = d.purge;
    const row = (ic, label, sub, st) => el('div', { class: 'pma-row' }, icon(ic), el('div', { class: 'pma-grow' }, el('b', { text: label }), el('small', { text: sub })), st);
    return card('System', 'Runs in the background',
      el('div', { class: 'pma-rows' },
        row('bolt', 'Background checks', 'Last run ' + ago(d.worker_at), worker),
        row('tiktok', 'TikTok reader', ok ? 'Last read ' + ago(d.tiktok_ok_at) + (bad && bad > ok ? ' · failed ' + ago(d.tiktok_fail_at) : '') : bad ? 'Failed ' + ago(d.tiktok_fail_at) + ' — reviews fall back to you' : 'Reads bios and view counts', tk),
        row('coins', 'Old programme cleanup', pg ? (pg.tables ? plural(pg.tables, 'old table') + ' and ' + plural(pg.files, 'old file') + ' removed · safety copy protected/' + pg.backup : 'Nothing old was left · ' + plural(pg.files, 'old file') + ' removed')
          : d.purge_error ? 'Waiting: ' + d.purge_error.message : 'Runs once on the next background pass', pg ? chip('ok', 'Removed') : d.purge_error ? chip('warn', 'Retrying') : chip('info', 'Pending')),
        row('wallet', 'Exchange rate', '₱' + (1 / USD_PER_PHP).toFixed(2) + ' = $1 (Company › Currency Values)', null)));
  }
  function activityCard(events) {
    const c = card('Recent activity', null);
    if (!events.length) { c.append(empty('Nothing yet', 'Decisions and automatic steps appear here.')); return c; }
    c.append(el('div', { class: 'pma-rows' }, events.map((e) => el('div', { class: 'pma-row' }, icon('log'),
      el('div', { class: 'pma-grow' }, el('b', { text: actionText(e.action) }), el('small', { text: [e.subject, actorName(e.actor), ago(e.created_at)].filter(Boolean).join(' · ') }))))),
      el('div', { style: 'margin-top:12px' }, el('a', { class: 'pma-btn sm ghost', href: '?page=promoters-settings&tab=activity' }, 'All activity')));
    return c;
  }

  // ------------------------------------------------------------------ reviews
  async function reviews() {
    let tab = QS.get('tab') === 'clips' ? 'clips' : 'profiles', status = 'open';
    const main = frame('Reviews', 'Confirm TikTok accounts and enter clip views from TikTok. Members get the result in the bot.', []);
    const tabs = seg([['profiles', 'TikTok profiles', 'profiles'], ['clips', 'Clips', 'clips']], tab, (k) => { tab = k; show(); });
    badgeSink = (b) => paintSegCounts(tabs, b);
    const refresh = el('button', { type: 'button', class: 'pma-btn ghost sm' }, icon('refresh'), 'Refresh');
    const list = el('div', { class: 'pma-list' });
    main.append(el('div', { class: 'pma-bar' }, tabs, el('span', { class: 'pma-grow' }),
      select([['open', 'Waiting'], ['approved', 'Approved'], ['declined', 'Declined'], ['all', 'Everything']], status, 'Show', (v) => { status = v; show(); }), refresh), list);
    refresh.addEventListener('click', () => show());
    function show() {
      refreshBadges();
      list.className = 'pma-list' + (tab === 'clips' ? ' two' : '');
      return load(list, () => get(tab, { status }), (d) => {
        const rows = d.rows || [];
        if (!rows.length) {
          list.append(tab === 'profiles'
            ? empty(status === 'open' ? 'No profile is waiting' : 'Nothing here', 'Bios are read automatically for 30 minutes after a member asks. Only the ones that could not be confirmed come to you.')
            : empty(status === 'open' ? 'No clip is waiting' : 'Nothing here', 'New clips arrive here with the view count TikTok shows, when it can be read.'));
          return;
        }
        for (const r of rows) list.append(tab === 'profiles' ? profileCard(r, show) : clipCard(r, show));
      });
    }
    show();
  }
  function bioView(bio, code) {
    const digits = String(code || '').replace(/\D/g, '');
    const box = el('div', { class: 'pma-bio' });
    const m = digits ? new RegExp('waiz[^a-z0-9]{0,3}' + digits, 'i').exec(bio) : null;
    if (!m) { box.textContent = bio; return box; }
    box.append(bio.slice(0, m.index), el('mark', { text: m[0] }), bio.slice(m.index + m[0].length));
    return box;
  }
  function profileCard(r, reload) {
    const open = r.status === 'admin' || r.status === 'checking';
    const st = { checking: chip('info', 'Checking by itself'), admin: chip('warn', 'Needs you'), approved: chip('ok', 'Approved'), declined: chip('bad', 'Declined') }[r.status] || chip('mute', r.status);
    const profile = safeUrl(r.url);
    const c = el('article', { class: 'pma-card' },
      el('div', { class: 'pma-who' }, avatar(r.avatar, r.nickname || r.handle),
        el('div', { class: 'pma-grow' }, el('b', { text: r.nickname || '@' + r.handle }),
          el('small', null, profile ? el('a', { href: profile, target: '_blank', rel: 'noopener noreferrer' }, '@' + r.handle + ' on TikTok ↗') : '@' + r.handle, ' · ', memberBtn(r.member_id, r.name), r.tg_username ? ' @' + r.tg_username : '')),
        st),
      el('dl', { class: 'pma-dl' },
        el('dt', { text: 'Code' }), el('dd', null, el('span', { class: 'pma-mono', text: r.code }), ' ', copyBtn(r.code)),
        el('dt', { text: 'Bio we read' }), el('dd', null, r.bio ? bioView(r.bio, r.code) : el('span', { class: 'pma-muted', text: 'Not read yet' })),
        el('dt', { text: 'Checks' }), el('dd', { text: num(r.attempts) + ' · ' + (RESULTS[r.last_result || ''] || r.last_result) + (r.last_checked_at ? ' · ' + ago(r.last_checked_at) : '') }),
        el('dt', { text: 'Followers' }), el('dd', { text: r.followers != null ? num(r.followers) : 'unknown' }),
        el('dt', { text: 'Asked' }), el('dd', { text: when(r.submitted_at) }),
        r.decided_at ? [el('dt', { text: 'Decided' }), el('dd', { text: when(r.decided_at) + ' · ' + actorName(r.decided_by) + (r.reason ? ' — ' + r.reason : '') })] : null));
    const followers = el('input', { type: 'number', name: 'followers', min: 0, step: 1, inputmode: 'numeric', value: r.followers ?? '', placeholder: 'from the TikTok profile' });
    const approve = el('button', { type: 'button', class: 'pma-btn pri' }, icon('ok'), r.status === 'declined' ? 'Approve instead' : 'Approve');
    approve.addEventListener('click', async () => {
      if (await act(approve, () => post('profile_decide', { id: r.id, decision: 'approve', followers: followers.value }), 'Approved @' + r.handle + '. The member was told.')) reload();
    });
    if (open || r.status === 'declined') {
      const parts = [el('label', { class: 'pma-field' }, el('span', { text: 'Followers (sets the agent rate tier)' }), followers), approve];
      if (open) {
        const decline = el('button', { type: 'button', class: 'pma-btn bad', text: 'Decline' });
        decline.addEventListener('click', async () => {
          const v = await ask({ title: 'Decline @' + r.handle + '?', text: 'The member sees this reason in the bot and can try again with a new code.', ok: 'Decline', tone: 'bad',
            fields: [{ name: 'reason', label: 'Reason', type: 'select', options: DECLINE_TIKTOK, value: DECLINE_TIKTOK[0][0] }, { name: 'other', label: 'Or write your own', placeholder: 'Optional', max: 255 }],
            onSubmit: (x) => post('profile_decide', { id: r.id, decision: 'decline', reason: x.other || x.reason }) });
          if (v) { toast('Declined. The member was told.'); reload(); }
        });
        parts.push(decline);
      }
      c.append(el('div', { class: 'pma-decide' }, parts));
    } else if (r.status === 'approved') {
      const save = el('button', { type: 'button', class: 'pma-btn sm', text: 'Save followers' });
      save.addEventListener('click', async () => { if (await act(save, () => post('profile_followers', { member_id: r.member_id, followers: followers.value }), 'Followers saved. The agent rate follows them.')) reload(); });
      c.append(el('div', { class: 'pma-decide' }, el('label', { class: 'pma-field' }, el('span', { text: 'Followers (sets the agent rate tier)' }), followers), save));
    }
    return c;
  }
  function clipReward(views, c) {
    if (views < c.min_views || c.views_per_usd <= 0) return 0;
    return Math.min(Math.floor(views * 1e6 / c.views_per_usd), Math.round(c.max_usd * 1e6));
  }
  function clipCard(c, reload) {
    const open = c.status === 'review' || c.status === 'recount';
    const st = { review: chip('warn', 'Needs views'), recount: chip('warn', 'Recount asked'), approved: chip('ok', 'Approved'), declined: chip('bad', 'Declined') }[c.status] || chip('mute', c.status);
    const player = el('div', { class: 'pma-player' });
    const thumb = safeUrl(c.thumb), embed = safeUrl(c.embed), link = safeUrl(c.url);
    if (thumb) { const im = el('img', { src: thumb, alt: '', loading: 'lazy', referrerpolicy: 'no-referrer' }); im.addEventListener('error', () => im.remove()); player.append(im); }
    const play = el('button', { type: 'button', class: 'pma-btn sm' }, icon('play'), 'Play here');
    play.addEventListener('click', () => {
      player.replaceChildren(el('iframe', { src: embed, title: 'TikTok clip by @' + (c.author || c.handle || ''), allow: 'autoplay; encrypted-media; fullscreen; picture-in-picture', allowfullscreen: true,
        sandbox: 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation', referrerpolicy: 'strict-origin-when-cross-origin' }));
    });
    player.append(el('div', { class: 'pma-play' }, embed ? play : null, link ? el('a', { class: 'pma-btn sm', href: link, target: '_blank', rel: 'noopener noreferrer' }, icon('ext'), 'TikTok') : null));
    const posted = utc(c.posted_at);
    const age = posted ? Math.max(0, Math.floor((Date.now() - posted.getTime()) / 86400000)) : null;
    const info = el('div', { style: 'display:grid;gap:10px;align-content:start;min-width:0' },
      el('div', { class: 'pma-who' }, el('div', { class: 'pma-grow' }, el('b', { text: '@' + (c.author || c.handle || '?') }),
        el('small', null, memberBtn(c.member_id, c.name), c.followers != null ? ' · ' + compact(c.followers) + ' followers' : '')), st),
      c.caption ? el('p', { class: 'pma-cap', text: c.caption }) : null,
      el('dl', { class: 'pma-dl', style: 'margin-top:0' },
        el('dt', { text: 'Campaign' }), el('dd', { text: c.campaign || '—' }),
        el('dt', { text: 'Posted' }), el('dd', { text: posted ? when(c.posted_at) + ' · ' + (age === 0 ? 'today' : age + (age === 1 ? ' day ago' : ' days ago')) : 'unknown' }),
        el('dt', { text: 'Bio link' }), el('dd', null, c.bio_ok === 1 ? chip('ok', 'Link in the bio') : c.bio_ok === 0 ? chip('warn', 'Link missing') : chip('mute', 'Not checked')),
        el('dt', { text: 'TikTok shows' }), el('dd', null, c.auto_views != null
          ? [el('b', { text: num(c.auto_views) + ' views' }), el('span', { class: 'pma-muted', text: ' · read ' + ago(c.auto_read_at) })]
          : el('span', { class: 'pma-muted', text: c.auto_read_at ? 'Could not be read — check on TikTok' : 'Reading soon' })),
        c.paid_views > 0 ? [el('dt', { text: 'Paid so far' }), el('dd', { text: num(c.paid_views) + ' views · ' + usd(c.reward_micro) })] : null,
        c.reason ? [el('dt', { text: 'Reason' }), el('dd', { text: c.reason })] : null,
        el('dt', { text: 'Sent' }), el('dd', { text: when(c.created_at) + (c.reviewed_at ? ' · reviewed ' + when(c.reviewed_at) : '') })));
    if (open) {
      const views = el('input', { type: 'number', name: 'views', min: 0, step: 1, inputmode: 'numeric', value: c.auto_views ?? '', placeholder: 'views on TikTok' });
      const pub = el('input', { type: 'checkbox', checked: c.status === 'recount' ? !!c.is_public : true });
      const calc = el('div', { class: 'pma-calc', 'aria-live': 'polite' });
      const ok = el('button', { type: 'button', class: 'pma-btn pri' });
      const no = el('button', { type: 'button', class: 'pma-btn bad', text: 'Decline' });
      const paint = () => {
        const typed = parseInt(views.value || '0', 10) || 0;
        const v = Math.max(typed, c.paid_views || 0);
        const delta = Math.max(0, clipReward(v, c) - (c.reward_micro || 0));
        const notes = ['$1 per ' + num(c.views_per_usd) + ' views'];
        if (v < c.min_views) notes.push('under ' + num(c.min_views) + ' views pays nothing');
        else if (clipReward(v, c) >= Math.round(c.max_usd * 1e6)) notes.push('capped at ' + usd(Math.round(c.max_usd * 1e6)));
        calc.replaceChildren(el('span', { text: c.status === 'recount' ? 'Adds' : 'Pays' }), el('b', { text: usd(delta) }), el('span', { text: '· ' + notes.join(' · ') }));
        ok.replaceChildren(icon('ok'), 'Approve · ' + usd(delta));
      };
      views.addEventListener('input', () => { views.removeAttribute('aria-invalid'); paint(); });
      paint();
      ok.addEventListener('click', async () => {
        const v = parseInt(views.value, 10);
        if (views.value.trim() === '' || !(v >= 0)) { views.setAttribute('aria-invalid', 'true'); views.focus(); toast('Enter the view count TikTok shows for this clip.', 'bad'); return; }
        if (await act(ok, () => post('clip_decide', { id: c.id, decision: 'approve', views: v, public: pub.checked }), (x) => 'Approved. ' + usd(x.paid_micro) + ' goes on hold for the member.' + (x.capped ? ' The campaign budget is used up, so the payment was capped.' : ''))) reload();
      });
      no.addEventListener('click', async () => {
        const v = await ask({ title: 'Decline this clip?', text: c.status === 'recount' ? 'The reward already given stays. Only the new count is refused.' : 'The member sees the reason in the bot.', ok: 'Decline', tone: 'bad',
          fields: [{ name: 'reason', label: 'Reason', type: 'select', options: DECLINE_CLIP, value: DECLINE_CLIP[0][0] }, { name: 'other', label: 'Or write your own', placeholder: 'Optional', max: 255 }],
          onSubmit: (x) => post('clip_decide', { id: c.id, decision: 'decline', reason: x.other || x.reason }) });
        if (v) { toast('Declined. The member was told.'); reload(); }
      });
      info.append(el('div', { class: 'pma-decide pma-stack' }, el('label', { class: 'pma-field' }, el('span', { text: 'Views on TikTok now' }), views, calc),
        el('label', { class: 'pma-check' }, pub, 'Show in the public gallery'), el('div', { class: 'pma-btnrow' }, no, ok)));
    } else if (c.status === 'approved') {
      const flag = (key, label, on, msgOn, msgOff) => {
        const box = el('input', { type: 'checkbox', checked: !!on });
        box.addEventListener('change', async () => {
          box.disabled = true;
          try { await post('clip_flags', { id: c.id, [key]: box.checked }); toast(box.checked ? msgOn : msgOff); }
          catch (e) { box.checked = !box.checked; toast(e.message, 'bad'); }
          finally { box.disabled = false; }
        });
        return el('label', { class: 'pma-check' }, box, label);
      };
      info.append(el('div', { class: 'pma-decide' }, flag('public', 'Public in the gallery', c.is_public, 'Now in the public gallery.', 'Hidden from the gallery.'),
        flag('featured', 'Featured first', c.featured, 'Featured first in the gallery.', 'No longer featured.')));
    }
    return el('article', { class: 'pma-card pma-clip' }, player, info);
  }

  // ------------------------------------------------------------------ agents
  async function agents() {
    let tab = ['apps', 'list', 'invites'].includes(QS.get('tab')) ? QS.get('tab') : 'apps';
    let appStatus = 'pending', q = '', invState = '', invAgent = Number(QS.get('agent') || 0), invAgentName = '';
    const main = frame('Agents', 'Applications, agents, managers and the friends they invited. Agents and managers earn from the confirmed ads of counted friends.', []);
    const tabs = seg([['apps', 'Applications', 'apps'], ['list', 'Agents & managers'], ['invites', 'Invites']], tab, (k) => { tab = k; tools(); show(); });
    badgeSink = (b) => paintSegCounts(tabs, b);
    const bar = el('div', { class: 'pma-bar' });
    const list = el('div', { class: 'pma-list' });
    main.append(el('div', { class: 'pma-bar' }, tabs, el('span', { class: 'pma-grow' }), bar), list);
    let timer = 0;
    function tools() {
      if (tab === 'apps') bar.replaceChildren(select([['pending', 'Waiting'], ['approved', 'Approved'], ['declined', 'Declined'], ['all', 'Everything']], appStatus, 'Show', (v) => { appStatus = v; show(); }));
      else if (tab === 'list') {
        const s = el('input', { type: 'search', placeholder: 'Name, link name, TikTok or Telegram ID', value: q, 'aria-label': 'Search agents' });
        s.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { q = s.value.trim(); show(); }, 300); });
        bar.replaceChildren(s);
      } else {
        const parts = [select([['', 'All invites'], ['counted', 'Counted'], ['pending', 'Waiting for ads'], ['flagged', 'Flagged']], invState, 'Show', (v) => { invState = v; show(); })];
        if (invAgent) {
          const clear = el('button', { type: 'button', class: 'pma-chip info', title: 'Show every agent' }, 'Agent: ' + (invAgentName || '#' + invAgent) + ' ✕');
          clear.addEventListener('click', () => { invAgent = 0; invAgentName = ''; tools(); show(); });
          parts.unshift(clear);
        }
        bar.replaceChildren(...parts);
      }
    }
    const showInvites = (id, name) => { invAgent = id; invAgentName = name || ''; tab = 'invites'; tabs.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.k === 'invites'))); tools(); show(); };
    function show() {
      refreshBadges();
      if (tab === 'invites') return load(list, () => get('invites', { agent: invAgent, state: invState }), (d) => list.append(invitesTable(d.rows || [], show)));
      return load(list, () => get('agents', { apps: appStatus, q }), (d) => {
        if (tab === 'apps') {
          const rows = d.apps || [];
          if (!rows.length) list.append(empty(appStatus === 'pending' ? 'No application is waiting' : 'Nothing here', 'Members can apply once ' + 'they have enough counted invites.'));
          for (const a of rows) list.append(appCard(a, show, showInvites));
        } else list.append(agentsTable(d.agents || [], show, showInvites));
      });
    }
    tools();
    show();
  }
  function appCard(a, reload, showInvites) {
    const st = { pending: chip('warn', 'Waiting'), approved: chip('ok', 'Approved'), declined: chip('bad', 'Declined') }[a.status] || chip('mute', a.status);
    const ans = a.answers || {}, inv = a.invites || {};
    const c = el('article', { class: 'pma-card' },
      el('div', { class: 'pma-who' }, el('span', { class: 'pma-ava x', text: initial(a.name), 'aria-hidden': 'true' }),
        el('div', { class: 'pma-grow' }, el('b', null, memberBtn(a.member_id, a.name)),
          el('small', { text: [a.tg_username ? '@' + a.tg_username : '', a.tiktok ? 'TikTok @' + a.tiktok + (a.followers != null ? ' · ' + compact(a.followers) + ' followers' : '') : 'No TikTok'].filter(Boolean).join(' · ') })), st),
      el('dl', { class: 'pma-dl' },
        el('dt', { text: 'Invites' }), el('dd', { text: num(inv.counted) + ' counted · ' + num(inv.total) + ' total · ' + num(inv.flagged) + ' flagged' }),
        el('dt', { text: 'Where' }), el('dd', { text: ans.where || '—' }),
        el('dt', { text: 'Plan' }), el('dd', { text: ans.plan || '—' }),
        el('dt', { text: 'Region' }), el('dd', { text: ans.region || '—' }),
        el('dt', { text: 'Applied' }), el('dd', { text: when(a.created_at) }),
        a.decided_at ? [el('dt', { text: 'Decided' }), el('dd', { text: when(a.decided_at) + ' · ' + actorName(a.decided_by) + (a.note ? ' — ' + a.note : '') })] : null));
    const see = el('button', { type: 'button', class: 'pma-btn ghost', text: 'See invites' });
    see.addEventListener('click', () => showInvites(a.member_id, a.name));
    const parts = [see];
    if (a.status === 'pending') {
      const ok = el('button', { type: 'button', class: 'pma-btn pri' }, icon('ok'), 'Approve');
      const no = el('button', { type: 'button', class: 'pma-btn bad', text: 'Decline' });
      ok.addEventListener('click', async () => { if (await act(ok, () => post('app_decide', { id: a.id, decision: 'approve', note: '' }), 'Approved. Their agent link is live.')) reload(); });
      no.addEventListener('click', async () => {
        const v = await ask({ title: 'Decline this application?', text: 'They can apply again 7 days after this decision.', ok: 'Decline', tone: 'bad',
          fields: [{ name: 'note', label: 'Reason (they see it)', placeholder: 'For example: most invites are from one network', max: 255 }],
          onSubmit: (x) => post('app_decide', { id: a.id, decision: 'decline', note: x.note }) });
        if (v) { toast('Declined. The member was told.'); reload(); }
      });
      parts.push(el('span', { style: 'flex:1' }), no, ok);
    }
    c.append(el('div', { class: 'pma-decide' }, parts));
    return c;
  }
  function agentsTable(rows, reload, showInvites) {
    if (!rows.length) return empty('No agents yet', 'Members apply after reaching the counted-invites goal. You can also make someone an agent from Members.');
    const tb = el('tbody');
    for (const a of rows) {
      const edit = el('button', { type: 'button', class: 'pma-btn sm', text: 'Edit' });
      edit.addEventListener('click', () => editAgent(a, reload));
      const inv = el('button', { type: 'button', class: 'pma-btn sm ghost', text: 'Invites' });
      inv.addEventListener('click', () => showInvites(a.member_id, a.name));
      const b = a.balances || {}, i = a.invites || {};
      tb.append(el('tr', null,
        td('Agent / manager', memberBtn(a.member_id, a.name, a.tg_username ? '@' + a.tg_username : '')),
        td('Link', [el('span', { class: 'pma-mono', text: 'Apps.WaizEarn.com/' + (a.handle || '—') }), a.handle ? ' ' : null, a.handle ? copyBtn('https://apps.waizearn.com/' + a.handle) : null]),
        td('TikTok', a.tiktok ? ['@' + a.tiktok, el('small', { text: a.followers != null ? compact(a.followers) + ' followers' : 'followers unknown' })] : el('span', { class: 'pma-muted', text: 'none' })),
        td('Rate', [usd(a.rate_micro) + ' / 1,000', el('small', { text: a.rate_override ? 'set by you' : 'automatic tier' })], 'num'),
        td('Invites', [num(i.counted) + ' counted', el('small', { text: num(i.total) + ' total · ' + num(i.flagged) + ' flagged' })], 'num'),
        td('Earned from ads', usd(a.earned_micro), 'num'),
        td('Balance', [usd(b.available), el('small', { text: usd(b.hold) + ' on hold' })], 'num'),
        td('Status', el('div', { class: 'pma-acts-cell' }, roleChips(a.status, a.manager, a.handle, true))),
        td('', el('div', { class: 'pma-acts-cell' }, inv, edit))));
    }
    return table(['Agent / manager', 'Link', 'TikTok', ['Rate', 'num'], ['Invites', 'num'], ['Earned from ads', 'num'], ['Balance', 'num'], 'Status', ''], tb);
  }
  /** Agent and manager chips (managers, 2026-11-26: selected by the team; only they can use /editinvite and /myinvite). */
  function roleChips(agentStatus, manager, handle, short, desk) {
    const out = [];
    if (manager) out.push(chip('info', 'Manager', 'star'));
    // The manager desk (2026-11-27): settles Learnify, Hearnify and Pald Earn withdrawals in Promoters.
    if (manager && desk) out.push(chip('ok', 'Desk', 'coins'));
    if (agentStatus === 'approved') out.push(chip('ok', short ? 'Agent' : 'Agent /' + (handle || '')));
    else if (agentStatus === 'suspended') out.push(chip('bad', short ? 'Suspended' : 'Agent suspended'));
    return out.length ? out : [el('span', { class: 'pma-muted', text: agentStatus && agentStatus !== 'none' ? agentStatus : '—' })];
  }
  const RATE_HINT = 'US$0.50–$5.00 per 1,000 confirmed ads their invited friends watch. Ads usually bring in less than $1 per 1,000, so a high rate costs more than those ads earn. Leave empty for the automatic rate.';
  async function editAgent(a, reload) {
    const v = await ask({ title: 'Edit agent', text: a.name + (a.tg_username ? ' (@' + a.tg_username + ')' : ''), ok: 'Save',
      fields: [
        { name: 'handle', label: 'Link name', value: a.handle || '', hint: 'Apps.WaizEarn.com/<link name> — letters, numbers, dots and underscores.', max: 24 },
        { name: 'rate_usd', label: 'Invited-friend ad rate (US$ per 1,000)', type: 'number', step: '0.01', min: 0.5, value: a.rate_override ? (a.rate_micro / 1e6).toString() : '', hint: RATE_HINT + ' (automatic = the follower tier or the base rate)' },
        { name: 'status', label: 'Status', type: 'select', value: a.status, options: [['approved', 'Active agent'], ['suspended', 'Suspended (stops earning)'], ['none', 'Not an agent']] },
      ],
      onSubmit: (x) => post('agent_update', { member_id: a.member_id, handle: x.handle, rate_usd: x.rate_usd, status: x.status }) });
    if (v) { toast('Agent saved.'); reload(); }
  }
  function invitesTable(rows, reload) {
    if (!rows.length) return empty('No invites here', 'Friends appear once they open an app from an agent link.');
    const tb = el('tbody');
    for (const i of rows) {
      const verdict = i.override === 'allow' ? chip('ok', 'Allowed by you') : i.override === 'deny' ? chip('bad', 'Denied by you')
        : i.verdict === null ? chip('info', 'Checking') : i.verdict === '' ? chip('ok', 'Clean') : chip('bad', VERDICTS[i.verdict] || i.verdict);
      const btns = [];
      const mk = (value, label, cls) => {
        const b = el('button', { type: 'button', class: 'pma-btn sm ' + (cls || ''), text: label });
        b.addEventListener('click', async () => { if (await act(b, () => post('invite_override', { id: i.id, value }), value === 'clear' ? 'Back to the automatic check.' : value === 'allow' ? 'This invite counts now.' : 'This invite will not count.')) reload(); });
        return b;
      };
      if (i.override) btns.push(mk('clear', 'Undo', 'ghost'));
      else {
        if (i.verdict) btns.push(mk('allow', 'Count it'));
        btns.push(mk('deny', "Don't count", 'bad'));
      }
      tb.append(el('tr', null,
        td('Friend', [i.first_name || 'Friend', el('small', { text: 'Telegram ' + i.telegram_id })]),
        td('Agent', memberBtn(i.agent_id, i.agent, i.agent_handle ? '/' + i.agent_handle : '')),
        td('Opened', [appsText(i.apps), el('small', { text: i.opened_at ? when(i.opened_at) : 'not yet' })]),
        td('Ads', num(i.ads), 'num'),
        td('Counted', i.qualified_at ? when(i.qualified_at) : el('span', { class: 'pma-muted', text: '—' })),
        td('Check', verdict),
        td('', el('div', { class: 'pma-acts-cell' }, btns))));
    }
    return table(['Friend', 'Agent', 'Opened', ['Ads', 'num'], 'Counted', 'Check', ''], tb);
  }

  // ------------------------------------------------------------------ payouts
  const PSTATUS = { scheduled: ['info', 'Scheduled'], review: ['warn', 'Check first'], processing: ['info', 'Processing'], paid: ['ok', 'Paid'], returned: ['mute', 'Returned'] };
  const PFLAGS = { wallet_changed: ['warn', 'Wallet changed lately'], shared_wallet: ['bad', 'Same wallet as another member'], legacy: ['info', 'From the old programme'] };
  const REF_HINT = { gcash: 'Reference number on the GCash receipt', maya: 'Reference number on the Maya receipt', paypal: 'PayPal transaction ID', ton: 'Transaction hash on TON' };
  async function payouts() {
    let status = 'open';
    const csv = el('a', { class: 'pma-btn', href: '#', download: '' }, icon('download'), 'Export CSV');
    const run = el('button', { type: 'button', class: 'pma-btn' }, icon('bolt'), 'Run payout cycle');
    const main = frame('Payouts', 'Paid automatically every 15 days from the available balance. Send each payout, then mark it paid with the transfer reference.', [csv, run]);
    const head = el('div');
    const list = el('div');
    const refresh = el('button', { type: 'button', class: 'pma-btn ghost sm' }, icon('refresh'), 'Refresh');
    main.append(head, el('div', { class: 'pma-bar' }, el('h3', { class: 'pma-grow', style: 'font:650 15px/1.3 var(--pm-font)', text: 'Payouts' }),
      select([['open', 'To send'], ['paid', 'Paid'], ['returned', 'Returned'], ['all', 'Everything']], status, 'Show', (v) => { status = v; show(); }), refresh), list);
    refresh.addEventListener('click', () => show());
    let last = null;
    run.addEventListener('click', async () => {
      const period = last ? range(last.start, last.end) : 'the last period';
      const v = await ask({ title: 'Run the payout cycle for ' + period + '?', ok: 'Run it',
        text: el('p', { text: 'Everyone with ' + 'the minimum or more available and a saved wallet gets one payout for their whole available balance. Members without a wallet are reminded in the bot. Running it again for the same period does nothing.' }),
        onSubmit: () => post('run_cycle') });
      if (!v) return;
      toast(v.skipped ? 'This period was already paid out.' : 'Made ' + num(v.made) + ' payouts' + (v.flagged ? ' (' + num(v.flagged) + ' to check)' : '') + '. ' + num(v.no_wallet) + ' members still need a wallet.');
      show();
    });
    function show() {
      refreshBadges();
      csv.href = API + (API.includes('?') ? '&' : '?') + 'action=payouts_csv&status=' + encodeURIComponent(status);
      return load(list, () => get('payouts', { status }), (d) => {
        last = d.last || null;
        const c = d.cycle || {}, done = (d.done || []).includes(last && last.key);
        head.replaceChildren(el('div', { class: 'pma-kpis' },
          el('div', { class: 'pma-kpi' }, el('span', { text: 'This period' }), el('b', { text: range(c.start, c.end) }), el('small', { text: 'runs ' + day(c.run, true) + ' · arrives by ' + day(c.arrive, true) })),
          el('div', { class: 'pma-kpi' }, el('span', { text: 'Last period' }), el('b', { text: last ? range(last.start, last.end) : '—' }),
            el('small', null, done ? chip('ok', 'Payouts made') : chip('info', 'Runs automatically'))),
          el('div', { class: 'pma-kpi' }, el('span', { text: 'Listed' }), el('b', { text: num((d.rows || []).length) }),
            el('small', { text: usd((d.rows || []).reduce((s, p) => s + p.amount_micro, 0)) + ' · ' + peso((d.rows || []).reduce((s, p) => s + p.amount_micro, 0)) }))));
        list.append(payoutsTable(d.rows || [], show));
      });
    }
    show();
  }
  function payoutsTable(rows, reload) {
    if (!rows.length) return empty('No payouts here', 'Payouts appear on the 1st and the 16th for members with enough available money and a saved wallet.');
    const tb = el('tbody');
    for (const p of rows) {
      const [k, label] = PSTATUS[p.status] || ['mute', p.status];
      const acct = el('span', { class: 'pma-mono', text: p.mask || '—' });
      const reveal = el('button', { type: 'button', class: 'pma-copy', text: 'Show' });
      reveal.addEventListener('click', () => { const showing = reveal.textContent === 'Hide'; acct.textContent = showing ? (p.mask || '—') : (p.account || 'unreadable'); reveal.textContent = showing ? 'Show' : 'Hide'; });
      const btns = [];
      if (p.status === 'scheduled' || p.status === 'review' || p.status === 'processing') {
        if (p.status !== 'processing') {
          const proc = el('button', { type: 'button', class: 'pma-btn sm ghost', text: 'Mark sending', title: 'You started the transfer' });
          proc.addEventListener('click', async () => { if (await act(proc, () => post('payout_mark', { id: p.id, status: 'processing', reference: '', note: '' }), 'Marked as being sent.')) reload(); });
          btns.push(proc);
        }
        const paid = el('button', { type: 'button', class: 'pma-btn sm pri', text: 'Mark paid' });
        paid.addEventListener('click', async () => {
          const v = await ask({ title: 'Mark ' + usd(p.amount_micro) + ' as paid?', text: 'Only after the money was sent to ' + (p.mask || 'the wallet') + '. The member is told with this reference.', ok: 'Mark paid',
            fields: [{ name: 'reference', label: REF_HINT[p.method] || 'Transfer reference', required: true, requiredText: 'Enter the transfer reference.', max: 160 }, { name: 'note', label: 'Note (optional)', max: 255 }],
            onSubmit: (x) => post('payout_mark', { id: p.id, status: 'paid', reference: x.reference, note: x.note }) });
          if (v) { toast('Marked paid. The member was told.'); reload(); }
        });
        const back = el('button', { type: 'button', class: 'pma-btn sm bad', text: 'Return' });
        back.addEventListener('click', async () => {
          const v = await ask({ title: 'Return this payout?', text: usd(p.amount_micro) + ' goes back to the member\'s available balance and is paid in a later cycle.', ok: 'Return it', tone: 'bad',
            fields: [{ name: 'note', label: 'Why (the member sees this)', required: true, placeholder: 'For example: the GCash name does not match', max: 255 }],
            onSubmit: (x) => post('payout_mark', { id: p.id, status: 'returned', reference: '', note: x.note }) });
          if (v) { toast('Returned to the member\'s balance.'); reload(); }
        });
        btns.push(back, paid);
      }
      tb.append(el('tr', null,
        td('Member', memberBtn(p.member_id, p.name || 'Member #' + p.member_id, [p.tg_username ? '@' + p.tg_username : '', p.tiktok ? 'TikTok @' + p.tiktok : ''].filter(Boolean).join(' · '))),
        td('Amount', [el('b', { text: usd(p.amount_micro) }), el('small', { text: '≈ ' + peso(p.amount_micro) })], 'num'),
        td('Send to', [el('b', { text: ({ paypal: 'PayPal', gcash: 'GCash', maya: 'Maya', ton: 'TON' })[p.method] || p.method }), ' ', acct, ' ', reveal, ' ', p.account ? copyBtn(p.account) : null,
          p.account_name ? el('small', { text: p.account_name }) : null]),
        td('Period', [cycleLabel(p.cycle), el('small', { text: p.status === 'paid' ? 'paid ' + when(p.paid_at) : 'due by ' + day(p.due_by, true) })]),
        td('Status', [chip(k, label), ...(p.flags || []).map((f) => [' ', chip(...(PFLAGS[f] || ['mute', f]))]),
          p.reference ? el('small', { text: 'Ref ' + p.reference }) : null, p.note ? el('small', { text: p.note }) : null]),
        td('', el('div', { class: 'pma-acts-cell' }, btns))));
    }
    return table(['Member', ['Amount', 'num'], 'Send to', 'Period', 'Status', ''], tb);
  }

  // ------------------------------------------------------------------ members
  async function members() {
    let q = QS.get('q') || '', role = ['managers', 'agents'].includes(QS.get('role')) ? QS.get('role') : '';
    const main = frame('Members', 'Everyone who opened Promoters. Click a member for balances, history, devices and actions — Make manager is there: only managers can use /editinvite and /myinvite.', []);
    const search = el('input', { type: 'search', placeholder: 'Name, @username, TikTok, link name or Telegram ID', value: q, 'aria-label': 'Search members' });
    const list = el('div');
    main.append(el('div', { class: 'pma-bar' }, search, select([['', 'Everyone'], ['managers', 'Managers'], ['agents', 'Agents']], role, 'Show', (v) => { role = v; show(); })), list);
    let timer = 0;
    search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => { q = search.value.trim(); show(); }, 300); });
    function show() {
      return load(list, () => get('members', { q, role }), (d) => {
        const rows = d.rows || [];
        if (!rows.length) { list.append(empty(q || role ? 'No member matches' : 'No members yet', role === 'managers' && !q ? 'Click a member and choose Make manager.' : q ? 'Try a Telegram ID or part of a name.' : 'Members appear after they open Promoters from Telegram.')); return; }
        const tb = el('tbody');
        for (const m of rows) {
          const b = m.balances || {};
          const tr = el('tr', { class: 'click', tabindex: 0 },
            td('Member', [el('b', { text: m.name || 'Member #' + m.id }), el('small', { text: (m.tg_username ? '@' + m.tg_username + ' · ' : '') + m.telegram_id })]),
            td('TikTok', m.tiktok && m.tiktok_status === 'approved' ? '@' + m.tiktok : el('span', { class: 'pma-muted', text: m.tiktok_status === 'none' ? '—' : m.tiktok_status })),
            td('Role', el('div', { class: 'pma-acts-cell' }, roleChips(m.agent_status, m.manager, m.handle, false, m.desk))),
            td('Available', usd(b.available), 'num'),
            td('On hold', usd(b.hold), 'num'),
            td('Paid out', usd(b.withdrawn), 'num'),
            td('Last seen', ago(m.last_seen_at)),
            td('Status', m.status === 'active' ? chip('ok', 'Active') : chip(m.status === 'banned' ? 'bad' : 'warn', m.status)));
          const open = () => memberDialog(m.id, show);
          tr.addEventListener('click', (e) => { if (!e.target.closest('button,a')) open(); });
          tr.addEventListener('keydown', (e) => { if (e.key === 'Enter') open(); });
          tb.append(tr);
        }
        list.append(table(['Member', 'TikTok', 'Role', ['Available', 'num'], ['On hold', 'num'], ['Paid out', 'num'], 'Last seen', 'Status'], tb));
      });
    }
    show();
  }
  async function memberDialog(id, onChange) {
    const dlg = el('dialog', { class: 'pma-dlg wide' });
    const inner = el('div', { class: 'pma-dlg-in' });
    const x = el('button', { type: 'button', class: 'pma-btn sm ghost pma-x', text: 'Close' });
    x.addEventListener('click', () => dlg.close());
    dlg.append(x, inner);
    dlg.addEventListener('close', () => dlg.remove());
    root.append(dlg);
    dlg.showModal();
    let changed = false;
    const draw = (d) => {
      const m = d.member || {}, b = d.balances || {}, w = d.wallet, t = d.tiktok || {}, a = d.agent || {}, inv = d.invites || {};
      const name = [m.first_name, m.last_name].filter(Boolean).join(' ') || 'Member #' + m.id;
      const adjust = el('button', { type: 'button', class: 'pma-btn sm' }, icon('coins'), 'Adjust balance');
      const talk = el('button', { type: 'button', class: 'pma-btn sm ghost' }, icon('info'), 'Support chat');
      talk.addEventListener('click', () => supportDialog(m.id, () => { changed = true; reload(); }));
      const makeAgent = (d.agent || {}).status === 'approved' ? null : el('button', { type: 'button', class: 'pma-btn sm pri' }, icon('agent'), 'Make agent now');
      if (makeAgent) makeAgent.addEventListener('click', async () => { if (await confirmMakeAgent(m.id, name)) { changed = true; reload(); } });
      // Managers (owner, 2026-11-26): the team picks them here — agent or not. Only they can use /editinvite and /myinvite.
      const isMgr = Number(m.manager) === 1;
      const manager = el('button', { type: 'button', class: 'pma-btn sm' + (isMgr ? '' : ' pri') }, icon('star'), isMgr ? 'Manager settings' : 'Make manager');
      manager.addEventListener('click', async () => { if (await managerDialog(m, a, name)) { changed = true; reload(); } });
      const unmanage = isMgr ? el('button', { type: 'button', class: 'pma-btn sm ghost', text: 'Remove manager' }) : null;
      if (unmanage) unmanage.addEventListener('click', async () => {
        const v = await ask({ title: 'Remove ' + name + ' as a manager?', ok: 'Remove manager', tone: 'bad',
          text: 'They lose /editinvite and /myinvite at once (their bot menu updates within 5 minutes) and stop earning from friends’ ads unless they are an agent. Nothing is announced to them.',
          onSubmit: () => post('manager_update', { member_id: m.id, manager: false }) });
        if (v) { toast('Manager removed.'); changed = true; reload(); }
      });
      // The manager desk (owner, 2026-11-27): only the managers picked here pay withdrawals in Promoters, behind their own PIN.
      const dk = d.desk || {};
      const desk = isMgr ? el('button', { type: 'button', class: 'pma-btn sm' + (dk.on ? '' : ' pri') }, icon('coins'), dk.on ? 'Manager desk: on' : 'Open manager desk') : null;
      if (desk) desk.addEventListener('click', async () => {
        const v = dk.on
          ? await ask({ title: 'Turn the manager desk off for ' + name + '?', ok: 'Turn off', tone: 'bad',
              text: 'They can no longer pay or decline withdrawals in Promoters, and an open desk closes at once. Their earnings so far stay in their balance.',
              onSubmit: () => post('desk_update', { member_id: m.id, desk: false }) })
          : await ask({ title: 'Open the manager desk for ' + name + '?', ok: 'Open the desk',
              text: 'They can pay or decline Learnify, Hearnify and Pald Earn withdrawals in Promoters › Manager desk, behind a 4-digit PIN they create. Paid needs the last 4 digits of the transfer reference; every US$1 they pay adds the desk rate (Settings › Manager desk) to their available balance. TON payouts and every manager’s own withdrawals never reach a desk.',
              fields: [{ name: 'notify', label: 'Tell them in the bot', type: 'check', value: true }],
              onSubmit: (x) => post('desk_update', { member_id: m.id, desk: true, notify: !!x.notify }) });
        if (v) { toast(dk.on ? 'Manager desk turned off.' : 'Manager desk opened for ' + name + '.'); changed = true; reload(); }
      });
      const pinReset = isMgr && dk.on && dk.pin_set ? el('button', { type: 'button', class: 'pma-btn sm ghost', text: 'Reset desk PIN' }) : null;
      if (pinReset) pinReset.addEventListener('click', async () => {
        const v = await ask({ title: 'Reset ' + name + '’s desk PIN?', ok: 'Reset PIN', tone: 'bad',
          text: 'Their desk closes now; the next time they open it they create a new 4-digit PIN. A 15-minute lock after wrong PINs is cleared too.',
          onSubmit: () => post('desk_pin_reset', { member_id: m.id }) });
        if (v) { toast('Desk PIN reset.'); changed = true; reload(); }
      });
      const deskLog = isMgr && (dk.paid || dk.declined) ? el('button', { type: 'button', class: 'pma-btn sm ghost', text: 'Desk log' }) : null;
      if (deskLog) deskLog.addEventListener('click', () => deskLogDialog(m.id, name));
      const status = el('button', { type: 'button', class: 'pma-btn sm ghost', text: 'Change status' });
      adjust.addEventListener('click', async () => {
        const v = await ask({ title: 'Adjust ' + name + "'s balance", text: 'A positive amount adds money; a negative one takes it from the available balance. The member sees the reason in their history.', ok: 'Save adjustment',
          fields: [{ name: 'amount_usd', label: 'Amount (US$)', type: 'number', step: '0.01', required: true, placeholder: 'e.g. 2.50 or -1.00' },
            { name: 'hold_days', label: 'Hold before it can be withdrawn (days)', type: 'number', min: 0, step: 1, value: '0' },
            { name: 'note', label: 'Reason', required: true, max: 200, placeholder: 'For example: bonus for the November challenge' }],
          onSubmit: (vals) => post('adjust', { member_id: m.id, amount_usd: vals.amount_usd, hold_days: vals.hold_days, note: vals.note }) });
        if (v) { toast('Balance adjusted.'); changed = true; reload(); }
      });
      status.addEventListener('click', async () => {
        const v = await ask({ title: 'Change status', text: 'Restricted and banned members are signed out. Banned members cannot open Promoters. Nothing is announced to them.', ok: 'Save',
          fields: [{ name: 'status', label: 'Status', type: 'select', value: m.status, options: [['active', 'Active'], ['restricted', 'Restricted'], ['banned', 'Banned']] }],
          onSubmit: (vals) => post('member_status', { id: m.id, status: vals.status }) });
        if (v) { toast('Status saved.'); changed = true; reload(); }
      });
      const kp = (label, value, sub) => el('div', { class: 'pma-kpi' }, el('span', { text: label }), el('b', { text: value }), sub ? el('small', { text: sub }) : null);
      const sect = (title, ...kids) => el('section', { style: 'display:grid;gap:8px;min-width:0' }, el('h4', { style: 'margin:6px 0 0;font:650 14px/1.3 var(--pm-font)', text: title }), ...kids);
      const ledger = el('tbody');
      for (const r of d.ledger || []) ledger.append(el('tr', null, td('When', when(r.at)), td('What', [r.note || r.kind, el('small', { text: r.kind + (r.state === 'hold' && r.release_at ? ' · on hold until ' + when(r.release_at) : r.state === 'void' ? ' · voided' : '') })]),
        td('Amount', el('b', { text: usd(r.amount_micro) }), 'num')));
      const pays = el('tbody');
      for (const p of d.payouts || []) { const [k, l] = PSTATUS[p.status] || ['mute', p.status]; pays.append(el('tr', null, td('Period', cycleLabel(p.cycle)), td('Amount', usd(p.amount_micro), 'num'), td('To', (p.method || '') + ' ' + (p.mask || '')), td('Status', chip(k, l)), td('Reference', p.reference || '—'))); }
      const devs = el('tbody');
      for (const v of d.devices || []) devs.append(el('tr', null, td('Device', el('span', { class: 'pma-mono', text: String(v.device_key || '').slice(0, 10) + '…' })), td('Network', el('span', { class: 'pma-mono', text: v.net || '—' })),
        td('Flags', v.flags ? chip('warn', v.flags) : '—'), td('First seen', when(v.first_seen)), td('Last seen', when(v.last_seen))));
      inner.replaceChildren(...[
        el('div', { class: 'pma-who', style: 'padding-right:70px' }, avatar(m.photo_url || t.avatar, name), el('div', { class: 'pma-grow' }, el('b', { text: name }),
          el('small', { text: [m.tg_username ? '@' + m.tg_username : '', 'Telegram ' + m.telegram_id, m.country || '', 'joined ' + day(m.created_at, true)].filter(Boolean).join(' · ') })),
          m.status === 'active' ? chip('ok', 'Active') : chip(m.status === 'banned' ? 'bad' : 'warn', m.status)),
        el('div', { class: 'pma-bar' }, makeAgent, manager, unmanage, desk, pinReset, deskLog, adjust, talk, status),
        el('div', { class: 'pma-kpis' }, kp('Available', usd(b.available)), kp('On hold', usd(b.hold), b.next_release ? 'next release ' + when(b.next_release) : null),
          kp('Earned', usd(b.earned)), kp('Paid out', usd(b.withdrawn), b.in_payout ? usd(b.in_payout) + ' being paid' : null)),
        el('div', { class: 'pma-grid' },
          sect('TikTok', el('p', { text: t.status === 'approved' ? '@' + t.handle + ' · ' + (t.followers != null ? num(t.followers) + ' followers' : 'followers unknown') + ' · verified ' + day(t.verified_at, true) : 'Not verified (' + (t.status || 'none') + ')' })),
          sect('Agent & manager', el('p', { text: a.status === 'approved' ? 'Agent since ' + day(a.since, true) + ' · ' + usd(a.rate_micro) + ' per 1,000 ads' : 'Not an agent (' + (a.status || 'none') + ')' }),
            el('p', isMgr ? { text: 'Manager since ' + day(m.manager_since, true) + ' · /editinvite + /myinvite · ' + (a.earns ? usd(a.rate_micro) + ' per 1,000 friend ads' : 'not earning now') + (m.status !== 'active' ? ' · paused while ' + m.status : '') }
              : { class: 'pma-muted', text: 'Not a manager — /editinvite and /myinvite stay locked' }),
            isMgr ? el('p', dk.on ? { text: 'Manager desk on' + (dk.since ? ' since ' + day(dk.since, true) : '') + ' · ' + (dk.pin_set ? 'PIN set' : 'no PIN yet')
              + (dk.locked_until ? ' · locked until ' + when(dk.locked_until) : '') + ' · ' + num(dk.paid || 0) + ' paid (' + usd(dk.paid_usd_micro || 0) + ') · '
              + num(dk.declined || 0) + ' declined · earned ' + usd(dk.earn_micro || 0) } : { class: 'pma-muted', text: 'Manager desk off — they cannot settle withdrawals' }) : null,
            el('p', { class: 'pma-muted', text: num(inv.counted) + ' counted · ' + num(inv.total) + ' invited · ' + num(inv.flagged) + ' flagged' }),
            a.links && a.links.handle ? el('p', { class: 'pma-mono', text: a.links.bio }) : null),
          sect('Wallet', el('p', { text: w ? w.label + ' ' + w.mask + (w.name ? ' · ' + w.name : '') + ' · saved ' + when(w.changed_at) : 'No wallet saved yet' }))),
        sect('Money history', (d.ledger || []).length ? table(['When', 'What', ['Amount', 'num']], ledger) : empty('No money yet', null)),
        (d.payouts || []).length ? sect('Payouts', table(['Period', ['Amount', 'num'], 'To', 'Status', 'Reference'], pays)) : null,
        (d.clips || []).length ? sect('Clips', el('div', { class: 'pma-rows' }, d.clips.map((c) => el('div', { class: 'pma-row' }, icon('clip'),
          el('div', { class: 'pma-grow' }, el('b', { text: c.caption || 'Clip ' + c.video_id }), el('small', { text: num(c.views) + ' views · ' + usd(c.reward_micro) + ' · ' + when(c.created_at) })),
          chip(c.status === 'approved' ? 'ok' : c.status === 'declined' ? 'bad' : 'warn', c.status))))) : null,
        (d.devices || []).length ? sect('Devices', table(['Device', 'Network', 'Flags', 'First seen', 'Last seen'], devs)) : null].filter(Boolean));
    };
    const reload = () => load(inner, () => get('member', { id }), draw);
    dlg.addEventListener('close', () => { if (changed && onChange) onChange(); });
    reload();
  }

  // ------------------------------------------------------------------ support
  const TOPICS = { general: 'General', agent: 'Become an agent', tiktok: 'TikTok', tiktok_change: 'Change TikTok account', clip: 'Clips', payout: 'Payouts', promote: 'Promote my link' };
  async function support() {
    let status = 'open';
    const main = frame('Support', 'Members write from the app. Your reply reaches them in the app and in the bot — and you can make someone an agent at once.', []);
    const list = el('div', { class: 'pma-list' });
    const refresh = el('button', { type: 'button', class: 'pma-btn ghost sm' }, icon('refresh'), 'Refresh');
    main.append(el('div', { class: 'pma-bar' }, el('span', { class: 'pma-grow' }),
      select([['open', 'Waiting for you'], ['answered', 'Answered'], ['closed', 'Closed'], ['all', 'Everything']], status, 'Show', (v) => { status = v; show(); }), refresh), list);
    refresh.addEventListener('click', () => show());
    function show() {
      refreshBadges();
      return load(list, () => get('support', { status }), (d) => {
        const rows = d.rows || [];
        if (!rows.length) { list.append(empty(status === 'open' ? 'Nobody is waiting' : 'Nothing here', 'Members open Support from Settings or from the Invite tab ("Ask the team").')); return; }
        for (const r of rows) {
          const c = el('button', { type: 'button', class: 'pma-card pma-thread' },
            el('div', { class: 'pma-who' }, el('span', { class: 'pma-ava x', text: initial(r.name), 'aria-hidden': 'true' }),
              el('div', { class: 'pma-grow' }, el('b', { text: r.name }), el('small', { text: [r.tg_username ? '@' + r.tg_username : '', TOPICS[r.topic] || r.topic, ago(r.last_at)].filter(Boolean).join(' · ') })),
              r.unread ? el('span', { class: 'pma-n', text: String(r.unread) }) : null,
              r.status === 'open' ? chip('warn', 'Waiting') : r.status === 'answered' ? chip('ok', 'Answered') : chip('mute', 'Closed')),
            el('p', { class: 'pma-cap', text: (r.last_author === 'team' ? 'You: ' : '') + r.last_body }),
            r.agent_status === 'approved' ? chip('ok', 'Agent') : null);
          c.addEventListener('click', () => supportDialog(r.member_id, show));
          list.append(c);
        }
      });
    }
    show();
  }
  /** Make a member a manager, or change a manager's friend-ad rate (owner, 2026-11-26: "like $2 per 1,000"). */
  async function managerDialog(m, a, name) {
    const isMgr = Number(m.manager) === 1;
    const v = await ask({ title: isMgr ? 'Manager · ' + name : 'Make ' + name + ' a manager?', ok: isMgr ? 'Save' : 'Make manager',
      text: 'Managers are the only members who can use /editinvite and /myinvite — being an agent is not enough. They earn from the ads their invited friends watch, like agents; their own accounts never count.',
      fields: [
        { name: 'rate_usd', label: 'Friend-ad rate (US$ per 1,000)', type: 'number', step: '0.01', min: 0.5, placeholder: 'e.g. 2.00', value: a.rate_override ? (a.rate_micro / 1e6).toString() : '',
          hint: RATE_HINT + ' (automatic = ' + usd(Math.round((a.base_usd ?? 0.5) * 1e6)) + ' base, or the follower tier)' },
        ...(isMgr ? [] : [{ name: 'notify', label: 'Tell them in the bot that /editinvite and /myinvite are unlocked', type: 'check', value: true }]),
      ],
      onSubmit: (x) => post('manager_update', { member_id: m.id, manager: true, rate_usd: x.rate_usd, notify: !!x.notify }) });
    if (v) toast(isMgr ? 'Manager saved.' : 'Done — ' + name + ' is a manager now.');
    return !!v;
  }
  /** Every withdrawal one manager settled at the manager desk (2026-11-27), newest first — what they paid and earned. */
  function deskLogDialog(id, name) {
    const dlg = el('dialog', { class: 'pma-dlg wide' });
    const inner = el('div', { class: 'pma-dlg-in' });
    const x = el('button', { type: 'button', class: 'pma-btn sm ghost pma-x', text: 'Close' });
    x.addEventListener('click', () => dlg.close());
    dlg.append(x, inner);
    dlg.addEventListener('close', () => dlg.remove());
    root.append(dlg);
    dlg.showModal();
    load(inner, () => get('desk_log', { member_id: id }), (d) => {
      const rows = d.rows || [];
      const tb = el('tbody');
      for (const r of rows) {
        const decision = r.action === 'paid' ? chip('ok', 'Paid · ****' + (r.ref4 || '')) : r.action === 'declined' ? chip('warn', 'Declined') : chip('mute', 'Settled by someone else');
        tb.append(el('tr', null, td('When', when(r.at)), td('App', r.app_name),
          td('Player', [r.user || '—', el('small', { text: r.telegram_id && r.telegram_id !== '0' ? 'Telegram ' + r.telegram_id : (r.method || '') })]),
          td('Amount', [Number(r.amount || 0).toFixed(2) + ' ' + (r.currency || ''), el('small', { text: usd(r.usd_micro) + ' · ' + (r.method || '') })], 'num'),
          td('Decision', decision), td('Earned', usd(r.earn_micro), 'num'), td('Reason', r.note || '—')));
      }
      const paid = rows.filter((r) => r.action === 'paid');
      inner.append(el('h4', { style: 'margin:0 70px 4px 0;font:650 16px/1.3 var(--pm-font)', text: 'Manager desk · ' + name }),
        el('p', { class: 'pma-muted', style: 'margin:0 0 10px', text: num(paid.length) + ' paid (' + usd(paid.reduce((s, r) => s + (r.usd_micro || 0), 0)) + ') · '
          + num(rows.length - paid.length) + ' declined · earned ' + usd(rows.reduce((s, r) => s + (r.earn_micro || 0), 0)) + ' at ' + usd(Math.round((d.pay_usd || 0) * 1e6)) + ' per US$1 paid' }),
        rows.length ? table(['When', 'App', 'Player', ['Amount', 'num'], 'Decision', ['Earned', 'num'], 'Reason'], tb) : empty('No decisions yet', 'Withdrawals this manager pays or declines appear here.'));
    });
  }
  async function confirmMakeAgent(id, name) {
    const v = await ask({ title: 'Make ' + (name || 'this member') + ' an agent now?', ok: 'Make agent',
      text: 'They skip the counted-invite goal and get their agent links at once. The bot tells them right away.',
      fields: [{ name: 'reply', label: 'Also post a note in their support chat', type: 'check', value: true }],
      onSubmit: (x) => post('make_agent', { member_id: id, reply: x.reply }) });
    if (v) toast('Done — they are an agent now.');
    return !!v;
  }
  function supportDialog(id, onChange) {
    const dlg = el('dialog', { class: 'pma-dlg wide' });
    const inner = el('div', { class: 'pma-dlg-in' });
    const x = el('button', { type: 'button', class: 'pma-btn sm ghost pma-x', text: 'Close' });
    x.addEventListener('click', () => dlg.close());
    dlg.append(x, inner);
    let changed = false;
    dlg.addEventListener('close', () => { dlg.remove(); if (changed && onChange) onChange(); });
    root.append(dlg);
    dlg.showModal();
    const draw = (d) => {
      const m = d.member || {}, a = d.agent || {}, t = d.tiktok || {}, b = d.balances || {}, inv = a.invites || {};
      const chat = el('div', { class: 'pma-chat', role: 'log', 'aria-live': 'polite' });
      for (const msg of d.messages || []) chat.append(el('div', { class: 'pma-msg ' + (msg.author === 'team' ? 'me' : 'them') },
        el('p', { text: msg.body }), el('small', { text: (msg.author === 'team' ? actorName(msg.actor) : TOPICS[msg.topic] || 'Member') + ' · ' + when(msg.at) })));
      if (!(d.messages || []).length) chat.append(empty('No messages yet', 'Write first — they will see it in the app and the bot.'));
      const box = el('textarea', { name: 'body', placeholder: 'Write your reply…', maxlength: 1000, rows: 3 });
      const closeAfter = el('input', { type: 'checkbox', name: 'close' });
      const send = el('button', { type: 'button', class: 'pma-btn pri' }, 'Send reply');
      send.addEventListener('click', async () => {
        if (!box.value.trim()) { box.setAttribute('aria-invalid', 'true'); box.focus(); return; }
        if (await act(send, () => post('support_reply', { member_id: m.id, body: box.value, close: closeAfter.checked }), 'Sent. They get it in the app and the bot.')) { changed = true; reload(); }
      });
      const isAgent = a.status === 'approved';
      const make = isAgent ? null : el('button', { type: 'button', class: 'pma-btn pri' }, icon('agent'), 'Make agent now');
      if (make) make.addEventListener('click', async () => { if (await confirmMakeAgent(m.id, m.name)) { changed = true; reload(); } });
      const changeTikTok = (d.thread || {}).topic === 'tiktok_change' && t.status === 'approved'
        ? el('button', { type: 'button', class: 'pma-btn pri' }, 'Enable new TikTok verification') : null;
      if (changeTikTok) changeTikTok.addEventListener('click', async () => {
        if (await act(changeTikTok, () => post('tiktok_change_enable', { member_id: m.id }), 'New TikTok verification is open. The member has been notified.')) { changed = true; reload(); }
      });
      const st = (d.thread || {}).status;
      const toggle = st ? el('button', { type: 'button', class: 'pma-btn ghost', text: st === 'closed' ? 'Reopen' : 'Close conversation' }) : null;
      if (toggle) toggle.addEventListener('click', async () => { if (await act(toggle, () => post('support_status', { member_id: m.id, status: st === 'closed' ? 'open' : 'closed' }))) { changed = true; reload(); } });
      inner.replaceChildren(...[
        el('div', { class: 'pma-who', style: 'padding-right:70px' }, el('span', { class: 'pma-ava x', text: initial(m.name), 'aria-hidden': 'true' }),
          el('div', { class: 'pma-grow' }, el('b', null, memberBtn(m.id, m.name)), el('small', { text: [m.tg_username ? '@' + m.tg_username : '', 'Telegram ' + m.telegram_id, m.country || ''].filter(Boolean).join(' · ') })),
          isAgent ? chip('ok', 'Agent') : chip('mute', a.status === 'applied' ? 'Applied' : 'Not an agent')),
        el('div', { class: 'pma-kpis' },
          el('div', { class: 'pma-kpi' }, el('span', { text: 'Counted invites' }), el('b', { text: num(inv.counted) + ' / ' + num(a.need) }), el('small', { text: num(inv.total) + ' invited · ' + num(inv.flagged) + ' flagged' })),
          el('div', { class: 'pma-kpi' }, el('span', { text: 'TikTok' }), el('b', { text: t.status === 'approved' ? '@' + t.handle : '—' }), el('small', { text: t.followers != null ? compact(t.followers) + ' followers' : t.status || 'none' })),
          el('div', { class: 'pma-kpi' }, el('span', { text: 'Balance' }), el('b', { text: usd(b.available) }), el('small', { text: usd(b.hold) + ' on hold' }))),
        el('div', { class: 'pma-bar' }, make, changeTikTok, toggle),
        chat,
        el('div', { class: 'pma-field' }, el('span', { text: 'Reply' }), box),
        el('div', { class: 'pma-bar' }, el('label', { class: 'pma-check' }, closeAfter, 'Close the conversation after sending'), el('span', { class: 'pma-grow' }), send)].filter(Boolean));
      requestAnimationFrame(() => { chat.scrollTop = chat.scrollHeight; });
    };
    const reload = () => load(inner, () => get('support_thread', { member_id: id }), draw);
    reload();
  }

  // ------------------------------------------------------------------ app/game requests (owner, 2026-11-24)
  async function builds() {
    let status = 'pending';
    const main = frame('App requests', 'Members ask to have their own app or game built (US$100, US$50 down payment). Approve with the Telegram contact who builds it — the app and the bot tell them.', []);
    const list = el('div', { class: 'pma-list' });
    const refresh = el('button', { type: 'button', class: 'pma-btn ghost sm' }, icon('refresh'), 'Refresh');
    main.append(el('div', { class: 'pma-bar' }, el('span', { class: 'pma-grow' }),
      select([['pending', 'Waiting for you'], ['approved', 'Approved'], ['declined', 'Declined'], ['all', 'Everything']], status, 'Show', (v) => { status = v; show(); }), refresh), list);
    refresh.addEventListener('click', () => show());
    function show() {
      refreshBadges();
      return load(list, () => get('builds', { status }), (d) => {
        const rows = d.rows || [];
        if (!rows.length) { list.append(empty(status === 'pending' ? 'No requests waiting' : 'Nothing here', 'Members send these from Promoters › Settings › "$100 · Build your own app/game".')); return; }
        for (const r of rows) {
          const pics = (r.images || []).length ? el('div', { class: 'pma-pics' }, (r.images || []).map((src) => el('a', { href: src, target: '_blank', rel: 'noopener', 'aria-label': 'Open photo' }, el('img', { src, alt: 'Idea photo', loading: 'lazy' })))) : null;
          const card = el('div', { class: 'pma-card' },
            el('div', { class: 'pma-who' }, el('span', { class: 'pma-ava x', text: initial(r.name), 'aria-hidden': 'true' }),
              el('div', { class: 'pma-grow' }, el('b', null, memberBtn(r.member_id, r.name)), el('small', { text: [r.tg_username ? '@' + r.tg_username : '', 'Telegram ' + r.telegram_id, r.country || '', ago(r.at)].filter(Boolean).join(' · ') })),
              r.status === 'pending' ? chip('warn', 'Waiting') : r.status === 'approved' ? chip('ok', 'Approved') : chip('mute', 'Declined')),
            el('p', { class: 'pma-cap', style: 'white-space:pre-wrap', text: r.message }),
            pics,
            r.status === 'approved' ? el('p', { class: 'pma-cap', text: 'Contact: ' + r.contact + (r.note ? ' · ' + r.note : '') }) : null,
            r.status === 'declined' && r.note ? el('p', { class: 'pma-cap', text: 'Note: ' + r.note }) : null);
          if (r.status === 'pending') {
            const ok = el('button', { type: 'button', class: 'pma-btn pri' }, 'Approve');
            const no = el('button', { type: 'button', class: 'pma-btn bad' }, 'Decline');
            ok.addEventListener('click', async () => {
              const v = await ask({ title: 'Approve ' + (r.name || 'this request') + '?', ok: 'Approve',
                text: 'The member gets this Telegram contact in the app and from the bot, to start building the idea.',
                fields: [{ name: 'contact', label: 'Telegram contact (@username)', placeholder: '@yourusername', required: true, requiredText: 'Enter the Telegram username to contact.' },
                  { name: 'note', label: 'Note to the member (optional)', type: 'textarea', max: 500 }],
                onSubmit: (x) => post('build_decide', { id: r.id, decision: 'approve', contact: x.contact, note: x.note }) });
              if (v) { toast('Approved — the member has been told.'); show(); }
            });
            no.addEventListener('click', async () => {
              const v = await ask({ title: 'Decline this request?', ok: 'Decline', tone: 'bad',
                fields: [{ name: 'note', label: 'Reason for the member (optional)', type: 'textarea', max: 500 }],
                onSubmit: (x) => post('build_decide', { id: r.id, decision: 'decline', note: x.note }) });
              if (v) { toast('Declined. The member has been told.'); show(); }
            });
            card.append(el('div', { class: 'pma-bar' }, el('span', { class: 'pma-grow' }), no, ok));
          }
          list.append(card);
        }
      });
    }
    show();
  }

  // ------------------------------------------------------------------ promote your link (owner, 2026-11-29)
  // Members ask us to post their referral link or app in our communities (US$ promo_post_usd per post, one post per
  // community). Approve with the Telegram contact who takes the payment and posts it, or decline with a note.
  async function promos() {
    let status = 'pending';
    const main = frame('Promotions', 'Members ask us to post their referral link or app in our Telegram communities — one post per community. Approve with the Telegram contact who takes the payment and schedules the posts; the app and the bot tell them.', []);
    const list = el('div', { class: 'pma-list' });
    const refresh = el('button', { type: 'button', class: 'pma-btn ghost sm' }, icon('refresh'), 'Refresh');
    main.append(el('div', { class: 'pma-bar' }, el('span', { class: 'pma-grow' }),
      select([['pending', 'Waiting for you'], ['approved', 'Approved'], ['declined', 'Declined'], ['all', 'Everything']], status, 'Show', (v) => { status = v; show(); }), refresh), list);
    refresh.addEventListener('click', () => show());
    const usdP = (v) => { const n = Number(v || 0); return 'US$' + (Math.round(n * 100) % 100 ? n.toFixed(2) : String(Math.round(n))); };
    function show() {
      refreshBadges();
      return load(list, () => get('promos', { status }), (d) => {
        const rows = d.rows || [];
        if (!rows.length) {
          list.append(empty(status === 'pending' ? 'No requests waiting' : 'Nothing here', 'Members send these from Promoters › "Promote your link" on the home screen, also reached from the invite screens of Learnify, Hearnify and Pald Earn. Price per post: ' + usdP(d.price_usd) + ' (Settings).'));
          return;
        }
        for (const r of rows) {
          const pics = (r.images || []).length ? el('div', { class: 'pma-pics' }, (r.images || []).map((src) => el('a', { href: src, target: '_blank', rel: 'noopener', 'aria-label': 'Open image' }, el('img', { src, alt: 'Post image', loading: 'lazy' })))) : null;
          const total = usdP(r.estimate_usd), each = usdP(r.price_usd);
          const card = el('div', { class: 'pma-card' },
            el('div', { class: 'pma-who' }, el('span', { class: 'pma-ava x', text: initial(r.name_member), 'aria-hidden': 'true' }),
              el('div', { class: 'pma-grow' }, el('b', null, memberBtn(r.member_id, r.name_member)), el('small', { text: [r.tg_username ? '@' + r.tg_username : '', 'Telegram ' + r.telegram_id, r.country || '', ago(r.at)].filter(Boolean).join(' · ') })),
              r.status === 'pending' ? chip('warn', 'Waiting') : r.status === 'approved' ? chip('ok', 'Approved') : chip('mute', 'Declined')),
            el('div', { class: 'pma-bar', style: 'flex-wrap:wrap;gap:6px' }, chip('info', r.kind === 'app' ? 'App' : 'Referral link', r.kind === 'app' ? 'download' : 'agent'), el('b', { text: r.name }),
              el('span', { class: 'pma-grow' }), chip('warn', r.posts + (r.posts === 1 ? ' post × ' : ' posts × ') + each + ' = ' + total, 'coins')),
            el('p', { class: 'pma-cap', style: 'font-weight:700;margin:0', text: r.title }),
            r.body ? el('p', { class: 'pma-cap', style: 'white-space:pre-wrap;margin:0', text: r.body }) : null,
            el('p', { class: 'pma-cap', style: 'margin:0;word-break:break-all' }, 'Button "' + r.button + '" opens ', el('a', { href: r.link, target: '_blank', rel: 'noopener noreferrer nofollow', text: r.link })),
            el('p', { class: 'pma-cap', style: 'margin:0', text: 'Post in: ' + (r.communities || []).join(', ') }),
            pics,
            r.status === 'approved' ? el('p', { class: 'pma-cap', text: 'Contact: ' + r.contact + (r.note ? ' · ' + r.note : '') }) : null,
            r.status === 'declined' && r.note ? el('p', { class: 'pma-cap', text: 'Note: ' + r.note }) : null);
          if (r.status === 'pending') {
            const ok = el('button', { type: 'button', class: 'pma-btn pri' }, 'Approve');
            const no = el('button', { type: 'button', class: 'pma-btn bad' }, 'Decline');
            ok.addEventListener('click', async () => {
              const v = await ask({ title: 'Approve the promotion of ' + (r.name || 'this link') + '?', ok: 'Approve',
                text: 'The member gets this Telegram contact in the app and from the bot, to pay and schedule the posts.',
                fields: [{ name: 'contact', label: 'Telegram contact (@username)', placeholder: '@yourusername', required: true, requiredText: 'Enter the Telegram username to contact.' },
                  { name: 'note', label: 'Note to the member (optional)', type: 'textarea', max: 500, value: 'Total ' + total + ' for ' + r.posts + (r.posts === 1 ? ' post.' : ' posts.') }],
                onSubmit: (x) => post('promo_decide', { id: r.id, decision: 'approve', contact: x.contact, note: x.note }) });
              if (v) { toast('Approved — the member has been told.'); show(); }
            });
            no.addEventListener('click', async () => {
              const v = await ask({ title: 'Decline this promotion?', ok: 'Decline', tone: 'bad',
                fields: [{ name: 'note', label: 'Reason for the member (optional)', type: 'textarea', max: 500 }],
                onSubmit: (x) => post('promo_decide', { id: r.id, decision: 'decline', note: x.note }) });
              if (v) { toast('Declined. The member has been told.'); show(); }
            });
            card.append(el('div', { class: 'pma-bar' }, el('span', { class: 'pma-grow' }), no, ok));
          }
          list.append(card);
        }
      });
    }
    show();
  }

  // ------------------------------------------------------------------ settings
  const FIELDS = [
    ['Programme', [['enabled', 'check', 'Programme open', 'Members can verify, send clips, invite and earn.'], ['earn_up_to_usd', 'num', '"Earn up to" banner (US$)', null, '0.01']]],
    ['TikTok clips', [['views_per_usd', 'int', 'Views per US$1'], ['clip_min_views', 'int', 'Fewest views that pay'], ['clip_max_usd', 'num', 'Most one clip pays (US$)', null, '0.01'],
      ['clip_max_age_days', 'int', 'Clip must be newer than (days)'], ['clip_hold_days', 'int', 'Hold on clip money (days)'], ['recount_after_days', 'int', 'Recount allowed after (days)'],
      ['recounts', 'int', 'Recounts per clip'], ['bio_text', 'text', 'Link that must be in the bio'], ['bio_required', 'check', 'Require the link in the bio', 'Clips are refused while the bio does not show it.']]],
    ['TikTok profile check', [['check_schedule', 'list', 'Read the bio at (seconds after asking)', 'Comma-separated. After the last read, the request comes to you.']]],
    ['Agents and invites', [['agent_min_invites', 'int', 'Counted invites to apply'], ['agent_rate_usd', 'num', 'Base rate (US$ per 1,000 ads)', null, '0.01'], ['agent_tiers', 'tiers', 'Follower tiers'],
      ['qualify_min_ads', 'int', 'Ads a friend watches before counting'], ['ads_hold_days', 'int', 'Hold on agent money (days)'],
      // 2026-11-27: friends on the agent's own internet (family) count — the network rule is gone.
      ['late_join_days', 'int', 'Count friends who joined up to (days) before the link', "A friend whose first link lost its code can open the agent's link again, or send the code to the hub bot (@waizearn_bot, or @ChooseWaizEarn_Bot once the hub has moved). 0 = brand-new people only."],
      ['busy_guard', 'check', 'Lower agent pay on busy days', 'Follows the busy-day tiers in Company › Watch Value.'], ['daily_budget_usd', 'num', 'Daily agent budget (US$, 0 = no cap)', null, '0.01']]],
    ['Missions', [['daily_target', 'int', 'Daily: counted invites'], ['daily_reward', 'num', 'Daily: reward', null, '0.01'], ['daily_currency', 'cur', 'Daily: currency'],
      ['weekly_target', 'int', 'Weekly: counted invites'], ['weekly_reward', 'num', 'Weekly: reward', null, '0.01'], ['weekly_currency', 'cur', 'Weekly: currency'],
      ['missions_hold_days', 'int', 'Hold on mission money (days)'],
      ['first_reward', 'num', 'First 10 friends: one-time bonus', 'Paid once when a member reaches the counted invites needed to apply (₱10 = $0.17).', '0.01'],
      ['first_currency', 'cur', 'First 10 friends: currency']]],
    ['Payouts', [['min_payout_usd', 'num', 'Minimum payout (US$)', null, '0.01'], ['business_days', 'int', 'Business days to arrive'], ['methods', 'methods', 'Payout methods'],
      ['wallet_review_hours', 'int', 'Check payouts when the wallet changed within (hours)']]],
    // 2026-11-27: managers picked in Members › Open manager desk pay withdrawals in Promoters and earn this per US$1.
    ['Manager desk', [['desk_pay_usd', 'num', 'A desk manager earns per US$1 paid (US$)', 'Credited to their available balance, once, when they mark a Learnify, Hearnify or Pald Earn withdrawal paid. 0.20 = 20%.', '0.01']]],
    // 2026-12-19 (01-WaizEarn kit part 4): members switch their OWN "Remain anonymous" in the groups connected to @waizearn_bot.
    ['Admin anonymity', [['admin_anon', 'check', 'Members can switch their own "Remain anonymous"',
      'Promoters › Settings › My communities. Lists only groups connected to @waizearn_bot where Telegram confirms the member is an admin; @waizearn_bot needs the "Add new admins" right there. It changes nothing else — never the bot, other admins or the group — and posts nothing in the group.']]],
    // 2026-11-29: Promote your link — what one post in one community costs (Promotions).
    ['Promote your link', [['promo_post_usd', 'num', 'Price per post (US$)', 'One post in one community. Members see it in Promoters and in the invite screens of Learnify, Hearnify and Pald Earn; each request keeps the price it was sent with.', '0.01']]],
  ];
  async function settings() {
    let tab = ['program', 'campaigns', 'activity'].includes(QS.get('tab')) ? QS.get('tab') : 'program';
    const runBtn = el('button', { type: 'button', class: 'pma-btn' }, icon('bolt'), 'Run checks now');
    const main = frame('Settings', 'Rates, holds, missions and payouts. Changes apply to new earnings; money already earned keeps its amount.', [runBtn]);
    const tabs = seg([['program', 'Programme'], ['campaigns', 'Campaigns'], ['activity', 'Activity']], tab, (k) => { tab = k; show(); });
    const box = el('div');
    main.append(el('div', { class: 'pma-bar' }, tabs), box);
    runBtn.addEventListener('click', () => runWorker(runBtn, (rep) => { if (tab === 'activity') show(rep); }));
    function show(report) {
      if (tab === 'activity') return load(box, () => get('events'), (d) => drawEvents(box, d.rows || [], report));
      return load(box, () => get('settings'), (d) => {
        USD_PER_PHP = Number(d.usd_per_php) > 0 ? Number(d.usd_per_php) : USD_PER_PHP;
        if (tab === 'program') drawProgram(box, d.settings || {}, d.defaults || {}, show, d.anon || []);
        else drawCampaigns(box, d.campaigns || [], show);
      });
    }
    show();
  }
  function drawProgram(box, s, defaults, reload, alerts) {
    // My admin anonymity: switches paused because someone changed the member's rights while a change was being saved.
    // Private to the team; the member can still use Telegram's own settings. Unfreeze once the rights look right again.
    if (alerts && alerts.length) {
      const tb = el('tbody');
      for (const a of alerts) {
        const un = el('button', { type: 'button', class: 'pma-btn sm', text: 'Unfreeze' });
        un.addEventListener('click', async () => {
          const r = await act(un, () => post('anon_unfreeze', { chat_id: a.chat_id, member_id: a.member_id }), 'Switch unpaused.');
          if (r) { refreshBadges(); reload(); }
        });
        tb.append(el('tr', null, td('Member', memberBtn(a.member_id, a.member, '#' + a.member_id)), td('Group', a.chat),
          td('What changed', el('span', { class: 'pma-mono', text: a.detail || a.reason })), td('Since', when(a.since)), td('', el('div', { class: 'pma-acts-cell' }, un))));
      }
      const c = card('Paused anonymity switches', 'Someone changed these members\' admin rights while their "Remain anonymous" change was being saved, so Promoters stopped. Check the group in Telegram, then unfreeze.',
        table(['Member', 'Group', 'What changed', 'Since', ''], tb));
      c.style.marginBottom = '16px';
      box.append(c);
    }
    const form = el('form', { class: 'pma-form', novalidate: true });
    const getters = {};
    for (const [legend, fields] of FIELDS) {
      const fs = el('fieldset', { class: 'pma-fs' }, el('legend', { text: legend }));
      for (const [key, type, label, hint, step] of fields) {
        const v = s[key] ?? defaults[key];
        if (type === 'check') {
          const i = el('input', { type: 'checkbox', name: key, checked: !!v });
          getters[key] = () => i.checked;
          fs.append(el('div', { class: 'pma-field pma-wide' }, el('label', { class: 'pma-check' }, i, label), hint ? el('small', { text: hint }) : null));
        } else if (type === 'cur') {
          const i = el('select', { name: key }, [['PHP', 'Philippine peso (₱)'], ['USD', 'US dollar ($)']].map(([k, l]) => el('option', { value: k, text: l, selected: v === k })));
          getters[key] = () => i.value;
          fs.append(el('label', { class: 'pma-field' }, el('span', { text: label }), i));
        } else if (type === 'methods') {
          const boxes = [['paypal', 'PayPal'], ['gcash', 'GCash'], ['maya', 'Maya'], ['ton', 'TON']].map(([k, l]) => [k, el('input', { type: 'checkbox', name: 'methods_' + k, checked: (v || []).includes(k) }), l]);
          getters[key] = () => boxes.filter(([, i]) => i.checked).map(([k]) => k);
          fs.append(el('div', { class: 'pma-field pma-wide' }, el('span', { text: label }), el('div', { style: 'display:flex;gap:16px;flex-wrap:wrap' }, boxes.map(([, i, l]) => el('label', { class: 'pma-check' }, i, l)))));
        } else if (type === 'tiers') {
          const wrap = el('div', { class: 'pma-tiers' });
          const addRow = (f, r) => {
            const fi = el('input', { type: 'number', name: 'tier_f', min: 1, step: 1, value: f ?? '', placeholder: 'followers from', 'aria-label': 'Followers from' });
            const ri = el('input', { type: 'number', name: 'tier_r', min: 0, step: '0.01', value: r ?? '', placeholder: 'US$ per 1,000', 'aria-label': 'US$ per 1,000 ads' });
            const del = el('button', { type: 'button', class: 'pma-btn sm ghost', text: 'Remove' });
            const row = el('div', { class: 'pma-tier' }, el('label', { class: 'pma-field' }, el('span', { text: 'Followers from' }), fi), el('label', { class: 'pma-field' }, el('span', { text: 'US$ per 1,000 ads' }), ri), del);
            del.addEventListener('click', () => { row.remove(); form.dispatchEvent(new Event('input')); });
            wrap.append(row);
          };
          for (const [f, r] of v || []) addRow(f, r);
          const add = el('button', { type: 'button', class: 'pma-btn sm', style: 'justify-self:start' }, icon('plus'), 'Add tier');
          add.addEventListener('click', () => { addRow('', ''); });
          getters[key] = () => [...wrap.querySelectorAll('.pma-tier')].map((r) => [Number(r.querySelector('[name=tier_f]').value), Number(r.querySelector('[name=tier_r]').value)]).filter(([f, r]) => f > 0 && r >= 0);
          fs.append(el('div', { class: 'pma-field pma-wide' }, el('span', { text: label }), el('small', { text: 'Verified TikTok followers raise an agent above the base rate. The highest tier reached applies.' }), wrap, add));
        } else {
          const i = el('input', { type: type === 'text' || type === 'list' ? 'text' : 'number', name: key, value: type === 'list' ? (v || []).join(', ') : v ?? '', step: step || (type === 'int' ? '1' : null), min: type === 'text' || type === 'list' ? null : 0 });
          getters[key] = () => type === 'list' ? i.value.split(/[\s,]+/).filter(Boolean).map(Number).filter((n) => n >= 0) : type === 'text' ? i.value.trim() : Number(i.value);
          fs.append(el('label', { class: 'pma-field' + (type === 'list' ? ' pma-wide' : '') }, el('span', { text: label }), i, hint ? el('small', { text: hint }) : null));
        }
      }
      form.append(fs);
    }
    const save = el('button', { type: 'submit', class: 'pma-btn pri', text: 'Save settings' });
    const state = el('span', { class: 'pma-muted', text: 'Saved values are clamped to safe ranges.' });
    form.append(el('div', { class: 'pma-save' }, state, save));
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const patch = {};
      for (const [k, f] of Object.entries(getters)) patch[k] = f();
      const r = await act(save, () => post('settings_save', { patch }), 'Settings saved.');
      if (r) { window.WaizUX?.markClean?.(form); reload(); }
    });
    box.append(form);
    window.WaizUX?.markClean?.(form);
  }
  function drawCampaigns(box, rows, reload) {
    const add = el('button', { type: 'button', class: 'pma-btn pri' }, icon('plus'), 'New campaign');
    add.addEventListener('click', () => editCampaign(null, reload));
    const tb = el('tbody');
    for (const c of rows) {
      const edit = el('button', { type: 'button', class: 'pma-btn sm', text: 'Edit' });
      edit.addEventListener('click', () => editCampaign(c, reload));
      tb.append(el('tr', null,
        td('Campaign', [el('b', { text: c.title }), el('small', { text: (c.rules || []).length + ' rules' })]),
        td('Pays', '$1 per ' + num(c.views_per_usd) + ' views', 'num'),
        td('Fewest views', num(c.min_views), 'num'),
        td('Most per clip', usd(Math.round(c.max_usd * 1e6)), 'num'),
        td('Budget', c.budget_usd != null ? usd(Math.round(c.budget_usd * 1e6)) : 'no cap', 'num'),
        td('Status', c.status === 'active' ? chip('ok', 'Active') : c.status === 'paused' ? chip('warn', 'Paused') : chip('mute', 'Ended')),
        td('', el('div', { class: 'pma-acts-cell' }, edit))));
    }
    box.append(el('div', { style: 'display:grid;gap:12px' }, el('div', { class: 'pma-bar' }, el('p', { class: 'pma-grow pma-muted', text: 'Members pick a campaign when they send a clip. Its rate and rules apply to that clip.' }), add),
      rows.length ? table(['Campaign', ['Pays', 'num'], ['Fewest views', 'num'], ['Most per clip', 'num'], ['Budget', 'num'], 'Status', ''], tb) : empty('No campaign yet', 'Create one so members can send clips.')));
  }
  async function editCampaign(c, reload) {
    const v = await ask({ title: c ? 'Edit campaign' : 'New campaign', ok: 'Save campaign', wide: true,
      fields: [
        { name: 'title', label: 'Title', value: c ? c.title : '', required: true, max: 120 },
        { name: 'brief', label: 'Brief (what the clip should show)', type: 'textarea', value: c ? c.brief : '', max: 2000 },
        { name: 'rules', label: 'Rules (one per line)', type: 'textarea', value: c ? (c.rules || []).join('\n') : '' },
        { name: 'views_per_usd', label: 'Views per US$1', type: 'number', min: 100, step: 1, value: c ? c.views_per_usd : 5000 },
        { name: 'min_views', label: 'Fewest views that pay', type: 'number', min: 0, step: 1, value: c ? c.min_views : 5000 },
        { name: 'max_usd', label: 'Most one clip pays (US$)', type: 'number', min: 0, step: '0.01', value: c ? c.max_usd : 50 },
        { name: 'budget_usd', label: 'Total budget (US$, empty = no cap)', type: 'number', min: 0, step: '0.01', value: c && c.budget_usd != null ? c.budget_usd : '' },
        { name: 'status', label: 'Status', type: 'select', value: c ? c.status : 'active', options: [['active', 'Active'], ['paused', 'Paused (no new clips)'], ['ended', 'Ended']] },
        { name: 'sort', label: 'Order (lower first)', type: 'number', step: 1, value: c ? c.sort : 0 },
      ],
      onSubmit: (x) => post('campaign_save', { campaign: Object.assign({}, x, { id: c ? c.id : 0, rules: String(x.rules || '').split('\n').map((s) => s.trim()).filter(Boolean) }) }) });
    if (v) { toast('Campaign saved.'); reload(); }
  }
  function drawEvents(box, rows, report) {
    const parts = [];
    if (report) parts.push(card('Last background pass', null, el('pre', { class: 'pma-pre', text: JSON.stringify(report, null, 2) })));
    const tb = el('tbody');
    for (const e of rows) {
      let data = '';
      if (e.data) { try { const o = JSON.parse(e.data); data = Object.entries(o).map(([k, v]) => k + ': ' + (typeof v === 'object' ? JSON.stringify(v) : v)).join(' · '); } catch (_) { data = String(e.data); } }
      tb.append(el('tr', null, td('When', when(e.created_at)), td('Who', actorName(e.actor)), td('What', [el('b', { text: actionText(e.action) }), el('small', { text: e.subject || '' })]), td('Details', el('small', { text: data.slice(0, 240) }))));
    }
    parts.push(rows.length ? table(['When', 'Who', 'What', 'Details'], tb) : empty('No activity yet', null));
    box.append(el('div', { style: 'display:grid;gap:16px' }, parts));
  }

  // ------------------------------------------------------------------ start
  const PAGES = { overview, reviews, agents, payouts, members, support, builds, promos, settings };
  (PAGES[PAGE] || overview)();
  if (PAGE !== 'overview') refreshBadges();
})();

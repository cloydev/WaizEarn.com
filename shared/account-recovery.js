/* Account recovery + receipt email (owner, 2026-11-28) — one module for Learnify, Hearnify and Pald Earn.
 *
 *   WaizRecovery.init({app, name, call, tx})   call(op, data) → Promise: the app's own API for
 *       op = state | start | verify | merge | email  (server: shared/account-recovery.php + the app's adapter)
 *   WaizRecovery.open()          Settings › About › Recover my old account
 *   WaizRecovery.gate(message)   Learnify's one-account-per-phone screen: recover with no account
 *   WaizRecovery.askEmail()      a cash-out answered receipt_email_required: ask, save, resolve true → the app resends
 *   WaizRecovery.receipt(info)   a cash-out answered receipt {to}: "Receipt sent to …" and ask the server to send now
 *   WaizRecovery.welcome()       after the restart: "Welcome back" with what was restored
 *
 * Text is English; Learnify / Hearnify translate it in the page (shared/translations/96-recovery.php), Pald Earn
 * through tx() (assets/js/i18n/recovery.js). Values (emails, names, numbers) sit in data-no-i18n elements.
 */
(() => {
  'use strict';
  if (window.WaizRecovery) return;

  const ROOT = (() => {
    try { const s = document.currentScript && document.currentScript.src; if (s) return s.replace(/shared\/account-recovery\.js.*$/, ''); } catch (_) {}
    return '../';
  })();
  const S = { app: 'learnify', name: 'Learnify', call: null, tx: (s) => s, restart: null };
  let dlg = null, body = null, stepsEl = null, xBtn = null, timers = [], busy = false, st = {}, pendingAsk = null;

  const T = (s) => { try { return S.tx(s) || s; } catch (_) { return s; } };
  const esc = (s) => String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const tgw = () => (window.Telegram && window.Telegram.WebApp) || null;
  const initData = () => { try { return (tgw() && tgw().initData) || ''; } catch (_) { return ''; } };
  const haptic = (kind) => {
    try {
      const h = tgw() && tgw().HapticFeedback; if (!h) return;
      if (kind === 'success' || kind === 'error' || kind === 'warning') h.notificationOccurred(kind); else h.impactOccurred(kind || 'light');
    } catch (_) {}
  };
  const stopTimers = () => { timers.forEach((t) => clearInterval(t)); timers = []; };
  const mmss = (s) => { s = Math.max(0, Math.floor(s)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));

  /* ------------------------------------------------------------ emails */
  const KNOWN = ['gmail.com', 'yahoo.com', 'yahoo.com.ph', 'outlook.com', 'hotmail.com', 'icloud.com', 'live.com', 'ymail.com', 'mail.com', 'aol.com', 'msn.com', 'protonmail.com', 'proton.me', 'gmx.com', 'me.com', 'rocketmail.com'];
  const lev = (a, b) => {
    const m = a.length, n = b.length; if (!m || !n) return m || n;
    let p = Array.from({ length: n + 1 }, (_, j) => j);
    for (let i = 1; i <= m; i++) { const c = [i]; for (let j = 1; j <= n; j++) c[j] = Math.min(p[j] + 1, c[j - 1] + 1, p[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1)); p = c; }
    return p[n];
  };
  const clean = (v) => String(v || '').replace(/[\s​-‍﻿]+/g, '').replace(/^mailto:/i, '').toLowerCase().replace(/^[<>"'.,;]+|[<>"'.,;]+$/g, '');
  function checkEmail(raw) {
    const e = clean(raw);
    if (!e) return { ok: false, key: 'EMAIL_REQUIRED' };
    if (e.length > 190 || !/^[^@\s]+@[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*\.[a-z]{2,24}$/.test(e)) return { ok: false, key: 'EMAIL_INVALID' };
    const [local, domain] = e.split('@');
    if (KNOWN.indexOf(domain) < 0) {
      let best = '', bd = 3;
      KNOWN.forEach((k) => { const d = lev(domain, k); if (d < bd) { bd = d; best = k; } });
      if (best && bd <= 2) return { ok: false, key: 'EMAIL_TYPO', suggest: local + '@' + best, email: e };
    }
    return { ok: true, email: e };
  }
  const MSG = {
    EMAIL_REQUIRED: 'Enter your email address.',
    EMAIL_INVALID: 'Check your email address. It does not look right.',
    EMAIL_TYPO: 'Check your email address. Did you mean the one below?',
  };

  /* -------------------------------------------------------------- calls */
  function errInfo(e) {
    const p = (e && e.payload) || {};
    const inner = p.error && typeof p.error === 'object' ? p.error : p;
    return {
      code: String((e && e.code) || inner.code || ''),
      message: String(inner.message || inner.msg || (e && e.message) || 'That did not work. Please try again.'),
      suggest: inner.suggest || '', tries_left: inner.tries_left, resend_in: inner.resend_in,
    };
  }
  function call(op, data) {
    if (typeof S.call !== 'function') return Promise.reject(Object.assign(new Error('Account recovery is not available right now. Please try again later.'), { code: 'RECOVERY_UNAVAILABLE' }));
    const d = Object.assign({}, data || {});
    const init = initData(); if (init) d.init_data = init;
    return Promise.resolve().then(() => S.call(op, d));
  }
  /** Ask the main site to send queued emails now (it only sends what the apps queued). */
  function kick() {
    try { fetch(ROOT + 'mail-tx.php', { method: 'POST', credentials: 'omit', cache: 'no-store', keepalive: true }).catch(() => {}); } catch (_) {}
  }

  /* ------------------------------------------------------------- dialog */
  const ICON = {
    x: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>',
    mail: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="m4 7 8 6 8-6"/></svg>',
    at: '<svg class="wzr-ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M16 12v1.5a2.5 2.5 0 0 0 5 0V12a9 9 0 1 0-3.5 7.1"/></svg>',
    warn: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 2.6 17.5A2 2 0 0 0 4.3 20.5h15.4a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>',
    phone: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="2.5" width="12" height="19" rx="3"/><path d="M11 18.5h2"/><path d="m9.5 10.5 1.8 1.8 3.4-3.6"/></svg>',
    receipt: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/></svg>',
    check: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>',
  };
  const GRAD = '<svg width="0" height="0" style="position:absolute" aria-hidden="true"><defs>'
    + '<linearGradient id="wzrG" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="var(--wzr-a)"/><stop offset="1" stop-color="var(--wzr-b)"/></linearGradient>'
    + '<linearGradient id="wzrG2" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="var(--wzr-a)"/><stop offset="1" stop-color="var(--wzr-b)"/></linearGradient></defs></svg>';
  /** The old account (left) bridges into this one (right). */
  const BRIDGE = '<div class="wzr-hero" aria-hidden="true"><svg viewBox="0 0 168 64">'
    + '<rect class="n" x="4" y="10" width="44" height="44" rx="14"/><circle class="p" cx="26" cy="27" r="6"/><path class="p" d="M15 45c2-6 6-9 11-9s9 3 11 9"/>'
    + '<path class="arc" d="M54 32 C 70 6, 98 6, 114 32"/><circle class="key" cx="84" cy="13" r="7"/><path class="p" d="M84 11v4" style="stroke:var(--wzr-b)"/>'
    + '<rect class="n me" x="120" y="10" width="44" height="44" rx="14"/><circle class="p me" cx="142" cy="27" r="6"/><path class="p me" d="M131 45c2-6 6-9 11-9s9 3 11 9"/>'
    + '</svg></div>';
  const badge = (icon) => '<div class="wzr-hero" aria-hidden="true"><span class="badge">' + ICON[icon] + '</span></div>';

  function ensure() {
    if (dlg) return;
    dlg = document.createElement('dialog');
    dlg.className = 'wzr';
    dlg.setAttribute('aria-labelledby', 'wzrTitle');
    dlg.innerHTML = GRAD + '<div class="wzr-sheet" role="document"><div class="wzr-grip" aria-hidden="true"></div>'
      + '<div class="wzr-head"><div class="wzr-steps" aria-hidden="true"><i></i><i></i><i></i></div>'
      + '<button type="button" class="wzr-x" data-x>' + ICON.x + '</button></div><div class="wzr-body"></div></div>';
    document.body.appendChild(dlg);
    body = dlg.querySelector('.wzr-body');
    stepsEl = dlg.querySelector('.wzr-steps');
    xBtn = dlg.querySelector('[data-x]');
    xBtn.addEventListener('click', () => { if (!busy) close(false); });
    dlg.addEventListener('cancel', (e) => { e.preventDefault(); if (!busy) close(false); });
    dlg.addEventListener('click', (e) => { if (e.target === dlg && !busy) close(false); });
  }
  function show() {
    ensure();
    dlg.dataset.app = S.app;
    xBtn.setAttribute('aria-label', T('Close'));
    if (!dlg.open) {
      try { if (typeof dlg.showModal === 'function') dlg.showModal(); else { dlg.setAttribute('open', ''); dlg.classList.add('wzr-fallback'); } }
      catch (_) { dlg.setAttribute('open', ''); dlg.classList.add('wzr-fallback'); }
    }
    document.documentElement.classList.add('wzr-lock');
  }
  function close(value) {
    stopTimers();
    busy = false;
    if (dlg) { try { dlg.close(); } catch (_) {} dlg.removeAttribute('open'); }
    document.documentElement.classList.remove('wzr-lock');
    const r = pendingAsk; pendingAsk = null;
    if (r) r(value === true);
  }
  function steps(n, hide) {
    stepsEl.hidden = !!hide;
    [...stepsEl.children].forEach((el, i) => { el.className = i < n - 1 ? 'done' : (i === n - 1 ? 'on' : ''); });
  }
  const title = (s) => '<h2 class="wzr-title" id="wzrTitle">' + esc(T(s)) + '</h2>';
  const sub = (s, extra) => '<p class="wzr-sub">' + esc(T(s)) + (extra || '') + '</p>';
  const errBox = () => '<p class="wzr-err" role="alert" hidden></p>';
  const btn = (s, attr) => '<button type="button" class="wzr-btn" ' + (attr || 'data-go') + '><span>' + esc(T(s)) + '</span></button>';
  const emailField = (label) => '<label class="wzr-field" for="wzrEmail"><span class="wzr-fl">' + esc(T(label)) + '</span><span class="wzr-in">' + ICON.at
    + '<input id="wzrEmail" type="email" inputmode="email" autocomplete="email" autocapitalize="off" autocorrect="off" spellcheck="false" maxlength="190" placeholder="name@gmail.com" data-no-i18n></span></label>';
  /** The refusal, then (for a likely typo) the suggestion under it. */
  const emailErr = () => errBox() + '<div class="wzr-suggest" hidden></div>';
  const q = (s) => body.querySelector(s);
  function showErr(text) { const e = q('.wzr-err'); if (!e) return; e.textContent = T(text); e.hidden = !text; }
  function setBusy(b, on, label) {
    if (!b) return;
    b.disabled = !!on; b.classList.toggle('is-busy', !!on);
    if (label) b.querySelector('span').textContent = T(label);
  }
  /** "Did you mean x@gmail.com?" — tap it to use it, or keep your own spelling. */
  function suggestBox(input, suggestion, onKeep) {
    const box = q('.wzr-suggest'); if (!box) return;
    box.innerHTML = '<span>' + esc(T('Did you mean')) + '</span><button type="button" class="wzr-chipbtn main" data-use data-no-i18n>' + esc(suggestion) + '</button>'
      + '<button type="button" class="wzr-chipbtn" data-keep>' + esc(T('Keep mine')) + '</button>';
    box.hidden = false;
    box.querySelector('[data-use]').onclick = () => { input.value = suggestion; box.hidden = true; showErr(''); input.parentNode.classList.remove('bad'); input.focus(); };
    box.querySelector('[data-keep]').onclick = () => { box.hidden = true; onKeep(); };
  }

  /* -------------------------------------------------------- the journey */
  function open(opts) {
    const gateMode = !!(opts && opts.gate);
    show();
    steps(1);
    body.innerHTML = BRIDGE + '<div class="wzr-skel" aria-hidden="true"></div>';
    call('state', {}).then((r) => {
      st = Object.assign({ gate: gateMode }, r || {});
      if (st.step === 'code' && st.request) codeStep(); else emailStep();
    }).catch(() => { st = { gate: gateMode }; emailStep(); });
  }

  function emailStep() {
    stopTimers(); steps(1);
    const blocked = st.blocked ? '<div class="wzr-note" role="note">' + ICON.warn + '<span>' + esc(T(st.blocked_message || '')) + '</span></div>' : '';
    body.innerHTML = BRIDGE + title('Recover your old account')
      + sub(st.gate ? 'Enter the email your old account used for withdrawal receipts. We will send you a 6-digit code.'
                    : 'Lost your Telegram account? Enter the email your old account used for withdrawal receipts. We will send you a 6-digit code.')
      + blocked + emailField('Email of your old account') + emailErr() + btn('Send code')
      + '<p class="wzr-fine">' + esc(T(st.gate ? 'Your old account will open on this Telegram account.'
                                               : 'Your old account will open on this Telegram account. Points and cash on this account are added to it.')) + '</p>';
    const input = q('#wzrEmail'), go = q('[data-go]');
    if (st.last_email) input.value = st.last_email;
    if (st.blocked) { input.disabled = true; go.disabled = true; return; }
    const send = async (confirmed) => {
      showErr(''); input.parentNode.classList.remove('bad');
      const c = checkEmail(input.value);
      if (!c.ok && !(c.key === 'EMAIL_TYPO' && confirmed)) {
        input.parentNode.classList.add('bad'); showErr(MSG[c.key]); haptic('warning');
        if (c.key === 'EMAIL_TYPO') suggestBox(input, c.suggest, () => send(true));
        return;
      }
      const email = c.ok ? c.email : clean(input.value);
      setBusy(go, true, 'Sending code…');
      try {
        const r = await call('start', { email, confirmed: confirmed ? '1' : '' });
        if (r && r.send) kick();
        st = Object.assign(st, r, { last_email: email });
        haptic('success');
        codeStep();
      } catch (e) {
        const i = errInfo(e);
        setBusy(go, false, 'Send code');
        haptic('error');
        if (i.code === 'EMAIL_TYPO' && i.suggest) { input.parentNode.classList.add('bad'); showErr(i.message); suggestBox(input, i.suggest, () => send(true)); return; }
        if (i.code === 'EMAIL_INVALID' || i.code === 'EMAIL_REQUIRED') input.parentNode.classList.add('bad');
        showErr(i.message);
      }
    };
    go.onclick = () => send(false);
    input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); send(false); } });
    setTimeout(() => { try { input.focus({ preventScroll: true }); } catch (_) {} }, 260);
  }

  function codeStep() {
    stopTimers(); steps(2);
    body.innerHTML = badge('mail') + title('Check your email')
      + sub('We sent a 6-digit code to', ' <b data-no-i18n>' + esc(st.to || '') + '</b>')
      + '<label class="wzr-otp"><input id="wzrCode" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*" aria-label="' + esc(T('6-digit code')) + '">'
      + '<span class="wzr-cells" aria-hidden="true" data-no-i18n><i></i><i></i><i></i><i></i><i></i><i></i></span></label>'
      + errBox()
      + '<div class="wzr-meta"><span>' + esc(T('Expires in')) + ' <b data-no-i18n data-exp></b></span>'
      + '<button type="button" class="wzr-link" data-resend><span>' + esc(T('Send a new code')) + '</span> <b data-no-i18n data-rs></b></button></div>'
      + btn('Verify code') + '<button type="button" class="wzr-link center" data-back>' + esc(T('Use another email')) + '</button>';
    const input = q('#wzrCode'), wrap = q('.wzr-otp'), cells = [...body.querySelectorAll('.wzr-cells i')], go = q('[data-go]'), rs = q('[data-resend]');
    const paint = () => {
      const v = input.value.replace(/\D/g, '').slice(0, 6);
      if (v !== input.value) input.value = v;
      cells.forEach((c, i) => { c.textContent = v[i] || ''; c.classList.toggle('full', !!v[i]); c.classList.toggle('cur', i === Math.min(v.length, 5)); });
      go.disabled = v.length !== 6;
      return v;
    };
    const until = Date.now() + Math.max(0, Number(st.expires_in || 600)) * 1000;
    let resendAt = Date.now() + Math.max(0, Number(st.resend_in || 0)) * 1000;
    const tick = () => {
      const left = (until - Date.now()) / 1000, rl = Math.ceil((resendAt - Date.now()) / 1000);
      const ex = q('[data-exp]'); if (ex) ex.textContent = mmss(left);
      rs.disabled = rl > 0;
      q('[data-rs]').textContent = rl > 0 ? mmss(rl) : '';
      if (left <= 0) { showErr('This code has expired. Ask for a new one.'); go.disabled = true; }
    };
    tick(); timers.push(setInterval(tick, 500));
    const verify = async () => {
      const v = paint();
      if (v.length !== 6 || go.classList.contains('is-busy')) return;
      showErr(''); wrap.classList.remove('bad');
      setBusy(go, true, 'Checking…');
      try {
        const r = await call('verify', { request: String(st.request || ''), code: v });
        wrap.classList.add('ok'); haptic('success');
        await wait(380);
        pickStep(r);
      } catch (e) {
        const i = errInfo(e);
        setBusy(go, false, 'Verify code'); haptic('error');
        wrap.classList.remove('bad'); void wrap.offsetWidth; wrap.classList.add('bad');
        let m = i.message;
        if (i.code === 'RECOVERY_CODE_WRONG' && i.tries_left != null) m = T(i.message) + ' ' + T('Tries left:') + ' ' + i.tries_left;
        showErr(m);
        if (i.code === 'RECOVERY_CODE_WRONG') { input.value = ''; paint(); input.focus(); }
        if (i.code === 'RECOVERY_CODE_LOCKED' || i.code === 'RECOVERY_CODE_EXPIRED' || i.code === 'RECOVERY_NO_REQUEST') { go.disabled = true; resendAt = 0; }
      }
    };
    input.addEventListener('input', () => { wrap.classList.remove('bad'); showErr(''); if (paint().length === 6) verify(); });
    input.addEventListener('focus', () => wrap.classList.add('focus'));
    input.addEventListener('blur', () => wrap.classList.remove('focus'));
    go.onclick = verify;
    rs.onclick = async () => {
      if (rs.disabled || !st.last_email) { emailStep(); return; }
      rs.disabled = true;
      try {
        const r = await call('start', { email: st.last_email, confirmed: '1' });
        if (r && r.send) kick();
        st = Object.assign(st, r); codeStep(); haptic('light');
      } catch (e) { const i = errInfo(e); showErr(i.message); if (i.resend_in) resendAt = Date.now() + i.resend_in * 1000; }
    };
    q('[data-back]').onclick = () => { st.step = 'email'; emailStep(); };
    paint();
    setTimeout(() => { try { input.focus({ preventScroll: true }); } catch (_) {} }, 260);
  }

  function balances(list) {
    if (!list || !list.length) return '';
    return '<span class="wzr-bal">' + list.map((b) => '<span><b data-no-i18n>' + esc(b.text) + '</b><small>' + esc(T(b.label)) + '</small></span>').join('') + '</span>';
  }
  function card(a, checked, isStatic) {
    const initial = (String(a.name || '?').trim().charAt(0) || '?').toUpperCase();
    const meta = [a.since ? '<span>' + esc(T('Since')) + '</span> <span data-no-i18n>' + esc(a.since) + '</span>' : '',
                  a.username ? '<span data-no-i18n>@' + esc(a.username) + '</span>' : ''].filter(Boolean).join(' · ');
    return '<' + (isStatic ? 'div class="wzr-acct is-static"' : 'button type="button" class="wzr-acct" role="radio" aria-checked="' + (checked ? 'true' : 'false') + '" data-id="' + Number(a.id) + '"') + '>'
      + '<span class="wzr-av" data-no-i18n>' + esc(initial) + '</span><span class="wzr-acn"><b data-no-i18n>' + esc(a.name) + '</b><small>' + (meta || '&nbsp;') + '</small></span>'
      + balances(a.balances) + (isStatic ? '' : '<i class="wzr-tick" aria-hidden="true"></i>') + (isStatic ? '</div>' : '</button>');
  }
  function pickStep(r) {
    stopTimers(); steps(3);
    const accounts = (r && r.accounts) || [];
    const adds = (r && r.adds) || [];
    st.request = r.request; st.gate = !!r.gate;
    body.innerHTML = title(accounts.length > 1 ? 'Choose your account' : 'We found your account')
      + sub(st.gate ? 'It will open on this Telegram account.' : 'It will open on this Telegram account, together with what this account has.')
      + '<div class="wzr-cards" role="radiogroup">' + accounts.map((a, i) => card(a, i === 0, false)).join('') + '</div>'
      + (adds.length ? '<div class="wzr-adds"><span>' + esc(T('Added from this account')) + '</span><div class="wzr-chips">'
          + adds.map((b) => '<span class="wzr-chip"><b data-no-i18n>+' + esc(b.text) + '</b>' + esc(T(b.label)) + '</span>').join('') + '</div></div>' : '')
      + errBox() + btn('Restore my account')
      + '<p class="wzr-fine">' + esc(T(st.gate ? 'This cannot be undone.' : 'This cannot be undone. This account closes and your old account opens here.')) + '</p>';
    let chosen = accounts[0] ? Number(accounts[0].id) : 0;
    body.querySelectorAll('.wzr-acct[data-id]').forEach((b) => {
      b.onclick = () => {
        chosen = Number(b.dataset.id);
        body.querySelectorAll('.wzr-acct[data-id]').forEach((x) => x.setAttribute('aria-checked', x === b ? 'true' : 'false'));
        haptic('light');
      };
    });
    q('[data-go]').onclick = () => { if (chosen) mergeStep(chosen, accounts.find((a) => Number(a.id) === chosen)); };
  }

  async function mergeStep(id, acct) {
    busy = true; xBtn.hidden = true; steps(3, true);
    const lines = ['Checking your code', 'Moving your points and cash', 'Securing your account', 'Restarting the app'];
    body.innerHTML = '<div class="wzr-fuse" aria-hidden="true"><svg viewBox="0 0 150 150"><circle class="bg" cx="75" cy="75" r="70"/><circle class="fg" cx="75" cy="75" r="70"/></svg>'
      + '<i class="a"></i><i class="b"></i><span class="ok"></span></div>' + title('Restoring your account')
      + '<ul class="wzr-ticks">' + lines.map((l) => '<li>' + esc(T(l)) + '</li>').join('') + '</ul>' + errBox();
    const lis = [...body.querySelectorAll('.wzr-ticks li')], ring = q('.fg'), fuse = q('.wzr-fuse');
    const mark = (n) => { lis.forEach((li, i) => { li.className = i < n ? 'done' : (i === n ? 'now' : ''); }); ring.style.strokeDashoffset = String(440 - 440 * Math.min(1, n / lines.length)); };
    mark(0);
    const started = Date.now();
    let step = 0;
    const anim = setInterval(() => { if (step < 2) mark(++step); }, 700);
    timers.push(anim);
    try {
      const r = await call('merge', { request: String(st.request || ''), account: String(id) });
      if (r && r.send) kick();
      const left = 2100 - (Date.now() - started); if (left > 0) await wait(left);
      clearInterval(anim); mark(3); fuse.classList.add('done'); haptic('success');
      try {
        sessionStorage.setItem('wzr_done', JSON.stringify({ app: S.app, at: Date.now(), name: (r.restored && r.restored.name) || (acct && acct.name) || '',
          since: (r.restored && r.restored.since) || '', balances: (r.restored && r.restored.balances) || [], moved: r.moved || [] }));
      } catch (_) {}
      await wait(900);
      mark(4);
      await wait(350);
      if (typeof S.restart === 'function') S.restart(); else location.reload();
    } catch (e) {
      clearInterval(anim);
      busy = false; xBtn.hidden = false; haptic('error');
      const i = errInfo(e);
      steps(3);
      body.innerHTML = badge('warn') + title('We could not restore it') + '<p class="wzr-sub">' + esc(T(i.message)) + '</p>'
        + btn('Try again') + '<button type="button" class="wzr-link center" data-back>' + esc(T('Start again')) + '</button>';
      q('[data-go]').onclick = () => mergeStep(id, acct);
      q('[data-back]').onclick = () => { st.step = 'email'; emailStep(); };
    }
  }

  /** After the restart: what came back. */
  function welcome() {
    let d = null;
    try { d = JSON.parse(sessionStorage.getItem('wzr_done') || 'null'); sessionStorage.removeItem('wzr_done'); } catch (_) {}
    if (!d || d.app !== S.app || Date.now() - Number(d.at || 0) > 15 * 60 * 1000) return false;
    show(); steps(3, true);
    const moved = d.moved || [];
    body.innerHTML = '<div class="wzr-burst" aria-hidden="true"><i></i></div>' + title('Welcome back')
      + sub('Your old account is restored on this Telegram account.')
      + '<div class="wzr-cards">' + card({ name: d.name, since: d.since, balances: d.balances }, true, true) + '</div>'
      + (moved.length ? '<div class="wzr-adds"><span>' + esc(T('Added from your new account')) + '</span><div class="wzr-chips">'
          + moved.map((b) => '<span class="wzr-chip"><b data-no-i18n>+' + esc(b.text) + '</b>' + esc(T(b.label)) + '</span>').join('') + '</div></div>' : '')
      + btn('Continue');
    q('[data-go]').onclick = () => close(true);
    haptic('success');
    return true;
  }

  /** Learnify: this phone already has an account, so a new Telegram account cannot make one. */
  function gate(message) {
    show(); steps(1, true);
    body.innerHTML = '<div class="wzr-gate-ic" aria-hidden="true">' + ICON.phone + '</div>' + title('This phone already has an account')
      + '<p class="wzr-sub">' + esc(T(message || 'Only one account is allowed per device.')) + '</p>'
      + '<div class="wzr-note info" role="note">' + ICON.mail + '<span>' + esc(T('Lost your old Telegram account? Recover it with the email you used for withdrawal receipts.')) + '</span></div>'
      + btn('Recover my old account') + '<button type="button" class="wzr-link center" data-later>' + esc(T('Not now')) + '</button>';
    q('[data-go]').onclick = () => open({ gate: true });
    q('[data-later]').onclick = () => close(false);
  }

  /** A cash-out needs an email: ask, save it on the account, resolve true (the app sends the same request again). */
  function askEmail(opts) {
    return new Promise((resolve) => {
      if (pendingAsk) { const r = pendingAsk; pendingAsk = null; r(false); }
      show(); steps(1, true); stopTimers(); busy = false; xBtn.hidden = false;
      pendingAsk = resolve;
      body.innerHTML = badge('receipt') + title('Where should we send your receipt?')
        + sub('We email a receipt for every withdrawal. The same email lets you recover your account if you ever lose your Telegram.')
        + emailField('Your email') + emailErr() + btn('Save and continue')
        + '<button type="button" class="wzr-link center" data-later>' + esc(T('Not now')) + '</button>';
      const input = q('#wzrEmail'), go = q('[data-go]');
      if (opts && opts.email) input.value = String(opts.email);
      const save = async (confirmed) => {
        showErr(''); input.parentNode.classList.remove('bad');
        const c = checkEmail(input.value);
        if (!c.ok && !(c.key === 'EMAIL_TYPO' && confirmed)) {
          input.parentNode.classList.add('bad'); showErr(MSG[c.key]); haptic('warning');
          if (c.key === 'EMAIL_TYPO') suggestBox(input, c.suggest, () => save(true));
          return;
        }
        setBusy(go, true, 'Saving…');
        try {
          await call('email', { email: c.ok ? c.email : clean(input.value), confirmed: confirmed ? '1' : '' });
          haptic('success');
          close(true);
        } catch (e) {
          const i = errInfo(e);
          setBusy(go, false, 'Save and continue'); haptic('error');
          input.parentNode.classList.add('bad');
          if (i.code === 'EMAIL_TYPO' && i.suggest) { showErr(i.message); suggestBox(input, i.suggest, () => save(true)); return; }
          showErr(i.message);
        }
      };
      go.onclick = () => save(false);
      input.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); save(false); } });
      q('[data-later]').onclick = () => close(false);
      setTimeout(() => { try { input.focus({ preventScroll: true }); } catch (_) {} }, 260);
    });
  }

  /** "Receipt sent to ju•••@gmail.com", and ask the server to send it now. */
  let toastTimer = 0;
  function receipt(info) {
    if (!info || !info.to) return;
    kick();
    const host = document.querySelector('dialog[open]') || document.body;
    let t = document.querySelector('.wzr-toast');
    if (!t) { t = document.createElement('div'); t.className = 'wzr-toast'; t.setAttribute('role', 'status'); }
    if (t.parentNode !== host) host.appendChild(t);
    t.innerHTML = ICON.check + '<span>' + esc(T('Receipt sent to')) + ' <b data-no-i18n>' + esc(info.to) + '</b></span>';
    clearTimeout(toastTimer);
    requestAnimationFrame(() => t.classList.add('in'));
    toastTimer = setTimeout(() => t.classList.remove('in'), 3800);
  }

  function init(opts) {
    Object.assign(S, opts || {});
    if (!S.name) S.name = S.app;
    // A restart after a restore shows what came back, once the app has drawn its first screen.
    try { if (sessionStorage.getItem('wzr_done')) setTimeout(welcome, 1200); } catch (_) {}
  }

  window.WaizRecovery = Object.freeze({ init, open, gate, askEmail, receipt, kick, welcome, checkEmail });
})();

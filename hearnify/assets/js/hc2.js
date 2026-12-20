/* Hearnify — Hearn Cash, "inside the music" (owner, 2026-11-19 / 2026-11-20).
   1,000 Hearn Cash = $1 = ₱60. Hearn Cash RUNS: a record spins and the counter climbs while a run plays.
   3 ads + 3 bonus task ads (one minute apart) start a 10-minute run, 5 a day; a Pulse round gives "+1 min" to claim on the
   player's record; all weekly tasks give 500 Hearn Cash + a ×2 boost for 3 days; 5 streak = 100 Hearn Cash; inviting 5 / 10 / 20 friends
   today gives +10 min each (the 20th at ×2); the ×5 boost is bought with GCash (or earned with ads + tasks when the admin
   switches it) and is hidden when off. Withdraw from ₱30 / $0.50 at once.
   Every number comes from the server (api/hearn-run.php); the client only counts the seconds of a run it was told about.
   Panels open in the app's own modal (window.HearnifyApp.openModal), so Back walks them one level at a time. */
(() => {
  'use strict';
  const H = window.HearnifyApp;
  if (!H) return;
  const TYPES = ['hearn-cash', 'hc-run', 'hc-withdraw', 'hc-boost', 'hc-invite', 'hc-streak', 'hc-info', 'hc-history'];
  const S = { st: null, t0: 0, token: 0, raf: 0, pick: 0, method: '', seg: 'runs', qr: null, proof: '', name: '', acc: '' };
  const BOOT = window.HEARNIFY_BOOT || {};
  const ROOT = String(BOOT.base || '').replace(/\/hearnify$/, '');
  const MARK = { GCash: 'gcash.webp', Maya: 'maya.webp', PayPal: 'paypal.webp', TON: 'ton.svg' };
  const esc = (v) => H.safeText(v == null ? '' : String(v));
  // Owner, 2026-11-26: big requests take longer. Shown when ₱120 / $2 or more is picked (and always in the info view).
  const SLOW = 'Requests of $2 (₱120) or more take longer to process — bigger payouts are checked carefully first.';
  const slowRule = (php) => (Number(php) >= 120 ? '<p class="hc2-rule">' + esc(SLOW) + '</p>' : '');
  const fmt = (n, d = 2) => Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: d });
  const mmss = (s) => { s = Math.max(0, Math.round(s)); const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), x = s % 60; return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0'); };
  const span = (s) => { s = Math.max(0, Math.round(s)); const d = Math.floor(s / 86400), h = Math.floor((s % 86400) / 3600), m = Math.floor((s % 3600) / 60); return d ? d + 'd ' + h + 'h' : h ? h + 'h ' + m + 'm' : m + 'm'; };
  const when = (s) => { const d = new Date(String(s || '').replace(' ', 'T')); return isNaN(d) ? '' : d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) + ' · ' + d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }); };
  const ic = (name) => 'images/icons/' + name;
  const hcMark = () => '<img class="hc2-unit-ico" src="' + ic('hearncash.webp') + '" alt="Hearn Cash">';
  const hcAmount = (n) => '<span class="hc2-amount">' + fmt(n, 0) + hcMark() + '</span>';
  /* Running minutes read "+10 min" followed by the Hearn Cash mark, everywhere (owner, 2026-11-20). */
  const minHtml = (n) => '<span class="hc-min"><b>+' + Number(n || 0).toLocaleString() + ' min</b><img class="ui-icon" src="' + ic('hearncash.webp') + '" alt="Hearn Cash"></span>';
  const SVG = {
    play: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5.5v13l10.5-6.5z"/></svg>',
    wallet: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h14a2 2 0 0 1 2 2v9H4a2 2 0 0 1-2-2V7a3 3 0 0 1 3-3h11"/><path d="M15 12h5v4h-5a2 2 0 0 1 0-4Z"/></svg>',
    bolt: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2 4 14h7l-1 8 9-12h-7z"/></svg>',
    info: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/></svg>',
    clock: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    friends: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><circle cx="17" cy="9" r="2.8"/><path d="M2.5 20c.7-4.5 12-4.5 13 0M15 14.5c3.3-.6 6 .9 6.5 4.5"/></svg>',
    flame: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3c2 3.5 6 5.8 6 10.5A6 6 0 0 1 6 13.5c0-2.4 1.2-4 2.6-5.3.3 1.7 1.1 2.9 2.4 3.6C10.6 8.6 11 5.6 12 3z"/></svg>',
    arm: '<svg viewBox="0 0 46 70" aria-hidden="true"><circle cx="36" cy="7" r="4.5"/><path d="M36 7 31 50 19 62"/><path d="M15 59l7 6"/></svg>',
  };
  const get = () => H.api('hearn-run');
  const post = (body) => H.api('hearn-run', { method: 'POST', body });
  const toastErr = (e) => H.toast((e && e.message) || 'That did not work. Please try again.', 'error');
  const age = () => (performance.now() - S.t0) / 1000;

  window.HearnRun = Object.freeze({
    handles: (type) => TYPES.includes(type),
    render: (type, ctx) => render(type, ctx),
    onBootstrap: (data) => { try { paintPlayer(data); } catch (_) {} },
  });

  // ------------------------------------------------------------------ dispatch
  function render(type, { title, eyebrow, body }) {
    stopTick();
    const token = ++S.token;
    body.dataset.hc2 = String(token);
    const live = () => body.isConnected && body.dataset.hc2 === String(token);
    const titles = { 'hearn-cash': ['Hearn Cash', 'RUNNING HEARN CASH'], 'hc-run': ['Start a run', 'HEARN CASH'], 'hc-withdraw': ['Withdraw', 'HEARN CASH'],
      'hc-boost': ['Boost', 'HEARN CASH'], 'hc-invite': ['Invite friends', 'HEARN CASH'], 'hc-streak': ['Streak to Hearn Cash', 'HEARN CASH'],
      'hc-info': ['How it works', 'HEARN CASH'], 'hc-history': ['History', 'HEARN CASH'] };
    const [t, e] = titles[type] || titles['hearn-cash'];
    title.textContent = t; eyebrow.textContent = e;
    if (!S.st) body.innerHTML = '<div class="hc2"><div class="hc2-empty">Loading…</div></div>';
    else paintType(type, body);
    get().then(async (st) => {
      if (!live()) return;
      setState(st);
      if (type === 'hc-run' && !st.session.open && st.session.left > 0 && st.session.wait <= 0) {
        try { setState(await post({ operation: 'open', kind: 'run' })); } catch (err) { toastErr(err); }
      }
      const bt = st.boost && st.boost.task;
      if (type === 'hc-boost' && st.boost.on && st.boost.mode === 'task' && bt && !bt.open && bt.left > 0 && !(st.boost.active && st.boost.active.active)) {
        try { setState(await post({ operation: 'open', kind: 'boost' })); } catch (_) {}
      }
      if (type === 'hc-boost' && st.boost.qr && S.qr === null) {
        try { S.qr = (await H.api('hearn-run', { query: '?op=qr' })).qr || ''; } catch (_) { S.qr = ''; }
      }
      if (!live()) return;
      if (st.notice) H.toast('Your converted points are on hold. Release some of them with each daily mission or verified ad.', 'success');
      // Back from the bonus tasks: a run (or task boost) whose ads and tasks are all done starts here.
      if (type === 'hc-run' || (type === 'hc-boost' && S.st.boost.mode === 'task')) { afterStep(body, type === 'hc-boost' ? 'boost' : 'run', null); return; }
      paintType(type, body);
    }).catch((err) => { if (live()) body.innerHTML = '<div class="hc2"><div class="hc2-empty">' + esc(err.message || 'Could not load Hearn Cash.') + '</div></div>'; });
  }
  function setState(st) {
    if (!st || st.balance === undefined) return;
    S.st = st; S.t0 = performance.now();
    if (H.data && H.data.hc2) { H.data.hc2.grants = st.grants; H.data.hc2.running = st.running; }
  }
  function paintType(type, body) {
    stopTick();
    if (type === 'hc-run') return paintRun(body);
    if (type === 'hc-withdraw') return paintWithdraw(body);
    if (type === 'hc-boost') return paintBoost(body);
    if (type === 'hc-invite') return paintInvite(body);
    if (type === 'hc-streak') return paintStreak(body);
    if (type === 'hc-info') return paintInfo(body);
    if (type === 'hc-history') return paintHistory(body);
    return paintMain(body);
  }
  const open = (type) => H.openModal(type);
  const wire = (body) => body.querySelectorAll('[data-hc2-open]').forEach((b) => b.addEventListener('click', () => { if (!b.disabled) open(b.dataset.hc2Open); }));

  // ------------------------------------------------------------------ main
  function paintMain(body) {
    const st = S.st;
    const run = st.running, live = Boolean(run);
    const boost = st.boost || {};
    const act = boost.active && boost.active.active ? boost.active : null;
    const bars = Array.from({ length: 24 }, (_, i) => '<i style="--d:' + (0.6 + (i * 37 % 7) / 10) + 's;--o:-' + ((i * 53 % 9) / 10) + 's;--h1:' + (40 + i * 29 % 55) + '%;--h2:' + (25 + i * 17 % 45) + '%;--h3:' + (55 + i * 13 % 45) + '%"></i>').join('');
    const se = st.session || {};
    let start;
    if (se.open) start = SVG.play + '<span>Continue run<small> · ' + (se.open.ads + se.open.tasks) + '/' + (se.need_ads + se.need_tasks) + ' done</small></span>';
    else if (se.left <= 0) start = '<span>All ' + se.max + ' runs done today</span>';
    else if (se.wait > 0) start = SVG.clock + '<span>Next run in <b data-hc2-wait>' + mmss(se.wait) + '</b></span>';
    else start = SVG.play + '<span>Start a run<small> · ' + se.left + ' of ' + se.max + ' left today</small></span>';
    const startOff = !se.open && (se.left <= 0 || se.wait > 0);
    const g = st.grants || { minutes: 0 };
    const claim = g.minutes > 0 ? '<button class="hc2-claim" type="button" data-hc2-claim><img src="' + ic('hearncash.webp') + '" alt=""><span><b>+' + g.minutes + ' min ready</b>' +
      '<small>' + grantText(g.sources || {}) + '</small></span><em>Claim</em></button>' : '';
    const first = (st.options || [])[0];
    const iv = st.invites || {}, sk = st.streak || {};
    const tiles = [
      '<button class="hc2-tile" type="button" data-hc2-open="hc-withdraw"><span class="hc2-ti">' + SVG.wallet + '</span><span><b>Withdraw</b><small>' + esc(!st.open ? 'Opens soon' : st.withdrawn_today ? 'Again tomorrow' : 'From ' + (first ? first.label : '')) + '</small></span></button>',
      boost.on ? '<button class="hc2-tile ' + (act ? 'live' : 'gold') + '" type="button" data-hc2-open="hc-boost"><span class="hc2-ti">' + SVG.bolt + '</span><span><b>Boost ×' + fmt(boost.mult, 1) + '</b><small>' +
        esc(act ? span(act.left) + ' left' : boost.order && boost.order.status === 'pending' ? 'Payment in review' : boost.mode === 'pay' ? boost.price + ' · ' + boost.days + ' days' : 'Ads + tasks') + '</small></span></button>' : '',
      iv.on ? '<button class="hc2-tile' + (iv.ready ? ' ready' : '') + '" type="button" data-hc2-open="hc-invite"><span class="hc2-ti">' + SVG.friends + '</span><span><b>Invite</b><small>' +
        esc(iv.ready ? 'Claim minutes' : iv.next ? fmt(iv.today, 0) + '/' + iv.next.count + ' today' : 'All done today') + '</small></span></button>' : '',
      '<button class="hc2-tile' + (sk.available ? ' ready' : '') + '" type="button" data-hc2-open="hc-streak"><span class="hc2-ti">' + SVG.flame + '</span><span><b>Streak · ' + fmt(sk.balance, 0) + '</b><small>' + fmt(sk.cost, 0) + ' = ' + hcAmount(sk.hc) + '</small></span></button>',
    ].filter(Boolean);
    body.innerHTML = '<div class="hc2">' +
      '<section class="hc2-stage" aria-label="Hearn Cash player">' +
        '<div class="hc2-top"><div class="hc2-deck"><div class="hc2-disc' + (live ? ' is-on' : '') + '"><div class="hc2-label"><img src="' + ic('hearncash.webp') + '" alt=""></div></div><div class="hc2-arm' + (live ? ' is-on' : '') + '">' + SVG.arm + '</div></div>' +
          '<div class="hc2-read"><span class="hc2-k">Hearn Cash</span><div class="hc2-bal"><span data-hc2-bal>' + fmt(st.balance) + '</span>' + hcMark() + '</div>' +
            '<span class="hc2-money" data-hc2-money>≈ ' + esc(st.money.label) + '</span>' +
            '<span><span class="hc2-state' + (live ? ' on' : '') + '"><i></i><span data-hc2-status>' + (live ? 'Running · ' + mmss(run.left) : st.queued.minutes ? 'Queued ' + st.queued.minutes + ' min' : 'Paused') + '</span></span>' +
            (live && run.mult > 1 ? '<span class="hc2-boostb">×' + fmt(run.mult, 1) + '</span>' : '') + '</span></div>' +
          '<div class="hc2-acts"><button class="hc2-ib" type="button" data-hc2-open="hc-history" aria-label="History">' + SVG.clock + '</button><button class="hc2-ib" type="button" data-hc2-open="hc-info" aria-label="How it works">' + SVG.info + '</button></div></div>' +
        '<div class="hc2-eq' + (live ? ' is-on' : '') + '" aria-hidden="true">' + bars + '</div>' +
        '<div class="hc2-track"><div class="hc2-bar" role="progressbar" aria-label="Run progress"><b data-hc2-bar></b></div>' +
          '<div class="hc2-times"><span data-hc2-el>' + (live ? mmss(run.elapsed) : '0:00') + '</span><em>' + 'up to ' + fmt(st.rate.max) + ' ' + hcMark() + '/min' + '</em>' +
          '<span>' + (live ? mmss(run.minutes * 60) : (se.minutes || 10) + ':00') + '</span></div></div>' +
      '</section>' + claim +
      '<button class="hc2-start" type="button" data-hc2-open="hc-run"' + (startOff ? ' disabled' : '') + '>' + start + '</button>' +
      '<div class="hc2-tiles' + (tiles.length === 3 ? ' three' : '') + '">' + tiles.join('') + '</div></div>';
    wire(body);
    const c = body.querySelector('[data-hc2-claim]');
    if (c) c.addEventListener('click', () => claimGrants(c));
    startTick(body);
  }
  function grantText(src) {
    const names = { pulse: 'Pulse', gift: 'Gift', invite: 'Invites', other: 'Rewards', session: 'Run' };
    return Object.keys(src).map((k) => esc(names[k] || 'Reward') + ' ' + minHtml(src[k])).join(' · ') || 'Hearn Cash running time';
  }
  async function claimGrants(btn) {
    if (btn) btn.disabled = true;
    try {
      const r = await post({ operation: 'claim' });
      setState(r.state);
      H.haptic('success');
      H.toast('+' + r.claimed_minutes + ' min of Hearn Cash running', 'success');
      flyer(btn, minHtml(r.claimed_minutes));
      const body = document.getElementById('sheetBody');
      if (body && body.dataset.hc2) paintMain(body);
      paintPlayer(H.data);
    } catch (e) { toastErr(e); if (btn) btn.disabled = false; }
  }
  function flyer(from, text) {
    if (!from || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const r = from.getBoundingClientRect(), f = document.createElement('div');
    f.className = 'hc2-flyer'; f.innerHTML = text; f.style.left = (r.left + r.width / 2 - 30) + 'px'; f.style.top = r.top + 'px';
    document.body.appendChild(f); setTimeout(() => f.remove(), 1000);
  }

  // the live counter: one animation frame loop while the main panel is on screen
  function startTick(body) {
    const st = S.st, token = body.dataset.hc2;
    const moneyEl = body.querySelector('[data-hc2-money]'), cur = (st.money && st.money.currency) || 'PHP';
    const moneyOf = (hc) => cur === 'PHP' ? '≈ ₱' + (hc * 0.06).toFixed(2) : cur === 'USD' ? '≈ $' + (hc / 1000).toFixed(3) : null;
    const balEl = body.querySelector('[data-hc2-bal]'), barEl = body.querySelector('[data-hc2-bar]'), elEl = body.querySelector('[data-hc2-el]'),
      statusEl = body.querySelector('[data-hc2-status]'), waitEl = body.querySelector('[data-hc2-wait]');
    let refetching = false, lastText = '';
    const frame = () => {
      const layer = document.getElementById('modalLayer');
      if (!body.isConnected || body.dataset.hc2 !== token || (layer && !layer.classList.contains('open'))) { stopTick(); return; }
      const dt = age();
      const run = st.running;
      if (run) {
        const el = Math.min(run.minutes * 60, run.elapsed + dt);
        const acc = Math.min(run.hc, run.accrued + run.per_sec * dt);
        const txt = fmt(st.balance + acc, 4);
        if (txt !== lastText && balEl) { balEl.textContent = fmt(st.balance + acc, 3); lastText = txt; const mt = moneyOf(st.balance + acc); if (mt && moneyEl) moneyEl.textContent = mt; }
        if (barEl) barEl.style.width = (el / (run.minutes * 60) * 100).toFixed(2) + '%';
        if (elEl) elEl.textContent = mmss(el);
        if (statusEl) statusEl.textContent = 'Running · ' + mmss(run.minutes * 60 - el);
        if (run.left - dt <= 0 && !refetching) { refetching = true; get().then((s) => { if (body.dataset.hc2 === token) { setState(s); paintMain(body); H.refresh && H.refresh(); } }).catch(() => {}); return; }
      }
      if (waitEl) {
        const w = st.session.wait - dt;
        waitEl.textContent = mmss(w);
        if (w <= 0 && !refetching) { refetching = true; get().then((s) => { if (body.dataset.hc2 === token) { setState(s); paintMain(body); } }).catch(() => {}); return; }
      }
      S.raf = requestAnimationFrame(frame);
    };
    S.raf = requestAnimationFrame(frame);
  }
  function stopTick() { if (S.raf) cancelAnimationFrame(S.raf); S.raf = 0; clearInterval(S.stepTimer); S.stepTimer = 0; }

  // ------------------------------------------------------------------ start a run (and the task boost)
  function stepsHtml(info, kind) {
    const dots = (have, need) => '<span class="hc2-dots" aria-hidden="true">' + Array.from({ length: need }, (_, i) => '<i class="' + (i < have ? 'on' : '') + '"></i>').join('') + '</span>';
    const o = info.open || { ads: 0, tasks: 0, ad_wait: 0, task_wait: 0 };
    const adsDone = o.ads >= info.need_ads, tasksDone = o.tasks >= info.need_tasks;
    const adWait = Math.max(0, (o.ad_wait || 0) - age()), taskWait = Math.max(0, (o.task_wait || 0) - age());
    const taskCards = window.WAIZ_RICHADS_CONFIG?.adsgramTasks === true
      ? '<section class="waiz-bonus-task waiz-bonus-adsgram" data-hf-adsgram-task-list><strong>AdsGram sponsor tasks</strong>' +
        '<div data-hf-adsgram-task="task-59764" data-hf-adsgram-scope="hc_' + kind + '"><img class="hf-adsgram-logo" src="../images/adsgram.svg" alt="AdsGram" width="28" height="28"><span>Sponsor task</span><button type="button" data-hf-adsgram-start>Open Task</button><div data-hf-adsgram-slot></div><small data-hf-adsgram-status role="status"></small></div></section>'
      : '<p class="hc2-taskhost">AdsGram sponsor tasks are unavailable right now. Try again later.</p>';
    return '<div class="hc2-steps">' +
      (info.need_ads > 0 ? '<div class="hc2-step' + (adsDone ? ' done' : '') + '"><img src="' + ic('beat.webp') + '" alt=""><span><b>Watch ads · ' + Math.min(o.ads, info.need_ads) + '/' + info.need_ads + '</b>' + dots(o.ads, info.need_ads) + '</span>' +
        '<button class="hc2-go' + (adsDone ? ' is-done' : '') + '" type="button" data-hc2-ad="' + kind + '" data-wait="' + Math.ceil(adWait) + '"' + (adsDone || !info.open || adWait > 0 ? ' disabled' : '') + '>' + (adsDone ? 'Done ✓' : adWait > 0 ? 'Next ' + mmss(adWait) : 'Watch ad') + '</button></div>' : '') +
      (info.need_tasks > 0 ? '<div class="hc2-step' + (tasksDone ? ' done' : '') + '"><img src="' + ic('gift.webp') + '" alt=""><span><b>Bonus tasks · ' + Math.min(o.tasks, info.need_tasks) + '/' + info.need_tasks + '</b>' + dots(o.tasks, info.need_tasks) + '</span>' +
        '<button class="hc2-go' + (tasksDone ? ' is-done' : ' alt') + '" type="button" data-hc2-tasks data-wait="' + Math.ceil(taskWait) + '"' + (tasksDone || !info.open ? ' disabled' : '') + '>' + (tasksDone ? 'Done ✓' : taskWait > 0 ? 'Next ' + mmss(taskWait) : 'More tasks') + '</button></div>' : '') +
      '</div>' + (info.open && !tasksDone && info.need_tasks > 0 ? taskCards : '');
  }
  function paintRun(body) {
    const st = S.st, se = st.session;
    if (S.justStarted) {
      const r = S.justStarted; S.justStarted = null;
      body.innerHTML = '<div class="hc2"><div class="hc2-done"><div class="hc2-disc is-on"><div class="hc2-label"><img src="' + ic('hearncash.webp') + '" alt=""></div></div>' +
        '<h3>Hearn Cash is running</h3><p>' + r.minutes + ' minutes' + (r.mult > 1 ? ' with your ×' + fmt(r.mult, 1) + ' boost' : '') + ' — up to ' + fmt((S.st && S.st.rate ? S.st.rate.max : 0) * r.minutes * Math.max(1, r.mult || 1)) + ' ' + hcMark() + '.<br>Keep listening while it plays.</p>' +
        '<button class="hc2-big" type="button" data-hc2-back>Back to Hearn Cash</button></div></div>';
      body.querySelector('[data-hc2-back]').addEventListener('click', () => H.openModal('hearn-cash', { back: true }));
      return;
    }
    let html = '<div class="hc2"><div class="hc2-head"><b>Run ' + Math.min(se.used + 1, se.max) + ' of ' + se.max + ' today</b><small>Watch ' + se.need_ads + ' ads and finish ' + se.need_tasks + ' bonus tasks, one at a time: Hearn Cash then runs for ' + se.minutes + ' minutes by itself.</small></div>';
    if (!se.open && se.left <= 0) html += '<div class="hc2-badge wait"><span><b>All runs done today</b>New runs open tomorrow. Pulse and invites still add minutes.</span></div>';
    else if (!se.open && se.wait > 0) html += '<div class="hc2-badge wait"><span><b>Next run in ' + mmss(se.wait) + '</b>Your next run opens when the cooldown ends.</span></div>';
    html += stepsHtml(se, 'run') + '<p class="hc2-msg" role="alert" data-hc2-msg></p></div>';
    body.innerHTML = html;
    wireSteps(body, 'run');
  }
  function wireSteps(body, kind) {
    const msg = body.querySelector('[data-hc2-msg]');
    const ad = body.querySelector('[data-hc2-ad]');
    if (ad) ad.addEventListener('click', async () => {
      if (ad.disabled) return;
      if (!window.HearnifyAds || !window.HearnifyAds.enabled) { H.toast('Reward ads are not available right now.', 'error'); return; }
      ad.disabled = true; ad.textContent = 'Loading ad…';
      try {
        const r = await window.HearnifyAds.earn('hearn-run', { operation: 'ad', kind, placement: kind === 'boost' ? 'hc_boost' : 'hc_run' });
        if (r && (r.ads_exhausted || r.ads_cooldown)) throw new Error(r.msg || 'No reward ads right now. Try again soon.');
        const st = r && r.state ? r.state : r;
        if (st && st.session) setState(st);
        afterStep(body, kind, r);
      } catch (e) { if (msg) msg.textContent = e.message || 'The ad did not finish.'; ad.disabled = false; ad.textContent = 'Watch ad'; }
    });
    const tasks = body.querySelector('[data-hc2-tasks]');
    if (tasks) tasks.addEventListener('click', () => { if (!tasks.disabled) H.openModal('bonus-task', { taskScope: kind === 'boost' ? 'hc_boost' : 'hc_run' }); });
    // One-minute gaps between steps: count down on the buttons, re-read the state when one ends.
    clearInterval(S.stepTimer);
    S.stepTimer = setInterval(() => {
      if (!body.isConnected || !body.dataset.hc2) { clearInterval(S.stepTimer); return; }
      let ended = false;
      body.querySelectorAll('.hc2-go[data-wait]').forEach((b) => {
        const left = Math.max(0, Number(b.dataset.wait) - 1);
        if (Number(b.dataset.wait) > 0 && left === 0) ended = true;
        b.dataset.wait = String(left);
        if (left > 0) b.textContent = 'Next ' + mmss(left);
      });
      if (ended) get().then((s) => { setState(s); afterStep(body, kind, null); }).catch(() => {});
    }, 1000);
  }
  async function afterStep(body, kind, r) {
    if (r && r.started === 'run' && r.run) { S.justStarted = r.run; H.haptic('success'); return paintRun(body); }
    if (r && r.started === 'boost') { H.haptic('success'); H.toast('Boost ×' + fmt(S.st.boost.mult, 1) + ' is on!', 'success'); return paintBoost(body); }
    const info = kind === 'boost' ? (S.st.boost.task || {}) : S.st.session;
    if (info.open && info.open.ads >= info.need_ads && info.open.tasks >= info.need_tasks) {
      try { const g = await post({ operation: 'go', kind }); setState(g.state); return afterStep(body, kind, g); } catch (e) { toastErr(e); }
    }
    kind === 'boost' ? paintBoost(body) : paintRun(body);
  }
  // A bonus task finished inside the panel: re-read and start the run if everything is done.
  document.addEventListener('waiz:bonus-complete', () => {
    const body = document.getElementById('sheetBody');
    if (!body || !body.dataset.hc2 || !S.st) return;
    if (!body.querySelector('[data-hc2-tasks],[data-hc2-ad]')) return;
    setTimeout(() => get().then((st) => { setState(st); afterStep(body, body.querySelector('[data-hc2-ad="boost"]') ? 'boost' : 'run', null); }).catch(() => {}), 600);
  });

  // ------------------------------------------------------------------ withdraw
  function paintWithdraw(body) {
    const st = S.st;
    const opts = st.options || [];
    if (!opts.some((o) => o.php === S.pick)) { const best = opts.filter((o) => o.affordable).pop(); S.pick = best ? best.php : (opts[0] || {}).php || 0; }
    const pick = opts.find((o) => o.php === S.pick) || null;
    const methods = st.currency === 'PHP' ? ['GCash', 'Maya', 'PayPal', 'TON'] : ['PayPal', 'TON'];
    if (!methods.includes(S.method)) S.method = methods[0];
    const fee = pick && pick.fees ? pick.fees[S.method] : null;
    const block = !st.open ? '<div class="hc2-badge wait"><span><b>Withdrawals open soon</b>Keep earning — your Hearn Cash is safe.</span></div>'
      : st.withdrawn_today ? '<div class="hc2-badge wait"><span><b>You withdrew today</b>One withdrawal a day — the next one opens tomorrow.</span></div>' : '';
    const ph = { GCash: '11-digit GCash number', Maya: '11-digit Maya number', PayPal: 'PayPal email', TON: 'USDT on TON wallet address (UQ… or EQ…)' }[S.method];
    const can = st.open && !st.withdrawn_today && pick && pick.affordable;
    body.innerHTML = '<div class="hc2">' + block +
      '<div class="hc2-sum"><span>You get<b>' + esc(fee ? fee.net_label : pick ? pick.label : '') + '</b></span><em>' + (pick ? hcAmount(pick.hc) : '') + '<br>' + (fee && fee.fee > 0 ? 'fee ' + esc(fee.fee_label) : 'No fee') + '</em></div>' +
      '<div class="hc2-amts" role="radiogroup" aria-label="Amount">' + opts.map((o) => '<button class="hc2-amt" type="button" role="radio" aria-checked="' + (o.php === S.pick) + '" data-hc2-amt="' + o.php + '"' + (o.affordable ? '' : ' disabled') + '>' +
        '<b>' + esc(o.label) + '</b><small>' + (o.affordable ? hcAmount(o.hc) : 'need ' + fmt(o.short, 0)) + '</small></button>').join('') + '</div>' +
      '<div class="hc2-meths" role="radiogroup" aria-label="Send to">' + methods.map((m) => '<button class="hc2-meth" type="button" role="radio" aria-checked="' + (m === S.method) + '" data-hc2-meth="' + m + '"><img src="' + ROOT + '/images/wallet-methods/' + MARK[m] + '" alt="">' + (m === 'TON' ? 'USDT on TON' : m) + '</button>').join('') + '</div>' +
      '<label class="hc2-fld" data-f="name"><span>Account name</span><input type="text" maxlength="100" autocomplete="name" data-hc2-name value="' + esc(S.name || '') + '"></label>' +
      '<label class="hc2-fld" data-f="acc"><span>' + esc(ph) + '</span><input type="' + (S.method === 'PayPal' ? 'email' : 'text') + '" inputmode="' + (S.method === 'GCash' || S.method === 'Maya' ? 'numeric' : 'text') + '" maxlength="128" autocomplete="off" data-hc2-acc value="' + esc(S.acc || '') + '"></label>' +
      '<p class="hc2-msg" role="alert" data-hc2-msg></p>' +
      '<button class="hc2-big" type="button" data-hc2-send' + (can ? '' : ' disabled') + '>Withdraw ' + esc(pick ? pick.label : '') + '</button>' +
      slowRule(pick ? pick.php : 0) +
      '<p class="hc2-note">Checked by the team, then sent to your wallet. A declined request returns your Hearn Cash.</p>' +
      '<p class="hc2-note hc2-warn" role="note">Check your wallet address carefully — a payout sent to a wrong address cannot be refunded.</p></div>';
    const keep = () => { S.name = (body.querySelector('[data-hc2-name]') || {}).value || ''; S.acc = (body.querySelector('[data-hc2-acc]') || {}).value || ''; };
    body.querySelectorAll('[data-hc2-amt]').forEach((b) => b.addEventListener('click', () => { keep(); S.pick = Number(b.dataset.hc2Amt); H.haptic('light'); paintWithdraw(body); }));
    body.querySelectorAll('[data-hc2-meth]').forEach((b) => b.addEventListener('click', () => { keep(); S.method = b.dataset.hc2Meth; S.acc = ''; paintWithdraw(body); }));
    const send = body.querySelector('[data-hc2-send]');
    send.addEventListener('click', async () => {
      keep();
      const msg = body.querySelector('[data-hc2-msg]');
      body.querySelectorAll('.hc2-fld').forEach((f) => f.classList.remove('bad'));
      if (!S.name.trim()) { msg.textContent = 'Enter the account name.'; body.querySelector('[data-f="name"]').classList.add('bad'); return; }
      if (!S.acc.trim()) { msg.textContent = 'Enter where we should send it.'; body.querySelector('[data-f="acc"]').classList.add('bad'); return; }
      send.disabled = true; send.textContent = 'Sending…'; msg.textContent = '';
      try {
        const r = await post({ operation: 'withdraw', php: S.pick, method: S.method, account_name: S.name.trim(), account: S.acc.trim() });
        setState(r.state); H.haptic('success'); S.acc = '';
        done(body, 'Withdrawal sent', esc(r.label) + ' to ' + esc(r.method) + (r.fee > 0 ? ' (fee ' + esc(r.fee_label) + ')' : '') + '.<br>We send it after review — follow it in History.');
        H.refresh && H.refresh();
      } catch (e) { msg.textContent = e.message || 'That did not work.'; send.disabled = false; send.textContent = 'Try again'; H.haptic('error'); }
    });
  }
  function done(body, title, text) {
    body.innerHTML = '<div class="hc2"><div class="hc2-done"><div class="hc2-disc is-on"><div class="hc2-label"><img src="' + ic('hearncash.webp') + '" alt=""></div></div>' +
      '<h3>' + esc(title) + '</h3><p>' + text + '</p><button class="hc2-big" type="button" data-hc2-back>Back to Hearn Cash</button></div></div>';
    body.querySelector('[data-hc2-back]').addEventListener('click', () => H.openModal('hearn-cash', { back: true }));
  }

  // ------------------------------------------------------------------ boost
  function paintBoost(body) {
    const st = S.st, b = st.boost || {};
    let html = '<div class="hc2">';
    const act = b.active && b.active.active ? b.active : null;
    if (!b.on) { body.innerHTML = html + '<div class="hc2-badge wait"><span><b>The boost is off right now</b>Check back soon.</span></div></div>'; return; }
    html += '<div class="hc2-head"><b>×' + fmt(b.mult, 1) + ' running Hearn Cash</b><small>' + (b.mode === 'pay'
      ? 'Every run pays ' + fmt(b.mult, 1) + ' times as much for ' + b.days + ' days. Pay ' + esc(b.price) + ' with GCash; the team turns it on once the payment is checked.'
      : 'Every run pays ' + fmt(b.mult, 1) + ' times as much for ' + (b.task ? b.task.value + ' ' + b.task.unit : '') + ' after the ads and bonus tasks below.') + '</small></div>';
    if (act) html += '<div class="hc2-badge ok"><span><b>Boost ×' + fmt(act.mult, 1) + ' active · ' + span(act.left) + ' left</b>Runs that play now pay more.</span></div>';
    if (b.mode === 'pay') {
      const o = b.order;
      if (o && o.status === 'pending') html += '<div class="hc2-badge wait"><span><b>Payment in review</b>Reference ' + esc(o.reference) + ' · sent ' + esc(when(o.at)) + '. The boost starts when it is confirmed.</span></div>';
      else {
        if (o && o.status === 'declined') html += '<div class="hc2-badge bad"><span><b>Your last payment was not confirmed</b>' + esc(o.note || 'Check the reference number and send it again.') + '</span></div>';
        html += '<div class="hc2-qr">' + (S.qr ? '<img src="' + esc(S.qr) + '" alt="GCash QR code">' : '<span class="none">' + (b.qr ? 'Loading QR…' : 'Pay to the GCash number') + '</span>') +
          '<div><b>' + esc(b.price) + '</b><small>' + esc(b.gcash_name || 'GCash') + '</small>' + (b.gcash_number ? '<b>' + esc(b.gcash_number) + '</b><button class="hc2-copy" type="button" data-hc2-copy>Copy number</button>' : '') + '</div></div>' +
          '<label class="hc2-fld" data-f="ref"><span>GCash reference number</span><input type="text" inputmode="numeric" maxlength="24" autocomplete="off" placeholder="13-digit reference" data-hc2-ref></label>' +
          '<label class="hc2-file"><input type="file" accept="image/png,image/jpeg,image/webp" data-hc2-proof><span data-hc2-proofname>' + (S.proof ? 'Screenshot added ✓' : '+ Add the payment screenshot (optional)') + '</span></label>' +
          '<p class="hc2-msg" role="alert" data-hc2-msg></p><button class="hc2-big" type="button" data-hc2-pay>I paid · send for checking</button>';
      }
    } else if (b.task && !act) {
      const t = b.task;
      if (!t.open && t.left <= 0) html += '<div class="hc2-badge wait"><span><b>You took today\'s boost</b>Another one opens tomorrow.</span></div>';
      html += stepsHtml(t, 'boost') + '<p class="hc2-msg" role="alert" data-hc2-msg></p>';
    }
    body.innerHTML = html + '</div>';
    if (b.mode !== 'pay') { wireSteps(body, 'boost'); return; }
    const copy = body.querySelector('[data-hc2-copy]');
    if (copy) copy.addEventListener('click', () => { try { navigator.clipboard.writeText(String(b.gcash_number)); H.toast('GCash number copied.', 'success'); } catch (_) {} });
    const file = body.querySelector('[data-hc2-proof]');
    if (file) file.addEventListener('change', () => { const f = file.files && file.files[0]; if (f) shrink(f).then((d) => { S.proof = d; body.querySelector('[data-hc2-proofname]').textContent = 'Screenshot added ✓'; }).catch(() => H.toast('That image could not be read.', 'error')); });
    const pay = body.querySelector('[data-hc2-pay]');
    if (pay) pay.addEventListener('click', async () => {
      const ref = (body.querySelector('[data-hc2-ref]').value || '').replace(/\s+/g, '');
      const msg = body.querySelector('[data-hc2-msg]');
      if (!/^\d{8,20}$/.test(ref)) { msg.textContent = 'Enter the GCash reference number (digits only).'; body.querySelector('[data-f="ref"]').classList.add('bad'); return; }
      pay.disabled = true; pay.textContent = 'Sending…';
      try { const r = await post({ operation: 'boost_order', reference: ref, proof: S.proof || '' }); S.proof = ''; setState(r.state); H.toast('Payment sent for checking.', 'success'); paintBoost(body); }
      catch (e) { msg.textContent = e.message || 'That did not work.'; pay.disabled = false; pay.textContent = 'I paid · send for checking'; }
    });
  }
  function shrink(file) {
    return new Promise((resolve, reject) => {
      const img = new Image(), url = URL.createObjectURL(file);
      img.onload = () => {
        const k = Math.min(1, 1280 / Math.max(img.width, img.height)), c = document.createElement('canvas');
        c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        URL.revokeObjectURL(url);
        resolve(c.toDataURL('image/jpeg', 0.82));
      };
      img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('image')); };
      img.src = url;
    });
  }

  // ------------------------------------------------------------------ invites
  function paintInvite(body) {
    const iv = S.st.invites || {};
    const top = (iv.rungs || []).reduce((m, r) => Math.max(m, r.count), 1);
    const rows = (iv.rungs || []).map((r) => '<div class="hc2-rung' + (r.claimed ? ' done' : r.ready ? ' ready' : '') + '"><span class="hc2-rn">' + r.count + '</span>' +
      '<span><b>' + r.count + ' friends today</b><small>' + (r.claimed ? 'Claimed' : r.ready ? 'Ready to claim' : (r.count - iv.today) + ' more to go') + '</small></span>' +
      '<em>' + minHtml(r.minutes) + (r.mult > 1 ? ' ×' + fmt(r.mult, 1) : '') + '</em></div>').join('');
    body.innerHTML = '<div class="hc2"><div class="hc2-sum"><span>Optional · resets every day<b>' + fmt(iv.today, 0) + ' invited today</b></span><em>A friend counts after<br>' + iv.min_ads + ' ads of their own</em></div>' +
      '<div class="hc2-ladder"><i style="--p:' + Math.min(100, Math.round(iv.today / top * 100)) + '%"></i></div>' +
      '<div class="hc2-rungs">' + rows + '</div><p class="hc2-msg" role="alert" data-hc2-msg></p>' +
      (iv.ready ? '<button class="hc2-big" type="button" data-hc2-iclaim>Claim running minutes</button>' : '<button class="hc2-start" type="button" data-hc2-invite>' + SVG.friends + '<span>Invite friends</span></button>') + '</div>';
    const claim = body.querySelector('[data-hc2-iclaim]');
    if (claim) claim.addEventListener('click', async () => {
      claim.disabled = true;
      try { const r = await post({ operation: 'invites' }); setState(r.state); H.haptic('success'); H.toast('+' + r.invite_minutes + ' min of Hearn Cash running', 'success'); paintInvite(body); paintPlayer(H.data); }
      catch (e) { body.querySelector('[data-hc2-msg]').textContent = e.message; claim.disabled = false; }
    });
    const inv = body.querySelector('[data-hc2-invite]');
    if (inv) inv.addEventListener('click', () => H.openModal('invite'));
  }

  // ------------------------------------------------------------------ streak
  function paintStreak(body) {
    const sk = S.st.streak || {};
    const times = sk.cost > 0 ? Math.floor(sk.balance / sk.cost) : 0;
    body.innerHTML = '<div class="hc2"><div class="hc2-conv"><span class="hc2-cv"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3c2 3.5 6 5.8 6 10.5A6 6 0 0 1 6 13.5c0-2.4 1.2-4 2.6-5.3.3 1.7 1.1 2.9 2.4 3.6C10.6 8.6 11 5.6 12 3z"/></svg><b>' + fmt(sk.cost, 0) + '</b><small>streak</small></span>' +
        '<i aria-hidden="true">=</i><span class="hc2-cv"><img src="' + ic('hearncash.webp') + '" alt=""><b>' + fmt(sk.hc, 0) + '</b><small>Hearn Cash</small></span></div>' +
      '<div class="hc2-sum"><span>Your streak<b>' + fmt(sk.balance, 0) + '</b></span><em>' + (times > 0 ? 'Enough for ' + times + ' convert' + (times === 1 ? '' : 's') : 'Check in daily to grow it') + '</em></div>' +
      '<p class="hc2-msg" role="alert" data-hc2-msg></p>' +
      '<button class="hc2-big" type="button" data-hc2-conv' + (sk.available ? '' : ' disabled') + '>' + (sk.available ? 'Convert ' + fmt(sk.cost, 0) + ' streak → ' + hcAmount(sk.hc) : 'Need ' + fmt(Math.max(0, sk.cost - sk.balance), 0) + ' more streak') + '</button>' +
      '<p class="hc2-note">Your streak grows with every daily check-in.</p></div>';
    const b = body.querySelector('[data-hc2-conv]');
    if (b) b.addEventListener('click', async () => {
      b.disabled = true;
      try { const r = await post({ operation: 'streak' }); setState(r.state); H.haptic('success'); H.toast('+' + fmt(S.st.streak.hc, 0) + ' Hearn Cash', 'success'); paintStreak(body); H.refresh && H.refresh(); }
      catch (e) { body.querySelector('[data-hc2-msg]').textContent = e.message; b.disabled = false; }
    });
  }

  // ------------------------------------------------------------------ how it works
  function paintInfo(body) {
    const st = S.st, se = st.session, m = st.minutes || {}, b = st.boost || {}, iv = st.invites || {}, sk = st.streak || {};
    const row = (img, t, s, pill) => '<div class="hc2-row"><img src="' + ic(img) + '" alt=""><span><b>' + esc(t) + '</b><small>' + esc(s) + '</small></span>' + (pill ? '<span class="hc2-pill">' + (pill.html || esc(pill)) + '</span>' : '') + '</div>';
    body.innerHTML = '<div class="hc2"><div class="hc2-sum"><span>1,000 Hearn Cash<b>' + esc(st.unit.label) + '</b></span><em>Withdraw from<br>' + esc((st.options[0] || {}).label || '') + '</em></div>' +
      '<div class="hc2-how">' +
        row('beat.webp', 'Runs', se.need_ads + ' ads + ' + se.need_tasks + ' bonus tasks start ' + se.minutes + ' minutes · ' + se.max + ' a day', 'up to ' + fmt(st.rate.max) + '/min') +
        row('hearnify-pulse.webp', 'Pulse', '+' + m.pulse + ' min after each round — claim it on the player', { html: minHtml(m.pulse) }) +
        row('hearnify-weekly.webp', 'Weekly tasks', (st.weekly && st.weekly.label) || '', '') +
        row('hearnify-invite.webp', 'Invites', (iv.rungs || []).map((r) => r.count).join(' / ') + ' friends today → +' + (((iv.rungs || [])[0] || {}).minutes || 10) + ' min each', '') +
        row('checkin.webp', 'Streak', fmt(sk.cost, 0) + ' streak converts to Hearn Cash', { html: hcAmount(sk.hc) }) +
        (b.on ? row('boost.webp', 'Boost', '×' + fmt(b.mult, 1) + ' on every run · ' + (b.mode === 'pay' ? b.price + ' for ' + b.days + ' days' : 'ads + tasks'), '×' + fmt(b.mult, 1)) : '') +
      '</div><p class="hc2-note" style="display:block">Withdraw once a day; it is checked, then sent. A declined one returns your Hearn Cash.</p>' +
      '<p class="hc2-rule">' + esc(SLOW) + '</p></div>';
  }

  // ------------------------------------------------------------------ history
  function paintHistory(body) {
    const st = S.st;
    const KIND = { session: 'Run', pulse: 'Pulse minute', gift: 'Gift', invite: 'Invite minutes', other: 'Reward' };
    const LABEL = { pending: 'In review', reviewing: 'In review', approved: 'Sending', paid: 'Sent', rejected: 'Returned', cancelled: 'Cancelled', running: 'Running' };
    const runs = (st.history || []).map((h) => '<div class="hc2-row"><span><b>' + esc(KIND[h.kind] || 'Run') + ' · ' + h.minutes + ' min' + (h.boosted ? ' · boosted' : '') + '</b><small>' + esc(when(h.at)) + '</small></span>' +
      (h.status === 'paid' ? '<span class="hc2-st paid">Done</span>' : '<span class="hc2-st running">' + esc(LABEL[h.status] || h.status) + '</span>') + '</div>').join('');
    const outs = (st.withdrawals || []).map((w) => '<div class="hc2-row"><span><b>' + esc(w.label) + ' · ' + esc(w.method) + '</b><small>' + esc(w.account) + ' · ' + esc(when(w.at)) + (w.note ? ' · ' + esc(w.note) : '') + '</small></span>' +
      '<span class="hc2-st ' + esc(w.status) + '">' + esc(LABEL[w.status] || w.status) + '</span></div>').join('');
    body.innerHTML = '<div class="hc2"><div class="hc2-seg" role="tablist"><button type="button" role="tab" aria-selected="' + (S.seg === 'runs') + '" data-hc2-seg="runs">Runs</button>' +
      '<button type="button" role="tab" aria-selected="' + (S.seg === 'out') + '" data-hc2-seg="out">Withdrawals</button></div>' +
      '<div class="hc2-list">' + (S.seg === 'runs' ? (runs || '<p class="hc2-empty">No runs yet.</p>') : (outs || '<p class="hc2-empty">No withdrawals yet.</p>')) + '</div></div>';
    body.querySelectorAll('[data-hc2-seg]').forEach((x) => x.addEventListener('click', () => { S.seg = x.dataset.hc2Seg; paintHistory(body); }));
  }

  // ------------------------------------------------------------------ the player: "+N min" and the running pill
  let liveTimer = 0;
  function paintPlayer(data) {
    const hc = data && data.hc2;
    // Under the cover art, in the player hub band that nothing else uses — never on top of the art.
    const hub = document.querySelector('[data-view="player"] .music-command-hub');
    if (!hub) return;
    let bar = hub.querySelector('.hc2-pbar');
    if (!hc || !hc.on) { if (bar) bar.remove(); return; }
    if (!bar) { bar = document.createElement('div'); bar.className = 'hc2-pbar'; hub.appendChild(bar); }
    let pill = bar.querySelector('.hc2-live'), chip = bar.querySelector('.hc2-mini');
    clearInterval(liveTimer);
    if (hc.running) {
      if (!pill) { pill = document.createElement('button'); pill.type = 'button'; pill.className = 'hc2-live'; pill.addEventListener('click', () => H.openModal('hearn-cash')); bar.prepend(pill); }
      const t0 = Date.now(), left = hc.running.left;
      const tick = () => { const l = left - (Date.now() - t0) / 1000; if (!pill.isConnected) { clearInterval(liveTimer); return; } if (l <= 0) { clearInterval(liveTimer); pill.remove(); return; } pill.innerHTML = '<i></i>Hearn Cash running · ' + mmss(l); };
      tick(); liveTimer = setInterval(tick, 1000);
    } else if (pill) pill.remove();
    const g = (hc.grants && hc.grants.minutes) || 0;
    if (g > 0) {
      if (!chip) { chip = document.createElement('button'); chip.type = 'button'; chip.className = 'hc2-mini'; chip.addEventListener('click', () => claimGrants(chip)); bar.appendChild(chip); }
      chip.disabled = false;
      chip.innerHTML = '+' + g + ' min<img src="' + ic('hearncash.webp') + '" alt="">';
      chip.setAttribute('aria-label', 'Claim ' + g + ' minutes of Hearn Cash running');
    } else if (chip) chip.remove();
  }
  if (H.data) paintPlayer(H.data);
})();

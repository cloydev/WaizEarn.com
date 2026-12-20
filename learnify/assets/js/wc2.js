/* Learnify — Waiz Cash (owner, 2026-11-19 / 2026-11-20).
   1,000 Waiz Cash = $1 = ₱60. Pick an amount (₱30 / $0.50 and up) and withdraw it directly: no conversion, no hidden
   progress. Earn more with the daily 5/5 (3 ads + 3 bonus task ads, one minute apart → up to +10 WC, five times a day)
   and the optional invite ladder (3 / 5 / 10 friends today → +50 WC each).
   The page is drawn into #sheetCash [data-wc2-root]; Withdraw, Daily, Invite, How it works and History open as stacked
   sheets (partials/sheets-wc2.php), so Back closes one level at a time. Every number comes from the server
   (legacy action wc2_state); the client never prices anything. */
(() => {
  'use strict';
  if (document.body.dataset.wc2 !== 'on') return;
  const sheet = document.getElementById('sheetCash');
  const root = sheet && sheet.querySelector('[data-wc2-root]');
  if (!root || root.dataset.ready) return;
  root.dataset.ready = '1';
  root.hidden = false;
  const legacy = (a, d) => window.nlLegacy(a, d);
  const openSheet = (id) => window.nlSheet && window.nlSheet.open(id);
  const backSheet = () => window.nlSheet && window.nlSheet.back();
  const TG = window.Telegram && window.Telegram.WebApp ? window.Telegram.WebApp : null;
  const S = { st: null, t0: 0, pick: 0, method: '', useSaved: true, seg: 'out', timer: 0 };

  const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  // Owner, 2026-11-26: big requests take longer. Shown when ₱120 / $2 or more is picked (and always under How it works).
  const SLOW = 'Requests of $2 (₱120) or more take longer to process — bigger payouts are checked carefully first.';
  const slowRule = (php) => (Number(php) >= 120 ? '<p class="wc2-rule">' + esc(SLOW) + '</p>' : '');
  const fmt = (n, d = 2) => Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: d });
  const mmss = (s) => { s = Math.max(0, Math.round(s)); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
  const when = (s) => { const d = new Date(String(s || '').replace(' ', 'T')); return isNaN(d) ? '' : d.toLocaleDateString(undefined, { month: 'short', day: 'numeric' }) + ' · ' + d.toLocaleTimeString(undefined, { hour: 'numeric', minute: '2-digit' }); };
  const haptic = (k) => { try { if (!TG || !TG.HapticFeedback) return; if (k === 'ok' || k === 'error') TG.HapticFeedback.notificationOccurred(k === 'ok' ? 'success' : 'error'); else TG.HapticFeedback.selectionChanged(); } catch (_) {} };
  const sfx = (n) => { try { window.WaizSFX && window.WaizSFX.play(n); } catch (_) {} };
  function toast(msg, bad) {
    if (!msg) return;
    let t = document.getElementById('nlToast');
    if (!t) { t = document.createElement('div'); t.id = 'nlToast'; t.className = 'nl-toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
    t.textContent = msg; t.classList.toggle('is-bad', !!bad);
    t.classList.remove('show'); void t.offsetWidth; t.classList.add('show');
    clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('show'), 2800);
  }
  const SVG = {
    info: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5h.01"/></svg>',
    send: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h12M12 6l6 6-6 6"/></svg>',
    check: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    clock: '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    chev: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>',
  };
  const methodOf = (key) => ((S.st && S.st.methods) || []).find((m) => m.key === key) || null;
  const age = () => (performance.now() - S.t0) / 1000;
  const setState = (st) => { if (st && st.ok !== false && st.balance !== undefined) { S.st = st; S.t0 = performance.now(); } };

  // ------------------------------------------------------------------ main page
  async function load(quiet) {
    if (!quiet || !S.st) root.innerHTML = '<div class="wc2-skel" aria-hidden="true"><i></i><i></i></div>';
    try {
      setState(await legacy('wc2_state'));
      if (Number(S.st.notice || 0) > 0) toast('Your converted Waiz Cash points are on hold. Complete the daily mission or a verified ad or task to release some of them each time.');
      paint();
    } catch (e) {
      root.innerHTML = '<div class="wc2-err"><p>' + esc(e.message || 'Could not load Waiz Cash.') + '</p><button class="wc2-link" type="button" data-wc2-retry>Try again</button></div>';
    }
  }

  function paint() {
    const st = S.st;
    const opts = st.options || [];
    if (!opts.some((o) => o.php === S.pick)) { const best = opts.filter((o) => o.affordable).pop(); S.pick = best ? best.php : 0; }
    const pick = opts.find((o) => o.php === S.pick) || null;
    const chips = opts.map((o) => {
      const pct = o.wc > 0 ? Math.min(100, Math.floor(st.balance / o.wc * 100)) : 0;
      return '<button class="wc2-amt' + (o.affordable ? '' : ' is-short') + '" type="button" role="radio" aria-checked="' + (o.php === S.pick) + '" data-wc2-amt="' + o.php + '"' +
        ' aria-label="' + esc(o.label + ', ' + fmt(o.wc, 0) + ' Waiz Cash' + (o.affordable ? '' : ', ' + fmt(o.short) + ' more needed')) + '">' +
        '<b>' + esc(o.label) + '</b><small>' + (o.affordable ? fmt(o.wc, 0) + ' WC' : 'need ' + fmt(o.short, o.short < 10 ? 2 : 0)) + '</small>' +
        (o.affordable ? '' : '<i style="--p:' + pct + '%"></i>') + '</button>';
    }).join('');
    const d = st.daily || {}, iv = st.invites || {};
    const dailySub = !d.on ? 'Paused' : d.open ? 'Continue · ' + (d.open.ads + d.open.tasks) + '/' + (d.need_ads + d.need_tasks) : d.left > 0 ? d.left + ' of ' + d.max + ' left today' : 'Done for today';
    const invReady = (iv.ready || 0) > 0;
    const invSub = !iv.on ? 'Paused' : invReady ? 'Claim now' : iv.next ? fmt(iv.today, 0) + '/' + iv.next.count + ' today' : 'All done today';
    let cta = 'Withdraw', can = false;
    if (!st.open) cta = 'Withdrawals open soon';
    else if (st.left_today <= 0) cta = 'Next withdrawal tomorrow';
    else if (!pick) cta = 'Earn ' + fmt(opts[0] ? opts[0].short : 0) + ' more WC';
    else if (!pick.affordable) cta = 'Need ' + fmt(pick.short) + ' more WC';
    else { cta = 'Withdraw ' + pick.label; can = true; }
    const old = st.journey ? '<div class="wc2-old"><span>Old conversion: ' + fmt(st.journey.wc) + ' WC held</span><button type="button" data-wc2-old>Return it</button></div>' : '';
    root.innerHTML =
      '<div class="wc2-card">' +
        '<div class="wc2-top"><span class="wc2-coin"><img src="images/icons/waizcash.webp" alt=""></span><span class="wc2-k">Waiz Cash</span>' +
          '<button class="wc2-ico" type="button" data-wc2-go="hist" aria-label="History">' + SVG.clock + '</button>' +
          '<button class="wc2-ico" type="button" data-wc2-go="info" aria-label="How Waiz Cash works">' + SVG.info + '</button></div>' +
        '<div class="wc2-bal" aria-live="polite"><span data-wc2-bal>' + fmt(st.balance) + '</span><small>WC</small></div>' +
        '<span class="wc2-money">≈ ' + esc(st.money.label) + '</span>' +
        '<div class="wc2-foot"><span>1,000 WC = <b>' + esc(st.unit.label) + '</b></span><span>Today <b>+' + fmt(st.today.earned) + '</b></span></div>' +
      '</div>' + old +
      '<div class="wc2-h"><b>Withdraw</b><span class="wc2-hint">' + (st.wallet ? esc(st.wallet.method) + ' · ' + esc(st.wallet.account) : 'GCash, Maya, PayPal or TON') + '</span></div>' +
      '<div class="wc2-amts" role="radiogroup" aria-label="Amount">' + chips + '</div>' +
      '<div class="wc2-earn2">' +
        '<button class="wc2-tile' + (d.open ? ' live' : '') + '" type="button" data-wc2-go="daily"><img src="images/icons/dailymission.webp" alt=""><span><b>Daily 5/5</b><small>' + esc(dailySub) + '</small></span><em>+' + fmt(d.wc, 0) + '</em></button>' +
        '<button class="wc2-tile' + (invReady ? ' ready' : '') + '" type="button" data-wc2-go="invite"><img src="images/icons/invite.webp" alt=""><span><b>Invite</b><small>' + esc(invSub) + '</small></span><em>+' + fmt((iv.next || (iv.rungs || [])[0] || {}).wc || 50, 0) + '</em></button>' +
      '</div>' +
      '<button class="wc2-cta" type="button" data-wc2-go="pay"' + (can ? '' : ' disabled') + '>' + (can ? SVG.send : '') + '<span>' + esc(cta) + '</span></button>' +
      slowRule(pick ? pick.php : 0) +
      '<p class="wc2-note">Sent to your wallet after review · ' + (st.per_day === 1 ? 'one withdrawal a day' : st.per_day + ' a day') + ' · no hidden steps</p>';
    countUp(root.querySelector('[data-wc2-bal]'), st.balance);
  }

  function countUp(node, to) {
    if (!node || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    const from = Number(node.dataset.from || 0);
    node.dataset.from = String(to);
    if (Math.abs(to - from) < 0.01) return;
    const t0 = performance.now(), dur = 700;
    const step = (t) => { const k = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - k, 3); node.textContent = fmt(from + (to - from) * e); if (k < 1) requestAnimationFrame(step); };
    requestAnimationFrame(step);
  }

  root.addEventListener('click', async (e) => {
    const amt = e.target.closest('[data-wc2-amt]');
    if (amt) { S.pick = Number(amt.dataset.wc2Amt); haptic(); paint(); return; }
    if (e.target.closest('[data-wc2-retry]')) { load(); return; }
    const go = e.target.closest('[data-wc2-go]');
    if (go && !go.disabled) {
      const k = go.dataset.wc2Go;
      if (k === 'info') { renderInfo(); openSheet('sheetWc2Info'); }
      else if (k === 'hist') { renderHist(); openSheet('sheetWc2Hist'); }
      else if (k === 'daily') { renderDaily(); openSheet('sheetWc2Daily'); }
      else if (k === 'invite') { renderInvite(); openSheet('sheetWc2Invite'); }
      else if (k === 'pay') { S.useSaved = !!S.st.wallet; S.method = (S.st.wallet && S.st.wallet.method) || ((S.st.methods[0] || {}).key || ''); renderPay(); openSheet('sheetWc2Pay'); }
      return;
    }
    const oldBtn = e.target.closest('[data-wc2-old]');
    if (oldBtn) {
      if (window.nlAsk && !await window.nlAsk('Return the Waiz Cash held in your old conversion to your balance?')) return;
      oldBtn.disabled = true;
      try { const r = await legacy('wc2_return'); toast((r && r.msg) || 'Your Waiz Cash is back in your balance.'); load(true); window.nlRefresh && window.nlRefresh(); }
      catch (err) { toast(err.message, true); oldBtn.disabled = false; }
    }
  });
  sheet.addEventListener('sheet:open', () => load());
  let wasStacked = false;
  new MutationObserver(() => {
    const st = sheet.classList.contains('stacked'), op = sheet.classList.contains('open');
    if (wasStacked && op) load(true);
    wasStacked = st;
  }).observe(sheet, { attributes: true, attributeFilter: ['class'] });

  // ------------------------------------------------------------------ withdraw
  const payBox = () => document.querySelector('[data-wc2-pay]');
  function renderPay() {
    const st = S.st, box = payBox();
    if (!box || !st) return;
    const o = (st.options || []).find((x) => x.php === S.pick);
    if (!o) { box.innerHTML = '<p class="wc2-empty">Choose an amount first.</p>'; return; }
    const fee = Number(st.fee_percent || 0);
    const w = st.wallet;
    const m = methodOf(S.method) || (st.methods || [])[0] || { key: '', placeholder: '' };
    const form = (!w || !S.useSaved) ?
      '<span class="wc2-lab">Send to</span><div class="wc2-meths" role="radiogroup" aria-label="Payout method">' + (st.methods || []).map((x) =>
        '<button class="wc2-meth" type="button" role="radio" aria-checked="' + (x.key === m.key) + '" data-wc2-meth="' + esc(x.key) + '">' + (x.icon ? '<img src="' + esc(x.icon) + '" alt="">' : '') + esc(x.label) + '</button>').join('') + '</div>' +
      '<label class="wc2-fld" data-f="acc_name"><span>Account name</span><input type="text" autocomplete="name" maxlength="100" data-wc2-name value=""></label>' +
      '<label class="wc2-fld" data-f="acc_number"><span>' + (m.type === 'email' ? 'PayPal email' : m.type === 'crypto' ? 'USDT on TON wallet address' : esc(m.label) + ' number') + '</span>' +
        '<input type="' + (m.type === 'email' ? 'email' : 'text') + '" inputmode="' + (m.type === 'ph_mobile' ? 'numeric' : 'text') + '" autocomplete="off" maxlength="128" placeholder="' + esc(m.placeholder || '') + '" data-wc2-acc></label>' +
      '<p class="pay-warn" role="note">Check your wallet address carefully — a payout sent to a wrong address cannot be refunded.</p>' +
      '<label class="wc2-check"><input type="checkbox" data-wc2-save checked>Save as my payout wallet</label>' : '';
    const sum = '<div class="wc2-sumline"><img src="images/icons/waizcash.webp" alt=""><span><small>You withdraw</small><b>' + esc(o.label) + '</b></span>' +
      '<em>' + fmt(o.wc, 0) + ' WC<br>' + (fee > 0 ? fee + '% fee' : 'No fee') + '</em></div>';
    const savedPart = w && S.useSaved
      ? '<button class="wc2-saved" type="button" role="radio" aria-checked="true" data-wc2-saved>' +
          (methodOf(w.method) && methodOf(w.method).icon ? '<img src="' + esc(methodOf(w.method).icon) + '" alt="" width="28" height="28">' : '') +
          '<span><b>' + esc(w.method) + ' · ' + esc(w.account) + '</b><small>' + esc(w.name) + ' · saved wallet</small></span></button>' +
        '<button class="wc2-link" type="button" data-wc2-other>Send to another account</button>'
      : form + (w ? '<button class="wc2-link" type="button" data-wc2-other>Use my saved wallet</button>' : '');
    box.innerHTML = sum + savedPart +
      '<p class="wc2-msg" role="alert" data-wc2-msg></p>' +
      '<button class="wc2-cta" type="button" data-wc2-send>' + SVG.send + '<span>Confirm ' + esc(o.label) + '</span></button>' +
      slowRule(o.php) +
      '<p class="wc2-note">The team checks it, then sends it to your wallet. You see it in History.</p>';
  }
  document.addEventListener('click', async (e) => {
    const box = payBox();
    if (!box || !box.contains(e.target)) return;
    const meth = e.target.closest('[data-wc2-meth]');
    if (meth) { S.method = meth.dataset.wc2Meth; haptic(); const name = box.querySelector('[data-wc2-name]'); const keep = name ? name.value : ''; renderPay(); const n2 = box.querySelector('[data-wc2-name]'); if (n2) n2.value = keep; return; }
    if (e.target.closest('[data-wc2-saved]')) { S.useSaved = true; renderPay(); return; }
    if (e.target.closest('[data-wc2-other]')) { S.useSaved = !S.useSaved; renderPay(); const n = box.querySelector('[data-wc2-name]'); if (n && S.st.wallet) n.value = S.st.wallet.name || ''; return; }
    const send = e.target.closest('[data-wc2-send]');
    if (!send || send.disabled) return;
    const msg = box.querySelector('[data-wc2-msg]');
    box.querySelectorAll('.wc2-fld').forEach((f) => f.classList.remove('bad'));
    const data = { php: String(S.pick) };
    if (S.st.wallet && S.useSaved) data.use_saved = '1';
    else {
      data.method = S.method;
      data.acc_name = (box.querySelector('[data-wc2-name]') || {}).value || '';
      data.acc_number = ((box.querySelector('[data-wc2-acc]') || {}).value || '').trim();
      data.save_wallet = (box.querySelector('[data-wc2-save]') || {}).checked === false ? '0' : '1';
      if (!data.acc_name.trim()) { msg.textContent = 'Enter the account name.'; box.querySelector('[data-f="acc_name"]').classList.add('bad'); return; }
      if (!data.acc_number) { msg.textContent = 'Enter where we should send it.'; box.querySelector('[data-f="acc_number"]').classList.add('bad'); return; }
    }
    send.disabled = true; send.querySelector('span').textContent = 'Sending…'; msg.textContent = '';
    try {
      const r = await legacy('wc2_withdraw', data);
      setState(r.state);
      haptic('ok'); sfx('cash');
      done(box, '<h3>Withdrawal sent</h3><p>' + esc(r.amount) + (S.st.wallet ? ' to ' + esc(S.st.wallet.method) + ' · ' + esc(S.st.wallet.account) : '') + '<br>We send it after review — follow it in History.</p>');
      window.nlRefresh && window.nlRefresh();
    } catch (err) {
      haptic('error');
      const p = err.payload || {};
      msg.textContent = err.message || 'That did not work.';
      if (p.field) { const f = box.querySelector('[data-f="' + p.field + '"]'); if (f) f.classList.add('bad'); }
      send.disabled = false; send.querySelector('span').textContent = 'Try again';
    }
  });
  function done(box, html) {
    box.innerHTML = '<div class="wc2-done"><div class="wc2-done-ic">' + SVG.check + '</div>' + html + '<button class="wc2-cta" type="button" data-wc2-close><span>Done</span></button></div>';
    const ic = box.querySelector('.wc2-done-ic');
    if (ic && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
      const colors = ['#FFD565', '#7CF5C3', '#51D8FF', '#FFFFFF'];
      for (let i = 0; i < 18; i++) {
        const a = (i / 18) * Math.PI * 2, dd = 46 + Math.random() * 34, s = document.createElement('i');
        s.className = 'wc2-burst'; s.style.setProperty('--x', Math.cos(a) * dd + 'px'); s.style.setProperty('--y', Math.sin(a) * dd + 'px'); s.style.setProperty('--c', colors[i % 4]);
        s.style.animationDelay = (Math.random() * 0.12) + 's'; ic.appendChild(s);
      }
    }
    box.querySelector('[data-wc2-close]').addEventListener('click', () => backSheet());
  }

  // ------------------------------------------------------------------ daily 5/5
  const dailyBox = () => document.querySelector('[data-wc2-daily]');
  function dots(have, need) { return '<span class="wc2-dots" aria-hidden="true">' + Array.from({ length: need }, (_, i) => '<i class="' + (i < have ? 'on' : '') + '"></i>').join('') + '</span>'; }
  function renderDaily() {
    const box = dailyBox(), d = S.st && S.st.daily;
    if (!box || !d) return;
    clearInterval(S.timer);
    const o = d.open;
    let body = '<div class="wc2-sumline"><img src="images/icons/dailymission.webp" alt=""><span><small>Set ' + Math.min(d.used + 1, d.max) + ' of ' + d.max + ' today</small><b>up to +' + fmt(d.wc, 0) + ' WC</b></span>' +
      '<em>' + d.need_ads + ' ads +<br>' + d.need_tasks + ' bonus tasks</em></div>';
    if (!d.on) body += '<p class="wc2-empty">The daily set is paused right now.</p>';
    else if (!o && d.left <= 0) body += '<div class="wc2-row"><span><b>All ' + d.max + ' sets done today</b><small>New sets open at midnight (Manila).</small></span></div>';
    else if (!o) body += '<p class="wc2-p">Watch ' + d.need_ads + ' ads and finish ' + d.need_tasks + ' bonus tasks, one at a time. The Waiz Cash is added the moment the last one counts.</p>' +
      '<button class="wc2-cta" type="button" data-wc2-dopen><span>Start set ' + (d.used + 1) + '</span></button>';
    else {
      const adsDone = o.ads >= d.need_ads, tasksDone = o.tasks >= d.need_tasks;
      const adWait = Math.max(0, o.ad_wait - age()), taskWait = Math.max(0, o.task_wait - age());
      body += '<div class="wc2-steps">' +
        (d.need_ads ? '<div class="wc2-step' + (adsDone ? ' done' : '') + '"><span><b>Watch ads · ' + o.ads + '/' + d.need_ads + '</b>' + dots(o.ads, d.need_ads) + '</span>' +
          '<button class="wc2-go' + (adsDone ? ' is-done' : '') + '" type="button" data-wc2-dad' + (adsDone || adWait > 0 ? ' disabled' : '') + ' data-wait="' + Math.ceil(adWait) + '">' + (adsDone ? 'Done ✓' : adWait > 0 ? 'Next ' + mmss(adWait) : 'Watch ad') + '</button></div>' : '') +
        (d.need_tasks ? '<div class="wc2-step' + (tasksDone ? ' done' : '') + '"><span><b>Bonus tasks · ' + o.tasks + '/' + d.need_tasks + '</b>' + dots(o.tasks, d.need_tasks) + '</span>' +
          '<em class="wc2-wait" data-twait="' + Math.ceil(taskWait) + '">' + (tasksDone ? 'Done ✓' : taskWait > 0 ? 'Next ' + mmss(taskWait) : 'Do one below') + '</em></div>' : '') +
        '</div>' + (!tasksDone && d.need_tasks ? '<div class="wc2-taskhost card adsgram-task-card" data-adsgram-task="task-56836" data-adsgram-scope="cash_task" hidden></div>' : '') +
        '<p class="wc2-msg" role="alert" data-wc2-dmsg></p>';
    }
    box.innerHTML = body;
    box.querySelectorAll('[data-adsgram-task]').forEach(task => window.nlTaskCard?.(task));
    const start = box.querySelector('[data-wc2-dopen]');
    if (start) start.addEventListener('click', async () => {
      start.disabled = true;
      try { const r = await legacy('wc2_daily_open'); setState(r.state); renderDaily(); } catch (e) { toast(e.message, true); start.disabled = false; }
    });
    const ad = box.querySelector('[data-wc2-dad]');
    if (ad) ad.addEventListener('click', async () => {
      if (ad.disabled) return;
      ad.disabled = true; ad.textContent = 'Loading…';
      const msg = box.querySelector('[data-wc2-dmsg]');
      try {
        const r = await window.nlClaimWithAd('wc2_daily_ad', {}, 'wc_daily');
        setState(r.state);
        if (r.paid !== undefined) { haptic('ok'); sfx('coins'); afterSet(r); return; }
        renderDaily();
      } catch (e) { if (msg) msg.textContent = e.message || 'The ad did not finish.'; renderDaily(); }
    });
    // Countdowns for the one-minute gaps (re-read the state when one ends).
    S.timer = setInterval(() => {
      const b = dailyBox();
      if (!b || !document.getElementById('sheetWc2Daily').classList.contains('open')) { clearInterval(S.timer); return; }
      let ended = false;
      b.querySelectorAll('[data-wait],[data-twait]').forEach((n) => {
        const key = n.hasAttribute('data-wait') ? 'wait' : 'twait';
        const left = Math.max(0, Number(n.dataset[key]) - 1);
        if (Number(n.dataset[key]) > 0 && left === 0) ended = true;
        n.dataset[key] = String(left);
        if (left > 0) n.textContent = 'Next ' + mmss(left);
      });
      if (ended) refreshDaily();
    }, 1000);
  }
  async function refreshDaily() {
    try { setState(await legacy('wc2_state')); const o = S.st.daily.open; if (o && o.ads >= S.st.daily.need_ads && o.tasks >= S.st.daily.need_tasks) { const r = await legacy('wc2_daily_go'); setState(r.state); afterSet(r); return; } renderDaily(); } catch (_) {}
  }
  function afterSet(r) {
    const box = dailyBox();
    if (!box) return;
    toast(r.msg || 'Waiz Cash added.');
    done(box, '<h3>+' + fmt(r.paid) + ' Waiz Cash</h3><p>Set done. ' + (S.st.daily.left > 0 ? S.st.daily.left + ' more set' + (S.st.daily.left === 1 ? '' : 's') + ' today.' : 'That was the last set today.') + '</p>');
    window.nlRefresh && window.nlRefresh();
  }
  // A bonus task finished: count it (one minute apart) and pay the set when it is complete.
  document.addEventListener('waiz:bonus-complete', () => { const s = document.getElementById('sheetWc2Daily'); if (s && s.classList.contains('open')) setTimeout(refreshDaily, 600); });

  // ------------------------------------------------------------------ invite ladder
  function renderInvite() {
    const box = document.querySelector('[data-wc2-invite]'), iv = S.st && S.st.invites;
    if (!box || !iv) return;
    const top = (iv.rungs || []).reduce((m, r) => Math.max(m, r.count), 1);
    const rows = (iv.rungs || []).map((r) => '<div class="wc2-rung' + (r.claimed ? ' done' : r.ready ? ' ready' : '') + '"><span class="wc2-rn">' + r.count + '</span>' +
      '<span><b>' + r.count + ' friends today</b><small>' + (r.claimed ? 'Claimed' : r.ready ? 'Ready to claim' : (r.count - iv.today) + ' more to go') + '</small></span><em>+' + fmt(r.wc, 0) + ' WC</em></div>').join('');
    box.innerHTML = '<div class="wc2-sumline"><img src="images/icons/invite.webp" alt=""><span><small>Optional · resets every day</small><b>' + fmt(iv.today, 0) + ' invited today</b></span>' +
        '<em>A friend counts after<br>' + iv.min_ads + ' ads of their own</em></div>' +
      '<div class="wc2-ladder"><i style="--p:' + Math.min(100, Math.round(iv.today / top * 100)) + '%"></i></div>' +
      '<div class="wc2-rungs">' + rows + '</div>' +
      '<p class="wc2-msg" role="alert" data-wc2-imsg></p>' +
      (iv.ready ? '<button class="wc2-cta" type="button" data-wc2-iclaim>' + SVG.check + '<span>Claim invite reward</span></button>'
                : '<button class="wc2-cta alt" type="button" data-sheet="sheetInvite"><span>Invite friends</span></button>');
    const claim = box.querySelector('[data-wc2-iclaim]');
    if (claim) claim.addEventListener('click', async () => {
      claim.disabled = true;
      try { const r = await legacy('wc2_invites'); setState(r.state); haptic('ok'); sfx('coins'); toast(r.msg); renderInvite(); window.nlRefresh && window.nlRefresh(); }
      catch (e) { box.querySelector('[data-wc2-imsg]').textContent = e.message; claim.disabled = false; }
    });
  }

  // ------------------------------------------------------------------ how it works
  function renderInfo() {
    const st = S.st, box = document.querySelector('[data-wc2-info]');
    if (!box || !st) return;
    const d = st.daily || {}, iv = st.invites || {}, per = st.per_ad || {};
    const row = (img, t, s, pill) => '<div class="wc2-row"><img src="images/icons/' + img + '" alt=""><span><b>' + esc(t) + '</b><small>' + esc(s) + '</small></span>' + (pill ? '<span class="wc2-pill">' + esc(pill) + '</span>' : '') + '</div>';
    box.innerHTML =
      '<div class="wc2-two"><div class="wc2-stat"><small>1,000 Waiz Cash</small><b>' + esc(st.unit.label) + '</b></div>' +
        '<div class="wc2-stat"><small>Withdraw from</small><b>' + esc((st.options[0] || {}).label || '') + '</b></div></div>' +
      '<div class="wc2-earn">' +
        row('dailymission.webp', 'Daily 5/5', d.need_ads + ' ads + ' + d.need_tasks + ' bonus tasks, 1 min apart', 'up to +' + fmt(d.wc, 0)) +
        (per.on ? row('quiz.webp', 'Quiz and 1v1 ads', 'Every ad you watch pays a little', 'up to +' + fmt(per.hi)) : '') +
        row('invite.webp', 'Invite friends', 'Optional, every day: ' + (iv.rungs || []).map((r) => r.count).join(' / ') + ' friends', '+' + fmt(((iv.rungs || [])[0] || {}).wc || 50, 0)) +
      '</div>' +
      '<p class="wc2-p">Missions, Get Code, ranks and bonuses keep their Waiz Cash. Withdraw any amount shown, ' + (st.per_day === 1 ? 'once a day' : st.per_day + ' times a day') +
        ': it leaves your balance at once, the team checks and sends it, and a declined one comes back.</p>' +
      '<p class="wc2-p wc2-rule-p">' + esc(SLOW) + '</p>';
  }

  // ------------------------------------------------------------------ history
  function renderHist() {
    const st = S.st, box = document.querySelector('[data-wc2-hist]');
    if (!box || !st) return;
    const LABEL = { pending: 'In review', paid: 'Sent', returned: 'Returned' };
    const outs = (st.withdrawals || []).map((w) => '<div class="wc2-row"><span><b>' + esc(w.label) + ' · ' + esc(w.method) + '</b><small>' + esc(w.account) + ' · ' + esc(when(w.at)) + (w.note ? ' · ' + esc(w.note) : '') + '</small></span>' +
      '<span class="wc2-st ' + esc(w.status) + '">' + esc(LABEL[w.status] || w.status) + '</span></div>').join('');
    const acts = (st.history || []).map((h) => '<div class="wc2-row"><span><b>' + esc(h.what) + '</b><small>' + esc(when(h.at)) + '</small></span><em class="' + (h.wc >= 0 ? 'up' : 'down') + '">' + (h.wc >= 0 ? '+' : '−') + fmt(Math.abs(h.wc)) + '</em></div>').join('');
    box.innerHTML = '<div class="wc2-seg" role="tablist"><button type="button" role="tab" aria-selected="' + (S.seg === 'out') + '" data-wc2-seg="out">Withdrawals</button>' +
      '<button type="button" role="tab" aria-selected="' + (S.seg === 'in') + '" data-wc2-seg="in">Activity</button></div>' +
      '<div class="wc2-list">' + (S.seg === 'out' ? (outs || '<p class="wc2-empty">No withdrawals yet.</p>') : (acts || '<p class="wc2-empty">No Waiz Cash activity yet.</p>')) + '</div>';
    box.querySelectorAll('[data-wc2-seg]').forEach((b) => b.addEventListener('click', () => { S.seg = b.dataset.wc2Seg; renderHist(); }));
  }
})();

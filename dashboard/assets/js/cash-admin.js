/* Dashboard › Waiz Cash (Learnify) and Hearn Cash (Hearnify) — Cash v2 (owner, 2026-11-19).
   One classic, re-runnable script for both pages (data-app on #cashAdmin); dashboard-nav.js runs page scripts again
   after a soft navigation. Player names and notes go in with textContent only. */
(() => {
  'use strict';
  const root = document.getElementById('cashAdmin');
  if (!root || root.dataset.ready === '1') return;
  root.dataset.ready = '1';
  const APP = root.dataset.app === 'hearnify' ? 'hearnify' : 'learnify';
  const API = root.dataset.api || 'api/cash-v2.php';
  const HF = APP === 'hearnify';
  const UNIT = HF ? 'Hearn Cash' : 'Waiz Cash';
  const SHORT = HF ? 'HC' : 'WC';
  const PHP_PER_USD = 60;
  let D = null;

  // ---------------------------------------------------------------- DOM kit
  const ICONS = {
    wallet: '<path d="M4 6.5h14a2 2 0 0 1 2 2V19H4a2 2 0 0 1-2-2V6.5a3 3 0 0 1 3-3h12"/><path d="M15 11h5v5h-5a2.5 2.5 0 0 1 0-5Z"/>',
    users: '<circle cx="9" cy="8" r="3"/><path d="M3.5 20v-2a5.5 5.5 0 0 1 11 0v2"/><path d="M16 5.3a3 3 0 0 1 0 5.4M17 14a5 5 0 0 1 3.5 4.8V20"/>',
    bolt: '<path d="M13 2 4 14h7l-1 8 9-12h-7Z"/>',
    play: '<path d="m8 5 11 7-11 7Z"/>',
    swap: '<path d="M4 8h13l-3-3M20 16H7l3 3"/>',
    gauge: '<path d="M4 16a8 8 0 1 1 16 0"/><path d="m12 16 4-5"/>',
    ok: '<path d="M20 6 9 17l-5-5"/>',
    warn: '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    qr: '<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4z"/><path d="M14 14h2v2h-2zM18 14h2v2M14 18h2v2h4v-4"/>',
    refresh: '<path d="M20 11a8 8 0 1 0-2.3 5.7M20 4v7h-7"/>',
    ext: '<path d="M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"/>',
    power: '<path d="M12 3v8"/><path d="M6.3 6.3a8 8 0 1 0 11.4 0"/>',
  };
  function icon(name) {
    const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    for (const [k, v] of [['viewBox', '0 0 24 24'], ['fill', 'none'], ['stroke', 'currentColor'], ['stroke-width', '1.9'], ['stroke-linecap', 'round'],
      ['stroke-linejoin', 'round'], ['aria-hidden', 'true'], ['focusable', 'false'], ['class', 'cx-ic']]) s.setAttribute(k, v);
    s.innerHTML = ICONS[name] || '';
    return s;
  }
  function el(tag, attrs, ...kids) {
    const n = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
      if (v == null || v === false) continue;
      if (k === 'class') n.className = v;
      else if (k === 'text') n.textContent = String(v);
      else if (k === 'on') for (const [ev, fn] of Object.entries(v)) n.addEventListener(ev, fn);
      else if (k === 'value' || k === 'checked' || k === 'disabled' || k === 'hidden' || k === 'selected') n[k] = v;
      else n.setAttribute(k, v === true ? '' : String(v));
    }
    for (const k of kids.flat(Infinity)) if (k != null && k !== false && k !== '') n.append(k instanceof Node ? k : String(k));
    return n;
  }
  const n0 = (v, d = 0) => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  const n2 = (v) => Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 2 });
  const peso = (v) => '₱' + Number(v || 0).toLocaleString('en-US', { maximumFractionDigits: 2 });
  const usd = (php) => '$' + (Number(php || 0) / PHP_PER_USD).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const when = (s) => { if (!s) return '—'; const d = new Date(String(s).replace(' ', 'T') + '+08:00'); return isNaN(d) ? s : d.toLocaleString('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Manila' }); };

  async function call(op, params, body) {
    const q = new URLSearchParams(Object.assign({ app: APP, op }, params || {}));
    const url = API + (API.includes('?') ? '&' : '?') + q.toString();
    const csrf = window.DASH_CSRF || '';
    let init;
    if (body instanceof FormData) {
      body.append('csrf_token', csrf); body.append('app', APP); body.append('op', op);
      init = { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': csrf }, body };
    } else if (body) {
      init = { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(Object.assign({ app: APP, op, csrf_token: csrf }, body)) };
    } else init = { credentials: 'same-origin', headers: { Accept: 'application/json' } };
    let res;
    try { res = await fetch(url, init); } catch (_) { throw new Error('No connection to the dashboard. Check the network and try again.'); }
    const type = res.headers.get('content-type') || '';
    if (!type.includes('json')) throw new Error(res.redirected || res.ok ? 'Your dashboard session ended. Sign in again.' : 'The server answered ' + res.status + '.');
    const j = await res.json().catch(() => null);
    if (!j) throw new Error('The server sent an unreadable answer.');
    if (!res.ok || j.success === false) throw new Error(j.message || 'That did not work.');
    if (j.message) toast(j.message);
    return j.data;
  }
  const get = (op, params) => call(op, params, null);
  const post = (op, body) => call(op, null, body || {});

  let toastBox = null;
  function toast(msg, bad) {
    if (!toastBox || !document.body.contains(toastBox)) { toastBox = el('div', { class: 'cx-toasts', 'aria-live': 'polite' }); document.body.append(toastBox); }
    const t = el('div', { class: 'cx-toast' + (bad ? ' bad' : ''), role: bad ? 'alert' : 'status' }, icon(bad ? 'warn' : 'ok'), el('span', { text: msg }));
    toastBox.append(t);
    setTimeout(() => t.remove(), bad ? 6000 : 3200);
  }
  async function act(btn, fn) {
    if (btn) btn.disabled = true;
    try { return await fn(); } catch (e) { toast(e.message, true); return null; } finally { if (btn && btn.isConnected) btn.disabled = false; }
  }

  // ---------------------------------------------------------------- dialog
  function dialog(title, body, actions) {
    const d = el('dialog', { class: 'cx-dlg', 'aria-label': title },
      el('form', { method: 'dialog', class: 'cx-dlg-in' },
        el('header', {}, el('h3', { text: title }), el('button', { class: 'cx-x', type: 'submit', value: 'x', 'aria-label': 'Close' }, '×')),
        el('div', { class: 'cx-dlg-body' }, body),
        el('footer', {}, actions)));
    d.addEventListener('close', () => d.remove());
    document.body.append(d);
    d.showModal();
    return d;
  }

  // ---------------------------------------------------------------- pieces
  const pill = (on, yes, no) => el('span', { class: 'cx-pill ' + (on ? 'on' : 'off') }, icon(on ? 'ok' : 'power'), on ? yes : no);
  function kpi(ic, label, value, sub) {
    return el('div', { class: 'cx-kpi' }, el('span', { class: 'cx-kpi-ic' }, icon(ic)),
      el('div', {}, el('small', { text: label }), el('b', { text: value }), sub ? el('em', { text: sub }) : null));
  }
  function card(title, sub, ...body) {
    return el('section', { class: 'cx-card' }, el('div', { class: 'cx-card-h' }, el('h3', { text: title }), sub ? el('p', { text: sub }) : null), ...body);
  }
  function field(spec, value) {
    const [key, label, type, help, opts] = spec;
    const id = 'cx_' + APP + '_' + key;
    let input;
    if (type === 'chk') {
      input = el('input', { type: 'checkbox', id, 'data-k': key, 'data-t': 'chk', checked: !!Number(value) });
      return el('label', { class: 'cx-f chk', for: id }, input, el('span', {}, el('b', { text: label }), help ? el('small', { text: help }) : null));
    }
    if (type === 'sel') {
      input = el('select', { id, 'data-k': key, 'data-t': 'txt' }, opts.map(([v, t]) => el('option', { value: v, text: t, selected: String(value) === v })));
    } else if (type === 'list') {
      input = el('input', { id, type: 'text', 'data-k': key, 'data-t': 'list', value: (value || []).join(', '), inputmode: 'numeric' });
    } else {
      input = el('input', { id, type: type === 'txt' ? 'text' : 'number', step: opts || '1', 'data-k': key, 'data-t': type === 'txt' ? 'txt' : 'num', value: value ?? '' });
    }
    return el('label', { class: 'cx-f', for: id }, el('span', { text: label }), input, help ? el('small', { text: help }) : null);
  }
  function readForm(form) {
    const out = {};
    form.querySelectorAll('[data-k]').forEach((i) => {
      const t = i.dataset.t, k = i.dataset.k;
      out[k] = t === 'chk' ? (i.checked ? 1 : 0) : t === 'num' ? Number(i.value) : t === 'list' ? i.value.split(/[^0-9.]+/).filter(Boolean).map(Number) : i.value;
    });
    return out;
  }

  // ---------------------------------------------------------------- page
  async function load() {
    root.replaceChildren(el('div', { class: 'cx-wait' }, el('span', { class: 'cx-spin' }), 'Loading ' + UNIT + '…'));
    try { D = await get('summary'); render(); }
    catch (e) { root.replaceChildren(el('div', { class: 'cx-empty' }, icon('warn'), el('p', { text: e.message }), el('button', { class: 'cx-btn', type: 'button', on: { click: load } }, icon('refresh'), 'Try again'))); }
  }

  function render() {
    const s = D.settings;
    const open = Number(s.withdraw_open) === 1;
    const head = el('div', { class: 'cx-head' },
      el('div', { class: 'cx-title' }, el('h2', { text: UNIT }),
        el('p', { text: '1,000 ' + SHORT + ' = $1 = ₱60 · withdrawals from ₱30 / $0.50' + (HF ? ' · earned by running' : ' · withdrawn directly') })),
      pill(open, 'Withdrawals open', 'Withdrawals closed'),
      el('button', { class: 'cx-btn', type: 'button', on: { click: load } }, icon('refresh'), 'Refresh'));
    const heldPhp = D.held_php;
    const heldUnits = HF ? D.held_hc : D.held_wc;
    const busy = D.busy || {};
    const busyKpi = kpi('gauge', 'Busy-day rate', (busy.percent ?? 100) + '%', busy.ads_today == null ? 'ads count unavailable (lowest tier used)' : n0(busy.ads_today) + ' ads in all apps today');
    const kp = HF ? [
      kpi('users', 'Players holding', n0(D.holders), n0(heldUnits) + ' ' + SHORT + ' · ' + peso(heldPhp) + ' · ' + usd(heldPhp)),
      kpi('play', 'Runs today', n0(D.today.runs), n0(D.today.sessions) + ' sessions · ' + n2(D.today.hc) + ' HC (' + peso(D.today.php) + ')'),
      kpi('clock', 'Running now', n0(D.today.running_now), 'listeners earning this minute'),
      kpi('bolt', 'Boosted now', n0(D.boosted_now), n0(D.orders_pending) + ' payment' + (D.orders_pending === 1 ? '' : 's') + ' to check'),
      busyKpi,
    ] : [
      kpi('users', 'Players holding', n0(D.holders), n2(heldUnits) + ' WC · ' + peso(heldPhp) + ' · ' + usd(heldPhp)),
      kpi('play', 'Earned today', n2(D.today.earned + D.today.ad_wc) + ' WC', n0(D.today.ads) + ' quiz & 1v1 ads paid ' + n2(D.today.ad_wc) + ' WC'),
      kpi('wallet', 'Withdrawals today', n0(D.today.withdrawals), peso(D.today.withdrawn_php) + ' · pending ' + n0(D.pending.n) + ' (' + peso(D.pending.php) + ')'),
      busyKpi,
      kpi('bolt', 'One video ad pays', n2(D.per_ad) + ' WC', 'at your revenue setting × 70% · less after 10 ads of a player\'s day'),
    ];
    root.replaceChildren(...[head, el('div', { class: 'cx-kpis' }, kp), switchCard(open), econCard(), settingsCard(), HF ? boostCard() : null, HF ? ordersCard() : null, batchesCard()].filter(Boolean));
  }

  /** Withdrawals open after the first Convert all (old balances become points first), or by hand. */
  function switchCard(open) {
    const pv = D.preview_default || {};
    const converted = D.settings.converted_at;
    const held = HF ? peso(pv.cash_php) + ' (' + n0(pv.cash_hc_new) + ' HC)' : n2(pv.cash_wc) + ' WC (' + peso(waizPhp(pv.cash_wc)) + ')';
    const body = converted
      ? el('div', { class: 'cx-note ok' }, icon('ok'), el('p', {}, 'Old balances were converted to points on ' + when(converted) + '. ',
          open ? 'Players withdraw from ₱30 / $0.50 straight to the Redeem center.' : 'Withdrawals are paused right now.'))
      : el('div', { class: 'cx-note warn' }, icon('warn'), el('p', {}, n0(pv.users) + ' players still hold old ' + UNIT + ': ' + held + '. ',
          'Run Convert all first: every old balance becomes points at the rate you choose, then withdrawals open by themselves. ',
          'Opening withdrawals without converting makes those old balances withdrawable at 1,000 = ₱60.'));
    // Owner, 2026-11-20: step 1 cancels every player's progress and returns what it holds; step 2 converts every balance.
    const step = (n, title, text, btn) => el('div', { class: 'cx-step' }, el('span', { class: 'cx-step-n', text: n }),
      el('div', { class: 'cx-step-t' }, el('b', { text: title }), el('small', { text: text })), btn);
    const steps = el('div', { class: 'cx-steps' },
      step('1', 'Cancel all progress & refund', HF
        ? 'Old payout requests and advances close, runs are paid for the minutes they ran (or come back as minutes to claim), and waiting withdrawals can return their Hearn Cash.'
        : 'Old conversions return their Waiz Cash, Daily 5/5 sets in progress close, and waiting withdrawals can return their Waiz Cash.',
        el('button', { class: 'cx-btn', type: 'button', on: { click: () => refundDialog() } }, icon('refresh'), 'Cancel & refund…')),
      step('2', 'Convert all to points', 'Every ' + UNIT + ' balance becomes points at your rate — for example 1,000 ' + SHORT + ' = 10,000 points.',
        el('button', { class: 'cx-btn ' + (converted ? '' : 'pri'), type: 'button', on: { click: () => convertDialog(!!converted) } }, icon('swap'), converted ? 'Convert all again…' : 'Convert all…')));
    const acts = el('div', { class: 'cx-acts' },
      open
        ? el('button', { class: 'cx-btn ghost danger', type: 'button', on: { click: (e) => act(e.currentTarget, async () => { D = await post('save', { settings: { withdraw_open: 0 } }); render(); }) } }, icon('power'), 'Pause withdrawals')
        : el('button', { class: 'cx-btn ghost', type: 'button', on: { click: () => (converted ? act(null, async () => { D = await post('save', { settings: { withdraw_open: 1 } }); render(); }) : switchOnDialog()) } }, icon('power'), converted ? 'Open withdrawals' : 'Open without converting…'));
    return card('Withdrawals', null, body, steps, acts);
  }

  /** Step 1: cancel every player's progress and return what it holds — previewed, typed REFUND, run in passes. */
  function refundDialog() {
    const wd = el('input', { type: 'checkbox' });
    const confirmIn = el('input', { type: 'text', placeholder: 'REFUND', autocomplete: 'off', 'aria-label': 'Type REFUND to confirm' });
    const out = el('div', { class: 'cx-econ cx-refund' }, el('span', { class: 'cx-muted', text: 'Counting…' }));
    const bar = el('div', { class: 'cx-bar', hidden: true }, el('i'));
    const status = el('p', { class: 'cx-muted', 'aria-live': 'polite' });
    const runBtn = el('button', { class: 'cx-btn danger', type: 'button', disabled: true }, icon('refresh'), 'Cancel all & refund');
    const nextBtn = el('button', { class: 'cx-btn pri', type: 'button', hidden: true }, icon('swap'), 'Next: Convert all…');
    let pv = null;
    const rows = (p) => HF ? [
      ['Old payout-line & stage requests', n0(p.queue.n) + ' · closed (they held no cash)'],
      ['Old advances', n0(p.advances.n) + ' · closed'],
      ['Runs playing now', n0(p.runs_live.n) + ' · paid for the minutes run, then ended'],
      ['Runs not started yet', n0(p.runs_future.n) + ' · ' + n0(p.runs_future.minutes) + ' min back to claim'],
      ['Run unlocks in progress', n0(p.unlocks.n) + ' · closed (they hold nothing)'],
      ['Withdrawals waiting for review', n0(p.withdrawals.n) + ' · ' + n2(p.withdrawals.hc) + ' HC · ' + (p.withdrawals.included ? 'returned' : 'kept')],
    ] : [
      ['Old conversions holding Waiz Cash', n0(p.held.users) + ' players · ' + n2(p.held.wc) + ' WC returned'],
      ['Daily 5/5 sets in progress', n0(p.sets.n) + ' · closed (they hold nothing)'],
      ['Withdrawals waiting for review', n0(p.withdrawals.n) + ' · ' + n2(p.withdrawals.wc) + ' WC · ' + (p.withdrawals.included ? 'returned' : 'kept')],
    ];
    const paint = (p) => out.replaceChildren(...rows(p).map(([k, v]) => el('div', {}, el('span', { text: k }), el('b', { text: v }))));
    async function preview() {
      try { pv = await get('refund_preview', { withdrawals: wd.checked ? 1 : 0 }); paint(pv); check(); }
      catch (e) { out.replaceChildren(el('span', { class: 'cx-bad', text: e.message })); }
    }
    function check() { runBtn.disabled = !(pv && confirmIn.value.trim().toUpperCase() === 'REFUND'); }
    wd.addEventListener('change', preview);
    confirmIn.addEventListener('input', check);
    const d = dialog('Step 1 · Cancel all progress & refund', el('div', { class: 'cx-stack' },
      el('p', { text: 'Every player\'s progress is cancelled and whatever it holds goes back to their ' + UNIT + ' balance, exactly once. Then Convert all (step 2) turns the balances into points.' }),
      out,
      el('label', { class: 'cx-f chk' }, wd, el('span', {}, el('b', { text: 'Also return withdrawals still waiting for review' }),
        el('small', { text: 'They are declined and their ' + UNIT + ' comes back once. Payouts already approved, paid or being sent on TON are never touched.' }))),
      el('label', { class: 'cx-f' }, el('span', { text: 'Type REFUND to confirm' }), confirmIn),
      bar, status),
      [el('button', { class: 'cx-btn', value: 'x', text: 'Close' }), runBtn, nextBtn]);
    runBtn.addEventListener('click', () => act(runBtn, async () => {
      [wd, confirmIn].forEach((i) => { i.disabled = true; });
      bar.hidden = false;
      const sum = {};
      let r = null;
      for (let guard = 0; guard < 400; guard++) {
        r = await post('refund_step', { withdrawals: wd.checked ? 1 : 0, confirm: 'REFUND' });
        Object.entries(r.did || {}).forEach(([k, v]) => { sum[k] = (sum[k] || 0) + Number(v || 0); });
        paint(r.left);
        status.textContent = HF
          ? n0(sum.queue) + ' old requests · ' + n0(sum.runs_paid) + ' runs paid (' + n2(sum.paid_hc) + ' HC) · ' + n0(sum.runs_returned) + ' runs → ' + n0(sum.minutes_returned) + ' min · ' + n0(sum.withdrawals) + ' withdrawals returned'
          : n0(sum.held_users) + ' conversions returned (' + n2(sum.held_wc) + ' WC) · ' + n0(sum.sets) + ' sets closed · ' + n0(sum.withdrawals) + ' withdrawals returned (' + n2(sum.withdrawn_wc) + ' WC)';
        bar.firstChild.style.width = Math.min(95, 10 + guard * 15) + '%';
        if (r.done) break;
      }
      bar.firstChild.style.width = '100%';
      status.textContent += r && r.stuck ? ' — a few items are still in use (a payout being sent on TON, or a run that just started). Run step 1 again in a minute.' : ' — done.';
      toast('Cancel all progress & refund finished.');
      runBtn.hidden = true; nextBtn.hidden = false;
      D = await get('summary'); render();
    }));
    nextBtn.addEventListener('click', () => { d.close(); convertDialog(!!D.settings.converted_at); });
    preview();
    return d;
  }
  const waizPhp = (wc) => Number(wc || 0) * 0.06;

  function switchOnDialog() {
    const pv = D.preview_default || {};
    const liability = HF ? peso(pv.cash_php) : peso(waizPhp(pv.cash_wc));
    const d = dialog('Open withdrawals without converting?', el('div', { class: 'cx-stack' },
      el('div', { class: 'cx-note warn' }, icon('warn'), el('p', { text: 'Old balances become withdrawable at 1,000 = ₱60: about ' + liability + ' (' + usd(HF ? pv.cash_php : waizPhp(pv.cash_wc)) + ') across ' + n0(pv.users) + ' players.' })),
      el('p', { class: 'cx-muted', text: 'Recommended instead: Convert all and open withdrawals.' })),
      [el('button', { class: 'cx-btn', value: 'x', text: 'Cancel' }),
       el('button', { class: 'cx-btn danger', type: 'button', text: 'Open withdrawals', on: { click: (e) => act(e.currentTarget, async () => { D = await post('save', { settings: { withdraw_open: 1 } }); d.close(); render(); }) } })]);
  }

  function convertDialog(on) {
    const rateCash = el('input', { type: 'number', min: '0.0001', step: 'any', value: '1000', 'aria-label': HF ? 'Hearn Cash' : 'Waiz Cash' });
    const ratePts = el('input', { type: 'number', min: '1', step: '1', value: '10000', 'aria-label': 'Points' });
    // Hearn Cash is stored in pesos: 1,000 HC = ₱60, so the server gets the rate per peso amount.
    const rateArg = () => HF ? String(Number(rateCash.value || 0) * 0.06) : rateCash.value;
    const held = HF ? null : el('input', { type: 'checkbox', checked: true });
    const startNew = el('input', { type: 'checkbox', checked: !on });
    const confirmIn = el('input', { type: 'text', placeholder: 'CONVERT', autocomplete: 'off', 'aria-label': 'Type CONVERT to confirm' });
    const out = el('div', { class: 'cx-preview' }, el('span', { class: 'cx-muted', text: 'Counting balances…' }));
    const bar = el('div', { class: 'cx-bar', hidden: true }, el('i'));
    const status = el('p', { class: 'cx-muted', 'aria-live': 'polite' });
    const runBtn = el('button', { class: 'cx-btn danger', type: 'button', disabled: true }, icon('swap'), 'Convert all');
    let pv = null, timer = 0;
    async function preview() {
      try {
        pv = await get('preview', { rate_cash: rateArg(), rate_points: ratePts.value, include_held: held && held.checked ? 1 : 0 });
        const cashTxt = HF ? n0(pv.cash_hc_new) + ' HC (' + peso(pv.cash_php) + ')' : n2(pv.cash_wc) + ' WC' + (pv.held_wc > 0 ? ' (incl. ' + n2(held && held.checked ? pv.held_wc : 0) + ' held in ' + n0(pv.held_users) + ' old conversions)' : '');
        out.replaceChildren(
          el('div', {}, el('small', { text: 'Players' }), el('b', { text: n0(pv.users) })),
          el('div', {}, el('small', { text: 'Moves' }), el('b', { text: cashTxt })),
          el('div', {}, el('small', { text: 'Becomes' }), el('b', { text: n0(pv.points) + ' points' }), el('em', { text: '≈ ' + peso(pv.points_php) + ' of points value' })));
        if (pv.running) status.textContent = 'A conversion is already running (#' + pv.running.id + '); pressing Convert all continues it.';
        check();
      } catch (e) { out.replaceChildren(el('span', { class: 'cx-bad', text: e.message })); }
    }
    function check() { runBtn.disabled = !(pv && Number(rateCash.value) > 0 && Number(ratePts.value) > 0 && confirmIn.value.trim().toUpperCase() === 'CONVERT'); }
    [rateCash, ratePts].forEach((i) => i.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(preview, 350); check(); }));
    if (held) held.addEventListener('change', preview);
    confirmIn.addEventListener('input', check);
    const d = dialog('Convert all ' + UNIT + ' to points', el('div', { class: 'cx-stack' },
      el('p', { text: 'Every player\'s ' + UNIT + ' balance becomes points at this rate and is set to 0. Each player is converted once, in their own transaction; a balance its own ledger does not explain is left for support.' }),
      el('div', { class: 'cx-rate' },
        el('label', {}, el('span', { text: HF ? 'Hearn Cash (HC)' : 'Waiz Cash (WC)' }), rateCash),
        el('b', { class: 'cx-eq', text: '=' }),
        el('label', {}, el('span', { text: HF ? 'Hearn Coin (points)' : 'Points' }), ratePts)),
      out,
      held ? el('label', { class: 'cx-f chk' }, held, el('span', {}, el('b', { text: 'Include Waiz Cash held in old conversions' }), el('small', { text: 'Running conversions are closed, their Waiz Cash returned and converted too.' }))) : null,
      el('label', { class: 'cx-f chk' }, startNew, el('span', {}, el('b', { text: 'Open withdrawals when finished' }), el('small', { text: 'Players can withdraw from ₱30 / $0.50 right after the last balance is converted.' }))),
      el('label', { class: 'cx-f' }, el('span', { text: 'Type CONVERT to confirm' }), confirmIn),
      bar, status),
      [el('button', { class: 'cx-btn', value: 'x', text: 'Close' }), runBtn]);
    runBtn.addEventListener('click', () => act(runBtn, async () => {
      const r = await post('start', { rate_cash: rateArg(), rate_points: ratePts.value, include_held: held && held.checked ? 1 : 0, start_new: startNew.checked ? 1 : 0, confirm: confirmIn.value });
      let b = r.batch; bar.hidden = false;
      const total = Math.max(1, pv ? pv.users : 1);
      [rateCash, ratePts, confirmIn, startNew, held].forEach((i) => { if (i) i.disabled = true; });
      for (let guard = 0; guard < 2000; guard++) {
        const st = await post('step', { batch: b.id });
        b = st.batch;
        bar.firstChild.style.width = Math.min(100, Math.round(Number(b.users) / total * 100)) + '%';
        status.textContent = n0(b.users) + ' players converted · ' + n0(b.points_total) + ' points' + (Number(b.skipped_total) > 0 ? ' · ' + n2(b.skipped_total) + ' left for support' : '');
        if (st.done) break;
        if (st.busy) await new Promise((res) => setTimeout(res, 800));
      }
      bar.firstChild.style.width = '100%';
      status.textContent = 'Done — ' + n0(b.users) + ' players, ' + n0(b.points_total) + ' points.';
      toast('Convert all finished.');
      D = await get('summary'); render();
    }));
    preview();
    return d;
  }

  /** "3:50, 5:50, 10:50" ⇄ [[3,50],[5,50],[10,50]] — the invite ladder as one line. */
  const rungsText = (r) => (r || []).map((x) => x.join(':')).join(', ');
  const rungsParse = (t) => String(t || '').split(/[,;\n]+/).map((p) => p.trim()).filter(Boolean).map((p) => p.split(/[:x×\s]+/).map(Number)).filter((p) => p.length >= 2 && p.every((n) => isFinite(n)));

  function settingsForm(fields, after) {
    const s = D.settings;
    const form = el('form', { class: 'cx-form' }, el('div', { class: 'cx-grid' }, fields.map((f) => {
      if (f[2] === 'rungs') return field([f[0], f[1], 'txt', f[3]], rungsText(s[f[0]]));
      return field(f, s[f[0]]);
    })), el('div', { class: 'cx-acts' }, el('button', { class: 'cx-btn pri', type: 'submit' }, icon('ok'), 'Save')));
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const data = readForm(form);
      fields.filter((f) => f[2] === 'rungs').forEach((f) => { data[f[0]] = rungsParse(data[f[0]]); });
      act(form.querySelector('button[type=submit]'), async () => { D = await post('save', { settings: data }); render(); if (after) after(); });
    });
    return form;
  }

  /** Revenue assumptions, the background slowdown and what one action costs against what pays for it. */
  function econCard() {
    const s = D.settings, e = D.econ || {};
    const F = [
      ['ad_usd', 'Revenue per 1,000 video ads ($)', 'num', 'What 1,000 rewarded videos really pay you. "3,000 impressions = $0.80" → 0.27.', '0.01'],
      ['task_usd', 'Revenue per bonus task ($)', 'num', 'What one completed AdsGram / sponsor task pays you.', '0.001'],
      ['share', 'Players\' share (%)', 'num', 'Of that revenue, what players may earn back.', '1'],
      ['decay_free', 'Full-value ads per player per day', 'num', 'After this many ads of a player\'s day, rewards start to slow down (background only).', '1'],
      ['decay_half', 'Ads that halve a reward', 'num', '20 = 20 ads past the free ones pay half, 40 a quarter…', '1'],
      ['decay_floor', 'Lowest reward (%)', 'num', 'A reward never drops below this share.', '1'],
    ];
    const lines = HF
      ? [['One video ad', n2(e.ad_hc) + ' HC'], ['One bonus task', n2(e.task_hc) + ' HC'], ['One run (its ads + tasks)', n2(e.session_hc) + ' HC'], ['A full day of runs, at most', n2(e.day_hc) + ' HC'],
         ['Paid boost: most extra it can pay', n0(e.pay && e.pay.cap_hc) + ' HC of ' + n0(e.pay && e.pay.price_hc) + ' HC price']]
      : [['One video ad', n2(e.ad_wc) + ' WC'], ['One bonus task', n2(e.task_wc) + ' WC'], ['A daily set funds', n2(e.set_funded) + ' WC — pays up to ' + n2(e.set_pays) + ' WC']];
    const sheet = el('div', { class: 'cx-econ' }, lines.map(([k, v]) => el('div', {}, el('span', { text: k }), el('b', { text: v }))));
    return card('Money in, money out', 'Every earned ' + UNIT + ' is funded by ads at these numbers, × the busy-day rate of all apps, × the player\'s own slowdown. Invites, the weekly prize and the streak converter are fixed.', sheet, settingsForm(F));
  }

  function settingsCard() {
    const L = [
      ['options_php', 'Withdrawal amounts (₱)', 'list', 'Comma separated. ₱30 = 500 WC = $0.50. Abroad shown in their money.'],
      ['fee_percent', 'Fee %', 'num', 'Taken from the payout and shown before the player confirms (0 = none).', '0.1'],
      ['per_day', 'Withdrawals per day', 'num', 'Per player, Manila day.'],
      ['daily_on', 'Daily 5/5 is on', 'chk', '3 ads + 3 bonus tasks, one minute apart.'],
      ['daily_wc', 'Daily set pays up to (WC)', 'num', 'Less after a player\'s first 10 ads of the day.', '0.01'],
      ['daily_max', 'Daily sets per day', 'num', ''],
      ['daily_ads', 'Ads per set', 'num', ''],
      ['daily_tasks', 'Bonus tasks per set', 'num', ''],
      ['step_gap', 'Seconds between steps', 'num', '60 = one minute between ads (and between tasks).'],
      ['inv_on', 'Invite ladder is on', 'chk', 'Optional, resets every day.'],
      ['inv_rungs', 'Invite ladder (friends:WC)', 'rungs', '3:50, 5:50, 10:50 = 50 WC at 3, 5 and 10 friends today.'],
      ['inv_min_ads', 'A friend counts after (ads)', 'num', 'Their own rewarded ads — an account that only opens the app never counts.'],
      ['daily_cap', 'Daily Waiz Cash cap from rewards', 'num', 'Most WC a player earns per day from rewards (0 = no cap). Invites and ranking prizes excluded.', '0.01'],
      ['busy', 'Busy-day rate on rewards', 'chk', 'Busy ad days lower every earned reward (Watch Value tiers).'],
      ['ad_wc', 'Quiz & 1v1 ads pay Waiz Cash', 'chk', 'Each quiz / 1v1 ad pays its own value.'],
      ['ad_lo', 'Ad pay — lowest %', 'num', 'Random share of an ad\'s value.'],
      ['ad_hi', 'Ad pay — highest %', 'num', ''],
    ];
    const H = [
      ['options_php', 'Withdrawal amounts (₱)', 'list', '₱30 = 500 HC = $0.50.'],
      ['per_day', 'Withdrawals per day', 'num', 'Shared with Hearn Coin cash-outs.'],
      ['run_minutes', 'Run length (minutes)', 'num', ''],
      ['runs_per_day', 'Runs per day', 'num', ''],
      ['run_ads', 'Ads to start a run', 'num', ''],
      ['run_tasks', 'Bonus tasks to start a run', 'num', ''],
      ['step_gap', 'Seconds between steps', 'num', '60 = one minute between ads (and between tasks).'],
      ['cooldown', 'Cooldown after a run (minutes)', 'num', '0 = none.'],
      ['lo', 'Random rate — lowest %', 'num', 'Each run pays a random share of what its ads fund.'],
      ['hi', 'Random rate — highest %', 'num', ''],
      ['busy', 'Busy-day rate on runs', 'chk', 'Busy ad days lower the running rate.'],
      ['weekly_hc', 'All weekly tasks pay (HC)', 'num', '500 = ₱30.', '0.01'],
      ['weekly_boost_mult', 'Weekly boost ×', 'num', '2 = twice the running rate.', '0.1'],
      ['weekly_boost_days', 'Weekly boost lasts (days)', 'num', '0 = no boost.'],
      ['weekly_boost_cap', 'Weekly boost: most extra (HC)', 'num', 'The boost never pays more extra than this.', '0.01'],
      ['streak_cost', 'Streak converter: streak', 'num', ''],
      ['streak_hc', 'Streak converter: Hearn Cash', 'num', '5 streak = 100 HC.', '0.01'],
      ['pulse_minutes', 'Pulse round = minutes', 'num', 'Claimed on the player as "+1 min".'],
      ['gift_minutes', 'Gift = minutes', 'num', ''],
      ['other_minutes', 'Other Hearn Cash rewards = minutes', 'num', 'Bonus cards, engagement, spin and task cash rewards.'],
      ['inv_on', 'Invite ladder is on', 'chk', 'Optional, resets every day.'],
      ['inv_rungs', 'Invite ladder (friends:minutes:×)', 'rungs', '5:10:1, 10:10:1, 20:10:2 = +10 min at 5 and 10 friends, +10 min at ×2 at 20.'],
      ['inv_min_ads', 'A friend counts after (ads)', 'num', 'Their own rewarded ads in Hearnify.'],
    ];
    return card(HF ? 'Running, rewards and withdrawals' : 'Withdrawals and rewards', null, settingsForm(HF ? H : L));
  }

  function boostCard() {
    const s = D.settings, e = D.econ || {};
    const qrImg = s.gcash_qr ? el('img', { src: API + (API.includes('?') ? '&' : '?') + 'app=hearnify&op=qr&t=' + Date.now(), alt: 'GCash QR', class: 'cx-qr' }) : el('div', { class: 'cx-qr none' }, icon('qr'), 'No QR yet');
    const file = el('input', { type: 'file', accept: 'image/png,image/jpeg,image/webp', 'aria-label': 'GCash QR image' });
    const up = el('button', { class: 'cx-btn', type: 'button' }, icon('qr'), 'Upload QR');
    up.addEventListener('click', () => act(up, async () => { if (!file.files[0]) throw new Error('Choose the QR image first.'); const fd = new FormData(); fd.append('qr', file.files[0]); D = await call('qr_upload', null, fd); render(); }));
    const rm = s.gcash_qr ? el('button', { class: 'cx-btn ghost danger', type: 'button', text: 'Remove', on: { click: (ev) => act(ev.currentTarget, async () => { D = await post('qr_remove', {}); render(); }) } }) : null;
    const F = [
      ['boost_on', 'Boost is on', 'chk', 'Off hides the boost from the Hearn Cash page (boosts already bought keep running).'],
      ['boost_mode', 'How players get it', 'sel', '', [['pay', 'Pay with GCash'], ['task', 'Watch ads + bonus tasks']]],
      ['boost_mult', 'Multiplier', 'num', '5 = five times the running rate.', '0.1'],
      ['boost_days', 'Paid boost lasts (days)', 'num', ''],
      ['boost_price_php', 'Price (₱)', 'num', '₱60 = $1.', '0.01'],
      ['boost_cap_pct', 'Most extra a paid boost pays (% of price)', 'num', '90 = it can never cost more than it brings.'],
      ['gcash_name', 'GCash account name', 'txt', ''],
      ['gcash_number', 'GCash number', 'txt', ''],
      ['boost_task_ads', 'Task mode — ads', 'num', ''],
      ['boost_task_tasks', 'Task mode — bonus tasks', 'num', ''],
      ['boost_task_value', 'Task mode — lasts', 'num', ''],
      ['boost_task_unit', 'Task mode — unit', 'sel', '', [['minutes', 'Minutes'], ['hours', 'Hours'], ['days', 'Days'], ['weeks', 'Weeks']]],
      ['boost_task_per_day', 'Task boosts per day', 'num', ''],
    ];
    const pay = e.pay || {};
    const checks = el('div', { class: 'cx-checks' },
      el('div', { class: 'cx-check ' + (pay.ok ? 'ok' : 'bad') }, icon(pay.ok ? 'ok' : 'warn'), el('p', {},
        el('b', { text: 'Paid boost: ' + (pay.ok ? 'can never cost more than its price' : 'its cap is above its price') }),
        el('span', { text: 'A boosted player could want ' + n0(pay.want_hc) + ' HC extra in ' + n0(s.boost_days) + ' days; the boost pays at most ' + n0(pay.cap_hc) + ' HC of its ' + n0(pay.price_hc) + ' HC price.' }))),
      el('div', { class: 'cx-check ok' }, icon('ok'), el('p', {},
        el('b', { text: 'Task boost: paid by its own ads' }),
        el('span', { text: 'It pays at most what its ' + n0(s.boost_task_ads) + ' ads + ' + n0(s.boost_task_tasks) + ' tasks bring (' + n0(e.task && e.task.cap_hc) + ' HC).' }))));
    return card('Boost ×' + n2(s.boost_mult), 'GCash payments are checked by hand below; a task boost starts by itself. Only session runs are boosted.', checks,
      el('div', { class: 'cx-qrrow' }, qrImg, el('div', { class: 'cx-stack' }, el('b', { text: 'GCash QR players pay to' }), el('span', { class: 'cx-muted', text: 'PNG, JPG or WebP up to 4 MB. Shown inside the app only.' }), el('div', { class: 'cx-acts' }, file, up, rm))),
      settingsForm(F));
  }

  function ordersCard() {
    const rows = D.orders || [];
    if (!rows.length) return card('Boost payments', 'GCash payments players sent for the boost.', el('p', { class: 'cx-muted', text: 'No payments yet.' }));
    const table = el('table', { class: 'cx-table' },
      el('thead', {}, el('tr', {}, ['Player', 'Amount', 'GCash ref.', 'Proof', 'Sent', 'Status', ''].map((h) => el('th', { text: h })))),
      el('tbody', {}, rows.map((o) => {
        const name = (o.first_name || 'Listener') + (o.username ? ' @' + o.username : '');
        const proof = o.proof ? el('a', { href: API + (API.includes('?') ? '&' : '?') + 'app=hearnify&op=proof&id=' + o.id, target: '_blank', rel: 'noopener' }, icon('ext'), 'View') : el('span', { class: 'cx-muted', text: '—' });
        const acts = o.status === 'pending' ? el('div', { class: 'cx-acts' },
          el('button', { class: 'cx-btn pri sm', type: 'button', text: 'Approve', on: { click: (e) => act(e.currentTarget, async () => { D = await post('order', { id: o.id, decision: 'approve' }); render(); }) } }),
          el('button', { class: 'cx-btn ghost danger sm', type: 'button', text: 'Decline', on: { click: (e) => act(e.currentTarget, async () => {
            const note = prompt('Reason shown to the player (optional):', 'Payment not found'); if (note === null) return;
            D = await post('order', { id: o.id, decision: 'decline', note }); render(); }) } })) : el('span', { class: 'cx-muted', text: o.note || '' });
        return el('tr', {}, el('td', {}, el('b', { text: name }), el('small', { text: 'TG ' + (o.telegram_id || '') })),
          el('td', { text: (o.currency === 'USD' ? '$' : '₱') + n2(o.amount) }), el('td', { class: 'mono', text: o.reference }), el('td', {}, proof),
          el('td', { text: when(o.created_at) }), el('td', {}, el('span', { class: 'cx-st ' + o.status, text: o.status })), el('td', {}, acts));
      })));
    return card('Boost payments', D.orders_pending ? D.orders_pending + ' waiting for you. Check the GCash reference in your GCash history, then approve.' : 'All checked.', el('div', { class: 'cx-scroll' }, table));
  }

  function batchesCard() {
    const rows = D.batches || [];
    if (!rows.length) return null;
    return card('Convert all history', null, el('div', { class: 'cx-scroll' }, el('table', { class: 'cx-table' },
      el('thead', {}, el('tr', {}, ['#', 'Rate', 'Players', HF ? 'Hearn Cash' : 'Waiz Cash', 'Points', 'Left for support', 'Status', 'Started', 'By'].map((h) => el('th', { text: h })))),
      el('tbody', {}, rows.map((b) => el('tr', {},
        el('td', { text: '#' + b.id }), el('td', { text: (HF ? n0(Number(b.rate_cash) / 0.06) + ' HC' : n0(b.rate_cash) + ' WC') + ' = ' + n0(b.rate_points) }), el('td', { text: n0(b.users) }),
        el('td', { text: HF ? n0(Number(b.cash_total) / 0.06) + ' HC (' + peso(b.cash_total) + ')' : n2(b.cash_total) + (Number(b.held_total) > 0 ? ' (' + n2(b.held_total) + ' held)' : '') }),
        el('td', { text: n0(b.points_total) }), el('td', { text: n2(b.skipped_total) }), el('td', {}, el('span', { class: 'cx-st ' + b.status, text: b.status })),
        el('td', { text: when(b.started_at) }), el('td', { text: b.actor })))))));
  }

  load();
})();

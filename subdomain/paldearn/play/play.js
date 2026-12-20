// Pald Earn in the browser (2026-12-16): this site's module for the shared client (shared/web-play/client/core.js).
// It adds Pald Earn's look, the Memory Match round, the wallet (Points → Gold → Blue, cash-out) and support.
// Same quotes and rules as the Mini App's wallet; nothing here decides an amount. Strict CSP: no inline styles.
// The earlier stand-alone client is archived in waiz-data/maintenance-20261216/archive/subdomain/paldearn/play/.
const IMG = '/assets/img/';

/** Card faces, drawn here (24×24 strokes) so a flip costs no image request. */
const SYM = {
  gem: 'M6 4h12l3 5-9 11L3 9zM3 9h18M9 4l3 5 3-5M12 20 9 9m3 11 3-11',
  coin: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v10M15 9.5c-.6-1-1.7-1.5-3-1.5-1.7 0-3 .9-3 2s1.3 1.7 3 2 3 .9 3 2-1.3 2-3 2c-1.3 0-2.5-.5-3-1.5',
  crown: 'M3 8l4.5 4L12 5l4.5 7L21 8l-2 11H5zM5 19h14',
  star: 'M12 3.3l2.6 5.4 5.9.8-4.3 4.1 1 5.9-5.2-2.8-5.2 2.8 1-5.9-4.3-4.1 5.9-.8z',
  bolt: 'M13 2 4 14h7l-1 8 9-12h-7z',
  heart: 'M12 20s-7.5-4.6-9-9.3C1.9 7.4 4.1 4.5 7.2 4.5c2 0 3.4 1.1 4.8 2.9 1.4-1.8 2.8-2.9 4.8-2.9 3.1 0 5.3 2.9 4.2 6.2-1.5 4.7-9 9.3-9 9.3z',
  rocket: 'M12 2c3 2.4 4.5 5.6 4.5 9.5V16h-9v-4.5C7.5 7.6 9 4.4 12 2zM7.5 13 4.5 16v3l3-1.5M16.5 13l3 3v3l-3-1.5M10 20h4M12 9.5h.01',
  clover: 'M12 12c-2.8-2.8-6.5-3-6.5-.2S9 14.5 12 12zm0 0c2.8-2.8 3-6.5.2-6.5S9.5 9 12 12zm0 0c2.8 2.8 6.5 3 6.5.2S15 9.5 12 12zm0 0c-2.8 2.8-3 6.5-.2 6.5s2.7-3.5.2-6.5zM12 12l3.5 9',
  key: 'M14.5 9.5a5 5 0 1 0-4.9 6.1L12 18h2.5v2.5H17V23h3.5v-3.5l-6.3-6.3a5 5 0 0 0 .3-3.7zM7.5 8.5h.01',
  moon: 'M20 14.5A8.5 8.5 0 0 1 9.5 4a8.5 8.5 0 1 0 10.5 10.5z',
};
const svg = (name) => `<svg class="mm-sym" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="${SYM[name] || ''}"/></svg>`;

export default function paldearn(c) {
  const { esc, $, $$, icon, call, toast, nf, busy, dialog, dlgHead, ask, message, askEmail, EMAIL_CODES, when, sleep, meters } = c;
  const blue = (micro) => (Number(micro || 0) / 1e6).toLocaleString(undefined, { maximumFractionDigits: 2 });
  const usd = (micro) => '$' + (Number(micro || 0) / 1e8).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const minor = (n, cur) => (cur === 'PHP' ? '₱' : cur === 'USD' ? '$' : (cur || '') + ' ') + (Number(n || 0) / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  // The weekly cash-out allowance is kept in pesos. The wallet shows it in dollars like its tiers (the Mini App's rule for
  // USD players); a quote shows it in the payout's own currency, so a peso cash-out reads in pesos throughout.
  const week = (php, a, cur = 'USD') => cur === 'PHP'
    ? '₱' + (Number(php) || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })
    : '$' + (Math.round((Number(php) || 0) / (Number(a?.php_per_usd) || 60) * 100) / 100).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const mname = (m) => (m === 'TON' ? 'USDT on TON' : String(m || ''));

  // ------------------------------------------------------------------------------------------- Memory Match
  function mountMemory(stage, run, ctx) {
    const n = run.cards || 12, three = Number(run.stars?.['3'] ?? 9), two = Number(run.stars?.['2'] ?? 13);
    let moves = 0, found = 0, wait = false, gone = false, last = 0;
    stage.innerHTML = `<div class="mm">
        <div class="mm-grid" role="group" aria-label="Cards">${Array.from({ length: n }, (_, i) => `<button type="button" class="mm-card" data-i="${i}" aria-label="Card ${i + 1}, face down">
          <span class="mm-in"><span class="mm-back" aria-hidden="true"><img src="${IMG}logo.webp" alt="" width="36" height="36"></span><span class="mm-face"></span></span></button>`).join('')}</div>
        <p class="pp-say" role="status" aria-live="polite">Find the ${n / 2} pairs. Fewer moves, more stars.</p></div>`;
    const say = $('.pp-say', stage);
    const stars = () => (moves <= three ? 3 : moves <= two ? 2 : 1);
    const hud = () => ctx.hud({ label: `Pairs ${found / 2} of ${n / 2}`, value: '★'.repeat(stars()) + '☆'.repeat(3 - stars()) + ` · ${moves} moves`, p: found / n });
    const face = (btn, sym) => { const f = $('.mm-face', btn); f.className = 'mm-face s-' + sym; f.innerHTML = svg(sym); btn.setAttribute('aria-label', `Card ${Number(btn.dataset.i) + 1}, ${sym}`); };
    const down = (btn) => { btn.classList.remove('up'); btn.setAttribute('aria-label', `Card ${Number(btn.dataset.i) + 1}, face down`); };
    async function flip(btn) {
      if (wait || gone || btn.classList.contains('up') || btn.classList.contains('found')) return;
      wait = true;
      const gap = 170 - (performance.now() - last);   // the server spaces flips 150 ms apart
      if (gap > 0) await sleep(gap);
      let res = null;
      try { res = await ctx.step({ card: Number(btn.dataset.i) }); }
      catch (e) {
        wait = false;
        if (gone || e.code === 'TOO_FAST') return;
        if (e.code === 'BAD_REQUEST') { say.textContent = e.message; return; }
        return ctx.fail(e);
      }
      if (gone) return;
      last = performance.now();
      face(btn, res.symbol); btn.classList.add('up');
      moves = res.moves;
      if (res.pair === null || res.pair === undefined) { hud(); wait = false; return; }
      const other = $(`.mm-card[data-i="${res.other}"]`, stage);
      if (res.pair) {
        [btn, other].forEach((b) => b?.classList.add('found'));
        found += 2; hud();
        say.textContent = found === n ? 'All pairs found!' : 'A pair!';
        wait = false;
        if (res.finished) { await sleep(700); if (!gone) ctx.done(res); }
        return;
      }
      hud();
      say.textContent = 'Not a pair. Remember where they are.';
      await sleep(800);
      if (gone) return;
      [btn, other].forEach((b) => b && down(b));
      wait = false;
    }
    $$('.mm-card', stage).forEach((b) => b.addEventListener('click', () => flip(b)));
    hud();
    $('.mm-card', stage)?.focus({ preventScroll: true });
    return () => { gone = true; };
  }

  // ---------------------------------------------------------------------------------------------- the wallet
  const STATUS = { requested: ['In queue', 'warn'], under_review: ['Being checked', 'warn'], approved: ['Approved', 'warn'], processing: ['Sending', 'warn'],
                   paid: ['Paid', 'ok'], rejected: ['Declined (Blue returned)', 'bad'], cancelled: ['Cancelled (Blue returned)', ''], refunded: ['Refunded', ''], failed: ['Retrying', 'warn'] };

  async function wallet(main) {
    const [w, r] = await Promise.all([call('wallet'), call('redeem')]);
    draw(main, w, r);
  }
  const again = async (main) => { await wallet(main); c.refresh().catch(() => {}); };

  function draw(main, w, r) {
    const b = w.balances || {}, rules = w.money_rules || {}, a = w.allowance || {};
    const cash = (r.catalog?.options || []).filter((o) => o.cat === 'cash' && o.active !== false);
    const ph = !!r.ph, rate = Number(r.php_fx?.rate_million || 0) / 1e6;
    const dests = w.wallets || [];
    const minPts = Number(rules.min_points || 10000), minGold = Number(rules.min_gold_milli || 1000000);
    const p2g = Number(rules.points_to_gold_milli || 10), g2b = Number(rules.gold_milli_to_blue_micro || 10);
    const pts = Number(b.points || 0), gold = Number(b.gold || 0);   // ledger units: Points, Gold milli
    main.innerHTML = `<div class="wz-view-title"><div><h1 tabindex="-1">Wallet</h1><p class="muted small">Points → Gold → Blue · 100 Blue = US$1.</p></div></div>
      <div class="cols"><div>
        <section class="card hero" aria-labelledby="wb-l"><img class="hero-icon" src="${IMG}icon-bluediamond.webp" alt="" width="52" height="52">
          <span class="eyebrow" id="wb-l">Blue (cash)</span>
          <div class="hero-amt"><b class="num">${esc(blue(b.blue))}</b><span>Blue</span></div>
          <p class="muted small">≈ ${esc(usd(b.blue))}${w.held_blue ? ' · ' + esc(blue(w.held_blue)) + ' Blue waiting in requests' : ''}</p></section>
        <section class="card" aria-labelledby="cv-h"><h2 id="cv-h">${icon('refresh')} Convert</h2>
          <div class="cv-row"><img src="${IMG}icon-xp.webp" alt="" width="34" height="34"><div class="grow"><b>Points → Gold</b><span class="muted small num">${nf(pts)} Points · ${nf(minPts)} Points = ${nf(minPts * p2g / 1000)} Gold</span></div>
            <button class="btn small" data-cv="points" ${pts >= minPts ? '' : 'disabled'}>Convert</button></div>
          <div class="cv-row"><img src="${IMG}icon-golddiamond.webp" alt="" width="34" height="34"><div class="grow"><b>Gold → Blue</b><span class="muted small num">${nf(gold / 1000, 3)} Gold · ${nf(minGold / 1000)} Gold = ${nf(minGold * g2b / 1e6)} Blue</span></div>
            <button class="btn small" data-cv="gold" ${gold >= minGold ? '' : 'disabled'}>Convert</button></div></section>
        <section class="card" aria-labelledby="co-h"><h2 id="co-h">${icon('wallet')} Cash out</h2>
          ${allowance(a)}
          ${cash.length ? `<div class="options" role="group" aria-label="Cash amounts">${cash.map((o) => {
            const can = Number(b.blue || 0) >= Number(o.blue) * 1e6;
            const php = o.php || (rate > 0 ? Math.round(o.usd * rate) : 0);
            return `<button type="button" data-blue="${esc(o.blue)}" ${can ? '' : 'disabled'}><b>${ph && php ? '₱' + nf(php) : '$' + esc(o.usd)}</b><small class="num">${nf(o.blue)} Blue${ph && php ? ' · $' + esc(o.usd) : ''}</small></button>`; }).join('')}</div>`
            : '<p class="muted">Cash amounts are paused right now.</p>'}
          <p class="muted small">Smallest cash-out ${esc(blue(rules.min_withdraw_micro || 100000000))} Blue (${esc(usd(rules.min_withdraw_micro || 100000000))}). The fee and what you receive are shown before you confirm.</p>
        </section>
      </div><div>
        <section class="card" aria-labelledby="ds-h"><h2 id="ds-h">${icon('user')} Payout destination</h2>
          ${dests.length ? `<ul class="list">${dests.map((x) => `<li><span class="thumb">${icon('wallet')}</span><span class="grow"><span class="t">${esc(mname(x.method))} · ${esc(x.masked || '')}</span><span class="m">${esc(x.account_name || '')}</span></span>
              <button class="btn ghost small" data-rm="${esc(x.id)}" aria-label="Remove ${esc(mname(x.method))} ${esc(x.masked || '')}">Remove</button></li>`).join('')}</ul>` : '<p class="muted">Add where your money should go.</p>'}
          <details class="add" ${dests.length ? '' : 'open'}><summary class="btn ghost small">Add a destination</summary>
            <form id="add-dest" class="form" novalidate>
              <label class="field">Method<select name="method" required>${Object.entries(w.methods || {}).filter(([, on]) => on).map(([m]) => `<option value="${esc(m)}">${esc(mname(m))}</option>`).join('')}</select></label>
              <label class="field">Account number or address<input name="account" required autocomplete="off" maxlength="120"></label>
              <label class="field">Account name<input name="name" required autocomplete="name" maxlength="80"></label>
              <button class="btn small">Save destination</button></form></details></section>
        <section class="card" aria-labelledby="rq-h"><h2 id="rq-h">${icon('history')} Your requests</h2>${requests(w.withdrawals || [])}</section>
      </div></div>`;
    meters(main);
    $$('[data-cv]', main).forEach((btn) => btn.addEventListener('click', () => convert(main, btn.dataset.cv, btn.dataset.cv === 'points' ? pts : gold, rules)));
    $$('[data-rm]', main).forEach((btn) => btn.addEventListener('click', busy(btn, async () => {
      if (!(await ask('Remove this destination?', 'You can add it again any time.', 'Remove', 'Keep', { danger: true }))) return;
      await call('wallet.remove', { id: btn.dataset.rm }); toast('Destination removed.'); await wallet(main);
    })));
    const form = $('#add-dest', main);
    form?.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const btn = $('button', form);
      busy(btn, async () => {
        const f = new FormData(form);
        await call('wallet.save', { method: f.get('method'), account: String(f.get('account') || '').trim(), name: String(f.get('name') || '').trim() });
        toast('Destination saved.'); await wallet(main);
      })();
    });
    $$('.options button', main).forEach((btn) => btn.addEventListener('click', () => {
      if (!dests.length) { toast('Save a payout destination first.'); $('#add-dest input[name=account]', main)?.focus(); return; }
      if (dests.length === 1) return review(main, Number(btn.dataset.blue) * 1e6, dests[0]);
      pickDest(dests, (d) => review(main, Number(btn.dataset.blue) * 1e6, d));
    }));
    $$('[data-cancel]', main).forEach((btn) => btn.addEventListener('click', busy(btn, async () => {
      if (!(await ask('Cancel this request?', 'The Blue returns to your balance.', 'Cancel request', 'Keep it', { danger: true }))) return;
      await call('withdraw.cancel', { id: btn.dataset.cancel }); toast('Request cancelled. Your Blue is back.'); await again(main);
    })));
  }

  function allowance(a) {
    if (!a || a.unavailable) return '';
    if (a.unlimited) return '<p class="muted small">No weekly cash-out limit applies to your account.</p>';
    const used = Math.max(0, Number(a.used_php || 0)), lim = Math.max(0, Number(a.limit_php || 0));
    return `<div class="allow"><div class="row spread"><span class="small">Left this week <b class="num">${esc(week(a.left_php, a))}</b></span><span class="muted small num">of ${esc(week(lim, a))}</span></div>
      <div class="meter" data-m="${lim > 0 ? Math.min(1, used / lim) : 1}"><i></i></div>
      <p class="muted small">Counted on what is sent after the fee. Opens again ${esc(when(a.resets_at))}.</p></div>`;
  }

  function pickDest(dests, done) {
    const d = dialog(`${dlgHead('Send to which destination?')}<ul class="menu-list">${dests.map((x, i) => `<li><button type="button" data-k="${i}">${icon('wallet')}<span>${esc(mname(x.method))} · ${esc(x.masked || '')}</span>${icon('chevron', 'sm')}</button></li>`).join('')}</ul>`, { label: 'Choose destination' });
    $$('[data-k]', d).forEach((b) => b.addEventListener('click', () => { d.close(); done(dests[Number(b.dataset.k)]); }));
  }

  /** Points or Gold → the next asset: an exact quote first, then the person confirms it. */
  function convert(main, asset, have, rules) {
    const isPts = asset === 'points';
    const min = isPts ? Number(rules.min_points || 10000) : Number(rules.min_gold_milli || 1000000);
    const per = isPts ? Number(rules.points_to_gold_milli || 10) : Number(rules.gold_milli_to_blue_micro || 10);
    const show = (v) => (isPts ? nf(v) + ' Points' : nf(v / 1000, 3) + ' Gold');
    const gives = (v) => (isPts ? nf(v * per / 1000, 3) + ' Gold' : nf(v * per / 1e6, 2) + ' Blue');
    const d = dialog(`${dlgHead(isPts ? 'Convert Points to Gold' : 'Convert Gold to Blue')}
      <form class="form" id="cv" novalidate>
        <label class="field">${isPts ? 'Points' : 'Gold'} to convert<input name="n" inputmode="decimal" autocomplete="off" value="${isPts ? Math.floor(have) : Math.floor(have) / 1000}"></label>
        <p class="muted small">You have ${esc(show(have))}. The smallest conversion is ${esc(show(min))}.</p>
        <p class="note" data-prev role="status"></p>
        <div class="grid two"><button class="btn ghost" type="button" data-close>Cancel</button><button class="btn" data-go>Get exact amount</button></div></form>`, { label: 'Convert' });
    const f = $('#cv', d), prev = $('[data-prev]', d), inp = $('input', f), go = $('[data-go]', f);
    const amount = () => { const v = Number(String(inp.value).replace(/[, ]/g, '')); return Number.isFinite(v) ? (isPts ? Math.floor(v) : Math.round(v * 1000)) : 0; };
    const sync = () => { const v = amount(); prev.textContent = v >= min && v <= have ? `${show(v)} → ${gives(v)}` : v > have ? 'That is more than you have.' : `At least ${show(min)}.`; };
    inp.addEventListener('input', sync); sync();
    go.dataset.busy = 'Getting the amount…';
    f.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const v = amount();
      if (v < min || v > have) return sync();
      busy(go, async () => {
        const q = await call('quote', { kind: 'convert', asset, amount: v });
        const x = q.details || {};
        d.innerHTML = `${dlgHead('Confirm the conversion')}<dl class="facts"><dt>You give</dt><dd>${esc(show(Number(x.debit)))}</dd>
          <dt class="total">You get</dt><dd class="total">${esc(isPts ? nf(Number(x.credit) / 1000, 3) + ' Gold' : nf(Number(x.credit) / 1e6, 2) + ' Blue')}</dd></dl>
          <p class="muted small">This price is held for ${Math.round((q.expires_in || 300) / 60)} minutes.</p>
          <div class="grid two"><button class="btn ghost" data-close>Cancel</button><button class="btn" id="cv-ok">Convert</button></div>`;
        $$('[data-close]', d).forEach((bt) => bt.addEventListener('click', () => d.close()));
        const ok = $('#cv-ok', d);
        ok.dataset.busy = 'Converting…';
        ok.addEventListener('click', busy(ok, async () => { await call('quote.confirm', { id: q.id }); d.close(); toast('Converted.'); await again(main); }));
      })();
    });
  }

  /** Quote → review → confirm, with the receipt email asked only when needed (same rules as the Mini App). */
  async function review(main, micro, dest, extra = {}) {
    let q;
    try { q = await call('quote', { kind: 'withdraw', amount: String(micro), wallet_id: dest.id, ...extra }); }
    catch (e) {
      if (EMAIL_CODES.includes(e.code)) return askEmail(e, (email, sure) => review(main, micro, dest, { receipt_email: email, receipt_email_ok: sure }), String(extra.receipt_email || ''));
      const det = e.payload?.detail;
      return message(e.payload?.reason === 'WEEKLY_LIMIT' ? 'Weekly limit reached' : 'Cannot cash out this amount', e.message + (det?.resets_at && !/opens again/i.test(e.message) ? ` It opens again ${when(det.resets_at)}.` : ''));
    }
    const x = q.details || {};
    const d = dialog(`${dlgHead('Check before you confirm')}
      <dl class="facts"><dt>Amount</dt><dd>${esc(minor(x.gross_minor ?? x.payout_minor, x.currency))}</dd>
        <dt>Fee${x.fee_percent != null ? ' (' + esc(x.fee_percent) + '%)' : ''}</dt><dd>${x.fee_minor ? '−' + esc(minor(x.fee_minor, x.currency)) : 'None'}</dd>
        <dt class="total">You receive</dt><dd class="total">${esc(minor(x.payout_minor, x.currency))}</dd>
        <dt>From your balance</dt><dd class="num">${esc(blue(x.debit))} Blue</dd>
        <dt>To</dt><dd>${esc(mname(x.method || dest.method))} ${esc(x.masked || dest.masked || '')}</dd>
        ${x.allowance && !x.allowance.unlimited ? `<dt>Left this week after this</dt><dd>${esc(week(x.allowance.after_php, x.allowance, x.currency))}</dd>` : ''}</dl>
      <p class="muted small">This quote is held for ${Math.round((q.expires_in || 300) / 60)} minutes.</p>
      <div class="grid two"><button class="btn ghost" data-close>Not now</button><button class="btn" id="dlg-ok">Confirm cash-out</button></div>`, { label: 'Confirm cash-out' });
    const ok = $('#dlg-ok', d);
    ok.dataset.busy = 'Sending…';
    ok.addEventListener('click', busy(ok, async () => {
      try { await call('quote.confirm', { id: q.id }); }
      catch (e) {
        const why = e.payload?.reason;
        if (why === 'QUOTE_STALE' || why === 'QUOTE_EXPIRED') { d.close(); throw e; }
        if (!['NETWORK', 'SERVER'].includes(e.code)) throw e;
        // The answer was lost: ask once more with the same quote (the server answers a repeat with the stored result).
        await sleep(1200);
        try { await call('quote.confirm', { id: q.id }); }
        catch (e2) { if (!['NETWORK', 'SERVER'].includes(e2.code)) throw e2; d.close(); toast('We could not confirm the answer. Check "Your requests" before trying again.', 'bad'); await again(main); return; }
      }
      d.close(); toast('Cash-out requested. Your receipt is on its way by email.'); await again(main);
    }));
  }

  function requests(rows) {
    if (!rows.length) return '<p class="muted">No cash-out requests yet.</p>';
    return `<ul class="list">${rows.slice(0, 30).map((x) => {
      const [label, tone] = STATUS[x.status] || [String(x.status || ''), ''];
      const amount = x.payout_minor != null ? minor(x.payout_minor, x.currency) : '';
      return `<li><span class="thumb">${icon('wallet')}</span><span class="grow"><span class="t">${esc(amount)} · ${esc(mname(x.method))}</span>
        <span class="m">${esc(when(x.created_at))}${x.blue_micro ? ' · ' + esc(blue(x.blue_micro)) + ' Blue' : ''}</span></span>
        <span class="row nowrap"><span class="tag ${tone}">${esc(label)}</span>${x.status === 'requested' && x.public_id ? `<button class="btn ghost small" data-cancel="${esc(x.public_id)}">Cancel</button>` : ''}</span></li>`; }).join('')}</ul>`;
  }

  // ------------------------------------------------------------------------------- balance history & support
  // The Mini App's History names (English; the browser client is English-only for now).
  const KIND = { game_chest: 'Chest opened', game_irons: 'Irons from a game', ad_bonus: 'Ad bonus', welcome: 'Welcome gift', checkin: 'Daily check-in',
    daily_mission: 'Daily goals', weekly_mission: 'Weekly goals', ranking_award: 'Ranking prize', league_award: 'League prize', team_award: 'Piggy Boink share',
    piggy_award: 'Piggy Boink share', referral_commission: 'Invite bonus', referral_level: 'Irons from an invite', convert: 'Converted', shop: 'Shopoints',
    withdrawal_hold: 'Withdrawal requested', withdrawal_refund: 'Withdrawal returned', withdrawal_paid: 'Withdrawal paid', admin_adjustment: 'Adjustment',
    wheel_prize: 'Spin Wheel prize', wheel_jackpot: 'Wheel jackpot', partner_task: 'Bonus task',
    obs_mining: 'Obsidian mining', obs_boost: 'Mining boost ×5', obs_convert: 'Converted to Obsidian', obs_withdrawal_hold: 'USDT withdrawal requested',
    obs_withdrawal_refund: 'USDT withdrawal returned', obs_withdrawal_paid: 'USDT withdrawal paid' };
  const ASSET = { blue: ['Blue', 6], gold: ['Gold', 3] };
  /** An exact ledger amount (integer string in the asset's smallest unit), formatted without floating point. */
  function amountOf(asset, raw) {
    const [name, digits] = ASSET[asset] || [String(asset).replaceAll('_', ' ').replace(/^./, (s) => s.toUpperCase()), 0];
    try {
      let v = BigInt(String(raw || 0)); const neg = v < 0n; if (neg) v = -v;
      const f = 10n ** BigInt(digits), whole = v / f, rest = v % f;
      const txt = new Intl.NumberFormat().format(whole) + (rest ? '.' + String(rest).padStart(digits, '0').replace(/0+$/, '') : '');
      return { neg, text: `${neg ? '−' : '+'}${txt} ${name}` };
    } catch { return { neg: false, text: String(raw) }; }
  }
  const history = {
    label: 'All balances',
    async render(box, api, before = 0, list = null) {
      const d = await call('history', before ? { before } : {});
      const rows = Array.isArray(d.transactions) ? d.transactions : [];
      const items = rows.map((x) => {
        const amounts = Object.entries(x.deltas || {}).filter(([, v]) => String(v) !== '0').map(([k, v]) => amountOf(k, v));
        return `<li><span class="thumb">${icon('history')}</span><span class="grow"><span class="t">${esc(KIND[x.kind] || String(x.kind || 'Activity').replaceAll('_', ' '))}</span><span class="m">${esc(when(x.created_at))} · #${esc(x.id)}</span></span>
          <span class="amts">${amounts.map((m) => `<b class="amt ${m.neg ? 'minus' : 'plus'} num">${esc(m.text)}</b>`).join('')}</span></li>`;
      }).join('');
      if (list) list.insertAdjacentHTML('beforeend', items);
      else { box.innerHTML = rows.length ? `<ul class="list" data-tx>${items}</ul>` : '<p class="muted">Nothing here yet.</p>'; list = $('[data-tx]', box); }
      $('[data-more]', box)?.remove();
      if (rows.length === 30 && list) {
        list.insertAdjacentHTML('afterend', '<button class="btn ghost block" data-more>Show older</button>');
        const more = $('[data-more]', box);
        more.addEventListener('click', busy(more, () => history.render(box, api, Number(rows[rows.length - 1].id), list)));
      }
    },
  };

  const support = {
    label: 'Help & support',
    async render(main) {
      const d = await call('support');
      main.innerHTML = `<div class="wz-view-title"><div><h1 tabindex="-1">Help & support</h1><p class="muted small">Our team answers here. Never share passwords or codes.</p></div></div>
        <div class="cols"><div><form class="card form" id="tk" novalidate><h2>${icon('help')} Ask for help</h2>
          <label class="field">Subject<input name="subject" required minlength="3" maxlength="120"></label>
          <label class="field">What happened?<textarea name="message" required minlength="10" maxlength="2000"></textarea></label>
          <button class="btn block">Send</button><p class="muted small">Up to five requests a day.</p></form></div>
        <div><section class="card"><h2>${icon('history')} Your requests</h2>${(d.tickets || []).length ? `<ul class="list">${d.tickets.map((t) => `<li><span class="grow"><span class="t">${esc(t.subject)}</span><span class="m">${esc(when(t.created_at))}</span>${t.reply ? `<span class="m reply">${esc(t.reply)}</span>` : ''}</span>
            <span class="tag ${t.status === 'open' ? 'warn' : 'ok'}">${esc(t.status === 'open' ? 'Open' : 'Answered')}</span></li>`).join('')}</ul>` : '<p class="muted">No requests yet.</p>'}</section></div></div>`;
      const f = $('#tk', main), btn = $('button', f);
      btn.dataset.busy = 'Sending…';
      f.addEventListener('submit', (ev) => {
        ev.preventDefault();
        busy(btn, async () => { const x = new FormData(f); await call('support.send', { subject: String(x.get('subject') || '').trim(), message: String(x.get('message') || '').trim() }); toast('Sent. We will answer here.'); await support.render(main); })();
      });
    },
  };

  return {
    assets: { points: { label: 'Points', div: 1, dec: 0 } },
    guestArt: IMG + 'scene-1280.webp',
    tagline: 'Play quick games. Collect Points. Cash out in Blue.',
    guestLead: 'Memory Match, daily and weekly missions and sponsored rewards — on any computer or phone.',
    unitName: 'Points',
    headline(b) {
      const p = Number(b.points || 0);
      return { icon: IMG + 'icon-xp.webp', raw: p, value: nf(p, 0), format: (v) => nf(Math.round(v), 0), unit: 'Points', short: 'pts',
        sub: [{ icon: IMG + 'icon-golddiamond.webp', text: nf(b.gold || 0, 3) + ' Gold' }, { icon: IMG + 'icon-bluediamond.webp', text: nf(b.blue || 0, 2) + ' Blue' }] };
    },
    missionArt: { runs: IMG + 'icon-practice-v2.webp', score: IMG + 'icon-league-star.webp', sponsor: IMG + 'icon-chest-open.webp', days: IMG + 'icon-daily-checkin.webp', perfect: IMG + 'icon-trophy-v2.webp' },
    activity: {
      name: 'Memory Match', icon: IMG + 'icon-practice-v2.webp', cta: 'Start round',
      blurb: 'Twelve cards, six pairs. Find them all in as few moves as you can.',
      rules: ['Flip two cards per move. A pair stays face up.', 'Nine moves or fewer: three stars. Thirteen or fewer: two stars.', 'Stars count for missions and add Points to the round reward.'],
      scoreText: (r) => `${r.score} star${r.score === 1 ? '' : 's'}`,
      mount: mountMemory,
      result: (res) => ({ title: res.stars === 3 ? 'Perfect memory!' : 'Round complete', big: `${res.stars} ★`, sub: `All pairs found in ${res.moves} moves.`,
        art: `<div class="stars" role="img" aria-label="${res.stars} of 3 stars">${[1, 2, 3].map((k) => icon('star', k <= res.stars ? 'on' : '')).join('')}</div>` }),
    },
    wallet,
    history,
    support,
  };
}

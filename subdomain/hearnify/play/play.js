// Hearnify in the browser (2026-12-16): this site's module for the shared client (shared/web-play/client/core.js).
// It adds Hearnify's look, the Pulse Session round and the Hearn Cash wallet. Strict CSP: no inline styles or handlers.
const IMG = '/assets/img/';

export default function hearnify(c) {
  const { esc, $, $$, icon, call, toast, nf, busy, dialog, dlgHead, askEmail, EMAIL_CODES, sleep } = c;
  const hcFmt = (v) => new Intl.NumberFormat(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v) || 0);
  const wall = (s) => {
    const m = /^(\d{4})-(\d\d)-(\d\d)[ T](\d\d):(\d\d)/.exec(String(s || ''));
    return m ? new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
  };

  // -------------------------------------------------------------------------------------------- Pulse Session
  /**
   * Beats come at moments the server chose (sent with the round). A ring closes on the pad as each beat arrives: tap as
   * it meets the circle. Taps are kept here and sent once when the session ends; the server scores them on its schedule.
   */
  function mountPulse(stage, run, ctx) {
    const beats = [...(run.beats || [])].sort((a, b) => a - b);
    const L = run.length_ms || 42000, W = run.window_ms || 600, MAX = run.max_taps || 16, LEAD = 1200;
    const taps = [], caught = new Set();
    let raf = 0, gone = false, ended = false, sound = true;
    stage.innerHTML = `<div class="pp">
        <ol class="pp-dots" aria-label="Beats">${beats.map((_, i) => `<li aria-label="Beat ${i + 1}"></li>`).join('')}</ol>
        <div class="pp-wrap"><span class="pp-ring" aria-hidden="true"></span><span class="pp-ring2" aria-hidden="true"></span>
          <button class="pp-pad" type="button" aria-label="Tap on the beat (Space works too)"><img src="${IMG}icon-hearnify-pulse.webp" alt="" width="88" height="88"></button></div>
        <p class="pp-say" role="status" aria-live="polite">Get ready — tap when the ring meets the circle.</p>
        <div class="row center"><span class="muted small">Tap or press Space · ±${(W / 1000).toFixed(1)} s</span>
          <button type="button" class="link-btn small" data-snd aria-pressed="true">Sound on</button></div></div>`;
    const ring = $('.pp-ring', stage), ring2 = $('.pp-ring2', stage), pad = $('.pp-pad', stage), say = $('.pp-say', stage), dots = $$('.pp-dots li', stage);
    let ac = null;
    try { ac = new (window.AudioContext || window.webkitAudioContext)(); ac.resume?.().catch(() => {}); } catch { ac = null; }
    const t0 = performance.now();
    const now = () => performance.now() - t0;
    const queued = new Set();
    /** A short tone at a moment of the session (ms), scheduled on the audio clock. */
    function tone(at, freq, vol = 0.16) {
      if (!ac || !sound) return;
      try {
        const when = ac.currentTime + Math.max(0, (at - now()) / 1000);
        const o = ac.createOscillator(), g = ac.createGain();
        o.type = 'sine'; o.frequency.value = freq;
        g.gain.setValueAtTime(0.0001, when);
        g.gain.exponentialRampToValueAtTime(vol, when + 0.012);
        g.gain.exponentialRampToValueAtTime(0.0001, when + 0.18);
        o.connect(g).connect(ac.destination);
        o.start(when); o.stop(when + 0.22);
      } catch { /* sound is optional */ }
    }
    const ringAt = (el, b, t) => {
      const k = (b - t) / LEAD;
      if (k < -0.15 || k > 1) { el.classList.remove('on'); return; }
      el.classList.add('on');
      el.style.transform = `scale(${(1 + Math.max(0, k) * 1.5).toFixed(3)})`;
      el.style.opacity = String(Math.max(0, Math.min(1, 1.25 - Math.abs(k))).toFixed(3));
    };
    function frame() {
      if (gone || ended) return;
      const t = now();
      const open = beats.map((b, i) => [b, i]).filter(([b, i]) => !caught.has(i) && b + W >= t);
      ringAt(ring, open[0] ? open[0][0] : -1e9, t);
      ringAt(ring2, open[1] ? open[1][0] : -1e9, t);
      beats.forEach((b, i) => {
        if (!queued.has(i) && b - t < 350) { queued.add(i); tone(b, 520); }
        if (t > b + W && !caught.has(i)) dots[i].classList.add('miss');
      });
      ctx.hud({ p: Math.min(1, t / L), value: Math.max(0, Math.ceil((L - t) / 1000)) + ' s' });
      if (t >= L) return finish();
      raf = requestAnimationFrame(frame);
    }
    function tap(e) {
      if (ended || gone) return;
      e?.preventDefault?.();
      const t = Math.round(now());
      if (taps.length >= MAX) { say.textContent = 'That is the tap limit for this session.'; return; }
      taps.push(t);
      pad.classList.remove('hit'); void pad.offsetWidth; pad.classList.add('hit');
      // Same rule as the server, shown at once: a beat counts once, tapped within ±0.6 s.
      let best = -1, gap = Infinity;
      beats.forEach((b, i) => { const d = Math.abs(t - b); if (!caught.has(i) && d <= W && d < gap) { gap = d; best = i; } });
      if (best >= 0) {
        caught.add(best); dots[best].classList.remove('miss'); dots[best].classList.add('hit');
        say.textContent = gap <= 160 ? 'Perfect!' : 'Nice!';
        say.className = 'pp-say ok';
        tone(t, 880, 0.12);
      } else {
        say.textContent = 'Off the beat — wait for the ring.';
        say.className = 'pp-say';
      }
    }
    async function finish() {
      if (ended) return;
      ended = true;
      cancelAnimationFrame(raf);
      ring.classList.remove('on'); ring2.classList.remove('on');
      pad.disabled = true;
      say.className = 'pp-say';
      say.textContent = 'Session over. Scoring…';
      for (let attempt = 0; attempt < 5; attempt++) {
        try { const res = await ctx.step({ taps }); if (!gone) ctx.done(res); return; }
        catch (e) {
          if (gone) return;
          if (e.code === 'TOO_SOON') { await sleep(Math.min(4000, Number(e.detail?.wait_ms) || 1500) + 150); continue; }
          if (e.code === 'NETWORK' && attempt < 4) { await sleep(1500); continue; }
          return ctx.fail(e);
        }
      }
    }
    pad.addEventListener('pointerdown', tap);
    const onKey = (e) => { if ((e.code === 'Space' || e.key === ' ' || e.key === 'Enter') && !e.repeat && !e.altKey && !e.ctrlKey && !e.metaKey) tap(e); };
    document.addEventListener('keydown', onKey);
    const snd = $('[data-snd]', stage);
    snd.addEventListener('click', () => { sound = !sound; snd.setAttribute('aria-pressed', String(sound)); snd.textContent = sound ? 'Sound on' : 'Sound off'; });
    // A hidden tab stops the animation, not the session clock: the round still ends on time.
    const onVis = () => { if (!document.hidden && !ended && !gone) { cancelAnimationFrame(raf); raf = requestAnimationFrame(frame); } };
    document.addEventListener('visibilitychange', onVis);
    raf = requestAnimationFrame(frame);
    pad.focus({ preventScroll: true });
    return () => {
      gone = true; ended = true; cancelAnimationFrame(raf);
      document.removeEventListener('keydown', onKey); document.removeEventListener('visibilitychange', onVis);
      try { ac?.close(); } catch { /* ignore */ }
    };
  }

  // ---------------------------------------------------------------------------------------------- the wallet
  const STATUS = { pending: ['In review', 'warn'], processing: ['Sending', 'warn'], approved: ['Approved', 'warn'], queued: ['In queue', 'warn'], paid: ['Paid', 'ok'],
                   completed: ['Paid', 'ok'], rejected: ['Returned to you', 'bad'], cancelled: ['Cancelled', ''], refunded: ['Returned to you', 'bad'], failed: ['Retrying', 'warn'] };
  const ACC = { mobile: ['Mobile number', 'tel', 'tel', '09XXXXXXXXX'], email: ['PayPal email', 'email', 'email', 'name@example.com'], ton: ['USDT (TON) wallet address', 'text', 'text', 'UQ… or EQ…'] };

  async function wallet(main) {
    draw(main, await call('wallet'));
  }

  function draw(main, w) {
    const opts = w.options || [], methods = w.methods || [];
    const st = { php: null, method: methods[0]?.key || 'GCash' };
    const left = w.withdrawn_today ? 0 : (w.per_day || 1);
    main.innerHTML = `<div class="wz-view-title"><div><h1 tabindex="-1">Wallet</h1><p class="muted small">1,000 Hearn Cash = ${esc(w.unit?.label || '')} · withdrawals are checked before sending.</p></div></div>
      ${w.notice ? '<p class="note">Your converted points are on hold. Release some of them with each daily mission or verified ad.</p>' : ''}
      <div class="cols"><div>
        <section class="card hero" aria-labelledby="wb-l"><img class="hero-icon" src="${IMG}icon-hearncash.webp" alt="" width="52" height="52">
          <span class="eyebrow" id="wb-l">Hearn Cash</span>
          <div class="hero-amt"><b class="num">${esc(hcFmt(w.balance))}</b><span>HC</span></div>
          <p class="muted small">≈ ${esc(w.money?.label || '')}</p></section>
        <section class="card" aria-labelledby="wd-h"><div class="card-head"><h2 id="wd-h">${icon('wallet')} Withdraw</h2><span class="muted small">${left > 0 ? 'Once a day' : 'Next withdrawal tomorrow'}</span></div>
          ${!w.open ? '<p class="note warn">Withdrawals are paused for a moment. Your Hearn Cash is safe.</p>' : `
          <form class="form" id="wd" novalidate>
            <fieldset class="field bare"><legend>1. Amount</legend><div class="options">${opts.map((o) => `<button type="button" data-php="${esc(o.php)}" aria-pressed="false" ${o.affordable && left > 0 ? '' : 'disabled'}>
                <b>${esc(o.label)}</b><small class="num">${nf(o.hc)} HC${o.affordable ? '' : ' · ' + nf(o.short) + ' more'}</small></button>`).join('')}</div></fieldset>
            <fieldset class="field bare"><legend>2. Send to</legend><div class="methods">${methods.map((m) => `<button type="button" data-m="${esc(m.key)}" aria-pressed="${m.key === st.method}">${esc(m.label)}</button>`).join('')}</div></fieldset>
            <label class="field">Account name<input name="account_name" autocomplete="name" maxlength="100" required></label>
            <label class="field"><span data-acc-l>Account</span><input name="account" autocomplete="off" maxlength="120" required></label>
            <p class="note warn small" data-ton hidden>Check the address twice: money sent to a wrong address cannot be returned.</p>
            <dl class="facts" data-fee hidden></dl>
            <div data-msg></div>
            <button class="btn block" data-go disabled>Choose an amount</button>
          </form>`}
        </section>
      </div><div>
        <section class="card" aria-labelledby="wl-h"><h2 id="wl-h">${icon('history')} Your withdrawals</h2>${list(w.withdrawals || [])}</section>
      </div></div>`;
    const form = $('#wd', main);
    if (!form) return;
    const go = $('[data-go]', form);
    const method = () => methods.find((m) => m.key === st.method) || methods[0] || {};
    const pick = () => opts.find((x) => String(x.php) === String(st.php));
    const sync = () => {
      const m = method(), [label, type, mode, ph] = ACC[m.type] || ['Account', 'text', 'text', ''];
      $('[data-acc-l]', form).textContent = label;
      const inp = $('input[name=account]', form);
      inp.type = type; inp.inputMode = mode; inp.placeholder = ph;
      $('[data-ton]', form).hidden = m.type !== 'ton';
      const o = pick(), fee = o?.fees?.[m.key], box = $('[data-fee]', form);
      box.hidden = !o;
      if (o) box.innerHTML = `<dt>Amount</dt><dd>${esc(o.label)}</dd><dt>Fee (${esc(m.label || m.key)})</dt><dd>${fee && fee.fee > 0 ? '−' + esc(fee.fee_label) : 'None'}</dd>
        <dt class="total">You receive</dt><dd class="total">${esc(fee?.net_label || o.label)}</dd>`;
      go.disabled = !o;
      go.textContent = o ? `Withdraw ${o.label}` : 'Choose an amount';
    };
    $$('.options button', form).forEach((b) => b.addEventListener('click', () => {
      st.php = b.dataset.php;
      $$('.options button', form).forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
      sync();
    }));
    $$('.methods button', form).forEach((b) => b.addEventListener('click', () => {
      st.method = b.dataset.m;
      $$('.methods button', form).forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
      sync();
    }));
    sync();
    form.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const o = pick();
      if (!o) return;
      const f = new FormData(form);
      const body = { php: Number(o.php), method: st.method, account_name: String(f.get('account_name') || '').trim(), account: String(f.get('account') || '').trim() };
      if (!body.account_name || !body.account) { $('[data-msg]', form).innerHTML = '<p class="note bad" role="alert">Enter the account name and account.</p>'; return; }
      const m = method(), fee = o.fees?.[m.key];
      const d = dialog(`${dlgHead('Check before you confirm')}
        <dl class="facts"><dt>Amount</dt><dd>${esc(o.label)}</dd><dt>From your balance</dt><dd class="num">${nf(o.hc)} HC</dd>
          <dt>Fee</dt><dd>${fee && fee.fee > 0 ? '−' + esc(fee.fee_label) : 'None'}</dd><dt class="total">You receive</dt><dd class="total">${esc(fee?.net_label || o.label)}</dd>
          <dt>To</dt><dd>${esc(m.label || m.key)} ${esc(body.account)}</dd></dl>
        <div class="grid two"><button class="btn ghost" data-close>Not now</button><button class="btn" id="wd-ok">Confirm</button></div>`, { label: 'Confirm withdrawal' });
      const ok = $('#wd-ok', d);
      ok.dataset.busy = 'Sending…';
      ok.addEventListener('click', busy(ok, async () => { d.close(); await send(main, body); }));
    });
  }

  async function send(main, body, extra = {}) {
    let out;
    try { out = await call('withdraw', { ...body, ...extra }); }
    catch (e) {
      if (EMAIL_CODES.includes(e.code)) return askEmail(e, (email, sure) => send(main, body, { receipt_email: email, receipt_email_ok: sure }), String(extra.receipt_email || ''));
      const msg = $('#wd [data-msg]', main);
      if (msg) msg.innerHTML = `<p class="note bad" role="alert">${esc(e.message)}</p>`; else toast(e.message, 'bad');
      return;
    }
    toast('Withdrawal requested. Your receipt is on its way by email.');
    if (out.wallet) draw(main, out.wallet); else await wallet(main);
    c.refresh().catch(() => {});
  }

  function list(rows) {
    if (!rows.length) return '<p class="muted">No withdrawals yet. Your requests and their status show here.</p>';
    return `<ul class="list">${rows.map((x) => {
      const [label, tone] = STATUS[x.status] || [String(x.status || ''), ''];
      return `<li><span class="thumb">${icon('wallet')}</span><span class="grow"><span class="t">${esc(x.label)} · ${esc(x.method === 'TON' ? 'USDT on TON' : x.method)}</span>
        <span class="m">${esc(wall(x.at))}${x.account ? ' · ' + esc(x.account) : ''}</span>${x.note ? `<span class="m">${esc(x.note)}</span>` : ''}</span>
        <span class="tag ${tone}">${esc(label)}</span></li>`; }).join('')}</ul>`;
  }

  const history = {
    label: 'Hearn Cash',
    async render(box) {
      const d = await call('cash.history');
      const rows = d.rows || [];
      box.innerHTML = rows.length ? `<ul class="list">${rows.map((x) => `<li><span class="thumb"><img src="${IMG}icon-hearncash.webp" alt="" width="30" height="30"></span>
          <span class="grow"><span class="t">${esc(x.what)}</span><span class="m">${esc(wall(x.at))}</span></span>
          <span class="amt ${x.hc < 0 ? 'minus' : 'plus'} num">${x.hc < 0 ? '−' : '+'}${esc(hcFmt(Math.abs(x.hc)))} HC</span></li>`).join('')}</ul>`
        : '<p class="muted">No Hearn Cash activity yet.</p>';
    },
  };

  return {
    assets: { cash: { label: 'Hearn Cash', div: 600, dec: 2 }, points: { label: 'Points', div: 1, dec: 0 } },
    guestArt: IMG + 'scene-1280.webp',
    tagline: 'Listen, catch the beat, earn.',
    guestLead: 'Pulse Sessions, daily and weekly missions and sponsored rewards — on any computer or phone.',
    unitName: 'Hearn Cash',
    headline(b) {
      const hc = Number(b.cash || 0);
      return { icon: IMG + 'icon-hearncash.webp', raw: hc, value: hcFmt(hc), format: hcFmt, unit: 'Hearn Cash', short: 'HC',
        sub: [{ icon: IMG + 'icon-points.webp', text: nf(b.points || 0, 0) + ' Points' }] };
    },
    missionArt: { runs: IMG + 'icon-hearnify-pulse.webp', score: IMG + 'icon-hearnify-listen.webp', sponsor: IMG + 'icon-hearnify-daily.webp',
                  days: IMG + 'icon-hearnify-weekly.webp', perfect: IMG + 'icon-hearnify-ranking.webp' },
    activity: {
      name: 'Pulse Session', icon: IMG + 'icon-hearnify-pulse.webp', cta: 'Start session',
      blurb: 'A 42-second rhythm round. Catch the beats as they land.',
      rules: ['Eight beats arrive during 42 seconds, at different moments.', 'Tap (or press Space) as the ring meets the circle — within 0.6 s counts.', 'Extra taps can cost you a perfect session. Turn your sound on for a beat cue.'],
      scoreText: (r) => `${r.score} of 8 beats`,
      mount: mountPulse,
      result: (res) => ({ title: res.perfect ? 'Perfect session!' : (res.caught ?? res.score) >= 6 ? 'Great rhythm!' : 'Session complete',
        big: `${res.caught ?? res.score}/${(res.beats || []).length || 8}`, sub: `You caught ${res.caught ?? res.score} of ${(res.beats || []).length || 8} beats.` }),
    },
    wallet,
    history,
  };
}

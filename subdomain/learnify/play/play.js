// Learnify in the browser (2026-12-16): this site's module for the shared client (shared/web-play/client/core.js).
// It adds Learnify's look, the Quick Quiz round and the Waiz Cash wallet. Everything else (sign-in, sponsor tickets,
// missions, the shell) is the shared client's. Strict CSP: no inline styles or handlers.
const IMG = '/assets/img/';
const LETTERS = 'ABCDEFGHIJ';

export default function learnify(c) {
  const { esc, $, $$, icon, call, toast, nf, busy, dialog, dlgHead, askEmail, EMAIL_CODES, setP, sleep } = c;
  const wcFmt = (v) => new Intl.NumberFormat(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Number(v) || 0);
  /** Learnify stores wall-clock times (Manila): shown as written, never shifted. */
  const wall = (s) => {
    const m = /^(\d{4})-(\d\d)-(\d\d)[ T](\d\d):(\d\d)/.exec(String(s || ''));
    return m ? new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]).toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
  };

  // ----------------------------------------------------------------------------------------------- Quick Quiz
  function mountQuiz(stage, run, ctx) {
    const total = run.total || 5, limit = (run.limit_seconds || 45) * 1000;
    let q = run.question, index = run.index || 0, score = 0, locked = true, gone = false, sending = false, shownAt = 0, tick = 0, readT = 0;
    stage.innerHTML = `<div class="qz">
        <div class="qz-top"><span class="chip acc" data-cat></span>
          <div class="qz-timer" role="timer" aria-label="Seconds left"><svg viewBox="0 0 44 44" aria-hidden="true"><circle class="trk" cx="22" cy="22" r="19"/><circle class="arc" cx="22" cy="22" r="19" pathLength="100"/></svg><b class="num" data-sec></b></div></div>
        <h2 class="qz-q" data-q tabindex="-1"></h2>
        <div class="qz-choices" data-ch role="group" aria-label="Answers"></div>
        <p class="qz-say" role="status" aria-live="polite" data-say></p>
        <p class="muted small qz-keys">Keyboard: press 1–4 or A–D.</p></div>`;
    const say = $('[data-say]', stage), timer = $('.qz-timer', stage);
    function show() {
      $('[data-cat]', stage).textContent = q.category || 'General knowledge';
      $('[data-q]', stage).textContent = q.q;
      $('[data-ch]', stage).innerHTML = q.choices.map((t, i) => `<button type="button" class="qz-c" data-i="${i}" disabled><span class="k">${LETTERS[i]}</span><span class="t">${esc(t)}</span></button>`).join('');
      $$('.qz-c', stage).forEach((b) => b.addEventListener('click', () => answer(Number(b.dataset.i))));
      say.textContent = '';
      ctx.hud({ label: `Question ${index + 1} of ${total}`, value: `Score ${score}`, p: index / total });
      shownAt = performance.now(); locked = true; sending = false;
      // A moment to read: the server refuses an answer sent within 1.2 s of the question.
      readT = setTimeout(() => { if (gone) return; locked = false; $$('.qz-c', stage).forEach((b) => { b.disabled = false; }); }, 1300);
      clock();
      $('[data-q]', stage).focus({ preventScroll: true });
    }
    function clock() {
      if (gone) return;
      const left = Math.max(0, limit - (performance.now() - shownAt));
      $('[data-sec]', stage).textContent = String(Math.ceil(left / 1000));
      setP(timer, '--t', (left / limit).toFixed(4));
      timer.classList.toggle('low', left < 10000);
      if (left <= 0) return answer(-1, true);
      tick = setTimeout(clock, 200);
    }
    async function answer(i, timeUp = false) {
      if (gone || sending || (locked && !timeUp)) return;
      sending = true; locked = true;
      clearTimeout(tick); clearTimeout(readT);
      $$('.qz-c', stage).forEach((b) => { b.disabled = true; });
      const picked = i >= 0 ? $(`.qz-c[data-i="${i}"]`, stage) : null;
      picked?.classList.add('picked');
      let res = null;
      for (let attempt = 0; attempt < 3 && !res; attempt++) {
        try { res = await ctx.step({ answer: i }); }
        catch (e) {
          if (gone) return;
          if ((e.code === 'TOO_FAST' || e.code === 'NETWORK') && attempt < 2) { await sleep(700); continue; }
          return ctx.fail(e);
        }
      }
      if (gone) return;
      score = res.score;
      $(`.qz-c[data-i="${res.answer}"]`, stage)?.classList.add('right');
      if (!res.correct) picked?.classList.add('wrong');
      say.textContent = res.correct ? 'Correct!' : timeUp ? 'Time is up.' : `Not quite — the answer is ${LETTERS[res.answer] || ''}.`;
      say.className = 'qz-say ' + (res.correct ? 'ok' : 'bad');
      ctx.hud({ value: `Score ${score}`, p: res.index / total });
      await sleep(res.correct ? 850 : 1500);
      if (gone) return;
      if (res.finished) return ctx.done(res);
      q = res.question; index = res.index;
      show();
    }
    const onKey = (e) => {
      if (e.altKey || e.ctrlKey || e.metaKey || !q) return;
      const k = '1234'.indexOf(e.key) >= 0 ? '1234'.indexOf(e.key) : 'abcd'.indexOf(String(e.key).toLowerCase());
      if (k >= 0 && k < q.choices.length) { e.preventDefault(); answer(k); }
    };
    document.addEventListener('keydown', onKey);
    show();
    return () => { gone = true; clearTimeout(tick); clearTimeout(readT); document.removeEventListener('keydown', onKey); };
  }

  // ---------------------------------------------------------------------------------------------- the wallet
  const STATUS = { pending: ['In review', 'warn'], processing: ['Sending', 'warn'], approved: ['Approved', 'warn'], paid: ['Paid', 'ok'], completed: ['Paid', 'ok'],
                   sent: ['Paid', 'ok'], returned: ['Returned to you', 'bad'], rejected: ['Returned to you', 'bad'], cancelled: ['Cancelled', ''] };
  const ACC = { mobile: ['Mobile number', 'tel', 'tel'], email: ['PayPal email', 'email', 'email'], ton: ['USDT (TON) wallet address', 'text', 'text'] };

  async function wallet(main) {
    draw(main, await call('wallet'));
  }

  function draw(main, w) {
    const opts = w.options || [], methods = w.methods || [], saved = w.wallet;
    const st = { php: null, method: saved?.method || methods[0]?.key || '', useSaved: !!saved };
    main.innerHTML = `<div class="wz-view-title"><div><h1 tabindex="-1">Wallet</h1><p class="muted small">1,000 Waiz Cash = ${esc(w.unit?.label || '')} · withdrawals are checked before sending.</p></div></div>
      ${Number(w.notice) > 0 ? '<p class="note">Your converted Waiz Cash points are on hold. Complete the daily mission or a verified ad or task to release some of them each time.</p>' : ''}
      <div class="cols"><div>
        <section class="card hero" aria-labelledby="wb-l"><img class="hero-icon" src="${IMG}icon-waizcash.webp" alt="" width="52" height="52">
          <span class="eyebrow" id="wb-l">Waiz Cash</span>
          <div class="hero-amt"><b class="num">${esc(wcFmt(w.balance))}</b><span>WC</span></div>
          <p class="muted small">≈ ${esc(w.money?.label || '')}</p></section>
        <section class="card" aria-labelledby="wd-h"><div class="card-head"><h2 id="wd-h">${icon('wallet')} Withdraw</h2><span class="muted small num">${nf(w.left_today ?? 0)} of ${nf(w.per_day ?? 0)} left today</span></div>
          ${!w.open ? '<p class="note warn">Waiz Cash withdrawals open soon. Keep earning — your Waiz Cash is safe.</p>' : `
          <form class="form" id="wd" novalidate>
            <fieldset class="field bare"><legend>1. Amount</legend><div class="options">${opts.map((o) => `<button type="button" data-php="${esc(o.php)}" aria-pressed="false" ${o.affordable ? '' : 'disabled'}>
                <b>${esc(o.label)}</b><small class="num">${nf(o.wc)} WC${o.affordable ? '' : ' · ' + nf(o.short) + ' more'}</small></button>`).join('')}</div></fieldset>
            ${saved ? `<label class="check"><input type="checkbox" name="use_saved" checked> <span>Send to my saved ${esc(saved.method)} <b>${esc(saved.account)}</b>${saved.name ? ' (' + esc(saved.name) + ')' : ''}</span></label>` : ''}
            <div data-new ${saved ? 'hidden' : ''}>
              <fieldset class="field bare"><legend>2. Send to</legend><div class="methods">${methods.map((m) => `<button type="button" data-m="${esc(m.key)}" aria-pressed="${m.key === st.method}">${esc(m.label)}</button>`).join('')}</div></fieldset>
              <label class="field">Account name<input name="acc_name" autocomplete="name" maxlength="100" required></label>
              <label class="field"><span data-acc-l>Account</span><input name="acc_number" autocomplete="off" maxlength="120" required></label>
              <p class="note warn small" data-ton hidden>Check the address twice: money sent to a wrong address cannot be returned.</p>
              <label class="check"><input type="checkbox" name="save_wallet" checked> <span>Save this account for next time</span></label>
            </div>
            <p class="muted small">${w.fee_percent ? 'A ' + esc(w.fee_percent) + '% fee is taken from the amount. ' : ''}A receipt is emailed to you${w.email ? ' (' + esc(w.email) + ')' : ''}.</p>
            <div data-msg></div>
            <button class="btn block" data-go disabled>Choose an amount</button>
          </form>`}
        </section>
      </div><div>
        <section class="card" aria-labelledby="wl-h"><h2 id="wl-h">${icon('history')} Your withdrawals</h2>${list(w.withdrawals || [])}</section>
      </div></div>`;
    const form = $('#wd', main);
    if (!form) return;
    const go = $('[data-go]', form), box = $('[data-new]', form);
    const method = () => methods.find((m) => m.key === st.method) || methods[0] || {};
    const sync = () => {
      const m = method(), [label, type, mode] = ACC[m.type] || ['Account number', 'text', 'numeric'];
      $('[data-acc-l]', form).textContent = label;
      const inp = $('input[name=acc_number]', form);
      inp.type = type; inp.inputMode = mode; inp.placeholder = m.placeholder || '';
      $('[data-ton]', form).hidden = m.type !== 'ton';
      const o = opts.find((x) => String(x.php) === String(st.php));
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
    $('input[name=use_saved]', form)?.addEventListener('change', (e) => { st.useSaved = e.target.checked; box.hidden = st.useSaved; });
    sync();
    form.addEventListener('submit', (ev) => {
      ev.preventDefault();
      const o = opts.find((x) => String(x.php) === String(st.php));
      if (!o) return;
      const f = new FormData(form);
      const body = { php: Number(o.php), use_saved: st.useSaved };
      if (!st.useSaved) {
        Object.assign(body, { method: st.method, acc_name: String(f.get('acc_name') || '').trim(), acc_number: String(f.get('acc_number') || '').trim(), save_wallet: !!f.get('save_wallet') });
        if (!body.acc_name || !body.acc_number) { $('[data-msg]', form).innerHTML = '<p class="note bad" role="alert">Enter the account name and account.</p>'; return; }
      }
      const to = st.useSaved ? `${saved.method} ${saved.account}` : `${method().label || st.method} ${body.acc_number}`;
      confirmWithdraw(main, o, to, w.fee_percent, body);
    });
  }

  function confirmWithdraw(main, o, to, fee, body) {
    const d = dialog(`${dlgHead('Check before you confirm')}
      <dl class="facts"><dt>Amount</dt><dd>${esc(o.label)}</dd><dt>From your balance</dt><dd class="num">${nf(o.wc)} WC</dd>
        <dt>Fee</dt><dd>${fee ? esc(fee) + '% of the amount' : 'None'}</dd><dt>To</dt><dd>${esc(to)}</dd></dl>
      <p class="muted small">Our team checks each withdrawal before it is sent.</p>
      <div class="grid two"><button class="btn ghost" data-close>Not now</button><button class="btn" id="wd-ok">Confirm</button></div>`, { label: 'Confirm withdrawal' });
    const ok = $('#wd-ok', d);
    ok.dataset.busy = 'Sending…';
    ok.addEventListener('click', busy(ok, async () => { d.close(); await send(main, body); }));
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
    toast(out.msg || 'Withdrawal requested.');
    if (out.wallet) draw(main, out.wallet); else await wallet(main);
    c.refresh().catch(() => {});
  }

  function list(rows) {
    if (!rows.length) return '<p class="muted">No withdrawals yet. Your requests and their status show here.</p>';
    return `<ul class="list">${rows.map((x) => {
      const [label, tone] = STATUS[x.status] || [String(x.status || ''), ''];
      return `<li><span class="thumb">${icon('wallet')}</span><span class="grow"><span class="t">${esc(x.label)} · ${esc(x.method)}</span>
        <span class="m">${esc(wall(x.at))}${x.account ? ' · ' + esc(x.account) : ''}</span>${x.note ? `<span class="m">${esc(x.note)}</span>` : ''}</span>
        <span class="tag ${tone}">${esc(label)}</span></li>`; }).join('')}</ul>`;
  }

  // ------------------------------------------------------------------------------------------ Waiz Cash history
  const history = {
    label: 'Waiz Cash',
    async render(box) {
      const d = await call('cash.history');
      const rows = d.rows || [];
      box.innerHTML = rows.length ? `<ul class="list">${rows.map((x) => `<li><span class="thumb"><img src="${IMG}icon-waizcash.webp" alt="" width="30" height="30"></span>
          <span class="grow"><span class="t">${esc(x.what)}</span><span class="m">${esc(wall(x.at))}</span></span>
          <span class="amt ${x.wc < 0 ? 'minus' : 'plus'} num">${x.wc < 0 ? '−' : '+'}${esc(wcFmt(Math.abs(x.wc)))} WC</span></li>`).join('')}</ul>`
        : '<p class="muted">No Waiz Cash activity yet.</p>';
    },
  };

  return {
    assets: { wc: { label: 'Waiz Cash', div: 100, dec: 2 }, points: { label: 'Points', div: 1, dec: 0 }, xp: { label: 'XP', div: 1, dec: 0 } },
    guestArt: IMG + 'scene-1280.webp',
    tagline: 'Learn something new. Earn while you do.',
    guestLead: 'Quick quizzes, daily and weekly missions and sponsored rewards — on any computer or phone.',
    unitName: 'Waiz Cash',
    headline(b) {
      const wc = Number(b.wc || 0);
      return { icon: IMG + 'icon-waizcash.webp', raw: wc, value: wcFmt(wc), format: wcFmt, unit: 'Waiz Cash', short: 'WC',
        sub: [{ icon: IMG + 'icon-point.webp', text: nf(b.points || 0, 0) + ' Points' }, { text: 'Level ' + nf(b.level || 0, 0) + ' · ' + nf(b.xp || 0, 0) + ' XP' }] };
    },
    missionArt: { runs: IMG + 'icon-quiz.webp', score: IMG + 'icon-exam.webp', sponsor: IMG + 'icon-chest.webp', days: IMG + 'icon-dailymission.webp', perfect: IMG + 'icon-ranking.webp' },
    activity: {
      name: 'Quick Quiz', icon: IMG + 'icon-quiz.webp', cta: 'Start quiz',
      blurb: 'Five questions, one at a time. Learn, score and claim.',
      rules: ['Five questions: two starter, two easy and one hard.', 'Up to 45 seconds for each question.', 'Every correct answer earns XP. Five out of five is a perfect round.'],
      scoreText: (r) => `${r.score} of 5 correct`,
      mount: mountQuiz,
      result: (res) => ({ title: res.perfect ? 'Perfect round!' : res.score >= 3 ? 'Well done!' : 'Round complete', big: `${res.score}/${res.total || 5}`,
        sub: res.score === 1 ? 'You answered 1 question correctly.' : `You answered ${res.score} questions correctly.` }),
    },
    wallet,
    history,
  };
}

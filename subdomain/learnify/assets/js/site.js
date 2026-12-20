/* Waiz Earn app sites — shared behaviour (2026-11-14). Dependency-free, deferred; the page works fully without it. */
(() => {
  'use strict';
  const d = document, root = d.documentElement, IO = 'IntersectionObserver' in window;
  const lite = () => root.classList.contains('fx-lite');

  /* Header turns solid once the page leaves the top. */
  const hdr = d.querySelector('[data-hdr]');
  if (hdr) {
    const s = d.createElement('div');
    s.setAttribute('aria-hidden', 'true');
    s.style.cssText = 'position:absolute;top:0;left:0;width:1px;height:40px;pointer-events:none';
    d.body.prepend(s);
    if (IO) new IntersectionObserver(([e]) => hdr.classList.toggle('is-stuck', !e.isIntersecting)).observe(s);
    else hdr.classList.add('is-stuck');
  }

  /* Phone menu (a <details>): closes after a choice, an outside tap or Escape. */
  const menu = d.querySelector('.menu');
  if (menu) {
    menu.addEventListener('click', (e) => { if (e.target.closest('a')) menu.open = false; });
    d.addEventListener('click', (e) => { if (menu.open && !menu.contains(e.target)) menu.open = false; });
    d.addEventListener('keydown', (e) => { if (e.key === 'Escape' && menu.open) { menu.open = false; menu.querySelector('summary').focus(); } });
  }

  /* Reveal on scroll. */
  const rv = d.querySelectorAll('.rv');
  if (IO && !lite()) {
    const io = new IntersectionObserver((list) => list.forEach((e) => {
      if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
    }), { rootMargin: '0px 0px -8% 0px', threshold: 0.06 });
    rv.forEach((el) => io.observe(el));
  } else rv.forEach((el) => el.classList.add('in'));

  /* Effects only run where they are seen: the hero's scene, and every [data-anim] block. */
  const hero = d.querySelector('.hero');
  if (hero && IO) new IntersectionObserver(([e]) => root.classList.toggle('fx-pause', !e.isIntersecting)).observe(hero);
  if (IO) {
    const ao = new IntersectionObserver((list) => list.forEach((e) => {
      e.target.classList.toggle('is-off', !e.isIntersecting);
      e.target.dispatchEvent(new CustomEvent(e.isIntersecting ? 'site:in' : 'site:out'));
    }), { rootMargin: '120px 0px' });
    d.querySelectorAll('[data-anim]').forEach((el) => ao.observe(el));
  }

  /* Frame budget: if the first second and a half of motion runs slower than ~28 fps, switch to the still version
     for the rest of the visit. A low-end phone never has to carry effects it cannot draw. */
  if (!lite() && 'requestAnimationFrame' in window) {
    let n = 0, slow = 0, last = 0;
    const tick = (t) => {
      if (d.hidden) { last = 0; requestAnimationFrame(tick); return; }
      if (last) { if (t - last > 36) slow++; n++; }
      last = t;
      if (n < 90) requestAnimationFrame(tick);
      else if (slow > 30) { root.classList.add('fx-lite'); try { sessionStorage.setItem('fx-lite', '1'); } catch (e) { /* private mode */ } }
    };
    setTimeout(() => requestAnimationFrame(tick), 1400);
  }

  d.querySelectorAll('[data-year]').forEach((el) => { el.textContent = String(new Date().getFullYear()); });

  /* Two doors (2026-12-19): "Play in your browser" appears only while this site's browser play is open to everyone.
     /web-api/status says open:true only then (dashboard › Browser Play › On, Google sign-in saved); otherwise it says
     open:false (or is missing, where serve.php does not run), every [data-web-door] stays hidden and the Telegram door
     stands alone. */
  const webDoors = d.querySelectorAll('[data-web-door]');
  if (webDoors.length && 'fetch' in window) {
    fetch('/web-api/status', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
      .then((r) => (r.ok ? r.json() : null))
      .then((j) => {
        const s = j && j.ok && j.data;
        if (!s || s.open !== true) return;
        const p = Number(s.reward_pct) || 100;
        const boost = p > 100 ? (p % 100 === 0 ? p / 100 + '× rewards' : '+' + (p - 100) + '% rewards') : '';
        d.querySelectorAll('[data-web-boost]').forEach((el) => { el.textContent = boost; el.hidden = !boost; });
        webDoors.forEach((el) => { el.hidden = false; if (!lite()) el.classList.add('is-new'); });
        d.querySelectorAll('[data-doors]').forEach((el) => el.classList.add('is-two'));
      })
      .catch(() => { /* offline or blocked: the Telegram door is still there */ });
  }

  /* Shared helper for the app demos below: run a step every `ms` only while `el` is on screen and motion is allowed. */
  window.SiteLoop = (el, ms, step) => {
    let timer = 0;
    const run = () => { if (!timer && !lite()) timer = setInterval(() => { if (!d.hidden) step(); }, ms); };
    const stop = () => { clearInterval(timer); timer = 0; };
    el.addEventListener('site:in', run);
    el.addEventListener('site:out', stop);
    if (!IO) run();
    return { run, stop };
  };
})();

/* Learnify — the quiz inside the phone answers itself while it is on screen. With motion off (fx-lite) it stays on its first question. */
(() => {
  'use strict';
  const card = document.querySelector('[data-quiz]');
  if (!card || !window.SiteLoop) return;
  const Q = [
    ['Which planet is known as the Red Planet?', ['Venus', 'Mars', 'Jupiter', 'Mercury'], 1],
    ['What is the largest ocean on Earth?', ['Atlantic', 'Indian', 'Pacific', 'Arctic'], 2],
    ['How many sides does a hexagon have?', ['Five', 'Six', 'Seven', 'Eight'], 1],
    ['Which gas do plants take in from the air?', ['Oxygen', 'Nitrogen', 'Carbon dioxide', 'Helium'], 2],
    ['Who painted the Mona Lisa?', ['Van Gogh', 'Leonardo da Vinci', 'Picasso', 'Monet'], 1],
    ['What is the capital of Japan?', ['Osaka', 'Kyoto', 'Tokyo', 'Nagoya'], 2],
  ];
  const qEl = card.querySelector('.lq-q'), opts = card.querySelectorAll('.lq-opts span'), pop = card.querySelector('.lq-pop');
  const num = card.querySelector('[data-qn]'), pts = document.querySelector('[data-pts]');
  const streak = card.querySelector('[data-streak]'), okN = card.querySelector('[data-ok]');
  let i = 0, n = 1, score = 1250, good = 2, reveal = true;
  const show = () => {
    const [text, o] = Q[i];
    qEl.textContent = text;
    opts.forEach((s, k) => { s.classList.remove('ok'); s.querySelector('b').textContent = o[k]; });
    pop.classList.remove('on');
    if (num) num.textContent = String(n);
  };
  window.SiteLoop(card.closest('[data-anim]') || card, 1800, () => {
    if (reveal) {
      opts[Q[i][2]].classList.add('ok');
      pop.classList.add('on');
      score += 5; good += 1;
      if (pts) pts.textContent = score.toLocaleString('en-US');
      if (okN) okN.textContent = String(good);
      if (streak) streak.textContent = String(good + 1);
    } else {
      i = (i + 1) % Q.length;
      n = n % 20 + 1;
      show();
    }
    reveal = !reveal;
  });
})();

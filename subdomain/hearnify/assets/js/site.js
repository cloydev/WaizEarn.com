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

/* Hearnify — "Tap on the beat", a small taste of Pulse. The ring keeps an 80 BPM beat (750 ms); a tap within 75 ms of
   the beat is Perfect, within 160 ms Good. The beat is read from the ring's own animation clock, so the judging matches
   what the eye sees. Where motion is off (fx-lite), the beat is a soft glow that starts with the first tap. */
(() => {
  'use strict';
  const stage = document.querySelector('[data-beat]');
  if (!stage) return;
  const P = 750, PERFECT = 75, GOOD = 160;
  const root = document.documentElement, lite = () => root.classList.contains('fx-lite');
  const ring = stage.querySelector('.beat-ring'), core = stage.querySelector('.beat-core'), btn = stage.querySelector('[data-tap]');
  const res = stage.querySelector('[data-res]'), comboEl = stage.querySelector('[data-combo]'), bestEl = stage.querySelector('[data-best]');
  if (!ring || !core || !btn || !res) return;
  let t0 = performance.now(), combo = 0, best = 0, metro = 0, last = 0, lastKey = 0, hitT = 0;

  const say = (text, cls) => { res.textContent = text; res.className = cls || ''; };
  const pulse = () => { ring.classList.remove('go'); void ring.offsetWidth; ring.classList.add('go'); t0 = performance.now(); };

  /* Still mode: a JS beat, one class toggle per beat, running only after a tap and for 15 s after the last one. */
  const stopMetro = () => { clearTimeout(metro); metro = 0; ring.classList.remove('flash'); };
  const startMetro = () => {
    stopMetro();
    t0 = performance.now();
    let k = 0;
    const step = () => {
      ring.classList.add('flash');
      setTimeout(() => ring.classList.remove('flash'), 140);
      k += 1;
      if (performance.now() - last > 15000) { stopMetro(); say('Tap once to start the beat.', ''); return; }
      metro = setTimeout(step, Math.max(0, t0 + k * P - performance.now()));
    };
    step();
  };

  const phase = () => {
    if (!lite() && typeof core.getAnimations === 'function') {
      const a = core.getAnimations().find((x) => x.animationName === 'thump');
      const t = a ? Number(a.currentTime) : NaN;
      if (Number.isFinite(t)) return t % P;
    }
    return ((performance.now() - t0) % P + P) % P;
  };

  const judge = () => {
    const now = performance.now();
    if (now - last < 90) return;
    last = now;
    if (lite() && !metro) { startMetro(); say('Follow the glow — tap with every beat.', ''); return; }
    const ph = phase(), off = Math.round(Math.min(ph, P - ph));
    if (off <= GOOD) {
      combo += 1;
      say(off <= PERFECT ? `Perfect! · ${off} ms` : `Good · ${off} ms`, off <= PERFECT ? 'r-p' : 'r-g');
      ring.classList.add('hit');
      clearTimeout(hitT);
      hitT = setTimeout(() => ring.classList.remove('hit'), 180);
    } else {
      combo = 0;
      say(ph < P / 2 ? 'A little late — listen again' : 'A little early — wait for it', 'r-m');
    }
    if (combo > best) best = combo;
    if (comboEl) comboEl.textContent = String(combo);
    if (bestEl) bestEl.textContent = String(best);
  };

  btn.addEventListener('pointerdown', (e) => { if (e.button === 0) judge(); });
  btn.addEventListener('keydown', (e) => {
    if ((e.key === ' ' || e.key === 'Enter') && !e.repeat) { e.preventDefault(); lastKey = performance.now(); judge(); }
  });
  btn.addEventListener('keyup', (e) => { if (e.key === ' ') e.preventDefault(); });
  // Screen readers and switch access send a plain click: count it, unless a key press just did.
  btn.addEventListener('click', (e) => { if (e.detail === 0 && performance.now() - lastKey > 700) judge(); });

  if (lite()) say('Tap once to start the beat.', '');
  stage.addEventListener('site:in', () => { if (!lite()) pulse(); });
  stage.addEventListener('site:out', () => { ring.classList.remove('go'); stopMetro(); });
  if (!('IntersectionObserver' in window) && !lite()) pulse();
})();

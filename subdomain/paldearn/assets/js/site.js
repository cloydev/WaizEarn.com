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

/* PaldEarn — the phone's game carousel turns while it is on screen, and "Hue Hunt" below is a small playable taste of
   the real game: one tile in the grid is a slightly different shade; every stage makes the difference smaller. */
(() => {
  'use strict';
  const G = [
    ['trace-trail', 'Trace Trail', 'Follow your own path'], ['pop-quiz', 'Pop Quiz', 'A little more curious'],
    ['piano-rush', 'Piano Rush', 'Find your rhythm'], ['pair-peek', 'Pair Peek', 'A moment of memory'],
    ['hue-hunt', 'Hue Hunt', 'Spot the subtle difference'], ['stack-snap', 'Stack Snap', 'One perfectly timed tap'],
    ['orbit-tap', 'Orbit Tap', 'Get into your orbit'], ['slide-path', 'Slide Path', 'Make a connection'],
  ];
  const card = document.querySelector('[data-game]');
  if (card && window.SiteLoop) {
    const img = card.querySelector('.pm-game-art img'), name = card.querySelector('[data-gname]'), tag = card.querySelector('[data-gtag]');
    const dots = document.querySelectorAll('.pm-dots i');
    let i = 0, warm = false;
    window.SiteLoop(card.closest('[data-anim]') || card, 2600, () => {
      if (!warm) { warm = true; G.forEach(([k]) => { const im = new Image(); im.src = `assets/img/game-${k}.svg`; }); }
      i = (i + 1) % G.length;
      card.classList.add('swap');
      setTimeout(() => {
        const [k, n, t] = G[i];
        img.src = `assets/img/game-${k}.svg`;
        name.textContent = n;
        tag.textContent = t;
        dots.forEach((d, j) => d.classList.toggle('on', j === i));
        card.classList.remove('swap');
      }, 320);
    });
  }

  const st = document.querySelector('[data-hue]');
  const grid = st && st.querySelector('[data-grid]');
  if (!grid) return;
  const out = st.querySelector('[data-hout]'), stageEl = st.querySelector('[data-stage]'), scoreEl = st.querySelector('[data-score]');
  const bestEl = st.querySelector('[data-hbest]'), lives = st.querySelectorAll('.hue-lives i');
  const N = 16, tiles = [];
  let stage = 1, score = 0, best = 0, miss = 0, odd = 0, over = false, busy = false;
  for (let k = 0; k < N; k++) {
    const b = document.createElement('button');
    b.type = 'button';
    b.setAttribute('aria-label', `Tile ${k + 1}`);
    grid.appendChild(b);
    tiles.push(b);
  }
  const say = (html) => { out.innerHTML = html; };
  const deal = () => {
    const h = Math.floor(Math.random() * 360), s = 58 + Math.floor(Math.random() * 20), l = 50 + Math.floor(Math.random() * 12);
    const gap = Math.max(3.5, 15 - (stage - 1) * 1.5);           // lightness difference, smaller every stage
    const to = l > 56 ? l - gap : l + gap;
    odd = Math.floor(Math.random() * N);
    tiles.forEach((t, k) => { t.classList.remove('ok', 'bad'); t.style.setProperty('--c', `hsl(${h}, ${s}%, ${k === odd ? to : l}%)`); });
    stageEl.textContent = String(stage);
    scoreEl.textContent = String(score);
  };
  const reset = () => {
    stage = 1; score = 0; miss = 0; over = false;
    lives.forEach((x) => x.classList.remove('off'));
    say('Tap the tile that looks different.');
    deal();
  };
  const shake = () => { grid.classList.remove('shake'); void grid.offsetWidth; grid.classList.add('shake'); };
  grid.addEventListener('click', (e) => {
    const t = e.target.closest('button');
    if (!t || busy) return;
    if (over) { reset(); return; }
    const k = tiles.indexOf(t);
    busy = true;
    if (k === odd) {
      const pts = 80 + 20 * (stage - 1);
      score += pts;
      stage += 1;
      t.classList.add('ok');
      scoreEl.textContent = String(score);
      say(`Nice eye! <b>+${pts}</b>`);
      setTimeout(() => { busy = false; deal(); }, 420);
      return;
    }
    miss += 1;
    if (lives[miss - 1]) lives[miss - 1].classList.add('off');
    t.classList.add('bad');
    tiles[odd].classList.add('ok');
    shake();
    if (miss >= 3) {
      over = true;
      if (score > best) best = score;
      bestEl.textContent = String(best);
      say(`Round over · <b>${score}</b> points. Tap any tile to play again.`);
      setTimeout(() => { busy = false; }, 500);
      return;
    }
    say(`Not that one — <b>${3 - miss}</b> ${3 - miss === 1 ? 'life' : 'lives'} left.`);
    setTimeout(() => { busy = false; deal(); }, 900);
  });
  deal();
})();

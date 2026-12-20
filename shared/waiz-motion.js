/* Waiz Motion: what moves in the Waiz Earn apps and on waizearn.com, besides each app's own effects (see waiz-motion.php).
 *  - the intro ends by itself (CSS) or at a tap, then the first screen arrives piece by piece;
 *  - whatever is pressed springs back (the compositor scales it; the page draws nothing for it);
 *  - a balance that grows gives a short nod;
 *  - switching tabs gives a light haptic tick in Telegram, never on top of the app's own;
 *  - the apps' own endless effects that the compositor cannot run are moved by one quiet clock (see "the clock" below).
 * Everything moves with transform and opacity only. html.wm-lite and reduced motion keep it to the essentials. */
(() => {
  const d = document.documentElement, app = d.getAttribute('data-wm-app') || '';
  if (!app || window.__waizMotion) return;
  window.__waizMotion = true;
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches, lite = d.classList.contains('wm-lite');
  const ease = 'cubic-bezier(.22,1,.36,1)', canTranslate = !!(window.CSS && CSS.supports && CSS.supports('translate', '0 1px'));

  /* The first screen of each app, top to bottom: these arrive one after another when the intro leaves. */
  const ARRIVE = {
    learnify: ['.sl-head', '.sl-ledger', '.ticker', '.sl-rail', '.sl-seg', '.sl-stage', '.sl-main > .sl-row', '.sl-dock'],
    hearnify: ['.rh-head', '.rh-ledger', '.view.active .rh-home > *'],
    paldearn: ['.hdr', '.view > *'],
    waiz: ['.site-head, header', 'main h1', 'main .lede, main h1 + p', '#choose .ch-controls', 'main > section:not(#choose)'],
  };
  /* Numbers worth a nod when they grow (each app's balance). */
  const GAINS = {
    learnify: '.sl-led.is-points span, .sl-led.is-cash span',
    hearnify: '.rh-led.is-points, .rh-led.is-cash',
    paldearn: '.capsule .v',
    waiz: '',
  };
  /* Tabs and segmented controls: a light tick in Telegram when one is chosen. */
  const TABS = '[role="tab"], .sl-seg button, .rh-seg button, .rh-tabs button, .seg button, .tabs button, nav button, .dock button';
  /* What springs when pressed. Whole screens and big panels do not. */
  const PRESS = 'button, [role="button"], a[href], summary, label[for], .card, .tile, .pill, .chip';

  /* ── the intro ── */
  // The inline controller printed with the intro (waiz-motion.php) holds it until the app is ready and then sends wm:arrive.
  // Without that controller the intro leaves by its own CSS timing, and this follows it.
  const intro = document.getElementById('wmIntro');
  let arrived = false;
  d.addEventListener('wm:arrive', () => arrive());
  if (intro && d.classList.contains('wm-intro-on') && !intro.classList.contains('wm-hold')) {
    const done = () => { d.classList.remove('wm-intro-on'); if (intro.isConnected) intro.remove(); };
    intro.addEventListener('animationstart', (e) => { if (e.target === intro && e.animationName === 'wm-out') setTimeout(arrive, 140); });
    intro.addEventListener('animationend', (e) => { if (e.target === intro) done(); });
    intro.addEventListener('pointerdown', () => intro.classList.add('wm-leave'), { once: true });
  } else if (intro && !d.classList.contains('wm-intro-on')) intro.remove();

  function arrive() {
    if (arrived) return; arrived = true;
    if (reduce) return;
    const list = [], seen = new Set();
    for (const sel of ARRIVE[app] || []) {
      let found = [];
      try { found = document.querySelectorAll(sel); } catch { continue; }
      for (const el of found) {
        if (seen.has(el) || list.length >= 14) continue;
        const r = el.getBoundingClientRect();
        if (r.width < 8 || r.height < 8 || r.top > innerHeight || r.bottom < 0) continue;
        seen.add(el); list.push(el);
      }
    }
    list.forEach((el, i) => {
      const from = canTranslate ? { opacity: 0, translate: '0 18px' } : { opacity: 0 };
      const to = canTranslate ? { opacity: 1, translate: '0 0' } : { opacity: 1 };
      try { el.animate([from, to], { duration: lite ? 320 : 560, delay: Math.min(i, 10) * (lite ? 30 : 52), easing: ease, fill: 'backwards' }); } catch { /* old browser */ }
    });
  }

  /* ── pressing ── */
  let held = null;
  const release = () => {
    if (!held) return;
    const { el, a, s } = held; held = null;
    try { a.cancel(); el.animate([{ scale: String(s) }, { scale: '1.014' }, { scale: '1' }], { duration: 440, easing: ease }); } catch { /* old browser */ }
  };
  if (!reduce && canTranslate) {
    document.addEventListener('pointerdown', (e) => {
      if (e.button !== 0 || held) return;
      const el = e.target instanceof Element ? e.target.closest(PRESS) : null;
      if (!el || el.disabled || el.getAttribute('aria-disabled') === 'true' || el.closest('.wm-intro, input, textarea, select, [contenteditable="true"]')) return;
      const r = el.getBoundingClientRect(), big = Math.max(r.width, r.height);
      if (!big || r.width > 560 || r.height > 320) return;
      const s = Math.max(.955, 1 - Math.min(.045, 10 / big)); // small things press deeper than wide cards
      try { held = { el, s, a: el.animate([{ scale: '1' }, { scale: String(s) }], { duration: 120, easing: 'cubic-bezier(.2,.7,.3,1)', fill: 'forwards' }) }; } catch { held = null; }
    }, { capture: true, passive: true });
    for (const t of ['pointerup', 'pointercancel', 'dragstart']) document.addEventListener(t, release, { capture: true, passive: true });
    addEventListener('blur', release);
    document.addEventListener('scroll', release, { capture: true, passive: true });
  }

  /* ── a balance that grows gives a nod ── */
  const gainSel = GAINS[app];
  if (gainSel && !reduce && 'MutationObserver' in window) {
    const num = (t) => { const m = String(t || '').replace(/,/g, '').match(/-?\d+(?:\.\d+)?/); if (!m) return NaN; let v = parseFloat(m[0]); const u = /(\d)\s*([kKmM])\b/.exec(String(t)); if (u) v *= /m/i.test(u[2]) ? 1e6 : 1e3; return v; };
    const last = new WeakMap(), watched = new WeakSet();
    const nod = (el) => {
      try {
        el.animate([{ scale: '1' }, { scale: '1.12' }, { scale: '1' }], { duration: 520, easing: ease });
        if (!lite) el.animate([{ filter: 'brightness(1)' }, { filter: 'brightness(1.6)' }, { filter: 'brightness(1)' }], { duration: 640, easing: 'ease-out' });
      } catch { /* old browser */ }
    };
    const watch = () => {
      document.querySelectorAll(gainSel).forEach((el) => {
        if (watched.has(el)) return;
        watched.add(el); last.set(el, num(el.textContent));
        new MutationObserver(() => {
          const v = num(el.textContent), was = last.get(el); last.set(el, v);
          if (Number.isFinite(v) && Number.isFinite(was) && v > was) nod(el);
        }).observe(el, { childList: true, characterData: true, subtree: true });
      });
    };
    watch(); setTimeout(watch, 2500); setTimeout(watch, 8000); // apps draw their header after loading
  }

  /* ── now and then a band of light crosses the main button ── */
  // One pass every few seconds on the main buttons that are on screen (a custom element, so no app style can catch it).
  const CTA = { learnify: '.sl-cta', hearnify: '.rh-play', paldearn: '.btn-primary.hc-play', waiz: matchMedia('(pointer: coarse)').matches ? '.btn-cta.btn-tg, .pill-community' : '' }[app];
  if (CTA && !reduce && !lite && 'IntersectionObserver' in window) {
    const shown = new Set();
    const io = new IntersectionObserver((es) => es.forEach((e) => (e.isIntersecting ? shown.add(e.target) : shown.delete(e.target))), { threshold: 0.6 });
    const adopt = () => document.querySelectorAll(CTA).forEach((el) => { if (el.__wmCta) return; el.__wmCta = true; el.classList.add('wm-cta'); io.observe(el); });
    const sweep = () => {
      if (document.hidden) return;
      let n = 0;
      for (const el of shown) {
        if (!el.isConnected) { shown.delete(el); continue; }
        if (n >= 2) break;
        let band = el.querySelector(':scope > wm-sweep');
        if (!band) { band = document.createElement('wm-sweep'); band.setAttribute('aria-hidden', 'true'); el.append(band); }
        try { band.animate([{ transform: 'translateX(-140%) skewX(-18deg)' }, { transform: 'translateX(360%) skewX(-18deg)' }], { duration: 950, delay: n * 180, easing: 'cubic-bezier(.45,.05,.25,1)' }); } catch { /* old browser */ }
        n++;
      }
    };
    adopt(); setTimeout(adopt, 2500); setTimeout(adopt, 8000);
    let later = 0; // apps redraw their screens: look for new buttons once the page has settled after a change
    new MutationObserver(() => { if (!later) later = setTimeout(() => { later = 0; adopt(); }, 900); }).observe(document.body, { childList: true, subtree: true });
    setInterval(sweep, 5200);
  }

  /* ── can this phone afford the extras? ── */
  // Three seconds of frames once the first screen has settled: if two in five come late (a 60 Hz screen missed one), this
  // phone is "weak" for a week (localStorage wm-weak). Then the effects only the page can draw stand still (the clock below)
  // and waizearn.com shows its still scene, unless its visitor chose an effects mode (site.js listens for wm:weak).
  // The chooser measures real transitions. Do not benchmark the CPU at
  // boot or scan the whole document's animations on this page.
  if (app === 'waiz' && d.dataset.modules?.split(' ').includes('chooser')) return;
  const WEAK = 'wm-weak', WEEK = 7 * 864e5;
  let weak = false;
  try { const v = Number(localStorage.getItem(WEAK)); weak = v > 0 && Date.now() - v < WEEK; } catch { /* no storage */ }
  if (weak) d.classList.add('wm-weak');
  const judge = () => {
    weak = true; d.classList.add('wm-weak');
    try { localStorage.setItem(WEAK, String(Date.now())); } catch { /* no storage */ }
    d.dispatchEvent(new Event('wm:weak'));
  };
  // How fast this phone runs a small fixed piece of work: the fastest of three runs (an interruption only ever makes a run
  // slower), each in a task of its own so a slow phone never stalls for long. About 3 ms on a fast computer, 7-8 at half its
  // speed; over 9 ms (about three times slower) is weak. Frames alone do not tell: a slow phone can meet most of them while its main thread is busy.
  const speed = (done) => {
    const run = () => { const t = performance.now(); let x = 0; const a = new Float64Array(256); for (let i = 0; i < 40000; i++) { x += Math.sqrt(i + (x % 7)) * Math.sin(i * .37); a[(i * 7) & 255] += x; } return performance.now() - t + (a[3] > 1e300 ? 1 : 0); };
    const r = [];
    run(); // warms the engine up
    const next = () => { r.push(run()); if (r.length < 3) setTimeout(next, 60); else done(Math.min(...r)); };
    setTimeout(next, 60);
  };
  // The speed check runs at once, while the intro (or the loading page) is still covering the screen, so a weak phone has
  // its still effects before anyone sees the moving ones; the frame check follows once the first screen has settled.
  if (!weak && !reduce) speed((ms) => { if (ms > 9) judge(); });
  const probe = () => { if (!weak && !reduce && !document.hidden) frames(); };
  const frames = () => {
    let prev = 0, late = 0, all = 0;
    const end = performance.now() + 3000;
    const tick = (t) => {
      if (prev) { all++; if (t - prev > 25) late++; }
      prev = t;
      if (t < end && !document.hidden) { requestAnimationFrame(tick); return; }
      if (all > 20 && late / all > 0.4) judge();
    };
    requestAnimationFrame(tick);
  };
  // After the intro's arrival (or the page's load), once the first busy moments are over.
  let probed = false;
  const probeSoon = () => { if (!probed) { probed = true; setTimeout(probe, 2500); } };
  d.addEventListener('wm:arrive', probeSoon);
  if (document.readyState === 'complete') setTimeout(probeSoon, 1200); else addEventListener('load', () => setTimeout(probeSoon, 1200));

  /* ── the clock: endless effects the compositor cannot run ── */
  // An endless CSS animation of a ::before/::after, of an SVG part, or of anything but transform and opacity (a moving
  // background, a box-shadow, a custom property) makes the page draw every refresh of the screen, 60 to 144 times a second,
  // and every such picture also restyles all the other animated things. Those animations are paused and moved by this one
  // clock instead: 30 steps a second, only while they are on screen, not during the still parts of their cycle (a shine that
  // rests 70% of the time costs nothing while it rests), and not while a finger is on the screen or the page scrolls, when
  // smoothness matters most. A phone that falls behind gets fewer steps, then still pictures. Transform and opacity
  // animations of real elements are left alone: the compositor runs them without the page.
  if (!reduce && typeof CSSAnimation !== 'undefined' && 'IntersectionObserver' in window && !/[?&]motion=noclock\b/.test(location.search)) { // ?motion=noclock: off, to compare
    const FREE = new Set(['transform', 'opacity', 'translate', 'scale', 'rotate', 'offset', 'computedOffset', 'easing', 'composite']);
    const SKIP = '.wm-intro, #boot, #boot-v2, #loadingScreen, [aria-busy="true"], .spinner, .loading, .is-loading';
    const kept = new Map(); // animation → { t: its own time, dur, rest: [[from, to], ...] in parts of a cycle, still: shows a rest value }
    const onScreen = new Set();
    const io = new IntersectionObserver((es) => es.forEach((e) => (e.isIntersecting ? onScreen.add(e.target) : onScreen.delete(e.target))), { rootMargin: '40px' });
    const host = (el) => (el instanceof SVGElement && el.ownerSVGElement ? el.ownerSVGElement : el);
    const pageDrawn = (a) => {
      if (!(a instanceof CSSAnimation) || !a.effect || !a.effect.target || a.playState !== 'running') return false;
      const timing = a.effect.getTiming();
      if (timing.iterations !== Infinity || !(Number(timing.duration) > 0)) return false;
      const el = a.effect.target;
      if (el.closest && el.closest(SKIP)) return false;
      if (a.effect.pseudoElement || el instanceof SVGElement) return true;
      // A custom property (an angle turning a conic gradient, say) is listed by no keyframe here, and only the page can move it.
      const props = a.effect.getKeyframes().flatMap((k) => Object.keys(k)).filter((p) => !FREE.has(p) || p === 'transform' || p === 'opacity' || p === 'translate' || p === 'scale' || p === 'rotate');
      return !props.length || props.some((p) => !FREE.has(p));
    };
    const META = new Set(['offset', 'computedOffset', 'easing', 'composite']);
    const same = (x, y) => { // two keyframes that show the same thing
      const px = Object.keys(x).filter((p) => !META.has(p)), py = Object.keys(y).filter((p) => !META.has(p));
      return px.length > 0 && px.length === py.length && px.every((p) => x[p] === y[p]);
    };
    const restOf = (a) => { // the stretches of a cycle where nothing changes, as parts of the cycle
      const ks = a.effect.getKeyframes(), out = [];
      for (let i = 0; i + 1 < ks.length; i++) if (ks[i + 1].computedOffset > ks[i].computedOffset && same(ks[i], ks[i + 1])) out.push([ks[i].computedOffset, ks[i + 1].computedOffset]);
      return out;
    };
    // Pald Earn sets endless shimmers on ::before/::after of elements that also float or bob. Chrome then draws the page at
    // the full rate of the screen even when the shimmer is paused, so those shimmers are taken off (the element shows its
    // still look). Spinners and anything loading keep turning.
    const dropPseudo = app === 'paldearn';
    const SPINNER = /^(spin|spinner|rotate|loader|loading)$|load|busy/i; // loading spinners keep turning (a decorative "om-spin" does not count)
    // On a weak phone Pald Earn's endless decorations (bobs, floats, sparks: some twenty) stand still too: each still asks
    // for a couple of the page's pictures a second. Tickers, marquees, spinners and loaders keep moving.
    const decor = (a) => app === 'paldearn' && a instanceof CSSAnimation && a.playState === 'running' && a.effect && a.effect.target && a.effect.getTiming().iterations === Infinity
      && !SPINNER.test(a.animationName || '') && !/tick|slide|marquee|scroll|progress/i.test(a.animationName || '') && !(a.effect.target.closest && a.effect.target.closest(SKIP));
    const adopt = () => {
      for (const a of document.getAnimations()) {
        if (calm && !kept.has(a) && !pageDrawn(a) && decor(a)) { still(a); continue; }
        if (kept.has(a) || !pageDrawn(a)) continue;
        if ((calm || (dropPseudo && a.effect.pseudoElement)) && !SPINNER.test(a.animationName || '')) { still(a); continue; }
        try {
          const tm = a.effect.getTiming(), dir = String(tm.direction || 'normal');
          kept.set(a, { t: Number(a.currentTime) || 0, dur: Number(tm.duration), delay: Number(tm.delay) || 0, alt: dir.startsWith('alternate'), rev: dir.endsWith('reverse'), rest: restOf(a), still: false });
          a.pause(); io.observe(host(a.effect.target));
        } catch { /* leave it as it was */ }
      }
      if (kept.size && !timer) { last = performance.now(); restart(); }
    };
    const born = performance.now();
    // On waizearn.com a phone keeps these few effects (portal light, button flows) still: each step of them is a whole scene
    // to draw, while everything the compositor moves (aurora, light, stars, motes) keeps moving. A computer steps them.
    const coarse = matchMedia('(pointer: coarse)').matches;
    let hz = lite ? 12 : 30, timer = 0, last = performance.now(), quietUntil = 0, calm = weak || (app === 'waiz' && coarse) || /[?&]motion=calm\b/.test(location.search), sum = 0, n = 0; // ?motion=calm: still from the start
    // Standing still means taken off, not paused: Chrome keeps drawing for paused animations (measured), while a taken-off
    // one shows the element's own still look (for these effects: the light off-screen, the pulse invisible, the gradient at rest).
    const still = (a) => { try { a.cancel(); } catch { /* gone */ } };
    d.addEventListener('wm:weak', () => { calm = true; for (const a of kept.keys()) still(a); kept.clear(); adopt(); });
    const step = () => {
      const now = performance.now(), dt = Math.min(now - last, 250); last = now;
      if (!kept.size) { clearInterval(timer); timer = 0; return; } // nothing to move: the clock sleeps until adopt() finds work
      if (calm || document.hidden || now < quietUntil) { sum = n = 0; return; }
      // Each step is a picture the page must draw. If the steps come in late on average (the phone cannot draw that many,
      // after the first busy seconds), fewer steps: 30 → 12 a second; if even those come late, the effects stand still.
      if (now - born > 4000) {
        sum += dt; n++;
        if (sum > 2000) {
          const late = sum / n > 1150 / hz;
          sum = n = 0;
          if (late) { if (hz > 12) { hz = 12; restart(); } else calm = true; return; }
        }
      }
      for (const [a, k] of kept) {
        const el = a.effect && a.effect.target;
        if (!el || !el.isConnected || a.playState === 'idle' || a.playState === 'finished') { kept.delete(a); continue; }
        if (!onScreen.has(host(el))) continue;
        k.t += dt;
        const local = k.t - k.delay;
        let p = local < 0 ? -1 : (local % k.dur) / k.dur;
        if (p >= 0 && (k.alt ? Math.floor(local / k.dur) % 2 === 1 : false) !== k.rev) p = 1 - p; // the cycle runs backwards
        const resting = p >= 0 && k.rest.some(([f, t]) => p > f && p < t);
        if (resting && k.still) continue; // already showing that stretch's value: nothing to draw
        k.still = resting;
        try { a.currentTime = k.t; } catch { kept.delete(a); }
      }
    };
    const restart = () => { clearInterval(timer); timer = setInterval(step, 1000 / hz); };
    const hold = (ms) => () => { quietUntil = performance.now() + ms; };
    for (const [type, ms] of [['touchstart', 900], ['pointerdown', 700], ['wheel', 500], ['touchmove', 700]]) addEventListener(type, hold(ms), { passive: true, capture: true });
    addEventListener('scroll', hold(450), { passive: true, capture: true });
    adopt(); restart();
    setInterval(adopt, 1500); // apps start new effects as they draw new screens
  }

  /* ── a light tick for tabs, never on top of the app's own haptics ── */
  const tg = window.Telegram && window.Telegram.WebApp, hf = tg && tg.HapticFeedback;
  if (hf && typeof tg.isVersionAtLeast === 'function' && tg.isVersionAtLeast('6.1')) {
    let lastBuzz = 0;
    for (const m of ['impactOccurred', 'notificationOccurred', 'selectionChanged']) {
      const f = hf[m];
      if (typeof f === 'function') hf[m] = function (...args) { lastBuzz = Date.now(); return f.apply(this, args); };
    }
    document.addEventListener('click', (e) => {
      const el = e.target instanceof Element ? e.target.closest(TABS) : null;
      if (!el) return;
      setTimeout(() => { if (Date.now() - lastBuzz > 100) { try { hf.selectionChanged(); } catch { /* not in Telegram */ } } }, 30);
    }, { capture: true, passive: true });
  }
})();

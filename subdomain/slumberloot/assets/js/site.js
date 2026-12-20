/* Waiz Earn — upcoming game sites (2026-12-19). Dependency-free and deferred; every page works fully without it. */
(() => {
  'use strict';
  const d = document, root = d.documentElement, IO = 'IntersectionObserver' in window;
  const lite = () => root.classList.contains('fx-lite');

  /* SVG scenes animate with SMIL (Tracearn's tracer), which CSS cannot pause: follow the same switches by hand. */
  const svgs = Array.from(d.querySelectorAll('svg[data-smil]'));
  const syncSvg = () => svgs.forEach((s) => {
    if (typeof s.pauseAnimations !== 'function') return;
    if (lite()) { s.pauseAnimations(); if (s.getCurrentTime() < 4) s.setCurrentTime(4); }
    else if (root.classList.contains('fx-pause') || d.hidden) s.pauseAnimations();
    else s.unpauseAnimations();
  });
  if (svgs.length) {
    syncSvg();
    new MutationObserver(syncSvg).observe(root, { attributes: true, attributeFilter: ['class'] });
    d.addEventListener('visibilitychange', syncSvg);
  }

  /* Header turns solid once the page leaves the top. */
  const hdr = d.querySelector('[data-hdr]');
  if (hdr && IO) {
    const s = d.createElement('div');
    s.setAttribute('aria-hidden', 'true');
    s.style.cssText = 'position:absolute;top:0;left:0;width:1px;height:40px;pointer-events:none';
    d.body.prepend(s);
    new IntersectionObserver(([e]) => hdr.classList.toggle('is-stuck', !e.isIntersecting)).observe(s);
  } else if (hdr) hdr.classList.add('is-stuck');

  /* Reveal on scroll; anything still hidden after three seconds shows anyway. */
  const rv = d.querySelectorAll('.rv');
  const showAll = () => rv.forEach((el) => el.classList.add('in'));
  if (IO && !lite()) {
    const io = new IntersectionObserver((list) => list.forEach((e) => {
      if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); }
    }), { rootMargin: '0px 0px -8% 0px', threshold: 0.06 });
    rv.forEach((el) => io.observe(el));
    setTimeout(() => { if (d.readyState === 'complete' && !d.querySelector('.rv.in')) showAll(); }, 3000);
  } else showAll();

  /* The scene only moves while it is on screen. */
  const hero = d.querySelector('.hero');
  if (hero && IO) new IntersectionObserver(([e]) => root.classList.toggle('fx-pause', !e.isIntersecting)).observe(hero);

  /* Frame budget: if the first second and a half of motion runs slower than ~28 fps, keep the still version for the
     rest of the visit (the same rule as the app sites). */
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
})();

/*
 * Waiz Earn — the homepage's recent 5-star reviews (2026-11-04).
 *
 * The track is a scroll-snap strip that works without script (swipe or scroll). With script it
 * advances every 6 s while it is on screen, the tab is visible, nothing inside it is hovered or
 * focused and motion is allowed; the pause button stops it for the visit (WCAG 2.2.2). With effects
 * off (the default since 2026-11-05) it starts paused and Play starts it. Previous /
 * next move one card, the dots follow the scroll position. It is labelled as a selection on the
 * page and always links to every review, critical ones included.
 */

const W = window.Waiz || {};
const box = document.querySelector('[data-rv-show]');
if (box) init(box);

function init(root) {
  const track = root.querySelector('.rv-track');
  const slides = track ? Array.from(track.children) : [];
  if (slides.length < 2) return;
  const dots = Array.from(root.querySelectorAll('.rv-dots i'));
  const prev = root.querySelector('[data-rv-prev]');
  const next = root.querySelector('[data-rv-next]');
  const play = root.querySelector('[data-rv-play]');
  const motionOK = () => (W.prefs ? W.prefs.motionOK() : !matchMedia('(prefers-reduced-motion: reduce)').matches);
  const effectsOn = () => (W.prefs ? W.prefs.effects() : (document.documentElement.getAttribute('data-effects') || 'off')) !== 'off';
  let userPaused = !motionOK() || !effectsOn(), hover = false, focus = false, inView = false;

  const offset = (i) => slides[i].offsetLeft - slides[0].offsetLeft;
  const current = () => {
    const x = track.scrollLeft;
    let best = 0, gap = Infinity;
    slides.forEach((s, i) => { const d = Math.abs(offset(i) - x); if (d < gap) { gap = d; best = i; } });
    return best;
  };
  const atEnd = () => track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
  const go = (i) => {
    const n = (i + slides.length) % slides.length;
    track.scrollTo({ left: offset(n), behavior: motionOK() && effectsOn() ? 'smooth' : 'auto' });
  };
  const step = (d) => {
    if (d > 0 && atEnd()) go(0);
    else if (d < 0 && track.scrollLeft <= 2) go(slides.length - 1);
    else go(current() + d);
  };

  let ticking = false;
  track.addEventListener('scroll', () => {
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(() => {
      ticking = false;
      const c = atEnd() ? slides.length - 1 : current();
      dots.forEach((d, i) => d.classList.toggle('on', i === c));
    });
  }, { passive: true });

  prev?.addEventListener('click', () => step(-1));
  next?.addEventListener('click', () => step(1));
  const paint = () => {
    if (!play) return;
    play.dataset.state = userPaused ? 'paused' : 'playing';
    play.setAttribute('aria-label', userPaused ? (play.dataset.labelPlay || 'Play') : (play.dataset.labelPause || 'Pause'));
  };
  play?.addEventListener('click', () => { userPaused = !userPaused; paint(); });
  paint();

  root.addEventListener('pointerenter', () => { hover = true; });
  root.addEventListener('pointerleave', () => { hover = false; });
  root.addEventListener('focusin', () => { focus = true; });
  root.addEventListener('focusout', (e) => { if (!root.contains(e.relatedTarget)) focus = false; });
  if ('IntersectionObserver' in window) new IntersectionObserver((en) => { inView = en[0].isIntersecting; }, { threshold: 0.35 }).observe(root);
  else inView = true;
  document.addEventListener('waiz:prefs', () => { if (!motionOK() || !effectsOn()) { userPaused = true; paint(); } });

  setInterval(() => {
    if (userPaused || hover || focus || !inView || document.hidden || !motionOK()) return;
    step(1);
  }, 6000);
}

/* Fine pointer depth on the public chooser. The light field is owned by worlds.js. */
const W = window.Waiz || {};
const root = document.documentElement;
const hero = document.getElementById('choose');
if (hero) start();

function start() {
  const fine = matchMedia('(pointer: fine)');
  const effects = () => (W.prefs ? W.prefs.effects() : (root.getAttribute('data-effects') || 'full'));
  let inView = true, visible = !document.hidden, raf = 0;

  /* ----------------------------------------------------------- pointer --- */
  const ptr = { x: 0, y: 0, tx: 0, ty: 0, active: false, card: null, mx: 50, my: 30 };
  hero.addEventListener('pointermove', (e) => {
    if (!fine.matches || e.pointerType !== 'mouse' || effects() !== 'full' || window.WaizWorlds?.light()) return;
    const r = hero.getBoundingClientRect();
    ptr.tx = Math.max(-1, Math.min(1, ((e.clientX - r.left) / r.width) * 2 - 1));
    ptr.ty = Math.max(-1, Math.min(1, ((e.clientY - r.top) / r.height) * 2 - 1));
    const card = e.target.closest?.('.app-card[data-pos="active"]');
    if (card) {
      const shell = card.querySelector(innerWidth >= 1024 ? '.cw .shell' : '.ct .shell');
      const cr = shell?.getBoundingClientRect();
      if (cr && cr.width) { ptr.mx = ((e.clientX - cr.left) / cr.width) * 100; ptr.my = ((e.clientY - cr.top) / cr.height) * 100; ptr.card = card; }
    } else ptr.card = null;
    ptr.active = true;
    wake();
  }, { passive: true });
  hero.addEventListener('pointerleave', () => { ptr.tx = 0; ptr.ty = 0; ptr.card = null; ptr.active = true; wake(); });

  /* --------------------------------------------------------- scheduler --- */
  // The pointer's depth and shine: eased over a few frames after the mouse moves, then the loop sleeps.
  function running() { return visible && inView && effects() !== 'off' && ptr.active; }
  function wake() { if (!raf && running()) { raf = requestAnimationFrame(frame); } }
  function frame() {
    raf = 0;
    ptr.x += (ptr.tx - ptr.x) * .1;
    ptr.y += (ptr.ty - ptr.y) * .1;
    const settled = Math.abs(ptr.tx - ptr.x) < .002 && Math.abs(ptr.ty - ptr.y) < .002;
    if (fine.matches && W.prefs?.motionOK?.() !== false) {
      hero.style.setProperty('--px', ptr.x.toFixed(3));
      hero.style.setProperty('--py', ptr.y.toFixed(3));
      if (ptr.card) { ptr.card.style.setProperty('--mx', ptr.mx.toFixed(1) + '%'); ptr.card.style.setProperty('--my', ptr.my.toFixed(1) + '%'); }
    }
    if (settled) ptr.active = false;
    if (running()) raf = requestAnimationFrame(frame);
  }

  /* ------------------------------------------------------------- hooks --- */
  document.addEventListener('visibilitychange', () => { visible = !document.hidden; if (visible) wake(); });
  if ('IntersectionObserver' in window) new IntersectionObserver((en) => { inView = en[0].isIntersecting; if (inView) wake(); }).observe(hero);
  document.addEventListener('waiz:prefs', () => { if (effects() === 'off') { hero.style.removeProperty('--px'); hero.style.removeProperty('--py'); } wake(); });
  wake();
}

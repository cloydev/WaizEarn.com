/**
 * Orchestrator.
 *
 * The screen is already complete when this runs - index.php rendered every app,
 * earner, ticker line and button server-side. Everything here is motion and
 * live refresh, so a failure in any module leaves a usable hub behind.
 */
import { boot, isTelegram, openLink } from './telegram.js';
import { ShardField } from './shards.js';
import { PrismCore } from './prism.js';
import { Rail } from './rail.js?v=20261007';
import { bindLaunch } from './launch.js';

// Boot state arrives as a JSON data block (#whBoot), not an inline script — the
// hub's CSP allows none, which is why window.WH_BOOT used to be undefined and
// every API call lost its base path. Mirrored onto window for anything else.
const BOOT = (() => {
  try {
    const el = document.getElementById('whBoot');
    if (el) return JSON.parse(el.textContent || '{}');
  } catch (_) { /* fall through */ }
  return window.WH_BOOT || {};
})();
window.WH_BOOT = BOOT;
const base = BOOT.base || '';

const telegramBoot = boot();
if (telegramBoot.ok && telegramBoot.initData) window.WaizNotice?.start(async () => {
  const controller = new AbortController(), timeout = setTimeout(() => controller.abort(), 12000);
  try {
    const res = await fetch(base + '/api/activity-notices.php', {
      method: 'POST', body: new URLSearchParams({ initData: telegramBoot.initData }),
      cache: 'no-store', signal: controller.signal,
    });
    if (!res.ok) throw new Error('Activity updates unavailable');
    return await res.json();
  } finally { clearTimeout(timeout); }
});

const stage = document.getElementById('stage');
const gems = Array.from(document.querySelectorAll('.app-card'));

/* The chooser is a CSS grid, so there is nothing to position here. That is
   deliberate: the previous absolute layout needed JS to be correct, and a
   single animation collision was enough to leave every card invisible. */

/* ------------------------------------------------------------ atmosphere -- */
let shards = null;
let core = null;

try {
  const canvas = document.getElementById('shards');
  if (canvas) shards = new ShardField(canvas, { tint: gems[0]?.dataset.accent || '#7B4DFF' });
} catch (e) { /* the hub is fully usable without particles */ }

try {
  const canvas = document.getElementById('prismCanvas');
  if (canvas) {
    core = new PrismCore(canvas, { tint: gems[0]?.dataset.accent || '#7B4DFF' });
    // Idle glow is the blend of every active app accent.
    core.blend(gems.map((g) => g.dataset.accent).filter(Boolean));
  }
} catch (e) { /* likewise without the core */ }

/* ------------------------------------------------------------------ rail -- */
try {
  const railEl = document.getElementById('rail');
  if (railEl) {
    railEl.dataset.rows = String((BOOT.settings && BOOT.settings.rail_rows) || 3);
    new Rail(railEl, { base });
  }
} catch (e) { /* the server-rendered rail stays as-is */ }

/* ------------------------------------------------------- floating promo --
   The lines rotate with a real exit and entrance, not a scroll. Each line
   leaves upward, is swapped while invisible, then arrives from below. */
(() => {
  const lines = Array.isArray(BOOT.ticker) ? BOOT.ticker.filter(Boolean) : [];
  const el = document.getElementById('promoText');
  if (!el || lines.length < 2) return;
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  let i = 0;
  setInterval(() => {
    if (document.hidden) return;              // never animate off-screen
    el.classList.add('out');
    setTimeout(() => {
      i = (i + 1) % lines.length;
      el.textContent = lines[i];
      el.classList.remove('out');
      el.classList.add('in');
      requestAnimationFrame(() => requestAnimationFrame(() => el.classList.remove('in')));
    }, 340);
  }, 5200);
})();

/* -------------------------------------------------------------- launches -- */
if (stage && gems.length) bindLaunch({ stage, gems, shards, core, base });

/* Action buttons route through the Telegram opener when it is available. */
document.querySelectorAll('.btn[href], .earn-more[href]').forEach((btn) => {
  btn.addEventListener('click', (event) => {
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.button > 0) return;
    if (!isTelegram()) return;               // plain browsers follow the href
    event.preventDefault();
    openLink(btn.getAttribute('href'), btn.dataset.linkType || 'telegram');
  });
});

/* The More sheet, only present when the admin activated a third button. */
(() => {
  const moreBtn = document.getElementById('moreBtn');
  const sheet = document.getElementById('moreSheet');
  if (!moreBtn || !sheet) return;
  const setOpen = (open) => {
    sheet.hidden = !open;
    moreBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  };
  moreBtn.addEventListener('click', () => setOpen(sheet.hidden));
  sheet.addEventListener('click', (e) => { if (e.target === sheet) setOpen(false); });
  sheet.querySelectorAll('[data-sheet-close]').forEach((b) => b.addEventListener('click', () => setOpen(false)));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setOpen(false); });
})();

/* ------------------------------------------------- preview safety report -- */
/* The dashboard's Layout Safety Check reads this from inside the iframe. */
window.WH_AUDIT = () => {
  const problems = [];
  const box = stage ? stage.getBoundingClientRect() : null;
  gems.forEach((el, i) => {
    const r = el.getBoundingClientRect();
    const cs = getComputedStyle(el);
    // Visibility first: a card can be perfectly placed and still unusable.
    if (Number(cs.opacity) < 0.9) problems.push(`Card ${i + 1} is not visible (opacity ${cs.opacity}).`);
    if (cs.visibility === 'hidden' || cs.display === 'none') problems.push(`Card ${i + 1} is hidden.`);
    if (r.width < 40 || r.height < 40) problems.push(`Card ${i + 1} is too small to tap (${Math.round(r.width)}x${Math.round(r.height)}).`);
    // In the snap rail cards legitimately sit beyond the visible box; that is
    // scrolling, not overflow. Only the grid must stay inside.
    const railing = (document.getElementById('appGrid')?.scrollWidth || 0) > (document.getElementById('appGrid')?.clientWidth || 0) + 1;
    if (!railing && box && (r.right > box.right + 1 || r.left < box.left - 1)) problems.push(`Card ${i + 1} sits outside the chooser.`);
    gems.forEach((other, j) => {
      if (j <= i) return;
      const o = other.getBoundingClientRect();
      if (r.left < o.right - 1 && o.left < r.right - 1 && r.top < o.bottom - 1 && o.top < r.bottom - 1) {
        problems.push(`Cards ${i + 1} and ${j + 1} overlap.`);
      }
    });
  });
  const app = document.getElementById('app');
  const scrolls = document.documentElement.scrollHeight > document.documentElement.clientHeight + 1
    || (app && app.scrollHeight > app.clientHeight + 1);
  return {
    mode: document.getElementById('appGrid')?.dataset.count > 6 ? 'rail' : 'grid',
    apps: gems.length,
    overlaps: problems,
    scrolls: !!scrolls,
    viewport: { w: window.innerWidth, h: window.innerHeight },
  };
};

/* --------------------------------------------------- §83 balance details --
   Tapping the total opens the per-app split. Kept as a sheet on the same
   screen, because seeing your own breakdown should never navigate. */
(() => {
  const purse = document.getElementById('purse');
  const sheet = document.getElementById('balanceSheet');
  if (!purse || !sheet) return;

  let lastFocus = null;
  const open = () => {
    lastFocus = document.activeElement;
    sheet.hidden = false;
    // A frame between unhiding and the class, or the transform has nothing
    // to transition from and the sheet simply appears.
    requestAnimationFrame(() => sheet.classList.add('is-open'));
    sheet.querySelector('[data-balance-close]')?.focus();
  };
  const close = () => {
    sheet.classList.remove('is-open');
    const done = () => { sheet.hidden = true; sheet.removeEventListener('transitionend', done); };
    sheet.addEventListener('transitionend', done);
    // Reduced motion skips the transition, so nothing would fire the handler.
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) { sheet.hidden = true; }
    if (lastFocus instanceof HTMLElement) lastFocus.focus();
  };

  purse.addEventListener('click', open);
  purse.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); }
  });
  sheet.addEventListener('click', (e) => { if (e.target === sheet) close(); });
  sheet.querySelectorAll('[data-balance-close]').forEach((b) => b.addEventListener('click', close));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !sheet.hidden) close(); });
})();

/* ------------------------------------------------- entrance sequencing --
   The CSS resting state is VISIBLE. Opting in here is what makes the entrance
   run at all, and it is retired the moment it is done, the page is hidden, or
   a short timeout elapses — so a throttled animation can never leave the
   screen blank. */
(() => {
  const root = document.documentElement;
  const grid = document.getElementById('appGrid');

  const settle = () => {
    root.classList.remove('wh-entering');
    root.classList.add('wh-settled');
    if (grid) grid.classList.add('entrance-done');
  };
  window.WH_SETTLE = settle;

  // A page that is not visible will never animate, so do not hide anything.
  const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduced || document.visibilityState !== 'visible') { settle(); return; }

  root.classList.add('wh-entering');

  // Longest path: 480ms delay + 500ms duration, plus a margin.
  const timer = setTimeout(settle, 1150);

  // Retire as soon as the last thing to arrive has arrived.
  const last = document.querySelector('.actions.reveal')
            || (grid ? grid.lastElementChild : null);
  if (last) {
    last.addEventListener('animationend', () => { clearTimeout(timer); settle(); }, { once: true });
  }
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') { clearTimeout(timer); settle(); }
  });
  window.addEventListener('pageshow', () => { clearTimeout(timer); settle(); });
})();

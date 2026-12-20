/*
 * Waiz Earn — the app chooser (homepage).
 *
 * One selection event drives everything together: card placement, the active
 * title and official link (already in each card's HTML), the selected dot and
 * the world theme are committed at once; only the background scene waits for
 * its image to decode. The scene crossfade never keeps more than two layers,
 * and a newer selection supersedes an older one mid-flight (transitionId).
 *
 * Rotation (8 s) runs only while motion is allowed, the hero is on screen, the
 * tab is visible and nobody is hovering, dragging or has a dialog open. Focus
 * inside the chooser or a manual selection pauses it until the user presses
 * Play (WAI carousel pattern). Automatic changes are never announced.
 */

const W = window.Waiz || {};
const root = document.documentElement;
const el = document.querySelector('[data-chooser]');
const dataEl = document.getElementById('chooserData');

if (el && dataEl) init();

function init() {
  let data;
  try { data = JSON.parse(dataEl.textContent); } catch { return; }
  const cards = Array.from(el.querySelectorAll('.app-card'));
  const N = cards.length;
  if (!N) return;

  const stage = el.querySelector('[data-stage]');
  const track = el.querySelector('[data-ch-track]');
  const dots = Array.from(el.querySelectorAll('[data-ch-go]'));
  const btnPrev = el.querySelector('[data-ch-prev]');
  const btnNext = el.querySelector('[data-ch-next]');
  const btnPlay = el.querySelector('[data-ch-play]');
  const live = el.querySelector('[data-ch-status]');
  const prep = el.querySelector('[data-ch-prep]');
  const layersBox = document.querySelector('[data-scene-layers]');
  const hero = document.getElementById('choose');
  const mqDesk = matchMedia('(min-width: 1024px)');
  const mqPortrait = matchMedia('(orientation: portrait)');
  const t = (k, vars = {}) => String(data.i18n?.[k] ?? k).replace(/:(\w+)/g, (m, key) => (key in vars ? vars[key] : m));
  const names = data.names || [];
  const motionOK = () => (W.prefs ? W.prefs.motionOK() : !matchMedia('(prefers-reduced-motion: reduce)').matches);
  // Off leaves manual controls and the explicit Play action available.
  const effectsOn = () => (W.prefs ? W.prefs.effects() : (root.getAttribute('data-effects') || 'off')) !== 'off';
  const saveData = !!(navigator.connection && (navigator.connection.saveData || /(^|-)2g$/.test(navigator.connection.effectiveType || '')));

  const state = {
    activeApp: Number(data.active) || 0,
    requestedApp: Number(data.active) || 0,
    phase: 'idle',            // idle | preparing | fading
    transitionId: 0,
    userPaused: !motionOK(),  // explicit pause (or no motion allowed): Play is required
    hover: false, dragging: false, dialogOpen: false,
    tabVisible: !document.hidden, inView: true,
  };
  const transitions = window.WaizWorlds?.mount(hero?.querySelector('[data-scene]'), stage);
  const decoded = new Map();   // url -> Promise<HTMLImageElement>
  const compactArt = window.WaizWorlds?.light() || saveData;

  /* ------------------------------------------------------------ images --- */
  // Reading viewport metrics while the card styles are dirty can synchronously
  // flush the entire mobile page. Sample on resize, never on selection.
  let viewportWidth, pixelRatio;
  function measureViewport() {
    viewportWidth = window.innerWidth || document.documentElement.clientWidth;
    pixelRatio = Math.min(window.devicePixelRatio || 1, 2.5);
  }
  measureViewport();
  addEventListener('resize', measureViewport, {passive:true});
  const vw = () => viewportWidth;
  const dpr = () => pixelRatio;
  const pick = (list, need) => { // list: [[url, width], …] ascending
    if (!list || !list.length) return '';
    for (const [url, w] of list) if (w >= need) return url;
    return list[list.length - 1][0];
  };
  const sceneUrl = (app) => {
    if (!app?.art) return '';
    const portrait = mqPortrait.matches;
    if (portrait && vw() <= 480) return app.scene.portrait[0][0];
    // Same choice as the server's sizes: the scene sits under overlays, so 1280 serves up to 1500 px wide.
    const need = vw() * (compactArt ? 1 : dpr()) * (portrait ? 1 : (vw() < 1500 ? .88 : 1));
    return pick(app.scene[portrait ? 'portrait' : 'landscape'], need);
  };
  // Match the responsive markup without forcing a layout in a click handler.
  const wideUrl = app => pick(app?.wide, Math.min(760, vw() * .5) * (compactArt ? 1 : dpr()));
  const tallUrl = app => pick(app?.tall, Math.min(compactArt || vw() <= 480 ? 448 : 672, Math.min(340, vw() * .78) * (saveData ? 1 : dpr())));

  function decode(url, priority = 'auto') {
    if (!url) return Promise.reject(new Error('no url'));
    if (decoded.has(url)) return decoded.get(url);
    const p = new Promise((resolve, reject) => {
      const img = new Image();
      img.decoding = 'async';
      img.fetchPriority = priority;
      const done = () => resolve(img);
      if (typeof img.decode !== 'function') { img.onload = done; img.onerror = () => reject(new Error('load failed')); }
      img.src = url;
      if (typeof img.decode === 'function') img.decode().then(done, () => (img.complete && img.naturalWidth ? done() : reject(new Error('decode failed'))));
    });
    p.catch(() => { if (decoded.get(url) === p) decoded.delete(url); });
    decoded.set(url, p);
    return p;
  }

  /* --------------------------------------------------- preparation label --- */
  let prepTimer = 0, prepHide = 0;
  function showPrep(text, tone = 'busy', delay = 250) {
    if (!prep) return;
    clearTimeout(prepTimer); clearTimeout(prepHide);
    prepTimer = setTimeout(() => { prep.textContent = text; prep.dataset.tone = tone; prep.hidden = false; }, delay);
  }
  function endPrep(text, tone, holdMs) {
    if (!prep) return;
    clearTimeout(prepTimer); clearTimeout(prepHide);
    if (prep.hidden && tone === 'done') return; // fast path: nothing was ever shown
    prep.textContent = text; prep.dataset.tone = tone; prep.hidden = false;
    prepHide = setTimeout(() => { prep.hidden = true; }, holdMs);
  }

  /* ------------------------------------------------------------- scene --- */
  // Two slots at most. `base` is fully visible underneath; `top` fades in over it.
  let fade = null;
  function currentLayers() { return Array.from(layersBox?.children || []); }
  function makeLayer(img) {
    const div = document.createElement('div');
    div.className = 'scene-layer';
    img.alt = ''; img.decoding = 'async';
    div.appendChild(img);
    return div;
  }
  function swapScene(img, slug) {
    if (!layersBox) return;
    const layers = currentLayers();
    // Retain the dominant layer on rapid input without forcing style resolution.
    const keep = fade && (fade.effect?.getComputedTiming().progress || 0) < .5 ? layers[0] : layers.at(-1);
    fade?.cancel();
    fade = null;
    for (const old of layers) if (old !== keep) old.remove();
    if (keep) keep.style.opacity = '1';
    if (keep?.contains(img)) { finishFade(keep); return; }
    const top = makeLayer(img);
    layersBox.appendChild(top);
    top.dataset.scene = slug;
    if (!motionOK() || !effectsOn() || !top.animate) { finishFade(top); return; }
    top.style.opacity = '0';
    const cinematic = W.prefs?.effects() === 'full' && !window.WaizWorlds?.light() && mqDesk.matches;
    const frames = [{opacity:0}, {opacity:1}];
    fade = top.animate(frames, { duration: (cinematic ? 520 : 260), easing: 'cubic-bezier(.22,1,.36,1)', fill: 'forwards' });
    state.phase = 'fading';
    const pending = fade;
    fade.finished.then(() => { if (fade === pending) finishFade(top); }).catch(() => { /* superseded */ });
  }
  function finishFade(top) {
    top.style.opacity = '1';
    try { fade?.cancel(); } catch { /* ignore */ }
    fade = null;
    currentLayers().forEach((n) => { if (n !== top) n.remove(); });
    state.phase = 'idle';
  }
  function fadeToGradient() {
    // The theme gradient underneath is always there; reveal it rather than keep another world's art.
    const layers = currentLayers();
    if (!layers.length) return;
    if (fade) { try { fade.cancel(); } catch { /* ignore */ } fade = null; }
    layers.forEach((n) => {
      if (!motionOK() || !effectsOn()) { n.remove(); return; }
      const a = n.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 220, easing: 'ease', fill: 'forwards' });
      a.finished.then(() => n.remove()).catch(() => n.remove());
    });
    state.phase = 'idle';
  }

  function prepareScene(index, id) {
    const app = data.apps[index];
    if (!app?.art) { fadeToGradient(); endPrep('', 'done', 0); return; }
    const url = sceneUrl(app);
    const shown = currentLayers();
    const img = shown[0]?.querySelector('img');
    const already = shown.length === 1 && shown[0].dataset.scene === app.slug && !fade
      && (img?.currentSrc || img?.src) === new URL(url, document.baseURI).href;
    if (already) { endPrep(t('ready'), 'done', 0); return; }
    state.phase = 'preparing';
    showPrep(t('preparing', { name: names[index] || app.slug }));
    decode(url, 'high').then(image => {
      if (id !== state.transitionId) return; // superseded by a newer choice
      swapScene(image, app.slug);
      endPrep(t('ready'), 'done', 700);
    }).catch(() => {
      if (id !== state.transitionId) return;
      fadeToGradient();
      endPrep(t('fallback'), 'warn', 3200);
    });
  }

  /* --------------------------------------------------------- card art --- */
  function readyImage(img) {
    if (!img) return Promise.resolve();
    img.loading = 'eager';
    if (img.decode) return img.decode().catch(err => { if (!img.naturalWidth) throw err; });
    if (img.complete) return img.naturalWidth ? Promise.resolve() : Promise.reject(new Error('art'));
    return new Promise((ok, fail) => {
      img.addEventListener('load', ok, {once:true}); img.addEventListener('error', fail, {once:true});
    });
  }
  function ensureCardArt(index, priority = 'auto') {
    const card = cards[index], app = data.apps[index];
    if (!card || !app?.art) return Promise.resolve();
    if (mqDesk.matches) {
      const img = card.querySelector('.cw .art img');
      if (img?.hasAttribute('data-art')) {
        const url = wideUrl(app);
        return decode(url, priority).then(() => {
          if (img.getAttribute('src') !== url && mqDesk.matches) img.src = url;
        });
      }
      return readyImage(img);
    }
    const src = card.querySelector('.ct source[data-mob]');
    const img = card.querySelector('.ct .art img');
    if (src) {
      const url = tallUrl(app);
      if (src.srcset === url && img.complete && img.naturalWidth) return Promise.resolve();
      return decode(url, priority).then(() => {
        if (mqDesk.matches) return;
        if (src.srcset !== url) src.srcset = url;
        return readyImage(img);
      });
    }
    return readyImage(img);
  }
  function warm(index) {
    const i = (index + N) % N;
    const app = data.apps[i];
    const desk = mqDesk.matches;
    const priority = i === state.activeApp ? 'high' : 'low';
    const tasks = [readyImage(cards[i]?.querySelector(desk ? '.cw img.logo' : '.ct img.logo'))];
    if (app?.art) {
      const shown = currentLayers().find(layer => layer.dataset.scene === app.slug);
      const image = shown?.querySelector('img');
      tasks.push(image && shown.tagName === 'PICTURE' ? readyImage(image) : decode(sceneUrl(app), priority));
      tasks.push(ensureCardArt(i, priority));
      // Desktop keeps two portrait neighbours visible alongside the wide card.
      if (desk) {
        const side = cards[i].querySelector('.ct source[data-desk-srcset]');
        if (side) {
          side.sizes = side.dataset.deskSizes || '';
          side.srcset = side.dataset.deskSrcset;
          side.removeAttribute('data-desk-srcset');
        }
        tasks.push(readyImage(cards[i].querySelector('.ct .art img')));
      }
    }
    return Promise.all(tasks);
  }
  function hint(i) { if (!saveData) warm(i).catch(() => {}); }

  let stopPreparing, railTimer;
  function prepareGallery() {
    stopPreparing?.();
    const counter = document.querySelector('[data-wz-count]');
    const rail = document.getElementById('wzProgress') || document.createElement('div');
    rail.id = 'wzProgress';
    rail.setAttribute('aria-hidden', 'true');
    clearTimeout(railTimer);
    // Non-blocking, even if a request hangs or fails.
    if (!rail.isConnected && motionOK() && effectsOn()) document.body.appendChild(rail);
    railTimer = setTimeout(() => rail.remove(), 4500);
    stopPreparing = window.WaizWorlds?.prepare(N, state.activeApp, warm, (done, total, finished) => {
      rail.style.setProperty('--wz-progress', String(done / total));
      if (counter?.isConnected) counter.textContent = done + ' / ' + total;
      if (finished) {
        clearTimeout(railTimer);
        railTimer = setTimeout(() => rail.remove(), 160);
      }
    });
  }

  /* --------------------------------------------------------- placement --- */
  function posOf(i, a) {
    if (i === a) return 'active';
    if (N > 1 && i === (a - 1 + N) % N) return 'prev';
    if (N > 2 && i === (a + 1) % N) return 'next';
    return 'far';
  }
  function setFocusable(container, on) {
    container.querySelectorAll('a, button').forEach((n) => { if (on) n.removeAttribute('tabindex'); else n.setAttribute('tabindex', '-1'); });
  }
  let lastDesk, lastActive;
  const tallHeights = new Map();
  const accents = hero.querySelectorAll('.scene, .wz-flight, .h-l2, .ch-controls, .pill-community');
  function place(a, force = false) {
    const desk = mqDesk.matches;
    cards.forEach((card, i) => {
      const pos = posOf(i, a);
      const unchanged = !force && lastDesk === desk && lastActive != null && card.dataset.pos === pos;
      if (!unchanged) card.dataset.pos = pos;
      if (pos === 'far') {
        const right = ((i - a + N) % N) <= N / 2;
        const side = right ? 'right' : 'left';
        if (card.dataset.side !== side) card.dataset.side = side;
      } else delete card.dataset.side;
      if (unchanged) return;
      const cw = card.querySelector('.cw'), ct = card.querySelector('.ct');
      // A card leaving the centre on a wide screen needs its portrait art now (it was a 1 px placeholder).
      if (pos !== 'active' && desk) {
        const ds = card.querySelector('.ct source[data-desk-srcset]');
        if (ds) { ds.sizes = ds.dataset.deskSizes || ''; ds.srcset = ds.dataset.deskSrcset; ds.removeAttribute('data-desk-srcset'); }
      }
      if (pos === 'active') {
        card.removeAttribute('aria-hidden');
        if (cw) { cw.inert = !desk; setFocusable(cw, desk); }
        if (ct) { ct.inert = desk; setFocusable(ct, !desk); }
      } else {
        card.setAttribute('aria-hidden', 'true');
        if (cw) { cw.inert = true; setFocusable(cw, false); }
        if (ct) { ct.inert = false; setFocusable(ct, false); } // stays clickable to select it
      }
    });
    if (lastActive !== a) {
      if (lastActive != null) dots[lastActive]?.setAttribute('aria-current', 'false');
      dots[a]?.setAttribute('aria-current', 'true');
    }
    lastActive = a;
    lastDesk = desk;
    const pn = names[(a - 1 + N) % N], nn = names[(a + 1) % N];
    if (btnPrev && pn) btnPrev.setAttribute('aria-label', `${t('prev')}: ${pn}`);
    if (btnNext && nn) btnNext.setAttribute('aria-label', `${t('next')}: ${nn}`);
    const app = data.apps[a];
    const world = app?.art ? app.slug : 'waiz';
    if (root.dataset.world !== world) root.dataset.world = world;
    for (const target of accents) if (target.dataset.world !== world) target.dataset.world = world;
    syncStageHeight();
  }

  // Measure at layout time, including text zoom, never between click writes.
  let wideWidth = 0, tallWidth = 0;
  const ro = 'ResizeObserver' in window ? new ResizeObserver(entries => {
    for (const {target,contentRect} of entries) {
      if (contentRect.width && target.classList.contains('cw')) wideWidth = contentRect.width;
      if (contentRect.width && target.classList.contains('shell')) {
        tallWidth = contentRect.width;
        tallHeights.set(target, Math.ceil(contentRect.height));
      }
    }
    if (mqDesk.matches) checkOverflow();
    else syncStageHeight();
  }) : null;
  if (ro && cards[0]) ro.observe(cards[0].querySelector('.cw'));
  cards.forEach(c => {
    if (!ro) return;
    ro.observe(c.querySelector('.ct .shell'));
    ro.observe(c.querySelector('.cw .card-body'));
  });
  function syncStageHeight() {
    if (mqDesk.matches || el.classList.contains('is-stacked')) { stage.style.removeProperty('--stage-h'); return; }
    const shell = cards[state.activeApp]?.querySelector('.ct .shell');
    const height = tallHeights.get(shell) || (!ro && shell?.offsetHeight);
    if (height && stage.style.getPropertyValue('--stage-h') !== (height + 4) + 'px') stage.style.setProperty('--stage-h', (height + 4) + 'px');
  }
  /* Text enlarged so far that the landscape card cannot hold it: fall back to the stacked layout. */
  function checkOverflow() {
    if (!mqDesk.matches) { el.classList.remove('is-stacked'); return; }
    const body = cards[state.activeApp]?.querySelector('.cw .card-body');
    if (!body) return;
    const over = body.scrollHeight > body.clientHeight + 4;
    if (over !== el.classList.contains('is-stacked')) {
      el.classList.toggle('is-stacked', over);
      cards.forEach((c) => { c.removeAttribute('aria-hidden'); const ct = c.querySelector('.ct'); if (ct && over) { ct.inert = false; setFocusable(ct, true); } });
      if (!over) place(state.activeApp, true);
    }
  }

  /* --------------------------------------------------------- selection --- */
  let neighbourTimer;
  function select(index, opts = {}) {
    if (el.classList.contains('is-stacked')) return;
    index = ((index % N) + N) % N;
    if (index === state.requestedApp && !opts.force) return;
    const distance = (index - state.activeApp + N) % N;
    const id = ++state.transitionId;
    state.requestedApp = index;
    state.activeApp = index;
    place(index);
    ensureCardArt(index, 'high').catch(() => {});
    const frame = cards[index].querySelector(mqDesk.matches ? '.cw .shell' : '.ct .shell');
    transitions?.switchTo(data.apps[index]?.slug, distance > N/2 ? -1 : 1, frame);
    prepareScene(index, id);
    clearTimeout(neighbourTimer);
    if (!saveData && (!window.WaizWorlds || window.WaizWorlds.light())) {
      neighbourTimer = setTimeout(() => { hint(index+1); hint(index-1); }, 340);
    }
    if (opts.user) {
      holdRotation();
      if (live) live.textContent = t('selected', { name: names[index] || '', n: index + 1, total: N });
      try { W.sound?.cue?.(data.apps[index]?.slug); } catch { /* sound is optional */ }
    }
    if (opts.focusCard) {
      const target = cards[index].querySelector(mqDesk.matches ? '.cw a' : '.ct a');
      target?.focus({ preventScroll: true });
    }
    document.dispatchEvent(new CustomEvent('waiz:chooser', { detail: { index, slug: data.apps[index]?.slug, user: !!opts.user } }));
  }
  const step = (d, opts) => select(state.requestedApp + d, opts);

  btnPrev?.addEventListener('click', () => step(-1, { user: true }));
  btnNext?.addEventListener('click', () => step(1, { user: true }));
  dots.forEach((d) => d.addEventListener('click', () => select(Number(d.dataset.chGo), { user: true })));
  [btnPrev, btnNext].forEach((b, k) => b?.addEventListener('pointerenter', () => hint(state.requestedApp + (k ? 1 : -1))));
  dots.forEach((d) => { const w = () => hint(Number(d.dataset.chGo)); d.addEventListener('pointerenter', w); d.addEventListener('focus', w); });

  let suppressClick = false;
  track.addEventListener('click', (e) => {
    const card = e.target.closest('.app-card');
    if (suppressClick) { e.preventDefault(); return; }
    if (!card || card.dataset.pos === 'active') return;
    e.preventDefault();
    select(Number(card.dataset.index), { user: true });
  });
  track.addEventListener('pointerover', (e) => { const c = e.target.closest('.app-card'); if (c && c.dataset.pos !== 'active') hint(Number(c.dataset.index)); });

  el.addEventListener('keydown', (e) => {
    if (e.target.closest('input, textarea, select, [contenteditable="true"]')) return;
    if (e.altKey || e.ctrlKey || e.metaKey) return;
    const inCard = !!e.target.closest('.app-card');
    let handled = true;
    switch (e.key) {
      case 'ArrowLeft': step(-1, { user: true, focusCard: inCard }); break;
      case 'ArrowRight': step(1, { user: true, focusCard: inCard }); break;
      case 'Home': select(0, { user: true, focusCard: inCard }); break;
      case 'End': select(N - 1, { user: true, focusCard: inCard }); break;
      default: handled = false;
    }
    if (handled) e.preventDefault();
  });

  /* ------------------------------------------------------------- swipe --- */
  let drag = null;
  stage.addEventListener('pointerdown', (e) => {
    if (e.button !== 0 || e.target.closest('a, button') || el.classList.contains('is-stacked')) return;
    drag = { id: e.pointerId, x0: e.clientX, y0: e.clientY, dx: 0, decided: false, horizontal: false };
  });
  stage.addEventListener('pointermove', (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    const dx = e.clientX - drag.x0, dy = e.clientY - drag.y0;
    if (!drag.decided) {
      if (Math.abs(dx) < 8 && Math.abs(dy) < 8) return;
      drag.decided = true;
      drag.horizontal = Math.abs(dx) > Math.abs(dy) * 1.2;
      if (!drag.horizontal) { drag = null; return; } // vertical intent: the page scrolls
      try { stage.setPointerCapture(e.pointerId); } catch { /* ignore */ }
      state.dragging = true; el.classList.add('is-dragging'); schedule();
    }
    drag.dx = dx;
    track.style.translate = `${Math.max(-140, Math.min(140, dx * .35))}px 0`;
  });
  const endDrag = (e, cancelled) => {
    if (!drag || e.pointerId !== drag.id) return;
    const { dx, horizontal } = drag;
    drag = null;
    if (!horizontal) return;
    state.dragging = false; el.classList.remove('is-dragging');
    track.style.translate = '';
    const width = (mqDesk.matches ? wideWidth : tallWidth) || 300;
    if (!cancelled && Math.abs(dx) > Math.max(40, width * .12)) step(dx < 0 ? 1 : -1, { user: true });
    suppressClick = true; setTimeout(() => { suppressClick = false; }, 60);
    schedule();
  };
  stage.addEventListener('pointerup', (e) => endDrag(e, false));
  stage.addEventListener('pointercancel', (e) => endDrag(e, true));
  // Touch implicitly captures on the inner card. Its loss event bubbles here
  // when we transfer the pointer to the stage. Only the stage's loss cancels.
  stage.addEventListener('lostpointercapture', (e) => {
    if (e.target === stage && drag?.horizontal) endDrag(e, true);
  });

  /* ---------------------------------------------------------- rotation --- */
  let timer = 0;
  let explicitPlay = false;
  const canRotate = () => motionOK() && (effectsOn() || explicitPlay) && !state.userPaused && !state.hover && !state.dragging && !state.dialogOpen && state.tabVisible && state.inView && N > 1 && !el.classList.contains('is-stacked');
  function schedule() {
    clearTimeout(timer);
    paintPlay();
    if (!canRotate()) return;
    timer = setTimeout(() => { step(1, { user: false }); schedule(); }, 8000);
  }
  function holdRotation() { state.userPaused = true; schedule(); }
  function paintPlay() {
    if (!btnPlay) return;
    const paused = state.userPaused || !motionOK() || (!effectsOn() && !explicitPlay);
    btnPlay.dataset.state = paused ? 'paused' : 'playing';
    btnPlay.setAttribute('aria-label', paused ? t('play') : t('pause'));
  }
  btnPlay?.addEventListener('click', () => {
    // Toggle what the button shows: with effects off the carousel starts paused even though nobody paused it.
    state.userPaused = btnPlay.dataset.state === 'playing';
    if (!state.userPaused) explicitPlay = true;
    schedule();
  });
  el.addEventListener('pointerenter', (e) => { if (e.pointerType === 'mouse') { state.hover = true; schedule(); } });
  el.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') { state.hover = false; schedule(); } });
  // Focus entering the chooser pauses rotation until Play is pressed (unless Play itself was just pressed).
  el.addEventListener('focusin', (e) => {
    if (e.target === btnPlay && explicitPlay) return;
    if (!el.contains(e.relatedTarget)) { explicitPlay = false; holdRotation(); }
  });
  document.addEventListener('visibilitychange', () => { state.tabVisible = !document.hidden; schedule(); });
  document.addEventListener('waiz:dialog', (e) => { state.dialogOpen = !!document.querySelector('dialog[open]'); if (e.detail?.open) state.dialogOpen = true; schedule(); });
  document.addEventListener('waiz:prefs', () => {
    if (!motionOK() || !effectsOn()) {
      state.userPaused = true;
      if (fade) finishFade(currentLayers().at(-1));
    }
    place(state.activeApp); schedule();
  });
  if ('IntersectionObserver' in window && hero) {
    new IntersectionObserver((en) => { state.inView = en[0].isIntersecting; schedule(); }, { threshold: 0.25 }).observe(hero);
  }

  /* ------------------------------------------------------- breakpoints --- */
  let refreshArt;
  function changedLayout() {
    measureViewport();
    clearTimeout(refreshArt);
    place(state.activeApp);
    if (!mqDesk.matches) el.classList.remove('is-stacked');
    if (!ro) checkOverflow();
    refreshArt = setTimeout(() => {
      // Release cached decoded surfaces from the previous orientation.
      decoded.clear();
      prepareScene(state.activeApp, ++state.transitionId);
      prepareGallery();
    }, 130);
  }
  mqDesk.addEventListener?.('change', changedLayout);
  mqPortrait.addEventListener?.('change', changedLayout);

  /* ------------------------------------------------------------ start --- */
  place(state.activeApp);
  // The first scene is the server <picture>. Say so while it is genuinely still loading, and only then.
  const firstImg = layersBox?.querySelector('img');
  if (firstImg) {
    const failed = () => {
      if (state.transitionId || !firstImg.isConnected) return;
      fadeToGradient(); endPrep(t('fallback'), 'warn', 3200);
    };
    if (!firstImg.complete) {
      showPrep(t('loading'), 'busy', 400);
      firstImg.addEventListener('load', () => { if (!state.transitionId) endPrep(t('ready'), 'done', 600); }, {once:true});
      firstImg.addEventListener('error', failed, {once:true});
    } else if (!firstImg.naturalWidth) failed();
  }
  prepareGallery();
  schedule();
  window.Waiz = Object.assign(window.Waiz || {}, { chooser: { select, state } });
}

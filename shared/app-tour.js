/* Waiz app tour — the first-run "How to earn" walkthrough shared by Pald Earn, Learnify and Hearnify (owner, 2026-11-14:
 * "when they open the app there is like How to Earn? … steps … a skip button … once only … a Tutorial button inside the
 * settings … effects, arrows").
 *
 *  · Each app registers its own steps (shared/tour-<app>.js) with a small host: is the app ready / idle, who is signed in,
 *    is this a new account, and how to return to Home. The steps point at the app's real controls, in the order a player
 *    earns: balances → the way to earn → goals → rankings → cash-out.
 *  · While it runs, one layer covers the whole app: taps never reach the app below, so the tour cannot be used to start
 *    anything half-way (owner: "user cannot bypass it to create a bug"). Only the tour's own buttons work. A control
 *    that is missing (switched off, still loading) is skipped, never waited on forever.
 *  · Once: finishing OR skipping marks it seen for that account on this device and in Telegram's cloud storage (the same
 *    account on another phone does not see it again). It opens by itself only for new accounts; anyone can replay it
 *    from Settings (any element with data-waiz-tour="<app>"), or with ?waiz_tour=1 in the address.
 */
(() => {
  'use strict';
  if (window.WaizTour) return;

  const reduced = !!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches);
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const defs = {};
  let run = null;

  /* ── language ── */
  function langOf(d) {
    const raw = String((d && d.host && d.host.lang && d.host.lang()) || document.documentElement.lang || 'en').toLowerCase();
    if (/^(fil|tl)|filipino|tagalog/.test(raw)) return 'fil';
    if (/^(id|in)\b|^id-|indones|bahasa indonesia/.test(raw)) return 'id';
    if (/^th|thai/.test(raw)) return 'th';
    if (/^ms|malay|melayu/.test(raw)) return 'ms';
    return 'en';
  }
  const UI = {
    en: { next: 'Next', back: 'Back', skip: 'Skip', done: 'Got it', start: 'Show me', later: 'Skip for now', step: 'Step {n} of {t}' },
    fil: { next: 'Susunod', back: 'Bumalik', skip: 'Laktawan', done: 'Sige', start: 'Ipakita', later: 'Laktawan muna', step: 'Hakbang {n} sa {t}' },
    id: { next: 'Lanjut', back: 'Kembali', skip: 'Lewati', done: 'Mengerti', start: 'Tunjukkan', later: 'Lewati dulu', step: 'Langkah {n} dari {t}' },
    th: { next: 'ถัดไป', back: 'ย้อนกลับ', skip: 'ข้าม', done: 'เข้าใจแล้ว', start: 'ดูวิธีการ', later: 'ข้ามไปก่อน', step: 'ขั้นที่ {n} จาก {t}' },
    ms: { next: 'Seterusnya', back: 'Kembali', skip: 'Langkau', done: 'Faham', start: 'Tunjukkan', later: 'Langkau dulu', step: 'Langkah {n} daripada {t}' },
  };
  const tx = (v, lang) => (v && typeof v === 'object') ? (v[lang] || v.en || '') : String(v ?? '');

  /* ── seen (this device + Telegram cloud) ── */
  const localKey = (d, uid) => 'waiz-tour:' + d.app + ':v' + (d.version || 1) + ':' + (uid || 'any');
  const cloudKey = (d) => 'wt_' + d.app + '_v' + (d.version || 1);
  // CloudStorage exists from Bot API 6.9; on older clients (and outside Telegram) the SDK only logs an error, so skip it.
  function cloud() {
    try {
      const w = window.Telegram && window.Telegram.WebApp;
      if (!w || !w.initData || (typeof w.isVersionAtLeast === 'function' && !w.isVersionAtLeast('6.9'))) return null;
      const c = w.CloudStorage;
      return c && typeof c.getItem === 'function' ? c : null;
    } catch (_) { return null; }
  }
  function seenHere(d, uid) { try { return localStorage.getItem(localKey(d, uid)) === '1'; } catch (_) { return false; } }
  function seenInCloud(d) {
    return new Promise((resolve) => {
      const c = cloud();
      if (!c) return resolve(false);
      let settled = false;
      const done = (v) => { if (!settled) { settled = true; resolve(v); } };
      setTimeout(() => done(false), 1500);
      try { c.getItem(cloudKey(d), (err, v) => done(!err && v === '1')); } catch (_) { done(false); }
    });
  }
  function markSeen(d, uid) {
    try { localStorage.setItem(localKey(d, uid), '1'); } catch (_) {}
    try { const c = cloud(); if (c && c.setItem) c.setItem(cloudKey(d), '1', () => {}); } catch (_) {}
  }

  /* ── styles ── */
  function injectCss() {
    if (document.getElementById('waizTourCss')) return;
    const s = document.createElement('style');
    s.id = 'waizTourCss';
    s.textContent = `
.wzt{position:fixed;inset:0;z-index:2147483500;touch-action:none;-webkit-tap-highlight-color:transparent;font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#fff}
.wzt *{box-sizing:border-box}
.wzt-hole{position:fixed;border-radius:18px;box-shadow:0 0 0 200vmax rgba(4,6,16,.76);pointer-events:none;transition:left .32s cubic-bezier(.2,.8,.2,1),top .32s cubic-bezier(.2,.8,.2,1),width .32s cubic-bezier(.2,.8,.2,1),height .32s cubic-bezier(.2,.8,.2,1),border-radius .32s}
.wzt-ring{position:fixed;border-radius:18px;pointer-events:none;border:2px solid var(--wzt-accent,#7c8cff);box-shadow:0 0 0 4px color-mix(in srgb,var(--wzt-accent,#7c8cff) 30%,transparent),0 0 26px var(--wzt-accent,#7c8cff);
  transition:left .32s cubic-bezier(.2,.8,.2,1),top .32s cubic-bezier(.2,.8,.2,1),width .32s cubic-bezier(.2,.8,.2,1),height .32s cubic-bezier(.2,.8,.2,1),opacity .2s;animation:wzt-pulse 1.8s ease-in-out infinite}
.wzt-ring.off,.wzt-arrow.off{opacity:0}
@keyframes wzt-pulse{0%,100%{box-shadow:0 0 0 3px color-mix(in srgb,var(--wzt-accent,#7c8cff) 28%,transparent),0 0 18px var(--wzt-accent,#7c8cff)}50%{box-shadow:0 0 0 9px color-mix(in srgb,var(--wzt-accent,#7c8cff) 10%,transparent),0 0 34px var(--wzt-accent,#7c8cff)}}
.wzt-arrow{position:fixed;width:30px;pointer-events:none;color:var(--wzt-accent,#7c8cff);filter:drop-shadow(0 0 8px var(--wzt-accent,#7c8cff));transition:opacity .2s}
.wzt-arrow svg{display:block;width:30px;height:100%;overflow:visible}
.wzt-arrow.down svg{animation:wzt-bob-d 1.1s ease-in-out infinite}.wzt-arrow.up svg{animation:wzt-bob-u 1.1s ease-in-out infinite}
@keyframes wzt-bob-d{0%,100%{transform:translateY(-3px)}50%{transform:translateY(4px)}}
@keyframes wzt-bob-u{0%,100%{transform:translateY(3px)}50%{transform:translateY(-4px)}}
.wzt-card{position:fixed;width:min(360px,calc(100vw - 32px));padding:16px 16px 14px;border-radius:20px;background:var(--wzt-card,#151a33);border:1px solid rgba(255,255,255,.12);
  box-shadow:0 22px 60px rgba(0,0,0,.55),0 0 0 1px rgba(255,255,255,.03) inset;outline:none;transition:left .32s cubic-bezier(.2,.8,.2,1),top .32s cubic-bezier(.2,.8,.2,1),opacity .2s}
.wzt-card.in{animation:wzt-in .28s cubic-bezier(.2,.8,.2,1)}
@keyframes wzt-in{from{opacity:0;transform:translateY(8px) scale(.98)}to{opacity:1;transform:none}}
.wzt-top{display:flex;align-items:center;gap:8px;margin-bottom:8px}
.wzt-step{font-size:11.5px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;color:var(--wzt-accent2,#a9b4ff)}
.wzt-skip{margin-left:auto;border:0;background:transparent;color:rgba(255,255,255,.66);font:700 13px/1 inherit;padding:8px 6px;border-radius:10px;cursor:pointer}
.wzt-skip:hover,.wzt-skip:focus-visible{color:#fff;background:rgba(255,255,255,.08)}
.wzt-art{display:grid;place-items:center;margin:4px 0 10px}
.wzt-art .wzt-badge{width:76px;height:76px;border-radius:24px;display:grid;place-items:center;background:linear-gradient(140deg,var(--wzt-accent,#7c8cff),var(--wzt-accent2,#a9b4ff));box-shadow:0 12px 34px color-mix(in srgb,var(--wzt-accent,#7c8cff) 45%,transparent)}
.wzt-art img{width:76px;height:76px;border-radius:22px;object-fit:cover;box-shadow:0 12px 34px rgba(0,0,0,.4)}
.wzt-art svg{width:40px;height:40px;color:#fff}
.wzt-card h2{margin:0 0 6px;font-size:19px;line-height:1.25;font-weight:800;color:#fff}
.wzt-card p{margin:0;color:rgba(255,255,255,.78);font-size:14.5px}
.wzt-card.center{text-align:center}
.wzt-card.center .wzt-top{justify-content:center}
.wzt-card.center .wzt-skip{position:absolute;top:10px;right:10px}
.wzt-flow{display:flex;flex-wrap:wrap;justify-content:center;gap:6px;margin:12px 0 2px}
.wzt-flow span{padding:5px 9px;border-radius:999px;background:rgba(255,255,255,.08);font-size:12.5px;font-weight:700;color:#fff}
.wzt-flow i{font-style:normal;color:var(--wzt-accent2,#a9b4ff);align-self:center}
.wzt-dots{display:flex;gap:5px;margin:12px 0 0}
.wzt-dots i{flex:1;height:4px;border-radius:4px;background:rgba(255,255,255,.14)}
.wzt-dots i.on{background:linear-gradient(90deg,var(--wzt-accent,#7c8cff),var(--wzt-accent2,#a9b4ff))}
.wzt-nav{display:flex;gap:8px;margin-top:12px}
.wzt-nav button{flex:1;min-height:44px;border-radius:13px;font:800 14.5px/1 inherit;cursor:pointer;border:1px solid rgba(255,255,255,.14);background:rgba(255,255,255,.06);color:#fff}
.wzt-nav .wzt-next{border:0;background:linear-gradient(135deg,var(--wzt-accent,#7c8cff),var(--wzt-accent2,#a9b4ff));color:var(--wzt-ink,#0b0e1f);box-shadow:0 10px 24px color-mix(in srgb,var(--wzt-accent,#7c8cff) 40%,transparent)}
.wzt-nav button:focus-visible,.wzt-skip:focus-visible{outline:2px solid #fff;outline-offset:2px}
.wzt-nav [hidden]{display:none}
@media (prefers-reduced-motion:reduce){.wzt-hole,.wzt-ring,.wzt-card{transition:none}.wzt-ring,.wzt-arrow svg,.wzt-card.in{animation:none}}`;
    document.head.appendChild(s);
  }

  const ARROW = '<svg viewBox="0 0 30 100" preserveAspectRatio="none" aria-hidden="true"><path d="M15 2 V 86" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-dasharray="6 7"/><path d="M5 78 L15 96 L25 78" fill="none" stroke="currentColor" stroke-width="3.6" stroke-linecap="round" stroke-linejoin="round"/></svg>';

  // A modal <dialog> (an app sheet, a membership gate) sits above every z-index and makes the rest of the page inert —
  // the tour never starts under one, and steps aside if one opens anyway.
  function modalOpen() {
    try { return !!document.querySelector('dialog:modal'); } catch (_) { return !!document.querySelector('dialog[open]'); }
  }

  /* ── finding a step's control ── */
  function resolve(target) {
    try {
      const el = typeof target === 'function' ? target() : document.querySelector(target);
      if (!el || !el.isConnected) return null;
      const r = el.getBoundingClientRect();
      const cs = getComputedStyle(el);
      if (r.width < 4 || r.height < 4 || cs.visibility === 'hidden' || cs.display === 'none' || Number(cs.opacity) === 0) return null;
      return el;
    } catch (_) { return null; }
  }
  async function waitFor(target, ms) {
    const until = Date.now() + ms;
    for (;;) {
      const el = resolve(target);
      if (el || Date.now() > until) return el;
      await sleep(90);
    }
  }

  /* ── the run ── */
  function build(d, lang) {
    injectCss();
    const root = document.createElement('div');
    root.className = 'wzt';
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    root.setAttribute('aria-labelledby', 'wztTitle');
    const th = d.theme || {};
    for (const [k, v] of Object.entries({ accent: th.accent, accent2: th.accent2, card: th.card, ink: th.ink })) if (v) root.style.setProperty('--wzt-' + k, v);
    root.innerHTML = '<div class="wzt-hole"></div><div class="wzt-ring off"></div><div class="wzt-arrow off">' + ARROW + '</div><div class="wzt-card" tabindex="-1"></div>';
    // Nothing below the tour can be touched while it runs.
    for (const ev of ['click', 'pointerdown', 'pointerup', 'touchstart', 'touchend', 'mousedown', 'wheel', 'contextmenu']) {
      root.addEventListener(ev, (e) => { if (!e.target.closest('.wzt-card')) { e.preventDefault(); e.stopPropagation(); } }, { passive: false });
    }
    document.body.appendChild(root);
    return root;
  }

  async function start(app, opts = {}) {
    const d = defs[app];
    if (!d || run) return false;
    const lang = langOf(d);
    const uid = (d.host.userId && d.host.userId()) || 'any';
    run = { d, lang, uid, i: -1, token: 0, el: null, raf: 0, timer: 0 };
    try { if (d.host.home) await d.host.home(); } catch (_) {}
    await sleep(opts.force ? 380 : 120);
    if (modalOpen()) { run = null; return false; }
    run.root = build(d, lang);
    run.card = run.root.querySelector('.wzt-card');
    run.hole = run.root.querySelector('.wzt-hole');
    run.ring = run.root.querySelector('.wzt-ring');
    run.arrow = run.root.querySelector('.wzt-arrow');
    run.onMove = () => { if (!run || run.raf) return; run.raf = requestAnimationFrame(() => { if (run) { run.raf = 0; place(); } }); };
    window.addEventListener('resize', run.onMove);
    window.addEventListener('orientationchange', run.onMove);
    window.addEventListener('scroll', run.onMove, true);
    run.onKey = (e) => {
      if (!run) return;
      // Keys the tour answers never reach the app below (its Escape would close sheets behind the tour).
      if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); finish(false); }
      else if (e.key === 'ArrowRight') { e.preventDefault(); e.stopImmediatePropagation(); go(1); }
      else if (e.key === 'ArrowLeft') { e.preventDefault(); e.stopImmediatePropagation(); go(-1); }
      else if (e.key === 'Tab') {   // keep focus inside the tour card
        const f = [...run.card.querySelectorAll('button:not([hidden])')];
        if (!f.length) return;
        const at = f.indexOf(document.activeElement);
        if (e.shiftKey && at <= 0) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && at === f.length - 1) { e.preventDefault(); f[0].focus(); }
      }
    };
    document.addEventListener('keydown', run.onKey, true);
    run.timer = setInterval(() => {   // follows layouts that move by themselves
      if (!run) return;
      if (modalOpen()) { finish(false, false, true); return; }   // not marked seen: it can open again next time
      place();
    }, 450);
    show(-1);
    return true;
  }

  function stepCount() { return run ? run.d.steps.length : 0; }

  async function go(dir) {
    if (!run) return;
    const n = stepCount();
    let i = run.i + dir;
    if (i < -1) return;
    if (i >= n) return show(n);   // the closing card
    // A control that is missing is skipped, in the direction of travel.
    const token = ++run.token;
    while (i >= 0 && i < n) {
      const s = run.d.steps[i];
      try { if (s.before) await s.before(); } catch (_) {}
      if (!run || token !== run.token) return;
      // Not on screen (a Back gesture changed the page under the tour, a sheet slid in): return to Home, then look again.
      if (!resolve(s.el)) {
        const host = run.d.host;
        try { if (host.home) await host.home(); } catch (_) {}
        if (!run || token !== run.token) return;
        try { if (s.before) await s.before(); } catch (_) {}
      }
      const el = await waitFor(s.el, s.wait || 1800);
      if (!run || token !== run.token) return;
      if (el) return show(i, el);
      i += dir;
    }
    show(i < 0 ? -1 : n);
  }

  function show(i, el) {
    if (!run) return;
    const { d, lang } = run;
    const ui = UI[lang] || UI.en;
    const n = stepCount();
    run.i = i;
    run.el = el || null;
    const card = run.card;
    const edge = i < 0 || i >= n;
    let html;
    if (i < 0) {
      const o = d.intro || {};
      html = `<div class="wzt-top"><button type="button" class="wzt-skip" data-act="skip">${esc(ui.later)}</button></div>
        <div class="wzt-art">${o.image ? `<img src="${esc(o.image)}" alt="">` : `<span class="wzt-badge">${o.icon || ''}</span>`}</div>
        <h2 id="wztTitle">${esc(tx(o.title, lang))}</h2><p>${esc(tx(o.body, lang))}</p>
        ${Array.isArray(o.flow) ? `<div class="wzt-flow">${o.flow.map((f, k) => (k ? '<i>›</i>' : '') + `<span>${esc(tx(f, lang))}</span>`).join('')}</div>` : ''}
        <div class="wzt-nav"><button type="button" class="wzt-next" data-act="next">${esc(ui.start)}</button></div>`;
    } else if (i >= n) {
      const o = d.outro || {};
      html = `<div class="wzt-art"><span class="wzt-badge">${o.icon || ''}</span></div>
        <h2 id="wztTitle">${esc(tx(o.title, lang))}</h2><p>${esc(tx(o.body, lang))}</p>
        <div class="wzt-nav"><button type="button" data-act="back">${esc(ui.back)}</button><button type="button" class="wzt-next" data-act="done">${esc(o.cta ? tx(o.cta, lang) : ui.done)}</button></div>`;
    } else {
      const s = d.steps[i];
      html = `<div class="wzt-top"><span class="wzt-step">${esc(ui.step.replace('{n}', i + 1).replace('{t}', n))}</span><button type="button" class="wzt-skip" data-act="skip">${esc(ui.skip)}</button></div>
        <h2 id="wztTitle">${esc(tx(s.title, lang))}</h2><p>${esc(tx(s.body, lang))}</p>
        <div class="wzt-dots" aria-hidden="true">${Array.from({ length: n }, (_, k) => `<i class="${k <= i ? 'on' : ''}"></i>`).join('')}</div>
        <div class="wzt-nav"><button type="button" data-act="back">${esc(ui.back)}</button><button type="button" class="wzt-next" data-act="next">${esc(ui.next)}</button></div>`;
    }
    card.className = 'wzt-card' + (edge ? ' center' : '');
    card.innerHTML = html;
    void card.offsetWidth; card.classList.add('in');
    card.querySelectorAll('[data-act]').forEach((b) => {
      b.onclick = (e) => {
        e.preventDefault(); e.stopPropagation();
        const a = b.dataset.act;
        if (a === 'next') go(1);
        else if (a === 'back') go(-1);
        else if (a === 'skip') finish(false);
        else if (a === 'done') finish(true, true);
      };
    });
    if (el) {
      try { el.scrollIntoView({ block: d.steps[i].block || 'center', inline: 'nearest', behavior: reduced ? 'auto' : 'smooth' }); } catch (_) { try { el.scrollIntoView(); } catch (__) {} }
    }
    place();
    setTimeout(() => run && place(), 260);
    setTimeout(() => run && place(), 620);
    setTimeout(() => { const f = card.querySelector('.wzt-next'); if (f && run) try { f.focus({ preventScroll: true }); } catch (_) {} }, 60);
    try { d.host.haptic && d.host.haptic(); } catch (_) {}
  }

  function place() {
    if (!run) return;
    const { card, hole, ring, arrow } = run;
    const vw = window.innerWidth, vh = window.innerHeight, m = 14;
    const cw = Math.min(360, vw - 32), ch = card.offsetHeight || 220;
    const el = run.el && run.el.isConnected ? run.el : null;
    if (!el) {
      // Intro / closing card (or a control that vanished): no spotlight, the card in the middle.
      Object.assign(hole.style, { left: vw / 2 + 'px', top: vh / 2 + 'px', width: '0px', height: '0px' });
      ring.classList.add('off'); arrow.classList.add('off');
      card.style.left = Math.round((vw - cw) / 2) + 'px';
      card.style.top = Math.round(Math.max(m, (vh - ch) / 2)) + 'px';
      return;
    }
    const s = run.d.steps[run.i] || {};
    const pad = s.pad ?? 8;
    const r = el.getBoundingClientRect();
    const L = Math.max(4, r.left - pad), T = Math.max(4, r.top - pad);
    const R = Math.min(vw - 4, r.right + pad), B = Math.min(vh - 4, r.bottom + pad);
    const w = Math.max(0, R - L), h = Math.max(0, B - T);
    const radius = Math.min(26, Math.max(10, (parseFloat(getComputedStyle(el).borderTopLeftRadius) || 12) + pad / 2));
    Object.assign(hole.style, { left: L + 'px', top: T + 'px', width: w + 'px', height: h + 'px', borderRadius: radius + 'px' });
    Object.assign(ring.style, { left: L + 'px', top: T + 'px', width: w + 'px', height: h + 'px', borderRadius: radius + 'px' });
    ring.classList.remove('off');
    // The card goes where there is room: below the control, above it, or (a very tall control) over its lower part.
    const gap = 46;
    const below = vh - B - m, above = T - m;
    let side = s.place || (below >= ch + gap ? 'bottom' : above >= ch + gap ? 'top' : 'inside');
    if (side === 'bottom' && below < ch + gap) side = above >= ch + gap ? 'top' : 'inside';
    if (side === 'top' && above < ch + gap) side = below >= ch + gap ? 'bottom' : 'inside';
    const cx = (L + R) / 2;
    const left = Math.round(Math.min(vw - cw - 16, Math.max(16, cx - cw / 2)));
    let top;
    if (side === 'bottom') top = B + gap;
    else if (side === 'top') top = T - gap - ch;
    else top = Math.max(m, Math.min(vh - ch - m - 8, B - ch - 12));
    card.style.left = left + 'px';
    card.style.top = Math.round(top) + 'px';
    if (side === 'inside') { arrow.classList.add('off'); return; }
    const ax = Math.round(Math.min(left + cw - 30, Math.max(left + 6, cx - 15)));
    arrow.classList.remove('off');
    arrow.classList.toggle('up', side === 'bottom');
    arrow.classList.toggle('down', side === 'top');
    if (side === 'bottom') Object.assign(arrow.style, { left: ax + 'px', top: B + 4 + 'px', height: gap - 8 + 'px', transform: 'rotate(180deg)' });
    else Object.assign(arrow.style, { left: ax + 'px', top: T - gap + 4 + 'px', height: gap - 8 + 'px', transform: 'none' });
  }

  async function finish(completed, viaCta, interrupted) {
    if (!run) return;
    const { d, uid } = run;
    if (!interrupted) markSeen(d, uid);
    clearInterval(run.timer);
    window.removeEventListener('resize', run.onMove);
    window.removeEventListener('orientationchange', run.onMove);
    window.removeEventListener('scroll', run.onMove, true);
    document.removeEventListener('keydown', run.onKey, true);
    const root = run.root;
    run = null;
    if (root) {
      root.style.transition = reduced ? 'none' : 'opacity .2s';
      root.style.opacity = '0';
      setTimeout(() => root.remove(), reduced ? 0 : 220);
    }
    try { if (d.host.after) await d.host.after(); } catch (_) {}
    if (completed && viaCta && d.outro && typeof d.outro.action === 'function') { try { setTimeout(() => d.outro.action(), 260); } catch (_) {} }
  }

  /* ── first open ── */
  async function auto(d) {
    const forced = /[?&#]waiz_tour=1\b/.test(location.search + location.hash);
    const t0 = Date.now();
    while (!d.host.ready()) { if (Date.now() - t0 > 90000) return; await sleep(700); }
    const uid = (d.host.userId && d.host.userId()) || 'any';
    if (!forced) {
      if (seenHere(d, uid)) return;
      let fresh = false;
      try { fresh = !!(await d.host.isNew()); } catch (_) {}
      if (!fresh) return;                              // existing players: from Settings only
      if (await seenInCloud(d)) { try { localStorage.setItem(localKey(d, uid), '1'); } catch (_) {} return; }
    }
    // Let the app's own first popups (welcome gift, check-in, news) come and go: start once it has been idle a moment.
    let calm = 0;
    const t1 = Date.now();
    while (calm < 3) {
      if (Date.now() - t1 > 120000) return;
      calm = d.host.idle() && !modalOpen() ? calm + 1 : 0;
      await sleep(700);
    }
    start(d.app, { force: forced });
  }

  // Replay from Settings: any element with data-waiz-tour="<app>".
  document.addEventListener('click', (e) => {
    const b = e.target && e.target.closest && e.target.closest('[data-waiz-tour]');
    if (!b) return;
    const d = defs[b.dataset.waizTour];
    if (!d) return;
    e.preventDefault();
    e.stopPropagation();
    start(d.app, { force: true });
  }, true);

  window.WaizTour = Object.freeze({
    /** def: {app, version, host: {ready, idle, isNew, userId, lang, home, after, haptic}, theme, intro, steps, outro} */
    register(def) {
      if (!def || !def.app || !def.host || defs[def.app]) return;
      defs[def.app] = def;
      auto(def);
    },
    start: (app) => start(app, { force: true }),
    get running() { return !!run; },
  });
})();

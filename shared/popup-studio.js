/* Popup Studio renderer (2026-11-26) — the announcement popup of Learnify, Hearnify and Pald Earn, and the dashboard's
   live preview. One renderer, so a design looks the same in every app:
     · waits until the app's loading screen and its own pop-ups are gone, then opens after the admin's delay
     · entrance / exit animation of the popup, a modal effect (glow, light border, shine, float, sparkles, aurora,
       tilt), a burst on open (confetti, stars, hearts), and the close button (style, side, "appears after N s")
     · each layer can enter on its own (animation + delay); buttons have styles (solid, gradient, glass, outline,
       neon, 3D) and effects (shine, pulse, glow, bounce, shake, float, ring)
   Markup: <dialog class="wpf waiz-ann-overlay"> (top layer; .show while open — the apps' "busy" checks look for
   .waiz-ann-overlay.show and dialog[open]). Styles: shared/popup-studio.css. Videos: shared/announcement-media.js.

   WaizPopup.show(data, opts) → controller | null
     data  {version,title,mobile:[…],desktop:[…],fx:{…},base}
     opts  {preview, mediaUrl(src), onOpen(), onClose(), onVideo(playing), ready(): bool, maxWait(ms)}
*/
(() => {
  'use strict';
  if (window.WaizPopup) return;

  const LISTS = {
    in: ['none', 'fade', 'zoom', 'pop', 'up', 'down', 'left', 'right', 'flip', 'rotate', 'bounce', 'blur'],
    out: ['none', 'fade', 'zoom', 'down', 'up', 'left', 'right', 'flip', 'rotate', 'blur'],
    effect: ['none', 'glow', 'border', 'shine', 'float', 'sparkles', 'aurora', 'tilt'],
    burst: ['none', 'confetti', 'stars', 'hearts'],
    backdrop: ['blur', 'dark', 'light'],
    close: ['round', 'soft', 'minimal', 'label'],
    buttonStyle: ['solid', 'gradient', 'glass', 'outline', 'neon', '3d'],
    buttonEffect: ['none', 'shine', 'pulse', 'glow', 'bounce', 'shake', 'float', 'ring'],
    anim: ['none', 'fade', 'up', 'down', 'left', 'right', 'zoom', 'pop', 'flip', 'blur'],
  };
  const HEX = /^#[0-9a-f]{6}$/i;
  const pick = (v, list, d) => (list.includes(v) ? v : d);
  const num = (v, lo, hi, d) => { const n = Number(v); return Number.isFinite(n) ? Math.min(hi, Math.max(lo, n)) : d; };
  const hex = (v, d) => (HEX.test(String(v || '')) ? String(v) : d);
  const reduced = () => { try { return matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (_) { return false; } };
  const rgb = (h) => { const n = parseInt(h.slice(1), 16); return [n >> 16, (n >> 8) & 255, n & 255]; };
  const toHex = (r, g, b) => '#' + [r, g, b].map((x) => Math.max(0, Math.min(255, Math.round(x))).toString(16).padStart(2, '0')).join('');
  const shade = (h, f) => { const [r, g, b] = rgb(h); return toHex(r * f, g * f, b * f); };
  const tint = (h, f) => { const [r, g, b] = rgb(h); return toHex(r + (255 - r) * f, g + (255 - g) * f, b + (255 - b) * f); };
  const alpha = (h, a) => { const [r, g, b] = rgb(h); return `rgba(${r},${g},${b},${a})`; };
  const hue = (h, deg) => { // rotate the hue (a second colour that belongs with the first)
    let [r, g, b] = rgb(h).map((x) => x / 255); const mx = Math.max(r, g, b), mn = Math.min(r, g, b); let H = 0, S = 0; const L = (mx + mn) / 2;
    if (mx !== mn) { const d = mx - mn; S = L > .5 ? d / (2 - mx - mn) : d / (mx + mn); H = mx === r ? (g - b) / d + (g < b ? 6 : 0) : mx === g ? (b - r) / d + 2 : (r - g) / d + 4; H /= 6; }
    H = (H + deg / 360 + 1) % 1; const q = L < .5 ? L * (1 + S) : L + S - L * S, p = 2 * L - q;
    const f = (t) => { t = (t + 1) % 1; return t < 1 / 6 ? p + (q - p) * 6 * t : t < .5 ? q : t < 2 / 3 ? p + (q - p) * (2 / 3 - t) * 6 : p; };
    return S === 0 ? toHex(L * 255, L * 255, L * 255) : toHex(f(H + 1 / 3) * 255, f(H) * 255, f(H - 1 / 3) * 255);
  };

  /** The popup's settings with every value checked (an old design without settings gets the defaults). */
  function fx(raw) {
    const r = raw && typeof raw === 'object' ? raw : {};
    return {
      in: pick(r.in, LISTS.in, 'zoom'), out: pick(r.out, LISTS.out, 'fade'), speed: num(r.speed, 0.2, 1.6, 0.45),
      effect: pick(r.effect, LISTS.effect, 'none'), burst: pick(r.burst, LISTS.burst, 'none'), accent: hex(r.accent, '#7c8cff'),
      bg: hex(r.bg, '#0b1322'), bg2: hex(r.bg2, ''), radius: num(r.radius, 0, 40, 18), backdrop: pick(r.backdrop, LISTS.backdrop, 'blur'),
      close: pick(r.close, LISTS.close, 'round'), closePos: r.closePos === 'left' ? 'left' : 'right', closeDelay: num(r.closeDelay, 0, 10, 0),
      delay: num(r.delay, 0, 10, 0.6),
    };
  }

  /** The card's look: background (or gradient), corner radius, accent colours. */
  function dressCard(card, f) {
    card.style.setProperty('--wpf-bg', f.bg);
    card.style.setProperty('--wpf-r', f.radius + 'px');
    if (f.bg2) { card.style.setProperty('--wpf-bg2', f.bg2); card.classList.add('has-grad'); } else card.classList.remove('has-grad');
  }

  /** A premium button inside an element box: style + effect + 3D depth. Returns the clickable <a>. */
  function button(box, el, width) {
    const style = pick(el.style, LISTS.buttonStyle, 'solid'), effect = pick(el.effect, LISTS.buttonEffect, 'none');
    const b1 = hex(el.bg, '#5d72f5'), b2 = hex(el.bg2, '') || hue(tint(b1, 0.12), 38);
    const wrap = document.createElement('div'); wrap.className = 'wpf-fxw';
    const a = document.createElement('a'); a.className = 'wpf-btn wpf-bs-' + style;
    if (effect === 'shine' || effect === 'glow') a.classList.add('wpf-be-' + effect);
    else if (effect !== 'none') wrap.classList.add('wpf-be-' + effect);
    const radius = num(el.radius, 0, 50, 10) + 'px';
    a.style.borderRadius = radius; wrap.style.borderRadius = radius;
    for (const [k, v] of [['--b1', b1], ['--b2', b2], ['--bd', shade(b1, 0.6)], ['--bt', hex(el.color, '#ffffff')], ['--b1g', alpha(b1, 0.22)], ['--b1s', alpha(b1, 0.45)], ['--depth', num(el.depth, 0, 14, 6) + 'px']]) a.style.setProperty(k, v);
    const pct = num(el.fontPct, 1, 20, 4.5);
    a.style.fontSize = (pct / 100 * width) + 'px'; a.dataset.fontPct = String(pct);
    const label = document.createElement('span'); label.className = 'wpf-btn-t'; label.textContent = el.text || 'Open';
    a.append(label); wrap.append(a); box.append(wrap); box.classList.add('is-btn');
    return a;
  }

  /** An element's own entrance (animation + delay after the popup lands). */
  function enter(node, el, base) {
    const anim = pick(el.anim, LISTS.anim, 'none');
    if (anim === 'none' || reduced()) return;
    node.classList.add('wpf-a-' + anim);
    node.style.animationDelay = (base + num(el.delay, 0, 5, 0)).toFixed(2) + 's';
  }

  /** Waits until the app is ready to be covered: splash gone, no other dialog, no tour, page visible. */
  function whenReady(opts) {
    return new Promise((resolve) => {
      const started = Date.now(), max = num(opts.maxWait, 2000, 600000, 300000);
      (function check() {
        // The apps' loading screens: Learnify #boot (.gone when done), Hearnify #loadingScreen (.done), Pald Earn #boot-v2 (removed).
        const booting = document.querySelector('.boot:not(.gone), #boot:not(.gone), #boot-v2, #loadingScreen:not(.done)');
        const blocked = [...document.querySelectorAll('dialog[open]')].some((d) => !d.classList.contains('wpf'));
        const tour = !!(window.WaizTour && window.WaizTour.running && window.WaizTour.running());
        const guide = document.documentElement.classList.contains('wtg-on') || document.documentElement.classList.contains('wtu-open');
        const own = typeof opts.ready === 'function' ? opts.ready() !== false : true;
        if (!booting && !blocked && !tour && !guide && own && document.visibilityState !== 'hidden') { resolve(true); return; }
        if (Date.now() - started > max) { resolve(false); return; }
        setTimeout(check, 400);
      })();
    });
  }

  function sparkles(card) {
    const layer = document.createElement('div'); layer.className = 'wpf-spark'; layer.setAttribute('aria-hidden', 'true');
    for (let i = 0; i < 14; i++) {
      const s = document.createElement('i');
      s.style.left = (4 + Math.random() * 92) + '%'; s.style.top = (4 + Math.random() * 92) + '%';
      s.style.setProperty('--s', (6 + Math.random() * 10).toFixed(1) + 'px');
      s.style.setProperty('--t', (1.8 + Math.random() * 2.4).toFixed(2) + 's');
      s.style.setProperty('--d', (Math.random() * 3).toFixed(2) + 's');
      layer.append(s);
    }
    card.append(layer);
  }

  function burst(host, kind, accent) {
    if (kind === 'none' || reduced()) return;
    const layer = document.createElement('div'); layer.className = 'wpf-burst is-' + kind; layer.setAttribute('aria-hidden', 'true');
    const palette = kind === 'hearts' ? ['#ff4d8d', '#ff7ab6', '#ffd1e6', accent] : ['#ffd166', '#ef476f', '#06d6a0', '#4cc9f0', '#ffffff', accent, '#b388ff'];
    const n = kind === 'confetti' ? 70 : 34;
    for (let i = 0; i < n; i++) {
      const p = document.createElement('i'), ang = Math.random() * Math.PI * 2, dist = 120 + Math.random() * 260;
      p.style.setProperty('--x', Math.round(Math.cos(ang) * dist) + 'px');
      p.style.setProperty('--y', Math.round(Math.sin(ang) * dist * 0.8 + (kind === 'confetti' ? 160 : 40)) + 'px');
      p.style.setProperty('--r', Math.round(Math.random() * 720 - 360) + 'deg');
      p.style.setProperty('--c', palette[i % palette.length]);
      p.style.setProperty('--w', (kind === 'confetti' ? 6 + Math.random() * 6 : 10 + Math.random() * 10).toFixed(1) + 'px');
      p.style.setProperty('--h', (8 + Math.random() * 9).toFixed(1) + 'px');
      p.style.setProperty('--dur', (1.2 + Math.random() * 1).toFixed(2) + 's');
      p.style.setProperty('--dl', (Math.random() * 0.15).toFixed(2) + 's');
      layer.append(p);
    }
    host.append(layer);
    setTimeout(() => layer.remove(), 2600);
  }

  /** Opening a link from a popup button: Telegram links stay in Telegram, other https links open outside. */
  function openLink(href) {
    const tg = window.Telegram && window.Telegram.WebApp;
    try {
      if (/^https?:\/\/(t\.me|telegram\.me)\//i.test(href) && tg && tg.initData && tg.openTelegramLink) { tg.openTelegramLink(href); return true; }
      if (/^https?:\/\//i.test(href) && tg && tg.initData && tg.openLink) { tg.openLink(href); return true; }
    } catch (_) { /* fall back to the plain link */ }
    return false;
  }

  function show(data, opts = {}) {
    if (!data || typeof data !== 'object') return null;
    const f = fx(data.fx), motion = !reduced();
    const pickLayout = () => {
      const m = Array.isArray(data.mobile) ? data.mobile : [], d = Array.isArray(data.desktop) ? data.desktop : [];
      const desk = (() => { try { return matchMedia('(min-width: 761px)').matches; } catch (_) { return false; } })();
      if (opts.device === 'desktop') return { desk: true, items: d.length ? d : m };
      if (opts.device === 'mobile') return { desk: false, items: m.length ? m : d };
      return desk ? { desk: d.length > 0, items: d.length ? d : m } : { desk: !m.length && d.length > 0, items: m.length ? m : d };
    };
    if (!pickLayout().items.length) return null;
    const base = String(data.base || '').replace(/\/$/, '');
    const mediaUrl = typeof opts.mediaUrl === 'function' ? opts.mediaUrl : (src) => {
      src = String(src || ''); if (!src || /^(https?:)?\/\//i.test(src) || (base && src.startsWith(base + '/'))) return src;
      return base + '/' + src.replace(/^\/+/, '');
    };
    const media = window.WaizAnnouncementMedia;
    let dlg = null, card = null, shell = null, floatEl = null, detail = null, closing = false, closed = false, allowClose = f.closeDelay <= 0;
    let previousFocus = null, resizeObs = null, mq = null, suspended = [], videoOn = false, tiltOff = null;
    const ctl = { close: () => close('api'), get open() { return !!dlg && !closed; } };

    const setVideo = (on) => { if (on !== videoOn) { videoOn = on; try { opts.onVideo && opts.onVideo(on); } catch (_) {} } };
    function fonts() {
      if (!card) return; const w = card.clientWidth || 340;
      card.querySelectorAll('[data-font-pct]').forEach((n) => { n.style.fontSize = (Number(n.dataset.fontPct) / 100 * w) + 'px'; });
    }
    function mediaFailed(node) {
      node.style.display = 'none';
      if (card && ![...card.querySelectorAll('.wpf-el')].some((n) => n.style.display !== 'none')) close('empty');
    }
    function paint(animate) {
      const { desk, items } = pickLayout();
      dlg.classList.toggle('is-desktop', desk);
      if (media) media.stop(card);
      card.querySelectorAll('.wpf-el').forEach((n) => n.remove());
      const w = card.clientWidth || (desk ? 560 : 340), lead = motion ? f.speed * 0.55 : 0;
      items.slice().sort((a, b) => (a.z || 1) - (b.z || 1)).forEach((el) => {
        const node = document.createElement('div'); node.className = 'wpf-el';
        node.style.left = num(el.x, 0, 100, 0) + '%'; node.style.top = num(el.y, 0, 100, 0) + '%';
        node.style.width = num(el.w, 2, 100, 10) + '%'; node.style.height = num(el.h, 2, 100, 10) + '%';
        node.style.zIndex = String(num(el.z, 1, 999, 1));
        let ctrl = null;
        if (el.type === 'image' && el.src) {
          node.style.borderRadius = num(el.radius, 0, 50, 0) + 'px';
          const img = document.createElement('img'); img.alt = ''; img.draggable = false; img.onerror = () => mediaFailed(node);
          img.src = mediaUrl(el.src); img.style.objectFit = el.fit === 'contain' ? 'contain' : 'cover'; node.append(img);
        } else if (el.type === 'video' && el.src && media) {
          node.style.borderRadius = num(el.radius, 0, 50, 0) + 'px';
          const v = document.createElement('video'); v.src = mediaUrl(el.src); v.style.objectFit = el.fit === 'contain' ? 'contain' : 'cover'; node.append(v);
          ctrl = media.attach(v, { root: node, autoplay: !!el.autoplay, loop: !!el.loop, muted: !!el.muted, controls: !!el.controls });
          if (el.autoplay && !el.muted) setVideo(true);
        } else if (el.type === 'button') {
          const a = button(node, el, w);
          const href = String(el.href || '');
          if (href) { a.href = href; if (/^https?:\/\//i.test(href)) { a.target = '_blank'; a.rel = 'noopener'; } }
          else a.href = '#';
          a.addEventListener('click', (e) => {
            if (!href) { e.preventDefault(); close('button'); return; }
            if (opts.preview) { e.preventDefault(); try { opts.onLink && opts.onLink(href); } catch (_) {} return; }
            if (openLink(href)) e.preventDefault();
            setTimeout(() => close('button'), 60);
          });
        } else if (el.type === 'text') {
          const t = document.createElement('div'); t.className = 'wpf-text'; t.textContent = el.text || '';
          t.style.color = hex(el.color, '#ffffff'); t.style.fontWeight = String([400, 600, 700, 800].includes(Number(el.weight)) ? el.weight : 600);
          const pct = num(el.fontPct, 1, 30, 6); t.style.fontSize = (pct / 100 * w) + 'px'; t.dataset.fontPct = String(pct);
          const al = ['left', 'center', 'right'].includes(el.align) ? el.align : 'left';
          t.style.textAlign = al; t.style.justifyContent = al === 'center' ? 'center' : al === 'right' ? 'flex-end' : 'flex-start';
          if (HEX.test(String(el.bg || ''))) t.style.background = el.bg;
          node.append(t);
        } else if (el.type === 'card') {
          const c = document.createElement('button'); c.type = 'button'; c.className = 'wpf-cardel';
          c.style.background = hex(el.bg, '#0f172a'); c.style.color = hex(el.color, '#ffffff'); c.style.borderRadius = num(el.radius, 0, 50, 12) + 'px';
          const fs = Math.max(10, 0.045 * w), copy = document.createElement('span'), b = document.createElement('b'), s = document.createElement('small'), arrow = document.createElement('em');
          b.textContent = el.title || 'Card'; b.style.fontSize = fs + 'px'; s.textContent = 'Tap to open'; s.style.fontSize = (fs * 0.78) + 'px'; arrow.textContent = '›'; arrow.style.fontSize = fs + 'px';
          copy.append(b, s); c.append(copy, arrow); c.onclick = () => openDetail(el); node.append(c);
        } else return;
        if (animate) enter(node, el, lead);
        card.append(node);
        if (ctrl) ctrl.start();
      });
      fonts();
    }
    function openDetail(el) {
      back();
      suspended = [...card.querySelectorAll('.wpf-el video')].filter((v) => !v.paused); suspended.forEach((v) => v.pause());
      detail = document.createElement('div'); detail.className = 'wpf-detail'; detail.setAttribute('role', 'region');
      const head = document.createElement('header'), backBtn = document.createElement('button'); backBtn.type = 'button'; backBtn.textContent = '← Back'; backBtn.onclick = back; head.append(backBtn);
      const body = document.createElement('div'), h = document.createElement('h3'); h.textContent = el.title || ''; body.append(h);
      let vctl = null;
      if (el.src) {
        if (el.mediaKind === 'video' && media) {
          const wrap = document.createElement('div'); wrap.className = 'waiz-ann-media-wrap'; const v = document.createElement('video'); v.src = mediaUrl(el.src); wrap.append(v); body.append(wrap);
          vctl = media.attach(v, { root: wrap, autoplay: el.autoplay == null ? true : !!el.autoplay, loop: !!el.loop, muted: !!el.muted, controls: el.controls == null ? true : !!el.controls });
        } else { const im = document.createElement('img'); im.alt = ''; im.draggable = false; im.onerror = () => im.remove(); im.src = mediaUrl(el.src); body.append(im); }
      }
      if (el.desc) { const p = document.createElement('p'); p.textContent = el.desc; body.append(p); }
      detail.append(head, body); card.append(detail); backBtn.focus();
      if (vctl) { setVideo(true); vctl.start(); }
    }
    function back() {
      if (!detail) return false;
      if (media) media.stop(detail); detail.remove(); detail = null;
      suspended.forEach((v) => v.play().catch(() => {})); suspended = [];
      return true;
    }
    function closeButton() {
      const x = document.createElement('button'); x.type = 'button';
      x.className = 'wpf-x wpf-x-' + f.close + (f.closePos === 'left' ? ' is-left' : '');
      x.setAttribute('aria-label', 'Close');
      if (f.close === 'label') { x.textContent = 'Close'; dlg.classList.add('has-label-x'); } else x.textContent = '×';
      if (!allowClose) {
        x.disabled = true; const label = x.textContent; let left = Math.ceil(f.closeDelay);
        x.textContent = ''; const count = document.createElement('span'); count.className = 'wpf-count'; count.textContent = String(left);
        const svgNS = 'http://www.w3.org/2000/svg', svg = document.createElementNS(svgNS, 'svg'), circle = document.createElementNS(svgNS, 'circle');
        svg.setAttribute('viewBox', '0 0 36 36'); circle.setAttribute('cx', '18'); circle.setAttribute('cy', '18'); circle.setAttribute('r', '15.9'); circle.setAttribute('pathLength', '100');
        circle.style.animationDuration = f.closeDelay + 's'; svg.append(circle); x.append(svg, count);
        const tick = setInterval(() => {
          left -= 1;
          if (left > 0) { count.textContent = String(left); return; }
          clearInterval(tick); allowClose = true; x.disabled = false; x.textContent = label;
        }, 1000);
        ctl._tick = tick;
      }
      x.onclick = () => close('x');
      return x;
    }
    function tilt() {
      const onMove = (e) => {
        const r = shell.getBoundingClientRect(); const px = (e.clientX - r.left) / r.width - 0.5, py = (e.clientY - r.top) / r.height - 0.5;
        floatEl.style.transform = `rotateY(${(px * 10).toFixed(2)}deg) rotateX(${(-py * 10).toFixed(2)}deg)`;
      };
      const reset = () => { floatEl.style.transform = ''; };
      dlg.addEventListener('pointermove', onMove); dlg.addEventListener('pointerleave', reset);
      return () => { dlg.removeEventListener('pointermove', onMove); dlg.removeEventListener('pointerleave', reset); };
    }
    function build() {
      dlg = document.createElement('dialog');
      dlg.className = 'wpf waiz-ann-overlay wpf-bk-' + f.backdrop + (f.effect !== 'none' && motion ? ' wpf-fx-' + f.effect : '');
      dlg.setAttribute('aria-label', String(data.title || 'Announcement'));
      dlg.style.setProperty('--wpf-in', f.speed + 's'); dlg.style.setProperty('--wpf-out', (f.speed * 0.8).toFixed(2) + 's');
      dlg.style.setProperty('--wpf-acc', f.accent); dlg.style.setProperty('--wpf-acc2', hue(f.accent, 70));
      shell = document.createElement('div'); shell.className = 'wpf-shell';
      floatEl = document.createElement('div'); floatEl.className = 'wpf-float';
      const frame = document.createElement('div'); frame.className = 'wpf-frame'; frame.style.setProperty('--wpf-r', f.radius + 'px');
      card = document.createElement('div'); card.className = 'wpf-card'; dressCard(card, f);
      if (motion && f.effect === 'aurora') { const au = document.createElement('div'); au.className = 'wpf-aurora'; au.setAttribute('aria-hidden', 'true'); card.append(au); }
      if (motion && f.effect === 'sparkles') sparkles(card);
      frame.append(card); floatEl.append(frame); shell.append(floatEl, closeButton()); dlg.append(shell);
      dlg.addEventListener('cancel', (e) => { e.preventDefault(); if (!back()) close('escape'); });
      dlg.addEventListener('click', (e) => { if (e.target === dlg) close('backdrop'); });
      document.body.append(dlg);
    }
    function close(reason) {
      if (closed || closing || !dlg) return;
      if (!allowClose && reason !== 'api' && reason !== 'empty' && reason !== 'button') return;
      closing = true; back();
      if (ctl._tick) clearInterval(ctl._tick);
      const out = motion ? f.out : 'none', ms = out === 'none' ? 0 : Math.round(f.speed * 800);
      shell.className = 'wpf-shell' + (out !== 'none' ? ' wpf-out-' + out : '');
      dlg.classList.add('is-closing');
      if (media) media.stop(card);
      setVideo(false);
      setTimeout(() => {
        closed = true;
        try { dlg.close(); } catch (_) {} dlg.classList.remove('show'); dlg.remove();
        document.documentElement.classList.remove('wpf-open');
        if (resizeObs) resizeObs.disconnect(); if (mq && mq.removeEventListener) mq.removeEventListener('change', onDevice); if (tiltOff) tiltOff();
        try { previousFocus && previousFocus.focus && previousFocus.focus({ preventScroll: true }); } catch (_) {}
        try { opts.onClose && opts.onClose(reason); } catch (_) {}
      }, ms + 30);
    }
    const onDevice = () => { if (!closed && !closing) { back(); paint(false); } };
    function open() {
      // An app's launch intro (shared/waiz-motion.php) is on screen: open once it has gone. A modal dialog would otherwise
      // sit on top of the intro (the top layer is above every z-index) and be half hidden by its fade.
      const root = document.documentElement;
      if (!opts.preview && root.classList.contains('wm-intro-on')) {
        let waiting = true;
        const later = () => { if (!waiting) return; waiting = false; setTimeout(() => { if (!closed) open(); }, 320); };
        root.addEventListener('wm:arrive', later, { once: true });
        setTimeout(later, 6000);
        return;
      }
      build();
      previousFocus = document.activeElement;
      try { if (typeof dlg.showModal === 'function') dlg.showModal(); else { dlg.setAttribute('open', ''); dlg.classList.add('wpf-fallback'); } }
      catch (_) { dlg.setAttribute('open', ''); dlg.classList.add('wpf-fallback'); }
      dlg.classList.add('show'); document.documentElement.classList.add('wpf-open');
      if (motion && f.in !== 'none') shell.classList.add('wpf-in-' + f.in);
      paint(motion);
      try { resizeObs = new ResizeObserver(fonts); resizeObs.observe(card); } catch (_) { window.addEventListener('resize', fonts); }
      try { mq = matchMedia('(min-width: 761px)'); mq.addEventListener && mq.addEventListener('change', onDevice); } catch (_) { mq = null; }
      if (motion && f.effect === 'tilt') tiltOff = tilt();
      setTimeout(() => burst(dlg, f.burst, f.accent), Math.round(f.speed * 450));
      try { opts.onOpen && opts.onOpen(); } catch (_) {}
    }

    if (opts.preview) open();
    else whenReady(opts).then((ok) => { if (!ok) return; setTimeout(() => { whenReady(opts).then((still) => { if (still && !closed) open(); }); }, Math.round(f.delay * 1000)); });
    return ctl;
  }

  window.WaizPopup = Object.freeze({ show, fx, button, enter, dressCard, lists: LISTS, version: '2026-11-26' });
})();

/* ==========================================================================
   CM kit — the shared UI kit of the Announcements workspace (2026-09-22).

   One visual language for every tab, the same one the Commands manager uses:
   compact cards, line icons, a pinned footer and a live Telegram preview.
   Loaded by each page before its own script; safe to evaluate again when the
   dashboard shell swaps pages (it keeps the first instance).

     CM.ico(name)                 line icon (inline SVG)
     CM.api(url, body, opts)      JSON or FormData POST with plain-language errors
     CM.modal(el, opts)           open/close, focus, Esc, unsaved-changes guard
     CM.buttons(host, opts)       button-row editor (Open app · Share · Link …)
     CM.media(host, opts)         multi-file picker with thumbnails
     CM.preview(host, data)       Telegram message preview
     CM.seg(host, items, value)   segmented control
   ========================================================================== */
(() => {
  'use strict';
  if (window.CM) return;

  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const nf = (n) => Number(n || 0).toLocaleString();
  const UX = () => window.WaizUX || null;
  const toast = (type, title, message = '') => UX() ? UX().toast({ type, title, message, duration: type === 'error' || type === 'warn' ? 9000 : 5000 }) : null;

  /* ------------------------------------------------------------ icons */
  const I = {
    back: '<path d="M15 5l-7 7 7 7"/>', chev: '<path d="M9 5l7 7-7 7"/>', x: '<path d="M6 6l12 12M18 6L6 18"/>',
    sync: '<path d="M20 11a8 8 0 0 0-14.3-4.9L4 8"/><path d="M4 4v4h4"/><path d="M4 13a8 8 0 0 0 14.3 4.9L20 16"/><path d="M20 20v-4h-4"/>',
    plus: '<path d="M12 5v14M5 12h14"/>', check: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
    alert: '<path d="M12 3.8 21.5 20h-19z"/><path d="M12 10v4M12 17h.01"/>', info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    key: '<circle cx="8" cy="15" r="4"/><path d="M10.8 12.2 20 3M16 7l2.5 2.5M14 9l2 2"/>',
    list: '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>',
    user: '<circle cx="12" cy="8" r="4"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>',
    users: '<circle cx="9" cy="8.5" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 5.2a3.5 3.5 0 0 1 0 6.6M18.5 20a6.5 6.5 0 0 0-3-5.5"/>',
    up: '<path d="M6 15l6-6 6 6"/>', down: '<path d="M6 9l6 6 6-6"/>',
    image: '<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path d="M20.5 16l-5-5-8.5 8.5"/>',
    video: '<rect x="3" y="6" width="13" height="12" rx="2.5"/><path d="M16 10.5l5-3v9l-5-3z"/>',
    text: '<path d="M5 6.5V5h14v1.5M12 5v14M9 19h6"/>', msg: '<path d="M4 5.5h16v10H9l-5 4z"/>',
    grid: '<rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/>',
    send: '<path d="M21 3 10.5 13.5"/><path d="M21 3l-6.5 18-4-7.5L3 9.5z"/>',
    copy: '<rect x="8.5" y="8.5" width="12" height="12" rx="2.5"/><path d="M15.5 8.5V6A2.5 2.5 0 0 0 13 3.5H6A2.5 2.5 0 0 0 3.5 6v7A2.5 2.5 0 0 0 6 15.5h2.5"/>',
    trash: '<path d="M4 7h16M9.5 7V4.8h5V7M6.5 7l1 13h9l1-13"/><path d="M10.5 11v5.5M13.5 11v5.5"/>',
    upload: '<path d="M12 15V4M7.5 8.5 12 4l4.5 4.5"/><path d="M4 15v3.5A1.5 1.5 0 0 0 5.5 20h13a1.5 1.5 0 0 0 1.5-1.5V15"/>',
    link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
    share: '<circle cx="18" cy="5.5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/><path d="M8.2 10.8l7.6-4.1M8.2 13.2l7.6 4.1"/>',
    forward: '<path d="M14 5l7 7-7 7"/><path d="M21 12H9a6 6 0 0 0-6 6v1"/>',
    rocket: '<path d="M5 15c-1.5 1.5-2 4.5-2 6 1.5 0 4.5-.5 6-2"/><path d="M9 15l-3-3c1.5-5 5.5-9 13-9 0 7.5-4 11.5-9 13z"/><circle cx="14.5" cy="9.5" r="1.8"/>',
    ext: '<path d="M14 4h6v6"/><path d="M20 4 11 13"/><path d="M18 14v4.5a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 4 18.5v-11A1.5 1.5 0 0 1 5.5 6H10"/>',
    lock: '<rect x="5" y="11" width="14" height="9.5" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
    megaphone: '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15 8.5a4 4 0 0 1 0 7M18 6a7.5 7.5 0 0 1 0 12"/>',
    calendar: '<rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.3l3.4 2"/>',
    repeat: '<path d="M17 2l3 3-3 3"/><path d="M4 11V9a4 4 0 0 1 4-4h12"/><path d="M7 22l-3-3 3-3"/><path d="M20 13v2a4 4 0 0 1-4 4H4"/>',
    channel: '<path d="M4 10v4M8 7v10M12 4v16M16 7v10M20 10v4"/>',
    globe: '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
    receipt: '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6M9 16h3"/>',
    shield: '<path d="M12 2.6 20 5.6v5.9c0 4.8-3.3 8.3-8 10.5-4.7-2.2-8-5.7-8-10.5V5.6Z"/><path d="m8.8 11.8 2.2 2.2 4.2-4.6"/>',
    broom: '<path d="M14 4l6 6"/><path d="M11.5 6.5l6 6-5 5.5H6.5L4 15.5z"/><path d="M8 18.5l-1.5 2.5"/>',
    bolt: '<path d="M13.5 2.5 4 14h6.5L10 21.5 20 10h-6.5z"/>',
    bell: '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/>',
    trophy: '<path d="M8 4h8v5a4 4 0 0 1-8 0z"/><path d="M8 6H4.5a3 3 0 0 0 3.5 4M16 6h3.5a3 3 0 0 1-3.5 4M12 13v4M8.5 20.5h7M10 17h4v3.5h-4z"/>',
    exam: '<rect x="5" y="3.5" width="14" height="17" rx="2.5"/><path d="M9 8h6M9 12h6M9 16h3"/>',
    layers: '<path d="M12 3 21 8l-9 5-9-5z"/><path d="M3 12.5 12 17.5l9-5M3 16.5 12 21.5l9-5"/>',
    palette: '<path d="M12 3a9 9 0 1 0 0 18c1.4 0 2-1 2-2 0-1.5-1.5-1.8-1.5-3.2 0-1.1.9-1.8 2-1.8h2.2A4.3 4.3 0 0 0 21 9.8C21 6 17 3 12 3Z"/><circle cx="7.5" cy="11" r="1.1"/><circle cx="10" cy="7" r="1.1"/><circle cx="14.5" cy="7" r="1.1"/>',
    cube: '<path d="m12 3 8 4.5v9L12 21l-8-4.5v-9Z"/><path d="m4 7.5 8 4.5 8-4.5M12 12v9"/>',
    plug: '<path d="M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0z"/><path d="M12 17v4"/>',
    play: '<path d="M8 5.5v13l10-6.5z"/>', eye: '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
    eyeoff: '<path d="M3 3l18 18"/><path d="M10.6 5.1A9.7 9.7 0 0 1 12 5c5 0 9 4.5 10 7-.4 1-1.3 2.4-2.6 3.7M6.6 6.6C4.4 8 2.9 10.2 2 12c1 2.5 5 7 10 7 1.8 0 3.4-.6 4.8-1.4"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>',
    pause: '<rect x="6.5" y="5" width="3.5" height="14" rx="1"/><rect x="14" y="5" width="3.5" height="14" rx="1"/>',
    wand: '<path d="M15 4V2M15 10V8M11 6h2M17 6h2"/><path d="M3 21 14 10l-1-1L2 20z"/>',
    heart: '<path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10Z"/>',
    search: '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
    menu: '<path d="M4 7h16M4 12h16M4 17h16"/>', dots: '<path d="M5 12h.01M12 12h.01M19 12h.01"/>',
    sparkle: '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/>',
  };
  const ico = (name, cls = '') => `<svg class="cm-i ${cls}" viewBox="0 0 24 24" aria-hidden="true">${I[name] || I.info}</svg>`;
  const cols = (n) => `<svg viewBox="0 0 20 12" aria-hidden="true">${Array.from({ length: n }, (_, i) => { const w = (20 - (n - 1) * 2) / n; return `<rect x="${(i * (w + 2)).toFixed(2)}" y="1" width="${w.toFixed(2)}" height="10" rx="2"/>`; }).join('')}</svg>`;

  /* ------------------------------------------------------------ logos */
  const cfg = { root: '', logos: {} };
  function configure(opts = {}) {
    if (typeof opts.root === 'string') cfg.root = opts.root;
    const r = cfg.root;
    cfg.logos = Object.assign({
      learnify: r + '/learnify/images/learnify-logo-64.png', company: r + '/images/waiz-logo-64.png',
      hearnify: r + '/hearnify/images/hearnify-logo-256.png', paldearn: r + '/learnify/images/icons/paldearn.png?v=20261021',
      tracearn: r + '/tracearn/assets/logo.webp', waizearn: r + '/learnify/images/learnify-logo-64.png',
      promoters: r + '/promoters/promoters_logo_96.png',
    }, opts.logos || {});
  }
  configure();
  const logo = (slug, label = '', cls = '') => `<span class="cm-logo ${cls}" data-letter="${esc(String(label || slug || '?').trim().charAt(0).toUpperCase())}">${cfg.logos[slug] ? `<img src="${esc(cfg.logos[slug])}" alt="" loading="lazy">` : ''}</span>`;
  const bindLogos = (root) => (root || document).querySelectorAll('.cm-logo img').forEach((img) => img.addEventListener('error', () => img.remove(), { once: true }));
  const media = (path) => liveApp(path) ? liveSrc(path) : /^https?:\/\//i.test(path) || /^blob:/.test(path) ? path : cfg.root + '/' + String(path || '').replace(/^(\.\.\/|\.\/|\/)+/, '');

  /* ------------------------------------------------------------ live ranking pictures */
  /* Owner, 2026-11-29: "add button in Upload Image/Video that {PaldEarn Global Ranking Image Live}, {Learnify Ranking
     Page Image Live}". A media item "live:rank:<app>" is drawn by the server when the message goes out
     (shared/live-media.php — the same design as the Sunday ranking pictures). Here it shows as a stand-in card in that
     app's colours. */
  const LIVE_RANKS = {
    paldearn: { label: 'PaldEarn Global Ranking Image', name: 'Pald Earn', kicker: 'GLOBAL · WEEKLY RANKING', bg: ['#1A1D63', '#060820'], glow: ['#6366F1', '#F2B83A'], accent: '#B4BCFF', ink: '#F2F3FF', mute: '#A9AFD9', bar: '#8B8CF8' },
    learnify: { label: 'Learnify Ranking Page Image', name: 'Learnify', kicker: 'QUIZ LEAGUE · WEEKLY RANKING', bg: ['#0B1E4F', '#03081A'], glow: ['#1F63F0', '#4FB3FF'], accent: '#5CC2FF', ink: '#F1F6FF', mute: '#A3B6DC', bar: '#4FB3FF' },
    hearnify: { label: 'Hearnify Ranking Page Image', name: 'Hearnify', kicker: 'PULSE · WEEKLY RANKING', bg: ['#2B1250', '#0B0616'], glow: ['#8B5CF6', '#EC4899'], accent: '#E0A8FF', ink: '#FBF5FF', mute: '#C3AFDE', bar: '#D99BFF' },
  };
  function liveApp(v) { const m = /^live:rank:(paldearn|learnify|hearnify)$/.exec(String(v || '').trim()); return m ? m[1] : ''; }
  // The server's own answer (announcement-tabs.php): when it cannot draw, a live picture is left out and the words go alone.
  function liveWarn() {
    const e = window.WAIZ_LIVE_ENGINE;
    return e && e.ok === false ? `<p class="cm-mlive-warn">${ico('alert')}<span>This server cannot draw pictures yet, so a live picture is left out and the words go alone. ${esc(e.why || '')}</span></p>` : '';
  }
  /* The REAL pictures (owner, 2026-11-29: "the live images should actual ranking page image like the ranking page 4:3"):
     api/live-pictures.php gives the newest picture of each app's ranking and draws a new one when it is older than
     10 minutes. The stand-in card (liveCard) shows only while it is being drawn, or when this server cannot draw.
     Pictures already on screen swap to the real one in place; open media pickers repaint. */
  const LIVE_PIC = {}, LIVE_BUSY = {}, LIVE_FAIL = {}, liveWatch = new Set();
  let liveListed = null;
  const liveAge = (app) => (LIVE_PIC[app] ? Date.now() / 1000 - LIVE_PIC[app].at : Infinity);
  function liveSrc(v) {
    const app = liveApp(v);
    if (!app) return '';
    liveEnsure(app);
    return LIVE_PIC[app] ? LIVE_PIC[app].url : liveCard(v);
  }
  function liveList() {
    const c = window.WAIZ_LIVE_ENGINE;
    if (!c || !c.api) return Promise.resolve();
    if (!liveListed) liveListed = api(c.api, {}, { method: 'GET', timeout: 15000 }).then((j) => {
      Object.entries((j && j.pictures) || {}).forEach(([app, p]) => { if (p && p.path && !LIVE_PIC[app]) LIVE_PIC[app] = { url: media(p.path), at: Number(p.at) || 0 }; });
    }).catch(() => {});
    return liveListed;
  }
  function liveNotify(app) {
    const card = liveCard('live:rank:' + app), url = LIVE_PIC[app] && LIVE_PIC[app].url;
    if (url) document.querySelectorAll('img').forEach((img) => { if (img.getAttribute('src') === card) img.setAttribute('src', url); });
    liveWatch.forEach((fn) => { try { fn(); } catch (_) {} });
  }
  function liveEnsure(app) {
    const c = window.WAIZ_LIVE_ENGINE;
    // A server that cannot draw keeps the stand-in (a send leaves the picture out there, as the warning says).
    if (!c || !c.api || c.ok === false || LIVE_BUSY[app] || LIVE_FAIL[app] || liveAge(app) < 600) return;
    LIVE_BUSY[app] = true;
    (async () => {
      await liveList();
      if (liveAge(app) >= 600) {
        try {
          const j = await must(c.api, { app, csrf_token: c.csrf }, { csrf: c.csrf, timeout: 120000 });
          if (j.picture && j.picture.path) LIVE_PIC[app] = { url: media(j.picture.path), at: Number(j.picture.at) || 0 };
        } catch (e) { LIVE_FAIL[app] = (e && e.message) || 'The picture could not be made.'; }
      }
      LIVE_BUSY[app] = false;
      liveNotify(app);
    })();
  }
  /** "Ranking at 9:41 AM" for the picture shown, or what is happening with it. */
  function liveNote(app) {
    if (LIVE_BUSY[app]) return 'Drawing this week’s ranking…';
    if (LIVE_FAIL[app]) return 'Not drawn: ' + LIVE_FAIL[app];
    const p = LIVE_PIC[app];
    return p ? 'Ranking at ' + new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', hour: 'numeric', minute: '2-digit' }).format(new Date(p.at * 1000)) + ' (Manila) — drawn again when it is sent' : 'Drawn with the latest ranking when it is sent';
  }
  const liveCache = {};
  function liveCard(v) {
    const app = liveApp(v), t = LIVE_RANKS[app];
    if (!t) return '';
    if (liveCache[app]) return liveCache[app];
    // 4:3, everything centred so the square media tile (which crops the sides) still shows it all.
    const steps = [[262, 2, 120, '#C9D1E0'], [345, 1, 160, '#F2C14E'], [428, 3, 96, '#D9925A']].map(([x, n, h, c]) =>
      `<rect x="${x}" y="${470 - h}" width="110" height="${h}" rx="14" fill="${t.bar}" fill-opacity="${n === 1 ? '.34' : '.22'}"/>`
      + `<circle cx="${x + 55}" cy="${470 - h - 34}" r="26" fill="${c}"/><text x="${x + 55}" y="${470 - h - 25}" text-anchor="middle" font-size="26" font-weight="900" fill="#1b1b2b">${n}</text>`).join('');
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 600" font-family="Inter,Segoe UI,Roboto,Arial,sans-serif">`
      + `<defs><linearGradient id="b" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${t.bg[0]}"/><stop offset="1" stop-color="${t.bg[1]}"/></linearGradient>`
      + `<radialGradient id="g" cx=".25" cy=".1" r=".7"><stop offset="0" stop-color="${t.glow[0]}" stop-opacity=".6"/><stop offset="1" stop-color="${t.glow[0]}" stop-opacity="0"/></radialGradient>`
      + `<radialGradient id="h" cx=".8" cy=".95" r=".6"><stop offset="0" stop-color="${t.glow[1]}" stop-opacity=".35"/><stop offset="1" stop-color="${t.glow[1]}" stop-opacity="0"/></radialGradient></defs>`
      + `<rect width="800" height="600" fill="url(#b)"/><rect width="800" height="600" fill="url(#g)"/><rect width="800" height="600" fill="url(#h)"/>`
      + `<rect x="352" y="40" width="96" height="34" rx="17" fill="#E5484D"/><circle cx="373" cy="57" r="6" fill="#fff"/><text x="384" y="64" font-size="18" font-weight="800" fill="#fff">LIVE</text>`
      + `<text x="400" y="122" text-anchor="middle" font-size="18" font-weight="700" letter-spacing="2" fill="${t.accent}">${t.kicker}</text>`
      + `<text x="400" y="180" text-anchor="middle" font-size="50" font-weight="900" fill="${t.ink}">${t.name}</text>`
      + steps + `<rect x="190" y="470" width="420" height="4" rx="2" fill="${t.accent}" fill-opacity=".45"/>`
      + `<text x="400" y="528" text-anchor="middle" font-size="20" font-weight="700" fill="${t.ink}">Top players · scores · rewards</text>`
      + `<text x="400" y="560" text-anchor="middle" font-size="17" font-weight="600" fill="${t.mute}">Drawn with the latest ranking when it is sent</text></svg>`;
    return liveCache[app] = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
  }

  /* ------------------------------------------------------------ date words */
  /* {date} "Aug 17, 2026" and {week} "Nov 23 to Nov 29" (2026-11-29) — the words the server writes when the message goes
     out (shared/live-media.php), in Philippine time. A scheduled "YYYY-MM-DD…" value is read as written. */
  const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  function ymd(v) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(typeof v === 'string' ? v : '');
    if (m) return [Number(m[1]), Number(m[2]), Number(m[3])];
    const p = {};
    new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', year: 'numeric', month: 'numeric', day: 'numeric' })
      .formatToParts(v instanceof Date ? v : new Date()).forEach((x) => { p[x.type] = x.value; });
    return [Number(p.year), Number(p.month), Number(p.day)];
  }
  const dateToken = (v) => { const [y, m, d] = ymd(v); return `${MONTHS[m - 1]} ${d}, ${y}`; };
  function weekToken(v) {
    const [y, m, d] = ymd(v), day = Date.UTC(y, m - 1, d), monday = day - ((new Date(day).getUTCDay() + 6) % 7) * 864e5;
    const f = (t) => { const x = new Date(t); return MONTHS[x.getUTCMonth()] + ' ' + x.getUTCDate(); };
    return f(monday) + ' to ' + f(monday + 6 * 864e5);
  }
  const dateWords = (text, v) => String(text ?? '').replace(/\{date\}/gi, () => dateToken(v)).replace(/\{week\}/gi, () => weekToken(v));

  /* ------------------------------------------------------------ transport */
  async function api(url, body = {}, opts = {}) {
    const timeout = opts.timeout || 25000;
    const ctl = new AbortController();
    const timer = setTimeout(() => ctl.abort(), timeout);
    const isForm = body instanceof FormData;
    try {
      const r = await fetch(url, {
        method: opts.method || 'POST', credentials: 'same-origin', signal: ctl.signal,
        headers: isForm ? (opts.csrf ? { 'X-CSRF-Token': opts.csrf } : {}) : Object.assign({ 'Content-Type': 'application/json' }, opts.csrf ? { 'X-CSRF-Token': opts.csrf } : {}),
        body: (opts.method || 'POST') === 'GET' ? undefined : (isForm ? body : JSON.stringify(body)),
      });
      const text = await r.text();
      let j;
      try { j = JSON.parse(text); }
      catch (_) {
        if (r.redirected || /<form|sign in|password/i.test(text)) throw new Error('Your dashboard session ended. Reload the page and sign in again.');
        throw new Error(`The server answered with a page instead of data (HTTP ${r.status}). A PHP error or the host firewall blocked it.`);
      }
      if (j && j.success === false && !j.message && j.error) j.message = j.error.message + (r.status === 403 ? ' (security token — reload the page)' : '');
      return j;
    } catch (e) {
      if (e && e.name === 'AbortError') throw new Error(`No answer after ${Math.round(timeout / 1000)} s. Check the connection and try again.`);
      if (e instanceof TypeError) throw new Error('Could not reach the dashboard. Check your connection.');
      throw e;
    } finally { clearTimeout(timer); }
  }
  async function must(url, body, opts) {
    const j = await api(url, body, opts);
    if (!j || j.success === false) throw new Error((j && j.message) || 'The action failed.');
    return j;
  }
  /** The legacy admin_action bus (dashboard.php). */
  async function legacy(action, fields = {}, files = null, timeout = 60000) {
    const fd = new FormData();
    fd.append('admin_action', action);
    Object.entries(fields).forEach(([k, v]) => { if (Array.isArray(v)) v.forEach((x) => fd.append(k + '[]', x)); else if (v !== undefined && v !== null) fd.append(k, v); });
    (files || []).forEach(([k, f]) => fd.append(k, f));
    const j = await api(cfg.root + '/dashboard.php', fd, { timeout });
    if (!j || !j.success) throw new Error((j && j.message) || 'The action failed.');
    return j;
  }
  /** Run a state-changing action with the dashboard's busy/toast pattern. */
  async function run(opts) {
    if (UX()) return UX().run(opts);
    try { if (opts.confirm && !window.confirm(opts.confirm.title)) return { cancelled: true }; const result = await opts.task({}); if (opts.after) await opts.after(result); return { ok: true, result }; }
    catch (error) { alert(error.message); return { ok: false, error }; }
  }
  const confirm = async (opts) => UX() ? UX().confirm(opts) : window.confirm(opts.title);

  /* ------------------------------------------------------------ modal */
  /* A modal opened from inside another one (Group tools from Destinations,
     Manage post from Scheduled) has to paint ON TOP of it. Every .dash-modal
     shares one z-index, so without this the newer dialog opened behind the one
     that launched it. 100 is the base; WaizUX dialogs sit at 100100 and stay
     above both. */
  let modalTop = 100;
  function modal(el, opts = {}) {
    if (!el) return null;
    const api = {
      el, dirty: false,
      open() {
        el.style.zIndex = String(Math.min(++modalTop, 100000));
        el.classList.add('open'); el.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
        const box = el.querySelector('.cm-dialog');
        el.querySelectorAll('.cm-body').forEach((b) => { b.scrollTop = 0; });
        el.querySelectorAll('.cm-bad').forEach((b) => b.classList.remove('cm-bad'));
        if (box && !el.contains(document.activeElement)) box.focus({ preventScroll: true });
        if (opts.onOpen) opts.onOpen();
      },
      async close(force = false) {
        if (!force && api.dirty) {
          const ok = await confirm({ tone: 'warn', icon: 'alert', kicker: 'UNSAVED CHANGES', title: 'Discard your changes?', message: 'What you changed here was not saved.', confirmText: 'Discard', cancelText: 'Keep editing' });
          if (!ok) return false;
        }
        api.dirty = false;
        el.classList.remove('open'); el.setAttribute('aria-hidden', 'true');
        if (!document.querySelector('.dash-modal.open')) document.body.classList.remove('modal-open');
        if (opts.onClose) opts.onClose();
        return true;
      },
    };
    el.querySelectorAll('[data-cm-dismiss]').forEach((b) => b.addEventListener('click', () => api.close()));
    el.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !document.querySelector('.ux-dialog-host')) { e.preventDefault(); api.close(); }
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && opts.onSave) { e.preventDefault(); opts.onSave(); }
    });
    return api;
  }

  /* ------------------------------------------------------------ segmented */
  function seg(host, items, value, onChange) {
    host.classList.add('cm-segs');
    host.setAttribute('role', 'radiogroup');
    host.innerHTML = items.map(([v, label, icon]) => `<button type="button" role="radio" data-v="${esc(v)}" aria-checked="${String(v) === String(value)}" class="${String(v) === String(value) ? 'on' : ''}">${icon ? ico(icon) : ''}<span>${esc(label)}</span></button>`).join('');
    host.querySelectorAll('[data-v]').forEach((b) => b.addEventListener('click', () => {
      host.querySelectorAll('[data-v]').forEach((x) => { x.classList.toggle('on', x === b); x.setAttribute('aria-checked', String(x === b)); });
      onChange && onChange(b.dataset.v);
    }));
    return { get: () => host.querySelector('.on')?.dataset.v || '' };
  }

  /* ------------------------------------------------------------ buttons editor */
  /* Owner, 2026-11-24: ONE action dropdown — "Auto Start Learnify / Pald Earn / Hearnify …" (opens that Mini App with the
     member's own invite), "Share", "Share this post" or "Link". The saved data is unchanged: type + target_app. */
  const BUTTON_TYPES = {
    open_app: ['Auto Start', 'rocket', 'Opens the app with their personal invite link'],
    share_invite: ['Share', 'share', 'Their app invite card · people only'],
    forward: ['Share this post', 'forward', 'This message · people only'],
    link: ['Link', 'link', 'Any https:// address'],
    // Tutorial Page (2026-11-25): opens Pald Earn, Learnify or Hearnify and shows where its tutorials are, or
    // @waizearn_bot's Choose App Tutorial page. Every bot sender understands it.
    tutorial: ['Tutorial Page', 'play', 'Opens the app and shows where its tutorials are'],
    // Ranking Page (2026-11-29): opens Pald Earn, Learnify or Hearnify on its ranking page, or @waizearn_bot's Choose App
    // Ranking page ("Open Rank" under the Sunday ranking pictures).
    ranking: ['Ranking Page', 'trophy', 'Opens the app on its ranking page'],
  };
  const TUTORIAL_APPS = ['paldearn', 'learnify', 'hearnify', 'company'];
  const tutorialName = (a) => a === 'company' ? 'Choose App Tutorial' : appName(a) + ' Tutorial Page';
  const rankingName = (a) => a === 'company' ? 'Choose App Ranking' : appName(a) + ' Ranking Page';
  const targeted = (t) => t === 'tutorial' || t === 'ranking';
  const APP_NAMES = { company: 'Waiz Earn', learnify: 'Learnify', paldearn: 'Pald Earn', hearnify: 'Hearnify', tracearn: 'Tracearn', promoters: 'Promoters' };
  const appName = (slug, label) => APP_NAMES[slug] || label || slug || '';
  function buttons(host, opts = {}) {
    const types = opts.types || Object.keys(BUTTON_TYPES);
    const max = opts.max || 16;
    let list = (opts.value || []).map(normalize);
    let columns = Math.max(1, Math.min(4, Number(opts.columns) || 1));
    function normalize(b) {
      let type = String(b.type || 'link');
      type = { custom: 'link', invite_share: 'share_invite', share: 'share_invite' }[type] || type;
      if (!types.includes(type)) type = types.includes('link') ? 'link' : types[0];
      return { type, text: String(b.text || ''), url: String(b.url || ''), target_app: String(b.target_app || '') };
    }
    function paint() {
      const bots = opts.bots ? opts.bots() : [];
      const selfRaw = typeof opts.self === 'function' ? opts.self() : opts.self;
      const selfName = selfRaw && typeof selfRaw === 'object' ? appName(selfRaw.slug, selfRaw.label) : String(selfRaw || '');
      const action = (b) => types.map((t) => t === 'open_app'
        ? `<option value="open_app|"${b.type === 'open_app' && !b.target_app ? ' selected' : ''}>Auto Start ${esc(selfName || 'this bot\'s app')}</option>`
          + bots.map((x) => `<option value="open_app|${esc(x.slug)}"${b.type === 'open_app' && b.target_app === x.slug ? ' selected' : ''}>Auto Start ${esc(appName(x.slug, x.label))}</option>`).join('')
        : targeted(t)
          ? TUTORIAL_APPS.map((a) => `<option value="${t}|${a}"${b.type === t && b.target_app === a ? ' selected' : ''}>${esc(t === 'ranking' ? rankingName(a) : tutorialName(a))}</option>`).join('')
          : `<option value="${t}|"${b.type === t ? ' selected' : ''}>${esc(BUTTON_TYPES[t][0])}</option>`).join('');
      host.innerHTML = `
        <div class="cm-sec"><span>${ico('grid')}Buttons <em class="cm-count">${list.length}/${max}</em></span>
          ${opts.noColumns ? '' : `<span class="cm-seg" data-cols role="radiogroup" aria-label="Buttons per row">${[1, 2, 3, 4].map((n) => `<button type="button" data-c="${n}" class="${columns === n ? 'on' : ''}" title="${n} per row">${cols(n)}</button>`).join('')}</span>`}</div>
        <div class="cm-btns">${list.length ? list.map((b, i) => `<div class="cm-brow" data-i="${i}">
          <span class="cm-bico" title="${esc(BUTTON_TYPES[b.type][0])}">${ico(BUTTON_TYPES[b.type][1])}</span>
          <input data-k="text" maxlength="64" value="${esc(b.text)}" placeholder="Button label" aria-label="Button ${i + 1} label">
          <select data-k="action" aria-label="Button ${i + 1} action">${action(b)}</select>
          ${b.type === 'link' ? `<input data-k="url" value="${esc(b.url)}" placeholder="https://…" aria-label="Button ${i + 1} link" inputmode="url" spellcheck="false">`
            : `<span class="cm-bnote">${esc(BUTTON_TYPES[b.type][2])}</span>`}
          <span class="cm-bmove"><button type="button" data-m="-1" ${i === 0 ? 'disabled' : ''} aria-label="Move up">${ico('up')}</button><button type="button" data-m="1" ${i === list.length - 1 ? 'disabled' : ''} aria-label="Move down">${ico('down')}</button></span>
          <button type="button" class="cm-ib danger" data-del aria-label="Remove button">${ico('x')}</button></div>`).join('') : '<p class="cm-empty sm">No buttons — the message is sent without any.</p>'}</div>
        <div class="cm-btn-add">${types.map((t) => `<button type="button" class="cm-chip" data-add="${t}" ${list.length >= max ? 'disabled' : ''}>${ico(BUTTON_TYPES[t][1])}${esc(BUTTON_TYPES[t][0])}</button>`).join('')}</div>`;
      host.querySelectorAll('[data-c]').forEach((b) => b.onclick = () => { columns = Number(b.dataset.c); changed(true); });
      host.querySelectorAll('.cm-brow').forEach((row) => {
        const i = Number(row.dataset.i), b = list[i];
        row.querySelectorAll('[data-k]').forEach((input) => input.addEventListener(input.tagName === 'SELECT' ? 'change' : 'input', () => {
          input.classList.remove('cm-bad');
          if (input.dataset.k === 'action') {
            const [t, app] = String(input.value).split('|');
            b.type = BUTTON_TYPES[t] ? t : 'link'; b.target_app = b.type === 'open_app' ? (app || '') : targeted(b.type) ? (TUTORIAL_APPS.includes(app) ? app : (b.type === 'ranking' ? 'company' : TUTORIAL_APPS[0])) : ''; if (b.type !== 'link') b.url = '';
            changed(true);
          } else { b[input.dataset.k] = input.value; changed(false); }
        }));
        row.querySelector('[data-del]').onclick = () => { list.splice(i, 1); changed(true); };
        row.querySelectorAll('[data-m]').forEach((m) => m.onclick = () => { const j = i + Number(m.dataset.m); if (j < 0 || j >= list.length) return; [list[i], list[j]] = [list[j], list[i]]; changed(true); });
      });
      host.querySelectorAll('[data-add]').forEach((b) => b.onclick = () => {
        if (list.length >= max) return;
        const t = b.dataset.add;
        list.push({ type: t, text: { open_app: '🚀 Play now', share_invite: '📤 Share', forward: '📤 Share this', link: '', tutorial: '🎬 Tutorial', ranking: '🏆 Open Rank' }[t] || '', url: '', target_app: t === 'ranking' ? 'company' : t === 'tutorial' ? TUTORIAL_APPS[0] : '' });
        changed(true);
        const rows = host.querySelectorAll('.cm-brow'); rows[rows.length - 1]?.querySelector(t === 'link' ? '[data-k="url"]' : '[data-k="text"]')?.focus();
      });
    }
    function changed(repaint) { if (repaint) paint(); opts.onChange && opts.onChange(); }
    function validate() {
      for (let i = 0; i < list.length; i++) {
        const b = list[i], text = b.text.trim();
        if (!text) return { i, k: 'text', message: `Button ${i + 1} needs a label.` };
        if (b.type === 'link' && !/^https:\/\/\S+$/i.test(b.url.trim())) return { i, k: 'url', message: `Button ${i + 1} ("${text.slice(0, 24)}") needs an https:// link.` };
      }
      return null;
    }
    function mark(err) {
      const el = host.querySelector(`.cm-brow[data-i="${err.i}"] [data-k="${err.k}"]`);
      if (el) { el.classList.add('cm-bad'); el.focus(); el.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    }
    paint();
    return {
      get: () => list.map((b) => ({ type: b.type, text: b.text.trim(), url: b.type === 'link' ? b.url.trim() : '', target_app: b.type === 'open_app' || targeted(b.type) ? b.target_app : '' })),
      set(v, c) { list = (v || []).map(normalize); if (c) columns = Math.max(1, Math.min(4, Number(c) || 1)); paint(); },
      columns: () => columns, validate, mark, repaint: paint,
    };
  }

  /* ------------------------------------------------------------ media picker */
  function mediaPicker(host, opts = {}) {
    const max = opts.max || 5;
    const accept = opts.accept || 'image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime';
    const imageMb = opts.imageMb || 10, videoMb = opts.videoMb || 25;
    // opts.live: offer the live ranking pictures (2026-11-29). A live item sits with the saved ones as
    // {url: 'live:rank:<app>', path: 'live:rank:<app>', kind: 'image', live: '<app>'} — editors keep url or path as usual.
    const asLive = (m) => { const app = m ? (liveApp(m.path) || liveApp(m.url)) : ''; return app ? Object.assign({}, m, { url: 'live:rank:' + app, path: 'live:rank:' + app, kind: 'image', live: app }) : m; };
    let saved = (opts.saved || []).slice(0, max).map(asLive);   // [{url, kind}]
    let files = [];                                 // [{file, url(blob), kind}]
    let extra = {};                                 // named generated files {key: {file,url,kind,label}}
    const input = document.createElement('input');
    input.type = 'file'; input.accept = accept; input.multiple = true; input.hidden = true;
    host.after(input);
    const count = () => saved.length + files.length + Object.keys(extra).length;
    function kindOf(f) { return /^video\//i.test(f.type) ? 'video' : 'image'; }
    function add(list) {
      const problems = [];
      for (const f of list) {
        if (count() >= max) { problems.push(`Up to ${max} files.`); break; }
        if (!new RegExp('^(' + accept.split(',').map((a) => a.trim().replace('/', '\\/').replace('*', '.*')).join('|') + ')$', 'i').test(f.type)) { problems.push(`${f.name}: that file type is not accepted.`); continue; }
        const k = kindOf(f), cap = k === 'video' ? videoMb : imageMb;
        if (f.size > cap * 1048576) { problems.push(`${f.name}: ${k === 'video' ? 'videos' : 'images'} can be up to ${cap} MB.`); continue; }
        files.push({ file: f, url: URL.createObjectURL(f), kind: k });
      }
      paint(); opts.onChange && opts.onChange();
      if (problems.length) toast('warn', 'Some files were skipped', problems.join(' '));
    }
    function paint() {
      const all = [
        ...saved.map((m, i) => m.live
          ? ({ src: liveSrc(m.path), kind: 'image', pool: 's', key: i, label: LIVE_RANKS[m.live].label + ' · Live — ' + liveNote(m.live), rank: m.live })
          : ({ src: m.url, kind: m.kind || (/\.(mp4|mov|webm)(\?|$)/i.test(m.url) ? 'video' : 'image'), pool: 's', key: i, label: String(m.url).split('/').pop() })),
        ...files.map((m, i) => ({ src: m.url, kind: m.kind, pool: 'f', key: i, label: m.file.name })),
        ...Object.entries(extra).map(([k, m]) => ({ src: m.url, kind: m.kind, pool: 'x', key: k, label: m.label || m.file.name, live: true })),
      ];
      const liveRow = opts.live ? `<div class="cm-mlive"><span class="cm-mlive-h">${ico('trophy')}Live ranking image <em>drawn with the latest ranking when it is sent</em></span>
        <div class="cm-mlive-row">${Object.entries(LIVE_RANKS).map(([app, t]) => { const on = saved.some((m) => m.live === app);
          return `<button type="button" class="cm-chip cm-live-chip${on ? ' on' : ''}" data-live="${app}" aria-pressed="${on}"${!on && all.length >= max ? ' disabled' : ''} title="${on ? 'Added — click to remove' : 'Add this live picture'}">${ico(on ? 'check' : 'plus')}${esc(t.label)} <b>Live</b></button>`; }).join('')}</div>${liveWarn()}</div>` : '';
      host.innerHTML = `<div class="cm-sec"><span>${ico('image')}Media <em class="cm-count">${all.length}/${max}</em></span><em>Images ≤${imageMb} MB · videos ≤${videoMb} MB</em></div>
        <div class="cm-mgrid">${all.map((m) => `<figure class="cm-mtile${m.rank ? ' is-rank' : ''}" title="${esc(m.label)}">${m.kind === 'video' ? `<video src="${esc(m.src)}" muted playsinline preload="metadata"></video><i class="cm-mtile-k">${ico('play')}</i>` : `<img src="${esc(m.src)}" alt="">`}
          ${m.rank ? '<i class="cm-mtile-badge">LIVE</i>' : ''}${m.rank && LIVE_BUSY[m.rank] ? `<i class="cm-mtile-busy">${ico('sync')}Drawing…</i>` : ''}${m.live ? `<i class="cm-mtile-live">${ico('sparkle')}</i>` : ''}<button type="button" class="cm-mtile-x" data-rm="${m.pool}:${esc(String(m.key))}" aria-label="Remove">${ico('x')}</button></figure>`).join('')}
          ${all.length < max ? `<button type="button" class="cm-mtile add" data-pick>${ico('upload')}<span>Add</span></button>` : ''}</div>${liveRow}`;
      host.querySelector('[data-pick]')?.addEventListener('click', () => { input.value = ''; input.click(); });
      host.querySelectorAll('[data-live]').forEach((b) => b.onclick = () => {
        const app = b.dataset.live, at = saved.findIndex((m) => m.live === app);
        if (at >= 0) saved.splice(at, 1);
        else if (count() >= max) { toast('warn', 'Media is full', `Up to ${max} files — remove one first.`); return; }
        else saved.push(asLive({ path: 'live:rank:' + app }));
        paint(); opts.onChange && opts.onChange();
      });
      host.querySelectorAll('[data-rm]').forEach((b) => b.onclick = () => {
        const [pool, key] = b.dataset.rm.split(':');
        if (pool === 's') saved.splice(Number(key), 1);
        else if (pool === 'f') { URL.revokeObjectURL(files[Number(key)].url); files.splice(Number(key), 1); }
        else { URL.revokeObjectURL(extra[key].url); delete extra[key]; opts.onExtraRemoved && opts.onExtraRemoved(key); }
        paint(); opts.onChange && opts.onChange();
      });
      const zone = host.querySelector('.cm-mgrid');
      zone.addEventListener('dragover', (e) => { e.preventDefault(); zone.classList.add('over'); });
      zone.addEventListener('dragleave', () => zone.classList.remove('over'));
      zone.addEventListener('drop', (e) => { e.preventDefault(); zone.classList.remove('over'); add([...(e.dataTransfer?.files || [])]); });
    }
    input.addEventListener('change', () => add([...(input.files || [])]));
    // Live pictures: know the newest real ones now, and repaint when one has been drawn (while this picker is on screen).
    if (opts.live) {
      liveList().then(() => { if (host.isConnected && saved.some((m) => m.live)) paint(); });
      const watch = () => { if (!host.isConnected) { liveWatch.delete(watch); return; } if (saved.some((m) => m.live)) paint(); };
      liveWatch.add(watch);
    }
    paint();
    return {
      saved: () => saved.slice(), files: () => [...files.map((m) => m.file), ...Object.values(extra).map((m) => m.file)].slice(0, Math.max(0, max - saved.length)),
      count, first: () => {
        const s = saved[0]; if (s) return { src: s.live ? liveSrc(s.path) : s.url, kind: s.kind || 'image' };
        const f = files[0] || Object.values(extra)[0]; return f ? { src: f.url, kind: f.kind } : null;
      },
      setExtra(key, file, label) { if (extra[key]) URL.revokeObjectURL(extra[key].url); if (file) extra[key] = { file, url: URL.createObjectURL(file), kind: kindOf(file), label }; else delete extra[key]; paint(); opts.onChange && opts.onChange(); },
      hasExtra: (key) => !!extra[key],
      reset(list) { files.forEach((m) => URL.revokeObjectURL(m.url)); Object.values(extra).forEach((m) => URL.revokeObjectURL(m.url)); saved = (list || []).slice(0, max).map(asLive); files = []; extra = {}; paint(); },
    };
  }

  /* ------------------------------------------------------------ Telegram preview */
  function preview(host, d) {
    const label = d.label || 'Bot', username = d.username || 'bot';
    const fill = (s) => esc(s).replace(/\n/g, '<br>');
    const media = d.media ? (d.media.kind === 'video' ? `<video src="${esc(d.media.src)}" muted playsinline preload="metadata"></video>` : `<img src="${esc(d.media.src)}" alt="">`) : '';
    const more = d.mediaCount > 1 ? `<span class="cm-ph-album">${ico('layers')}${d.mediaCount}</span>` : '';
    const btns = (d.buttons || []).filter((b) => String(b.text || '').trim());
    host.innerHTML = `<div class="cm-ph-head">${logo(d.slug || '', label, 'sm')}<span><b>${esc(label)}</b><small>${esc(d.context || ('@' + username))}</small></span></div>
      <div class="cm-ph-chat">
        ${d.command ? `<div class="cm-ph-out">${esc(d.command)}</div>` : ''}
        <div class="cm-ph-in">${media ? `<div class="cm-ph-media">${media}${more}</div>` : ''}
          <div class="cm-ph-text">${d.title ? `<b>${d.titleHtml ? d.title : fill(d.title)}</b>` : (d.title === null ? '' : '<b class="ghost">Title</b>')}${d.body ? (d.title === null ? '' : '<br><br>') + (d.bodyHtml ? d.body : fill(d.body)) : ''}<span class="cm-ph-time">${esc(d.time || '12:00')}</span></div></div>
        ${btns.length ? `<div class="cm-ph-kb" style="--cols:${Math.max(1, Math.min(4, Number(d.columns) || 1))}">${btns.map((b) => `<span title="${esc((BUTTON_TYPES[b.type] || ['Link'])[0])}">${esc(b.text)}${ico(b.type === 'share_invite' || b.type === 'forward' ? 'forward' : 'ext')}</span>`).join('')}</div>` : ''}
        ${d.navigationButtons?.length ? `<div class="cm-ph-kb" style="--cols:2">${d.navigationButtons.map((b) => `<span title="${esc(b.url)}">${esc(b.text)}${ico('ext')}</span>`).join('')}</div>` : ''}
      </div>${d.note ? `<div class="cm-ph-off">${ico(d.noteIcon || 'info')}${esc(d.note)}</div>` : ''}`;
    bindLogos(host);
  }

  /* ------------------------------------------------------------ misc */
  /* Public names are masked the same way as shared/public-names.php — a name
     drawn into a channel post or an image is read by everyone. */
  function maskName(name) {
    const raw = String(name == null ? '' : name).trim();
    if (!raw) return 'user';
    const at = raw.startsWith('@') ? '@' : '';
    const body = [...(at ? raw.slice(1) : raw)];
    if (body.length === 0) return at + 'user';
    if (body.length <= 2) return at + body[0] + '*';
    return at + body[0] + '*'.repeat(Math.max(1, Math.min(8, body.length - 2))) + body[body.length - 1];
  }

  function status(el, type, text) { if (!el) return; el.className = 'cm-msg' + (type ? ' ' + type : ''); el.textContent = text || ''; }
  const when = (s) => { if (!s) return ''; const d = new Date(String(s).replace(' ', 'T')); return isNaN(d) ? String(s) : d.toLocaleString(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }); };
  const ago = (s) => { const d = new Date(String(s || '').replace(' ', 'T')); if (isNaN(d)) return ''; const m = Math.round((Date.now() - d) / 60000); return m < 1 ? 'just now' : m < 60 ? m + ' min ago' : m < 1440 ? Math.round(m / 60) + ' h ago' : Math.round(m / 1440) + ' d ago'; };

  window.CM = { esc, nf, ico, I, cols, configure, logo, bindLogos, media, api, must, legacy, run, confirm, toast, modal, seg, buttons, mediaPicker, preview, status, when, ago, maskName, BUTTON_TYPES,
    LIVE_RANKS, liveApp, liveSrc, liveCard, liveNote, liveWarn, liveEnsure, dateToken, weekToken, dateWords };
})();

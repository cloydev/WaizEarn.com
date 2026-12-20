/* =============================================================================
   Waiz Visual Tutorials (owner, 2026-11-25).

   A Tutorials page in every app (Settings › Tutorial): cards that drop down a 4:3 "video" made only of CSS
   animation — the app's real screens on a phone, a camera that zooms in and out of them, a finger that points
   and taps, counters and bars that fill. The video plays, pauses and seeks like a video. Captions follow the
   player's app language (Tagalog for a Filipino player, basic English otherwise); the dashboard plays the same
   tutorials with English subtitles, an intro and an outro (window.WaizTutor.studio).

   A tutorial is data (shared/tutorials/tut-<app>.js):
     { id, icon, title:{en,fil,…}, sub:{…}, scenes:[{
         d: seconds, enter:'fade'|'push'|'pop'|'sheet'|'none', face:(k)=>html, cap:{en,fil,…},
         cam:[[t, x, y, zoom]…]   camera (x,y = the point of the screen to centre; zoom 1 = the whole phone)
         tap:[[t, x, y]…]         the finger arrives and taps at t
         drag:[[t0, t1, x0, y0, x1, y1]…]
         ring:[[t0, t1, x, y, w, h]…]  a glowing frame around something
         fx:{ key:[[t, 'css', ease?]…] }  any element with data-k="key" in the face
         sw:{ key:[[t, 'text']…] }       text that changes (counters) — <span data-sw="key"></span> in the face
         float:[[t, x, y, 'text']…]       a reward that rises and fades
         confetti:t }] }
   Screen coordinates are the app area below Telegram's bar: 360 × 676.
   ========================================================================== */
(function () {
  'use strict';
  if (window.WaizTutor) return;

  var SRC = (document.currentScript && document.currentScript.src) || '';
  var ROOT = SRC ? new URL('../../', SRC).href : '/';
  var APPS = {}, ORDER = ['paldearn', 'learnify', 'hearnify', 'tracearn'];
  var LANGS = [['en', 'English'], ['fil', 'Tagalog'], ['id', 'Bahasa Indonesia'], ['th', 'ไทย'], ['ms', 'Bahasa Melayu'], ['vi', 'Tiếng Việt']];
  var CW = 640, CH = 480, GW = 380, GH = 760, BEZ = 10, TOP = 64, S0 = 456 / GH;
  var pid = 0, players = [], langOverride = '';

  var UI = {
    en: { title: 'Tutorials', sub: 'Watch how {app} works', start: 'Start here', steps: '{n} steps', back: 'Back', lang: 'Caption language',
          play: 'Play', pause: 'Pause', replay: 'Replay', open: 'Open video', close: 'Close video', step: 'Step {n}' },
    fil: { title: 'Mga Tutorial', sub: 'Panoorin kung paano gumagana ang {app}', start: 'Simulan dito', steps: '{n} hakbang', back: 'Bumalik', lang: 'Wika ng caption',
          play: 'I-play', pause: 'I-pause', replay: 'Ulitin', open: 'Buksan ang video', close: 'Isara ang video', step: 'Hakbang {n}' },
    id: { title: 'Tutorial', sub: 'Lihat cara kerja {app}', start: 'Mulai di sini', steps: '{n} langkah', back: 'Kembali', lang: 'Bahasa teks',
          play: 'Putar', pause: 'Jeda', replay: 'Ulangi', open: 'Buka video', close: 'Tutup video', step: 'Langkah {n}' },
    th: { title: 'บทแนะนำ', sub: 'ดูว่า {app} ทำงานอย่างไร', start: 'เริ่มที่นี่', steps: '{n} ขั้นตอน', back: 'กลับ', lang: 'ภาษาคำบรรยาย',
          play: 'เล่น', pause: 'หยุดชั่วคราว', replay: 'เล่นอีกครั้ง', open: 'เปิดวิดีโอ', close: 'ปิดวิดีโอ', step: 'ขั้นที่ {n}' },
    ms: { title: 'Tutorial', sub: 'Lihat cara {app} berfungsi', start: 'Mula di sini', steps: '{n} langkah', back: 'Kembali', lang: 'Bahasa sari kata',
          play: 'Main', pause: 'Jeda', replay: 'Ulang', open: 'Buka video', close: 'Tutup video', step: 'Langkah {n}' },
    vi: { title: 'Hướng dẫn', sub: 'Xem {app} hoạt động thế nào', start: 'Bắt đầu tại đây', steps: '{n} bước', back: 'Quay lại', lang: 'Ngôn ngữ phụ đề',
          play: 'Phát', pause: 'Tạm dừng', replay: 'Xem lại', open: 'Mở video', close: 'Đóng video', step: 'Bước {n}' }
  };

  var SVG = {
    back: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>',
    chev: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>',
    play: '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.4-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5Z"/></svg>',
    pause: '<svg viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="5" width="4.2" height="14" rx="1.3"/><rect x="13.8" y="5" width="4.2" height="14" rx="1.3"/></svg>',
    replay: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12a8 8 0 1 0 2.4-5.7"/><path d="M4 4v5h5"/></svg>',
    full: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg>',
    // Material "touch_app" glyph (Apache 2.0): a finger with its touch halo; the fingertip is at (11.5, 5).
    finger: '<svg viewBox="0 0 24 24"><path fill="#fff" stroke="rgba(10,12,30,.75)" stroke-width=".9" stroke-linejoin="round" d="M9 11.24V7.5C9 6.12 10.12 5 11.5 5S14 6.12 14 7.5v3.74c1.21-.81 2-2.18 2-3.74C16 5.01 13.99 3 11.5 3S7 5.01 7 7.5c0 1.56.79 2.93 2 3.74zm9.84 4.63l-4.54-2.26c-.17-.07-.35-.11-.54-.11H13v-6c0-.83-.67-1.5-1.5-1.5S10 6.67 10 7.5v10.74l-3.43-.72c-.08-.01-.15-.03-.24-.03-.31 0-.59.13-.79.33l-.79.8 4.94 4.94c.27.27.65.44 1.06.44h6.79c.75 0 1.33-.55 1.44-1.28l.75-5.27c.01-.07.02-.14.02-.2 0-.62-.38-1.16-.91-1.38z"/></svg>'
  };

  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function fmt(s, v) { return String(s).replace(/\{(\w+)\}/g, function (_, k) { return v && v[k] != null ? v[k] : ''; }); }
  function pick(obj, lang) { if (obj == null) return ''; if (typeof obj === 'string') return obj; return obj[lang] || obj.en || ''; }
  function ui(lang, key, v) { return fmt((UI[lang] || UI.en)[key] || UI.en[key] || key, v); }
  function asset(path) { return /^(https?:|data:|\/)/.test(path) ? path : ROOT + path; }
  function mmss(t) { t = Math.max(0, Math.round(t)); return Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0'); }

  /* The player's language: the app's own UI language (each app already picks it from the country and Telegram —
     a Filipino player's app is in Tagalog), then Telegram's; anything else is basic English. */
  function detectLang() {
    if (langOverride) return langOverride;
    var map = { en: 'en', fil: 'fil', tl: 'fil', tagalog: 'fil', id: 'id', in: 'id', th: 'th', ms: 'ms', vi: 'vi' };
    var cands = [];
    try { cands.push(String(localStorage.getItem('waiz-tutor-lang') || '')); } catch (_) {}
    cands.push(String(document.documentElement.getAttribute('lang') || ''));
    try { cands.push(String(window.Telegram.WebApp.initDataUnsafe.user.language_code || '')); } catch (_) {}
    for (var i = 0; i < cands.length; i++) {
      var c = cands[i].toLowerCase().split(/[-_]/)[0];
      if (c && map[c]) return map[c];
    }
    return 'en';
  }

  /* ------------------------------------------------------------------ keyframes */
  function Sheet(T, prefix) { this.T = T; this.prefix = prefix; this.n = 0; this.css = []; this.els = []; }
  Sheet.prototype.anim = function (el, keys) {
    if (!el || !keys || !keys.length) return;
    keys = keys.slice().sort(function (a, b) { return a[0] - b[0]; });
    var T = this.T, name = this.prefix + (++this.n), out = '@keyframes ' + name + '{';
    var pct = function (t) { return (Math.max(0, Math.min(T, t)) / T * 100).toFixed(4) + '%'; };
    if (keys[0][0] > 0) out += '0%{' + keys[0][1] + '}';
    var seen = {};
    keys.forEach(function (k) {
      var p = pct(k[0]);
      while (seen[p]) p = (parseFloat(p) + 0.0005).toFixed(4) + '%';   // a repeated time becomes a jump, never a merge
      seen[p] = 1;
      out += p + '{' + k[1] + (k[2] ? ';animation-timing-function:' + k[2] : '') + '}';
    });
    if (keys[keys.length - 1][0] < T) out += '100%{' + keys[keys.length - 1][1] + '}';
    this.css.push(out + '}');
    el.style.animation = name + ' ' + T + 's linear 0s 1 normal both';
    this.els.push(el);
  };

  var EASE = 'cubic-bezier(.65,0,.35,1)', OUT = 'cubic-bezier(.2,.8,.2,1)';
  function camCss(x, y, z) {
    var s = S0 * z, tx, ty;
    if (z <= 1.02) { tx = CW / 2 - (GW / 2) * s; ty = CH / 2 - (GH / 2) * s; }
    else { tx = CW / 2 - (x + BEZ) * s; ty = 206 - (y + TOP + BEZ) * s; }
    return 'transform:translate(' + tx.toFixed(1) + 'px,' + ty.toFixed(1) + 'px) scale(' + s.toFixed(4) + ')';
  }
  function fingerCss(x, y, s, o) { return 'transform:translate(' + x + 'px,' + (y + TOP) + 'px) scale(' + s + ');opacity:' + o; }

  /* ------------------------------------------------------------------ one video */
  function Player(app, tut, opts) {
    var self = this;
    opts = opts || {};
    this.id = ++pid; this.app = app; this.tut = tut; this.lang = opts.lang || detectLang(); this.studio = !!opts.studio;
    var A = APPS[app];
    var intro = this.studio ? 2.4 : 0, outro = this.studio ? 2.8 : 0;
    var scenes = tut.scenes, starts = [], t = intro;
    scenes.forEach(function (s) { starts.push(t); t += s.d; });
    var T = this.T = t + outro;
    this.starts = starts; this.intro = intro;
    var sh = new Sheet(T, 'wtu' + this.id + '_');

    var root = this.root = document.createElement('div');
    root.className = 'wtu-player' + (this.studio ? ' wtu-subs' : '');
    root.innerHTML = '<div class="wtu-screen" role="button" tabindex="0" aria-label="' + esc(ui(this.lang, 'play')) + '"><div class="wtu-canvas">' +
      '<div class="wtu-brand"><img alt="" src="' + esc(asset(A.logo)) + '"><span>' + esc(A.name) + '</span></div><div class="wtu-chap"></div>' +
      '<div class="wtu-cam"><div class="wtu-device"></div><div class="wtu-glass"><div class="wtu-island"></div>' +
      '<div class="wtu-tg"><span>✕ Close</span><b>' + esc(A.name) + '</b><span>⋯</span></div></div></div>' +
      '<div class="wtu-caps' + (this.studio ? ' wtu-subs' : '') + '"></div><i class="wtu-clock"></i></div>' +
      '<button type="button" class="wtu-big" aria-label="' + esc(ui(this.lang, 'play')) + '">' + SVG.play + '</button></div>' +
      '<div class="wtu-bar"><button type="button" class="wtu-pp" aria-label="' + esc(ui(this.lang, 'play')) + '">' + SVG.play + '</button>' +
      '<div class="wtu-track" role="slider" tabindex="0" aria-valuemin="0" aria-valuemax="' + Math.round(T) + '" aria-valuenow="0"><i class="wtu-fill"></i><i class="wtu-knob"></i></div>' +
      '<span class="wtu-time">0:00 / ' + mmss(T) + '</span><button type="button" class="wtu-re" aria-label="' + esc(ui(this.lang, 'replay')) + '">' + SVG.replay + '</button>' +
      (this.studio ? '<button type="button" class="wtu-cc" aria-pressed="true" aria-label="Subtitles">CC</button><button type="button" class="wtu-fs" aria-label="Full screen">' + SVG.full + '</button>' : '') + '</div>';
    var q = function (s) { return root.querySelector(s); };
    var canvas = this.canvas = q('.wtu-canvas'), cam = q('.wtu-cam'), glass = q('.wtu-glass'), caps = q('.wtu-caps'), chap = q('.wtu-chap');
    root.classList.add('wtu-th-' + A.theme);

    /* The keyframes are composed once the player is in the page: taps, rings, camera targets and floating rewards
       may name an element of the face (data-k="…"), and its real position on the screen is measured here. */
    var compose = function () {
    var camKeys = [], actions = [];
    var measure = function (layer, key) {
      var el = layer.querySelector('[data-k="' + key + '"]'), scr = layer.firstChild;
      if (!el) return { x: 180, y: 338, w: 0, h: 0, r: 12 };
      var rad = parseFloat(getComputedStyle(el).borderTopLeftRadius) || 12, x = 0, y = 0, n = el;
      while (n && n !== scr) { x += n.offsetLeft; y += n.offsetTop; n = n.offsetParent; }
      if (n === scr) return { x: x, y: y, w: el.offsetWidth, h: el.offsetHeight, r: rad };
      var a = el.getBoundingClientRect(), b = scr.getBoundingClientRect(), k = b.width / 360 || 1;
      return { x: (a.left - b.left) / k, y: (a.top - b.top) / k, w: a.width / k, h: a.height / k, r: rad };
    };
    var spot = function (layer, v, i) {   // [.., 'key', dx?, dy?] or [.., x, y] — always a point on the screen
      if (typeof v[i] === 'string') { var m = measure(layer, v[i]); return { x: Math.max(12, Math.min(348, Math.round(m.x + m.w / 2 + (+v[i + 1] || 0)))), y: Math.max(12, Math.min(664, Math.round(m.y + m.h / 2 + (+v[i + 2] || 0)))), m: m }; }
      return { x: v[i], y: v[i + 1] };
    };
    scenes.forEach(function (s, i) {
      var S = starts[i], E = S + s.d;
      var layer = document.createElement('div');
      layer.className = 'wtu-scene' + (s.enter === 'sheet' ? ' is-sheet' : '');
      layer.style.zIndex = String(i + 1);
      layer.innerHTML = '<div class="wtu-scr">' + s.face(A.kit, self.lang) + '</div>';
      glass.appendChild(layer);
      var enter = i === 0 ? 'none' : (s.enter || 'fade');
      var from = { fade: 'opacity:0;transform:none', push: 'opacity:1;transform:translateX(100%)', pop: 'opacity:1;transform:translateX(-35%)',
        sheet: 'opacity:1;transform:none', none: 'opacity:1;transform:none' }[enter] || 'opacity:0;transform:none';
      // The first screen is there from the start (under the dashboard's intro card); the others come in at their time.
      var keys = i === 0 ? [[0, 'opacity:1;transform:none']] : [[0, 'opacity:0;transform:none'], [S - 0.001, 'opacity:0;transform:none'],
        [S, from, OUT], [S + (enter === 'none' || enter === 'sheet' ? 0.001 : 0.42), 'opacity:1;transform:none']];
      var last = i === scenes.length - 1;
      if (!last) keys.push([E + 0.45, 'opacity:1;transform:none'], [E + 0.451, 'opacity:0;transform:none']);
      sh.anim(layer, keys);
      if (enter === 'sheet') {
        sh.anim(layer.querySelector('.k-sheet'), [[S, 'transform:translateY(104%)', OUT], [S + 0.5, 'transform:translateY(0)']]);
        sh.anim(layer.querySelector('.k-dim'), [[S, 'opacity:0'], [S + 0.35, 'opacity:1']]);
      }
      // element effects
      Object.keys(s.fx || {}).forEach(function (key) {
        var els = layer.querySelectorAll('[data-k="' + key + '"]');
        var kk = s.fx[key].map(function (f) { return [S + f[0], f[1], f[2]]; });
        for (var e = 0; e < els.length; e++) sh.anim(els[e], kk);
      });
      Object.keys(s.sw || {}).forEach(function (key) {
        var host = layer.querySelector('[data-sw="' + key + '"]'); if (!host) return;
        var vals = s.sw[key];
        host.textContent = '';   // the face's own text is the "no change" fallback; the values replace it here
        host.classList.add('wtu-sw');
        vals.forEach(function (v, j) {
          var span = document.createElement('span'); span.textContent = v[1]; host.appendChild(span);
          var a = S + v[0], b = j + 1 < vals.length ? S + vals[j + 1][0] : T + 1;
          var kk = [[0, 'opacity:0;transform:scale(1)']];
          if (j === 0) kk = [[0, 'opacity:1;transform:scale(1)']];
          else kk.push([a - 0.001, 'opacity:0;transform:scale(1)'], [a, 'opacity:1;transform:scale(1.3)', OUT], [a + 0.3, 'opacity:1;transform:scale(1)']);
          if (b <= T) kk.push([b - 0.001, 'opacity:1;transform:scale(1)'], [b, 'opacity:0;transform:scale(1)']);
          sh.anim(span, kk);
        });
      });
      (s.float || []).forEach(function (f) {
        var keyed = typeof f[1] === 'string', p = keyed ? measure(layer, f[1]) : null;
        var el = document.createElement('b'); el.className = 'k-float'; el.textContent = keyed ? f[2] : f[3];
        el.style.left = (keyed ? p.x + p.w / 2 : f[1]) + 'px'; el.style.top = (keyed ? p.y - 6 : f[2]) + 'px';
        layer.firstChild.appendChild(el);
        var a = S + f[0];
        sh.anim(el, [[a - 0.001, 'opacity:0;transform:translate(-50%,0) scale(.7)'], [a, 'opacity:0;transform:translate(-50%,0) scale(.7)', OUT],
          [a + 0.25, 'opacity:1;transform:translate(-50%,-14px) scale(1.15)'], [a + 1.1, 'opacity:1;transform:translate(-50%,-38px) scale(1)'], [a + 1.5, 'opacity:0;transform:translate(-50%,-52px) scale(1)']]);
      });
      if (s.confetti != null) {
        var cf = document.createElement('i'); cf.className = 'k-confetti'; layer.firstChild.appendChild(cf);
        var c0 = S + s.confetti;
        sh.anim(cf, [[c0 - 0.001, 'opacity:0;background-position:0 -60px,20px -40px,8px -80px,34px -50px'], [c0, 'opacity:1;background-position:0 -60px,20px -40px,8px -80px,34px -50px'],
          [c0 + 1.8, 'opacity:1;background-position:6px 300px,10px 340px,20px 260px,28px 320px'], [c0 + 2.2, 'opacity:0;background-position:8px 380px,8px 420px,22px 330px,26px 400px']]);
      }
      // camera, finger, taps, rings
      // A new screen's first camera move starts after its cross-fade, so the camera glides instead of jumping.
      var lastCam = -1;
      (s.cam && s.cam.length ? s.cam : [[0, 0, 0, 1]]).forEach(function (c, j) {
        var ct = Math.max(c[0], j === 0 && i > 0 ? 0.45 : 0, lastCam + 0.01); lastCam = ct;
        var keyed = typeof c[1] === 'string', p = keyed ? spot(layer, [c[1], 0, 0], 0) : { x: c[1], y: c[2] };
        camKeys.push([S + ct, camCss(p.x, p.y, keyed ? c[2] : c[3]), EASE]);
      });
      (s.tap || []).forEach(function (p) { var q2 = spot(layer, p, 1); actions.push({ t: S + p[0], x: q2.x, y: q2.y }); });
      (s.drag || []).forEach(function (p) { actions.push({ t: S + p[0], t2: S + p[1], x: p[2], y: p[3], x2: p[4], y2: p[5], drag: true }); });
      (s.ring || []).forEach(function (r) {
        var box;
        if (typeof r[2] === 'string') { var m = measure(layer, r[2]), pad = r[3] != null ? r[3] : 5; box = { x: m.x - pad, y: m.y - pad, w: m.w + pad * 2, h: m.h + pad * 2, r: m.r + pad }; }
        else box = { x: r[2] - 4, y: r[3] - 4, w: r[4] + 8, h: r[5] + 8, r: r[6] };
        var el = document.createElement('i'); el.className = 'wtu-ring';
        el.style.left = box.x + 'px'; el.style.top = (box.y + TOP) + 'px'; el.style.width = box.w + 'px'; el.style.height = box.h + 'px';
        if (box.r != null) el.style.borderRadius = box.r + 'px';
        glass.appendChild(el);
        var a = S + r[0], b = S + r[1];
        sh.anim(el, [[a - 0.001, 'opacity:0;transform:scale(1.08)'], [a, 'opacity:0;transform:scale(1.08)', OUT], [a + 0.3, 'opacity:1;transform:scale(1)'],
          [(a + b) / 2, 'opacity:.7;transform:scale(1.02)'], [b, 'opacity:1;transform:scale(1)'], [b + 0.3, 'opacity:0;transform:scale(1)']]);
      });
      // caption
      var capText = self.studio ? (s.sub || pick(s.cap, 'en')) : pick(s.cap, self.lang);
      if (capText) {
        var cap = document.createElement('div'); cap.className = 'wtu-cap'; cap.setAttribute('data-no-i18n', '');
        cap.innerHTML = '<i>' + (i + 1) + '</i><span>' + esc(capText) + '</span>';
        caps.appendChild(cap);
        sh.anim(cap, [[S - 0.001, 'opacity:0;transform:translate(-50%,10px)'], [S + 0.15, 'opacity:0;transform:translate(-50%,10px)', OUT], [S + 0.5, 'opacity:1;transform:translate(-50%,0)'],
          [E - 0.05, 'opacity:1;transform:translate(-50%,0)'], [E + 0.2, 'opacity:0;transform:translate(-50%,-6px)']]);
      }
      var seg = document.createElement('i'); seg.innerHTML = '<b></b>'; chap.appendChild(seg);
      sh.anim(seg.firstChild, [[S, 'transform:scaleX(0)'], [E, 'transform:scaleX(1)']]);
    });
    if (intro) camKeys.unshift([0, camCss(0, 0, 0.82)], [intro - 0.3, camCss(0, 0, 0.82), EASE]);
    if (outro) camKeys.push([T - outro, camCss(0, 0, 1), EASE], [T - outro + 0.6, camCss(0, 0, 0.82)]);
    sh.anim(cam, camKeys);

    // the finger: moves between actions, presses on taps, hides when nothing happens for a while
    actions.sort(function (a, b) { return a.t - b.t; });
    var finger = document.createElement('i'); finger.className = 'wtu-finger'; finger.innerHTML = SVG.finger; glass.appendChild(finger);
    var fk = [[0, fingerCss(180, 600, 1, 0)]], pos = null, free = 0;
    actions.forEach(function (a, i) {
      var arrive = a.t - 0.06, go = Math.max(free + 0.05, arrive - 0.75);
      if (!pos) { fk.push([Math.max(0, go - 0.3), fingerCss(a.x + 46, a.y + 70, 1, 0)], [go, fingerCss(a.x + 46, a.y + 70, 1, 1), EASE]); }
      else fk.push([go, fingerCss(pos.x, pos.y, 1, 1), EASE]);
      fk.push([arrive, fingerCss(a.x, a.y, 1, 1)]);
      if (a.drag) {
        fk.push([a.t, fingerCss(a.x, a.y, 0.86, 1), 'cubic-bezier(.45,.05,.55,.95)'], [a.t2, fingerCss(a.x2, a.y2, 0.86, 1)], [a.t2 + 0.15, fingerCss(a.x2, a.y2, 1, 1)]);
        pos = { x: a.x2, y: a.y2 }; free = a.t2 + 0.15;
      } else {
        fk.push([a.t, fingerCss(a.x, a.y, 0.8, 1)], [a.t + 0.17, fingerCss(a.x, a.y, 1, 1)]);
        pos = { x: a.x, y: a.y }; free = a.t + 0.17;
        var rip = document.createElement('i'); rip.className = 'wtu-rip'; rip.style.left = a.x + 'px'; rip.style.top = (a.y + TOP) + 'px'; glass.appendChild(rip);
        sh.anim(rip, [[a.t - 0.001, 'opacity:0;transform:scale(.2)'], [a.t, 'opacity:.9;transform:scale(.2)', OUT], [a.t + 0.55, 'opacity:0;transform:scale(1.9)']]);
      }
      var next = actions[i + 1];
      if (!next || next.t - free > 1.9) {
        fk.push([free + 0.45, fingerCss(pos.x, pos.y, 1, 1)], [free + 0.8, fingerCss(pos.x + 46, pos.y + 70, 1, 0)]);
        pos = null; free += 0.8;
      }
    });
    sh.anim(finger, fk);

    if (intro || outro) {
      var title = pick(tut.title, 'en');
      var ti = document.createElement('div'); ti.className = 'wtu-title';
      ti.innerHTML = '<img alt="" src="' + esc(asset(A.logo)) + '"><b>' + esc(title) + '</b><small>' + esc(A.name) + ' · Tutorial</small>';
      canvas.appendChild(ti);
      sh.anim(ti, [[0, 'opacity:1;transform:scale(1)'], [intro - 0.45, 'opacity:1;transform:scale(1)', EASE], [intro, 'opacity:0;transform:scale(1.04)']]);
      var to = document.createElement('div'); to.className = 'wtu-title';
      to.innerHTML = '<img alt="" src="' + esc(asset(A.logo)) + '"><b>' + esc(A.outro || ('Open ' + A.name + ' in Telegram')) + '</b><small>' + esc(A.handle || '') + '</small>';
      canvas.appendChild(to);
      sh.anim(to, [[T - outro, 'opacity:0;transform:scale(.97)', OUT], [T - outro + 0.5, 'opacity:1;transform:scale(1)']]);
    }
    sh.anim(q('.wtu-clock'), [[0, 'transform:translateX(0)'], [T, 'transform:translateX(1px)']]);
    var style = document.createElement('style'); style.textContent = sh.css.join('\n'); root.insertBefore(style, root.firstChild);
    self.animated = sh.els;
    };
    this.compose = compose;

    // ---- controls
    this.pos = 0; this.playing = false; this.anims = null; this.jsClock = 0;
    var screen = q('.wtu-screen'), pp = q('.wtu-pp'), big = q('.wtu-big'), track = q('.wtu-track');
    this.ui = { fill: q('.wtu-fill'), knob: q('.wtu-knob'), time: q('.wtu-time'), pp: pp, big: big, track: track };
    starts.forEach(function (s) { var tick = document.createElement('i'); tick.className = 'wtu-tick'; tick.style.left = (s / T * 100) + '%'; if (s > 0.01) track.appendChild(tick); });
    screen.addEventListener('click', function (e) { if (e.target.closest('.wtu-big')) return; self.toggle(); });
    screen.addEventListener('keydown', function (e) { if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); self.toggle(); } });
    big.addEventListener('click', function (e) { e.stopPropagation(); self.toggle(); });
    pp.addEventListener('click', function () { self.toggle(); });
    q('.wtu-re').addEventListener('click', function () { self.seek(0); self.play(); });
    var cc = q('.wtu-cc'); if (cc) cc.addEventListener('click', function () { var on = cc.getAttribute('aria-pressed') !== 'true'; cc.setAttribute('aria-pressed', String(on)); caps.style.visibility = on ? '' : 'hidden'; });
    var fs = q('.wtu-fs'); if (fs) fs.addEventListener('click', function () { var r = screen.requestFullscreen || screen.webkitRequestFullscreen; if (document.fullscreenElement) document.exitFullscreen(); else if (r) r.call(screen); });
    var drag = null;
    var at = function (e) { var r = track.getBoundingClientRect(); return Math.max(0, Math.min(1, ((e.clientX || 0) - r.left) / Math.max(1, r.width))) * T; };
    track.addEventListener('pointerdown', function (e) { drag = { was: self.playing }; self.pause(); self.seek(at(e)); try { track.setPointerCapture(e.pointerId); } catch (_) {} });
    track.addEventListener('pointermove', function (e) { if (drag) self.seek(at(e)); });
    var up = function () { if (!drag) return; var w = drag.was; drag = null; if (w) self.play(); };
    track.addEventListener('pointerup', up); track.addEventListener('pointercancel', up);
    track.addEventListener('keydown', function (e) { if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); self.seek(self.time() + (e.key === 'ArrowRight' ? 2 : -2)); } });
    // the 640 × 480 canvas always fills the 4:3 screen
    var fit = function () { var w = screen.clientWidth || 320; canvas.style.setProperty('--wtu-k', String(w / CW)); };
    if (window.ResizeObserver) new ResizeObserver(fit).observe(screen); else window.addEventListener('resize', fit);
    requestAnimationFrame(fit);
    if (window.IntersectionObserver) new IntersectionObserver(function (en) { en.forEach(function (x) { if (!x.isIntersecting && self.playing) self.pause(); }); }, { threshold: 0.15 }).observe(screen);
    players.push(this);
  }

  Player.prototype.ready = function () {
    if (this.anims) return;
    if (this.compose) { var c = this.compose; this.compose = null; c(); }
    void this.canvas.offsetWidth;
    var list = [];
    try { list = this.root.getAnimations ? this.root.getAnimations({ subtree: true }) : []; } catch (_) { list = []; }
    this.anims = list;
    this.waapi = list.length > 0;
    var clockEl = this.canvas.querySelector('.wtu-clock');
    this.clock = list.filter(function (a) { return a.effect && a.effect.target === clockEl; })[0] || list[0] || null;
    this.apply(0, false);
  };
  /* Every CSS animation of the video is moved together (Web Animations); old WebViews restart them with a negative delay. */
  Player.prototype.apply = function (t, run) {
    var ms = Math.max(0, Math.min(this.T, t)) * 1000;
    if (this.waapi) {
      this.anims.forEach(function (a) { try { a.currentTime = ms; if (run) a.play(); else a.pause(); } catch (_) {} });
    } else {
      this.animated.forEach(function (el) { var n = el.style.animationName; el.style.animationName = 'none'; void el.offsetWidth; el.style.animationName = n; el.style.animationDelay = (-ms / 1000) + 's'; });
      this.canvas.classList.toggle('wtu-paused-all', !run);
      this.jsClock = performance.now() - ms;
    }
    this.pos = ms / 1000;
  };
  Player.prototype.time = function () {
    if (!this.anims) return this.pos;
    if (this.waapi) { var c = this.clock && this.clock.currentTime; return c == null ? this.pos : Math.min(this.T, c / 1000); }
    return this.playing ? Math.min(this.T, (performance.now() - this.jsClock) / 1000) : this.pos;
  };
  Player.prototype.play = function () {
    var self = this;
    this.ready();
    players.forEach(function (p) { if (p !== self && p.playing) p.pause(); });
    var t = this.time(); if (t >= this.T - 0.05) t = 0;
    this.apply(t, true);
    this.playing = true; this.root.classList.add('is-playing');
    this.ui.pp.innerHTML = SVG.pause; this.ui.pp.setAttribute('aria-label', ui(this.lang, 'pause'));
    cancelAnimationFrame(this.raf);
    var loop = function () {
      if (!self.playing) return;
      var now = self.time();
      self.paint(now);
      if (now >= self.T - 0.02) { self.pause(); self.paint(self.T); self.ui.big.innerHTML = SVG.replay; self.ui.big.setAttribute('aria-label', ui(self.lang, 'replay')); return; }
      self.raf = requestAnimationFrame(loop);
    };
    this.ui.big.innerHTML = SVG.play;
    this.raf = requestAnimationFrame(loop);
  };
  Player.prototype.pause = function () {
    if (!this.anims) return;
    var t = this.time();
    this.apply(t, false);
    this.playing = false; this.root.classList.remove('is-playing');
    this.ui.pp.innerHTML = SVG.play; this.ui.pp.setAttribute('aria-label', ui(this.lang, 'play'));
    cancelAnimationFrame(this.raf); this.paint(t);
  };
  Player.prototype.toggle = function () { if (this.playing) this.pause(); else this.play(); };
  Player.prototype.seek = function (t) {
    this.ready();
    t = Math.max(0, Math.min(this.T, t));
    this.apply(t, this.playing);
    this.ui.big.innerHTML = SVG.play;
    this.paint(t);
  };
  Player.prototype.paint = function (t) {
    var f = (t / this.T * 100).toFixed(2) + '%';
    this.ui.fill.style.width = f; this.ui.knob.style.left = f;
    this.ui.time.textContent = mmss(t) + ' / ' + mmss(this.T);
    this.ui.track.setAttribute('aria-valuenow', String(Math.round(t)));
    var idx = 0; for (var i = 0; i < this.starts.length; i++) if (t >= this.starts[i] - 0.01) idx = i;
    if (this.onScene && idx !== this.lastScene) { this.lastScene = idx; this.onScene(idx); }
  };
  Player.prototype.scene = function (i) { this.seek(this.starts[i] || 0); if (!this.playing) this.play(); };
  Player.prototype.destroy = function () { this.pause(); var i = players.indexOf(this); if (i >= 0) players.splice(i, 1); };

  document.addEventListener('visibilitychange', function () { if (document.hidden) players.forEach(function (p) { if (p.playing) p.pause(); }); });

  /* ------------------------------------------------------------------ the list of tutorials (page and dashboard) */
  function list(host, app, opts) {
    opts = opts || {};
    var A = APPS[app]; if (!A) return null;
    var lang = opts.lang || detectLang(), made = {};
    host.innerHTML = '';
    A.list.forEach(function (tut, i) {
      var card = document.createElement('article'); card.className = 'wtu-card'; card.setAttribute('data-tut', tut.id);
      var dur = tut.scenes.reduce(function (n, s) { return n + s.d; }, 0) + (opts.studio ? 5.2 : 0);
      card.innerHTML = '<button type="button" class="wtu-row" aria-expanded="false"><span class="wtu-ic"><img alt="" src="' + esc(asset(tut.icon || A.logo)) + '"></span>' +
        '<span class="wtu-tt"><b>' + esc(pick(tut.title, opts.studio ? 'en' : lang)) + (i === 0 && !opts.studio ? '<span class="wtu-tag">' + esc(ui(lang, 'start')) + '</span>' : '') + '</b>' +
        '<small>' + esc(mmss(dur)) + ' · ' + esc(pick(tut.sub, opts.studio ? 'en' : lang) || ui(lang, 'steps', { n: tut.scenes.length })) + '</small></span><span class="wtu-chev">' + SVG.chev + '</span></button>' +
        '<div class="wtu-drop"><div class="wtu-drop-in"></div></div>';
      host.appendChild(card);
      card.querySelector('.wtu-row').addEventListener('click', function () { toggle(card, tut, !card.classList.contains('is-open')); });
    });
    function toggle(card, tut, open) {
      if (open) host.querySelectorAll('.wtu-card.is-open').forEach(function (c) { if (c !== card) toggle(c, null, false); });
      card.classList.toggle('is-open', open);
      card.querySelector('.wtu-row').setAttribute('aria-expanded', String(open));
      var id = card.getAttribute('data-tut'), p = made[id];
      if (open && !p) {
        tut = tut || A.list.filter(function (x) { return x.id === id; })[0];
        p = made[id] = new Player(app, tut, { lang: lang, studio: opts.studio });
        var inner = card.querySelector('.wtu-drop-in'); inner.appendChild(p.root);
        p.ready();   // measured and composed now that it is laid out, so its first frame shows at once
        var steps = document.createElement('ol'); steps.className = 'wtu-steps';
        tut.scenes.forEach(function (s, i) {
          var li = document.createElement('li');
          li.innerHTML = '<button type="button"><i>' + (i + 1) + '</i><span data-no-i18n>' + esc(opts.studio ? (s.sub || pick(s.cap, 'en')) : pick(s.cap, lang)) + '</span></button>';
          li.firstChild.addEventListener('click', function () { p.scene(i); });
          steps.appendChild(li);
        });
        inner.appendChild(steps);
        p.onScene = function (i) { steps.querySelectorAll('button').forEach(function (b, j) { b.classList.toggle('is-now', j === i); }); };
      }
      if (p) { if (open) { setTimeout(function () { p.play(); }, 380); setTimeout(function () { try { card.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } catch (_) {} }, 450); } else p.pause(); }
    }
    if (opts.focus) {
      var card = host.querySelector('[data-tut="' + opts.focus + '"]') || host.querySelector('.wtu-card');
      if (card) setTimeout(function () { toggle(card, null, true); }, 250);
    }
    return { toggle: toggle, stop: function () { Object.keys(made).forEach(function (k) { made[k].pause(); }); } };
  }

  /* ------------------------------------------------------------------ the in-app page */
  var openLayer = null;
  function open(app, opts) {
    opts = opts || {};
    var A = APPS[app]; if (!A) return false;
    if (openLayer) close();
    var lang = detectLang();
    var d = document.createElement('dialog');
    d.className = 'wtu-layer wtu-th-' + A.theme;
    d.setAttribute('aria-label', ui(lang, 'title'));
    d.innerHTML = '<header class="wtu-head"><button type="button" class="wtu-back" aria-label="' + esc(ui(lang, 'back')) + '">' + SVG.back + '</button>' +
      '<div class="wtu-htxt"><b data-no-i18n>' + esc(ui(lang, 'title')) + '</b><small data-no-i18n>' + esc(ui(lang, 'sub', { app: A.name })) + '</small></div>' +
      '<button type="button" class="wtu-lang" aria-haspopup="true" aria-label="' + esc(ui(lang, 'lang')) + '" data-no-i18n>' + esc(lang.toUpperCase()) + '</button></header>' +
      '<div class="wtu-langs" role="menu" hidden data-no-i18n></div><div class="wtu-list"></div>';
    document.body.appendChild(d);
    var listEl = d.querySelector('.wtu-list'), menu = d.querySelector('.wtu-langs'), langBtn = d.querySelector('.wtu-lang');
    var ctrl = list(listEl, app, { lang: lang, focus: opts.focus || (opts.start ? A.list[0].id : '') });
    LANGS.forEach(function (l) {
      var b = document.createElement('button'); b.type = 'button'; b.setAttribute('role', 'menuitemradio'); b.setAttribute('aria-checked', String(l[0] === lang)); b.textContent = l[1];
      b.addEventListener('click', function () {
        try { localStorage.setItem('waiz-tutor-lang', l[0]); } catch (_) {}
        langOverride = l[0];
        var openCard = listEl.querySelector('.wtu-card.is-open'), focus = openCard ? openCard.getAttribute('data-tut') : '';
        var keep = openLayer && openLayer.onClose;
        close(); open(app, { focus: focus, onClose: keep });
      });
      menu.appendChild(b);
    });
    langBtn.addEventListener('click', function (e) { e.stopPropagation(); menu.hidden = !menu.hidden; });
    d.addEventListener('click', function (e) { if (!menu.hidden && !e.target.closest('.wtu-langs,.wtu-lang')) menu.hidden = true; });
    d.querySelector('.wtu-back').addEventListener('click', close);
    d.addEventListener('cancel', function (e) { e.preventDefault(); close(); });
    try { d.showModal(); } catch (_) { d.setAttribute('open', ''); }
    document.documentElement.classList.add('wtu-open');
    // Telegram's back button closes the page while it is open (and goes back to its old state after).
    var bb = null, onBack = function () { close(); };
    try { var W = window.Telegram && window.Telegram.WebApp; if (W && W.BackButton && W.isVersionAtLeast && W.isVersionAtLeast('6.1')) { bb = { W: W, was: !!W.BackButton.isVisible }; W.BackButton.onClick(onBack); W.BackButton.show(); } } catch (_) { bb = null; }
    openLayer = { el: d, ctrl: ctrl, bb: bb, onBack: onBack, app: app, onClose: opts.onClose };
    return true;
  }
  function close() {
    var L = openLayer; if (!L) return;
    openLayer = null;
    try { L.ctrl && L.ctrl.stop(); } catch (_) {}
    players.slice().forEach(function (p) { if (L.el.contains(p.root)) p.destroy(); });
    try { if (L.bb) { L.bb.W.BackButton.offClick(L.onBack); if (!L.bb.was) L.bb.W.BackButton.hide(); } } catch (_) {}
    try { L.el.close(); } catch (_) {}
    L.el.remove();
    document.documentElement.classList.remove('wtu-open');
    if (typeof L.onClose === 'function') try { L.onClose(); } catch (_) {}
  }

  /* The bot's "How to Earn" buttons open an app with start parameter tutorial / tutorial_<id>. */
  function startParam() {
    var sp = '';
    try { sp = String(window.Telegram.WebApp.initDataUnsafe.start_param || ''); } catch (_) {}
    if (!sp) { try { sp = new URLSearchParams(location.search).get('tgWebAppStartParam') || new URLSearchParams(location.hash.replace(/^#/, '')).get('tgWebAppStartParam') || ''; } catch (_) {} }
    var m = /^tutorial(?:_([a-z0-9]+))?$/i.exec(sp);
    return m ? (m[1] || 'start').toLowerCase() : '';
  }
  /* Open on start once the app shows its first screen (ready() true) — never over the boot screen. */
  function autoOpen(app, ready) {
    var want = startParam(); if (!want) return;
    try { if (sessionStorage.getItem('wtu-auto-' + app) === want) return; sessionStorage.setItem('wtu-auto-' + app, want); } catch (_) {}
    var tries = 0;
    (function wait() {
      var ok = false; try { ok = !!ready(); } catch (_) {}
      if (ok && APPS[app]) { setTimeout(function () { open(app, want === 'start' || want === 'earn' ? { start: true } : { focus: want }); }, 500); return; }
      if (++tries < 80) setTimeout(wait, 250);
    })();
  }

  window.WaizTutor = {
    define: function (app, cfg) { APPS[app] = cfg; },
    // Single lesson for compact, fixed-height app screens. The caller owns teardown.
    single: function (app, id, lang) {
      var lesson = APPS[app].list.filter(function (item) { return item.id === id; })[0];
      return new Player(app, lesson, { lang: lang || detectLang() });
    },
    has: function (app) { return !!APPS[app]; },
    open: open, close: close, list: list, autoOpen: autoOpen, startParam: startParam,
    isOpen: function () { return !!openLayer; },
    players: function () { return players.slice(); },
    lang: detectLang, asset: asset, esc: esc, root: ROOT, apps: function () { return ORDER.filter(function (a) { return APPS[a]; }); },
    /* the dashboard: every app's tutorials with English subtitles, an intro and an outro */
    studio: function (host, app) { host.classList.add('wtu-th-' + APPS[app].theme); return list(host, app, { lang: 'en', studio: true }); }
  };
})();

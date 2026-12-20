/* Tutorials loader (owner, 2026-11-25). Each app includes only this small file:
     <script src="…/shared/tutorials/loader.js" data-app="paldearn|learnify|hearnify" data-v="<version>" defer></script>
   Settings › Tutorial (any element with data-waiz-tutorials) opens the Tutorials page. The bots' Tutorial Page buttons
   (t.me/<bot>?startapp=tutorial or tutorial_<id>) open the app and first SHOW where the tutorials are — a short guided
   walk from Home to Settings › Tutorial, highlighting each control (the member can tap it, or it moves on by itself) —
   then the Tutorials page opens. The page, its videos and its styles download only when needed. */
(function () {
  'use strict';
  var me = document.currentScript, app = me && me.getAttribute('data-app');
  if (!app || window.WaizTutorials) return;
  var base = new URL('./', me.src).href, ver = me.getAttribute('data-v') || '', loading = null;
  var q = function (f) { return base + f + (ver ? '?v=' + encodeURIComponent(ver) : ''); };

  function load() {
    if (window.WaizTutor && window.WaizTutor.has(app)) return Promise.resolve();
    if (loading) return loading;
    loading = new Promise(function (resolve, reject) {
      if (!document.querySelector('link[data-wtu-css]')) {
        var css = document.createElement('link'); css.rel = 'stylesheet'; css.href = q('tutor.css'); css.setAttribute('data-wtu-css', ''); document.head.appendChild(css);
      }
      var files = ['tutor.js', 'tut-' + app + '.js'], n = 0;
      (function next() {
        if (n >= files.length) { resolve(); return; }
        var s = document.createElement('script'); s.src = q(files[n++]); s.async = false;
        s.onload = next; s.onerror = function () { loading = null; reject(new Error('The tutorials could not load. Check your connection and try again.')); };
        document.head.appendChild(s);
      })();
    });
    return loading;
  }
  function open(opts) {
    return load().then(function () { window.WaizTutor.open(app, opts || { start: true }); }, function (e) {
      try { var W = window.Telegram && window.Telegram.WebApp; if (W && W.showAlert && W.isVersionAtLeast && W.isVersionAtLeast('6.2')) W.showAlert(e.message); else alert(e.message); } catch (_) {}
    });
  }
  window.WaizTutorials = { open: open, load: load, guide: function () { guide(''); } };

  document.addEventListener('click', function (e) {
    var b = e.target && e.target.closest && e.target.closest('[data-waiz-tutorials]');
    if (!b) return;
    e.preventDefault();
    e.stopPropagation();
    if (active) finish(false);
    open({ start: true });
  }, true);

  /* ---------------------------------------------------------------- "where are the tutorials?" guide */
  var PATH = {
    paldearn: { ready: '.hdr', steps: [['.hdr .menu-btn', 'menu'], ['.ex-row[data-route="settings"], [data-route="settings"]', 'settings'], ['#st-tutorial', 'tutorial']] },
    learnify: { ready: '.sl-ledger, .sl-main', steps: [['.sl-more[data-sheet="sheetMore"]', 'more'], ['.sl-key[data-sheet="sheetSettings"]', 'settings'], ['[data-waiz-tutorials="learnify"]', 'tutorial']] },
    hearnify: { ready: '.rh-ledger, #hxDeck', steps: [['.rh-more-btn', 'more'], ['[data-more-open="settings"]', 'settings'], ['[data-tutorial-row]', 'tutorial']] }
  };
  var WORDS = {
    en: { title: 'Where to find the tutorials', menu: 'Tap Menu', more: 'Tap More', settings: 'Tap Settings', tutorial: 'Tap Tutorial — your videos are here', skip: 'Skip', show: 'Show me' },
    fil: { title: 'Saan makikita ang mga tutorial', menu: 'I-tap ang Menu', more: 'I-tap ang More', settings: 'I-tap ang Settings', tutorial: 'I-tap ang Tutorial — nandito ang mga video', skip: 'Laktawan', show: 'Ipakita' },
    id: { title: 'Di mana tutorialnya', menu: 'Ketuk Menu', more: 'Ketuk More', settings: 'Ketuk Settings', tutorial: 'Ketuk Tutorial — videonya ada di sini', skip: 'Lewati', show: 'Tunjukkan' },
    th: { title: 'บทแนะนำอยู่ที่ไหน', menu: 'แตะเมนู', more: 'แตะ More', settings: 'แตะ Settings', tutorial: 'แตะ Tutorial — วิดีโออยู่ที่นี่', skip: 'ข้าม', show: 'พาไปดู' },
    ms: { title: 'Di mana tutorial', menu: 'Ketik Menu', more: 'Ketik More', settings: 'Ketik Settings', tutorial: 'Ketik Tutorial — video ada di sini', skip: 'Langkau', show: 'Tunjukkan' },
    vi: { title: 'Hướng dẫn nằm ở đâu', menu: 'Chạm Menu', more: 'Chạm More', settings: 'Chạm Settings', tutorial: 'Chạm Tutorial — video ở đây', skip: 'Bỏ qua', show: 'Chỉ cho tôi' }
  };
  function lang() {
    var map = { en: 'en', fil: 'fil', tl: 'fil', id: 'id', in: 'id', th: 'th', ms: 'ms', vi: 'vi' }, c = [];
    try { c.push(localStorage.getItem('waiz-tutor-lang') || ''); } catch (_) {}
    c.push(document.documentElement.getAttribute('lang') || '');
    try { c.push(window.Telegram.WebApp.initDataUnsafe.user.language_code || ''); } catch (_) {}
    for (var i = 0; i < c.length; i++) { var k = String(c[i]).toLowerCase().split(/[-_]/)[0]; if (map[k]) return map[k]; }
    return 'en';
  }
  var active = null;
  function visible(sel) {
    var list = document.querySelectorAll(sel);
    for (var i = 0; i < list.length; i++) { var r = list[i].getBoundingClientRect(); if (r.width > 4 && r.height > 4 && list[i].offsetParent !== null) return list[i]; }
    return null;
  }
  function waitFor(sel, ms) {
    return new Promise(function (resolve) {
      var t0 = Date.now();
      (function poll() { var el = visible(sel); if (el) return resolve(el); if (Date.now() - t0 > ms || !active) return resolve(null); setTimeout(poll, 160); })();
    });
  }
  function ui() {
    var W = WORDS[lang()] || WORDS.en;
    var css = document.createElement('style');
    css.textContent = '.wtg-ring{position:fixed;z-index:2147482900;pointer-events:none;border-radius:16px;box-shadow:0 0 0 3px #fff,0 0 0 9999px rgba(4,6,16,.62),0 0 26px 6px rgba(160,140,255,.85);transition:all .35s cubic-bezier(.2,.8,.2,1)}'
      + '.wtg-tip{position:fixed;z-index:2147482901;pointer-events:none;max-width:250px;padding:10px 13px;border-radius:14px;background:#fff;color:#14122a;font:800 14px/1.3 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;box-shadow:0 12px 30px rgba(0,0,0,.4);transition:all .35s cubic-bezier(.2,.8,.2,1)}'
      + '.wtg-tip small{display:block;margin-bottom:2px;font-size:11px;font-weight:800;color:#6d5dfc;letter-spacing:.3px}'
      + '.wtg-hand{position:fixed;z-index:2147482902;pointer-events:none;width:40px;height:40px;margin:-6px 0 0 -18px;animation:wtgTap 1.1s ease-in-out infinite;filter:drop-shadow(0 6px 10px rgba(0,0,0,.5));transition:left .35s,top .35s}'
      + '@keyframes wtgTap{0%,100%{transform:translate(0,0) scale(1)}50%{transform:translate(0,-8px) scale(.92)}}'
      + '.wtg-bar{position:fixed;left:12px;right:12px;bottom:calc(14px + env(safe-area-inset-bottom,0px));z-index:2147482903;display:flex;align-items:center;gap:8px;padding:10px 10px 10px 14px;border-radius:16px;background:rgba(20,18,42,.96);color:#fff;font:700 13px/1.3 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;box-shadow:0 14px 34px rgba(0,0,0,.45)}'
      + '.wtg-bar b{flex:1;min-width:0}.wtg-bar button{min-height:40px;padding:0 14px;border-radius:11px;border:0;font:800 13px/1 inherit;cursor:pointer}'
      + '.wtg-bar .wtg-skip{background:rgba(255,255,255,.12);color:#fff}.wtg-bar .wtg-show{background:#7c6cff;color:#fff}'
      // A control at the very bottom (Learnify's More): the bar moves to the top so it never covers what to tap.
      + '.wtg-bar.wtg-top{top:calc(12px + env(safe-area-inset-top,0px) + var(--tg-content-safe-area-inset-top,0px));bottom:auto}'
      // The AdsGram bonus-task pop-up (shared/bonus-bubble.js) never covers the guide (owner, 2026-11-26).
      + 'html.wtg-on .wbb-root{display:none!important}';
    var ring = document.createElement('i'); ring.className = 'wtg-ring';
    var tip = document.createElement('div'); tip.className = 'wtg-tip';
    var hand = document.createElement('i'); hand.className = 'wtg-hand';
    hand.innerHTML = '<svg viewBox="0 0 24 24" width="40" height="40"><path fill="#fff" stroke="rgba(10,12,30,.75)" stroke-width=".9" d="M9 11.24V7.5C9 6.12 10.12 5 11.5 5S14 6.12 14 7.5v3.74c1.21-.81 2-2.18 2-3.74C16 5.01 13.99 3 11.5 3S7 5.01 7 7.5c0 1.56.79 2.93 2 3.74zm9.84 4.63l-4.54-2.26c-.17-.07-.35-.11-.54-.11H13v-6c0-.83-.67-1.5-1.5-1.5S10 6.67 10 7.5v10.74l-3.43-.72c-.08-.01-.15-.03-.24-.03-.31 0-.59.13-.79.33l-.79.8 4.94 4.94c.27.27.65.44 1.06.44h6.79c.75 0 1.33-.55 1.44-1.28l.75-5.27c.01-.07.02-.14.02-.2 0-.62-.38-1.16-.91-1.38z"/></svg>';
    var bar = document.createElement('div'); bar.className = 'wtg-bar'; bar.setAttribute('data-no-i18n', '');
    bar.innerHTML = '<b></b><button type="button" class="wtg-skip"></button><button type="button" class="wtg-show"></button>';
    bar.querySelector('b').textContent = W.title; bar.querySelector('.wtg-skip').textContent = W.skip; bar.querySelector('.wtg-show').textContent = W.show;
    tip.setAttribute('data-no-i18n', '');
    [css, ring, tip, hand, bar].forEach(function (x) { document.body.appendChild(x); });
    return { W: W, nodes: [css, ring, tip, hand, bar], ring: ring, tip: tip, hand: hand, bar: bar };
  }
  function place(u, el, n, total, text) {
    var r = el.getBoundingClientRect(), pad = 6;
    u.ring.style.left = (r.left - pad) + 'px'; u.ring.style.top = (r.top - pad) + 'px'; u.ring.style.width = (r.width + pad * 2) + 'px'; u.ring.style.height = (r.height + pad * 2) + 'px';
    u.hand.style.left = (r.left + r.width / 2) + 'px'; u.hand.style.top = (r.top + r.height / 2) + 'px';
    u.tip.innerHTML = '<small>' + n + ' / ' + total + '</small>';
    u.tip.appendChild(document.createTextNode(text));
    var tw = Math.min(250, innerWidth - 24), below = r.bottom + 14 + 60 < innerHeight - 90;
    u.tip.style.left = Math.max(12, Math.min(innerWidth - tw - 12, r.left + r.width / 2 - tw / 2)) + 'px';
    u.tip.style.top = (below ? r.bottom + 14 : Math.max(12, r.top - 70)) + 'px';
    u.bar.classList.toggle('wtg-top', r.bottom > innerHeight - 96);
  }
  function finish(openPage, opts) {
    var a = active; if (!a) return;
    active = null;
    // The Tutorials page that opens next keeps the bonus pop-up away by itself (html.wtu-open).
    if (openPage) open(opts || { start: true });
    document.documentElement.classList.remove('wtg-on');
    a.u.nodes.forEach(function (x) { try { x.remove(); } catch (_) {} });
    document.removeEventListener('click', a.onClick, true);
    clearTimeout(a.timer);
  }
  function guide(focus) {
    var path = PATH[app]; if (!path || active) return;
    var opts = focus && focus !== 'start' && focus !== 'earn' ? { focus: focus } : { start: true };
    var u = ui();
    active = { u: u, step: 0, el: null, timer: 0, onClick: null };
    var total = path.steps.length;
    var go = function (i) {
      if (!active) return;
      if (i >= total) { finish(true, opts); return; }
      waitFor(path.steps[i][0], 6000).then(function (el) {
        if (!active) return;
        if (!el) { finish(true, opts); return; }   // the app looks different: open the tutorials page directly
        active.step = i; active.el = el;
        // Centre it (a row at a long page's end used to sit cut off at the bottom edge), then measure again once a
        // smooth-scrolling sheet has settled.
        try { el.scrollIntoView({ block: 'center' }); } catch (_) {}
        place(u, el, i + 1, total, u.W[path.steps[i][1]]);
        setTimeout(function () { if (active && active.el === el) place(u, el, i + 1, total, u.W[path.steps[i][1]]); }, 400);
        clearTimeout(active.timer);
        // The member can tap the highlighted control; otherwise the guide taps it after a short look.
        active.timer = setTimeout(function () { if (active && active.el === el) advance(true); }, 3800);
      });
    };
    var advance = function (auto) {
      if (!active) return;
      var el = active.el, i = active.step;
      active.el = null;
      if (i === total - 1) { finish(true, opts); return; }   // last step: the Tutorials page itself
      if (auto && el) { try { el.click(); } catch (_) {} }
      setTimeout(function () { go(i + 1); }, 450);
    };
    active.onClick = function (e) {
      if (!active) return;
      if (e.target.closest && e.target.closest('.wtg-skip')) { e.preventDefault(); e.stopPropagation(); finish(true, opts); return; }
      if (e.target.closest && e.target.closest('.wtg-show')) { e.preventDefault(); e.stopPropagation(); advance(true); return; }
      if (active.el && (e.target === active.el || active.el.contains(e.target))) {
        if (active.step === total - 1) { e.preventDefault(); e.stopPropagation(); finish(true, opts); return; }
        advance(false);   // the member's own tap does the navigation
      }
    };
    document.addEventListener('click', active.onClick, true);
    go(0);
  }

  /* Opened from a bot's Tutorial Page button: wait for the app's first screen (never over the boot screen), then guide. */
  var sp = '';
  try { sp = String(window.Telegram.WebApp.initDataUnsafe.start_param || ''); } catch (_) {}
  if (!sp) { try { sp = new URLSearchParams(location.search).get('tgWebAppStartParam') || new URLSearchParams(location.hash.replace(/^#/, '')).get('tgWebAppStartParam') || ''; } catch (_) {} }
  var m = /^tutorial(?:_([a-z0-9]+))?$/i.exec(sp);
  if (m) {
    var focus = (m[1] || 'start').toLowerCase(), key = 'wtu-guide-' + app;
    var seen = false;
    try { seen = sessionStorage.getItem(key) === focus; sessionStorage.setItem(key, focus); } catch (_) {}
    if (!seen) {
      load().catch(function () {});   // the page is ready the moment the guide ends
      // From now until the guide ends, the bonus-task pop-up stays away (shared/bonus-bubble.js reads html.wtg-on).
      document.documentElement.classList.add('wtg-on');
      var tries = 0, path = PATH[app];
      (function wait() {
        // Hearnify's splash is #loadingScreen (.done while it fades out).
        var booting = document.querySelector('.boot:not(.gone), #boot:not(.gone), #loadingScreen:not(.done)');
        var blocked = !!document.querySelector('dialog[open]');
        var ok = path && document.querySelector(path.ready) && !booting && !blocked;
        if (ok) { setTimeout(function () { if (document.querySelector('dialog[open]')) wait(); else guide(focus); }, 700); return; }
        // A pop-up the app opened first (news, a gift): the guide waits until the member closes it — up to 3 minutes.
        if (++tries < (blocked && !booting ? 720 : 90)) setTimeout(wait, 250);
        else { document.documentElement.classList.remove('wtg-on'); open({ start: true }); }
      })();
    }
  }
})();

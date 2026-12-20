/* Waiz task cards (2026-11-18) — AdsGram Task blocks that open on "Go", never on a stale "done".
 *
 * Why this exists. AdsGram's <adsgram-task> (sad.min.js, read 2026-11-18) keeps ONE in-memory cache per block for the
 * whole page and decides the card's first state from it:
 *   · a block fetches a new task at most every 120 s (after any fetch — an empty one too);
 *   · after a completion it keeps showing "done" until min(done + 30 s, fetch + 120 s), then refetches by itself
 *     (only while that element is still on the page);
 *   · when the Telegram launch data is more than 9 s older than the page (an in-app reload) it fetches nothing for
 *     the first 120 s after the page loaded;
 *   · a NEW element inside those windows renders the cached task — a completed one starts on "done", and with
 *     nothing cached it fires onBannerNotFound.
 * The apps removed the card after every credit and built a new one for the next task, so the next "Open task" landed
 * inside that window and showed "done" with nothing to press (Start mining → Boost, two cards on one block, …).
 *
 * What it does. Tracks AdsGram's provider cache per block and picks the freshest block of a pool. This cache is not a
 * user cooldown: every app handles stale/no-inventory states in its own task placement, using its own cooldown scope
 * and rewarded-video fallback. A stale "done" is never displayed as another button's countdown. Loaded as a plain
 * script (window.WaizTaskCards) by PaldEarn, Learnify and Hearnify.
 */
(function (w, d) {
  'use strict';
  if (w.WaizTaskCards) return;
  var FETCH_MS = 120000, DONE_MS = 30000, SLOW_MS = 12000, LOAD_MS = 10000, SDK = 'https://sad.adsgram.ai/js/sad.min.js';
  var seen = {}, sdkP = null;

  /* What AdsGram answered to its own task request, per block (2026-11-24). Its card draws a grey skeleton with our
     slotted "Go" already visible while the task loads, and when AdsGram's answer is not a task (or the request hangs)
     it fires NO event — the dead grey "Go" members reported. The SDK sends one fetch to api.adsgram.ai/adv?blockId=N;
     this reads a copy of that answer (never changes it), so "Go" only counts as ready once a real task arrived. */
  var answers = {};
  (function watchTaskRequests() {
    try {
      if (!w.fetch || w.fetch.__wtc) return;
      var orig = w.fetch;
      var hooked = function (input) {
        var p = orig.apply(this, arguments);
        try {
          var url = typeof input === 'string' ? input : String((input && (input.href || input.url)) || '');
          var m = url.indexOf('api.adsgram.ai/adv') >= 0 ? /[?&]blockId=(\d+)/.exec(url) : null;
          if (m) {
            var key = 'task-' + m[1], at = Date.now();
            var miss = function () { answers[key] = { at: at, task: false }; };
            p.then(function (res) {
              if (!res || !res.ok || !res.clone) return miss();
              res.clone().json().then(function (j) {
                var b = j && j.banners && j.banners[0];
                answers[key] = { at: at, task: !!(b && (b.bannerType === 'RewardTask' || b.bannerType === 'AdsgramInline')) };
              }, miss);
            }, miss);
          }
        } catch (e) {}
        return p;
      };
      hooked.__wtc = true;
      w.fetch = hooked;
    } catch (e) {}
  })();
  var pageStart = Date.now() - ((w.performance && performance.now) ? performance.now() : 0);

  function now() { return Date.now(); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function fmt(ms) { var s = Math.max(0, Math.ceil(ms / 1000)); return Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }

  /** AdsGram: launch data older than the page by more than 9 s → no task fetch during the first 120 s after load. */
  function launchWait() {
    try {
      var a = +((((w.Telegram || {}).WebApp || {}).initDataUnsafe || {}).auth_date || 0);
      if (a > 0 && pageStart - a * 1000 > 9000) return Math.max(0, pageStart + FETCH_MS - now());
    } catch (e) {}
    return 0;
  }
  /** Milliseconds until AdsGram would fetch a NEW task for this block on this page (0 = a new card fetches now). */
  function wait(block) {
    var lw = launchWait();
    if (lw > 0) return lw;
    var s = seen[block];
    if (!s) return 0;
    // A new fetch must satisfy both cooldowns: the brief completed-state
    // window and AdsGram's two-minute block refresh window. Use the later
    // deadline so another card cannot remount this block into cached "done".
    var r = 0;
    if (s.done) r = Math.max(r, s.done + DONE_MS - now());
    if (s.fetch) r = Math.max(r, s.fetch + FETCH_MS - now());
    return Math.max(0, r);
  }
  function mark(block, kind) { (seen[block] = seen[block] || {})[kind] = now(); }
  /** Blocks of the pool AdsGram would not refresh right now. */
  function busy(pool) { return (pool || []).filter(function (b) { return wait(b) > 0; }); }
  /** The block of the pool that opens on "Go" soonest (avoid: blocks already tried in this attempt). */
  function pick(pool, avoid) {
    var best = '', bw = Infinity, bf = Infinity;
    (pool || []).forEach(function (b) {
      if ((avoid || []).indexOf(b) >= 0) return;
      var x = wait(b), f = (seen[b] && seen[b].fetch) || 0;
      if (x < bw || (x === bw && f < bf)) { best = b; bw = x; bf = f; }
    });
    return best;
  }
  function loadSdk(url) {
    if (w.customElements && w.customElements.get('adsgram-task')) return Promise.resolve();
    if (sdkP) return sdkP;
    var src = /^https:\/\//.test(url || '') ? url : SDK;
    sdkP = new Promise(function (resolve, reject) {
      var s = d.createElement('script'); s.src = src; s.async = true;
      var t = setTimeout(function () { sdkP = null; reject(new Error('timeout')); }, 12000);
      s.onload = function () { clearTimeout(t); resolve(); };
      s.onerror = function () { clearTimeout(t); sdkP = null; s.remove(); reject(new Error('load')); };
      d.head.appendChild(s);
    }).then(function () {
      return Promise.race([w.customElements.whenDefined('adsgram-task'), new Promise(function (_, r) { setTimeout(function () { r(new Error('timeout')); }, 8000); })]);
    });
    sdkP['catch'](function () { sdkP = null; });
    return sdkP;
  }
  /** Which slot the card shows: 'button' (Go), 'claim', 'done' — or '' while AdsGram is still loading. */
  function shown(el) {
    var names = ['button', 'claim', 'done'];
    for (var i = 0; i < names.length; i++) {
      var n = el.querySelector('[slot="' + names[i] + '"]');
      if (n && n.getClientRects().length) return names[i];
    }
    return '';
  }
  /* ---- iPhone (2026-11-19, owner: "in iOS Telegram, Go … exits our app"). AdsGram's Go opens the sponsor with
     Telegram's own link call, and AdsGram counts the task when the SAME page comes back after 2+ seconds away (its
     visibility/focus check). Telegram iOS shows the sponsor chat over the Mini App with no minimized bar — the way back
     is ‹ Back (Telegram-Mini-Apps issue #48); reopening the app from the bot starts a new page and the task is lost.
     So on iOS: a one-line hint under the card, closing confirmation while a task is away (a swipe-close asks first),
     a "welcome back" note while AdsGram confirms, and a clear tip if the app did restart. Nothing blocks AdsGram's own
     click (it requires a real, trusted tap). */
  var TG = w.Telegram && w.Telegram.WebApp;
  var IOS = !!(TG && TG.platform === 'ios');
  var AWAY_KEY = 'wtc_away', away = null, closingWas = null, PAGE_T = Date.now();
  var WORDS = {
    en: { tip: 'iPhone: when the sponsor opens, do the task, then tap ‹ Back to return here — it counts when you come back.',
      back: 'Welcome back — confirming your task…', restart: 'The app restarted before the task finished. Tap Go again, then use ‹ Back to return — don’t reopen the app.' },
    fil: { tip: 'iPhone: pagbukas ng sponsor, gawin ang task, saka i-tap ang ‹ Back para bumalik dito — bibilang ito pagbalik mo.',
      back: 'Welcome back — kinukumpirma ang task mo…', restart: 'Nag-restart ang app bago natapos ang task. I-tap ulit ang Go, saka gamitin ang ‹ Back para bumalik — huwag buksan ulit ang app.' },
    id: { tip: 'iPhone: saat sponsor terbuka, kerjakan tugasnya, lalu ketuk ‹ Kembali untuk kembali ke sini — dihitung saat kamu kembali.',
      back: 'Selamat datang kembali — mengonfirmasi tugasmu…', restart: 'Aplikasi dimulai ulang sebelum tugas selesai. Ketuk Go lagi, lalu gunakan ‹ Kembali — jangan buka ulang aplikasinya.' },
    th: { tip: 'iPhone: เมื่อสปอนเซอร์เปิดขึ้น ทำงานให้เสร็จ แล้วแตะ ‹ ย้อนกลับ เพื่อกลับมาที่นี่ — งานจะนับเมื่อคุณกลับมา',
      back: 'ยินดีต้อนรับกลับ — กำลังยืนยันงานของคุณ…', restart: 'แอปเริ่มใหม่ก่อนงานเสร็จ แตะ Go อีกครั้ง แล้วใช้ ‹ ย้อนกลับ เพื่อกลับมา — อย่าเปิดแอปใหม่' },
    ms: { tip: 'iPhone: apabila penaja dibuka, siapkan tugasan, kemudian ketik ‹ Kembali untuk kembali ke sini — dikira apabila anda kembali.',
      back: 'Selamat kembali — mengesahkan tugasan anda…', restart: 'Aplikasi dimulakan semula sebelum tugasan selesai. Ketik Go sekali lagi, kemudian guna ‹ Kembali — jangan buka semula aplikasi.' }
  };
  function words(L) {
    var lang = String(d.documentElement.lang || (TG && TG.initDataUnsafe && TG.initDataUnsafe.user && TG.initDataUnsafe.user.language_code) || 'en').toLowerCase();
    var k = /^(fil|tl)/.test(lang) ? 'fil' : (WORDS[lang.slice(0, 2)] ? lang.slice(0, 2) : 'en');
    return { tip: L.ios || WORDS[k].tip, back: L.back || WORDS[k].back, restart: L.restart || WORDS[k].restart };
  }
  function store(v) { try { if (v) localStorage.setItem(AWAY_KEY, JSON.stringify(v)); else localStorage.removeItem(AWAY_KEY); } catch (e) {} }
  function stored() { try { return JSON.parse(localStorage.getItem(AWAY_KEY) || 'null'); } catch (e) { return null; } }
  function guardClose(on) {
    if (!TG || !TG.enableClosingConfirmation) return;
    try {
      if (on) { if (closingWas === null) closingWas = !!TG.isClosingConfirmationEnabled; TG.enableClosingConfirmation(); }
      else if (closingWas !== null) { if (!closingWas) TG.disableClosingConfirmation(); closingWas = null; }
    } catch (e) {}
  }
  var listeners = [];
  function returned() {
    if (!away || d.hidden) return;
    var gone = now() - away.at;
    if (gone < 1500) return;
    var a = away; away = null;
    listeners.forEach(function (f) { try { f(a); } catch (e) {} });
    setTimeout(function () { guardClose(false); }, 8000);
  }
  d.addEventListener('visibilitychange', returned);
  w.addEventListener('focus', returned);
  if (TG && TG.onEvent) { try { TG.onEvent('activated', returned); } catch (e) {} }

  var styled = false;
  function style() {
    if (styled) return; styled = true;
    var s = d.createElement('style');
    s.textContent = '.wtc{position:relative;min-height:44px}.wtc.wtc-hold>adsgram-task{visibility:hidden;position:absolute;left:0;top:0;width:100%;pointer-events:none}' +
      '.wtc-tip{display:flex;gap:6px;align-items:flex-start;margin-top:6px;padding:7px 9px;border-radius:10px;font-family:inherit;font-size:11.5px;line-height:1.35;font-weight:600;opacity:.8;background:rgba(127,127,127,.1)}' +
      '.wtc-tip[hidden]{display:none}.wtc-tip.wtc-on{opacity:1;background:rgba(60,200,150,.14)}.wtc-tip svg{flex:none;width:14px;height:14px;margin-top:1px}' +
      '.wtc-note{display:flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:8px 10px;font-family:inherit;font-weight:600;font-size:12.5px;line-height:1.35;opacity:.82;text-align:center}' +
      '.wtc-note[hidden]{display:none}.wtc-note i{flex:none;width:14px;height:14px;border-radius:50%;border:2px solid currentColor;border-right-color:transparent;animation:wtc-spin .8s linear infinite}' +
      '.wtc-note b{font-variant-numeric:tabular-nums}.wtc-note button{font:inherit;font-weight:700;padding:6px 12px;border-radius:9px;border:1px solid currentColor;background:transparent;color:inherit;cursor:pointer}' +
      '@keyframes wtc-spin{to{transform:rotate(360deg)}}@media (prefers-reduced-motion:reduce){.wtc-note i{animation:none}}';
    d.head.appendChild(s);
  }

  /**
   * Mount one AdsGram task card into host (the host's content is replaced).
   *   o.block      the task block (task-123)
   *   o.html       the element's innerHTML: slots reward / button ("Go") / claim / done — the app keeps its own look
   *   o.className  class for the <adsgram-task> element
   *   o.labels     {loading, error, session, retry}
   *   o.onReward(block)              AdsGram's reward event (the server credit still comes from the signed callback)
   *   o.onStale({block, wait})       a completed task was cached; return true when the caller rotated to another block
   *   o.onNone({block, wait})        AdsGram had no task; return true when the caller rotated to another block
   *   o.onReady(state)               the card shows 'button' (Go) or 'claim' (Check) and can be used
   *   o.onError(kind)                'error' | 'session' — return true when the caller handled it
   * Returns {el, block, state(), destroy()}.
   */
  function mount(host, o) {
    style();
    o = o || {};
    var block = String(o.block || ''), L = o.labels || {};
    var box = d.createElement('div'), el = d.createElement('adsgram-task'), note = d.createElement('div');
    var rewarded = false, taskVisited = false, dead = false, state = 'loading', timer = 0, slow = false, started = now(), mode = '';
    // true: this element asks AdsGram for a new task now, so an empty answer is real "no inventory", not throttling.
    var fresh = wait(block) === 0;
    box.className = 'wtc wtc-hold';
    note.className = 'wtc-note'; note.setAttribute('role', 'status'); note.setAttribute('aria-live', 'polite');
    el.setAttribute('data-block-id', block);
    if (o.className) el.className = o.className;
    el.innerHTML = o.html || '<button type="button" slot="button">Go</button><button type="button" slot="claim">Check</button><span slot="done">Done</span>';

    function say(kind) {
      mode = kind;
      if (kind === '') { note.hidden = true; note.innerHTML = ''; return; }
      note.hidden = false;
      if (kind === 'loading') note.innerHTML = '<i aria-hidden="true"></i><span>' + esc(L.loading || 'Loading task…') + '</span>';
      else if (kind === 'error' || kind === 'session') {
        note.innerHTML = '<span>' + esc(kind === 'session' ? (L.session || 'Close and reopen the app to load tasks again.') : (L.error || 'The task could not load.')) + '</span>' +
          (kind === 'error' ? '<button type="button">' + esc(L.retry || 'Retry') + '</button>' : '');
        var b = note.querySelector('button'); if (b) b.onclick = function () { if (o.onRetry) o.onRetry(); else mount(host, o); };
      }
    }
    function reveal(on) { box.classList.toggle('wtc-hold', !on); }
    function stop() { dead = true; clearInterval(timer); var i = listeners.indexOf(onBack); if (i >= 0) listeners.splice(i, 1); }
    // iPhone: the way back, the "welcome back" note, and the tip after an app restart (see the header above).
    var W = words(L), tip = d.createElement('div'), restartTip = false;
    tip.className = 'wtc-tip'; tip.hidden = true; tip.setAttribute('role', 'note');
    function tipText(txt, on) {
      tip.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg><span>' + esc(txt) + '</span>';
      tip.classList.toggle('wtc-on', !!on);
    }
    function paintTip() {
      if (!IOS) return;
      if (state === 'button') { tip.hidden = false; if (!restartTip && !tip.classList.contains('wtc-on')) tipText(W.tip, false); }
      else if (state !== 'claim') tip.hidden = true;
    }
    function onBack(a) {
      if (a.block !== block || dead) return;
      taskVisited = true;
      if (IOS) { tip.hidden = false; tipText(W.back, true); setTimeout(function () { if (!dead && tip.classList.contains('wtc-on')) { tip.classList.remove('wtc-on'); paintTip(); } }, 6000); }
    }
    listeners.push(onBack);
    // The member's own Go tap (a real tap: nothing here stops it) — remember it was this block, from this page.
    box.addEventListener('click', function (e) {
      var go = e.target && e.target.closest ? e.target.closest('[slot="button"]') : null;
      if (!go || state !== 'button') return;
      away = { block: block, at: now() };
      store({ block: block, at: away.at, page: location.pathname });
      if (IOS) guardClose(true);
    }, true);
    var prior = stored();
    // Only a Go tap from BEFORE this page loaded means the app restarted (a re-mounted card in the same visit does not).
    if (IOS && prior && prior.block === block && prior.page === location.pathname && prior.at < PAGE_T && now() - prior.at < 20 * 60000) { restartTip = true; tipText(W.restart, true); }
    /** true: AdsGram delivered a task for this card · false: it answered without one · null: no answer yet. */
    function delivered(late) {
      var a = answers[block];
      if (!a) return null;
      if (a.at >= started - 250) return a.task;   // the answer to this card's own request
      return late ? a.task : null;                // no new request: AdsGram drew the task it already had
    }
    function none() {
      if (rewarded || taskVisited || dead) return;
      state = 'none'; reveal(false);
      var info = { block: block, wait: wait(block) || FETCH_MS, fresh: fresh };
      if (o.onNone) { var r = false; try { r = o.onNone(info); } catch (e) {} if (r) { stop(); return; } }
      // App adapters provide the placement-specific Watch ad action. The generic helper never starts a shared timer.
      say('error');
    }
    function check() {
      if (dead) return;
      if (!box.isConnected) { stop(); return; }
      // Fast for the first seconds (the first paint decides "Go" vs a cached "done"), then once a second.
      if (!slow && now() - started > 15000) { slow = true; clearInterval(timer); timer = setInterval(check, 1000); }
      var s = shown(el);
      if (s === 'button' && !rewarded && !taskVisited) {
        var late = now() - started > LOAD_MS, got = delivered(late);
        if (got === false || (got === null && late)) { if (state !== 'none') none(); return; }
        if (got === null) s = '';   // AdsGram's skeleton with our "Go" already visible: no task yet
      }
      if (s === 'button' || s === 'claim') {
        if (state !== s) { state = s; reveal(true); say(''); paintTip(); if (o.onReady) try { o.onReady(s); } catch (e) {} }
      } else if (s === 'done') {
        if (rewarded) { if (state !== 'done') { state = 'done'; reveal(true); say(''); tip.hidden = true; } }
        else if (state !== 'stale') {
          state = 'stale'; reveal(false);
          var info = { block: block, wait: wait(block), fresh: false };
          if (o.onStale) { var r = false; try { r = o.onStale(info); } catch (e) {} if (r) { stop(); return; } }
          // Never surface AdsGram's shared block wait as this placement's cooldown.
          say('error');
        }
      } else if (state === 'loading' && now() - started > 30000) {
        // A request that never produces a usable slot and never emits an SDK
        // error otherwise leaves the app showing an endless loading state.
        state = 'error'; reveal(false);
        if (o.onError) { var timedOut = false; try { timedOut = o.onError('timeout'); } catch (e) {} if (timedOut) { stop(); return; } }
        say('error');
      } else if (state === 'loading' && now() - started > SLOW_MS) say('loading');
    }
    // Listeners first: AdsGram can fire onBannerNotFound synchronously while the element is being inserted.
    el.addEventListener('reward', function () {
      rewarded = true; mark(block, 'done');
      store(null); guardClose(false); tip.hidden = true;   // finished: no restart tip, closing works normally again
      if (o.onReward) try { o.onReward(block); } catch (e) {}
    });
    el.addEventListener('onBannerNotFound', function () {
      if (!seen[block] || !seen[block].fetch) mark(block, 'fetch');
      // AdsGram's slotted Go/Check elements can be visible while its task card
      // is still resolving. Treat its explicit no-task event as authoritative;
      // otherwise the wrapper can leave a visible button that has no task to open.
      // Once the player returned from the sponsor task, or received its reward,
      // keep that in-progress/completed card through later empty refetches.
      none();
    });
    el.addEventListener('onError', function () {
      state = 'error'; reveal(false);
      if (o.onError) { var r = false; try { r = o.onError('error'); } catch (e) {} if (r) { stop(); return; } }
      say('error');
    });
    el.addEventListener('onTooLongSession', function () {
      state = 'session'; reveal(false);
      if (o.onError) { var r = false; try { r = o.onError('session'); } catch (e) {} if (r) { stop(); return; } }
      say('session');
    });
    if (fresh) mark(block, 'fetch');      // this element fetches a new task now
    if (restartTip) store(null);          // shown once; a new Go tap records again
    // Put the wrapper in its host BEFORE connecting the custom element. AdsGram
    // can synchronously emit onBannerNotFound/onError from connectedCallback;
    // callers may replace the host with a retry state in that same stack.
    box.appendChild(note); box.appendChild(tip);
    if (host.replaceChildren) host.replaceChildren(box); else { host.innerHTML = ''; host.appendChild(box); }
    box.insertBefore(el, note);
    // A synchronous handler may already have replaced this card. Do not write
    // anything back into the host after that point.
    if (!dead) {
      if (state === 'loading') say('loading');
      timer = setInterval(check, 200);
      setTimeout(check, 0);
    }
    return { el: el, block: block, state: function () { return state; }, destroy: function () { stop(); if (box.parentNode) box.parentNode.removeChild(box); } };
  }

  w.WaizTaskCards = { mount: mount, wait: wait, busy: busy, pick: pick, mark: mark, loadSdk: loadSdk, shown: shown, fmt: fmt, sdk: SDK };
})(window, document);

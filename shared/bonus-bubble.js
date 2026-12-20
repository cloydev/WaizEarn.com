/* Waiz bonus bubble (owner, 2026-11-20) — the sponsor task, offered everywhere in Learnify, Hearnify and Pald Earn.
 *
 * The card slides up with the app's own sponsor task (AdsGram Task) when the player has NOT done a task ad for a while
 * (owner, 2026-11-24: "it pop up when our system with adsgram function detects user doesnt do a task ads"): only when
 * the server says a task is available, no task ad was completed in the last 10 minutes anywhere in the app (every task
 * card fires 'waiz:bonus-complete'), and — when the adapter limits it (Pald Earn) — only on its allowed pages.
 * The sticky gift button was removed (owner, 2026-11-24).
 *
 * Anti-spam: the card never comes back within minutes of being used or closed; nothing shows
 * while a sheet, a modal, a game, the tour or an ad is open; the app's server keeps its own gap and daily limit for the
 * task itself, and the card is the app's own task card — so a completed task is credited, and counted toward the daily
 * and weekly tasks, missions and goals, exactly like the same task anywhere else in the app.
 *
 * Each app passes an adapter: { app, userId(), ready(), busy(), check() → {available, cooldown, reward}, mount(host)
 * → cleanup, bottom() → px kept free above the navigation, allowed() → optional page limit }. The name is neutral on purpose (ad-named files have gone
 * missing on the live host).
 */
(function (w, d) {
  'use strict';
  if (w.WaizBonusBubble) return;
  var GAP_MS = 120000;            // the card: at least 2 minutes after any use
  var IDLE_MS = 600000;           // no task ad completed in the app for 10 minutes = the player is not doing tasks
  var MAX_OFFERS = 6;             // offers that open by themselves, per player per day
  var TICK_MS = 15000;
  var CHECK_MS = 60000;           // the server is asked at most once a minute
  var GIFT = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12v8a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-8M2 7h20v5H2zM12 21V7"/><path d="M12 7H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7z"/></svg>';
  var CSS = [
    '.wbb-root{position:fixed;inset:auto 0 0 0;z-index:880;pointer-events:none;font-family:inherit;--wbb-bottom:72px}',
    '.wbb-card{pointer-events:auto;position:fixed;left:50%;bottom:calc(var(--wbb-bottom) + 12px + env(safe-area-inset-bottom,0px));width:min(430px,calc(100vw - 24px));max-height:min(72vh,560px);overflow:auto;',
    'transform:translate(-50%,24px) scale(.98);opacity:0;transition:transform .42s cubic-bezier(.2,1.2,.35,1),opacity .28s ease;border-radius:22px;padding:14px;color:#F4F7FF;',
    'background:linear-gradient(165deg,rgba(30,38,66,.97),rgba(13,18,34,.98));border:1px solid rgba(255,255,255,.12);box-shadow:0 22px 60px rgba(0,0,0,.5),0 0 0 1px rgba(255,200,120,.08),0 1px 0 rgba(255,255,255,.08) inset;',
    '-webkit-backdrop-filter:blur(16px);backdrop-filter:blur(16px)}',
    '.wbb-card.in{transform:translate(-50%,0) scale(1);opacity:1}',
    '.wbb-card::before{content:"";position:absolute;inset:0 0 auto 0;height:2px;border-radius:22px 22px 0 0;background:linear-gradient(90deg,transparent,#FFC26E,#FF7E67,#9D8CFF,transparent);opacity:.9}',
    '.wbb-head{display:grid;grid-template-columns:44px minmax(0,1fr) 36px;align-items:center;gap:11px;margin-bottom:10px}',
    '.wbb-ic{width:44px;height:44px;border-radius:14px;display:grid;place-items:center;color:#2a1600;background:linear-gradient(145deg,#FFE08A,#FF9D62);box-shadow:0 6px 16px rgba(255,150,90,.3)}',
    '.wbb-ic svg{width:23px;height:23px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}',
    '.wbb-tx{display:grid;gap:2px;min-width:0}.wbb-tx b{font:800 16px/1.2 inherit;letter-spacing:.01em;color:#FFFFFF}',
    '.wbb-tx small{font:600 12.5px/1.35 inherit;color:rgba(226,232,255,.78)}',
    '.wbb-x{width:36px;height:36px;border:0;border-radius:12px;background:rgba(255,255,255,.08);color:#E8EDFF;font:500 22px/1 inherit;cursor:pointer;display:grid;place-items:center}',
    '.wbb-x:active{background:rgba(255,255,255,.16)}',
    '.wbb-body{border-radius:16px;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07);padding:10px;color:#F4F7FF}',
    '.wbb-body:empty::after{content:"Loading the task…";display:block;padding:10px;color:rgba(226,232,255,.7);font:600 13px/1.4 inherit}',
    '.wbb-foot{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:10px}',
    '.wbb-foot span{font:600 11.5px/1.35 inherit;color:rgba(226,232,255,.6)}',
    '.wbb-later{border:0;background:none;color:#FFC98A;font:800 13px/1 inherit;padding:10px 4px;cursor:pointer}',
    '.wbb-done{display:flex;align-items:center;gap:10px;padding:12px;border-radius:14px;background:rgba(94,234,170,.12);color:#B9FBD9;font:700 14px/1.3 inherit}',
    '@media (prefers-reduced-motion:reduce){.wbb-card{transition:none;animation:none}}'
  ].join('');

  function rnd(a, b) { return a + Math.random() * (b - a); }
  function today() { var t = new Date(); return t.getFullYear() + '-' + (t.getMonth() + 1) + '-' + t.getDate(); }

  function start(ad) {
    if (!ad || typeof ad.mount !== 'function' || typeof ad.check !== 'function') return null;
    var root = null, chip = null, card = null, cleanup = null, cache = { at: 0, available: false, reward: '' };
    var mem = null, openedAt = 0, done = false, checking = false;

    function key() { var u = ''; try { u = String(ad.userId() || ''); } catch (e) {} return u ? 'wbb:' + ad.app + ':' + u : ''; }
    function load() {
      var k = key(), fresh = { day: today(), offers: 0, next: Date.now() + rnd(40000, 100000), chip: 0, done: 0 };
      if (!k) return fresh;
      try { var m = JSON.parse(localStorage.getItem(k) || 'null'); if (m && m.day === today()) return m; if (m) { fresh.chip = m.chip || 0; fresh.done = m.done || 0; fresh.next = Math.max(fresh.next, m.next || 0); } } catch (e) {}
      return fresh;
    }
    function save() { var k = key(); if (!k || !mem) return; try { localStorage.setItem(k, JSON.stringify(mem)); } catch (e) {} }
    // The Tutorials page (shared/tutorials, html.wtu-open) and its "where are the tutorials?" guide (html.wtg-on, owner
    // 2026-11-26: the pop-up blocked the guide) count as busy in every app: no task pop-up over them.
    function busy() { try { var h = document.documentElement.classList; return h.contains('wtu-open') || h.contains('wtg-on') || !!ad.busy(); } catch (e) { return true; } }
    function ready() { try { return !!ad.ready(); } catch (e) { return false; } }
    function allowed() { if (typeof ad.allowed !== 'function') return true; try { return !!ad.allowed(); } catch (e) { return false; } }
    function ensureRoot() {
      if (root) return;
      var s = d.createElement('style'); s.textContent = CSS; d.head.appendChild(s);
      root = d.createElement('div'); root.className = 'wbb-root'; d.body.appendChild(root);
    }
    function place() {
      if (!root) return;
      var b = 72; try { b = Math.max(0, Math.round(Number(ad.bottom()) || 0)); } catch (e) {}
      root.style.setProperty('--wbb-bottom', b + 'px');
    }
    async function refresh(force) {
      if (checking || (!force && Date.now() - cache.at < CHECK_MS)) return cache;
      checking = true;
      try {
        var r = await ad.check();
        cache = { at: Date.now(), available: !!(r && r.available) && !(r && r.cooldown > 0), reward: (r && r.reward) || '' };
      } catch (e) { cache = { at: Date.now(), available: false, reward: '' }; }
      finally { checking = false; }
      return cache;
    }
    function hideChip() { if (chip) { var c = chip; chip = null; c.classList.remove('in'); setTimeout(function () { c.remove(); }, 300); } }
    function close(why) {
      if (!card) return;
      var c = card; card = null;
      try { if (cleanup) cleanup(); } catch (e) {}
      cleanup = null;
      c.classList.remove('in'); setTimeout(function () { c.remove(); }, 320);
      var now = Date.now();
      mem.chip = Math.max(mem.chip || 0, now + GAP_MS);
      mem.next = Math.max(mem.next || 0, now + (why === 'later' ? 600000 : why === 'done' ? rnd(300000, 600000) : rnd(300000, 480000)));
      save();
      if (why === 'done') cache = { at: Date.now(), available: false, reward: cache.reward };
    }
    function open(auto) {
      if (card || busy()) return;
      if (!mem) mem = load();
      ensureRoot(); place(); hideChip();
      done = false; openedAt = Date.now();
      if (auto) mem.offers = (mem.offers || 0) + 1;
      mem.chip = Date.now() + GAP_MS; save();
      card = d.createElement('section');
      card.className = 'wbb-card'; card.setAttribute('role', 'dialog'); card.setAttribute('aria-label', 'Bonus task');
      card.innerHTML = '<div class="wbb-head"><span class="wbb-ic">' + GIFT + '</span><div class="wbb-tx"><b>Bonus task</b><small>'
        + (cache.reward ? cache.reward + ' · ' : '') + 'counts toward your daily &amp; weekly tasks</small></div>'
        + '<button type="button" class="wbb-x" aria-label="Close">×</button></div><div class="wbb-body"></div>'
        + '<div class="wbb-foot"><span>One task at a time · a new one every few minutes</span><button type="button" class="wbb-later">Later</button></div>';
      card.querySelector('.wbb-x').addEventListener('click', function () { close('x'); });
      card.querySelector('.wbb-later').addEventListener('click', function () { close('later'); });
      root.appendChild(card);
      try { cleanup = ad.mount(card.querySelector('.wbb-body')) || null; } catch (e) { cleanup = null; }
      requestAnimationFrame(function () { requestAnimationFrame(function () { if (card) card.classList.add('in'); }); });
    }
    function completed() {
      if (!card || done) return;
      done = true;
      var body = card.querySelector('.wbb-body');
      if (body) { body.insertAdjacentHTML('afterbegin', '<div class="wbb-done">✓ Saved — it counts toward your tasks.</div>'); }
      setTimeout(function () { close('done'); }, 1800);
    }
    async function tick() {
      if (d.hidden || !ready()) return;
      if (!mem || mem.day !== today()) mem = load();
      place();
      hideChip();
      if (busy() || !allowed()) { if (card && Date.now() - openedAt > 1500) close('x'); return; }
      if (card) return;
      var now = Date.now();
      // A task ad done anywhere in the app in the last 10 minutes: the player is already doing tasks — no pop-up.
      if (now - (mem.done || 0) < IDLE_MS) return;
      if (now < (mem.next || 0) || (mem.offers || 0) >= MAX_OFFERS) return;
      var c = await refresh(false);
      if (c.available && !busy() && allowed()) open(true);
    }
    d.addEventListener('waiz:bonus-complete', function () {
      if (!mem) mem = load();
      mem.done = Date.now(); save();
      completed();
    });
    d.addEventListener('visibilitychange', function () { if (!d.hidden) { cache.at = 0; tick(); } });
    setInterval(tick, TICK_MS);
    setTimeout(tick, 4000);
    return { open: function () { open(false); }, close: function () { close('x'); }, completed: completed, refresh: function () { cache.at = 0; return tick(); } };
  }

  w.WaizBonusBubble = Object.freeze({ start: start });
})(window, document);

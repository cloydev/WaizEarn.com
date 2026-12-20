/* =============================================================================
   Waiz ad adapters — Monetag / AdsGram rewarded videos, separate RichAds placements.
   Shared by Learnify and Hearnify. Loaded from the page head right after
   window.WAIZ_RICHADS_CONFIG.

   RICHADS. Each app uses its own controller and publisher/app IDs. The head
   loads our verified, unmodified official tg-ob.js copy first, with remote
   fallback. The SDK keeps its normal account-controlled automatic placements.

   REWARDED. The current official SDK forwards video and banner methods to its
   video-capable mixed trigger. The provider auction chooses banner, video,
   VAST or playable content; a method name does not force a video-only auction.
   Compatible method fallbacks cover older SDKs without repeating one auction
   on no fill. The SDK's successful interaction callback plus completion of
   any displayed SDK timer is needed to report completion. Readiness, caps and
   a shared flight lock prevent early requests and duplicate creatives.

   ORDER. Hearnify tries AdsGram first and Monetag second on every rewarded
   button. Learnify keeps its server-guided Monetag / AdsGram rotation. A
   skipped or started video is never silently replaced by a second creative.

   PAIRS (operator 2026-10-31). Every ordinary rewarded button plays AdsGram
   first, then attempts Monetag in the same tap; Hearnify includes every
   rewarded button. The completed pair is ONE ad claim.
   Both Hearnify videos must complete to credit one claim and one ad. A no-fill
   or incomplete video leaves the claim unpaid and does not start the cooldown.
   Learnify retains its existing one-provider completion fallback.

   VALUE, PRELOAD: Monetag's valued/non_valued verdict is handed back and one
   Monetag ad is kept warm in the background. There is no shared cross-button
   ad cap or cooldown; each reward button applies its own limit and cooldown.

   Nothing here pays anybody. It plays an ad and says which network served;
   the server's single-use token decides whether that is worth a reward.
   ========================================================================== */
(function () {
  'use strict';
  if (window.WaizRichAds) return;

  var CFG = window.WAIZ_RICHADS_CONFIG || {};
  var APP = String(CFG.app || 'app').replace(/[^a-z0-9_-]/gi, '') || 'app';
  var ENABLED = !!CFG.enabled && !!CFG.pubId && !!CFG.appId;
  /* Every element RichAds draws for an ad (seen in the live SDK). */
  // Full-screen creatives only: an automatic push cannot make a pending
  // rewarded request look as though it displayed an interstitial.
  var AD_SELECTOR = '[id^="telegram-interstitial"],[id^="telegram-playable"],[class*="telegram-interstitial"],[class*="telegram-vast-video"],.ra-ti-container,.waiz-demo-ad';
  var SHOW_TIMEOUT_MS = 30000;     // allow the SDK's auction and video helpers to load
  var HARD_TIMEOUT_MS = 180000;    // an ad left open this long is abandoned
  /* After an auction that drew nothing, its promise may still be open; a
     late creative must not land on top of the next ad. 45 s, not the 3
     minutes it was: that froze every ad button in the app meanwhile. */
  var ORPHAN_MS = 45000;
  var MONETAG_TIMEOUT_MS = 150000; // a Monetag show that never settles is abandoned
  var HEAD_WAIT_MS = 20000;        // richinfo.co can take ~20 s to deliver tg-ob.js
  var FORMATS = Array.isArray(CFG.formats) && CFG.formats.length ? CFG.formats : ['video', 'mixed', 'interstitial'];
  /* Each rewarded format, the SDK call that serves it and the widget it needs.
     A format whose widget is not active on the account is skipped at once. */
  var METHODS = {
    mixed:        { fn: 'triggerInterstitialMixed',  widget: 'INTERSTITIAL_MIXED' },
    interstitial: { fn: 'triggerInterstitialBanner', widget: 'INTERSTITIAL_MIXED' },
    // Current official tg-ob.js forwards video AND banner to the mixed trigger.
    // INTERSTITIAL_VIDEO is not a supported widget-manager type in this SDK.
    video:        { fn: 'triggerInterstitialVideo',  widget: 'INTERSTITIAL_MIXED' },
    // Playables are selected by the same account auction; no separate SDK
    // constructor or invented trigger method is needed for the supplied tag.
    playable:     { fn: 'triggerInterstitialMixed',  widget: 'INTERSTITIAL_MIXED' },
    native:       { fn: 'triggerNativeNotification', widget: 'PUSH_STYLE' },
  };
  var COPY = CFG.copy || {};

  function msg(e) { return String((e && (e.message || e.error)) || e || '').slice(0, 120); }
  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function now() { return Date.now(); }

  /* ── 1. RichAds' controller ──────────────────────────────────────────── */
  var ctrl = null, readyP = null, bootedAt = 0, lastError = '', sdkFrom = '';
  var flight = null, holdUntil = 0, lastAdAt = 0, orphanUntil = 0;

  function isController(c) { return !!c && typeof c === 'object' && typeof c.initialize === 'function'; }
  function wm() { return (ctrl && ctrl.widgetManager) || {}; }
  function configured() { var w = wm(); return !!w.publisherId && !!(w.activeWidgetTypes || []).length; }

  /* The controller the head snippet made (RichAds' own tag). */
  async function fromHead() {
    if (!document.querySelector('script[src*="tg-ob.js"]')) return null;   // no snippet on this page
    var start = now();
    while (now() - start < HEAD_WAIT_MS) {
      if (window.__waizRichInit && isController(window.WaizRichAdsController)) return window.WaizRichAdsController;
      if (window.__waizRichFailed) return null;
      await sleep(150);
    }
    return null;
  }

  /* Our verified copy, started exactly like the snippet. A retry asks for the
     file again with a fresh query, so no cache hands back a broken copy. */
  var copyTries = 0;
  function domReady() {
    return document.readyState === 'loading' ? new Promise(function (resolve) {
      document.addEventListener('DOMContentLoaded', resolve, { once: true });
    }) : Promise.resolve();
  }
  function loadScript(url, waitMs) {
    return new Promise(function (resolve) {
      var tag = document.createElement('script');
      tag.src = copyTries++ ? url + (url.indexOf('?') === -1 ? '?' : '&') + 'r=' + now() : url;
      tag.async = true;
      var done = false, started = now();
      var finish = function (ok) { if (!done) { done = true; clearInterval(tick); resolve(ok); } };
      tag.addEventListener('error', function () { finish(false); });
      var tick = setInterval(function () {
        if (typeof window.TelegramAdsController === 'function') finish(true);
        else if (now() - started > waitMs) finish(false);
      }, 150);
      (document.head || document.documentElement).appendChild(tag);
    });
  }
  async function fromCopy() {
    await domReady(); // Embedded selectors must exist before SDK process().
    if (isController(window.WaizRichAdsController)) return window.WaizRichAdsController;
    if (!CFG.sdkUrl) return null;
    if (typeof window.TelegramAdsController !== 'function' && !isController(window.TelegramAdsController)
        && !(await loadScript(String(CFG.sdkUrl), 15000))) return null;
    if (isController(window.TelegramAdsController)) return window.TelegramAdsController;
    var init = { pubId: String(CFG.pubId), appId: String(CFG.appId) };
    if (CFG.debug) init.debug = true;
    var c = new window.TelegramAdsController();
    window.WaizRichAdsController = c;
    window.__waizRichInit = init;      // a late head load then leaves it alone
    try { await Promise.resolve(c.initialize(init)); } catch (e) { lastError = 'init:' + msg(e); }
    return c;
  }

  /* Ask the server to refresh its copy, once per session, after the page has
     settled. It answers at once when the copy is fresh. */
  function refreshSdkCopy() {
    if (!CFG.sdkRefresh) return;
    try { if (sessionStorage.getItem('waiz_richads_sdk_refresh')) return; sessionStorage.setItem('waiz_richads_sdk_refresh', '1'); } catch (_) {}
    setTimeout(function () { try { fetch(CFG.sdkRefresh, { method: 'GET', keepalive: true, credentials: 'omit', cache: 'no-store' }).catch(function () {}); } catch (_) {} }, 8000);
  }

  function boot() {
    bootedAt = now();
    return (async function () {
      if (!ctrl) {
        ctrl = await fromHead();
        sdkFrom = ctrl ? (window.__waizRichSdkSource || 'richinfo') : '';
        if (!ctrl) { ctrl = await fromCopy(); sdkFrom = ctrl ? 'copy' : ''; }
      }
      if (!ctrl) { lastError = window.__waizRichFailed ? 'sdk:' + msg(window.__waizRichFailed) : 'sdk_missing'; return false; }
      /* initialize() can reject ("Telegram ID not found" outside Telegram)
         while still loading the publisher config. Readiness is the config
         landing, never the promise settling. */
      for (var i = 0; i < 80 && !configured(); i++) await sleep(100);
      if (configured()) lastError = '';
      else if (!lastError) lastError = 'not_configured';
      return configured();
    })();
  }
  function ready(retry) {
    if (!ENABLED) return Promise.resolve(false);
    if (!readyP || (retry && !configured() && now() - bootedAt > 15000)) readyP = boot();
    return readyP;
  }

  /* ── 2. one ad, with its real lifecycle ──────────────────────────────────
     The SDK promise is the reward signal, but on its own it can hang: a
     request that never draws anything never settles. So the ad's own
     elements are watched too:
       nothing drawn within 12 s          → no fill
       drawn, removed, promise still open → closed without completing
     A request abandoned while its promise is still open holds RichAds for
     30 s, because the SDK has ONE overlay. */
  function watchAd() {
    var st = { shown: 0, gone: 0, node: null, timer: null };
    var host = document.body || document.documentElement;
    var mo = new MutationObserver(function (list) {
      for (var i = 0; i < list.length; i++) {
        var rec = list[i], j, n;
        for (j = 0; j < rec.addedNodes.length; j++) {
          n = rec.addedNodes[j];
          if (!st.shown && n.nodeType === 1) {
            var ad = n.matches(AD_SELECTOR) ? n : n.querySelector(AD_SELECTOR);
            if (ad) { st.shown = now(); st.node = ad; }
          }
        }
        for (j = 0; j < rec.removedNodes.length; j++) {
          n = rec.removedNodes[j];
          if (st.node && !st.gone && (n === st.node || (n.nodeType === 1 && n.contains(st.node)))) st.gone = now();
        }
      }
      if (st.node && !st.timer) st.timer = st.node.querySelector('#ra-ti-timer');
    });
    mo.observe(host, { childList: true, subtree: true });
    st.stop = function () { mo.disconnect(); };
    return st;
  }

  function nativeHint() {
    try {
      var el = document.createElement('div');
      el.setAttribute('role', 'status');
      el.textContent = COPY.nativeHint || 'Tap the ad to collect your reward';
      el.style.cssText = 'position:fixed;left:50%;top:calc(env(safe-area-inset-top,0px) + 14px);transform:translateX(-50%);'
        + 'z-index:2147483647;max-width:88vw;padding:9px 16px;border-radius:999px;background:rgba(10,14,24,.92);color:#fff;'
        + 'font:700 13px/1.25 system-ui,-apple-system,Segoe UI,Roboto,sans-serif;box-shadow:0 8px 24px rgba(0,0,0,.35);'
        + 'pointer-events:none;text-align:center';
      (document.body || document.documentElement).appendChild(el);
      return el;
    } catch (_) { return null; }
  }

  /* The SDK's own cap for a widget. Read defensively: an SDK build without
     isCapped simply never reports one. */
  function capped(widget) {
    try { return !!(ctrl && typeof ctrl.isCapped === 'function' && ctrl.isCapped(widget)); } catch (_) { return false; }
  }
  function widgetActive(widget) {
    var active = wm().activeWidgetTypes;
    if (!Array.isArray(active) || !active.length) return true;   // unknown yet: let the SDK answer
    if (active.indexOf(widget) !== -1) return true;
    return widget === 'INTERSTITIAL_VIDEO' && !!wm().interstitialVideoOldStyleEnabled;
  }

  function runFormat(format) {
    var spec = METHODS[format];
    if (!spec || format === 'native') return Promise.resolve({ filled: false, error: 'unsupported_rewarded_format', format: format });
    var method = spec.fn;
    var fn = ctrl && ctrl[method];
    if (typeof fn !== 'function') return Promise.resolve({ filled: false, error: 'no_method', format: format, method: method });
    if (!widgetActive(spec.widget)) return Promise.resolve({ filled: false, error: 'widget_off', format: format, method: method });
    if (capped(spec.widget)) return Promise.resolve({ filled: false, error: 'capped', capped: true, format: format, method: method });
    return new Promise(function (resolve) {
      var started = now(), settled = false, watch = watchAd(), hint = null, pending = true, verdict = null;
      var tick = setInterval(check, 250);
      function end(r) {
        if (settled) return;
        settled = true;
        clearInterval(tick);
        watch.stop();
        if (hint && hint.parentNode) hint.parentNode.removeChild(hint);
        if (r.stranded && pending) {
          holdUntil = now() + 30000;
          // The SDK has no public cancel method. A late auction must not draw
          // on top of Monetag after our show timeout has released the caller.
          orphanUntil = now() + ORPHAN_MS;
        }
        r.format = format; r.method = method; r.duration_ms = now() - started;
        resolve(r);
      }
      function check() {
        var t = now();
        // Video callbacks can resolve on a tap before the SDK timer ends.
        // A callback plus the completed timer is required when a timer exists.
        if (verdict && (!watch.timer || watch.timer.dataset.isCompleted === 'true')) return end(verdict);
        if (!watch.shown && t - started > SHOW_TIMEOUT_MS) return end({ filled: false, error: 'no_show', stranded: true });
        if (watch.shown && format === 'native' && !hint) hint = nativeHint();
        if (watch.gone && t - watch.gone > 1500) return end({ filled: false, error: verdict ? 'closed_before_timer' : 'closed_unsettled', dismissed: true, stranded: pending });
        if (t - started > HARD_TIMEOUT_MS) return end({ filled: false, error: 'timeout', stranded: true });
      }
      var p;
      try { p = fn.call(ctrl, false); } catch (e) { pending = false; return end({ filled: false, error: msg(e) || 'threw' }); }
      if (!p || typeof p.then !== 'function') { pending = false; return end({ filled: false, error: 'no_completion_signal' }); }
      Promise.resolve(p).then(
        function (v) {
          pending = false;
          if (settled) { orphanUntil = 0; return; }
          var completed = v === 'success' || v === true || (v && typeof v === 'object' &&
            (v.success === true || v.completed === true || v.status === 'completed' || v.status === 'success') &&
            v.filled !== false && v.success !== false && v.status !== 'error' && v.status !== 'cancelled');
          if (!completed) return end({ filled: false, error: 'not_completed' });
          // Observe nodes added in the same task before examining their timer.
          Promise.resolve().then(function () {
            if (watch.node && !watch.timer) watch.timer = watch.node.querySelector('#ra-ti-timer');
            verdict = { filled: true, result: typeof v === 'string' ? v : 'ok' };
            check();
          });
        },
        function (e) { pending = false; if (settled) { orphanUntil = 0; return; } end({ filled: false, error: msg(e) || 'no_fill' }); }
      );
    });
  }

  function miss(error, o, extra) {
    var r = { network: 'richads', filled: false, error: error || 'no_fill', placement: (o && o.placement) || '', ymid: (o && o.ymid) || '' };
    if (extra) for (var k in extra) r[k] = extra[k];
    return r;
  }

  /* Video-capable mixed auction. Aliases must never request the same auction
     repeatedly after a genuine no-fill; fallback methods are for older SDKs. */
  function showRewarded(o) {
    o = o || {};
    if (!ENABLED) return Promise.resolve(miss('disabled', o));
    if (now() < orphanUntil) return Promise.resolve(miss('pending_sdk_request', o, { busy: true, pending: true }));
    if (flight) return Promise.resolve(miss('busy', o, { busy: true }));
    if (now() < holdUntil) return Promise.resolve(miss('cooling_off', o));
    flight = (async function () {
      var ok = await ready();
      // Any failed start gets one fresh attempt (at most every 15 s).
      if (!ok) ok = await ready(true);
      if (!ok) return miss(lastError || 'not_configured', o);
      var errors = [], requested = {};
      // The ranking button promises a rewarded video. Do not fall back to a
      // mixed/banner auction for this placement.
      var formats = o.placement === 'rank_boost' ? ['video'] : FORMATS;
      for (var i = 0; i < formats.length; i++) {
        var spec = METHODS[formats[i]];
        if (spec && requested[spec.widget]) continue;
        var r = await runFormat(formats[i]);
        if (spec && r.error !== 'no_method' && r.error !== 'unsupported_rewarded_format') requested[spec.widget] = true;
        if (r.filled) {
          lastAdAt = now();
          lastError = '';
          return { network: 'richads', filled: true, format: r.format, method: r.method, duration_ms: r.duration_ms,
                   result: r.result, placement: o.placement || '', ymid: o.ymid || '' };
        }
        errors.push(r.format + ':' + r.error);
        if (r.dismissed) { lastError = errors.join(' '); return miss('closed', o, { dismissed: true, tried: errors }); }
        if (r.stranded) { lastError = errors.join(' '); return miss(r.error, o, { pending: true, tried: errors }); }
      }
      lastError = errors.join(' ') || 'no_fill';
      return miss(lastError, o, { tried: errors });
    })();
    return flight.then(function (r) { flight = null; beacon(); return r; }, function (e) { flight = null; return miss(msg(e), o); });
  }

  /* Embedded banners are initialized by the SDK from publisher settings.
     Never manufacture a placement or force an inactive widget into its auction. */
  function embeddedStatus() {
    var w = wm(), selector = String(CFG.embeddedSelector || ''), target = null, matches = 0;
    try { if (selector) target = document.querySelector(selector); } catch (_) {}
    var placements = Array.isArray(w.EMBEDDED_BANNER_DATA) ? w.EMBEDDED_BANNER_DATA : [];
    var selectors = placements.map(function (p) { return String((p && p.selector) || ''); }).filter(Boolean).slice(0, 12);
    selectors.forEach(function (s) { try { matches += document.querySelectorAll(s).length; } catch (_) {} });
    var image = target && target.querySelector('.banner-block-tg img');
    var rendered = !!(image && image.complete && image.naturalWidth > 0);
    var active = (w.activeWidgetTypes || []).indexOf('EMBEDDED_BANNER') !== -1;
    var error = !selector ? 'no_local_placement' : (!target ? 'target_missing' :
      (!active ? 'widget_inactive' : (!selectors.length ? 'placement_missing' :
        (!matches ? 'selector_mismatch' : (w.embeddedBannerAutoMode === false ? 'auto_mode_off' : '')))));
    return { selector: selector, targetPresent: !!target, active: active, autoMode: !!w.embeddedBannerAutoMode,
      configuredSelectors: selectors, matchedTargets: matches, rendered: rendered, error: error };
  }
  function watchEmbedded() {
    var target;
    try { target = CFG.embeddedSelector && document.querySelector(CFG.embeddedSelector); } catch (_) {}
    if (!target) return;
    var observer = new MutationObserver(beacon);
    observer.observe(target, { childList: true, subtree: true, attributes: true, attributeFilter: ['src'] });
    target.addEventListener('load', beacon, true);
    target.addEventListener('error', beacon, true);
  }
  function status() {
    var w = wm();
    return {
      configured: configured(), publisherId: w.publisherId || null, appId: w.appId || null,
      widgetTypes: w.widgetTypes || {}, activeWidgetTypes: w.activeWidgetTypes || [],
      videoOldStyle: !!w.interstitialVideoOldStyleEnabled, bannerOldStyle: !!w.interstitialBannerOldStyleEnabled,
      autoMode: !!(w.pushStyleAutoMode || w.interstitialMixedAutoMode),
      sdkMethods: Object.keys(METHODS).filter(function (f) { return typeof (ctrl && ctrl[METHODS[f].fn]) === 'function'; }),
      rewardedWidget: 'INTERSTITIAL_MIXED',
      mixedCapped: capped('INTERSTITIAL_MIXED'),
      sdkSource: sdkFrom,
      embedded: embeddedStatus(),
      lastError: lastError,
    };
  }
  /* Which widgets the account has attached and activated is only knowable
     from inside the player's WebView. Reported once per session, and again
     when it changes, to the dashboard's Ad Management page. */
  function beacon() {
    if (!CFG.beacon) return;
    try {
      var s = status(), body = JSON.stringify({ richads_status: s }), key = 'waiz_richads_beacon_' + APP;
      if (sessionStorage.getItem(key) === body) return;
      fetch(CFG.beacon, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true, credentials: 'same-origin' })
        .then(function () { try { sessionStorage.setItem(key, body); } catch (_) {} })
        .catch(function () {});
    } catch (_) {}
  }

  /* ── 3. the rotation ───────────────────────────────────────────────────── */
  var memo = {}, missUntil = {}, AdsgramControllers = {};
  var Rotation = {
    key: function (app) { return 'waiz_ad_last_served_' + app; },
    read: function (app) {
      var raw = '';
      try { raw = localStorage.getItem(this.key(app)) || ''; } catch (_) { raw = memo[app] || ''; }
      var parts = String(raw || memo[app] || '').split('|');
      return { network: ['richads', 'monetag', 'adsgram'].indexOf(parts[0]) !== -1 ? parts[0] : '', at: Number(parts[1] || 0) || 0 };
    },
    last: function (app) { return this.read(app).network; },
    served: function (app, network) {
      if (['monetag', 'richads', 'adsgram'].indexOf(network) === -1) return;
      var v = network + '|' + now();
      memo[app] = v;
      try { localStorage.setItem(this.key(app), v); } catch (_) {}
      delete missUntil[app + ':' + network];
    },
    missed: function (app, network) { missUntil[app + ':' + network] = now() + (network === 'richads' ? 45000 : 20000); },
    /* Who goes first. "backup" (the default): Monetag, then RichAds when
       Monetag has nothing. "alternate": the device remembers the last network
       that served and the other one goes first; on a device with no memory
       yet the server's pick decides, and with neither, Monetag goes first. */
    order: function (app, hint, available) {
      var avail = Array.isArray(available) ? available : ['monetag', 'richads'];
      if (CFG.rotation !== 'alternate') {
        return ['monetag', 'richads'].filter(function (n) { return avail.indexOf(n) !== -1 && (missUntil[app + ':' + n] || 0) <= now(); });
      }
      var last = this.last(app);
      var first = last ? (last === 'monetag' ? 'richads' : 'monetag') : (hint === 'richads' ? 'richads' : 'monetag');
      var second = first === 'monetag' ? 'richads' : 'monetag';
      if ((missUntil[app + ':' + first] || 0) > now() && avail.indexOf(second) !== -1) { var t = first; first = second; second = t; }
      return [first, second].filter(function (n) { return avail.indexOf(n) !== -1 && (missUntil[app + ':' + n] || 0) <= now(); });
    },
  };
  /* The server's own view of the last network that served this player — so a
     new device continues the same alternation instead of restarting. */
  if (['monetag', 'richads'].indexOf(CFG.lastServed) !== -1) {
    if (!Rotation.last(APP)) Rotation.served(APP, CFG.lastServed);
  }

  /* ── 4. Shared pacing disabled ──────────────────────────────────────────
     Keep the no-op methods for older integrations. All limits belong to each
     reward button's feature handler. */
  var Pacer = {
    record: function () {},
    wait: function () { return { wait: 0, reason: '', recent: 0 }; },
  };

  /* ── 5. Monetag preloading ───────────────────────────────────────────────
     Monetag's guidance: preload rewarded interstitials so the ad is ready when
     the player taps (`show_XXX({type:'preload'})`). One ad is kept warm at a
     time, after the page settles and after each Monetag ad, never while an ad
     is on screen. */
  var playing = null, monetagPending = false;
  var Monetag = {
    zone: String(CFG.monetagZone || ''),
    inflight: null, warm: false, warmAt: 0,
    fn: function () { return this.zone ? window['show_' + this.zone] : null; },
    preload: function () {
      var self = this, fn = this.fn();
      if (!CFG.monetag || typeof fn !== 'function' || this.inflight || playing || flight || document.hidden) return;
      if (this.warm && now() - this.warmAt < 240000) return;
      this.inflight = Promise.resolve()
        .then(function () { return fn({ type: 'preload', timeout: 15 }); })
        .then(function () { self.warm = true; self.warmAt = now(); }, function () { self.warm = false; })
        .then(function () { self.inflight = null; });
    },
    /* A show must not overlap a preload still loading — overlapping calls
       break the Monetag SDK. Wait for it, briefly. */
    settle: function () { return this.inflight ? Promise.race([this.inflight, sleep(6000)]) : Promise.resolve(); },
    later: function (ms) { var self = this; setTimeout(function () { self.preload(); }, ms); },
  };
  if (document.readyState === 'complete') Monetag.later(4000);
  else window.addEventListener('load', function () { Monetag.later(4000); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden) Monetag.later(1500); });

  var monetagTurns = 0;
  try { monetagTurns = Number(localStorage.getItem('waiz_monetag_turns_' + APP) || 0) || 0; } catch (_) {}
  function advanceMonetag() { monetagTurns++; try { localStorage.setItem('waiz_monetag_turns_' + APP, String(monetagTurns)); } catch (_) {} }
  function formatFor(placement) {
    if (APP === 'learnify' || APP === 'hearnify') return 'end';
    if (!CFG.monetagPopup) return 'end';
    placement = String(placement || '');
    var list = Array.isArray(CFG.popupClaimPlacements) ? CFG.popupClaimPlacements : [];
    return list.some(function (p) { return p.slice(-1) === '_' ? placement.indexOf(p) === 0 : placement === p; }) ? 'pop' : 'end';
  }
  function popupDue(o) {
    if (APP === 'learnify' || APP === 'hearnify') return false;
    return CFG.monetagPopup && !CFG.demo && CFG.monetagPopupAlternate !== false
      && /^[a-f0-9]{64}$/.test(String(o.ymid || '')) && monetagTurns % 2 === 1;
  }
  // Tokens arrive after an API await, which loses browser user activation.
  // An explicit consent button calls the SDK synchronously in its click handler.
  function popupOffer(o) {
    return new Promise(function (resolve, reject) {
      var previous = document.activeElement, host = document.createElement('div');
      host.className = 'waiz-popup-claim';
      host.style.cssText = 'position:fixed;inset:0;z-index:2147483647;display:flex;align-items:center;justify-content:center;box-sizing:border-box;padding:max(16px,env(safe-area-inset-top)) max(16px,env(safe-area-inset-right)) max(16px,env(safe-area-inset-bottom)) max(16px,env(safe-area-inset-left));overflow:auto;background:rgba(4,8,18,.85);backdrop-filter:blur(10px);color:#f8fafc;font:16px/1.5 system-ui;';
      var style = document.createElement('style');
      style.textContent = '.waiz-popup-claim .waiz-offer-button:focus-visible{outline:3px solid #67e8f9!important;outline-offset:4px}.waiz-popup-claim .waiz-offer-primary:hover{background:#fde047!important}.waiz-popup-claim .waiz-offer-secondary:hover{background:#243550!important}';
      host.appendChild(style);
      var card = document.createElement('section');
      card.setAttribute('role', 'dialog'); card.setAttribute('aria-modal', 'true'); card.setAttribute('aria-label', 'Choose your reward ad');
      card.style.cssText = 'box-sizing:border-box;display:flex;flex-direction:column;gap:14px;width:min(400px,100%);max-height:calc(100dvh - 32px);overflow:auto;padding:24px;border:1px solid #415575;border-radius:24px;background:linear-gradient(145deg,#1a2942,#101a2c);box-shadow:0 24px 80px #0009;text-align:left;color:#f8fafc;';
      var badge = document.createElement('span'); badge.textContent = 'YOUR REWARD';
      badge.style.cssText = 'align-self:flex-start;padding:5px 10px;border:1px solid #facc154d;border-radius:999px;background:#facc1517;color:#fde68a;font:800 11px/1.4 system-ui;letter-spacing:.12em;';card.appendChild(badge);
      var title = document.createElement('h3'); title.textContent = String(o.rewardLabel || 'Collect your reward');
      title.style.cssText = 'margin:0;color:#fff;font:800 25px/1.2 system-ui;letter-spacing:-.025em;overflow-wrap:anywhere;';card.appendChild(title);
      var copy = document.createElement('p'); copy.textContent = 'Open the sponsored offer, then return here. Your reward is collected after the visit is confirmed.';
      copy.style.cssText = 'margin:0;color:#c7d5e8;font:400 14px/1.6 system-ui;';card.appendChild(copy);
      var open = document.createElement('button'), video = document.createElement('button'), cancel = document.createElement('button');
      [open, video, cancel].forEach(function (b) { b.type = 'button'; b.className = 'waiz-offer-button'; b.style.cssText = 'appearance:none;box-sizing:border-box;display:flex;align-items:center;justify-content:center;flex:none;width:100%;min-height:52px;margin:0;padding:14px 16px;border:1px solid transparent;border-radius:13px;cursor:pointer;font:800 15px/1.4 system-ui;letter-spacing:normal;text-align:center;white-space:normal;opacity:1;visibility:visible;text-shadow:none;'; card.appendChild(b); });
      open.classList.add('waiz-offer-primary');open.style.background = '#facc15';open.style.color = '#162033';open.style.borderColor = '#fde047';open.style.boxShadow = '0 4px 0 #a97905,0 8px 20px #facc1526';
      video.classList.add('waiz-offer-secondary');video.style.background = '#182841';video.style.color = '#edf5ff';video.style.borderColor = '#4b6386';
      cancel.style.background = 'transparent';cancel.style.color = '#b9c9dd';cancel.style.minHeight = '40px';cancel.style.padding = '8px 12px';
      open.textContent = 'Visit sponsored offer'; video.textContent = 'Watch an ad instead'; cancel.textContent = 'Cancel';
      var note = document.createElement('small'); note.textContent = 'The sponsored offer opens outside this app.';
      note.style.cssText = 'display:block;color:#94aac7;text-align:center;font:400 12px/1.5 system-ui;';card.appendChild(note);
      host.appendChild(card); document.body.appendChild(host); open.focus();
      var timer = setTimeout(function () { clean(); resolve({ waiz_cancelled: true }); }, 90000);
      function clean() { clearTimeout(timer); host.remove(); document.removeEventListener('keydown', keys); if (previous && previous.focus) previous.focus(); }
      function keys(e) {
        if (e.key === 'Escape') cancel.click();
        if (e.key === 'Tab') { var list = [open, video, cancel], i = list.indexOf(document.activeElement); e.preventDefault(); list[(i + (e.shiftKey ? 2 : 1)) % 3].focus(); }
      }
      document.addEventListener('keydown', keys);
      cancel.onclick = function () { clean(); resolve({ waiz_cancelled: true }); };
      video.onclick = function () { clean(); Promise.resolve().then(o.monetag).then(resolve, reject); };
      open.onclick = function () {
        var fn = Monetag.fn(), promise;
        if (typeof fn !== 'function') { clean(); reject(new Error('sdk_not_ready')); return; }
        try { promise = fn({ type: 'pop', ymid: String(o.ymid), requestVar: String(o.placement || 'reward'), catchIfNoFeed: true }); }
        catch (e) { clean(); reject(e); return; }
        clean();
        Promise.resolve(promise).then(async function (demoResult) {
          if (CFG.demo) { resolve(demoResult); return; }
          // Default popup Promises resolve on the opening attempt. Poll the
          // authenticated S2S event rather than pretending a video was watched.
          for (var i = 0; i < 20; i++) {
            var controller = typeof AbortController === 'function' ? new AbortController() : null;
            var pollTimer = controller ? setTimeout(function () { controller.abort(); }, 5000) : null;
            try {
              var response = await fetch(CFG.confirmationUrl + '?app=' + encodeURIComponent(APP) + '&token=' + encodeURIComponent(o.ymid), { credentials: 'same-origin', cache: 'no-store', signal: controller ? controller.signal : undefined });
              var status = response.ok ? await response.json() : null;
              if (status && status.confirmed && status.event && status.event.reward_event_type === 'valued') { resolve(Object.assign({}, status.event, { waiz_format: 'pop' })); return; }
            } catch (_) {} finally { if (pollTimer) clearTimeout(pollTimer); }
            await sleep(1500);
          }
          resolve({ waiz_unconfirmed: true });
        }, reject);
      };
    });
  }

  /* One rewarded ad, from whichever button asked.
       o.app       the app slug (defaults to this page's)
       o.placement what the ad is for
       o.ymid      the server's single-use claim token
       o.hint      the network the server would prefer (optional)
       o.monetag   async () => true when a Monetag rewarded ad completed
     Resolves { filled, network, tried, richads?, dismissed? }. Never throws. */
  function play(o) {
    /* One ad at a time, from every button in the app. A tap during an ad is
       answered "busy" — it can never start a second ad or skip a turn. */
    if (playing) return Promise.resolve({ filled: false, busy: true, network: 'none', tried: [] });
    if (monetagPending) return Promise.resolve({ filled: false, busy: true, pending: true, network: 'none', tried: [] });
    if (now() < orphanUntil) return Promise.resolve({ filled: false, busy: true, pending: true, network: 'richads', tried: [] });
    playing = (pairWanted(String((o && o.app) || APP), o || {}) ? playPair(o || {}) : playOnce(o)).then(function (r) { playing = null; return r; }, function (e) { playing = null; return { filled: false, network: 'none', error: msg(e), tried: [] }; });
    return playing;
  }
  /* ── one tap, two videos ── */
  var PAIR_APPS = Array.isArray(CFG.pairApps) ? CFG.pairApps.map(String) : ['learnify', 'hearnify'];
  var PAIR_SKIP = /^(quiz|battle|exam|duel)/;   // the quiz and the games keep one ad per beat
  var halfDone = {};
  function pairWanted(app, o) {
    if (o.pair === false) return false;
    if (o.pair === true) return true;
    /* Owner, 2026-11-20: taps alternate per player — the server's AdsGram turn plays AdsGram ONLY (Monetag covers a
       no-fill), its Monetag turn plays the Monetag + AdsGram pair. Half the Monetag impressions, every tap still pays. */
    if (o.hint === 'adsgram') return false;
    if (app === 'hearnify') return true;
    return PAIR_APPS.indexOf(app) !== -1 && !PAIR_SKIP.test(String(o.placement || ''));
  }
  function onlyNet(o, net) { var a = Array.isArray(o.allowedNetworks) ? o.allowedNetworks : null; return a && a.indexOf(net) === -1 ? [] : [net]; }
  async function playPair(o) {
    var app = String(o.app || APP), key = app + ':' + String(o.ymid || o.placement || 'reward');
    if (app === 'hearnify') return playHearnifyPair(o);
    var kept = halfDone[key] && now() - halfDone[key].at < 1200000 ? halfDone[key].outcome : null;
    var first = kept;
    if (!first) {
      first = await playOnce(Object.assign({}, o, { allowedNetworks: onlyNet(o, 'monetag'), hint: 'monetag' }));
      if (!first.filled) {
        // A dismissed, paced, pending or uncounted Monetag video ends the tap; an empty one leaves AdsGram alone.
        if (first.dismissed || first.busy || first.pending || first.paced || first.nonValued || first.unconfirmed) return first;
        var alone = await playOnce(Object.assign({}, o, { allowedNetworks: onlyNet(o, 'adsgram'), hint: 'adsgram' }));
        alone.tried = (first.tried || []).concat(alone.tried || []);
        if (alone.filled) alone.pair = { videos: 1, adsgram: { result: alone.adsgram, blockId: alone.blockId } };
        return alone;
      }
    }
    var second = await playOnce(Object.assign({}, o, { allowedNetworks: onlyNet(o, 'adsgram'), hint: 'adsgram', pace: 'server', noStamp: true, quietNoFill: true }));
    var tried = (first.tried || []).concat(second.tried || []);
    if (second.filled) {
      delete halfDone[key];
      return Object.assign({}, first, { tried: tried, adsgram: second.adsgram || null, blockId: second.blockId || '', pair: { videos: 2, monetag: { value: first.value || '', price: first.price == null ? null : first.price },
        adsgram: { result: second.adsgram, blockId: second.blockId } } });
    }
    if (second.dismissed) {
      halfDone[key] = { outcome: first, at: now() };
      return { filled: false, dismissed: true, half: true, network: 'adsgram', tried: tried };
    }
    // AdsGram had nothing to show (or is not set up): the Monetag video is this tap's one ad.
    delete halfDone[key];
    return Object.assign({}, first, { tried: tried, pair: { videos: 1, monetag: { value: first.value || '', price: first.price == null ? null : first.price } } });
  }
  async function playHearnifyPair(o) {
    /* On a pair turn, play both when both have inventory. A no-fill before a
       video starts falls back to the other provider and still honors the
       single-use reward token; a started/skipped video remains incomplete. */
    var ads = await playOnce(Object.assign({}, o, {
      allowedNetworks: onlyNet(o, 'adsgram'), hint: 'adsgram', pace: 'server', quietNoFill: true, noStamp: true,
    }));
    if (!ads.filled) {
      if (ads.dismissed || ads.busy || ads.pending || ads.paced || ads.nonValued || ads.unconfirmed) return ads;
      var monetagSolo = await playOnce(Object.assign({}, o, {
        allowedNetworks: onlyNet(o, 'monetag'), hint: 'monetag', pace: 'server', quietNoFill: true,
      }));
      monetagSolo.tried = (ads.tried || []).concat(monetagSolo.tried || []);
      if (monetagSolo.filled) monetagSolo.pair = { videos: 1, monetag: { value: monetagSolo.value || '', price: monetagSolo.price == null ? null : monetagSolo.price } };
      return monetagSolo;
    }

    var monetag = await playOnce(Object.assign({}, o, {
      allowedNetworks: onlyNet(o, 'monetag'), hint: 'monetag', pace: 'server', noStamp: true, quietNoFill: true,
    }));
    var pair = { videos: 1, adsgram: { result: ads.adsgram, blockId: ads.blockId } };
    var tried = (ads.tried || []).concat(monetag.tried || []);
    if (!monetag.filled) {
      if (monetag.dismissed || monetag.busy || monetag.pending || monetag.paced || monetag.nonValued || monetag.unconfirmed) return Object.assign({}, monetag, { tried:tried });
      stampAd(o, 'hearnify');
      return Object.assign({}, ads, { tried: tried, pair: { videos: 1, adsgram: { result: ads.adsgram, blockId: ads.blockId } } });
    }
    pair.videos = 2;
    pair.monetag = { value: monetag.value || '', price: monetag.price == null ? null : monetag.price };
    stampAd(o, 'hearnify');
    return Object.assign({}, monetag, { tried: tried, adsgram: ads.adsgram || null, blockId: ads.blockId || '', pair: pair });
  }
  function stampAd(o, app) { if (!o.noStamp) Pacer.record(app, o.placement); lastAdAt = now(); }
  /* Two AdsGram Rewarded blocks per app (owner, 2026-11-20): every AdsGram video alternates block 1 / block 2 — one tap
     block 1, the next block 2 — remembered per app on this device (in memory when storage is blocked). The server and
     the Reward URL callbacks accept both blocks. */
  var agTurnMem = {};
  function agBlocks() {
    var ids = Array.isArray(CFG.adsgramBlockIds) ? CFG.adsgramBlockIds.map(String).filter(Boolean) : [];
    if (!ids.length && CFG.adsgramBlockId) ids = [String(CFG.adsgramBlockId)];
    return ids;
  }
  function agBlockTake(app, o) {
    var ids = agBlocks();
    /* Claim-bound block selection comes from the server so another phone,
       browser storage reset, or no-fill cannot desynchronise the player's
       rotation from the single-use reward token. */
    var assigned = String(o && o.adsgramBlockId || '');
    if (assigned) return /^[1-9][0-9]{0,11}$/.test(assigned) ? assigned : '';
    if (ids.length < 2) return ids[0] || '';
    var key = 'waizAgTurn:' + app, n = agTurnMem[key] || 0;
    try { n = Number(localStorage.getItem(key)) || 0; localStorage.setItem(key, String(n + 1)); } catch (e) { agTurnMem[key] = n + 1; }
    return ids[n % ids.length];
  }
  async function playOnce(o) {
    o = o || {};
    var app = String(o.app || APP);
    var daily = app === 'learnify' && o.placement === 'daily_ad_watch';
    var allowed = Array.isArray(o.allowedNetworks) ? o.allowedNetworks : null;
    /* AdsGram serves only on server-allowed calls; Hearnify pairs attempt it
       first. Never treat a sponsor Task block as a rewarded video block. */
    var assignedAdsgramBlock = String(o.adsgramBlockId || '');
    var hasServerAssignedAdsgramBlock = /^[1-9][0-9]{0,11}$/.test(assignedAdsgramBlock);
    var adsgramHere = (!allowed || allowed.indexOf('adsgram') !== -1) && (
      (CFG.adsgram === true && agBlocks().length > 0) ||
      (Array.isArray(allowed) && allowed.indexOf('adsgram') !== -1 && hasServerAssignedAdsgramBlock)
    );
    /* Learnify and Hearnify always use rewarded video, including legacy popup callers. */
    var requestedPopup = app !== 'learnify' && app !== 'hearnify' && (o.format === 'pop' || (!o.format && formatFor(o.placement) === 'pop' && !(adsgramHere && o.hint === 'adsgram')));
    if (requestedPopup && (!CFG.monetagPopup || !/^[a-f0-9]{64}$/.test(String(o.ymid || '')))) {
      return { filled: false, error: 'popup_unavailable', network: 'none', tried: [] };
    }
    /* Pacing first: a paced tap never reaches an ad network at all.
       o.pace === 'server': the server already decided this ad is due, so the
       client must not stall the activity with a countdown. */
    var pace = Pacer.wait(app, o.placement);
    if (pace.wait > 0 && o.force !== 'unpaced' && o.pace !== 'server') {
      return { filled: false, paced: true, wait: pace.wait, reason: pace.reason, network: 'none', tried: [] };
    }
    var available = [];
    if (CFG.monetag !== false && typeof o.monetag === 'function' && o.monetagReady !== false) available.push('monetag');
    if (app !== 'learnify' && app !== 'hearnify' && !daily && ENABLED && o.richads !== false) available.push('richads');
    if (adsgramHere && !requestedPopup) available.push('adsgram');
    if (allowed) available = available.filter(function (n) { return allowed.indexOf(n) !== -1; });
    // AdsGram's turns follow the server's per-player history (o.hint), including across devices; the other
    // networks keep their own rotation, and each covers the other's no-fill.
    var order = requestedPopup ? (available.indexOf('monetag') !== -1 && (missUntil[app + ':monetag'] || 0) <= now() ? ['monetag'] : [])
      : daily ? [o.hint === 'adsgram' ? 'adsgram' : 'monetag', o.hint === 'adsgram' ? 'monetag' : 'adsgram']
      .filter(function (n) { return available.indexOf(n) !== -1; })
      : available.indexOf('adsgram') !== -1 ? (function () {
          var rest = Rotation.order(app, o.hint === 'adsgram' ? '' : o.hint, available.filter(function (n) { return n !== 'adsgram'; }));
          return o.hint === 'adsgram' ? ['adsgram'].concat(rest) : rest.concat(['adsgram']);
        })() : Rotation.order(app, o.hint, available);
    if (app === 'learnify' || app === 'hearnify') {
      var preferred = ['monetag', 'adsgram'].indexOf(o.hint) !== -1 ? o.hint : (Rotation.last(app) === 'monetag' ? 'adsgram' : 'monetag');
      order = [preferred, preferred === 'monetag' ? 'adsgram' : 'monetag'].filter(function (n) { return available.indexOf(n) !== -1; });
    }
    var tried = [];
    for (var i = 0; i < order.length; i++) {
      var net = order[i];
      if (net === 'adsgram') {
        if (!window.Adsgram || typeof window.Adsgram.init !== 'function') { tried.push('adsgram:not_ready'); continue; }
        var rewardedStarted = false, skipped = false, adsgramController = null;
        var onStart = function () { rewardedStarted = true; };
        var onSkip = function () { skipped = true; };
        // Listening replaces Adsgram's own "no ads" alert: with no banner this tap simply moves to Monetag.
        var onBannerNotFound = function () {};
        var agBlock = agBlockTake(app, o);
        if (!agBlock) { tried.push('adsgram:invalid_block'); continue; }
        try {
          // One controller per block for the page's lifetime (docs.adsgram.ai: init once, show many times).
          adsgramController = AdsgramControllers[agBlock] ||
            (AdsgramControllers[agBlock] = window.Adsgram.init({ blockId: agBlock, debug: false }));
          adsgramController.addEventListener('onStart', onStart);
          adsgramController.addEventListener('onSkip', onSkip);
          if (i < order.length - 1 || o.quietNoFill) adsgramController.addEventListener('onBannerNotFound', onBannerNotFound);
          // Keep the global one-ad lock until the SDK settles; never race a
          // timeout against an ad that could still be visible.
          var result = await adsgramController.show();
          if (result && result.done === true && result.error === false && !skipped) {
            Rotation.served(app, 'adsgram');
            stampAd(o, app);
            return { filled: true, network: 'adsgram', format: 'rewarded', adsgram: result,
              blockId: agBlock, value: '', price: null, tried: tried.concat('adsgram:served') };
          }
          return { filled: false, dismissed: true, network: 'adsgram', tried: tried.concat('adsgram:incomplete') };
        } catch (e) {
          tried.push('adsgram:' + msg(e));
          // Only a load failure may try the other provider. A displayed ad,
          // skip, or playback error ends this tap without opening another ad.
          if (rewardedStarted || skipped || (e && (e.state === 'playing' || e.state === 'destroy'))) {
            return { filled: false, dismissed: true, network: 'adsgram', tried: tried };
          }
        } finally {
          if (adsgramController) {
            adsgramController.removeEventListener('onStart', onStart);
            adsgramController.removeEventListener('onSkip', onSkip);
            adsgramController.removeEventListener('onBannerNotFound', onBannerNotFound);
          }
        }
        continue;
      }
      if (net === 'monetag') {
        var done = null, why = 'not_ready', watchdog = null, settled = false;
        await Monetag.settle();
        var sdkPromise = Promise.resolve().then(function () { return requestedPopup || (!daily && popupDue(o)) ? popupOffer(o) : o.monetag(); });
        sdkPromise.then(function () { settled = true; monetagPending = false; }, function () { settled = true; monetagPending = false; });
        try {
          /* A show that never settles (the WebView went to the background
             mid-ad) would hold this one-ad lock for good. Abandon it after
             MONETAG_TIMEOUT_MS; a late settle is ignored. */
          done = await Promise.race([
            sdkPromise,
            new Promise(function (_, reject) { watchdog = setTimeout(function () { reject(new Error('timeout')); }, MONETAG_TIMEOUT_MS); }),
          ]);
        } catch (e) { why = msg(e) || 'closed'; }
        finally { if (watchdog) clearTimeout(watchdog); }
        if (!settled) { monetagPending = true; return { filled: false, pending: true, network: 'monetag', tried: tried.concat('monetag:timeout') }; }
        if (/cancel|dismiss|skip|closed/i.test(why)) return { filled: false, dismissed: true, network: 'monetag', tried: tried.concat('monetag:' + why) };
        if (done && done.filled !== false && done.success !== false) {
          if (done.waiz_cancelled) return { filled: false, dismissed: true, network: 'monetag', tried: tried.concat('monetag:cancelled') };
          if (done.waiz_unconfirmed) { Rotation.served(app, 'monetag'); Pacer.record(app, o.placement); advanceMonetag(); return { filled: false, unconfirmed: true, network: 'monetag', tried: tried.concat('monetag:popup_unconfirmed') }; }
          /* show_XXX() resolves with Monetag's verdict: reward_event_type
             'valued' (paid) or 'non_valued' plus estimated_price. "Only valued
             events should trigger user rewards." The ad still SERVED — rotation
             and pacing count it — but with valuedOnly on it pays nothing here;
             a server-gated button (pace:'server') lets the server decide. */
          var value = done && typeof done === 'object' ? String(done.reward_event_type || '') : '';
          var price = done && typeof done === 'object' && done.estimated_price != null ? Number(done.estimated_price) || 0 : null;
          Rotation.served(app, 'monetag'); stampAd(o, app);
          advanceMonetag();
          Monetag.warm = false; Monetag.later(2500);
          if (value === 'non_valued' && CFG.valuedOnly !== false && o.pace !== 'server') {
            return { filled: false, nonValued: true, network: 'monetag', value: value, price: price, tried: tried.concat('monetag:non_valued') };
          }
          return { filled: true, network: 'monetag', format: done.waiz_format || 'end', value: value, price: price, tried: tried.concat('monetag:served') };
        }
        tried.push('monetag:' + why);
        Rotation.missed(app, 'monetag');
        continue;
      }
      var rich = await showRewarded({ placement: o.placement || '', ymid: o.ymid || '' });
      if (rich.filled) { Rotation.served(app, 'richads'); Pacer.record(app, o.placement); Monetag.later(2500); return { filled: true, network: 'richads', richads: rich, value: '', price: null, tried: tried.concat('richads:served') }; }
      tried.push('richads:' + (rich.error || 'no_fill'));
      if (rich.busy) return { filled: false, busy: true, network: 'none', tried: tried };
      if (rich.pending) return { filled: false, pending: true, network: 'richads', richads: rich, tried: tried };
      if (rich.dismissed) return { filled: false, dismissed: true, network: 'richads', richads: rich, tried: tried };
      Rotation.missed(app, 'richads');
    }
    return { filled: false, network: 'none', error: 'no_fill', tried: tried };
  }

  window.WaizRichAds = {
    app: APP, enabled: ENABLED, config: CFG,
    ready: ready, showRewarded: showRewarded, status: status,
    get controller() { return ctrl; }, get lastError() { return lastError; },
  };
  window.WaizRewarded = { play: play, formatFor: formatFor, rotation: Rotation, pacer: Pacer,
    get busy() { return !!playing || !!monetagPending || now() < orphanUntil; },
    get recoveryRequired() { return !!monetagPending; },
    /* The one sentence every app shows for a miss, so the apps say the same
       thing for the same reason. */
    message: function (r) {
      if (!r) return 'The ad could not start. Try again in a moment.';
      if (r.error === 'popup_unavailable') return 'Sponsored visits are unavailable right now. Try again in a moment.';
      if (r.unconfirmed) return 'The offer opened, but its reward has not been confirmed. Return here and try again shortly.';
      if (r.paced && r.reason === 'day') return 'You have watched every reward ad for today. Come back tomorrow.';
      if (r.paced && r.wait >= 3600) return 'Next reward ad in ' + Math.floor(r.wait / 3600) + 'h ' + Math.floor((r.wait % 3600) / 60) + 'm.';
      if (r.paced) return 'Next reward ad in ' + (r.wait >= 60 ? Math.floor(r.wait / 60) + ':' + ('0' + (r.wait % 60)).slice(-2) : r.wait + 's') + '.';
      if (r.nonValued) return 'That ad was not counted by the ad network. Watch another to collect.';
      if (r.pending) return monetagPending ? 'The ad stopped responding. Close the ad and reopen the app to try again.' : 'The ad is still loading. Please wait before trying again.';
      if (r.pairIncomplete) return 'Both Monetag and AdsGram rewarded videos must finish in the same tap. No reward was counted; try again when both are available.';
      if (r.half) return 'First video done — tap again to watch the second video and collect.';
      if (r.dismissed) return 'The ad closed before completion. Watch it through to collect your reward.';
      if (r.busy) return 'An ad is already open.';
      if (r.tried && r.tried.join(' ').indexOf('timeout') !== -1) return 'The ad did not finish loading. Try again in a moment.';
      return 'No ad was available right now. Try again in a moment.';
    } };
  if (ENABLED) { ready().then(function () { watchEmbedded(); beacon(); }, function () {}); refreshSdkCopy(); }
})();

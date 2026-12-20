/*
 * Local demo ads (2026-10-06) — Demo Center, on THIS computer only.
 *
 * PHP prints this script only when waizDemoAdsActive() is true: the browser
 * address AND the network peer are this machine. It never runs on the live
 * site. Locally no real ad network may serve — impressions and clicks from the
 * operator's own machine are invalid traffic, and a real rewarded ad does not
 * complete outside Telegram anyway, so every ad-gated reward was untestable.
 *
 * Every rewarded-ad entry point the apps use — Monetag's show_<zone>() and
 * RichAds' TelegramAdsController — is answered here by a labelled 3-second
 * DEMO AD that reports a completed, valued view. Each server still issues and
 * consumes its single-use ad token exactly as on live, so the whole reward
 * path is what gets tested. Open a demo with ?real_ads=1 to load the real
 * networks instead (for checking an SDK integration itself).
 */
(function () {
  'use strict';
  if (window.__waizDemoAds) return;
  var me = document.currentScript;
  var zones = String((me && me.getAttribute('data-zones')) || '').split(',')
    .filter(function (z) { return /^\d{4,12}$/.test(z); });
  var SECONDS = 3;   // every server asks for at least 2.5 s of watching
  var state = window.__waizDemoAds = { shown: 0, open: false, zones: zones };

  function card(network) {
    return new Promise(function (resolve) {
      var start = function () {
        var host = document.createElement('div');
        host.className = 'waiz-demo-ad';
        host.setAttribute('role', 'dialog');
        host.setAttribute('aria-modal', 'true');
        host.setAttribute('aria-label', 'Demo ad');
        host.style.cssText = 'position:fixed;inset:0;z-index:2147483646;display:flex;align-items:center;justify-content:center;'
          + 'padding:24px;background:rgba(6,9,20,.88);color:#fff;text-align:center;'
          + 'font:600 14px/1.45 system-ui,-apple-system,Segoe UI,Roboto,sans-serif';
        host.innerHTML = '<div style="width:min(300px,100%);padding:22px 22px 18px;border-radius:20px;background:#141b2e;'
          + 'border:1px solid rgba(160,174,210,.25);box-shadow:0 18px 50px rgba(0,0,0,.5)">'
          + '<div style="font-size:10.5px;letter-spacing:.2em;color:#9aa8cc">DEMO AD · LOCAL TEST</div>'
          + '<div data-n style="font-size:46px;font-weight:800;margin:10px 0 6px;font-variant-numeric:tabular-nums">' + SECONDS + '</div>'
          + '<div style="color:#c9d2ea">No real ad on this computer. The reward is still checked by the server.</div>'
          + '<div style="margin-top:10px;font-size:11px;color:#7f8bab">' + (network === 'richads' ? 'RichAds' : network === 'adsgram' ? 'Adsgram' : 'Monetag') + ' stand-in</div></div>';
        (document.body || document.documentElement).appendChild(host);
        state.open = true;
        var n = SECONDS, el = host.querySelector('[data-n]');
        var t = setInterval(function () {
          n -= 1;
          if (n > 0) { el.textContent = String(n); return; }
          clearInterval(t);
          if (host.parentNode) host.parentNode.removeChild(host);
          state.open = false; state.shown += 1;
          resolve();
        }, 1000);
      };
      if (document.body) start(); else document.addEventListener('DOMContentLoaded', start, { once: true });
    });
  }

  /* Monetag: show_<zone>(options) resolves after the ad with its verdict. */
  function monetag(options) {
    var type = typeof options === 'string' ? options : (options && options.type) || '';
    // Preloads and the automatic in-app format never put anything on screen in a demo.
    if (type === 'preload' || type === 'inApp') return Promise.resolve({});
    return card('monetag').then(function () {
      return { reward_event_type: 'valued', estimated_price: 0, ymid: (options && options.ymid) || '' };
    });
  }
  zones.forEach(function (z) {
    // A real SDK that still loads cannot replace the stand-in (its assignment is ignored).
    try { Object.defineProperty(window, 'show_' + z, { configurable: false, enumerable: true, get: function () { return monetag; }, set: function () {} }); } catch (e) { /* already defined */ }
  });
  // Local stand-in only; PHP never loads this file for production traffic.
  var demoAdsgramControllers = {};
  window.Adsgram = { init: function (options) {
    var id = String(options.blockId);
    if (!demoAdsgramControllers[id]) {
      var listeners = {};
      demoAdsgramControllers[id] = {
        addEventListener: function (event, fn) { (listeners[event] || (listeners[event] = new Set())).add(fn); },
        removeEventListener: function (event, fn) { if (listeners[event]) listeners[event].delete(fn); },
        show: function () {
          if (listeners.onStart) listeners.onStart.forEach(function (fn) { fn(); });
          // Like the real SDK: onReward fires when a Rewarded video was watched to the end, then show() resolves.
          return card('adsgram').then(function () {
            if (listeners.onReward) listeners.onReward.forEach(function (fn) { fn(); });
            return { done: true, error: false, state: 'destroy', description: 'Local demo completion' };
          });
        }
      };
    }
    return demoAdsgramControllers[id];
  } };

  /* RichAds: what tg-ob.js would define — already configured, every format a demo ad. */
  function DemoRichAds() {
    this.widgetManager = { publisherId: 'local-demo', activeWidgetTypes: ['INTERSTITIAL_MIXED', 'INTERSTITIAL_VIDEO', 'PUSH_STYLE'],
      interstitialVideoOldStyleEnabled: true };
  }
  DemoRichAds.prototype.initialize = function () { return Promise.resolve(true); };
  DemoRichAds.prototype.isCapped = function () { return false; };
  ['triggerInterstitialMixed', 'triggerInterstitialBanner', 'triggerInterstitialVideo', 'triggerNativeNotification'].forEach(function (m) {
    DemoRichAds.prototype[m] = function () { return card('richads').then(function () { return true; }); };
  });
  try { Object.defineProperty(window, 'TelegramAdsController', { configurable: false, enumerable: true, get: function () { return DemoRichAds; }, set: function () {} }); } catch (e) { /* already defined */ }
  // The instance the head snippet would have made; shared/waiz-richads.js uses it as-is.
  var demoController = new DemoRichAds();
  try { Object.defineProperty(window, 'WaizRichAdsController', { configurable: false, enumerable: true, get: function () { return demoController; }, set: function () {} }); } catch (e) { /* already defined */ }
  window.__waizRichInit = { pubId: 'local-demo', appId: 'local-demo' };
})();

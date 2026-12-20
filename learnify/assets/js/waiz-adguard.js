/* waiz-adguard.js — STRICT ad blocker / ad-DNS / Brave access gate (a VPN is never checked).
 *
 * Loaded on every ad-serving page. If our LIVE ad network is being blocked
 * (browser extension, Brave Shields, ad-filtering DNS such as AdGuard DNS /
 * NextDNS / Pi-hole, or a VPN ad filter) it LOCKS the whole site:
 *   - blurs every page element behind a full-screen modal,
 *   - disables all buttons / links / form submits,
 *   - prevents downloads,
 *   - pauses & blocks video/audio playback,
 *   - and reports the verdict to the server (security_verify) so earning
 *     actions are rejected too.
 *
 * Self-healing & non-permanent: a continuous 60s monitor re-checks the ad
 * network. The MOMENT ads can load again the lock is removed, ad containers
 * are reloaded and the site is restored automatically — the user never has to
 * clear browser data or reinstall their browser.
 *
 * Fail-open safety rails (so we never lock someone who is simply offline, and
 * never lock Monetag's verification crawler which loads the ads fine):
 *   - we require our OWN server to be reachable, AND
 *   - we only treat ad failures as "blocking" when they are provably
 *     ad-SPECIFIC (an ad domain actively refused, or an ad bait element hidden)
 *     while the rest of the internet works. Plain timeouts are ambiguous and
 *     never lock on their own.
 *
 * Detection methods (requirement #2):
 *   1. Bait advertisement elements (cosmetic-filter bait div + iframe).
 *   2. Load JavaScript from the advertising network (no-cors fetch probe).
 *   3. Verify ad containers render correctly (computed size / offsetParent).
 *   4. Detect blocked requests using fetch().
 *   5. Detect blocked iframe advertisements (hidden ad iframe bait).
 *   6. Detect hidden advertisement elements.
 *   7. Detect Brave via navigator.brave.isBrave().
 *   8. Detect DNS blocking by requesting the ad-network subdomains and
 *      verifying they resolve (failure while a neutral control resolves = DNS
 *      ad-filtering).
 *
 * Self-contained: reuses the host page's #waizSecOverlay if present, otherwise
 * injects its own styled overlay, so it works on the SPA and the standalone
 * earning pages (quiz.php, get_code.php, get_brainpass.php) alike. */
(function () {
  'use strict';
  if (window.__waizAdGuardLoaded) return;        // guard against double include
  window.__waizAdGuardLoaded = true;
  if (window.__waizAdFree === true) return;       // admins / VIP are ad-free: never gated

  var AD_PROBES = Array.isArray(window.__waizAdProbeUrls)
    ? window.__waizAdProbeUrls.filter(function (url) { return typeof url === 'string' && /^https?:\/\//i.test(url); })
    : [];
  var ADGUARD_ENDPOINT = typeof window.__waizAdGuardEndpoint === 'string' && window.__waizAdGuardEndpoint
    ? window.__waizAdGuardEndpoint
    : 'index.php';
  var ORIGIN_PROBE = typeof window.__waizOriginProbeUrl === 'string' && window.__waizOriginProbeUrl
    ? window.__waizOriginProbeUrl
    : 'favicon.ico';

  var MONITOR_MS = 60000;     // continuous re-check / ad-container refresh cadence
  var PROBE_TIMEOUT_MS = 7000;

  var running = false;
  var monitorTimer = null;
  var mediaGuardTimer = null;
  var lastVerdict = null;     // null | true | false  (avoids redundant server posts)
  window.__waizSecurityBlocked = false;

  // --------------------------------------------------------------------------
  // server sync
  // --------------------------------------------------------------------------
  function post(action, data) {
    var body = new FormData();
    body.append('action', action);
    Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
    return fetch(ADGUARD_ENDPOINT, { method: 'POST', body: body, credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json(); }).catch(function () { return null; });
  }

  // --------------------------------------------------------------------------
  // detection primitives
  // --------------------------------------------------------------------------

  // Resolves 'ok' (reachable), 'blocked' (refused / DNS-failed) or 'timeout'.
  // no-cors so ad scripts are never re-executed; ?v=TIMESTAMP defeats any cache
  // so the verdict always reflects the CURRENT network state (requirement #5).
  function fetchProbe(url, timeoutMs) {
    return new Promise(function (resolve) {
      var settled = false, timedOut = false;
      var ctrl = ('AbortController' in window) ? new AbortController() : null;
      var t = setTimeout(function () {
        timedOut = true;
        if (ctrl) { try { ctrl.abort(); } catch (e) {} }
        if (!settled) { settled = true; resolve('timeout'); }
      }, timeoutMs);
      var sep = url.indexOf('?') === -1 ? '?' : '&';
      var busted = url + sep + 'v=' + Date.now();
      var opts = { method: 'GET', mode: 'no-cors', cache: 'no-store', redirect: 'follow', credentials: 'omit' };
      if (ctrl) opts.signal = ctrl.signal;
      try {
        fetch(busted, opts).then(function () {
          if (settled) return; settled = true; clearTimeout(t); resolve('ok');
        }).catch(function (err) {
          if (settled) return; settled = true; clearTimeout(t);
          resolve((timedOut || (err && err.name === 'AbortError')) ? 'timeout' : 'blocked');
        });
      } catch (e) {
        if (!settled) { settled = true; clearTimeout(t); resolve('blocked'); }
      }
    });
  }

  // Brave exposes navigator.brave.isBrave(); Shields block ads by default.
  // NOTE: this is TRUE even when Shields are OFF, so it is only ever used as a
  // CORROBORATING signal — never enough to lock on its own.
  function detectBrave() {
    try {
      if (navigator.brave && typeof navigator.brave.isBrave === 'function') {
        return navigator.brave.isBrave().then(function (v) { return !!v; }, function () { return false; });
      }
    } catch (e) {}
    return Promise.resolve(false);
  }

  // Cosmetic / container / iframe bait: ad blockers hide elements (and ad
  // iframes) with ad-like class names, and break ad-container rendering.
  // Returns true when our bait was hidden or failed to render — i.e. an
  // ad-blocking extension's cosmetic filter is active. (Methods #1, #3, #5, #6.)
  function detectCosmetic() {
    return new Promise(function (resolve) {
      try {
        var bait = document.createElement('div');
        bait.id = 'waiz_ad_bait_unit';
        bait.className = 'ad ads adsbox ad-banner ad-placement adsbygoogle banner_ads sponsored doubleclick textads pub_300x250 ad-container';
        bait.style.cssText = 'position:absolute!important;left:-13000px!important;top:-13000px!important;width:300px!important;height:250px!important;display:block!important;visibility:visible!important;';
        bait.setAttribute('aria-hidden', 'true');
        // Nested ad iframe bait (method #5 — blocked iframe advertisements).
        var frame = document.createElement('iframe');
        frame.className = 'ad-iframe adsbygoogle ads-iframe';
        frame.style.cssText = 'width:300px!important;height:250px!important;display:block!important;';
        frame.setAttribute('aria-hidden', 'true');
        bait.appendChild(frame);
        (document.body || document.documentElement).appendChild(bait);
        setTimeout(function () {
          var hidden = false;
          try {
            var cs = window.getComputedStyle(bait);
            var fs = window.getComputedStyle(frame);
            hidden =
              bait.offsetHeight === 0 || bait.clientHeight === 0 || bait.offsetParent === null ||
              cs.display === 'none' || cs.visibility === 'hidden' || cs.opacity === '0' ||
              frame.offsetHeight === 0 || fs.display === 'none' || fs.visibility === 'hidden';
          } catch (e) {}
          try { bait.parentNode && bait.parentNode.removeChild(bait); } catch (e) {}
          resolve(!!hidden);
        }, 140);
      } catch (e) { resolve(false); }
    });
  }

  // Returns Promise<{ blocked, adOk, adBlocked, cosmetic, brave }>.
  function evaluate() {
    if (!AD_PROBES.length) return Promise.resolve({ blocked: false, adOk: 0, adBlocked: 0, cosmetic: false, brave: false });
    return Promise.all([
      Promise.all(AD_PROBES.map(function (u) { return fetchProbe(u, PROBE_TIMEOUT_MS); })),
      fetchProbe(ORIGIN_PROBE, PROBE_TIMEOUT_MS),                        // same-origin control
      fetchProbe('https://www.google.com/favicon.ico', PROBE_TIMEOUT_MS), // neutral external control
      detectBrave(),
      detectCosmetic()
    ]).then(function (o) {
      var ad = o[0], originCtrl = o[1], extCtrl = o[2], brave = o[3], cosmetic = o[4];
      var adOk = 0, adBlocked = 0, i;
      for (i = 0; i < ad.length; i++) {
        if (ad[i] === 'ok') adOk++; else if (ad[i] === 'blocked') adBlocked++;
      }
      // If Monetag's SDK is already present, ads are reachable enough for the
      // miniapp. Some Telegram/WebView networks reject ad-domain fetch probes
      // while the actual SDK loaded cleanly, so the SDK is our strongest clean
      // signal and prevents false positives on Google/Cloudflare DNS.
      var sdkReady = (typeof window.show_11625724 === 'function');
      if (sdkReady) adOk++;
      var result = { blocked: false, adOk: adOk, adBlocked: adBlocked, cosmetic: cosmetic, brave: brave };

      // Fail-open safety rail #1: can't even reach our own server -> offline, never lock.
      if (originCtrl !== 'ok') return result;
      var internetOk = (extCtrl === 'ok');

      // DECISIVE: DNS ad-filtering (AdGuard DNS / NextDNS / Pi-hole / Control D /
      // RethinkDNS). EVERY ad-serving domain was actively REFUSED (DNS-blocked, not
      // merely slow/timed-out) while the rest of the internet resolves fine. This is
      // checked BEFORE the SDK short-circuit on purpose: AdGuard DNS often lets the
      // Monetag SDK load from an unfiltered CDN while blocking the ad-serving
      // domains — the old code trusted `sdkReady` and let those users through. A
      // full-refusal set is unambiguous, so we lock even when show_11625724 exists.
      if (internetOk && AD_PROBES.length > 0 && adBlocked >= AD_PROBES.length) { result.blocked = true; return result; }

      if (sdkReady || adOk > 0) return result;

      // STRICT verdict. Each path requires proof the failure is ad-SPECIFIC
      // (so an offline user or Monetag's crawler is never wrongly locked):
      if (internetOk && adBlocked >= AD_PROBES.length && AD_PROBES.length > 0) { result.blocked = true; return result; } // every ad probe actively refused
      if (internetOk && cosmetic && adBlocked > 0) { result.blocked = true; return result; } // cosmetic filter + ad request failure
      if (brave && (adBlocked >= AD_PROBES.length || (cosmetic && adBlocked > 0))) { result.blocked = true; return result; } // Brave Shields actively filtering
      return result; // ads loaded, or timeouts/ambiguous -> fail-open
    }, function () { return { blocked: false, adOk: 0, adBlocked: 0, cosmetic: false, brave: false }; });
  }

  // --------------------------------------------------------------------------
  // overlay (reuse host page's #waizSecOverlay if present, else inject)
  // --------------------------------------------------------------------------
  var LOCK_CSS =
    'html.waiz-adlock{overflow:hidden!important}' +
    'html.waiz-adlock body>*:not(#waizSecOverlay):not(#waizAgOverlay):not(#waizAgLockStyle){' +
      'filter:blur(7px) saturate(.55)!important;-webkit-filter:blur(7px) saturate(.55)!important;' +
      'pointer-events:none!important;user-select:none!important;-webkit-user-select:none!important}' +
    'html.waiz-adlock #waizSecOverlay,html.waiz-adlock #waizAgOverlay{filter:none!important;-webkit-filter:none!important;pointer-events:auto!important;user-select:auto!important}';

  var OVERLAY_CSS =
    '.waizag-overlay{position:fixed;inset:0;z-index:2147483600;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(5,9,18,.94);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px)}' +
    '.waizag-overlay.active{display:flex}' +
    '.waizag-card{width:100%;max-width:440px;max-height:92vh;overflow:auto;background:linear-gradient(168deg,#17223F,#0E1730 60%,#0B1226);border:1px solid rgba(248,113,113,.25);border-radius:22px;padding:30px 24px 24px;text-align:center;box-shadow:0 26px 80px rgba(0,0,0,.65),0 0 50px rgba(248,113,113,.1);font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif}' +
    '.waizag-icon{width:74px;height:74px;margin:0 auto 16px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:radial-gradient(circle at 35% 30%,rgba(248,113,113,.28),rgba(248,113,113,.05));border:1px solid rgba(248,113,113,.35);box-shadow:0 0 28px rgba(248,113,113,.3)}' +
    '.waizag-icon svg{width:38px;height:38px}' +
    '.waizag-title{font-size:21px;font-weight:800;color:#F4F7FF;margin:0 0 9px}' +
    '.waizag-desc{font-size:13.5px;line-height:1.6;color:#C9D6F2;margin:0 auto 16px;max-width:360px}' +
    '.waizag-desc b{color:#fff}' +
    '.waizag-dns{text-align:left;background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-radius:14px;padding:13px 15px;margin:0 0 14px}' +
    '.waizag-dns-h{font-size:11px;font-weight:800;letter-spacing:.6px;text-transform:uppercase;color:#7FB4FF;margin:0 0 8px}' +
    '.waizag-dns-row{display:flex;justify-content:space-between;font-size:12.5px;color:#C9D6F2;padding:3px 0}' +
    '.waizag-dns-row span:last-child{font-family:Consolas,monospace;color:#93C5FD;font-weight:700}' +
    '.waizag-actions{display:grid;grid-template-columns:1fr 1fr;gap:10px}' +
    '.waizag-btn{border:0;cursor:pointer;border-radius:13px;padding:13px 14px;font-size:13.5px;font-weight:800;letter-spacing:.4px;display:flex;align-items:center;justify-content:center;gap:7px}' +
    '.waizag-btn.primary{background:linear-gradient(135deg,#3B82F6,#2563EB);color:#fff;box-shadow:0 10px 24px rgba(37,99,235,.4)}' +
    '.waizag-btn.ghost{background:rgba(255,255,255,.06);border:1px solid rgba(148,163,184,.22);color:#E2E8F0}' +
    '.waizag-btn:disabled{opacity:.6;cursor:not-allowed}' +
    '.waizag-spin{width:14px;height:14px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:waizagSpin .7s linear infinite}' +
    '@keyframes waizagSpin{to{transform:rotate(360deg)}}' +
    '.waizag-note{margin-top:13px;font-size:11px;color:#8FA3C8;line-height:1.5}';

  var OVERLAY_HTML =
    '<div class="waizag-overlay" id="waizAgOverlay" role="dialog" aria-modal="true">' +
      '<div class="waizag-card">' +
        '<div class="waizag-icon"><svg viewBox="0 0 24 24" fill="none" stroke="#F87171" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.5l7.5 3v5.2c0 4.4-3 8.3-7.5 9.8-4.5-1.5-7.5-5.4-7.5-9.8V5.5L12 2.5z"/><path d="M9.4 12.2l1.8 1.8 3.6-3.8"/></svg></div>' +
        '<h2 class="waizag-title">Ad-Blocking DNS Detected</h2>' +
        '<p class="waizag-desc"><b>Ads support our rewards.</b><br>Turn off Private DNS / VPN ad blocking such as AdGuard DNS, NextDNS, Control D, Blokada, RethinkDNS, or Brave Shields to continue.</p>' +
        '<div class="waizag-dns">' +
          '<div class="waizag-dns-h">Use a non-filtering DNS</div>' +
          '<div class="waizag-dns-row"><span>Google DNS</span><span>8.8.8.8 / 8.8.4.4</span></div>' +
          '<div class="waizag-dns-row"><span>Cloudflare DNS</span><span>1.1.1.1 / 1.0.0.1</span></div>' +
        '</div>' +
        '<div class="waizag-actions">' +
          '<button type="button" class="waizag-btn primary" id="waizAgRetryBtn">Retry Verification</button>' +
          '<button type="button" class="waizag-btn ghost" onclick="location.reload()">Refresh Page</button>' +
        '</div>' +
        '<div class="waizag-note" id="waizAgNote">This unlocks instantly once our ads can load — you never need to clear browser data or reinstall your browser.</div>' +
      '</div>' +
    '</div>';

  var injected = false;
  function ensureStyles() {
    if (document.getElementById('waizAgLockStyle')) return;
    try {
      var style = document.createElement('style');
      style.id = 'waizAgLockStyle';
      style.textContent = LOCK_CSS;
      (document.head || document.documentElement).appendChild(style);
    } catch (e) {}
  }
  function ensureOverlay() {
    ensureStyles();
    if (document.getElementById('waizSecOverlay')) return; // host page (SPA) supplies its own
    if (injected || document.getElementById('waizAgOverlay')) { injected = true; return; }
    try {
      var style = document.createElement('style');
      style.textContent = OVERLAY_CSS;
      (document.head || document.documentElement).appendChild(style);
      var wrap = document.createElement('div');
      wrap.innerHTML = OVERLAY_HTML;
      while (wrap.firstChild) (document.body || document.documentElement).appendChild(wrap.firstChild);
      var btn = document.getElementById('waizAgRetryBtn');
      if (btn) btn.addEventListener('click', window.waizSecRetry);
      injected = true;
    } catch (e) {}
  }

  function eachOverlay(fn) {
    ['waizSecOverlay', 'waizAgOverlay'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) fn(el);
    });
  }
  // Swaps the small footer note (used to surface the ad-load-failure message).
  function setNote(msg) {
    ['waizSecNote', 'waizAgNote'].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) {
        if (msg) { if (!el.dataset.waizDefault) el.dataset.waizDefault = el.innerHTML; el.textContent = msg; }
        else if (el.dataset.waizDefault) { el.innerHTML = el.dataset.waizDefault; }
      }
    });
  }
  function showOverlay() {
    ensureOverlay();
    eachOverlay(function (el) { el.classList.add('active'); });
    var dns = document.getElementById('waizSecDnsPanel');
    if (dns) dns.style.display = '';
  }
  function hideOverlay() {
    eachOverlay(function (el) { el.classList.remove('active'); });
  }

  // --------------------------------------------------------------------------
  // STRICT enforcement: blur site, disable buttons, block downloads & video
  // --------------------------------------------------------------------------
  function pauseAllMedia() {
    try {
      var media = document.querySelectorAll('video,audio');
      for (var i = 0; i < media.length; i++) {
        try { if (!media[i].paused) media[i].pause(); } catch (e) {}
      }
    } catch (e) {}
  }
  // Capture-phase guards: while locked, nothing outside the overlay can be
  // clicked, no download fires, no media plays, no form submits, no Enter.
  function insideOverlay(node) {
    while (node && node.nodeType === 1) {
      if (node.id === 'waizSecOverlay' || node.id === 'waizAgOverlay') return true;
      node = node.parentNode;
    }
    return false;
  }
  function guard(e) {
    if (!window.__waizSecurityBlocked) return;
    if (insideOverlay(e.target)) return;          // overlay stays fully usable
    if (e.type === 'play') { try { e.target.pause(); } catch (x) {} }
    e.stopPropagation();
    if (e.cancelable) e.preventDefault();
  }
  var guardsInstalled = false;
  function installGuards() {
    if (guardsInstalled) return;
    guardsInstalled = true;
    ['click', 'submit', 'play', 'keydown', 'auxclick', 'contextmenu'].forEach(function (type) {
      document.addEventListener(type, function (e) {
        if (type === 'keydown') {
          // Block Enter/Space activation outside the overlay; allow Tab/Esc.
          if (e.key !== 'Enter' && e.key !== ' ' && e.key !== 'Spacebar') return;
        }
        guard(e);
      }, true);
    });
  }

  function lock(adsUnreachable) {
    installGuards();
    try { document.documentElement.classList.add('waiz-adlock'); } catch (e) {}
    showOverlay();
    pauseAllMedia();
    if (!mediaGuardTimer) mediaGuardTimer = setInterval(pauseAllMedia, 1500);
    // Surface the dedicated "ads failed to load" message when the lock is due
    // to the ad network being unreachable (requirement #5).
    setNote(adsUnreachable ? 'Unable to load advertisements. Please check your browser settings.' : null);
  }
  function unlock() {
    try { document.documentElement.classList.remove('waiz-adlock'); } catch (e) {}
    hideOverlay();
    if (mediaGuardTimer) { clearInterval(mediaGuardTimer); mediaGuardTimer = null; }
    setNote(null);
  }

  // --------------------------------------------------------------------------
  // ad-container refresh (requirement #5) — opt-in, generic & self-healing.
  // Any element marked  <div data-waiz-ad-slot data-ad-src="https://...">  is
  // (re)loaded every 60s with a fresh ?v=TIMESTAMP. On failure it retries 3x;
  // if all retries fail it shows the standard "unable to load" message and the
  // monitor's verdict will lock the site.
  // --------------------------------------------------------------------------
  function refreshAdSlot(slot) {
    var src = slot.getAttribute('data-ad-src');
    if (!src) return;
    var attempt = 0;
    function tryLoad() {
      attempt++;
      var sep = src.indexOf('?') === -1 ? '?' : '&';
      var s = document.createElement('script');
      s.src = src + sep + 'v=' + Date.now();
      s.async = true;
      s.onload = function () { slot.removeAttribute('data-waiz-ad-failed'); };
      s.onerror = function () {
        if (attempt < 3) { setTimeout(tryLoad, 1200 * attempt); }
        else {
          slot.setAttribute('data-waiz-ad-failed', '1');
          slot.innerHTML = '<div style="font:12px/1.5 system-ui,sans-serif;color:#9DACCB;text-align:center;padding:14px">Unable to load advertisements. Please check your browser settings.</div>';
        }
      };
      // Reset the slot's previous injection before reloading.
      try {
        var old = slot.querySelector('script[data-waiz-ad-script]');
        if (old) old.parentNode.removeChild(old);
      } catch (e) {}
      s.setAttribute('data-waiz-ad-script', '1');
      slot.appendChild(s);
    }
    tryLoad();
  }
  function refreshAdContainers() {
    try {
      var slots = document.querySelectorAll('[data-waiz-ad-slot]');
      for (var i = 0; i < slots.length; i++) refreshAdSlot(slots[i]);
    } catch (e) {}
  }

  // --------------------------------------------------------------------------
  // run + monitor
  // --------------------------------------------------------------------------
  function run() {
    if (running) return Promise.resolve(window.__waizSecurityBlocked);
    running = true;
    return evaluate().then(function (res) {
      var isBlocked = !!res.blocked;
      window.__waizSecurityBlocked = isBlocked;

      // Mirror the verdict server-side ONLY when it changes, so earning actions
      // lock/unlock in step and a clean re-check frees a flagged session.
      if (lastVerdict !== isBlocked) {
        lastVerdict = isBlocked;
        post('security_verify', { ads_blocked: isBlocked ? '1' : '0', dns_filtered: isBlocked ? '1' : '0' });
      }

      if (isBlocked) {
        // adsUnreachable = the block is a pure network/DNS failure (no ad domain
        // loaded), as opposed to a cosmetic-only extension filter.
        lock(res.adOk === 0 && res.adBlocked >= 1);
      } else {
        unlock();
      }
      running = false;
      return isBlocked;
    }, function () { running = false; return false; });
  }

  function startMonitor() {
    if (monitorTimer) return;
    monitorTimer = setInterval(function () {
      run();
      refreshAdContainers();
    }, MONITOR_MS);
  }

  // --------------------------------------------------------------------------
  // public hooks (back-compat preserved)
  // --------------------------------------------------------------------------
  window.waizSecRetry = function () {
    var btn = document.getElementById('waizSecRetryBtn') || document.getElementById('waizAgRetryBtn');
    if (btn) { btn.disabled = true; btn.innerHTML = '<span class="waizag-spin spin"></span> Checking...'; }
    return run().then(function () {
      if (btn) { btn.disabled = false; btn.textContent = 'Retry Verification'; }
    });
  };
  // Back-compat shim for any cached caller; reflects the real current verdict.
  window.waizSecEnforce = function () { return !!window.__waizSecurityBlocked; };
  // Manual re-check hook (debug / external callers).
  window.waizAdGuardCheck = run;

  function boot() {
    if (window.__waizAdFree === true) return;
    if (window.__waizAdGuardEnabled === false) return; // admin disabled the gate for this page
    if (!AD_PROBES.length) return;
    ensureStyles();
    unlock();
    refreshAdContainers();
    setTimeout(function () {
      run();
      startMonitor();
    }, 350); // let the <head> ad tags settle first
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();

/* Monetag reward helper for the Telegram Mini App. */
(function () {
  'use strict';

  function cfg() {
    return window.WAIZ_MINI_APP_ADS || {};
  }

  function haptic() {
    try { if (window.WaizTG && typeof WaizTG.haptic === 'function') WaizTG.haptic('success'); } catch (e) {}
  }

  async function showRewardAd() {
    return showRewardAdFor({});
  }

  // Monetag owns the full-screen creative and resolves its Promise after the
  // rewarded interstitial is closed. Keep exactly one SDK call alive at a time:
  // retrying from catch() opens a second full-screen creative when the first one
  // was merely skipped/closed, which looks like an overlay that cannot be
  // dismissed. A hard ceiling also prevents our page button from waiting forever
  // if a third-party creative fails to settle its Promise.
  var rewardAdInFlight = null;
  var REWARD_AD_MAX_WAIT_MS = 90000;
  async function showRewardAdFor(options) {
    options = options || {};
    var zone = String(cfg().monetag_zone || '11625724');
    var run = window['show_' + zone];
    if (!window.WaizRewarded && (cfg().monetag_enabled === false || typeof run !== 'function')) {
      return { network: 'none', filled: false };
    }
    if (rewardAdInFlight) {
      return { network: 'none', filled: false, busy: true };
    }
    var requestVar = String(options.requestVar || options.placement || 'reward');
    var ymid = String(options.ymid || '');
    var payload = {
      type: 'end',
      ymid: ymid,
      requestVar: requestVar,
      request_var: requestVar,
      catchIfNoFeed: true
    };
    try {
      var sdkCall = window.WaizRewarded ? window.WaizRewarded.play({ app: 'learnify', ymid: ymid, placement: requestVar,
        hint: options.hint, allowedNetworks: options.allowedNetworks,
        adsgramBlockId: options.adsgramBlockId || '',
        pace: ymid ? 'server' : '', monetagReady: cfg().monetag_enabled !== false && typeof run === 'function',
        monetag: function () { return run(payload); } }) : Promise.resolve().then(function () { return run(payload); });
      rewardAdInFlight = sdkCall;
      var outcome = await Promise.race([
        sdkCall,
        new Promise(function (_, reject) {
          setTimeout(function () { reject(new Error('Monetag ad lifecycle timeout')); }, REWARD_AD_MAX_WAIT_MS);
        })
      ]);
      if (window.WaizRewarded && (!outcome || !outcome.filled)) return outcome || { network: 'none', filled: false };
      haptic();
      return Object.assign({}, outcome || {}, { network: (outcome && outcome.network) || 'monetag', filled: true, ymid: ymid, request_var: requestVar });
    } catch (e) {
      // A close, skip, no-fill, blocked request, or broken creative is terminal
      // for this tap. Never auto-open another ad from here.
      return {
        network: 'none',
        filled: false,
        error: true,
        reason: String((e && e.message) || 'ad_rejected')
      };
    } finally {
      rewardAdInFlight = null;
    }
  }

  async function claimWithAd(requestFn, options) {
    options = options || {};
    var first = await requestFn('');
    if (first && first.ok) return first;
    if (!first || !first.ads_required || !first.ad_token) return first;

    if (typeof window.showToast === 'function') {
      window.showToast(options.message || first.msg || 'Watch the ad to claim.', 'success');
    }

    var startedAt = Date.now();
    var hiddenDuringAd = false;
    var onVisibility = function () {
      if (document.hidden) hiddenDuringAd = true;
    };
    document.addEventListener('visibilitychange', onVisibility, true);
    var adResult = await showRewardAdFor({
      ymid: first.ad_token || options.ymid || '',
      requestVar: options.requestVar || options.placement || 'reward',
      hint: first.ad_network, allowedNetworks: first.ad_networks,
      adsgramBlockId: first.adsgram_block_id || '',
      mode: options.mode || 'end'
    });
    document.removeEventListener('visibilitychange', onVisibility, true);
    var proof = {
      network: String((adResult && adResult.network) || ''),
      ad_format: (adResult && adResult.format) || 'end',
      ad_value: (adResult && adResult.value) || '',
      ad_price: adResult && adResult.price != null ? adResult.price : null,
      adsgram_result: adResult && adResult.network === 'adsgram' ? adResult.adsgram : null,
      adsgram_block_id: adResult && adResult.network === 'adsgram' ? adResult.blockId : '',
      pair: (adResult && adResult.pair) || null,
      filled: !!(adResult && adResult.filled),
      ymid: String((adResult && adResult.ymid) || first.ad_token || options.ymid || ''),
      request_var: String((adResult && adResult.request_var) || options.requestVar || options.placement || 'reward'),
      duration_ms: Math.max(0, Date.now() - startedAt),
      placement: String(options.placement || options.requestVar || 'reward'),
      blocked: !!window.__waizSecurityBlocked,
      hidden_during_ad: hiddenDuringAd,
      tg_platform: String((window.Telegram && window.Telegram.WebApp && window.Telegram.WebApp.platform) || ''),
      webdriver: !!navigator.webdriver,
      ts: Date.now()
    };
    if (!proof.filled) return { ok: false, msg: window.WaizRewarded ? window.WaizRewarded.message(adResult) : 'The ad did not finish.' };
    var claimed = await requestFn(first.ad_token, proof);
    if (claimed && claimed.ok) {
      try { if (typeof window.refreshUserData === 'function') window.refreshUserData(); } catch (e) {}
    }
    return claimed;
  }

  window.WaizMonetag = {
    ready: function () { return !!window.WaizRewarded || typeof window['show_' + String(cfg().monetag_zone || '11625724')] === 'function'; },
    showRewardAd: showRewardAd,
    showRewardAdFor: showRewardAdFor,
    claimWithAd: claimWithAd
  };

  // The In-App Interstitial (Monetag zone 11625724, an automatic full-screen ad every 3 minutes)
  // was retired on 2026-11-04 (operator): Waiz apps show rewarded videos and sponsor tasks only.
  // Nothing here arms {type:'inApp'} any more; rewarded calls above are untouched.
})();

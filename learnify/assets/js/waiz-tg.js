/* waiz-tg.js — Telegram Mini App bootstrap + detection (V8.2)
 * Loaded after the Monetag SDK. Never throws; if Telegram isn't present every
 * call is a safe no-op. Detection here is the UX gate only — the SERVER's
 * initData validation is the real gate for anything that pays out. */
(function () {
  'use strict';
  var WaizTG = (function () {
    var tg = (window.Telegram && window.Telegram.WebApp) ? window.Telegram.WebApp : null;

    function isTelegram() {
      // genuine launches carry a non-empty initData string
      return !!(tg && typeof tg.initData === 'string' && tg.initData.length > 0);
    }

    function isDesktop() {
      try {
        var p = String((tg && tg.platform) || '').toLowerCase();
        if (/^(tdesktop|web|webk|macos|windows|linux)$/i.test(p)) return true;
        if (window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches && window.innerWidth >= 768) return true;
      } catch (e) {}
      return false;
    }

    function init() {
      if (!tg) return;
      try {
        tg.ready();
        tg.expand();
        if (typeof tg.disableVerticalSwipes === 'function') tg.disableVerticalSwipes();
        if (tg.setHeaderColor) tg.setHeaderColor('#0B0F1A');
        if (tg.setBackgroundColor) tg.setBackgroundColor('#0B0F1A');
        setTimeout(function () {
          try { tg.expand(); } catch (e) {}
          try { if (!isDesktop() && typeof tg.requestFullscreen === 'function') tg.requestFullscreen(); } catch (e) {}
        }, 120);
      } catch (e) { /* never break the app */ }
    }

    async function fullscreen() {
      if (isDesktop()) return false;
      try {
        if (tg) {
          try { tg.expand(); } catch (e) {}
          try { if (typeof tg.disableVerticalSwipes === 'function') tg.disableVerticalSwipes(); } catch (e) {}
          if (typeof tg.requestFullscreen === 'function') {
            tg.requestFullscreen();
            return true;
          }
        }
      } catch (e) {}
      try {
        var root = document.documentElement;
        if (root && root.requestFullscreen) {
          await root.requestFullscreen();
          return true;
        }
      } catch (e) {}
      return false;
    }

    // the signed payload the SERVER must validate — send it with every reward call
    function initData() { return tg ? (tg.initData || '') : ''; }

    // The user's Telegram profile photo URL (from initDataUnsafe). Telegram reliably
    // provides this for Mini App launches; the server stores it as the avatar so the
    // real Telegram picture shows without any slow Bot-API download. Send it as
    // tg_photo_url alongside telegram_auth / telegram_register.
    function photoUrl() {
      try {
        var u = tg && tg.initDataUnsafe && tg.initDataUnsafe.user;
        return (u && u.photo_url) ? String(u.photo_url) : '';
      } catch (e) { return ''; }
    }

    function haptic(kind) {
      try { if (tg && tg.HapticFeedback) tg.HapticFeedback.notificationOccurred(kind || 'success'); }
      catch (e) {}
    }

    function appRootPath() {
      var p = location.pathname || '/app/';
      var i = p.toLowerCase().indexOf('/app/');
      return i >= 0 ? p.slice(0, i + 5) : '/app/';
    }

    function isInternalAppUrl(url) {
      try {
        var u = new URL(url, location.href);
        return u.origin === location.origin && u.pathname.toLowerCase().indexOf(appRootPath().toLowerCase()) === 0;
      } catch (e) { return false; }
    }

    function goHome() {
      location.href = new URL('index.php', location.origin + appRootPath()).toString();
    }

    function smartBack(ev) {
      if (ev && ev.preventDefault) ev.preventDefault();
      var ref = document.referrer || '';
      if (isInternalAppUrl(ref) && ref.indexOf('tgboot=1') === -1 && history.length > 1) {
        history.back();
        return false;
      }
      goHome();
      return false;
    }

    function rememberPage() {
      try {
        if (isInternalAppUrl(location.href)) sessionStorage.setItem('waiz_last_mini_page', location.href);
      } catch (e) {}
    }

    function initNavigation() {
      if (window.WAIZ_TG_NAV_READY) return;
      window.WAIZ_TG_NAV_READY = true;
      rememberPage();
      document.addEventListener('click', function (ev) {
        var a = ev.target && ev.target.closest ? ev.target.closest('a') : null;
        if (!a) return;
        var href = a.getAttribute('href') || '';
        if (!href || href.charAt(0) === '#') return;
        if (isInternalAppUrl(href)) rememberPage();
        if (a.classList && (a.classList.contains('wp-back') || a.classList.contains('icon-back'))) {
          smartBack(ev);
        }
      }, true);
      try {
        if (tg && tg.BackButton) {
          var onHome = /\/app\/(?:index\.php)?$/i.test(location.pathname || '');
          if (onHome) tg.BackButton.hide();
          else {
            if (window.WAIZ_TG_BACK_HANDLER && tg.BackButton.offClick) {
              try { tg.BackButton.offClick(window.WAIZ_TG_BACK_HANDLER); } catch (e) {}
            }
            window.WAIZ_TG_BACK_HANDLER = smartBack;
            tg.BackButton.show();
            tg.BackButton.onClick(window.WAIZ_TG_BACK_HANDLER);
          }
        }
      } catch (e) {}
      window.waizMiniAppBack = smartBack;
    }

    return { isTelegram: isTelegram, isDesktop: isDesktop, init: init, initData: initData, photoUrl: photoUrl, haptic: haptic, fullscreen: fullscreen, initNavigation: initNavigation, raw: tg };
  })();

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { WaizTG.init(); WaizTG.initNavigation(); });
  } else {
    WaizTG.init();
    WaizTG.initNavigation();
  }
  window.WaizTG = WaizTG;
})();

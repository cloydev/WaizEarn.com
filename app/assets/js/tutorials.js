/* Choose App Tutorial (owner, 2026-11-25). @waizearn_bot's /tutorial and "How to Earn" buttons open this app with
   start parameter "tutorials" (t.me/waizearn_bot?startapp=tutorials). The member picks Learnify, Pald Earn or
   Hearnify; that app opens and shows where its tutorials are (shared/tutorials/loader.js). A classic script — this
   page's CSP allows no inline script. */
(function () {
  'use strict';
  var box = document.getElementById('whTutorials');
  if (!box) return;
  var W = window.Telegram && window.Telegram.WebApp;
  var sp = '';
  try { sp = String(W.initDataUnsafe.start_param || ''); } catch (_) {}
  if (!sp) { try { sp = new URLSearchParams(location.search).get('tgWebAppStartParam') || new URLSearchParams(location.hash.replace(/^#/, '')).get('tgWebAppStartParam') || ''; } catch (_) {} }
  var forced = /[?&]tutorials=1\b/.test(location.search);
  var show = function () { box.hidden = false; document.documentElement.classList.add('wh-tuts-open'); var f = box.querySelector('.wh-tut'); if (f) try { f.focus({ preventScroll: true }); } catch (_) {} };
  var hide = function () { box.hidden = true; document.documentElement.classList.remove('wh-tuts-open'); };
  box.addEventListener('click', function (e) {
    if (e.target.closest('[data-tut-close]') || e.target === box) { e.preventDefault(); hide(); return; }
    var a = e.target.closest('a.wh-tut');
    if (a && W && typeof W.openTelegramLink === 'function') { e.preventDefault(); W.openTelegramLink(a.href); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) hide(); });
  // Any element with data-wh-tutorials on the hub can also open the chooser.
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-wh-tutorials]'); if (b) { e.preventDefault(); show(); } });
  if (sp.toLowerCase() === 'tutorials' || forced) setTimeout(show, 350);
})();

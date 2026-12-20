/* Choose App Ranking (owner, 2026-11-29). The Sunday ranking pictures' "Open Rank" button opens this app with start parameter
   "rankings" (t.me/waizearn_bot?startapp=rankings). The member picks Pald Earn, Learnify or Hearnify; that app opens on its
   ranking page. A classic script — this page's CSP allows no inline script. */
(function () {
  'use strict';
  var box = document.getElementById('whRankings');
  if (!box) return;
  var W = window.Telegram && window.Telegram.WebApp;
  var sp = '';
  try { sp = String(W.initDataUnsafe.start_param || ''); } catch (_) {}
  if (!sp) { try { sp = new URLSearchParams(location.search).get('tgWebAppStartParam') || new URLSearchParams(location.hash.replace(/^#/, '')).get('tgWebAppStartParam') || ''; } catch (_) {} }
  var forced = /[?&]rankings=1\b/.test(location.search);
  var show = function () { box.hidden = false; document.documentElement.classList.add('wh-tuts-open'); var f = box.querySelector('.wh-tut'); if (f) try { f.focus({ preventScroll: true }); } catch (_) {} };
  var hide = function () { box.hidden = true; document.documentElement.classList.remove('wh-tuts-open'); };
  box.addEventListener('click', function (e) {
    if (e.target.closest('[data-rank-close]') || e.target === box) { e.preventDefault(); hide(); return; }
    var a = e.target.closest('a.wh-tut');
    if (a && W && typeof W.openTelegramLink === 'function') { e.preventDefault(); W.openTelegramLink(a.href); }
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) hide(); });
  // Any element with data-wh-rankings on the hub can also open the chooser.
  document.addEventListener('click', function (e) { var b = e.target.closest && e.target.closest('[data-wh-rankings]'); if (b) { e.preventDefault(); show(); } });
  if (sp.toLowerCase() === 'rankings' || forced) setTimeout(show, 350);
})();

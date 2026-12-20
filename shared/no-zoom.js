/*
 * Waiz Mini Apps are not zoomable (2026-10-06).
 *
 * Each app's viewport meta (maximum-scale=1, user-scalable=no) stops pinch and
 * double-tap zoom in Telegram's webviews. This stops what the meta does not:
 * iOS gesture events, two-finger moves where the meta is ignored, and
 * Ctrl+wheel / trackpad pinch on Telegram Desktop. One-finger
 * scrolling, taps and text selection are untouched.
 */
(function () {
  if (window.__waizNoZoom) return;
  window.__waizNoZoom = true;
  var style = document.createElement('style');
  style.textContent = 'html,body{touch-action:pan-x pan-y;}@media(hover:none) and (pointer:coarse){input,select,textarea{font-size:max(16px,1em)!important;}}';
  document.head.appendChild(style);
  var opt = { passive: false };
  var stop = function (e) { if (e.cancelable) e.preventDefault(); };
  ['gesturestart', 'gesturechange', 'gestureend'].forEach(function (ev) { document.addEventListener(ev, stop, opt); });
  document.addEventListener('touchmove', function (e) { if (e.touches && e.touches.length > 1) stop(e); }, opt);
  document.addEventListener('wheel', function (e) { if (e.ctrlKey) stop(e); }, opt);
  // Browser keyboard zoom is an intentional command; keep it available.
})();

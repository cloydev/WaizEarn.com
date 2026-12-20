/* Waiz Promoters public gallery: a clip's TikTok player loads only when someone taps play (fast pages, no tracking
   before a choice). The video id is digits only (checked server-side and here). */
(function () {
  'use strict';
  document.addEventListener('click', function (e) {
    var btn = e.target.closest && e.target.closest('.ws-play');
    if (!btn) return;
    var fig = btn.closest('.ws-clip');
    var vid = fig && /^\d{5,25}$/.test(fig.getAttribute('data-vid') || '') ? fig.getAttribute('data-vid') : '';
    if (!vid) return;
    var frame = document.createElement('iframe');
    frame.src = 'https://www.tiktok.com/player/v1/' + vid + '?autoplay=1&description=1&music_info=1&rel=0';
    frame.title = 'TikTok clip';
    frame.allow = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
    frame.setAttribute('allowfullscreen', '');
    frame.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
    var box = btn.parentNode;
    box.textContent = '';
    box.appendChild(frame);
  });
})();

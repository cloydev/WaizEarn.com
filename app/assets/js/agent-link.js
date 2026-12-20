/* Promoters agent links (2026-11-27). When the hub opens with startapp=wpa_<code> (an agent's link, or "🚀 Choose App"
   under @waizearn_bot's welcome), the invite is recorded at once — not only when an app card is tapped — through
   api/agent-link.php, which checks the signed launch data. A classic script: this page's CSP allows no inline script.
   Loaded by both hub designs (Prism: index.php, Orbit: views/orbit.php). Never blocks or changes the page. */
(function () {
  'use strict';
  var W = window.Telegram && window.Telegram.WebApp;
  if (!W || !W.initData) return;
  var sp = '';
  try { sp = String((W.initDataUnsafe && W.initDataUnsafe.start_param) || ''); } catch (_) {}
  if (sp.toLowerCase().indexOf('wpa_') === -1) return;
  try {
    fetch('api/agent-link.php', {
      method: 'POST', credentials: 'same-origin', keepalive: true, cache: 'no-store',
      headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ initData: W.initData })
    }).catch(function () {});
  } catch (_) { /* recording must never break the hub */ }
})();

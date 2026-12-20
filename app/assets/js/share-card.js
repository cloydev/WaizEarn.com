/* Invite card share (owner, 2026-11-26) — views/share-card.php. The "📤 Forward" button under /myinvite in
   @waizearnpromoters_bot opens this app with start parameter "pinv" (t.me/waizearn_bot?startapp=pinv): the card is
   prepared for the member who opened it, AS the hub's bot (signed launch data → ../share-launch.php, bot "company", kind
   "pinv"; managers only; since 2026-12-19 the server picks @ChooseWaizEarn_Bot when the hub has moved and its launch data
   says so), then Telegram's share window opens — the copy reads "via @<hub bot>". A classic script:
   this page's CSP allows no inline script. Does nothing for any other start parameter. */
(function () {
  'use strict';
  var box = document.getElementById('whShare');
  if (!box) return;
  var W = window.Telegram && window.Telegram.WebApp;
  var sp = '';
  try { sp = String(W.initDataUnsafe.start_param || ''); } catch (_) {}
  if (!sp) { try { sp = new URLSearchParams(location.search).get('tgWebAppStartParam') || new URLSearchParams(location.hash.replace(/^#/, '')).get('tgWebAppStartParam') || ''; } catch (_) {} }
  if (sp.toLowerCase() !== 'pinv') return;
  var title = document.getElementById('whShareTitle'), note = document.getElementById('whShareNote'), acts = box.querySelector('.wh-share-acts');
  var LEAD = 'It goes to a group, channel or friend — with your invite buttons.';
  var state = function (cls, t, n, buttons) { box.className = 'wh-share' + (cls ? ' ' + cls : ''); title.textContent = t; note.textContent = n; acts.hidden = !buttons; };
  var hide = function () { box.hidden = true; document.documentElement.classList.remove('wh-share-open'); };
  // Back in the Promoters chat when done (or cancelled) — the member only came here to share.
  var close = function () { try { W.close(); } catch (_) { hide(); } };
  box.querySelector('[data-share-close]').addEventListener('click', hide);
  box.querySelector('[data-share-again]').addEventListener('click', function () { run(); });
  box.hidden = false;
  document.documentElement.classList.add('wh-share-open');
  var busy = false;
  function run() {
    if (busy) return;
    state('', 'Preparing your invite card…', LEAD, false);
    if (!W || !W.initData) { state('bad', 'Open this from Telegram', 'Tap 📤 Forward under your card in the Promoters bot.', true); return; }
    busy = true;
    fetch('../share-launch.php?b=company&k=pinv', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ init_data: W.initData }) })
      .then(function (r) { return r.json(); })
      .catch(function () { return { ok: false, message: 'No connection. Check your internet and try again.' }; })
      .then(function (j) {
        busy = false;
        if (!j || !j.ok) { state('bad', 'Could not prepare your card', (j && j.message) || 'Try again in a moment.', true); return; }
        if (typeof W.shareMessage === 'function') {
          state('', 'Choose where it goes', 'Telegram is opening the share window…', false);
          try {
            W.shareMessage(j.prepared_message_id, function (sent) {
              if (sent) { state('done', 'Shared ✓', 'Your invite card is on its way.', false); setTimeout(close, 900); }
              else close();
            });
            return;
          } catch (_) { /* an old Telegram: share the link instead */ }
        }
        state('done', 'Share your link', 'This Telegram version shares your invite link instead of the card.', false);
        try { W.openTelegramLink(j.fallback_url); } catch (_) { location.href = j.fallback_url; }
        setTimeout(close, 1200);
      });
  }
  run();
})();

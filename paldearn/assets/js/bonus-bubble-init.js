/* The bonus bubble in Pald Earn (shared/bonus-bubble.js, owner 2026-11-20). app.js (loaded by boot.js) publishes
   window.PaldBonusHost once the app is up; this waits for it, then starts the bubble with Pald Earn's own partner task. */
(() => {
  'use strict';
  let tries = 0;
  const go = () => {
    const H = window.PaldBonusHost;
    if (!window.WaizBonusBubble || !H) { if (++tries < 180) setTimeout(go, 1000); return; }
    window.PaldBonusBubble = window.WaizBonusBubble.start({ app: 'paldearn', userId: H.userId, ready: H.ready, busy: H.busy, check: H.check, mount: H.mount, bottom: H.bottom, allowed: H.allowed });
  };
  go();
})();

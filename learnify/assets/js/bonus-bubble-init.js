/* The bonus bubble in Learnify (shared/bonus-bubble.js, owner 2026-11-20): Learnify's own sponsor task card
   (assets/js/adsgram-placements.js) offered on any screen. A completed task is the same +50 Points and counts toward
   the Daily Mission's bonus tasks like the card in Bonus or Daily Mission. */
(() => {
  'use strict';
  const boot = window.NL_BOOT || {};
  if (!window.WaizBonusBubble || !boot.signed_in || boot.demo) return;
  const BLOCK = 'task-56836';
  window.WaizBonusBubble.start({
    app: 'learnify',
    userId: () => String(boot.uid || ''),
    ready: () => typeof window.nlTaskCard === 'function' && typeof window.nlTaskState === 'function',
    // Never over a sheet, a dialog, the tour, an announcement or a playing ad.
    busy: () => !!document.querySelector('.sheet.open, dialog[open], .waiz-ann-overlay.show, .wann, .ann-overlay, .nl-ask.open')
      || !!window.WaizTour?.running || document.body.classList.contains('ad-playing'),
    check: async () => {
      const s = await window.nlTaskState(BLOCK, 'bonus_bubble');
      const left = Number(s.daily || 5) - Number(s.done_today || 0);
      return { available: !!s.available && left > 0, cooldown: Number(s.cooldown_seconds || 0), reward: '+' + Number(s.points || 50) + ' Points' };
    },
    mount: (host) => {
      const el = document.createElement('div');
      el.className = 'adsgram-task-card';
      el.dataset.adsgramTask = BLOCK;
      el.dataset.adsgramScope = 'bonus_bubble';
      host.appendChild(el);
      window.nlTaskCard(el);
      return () => el.remove();
    },
    bottom: () => {
      const dock = document.querySelector('.sl-dock');
      const r = dock && dock.getBoundingClientRect();
      return r && r.height ? Math.max(0, window.innerHeight - r.top) + 4 : 84;
    },
  });
})();

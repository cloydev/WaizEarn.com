/* Hearnify's floating task card has its own cooldown; Daily/Weekly totals still include its completed tasks. */
(() => {
  'use strict';
  if (!window.WaizBonusBubble) return;
  const BLOCKS = ['task-59764'];
  const A = () => window.HearnifyApp;
  const api = (block, operation) => A().api('adsgram-task', { method: 'POST', body: { operation, block_id: block, task_scope: 'bonus_bubble' }, timeout: 8000 });
  let current = BLOCKS[0], turn = 0;
  window.WaizBonusBubble.start({
    app: 'hearnify',
    userId: () => String(A()?.data?.user?.id || ''),
    ready: () => !!(A() && A().data && A().data.user),
    // Never over a sheet, the Pulse game, a playing ad, the tour or an announcement.
    busy: () => !!(A()?.modalOpen || A()?.adBusy) || !!window.WaizTour?.running
      || !!document.querySelector('dialog[open], .waiz-ann-overlay.show, .wann, .ann-overlay, .pls-stage.is-on, .pulse-game.on'),
    check: async () => {
      // The provider block is shared; this entry's server cooldown is bubble-only.
      const W = window.WaizTaskCards;
      current = (W && W.pick && W.pick(BLOCKS)) || BLOCKS[turn++ % BLOCKS.length];
      const s = await api(current, 'state');
      return { available: !!(s && s.ok && s.available), cooldown: Number(s?.cooldown_seconds || 0), reward: '+1 bonus task' };
    },
    mount: (host) => {
      host.innerHTML = '<div data-hf-adsgram-task="' + current + '" data-hf-adsgram-scope="bonus_bubble"><img class="hf-adsgram-logo" src="../images/adsgram.svg" alt="AdsGram" width="28" height="28"><span>Sponsor task</span><button type="button" data-hf-adsgram-start>Open Task</button>'
        + '<div data-hf-adsgram-slot></div><small data-hf-adsgram-status role="status"></small></div>';
      return () => { host.innerHTML = ''; };
    },
    // Keep the space of whatever bar sits at the bottom of the screen (the player hub or the dock).
    bottom: () => {
      let b = 0;
      document.querySelectorAll('.music-command-hub, .rh-dock').forEach((n) => {
        const r = n.getBoundingClientRect();
        if (r.height && r.bottom >= window.innerHeight - 60) b = Math.max(b, window.innerHeight - r.top);
      });
      return b ? b + 6 : 24;
    },
  });
})();

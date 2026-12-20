/* Sponsored cards collect existing Daily Mission rewards; all eligibility,
   amounts, pacing and single-use claims remain on the server. */
(() => {
  'use strict';
  if (!window.NL_BOOT?.signed_in || !window.nlLegacy || !window.nlClaimWithAd) return;
  const cfg = window.WAIZ_RICHADS_CONFIG || {};
  if (!cfg.monetagPopup || cfg.monetag === false) return;
  const ids = ['sheetEarn', 'sheetQuiz', 'sheetDaily', 'sheetBonus', 'sheetRank', 'sheetPoints', 'sheetCheckin', 'sheetReviewer'];
  const cards = new Set();
  let reward = null, loading = null, loadedAt = 0, claiming = false;
  const number = (value) => Math.max(0, Number(value) || 0).toLocaleString();

  function paint() {
    cards.forEach((card) => {
      const title = card.querySelector('[data-popup-title]');
      const copy = card.querySelector('[data-popup-copy]');
      const button = card.querySelector('button');
      title.textContent = reward ? '+' + number(reward.points) + ' points ready' : 'Daily Mission rewards';
      copy.textContent = reward ? 'Visit a sponsored offer to collect your unlocked reward.' : 'Complete missions to unlock your next points reward.';
      button.textContent = claiming ? 'Collecting…' : reward ? 'Claim points' : 'View progress';
      button.disabled = claiming;
      card.dataset.rewardIndex = reward ? String(reward.index) : '';
    });
  }
  function reload(force = false) {
    if (loading) return loading;
    if (!force && Date.now() - loadedAt < 30000) return Promise.resolve();
    loading = window.nlLegacy('get_daily_mission_state').then((state) => {
      reward = (state.rewards || []).find((r) => r.available && !r.claimed && Number(r.points) > 0) || null;
      loadedAt = Date.now();
      paint();
    }).catch(() => { /* Existing progress navigation remains usable offline. */ })
      .finally(() => { loading = null; });
    return loading;
  }
  function mount(root) {
    if (!root || root.querySelector('[data-popup-points-card]')) return;
    const card = document.createElement('section');
    card.className = 'popup-points-card'; card.dataset.popupPointsCard = '';
    card.setAttribute('aria-label', 'Sponsored points claim');
    card.innerHTML = '<span class="popup-points-icon" aria-hidden="true">↗</span><div class="popup-points-copy"><small>SPONSORED VISIT</small><b data-popup-title>Daily Mission rewards</b><p data-popup-copy>Complete missions to unlock your next points reward.</p></div><button type="button">View progress</button><p class="popup-points-message" role="status"></p>';
    root.prepend(card); cards.add(card); paint();
    card.querySelector('button').addEventListener('click', async () => {
      if (claiming) return;
      if (!reward) { window.nlSheet?.open('sheetDaily'); reload(true); return; }
      // Capture this rendered offer before awaiting. Other cards may refresh
      // the shared state while the player is away on the sponsored page.
      const offer = reward;
      claiming = true; paint();
      const message = card.querySelector('.popup-points-message');
      message.textContent = '';
      try {
        const result = await window.nlClaimWithAd('claim_daily_mission_reward', { reward_index: Number(offer.index) },
          'daily_mission_' + Number(offer.index), { format: 'pop', rewardLabel: 'Collect ' + number(offer.points) + ' points' });
        message.textContent = result.msg || 'Points collected.';
        loadedAt = 0;
        await reload(true);
        window.nlRefresh?.();
        document.dispatchEvent(new CustomEvent('nl:popup-points-collected'));
      } catch (error) {
        message.textContent = error.message || 'Your reward could not be collected. Try again.';
        await reload(true);
      } finally { claiming = false; paint(); }
    });
  }
  mount(document.getElementById('learnify-popup-points-home'));
  ids.forEach((id) => {
    const sheet = document.getElementById(id);
    if (!sheet) return;
    sheet.addEventListener('sheet:open', () => {
      mount(sheet.querySelector('.sheet-body'));
      reload();
    });
  });
  reload();
})();

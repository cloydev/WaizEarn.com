/* Completed ranking results. Acknowledgement belongs to the one displayed result. */
(() => {
  'use strict';
  const pending = [], known = new Set();
  let active = false;
  const esc = value => String(value ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  function next() {
    if (active || !pending.length) return;
    active = true;
    const item = pending.shift(), r = item.result;
    const paid = r.status === 'paid', winner = r.hasReward;
    const oldFocus = document.activeElement, oldOverflow = document.body.style.overflow;
    const overlay = document.createElement('div');
    overlay.className = 'waiz-rank-result ' + (winner ? 'is-winner' : 'is-participant');
    overlay.style.setProperty('--rank-accent', item.app === 'learnify' ? '#22d3ee' : '#f472b6');
    overlay.innerHTML = `<section role="dialog" aria-modal="true" aria-labelledby="waizRankResultTitle" tabindex="-1">
      <span class="wrr-brand">${esc(item.app)} <span>WEEK COMPLETE</span></span>
      <div class="wrr-medal" aria-hidden="true"><svg viewBox="0 0 48 48" fill="none"><path d="M15 9h18v12a9 9 0 0 1-18 0V9Z" stroke="currentColor" stroke-width="2.5"/><path d="M15 12H8v5a8 8 0 0 0 9 8M33 12h7v5a8 8 0 0 1-9 8M24 30v8m-7 2h14" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/></svg></div>
      <p class="wrr-board">${esc(r.boardLabel)}</p><p class="wrr-period">${esc(r.label)}</p>
      <h2 id="waizRankResultTitle">${winner ? (paid ? 'Your week. Your reward.' : 'Your prize is reserved.') : 'Thank you for competing.'}</h2>
      <div class="wrr-position"><span>FINAL POSITION</span><strong>#${esc(Number(r.rank).toLocaleString())}</strong></div>
      ${winner ? `<div class="wrr-rewards"><span>${paid ? 'REWARDS RECEIVED' : 'RANK REWARD'}</span>${r.rewardHtml}</div>` : ''}
      <p class="wrr-message">${esc(winner ? (paid ? 'Your rewards have been added to your balance. Keep the momentum going next week.' : 'Your reward is awaiting release. We’ll show your result again when it is paid.') : (r.note || 'This position has no configured prize. A fresh week is another chance to climb.'))}</p>
      <button type="button" class="wrr-continue">${pending.length ? 'Next result' : 'Continue'}</button>
      <small class="wrr-footer">${pending.length ? `${pending.length} more result${pending.length === 1 ? '' : 's'}` : 'Weekly rankings · Monday to Sunday'}</small>
    </section>`;
    const dialog = overlay.querySelector('section'), button = overlay.querySelector('button');
    let closing = false;
    async function close() {
      if (closing) return;
      closing = true;
      button.disabled = true;
      try { await item.ack(r.id); } catch (_) { known.delete(item.key); }
      document.removeEventListener('keydown', keys, true);
      overlay.remove();
      document.body.style.overflow = oldOverflow;
      if (oldFocus?.isConnected) oldFocus.focus({preventScroll:true});
      active = false;
      try { item.refresh?.(); } catch (_) {}
      next();
    }
    function keys(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); close(); }
      if (e.key === 'Tab') { e.preventDefault(); e.stopImmediatePropagation(); button.focus(); }
    }
    button.onclick = close;
    document.addEventListener('keydown', keys, true);
    document.body.append(overlay);
    document.body.style.overflow = 'hidden';
    dialog.focus({preventScroll:true});
  }
  window.WaizRankResults = {
    enqueue(app, results, ack, refresh) {
      for (const result of results || []) {
        // A held prize and its later paid update are separate notices.
        const key = `${app}:${result.id}:${result.status}`;
        if (known.has(key)) continue;
        known.add(key);
        pending.push({app, result, ack, refresh, key});
      }
      next();
    }
  };
})();

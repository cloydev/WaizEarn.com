/* Native sponsor tasks (Bonus + Daily Mission). The provider's reward event submits a one-use server claim; its optional
   signed callback is also accepted.
   2026-11-18: each card has its own "Open Task" button; the AdsGram card (with its "Go") opens only on that tap, and the
   cooldown belongs only to that card's scope. AdsGram refreshes a block at most every 2 minutes; a cached result on a
   different card is never shown as that card's cooldown and instead offers the verified rewarded-video fallback. */
(() => {
  'use strict';
  const boot = window.NL_BOOT || {}, cfg = window.WAIZ_MINI_APP_ADS || {};
  const tasksEnabled = window.WAIZ_RICHADS_CONFIG?.adsgramTasks ?? window.WAIZ_RICHADS_CONFIG?.adsgram;
  const hasHoldTask = !!document.querySelector('[data-adsgram-scope="conversion_hold"]');
  if (!boot.signed_in || boot.demo || ((cfg.ads_enabled === false || tasksEnabled !== true) && !hasHoldTask)) return;
  const initializedCards = new WeakSet();
  async function api(action, block, scope, post = false) {
    for (let attempt = 0; attempt < 2; attempt++) {
      const controller = new AbortController(), timer = setTimeout(() => controller.abort(), 8000);
      try {
        const options = {credentials:'same-origin',cache:'no-store',signal:controller.signal};
        let url = 'api.php?action=' + encodeURIComponent(action) + '&block=' + encodeURIComponent(block) + '&scope=' + encodeURIComponent(scope);
        if (post) {
          options.method = 'POST'; options.headers = {'Content-Type':'application/json'};
          options.body = JSON.stringify({action,block,scope,csrf:boot.csrf || ''});
        }
        const response = await fetch(url, options), result = await response.json();
        if (response.status === 419 && result.csrf_token && !attempt) { boot.csrf=result.csrf_token; continue; }
        if ((!response.ok || !result.ok) && !attempt && (response.status === 429 || response.status >= 500)) continue;
        if (!response.ok || !result.ok) throw new Error(result.msg || 'Task unavailable. Please try again.');
        return result;
      } catch(error) {
        if (!attempt && (error.name === 'AbortError' || error.name === 'TypeError' || error.name === 'SyntaxError')) continue;
        if (error.name === 'AbortError') throw new Error('The task check timed out. Check again when connected.');
        throw error;
      } finally { clearTimeout(timer); }
    }
  }
  const fmt = s => Math.floor(Math.max(0, s) / 60) + ':' + String(Math.max(0, s) % 60).padStart(2, '0');

  function card(host) {
    if (initializedCards.has(host)) return;
    initializedCards.add(host);
    const block = String(host.dataset.adsgramTask || 'task-56836');
    const scope = String(host.dataset.adsgramScope || 'bonus');
    let st = null, open = null, coolTimer = null, coolUntil = 0, starting = false, checking = false, lastNotifiedAt = null, fallbackMode = false;
    host.innerHTML = '<div class="agt-head' + (scope === 'conversion_hold' ? ' agt-hold-head' : '') + '"><img class="agt-logo" src="../images/adsgram.svg" alt="AdsGram" width="38" height="38"><div class="agt-tx"><b>' + (scope === 'conversion_hold' ? 'Task ad' : 'Sponsored task') + '</b>'
      + '<small>' + (scope === 'conversion_hold' ? '<span data-agt-of>0/3</span>' : '<span data-agt-pts>+50 Points</span> · <span data-agt-of>0/5</span> <span>today</span>') + '</small></div>'
      + '<button type="button" class="agt-open" data-agt-open><span data-agt-label>Open Task</span><b data-agt-t hidden></b></button></div>'
      + '<div class="agt-slot" data-agt-slot></div><p class="agt-note" data-task-status role="status" aria-live="polite" hidden></p>';
    const btn = host.querySelector('[data-agt-open]'), label = host.querySelector('[data-agt-label]'), timeEl = host.querySelector('[data-agt-t]');
    const slot = host.querySelector('[data-agt-slot]'), noteEl = host.querySelector('[data-task-status]');

    function notify() {
      window.nlInvalidateTasks?.();
      document.dispatchEvent(new CustomEvent('waiz:bonus-complete'));
      try { Promise.resolve(window.nlRefresh?.()).catch(() => {}); } catch (_) {}
    }
    function note(message, retry, onRetry, retryLabel) {
      noteEl.hidden = !message; noteEl.textContent = message || '';
      if (retry) { const b = document.createElement('button'); b.type = 'button'; b.className = 'agt-retry'; b.textContent = retryLabel || 'Retry'; b.onclick = onRetry; noteEl.append(' ', b); }
    }
    function paintHead() {
      if (!st) return;
      if (scope !== 'conversion_hold') host.querySelector('[data-agt-pts]').textContent = '+' + Number(st.points || 50) + ' Points';
      host.querySelector('[data-agt-of]').textContent = Number(scope === 'conversion_hold' ? st.tasks_today : st.done_today || 0) + '/' + Number(scope === 'conversion_hold' ? st.tasks_limit : st.daily || 5);
    }
    /** The "Open Task" button: ready, counting down after a completed task, or done for today. */
    function paintButton() {
      clearInterval(coolTimer); coolTimer = null;
      const doneToday = st && (scope === 'conversion_hold'
        ? Number(st.tasks_today || 0) >= Number(st.tasks_limit || 3) || Number(st.total_today || 0) >= Number(st.total_limit || 5)
        : Number(st.done_today || 0) >= Number(st.daily || 5));
      btn.hidden = !!open;
      if (doneToday) { btn.disabled = true; label.textContent = 'Done for today'; timeEl.hidden = true; return; }
      const tick = () => {
        const left = Math.ceil((coolUntil - Date.now()) / 1000);
        if (left > 0) { btn.disabled = true; label.textContent = 'Next task in'; timeEl.hidden = false; timeEl.textContent = fmt(left); return; }
        clearInterval(coolTimer); coolTimer = null;
        if (coolUntil > 0) { coolUntil = 0; btn.disabled = true; label.textContent = 'Checking task'; timeEl.hidden = true; hydrate(); return; }
        btn.disabled = !(st && (fallbackMode ? st.task_release_available !== false : st.available !== false)); label.textContent = fallbackMode ? 'Watch ad' : 'Open Task'; timeEl.hidden = true;
      };
      tick();
      if (coolUntil > Date.now()) coolTimer = setInterval(tick, 1000);
    }
    function adopt(state) {
      st = state;
      const wait = Math.max(0, Number(state.cooldown_seconds || 0));
      coolUntil = wait > 0 ? Math.max(coolUntil, Date.now() + wait * 1000) : 0;
      paintHead(); paintButton();
    }
    function close() { if (open) { open.destroy(); open = null; } slot.replaceChildren(); paintButton(); }
    /** A completion that landed elsewhere (signed callback, another sheet): refresh the app once. The first read only
        learns the baseline. */
    function reconcile(state) {
      const completedAt = String(state?.last_completed_at || '');
      if (lastNotifiedAt === null) { lastNotifiedAt = completedAt; return; }
      if (!completedAt || completedAt === lastNotifiedAt) return;
      lastNotifiedAt = completedAt; notify();
    }
    function complete(state) {
      checking = false;
      lastNotifiedAt = String(state?.last_completed_at || lastNotifiedAt || '');
      notify(); close(); adopt(state); note('');
    }
    async function watchFallback() {
      if (checking || starting) return;
      if (typeof window.nlClaimWithAd !== 'function') {
        note('Rewarded ads are still loading. Try again in a moment.', false);
        return;
      }
      checking = true; btn.disabled = true; label.textContent = 'Loading ad…'; note('Preparing a rewarded ad…');
      try {
        const result = scope === 'conversion_hold'
          ? await window.nlClaimWithAd('points_hold_task_ad', {}, 'points_hold_task_ad', {rewardLabel:'Release held points'})
          : await window.nlClaimWithAd('adsgram_task_fallback', {block,scope}, 'adsgram_task_fallback', {rewardLabel:'Complete a sponsored task'});
        if (scope === 'conversion_hold' ? !(Number(result?.released || 0) > 0 || result?.already_released) : !result?.credited)
          throw new Error(result?.msg || 'The ad was watched, but the task is not confirmed yet.');
        complete(result.task_state || await api('adsgram_task_state', block, scope));
      } catch (error) {
        checking = false; btn.disabled = false; label.textContent = 'Watch ad';
        note(error.message || 'The rewarded ad could not be completed. Try again.', false);
      } finally {
        if (checking) { checking = false; btn.disabled = false; label.textContent = 'Watch ad'; }
      }
    }
    async function hydrate() {
      if (open || starting || checking) return;
      try {
        const state = await api('adsgram_task_state', block, scope);
        reconcile(state);
        if (scope === 'conversion_hold' && Number(state.held_points || 0) <= 0) { host.hidden = true; return; }
        if (scope === 'conversion_hold') {
          fallbackMode = false;
          label.textContent = 'Open Task';
        }
        // Tasks switched off (not done for today, no cooldown, not available): keep the card out of the way.
        if (!state.available && !state.credited && !(Number(state.cooldown_seconds || 0) > 0) && scope !== 'conversion_hold') { host.hidden = true; return; }
        // AdsGram tasks switched off entirely: this release is done with a rewarded video instead (the button says so).
        if (scope === 'conversion_hold' && state.adsgram_available === false && state.task_release_available) fallbackMode = true;
        host.hidden = false; adopt(state); note('');
      } catch (error) {
        host.hidden = false;
        if (scope === 'conversion_hold') { fallbackMode = false; btn.hidden = false; btn.disabled = false; label.textContent = 'Open Task'; note('Status unavailable', false); }
        else note(error.message || 'Task status unavailable.', false);
      }
    }
    async function claimTask() {
      if (checking) return;
      checking = true; note('Saving your completed AdsGram task…');
      try {
        const result = await api('adsgram_task_claim', block, scope, true);
        if (!result.credited) throw new Error(result.msg || 'Learnify could not confirm this task.');
        complete(result.task_state || await api('adsgram_task_state', block, scope));
      } catch (error) {
        // A callback and the SDK event can arrive together: read the ledger before showing an error.
        try {
          const state = await api('adsgram_task_state', block, scope);
          if (String(state.last_completed_at || '') !== String(lastNotifiedAt || '')) { complete(state); return; }
        } catch (_) {}
        checking = false;
        note('AdsGram completed the task, but Learnify has not confirmed the reward yet. Retry to save it.', true, claimTask, 'Retry reward');
      }
    }
    /** "Open Task": arm one payable task on the server, then show AdsGram's card with its "Go". */
    async function openTask() {
      if (open || starting || checking) return;
      starting = true; btn.disabled = true; note('');
      let taskArmed = false, fallbackVisible = false;
      try {
        const state = await api('adsgram_task_prepare', block, scope, true);
        reconcile(state); adopt(state);
        if (Number(state.cooldown_seconds || 0) > 0 || !state.available) {
          if (scope === 'conversion_hold' && !state.available && !(Number(state.cooldown_seconds || 0) > 0)
              && state.adsgram_available === false && state.task_release_available) {
            fallbackMode = true; btn.hidden = false; btn.disabled = false; label.textContent = 'Watch ad'; timeEl.hidden = true; note('AdsGram task unavailable.', false);
          } else if (!state.available && !(Number(state.cooldown_seconds || 0) > 0)) note(state.msg || 'AdsGram has no task for you right now. Try again shortly.');
          return;
        }
        taskArmed = true;
        const W = window.WaizTaskCards;
        if (W) await W.loadSdk();
        else if (!window.customElements?.get('adsgram-task')) throw new Error('AdsGram is still loading. Try again in a moment.');
        const reward = scope === 'conversion_hold'
          ? '+500 <img src="images/icons/point.ico" alt="" width="14" height="14" style="vertical-align:-2px">'
          : '+' + Number(state.points || 50) + ' Points';
        const html = '<span slot="reward">' + reward + '</span><button type="button" slot="button">Go</button>'
          + '<button type="button" slot="claim">Check</button><span slot="done">Done</span>';
        if (!W) { // shared helper missing (partial upload): mount directly
          const el = document.createElement('adsgram-task'); el.setAttribute('data-block-id', block); el.innerHTML = html;
          const directFallback = message => {
            fallbackVisible = true; close();
            if (scope === 'conversion_hold') {
              fallbackMode = true; btn.hidden = false; btn.disabled = !st?.task_release_available; label.textContent = 'Watch ad'; note(message, false);
            } else note(message, true, watchFallback, 'Watch ad');
          };
          el.addEventListener('reward', claimTask);
          el.addEventListener('onBannerNotFound', () => directFallback('AdsGram has no task available right now. You can watch a rewarded ad to complete this step.'));
          el.addEventListener('onError', () => directFallback('AdsGram could not load this task. You can watch a rewarded ad instead.'));
          el.addEventListener('onTooLongSession', () => directFallback('This AdsGram task session expired. You can watch a rewarded ad instead.'));
          slot.replaceChildren(el);
          if (el.isConnected && slot.contains(el)) { open = { destroy() { el.remove(); } }; paintButton(); }
          return;
        }
        const mounted = W.mount(slot, { block, html, onReward: claimTask,
          labels: { loading: 'Loading task…', next: 'New task in {t}', none: 'No new task yet — next check in {t}', error: 'AdsGram could not load this task.', session: 'Close and reopen Learnify to load tasks again.', retry: 'Retry' },
          // A recent empty cache is still a confirmed no-task state; let the player use the verified-video fallback.
          onStale: () => { fallbackVisible = true; close();
            if (scope === 'conversion_hold') { fallbackMode = true; btn.hidden = false; btn.disabled = !st?.task_release_available; label.textContent = 'Watch ad'; note('AdsGram is refreshing this task.', false); }
            else note('AdsGram is refreshing this task.', true, watchFallback, 'Watch ad'); return true; },
          onNone: () => { fallbackVisible = true; close();
            if (scope === 'conversion_hold') { fallbackMode = true; btn.hidden = false; btn.disabled = !st?.task_release_available; label.textContent = 'Watch ad'; note('No AdsGram task is available.', false); }
            else note('AdsGram has no task available right now.', true, watchFallback, 'Watch ad'); return true; },
          onError: kind => { fallbackVisible = true; close(); const message = kind === 'session' ? 'AdsGram task session expired.' : 'AdsGram could not load this task.';
            if (scope === 'conversion_hold') { fallbackMode = true; btn.hidden = false; btn.disabled = !st?.task_release_available; label.textContent = 'Watch ad'; note(message, false); }
            else note(message, true, watchFallback, 'Watch ad'); return true; } });
        if (mounted?.el?.isConnected && slot.contains(mounted.el)) open = mounted;
        else { mounted?.destroy(); open = null; }
        if (!fallbackVisible) paintButton();
      } catch (error) {
        if (taskArmed && scope === 'conversion_hold' && st?.task_release_available) {
          fallbackVisible = true; fallbackMode = true; btn.hidden = false; btn.disabled = false; label.textContent = 'Watch ad';
          note(error.message || 'AdsGram could not load this task.', false);
        } else note(error.message, true, openTask, 'Retry task');
      }
      finally { starting = false; if (!open && !fallbackVisible) paintButton(); }
    }
    btn.addEventListener('click', () => fallbackMode ? watchFallback() : openTask());
    const sheet = host.closest('.sheet');
    const visible = () => !sheet || sheet.classList.contains('open');
    const maybe = () => { if (visible()) hydrate(); };
    if (sheet) new MutationObserver(maybe).observe(sheet, { attributes: true, attributeFilter: ['class'] });
    // Coming back from the sponsor (or another tab): the server counters are authoritative.
    const resume = () => { if (!document.hidden && !checking) (open ? api('adsgram_task_state', block, scope).then(state => { if (String(state.last_completed_at || '') !== String(lastNotifiedAt || '')) complete(state); }).catch(() => {}) : maybe()); };
    window.addEventListener('focus', resume);
    document.addEventListener('visibilitychange', resume);
    maybe();
  }
  // The bonus bubble (shared/bonus-bubble.js, 2026-11-20) mounts this same card anywhere in the app.
  window.nlTaskCard = card;
  window.nlTaskState = (block, scope = 'bonus') => api('adsgram_task_state', block || 'task-56836', scope);
  document.querySelectorAll('[data-adsgram-task]').forEach(card);
})();

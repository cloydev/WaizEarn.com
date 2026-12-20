/* Hearnify AdsGram Task blocks. Signed server callbacks count progress; browser
   reward events only start a bounded status check. */
(() => {
  'use strict';
  const BLOCKS = ['task-59764'];
  const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
  let active = '';

  function scopeOf(card) {
    const scope = card?.dataset?.hfAdsgramScope || 'bonus';
    return ['bonus', 'bonus_bubble', 'hc_run', 'hc_boost', 'conversion_hold'].includes(scope) ? scope : 'bonus';
  }

  function completedMessage(scope, state, viaVideo = false) {
    if (scope === 'hc_run') return viaVideo ? 'Hearn Cash run task completed with a rewarded video.' : 'Hearn Cash run task completed.';
    if (scope === 'hc_boost') return viaVideo ? 'Hearn Cash boost task completed with a rewarded video.' : 'Hearn Cash boost task completed.';
    if (scope === 'conversion_hold') return (viaVideo ? 'Rewarded video completed. ' : 'AdsGram task completed. ') + Number(state.tasks_today || state.daily || 0) + '/' + Number(state.tasks_limit || 3) + ' task releases today.';
    const lead = viaVideo ? 'Task completed with a rewarded video. ' : 'AdsGram task completed. ';
    return lead + 'Daily ' + Number(state.daily || 0) + ' · Weekly ' + Number(state.weekly || 0) + '.';
  }

  async function api(block, operation, scope = 'bonus') {
    if (!window.HearnifyApp?.api) throw new Error('Hearnify is still connecting. Try again.');
    return window.HearnifyApp.api('adsgram-task', {method:'POST', body:{operation,block_id:block,task_scope:scope}, timeout:8000});
  }

  function status(card, message) {
    const el = card.querySelector('[data-hf-adsgram-status]');
    if (el) { el.textContent = message; el.hidden = !message; }
  }

  function stopCountdown(card) {
    if (card._hfAdsgramTimer) clearInterval(card._hfAdsgramTimer);
    card._hfAdsgramTimer = null;
    card._hfAdsgramUntil = 0;
  }

  function countdown(card, seconds) {
    const button = card.querySelector('[data-hf-adsgram-start]');
    const until = Date.now() + Math.max(0, Number(seconds) || 0) * 1000;
    stopCountdown(card);
    card._hfAdsgramUntil = until;
    const paint = () => {
      const left = Math.max(0, Math.ceil((card._hfAdsgramUntil - Date.now()) / 1000));
      if (button) {
        button.hidden = false;
        button.disabled = true;
        button.textContent = left ? 'Next task in ' + Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0') : (card._hfAdsgramFallbackMode ? 'Watch ad' : 'Open Task');
      }
      status(card, '');
      if (!left) {
        stopCountdown(card);
        hydrate(card);
      }
    };
    if (seconds > 0) card._hfAdsgramTimer = setInterval(paint, 1000);
    paint();
  }

  async function hydrate(card) {
    if (card._hfAdsgramHydrating || !card.isConnected || Date.now() < Number(card._hfAdsgramUntil || 0)) return;
    const block = card.dataset.hfAdsgramTask || '';
    const scope = scopeOf(card);
    if (!BLOCKS.includes(block)) return;
    card._hfAdsgramHydrating = true;
    try {
      const state = await api(block, 'state', scope);
      if (scope === 'conversion_hold') {
        if (Number(state.held_points || 0) <= 0) { card.hidden = true; return; }
        card.hidden = false;
        const count = card.querySelector('[data-hf-adsgram-count]');
        if (count) count.textContent = 'Task · ' + Number(state.tasks_today || 0) + '/' + Number(state.tasks_limit || 3);
        // Passive status is not an inventory check. Keep AdsGram as the primary action until
        // the user opens it and the provider reports no task (or prepare confirms AdsGram is disabled).
        card._hfAdsgramFallbackMode = false;
        // AdsGram tasks switched off entirely: this release is done with a rewarded video (the button says so).
        if (state.adsgram_available === false && state.task_release_available) card._hfAdsgramFallbackMode = true;
      }
      const wait = Math.max(0, Number(state.cooldown_seconds || 0));
      if (wait > 0) { countdown(card, wait); return; }
      const button = card.querySelector('[data-hf-adsgram-start]');
      if (scope === 'conversion_hold') {
        if (button) {
          button.hidden = false;
          button.textContent = card._hfAdsgramFallbackMode ? 'Watch ad' : 'Open Task';
          button.disabled = card._hfAdsgramFallbackMode ? !state.task_release_available : (!state.available && !state.armed);
          if (card._hfAdsgramFallbackMode) button.dataset.hfAdsgramFallback = '1';
          else delete button.dataset.hfAdsgramFallback;
        }
        status(card, !state.task_release_available ? 'Limit reached' : '');
        return;
      }
      if (button && !button.hidden && button.textContent !== 'Check task') {
        button.disabled = false;
        button.textContent = state.armed ? 'Resume task' : 'Open Task';
      }
      if (state.armed) status(card, 'An AdsGram task is already open. Resume it to finish.');
      else if (scope === 'bonus') status(card, 'Daily ' + Number(state.daily || 0) + ' · Weekly ' + Number(state.weekly || 0) + '. Complete a sponsor task to add progress.');
      else status(card, scope === 'hc_run' ? 'This task counts only toward the current Hearn Cash run.' : 'This task counts only toward the current Hearn Cash boost.');
    } catch (error) {
      status(card, scope === 'conversion_hold' ? 'Status unavailable' : (error.message || 'AdsGram task status is temporarily unavailable.'));
    } finally { card._hfAdsgramHydrating = false; }
  }

  /** Close another card's unfinished AdsGram task (not one that is already waiting for AdsGram's confirmation). */
  function closeOpenTask(card) {
    const slot = card.querySelector('[data-hf-adsgram-slot]');
    if (!slot || card._hfAdsgramPolling || !slot.querySelector('adsgram-task')) return;
    slot.replaceChildren();
    card._hfAdsgramPoll = null;
    const button = card.querySelector('[data-hf-adsgram-start]');
    if (button) {
      button.hidden = false; button.disabled = false;
      button.textContent = card._hfAdsgramFallbackMode ? 'Watch ad' : 'Open Task';
    }
    status(card, '');
  }

  function notify() {
    window.nlInvalidateTasks?.();
    document.dispatchEvent(new CustomEvent('waiz:bonus-complete'));
    document.dispatchEvent(new CustomEvent('waiz:points-hold-change'));
    try { Promise.resolve(window.HearnifyApp?.refresh()).catch(() => {}); } catch (_) {}
  }

  async function watchFallback(card) {
    if (card._hfAdsgramFallbackBusy) return;
    const block = card.dataset.hfAdsgramTask || '';
    const scope = scopeOf(card);
    const button = card.querySelector('[data-hf-adsgram-start]');
    const slot = card.querySelector('[data-hf-adsgram-slot]');
    if (!window.HearnifyAds?.earn) {
      status(card, 'Rewarded ads are still loading. Try again in a moment.');
      return;
    }
    card._hfAdsgramFallbackBusy = true;
    if (button) { button.disabled = true; button.textContent = 'Loading ad…'; }
    status(card, 'Complete the rewarded video to finish this task.');
    try {
      const result = scope === 'conversion_hold'
        ? await window.HearnifyAds.earn('point-hold', {operation:'task-ad', placement:'point_hold_task_ad', reward_label:'Release held points'})
        : await window.HearnifyAds.earn('adsgram-task', {operation:'fallback', block_id:block, task_scope:scope, placement:'adsgram_task_fallback', reward_label:'Complete a sponsored task'});
      if (result?.ads_exhausted || result?.ads_cooldown) throw new Error(result.msg || 'Rewarded ads are unavailable right now.');
      if (scope === 'conversion_hold' ? !(Number(result?.released || 0) > 0 || result?.already_collected) : !result?.credited)
        throw new Error(result?.msg || 'The rewarded ad was not confirmed. Try again.');
      const finalState = scope === 'conversion_hold' ? await api(block, 'state', scope) : result;
      if (slot) slot.replaceChildren();
      if (button) { button.hidden = false; button.disabled = true; button.textContent = 'Next task in 2:00'; delete button.dataset.hfAdsgramFallback; }
      status(card, completedMessage(scope, finalState, true));
      notify();
      countdown(card, Math.max(1, Number(finalState.cooldown_seconds || result.cooldown_seconds || 120)));
    } catch (error) {
      if (button) { button.hidden = false; button.disabled = false; button.dataset.hfAdsgramFallback = '1'; button.textContent = 'Watch ad'; }
      status(card, error.message || 'Rewarded ads could not start. Try again.');
    } finally { card._hfAdsgramFallbackBusy = false; }
  }

  async function mount(card) {
    const block = card.dataset.hfAdsgramTask || '';
    const scope = scopeOf(card);
    const button = card.querySelector('[data-hf-adsgram-start]');
    if (button?.textContent === 'Check task' && typeof card._hfAdsgramPoll === 'function') {
      card._hfAdsgramPoll();
      return;
    }
    if (!BLOCKS.includes(block)) {
      status(card, 'This AdsGram task is unavailable.');
      return;
    }
    // Latest tap owns the block (owner, 2026-11-24): AdsGram shows one task per block, so a task card still open
    // elsewhere on the page closes and this one opens right away. A card already waiting for its confirmation stays.
    document.querySelectorAll('[data-hf-adsgram-task]').forEach(other => { if (other !== card) closeOpenTask(other); });
    active = block;
    stopCountdown(card);
    const slot = card.querySelector('[data-hf-adsgram-slot]');
    if (button) delete button.dataset.hfAdsgramFallback;
    if (button) { button.disabled = true; button.textContent = 'Preparing…'; }
    let taskArmed = false;
    try {
      const prepared = await api(block, 'prepare', scope);
      if (!prepared?.ok) throw new Error(prepared?.msg || 'Could not prepare this task.');
      if (!prepared.available && !prepared.armed) {
        const wait = Math.max(0, Number(prepared.cooldown_seconds || 0));
        if (wait) countdown(card, wait);
        else if (scope === 'conversion_hold' && prepared.adsgram_available === false
            && prepared.task_release_available && !prepared.pending_block) {
          card._hfAdsgramFallbackMode = true;
          if (button) { button.hidden = false; button.disabled = false; button.textContent = 'Watch ad'; button.dataset.hfAdsgramFallback = '1'; }
          status(card, 'AdsGram task unavailable.');
        }
        else {
          if (button && prepared.pending_block) button.textContent = 'Open Task';
          status(card, prepared.msg || (prepared.pending_block ? 'Finish the open AdsGram task first.' : 'Another AdsGram task is already open.'));
        }
        return;
      }
      taskArmed = !!prepared.armed;
      const baseline = String(prepared.last_completed_at || '');
      if (window.WaizTaskCards) await window.WaizTaskCards.loadSdk();
      else if (!window.customElements?.get('adsgram-task')) {
        await Promise.race([
          window.customElements?.whenDefined('adsgram-task') || Promise.reject(new Error('AdsGram task SDK is unavailable.')),
          new Promise((_, reject) => setTimeout(() => reject(new Error('AdsGram task SDK is still loading. Try again.')), 8000))
        ]);
      }
      // AdsGram's own button says "Go" (2026-11-18); "Open Task" is ours and counts down after every task.
      const reward = scope === 'conversion_hold'
        ? '+500 <img src="images/icons/points.ico" alt="" width="14" height="14" style="vertical-align:-2px">'
        : '+1 bonus task';
      const html = '<span slot="reward">' + reward + '</span><button type="button" slot="button">Go</button><button type="button" slot="claim">Check</button><span slot="done">Done</span>';
      let polling = false;
      const poll = async () => {
        if (polling) return;
        polling = true; card._hfAdsgramPolling = true;
        if (button && !button.hidden) { button.disabled = true; button.textContent = 'Checking…'; }
        const deadline = Date.now() + 180000;
        status(card, 'Checking AdsGram confirmation…');
        while (Date.now() < deadline) {
          if (!card.isConnected) { active = ''; card._hfAdsgramPoll = null; polling = false; card._hfAdsgramPolling = false; return; }
          try {
            const state = await api(block, 'state', scope);
            const completedAt = String(state.last_completed_at || '');
            if (completedAt && completedAt !== baseline && !state.armed) {
              if (slot) slot.replaceChildren();
              if (button) { button.hidden = false; button.disabled = true; }
              status(card, completedMessage(scope, state));
              active = '';
              card._hfAdsgramPoll = null;
              countdown(card, Math.max(1, Number(state.cooldown_seconds || 120)));
              notify();
              polling = false; card._hfAdsgramPolling = false;
              return;
            }
          } catch (_) {}
          await sleep(5000);
        }
        status(card, 'AdsGram is still confirming this task. You can check again; its signed confirmation can match for up to 20 minutes.');
        active = '';
        if (button) { button.hidden = false; button.disabled = false; button.textContent = 'Check task'; }
        polling = false; card._hfAdsgramPolling = false;
      };
      card._hfAdsgramPoll = poll;
      const retry = message => {
        if (slot) slot.replaceChildren();
        if (button) { button.hidden = false; button.disabled = false; button.textContent = 'Watch ad'; button.dataset.hfAdsgramFallback = '1'; }
        active = '';
        status(card, scope === 'conversion_hold' ? '' : message);
      };
      // Set the outer control state before mounting: AdsGram can synchronously
      // report no inventory, and retry() must be the last writer in that case.
      if (button) { button.hidden = true; button.textContent = 'Open Task'; }
      status(card, 'Complete the AdsGram task, then return here.');
      const W = window.WaizTaskCards;
      if (W && slot) {
        // AdsGram has one cached Task block. A stale provider-level "done" is
        // handled as a rewarded-video fallback for this scope, never as its cooldown.
        W.mount(slot, { block, html, onReward: poll,
          labels: { loading: 'Loading task…', next: 'New task in {t}', none: 'No new task yet — next check in {t}', error: 'AdsGram could not load this task.', session: 'Restart Hearnify to load tasks again.', retry: 'Retry' },
          onStale: () => { retry('AdsGram is refreshing its task. Complete this task with a rewarded video now.'); return true; },
          onNone: () => { retry('No AdsGram task is available right now. Use the rewarded video option to complete this task.'); return true; },
          onError: kind => { retry(kind === 'session' ? 'This AdsGram session expired. You can complete this task with a rewarded video.' : 'AdsGram could not load this task. You can use the rewarded video instead.'); return true; } });
      } else {
        const task = document.createElement('adsgram-task');
        task.setAttribute('data-block-id', block);
        task.innerHTML = html;
        task.addEventListener('reward', poll);
        task.addEventListener('onBannerNotFound', () => retry('No AdsGram task is available right now. Use the rewarded video option to complete this task.'));
        task.addEventListener('onError', () => retry('AdsGram could not load this task. You can use the rewarded video instead.'));
        task.addEventListener('onTooLongSession', () => retry('This AdsGram session expired. You can complete this task with a rewarded video.'));
        if (slot) slot.replaceChildren(task);
      }
    } catch (error) {
      if (button) {
        button.hidden = false; button.disabled = false;
        if (taskArmed) { button.textContent = 'Watch ad'; button.dataset.hfAdsgramFallback = '1'; }
        else { button.textContent = 'Retry task'; delete button.dataset.hfAdsgramFallback; }
      }
      status(card, error.message || 'AdsGram tasks are unavailable. Try again.');
    } finally {
      if (button && !button.hidden && button.textContent === 'Preparing…') { button.disabled = false; button.textContent = 'Open Task'; }
      if (active === block && !slot?.querySelector('adsgram-task')) active = '';
    }
  }

  document.addEventListener('click', event => {
    const button = event.target.closest('[data-hf-adsgram-start]');
    if (!button || button.disabled) return;
    const card = button.closest('[data-hf-adsgram-task]');
    if (card) button.dataset.hfAdsgramFallback === '1' ? watchFallback(card) : mount(card);
  });

  function hydrateAdded(root) {
    if (root instanceof Element && root.matches('[data-hf-adsgram-task]')) hydrate(root);
    root.querySelectorAll?.('[data-hf-adsgram-task]').forEach(hydrate);
  }
  function cleanupRemoved(root) {
    const cards = [];
    if (root instanceof Element && root.matches('[data-hf-adsgram-task]')) cards.push(root);
    root.querySelectorAll?.('[data-hf-adsgram-task]').forEach(card => cards.push(card));
    cards.forEach(card => {
      stopCountdown(card);
      card._hfAdsgramPoll = null;
      if (active === card.dataset.hfAdsgramTask) active = '';
    });
  }
  hydrateAdded(document);
  new MutationObserver(records => records.forEach(record => {
    record.addedNodes.forEach(node => { if (node.nodeType === 1) hydrateAdded(node); });
    record.removedNodes.forEach(node => { if (node.nodeType === 1) cleanupRemoved(node); });
  })).observe(document.body, {childList:true,subtree:true});
  const resume = () => document.querySelectorAll('[data-hf-adsgram-task]').forEach(card => {
    if (typeof card._hfAdsgramPoll === 'function') card._hfAdsgramPoll();
    else if (Date.now() >= Number(card._hfAdsgramUntil || 0)) hydrate(card);
  });
  window.addEventListener('focus', resume);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) resume(); });

  const style = document.createElement('style');
  style.textContent = '[data-hf-adsgram-task-list]{flex-basis:100%;display:grid;gap:8px;margin-top:8px}[data-hf-adsgram-task-list]>strong{font-size:13px}[data-hf-adsgram-task]{display:grid;grid-template-columns:30px minmax(0,1fr) auto;gap:7px 10px;align-items:center;padding:10px;border:1px solid #94a3b833;border-radius:10px}[data-hf-adsgram-task]>.hf-adsgram-logo{display:block;width:28px;height:28px;object-fit:contain;background:transparent}[data-hf-adsgram-task]>span{font-size:12px;font-weight:600}[data-hf-adsgram-task] button{grid-column:3;grid-row:1;padding:8px 12px;border:0;border-radius:8px;background:#7c3aed;color:white;font:inherit;font-size:11px;font-weight:600;cursor:pointer}[data-hf-adsgram-slot],[data-hf-adsgram-status]{grid-column:1/-1}[data-hf-adsgram-status]{font-size:11px;line-height:1.5;opacity:.72}[data-hf-adsgram-task] button:disabled{opacity:.55;cursor:default}[data-hf-adsgram-task] button[hidden]{display:none}[data-hf-adsgram-task].ptw-hold-task{grid-template-columns:22px minmax(0,1fr);gap:4px 5px;padding:0;border:0;border-radius:0;background:transparent}[data-hf-adsgram-task].ptw-hold-task>.hf-adsgram-logo{width:22px;height:22px;grid-column:1}[data-hf-adsgram-task].ptw-hold-task>span{grid-column:2;font-size:9px;white-space:nowrap}[data-hf-adsgram-task].ptw-hold-task button{grid-column:1/-1;grid-row:2;width:100%;min-height:29px;padding:4px 5px;border:1px solid #c49aff3d;border-radius:8px;background:#47346d;font-size:10px}[data-hf-adsgram-task].ptw-hold-task [data-hf-adsgram-slot],[data-hf-adsgram-task].ptw-hold-task [data-hf-adsgram-status]{grid-column:1/-1}[data-hf-adsgram-task].ptw-hold-task [data-hf-adsgram-status]{font-size:9px;line-height:1.2}[data-hf-adsgram-task].ptw-hold-task [data-hf-adsgram-status][hidden]{display:none}';
  document.head.append(style);
})();

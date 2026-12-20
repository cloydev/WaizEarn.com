/* User-initiated sponsor visits. Only authenticated server callbacks count a task. */
(() => {
  'use strict';
  const learnify = location.pathname.includes('/learnify/');
  const storageKey = 'waiz_bonus_pending_' + (learnify ? 'learnify' : 'hearnify');
  const REQUEST_MS = 8000, CHECK_MS = learnify ? 18000 : 8000, CHECK_REQUEST_MS = learnify ? REQUEST_MS : 2000, POLL_MS = learnify ? 1000 : 1500;
  let state = null, busy = false, loading = false, expires = 0, tokenUntil = 0, pending = '', lastMessage = '', loadedAt = 0;
  const hosts = () => [...document.querySelectorAll('[data-bonus-popup]')];
  const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
  function remembered() {
    try { const value = sessionStorage.getItem(storageKey) || ''; return /^[a-f0-9]{64}$/.test(value) ? value : ''; } catch (_) { return ''; }
  }
  function remember(value) {
    pending = value;
    try { if (value) sessionStorage.setItem(storageKey, value); else sessionStorage.removeItem(storageKey); } catch (_) {}
  }
  async function api(operation, token = '', timeout = REQUEST_MS) {
    const controller = new AbortController();
    let timer;
    const request = async () => {
      if (!learnify) {
        if (!window.HearnifyApp?.api) throw new Error('Tasks are still loading. Try again.');
        return window.HearnifyApp.api('bonus-popup', { method:'POST', body:{ operation, token }, timeout });
      }
      for (let attempt = 0; attempt < 2; attempt++) {
        const response = await fetch('api.php', { method:'POST', credentials:'same-origin', cache:'no-store',
          signal:controller.signal, headers:{'Content-Type':'application/json'},
          body:JSON.stringify({action:'bonus_popup',operation,token,csrf:window.NL_BOOT?.csrf || ''}) });
        const result = await response.json();
        if (response.status === 419 && result.csrf_token && !attempt) {
          if (window.NL_BOOT) window.NL_BOOT.csrf = result.csrf_token;
          continue;
        }
        if (!response.ok) throw new Error(result.msg || 'Tasks could not reconnect. Please try again.');
        return result;
      }
    };
    try {
      // The deadline also covers an SDK transport that ignores AbortSignal or stalls reading JSON.
      return await Promise.race([request(), new Promise((_, reject) => {
        timer = setTimeout(() => { controller.abort(); reject(new Error('The task check timed out. Your visit is saved; check again.')); }, Math.max(1, timeout));
      })]);
    } finally { clearTimeout(timer); }
  }
  function notify() {
    window.nlInvalidateTasks?.();
    document.dispatchEvent(new CustomEvent('waiz:bonus-complete',{detail:{source:'bonus-popup'}}));
    try { Promise.resolve(learnify ? window.nlRefresh?.() : window.HearnifyApp?.refresh()).catch(() => {}); } catch (_) {}
  }
  function apply(result) {
    const previous = state;
    const saved = remembered();
    state = result; loadedAt = Date.now();
    const cooldown = Math.max(0, Number(result.cooldown_seconds || 0));
    expires = cooldown > 0 ? Date.now() + cooldown * 1000 : 0;
    tokenUntil = Date.now() + Number(result.expires_in || 0) * 1000;
    remember(result.token && (result.pending || result.token === saved) ? result.token : '');
    if (previous && (Number(result.daily) > Number(previous.daily) || Number(result.weekly) > Number(previous.weekly))) notify();
    else if (saved && !result.token && Number(result.cooldown_seconds) > 0) notify();
  }
  function paint(message = '') {
    if (message) lastMessage = message;
    const wait = Math.max(0, Math.ceil((expires - Date.now()) / 1000));
    for (const host of hosts()) {
      if (!host.querySelector('[data-bonus-visit]')) host.innerHTML = '<section class="waiz-bonus-task" data-bonus-monetag><div><strong>Monetag bonus task</strong><small data-bonus-count></small></div><button type="button" data-bonus-visit>View Monetag task</button><button type="button" data-bonus-new hidden>Try another task</button><p aria-live="polite"></p></section>';
      const counts = state?.ok ? 'Daily ' + Math.min(5, Number(state.daily || 0)) + '/5 · Weekly ' + Math.min(30, Number(state.weekly || 0)) + '/30' : 'Task progress will appear after reconnecting.';
      const button = host.querySelector('[data-bonus-visit]');
      const ready = state?.ok && state.available !== false;
      button.disabled = busy || loading || wait > 0;
      const label = busy ? 'Checking…' : loading ? 'Loading…' : wait ? 'Next task ' + Math.floor(wait/60) + ':' + String(wait%60).padStart(2,'0') : pending ? 'Check completion' : ready && state.token ? 'View task' : 'Retry tasks';
      if (button.textContent !== label) button.textContent = label;
      const count = host.querySelector('[data-bonus-count]');
      if (count.textContent !== counts) count.textContent = counts;
      const note = busy ? 'Checking your Monetag task…' : loading ? 'Loading Monetag task status…' : lastMessage || state?.msg || 'A confirmed Monetag visit counts as one task. Task progress is shared with daily and weekly missions. Two minutes between completed tasks.';
      const status = host.querySelector('p');
      if (status.textContent !== note) status.textContent = note;
      const another = host.querySelector('[data-bonus-new]');
      another.hidden = !pending || busy || wait > 0;
      another.disabled = busy;
    }
  }
  async function load() {
    const result = await api('prepare', remembered());
    if (!result?.ok) throw new Error(result?.msg || 'Tasks are unavailable right now.');
    apply(result);
  }
  async function prepare() {
    if (busy || loading || !hosts().length) return;
    loading = true; paint();
    try { await load(); }
    catch (error) { state = {ok:false,msg:error.message}; lastMessage = error.message; }
    finally { loading = false; paint(); }
  }
  function finish(result) {
    remember(''); state = result; loadedAt = Date.now();
    const cooldown = Math.max(0, Number(result.cooldown_seconds || 0));
    expires = cooldown > 0 ? Date.now() + cooldown * 1000 : 0;
    lastMessage = 'Bonus task completed. Daily and weekly progress updated.';
    notify();
  }
  async function discard() {
    const token = pending;
    if (token) {
      const result = await api('abandon', token);
      if (result.completed) { finish(result); return; }
      if (!result.ok && !result.expired) throw new Error(result.msg || 'Please check this task again.');
    }
    remember(''); await load();
  }
  async function checkCompletion(sdk = null) {
    const token = pending, deadline = Date.now() + CHECK_MS;
    do {
      const result = await api('complete', token, Math.min(CHECK_REQUEST_MS, Math.max(1, deadline - Date.now())));
      if (result.completed) { finish(result); return; }
      if (result.expired) { remember(''); state = null; lastMessage = result.msg; await load(); return; }
      if (!result.ok && !result.pending) throw new Error(result.msg || 'The task could not be checked.');
      state = {...state, ...result, ok:true};
      if (sdk?.nonValued || sdk?.noFill) {
        await discard();
        lastMessage = sdk.nonValued ? 'The sponsor did not count this visit. You can try another task.' : 'No sponsored task opened. Please try again.';
        return;
      }
      if (Date.now() >= deadline) break;
      await sleep(POLL_MS);
    } while (pending === token);
    if (pending) lastMessage = 'Sponsor confirmation has not arrived yet. Check completion again, or try another task. A delayed confirmed visit will still count.';
  }
  async function resume() {
    if (busy || loading || !pending || !hosts().length || document.hidden) return;
    busy = true; paint();
    try { await checkCompletion(); } catch (error) { lastMessage = error.message; }
    finally { busy = false; paint(); }
  }
  document.addEventListener('click', async event => {
    const button = event.target.closest('[data-bonus-visit],[data-bonus-new]');
    if (!button || button.disabled || busy || loading) return;
    if (button.matches('[data-bonus-new]')) {
      busy = true; paint();
      try { await discard(); lastMessage = state?.cooldown_seconds ? 'Bonus task completed.' : 'A new task is ready. Tap View task.'; }
      catch (error) { lastMessage = error.message; }
      finally { busy = false; paint(); }
      return;
    }
    if (!pending && (!state?.ok || state.available === false || !state.token || Date.now() >= tokenUntil)) {
      lastMessage = ''; await prepare(); return;
    }
    if (!pending && (window.HearnifyApp?.adBusy || window.WaizRewarded?.busy)) {
      paint(window.WaizRewarded?.recoveryRequired ? 'The previous ad stopped responding. Close it and reopen the app to try again.' : 'Finish the current ad before starting a task.'); return;
    }
    busy = true; lastMessage = ''; paint();
    try {
      let sdk = null;
      if (!pending) {
        const run = window['show_' + state.zone];
        if (typeof run !== 'function') throw new Error('Sponsored tasks are still loading. Please try again.');
        remember(state.token);
        sdk = {noFill:false,nonValued:false};
        // Invoke synchronously in this real click, before any API await, to preserve popup permission.
        let attempt;
        try { attempt = run({type:'pop',ymid:pending,requestVar:'bonus_task',catchIfNoFeed:true}); }
        catch (error) { await discard(); throw error; }
        Promise.resolve(attempt).then(value => {
          sdk.nonValued = value?.reward_event_type === 'non_valued';
        }, error => {
          // Failed SDK verification may follow a successful open: keep the token for server reconciliation.
          sdk.noFill = /empty.?feed|no.?fill|no.?ads|no.?feed|sdk.not.ready|user.?gesture|directly in response|popup.?blocked/i.test(String(error?.message || error || ''));
        });
        api('start',pending).catch(() => {}); // Persist recovery even when the provider Promise never settles.
      }
      // Do not await the provider Promise. Its page may open while it rejects or never settles.
      await checkCompletion(sdk);
    } catch (error) { lastMessage = error.message; }
    finally { busy = false; paint(); }
  });
  const style = document.createElement('style');
  style.textContent = '.waiz-bonus-task{margin:16px 0;padding:18px;border:1px solid #94a3b833;border-radius:14px;background:#94a3b80a;display:flex;gap:12px;align-items:center;flex-wrap:wrap}.waiz-bonus-task>div{flex:1;min-width:150px}.waiz-bonus-task strong{font-size:14px}.waiz-bonus-task small{display:block;margin-top:5px;font-size:12px;opacity:.7}.waiz-bonus-task button{padding:10px 14px;border:0;border-radius:9px;background:#2563eb;color:white;font:inherit;font-size:12px;font-weight:600;cursor:pointer}.waiz-bonus-task button[data-bonus-new]{background:transparent;border:1px solid #94a3b855;color:inherit}.waiz-bonus-task [hidden]{display:none!important}.waiz-bonus-task button:disabled{opacity:.5;cursor:default}.waiz-bonus-task p{flex-basis:100%;margin:0;font-size:11px;line-height:1.6;opacity:.7}';
  document.head.append(style);
  new MutationObserver(() => {
    if (hosts().some(host => !host.querySelector('[data-bonus-visit]'))) {
      paint();
      if (!busy && (!state || Date.now() - loadedAt > 15000)) prepare();
    }
  }).observe(document.body,{childList:true,subtree:true});
  window.addEventListener('focus', () => { if (pending) resume(); else if (!busy && Date.now()-loadedAt>15000) prepare(); });
  document.addEventListener('visibilitychange', () => { if (!document.hidden) { if (pending) resume(); else if (!busy && Date.now()-loadedAt>15000) prepare(); } });
  document.addEventListener('waiz:bonus-complete', event => {
    if (event.detail?.source === 'bonus-popup' || busy || loading) return;
    prepare();
  });
  setInterval(() => {
    if (!hosts().length) return;
    if (expires && Date.now() >= expires && !busy && !pending) { expires = 0; lastMessage = ''; prepare(); }
    else paint();
  },1000);
  if (hosts().length) prepare();
})();

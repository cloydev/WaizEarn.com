/* Account-scoped activity banners. Decisions come from authenticated app APIs. */
(function () {
  'use strict';
  if (window.WaizNotice) return;
  let load, scope = '', seen = new Set(), queue = [], active = null;
  let timer = 0, dismissTimer = 0, busy = false, failures = 0;
  const storageKey = () => 'waiz_notices_v1:' + scope;
  function readSeen() {
    try { return new Set(JSON.parse(localStorage.getItem(storageKey()) || '[]')); }
    catch (_) { return seen; }
  }
  function remember(id) {
    seen = readSeen(); seen.add(id);
    try { localStorage.setItem(storageKey(), JSON.stringify(Array.from(seen).slice(-200))); } catch (_) {}
  }
  function close() {
    clearTimeout(dismissTimer);
    if (!active) return;
    const node = active; active = null;
    node.classList.remove('wn-visible');
    setTimeout(() => { node.remove(); drain(); }, 230);
  }
  function drain() {
    if (active || document.hidden) return;
    seen = readSeen();
    let item;
    while (queue.length && !item) {
      const next = queue.shift(); if (!seen.has(next.id)) item = next;
    }
    if (!item) return;
    const node = document.createElement('div');
    node.className = 'waiz-notice wn-' + (['ok', 'warn', 'info'].includes(item.tone) ? item.tone : 'info');
    node.setAttribute('role', 'status'); node.setAttribute('aria-live', 'polite');
    const bell = document.createElement('span'); bell.className = 'wn-bell'; bell.setAttribute('aria-hidden', 'true');
    bell.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9Z"/><path d="M10 21h4"/></svg>';
    const copy = document.createElement('div'); copy.className = 'wn-copy';
    const title = document.createElement('b'); title.textContent = String(item.title || 'Activity update').slice(0, 100);
    copy.append(title);
    if (item.body) { const body = document.createElement('span'); body.textContent = String(item.body).slice(0, 240); copy.append(body); }
    const button = document.createElement('button'); button.type = 'button'; button.className = 'wn-close';
    button.setAttribute('aria-label', 'Dismiss notification'); button.textContent = '\u00d7'; button.addEventListener('click', close);
    node.append(bell, copy, button); document.body.append(node); active = node;
    remember(item.id);
    requestAnimationFrame(() => { if (active === node) node.classList.add('wn-visible'); });
    dismissTimer = setTimeout(close, 5500);
    node.addEventListener('mouseenter', () => clearTimeout(dismissTimer));
    node.addEventListener('mouseleave', () => { dismissTimer = setTimeout(close, 3500); });
    node.addEventListener('focusin', () => clearTimeout(dismissTimer));
    node.addEventListener('focusout', () => { dismissTimer = setTimeout(close, 3500); });
  }
  function accept(result) {
    if (!result || !result.scope || !Array.isArray(result.notices)) return;
    if (scope !== result.scope) {
      queue = []; close(); scope = result.scope; seen = readSeen();
    }
    const ids = new Set(queue.map(n => n.id));
    result.notices.slice().reverse().forEach(n => {
      if (n && typeof n.id === 'string' && !seen.has(n.id) && !ids.has(n.id)) { queue.push(n); ids.add(n.id); }
    });
    queue = queue.slice(-20); drain();
  }
  async function poll() {
    clearTimeout(timer);
    if (!load || busy) return;
    if (!document.hidden && navigator.onLine !== false) {
      busy = true;
      try {
        const result = await load();
        if (!result || !result.scope || !Array.isArray(result.notices)) throw new Error('Notice feed unavailable');
        accept(result); failures = 0;
      } catch (_) { failures = Math.min(4, failures + 1); }
      finally { busy = false; }
    }
    timer = setTimeout(poll, Math.min(120000, 20000 * Math.pow(2, failures)));
  }
  window.WaizNotice = { start(loader) { if (load) return; load = loader; timer = setTimeout(poll, 2000); }, accept, refresh: poll };
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) { if (active) close(); }
    else { drain(); poll(); }
  });
  window.addEventListener('online', poll);
})();

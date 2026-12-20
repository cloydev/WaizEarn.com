(() => {
  'use strict';
  const POLL_MS = 45000;
  const storagePrefix = 'waiz-dashboard-notifications-v2:';
  let scope = null, state = { after: {}, seen: {} }, sources = [], unavailable = [];
  let loaded = false, polling = false, modalOpen = false, filter = 'all', appFilter = '';
  let baseTitle = document.title.replace(/^\(\d+\)\s*/, '');
  let lastFocus = null;
  const liveNotes = new Set();
  const DESKTOP_MS = window.WaizUX?.noticeMs || 10000;

  function save() {
    if (!scope) return;
    try { localStorage.setItem(storagePrefix + scope, JSON.stringify(state)); } catch (_) { /* private browsing */ }
  }
  function restore(key) {
    try {
      const s = JSON.parse(localStorage.getItem(storagePrefix + key) || 'null');
      if (s && typeof s.after === 'object' && s.after && typeof s.seen === 'object' && s.seen) return s;
    } catch (_) { /* unavailable or invalid storage */ }
    return null;
  }
  const attentionCount = () => sources.reduce((sum, s) => sum + Math.max(Number(s.pending) || 0, Number(s.unread) || 0), 0);
  function ensureBell() {
    const header = document.querySelector('.dash-top');
    if (!header) return null;
    let bell = header.querySelector('.notify-bell');
    if (bell) return bell;
    bell = document.createElement('button');
    bell.className = 'notify-bell'; bell.type = 'button'; bell.title = 'Dashboard notifications and activity';
    bell.setAttribute('aria-label', 'Open dashboard notifications');
    bell.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"/><path d="M10 21h4"/></svg><em hidden>0</em>';
    bell.addEventListener('click', openNotifyModal);
    if ('Notification' in window && Notification.permission === 'granted') bell.classList.add('armed');
    header.insertBefore(bell, header.querySelector('a[href*="logout"]'));
    return bell;
  }
  function paintBadge() {
    const total = attentionCount();
    baseTitle = document.title.replace(/^\(\d+\)\s*/, '');
    document.title = total > 0 ? `(${total}) ${baseTitle}` : baseTitle;
    const bell = ensureBell(), counter = bell?.querySelector('em');
    if (counter) { counter.textContent = total > 99 ? '99+' : String(total); counter.hidden = total < 1; }
    bell?.setAttribute('aria-label', `Open dashboard notifications, ${total} items need attention`);
  }
  function retireDesktopAlerts() {
    liveNotes.forEach(note => { clearTimeout(note.__uxHide); try { note.close(); } catch (_) {} });
    liveNotes.clear();
  }
  function desktopAlert(title, options = {}) {
    if (!('Notification' in window) || Notification.permission !== 'granted') return;
    let note;
    try { note = new Notification(title, { requireInteraction: false, ...options }); } catch (_) { return; }
    liveNotes.add(note);
    const drop = () => { clearTimeout(note.__uxHide); liveNotes.delete(note); try { note.close(); } catch (_) {} };
    note.__uxHide = setTimeout(drop, DESKTOP_MS);
    note.onclose = () => { clearTimeout(note.__uxHide); liveNotes.delete(note); };
    note.onclick = () => { try { window.focus(); } catch (_) {} drop(); openNotifyModal(); };
  }
  function markSeen() {
    sources.forEach(s => { state.seen[s.key] = s.cursor; s.unread = 0; });
    save(); paintBadge();
  }
  async function poll() {
    if (polling) return;
    polling = true;
    let repoll = false;
    try {
      const query = new URLSearchParams({ after: JSON.stringify(state.after), seen: JSON.stringify(state.seen) });
      const response = await fetch('api/notifications.php?' + query, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!response.ok) throw new Error('Notification check unavailable');
      const data = await response.json();
      if (!data.success) throw new Error('Notification check unavailable');
      if (scope !== data.scope) {
        scope = data.scope;
        const saved = restore(scope);
        state = saved || { after: {}, seen: {} };
        if (saved) { repoll = true; return; }
      }
      sources = Array.isArray(data.sources) ? data.sources : [];
      // Preserve remote Hearnify payout visibility when it uses D1/Worker.
      if (!sources.some(s => s.key === 'hearnify-redeem') && data.counts?.hearnify_source === 'cloud') {
        sources.push({ key: 'hearnify-cloud', app_key: 'hearnify', app: 'Hearnify', label: 'Redeem requests', page: 'hearnify-redemptions', pending: Number(data.counts.hearnify), unread: 0, new_count: 0, cursor: 0, events: [] });
      }
      unavailable = data.unavailable || [];
      const arrivals = sources.filter(s => Number(s.new_count) > 0);
      sources.forEach(s => {
        const previous = state.pending?.[s.key];
        if (loaded && previous != null && s.pending > previous && !s.new_count) {
          s.new_count = s.pending - previous;
          arrivals.push(s);
        }
      });
      state.pending ||= {};
      sources.forEach(s => {
        if (state.seen[s.key] == null) state.seen[s.key] = s.cursor;
        state.after[s.key] = s.cursor;
        state.pending[s.key] = s.pending;
      });
      loaded = true;
      save();
      if (modalOpen) { markSeen(); renderBody(); }
      paintBadge();
      if (arrivals.length && !modalOpen) {
        const body = arrivals.map(s => `${s.app} · ${s.label}: ${s.new_count} new`).join('\n');
        desktopAlert('New dashboard activity', { body, icon: '../images/waiz-logo-256.png', tag: 'waiz-activity' });
        const first = arrivals[0];
        window.WaizUX?.toast({ type: 'info', title: `${first.app} · ${first.label}`, message: body, duration: 10000,
          action: { label: 'Open activity', run: () => navigate(first.page) } });
      }
    } catch (_) {
      if (modalOpen) {
        const status = document.getElementById('notifyStatus');
        if (status) status.textContent = 'Could not refresh notifications. Showing the last available activity.';
      }
    } finally {
      polling = false;
      if (repoll) poll();
    }
  }
  function navigate(page) {
    closeNotifyModal();
    const url = '?page=' + encodeURIComponent(page);
    if (window.dashboardNavigate) window.dashboardNavigate(url); else window.location.href = url;
  }
  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text != null) node.textContent = String(text);
    return node;
  }
  function ensureNotifyModal() {
    let modal = document.getElementById('notifyModal');
    if (modal) return modal;
    modal = el('div', 'dash-modal notify-modal'); modal.id = 'notifyModal'; modal.setAttribute('aria-hidden', 'true');
    modal.innerHTML = `<div class="modal-backdrop" data-notify-close></div>
      <section class="modal-dialog" role="dialog" aria-modal="true" aria-labelledby="notifyTitle">
        <header><div><span>ACROSS YOUR APPS</span><h3 id="notifyTitle">Notifications</h3></div><button type="button" class="icon-button" data-notify-close aria-label="Close">×</button></header>
        <div class="notify-controls"><div role="group" aria-label="Notification view"><button type="button" data-notify-filter="all">All updates</button><button type="button" data-notify-filter="attention">Needs attention</button><button type="button" data-notify-filter="activity">Recent activity</button></div><select id="notifyApp" aria-label="Filter by app"><option value="">All apps</option><option value="company">Waiz</option><option value="waizearn">Learnify</option><option value="paldearn">PaldEarn</option><option value="hearnify">Hearnify</option><option value="tracearn">Tracearn</option><option value="promoters">Promoters</option></select></div>
        <p id="notifyStatus" class="notify-status" role="status"></p><div class="notify-body" id="notifyBody"></div>
        <footer class="notify-foot"><button type="button" class="button ghost" id="notifyRefresh">Refresh</button><button type="button" class="button ghost" id="notifyArm">Enable desktop alerts</button></footer>
      </section>`;
    document.body.append(modal);
    modal.querySelectorAll('[data-notify-close]').forEach(node => node.addEventListener('click', closeNotifyModal));
    modal.querySelectorAll('[data-notify-filter]').forEach(node => node.addEventListener('click', () => { filter = node.dataset.notifyFilter; renderBody(); }));
    modal.querySelector('#notifyApp').addEventListener('change', e => { appFilter = e.target.value; renderBody(); });
    modal.querySelector('#notifyRefresh').addEventListener('click', poll);
    modal.addEventListener('keydown', e => {
      if (e.key === 'Escape') { e.preventDefault(); closeNotifyModal(); }
      if (e.key === 'Tab') {
        const controls = [...modal.querySelectorAll('button,a,select')].filter(n => !n.disabled);
        const first = controls[0], last = controls.at(-1);
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    });
    modal.querySelector('#notifyArm').addEventListener('click', async () => {
      if (!('Notification' in window)) return window.WaizUX?.alert({ tone: 'warn', title: 'Desktop alerts are unavailable', message: 'The bell and in-page notifications still work in this browser.' });
      const permission = await Notification.requestPermission();
      ensureBell()?.classList.toggle('armed', permission === 'granted');
      if (permission === 'granted') desktopAlert('Waiz Dashboard', { body: 'Alerts for all dashboard activity are on.', tag: 'waiz-armed' });
    });
    return modal;
  }
  function actionRow(source, title, detail, activity = false) {
    const row = el('article', 'notify-row' + (activity ? ' activity' : ''));
    const copy = el('span', 'notify-copy');
    copy.append(el('b', '', title), el('small', '', detail));
    const link = el('a', 'button primary', 'Open'); link.href = '?page=' + encodeURIComponent(source.page);
    link.addEventListener('click', e => { if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return; e.preventDefault(); navigate(source.page); });
    row.append(el('span', 'notify-dot'), copy, link);
    return row;
  }
  function renderBody() {
    const modal = ensureNotifyModal(), body = modal.querySelector('#notifyBody');
    body.replaceChildren();
    modal.querySelectorAll('[data-notify-filter]').forEach(n => n.setAttribute('aria-pressed', String(n.dataset.notifyFilter === filter)));
    const selected = sources.filter(s => !appFilter || s.app_key === appFilter);
    const status = modal.querySelector('#notifyStatus');
    status.textContent = !loaded ? 'Loading activity…' : unavailable.length ? `Some activity sources are unavailable: ${unavailable.join(', ')}. Available sources are shown below.` : 'Feedback, reviews, requests, rewards, new users and dashboard activity.';
    if (filter !== 'activity') {
      if (filter === 'all' && selected.some(s => s.pending > 0)) body.appendChild(el('h4', 'notify-section', 'Needs attention'));
      selected.filter(s => s.pending > 0).forEach(s => body.appendChild(actionRow(s, `${s.pending} ${s.label.toLowerCase()}`, `${s.app} · Needs attention`)));
      if (!body.children.length) body.appendChild(el('p', 'notify-empty', loaded ? 'No outstanding work in the available sources. See Recent activity for updates and feedback.' : 'Loading notifications…'));
    }
    if (filter !== 'attention') {
      if (filter === 'all') body.appendChild(el('h4', 'notify-section', 'Recent activity'));
      const events = selected.flatMap(s => (s.events || []).map(e => ({ source: s, event: e })))
        .sort((a, b) => String(b.event.at || '').localeCompare(String(a.event.at || '')) || b.event.id - a.event.id).slice(0, 60);
      events.forEach(({ source: s, event: e }) => {
        const date = e.at ? new Date(e.at).toLocaleString(undefined, { timeZone: 'Asia/Manila', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '';
        body.appendChild(actionRow(s, e.title + (e.detail ? ' · ' + e.detail : ''), `${s.app} · #${e.id}${date ? ' · ' + date + ' Manila' : ''}`, true));
      });
      if (!events.length) body.appendChild(el('p', 'notify-empty', 'No recent activity in the available sources.'));
    }
  }
  function closeNotifyModal() {
    const modal = document.getElementById('notifyModal');
    if (!modal) return;
    modalOpen = false; modal.classList.remove('open'); modal.setAttribute('aria-hidden', 'true'); document.body.classList.remove('modal-open');
    if (lastFocus?.isConnected) lastFocus.focus();
  }
  function openNotifyModal() {
    const modal = ensureNotifyModal();
    lastFocus = document.activeElement;
    modalOpen = true; markSeen(); renderBody();
    modal.classList.add('open'); modal.setAttribute('aria-hidden', 'false'); document.body.classList.add('modal-open');
    modal.querySelector('[data-notify-close].icon-button').focus();
    poll();
  }
  window.openDashboardNotifications = openNotifyModal;
  window.dashboardEnsureBell = () => { ensureBell(); paintBadge(); };
  window.dashboardNotifyPoll = poll;
  ensureBell(); poll(); setInterval(poll, POLL_MS);
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') { retireDesktopAlerts(); poll(); } });
  window.addEventListener('pagehide', retireDesktopAlerts);
})();

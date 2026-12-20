/* ==========================================================================
   Waiz Dashboard — shell navigation
   Swaps <main> in place for both route changes and post-action refreshes, so
   the browser never reloads the dashboard. A "soft" navigation (same route,
   triggered by WaizUX.refresh after an approve/save) keeps scroll position,
   re-syncs the sidebar counters and reports failure with a toast instead of
   throwing the admin back to a blank page load.
   ========================================================================== */
(() => {
  'use strict';
  const nav = document.getElementById('dashboardNav');
  let controller = null;
  const volatileKeys = ['DASH_BOT', 'DASH_PALD', 'DASH_HEARNIFY', 'DASH_ANALYTICS', 'DASH_USERS', 'DASH_SUPPORT', 'DASH_ANNOUNCEMENTS', 'WAIZ_MANAGEMENT', 'WAIZ_ENGAGEMENT', 'POPUP_CANVAS', 'HEARNIFY_ADMIN'];

  function isDashboardLink(link, event) {
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target || link.hasAttribute('download')) return false;
    const url = new URL(link.href, location.href);
    return url.origin === location.origin && url.pathname === location.pathname && url.searchParams.has('page');
  }

  async function runModuleScripts(module, baseUrl) {
    for (const script of [...module.querySelectorAll('script')]) {
      if (script.src) {
        const source = await fetch(new URL(script.getAttribute('src'), baseUrl), { credentials: 'same-origin' }).then((response) => { if (!response.ok) throw new Error('Module script failed to load.'); return response.text(); });
        Function(`${source}\n//# sourceURL=${script.src}`)();
      } else if (script.textContent.trim()) Function(script.textContent)();
    }
  }

  /* Sidebar counters are rendered server-side; after an action they are the
     admin's proof the queue actually shrank, so pull the fresh numbers out of
     the response and animate the ones that changed. */
  function syncNavBadges(parsed) {
    const incoming = new Map();
    parsed.querySelectorAll('#dashboardNav a[href*="page="]').forEach((link) => {
      const page = new URL(link.href, location.href).searchParams.get('page');
      if (page) incoming.set(page, link.querySelector('.nav-count')?.textContent ?? '');
    });
    applyNavBadges(incoming);
  }

  /* Pages that resolve a queue item without re-rendering the route (the card
     queues reload their own list) ask the counter endpoint directly. */
  async function refreshNavBadges() {
    try {
      const response = await fetch('api/nav-badges.php', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const data = await response.json();
      if (!data?.success) return;
      const incoming = new Map();
      nav?.querySelectorAll('a[href*="page="]').forEach((link) => {
        const page = new URL(link.href, location.href).searchParams.get('page');
        if (page) incoming.set(page, data.badges[page] ?? '');
      });
      applyNavBadges(incoming);
    } catch (_) { /* counters are advisory — never block the page on them */ }
  }

  function applyNavBadges(incoming) {
    nav?.querySelectorAll('a[href*="page="]').forEach((link) => {
      const page = new URL(link.href, location.href).searchParams.get('page');
      if (!incoming.has(page)) return;
      const next = incoming.get(page);
      let badge = link.querySelector('.nav-count');
      const current = badge?.textContent ?? '';
      if (current === next) return;
      if (!next) { badge?.remove(); return; }
      if (!badge) { badge = document.createElement('em'); badge.className = 'nav-count'; link.appendChild(badge); }
      badge.textContent = next;
      badge.classList.remove('ux-status-swap');
      void badge.offsetWidth;
      badge.classList.add('ux-status-swap');
    });
  }

  async function navigate(target, { replace = false, keepScroll = false, soft = false } = {}) {
    if (window.popupStudioBeforeLeave && !(await window.popupStudioBeforeLeave())) return;
    /* A soft refresh follows a save, so nothing is at risk; a real route change
       away from half-finished edits asks first. */
    if (!soft && window.WaizUX && !(await window.WaizUX.confirmDiscard(document))) return;
    const url = new URL(target, location.href);
    const navScroll = nav?.querySelector('nav')?.scrollTop || 0;
    const pageScroll = window.scrollY;
    controller?.abort();
    controller = new AbortController();
    // A route fetch that has not answered is not a reason to trap the whole
    // dashboard behind a dimmed, endless loader. Give the server a generous
    // window, then keep the current working page in place and show recovery.
    let timedOut = false;
    const timeout = window.setTimeout(() => {
      timedOut = true;
      controller?.abort();
    }, 15000);
    /* A soft refresh stays visually silent — no dimming, no shimmer, nothing
       that reads as "the page went away". The top progress bar is the only
       tell, and the changed values light themselves up when they land. */
    if (!soft) document.body.classList.add('dashboard-loading');
    window.WaizUX?.progress.start();

    try {
      const response = await fetch(url, { credentials: 'same-origin', headers: { 'X-Dashboard-Navigation': '1' }, signal: controller.signal });
      if (!response.ok) throw new Error(`Dashboard returned ${response.status}.`);
      const parsed = new DOMParser().parseFromString(await response.text(), 'text/html');
      const incomingMain = parsed.querySelector('.dash-shell>main');
      const currentMain = document.querySelector('.dash-shell>main');
      if (!incomingMain || !currentMain) throw new Error('Dashboard content was incomplete.');

      const swap = () => {
        window.popupStudioDispose?.();
        currentMain.replaceWith(incomingMain);
        document.title = parsed.title;
        document.body.dataset.dashboardGroup = parsed.body.dataset.dashboardGroup || 'company';
      };

      if (soft && window.WaizUX) {
        window.popupStudioDispose?.();
        /* A refresh after a save must not make the page disappear and come
           back. Reconcile the current view against the fresh markup instead:
           rows keep their nodes, only changed values move, and anything the
           admin is mid-way through is left alone. */
        window.WaizUX.morph(currentMain, incomingMain);
        document.title = parsed.title;
        document.body.dataset.dashboardGroup = parsed.body.dataset.dashboardGroup || 'company';
      } else if (document.startViewTransition && !window.WaizUX?.reducedMotion) {
        await document.startViewTransition(swap).finished;
      } else swap();

      if (!soft) volatileKeys.forEach((key) => { try { delete window[key]; } catch (_) { window[key] = undefined; } });
      await runModuleScripts(document.querySelector('.module'), url);
      window.initializeDashboardPage?.();

      nav?.querySelectorAll('a[href*="page="]').forEach((link) => {
        const active = new URL(link.href, location.href).searchParams.get('page') === url.searchParams.get('page');
        link.classList.toggle('active', active);
        if (active) link.closest('details')?.setAttribute('open', '');
      });
      syncNavBadges(parsed);
      const navBody = nav?.querySelector('nav');
      if (navBody) navBody.scrollTop = navScroll;
      document.body.classList.remove('nav-open');

      if (replace) history.replaceState({ dashboard: true }, '', url);
      else history.pushState({ dashboard: true }, '', url);

      if (keepScroll) window.scrollTo({ top: pageScroll, behavior: 'instant' });
      else window.scrollTo({ top: 0, behavior: 'instant' });
      window.WaizUX?.progress.done();
      window.dashboardEnsureBell?.();
      window.dashboardNotifyPoll?.();
    } catch (error) {
      if (error.name === 'AbortError') {
        window.WaizUX?.progress.done();
        if (timedOut) window.WaizUX?.toast({
          type: 'warn', title: 'Dashboard took too long to respond',
          message: 'The current page is still available. Try again in a moment.', duration: 8000,
        });
        return;
      }
      window.WaizUX?.progress.fail();
      /* A failed soft refresh must not destroy what the admin is looking at —
         the action already succeeded server-side; only the re-render failed. */
      if (soft && window.WaizUX) {
        window.WaizUX.toast({ type: 'warn', title: 'Could not refresh the view', message: 'Your change was saved. Reload if the list looks out of date.', duration: 7000, action: { label: 'Reload now', run: () => location.reload() } });
        return;
      }
      // Do not hard-reload here. A server error or a bad response used to
      // reload the same route over and over, presenting as infinite loading.
      window.WaizUX?.toast({
        type: 'error', title: 'Could not open that dashboard page',
        message: 'Your current page was kept open. Please try the link again.', duration: 9000,
      });
    } finally {
      window.clearTimeout(timeout);
      document.body.classList.remove('dashboard-loading');

    }
  }

  document.addEventListener('click', (event) => {
    const link = event.target.closest('a');
    if (!isDashboardLink(link, event)) return;
    event.preventDefault();
    navigate(link.href);
  });
  window.addEventListener('popstate', () => navigate(location.href, { replace: true }));
  window.dashboardNavigate = navigate;
  window.dashboardRefreshBadges = refreshNavBadges;
})();

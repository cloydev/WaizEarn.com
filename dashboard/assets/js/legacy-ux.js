/* ==========================================================================
   Waiz legacy console — UX adapter
   --------------------------------------------------------------------------
   dashboard/legacy.php is the original 17k-line console. It is no longer an
   admin surface — every admin page view now redirects into the modular
   dashboard (see dashboard/legacy-redirect.php) — but the AGENT portal
   (agent.php) still renders it exclusively, so this adapter brings that panel
   up to the same standard as the modular dashboard without rewriting it:

     1. Menu clicks stop reloading the whole site. Every menu's markup is
        already in the page behind display:none, so switching is a local
        toggle — the reload was never needed.
     2. window.alert becomes a toast. alert() has no return value, so this is
        a transparent swap and it covers ~96 call sites at once.
     3. The payout queue (approve / decline) gets the full treatment: a
        confirm dialog with the request facts, an on-screen "Approving…"
        state, and a result toast.
     4. Every admin POST drives the shared progress bar.

   Loaded in <head>; it waits for `waiz-legacy-ready` before touching the
   console's own globals.
   ========================================================================== */
(() => {
  'use strict';
  if (window.__waizLegacyUx) return;
  window.__waizLegacyUx = true;

  const ready = (fn) => (window.WaizLegacy ? fn() : document.addEventListener('waiz-legacy-ready', fn, { once: true }));

  /* ---------- 1. alert() -> toast ---------------------------------------
     Kept synchronous and side-effect free, exactly like the native call. */
  const nativeAlert = window.alert.bind(window);
  window.alert = (message) => {
    const text = String(message ?? '');
    if (!window.WaizUX) return nativeAlert(text);
    /* Failure wording gets the error tone; everything else reads as a result. */
    const bad = /fail|error|invalid|cannot|could not|not allowed|denied|wrong|missing|required|already/i.test(text);
    /* One lifetime for every notice in the product: the console's own alerts
       used to vanish in 4.5s while the modular dashboard held its results for
       ten, so the same action read differently depending on which surface the
       admin was standing on. */
    window.WaizUX.toast({
      type: bad ? 'error' : 'success',
      title: bad ? 'That did not go through' : 'Done',
      message: text,
      duration: window.WaizUX.noticeMs || 10000,
    });
  };

  /* ---------- 2. progress bar on every admin POST ------------------------ */
  const nativeFetch = window.fetch.bind(window);
  window.fetch = (...args) => {
    const body = args[1]?.body;
    const isAdminPost = args[1]?.method === 'POST' || (body && typeof body === 'object');
    if (!isAdminPost || !window.WaizUX) return nativeFetch(...args);
    window.WaizUX.progress.start();
    return nativeFetch(...args).finally(() => window.WaizUX.progress.done());
  };

  /* ---------- 0. adopt the console's palette ----------------------------
     The kernel themes itself from --accent / --accent-2. The legacy console
     names its blues --accent-primary / --accent-secondary, so map them across
     and the dialogs and toasts match the console instead of the new shell. */
  const adoptPalette = () => {
    const style = getComputedStyle(document.documentElement);
    const primary = style.getPropertyValue('--accent-primary').trim();
    const secondary = style.getPropertyValue('--accent-secondary').trim();
    if (primary && !style.getPropertyValue('--accent').trim()) document.documentElement.style.setProperty('--accent', primary);
    if (secondary && !style.getPropertyValue('--accent-2').trim()) document.documentElement.style.setProperty('--accent-2', secondary);
  };

  ready(() => {
    adoptPalette();
    const legacy = window.WaizLegacy;

    /* ---------- 3. menu switching without a page load -------------------- */
    const sections = () => [...document.querySelectorAll('.admin-section')];
    const navItems = () => [...document.querySelectorAll('.nav-item[data-menu]')];

    function showMenu(menu, { push = true } = {}) {
      const owned = sections().filter((section) => section.dataset.sectionMenu === menu);
      if (!owned.length) return false;

      sections().forEach((section) => {
        const mine = section.dataset.sectionMenu === menu;
        section.style.display = mine ? '' : 'none';
        if (mine) { section.classList.remove('ux-enter'); void section.offsetWidth; section.classList.add('ux-enter'); }
      });
      navItems().forEach((item) => item.classList.toggle('active', item.dataset.menu === menu));

      const label = menu.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
      const crumb = document.getElementById('dashMobileSection');
      if (crumb) crumb.textContent = label;
      document.title = `${label} · ${document.title.split('·').pop().trim()}`;

      legacy.setMenu(menu);
      try { legacy.loadData(); } catch (error) { window.WaizUX?.fail(error, 'That section could not load'); }

      const url = new URL(location.href);
      url.searchParams.set('menu', menu);
      if (push) history.pushState({ waizLegacyMenu: menu }, '', url);
      window.scrollTo({ top: 0, behavior: 'instant' });
      document.body.classList.remove('nav-open');
      if (typeof window.closeMobileNav === 'function') window.closeMobileNav(true);
      return true;
    }

    /* Capture phase beats the console's own per-item click handler, which
       would otherwise assign window.location.href and reload everything. */
    document.addEventListener('click', (event) => {
      const item = event.target.closest?.('.nav-item[data-menu]');
      if (!item || event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
      /* Embed mode is an iframe of a single tool — leave its links alone. */
      if (document.body.classList.contains('embed-mode')) return;
      const menu = item.dataset.menu;
      if (!sections().some((section) => section.dataset.sectionMenu === menu)) return;
      event.preventDefault();
      event.stopPropagation();
      showMenu(menu);
    }, true);

    window.addEventListener('popstate', (event) => {
      const menu = event.state?.waizLegacyMenu || new URL(location.href).searchParams.get('menu') || 'dashboard';
      showMenu(menu, { push: false });
    });
    history.replaceState({ waizLegacyMenu: legacy.getMenu() }, '', location.href);

    /* ---------- 4. the Active/Inactive card jump ------------------------- */
    /* It reloaded the page purely to hand the filter over in the URL. With
       menus switching locally the select can just be set before the jump. */
    if (typeof window.openUsersWithFilter === 'function') {
      window.openUsersWithFilter = (filter) => {
        const select = document.getElementById('userFilter');
        if (!select || !showMenu('users', { push: true })) {
          location.href = `${legacy.endpoint}?menu=users&filter=${encodeURIComponent(filter)}`;
          return;
        }
        select.value = filter;
        select.dispatchEvent(new Event('change', { bubbles: true }));
      };
    }

    /* ---------- 5. payout queue: confirm -> "Approving…" -> result ------- */
    if (typeof window.updateRedeem === 'function' && typeof window.adminPost === 'function') {
      const reload = () => {
        try { window.loadRedeemRequests?.(); window.refreshDashboardStats?.(); } catch (_) { /* view refresh is best-effort */ }
      };
      /* Reads the facts straight off the queue card so the dialog shows the
         same numbers the admin is looking at. */
      const factsFor = (id) => {
        const card = document.querySelector(`[data-action="approve"][data-id="${CSS.escape(String(id))}"]`)?.closest('.manager-card, .redeem-card, article, tr');
        if (!card) return { facts: [], scope: null };
        const text = (selector) => card.querySelector(selector)?.textContent.trim() || '';
        const facts = [
          ['Request', `#${id}`],
          ['User', text('.manager-card-name') || text('b')],
          ['Details', text('.manager-card-sub') || ''],
        ].filter(([, value]) => value);
        return { facts, scope: card };
      };

      window.updateRedeem = function (id, status, rowKey = '') {
        const declining = status === 'declined';
        const { facts, scope } = factsFor(id);
        return window.WaizUX.run({
          trigger: document.querySelector(`[data-action="${declining ? 'decline' : 'approve'}"][data-id="${CSS.escape(String(id))}"]`),
          scope,
          label: declining ? 'Refunding' : 'Approving',
          done: declining ? 'Declined and refunded' : 'Payout approved',
          fail: declining ? 'Could not decline the request' : 'Could not approve the payout',
          confirm: declining ? {
            tone: 'danger', icon: 'trash', kicker: 'DECLINE + REFUND',
            title: 'Decline and refund this request?',
            message: 'The held points go back to the user, and your note is stored with the request.',
            confirmText: 'Decline and refund',
            facts,
            field: { type: 'textarea', label: 'Reason sent to the user', placeholder: 'Why this payout was declined', maxlength: 500, hint: 'Optional — leave blank to refund without a note.' },
          } : {
            tone: 'success', icon: 'cash', kicker: 'RELEASE PAYOUT',
            title: rowKey.startsWith('paldearn:') ? 'Approve this withdrawal?' : 'Confirm this payout was sent?',
            message: rowKey.startsWith('paldearn:') ? 'Approve now, or include the transfer reference if payment has already been sent.' : 'Approving closes the request. Mark it approved only after the money has actually left your account.',
            confirmText: rowKey.startsWith('paldearn:') ? 'Approve withdrawal' : 'Yes, money was sent',
            facts,
            note: 'Approved payouts cannot be reversed from the dashboard.',
            field: rowKey.startsWith('paldearn:') ? { type:'text',label:'Transfer reference (optional)',placeholder:'Reference from your payment app',required:false,minlength:4,maxlength:120,hint:'Leave empty to approve a Blue withdrawal now; add the reference after payment.' } : undefined,
          },
          task: async ({ value }) => {
            const result = await window.adminPost({ admin_action: 'update_redeem', tx_id: id, row_key: rowKey, status, comment: declining ? value || '' : '', payment_ref: !declining && rowKey.startsWith('paldearn:') ? value || '' : '' });
            if (!result.success) throw new Error(result.message || result.msg || 'The request could not be updated.');
            return result;
          },
          after: () => { window.closeModal?.('redeemReviewModal'); reload(); },
        });
      };
    }

    /* ---------- 6. logout confirmations ---------------------------------- */
    document.querySelectorAll('a[href="?logout=1"]').forEach((link) => {
      link.removeAttribute('onclick');
      link.addEventListener('click', async (event) => {
        event.preventDefault();
        const ok = await window.WaizUX.confirm({
          tone: 'warn', icon: 'alert', kicker: 'END SESSION',
          title: 'Log out of the dashboard?',
          message: 'You will need your PIN to get back in.',
          confirmText: 'Log out',
        });
        if (ok) location.href = link.getAttribute('href');
      });
    });
  });
})();

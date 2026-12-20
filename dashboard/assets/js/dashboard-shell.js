/* ==========================================================================
   Waiz Dashboard — Graphite Mint shell (2026-11-05)
   The section launcher, the two account menus and the Ctrl/⌘ K shortcut.
   Presentation only: every link the launcher shows is an existing route that
   index.php rendered; dashboard-nav.js still performs every navigation.
   ========================================================================== */
(() => {
  'use strict';
  const dialog = document.getElementById('dashLauncher');
  const filter = document.getElementById('dashLauncherFilter');
  const isMac = /Mac|iPhone|iPad|iPod/.test(navigator.platform || navigator.userAgent || '');
  const finePointer = window.matchMedia?.('(pointer: fine)').matches;
  let opener = null;
  let tab = 'all';

  const tabs = () => [...(dialog?.querySelectorAll('[data-launcher-tab]') || [])];
  const groups = () => [...(dialog?.querySelectorAll('[data-launcher-group]') || [])];

  /* Groups shown for the selected tab; a search always looks through every group. */
  function paint() {
    if (!dialog) return;
    const query = (filter?.value || '').trim().toLowerCase();
    const scope = query ? 'all' : tab;
    let shown = 0;
    groups().forEach((group) => {
      const inScope = scope === 'all' || group.dataset.launcherGroup === scope;
      let matches = 0;
      group.querySelectorAll('.gm-l-list a').forEach((link) => {
        const hit = !query || link.textContent.toLowerCase().includes(query);
        link.hidden = !hit;
        if (hit) matches += 1;
      });
      group.hidden = !inScope || matches === 0;
      if (!group.hidden) shown += matches;
    });
    tabs().forEach((button) => {
      const on = button.dataset.launcherTab === scope;
      button.setAttribute('aria-selected', on ? 'true' : 'false');
      button.tabIndex = on ? 0 : -1;
    });
    const empty = dialog.querySelector('.gm-l-empty');
    if (empty) empty.hidden = shown > 0;
  }

  function selectTab(next) {
    tab = tabs().some((button) => button.dataset.launcherTab === next) ? next : 'all';
    if (filter) filter.value = '';
    paint();
    dialog?.querySelector('.gm-l-body')?.scrollTo(0, 0);
  }

  function closeMenus(except) {
    document.querySelectorAll('details.gm-acct[open], details.gm-account[open]').forEach((menu) => {
      if (menu !== except) menu.open = false;
    });
  }

  /* Browsers without <dialog> (iPhone Safari before iOS 15.4, older Android browsers) used to get nothing at all here
     (2026-11-27, owner: "our submodules are not working in web browser in mobile"): the launcher now opens as a full
     page there (shell-nav.css .gm-nodialog), and the sections are on screen anyway (rail, strip and app bar). */
  const nativeDialog = !!dialog && typeof dialog.showModal === 'function';
  if (dialog && !nativeDialog) dialog.classList.add('gm-nodialog');
  const isOpen = () => !!dialog && (nativeDialog ? dialog.open : dialog.hasAttribute('open'));

  function openLauncher(group, from) {
    if (!dialog) return;
    opener = from || document.activeElement;
    closeMenus();
    selectTab(group || 'all');
    if (!isOpen()) {
      if (nativeDialog) dialog.showModal();
      else { dialog.setAttribute('open', ''); document.body.classList.remove('nav-open'); }
    }
    /* Typing straight away suits a keyboard and mouse; on touch, no keyboard pops up until a field is chosen. */
    if (finePointer && filter) filter.focus({ preventScroll: true });
    else dialog.querySelector('[data-launcher-tab][aria-selected="true"]')?.focus({ preventScroll: true });
  }

  function closeLauncher() {
    if (!isOpen()) return;
    if (nativeDialog) dialog.close();
    else { dialog.removeAttribute('open'); dialog.dispatchEvent(new Event('close')); }
  }

  if (dialog) {
    dialog.addEventListener('close', () => {
      if (opener instanceof HTMLElement && document.contains(opener) && opener.offsetParent !== null) opener.focus({ preventScroll: true });
      opener = null;
    });
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) { closeLauncher(); return; }        // the backdrop
      const tabButton = event.target.closest('[data-launcher-tab]');
      if (tabButton) { selectTab(tabButton.dataset.launcherTab); return; }
      if (event.target.closest('[data-launcher-close]')) { closeLauncher(); return; }
      const link = event.target.closest('a[href]');
      /* A plain click closes the launcher; dashboard-nav.js then opens the section in place. */
      if (link && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) closeLauncher();
    });
    dialog.querySelector('[role="tablist"]')?.addEventListener('keydown', (event) => {
      const list = tabs();
      const at = list.indexOf(document.activeElement);
      if (at < 0) return;
      let next = -1;
      if (event.key === 'ArrowRight') next = (at + 1) % list.length;
      else if (event.key === 'ArrowLeft') next = (at - 1 + list.length) % list.length;
      else if (event.key === 'Home') next = 0;
      else if (event.key === 'End') next = list.length - 1;
      if (next < 0) return;
      event.preventDefault();
      selectTab(list[next].dataset.launcherTab);
      list[next].focus();
    });
    filter?.addEventListener('input', paint);
    filter?.addEventListener('keydown', (event) => {
      const first = dialog.querySelector('.gm-l-group:not([hidden]) .gm-l-list a:not([hidden])');
      if (event.key === 'Enter' && first) { event.preventDefault(); first.click(); }
      else if (event.key === 'ArrowDown' && first) { event.preventDefault(); first.focus(); }
    });
  }

  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-launcher-open]');
    if (trigger && !dialog?.contains(trigger)) { openLauncher(trigger.dataset.launcherOpen, trigger); return; }
    const menu = event.target.closest('details.gm-acct, details.gm-account');
    closeMenus(menu);
  });

  document.addEventListener('keydown', (event) => {
    if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && (event.key || '').toLowerCase() === 'k') {
      /* A page dialog that is open keeps the keyboard. */
      if (document.querySelector('.dash-modal.open, .ux-dialog')) return;
      event.preventDefault();
      if (isOpen()) filter?.focus();
      else openLauncher('all', document.activeElement);
      return;
    }
    if (event.key === 'Escape' && !nativeDialog && isOpen()) { closeLauncher(); return; }
    if (event.key === 'Escape') {
      const menu = document.querySelector('details.gm-acct[open], details.gm-account[open]');
      if (menu) { menu.open = false; menu.querySelector('summary')?.focus(); }
    }
  });

  /* Pane tabs inside a page, panel or dialog (presentation only). A [data-gp-tabs] list holds buttons with
     data-gp-tab; inside the nearest [data-gp-scope], the [data-gp-pane] with the same name shows and the rest
     hide. Pages are swapped in place, so one delegated listener serves every page. */
  function selectPane(button, focus) {
    const list = button.closest('[data-gp-tabs]');
    const scope = list?.closest('[data-gp-scope]');
    if (!scope) return;
    list.querySelectorAll('[data-gp-tab]').forEach((item) => {
      const on = item === button;
      item.setAttribute('aria-selected', on ? 'true' : 'false');
      item.tabIndex = on ? 0 : -1;
    });
    scope.querySelectorAll('[data-gp-pane]').forEach((pane) => {
      if (pane.closest('[data-gp-scope]') === scope) pane.hidden = pane.dataset.gpPane !== button.dataset.gpTab;
    });
    if (focus) button.focus();
    scope.dispatchEvent(new CustomEvent('gp:pane', { bubbles: true, detail: { pane: button.dataset.gpTab } }));
  }
  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-gp-tabs] [data-gp-tab]');
    if (button) selectPane(button, false);
  });
  document.addEventListener('keydown', (event) => {
    const button = event.target.closest?.('[data-gp-tabs] [data-gp-tab]');
    if (!button) return;
    const list = [...button.closest('[data-gp-tabs]').querySelectorAll('[data-gp-tab]')].filter((item) => !item.hidden);
    const at = list.indexOf(button);
    let next = -1;
    if (event.key === 'ArrowRight') next = (at + 1) % list.length;
    else if (event.key === 'ArrowLeft') next = (at - 1 + list.length) % list.length;
    else if (event.key === 'Home') next = 0;
    else if (event.key === 'End') next = list.length - 1;
    if (next < 0) return;
    event.preventDefault();
    selectPane(list[next], true);
  });

  /* The header is part of each page and is replaced on navigation, so the shortcut label is re-applied. */
  const paintShortcut = () => document.querySelectorAll('[data-gm-kbd]').forEach((kbd) => {
    kbd.textContent = isMac ? '⌘ K' : 'Ctrl K';
  });
  paintShortcut();
  /* Phones (2026-11-27): the section you are on is brought into view in the sections strip (rendered again with every
     page), and in the sections column beside the rail. */
  const showCurrent = () => {
    const strip = document.querySelector('.gm-strip');
    const on = strip?.querySelector('a.active');
    if (strip && on && strip.scrollWidth > strip.clientWidth) {
      const s = strip.getBoundingClientRect(), a = on.getBoundingClientRect();
      strip.scrollLeft += (a.left + a.width / 2) - (s.left + s.width / 2);
    }
    const body = document.querySelector('[data-dashboard-group]')?.dataset.dashboardGroup;
    const box = document.querySelector('.gm-secs[data-sec-group="' + (body || '') + '"]');
    const col = box?.querySelector('a.active');
    if (box && col && box.clientHeight > 0) {
      const b = box.getBoundingClientRect(), r = col.getBoundingClientRect();
      if (r.top < b.top || r.bottom > b.bottom) box.scrollTop += (r.top + r.height / 2) - (b.top + b.height / 2);
    }
  };
  showCurrent();
  const shell = document.querySelector('.dash-shell');
  if (shell && 'MutationObserver' in window) new MutationObserver(() => { paintShortcut(); requestAnimationFrame(showCurrent); }).observe(shell, { childList: true });
})();

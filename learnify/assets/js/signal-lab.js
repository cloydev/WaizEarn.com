/* Learnify · Signal Lab home (2026-11-11)
 *
 * Presentation glue for the new home. It never starts, claims or spends
 * anything: every button keeps its data-sheet target and the existing router
 * in app.js opens it. This file only
 *   - switches the Quiz / Exam / 1v1 card (no session starts from a tab),
 *   - paints the BrainPass cell, the Daily Mission, Weekly Exam and Weekly Task
 *     rows from reads the app already makes (the boot read-ahead, nl:snapshot,
 *     nl:weekly), refreshing them at most once a minute on the way back home,
 *   - keeps panels below the header and ledger (--sl-top),
 *   - shows which rail tool is open, mirrors the More dots,
 *   - keeps the optional 3D home object anchored on the activity art.
 */
(() => {
  'use strict';
  const root = document.querySelector('.sl-app');
  if (!root) return;
  const BOOT = window.NL_BOOT || {};
  const T = BOOT.t || {};
  const t = (k, f) => T[k] || f;
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const num = (v) => Number(v || 0).toLocaleString();
  const legacy = (a) => (window.nlLegacy ? window.nlLegacy(a) : Promise.reject(new Error('no runtime')));
  const ready = window.nlBootReady && typeof window.nlBootReady.then === 'function' ? window.nlBootReady : Promise.resolve();

  /* ── Panels open below the ledger, which stays visible above the scrim ── */
  const ledger = $('.sl-ledger');
  function placeTop() {
    if (!ledger) return;
    const b = ledger.getBoundingClientRect().bottom;
    document.documentElement.style.setProperty('--sl-top', Math.max(12, Math.round(b + 8)) + 'px');
  }
  placeTop();
  addEventListener('resize', () => requestAnimationFrame(placeTop));
  document.addEventListener('sheet:open', placeTop, true);
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(placeTop, () => {});

  /* The scrim is a real overlay now. A tap on it used to reach nothing (it had
     no size), so keep that: swallow it instead of letting the router's
     "tap scrim = close everything" drop a half-filled form or a stacked flow. */
  const scrim = $('#scrim');
  if (scrim) scrim.addEventListener('click', (e) => { e.stopPropagation(); e.preventDefault(); });

  /* ── Quiz / Exam / 1v1 ── */
  const seg = $('.sl-seg');
  const tabs = $$('[data-sl-tab]', seg || document);
  function select(mode, focus) {
    tabs.forEach((b) => {
      const on = b.dataset.slTab === mode;
      b.setAttribute('aria-selected', on ? 'true' : 'false');
      b.tabIndex = on ? 0 : -1;
      const panel = document.getElementById(b.getAttribute('aria-controls'));
      if (panel) {
        if (on && panel.hidden) { panel.hidden = false; panel.classList.remove('is-in'); void panel.offsetWidth; panel.classList.add('is-in'); }
        else if (!on) panel.hidden = true;
      }
      if (on && focus) b.focus();
    });
    if (seg) seg.dataset.on = mode;
    anchorHero();
  }
  tabs.forEach((b, i) => {
    b.addEventListener('click', () => select(b.dataset.slTab, false));
    b.addEventListener('keydown', (e) => {
      let j = -1;
      if (e.key === 'ArrowRight') j = (i + 1) % tabs.length;
      else if (e.key === 'ArrowLeft') j = (i - 1 + tabs.length) % tabs.length;
      else if (e.key === 'Home') j = 0;
      else if (e.key === 'End') j = tabs.length - 1;
      if (j < 0) return;
      e.preventDefault();
      select(tabs[j].dataset.slTab, true);
    });
  });

  /* ── Optional 3D home object: screens.js places it above the .earn anchor and
     re-places it on resize; keep the anchor at the bottom of the visible art. ── */
  const hero3d = document.getElementById('waizHero3D');
  const earn = $('.sl-stage .earn');
  let anchoring = false;
  function anchorHero() {
    if (!hero3d || !earn) return;
    const art = $('.sl-hero:not([hidden]) .sl-hero-art');
    if (!art) return;
    const top = Math.round(art.offsetTop + art.offsetHeight + (art.offsetParent ? art.offsetParent.offsetTop : 0)) + 'px';
    if (earn.style.top === top) return;
    earn.style.top = top;
    anchoring = true;
    dispatchEvent(new Event('resize'));
    anchoring = false;
  }
  if (hero3d) {
    addEventListener('resize', () => { if (!anchoring) requestAnimationFrame(anchorHero); });
    addEventListener('load', anchorHero, { once: true });
    ready.then(() => requestAnimationFrame(anchorHero));
  }

  /* ── Rankings: This week / Last week over the same board. Last week is the
     board's own final-results panel (opened) and its Hall of Fame. ── */
  const rk = document.getElementById('sheetRanking');
  const rkSeg = rk && $('.sl-seg-2', rk);
  if (rk && rkSeg) {
    let mode = 'this';
    const board = $('[data-lr-weekly]', rk);
    const apply = () => {
      rk.classList.toggle('sl-thisweek', mode === 'this');
      rk.classList.toggle('sl-lastweek', mode === 'last');
      rkSeg.dataset.on = mode;
      $$('[data-sl-week]', rkSeg).forEach((b) => b.setAttribute('aria-pressed', b.dataset.slWeek === mode ? 'true' : 'false'));
      if (mode === 'last' && board) {
        const tg = $('[data-lr-winners-toggle]', board), panel = $('[data-lr-winners-panel]', board);
        if (panel) panel.hidden = false;
        if (tg) tg.setAttribute('aria-expanded', 'true');
      }
    };
    rkSeg.addEventListener('click', (e) => {
      const b = e.target.closest('[data-sl-week]');
      if (!b || b.dataset.slWeek === mode) return;
      mode = b.dataset.slWeek;
      apply();
      const body = $('.sheet-body', rk); if (body) body.scrollTop = 0;
    });
    // The board re-renders on every load; keep the chosen view.
    if (board && 'MutationObserver' in window) new MutationObserver(apply).observe(board, { childList: true });
    rk.addEventListener('sheet:open', () => { mode = 'this'; apply(); });
    apply();
  }

  /* ── The player's name: Telegram's first name when Telegram gives one, else the app username ── */
  try {
    const tgu = window.Telegram && Telegram.WebApp && Telegram.WebApp.initDataUnsafe && Telegram.WebApp.initDataUnsafe.user;
    const full = tgu ? [tgu.first_name, tgu.last_name].filter(Boolean).join(' ').trim() : '';
    const nameEl = $('[data-sl-name]');
    if (BOOT.signed_in && nameEl && full) nameEl.textContent = full;
  } catch (_) {}

  /* ── BrainPass: the balance snapshot already carries it ── */
  const bpEl = $('[data-sl-bp]');
  document.addEventListener('nl:snapshot', (e) => {
    const b = e.detail && e.detail.brainpass;
    if (!bpEl || !b || b.ok === false) return;
    const cur = b.brainpass != null ? b.brainpass : b.current;
    if (cur == null || b.max == null) return;
    bpEl.textContent = num(cur) + ' / ' + num(b.max);
  });

  if (!BOOT.signed_in) {
    /* Guests: the Daily Mission sheet's own error card (the server's "log in"
       message and its real Retry) is dressed as the sign-in state. It is
       re-dressed whenever the loader rewrites it. */
    const dm = document.getElementById('sheetDaily');
    const dmBody = dm && $('.sheet-body', dm);
    if (dmBody && 'MutationObserver' in window) {
      const dress = () => {
        const card = $('.nl-load-error', dmBody);
        if (!card || $('.sl-signin-art', card)) return;
        card.classList.add('sl-signin');
        const art = new Image(768, 576);
        art.className = 'sl-signin-art'; art.alt = ''; art.decoding = 'async';
        art.src = 'images/learnify-signin-hero.webp';
        card.prepend(art);
        const msg = $('span', card);
        if (msg) msg.insertAdjacentHTML('afterend', '<small>Your missions appear after you sign in from Telegram.</small>');
        card.insertAdjacentHTML('beforeend', '<button type="button" class="sl-signin-close" data-sheet-close>' + t('ui.close', 'Close') + '</button>');
      };
      new MutationObserver(dress).observe(dmBody, { childList: true, subtree: true });
      dress();
    }
    // Guests keep the rows' server text; nothing below reads for them.
  }

  /* ── Daily Mission row ── */
  const dmEl = $('[data-sl-dm]');
  function paintDaily(d) {
    if (!dmEl || !d || d.ok === false) return;
    const stars = Number(d.stars || 0), max = Number(d.max_stars || 0);
    const pct = Math.max(0, Math.min(100, Math.round(Number(d.percent != null ? d.percent : (max ? stars / max * 100 : 0)))));
    dmEl.textContent = (max ? num(stars) + ' / ' + num(max) + ' ★ · ' : '') + pct + '%';
    dmEl.classList.toggle('is-live', pct >= 100);
  }

  /* ── Weekly Task (dock) ── */
  const wkEl = $('[data-sl-wk]'), wkBar = $('[data-sl-wk-bar]'), wkBtn = $('.sl-weekly');
  function paintWeekly(s) {
    if (!wkEl || !s || s.ok === false) return;
    const tasks = s.tasks || [], done = tasks.filter((x) => x.done).length;
    const claim = !!(s.all_done && !s.claimed && !s.season_locked);
    let txt = tasks.length ? num(done) + ' / ' + num(tasks.length) : '–';
    if (s.season_locked) txt = 'Locked';
    else if (s.claimed) txt = 'Done ✓';
    else if (claim) txt = 'Claim';
    wkEl.textContent = txt;
    if (wkBtn) wkBtn.classList.toggle('is-claim', claim);
    if (wkBar) wkBar.style.setProperty('--sl-p', (tasks.length ? Math.round(done / tasks.length * 100) : 0) + '%');
    // The week's Waiz Cash reward floats over the button until it is claimed.
    const wkRw = $('[data-sl-wk-rw]');
    if (wkRw) {
      const rw = Number(s.reward_wc || 0);
      const show = rw > 0 && !s.claimed && !s.season_locked && tasks.length > 0;
      wkRw.hidden = !show;
      if (show) $('b', wkRw).textContent = rw.toLocaleString(undefined, { maximumFractionDigits: 2 });
    }
  }
  document.addEventListener('nl:weekly', (e) => paintWeekly(e.detail));

  /* ── Weekly Exam row + Exam card (same wording as Play & Earn) ── */
  const pin = document.getElementById('examPin');
  const exRow = $('[data-sl-exam-row]'), exLabel = $('[data-sl-exam-label]'), exSep = $('[data-sl-exam-sep]');
  function paintExam(e) {
    if (!e || e.ok === false) return;
    const joinOpen = !!(e.can_join && (e.can_join[1] || e.can_join[2]));
    const live = !!(e.can_take || e.active_batch);
    const label = live ? t('pe.examlive', 'Live now') : e.pending_batch ? t('pe.examjoined', 'Joined') : e.completed_batch ? t('pe.examdone', 'Done ✓')
      : joinOpen ? t('pe.examjoin', 'Join open') : e.active ? t('pe.examtoday', 'Today') : t('pe.examwed', 'Wednesday');
    if (exRow) { exRow.textContent = label; exRow.classList.toggle('is-live', live || joinOpen); }
    if (exLabel) { exLabel.textContent = label; exLabel.hidden = false; exLabel.classList.toggle('is-live', live || joinOpen); }
    if (exSep) exSep.hidden = false;
  }

  /* One read of each after boot (Daily Mission and the Weekly Task come from the
     boot read-ahead, so these cost no extra request), then at most once a
     minute when the player comes back to the home screen. */
  let lastAt = 0, examAt = 0;
  function readAll(force) {
    if (!BOOT.signed_in) return;
    const now = Date.now();
    if (!force && now - lastAt < 60000) return;
    lastAt = now;
    legacy('get_daily_mission_state').then(paintDaily, () => {});
    if (!$('[data-wk-tag]')) legacy('season_task_state').then(paintWeekly, () => {});
    // The Wednesday pin reads exam_state itself; only ask when it is not showing.
    if ((!pin || pin.hidden) && (force || now - examAt > 300000)) { examAt = now; legacy('exam_state').then(paintExam, () => {}); }
  }
  if (BOOT.signed_in) ready.then(() => {
    readAll(true);
    // The weekly routine first reports ~2.5 s after load; paint the warm copy now.
    legacy('season_task_state').then(paintWeekly, () => {});
  });

  /* ── Back on the home screen: refresh rows, update the rail ── */
  const RAIL = $$('.sl-rail .ibtn[data-sheet]').map((b) => [b, document.getElementById(b.dataset.sheet)]).filter((p) => p[1]);
  function railState() {
    RAIL.forEach(([b, sh]) => {
      const on = sh.classList.contains('open') || sh.classList.contains('stacked');
      b.classList.toggle('is-on', on);
      if (on) b.setAttribute('aria-current', 'true'); else b.removeAttribute('aria-current');
    });
  }
  if (scrim && 'MutationObserver' in window) {
    let was = scrim.classList.contains('open');
    new MutationObserver(() => {
      const open = scrim.classList.contains('open');
      railState();
      if (was && !open) readAll(false);
      was = open;
    }).observe(scrim, { attributes: true, attributeFilter: ['class'] });
  }
  document.addEventListener('sheet:open', railState, true);

  /* ── More: one dot when something inside it wants attention (Bonus has the bell) ── */
  const moreDot = $('[data-sl-more-dot]');
  const moreDots = $$('#sheetMore .ibtn-dot[data-dot]').filter((d) => d.dataset.dot !== 'bonus');
  if (moreDot && moreDots.length && 'MutationObserver' in window) {
    const sync = () => { moreDot.hidden = !moreDots.some((d) => !d.hidden); };
    const mo = new MutationObserver(sync);
    moreDots.forEach((d) => mo.observe(d, { attributes: true, attributeFilter: ['hidden'] }));
    sync();
  }
})();

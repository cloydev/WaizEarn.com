/* Hearnify · Resonance Hall home (2026-11-11)
 *
 * Presentation glue only. Playback, rewards, Pulse and every sheet keep their
 * own code in app.js / pulse.js:
 *   - the shelf's Play/Pause shows the real player state (#hxDeck is-playing /
 *     is-ready, the <audio> events) and presses the player's own #playButton,
 *     so togglePlayback() runs exactly once, with its claim gate and checks;
 *     with no song loaded, or a minute waiting to be claimed, it opens the
 *     player page instead, as the listening deck always did;
 *   - the Daily mission and Weekly Task rows read the same daily-progress and
 *     tasks answers their sheets use (the boot read-ahead serves the first
 *     read), refreshed at most every 30 s when a sheet closes;
 *   - More shows one dot when a screen that lives inside it wants attention.
 */
(() => {
  'use strict';
  const H = window.HearnifyApp;
  const $ = (s, r = document) => r.querySelector(s);
  if (!H || !$('.rh-home')) return;
  const num = (v) => (H.formatNumber ? H.formatNumber(v) : Number(v || 0).toLocaleString());

  /* ── Shelf: Play / Pause ── */
  const deck = $('#hxDeck'), play = $('#rhPlay'), audio = $('#audio'), label = play && $('[data-rh-play-label]', play);
  function paintPlay() {
    if (!play || !deck) return;
    const ready = deck.classList.contains('is-ready');
    const playing = !ready && Boolean(audio && !audio.paused && !audio.ended);
    play.classList.toggle('is-playing', playing);
    play.classList.toggle('is-ready', ready);
    const text = ready ? (H.t ? H.t('claim', 'Claim') : 'Claim') : playing ? 'Pause' : 'Play';
    if (label) label.textContent = text;
    play.setAttribute('aria-label', ready ? 'Claim your listening reward on the player' : playing ? 'Pause' : 'Play');
  }
  if (play) {
    play.addEventListener('click', () => {
      const ready = deck && deck.classList.contains('is-ready');
      if (ready || !audio || !audio.getAttribute('src')) { H.navigate('player'); return; }
      const real = document.getElementById('playButton');
      if (real) real.click();
    });
    if (deck && 'MutationObserver' in window) new MutationObserver(paintPlay).observe(deck, { attributes: true, attributeFilter: ['class'] });
    if (audio) ['play', 'pause', 'ended', 'emptied'].forEach((ev) => audio.addEventListener(ev, paintPlay));
    paintPlay();
  }

  /* ── Daily mission + Weekly Task rows ── */
  const dmCount = $('[data-rh-daily]'), dmBar = $('[data-rh-daily-bar]'), wkCount = $('[data-rh-weekly]');
  function paintDaily(d) {
    if (!dmCount || !d || !Array.isArray(d.missions)) return;
    const base = d.missions.filter((m) => !m.bonus);
    const done = base.filter((m) => m.done || m.claimable).length;
    dmCount.textContent = num(done) + ' / ' + num(base.length);
    const pct = Math.max(0, Math.min(100, Number(d.percent != null ? d.percent : (base.length ? done / base.length * 100 : 0))));
    if (dmBar) dmBar.style.width = pct + '%';
  }
  function paintWeekly(d) {
    if (!wkCount) return;
    const season = d && d.season;
    if (!season) { wkCount.textContent = ''; return; }
    // The Weekly Task sheet's own rule: invites are a side task, the rest count.
    const core = (season.tasks || []).filter((x) => x.metric !== 'invites');
    const done = core.filter((x) => x.claimed || x.claimable).length;
    wkCount.textContent = '· ' + num(done) + ' / ' + num(core.length);
  }
  /* ── The listener's card: name, @username and ID from the bootstrap ── */
  const whoName = $('[data-rh-name]'), whoHandle = $('[data-rh-handle]'), whoId = $('[data-rh-id]');
  function paintWho() {
    const u = (H.data && H.data.user) || null;
    if (!u || !whoName) return;
    const handle = String(u.username || '').replace(/^@/, '');
    const real = [u.first_name, u.last_name].filter(Boolean).join(' ').trim();
    const shown = String(u.display_name || '').trim();
    // The real name first; a display name that is only the @handle would repeat the line below it.
    whoName.textContent = real || (shown && shown.replace(/^@/, '') !== handle ? shown : '') || handle || 'Listener';
    if (whoHandle) whoHandle.textContent = handle ? '@' + handle : '';
    const id = String(u.telegram_id || u.id || '');
    if (whoId) whoId.textContent = id ? 'ID ' + id : '';
  }

  let lastAt = 0;
  function readRows(force) {
    paintWho();
    if (!force && Date.now() - lastAt < 30000) return;
    lastAt = Date.now();
    H.api('daily-progress').then(paintDaily).catch(() => {});
    H.api('tasks').then(paintWeekly).catch(() => {});
  }
  const content = $('#appContent');
  const whenReady = () => {
    if (content && content.classList.contains('is-hidden')) return false;
    readRows(true);
    return true;
  };
  if (!whenReady() && content && 'MutationObserver' in window) {
    const mo = new MutationObserver(() => { if (whenReady()) mo.disconnect(); });
    mo.observe(content, { attributes: true, attributeFilter: ['class'] });
  }
  const layer = $('#modalLayer');
  if (layer && 'MutationObserver' in window) {
    let open = layer.classList.contains('open');
    new MutationObserver(() => {
      const now = layer.classList.contains('open');
      if (open && !now) readRows(false);
      open = now;
    }).observe(layer, { attributes: true, attributeFilter: ['class'] });
  }

  /* ── More: one dot for the screens that live inside it ── */
  const moreDot = $('.rh-more-dot'), markers = Array.from(document.querySelectorAll('.rh-dotset [data-dot]'));
  if (moreDot && markers.length && 'MutationObserver' in window) {
    const sync = () => { moreDot.hidden = !markers.some((m) => !m.hidden); };
    const mo = new MutationObserver(sync);
    markers.forEach((m) => mo.observe(m, { attributes: true, attributeFilter: ['hidden'] }));
    sync();
  }

  /* ── One screen that never clips (2026-11-13) ──
     Phones differ more than media queries can see: Telegram's own viewport,
     larger system text (Android scales every font), a two-line song title,
     the payout strip or an ad banner arriving late. So the home is measured
     as it really is and compacted one step at a time (resonance-hall.css
     §12: .rh-f1 … .rh-f4) until nothing overflows. The stage never shrinks
     below what it holds; if even the last step cannot fit, the lock is
     released and the home scrolls — it is never cut off. */
  const body = document.body, home = $('.rh-home'), stage = $('.rh-stage'), ribbon = $('.rh-ribbon');
  const homeView = $('.view[data-view="home"]');
  const LEVELS = ['rh-f1', 'rh-f2', 'rh-f3', 'rh-f4'];
  const onHome = () => !body.classList.contains('subview') && !body.classList.contains('on-player');
  const spills = (el) => Boolean(el) && el.scrollHeight > el.clientHeight + 1;
  // The home view and the home flex inside the locked content area, so any overflow shows up in them.
  const overflowing = () => spills(home) || spills(homeView);
  let fitting = false;
  function fit() {
    if (fitting || !home || !onHome() || !home.getClientRects().length) return;
    fitting = true;
    try {
      body.classList.remove('rh-noribbon', ...LEVELS);
      body.classList.add('rh-locked');
      let level = 0;
      while (level < LEVELS.length && overflowing()) body.classList.add(LEVELS[level++]);
      // Still too tall (landscape, very large text): scroll the full-size home rather than hide or cut anything.
      if (overflowing()) { body.classList.remove('rh-locked', ...LEVELS); return; }
      // The ribbon only fills the stage's spare room; a sliver of it reads as a glitch.
      if (ribbon && ribbon.getBoundingClientRect().height < 72) body.classList.add('rh-noribbon');
    } finally { fitting = false; }
  }
  let frame = 0;
  const refit = () => { if (!frame) frame = requestAnimationFrame(() => { frame = 0; fit(); }); };
  if (home) {
    if ('ResizeObserver' in window) {
      const ro = new ResizeObserver(refit);
      [content, $('.rh-head'), $('.rh-ledger'), $('#hearnify-richads-banner'), ...home.children, ...(stage ? stage.children : [])]
        .filter((el) => el && el !== ribbon)
        .forEach((el) => ro.observe(el));
    }
    window.addEventListener('resize', refit);
    window.addEventListener('orientationchange', refit);
    try { window.Telegram?.WebApp?.onEvent?.('viewportChanged', refit); } catch (_) {}
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(refit).catch(() => {});
    // Back on the home from a sub-view or the player (the class changes fit() makes are ignored).
    let wasHome = onHome();
    if ('MutationObserver' in window) {
      new MutationObserver(() => { const now = onHome(); if (now && !wasHome) refit(); wasHome = now; })
        .observe(body, { attributes: true, attributeFilter: ['class'] });
    }
    fit();
  }
})();

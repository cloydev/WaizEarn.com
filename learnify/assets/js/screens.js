/* Learnify (new) — the screens added after the core runtime.
 *
 * Profile, Settings, Language, Daily Check-in, Daily Mission, Friends, Tricks
 * and the Welcome gift.
 *
 * This is a SEPARATE file from app.js on purpose. app.js already exports
 * everything a screen needs — nlLegacy, nlSheet, nlClaimWithAd, nlRefresh — so
 * adding screens here costs no edit to a file that is already working, and a
 * mistake in a screen can never take the sheet router down with it.
 *
 * Every write below posts to the OLD handler through nlLegacy(), because that
 * is where the rules live: who may claim, how often, and what an ad token is
 * worth. Re-implementing any of it here would be a second set of rules that
 * disagrees with the one actually enforced.
 */
(() => {
  'use strict';

  const legacy = window.nlLegacy;
  const sheet = window.nlSheet;
  const claimWithAd = window.nlClaimWithAd;
  const refresh = window.nlRefresh || (() => {});
  if (!legacy || !sheet) { window.nlScreens = 'core-missing'; return; }

  /* A verifiable marker that THIS file parsed and ran. Without it the only
     evidence is "nothing threw", and the exports a probe would reach for
     (nlSheet, nlLegacy, nlClaimWithAd) all belong to app.js — so a screens.js
     that failed to parse would look identical to one that worked. */
  window.nlScreens = 'ready';

  const BOOT = window.NL_BOOT || {};
  function showLearnifyRankResults(prizes) {
    window.WaizRankResults?.enqueue('learnify', (prizes || []).map(r => ({
      ...r, boardLabel: r.board === 'monthly' ? 'Weekly Invite Ranking' : 'Weekly Solo Ranking',
      hasReward: r.status !== 'unmet' && (Number(r.points) > 0 || Number(r.wc) > 0 || Number(r.xp) > 0),
      rewardHtml: [[r.points, 'Points'], [r.wc, 'Waiz Cash'], [r.xp, 'XP']]
        .filter(([amount]) => Number(amount) > 0)
        .map(([amount, label]) => `<div class="wrr-reward"><b>${Number(amount).toLocaleString()}</b><small>${label}</small></div>`).join('')
    })), id => legacy('rank_seen', {ids: JSON.stringify([id])}), refresh);
  }
  window.nlRankResults = showLearnifyRankResults;
  document.addEventListener('nl:snapshot', e => showLearnifyRankResults(e.detail?.rank_prizes));
  if (window.nlLastSnapshot) showLearnifyRankResults(window.nlLastSnapshot.rank_prizes);
  const legacyForm = window.nlLegacyForm;
  const TGW = window.Telegram && window.Telegram.WebApp ? window.Telegram.WebApp : null;
  const sfx = (name, rw) => { try { if (!window.WaizSFX) return; if (rw) window.WaizSFX.rewards(rw); else window.WaizSFX.play(name); } catch (_) {} };

  /** POST to this app's api.php and return the reply as-is (never throws on ok:false). */
  async function nlPost(action, data) {
    const body = new FormData();
    body.append('action', action);
    body.append('csrf', BOOT.csrf || '');
    Object.entries(data || {}).forEach(([k, v]) => body.append(k, v));
    try {
      const res = await fetch(BOOT.api || 'api.php', { method: 'POST', body, credentials: 'same-origin', cache: 'no-store' });
      return (await res.json().catch(() => null)) || { ok: false, msg: 'That did not work. Try again.' };
    } catch (_) {
      return { ok: false, msg: 'No connection. Try again.' };
    }
  }

  /* ── Telegram sign-in ─────────────────────────────────────────────────────
     A player opening the Mini App for the first time has no session. The old
     app signs them in from Telegram's initData via telegram_auth, and creates
     the account with telegram_register when that Telegram id has no Waiz row
     yet — exactly what autoCreateTelegramAccount() does there. Both handlers
     set the shared WAIZAPPSID session, so a reload lands on the player's OWN
     account: same points, same history, same everything.
     One attempt per tab, so a refusal can never become a reload loop. */
  /* 2026-10-19: a GUEST page is signed in by index.php before anything else
     loads (window.NL_AUTH — it reloads as the player), and a session that
     lapses mid-use is restored by the request layer in app.js. What is left
     here is the once-a-day profile sync for a signed-in player, which repairs a
     default or rotated Telegram photo. It waits until the app is open and idle
     — telegram_auth holds the session while it runs, and every boot request
     would queue behind it — and paints the photo in place instead of reloading
     the app under the player. */
  (async () => {
    if (!TGW || !TGW.initData || !legacyForm || !BOOT.signed_in) return;
    try {
      const last = Number(localStorage.getItem('nl_tg_profile_sync') || 0);
      if (Date.now() - last < 86400000) return;
      localStorage.setItem('nl_tg_profile_sync', String(Date.now()));
    } catch (_) { /* private storage: one harmless sync this load */ }
    await (window.nlBootReady || Promise.resolve());
    await new Promise((r) => setTimeout(r, 4000));
    const user = (TGW.initDataUnsafe && TGW.initDataUnsafe.user) || {};
    let authResult = null;
    try { authResult = await legacyForm('telegram_auth', { init_data: TGW.initData, tg_photo_url: user.photo_url || '' }); }
    catch (_) { return; }
    const photo = authResult && authResult.user && authResult.user.avatar;
    if (photo && photo !== 'default') {
      const src = window.nlMedia ? window.nlMedia(photo) : photo;
      document.querySelectorAll('.idbar-avatar,.pf-av').forEach((img) => { img.src = src; });
    }
  })();

  /* ── background music + sound effects ─────────────────────────────────────
     The track is the old app's: audio_state gives the operator's default and the
     player's own upload, and the preference (default / custom / muted) is stored
     on the account. The sound button mutes BOTH the music and the effects. It
     starts on the first tap (browsers refuse sound before a gesture), pauses
     when the app is hidden, and steps aside while any video is playing. */
  const bgm = document.getElementById('nlBgm');
  const soundBtn = document.getElementById('btnSound');
  const AU = { state: null, muted: false, videoPlaying: false };
  const SPEAKER_ON = '<svg viewBox="0 0 24 24"><path d="M11 5 6 9H3v6h3l5 4z"/><path d="M16 9a4 4 0 0 1 0 6"/><path d="M19 6a8 8 0 0 1 0 12"/></svg>';
  const SPEAKER_OFF = '<svg viewBox="0 0 24 24"><path d="M11 5 6 9H3v6h3l5 4z"/><path d="M22 9l-6 6M16 9l6 6"/></svg>';
  function auPaint() {
    if (!soundBtn) return;
    soundBtn.classList.toggle('is-muted', AU.muted);
    soundBtn.innerHTML = AU.muted ? SPEAKER_OFF : SPEAKER_ON;
    soundBtn.setAttribute('aria-pressed', AU.muted ? 'true' : 'false');
  }
  function auPlay() {
    if (!bgm || AU.muted || AU.videoPlaying || document.hidden || !bgm.src) return;
    bgm.volume = 0.32;
    bgm.play().catch(() => {});
  }
  (async () => {
    try { AU.muted = !!(window.WaizSFX && window.WaizSFX.isMuted()); } catch (_) {}
    try {
      const s = await legacy('audio_state');
      AU.state = s;
      if (s.pref === 'muted') AU.muted = true;
      const src = s.pref === 'custom' && s.custom_url ? s.custom_url : s.default_url;
      if (bgm && src) bgm.src = window.nlMedia ? window.nlMedia(src) : src;
    } catch (_) {}
    auPaint();
    const unlock = () => { auPlay(); document.removeEventListener('pointerdown', unlock, true); };
    document.addEventListener('pointerdown', unlock, true);
  })();
  if (soundBtn) {
    soundBtn.addEventListener('click', () => {
      AU.muted = !AU.muted;
      try { if (window.WaizSFX) window.WaizSFX.setMuted(AU.muted); } catch (_) {}
      if (AU.muted) { if (bgm) bgm.pause(); } else { auPlay(); sfx('tap'); }
      auPaint();
      if (BOOT.signed_in) {
        const pref = AU.muted ? 'muted' : ((AU.state && AU.state.pref === 'custom' && AU.state.custom_url) ? 'custom' : 'default');
        legacy('audio_set_pref', { pref }).catch(() => {});
      }
    });
  }
  document.addEventListener('visibilitychange', () => { if (document.hidden) { if (bgm) bgm.pause(); } else auPlay(); });
  document.addEventListener('play', (e) => {
    if (e.target && e.target.tagName === 'VIDEO') { AU.videoPlaying = true; if (bgm) bgm.pause(); }
  }, true);
  ['pause', 'ended'].forEach((ev) => document.addEventListener(ev, (e) => {
    if (e.target && e.target.tagName === 'VIDEO') { AU.videoPlaying = false; setTimeout(auPlay, 150); }
  }, true));

  /* Send-points state, filled by the friends list (send_cfg / my_points). */
  const FRS = { cfg: { enabled: false, min_amount: 0, max_amount: 0 }, points: 0, target: null };

  const T = (window.NL_BOOT && window.NL_BOOT.t) || {};
  /** Translate through the server's table, falling back to the English source. */
  const t = (key, fallback, ...vars) => {
    let s = T[key] || fallback || key;
    vars.forEach((v) => { s = s.replace('%s', v); });
    return s;
  };

  const $ = (s, r = document) => r.querySelector(s);
  const esc = (v) => { const d = document.createElement('div'); d.textContent = String(v == null ? '' : v); return d.innerHTML; };
  const num = (v) => Number(v || 0).toLocaleString();
  const ICON = 'images/icons/';
  // The point icon wherever an amount used to read "pts" (2026-11-12).
  const PT_ICON = '<img class="nl-pt" src="' + ICON + 'point.webp" alt="points" width="14" height="14">';
  const AVATAR_FALLBACK = 'images/learnify-logo-192.webp';

  const note = (el, msg, ok) => {
    if (!el) return;
    el.textContent = msg;
    el.className = 'form-note ' + (ok ? 'is-ok' : 'is-bad');
  };
  const avatar = (a) => (a && a !== 'default' ? a : AVATAR_FALLBACK);

  /* The core's RENDER map is private, so screens register through the same
     `sheet:open` hook it uses. Loading on first open keeps the home instant. */
  /* Sheets open drawn (2026-11-06). The first open renders the read-ahead
     answer; every later open shows the last answer at once and, when it is
     older than 30 s, refreshes it quietly — re-rendered only when the answer
     changed, with the scroll position kept, and never under a player who is
     typing in the sheet. A failure shows ONE card with a Retry button: it used
     to stack another card on every open (the two "Server error" cards). */
  function onLoad(id, action, render) {
    const el = document.getElementById(id);
    if (!el) return;
    let last = '', at = 0, busy = null;
    const body = () => el.querySelector('.sheet-body');
    const clearError = () => { const c = el.querySelector('.nl-load-error'); if (c) c.remove(); };
    const showError = (msg) => {
      const b = body();
      if (!b) return;
      let card = b.querySelector('.nl-load-error');
      if (!card) {
        card = document.createElement('div');
        card.className = 'card nl-load-error';
        card.setAttribute('role', 'alert');
        b.insertAdjacentElement('afterbegin', card);
      }
      card.innerHTML = '<span>' + esc(msg) + '</span><button type="button" class="btn btn-ghost">Retry</button>';
      card.querySelector('button').addEventListener('click', () => { clearError(); load(true); });
    };
    const typing = () => {
      const a = document.activeElement;
      if (a && el.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName)) return true;
      return [...el.querySelectorAll('textarea, input[type="text"], input:not([type])')].some((f) => f.value.trim() !== '');
    };
    function load(force) {
      if (busy) return busy;
      const first = el.dataset.loaded !== '1';
      busy = legacy(action).then((data) => {
        const sig = JSON.stringify(data);
        clearError();
        if (first || force || (sig !== last && !typing())) {
          const b = body(), top = b ? b.scrollTop : 0;
          render(el, data);
          if (b && !first) b.scrollTop = top;
        }
        last = sig; at = Date.now();
        el.dataset.loaded = '1';
      }).catch((err) => {
        // A quiet refresh that fails keeps the answer already on screen.
        if (first || force) showError(err && err.message ? err.message : 'That did not load. Try again.');
      }).finally(() => { busy = null; });
      return busy;
    }
    el.addEventListener('sheet:open', () => {
      if (el.dataset.loaded !== '1') { load(false); return; }
      if (Date.now() - at > 30000) load(false);
    });
  }
  /** Force a sheet to refetch the next time it opens. */
  const stale = (id) => { const el = document.getElementById(id); if (el) delete el.dataset.loaded; };

  /* ── daily check-in ───────────────────────────────────────────────────────
     get_daily_checkin_state answers {day, claimed_mask, can_claim,
     claimed_today}. claimed_mask is a BITMASK: bit (day-1) is set when that day
     has been collected — day 3 is `mask & 4`, not `mask >= 3`. */
  const CI = [
    { day: 1, points: 4,  exp: 20, spins: 0 },
    { day: 2, points: 6,  exp: 20, spins: 0 },
    { day: 3, points: 8,  exp: 20, spins: 1 },
    { day: 4, points: 10, exp: 20, spins: 0 },
    { day: 5, points: 12, exp: 20, spins: 2 },
    { day: 6, points: 14, exp: 20, spins: 0 },
    { day: 7, points: 20, exp: 20, spins: 3 },
  ];

  const TICK = '<svg class="ci-mark" viewBox="0 0 24 24" fill="none"><path d="M20 6L9 17l-5-5" stroke="#4ade80" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  const LOCK = '<svg class="ci-mark" viewBox="0 0 24 24" fill="none" stroke="#475569" stroke-width="2"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4" stroke-linecap="round"/></svg>';
  const BOLT = '<svg viewBox="0 0 24 24" fill="#60A5FA" width="12" height="12"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg>';
  const SPIN = '<svg viewBox="0 0 24 24" fill="none" stroke="#A855F7" stroke-width="2" width="12" height="12"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3" fill="rgba(168,85,247,.3)"/></svg>';

  function ciRender(el, d) {
    const day = Number(d.day || 1);
    const mask = Number(d.claimed_mask || 0);
    const claimedToday = !!d.claimed_today;
    const canClaim = !!d.can_claim;
    const streak = claimedToday ? day : day - 1;

    const sv = el.querySelector('[data-ci-streak]');
    if (sv) sv.textContent = String(Math.max(0, streak));
    const sub = el.querySelector('[data-ci-sub]');
    if (sub) {
      sub.textContent = claimedToday ? t('ci.tomorrow', 'Come back tomorrow')
        : canClaim ? t('ci.tap', "Tap today's card to claim")
        : t('ci.daily', 'Check in daily');
    }

    const grid = el.querySelector('[data-ci-grid]');
    if (!grid) return;
    grid.innerHTML = CI.map((r) => {
      const done = !!(mask & (1 << (r.day - 1)));
      const today = r.day === day && !claimedToday;
      const cls = done ? 'is-done' : today ? 'is-today' : 'is-locked';
      let chips = '<span class="ci-chip"><img src="' + ICON + 'point.webp" alt="">+' + r.points + '</span>' +
                  '<span class="ci-chip">' + BOLT + '+' + r.exp + '</span>';
      if (r.spins > 0) chips += '<span class="ci-chip">' + SPIN + '+' + r.spins + '</span>';
      return '<div class="ci-card ' + cls + '"' + (today && canClaim ? ' data-ci-claim="1" role="button" tabindex="0"' : '') + '>' +
        '<span class="ci-day">' + t('ci.day', 'Day') + ' ' + r.day + (r.day === 7 ? ' 🎁' : '') + '</span>' +
        '<span class="ci-rw">' + chips + '</span>' +
        (done ? TICK : today ? '<i class="ci-dot"></i>' : LOCK) +
      '</div>';
    }).join('');
  }
  onLoad('sheetCheckin', 'get_daily_checkin_state', ciRender);

  document.addEventListener('click', async (e) => {
    const card = e.target.closest('[data-ci-claim]');
    if (!card || card.dataset.busy) return;
    card.dataset.busy = '1';
    card.style.opacity = '.55';
    const el = document.getElementById('sheetCheckin');
    const msg = el && el.querySelector('[data-ci-msg]');
    try {
      /* Check-in is ad-gated server-side (claim_daily_checkin is in
         getSecurityProtectedActions), so it goes through the two-step flow
         rather than a bare call that would just answer "ads_required". */
      const r = await claimWithAd('claim_daily_checkin', {}, 'daily_checkin');
      note(msg, r.msg || 'Claimed.', true);
      ciRender(el, await legacy('get_daily_checkin_state'));
      stale('sheetDaily');                   // check-in feeds a mission task
      refresh();
    } catch (err) {
      note(msg, err.message, false);
    } finally {
      delete card.dataset.busy;
      card.style.opacity = '';
    }
  });

  /* ── daily mission ────────────────────────────────────────────────────────
     get_daily_mission_state -> {percent, stars, max_stars, rewards[{index(1-based),
     percent, points, exp, easy_tickets, waiz_cash, spins, label, claimed,
     available}], activities{key: {label, value, target, stars, done, sub, boost,
     ladder, next_rung}}, ad_cooldown_seconds}. A tier claim is ad-gated on
     `daily_mission_<index>`; "Watch ads" is monetag_daily_ad_watched. */
  const DM = { data: null, cool: 0, timer: 0 };
  const DM_SVG = {
    exp: '<svg viewBox="0 0 24 24" fill="#60A5FA"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg>',
    ads: '<svg viewBox="0 0 24 24" fill="#F472B6"><path d="M7 4v16l13-8z"/></svg>',
    go: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>',
    star: '<svg viewBox="0 0 24 24"><path d="m12 2 3 6.5 7 .8-5.2 4.8 1.4 7L12 17.7 5.8 21l1.4-7L2 9.3l7-.8z"/></svg>',
  };
  const DM_ICON = { checkin: 'dailymission.webp', quiz: 'quiz.webp', code: 'getcode.webp', invite: 'invite.webp' };
  const dmClock = (s) => { s = Math.max(0, Math.ceil(Number(s || 0))); return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'); };
  function dmRewardChips(r) {
    const bits = [];
    if (Number(r.points) > 0) bits.push('<span class="dmx-rw"><img src="' + ICON + 'point.webp" alt="">+' + num(r.points) + '</span>');
    if (Number(r.exp) > 0) bits.push('<span class="dmx-rw">' + DM_SVG.exp + '+' + num(r.exp) + '</span>');
    if (Number(r.waiz_cash) > 0) bits.push('<span class="dmx-rw"><img src="' + ICON + 'waizcash.webp" alt="">+' + num(r.waiz_cash) + '</span>');
    if (Number(r.spins) > 0) bits.push('<span class="dmx-rw">🎡+' + num(r.spins) + '</span>');
    return bits.join('') || '<span class="dmx-rw">' + esc(r.label || '') + '</span>';
  }
  function dmRender(el, d) {
    if (!el || !d || d.ok === false) {
      const list = el && el.querySelector('[data-dm-list]');
      if (list) list.innerHTML = '<div class="dmx-empty">' + esc((d && d.msg) || 'Daily Mission could not load. Try again.') + '</div>';
      return;
    }
    DM.data = d;
    let taskCard = el.querySelector('[data-adsgram-task="task-56836"]');
    if (!taskCard) { taskCard=document.createElement('div');taskCard.className='card adsgram-task-card';taskCard.dataset.adsgramTask='task-56836';taskCard.dataset.adsgramScope='daily_mission';taskCard.hidden=true;el.querySelector('[data-dm-list]')?.after(taskCard); }
    window.nlTaskCard?.(taskCard);
    const pct = Math.max(0, Math.min(100, Number(d.percent || 0)));
    const max = Number(d.max_stars || 100);
    const stars = Math.min(Number(d.stars || 0), max);
    const ring = el.querySelector('[data-dm-ring]'); if (ring) ring.style.setProperty('--p', String(pct));
    const pc = el.querySelector('[data-dm-pct]'); if (pc) pc.textContent = pct + '%';
    const of = el.querySelector('[data-dm-of]'); if (of) of.textContent = num(stars) + ' / ' + num(max);
    const fill = el.querySelector('[data-dm-rail-fill]'); if (fill) fill.style.width = pct + '%';
    const rewards = d.rewards || [];
    const ticks = el.querySelector('[data-dm-ticks]');
    if (ticks) ticks.innerHTML = rewards.map((r) => '<i class="' + (r.claimed ? 'done' : r.available ? 'ready' : '') + '" style="left:' + Number(r.percent || 0) + '%"></i>').join('');

    const nodes = el.querySelector('[data-dm-nodes]');
    if (nodes) {
      nodes.innerHTML = rewards.map((r) => {
        const idx = Number(r.index || 0);
        const state = r.claimed ? 'is-done' : r.available ? 'is-ready' : 'is-locked';
        const act = r.claimed ? '<span class="dmx-tier-st">✓</span>'
          : r.available ? '<button class="dmx-claim" type="button" data-dm-claim="' + idx + '">Claim</button>'
          : '<span class="dmx-tier-st"><svg viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>';
        return '<div class="dmx-tier ' + state + '"><b>' + Number(r.percent || 0) + '%</b>' +
          '<span class="dmx-tier-rw">' + dmRewardChips(r) + '</span>' + act + '</div>';
      }).join('');
    }

    DM.cool = Math.max(0, Number(d.ad_cooldown_seconds || 0));
    const list = el.querySelector('[data-dm-list]');
    if (list) {
      const acts = Object.entries(d.activities || {}).map(([key, a]) => Object.assign({ key }, a))
        .sort((a, b) => Number(!!b.boost) - Number(!!a.boost));
      list.innerHTML = acts.map((a) => {
        const value = Number(a.value || 0);
        const isInvite = !!(a.boost && a.ladder && typeof a.ladder === 'object');
        const next = Number(a.next_rung || 0);
        const target = Math.max(1, isInvite && next > 0 ? next : Number(a.target || 1));
        const done = !!a.done || value >= Number(a.target || 1);
        const isAd = a.key === 'ads';
        const cooling = isAd && DM.cool > 0 && !done;
        const w = Math.min(100, Math.round(value / target * 100));
        const icon = DM_ICON[a.key] ? '<img src="' + ICON + DM_ICON[a.key] + '" alt="">' : (DM_SVG[a.key] || DM_SVG.star);
        const sub = cooling ? 'Next ad in <b data-dm-cool>' + dmClock(DM.cool) + '</b>'
          : esc(a.sub || (num(value) + ' / ' + num(isInvite && next > 0 ? next : a.target)));
        let ladder = '';
        if (isInvite) {
          const rungs = Object.keys(a.ladder).map(Number).filter((n) => n > 0).sort((x, y) => x - y);
          ladder = '<span class="dmx-rungs">' + rungs.map((n) => '<i class="' + (value >= n ? 'done' : n === next ? 'next' : '') + '">' + (value >= n ? '✓' : '') + num(n) + '</i>').join('') + '</span>';
        }
        const reward = done ? '<span class="dmx-done">✓</span>'
          : '<span class="dmx-stars">+' + num(isInvite && next > 0 ? (a.ladder[next] || a.stars) : a.stars) + DM_SVG.star + '</span>';
        return '<button class="dmx-act' + (done ? ' done' : '') + (cooling ? ' cooling' : '') + (a.boost ? ' boost' : '') + '" type="button" data-dm-go="' + esc(a.key) + '">' +
          '<span class="dmx-act-ic">' + icon + '</span>' +
          '<span class="dmx-act-mid"><b>' + esc(a.label || a.key) + ((a.optional || a.key === 'invite') ? '<em class="dmx-optional">OPTIONAL</em>' : (a.boost ? '<em>BOOST</em>' : '')) + '</b>' +
            '<span class="dmx-bar"><i style="width:' + w + '%"></i></span><small>' + sub + '</small>' + ladder + '</span>' +
          '<span class="dmx-act-side">' + reward + DM_SVG.go + '</span></button>';
      }).join('') || '<div class="dmx-empty">Nothing to do today.</div>';
    }
    clearInterval(DM.timer);
    if (DM.cool > 0) {
      DM.timer = setInterval(() => {
        DM.cool = Math.max(0, DM.cool - 1);
        const c = el.querySelector('[data-dm-cool]'); if (c) c.textContent = dmClock(DM.cool);
        if (DM.cool <= 0) { clearInterval(DM.timer); legacy('get_daily_mission_state').then((s) => dmRender(el, s)).catch(() => {}); }
      }, 1000);
    }
  }
  onLoad('sheetDaily', 'get_daily_mission_state', dmRender);
  document.addEventListener('waiz:bonus-complete', () => {
    window.nlInvalidateTasks?.();
    const el=document.getElementById('sheetDaily');
    if(el?.classList.contains('open')) legacy('get_daily_mission_state').then(d=>dmRender(el,d)).catch(()=>{});
    const weekly=document.getElementById('sheetSeason');
    if(weekly?.classList.contains('open')) legacy('season_task_state').then(d=>ssRender(weekly,d)).catch(()=>{});
  });

  document.addEventListener('click', async (e) => {
    const el = document.getElementById('sheetDaily');
    const msg = el && el.querySelector('[data-dm-msg]');
    const claim = e.target.closest('[data-dm-claim]');
    if (claim && !claim.disabled) {
      const idx = Number(claim.dataset.dmClaim);
      claim.disabled = true; claim.textContent = '…';
      try {
        const reward = (DM.data?.rewards || []).find((r) => Number(r.index) === idx);
        const r = await claimWithAd('claim_daily_mission_reward', { reward_index: idx }, 'daily_mission_' + idx,
          { rewardLabel: Number(reward?.points) > 0 ? 'Collect ' + num(reward.points) + ' points' : 'Collect your milestone reward' });
        note(msg, r.msg || 'Reward claimed.', true);
        sfx(null, { points: 0 });
        dmRender(el, r.rewards ? r : await legacy('get_daily_mission_state'));
        refresh();
      } catch (err) { note(msg, err.message, false); claim.disabled = false; claim.textContent = 'Claim'; }
      return;
    }
    const go = e.target.closest('[data-dm-go]');
    if (!go) return;
    const key = go.dataset.dmGo;
    if (key === 'checkin') { sheet.open('sheetCheckin'); return; }
    if (key === 'quiz') { sheet.open('sheetQuiz'); return; }
    if (key === 'code') { sheet.open('sheetGetCode'); return; }
    if (key === 'invite') { sheet.open('sheetInvite'); return; }
    if (key === 'exp') { note(msg, 'XP comes from every activity — quizzes, codes and check-ins.', true); sheet.closeAll(); return; }
    if (key === 'bonus_tasks') { el.querySelector('[data-bonus-popup]')?.scrollIntoView({behavior:'smooth'}); return; }
    if (key === 'ads') {
      if (go.classList.contains('done')) { note(msg, 'All ads for today are counted.', true); return; }
      if (DM.cool > 0) { note(msg, 'Next ad in ' + dmClock(DM.cool), false); return; }
      go.disabled = true;
      try {
        const r = await claimWithAd('monetag_daily_ad_watched', {}, 'daily_ad_watch');
        note(msg, r.msg || 'Ad counted.', true);
        dmRender(el, r.activities ? r : await legacy('get_daily_mission_state'));
        refresh();
      } catch (err) {
        note(msg, err.message, false);
        legacy('get_daily_mission_state').then((s) => dmRender(el, s)).catch(() => {});
      } finally { go.disabled = false; }
    }
  });

  // A mission finished elsewhere (a check-in, a code, a quiz) shows the next time
  // the sheet opens: the stack re-shows this sheet without re-loading it.
  const dmSheet = document.getElementById('sheetDaily');
  document.addEventListener('nl:popup-points-collected', () => {
    if (dmSheet && DM.data) legacy('get_daily_mission_state').then((s) => dmRender(dmSheet, s)).catch(() => {});
  });
  if (dmSheet) {
    new MutationObserver(() => {
      if (dmSheet.classList.contains('open') && DM.data) legacy('get_daily_mission_state').then((s) => dmRender(dmSheet, s)).catch(() => {});
    }).observe(dmSheet, { attributes: true, attributeFilter: ['class'] });
  }
  /* ── friends ──────────────────────────────────────────────────────────────*/
  function frActions(u) {
    const id = Number(u.id);
    const name = esc(u.username || '');
    switch (String(u.friend_status || '')) {
      case 'friends':
        return '<button class="fr-btn friends" disabled>' + t('fr.friends', 'Friends') + '</button>' +
               '<button class="fr-btn battle" data-fr-battle="' + id + '" data-name="' + name + '">' + t('fr.battle', 'Invite') + '</button>';
      case 'pending':
      case 'sent':
        return '<button class="fr-btn pending" disabled>' + t('fr.pending', 'Pending') + '</button>';
      case 'incoming':
        return '<button class="fr-btn accept" data-fr-accept="' + id + '">' + t('fr.accept', 'Accept') + '</button>' +
               '<button class="fr-btn decline" data-fr-decline="' + id + '">' + t('fr.decline', 'Decline') + '</button>';
      default:
        return '<button class="fr-btn add" data-fr-add="' + id + '">' + t('fr.add', 'Add') + '</button>';
    }
  }
  const frRow = (u, actions) =>
    '<div class="fr-row">' +
      '<img class="fr-av" src="' + esc(avatar(u.avatar)) + '" alt="" onerror="this.src=\'' + AVATAR_FALLBACK + '\'">' +
      '<span class="fr-meta"><b>' + esc(u.username || 'Member') + '</b>' +
        '<small>' + (u.online ? '<i class="fr-on"></i>' : '') +
          esc(u.user_code ? '#' + u.user_code : '') + '</small></span>' +
      '<span class="fr-acts">' + actions + '</span></div>';

  function frRender(el, d) {
    const friends = d.friends || [];
    const incoming = d.incoming || [];
    // Dashboard: Rewards Manager → Send Points to Friends.
    if (d.send_cfg) FRS.cfg = d.send_cfg;
    FRS.points = Number(d.my_points || 0);

    const count = el.querySelector('[data-fr-count]');
    if (count) count.textContent = String(friends.length);

    const list = el.querySelector('[data-fr-list]');
    if (list) {
      list.innerHTML = friends.length
        ? friends.map((f) => frRow(f,
            /* Send appears only when the dashboard has sending enabled. */
            (FRS.cfg && FRS.cfg.enabled
              ? '<button class="fr-btn send" data-fr-send="' + Number(f.id) + '" data-name="' + esc(f.username || '') +
                  '" data-avatar="' + esc(avatar(f.avatar)) + '">' + t('fr.send', 'Send') + '</button>'
              : '') +
            '<button class="fr-btn battle" data-fr-battle="' + Number(f.id) + '">' + t('fr.battle', 'Invite') + '</button>' +
            '<button class="fr-btn remove" data-fr-remove="' + Number(f.id) + '" data-name="' + esc(f.username || '') + '">' + t('fr.remove', 'Remove') + '</button>')).join('')
        : '<div class="fr-empty">' + t('fr.none', 'No friends yet — search above to add some!') + '</div>';
    }

    const dot = el.querySelector('[data-fr-reqdot]');
    if (dot) dot.hidden = incoming.length === 0;

    const reqs = document.querySelector('#sheetFriendRequests [data-fr-requests]');
    if (reqs) {
      reqs.innerHTML = incoming.length
        ? incoming.map((r) => frRow(r,
            '<button class="fr-btn accept" data-fr-accept="' + Number(r.user_id || r.id) + '">' + t('fr.accept', 'Accept') + '</button>' +
            '<button class="fr-btn decline" data-fr-decline="' + Number(r.user_id || r.id) + '">' + t('fr.decline', 'Decline') + '</button>')).join('')
        : '<div class="fr-empty">' + t('fr.norequests', 'No pending friend requests.') + '</div>';
    }
  }
  onLoad('sheetFriends', 'friends_list', frRender);

  async function frReload() {
    const el = document.getElementById('sheetFriends');
    if (!el) return;
    try { frRender(el, await legacy('friends_list')); } catch (_) {}
  }

  /* Search is debounced: a request per keystroke is a request per keystroke on
     a phone on mobile data. */
  let frTimer = 0;
  const frInput = document.getElementById('frSearch');
  if (frInput) {
    frInput.addEventListener('input', () => {
      clearTimeout(frTimer);
      frTimer = setTimeout(async () => {
        const host = document.querySelector('#sheetFriends [data-fr-results]');
        if (!host) return;
        const q = frInput.value.trim();
        if (!q) { host.innerHTML = ''; return; }
        host.innerHTML = '<div class="fr-empty">' + t('fr.searching', 'Searching…') + '</div>';
        try {
          const r = await legacy('friends_search', { query: q });
          const users = r.users || [];
          host.innerHTML = users.length
            ? users.map((u) => frRow(u, frActions(u))).join('')
            : '<div class="fr-empty">' + t('fr.nousers', 'No users found.') + '</div>';
        } catch (err) {
          host.innerHTML = '<div class="fr-empty">' + esc(err.message) + '</div>';
        }
      }, 320);
    });
  }

  document.addEventListener('click', async (e) => {
    const add = e.target.closest('[data-fr-add]');
    if (add) {
      add.disabled = true;
      try { await legacy('friends_send_request', { target_id: add.dataset.frAdd }); add.outerHTML = '<button class="fr-btn pending" disabled>' + t('fr.pending', 'Pending') + '</button>'; }
      catch (err) { add.disabled = false; add.textContent = err.message.slice(0, 24); }
      return;
    }
    const acc = e.target.closest('[data-fr-accept]');
    const dec = e.target.closest('[data-fr-decline]');
    if (acc || dec) {
      const b = acc || dec;
      b.disabled = true;
      try {
        await legacy('friends_respond', { requester_id: b.dataset.frAccept || b.dataset.frDecline, accept: acc ? 1 : 0 });
        await frReload();
      } catch (_) { b.disabled = false; }
      return;
    }
    const rm = e.target.closest('[data-fr-remove]');
    if (rm) {
      if (!(await window.nlAsk(t('fr.removeconfirm', 'Remove %s from your friends?', rm.dataset.name || '')))) return;
      rm.disabled = true;
      try { await legacy('friends_remove', { friend_id: rm.dataset.frRemove }); await frReload(); }
      catch (_) { rm.disabled = false; }
    }
  });

  /* ── tricks ───────────────────────────────────────────────────────────────
     A card is either a POST (blocks rendered in order) or a LINK (opens a URL
     straight away). Rendering a link card as an empty post is exactly the dead
     end this screen existed to fix, so card_mode is honoured on the card
     itself, before any sheet is opened. */
  const TR = { rows: [] };

  function trRender(el, d) {
    TR.rows = d.tricks || [];
    const box = el.querySelector('[data-tr-list]');
    if (!box) return;
    box.innerHTML = TR.rows.length ? TR.rows.map((r) => {
      const link = r.card_mode === 'link' && r.link_url;
      const tag = link ? 'a' : 'button';
      const attrs = link
        ? 'href="' + esc(r.link_url) + '" target="_blank" rel="noopener"'
        : 'type="button" data-tr-open="' + Number(r.id) + '"';
      return '<' + tag + ' class="row" ' + attrs + '>' +
        '<span class="row-art"><img src="' + ICON + 'tricks.webp" alt=""></span>' +
        '<span class="row-copy"><b>' + esc(r.title || 'Trick') + '</b>' +
          '<small>' + esc(r.short_desc || '') + '</small></span>' +
        '<span class="row-go">' + (link ? '↗' : '›') + '</span></' + tag + '>';
    }).join('') : '<div class="card" style="text-align:center;color:var(--muted)">' +
      t('tr.none', 'Nothing here yet.') + '</div>';
  }
  onLoad('sheetTricks', 'tricks_list', trRender);

  /** Resolve a stored upload path for this environment (mediaUrl in app.js). */
  const media = (src) => (window.nlMedia ? window.nlMedia(src) : String(src || ''));

  /** One block of an admin-authored post. */
  function trBlock(b) {
    switch (b.type) {
      case 'heading': return '<h3 class="tr-h">' + esc(b.text) + '</h3>';
      case 'text':    return '<p class="tr-p">' + esc(b.text) + '</p>';
      case 'image':
        return '<img class="tr-media" src="' + esc(media(b.src)) + '" alt="" loading="lazy" onerror="this.style.display=\'none\'">';
      case 'video': {
        /* muted is REQUIRED alongside autoplay — every mobile browser blocks an
           unmuted autoplay, and the video would simply never start. The hidden
           link is revealed if the player cannot decode the file (a .mov in many
           Android WebViews), so a tutorial is never just a silent black box. */
        const src = media(b.src);
        return '<div class="tr-vid"><video class="tr-media" data-tr-video src="' + esc(src) + '" playsinline preload="metadata"' +
          (b.autoplay ? ' autoplay muted' : '') + (b.loop ? ' loop' : '') +
          (b.controls ? ' controls' : '') + '></video>' +
          '<a class="tr-vid-alt" href="' + esc(src) + '" target="_blank" rel="noopener" hidden>▶ Open the video</a></div>';
      }
      case 'button':
        return b.href
          ? '<a class="btn btn-primary btn-block btn-shine" href="' + esc(b.href) + '" target="_blank" rel="noopener">' + esc(b.text || 'Open') + '</a>'
          : '';
      default: return '';
    }
  }

  document.addEventListener('click', (e) => {
    const open = e.target.closest('[data-tr-open]');
    if (!open) return;
    const row = TR.rows.find((x) => String(x.id) === open.dataset.trOpen);
    if (!row) return;
    const el = document.getElementById('sheetTrick');
    const title = el && el.querySelector('[data-tr-title]');
    if (title) title.textContent = row.title || 'Trick';
    const body = el && el.querySelector('[data-tr-post]');
    if (body) {
      const html = (row.blocks || []).map(trBlock).join('');
      body.innerHTML = '<div class="tr-post">' +
        (html || '<div class="card" style="text-align:center;color:var(--muted)">' + t('ui.empty', 'Nothing here yet.') + '</div>') +
        '</div>';
    }
    sheet.open('sheetTrick');
  });

  /* Media errors do not bubble, so they are caught in the capture phase: a
     tutorial video the WebView cannot decode reveals its direct link. */
  document.addEventListener('error', (e) => {
    const v = e.target;
    if (!v || !v.matches || !v.matches('video[data-tr-video]')) return;
    const alt = v.parentNode && v.parentNode.querySelector('.tr-vid-alt');
    if (alt) alt.hidden = false;
  }, true);

  /* ── rank ladder ──────────────────────────────────────────────────────────
     get_rank_data -> {xp, rank_index, claims[], tiers[{key, name, desc, xp,
     points, cash, points_label}]} — the exact fields the dashboard's Rank
     Ladder edits. A tier is claimable once the player HOLDS it: rank_index is a
     ratchet, so raising a threshold never takes a reached rank's reward away.
     Waiz Cash is shown as an amount; 1,000 WC = $1, withdrawn from the Waiz Cash
     sheet (wc2.js). */
  function rkRender(el, d) {
    const box = el.querySelector('[data-rk-ladder]');
    if (!box) return;
    const claims = new Set((d.claims || []).map(String));
    const held = Number(d.rank_index || 0);
    const xp = Number(d.xp || 0);
    box.innerHTML = (d.tiers || []).map((tier, i) => {
      const reached = i <= held;
      const pts = Number(tier.points || 0), wc = Number(tier.cash || 0);
      const claimed = claims.has(String(tier.key));
      let right = '';
      if (pts > 0 || wc > 0) {
        right = '<span class="rk-pay"><span class="rk-chips">' +
            (pts > 0 ? '<span class="chip is-points"><img src="' + ICON + 'point.webp" alt="">' + num(pts) + '</span>' : '') +
            (wc > 0 ? '<span class="chip is-cash"><img src="' + ICON + 'waizcash.webp" alt="">' + num(wc) + '</span>' : '') +
          '</span>' +
          (claimed ? '<em class="rk-done">✓ ' + esc(t('rank.claimed', 'Claimed')) + '</em>'
            : reached ? '<button class="btn btn-gold btn-shine" type="button" data-rk-claim="' + esc(tier.key) + '">' +
                esc(t('rank.claim', 'Claim')) + '</button>'
            : '') +
          '</span>';
      }
      const toGo = Math.max(0, Number(tier.xp || 0) - xp);
      return '<div class="row rk-row' + (i === held ? ' is-you' : '') + (reached ? '' : ' is-locked') + '" style="cursor:default">' +
        /* A locked tier uses a code-drawn lock. learnify/images/icons/lowgo.ico
           no longer exists on disk and no copy survives, and the operator's rule
           is to draw an icon in code rather than generate an image file. */
        '<span class="row-art">' + (reached
          ? '<img src="' + ICON + 'Achievements.webp" alt="">'
          : '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#64748B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>') +
        '</span>' +
        '<span class="row-copy"><b>' + esc(tier.name) + (i === held ? ' · ' + esc(t('rank.you', 'you')) : '') + '</b>' +
          '<small>' + num(tier.xp) + ' XP' +
            (!reached && toGo > 0 ? ' · ' + esc(t('rank.togo', '%s XP to go', num(toGo))) : '') +
            /* points_label arrives already prefixed with "≈" by
               waizPointsMoneyLabel(); adding another printed "≈ ≈ ₱3.00". */
            (pts > 0 && tier.points_label ? ' · ' + esc(tier.points_label) : '') +
          '</small></span>' + right + '</div>';
    }).join('');
  }
  onLoad('sheetRank', 'get_rank_data', rkRender);

  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-rk-claim]');
    if (!b || b.disabled) return;
    const el = document.getElementById('sheetRank');
    const msg = el && el.querySelector('[data-rk-msg]');
    b.disabled = true;
    try {
      const r = await claimWithAd('claim_rank_reward', { rank_key: b.dataset.rkClaim }, 'rank_reward');
      note(msg, r.msg || 'Rank reward claimed.', true);
      rkRender(el, await legacy('get_rank_data'));
      refresh();
    } catch (err) {
      note(msg, err.message, false);
      b.disabled = false;
    }
  });

  /* ── get code: the 2-page funnel ──────────────────────────────────────────
     Every page plays a Monetag rewarded ad; passing all pages
     reveals a random code, and claiming it pays the dashboard's reward. Codes
     are one every 60 seconds. The server (api.php) gates the page order and the
     time on each page; an ad that fails to fill never strands the player — the
     page timer is the gate, exactly as in the old funnel. */
  const GC = { page: 0, pages: 2, wait: 0, code: '', timer: 0, coolTimer: 0 };
  const gcSheet = document.getElementById('sheetGetCode');
  const gq = (s) => (gcSheet ? gcSheet.querySelector(s) : null);
  const gcStart = document.getElementById('gcStart');

  function gcFloat(left) {
    const f = document.getElementById('gcFloat');
    if (!f) return;
    if (left > 0) {
      f.classList.add('is-cool');
      f.textContent = '⏱ ' + left + 's';
    } else {
      f.classList.remove('is-cool');
      f.innerHTML = '<img src="' + ICON + 'point.webp" alt="">+' + num((BOOT.getcode || {}).reward_points || 0);
      f.classList.toggle('is-capped', !!GC.capped);
    }
  }
  function gcCooldown(seconds) {
    clearInterval(GC.coolTimer);
    let left = Math.max(0, Math.floor(Number(seconds) || 0));
    const paint = () => {
      const box = gq('[data-gc-cool]');
      if (box) box.hidden = left <= 0;
      const s = gq('[data-gc-cool-s]');
      if (s) s.textContent = String(left);
      if (gcStart && !GC.page && !GC.code) gcStart.disabled = left > 0 || !!GC.capped;
      gcFloat(left);
      if (left <= 0) { clearInterval(GC.coolTimer); return; }
      left--;
    };
    paint();
    if (left > 0) GC.coolTimer = setInterval(paint, 1000);
  }
  function gcPaint() {
    const funnel = gq('[data-gc-funnel]');
    const reveal = gq('[data-gc-reveal]');
    if (funnel) funnel.hidden = !GC.page;
    if (reveal) reveal.hidden = !GC.code;
    if (gcStart) gcStart.hidden = !!(GC.page || GC.code);
    if (GC.code) { const c = gq('[data-gc-code]'); if (c) c.textContent = GC.code; }
    if (!GC.page) return;
    const steps = gq('[data-gc-steps]');
    if (steps) {
      steps.innerHTML = Array.from({ length: GC.pages }, (_, i) =>
        '<i class="gc-step ' + (i + 1 < GC.page ? 'done' : i + 1 === GC.page ? 'on' : '') + '"></i>').join('');
    }
    const title = gq('[data-gc-page-title]');
    if (title) title.textContent = 'Page ' + GC.page + ' of ' + GC.pages;
    const sub = gq('[data-gc-page-sub]');
    if (sub) sub.textContent = GC.page < GC.pages ? 'Watch the ad to unlock the next page' : 'Watch the ad to reveal your code';
    const go = document.getElementById('gcGo');
    if (go) {
      go.disabled = GC.wait > 0;
      go.textContent = GC.wait > 0 ? 'Please wait ' + GC.wait + 's' : '▶ Watch ad';
    }
  }
  function gcWait(seconds) {
    clearInterval(GC.timer);
    GC.wait = Math.max(0, Math.floor(Number(seconds) || 0));
    gcPaint();
    if (GC.wait > 0) {
      GC.timer = setInterval(() => {
        GC.wait = Math.max(0, GC.wait - 1);
        gcPaint();
        if (GC.wait <= 0) clearInterval(GC.timer);
      }, 1000);
    }
  }
  function gcApply(d) {
    GC.pages = Math.max(1, Number(d.pages || 2));
    if (d.ad_network) { GC.adHint = String(d.ad_network); GC.adNets = Array.isArray(d.ad_networks) ? d.ad_networks : null; }
    // The operator's rule: N codes = 1 reward, and R rewards a day.
    const per = Math.max(1, Number(d.codes_per_token || (d.summary && d.summary.codes_per_token) || 3));
    const have = Math.min(per, Number((d.summary && d.summary.progress_count) || 0) % per);
    const rToday = Number(d.rewards_today || 0), rLimit = Math.max(1, Number(d.reward_limit || 5));
    GC.capped = Number(d.claimed_today || 0) >= Number(d.daily_limit || Infinity) || rToday >= rLimit;
    gq('[data-gc-need]') && gcSheet.querySelectorAll('[data-gc-need]').forEach((n) => { n.textContent = String(per); });
    const hv = gq('[data-gc-have]'); if (hv) hv.textContent = String(have);
    const dots = gq('[data-gc-dots]');
    if (dots) dots.innerHTML = Array.from({ length: per }, (_, i) => '<i class="' + (i < have ? 'on' : '') + '"></i>').join('');
    const rt = gq('[data-gc-rtoday]'); if (rt) rt.textContent = String(rToday);
    const rl = gq('[data-gc-rlimit]'); if (rl) rl.textContent = String(rLimit);
    if (gcStart && !GC.page && !GC.code) gcStart.textContent = GC.capped ? 'Daily rewards reached · back tomorrow' : 'Get a code';
    gcCooldown(d.cooldown_left);
  }
  async function monetagShow(placement) {
    if (typeof window.show_11625724 !== 'function') return false;
    try {
      await window.show_11625724({ type: 'end', ymid: '', requestVar: placement, request_var: placement, catchIfNoFeed: true });
      return true;
    } catch (_) { return false; }
  }

  if (gcSheet) {
    gcSheet.addEventListener('sheet:open', async () => {
      const d = await nlPost('code_state');
      if (!d || d.ok === false) return;
      gcApply(d);
      if (d.flow && !GC.code) { GC.page = Number(d.flow.page || 1); gcWait(d.flow.wait); }
      gcPaint();
    });
  }
  // The home badge learns the cooldown without opening the sheet.
  if (BOOT.signed_in && document.getElementById('gcFloat')) {
    nlPost('code_state').then((d) => { if (d && d.ok) gcCooldown(d.cooldown_left); });
  }

  if (gcStart) {
    gcStart.addEventListener('click', async () => {
      const msg = gq('[data-gc-start-msg]');
      gcStart.disabled = true;
      const r = await nlPost('code_start');
      if (r.ok) {
        gcApply(r);
        GC.page = Number(r.page || 1);
        GC.code = '';
        note(msg, '', true);
        gcWait(r.wait);
      } else {
        note(msg, r.msg || 'Get Code is unavailable right now.', false);
        if (r.cooldown_left != null) gcCooldown(r.cooldown_left); else gcStart.disabled = false;
      }
    });
  }

  const gcGo = document.getElementById('gcGo');
  if (gcGo) {
    gcGo.addEventListener('click', async () => {
      if (gcGo.disabled || !GC.page) return;
      const msg = gq('[data-gc-go-msg]');
      const page = GC.page;
      gcGo.disabled = true;
      gcGo.textContent = 'Loading ad…';
      const placement = 'get_code_page_' + page;
      let adResult = null;
      try { adResult = window.WaizAds ? await window.WaizAds.showRewarded({ placement, force: true, hint: GC.adHint || '', allowedNetworks: GC.adNets || null }) : null; } catch (_) {}
      const finished = !!(adResult && adResult.filled);
      if (!finished) {
        /* showRewarded now answers WHY it missed — a burnt 90s cooldown, an
           overlay still open, or genuinely nothing to serve — and all three
           used to print the same "no ad was available", which reads as a
           broken app when the fix is simply to wait. */
        const why = !adResult ? 'The ad could not start.'
          : (adResult.paced || adResult.nonValued || adResult.half || adResult.dismissed) && window.WaizRewarded ? window.WaizRewarded.message(adResult)
          : adResult.busy ? 'An ad is already open.'
          : 'No ad was available right now.';
        note(msg, why + ' Your step was not used.', false);
        gcGo.disabled = false;
        gcPaint();
        return;
      }
      // The ad that just served, so the server can count it (pacing, rotation,
      // the per-button report). It pays nothing by itself.
      const r = await nlPost('code_page', { page, ad_videos: (adResult.pair && adResult.pair.videos) || 1, ad_network: adResult.network || '', ad_value: adResult.value || '', ad_price: adResult.price == null ? '' : String(adResult.price) });
      if (r && r.ad_network) { GC.adHint = String(r.ad_network); GC.adNets = Array.isArray(r.ad_networks) ? r.ad_networks : null; }
      if (r.ok && r.done) {
        GC.page = 0;
        GC.code = String(r.code || '');
        note(msg, '', true);
        sfx('reward');
        gcPaint();
      } else if (r.ok) {
        GC.page = Number(r.page || page + 1);
        note(msg, '', true);
        gcWait(r.wait);
      } else {
        if (r.expired) { GC.page = 0; GC.code = ''; }
        note(r.expired ? gq('[data-gc-start-msg]') : msg, r.msg || 'Try again.', false);
        if (r.page) GC.page = Number(r.page);
        gcWait(r.wait || 0);
        if (r.expired && gcStart) gcStart.disabled = false;
      }
    });
  }

  /* Copy the revealed code — through copyText(), which also works inside the
     Telegram WebView where navigator.clipboard is refused. */
  const gcCopy = document.getElementById('gcCopy');
  if (gcCopy) {
    gcCopy.addEventListener('click', async () => {
      if (!GC.code) return;
      const msg = gq('[data-gc-claim-msg]');
      const ok = await copyText(GC.code, null);
      gcCopy.classList.toggle('is-done', ok);
      const label = gcCopy.querySelector('span'); if (label) label.textContent = ok ? 'Copied' : 'Copy';
      note(msg, ok ? 'Code copied — paste it anywhere, or claim it now.' : 'Press and hold the code to copy it.', ok);
      if (ok) setTimeout(() => { gcCopy.classList.remove('is-done'); if (label) label.textContent = 'Copy'; }, 1800);
    });
  }
  const gcCode = gq('[data-gc-code]');
  if (gcCode) gcCode.addEventListener('click', () => { if (gcCopy) gcCopy.click(); });

  const gcClaim = document.getElementById('gcClaim');
  if (gcClaim) {
    gcClaim.addEventListener('click', async () => {
      if (!GC.code || gcClaim.disabled) return;
      const msg = gq('[data-gc-claim-msg]');
      gcClaim.disabled = true;
      try {
        const r = await claimWithAd('redeem_waiz_code', { waiz_code: GC.code }, 'get_code');
        const pay = BOOT.getcode || {};
        sfx(null, { points: pay.reward_points, xp: pay.reward_xp, waiz_cash: pay.reward_wc });
        note(msg, r.msg || 'Code claimed.', true);
        GC.code = '';
        stale('sheetDaily');                 // Get Codes feed a mission task
        refresh();
        setTimeout(async () => {
          gcPaint();
          note(msg, '', true);
          const d = await nlPost('code_state');
          if (d && d.ok) gcApply(d);
        }, 1400);
      } catch (err) {
        note(msg, err.message, false);
      } finally {
        gcClaim.disabled = false;
      }
    });
  }
  const gcSubmit = document.getElementById('gcSubmit');
  if (gcSubmit) {
    gcSubmit.addEventListener('click', async () => {
      const input = document.getElementById('gcInput');
      const msg = document.querySelector('#sheetGetCode [data-gc-msg]');
      const code = String((input && input.value) || '').trim();
      if (!code) { note(msg, 'Paste your code first.', false); return; }
      gcSubmit.disabled = true;
      try {
        const r = await claimWithAd('redeem_waiz_code', { waiz_code: code }, 'get_code');
        note(msg, r.msg || 'Code claimed.', true);
        if (input) input.value = '';
        stale('sheetGetCode');
        stale('sheetDaily');                 // Get Codes feed a mission task
        refresh();
      } catch (err) {
        note(msg, err.message, false);
      } finally {
        gcSubmit.disabled = false;
      }
    });
  }

  /* ── clipboard ────────────────────────────────────────────────────────────
     navigator.clipboard is refused inside many Telegram WebViews (no secure
     context, or no permission), which is why "Copy" silently did nothing. The
     textarea + execCommand path still works there, and as a last resort the
     text is selected so the player can long-press it. */
  async function copyText(text, selectEl) {
    text = String(text || '');
    if (!text) return false;
    try {
      if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(text); return true; }
    } catch (_) {}
    try {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.setAttribute('readonly', '');
      ta.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0;pointer-events:none';
      document.body.appendChild(ta);
      ta.focus(); ta.select(); ta.setSelectionRange(0, text.length);
      const ok = document.execCommand('copy');
      ta.remove();
      if (ok) return true;
    } catch (_) {}
    if (selectEl && selectEl.select) { try { selectEl.focus(); selectEl.select(); } catch (_) {} }
    return false;
  }
  window.nlCopy = copyText;

  /* ── invite ───────────────────────────────────────────────────────────────
     Telegram 8+ shares an actual admin-managed image message with a direct bot
     button. Older clients fall back to sharing the direct bot deep link. */
  const IV = { el: document.getElementById('sheetInvite'), lists: null, showAll: false, last: null };
  const ivq = (s) => (IV.el ? IV.el.querySelector(s) : null);
  /* The member's referral link, built by the server (NL_BOOT.invite_url) — the
     same link the invite card's "Open Learnify" button carries. */
  const ivLink = () => {
    if (BOOT.invite_url) return String(BOOT.invite_url);
    const u = new URL('https://t.me/learnifyapp_bot');
    if (BOOT.user_code) u.searchParams.set('startapp', BOOT.user_code);
    return u.toString();
  };
  function ivPaintTiers(d) {
    IV.last = d;
    const count = Number(d.invited_count || 0);
    bputIv('[data-iv-invited]', num(count));
    bputIv('[data-iv-count]', num(count));
    const host = ivq('[data-iv-tiers]');
    if (!host) return;
    const tiers = Array.isArray(d.tiers) ? d.tiers : [];
    // Short by default: everything collected or ready, plus the next two goals.
    const firstLocked = tiers.findIndex((t) => !t.reached);
    const cut = firstLocked < 0 ? tiers.length : firstLocked + 2;
    const shown = IV.showAll ? tiers : tiers.slice(0, Math.max(cut, 3));
    /* Hearnify's ladder, step for step: "1. When 10 friends join, you will
       receive" over the prize pill, with the claim (or what is left) beside it. */
    host.innerHTML = shown.map((t) => {
      const pct = Math.min(100, Math.round(Math.min(count, t.threshold) / Math.max(1, t.threshold) * 100));
      const label = String(t.reward_label || '').replace(/^\(|\)$/g, '');
      const act = t.claimed ? '<i class="iv-done" aria-label="Claimed">✓</i>'
        : t.reached ? '<button class="iv-claim" type="button" data-iv-claim="' + Number(t.threshold) + '">Claim</button>'
        : '<span class="iv-tier-act">' + num(t.remaining) + ' to go</span>';
      const n = tiers.indexOf(t) + 1;
      return '<li class="iv-step' + (t.claimed ? ' is-claimed' : t.reached ? ' is-ready' : '') + '">' +
        '<p><b>' + n + '.</b> <span>When ' + num(t.threshold) + (Number(t.threshold) === 1 ? ' friend joins' : ' friends join') + ' and each watches ' + num(d.min_ads || 5) + ' ads, you will receive</span></p>' +
        '<span class="iv-prizes"><span class="iv-prize"><img src="' + ICON + 'waizcash.webp" alt="">+' + num(t.reward) +
          (label ? ' <em>' + esc(label) + '</em>' : '') + '</span>' + act + '</span>' +
        '<span class="iv-bar"><i style="width:' + pct + '%"></i></span></li>';
    }).join('') + (tiers.length > shown.length || IV.showAll
      ? '<li class="iv-more-row"><button class="iv-more" type="button" data-iv-more>' + (IV.showAll ? 'Show less' : 'All ' + tiers.length + ' milestones') + '</button></li>' : '');
  }
  function bputIv(sel, v) { const n = ivq(sel); if (n) n.textContent = v; }
  async function ivLoad() {
    const input = ivq('[data-iv-link]');
    if (input) input.value = ivLink();
    const pick = (p) => p.catch((e) => e.payload || null);
    const [m, a] = await Promise.all([pick(legacy('invite_milestone_state')), pick(legacy('get_active_invites'))]);
    if (m && m.ok) ivPaintTiers(m);
    if (a && a.ok) {
      IV.lists = a;
      bputIv('[data-iv-active]', num((a.active || []).length));
      bputIv('[data-iv-count]', num((a.all || []).length));
    }
  }
  if (IV.el) IV.el.addEventListener('sheet:open', () => { note(ivq('[data-iv-msg]'), '', true); ivLoad(); });

  const IV_LEVELS = { 1: 'Beginner', 2: 'Earner', 3: 'Grinder', 4: 'Hustler', 5: 'Achiever', 6: 'Waiz VIP' };
  function ivOpenList(kind) {
    const box = document.querySelector('#sheetInviteList [data-ivl-body]');
    const title = document.querySelector('#sheetInviteList [data-ivl-title]');
    const rows = IV.lists ? (kind === 'active' ? IV.lists.active : IV.lists.all) || [] : [];
    if (title) title.textContent = kind === 'active' ? 'Active Friends (Earner+)' : 'Invited Friends';
    if (box) {
      box.innerHTML = rows.length ? rows.map((u) =>
        '<div class="ivl-row"><img src="' + esc(avatar(u.avatar)) + '" alt="" onerror="this.src=\'images/learnify-logo-192.webp\'">' +
        '<b>' + esc(u.username || 'Member') + '</b><small>' + esc(IV_LEVELS[Number(u.level)] || ('Level ' + Number(u.level || 1))) + '</small></div>').join('')
        : '<div class="ivl-empty">' + (kind === 'active'
          ? 'No active friends yet.<br><small>A friend becomes active once they reach the Earner rank.</small>'
          : 'You have not invited anyone yet.<br><small>Share your link to start earning.</small>') + '</div>';
    }
    sheet.open('sheetInviteList');
  }

  if (IV.el) {
    IV.el.addEventListener('click', async (e) => {
      const msg = ivq('[data-iv-msg]');
      const copyBtn = e.target.closest('[data-iv-copy]');
      if (copyBtn) {
        const input = ivq('[data-iv-link]');
        const ok = await copyText(input ? input.value : ivLink(), input);
        copyBtn.classList.toggle('is-done', ok);
        note(msg, ok ? 'Invite link copied.' : 'Press and hold the link to copy it.', ok);
        if (ok) { sfx('tap'); setTimeout(() => copyBtn.classList.remove('is-done'), 1600); }
        return;
      }
      if (e.target.closest('#ivShare')) {
        const shareBtn = e.target.closest('#ivShare');
        if (shareBtn.disabled) return;
        const url = ivLink();
        const text = 'Try this new rewards platform! Answer quizzes, complete Daily Missions and earn real money. #Learnify';
        /* Telegram's own "Share Message" window: the invite card (image, title,
           text) with ONE button, "Open Learnify", that opens the member's
           referral link. This used to call api(), which does not exist in this
           file — the call threw, the error was swallowed, and every tap fell
           back to Telegram's plain link picker instead of the card. */
        const linkShare = (p) => TGW.openTelegramLink('https://t.me/share/url?url=' + encodeURIComponent((p && p.invite_url) || url)
          + '&text=' + encodeURIComponent((p && p.share_text) || text));
        try {
          if (TGW && TGW.initData && (typeof TGW.shareMessage === 'function' || TGW.openTelegramLink)) {
            note(msg, 'Preparing your invite…', true);
            shareBtn.disabled = true;
            // The design from Announcements › Share previews, prepared for the
            // bot that opened this app; a refusal still shares the referral link.
            const prepared = await nlPost('prepare_invite_share', { init_data: TGW.initData || '' });
            shareBtn.disabled = false;
            let opened = false;
            if (prepared && prepared.ok && prepared.prepared_message_id && typeof TGW.shareMessage === 'function') {
              try {
                await new Promise((resolve, reject) => TGW.shareMessage(prepared.prepared_message_id, (ok) => ok ? resolve() : reject(new Error('Share cancelled'))));
                opened = true;
                note(msg, 'Shared successfully.', true);
              } catch (err) {
                // Cancelled by the member: nothing to say. An old Telegram app
                // without shareMessage throws instead — share the link then.
                if (String(err && err.message || '') === 'Share cancelled') { note(msg, '', true); return; }
              }
            }
            if (!opened) {
              if (!TGW.openTelegramLink) throw new Error('Share unavailable');
              linkShare(prepared);
              note(msg, '', true);
            }
          } else if (navigator.share) {
            await navigator.share({ title: 'Learnify', text, url });
          } else {
            const ok = await copyText(url, ivq('[data-iv-link]'));
            note(msg, ok ? 'Invite link copied.' : 'Press and hold the link to copy it.', ok);
          }
        } catch (err) {
          shareBtn.disabled = false;
          if (String(err && err.message || '') !== 'Share cancelled') note(msg, 'Could not prepare the image. Your direct invite link is still available below.', false);
        }
        return;
      }
      const apply = e.target.closest('[data-iv-apply]');
      if (apply && !apply.disabled) {
        const input = ivq('[data-iv-ref]');
        const code = String((input && input.value) || '').trim();
        if (!code) { note(msg, 'Enter a referral code first.', false); return; }
        apply.disabled = true;
        try {
          const r = await legacy('enter_referral', { ref_code: code });
          note(msg, r.msg || 'Referral code applied.', true);
          const box = ivq('[data-iv-refbox]'); if (box) box.remove();
          sfx('reward');
          refresh();
        } catch (err) { note(msg, err.message, false); apply.disabled = false; }
        return;
      }
      const claim = e.target.closest('[data-iv-claim]');
      if (claim && !claim.disabled) {
        claim.disabled = true;
        claim.textContent = '…';
        try {
          const r = await legacy('claim_invite_milestone', { threshold: claim.dataset.ivClaim });
          note(msg, r.msg || 'Milestone claimed.', true);
          sfx('reward');
          ivPaintTiers(r);
          refresh();
        } catch (err) { note(msg, err.message, false); claim.disabled = false; claim.textContent = 'Claim'; }
        return;
      }
      if (e.target.closest('[data-iv-more]')) { IV.showAll = !IV.showAll; if (IV.last) ivPaintTiers(IV.last); return; }
      const list = e.target.closest('[data-iv-list]');
      if (list) {
        IV.el.querySelectorAll('[data-iv-list]').forEach((b) => b.classList.toggle('on', b === list));
        if (!IV.lists) await ivLoad();
        ivOpenList(list.dataset.ivList);
      }
    });
  }
  /* ── support ──────────────────────────────────────────────────────────────
     support_get_threads -> {threads[{id, category, subject, status,
     user_unread_count, last_message, last_message_at}], unread_total}. */
  function spRender(el, d) {
    const box = el.querySelector('[data-sp-threads]');
    if (!box) return;
    const rows = d.threads || [];
    box.innerHTML = rows.length ? rows.map((th) => {
      const unread = Number(th.user_unread_count || 0);
      return '<div class="row" style="cursor:default">' +
        '<span class="row-art"><b>' + (String(th.status) === 'closed' ? '✓' : '💬') + '</b></span>' +
        '<span class="row-copy"><b>' + esc(th.subject || th.category || 'Message') + '</b>' +
          '<small>' + esc(th.last_message || th.category || '') + '</small></span>' +
        (unread ? '<span class="chip is-points">' + unread + ' new</span>'
                : '<span class="chip">' + esc(th.status || 'open') + '</span>') +
      '</div>';
    }).join('') : '<div style="text-align:center">No support messages yet.</div>';
    const dot = document.querySelector('[data-nl-dot="support"]');
    if (dot) dot.hidden = !(Number(d.unread_total || 0) > 0);
  }
  onLoad('sheetSupport', 'support_get_threads', spRender);

  /* ── review (shared/reviews.php) ─────────────────────────────────────────
     review_state / review_save / review_delete -> {ok, msg, eligible, reason,
     mine{stars,title,body,display_mode,status,moderation_reason}, summary}. */
  const RV = { stars: 0 };
  function rvPaint(d) {
    const card = document.getElementById('rvCard');
    if (!card) return;
    const state = card.querySelector('[data-rv-state]');
    const form = card.querySelector('[data-rv-form]');
    const mine = d.mine || null;
    const sum = d.summary || {};
    const avg = sum.count ? Number(sum.average).toFixed(1) + ' of 5 from ' + num(sum.count) + (Number(sum.count) === 1 ? ' review' : ' reviews') : 'No reviews yet';
    if (mine && mine.status === 'hidden') {
      state.textContent = 'Your review was hidden by moderation: ' + (mine.moderation_reason || 'policy') + '. Contact support if you disagree.';
      form.hidden = true; return;
    }
    // Joined sentences are translated piece by piece (2026-11-12): the whole-phrase translator cannot match a join.
    const T = window.nlTx || (s => s);
    if (!d.eligible && !mine) { state.textContent = T(d.reason || 'Reviews open after your first reward.') + ' · ' + T(avg); form.hidden = true; return; }
    const back = d.points_back && d.points_back.points ? ' · ' + T('+' + num(d.points_back.points) + ' Points back ' + (d.points_back.state === 'credited' ? 'received' : 'on the way')) : '';
    state.textContent = T(mine ? 'Your review is published. You can edit or delete it.' : 'Rate Waiz Earn — one review per account, published as you write it.') + back + ' · ' + T(avg);
    form.hidden = false;
    RV.stars = mine ? Number(mine.stars) : RV.stars;
    if (mine) {
      card.querySelector('#rvTitle').value = mine.title || '';
      card.querySelector('#rvBody').value = mine.body || '';
      card.querySelector('#rvDisplay').value = mine.display_mode === 'anonymous' ? 'anonymous' : 'masked';
    }
    card.querySelector('#rvDelete').hidden = !mine;
    card.querySelector('#rvSave').textContent = mine ? 'Save changes' : 'Publish review';
    rvStars();
  }
  function rvStars() {
    document.querySelectorAll('#rvCard [data-rv-star]').forEach((b) => {
      const on = Number(b.dataset.rvStar) <= RV.stars;
      b.classList.toggle('on', on);
      b.setAttribute('aria-checked', Number(b.dataset.rvStar) === RV.stars ? 'true' : 'false');
    });
  }
  (function rvWire() {
    const sheet = document.getElementById('sheetSupport');
    const card = document.getElementById('rvCard');
    if (!sheet || !card) return;
    sheet.addEventListener('sheet:open', async () => {
      try { rvPaint(await legacy('review_state')); } catch (err) { card.querySelector('[data-rv-state]').textContent = err.message; }
    });
    card.addEventListener('click', async (e) => {
      const star = e.target.closest('[data-rv-star]');
      if (star) { RV.stars = Number(star.dataset.rvStar); rvStars(); return; }
      const msg = card.querySelector('[data-rv-msg]');
      if (e.target.closest('#rvSave')) {
        if (!RV.stars) { note(msg, 'Choose 1 to 5 stars.', false); return; }
        e.target.disabled = true;
        try {
          const r = await legacy('review_save', {
            stars: RV.stars, title: card.querySelector('#rvTitle').value.trim(),
            body: card.querySelector('#rvBody').value.trim(), display: card.querySelector('#rvDisplay').value,
          });
          rvPaint(r); note(msg, r.msg || 'Saved.', true);
        } catch (err) { note(msg, err.message, false); } finally { e.target.disabled = false; }
        return;
      }
      if (e.target.closest('#rvDelete')) {
        if (!(await window.nlAsk('Delete your review? You can write a new one later.'))) return;
        try {
          const r = await legacy('review_delete');
          RV.stars = 0; card.querySelector('#rvTitle').value = ''; card.querySelector('#rvBody').value = '';
          rvPaint(r); note(msg, r.msg || 'Deleted.', true);
        } catch (err) { note(msg, err.message, false); }
      }
    });
  })();

  const spSend = document.getElementById('spSend');
  if (spSend) {
    spSend.addEventListener('click', async () => {
      const el = document.getElementById('sheetSupport');
      const msg = el.querySelector('[data-sp-msg]');
      const subject = el.querySelector('#spSubject').value.trim();
      const message = el.querySelector('#spBody').value.trim();
      if (!subject || !message) { note(msg, 'Add a subject and a message.', false); return; }
      spSend.disabled = true;
      try {
        const r = await legacy('support_create_thread', {
          category: el.querySelector('#spCat').value, subject, message,
        });
        note(msg, r.msg || 'Sent. Waiz Support will reply here.', true);
        el.querySelector('#spSubject').value = '';
        el.querySelector('#spBody').value = '';
        spRender(el, await legacy('support_get_threads'));
      } catch (err) {
        note(msg, err.message, false);
      } finally {
        spSend.disabled = false;
      }
    });
  }

  /* ── redeem transactions ──────────────────────────────────────────────────
     Raw redeem_transactions rows. The account number and the admin's internal
     comment are deliberately NOT shown: a receipt list on a phone in a shared
     room is not the place for a full wallet number or a staff note. */
  function txRender(el, d) {
    const box = el.querySelector('[data-tx-list]');
    if (!box) return;
    const rows = d.transactions || [];
    const tone = (s) => (/sent|success|approved|paid/i.test(s) ? '#5EE9A0' : /declin|reject|fail|cancel/i.test(s) ? '#FCA5A5' : '#FFD166');
    box.innerHTML = rows.length ? rows.map((r) => {
      const st = String(r.state || r.status || 'pending');
      const amt = Number(r.pesos || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      // Plain words for each state, the decline reason, and the reference to quote if something looks wrong.
      return '<div class="row" style="cursor:default">' +
        '<span class="row-art"><img src="' + ICON + 'waizcash.webp" alt=""></span>' +
        '<span class="row-copy"><b>' + esc(r.method || 'Payout') + ' · ' + esc(r.amount_label || ((r.currency || 'PHP') + ' ' + amt)) + '</b>' +
          '<small>' + PT_ICON + num(r.points) + ' · ' + esc(String(r.created_at || '').slice(0, 16)) + (r.support_ref ? ' · ' + esc(r.support_ref) : '') + '</small>' +
          (r.reason ? '<small>Reason: ' + esc(r.reason) + ' — disagree? Contact support with ' + esc(r.support_ref || '') + '.</small>' : '') + '</span>' +
        '<span class="chip" style="color:' + tone(st) + '">' + esc(r.state_label || st) + '</span></div>';
    }).join('') : '<div class="card" style="text-align:center;color:var(--muted)">No transactions yet.</div>';
  }
  onLoad('sheetRedeemTx', 'get_redeem_tx', txRender);

  /* ── exam ─────────────────────────────────────────────────────────────────
     The Weekly Exam, native — no hand-off to learnify/exam.php any more.
     lobby (two batches) → synchronized 60-second countdown → timed questions →
     results, with Participants, Top scorers, Past seasons and the exam chat.
     Every rule stays the server's, used exactly as the old page used them:
       exam_state        who may join / take, batch windows, server_now
       exam_join         batch-exclusive — joining Batch 1 locks Batch 2
       exam_start        only while present in the countdown (later = missed)
       exam_answer       graded when the question clock ends (answer + time_ms)
       exam_results / exam_leaderboard / exam_hall_of_fame / exam_participants
       exam_chat_state / exam_chat_send   (3 filter violations = muted today)
       exam_claim_rewards  the dashboard's score-reward tiers (api.php exam_tiers)
     This screen only keeps its clocks on server_now. */
  const EX = {
    el: document.getElementById('sheetExam'), d: null, skew: 0, alive: false, view: 'lobby',
    mode: 'none', entering: false, hold: 0, retry: 0, backArm: 0,
    tick: 0, prep: 0, prepPoll: 0, chatPoll: 0, qTimer: 0, peopleCd: 0, scoresTok: 0,
    q: null, sel: '', locked: false, lockMs: 0, qStart: 0, busy: false, pts: 0, batch: 0, date: '', res: null,
  };
  const EXP = document.getElementById('sheetExamPeople');
  const EXS = document.getElementById('sheetExamScores');
  const exq = (s) => (EX.el ? EX.el.querySelector(s) : null);
  const exPut = (s, v) => { const n = exq(s); if (n) n.textContent = v; };
  const EX_START = { 1: '12:00 PM', 2: '7:30 PM' };
  const EX_BOLT = '<svg class="ex-ic f" viewBox="0 0 24 24"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg>';
  const exNow = () => Date.now() - EX.skew;
  const exSleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const exSec = (ms) => (Number(ms || 0) / 1000).toFixed(1) + 's';
  function exSkew(r) {
    if (!r || !r.server_now) return;
    const s = Date.parse(r.server_now);
    if (Number.isFinite(s)) EX.skew = Date.now() - s;
  }
  function exCd(secs) {
    secs = Math.max(0, Math.floor(secs));
    const d = Math.floor(secs / 86400), h = Math.floor((secs % 86400) / 3600);
    const m = String(Math.floor((secs % 3600) / 60)).padStart(2, '0'), s = String(secs % 60).padStart(2, '0');
    return (d > 0 ? d + 'd ' : '') + (h > 0 ? h + ':' : '') + m + ':' + s;
  }
  const exMine = () => { const r = EX.d || {}; return Number(r.active_batch || r.can_take || r.pending_batch || r.completed_batch || 0); };
  /* An initial underneath and the photo on top: a photo that fails to load
     simply removes itself and the initial is already there. */
  function exAva(p) {
    const name = String((p && p.username) || 'User').trim() || 'User';
    const av = p && p.avatar && p.avatar !== 'default' ? String(p.avatar) : '';
    return '<em>' + esc(name.charAt(0).toUpperCase()) + '</em>' +
      (av ? '<img src="' + esc(window.nlMedia ? window.nlMedia(av) : av) + '" alt="" loading="lazy" onerror="this.remove()">' : '');
  }
  const exPerson = (p) => '<span class="ex-person"><span class="ex-av">' + exAva(p) + '</span><small>' + esc(p.username || 'User') + '</small></span>';
  function exPrizeBits(rw) {
    rw = rw || {};
    const out = [];
    if (Number(rw.points) > 0) out.push('<span><img src="' + ICON + 'point.webp" alt="">' + num(rw.points) + '</span>');
    if (Number(rw.xp) > 0) out.push('<span class="xp">' + EX_BOLT + num(rw.xp) + ' XP</span>');
    const wc = Number(rw.wc != null ? rw.wc : rw.waizcash);
    if (wc > 0) out.push('<span><img src="' + ICON + 'waizcash.webp" alt="">' + num(wc) + '</span>');
    return out.join('');
  }

  function exShow(view) {
    EX.view = view;
    if (!EX.el) return;
    EX.el.querySelectorAll('[data-ex-view]').forEach((v) => { v.hidden = v.dataset.exView !== view; });
    EX.el.classList.toggle('is-playing', view === 'play' || view === 'prep' || view === 'wait');
    const body = EX.el.querySelector('.sheet-body');
    if (body) body.scrollTop = 0;
  }
  function exStop() {
    EX.alive = false; EX.entering = false; EX.busy = false;
    [EX.tick, EX.prep, EX.prepPoll, EX.chatPoll, EX.qTimer].forEach((t) => clearInterval(t));
    EX.tick = EX.prep = EX.prepPoll = EX.chatPoll = EX.qTimer = 0;
  }
  /* The countdown can begin while Participants or Top scorers is layered on
     top; the exam must come to the front, not start behind another sheet. */
  function exFront() {
    for (let i = 0; i < 3 && EX.el && EX.el.classList.contains('stacked'); i++) sheet.back();
  }

  async function exLoad() {
    const msg = exq('[data-ex-msg]');
    let r;
    try { r = await legacy('exam_state'); }
    catch (err) {
      if (!EX.alive) return;
      exShow('lobby');
      const b = exq('[data-ex-primary]'); if (b) { b.textContent = 'Unavailable'; b.disabled = true; }
      note(msg, err.message, false);
      return;
    }
    if (!EX.alive) return;
    EX.d = r; exSkew(r); EX.date = r.exam_date || '';
    if (msg) { msg.textContent = ''; msg.className = 'form-note'; }
    exChat();
    if (Date.now() > EX.hold) {
      if (r.active_batch) { EX.entering = true; exEnter(); return; }
      if (r.can_take) { EX.entering = true; exEnter(); return; }
    }
    exShow('lobby'); exLobby(); exTickStart();
  }
  /** Back to the lobby without auto-entering (used after a refused start). */
  async function exLobbyFresh(holdMs) {
    EX.hold = Date.now() + (holdMs || 60000);
    try { const r = await legacy('exam_state'); if (EX.alive) { EX.d = r; exSkew(r); } } catch (_) {}
    if (!EX.alive) return;
    EX.entering = false; exShow('lobby'); exLobby(); exTickStart();
  }

  function exLobby() {
    const r = EX.d; if (!r) return;
    const live = [1, 2].some((b) => ((r.batches || {})[b] || {}).phase === 'live');
    const pill = exq('[data-ex-pill]');
    if (pill) { pill.textContent = live ? 'Live' : r.active ? (r.demo ? 'Demo' : 'Today') : 'Wednesday'; pill.classList.toggle('is-live', live); }
    exPut('[data-ex-fq]', Number(r.question_count) > 0 ? num(r.question_count) : '—');
    exPut('[data-ex-fs]', num(r.per_question_seconds || 10) + 's');
    exPut('[data-ex-fp]', Number(r.points_per_question) > 0 ? '+' + num(r.points_per_question) : '—');
    const topic = String(r.topic || '').trim();
    const tp = exq('[data-ex-topic]'); if (tp) tp.hidden = !topic;
    exPut('[data-ex-topic-text]', topic);
    exBatch(1); exBatch(2);
    exJoinedRow(); exPrimary(); exCountdown(); exPrizes();
    const ppl = exq('[data-ex-people]'); if (ppl) ppl.classList.toggle('on', !!exMine());
  }
  function exBatch(b) {
    const r = EX.d, bt = (r.batches || {})[b] || {}, my = (r.my || {})[b];
    const card = exq('[data-ex-batch="' + b + '"]'); if (!card) return;
    let state = '', txt = '', join = false;
    if (my) {
      if (my.status === 'joined') { state = bt.take_open ? 'live' : 'joined'; txt = bt.take_open ? 'Joined · starting now — stay here' : 'Joined ✓ · be here at start'; }
      else if (my.status === 'active') { state = 'live'; txt = 'In progress'; }
      else if (my.status === 'completed') { state = 'joined'; txt = 'Completed ✓ · ' + num(my.correct_count) + ' correct'; }
      else if (my.status === 'missed') { state = 'locked'; txt = 'Missed — you were not here at start'; }
    } else if (r.can_join && r.can_join[b]) { state = 'open'; txt = 'Join open now'; join = true; }
    else if (b === 2 && r.joined_batch1) { state = 'locked'; txt = 'Locked — you joined Batch 1'; }
    else if (bt.phase === 'upcoming') { txt = b === 2 ? 'Join opens 1:00 PM' : 'Opens soon'; }
    else if (bt.phase === 'live') { state = 'live'; txt = 'Live now'; }
    else { state = 'locked'; txt = r.active ? 'Closed' : 'Not open today'; }
    card.dataset.state = state;
    const st = card.querySelector('[data-ex-bstat]'); if (st) st.textContent = txt;
    const btn = card.querySelector('[data-ex-join]'); if (btn) { btn.hidden = !join; btn.disabled = !join; }
    const n = Number((r.joined_counts || {})[b] || 0);
    const cnt = card.querySelector('[data-ex-bcount]');
    if (cnt) { cnt.hidden = n <= 0; cnt.innerHTML = '<svg class="ex-ic" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5"/></svg>' + num(n); }
  }
  function exJoinedRow() {
    const r = EX.d, row = exq('[data-ex-joined]'); if (!row) return;
    let b = exMine();
    if (!b) b = r.can_join && r.can_join[1] ? 1 : r.can_join && r.can_join[2] ? 2 : 0;
    const n = b ? Number((r.joined_counts || {})[b] || 0) : 0;
    if (!b || (!exMine() && n <= 0)) { row.hidden = true; return; }
    row.hidden = false; row.dataset.batch = String(b);
    exPut('[data-ex-joined-text]', num(n) + ' participant' + (n === 1 ? '' : 's') + ' joined Batch ' + b);
  }
  function exPrimary() {
    const r = EX.d, btn = exq('[data-ex-primary]'); if (!btn) return;
    const set = (t, mode, off) => { btn.textContent = t; EX.mode = mode; btn.disabled = !!off; btn.classList.toggle('is-muted', !!off); };
    if (r.active_batch) return set('Resume exam', 'resume');
    if (r.can_take) return set('Enter exam now', 'take');
    if (r.completed_batch) return set('View my results', 'results');
    if (r.pending_batch) return set('View participants', 'people');
    const missed = [1, 2].some((b) => (r.my || {})[b] && r.my[b].status === 'missed');
    if (r.can_join && r.can_join[1]) return set('Join Batch 1', 'join1');
    if (r.can_join && r.can_join[2]) return set('Join Batch 2', 'join2');
    if (missed) return set('You missed the exam', 'none', true);
    if (!r.active) return set(r.is_wednesday ? 'Opens at 12:00 PM' : 'Opens Wednesday', 'none', true);
    return set('No batch open right now', 'none', true);
  }
  function exCountdown() {
    const r = EX.d, wrap = exq('[data-ex-cd]'); if (!r || !wrap) return;
    const pb = Number(r.pending_batch || 0);
    if (pb && (r.batches || {})[pb]) {
      const left = Math.floor((Date.parse(r.batches[pb].start_at) - exNow()) / 1000);
      wrap.hidden = false;
      if (left > 0) {
        exPut('[data-ex-cd-label]', 'Batch ' + pb + ' starts in · stay on this page');
        exPut('[data-ex-cd-time]', exCd(left));
      } else {
        exPut('[data-ex-cd-label]', 'Batch ' + pb + ' is starting…');
        exPut('[data-ex-cd-time]', '00:00');
        if (!EX.entering && Date.now() > EX.retry && Date.now() > EX.hold) { EX.entering = true; EX.retry = Date.now() + 3000; exRefreshEnter(); }
      }
      return;
    }
    if (!r.active && r.next_wednesday) {
      const nw = new Date(r.next_wednesday);
      wrap.hidden = false;
      exPut('[data-ex-cd-label]', 'Next exam · Wed ' + nw.toLocaleDateString((document.documentElement.lang || undefined), { month: 'short', day: 'numeric' }) + ', 12 PM');
      exPut('[data-ex-cd-time]', exCd((Date.parse(r.next_wednesday) - exNow()) / 1000));
      return;
    }
    wrap.hidden = true;
  }
  async function exRefreshEnter() {
    try {
      const r = await legacy('exam_state');
      if (!EX.alive) return;
      EX.d = r; exSkew(r);
      if (r.can_take || r.active_batch) { exEnter(); return; }
    } catch (_) {}
    EX.entering = false;
    if (EX.alive) exLobby();
  }
  function exTickStart() {
    clearInterval(EX.tick);
    let n = 0;
    EX.tick = setInterval(async () => {
      if (!EX.alive || EX.view !== 'lobby') return;
      exCountdown();
      if (++n < 15) return;
      n = 0;
      try {
        const r = await legacy('exam_state');
        if (!EX.alive || EX.view !== 'lobby') return;
        EX.d = r; exSkew(r);
        if ((r.can_take || r.active_batch) && !EX.entering && Date.now() > EX.hold) { EX.entering = true; exEnter(); return; }
        exLobby();
      } catch (_) {}
    }, 1000);
  }
  function exPrizes() {
    const box = exq('[data-ex-prizes]'), card = exq('[data-ex-prizes-card]'); if (!box) return;
    const tr = (EX.d && EX.d.top_rewards) || {};
    const rows = [1, 2, 3].map((k) => {
      const bits = exPrizeBits(tr[k] || tr[String(k)]);
      return bits ? '<div class="ex-prize r' + k + '"><i>' + k + '</i><span class="ex-chips">' + bits + '</span></div>' : '';
    }).join('');
    box.innerHTML = rows;
    if (card) card.hidden = !rows;
  }

  async function exJoin(b, btn) {
    if (btn) btn.disabled = true;
    let r;
    try { r = await legacy('exam_join', { batch: String(b) }); }
    catch (err) { note(exq('[data-ex-msg]'), err.message, false); exLoad(); return; }
    sfx('start');
    if (EX.d) { EX.d.my = EX.d.my || {}; EX.d.my[b] = { status: 'joined', correct_count: 0, current_index: 0 }; }
    exPeople(b, {
      title: 'You joined Batch ' + b + ' 🎉',
      sub: 'The exam starts at ' + EX_START[b] + '. Stay in the app — when the 60-second countdown begins you are taken into the exam.',
      list: r.participants || [], total: r.total,
    });
    exLoad();
  }

  /* ── participants sheet ── */
  function exPeoplePaint(list, total) {
    if (!EXP) return;
    const grid = EXP.querySelector('[data-exp-grid]'), cnt = EXP.querySelector('[data-exp-count]');
    if (cnt) cnt.textContent = num(Number(total) > 0 ? total : list.length);
    if (grid) grid.innerHTML = list.length ? list.map(exPerson).join('') : '<div class="ex-empty">Be the first to join!</div>';
  }
  async function exPeople(b, pre) {
    if (!EXP) return;
    const r = EX.d || {};
    b = Number(b) || exMine() || (r.can_join && r.can_join[2] && !r.can_join[1] ? 2 : 1);
    const put = (s, v) => { const n = EXP.querySelector(s); if (n) n.textContent = v; };
    put('[data-exp-title]', pre && pre.title ? pre.title : 'Batch ' + b + ' participants');
    put('[data-exp-sub]', pre && pre.sub ? pre.sub : 'Starts at ' + EX_START[b] + ' · the latest players in this batch');
    if (pre && pre.list) exPeoplePaint(pre.list, pre.total);
    else { const g = EXP.querySelector('[data-exp-grid]'); if (g) g.innerHTML = '<div class="ex-empty">Loading players…</div>'; }
    sheet.open('sheetExamPeople');
    const cd = EXP.querySelector('[data-exp-cd]');
    const cdTick = () => {
      if (!EXP.classList.contains('open')) { clearInterval(EX.peopleCd); EX.peopleCd = 0; return; }
      const bt = ((EX.d || {}).batches || {})[b] || {}, my = ((EX.d || {}).my || {})[b];
      const st = bt.start_at ? Date.parse(bt.start_at) : 0;
      if (!cd) return;
      if (!st || !my || my.status !== 'joined') { cd.hidden = true; return; }
      const left = Math.floor((st - exNow()) / 1000);
      cd.hidden = false;
      put('[data-exp-cd-time]', left <= 0 ? 'Starting now!' : exCd(left));
    };
    clearInterval(EX.peopleCd); cdTick(); EX.peopleCd = setInterval(cdTick, 1000);
    if (!pre || !pre.list) {
      try { const p = await legacy('exam_participants', { batch: String(b) }); exPeoplePaint(p.participants || [], p.total); }
      catch (_) { const g = EXP.querySelector('[data-exp-grid]'); if (g) g.innerHTML = '<div class="ex-empty">Could not load players.</div>'; }
    }
  }

  /* ── top scorers sheet: podium + the rest, and every past season ── */
  function exBoard(leaders, tq) {
    if (!leaders.length) return '<div class="ex-empty">No completed scores yet for this batch.</div>';
    const top = leaders.slice(0, 3);
    const order = top.length === 3 ? [top[1], top[0], top[2]] : top;
    const ranks = top.length === 3 ? [2, 1, 3] : top.map((_, i) => i + 1);
    let h = '<div class="ex-podium">' + order.map((p, i) =>
      '<div class="ex-pod r' + ranks[i] + '"><span class="ex-av">' + exAva(p) + '<i>' + ranks[i] + '</i></span>' +
      '<b>' + esc(p.username || 'User') + '</b><em>' + num(p.correct_count) + '<small>/' + num(tq) + '</small></em>' +
      '<small>' + exSec(p.total_time_ms) + '</small><span class="ex-pod-base"></span></div>').join('') + '</div>';
    const rest = leaders.slice(3);
    if (rest.length) {
      h += '<div class="ex-rows">' + rest.map((p, i) =>
        '<div class="ex-row"><i>' + num(p.rank_position || i + 4) + '</i><span class="ex-av">' + exAva(p) + '</span>' +
        '<span class="ex-row-tx"><b>' + esc(p.username || 'User') + '</b><small>' + num(p.correct_count) + '/' + num(tq) + ' · ' + exSec(p.total_time_ms) + '</small></span>' +
        '<em>' + PT_ICON + num(p.points_earned) + '</em></div>').join('') + '</div>';
    }
    return h;
  }
  function exHall(seasons) {
    if (!seasons.length) return '<div class="ex-empty">No finished exams yet — the first season\'s top 3 appears here after the exam day closes.</div>';
    return seasons.map((s) => {
      const d = new Date(s.exam_date + 'T00:00:00');
      const when = isNaN(d) ? String(s.exam_date || '') : d.toLocaleDateString((document.documentElement.lang || undefined), { month: 'short', day: 'numeric', year: 'numeric' });
      const rows = (s.top3 || []).map((p) =>
        '<div class="ex-row r' + Number(p.rank) + '"><i>' + Number(p.rank) + '</i><span class="ex-av">' + exAva(p) + '</span>' +
        '<span class="ex-row-tx"><b>' + esc(p.username || 'User') + '</b><small>Batch ' + Number(p.batch_no || 1) + ' · ' + exSec(p.total_time_ms) + '</small></span>' +
        '<em>' + num(p.correct_count) + ' correct</em></div>').join('');
      return '<div class="ex-season"><div class="ex-season-h"><b>Season ' + num(s.season_no) + '</b><small>' + esc(when) + '</small></div>' +
        (rows || '<div class="ex-empty">No finishers.</div>') + '</div>';
    }).join('');
  }
  async function exScores(tab) {
    if (!EXS) return;
    tab = tab === 'hall' ? 'hall' : (Number(tab) === 2 ? 2 : 1);
    const tok = ++EX.scoresTok;
    EXS.querySelectorAll('[data-exs-tab]').forEach((t) => t.classList.toggle('on', t.dataset.exsTab === String(tab)));
    const sub = EXS.querySelector('[data-exs-sub]'), body = EXS.querySelector('[data-exs-body]');
    if (sub) sub.textContent = tab === 'hall' ? 'Past champions — every season\'s final top 3' : 'Batch ' + tab + ' · most correct, then fastest';
    if (body) body.innerHTML = '<div class="ex-empty">Loading…</div>';
    try {
      const html = tab === 'hall'
        ? exHall((await legacy('exam_hall_of_fame')).seasons || [])
        : await legacy('exam_leaderboard', { exam_date: EX.date, batch_no: String(tab) }).then((r) => exBoard(r.leaders || [], Number(r.total_questions || 0)));
      if (tok === EX.scoresTok && body) body.innerHTML = html;
    } catch (err) {
      if (tok === EX.scoresTok && body) body.innerHTML = '<div class="ex-empty">' + esc(err.message) + '</div>';
    }
  }

  /* ── the synchronized start: countdown (only while present) → questions ── */
  function exPrepPeople(b) {
    const load = async () => {
      try {
        const r = await legacy('exam_participants', { batch: String(b) });
        const list = r.participants || [];
        exPut('[data-ex-prep-count]', num(Number(r.total) > 0 ? r.total : list.length));
        const grid = exq('[data-ex-prep-people]');
        if (grid) grid.innerHTML = list.length ? list.map(exPerson).join('') : '<div class="ex-empty">Be the first to join!</div>';
      } catch (_) {}
    };
    clearInterval(EX.prepPoll); load(); EX.prepPoll = setInterval(load, 5000);
  }
  async function exEnter() {
    const r = EX.d;
    if (!r || !EX.alive) return;
    clearInterval(EX.tick); EX.tick = 0;
    exFront();
    if (r.active_batch) {
      const bt = (r.batches || {})[r.active_batch] || {};
      const unlock = bt.questions_at ? Date.parse(bt.questions_at) : 0;
      if (!unlock || unlock <= exNow()) {
        try {
          const rr = await legacy('exam_resume');
          if (!EX.alive) return;
          if (rr.active_attempt && rr.question) {
            EX.pts = 0; EX.batch = Number(r.active_batch); EX.entering = false;
            exShow('play'); exQuestion(rr.question); return;
          }
        } catch (_) {}
        exLobbyFresh(15000); return;
      }
    }
    const b = Number(r.can_take || r.active_batch || 0);
    if (!b) { exLobbyFresh(15000); return; }
    EX.batch = b;
    const bt = (r.batches || {})[b] || {};
    exShow('prep');
    const ring = exq('[data-ex-prep-ring]');
    if (ring) { ring.classList.remove('is-go'); ring.style.setProperty('--p', '1'); }
    exPut('[data-ex-prep-label]', 'Batch ' + b + ' · exam starts in');
    exPut('[data-ex-prep-sub]', 'Get ready — see who is in below');
    exPrepPeople(b);
    // Being here during the countdown is what counts as "present".
    try { await legacy('exam_start'); }
    catch (err) {
      clearInterval(EX.prepPoll); EX.prepPoll = 0;
      toast(err.message, false);
      exLobbyFresh(60000);
      return;
    }
    if (!EX.alive) return;
    let target = bt.questions_at ? Date.parse(bt.questions_at) : exNow();
    if (target - exNow() <= 0 && r.demo) target = exNow() + 5000;
    const total = Math.max(5, Number(r.prep_seconds || 60));
    await new Promise((done) => {
      let last = -1;
      const step = () => {
        if (!EX.alive) { clearInterval(EX.prep); EX.prep = 0; done(); return; }
        const left = Math.ceil((target - exNow()) / 1000);
        if (ring) ring.style.setProperty('--p', String(Math.max(0, Math.min(1, left / total))));
        if (left <= 0) { exPut('[data-ex-prep-cd]', '0'); clearInterval(EX.prep); EX.prep = 0; done(); return; }
        exPut('[data-ex-prep-cd]', String(left));
        if (left !== last) { last = left; sfx(left <= 5 ? 'countdown_go' : 'countdown'); }
      };
      clearInterval(EX.prep); EX.prep = setInterval(step, 250); step();
    });
    clearInterval(EX.prepPoll); EX.prepPoll = 0;
    if (!EX.alive) return;
    exPut('[data-ex-prep-label]', ''); exPut('[data-ex-prep-cd]', 'GO!'); exPut('[data-ex-prep-sub]', '');
    if (ring) ring.classList.add('is-go');
    await exSleep(800);
    if (!EX.alive) return;
    let s;
    try { s = await legacy('exam_start'); }
    catch (err) { toast(err.message, false); exLobbyFresh(60000); return; }
    if (!EX.alive) return;
    EX.entering = false;
    if (!s.question) { exLobbyFresh(15000); return; }
    EX.pts = 0; sfx('start');
    exShow('play'); exQuestion(s.question);
  }

  /* ── one question ── */
  function exSegs(cur, total) {
    const box = exq('[data-ex-segs]'); if (!box) return;
    total = Math.max(0, Number(total || 0));
    if (box.childElementCount !== total) box.innerHTML = '<i></i>'.repeat(total);
    Array.from(box.children).forEach((s, i) => { s.className = i < cur ? 'done' : i === cur ? 'cur' : ''; });
  }
  function exQuestion(q) {
    if (!q) { exLoad(); return; }
    EX.q = q; EX.sel = ''; EX.locked = false; EX.lockMs = 0; EX.busy = false;
    exPut('[data-ex-qno]', 'Q ' + num(q.number) + ' / ' + num(q.total));
    exPut('[data-ex-qpts]', num(EX.pts));
    exPut('[data-ex-qtext]', q.question || '');
    exSegs(Math.max(0, Number(q.number || 1) - 1), q.total);
    const box = exq('[data-ex-choices]'), input = exq('[data-ex-input]'), reveal = exq('[data-ex-reveal]');
    if (reveal) { reveal.hidden = true; reveal.textContent = ''; }
    const mc = (q.type || 'multiple_choice') === 'multiple_choice';
    if (box) {
      box.hidden = !mc;
      box.innerHTML = mc ? Object.entries(q.choices || {}).map(([k, v]) =>
        '<button class="ex-choice" type="button" data-ex-pick="' + esc(k) + '"><i>' + esc(k) + '</i><span>' + esc(v) + '</span></button>').join('') : '';
    }
    if (input) {
      input.hidden = mc; input.disabled = false; input.value = ''; input.className = 'ex-input';
      input.placeholder = q.type === 'math' ? 'Type your answer (e.g. 42)…' : 'Type your answer…';
      input.inputMode = q.type === 'math' ? 'decimal' : 'text';
      if (!mc) setTimeout(() => { try { input.focus(); } catch (_) {} }, 60);
    }
    const lock = exq('[data-ex-lock]'); if (lock) { lock.hidden = false; lock.disabled = true; }
    const badge = exq('[data-ex-locked]'); if (badge) badge.hidden = true;
    const flash = exq('[data-ex-flash]'); if (flash) flash.hidden = true;
    const card = exq('.ex-q'); if (card) { card.classList.remove('is-in', 'is-warn'); void card.offsetWidth; card.classList.add('is-in'); }
    exTimer();
  }
  function exTimer() {
    clearInterval(EX.qTimer);
    const per = Math.max(1, Number((EX.d || {}).per_question_seconds || 10));
    EX.qStart = performance.now();
    const end = EX.qStart + per * 1000;
    const fill = exq('[data-ex-tfill]'), bar = exq('[data-ex-tbar]'), card = exq('.ex-q');
    let lastS = -1;
    const paint = () => {
      if (!EX.alive) { clearInterval(EX.qTimer); EX.qTimer = 0; return; }
      const leftMs = Math.max(0, end - performance.now());
      if (fill) fill.style.transform = 'scaleX(' + (leftMs / (per * 1000)).toFixed(4) + ')';
      const s = Math.ceil(leftMs / 1000);
      if (s !== lastS) {
        lastS = s;
        exPut('[data-ex-qsecs]', s + 's');
        const warn = s <= Math.max(3, per * 0.25);
        if (bar) bar.classList.toggle('warn', warn);
        if (card) card.classList.toggle('is-warn', warn);
        if (s <= 3 && s > 0) sfx('tick');
      }
      if (leftMs <= 0) { clearInterval(EX.qTimer); EX.qTimer = 0; exTimeUp(); }
    };
    paint(); EX.qTimer = setInterval(paint, 100);
  }
  function exLock() {
    if (EX.locked || !EX.sel || EX.busy) return;
    sfx('lock');
    EX.locked = true; EX.lockMs = Math.round(performance.now() - EX.qStart);
    const lock = exq('[data-ex-lock]'); if (lock) { lock.disabled = true; lock.hidden = true; }
    EX.el.querySelectorAll('.ex-choice').forEach((c) => c.classList.add('is-locked'));
    const input = exq('[data-ex-input]'); if (input && !input.hidden) input.disabled = true;
    const badge = exq('[data-ex-locked]'); if (badge) badge.hidden = false;
    exPut('[data-ex-locktime]', (EX.lockMs / 1000).toFixed(1) + 's');
  }
  function exFlash(text, ok, html) {
    const f = exq('[data-ex-flash]'); if (!f) return;
    if (html) f.innerHTML = text; else f.textContent = text;
    f.className = 'ex-flash ' + (ok ? 'is-ok' : 'is-bad'); f.hidden = false;
  }
  async function exTimeUp() {
    if (EX.busy || !EX.alive) return;
    EX.busy = true;
    const answer = EX.locked ? EX.sel : '';
    const per = Math.max(1, Number((EX.d || {}).per_question_seconds || 10));
    const timeMs = EX.locked ? EX.lockMs : per * 1000;
    const lock = exq('[data-ex-lock]'); if (lock) lock.disabled = true;
    EX.el.querySelectorAll('.ex-choice').forEach((c) => c.classList.add('is-locked'));
    const input = exq('[data-ex-input]'); if (input) input.disabled = true;
    let r;
    try { r = await legacy('exam_answer', { answer, time_ms: String(timeMs) }); }
    catch (err) { EX.busy = false; toast(err.message, false); await exSleep(1200); if (EX.alive) exLoad(); return; }
    if (!EX.alive) return;
    const mc = !EX.q || (EX.q.type || 'multiple_choice') === 'multiple_choice';
    if (r.correct_answer != null && r.correct_answer !== '') {
      if (mc) {
        EX.el.querySelectorAll('.ex-choice').forEach((c) => {
          c.classList.remove('is-sel');
          if (c.dataset.exPick === String(r.correct_answer)) c.classList.add('is-right');
          else if (c.dataset.exPick === answer && !r.correct) c.classList.add('is-wrong');
        });
      } else {
        if (input) input.classList.add(r.correct ? 'is-right' : 'is-wrong');
        const rev = exq('[data-ex-reveal]');
        if (rev && !r.correct) { rev.hidden = false; rev.textContent = 'Correct answer: ' + r.correct_answer; }
      }
    }
    const badge = exq('[data-ex-locked]'); if (badge) badge.hidden = true;
    if (lock) lock.hidden = true;
    if (r.correct && Number(r.points_awarded) > 0) {
      EX.pts += Number(r.points_awarded);
      sfx('correct'); setTimeout(() => sfx('coins'), 240);
      exFlash('Correct! +' + PT_ICON + num(r.points_awarded), true, true);
    } else if (r.correct) { sfx('correct'); exFlash('Correct!', true); }
    else if (!answer) { sfx('wrong'); exFlash("Time's up — no answer", false); }
    else { sfx('wrong'); exFlash('Wrong answer', false); }
    exPut('[data-ex-qpts]', num(EX.pts));
    await exSleep(1800);
    if (!EX.alive) return;
    EX.busy = false;
    if (r.finished) {
      exShow('wait');
      await exSleep(900);
      if (EX.alive) exResults(EX.batch);
    } else if (r.next_question) exQuestion(r.next_question);
    else exLoad();
  }

  /* ── results ── */
  async function exResults(batchNo) {
    const data = { exam_date: EX.date };
    if (batchNo) data.batch_no = String(batchNo);
    let r;
    try { r = await legacy('exam_results', data); }
    catch (err) { toast(err.message, false); if (EX.alive) { exShow('lobby'); exLobby(); exTickStart(); } return; }
    if (!EX.alive) return;
    EX.res = r; EX.batch = Number(r.batch_no || batchNo || 1);
    clearInterval(EX.tick); EX.tick = 0;
    exShow('result');
    const total = Math.max(1, Number(r.total || 1)), correct = Number(r.correct_count || 0);
    const pct = Math.round((correct / total) * 100);
    sfx(r.in_top3 ? 'win' : (correct > 0 ? 'reward' : 'lose'));
    if (r.in_top3 && r.reward_granted && r.my_reward) {
      setTimeout(() => { try { if (window.WaizSFX) window.WaizSFX.rewards(r.my_reward); } catch (_) {} }, 1300);
    }
    const ring = exq('[data-ex-ring]');
    if (ring) { ring.style.setProperty('--pct', '0'); requestAnimationFrame(() => requestAnimationFrame(() => ring.style.setProperty('--pct', String(pct)))); }
    exPut('[data-ex-rbatch]', 'Batch ' + EX.batch + ' results');
    exPut('[data-ex-score]', correct + '/' + total);
    exPut('[data-ex-rpts]', '+' + num(r.points_earned || 0));
    exPut('[data-ex-rrank]', r.rank ? '#' + num(r.rank) : '#—');
    exPut('[data-ex-rof]', 'of ' + num(r.total_participants || 0));
    exPut('[data-ex-rtop]', 'Top ' + num(r.percentile || 0) + '%');
    exPut('[data-ex-rtime]', exSec(r.total_time_ms));

    const top = r.top3 || [], tr = r.top_rewards || {}, me = Number(r.rank || 0);
    const t3 = exq('[data-ex-top3]');
    if (t3) t3.innerHTML = top.length ? top.map((p) => {
      const rk = Number(p.rank || 0), mine = !!r.in_top3 && rk === me;
      const bits = exPrizeBits(tr[rk] || tr[String(rk)]);
      return '<div class="ex-row r' + rk + (mine ? ' is-me' : '') + '"><i>' + rk + '</i><span class="ex-av">' + exAva(p) + '</span>' +
        '<span class="ex-row-tx"><b>' + esc(p.username || 'User') + (mine ? '<u>YOU</u>' : '') + '</b>' +
        '<small>' + num(p.correct_count) + '/' + total + ' · ' + exSec(p.total_time_ms) + '</small></span>' +
        (bits ? '<span class="ex-chips is-sm">' + bits + '</span>' : '') + '</div>';
    }).join('') : '<div class="ex-empty">No finishers yet — be the first!</div>';

    const box = exq('[data-ex-myrw]');
    if (box) {
      const show = !!(r.in_top3 && r.my_reward);
      box.hidden = !show;
      if (show) {
        const t = r.my_reward;
        exPut('[data-ex-myrw-title]', 'Your Top-' + me + ' reward');
        const grid = exq('[data-ex-myrw-grid]');
        if (grid) grid.innerHTML = [[t.points, 'Points', '<img src="' + ICON + 'point.webp" alt="">'], [t.xp, 'XP', EX_BOLT], [t.wc, 'Waiz Cash', '<img src="' + ICON + 'waizcash.webp" alt="">']]
          .map(([v, l, art]) => '<span class="' + (Number(v) > 0 ? '' : 'is-zero') + '">' + art + '<b>' + (Number(v) > 0 ? '+' + num(v) : '—') + '</b><small>' + l + '</small></span>').join('');
        exPut('[data-ex-myrw-note]', r.reward_granted
          ? 'Reward credited to your account — congratulations!'
          : 'You are in the Top 3! Your reward is credited automatically after the exam closes tonight.');
      }
    }
    exTiers();
  }
  /* The dashboard's score-reward tiers: min–max correct → points / XP / Waiz
     Cash, claimed once per completed attempt through exam_claim_rewards. */
  async function exTiers() {
    const card = exq('[data-ex-tiers]'); if (!card) return;
    const r = await nlPost('exam_tiers', { exam_date: EX.date, batch_no: String(EX.batch || 0) });
    if (!EX.alive) return;
    const tiers = (r && r.ok && r.tiers) || [];
    card.hidden = !tiers.length;
    if (!tiers.length) return;
    const correct = Number((EX.res || {}).correct_count != null ? EX.res.correct_count : r.correct || 0);
    let match = null;
    tiers.forEach((t) => { if (correct >= t.min && correct <= t.max && (!match || t.min > match.min)) match = t; });
    const list = exq('[data-ex-tier-list]');
    if (list) list.innerHTML = tiers.map((t) =>
      '<div class="ex-tier' + (t === match ? ' is-me' : '') + '"><b>' + num(t.min) + '–' + num(t.max) + '</b>' +
      '<span class="ex-tier-tx">' + (t.label ? '<small>' + esc(t.label) + '</small>' : '') + '<span class="ex-chips is-sm">' + (exPrizeBits(t) || '<span>—</span>') + '</span></span>' +
      (t === match ? '<em>' + (r.claimed ? '✓' : 'You') + '</em>' : '') + '</div>').join('');
    const btn = exq('[data-ex-claim]');
    if (btn) {
      btn.hidden = !match || !r.completed;
      btn.disabled = !!r.claimed;
      btn.textContent = r.claimed ? '✓ Score reward claimed' : 'Claim ' + (match && match.label ? match.label : 'score reward');
    }
  }

  /* ── exam chat ── */
  function exChatPaint(msgs) {
    const box = exq('[data-ex-chat-msgs]'); if (!box) return;
    const near = box.scrollHeight - box.scrollTop - box.clientHeight < 48;
    box.innerHTML = msgs.length ? msgs.map((m) =>
      '<div class="ex-msg"><span class="ex-msg-h"><b>' + esc(m.username || 'User') + '</b><small>' + esc(String(m.created_at || '').slice(11, 16)) + '</small></span>' +
      '<span>' + esc(m.message || '') + '</span></div>').join('') : '<div class="ex-empty">No messages yet</div>';
    if (near || !box.dataset.seen) { box.scrollTop = box.scrollHeight; box.dataset.seen = '1'; }
    exPut('[data-ex-chat-count]', msgs.length ? num(msgs.length) : '');
  }
  function exChatState(r) {
    exChatPaint(r.messages || []);
    const open = !!r.chat_open, muted = !!r.muted, w = Number(r.warnings || 0);
    const set = (s, hide) => { const n = exq(s); if (n) n.hidden = hide; };
    set('[data-ex-chat-muted]', !muted);
    set('[data-ex-chat-closed]', open || muted);
    set('[data-ex-chat-form]', muted || !open);
    set('[data-ex-chat-warn]', muted || w <= 0);
    exPut('[data-ex-chat-warn]', 'Warnings: ' + w + '/3 · 3 violations suspend chat for today');
  }
  async function exChat() {
    const wrap = exq('[data-ex-chat]'); if (!wrap) return;
    let r;
    try { r = await legacy('exam_chat_state'); } catch (_) { wrap.hidden = true; return; }
    if (!EX.alive) return;
    wrap.hidden = false;
    exChatState(r);
    clearInterval(EX.chatPoll);
    EX.chatPoll = setInterval(async () => {
      if (!EX.alive || EX.view !== 'lobby') return;
      try { const s = await legacy('exam_chat_state'); if (EX.alive) exChatState(s); } catch (_) {}
    }, 8000);
  }

  if (EX.el) {
    EX.el.addEventListener('sheet:open', () => { EX.alive = true; EX.hold = 0; exShow('lobby'); exLoad(); });
    // Leaving the sheet stops every clock; reopening resumes from the server.
    new MutationObserver(() => {
      if (EX.alive && !EX.el.classList.contains('open') && !EX.el.classList.contains('stacked')) exStop();
    }).observe(EX.el, { attributes: true, attributeFilter: ['class'] });

    EX.el.addEventListener('click', async (e) => {
      const t = e.target;
      const pick = t.closest('[data-ex-pick]');
      if (pick) {
        if (EX.locked || EX.busy) return;
        EX.sel = pick.dataset.exPick;
        EX.el.querySelectorAll('.ex-choice').forEach((c) => c.classList.toggle('is-sel', c === pick));
        const l = exq('[data-ex-lock]'); if (l) l.disabled = false;
        return;
      }
      if (t.closest('[data-ex-lock]')) { exLock(); return; }
      const jb = t.closest('[data-ex-join]');
      if (jb) { exJoin(Number(jb.dataset.exJoin), jb); return; }
      if (t.closest('[data-ex-primary]')) {
        switch (EX.mode) {
          case 'resume': case 'take': EX.hold = 0; EX.entering = true; exEnter(); break;
          case 'results': exResults(); break;
          case 'join1': exJoin(1, t.closest('[data-ex-primary]')); break;
          case 'join2': exJoin(2, t.closest('[data-ex-primary]')); break;
          case 'people': exPeople(exMine()); break;
        }
        return;
      }
      const jr = t.closest('[data-ex-joined]');
      if (jr) { exPeople(Number(jr.dataset.batch)); return; }
      if (t.closest('[data-ex-people]')) { exPeople(exMine()); return; }
      if (t.closest('[data-ex-scores]')) { sheet.open('sheetExamScores'); exScores(EX.batch || exMine() || 1); return; }
      if (t.closest('[data-ex-chat-toggle]')) {
        const body = exq('[data-ex-chat-body]');
        if (body) {
          body.hidden = !body.hidden;
          exPut('[data-ex-chat-lbl]', body.hidden ? 'Open' : 'Close');
          const msgs = exq('[data-ex-chat-msgs]'); if (msgs && !body.hidden) msgs.scrollTop = msgs.scrollHeight;
        }
        return;
      }
      if (t.closest('[data-ex-tolobby]')) { exShow('lobby'); exLoad(); return; }
      if (t.closest('[data-ex-demo-reset]')) {
        try { const r = await legacy('exam_demo_reset'); toast(r.msg || 'Attempt reset.'); }
        catch (err) { toast(err.message, false); }
        EX.hold = 0; exShow('lobby'); exLoad();
        return;
      }
      const claim = t.closest('[data-ex-claim]');
      if (claim && !claim.disabled) {
        claim.disabled = true;
        const msg = exq('[data-ex-claim-msg]');
        try {
          const r = await legacy('exam_claim_rewards', { exam_date: EX.date, batch_no: String(EX.batch || 0) });
          note(msg, r.msg || 'Rewards claimed!', true);
          if (r.rewards) { sfx(null, { points: r.rewards.points, xp: r.rewards.xp, waiz_cash: r.rewards.waizcash }); refresh(); }
        } catch (err) { note(msg, err.message, false); }
        exTiers();
      }
    });
    EX.el.addEventListener('input', (e) => {
      if (!e.target.matches('[data-ex-input]') || EX.locked) return;
      EX.sel = e.target.value.trim();
      const l = exq('[data-ex-lock]'); if (l) l.disabled = EX.sel === '';
    });
    EX.el.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && e.target.matches('[data-ex-input]')) { e.preventDefault(); exLock(); }
    });
    EX.el.addEventListener('submit', async (e) => {
      const form = e.target.closest('[data-ex-chat-form]'); if (!form) return;
      e.preventDefault();
      const input = form.querySelector('[data-ex-chat-input]');
      const text = String(input.value || '').trim();
      if (!text) return;
      input.value = '';
      try {
        const r = await legacy('exam_chat_send', { message: text });
        exChatPaint(r.messages || []);
        const box = exq('[data-ex-chat-msgs]'); if (box) box.scrollTop = box.scrollHeight;
      } catch (err) {
        const warn = exq('[data-ex-chat-warn]');
        if (warn) { warn.hidden = false; warn.textContent = err.message; }
        if (err.payload && err.payload.muted) exChatState({ messages: [], muted: true, chat_open: true });
        legacy('exam_chat_state').then(exChatState).catch(() => {});
      }
    });
  }
  /* Back during a question: the exam keeps running server-side, so the first
     tap warns and only a second tap within 3 seconds leaves. */
  document.addEventListener('click', (e) => {
    const c = e.target.closest('[data-sheet-close]');
    if (!c || !EX.el || !EX.el.contains(c) || EX.view !== 'play') return;
    if (Date.now() - EX.backArm < 3000) return;
    EX.backArm = Date.now();
    e.preventDefault(); e.stopImmediatePropagation();
    toast('The exam keeps running. Tap Back again to leave.');
  }, true);
  if (EXS) {
    EXS.addEventListener('click', (e) => {
      const tab = e.target.closest('[data-exs-tab]');
      if (tab) exScores(tab.dataset.exsTab);
    });
  }
  /* ── season task ──────────────────────────────────────────────────────────
     season_task_state -> {tasks[{key, title, sub, progress, target, unit, done,
     (exam: exam_done, rank_qualifies, source)}], all_done, claimed, reward_wc,
     reward_wc_label, season_locked, season_start_ts, server_ts}. */
  const compact = (n) => {
    n = Number(n || 0);
    if (n >= 1000000) return (Math.round(n / 100000) / 10) + 'M';
    if (n >= 1000) return (Math.round(n / 100) / 10) + 'k';
    return String(n);
  };
  function ssRender(el, d) {
    const wc = Number(d.reward_wc || 0);
    const money = String(d.reward_wc_label || '').replace(/^≈\s*/, '');
    const put = (s, v) => { const n = el.querySelector(s); if (n) n.textContent = v; };
    put('[data-ss-reward]', '+' + num(wc));
    put('[data-ss-money]', money ? '≈ ' + money : '');

    const lock = el.querySelector('[data-ss-lock]');
    const locked = !!d.season_locked;
    if (lock) {
      lock.hidden = !locked;
      if (locked) {
        const left = Math.max(0, Number(d.season_start_ts || 0) - Number(d.server_ts || 0));
        const dd = Math.floor(left / 86400), hh = Math.floor(left % 86400 / 3600);
        lock.textContent = 'The season starts in ' + (dd ? dd + 'd ' : '') + hh + 'h';
      }
    }

    const box = el.querySelector('[data-ss-tasks]');
    if (box) {
      const tasks = [...(d.tasks || []), ...(d.optional_tasks || [])];
      box.innerHTML = tasks.map((tk) => {
        const p = Number(tk.progress || 0), tg = Math.max(1, Number(tk.target || 1));
        const pct = Math.min(100, Math.round((p / tg) * 100));
        const count = tk.unit === 'pts' ? compact(p) + ' / ' + compact(tg) : p + ' / ' + tg + ' ×';
        if (tk.key === 'exam') {
          const examMet = !!tk.exam_done || tk.source === 'exam';
          const rankMet = !!tk.rank_qualifies || tk.source === 'rank';
          return '<div class="ss-task' + (tk.done ? ' is-done' : '') + '">' +
            '<div class="ss-task-top"><b>' + esc(tk.title) + '</b>' + (tk.done ? '<em>✓</em>' : '') + '</div>' +
            (tk.sub ? '<small>' + esc(tk.sub) + '</small>' : '') +
            '<div class="ss-routes">' +
              '<button class="ss-route' + (examMet ? ' is-met' : '') + '" type="button" data-sheet="sheetExam">' +
                '<img src="' + ICON + 'exam.webp" alt="">Exam</button>' +
              '<span class="ss-or">OR</span>' +
              '<button class="ss-route' + (rankMet ? ' is-met' : '') + '" type="button" data-ss-top100>' +
                '<img src="' + ICON + 'ranking.webp" alt="">Top 30</button>' +
            '</div></div>';
        }
        // Each unfinished task routes to the screen where it is earned.
        const ROUTE = { correct: ['sheetQuiz', t('wk.play', 'Play quiz')], mission: ['sheetDaily', t('wk.mission', 'Open mission')], points: ['sheetEarn', t('wk.earn', 'Earn points')], bonus_tasks: ['sheetDaily', t('wk.opentasks', 'Open tasks')], invite: ['sheetInvite','Invite'] }[tk.key];
        return '<div class="ss-task' + (tk.done ? ' is-done' : '') + '">' +
          '<div class="ss-task-top"><b>' + esc(tk.title) + '</b>' + ((tk.optional || tk.key === 'invite' || tk.metric === 'invites') ? '<span class="ss-optional">OPTIONAL</span>' : '') + '<em>' + esc(count) + '</em></div>' +
          (tk.sub ? '<small>' + esc(tk.sub) + '</small>' : '') +
          '<div class="bar"><i style="width:' + pct + '%"></i></div>' +
          (tk.optional && tk.done ? '<span class="ss-task-check" aria-label="Complete">✓</span>' : (!tk.done && !locked && ROUTE ? '<button class="ss-go" type="button" data-sheet="' + ROUTE[0] + '">' + esc(ROUTE[1]) + ' ›</button>' : '')) +
          '</div>';
      }).join('');
    }

    const btn = el.querySelector('[data-ss-claim]');
    if (btn) {
      btn.disabled = locked || !d.all_done || !!d.claimed;
      btn.textContent = d.claimed ? '✓ Claimed this week'
        : 'Claim ' + num(wc) + ' Waiz Cash' + (money ? ' (≈ ' + money + ')' : '');
    }
    ssExtras(el, d);
  }
  /* The week ends at the next Monday 00:00 in Manila (week_start + 7 days). */
  function wkEndMs(d) {
    const start = Date.parse(String((d && d.week_start) || '') + 'T00:00:00+08:00');
    return Number.isFinite(start) ? start + 7 * 86400000 : 0;
  }
  function wkFmt(s) {
    const dd = Math.floor(s / 86400), hh = Math.floor((s % 86400) / 3600), mm = Math.floor((s % 3600) / 60), sc = s % 60;
    return dd > 0 ? dd + 'd ' + hh + 'h ' + String(mm).padStart(2, '0') + 'm'
      : String(hh).padStart(2, '0') + ':' + String(mm).padStart(2, '0') + ':' + String(sc).padStart(2, '0');
  }
  const SS = { timer: 0, prevDone: {} };
  const WK_CLOCK = '<svg class="ex-ic" viewBox="0 0 24 24"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9.5 2.5h5"/></svg>';
  function ssExtras(el, d) {
    const card = el.querySelector('.wk-card'); if (!card) return;
    const tasks = [...(d.tasks || []), ...(d.optional_tasks || [])];
    const required = tasks.filter((t) => !t.optional), done = required.filter((t) => t.done).length, total = required.length;
    const ring = el.querySelector('[data-ss-ring]'); if (ring) ring.style.setProperty('--p', String(total ? done / total : 0));
    const dn = el.querySelector('[data-ss-done]'); if (dn) dn.textContent = done + '/' + total;
    card.classList.toggle('is-claimable', !!(d.all_done && !d.claimed && !d.season_locked));
    card.classList.toggle('is-claimed', !!d.claimed);
    el.querySelectorAll('.ss-task').forEach((row, i) => {
      const t = tasks[i];
      if (t && t.done && SS.prevDone[t.key] === false) row.classList.add('is-new-done');
    });
    tasks.forEach((t) => { SS.prevDone[t.key] = !!t.done; });
    const skew = Date.now() - Number(d.server_ts || 0) * 1000;
    const cd = el.querySelector('[data-ss-cd]');
    clearInterval(SS.timer);
    if (!cd || d.season_locked || !wkEndMs(d)) { if (cd) cd.hidden = true; return; }
    cd.hidden = false;
    const tick = () => {
      if (!el.classList.contains('open') && !el.classList.contains('stacked')) { clearInterval(SS.timer); return; }
      const left = Math.max(0, Math.floor((wkEndMs(d) - (Date.now() - skew)) / 1000));
      cd.innerHTML = WK_CLOCK + (d.claimed ? 'New tasks in ' : 'Ends in ') + wkFmt(left);
    };
    tick(); SS.timer = setInterval(tick, 1000);
  }
  function wkBurst(el) {
    const host = el.querySelector('[data-ss-burst]'); if (!host) return;
    const colors = ['#34D399', '#FBBF24', '#60A5FA', '#F472B6', '#A78BFA'];
    host.innerHTML = Array.from({ length: 24 }, (_, i) => {
      const a = (i / 24) * Math.PI * 2, r = 70 + Math.random() * 70;
      return '<i style="--c:' + colors[i % colors.length] + ';--x:' + Math.round(Math.cos(a) * r) + 'px;--y:' + Math.round(Math.sin(a) * r - 50) + 'px"></i>';
    }).join('');
    setTimeout(() => { host.innerHTML = ''; }, 1300);
  }
  // Refetch on every open, so a task finished since the last look shows as done.
  const ssSheet = document.getElementById('sheetSeason');
  if (ssSheet) {
    ssSheet.addEventListener('sheet:open', () => { delete ssSheet.dataset.loaded; });
    // Back from Quiz / Daily Mission / Earn: repaint the progress just earned.
    let ssWasStacked = false;
    new MutationObserver(() => {
      const st = ssSheet.classList.contains('stacked'), op = ssSheet.classList.contains('open');
      if (ssWasStacked && op) legacy('season_task_state').then((s) => ssRender(ssSheet, s)).catch(() => {});
      ssWasStacked = st;
    }).observe(ssSheet, { attributes: true, attributeFilter: ['class'] });
  }
  onLoad('sheetSeason', 'season_task_state', ssRender);

  document.addEventListener('click', async (e) => {
    if (e.target.closest('[data-ss-top100]')) {
      // Rankings is already underneath Season Task; return to it rather than
      // stacking a second copy of the same sheet.
      const rk = document.getElementById('sheetRanking');
      if (rk && rk.classList.contains('stacked')) sheet.back();
      else sheet.open('sheetRanking');
      // The Top 30 alternative belongs only to the Weekly Task (2026-11-15: it was Top 100). Select the
      // Weekly board, reveal ranks 11–30 and bring the whole Top 30 into view.
      setTimeout(() => {
        const tab = document.querySelector('[data-lr-tab="weekly"]');
        if (tab) tab.click();
        setTimeout(() => {
          const more = document.querySelector('[data-lr-top30]');
          if (more) { more.open = true; more.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        }, 350);
      }, 100);
      return;
    }
    const b = e.target.closest('[data-ss-claim]');
    if (!b || b.disabled) return;
    const el = document.getElementById('sheetSeason');
    const msg = el.querySelector('[data-ss-msg]');
    b.disabled = true;
    try {
      const r = await legacy('claim_season_task');
      sfx(null, { waiz_cash: 1 });
      wkBurst(el);
      note(msg, r.msg || 'Season reward claimed.', true);
      ssRender(el, r.tasks ? r : await legacy('season_task_state'));
      refresh();
    } catch (err) {
      note(msg, err.message, false);
      b.disabled = false;
    }
  });

  /* ── redeem ───────────────────────────────────────────────────────────────
     The old modalRedeem: amount → Gross / Fee 3% / You receive (the server's
     own formula: gross = points ÷ points_per_unit, fee = 3% rounded to cents),
     a wallet picker, and only the fields the chosen method needs. redeem
     re-validates everything (region methods, limits, account format, one
     account per user) and save_wallet=1 remembers it, as the old modal did. */
  const RD = { el: document.getElementById('sheetRedeem'), method: '', wallets: {}, bal: 0, touched: false };
  const rdq = (s) => (RD.el ? RD.el.querySelector(s) : null);
  const rdPut = (s, v) => { const n = rdq(s); if (n) n.textContent = v; };
  const RD_FIELD = { email: ' email', ph_mobile: ' number', crypto: ' wallet address' };
  const rdMoney = (v) => {
    const d = RD.el?.dataset || {}, sym = d.rdSym || '₱', gap = d.rdSpace === '1' ? ' ' : '';
    const digits = Math.max(2, Math.min(6, Number(d.rdDec) || 2));
    const num = Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: digits });
    return d.rdPos === 'after' ? num + gap + sym : sym + gap + num;
  };
  function rdCalc() {
    if (!RD.el) return;
    const ppu = Math.max(0.000001, Number(RD.el.dataset.rdPpu || 1000));
    const min = Number(RD.el.dataset.rdMin || 0), max = Number(RD.el.dataset.rdMax || 0);
    const raw = String(rdq('#rdAmount').value || '').trim();
    const amt = Math.floor(Number(raw) || 0);
    const gross = Math.round((Math.max(0, amt) / ppu) * 100) / 100;
    const fee = Math.round(gross * 3) / 100;
    const net = Math.round((gross - fee) * 100) / 100;
    rdPut('[data-rd-gross]', rdMoney(gross));
    rdPut('[data-rd-fee]', (fee > 0 ? '−' : '') + rdMoney(fee));
    rdPut('[data-rd-net]', rdMoney(net));
    let hint, state = '';
    if (!raw) hint = 'Enter at least ' + num(min) + ' points';
    else if (amt < min) { hint = 'Minimum is ' + num(min) + ' points'; state = 'bad'; }
    else if (max > 0 && amt > max) { hint = 'Maximum is ' + num(max) + ' points per withdrawal'; state = 'bad'; }
    else if (amt > RD.bal) { hint = 'You have ' + num(RD.bal) + ' points'; state = 'bad'; }
    else { hint = rdMoney(net) + ' goes to your ' + (RD.method || 'wallet') + ' after the 3% fee'; state = 'ok'; }
    const h = rdq('[data-rd-hint]');
    if (h) { h.textContent = hint; h.className = 'rd-hint' + (state ? ' is-' + state : ''); }
    const name = rdq('#rdName').value.trim(), acc = rdq('#rdAccount').value.trim();
    const qrMode = !!(RD.qr && RD.qr.mode() === 'qr'), dest = qrMode ? RD.qr.hasImage() : !!acc;
    const go = rdq('#rdGo');
    if (!go || go.dataset.busy) return;
    const ready = state === 'ok' && RD.method && name && dest;
    go.disabled = !ready;
    go.textContent = RD.bal < min ? 'Need ' + num(min - RD.bal) + ' more points'
      : !raw ? 'Enter an amount'
      : state === 'bad' ? 'Check the amount'
      : !RD.method ? 'Choose a wallet'
      : !name || !dest ? (qrMode ? 'Add your ' + RD.method + ' QR' : 'Add your ' + RD.method + ' details')
      : 'Redeem ' + rdMoney(net);
  }
  function rdPick(method) {
    if (!RD.el) return;
    const all = [...RD.el.querySelectorAll('[data-rd-method]')];
    const btn = all.find((b) => b.dataset.rdMethod === method) || all[0];
    if (!btn) return;
    RD.method = btn.dataset.rdMethod;
    all.forEach((b) => { const on = b === btn; b.classList.toggle('on', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
    const type = btn.dataset.type || '';
    rdPut('[data-rd-acc-lbl]', RD.method + (RD_FIELD[type] || ' account'));
    const acc = rdq('#rdAccount');
    acc.type = type === 'email' ? 'email' : type === 'ph_mobile' ? 'tel' : 'text';
    acc.inputMode = type === 'email' ? 'email' : type === 'ph_mobile' ? 'numeric' : 'text';
    acc.maxLength = type === 'ph_mobile' ? 11 : type === 'email' ? 190 : 128;
    acc.placeholder = btn.dataset.hint || '';
    const saved = RD.wallets[RD.method] || {};
    rdq('#rdName').value = saved.name || '';
    acc.value = saved.mode === 'qr' ? '' : (saved.number || '');
    const chip = rdq('[data-rd-saved]'); if (chip) chip.hidden = !saved.number;
    // Account details or a QR code (2026-10-22).
    const qrHost = rdq('[data-rd-qr]'), accBox = rdq('[data-rd-accf]');
    if (qrHost && window.WaizPayoutQr) {
      qrHost.innerHTML = WaizPayoutQr.switchHtml(saved.mode === 'qr' ? 'qr' : 'details', { details: 'Account details', qr: 'QR code' })
        + WaizPayoutQr.boxHtml({ url: saved.qr || '', hidden: saved.mode !== 'qr', title: 'Upload your ' + RD.method + ' QR', hint: 'A clear screenshot of the QR your ' + RD.method + ' app shows for receiving money.' });
      RD.qr = WaizPayoutQr.bind(qrHost, { onMode: (m) => { if (accBox) accBox.hidden = m === 'qr'; RD.touched = true; rdCalc(); }, onImage: () => { RD.touched = true; rdCalc(); } });
    }
    rdCalc();
  }
  if (RD.el) {
    RD.bal = Number(RD.el.dataset.rdBal || 0);
    RD.el.addEventListener('sheet:open', async () => {
      const msg = rdq('[data-rd-msg]'); if (msg) { msg.textContent = ''; msg.className = 'form-note'; }
      RD.touched = false;
      rdPick(RD.method);
      const [w, snap] = await Promise.all([legacy('get_wallet').catch(() => null), nlPost('snapshot')]);
      if (snap && snap.ok) { RD.bal = Number(snap.points || 0); rdPut('[data-rd-balv]', num(RD.bal)); }
      RD.wallets = (w && w.wallets) || {};
      // A method the player already tapped (or details already typed) wins over the saved default.
      if (RD.touched) {
        const saved = RD.wallets[RD.method] || {};
        if (!rdq('#rdName').value.trim() && !rdq('#rdAccount').value.trim() && saved.number) rdPick(RD.method);
        else rdCalc();
        return;
      }
      const has = (m) => !!RD.el.querySelector('[data-rd-method="' + m + '"]');
      let pick = w && w.method && has(w.method) ? w.method : '';
      if (!pick) pick = Object.keys(RD.wallets).find((m) => RD.wallets[m] && RD.wallets[m].number && has(m)) || '';
      rdPick(pick);
    });
    RD.el.addEventListener('input', (e) => {
      if (!e.target.matches('#rdAmount, #rdName, #rdAccount')) return;
      if (e.target.id !== 'rdAmount') RD.touched = true;
      rdCalc();
    });
    RD.el.addEventListener('click', async (e) => {
      const m = e.target.closest('[data-rd-method]');
      if (m) { RD.touched = true; rdPick(m.dataset.rdMethod); return; }
      const f = e.target.closest('[data-rd-fill]');
      if (f) {
        const min = Number(RD.el.dataset.rdMin || 0), max = Number(RD.el.dataset.rdMax || 0);
        const cap = max > 0 ? Math.min(RD.bal, max) : RD.bal;
        rdq('#rdAmount').value = String(f.dataset.rdFill === 'min' ? min : Math.max(min, Math.floor(cap)));
        rdCalc();
        return;
      }
      const go = e.target.closest('#rdGo');
      if (!go || go.disabled) return;
      const msg = rdq('[data-rd-msg]');
      const amount = Math.floor(Number(rdq('#rdAmount').value || 0));
      const accName = rdq('#rdName').value.trim(), accNumber = rdq('#rdAccount').value.trim();
      // One last look before anything is held (2026-10-21): the amount, the fee, what arrives, where it goes,
      // and what happens next — the same numbers the server will use.
      {
        const ppu = Math.max(0.000001, Number(RD.el.dataset.rdPpu || 1000));
        const gross = Math.round((amount / ppu) * 100) / 100, fee = Math.round(gross * 3) / 100, net = Math.round((gross - fee) * 100) / 100;
        const tail = accNumber.replace(/\s+/g, '');
        const masked = RD.qr && RD.qr.mode() === 'qr' ? 'QR code' : (tail.length > 4 ? '•••• ' + tail.slice(-4) : tail);
        const text = 'Confirm your withdrawal\n\n' +
          'Request: ' + num(amount) + ' points = ' + rdMoney(gross) + '\n' +
          'Fee (3%): −' + rdMoney(fee) + '\n' +
          'You receive: ' + rdMoney(net) + '\n' +
          'To: ' + (RD.method || 'wallet') + ' ' + masked + ' (' + accName + ')\n\n' +
          'Next: your points are held while the Waiz Earn team reviews the request by hand. When it is sent you will see the payment reference in Withdrawal history. You never pay anything to receive it.';
        if (!(await window.nlAsk(text, { ok: 'Request withdrawal' }))) return;
      }
      go.dataset.busy = '1'; go.disabled = true; go.textContent = 'Sending request…';
      try {
        const qrMode = !!(RD.qr && RD.qr.mode() === 'qr'), qrImage = qrMode ? RD.qr.image() : '';
        const r = await legacy('redeem', Object.assign({ amount: String(amount), method: RD.method, acc_name: accName, acc_number: qrMode ? '' : accNumber, save_wallet: '1' },
          qrMode ? { payout_mode: 'qr', qr_image: qrImage } : {}));
        note(msg, r.msg || 'Payout requested. You will be notified once it is reviewed.', true);
        sfx('cash');
        RD.bal = r.new_points != null ? Number(r.new_points) : Math.max(0, RD.bal - amount);
        rdPut('[data-rd-balv]', num(RD.bal));
        RD.wallets[RD.method] = qrMode ? { name: accName, number: 'QR', mode: 'qr', qr: qrImage || (RD.wallets[RD.method] || {}).qr || '' } : { name: accName, number: accNumber, mode: 'details', qr: '' };
        rdq('#rdAmount').value = '';
        refresh(); stale('sheetRedeemTx'); stale('sheetWallet');
      } catch (err) { note(msg, err.message, false); }
      delete go.dataset.busy;
      rdCalc();
    });
  }

  /* ── my points: live balance, payout goal, recent activity ────────────── */
  const PT = document.getElementById('sheetPoints');
  const PT_UP = '<svg viewBox="0 0 24 24"><path d="M12 19V5M6 11l6-6 6 6"/></svg>';
  const PT_DOWN = '<svg viewBox="0 0 24 24"><path d="M12 5v14M6 13l6 6 6-6"/></svg>';
  const ptWhen = (s) => {
    const d = new Date(String(s || '').replace(' ', 'T'));
    return isNaN(d) ? String(s || '').slice(0, 16)
      : d.toLocaleDateString((document.documentElement.lang || undefined), { month: 'short', day: 'numeric' }) + ' · ' + d.toLocaleTimeString((document.documentElement.lang || undefined), { hour: 'numeric', minute: '2-digit' });
  };
  function ptGoal(points) {
    if (!PT) return;
    const min = Number(PT.dataset.ptMin || 0), p = Number(points || 0);
    const pct = min > 0 ? Math.max(0, Math.min(100, Math.floor((p / min) * 100))) : 100, ready = p >= min;
    const put = (s, v) => { const n = PT.querySelector(s); if (n) n.textContent = v; };
    put('#pointsBig', num(p));
    put('[data-pt-goal-lbl]', ready ? 'Ready to redeem' : 'Next payout');
    put('[data-pt-goal-pct]', pct + '%');
    put('[data-pt-goal-sub]', ready ? 'Your balance clears the ' + num(min) + '-point minimum.' : num(min - p) + ' more points to reach ' + num(min));
    const bar = PT.querySelector('[data-pt-goal-bar]'); if (bar) bar.style.width = pct + '%';
    const goal = PT.querySelector('[data-pt-goal]'); if (goal) goal.classList.toggle('is-ready', ready);
  }
  let ptHoldTimer = 0;
  function ptHold(state) {
    if (!PT || !state) return;
    const box = PT.querySelector('[data-pt-hold]'); if (!box) return;
    const held = Math.max(0, Number(state.held_points || 0));
    box.hidden = held <= 0;
    PT.querySelector('[data-pt-hold-amount]')?.replaceChildren(document.createTextNode(num(held)));
    const ad = PT.querySelector('[data-pt-hold-ad]'), adCount = PT.querySelector('[data-pt-hold-ad-count]');
    const adStatus = PT.querySelector('[data-pt-hold-ad-status]'), cap = PT.querySelector('[data-pt-hold-cap]');
    const mission = PT.querySelector('[data-pt-hold-mission]'), missionStatus = PT.querySelector('[data-pt-hold-mission-status]');
    if (adCount) adCount.textContent = Number(state.ads_today || 0) + '/' + Number(state.ads_limit || 3);
    // What one release pays comes from the dashboard (2026-11-30), never a fixed number.
    const relM = PT.querySelector('[data-pt-hold-r-mission]'), relA = PT.querySelector('[data-pt-hold-r-ad]');
    if (relM && state.release_mission != null) relM.textContent = '+' + num(Number(state.release_mission || 0));
    if (relA && state.release_ad != null) relA.textContent = '+' + num(Number(state.release_ad || 0));
    if (cap) cap.textContent = Number(state.total_today || 0) + '/' + Number(state.total_limit || 5) + ' today';
    if (mission) { mission.disabled = !!state.mission_done; mission.textContent = state.mission_done ? 'Done' : 'Open'; }
    if (missionStatus) missionStatus.textContent = state.mission_done ? 'Released today' : 'Once daily';
    if (ptHoldTimer) clearInterval(ptHoldTimer);
    let left = Math.max(0, Number(state.ad_cooldown_seconds || 0));
    const paint = () => {
      if (!ad) return;
      const wait = left > 0;
      ad.disabled = !state.ad_available || wait;
      ad.firstChild.textContent = wait ? 'Next ad in ' + Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0') + ' ' : 'Watch ad ';
      // The button itself shows the countdown; the line below only speaks when there is something else to say.
      if (adStatus && (wait || !state.ad_available || /^Next in /.test(adStatus.textContent))) adStatus.textContent = wait ? '' : state.ad_available ? '' : 'Limit reached';
    };
    paint();
    if (left > 0) ptHoldTimer = setInterval(() => {
      left = Math.max(0, left - 1);
      paint();
      if (left === 0) {
        clearInterval(ptHoldTimer); ptHoldTimer = 0;
        nlPost('snapshot').then((s) => { if (s?.ok) { ptGoal(s.points); ptHold(s.points_hold); } }).catch(() => {});
      }
    }, 1000);
  }
  const ptRow = (label, when, n, text) => {
    const up = n >= 0;
    return '<div class="pt-row"><span class="pt-row-ic ' + (up ? 'is-up' : 'is-down') + '">' + (up ? PT_UP : PT_DOWN) + '</span>' +
      '<span class="pt-row-tx"><b>' + esc(label) + '</b><small>' + esc(when) + '</small></span>' +
      '<b class="pt-row-n ' + (up ? 'is-up' : 'is-down') + '">' + (up ? '+' : '−') + text + '</b></div>';
  };
  if (PT) {
    PT.addEventListener('sheet:open', async () => {
      nlPost('snapshot').then((s) => {
        if (!s || !s.ok) return;
        ptGoal(s.points);
        ptHold(s.points_hold);
        const m = PT.querySelector('[data-pt-money]'); if (m && s.points_money) m.textContent = '≈ ' + s.points_money;
      });
      const feed = PT.querySelector('[data-pt-feed]'); if (!feed) return;
      try {
        const d = await legacy('get_earnings_record');
        const rows = (d.points || []).slice(0, 5);
        feed.innerHTML = rows.length ? rows.map((r) => {
          const n = Number(r.points || 0), st = String(r.status || '').toLowerCase();
          return ptRow(r.source || 'Activity', ptWhen(r.created_at) + (st && !['success', 'completed', 'approved'].includes(st) ? ' · ' + st : ''), n, num(Math.abs(n)));
        }).join('') : '<div class="pt-empty">No points activity yet — take a quiz to start.</div>';
      } catch (err) { feed.innerHTML = '<div class="pt-empty">' + esc(err.message) + '</div>'; }
    });
    document.addEventListener('waiz:bonus-complete', () => {
      nlPost('snapshot').then(s => { if (s?.ok) { ptGoal(s.points); ptHold(s.points_hold); } }).catch(() => {});
    });
    PT.querySelector('[data-pt-hold-ad]')?.addEventListener('click', async (event) => {
      const button = event.currentTarget, status = PT.querySelector('[data-pt-hold-ad-status]');
      if (button.disabled || typeof window.nlClaimWithAd !== 'function') return;
      button.disabled = true; if (status) status.textContent = 'Preparing your rewarded ad…';
      try {
        await window.nlClaimWithAd('points_hold_ad', {}, 'points_hold_ad', {rewardLabel:'Release held points'});
        const s = await nlPost('snapshot'); if (s?.ok) { ptGoal(s.points); ptHold(s.points_hold); }
        if (status) status.textContent = 'Released';
      } catch (error) {
        const s = await nlPost('snapshot'); if (s?.ok) ptHold(s.points_hold);
        if (status) status.textContent = error.message || 'The rewarded ad could not be completed.';
      }
    });
  }

  /* ── quiz cash bonus ──────────────────────────────────────────────────────
     quiz_cash_bonus_state -> {enabled, logged_in, stage, amount, required,
     progress, claimable, complete, display_amount, tiers[{amount, required,
     display_amount}]}. Three sequential cash tasks, set in the dashboard; the
     withdrawal answers with a fresh `state` whether it succeeds or refuses. */
  function qcbRender(host, d) {
    if (!host) return;
    if (!d || !d.enabled || !d.logged_in) { host.hidden = true; host.innerHTML = ''; return; }
    host.hidden = false;
    const stage = Number(d.stage || 1);
    const tiers = d.tiers || [];
    const tierRow = '<div class="qcb-tiers">' + tiers.map((tr, i) =>
      '<span class="qcb-tier' + (d.complete || i + 1 < stage ? ' done' : i + 1 === stage ? ' on' : '') + '">' +
        '<b>' + esc(tr.display_amount || '') + '</b><small>' + num(tr.required) + ' correct</small></span>').join('') + '</div>';
    let h = '<div class="card qcb">' +
      '<div class="qcb-head"><span class="qcb-art"><img src="' + ICON + 'quiz.webp" alt=""></span>' +
        '<span class="qcb-tx"><b>Quiz Cash Bonus</b><small>Answer correctly to unlock real cash</small></span>' +
        (d.complete ? '' : '<span class="qcb-amt">' + esc(d.display_amount || '') + '</span>') + '</div>' + tierRow;
    if (d.complete) {
      h += '<div class="bx-state is-ok">✓ Every quiz cash bonus is collected</div>';
    } else {
      const have = Number(d.progress || 0), need = Math.max(1, Number(d.required || 1));
      h += wcjBar('New correct answers', Math.min(have, need), need) +
        '<button class="btn btn-gold btn-block btn-shine" type="button" data-qcb-withdraw' + (d.claimable ? '' : ' disabled') + '>' +
          (d.claimable ? 'Withdraw ' + esc(d.display_amount || '') : 'Answer ' + num(Math.max(0, need - have)) + ' more correctly') + '</button>';
    }
    host.innerHTML = h + '<div class="form-note" data-qcb-msg></div></div>';
  }
  const bonusSheet = document.getElementById('sheetBonus');
  if (bonusSheet) {
    bonusSheet.addEventListener('sheet:open', () => {
      legacy('quiz_cash_bonus_state').then((s) => qcbRender(bonusSheet.querySelector('[data-qcb]'), s)).catch(() => {});
    });
  }
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-qcb-withdraw]');
    if (!b || b.disabled) return;
    b.disabled = true;
    const host = document.querySelector('#sheetBonus [data-qcb]');
    let r;
    try { r = await legacy('quiz_cash_bonus_withdraw'); } catch (err) { r = err.payload || { ok: false, msg: err.message }; }
    if (r.state) qcbRender(host, r.state);
    else legacy('quiz_cash_bonus_state').then((s) => qcbRender(host, s)).catch(() => {});
    note(host && host.querySelector('[data-qcb-msg]'), r.msg || (r.ok ? 'Withdrawal requested.' : 'Not yet.'), !!r.ok);
    if (r.ok) { sfx('cash'); refresh(); }
  });

  /* ── rankings: the Learnify League ────────────────────────────────────────
     Weekly Quiz League (own correct answers) and Weekly Invite League (friends'
     correct answers this week), drawn in Learnify's own language — a notebook
     header, a champion card, two medal cards, a prize track, compact rows, a
     hall of fame and a live "you" bar. Every number is the server's:
     rank_board -> {enabled, period{label, end_iso}, rows[{rank, name, avatar,
     score, friends, level_name, you}], me{rank, score, friends, gap, next_name},
     participants, leader_score, to_top30, tiers[], champions[]}. */
  const LR = { el: document.getElementById('sheetRanking'), board: 'weekly', cache: {}, clock: 0 };
  const lq = (s) => (LR.el ? LR.el.querySelector(s) : null);
  // One board since 2026-10-19: the Weekly Invite League was retired (operator).
  const lrRange = (a, b) => Array.from({ length: Math.max(0, b - a + 1) }, (_, i) => a + i);
  const LG_ICON = {
    bolt: '<svg viewBox="0 0 24 24"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg>',
    users: '<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5M16 4.6a3.2 3.2 0 0 1 0 6.2M18 14.8c1.8.7 3 2.5 3.5 5.2"/></svg>',
    clock: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    crown: '<svg viewBox="0 0 24 24"><path d="M3 17h18l-1.8-10-5.2 4-2-6-2 6L4.8 7z"/><path d="M4 20.5h16"/></svg>',
    medal: '<svg viewBox="0 0 24 24"><path d="M8 2h3l1.6 5.4M16 2h-3l-1 3.4"/><circle cx="12" cy="14.5" r="6.5"/></svg>',
    book: '<svg viewBox="0 0 24 24"><path d="M4 5a2 2 0 0 1 2-2h14v16H6a2 2 0 0 0-2 2z"/><path d="M4 21V5M9 7h7M9 11h5"/></svg>',
    send: '<svg viewBox="0 0 24 24"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4z"/></svg>',
    play: '<svg class="f" viewBox="0 0 24 24"><path d="M7 4v16l13-8z"/></svg>',
  };
  /* A place can receive its configured reward plus the shared ad-funded Points and Waiz Cash. */
  function lgPrize(t, cls, add, cashAdd) {
    const pts = (t ? Number(t.points) || 0 : 0) + (Number(add) || 0);
    const wc = (t ? Number(t.wc) || 0 : 0) + (Number(cashAdd) || 0);
    const bits = [];
    if (pts > 0) bits.push('<span><img src="' + ICON + 'point.webp" alt="">' + num(pts) + '</span>');
    if (wc > 0) bits.push('<span><img src="' + ICON + 'waizcash.webp" alt="">' + wc.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '</span>');
    if (t && Number(t.xp) > 0) bits.push('<span class="xp">⚡' + num(t.xp) + '</span>');
    return bits.length ? '<span class="lg-prize ' + (cls || '') + '">' + bits.join('') + '</span>' : '';
  }
  function lgAva(r, cls) {
    const src = r && r.avatar && r.avatar !== 'default' ? media(r.avatar) : '';
    const letter = String((r && r.name) || '?').replace(/^@/, '').charAt(0).toUpperCase() || '?';
    return '<span class="lg-ava ' + (cls || '') + '"><em>' + esc(letter) + '</em>' +
      (src ? '<img src="' + esc(src) + '" alt="" onerror="this.remove()">' : '') + '</span>';
  }
  function lgTiers(d) {
    const tiers = (d.tiers || []).filter((t) => Number(t.active) && (Number(t.points) > 0 || Number(t.wc) > 0 || Number(t.xp) > 0));
    return { tiers, of: (rank) => tiers.find((t) => rank >= Number(t.rank_from) && rank <= Number(t.rank_to)) || null };
  }

  /* Ad Bonus Pool strip (2026-10-19): every confirmed ad in Learnify grows this week's
     prizes — ▶ ad → pool → trophy, with the live pool and the ad count. 2026-10-23: a
     Ranking videos: ten minutes apart, up to ten per Manila day per user. */
  let lrBoostUntil = 0, lrBoostTimer = 0, lrBoostRemaining = 10, lrBoostReset = 0, lrBoostEach = 0;
  /* What one ranking video gives, in plain words (operator 2026-10-31). Learnify's ranking score is correct answers,
     so a video adds no score: it adds Points to this week's prize pool, and the button says exactly that. */
  const lrBoostLabel = () => lrBoostEach > 0 ? 'Watch ad = +' + num(lrBoostEach) + ' to the prizes' : 'Watch ads · ' + lrBoostRemaining + '/10 left';
  function lrBoostLimits(s) {
    if (!s) return;
    if (s.next_each != null) lrBoostEach = Math.max(0, Math.floor(Number(s.next_each)));
    const reset = Number(s.daily_reset_at || 0);
    if (reset > lrBoostReset) { lrBoostReset = reset; lrBoostRemaining = Number(s.daily_remaining ?? 10); }
    else if (reset === lrBoostReset && s.daily_remaining != null) lrBoostRemaining = Math.min(lrBoostRemaining, Number(s.daily_remaining));
    lrBoostUntil = Math.max(lrBoostUntil, Number(s.cooldown_until) * 1000 || Date.now() + Math.max(0, Number(s.cooldown_seconds || s.seconds_left) || 0) * 1000);
  }
  function lrBoostClock(seconds = 0) {
    lrBoostUntil = Math.max(lrBoostUntil, Date.now() + Math.max(0, Number(seconds) || 0) * 1000);
    clearTimeout(lrBoostTimer);
    const btn = document.querySelector('[data-lr-boost]');
    if (!btn) return;
    if (lrBoostReset && Date.now() >= lrBoostReset * 1000) lrBoostRemaining = 10;
    const left = Math.max(0, Math.ceil((lrBoostUntil - Date.now()) / 1000));
    btn.disabled = lrBoostRemaining <= 0 || left > 0 || btn.classList.contains('is-busy');
    btn.querySelector('span').textContent = lrBoostRemaining <= 0 ? 'Daily limit · 10/10' : left ? 'Watch ads in ' + Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0') : lrBoostLabel();
    if (left || lrBoostRemaining <= 0) lrBoostTimer = setTimeout(() => lrBoostClock(), 500);
  }
  function lgPool(d) {
    const ap = d && d.ad_pool;
    if (!ap || !ap.enabled) return '';
    lrBoostLimits(ap);
    setTimeout(() => lrBoostClock(), 0);
    // What THIS player's next ad adds (the server applies the 50-ads-a-day funding curve); full value as a fallback.
    const each = ap.next_each != null ? Math.max(0, Math.floor(Number(ap.next_each))) : Math.floor(Number(ap.per_1000 || 0) / 1000);
    lrBoostEach = each;
    const wcPool = Number(ap.cash_pool_wc || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return '<section class="lg-pool">' +
      '<span class="lg-pool-flow" aria-hidden="true"><span class="lgf a">' + LG_ICON.play + '</span><i class="lgf-dot"></i><i class="lgf-dot d2"></i>' +
        '<span class="lgf b"><img src="' + ICON + 'point.webp" alt=""></span><i class="lgf-dot d3"></i><span class="lgf c"><img src="' + ICON + 'ranking.webp" alt=""></span></span>' +
      '<span class="lg-pool-tx"><b>Prizes grow with ads</b>' +
        '<small>' + (Number(ap.ads) > 0 ? num(ap.ads) + (Number(ap.ads) === 1 ? ' ad' : ' ads') + ' this week · in the prizes below' : 'Each ad adds to the prizes below') + '</small>' +
        '<small>' + num(ap.points) + ' Points + ' + wcPool + ' Waiz Cash in this week’s pool</small><small>' + lrBoostRemaining + '/10 videos left today · 10 min apart</small></span>' +
      '<button type="button" class="lg-pool-how" data-lr-how>How it works</button>' +
      (d.closed ? '' : '<button type="button" class="lg-pool-boost" data-lr-boost>' + LG_ICON.play + '<span>' + esc(lrBoostLabel()) + '</span></button>') + '</section>';
  }
  /* Only a completed video starts the timer. Failed and skipped ads can be retried. */
  async function lrBoost(btn) {
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    btn.classList.add('is-busy');
    try {
      const r = await claimWithAd('rank_boost_ad', {}, 'rank_boost', { format: 'end' });
      lrBoostLimits(r); lrBoostClock();
      // A Monetag ad counts once Monetag's own confirmation arrives (seconds later): look again after a moment.
      if (r && r.ok) { sfx('coins'); toast(r.msg || 'Added to this week\'s prizes.'); lrLoad('weekly', true); setTimeout(() => { if (LR.board === 'weekly') lrLoad('weekly', true); }, 5000); }
      else if (r && r.msg) toast(r.msg, false);
    } catch (err) {
      lrBoostLimits(err?.payload); lrBoostClock(err?.wait || 0);
      toast((err && err.message) || 'The ad did not finish. Try again.', false);
    } finally {
      btn.classList.remove('is-busy');
      lrBoostClock();
    }
  }

  /* Visual "How it works" for every Learnify feature (2026-10-19): one animated scene per step, Back / Next, dots.
     nlTutorial(title, [{k: sceneKey, t: title, s: text}]) — also used by app.js (window.nlTutorial). */
  const TUT_SCENE = {
    quiz: () => '<div class="lgt-sc sc-quiz"><div class="q-card"><i></i><i class="s"></i><span>A</span><span class="ok">B ✓</span><span>C</span><span>D</span></div><b class="q-plus">+1</b></div>',
    climb: () => '<div class="lgt-sc sc-climb"><span class="cb b2"><em>2</em></span><span class="cb b1"><em>1</em></span><span class="cb b3"><em>3</em></span><span class="cb-you">You</span></div>',
    ads: (o) => '<div class="lgt-sc sc-ads"><span class="ad-btn">' + LG_ICON.play + '</span><span class="coin c1"><img src="' + ICON + 'point.webp" alt=""></span><span class="coin c2"><img src="' + ICON + 'point.webp" alt=""></span><span class="coin c3"><img src="' + ICON + 'point.webp" alt=""></span><span class="jar"><i></i></span><b class="ads-plus">+' + num(o.per || 18000) + '</b></div>',
    split: () => '<div class="lgt-sc sc-split">' + [['#1–3', 30], ['#4+', 70]].map(([l, w], i) => '<span class="sp-row"><em>' + l + '<br>' + w + '%</em><i style="--w:' + w + '%;--d:' + (i * 0.15) + 's"></i></span>').join('') + '</div>',
    pay: (o) => '<div class="lgt-sc sc-pay"><span class="cal"><b>' + esc(o.day || 'SUN') + '</b><small>' + esc(o.time || '23:59') + '</small></span><span class="gift"><img src="' + ICON + 'chest.webp" alt=""></span><b class="pay-plus">' + esc(o.got || '+ prize + ad bonus') + '</b></div>',
    batch: () => '<div class="lgt-sc sc-batch"><span class="bt b1"><b>Batch 1</b><small>12 AM – 12 PM</small></span><span class="bt b2"><b>Batch 2</b><small>1 PM – 7:30 PM</small></span><span class="bt-pick">✓</span></div>',
    clock: () => '<div class="lgt-sc sc-clock"><span class="ring"><svg viewBox="0 0 100 100"><circle cx="50" cy="50" r="42"/><circle class="f" cx="50" cy="50" r="42" pathLength="100"/></svg><b>00:10</b></span><small class="go">Starting…</small></div>',
    timer: () => '<div class="lgt-sc sc-timer"><div class="q-card"><i></i><i class="s"></i><span class="ok">✓</span><span>✗</span></div><span class="tbar"><i></i></span><b class="q-plus">+10</b></div>',
    podium: () => '<div class="lgt-sc sc-climb sc-podium"><span class="cb b2"><em>2</em></span><span class="cb b1"><em>1</em></span><span class="cb b3"><em>3</em></span><span class="crown">👑</span></div>',
    duel: () => '<div class="lgt-sc sc-duel"><span class="pl a">You</span><b class="vs">VS</b><span class="pl b">Rival</span><span class="race ra"><i></i></span><span class="race rb"><i></i></span></div>',
    freeze: (o) => '<div class="lgt-sc sc-freeze"><span class="streak">' + '🔥'.repeat(3) + '</span><span class="flake">❄</span><small>' + esc(o.freeze || 'Streak → freeze your rival') + '</small></div>',
  };
  function nlTutorial(title, steps, opts) {
    const o = opts || {};
    document.querySelector('.lgt')?.remove();
    const el = document.createElement('div');
    el.className = 'lgt';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.innerHTML = '<div class="lgt-back" data-lgt-close></div><div class="lgt-card"><header><b>' + esc(title) + '</b><button type="button" class="lgt-x" data-lgt-close aria-label="Close">×</button></header>' +
      '<div class="lgt-stage"></div><div class="lgt-dots">' + steps.map((_, i) => '<i data-i="' + i + '"></i>').join('') + '</div>' +
      '<footer><button type="button" class="lgt-prev" data-lgt-prev>Back</button><button type="button" class="lgt-next" data-lgt-next>Next</button></footer></div>';
    document.body.append(el);
    let i = 0;
    const paint = () => {
      const st = steps[i], sc = TUT_SCENE[st.k];
      el.querySelector('.lgt-stage').innerHTML = (sc ? sc(o) : '') + '<b class="lgt-t">' + (i + 1) + '. ' + esc(st.t) + '</b><p class="lgt-s">' + esc(st.s) + '</p>';
      el.querySelectorAll('.lgt-dots i').forEach((n, k) => n.classList.toggle('on', k === i));
      el.querySelector('[data-lgt-prev]').disabled = i === 0;
      el.querySelector('[data-lgt-next]').textContent = i === steps.length - 1 ? 'Got it' : 'Next';
    };
    el.addEventListener('click', (e) => {
      if (e.target.closest('[data-lgt-close]')) { el.remove(); return; }
      if (e.target.closest('[data-lgt-prev]') && i > 0) { i--; paint(); return; }
      if (e.target.closest('[data-lgt-next]')) { if (i < steps.length - 1) { i++; paint(); } else el.remove(); return; }
      const dot = e.target.closest('.lgt-dots i'); if (dot) { i = Number(dot.dataset.i); paint(); }
    });
    paint();
    requestAnimationFrame(() => el.classList.add('in'));
  }
  window.nlTutorial = nlTutorial;
  /* The Weekly Ranking, with this week's real Points per 1,000 ads. */
  function lrTutorial(d) {
    const ap = (d && d.ad_pool) || {};
    const per = ap.per_1000 == null ? 18000 : Number(ap.per_1000);
    nlTutorial('How the Weekly Ranking works', [
      { k: 'quiz', t: 'Answer quizzes', s: 'Every NEW correct answer is +1 on the Weekly Ranking. 1v1 battles and ad-skips never count.' },
      { k: 'climb', t: 'Climb the board', s: 'Most correct answers this week wins. Places 1–30 win prizes. A tie goes to whoever got there first.' },
      { k: 'ads', t: 'Watch ads → bigger prizes', s: 'Every confirmed ad watched in Learnify grows this week\'s pool. Per 1,000 ads, the current Watch Value funds +' + num(per) + ' Points and +' + Number(ap.cash_per_1000_wc || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' Waiz Cash for the Top ' + num(Number(ap.places || 50)) + '. Your first 50 ads each day add the full amount; after that each ad adds less and less (your score is never affected). Combined canonical ads across Learnify, Hearnify and Pald Earn reduce ranking pool funding: the first 1,000/day fund at 100%, ads 1,001–1,500 at 80%, ads 1,501–2,500 at 50%, and later ads at 25%. Up to 10 ranking videos per user daily, ten minutes apart. The daily allowance resets at midnight (Manila).' },
      { k: 'split', t: 'How the pool is shared', s: 'Ranks 1–3 share 30%; the remaining paid ranks share 70% of both pools. Rewards decrease at every position: #1 > #2 > #3 > #4 and onward. Small boards adjust the split to keep that order. Rounding keeps the pools in whole Points and hundredths of Waiz Cash.' },
      { k: 'pay', t: 'Paid automatically', s: 'The week closes Sunday 23:59 (Manila). Your configured prize, ad-funded Points and Waiz Cash go straight to your balance and you get a notification.' },
    ], { per });
  }
  /* 1v1 Quiz Marathon, with this server's questions, seconds and rewards. */
  function btTutorial() {
    const d = BT.home || {}, card = (d.cards || [])[0] || {}, set = d.settings || {};
    const q = Number(card.questions || set.questions || 10), t = Number(card.time_per_question || set.time_per_question || 10), ads = Number(set.ads_every || card.ads_every || 0);
    const pts = (r) => Number((r && (r.points ?? r.reward_points)) || 0);
    nlTutorial('How 1v1 works', [
      { k: 'duel', t: 'Find an opponent', s: 'You race one live player through the same ' + num(q) + ' questions, at the same time.' },
      { k: 'timer', t: t + ' seconds per question', s: 'Answer faster than your rival. Correct answers score.' + (ads > 0 ? ' A short ad plays every ' + ads + ' answers.' : '') },
      { k: 'podium', t: 'Everyone earns', s: 'Win +' + num(pts(card.reward_win)) + ', tie +' + num(pts(card.reward_tie)) + ', loss +' + num(pts(card.reward_lose)) + ' points (plus XP). If anyone leaves early, the match is void — nobody wins or loses.' },
    ]);
  }
  /* The Exam (it used to be a text list). */
  function exTutorial() {
    nlTutorial('How the exam works', [
      { k: 'batch', t: 'Join a batch', s: 'Batch 1 (12 AM–12 PM) or Batch 2 (1 PM–7:30 PM). You can join one batch only.' },
      { k: 'clock', t: 'Be here at the start', s: 'Batch 1 starts 12 PM, Batch 2 starts 7:30 PM. Keep the app open — the countdown takes you in.' },
      { k: 'timer', t: 'Answer fast', s: 'Timed questions. Correct = points. Ties go to whoever answered fastest.' },
      { k: 'podium', t: 'Earn & rank', s: 'The top 3 fastest-highest scorers win the big rewards.' },
    ]);
  }

  function lgRender(d, kind) {
    const weekly = kind !== 'monthly';
    const host = lq(weekly ? '[data-lr-weekly]' : '[data-lr-monthly]');
    if (!host) return;
    if (d.enabled === false) {
      host.innerHTML = '<div class="lg-empty">' + LG_ICON.book + '<b>' + (weekly ? 'The Quiz League is resting' : 'The Invite League is resting') +
        '</b><small>It will be back soon.</small></div>';
      lgMe(null);
      return;
    }
    const p = d.period || {}, rows = d.rows || [], me = d.me || {};
    const { tiers, of } = lgTiers(d);
    const share = (rank) => Number(((d.ad_pool || {}).shares || [])[rank - 1] || 0);
    const cashShare = (rank) => Number(((d.ad_pool || {}).cash_shares_wc || [])[rank - 1] || 0);
    const by = new Map(rows.map((r) => [Number(r.rank), r]));
    const lead = Math.max(1, Number(d.leader_score || (by.get(1) || {}).score || 0));
    const scoreTxt = (r) => num(r.score) + ' correct' + (weekly ? '' : ' · ' + num(r.friends) + ' friend' + (Number(r.friends) === 1 ? '' : 's'));

    const head = '<section class="lg-head' + (weekly ? '' : ' is-month') + (d.closed ? ' is-closed' : '') + '">' +
      '<div class="lg-head-top"><span class="lg-kicker">' + (weekly ? LG_ICON.bolt + 'QUIZ LEAGUE' : LG_ICON.users + 'INVITE LEAGUE') + '</span>' +
        '<span class="lg-clock">' + LG_ICON.clock + (d.closed ? '<b>CLOSED</b>' : '<b data-lr-clock="' + esc(p.end_iso || '') + '">—</b>') + '</span></div>' +
      '<h2>' + esc(p.label || (weekly ? 'This week' : 'This week')) + '</h2>' +
      '<p>' + (weekly ? 'Your own correct answers this week decide your place.'
                      : 'Invite friends this week — their correct answers decide your place.') + '</p>' +
      '<div class="lg-stats"><span>' + LG_ICON.users + '<b>' + num(d.participants) + '</b> in the league</span>' +
        '<span>' + LG_ICON.crown + '<b>' + (by.get(1) ? num(lead) : '0') + '</b> top score</span></div></section>';

    const how = weekly ? '' : '<section class="lg-how">' +
      [['send', 'Invite', 'Share your link'], ['users', 'Friends play', 'They answer quizzes'], ['crown', 'You climb', 'Their correct answers count']]
        .map(([i, b, s]) => '<div><span>' + LG_ICON[i] + '</span><b>' + b + '</b><small>' + s + '</small></div>').join('') + '</section>';

    /* The podium: 2 · 1 · 3, raised plinths, a crown on the champion, each
       place with its prize. Empty places stay visible as open spots. */
    const podium = () => {
      const PLACE = ['', '1ST', '2ND', '3RD'];
      const slot = (pos) => {
        const r = by.get(pos);
        return '<article class="lgp-slot p' + pos + (r && r.you ? ' you' : '') + '">' +
          (pos === 1 ? '<span class="lgp-crown">' + LG_ICON.crown + '</span>' : '') +
          '<span class="lgp-ring">' + (r ? lgAva(r, 'lgp-ava') : '<span class="lg-ava lgp-ava empty"><em>?</em></span>') +
            '<i class="lgp-badge">' + pos + '</i></span>' +
          '<b class="lgp-name">' + esc(r ? r.name : 'Open spot') + (r && r.you ? '<em>YOU</em>' : '') + '</b>' +
          '<small class="lgp-score">' + (r ? num(r.score) + ' correct' : 'Be the first') + '</small>' +
          (!weekly && r ? '<small class="lgp-sub">' + num(r.friends) + ' friend' + (Number(r.friends) === 1 ? '' : 's') + '</small>' : '') +
          lgPrize(of(pos), 'sm lgp-prize', share(pos), cashShare(pos)) +
          '<span class="lgp-plinth"><i>' + PLACE[pos] + '</i></span></article>';
      };
      return '<section class="lgp' + (weekly ? '' : ' is-month') + '"><span class="lgp-glow" aria-hidden="true"></span>' +
        slot(2) + slot(1) + slot(3) + '</section>';
    };    const myRank = Number(me.rank || 0);
    const track = tiers.length ? '<section class="lg-track"><header><span>PRIZES</span><small>Paid when the ' + (weekly ? 'week' : 'week') + ' closes</small></header>' +
      '<div class="lg-track-row">' + tiers.map((t) => {
        const from = Number(t.rank_from), to = Number(t.rank_to);
        return '<div class="lg-ticket' + (myRank >= from && myRank <= to ? ' mine' : '') + '"><b>' + (from === to ? '#' + from : '#' + from + '–' + to) + '</b>' +
          lgPrize(t, 'sm', share(from), cashShare(from)) + (Number(t.min) > 0 ? '<small>min ' + num(t.min) + ' correct</small>' : '') + '</div>';
      }).join('') + '</div></section>' : '';
    const row = (rank) => {
      const r = by.get(rank), t = of(rank);
      const w = r ? Math.max(4, Math.round(Number(r.score) / lead * 100)) : 0;
      const pts = (t ? Number(t.points) || 0 : 0) + share(rank);
      const wc = (t ? Number(t.wc) || 0 : 0) + cashShare(rank);
      const pay = [pts > 0 ? '<img src="' + ICON + 'point.webp" alt="">' + num(pts) : '',
        wc > 0 ? '<img src="' + ICON + 'waizcash.webp" alt="">' + wc.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' WC' : '',
        (!pts && !wc && t && Number(t.xp) > 0) ? '⚡' + num(t.xp) + ' XP' : ''].filter(Boolean).join(' · ');
      return '<li class="lg-row' + (r ? '' : ' open') + (r && r.you ? ' you' : '') + '">' +
        '<span class="lg-rank">' + rank + '</span>' +
        (r ? lgAva(r, 'lg-row-ava') : '<span class="lg-ava lg-row-ava empty"></span>') +
        '<span class="lg-row-tx"><b>' + esc(r ? r.name : 'Open spot') + (r && r.you ? '<em>YOU</em>' : '') + '</b>' +
          '<span class="lg-line"><i style="width:' + w + '%"></i></span></span>' +
        '<span class="lg-row-score"><b>' + (r ? num(r.score) : '–') + '</b>' + (pay ? '<small class="lg-pay">' + pay + '</small>' : '') + '</span></li>';
    };
    const hall = (d.champions || []).length ? '<section class="lg-hall"><header><span>HALL OF FAME</span><small>' + (weekly ? 'Last week' : 'Last week') + '</small></header><div>' +
      d.champions.slice(0, 3).map((c) => '<article>' + lgAva(c, 'lg-hall-ava') + '<i>#' + Number(c.rank) + '</i>' +
        '<b>' + esc(c.name || '') + '</b><small>' + (weekly ? num(c.score) + ' correct' : num(c.friends) + ' friends') + '</small></article>').join('') +
      '</div></section>' : '';
    const past = d.last_week_winners || {}, pastRows = Array.isArray(past.rows) ? past.rows : [];
    const payoutLabel = { paid: 'Prize paid', held: 'Awaiting payout', paying: 'Processing', topup: 'Points top-up pending', pending: 'Payout processing', unmet: 'Prize not paid' };
    const lastWeekWinners = '<section class="lg-last-week"><button type="button" class="lg-last-week-toggle" data-lr-winners-toggle aria-expanded="false">' +
      '<span>Last week’s winners</span><small>' + (pastRows.length ? num(pastRows.length) + ' prize recipients' : 'View final results') + '</small><i aria-hidden="true">⌄</i></button>' +
      '<div class="lg-last-week-panel" data-lr-winners-panel hidden><header><b>' + esc(past.period || 'Last week') + '</b><small>Recorded prizes and payout status</small></header>' +
      (!past.available ? '<p class="lg-last-week-empty">Last week’s final results are not available yet.</p>' : !pastRows.length ? '<p class="lg-last-week-empty">No prizes were recorded for last week.</p>' :
        '<ol>' + pastRows.map((w) => '<li><span class="lg-last-week-rank">#' + num(w.rank) + '</span>' + lgAva(w, 'lg-last-week-ava') +
          '<span class="lg-last-week-who"><b>' + esc(w.name || 'Player') + '</b><small>' + num(w.score) + ' correct</small></span>' +
          '<span class="lg-last-week-award">' + lgPrize(w.prize || {}, 'sm', Number((w.prize || {}).bonus || 0)) + '<small>' + esc(payoutLabel[w.status] || 'Prize recorded') + '</small></span></li>').join('') + '</ol>') +
      '</div></section>';

    const closed = d.closed ? '<section class="lg-closed" role="status"><b>Ranking closed</b><small>Final standings are frozen. The next ' + (weekly ? 'weekly' : 'weekly') + ' ranking opens automatically.</small></section>' : '';
    host.innerHTML = head + closed + (weekly ? lgPool(d) : '') + how +
      podium() +
      '<section class="lg-list"><header><span>RANKS 4–10</span></header><ol>' + lrRange(4, 10).map(row).join('') + '</ol>' +
        // The board is places 1–30 only (owner, 2026-11-15); ranks 31–100 are no longer shown or paid.
        '<details class="lg-more"' + (weekly ? ' data-lr-top30' : '') + '><summary>Ranks 11–30' + (weekly ? ' · Weekly Task' : '') + '</summary><ol>' + lrRange(11, 30).map(row).join('') + '</ol></details>' +
        '</section>' +
      lastWeekWinners + hall +
      '<p class="lg-foot">Ties go to whoever reached the score first.' + (weekly ? ' 1v1 battles do not count.' : ' Only friends who joined this week count.') + '</p>';
    host.querySelector('[data-lr-winners-toggle]')?.addEventListener('click', (event) => {
      const button = event.currentTarget, panel = host.querySelector('[data-lr-winners-panel]');
      const open = button.getAttribute('aria-expanded') !== 'true';
      button.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (panel) panel.hidden = !open;
    });
    lgMe(d, weekly, of);
  }

  /* The sticky "you" bar: rank, score and the one number that moves you up. */
  function lgMe(d, weekly, of) {
    const bar = lq('[data-lg-me]');
    if (!bar) return;
    if (!d || d.enabled === false || d.closed) { bar.hidden = true; return; }
    const me = d.me || {};
    const rank = Number(me.rank || 0), score = Number(me.score || 0);
    const t = rank && of ? of(rank) : null;
    const need = t && Number(t.min) > score ? Number(t.min) - score : 0;
    const prize = rank ? (t ? Number(t.points) || 0 : 0) + (Number(me.bonus) || 0) : 0;
    const line = rank === 1 ? 'You are leading — keep going'
      : rank && me.next_name ? num(me.gap) + ' more to pass ' + esc(me.next_name)
      : rank ? 'Keep going to climb higher'
      : Number(d.participants || 0) >= 30 && Number(d.to_top30) > 0 ? num(d.to_top30) + ' more to enter the Top 30'
      : (weekly ? 'Answer quizzes to join the board' : 'Invite a friend to join the league');
    const myImg = (document.querySelector('.idbar-avatar') || {}).src || '';
    bar.hidden = false;
    bar.innerHTML = '<span class="lg-ava lg-me-ava">' + (myImg ? '<img src="' + esc(myImg) + '" alt="">' : '<em>Y</em>') + '</span>' +
      '<span class="lg-me-rank">' + (rank ? '#' + num(rank) : '—') + '</span>' +
      '<span class="lg-me-tx"><b>You · ' + num(score) + ' correct' + (weekly ? '' : ' · ' + num(me.friends) + ' friends') + '</b>' +
        '<small>' + line + (need ? ' · ' + num(need) + ' more for your prize' : '') + (prize > 0 ? ' · prize now <img class="lg-me-pt" src="' + ICON + 'point.webp" alt="">' + num(prize) : '') + '</small></span>' +
      '<button type="button" class="lg-me-cta" ' + (weekly ? 'data-lr-play' : 'data-lr-invite') + '>' +
        (weekly ? LG_ICON.play + 'Play' : LG_ICON.send + 'Invite') + '</button>';
  }

  function lrClock() {
    clearInterval(LR.clock);
    const pad = (v) => String(v).padStart(2, '0');
    const tick = () => {
      if (!LR.el || !LR.el.classList.contains('open')) { clearInterval(LR.clock); return; }
      LR.el.querySelectorAll('[data-lr-clock]').forEach((node) => {
        const end = new Date(node.dataset.lrClock).getTime();
        if (!Number.isFinite(end)) return;
        const left = Math.max(0, end - Date.now());
        const dd = Math.floor(left / 86400000), hh = Math.floor(left / 3600000) % 24, mm = Math.floor(left / 60000) % 60, ss = Math.floor(left / 1000) % 60;
        node.textContent = left <= 0 ? 'Closing…' : dd > 0 ? dd + 'd ' + pad(hh) + 'h ' + pad(mm) + 'm' : pad(hh) + ':' + pad(mm) + ':' + pad(ss);
        if (left <= 0 && !node.dataset.closed) { node.dataset.closed = '1'; setTimeout(() => { LR.cache[LR.board] = null; lrLoad(LR.board, true); }, 5000); }
      });
    };
    tick();
    LR.clock = setInterval(tick, 1000);
  }

  function lrTabs(board) {
    if (!LR.el) return;
    LR.el.querySelectorAll('[data-lr-tab]').forEach((b) => {
      const on = b.dataset.lrTab === board;
      b.classList.toggle('active', on);
      b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    const sw = lq('[data-lg-switch]'); if (sw) sw.dataset.on = board;
    const page = lq('.lg-page'); if (page) page.classList.toggle('is-month', board === 'monthly');
    const w = lq('[data-lr-weekly]'), m = lq('[data-lr-monthly]');
    if (w) w.hidden = board !== 'weekly';
    if (m) m.hidden = board !== 'monthly';
  }
  /* The floating #1 prize on the home Rankings button (owner, 2026-11-26): the LIVE prize — place prize + its share of
     the ad pool, Waiz Cash first — counting up when it grew since the player last saw it, or after the board refreshes. */
  const SL_PRIZE_KEY = 'nl_top_prize';
  function slPrizeFloat(kind, value) {
    const btn = document.querySelector('.sl-rail [data-sheet="sheetRanking"]');
    const v = Math.max(0, Number(value) || 0);
    if (!btn || !(v > 0) || (kind !== 'wc' && kind !== 'pts')) return;
    let el = btn.querySelector('.sl-float');
    if (!el) { el = document.createElement('span'); el.className = 'sl-float'; el.setAttribute('aria-hidden', 'true'); el.title = "This week's #1 prize"; btn.appendChild(el); }
    let last = null;
    try { last = JSON.parse(localStorage.getItem(SL_PRIZE_KEY) || 'null'); } catch (_) {}
    try { localStorage.setItem(SL_PRIZE_KEY, JSON.stringify({ k: kind, v })); } catch (_) {}
    const from = last && last.k === kind && Number(last.v) > 0 && Number(last.v) < v ? Number(last.v) : v;
    const fmtV = (n) => kind === 'wc' ? (Math.round(n * 100) / 100).toLocaleString(undefined, { maximumFractionDigits: 2 }) : Math.round(n).toLocaleString();
    const paintV = (n) => { el.innerHTML = '<img src="images/icons/' + (kind === 'wc' ? 'waizcash' : 'point') + '.webp" alt="">+' + fmtV(n); };
    el.dataset.slPrize = kind; el.dataset.v = String(v);
    let still = false;
    try { still = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (_) {}
    if (from >= v || still) { paintV(v); return; }
    el.classList.remove('is-up'); void el.offsetWidth; el.classList.add('is-up');
    const t0 = performance.now(), dur = 1300;
    const step = (t) => { const k = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - k, 3); paintV(from + (v - from) * e); if (k < 1) requestAnimationFrame(step); };
    requestAnimationFrame(step);
  }
  /* The same #1 the board shows (lgRender): tier prize + ad-pool share. */
  function slPrizeFromBoard(d) {
    if (!d || d.closed || d.enabled === false) return;
    const t1 = lgTiers(d).of(1), ap = d.ad_pool || {};
    const wc = (t1 ? Number(t1.wc) || 0 : 0) + Number((ap.cash_shares_wc || [])[0] || 0);
    const pts = (t1 ? Number(t1.points) || 0 : 0) + Number((ap.shares || [])[0] || 0);
    if (wc > 0) slPrizeFloat('wc', wc); else if (pts > 0) slPrizeFloat('pts', pts);
  }
  (function slPrizeBoot() {
    const go = () => { const el = document.querySelector('.sl-rail [data-sheet="sheetRanking"] .sl-float[data-sl-prize]'); if (el) slPrizeFloat(el.dataset.slPrize, el.dataset.v); };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', go, { once: true }); else go();
  })();
  async function lrLoad(board, force) {
    LR.board = board;
    try { localStorage.setItem('nl_rank_board', board); } catch (_) {}
    lrTabs(board);
    const host = lq(board === 'monthly' ? '[data-lr-monthly]' : '[data-lr-weekly]');
    const cached = LR.cache[board];
    const paint = (d) => { lgRender(d, board); lrClock(); };
    if (cached) paint(cached.data);
    else if (host) { host.innerHTML = '<div class="lg-skel"><i class="h"></i><i></i><i></i></div>'; const bar = lq('[data-lg-me]'); if (bar) bar.hidden = true; }
    if (!force && cached && Date.now() - cached.at < 45000) return;
    try {
      const d = await legacy('rank_board', { board });
      LR.cache[board] = { data: d, at: Date.now() };
      if (board === 'weekly') slPrizeFromBoard(d);
      showLearnifyRankResults(d.prizes);
      if (LR.board === board) paint(d);
    } catch (err) {
      if (!cached && host) host.innerHTML = '<div class="lg-empty">' + LG_ICON.book + '<b>The league is taking a moment</b><small>' + esc(err.message) + '</small></div>';
    }
  }
  if (LR.el) {
    LR.el.addEventListener('sheet:open', () => {
      lrLoad(LR.board);
      // The Weekly Task pill: progress ring, live countdown, and a glow when claimable.
      legacy('season_task_state').then((s) => {
        const tasks = s.tasks || [], done = tasks.filter((x) => x.done).length, total = tasks.length;
        const claim = !!(s.all_done && !s.claimed && !s.season_locked);
        const rw = lq('[data-lr-task-rw]'); if (rw) rw.textContent = num(s.reward_wc);
        const sub = lq('[data-lr-task-sub]');
        if (sub) sub.textContent = s.claimed ? 'Claimed this week ✓' : claim ? 'All done — claim your Waiz Cash!' : total ? done + ' / ' + total + ' tasks done' : 'Finish all tasks this week';
        const dot = lq('[data-lr-task-dot]'); if (dot) dot.hidden = !claim;
        const pill = lq('.wk-pill');
        if (pill) { pill.classList.toggle('is-claim', claim); pill.classList.toggle('is-done', !!s.claimed); }
        const ring = lq('[data-lr-task-ring]'); if (ring) ring.style.setProperty('--p', String(total ? done / total : 0));
        const cdEl = lq('[data-lr-task-cd]');
        clearInterval(LR.wkTimer);
        if (cdEl && !s.season_locked && wkEndMs(s)) {
          const skew = Date.now() - Number(s.server_ts || 0) * 1000;
          const tick = () => {
            if (!LR.el.classList.contains('open') && !LR.el.classList.contains('stacked')) { clearInterval(LR.wkTimer); return; }
            cdEl.textContent = (s.claimed ? 'New tasks in ' : 'Ends in ') + wkFmt(Math.max(0, Math.floor((wkEndMs(s) - (Date.now() - skew)) / 1000)));
          };
          tick(); LR.wkTimer = setInterval(tick, 1000);
        }
      }).catch(() => {});
    });
  }
  document.addEventListener('click', (e) => {
    const tab = e.target.closest('[data-lr-tab]');
    if (tab) { lrLoad(tab.dataset.lrTab); return; }
    if (e.target.closest('[data-lr-how]')) { lrTutorial(LR.cache.weekly && LR.cache.weekly.data); return; }
    const boost = e.target.closest('[data-lr-boost]');
    if (boost) { lrBoost(boost); return; }
    if (e.target.closest('[data-ex-how]')) { exTutorial(); return; }
    if (e.target.closest('[data-bt-how]')) { btTutorial(); return; }
    if (e.target.closest('[data-lr-play]')) { sheet.open('sheetQuiz'); return; }
    if (e.target.closest('[data-lr-invite]')) { sheet.open('sheetInvite'); }
  });
  /* ── 1v1 quiz marathon ────────────────────────────────────────────────────
     Server contracts (learnify/index.php + battle_functions.php):
       battle_state_home  -> settings, cards[{questions, time_per_question,
                             est_minutes, reward_win/lose/tie}], cooldown{ready,
                             remaining_seconds}, active_match_id,
                             incoming_invites[{invite_id, username, avatar}],
                             stats{wins, losses, ties, rank_name}, top_ten[]
       battle_queue_join / battle_queue_poll -> match_id when a match is made
       battle_match_state (match_id) -> status prep|active|finished, prep
                             seconds, question, progress, freeze, result, reward
       battle_submit_answer (match_id, answer, timed_out) — ad-gated every N
       battle_use_freeze / battle_add_time (ad) / battle_leave_match /
       battle_cancel_prep / battle_invite_* (invite_id)
     Polling runs ONLY while the sheet is open, so a closed screen costs nothing. */
  const BT = { el: document.getElementById('sheetDuel'), home: null, matchId: 0, poll: 0, tick: 0,
               qNumber: -1, secs: 0, locked: false, lastStatus: '', cool: 0 };
  const bq = (s) => (BT.el ? BT.el.querySelector(s) : null);
  const bput = (s, v) => { const n = bq(s); if (n) n.textContent = v; };
  const btOpen = () => !!(BT.el && BT.el.classList.contains('open'));
  function btView(name) {
    if (!BT.el) return;
    BT.el.querySelectorAll('[data-bt-view]').forEach((v) => { v.hidden = v.dataset.btView !== name; });
  }
  function btStopPoll() { clearInterval(BT.poll); BT.poll = 0; }
  function btStopTick() { clearInterval(BT.tick); BT.tick = 0; }
  const btRw = (rw) => {
    rw = rw || {};
    let h = '';
    if (Number(rw.points) > 0) h += '<span class="chip is-points"><img src="' + ICON + 'point.webp" alt="">+' + num(rw.points) + '</span>';
    if (Number(rw.xp) > 0) h += '<span class="chip">⚡+' + num(rw.xp) + '</span>';
    if (Number(rw.wc) > 0) h += '<span class="chip is-cash"><img src="' + ICON + 'waizcash.webp" alt="">+' + num(rw.wc) + '</span>';
    return h || '<span class="chip">—</span>';
  };

  function btRenderHome(d) {
    BT.home = d;
    const card = (d.cards || [])[0] || {};
    const set = d.settings || {};
    bput('[data-bt-q]', num(card.questions || set.questions || 0));
    bput('[data-bt-t]', String(card.time_per_question || set.time_per_question || 0));
    bput('[data-bt-min]', String(card.est_minutes || 0));
    // Checkpoints and the ad beat — the server card and the dashboard settings.
    const ckRule = bq('[data-bt-ck-rule]');
    if (ckRule) ckRule.hidden = !(Number(card.checkpoints) > 0);
    bput('[data-bt-ck]', num(card.checkpoints || 0));
    const adNote = bq('[data-bt-adnote]');
    const adsEvery = Number(set.ads_every || card.ads_every || 0);
    if (adNote) { adNote.hidden = !(adsEvery > 0); adNote.textContent = adsEvery > 0 ? 'A short rewarded ad plays every ' + adsEvery + ' answers.' : ''; }
    const rws = bq('[data-bt-rewards]');
    if (rws) {
      rws.innerHTML =
        '<div class="bt-rw"><span>🏆 Win</span><span class="bt-rw-chips">' + btRw(card.reward_win) + '</span></div>' +
        '<div class="bt-rw"><span>🤝 Tie</span><span class="bt-rw-chips">' + btRw(card.reward_tie) + '</span></div>' +
        '<div class="bt-rw"><span>💤 Loss</span><span class="bt-rw-chips">' + btRw(card.reward_lose) + '</span></div>';
    }
    const st = d.stats || {};
    bput('[data-bt-w]', num(st.wins)); bput('[data-bt-l]', num(st.losses)); bput('[data-bt-ties]', num(st.ties));
    bput('[data-bt-rank]', st.rank_name || '—');

    const top = bq('[data-bt-top]');
    if (top) {
      const rows = d.top_ten || [];
      top.innerHTML = rows.length ? rows.map((r, i) =>
        '<div class="row" style="cursor:default"><span class="row-art"><b>' + (i + 1) + '</b></span>' +
          '<span class="row-copy"><b>' + esc(r.username || 'Player') + '</b><small>' + num(r.wins) + ' wins</small></span></div>').join('')
        : '<div style="text-align:center;color:var(--muted);font-size:12.5px">No battles played yet.</div>';
    }

    const inv = bq('[data-bt-invites]');
    if (inv) {
      const list = d.incoming_invites || [];
      inv.innerHTML = list.length ? '<div class="card"><div class="card-head"><span class="eyebrow">Challenges for you</span></div>' +
        list.map((v) => frRow(v,
          '<button class="fr-btn accept" data-bt-accept="' + Number(v.invite_id) + '">Accept</button>' +
          '<button class="fr-btn decline" data-bt-decline="' + Number(v.invite_id) + '">Decline</button>')).join('') + '</div>' : '';
    }

    const find = document.getElementById('btFind');
    const cd = d.cooldown || {};
    clearInterval(BT.cool);
    if (find) {
      if (set.enabled === false) { find.disabled = true; find.textContent = '1v1 is closed right now'; }
      else if (cd.ready === false && Number(cd.remaining_seconds) > 0) {
        let left = Number(cd.remaining_seconds);
        const paint = () => {
          find.disabled = left > 0;
          find.textContent = left > 0 ? 'Next battle in ' + Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0') : 'Find an opponent';
          if (left <= 0) clearInterval(BT.cool);
          left--;
        };
        paint();
        BT.cool = setInterval(paint, 1000);
      } else { find.disabled = false; find.textContent = 'Find an opponent'; }
    }
    if (d.active_match_id) btEnterMatch(Number(d.active_match_id));
  }

  async function btLoadHome() {
    btStopPoll(); btStopTick();
    BT.matchId = 0; BT.qNumber = -1;
    btView('hub');
    try { btRenderHome(await legacy('battle_state_home')); }
    catch (err) { note(bq('[data-bt-msg]'), err.message, false); }
  }
  if (BT.el) BT.el.addEventListener('sheet:open', btLoadHome);

  /* Lobby. The poll heartbeats the queue and tries an auto-match; closing the
     sheet leaves the queue, so nobody is matched into a screen they left. */
  async function btQueuePoll() {
    if (!btOpen()) { btStopPoll(); legacy('battle_queue_leave').catch(() => {}); return; }
    try {
      const r = await legacy('battle_queue_poll');
      const qc = r.queue_counts || {};
      const waiting = Number(qc.battle != null ? qc.battle : (Object.values(qc)[0] || 0));
      bput('[data-bt-queue]', waiting > 0 ? waiting + ' player' + (waiting === 1 ? '' : 's') + ' searching' : 'Waiting for players…');
      const atmo = bq('[data-bt-atmo]');
      if (atmo) {
        atmo.innerHTML = (r.atmosphere || []).slice(0, 6).map((u) =>
          '<img src="' + esc(avatar(u.avatar)) + '" alt="" title="' + esc(u.username || '') + '" onerror="this.src=\'' + AVATAR_FALLBACK + '\'">').join('');
      }
      if (r.match_id) btEnterMatch(Number(r.match_id));
    } catch (_) { /* a missed poll just waits for the next */ }
  }
  const btFind = document.getElementById('btFind');
  if (btFind) {
    btFind.addEventListener('click', async () => {
      if (btFind.disabled) return;
      btFind.disabled = true;
      try {
        const r = await legacy('battle_queue_join');
        if (r.match_id) { btEnterMatch(Number(r.match_id)); return; }
        btView('lobby');
        bput('[data-bt-queue]', 'Waiting for players…');
        btStopPoll();
        btQueuePoll();
        BT.poll = setInterval(btQueuePoll, 2500);
      } catch (err) {
        note(bq('[data-bt-msg]'), err.message, false);
        btFind.disabled = false;
      }
    });
  }
  const btCancelQueue = document.getElementById('btCancelQueue');
  if (btCancelQueue) btCancelQueue.addEventListener('click', async () => { btStopPoll(); await legacy('battle_queue_leave').catch(() => {}); btLoadHome(); });

  /* Match. One state poll drives every view; the per-question timer runs locally
     between polls and submits a timeout when it reaches zero. */
  function btEnterMatch(id) {
    btStopPoll();
    BT.matchId = id;
    BT.qNumber = -1;
    BT.lastCk = -1;
    btSync();
    BT.poll = setInterval(btSync, 1500);
  }
  async function btSync() {
    if (!BT.matchId) return;
    if (!btOpen()) { btStopPoll(); btStopTick(); return; }   // resumes from active_match_id on reopen
    let s;
    try { s = await legacy('battle_match_state', { match_id: BT.matchId }); } catch (_) { return; }
    const status = String(s.status || '');
    const op = s.opponent || {};
    if (status === 'prep') {
      btView('prep');
      bput('[data-bt-op-name]', op.username || 'Opponent');
      const oav = bq('[data-bt-op-av]'); if (oav && op.avatar) oav.src = avatar(op.avatar);
      bput('[data-bt-prep]', String(Math.max(0, Number(s.prep_seconds_left || 0))));
    } else if (status === 'active') {
      if (BT.lastStatus !== 'active') sfx('start');
      btView('play');
      const pr = s.progress || {};
      const meBar = bq('[data-bt-mebar]'); if (meBar) meBar.style.width = Number(pr.percent || 0) + '%';
      const opBar = bq('[data-bt-opbar]'); if (opBar) opBar.style.width = Number(pr.opponent_percent || 0) + '%';
      bput('[data-bt-mescore]', num(s.my_correct));
      bput('[data-bt-opscore]', num(s.opponent_correct));
      bput('[data-bt-opname]', op.username || 'Opponent');
      bput('[data-bt-streak]', '🔥 ' + Number(s.my_streak || 0));
      btMarathon(pr);
      const fr = document.getElementById('btFreeze');
      if (fr) { fr.disabled = !s.my_freeze_available; fr.textContent = s.my_freeze_available ? '❄ Freeze!' : '❄ Freeze (' + Number(s.my_streak || 0) + '/' + Number(s.freeze_streak_needed || 0) + ')'; }
      const frozen = Number(s.my_frozen_seconds || 0);
      const fz = bq('[data-bt-frozen]'); if (fz) fz.hidden = frozen <= 0;
      bput('[data-bt-frozen-s]', String(frozen));
      const q = s.question;
      const wait = bq('[data-bt-wait]'); if (wait) wait.hidden = !!q;
      const qcard = bq('[data-bt-qcard]'); if (qcard) qcard.hidden = !q;
      if (q && Number(q.number) !== BT.qNumber) btPaintQuestion(q, Number(s.time_per_question || 10));
      bq('[data-bt-choices]') && bq('[data-bt-choices]').querySelectorAll('.qz-choice').forEach((b) => { b.disabled = BT.locked || frozen > 0; });
    } else if (status === 'finished') {
      btStopPoll(); btStopTick();
      btView('result');
      const res = String(s.result || '');
      const titles = { win: 'You won!', loss: 'You lost', tie: "It's a tie", voided: 'Match voided' };
      const emojis = { win: '🏆', loss: '💤', tie: '🤝', voided: '⚠️' };
      bput('[data-bt-result-title]', titles[res] || 'Match over');
      bput('[data-bt-emoji]', emojis[res] || '🏁');
      bput('[data-bt-final]', num(s.final_my_correct) + ' – ' + num(s.final_opponent_correct) + ' correct' +
        (res === 'voided' ? ' · no reward (inactivity)' : ''));
      const rw = bq('[data-bt-result-rw]'); if (rw) rw.innerHTML = res === 'voided' ? '' : '<div class="bt-rw"><span>Reward</span><span class="bt-rw-chips">' + btRw(s.reward_bundle) + '</span></div>';
      const card = bq('[data-bt-result-card]'); if (card) card.dataset.result = res;
      if (BT.lastStatus !== 'finished') { sfx(res === 'win' ? 'win' : res === 'loss' ? 'lose' : 'reward'); refresh(); }
    }
    BT.lastStatus = status;
  }

  function btPaintQuestion(q, seconds) {
    BT.qNumber = Number(q.number);
    BT.locked = false;
    bput('[data-bt-count]', Number(q.number || 1) + ' / ' + Number(q.total || 1));
    bput('[data-bt-question]', q.question || '');
    const host = bq('[data-bt-choices]');
    if (host) {
      host.innerHTML = Object.entries(q.choices || {}).map(([letter, text]) =>
        '<button class="qz-choice" type="button" data-bt-choice="' + esc(letter) + '">' +
          '<span class="qz-choice-letter">' + esc(letter) + '</span><span>' + esc(text) + '</span></button>').join('');
    }
    btStopTick();
    BT.secs = Math.max(1, seconds);
    const total = BT.secs;
    const paint = () => {
      const ring = bq('[data-bt-ring]');
      const pct = Math.max(0, (BT.secs / total) * 100);
      if (ring) { ring.style.setProperty('--p', String(pct)); ring.classList.toggle('warn', pct <= 50 && pct > 25); ring.classList.toggle('danger', pct <= 25); }
      bput('[data-bt-secs]', String(Math.max(0, BT.secs)));
      if (BT.secs <= 0) { btStopTick(); btAnswer('', true); return; }
      BT.secs--;
    };
    paint();
    BT.tick = setInterval(paint, 1000);
  }

  async function btAnswer(letter, timedOut) {
    if (BT.locked || !BT.matchId) return;
    BT.locked = true;
    btStopTick();
    const host = bq('[data-bt-choices]');
    if (host) host.querySelectorAll('.qz-choice').forEach((b) => { b.disabled = true; });
    try {
      /* claimWithAd: every N answers the server answers {ads_required}; the ad
         plays and the SAME answer is resubmitted with the token. */
      const r = await claimWithAd('battle_submit_answer',
        { match_id: BT.matchId, answer: letter || '', timed_out: timedOut ? 1 : 0 }, 'battle_answer');
      if (letter && host) {
        const btn = host.querySelector('[data-bt-choice="' + letter + '"]');
        if (btn) btn.classList.add(r.correct ? 'correct' : 'wrong');
      }
      sfx(r.correct ? 'correct' : 'wrong');
      if (r.earned_freeze) note(bq('[data-bt-play-msg]'), '❄ Freeze unlocked — use it on your opponent!', true);
      else note(bq('[data-bt-play-msg]'), r.voided ? (r.msg || 'Match voided.') : '', true);
    } catch (err) {
      note(bq('[data-bt-play-msg]'), err.message, false);
      BT.locked = false;
    }
    setTimeout(btSync, 450);
  }

  document.addEventListener('click', async (e) => {
    const ch = e.target.closest('[data-bt-choice]');
    if (ch && !ch.disabled) { btAnswer(ch.dataset.btChoice, false); return; }

    const acc = e.target.closest('[data-bt-accept]');
    const dec = e.target.closest('[data-bt-decline]');
    if (acc || dec) {
      const b = acc || dec;
      b.disabled = true;
      try {
        const r = await legacy(acc ? 'battle_invite_accept' : 'battle_invite_decline', { invite_id: b.dataset.btAccept || b.dataset.btDecline });
        if (acc && r.match_id) { btEnterMatch(Number(r.match_id)); return; }
        btLoadHome();
      } catch (err) { note(bq('[data-bt-msg]'), err.message, false); b.disabled = false; }
      return;
    }

    /* Challenge a friend from the Friends list. The match is created when they
       accept; the invite shows under "Challenges for you" on their side. */
    const inv = e.target.closest('[data-fr-battle]');
    if (inv) {
      inv.disabled = true;
      try {
        const r = await legacy('battle_invite_send', { target_id: inv.dataset.frBattle });
        inv.textContent = 'Sent ✓';
        if (r.match_id) { sheet.open('sheetDuel'); btEnterMatch(Number(r.match_id)); }
      } catch (err) {
        inv.textContent = err.message.slice(0, 22);
        setTimeout(() => { inv.disabled = false; inv.textContent = t('fr.battle', 'Invite'); }, 2200);
      }
    }
  });

  const btFreeze = document.getElementById('btFreeze');
  if (btFreeze) btFreeze.addEventListener('click', async () => {
    if (btFreeze.disabled || !BT.matchId) return;
    btFreeze.disabled = true;
    try { const r = await legacy('battle_use_freeze', { match_id: BT.matchId }); note(bq('[data-bt-play-msg]'), r.msg || '❄ Opponent frozen!', true); sfx('lock'); }
    catch (err) { note(bq('[data-bt-play-msg]'), err.message, false); }
    btSync();
  });
  const btAddTime = document.getElementById('btAddTime');
  if (btAddTime) btAddTime.addEventListener('click', async () => {
    if (!BT.matchId || btAddTime.disabled) return;
    btAddTime.disabled = true;
    try {
      const r = await claimWithAd('battle_add_time', { match_id: BT.matchId }, 'battle_add_time');
      const bonus = Number(r.seconds || r.added || ((BT.home && BT.home.settings) || {}).ad_time_bonus_sec || 10);
      BT.secs += bonus;
      note(bq('[data-bt-play-msg]'), '+' + bonus + ' seconds', true);
    } catch (err) { note(bq('[data-bt-play-msg]'), err.message, false); }
    finally { btAddTime.disabled = false; }
  });
  const btLeave = document.getElementById('btLeave');
  if (btLeave) btLeave.addEventListener('click', async () => {
    if (!BT.matchId || !(await window.nlAsk('Leave the match? Leaving counts as a loss.'))) return;
    await legacy('battle_leave_match', { match_id: BT.matchId }).catch(() => {});
    btLoadHome();
  });
  const btCancelPrep = document.getElementById('btCancelPrep');
  if (btCancelPrep) btCancelPrep.addEventListener('click', async () => {
    if (!BT.matchId) return;
    await legacy('battle_cancel_prep', { match_id: BT.matchId }).catch(() => {});
    btLoadHome();
  });
  const btAgain = document.getElementById('btAgain');
  if (btAgain) btAgain.addEventListener('click', btLoadHome);

  /* ── send points to a friend ──────────────────────────────────────────────*/
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-fr-send]');
    if (!b) return;
    FRS.target = { id: Number(b.dataset.frSend), name: b.dataset.name || '', avatar: b.dataset.avatar || '' };
    const el = document.getElementById('sheetFriendSend');
    if (!el) return;
    const put = (s, v) => { const n = el.querySelector(s); if (n) n.textContent = v; };
    put('[data-fs-name]', FRS.target.name || 'Friend');
    put('[data-fs-min]', num(FRS.cfg.min_amount));
    put('[data-fs-max]', num(FRS.cfg.max_amount));
    put('[data-fs-bal]', num(FRS.points));
    const av = el.querySelector('[data-fs-avatar]');
    if (av && FRS.target.avatar) av.src = FRS.target.avatar;
    const input = el.querySelector('#fsAmount');
    if (input) { input.value = ''; input.min = String(FRS.cfg.min_amount || 1); input.max = String(FRS.cfg.max_amount || ''); }
    note(el.querySelector('[data-fs-msg]'), '', true);
    sheet.open('sheetFriendSend');
  });

  const fsSubmit = document.getElementById('fsSubmit');
  if (fsSubmit) {
    fsSubmit.addEventListener('click', async () => {
      const el = document.getElementById('sheetFriendSend');
      const msg = el.querySelector('[data-fs-msg]');
      const amount = Math.floor(Number(el.querySelector('#fsAmount').value || 0));
      const min = Number(FRS.cfg.min_amount || 1), max = Number(FRS.cfg.max_amount || 0);
      // The server re-checks every one of these; checking first only spares a wait.
      if (!FRS.target) return;
      if (amount < min) { note(msg, 'The minimum is ' + num(min) + ' points.', false); return; }
      if (max > 0 && amount > max) { note(msg, 'The maximum is ' + num(max) + ' points.', false); return; }
      if (amount > FRS.points) { note(msg, 'You only have ' + num(FRS.points) + ' points.', false); return; }
      fsSubmit.disabled = true;
      try {
        const r = await legacy('friends_send_points', { friend_id: FRS.target.id, amount });
        if (typeof r.balance === 'number') FRS.points = r.balance;
        el.querySelector('[data-fs-bal]').textContent = num(FRS.points);
        sfx('coins');
        note(msg, r.msg || 'Points sent.', true);
        refresh();
      } catch (err) {
        note(msg, err.message, false);
      } finally {
        fsSubmit.disabled = false;
      }
    });
  }

  /* ── Settings › Notifications (2026-11-26) ────────────────────────────────
     @learnifyapp_bot's automatic updates on/off. The switch moves at once and
     goes back if the save fails; one save at a time. */
  let botUpdatesSaving = false;
  document.addEventListener('click', async (e) => {
    const row = e.target.closest('[data-bot-updates]');
    if (!row || botUpdatesSaving) return;
    const sw = row.querySelector('.sw');
    const want = row.getAttribute('aria-checked') !== 'true';
    const paint = (on) => { row.setAttribute('aria-checked', on ? 'true' : 'false'); if (sw) sw.classList.toggle('on', on); };
    botUpdatesSaving = true; paint(want);
    try {
      const out = await legacy('bot_updates', { on: want ? '1' : '0' });
      if (!out || out.ok === false) throw new Error((out && out.msg) || 'Not saved');
      paint(!!out.on);
      toast(out.on ? 'Notifications on' : 'Notifications off', true);
    } catch (err) {
      paint(!want);
      toast((err && err.message) || 'Notifications could not be saved. Try again.', false);
    } finally { botUpdatesSaving = false; }
  });

  /* ── Language › Money sign (2026-11-26) ───────────────────────────────────
     The balances' currency: Auto (the country's) or one the player picks. Every
     amount on the page is rendered with it, so the page reloads after saving. */
  let moneySaving = false;
  document.addEventListener('click', async (e) => {
    const chip = e.target.closest('[data-nl-cur]');
    if (!chip || chip.disabled || moneySaving || chip.classList.contains('on')) return;
    moneySaving = true;
    const chips = [...document.querySelectorAll('[data-nl-cur]')];
    chips.forEach((c) => { c.disabled = true; });
    try {
      const out = await legacy('set_display_currency', { currency: chip.dataset.nlCur || '' });
      if (!out || out.ok === false) throw new Error((out && out.msg) || 'Not saved');
      chips.forEach((c) => { const on = c === chip; c.classList.toggle('on', on); c.setAttribute('aria-checked', on ? 'true' : 'false'); });
      toast('Money sign saved', true);
      setTimeout(() => location.reload(), 350);
    } catch (err) {
      chips.forEach((c) => { c.disabled = false; });
      moneySaving = false;
      toast((err && err.message) || 'The money sign could not be saved. Try again.', false);
    }
  });

  /* ── language ─────────────────────────────────────────────────────────────
     Changing language changes server-rendered markup, so the page reloads. The
     row is disabled while it saves — a second tap mid-save would race two
     set_language writes. */
  let languageSaving = false;
  document.addEventListener('click', async (e) => {
    const row = e.target.closest('[data-nl-lang]');
    if (!row || row.disabled || languageSaving) return;
    languageSaving = true;
    const rows = [...document.querySelectorAll('[data-nl-lang]')];
    rows.forEach((choice) => { choice.disabled = true; });
    const message = document.getElementById('languageSaveMessage');
    if (message) message.textContent = '';
    row.classList.add('busy');
    try {
      await legacy('set_language', { language: row.dataset.nlLang });
      document.querySelectorAll('.lang-row.on').forEach((r) => r.classList.remove('on'));
      row.classList.add('on');
      // The next page arrives in the chosen language; currency stays country-based. A curtain
      // over the reload makes the switch one step instead of a flash of the old.
      const veil = document.createElement('div');
      veil.className = 'lang-veil';
      veil.setAttribute('data-no-i18n', '');
      veil.innerHTML = '<i></i>';
      document.body.appendChild(veil);
      requestAnimationFrame(() => veil.classList.add('on'));
      setTimeout(() => location.reload(), 200);
    } catch (err) {
      rows.forEach((choice) => { choice.disabled = false; });
      row.classList.remove('busy');
      languageSaving = false;
      if (message) message.textContent = window.nlTx ? window.nlTx('Could not save your language. Please try again.') : 'Could not save your language. Please try again.';
    }
  });

  /* The Profile Background setting was removed. A player who had switched it on
     kept the flag in localStorage; clear it so nothing is left behind. */
  try { localStorage.removeItem('nl_profile_bg'); } catch (_) {}
  document.body.classList.remove('has-profile-bg');
  /* ── Telegram claim (+50) ─────────────────────────────────────────────────*/
  const tgBtn = document.getElementById('pfTelegram');
  if (tgBtn) {
    tgBtn.addEventListener('click', async () => {
      if (tgBtn.dataset.busy) return;
      tgBtn.dataset.busy = '1';
      const sub = document.getElementById('pfTelegramSub');
      /* The old app's exact behaviour: the first tap pays +50 once
         (users.telegram_claimed), and EVERY tap opens the Waiz Earn channel —
         including after it has been claimed, which is when the old version of
         this handler did nothing at all. */
      const CHANNEL = 'https://t.me/waizearn';
      const openChannel = () => {
        const TGW = window.Telegram && window.Telegram.WebApp;
        try { if (TGW && TGW.initData && TGW.openTelegramLink) { TGW.openTelegramLink(CHANNEL); return; } } catch (_) {}
        window.open(CHANNEL, '_blank', 'noopener');
      };
      try {
        await legacy('claim_telegram');
        if (sub) sub.textContent = '+50 ✓';
        refresh();
        setTimeout(openChannel, 600);
      } catch (_) {
        openChannel();
      } finally {
        delete tgBtn.dataset.busy;
      }
    });
  }

  /* ── welcome gift ─────────────────────────────────────────────────────────
     Shown once, to an account that has never claimed it. The server is the
     authority (welcome_bonus_claimed_at), so the dialog only appears when BOOT
     says it is still owed — the client never decides it on its own. */
  const wg = document.getElementById('welcomeGift');
  if (wg && window.NL_BOOT && window.NL_BOOT.welcome_gift) {
    const close = () => wg.classList.remove('open');
    requestAnimationFrame(() => wg.classList.add('open'));
    wg.addEventListener('click', (e) => { if (e.target === wg || e.target.closest('[data-wg-close]')) close(); });
    const claim = wg.querySelector('#wgClaim');
    if (claim) {
      claim.addEventListener('click', async () => {
        claim.disabled = true;
        try {
          await claimWithAd('claim_welcome_bonus', {}, 'welcome_bonus');
          close();
          refresh();
        } catch (err) {
          const n = wg.querySelector('[data-wg-msg]');
          note(n, err.message, false);
          claim.disabled = false;
        }
      });
    }
  }

  /* ── toast: one line of feedback that needs no host element ──────────────── */
  function toast(msg, ok) {
    if (!msg) return;
    let t = document.getElementById('nlToast');
    if (!t) { t = document.createElement('div'); t.id = 'nlToast'; t.className = 'nl-toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
    t.textContent = msg;
    t.classList.toggle('is-bad', ok === false);
    t.classList.remove('show'); void t.offsetWidth; t.classList.add('show');
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => t.classList.remove('show'), 2600);
  }

  /* ── home: the scrim tells us whether the player is on the home screen ─── */
  const scrimEl = document.getElementById('scrim');
  const scrimOpen = () => !!(scrimEl && scrimEl.classList.contains('open'));
  const onHome = [];
  if (scrimEl) {
    let wasOpen = scrimOpen();
    new MutationObserver(() => {
      const now = scrimOpen();
      if (now === wasOpen) return;
      wasOpen = now;
      onHome.forEach((fn) => { try { fn(!now); } catch (_) {} });
    }).observe(scrimEl, { attributes: true, attributeFilter: ['class'] });
  }

  /* ── Play & Earn: the Weekly Task card and each card's live chip ──────────
     season_task_state → progress ring, reward and countdown; BrainPass on the
     quiz card; the exam card says whether a batch is live, joined or done. */
  const PE = document.getElementById('sheetEarn');
  if (PE) {
    PE.addEventListener('sheet:open', () => {
      const put = (s, v) => { const n = PE.querySelector(s); if (n) n.textContent = v; };
      legacy('season_task_state').then((s) => {
        const tasks = s.tasks || [], done = tasks.filter((t) => t.done).length, total = tasks.length;
        const claim = !!(s.all_done && !s.claimed && !s.season_locked);
        put('[data-pe-wk-done]', done + '/' + total + ' ' + t('wk.tasks', 'tasks'));
        const ring = PE.querySelector('[data-pe-wk-ring]'); if (ring) ring.style.setProperty('--p', String(total ? done / total : 0));
        put('[data-pe-wk-title]', s.claimed ? t('wk.claimed', 'Claimed this week ✓') : claim ? t('wk.claimnow', 'All done — claim your reward!') : t('wk.finish', 'Finish all tasks this week'));
        put('[data-pe-wk-rw]', '+' + num(s.reward_wc));
        const money = String(s.reward_wc_label || '').replace(/^≈\s*/, '');
        put('[data-pe-wk-money]', money ? '≈ ' + money : '');
        const card = PE.querySelector('.pe-weekly');
        if (card) { card.classList.toggle('is-claim', claim); card.classList.toggle('is-done', !!s.claimed); }
        const cd = PE.querySelector('[data-pe-wk-cd]');
        clearInterval(PE._wk);
        if (cd && !s.season_locked && wkEndMs(s)) {
          const skew = Date.now() - Number(s.server_ts || 0) * 1000;
          cd.hidden = false;
          const tick = () => {
            if (!PE.classList.contains('open') && !PE.classList.contains('stacked')) { clearInterval(PE._wk); return; }
            cd.textContent = (s.claimed ? t('wk.newin', 'New tasks in') + ' ' : t('wk.endsin', 'Ends in') + ' ') + wkFmt(Math.max(0, Math.floor((wkEndMs(s) - (Date.now() - skew)) / 1000)));
          };
          tick(); PE._wk = setInterval(tick, 1000);
        }
      }).catch(() => {});
      legacy('get_brainpass_state').then((b) => {
        const cur = b.brainpass != null ? b.brainpass : b.current;
        const chip = PE.querySelector('[data-pe-bp] em'); if (chip) chip.textContent = num(cur) + ' / ' + num(b.max);
      }).catch(() => {});
      legacy('exam_state').then((e) => {
        const joinOpen = e.can_join && (e.can_join[1] || e.can_join[2]);
        const label = (e.can_take || e.active_batch) ? t('pe.examlive', 'Live now') : e.pending_batch ? t('pe.examjoined', 'Joined') : e.completed_batch ? t('pe.examdone', 'Done ✓')
          : joinOpen ? t('pe.examjoin', 'Join open') : e.active ? t('pe.examtoday', 'Today') : t('pe.examwed', 'Wednesday');
        const chip = PE.querySelector('[data-pe-exam]');
        if (chip) { chip.querySelector('em').textContent = label; chip.classList.toggle('is-live', !!(e.can_take || e.active_batch || joinOpen)); }
      }).catch(() => {});
    });
  }

  /* ── Weekly Task tag on the home Ranking button ───────────────────────────
     WEEKLY done/total while the week runs, CLAIM (bouncing) once every task is
     done; hidden after the claim or before the season starts. Refreshed on the
     way back to home, at most every 30 seconds. */
  const wkTagEl = document.querySelector('[data-wk-tag]');
  let wkTagAt = 0;
  async function wkTag() {
    if (!wkTagEl || !BOOT.signed_in || Date.now() - wkTagAt < 30000) return;
    wkTagAt = Date.now();
    try {
      const s = await legacy('season_task_state');
      const tasks = s.tasks || [], done = tasks.filter((t) => t.done).length;
      const claim = !!(s.all_done && !s.claimed && !s.season_locked);
      wkTagEl.hidden = !!s.claimed || !!s.season_locked || !tasks.length;
      wkTagEl.textContent = claim ? 'CLAIM' : 'WEEKLY ' + done + '/' + tasks.length;
      wkTagEl.classList.toggle('is-claim', claim);
      // The Signal Lab dock shows the same count; hand it this read instead of a second one.
      document.dispatchEvent(new CustomEvent('nl:weekly', { detail: s }));
    } catch (_) {}
  }
  if (wkTagEl) {
    setTimeout(wkTag, 2500);
    onHome.push((home) => { if (home) wkTag(); });
  }

  /* ── attention dots ───────────────────────────────────────────────────────
     The old app's applyAttentionDots(), rule for rule: a dot means unread or
     ready to collect, straight from get_notification_counts. */
  const DOT_RULES = {
    waiz_code_token: (c) => Number(c.waiz_code_token || 0) > 0,
    bonus: (c) => Number(c.bonus || 0) > 0 || Number(c.notif_promo || 0) > 0 ||
                  Number(c.custom_bonus || 0) > 0 || Number(c.quiz_cash_bonus || 0) > 0,
    rank_rewards: (c) => Number(c.rank_rewards || 0) > 0,
    daily: (c) => Number(c.daily_checkin || 0) > 0 || Number(c.daily_mission || 0) > 0,
  };
  let dotsBusy = false;
  async function paintDots() {
    if (!BOOT.signed_in || dotsBusy) return;
    dotsBusy = true;
    try {
      const r = await legacy('get_notification_counts');
      const c = (r && r.counts) || {};
      document.querySelectorAll('.ibtn-dot[data-dot]').forEach((d) => {
        const rule = DOT_RULES[d.dataset.dot];
        d.hidden = !(rule && rule(c));
      });
    } catch (_) { /* a dot is a hint; a failed poll keeps the last state */ }
    finally { dotsBusy = false; }
  }
  window.nlPaintDots = paintDots;
  paintDots();
  setInterval(() => { if (!document.hidden) paintDots(); }, 60000);
  onHome.push((home) => { if (home) paintDots(); });

  /* ── notification posts (inside Bonus) ────────────────────────────────────
     Dashboard › Notification Posts publishes bell cards. The old Bonus modal
     listed them beneath the bonus cards and opening it marked them seen, which
     is also what clears the Bonus dot. */
  function npAgo(ts) {
    const t = Date.parse(String(ts || '').replace(' ', 'T'));
    if (!isFinite(t)) return '';
    const s = Math.max(0, Math.round((Date.now() - t) / 1000));
    if (s < 60) return 'just now';
    if (s < 3600) return Math.floor(s / 60) + 'm ago';
    if (s < 86400) return Math.floor(s / 3600) + 'h ago';
    if (s < 604800) return Math.floor(s / 86400) + 'd ago';
    return new Date(t).toLocaleDateString((document.documentElement.lang || undefined), { month: 'short', day: 'numeric' });
  }
  const bonusSheetEl = document.getElementById('sheetBonus');
  if (bonusSheetEl) {
    bonusSheetEl.addEventListener('sheet:open', async () => {
      document.querySelectorAll('.ibtn-dot[data-dot="bonus"]').forEach((d) => { d.hidden = true; });
      legacy('notif_promo_mark_seen').catch(() => {});
      const host = bonusSheetEl.querySelector('[data-np-posts]');
      if (!host) return;
      let r = null;
      try { r = await legacy('notif_promo_state'); } catch (e) { r = e.payload || null; }
      const posts = r && Array.isArray(r.posts) ? r.posts : [];
      host.hidden = posts.length === 0;
      host.innerHTML = posts.length ? '<div class="card-head np-head"><span class="eyebrow">Updates</span></div>' +
        posts.map((p) => '<article class="np-post">' +
          (p.image ? '<img class="np-img" src="' + esc(media(p.image)) + '" alt="" loading="lazy" onerror="this.remove()">' : '') +
          '<div class="np-body"><b>' + esc(p.title || '') + '</b>' +
            (p.description ? '<p>' + esc(p.description) + '</p>' : '') +
            (p.created_at ? '<small>' + esc(npAgo(p.created_at)) + '</small>' : '') +
          '</div></article>').join('') : '';
    });
  }

  /* ── one-time bonus guide ─────────────────────────────────────────────────
     Rewards Manager › Quiz Cash Bonus › "One-time guided animation", and each
     bonus card's own guide flag. The featured card rises out of the Bonus
     button, holds, and returns into it — once per player: *_guide_seen clears
     the server's show_guide the moment it plays. */
  const GUIDE = { queue: [], running: false, loaded: false };
  const guideBlocked = () => {
    const ann = document.getElementById('waizAnnOverlay');
    const gift = document.getElementById('welcomeGift');
    return scrimOpen() || !!(ann && ann.classList.contains('show')) || !!(gift && gift.classList.contains('open'));
  };
  async function guideLoad() {
    if (!BOOT.signed_in || GUIDE.loaded) return;
    GUIDE.loaded = true;
    const pick = (p) => p.catch((e) => e.payload || null);
    const [q, c] = await Promise.all([pick(legacy('quiz_cash_bonus_state')), pick(legacy('custom_bonus_state'))]);
    const items = [];
    if (q && q.ok && q.enabled !== false && q.show_guide && !q.complete) {
      items.push({ kind: 'quiz_cash', title: 'Quiz Cash Bonus', money: q.display_amount || '',
                   have: Number(q.progress || 0), need: Number(q.required || 0) });
    }
    ((c && c.bonuses) || []).forEach((b) => {
      if (b && b.show_guide && b.btype !== 'quiz_cash') {
        items.push({ kind: 'bonus', id: b.id, title: b.title || 'Bonus', image: b.image || '',
                     points: Number(b.reward_points || 0), wc: Number(b.reward_wc || 0) });
      }
    });
    GUIDE.queue = items;
    guideNext();
  }
  function guideNext() {
    if (GUIDE.running || !GUIDE.queue.length) return;
    const src = document.querySelector('.ibtn[data-sheet="sheetBonus"]');
    if (!src || guideBlocked() || !src.getClientRects().length) { setTimeout(guideNext, 900); return; }
    const it = GUIDE.queue.shift();
    GUIDE.running = true;
    if (it.kind === 'quiz_cash') legacy('quiz_cash_bonus_guide_seen').catch(() => {});
    else legacy('custom_bonus_guide_seen', { bonus_id: it.id }).catch(() => {});
    let chips = '';
    if (it.money) chips += '<span class="chip is-cash">' + esc(it.money) + '</span>';
    if (it.points > 0) chips += '<span class="chip is-points"><img src="' + ICON + 'point.webp" alt="">+' + num(it.points) + '</span>';
    if (it.wc > 0) chips += '<span class="chip is-cash"><img src="' + ICON + 'waizcash.webp" alt="">+' + num(it.wc) + '</span>';
    const pct = it.need > 0 ? Math.min(100, Math.round(it.have / it.need * 100)) : 0;
    const veil = document.createElement('div');
    veil.className = 'bg-guide';
    veil.innerHTML = '<div class="bg-guide-card" role="status" aria-live="polite">' +
      (it.image ? '<img class="bg-guide-img" src="' + esc(media(it.image)) + '" alt="" onerror="this.remove()">'
                : '<span class="bg-guide-ic"><img src="' + ICON + 'notification.webp" alt=""></span>') +
      '<span class="eyebrow">New bonus</span><b>' + esc(it.title) + '</b>' +
      (chips ? '<div class="bg-guide-chips">' + chips + '</div>' : '') +
      (it.need > 0 ? '<div class="bar"><i style="width:' + pct + '%"></i></div><small>' + num(it.have) + ' / ' + num(it.need) + ' correct answers</small>' : '') +
      '<small class="bg-guide-hint">Tap Bonus to open it</small></div>';
    document.body.appendChild(veil);
    const card = veil.firstElementChild;
    const aim = () => {
      const s = src.getBoundingClientRect(), r = card.getBoundingClientRect();
      card.style.setProperty('--gx', ((s.left + s.width / 2) - (r.left + r.width / 2)).toFixed(1) + 'px');
      card.style.setProperty('--gy', ((s.top + s.height / 2) - (r.top + r.height / 2)).toFixed(1) + 'px');
    };
    aim();
    requestAnimationFrame(() => requestAnimationFrame(() => veil.classList.add('show')));
    sfx('reward');
    const done = () => {
      if (!veil.isConnected) return;
      veil.remove();
      src.classList.remove('guide-hit');
      GUIDE.running = false;
      setTimeout(guideNext, 280);
    };
    setTimeout(() => { if (!veil.isConnected) return; aim(); veil.classList.add('returning'); src.classList.add('guide-hit'); }, 3600);
    setTimeout(done, 4300);
    card.addEventListener('click', () => { done(); sheet.open('sheetBonus'); });
  }
  if (BOOT.signed_in) {
    setTimeout(guideLoad, 2000);
    window.addEventListener('waiz:announcement-closed', () => setTimeout(guideNext, 300));
  }

  /* ── Get BrainPass (sheetGetBP) ───────────────────────────────────────────
     The old get_brainpass.php funnel drawn natively: quiz warm-up, brain tip,
     quick verify, a short wait, focus boost — as many pages as Rewards Manager ›
     BrainPass & Pages sets (2–6; the last page is always the claim). Each
     page's Continue plays one Monetag rewarded ad first. The server gates
     every step (bpFlowAdvance) and owns the grant and the daily limit. */
  const BP = { el: document.getElementById('sheetGetBP'), d: null, busy: false, tick: 0 };
  const bpq = (s) => (BP.el ? BP.el.querySelector(s) : null);
  const bpPut = (s, v) => { const n = bpq(s); if (n) n.textContent = v; };
  const BP_KIND = { 1: 'quiz', 2: 'tip', 3: 'verify', 4: 'wait', 5: 'boost' };

  function bpQuestionHtml(q) {
    if (!q || !q.question) return '<div class="bp-center"><small>Loading a question…</small></div>';
    const choices = q.choices && typeof q.choices === 'object' ? Object.entries(q.choices) : [];
    return '<span class="chip bp-cat">' + esc(q.category || 'Quick check') + '</span>' +
      '<b class="bp-q">' + esc(q.question) + '</b>' +
      (String(q.type) === 'multiple_choice' && choices.length
        ? '<div class="bp-choices">' + choices.map(([k, v]) =>
            '<button class="bp-choice" type="button" data-bp-choice="' + esc(k) + '"><span>' + esc(k) + '</span><span>' + esc(v) + '</span></button>').join('') + '</div>'
        : '<input class="field bp-input" data-bp-input type="text" autocomplete="off" placeholder="Type your answer…">' +
          '<button class="btn btn-primary btn-block" type="button" data-bp-check>Check answer</button>') +
      '<button class="bp-link" type="button" data-bp-new>Try a different question</button>';
  }

  function bpRender(d) {
    if (!d || !d.steps) return;
    BP.d = d;
    clearInterval(BP.tick);
    const steps = Math.max(2, Number(d.steps));
    const step = Math.min(steps, Math.max(1, Number(d.step || 1)));
    const m = d.meter || {};
    const limit = Number(d.daily_limit || 0), today = Number(d.today || 0);
    const capped = limit > 0 && today >= limit;
    bpPut('[data-bp-title]', '+' + num(d.claim_amount || 1) + ' BrainPass');
    bpPut('[data-bp-have]', 'You have ' + num(m.brainpass || 0) + ' / ' + num(m.max || 0));
    bpPut('[data-bp-today]', num(today) + ' / ' + num(limit) + ' today');
    bpPut('[data-bp-page]', capped ? "Today's limit reached" : 'Page ' + step + ' of ' + steps);
    const segs = bpq('[data-bp-segs]');
    if (segs) segs.innerHTML = Array.from({ length: steps }, (_, i) =>
      '<i class="' + (capped ? '' : i + 1 < step ? 'done' : i + 1 === step ? 'on' : '') + '"><b>' +
        (i + 1 === steps ? '⚡' : String(i + 1)) + '</b></i>').join('');
    // Keep the quiz lobby underneath honest while this sheet sits on top of it.
    if (m.max) {
      const lobbyBp = document.querySelector('[data-qz-bp]');
      if (lobbyBp) lobbyBp.textContent = Number(m.brainpass || 0) + ' / ' + Number(m.max || 0);
      const lobbyBar = document.querySelector('[data-qz-bp-bar]');
      if (lobbyBar) lobbyBar.style.width = Math.min(100, Number(m.brainpass) / Number(m.max) * 100) + '%';
    }
    const box = bpq('[data-bp-step]');
    if (!box) return;
    const next = (label) => '<button class="btn btn-gold btn-block btn-shine" type="button" data-bp-next>' + label + '</button>';
    if (capped) {
      box.innerHTML = '<div class="bp-center"><span class="bp-ic">⏳</span><b>Come back tomorrow</b>' +
        '<small>You collected Get BrainPass ' + num(limit) + ' times today. BrainPass still recharges on its own.</small></div>';
      return;
    }
    if (step >= steps) {
      box.innerHTML = '<div class="bp-center"><span class="bp-ic bp-ic-gold"><svg viewBox="0 0 24 24"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg></span>' +
        '<span class="eyebrow">Reward ready</span><b>Claim +' + num(d.claim_amount || 1) + ' BrainPass</b>' +
        '<small>Up to your maximum of ' + num(m.max || 0) + '.</small></div>' +
        '<button class="btn btn-gold btn-block btn-shine" type="button" data-bp-claim>Claim +' + num(d.claim_amount || 1) + ' BrainPass</button>';
      return;
    }
    const kind = BP_KIND[step] || 'verify';
    if (kind === 'quiz') {
      box.innerHTML = '<span class="eyebrow">Quiz warm-up</span>' + (d.quiz_passed
        ? '<div class="bp-center"><span class="bp-ic bp-ic-ok">✓</span><b>Correct!</b><small>Continue to the next page.</small></div>' + next('Continue')
        : '<small class="bp-sub">Answer one question correctly to unlock the next page.</small>' + bpQuestionHtml(d.question));
    } else if (kind === 'tip' || kind === 'boost') {
      const tip = d.tip || {};
      box.innerHTML = '<span class="eyebrow">' + (kind === 'tip' ? 'Brain warm-up' : 'Focus boost') + '</span>' +
        '<div class="bp-tip"><span class="bp-tip-ic"><svg viewBox="0 0 24 24"><path d="M9 21h6v-1H9v1zm3-19a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2z"/></svg></span>' +
        '<span><b>' + esc(tip.t || 'Focus Boost') + '</b><small>' + esc(tip.b || '') + '</small></span></div>' + next('Continue');
    } else if (kind === 'verify') {
      box.innerHTML = '<span class="eyebrow">Quick verify</span><div class="bp-center"><span class="bp-ic bp-ic-ok">✓</span>' +
        '<b>Confirm you are ready</b><small>One tap and your BrainPass is on the way.</small></div>' + next('Verify &amp; continue');
    } else {
      let left = Math.max(0, Number(d.wait || 0));
      const total = Math.max(left, 1);
      box.innerHTML = '<span class="eyebrow">Almost there</span><div class="bp-center">' +
        '<span class="qz-ring" data-bp-ring style="--p:100"><b data-bp-left>' + left + '</b></span>' +
        '<b>Preparing your reward</b><small>Hang tight for a moment.</small></div>' + next('Continue');
      const btn = box.querySelector('[data-bp-next]');
      const paint = () => {
        const n = box.querySelector('[data-bp-left]'); if (n) n.textContent = String(left);
        const ring = box.querySelector('[data-bp-ring]'); if (ring) ring.style.setProperty('--p', String(Math.round(left / total * 100)));
        if (btn) { btn.disabled = left > 0; btn.textContent = left > 0 ? 'Please wait…' : 'Continue'; }
      };
      paint();
      if (left > 0) BP.tick = setInterval(() => { left = Math.max(0, left - 1); paint(); if (!left) clearInterval(BP.tick); }, 1000);
    }
  }

  async function bpLoad() {
    const d = await nlPost('bp_state');
    if (d && d.steps) bpRender(d);
    else note(bpq('[data-bp-msg]'), (d && d.msg) || 'Get BrainPass is unavailable right now.', false);
  }
  if (BP.el) {
    BP.el.addEventListener('sheet:open', () => { note(bpq('[data-bp-msg]'), '', true); bpLoad(); });
    BP.el.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && e.target.matches('[data-bp-input]')) { const b = bpq('[data-bp-check]'); if (b) b.click(); }
    });
    BP.el.addEventListener('click', async (e) => {
      const msg = bpq('[data-bp-msg]');
      const choice = e.target.closest('[data-bp-choice]');
      const check = e.target.closest('[data-bp-check]');
      if ((choice || check) && !BP.busy) {
        const input = bpq('[data-bp-input]');
        const answer = choice ? choice.dataset.bpChoice : String((input && input.value) || '').trim();
        if (!answer) { note(msg, 'Type your answer first.', false); return; }
        BP.busy = true;
        if (choice) choice.classList.add('is-picked');
        const r = await nlPost('bp_answer', { answer });
        BP.busy = false;
        if (choice) choice.classList.add(r.correct ? 'is-right' : 'is-wrong');
        note(msg, r.msg || '', !!r.correct);
        sfx(r.correct ? 'correct' : 'wrong');
        setTimeout(() => bpRender(r), r.correct ? 450 : 900);
        return;
      }
      if (e.target.closest('[data-bp-new]') && !BP.busy) {
        BP.busy = true;
        const r = await nlPost('bp_new');
        BP.busy = false;
        note(msg, '', true);
        bpRender(r);
        return;
      }
      const go = e.target.closest('[data-bp-next]');
      if (go && !go.disabled && !BP.busy && BP.d) {
        BP.busy = true;
        go.disabled = true;
        const page = Number(BP.d.step || 1);
        go.textContent = 'Loading ad…';
        const placement = 'get_brainpass_page_' + page;
        // Use only providers enabled for Learnify. The shared runtime rotates
        // successful button-triggered views without exposing provider names.
        let adResult = null;
        try {
          adResult = window.WaizAds ? await window.WaizAds.showRewarded({ placement, force: true,
            hint: (BP.d && BP.d.ad_network) || '', allowedNetworks: (BP.d && BP.d.ad_networks) || null }) : null;
        } catch (_) {}
        const finished = !!(adResult && adResult.filled);
        if (!finished) {
          BP.busy = false;
          go.disabled = false;
          /* showRewarded now answers WHY it missed — a burnt 90s cooldown, an
             overlay still open, or genuinely nothing to serve — and all three
             used to print the same "no ad was available", which reads as a
             broken app when the fix is simply to wait. */
          const why = !adResult ? 'The ad could not start.'
            : (adResult.paced || adResult.nonValued || adResult.half || adResult.dismissed) && window.WaizRewarded ? window.WaizRewarded.message(adResult)
            : adResult.busy ? 'An ad is already open.'
            : 'No ad was available right now.';
          note(msg, why + ' Your page was not used.', false);
          return;
        }
        const r = await nlPost('bp_advance', { from: page, ad_videos: (adResult.pair && adResult.pair.videos) || 1, ad_network: adResult.network || '', ad_value: adResult.value || '', ad_price: adResult.price == null ? '' : String(adResult.price) });
        BP.busy = false;
        note(msg, r.ok ? '' : (r.msg || 'Try again.'), !!r.ok);
        if (r && r.steps) bpRender(r); else go.disabled = false;
        return;
      }
      const claimBtn = e.target.closest('[data-bp-claim]');
      if (claimBtn && !claimBtn.disabled && !BP.busy) {
        BP.busy = true;
        claimBtn.disabled = true;
        const r = await nlPost('bp_claim');
        BP.busy = false;
        note(msg, r.msg || (r.ok ? 'BrainPass added.' : 'Could not claim.'), !!r.ok);
        if (r.ok) sfx('reward');
        if (r && r.steps) bpRender(r); else claimBtn.disabled = false;
      }
    });
  }

  /* ── 1v1 marathon strip ───────────────────────────────────────────────────
     Rewards Manager › 1v1 › "Checkpoint every N questions": one dot per
     checkpoint, a ring on the opponent's furthest one, and a pop as each is
     crossed. Every number is state.progress — the server's, never counted here. */
  function btMarathon(p) {
    const strip = bq('[data-bt-mara]');
    if (!strip || !p) return;
    const total = Number(p.checkpoints_total || 0);
    strip.hidden = total < 2;
    if (total < 2) return;
    const dots = bq('[data-bt-mara-dots]');
    const done = Number(p.checkpoints_done || 0);
    const opp = Number(p.opponent_checkpoints_done || 0);
    if (dots && dots.childElementCount !== total) dots.innerHTML = Array.from({ length: total }, () => '<i></i>').join('');
    if (dots) dots.querySelectorAll('i').forEach((d, i) => { d.classList.toggle('on', i < done); d.classList.toggle('opp', opp > 0 && i === opp - 1); });
    const left = Number(p.remaining || 0), toNext = Number(p.to_next_checkpoint || 0);
    bput('[data-bt-mara-next]', (done >= total || left <= toNext) ? num(left) + ' left' : num(toNext) + ' to next');
    bput('[data-bt-mara-pct]', Number(p.percent || 0) + '%');
    if (BT.lastCk == null || BT.lastCk < 0) { BT.lastCk = done; return; }
    if (p.at_checkpoint && done > BT.lastCk) {
      BT.lastCk = done;
      bput('[data-bt-ckpop-n]', String(done));
      const pop = bq('[data-bt-ckpop]');
      if (pop) { pop.classList.remove('on'); void pop.offsetWidth; pop.classList.add('on'); setTimeout(() => pop.classList.remove('on'), 1300); }
      sfx('reward');
    }
  }

  /* ── home object (Dashboard › Object Designer) ────────────────────────────
     hero3d.js is the old app's own engine: shape, colours and effects come from
     WAIZ_HERO_STYLE, and dragging it earns hero_drag_reward (Rewards Manager ›
     Season Task & Home Object: points, cooldown, daily cap) — paid only after a
     verified rewarded ad. It floats above EARN, sized so it never covers a
     stage button, and rests while any sheet is open. */
  const heroEl = document.getElementById('waizHero3D');
  if (heroEl && window.WaizHero3D) {
    // The globals the engine expects from the old shell.
    if (typeof window.apiPost !== 'function') {
      window.apiPost = (p) => {
        const data = Object.assign({}, p);
        const action = data.action;
        delete data.action;
        return legacy(action, data).catch((e) => e.payload || { ok: false, msg: e.message });
      };
    }
    if (typeof window.showToast !== 'function') window.showToast = (m, type) => toast(m, type !== 'error');
    if (!window.currentUser) window.currentUser = { id: BOOT.uid };
    window.updateUIForUser = () => refresh();
    let heroMoved = false;
    const heroPlace = () => {
      const earn = document.querySelector('.earn');
      if (!earn || heroMoved) return;
      const r = earn.getBoundingClientRect();
      const size = heroEl.offsetWidth || 150;
      heroEl.style.left = Math.round(r.left + r.width / 2) + 'px';
      heroEl.style.top = Math.round(Math.max(size / 2 + 96, r.top - size / 2 - 8)) + 'px';
    };
    heroPlace();
    requestAnimationFrame(heroPlace);
    heroEl.addEventListener('pointermove', (e) => { if (e.buttons) heroMoved = true; }, { passive: true });
    addEventListener('resize', heroPlace, { passive: true });
    const heroSync = (home) => { if (home) window.WaizHero3D.show(); else window.WaizHero3D.hide(); };
    heroSync(!scrimOpen());
    onHome.push(heroSync);
  }

  /* ── Reviewer ─────────────────────────────────────────────────────────────
     Level tabs over reviewer_questions (20 per page), tap-to-check practice,
     a Show answers switch and Load more. Questions arrive already localized. */
  (() => {
    const el = document.getElementById('sheetReviewer');
    if (!el) return;
    const RV = { level: 'easy', offset: 0, busy: false, seen: 0, right: 0, loaded: false };
    const list = el.querySelector('[data-rv-list]');
    const more = el.querySelector('[data-rv-more]');
    const showAll = el.querySelector('[data-rv-show]');
    const L = ['A', 'B', 'C', 'D', 'E', 'F'];
    const score = () => { const s = el.querySelector('[data-rv-score]'); if (s) s.textContent = 'Practiced ' + num(RV.seen) + ' · Correct ' + num(RV.right); };
    const keysOf = (q) => (Array.isArray(q.choices) ? q.choices.map((_, i) => L[i])
      : (q.choices && typeof q.choices === 'object' ? Object.keys(q.choices).sort() : []));
    const textsOf = (q) => keysOf(q).map((k, i) => (Array.isArray(q.choices) ? q.choices[i] : q.choices[k]));
    const correctIndex = (q) => {
      const keys = keysOf(q), texts = textsOf(q);
      const a = String(q.answer || '').trim();
      const ki = keys.indexOf(a.toUpperCase());
      if (ki >= 0) return ki;
      const t = String(q.answer_text || a).trim().toLowerCase();
      return texts.findIndex((c) => String(c).trim().toLowerCase() === t);
    };
    const card = (q, n) => {
      const ch = textsOf(q);
      return '<article class="rv-q" data-ci="' + correctIndex(q) + '">' +
        '<div class="rv-q-top"><em>#' + n + '</em>' + (q.category ? '<span data-no-i18n>' + esc(q.category) + '</span>' : '') + '</div>' +
        '<p data-no-i18n>' + esc(q.question || '') + '</p>' +
        '<div class="rv-ch">' + ch.map((c, i) => '<button type="button" data-rv-pick="' + i + '"><b>' + L[i] + '</b><span data-no-i18n>' + esc(c) + '</span></button>').join('') + '</div>' +
        '</article>';
    };
    function reveal(q, pick) {
      if (!q || q.classList.contains('done')) return;
      const ci = Number(q.dataset.ci);
      q.classList.add('done');
      q.querySelectorAll('[data-rv-pick]').forEach((b, i) => {
        if (i === ci) b.classList.add('is-right');
        else if (i === pick) b.classList.add('is-wrong');
        b.disabled = true;
      });
      if (pick !== null) { RV.seen++; if (pick === ci) RV.right++; score(); }
    }
    const revealAll = () => list.querySelectorAll('.rv-q:not(.done)').forEach((q) => reveal(q, null));
    async function load(reset) {
      if (RV.busy) return;
      RV.busy = true;
      if (reset) { RV.offset = 0; list.innerHTML = '<div class="rv-empty">Loading…</div>'; }
      more.hidden = true;
      try {
        const d = await legacy('reviewer_questions', { level: RV.level, limit: 20, offset: RV.offset });
        if (!d || d.ok === false) throw new Error((d && d.msg) || 'Could not load questions.');
        const items = d.items || [];
        const html = items.map((q, i) => card(q, RV.offset + i + 1)).join('');
        if (reset) list.innerHTML = html || '<div class="rv-empty">No questions in this level yet.</div>';
        else list.insertAdjacentHTML('beforeend', html);
        RV.offset += items.length;
        const c = el.querySelector('[data-rv-count]');
        if (c) c.textContent = num(d.total || 0) + ' questions';
        more.hidden = !d.has_more;
        RV.loaded = true;
        if (showAll.checked) revealAll();
      } catch (err) {
        if (reset) list.innerHTML = '<div class="rv-empty"><span>Could not load questions.</span><button type="button" class="btn" data-rv-retry>Try again</button></div>';
        else toast((err && err.message) || 'Could not load questions.');
      } finally {
        RV.busy = false;
      }
    }
    el.addEventListener('click', (e) => {
      const t = e.target;
      const tab = t.closest('[data-rv-level]');
      if (tab) {
        if (tab.dataset.rvLevel === RV.level && RV.loaded) return;
        el.querySelectorAll('[data-rv-level]').forEach((b) => b.classList.toggle('on', b === tab));
        RV.level = tab.dataset.rvLevel;
        load(true);
        return;
      }
      const pick = t.closest('[data-rv-pick]');
      if (pick) { reveal(pick.closest('.rv-q'), Number(pick.dataset.rvPick)); return; }
      if (t.closest('[data-rv-more]')) { load(false); return; }
      if (t.closest('[data-rv-retry]')) load(true);
    });
    showAll.addEventListener('change', () => { if (showAll.checked) revealAll(); else load(true); });
    el.addEventListener('sheet:open', () => { if (!RV.loaded) load(true); });
  })();

  /* ── Exam reminder ────────────────────────────────────────────────────────
     Only asks the server on a Wednesday (Asia/Manila) — the exam's only day —
     so the other six days cost no request. */
  (() => {
    const pin = document.getElementById('examPin');
    if (!pin) return;
    const cd = pin.querySelector('[data-exp-cd]');
    const tx = pin.querySelector('[data-exp-tx]');
    let d = null, skew = 0;
    const isWed = () => {
      if (document.cookie.indexOf('nl_exam_demo=1') !== -1) return true;
      try { return new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Manila', weekday: 'short' }).format(new Date()) === 'Wed'; } catch (_) { return true; }
    };
    const fmt = (ms) => {
      const s = Math.max(0, Math.floor(ms / 1000));
      const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), ss = s % 60;
      return (h ? h + ':' + String(m).padStart(2, '0') : String(m)) + ':' + String(ss).padStart(2, '0');
    };
    function paint() {
      if (!d || !d.active) { pin.hidden = true; return; }
      pin.classList.remove('is-live');
      if (d.active_batch || d.can_take) {
        tx.textContent = 'Your exam is live'; cd.textContent = ''; pin.classList.add('is-live'); pin.hidden = false; return;
      }
      if (d.pending_batch) {
        const st = Date.parse(((d.batches || {})[d.pending_batch] || {}).start_at || '');
        const left = st - (Date.now() + skew);
        tx.textContent = 'Exam starts in'; cd.textContent = fmt(left); pin.hidden = !(left > 0); return;
      }
      const cj = d.can_join || {};
      if (cj[1] || cj[2]) { tx.textContent = 'Weekly Exam · Join open'; cd.textContent = ''; pin.hidden = false; return; }
      pin.hidden = true;
    }
    async function load() {
      if (!isWed()) { d = null; paint(); return; }
      try {
        d = await legacy('exam_state');
        const sn = Date.parse((d && d.server_now) || '');
        skew = isNaN(sn) ? 0 : sn - Date.now();
      } catch (_) { d = null; }
      paint();
    }
    pin.addEventListener('click', () => sheet.open('sheetExam'));
    load();
    setInterval(paint, 1000);
    setInterval(load, 60000);
  })();

  /* Links marked data-tg-link (the CASHOUTS channel, 2026-10-23): inside Telegram a t.me link opens in Telegram
     itself and any other link in Telegram's browser; a normal browser just follows the link. */
  document.addEventListener('click', (e) => {
    const a = e.target.closest('a[data-tg-link]');
    const TGW = window.Telegram && window.Telegram.WebApp;
    if (!a || !(TGW && TGW.initData)) return;
    e.preventDefault();
    try {
      if (/^https:\/\/t\.me\//.test(a.href) && TGW.openTelegramLink) TGW.openTelegramLink(a.href);
      else if (TGW.openLink) TGW.openLink(a.href);
      else window.open(a.href, '_blank', 'noopener');
    } catch (_) { window.open(a.href, '_blank', 'noopener'); }
  });
})();

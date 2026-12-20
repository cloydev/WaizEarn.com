/* Learnify (new) — client runtime.
 *
 * The old app.js was 10,890 lines. This is the whole client: a sheet router, a
 * particle field, a ticker, and one fetch helper. Everything else is server-
 * rendered, because a screen that arrives finished is faster than one that
 * arrives empty and fills itself in.
 *
 * No framework and no build step, on purpose — this runs inside a Telegram
 * WebView on a phone on Philippine mobile data, where every kilobyte and every
 * main-thread frame is real.
 */
(() => {
  'use strict';

  const BOOT = window.NL_BOOT || {};
  const $  = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));

  /* ── Telegram ─────────────────────────────────────────────────────────────
     Optional: the app works in a plain browser too, so every call is guarded. */
  const TG = window.Telegram && window.Telegram.WebApp ? window.Telegram.WebApp : null;
  if (TG) { try { TG.ready(); TG.expand(); } catch (_) {} }
  const instantTgPhoto = TG && TG.initDataUnsafe && TG.initDataUnsafe.user
    ? String(TG.initDataUnsafe.user.photo_url || '') : '';
  if (/^https:\/\//i.test(instantTgPhoto)) requestAnimationFrame(() => {
    $$('.idbar-avatar,.pf-av').forEach(img => { img.src = instantTgPhoto; });
  });
  const haptic = (style) => { try { TG && TG.HapticFeedback.impactOccurred(style || 'light'); } catch (_) {} };

  /* A card image that fails to load. The seeded "Download App" bonus stored
     images/icons/lowgo.ico, which is gone from this tree; Learnify's own logo
     survives as lowgo.webp, so that is tried once before the image is hidden.
     Where lowgo.ico exists (the live host) this never runs. */
  window.nlImgFallback = function (img) {
    if (!img) return;
    if (!img.dataset.fb && /\/lowgo\.ico(\?|$)/i.test(img.src)) {
      img.dataset.fb = '1';
      img.src = img.src.replace(/lowgo\.ico/i, 'lowgo.webp');
      return;
    }
    img.style.visibility = 'hidden';
  };

  /* ── boot screen ──────────────────────────────────────────────────────────
     Hidden on the first animation frame after load, not on a timer: a fixed
     delay is a guess that is always wrong on one device or the other. */
  /* The boot screen stays until the player is READY, not merely until the HTML
     parsed: the page has loaded, the fonts are in and the account snapshot has
     been read in the background. Each step moves the bar. A hard cap means a
     slow request can never trap anyone behind the logo. */
  /* 2026-10-19 — five steps: load, fonts, auth (signed in: NL_AUTH in
     index.php), account (the snapshot) and warm (the most-opened modals' data
     and every image the sheets use are already in). On slow mobile data that
     takes longer, and that is the point: the player enters a finished app
     instead of a screen that fills in while its modals answer "log in first".
     The cap rose from 4.5 s to 15 s (25 s while a sign-in reloads the page),
     so the logo still can never trap anyone. */
  /* 2026-11-06: the window `load` event is no longer a step — it waits for
     every image and ad script on the page, none of which the first screen
     needs — and the cap is 8 s instead of 15 s. */
  const bootSteps = { fonts: false, auth: false, account: false, warm: false };
  let bootDone = false, bootReadyResolve = null;
  window.nlBootReady = new Promise((r) => { bootReadyResolve = r; });
  const hideBoot = () => {
    if (bootDone) return;
    bootDone = true;
    bootReadyResolve();
    const b = $('#boot');
    if (!b) return;
    requestAnimationFrame(() => requestAnimationFrame(() => {
      b.classList.add('gone');
      setTimeout(() => b.remove(), 500);
    }));
  };
  window.nlBootStep = (k) => {
    if (!(k in bootSteps) || bootSteps[k]) return;
    bootSteps[k] = true;
    const all = Object.keys(bootSteps).length;
    const n = Object.values(bootSteps).filter(Boolean).length;
    const bar = $('#boot .boot-bar i');
    if (bar) { bar.style.animation = 'none'; bar.style.width = Math.round((n / all) * 100) + '%'; }
    // Signal Lab status line (2026-11-11): names the next step still running.
    const msg = $('#boot [data-boot-step]');
    if (msg) msg.textContent = ({ auth: 'Signing you in…', account: 'Loading your account…', warm: 'Preparing your missions…', fonts: 'Almost ready…' })[['auth', 'account', 'warm', 'fonts'].find((s) => !bootSteps[s])] || 'Ready';
    if (n === all) setTimeout(hideBoot, 120);
  };
  if (document.readyState === 'complete') window.nlBootStep('load');
  else window.addEventListener('load', () => window.nlBootStep('load'), { once: true });
  (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve())
    .then(() => window.nlBootStep('fonts'), () => window.nlBootStep('fonts'));
  let bootCap = setTimeout(hideBoot, 8000);
  (window.NL_AUTH && typeof window.NL_AUTH.then === 'function' ? window.NL_AUTH : Promise.resolve('none')).then((s) => {
    // Signed in from Telegram: the page is reloading as the player. Keep the
    // logo up through it rather than flashing a guest screen nobody can use.
    if (s === 'reload') { clearTimeout(bootCap); bootCap = setTimeout(hideBoot, 25000); return; }
    if (s === 'failed') authFailedAt = Date.now();
    window.nlBootStep('auth');
  }, () => window.nlBootStep('auth'));

  /* ── sign-in gate + one quiet retry (2026-10-19) ───────────────────────────
     Every request waits for NL_AUTH, so nothing leaves a guest page that is
     about to reload as the player. And when a session lapses LATER (Telegram
     keeps a WebView alive longer than PHP keeps a session), a "not signed in"
     answer signs the player back in from Telegram ONCE and repeats the
     request; a stale CSRF token is swapped for the session's own and the write
     repeated once. The player sees the answer, never the lapse. */
  const AUTH_ACTIONS = new Set(['telegram_auth', 'telegram_register']);
  const NEVER = new Promise(() => {});
  const authGate = () => {
    const a = window.NL_AUTH;
    if (!a || typeof a.then !== 'function') return Promise.resolve();
    // Never longer than 20 s: a sign-in that hangs must not hold the app.
    return Promise.race([a.then((s) => (s === 'reload' ? NEVER : undefined), () => undefined),
      new Promise((r) => setTimeout(r, 20000))]);
  };
  const LOGIN_FIRST = new Set((BOOT.login_first || []).map((s) => String(s).trim().toLowerCase()));
  const saysLoginFirst = (status, json) => status === 401
    || (!!json && json.ok === false && LOGIN_FIRST.has(String(json.msg || '').trim().toLowerCase()));
  let reauthing = null, authFailedAt = 0;
  function reauth() {
    if (reauthing) return reauthing;
    // Telegram just refused this account (suspended, invalid launch): asking
    // again on every refused request would only repeat the same answer.
    if (Date.now() - authFailedAt < 30000) return Promise.resolve(false);
    if (!TG || !TG.initData || !window.FormData) return Promise.resolve(false);
    const user = (TG.initDataUnsafe && TG.initDataUnsafe.user) || {};
    const body = new FormData();
    body.append('action', 'telegram_auth');
    body.append('csrf_token', BOOT.csrf || '');
    body.append('init_data', TG.initData);
    body.append('tg_photo_url', user.photo_url || '');
    const ctl = window.AbortController ? new AbortController() : null;
    if (ctl) setTimeout(() => ctl.abort(), 15000);
    reauthing = fetch('legacy.php', { method: 'POST', body, credentials: 'same-origin', cache: 'no-store', signal: ctl ? ctl.signal : undefined })
      .then((r) => r.json()).catch(() => null)
      .then((j) => {
        if (j && j.ok && j.csrf_token) BOOT.csrf = j.csrf_token;
        // Only Telegram's own refusal backs off; a dropped connection may retry soon.
        if (j && !j.ok) authFailedAt = Date.now();
        // One sign-in serves a burst of failing requests.
        setTimeout(() => { reauthing = null; }, j && j.ok ? 20000 : 3000);
        return !!(j && j.ok);
      });
    return reauthing;
  }
  /** fetch → JSON behind the gate, with the two retries. build() makes a fresh
      request each time, so a retry carries the CURRENT csrf token. */
  async function send(action, build) {
    if (!AUTH_ACTIONS.has(action)) await authGate();
    for (let attempt = 0; ; attempt++) {
      const { url, opts } = build();
      let res, json;
      const controller = new AbortController();
      const timer = setTimeout(() => controller.abort(), opts.body instanceof FormData && [...opts.body.values()].some(v=>v instanceof Blob) ? 120000 : 25000);
      try {
        res = await fetch(url, {...opts,signal:controller.signal});
        json = await res.json().catch(error=>{if(error.name==='AbortError')throw error;return null;});
      } catch(error) { throw new Error(error.name==='AbortError' ? 'The request timed out. Please try again.' : 'No connection. Check your internet and try again.'); }
      finally { clearTimeout(timer); }
      if (attempt > 0 || AUTH_ACTIONS.has(action)) return json;
      if (saysLoginFirst(res.status, json) && await reauth()) {
        if (BOOT.signed_in) continue;
        // A page drawn for a guest cannot become the player's in place.
        let last = 0;
        try { last = Number(sessionStorage.getItem('nl_auth_reload') || 0); } catch (_) {}
        if (Date.now() - last > 60000) {
          try { sessionStorage.setItem('nl_auth_reload', String(Date.now())); } catch (_) {}
          location.reload();
          return NEVER;
        }
        return json;
      }
      if (json && json.ok === false && json.csrf_token && (json.csrf || res.status === 419)) {
        BOOT.csrf = json.csrf_token;
        continue;
      }
      return json;
    }
  }
  /* ── api ──────────────────────────────────────────────────────────────────
     One helper. Reads are GET, writes are POST and always carry the CSRF token
     the server issued for this session. */
  async function api(action, data, method) {
    const isPost = (method || 'GET') === 'POST';
    const url = BOOT.api || 'api.php';
    const json = await send(action, () => {
      const opts = { credentials: 'same-origin', cache: 'no-store' };
      let target = url + '?action=' + encodeURIComponent(action);
      if (isPost) {
        const body = new FormData();
        body.append('action', action);
        body.append('csrf', BOOT.csrf || '');
        Object.entries(data || {}).forEach(([k, v]) => body.append(k, v));
        opts.method = 'POST';
        opts.body = body;
        target = url;
      } else {
        Object.entries(data || {}).forEach(([k, v]) => {
          target += '&' + encodeURIComponent(k) + '=' + encodeURIComponent(v);
        });
      }
      return { url: target, opts };
    });
    // Social business refusals carry their own UI state, like the other apps.
    if(action==='social')return json;
    if(json?.join_required)window.WaizSocial?.requireJoin();
    if (!json || json.ok === false) throw new Error((json && json.msg) || 'That did not work.');
    return json;
  }
  window.nlApi = api;

  /* ── legacy actions ───────────────────────────────────────────────────────
     The old shell exposes ~230 POST actions — the quiz, the missions, Get Code,
     the daily check-in, the rank board, redeem, the wallet, and the WaizCash
     Conversion Journey. They are proven, they hold rules this UI has no
     business restating, and they run on the SAME session: the cookie is
     WAIZAPPSID for both apps, so a call from here is already authenticated.

     So this app REUSES them rather than re-implementing them. That is what
     keeps balances, histories and the hidden journey identical between the two
     shells while both exist — a second implementation would be a second set of
     rules, and the two would drift the first time one was edited.

     CSRF is always sent: the old handler enforces it on its protected actions
     and ignores it on the rest, so sending it every time is free. */
  /* ── read-ahead (2026-10-19) ───────────────────────────────────────────────
     While the logo is up, ONE request (nl_warm) brings the answers behind the
     most-opened modals, and each is handed to the modal that asks for it — a
     modal opened right after boot paints at once instead of waiting on mobile
     data. An answer is good for 60 s and every caller gets its own copy. Any
     action that is not a known READ throws them all away, because it may have
     changed what they say. */
  const WARM = ['get_daily_mission_state', 'get_daily_checkin_state', 'season_task_state',
    'invite_milestone_state', 'custom_bonus_state', 'quiz_cash_bonus_state', 'tricks_list'];
  const READS = new Set(WARM.concat(['nl_warm', 'audio_state', 'get_notification_counts', 'notif_promo_state',
    'get_brainpass_state', 'get_rank_data', 'rank_board', 'friends_list', 'get_wallet', 'get_earnings_record',
    'get_active_invites', 'wc2_state', 'support_get_threads', 'get_redeem_tx', 'quiz_bonus_state',
    'quiz_get_state', 'exam_state', 'exam_chat_state', 'exam_participants', 'exam_leaderboard',
    'exam_hall_of_fame', 'exam_results', 'battle_state_home', 'battle_queue_poll', 'battle_match_state',
    'reviewer_questions', 'get_waiz_code_status']));
  const ahead = new Map();   // action → { p, at }
  const copy = (v) => JSON.parse(JSON.stringify(v));
  /* An answer fetched earlier is AGED on the way out: the server's clock
     (server_ts) moves on by its age and every "seconds from now" field counts
     down by it, so a countdown built from a read-ahead answer stays exact. */
  const AGE_KEYS = /^(ends_in|resets_in|seconds_left|remaining_seconds|next_in|expires_in|ad_cooldown_seconds|cooldown_seconds)$/;
  function aged(v, secs) {
    if (!(secs > 0) || !v || typeof v !== 'object') return v;
    for (const k of Object.keys(v)) {
      const x = v[k];
      if (typeof x === 'number') { if (k === 'server_ts') v[k] = x + secs; else if (AGE_KEYS.test(k)) v[k] = Math.max(0, x - secs); }
      else if (x && typeof x === 'object') aged(x, secs);
    }
    return v;
  }
  function aheadTake(action) {
    const hit = ahead.get(action);
    if (!hit) return null;
    if (hit.at && Date.now() - hit.at > 60000) { ahead.delete(action); return null; }
    return hit.p.then((v) => aged(copy(v), hit.at ? Math.floor((Date.now() - hit.at) / 1000) : 0));
  }
  function warmReads() {
    if (!BOOT.signed_in) return Promise.resolve();
    const all = legacyRaw('nl_warm').catch(() => null);
    WARM.forEach((a) => {
      const entry = { at: 0, p: null };
      entry.p = all.then((d) => {
        const v = d && d[a];
        if (v && v.ok !== false) { entry.at = Date.now(); return v; }
        // Missing from the batch: the modal's own action, exactly as before.
        if (ahead.get(a) === entry) ahead.delete(a);
        return legacyRaw(a);
      });
      entry.p.catch(() => {});
      ahead.set(a, entry);
    });
    return all;
  }
  async function legacy(action, data) {
    if (!data || !Object.keys(data).length) { const hit = aheadTake(action); if (hit) return hit; }
    if (!READS.has(action)) ahead.clear();
    return legacyRaw(action, data);
  }
  async function legacyRaw(action, data) {
    const json = await send(action, () => {
      const body = new FormData();
      body.append('action', action);
      body.append('csrf_token', BOOT.csrf || '');
      Object.entries(data || {}).forEach(([k, v]) => body.append(k, v));
      return { url: 'legacy.php', opts: { method: 'POST', body, credentials: 'same-origin', cache: 'no-store' } };
    });
    if(json?.join_required)window.WaizSocial?.requireJoin();
    if (!json) throw new Error('That did not work. Try again.');
    // The old contract answers with ok:false + msg, not an HTTP error code.
    // The WHOLE reply rides on the error: an ad-gated action answers ok:false
    // WITH {ads_required, ad_token}, and dropping it is what stopped every
    // rewarded ad from ever playing (claimWithAd only saw the message).
    if (json.ok === false) {
      // Receipt email (2026-11-28): a withdrawal answered "add your email" before anything changed — ask once in the
      // shared sheet, then send the very same request again (shared/account-recovery.js).
      if (json.receipt_email_required && !(data && data.__wzr) && nlRecovery()) {
        if (await window.WaizRecovery.askEmail()) return legacyRaw(action, Object.assign({}, data || {}, { __wzr: '1' }));
      }
      const err = new Error(json.msg || 'That did not work.');
      err.payload = json;
      throw err;
    }
    if (json.receipt && json.receipt.to) { try { if (nlRecovery()) window.WaizRecovery.receipt(json.receipt); } catch (_) {} }
    return json;
  }
  window.nlLegacy = legacy;

  /* Receipt email + account recovery (2026-11-28): the shared module (shared/account-recovery.js), set up on first
     use. Settings › About › "Recover my old account" ([data-wzr-open]); the one-account-per-device screen offers it to
     a Telegram account that has no Learnify account here (NL_GATE, set by index.php); after a restore the app restarts
     and the module says what came back. */
  function nlRecovery() {
    const W = window.WaizRecovery;
    if (!W) return null;
    if (!nlRecovery.done) {
      nlRecovery.done = true;
      W.init({ app: 'learnify', name: 'Learnify', tx: (s) => (window.nlTx ? window.nlTx(s) : s),
        call: (op, d) => legacyRaw(op === 'email' ? 'receipt_email_save' : 'recovery_' + op, d) });
    }
    return W;
  }
  document.addEventListener('click', (e) => {
    const b = e.target && e.target.closest && e.target.closest('[data-wzr-open]');
    if (!b) return;
    e.preventDefault();
    const W = nlRecovery();
    if (W) W.open();
  });
  window.addEventListener('load', () => {
    Promise.resolve(window.NL_AUTH).then((how) => {
      const W = nlRecovery();
      if (W && how === 'failed' && window.NL_GATE && window.NL_GATE.device_blocked) W.gate(window.NL_GATE.msg);
    }).catch(() => {});
  });
  window.nlInvalidateTasks = () => { for(const key of ['get_daily_mission_state','season_task_state','wc2_state']) ahead.delete(key); };

  /* Confirmations (2026-10-22). window.confirm() is MUTED in some Telegram clients: it returns false at once and
     shows nothing, so every "Are you sure?" silently cancelled — that is how players could not withdraw. Short
     questions use Telegram's own popup (its limit is 256 characters); anything longer, or outside Telegram, gets
     an in-app sheet. Never the browser dialog. Resolves true only when the player confirms. */
  window.nlAsk = function nlAsk(message, opts) {
    const text = String(window.nlTx ? window.nlTx(String(message)) : message);
    const o = opts || {};
    return new Promise((resolve) => {
      const tgw = window.Telegram && window.Telegram.WebApp;
      try {
        // A countdown or a detailed summary needs the in-app sheet; Telegram's own popup can show neither.
        if (!o.countdown && !o.html && tgw && tgw.initData && typeof tgw.showConfirm === 'function' && text.length <= 250
            && (!tgw.isVersionAtLeast || tgw.isVersionAtLeast('6.2'))) {
          tgw.showConfirm(text, (ok) => resolve(!!ok));
          return;
        }
      } catch (_) { /* a popup already open, or an old client: use the sheet */ }
      const wrap = document.createElement('div');
      wrap.className = 'nl-ask';
      wrap.setAttribute('role', 'alertdialog');
      wrap.setAttribute('aria-modal', 'true');
      // o.title, o.html (trusted markup built by the caller) and o.countdown (seconds Confirm stays locked).
      wrap.innerHTML = '<div class="nl-ask-card">' + (o.title ? '<b class="nl-ask-title"></b>' : '')
        + '<p class="nl-ask-text"></p>' + (o.html ? '<div class="nl-ask-html">' + o.html + '</div>' : '') + '<div class="nl-ask-row">'
        + '<button type="button" class="btn btn-ghost" data-ask="no"></button>'
        + '<button type="button" class="btn ' + (o.gold ? 'btn-gold' : 'btn-primary') + '" data-ask="yes"></button></div></div>';
      wrap.querySelector('.nl-ask-text').textContent = text;
      if (o.title) wrap.querySelector('.nl-ask-title').textContent = String(window.nlTx ? window.nlTx(String(o.title)) : o.title);
      wrap.querySelector('[data-ask="no"]').textContent = o.cancel || 'Cancel';
      const yes = wrap.querySelector('[data-ask="yes"]');
      yes.textContent = o.ok || 'Confirm';
      // The countdown keeps Confirm locked until zero; the server refuses an earlier confirmation as well.
      let tick = 0;
      if (Number(o.countdown) > 0) {
        let left = Math.ceil(Number(o.countdown));
        const label = yes.textContent;
        const paint = () => { yes.textContent = left > 0 ? label + ' · ' + left : label; yes.disabled = left > 0; yes.classList.toggle('is-counting', left > 0); };
        paint();
        tick = setInterval(() => { left -= 1; paint(); if (left <= 0) { clearInterval(tick); tick = 0; } }, 1000);
      }
      let settled = false;
      const done = (v) => {
        if (settled) return; settled = true;
        if (tick) clearInterval(tick);
        document.removeEventListener('keydown', onKey, true);
        wrap.remove();
        resolve(v);
      };
      const onKey = (e) => { if (e.key === 'Escape') { e.preventDefault(); done(false); } };
      wrap.addEventListener('click', (e) => {
        const b = e.target.closest('[data-ask]');
        if (b) { if (!b.disabled) done(b.dataset.ask === 'yes'); } else if (e.target === wrap) done(false);
      });
      document.addEventListener('keydown', onKey, true);
      document.body.appendChild(wrap);
      try { wrap.querySelector('[data-ask="yes"]').focus({ preventScroll: true }); } catch (_) {}
    });
  };
  /* legacy() posts text fields only. A bonus proof is a FILE, and the old
     handler reads it from $_FILES['proof'], so uploads need a multipart body
     carrying the file under that exact name. The refused payload is kept on the
     error, because several of these actions answer a refusal WITH fresh state
     (a declined proof, an already-claimed bonus) that the screen should show. */
  async function legacyForm(action, fields, files) {
    if (!AUTH_ACTIONS.has(action)) ahead.clear();
    const json = await send(action, () => {
      const body = new FormData();
      body.append('action', action);
      body.append('csrf_token', BOOT.csrf || '');
      Object.entries(fields || {}).forEach(([k, v]) => body.append(k, v));
      Object.entries(files || {}).forEach(([k, f]) => { if (f) body.append(k, f); });
      return { url: 'legacy.php', opts: { method: 'POST', body, credentials: 'same-origin', cache: 'no-store' } };
    });
    if (!json) throw new Error('That did not go through. Try again.');
    if (json.ok === false) {
      const err = new Error(json.msg || 'That did not work.');
      err.payload = json;
      throw err;
    }
    return json;
  }
  window.nlLegacyForm = legacyForm;

  /* The warm boot step (2026-11-06): only what the FIRST screen shows waits
     behind the logo — the images actually on screen (2.5 s at most) and the
     read-ahead batch (1.5 s at most; a modal opened before it lands simply
     waits for the same request). Every other image — the sheets' art, the
     lazy ones — starts downloading the moment the app is shown, so it no
     longer competes with sign-in and balances on slow mobile data. It used
     to wait for every image on the page, up to 8 s, at the logo. */
  const later = (ms) => new Promise((r) => setTimeout(r, ms));
  function warmImages(ms) {
    const vh = window.innerHeight || 800;
    const onScreen = $$('img').filter((img) => !img.complete && img.loading !== 'lazy'
      && img.offsetParent !== null && img.getBoundingClientRect().top < vh);
    const done = Promise.all(onScreen.map((img) => (img.decode ? img.decode() : Promise.resolve()).catch(() => {})));
    return Promise.race([done, later(ms)]);
  }
  window.nlBootReady.then(() => setTimeout(() => {
    $$('img').forEach((img) => { if (img.loading === 'lazy') img.loading = 'eager'; });
  }, 400));
  authGate().then(() => Promise.all([Promise.race([warmReads().catch(() => {}), later(1500)]), warmImages(2500)]))
    .then(() => window.nlBootStep('warm'), () => window.nlBootStep('warm'));

  /* ── media paths ──────────────────────────────────────────────────────────
     Uploads are stored ROOT-ABSOLUTE ("/uploads/bonuses/x.webp") because on the
     live domain the site IS the web root. Locally it lives under /waiz/, where
     that same path points at a folder that does not exist — so half the bonus
     images 404'd here while the other half (stored as "/waiz/learnify/images/…")
     worked. The server hands over its own base, and a root-absolute path that
     does not already carry it gets it prefixed. */
  const WEB_BASE = String(BOOT.web_base || '').replace(/\/+$/, '');
  function mediaUrl(src) {
    const s = String(src == null ? '' : src).trim();
    if (!s || /^(?:https?:|data:|blob:)/i.test(s) || s.startsWith('//')) return s;
    if (s.charAt(0) === '/') return WEB_BASE && s.indexOf(WEB_BASE + '/') !== 0 ? WEB_BASE + s : s;
    return WEB_BASE + '/' + s.replace(/^\.?\//, '');
  }
  window.nlMedia = mediaUrl;

  /* ── sheets ───────────────────────────────────────────────────────────────
     Every secondary screen is a bottom sheet. Opening one pushes a history
     entry so the phone's Back gesture and Telegram's back button close it
     instead of leaving the app — the single most common way a Mini App loses
     a player. */
  /* A STACK, not a single slot.
     Opening a sheet from inside another sheet — a Bonus card opening its detail,
     Wallet opening the editor — must layer, and Back must return to the sheet
     you came from. The old single-slot version CLOSED the parent before opening
     the child, so a nested sheet looked like it did nothing and Back left the
     app entirely. The stack is the fix: push to go deeper, pop to go back. */
  const stack = [];
  const topSheet = () => stack[stack.length - 1] || null;
  /* Counts popstate events that THIS code caused. sheetBack() consumes its own
     history entry with history.back(), and that fires popstate a moment later;
     without this counter the popstate listener treated it as a second Back and
     popped the PARENT sheet too — so Back from Settings closed Profile as well,
     and every nested sheet jumped straight home. */
  let ignorePop = 0;

  function sheetOpen(id) {
    const el = document.getElementById(id);
    if (!el || topSheet() === id) return;
    // Hide the current top but KEEP it on the stack, so popping restores it.
    const prev = topSheet();
    if (prev) {
      const p = document.getElementById(prev);
      if (p) { p.classList.remove('open'); p.classList.add('stacked'); }
    }
    stack.push(id);
    $('#scrim').classList.add('open');
    document.body.classList.add('nl-sheet-open');
    el.classList.remove('stacked');
    el.classList.add('open');
    document.body.style.overflow = 'hidden';
    history.pushState({ sheet: id, depth: stack.length }, '');
    if (TG) { try { TG.BackButton.show(); } catch (_) {} }
    haptic('light');
    const body = el.querySelector('.sheet-body');
    if (body) body.scrollTop = 0;
    el.dispatchEvent(new CustomEvent('sheet:open'));
  }

  /** Go back ONE level: close the top sheet and re-show its parent. */
  function sheetBack(fromPopstate) {
    if (!stack.length) return;
    const cur = stack.pop();
    const el = document.getElementById(cur);
    if (el) el.classList.remove('open', 'stacked');

    const prev = topSheet();
    if (prev) {
      const p = document.getElementById(prev);
      if (p) { p.classList.remove('stacked'); p.classList.add('open'); }
    } else {
      $('#scrim').classList.remove('open');
    document.body.classList.remove('nl-sheet-open');
      document.body.style.overflow = '';
      if (TG) { try { TG.BackButton.hide(); } catch (_) {} }
    }
    haptic('light');
    // Only consume a history entry when the user did not arrive here BY history,
    // and mark the popstate it will cause so the listener does not pop again.
    if (!fromPopstate && history.state && history.state.sheet) {
      ignorePop++;
      history.back();
    }
  }

  /** Close every layer at once (the scrim, or Escape held on the root). */
  function sheetCloseAll() {
    // Every open layer pushed one history entry; rewind them in a single step so
    // the phone's Back gesture afterwards leaves the app instead of stepping
    // through dead entries for sheets that are already closed.
    const depth = history.state && history.state.sheet ? Number(history.state.depth || 0) : 0;
    while (stack.length) {
      const el = document.getElementById(stack.pop());
      if (el) el.classList.remove('open', 'stacked');
    }
    $('#scrim').classList.remove('open');
    document.body.classList.remove('nl-sheet-open');
    document.body.style.overflow = '';
    if (TG) { try { TG.BackButton.hide(); } catch (_) {} }
    if (depth > 0) {
      ignorePop++;
      history.go(-depth);
    }
  }

  window.addEventListener('popstate', () => {
    if (ignorePop > 0) { ignorePop--; return; }   // our own rewind, not a user Back
    if (stack.length) sheetBack(true);
  });
  if (TG) { try { TG.BackButton.onClick(() => sheetBack()); } catch (_) {} }

  document.addEventListener('click', (e) => {
    const opener = e.target.closest('[data-sheet]');
    if (opener) {
      e.preventDefault(); sheetOpen(opener.dataset.sheet);
      return;
    }
    if (e.target.closest('[data-sheet-close]')) { e.preventDefault(); sheetBack(); return; }
    if (e.target.id === 'scrim') sheetCloseAll();
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') sheetBack(); });
  window.nlSheet = { open: sheetOpen, back: sheetBack, closeAll: sheetCloseAll };

  /* ── sheet data ───────────────────────────────────────────────────────────
     A sheet carrying `data-load="<action>"` fetches that action the first time
     it opens and hands the payload to its renderer. The most-opened ones are
     answered from the read-ahead (warmReads, one request while the logo is up),
     so their first open paints at once; the rest still load on open. */
  const RENDER = {
    /* Daily Mission and Tricks render from screens.js (partials/sheets-daily.php,
       partials/sheets-tricks.php). Their old renderers were removed from here:
       two renderers for one sheet race, and the loser's markup wins. */

    /* Get Code: the settings are already on screen; only the live counters and
       the progress toward the next reward come from the server. */
    get_waiz_code_status(el, d) {
      const s = d.settings || {};
      const per = Math.max(1, Number(s.codes_per_token || 4));
      const have = Number(d.progress || d.codes || 0) % per;
      set(el, '[data-gc-progress]', have + ' / ' + per + ' codes');
      const bar = el.querySelector('[data-gc-bar]');
      if (bar) bar.style.width = Math.round((have / per) * 100) + '%';
      if (d.remaining_today != null) set(el, '[data-gc-left]', String(d.remaining_today));
    },

    /* Wallet: one row per method, the saved one marked. Editing a method never
       touches the others — the server keeps a record per method. */
    get_wallet(el, d) {
      const box = el.querySelector('[data-wl-list]');
      if (!box) return;
      // Kept so the editor can prefill without a second request.
      el._wallets = d.wallets || {};
      const wallets = d.wallets || {};
      // Marks come from the server (BOOT.wallets), because only it knows where
      // they live. The client guessing the path is what produced three 404s.
      const marks = BOOT.wallets || {};
      box.innerHTML = Object.keys(wallets).map((m) => {
        const w = wallets[m] || {};
        const set_ = (w.number || '').length > 0;
        const on = d.method === m;
        const icon = (marks[m] && marks[m].icon) || '';
        return (
          '<div class="row" style="cursor:default' + (on ? ';border-color:rgba(34,197,94,.4)' : '') + '">' +
            '<span class="row-art">' + (icon
              ? '<img src="' + esc(icon) + '" alt="">'
              : '<b>' + esc(m.slice(0, 1)) + '</b>') + '</span>' +
            '<span class="row-copy"><b>' + esc(m) + (on ? ' · selected' : '') + '</b>' +
              '<small>' + (set_ ? (w.mode === 'qr' ? 'QR code' : esc(mask(w.number))) : 'Not set up') + '</small></span>' +
            '<button class="btn btn-ghost" type="button" data-wallet-edit="' + esc(m) + '" ' +
              'style="padding:7px 12px;font-size:12px">' + (set_ ? 'Edit' : 'Set up') + '</button>' +
          '</div>'
        );
      }).join('');
    },

    /* Rankings. The period countdown is the live part, so it gets a real timer
       rather than a number that is already stale when it paints. */
    rank_board(el, d) {
      const p = d.period || {};
      set(el, '[data-rb-board]', (d.board === 'monthly' ? 'Weekly invite' : 'Weekly quiz') + ' ranking');
      set(el, '[data-rb-label]', p.label || '');
      startCountdown(el.querySelector('[data-rb-countdown]'), Number(p.ends_in || 0));

      const me = d.me || {};
      const meBox = el.querySelector('[data-rb-me]');
      if (meBox) {
        meBox.innerHTML = (me.rank
          ? '<b style="color:var(--text);font-size:15px">#' + Number(me.rank) + '</b> · ' +
            Number(me.score || 0).toLocaleString() + ' ' + esc(d.board === 'monthly' ? "friends' correct" : 'correct')
          : 'Not ranked yet');
      }

      const box = el.querySelector('[data-rb-rows]');
      if (!box) return;
      const rows = d.rows || [];
      box.innerHTML = rows.length ? rows.map((r, i) => (
        '<div class="row" style="cursor:default">' +
          '<span class="row-art"><b>' + (i + 1) + '</b></span>' +
          '<span class="row-copy"><b>' + esc(r.name || r.username || 'Member') + '</b>' +
            '<small>' + Number(r.score || 0).toLocaleString() + '</small></span>' +
          (r.reward ? '<span class="chip is-points">' + esc(r.reward_label || r.reward) + '</span>' : '') +
        '</div>'
      )).join('') : '<div class="card" style="text-align:center;color:var(--muted)">No one has scored yet this period.</div>';
    },

    invite_milestone_state(el, d) {
      set(el, '[data-iv-count]', Number(d.invited_count || 0).toLocaleString());
      const box = el.querySelector('[data-iv-tiers]');
      if (!box) return;
      const tiers = d.tiers || [];
      box.innerHTML = tiers.length ? tiers.map((t) => {
        const done = !!t.reached;
        return '<div class="row" style="cursor:default' + (done ? ';border-color:rgba(34,197,94,.35)' : '') + '">' +
          '<span class="row-art"><img src="images/icons/invitecoin.webp" alt=""></span>' +
          '<span class="row-copy"><b>' + Number(t.threshold).toLocaleString() + ' friends</b>' +
            '<small>' + (t.claimed ? 'Claimed' : done ? 'Ready to claim' :
              Number(t.remaining || 0).toLocaleString() + ' to go') + '</small></span>' +
          /* A milestone reached but not collected gets a Claim button;
             everything else shows what it pays. */
          (t.reached && !t.claimed
            ? '<button class="btn btn-gold btn-shine" type="button" data-iv-claim="' + Number(t.threshold) + '" ' +
                'style="padding:7px 12px;font-size:12px">Claim +' + Number(t.reward || 0).toLocaleString() + '</button>'
            : '<span class="chip is-points"><img src="images/icons/point.webp" alt="">' +
                Number(t.reward || 0).toLocaleString() + '</span>') + '</div>';
      }).join('') : 'No milestones configured.';
    },

    reviewer_questions(el, d) {
      set(el, '[data-rv-total]', Number(d.total || 0).toLocaleString());
      const box = el.querySelector('[data-rv-list]');
      if (!box) return;
      const items = d.items || [];
      box.innerHTML = items.length ? items.slice(0, 15).map((q) => (
        '<div class="card"><b style="font-size:13.5px;line-height:1.5">' + esc(q.question || '') + '</b>' +
          (q.category ? '<small style="display:block;color:var(--muted);margin-top:4px">' + esc(q.category) + '</small>' : '') +
        '</div>'
      )).join('') : '<div class="card" style="text-align:center;color:var(--muted)">No questions in this bank.</div>';
    },

    battle_state_home(el, d) {
      const s = d.settings || {};
      const btn = el.querySelector('#duelFind');
      const box = el.querySelector('[data-duel-body]');
      if (s.enabled === false) {
        if (btn) { btn.disabled = true; btn.textContent = '1v1 is closed right now'; }
        if (box) box.innerHTML = '<div class="card" style="text-align:center;color:var(--muted)">Check back later.</div>';
        return;
      }
      if (box) {
        // "How it works" is an animated tutorial (screens.js nlTutorial), with this server's real numbers.
        box.innerHTML = '<button type="button" class="nl-how-btn" data-duel-how>' +
          '<span class="nl-how-vis" aria-hidden="true"><i>⏱</i><i>VS</i>' + (s.freeze_enabled ? '<i>❄</i>' : '') + '<i>🏆</i></span>' +
          '<span class="nl-how-tx"><b>How it works</b><small>' + Number(s.time_per_question || 10) + 's per question · beat your rival · watch it</small></span><i class="nl-how-play" aria-hidden="true">▶</i></button>';
        const how = box.querySelector('[data-duel-how]');
        if (how) how.onclick = () => {
          if (!window.nlTutorial) return;
          const steps = [
            { k: 'duel', t: 'Find a rival', s: 'Tap Find match. You play the same questions as one other player, at the same time.' },
            { k: 'timer', t: Number(s.time_per_question || 10) + ' seconds per question', s: 'Answer faster than your rival. A correct answer scores, a wrong one or no answer does not.' },
          ];
          if (s.freeze_enabled) steps.push({ k: 'freeze', t: 'Freeze at a ' + Number(s.freeze_streak_needed || 5) + ' streak', s: 'Get ' + Number(s.freeze_streak_needed || 5) + ' right in a row to freeze your rival for ' + Number(s.freeze_duration_sec || 10) + ' seconds.' });
          steps.push({ k: 'podium', t: 'Win the match', s: 'The higher score wins the match reward. If anyone leaves early, the match is void — nobody wins or loses.' });
          window.nlTutorial('How 1v1 works', steps, { freeze: 'Streak ' + Number(s.freeze_streak_needed || 5) + ' → freeze ' + Number(s.freeze_duration_sec || 10) + 's' });
        };
      }
    },
  };

  /* One countdown implementation for every sheet that needs one. Clears itself
     when the node leaves the DOM, so switching boards never stacks timers. */
  function startCountdown(box, seconds) {
    if (!box) return;
    if (box._t) clearInterval(box._t);
    let left = Math.max(0, Math.floor(seconds));
    const cells = box.querySelectorAll('b');
    const paint = () => {
      if (!document.body.contains(box)) { clearInterval(box._t); return; }
      const d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600);
      const m = Math.floor(left % 3600 / 60), s = left % 60;
      [d, h, m, s].forEach((v, i) => { if (cells[i]) cells[i].textContent = String(v).padStart(2, '0'); });
      if (left <= 0) clearInterval(box._t);
      left--;
    };
    paint();
    box._t = setInterval(paint, 1000);
  }

  /* Earnings record. Points and XP are separate ledgers, so the tab swaps the
     list rather than filtering one array. */
  RENDER.get_earnings_record = (el, d) => {
    el._rec = d;
    paintRecord(el, 'points');
  };
  function paintRecord(el, kind) {
    const d = el._rec || {};
    const rows = d[kind] || [];
    const box = el.querySelector('[data-rec-list]');
    if (!box) return;
    box.innerHTML = rows.length ? rows.slice(0, 40).map((r) => {
      const n = Number(r.points != null ? r.points : (r.amount || 0));
      const up = n >= 0;
      return '<div class="row" style="cursor:default">' +
        '<span class="row-art"><img src="images/icons/' +
          (kind === 'xp' ? 'Achievements.webp' : 'point.webp') + '" alt=""></span>' +
        '<span class="row-copy"><b>' + esc(r.source || r.reason || 'Activity') + '</b>' +
          '<small>' + esc(String(r.created_at || '').slice(0, 16)) + '</small></span>' +
        '<b style="color:' + (up ? '#5EE9A0' : '#FCA5A5') + ';font-variant-numeric:tabular-nums">' +
          (up ? '+' : '') + n.toLocaleString() + '</b></div>';
    }).join('') : '<div class="card" style="text-align:center;color:var(--muted)">Nothing here yet.</div>';
  }
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-rec]');
    if (!t) return;
    const sheet = t.closest('.sheet');
    sheet.querySelectorAll('[data-rec]').forEach((x) => {
      const on = x === t;
      x.classList.toggle('on', on);
      x.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    paintRecord(sheet, t.dataset.rec);
  });

  /* ── writes ───────────────────────────────────────────────────────────────
     Every one of these posts to the OLD handler, which owns the validation:
     the region-aware redeem limits, the per-method account format, the
     once-only username. This client shows what the server says rather than
     duplicating a rule it would eventually disagree with. */
  const note = (el, msg, ok) => {
    if (!el) return;
    el.textContent = msg;
    el.className = 'form-note ' + (ok ? 'is-ok' : 'is-bad');
  };
  const busy = (btn, on, label) => {
    if (!btn) return;
    btn.disabled = on;
    if (on) { btn._label = btn.textContent; btn.textContent = label || 'Working…'; }
    else if (btn._label) btn.textContent = btn._label;
  };

  /* Redeem is handled in screens.js (amount preview, wallet picker, per-method fields). */

  on('#weSave', async (btn) => {
    const sheet = btn.closest('.sheet');
    const msg = sheet.querySelector('[data-we-msg]');
    const qr = sheet._qr, qrMode = !!(qr && qr.mode() === 'qr');
    if (qrMode && !qr.hasImage()) { qr.error('Upload the QR code first.'); return; }
    busy(btn, true, 'Saving…');
    try {
      await legacy('update_wallet', Object.assign({
        method: sheet.querySelector('#weMethod').value,
        acc_name: sheet.querySelector('#weName').value,
        acc_number: qrMode ? '' : sheet.querySelector('#weNumber').value,
      }, qrMode ? { payout_mode: 'qr', qr_image: qr.image() } : {}));
      note(msg, 'Wallet saved.', true);
      // The wallet list is stale now, so let it refetch on next open.
      const list = document.getElementById('sheetWallet');
      if (list) delete list.dataset.loaded;
    } catch (err) { note(msg, err.message, false); }
    finally { busy(btn, false); }
  });

  on('#peSave', async (btn) => {
    const sheet = btn.closest('.sheet');
    const msg = sheet.querySelector('[data-pe-msg]');
    const name = sheet.querySelector('#peName').value.trim();
    // The change is spent permanently, so it is confirmed before it is sent.
    if (!(await window.nlAsk('Use your one username change to become "' + name + '"?'))) return;
    busy(btn, true, 'Saving…');
    try {
      await legacy('update_profile', { username: name });
      note(msg, 'Saved. Reopening…', true);
      setTimeout(() => location.reload(), 900);
    } catch (err) { note(msg, err.message, false); }
    finally { busy(btn, false); }
  });

  /* Opening the wallet editor for one method, carrying that method's saved
     values and its own placeholder (an 11-digit number, or a PayPal email). */
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-wallet-edit]');
    if (!b) return;
    const method = b.dataset.walletEdit;
    const meta = (BOOT.wallets || {})[method] || {};
    const src = document.getElementById('sheetWallet');
    const saved = (src && src._wallets && src._wallets[method]) || {};
    const ed = document.getElementById('sheetWalletEdit');
    if (!ed) return;
    ed.querySelector('#weMethod').value = method;
    ed.querySelector('#weName').value = saved.name || '';
    ed.querySelector('#weNumber').value = saved.mode === 'qr' ? '' : (saved.number || '');
    // Account details or a QR code (2026-10-22): the QR replaces the account field for this method.
    const qrHost = ed.querySelector('[data-we-qr]'), accBox = ed.querySelector('[data-we-accf]');
    if (qrHost && window.WaizPayoutQr) {
      qrHost.innerHTML = WaizPayoutQr.switchHtml(saved.mode === 'qr' ? 'qr' : 'details', { details: 'Account details', qr: 'QR code' })
        + WaizPayoutQr.boxHtml({ url: saved.qr || '', hidden: saved.mode !== 'qr', title: 'Upload your ' + method + ' QR', hint: 'A clear screenshot of the QR your ' + method + ' app shows for receiving money.' });
      ed._qr = WaizPayoutQr.bind(qrHost, { onMode: (m) => { if (accBox) accBox.hidden = m === 'qr'; } });
    }
    set(ed, '[data-we-title]', 'Edit ' + method);
    // The account field follows the method: an email for PayPal, an 11-digit
    // number for GCash / Maya, a wallet address for TON.
    const kind = meta.type || '';
    set(ed, '[data-we-hint]', method + ({ email: ' email', ph_mobile: ' number', crypto: ' wallet address' }[kind] || ' account'));
    const accIn = ed.querySelector('#weNumber');
    accIn.type = kind === 'email' ? 'email' : kind === 'ph_mobile' ? 'tel' : 'text';
    accIn.inputMode = kind === 'email' ? 'email' : kind === 'ph_mobile' ? 'numeric' : 'text';
    accIn.maxLength = kind === 'ph_mobile' ? 11 : kind === 'email' ? 190 : 128;
    accIn.placeholder = meta.hint || '';
    note(ed.querySelector('[data-we-msg]'), '', true);
    sheetOpen('sheetWalletEdit');
  });

  const langSel = document.getElementById('stLang');
  if (langSel) langSel.addEventListener('change', async () => {
    try { await legacy('set_language', { language: langSel.value }); location.reload(); }
    catch (_) {}
  });

  function on(sel, fn) {
    const el = document.querySelector(sel);
    if (el) el.addEventListener('click', () => fn(el));
  }

  /* Weekly / monthly. The tab re-fetches rather than filtering on the client,
     because the two boards are different queries, not two views of one list. */
  document.addEventListener('click', async (e) => {
    const tab = e.target.closest('[data-board]');
    if (!tab) return;
    const sheet = tab.closest('.sheet');
    if (!sheet) return;
    sheet.querySelectorAll('[data-board]').forEach((t) => {
      const on = t === tab;
      t.classList.toggle('on', on);
      t.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    try {
      const data = await legacy('rank_board', { board: tab.dataset.board });
      RENDER.rank_board(sheet, data);
    } catch (err) {
      const box = sheet.querySelector('[data-rb-rows]');
      if (box) box.innerHTML = '<div class="card" style="color:#FCA5A5">' + esc(err.message) + '</div>';
    }
  });

  const set = (root, sel, text) => { const n = root.querySelector(sel); if (n) n.textContent = text; };
  // Account numbers are masked in the UI as well as the ledger: a wallet number
  // on screen in a shared room is the same leak as one in a log.
  const mask = (v) => {
    const s = String(v || '');
    return s.length < 5 ? s : s.slice(0, 2) + '*'.repeat(Math.max(2, s.length - 4)) + s.slice(-2);
  };

  document.addEventListener('sheet:open', () => {}, true);
  $$('.sheet[data-load]').forEach((el) => {
    el.addEventListener('sheet:open', async () => {
      if (el.dataset.loaded === '1') return;          // first open only
      const action = el.dataset.load;
      try {
        const data = await legacy(action);
        (RENDER[action] || (() => {}))(el, data);
        el.dataset.loaded = '1';
      } catch (err) {
        const body = el.querySelector('.sheet-body');
        if (body) body.insertAdjacentHTML('afterbegin',
          '<div class="card" style="border-color:rgba(239,68,68,.3);color:#FCA5A5">' + esc(err.message) + '</div>');
      }
    });
  });

  /* ── bonus: list → detail → admin card ────────────────────────────────────
     Three stacked sheets. The reward line is an admin-authored template with
     icon tokens ("5000{point} {arrow} 1,000,000{point}"), so it is expanded
     here with the app's own icons rather than printed raw. */
  const BX = { rows: [], open: null };

  const BX_ICONS = {
    point: 'images/icons/point.webp',
    points: 'images/icons/point.webp',
    wc: 'images/icons/waizcash.webp',
    waizcash: 'images/icons/waizcash.webp',
    cash: 'images/icons/waizcash.webp',
    ticket: 'images/icons/easyticket.webp',
    tickets: 'images/icons/easyticket.webp',
    easyticket: 'images/icons/easyticket.webp',
    easytickets: 'images/icons/easyticket.webp',
    /* key.ico no longer exists on disk and no copy survives, so the {key}
       reward token is a code-drawn key — the operator's rule is to draw an icon
       in code rather than generate an image file. */
    key: "data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23FBBF24' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'><circle cx='7.5' cy='15.5' r='4.5'/><path d='M10.7 12.3 21 2m-4 4 3 3m-6 0 2 2'/></svg>",
    keys: "data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23FBBF24' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'><circle cx='7.5' cy='15.5' r='4.5'/><path d='M10.7 12.3 21 2m-4 4 3 3m-6 0 2 2'/></svg>",
  };
  function bxReward(tpl) {
    const safe = esc(String(tpl || ''));
    return safe.replace(/\{(point|points|wc|waizcash|cash|peso|ticket|tickets|easyticket|easytickets|key|keys|token|tokens|xp|arrow)\}/gi,
      (_, t) => {
        const k = String(t).toLowerCase();
        if (k === 'arrow') return '<span style="color:var(--subtle)"> → </span>';
        if (k.indexOf('ticket') !== -1) return ''; // Easy Tickets retired
        if (k === 'xp') return '<span style="color:#60A5FA">⚡</span>';
        if (k === 'peso') return '<span>' + esc(BOOT.symbol || '₱') + '</span>';
        if (k === 'token' || k === 'tokens') return '🎟';
        const src = BX_ICONS[k];
        return src ? '<img src="' + src + '" alt="" style="width:13px;height:13px;vertical-align:-2px">' : '';
      });
  }
  /* Chips when the admin left reward_display blank — same precedence the old
     app uses: an explicit display line wins, otherwise the numeric fields. */
  function bxChips(b) {
    if (String(b.reward_display || '').trim()) {
      return '<span class="chip is-points">' + bxReward(b.reward_display) + '</span>';
    }
    let out = '';
    if (Number(b.reward_points) > 0) out += '<span class="chip is-points"><img src="' + BX_ICONS.point + '" alt="">+' + Number(b.reward_points).toLocaleString() + '</span>';
    if (Number(b.reward_wc) > 0) out += '<span class="chip is-cash"><img src="' + BX_ICONS.wc + '" alt="">+' + Number(b.reward_wc).toLocaleString() + '</span>';
    if (Number(b.reward_tickets) > 0) out += '<span class="chip"><img src="' + BX_ICONS.ticket + '" alt="">+' + Number(b.reward_tickets) + '</span>';
    return out;
  }
  /* The status chip + one-line summary, mirroring bcxCardStatus(). */
  function bxStatus(b) {
    if (b.claimed) return { cls: '', label: '✓ Claimed', sub: 'Completed — reward added' };
    if (b.btype === 'download') {
      const ps = String((b.proof && b.proof.status) || '');
      if (ps === 'pending') return { cls: '', label: 'Pending', sub: 'Proof under review' };
      if (ps === 'declined') return { cls: '', label: 'Declined', sub: 'Tap to submit a new proof' };
      return { cls: 'is-points', label: 'GO', sub: 'Download, upload proof, get rewarded' };
    }
    if (b.claimable) return { cls: 'is-cash', label: 'Claim', sub: 'All requirements met' };
    const next = (b.reqs || []).find((r) => !r.done);
    return { cls: 'is-points', label: 'GO',
      sub: next ? esc(next.label) + ': ' + Number(next.have || 0).toLocaleString() + '/' + Number(next.need || 0).toLocaleString()
                : 'Tap to view the requirements' };
  }

  RENDER.custom_bonus_state = (el, d) => {
    BX.rows = d.bonuses || [];
    const box = el.querySelector('[data-bx-list]');
    if (!box) return;
    box.innerHTML = BX.rows.length ? BX.rows.map((b) => {
      const st = bxStatus(b);
      const chips = bxChips(b);
      return '<button class="row" type="button" data-bx-open="' + esc(b.id) + '">' +
        '<span class="row-art">' + (b.image
          ? '<img src="' + esc(mediaUrl(b.image)) + '" alt="" onerror="nlImgFallback(this)">'
          : '<img src="' + BX_ICONS.point + '" alt="">') + '</span>' +
        '<span class="row-copy"><b>' + esc(b.title) + '</b><small>' + st.sub + '</small>' +
          (chips ? '<span style="display:flex;gap:4px;margin-top:5px;flex-wrap:wrap">' + chips + '</span>' : '') +
        '</span>' +
        '<span class="chip ' + st.cls + '">' + esc(st.label) + '</span></button>';
    }).join('') : '<div class="card" style="text-align:center;color:var(--muted)">No bonuses right now — check back soon.</div>';
  };

  /* The detail screen, laid out the way the dashboard's Bonus card editor
     defines a bonus — its three tabs, in order:

       Card            image, title, description, and the admin's own cards
       Reward & goals  the reward chips; for a TASK bonus the live requirement
                       bars and a Claim button that unlocks when every bar fills
       Proof           DOWNLOAD bonuses only: Download, the promo code, the
                       instructions, the admin's example, then the upload

     A download bonus is never claimed from here. The player submits a
     screenshot, and approving it in Task Requests is what credits the reward —
     so this screen shows the proof's real status (under review, or declined
     with the admin's note) rather than a Claim button the server would refuse. */
  function bxRenderDetail(b) {
    const sheet = document.getElementById('sheetBonusDetail');
    if (!sheet || !b) return;
    set(sheet, '[data-bx-detail-title]', b.btype === 'download' ? 'Download Bonus' : 'Bonus Task');
    const body = sheet.querySelector('[data-bx-detail]');
    if (!body) return;

    let h = '<div class="card bx-hero">' +
      '<span class="bx-hero-art">' + (b.image
        ? '<img src="' + esc(mediaUrl(b.image)) + '" alt="" onerror="nlImgFallback(this)">'
        : '<img src="' + BX_ICONS.point + '" alt="">') + '</span>' +
      '<span class="bx-hero-tx"><b>' + esc(b.title) + '</b>' +
        '<span class="bx-chips">' + bxChips(b) + '</span></span></div>';

    if (b.description) h += '<div class="card"><p class="bx-text">' + esc(b.description) + '</p></div>';

    const cards = b.cards || [];
    if (cards.length) {
      h += '<div class="card"><div class="card-head"><span class="eyebrow">Cards</span></div><div class="grid-2">' +
        cards.map((c, i) => '<button class="tile" type="button" data-bx-card="' + esc(b.id) + ':' + i + '">' +
          (c.face ? '<img class="bx-face" src="' + esc(mediaUrl(c.face)) + '" alt="" onerror="this.style.display=\'none\'">'
                  : '<span class="tile-art"><img src="' + BX_ICONS.point + '" alt=""></span>') +
          '<b>' + esc(c.title || 'View') + '</b></button>').join('') + '</div></div>';
    }

    if (b.btype === 'download') {
      h += '<div class="card"><div class="card-head"><span class="eyebrow">How to complete it</span></div>';
      if (b.download_url) {
        h += '<a class="btn btn-primary btn-block btn-shine" href="' + esc(b.download_url) + '" target="_blank" rel="noopener">⬇ Download</a>';
      }
      if (b.promo_code) {
        h += '<div class="bx-code"><span>Invite code</span><code>' + esc(b.promo_code) + '</code>' +
          '<button class="btn btn-ghost" type="button" data-bx-copy="' + esc(b.promo_code) + '">Copy</button></div>';
      }
      if (b.instructions) h += '<p class="bx-text bx-steps">' + esc(b.instructions) + '</p>';
      h += '</div>';

      const ex = b.example;
      if (ex && (ex.media || ex.title || ex.desc)) {
        h += '<div class="card"><div class="card-head"><span class="eyebrow">Example proof</span></div>' +
          (ex.title ? '<b class="bx-ex-title">' + esc(ex.title) + '</b>' : '') +
          (ex.desc ? '<p class="bx-text">' + esc(ex.desc) + '</p>' : '') +
          (ex.media ? (ex.media_type === 'video'
            ? '<video class="bx-media" src="' + esc(mediaUrl(ex.media)) + '" controls playsinline muted preload="metadata"></video>'
            : '<img class="bx-media" src="' + esc(mediaUrl(ex.media)) + '" alt="" loading="lazy">') : '') +
          '</div>';
      }

      h += '<div class="card"><div class="card-head"><span class="eyebrow">Your proof</span></div>';
      const ps = String((b.proof && b.proof.status) || '');
      if (b.claimed) {
        h += '<div class="bx-state is-ok">✓ Approved — the reward was added to your balance</div>';
      } else if (ps === 'pending') {
        h += '<div class="bx-state is-wait">⏳ Under review — you are credited as soon as it is approved</div>';
      } else {
        if (ps === 'declined' || ps === 'rejected') {
          h += '<div class="bx-state is-bad">✕ Declined' + (b.proof.admin_note ? ': ' + esc(b.proof.admin_note) : '') +
            ' — submit a new proof</div>';
        }
        h += '<label class="bx-pick">' +
            '<input type="file" hidden data-bx-proof-file accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime">' +
            '<span class="bx-pick-ic">⬆</span>' +
            '<span class="bx-pick-tx"><b data-bx-proof-name>Choose your proof</b>' +
              '<small>Screenshot up to 10MB · recording up to 25MB</small></span>' +
          '</label>' +
          '<div data-bx-proof-preview></div>' +
          '<button class="btn btn-gold btn-block btn-shine" type="button" data-bx-proof-submit="' + esc(b.id) + '" disabled>Submit proof</button>';
      }
      h += '<div class="form-note" data-bx-msg></div></div>';
    } else {
      const reqs = b.reqs || [];
      if (reqs.length) {
        h += '<div class="card"><div class="card-head"><span class="eyebrow">Goals</span></div>' +
          reqs.map((r) => {
            const have = Number(r.have || 0), need = Math.max(1, Number(r.need || 1));
            const pct = Math.min(100, Math.round((have / need) * 100));
            return '<div class="bx-req"><div class="bx-req-row"><span>' + esc(r.label || '') + '</span>' +
              '<b class="' + (r.done ? 'is-ok' : '') + '">' + have.toLocaleString() + ' / ' + need.toLocaleString() + '</b></div>' +
              '<div class="bar"><i style="width:' + pct + '%"></i></div></div>';
          }).join('') + '</div>';
      }
      h += '<div class="card">' + (b.claimed
        ? '<div class="bx-state is-ok">✓ Claimed — the reward was added to your balance</div>'
        : '<button class="btn btn-gold btn-block btn-shine" type="button" data-bx-claim="' + esc(b.id) + '"' +
            (b.claimable ? '' : ' disabled') + '>' +
            (b.claimable ? 'Claim reward' : 'Complete every goal to claim') + '</button>') +
        '<div class="form-note" data-bx-msg></div></div>';
    }
    body.innerHTML = h;
  }
  document.addEventListener('click', (e) => {
    const open = e.target.closest('[data-bx-open]');
    if (open) {
      const b = BX.rows.find((x) => String(x.id) === open.dataset.bxOpen);
      if (!b) return;
      BX.open = b;
      bxRenderDetail(b);
      sheetOpen('sheetBonusDetail');   // stacks ON TOP of the list
      return;
    }
    const card = e.target.closest('[data-bx-card]');
    if (card) {
      const [id, idx] = card.dataset.bxCard.split(':');
      const b = BX.rows.find((x) => String(x.id) === id);
      const c = b && (b.cards || [])[Number(idx)];
      if (!c) return;
      const sheet = document.getElementById('sheetBonusCard');
      set(sheet, '[data-bx-card-title]', c.title || 'Card');
      const body = sheet.querySelector('[data-bx-card]');
      if (body) {
        let h = '';
        if (c.media) {
          h += c.media_type === 'video'
            ? '<video src="' + esc(mediaUrl(c.media)) + '" style="width:100%;border-radius:14px" muted playsinline loop autoplay controls></video>'
            : '<img src="' + esc(mediaUrl(c.media)) + '" style="width:100%;border-radius:14px" alt="">';
        } else if (c.face) {
          h += '<img src="' + esc(mediaUrl(c.face)) + '" style="width:100%;border-radius:14px" alt="">';
        }
        if (c.text) h += '<div class="card"><small style="color:var(--muted);line-height:1.7">' + esc(c.text) + '</small></div>';
        if (c.button_label && c.button_url) {
          h += '<a class="btn btn-primary btn-block btn-shine" href="' + esc(c.button_url) + '" target="_blank" rel="noopener">' + esc(c.button_label) + '</a>';
        }
        body.innerHTML = h || '<div class="card" style="text-align:center;color:var(--muted)">Nothing here yet.</div>';
      }
      sheetOpen('sheetBonusCard');     // third level, over the detail
      return;
    }
    const copy = e.target.closest('[data-bx-copy]');
    if (copy) {
      const code = copy.dataset.bxCopy;
      try { navigator.clipboard.writeText(code); copy.textContent = 'Copied'; setTimeout(() => { copy.textContent = 'Copy'; }, 1600); } catch (_) {}
    }
  });

  /* ── bonus: proof upload + task claim ─────────────────────────────────────
     Both answer with `state` — the whole custom_bonus_state — whether they
     succeed or refuse, so the list and the open detail repaint from the
     server's truth: a declined proof, a claim already made on another device,
     a requirement that moved. */
  const BXF = { file: null, url: '' };

  function bxApplyState(state, openId) {
    if (!state || !Array.isArray(state.bonuses)) return;
    BX.rows = state.bonuses;
    const list = document.getElementById('sheetBonus');
    if (list) RENDER.custom_bonus_state(list, state);
    const b = BX.rows.find((x) => String(x.id) === String(openId));
    if (b) { BX.open = b; bxRenderDetail(b); }
  }
  const bxMsg = () => document.querySelector('#sheetBonusDetail [data-bx-msg]');

  document.addEventListener('change', (e) => {
    const input = e.target.closest('[data-bx-proof-file]');
    if (!input) return;
    const sheet = input.closest('.sheet');
    const btn = sheet.querySelector('[data-bx-proof-submit]');
    const name = sheet.querySelector('[data-bx-proof-name]');
    const prev = sheet.querySelector('[data-bx-proof-preview]');
    if (BXF.url) { URL.revokeObjectURL(BXF.url); BXF.url = ''; }
    BXF.file = null;
    if (btn) btn.disabled = true;
    if (prev) prev.innerHTML = '';
    const f = input.files && input.files[0];
    if (!f) return;
    /* The same types and ceilings the old client enforces, so a file this
       screen accepts is never one the server rejects after a long upload. */
    const isVideo = /^video\//.test(f.type);
    if (!/^(image\/(jpeg|png|webp)|video\/(mp4|webm|quicktime))$/.test(f.type)) {
      input.value = '';
      note(bxMsg(), 'Upload a screenshot (JPG/PNG/WebP) or a screen recording (MP4/WebM/MOV).', false);
      return;
    }
    if (f.size > (isVideo ? 25 : 10) * 1048576) {
      input.value = '';
      note(bxMsg(), (isVideo ? 'Video' : 'Image') + ' is too large. Max ' + (isVideo ? 25 : 10) + 'MB.', false);
      return;
    }
    BXF.file = f;
    BXF.url = URL.createObjectURL(f);
    if (name) name.textContent = f.name;
    if (prev) {
      prev.innerHTML = isVideo
        ? '<video class="bx-media" src="' + BXF.url + '" controls playsinline muted></video>'
        : '<img class="bx-media" src="' + BXF.url + '" alt="">';
    }
    note(bxMsg(), '', true);
    if (btn) btn.disabled = false;
  });

  document.addEventListener('click', async (e) => {
    const sub = e.target.closest('[data-bx-proof-submit]');
    if (sub) {
      if (sub.disabled) return;
      if (!BXF.file) { note(bxMsg(), 'Choose your proof first.', false); return; }
      const id = sub.dataset.bxProofSubmit;
      busy(sub, true, 'Uploading…');
      try {
        const r = await legacyForm('custom_bonus_submit_proof', { bonus_id: id }, { proof: BXF.file });
        BXF.file = null;
        bxApplyState(r.state, id);
        note(bxMsg(), r.msg || 'Proof submitted. Pending admin review.', true);
      } catch (err) {
        busy(sub, false);
        if (err.payload && err.payload.state) bxApplyState(err.payload.state, id);
        note(bxMsg(), err.message, false);
      }
      return;
    }
    const cl = e.target.closest('[data-bx-claim]');
    if (cl) {
      if (cl.disabled) return;
      const id = cl.dataset.bxClaim;
      busy(cl, true, 'Claiming…');
      try {
        const r = await legacyForm('custom_bonus_claim', { bonus_id: id });
        bxApplyState(r.state, id);
        note(bxMsg(), r.msg || 'Bonus claimed.', true);
        refresh();
      } catch (err) {
        busy(cl, false);
        if (err.payload && err.payload.state) bxApplyState(err.payload.state, id);
        note(bxMsg(), err.message, false);
      }
    }
  });
  /* ── rewarded ads ─────────────────────────────────────────────────────────
     The platform's two-step flow, copied from waiz-monetag.js: call the action
     with no token; if it answers {ads_required, ad_token}, show the rewarded
     ad with that token as the ymid, then call again with the token and a proof
     payload. The server consumes the token exactly once, which is what makes
     the reward real rather than something a client can claim by asking twice.

     Every ad placement in this app goes through here:
       daily_mission_<n>   the 10/25/50/75/100% reward nodes
       quiz_bundle_collect the quiz reward-progress button
       quiz_add_time       +20 seconds
       get_code / brainpass their own funnels
  */
  const FLOW_PLACEMENTS = new Set(['quiz_answer', 'battle_answer']);
  async function claimWithAd(action, params, placement, options = {}) {
    /* RichAds requires a user-triggered call. This function itself is invoked
       by the reward button handler; initialize early, then preserve the chosen
       network returned by the server after its single-use token is issued. */
    // e.payload is the server's reply. Without it an {ads_required, ad_token}
    // refusal looked like a plain error, and the ad never showed.
    const first = await legacy(action, params || {}).catch((e) => e.payload || { ok: false, msg: e.message });
    if (first && first.ok) return first;
    if (!first || !first.ads_required || !first.ad_token) {
      throw Object.assign(new Error((first && first.msg) || 'That could not be claimed.'), { payload: first });
    }
    const startedAt = Date.now();
    let hiddenDuringAd = false;
    const onVis = () => { if (document.hidden) hiddenDuringAd = true; };
    document.addEventListener('visibilitychange', onVis, true);

    /* Monetag ⇄ RichAds alternate on every rewarded ad, from every button
       (shared/waiz-richads.js): the network that did NOT serve last goes
       first, the other one covers a no-fill, and the server's ad_network is
       only the tie-break on a device that has no memory yet. The proof names
       the network that actually served. */
    let filled = false;
    let network = ['richads', 'monetag', 'adsgram'].includes(first.ad_network) ? first.ad_network : 'monetag';
    /* The zone is a dashboard setting, so the SDK global is named after
       whatever zone the server actually loaded. Calling show_11625724 by name
       meant that the moment an operator changed Learnify's zone in Ad
       Management, this looked up a function that no longer existed and every
       rewarded claim died silently. Read the zone off the tag the server
       emitted, and keep the shipped zone as the last resort. */
    const monetagZone = () => {
      const cfg = window.WAIZ_MINI_APP_ADS && window.WAIZ_MINI_APP_ADS.monetag_zone;
      if (cfg) return String(cfg);
      const tag = document.querySelector('script[data-sdk^="show_"]');
      return tag ? String(tag.dataset.sdk).slice(5) : '11625724';
    };
    const monetag = async () => {
      const show = window['show_' + monetagZone()];
      if (typeof show !== 'function') return false;
      // Monetag resolves with its verdict ({reward_event_type, estimated_price});
      // hand it back so the rotation can pay only a `valued` impression.
      const verdict = await show({
        type: 'end', ymid: first.ad_token,
        requestVar: placement || action, request_var: placement || action,
        catchIfNoFeed: true,
      });
      return verdict && typeof verdict === 'object' ? verdict : true;
    };
    let richResult = null;
    let outcome = null;
    try {
      if (window.WaizRewarded) {
        outcome = await window.WaizRewarded.play({
          app: 'learnify', placement: placement || action, ymid: first.ad_token,
          format: options.format || '', rewardLabel: options.rewardLabel || '',
          hint: first.ad_network, monetag,
          adsgramBlockId: first.adsgram_block_id || '',
          allowedNetworks: first.ad_networks,
          monetagReady: window.WAIZ_MINI_APP_ADS?.monetag_enabled !== false,
          /* Button eligibility is checked by its feature handler, and the
             server validates the completed ad. There is no shared ad pace. */
          pace: 'server',
        });
      } else {
        // The adapter failed to load: Monetag alone, exactly as before it existed.
        if (network === 'monetag' && window.WAIZ_MINI_APP_ADS?.monetag_enabled !== false) {
          let watchdog;
          try {
            const verdict = await Promise.race([monetag(),new Promise((_,reject)=>{watchdog=setTimeout(()=>reject(new Error('The ad stopped responding. Close it and reopen Learnify to try again.')),150000);})]);
            outcome = verdict ? {filled:true,network:'monetag',value:verdict.reward_event_type || '',price:verdict.estimated_price ?? null} : {filled:false};
          } finally { clearTimeout(watchdog); }
        } else outcome = {filled:false};
      }
    } finally {
      document.removeEventListener('visibilitychange', onVis, true);
    }
    if (outcome && outcome.filled) { filled = true; network = outcome.network; richResult = outcome.richads || null; }
    if (!filled) {
      // Paced (anti-spam), not counted by Monetag, dismissed, busy or empty —
      // one shared sentence per reason, the same in every app.
      const err = new Error(window.WaizRewarded && window.WaizRewarded.message ? window.WaizRewarded.message(outcome)
        : 'The ad did not finish. Try again in a moment.');
      if (outcome && outcome.paced) err.wait = outcome.wait;
      throw err;
    }

    // The proof mirrors what the old client sends, so server-side risk checks
    // see the same signals from either shell.
    const proof = {
      /* ymid is our own single-use claim token, not a Monetag-specific field.
         Blanking it for RichAds meant a RichAds-served reward was paid with
         nothing tying the impression to the token, so it could never be
         reconciled or audited afterwards. */
      network: network, filled: true, ymid: first.ad_token,
      ad_format: (outcome && outcome.format) || 'end',
      // Monetag's own verdict and price for this impression (empty for RichAds).
      ad_value: (outcome && outcome.value) || '', ad_price: outcome && outcome.price != null ? outcome.price : null,
      richads_result: network === 'richads' ? richResult : null,
      adsgram_result: network === 'adsgram' ? outcome.adsgram : null,
      adsgram_block_id: network === 'adsgram' ? outcome.blockId : '',
      // One tap = Monetag + AdsGram = one ad (2026-10-31): the pair's videos, checked by the server.
      pair: (outcome && outcome.pair) || null,
      request_var: placement || action, duration_ms: Math.max(0, Date.now() - startedAt),
      placement: placement || action, blocked: !!window.__waizSecurityBlocked,
      hidden_during_ad: hiddenDuringAd,
      tg_platform: (TG && TG.platform) || '', webdriver: !!navigator.webdriver, ts: Date.now(),
    };
    /* The proof with the SAME single-use token. A dropped connection after a
       watched ad used to lose the reward; a network failure is retried (a
       refusal — ok:false — is final, and the token can only be spent once). */
    const send = () => legacy(action, Object.assign({}, params, {
      ad_token: first.ad_token, ad_proof: JSON.stringify(proof),
    }));
    let lastErr = null;
    for (const wait of [0, 1200, 3000, 6000]) {
      if (wait) await new Promise((r) => setTimeout(r, wait));
      try { return await send(); }
      catch (err) { lastErr = err; if (err && err.payload) throw err; }
    }
    throw lastErr || new Error('The reward could not be confirmed. Try again.');
  }
  window.nlClaimWithAd = claimWithAd;

  /* ── quiz ─────────────────────────────────────────────────────────────────
     Lobby → play → back to lobby. Every number shown comes from the server:
     the question count, the per-question seconds and the BrainPass cost are all
     read off quiz_start's `config`, because the dashboard owns them and a
     constant here would disagree with what is actually enforced. */
  const QZ = { sheet: null, session: null, cfg: null, tier: 'easy', secs: 0, timer: 0, locked: false };
  window.nlAdBreakSafe = () => !QZ.session && !document.body.classList.contains('nl-sheet-open');

  function qzEl(sel) { return QZ.sheet ? QZ.sheet.querySelector(sel) : null; }
  function qzShow(playing) {
    if (!playing) qzBonusMode(false);
    const lobby = qzEl('[data-qz-lobby]'), play = qzEl('[data-qz-play]');
    if (lobby) lobby.hidden = !!playing;
    if (play) play.hidden = !playing;
  }

  async function qzLoadLobby() {
    if (!QZ.sheet) return;
    try {
      const s = await legacy('quiz_get_state');
      const bp = await legacy('get_brainpass_state').catch(() => null);
      if (bp && bp.ok) {
        const have = Number(bp.brainpass || 0), max = Number(bp.max || 1);
        set(QZ.sheet, '[data-qz-bp]', have + ' / ' + max);
        const bar = qzEl('[data-qz-bp-bar]');
        if (bar) bar.style.width = Math.round((have / Math.max(1, max)) * 100) + '%';
        const next = Number(bp.next_recharge_in || 0);
        set(QZ.sheet, '[data-qz-bp-sub]', have >= max ? 'Full'
          : '+1 in ' + Math.max(1, Math.ceil(next / 60)) + 'm');
      }
      qzPaintMeter(s && s.bundle_meter);
      /* The operator's rule: a round CANNOT be continued after leaving the app.
         An unfinished session found on open is ended (quiz_abandon) instead of
         resumed. The BrainPass was spent when it started, so nothing is
         refunded — which is exactly what makes walking away a real choice. */
      if (s && s.active) {
        await legacy('quiz_abandon').catch(() => null);
        note(qzEl('[data-qz-collect-msg]'), 'Your last round ended when you left the app.', false);
      }
      QZ.session = null;
      qzShow(false);
    } catch (err) {
      note(qzEl('[data-qz-collect-msg]'), err.message, false);
    }
  }

  /* Reward progress: correct answers toward the FIXED reward (Rewards Manager ›
     Quiz Rewards › Progress reward). The meter's running reward value is never
     shown — a player sees the configured Points, WaizCash and XP amount, not a partial reward. */
  function qzPaintMeter(m) {
    if (!m || !QZ.sheet) return;
    const t = Math.max(1, Number(m.target || QZ.sheet.dataset.qzTarget || 20));
    const p = Math.min(t, Number(m.progress || 0));
    const pct = Math.round((p / t) * 100) + '%';
    set(QZ.sheet, '[data-qz-meter-txt]', m.ready ? 'Reward ready' : p + ' / ' + t);
    set(QZ.sheet, '[data-qz-goal]', String(p));
    set(QZ.sheet, '[data-qz-goal-t]', String(t));
    const b1 = qzEl('[data-qz-meter-bar]'); if (b1) b1.style.width = pct;
    const b2 = qzEl('[data-qz-meter-bar2]'); if (b2) b2.style.width = pct;
    const reward = qzEl('[data-qz-reward]'); if (reward) reward.classList.toggle('is-ready', !!m.ready);
    const pts = Number(QZ.sheet.dataset.qzPoints || 0), xp = Number(QZ.sheet.dataset.qzXp || 0);
    const wc = m.ready && m.reward_waiz_cash != null ? Number(m.reward_waiz_cash) : Number(QZ.sheet.dataset.qzWaizCash || 0);
    const rewardParts = [];
    if (pts > 0) rewardParts.push('+' + pts.toLocaleString() + ' points');
    if (wc > 0) rewardParts.push('+' + wc.toFixed(2) + ' WaizCash');
    if (xp > 0) rewardParts.push('+' + xp + ' XP');
    const label = rewardParts.length ? 'Collect ' + rewardParts.join(' · ') : 'Collect reward';
    const lobbyBtn = qzEl('#qzCollect');
    // Always on screen; clickable only when the progress is full (20 / 20).
    if (lobbyBtn) {
      lobbyBtn.hidden = false;
      lobbyBtn.disabled = !m.ready;
      lobbyBtn.classList.toggle('is-locked', !m.ready);
      lobbyBtn.lastChild.textContent = m.ready ? label : label + ' · ' + p + '/' + t;
    }
    const playBtn = qzEl('#qzCollectPlay'); if (playBtn) playBtn.hidden = !m.ready;
  }
  /* The ring is a conic-gradient driven by --p, so the countdown never touches
     layout. It turns amber at half and red in the last quarter. */
  function qzTick() {
    const ring = qzEl('[data-qz-ring]');
    if (!ring || !QZ.cfg) return;
    const total = Math.max(1, Number(QZ.cfg.time_limit || 12));
    const pct = Math.max(0, (QZ.secs / total) * 100);
    ring.style.setProperty('--p', String(pct));
    ring.classList.toggle('warn', pct <= 50 && pct > 25);
    ring.classList.toggle('danger', pct <= 25);
    set(QZ.sheet, '[data-qz-secs]', String(QZ.secs));
    if (QZ.secs <= 0) { clearInterval(QZ.timer); QZ.timer = 0; qzAnswer('', true); return; }
    QZ.secs--;
  }
  function qzStartTimer() {
    clearInterval(QZ.timer);
    QZ.secs = Math.max(1, Number((QZ.cfg && QZ.cfg.time_limit) || 12));
    qzTick();
    QZ.timer = setInterval(qzTick, 1000);
  }

  /* One step dot per question: blue = now, green = correct, red = missed. */
  function qzPaintSteps(current, total) {
    const host = qzEl('[data-qz-steps]');
    if (!host) return;
    total = Math.max(1, Number(total || 1));
    const marks = QZ.marks || {};
    host.style.setProperty('--n', String(total));
    host.innerHTML = Array.from({ length: total }, (_, i) => {
      const n = i + 1;
      const cls = marks[n] === true ? 'ok' : marks[n] === false ? 'no' : n === current ? 'on' : '';
      return '<i class="' + cls + '"></i>';
    }).join('');
  }

  function qzPaintQuestion(q) {
    if (!q || !QZ.sheet) return;
    QZ.locked = false;
    // Kept so the next answer can report the question number the server expects.
    if (QZ.session) QZ.session.question = q;
    set(QZ.sheet, '[data-qz-num]', String(Number(q.number || 1)));
    set(QZ.sheet, '[data-qz-total]', String(Number(q.total || 0)));
    const cat = qzEl('[data-qz-cat]');
    if (cat) { cat.hidden = !q.category; cat.textContent = String(q.category || ''); }
    set(QZ.sheet, '[data-qz-question]', q.question || '');
    qzPaintSteps(Number(q.number || 1), Number(q.total || 1));
    const host = qzEl('[data-qz-choices]');
    if (host) {
      host.innerHTML = Object.entries(q.choices || {}).map(([letter, text]) => (
        '<button class="qz-choice" type="button" data-choice="' + esc(letter) + '">' +
          '<span class="qz-choice-letter">' + esc(letter) + '</span><span>' + esc(text) + '</span></button>'
      )).join('');
    }
    note(qzEl('[data-qz-play-msg]'), '', true);
    qzStartTimer();
  }

  /* Everything after the server graded a question — an answer, a timeout or a
     Correct (ad). Colours the choices, marks the step, moves the meter. */
  function qzAfterAnswer(r, letter) {
    const host = qzEl('[data-qz-choices]');
    const q = (QZ.session && QZ.session.question) || {};
    const right = String(r.correct_answer || '').slice(0, 1);
    if (host) {
      host.querySelectorAll('.qz-choice').forEach((b) => {
        b.disabled = true;
        const c = b.dataset.choice;
        if (c === right) b.classList.add('correct');
        else if (c === letter && !r.correct) b.classList.add('wrong');
      });
    }
    QZ.marks = QZ.marks || {};
    QZ.marks[Number(q.number || 0)] = !!r.correct;
    qzPaintSteps(Number(q.number || 0), Number(q.total || 1));
    qzPaintMeter(r.bundle_meter);
    try { if (window.WaizSFX) window.WaizSFX.play(r.correct ? 'correct' : 'wrong'); } catch (_) {}
    setTimeout(() => {
      if (r.finished || !r.next_question) {
        const got = Object.values(QZ.marks || {}).filter(Boolean).length;
        QZ.session = null;
        qzShow(false);
        qzLoadLobby().then(() => note(qzEl('[data-qz-collect-msg]'), 'Round complete · ' + got + ' correct', true));
        refresh();
        return;
      }
      qzMaybeBonus(r.next_question);
    }, 900);
  }

  async function qzAnswer(letter, skipped) {
    if (QZ.locked) return;
    QZ.locked = true;
    clearInterval(QZ.timer); QZ.timer = 0;
    const host = qzEl('[data-qz-choices]');
    if (host) host.querySelectorAll('.qz-choice').forEach((b) => { b.disabled = true; });
    try {
      /* The handler reads `skip` and `question_number`. claimWithAd, because
         every N answered questions the server asks for a rewarded ad before it
         grades — the ad plays and the SAME answer is resubmitted with its token. */
      const q = (QZ.session && QZ.session.question) || {};
      const r = await claimWithAd('quiz_answer', {
        answer: letter || '',
        skip: skipped ? 1 : 0,
        question_number: Number(q.number || 0),
      }, 'quiz_answer');
      qzAfterAnswer(r, letter);
    } catch (err) {
      QZ.locked = false;
      if (host) host.querySelectorAll('.qz-choice').forEach((b) => { b.disabled = false; });
      note(qzEl('[data-qz-play-msg]'), err.message, false);
    }
  }
  document.addEventListener('click', async (e) => {
    const sheet = document.getElementById('sheetQuiz');
    if (!sheet) return;

    const tier = e.target.closest('[data-qz-tier]');
    if (tier) {
      QZ.tier = tier.dataset.qzTier;
      sheet.querySelectorAll('[data-qz-tier]').forEach((t) => t.classList.toggle('on', t === tier));
      return;
    }

    const card = e.target.closest('[data-qz-card]');
    if (card) {
      QZ.sheet = sheet;
      const msg = qzEl('[data-qz-collect-msg]');
      note(msg, 'Starting…', true);
      try {
        const r = await legacy('quiz_start', { difficulty: card.dataset.qzCard, tier: QZ.tier });
        QZ.session = r; QZ.cfg = r.config || {};
        note(msg, '', true);
        QZ.marks = {};
        qzShow(true);
        qzPaintQuestion(r.question);
        qzPaintMeter(r.bundle_meter);
        qzBonusSync();
      } catch (err) {
        note(msg, err.message, false);
        // Out of BrainPass: take the player straight to Get BrainPass.
        if (/brainpass/i.test(err.message) && window.nlSheet) setTimeout(() => window.nlSheet.open('sheetGetBP'), 700);
      }
      return;
    }

    const choice = e.target.closest('.qz-choice');
    if (choice && !choice.disabled) { QZ.sheet = sheet; qzAnswer(choice.dataset.choice, false); }
  });

  /* Collect = the reward-progress ad placement (quiz_bundle_collect): from the
     lobby, or right inside the round the moment the progress fills. */
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('#qzCollect, #qzCollectPlay');
    if (!b || b.disabled) return;
    QZ.sheet = document.getElementById('sheetQuiz');
    const inPlay = b.id === 'qzCollectPlay';
    const msg = qzEl(inPlay ? '[data-qz-play-msg]' : '[data-qz-collect-msg]');
    b.disabled = true;
    const wasTicking = inPlay && QZ.timer;
    if (wasTicking) { clearInterval(QZ.timer); QZ.timer = 0; }       // the clock waits while the ad plays
    try {
      const r = await claimWithAd('quiz_claim_bundle', {}, 'quiz_bundle_collect');
      const got = [];
      if (Number(r.points) > 0) got.push('+' + Number(r.points).toLocaleString() + ' points');
      if (Number(r.waiz_cash) > 0) got.push('+' + Number(r.waiz_cash).toFixed(2) + ' WaizCash');
      if (Number(r.xp) > 0) got.push('+' + Number(r.xp) + ' XP');
      note(msg, (got.length ? got.join(' · ') : 'Reward') + ' collected', true);
      try { if (window.WaizSFX) window.WaizSFX.rewards({ points: r.points, waiz_cash: r.waiz_cash, xp: r.xp }); } catch (_) {}
      qzPaintMeter(r.meter); refresh();
    } catch (err) { note(msg, err.message, false); }
    finally {
      b.disabled = false;
      if (wasTicking && QZ.session && !QZ.locked) QZ.timer = setInterval(qzTick, 1000);
    }
  });

  /* +20s (ad): quiz_add_time. The clock pauses while the ad plays. */
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('#qzAddTime');
    if (!b || b.disabled || !QZ.session) return;
    QZ.sheet = document.getElementById('sheetQuiz');
    b.disabled = true;
    const ticking = !!QZ.timer;
    clearInterval(QZ.timer); QZ.timer = 0;
    try {
      await claimWithAd('quiz_add_time', {}, 'quiz_add_time');
      QZ.secs += 20;
      note(qzEl('[data-qz-play-msg]'), '+20 seconds', true);
    } catch (err) { note(qzEl('[data-qz-play-msg]'), err.message, false); }
    finally {
      b.disabled = false;
      if (ticking && QZ.session && !QZ.locked) QZ.timer = setInterval(qzTick, 1000);
    }
  });

  /* Correct (ad): a verified rewarded ad marks the current question correct —
     quiz_skip → quizSkipWithAd → quizSubmitAnswer(forceCorrect). It fills the
     reward progress but never the weekly ranking; that is the server's rule. */
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('#qzAutoCorrect');
    if (!b || b.disabled || QZ.locked || !QZ.session) return;
    QZ.sheet = document.getElementById('sheetQuiz');
    const q = (QZ.session && QZ.session.question) || {};
    QZ.locked = true;
    b.disabled = true;
    clearInterval(QZ.timer); QZ.timer = 0;
    try {
      const r = await claimWithAd('quiz_skip', { question_number: Number(q.number || 0) }, 'quiz_skip');
      const right = String(r.correct_answer || '').slice(0, 1);
      qzAfterAnswer(r, right);
    } catch (err) {
      QZ.locked = false;
      note(qzEl('[data-qz-play-msg]'), err.message, false);
      if (QZ.session) QZ.timer = setInterval(qzTick, 1000);
    } finally {
      b.disabled = false;
    }
  });
  /* ── ending a round: ✕ (tap twice) or Back ──────────────────────────────
     The round is abandoned server-side and the lobby comes back, where the
     Collect button is waiting when the progress is full. */
  async function qzEndRound(repaint) {
    clearInterval(QZ.timer); QZ.timer = 0;
    const had = !!QZ.session;
    QZ.session = null; QZ.locked = false; QZ.bonusNext = null;
    if (had) await legacy('quiz_abandon').catch(() => null);
    if (repaint) {
      qzShow(false);
      await qzLoadLobby();
      note(qzEl('[data-qz-collect-msg]'), 'Round ended', true);
    }
  }
  document.addEventListener('click', (e) => {
    const b = e.target.closest('#qzQuit');
    if (!b || !QZ.session) return;
    QZ.sheet = document.getElementById('sheetQuiz');
    if (b.dataset.armed !== '1') {
      b.dataset.armed = '1'; b.classList.add('is-armed');
      note(qzEl('[data-qz-play-msg]'), 'Tap ✕ again to end this round', false);
      setTimeout(() => { b.dataset.armed = ''; b.classList.remove('is-armed'); }, 2500);
      return;
    }
    b.dataset.armed = ''; b.classList.remove('is-armed');
    qzEndRound(true);
  });

  /* ── bonus question (+points, every N seconds) ──────────────────────────
     quiz_bonus_state arms the clock at the start of a round. When it is due, the
     NEXT question is a bonus one: choosing an answer plays a rewarded Monetag ad
     (quiz_bonus_answer, the two-step claim) and a correct answer pays the bonus. */
  async function qzBonusSync() {
    const s = await legacy('quiz_bonus_state').catch((e) => e.payload || null);
    if (!s || !s.ok) { QZ.bonus = null; return; }
    QZ.bonus = { enabled: !!s.enabled && Number(s.remaining) > 0, at: Date.now() + Number(s.wait || 0) * 1000,
                 every: Number(s.every || 60), points: Number(s.points || 0) };
  }
  function qzBonusMode(on) {
    const bonus = qzEl('[data-qz-bonus]'); if (bonus) bonus.hidden = !on;
    const play = qzEl('[data-qz-play]'); if (play) play.classList.toggle('is-bonus', !!on);
    ['.qz-qcard', '[data-qz-reward]', '.qz-tools'].forEach((s) => { const n = qzEl(s); if (n) n.hidden = !!on; });
  }
  async function qzMaybeBonus(next) {
    const bn = QZ.bonus;
    if (!QZ.session || !bn || !bn.enabled || Date.now() < bn.at) { qzPaintQuestion(next); return; }
    let r = null;
    try { r = await legacy('quiz_bonus_question'); }
    catch (e) {
      const p = e.payload || {};
      if (p.wait != null) bn.at = Date.now() + Number(p.wait) * 1000;
      if (p.limit || p.enabled === false) bn.enabled = false;
      qzPaintQuestion(next);
      return;
    }
    if (!r || !r.question || !QZ.session) { qzPaintQuestion(next); return; }
    QZ.bonusNext = next;
    QZ.locked = true;
    set(QZ.sheet, '[data-qz-bonus-pts]', Number(r.points || bn.points || 0).toLocaleString());
    set(QZ.sheet, '[data-qz-bonus-q]', r.question.question || '');
    const host = qzEl('[data-qz-bonus-choices]');
    if (host) {
      const choices = Object.entries(r.question.choices || {});
      host.innerHTML = choices.length ? choices.map(([l, tx]) =>
        '<button class="qz-choice" type="button" data-bonus-choice="' + esc(l) + '"><span class="qz-choice-letter">' + esc(l) + '</span><span>' + esc(tx) + '</span></button>').join('')
        : '<input class="field" data-bonus-input autocomplete="off" placeholder="Type your answer…"><button class="btn btn-primary btn-block" type="button" data-bonus-submit>Answer</button>';
    }
    note(qzEl('[data-qz-bonus-msg]'), '', true);
    qzBonusMode(true);
    try { if (window.WaizSFX) window.WaizSFX.play('reward'); } catch (_) {}
  }
  function qzBonusDone() {
    if (QZ.bonus) QZ.bonus.at = Date.now() + (QZ.bonus.every || 60) * 1000;
    qzBonusMode(false);
    const next = QZ.bonusNext; QZ.bonusNext = null;
    QZ.locked = false;
    if (QZ.session && next) qzPaintQuestion(next);
  }
  document.addEventListener('click', async (e) => {
    if (e.target.closest('[data-qz-bonus-skip]')) { QZ.sheet = document.getElementById('sheetQuiz'); qzBonusDone(); return; }
    const c = e.target.closest('[data-bonus-choice], [data-bonus-submit]');
    if (!c || c.disabled) return;
    QZ.sheet = document.getElementById('sheetQuiz');
    const host = qzEl('[data-qz-bonus-choices]');
    const answer = c.dataset.bonusChoice || String((qzEl('[data-bonus-input]') || {}).value || '').trim();
    if (!answer || !host) return;
    const msg = qzEl('[data-qz-bonus-msg]');
    host.querySelectorAll('button').forEach((b) => { b.disabled = true; });
    c.classList.add('picked');
    const skip = qzEl('[data-qz-bonus-skip]'); if (skip) skip.disabled = true;
    try {
      const r = await claimWithAd('quiz_bonus_answer', { answer }, 'quiz_bonus_question');
      const right = String(r.correct_answer || '');
      host.querySelectorAll('[data-bonus-choice]').forEach((b) => {
        if (b.dataset.bonusChoice === right) b.classList.add('correct');
        else if (b === c && !r.correct) b.classList.add('wrong');
      });
      note(msg, r.msg || (r.correct ? 'Correct!' : 'Not this time.'), !!r.correct);
      try { if (window.WaizSFX) { if (r.correct) window.WaizSFX.rewards({ points: r.points }); else window.WaizSFX.play('wrong'); } } catch (_) {}
      if (r.correct) refresh();
      setTimeout(() => { if (skip) skip.disabled = false; qzBonusDone(); }, 1300);
    } catch (err) {
      note(msg, err.message, false);
      // An ended / already-answered bonus cannot be retried: carry on with the round.
      if (/ended|expired|already/i.test(err.message)) { setTimeout(() => { if (skip) skip.disabled = false; qzBonusDone(); }, 1100); return; }
      host.querySelectorAll('button').forEach((b) => { b.disabled = false; });
      c.classList.remove('picked');
      if (skip) skip.disabled = false;
    }
  });

  const qzSheet = document.getElementById('sheetQuiz');
  if (qzSheet) qzSheet.addEventListener('sheet:open', () => { QZ.sheet = qzSheet; qzLoadLobby(); });
  /* Back (or the scrim) during a round ends it, exactly like ✕. A sheet opened on
     top (Get BrainPass) leaves it "stacked", which is not a close. */
  if (qzSheet) {
    let wasOpen = qzSheet.classList.contains('open');
    new MutationObserver(() => {
      const open = qzSheet.classList.contains('open') || qzSheet.classList.contains('stacked');
      if (wasOpen && !open && QZ.session) { QZ.sheet = qzSheet; qzEndRound(true); }
      wasOpen = open;
    }).observe(qzSheet, { attributes: true, attributeFilter: ['class'] });
  }

  /* Leaving the app mid-round ends the round. pagehide fires when Telegram
     closes the Mini App or the page unloads; sendBeacon is the one request a
     browser still delivers from a page that is going away. (A brief visibility
     change — an ad opening a tab — deliberately does NOT end it.) The lobby also
     abandons any active session on the next open, so a lost beacon cannot let a
     round be resumed either. */
  addEventListener('pagehide', () => {
    if (!QZ.session) return;
    try {
      const fd = new FormData();
      fd.append('action', 'quiz_abandon');
      fd.append('csrf_token', BOOT.csrf || '');
      navigator.sendBeacon('legacy.php', fd);
    } catch (_) {}
  });

  /* ── particles ────────────────────────────────────────────────────────────
     The drifting specks behind the stage. Capped, DPR-aware, and paused when
     the tab is hidden so it never burns battery in the background. Respects
     prefers-reduced-motion by not starting at all. */
  const canvas = $('#particles');
  if (canvas && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const ctx = canvas.getContext('2d', { alpha: true });
    let w = 0, h = 0, dots = [], raf = 0, running = true;

    const size = () => {
      const dpr = Math.min(devicePixelRatio || 1, 2);
      const r = canvas.getBoundingClientRect();
      w = r.width; h = r.height;
      canvas.width = Math.round(w * dpr);
      canvas.height = Math.round(h * dpr);
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      // Density scales with area, so a tall phone does not get a sparse field
      // and a small one does not get a storm.
      const count = Math.max(16, Math.min(46, Math.round((w * h) / 9000)));
      dots = Array.from({ length: count }, () => ({
        x: Math.random() * w, y: Math.random() * h,
        r: Math.random() * 1.5 + 0.4,
        vy: -(Math.random() * 0.22 + 0.05),
        vx: (Math.random() - 0.5) * 0.12,
        a: Math.random() * 0.45 + 0.12,
      }));
    };

    const frame = () => {
      if (!running) return;
      ctx.clearRect(0, 0, w, h);
      for (const d of dots) {
        d.y += d.vy; d.x += d.vx;
        if (d.y < -4) { d.y = h + 4; d.x = Math.random() * w; }
        if (d.x < -4) d.x = w + 4; else if (d.x > w + 4) d.x = -4;
        ctx.globalAlpha = d.a;
        ctx.fillStyle = '#BFD3FF';
        ctx.beginPath(); ctx.arc(d.x, d.y, d.r, 0, 6.283); ctx.fill();
      }
      ctx.globalAlpha = 1;
      raf = requestAnimationFrame(frame);
    };

    size();
    frame();
    addEventListener('resize', () => { cancelAnimationFrame(raf); size(); frame(); }, { passive: true });
    document.addEventListener('visibilitychange', () => {
      running = !document.hidden;
      if (running) frame(); else cancelAnimationFrame(raf);
    });
  }

  /* ── live withdrawals ticker ──────────────────────────────────────────────
     The track is duplicated so the CSS translate(-50%) loop is seamless. */
  async function paintTicker() {
    const track = $('#tickerTrack');
    if (!track) return;
    try {
      const j = await api('ticker');
      if (!j.rows || !j.rows.length) return;
      const html = j.rows.map((r) => {
        const name = String(r.name || 'Member');
        const avatar = String(r.avatar || '');
        const face = /^(?:https?:\/\/|\/|\.\.?\/|images\/)/i.test(avatar)
          ? '<img src="' + esc(avatar) + '" alt="" loading="lazy" referrerpolicy="no-referrer">'
          : '';
        return '<span class="ticker-item"><span class="ticker-avatar" aria-hidden="true"><span>' + esc(name.charAt(0).toUpperCase()) + '</span>' + face + '</span>' +
          '<span class="ticker-person"><b>' + esc(name) + '</b><small>' + (r.state === 'approved' ? 'approved for payout' : 'withdrew') + '</small></span>' +
          '<em>' + esc(r.amount) + '</em>' + (r.method ? '<span class="ticker-method">' + esc(r.method) + '</span>' : '') + '</span>';
      }).join('');
      track.innerHTML = html + html;
      track.querySelectorAll('.ticker-avatar img').forEach((img) => {
        img.addEventListener('error', () => img.remove(), { once: true });
      });
    } catch (_) { /* the ticker is decoration; never let it surface an error */ }
  }
  const esc = (v) => { const d = document.createElement('div'); d.textContent = String(v == null ? '' : v); return d.innerHTML; };

  /* ── balances ─────────────────────────────────────────────────────────────
     Repainted after any action that can move them, and once on focus so a
     player returning from a payout sees the new number without a reload. */
  async function refresh() {
    try {
      const s = await api('snapshot');
      window.nlLastSnapshot = s;
      window.WaizNotice?.start(() => api('activity_notices'));
      const p = $('#balPoints'), c = $('#balCash');
      if (p) p.textContent = Number(s.points || 0).toLocaleString();
      if (c) c.textContent = s.cash_money || '';
      // Points back for a payout review (2026-11-04): say so once, when the snapshot credited them.
      if (Array.isArray(s.review_points_back) && s.review_points_back.length) {
        const pts = s.review_points_back.reduce((a, r) => a + (Number(r.points) || 0), 0);
        let t = document.getElementById('nlToast');
        if (!t) { t = document.createElement('div'); t.id = 'nlToast'; t.className = 'nl-toast'; t.setAttribute('role', 'status'); document.body.appendChild(t); }
        t.textContent = '\u2B50 +' + pts.toLocaleString() + ' Points back for your review. Thank you!';
        t.classList.remove('is-bad', 'show'); void t.offsetWidth; t.classList.add('show');
        setTimeout(() => t.classList.remove('show'), 4200);
      }
      document.dispatchEvent(new CustomEvent('nl:snapshot', { detail: s }));
    } catch (_) {}
  }
  window.nlRefresh = refresh;
  // Boot: read the account in the background while the logo is still showing.
  refresh().finally(() => { window.nlBootStep && window.nlBootStep('account'); window.WaizSocial?.mount({app:'learnify',request:(operation,task_key)=>api('social',{operation,task_key},'POST'),onRefresh:refresh}); });

  addEventListener('focus', refresh);
  setInterval(() => { if (!document.hidden) refresh(); }, 60000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });

  paintTicker();
  setInterval(paintTicker, 45000);
})();

/* Opened from the Sunday ranking pictures' "Open Rank" (startapp=rankings, 2026-11-29): the Ranking sheet opens once the
   app's first screen is up — never over the boot screen, the Join gate or another pop-up (it waits for them, up to 3 min). */
(() => {
  let sp = '';
  try { sp = String(window.Telegram?.WebApp?.initDataUnsafe?.start_param || ''); } catch (_) {}
  if (!sp) { try { sp = new URLSearchParams(location.hash.replace(/^#/, '')).get('tgWebAppStartParam') || new URLSearchParams(location.search).get('tgWebAppStartParam') || ''; } catch (_) {} }
  if (sp.toLowerCase() !== 'rankings') return;
  try { if (sessionStorage.getItem('nl-rank-start') === '1') return; sessionStorage.setItem('nl-rank-start', '1'); } catch (_) {}
  let tries = 0;
  (function wait() {
    const booting = document.querySelector('.boot:not(.gone), #boot:not(.gone)');
    const blocked = [...document.querySelectorAll('dialog[open]')].some((d) => !d.classList.contains('wpf'));
    const tour = !!(window.WaizTour && window.WaizTour.running && window.WaizTour.running());
    if (!booting && !blocked && !tour && window.nlSheet && document.getElementById('sheetRanking')) { window.nlSheet.open('sheetRanking'); return; }
    if (++tries < 720) setTimeout(wait, 250);
  })();
})();

(() => {
  'use strict';
  const inferredBase=location.pathname.replace(/\/(?:index\.php)?$/,'').replace(/\/$/,'')||'/hearnify';
  const boot = window.HEARNIFY_BOOT || { base: inferredBase };
  // Refuse a stale server-provided mount when it does not contain this page.
  // This keeps the app usable even while a bad HEARNIFY_BASE_PATH is being
  // corrected on a production host.
  if(boot.base&&!location.pathname.startsWith(String(boot.base).replace(/\/$/,'')+'/'))boot.base=inferredBase;
  const tg = window.Telegram && window.Telegram.WebApp;
  // PAYOUTS (formerly CASHOUTS; operator, 2026-10-23, renamed 2026-11-26): the public Telegram channel where payout
  // receipts are posted. Never required — shown only in Settings / the My menu and on the cash-out page.
  const CASHOUTS_URL = 'https://t.me/+WrL7WGJPEqdhM2U1';
  const openCashouts = () => { if (tg?.initData && tg.openTelegramLink) tg.openTelegramLink(CASHOUTS_URL); else window.open(CASHOUTS_URL, '_blank', 'noopener'); };
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  // Telegram already gives the current member's photo in initDataUnsafe. Paint
  // it before the first API round-trip so the header never flashes a stale DB
  // avatar while authentication is synchronising the canonical profile.
  const instantTgUser = tg?.initDataUnsafe?.user;
  if (instantTgUser?.photo_url) requestAnimationFrame(() => {
    const img = $('#avatarImage'), initial = $('#avatarInitial');
    if (img) { img.src = instantTgUser.photo_url; img.hidden = false; }
    if (initial) initial.hidden = true;
  });
  const state = { data: null, csrf: '', tracks: [], index: 0, session: null, sessionStarting: null, heartbeat: null, ringTicker: null, claiming: false, buffering: false, playbackId: 0, playAttempt: 0, wantsPlayback: false, audioErrorAt: 0, failedTracks: 0, sharingInvite: false, currentView: 'home', ranking: null, rankingAt: 0, shuffle: false, queueSource: 'For you', catalogSource: 'For you', readyPing: false, ringCelebrated: false, rushUntil: 0, library: { favorites: [], albums: [], playlists: [] }, libraryTab: 'favorites', collections: [] };
  let rushWindowTimer = 0;
  /* ==========================================================================
     TACTILE — every button feels like a real button.

     Two halves, and they are deliberately independent:

       PRESS   a CSS class toggled on pointerdown/up. Instant, costs nothing,
               and keeps working when sound is muted or blocked.
       SOUND   one short click, played through the Web Audio API.

     WHY WEB AUDIO AND NOT <audio>. An HTMLAudioElement can only play one
     instance of itself at a time — tapping two buttons quickly restarts the
     clip instead of overlapping it — and on mobile it carries 50–200ms of
     latency, which is exactly long enough to feel disconnected from the tap.
     A decoded AudioBuffer fires in the same frame and can overlap freely.

     The context starts suspended on mobile until a real gesture resumes it,
     so the first tap unlocks it and every tap after that is instant. Every
     piece of this is wrapped: a device that refuses audio must still get a
     fully working app, just a quiet one.
     ========================================================================== */
  const Tactile = (() => {
    const SRC = `${boot.base}/assets/audio/switch-sound.mp3`;
    const KEY = 'hearnify_sfx';
    let ctx = null, buffer = null, loading = null, unlocked = false;

    const enabled = () => { try { return localStorage.getItem(KEY) !== '0'; } catch (_) { return true; } };
    const setEnabled = (on) => { try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (_) {} };

    function context() {
      if (ctx) return ctx;
      const AC = window.AudioContext || window.webkitAudioContext;
      if (!AC) return null;
      try { ctx = new AC(); } catch (_) { ctx = null; }
      return ctx;
    }

    function load() {
      if (buffer || loading) return loading;
      const c = context();
      if (!c) return null;
      loading = fetch(SRC)
        .then(r => (r.ok ? r.arrayBuffer() : Promise.reject(new Error('sfx http ' + r.status))))
        .then(bytes => c.decodeAudioData(bytes))
        .then(decoded => { buffer = decoded; return decoded; })
        .catch(() => { buffer = null; return null; });   // silence, never an error
      return loading;
    }

    // Browsers start the context suspended until a gesture. Resume on the very
    // first one, then decode in the background so tap #2 already has a buffer.
    function unlock() {
      if (unlocked) return;
      unlocked = true;
      const c = context();
      if (c && c.state === 'suspended') c.resume().catch(() => {});
      load();
    }

    function play(volume = 0.20) {   // 20% — the click is confirmation, not an event
      if (!enabled() || !buffer || !ctx) return;
      try {
        if (ctx.state === 'suspended') ctx.resume().catch(() => {});
        const source = ctx.createBufferSource();
        const gain = ctx.createGain();
        source.buffer = buffer;
        gain.gain.value = volume;
        source.connect(gain).connect(ctx.destination);
        source.start(0);
      } catch (_) { /* a click that will not play is not worth an exception */ }
    }

    /* What counts as a button. Anything the listener can press: real buttons,
       links, and the handful of elements wired with a role or a data hook. */
    const PRESSABLE = 'button,[role="button"],a.primary-button,.nb,.tab,.soft-action,.orbit-action,.hud-chip,label.hf-check';
    const target = (event) => event.target instanceof Element ? event.target.closest(PRESSABLE) : null;

    /* ----------------------------------------------------------------------
       THE PRESS ITSELF.

       Every surface in this app sits on a hard drop shadow — `0 3px 0 var(--ink)`
       and friends — which is what makes it read as a physical key standing above
       the page. A real key, pressed, does ONE thing: it travels down by exactly
       the height it was standing, and the gap underneath it disappears. Its
       bottom edge never moves.

       The old press used a fixed `translateY(1.5px) scale(.972)` and flattened
       every shadow to `0 1px 0` regardless of what it started at. Shadows here
       run from 1px to 8px, so that was only ever correct for the ~2px ones —
       which is exactly why the next/prev transport keys felt right and the play
       button, the dock and the orbit actions felt like they were floating while
       being pushed. And the scale was wrong in principle: a key does not shrink,
       it descends.

       So measure instead of guess. On press, read the element's own computed
       box-shadow, move it down by its largest vertical offset, and subtract that
       same amount from every layer's offset. Inset highlights and multi-layer
       shadows survive untouched, and a button with no shadow simply gets the
       small default nudge.
       ---------------------------------------------------------------------- */
    const SHADOW_LAYER = /(-?[\d.]+)px\s+(-?[\d.]+)px/;

    function pressGeometry(el) {
      let shadow = '';
      try { shadow = getComputedStyle(el).boxShadow || ''; } catch (_) { return null; }
      if (!shadow || shadow === 'none') return null;

      // Split on commas that separate layers, not the ones inside rgb(...).
      const layers = shadow.split(/,(?![^(]*\))/);
      let depth = 0;
      for (const layer of layers) {
        if (/inset/.test(layer)) continue;          // an inset is not what it stands on
        const m = layer.match(SHADOW_LAYER);
        if (m) depth = Math.max(depth, parseFloat(m[2]) || 0);
      }
      if (depth <= 0) return null;

      const pressed = layers.map(layer => {
        if (/inset/.test(layer)) return layer;
        return layer.replace(SHADOW_LAYER, (whole, x, y) => {
          const sunk = Math.max(0, (parseFloat(y) || 0) - depth);
          return `${x}px ${sunk}px`;
        });
      }).join(',');

      return { depth, pressed };
    }

    function pressDown(el) {
      const g = pressGeometry(el);
      if (g) {
        // Stash the inline values we are about to overwrite so the release can
        // restore the element exactly, including "it had none".
        el.dataset.pressPrevShadow = el.style.getPropertyValue('box-shadow') || '';
        el.dataset.pressPrevPrio  = el.style.getPropertyPriority('box-shadow') || '';
        el.style.setProperty('--press-depth', g.depth + 'px');
        // !important is REQUIRED, not defensive. The play button's shadow is
        // declared `!important` in two stylesheet rules, and an !important CSS
        // declaration beats a plain inline style — so the collapse was being
        // silently discarded and the button dropped 4px while its shadow stayed
        // where it was. That is the "bounce" the play/pause key had and the
        // Favorite/Playlist keys did not: those have no !important shadow, so
        // their collapse worked and they felt like real keys.
        el.style.setProperty('box-shadow', g.pressed, 'important');
      }
      el.classList.add('is-pressed');
    }

    function pressUp(el) {
      if (!el || !el.classList) return;
      el.classList.remove('is-pressed');
      if ('pressPrevShadow' in el.dataset) {
        el.style.removeProperty('box-shadow');
        if (el.dataset.pressPrevShadow) {
          el.style.setProperty('box-shadow', el.dataset.pressPrevShadow, el.dataset.pressPrevPrio || '');
        }
        delete el.dataset.pressPrevShadow;
        delete el.dataset.pressPrevPrio;
        el.style.removeProperty('--press-depth');
      }
    }

    function bind() {
      // pointerdown, not click: the feedback has to land on the press, not on
      // the release. Passive listeners so scrolling is never blocked.
      document.addEventListener('pointerdown', (event) => {
        const el = target(event);
        if (!el || el.disabled || el.getAttribute('aria-disabled') === 'true') return;
        unlock();
        play();
        pressDown(el);
        try { tg?.HapticFeedback?.impactOccurred('light'); } catch (_) {}
      }, { passive: true, capture: true });

      const release = (event) => {
        const el = target(event);
        if (el) pressUp(el);
        // A pointer that left the element still has to clear the state, or the
        // button stays visually held down forever.
        document.querySelectorAll('.is-pressed').forEach(pressUp);
      };
      document.addEventListener('pointerup', release, { passive: true, capture: true });
      document.addEventListener('pointercancel', release, { passive: true, capture: true });

      // Keyboard activation deserves the same click.
      document.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        const el = document.activeElement;
        if (el && el.matches && el.matches(PRESSABLE)) { unlock(); play(0.20); }
      });

      // Warm the buffer once the app is idle so the very first tap has sound.
      if ('requestIdleCallback' in window) requestIdleCallback(() => load(), { timeout: 3000 });
      else setTimeout(() => load(), 1800);
    }

    return { bind, play, enabled, setEnabled };
  })();

  const audio = $('#audio');
  let activeModalType='', modalTrail=[];
  let viewTrail=[];
  /* ==========================================================================
     REWARDED ADS — the two-step, server-verified protocol.

     The server issues a one-time token bound to (user, placement), the ad
     plays, and the SAME action is called again with that token plus the number
     of milliseconds the ad was on screen. The server consumes the token exactly
     once and only then pays.

     `earn()` is the function every rewarded action should use. Give it the API
     action and it drives the whole round trip, returning the server's final
     answer. `request()` is kept for the older call sites and now runs the same
     gate under the hood instead of POSTing a client-invented event id.

     Nothing here is trusted by the server. A JavaScript variable saying
     "completed" has never been, and must never become, the authority for money.
     ========================================================================== */
  let earnBusy = false, earnAt = 0;
  let adBusy = false, adAt = 0;            // one rewarded SDK call at a time
  /* A lock that outlives this is a lock nothing will ever release (an SDK
     promise that never settled). It is ignored instead of stranding every
     later tap on "Finish the current ad request first". */
  const AD_LOCK_MS = 200000;
  const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
  /* The music pauses while a rewarded ad is on screen and resumes after it:
     the ad's own sound is not fought, and the track cannot end and roll the
     player onto the next song (and a new listen session) mid-ad. */
  function pauseForAd(){
    if(!audio||audio.paused)return()=>{};
    state.adPaused=true;
    try{audio.pause();}catch(_){}
    return()=>{state.adPaused=false;if(state.wantsPlayback&&!claimGateActive())audio.play().catch(()=>{});};
  }
  /* A reward the server already paid, retried because its first answer was
     lost: say so, refresh the balances, and stop the caller quietly (an
     empty message is never shown — see toast()). */
  function alreadyCollected(){
    toast('Already collected ✓','success');
    api('bootstrap').then(paintBootstrap).catch(()=>{});
    const done=new Error('');done.silent=true;done.code='ALREADY_COLLECTED';
    return done;
  }
  /* The proof call after an ad, with the SAME single-use token. A dropped
     connection or a server hiccup is retried; the server answers a repeat of
     a token it already paid with `already_collected`, so a retry can never
     pay twice. A refusal (4xx) is final — the server keeps that watched ad
     as a credit for the same button. */
  async function sendProof(action, body){
    let last=null;
    for(const wait of [0,1200,3000,6000]){
      if(wait)await pause(wait);
      try{return await api(action,{method:'POST',body});}
      catch(error){
        last=error;
        const transient=!error.code||['SERVER_ERROR','DATABASE_UNAVAILABLE','RATE_LIMITED','REQUEST_TIMEOUT'].includes(error.code);
        if(!transient)break;
      }
    }
    if(last&&last.code&&!['SERVER_ERROR','DATABASE_UNAVAILABLE','RATE_LIMITED','REQUEST_TIMEOUT'].includes(last.code)&&last.message){
      last.message=`${last.message} Your watched ad is saved — your next try needs no ad.`;
    }
    throw last||new Error('The reward could not be confirmed. Try again.');
  }
  window.HearnifyAds = Object.freeze({
    get enabled(){return Boolean(state.data?.features?.ads);},

    /** Play one ad. Resolves with {ok, ms} or throws with a readable reason. */
    async play(placement, network, claimToken, options = {}){
      if(typeof window.HearnifyAdProvider?.show!=='function')
        throw new Error('Reward ads are temporarily unavailable.');
      if(adBusy&&Date.now()-adAt<AD_LOCK_MS) throw new Error('One ad at a time — please wait a moment.');
      adBusy = true; adAt = Date.now();
      const startedAt = Date.now();
      const resume = pauseForAd();
      let watchdog;
      try{
        const result = await Promise.race([
          window.HearnifyAdProvider.show(placement, network, claimToken, options),
          new Promise((_,reject)=>{watchdog=setTimeout(()=>reject(new Error('The ad did not finish loading. Close the ad and reopen Hearnify to try again.')),180000);}),
        ]);
        if(!result?.completed) throw new Error('Finish the ad to continue.');
        return { ok:true, ms: Date.now() - startedAt, event_id: result.event_id || '', network:result.network||network, format:result.format||'end', value:result.value||'', price:result.price,
          adsgram:result.adsgram||null, blockId:result.blockId||'' };
      } finally { clearTimeout(watchdog); adBusy = false; resume(); }
    },

    /**
     * Run an ad-gated action end to end.
     *   action  — the API action to call (for example 'energy')
     *   body    — the action's own parameters
     * Resolves with the server's final response. `ads_exhausted` and
     * `ads_cooldown` are returned as-is so the caller can render the countdown
     * rather than treating a normal limit as an error.
     */
    async earn(action, body){
      if(earnBusy&&Date.now()-earnAt<AD_LOCK_MS+30000) throw new Error('Finish the current ad request first.');
      earnBusy=true; earnAt=Date.now();
      try {
      body = body || {};
      let first = await api(action, { method:'POST', body });
      if(first?.ads_disabled) throw new Error(first.msg || 'Rewarded bonuses are unavailable right now.');
      if(first?.already_collected) throw alreadyCollected();
      if(!first || !first.ads_required) return first;   // done, capped, cooling — or an ad credit just paid it

      const network = String(first.ad_network || 'monetag');
      const ad = await this.play(body.placement || action, network, first.ad_token,
        {format:body.ad_format || '', rewardLabel:body.reward_label || '', allowed:Array.isArray(first.ad_networks) ? first.ad_networks : null,
          adsgramBlockId:first.adsgram_block_id || ''});
      const adsgramProof = ad.adsgram?.done === true && ad.adsgram?.error === false;
      const result = await sendProof(action, Object.assign({}, body, {
        ad_token: first.ad_token,
        ad_ms: String(ad.ms),
        event_id: ad.event_id
        ,ad_network: ad.network || network
        ,ad_format: ad.format || 'end'
        // Monetag's valued verdict and estimated impression price; the server
        // decides whether a non-valued view still pays (Ad Management grace).
        ,ad_value: ad.value || '', ad_price: ad.price == null ? '' : String(ad.price)
        // AdsGram's own completion (2026-10-23): done and no error, and the block it played on.
        ,adsgram_done: adsgramProof ? '1' : ''
        ,adsgram_block_id: adsgramProof ? String(ad.blockId || ad.pair?.adsgram?.blockId || '') : ''
      }));
      if(result?.already_collected) throw alreadyCollected();
      if(result?.ads_required) throw new Error(result.msg || 'The ad could not be verified. Please try again.');
      return result;
      } finally { earnBusy=false; }
    },

  });

  // cash.ico is a payment CARD, which is not what Hearn Cash is. Aliased here
  // rather than at every call site so the banknote is used everywhere at once.
  // Resonance Hall (2026-11-11): the eight feature families show the new
  // pearl-lilac art. Only the picture changes — every key, handler and the
  // protected points / hearncash / cash files stay exactly as they were.
  const ICON_ALIAS = { cash: 'hearncash',
    record: 'hearnify-listen', listen: 'hearnify-listen', song: 'hearnify-listen', songs: 'hearnify-listen',
    pulse: 'hearnify-pulse', beat: 'hearnify-pulse',
    daily: 'hearnify-daily', checkin: 'hearnify-daily', weekly: 'hearnify-weekly', invite: 'hearnify-invite',
    'get-code': 'hearnify-get-code', rank: 'hearnify-ranking', ranking: 'hearnify-ranking',
    drop: 'hearnify-drop', gift: 'hearnify-drop' };
  /* Pulse's old code-drawn mark (three pads and a beat), kept for inline use. */
  const PULSE_SVG = '<svg class="ui-icon hf-pulse-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12h3.2l2.2-5.5 3.6 11 2.8-8 1.9 4.5H22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  function icon(name) {
    const file = ICON_ALIAS[name] || name;
    // The light .webp copy of each original .ico (2026-10-19): points.ico alone
    // was 948 KB, which a listener on mobile data waited for on every open.
    return `<img class="ui-icon" src="images/icons/${file}.webp" alt="">`;
  }
  /* Hearn Cash running minutes read "+10 min" followed by the Hearn Cash mark — on every screen (owner, 2026-11-20). */
  function hcMinHtml(n) {
    return `<span class="hc-min"><b>+${rewardAmount('hc_minutes', n)}</b><img class="ui-icon" src="images/icons/hearncash.webp" alt="Hearn Cash"></span>`;
  }
  /* One reward as markup: running minutes as "+10 min" + mark; anything else its icon, then the amount. */
  function rewardHtml(type, amount, plus = false) {
    if (String(type) === 'hc_minutes') return hcMinHtml(amount);
    return `${icon(rewardIconKind(type))}<b>${plus ? '+' : ''}${rewardAmount(type, amount)}</b>`;
  }
  /* The same reward in words, for a toast: "+10 min Hearn Cash", "+500 Points", "+1 Ticket". */
  function rewardText(type, amount) {
    const n = Number(amount || 0), k = String(type);
    if (k === 'hc_minutes') return `+${rewardAmount(k, n)} Hearn Cash`;
    if (k === 'hc') return `+${formatNumber(n)} Hearn Cash`;
    if (k === 'cash') return `+${rewardAmount(k, n)} Hearn Cash`;
    if (k === 'tickets' || k === 'ticket') return `+${formatNumber(n)} ${n === 1 ? 'Ticket' : 'Tickets'}`;
    if (k === 'streak') return `+${formatNumber(n)} streak ${n === 1 ? 'day' : 'days'}`;
    return `+${formatNumber(n)} Points`;
  }

  // ---- Interface language -------------------------------------------------
  // Hearnify shipped with every string hard-coded in English, so switching
  // language moved the currency and left the words alone. The dictionary now
  // arrives with the bootstrap; t() reads it and falls back to the English that
  // is written at the call site, so an untranslated key still renders properly.
  let STRINGS = {};
  let HELP = null;   // the help-language translator (instructions only), created when the bootstrap carries one
  const UI = window.WaizI18n?.create({skip:'#hearnify-richads-banner,[data-t],#displayName,#profileName,.lang-copy b,.modal-track-name,.track-card b,.track-card small,.track-main b,.track-main small,.library-track b,.library-track small,.collection-open b,.collection-open small,.ft-user b,.rk-champ-row b,.cash-ticker-person b,.pub-card b'});
  function t(key, english) {
    const hit = STRINGS[key];
    return (typeof hit === 'string' && hit) ? hit : (UI ? UI.tx(english) : english);
  }
  // Static markup carries data-t="key"; this relabels it after every paint.
  function applyStaticText(root) {
    (root || document).querySelectorAll('[data-t]').forEach(node => {
      const value = STRINGS[node.dataset.t];
      if (typeof value !== 'string' || !value) return;
      if (node.hasAttribute('data-t-attr')) node.setAttribute(node.dataset.tAttr, value);
      else node.textContent = value;
    });
  }
  // Payout marks live in ONE folder at the site root, so Hearnify, Learnify,
  // PaldEarn and the dashboard cannot drift into showing different logos for
  // the same method. Mirrors waizWalletMethodKey() in waiz-locale.php.
  const WALLET_MARKS = {gcash:"gcash.webp",maya:"maya.webp",paypal:"paypal.webp",gotyme:"bank.svg",bank:"bank.svg"};
  /* PAYOUT WALLET — its own small modal on top of the sheet (2026-09-22).
     Hearn Cash and the Hearn Coin cash-out used to put the wallet picker, the
     fee table, both account fields, the button and the rules in ONE long sheet
     that had to be scrolled. Now the sheet picks WHAT, this modal says WHERE:
     four wallet tiles, one fee line, two fields, one button. The last wallet
     used is remembered on this device.
       opts: {title, amountLabel, methods, feeFor(method) -> {fee_label,net_label}, submit(method,name,account)} */
  function openWalletSheet(opts){
    document.getElementById('pwLayer')?.remove();
    const methods=(opts.methods&&opts.methods.length?opts.methods:['GCash','Maya','PayPal','TON']).filter(m=>!/gotyme/i.test(m));
    // Owner, 2026-11-24: every TON payout is USDT on TON — the stored method stays 'TON', players read "USDT on TON".
    const methodName=m=>m==='TON'?t('usdt_on_ton','USDT on TON'):m;
    // A QR the player paid to before, per method (2026-10-22): offered again without re-uploading.
    const savedQr=(state.data&&state.data.payout_qr)||{};let qr=null;
    let saved={};try{saved=JSON.parse(localStorage.getItem('hf_wallet')||'{}')||{};}catch(_){}
    let method=methods.includes(saved.method)?saved.method:methods[0];
    const layer=document.createElement('div');
    layer.id='pwLayer';layer.className='pw-layer';layer.setAttribute('role','dialog');layer.setAttribute('aria-modal','true');
    layer.innerHTML=`<div class="pw-scrim" data-pw-close></div>
      <section class="pw-card">
        <header class="pw-head"><button type="button" class="pw-x" data-pw-close aria-label="Back">\u2039</button>
          <b>${safeText(opts.title||t('payout_wallet','Payout wallet'))}</b><span class="pw-amt">${icon('cash')}${safeText(opts.amountLabel||'')}</span></header>
        <div class="pw-methods" role="radiogroup" aria-label="${t('payout_method','Payout method')}">
          ${methods.map(m=>`<button type="button" class="pw-m" role="radio" data-m="${safeText(m)}" aria-label="${safeText(methodName(m))}"><img src="${walletMark(m)}" alt=""><small>${safeText(methodName(m))}</small></button>`).join('')}
        </div>
        <div class="pw-quote"><span><small>${t('payout_fee','Wallet fee')}</small><b id="pwFee">\u2014</b></span><i aria-hidden="true">\u2192</i><span class="net"><small>${t('you_receive','You receive')}</small><b id="pwNet">\u2014</b></span></div>
        <label class="pw-field"><span class="pw-ico" aria-hidden="true">\ud83d\udc64</span><input id="pwName" maxlength="100" autocomplete="name" placeholder="${t('owner_name','Account owner name')}" value="${safeText(saved.name||'')}"></label>
        <div class="pw-qr" id="pwQr"></div>
        <label class="pw-field" id="pwAccBox"><span class="pw-ico" id="pwAccIco" aria-hidden="true">\ud83d\udcf1</span><input id="pwAcc" maxlength="190" autocomplete="off" value="${safeText(saved.method===method?(saved.account||''):'')}"></label>
        <button type="button" class="pw-go" id="pwGo">${safeText(opts.button||t('withdraw','Withdraw'))} <b>${safeText(opts.amountLabel||'')}</b></button>
        <small class="pw-note">${t('details_match','Details must match the selected wallet.')}</small>
        <small class="pw-note pw-warn" role="note">${t('wallet_check_refund','Check your wallet address carefully — a payout sent to a wrong address cannot be refunded.')}</small>
      </section>`;
    document.body.appendChild(layer);
    const q=s=>layer.querySelector(s);
    const paint=()=>{
      layer.querySelectorAll('.pw-m').forEach(b=>{const on=b.dataset.m===method;b.classList.toggle('on',on);b.setAttribute('aria-checked',String(on));});
      const paypal=method==='PayPal',bank=/bank/i.test(method),ton=method==='TON';
      const acc=q('#pwAcc');acc.placeholder=paypal?'name@example.com':bank?t('account_number','Account number'):ton?t('usdt_ton_address','USDT on TON address (UQ… or EQ…)'):'09XXXXXXXXX';acc.inputMode=paypal?'email':(bank||ton)?'text':'tel';
      q('#pwAccIco').textContent=paypal?'\u2709\ufe0f':bank?'\ud83c\udfe6':ton?'\ud83d\udc8e':'\ud83d\udcf1';
      // Account details or a QR code for this method (2026-10-22).
      const host=q('#pwQr');
      if(host&&window.WaizPayoutQr&&host.dataset.m!==method){host.dataset.m=method;const was=qr?qr.mode():(saved.mode==='qr'&&saved.method===method?'qr':'details');
        host.innerHTML=WaizPayoutQr.switchHtml(was,{details:t('account_details','Account details'),qr:t('qr_code','QR code')})+WaizPayoutQr.boxHtml({url:savedQr[method]||'',hidden:was!=='qr',title:t('upload_qr','Upload your')+' '+method+' QR',hint:t('qr_hint','A clear screenshot of the QR your wallet app shows for receiving money.'),change:t('change','Change')});
        qr=WaizPayoutQr.bind(host,{change:t('change','Change'),onMode:m=>{q('#pwAccBox').hidden=m==='qr';}});}
      const f=(opts.feeFor&&opts.feeFor(method))||{};
      q('#pwFee').textContent=f.fee_label||'\u2014';q('#pwNet').textContent=f.net_label||opts.amountLabel||'\u2014';
    };
    layer.querySelectorAll('.pw-m').forEach(b=>b.onclick=()=>{method=b.dataset.m;if(saved.method!==method)q('#pwAcc').value='';paint();try{tg?.HapticFeedback?.selectionChanged();}catch(_){}});
    const close=()=>{layer.classList.remove('open');setTimeout(()=>layer.remove(),180);};
    layer.querySelectorAll('[data-pw-close]').forEach(el=>el.onclick=close);
    q('#pwGo').onclick=async()=>{
      const name=q('#pwName').value.trim(),qrMode=!!(qr&&qr.mode()==='qr'),account=qrMode?'':q('#pwAcc').value.trim();
      if(!name){q('#pwName').focus();return toast(t('owner_required','Enter the account owner name.'),'error');}
      if(qrMode&&!qr.hasImage()){qr.error(t('qr_required','Upload the QR code first.'));return;}
      if(!qrMode&&!account){q('#pwAcc').focus();return toast(t('account_required','Enter the account we should pay.'),'error');}
      const go=q('#pwGo');go.disabled=true;
      try{
        await opts.submit(method,name,account,qrMode?{payout_mode:'qr',qr_image:qr.image()}:{});
        try{localStorage.setItem('hf_wallet',JSON.stringify({method,name,account,mode:qrMode?'qr':'details'}));}catch(_){}
        close();
      }catch(error){toast(error?.message||String(error),'error');go.disabled=false;}
    };
    paint();
    requestAnimationFrame(()=>layer.classList.add('open'));
  }

  function walletMark(method){
    const k=String(method||"").toLowerCase().replace(/[^a-z]/g,"");
    const key=!k?"":k.includes("gcash")?"gcash":k.includes("maya")?"maya"
      :k.includes("paypal")?"paypal":k.includes("gotyme")?"gotyme":k.includes("bank")?"bank":"";
    const root=String(boot.base||"").replace(/\/hearnify$/,"");
    return `${root}/images/wallet-methods/${WALLET_MARKS[key]||"wallet.svg"}`;
  }
  function openBonusCard(key){ state.bonusCardKey=key; openModal('bonus-card'); }

  function openBoostSheet(){ openModal('boost'); }
  // The splash must never trap the user: it clears on boot completion, and a
  // 4s watchdog clears it if a non-auth paint step throws.
  const splashStartedAt=performance.now();
  let bootFailed=false;
  function finishLoading(){
    const splash=$('#loadingScreen'),content=$('#appContent');
    const reveal=()=>{
      if(content)content.classList.remove('is-hidden');
      if(splash){splash.classList.add('done');setTimeout(()=>splash.remove(),650);}
    };
    /*
     * Just enough to avoid a flash, and no more.
     *
     * This held for 1,150ms on EVERY open. A Telegram mini app is opened and
     * closed constantly, so that is over a second of manufactured waiting each
     * time — the single biggest reason the app felt slower than it is. 380ms
     * still covers the paint without the listener noticing a hold.
     */
    setTimeout(reveal,Math.max(0,380-(performance.now()-splashStartedAt)));
  }
  // 2026-10-19: 15 s, not 4. On slow mobile data the splash now stays until
  // the app is READY (signed in, songs, the sheets' data and every icon in),
  // and this only guarantees it can never trap anyone.
  const splashWatchdog=setTimeout(()=>{ if($('#loadingScreen')&&!bootFailed) { console.warn('Hearnify: boot watchdog released the splash.'); finishLoading(); } },15000);
  /* Behind the splash: the read-ahead above, plus every image the page and
     its sheets use, downloaded and decoded (lazy ones switched to eager), so
     nothing the listener opens next is still drawing. 8 s at most; whatever
     is still on its way keeps loading behind the app. */
  function warmUp(){
    const reads=warming=api('warm').then(d=>{const at=Date.now();Object.entries(d||{}).forEach(([k,v])=>{if(v!=null)warmed.set(k,{at,data:v});});}).catch(()=>{}).finally(()=>{warming=null;});
    const imgs=[...document.images].filter(i=>i.loading==='lazy'||!i.complete);
    imgs.forEach(i=>{if(i.loading==='lazy')i.loading='eager';});
    const pics=Promise.all(imgs.map(i=>(i.decode?i.decode():Promise.resolve()).catch(()=>{})));
    return Promise.race([Promise.all([reads,pics]),new Promise(r=>setTimeout(r,8000))]);
  }
  // ---- Notification dots: server says which buttons glow, viewing clears them ----
  /* Every dot the app can show. The markup carries a [data-dot] for each, the
     server decides which are lit, and opening the owning modal clears it.
     Adding a dot means adding it HERE and nowhere else. */
  const DOT_KEYS=['daily-task','streak','invite','drop','mail','hearn-cash','season-task','profile','get-code','tricks'];
  let dotVersions={};
  async function refreshDots(){
    try{
      const data=await api('notifications');const dots=data.dots||{};
      dotVersions=data.versions||{};
      $$('[data-dot]').forEach(el=>{const n=Number(dots[el.dataset.dot]||0);el.hidden=n<1;el.textContent='';});
    }catch(_){}
  }
  /*
   * Some dots are the SAME event wearing three hats.
   *
   * One payout decision lights `withdrawals`, `hearn-cash` and `profile` —
   * deliberately, because the history lives under Profile and the trail has to
   * lead there. But they are one piece of news, so acknowledging any of them
   * has to retire all of them; otherwise the Profile dot burns forever pointing
   * at something the listener has already read.
   */
  const DOT_GROUPS=[['withdrawals','hearn-cash','profile']];
  async function clearDot(key){
    if(DOT_KEYS.includes(key)&&!['profile','hearn-cash','mail'].includes(key)&&!dotVersions[key])await refreshDots();
    const group=key==='withdrawals'?DOT_GROUPS[0]:[key];
    group.forEach(k=>$$(`[data-dot="${k}"]`).forEach(el=>el.hidden=true));
    // Every key in the group, so the server stops recomputing the ones whose
    // element is not even on screen.
    await Promise.all(group.map(k=>
      api('notifications',{method:'POST',body:{key:k,version:dotVersions[k]||''}}).catch(()=>{})));
  }
  let feedItems=[],feedIndex=0,feedTimer=null,feedRefreshTimer=null,feedLoading=false;
  async function startCashTicker(){
    const host=$('#cashTicker'),slot=$('#cashTickerItem');
    if(!host||!slot)return;
    if(!feedRefreshTimer)feedRefreshTimer=setInterval(()=>{
      if(!document.hidden&&state.currentView==='home')startCashTicker();
    },45000);
    if(feedLoading)return;
    feedLoading=true;
    try{
      const data=await api('withdraw-feed');
      if(!data.enabled||!(data.items||[]).length){host.hidden=true;feedItems=[];clearInterval(feedTimer);return;}
      if(host.dataset.payoutProofs!=='ready'){
        host.dataset.payoutProofs='ready';host.setAttribute('role','button');host.tabIndex=0;
        host.setAttribute('aria-label','Open recent payout confirmations');
        host.addEventListener('click',()=>openModal('payout-confirmations'));
        host.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();openModal('payout-confirmations');}});
      }
      /* Always on (2026-10-03): the strip stays and the entries slide through
         it, 5 s each — it used to show one entry for 6 s every 30 s and was
         empty most of the time, so nobody found it. */
      feedItems=data.items;const gap=5600;
      const run=()=>{
        const item=feedItems[feedIndex%feedItems.length];feedIndex++;
        const initial=safeText(String(item.name||'?').replace(/^@/,'').charAt(0).toUpperCase()||'?');
        const avatar=String(item.avatar||'');
        const face=/^(?:https?:\/\/|\/)/i.test(avatar)?`<img src="${safeText(avatar)}" alt="" loading="lazy" referrerpolicy="no-referrer">`:'';
        const money=payoutMoney(item);
        const verb=item.state==='approved'?'approved':'paid';
        slot.innerHTML=`<span class="cash-ticker-avatar" aria-hidden="true"><span>${initial}</span>${face}</span><span class="cash-ticker-person"><b data-no-i18n>${safeText(item.name)}</b><small>${verb+' '+safeText(item.ago||'recently')}</small></span><strong>${safeText(money)}</strong><em class="cash-ticker-state ${verb}">${verb==='paid'?'PAID':'APPROVED'}</em>`;
        const photo=slot.querySelector('.cash-ticker-avatar img');
        if(photo)photo.addEventListener('error',()=>photo.remove(),{once:true});
        host.hidden=false;slot.classList.remove('in');void slot.offsetWidth;slot.classList.add('in');
      };
      clearInterval(feedTimer);run();feedTimer=setInterval(run,gap);
    }catch(_){}finally{feedLoading=false;}
  }
  function rememberSource(label){
    try{
      const list=JSON.parse(localStorage.getItem('hearnify_recent')||'[]').filter(h=>h.name!==label);
      list.unshift({name:label,when:new Date().toLocaleString()});
      localStorage.setItem('hearnify_recent',JSON.stringify(list.slice(0,10)));
    }catch(_){}
  }
  function setQueueSource(label){state.queueSource=String(label||'For you');const el=$('#queueSource');if(el)el.textContent=state.queueSource.toUpperCase();}
  function formatNumber(value) { return new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(Number(value || 0)); }
  function paintStreakRank(data){
    const badge=$('#streakRankBadge'),rank=data?.rank||{},tier=String(rank.tier||'Starter').toLowerCase(),days=Number(rank.days||0);
    if(!badge)return;
    badge.dataset.tier=tier;badge.classList.toggle('ready',Number(data?.ready||0)>0);
    badge.title=`${rank.name||'Fresh Listener'} · ${formatNumber(data?.streak)}-day streak`;
    const prior=Number(localStorage.getItem('hearnify_streak_rank_days')||0);
    if(days>0&&prior>0&&days>prior){badge.classList.add('rank-up');setTimeout(()=>badge.classList.remove('rank-up'),1800);toast(`New streak rank: ${rank.name}!`);try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}}
    if(days>0)localStorage.setItem('hearnify_streak_rank_days',String(days));
  }
  function formatTime(seconds) { const value = Math.max(0, Math.floor(Number(seconds) || 0)); return `${Math.floor(value / 60)}:${String(value % 60).padStart(2, '0')}`; }
  function safeText(value) { const div = document.createElement('div'); div.textContent = String(value ?? ''); return div.innerHTML; }
  function trackKey(track) { return `${track?.provider || ''}:${track?.track_id || ''}`; }
  function collectionKey(item) { return `${item?.provider || ''}:${item?.collection_id || ''}`; }
  function artwork(url, className = 'row-art') { return `<span class="${className}">${url ? `<img src="${safeText(url)}" alt="" loading="lazy">` : '<i>♫</i>'}</span>`; }
  // Resonance Hall is one ink-plum design (2026-11-11): every screen is built on
  // the dark layer, so the theme is always dark and Settings no longer offers Light.
  function applyTheme(theme, persist = true) { const next='dark';document.documentElement.dataset.theme=next;document.querySelector('meta[name="theme-color"]')?.setAttribute('content','#100B1C');if(persist)try{localStorage.setItem('hearnify_theme',next);}catch(_){} }

  function paintAvatar(imageId, initialId, photoUrl, initial) {
    const image = $(`#${imageId}`), fallback = $(`#${initialId}`);
    if (!image && !fallback) return;                    // element lives in a modal that is not open
    if (fallback) fallback.textContent = initial;
    if (!photoUrl) { if (image) image.hidden = true; if (fallback) fallback.hidden = false; return; }
    if (!image) return;
    image.onload = () => { image.hidden = false; if (fallback) fallback.hidden = true; };
    image.onerror = () => { image.hidden = true; if (fallback) fallback.hidden = false; };
    image.src = String(photoUrl);
  }

  function applySafeAreas() {
    if (!tg) return;
    const safe = tg.safeAreaInset || {};
    const content = tg.contentSafeAreaInset || {};
    const root = document.documentElement.style;
    root.setProperty('--tg-safe-top', `${Math.max(0, safe.top || 0)}px`);
    root.setProperty('--tg-content-safe-top', `${Math.max(0, content.top || 0)}px`);
    root.setProperty('--tg-safe-bottom', `${Math.max(0, safe.bottom || content.bottom || 0)}px`);
  }

  function initTelegram() {
    if (!tg) return;
    tg.ready(); tg.expand();
    // The home is one fixed screen: Telegram's pull-down gesture must not drag it like a scrolling page (Bot API 7.7+).
    try { tg.disableVerticalSwipes?.(); } catch (_) {}
    try { tg.setHeaderColor('#090d16'); tg.setBackgroundColor('#090d16'); tg.setBottomBarColor('#090d16'); } catch (_) {}
    applySafeAreas();
    ['safeAreaChanged', 'contentSafeAreaChanged', 'viewportChanged', 'activated'].forEach(event => tg.onEvent(event, applySafeAreas));
  }

  /*
   * In-flight coalescing for READS.
   *
   * `bootstrap` is requested from seventeen places — after every claim,
   * check-in, boost and bonus — and several of those fire within the same
   * moment, so the app was waiting on two or three identical round trips
   * before it could repaint. Anything already in flight is shared, and a
   * just-finished GET is reusable for a beat.
   *
   * READS ONLY, and never a claim: a POST changes something, so every one of
   * them must reach the server on its own.
   */
  const inflight = new Map();
  const COALESCE_MS = 350;

  /* The read-ahead (2026-10-19): while the splash is up, ONE request (warm)
     brings the states behind the most-opened sheets; a sheet opened within a
     minute gets its own copy at once instead of waiting on mobile data. Any
     write throws it away, exactly like the coalescing below. */
  const warmed = new Map();
  const WARM_KEYS = new Set(['pulse', 'daily-progress', 'streak', 'tasks', 'bonus', 'tour', 'energy']);
  // Bookkeeping posts (a dot marked seen, an ad event) change none of those states.
  const QUIET_WRITES = new Set(['notifications', 'activity-notices', 'ad-event', 'adguard', 'feedback']);
  let warming = null;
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
  async function api(endpoint, options = {}) {
    const isRead = (options.method || 'GET') === 'GET';
    // Asked while the read-ahead is still on its way: wait for it, not a second request.
    if (isRead && !options.query && warming && WARM_KEYS.has(endpoint) && !warmed.has(endpoint)) await warming;
    if (isRead && !options.query && warmed.has(endpoint)) {
      const hit = warmed.get(endpoint);
      if (Date.now() - hit.at < 60000) return aged(JSON.parse(JSON.stringify(hit.data)), Math.floor((Date.now() - hit.at) / 1000));
      warmed.delete(endpoint);
    }
    // A claim changes bootstrap and task eligibility. A recently resolved
    // GET held for coalescing must not supply the pre-claim cards again.
    if (!isRead) { inflight.clear(); if (!QUIET_WRITES.has(endpoint)) warmed.clear(); }
    const key = isRead ? endpoint + (options.query || '') : null;
    if (key && inflight.has(key)) return inflight.get(key);
    const run = apiFetch(endpoint, options);
    if (!isRead) run.then(() => inflight.clear(), () => inflight.clear());
    if (key) {
      inflight.set(key, run);
      // Held briefly after settling so a burst of callers shares one answer,
      // then dropped so the next read is genuinely fresh.
      const release = () => setTimeout(() => { if (inflight.get(key) === run) inflight.delete(key); }, COALESCE_MS);
      run.then(release, () => inflight.delete(key));
    }
    return run;
  }

  /* Identity that does not depend on a cookie. Telegram's embedded browsers
     often drop the session cookie, which used to turn a successful login into
     "Open Hearnify from Telegram" on every later call. The signed token from
     the server (and, failing that, the raw launch data) rides on each request. */
  const TOKEN_KEY = 'hearnify_auth_token';
  function getAuthToken() {
    if (state.token) return state.token;
    try { state.token = localStorage.getItem(TOKEN_KEY) || ''; } catch (_) {}
    return state.token || '';
  }
  function setAuthToken(value) {
    if (!value) return;
    state.token = String(value);
    try { localStorage.setItem(TOKEN_KEY, state.token); } catch (_) {}
  }
  function identityHeaders() {
    const h = {}, token = getAuthToken(), init = telegramLaunchData();
    if (token) h['X-Hearnify-Token'] = token;
    if (init && init.length < 3500) h['X-Telegram-Init-Data'] = init;
    return h;
  }
  /* Same-origin URLs the browser fetches on its own (the audio element) cannot
     carry headers, so the token travels in the query string for those. */
  function withAuthUrl(url) {
    const token = getAuthToken();
    if (!url || !token || !String(url).includes('/api/stream.php')) return url;
    return url + (String(url).includes('?') ? '&' : '?') + 'ht=' + encodeURIComponent(token);
  }

  async function apiFetch(endpoint, options = {}) {
    const config = { method: options.method || 'GET', headers: { Accept: 'application/json', ...identityHeaders() } };
    if (config.method !== 'GET') {
      config.headers['Content-Type'] = 'application/json';
      config.headers['X-CSRF-Token'] = state.csrf;
      config.body = JSON.stringify({ ...(options.body || {}), csrf_token: state.csrf });
    }
    // The bootstrap names the dictionary version this page already holds, so
    // the server leaves the (large) dictionary out unless it changed.
    let query = options.query || '';
    if (endpoint === 'bootstrap' && config.method === 'GET' && state.uiV) query += (query ? '&' : '?') + 'ui=' + encodeURIComponent(state.uiV);
    const {response,result} = await taskJson(`${boot.base}/api/${endpoint}.php${query}`, config, options.timeout);

    if(result?.error?.code === 'ADS_BLOCKED') paintAdBlock(result.ad_guard?.message || {});

    // A session that rotated behind our back leaves the page holding a dead
    // token, and every action then fails with "Please refresh and try again."
    // Fetch a fresh token once and replay the request instead of dead-ending
    // the player. Guarded so a genuinely rejected token cannot loop.
    if (response.status === 403 && result?.error?.code === 'INVALID_ACTION_TOKEN' && !options.__retried) {
      try {
        const {result:fresh} = await taskJson(`${boot.base}/api/bootstrap.php`, { headers: { Accept: 'application/json', ...identityHeaders() } });
        if (fresh?.success && fresh.data?.csrf_token) {
          state.csrf = fresh.data.csrf_token;
          if (fresh.data.auth_token) setAuthToken(fresh.data.auth_token);
          return apiFetch(endpoint, { ...options, __retried: true });
        }
      } catch (_) { /* fall through to the normal error */ }
    }

    // A dropped session is not the end: sign in again from the launch data
    // Telegram still holds, then replay the request once.
    if (response.status === 401 && result?.error?.code === 'AUTH_REQUIRED' && !options.__reauthed) {
      try {
        const data = await authenticate();
        state.csrf = data.csrf_token || state.csrf;
        return apiFetch(endpoint, { ...options, __reauthed: true });
      } catch (_) { /* fall through to the normal error */ }
    }

    if (!response.ok || !result.success) {
      if(result.join_required)window.WaizSocial?.requireJoin();
      // Receipt email (2026-11-28): a withdrawal answered "add your email" before anything changed — ask once in the
      // shared sheet (shared/account-recovery.js), then send the very same request again.
      if (result?.receipt_email_required && !options.__wzr && hfRecovery()) {
        if (await window.WaizRecovery.askEmail()) return apiFetch(endpoint, { ...options, __wzr: true });
      }
      // The CODE travels with the message. The queue screen has to be able to
      // answer every refusal with the same neutral copy, and it cannot do that
      // from a sentence it would have to pattern-match.
      const failure = new Error(result.error?.message || 'Request failed.');
      failure.code = String(result.error?.code || '');
      failure.payload = result.error || {};
      throw failure;
    }
    if (result.data?.receipt?.to) { try { if (hfRecovery()) window.WaizRecovery.receipt(result.data.receipt); } catch (_) {} }
    return result.data;
  }

  /* Receipt email + account recovery (2026-11-28): the shared module (shared/account-recovery.js), set up on first
     use — Settings › About › Recover my old account ([data-wzr-open]), the email sheet a withdrawal opens, and the
     "Welcome back" card after a restore restarts the app. */
  function hfRecovery() {
    const W = window.WaizRecovery;
    if (!W) return null;
    if (!hfRecovery.done) {
      hfRecovery.done = true;
      W.init({ app: 'hearnify', name: 'Hearnify', call: (op, d) => api('recovery', { method: 'POST', body: { operation: op, ...d } }) });
    }
    return W;
  }
  window.addEventListener('load', () => { try { hfRecovery(); } catch (_) {} });

  async function taskJson(url, config, timeout = 25000) {
    const controller = new AbortController();
    const timer = setTimeout(()=>controller.abort(), Math.max(1000,Number(timeout)||25000));
    try {
      const response = await fetch(url,{...config,signal:controller.signal});
      const result = await response.json().catch(error=>{if(error.name==='AbortError')throw error;return {success:false,error:{message:'Unexpected server response.'}};});
      return {response,result};
    } catch(error) {
      if(error.name==='AbortError'){const failure=new Error('The request timed out. Please check your connection and try again.');failure.code='REQUEST_TIMEOUT';throw failure;}
      throw error;
    } finally {clearTimeout(timer);}
  }

  function toast(message, type = '') {
    if (!message) return;   // a silent error (already collected) carries no message
    const item = document.createElement('div'); item.className = `toast ${type}`; item.textContent = message;
    $('#toastStack').append(item); setTimeout(() => item.remove(), 3300);
  }

  /* Telegram's WebView occasionally constructs WebApp before it copies initData
     into the SDK object.  The raw value is already present in the URL fragment
     in that case.  Reading it and waiting briefly prevents a real Telegram
     launch being mistaken for an external-browser launch. */
  function telegramLaunchData() {
    let value = String(tg?.initData || '');
    if (!value) {
      // Telegram may put tgWebAppData in either location. Parse them
      // separately: joining "#...&?..." produced a literal ? in the key and
      // made query-based launches invisible.
      for (const raw of [location.hash.replace(/^#/, ''), location.search.replace(/^\?/, '')]) {
        try { value = new URLSearchParams(raw).get('tgWebAppData') || ''; } catch (_) {}
        if (value) break;
      }
    }
    if (value) { try { sessionStorage.setItem('hearnify_tg_init', value); } catch (_) {} }
    if (!value) { try { value = sessionStorage.getItem('hearnify_tg_init') || ''; } catch (_) {} }
    return value;
  }

  async function authenticate() {
    let initData = telegramLaunchData();
    // Eight short retries cover Telegram Android/iOS startup without making a
    // failed launch keep the splash screen up for seconds.
    for (let attempt = 0; !initData && tg && attempt < 8; attempt++) {
      await new Promise(resolve => setTimeout(resolve, 125));
      initData = telegramLaunchData();
    }
    const headers = { 'Content-Type': 'application/json' };
    const known = getAuthToken(); if (known) headers['X-Hearnify-Token'] = known;
    const response = await fetch(`${boot.base}/api/auth.php`, { method: 'POST', headers, body: JSON.stringify({ init_data: initData, start_param: tg?.initDataUnsafe?.start_param || '' }) });
    const result = await response.json().catch(() => ({ success: false, error: { message: 'Hearnify could not reach the server. Check your connection and reopen it.' } }));
    if (!result.success) throw new Error(result.error?.message || 'Authentication failed.');
    if (result.data?.auth_token) setAuthToken(result.data.auth_token);
    return result.data;
  }

/* The languages Hearnify offers and the currency each one implies. This mirrors
   waizLanguageTable()/waizCurrencyTable() in waiz-locale.php — a language that
   belongs to one country pins that country's money, and English follows the
   country we detected instead. */
const WAIZ_LANGS = [
  { key:'english',    native:'English',          label:'English',    cur:null,  sym:null,  cc:null },
  { key:'tagalog',    native:'Tagalog',          label:'Filipino',   cur:'PHP', sym:'\u20b1', cc:'ph' },
  { key:'khmer',      native:'\u1797\u17b6\u179f\u17b6\u1781\u17d2\u1798\u17c2\u179a', label:'Khmer', cur:'KHR', sym:'\u17db', cc:'kh' },
  { key:'thai',       native:'\u0e44\u0e17\u0e22', label:'Thai',  cur:'THB', sym:'\u0e3f', cc:'th' },
  { key:'vietnamese', native:'Ti\u1ebfng Vi\u1ec7t', label:'Vietnamese', cur:'VND', sym:'\u20ab', cc:'vn' },
  { key:'indonesian', native:'Bahasa Indonesia', label:'Indonesian', cur:'IDR', sym:'Rp', cc:'id' },
  { key:'japanese',   native:'\u65e5\u672c\u8a9e', label:'Japanese', cur:'JPY', sym:'\u00a5', cc:'jp' },
  { key:'hindi',      native:'\u0939\u093f\u0928\u094d\u0926\u0940', label:'Hindi', cur:'INR', sym:'\u20b9', cc:'in' },
  { key:'german',     native:'Deutsch',          label:'German',     cur:'EUR', sym:'\u20ac', cc:'eu' },
  { key:'turkish',    native:'T\u00fcrk\u00e7e', label:'Turkish',  cur:'TRY', sym:'\u20ba', cc:'tr' },
];
/* Units of each currency per PHP1, and the step every amount rounds to. Kept in
   lockstep with the PHP table so the preview never disagrees with the server. */
function waizCurrencyRules(cur) {
  const definition = (waizLocale.currencies || {})[cur] || (cur === waizLocale.currency ? waizLocale : {});
  return { r: Number(definition.rate || 0), s: Math.max(0.000001, Number(definition.step || 1)),
    after: definition.pos === 'after', sp: !!definition.space };
}
function waizRequire(php, cur) {
  const c = waizCurrencyRules(cur);
  return Math.round(Math.ceil(php * c.r / c.s - 1e-9) * c.s * 1e6) / 1e6;
}
function waizPayout(php, cur) {
  const c = waizCurrencyRules(cur);
  return Math.round(Math.floor(php * c.r / c.s + 1e-9) * c.s * 1e6) / 1e6;
}

/* Money display. The points chip abbreviates once it reaches a thousand and
   the cash chip always shows its full number. Two decimals since 2026-10-03:
   126,239 reads "126.23k", not a vague "126k"; trailing zeros drop (20,000 →
   "20k"). Truncating rather than rounding keeps 999,999 from reading as
   "1,000k" and never shows a balance higher than it really is. */
function waizTrimZero(v){
  v = Math.floor(v * 100 + 1e-7) / 100;
  return v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).replace(/\.?0+$/, '');
}
function waizCompact(n){
  const a = Math.abs(n);
  if (a < 1e3) return Math.trunc(n).toLocaleString('en-US');
  if (a < 1e6) return waizTrimZero(n / 1e3) + 'k';
  if (a < 1e9) return waizTrimZero(n / 1e6) + 'M';
  return waizTrimZero(n / 1e9) + 'B';
}
/*
 * How a reward is printed.
 *
 * CASH wears the listener's own currency symbol — ₱12, ₹12, Rp 12 — resolved
 * from their country by the locale engine, so the same reward reads correctly
 * on every server. It was being printed as a bare number next to an icon, so a
 * ₱12 streak reward simply said "12".
 *
 * POINTS DELIBERATELY DO NOT WEAR A CURRENCY SYMBOL. Points are a COUNT, not
 * money: 1,500 of them are worth ₱1. Writing "₱125,000" beside a 125,000-point
 * balance tells the listener they hold a hundred and twenty-five thousand
 * pesos, which is off by a factor of 1,500 — and that exact mistake has already
 * cost this app once. The coin icon is what marks them as points.
 */
function rewardAmount(type, amount){
  const n = Number(amount || 0);
  // Hearn Cash v2 (2026-11-20): Hearn Cash in its own unit and running minutes ("+10 min").
  if (String(type) === 'hc') return formatNumber(n);
  if (String(type) === 'hc_minutes') return n >= 60 && n % 60 === 0 ? (n / 60) + ' h' : formatNumber(n) + ' min';
  if (String(type) !== 'cash') return formatNumber(n);
  const loc = waizLocale || {};
  /* Reward amounts are authored and stored in PHP value. Show the equivalent
     in the listener's detected currency; the ledger remains PHP-denominated.
     Pesos need no conversion: show the exact centavos (a ₱7.50 credit read
     "₱7" when it went through the whole-peso payout step). */
  const cur = loc.currency || 'PHP';
  const local = cur === 'PHP' ? Math.floor(n * 100 + 1e-6) / 100 : waizPayout(n, cur);
  return waizMoney(local, loc.symbol || '\u20b1',
    { decimals: Math.max(Number(loc.decimals || 0), Number.isInteger(local) ? 0 : 2), after: loc.pos === 'after', space: !!loc.space });
}
function rewardIconKind(type){
  return type==='cash'||type==='hc'||type==='hc_minutes'?'cash':type==='tickets'?'ticket':type==='streak'?'streak':'points';
}

function waizMoney(amount, symbol, opts){
  opts = opts || {};
  const num = opts.compact
    ? waizCompact(Number(amount) || 0)
    : Number(amount || 0).toLocaleString('en-US', {
        minimumFractionDigits: opts.decimals ?? 0, maximumFractionDigits: opts.decimals ?? 0 });
  const gap = opts.space ? ' ' : '';
  return opts.after ? (num + gap + symbol) : (symbol + gap + num);
}
function payoutMoney(item) {
  if (item.amount_label) return String(item.amount_label);
  const code = String(item.currency || 'PHP').toUpperCase();
  const cur = (waizLocale.currencies || {})[code] || {};
  const symbol = cur.symbol || (code === 'PHP' ? '₱' : code === 'USD' ? '$' : code);
  const number = Number(item.amount || 0).toLocaleString('en-US', {
    minimumFractionDigits: 0, maximumFractionDigits: Math.max(2, Number(cur.dec) || 0) });
  const gap = cur.space ? ' ' : '';
  return cur.pos === 'after' ? number + gap + symbol : symbol + gap + number;
}
/* The locale the server resolved for this player (language -> currency). */
let waizLocale = { symbol: '₱', currency: 'PHP', pos: 'before', space: false, decimals: 2 };

/**
 * Language switch curtain.
 *
 * Changing language changes the money on screen, so snapping the numbers over
 * with a toast reads like a glitch. This holds a curtain up while the real work
 * happens — saving the choice, letting the server re-resolve the currency, then
 * repainting every balance — and shows the currency actually changing.
 *
 * Each step only advances when its work is done, so the curtain never claims to
 * have finished something it has not.
 */
function langSwitchOpen(fromSym, toSym, langLabel){
  const old = document.getElementById('langSwitch');
  if (old) old.remove();
  // Remembered so the curtain is never on screen for less than a beat. On a
  // fast connection the work finishes in milliseconds and a curtain that
  // flashes reads as a glitch rather than a transition.
  langSwitchOpen._at = Date.now();
  const el = document.createElement('div');
  el.id = 'langSwitch';
  el.className = 'ls-layer';
  el.setAttribute('role', 'status');
  el.setAttribute('aria-live', 'polite');
  el.innerHTML = `
    <div class="ls-card">
      <div class="ls-swap" aria-hidden="true">
        <span class="ls-language" data-no-i18n>${safeText(fromSym || '')}</span>
        <span class="ls-arrow">✓</span>
        
      </div>
      <b class="ls-title">Updating your language</b>
      <ol class="ls-steps">
        <li data-step="0"><i></i><span>Saving your choice</span></li>
        <li data-step="1"><i></i><span>Updating your language</span></li>
        <li data-step="2"><i></i><span>Refreshing your balances</span></li>
      </ol>
    </div>`;
  document.body.appendChild(el);
  document.body.style.overflow = 'hidden';
  requestAnimationFrame(() => el.classList.add('open'));
  return el;
}
function langSwitchStep(el, index, state){
  if (!el) return;
  el.querySelectorAll('.ls-steps li').forEach(li => {
    const i = Number(li.dataset.step);
    li.classList.toggle('doing', i === index && state !== 'fail');
    li.classList.toggle('done', i < index);
    li.classList.toggle('fail', i === index && state === 'fail');
  });
}
function langSwitchClose(el, delay, immediate){
  if (!el) return;
  // The floor exists to stop a successful switch flashing past. A FAILURE gets
  // no floor: the player needs the error and their buttons back at once.
  const MIN_ON_SCREEN = 1100;
  const elapsed = Date.now() - (langSwitchOpen._at || 0);
  const wait = immediate ? (delay || 0) : Math.max(delay || 0, MIN_ON_SCREEN - elapsed);
  setTimeout(() => {
    el.classList.remove('open');
    document.body.style.overflow = '';
    setTimeout(() => el.remove(), 280);
  }, Math.max(0, wait));
}

  /* Streak tiers mirror hf_streak_badges: 1, 3, 7, 10, 14, 30, 60. */
  const STREAK_TIERS=[[60,'legend'],[30,'master'],[14,'keeper'],[10,'ace'],[7,'frequent'],[3,'tuned'],[1,'first']];
  function streakTier(days){const d=Number(days||0);for(const [min,name] of STREAK_TIERS)if(d>=min)return name;return 'none';}
  function paintStreakTier(days){
    const badge=$('#streakRankBadge');if(!badge)return;
    const tier=streakTier(days);
    if(badge.dataset.tier===tier)return;
    // Only re-trigger the celebration when the tier actually changes, so it
    // marks reaching a milestone rather than firing on every repaint.
    const climbed=badge.dataset.tier&&badge.dataset.tier!=='none'&&tier!=='none';
    badge.dataset.tier=tier;
    badge.className='hud-streak-mini streak-'+tier;
    if(climbed){badge.classList.remove('streak-up');void badge.offsetWidth;badge.classList.add('streak-up');}
  }
  /* A task button should DO the task. Listening starts the player, Boost opens
     the boost sheet — anything else still just routes, because that is all it
     can honestly do. */
  function runTaskAction(target, metric, button) {
    if (metric === 'bonus_tasks' || target === 'bonus-task') {
      openModal('bonus-task');
      return;
    }
    if (metric === 'pulse' || metric === 'pulse_runs' || target === 'pulse') { openModal('pulse'); return; }
    if (metric === 'ads') {
      if (!window.HearnifyAds?.enabled) {
        toast('Reward ads are available after the Hearnify database is connected.', 'error');
        return;
      }
      button.disabled = true;
      const origin = activeModalType;
      button.textContent = t('loading_ad','Loading ad…');
      window.HearnifyAds.earn('daily-progress',{operation:'reward_break',placement:'daily_ads'}).then(async result=>{
        if (result?.ads_exhausted || result?.ads_cooldown) {
          toast(result.msg||t('no_ads','No reward ads available right now.'),'error');
          button.disabled=false;button.textContent='Watch';return;
        }
        toast('Reward break complete. Daily mission progress updated.');
        paintBootstrap(await api('bootstrap'));
        if (activeModalType === origin) openModal(origin === 'season-task' ? 'season-task' : 'daily-task',{back:true});
      }).catch(error=>{toast(error.message,'error');button.disabled=false;button.textContent='Watch';});
      return;
    }
    const wantsPlay  = metric === 'listen_minutes' || metric === 'songs' || target === 'listen';
    const wantsBoost = metric === 'boosts' || target === 'boost';
    if (wantsBoost) {
      closeModal();
      navigate('player');
      // The sheet lives on the player, so let the view settle before opening it.
      setTimeout(() => {
        const b = $('#boostButton');
        if (b) b.click(); else toast(t('boost_unavailable', 'Boost is not available right now.'), 'error');
      }, 340);
      return;
    }
    if (wantsPlay) {
      closeModal();
      navigate('player');
      setTimeout(() => {
        // Only start it if nothing is already playing — a task button must never
        // interrupt the track the player chose.
        const playing = !audio.paused && !audio.ended;
        if (!playing) togglePlayback();
      }, 340);
      return;
    }
    if (target === 'home')   { closeModal(); navigate('home');   return; }
    openModal(target);
  }
  /*
   * Listening-minute energy.
   *
   * The daily cap used to exist only as a server error you hit on your
   * fifteenth claim, which reads as the app breaking rather than as a rule.
   * Showing the meter the whole time makes it a budget the listener can plan
   * around, and it is the same number the server enforces — it comes FROM the
   * server, never counted in the client.
   */
  /*
   * The songs meter.
   *
   * It shows the pool and the countdown to the next free song — "Each one earns
   * +25" was restating what the ring already says a centimetre away, so it told
   * the listener nothing they could act on. What they can act on is: how many
   * are left, and when the next one lands.
   */
  /*
   * The songs meter, minimal.
   *
   * A record, "12 / 15", and a plus. The old card carried a label, a sentence,
   * a progress rail and a count — 58px of chrome to say one number, and it
   * pushed the home screen into scrolling, which is the one thing an app must
   * not do. The count IS the information; everything else was decoration.
   */
  let energyTicker=null;
  function paintEnergy(e){
    const box=$('#songEnergy'); if(!box||!e) return;
    state.energy=e;
    const max=Math.max(1,Number(e.max||15)), now=Math.max(0,Math.min(max,Number(e.energy||0)));
    const count=$('#songEnergyCount'); if(count) count.textContent=`${now} / ${max}`;
    box.classList.toggle('is-empty',now<=0);
    box.classList.toggle('is-low',now>0&&now<=3);
    box.classList.toggle('is-full',now>=max);
    paintDeck();
    // The countdown belongs on the button's title, not in the layout.
    box.title = e.unavailable ? ''
      : (now>=max ? t('songs_full','Full — go listen')
                  : `${t('next_in','Next in')} ${e.next_label||''}`);
    if(energyTicker){clearInterval(energyTicker);energyTicker=null;}
    if(now<max&&Number(e.next_in)>0){
      let left=Number(e.next_in);
      energyTicker=setInterval(async()=>{
        left-=1;
        if(left<=0){ clearInterval(energyTicker); energyTicker=null;
          try{ paintEnergy(await api('energy')); }catch(_){}
          return; }
        box.title=`${t('next_in','Next in')} ${humanTime(left)}`;
      },1000);
    }
  }
  /*
   * ONE energy per track-play, and the HUD has to show it landing.
   *
   * The charge happens at whichever comes first: sixty verified seconds on the
   * track, or claiming that track's points. The server is what actually spends
   * it (inside the claim transaction, so two tabs cannot both pass) — but the
   * HUD used to wait for the next bootstrap, so "15/15" sat there through the
   * whole minute and then jumped. It now moves on the same beat as the charge:
   * the authoritative meter when the payload carries one, otherwise a single
   * optimistic step that the immediate refetch reconciles.
   *
   * `chargedTokens` is the double-charge guard for the DISPLAY. The same
   * track-play reaches this twice by design — once at sixty seconds and again
   * on the claim — and it is one charge, so the second call must not move the
   * number a second time.
   */
  const chargedTokens=new Set();
  function chargeEnergy(token,payload){
    const key=String(token||'');
    if(payload&&payload.energy){paintEnergy(payload.energy);chargedTokens.add(key);return;}
    if(key&&chargedTokens.has(key))return;
    if(key)chargedTokens.add(key);
    // Keep the set from growing for the length of a listening session.
    if(chargedTokens.size>40)chargedTokens.clear();
    const e=state.energy;
    if(e&&Number(e.energy)>0)paintEnergy({...e,energy:Number(e.energy)-1});
    api('energy').then(paintEnergy).catch(()=>{});
  }
  function humanTime(s){
    s=Math.max(0,Math.round(s));
    if(s<60)return s+'s';
    const m=Math.floor(s/60); if(m<60)return `${m}:${String(s%60).padStart(2,'0')}`;
    const h=Math.floor(m/60), r=m%60; return r?`${h}h ${r}m`:`${h}h`;
  }
  /*
   * A repaint that changes nothing still costs a full pass over the DOM, and
   * bootstrap is fetched after every action. Comparing the payload first makes
   * the no-op case free, which is most of them.
   */
  let lastPaintKey = '';
  function paintBootstrap(data) {
    window.WaizNotice?.start(() => api('activity-notices'));
    state.data = data; state.csrf = data.csrf_token;
    if (data.auth_token) setAuthToken(data.auth_token);
    paintRankFloat(data.ranking_top);
    // Points back for a payout review (2026-11-04): announced once, when this bootstrap credited them.
    if (Array.isArray(data.review_points_back) && data.review_points_back.length) {
      const pts = data.review_points_back.reduce((a, r) => a + (Number(r.points) || 0), 0);
      toast('\u2B50 +' + pts.toLocaleString() + ' Points back for your review. Thank you!', 'success');
    }
    try { window.HearnifyPulse?.onBootstrap?.(data); } catch (_) {}
    try { window.HearnRun?.onBootstrap?.(data); } catch (_) {}
    try {
      const key = JSON.stringify([data.balances, data.energy, data.daily, data.progression, data.strings?.lang]);
      if (key === lastPaintKey) return;
      lastPaintKey = key;
    } catch (_) { /* unserialisable payload: just paint */ }
    // The dictionary rides with the state, so the words change in the same
    // repaint that changes the money — a language switch already refetches
    // the bootstrap, and now that is all it takes.
    if (data.strings && data.strings.t) {
      STRINGS = data.strings.t;
      const locale = data.balances?.locale || {};
      document.documentElement.lang = locale.code || 'en';
      if (data.strings.ui) {
        UI?.setDictionary(data.strings.ui, {code:locale.code || 'en',rtl:!!locale.rtl});
        state.uiV = data.strings.ui_v || '';
      } else if (!data.strings.ui_v) {
        UI?.setDictionary({}, {code:locale.code || 'en',rtl:!!locale.rtl});
        state.uiV = '';
      }
      // Otherwise the server left the dictionary out because this page already
      // holds that version (?ui=…), so the one in use stays.
      // Help language (2026-11-12): with an English interface, instructions and "How it works" read in the
      // country's language; every other word stays English (shared/help-language.php).
      const help = data.strings.help && data.strings.help.ui;
      if (help && window.WaizI18n) {
        if (!HELP) HELP = window.WaizI18n.create({dictionary: help, skip: '#displayName,#profileName,.track-card b,.track-main b',
          scope: '[data-help],.hft-card header b,.hft-t,.hft-s,.pw-rules,.hst-note,.hnow-warn,.hnow-contrib,.hst-fast p,.hst-goal'});
        else HELP.setDictionary(help);
        document.documentElement.dataset.helpLang = data.strings.help.code || '';
        // The local flag at the start of each instruction card's title (2026-11-26).
        if (data.strings.help.flag) { document.documentElement.dataset.helpFlag = data.strings.help.flag; document.documentElement.style.setProperty('--help-flag', JSON.stringify(data.strings.help.flag)); }
      } else if (HELP && data.strings.help === null) {
        HELP.setDictionary({});
        delete document.documentElement.dataset.helpLang;
        delete document.documentElement.dataset.helpFlag;
      }
    }
    applyStaticText();
    const user = data.user, balances = data.balances, daily = data.daily;
    const name = user.display_name || user.first_name || 'Listener';
    const nameEl=$('#displayName');if(nameEl)nameEl.textContent = name;
    const heroBg=$('#profileHeroBg');if(heroBg)heroBg.style.backgroundImage=user.photo_url?`url("${String(user.photo_url).replace(/"/g,'')}")`:'';
    const initial = String(user.first_name || user.username || 'L').charAt(0).toUpperCase();
    paintAvatar('avatarImage', 'avatarInitial', user.photo_url, initial);
    paintAvatar('profileAvatarImage', 'profileAvatarInitial', user.photo_url, initial);


    // Hearn Coin is a COUNT, not money. It used to be printed with a currency
    // symbol ("₱310k"), which now sits directly beside the real Hearn Cash
    // balance and read as though the player held ₱310,000. The coin icon on
    // the chip is the label; the number is just the number.
    $('#pointsBalance').textContent = waizMoney(balances.points, '', { compact: true });
    const pp=$('#profilePoints');if(pp)pp.textContent = formatNumber(balances.points);
    const profileCash=$('#profileCash');if(profileCash){const loc=balances.locale||{};profileCash.textContent=balances.cash.label||waizMoney(balances.cash.value||0,balances.cash.symbol||'\u20b1',{decimals:loc.decimals??2,after:loc.pos==='after',space:!!loc.space});const sym=$('#profileCashSymbol');if(sym)sym.textContent='';}
    if (balances.locale) waizLocale = Object.assign({}, waizLocale, balances.locale);
    const chip=$('#seasonChip'),chipSeason=data.progression?.season,floatRewardEl=$('#weeklyTaskFloat');
    if(chip){
      const inviteTask=(chipSeason?.tasks||[]).find(task=>String(task.metric)==='invites'&&task.reward&&Number(task.reward.amount)>0);
      const weeklyPrize=(chipSeason?.progress_rewards||[]).find(reward=>Number(reward.percent)===100);
      const advertised=weeklyPrize?.reward||inviteTask?.reward;
      chip.classList.remove('claimed');
      if(chipSeason){
        chip.hidden=false;
        $('#seasonChipTitle').textContent=t('season_task','Weekly Task');
        // Keep the reward visible in the Telegram-safe top navigation as
        // well as on the player shortcut. The top chip is often the first
        // weekly-task affordance a listener sees.
        $('#seasonChipReward').innerHTML='';
      } else chip.hidden=true;
      if(floatRewardEl){
        floatRewardEl.hidden=!advertised;
        floatRewardEl.innerHTML='';
      }
      if(advertised){
        const kind=rewardIconKind(advertised.type);
        const rewardMarkup=String(advertised.type)==='hc_minutes'?hcMinHtml(advertised.amount):`${icon(kind)}<span>+${rewardAmount(advertised.type,advertised.amount)}</span>`;
        const navReward=$('#seasonChipReward');
        if(navReward) navReward.innerHTML=rewardMarkup;
        if(floatRewardEl) floatRewardEl.innerHTML=rewardMarkup;
        chip.classList.toggle('claimed',!!(weeklyPrize?weeklyPrize.claimed:inviteTask?.claimed));
      }
    }
    // Cash is never abbreviated: 1000 cash reads "₱1,000".
    // The Hearn Cash chip carries the note icon, so the symbol rides with the
    // amount rather than in its own element. #cashSymbol no longer exists and
    // writing to it would throw here, half way through the paint.
    const cashSym = balances.cash.symbol || waizLocale.symbol || '₱';
    const hcEl = $('#cashBalance');
    const cashMoney = balances.cash.label || waizMoney(balances.cash.value || 0, cashSym,
      { decimals: waizLocale.decimals ?? 2, after: waizLocale.pos === 'after', space: waizLocale.space });
    // Hearn Cash v2 (owner, 2026-11-24): the chip shows Hearn Cash itself — 1,000 = $1 = ₱60, so 500 reads "500"
    // (≈ ₱30 / $0.50, in its tooltip), the same number as the Hearn Cash page. Printing the stored pesos made ₱300
    // read as "300 Hearn Cash". Rounded down, so the chip never shows more than the balance.
    if (hcEl) {
      const units = Number(balances.cash.base_php ?? balances.cash_balance ?? 0) / 0.06;
      hcEl.textContent = data.hc2?.on ? (units >= 100 ? Math.floor(units + 1e-6) : Math.floor(units * 100 + 1e-6) / 100).toLocaleString('en-US', { maximumFractionDigits: 2 }) : cashMoney;
      hcEl.title = data.hc2?.on ? '≈ ' + cashMoney : '';
    }
    paintEnergy(data.energy);
    $('#ticketBalance').textContent = balances.tickets; $('#streakValue').textContent = daily.streak;
    // Every milestone the badge passes changes how it looks. A longer streak is
    // worth more, so it has to LOOK worth more — the tier escalates the glow
    // rather than adding another number nobody reads.
    paintStreakTier(daily.streak);
    const streakBadge=$('#streakRankBadge');if(streakBadge)streakBadge.classList.toggle('is-live', Number(daily.streak||0) > 0);
    const ps=$('#profileStreak');if(ps)ps.textContent = `${daily.streak} days`;
    const pf=$('#profileFragments');if(pf)pf.textContent = `${data.rewards.fragments}/3`;
    $('#dailyCount').textContent = `${daily.completed}/${daily.target}`; $('#dailyProgress').style.width = `${Math.min(100, daily.completed / daily.target * 100)}%`;
    paintRingValue(state.tracks?.[state.index]);
    const names = ['M','T','W','T','F','S','S'];
    $('#weekRow').innerHTML = names.map((name, index) => `<span class="day ${daily.week[index] ? 'done' : index === daily.week.findIndex(done => !done) ? 'today' : ''}"><i>${daily.week[index] ? '✓' : index + 1}</i>${name}</span>`).join('');
    paintDailyLogin(data.progression?.daily || []);
    api('daily-progress').then(d=>{const el=$('#dailyDockBadge');if(el){el.hidden=!d.ready;el.textContent=String(d.ready||'');}}).catch(()=>{});
    api('streak').then(d=>{paintStreakRank(d);const el=$('#streakDockBadge');if(el){el.hidden=!d.ready;el.textContent=String(d.ready||'');}}).catch(()=>{});
    if (data.rank_prizes?.length) setTimeout(() => showRankPrizes(data.rank_prizes), 1600);
    if (data.features.demo) toast('Development preview: connect the Hearnify database before production.');
  }

  async function loadPublicPlaylists(){
    const rail=$('#publicPlaylists'),list=$('#publicPlaylistList');
    if(!rail||!list)return;
    try{
      const data=await api('public-playlists'),items=data.items||[];
      if(!items.length){rail.hidden=true;return;}
      rail.hidden=false;
      list.innerHTML=items.map((pl,i)=>`<article class="pub-card ${pl.recommended?'reco':''}">
        ${pl.recommended?'<em class="pub-reco">RECOMMENDED</em>':''}
        <span class="pub-art">\u266b</span>
        <b data-no-i18n>${safeText(pl.name)}</b><small>${safeText(pl.owner)} \u00b7 ${formatNumber(pl.track_count)} tracks</small>
        <span class="pub-saves">${formatNumber(pl.saves)} saves</span>
        ${pl.mine?'<span class="pub-mine">YOURS</span>':`<button class="pub-save" data-pub-save="${pl.id}">Save</button>`}
      </article>`).join('');
      $$('[data-pub-save]',list).forEach(button=>button.onclick=async()=>{button.disabled=true;
        try{await libraryMutation({operation:'save_public_playlist',playlist_id:Number(button.dataset.pubSave)},'Playlist saved to your library.');loadPublicPlaylists();}
        catch(error){toast(error.message,'error');button.disabled=false;}});
    }catch(_){rail.hidden=true;}
  }

  /* A failed or empty catalogue used to leave two blank rows and a toast that
     vanished in three seconds, which reads as "there are no songs". Say so
     plainly, offer one tap to retry, and retry once by itself. */
  function showTracksRetry(query, genre) {
    const html = '<button type="button" class="track-retry" data-retry-tracks>\u21bb Tap to reload songs</button>';
    ['#homeTracks', '#discoverTracks'].forEach(sel => { const el = $(sel); if (el && !el.children.length) el.innerHTML = html; });
    $$('[data-retry-tracks]').forEach(b => { b.onclick = () => { b.disabled = true; loadTracks(query, genre); }; });
  }

  async function loadTracks(query = '', genre = '', attempt = 0) {
    try {
      const params = new URLSearchParams();
      if (query) params.set('q', query); else if (genre) params.set('genre', genre);
      const qs = params.toString();
      const data = await api('search', { query: qs ? `?${qs}` : '' });
      state.catalogSource=query?`Search \u201c${query}\u201d`:genre?`${genre} \u00b7 Trending`:'For you';
      if (data.tracks.length && !state.tracks.length) { state.tracks = [...data.tracks]; state.index = 0; setQueueSource(state.catalogSource); selectTrack(0, false); }
      state.collections = [...(data.albums || []), ...(data.playlists || [])];
      renderTracks(data.tracks);
      renderCollections(data.albums || [], data.playlists || []);
      if (!data.tracks.length) {
        toast(query ? 'No tracks matched that search.' : 'Music is taking a moment to load. Try again shortly.');
        if (!query) { showTracksRetry(query, genre); if (attempt < 1) setTimeout(() => loadTracks(query, genre, attempt + 1), 2500); }
      }
    } catch (error) {
      toast(error.message, 'error');
      showTracksRetry(query, genre);
      if (attempt < 1) setTimeout(() => loadTracks(query, genre, attempt + 1), 2500);
    }
  }

  /*
   * What the ring says.
   *
   * A boosted song pays more, and the listener has to be able to SEE that
   * before they press play — a bonus nobody notices changes nobody's
   * behaviour. `reward_points` is computed on the server and simply printed
   * here; the client never multiplies anything itself, so the number on the
   * ring and the number that gets paid cannot drift apart.
   */
  function paintRingValue(track){
    const el=$('#ringValue'); if(!el) return;
    const base=Number(state.data?.rewards?.cycle_points||25);
    const basePays=Number(track?.reward_points||base);
    const storedRush=Math.max(1,Number(state.session?.rush_multiplier||1));
    const activeRush=Date.now()<Number(state.rushUntil||0);
    const rush=Boolean(state.session?.ready?storedRush>1:activeRush);
    const pays=Math.floor(basePays*(state.session?.ready?storedRush:(rush?2:1)));
    el.textContent=`+${formatNumber(pays)}`;
    const ring=$('#listenRing');
    // The badge names the deal ("2×", "+25") rather than just glowing.
    const chip=$('#ringBoost');
    if(chip){
      const label=track?.boost?.label||(rush?'2× RUSH':'');
      chip.textContent=label;
      chip.hidden=!label;
    }
    if(ring) ring.classList.toggle('boosted',pays>base||rush);
  }

  function rememberRush(seconds){
    const left=Math.max(0,Number(seconds)||0);
    state.rushUntil=left>0?Date.now()+left*1000:0;
    clearTimeout(rushWindowTimer);
    if(left>0)rushWindowTimer=setTimeout(()=>{
      if(Date.now()<state.rushUntil){rememberRush((state.rushUntil-Date.now())/1000);return;}
      state.rushUntil=0;
      paintRingValue(state.tracks?.[state.index]);paintDeck();
    },left*1000+100);
  }

  function renderTracks(tracks) {
    const cards = tracks.slice(0, 8).map((track, i) => `<button class="track-card" data-track="${i}">${artwork(track.artwork_url,`mini-art ${safeText(track.accent || (i % 2 ? 'cyan' : 'violet'))}`)}<b data-no-i18n>${safeText(track.title)}</b><small data-no-i18n>${safeText(track.artist)}</small></button>`).join('');
    $('#homeTracks').innerHTML = cards;
    $('#trackResultCount').textContent = `${tracks.length} result${tracks.length === 1 ? '' : 's'}`;
    $('#discoverTracks').innerHTML = tracks.map((track, i) => `<article class="track-row"><button class="track-main" data-track="${i}">${artwork(track.artwork_url)}<span><b data-no-i18n>${safeText(track.title)}</b><small data-no-i18n>${safeText(track.artist)} · ${safeText(track.genre || 'Music')}</small></span>${icon('play')}</button><button class="row-heart ${isFavorite(track) ? 'active' : ''}" data-favorite-track="${i}" aria-label="Toggle favorite">${isFavorite(track) ? '♥' : '♡'}</button></article>`).join('');
    $$('[data-track]').forEach(button => button.addEventListener('click', () => { const index=Number(button.dataset.track);state.tracks=[...tracks];setQueueSource(state.catalogSource);selectTrack(index,true);navigate('player'); }));
    $$('[data-favorite-track]').forEach(button => button.addEventListener('click', () => toggleFavorite(tracks[Number(button.dataset.favoriteTrack)])));
  }

  function renderCollections(albums, playlists) {
    const section = $('#collectionResults');
    if (!albums.length && !playlists.length) { section.innerHTML = ''; return; }
    const group = (title, items) => items.length ? `<section class="collection-group"><div class="result-heading"><span class="eyebrow">${title}</span><strong>${items.length}</strong></div><div class="collection-grid">${items.map((item,index)=>`<article class="collection-card">${artwork(item.artwork_url,'collection-art')}<button class="collection-open" data-collection="${safeText(item.collection_id)}"><b data-no-i18n>${safeText(item.title)}</b><small data-no-i18n>${safeText(item.artist)} · ${item.track_count} tracks</small></button>${item.is_album ? `<button class="collection-save ${isAlbumSaved(item)?'active':''}" data-album-index="${index}" data-album-group="${title}" aria-label="Save album">${isAlbumSaved(item)?'✓':'＋'}</button>` : ''}</article>`).join('')}</div></section>` : '';
    section.innerHTML = group('ALBUMS',albums) + group('PLAYLISTS',playlists);
    $$('[data-collection]',section).forEach(button=>button.onclick=()=>openCollection(button.dataset.collection));
    $$('[data-album-index]',section).forEach(button=>button.onclick=()=>{const source=button.dataset.albumGroup==='ALBUMS'?albums:playlists;toggleAlbum(source[Number(button.dataset.albumIndex)]);});
  }

  function selectTrack(index, autoplay = false) {
    const track = state.tracks[index]; if (!track) return;
    const playbackId=++state.playbackId;state.playAttempt++;state.wantsPlayback=Boolean(autoplay);audio.pause();
    state.index = index; stopHeartbeat(); state.session = null;state.sessionStarting=null;state.buffering=false;state.readyPing=false;state.ringCelebrated=false; resetRing();
    $('#trackTitle').textContent = track.title; $('#trackArtist').textContent = track.artist;
    $('#duration').textContent = formatTime(track.duration); 
    const art = $('#albumArt'); art.className = `album-art accent-${track.accent || ['violet','cyan','gold','rose'][index % 4]}`;
    const image = $('#artImage');
    if (track.artwork_url) { image.src = track.artwork_url; image.hidden = false; image.onerror = () => { image.hidden = true; }; } else image.hidden = true;
    paintRingValue(track);
    paintDeck();
    const seek=$('#seekBar');if(seek)seek.disabled=false;
    audio.src = withAuthUrl(track.stream_url || ''); audio.load();
    paintFavoriteButton();
    if (autoplay) void playCurrent(playbackId);
  }

  function benignPlaybackError(error) {
    const message=String(error?.message||'').toLowerCase();
    return error?.name==='AbortError'||message.includes('interrupted by a new load request')||message.includes('play() request was interrupted');
  }

  const claimGateActive=()=>Boolean(state.session?.ready)&&!state.claiming;
  function enforceClaimGate(){ if(!claimGateActive())return false; try{audio.pause();}catch(_){} claimGateNudge(); return true; }
  function claimGateNudge(){const ring=$('#listenRing');if(ring){ring.classList.add('demand');setTimeout(()=>ring.classList.remove('demand'),1400);}try{tg?.HapticFeedback?.notificationOccurred('warning');}catch(_){}$('#playerStatus').textContent='Claim your reward to keep the music playing.';toast('Claim your +Points first \u2014 the music resumes right after.','error');}
  async function playCurrent(expectedPlaybackId = state.playbackId) {
    if(enforceClaimGate())return;
    const track = state.tracks[state.index];
    if (!track?.is_streamable || !audio.src) return toast('This track is currently unavailable.', 'error');
    const attempt=++state.playAttempt;state.wantsPlayback=true;
    try {
      await audio.play();
      if(attempt!==state.playAttempt||expectedPlaybackId!==state.playbackId||!state.wantsPlayback)return;
      if (!track.reward_eligible) {
        resetRing(); $('#playerStatus').textContent = track.restriction_reason || 'Playing without listening rewards.';
      } else if (!state.session && !state.sessionStarting) {
        const starting=api('listen-start', { method: 'POST', body: { track: { ...track, audio_time: audio.currentTime } } });
        state.sessionStarting=starting;
        try {
          const session=await starting;
          if(attempt===state.playAttempt&&expectedPlaybackId===state.playbackId&&state.wantsPlayback){session._received_at=performance.now();state.session=session;startHeartbeat();}
        } finally { if(state.sessionStarting===starting)state.sessionStarting=null; }
      }
      if(attempt!==state.playAttempt||expectedPlaybackId!==state.playbackId)return;
      setPlayIcon(true); updateRing(state.session);
    } catch (error) { if(!benignPlaybackError(error)&&attempt===state.playAttempt)toast('Playback could not start. Try the next track.', 'error'); }
  }

  function pauseCurrent(){state.wantsPlayback=false;state.playAttempt++;audio.pause();}
  function togglePlayback() { (!audio.paused||state.wantsPlayback) ? pauseCurrent() : void playCurrent(); }
  function skipTrack(direction){
    if(state.boostSkip){state.boostSkip=false;}          // a boost buys one free skip
    else if(enforceClaimGate())return;
    const count=state.tracks.length;if(!count)return toast('Choose a track first.','error');
    if(direction<0&&audio.currentTime>3){audio.currentTime=0;if(audio.paused)void playCurrent();return;}
    let next;
    if(state.shuffle&&count>1){do{next=Math.floor(Math.random()*count);}while(next===state.index);}
    else next=(state.index+direction+count)%count;
    selectTrack(next,true);
    try{tg?.HapticFeedback?.impactOccurred('light');}catch(_){}
  }
  function setPlayIcon(playing) { $('#playIcon').src = `images/icons/${playing ? 'pause' : 'play'}.webp`;$('#playButton')?.classList.toggle('is-playing',Boolean(playing)); paintDeck(); }
  /* The home LISTEN deck (2026-10-03): the song on the player, whether it is
     playing, the songs left, and a Claim flag when a minute is ready — so
     the home screen never hides a reward waiting on the player page. */
  function paintDeck(){
    const deck=$('#hxDeck');if(!deck)return;
    const track=state.tracks?.[state.index];
    const playing=Boolean(audio&&!audio.paused&&!audio.ended);
    const ready=Boolean(state.session?.ready);
    deck.classList.toggle('is-playing',playing);
    deck.classList.toggle('is-ready',ready);
    const title=$('#hxTitle'),artist=$('#hxArtist'),st=$('#hxState'),art=$('#hxArt');
    if(title)title.textContent=track?.title||t('pick_a_song','Pick a song');
    if(artist)artist.textContent=track?.artist||'Hearnify';
    if(st)st.textContent=ready?t('reward_ready','REWARD READY'):playing?t('now_playing','NOW PLAYING'):t('listen_earn','LISTEN & EARN');
    if(art){if(track?.artwork_url){if(art.getAttribute('src')!==track.artwork_url){art.src=track.artwork_url;art.onerror=()=>{art.hidden=true;};}art.hidden=false;}else art.hidden=true;}
    const basePays=Number(track?.reward_points||state.data?.rewards?.cycle_points||25);
    const rushMultiplier=state.session?.ready?Math.max(1,Number(state.session?.rush_multiplier||1)):(Date.now()<Number(state.rushUntil||0)?2:1);
    const rate=$('#hxRate');if(rate)rate.textContent=`+${formatNumber(Math.floor(basePays*rushMultiplier))}`;
    const claim=$('#hxClaim');if(claim)claim.hidden=!ready;
    const e=state.energy;const en=$('#hxEnergy');
    if(en&&e){const max=Math.max(1,Number(e.max||15));en.textContent=`${Math.max(0,Math.min(max,Number(e.energy||0)))}/${max}`;}
  }
  function stopHeartbeat() { if (state.heartbeat) clearInterval(state.heartbeat); if(state.ringTicker)clearInterval(state.ringTicker); state.heartbeat = null;state.ringTicker=null; }
  function startHeartbeat() { stopHeartbeat(); state.heartbeat = setInterval(sendHeartbeat, 6000);state.ringTicker=setInterval(renderRingEstimate,250); }
  function renderRingEstimate(){
    if(!state.session||state.session.ready||audio.paused||audio.ended||state.buffering||document.visibilityState!=='visible')return;
    const total=Number(state.data?.rewards?.cycle_seconds||60),received=Number(state.session._received_at||performance.now()),elapsed=Math.max(0,(performance.now()-received)/1000),estimate=Math.min(total-.05,Number(state.session.credited||0)+elapsed);
    // Send the final heartbeat while playback is still active. Pausing first
    // made the request say `playing:false`, rejecting the verified minute.
    if(!state.readyPing&&estimate>=total-.35){state.readyPing=true;void sendHeartbeat();}
    updateRing({...state.session,credited:estimate});
  }
  async function sendHeartbeat() {
    if (!state.session) return;
    const playbackId=state.playbackId,token=state.session.token;
    try {
      const session=await api('listen-heartbeat', { method: 'POST', body: { token, audio_time: audio.currentTime, playing: !audio.paused && !audio.ended, visible: document.visibilityState === 'visible', buffering: state.buffering, playback_rate: audio.playbackRate } });
      if(playbackId!==state.playbackId||token!==state.session?.token)return;
      const wasReady=Boolean(state.session?.ready);
      session._received_at=performance.now();state.session=session;
      rememberRush(session.rush_left);
      updateRing(session);paintRingValue(state.tracks?.[state.index]);paintDeck();
      // Sixty verified seconds is the first of the two charge moments.
      if(session.ready||session.energy)chargeEnergy(token,session);
      // This minute also unlocked a Sound Key fragment: say so, and light the dot.
      if(session.ready&&Number(session.getcode_pending||0)>0){
        $$('[data-dot="get-code"]').forEach(el=>el.hidden=false);
        toast(t('gk_piece_ready','🔑 A Sound Key fragment is ready. Open Get Code.'));
      }
      if(session.ready){// Keep playback intent true so a successful claim resumes
        // this track; only an explicit user pause clears the intent.
        try{audio.pause();}catch(_){} setPlayIcon(false); stopHeartbeat();}
      else state.readyPing=false;
      if(session.ready&&!wasReady&&(activeModalType==='daily-task'||activeModalType==='season-task')){
        openModal(activeModalType,{back:true});
      }
    } catch (error) { if(playbackId===state.playbackId){stopHeartbeat();toast(error.message, 'error');} }
  }

  function updateRing(session) {
    const total = Number(state.data.rewards.cycle_seconds); const credited = Number(session?.credited || 0); const percent = Math.min(100, credited / total * 100);
    $('#ringProgress').style.width = `${percent}%`;
    const ring=$('#listenRing'),stateLabel=$('#ringState');
    const ready=Boolean(session?.ready);
    ring.classList.toggle('ready', ready); ring.classList.toggle('golden', Boolean(session?.golden && percent >= 75));
    ring.classList.toggle('earning', !ready && credited > 0);
    // The real disabled attribute, not just a class: it stops the click, sets
    // the cursor, and is what a screen reader actually announces.
    ring.disabled = !ready;
    if(stateLabel)stateLabel.textContent = ready
      ? t('claim','CLAIM')
      : `${Math.min(total,Math.floor(credited))} / ${total}s`;
    ring.setAttribute('aria-label',ready?'Claim listening reward':`Listening progress: ${Math.floor(credited)} of ${total} seconds`);
    ring.setAttribute('aria-disabled',ready?'false':'true');
    if (session?.ready) {
      $('#playerStatus').textContent = 'Reward ready! Tap the badge to claim and continue the music.';
      if(!state.ringCelebrated){state.ringCelebrated=true;ringCelebrate();}
    }
    else if (!audio.paused) { $('#playerStatus').textContent = state.buffering ? 'Buffering—reward progress paused.' : 'Verified listening in progress.'; }
    if(Boolean($('#hxDeck')?.classList.contains('is-ready'))!==ready)paintDeck();
  }

  function ringCelebrate(){
    const ring=$('#listenRing');if(!ring)return;ring.classList.add('celebrate');
    for(let i=0;i<10;i++){const p=document.createElement('i');p.className='ring-spark';p.style.setProperty('--sa',`${i*36}deg`);p.style.setProperty('--sd',`${.55+Math.random()*.4}s`);ring.append(p);setTimeout(()=>p.remove(),1200);}
    try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
    setTimeout(()=>ring.classList.remove('celebrate'),1200);
  }
  function openFriendTable(which,data){
    const rows=(data.friends||[]).filter(f=>which==='active'?f.active:!f.active);
    const total=rows.reduce((sum,f)=>sum+Number(f.points_earned||0),0);
    const host=document.createElement('div');
    host.className='friend-table-layer';
    host.innerHTML=`<div class="friend-table-scrim"></div>
      <section class="friend-table" role="dialog" aria-modal="true">
        <header><div><span class="eyebrow">${which==='active'?'ACTIVE':'INACTIVE'} FRIENDS</span><h3>${formatNumber(rows.length)} listener${rows.length===1?'':'s'}</h3></div>
          <button class="icon-button" data-ft-close aria-label="Close">\u00d7</button></header>
        <div class="ft-total">${icon('points')}<span><small>POINTS EARNED FROM THEM</small><b>${formatNumber(total)}</b></span></div>
        <div class="ft-scroll"><table class="ft-table"><thead><tr><th>Friend</th><th>Minutes</th><th>Points earned</th></tr></thead><tbody>
        ${rows.length?rows.map(f=>`<tr>
            <td><span class="ft-user"><span class="inv-face small">${f.avatar?`<img src="${safeText(f.avatar)}" alt="">`:safeText(String(f.name||'?').replace(/^@/,'').charAt(0).toUpperCase())}</span><b data-no-i18n>${safeText(f.name)}</b></span></td>
            <td><b>${formatNumber(f.minutes)}</b><small>/ ${formatNumber(data.friend_minutes)}</small></td>
            <td>${f.points_earned>0?`<span class="ft-earned">+${formatNumber(f.points_earned)}</span>`:f.claimable?`<button class="ft-claim" data-friend-claim="${f.id}">Claim +${formatNumber(data.friend_points)}</button>`:'<span class="ft-none">\u2014</span>'}</td>
          </tr>`).join(''):'<tr><td colspan="3" class="ft-empty">No friends in this list yet.</td></tr>'}
        </tbody></table></div>
      </section>`;
    document.body.append(host);
    requestAnimationFrame(()=>host.classList.add('open'));
    const close=()=>{host.classList.remove('open');setTimeout(()=>host.remove(),240);};
    $$('[data-friend-claim]',host).forEach(button=>button.onclick=async()=>{button.disabled=true;
      try{const r=await api('invite-status',{method:'POST',body:{operation:'claim_friend',friend_id:Number(button.dataset.friendClaim)}});
        celebrateClaim(r.points_awarded);paintBootstrap(await api('bootstrap'));close();openModal('invite');}
      catch(error){toast(error.message,'error');button.disabled=false;}});
    host.querySelector('[data-ft-close]').onclick=close;
    host.querySelector('.friend-table-scrim').onclick=close;
  }
  function celebrateClaim(points){toast(`+${formatNumber(points)} Points added!`);try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}}
  /**
   * One-time new-listener popup. It deliberately does NOT reuse the sheet: this
   * is the first thing a brand-new player sees, so it gets its own centred
   * card with a nostalgic arcade look. Shown once, ever — the server decides,
   * via welcome.claimed, so a reinstall cannot farm it.
   */
  function maybeWelcomeGift(){
    const welcome=state.data?.welcome; if(!welcome||welcome.claimed)return;
    if(document.getElementById('welcomePop'))return;
    const pop=document.createElement('div');
    pop.id='welcomePop'; pop.className='wg-layer'; pop.setAttribute('role','dialog'); pop.setAttribute('aria-modal','true');
    pop.innerHTML=`<div class="wg-scrim"></div>
      <section class="wg-card">
        <div class="wg-rays" aria-hidden="true"></div>
        <div class="wg-confetti" aria-hidden="true">${Array.from({length:14},(_, i)=>`<i style="--i:${i}"></i>`).join('')}</div>
        <span class="wg-ribbon">WELCOME</span>
        <div class="wg-coin" aria-hidden="true"><span class="wg-coin-face">\u2605</span></div>
        <b class="wg-amount">+${formatNumber(welcome.points)}</b>
        <small class="wg-unit">POINTS</small>
        <p class="wg-copy">A starter gift for joining Hearnify. Yours to keep \u2014 claim it once.</p>
        <button class="wg-claim" id="wgClaim" type="button">CLAIM GIFT</button>
      </section>`;
    document.body.appendChild(pop);
    document.body.style.overflow='hidden';
    requestAnimationFrame(()=>pop.classList.add('open'));
    const shut=()=>{pop.classList.remove('open');document.body.style.overflow='';setTimeout(()=>pop.remove(),260);};
    pop.querySelector('#wgClaim').onclick=async event=>{
      const button=event.currentTarget; button.disabled=true; button.textContent='CLAIMING\u2026';
      try{
        const r=await api('invite-status',{method:'POST',body:{operation:'claim_welcome'}});
        pop.querySelector('.wg-card').classList.add('claimed');
        celebrateClaim(r.points_awarded);
        paintBootstrap(await api('bootstrap'));
        setTimeout(shut,420);
      }catch(error){
        toast(error.message,'error'); button.disabled=false; button.textContent='CLAIM GIFT';
      }
    };
  }
  function floatRewardToast(points){toast(`+${formatNumber(points)} Points added to your balance!`);try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}}
  function floatReward(text){
    const ring=$('#listenRing');if(!ring)return;const chip=document.createElement('span');chip.className='reward-float';chip.innerHTML=`${icon('points')}${safeText(text)}`;ring.append(chip);setTimeout(()=>chip.remove(),1500);
  }
  function resetRing() { $('#ringProgress').style.width = '0%'; $('#listenRing').className = 'listen-square idle'; $('#hxDeck')?.classList.remove('is-ready'); const hc=$('#hxClaim'); if(hc)hc.hidden=true;
    const rr=$('#listenRing'); if(rr){ rr.disabled = true; rr.setAttribute('aria-disabled','true'); }
    $('#ringState').textContent = t('press_play','PRESS PLAY'); $('#ringHint').textContent = 'PROGRESS'; $('#playerStatus').textContent = 'Press play. Every valid minute earns Points.'; }
  async function claimReward() {
    if (!state.session?.ready || state.claiming) return;
    state.claiming=true;
    // The minute being claimed. If the next song started while its ad was on
    // screen, that NEW session must survive this claim finishing.
    const claimed=state.session;
    try {
      const result = await window.HearnifyAds.earn('claim', { token:claimed.token, placement:'listen_claim' });
      if(result?.ads_exhausted||result?.ads_cooldown)throw new Error(result.msg||t('no_ads','No reward ads available right now.'));
      // The other charge moment. Same track-play, so chargeEnergy() refuses to
      // move the number twice.
      chargeEnergy(claimed.token,result);
      if(state.session===claimed){ stopHeartbeat(); state.session = null; state.readyPing=false; state.ringCelebrated=false; resetRing(); }
      floatReward(`+${formatNumber(result.points_awarded)}`);
      toast(`${result.encore ? `Encore ${result.multiplier}×! ` : ''}${result.golden ? 'Golden Minute! ' : ''}${result.boosted ? t('boosted_song','Boosted song! ') : ''}+${result.points_awarded} Points added.`);
      const data = await api('bootstrap'); paintBootstrap(data);
      if (state.wantsPlayback) void playCurrent();
    } catch (error) { toast(error.message, 'error'); }
    finally{state.claiming=false;}
  }

  function navigate(view, options={}) {
    if(view==='profile')return openModal('profile');
    const previous=state.currentView||'home';
    if(view!==previous&&!options.back)viewTrail.push(previous);
    state.currentView = view; $$('.view').forEach(el => el.classList.toggle('active', el.dataset.view === view));
    const back=$('#viewBack');if(back){const destination=viewTrail[viewTrail.length-1]||'home';back.hidden=view==='home';back.innerHTML=`<span aria-hidden="true">←</span> ${destination==='home'?'Home':destination.charAt(0).toUpperCase()+destination.slice(1)}`;}
    /* The player page keeps the player's own layout rules (they were written
       for the home screen, where the player lived until 2026-10-03), so it is
       not a 'subview'; it is a full-screen page above home all the same. */
    document.body.classList.toggle('subview',view!=='home'&&view!=='player');document.body.classList.toggle('on-player',view==='player');
    window.scrollTo({ top: 0, behavior: 'smooth' }); if (view === 'rank') loadRanking(); if (view === 'library') loadLibrary(); if(view==='discover')loadPublicPlaylists();
    try { tg?.HapticFeedback?.selectionChanged(); } catch (_) {}
  }
  function navigateBack(){const previous=viewTrail.pop();navigate(previous||'home',{back:true});}

  /* ==================================================================
   * RANKINGS — since 2026-10-03 Pulse only, weekly: SOLO (open to all)
   * and FRIENDS (friends invited this week). pulse.js draws the screen
   * (HearnifyPulse.paintRanking); these are the shared pieces it uses,
   * plus the result pop-up a closed week shows once.
   * The server ranks, settles and pays; the client only draws.
   * ================================================================== */
  const RANK_ICON={points:'points',cash:'cash',tickets:'ticket',streak:'streak'};
  /* The biggest first-place prize, floating over the Rank pad: cash first
     (it is what makes people tap), points when no place pays cash. */
  function paintRankFloat(top){
    const btn=document.querySelector('.hx-pads [data-view-target="rank"]');if(!btn)return;
    let chip=btn.querySelector('.rank-float');
    const cash=Number(top?.cash||0),pts=Number(top?.points||0);
    if(!(cash>0||pts>0)){if(chip)chip.hidden=true;return;}
    if(!chip){chip=document.createElement('em');chip.className='rank-float';chip.setAttribute('aria-hidden','true');btn.appendChild(chip);}
    chip.hidden=false;
    chip.title='Top weekly Pulse prize';
    /* The live #1 prize (owner, 2026-11-26): place prize + its share of the ad pool, so it grows as ads are watched.
       It counts up from what the listener last saw. */
    const kind=cash>0?'cash':'points',v=cash>0?cash:pts;
    /* Its golden ring (<rank-halo>) is a real element the compositor animates; it survives each redraw. */
    if(!chip.__halo){chip.__halo=document.createElement('rank-halo');chip.__halo.setAttribute('aria-hidden','true');}
    const draw=(n)=>{chip.innerHTML=kind==='cash'?`${icon('cash')}<b>${rewardAmount('cash',n)}</b>`:`${icon('points')}<b>${waizCompact(Math.round(n))}</b>`;chip.prepend(chip.__halo);};
    let last=null;
    try{last=JSON.parse(localStorage.getItem('hf_top_prize')||'null');}catch(_){}
    try{localStorage.setItem('hf_top_prize',JSON.stringify({k:kind,v}));}catch(_){}
    const from=last&&last.k===kind&&Number(last.v)>0&&Number(last.v)<v?Number(last.v):v;
    let still=false;try{still=window.matchMedia('(prefers-reduced-motion: reduce)').matches;}catch(_){}
    if(from>=v||still){draw(v);return;}
    chip.classList.remove('is-up');void chip.offsetWidth;chip.classList.add('is-up');
    const t0=performance.now(),dur=1300;
    const step=(t)=>{const k=Math.min(1,(t-t0)/dur),e=1-Math.pow(1-k,3);draw(from+(v-from)*e);if(k<1)requestAnimationFrame(step);};
    requestAnimationFrame(step);
  }
  function rankAvatar(row,className='rank-avatar'){const initial=safeText(String(row?.name||'?').replace(/^@/,'').charAt(0).toUpperCase()||'?');return `<span class="${className}">${row?.avatar?`<img src="${safeText(row.avatar)}" alt="" loading="lazy" referrerpolicy="no-referrer">`:initial}</span>`;}
  // A place can pay points (or its own type) AND Hearn Cash: two chips.
  function rankPrize(prize,cls='hr-prize'){
    if(!prize)return '';
    const bonus=Math.max(0,Number(prize.bonus)||0),amount=Number(prize.amount||0)+(prize.type==='points'?bonus:0);
    const main=amount>0?`<span class="${cls}">${icon(RANK_ICON[prize.type]||'points')}<b>${rewardAmount(prize.type,amount)}</b>${prize.type==='streak'?'<small>days</small>':''}</span>`:'';
    const cash=Number(prize.cash)>0?`<span class="${cls} cash">${icon('cash')}<b>${rewardAmount('cash',prize.cash)}</b></span>`:'';
    const points=bonus>0&&prize.type!=='points'?`<span class="${cls}">${icon('points')}<b>${rewardAmount('points',bonus)}</b></span>`:'';
    return main+cash+points;
  }
  function rankOrdinal(n){n=Number(n);const s=['th','st','nd','rd'],v=n%100;return n+(s[(v-20)%10]||s[v]||s[0]);}
  function rankSkeleton(){return '<div class="hr-skel" aria-hidden="true"><i class="h"></i><i></i><i></i><i></i></div>';}
  function loadRanking(force=false){
    const host=$('#rankHost');if(!host)return;
    if(window.HearnifyPulse?.paintRanking)return window.HearnifyPulse.paintRanking(host,{force});
    host.innerHTML=rankSkeleton();
  }

  /* One ticking clock for whichever board is on screen. When it runs out the
     board reloads, which is also what settles and pays the closed week. */
  function startRankClock(){
    clearInterval(window.hfRankClock);
    const pad=v=>String(v).padStart(2,'0');
    const tick=()=>{$$('[data-rank-clock]').forEach(node=>{
      const end=new Date(node.dataset.rankClock).getTime();if(!Number.isFinite(end))return;
      const left=Math.max(0,end-Date.now()),d=Math.floor(left/86400000),h=Math.floor(left/3600000)%24,m=Math.floor(left/60000)%60,s=Math.floor(left/1000)%60;
      node.innerHTML=left>0
        ?`${d>0?`<span>${d}<small>d</small></span>`:''}<span>${pad(h)}<small>h</small></span><span>${pad(m)}<small>m</small></span>${d>0?'':`<span>${pad(s)}<small>s</small></span>`}`
        :'<span class="closing">Closing…</span>';
      if(left<=0&&!node.dataset.closed){node.dataset.closed='1';setTimeout(()=>loadRanking(true),5000);}
    });};
    tick();window.hfRankClock=setInterval(tick,1000);
  }

  function rankChampions(list,label='LAST WEEK'){
    if(!list?.length)return '';
    return `<section class="rk-block rk-champs"><header class="rk-block-head"><span>${safeText(label)}</span><h3>Champions</h3></header>
      <div class="rk-champ-row">${list.map(c=>`<article class="c${Number(c.rank)}">${rankAvatar(c,'rk-champ-ava')}<i>${Number(c.rank)}</i><b data-no-i18n>${safeText(c.name)}</b><small>${formatNumber(c.score??c.minutes??0)}</small><span class="rk-champ-prize">${rankPrize(c.prize,'hr-prize sm')}</span></article>`).join('')}</div></section>`;
  }

  /* A closed period's result, celebrated once. Paid prizes are already in the
     balance; a missed requirement says exactly what was missing. */
  function showRankPrizes(prizes){
    window.WaizRankResults?.enqueue('hearnify', (prizes || []).map(r => ({
      ...r,
      boardLabel: ({weekly:'Weekly Listening Chart',monthly:'Invite League',roomw:'Weekly Rooms',roomm:'Monthly Rooms',pulsew:'Weekly Solo Ranking',pulsef:'Weekly Invite Ranking',pulsem:'Pulse Monthly'})[r.board] || 'Ranking',
      hasReward: r.status !== 'unmet' && (Number(r.reward_amount) > 0 || Number(r.cash_amount) > 0 || Number(r.bonus_points) > 0),
      rewardHtml: rankPrize({type:r.reward_type,amount:r.reward_amount,cash:r.cash_amount,bonus:r.bonus_points},'hr-prize xl')
    })), id => api('ranking',{method:'POST',body:{operation:'seen_prize',ids:[id]}}),
      () => api('bootstrap').then(paintBootstrap).catch(()=>{}));
  }

  /*
 * The daily check-in card moved to the STREAK sheet, where it belongs: it is
 * the thing that advances the streak, so it should live next to the streak it
 * advances. All that is left here is the dock badge counting claimable tasks.
 */
function paintDailyLogin(tasks){const dockOnly=!$('#dailyLoginCard');
  if(dockOnly){const b=$('#dailyDockBadge');if(b){const n=tasks.filter(i=>i.claimable).length;b.hidden=n<1;b.textContent=String(n);}return;}
  const task=tasks.find(item=>item.metric==='logins'||String(item.title).toLowerCase().includes('login')),card=$('#dailyLoginCard'),button=$('#dailyLoginClaim');if(!task){card.classList.add('claimed');$('#dailyLoginTitle').textContent='Daily login recorded';$('#dailyLoginProgress').textContent='Come back tomorrow to continue your streak.';button.textContent='Done';button.disabled=true;button.removeAttribute('data-task-claim');return;}const dockBadge=$('#dailyDockBadge');if(dockBadge){const readyCount=tasks.filter(item=>item.claimable).length;dockBadge.hidden=readyCount<1;dockBadge.textContent=String(readyCount);}card.classList.toggle('claimed',task.claimed);$('#dailyLoginTitle').textContent=task.claimed?'Today’s reward claimed':task.claimable?'Your login reward is ready':task.title;$('#dailyLoginProgress').textContent=`${formatNumber(task.progress)} / ${formatNumber(task.target)} · ${formatNumber(task.reward.amount)} ${task.reward.type}`;button.textContent=task.claimed?'Claimed':task.claimable?'Claim':'Locked';button.disabled=!task.claimable;if(task.claimable)button.dataset.taskClaim=task.id;else button.removeAttribute('data-task-claim');}
  async function claimTask(button){const weekly=!!button.closest('.wt-card');button.disabled=true;try{const result=await window.HearnifyAds.earn('tasks',{task_id:Number(button.dataset.taskClaim),placement:'weekly_task'});if(result?.ads_exhausted||result?.ads_cooldown){toast(result.msg||t('no_ads','No reward ads available right now.'),'error');button.disabled=false;return;}toast(result?.progress_only?'Task complete. Finish every core card for the weekly reward.':`Reward claimed: ${rewardAmount(result.reward_type,result.reward_amount)}`);paintBootstrap(await api('bootstrap'));if(weekly)openModal('season-task',{back:true});}catch(error){toast(error.message,'error');button.disabled=false;}}

  function isFavorite(track) { const key=trackKey(track); return state.library.favorites.some(item=>trackKey(item)===key); }
  function isAlbumSaved(album) { const key=collectionKey(album); return state.library.albums.some(item=>collectionKey(item)===key); }
  function paintFavoriteButton() { const track=state.tracks[state.index], saved=isFavorite(track), button=$('#favoriteButton'); button.classList.toggle('active',saved); button.innerHTML=`<span aria-hidden="true">${saved?'♥':'♡'}</span> ${saved?'Favorited':'Favorite'}`; }

  async function loadLibrary() {
    try { state.library=await api('library'); renderLibrary(); paintFavoriteButton(); }
    catch(error){toast(error.message,'error');}
  }

  /**
   * Every library write goes through here, which makes it the one place the
   * ad gate has to be handled.
   *
   * The server decides which operations need an ad (adding a song to a playlist
   * or album; never removing, renaming or reordering). When it asks, we play the
   * ad and retry the SAME request with the token. When it says we are still
   * inside the cooldown, we say how long is left rather than failing silently.
   */
  async function libraryMutation(body, successMessage='') {
    try {
      let result = await window.HearnifyAds.earn('library', Object.assign({},body,{placement:'library_add'}));
      if (result?.ads_exhausted || result?.ads_cooldown) {
        toast(result.msg||t('no_ads','No reward ads available right now.'),'error');
        return null;
      }


      state.library = result.library; renderLibrary(); paintFavoriteButton();
      if (successMessage) toast(successMessage);
      return result;
    }
    catch(error){ toast(error.message,'error'); return null; }
  }

  async function toggleFavorite(track=state.tracks[state.index]) {
    if(!track)return; const wasSaved=isFavorite(track); await libraryMutation({operation:'toggle_favorite',track},wasSaved?'Removed from favorites.':'Added to favorites.'); renderTracks(state.tracks);
  }

  async function toggleAlbum(album) {
    const wasSaved=isAlbumSaved(album); await libraryMutation({operation:'toggle_album',album},wasSaved?'Album removed from library.':'Album saved to your library.');
    const albums=state.collections.filter(item=>item.is_album),playlists=state.collections.filter(item=>!item.is_album);renderCollections(albums,playlists);
  }

  // Reordering a playlist affects only the signed-in listener's own copy.
  async function savePlaylistOrder(playlistId,tracks){
    try{ await api('library',{method:'POST',body:{operation:'reorder_playlist',playlist_id:playlistId,order:tracks.map(trackKey)}}); }
    catch(error){ toast(error.message,'error'); }
  }
  function playTrackList(tracks,index=0,source='Your library',playlistId=0) { if(!tracks.length)return; state.tracks=[...tracks]; state.queuePlaylistId=Number(playlistId)||0; renderTracks(state.tracks); setQueueSource(source); selectTrack(Math.max(0,index),true); navigate('player'); }

  async function openCollection(id) {
    try { const data=await api('collection',{query:`?id=${encodeURIComponent(id)}`}); if(!data.tracks?.length)return toast('This collection has no playable tracks.'); state.tracks=data.tracks;renderTracks(state.tracks);setQueueSource(data.collection?.title||'Collection');selectTrack(0,true);navigate('player');toast(`Playing ${data.collection?.title || 'collection'}.`); }
    catch(error){toast(error.message,'error');}
  }

  function renderLibrary() {
    $$('[data-library-tab]').forEach(button=>button.classList.toggle('active',button.dataset.libraryTab===state.libraryTab));
    const content=$('#libraryContent');
    if(state.libraryTab==='favorites'){
      const items=state.library.favorites;
      content.innerHTML=items.length?`<div class="library-summary"><strong>${items.length} favorite${items.length===1?'':'s'}</strong><button data-play-favorites>Play all</button></div><div class="library-list">${items.map((track,i)=>`<article class="library-track">${artwork(track.artwork_url)}<button data-library-track="${i}"><span><b data-no-i18n>${safeText(track.title)}</b><small data-no-i18n>${safeText(track.artist)}</small></span>${icon('play')}</button><button data-remove-favorite="${i}" class="library-more" aria-label="Remove favorite">♥</button></article>`).join('')}</div>`:emptyLibrary('♡','No favorites yet','Tap Favorite on any track to keep it here.');
      $$('[data-library-track]',content).forEach(button=>button.onclick=()=>playTrackList(items,Number(button.dataset.libraryTrack),'Favorites')); $('[data-play-favorites]',content)?.addEventListener('click',()=>playTrackList(items,0,'Favorites')); $$('[data-remove-favorite]',content).forEach(button=>button.onclick=()=>toggleFavorite(items[Number(button.dataset.removeFavorite)]));
    }else if(state.libraryTab==='albums'){
      const items=state.library.albums;
      content.innerHTML=items.length?`<div class="saved-album-grid">${items.map((album,i)=>`<article class="saved-album">${artwork(album.artwork_url,'saved-album-art')}<button data-open-album="${i}"><b>${safeText(album.title)}</b><small>${safeText(album.artist)} · ${album.track_count} tracks</small></button><button class="album-remove" data-remove-album="${i}" aria-label="Remove album">×</button></article>`).join('')}</div>`:emptyLibrary('▣','No saved albums','Search for an album and tap + to save it.');
      $$('[data-open-album]',content).forEach(button=>button.onclick=()=>openCollection(items[Number(button.dataset.openAlbum)].collection_id));$$('[data-remove-album]',content).forEach(button=>button.onclick=()=>toggleAlbum(items[Number(button.dataset.removeAlbum)]));
    }else{
      const items=state.library.playlists;
      content.innerHTML=items.length?`<div class="playlist-stack">${items.map((playlist,i)=>`<article class="playlist-tile"><button class="playlist-cover" data-open-playlist="${i}">${(()=>{const art=(playlist.tracks||[]).map(t=>t&&t.artwork_url).filter(Boolean)[0];return art?`<img src="${safeText(art)}" alt="" loading="lazy" onerror="this.remove()">`:`<span>${playlist.tracks.length?'♫':'＋'}</span>`;})()}</button><button class="playlist-info" data-open-playlist="${i}"><b>${safeText(playlist.name)}</b><small>${playlist.tracks.length} track${playlist.tracks.length===1?'':'s'}</small></button><span class="pl-tools"><button class="pl-tool ${Number(playlist.is_public)?'on':''}" data-pl-share="${i}" aria-label="Share playlist">${Number(playlist.is_public)?'\ud83c\udf10':'\ud83d\udd12'}</button><button class="pl-tool" data-pl-rename="${i}" aria-label="Rename playlist">\u270e</button><button class="pl-tool" data-delete-playlist="${i}" aria-label="Delete playlist">\u00d7</button></span></article>`).join('')}</div>`:emptyLibrary('＋','Create your first playlist','Build a mix from any track you discover.');
      $$('[data-open-playlist]',content).forEach(button=>button.onclick=()=>{const p=items[Number(button.dataset.openPlaylist)];p.tracks.length?playTrackList(p.tracks,0,`Playlist \u201c${p.name}\u201d`,p.id):toast('Add a track to this playlist first.');});$$('[data-delete-playlist]',content).forEach(button=>button.onclick=()=>confirmDeletePlaylist(items[Number(button.dataset.deletePlaylist)]));
      $$('[data-pl-rename]',content).forEach(button=>button.onclick=async()=>{
        const pl=items[Number(button.dataset.plRename)],name=prompt('Rename playlist',pl.name);
        if(!name||!name.trim()||name.trim()===pl.name)return;
        await libraryMutation({operation:'rename_playlist',playlist_id:pl.id,name:name.trim()},'Playlist renamed.');});
      $$('[data-pl-share]',content).forEach(button=>button.onclick=async()=>{
        const pl=items[Number(button.dataset.plShare)],makePublic=!Number(pl.is_public);
        await libraryMutation({operation:'set_playlist_visibility',playlist_id:pl.id,public:makePublic?1:0},
          makePublic?'Playlist is public \u2014 other listeners can save it.':'Playlist is private again.');});
    }
  }

  function emptyLibrary(symbol,title,copy){return `<div class="empty-library"><span>${symbol}</span><h2>${title}</h2><p>${copy}</p></div>`;}

  function createPlaylist() {
    openModal('create-playlist');
  }

  function confirmDeletePlaylist(playlist) {
    const title=$('#sheetTitle'),body=$('#sheetBody');$('#sheetEyebrow').textContent='YOUR LIBRARY';title.textContent='Delete playlist?';body.innerHTML=`<p>“${safeText(playlist.name)}” will be removed. Your saved tracks and albums will not be affected.</p><button class="primary-button danger" id="confirmPlaylistDelete">Delete playlist</button>`;$('#confirmPlaylistDelete').onclick=async()=>{await libraryMutation({operation:'delete_playlist',playlist_id:playlist.id},'Playlist deleted.');closeModal();};bindSheetDrag();$('#modalLayer').classList.remove('closing','closing-drag');$('#modalLayer').classList.add('open');$('#modalLayer').setAttribute('aria-hidden','false');document.body.classList.add('sheet-open');document.body.style.overflow='hidden';
  }

  let energySheetTimer=null, boostSheetTimer=null;
  function openModal(type, options={}) {
    clearInterval(energySheetTimer);
    clearInterval(boostSheetTimer);
    // Every sheet swap leaves the queue and the key: their tickers belong to
    // one panel, and a timer that outlives its DOM repaints nothing forever.
    gkStop();
    const layer=$('#modalLayer'),wasOpen=layer?.classList.contains('open');
    // Re-opening while the previous sheet is still sliding out: kill the exit
    // so the layer is not torn down under the panel we are about to show.
    if(layer&&layer.classList.contains('closing')){
      clearTimeout(modalExitTimer);modalExitTimer=null;
      layer.classList.remove('closing','closing-drag');
      const s=layer.querySelector('.sheet');if(s){s.style.transition='';s.style.transform='';}
    }
    bindSheetStagger();
    if(wasOpen&&activeModalType&&type!==activeModalType&&!options.back)modalTrail.push(activeModalType);
    activeModalType=type;
    // Opening a modal from inside another one is a step forward in a trail, so
    // the header offers Back and hides the cross: closing outright from a nested
    // panel used to strand the player away from where they started.
    const nested=modalTrail.length>0;
    const back=$('#sheetBack');if(back)back.hidden=!nested;
    // Going a level deeper deepens the backdrop and stacks a card behind the
    // sheet, so a nested panel reads as sitting ON the previous one instead of
    // silently replacing it and taking the blurred background with it.
    if(layer){layer.classList.toggle('is-nested',nested);layer.style.removeProperty('--scrim');}
    $$('#modalLayer [data-close-modal]').forEach(x=>{x.hidden=nested;});
    // The blur behind a sheet is produced by the app shell, not by the scrim:
    // backdrop-filter paints nothing on GPU-blocked WebViews, which is why the
    // frost was missing on a real phone while it measured fine in a desktop
    // browser. These two classes drive filter:blur() on .app-shell instead.
    document.body.classList.add('sheet-open');
    document.body.classList.toggle('sheet-deep',nested);
    // The sheet only re-enters when the layer was closed. Swapping panels inside
    // an already-open sheet gets its own slide so the step is still visible, and
    // it now has a direction: deeper pushes in from the right, Back pops in from
    // the left, which is what makes the back button read as going back.
    if(wasOpen){
      const dir=options.back?'swap-back':'swap-fwd';
      ['#sheetBody','#modalLayer .sheet>header'].forEach(sel=>{
        const el=$(sel);if(!el)return;
        el.classList.remove('sheet-swap','swap-fwd','swap-back');void el.offsetWidth;el.classList.add(dir);
      });
    }
    // Opening the thing IS the acknowledgement of it.
    if(DOT_KEYS.includes(type))clearDot(type);
    const title = $('#sheetTitle'), eyebrow = $('#sheetEyebrow'), body = $('#sheetBody'); eyebrow.textContent = 'HEARNIFY';
    const b = state.data?.balances || { points: 0, cash: { symbol: '₱' } };
    // Hearn Cash v2 (assets/js/hc2.js, 2026-11-19): only its own panels keep its marker on the sheet body.
    const hcOwns = Boolean(window.HearnRun && window.HearnRun.handles(type));
    if (!hcOwns) delete body.dataset.hc2;
    if (hcOwns) {
      window.HearnRun.render(type, { title, eyebrow, body });
    } else if (window.HearnifyPulse && window.HearnifyPulse.handles(type)) {
      // Pulse lobby (assets/js/pulse.js) — the game itself is its own stage.
      window.HearnifyPulse.render(type, { title, eyebrow, body });
    } else if (type === 'more') {
      // Resonance Hall (2026-11-11): the home keeps Listen, Pulse, the two task
      // rows and four dock buttons; every other screen is one tap away here.
      // Each opens nested, so the sheet's Back returns to this list.
      title.textContent = t('more', 'More'); eyebrow.textContent = 'HEARNIFY';
      const lit = key => Boolean(document.querySelector(`#app [data-dot="${key}"]:not([hidden])`));
      const glyph = d => `<svg class="ui-icon rh-more-glyph" viewBox="0 0 24 24" aria-hidden="true">${d}</svg>`;
      const tile = (attr, art, label, dot) => `<button type="button" class="rh-more-item" ${attr}>${art}<span>${label}</span>${dot ? `<i class="dot" data-dot="${dot}"${lit(dot) ? '' : ' hidden'}></i>` : ''}</button>`;
      body.innerHTML = `<section class="rh-more"><h3>Rewards</h3><div class="rh-more-grid">
        ${tile('data-more-open="daily-task"', icon('daily'), 'Daily mission', 'daily-task')}
        ${tile('data-more-open="season-task"', icon('weekly'), t('season_task', 'Weekly Task'), 'season-task')}
        ${tile('data-more-open="drop"', icon('drop'), 'Drop', 'drop')}
        ${tile('data-more-open="streak"', icon('streak'), t('streak', 'Streak'), 'streak')}
        ${tile('data-more-open="bonus"', icon('golden'), 'Bonus')}
        ${tile('data-more-open="tricks"', glyph('<path d="M12 3a6 6 0 0 0-3.5 10.9V16h7v-2.1A6 6 0 0 0 12 3zM9.5 19h5M10.5 21.5h3"/>'), t('tricks_short', 'Tricks'), 'tricks')}
        ${tile('data-more-open="tour"', glyph('<path d="M5 20V5l7 3 7-3v15l-7-3zM12 8v12"/>'), 'Listening Tour')}
        ${tile('data-waiz-social-open', '<img class="ui-icon" src="../images/logo.png" alt="">', 'Social &amp; apps')}
      </div><h3>Wallet &amp; account</h3><div class="rh-more-grid">
        ${tile('data-more-open="wallet"', icon('wallet'), t('cash_out', 'Cash out'))}
        ${tile('data-more-open="hearn-cash"', icon('hearncash'), t('hearn_cash', 'Hearn Cash'), 'hearn-cash')}
        ${tile('data-more-open="earnings"', icon('history'), 'History')}
        ${tile('data-more-open="mail"', glyph('<rect x="3" y="5.5" width="18" height="13" rx="2.5"/><path d="m4 7.5 8 6 8-6"/>'), 'Mail', 'mail')}
        ${tile('data-more-open="profile"', icon('profile'), 'Profile', 'profile')}
        ${tile('data-more-open="settings"', icon('settings'), t('settings', 'Settings'))}
        ${tile('data-more-open="feedback"', icon('info'), 'Support')}
      </div><h3>Music</h3><div class="rh-more-grid">
        ${tile('data-more-view="discover"', icon('discover'), t('discover', 'Discover'))}
        ${tile('data-more-view="library"', icon('playlist'), t('library', 'Library'))}
      </div></section>`;
      $$('[data-more-open]', body).forEach(button => button.onclick = () => openModal(button.dataset.moreOpen));
      $$('[data-more-view]', body).forEach(button => button.onclick = () => { closeModal(); navigate(button.dataset.moreView); });
    } else if (type === 'redeem' || type === 'wallet') {
      // HEARN COIN cash-out. One rate, one minimum, nothing to choose — so the
      // screen is icons and numbers rather than paragraphs.
      // The Points chip opens this sheet: the same title shape as the Hearn Cash wallet (2026-11-13).
      title.textContent = t('points','Points'); eyebrow.textContent = t('your_wallet','YOUR WALLET');
      body.innerHTML = `<div class="empty-library"><span>◌</span><h2>${t('loading','Loading…')}</h2></div>`;
      api('redeem').then(q => {
        const ready = !!q.can_withdraw;
        const pct = Math.max(0, Math.min(100, Number(q.percent || 0)));
        const pointHold = q.point_hold || {};
        const heldPoints = Math.max(0, Number(pointHold.held_points || 0));
        /* Points wallet (redesigned 2026-11-13): the balance and what it is worth, one goal (the cash-out minimum) with
           its progress, the ways to earn more, and the records — every number from the redeem quote. */
        const way = (to, ico, label, sub) => `<button type="button" class="ptw-way" data-ptw-go="${to}"><span class="ptw-way-ic">${icon(ico)}</span><b>${label}</b><small>${sub}</small></button>`;
        body.innerHTML = `
          <section class="ptw-hero${ready ? ' is-ready' : ''}">
            <span class="ptw-coin">${icon('points')}</span>
            <div class="ptw-bal"><small>Your points</small><b>${formatNumber(q.balance)}</b>
              <span class="ptw-worth">Worth ${safeText(q.amount_label || '')}</span>
              ${heldPoints > 0 ? `<span class="ptw-held-row"><small>On hold</small><b>${formatNumber(heldPoints)}</b></span>` : ''}</div>
            <span class="ptw-rate"><b>${formatNumber(q.rate)}</b><small>points</small><i>=</i><b data-no-i18n>${safeText(q.symbol || '')}1</b></span>
          </section>

          ${heldPoints > 0 ? `<section class="ptw-hold-cards" aria-label="Release held points">
            <article class="ptw-hold-card">
              <b class="ptw-hold-t">Daily mission</b>
              <span class="ptw-hold-r">+${formatNumber(Number(pointHold.release_mission ?? pointHold.release_amount ?? 0))}<img class="ptw-ico" src="images/icons/points.webp" alt="points"></span>
              <small>${pointHold.mission_done ? 'Released today' : 'Once daily'}</small>
              <button type="button" data-ptw-go="daily-task" ${pointHold.mission_done ? 'disabled' : ''}>${pointHold.mission_done ? 'Done' : 'Open'}</button>
            </article>
            <article class="ptw-hold-card ptw-hold-ads">
              <b class="ptw-hold-t">Ads</b>
              <span class="ptw-hold-r">+${formatNumber(Number(pointHold.release_ad ?? pointHold.release_amount ?? 0))}<img class="ptw-ico" src="images/icons/points.webp" alt="points"><em>each</em></span>
              <small>${Number(pointHold.total_today || 0)}/${Number(pointHold.total_limit || 5)} today</small>
              <button class="ptw-hold-ad" type="button" data-point-hold-ad>Watch ad · ${Number(pointHold.ads_today || 0)}/${Number(pointHold.ads_limit || 3)}</button>
              <div class="ptw-hold-task" data-hf-adsgram-task="task-59764" data-hf-adsgram-scope="conversion_hold">
                <img class="hf-adsgram-logo" src="../images/adsgram.svg" alt="AdsGram">
                <span data-hf-adsgram-count>Task · ${Number(pointHold.tasks_today || 0)}/${Number(pointHold.tasks_limit || 3)}</span>
                <button type="button" data-hf-adsgram-start>Open Task</button>
                <div data-hf-adsgram-slot></div>
                <small data-hf-adsgram-status role="status" aria-live="polite"></small>
              </div>
            </article>
          </section>` : ''}

          <section class="ptw-goal${ready ? ' is-ready' : ''}">
            <div class="ptw-goal-h">${icon(ready ? 'check' : 'redeem')}<b>${ready ? 'Ready to cash out' : `Cash out from ${safeText(q.minimum_label || '')}`}</b><strong>${pct}%</strong></div>
            <span class="ptw-bar"><i style="width:${pct}%"></i></span>
            ${ready
              ? `<small class="ptw-goal-f"><span>Up to ${safeText(q.maximum_label || '')} per cash out.</span>${Number(q.withdraw_points)<Number(q.balance)?` <span>The rest stays in your balance.</span>`:''}</small>
                 <button class="rd-submit ptw-cta" id="hkSubmit">${icon('redeem')}<span>Cash out</span> <b data-no-i18n>${safeText(q.amount_label || '')}</b></button>`
              : `<small class="ptw-goal-f">${formatNumber(q.short_by)} more points to go</small>`}
          </section>

          <h3 class="ptw-h">Earn more points</h3>
          <div class="ptw-ways">
            ${way('home', 'record', 'Listen', 'Songs pay points')}
            ${way('daily-task', 'daily', 'Daily mission', 'Every day')}
            ${way('pulse', 'pulse', 'Pulse', 'Play rounds')}
            ${way('get-code', 'get-code', 'Get Code', 'Sound Keys')}
          </div>

          <div class="ptw-links">
            <button type="button" class="ptw-link" data-ptw-go="earnings">${icon('history')}<span>Earnings record</span>${icon('chevron')}</button>
            <button type="button" class="ptw-link" data-ptw-go="withdrawals">${icon('wallet')}<span>Withdrawal history</span>${icon('chevron')}</button>
            <button type="button" class="ptw-link ptw-proof" data-cashouts data-waiz-payouts><img src="images/icons/cashouts.webp" alt="" width="22" height="22"><span><b data-no-i18n>PAYOUTS</b><small>Proof of payouts</small></span>${icon('chevron')}</button>
          </div>

          <details class="hc-rules pw-rules">
            <summary>${icon('lock')}<span>${t('withdrawal_rules','Withdrawal rules')}</span></summary>
            <ol>${(q.rules || []).map(r => `<li>${safeText(r)}</li>`).join('')}</ol>
          </details>`;
        $$('[data-ptw-go]', body).forEach(b => b.onclick = () => { const to = b.dataset.ptwGo; if (to === 'home') closeModal(); else openModal(to); });
        $$('[data-cashouts]', body).forEach(b => b.onclick = openCashouts);   // PAYOUTS (2026-11-26): proof of payouts
        const holdAd=body.querySelector('[data-point-hold-ad]');
        if(holdAd){
          let wait=Math.max(0,Number(pointHold.ad_cooldown_seconds||0));
          const quota=heldPoints>0&&Number(pointHold.ads_today||0)<Number(pointHold.ads_limit||3)&&Number(pointHold.total_today||0)<Number(pointHold.total_limit||5);
          const paintHoldAd=()=>{
            if(!holdAd.isConnected)return;
            holdAd.disabled=wait>0||!quota;
            holdAd.textContent=wait>0?'Next ad in '+Math.floor(wait/60)+':'+String(wait%60).padStart(2,'0'):'Watch ad · '+Number(pointHold.ads_today||0)+'/'+Number(pointHold.ads_limit||3);
          };
          paintHoldAd();
          if(wait>0){const timer=setInterval(()=>{if(!holdAd.isConnected){clearInterval(timer);return;}wait=Math.max(0,wait-1);paintHoldAd();if(wait===0)clearInterval(timer);},1000);}
          holdAd.addEventListener('click', async event => {
          const button=event.currentTarget;if(button.disabled||!window.HearnifyAds?.earn)return;
          button.disabled=true;button.textContent='Preparing ad…';
          try{
            const result=await window.HearnifyAds.earn('point-hold',{operation:'ad',placement:'point_hold_ad',reward_label:'Release held points'});
            if(!result?.ok||!(Number(result.released||0)>0))throw new Error(result?.msg||'The held points could not be released.');
            toast('+'+formatNumber(result.released)+' points released from hold.');
            document.dispatchEvent(new CustomEvent('waiz:points-hold-change'));
          }catch(error){toast(error.message||'The rewarded ad could not be completed.','error');button.disabled=false;button.textContent='Watch ad';}
          });
        }

        if (!ready) return;
        $('#hkSubmit').onclick = () => openWalletSheet({
          title: t('cash_out','Cash out'), amountLabel: q.amount_label || '', methods: q.methods || [],
          button: t('cash_out','Cash out'),
          feeFor: m => { const f = (q.fees || {})[m] || {}; return { fee_label: f.fee_label, net_label: f.net_label || q.amount_label }; },
          submit: async (m, accountName, account, extra) => {
            const result = await api('redeem', { method:'POST', body:{ method: m, account_name: accountName, account, ...(extra||{}) } });
            closeModal();
            toast(`${result.label} — ${t('withdraw_sent','withdrawal sent for review.')}`);
            paintBootstrap(await api('bootstrap'));
          }
        });
        return;
        let payoutMethod = (q.methods || [])[0] || 'GCash';
        const configureWallet = () => {
          const paypal=payoutMethod==='PayPal',bank=payoutMethod==='GoTyme Bank';
          $('#hkAccountLabel').textContent=paypal?'Email address':bank?'Account number':'Mobile number';
          const input=$('#hkAccount');input.placeholder=paypal?'name@example.com':bank?'Account number':'09XXXXXXXXX';input.inputMode=paypal?'email':bank?'text':'tel';
          const fee=(q.fees||{})[payoutMethod]||{};
          $('#hkPayout').innerHTML=`<span><small>Wallet fee</small><b>${safeText(fee.fee_label||'—')}</b></span><span><small>You receive</small><b>${safeText(fee.net_label||q.amount_label||'—')}</b></span>`;
        };
        $$('.rd-method', body).forEach(btn => btn.onclick = () => {
          $$('.rd-method', body).forEach(x => { x.classList.remove('active'); x.setAttribute('aria-checked', 'false'); });
          btn.classList.add('active'); btn.setAttribute('aria-checked', 'true');
          payoutMethod = btn.dataset.method;
          configureWallet();
        });
        configureWallet();
        $('#hkSubmit').onclick = async event => {
          const accountName = $('#hkAccountName').value.trim();
          const account = $('#hkAccount').value.trim();
          if (!accountName) return toast('Enter the account owner name.', 'error');
          if (!account) return toast(t('account_required','Enter the account we should pay.'), 'error');
          const button = event.currentTarget; button.disabled = true;
          try {
            const result = await api('redeem', { method:'POST', body:{ method: payoutMethod, account_name:accountName, account } });
            closeModal();
            toast(`${result.label} — ${t('withdraw_sent','withdrawal sent for review.')}`);
            paintBootstrap(await api('bootstrap'));
          } catch (error) { toast(error.message, 'error'); button.disabled = false; }
        };
      }).catch(error => { body.innerHTML = `<div class="empty-library"><span>⚠</span><h2>${safeText(error.message)}</h2></div>`; });
    } else if (type === 'settings') {
      title.textContent = t('settings','Settings'); eyebrow.textContent = t('your_account','YOUR ACCOUNT');
      const loc = (state.data?.balances?.locale) || {};
      const active = loc.language || 'english';
      const detected = (loc.country || '').toUpperCase();
      // English has no country of its own, so it shows the money we detected.
      const symbolFor = l => loc.language_previews?.[l.key]?.symbol || loc.symbol || '\u20b1';
      const curFor    = l => loc.language_previews?.[l.key]?.currency || loc.currency || 'PHP';
      const rows = WAIZ_LANGS.map(l => {
        const cur = curFor(l), sym = symbolFor(l);
        const min = waizRequire(Number(loc.minimum_php || 0), cur).toLocaleString('en-US', { maximumFractionDigits: 6 });
        const c = waizCurrencyRules(cur);
        const money = c.after ? `${min}${c.sp?' ':''}${sym}` : `${sym}${c.sp?' ':''}${min}`;
        return `<button class="lang-row${l.key===active?' active':''}" data-lang="${l.key}">
            <span class="lang-sym"><span class="wz-flag wz-flag-${l.cc || (loc.flag_cc || 'unknown')}" role="img" aria-label="${safeText(l.label)}"></span><em>${sym}</em></span>
            <span class="lang-copy"><b data-no-i18n>${safeText(l.native)}</b><small>${safeText(l.label)} \u00b7 ${cur}</small></span>
            <span class="lang-min"><small>MIN CASH OUT</small><b>${money}</b></span>
          </button>`;
      }).join('');
      body.innerHTML = `<button class="cashouts-row" type="button" data-cashouts data-waiz-payouts><img src="images/icons/cashouts.webp" alt="" width="40" height="40" loading="lazy"><span><b data-no-i18n>PAYOUTS</b><small>Proof of payouts · Telegram channel</small></span>${icon('chevron')}</button>
        <button class="cashouts-row tutorial-row" type="button" data-tutorial-row><span class="tutorial-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M9 7.2v9.6a.8.8 0 0 0 1.2.7l7.4-4.8a.8.8 0 0 0 0-1.4L10.2 6.5A.8.8 0 0 0 9 7.2z"/></svg></span><span><b>${safeText(t('tutorial','Tutorial'))}</b><small>${safeText(t('tutorial_sub','How to earn · short videos'))}</small></span>${icon('chevron')}</button>
        <button class="cashouts-row tutorial-row notify-row" type="button" role="switch" aria-checked="${state.data?.bot_updates===false?'false':'true'}" data-bot-updates><span class="tutorial-ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 22a2.4 2.4 0 0 0 2.35-1.9h-4.7A2.4 2.4 0 0 0 12 22zm7-5.6V11a7 7 0 0 0-5.4-6.8v-.7a1.6 1.6 0 0 0-3.2 0v.7A7 7 0 0 0 5 11v5.4l-1.8 1.8v.9h17.6v-.9z"/></svg></span><span><b>${safeText(t('notifications','Notifications'))}</b><small>${safeText(t('notifications_sub','Bot updates: Pulse week, rewards and events'))}</small></span><i class="hf-sw${state.data?.bot_updates===false?'':' on'}" aria-hidden="true"><i></i></i></button>
        <p>Choose your interface language. Money follows the country you are connecting from${detected?` (${detected})`:''}.</p>
        <div class="lang-picker">${rows}</div>
        <p class="lang-note">Your points keep the same value. Currency follows your country; choosing a language changes the words.</p>
        ${moneySection()}
        <p class="wzr-about-label">About</p>
        <button class="cashouts-row tutorial-row" type="button" data-wzr-open><span class="tutorial-ic" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 12a8.5 8.5 0 1 0 2.6-6.1"/><path d="M3.5 4.5v4h4"/><circle cx="12" cy="10.2" r="2.5"/><path d="M8.4 16.4c.8-1.6 2.1-2.4 3.6-2.4s2.8.8 3.6 2.4"/></svg></span><span><b>Recover my old account</b><small>Lost your Telegram account? Bring it back with your receipt email.</small></span>${icon('chevron')}</button>`;
      $('[data-cashouts]', body).onclick = openCashouts;
      // Account recovery (2026-11-28): Settings › About › Recover my old account (shared/account-recovery.js).
      const wzrRow = $('[data-wzr-open]', body);
      if (wzrRow) wzrRow.onclick = () => { const W = hfRecovery(); if (W) W.open(); };
      // Tutorial (2026-11-15): close Settings, then replay the first-run "How to earn" tour (shared/app-tour.js).
      // Tutorial (2026-11-25): the Tutorials page with short "How to earn" videos (shared/tutorials/loader.js).
      $('[data-tutorial-row]', body).onclick = () => { closeModal(); setTimeout(() => { try { window.WaizTutorials && window.WaizTutorials.open({ start: true }); } catch (_) {} }, 280); };
      // Money sign (2026-11-26): the balances' currency (Auto = the country's). Display only; payouts keep theirs.
      $$('[data-money]', body).forEach(btn => btn.onclick = async () => {
        if (btn.classList.contains('on') || btn.disabled) return;
        $$('[data-money]', body).forEach(x => { x.disabled = true; });
        try {
          await api('set-currency', { method: 'POST', body: { currency: btn.dataset.money || '' } });
          await api('bootstrap').then(paintBootstrap);
          toast(t('money_saved', 'Money sign saved'));
          openModal('settings');
        } catch (e) {
          $$('[data-money]', body).forEach(x => { x.disabled = false; });
          toast(e?.message || 'The money sign could not be saved. Try again.', 'error');
        }
      });
      // Notifications (2026-11-26): @hearnify_bot's automatic updates on/off. Moves at once, goes back if the save fails.
      const notifyRow = $('[data-bot-updates]', body);
      if (notifyRow) notifyRow.onclick = async () => {
        if (notifyRow.dataset.busy) return;
        notifyRow.dataset.busy = '1';
        const want = notifyRow.getAttribute('aria-checked') !== 'true';
        const paint = on => { notifyRow.setAttribute('aria-checked', on ? 'true' : 'false'); notifyRow.querySelector('.hf-sw')?.classList.toggle('on', on); };
        paint(want);
        try {
          const r = await api('bot-updates', { method: 'POST', body: { on: want ? 1 : 0 } });
          const on = r && typeof r.on === 'boolean' ? r.on : want;
          paint(on); if (state.data) state.data.bot_updates = on;
          toast(on ? t('notifications_on', 'Notifications on') : t('notifications_off', 'Notifications off'));
        } catch (e) { paint(!want); toast(e?.message || 'Notifications could not be saved. Try again.', 'error'); }
        finally { delete notifyRow.dataset.busy; }
      };
      $$('.lang-row', body).forEach(btn => btn.onclick = async () => {
        const next = btn.dataset.lang;
        if (next === active) return closeModal();
        const row = WAIZ_LANGS.filter(l => l.key === next)[0] || {};
        const fromSym = row.native || row.label || next;
        const toSym = row.native || row.label || next;
        $$('.lang-row', body).forEach(x => { x.classList.remove('active'); x.disabled = true; });
        btn.classList.add('active');

        const curtain = langSwitchOpen(fromSym, toSym, row.native || row.label);
        langSwitchStep(curtain, 0);
        try {
          // 1. persist the choice; the reply carries the newly resolved locale
          const saved = await api('set-language', { method:'POST', body:{ language: next } });
          if (saved && saved.locale) waizLocale = Object.assign({}, waizLocale, saved.locale);
          // Saving already returned the dictionary. Apply it even if the next
          // balance refresh fails; a persisted choice must not appear to undo itself.
          if (saved?.strings && state.data) paintBootstrap(Object.assign({}, state.data, {
            user:Object.assign({}, state.data.user, {language:saved.language}),
            balances:Object.assign({}, state.data.balances, {locale:saved.locale, cash:saved.cash}),
            strings:saved.strings
          }));
          langSwitchStep(curtain, 1);

          // 2. refresh the translated interface; the country/currency stays the same
          const fresh = await api('bootstrap');
          langSwitchStep(curtain, 2);

          // 3. repaint, then drop the curtain onto the finished screen
          paintBootstrap(fresh);
          langSwitchStep(curtain, 3);
          closeModal();
          langSwitchClose(curtain, 420);
          toast(t('language_updated','Language updated.'));
        } catch (error) {
          langSwitchStep(curtain, 0, 'fail');
          langSwitchClose(curtain, 900, true);
          $$('.lang-row', body).forEach(x => { x.disabled = false; });
          toast(error.message, 'error');
        }
      });
    } else if (type === 'create-playlist') {
      title.textContent='New playlist';eyebrow.textContent='YOUR LIBRARY';body.innerHTML=`<div class="form-grid"><div class="field"><label>Playlist name</label><input id="newPlaylistName" maxlength="80" autocomplete="off" placeholder="e.g. Late night drive"></div><button class="primary-button" id="savePlaylistButton">Create playlist</button></div>`;
      $('#savePlaylistButton').onclick=async()=>{const name=$('#newPlaylistName').value.trim();if(!name)return toast('Enter a playlist name.','error');const result=await libraryMutation({operation:'create_playlist',name},'Playlist created.');if(result)closeModal();};setTimeout(()=>$('#newPlaylistName')?.focus(),100);
    } else if (type === 'playlist') {
      const track=state.tracks[state.index];title.textContent='Add to playlist';eyebrow.textContent='SAVE THIS TRACK';
      body.innerHTML=`<p class="modal-track-name"><b data-no-i18n>${safeText(track?.title||'Track')}</b><br data-no-i18n>${safeText(track?.artist||'')}</p>${state.library.playlists.length?`<div class="playlist-picker">${state.library.playlists.map(p=>`<button data-pick-playlist="${p.id}"><span>♫</span><span><b data-no-i18n>${safeText(p.name)}</b><small>${p.tracks.length} tracks</small></span>${icon('chevron')}</button>`).join('')}</div>`:'<p>You do not have a playlist yet.</p>'}<button class="primary-button secondary" id="modalCreatePlaylist">＋ Create new playlist</button>`;
      $$('[data-pick-playlist]',body).forEach(button=>button.onclick=async()=>{const result=await libraryMutation({operation:'add_to_playlist',playlist_id:Number(button.dataset.pickPlaylist),track},'Added to playlist.');if(result)closeModal();});$('#modalCreatePlaylist').onclick=()=>openModal('create-playlist');
    } else if (type === 'get-code') {
      title.textContent=t('get_code','Get Code');eyebrow.textContent=t('sound_key','SOUND KEY');
      body.innerHTML=`<div class="empty-library"><span>◌</span><h2>${t('loading','Loading…')}</h2></div>`;
      loadGetCode(body);
    } else if (type === 'tricks') {
      title.textContent=t('tricks','Tricks & Boost');eyebrow.textContent=t('play_smarter','PLAY SMARTER');
      body.innerHTML=`<div class="empty-library"><span>◌</span><h2>${t('loading','Loading…')}</h2></div>`;
      loadTricks(body);
    } else if (type === 'trick-post') {
      // The post itself is written by openTrick(), which owns the row. This
      // branch exists so the panel does not fall through to the profile.
      title.textContent=t('tricks','Tricks & Boost');eyebrow.textContent=t('play_smarter','PLAY SMARTER');
    } else if (type === 'invite') {
      title.textContent='Invite';eyebrow.textContent='INVITE FRIENDS, GET REWARDS';
      body.innerHTML='<div class="empty-library"><span>\u23f3</span><h2>Loading\u2026</h2></div>';
      api('invite-status').then(data=>{
        const welcome=data.welcome||{points:50000,claimed:true},friends=data.friends||[];
        const unclaimed=friends.filter(f=>f.claimable);
        const pending=unclaimed.reduce((sum,f)=>sum+Number(data.friend_points||0),0)+(welcome.claimed?0:Number(welcome.points||0));
        const code=(state.data?.user?.invite_code)||(state.data?.user?.username)||String(state.data?.user?.id||'');
        // Straight from the server ladder, so the screen can never disagree
        // with what claiming actually pays.
        const ladder=(data.ladder&&data.ladder.length)?data.ladder:[
          {rung:1,minutes:100,coin:100,hc_minutes:5},{rung:2,minutes:250,coin:250,hc_minutes:5},
          {rung:3,minutes:500,coin:500,hc_minutes:5},{rung:4,minutes:1000,coin:1000,hc_minutes:5},
          {rung:5,minutes:5000,coin:3000,hc_minutes:15}];
        // How far the best friend has come, so a rung reads as reachable.
        const bestMinutes=friends.reduce((m,f)=>Math.max(m,Number(f.minutes||0)),0);
        const tier=step=>{
          const done=bestMinutes>=Number(step.minutes);
          return `<li class="iv-step${done?' hit':''}">
            <p><b>${step.rung}.</b> <span>When your friend listens ${formatNumber(step.minutes)} minutes, you will receive</span></p>
            <span class="iv-prizes">
              <span class="iv-prize">${icon('points')}<b>${formatNumber(step.coin)}</b></span>
              ${Number(step.hc_minutes)>0?`<span class="iv-prize cash">${hcMinHtml(step.hc_minutes)}</span>`:Number(step.cash)>0?`<span class="iv-prize cash">${icon('cash')}<b>${formatNumber(step.cash)}</b></span>`:''}
              ${done?'<i class="iv-done">\u2713</i>':''}
            </span>
          </li>`;};
        body.innerHTML=`
        <section class="iv-banner"><div class="iv-banner-art">${icon('invite')}</div>
          <div><b>Invite friends</b><em>Get more rewards</em></div></section>
        <button class="iv-cta" id="ivShare">${icon('invite')} Invite friends</button>
        <div class="iv-code iv-link"><span class="iv-link-copy"><small>YOUR INVITE LINK</small><b id="ivLinkText">${safeText(shareInviteUrl())}</b></span>
          <button class="iv-copy" id="ivCopy" type="button" aria-label="Copy invite link"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/></svg><span>Copy</span></button></div>
        <button class="wpo-entry" type="button" data-waiz-promote="hearnify" data-country="${String(state.data?.balances?.locale?.country||'').replace(/[^A-Za-z]/g,'')}" data-lang="${String(state.data?.balances?.locale?.language||'').replace(/[^A-Za-z]/g,'')}"></button>
        <ol class="iv-steps">${ladder.map(tier).join('')}</ol>
        ${window.HearnifyPulse?.inviteSection?.(data.pulse)||''}
        <section class="iv-panel"><div><small>UNCLAIMED REWARDS</small><b>${icon('points')} ${formatNumber(pending)}</b></div>
          <button class="iv-action" id="ivGetBonus" ${pending>0?'':'disabled'}>Get Bonus</button></section>
        <section class="iv-panel"><div><small>YOUR INVITER</small><b>${safeText(state.data?.user?.referred_by||'\u2014')}</b></div></section>
        <section class="iv-counts">
          <button class="iv-count on" data-iv-table="active"><small>ACTIVE</small><b>(${formatNumber(data.active_friends)})</b><em>Tap to view</em></button>
          <button class="iv-count" data-iv-table="inactive"><small>INACTIVE</small><b>(${formatNumber(data.inactive_friends)})</b><em>Tap to view</em></button>
        </section>
        <p class="iv-hint">A friend counts as ACTIVE once they reach ${formatNumber(data.active_minutes||1)} verified listening minute${(data.active_minutes||1)===1?'':'s'}.</p>
`;
        $$('[data-iv-table]',body).forEach(button=>button.onclick=()=>{
          $$('[data-iv-table]',body).forEach(b=>b.classList.toggle('on',b===button));
          openFriendTable(button.dataset.ivTable,data);});
        $('#ivShare')&&($('#ivShare').onclick=shareInvite);
        $('#ivCopy')&&($('#ivCopy').onclick=event=>copyInviteLink(event.currentTarget));
        const ivGB=$('#ivGetBonus'); if(ivGB) ivGB.onclick=async event=>{
          const button=event.currentTarget;button.disabled=true;let paid=0;
          for(const f of unclaimed){
            try{const r=await api('invite-status',{method:'POST',body:{operation:'claim_friend',friend_id:f.id}});paid+=Number(r.points_awarded||0);}catch(_){}
          }
          if(!welcome.claimed){try{const r=await api('invite-status',{method:'POST',body:{operation:'claim_welcome'}});paid+=Number(r.points_awarded||0);}catch(_){}}
          if(paid>0)celebrateClaim(paid);else toast('Nothing to claim yet.','error');
          paintBootstrap(await api('bootstrap'));openModal('invite');};
      }).catch(error=>{body.innerHTML=`<p class="modal-intro">${safeText(error.message)}</p>`;});
    } else if (type === 'queue') {
      title.textContent='Up next';eyebrow.textContent='PLAY QUEUE';
      const tab=state.queueTab||'queue';
      const playlists=state.library.playlists||[];
      const history=(()=>{try{return JSON.parse(localStorage.getItem('hearnify_recent')||'[]');}catch(_){return[];}})();
      const rows=state.tracks.map((t,i)=>`<article class="q-row ${i===state.index?'now':''}" draggable="true" data-qi="${i}">
          <span class="q-grip" aria-hidden="true">\u2630</span>
          ${artwork(t.artwork_url,'q-art')}
          <span class="q-copy"><b>${safeText(t.title)}</b><small>${safeText(t.artist)}</small></span>
          ${i===state.index?'<em class="q-now">NOW</em>':`<span class="q-act"><button data-qnext="${i}" aria-label="Play next">\u23ed</button><button data-qplay="${i}" aria-label="Play now">\u25b6</button></span>`}
        </article>`).join('')||'<p class="empty-library">Queue is empty \u2014 pick a track first.</p>';
      const plRows=playlists.length?playlists.map((pl,i)=>`<article class="q-row" data-ql="${i}" data-cover="${safeText(((pl.tracks||[]).map(t=>t&&t.artwork_url).filter(Boolean)[0])||'')}">
          <span class="q-art small">\u266b</span>
          <span class="q-copy"><b data-no-i18n>${safeText(pl.name)}</b><small>${pl.tracks.length} track${pl.tracks.length===1?'':'s'}${Number(pl.is_public)?' \u00b7 public':''}</small></span>
          <span class="q-act"><button data-qplaylist="${i}" aria-label="Play playlist">\u25b6</button></span>
        </article>`).join(''):'<p class="empty-library">No saved playlists yet.</p>';
      // History is a source card, not a miniature player. Keep controls out of
      // its thumbnail; tapping the card reopens the source instead.
      const hsRows=history.length?history.map((h,i)=>`<button type="button" class="q-history-card" data-qhist="${i}">
          <span class="q-history-art">♫</span>
          <span class="q-history-copy"><small>RECENTLY PLAYED</small><b>${safeText(h.name)}</b><em>${safeText(h.when||'Earlier')}</em></span>
          <span class="q-history-open">Open <i>→</i></span>
        </button>`).join(''):'<p class="empty-library">Nothing played yet.</p>';
      body.innerHTML=`<div class="q-head">
          <p class="q-source">Playing from <b>${safeText(state.queueSource||'For you')}</b></p>
        </div>
        <div class="q-tabs" role="tablist">
          <button class="${tab==='queue'?'active':''}" data-qtab="queue">Queue</button>
          <button class="${tab==='playlists'?'active':''}" data-qtab="playlists">Playlists</button>
          <button class="${tab==='history'?'active':''}" data-qtab="history">History</button>
        </div>
        <p class="q-hint">${tab==='queue'?'Drag \u2630 to reorder, or tap \u23ed to play next.':tab==='playlists'?'Tap a playlist to load it into the player.':'Recently played sources.'}</p>
        <div class="q-list" id="queueList">${tab==='queue'?rows:tab==='playlists'?plRows:hsRows}</div>`;
      $$('[data-qtab]',body).forEach(button=>button.onclick=()=>{state.queueTab=button.dataset.qtab;openModal('queue');});
      $$('[data-qplaylist]',body).forEach(button=>button.onclick=()=>{const pl=playlists[Number(button.dataset.qplaylist)];
        if(!pl.tracks.length)return toast('That playlist is empty.','error');
        playTrackList(pl.tracks,0,`Playlist \u201c${pl.name}\u201d`,pl.id);rememberSource(`Playlist \u201c${pl.name}\u201d`);closeModal();});
      $$('[data-qhist]',body).forEach(button=>button.onclick=()=>{const h=history[Number(button.dataset.qhist)];
        const pl=playlists.find(x=>`Playlist \u201c${x.name}\u201d`===h.name);
        if(pl&&pl.tracks.length){playTrackList(pl.tracks,0,h.name,pl.id);closeModal();return;}
        toast('That source is no longer available.','error');});
      const list=$('#queueList');let dragFrom=null;
      const reorder=(from,to)=>{if(from===to)return;const cur=state.tracks[state.index];const item=state.tracks.splice(from,1)[0];state.tracks.splice(to,0,item);state.index=state.tracks.indexOf(cur);if(state.queuePlaylistId)savePlaylistOrder(state.queuePlaylistId,state.tracks);openModal('queue');};
      $$('.q-row[data-qi]',list).forEach(row=>{
        row.addEventListener('dragstart',()=>{dragFrom=Number(row.dataset.qi);row.classList.add('dragging');});
        row.addEventListener('dragend',()=>row.classList.remove('dragging'));
        row.addEventListener('dragover',event=>{event.preventDefault();row.classList.add('drag-over');});
        row.addEventListener('dragleave',()=>row.classList.remove('drag-over'));
        row.addEventListener('drop',event=>{event.preventDefault();row.classList.remove('drag-over');if(dragFrom!==null)reorder(dragFrom,Number(row.dataset.qi));dragFrom=null;});
      });
      $$('[data-qnext]',list).forEach(button=>button.onclick=()=>{const i=Number(button.dataset.qnext);const cur=state.tracks[state.index];const item=state.tracks.splice(i,1)[0];const ci=state.tracks.indexOf(cur);state.tracks.splice(ci+1,0,item);state.index=state.tracks.indexOf(cur);if(state.queuePlaylistId)savePlaylistOrder(state.queuePlaylistId,state.tracks);openModal('queue');toast(`\u201c${item.title}\u201d plays next.`);});
      $$('[data-qplay]',list).forEach(button=>button.onclick=()=>{selectTrack(Number(button.dataset.qplay),true);closeModal();});
    } else if (type === 'mail') {
      /* ----------------------------------------------------------------------
         INBOX \u2014 the in-app announcement feed.

         Was a single item read out of HEARNIFY_BOOT.popup, so publishing a new
         announcement silently destroyed the previous one and there was no
         history at all. It is now a real feed served by the `announcements`
         action: every live post, newest first, unread ones flagged, with the
         popup-canvas takeover pinned on top when one is armed.

         Opening the sheet marks everything read, which is what finally makes
         the red dot mean "something new" instead of "an announcement exists".
      ---------------------------------------------------------------------- */
      title.textContent='Inbox';eyebrow.textContent='NEWS & ANNOUNCEMENTS';
      body.innerHTML='<div class="empty-library"><span>\u23f3</span><h2>Loading\u2026</h2></div>';

      const when=iso=>{
        const d=new Date(String(iso||'').replace(' ','T'));
        if(!Number.isFinite(d.getTime()))return '';
        const days=Math.floor((Date.now()-d.getTime())/86400000);
        if(days<=0)return 'Today';
        if(days===1)return 'Yesterday';
        if(days<7)return `${days} days ago`;
        return d.toLocaleDateString(undefined,{month:'short',day:'numeric'});
      };

      // The popup canvas keeps its own block renderer \u2014 it is a laid-out
      // takeover, not a plain post \u2014 but it is shown as the first card so both
      // kinds of announcement live in one list.
      const popupCard=popup=>{
        const blocks=(popup&&popup.enabled)
          ?((matchMedia('(max-width:760px)').matches?popup.layout_mobile:popup.layout_desktop)||popup.layout_desktop||popup.layout_mobile||[])
          :[];
        if(!blocks.length)return '';
        return `<article class="mail-item unread"><header><span class="mail-badge">FEATURED</span><b>${safeText(popup.title||'Hearnify announcement')}</b></header><div class="mail-body">${blocks.map(block=>{
            if(block.type==='image'&&block.src)return `<img src="${safeText(block.src)}" alt="" loading="lazy">`;
            if(block.type==='button'&&block.href)return `<a class="primary-button" href="${safeText(block.href)}" target="_blank" rel="noopener">${safeText(block.label||'Open')}</a>`;
            return `<p>${safeText(block.text||'')}</p>`;}).join('')}</div></article>`;
      };

      const postCard=p=>`<article class="mail-item ${p.read?'':'unread'}">
        <header>
          <span class="mail-badge">${safeText(p.badge||'NEWS')}</span>
          <b data-no-i18n>${safeText(p.title)}</b>
          <em class="mail-when">${safeText(when(p.created_at))}</em>
        </header>
        <div class="mail-body">
          ${p.image_url?`<img src="${safeText(p.image_url)}" alt="" loading="lazy">`:''}
          ${p.body?`<p>${safeText(p.body).replace(/\n/g,'<br>')}</p>`:''}
          ${p.button_url?`<a class="primary-button" href="${safeText(p.button_url)}" target="_blank" rel="noopener">${safeText(p.button_label||'Open')}</a>`:''}
        </div></article>`;

      api('announcements').then(data=>{
        const posts=data.posts||[];
        const cards=popupCard(data.popup)+posts.map(postCard).join('');
        body.innerHTML=cards||'<div class="empty-library"><span>\u2709</span><h2>No new mail</h2><p>Announcements from the Hearnify team land here.</p></div>';
        // Mark everything read only AFTER it rendered, so a failed render
        // cannot silently swallow an announcement the listener never saw.
        if(posts.some(p=>!p.read)){
          api('announcements',{method:'POST',body:{}}).catch(()=>{});
        }
        clearDot('mail');
      }).catch(error=>{
        body.innerHTML=`<div class="empty-library"><span>\u2709</span><h2>Inbox unavailable</h2><p>${safeText(error.message)}</p></div>`;
      });
    } else if (type === 'season-task') {
      title.textContent=t('season_task','Weekly Task');eyebrow.textContent=t('this_season','THIS WEEK');
      body.innerHTML='<div class="empty-library"><span>⏳</span><h2>Loading season…</h2></div>';
      api('tasks').then(data=>{
        const season=data.season||null,tasks=season?.tasks||[];
        if(!season){body.innerHTML='<div class="empty-library"><span>◌</span><h2>No active season</h2><p>The next season task board will appear when the new season begins.</p></div>';return;}
        const end=new Date(String(season.ends_at).replace(' ','T')+'+08:00'),left=Math.max(0,end.getTime()-Date.now());
        const days=Math.floor(left/86400000),hours=Math.floor(left/3600000)%24,mins=Math.floor(left/60000)%60;
        const core=tasks.filter(t=>t.metric!=='invites'),coreDone=core.filter(t=>t.claimed||t.claimable).length;
        // The server's figure is the average of the core tasks' own progress;
        // the count-based one is only a fallback for an older payload.
        const percent=Number.isFinite(Number(season.percent))?Math.max(0,Math.min(100,Number(season.percent))):(core.length?Math.min(100,Math.round(coreDone/core.length*100)):0);
        const rewards=season.progress_rewards||[];
        /* Same vocabulary as the daily board: what you have to DO, not where it opens. */
        // Check-ins are a streak task: they open the streak sheet and count days,
        // not minutes (the card used to say "0/5 min" and offer Play).
        const isPulse=m=>m==='pulse_runs'||m==='pulse';
        const isAd=m=>['reward_breaks','ads','ads_watched','ad_watched','ad_views','rewarded_ads'].includes(m);
        const goTo=m=>m==='bonus_tasks'?'bonus-task':isAd(m)?'bonus':m==='invites'?'invite':m==='get_codes'?'get-code':m==='checkins'?'streak':isPulse(m)?'pulse':m.includes('boost')?'boost':m==='daily_tasks_completed'?'daily-task':'home';
        const ctaFor=m=>m==='bonus_tasks'?'Open Task':isAd(m)?'Watch ad':m==='invites'?'Invite':m==='get_codes'?'Get Code':m==='checkins'?'Check in':isPulse(m)?'Play Pulse':m.includes('boost')?'Boost':m==='daily_tasks_completed'?'Daily tasks':'Listen';
        const actionIcon=m=>m==='bonus_tasks'?'gift':m==='invites'?'invite':m==='get_codes'?'gift':m==='checkins'?'streak':isPulse(m)?'pulse':'play';
        const unit=m=>m==='invites'?'invites':m==='get_codes'?'codes':m==='checkins'||m==='logins'?'days':isPulse(m)?'runs':m.includes('boost')?'boosts':['reward_breaks','ads','ads_watched','ad_watched','ad_views','rewarded_ads'].includes(m)?'ads':m==='daily_tasks_completed'?'tasks':m.includes('minutes')?'min':'';
        const completion=rewards.find(r=>Number(r.percent)===100)||rewards[rewards.length-1]||null;

        body.innerHTML=`<section class="wt-card">
          <div class="wt-summary">
            <span class="wt-count">${icon('weekly')}<b>${formatNumber(coreDone)}/${formatNumber(core.length)}</b></span>
            ${completion?`<span class="wt-prize" title="${safeText(completion.label)}">${rewardHtml(completion.reward.type,completion.reward.amount)}</span>`:''}
            <span class="wt-reset" title="Time until Monday">${icon('daily')}<b>${days>0?`${days}d ${hours}h`:`${hours}h ${String(mins).padStart(2,'0')}m`}</b></span>
            ${completion?.claimable?`<button class="wt-claim" data-weekly-claim="${completion.percent}" aria-label="Claim weekly prize" title="Claim weekly prize">${icon('check')}</button>`:(completion?.claimed?`<span class="wt-done" title="Claimed">${icon('check')}</span>`:'')}
          </div>
          <div class="wt-progress" aria-label="${percent}% complete"><i style="width:${percent}%"></i></div>
          <div class="wt-tasks">${tasks.length?tasks.map(t=>`
            <article class="wt-task ${t.claimed?'done':t.claimable?'ready':t.progress>0?'active':''}" data-key="s-${t.id}">
              <span class="wt-icon">${icon(t.icon||'daily')}</span>
              <div class="wt-main">
                <div><b>${safeText(t.title)}</b>${t.optional||t.metric==='invites'?'<span class="wt-optional">OPTIONAL</span>':''}${t.reward?`<span class="wt-bonus">${String(t.reward.type)==='hc_minutes'?hcMinHtml(t.reward.amount):`${icon(rewardIconKind(t.reward.type))}<i>+${rewardAmount(t.reward.type,t.reward.amount)}</i>`}</span>`:''}</div>
                <small>${formatNumber(t.progress)}/${formatNumber(t.target)} ${unit(t.metric)}${t.secondary?` · ${formatNumber(t.secondary.progress)}/${formatNumber(t.secondary.target)} ${unit(t.secondary.metric)}`:''}</small>
                <span class="wt-task-progress"><i style="width:${t.percent}%"></i></span>
              </div>
              ${t.claimed
                ? `<span class="wt-done" title="Complete">${icon('check')}</span>`
                : t.claimable
                  ? `<button class="wt-action claim" data-task-claim="${t.id}" aria-label="Claim ${safeText(t.title)}" title="Claim">${icon('check')}</button>`
                  : `<button class="wt-action" data-season-go="${goTo(t.metric)}" data-season-metric="${t.metric}" aria-label="${ctaFor(t.metric)}" title="${ctaFor(t.metric)}">${icon(actionIcon(t.metric))}</button>`}
            </article>`).join(''):'<p class="empty-library">No season tasks right now.</p>'}
          </div>
        </section>
        `;

        $$('[data-season-go]',body).forEach(button=>button.onclick=()=>{const target=button.dataset.seasonGo;
          if(target==='bonus-task'||isAd(button.dataset.seasonMetric)){runTaskAction(target,isAd(button.dataset.seasonMetric)?'ads':button.dataset.seasonMetric,button);return;}
          if(target==='home'){closeModal();navigate('home');return;}
          openModal(target);});
        $$('[data-task-claim]',body).forEach(button=>button.onclick=()=>claimTask(button));
        // One rung of the invite ladder: streak, plus the beats the ledger row
        // itself is read back for. The board is reopened rather than patched,
        // because the NEXT rung's target comes from the server.
        $$('[data-rung-claim]',body).forEach(button=>button.onclick=async()=>{
          button.disabled=true;
          try{
            const r=await api('streak',{method:'POST',body:{operation:'claim_invite_rung'}});
            const got=Number(r.streak_awarded||0);
            floatReward(`+${formatNumber(got)}`);
            try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
            toast(t('rung_claimed','+{n} streak. The next rung is open.').replace('{n}',String(got)));
            paintBootstrap(await api('bootstrap'));
            openModal('daily-task');
          }catch(error){toast(error.message,'error');button.disabled=false;}
        });
        $$('[data-weekly-claim]',body).forEach(button=>button.onclick=async()=>{button.disabled=true;
          try{const r=await window.HearnifyAds.earn('tasks',{weekly_percent:Number(button.dataset.weeklyClaim),placement:'weekly_task'});
            if(r?.ads_exhausted||r?.ads_cooldown){toast(r.msg||t('no_ads','No reward ads available right now.'),'error');button.disabled=false;return;}
            toast(`Weekly reward: ${rewardText(r.reward_type,r.reward_amount)}`);
            paintBootstrap(await api('bootstrap'));openModal('season-task',{back:true});}
          catch(error){toast(error.message,'error');button.disabled=false;}});
      }).catch(error=>{body.innerHTML=`<p class="modal-intro">${safeText(error.message)}</p>`;});
    } else if (type === 'bonus') {
      title.textContent='Bonus';eyebrow.textContent='EXTRA WAYS TO EARN';
      body.innerHTML=`<div class="bonus-grid">
        <button class="bonus-card" data-bonus-go="bonus-task">${icon('gift')}<span><b>Bonus Tasks</b><small>AdsGram sponsor tasks</small></span></button>
        <button class="bonus-card" data-bonus-go="daily-task">${icon('daily')}<span><b>Daily mission</b><small>Claim 25/50/75/100%</small></span></button>
        <button class="bonus-card" data-bonus-go="streak">${icon('streak')}<span><b>Streak badges</b><small>Every milestone pays</small></span></button>
        <button class="bonus-card" data-bonus-go="invite">${icon('invite')}<span><b>Invite rewards</b><small>Friends who listen pay you</small></span></button>
        <button class="bonus-card" data-bonus-go="drop">${icon('gift')}<span><b>Bonus</b><small>Real objectives</small></span></button>
        <button class="bonus-card" data-bonus-go="hearn-cash">${icon('cash')}<span><b>Hearn Cash</b><small>Run &amp; withdraw</small></span></button>
        <button class="bonus-card" data-bonus-go="redeem">${icon('redeem')}<span><b>Redeem</b><small>Turn Points into cash</small></span></button>
      </div>`;
      $$('[data-bonus-go]',body).forEach(button=>button.onclick=()=>openModal(button.dataset.bonusGo));
      clearDot('drop');
    } else if (type === 'bonus-task') {
      const taskScope=['hc_run','hc_boost'].includes(options.taskScope)?options.taskScope:'bonus';
      const isHearnCashTask=taskScope!=='bonus';
      title.textContent=isHearnCashTask?'Hearn Cash Task':'Bonus Tasks';eyebrow.textContent='SPONSORED TASKS';
      const taskHeading=isHearnCashTask?'Hearn Cash unlock task':'AdsGram bonus tasks';
      const taskIntro=isHearnCashTask
        ?'This AdsGram task is tracked only for the current Hearn Cash '+(taskScope==='hc_run'?'run':'boost')+' unlock. It does not change Daily or Weekly task progress.'
        :'Complete a sponsor task here. Confirmed completions add progress to both eligible Daily and Weekly tasks.';
      const adsgramTasks=window.WAIZ_RICHADS_CONFIG?.adsgramTasks===true?`<section class="waiz-bonus-task waiz-bonus-adsgram" data-hf-adsgram-task-list>
        <strong>${taskHeading}</strong>
        <p>Complete the sponsor task and return here to record it in this section.</p>
        <div data-hf-adsgram-task="task-59764" data-hf-adsgram-scope="${taskScope}"><img class="hf-adsgram-logo" src="../images/adsgram.svg" alt="AdsGram" width="28" height="28"><span>Sponsor task</span><button type="button" data-hf-adsgram-start>Open Task</button><div data-hf-adsgram-slot></div><small data-hf-adsgram-status role="status"></small></div>
      </section>`:'<p class="modal-intro">AdsGram sponsor tasks are unavailable right now. Try again later.</p>';
      body.innerHTML=`<p class="modal-intro">${taskIntro}</p>${adsgramTasks}`;
    } else if (type === 'profile') {
      // Identity card, then a plain menu list. Every detail lives behind its own
      // row rather than being crammed into the profile itself.
      const user=state.data?.user||{},name=user.display_name||user.first_name||'Listener';
      const loc=b.locale||{};
      const playerId=String(user.telegram_id||user.id||'');
      title.textContent=t('my','My');eyebrow.textContent=t('your_profile','YOUR PROFILE');
      const rows=[
        {k:'mail',      ic:'\ud83d\udcec', label:t('inbox','Inbox')},
        {k:'earnings',  ic:'\ud83d\udccb', label:t('earnings_record','Earnings Record')},
        {k:'withdrawals',ic:'\ud83d\udc5b', label:t('withdrawal_history','Withdrawal History')},
        {k:'cashouts',  ic:'<img class="pf-row-img" src="images/icons/cashouts.webp" alt="" width="22" height="22">', label:'PAYOUTS', hint:'Proof of payouts'},
        {k:'feedback',  ic:'\ud83d\udcac', label:t('feedback','Feedback')},
        {k:'settings',  ic:'\ud83c\udd70\ufe0f', label:t('language','Language'), hint:(loc.symbol||'')},
        {k:'rules',     ic:'\u2139\ufe0f', label:t('about_us','About us')},
      ];
      body.innerHTML=`<section class="pf-card">
        <span class="pf-ava">${user.photo_url?`<img src="${safeText(user.photo_url)}" alt="">`:safeText(String(name).charAt(0).toUpperCase())}</span>
        <span class="pf-who">
          <b data-no-i18n>${safeText(name)}</b>
          <small>ID: <em id="pfIdValue">${safeText(playerId||'—')}</em>${playerId?`<button class="pf-copy" id="pfCopyId" type="button" aria-label="Copy your ID">\u29c9</button>`:''}</small>
        </span></section>
      <nav class="pf-menu">
        ${rows.map(r=>`<button class="pf-row" data-go="${r.k}"${r.k==='cashouts'?' data-waiz-payouts':''}>
          <span class="pf-row-ic">${r.ic}</span>
          <span class="pf-row-label">${r.label}</span>
          ${r.hint?`<span class="pf-row-hint">${safeText(r.hint)}</span>`:''}
          <i class="dot" data-dot="${r.k}" hidden></i><span class="pf-row-go">\u203a</span></button>`).join('')}
      </nav>`;
      $$('.pf-row',body).forEach(button=>button.onclick=()=>button.dataset.go==='cashouts'?openCashouts():openModal(button.dataset.go));
      refreshDots();
      const copyBtn=$('#pfCopyId');
      if(copyBtn)copyBtn.onclick=async()=>{
        try{await navigator.clipboard.writeText(playerId);toast('ID copied.');}
        catch(_){toast('Could not copy the ID.','error');}
      };
    } else if (type === 'payout-confirmations') {
      title.textContent='Recent payouts';eyebrow.textContent='REAL LISTENERS · NAMES MASKED';
      body.innerHTML='<div class="empty-library"><span>⏳</span><h2>Loading…</h2></div>';
      api('withdraw-feed').then(data=>{
        /* Two honest groups (2026-10-23): PAID = sent and recorded with the provider's payment reference;
           APPROVED = approved by Hearnify and being sent. Nothing else is listed. */
        const all=(data.items||[]).filter(item=>!item.demo);
        const paid=all.filter(item=>item.confirmed===true),approved=all.filter(item=>item.state==='approved');
        if(!all.length){body.innerHTML='<div class="empty-library"><span>💸</span><h2>No payouts yet</h2><p>Approved and paid withdrawals of Hearnify listeners appear here.</p></div>';return;}
        const when=raw=>{const d=new Date(String(raw||'').replace(' ','T'));return Number.isNaN(d.getTime())?String(raw||''):d.toLocaleString();};
        const row=(item,isPaid)=>`<article class="hist-row"><span class="hist-ic ${isPaid?'st-paid':'st-approved'}">${isPaid?'✓':'⏳'}</span><span class="hist-copy"><b data-no-i18n>${safeText(item.name||'Listener')}</b><small>${safeText(item.method||'Wallet')} · ${isPaid?'paid '+safeText(when(item.paid_at)):'approved '+safeText(item.ago||'recently')}</small></span><span class="hist-status ${isPaid?'st-paid':'st-approved'}">${safeText(payoutMoney(item))}</span></article>`;
        body.innerHTML=`${paid.length?`<h3 class="payout-group">Paid <small>sent, with a payment reference</small></h3><div class="hist-list">${paid.map(i=>row(i,true)).join('')}</div>`:''}${approved.length?`<h3 class="payout-group">Approved <small>awaiting transfer · not paid yet</small></h3><div class="hist-list">${approved.map(i=>row(i,false)).join('')}</div>`:''}`;
      }).catch(error=>{body.innerHTML=`<div class="empty-library"><span>\u26a0\ufe0f</span><h2>Could not load</h2><p>${safeText(error.message||'Please try again.')}</p></div>`;});
    } else if (type === 'earnings' || type === 'withdrawals') {
      const withdrawals=type==='withdrawals';
      title.textContent=withdrawals?t('withdrawal_history','Withdrawal History'):t('earnings_record','Earnings Record');
      eyebrow.textContent=withdrawals?'YOUR CASH OUTS':'YOUR POINTS';
      body.innerHTML='<div class="empty-library"><span>\u23f3</span><h2>Loading\u2026</h2></div>';
      api('history',{query:withdrawals?'?kind=withdrawals':'?kind=earnings'}).then(data=>{
        // Seeing the withdrawal history IS the acknowledgement of the decision.
        if(withdrawals)clearDot('withdrawals');
        const rows=data.rows||[],loc=data.locale||{};
        if(!rows.length){
          body.innerHTML=`<div class="empty-library"><span>${withdrawals?'\ud83d\udc5b':'\ud83d\udccb'}</span>
            <h2>Nothing yet</h2><p>${withdrawals?'Your cash outs will appear here once you make one.':'Every point you earn or spend is recorded here.'}</p></div>`;
          return;
        }
        body.innerHTML=`<div class="hist-list">${rows.map(r=>{
          if(withdrawals){
            // Payouts settle in whole units, so riel reads 36,000 not 36,000.00.
            // Cents show only when the stored amount actually has them.
            const money=r.amount>0?payoutMoney(r):'';
            // What each status means, in words (2026-10-23) — "APPROVED" alone left listeners guessing.
            const ST=(r.auto&&autoTonStatus(r.status))||{pending:['PENDING','Waiting for review'],reviewing:['IN REVIEW','Hearnify is checking your request'],approved:['APPROVED','Approved — your money is being sent'],paid:['PAID','Sent to your account'],rejected:['DECLINED','Declined — the balance was returned'],cancelled:['CANCELLED','Cancelled — the balance was returned']}[r.status]||[String(r.status).toUpperCase(),''];
            return `<article class="hist-row">
              <span class="hist-ic st-${safeText(r.status)}">${r.status==='paid'?'✓':r.status==='rejected'||r.status==='cancelled'?'✕':r.status==='approved'?'⏳':'⋯'}</span>
              <span class="hist-copy"><b>${money||formatNumber(r.points)+' points'}</b>
                <small><img class="wallet-mark-sm" src="${walletMark(r.method)}" alt="${safeText(r.method||'Wallet')}" title="${safeText(r.method||'Wallet')}" loading="lazy">${r.account?safeText(r.account):''}</small>
                ${ST[1]?`<small class="hist-note"><span>${safeText(ST[1])}</span>${tonTxRef(r.reference)}</small>`:''}
                <small>${safeText(r.at)}</small></span>
              <span class="hist-status st-${safeText(r.status)}">${safeText(ST[0])}</span></article>`;
          }
          const credit=r.direction==='credit';
          return `<article class="hist-row">
            <span class="hist-ic ${credit?'st-paid':'st-debit'}">${credit?'+':'\u2212'}</span>
            <span class="hist-copy"><b>${credit?'+':'\u2212'}${formatNumber(r.points)} points</b>
              <small>${safeText(String(r.event||'').replace(/_/g,' '))}</small>
              <small>${safeText(r.at)}</small></span>
            <span class="hist-balance"><small>BALANCE</small><b>${formatNumber(r.balance)}</b></span></article>`;
        }).join('')}</div>`;
      }).catch(error=>{
        body.innerHTML=`<div class="empty-library"><span>\u26a0\ufe0f</span><h2>Could not load</h2><p>${safeText(error.message||'Please try again.')}</p></div>`;
      });
    } else if (type === 'daily-task') {
      title.textContent='Daily mission';eyebrow.textContent='RESETS EVERY DAY';
      body.innerHTML='<div class="empty-library"><span>⏳</span><h2>Loading…</h2></div>';
      Promise.all([api('daily-progress'),api('tasks').catch(()=>({daily:[]}))]).then(([data,taskData])=>{
        // Legacy task-definition rewards still exist; surface only the ones
        // ready to claim so none of them get orphaned by the beat board.
        const extras=(taskData.daily||[]).filter(t=>t.claimable&&!t.claimed);
        const clock=s=>`${String(Math.floor(s/3600)).padStart(2,'0')}:${String(Math.floor(s%3600/60)).padStart(2,'0')}:${String(s%60).padStart(2,'0')}`;
        // The label follows what the listener actually has to DO, not the
        // screen it opens — "use boost" and "listen" both live on home.
        const cta={home:'Listen',bonus:'Watch',invite:'Invite',drop:'Boost',streak:'Open'};
        const ctaFor=m=>({bonus_tasks:'Open Task',listen_minutes:'Listen',songs:'Listen',ads:'Watch',boosts:'Boost',invites:'Invite',pulse:'Play Pulse',pulse_runs:'Play Pulse'}[m.metric])||cta[m.goto]||'Go';
        const beat='<img class="ui-icon bm-beat" src="images/icons/hearnify-pulse.webp" alt="beats">';
        const base=data.missions.filter(m=>!m.bonus),bonus=data.missions.filter(m=>m.bonus);
        const left=Math.max(0,data.beats_target-data.beats);

        const missionRow=(m,extraClass='')=>{
          const streak=Number(m.streak_reward||0);
          const side=m.claimable
            ? `<button class="bm-claim" data-rung-claim="1">${icon('streak')}<b>+${formatNumber(streak)}</b></button>`
            : m.done
              ? `<span class="bm-tick">${icon('check')}</span>`
              : `<button class="bm-go" data-daily-go="${m.goto}" data-daily-metric="${m.metric||''}">${ctaFor(m)}</button>`;
          return `<article class="bm-mission ${extraClass} ${m.done?'done':m.claimable?'ready':m.progress>0?'active':''}" data-key="bm-${m.key}">
          <span class="bm-mission-art">${icon(m.icon)}</span>
          <div class="bm-mission-main">
            <header><b>${safeText(m.title)}${m.optional||m.key==='invite_streak'?'<em class="bm-optional">OPTIONAL</em>':''}</b><span class="bm-beats">${beat}<i>+${formatNumber(m.beats)}</i>${streak>0?`${icon('streak')}<i>+${formatNumber(streak)}</i>`:''}</span></header>
            <small>${m.per_unit?`${formatNumber(m.beats_per_unit)} beats each · ${safeText(m.subtitle)}`:safeText(m.subtitle)}</small>
            <div class="bm-mission-bar"><i style="width:${m.percent}%"></i></div>
          </div>
          <div class="bm-mission-side">
            <em>${formatNumber(m.progress)}/${formatNumber(m.target)}</em>
            ${side}
          </div></article>`;
        };

        body.innerHTML=`<section class="bm-hero">
          <div class="bm-hero-top">
            <span class="bm-total">${beat}<b>${formatNumber(data.beats)}</b><small>/ ${formatNumber(data.beats_target)} beats</small></span>
            <span class="bm-reset">${icon('daily')}<b id="bmReset">${clock(Math.max(0,data.resets_in|0))}</b></span>
          </div>
          <div class="bm-rail">
            <div class="bm-rail-track"><i style="width:${data.percent}%"></i></div>
            <div class="bm-rail-stops">
              ${data.steps.map(step=>`<button class="bm-stop ${step.claimed?'claimed':step.claimable?'ready':step.reached?'reached':'locked'}" data-daily-claim="${step.percent}" ${step.claimable?'':'disabled'} style="left:${step.percent}%">
                <span class="bm-stop-prize">${String(step.reward_type)==='hc_minutes'?hcMinHtml(step.reward_amount):`${icon(rewardIconKind(step.reward_type))}<b>${formatNumber(step.reward_amount)}</b>`}</span>
                <i class="bm-stop-dot">${step.claimed?'✓':''}</i>
                <em>${step.percent}%</em></button>`).join('')}
            </div>
          </div>
          <p class="bm-hero-note">${data.percent>=100?'Day complete — claim every reward above.':`${formatNumber(left)} beats to 100%`}</p>
        </section>

        <div class="bm-list">${base.map(m=>missionRow(m)).join('')}</div>

        ${bonus.length?`<section class="bm-group">
          <div class="bm-group-head"><b>Bonus beats</b><small>On top of the daily ${formatNumber(data.beats_target)}</small></div>
          ${bonus.map(m=>missionRow(m,'bonus')).join('')}
        </section>`:''}

        `;

        // Live countdown to the daily reset; reopens the board when it hits 0.
        let remaining=Math.max(0,data.resets_in|0);
        clearInterval(window.__bmTimer);
        window.__bmTimer=setInterval(()=>{
          const el=$('#bmReset');
          if(!el||!document.body.contains(el)){clearInterval(window.__bmTimer);return;}
          remaining=Math.max(0,remaining-1);el.textContent=clock(remaining);
          if(remaining===0){clearInterval(window.__bmTimer);openModal('daily-task');}
        },1000);

        $$('[data-daily-go]',body).forEach(button=>button.onclick=()=>runTaskAction(button.dataset.dailyGo,button.dataset.dailyMetric,button));
        $$('[data-task-claim]',body).forEach(button=>button.onclick=()=>claimTask(button));
        // One rung of the invite ladder: streak, plus the beats the ledger row
        // itself is read back for. The board is reopened rather than patched,
        // because the NEXT rung's target comes from the server.
        $$('[data-rung-claim]',body).forEach(button=>button.onclick=async()=>{
          button.disabled=true;
          try{
            const r=await api('streak',{method:'POST',body:{operation:'claim_invite_rung'}});
            const got=Number(r.streak_awarded||0);
            floatReward(`+${formatNumber(got)}`);
            try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
            toast(t('rung_claimed','+{n} streak. The next rung is open.').replace('{n}',String(got)));
            paintBootstrap(await api('bootstrap'));
            openModal('daily-task');
          }catch(error){toast(error.message,'error');button.disabled=false;}
        });
        $$('[data-daily-claim]',body).forEach(button=>button.onclick=async()=>{button.disabled=true;
          try{const r=await window.HearnifyAds.earn('daily-progress',{percent:Number(button.dataset.dailyClaim),placement:'daily_progress'});
            if(r?.ads_exhausted||r?.ads_cooldown){toast(r.msg||t('no_ads','No reward ads available right now.'),'error');button.disabled=false;return;}
            toast(`${rewardText(r.reward_type,r.reward_amount)} claimed!`);try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
            paintBootstrap(await api('bootstrap'));openModal('daily-task');}
          catch(error){toast(error.message,'error');button.disabled=false;}});
      }).catch(error=>{body.innerHTML=`<p class="modal-intro">${safeText(error.message)}</p>`;});
    } else if (type === 'bonus-card') {
      /*
       * ONE BONUS CARD, in full.
       *
       * The board is a summary; this is where a listener finds out what the
       * card actually asks of them, where to go and do it, and — for a
       * from_start card — that they have to START it before anything counts.
       * Saying that plainly is the difference between a card people finish and
       * a card people feel cheated by.
       */
      const c=(state.bonusCards||[]).find(x=>x.key===state.bonusCardKey);
      if(!c){ body.innerHTML=`<p class="modal-intro">${t('card_gone','That bonus is no longer available.')}</p>`; }
      else{
        const pct=Math.max(0,Math.min(100,Number(c.percent||0)));
        const unit=c.reward.type==='tickets'?'ticket':(c.reward.type==='cash'?'cash':'points');
        title.textContent=safeText(c.title);
        eyebrow.textContent=safeText(String(c.app||'').toUpperCase())||'BONUS';
        body.innerHTML=`
          <section class="bd-hero ${safeText(c.accent)}">
            <span class="bd-ico">${icon(c.icon)}</span>
            <div><b>${safeText(c.subtitle)}</b>
              <span class="bd-prize">${String(c.reward.type)==='hc_minutes'?hcMinHtml(c.reward.amount):`${icon(unit)}<b>${rewardAmount(c.reward.type,c.reward.amount)}</b>`}</span></div>
          </section>

          ${c.description?`<p class="bd-desc">${safeText(c.description)}</p>`:''}
          ${(c.steps||[]).length?`<ol class="bd-steps">${c.steps.map(x=>`<li>${safeText(x)}</li>`).join('')}</ol>`:''}

          <section class="bd-progress ${c.claimed?'done':''}">
            <div class="bd-prog-top">
              <b>${c.known?`${formatNumber(c.progress)} / ${formatNumber(c.threshold)}`:t('progress_unavailable','Progress unavailable')}</b>
              ${c.from_start&&!c.started?`<em>${t('not_started','Not started')}</em>`:`<em>${pct}%</em>`}
            </div>
            <span class="bd-rail"><i style="width:${c.from_start&&!c.started?0:pct}%"></i></span>
            ${c.from_start?`<small>${c.started
                ? `${t('counting_since','Counting since')} ${safeText(String(c.started_at||'').slice(0,10))}`
                : t('counts_from_start','Only what you do AFTER starting this card counts.')}</small>`:''}
          </section>

          ${c.claimed
            ? `<p class="bd-claimed">${icon('check')} ${t('claimed','Claimed')}</p>`
            : (c.from_start&&!c.started
              ? `<button class="primary-button" id="bdStart">${t('start_card','Start this card')}</button>`
              : (c.can_claim
                ? `<button class="primary-button" id="bdClaim">${t('claim','Claim')} ${String(c.reward.type)==='hc_minutes'?hcMinHtml(c.reward.amount):'+'+formatNumber(c.reward.amount)}</button>`
                : (c.cta_url
                  ? `<a class="primary-button" id="bdGo" href="${safeText(c.cta_url)}">${safeText(c.cta_label||t('open_app','Open app'))}</a>`
                  : `<button class="primary-button" disabled>${t('keep_going','Keep going')}</button>`)))}`;

        const refresh=async()=>{ const d=await api('bonus'); state.bonusCards=d.cards||[]; openModal('bonus-card'); };
        const bs=$('#bdStart',body);
        if(bs)bs.onclick=async()=>{
          bs.disabled=true;bs.textContent=t('starting','Starting…');
          try{ const r=await api('bonus',{method:'POST',body:{operation:'start',card:c.key}});
               state.bonusCards=r.board?.cards||state.bonusCards;
               toast(t('card_started','Started — your progress counts from now.'));
               openModal('bonus-card'); }
          catch(err){ toast(err.message,'error'); bs.disabled=false; bs.textContent=t('start_card','Start this card'); }
        };
        const bc=$('#bdClaim',body);
        if(bc)bc.onclick=async()=>{
          bc.disabled=true;bc.textContent=t('claiming','Claiming…');
          try{ const r=await api('bonus',{method:'POST',body:{operation:'claim',card:c.key}});
               toast(`+${formatNumber(r.amount)}`); floatReward(`+${formatNumber(r.amount)}`);
               try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
               paintBootstrap(await api('bootstrap'));
               await refresh(); }
          catch(err){ toast(err.message,'error'); bc.disabled=false; bc.textContent=t('claim','Claim'); }
        };
      }
    } else if (type === 'boost') {
      title.textContent='Boost listening';eyebrow.textContent='DOUBLE PROGRESS';
      body.innerHTML='<div class="empty-library"><span>◌</span><h2>Loading…</h2></div>';
      api('boost').then(s=>{
        if(activeModalType!=='boost')return;
        const armed=s.armed||null, left=Math.max(0,Number(armed?.seconds_left||0));
        const active=left>0, max=Math.max(0,Number(s.limit??5)), available=Boolean(s.available)&&!active;
        if(active){rememberRush(left);paintRingValue(state.tracks?.[state.index]);paintDeck();}
        const unavailable=Boolean(s.disabled);
        const timer=sec=>`${String(Math.floor(sec/60)).padStart(2,'0')}:${String(sec%60).padStart(2,'0')}`;
        const badge=$('#boostUsesBadge'), playerButton=$('#boostButton');
        if(badge)badge.textContent=String(Math.max(0,Number(s.left||0)));
        if(playerButton){playerButton.classList.toggle('spent',Number(s.left||0)<=0);playerButton.setAttribute('aria-label',active?'Boost active':'Boost listening');}
        body.innerHTML=`<section class="bo-hero"><span class="bo-art">${icon('boost')}</span><div><small>REWARDED BOOST</small><b>2× listening progress and Points</b><em>One completed ad activates Rush for ${formatNumber(s.window_minutes||3)} minutes. Each listening minute completed during Rush earns double progress and double Points: a 25-Point minute pays 50.</em></div></section>
          <div class="bo-stats"><article><small>BOOSTS LEFT TODAY</small><b>${formatNumber(s.left)} / ${formatNumber(max)}</b></article><article><small>STATUS</small><b id="boostStatus">${active?`Active · ${timer(left)}`:'Ready'}</b></article></div>
          <button class="primary-button" id="boostActivate" ${available?'':'disabled'}>${active?`Active · ${timer(left)}`:available?'Watch ad · activate 2×':unavailable?'Reward ads unavailable':'No boosts left today'}</button>
          <p class="modal-intro">${unavailable?'Rewarded Boosts are unavailable in this offline preview.':`Boosts are optional. Each completed Boost ad uses one of your ${formatNumber(max)} daily activations.`}</p>`;
        const go=$('#boostActivate',body);
        if(active){let seconds=left;boostSheetTimer=setInterval(()=>{
          seconds=Math.max(0,seconds-1);const label=`Active · ${timer(seconds)}`;
          const status=$('#boostStatus',body);if(status)status.textContent=label;
          if(go)go.textContent=label;
          if(seconds===0){clearInterval(boostSheetTimer);openModal('boost');}
        },1000);}
        if(go&&available)go.onclick=async()=>{
          go.disabled=true;go.textContent=t('loading_ad','Loading ad…');
          try{
            const result=await window.HearnifyAds.earn('boost',{operation:'activate',placement:'listen_boost'});
            if(result?.ads_exhausted||result?.ads_cooldown){toast(result.msg||t('no_ads','No reward ads available right now.'),'error');openModal('boost');return;}
            const rushSeconds=Math.max(1,Number(result?.state?.armed?.seconds_left||Number(result?.state?.window_minutes||3)*60));
            rememberRush(rushSeconds);
            if(state.session&&!state.session.ready){state.session.rate=2;state.session.rush_left=rushSeconds;}
            paintRingValue(state.tracks?.[state.index]);paintDeck();
            toast('Boost active: 2× listening progress and Points.');
            try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
            openModal('boost');
          }catch(error){toast(error.message,'error');openModal('boost');}
        };
      }).catch(error=>{body.innerHTML=`<p class="modal-intro">${safeText(error.message)}</p>`;});
    } else if (type === 'energy') {
      /*
       * SONG ENERGY.
       *
       * One number, one countdown, one button. Energy always comes back on its
       * own — the ad is an accelerator, never the only way through — so the
       * free timer is stated first and the ad sits underneath it.
       */
      title.textContent=t('listening_minutes','Listening minutes');eyebrow.textContent=t('your_energy','YOUR ENERGY');
      body.innerHTML=`<div class="empty-library"><span>◌</span><h2>${t('loading','Loading…')}</h2></div>`;
      api('energy').then(e=>{
        if(!$('#modalLayer').classList.contains('open') || title.textContent!==t('listening_minutes','Listening minutes'))return;
        paintEnergy(e);
        const max=Math.max(1,Number(e.max||15)), now=Math.max(0,Math.min(max,Number(e.energy||0)));
        const added=now>=max?Number(e.ad_reward||1):Math.min(Number(e.ad_reward||1),max-now);
        const canTopUp=now<max&&Number(e.ads_left)>0&&Boolean(e.ad_ready);
        const pips=Array.from({length:max},(_,i)=>`<i class="${i<now?'on':''}"></i>`).join('');
        body.innerHTML=`
          <section class="en-hero">
            <span class="en-art">${icon('record')}</span>
            <div><small>${t('minutes_left_cap','LISTENING MINUTES')}</small>
              <b>${now} <em>/ ${max}</em></b>
              <span class="en-note">${now>=max
                ? `<button type="button" class="en-listen" id="enListen">${icon('play')} ${t('go_listen','Full — go listen')}</button>`
                : `${t('next_free_in','Next +1 minute in')} <b id="enNext">${e.next_label||'—'}</b>`}</span></div>
          </section>
          <div class="en-pips">${pips}</div>
          <section class="en-card">
            <div class="en-card-copy">
              <b>${t('add_minutes_now','Optional energy bonus')}</b>
              <small>Watch a rewarded ad for +${formatNumber(added)} ${Number(added)===1?'minute':'minutes'}. You can skip ads and keep using Hearnify. Maximum ${max}.</small>
            </div>
            <button class="en-go" id="enTopUp" ${canTopUp?'':'disabled'}>
              ${now>=max ? t('minutes_full_short','Full')
                : (Number(e.ads_left)<=0 ? t('no_topups','No top-ups left')
                : (e.ad_ready ? `${t('watch_ad','Watch ad')} +${formatNumber(added)}`
                : `${t('ready_in','Ready in')} ${e.ad_in_label||''}`))}
            </button>
          </section>
          <p class="en-foot">${t('topups_left','Optional ad top-ups left today')} <b>${formatNumber(e.ads_left)} / ${formatNumber(e.ads_cap)}</b>
            <span>· One minute returns free every ${formatNumber(Math.round((e.regen_minutes||120)/60))}h.</span></p>`;

        // Full: the only useful thing to do is listen, so say it with a button.
        const listen=$('#enListen',body);
        if(listen)listen.onclick=()=>{closeModal();navigate('player');if(audio.paused)$('#playButton')?.click();};
        const go=$('#enTopUp',body);
        const openedAt=Date.now();
        energySheetTimer=setInterval(()=>{
          if(!go?.isConnected){clearInterval(energySheetTimer);return;}
          const elapsed=Math.floor((Date.now()-openedAt)/1000);
          const free=Math.max(0,Number(e.next_in)-elapsed),ad=Math.max(0,Number(e.ad_in)-elapsed);
          const next=$('#enNext',body);if(next)next.textContent=humanTime(free);
          if(ad>0)go.textContent=`${t('ready_in','Ready in')} ${humanTime(ad)}`;
          if((Number(e.ad_in)>0&&ad===0)||(Number(e.next_in)>0&&free===0)){
            clearInterval(energySheetTimer);openModal('energy');
          }
        },1000);
        if(go&&canTopUp)go.onclick=async()=>{
          go.disabled=true;go.textContent=t('loading_ad','Loading ad…');
          try{
            const r=await window.HearnifyAds.earn('energy',{operation:'top_up',placement:'energy_run'});
            if(r?.ads_exhausted||r?.ads_cooldown){
              toast(r.msg||t('no_ads','No reward ads available right now.'),'error');
              go.disabled=true;go.textContent=r.msg||t('no_ads','No reward ads available right now.');return;
            }
            toast(`+${formatNumber(r.added)} ${t('minutes_lc','minutes')}`);
            try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
            paintEnergy(r.state);
            openModal('energy');
          }catch(error){toast(error.message,'error');openModal('energy');}
        };
      }).catch(err=>{body.innerHTML=`<p class="modal-intro">${safeText(err.message)}</p>`;});
    } else if (type === 'streak') {
      title.textContent='Listening streak';eyebrow.textContent='BADGES & REWARDS';
      body.innerHTML='<div class="empty-library"><span>\u23f3</span><h2>Loading\u2026</h2></div>';
      api('streak').then(data=>{
        paintStreakRank(data);
        body.innerHTML=`<section class="sk-hero"><span class="sk-flame">${icon('streak')}</span><div><small>CURRENT STREAK</small><b>${formatNumber(data.streak)} days</b><em>${data.badge?`Badge: ${safeText(data.badge)}`:'No badge yet'}${data.next?` \u00b7 ${data.next.left} more for ${safeText(data.next.name)}`:''}</em></div><strong class="sk-rank ${safeText(String(data.rank?.tier||'starter').toLowerCase())}">${safeText(data.rank?.tier||'Starter')}<small>${safeText(data.rank?.name||'Fresh Listener')}</small></strong></section>
        ${(()=>{const c=data.checkin||{};
          const pct=Math.max(0,Math.min(100,Number(c.percent||0)));
          const state=c.claimed?'is-done':(c.claimable?'is-ready':'');
          return `<section class="sk-checkin ${state}">
            <span class="sk-ci-ico">${icon('checkin')}</span>
            <div class="sk-ci-copy">
              <b>${t('daily_checkin','Daily check-in')}</b>
              <small>${c.claimed
                ? t('checkin_done','Checked in today. Come back tomorrow.')
                : `Listen to ${formatNumber(c.required||5)} songs to check in`}</small>
              <span class="sk-ci-rail"><i style="width:${pct}%"></i></span>
              <em>${formatNumber(c.progress||0)} / ${formatNumber(c.required||5)} songs</em>
            </div>
            ${c.claimed
              ? `<span class="sk-ci-done">${icon('check')}</span>`
              : `<button class="sk-ci-btn" id="skCheckin" ${c.claimable?'':'disabled'}>
                   ${c.claimable?t('check_in','Check in'):t('checkin_locked','Keep going')}
                   <b>+1 day</b>
                 </button>`}
          </section>`;})()}
        <div class="sk-list">${data.badges.map(badge=>`<article class="sk-badge ${badge.claimed?'claimed':badge.claimable?'ready':badge.reached?'':'locked'}">
          <span class="sk-medal">${icon('streak')}<i>${badge.days}d</i></span>
          <span class="sk-copy"><b>${safeText(badge.name)}</b><small>${badge.reached?(badge.claimed?'Claimed':'Unlocked!'):`${badge.days - data.streak} more day${badge.days-data.streak===1?'':'s'}`}</small><span class="inv-mini-bar"><i style="width:${badge.percent}%"></i></span></span>
          ${badge.claimable?`<button class="inv-claim" data-streak-claim="${badge.days}">${rewardHtml(badge.reward_type,badge.reward_amount,true)}</button>`:badge.claimed?'<em class="inv-done">\u2713</em>':`<em class="sk-prize">${String(badge.reward_type)==='hc_minutes'?hcMinHtml(badge.reward_amount):`${icon(rewardIconKind(badge.reward_type))}+${rewardAmount(badge.reward_type,badge.reward_amount)}`}</em>`}
        </article>`).join('')}</div>
        <section class="sk-rule"><span>${icon('streak')}</span>
          <div><b>${t('how_streaks_work','How the streak works')}</b>
            <p>${safeText(data.rule?.text||'Check in every day. Miss 2 days in a row and your streak starts over.')}</p>
            <ul class="sk-tips">
              <li>Listen to ${formatNumber(data.checkin?.required||5)} songs, then tap Check in.</li>
              <li>${t('tip_one_day','Missing one day is fine — the streak holds.')}</li>
              <li>Points up to day 60, then Cash — all the way to ${formatNumber(data.rule?.max_days||200)}.</li>
            </ul></div></section>`;
        const ci=$('#skCheckin',body);
        if(ci)ci.onclick=async()=>{
          ci.disabled=true;const label=ci.textContent;ci.textContent=t('checking_in','Checking in…');
          try{
            const r=await api('streak',{method:'POST',body:{operation:'checkin'}});
            toast(`${t('checked_in','Checked in')} — ${formatNumber(r.streak)} ${t('day_streak','day streak')}${r.points_awarded?` · +${formatNumber(r.points_awarded)}`:''}`);
            try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
            paintBootstrap(await api('bootstrap'));
            openModal('streak');
          }catch(error){toast(error.message,'error');ci.disabled=false;ci.textContent=label;}
        };
        $$('[data-streak-claim]',body).forEach(button=>button.onclick=async()=>{button.disabled=true;
          try{const r=await api('streak',{method:'POST',body:{days:Number(button.dataset.streakClaim)}});
            toast(`${rewardText(r.reward_type,r.reward_amount)} claimed!`);try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
            paintBootstrap(await api('bootstrap'));openModal('streak');}
          catch(error){toast(error.message,'error');button.disabled=false;}});
      }).catch(error=>{body.innerHTML=`<p class="modal-intro">${safeText(error.message)}</p>`;});
    } else if (type === 'daily') {
      title.textContent='Daily rewards';eyebrow.textContent='COME BACK EVERY DAY';
      body.innerHTML='';const daily=$('#dailyHome');if(daily){daily.hidden=false;body.append(daily);}
    } else if (type === 'drop') {
      /*
       * THE BONUS BOARD — what the Drop button opens now.
       *
       * The pull is gone. A wheel pays at random, so there is nothing a
       * listener can decide to do about it and nothing to come back for. These
       * cards name a real objective, show real progress measured from the
       * ledgers, and pay the moment the objective is actually met.
       *
       * Anything already BANKED in the old Encore Drop vault is still shown and
       * still collectable. Retiring a mechanic must never strand a prize that
       * somebody has already earned.
       */
      title.textContent=t('bonus','Bonus');eyebrow.textContent=t('real_objectives','REAL OBJECTIVES');
      body.innerHTML=`<div class="empty-library"><span>◌</span><h2>${t('loading','Loading…')}</h2></div>`;

      Promise.all([
        api('bonus'),
        api('spin').catch(()=>null)          // banked prizes only; never fatal
      ]).then(([data, legacy])=>{
        const cards=data?.cards||[];
        const vault=legacy?.vault||{items:[],need:3,have:0,unlocked:false};
        const held=vault.items||[];

        const card=c=>{
          const pct=Math.max(0,Math.min(100,Number(c.percent||0)));
          const rewardIcon=c.reward.type==='tickets'?'ticket':(c.reward.type==='cash'?'cash':'points');
          const state=c.claimed?'is-claimed':(c.can_claim?'is-ready':'');
          const foot=c.claimed
            ? `<span class="bc-done">${icon('check')}${t('claimed','Claimed')}</span>`
            : (c.can_claim
                ? `<span class="bc-claim">${t('claim','Claim')} →</span>`
                : (c.known
                    ? `<span class="bc-meter"><i style="width:${pct}%"></i></span><em>${formatNumber(c.progress)} / ${formatNumber(c.threshold)}</em>`
                    : `<em class="bc-unknown">${t('progress_unavailable','Progress unavailable')}</em>`));
          return `<button type="button" class="bonus-card ${safeText(c.accent)} ${state}" data-bonus-open="${safeText(c.key)}">
              <span class="bc-ico">${icon(c.icon)}</span>
              <div class="bc-copy">
                <b data-no-i18n>${safeText(c.title)}</b>
                <small>${safeText(c.subtitle)}</small>
              </div>
              <span class="bc-prize">${String(c.reward.type)==='hc_minutes'?hcMinHtml(c.reward.amount):`${icon(rewardIcon)}<b>${rewardAmount(c.reward.type,c.reward.amount)}</b>`}</span>
              <div class="bc-foot">${foot}</div>
            </button>`;
        };

        body.innerHTML=`
          ${data?.ready>0?`<p class="bc-ready">${icon('golden')}${data.ready} ${t('ready_to_claim','ready to claim')}</p>`:''}

          ${held.length?`
          <section class="dp-vault" id="dpVault">
            <span class="dp-vault-ic">${icon('golden')}</span>
            <div class="dp-vault-copy">
              <b>${held.length===1?safeText(held[0].label):held.length+' '+t('prizes','prizes')} ${t('ready_to_collect','ready to collect')}</b>
            </div>
            <button class="dp-vault-btn" id="dpRelease">${t('collect','Collect')}</button>
          </section>`:''}

          <div class="bonus-board">${cards.length?cards.map(card).join(''):`<p class="empty-library">${t('no_bonuses','No bonuses are running right now.')}</p>`}</div>`;

        $$('[data-bonus-open]',body).forEach(card=>card.onclick=event=>{
          // The Claim button lives inside the card, so it has to win the tap.
          if(event.target.closest('[data-bonus-claim]'))return;
          state.bonusCards=cards;
          openBonusCard(card.dataset.bonusOpen);
        });
        $$('[data-bonus-claim]',body).forEach(button=>button.onclick=async event=>{
          event.stopPropagation();
          button.disabled=true;button.textContent=t('claiming','Claiming…');
          try{
            const r=await api('bonus',{method:'POST',body:{operation:'claim',card:button.dataset.bonusClaim}});
            const unit=r.reward_type==='tickets'?t('tickets','Tickets'):(r.reward_type==='cash'?t('cash','Cash'):t('points','Points'));
            toast(String(r.reward_type)==='hc_minutes'?`${rewardText('hc_minutes',r.amount)} claimed!`:`+${formatNumber(r.amount)} ${unit}`);
            floatReward(`+${formatNumber(r.amount)}`);
            try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
            paintBootstrap(await api('bootstrap'));
            openModal('drop');
          }catch(error){
            toast(error.message,'error');
            button.disabled=false;button.textContent=t('claim','Claim');
          }
        });

        const rel=$('#dpRelease');
        if(rel&&vault.unlocked)rel.onclick=async()=>{
          rel.disabled=true;
          try{
            const r=await api('spin',{method:'POST',body:{operation:'release'}});
            toast(`${t('collected','Collected')} ${formatNumber(r.amount)}`);
            paintBootstrap(await api('bootstrap'));
            openModal('drop');
          }catch(err){toast(err.message,'error');rel.disabled=false;}
        };
      }).catch(err=>{body.innerHTML=`<div class="empty-library"><span>⚠</span><h2>${safeText(err.message)}</h2></div>`;});
    } else if (type === 'music-actions') {
      title.textContent='More to explore';eyebrow.textContent='MUSIC COMMANDS';body.innerHTML=`<p class="modal-intro">The player stays focused. Open the rest of Hearnify from here.</p><div class="music-action-grid"><button data-modal-view="discover"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg><span><b>Discover</b><small>Find music</small></span></button><button data-modal-view="library"><svg viewBox="0 0 24 24"><path d="M4 4h6v16H4zM14 4h6v16h-6z"/></svg><span><b>Library</b><small>Saved audio</small></span></button><button data-modal-open="drop"><svg viewBox="0 0 24 24"><path d="M4 9h16v11H4zM3 5h18v4H3zM12 5v15M7 5c-2-3 4-4 5 0m5 0c2-3-4-4-5 0"/></svg><span><b>Bonus</b><small>Real objectives</small></span></button><button data-modal-open="hearn-cash"><svg viewBox="0 0 24 24"><path d="M4 7h16v12H4zM4 10h16M16 14h1"/></svg><span><b>Hearn Cash</b><small>Withdraw your earnings</small></span></button><button data-modal-view="profile"><svg viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21c1-5 15-5 16 0"/></svg><span><b>Profile</b><small>Your progress</small></span></button><button data-modal-open="settings"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M19 5l-2 2M7 17l-2 2"/></svg><span><b>Settings</b><small>Theme & rules</small></span></button></div>`;$$('[data-modal-view]',body).forEach(button=>button.onclick=()=>{closeModal();navigate(button.dataset.modalView);});$$('[data-modal-open]',body).forEach(button=>button.onclick=()=>openModal(button.dataset.modalOpen));
    } else if (type === 'feedback') {
      title.textContent='Feedback & support';eyebrow.textContent='HEARNIFY SUPPORT';body.innerHTML=`<div class="form-grid"><div class="field"><label>Topic</label><select id="hfFeedbackCategory"><option>Payout / redemption</option><option>Account access</option><option>Rewards or balance</option><option>Bug report</option><option>Suggestion</option><option>Other</option></select></div><div class="field"><label>Subject</label><input id="hfFeedbackSubject" maxlength="120" placeholder="Short summary"></div><div class="field"><label>Message</label><textarea id="hfFeedbackMessage" maxlength="2000" placeholder="Tell us what happened and when"></textarea></div><button class="primary-button" id="hfFeedbackSend">Send feedback</button></div><div id="hfFeedbackReply"></div><div class="feedback-history" id="hfFeedbackHistory"></div>`;
      const loadFeedbackHistory=()=>api('feedback').then(result=>{const rows=result.threads||[];$('#hfFeedbackHistory').innerHTML=rows.map(t=>`<article><b>#${Number(t.id)} · ${safeText(t.subject)}</b><small>${safeText(t.status)} · ${safeText(t.last_message_at)}</small>${(t.messages||[]).map(m=>`<div class="feedback-auto-reply"><b>${m.sender_type==='user'?'You':'Hearnify Support'}</b><br>${safeText(m.message)}</div>`).join('')}${t.status!=='closed'?`<button class="primary-button secondary" data-feedback-reply="${Number(t.id)}">Add reply</button>`:''}</article>`).join('')||'<p>No previous feedback yet.</p>';$$('[data-feedback-reply]',body).forEach(button=>button.onclick=async()=>{const message=prompt('Add details to this ticket:');if(!message?.trim())return;try{await api('feedback',{method:'POST',body:{operation:'reply',thread_id:Number(button.dataset.feedbackReply),message:message.trim()}});toast('Reply added.');loadFeedbackHistory();}catch(error){toast(error.message,'error');}});}).catch(error=>toast(error.message,'error'));loadFeedbackHistory();
      $('#hfFeedbackSend').onclick=async()=>{const button=$('#hfFeedbackSend');button.disabled=true;try{const result=await api('feedback',{method:'POST',body:{category:$('#hfFeedbackCategory').value,subject:$('#hfFeedbackSubject').value.trim(),message:$('#hfFeedbackMessage').value.trim()}});$('#hfFeedbackReply').className='feedback-auto-reply';$('#hfFeedbackReply').textContent=result.auto_reply||'Feedback received.';$('#hfFeedbackSubject').value='';$('#hfFeedbackMessage').value='';toast('Feedback sent.');}catch(error){toast(error.message,'error');}finally{button.disabled=false;}};
    } else if (type === 'rules') {
      title.textContent = 'Rules & transparency'; eyebrow.textContent = 'SIMPLE AND FAIR'; body.innerHTML = `<ul class="rule-list"><li><b>Listening rewards</b>Only verified, active playback on approved tracks counts. Seeking and duplicate sessions do not multiply rewards.</li><li><b>Points and Cash are separate</b>Points pay standard rewards. Hearnify Cash is a premium balance earned only from admin-configured rewards and can be converted at the rate and fee shown in the Cash Vault.</li><li><b>Cash rewards</b>Configured Hearn Cash rewards are credited at their stated amount. No hidden multiplier changes them.</li><li><b>Rewarded ads</b>Ads start only after you tap a reward action. Listen claims, Boost, reward missions, Get Code reveals and eligible library saves may ask you to watch one. Energy still returns free: you can choose +1 energy from an ad up to 10 times a day.</li><li><b>Music from Audius</b>Every song streams from the Audius network. Only verified listening earns, and a song boost is shown on the ring before you press play.</li><li><b>Weekly Pulse rankings</b>Solo ranks the Pulse runs you collect each week, Monday to Sunday (Manila). Friends ranks the same weekly score among players who invite enough friends that week. Prizes are credited to your Hearnify balance when the week closes. External payout requests are marked paid only after the transfer reference is recorded.</li><li><b>Surprises</b>Golden Minutes and Record Fragments are positive server-controlled bonuses. They are not guaranteed and never reduce earned Points.</li><li><b>Tickets</b>Tickets are earned free through activity. They cannot be purchased with money or cash-convertible Points.</li></ul>`;
    } else if (type === 'drop-info') {
      title.textContent = 'Possible drops'; eyebrow.textContent = 'ONE FREE TICKET'; body.innerHTML = `<ul class="rule-list"><li><b>Bonus Points</b>100 or 250 Points added instantly.</li><li><b>Record Fragment</b>Collect 3 to unlock a Mystery Record bonus.</li><li><b>Extra Tickets</b>Get another free chance from activity rewards.</li></ul>`;
    } else if (type === 'settings') {
      const theme=document.documentElement.dataset.theme==='dark'?'dark':'light';title.textContent = 'Settings'; eyebrow.textContent = 'YOUR EXPERIENCE'; body.innerHTML = `<section class="theme-setting"><div><small>APPEARANCE</small><b>Choose your Hearnify theme</b><p>Saved automatically on this device.</p></div><div class="theme-switch" role="group" aria-label="Color theme"><button class="${theme==='light'?'active':''}" data-theme-choice="light">Light</button><button class="${theme==='dark'?'active':''}" data-theme-choice="dark">Dark</button></div></section><section class="sfx-setting"><div><small>SOUND</small><b>Button clicks</b><p>A short tap sound on every button.</p></div><button class="sfx-toggle" id="sfxToggle" type="button" role="switch" aria-label="Button click sound"><i></i></button></section><div class="menu-card settings-menu"><button data-cashouts data-waiz-payouts><img class="menu-img" src="images/icons/cashouts.webp" alt="" width="28" height="28" loading="lazy"><span><b data-no-i18n>PAYOUTS</b><small>Proof of payouts · Telegram channel</small></span>${icon('chevron')}</button><button><span></span><span><b>Region & currency</b><small>${safeText(state.data.user.country_code || 'Not selected')} · ${safeText(b.cash.currency)}</small></span>${icon('chevron')}</button><button><span></span><span><b>Reduced motion</b><small>Uses your device preference</small></span>${icon('chevron')}</button><button data-rules><span></span><span><b>Privacy & rules</b><small>Reward and data transparency</small></span>${icon('chevron')}</button></div>`;$$('[data-theme-choice]',body).forEach(button=>button.onclick=()=>{applyTheme(button.dataset.themeChoice);$$('[data-theme-choice]',body).forEach(item=>item.classList.toggle('active',item===button));});
      // Sound toggle. Flipping it ON plays one click so the choice is
      // audible immediately rather than only on the next unrelated tap.
      const sfxBtn=$('#sfxToggle',body);
      if(sfxBtn){
        const paint=()=>sfxBtn.setAttribute('aria-pressed',Tactile.enabled()?'true':'false');
        paint();
        sfxBtn.onclick=()=>{const on=!Tactile.enabled();Tactile.setEnabled(on);paint();if(on)Tactile.play(0.32);};
      } $('[data-rules]',body).onclick=()=>openModal('rules');
      // PAYOUTS (formerly CASHOUTS, renamed 2026-11-26): the public Telegram channel where sent payouts' receipts are posted.
      $('[data-cashouts]',body).onclick=openCashouts;
    } else {
      const profileFace=state.data.user.photo_url?`<img src="${safeText(state.data.user.photo_url)}" alt="">`:safeText(String(state.data.user.display_name||'A').charAt(0).toUpperCase());
      title.textContent = 'Your profile'; eyebrow.textContent = 'LISTENER'; body.innerHTML = `<section class="profile-modal-card"><span class="profile-modal-avatar">${profileFace}</span><div><small>YOUR HEARNIFY</small><b data-no-i18n>${safeText(state.data.user.display_name)}</b><em>${formatNumber(b.points)} Points · ${state.data.daily.streak}-day streak</em></div></section><div class="profile-modal-actions"><button data-modal-open="streak">${icon('streak')}<span><b>Listening streak</b><small>Ranks & badge rewards</small></span><i>→</i></button><button data-modal-open="daily-task">${icon('daily')}<span><b>Daily Mission</b><small>Keep your streak active</small></span><i>→</i></button></div>${(()=>{const r=state.data.my_review;if(!r)return '';const st='\u2605'.repeat(r.stars)+'\u2606'.repeat(5-r.stars);return `<section class="profile-review"><small>YOUR REVIEW · ${safeText(r.date)}</small><b class="profile-review-stars" aria-label="${r.stars} out of 5">${st}</b>${r.title?`<strong>${safeText(r.title)}</strong>`:''}${r.body?`<p>${safeText(r.body)}</p>`:''}<em>${r.status==='hidden'?'Hidden by moderation':(r.points_back?`+${formatNumber(r.points_back)} Points back ${r.points_state==='credited'?'received':'on the way'}`:'Published')}</em><a href="https://waizearn.com/reviews.php" target="_blank" rel="noopener">See all reviews</a></section>`;})()}<button class="primary-button" data-profile-view>Open full profile</button>`; $('[data-profile-view]',body).onclick=()=>{closeModal();navigate('profile');};$$('[data-modal-open]',body).forEach(button=>button.onclick=()=>openModal(button.dataset.modalOpen));
    }
    bindSheetDrag();$('#modalLayer').classList.add('open'); $('#modalLayer').setAttribute('aria-hidden','false'); document.body.style.overflow='hidden';
  }
  // Drag the grab-handle (or anywhere on the sheet header) downward to dismiss.
  function bindSheetDrag(){
    const layer=$('#modalLayer'),sheet=layer?.querySelector('.sheet');
    if(!sheet||sheet.dataset.dragBound)return; sheet.dataset.dragBound='1';
    const grip=sheet.querySelector('.sheet-handle'),head=sheet.querySelector('header');
    let startY=0,delta=0,dragging=false;
    const begin=event=>{if(event.target?.closest?.('button'))return;const t=event.touches?event.touches[0]:event;startY=t.clientY;delta=0;dragging=true;sheet.style.transition='none';};
    const move=event=>{
      if(!dragging)return; const t=event.touches?event.touches[0]:event;
      delta=Math.max(0,t.clientY-startY);
      if(delta>0){sheet.style.transform=`translateY(${delta}px)`;layer.style.setProperty('--scrim',String(Math.max(0,1-delta/320)));if(event.cancelable)event.preventDefault();}
    };
    const end=()=>{
      if(!dragging)return; dragging=false; sheet.style.transition='';
      if(delta>110){closeModal({fromDrag:true});} else {sheet.style.transform='';layer.style.removeProperty('--scrim');}
      delta=0;
    };
    [grip,head].filter(Boolean).forEach(el=>{
      el.addEventListener('touchstart',begin,{passive:true});
      el.addEventListener('touchmove',move,{passive:false});
      el.addEventListener('touchend',end);
      el.addEventListener('mousedown',event=>{begin(event);
        const mm=e=>move(e),mu=()=>{end();document.removeEventListener('mousemove',mm);document.removeEventListener('mouseup',mu);};
        document.addEventListener('mousemove',mm);document.addEventListener('mouseup',mu);});
    });
  }
  function modalBack(){const previous=modalTrail.pop();if(!previous)return closeModal();openModal(previous,{back:true});}

  // Panels are built at different times — some synchronously, some when their
  // fetch resolves — so the card entrance is driven by watching the body rather
  // than by remembering to call it from each of the twenty-odd branches.
  let modalExitTimer=null;
  function bindSheetStagger(){
    const body=$('#sheetBody');
    if(!body||body.dataset.staggerBound)return;
    body.dataset.staggerBound='1';
    let pending=null;
    new MutationObserver(()=>{
      if(!$('#modalLayer')?.classList.contains('open'))return;
      clearTimeout(pending);
      pending=setTimeout(()=>{
        body.classList.remove('stagger');void body.offsetWidth;body.classList.add('stagger');
      },16);
    }).observe(body,{childList:true});
  }

  // Everything that has to be true once a sheet is really gone. Split out of
  // closeModal because the layer now stays displayed while the exit plays.
  function finishModalExit(){
    const layer=$('#modalLayer');if(!layer)return;
    clearTimeout(modalExitTimer);modalExitTimer=null;
    layer.classList.remove('closing','closing-drag');
    const sheetEl=layer.querySelector('.sheet');
    if(sheetEl){sheetEl.style.transition='';sheetEl.style.transform='';}
    layer.style.removeProperty('--scrim');
    layer.setAttribute('aria-hidden','true');
    document.body.style.overflow='';
    document.body.classList.remove('sheet-open','sheet-deep');
    const body=$('#sheetBody');if(body)body.classList.remove('stagger','swap-fwd','swap-back','sheet-swap');
  }
  function closeModal(options={}) {
    clearInterval(energySheetTimer);
    clearInterval(boostSheetTimer);
    gkStop();
    const layer=$('#modalLayer');if(!layer)return;
    const daily=$('#dailyHome'); if(daily&&$('#sheetBody').contains(daily)){daily.hidden=true;$('#app').append(daily);}
    // Never mark the layer aria-hidden while something inside it still holds
    // focus — screen readers refuse that, and Chrome logs it as an error.
    const focused=document.activeElement;
    if(focused&&layer.contains(focused))focused.blur();
    activeModalType='';modalTrail=[];
    const back=$('#sheetBack');if(back)back.hidden=true;
    $$('#modalLayer [data-close-modal]').forEach(x=>{x.hidden=false;});

    if(!layer.classList.contains('open')){finishModalExit();return;}

    // The layer used to go from display:flex to display:none in one frame, so
    // sheets vanished instead of leaving. `.closing` keeps it laid out until the
    // exit keyframe has finished, and the timer is the teardown.
    const sheetEl=layer.querySelector('.sheet');
    layer.style.removeProperty('--scrim');
    layer.classList.remove('open','is-nested');
    layer.classList.add('closing');
    // The app comes back into focus while the sheet is still on its way out.
    document.body.classList.remove('sheet-open','sheet-deep');

    if(options.fromDrag&&sheetEl){
      // A flick continues from wherever the finger left the sheet; restarting
      // it from the top would snap it back up first.
      layer.classList.add('closing-drag');
      sheetEl.style.transition='transform .26s cubic-bezier(.4,0,1,1)';
      sheetEl.style.transform='translateY(100%)';
    } else if(sheetEl){
      sheetEl.style.transition='';sheetEl.style.transform='';
    }
    clearTimeout(modalExitTimer);
    modalExitTimer=setTimeout(finishModalExit,options.fromDrag?280:320);
  }

  /* One pull. The reel is theatre; the server already decided. It lands on the
     real prize because the strip is rebuilt to put that prize under the line. */
  function personalInviteUrl(){return `https://t.me/${String(boot.bot_username||'HearnifyBot').replace(/^@/,'')}?start=ref_${state.data.user.telegram_id}`;}
  // Shared through /share.php so the link shows the admin's preview image
  // (Announcements › Share previews); a tap forwards to the bot with start=ref_<id>.
  // The bot's MAIN Mini App: opens Hearnify itself, and start_param carries the
  // referral (hfAttachReferral reads ref_<telegram id> at sign-in).
  function shareInviteUrl(){const bot=String(boot.bot_username||'hearnify_bot').replace(/^@/,'');return `https://t.me/${bot}?startapp=${encodeURIComponent('ref_'+state.data.user.telegram_id)}`;}
  // Older Telegram apps: the same direct link, with the text saved in Share previews.
  function legacyInviteShare(prepared){
    const invite=prepared?.invite_url||shareInviteUrl(),words=prepared?.share_text||'Listen and earn free Hearnify rewards with me.',share=`https://t.me/share/url?url=${encodeURIComponent(invite)}&text=${encodeURIComponent(words)}`;
    if(tg?.openTelegramLink)tg.openTelegramLink(share);else if(navigator.share)navigator.share({title:'Join me on Hearnify',text:words,url:invite}).catch(()=>{});else window.open(share,'_blank','noopener');
  }
  /* Copy the personal invite link — the same direct Mini App link the share
     button sends (startapp=ref_<telegram id>), so a pasted link credits the
     inviter exactly like a shared one. navigator.clipboard is refused in some
     Telegram WebViews, so a selected textarea + execCommand is the fallback,
     and the last resort shows the link to copy by hand. */
  async function copyInviteLink(button){
    const link=shareInviteUrl();
    let ok=false;
    try{ if(navigator.clipboard?.writeText){ await navigator.clipboard.writeText(link); ok=true; } }catch(_){}
    if(!ok){
      try{
        const area=document.createElement('textarea');
        area.value=link;area.setAttribute('readonly','');area.style.cssText='position:fixed;top:-100px;left:0;opacity:0';
        document.body.appendChild(area);area.select();area.setSelectionRange(0,link.length);
        ok=document.execCommand('copy');area.remove();
      }catch(_){ ok=false; }
    }
    if(ok){
      toast(t('invite_link_copied','Invite link copied.'));
      try{tg?.HapticFeedback?.notificationOccurred('success');}catch(_){}
      if(button){button.classList.add('done');setTimeout(()=>button.classList.remove('done'),1600);}
    }else toast(link);
  }
  async function shareInvite(){
    /* It used to disable #inviteButton — a button that is not on the Invite
       sheet — so it threw before sharing and left sharingInvite stuck true:
       the Invite button did nothing, then nothing ever again. */
    if(state.sharingInvite)return;state.sharingInvite=true;
    const buttons=[$('#inviteButton'),$('#ivShare')].filter(Boolean);buttons.forEach(b=>b.disabled=true);
    try{
      const prepared=await api('share',{method:'POST'});
      // Telegram's own share sheet with the photo card, when this client has it
      // and the prepared message exists; otherwise the classic share link.
      if(typeof tg?.shareMessage==='function'&&prepared?.prepared_message_id){
        tg.shareMessage(prepared.prepared_message_id,success=>{if(success)toast('Invite shared.');});
      }else legacyInviteShare(prepared);
    }catch(error){legacyInviteShare();}
    finally{state.sharingInvite=false;buttons.forEach(b=>b.disabled=false);}
  }

  /* Payout status words shared by the withdrawal history (Hearn Cash itself is assets/js/hc2.js since 2026-11-19). */
  /* Withdraw now is sent automatically by the system TON wallet (2026-11-13): no review — it is SENDING, then PAID with
     its transaction, or NOT SENT and back in the balance when the network refuses it. */
  function autoTonStatus(status){
    return {approved:['SENDING','Approved automatically — USDT is on its way to your TON wallet','⏳'],
      paid:['PAID','Sent to your TON wallet','✓'],rejected:['NOT SENT','The TON network did not accept it — the amount is back in your Hearn Cash','↩']}[status]||null;
  }
  /* A payout's reference in its own element, so the status sentence before it stays a whole phrase the translator can
     match: a TON transaction shortened and opening Tonviewer, any other reference as written. */
  function tonTxRef(hash,lead=true){
    const sep=lead?' · ':'';
    if(/^[0-9a-f]{64}$/i.test(String(hash||'')))return `<span class="ton-ref" data-no-i18n>${sep}Tx <a class="ton-tx" href="https://tonviewer.com/transaction/${safeText(hash)}" target="_blank" rel="noopener">${safeText(String(hash).slice(0,10))}…</a></span>`;
    return hash?`<span data-no-i18n>${sep}Ref ${safeText(hash)}</span>`:'';
  }

  /* ==================================================================
   * GET CODE — the Sound Key.
   *
   * Learnify's funnel pays for a code with pages of ads. Hearnify is a
   * music app, so its code is assembled out of listening: every fragment
   * costs a verified listen on a track this run has not used yet. Each reveal
   * uses a user-initiated rewarded ad when the dashboard gate is on.
   *
   * The client never decides that a listen happened. It asks, and
   * GetCodeService answers off the same verified cycles that pay Points
   * — a timer here would be a timer a player can fake.
   * ================================================================== */
  let gkTimer=null;
  function gkStop(){ if(gkTimer){clearInterval(gkTimer);gkTimer=null;} }

  async function loadGetCode(body){
    try{ renderGetCode(body,await api('get-code')); }
    catch(error){ renderGetCodeOff(body,error); }
  }
  function renderGetCodeOff(body,error){
    gkStop();
    body.innerHTML=`<div class="gk-off">${icon('lock')}
      <b>${t('get_code_soon','Sound Keys are not open yet.')}</b>
      <small>${safeText((error&&error.message)||'')}</small></div>`;
  }

  function renderGetCode(body,d){
    gkStop();
    if(!d||d.enabled===false)return renderGetCodeOff(body,{message:t('get_code_off','Come back soon.')});

    const run=d.run||null;
    const total=Math.max(1,Number(run?run.total:d.fragments||4));
    const slots=(run&&run.slots)||[];
    const done=Number(run?run.done:0);
    const ready=!!run&&String(run.status)==='ready';
    const eligible=Number(d.eligible||0);
    const cool=Math.max(0,Number(d.cooldown||0));
    const used=Number(d.daily_used||0),limit=Number(d.daily_limit||1);
    const reward=d.reward||{};
    const listenSeconds=Math.max(1,Number(d.listen_seconds||60));

    // The key itself, always drawn — an empty key is what makes the first
    // fragment feel like it went somewhere.
    const key=`<section class="gk-key" aria-label="${t('your_sound_key','Your Sound Key')}">
      ${Array.from({length:total},(_,i)=>{
        const slot=slots[i]||{};
        const on=!!slot.revealed;
        return `<span class="gk-slot${on?' on':''}${!on&&i===done&&run?' next':''}">${on?safeText(slot.fragment||'••'):'<i aria-hidden="true"></i>'}</span>`;
      }).join('')}
    </section>
    <p class="gk-line"><b>${done}</b>/<b>${total}</b> ${t('fragments','fragments')}</p>`;

    const prizeStreak=Number(reward.streak||(run&&run.reward_streak)||0);
    const prize=(Number(reward.points||0)>0||reward.amount_label||prizeStreak>0)?`
      <div class="gk-prize-row">
        <div class="gk-prize">
          ${icon('points')}<b>${formatNumber(reward.points||0)}</b>
          ${reward.amount_label?`<i></i>${Number(reward.hc_minutes)>0?hcMinHtml(reward.hc_minutes):`${icon('cash')}<b>${safeText(reward.amount_label)}</b>`}`:''}
          ${prizeStreak>0?`<i></i>${icon('streak')}<b>+${formatNumber(prizeStreak)}</b>`:''}
        </div>
      </div>`:'';

    /* Three icons instead of a paragraph, and only while there is nothing to
       do — mid-run the key itself is the instruction. */
    const steps=(!run&&cool<=0&&used<limit)?`
      <ol class="gk-steps">
        <li>${icon('record')}<b>${listenSeconds}s</b><span>${t('gk_step_listen','Finish a song')}</span></li>
        <li>${icon('gift')}<b>+1</b><span>${run?.ad_required?'Watch ad · reveal':'Reveal a piece'}</span></li>
        <li>${icon('points')}<b>${total}/${total}</b><span>${t('gk_step_claim','Claim the code')}</span></li>
      </ol>`:'';

    let action;
    if(ready){
      action=`<div class="gk-full" id="gkFull">${safeText(run.code||'')}</div>
        <button class="hcq-submit" id="gkClaim">${t('claim_reward','Claim reward')}</button>
        <button class="hq-cancel" id="gkCancel" type="button">${t('cancel','Cancel')}</button>`;
    } else if(run){
      const can=eligible>0;
      action=`<button class="gk-go" id="gkGo">
          ${icon('record')}<b>${can?(run.ad_required?'Watch ad · reveal':'Reveal fragment'):t('listen_one_song','Listen to one song')}</b>
          <em>${can?`×${eligible}`:`${listenSeconds}s`}</em>
        </button>
        <p class="gk-hint">${t('get_code_hint','Every fragment needs a different song, fully listened.')}</p>
        ${Number(run.expires_in||0)>0?`<p class="gk-line" id="gkExpiry">${humanTime(run.expires_in)}</p>`:''}
        <button class="hq-cancel" id="gkCancel" type="button">${t('cancel','Cancel')}</button>`;
    } else if(used>=limit){
      action=`<div class="gk-off">${icon('check')}<b>${t('keys_done_today','That is every key for today.')}</b></div>`;
    } else if(cool>0){
      action=`<button class="gk-go" id="gkStart" disabled>
          ${icon('lock')}<b>${t('cooling','Cooling down')}</b><em id="gkCool">${humanTime(cool)}</em></button>`;
    } else {
      action=`<button class="gk-go" id="gkStart">
          ${icon('record')}<b>${t('get_code','Get Code')}</b><em>${used}/${limit}</em></button>
        <p class="gk-hint">${t('get_code_hint','Every fragment needs a different song, fully listened.')}</p>`;
    }

    body.innerHTML=key+action+prize+steps;

    // One ticker for whichever countdown this screen is showing.
    const cooling=cool>0&&!run,expiring=!!run&&Number(run.expires_in||0)>0;
    if(cooling||expiring){
      let left=cooling?cool:Number(run.expires_in||0);
      const cell=$(cooling?'#gkCool':'#gkExpiry');
      gkTimer=setInterval(()=>{
        left-=1;
        if(left<=0){gkStop();loadGetCode(body);return;}
        if(cell)cell.textContent=humanTime(left);
      },1000);
    }

    const start=$('#gkStart');
    if(start)start.onclick=async()=>{
      start.disabled=true;
      try{ renderGetCode(body,await api('get-code',{method:'POST',body:{operation:'start'}})); }
      catch(error){toast(error.message,'error');start.disabled=false;}
    };

    const go=$('#gkGo');
    if(go&&run&&!(Number(d.eligible||0)>0))go.onclick=()=>{
      // Nothing to reveal yet: play a song this key has NOT used (each fragment
      // needs a different track), and come back when it has finished.
      const used=new Set((run.slots||[]).map(s=>String(s.track_id||'')).filter(Boolean));
      let i=state.tracks.findIndex((tr,ix)=>ix!==state.index&&!used.has(String(tr.track_id)));
      if(i<0)i=state.tracks.findIndex(tr=>!used.has(String(tr.track_id)));
      closeModal();navigate('player');
      if(i>=0){selectTrack(i,true);toast(t('gk_listen_now','Listen to the end, then reveal your fragment.'));}
      else toast(t('gk_need_new_song','Pick a song you have not used for this key.'),'error');
    };
    else if(go)go.onclick=async()=>{
      go.disabled=true;
      try{
        const r=await window.HearnifyAds.earn('get-code',{operation:'reveal',placement:'get_code'});
        if(r?.ads_exhausted||r?.ads_cooldown){toast(r.msg||t('no_ads','No reward ads available right now.'),'error');go.disabled=false;return;}
        try{tg&&tg.HapticFeedback&&tg.HapticFeedback.notificationOccurred('success');}catch(_){}
        renderGetCode(body,r);
      }catch(error){toast(error.message,'error');go.disabled=false;}
    };

    const claim=$('#gkClaim');
    if(claim)claim.onclick=async()=>{
      claim.disabled=true;
      try{
        const r=await api('get-code',{method:'POST',body:{operation:'claim',code:(run&&run.code)||''}});
        if(Number(r&&r.points_awarded)>0)floatReward(`+${formatNumber(r.points_awarded)}`);
        // A code can also pay spendable streak. Saying so matters: streak is
        // what moves a payout up the queue, so it is not a footnote.
        const gained=Number(r&&r.streak_awarded)||0;
        if(gained>0){setTimeout(()=>floatReward(`+${gained} 🔥`),420);}
        toast(gained>0
          ? t('key_claimed_streak','Sound Key claimed. +{n} streak.').replace('{n}',String(gained))
          : t('key_claimed','Sound Key claimed.'));
        renderGetCode(body,r);
        paintBootstrap(await api('bootstrap'));
      }catch(error){toast(error.message,'error');claim.disabled=false;}
    };

    const cancel=$('#gkCancel');
    if(cancel)cancel.onclick=async()=>{
      cancel.disabled=true;
      try{ renderGetCode(body,await api('get-code',{method:'POST',body:{operation:'cancel'}})); }
      catch(error){toast(error.message,'error');cancel.disabled=false;}
    };

    const full=$('#gkFull');
    if(full)full.onclick=()=>{
      try{navigator.clipboard.writeText(full.textContent.trim());toast(t('copied','Copied.'));}catch(_){}
    };
  }


  /* ==================================================================
   * TRICKS & BOOST — admin-written guides.
   *
   * Same data model and the same two-level shape as Learnify's: a list of
   * cards, each of which is either a POST (blocks rendered in order) or a
   * LINK that opens straight away. Rendering a link card as an empty post
   * is the dead end that feature was built to fix, so card_mode is
   * honoured on the CARD, before any panel opens.
   * ================================================================== */
  let TRICKS=[];
  const TRICK_SEEN='hearnify_tricks_seen';
  function trickSeen(){ try{return JSON.parse(localStorage.getItem(TRICK_SEEN)||'{}')||{};}catch(_){return {};} }
  function trickStamp(rows){
    try{
      const map={};rows.forEach(r=>{map[r.id]=String(r.stamp||'');});
      localStorage.setItem(TRICK_SEEN,JSON.stringify(map));
    }catch(_){}
  }
  async function loadTricks(body){
    try{
      const d=await api('tricks');
      if(d&&d.enabled===false){
        body.innerHTML=`<div class="gk-off">${icon('lock')}<b>${t('tricks_off','Tricks are closed right now.')}</b></div>`;
        return;
      }
      TRICKS=(d&&(d.items||d.tricks||d.rows))||[];
      renderTricks(body);
    }catch(error){
      body.innerHTML=`<div class="gk-off">${icon('info')}<b>${t('tricks_none','Nothing here yet.')}</b><small>${safeText(error.message||'')}</small></div>`;
    }
  }
  function renderTricks(body){
    const seen=trickSeen();
    body.innerHTML=TRICKS.length?`<div class="tk-list">${TRICKS.map((r,i)=>{
      const link=r.card_mode==='link'&&r.link_url;
      const fresh=String(seen[r.id]||'')!==String(r.stamp||'');
      const tag=link?'a':'button';
      const attrs=link?`href="${safeText(r.link_url)}" target="_blank" rel="noopener"`:`type="button" data-trick="${i}"`;
      return `<${tag} class="tk-card${fresh?' is-new':''}" ${attrs}>
        <span class="tk-art" aria-hidden="true">${icon('boost')}</span>
        <span class="tk-copy"><b>${safeText(r.title||'Trick')}${r.source==='learnify'?'<em class="tk-src">Learnify</em>':''}</b><small>${safeText(r.short_desc||'')}</small></span>
        <i class="tk-go" aria-hidden="true">${link?'↗':'›'}</i>
      </${tag}>`;
    }).join('')}</div>`:`<div class="gk-off">${icon('info')}<b>${t('tricks_none','Nothing here yet.')}</b></div>`;

    $$('[data-trick]',body).forEach(btn=>btn.onclick=()=>openTrick(TRICKS[Number(btn.dataset.trick)]));
    // The dot retires the moment the list has been read, and a later edit
    // moves the stamp again, so an UPDATED card lights up like a new one.
    trickStamp(TRICKS);
    $$('[data-dot="tricks"]').forEach(el=>{el.hidden=true;});
  }
  function trickBlock(b){
    const src=v=>safeText(String(v||''));
    switch(b&&b.type){
      case 'heading': return `<h3 class="tk-h">${safeText(b.text)}</h3>`;
      case 'text':    return `<p class="tk-p">${safeText(b.text)}</p>`;
      case 'image':   return `<img class="tk-media" src="${src(b.src)}" alt="" loading="lazy" onerror="this.remove()">`;
      // muted is REQUIRED alongside autoplay — every mobile browser refuses an
      // unmuted autoplay, and the video would simply never start.
      case 'video':   return `<div class="tk-vid"><video class="tk-media" src="${src(b.src)}" playsinline preload="metadata"${b.autoplay?' autoplay muted':''}${b.loop?' loop':''}${b.controls?' controls':''}></video>
        <a class="tk-vid-alt" href="${src(b.src)}" target="_blank" rel="noopener">${t('open_the_video','Open the video')}</a></div>`;
      case 'button':  return b.href?`<a class="hcq-submit tk-btn" href="${src(b.href)}" target="_blank" rel="noopener">${safeText(b.text||'Open')}</a>`:'';
      default: return '';
    }
  }
  function openTrick(row){
    if(!row)return;
    openModal('trick-post');
    const body=$('#sheetBody'),title=$('#sheetTitle'),eyebrow=$('#sheetEyebrow');
    title.textContent=row.title||'Trick';eyebrow.textContent=t('play_smarter','PLAY SMARTER');
    const html=(row.blocks||[]).map(trickBlock).join('');
    body.innerHTML=`<article class="tk-post">${html||`<div class="gk-off">${icon('info')}<b>${t('tricks_none','Nothing here yet.')}</b></div>`}</article>`;
  }

  /* ==================================================================
   * MAINTENANCE EDGE STRIP — only an admin in demo mode ever sees this.
   *
   * Pinned to the right edge and rotated, so it never covers a control:
   * the app underneath stays completely usable, which is the whole point
   * of letting an admin through the gate in the first place.
   * ================================================================== */
  function paintMaintenanceEdge(){
    const m=boot.maintenance;
    if(!boot.admin_demo||!m||!m.active)return;
    if($('#hfMaintEdge'))return;
    const label=m.kind==='coming_soon'?t('coming_soon','COMING SOON')
      :m.kind==='scheduled'?t('maintenance_soon','MAINTENANCE SOON')
      :t('maintenance_on','MAINTENANCE');
    const strip=document.createElement('div');
    // The operator picks the side on the dashboard's Access screen; the left
    // is only sensible where Telegram is not already drawing its own control.
    const side=String(m.edge||'right')==='left'?'on-left':'on-right';
    strip.id='hfMaintEdge';strip.className=`hf-maint-edge ${side} ${safeText(m.kind||'maintenance')}`;
    strip.setAttribute('role','status');
    strip.innerHTML=`<span>${label}</span><i>${t('admin_view','ADMIN VIEW')}</i>`;
    if(m.message)strip.title=String(m.message);
    const shell=$('#app');if(shell)shell.append(strip);
  }

  /* ==================================================================
   * AD-BLOCK / DNS SCREEN.
   *
   * The DECISION is not made here. shared/adblock-guard.php probes our
   * real ad hosts plus a control on our own origin, posts what it saw,
   * and the SERVER scores it — so a device that is merely offline is
   * never locked out, and a patched client cannot talk its way past a
   * verdict. This function only draws the answer.
   * ================================================================== */
  function paintAdBlock(info){
    const dns=(info&&info.dns)||{},v4=(dns.ipv4||[]);
    const tg=window.Telegram&&window.Telegram.WebApp&&window.Telegram.WebApp.initDataUnsafe;
    const hints=[window.__waizAdGuard?.locale_hint,tg?.user?.language_code,document.documentElement?.lang,navigator.language,...(navigator.languages||[])].filter(Boolean).map(x=>String(x).toLowerCase());
    let lang='en';
    for(const hint of hints){if(/^(id|in)(-|$)/.test(hint)){lang='id';break;}if(/^th(-|$)/.test(hint)){lang='th';break;}if(/^(tl|fil)(-|$)|-ph$/.test(hint)){lang='tl';break;}}
    const os=/android/i.test(navigator.userAgent||'')?'android':'ios';
    const copy={
      en:{title:'Ad providers unavailable',body:'Two supported ad providers could not be reached, so Hearnify cannot confirm rewards yet. Check your connection and network filters, then retry.',android:'Android',ios:'iPhone / iPad',a1:'Settings → Network & internet → Private DNS → provider hostname.',a2:'Enter this hostname and save:',i1:'Settings → Wi-Fi → ⓘ → Configure DNS → Manual.',i2:'Replace the DNS servers with these, then save:',restart:'Force close Telegram, reopen it, then check.',retry:'Check again',checking:'Checking…'},
      id:{title:'Layanan iklan tidak terjangkau',body:'Dua penyedia iklan yang didukung tidak dapat dijangkau, jadi Hearnify belum dapat mengonfirmasi reward. Periksa koneksi dan filter jaringan, lalu coba lagi.',android:'Android',ios:'iPhone / iPad',a1:'Setelan → Jaringan & internet → DNS Pribadi → nama host penyedia.',a2:'Masukkan nama host ini lalu simpan:',i1:'Pengaturan → Wi-Fi → ⓘ → Konfigurasi DNS → Manual.',i2:'Ganti server DNS dengan alamat ini lalu simpan:',restart:'Tutup paksa Telegram, buka lagi, lalu periksa.',retry:'Periksa lagi',checking:'Memeriksa…'},
      th:{title:'เข้าไม่ถึงผู้ให้บริการโฆษณา',body:'ไม่สามารถเชื่อมต่อผู้ให้บริการโฆษณาที่รองรับสองรายได้ จึงยังยืนยันรางวัลใน Hearnify ไม่ได้ โปรดตรวจสอบการเชื่อมต่อและตัวกรองเครือข่าย แล้วลองอีกครั้ง',android:'Android',ios:'iPhone / iPad',a1:'การตั้งค่า → เครือข่ายและอินเทอร์เน็ต → Private DNS → ชื่อโฮสต์ผู้ให้บริการ',a2:'กรอกชื่อโฮสต์นี้แล้วบันทึก:',i1:'การตั้งค่า → Wi-Fi → ⓘ → Configure DNS → Manual',i2:'เปลี่ยน DNS เป็นค่านี้แล้วบันทึก:',restart:'ปิด Telegram ให้สนิท เปิดใหม่ แล้วตรวจสอบ',retry:'ตรวจสอบอีกครั้ง',checking:'กำลังตรวจสอบ…'},
      tl:{title:'Hindi maabot ang ad providers',body:'Hindi maabot ang dalawang supported ad provider kaya hindi pa makumpirma ng Hearnify ang rewards. Suriin ang koneksyon at network filters, saka subukan ulit.',android:'Android',ios:'iPhone / iPad',a1:'Settings → Network & internet → Private DNS → provider hostname.',a2:'Ilagay ang hostname na ito at i-save:',i1:'Settings → Wi-Fi → ⓘ → Configure DNS → Manual.',i2:'Palitan ang DNS servers ng mga ito at i-save:',restart:'I-force close ang Telegram, buksan muli, saka subukan.',retry:'Subukan muli',checking:'Sinusuri…'}
    }[lang];
    let device=os;
    let box=$('#hfAdBlock');
    if(!box){
      box=document.createElement('div');
      box.id='hfAdBlock';box.className='hf-adblock';
      box.setAttribute('role','alertdialog');box.setAttribute('aria-modal','true');
      document.body.append(box);
    }
    const render=()=>{
      const android=device==='android';
      box.innerHTML=`<div class="hf-ab-card"><span class="hf-ab-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3l7.5 3.2v5.1c0 4.4-3 8.4-7.5 9.7-4.5-1.3-7.5-5.3-7.5-9.7V6.2z"/><path d="M8.6 8.6l6.8 6.8M15.4 8.6l-6.8 6.8"/></svg></span>
        <h2>${safeText(copy.title)}</h2><p>${safeText(copy.body)}</p>
        <div class="hf-ab-tabs" role="tablist" aria-label="Device type"><button type="button" data-hf-os="android" role="tab" aria-selected="${android}">${copy.android}</button><button type="button" data-hf-os="ios" role="tab" aria-selected="${!android}">${copy.ios}</button></div>
        <ol class="hf-ab-steps"><li><span>1</span>${android?copy.a1:copy.i1}</li><li><span>2</span>${android?copy.a2:copy.i2}<br><code>${android?safeText(dns.android_hostname||'dns.google'):v4.slice(0,2).map(safeText).join(' · ')}</code></li><li><span>3</span>${copy.restart}</li></ol>
        <button class="hcq-submit" id="hfAbRetry" type="button">${copy.retry}</button></div>`;
      box.querySelectorAll('[data-hf-os]').forEach(button=>button.onclick=()=>{device=button.dataset.hfOs;render();});
      const retry=$('#hfAbRetry');if(retry)retry.onclick=()=>{retry.disabled=true;retry.textContent=copy.checking;Promise.resolve(window.WaizAdGuard&&window.WaizAdGuard.check()).finally(()=>{if(retry.isConnected){retry.disabled=false;retry.textContent=copy.retry;}});};
    };
    render();
    box.hidden=false;
    document.body.classList.add('is-adblocked');
    try{audio.pause();}catch(_){}
  }
  function clearAdBlock(){
    const box=$('#hfAdBlock');if(box)box.hidden=true;
    document.body.classList.remove('is-adblocked');
  }
  function bindAdGuard(){
    if(window.__waizAdGuard) window.__waizAdGuard.headers = identityHeaders;
    // 2026-11-18: the shared guard reports when supported ad providers cannot
    // be reached; its screen offers connection checks and a live re-check.
    // Hearnify only pauses the music while the screen is up.
    try{window.WaizAdGuard&&window.WaizAdGuard.start(window.__waizAdGuard);}catch(_){}
    window.addEventListener('waiz-adguard',event=>{
      const detail=(event&&event.detail)||{};
      if(detail.state==='blocked'){
        clearAdBlock();document.body.classList.add('is-adblocked');try{audio.pause();}catch(_){}
      }else clearAdBlock();
    });
  }

  function bindEvents() {
    $('#viewBack')?.addEventListener('click', navigateBack);
    $$('[data-view-target]').forEach(button => button.addEventListener('click', () => { if (button.dataset.rankBoard) state.rankBoard = button.dataset.rankBoard; navigate(button.dataset.viewTarget); }));
    $('#dailyLoginClaim')?.addEventListener('click', event => { if (event.currentTarget.dataset.taskClaim) claimTask(event.currentTarget); });
    $$('[data-open]').forEach(button => button.addEventListener('click', () => openModal(button.dataset.open)));
    $$('[data-close-modal]').forEach(button => button.addEventListener('click', closeModal));
    $('#sheetBack')?.addEventListener('click', modalBack);
    $('#playButton')?.addEventListener('click', togglePlayback); $('#listenRing')?.addEventListener('click', claimReward);
    $('#favoriteButton')?.addEventListener('click',()=>toggleFavorite()); $('#playlistButton')?.addEventListener('click',()=>openModal('playlist'));
    $('#previousButton')?.addEventListener('click', () => skipTrack(-1));
    $('#nextButton')?.addEventListener('click', () => skipTrack(1));
    $('#inviteOrbitButton')?.addEventListener('click',()=>openModal('invite'));
    $('#shuffleButton')?.addEventListener('click',event=>{state.shuffle=!state.shuffle;event.currentTarget.classList.toggle('active',state.shuffle);event.currentTarget.setAttribute('aria-pressed',String(state.shuffle));toast(state.shuffle?'Shuffle on \u2014 next tracks play in random order.':'Shuffle off.');});
    $('#queueButton')?.addEventListener('click',()=>openModal('queue'));
    $('#boostButton')?.addEventListener('click',()=>openModal('boost'));
    $('#songEnergyAdd')?.addEventListener('click',()=>openModal('energy'));
    
    $('#seasonChip')?.addEventListener('click',()=>openModal('season-task'));
    $('#searchForm')?.addEventListener('submit', event => { event.preventDefault(); const query=$('#searchInput').value.trim();loadTracks(query);if(query)navigate('discover'); });
    $$('.filter-row [data-genre]').forEach(button=>button.addEventListener('click',()=>{$$('.filter-row [data-genre]').forEach(item=>item.classList.remove('active'));button.classList.add('active');$('#searchInput').value='';loadTracks('',button.dataset.genre);}));
    $$('[data-library-tab]').forEach(button=>button.addEventListener('click',()=>{state.libraryTab=button.dataset.libraryTab;renderLibrary();}));
    $('#createPlaylistButton')?.addEventListener('click',createPlaylist);
    $('#inviteButton')?.addEventListener('click',()=>openModal('invite'));
    audio.addEventListener('play',()=>{if(claimGateActive()){audio.pause();claimGateNudge();return;}setPlayIcon(true);}); audio.addEventListener('pause',()=>setPlayIcon(false));
    audio.addEventListener('waiting',()=>{state.buffering=true;updateRing(state.session);}); audio.addEventListener('playing',()=>{state.buffering=false;state.failedTracks=0;});
    audio.addEventListener('timeupdate',()=>{const percent=audio.duration?audio.currentTime/audio.duration*100:0;$('#seekBar').value=percent;$('#seekBar').style.setProperty('--seek',`${percent}%`);$('#currentTime').textContent=formatTime(audio.currentTime);});
    audio.addEventListener('loadedmetadata',()=>$('#duration').textContent=formatTime(audio.duration)); audio.addEventListener('ended',()=>skipTrack(1));
    audio.addEventListener('error',()=>{state.buffering=true;const now=Date.now(),shouldSkip=state.wantsPlayback;if(!shouldSkip){$('#playerStatus').textContent='This track is unavailable. Choose another track.';return;}state.failedTracks++;if(state.failedTracks>=Math.max(1,state.tracks.length)){state.wantsPlayback=false;stopHeartbeat();setPlayIcon(false);$('#playerStatus').textContent='No playable tracks are available in this list.';toast('This list has no playable tracks right now.','error');return;}if(now-state.audioErrorAt>600){state.audioErrorAt=now;toast('Track unavailable. Trying the next one.','error');setTimeout(()=>{if(state.wantsPlayback&&audio.error)skipTrack(1);},250);}});
    $('#seekBar')?.addEventListener('input',event=>{if(audio.duration)audio.currentTime=audio.duration*Number(event.target.value)/100;});
    document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='hidden')sendHeartbeat();}); window.addEventListener('offline',()=>toast('You are offline. Listening rewards are paused.','error'));
  }

  /* Settings › Money sign (2026-11-26): Auto (the country's currency) or a picked one, shown on the balances. */
  function moneySection() {
    const money = state.data?.money || {};
    const choices = Array.isArray(money.choices) ? money.choices : [];
    if (!choices.length) return '';
    const own = choices[0] || {};
    // Drawn flags (CSS, not emoji: Windows has no flag emoji); any other currency shows its sign in a badge instead.
    const FLAGS = new Set(['eu','gb','id','in','jp','kh','ph','th','tr','us','vn']);
    const mark = (flag, symbol) => FLAGS.has(flag) ? `<span class="wz-flag wz-flag-${safeText(flag)}" aria-hidden="true"></span>` : `<span class="money-sym" aria-hidden="true" data-no-i18n>${safeText(symbol || '¤')}</span>`;
    const chip = (code, flag, symbol, label, sub, on, title) => `<button type="button" class="money-chip${on ? ' on' : ''}" data-money="${safeText(code)}" role="radio" aria-checked="${on}" title="${safeText(title || label)}">${mark(flag, symbol)}<span><b data-no-i18n>${safeText(label)}</b><small data-no-i18n>${safeText(sub)}</small></span></button>`;
    return `<h4 class="money-h">${safeText(t('money_sign', 'Money sign'))}</h4>
      <div class="money-picker" role="radiogroup" aria-label="${safeText(t('money_sign', 'Money sign'))}">${chip('', own.flag_cc, own.symbol, t('money_auto', 'Auto'), `${own.symbol || ''} ${own.code || ''}`, !money.pick, own.name)}${choices.map(c => chip(c.code, c.flag_cc, c.symbol, `${c.symbol} ${c.code}`, c.name, money.pick === c.code, c.name)).join('')}</div>
      <p class="lang-note">${safeText(t('money_note', 'Changes how your balances are shown — the value stays the same. Withdrawals are paid in your payout method’s currency.'))}</p>`;
  }

  /* The announcement popup (Dashboard › Popup Studio). Since 2026-11-26 the shared renderer draws it
     (shared/popup-studio.js): it waits for the loading screen and the Join gate, plays the admin's entrance/exit
     animation, modal effect, burst and button effects, and pauses the music while one of its videos plays with sound.
     Once per session per version, as before. */
  function showCompanyPopup() {
    const popup = boot.popup;
    if (!popup?.enabled || !window.WaizPopup || document.querySelector('.hf-company-popup, dialog.wpf')) return;
    if (![...(popup.layout_mobile || []), ...(popup.layout_desktop || [])].length) return;
    const seen = `hearnify_popup_${popup.version}`;
    try { if (sessionStorage.getItem('hearnify_popup_seen') === seen) return; } catch (_) {}
    let resumeMusic = null;
    const music = playing => {
      if (playing && !resumeMusic && typeof pauseForAd === 'function') resumeMusic = pauseForAd();
      else if (!playing && resumeMusic) { resumeMusic(); resumeMusic = null; }
    };
    window.WaizPopup.show({ version: popup.version, title: popup.title || 'Announcement', mobile: popup.layout_mobile || [],
      desktop: popup.layout_desktop || [], fx: popup.fx || {}, base: popup.base || '' }, {
      onVideo: music,
      onClose: () => { music(false); try { sessionStorage.setItem('hearnify_popup_seen', seen); } catch (_) {} },
    });
  }

  async function init() {
    // Bound before the first paint so even the splash-screen buttons respond.
    applyTheme(document.documentElement.dataset.theme,false);initTelegram(); bindEvents(); Tactile.bind(); bindAdGuard(); paintMaintenanceEdge();
    try {
      const signedIn = await authenticate();
      // The read-ahead leaves first, so the home's own reads share its one
      // request instead of racing it with requests of their own.
      const warm = warmUp();
      paintBootstrap(signedIn);
      // Neither library nor catalogue depends on the other. Serial startup
      // doubled the wait and left the player without songs unnecessarily.
      await Promise.allSettled([loadLibrary(), loadTracks(), warm]);
    }
    catch (error) {
      bootFailed=true;clearTimeout(splashWatchdog);
      const splash=$('#loadingScreen'),message=splash?.querySelector('p');
      if(splash){splash.classList.add('boot-error');splash.setAttribute('role','alert');}
      if(message)message.textContent=`Hearnify could not finish loading. ${error.message}`;
      const retry=document.createElement('button');
      retry.type='button';retry.className='hf-boot-retry';
      retry.textContent=new URLSearchParams(location.search).get('demo')==='1'?'Retry demo':'Try again';
      retry.onclick=()=>location.reload();
      splash?.querySelector('.hf-splash-content')?.append(retry);
      if(boot.demo_url&&new URLSearchParams(location.search).get('demo')!=='1'){
        const link=document.createElement('a');link.className='hf-demo-link';link.href=boot.demo_url;
        link.textContent='Open local demo without Telegram';splash?.querySelector('.hf-splash-content')?.append(link);
      }
      return;
    }
    clearTimeout(splashWatchdog);
    finishLoading();
    await window.WaizSocial.mount({app:'hearnify',request:(operation,task_key)=>api('social',{method:'POST',body:{operation,task_key}}),onRefresh:()=>api('bootstrap').then(paintBootstrap)});
    setInterval(() => { if (!document.hidden) api('bootstrap').then(paintBootstrap).catch(()=>{}); }, 60000);
      setTimeout(() => {showCompanyPopup();setTimeout(maybeWelcomeGift,900);setTimeout(startCashTicker,2600);setTimeout(refreshDots,1200);setInterval(refreshDots,90000);},1200);
    if ('serviceWorker' in navigator && location.protocol === 'https:') navigator.serviceWorker.register(`${boot.base}/sw.js`).catch(() => {});
  }
  /* The one bridge assets/js/pulse.js uses — Pulse, the Gift drop and the
     Rooms / Pulse ranking boards. Everything money-related still goes
     through the server; this only shares the app's own helpers. */
  document.addEventListener('waiz:bonus-complete',()=>{
    if (activeModalType==='daily-task'||activeModalType==='season-task') openModal(activeModalType,{back:true});
  });
  document.addEventListener('waiz:points-hold-change',()=>{
    if(activeModalType==='redeem'||activeModalType==='wallet')openModal(activeModalType,{back:true});
  });
  window.HearnifyApp = Object.freeze({
    api, toast, icon, formatNumber, safeText, rewardAmount, waizCompact, t,
    openModal, closeModal, navigate, paintBootstrap,
    refresh: () => api('bootstrap').then(paintBootstrap),
    get data() { return state.data; },
    get modalOpen() { return Boolean(activeModalType); },
    get adBusy() { return adBusy || earnBusy; },
    pauseMusic: () => { try { pauseCurrent(); } catch (_) {} },
    rankAvatar, rankPrize, rankOrdinal, rankChampions, rankSkeleton, startRankClock,
    reloadRanking: () => loadRanking(true),
    get currentView() { return state.currentView || 'home'; },
    paintDeck: () => paintDeck(),
    showRankPrizes,
    haptic: (kind) => { try { kind === 'light' || kind === 'medium' || kind === 'heavy' ? tg?.HapticFeedback?.impactOccurred(kind) : tg?.HapticFeedback?.notificationOccurred(kind); } catch (_) {} },
    sfxOn: () => Tactile.enabled(),
  });
  init();
})();

/* Opened from the Sunday ranking pictures' "Open Rank" (startapp=rankings, 2026-11-29): the Rankings tab opens once the
   loading screen is gone and no pop-up (the Join gate, a gift) is open — it waits for them, up to 3 minutes. */
(() => {
  let sp = '';
  try { sp = String(window.Telegram?.WebApp?.initDataUnsafe?.start_param || ''); } catch (_) {}
  if (!sp) { try { sp = new URLSearchParams(location.hash.replace(/^#/, '')).get('tgWebAppStartParam') || new URLSearchParams(location.search).get('tgWebAppStartParam') || ''; } catch (_) {} }
  if (sp.toLowerCase() !== 'rankings') return;
  try { if (sessionStorage.getItem('hf-rank-start') === '1') return; sessionStorage.setItem('hf-rank-start', '1'); } catch (_) {}
  let tries = 0;
  (function wait() {
    const booting = document.querySelector('#loadingScreen:not(.done)');
    const blocked = [...document.querySelectorAll('dialog[open]')].some((d) => !d.classList.contains('wpf'));
    const tour = !!(window.WaizTour && window.WaizTour.running && window.WaizTour.running());
    const btn = document.querySelector('[data-view-target="rank"]');
    if (!booting && !blocked && !tour && btn) { btn.click(); return; }
    if (++tries < 720) setTimeout(wait, 250);
  })();
})();

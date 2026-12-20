<?php
/**
 * Learnify (new) — the home screen.
 *
 * Rebuilt from the screenshots of the old app. Two rules shaped every line:
 *
 *  1. THE SAME PLACES. Get Code, Invite and Bonus down the left; Ranking,
 *     Tricks and 1v1 down the right; Reviewer, Rank and Daily along the bottom;
 *     EARN in the middle with two arrows pointing into it. A player who has
 *     used the old app reaches for a thing and finds it where it was.
 *
 *  2. ICONS, NOT PARAGRAPHS. Every control is art plus one short label. The
 *     screen fits without scrolling on a phone, which is the whole point.
 *
 * Everything below is rendered by the server. The client adds motion, opens
 * sheets and refreshes numbers — it never has to build the screen.
 */
declare(strict_types=1);
/* Anything posting an action to this app's index.php — the standalone pages
   (exam.php, get_code.php …), bots, or old links to learnify/index.php once this
   folder becomes learnify/ — reaches the handler that owns those actions. */
if (isset($_POST['action'])) { require __DIR__ . '/legacy.php'; exit; }
require __DIR__ . '/bootstrap.php';
/* Browser door (2026-11-14): outside Telegram this address leads to the Learnify website, learnify.waizearn.com.
   Telegram launches, signed-in players, posts and local copies are never redirected (shared/site-door.php). */
require_once dirname(__DIR__) . '/shared/site-door.php';
waizSiteDoorRedirect('learnify', $NL_UID > 0);

/* Ads: the same runtime the old app uses, so the DNS/ad-block gate, the
   Monetag SDK and the rewarded-ad zone all behave identically here. A signed-in
   admin is ad-free and is never gated. */
$NL_AD_PAGE = $NL_BOOT['signed_in'] ? 'main_user' : 'main_guest';

/* Icon set: the operator asked to keep Learnify's own icons, so these are the
   original files, not new art. label => [icon, sheet id, unread dot]. */
/* The last column is the attention-dot RULE, not a flag: screens.js lights a dot
   only when get_notification_counts says so — the old app's applyAttentionDots()
   rules. A hard-coded "true" was a red dot a player could never clear. */
/* Signal Lab (2026-11-11): the radial home became a tool rail, an activity
   panel and a dock. Every destination the old ring opened is still one tap
   away: Bonus is the header bell, Quiz / Exam / 1v1 are the activity tabs,
   Daily Mission and the Weekly Task are rows, the rest sit in More. */
$NL_RAIL = [
    ['Reviewer', 'reviewer.webp',     'sheetReviewer', ''],
    ['Get Code', 'getcode.webp',      'sheetGetCode',  'waiz_code_token'],
    ['Invite',   'invite.webp',       'sheetInvite',   ''],
    ['Rankings', 'ranking.webp',      'sheetRanking',  ''],
];
/* The quiz card shows the dashboard's own Take Quiz settings, as Play & Earn does. */
$slTq = function_exists('waizTakeQuizSettings') ? waizTakeQuizSettings()
      : ['questions' => 20, 'time_limit' => 12, 'cost' => 1, 'bundle_points' => 50];

$NL_POINTS = (int) ($NL_USER['points'] ?? 0);
$NL_CASH   = (float) ($NL_USER['waiz_cash'] ?? 0);
$NL_NAME   = trim((string) ($NL_USER['username'] ?? '')) ?: 'Guest';
?><!doctype html>
<html lang="<?= nlEsc((string) (function_exists('waizLanguageTable') ? (waizLanguageTable()[nlLang()]['code'] ?? 'en') : 'en')) ?>">
<head>
<meta charset="utf-8">
<?= waizSiteDoorScript('learnify', $NL_UID > 0) ?>
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover,maximum-scale=1,user-scalable=no">
<meta name="color-scheme" content="dark">
<meta name="theme-color" content="#061126">
<meta name="robots" content="noindex,nofollow">
<title>Learnify</title>
<link rel="icon" href="images/learnify-logo.ico">
<link rel="stylesheet" href="../shared/ranking-results.css?v=<?= (int) filemtime(dirname(__DIR__) . '/shared/ranking-results.css') ?>">
<script src="../shared/device-key.js?v=<?= (int) filemtime(dirname(__DIR__) . '/shared/device-key.js') ?>"></script><?php /* invite guard: before any request (2026-11-13) */ ?>
<script defer src="../shared/ranking-results.js?v=<?= (int) filemtime(dirname(__DIR__) . '/shared/ranking-results.js') ?>"></script>
<link rel="stylesheet" href="assets/css/app.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/app.css') ?>">
<link rel="stylesheet" href="assets/css/screens.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/screens.css') ?>">
<link rel="stylesheet" href="assets/css/signal-lab.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/signal-lab.css') ?>">
<?php if (function_exists('lwcOn') && lwcOn()): /* Waiz Cash v2 (2026-11-19) */ ?>
<link rel="stylesheet" href="assets/css/wc2.css?v=<?= (int) @filemtime(__DIR__ . '/assets/css/wc2.css') ?>">
<?php endif ?>
<?php
/* Head ad tags first, exactly as the old shell orders them: the SDK needs to be
   settling before the guard runs, or the guard measures a page that simply has
   not finished loading its ads yet and locks an innocent player. */
if (function_exists('waizRenderHeadAds')) waizRenderHeadAds($NL_AD_PAGE, $NL_USER);

/* `base_path` is how this function is told where its assets live — exactly what
   protected/layout.php does with ['base_path' => '..']. Without it the emitted
   paths are relative to THIS directory, where waiz-tg.js and waiz-monetag.js do
   not exist: both 404'd, window.show_11625724 was never defined, and no
   rewarded ad could fire anywhere in the app.

   Passing it (rather than adding my own <script> tags beside the broken ones)
   matters: hand-added tags left the SDK injected TWICE, which re-initialises
   Monetag and can double-arm its in-app scheduler. */
if (function_exists('waizRenderAdRuntimeConfig')) {
    waizRenderAdRuntimeConfig($NL_AD_PAGE, $NL_USER, ['base_path' => '']);
}
?>
<script>
/* Rewarded videos and sponsor tasks only: every automatic interstitial (AdsGram int-55763 breaks, Monetag's
   in-app scheduler) was retired on 2026-11-04 and its code removed. */
/* Back is owned by the sheet stack in app.js (TG.BackButton → sheetBack). The old
   helper in waiz-tg.js adds its own handler that treats /app/ as home and sends
   Back to /app/index.php, which in Telegram left Learnify instead of returning to
   the previous modal. Marking its navigation as already initialised skips it. */
window.WAIZ_TG_NAV_READY = true;
</script>
<?php
/* One RichAds controller (publisher 1023149, app 8921) comes from the shared
   runtime on every Learnify ad page. Video and playable creatives use its mixed
   auction, with the provider's real completion events. */
?>
<script>
/* The shared guard owns detection, localized help and the server-side gate. */
window.__waizAdGuard = <?= json_encode(waizSharedAdGuardClientConfig(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
window.NL_BOOT = <?= json_encode($NL_BOOT, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script>
/* ── Sign-in starts HERE (2026-10-19) ──────────────────────────────────────
   A player whose session lapsed (Telegram's WebView drops cookies) receives
   this page as a guest. Signing them back in used to wait for screens.js — a
   deferred script at the very end of the page — so on slow mobile data the
   guest screen sat there for seconds and every modal opened meanwhile said
   "Please log in first". It now starts before a single stylesheet, image or
   app script has downloaded; the loading screen stays up and the page reloads
   as the player. window.NL_AUTH is the outcome, and app.js holds every request
   until it is known:
     'none'   nothing to do (already signed in, or not inside Telegram)
     'reload' signed in — the page is reloading as the player
     'failed' Telegram refused (suspended, invalid) — the guest view stays */
(function () {
  var B = window.NL_BOOT || {};
  var tg = window.Telegram && window.Telegram.WebApp;
  var init = tg && tg.initData ? String(tg.initData) : '';
  if (B.signed_in || !init || !window.fetch || !window.FormData) { window.NL_AUTH = Promise.resolve('none'); return; }
  // At most one reload a minute: a browser that refuses the cookie would
  // otherwise reload forever.
  var KEY = 'nl_auth_reload', last = 0;
  try { last = Number(sessionStorage.getItem(KEY) || 0); } catch (e) {}
  var unsafe = tg.initDataUnsafe || {}, user = unsafe.user || {};
  var post = function (action, extra) {
    var f = new FormData();
    f.append('action', action);
    f.append('csrf_token', B.csrf || '');
    f.append('init_data', init);
    f.append('tg_photo_url', user.photo_url || '');
    for (var k in (extra || {})) f.append(k, extra[k]);
    // A connection that never answers must not hold the app: 15 s, then the
    // app carries on and signs in again on the first refused request.
    var ctl = window.AbortController ? new AbortController() : null;
    if (ctl) setTimeout(function () { ctl.abort(); }, 15000);
    return fetch('legacy.php', { method: 'POST', body: f, credentials: 'same-origin', cache: 'no-store', signal: ctl ? ctl.signal : undefined })
      .then(function (r) { return r.json(); }).catch(function () { return null; });
  };
  window.NL_AUTH = post('telegram_auth').then(function (j) {
    // No account for this Telegram id yet: create it, exactly as before.
    return j && j.ok ? j : post('telegram_register', { ref_code: unsafe.start_param || '' });
  }).then(function (j) {
    // One account per device (2026-11-28): a new Telegram account on a phone that already has one is refused — the
    // page then offers to recover the old account (shared/account-recovery.js, started from app.js).
    if (j && j.device_blocked) window.NL_GATE = { device_blocked: true, msg: String(j.msg || '') };
    if (!j || !j.ok || Date.now() - last < 60000) return 'failed';
    try { sessionStorage.setItem(KEY, String(Date.now())); } catch (e) {}
    location.reload();
    return 'reload';
  });
})();
</script>
<script src="<?= nlEsc($NL_BOOT['web_base']) ?>/shared/ui-i18n.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/ui-i18n.js') ?>"></script>
<script src="assets/js/i18n.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/i18n.js') ?>"></script>
<?php require_once dirname(__DIR__) . '/shared/activity-notice-assets.php'; waizRenderActivityNoticeAssets(); ?>
<link rel="stylesheet" href="../shared/social-membership.css?v=<?= (int) filemtime(dirname(__DIR__).'/shared/social-membership.css') ?>">
<script src="../shared/social-membership.js?v=<?= (int) filemtime(dirname(__DIR__).'/shared/social-membership.js') ?>" defer></script>
<?php /* Waiz Chat (2026-11-27): the WaizEarn Chat rooms, live in the app (the header's chat button). */ ?>
<link rel="stylesheet" href="../shared/chat-room.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/chat-room.css') ?>">
<script src="../shared/chat-room.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/chat-room.js') ?>" defer></script>
<link rel="stylesheet" href="../shared/promote-offer.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/promote-offer.css') ?>">
<script src="../shared/promote-offer.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/promote-offer.js') ?>" defer></script>
<?php /* Receipt email + account recovery (2026-11-28): the email sheet a withdrawal opens, Settings › About › Recover my old account. */ ?>
<link rel="stylesheet" href="../shared/account-recovery.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/account-recovery.css') ?>">
<script src="../shared/account-recovery.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/account-recovery.js') ?>" defer></script>
<?php require_once dirname(__DIR__) . '/shared/waiz-motion.php'; waizMotionHead('learnify'); ?>
</head>
<body class="learnify-app sl<?= $NL_BOOT['signed_in'] ? '' : ' is-guest' ?>" data-wc2="<?= function_exists('lwcOn') && lwcOn() ? 'on' : 'off' ?>">
<?php waizMotionIntro('learnify'); ?>

<!-- Boot (Signal Lab): the book scene is #boot's CSS background, so it also sits
     behind the failure card below; the brand and the status are live HTML. The
     bar sweeps until app.js nlBootStep() reports real steps, then it fills. -->
<div id="boot" role="status" aria-label="Loading Learnify">
  <div class="sl-boot-sky" aria-hidden="true"><i>A</i><i>?</i><i>✓</i><i>π</i><i>★</i><i>+1</i><i>∑</i><i>✦</i><i>B</i><i>%</i></div>
  <div class="sl-boot-brand">
    <div class="sl-boot-logo" aria-hidden="true"><i class="ring"></i><i class="ring r2"></i><i class="arc"></i><i class="arc a2"></i>
      <img src="images/learnify-logo-192.webp" alt="" width="76" height="76"></div>
    <b>Learnify</b>
    <span>Learn. Play. Grow.</span>
  </div>
  <div class="sl-boot-panel">
    <b>Loading Learnify…</b>
    <div class="boot-bar"><i></i></div>
    <small data-boot-step aria-live="polite">Getting things ready</small>
  </div>
</div>
<script>
/* Last-resort escape hatch independent of app.js. A failed core script must
   never leave the player behind the logo forever; allow Telegram auth to
   finish (or time out) before exposing the server-rendered home. */
(function () {
  /* 2026-11-06: live served a 404 for assets/js/app.js and every player sat
     behind this logo. Without the runtime the home below cannot work either,
     so revealing it is no rescue: retry the script once from a fresh URL (it
     may only be a failed download or a stale cache), and if the app still has
     not started, say so with a Reload button instead of spinning. */
  var failedShown = false, retried = false;
  function showFailure() {
    if (window.nlBootStep || failedShown) return;
    failedShown = true;
    var boot = document.getElementById('boot');
    if (!boot) return;
    boot.innerHTML = '<div class="boot-fail"><img src="images/learnify-logo-192.webp" alt="" width="56" height="56">'
      + '<b>Learnify could not finish loading.</b><span>Check your connection, then tap Reload.</span>'
      + '<button type="button" onclick="location.reload()">Reload</button></div>';
  }
  window.nlCoreFailed = function () {
    if (window.nlBootStep || retried) { if (!window.nlBootStep) showFailure(); return; }
    retried = true;
    var s = document.createElement('script');
    s.src = 'assets/js/app.js?retry=' + Date.now();
    s.onerror = showFailure;
    document.body.appendChild(s);
    setTimeout(function () { if (!window.nlBootStep) showFailure(); }, 10000);
  };
  function release() {
    var boot = document.getElementById('boot');
    if (!boot) return;
    if (!window.nlBootStep) { window.nlCoreFailed(); return; }   // no runtime: do not reveal a dead home
    boot.classList.add('gone');
    setTimeout(function () { if (boot.parentNode) boot.parentNode.removeChild(boot); }, 500);
  }
  setTimeout(function () {
    var auth = window.NL_AUTH;
    if (!auth || typeof auth.then !== 'function') { release(); return; }
    Promise.race([
      auth.then(function (state) { return state; }, function () { return 'failed'; }),
      new Promise(function (resolve) { setTimeout(function () { resolve('timeout'); }, 15000); })
    ]).then(function (state) {
      if (state === 'reload') setTimeout(release, 15000);
      else release();
    });
  }, 12000);
})();
</script>

<?php $slHero3d = $NL_BOOT['signed_in'] && function_exists('waizHeroObjectEnabled') && waizHeroObjectEnabled();
/* The player's own card replaces the logo (2026-11-12): name, rank badge and @username.
   signal-lab.js swaps in the Telegram first name when Telegram provides one. */
$slTiers = function_exists('getRankTiers') ? getRankTiers() : [];
$slRankI = function_exists('getRankIndexForXp') ? getRankIndexForXp((int) ($NL_USER['xp'] ?? 0)) : 0;
$slRank  = (string) ($slTiers[$slRankI]['name'] ?? 'Beginner');
$slHandle = trim((string) ($NL_USER['username'] ?? ''));
/* Floating prize on the Rankings rail button: this week's LIVE #1 prize, Waiz Cash first — the place prize plus its
   share of the ad pool, so it grows as ads are watched (2026-11-26; it showed the configured prize only). */
$slTop = function_exists('wlrTopPrizeLive') ? wlrTopPrizeLive() : ['wc' => 0.0, 'points' => 0];
$slTopWc = max(0.0, (float) ($slTop['wc'] ?? 0));
$slTopPts = max(0, (int) ($slTop['points'] ?? 0)); ?>
<div id="app" class="sl-app<?= $slHero3d ? ' has-hero3d' : '' ?>">

  <!-- Header: who you are (avatar, name, rank badge, @username) — Telegram's
       safe area is padding on this row, so there is no empty strip above it;
       sound and Bonus (the bell, with its attention dot) on the right. -->
  <header class="sl-head">
    <button class="sl-who" type="button" data-sheet="sheetProfile" aria-label="<?= nlEsc('Profile · ' . $NL_NAME) ?>">
      <span class="sl-avatar"><img class="idbar-avatar" src="<?= nlEsc(nlAvatar($NL_USER['avatar'] ?? '')) ?>" alt="" width="40" height="40"></span>
      <span class="sl-who-tx">
        <b><span class="sl-name" data-sl-name><?= nlEsc($NL_NAME) ?></span><?php if ($NL_BOOT['signed_in']): ?><em class="sl-badge"><?= nlEsc($slRank) ?></em><?php endif ?></b>
        <small data-sl-handle><?= $NL_BOOT['signed_in'] ? nlEsc($slHandle !== '' ? '@' . $slHandle : '#' . ($NL_USER['user_code'] ?? '')) : 'Open from Telegram' ?></small>
      </span>
    </button>
    <button class="sl-tool" type="button" data-waiz-chat="learnify" aria-label="Chat"></button>
    <button class="sl-tool" id="btnSound" type="button" aria-label="Sound">
      <svg viewBox="0 0 24 24"><path d="M11 5 6 9H3v6h3l5 4z"/><path d="M16 9a4 4 0 0 1 0 6"/></svg>
    </button>
    <button class="ibtn" type="button" data-sheet="sheetBonus" aria-label="<?= nlTe('pe.bonus', 'Bonus') ?>">
      <span class="ibtn-art"><img src="images/icons/notification.webp" alt="" width="28" height="28"></span>
      <i class="ibtn-dot" data-dot="bonus" hidden></i>
    </button>
  </header>

  <!-- Account ledger: points gold, BrainPass, cash green — never swapped. -->
  <div class="sl-ledger" role="group" aria-label="Balances">
    <button class="sl-led is-points" type="button" data-sheet="sheetPoints" aria-label="Points">
      <img src="images/icons/point.webp" alt="" width="24" height="24">
      <span><b id="balPoints"><?= number_format($NL_POINTS) ?></b><small>points</small></span>
    </button>
    <i class="sl-sep" aria-hidden="true"></i>
    <button class="sl-led is-energy" type="button" data-sheet="sheetGetBP" aria-label="BrainPass">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13.4 2 4.6 13.2h6l-1.2 8.8 9.8-12.6h-6.1z"/></svg>
      <span><b data-sl-bp><?= $NL_BOOT['signed_in'] ? (int) ($NL_BP['brainpass'] ?? 0) . ' / ' . (int) ($NL_BP['max'] ?? 0) : '–' ?></b><small>BrainPass</small></span>
    </button>
    <i class="sl-sep" aria-hidden="true"></i>
    <button class="sl-led is-cash" type="button" data-sheet="sheetCash" aria-label="Waiz Cash">
      <img src="images/icons/waizcash.webp" alt="" width="24" height="24">
      <span><b id="balCash"><?= nlEsc(nlMoney(nlCashPhp($NL_CASH))) ?></b><small>Waiz Cash</small></span>
    </button>
  </div>

  <!-- RichAds owns rendering and tracking here. Its publisher configuration
       must target #learnify-richads-banner for embedded widget 407509. -->
  <div id="learnify-richads-banner" class="richads-banner" role="complementary" aria-label="Advertisement"></div>

  <div id="learnify-popup-points-home"></div>

  <!-- Real approved payouts, masked. Filled by the client so the first paint
       is never blocked on a second query. -->
  <div class="ticker">
    <span class="ticker-live"><i><sl-halo></sl-halo></i>LIVE</span>
    <?php /* The track is transform-animated, and a transform does not affect
             layout — so as it slid left it painted straight OVER the LIVE badge
             beside it, which is what made the first payout read as two
             overlapping strings. It gets its own clipping window. */ ?>
    <div class="ticker-win">
      <div class="ticker-track" id="tickerTrack">
        <span class="ticker-item"><b>Loading payouts…</b></span>
      </div>
    </div>
  </div>

  <main class="sl-console">
    <!-- Tool rail: original feature art, one organized column. -->
    <nav class="sl-rail" aria-label="Tools">
      <?php foreach ($NL_RAIL as [$label, $icon, $sheet, $dot]): ?>
      <button class="ibtn" type="button" data-sheet="<?= nlEsc($sheet) ?>">
        <span class="ibtn-art"><img src="images/icons/<?= nlEsc($icon) ?>" alt="" width="42" height="42"></span>
        <span class="ibtn-label"><?= nlEsc($label) ?></span>
        <?php if ($dot !== ''): ?><i class="ibtn-dot" data-dot="<?= nlEsc($dot) ?>" hidden></i><?php endif ?>
        <?php if ($sheet === 'sheetGetCode' && $NL_BOOT['signed_in']):
            /* The floating reward: tells a player there is something inside Get
               Code before they open it. Values are the dashboard's own. While the
               60-second cooldown runs, screens.js swaps it for the countdown. */
            $gcf = nlCodeCfg(); ?>
        <span class="gc-float" id="gcFloat" aria-hidden="true">
          <img src="images/icons/point.webp" alt="">+<?= number_format($gcf['reward_points']) ?>
        </span>
        <?php endif ?>
        <?php if ($sheet === 'sheetRanking'): ?><i class="ibtn-wk" data-wk-tag hidden>WEEKLY</i>
        <?php if ($slTopWc > 0 || $slTopPts > 0): ?><span class="sl-float" aria-hidden="true" title="This week's #1 prize" data-sl-prize="<?= $slTopWc > 0 ? 'wc' : 'pts' ?>" data-v="<?= $slTopWc > 0 ? $slTopWc : $slTopPts ?>"><img src="images/icons/<?= $slTopWc > 0 ? 'waizcash' : 'point' ?>.webp" alt="">+<?= $slTopWc > 0 ? nlEsc(rtrim(rtrim(number_format($slTopWc, 2), '0'), '.')) : number_format($slTopPts) ?></span><?php endif ?>
        <?php endif ?>
      </button>
      <?php endforeach ?>
    </nav>

    <section class="sl-main" aria-label="Activities">
      <!-- Choosing a tab only changes the card below; nothing starts until the
           player taps the card's button, which opens the activity's own sheet. -->
      <div class="sl-seg" role="tablist" aria-label="Activity" data-on="quiz">
        <span class="sl-seg-ind" aria-hidden="true"></span>
        <button type="button" role="tab" id="slTabQuiz" aria-controls="slPanelQuiz" aria-selected="true" data-sl-tab="quiz">Quiz</button>
        <button type="button" role="tab" id="slTabExam" aria-controls="slPanelExam" aria-selected="false" tabindex="-1" data-sl-tab="exam">Exam</button>
        <button type="button" role="tab" id="slTabDuel" aria-controls="slPanelDuel" aria-selected="false" tabindex="-1" data-sl-tab="duel">1v1</button>
      </div>

      <div class="sl-stage">
        <article class="sl-hero" id="slPanelQuiz" role="tabpanel" aria-labelledby="slTabQuiz" data-mode="quiz" tabindex="-1">
          <div class="sl-hero-art"><img src="images/learnify-quiz-hero.webp" alt="" width="768" height="576" decoding="async"></div>
          <h2><?= nlTe('pe.quiz', 'Take a Quiz') ?></h2>
          <p class="sl-meta">
            <span><svg viewBox="0 0 24 24" fill="none" stroke="#7FCBFF" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 9 4.5-9 4.5-9-4.5z"/><path d="m3 12 9 4.5 9-4.5M3 16.5 12 21l9-4.5"/></svg><?= (int) ($slTq['questions'] ?? 20) ?> <?= nlTe('pe.questions', 'questions') ?></span>
            <i aria-hidden="true"></i>
            <span class="is-pts"><img src="images/icons/point.webp" alt="points" width="16" height="16">+<?= number_format((int) ($slTq['bundle_points'] ?? 50)) ?></span>
          </p>
          <p class="sl-spec"><?= (int) ($slTq['time_limit'] ?? 12) ?> s per question<?= (int) ($slTq['cost'] ?? 0) > 0 ? ' · ' . (int) $slTq['cost'] . ' BrainPass per round' : '' ?></p>
          <button class="sl-cta" type="button" data-sheet="sheetQuiz"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.8v14.4a1 1 0 0 0 1.5.9l11.3-7.2a1 1 0 0 0 0-1.8L8.5 3.9A1 1 0 0 0 7 4.8z"/></svg>Play &amp; Earn</button>
        </article>

        <article class="sl-hero" id="slPanelExam" role="tabpanel" aria-labelledby="slTabExam" data-mode="exam" tabindex="-1" hidden>
          <div class="sl-hero-art is-icon"><img src="images/icons/exam.webp" alt="" width="192" height="192" loading="lazy" decoding="async"></div>
          <h2><?= nlTe('pe.exam', 'Weekly Exam') ?></h2>
          <p class="sl-meta"><span><?= nlTe('pe.exam.sub', 'Wednesday · 2 batches') ?></span><i aria-hidden="true" data-sl-exam-sep hidden></i><span data-sl-exam-label hidden></span></p>
          <button class="sl-cta" type="button" data-sheet="sheetExam"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.8v14.4a1 1 0 0 0 1.5.9l11.3-7.2a1 1 0 0 0 0-1.8L8.5 3.9A1 1 0 0 0 7 4.8z"/></svg>Open Exam</button>
        </article>

        <article class="sl-hero" id="slPanelDuel" role="tabpanel" aria-labelledby="slTabDuel" data-mode="duel" tabindex="-1" hidden>
          <div class="sl-hero-art is-icon"><img src="images/icons/1v1.webp" alt="" width="192" height="192" loading="lazy" decoding="async"></div>
          <h2><?= nlTe('pe.duel', '1v1 Battle') ?></h2>
          <p class="sl-meta"><span><?= nlTe('pe.duel.sub', 'Winner takes the pot') ?></span></p>
          <button class="sl-cta" type="button" data-sheet="sheetDuel"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.8v14.4a1 1 0 0 0 1.5.9l11.3-7.2a1 1 0 0 0 0-1.8L8.5 3.9A1 1 0 0 0 7 4.8z"/></svg>Open 1v1</button>
        </article>

        <?php /* Anchor for the optional 3D home object (screens.js heroPlace):
                 signal-lab.js keeps it on the quiz art, the object floats there. */ ?>
        <span class="earn" aria-hidden="true"></span>
      </div>

      <!-- Wednesday exam reminder (the old app's pinned countdown): a joined player
           sees the countdown to their batch from the home screen; tapping opens it.
           Outside its window the plain Weekly Exam row below stands in for it. -->
      <button class="exam-pin" id="examPin" type="button" hidden>
        <img src="images/icons/exam.webp" alt="" width="34" height="34">
        <span data-exp-tx>Exam starts in</span><b data-exp-cd></b>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg>
      </button>
      <button class="sl-row sl-exam-rest" type="button" data-sheet="sheetExam">
        <img src="images/icons/exam.webp" alt="" width="34" height="34">
        <span class="sl-row-tx"><b><?= nlTe('pe.exam', 'Weekly Exam') ?></b><small data-sl-exam-row><?= nlTe('pe.exam.sub', 'Wednesday · 2 batches') ?></small></span>
        <svg class="sl-chev" viewBox="0 0 24 24" aria-hidden="true"><path d="M9 18l6-6-6-6"/></svg>
      </button>

      <button class="sl-row sl-daily" type="button" data-sheet="sheetDaily">
        <img src="images/icons/dailymission.webp" alt="" width="34" height="34">
        <span class="sl-row-tx"><b><?= nlTe('pe.daily', 'Daily Mission') ?></b><small data-sl-dm><?= $NL_BOOT['signed_in'] ? '…' : 'Sign in to start' ?></small></span>
        <span class="sl-pill">View<i class="ibtn-dot" data-dot="daily" hidden></i></span>
      </button>
    </section>
  </main>

  <!-- Dock: the Weekly Task with its live count, and More. -->
  <div class="sl-dock" role="group" aria-label="Weekly Task and more">
    <button class="sl-weekly" type="button" data-sheet="sheetSeason">
      <span class="sl-float" data-sl-wk-rw hidden><img src="images/icons/waizcash.webp" alt="">+<b></b></span>
      <img src="images/icons/chest.webp" alt="" width="36" height="36">
      <span class="sl-row-tx"><b><?= nlTe('wk.title', 'Weekly Task') ?> <span class="sl-count" data-sl-wk><?= $NL_BOOT['signed_in'] ? '' : '–' ?></span></b><span class="sl-meter" aria-hidden="true"><i data-sl-wk-bar></i></span></span>
    </button>
    <i aria-hidden="true"></i>
    <button class="sl-more" type="button" data-sheet="sheetMore" aria-haspopup="dialog">
      <span class="sl-row-tx"><b>More <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></b><small>Bonus · Tricks · Social &amp; apps</small></span>
      <i class="sl-more-dot" data-sl-more-dot hidden></i>
    </button>
  </div>
</div>

<?php if ($NL_BOOT['signed_in'] && function_exists('waizHeroObjectEnabled') && waizHeroObjectEnabled()):
    /* The home object — Dashboard › Object Designer. Hidden entirely when the
       designer's "Show on Learnify home" is off, exactly like the old shell. Its
       colours ride in as CSS variables for the no-WebGL fallback orb. */
    $nlHero = getHeroObjectStyle(); ?>
<div id="waizHero3D" class="hero3d" aria-hidden="true"
     style="--cos-hero:<?= nlEsc($nlHero['color_core']) ?>;--cos-accent:<?= nlEsc($nlHero['color_accent']) ?>"></div>
<?php endif ?>
<div id="scrim"></div>

<!-- More (Signal Lab): every secondary feature that left the home screen. Each
     tile opens exactly what it opened before — the same sheet or shared modal. -->
<section class="sheet" id="sheetMore" role="dialog" aria-modal="true" aria-labelledby="slMoreTitle">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="<?= nlTe('ui.back', 'Back') ?>">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <h2 class="sheet-title" id="slMoreTitle">More</h2>
  </header>
  <div class="sheet-body">
    <p class="sl-more-k">Earn more</p>
    <div class="sl-tiles">
      <button class="sl-tile" type="button" data-sheet="sheetBonus"><img src="images/icons/notification.webp" alt="" width="42" height="42" loading="lazy"><span><?= nlTe('pe.bonus', 'Bonus') ?></span><i class="ibtn-dot" data-dot="bonus" hidden></i></button>
      <button class="sl-tile" type="button" data-sheet="sheetTricks"><img src="images/icons/tricks.webp" alt="" width="42" height="42" loading="lazy"><span>Tricks</span></button>
      <button class="sl-tile" type="button" data-waiz-social-open><img src="../images/logo.png" alt="" width="42" height="42" loading="lazy"><span>Social &amp; apps</span></button>
      <button class="sl-tile" type="button" data-sheet="sheetPartners"><img src="images/icons/paldearn.webp?v=20261020" alt="" width="42" height="42" loading="lazy"><span><?= nlTe('pe.more.sub', 'Partner apps') ?></span></button>
      <button class="sl-tile" type="button" data-sheet="sheetRank"><img src="images/icons/Achievements.webp" alt="" width="42" height="42" loading="lazy"><span>My rank</span><i class="ibtn-dot" data-dot="rank_rewards" hidden></i></button>
      <button class="sl-tile" type="button" data-sheet="sheetEarn"><img src="images/icons/quiz.webp" alt="" width="42" height="42" loading="lazy"><span>Play &amp; Earn</span></button>
    </div>
    <p class="sl-more-k">Account</p>
    <div class="sl-keys">
      <button class="sl-key" type="button" data-sheet="sheetProfile"><img class="idbar-avatar" src="<?= nlEsc(nlAvatar($NL_USER['avatar'] ?? '')) ?>" alt="" width="28" height="28" loading="lazy"><span><?= nlTe('profile.title', 'Profile') ?></span></button>
      <button class="sl-key" type="button" data-sheet="sheetCheckin"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M8 3v4M16 3v4M3.5 10h17M9 15l2 2 4-4"/></svg><span>Check-in</span></button>
      <button class="sl-key" type="button" data-sheet="sheetRedeem"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2.5" y="6" width="19" height="12" rx="2.5"/><circle cx="12" cy="12" r="2.6"/><path d="M6.5 9.5v5M17.5 9.5v5"/></svg><span>Redeem</span></button>
      <button class="sl-key" type="button" data-sheet="sheetWallet"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H18v3"/><path d="M4 7.5v10A2.5 2.5 0 0 0 6.5 20H20V8H6.5A2.5 2.5 0 0 1 4 7.5z"/><circle cx="16" cy="14" r="1.2"/></svg><span>Wallet</span></button>
      <button class="sl-key" type="button" data-sheet="sheetHistory"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3.5 12a8.5 8.5 0 1 0 2.5-6"/><path d="M3.5 4v4h4M12 7.5V12l3 2"/></svg><span>History</span></button>
      <button class="sl-key" type="button" data-sheet="sheetFriends"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="9" cy="8" r="3.2"/><path d="M3.5 19a5.5 5.5 0 0 1 11 0"/><path d="M15.5 5.2a3 3 0 0 1 0 5.6M17 13.6a5 5 0 0 1 3.5 4.9"/></svg><span>Friends</span></button>
      <button class="sl-key" type="button" data-sheet="sheetSettings"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M19.4 13.5a7.6 7.6 0 0 0 0-3l2-1.6-2-3.4-2.4.9a7.5 7.5 0 0 0-2.6-1.5L14 2.4h-4l-.4 2.5A7.5 7.5 0 0 0 7 6.4l-2.4-.9-2 3.4 2 1.6a7.6 7.6 0 0 0 0 3l-2 1.6 2 3.4 2.4-.9a7.5 7.5 0 0 0 2.6 1.5l.4 2.5h4l.4-2.5a7.5 7.5 0 0 0 2.6-1.5l2.4.9 2-3.4z"/></svg><span><?= nlTe('set.title', 'Settings') ?></span></button>
      <button class="sl-key" type="button" data-sheet="sheetSupport"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.6 9.3a2.5 2.5 0 0 1 4.8.9c0 1.7-2.4 2.2-2.4 3.6"/><path d="M12 17h.01"/></svg><span>Support</span></button>
    </div>
  </div>
</section>

<!-- Play &amp; Earn. One sheet, four modes, no prose — the shape every other
     sheet in this app follows. -->
<section class="sheet" id="sheetEarn" role="dialog" aria-modal="true" aria-label="Play and Earn">
  <header class="sheet-head">
    <button class="sheet-back" type="button" data-sheet-close aria-label="Back">
      <svg viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
    </button>
    <span class="sheet-title">Play &amp; Earn</span>
  </header>
  <?php $peTq = function_exists('waizTakeQuizSettings') ? waizTakeQuizSettings() : ['questions' => 20, 'bundle_points' => 50]; ?>
  <div class="sheet-body pe-body">
    <!-- The Weekly Task, with its reward and countdown, first thing in Play & Earn. -->
    <button class="pe-weekly" type="button" data-sheet="sheetSeason">
      <span class="pe-wk-ring" data-pe-wk-ring style="--p:0"><img src="images/icons/dailymission.webp" alt=""></span>
      <span class="pe-wk-tx">
        <small><?= nlTe('wk.title', 'Weekly Task') ?> <em class="wk-live">LIVE</em></small>
        <b data-pe-wk-title><?= nlTe('wk.finish', 'Finish all tasks this week') ?></b>
        <span class="pe-wk-meta"><em data-pe-wk-done>0/4</em><span class="wk-cd" data-pe-wk-cd hidden></span></span>
      </span>
      <span class="pe-wk-rw"><img src="images/icons/waizcash.webp" alt=""><b data-pe-wk-rw>+0</b><small data-pe-wk-money></small></span>
    </button>

    <div class="pe-grid">
      <button class="pe-card is-quiz" type="button" data-sheet="sheetQuiz">
        <span class="pe-art"><img src="images/icons/quiz.webp" alt=""></span>
        <b><?= nlTe('pe.quiz', 'Take a Quiz') ?></b>
        <small><?= (int) ($peTq['questions'] ?? 20) ?> <?= nlTe('pe.questions', 'questions') ?> · +<img class="nl-pt" src="images/icons/point.webp" alt="points" width="14" height="14"><?= number_format((int) ($peTq['bundle_points'] ?? 50)) ?></small>
        <span class="pe-chip" data-pe-bp><svg viewBox="0 0 24 24"><path d="M13 2 4 13h7l-1 9 10-13h-7l1-7Z"/></svg><em>– / –</em></span>
      </button>
      <button class="pe-card is-exam" type="button" data-sheet="sheetExam">
        <span class="pe-art"><img src="images/icons/exam.webp" alt=""></span>
        <b><?= nlTe('pe.exam', 'Weekly Exam') ?></b>
        <small><?= nlTe('pe.exam.sub', 'Wednesday · 2 batches') ?></small>
        <span class="pe-chip" data-pe-exam><em>—</em></span>
      </button>
      <button class="pe-card is-duel" type="button" data-sheet="sheetDuel">
        <span class="pe-art"><img src="images/icons/1v1.webp" alt=""></span>
        <b><?= nlTe('pe.duel', '1v1 Battle') ?></b>
        <small><?= nlTe('pe.duel.sub', 'Winner takes the pot') ?></small>
        <span class="pe-chip is-live"><em><?= nlTe('pe.live', 'Live') ?></em></span>
      </button>
      <button class="pe-card is-more" type="button" data-sheet="sheetPartners">
        <span class="pe-art"><img src="images/icons/paldearn.webp?v=20261020" alt=""></span>
        <b><?= nlTe('pe.more', 'Earn More') ?></b>
        <small><?= nlTe('pe.more.sub', 'Partner apps') ?></small>
        <span class="pe-chip"><em>+ <?= nlTe('pe.bonus', 'Bonus') ?></em></span>
      </button>
    </div>

    <div class="pe-list">
      <button type="button" data-sheet="sheetDaily"><img src="images/icons/dailymission.webp" alt=""><span><b><?= nlTe('pe.daily', 'Daily Mission') ?></b><small><?= nlTe('pe.daily.sub', 'Finish tasks for daily rewards') ?></small></span><i>›</i></button>
      <button type="button" data-sheet="sheetGetCode"><img src="images/icons/getcode.webp" alt=""><span><b><?= nlTe('pe.code', 'Get Code') ?></b><small><?= nlTe('pe.code.sub', 'Collect codes for points') ?></small></span><i>›</i></button>
      <button type="button" data-waiz-social-open><img src="../images/logo.png" alt=""><span><b>Social &amp; apps</b><small>Verified joins and one-time Points</small></span><i>›</i></button>
      <button type="button" data-sheet="sheetRanking"><img src="images/icons/ranking.webp" alt=""><span><b><?= nlTe('pe.rank', 'Rankings') ?></b><small><?= nlTe('pe.rank.sub', 'Weekly prizes') ?></small></span><i>›</i></button>
    </div>
  </div>
</section>

<?php
/* The balance sheets are server-rendered from the row already loaded above, so
   opening one is instant. Kept in a partial because index.php is meant to stay
   readable — the old shell's 5,250 lines are what this rebuild exists to undo. */
require __DIR__ . '/partials/sheets-core.php';
/* The earning sheets carry live state, so their markup is a shell the client
   fills on open — from the old app's own actions, over the shared session. */
require __DIR__ . '/partials/sheets-earn.php';
/* Rankings, Invite, Bonus, Reviewer and 1v1 — the five doors on the stage that
   lead to other people rather than to a balance. */
require __DIR__ . '/partials/sheets-social.php';
/* Profile, Redeem, Wallet editing, Earnings record, Settings — the account
   side. Redeem renders its region-aware limits server-side so the numbers on
   screen are the ones the server will enforce. */
require __DIR__ . '/partials/sheets-account.php';
/* Exam, and the Quiz beside it — the two ways a player actually earns. */
require __DIR__ . '/partials/sheets-play.php';
/* Quiz + Earn More. Both ids were linked from the home screen and from Play &
   Earn while no such sheet existed, so those rows were dead on tap. */
require __DIR__ . '/partials/sheets-quiz.php';
/* Bonus: list -> detail -> admin card, three stacked sheets. */
require __DIR__ . '/partials/sheets-bonus.php';
/* Profile, Settings, Language, About — the eight code-SVG tiles and the
   settings-card stack, rebuilt from the operator's reference screenshots. These
   SUPERSEDE the Profile and Settings that used to live in sheets-account.php;
   those were deleted rather than left behind, because a duplicate id means
   getElementById returns the first match and the new screens would never open. */
require __DIR__ . '/partials/sheets-profile.php';
/* Daily Check-in (the seven-day streak grid) and Daily Mission (the five
   ad-gated reward tiers at 10/25/50/75/100%). Supersedes the Daily Missions
   sheet that used to live in sheets-earn.php. */
require __DIR__ . '/partials/sheets-daily.php';
/* Friends and Friend Requests — the two screens whose broken Tagalog proved the
   old word-substitution translator had to go. */
require __DIR__ . '/partials/sheets-friends.php';
/* Tricks, and the post a trick card opens. The detail sheet never existed,
   which is why tapping a card did nothing at all. Supersedes the Tricks sheet
   in sheets-earn.php. */
require __DIR__ . '/partials/sheets-tricks.php';
/* Redeem transactions and Feedback & Support, both reached from Profile and
   both previously dead links. */
require __DIR__ . '/partials/sheets-support.php';
/* Season Task — the weekly four-task goal that pays Waiz Cash. Opened from the
   Rankings sheet, where the old app kept it. */
require __DIR__ . '/partials/sheets-season.php';
/* Waiz Cash v2 (2026-11-19): withdraw, how it works, history — only while the new Waiz Cash is on. */
require __DIR__ . '/partials/sheets-wc2.php';
?>

<?php if (!empty($NL_WELCOME_DUE)): ?>
<!-- ── Welcome gift ─────────────────────────────────────────────────────────
     Rendered ONLY when the server would actually pay it: bootstrap.php checks
     both of claimWelcomeBonus()'s conditions (never claimed, username already
     chosen). A dialog shown without that check is a button that always fails.

     A centred dialog rather than a bottom sheet, because it is a one-time
     moment and should read as a gift, not as another drawer. -->
<div class="wg" id="welcomeGift" role="dialog" aria-modal="true" aria-label="<?= nlTe('wg.kicker', 'Welcome gift') ?>">
  <div class="wg-card">
    <span class="wg-kicker"><?= nlTe('wg.kicker', 'WELCOME GIFT') ?></span>
    <button class="wg-x" type="button" data-wg-close aria-label="<?= nlTe('ui.close', 'Close') ?>">
      <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor"
           stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>

    <div class="wg-coin">
      <img src="images/icons/point.webp" alt="" width="66" height="66">
    </div>
    <div class="wg-amt">+<?= number_format($NL_WELCOME_POINTS) ?></div>
    <div class="wg-free"><?= nlTe('wg.free', 'FREE POINTS') ?></div>
    <p class="wg-body"><?= nlTe('wg.body', 'A one-time welcome gift just for you. Claim it now and start earning with Waiz!') ?></p>

    <button class="btn btn-gold btn-block btn-shine" type="button" id="wgClaim" style="margin-top:var(--s4)">
      <img src="images/icons/point.webp" alt="" width="18" height="18">
      <?= nlTe('wg.claim', 'Claim +%s POINTS', [number_format($NL_WELCOME_POINTS)]) ?>
    </button>
    <div class="form-note" data-wg-msg></div>

    <div class="wg-note">
      <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2">
        <rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>
      </svg>
      <?= nlTe('wg.once', 'One-time offer · one claim per account') ?>
    </div>
  </div>
</div>
<?php endif ?>

<script src="assets/js/app.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/app.js') ?>" defer onerror="window.nlCoreFailed &amp;&amp; window.nlCoreFailed()"></script>
<script src="../shared/adblock-guard.php?js=1" async></script>
<script src="../shared/no-zoom.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/no-zoom.js') ?>" defer></script>
<script src="../shared/payout-qr.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/payout-qr.js') ?>" defer></script>
<script src="../shared/waiz-task-cards.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/waiz-task-cards.js') ?>" defer></script>
<script src="assets/js/adsgram-placements.js?v=<?= (int) filemtime(__DIR__ . '/assets/js/adsgram-placements.js') ?>" defer></script>
<script src="../shared/bonus-bubble.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/bonus-bubble.js') ?>" defer></script>
<script src="assets/js/bonus-bubble-init.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/bonus-bubble-init.js') ?>" defer></script>
<?php /* screens.js AFTER app.js: it consumes nlLegacy / nlSheet / nlClaimWithAd,
         which app.js puts on window. Both are `defer`, so they execute in
         document order regardless of which finishes downloading first. */ ?>
<?php /* Dashboard → Announcements: the operator's in-app popup (heading, text,
         image, video, buttons, cards), shown once per version. The renderer is
         self-contained — its own overlay, styles and script — and calls nothing
         from the old app, so the new app shows exactly what the old one does. */
if (function_exists('waizRenderAnnouncement')) waizRenderAnnouncement($NL_USER); ?>

<?php /* Background music. The track comes from audio_state (the operator's default
         or the player's own upload), resolved and started by screens.js on the
         first tap — browsers refuse to autoplay sound before a gesture. */ ?>
<audio id="nlBgm" loop preload="none" playsinline></audio>
<?php /* Learnify's own sound effects: the tap, coins, cash and level-up sounds. */ ?>
<script src="assets/js/waiz-sfx.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/waiz-sfx.js') ?>" defer></script>
<?php if ($NL_BOOT['signed_in'] && function_exists('waizHeroObjectEnabled') && waizHeroObjectEnabled()): ?>
<script>
/* Three.js only on a healthy connection — the old shell's own rule. On 2G,
   Save-Data or a tiny-memory phone hero3d.js keeps its CSS orb instead. */
(function () {
  function load() { var s = document.createElement('script'); s.src = 'https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js'; s.async = true; document.head.appendChild(s); }
  try {
    var c = navigator.connection || {}, eff = String(c.effectiveType || '');
    if (c.saveData === true || eff === 'slow-2g' || eff === '2g') return;
    if (typeof navigator.deviceMemory === 'number' && navigator.deviceMemory <= 1) return;
    load();
  } catch (e) { load(); }
})();
window.WAIZ_HERO_STYLE = <?= json_encode(getHeroObjectStyle(), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;
window.WAIZ_HERO_REWARD_POINTS = <?= (int) (function_exists('waizHeroDragSettings') ? waizHeroDragSettings()['points'] : 1) ?>;
window.WAIZ_ASSET_BASE = '';
</script>
<script src="assets/js/hero3d.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/hero3d.js') ?>" defer></script>
<?php endif ?>
<script src="assets/js/screens.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/screens.js') ?>" defer></script>
<?php if (function_exists('lwcOn') && lwcOn()): ?>
<script src="assets/js/wc2.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/wc2.js') ?>" defer></script>
<?php endif ?>
<script src="assets/js/signal-lab.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/signal-lab.js') ?>" defer></script>
<script src="assets/js/popup-points.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/popup-points.js') ?>" defer></script>
<?php /* First-run "How to earn" tour (2026-11-15): the shared engine, then Learnify's steps. Settings › Tutorial replays it. */ ?>
<script src="../shared/app-tour.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/app-tour.js') ?>" defer></script>
<script src="../shared/tour-learnify.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/tour-learnify.js') ?>" defer></script>
<?php /* Tutorials page (2026-11-25): Settings › Tutorial and the bots' "How to Earn" buttons; the videos load only when opened. */ $wtuV = (int) @max(array_map('filemtime', glob(dirname(__DIR__) . '/shared/tutorials/*') ?: [__FILE__])); ?>
<script src="../shared/tutorials/loader.js?v=<?= $wtuV ?>" data-app="learnify" data-v="<?= $wtuV ?>" defer></script>
<?php waizMotionScript(); ?>
</body>
</html>

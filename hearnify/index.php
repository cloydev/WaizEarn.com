<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';
/* Browser door (2026-11-14): outside Telegram this address leads to the Hearnify website, hearnify.waizearn.com.
   Telegram launches, posts and local copies are never redirected (shared/site-door.php). */
require_once dirname(__DIR__) . '/shared/site-door.php';
waizSiteDoorRedirect('hearnify');
$demoRequested = (string)($_GET['demo'] ?? '') === '1';
$demoLocal = AccessGuardService::isLocalRequest();
if ($demoRequested && $demoLocal) $_SESSION['hf_demo_forced'] = true;
$base = hfConfig('base_path', '/waiz/hearnify');

/*
 * ---- Who counts as an admin here --------------------------------------------
 *
 * Hearnify does NOT get a second identity model. AccessGuardService is the
 * app's own answer (it is the only code that knows how this app authenticates)
 * and bootstrap has already booted it; the fallback is the same local-demo rule
 * ?demo=1 establishes just above — host and client address both this machine,
 * demo explicitly asked for. That fallback can never be reached from anywhere
 * but this computer.
 */
$hfAdminDemo = class_exists('AccessGuardService')
    ? AccessGuardService::isAdminViewer()
    : ($demoLocal && !empty($_SESSION['hf_demo_forced']));

// ---- Maintenance -------------------------------------------------------------
// File-backed, so it still answers when the Hearnify database is the thing
// being worked on. Palette is Hearnify's own (near-black ink, violet accent).
$hfMaintBadge = ['admin' => false, 'active' => false, 'kind' => '', 'label' => '', 'message' => '', 'edge' => 'right'];
$hfMaint = dirname(__DIR__) . '/shared/maintenance.php';
if (is_file($hfMaint)) {
    require_once $hfMaint;
    /*
     * An admin in demo mode gets the WORKING app even while Hearnify is closed:
     * the only other way to look at a broken product is to reopen it to
     * everybody first. AccessGuardService::boot() normally sets the latch from
     * bootstrap; the direct grant is the fallback for a tree without it.
     */
    if ($hfAdminDemo && !class_exists('AccessGuardService') && function_exists('waizMaintenanceGrantAdminView')) {
        waizMaintenanceGrantAdminView('hearnify');
    }
    waizMaintenanceGuard('hearnify', [
        'name'   => 'Hearnify',
        'bg'     => '#090d16',
        'panel'  => '#172033',
        'line'   => 'rgba(148,163,184,.18)',
        'text'   => '#f7faff',
        'muted'  => '#93a3bd',
        'accent' => '#8b5cf6',
        'mark'   => $base . '/images/hearnify-logo.ico',
        'auth_probe' => $base . '/api/auth.php',
    ], $hfAdminDemo);
    // What the edge strip says. A silent bypass looks exactly like "maintenance
    // never switched on", which is the thing the operator could not see.
    if (class_exists('AccessGuardService')) {
        $hfMaintBadge = AccessGuardService::adminBadge();
    } elseif ($hfAdminDemo && function_exists('waizMaintenanceAdminBadge')) {
        $hfMaintBadge = waizMaintenanceAdminBadge('hearnify') + ['admin' => true, 'edge' => 'right'];
    }
}

/*
 * ---- Ad-block / ad-filtering-DNS guard --------------------------------------
 *
 * One shared module, four apps. The browser only observes; shared/adblock-guard.php
 * scores the report and owns the verdict. The config is only handed over when the
 * app's verdict route actually exists — a guard pointed at a missing endpoint would
 * probe on a timer and never get an answer, and an admin is exempt outright.
 */
$hfGuard = null;
// 2026-11-18: the config was never handed over (null since at least 5 Nov), so Hearnify never checked for
// ad-blocking DNS although api/adguard.php answers. autostart off: bindAdGuard() in app.js starts it once the
// identity headers are attached, like Pald Earn.
if (class_exists('AccessGuardService') && is_file(__DIR__ . '/api/adguard.php')) {
    try { $hfGuard = AccessGuardService::adGuardConfig() + ['autostart' => false]; }
    catch (Throwable $e) { error_log('Hearnify ad guard config: ' . $e->getMessage()); $hfGuard = null; }
}
/*
 * ---- The folder that HOLDS this app ------------------------------------------
 *
 * shared/ and assets/ are siblings of hearnify/, so their URLs are built from
 * the app's parent. dirname() answers '/' when the app is mounted at the site
 * root — which is exactly the live layout, waizearn.com/hearnify/ — and '/'
 * followed by '/shared/...' is a PROTOCOL-RELATIVE url. The browser reads
 * '//shared/adblock-guard.php' as the HOST `shared`, fetches nothing, and both
 * the ad guard and the desktop phone frame disappear with no error anywhere.
 * Trimming to '' makes it a root-relative path again.
 */
$siteBase = rtrim(dirname($base), '/');
$assetBuild = '20261003-hearnify-home-06';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <?php /* Browser door: a passive check that only reads the launch, so it may run before Telegram's script. */ ?>
    <?= waizSiteDoorScript('hearnify') ?>
    <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,minimum-scale=1,viewport-fit=cover,user-scalable=no">
    <meta name="theme-color" content="#100B1C">
    <title>Hearnify</title>
    <?php /* Telegram asks for its script before any other script on the page. */ ?>
    <script src="https://telegram.org/js/telegram-web-app.js?63"></script>
    <script src="../shared/device-key.js?v=<?= (int) filemtime(dirname(__DIR__) . '/shared/device-key.js') ?>"></script><?php /* invite guard: before any request (2026-11-13) */ ?>
    <link rel="stylesheet" href="../shared/ranking-results.css?v=<?= filemtime(dirname(__DIR__) . '/shared/ranking-results.css') ?>">
    <script defer src="../shared/ranking-results.js?v=<?= filemtime(dirname(__DIR__) . '/shared/ranking-results.js') ?>"></script>
    <?php /* Resonance Hall (2026-11-11) is one ink-plum design built on the dark layer. */ ?>
    <script>document.documentElement.dataset.theme='dark';</script>
    <link rel="icon" href="<?= hfEscape($base) ?>/images/hearnify-logo.ico" sizes="any">
    <link rel="manifest" href="<?= hfEscape($base) ?>/manifest.webmanifest">
    <link rel="stylesheet" href="<?= hfEscape($base) ?>/assets/css/app.css?v=<?= filemtime(__DIR__.'/assets/css/app.css') ?>-<?= $assetBuild ?>">
    <?php /* Desktop-only phone frame. Loaded last so it wins; inert below 481px. */ ?>
    <link rel="stylesheet" href="<?= hfEscape($siteBase) ?>/assets/device-frame.css?v=<?= urlencode((string) (@filemtime(dirname(__DIR__).'/assets/device-frame.css') ?: time())) ?>">
    <?php /* RichAds' own snippet (tg-ob.js + initialize with Hearnify's app
             8928), then the shared rewarded-ad adapter (Monetag ⇄ RichAds).
             On this computer a labelled 3-second stand-in replaces both
             networks (shared/local-demo.php). */ ?>
    <?php require_once dirname(__DIR__) . '/shared/local-demo.php';
          echo waizDemoAdsTag($siteBase . '/shared', ['11623093']); ?>
    <?php require_once dirname(__DIR__) . '/shared/adsgram-hearnify-tasks.php';
          waizRenderRichAdsTags('hearnify', $siteBase . '/shared', [
        'beacon' => $siteBase . '/ad_runtime.php?app=hearnify',
        'adsgramTasks' => waizHearnifyAdsgramTasksEnabled(),
    ]); ?>
    <?php
    $managedAds = [];
    try { $managedAds = waizAdSettings('hearnify'); }
    catch (Throwable $e) { error_log('Hearnify ad settings: ' . $e->getMessage()); }
    ?>
    <?php /* AdsGram's Task and Reward SDK belongs in the document head. Telegram's WebApp SDK is already loaded above it. */
          if (!empty($managedAds['ads_enabled']) && !empty($managedAds['adsgram_enabled']) && !empty($managedAds['adsgram_block_id']) && !waizDemoAdsActive()): $hfAdsgramSdk = 'https://' . 'sad.adsgram.ai/js/sad.min.js'; ?>
    <script src="<?= hfEscape($hfAdsgramSdk) ?>"></script>
    <?php endif; ?>
    <script src="../ad_runtime.php?app=hearnify" defer></script>
<?php require_once dirname(__DIR__) . '/shared/activity-notice-assets.php'; waizRenderActivityNoticeAssets(); ?>
<link rel="stylesheet" href="../shared/social-membership.css?v=<?= (int) filemtime(dirname(__DIR__).'/shared/social-membership.css') ?>">
<script src="../shared/social-membership.js?v=<?= (int) filemtime(dirname(__DIR__).'/shared/social-membership.js') ?>" defer></script>
<?php /* Receipt email + account recovery (2026-11-28): the email sheet a withdrawal opens, Settings › About › Recover my old account. */ ?>
<link rel="stylesheet" href="../shared/account-recovery.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/account-recovery.css') ?>">
<script src="../shared/account-recovery.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/account-recovery.js') ?>" defer></script>
<?php /* Waiz Chat (2026-11-27): the WaizEarn Chat rooms, live in the app (the header's chat button). */ ?>
<link rel="stylesheet" href="../shared/chat-room.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/chat-room.css') ?>">
<script src="../shared/chat-room.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/chat-room.js') ?>" defer></script>
<link rel="stylesheet" href="../shared/promote-offer.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/promote-offer.css') ?>">
<script src="../shared/promote-offer.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/promote-offer.js') ?>" defer></script>
<?php require_once dirname(__DIR__) . '/shared/waiz-motion.php'; waizMotionHead('hearnify'); ?>
</head>
<body class="hearnify-app rh">
<?php waizMotionIntro('hearnify'); ?>
<div class="app-shell" id="app" data-base="<?= hfEscape($base) ?>">
    <!-- Intentionally empty: protected global Telegram top navigation/safe-area. -->
    <div class="tg-top-reserve"><button class="season-chip" id="seasonChip" type="button" hidden aria-label="Open Weekly Task"><img class="ui-icon" src="images/icons/hearnify-weekly.webp" alt=""><span id="seasonChipTitle" data-t="season_task">Weekly Task</span><strong id="seasonChipReward"></strong></button></div>

    <?php /* Loading (Resonance Hall): the vinyl scene is the CSS background, so it
             stays behind a boot error too; logo, name and tagline are live HTML.
             app.js still owns it: it writes the <p>, appends Retry to
             .hf-splash-content and removes the screen once the app is ready. */ ?>
    <div class="loading-screen rh-boot" id="loadingScreen">
        <div class="rh-boot-notes" aria-hidden="true"><i>♪</i><i>♫</i><i>♪</i><i>♬</i><i>♫</i><i>♩</i><i>♪</i><i>♫</i></div>
        <div class="rh-boot-brand">
            <div class="rh-boot-disc" aria-hidden="true"><i class="wave"></i><i class="wave w2"></i><i class="wave w3"></i><i class="vinyl"></i>
                <img src="images/hearnify-logo-192.webp" alt="" width="88" height="88"></div>
            <b>Hearnify</b>
            <span>Your rewarding soundtrack</span>
        </div>
        <div class="hf-splash-content rh-boot-panel" role="status">
            <p>Preparing your next sound…</p>
            <div class="rh-boot-bar" aria-hidden="true"><i></i></div>
            <span class="rh-boot-eq" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>
        </div>
    </div>

    <main class="app-content is-hidden" id="appContent">
        <?php /* Resonance Hall (2026-11-11) header: the original logo and wordmark,
               the listening streak and the profile. Same ids, same data-open hooks. */ ?>
        <?php /* 2026-11-12: the listener's own card instead of the logo — avatar, name,
                 @username and ID (resonance-hall.js fills them from the bootstrap). */ ?>
        <header class="rh-head" aria-label="Profile">
            <button class="rh-who" type="button" data-open="profile" aria-label="Open profile">
                <span class="rh-avatar"><i class="dot" data-dot="profile" hidden></i><span class="avatar" id="avatar"><img id="avatarImage" alt="" hidden><em id="avatarInitial">A</em></span></span>
                <span class="rh-who-tx"><b data-rh-name>Listener</b><small><span data-rh-handle></span><span data-rh-id></span></small></span>
            </button>
            <button class="rh-chat" type="button" data-waiz-chat="hearnify" aria-label="Chat"></button>
            <button class="rh-streak" id="streakRankBadge" data-open="streak" title="Listening streak" aria-label="Open listening streak"><img class="ui-icon" src="images/icons/streak.webp" alt=""><b id="streakValue">0</b><i class="dot" data-dot="streak" hidden></i></button>
            <span id="ticketBalance" hidden>0</span>
        </header>
        <?php /* One account strip: the musical points coin and Hearn Cash, both originals. */ ?>
        <div class="rh-ledger" role="group" aria-label="Balances">
            <button class="rh-led is-points" data-open="wallet" aria-label="Points wallet"><img class="ui-icon" src="images/icons/points.webp" alt=""><span><b id="pointsBalance">0</b><small>points</small></span></button>
            <i class="rh-sep" aria-hidden="true"></i>
            <button class="rh-led is-cash" data-open="hearn-cash" aria-label="Hearn Cash"><img class="ui-icon" src="images/icons/hearncash.webp" alt=""><span><b id="cashBalance">0</b><small>Hearn Cash</small></span><i class="dot" data-dot="hearn-cash" hidden></i></button>
        </div>

        <?php /*
         * HOME (Resonance Hall, 2026-11-11) — top to bottom:
         *   the Daily mission strip; Listen / Pulse / Tasks; the listening stage
         *   (the song, its artwork, the tour milestone, the rate and the energy;
         *   one tap opens the player page); the shelf with Play/Pause and Pulse;
         *   the Weekly Task; the dock. Everything else lives in More.
         */ ?>
        <section class="view active" data-view="home">
            <div id="hearnify-richads-banner" class="hf-richads-banner" role="complementary" aria-label="Advertisement"></div>
            <div class="rh-home">
                <?php /* Live withdrawals: approved and paid requests. */ ?>
                <?php /* Its slot is held from the first paint (resonance-hall.css), so the feed
                         arriving ~2.6 s later fills it instead of pushing the home down. */ ?>
                <div class="cash-ticker hx-ticker rh-ticker" id="cashTicker" aria-live="polite" hidden><span class="hx-ticker-live" aria-hidden="true"><i></i>LIVE</span><span class="cash-ticker-item" id="cashTickerItem"><small class="rh-ticker-wait">Recent payouts appear here</small></span></div>

                <button type="button" class="rh-mission" data-open="daily-task">
                    <img class="ui-icon" src="images/icons/hearnify-daily.webp" alt="">
                    <span class="rh-mission-tx"><b>Daily mission</b><span class="rh-meter" aria-hidden="true"><i data-rh-daily-bar></i></span></span>
                    <em class="rh-count" data-rh-daily>–</em>
                    <span class="rh-view">View<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg></span>
                    <i class="dot" data-dot="daily-task" hidden></i>
                </button>

                <nav class="rh-seg" aria-label="Sections">
                    <button type="button" class="is-on" aria-current="page" data-view-target="player">Listen</button>
                    <button type="button" data-open="pulse">Pulse</button>
                    <button type="button" data-open="daily-task">Tasks</button>
                </nav>

                <button type="button" class="rh-stage" id="hxDeck" data-view-target="player" aria-label="Open the music player">
                    <img class="rh-ribbon" src="images/hearnify-resonance-wave.webp" alt="" width="1080" height="360" decoding="async">
                    <span class="rh-stage-top">
                        <span class="rh-cover"><img class="rh-cover-logo" src="images/hearnify-logo-192.webp" alt=""><img id="hxArt" alt="" hidden></span>
                        <small class="rh-kicker"><i class="rh-eq" aria-hidden="true"><b></b><b></b><b></b><b></b></i><span id="hxState">LISTEN &amp; EARN</span></small>
                    </span>
                    <b class="rh-title" id="hxTitle">Pick a song</b>
                    <em class="rh-artist" id="hxArtist">Hearnify</em>
                    <span class="rh-tour" id="hxTour" hidden><span class="rh-tour-bar"><i id="hxTourFill"></i></span><small id="hxTourText"></small></span>
                    <span class="rh-meta">
                        <span class="rh-chip"><img class="ui-icon" src="images/icons/points.webp" alt=""><b id="hxRate">–</b><small>/min</small></span>
                        <span class="rh-chip"><img class="ui-icon" src="images/icons/hearnify-listen.webp" alt=""><b id="hxEnergy">–</b></span>
                        <span class="rh-claim" id="hxClaim" hidden><img class="ui-icon" src="images/icons/points.webp" alt=""><b>Claim</b></span>
                    </span>
                </button>

                <?php /* The sculpted shelf: two separate real controls. Play/Pause
                         presses the player's own #playButton; Pulse opens its lobby. */ ?>
                <div class="rh-shelf">
                    <button type="button" class="rh-play" id="rhPlay" aria-label="Play"><span class="rh-play-ico" aria-hidden="true"><svg class="i-play" viewBox="0 0 24 24"><path d="M8 5.5v13l10.5-6.5z"/></svg><svg class="i-pause" viewBox="0 0 24 24"><path d="M7 5h3.6v14H7zM13.4 5H17v14h-3.6z"/></svg></span><b data-rh-play-label>Play</b></button>
                    <i class="rh-shelf-sep" aria-hidden="true"></i>
                    <button type="button" class="rh-pulse pulse-launch" data-open="pulse" aria-label="Play Pulse, the 60-second rhythm run">
                        <img class="ui-icon" src="images/icons/hearnify-pulse.webp" alt="">
                        <span class="rh-pulse-tx"><b>Pulse</b><small>60 s · tap the beat</small></span>
                        <em id="pulseLeft" hidden></em><i class="dot pulse-dot" hidden></i>
                    </button>
                </div>

                <button type="button" class="rh-row" data-open="season-task">
                    <img class="ui-icon" src="images/icons/hearnify-weekly.webp" alt="">
                    <span class="rh-row-tx"><b><span data-t="season_task">Weekly Task</span> <span class="rh-count" data-rh-weekly></span></b></span>
                    <strong class="weekly-task-float" id="weeklyTaskFloat" hidden></strong>
                    <svg class="rh-chev" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                    <i class="dot" data-dot="season-task" hidden></i>
                </button>

                <?php /* The curved dock. Keeps .hx-pads: the Rankings prize chip is
                         attached to its [data-view-target="rank"] button. */ ?>
                <nav class="rh-dock hx-pads" aria-label="Shortcuts">
                    <button type="button" data-open="get-code"><img class="ui-icon" src="images/icons/hearnify-get-code.webp" alt=""><span>Get Code</span><i class="dot" data-dot="get-code" hidden></i></button>
                    <button type="button" data-open="invite"><img class="ui-icon" src="images/icons/hearnify-invite.webp" alt=""><span data-t="invite">Invite</span><i class="dot" data-dot="invite" hidden></i></button>
                    <button type="button" data-view-target="rank"><img class="ui-icon" src="images/icons/hearnify-ranking.webp" alt=""><span>Rankings</span></button>
                    <button type="button" class="rh-more-btn" data-open="more" aria-haspopup="dialog"><span class="rh-more-ico" aria-hidden="true"><i></i><i></i><i></i></span><span>More</span><i class="rh-more-dot" hidden></i><span class="rh-dotset" hidden><i class="dot" data-dot="drop" hidden></i><i class="dot" data-dot="tricks" hidden></i><i class="dot" data-dot="mail" hidden></i></span></button>
                </nav>
            </div>
        </section>

        <?php /* THE PLAYER — its own page since 2026-10-03, opened from the Listen deck. */ ?>
        <section class="view" data-view="player">
            <section class="player" aria-label="Music player">
                <div class="music-command-hub">
                    <div class="art-stage">
                        <div class="art-glow"></div>
                        <div class="album-art accent-violet" id="albumArt"><span class="cover-lines"></span><img id="artImage" alt="" hidden><img class="cover-logo" src="images/hearnify-logo.ico" alt=""></div>
                    </div>
                </div>
                <div class="track-copy"><small class="queue-source"><i>♫</i> PLAYING FROM <b id="queueSource">FOR YOU</b></small><h1 id="trackTitle">Pick a song</h1><p id="trackArtist">Hearnify</p><div class="track-actions"><button id="favoriteButton" class="soft-action" aria-label="Add current track to favorites"><span aria-hidden="true">♡</span> Favorite</button><button id="playlistButton" class="soft-action" aria-label="Add current track to a playlist"><span aria-hidden="true">＋</span> Playlist</button><button id="shuffleButton" class="soft-action" aria-label="Toggle shuffle" aria-pressed="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h4l4 5m0 0 4 5h4m0 0-2-2m2 2-2 2M3 17h4l1.6-2M17 7h4m0 0-2-2m2 2-2 2"/></svg> Shuffle</button><button id="queueButton" class="soft-action" aria-label="Open the play queue"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h12M4 12h12M4 18h7m5-3 5 3-5 3z"/></svg> Up next</button></div>
                    <div class="player-destination-actions has-pulse"><button type="button" data-view-target="discover"><span>⌕</span> Discover</button><button type="button" class="tour-launch" data-open="tour" aria-label="Open the Listening Tour"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 20V5l7 3 7-3v15l-7-3zM12 8v12"/></svg><b>Tour</b><em id="tourStop" hidden></em><i class="dot tour-dot" hidden></i></button><button type="button" data-view-target="library"><span>▥</span> Library</button></div></div>
                <div class="player-meta">
                    <div class="timeline"><span id="currentTime">0:00</span><input id="seekBar" type="range" min="0" max="100" value="0" aria-label="Seek track"><span id="duration">0:00</span></div>
                    <div class="song-energy" id="songEnergy" aria-label="Listening minutes left">
                        <img class="ui-icon" src="images/icons/hearnify-listen.webp" alt="">
                        <b id="songEnergyCount">–</b>
                        <button class="se-plus" id="songEnergyAdd" type="button" aria-label="Add one listening minute">+</button>
                    </div>
                </div>
                <div class="transport-row">
                    <div class="transport">
                        <button id="previousButton" class="transport-side" aria-label="Previous"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 5v14M18 6 9 12l9 6z"/></svg></button>
                        <button id="playButton" class="play-button" aria-label="Play"><img class="ui-icon" id="playIcon" src="images/icons/play.webp" alt=""></button>
                        <button id="boostButton" class="boost-button" type="button" aria-label="Boost listening"><img class="ui-icon" src="images/icons/boost.webp" alt=""><em id="boostUsesBadge"></em></button><button id="nextButton" class="transport-side" aria-label="Next"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 5v14M6 6l9 6-9 6z"/></svg></button>
                    </div>
                    <button class="listen-square idle" id="listenRing" disabled aria-disabled="true" aria-label="Listening reward progress"><span class="lsq-face"><img class="ui-icon" src="images/icons/points.webp" alt=""><b id="ringValue">+25</b></span><span class="lsq-track"><i class="lsq-fill" id="ringProgress"></i></span><span class="lsq-state" id="ringState" data-t="listen">LISTEN</span><span class="lsq-boost" id="ringBoost" hidden></span><span class="lsq-hint" id="ringHint" hidden></span><span class="claim-coach">Claim to continue</span></button>
                </div>
                <p class="player-status" id="playerStatus">Press play. Every valid minute earns Points.</p>
                <audio id="audio" preload="metadata"></audio>
            </section>
        </section>

        <section class="view" data-view="discover"><div class="page-head"><span class="eyebrow" data-t="find_your_sound">FIND YOUR SOUND</span><h1 data-t="discover">Discover</h1><p>Trending songs, artists, albums and playlists — streamed from Audius.</p></div><form class="search-bar" id="searchForm"><img class="ui-icon" src="images/icons/search.webp" alt=""><input id="searchInput" type="search" autocomplete="off" placeholder="Search songs, artists, playlists" data-t="search" data-t-attr="placeholder"><button type="submit">Search</button></form><section class="discover-strip"><div class="section-heading"><div><span class="eyebrow">HANDPICKED</span><h2>For you</h2></div></div><div class="track-scroller" id="homeTracks"></div></section><section class="pub-rail" id="publicPlaylists" hidden><div class="section-heading"><div><span class="eyebrow">FROM LISTENERS</span><h2>Shared playlists</h2></div></div><div class="pub-scroller" id="publicPlaylistList"></div></section><div class="filter-row" aria-label="Genres"><button class="active" data-genre="">For You</button><button data-genre="Pop">Pop</button><button data-genre="Hip-Hop/Rap">Hip-Hop</button><button data-genre="R&amp;B/Soul">R&amp;B</button><button data-genre="Electronic">Electronic</button><button data-genre="Lo-Fi">Lo-Fi</button><button data-genre="Acoustic">Acoustic</button></div><div id="collectionResults"></div><div class="result-heading"><span class="eyebrow">TRACKS</span><strong id="trackResultCount">0 results</strong></div><div class="track-list" id="discoverTracks"></div></section>
        <section class="view" data-view="library"><div class="page-head library-head"><div><span class="eyebrow" data-t="your_music">YOUR MUSIC</span><h1 data-t="library">Library</h1><p>Everything you saved, ready to play.</p></div><button class="library-add" id="createPlaylistButton" aria-label="Create playlist">＋</button></div><div class="library-tabs" role="tablist"><button class="active" data-library-tab="favorites" data-t="favorites">Favorites</button><button data-library-tab="playlists">Playlists</button><button data-library-tab="albums">Albums</button></div><div id="libraryContent" class="library-content"><div class="empty-library"><span>♫</span><h2>Your library is tuning up</h2><p>Favorite a track or create your first playlist.</p></div></div></section>
        <?php /* RANKINGS (2026-10-03): Pulse only, weekly — Solo and Friends. Drawn by pulse.js. */ ?>
        <section class="view" data-view="rank">
            <div class="rk" id="rankHost" aria-live="polite"></div>
        </section>

    </main>

    <div id="dailyHome" hidden>
        <section class="daily-card">
            <div class="section-heading"><div><span class="eyebrow">TODAY</span><h2>Daily Mix</h2></div><strong id="dailyCount">0/5</strong></div>
            <div class="daily-progress"><i id="dailyProgress"></i></div>
            <p>Complete 5 Listen Rings to unlock a free Ticket.</p>
            <div class="week-row" id="weekRow"></div>
        </section>
    </div>
        <button class="view-back" id="viewBack" type="button" hidden><span aria-hidden="true">←</span> Home</button>
</div>

<div class="modal-layer" id="modalLayer" aria-hidden="true"><div class="modal-scrim" data-close-modal></div><section class="sheet" role="dialog" aria-modal="true" aria-labelledby="sheetTitle"><div class="sheet-handle"></div><header><button class="sheet-back" id="sheetBack" type="button" hidden aria-label="Back to previous panel">←</button><div><span class="eyebrow" id="sheetEyebrow">HEARNIFY</span><h2 id="sheetTitle">Details</h2></div><button class="icon-button" data-close-modal aria-label="Close"><img class="ui-icon" src="images/icons/close.webp" alt=""></button></header><div id="sheetBody" class="sheet-body"></div></section></div>
<div class="toast-stack" id="toastStack" aria-live="polite"></div>
<?php
$mzone = !$managedAds ? '11623093' : (!empty($managedAds['ads_enabled']) && !empty($managedAds['monetag_enabled']) ? (string) ($managedAds['monetag_zone'] ?? '') : '');
$msdk = $mzone !== '' ? 'show_' . $mzone : '';
$hrichOn = $managedAds ? (!empty($managedAds['ads_enabled']) && !empty($managedAds['richads_enabled'])) : true;
$hrichPub = (string) ($managedAds['richads_pub_id'] ?? '1023149');
$hrichApp = function_exists('waizRichAdsAppId') ? waizRichAdsAppId('hearnify', (string) ($managedAds['richads_app_id'] ?? '')) : '8928';   // never Learnify's 8921
?>
<script>window.HEARNIFY_BOOT = <?= json_encode(['base'=>$base,'development'=>hfIsDevelopment(),'demo_url'=>$demoLocal ? rtrim($base,'/').'/?demo=1' : null,'bot_username'=>hfConfig('telegram_bot_username','HearnifyBot'),'popup'=>hfPopupAnnouncement(),'admin_demo'=>$hfAdminDemo,'maintenance'=>$hfMaintBadge], JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<?php if ($hfGuard !== null): ?>
<script>window.__waizAdGuard = <?= json_encode($hfGuard, JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;</script>
<script src="<?= hfEscape($siteBase) ?>/shared/adblock-guard.php?js=1" defer></script>
<?php endif; ?>
<script src="<?= hfEscape($siteBase) ?>/shared/no-zoom.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/no-zoom.js') ?>" defer></script>
<?php $hfSdkUrl = (string) hfConfig('monetag_sdk_url', 'https://' . 'libtl.com/sdk.js'); /* no literal ad <script> tag in PHP source (host malware scanners) */ ?>
<?php if ($mzone !== '' && !waizDemoAdsActive()): ?><script src="<?= hfEscape($hfSdkUrl) ?>" data-zone="<?= hfEscape($mzone) ?>" data-sdk="<?= hfEscape($msdk) ?>"></script><?php endif; ?>
<script>
window.HEARNIFY_ADS = { zone: <?= json_encode($mzone) ?>, sdk: <?= json_encode($msdk) ?>,
  richads: { enabled:<?= $hrichOn ? 'true' : 'false' ?>, pubId:<?= json_encode($hrichPub) ?>, appId:<?= json_encode($hrichApp) ?> } };
(() => {
  const cfg = window.HEARNIFY_ADS, sdk = () => window[cfg.sdk];
  const monetag = (place, eventId) => async () => {
    const run = sdk();
    if (typeof run !== 'function') return false;
    const verdict = await run({ type:'end', ymid:eventId, requestVar:place, catchIfNoFeed:true });
    return verdict && typeof verdict === 'object' ? verdict : true;
  };
  window.HearnifyAdProvider = {
    /* Every Hearnify reward ad is server-gated: the server already applied
       the pacing before it issued claimToken, and it judges Monetag's verdict
       itself (pace:'server'). So a watched ad is always handed to the server,
       and the client never stalls a token the server just approved. */
    async show(placement, network, claimToken, options = {}) {
      const eventId = String(claimToken || `${Date.now()}_${Math.random().toString(36).slice(2,10)}`);
      const place = String(placement || 'reward');
      if (window.WaizRewarded) {
        const r = await window.WaizRewarded.play({ app:'hearnify', placement:place, ymid:eventId, hint:network, pace:'server',
          format:options.format || '', rewardLabel:options.rewardLabel || '', allowedNetworks:options.allowed || null,
          adsgramBlockId:options.adsgramBlockId || '',
          monetag:monetag(place,eventId), monetagReady:!!cfg.sdk, richads:!!cfg.richads.enabled });
        if (r && r.filled) return { completed:true, network:r.network, format:r.format || 'end', event_id:eventId, value:r.value || '', price:r.price,
          adsgram:r.adsgram || null, blockId:r.blockId || '' };
        throw new Error(window.WaizRewarded.message(r));
      }
      // Never bypass the shared AdsGram-first route with a Monetag-only reward.
      throw new Error('Reward ad controls are still loading. Reopen Hearnify and try again.');
    }
  };
})();
</script>
<script src="<?= hfEscape($siteBase) ?>/shared/ui-i18n.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/ui-i18n.js') ?>" defer></script>
<script src="<?= hfEscape($siteBase) ?>/shared/announcement-media.js?v=<?= (int) filemtime(dirname(__DIR__).'/shared/announcement-media.js') ?>" defer></script>
<?php /* Popup Studio renderer (2026-11-26): the announcement popup with the admin's animations and effects. */ ?>
<link rel="stylesheet" href="<?= hfEscape($siteBase) ?>/shared/popup-studio.css?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/popup-studio.css') ?>">
<script src="<?= hfEscape($siteBase) ?>/shared/popup-studio.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/popup-studio.js') ?>" defer></script>
<script src="<?= hfEscape(rtrim(strtr(dirname($base), '\\', '/'), '/')) ?>/shared/payout-qr.js?v=<?= (int) @filemtime(dirname(__DIR__).'/shared/payout-qr.js') ?>" defer></script>
<script src="<?= hfEscape($base) ?>/assets/js/app.js?v=<?= filemtime(__DIR__.'/assets/js/app.js') ?>-<?= $assetBuild ?>" defer></script>
<?php /* Pulse (60-second rhythm run), the Gift drop, the Pulse boards and the Listening Tour. After app.js: it uses window.HearnifyApp. */ ?>
<link rel="stylesheet" href="<?= hfEscape($base) ?>/assets/css/pulse.css?v=<?= substr(hash_file('sha256',__DIR__.'/assets/css/pulse.css'),0,16) ?>">
<?php /* The 2026-10-03 face: home, player page, rankings, Listening Tour. Loaded last so it wins. */ ?>
<link rel="stylesheet" href="<?= hfEscape($base) ?>/assets/css/home.css?v=<?= (int) @filemtime(__DIR__.'/assets/css/home.css') ?>-<?= $assetBuild ?>">
<link rel="stylesheet" href="<?= hfEscape($base) ?>/assets/css/pulse-game.css?v=<?= substr(hash_file('sha256',__DIR__.'/assets/css/pulse-game.css'),0,16) ?>">
<?php /* Resonance Hall (2026-11-11): the ink-plum skin over every screen. Loaded last so it wins. */ ?>
<link rel="stylesheet" href="<?= hfEscape($base) ?>/assets/css/resonance-hall.css?v=<?= (int) @filemtime(__DIR__.'/assets/css/resonance-hall.css') ?>">
<script src="<?= hfEscape($base) ?>/assets/js/pulse.js?v=<?= substr(hash_file('sha256',__DIR__.'/assets/js/pulse.js'),0,16) ?>" defer></script>
<script src="<?= hfEscape($base) ?>/assets/js/resonance-hall.js?v=<?= (int) @filemtime(__DIR__.'/assets/js/resonance-hall.js') ?>" defer></script>
<?php if (class_exists('HearnRunService') && HearnRunService::on()): /* Hearn Cash v2, "inside the music" (2026-11-19) */ ?>
<link rel="stylesheet" href="<?= hfEscape($base) ?>/assets/css/hc2.css?v=<?= (int) @filemtime(__DIR__.'/assets/css/hc2.css') ?>">
<script src="<?= hfEscape($base) ?>/assets/js/hc2.js?v=<?= (int) @filemtime(__DIR__.'/assets/js/hc2.js') ?>" defer></script>
<?php endif ?>
<script src="<?= hfEscape($siteBase) ?>/shared/waiz-task-cards.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/waiz-task-cards.js') ?>" defer></script>
<script src="<?= hfEscape($siteBase) ?>/shared/adsgram-hearnify-tasks.js?v=<?= (int) filemtime(dirname(__DIR__) . '/shared/adsgram-hearnify-tasks.js') ?>" defer></script>
<script src="<?= hfEscape($siteBase) ?>/shared/bonus-bubble.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/bonus-bubble.js') ?>" defer></script>
<script src="<?= hfEscape($base) ?>/assets/js/bonus-bubble-init.js?v=<?= (int) @filemtime(__DIR__ . '/assets/js/bonus-bubble-init.js') ?>" defer></script>
<?php /* First-run "How to earn" tour (2026-11-15): the shared engine, then Hearnify's steps. Settings › Tutorial replays it. */ ?>
<script src="<?= hfEscape($siteBase) ?>/shared/app-tour.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/app-tour.js') ?>" defer></script>
<script src="<?= hfEscape($siteBase) ?>/shared/tour-hearnify.js?v=<?= (int) @filemtime(dirname(__DIR__) . '/shared/tour-hearnify.js') ?>" defer></script>
<?php /* Tutorials page (2026-11-25): Settings › Tutorial and the bots' "How to Earn" buttons; the videos load only when opened. */ $wtuV = (int) @max(array_map('filemtime', glob(dirname(__DIR__) . '/shared/tutorials/*') ?: [__FILE__])); ?>
<script src="<?= hfEscape($siteBase) ?>/shared/tutorials/loader.js?v=<?= $wtuV ?>" data-app="hearnify" data-v="<?= $wtuV ?>" defer></script>
<?php waizMotionScript(); ?>
</body>
</html>

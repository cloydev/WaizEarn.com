<?php
declare(strict_types=1);

if (!defined('HEARNIFY_ROOT')) {
    define('HEARNIFY_ROOT', __DIR__);
}

$GLOBALS['hearnify_config'] = require HEARNIFY_ROOT . '/config/app.php';

date_default_timezone_set('Asia/Manila');
ini_set('display_errors', ($GLOBALS['hearnify_config']['env'] ?? 'production') === 'development' ? '1' : '0');
error_reporting(E_ALL);

// Inside the dashboard the session belongs to the dashboard, and it has already
// been released (dashboard/auth.php) so requests do not queue on its lock.
// Starting Hearnify's own session here would open an EMPTY one under another
// name and hand the page a CSRF token no dashboard request carries.
if (session_status() === PHP_SESSION_NONE && !defined('HEARNIFY_DASHBOARD_READ_ONLY')) {
    ini_set('session.use_strict_mode', '1');
    session_name('hearnify_session');
    $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0] ?? ''));
    $secureRequest = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $forwardedProto === 'https';
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 14,
        'path' => '/',
        // Telegram is an embedded HTTPS client. Cloudflare/reverse proxies may
        // present HTTP to PHP, so HTTPS must also be detected from the forwarded
        // protocol or the browser receives a cookie it will not reliably send.
        'secure' => $secureRequest,
        'httponly' => true,
        'samesite' => $secureRequest ? 'None' : 'Lax',
    ]);
    session_start();
    require_once dirname(__DIR__) . '/shared/session-gc.php';
    waizDiscardEmptySessionAtShutdown();
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: microphone=(), camera=(), geolocation=()');
/*
 * Content Security Policy.
 *
 * script-src stays tight — that is the directive that actually stops XSS, and
 * every script host here is one we deliberately load.
 *
 * connect-src and frame-src are open to https: ON PURPOSE. The previous policy
 * named libtl.com (where the Monetag SDK is served from) and nothing else, but
 * the SDK talks to a ROTATING set of delivery and tracking hosts at runtime.
 * The browser was blocking every one of them:
 *
 *   Connecting to 'https://my.rtmark.net/gid.js' violates ... connect-src
 *   Connecting to 'https://ill3.com/401/11623093?...' violates ... connect-src
 *   Uncaught (in promise) TypeError: Failed to fetch
 *
 * So every rewarded ad in Hearnify failed before it could be shown: the listener
 * got no reward and the ad was never counted as served. Ads are the only revenue
 * this app has, and a CSP block is completely silent — nothing in the UI or the
 * server logs says the ad died, which is why this survived unnoticed.
 *
 * Enumerating Monetag's hosts is not a fix: the list rotates, and the next
 * rotation would silently switch the money off again. The exposure from a broad
 * connect-src is that a script we already trust may reach another https host —
 * far cheaper than an invisible revenue outage. Learnify has shipped without any
 * CSP at all for the same reason; this keeps the protections that matter.
 *
 * The ad/DNS guard needs nothing added here, and that is worth stating so the
 * next person does not widen the policy "to be safe": its module is served
 * from our own origin (/shared/adblock-guard.php?js=1, covered by 'self') and
 * its probes are no-cors fetches to https ad hosts, already covered by
 * connect-src. If a probe host is ever moved to a directive this policy names
 * explicitly, it must be added there — a probe the CSP silently kills reads as
 * "blocked" and would lock out every player at once.
 */
/*
 * Ad-network script hosts.
 *
 * This app loads TWO networks: Monetag (libtl.com) and RichAds, whose Telegram
 * loader is https://richinfo.co/richpartners/telegram/js/tg-ob.js — index.php
 * writes that tag itself whenever the dashboard has RichAds switched on. The
 * policy below named only libtl.com, so the browser refused the RichAds script
 * on every single page load:
 *
 *   Loading the script 'https://richinfo.co/richpartners/telegram/js/tg-ob.js'
 *   violates the following Content Security Policy directive: "script-src …"
 *
 * RichAds therefore earned nothing in Hearnify, silently — the other three apps
 * ship no CSP at all, so the same tag has always worked there, and nothing in
 * this app said it had stopped. This is the second time a Hearnify-only CSP has
 * switched the money off (connect-src did it to Monetag, see below), so the
 * host list is now a SETTING as well: add a rotated host with
 * HEARNIFY_CSP_SCRIPT_EXTRA (space-separated) instead of shipping a release.
 */
$cspScriptExtra = (static function (): string {
    $extra = (string) (getenv('HEARNIFY_CSP_SCRIPT_EXTRA') ?: ($GLOBALS['hearnify_config']['csp_script_extra'] ?? ''));
    $out = [];
    foreach (preg_split('/[\s,]+/', trim($extra)) ?: [] as $host) {
        // Only absolute https origins, so a stray value cannot open the policy
        // to 'unsafe-inline', data: or a scheme this app never wants.
        if (preg_match('#^https://[A-Za-z0-9*.-]+(?::\d+)?$#', $host)) $out[] = $host;
    }
    return $out ? implode(' ', $out) . ' ' : '';
})();
header(
    /*
     * script-src and style-src are open to https: since 2026-09-22 — the THIRD
     * time a host list here switched the money off. RichAds' engine loads its
     * helpers from 7ool.net, its creatives from cdn.adx1.com and bmcdn10.com and
     * its fallback from Yandex; Monetag rotates creative hosts at show time. A
     * refused helper made RichAds' initialize() fail inside Telegram, so every
     * rewarded call answered "Reward ads are still loading". Learnify, PaldEarn
     * and Tracearn ship no CSP at all; this one keeps frame-ancestors, the
     * directive that actually protects the app.
     */
    "Content-Security-Policy: default-src 'self'; "
    . "script-src 'self' https: " . $cspScriptExtra . "'unsafe-inline' 'unsafe-eval' blob:; "
    . "style-src 'self' https: 'unsafe-inline'; "
    . "font-src 'self' https: data:; "
    . "worker-src 'self' blob:; "
    . "img-src 'self' data: https:; "
    . "media-src 'self' https: blob:; "
    . "connect-src 'self' https: wss:; "
    . "frame-src 'self' https:; "
    . "frame-ancestors https://web.telegram.org https://*.telegram.org;"
);

require_once HEARNIFY_ROOT . '/functions.php';
require_once dirname(HEARNIFY_ROOT) . '/shared/app-feedback.php';
require_once HEARNIFY_ROOT . '/services/MusicProviderInterface.php';
require_once HEARNIFY_ROOT . '/services/AudiusMusicProvider.php';
require_once HEARNIFY_ROOT . '/services/LibraryService.php';
require_once HEARNIFY_ROOT . '/services/CatalogueService.php';
require_once HEARNIFY_ROOT . '/services/RankingService.php';
require_once HEARNIFY_ROOT . '/services/AutobotService.php';
require_once HEARNIFY_ROOT . '/services/PointService.php';
require_once HEARNIFY_ROOT . '/services/PointHoldService.php';
require_once HEARNIFY_ROOT . '/services/InviteService.php';
require_once HEARNIFY_ROOT . '/services/EngagementService.php';
require_once HEARNIFY_ROOT . '/services/EnergyService.php';
require_once HEARNIFY_ROOT . '/services/BonusService.php';
require_once HEARNIFY_ROOT . '/services/TrackBoostService.php';
require_once HEARNIFY_ROOT . '/services/RecoupmentService.php';
require_once HEARNIFY_ROOT . '/services/HearnCashService.php';
require_once HEARNIFY_ROOT . '/services/HearnRunService.php';
require_once HEARNIFY_ROOT . '/services/ListeningService.php';
require_once HEARNIFY_ROOT . '/services/RedemptionService.php';
// Withdraw now is sent automatically on TON by the system wallet connected in Pald Earn (2026-11-13).
require_once HEARNIFY_ROOT . '/services/HearnTonPayout.php';
require_once HEARNIFY_ROOT . '/services/RewardService.php';
require_once HEARNIFY_ROOT . '/services/AdProviderInterface.php';
// Server-issued, single-use rewarded-ad tokens. Must load before any service
// that gates a reward behind an ad.
require_once HEARNIFY_ROOT . '/services/AdGateService.php';
// Pulse (60-second rhythm runs), the Listening Tour (weekly listening event,
// 2026-10-03; it replaced the Listening Rooms), the Gift drop.
require_once HEARNIFY_ROOT . '/services/PulseService.php';
require_once HEARNIFY_ROOT . '/services/TourService.php';
require_once HEARNIFY_ROOT . '/services/GiftService.php';
require_once HEARNIFY_ROOT . '/services/AnnouncementService.php';
require_once HEARNIFY_ROOT . '/services/ProgressionService.php';
// Invite guard (2026-11-13): the device of each request, and whether an invited friend may count.
require_once HEARNIFY_ROOT . '/services/InviteGuardService.php';
require_once HEARNIFY_ROOT . '/services/GetCodeService.php';
require_once HEARNIFY_ROOT . '/services/TricksService.php';
// Who counts as an admin here, and the ad/DNS guard's verdict for this
// session. Must load before the access guard runs, below.
require_once HEARNIFY_ROOT . '/services/AccessGuardService.php';
require_once dirname(HEARNIFY_ROOT) . '/shared/adblock-guard.php';
require_once dirname(HEARNIFY_ROOT) . '/shared/maintenance.php';

/*
 * The "coming soon" door reads wh_apps, which lives in the MAIN database —
 * Hearnify has no getDB(), so it hands the shared guard its own reader rather
 * than letting that file guess. Lazy: nothing connects unless the door is
 * actually consulted.
 */
$hfMainDbReader = static function (): ?PDO {
    static $db = null;
    if ($db instanceof PDO) return $db;
    $host = trim((string) hfConfig('learnify_db_host', ''));
    $name = trim((string) hfConfig('learnify_db_name', ''));
    $user = trim((string) hfConfig('learnify_db_user', ''));
    if ($host !== '' && $name !== '' && $user !== '') {
        try {
            return $db = new PDO("mysql:host={$host};dbname={$name};charset=utf8mb4", $user,
                (string) hfConfig('learnify_db_pass', ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 4]);
        } catch (Throwable $e) { error_log('Hearnify main DB (own copy of the login): ' . $e->getMessage()); }
    }
    /* No copy of the login here, or a stale one (2026-10-04: on live Hearnify
       never read Ad Management because of this): Learnify's own login. */
    require_once dirname(HEARNIFY_ROOT) . '/shared/app-dbs.php';
    return $db = waizMainPdo();
};
waizMaintenanceHubDb($hfMainDbReader);
/* Ad Management's settings (Monetag zone, RichAds on/off, the auto-ad gate,
   test mode) live in the same MAIN database. Without this reader every one of
   those switches was ignored here and Hearnify ran the shipped defaults. */
require_once dirname(HEARNIFY_ROOT) . '/shared/ad-management.php';
waizAdSettingsDb($hfMainDbReader);

/*
 * Resolve admin identity BEFORE index.php reaches waizMaintenanceGuard().
 * That ordering is the whole mechanism: the guard asks the shared latch, and
 * the latch is only set here. Without it an operator who closes Hearnify in
 * order to fix it is locked out of the app they just closed.
 */
AccessGuardService::boot();

// The migration is idempotent and keeps existing installations deployable
// without a fragile manual first-request ordering between app and dashboard.
if (!defined('HEARNIFY_DASHBOARD_READ_ONLY') && hfHasDatabase()) {
    hfEnsureBaseSchema();
    hfEnsureGameplaySchema();
}

<?php
/**
 * Learnify (new) — boot.
 *
 * ── THE ONE RULE THIS FILE EXISTS TO KEEP ────────────────────────────────────
 * A player who opens this app must find THEIR OWN account: the same points, the
 * same Waiz Cash, the same XP, the same redeem history, the same invites, the
 * same WaizCash Conversion Journey progress. Not a copy, not a migration — the
 * same rows in u450699559_waiz_ding.
 *
 * That is achieved two ways, and both matter:
 *
 *  1. THE SESSION IS IDENTICAL. The cookie name, the save path, the lifetime and
 *     the SameSite rules below are byte-for-byte what learnify/index.php sets.
 *     Change one of them and a signed-in player lands on an empty session and
 *     looks logged out — which is exactly the bug that used to make the old app
 *     say "please login first" at random.
 *
 *  2. THE BACKEND IS REUSED, NOT REWRITTEN. learnify/functions.php is required
 *     whole. It holds the economy, the rewards, the rank maths, the referral
 *     rules and the hidden conversion mechanics. Rewriting 19,925 proven lines
 *     is how you lose a plotwist or a balance. What this app replaces is the
 *     PRESENTATION — the 5,250-line index and the 10,890-line app.js — with a
 *     small, clean shell.
 *
 * So: new design, new page code, same brain, same data.
 */
declare(strict_types=1);

date_default_timezone_set('Asia/Manila');
ini_set('default_charset', 'UTF-8');

if (!headers_sent() && extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
    ob_start('ob_gzhandler');
}

/* ── Session: must match learnify/index.php exactly ───────────────────────── */
if (session_status() === PHP_SESSION_NONE) {
    // One store across the move (see functions.php): the old folder's while it
    // exists, this folder's own once it has become learnify/.
    $sessionPath = dirname(__DIR__) . '/learnify/uploads/sessions';
    if (!is_dir($sessionPath)) $sessionPath = __DIR__ . '/uploads/sessions';
    if (!is_dir($sessionPath)) @mkdir($sessionPath, 0775, true);

    // is_writable() alone is not proof: a full disk or a stale ACL still fails
    // at session_start(). Probe a real write, exactly as the old shell does.
    $usable = false;
    if (is_dir($sessionPath) && is_writable($sessionPath)) {
        $probe = $sessionPath . '/.probe';
        if (@file_put_contents($probe, '1') !== false) { @unlink($probe); $usable = true; }
    }
    if ($usable) session_save_path($sessionPath);
    elseif (is_writable(sys_get_temp_dir())) session_save_path(sys_get_temp_dir());

    $lifetime = 60 * 60 * 24 * 30;
    ini_set('session.gc_maxlifetime', (string) $lifetime);
    ini_set('session.use_strict_mode', '1');
    session_name('WAIZAPPSID');

    $https = (isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);

    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => $https ? 'None' : 'Lax',
    ]);
    @session_start();
    require_once dirname(__DIR__) . '/shared/session-gc.php';
    // This entry point starts the session itself, so functions.php's own
    // block (which sweeps) never runs for it: sweep here as well.
    waizMaybeSweepSessions();
    waizDiscardEmptySessionAtShutdown();
}

/* Local demo flag, set BEFORE functions.php reads it.
   waizDemoModeEnabled() is false unless the dashboard switch is on OR this
   session flag is set, and learnify/index.php sets it on ?demo=1. Without the
   same line here, opening /learnify/?demo=1 left the session signed out and
   every action answered "Please log in first" — which looks like a broken app
   rather than a missing flag. Hard-gated to localhost, exactly as the old
   shell gates it, so it can never arm on the live domain. */
require_once dirname(__DIR__) . '/shared/local-demo.php';
$__nlLocal = waizLocalDemoRequest();
if ($__nlLocal && (string) ($_GET['demo'] ?? '') === '1') {
    $_SESSION['waiz_demo_forced'] = 1;
    if (!isset($_GET['demo_as'])) unset($_SESSION['waiz_demo_as'], $_SESSION['user_id'], $_SESSION['waiz_auth_verified']);
}

if (!extension_loaded('pdo_mysql')) {
    http_response_code(500);
    exit('Database driver unavailable.');
}

/* The whole proven backend: economy, rewards, ranks, referrals, the journey. */
require_once __DIR__ . '/functions.php';
if (is_file(__DIR__ . '/lang.php')) require_once __DIR__ . '/lang.php';
if (function_exists('waizLocaleEngine')) waizLocaleEngine();

/* Local demo: ?demo=1 signs in as the demo account, ?demo_as= opens a real one.
   Both are hard-gated to localhost inside the functions they call. */
if (function_exists('waizDemoApplyOpenAs')) waizDemoApplyOpenAs();

/* Telegram sign-in from a top-level POST carrying initData — the same verified
   path the old app's standalone pages use. A player opening the Mini App for
   the first time has no session yet; without this they landed as a guest
   instead of on their own account. The client-side half (for a plain GET
   launch) lives in screens.js and calls the old telegram_auth handler. */
if (function_exists('waizMiniAppAuthFromRequest')) waizMiniAppAuthFromRequest();

$NL_UID = $_SESSION['user_id'] ?? null;
$NL_UID = is_numeric($NL_UID) ? (int) $NL_UID : 0;
// A user id without the verified flag is a stale or forged session. The old
// shell drops it rather than trusting it, and so does this one.
if ($NL_UID > 0 && empty($_SESSION['waiz_auth_verified'])) {
    unset($_SESSION['user_id']);
    $NL_UID = 0;
}
if ($NL_UID === 0 && function_exists('waizDemoAuthIfLocal')) {
    $tgLaunch = false;
    foreach (['tgWebAppData', 'tgWebAppStartParam', 'tgWebAppPlatform', 'tgWebAppVersion'] as $k) {
        if (trim((string) ($_GET[$k] ?? '')) !== '') { $tgLaunch = true; break; }
    }
    if (!$tgLaunch) waizDemoAuthIfLocal();
    $NL_UID = (int) ($_SESSION['user_id'] ?? 0);
}

/* ── Maintenance ──────────────────────────────────────────────────────────────
   Closing an app is an operating decision made in the dashboard; this app only
   obeys it. Admins are never gated — whoever is fixing it has to get in. */
require_once dirname(__DIR__) . '/shared/maintenance.php';
$NL_IS_ADMIN = false;
if ($NL_UID > 0) {
    try {
        $st = getDB()->prepare('SELECT is_admin FROM users WHERE id = ?');
        $st->execute([$NL_UID]);
        $NL_IS_ADMIN = (int) $st->fetchColumn() === 1;
    } catch (Throwable $e) { $NL_IS_ADMIN = false; }
}
waizMaintenanceGuard('learnify', [
    'name'   => 'Learnify',
    'bg'     => '#070B14',
    'panel'  => '#131B2E',
    'line'   => 'rgba(148,168,200,.16)',
    'text'   => '#E8EEFB',
    'muted'  => '#8FA0BD',
    'accent' => '#3B82F6',
    'mark'   => 'images/learnify-logo-192.webp',
], $NL_IS_ADMIN);

/* ── The player ───────────────────────────────────────────────────────────── */
$NL_USER = null;
if ($NL_UID > 0) {
    try {
        /* welcome_bonus_claimed_at and username_needs_setup are read because the
           welcome gift is only offered when the server would actually pay it:
           claimWelcomeBonus() refuses an account that has already claimed, and
           refuses one that has not chosen a username yet. Showing the dialog
           without checking both is how you build a button that always fails. */
        $st = getDB()->prepare(
            'SELECT id, user_code, username, avatar, points, waiz_cash, xp, level,
                    brainpass, brainpass_recharged_at, telegram_id, tg_user_id,
                    geo_country, status, is_admin, created_at,
                    welcome_bonus_claimed_at, username_needs_setup
               FROM users WHERE id = ? LIMIT 1');
        $st->execute([$NL_UID]);
        $NL_USER = $st->fetch(PDO::FETCH_ASSOC) ?: null;
        // 2026-11-26: the language the player picked themselves (instructions follow it) and their money sign — read
        // apart, so a database that does not have the money column yet still loads the player.
        if ($NL_USER) {
            try {
                $pref = getDB()->prepare('SELECT language_chosen, display_currency FROM users WHERE id = ? LIMIT 1');
                $pref->execute([$NL_UID]);
                $NL_USER += $pref->fetch(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) {
                try { $pref = getDB()->prepare('SELECT language_chosen FROM users WHERE id = ? LIMIT 1'); $pref->execute([$NL_UID]); $NL_USER += $pref->fetch(PDO::FETCH_ASSOC) ?: []; }
                catch (Throwable $e2) { /* neither column yet: auto language, country money */ }
            }
        }
    } catch (Throwable $e) {
        error_log('learnify user load: ' . $e->getMessage());
    }
}

/* ── Presence ───────────────────────────────────────────────────────────────
   The dashboard's "online now" (last_seen within 10 minutes) and "active last 5
   days" both read users.last_seen. The old app refreshes it from its get_user
   poll at most every 2 minutes; this app never touched it, so every player on
   the new app was invisible on the Overview. Same column, same 120s throttle,
   and the throttle lives in the WHERE so a busy player costs no write at all. */
if ($NL_UID > 0) {
    try {
        getDB()->prepare('UPDATE users SET last_seen = NOW()
                           WHERE id = ? AND (last_seen IS NULL OR last_seen < NOW() - INTERVAL 120 SECOND)')
               ->execute([$NL_UID]);
    } catch (Throwable $e) { /* presence is bookkeeping — never block the app on it */ }
}

/**
 * Get Code, as this app runs it: the reward the dashboard sets, plus the two
 * rules the operator added for the new app — a 2-page funnel (Monetag first,
 * between codes. Both are dashboard
 * settings (Rewards Manager → Get Code → Funnel) with those values as defaults.
 */
function nlCodeCfg(): array
{
    static $c = null;
    if ($c !== null) return $c;
    $s  = function_exists('getWaizCodeSettings') ? getWaizCodeSettings() : [];
    $ov = function_exists('getRewardSetting') ? getRewardSetting('getcode') : null;
    $ov = is_array($ov) ? $ov : [];
    return $c = [
        'active'        => (int) ($s['active'] ?? 1) === 1,
        'reward_points' => (int) ($s['reward_points'] ?? 20),
        'reward_xp'     => (int) ($s['reward_xp'] ?? 10),
        'reward_wc'     => (float) ($s['reward_wc'] ?? 0),
        'daily_limit'   => max(1, (int) ($s['daily_limit'] ?? 30)),
        'codes_per_token' => max(1, (int) ($s['codes_per_token'] ?? 3)),
        'reward_limit'  => max(1, (int) ($s['reward_limit'] ?? 5)),
        'countdown'     => max(3, min(60, (int) ($ov['countdown_seconds'] ?? ($s['countdown_seconds'] ?? 10)))),
        'pages'         => max(1, min(6, (int) ($ov['funnel_pages'] ?? 2))),
        'cooldown'      => max(0, min(3600, (int) ($ov['cooldown_seconds'] ?? 60))),
    ];
}

/* ── Server detector: language, currency and symbol ───────────────────────────
   Mirrors how Hearnify resolves a visitor. The player's stored country decides
   their currency, so a Cambodian reads ៛ and a Japanese account reads ¥ — the
   same table the dashboard's Currency Values page edits.

   POINTS NEVER MOVE: 1,000 points is ₱1 everywhere, for everyone. Only the
   currency the peso value is DISPLAYED in changes. */
$NL_COUNTRY = waizRequestCountryHint() ?: strtoupper(trim((string) ($NL_USER['geo_country'] ?? '')));
if (!waizValidCountry($NL_COUNTRY)) $NL_COUNTRY = waizDetectCountryShared();
if (!waizValidCountry($NL_COUNTRY)) $NL_COUNTRY = waizFallbackCountry();
$nlInitialLocale = waizResolveAppLocale((string) ($GLOBALS['userLang'] ?? ''), $NL_COUNTRY);
$NL_CURRENCY = $nlInitialLocale['currency'];
$NL_PPU = 1000.0 / $nlInitialLocale['rate'];
/* Use the same country and conversion rate as the redemption handler. */
if ($NL_UID > 0 && function_exists('waizUserRegionInfo')) {
    try {
        $nlRegion = waizUserRegionInfo($NL_UID);
        $NL_COUNTRY = (string) $nlRegion['country'];
        if (($nlRegion['currency'] ?? '') !== '') {
            $NL_CURRENCY = (string) $nlRegion['currency'];
            $NL_PPU = (float) ($nlRegion['points_per_unit'] ?? 1000);
            if ($NL_PPU <= 0) $NL_PPU = 1000.0;
        }
    } catch (Throwable $e) { /* keep the country's currency */ }
}
/* Money sign (2026-11-26): a currency the player picked in Settings › Language & money shows their balances in it —
   the same value, another sign. DISPLAY ONLY: the redemption handlers read waizUserRegionInfo() themselves, so every
   withdrawal is still quoted and paid in the payout currency. '' = follow the country. */
$NL_PAYOUT_CURRENCY = $NL_CURRENCY;
$NL_DISPLAY_PICK = function_exists('waizValidDisplayCurrency') ? waizValidDisplayCurrency((string) ($NL_USER['display_currency'] ?? '')) : '';
if ($NL_DISPLAY_PICK !== '' && $NL_DISPLAY_PICK !== $NL_CURRENCY) {
    $NL_PPU = waizDisplayPointsPerUnit((float) $NL_PPU, $NL_CURRENCY, $NL_DISPLAY_PICK);
    $NL_CURRENCY = $NL_DISPLAY_PICK;
}
$NL_CUR = function_exists('waizCurrency') ? waizCurrency($NL_CURRENCY)
        : ['symbol' => '₱', 'rate' => 1, 'step' => 1, 'dec' => 0, 'pos' => 'before', 'space' => false];

/** Waiz Cash → pesos: 1,000 WC = $1 = ₱60 (shared/cash-v2.php). */
function nlCashPhp(float $wc): float {
    return function_exists('waizCashPhpForUnits') ? waizCashPhpForUnits($wc) : $wc * 0.06;
}

/** Peso amount → the player's own money, exact (never step-rounded on a label). */
function nlMoney(float $php): string {
    global $NL_CUR, $NL_PPU;
    // Through points, so a USD account uses the operator's own points-per-dollar.
    $v    = $php * 1000 / ((float) $NL_PPU > 0 ? (float) $NL_PPU : 1000);
    $dec  = max((int) ($NL_CUR['dec'] ?? 0), ((float) ($NL_CUR['step'] ?? 1)) <= 1 ? 2 : 0);
    $num  = number_format($v, $dec);
    $gap  = !empty($NL_CUR['space']) ? ' ' : '';
    return ($NL_CUR['pos'] ?? 'before') === 'after' ? $num . $gap . $NL_CUR['symbol'] : $NL_CUR['symbol'] . $gap . $num;
}
/** Points → the player's money. 1,000 points = ₱1, always. */
function nlPointsMoney(int $points): string { return nlMoney($points / 1000); }

/** "1,000 points = ₱1.00", or "60,000 points = $1" where 1,000 points is worth less
    than one cent — a rounded "$0.02" would promise more than a point pays. */
function nlPointValueLabel(): string {
    global $NL_PPU, $NL_CUR;
    $ppu = (float) ($NL_PPU ?? 1000);
    return $ppu > 1000
        ? number_format($ppu) . ' points = ' . (string) ($NL_CUR['symbol'] ?? '₱') . '1'
        : '1,000 points = ' . nlMoney(1);
}

function nlEsc(?string $v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }

/** Avatar path that resolves from /learnify/. */
function nlAvatar(?string $avatar): string {
    $a = trim((string) $avatar);
    if ($a === '' || $a === 'default') return 'images/learnify-logo-192.webp';
    if (preg_match('#^(?:https?:)?//#i', $a) || str_starts_with($a, '/')) return $a;
    return '../' . ltrim($a, './');
}

/* BrainPass, self-healing: applies any recharge owed while the player was away.
   Max, recharge interval, per-ad grant and the daily cap are all dashboard
   settings — the spec's 20 / 30min / +5 / 10-a-day is configuration, not code. */
$NL_BP = ['brainpass' => 0, 'max' => 20, 'next_recharge_in' => 0];
if ($NL_UID > 0 && function_exists('getBrainPassState')) {
    $s = getBrainPassState($NL_UID);
    if (!empty($s['ok'])) $NL_BP = $s;
}

/* ── Language ─────────────────────────────────────────────────────────────────
   Loaded AFTER the user row, because nlLang() resolves the player's own stored
   language. This is the app's own phrase table — whole sentences written by a
   human — and it deliberately replaces the old client-side word-substitution
   pass, which produced "MY MGA KAIBIGAN" and "No nakabinbin kaibigan requests."
   by rewriting finished English sentences word by word. */
require_once __DIR__ . '/lib/i18n.php';
// Every other language: the whole interface, including text the client builds.
require_once __DIR__ . '/lib/i18n-ui.php';

/* Is the welcome gift still owed? Both conditions are the server's own, from
   claimWelcomeBonus(): never claimed, and the username is already chosen. */
$NL_WELCOME_POINTS = function_exists('waizWelcomeBonusPoints') ? waizWelcomeBonusPoints() : 500;
$NL_WELCOME_DUE = $NL_UID > 0
    && empty($NL_USER['welcome_bonus_claimed_at'])
    && (int) ($NL_USER['username_needs_setup'] ?? 0) !== 1;

/* The JSON endpoint (api.php) reads only signed_in from this. The page payload
   below loads every translation file, both phrase tables, the wallet list and
   mints a CSRF token — work every API call used to pay for and throw away (and
   the token made a cookie-less call leave a session file behind). */
if (defined('NL_API_REQUEST')) {
    $NL_BOOT = ['signed_in' => $NL_UID > 0, 'uid' => $NL_UID];
    return;
}

/* What the client needs that it cannot read off the DOM. */
$NL_BOOT = [
    'signed_in' => $NL_UID > 0,
    'uid'       => $NL_UID,
    // The first-run "How to earn" tour opens by itself for accounts younger than 14 days (shared/app-tour.js, 2026-11-14).
    'tour_new'  => $NL_USER !== null && (strtotime((string) ($NL_USER['created_at'] ?? '')) ?: 0) > time() - 14 * 86400,
    'lang'      => nlLang(),
    // Settings › Notifications (2026-11-26): @learnifyapp_bot's automatic updates, on unless the player turned them off.
    'bot_updates' => (static function () use ($NL_USER): bool {
        $tg = (int) (($NL_USER['telegram_id'] ?? 0) ?: ($NL_USER['tg_user_id'] ?? 0));
        if ($tg <= 0) return true;
        require_once dirname(__DIR__) . '/shared/bot-update-prefs.php';
        return waizBotUpdatesOn('learnify', $tg);
    })(),
    // The SAME phrase table the server rendered with. One dictionary, so a
    // string built in JS can never disagree with one built in PHP.
    't'             => nlClientPhrases(),
    'ui'            => nlUiDictionary(nlLang()),
    // 2026-11-12: with an English interface, instructions and "How it works" read in the country's language
    // (shared/help-language.php). null = English everywhere.
    // 2026-11-26: a language the player picked themselves (users.language_chosen) carries the instructions too.
    'help'          => (static function () use ($NL_COUNTRY, $NL_USER): ?array {
        require_once dirname(__DIR__) . '/shared/help-language.php';
        return waizHelpPayload((string) $NL_COUNTRY, nlLang(), !empty($NL_USER['language_chosen']));
    })(),
    'welcome_gift'  => $NL_WELCOME_DUE,
    'welcome_points' => $NL_WELCOME_POINTS,
    'user_code'  => (string) ($NL_USER['user_code'] ?? ''),
    // The member's referral link — the SAME link the invite card's "Open
    // Learnify" button carries (shared/share-previews.php waizShareBotUrl), so
    // the link shown and copied in the invite sheet can never differ from it.
    'invite_url' => (static function () use ($NL_USER): string {
        $bot = preg_replace('/[^A-Za-z0-9_]/', '', defined('LEARNIFY_BOT_USERNAME') ? (string) LEARNIFY_BOT_USERNAME : '') ?: 'learnifyapp_bot';
        $code = (string) preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($NL_USER['user_code'] ?? ''));
        return 'https://t.me/' . $bot . ($code !== '' ? '?startapp=' . rawurlencode($code) : '');
    })(),
    'avatar'     => (string) ($NL_USER['avatar'] ?? 'default'),
    // The site's URL base: "/waiz" on this machine, "" on the live domain where
    // the site IS the web root. Uploads are stored root-absolute ("/uploads/…"),
    // so the client needs this to point them at the right folder in both places.
    // Get Code reward + funnel rules, so the home screen can show what a code
    // pays before the player opens it.
    'getcode'    => $NL_UID > 0 ? nlCodeCfg() : null,
    'web_base'   => (static function (): string {
        $dir  = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/learnify/index.php')));
        return rtrim(str_replace('\\', '/', dirname($dir)), '/.');
    })(),
    'currency'  => $NL_CURRENCY,
    'symbol'    => (string) $NL_CUR['symbol'],
    'cur'       => ['rate' => $NL_PPU > 0 ? 1000 / $NL_PPU : 1, 'pos' => (string) ($NL_CUR['pos'] ?? 'before'), 'space' => !empty($NL_CUR['space']), 'cash_php' => nlCashPhp(1)],
    'country'   => $NL_COUNTRY,
    'brainpass' => $NL_BP,
    'api'       => 'api.php',
    // The platform's own token, not a second scheme. Every write this client
    // makes carries it, and api.php checks it with waizCsrfValid().
    'csrf'      => function_exists('waizCsrfToken') ? waizCsrfToken() : '',
    // Every wording of the server's "you are not signed in" answer, so the
    // client can recognise it, sign the player back in from Telegram and repeat
    // the request once, instead of showing it (2026-10-19).
    'login_first' => (static function (): array {
        $out = ['Please log in first.', 'Please login first.', 'Login first.', 'Not signed in.'];
        if (function_exists('loadLanguage')) {
            foreach (array_unique(['english', 'tagalog', 'indonesian', 'malay', (string) nlLang()]) as $l) {
                try { $t = (string) (loadLanguage($l)['login_first'] ?? ''); if ($t !== '') $out[] = $t; } catch (Throwable $e) {}
            }
        }
        return array_values(array_unique($out));
    })(),
    // Wallet marks come from waizWalletMethodIcon(), which is the one place
    // that knows where they live (repo root /images/wallet-methods/, not under
    // learnify/). Hardcoding the path in the client is how I already shipped
    // three 404s — the server hands over the real URLs instead.
    'wallets'   => (static function (): array {
        if (!function_exists('waizWalletMethods')) return [];
        $out = [];
        foreach (waizWalletMethods() as $key => $m) {
            $out[$key] = ['label' => (string) ($m['label'] ?? $key),
                          'icon'  => (string) ($m['icon_url'] ?? ''),
                          'hint'  => (string) ($m['placeholder'] ?? ''),
                          'type'  => (string) ($m['type'] ?? '')];
        }
        return $out;
    })(),
];

<?php
/* learnify: the old Learnify request handler, kept for its POST actions — the
   new app's legacy() calls, the standalone pages and anything still posting to
   learnify/index.php land here. Its old page UI is no longer served: a plain
   visit goes to the new app. */
if (!isset($_POST['action'])) { header('Location: ./', true, 302); exit; }
date_default_timezone_set('Asia/Manila');
ini_set('default_charset', 'UTF-8');

if (!headers_sent() && extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
    ob_start('ob_gzhandler');
}

header('Content-Type: text/html; charset=UTF-8');
// Configure session cookie settings BEFORE session_start(). This MUST match
// functions.php exactly — name 'WAIZAPPSID' + SameSite=None on HTTPS — so the SPA,
// the standalone pages (quiz/exam/get_code/get_brainpass) and their cross-page AJAX
// all share ONE session. It previously used the default PHPSESSID + SameSite=Lax,
// which is the MAIN SITE's cookie: a POST from a standalone page (authed under
// WAIZAPPSID) to index.php landed on that empty PHPSESSID session, so the user
// looked logged-OUT to index.php AJAX — which is exactly why the 1v1 invite popup
// (battle_state_home) never fired on quiz/get_code/get_brainpass, and a known cause
// of the Mini App intermittently showing "please login first".
if (session_status() === PHP_SESSION_NONE) {
    // One session store across the move: while the old learnify/ folder still
    // exists its store is the shared one; once this folder BECOMES learnify/ the
    // two paths are the same directory.
    $sessionPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'learnify' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessionPath)) $sessionPath = __DIR__ . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessionPath)) {
        @mkdir($sessionPath, 0775, true);
    }
    // is_writable() alone is not enough: a full disk or a stale ACL still makes
    // session_start() fail with "open(... sess_xxx) failed". Probe an actual
    // write and fall back to the system temp dir when it does not stick.
    $sessionUsable = false;
    if (is_dir($sessionPath) && is_writable($sessionPath)) {
        $probe = $sessionPath . DIRECTORY_SEPARATOR . '.probe';
        if (@file_put_contents($probe, '1') !== false) { @unlink($probe); $sessionUsable = true; }
    }
    if ($sessionUsable) {
        session_save_path($sessionPath);
    } else {
        $fallback = sys_get_temp_dir();
        if (is_dir($fallback) && is_writable($fallback)) session_save_path($fallback);
        error_log('Session path not writable, falling back: ' . $sessionPath);
    }
    $sessionLifetime = 60 * 60 * 24 * 30;
    ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
    ini_set('session.use_strict_mode', '1');
    session_name('WAIZAPPSID');
    // Inline HTTPS probe (functions.php's waizIsHttps() isn't loaded yet). Same
    // signals it checks, so index.php and functions.php agree on Secure/SameSite.
    $__waizHttps = (isset($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
    session_set_cookie_params([
        'lifetime' => $sessionLifetime,
        'path' => '/',
        'domain' => '',
        'secure' => $__waizHttps,
        'httponly' => true,
        'samesite' => $__waizHttps ? 'None' : 'Lax',
    ]);
    @session_start();
    // Every legacy POST used to skip the session cleanup (functions.php's
    // block never runs once the session is open): a cookie-less WebView call
    // left one empty sess_ file behind per request.
    require_once dirname(__DIR__) . '/shared/session-gc.php';
    waizMaybeSweepSessions();
    waizDiscardEmptySessionAtShutdown();
}
require_once dirname(__DIR__) . '/shared/local-demo.php';
$__waizDemoLocal = waizLocalDemoRequest();
if ($__waizDemoLocal && (string)($_GET['demo'] ?? '') === '1') {
    $_SESSION['waiz_demo_forced'] = 1;
}
if (!extension_loaded('pdo_mysql')) {
    die(json_encode(['ok' => false, 'msg' => 'PDO MySQL extension not loaded.']));
}
require_once __DIR__ . '/functions.php';
require_once dirname(__DIR__) . '/telegram_scheduler_pulse.php';
require_once __DIR__ . '/lang.php';
require_once __DIR__ . '/battle_functions.php'; // Friends + 1v1 Quiz Battle system
require_once __DIR__ . '/audio_functions.php'; // Custom background audio system

// Allow page partials (earn.php, profile.php) to be rendered by this shell.
define('WAIZ_PARTIAL_RENDER', true);

// LOCAL DEMO ONLY: ?demo_as=… opens the app as a real account from the local
// copy of production. Hard-gated inside waizDemoImpersonationAllowed().
if (function_exists('waizDemoApplyOpenAs')) waizDemoApplyOpenAs();

// Get current user and other initial data
$uid = $_SESSION['user_id'] ?? null;
$uid = is_numeric($uid) ? (int) $uid : null;
$uid = ($uid !== null && $uid > 0) ? $uid : null;
$hasVerifiedSession = !empty($_SESSION['waiz_auth_verified']);
if ($uid && !$hasVerifiedSession) {
    unset($_SESSION['user_id'], $_SESSION['last_repair_at']);
    $uid = null;
}

// LOCAL-ONLY DEMO AUTO-LOGIN: when the dashboard "Demo Mode" flag is ON and the
// request comes from localhost, sign in as a dedicated demo account so the mini
// app can be opened in a normal browser without Telegram. Hard-gated to local
// hosts (see waizDemoAuthIfLocal) so it can never activate on the live domain.
if ($uid === null && function_exists('waizDemoAuthIfLocal')) {
    $tgLaunchHint = false;
    foreach (['tgWebAppData', 'tgWebAppStartParam', 'tgWebAppPlatform', 'tgWebAppVersion'] as $tgKey) {
        if (isset($_GET[$tgKey]) && trim((string) $_GET[$tgKey]) !== '') {
            $tgLaunchHint = true;
            break;
        }
    }
    if (!$tgLaunchHint) {
        waizDemoAuthIfLocal();
    }
    $uid = $_SESSION['user_id'] ?? null;
    $uid = is_numeric($uid) ? (int) $uid : null;
    $uid = ($uid !== null && $uid > 0) ? $uid : null;
}

$isActionRequest = isset($_POST['action']);
// Invite guard (2026-11-13): the phone of this signed-in request, once per session (shared/invite-guard.php).
if ($uid && $isActionRequest && function_exists('waizInviteGuardSeen')) waizInviteGuardSeen((int) $uid);

// A VPN or proxy never locks a member out (2026-10-10). The only network check
// left is the ad-blocker / ad-blocking-DNS guard below (securityShouldBlockEarning).

// ---- Maintenance -------------------------------------------------------------
// Page loads only — an AJAX action mid-flight should fail on its own terms
// rather than receive an HTML page it cannot parse. File-backed, so it answers
// even while the database is being worked on. Admins are never gated: whoever
// is fixing the app has to be able to open it.
if (!$isActionRequest) {
    $lnMaint = dirname(__DIR__) . '/shared/maintenance.php';
    if (is_file($lnMaint)) {
        require_once $lnMaint;
        $lnAdmin = false;
        try {
            if ($uid) { $lnU = getUserById((int) $uid); $lnAdmin = $lnU && (int) ($lnU['is_admin'] ?? 0) === 1; }
        } catch (Throwable $e) { $lnAdmin = false; }   // DB down = not an admin, still gated
        waizMaintenanceGuard('learnify', [
            'name'   => 'Learnify',
            'bg'     => '#0A0F1C',
            'panel'  => '#161F33',
            'line'   => 'rgba(255,255,255,.10)',
            'text'   => '#FFFFFF',
            'muted'  => '#7E8AA6',
            'accent' => '#3B82F6',
            'mark'   => 'images/learnify-logo-256.png',
        ], $lnAdmin);
    }
}

if (!$isActionRequest) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
}

$user = null;
$userLang = normalizeLanguageCode((string) ($_SESSION['user_language'] ?? $_COOKIE['user_language'] ?? 'english'));
$isAdminUser = false;
$isPrimaryAdminUser = false;
$isManagerDashboardUser = false;
$ref_param = trim($_GET['ref'] ?? '');
// Remember the inviter's referral code so it survives the trip to register / Google
// sign-up (auto-fill + auto-credit the inviter). Set before any output.
if ($ref_param !== '' && !headers_sent()) {
    setcookie('waiz_ref', $ref_param, time() + 30 * 86400, '/');
    $_COOKIE['waiz_ref'] = $ref_param;
}

if (!$isActionRequest && $uid) {
    $user = getUserById($uid);
    if ($user && $user['status'] === 'suspended') {
        session_destroy();
        $user = null;
        $uid = null;
    }
    if ($user) {
        $isAdminUser = ($user['is_admin'] == 1);
        $isPrimaryAdminUser = $isAdminUser
            && (int) ($user['id'] ?? 0) === 1
            && strtolower((string) ($user['dashboard_role'] ?? '')) === 'admin';
        $isManagerDashboardUser = strtolower((string) ($user['dashboard_role'] ?? '')) === 'manager';
        $userLang = getUserLanguage($uid);
        $_SESSION['user_language'] = $userLang;
    }
}
// Admins (and Waiz VIPs) never see ads. Everyone else — including guests — loads the
// ad scripts so Monetag's verification crawler (which visits as a guest) can verify.
$adFree = userIsAdFree($user);
$adPageKey = waizCurrentAdPageKey($user);
$miniAppAdSettings = getMiniAppAdSettings();

/* Published reviews from signed-in players with activity (shared/reviews.php) — never anonymous device ratings,
   never a default score. 2026-10-21: the card used to print 5.0 and five stars when nobody had rated. */
function waizMiniAppRatingsSnapshot(): array {
    $out = ['count' => 0, 'average' => null];
    try {
        require_once dirname(__DIR__) . '/shared/reviews.php';
        $sum = waizReviewsSummary(getDB());
        $out['count'] = (int) $sum['count'];
        $out['average'] = $sum['average'] === null ? null : round((float) $sum['average'], 1);
    } catch (Throwable $e) {
        error_log('waizMiniAppRatingsSnapshot error: ' . $e->getMessage());
    }
    return $out;
}

$miniRatingsSnap = waizMiniAppRatingsSnapshot();

// Load language strings
function __(string $key): string {
    global $userLang;
    static $cache = [];
    $lang = normalizeLanguageCode($userLang ?: 'english');
    if (!isset($cache[$lang])) {
        try {
            require_once __DIR__ . "/lang.php";
            $cache[$lang] = loadLanguage($lang);
        } catch (Exception $e) {
            return $key;
        }
    }
    return $cache[$lang][$key] ?? $key;
}

// Safe wrapper: re-opens the session if an early session_write_close() released it.
//
// 2026-10-19 — the "Please log in first" on slow connections. Two rules:
//  1. The SAME verified account signing in again keeps its session ID. The app
//     re-runs Telegram sign-in once a day for a signed-in player (profile photo
//     sync) while its boot requests — snapshot, music, ticker, notices — are
//     still in flight with the current cookie. Regenerating there deleted the
//     session under them; strict mode then gave each one a brand-new EMPTY
//     session and its own Set-Cookie, and whichever response landed last (on
//     slow mobile data, often one of those) left the browser holding an empty
//     session: every modal answered "Please log in first".
//  2. When the session DOES change hands (a guest signing in, another account),
//     the ID still changes — that is the session-fixation defence — but the old
//     file is kept (false): requests already in flight with the old cookie read
//     the guest session they were sent with instead of minting new cookies. The
//     old file holds no identity, so the session sweep drops it within two days.
function regenerateSessionForLogin(int $userId = 0): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    if (session_status() !== PHP_SESSION_ACTIVE) return;
    if ($userId > 0 && (int) ($_SESSION['user_id'] ?? 0) === $userId && !empty($_SESSION['waiz_auth_verified'])) return;
    session_regenerate_id(false);
}

function respondJson(array $payload): void {
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        $json = json_encode([
            'ok' => false,
            'msg' => 'Response encoding failed.'
        ]);
    }
    die($json);
}

function normalizeReferralCodeInput(string $rawCode): string {
    $code = trim($rawCode);
    if ($code === '') {
        return '';
    }

    if (preg_match('/(?:\?|&)ref=([a-z0-9]+)/i', $code, $matches)) {
        $code = $matches[1];
    } elseif (preg_match('/^https?:\/\//i', $code)) {
        $query = parse_url($code, PHP_URL_QUERY);
        if (is_string($query) && $query !== '') {
            parse_str($query, $params);
            $code = (string) ($params['ref'] ?? $code);
        }
    }

    $code = preg_replace('/[^a-z0-9]/i', '', $code);
    return strtoupper((string) $code);
}

if (isset($_GET['download_app']) && $_GET['download_app'] === '1') {
    $apkPath = __DIR__ . DIRECTORY_SEPARATOR . 'Waiz Gamer 1.0 .apk';
    if (!is_file($apkPath)) {
        http_response_code(404);
        exit('File not found.');
    }

    if (ob_get_level()) {
        ob_end_clean();
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="Learnify 1.0.apk"');
    header('Content-Length: ' . filesize($apkPath));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: public');
    header('Expires: 0');
    readfile($apkPath);
    exit;
}

// --- AJAX ROUTER ---
if (isset($_POST['action'])) {
    set_error_handler(function($errno, $errstr, $errfile, $errline) {
        throw new ErrorException($errstr, 0, $errno, $errfile, $errline);
    });

    try {
        header('Content-Type: application/json');
        $action = $_POST['action'];
        // Auto-bot drips ride on regular app traffic (cheap 60s-gated no-op
        // when nothing is due or the feature was never configured).
        if (function_exists('waizAutobotTick')) {
            try { waizAutobotTick(); } catch (Throwable $e) {}
        }
        // Traffic-backed worker complements the CLI scheduler. GET_LOCK inside
        // the service prevents duplicate payouts when requests overlap.
        try {
            require_once dirname(__DIR__) . '/dashboard/services/CompanyUserAdminService.php';
            CompanyUserAdminService::runDueSchedules(10);
        } catch (Throwable $e) { error_log('Auto withdrawal worker: '.$e->getMessage()); }
        $uid = $_SESSION['user_id'] ?? null;
        // LOCAL DEMO ONLY: a page opened via exam.php/quiz.php (WAIZAPPSID session)
        // and an index.php AJAX call can land on different session names, so the
        // demo user looks logged-out to AJAX. Re-establish the demo session here.
        // HARD-gated to local requests (waizIsLocalRequest) + demo mode — it can
        // never run on the live host.
        if (!$uid && function_exists('waizIsLocalRequest') && waizIsLocalRequest()
            && function_exists('waizDemoModeEnabled') && waizDemoModeEnabled()
            && function_exists('waizDemoLogin')) {
            $demoUid = waizDemoLogin();
            if ($demoUid > 0) {
                $_SESSION['user_id'] = $demoUid;
                $_SESSION['waiz_auth_verified'] = 1;
                $uid = $demoUid;
            }
        }
        if ($uid && empty($_SESSION['waiz_auth_verified'])) {
            unset($_SESSION['user_id'], $_SESSION['last_repair_at']);
            $uid = null;
        }
        $currentUser = $uid ? getUserById($uid) : null;
        if ($currentUser && ($currentUser['status'] ?? '') === 'suspended') {
            session_destroy();
            $currentUser = null;
            $uid = null;
        }
        $isAdminUserAction = $currentUser && ($currentUser['is_admin'] == 1);
        $isManagerUserAction = $currentUser && (($currentUser['dashboard_role'] ?? 'user') === 'manager');
        $canManagePostsAction = $isAdminUserAction || $isManagerUserAction;

        // Release session file lock early so concurrent API requests don't queue.
        // Actions that write to $_SESSION are listed here and keep the lock.
        static $sessionWriteActions = ['login','register','logout','google_login','set_language',
            'register_verify_code','forgot_password_send_code','forgot_password_verify_code','forgot_password_reset',
            'get_user','start_waiz_code_flow','security_verify','waiz_adguard_report','telegram_auth','telegram_register',
            'tg_email_login_send_code','tg_email_login_verify_code',
            'account_merge_send_code','account_merge_verify_code','hero_drag_reward',
            // Account recovery (2026-11-28): restoring signs this session in as the restored account.
            'recovery_merge'];
        if (!in_array($action, $sessionWriteActions, true)) {
            session_write_close();
        }

        // CSRF gate (scoped to sensitive auth/wallet actions only — see
        // waizCsrfProtectedActions). Token comes from the X-Waiz-CSRF header
        // (SPA + standalone pages) or a csrf_token field. Reading $_SESSION
        // after the early session_write_close above is safe.
        if (in_array($action, waizCsrfProtectedActions(), true)) {
            $sentCsrf = (string) ($_SERVER['HTTP_X_WAIZ_CSRF'] ?? ($_POST['csrf_token'] ?? ''));
            if (!waizCsrfValid($sentCsrf)) {
                http_response_code(403);
                die(json_encode([
                    'ok' => false,
                    'csrf' => true,
                    'csrf_token' => waizCsrfToken(),
                    'msg' => 'Your session expired. Please refresh the page and try again.',
                ]));
            }
        }

        // Ad/DNS security gate (fail-open). Earning actions are blocked only when
        // the browser confidently reported a blocked ad resource; see
        // securityShouldBlockEarning(). Reading $_SESSION after the early
        // session_write_close above is safe — the array is still populated.
        if (in_array($action, getSecurityProtectedActions(), true)
            && securityShouldBlockEarning()
            && !userIsAdFree($uid ? getUserById((int) $uid) : null)) {
            die(json_encode([
                'ok' => false,
                'security' => true,
                'msg' => 'We could not reach enough supported ad providers from this connection to confirm rewards. Check your connection and any DNS or VPN filters, then try again.',
            ]));
        }

        if($uid&&!waizDemoModeEnabled()){
            require_once dirname(__DIR__).'/shared/social-membership.php';
            if(WaizSocial::protects('learnify',$action,$_POST)&&!WaizSocial::allowed(getDB(),(int)$uid,(int)(($currentUser['telegram_id']??0)?:($currentUser['tg_user_id']??0)))){
                http_response_code(403);die(json_encode(['ok'=>false,'join_required'=>true,'msg'=>'Join the three channels to continue.']));
            }
        }
        switch ($action) {
            // The SHARED guard's endpoint (shared/adblock-guard.php). The
            // browser module posts raw observations as JSON; the scoring, the
            // threshold and the verdict all live server-side, so a patched
            // client cannot talk its way out of a block.
            case 'waiz_adguard_report': {
                $agRaw = file_get_contents('php://input');
                $agReport = json_decode(is_string($agRaw) ? $agRaw : '', true);
                if (!is_array($agReport)) $agReport = $_POST;
                $agFlags = waizSharedAdGuard()
                    ? waizAdGuardRecordVerdict('learnify', $agReport, (string) (int) ($_SESSION['user_id'] ?? 0))
                    : ['blocked' => false];
                // Retire the old browser-only session flag. Earning endpoints
                // now consult the shared server-scored verdict above; the old
                // client flag could survive a WebView or ad-host hiccup.
                unset($_SESSION['security_ad_blocked']);
                if (waizSharedAdGuard()) $agFlags['message'] = waizAdGuardMessage('Learnify');
                die(json_encode(['ok' => true, 'data' => $agFlags]));
            }

            case 'security_verify':
                // Backward-compatible no-op for stale clients that still post
                // the old browser-only verdict. The shared probe is the only
                // server-side gate, so this request cannot set an earning lock.
                unset($_SESSION['security_ad_blocked']);
                die(json_encode(['ok' => true, 'blocked' => waizSharedAdGuardBlocked(), 'deprecated' => true]));
                break;

            case 'get_token_exchange_status':
                if (!$uid) die(json_encode(['ok' => false]));
                $db = getDB();
                $sync = syncInviteTokenRewards((int) $uid);
                $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE referred_by = ?");
                $stmt->execute([$uid]);
                $totalInvited = $stmt->fetchColumn();
                $qualifiedInvited = (int) ($sync['qualified_invites'] ?? getQualifiedInviteExchangeCount((int) $uid, 1));
                $tokensEarned = (int) ($sync['tokens_earned_from_invites'] ?? 0);
                $nextThreshold = $sync['next_threshold'] ?? null;
                $progress = $nextThreshold !== null ? min($qualifiedInvited, (int) $nextThreshold) : $qualifiedInvited;
                $totalNeeded = $nextThreshold !== null ? (int) $nextThreshold : max($qualifiedInvited, 1);
                die(json_encode([
                    'ok' => true,
                    'invite' => [
                        'total_invited' => (int)$totalInvited,
                        'qualified_invited' => (int)$qualifiedInvited,
                        'tokens_claimed' => (int)$tokensEarned,
                        'available_tokens' => 0,
                        'next_threshold' => $nextThreshold,
                        'total_needed' => $totalNeeded,
                        'can_claim' => false,
                        'progress' => $progress,
                        'awarded_tokens' => (int) ($sync['awarded_tokens'] ?? 0)
                    ]
                ]));
                break;

            case 'claim_invite_token':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $sync = syncInviteTokenRewards((int) $uid);
                if ((int) ($sync['awarded_tokens'] ?? 0) > 0) {
                    $awarded = (int) $sync['awarded_tokens'];
                    die(json_encode([
                        'ok' => true,
                        'msg' => "{$awarded} invite token" . ($awarded === 1 ? '' : 's') . " awarded automatically.",
                    ]));
                }

                $nextThreshold = $sync['next_threshold'] ?? null;
                $qualifiedInvited = (int) ($sync['qualified_invites'] ?? 0);
                if ($nextThreshold === null) {
                    die(json_encode([
                        'ok' => true,
                        'msg' => 'All invite token tiers are already completed.'
                    ]));
                }

                $remaining = max(0, (int) $nextThreshold - $qualifiedInvited);
                die(json_encode([
                    'ok' => false,
                    'msg' => "Invite tokens are now awarded automatically. Invite {$remaining} more friend" . ($remaining === 1 ? '' : 's') . " with at least 1 approved task to reach the next token tier ({$qualifiedInvited}/{$nextThreshold})."
                ]));
                break;

            // Settings › Notifications (2026-11-26): @learnifyapp_bot's automatic updates on/off for this player.
            case 'bot_updates':
                require_once dirname(__DIR__) . '/shared/bot-update-prefs.php';
                $tg = (int) ((($currentUser['telegram_id'] ?? 0) ?: ($currentUser['tg_user_id'] ?? 0)));
                if (!$uid || $tg <= 0) { respondJson(['ok' => false, 'msg' => 'Open Learnify from Telegram to change notifications.']); break; }
                try { $on = waizBotUpdatesSet('learnify', $tg, !empty($_POST['on'])); }
                catch (Throwable $e) { error_log('Learnify bot updates switch: ' . $e->getMessage()); respondJson(['ok' => false, 'msg' => 'Notifications could not be saved. Try again.']); break; }
                respondJson(['ok' => true, 'on' => $on]);
                break;

            // Money sign (2026-11-26): balances shown in the picked currency ('' = the country's). Display only.
            case 'set_display_currency':
                if (!$uid) { respondJson(['ok' => false, 'msg' => 'Sign in to change the money sign.']); break; }
                try { $picked = setUserDisplayCurrency((int) $uid, (string) ($_POST['currency'] ?? '')); }
                catch (DomainException $e) { respondJson(['ok' => false, 'msg' => $e->getMessage()]); break; }
                catch (Throwable $e) { error_log('Learnify money sign: ' . $e->getMessage()); respondJson(['ok' => false, 'msg' => 'The money sign could not be saved. Try again.']); break; }
                respondJson(['ok' => true, 'currency' => $picked]);
                break;

            case 'set_language':
                waizLocaleEngine();
                if (!waizIsKnownLanguage((string) ($_POST['language'] ?? ''))) {
                    respondJson(['ok' => false, 'msg' => __('invalid_language')]);
                    break;
                }
                $lang = normalizeLanguageCode((string) ($_POST['language'] ?? 'english'));
                $res = $uid ? setUserLanguage($uid, $lang) : in_array($lang, getSupportedLanguages(), true);
                if ($res) {
                    $_SESSION['user_language'] = $lang;
                    setcookie('user_language', $lang, [
                        'expires' => time() + (86400 * 365),
                        'path' => '/',
                        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
                        'httponly' => false,
                        'samesite' => 'Lax',
                    ]);
                    try {
                        $strings = loadLanguage($lang);
                    } catch (Throwable $e) {
                        $strings = loadLanguage('english');
                    }
                    // The region is returned so the client can repaint money in place
                    // instead of reloading the whole page to get it.
                    $freshRegion = ($uid && function_exists('waizUserRegionInfo')) ? waizUserRegionInfo((int) $uid) : null;
                    respondJson(['ok' => true, 'language' => $lang, 'strings' => $strings, 'region' => $freshRegion]);
                } else {
                    respondJson(['ok' => false, 'msg' => __('invalid_language')]);
                }
                break;

            case 'get_language':
                $lang = $uid
                    ? normalizeLanguageCode(getUserLanguage($uid))
                    : normalizeLanguageCode((string) ($_SESSION['user_language'] ?? $_COOKIE['user_language'] ?? 'english'));
                try {
                    $strings = loadLanguage($lang);
                } catch (Throwable $e) {
                    $lang = 'english';
                    $strings = loadLanguage($lang);
                }
                respondJson(['ok' => true, 'language' => $lang, 'strings' => $strings]);
                break;

            // ========== NOTIFICATIONS ==========
            case 'get_active_invites':
                if (!$uid) die(json_encode(['ok' => false]));
                $db = getDB();
                $stmt = $db->prepare("
                    SELECT u.id, u.username, u.avatar, u.level
                    FROM users u
                    WHERE u.referred_by = ? AND u.level >= 2
                    ORDER BY u.level DESC, u.username ASC
                ");
                $stmt->execute([$uid]);
                $active = $stmt->fetchAll();
                $stmt2 = $db->prepare("
                    SELECT u.id, u.username, u.avatar, u.level
                    FROM users u
                    WHERE u.referred_by = ?
                    ORDER BY u.level DESC, u.username ASC
                ");
                $stmt2->execute([$uid]);
                $all = $stmt2->fetchAll();
                $bonusTable = [];
                for ($lvl = 2; $lvl <= 6; $lvl++) {
                    $bonusTable[$lvl] = getInviteLevelBonusAmount($lvl);
                }
                die(json_encode(['ok' => true, 'active' => $active, 'all' => $all, 'level_bonuses' => $bonusTable]));
                break;

            // ========== EXISTING ACTIONS (REGISTER, LOGIN, ETC.) MODIFIED ==========
            case 'register':
                $username = trim($_POST['username'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';
                $confirm  = $_POST['confirm_password'] ?? '';
                $ref_code = normalizeReferralCodeInput((string) ($_POST['ref_code'] ?? ''));

                if (!$username || !$email || !$password || !$confirm)
                    die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                if (!filter_var($email, FILTER_VALIDATE_EMAIL))
                    die(json_encode(['ok' => false, 'msg' => 'Please enter a valid email address.']));
                if (strlen($password) < 8)
                    die(json_encode(['ok' => false, 'msg' => __('password_min_8')]));
                if ($password !== $confirm)
                    die(json_encode(['ok' => false, 'msg' => __('password_mismatch')]));
                if (strlen($username) < 6)
                    die(json_encode(['ok' => false, 'msg' => __('username_min_6')]));
                if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $username))
                    die(json_encode(['ok' => false, 'msg' => __('username_chars')]));
                if (preg_match('/admin/i', $username))
                    die(json_encode(['ok' => false, 'msg' => __('username_no_admin')]));

                $db = getDB();
                $hasEmailColumn = tableHasColumn($db, 'users', 'email');
                $s = $db->prepare("SELECT id FROM users WHERE username = ?");
                $s->execute([$username]);
                if ($s->fetch()) die(json_encode(['ok' => false, 'msg' => __('username_taken')]));

                if ($hasEmailColumn) {
                    $s = $db->prepare("SELECT id FROM users WHERE email = ?");
                    $s->execute([$email]);
                    if ($s->fetch()) die(json_encode(['ok' => false, 'msg' => 'This email is already registered.']));
                }

                do {
                    $user_code = str_pad(rand(10000000, 99999999), 8, '0', STR_PAD_LEFT);
                    $s = $db->prepare("SELECT id FROM users WHERE user_code = ?");
                    $s->execute([$user_code]);
                } while ($s->fetch());

                $hash = password_hash($password, PASSWORD_DEFAULT);

                try {
                    if (!$db->inTransaction()) {
                        $db->beginTransaction();
                    }

                    insertUserRow($db, [
                        'username' => $username,
                        'email' => $hasEmailColumn ? $email : null,
                        'phone' => null,
                        'password' => $hash,
                        'user_code' => $user_code,
                        'points' => 0,
                        'tokens' => 0,
                        'avatar' => 'default',
                        'wallet_name' => null,
                        'wallet_number' => null,
                        'username_changed' => 0,
                        'telegram_claimed' => 0,
                        'ref_entered' => 0,
                        'status' => 'active',
                        'created_at' => date('Y-m-d H:i:s'),
                        'last_seen' => date('Y-m-d H:i:s'),
                        'language' => 'english',
                    ]);

                    $s = $db->prepare("SELECT * FROM users WHERE user_code = ? AND username = ? ORDER BY id DESC LIMIT 1");
                    $s->execute([$user_code, $username]);
                    $user = $s->fetch();
                    if (!$user || (int) ($user['id'] ?? 0) <= 0) {
                        throw new RuntimeException('Failed to create the user account.');
                    }
                    $new_id = (int) $user['id'];

                    if ($ref_code) {
                        $s = $db->prepare("SELECT id FROM users WHERE UPPER(user_code) = ? AND id != ? ORDER BY id DESC LIMIT 1");
                        $s->execute([$ref_code, $new_id]);
                        $referrer = $s->fetch();
                        if ($referrer) {
                            $db->prepare("UPDATE users SET points = points + 500 WHERE id = ?")->execute([$new_id]);
                            insertPointsHistory($db, [
                                'user_id' => $new_id,
                                'source' => 'New User Bonus',
                                'points' => 500,
                                'status' => 'success',
                                'reason_detail' => 'New user referral bonus. Excluded from earned-points dashboard totals.',
                                'created_at' => date('Y-m-d H:i:s'),
                            ]);
                            insertReferralRow($db, [
                                'referrer_id' => (int) $referrer['id'],
                                'referred_id' => $new_id,
                                'rewarded' => 0,
                                'bonus_500_granted' => 0,
                                'created_at' => date('Y-m-d H:i:s'),
                            ]);
                            $db->prepare("UPDATE users SET ref_entered = 1, referred_by = ? WHERE id = ?")
                               ->execute([(int) $referrer['id'], $new_id]);
                            $user = getUserById($new_id);
                        }
                    }

                    $db->commit();
                } catch (Throwable $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    die(json_encode(['ok' => false, 'msg' => $e->getMessage() ?: 'Registration failed.']));
                }

                regenerateSessionForLogin((int) $new_id);
                $_SESSION['user_id'] = $new_id;
                $_SESSION['waiz_auth_verified'] = 1;
                die(json_encode(['ok' => true, 'user' => safeUser($user)]));
                break;

            case 'login':
                $username = trim($_POST['username'] ?? '');
                $password = $_POST['password'] ?? '';
                if (!$username || !$password) die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));

                $user = getUserByLoginIdentity($username);

                $isManagerLogin = $user
                    && strtolower((string) ($user['dashboard_role'] ?? 'user')) === 'manager'
                    && !empty($user['dashboard_password'])
                    && password_verify($password, (string) $user['dashboard_password']);

                if (!$user || (!password_verify($password, $user['password']) && !$isManagerLogin))
                    die(json_encode(['ok' => false, 'msg' => __('invalid_credentials')]));
                if ($user['status'] === 'suspended')
                    die(json_encode(['ok' => false, 'msg' => __('account_suspended')]));

                $db = getDB();
                if ($isManagerLogin && !password_verify($password, (string) $user['password'])) {
                    $db->prepare("UPDATE users SET password = ? WHERE id = ?")
                        ->execute([(string) $user['dashboard_password'], (int) $user['id']]);
                }
                regenerateSessionForLogin((int) $user['id']);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['waiz_auth_verified'] = 1;
                $db->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?")->execute([$user['id']]);
                repairMissingApprovedTaskTokenRewards((int) $user['id'], 10);
                $user = getUserById((int) $user['id']);
                die(json_encode(['ok' => true, 'user' => safeUser($user)]));
                break;

            case 'google_login':
                $credential = trim((string) ($_POST['credential'] ?? ''));
                // Inviter's referral code: from the request, falling back to the waiz_ref
                // cookie that was set when the user landed on an invite link (?ref=).
                $googleRef = (string) ($_POST['ref_code'] ?? ($_COOKIE['waiz_ref'] ?? ''));
                $googlePhoto = (string) ($_POST['photo'] ?? ''); // reliable Google avatar fallback
                $result = loginWithGoogleIdToken($credential, $googleRef, $googlePhoto);
                if (!$result['success']) {
                    die(json_encode(['ok' => false, 'msg' => $result['msg']]));
                }
                $user = $result['user'];
                if (($user['status'] ?? 'active') === 'suspended') {
                    die(json_encode(['ok' => false, 'msg' => __('account_suspended')]));
                }
                regenerateSessionForLogin((int) $user['id']);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['waiz_auth_verified'] = 1;
                repairMissingApprovedTaskTokenRewards((int) $user['id'], 10);
                $user = getUserById((int) $user['id']);
                die(json_encode([
                    'ok' => true,
                    'user' => safeUser($user),
                    'is_new_user' => !empty($result['is_new_user']),
                ]));
                break;

            // ========== WELCOME ONBOARDING (choose username + one-time bonus) ==========
            case 'check_username_available':
                $candidate = trim($_POST['username'] ?? '');
                if (strlen($candidate) < 6)
                    die(json_encode(['ok' => true, 'available' => false, 'reason' => __('username_min_6')]));
                if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $candidate))
                    die(json_encode(['ok' => true, 'available' => false, 'reason' => __('username_chars')]));
                if (preg_match('/admin/i', $candidate))
                    die(json_encode(['ok' => true, 'available' => false, 'reason' => __('username_no_admin')]));
                $db = getDB();
                $s = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1");
                $s->execute([$candidate, (int) ($uid ?? 0)]);
                $taken = (bool) $s->fetch();
                die(json_encode(['ok' => true, 'available' => !$taken, 'reason' => $taken ? __('username_taken') : '']));
                break;

            case 'complete_username_setup':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $db = getDB();
                $user = getUserById($uid);
                if (!$user) die(json_encode(['ok' => false, 'msg' => 'session_invalid']));
                if ((int) ($user['username_needs_setup'] ?? 0) !== 1)
                    die(json_encode(['ok' => true, 'user' => safeUser($user), 'msg' => 'Username is already set.']));

                $newUsername = trim($_POST['username'] ?? '');
                if (!$newUsername)
                    die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                if (strlen($newUsername) < 6)
                    die(json_encode(['ok' => false, 'msg' => __('username_min_6')]));
                if (strlen($newUsername) > 20)
                    die(json_encode(['ok' => false, 'msg' => 'Username must be 20 characters or less.']));
                if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $newUsername))
                    die(json_encode(['ok' => false, 'msg' => __('username_chars')]));
                if (preg_match('/admin/i', $newUsername))
                    die(json_encode(['ok' => false, 'msg' => __('username_no_admin')]));
                $s = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ? LIMIT 1");
                $s->execute([$newUsername, $uid]);
                if ($s->fetch())
                    die(json_encode(['ok' => false, 'msg' => __('username_taken')]));

                // Initial username pick: does not consume the one-time username change.
                $db->prepare("UPDATE users SET username = ?, username_needs_setup = 0 WHERE id = ?")
                   ->execute([$newUsername, $uid]);
                $user = getUserById($uid);
                die(json_encode(['ok' => true, 'user' => safeUser($user)]));
                break;

            case 'claim_welcome_bonus':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $res = claimWelcomeBonus((int) $uid);
                $user = getUserById((int) $uid);
                die(json_encode([
                    'ok' => !empty($res['success']),
                    'msg' => $res['msg'] ?? '',
                    'already_claimed' => !empty($res['already_claimed']),
                    'amount' => (float) ($res['amount'] ?? 0),
                    'user' => $user ? safeUser($user) : null,
                ]));
                break;

            case 'register_send_code':
                $username = trim($_POST['username'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';
                $confirm = $_POST['confirm_password'] ?? '';
                $refCode = trim($_POST['ref_code'] ?? '');
                if ($password !== $confirm) {
                    die(json_encode(['ok' => false, 'msg' => __('password_mismatch')]));
                }
                $res = startRegistrationEmailVerification($username, $email, $password, $refCode);
                die(json_encode([
                    'ok' => $res['success'],
                    'msg' => $res['msg'],
                    'already_registered' => !empty($res['already_registered']),
                    'cooldown_seconds' => $res['cooldown_seconds'] ?? 0,
                    'resend_remaining' => $res['resend_remaining'] ?? 0,
                ]));
                break;

            case 'register_resend_code':
                $username = trim($_POST['username'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';
                $confirm = $_POST['confirm_password'] ?? '';
                $refCode = trim($_POST['ref_code'] ?? '');
                if ($password !== $confirm) {
                    die(json_encode(['ok' => false, 'msg' => __('password_mismatch')]));
                }
                $_POST['resend'] = '1';
                $res = startRegistrationEmailVerification($username, $email, $password, $refCode);
                die(json_encode([
                    'ok' => $res['success'],
                    'msg' => $res['msg'],
                    'already_registered' => !empty($res['already_registered']),
                    'cooldown_seconds' => $res['cooldown_seconds'] ?? 0,
                    'resend_remaining' => $res['resend_remaining'] ?? 0,
                ]));
                break;

            case 'register_verify_code':
                $code = trim((string) ($_POST['code'] ?? ''));
                if ($code === '') {
                    die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                }
                $res = completeRegistrationEmailVerification($code);
                if (!$res['success']) {
                    die(json_encode([
                        'ok' => false,
                        'msg' => $res['msg'],
                        'already_registered' => !empty($res['already_registered']),
                    ]));
                }
                $user = $res['user'];
                regenerateSessionForLogin((int) $user['id']);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['waiz_auth_verified'] = 1;
                die(json_encode(['ok' => true, 'user' => safeUser($user)]));
                break;

            case 'logout':
                if ($uid) {
                    $db = getDB();
                    $db->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?")->execute([$uid]);
                }
                session_destroy();
                die(json_encode(['ok' => true]));
                break;

            case 'get_user':
                if (!$uid || $uid <= 0) die(json_encode(['ok' => false, 'msg' => 'login_required']));
                $guCsrf = waizCsrfToken();
                // Throttle expensive repair to once per 5 minutes using session timestamp.
                $guNow = time();
                $guLastRepair = (int)($_SESSION['last_repair_at'] ?? 0);
                $guDoRepair = ($guNow - $guLastRepair) >= 300;
                if ($guDoRepair) $_SESSION['last_repair_at'] = $guNow;
                // Release session lock NOW so concurrent requests aren't blocked.
                session_write_close();
                if ($guDoRepair) {
                    repairMissingApprovedTaskTokenRewards((int) $uid, 10);
                    updateUserLevel((int) $uid);
                }
                $user = getUserById($uid);
                if (!$user) die(json_encode(['ok' => false, 'msg' => 'session_invalid']));
                // Throttle last_seen update via the DB column (no session needed).
                $guLastSeenTs = strtotime($user['last_seen'] ?? '2000-01-01');
                if (($guNow - $guLastSeenTs) >= 120) {
                    getDB()->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?")->execute([$uid]);
                }
                die(json_encode(['ok' => true, 'user' => safeUser($user), 'csrf_token' => $guCsrf]));
                break;

            // ========== PROFILE UPDATE ==========
            case 'update_profile':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $db = getDB();
                $user = getUserById($uid);
                $updates = [];
                $params = [];

                $new_username = trim($_POST['username'] ?? '');
                if ($new_username && $new_username !== $user['username']) {
                    if ($user['username_changed'])
                        die(json_encode(['ok' => false, 'msg' => __('username_changed_once')]));
                    if (strlen($new_username) < 6)
                        die(json_encode(['ok' => false, 'msg' => __('username_min_6')]));
                    if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $new_username))
                        die(json_encode(['ok' => false, 'msg' => __('username_chars')]));
                    if (preg_match('/admin/i', $new_username))
                        die(json_encode(['ok' => false, 'msg' => __('username_no_admin')]));
                    $s = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                    $s->execute([$new_username, $uid]);
                    if ($s->fetch())
                        die(json_encode(['ok' => false, 'msg' => __('username_taken')]));
                    $updates[] = 'username = ?';
                    $params[] = $new_username;
                    $updates[] = 'username_changed = 1';
                }

                if (isset($_FILES['avatar']) && (int) ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $res = saveUploadedImage($_FILES['avatar'], 'uploads/avatars/', 'avatar');
                    if (!$res['ok']) die(json_encode(['ok' => false, 'msg' => $res['msg']]));
                    
                    // Delete old avatar file if it exists and is not 'default'
                    if ($user['avatar'] && $user['avatar'] !== 'default') {
                        deleteUploadedFileIfExists((string) $user['avatar']);
                    }
                    
                    $updates[] = 'avatar = ?';
                    $params[] = $res['path'];
                } elseif (isset($_POST['avatar_intent']) && $_POST['avatar_intent'] === '1') {
                    die(json_encode(['ok' => false, 'msg' => 'No profile photo was uploaded. Please choose an image again.']));
                } elseif (isset($_POST['use_default']) && $_POST['use_default'] === '1') {
                    // Delete old avatar file when switching to default
                    if ($user['avatar'] && $user['avatar'] !== 'default') {
                        deleteUploadedFileIfExists((string) $user['avatar']);
                    }
                    $updates[] = 'avatar = ?';
                    $params[] = 'default';
                }

                if ($updates) {
                    $params[] = $uid;
                    $db->prepare("UPDATE users SET " . implode(',', $updates) . " WHERE id = ?")->execute($params);
                }

                $user = getUserById($uid);
                die(json_encode(['ok' => true, 'user' => safeUser($user)]));
                break;

            // ========== UPDATE PHONE NUMBER ==========
            case 'update_phone':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $new_phone = trim($_POST['phone'] ?? '');
                if (!$new_phone) die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                if (!preg_match('/^\d{11}$/', $new_phone)) {
                    die(json_encode(['ok' => false, 'msg' => __('phone_11_digits')]));
                }
                
                $db = getDB();
                $user = getUserById($uid);
                
                // Check if new phone is already taken
                $st = $db->prepare("SELECT id FROM users WHERE phone = ? AND id != ?");
                $st->execute([$new_phone, $uid]);
                if ($st->fetch()) {
                    die(json_encode(['ok' => false, 'msg' => __('phone_taken')]));
                }
                
                // Update phone number
                $db->prepare("UPDATE users SET phone = ?, wallet_number = ? WHERE id = ?")->execute([$new_phone, $new_phone, $uid]);
                die(json_encode(['ok' => true, 'msg' => 'Phone number updated successfully!']));
                break;

            case 'set_theme':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $theme = strtolower(trim((string) ($_POST['theme'] ?? 'dark')));
                if (!in_array($theme, ['dark', 'light'], true)) {
                    die(json_encode(['ok' => false, 'msg' => 'Invalid theme mode.']));
                }

                $db = getDB();
                $db->prepare("UPDATE users SET ui_theme = ? WHERE id = ?")->execute([$theme, $uid]);
                $user = getUserById($uid);
                die(json_encode(['ok' => true, 'theme' => $theme, 'user' => safeUser($user)]));
                break;

            // ========== WALLET, PASSWORD, REDEEM, ETC. ==========
            case 'update_wallet':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $method = trim($_POST['method'] ?? '');
                $acc_name = trim($_POST['acc_name'] ?? '');
                $acc_number = trim((string) ($_POST['acc_number'] ?? ''));
                if (!array_key_exists($method, waizWalletMethods())) die(json_encode(['ok' => false, 'msg' => __('invalid_method')]));
                // QR wallet (2026-10-22): the holder name and an uploaded QR instead of a typed account.
                if (($_POST['payout_mode'] ?? '') === 'qr') {
                    try { waizEnsureWalletAddressSchema(getDB()); } catch (Throwable $e) {}
                    $saveRes = saveUserWalletQr((int) $uid, $method, $acc_name, (string) ($_POST['qr_image'] ?? ''));
                    if (!$saveRes['ok']) die(json_encode(['ok' => false, 'msg' => $saveRes['msg'] ?? 'Failed to save wallet.']));
                    die(json_encode(['ok' => true, 'msg' => __('wallet_saved'), 'wallets' => getUserWallets((int) $uid)]));
                }
                if (!$acc_name || !$acc_number) die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                $walletAccErr = waizValidateWalletAccount($method, $acc_number);
                if ($walletAccErr !== '') die(json_encode(['ok' => false, 'msg' => $walletAccErr]));

                try { waizEnsureWalletAddressSchema(getDB()); } catch (Throwable $e) {}
                $saveRes = saveUserWalletMethod((int) $uid, $method, $acc_name, $acc_number);
                if (!$saveRes['ok']) die(json_encode(['ok' => false, 'msg' => $saveRes['msg'] ?? 'Failed to save wallet.']));
                die(json_encode(['ok' => true, 'msg' => __('wallet_saved'), 'wallets' => getUserWallets((int) $uid)]));
                break;

            case 'get_account_info':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $res = getAccountInfoForUser((int) $uid);
                die(json_encode([
                    'ok' => $res['success'],
                    'msg' => $res['msg'] ?? '',
                    'email' => $res['email'] ?? '',
                    'email_verified' => $res['email_verified'] ?? 0,
                    'auth_provider' => $res['auth_provider'] ?? 'local',
                    'has_email' => $res['has_email'] ?? false,
                    'has_google' => $res['has_google'] ?? false,
                    'password_needs_setup' => !empty($res['password_needs_setup']),
                ]));
                break;

            case 'account_send_code':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $email = trim((string) ($_POST['email'] ?? ''));
                $res = startAccountEmailVerification((int) $uid, $email);
                die(json_encode([
                    'ok' => $res['success'],
                    'msg' => $res['msg'],
                    'mode' => $res['mode'] ?? null,
                    'pending_email' => $res['pending_email'] ?? null,
                    'cooldown_seconds' => $res['cooldown_seconds'] ?? 0,
                    'resend_remaining' => $res['resend_remaining'] ?? 0,
                ]));
                break;

            case 'account_resend_code':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $_POST['resend'] = '1';
                $email = trim((string) ($_POST['email'] ?? ''));
                $res = startAccountEmailVerification((int) $uid, $email);
                die(json_encode([
                    'ok' => $res['success'],
                    'msg' => $res['msg'],
                    'mode' => $res['mode'] ?? null,
                    'pending_email' => $res['pending_email'] ?? null,
                    'cooldown_seconds' => $res['cooldown_seconds'] ?? 0,
                    'resend_remaining' => $res['resend_remaining'] ?? 0,
                ]));
                break;

            case 'account_verify_code':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $code = trim((string) ($_POST['code'] ?? ''));
                if ($code === '') {
                    die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                }
                $res = completeAccountEmailVerification((int) $uid, $code);
                if (!$res['success']) {
                    die(json_encode(['ok' => false, 'msg' => $res['msg']]));
                }
                $user = getUserById((int) $uid);
                die(json_encode(['ok' => true, 'msg' => $res['msg'], 'user' => safeUser($user)]));
                break;

            case 'change_password':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $current = $_POST['current_password'] ?? '';
                $new     = $_POST['new_password'] ?? '';
                $confirm = $_POST['confirm_password'] ?? '';
                if (!$new || !$confirm) die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                if ($new !== $confirm) die(json_encode(['ok' => false, 'msg' => __('password_mismatch')]));
                if (strlen($new) < 8) die(json_encode(['ok' => false, 'msg' => __('password_min_8')]));

                $res = changeUserPassword($uid, $current, $new);
                die(json_encode(['ok' => $res['success'], 'msg' => $res['msg']]));
                break;

            case 'forgot_password_send_code':
                $email = trim($_POST['email'] ?? '');
                if ($email === '') {
                    die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    die(json_encode(['ok' => false, 'msg' => 'Please enter a valid email address.']));
                }
                $res = requestForgotPasswordEmailCode($email);
                if (!$res['success']) {
                    die(json_encode([
                        'ok' => false,
                        'msg' => $res['msg'],
                        'cooldown_seconds' => $res['cooldown_seconds'] ?? 0,
                        'resend_remaining' => $res['resend_remaining'] ?? 0,
                    ]));
                }
                die(json_encode([
                    'ok' => true,
                    'msg' => $res['msg'],
                    'cooldown_seconds' => $res['cooldown_seconds'] ?? 0,
                    'resend_remaining' => $res['resend_remaining'] ?? 0,
                ]));
                break;

            case 'forgot_password_resend_code':
                $email = trim($_POST['email'] ?? '');
                if ($email === '') {
                    die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    die(json_encode(['ok' => false, 'msg' => 'Please enter a valid email address.']));
                }
                $_POST['resend'] = '1';
                $res = requestForgotPasswordEmailCode($email);
                die(json_encode([
                    'ok' => $res['success'],
                    'msg' => $res['msg'],
                    'cooldown_seconds' => $res['cooldown_seconds'] ?? 0,
                    'resend_remaining' => $res['resend_remaining'] ?? 0,
                ]));
                break;

            case 'forgot_password_verify_code':
                $code = trim($_POST['code'] ?? '');
                if ($code === '') {
                    die(json_encode(['ok' => false, 'msg' => __('all_fields_required')]));
                }
                $res = verifyForgotPasswordEmailCode($code);
                die(json_encode(['ok' => $res['success'], 'msg' => $res['msg']]));
                break;

            case 'forgot_password_reset':
                $newPassword = $_POST['new_password'] ?? '';
                $confirmPassword = $_POST['confirm_password'] ?? '';
                $verifiedUserId = (int) ($_SESSION['forgot_password_verified_user_id'] ?? 0);
                $verifiedAt = (int) ($_SESSION['forgot_password_verified_at'] ?? 0);
                if ($verifiedUserId <= 0 || $verifiedAt <= 0 || (time() - $verifiedAt) > 900) {
                    unset($_SESSION['forgot_password_verified_user_id'], $_SESSION['forgot_password_verified_at']);
                    die(json_encode(['ok' => false, 'msg' => 'Recovery session expired. Please verify your account again.']));
                }
                if (strlen($newPassword) < 8) {
                    die(json_encode(['ok' => false, 'msg' => __('password_min_8')]));
                }
                if ($newPassword !== $confirmPassword) {
                    die(json_encode(['ok' => false, 'msg' => __('password_mismatch')]));
                }
                $res = completeForgotPasswordReset($verifiedUserId, $newPassword);
                if ($res['success']) {
                    unset(
                        $_SESSION['forgot_password_verified_user_id'],
                        $_SESSION['forgot_password_verified_at'],
                        $_SESSION['forgot_password_email_user_id'],
                        $_SESSION['forgot_password_email_address']
                    );
                }
                die(json_encode(['ok' => $res['success'], 'msg' => $res['msg']]));
                break;

            // ========== RANK SYSTEM (replaces levels) ==========
            case 'get_rank_data':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                updateUserLevel((int) $uid);
                $user = getUserById($uid);
                if (!$user) die(json_encode(['ok' => false]));
                $safe = safeUser($user);
                // Per-viewer tier rewards: same reward scale for all regions + a money value
                // label in the viewer's own currency (₱ local / $ international),
                // matching exactly what claimRankReward would pay them.
                $rankTiers = [];
                foreach (getRankTiers() as $tier) {
                    $tier['cash'] = waizRegionWc((int) $uid, (float) $tier['cash']);
                    $tier['points'] = waizRegionPoints((int) $uid, (int) $tier['points']);
                    $tier['cash_label'] = $tier['cash'] > 0 ? waizWcMoneyLabel((int) $uid, (float) $tier['cash']) : '';
                    $tier['points_label'] = $tier['points'] > 0 ? waizPointsMoneyLabel((int) $uid, (int) $tier['points']) : '';
                    $rankTiers[] = $tier;
                }
                die(json_encode([
                    'ok' => true,
                    'xp' => $safe['xp'],
                    'rank_index' => $safe['rank_index'],
                    'badge_color' => $safe['badge_color'],
                    'badge_effect' => $safe['badge_effect'],
                    'claims' => getUserRankClaims((int) $uid),
                    'tiers' => $rankTiers,
                    // The player's OWN recent XP pace, so the rank modal can
                    // turn "1,000,000 XP to go" into "about 14 months at your
                    // pace". Measured, never invented — 0 means we could not
                    // measure it and the client then shows no estimate at all.
                    'xp_per_day' => waizRecentXpPerDay((int) $uid),
                    'user' => $safe,
                ]));
                break;

            case 'claim_rank_reward':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                updateUserLevel((int) $uid);
                $res = claimRankReward((int) $uid, trim((string) ($_POST['rank_key'] ?? '')));
                $user = getUserById($uid);
                die(json_encode([
                    'ok' => !empty($res['success']),
                    'msg' => (string) ($res['msg'] ?? ''),
                    'already_claimed' => !empty($res['already_claimed']),
                    'cash' => (float) ($res['cash'] ?? 0),
                    'points' => (int) ($res['points'] ?? 0),
                    'claims' => getUserRankClaims((int) $uid),
                    'user' => $user ? safeUser($user) : null,
                ]));
                break;

            case 'save_badge_prefs':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $badgeColor = strtolower(trim((string) ($_POST['badge_color'] ?? 'auto')));
                $badgeEffect = strtolower(trim((string) ($_POST['badge_effect'] ?? 'auto')));
                if (!in_array($badgeColor, getBadgeColorOptions(), true)) $badgeColor = 'auto';
                $effectOptions = getBadgeEffectOptions();
                if (!array_key_exists($badgeEffect, $effectOptions)) $badgeEffect = 'auto';
                $user = getUserById($uid);
                if (!$user) die(json_encode(['ok' => false]));
                // Effect unlocks are tier-gated; enforce server-side too.
                $userRankIndex = (int) (safeUser($user)['rank_index'] ?? 0);
                if ($badgeEffect !== 'auto' && $userRankIndex < (int) $effectOptions[$badgeEffect]) {
                    $tiersForMsg = getRankTiers();
                    $needName = $tiersForMsg[(int) $effectOptions[$badgeEffect]]['name'] ?? 'a higher rank';
                    die(json_encode(['ok' => false, 'msg' => "Reach {$needName} to unlock this badge effect."]));
                }
                getDB()->prepare("UPDATE users SET badge_color = ?, badge_effect = ? WHERE id = ?")
                    ->execute([$badgeColor, $badgeEffect, (int) $uid]);
                $user = getUserById($uid);
                die(json_encode(['ok' => true, 'user' => $user ? safeUser($user) : null]));
                break;

            case 'claim_daily_checkin':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(processDailyCheckin((int) $uid, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));

            // The new app's loading screen (2026-10-19): the reads behind the
            // most-opened modals in ONE request, fetched while the logo is up, so
            // a modal opened right after boot paints at once instead of waiting on
            // mobile data — and the host serves one request, not seven. Each entry
            // is EXACTLY what that action's own handler answers (same function,
            // same arguments); an entry that fails is null and the modal simply
            // asks its own action when it opens.
            case 'nl_warm':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $nlWarmUid = (int) $uid;
                $nlWarm = static function (string $name, callable $read) {
                    try { return $read(); }
                    catch (Throwable $e) { error_log('nl_warm ' . $name . ': ' . $e->getMessage()); return null; }
                };
                die(json_encode([
                    'ok' => true,
                    'get_daily_mission_state' => $nlWarm('daily_mission', fn() => getDailyMissionState($nlWarmUid)),
                    'get_daily_checkin_state' => $nlWarm('daily_checkin', fn() => array_merge(['ok' => true], getDailyCheckinState($nlWarmUid))),
                    'season_task_state'       => $nlWarm('season', fn() => getSeasonTaskState($nlWarmUid)),
                    'invite_milestone_state'  => $nlWarm('invite', fn() => getInviteMilestoneState($nlWarmUid)),
                    'custom_bonus_state'      => $nlWarm('custom_bonus', fn() => customBonusState($nlWarmUid)),
                    'quiz_cash_bonus_state'   => $nlWarm('quiz_cash_bonus', fn() => quizCashBonusState($nlWarmUid)),
                    'tricks_list'             => $nlWarm('tricks', fn() => ['ok' => true, 'tricks' => getActiveTricks()]),
                ], JSON_INVALID_UTF8_SUBSTITUTE));

            case 'get_daily_checkin_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $ciState = getDailyCheckinState((int) $uid);
                die(json_encode(array_merge(['ok' => true], $ciState)));
                break;

            case 'get_daily_mission_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                try {
                    die(json_encode(getDailyMissionState((int) $uid)));
                } catch (Throwable $e) {
                    error_log('get_daily_mission_state failed: ' . $e->getMessage());
                    ensureCoreTables(getDB());
                    die(json_encode(getDailyMissionState((int) $uid)));
                }
                break;

            case 'claim_daily_mission_reward':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $rewardIndex = (int) ($_POST['reward_index'] ?? 0);
                die(json_encode(claimDailyMissionReward((int) $uid, $rewardIndex, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));
                break;

            case 'reviewer_questions':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(getReviewerQuestions(
                    (string) ($_POST['level'] ?? 'easy'),
                    (string) ($_POST['type'] ?? 'all'),
                    (int) ($_POST['limit'] ?? 15),
                    (int) ($_POST['offset'] ?? 0),
                    (int) $uid
                )));
                break;

            case 'season_task_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(getSeasonTaskState((int) $uid)));
                break;

            case 'invite_milestone_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(getInviteMilestoneState((int) $uid)));
                break;

            case 'claim_invite_milestone':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(claimInviteMilestone((int) $uid, (int) ($_POST['threshold'] ?? 0))));
                break;

            // ===== AUTO-CORRECT TICKET (24h quiz booster, invite-gated) =====
            case 'ac_ticket_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(acTicketState((int) $uid)));
                break;

            case 'ac_ticket_claim':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(acTicketClaim((int) $uid)));
                break;

            case 'ac_ticket_use':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(acTicketUse((int) $uid)));
                break;

            // ===== INVITE RUSH (limited: 50 NEW invites -> 50,000 points) =====
            case 'invite_rush_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(inviteRushState((int) $uid)));
                break;

            case 'invite_rush_claim':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(inviteRushClaim((int) $uid)));
                break;

            // ===== CLAIM FEED (real "who just claimed" ticker) =====
            case 'claim_feed':
                die(json_encode(['ok' => true, 'items' => claimFeedRecent(24)]));
                break;

            // ===== CUSTOM BONUSES (admin-created Bonus-modal cards) =====
            case 'custom_bonus_state':
                die(json_encode(customBonusState((int) ($uid ?: 0))));
                break;

            case 'custom_bonus_guide_seen':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(customBonusMarkGuideSeen((int) $uid, (int) ($_POST['bonus_id'] ?? 0))));
                break;

            case 'quiz_cash_bonus_state':
                die(json_encode(quizCashBonusState((int) ($uid ?: 0))));
                break;

            case 'quiz_cash_bonus_guide_seen':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizCashBonusMarkGuideSeen((int) $uid)));
                break;

            case 'quiz_cash_bonus_withdraw':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                // Receipt email (2026-11-28): the bonus goes to the saved wallet; the receipt to the account's email.
                require_once dirname(__DIR__) . '/shared/learnify-recovery.php';
                $qbRcptEmail = lrcReceiptEmail((int) $uid);
                $qbOut = quizCashBonusWithdraw((int) $uid);
                if (!empty($qbOut['ok']) && (int) ($qbOut['tx'] ?? 0) > 0) {
                    $qbOut['receipt'] = lrcQueueReceipt((int) $uid, $qbRcptEmail, (int) $qbOut['tx'], ['kind' => 'withdraw', 'spent' => 'Quiz Bonus']);
                }
                die(json_encode($qbOut));
                break;

            case 'custom_bonus_claim':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(customBonusClaim((int) $uid, (int) ($_POST['bonus_id'] ?? 0))));
                break;

            // Download-bonus proof upload (screenshot or screen recording).
            case 'custom_bonus_submit_proof':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                if (!isset($_FILES['proof']) || (int) ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    die(json_encode(['ok' => false, 'msg' => 'Please choose a screenshot or screen-recording proof first.']));
                }
                die(json_encode(customBonusSubmitProof((int) $uid, (int) ($_POST['bonus_id'] ?? 0), $_FILES['proof'])));
                break;

            // ===== EASY TICKET (15-min "all questions easy" booster) =====
            case 'easy_ticket_state':
                if (!$uid) die(json_encode(['ok' => true, 'balance' => 0, 'active' => false, 'seconds_left' => 0, 'duration_minutes' => 15]));
                die(json_encode(['ok' => false, 'removed' => true, 'msg' => 'Easy Tickets were removed.']));
                break;

            case 'easy_ticket_use':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(['ok' => false, 'removed' => true, 'msg' => 'Easy Tickets were removed.']));
                break;

            // ===== EARN MORE (partner-app directory — claims are ad-gated) =====
            case 'partner_app_claim':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(waizPartnerAppClaim(
                    (int) $uid,
                    strtolower(trim((string) ($_POST['app'] ?? ''))),
                    trim((string) ($_POST['ad_token'] ?? '')),
                    (string) ($_POST['ad_proof'] ?? '')
                )));
                break;

            case 'claim_season_task':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(claimSeasonTaskReward((int) $uid)));
                break;

            case 'telegram_auth':
                $tgResult = telegramMiniAppAuth((string) ($_POST['init_data'] ?? ''), $uid ? (int) $uid : null, (string) ($_POST['tg_photo_url'] ?? ''));
                if (!$tgResult['success']) {
                    die(json_encode(['ok' => false] + $tgResult));
                }
                regenerateSessionForLogin((int) $tgResult['user_id']);
                $_SESSION['user_id'] = (int) $tgResult['user_id'];
                $_SESSION['waiz_auth_verified'] = 1;
                // Bind this device to the account (anti-farming audit trail).
                waizRecordDeviceLink((int) $tgResult['user_id'], (string) ($_POST['device_id'] ?? ''));
                // Auto-merge: if launched via a main-site "Transfer now" deep link
                // (startapp=xfer<token>), absorb that old account into this one.
                $tgTransfer = waizApplyTransferFromInitData((string) ($_POST['init_data'] ?? ''), (int) $tgResult['user_id']);
                $tgUser = getUserById((int) $tgResult['user_id']);
                die(json_encode([
                    'ok' => true,
                    'msg' => $tgResult['msg'] ?? 'Telegram connected.',
                    'bound' => !empty($tgResult['bound']),
                    'transfer' => $tgTransfer,
                    'user' => $tgUser ? safeUser($tgUser) : null,
                    // The signed-in session's own token: a client that signed back in
                    // mid-use must send this one, not the token its page was built with.
                    'csrf_token' => waizCsrfToken(),
                ]));
                break;

            // "Start New" on the onboarding gate: instant zero-typing account
            // created from the verified Telegram identity (referral via startapp).
            case 'telegram_register':
                $tgReg = telegramRegisterMiniApp(
                    (string) ($_POST['init_data'] ?? ''),
                    (string) ($_POST['ref_code'] ?? ($_COOKIE['waiz_ref'] ?? '')),
                    (string) ($_POST['tg_photo_url'] ?? ''),
                    (string) ($_POST['device_id'] ?? '')
                );
                if (empty($tgReg['success'])) {
                    die(json_encode(['ok' => false] + $tgReg));
                }
                regenerateSessionForLogin((int) $tgReg['user_id']);
                $_SESSION['user_id'] = (int) $tgReg['user_id'];
                $_SESSION['waiz_auth_verified'] = 1;
                // Auto-merge a transferred main-site account (startapp=xfer<token>).
                $tgRegTransfer = waizApplyTransferFromInitData((string) ($_POST['init_data'] ?? ''), (int) $tgReg['user_id']);
                $tgRegUser = getUserById((int) $tgReg['user_id']);
                die(json_encode([
                    'ok' => true,
                    'msg' => $tgReg['msg'] ?? 'Welcome to Learnify!',
                    'is_new_user' => !empty($tgReg['is_new_user']),
                    'transfer' => $tgRegTransfer,
                    'user' => $tgRegUser ? safeUser($tgRegUser) : null,
                    'csrf_token' => waizCsrfToken(),
                ]));
                break;

            // "I already have an account" → email a 6-digit login code.
            case 'tg_email_login_send_code':
                die(json_encode(startEmailLoginCode((string) ($_POST['email'] ?? ''))));
                break;

            // Verify the emailed code, sign the user in, and (if launched inside
            // Telegram) bind this Telegram id so future launches auto-login.
            case 'tg_email_login_verify_code':
                $emailLogin = verifyEmailLoginCode(
                    (string) ($_POST['email'] ?? ''),
                    (string) ($_POST['code'] ?? '')
                );
                if (empty($emailLogin['success'])) {
                    die(json_encode(['ok' => false] + $emailLogin));
                }
                if (($emailLogin['source_db'] ?? 'app') === 'legacy') {
                    die(json_encode(['ok' => false, 'msg' => 'This is an old website account. Please use Merge Account from your Telegram Mini App profile so balances transfer safely.']));
                }
                $emailLoginUserId = (int) $emailLogin['user_id'];
                $bindInitData = (string) ($_POST['init_data'] ?? '');
                if ($bindInitData !== '') {
                    // Best-effort bind; ignore "already bound elsewhere" outcomes.
                    telegramMiniAppAuth($bindInitData, $emailLoginUserId, (string) ($_POST['tg_photo_url'] ?? ''));
                }
                regenerateSessionForLogin((int) $emailLoginUserId);
                $_SESSION['user_id'] = $emailLoginUserId;
                $_SESSION['waiz_auth_verified'] = 1;
                $db = getDB();
                $db->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?")->execute([$emailLoginUserId]);
                $emailLoginUser = getUserById($emailLoginUserId);
                die(json_encode([
                    'ok' => true,
                    'msg' => 'Signed in successfully.',
                    'user' => $emailLoginUser ? safeUser($emailLoginUser) : null,
                ]));
                break;

            // ===== Merge an old main-site account into THIS Telegram account =====
            // Ownership is proven the same way as e-mail login: a 6-digit code is
            // sent to the old account's e-mail; entering it authorises the merge.
            case 'account_merge_send_code':
                die(json_encode(['ok' => false, 'msg' => 'Account merging is handled on waizearn.com. Please open the website in your browser.']));
                break;

            case 'account_merge_verify_code':
                die(json_encode(['ok' => false, 'msg' => 'Account merging is handled on waizearn.com. Please open the website in your browser.']));
                break;

            // ===== Receipt email + account recovery (2026-11-28, shared/learnify-recovery.php) =====
            // Settings › About › Recover my old account, and the one-account-per-device screen (no account yet: the
            // verified Telegram launch is the identity). receipt_email_save is the email sheet a cash-out opens.
            case 'recovery_state':
            case 'recovery_start':
            case 'recovery_verify':
            case 'recovery_merge':
            case 'receipt_email_save':
                require_once dirname(__DIR__) . '/shared/learnify-recovery.php';
                lrcHandle($action, $uid ? (int) $uid : null);
                break;

            // Weekly Ranking · grow the prizes (2026-10-23): no cooldown; every ad adds to this week's Ad Bonus Pool.
            case 'rank_boost_ad':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(waizLearnifyRankBoost((int) $uid, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));
                break;

            case 'monetag_daily_ad_watched':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(monetagRecordWatchedDailyAd((int) $uid, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));
                break;

            case 'points_hold_ad':
            case 'points_hold_task_ad':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $holdAction = $action === 'points_hold_task_ad' ? 'task' : 'ad';
                die(json_encode(waizLearnifyPointsHoldAdClaim(getDB(), (int)$uid, $holdAction,
                    trim((string)($_POST['ad_token']??'')), (string)($_POST['ad_proof']??''))));
                break;

            case 'adsgram_task_fallback':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                require_once dirname(__DIR__) . '/shared/adsgram-tasks.php';
                die(json_encode(waizAdsgramTaskFallbackClaim(getDB(), (int) $uid,
                    (string) ($_POST['block'] ?? WAIZ_LEARNIFY_TASK_BLOCK),
                    (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''),
                    (string) ($_POST['scope'] ?? 'bonus'))));
                break;

            // ===== NOTIFICATION PROMO (30 ads -> PHP 4.90) =====
            case 'notif_promo_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(getNotifPromoState((int) $uid)));
                break;

            case 'notif_promo_watch_ad':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(notifPromoWatchAd((int) $uid, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));
                break;

            case 'notif_promo_cashout':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(notifPromoCashout((int) $uid)));
                break;

            case 'notif_promo_mark_seen':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(notifPromoMarkSeen((int) $uid)));
                break;

            case 'get_waiz_code_status':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode([
                    'ok' => true,
                    'settings' => getWaizCodeSettings(),
                    'summary' => getUserWaizCodeSummary($uid),
                ]));
                break;

            // ===== WAIZ CASH ACTIONS =====
            case 'get_waiz_cash_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $db = getDB();
                $wcUser = getUserById($uid);
                die(json_encode([
                    'ok' => true,
                    'waiz_cash' => $wcUser ? getDisplayWaizCashForUser($wcUser) : 0,
                    'active_invites' => 0,
                    'progress' => null,
                ]));
                break;

            // ===== WAIZ CASH (v2) =====
            // 1,000 WC = $1 = ₱60: the page state, a direct withdrawal of a picked amount, the daily 5/5 set and the
            // invite ladder (shared/learnify-wc-cash.php). The old conversion to points (wc_convert / wcj_*) is retired;
            // Convert all in the dashboard moved every old balance to points once.
            case 'wc2_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(lwcState((int) $uid)));

            case 'wc2_withdraw':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                // Receipt email (2026-11-28): asked for before anything changes; the receipt follows a saved request.
                require_once dirname(__DIR__) . '/shared/learnify-recovery.php';
                $wcRcptEmail = lrcReceiptEmail((int) $uid);
                $wcOut = lwcWithdraw((int) $uid, [
                    'php' => $_POST['php'] ?? 0,
                    'method' => (string) ($_POST['method'] ?? ''),
                    'acc_name' => (string) ($_POST['acc_name'] ?? ''),
                    'acc_number' => (string) ($_POST['acc_number'] ?? ''),
                    'save_wallet' => ($_POST['save_wallet'] ?? '') === '1',
                    'use_saved' => ($_POST['use_saved'] ?? '') === '1',
                ]);
                if (!empty($wcOut['ok']) && (int) ($wcOut['tx'] ?? 0) > 0) {
                    $wcExtra = ['kind' => 'withdraw', 'gross' => (string) ($wcOut['amount'] ?? '')];
                    try {
                        $wcRow = getDB()->prepare('SELECT wc FROM waiz_wc_withdrawals WHERE redeem_tx_id = ? AND user_id = ? LIMIT 1');
                        $wcRow->execute([(int) $wcOut['tx'], (int) $uid]);
                        $wcUnits = (float) ($wcRow->fetchColumn() ?: 0);
                        if ($wcUnits > 0) $wcExtra['spent'] = (function_exists('waizCashFormat') ? waizCashFormat($wcUnits) : number_format($wcUnits, 2)) . ' Waiz Cash';
                    } catch (Throwable $e) {}
                    $wcOut['receipt'] = lrcQueueReceipt((int) $uid, $wcRcptEmail, (int) $wcOut['tx'], $wcExtra);
                }
                die(json_encode($wcOut));

            // Waiz Cash v2 (2026-11-20): the daily 5/5 set (3 ads + 3 bonus task ads, one minute apart) and the invite ladder.
            case 'wc2_daily_open':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(lwcDailyOpen((int) $uid)));

            case 'wc2_daily_ad':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(lwcDailyAd((int) $uid, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));

            case 'wc2_daily_go':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(lwcDailyGo((int) $uid)));

            case 'wc2_invites':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(lwcClaimInvites((int) $uid)));

            // A conversion from before v2 that still holds Waiz Cash: "Return it" gives it back in full, exactly once.
            case 'wc2_return':
            case 'wcj_cancel':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(lwcReturnHeld((int) $uid)));

            // ===== RANKINGS — Weekly (own correct answers) · Weekly Invite (friends'
            // correct answers, this week). 1v1 battles never count. shared/learnify-rankings.php
            case 'rank_board':
                die(json_encode(wlrBoard((int) ($uid ?? 0), (string) ($_POST['board'] ?? $_GET['board'] ?? 'weekly'))));
                break;

            case 'rank_seen':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $rankSeenIds = json_decode((string) ($_POST['ids'] ?? '[]'), true);
                die(json_encode(['ok' => true, 'marked' => wlrMarkSeen((int) $uid, is_array($rankSeenIds) ? $rankSeenIds : [])]));
                break;
            case 'hero_drag_reward':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(heroDragReward((int) $uid)));
                break;

            case 'start_waiz_code_flow':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(startWaizCodeFlow($uid)));
                break;

            case 'redeem_waiz_code':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $codeValue = trim((string) ($_POST['waiz_code'] ?? ''));
                die(json_encode(redeemWaizCode($uid, $codeValue)));
                break;

            // 'claim_waiz_code_token' removed — Get Code rewards are auto-granted on
            // completion inside redeem_waiz_code (no separate claim/token step).

            case 'get_points_history':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $db = getDB();
                $s = $db->prepare("
                    SELECT ph.*,
                           (
                               SELECT ts.status
                               FROM task_submissions ts
                               WHERE ts.user_id = ph.user_id
                                 AND ts.task_id = ph.task_id
                               ORDER BY COALESCE(ts.updated_at, ts.created_at) DESC, ts.id DESC
                               LIMIT 1
                           ) AS latest_task_status,
                           (
                               SELECT rt.status
                               FROM redeem_transactions rt
                               WHERE rt.user_id = ph.user_id
                                 AND ph.source LIKE 'Redeem%'
                               ORDER BY COALESCE(rt.updated_at, rt.created_at) DESC, rt.id DESC
                               LIMIT 1
                           ) AS latest_redeem_status
                    FROM points_history ph
                    WHERE ph.user_id = ?
                    ORDER BY ph.created_at DESC, ph.id DESC
                    LIMIT 100
                ");
                $s->execute([$uid]);
                $history = $s->fetchAll();
                foreach ($history as &$item) {
                    if (!empty($item['task_id']) && !empty($item['latest_task_status']) && $item['status'] === 'pending') {
                        $item['status'] = $item['latest_task_status'] === 'approved' ? 'success' : $item['latest_task_status'];
                    } elseif (stripos((string) ($item['source'] ?? ''), 'Redeem') === 0 && !empty($item['latest_redeem_status']) && $item['status'] === 'pending') {
                        $item['status'] = $item['latest_redeem_status'] === 'approved' ? 'success' : $item['latest_redeem_status'];
                    }
                }
                die(json_encode(['ok' => true, 'history' => $history]));
                break;

            case 'get_earnings_record':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(getEarningsRecord($uid)));
                break;

            // ===== REVIEWS (shared/reviews.php) — one per account, written by the signed-in player only =====
            case 'review_state':
            case 'review_save':
            case 'review_delete': {
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                require_once dirname(__DIR__) . '/shared/reviews.php';
                $rvDb = getDB();
                $rvRes = ['ok' => true, 'msg' => ''];
                if ($action === 'review_save') {
                    $rvRes = waizReviewSave($rvDb, (int) $uid, (int) ($_POST['stars'] ?? 0), (string) ($_POST['title'] ?? ''),
                        (string) ($_POST['body'] ?? ''), (string) ($_POST['display'] ?? 'masked'), 'learnify');
                } elseif ($action === 'review_delete') {
                    $rvRes = waizReviewDelete($rvDb, (int) $uid);
                }
                $rvEl = waizReviewEligibility($rvDb, (int) $uid);
                // Points back for a payout review (2026-11-04): the claim, if any, so the card can say so.
                $rvBack = null;
                try { require_once dirname(__DIR__) . '/shared/payout-reviews.php'; $rvC = waizPayoutReviewClaim($rvDb, 'learnify', (int) $uid);
                      if ($rvC) $rvBack = ['points' => (int) $rvC['points'], 'state' => (string) $rvC['state']]; } catch (Throwable $e) { $rvBack = null; }
                die(json_encode(['ok' => (bool) $rvRes['ok'], 'msg' => (string) ($rvRes['msg'] ?? ''),
                    'eligible' => $rvEl['ok'], 'reason' => $rvEl['reason'], 'mine' => waizReviewMine($rvDb, (int) $uid),
                    'points_back' => $rvBack, 'summary' => waizReviewsSummary($rvDb)]));
            }

            // ===== FEEDBACK & SUPPORT =====
            case 'support_create_thread':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(supportCreateThread(
                    $uid,
                    (string) ($_POST['category'] ?? ''),
                    (string) ($_POST['subject'] ?? ''),
                    (string) ($_POST['message'] ?? '')
                )));

            case 'support_get_threads':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(supportGetUserThreads($uid)));

            case 'support_get_thread_messages':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(supportGetThreadMessagesForUser($uid, (int) ($_POST['thread_id'] ?? 0))));

            case 'support_send_user_reply':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(supportSendUserReply(
                    $uid,
                    (int) ($_POST['thread_id'] ?? 0),
                    (string) ($_POST['message'] ?? '')
                )));

            case 'tricks_list':
                // Admin-curated "Tricks / Boost Points" guides (read-only).
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(['ok' => true, 'tricks' => getActiveTricks()]));

            // ================= FRIENDS =================
            case 'friends_search':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(['ok' => true, 'users' => friendsSearchUsers($uid, (string) ($_POST['query'] ?? ''))]));

            case 'friends_send_request':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(friendsSendRequest($uid, (int) ($_POST['target_id'] ?? 0))));

            case 'friends_respond':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(friendsRespond($uid, (int) ($_POST['requester_id'] ?? 0), !empty($_POST['accept']))));

            case 'friends_remove':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(friendsRemove($uid, (int) ($_POST['friend_id'] ?? 0))));

            case 'friends_send_points':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(friendsSendPoints($uid, (int) ($_POST['friend_id'] ?? 0), (int) ($_POST['amount'] ?? 0))));

            case 'friends_list':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode([
                    'ok' => true,
                    'friends' => friendsList($uid),
                    'incoming' => friendsIncomingRequests($uid),
                    'send_cfg' => friendsSendSettings(),
                    'my_points' => (int) ($user['points'] ?? 0),
                ]));

// ================= 1v1 QUIZ BATTLE =================
            case 'battle_state_home':
                // One combined poll for the battle hub: cards+queue counts, my
                // active match (if any), incoming invites, my stats.
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                battleChatSweepExpired();
                $activeMatchId = battleActiveMatchForUser($uid);
                die(json_encode([
                    'ok' => true,
                    'settings' => battle1v1Settings(),
                    'cards' => array_values(battleCards()),
                    'queue_counts' => battleQueueCounts(),
                    'cooldown' => battleCooldownState($uid),
                    'active_match_id' => $activeMatchId,
                    'incoming_invites' => battleInvitesIncoming($uid),
                    'stats' => battleGetStats($uid),
                    'top_ten' => battleTopTen(),
                ]));

            case 'battle_queue_join':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $bqCard = 'battle';
                $bqRes = battleQueueJoin($uid, $bqCard);
                if (!empty($bqRes['ok'])) {
                    $bqAuto = battleTryAutoMatch($uid, $bqCard);
                    if ($bqAuto) $bqRes['match_id'] = $bqAuto;
                }
                die(json_encode($bqRes));

            case 'battle_queue_leave':
                if (!$uid) die(json_encode(['ok' => false]));
                battleQueueLeave($uid);
                die(json_encode(['ok' => true]));

            case 'battle_queue_poll':
                // While waiting in the lobby: heartbeat + live atmosphere users +
                // auto-match attempt + check for an accepted outgoing invite.
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $bqpCard = 'battle';
                battleQueueHeartbeat($uid, $bqpCard);
                $bqpMatch = battleActiveMatchForUser($uid);
                if (!$bqpMatch) $bqpMatch = battleTryAutoMatch($uid, $bqpCard);
                die(json_encode([
                    'ok' => true,
                    'match_id' => $bqpMatch,
                    'atmosphere' => battleAtmosphereUsers($uid, $bqpCard),
                    'queue_counts' => battleQueueCounts(),
                    'incoming_invites' => battleInvitesIncoming($uid),
                ]));

            case 'battle_invite_send':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(battleInviteSend($uid, (int) ($_POST['target_id'] ?? 0), 'battle')));

            case 'battle_invite_status':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(battleInviteStatus((int) ($_POST['invite_id'] ?? 0), $uid)));

            case 'battle_invite_cancel':
                if (!$uid) die(json_encode(['ok' => false]));
                battleInviteCancel((int) ($_POST['invite_id'] ?? 0), $uid);
                die(json_encode(['ok' => true]));

            case 'battle_invite_accept':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(battleInviteAccept((int) ($_POST['invite_id'] ?? 0), $uid)));

            case 'battle_invite_decline':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(battleInviteDecline((int) ($_POST['invite_id'] ?? 0), $uid)));

            case 'battle_match_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(battleMatchState((int) ($_POST['match_id'] ?? 0), $uid)));

            case 'battle_submit_answer':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(battleSubmitAnswer(
                    $uid,
                    (int) ($_POST['match_id'] ?? 0),
                    (string) ($_POST['answer'] ?? ''),
                    !empty($_POST['timed_out']),
                    (string) ($_POST['ad_token'] ?? ''),
                    (string) ($_POST['ad_proof'] ?? '')
                )));

            case 'battle_use_freeze':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(battleUseFreeze($uid, (int) ($_POST['match_id'] ?? 0))));

            case 'battle_add_time':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(battleAddTimeWithAd($uid, (int) ($_POST['match_id'] ?? 0), (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));

            case 'battle_leave_match':
                if (!$uid) die(json_encode(['ok' => false]));
                battleMarkLeft((int) ($_POST['match_id'] ?? 0), $uid);
                die(json_encode(['ok' => true]));

            case 'battle_abandon_active':
                // A newly opened app document is a new session, not permission
                // to force-resume a match left behind by a closed/killed WebView.
                if (!$uid) die(json_encode(['ok' => false]));
                if ($abandonedMatchId = battleActiveMatchForUser($uid)) {
                    battleMarkLeft($abandonedMatchId, $uid);
                }
                die(json_encode(['ok' => true]));

            case 'battle_cancel_prep':
                if (!$uid) die(json_encode(['ok' => false]));
                die(json_encode(battleCancelPrep((int) ($_POST['match_id'] ?? 0), $uid)));

            case 'battle_chat_send':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(battleChatSend($uid, (int) ($_POST['match_id'] ?? 0), (string) ($_POST['message'] ?? ''))));

            case 'battle_chat_list':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(['ok' => true, 'messages' => battleChatMessages((int) ($_POST['match_id'] ?? 0), $uid)]));

            // ================= CUSTOM AUDIO =================
            case 'audio_state':
                die(json_encode(audioGetState($uid ?: 0)));

            case 'audio_upload':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(audioSaveUpload($uid, $_FILES['audio'] ?? [], (string) ($_POST['title'] ?? ''))));

            case 'audio_remove':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(audioUserRemove($uid)));

            case 'audio_set_pref':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(audioSetPreference($uid, (string) ($_POST['pref'] ?? 'default'))));

            case 'redeem':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $method = trim($_POST['method'] ?? '');
                $acc_name = trim($_POST['acc_name'] ?? '');
                $rawAmount = trim((string) ($_POST['amount'] ?? ''));
                // Region-aware limits + payout methods (see REGION / INTERNATIONAL
                // ECONOMY in functions.php): local ₱ wallets and international
                // payout methods with the admin-managed USD minimum.
                $region = waizUserRegionInfo((int) $uid);
                $minRedeem = (int) $region['min_redeem_points'];
                $maxRedeem = (int) $region['max_redeem_points'];
                $minRedeemMsg = 'Minimum withdrawal is ' . number_format($minRedeem) . ' points (' . waizRegionMoney($region, $minRedeem) . ').';
                $amount_pts = filter_var($rawAmount, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minRedeem, 'max_range' => $maxRedeem]]);
                $save_wallet = isset($_POST['save_wallet']) && $_POST['save_wallet'] === '1';

                if (!array_key_exists($method, waizWalletMethods()))
                    die(json_encode(['ok' => false, 'msg' => __('invalid_method')]));
                if (!in_array($method, (array) $region['methods'], true))
                    die(json_encode(['ok' => false, 'msg' => 'The ' . $method . ' payout method is not available in your region.']));
                if ($amount_pts === false) {
                    $numericAmount = intval($rawAmount);
                    if ($numericAmount < $minRedeem) die(json_encode(['ok' => false, 'msg' => $minRedeemMsg]));
                    if ($numericAmount > $maxRedeem) die(json_encode(['ok' => false, 'msg' => 'Maximum is ' . number_format($maxRedeem) . ' points per withdrawal.']));
                    die(json_encode(['ok' => false, 'msg' => $minRedeemMsg]));
                }
                // Receipt email (2026-11-28): every withdrawal needs one — the request's, else the saved one. With
                // neither this answers receipt_email_required before anything changes (shared/learnify-recovery.php).
                require_once dirname(__DIR__) . '/shared/learnify-recovery.php';
                $rcptEmail = lrcReceiptEmail((int) $uid);
                $db = getDB();
                waizLearnifyPointsHoldEnsure($db);
                // Currency column migration: DDL must run BEFORE beginTransaction
                // (an ALTER inside the transaction would implicitly commit it).
                try { ensureColumns($db, 'redeem_transactions', ['currency' => "ALTER TABLE redeem_transactions ADD COLUMN currency VARCHAR(3) DEFAULT NULL AFTER pesos"]); } catch (Throwable $e) {}
                // Wallet columns wide enough for an email / TON address (DDL, so before the transaction).
                try { waizEnsureWalletAddressSchema($db); } catch (Throwable $e) {}
                // Payment-record columns, and the version of the withdrawal rules this request is made under
                // (shared/payout-rules.php) — a later rule change never applies backwards to it.
                require_once dirname(__DIR__) . '/shared/payouts.php';
                require_once dirname(__DIR__) . '/shared/payout-rules.php';
                waizRedeemEnsurePaymentColumns($db);
                $rulesVersion = '';
                try { $rulesVersion = (string) (waizPayoutRules('learnify')['version'] ?? ''); } catch (Throwable $e) {}
                // QR payout (2026-10-22): a new image, or the QR saved for this method. The account becomes the
                // image's marker and the request keeps the QR path, which the Redeem dashboard shows.
                $qrCols = waizLearnifyWalletQrSchema($db);
                $payoutQr = null;
                $prevQr = $qrCols ? waizLearnifyWalletQrPath($db, (int) $uid, $method) : '';
                if (($_POST['payout_mode'] ?? '') === 'qr') {
                    if (!$qrCols) die(json_encode(['ok' => false, 'msg' => 'QR payouts are not available yet. Enter your account details.']));
                    try { $payoutQr = waizLearnifyResolveQr($db, (int) $uid, $method, (string) ($_POST['qr_image'] ?? '')); }
                    catch (DomainException $e) { die(json_encode(['ok' => false, 'msg' => $e->getMessage()])); }
                    catch (Throwable $e) { error_log('redeem qr: ' . $e->getMessage()); die(json_encode(['ok' => false, 'msg' => 'The QR image could not be saved. Try again.'])); }
                    $_POST['acc_number'] = $payoutQr['marker'];
                    // A new image this request ends up not using (a refused request) is removed; a used one is kept.
                    if ($payoutQr['fresh']) { $qrPath = $payoutQr['path']; register_shutdown_function(static function () use ($qrPath) { try { waizLearnifyWalletQrRelease(getDB(), $qrPath); } catch (Throwable $e) {} }); }
                }
                $db->beginTransaction();
                $lockStmt = $db->prepare("SELECT id, phone, points, wallet_number, wallet_name, wallet_method, username, is_admin, dashboard_role FROM users WHERE id = ? FOR UPDATE");
                $lockStmt->execute([$uid]);
                $user = $lockStmt->fetch(PDO::FETCH_ASSOC);
                if (!$user) {
                    $db->rollBack();
                    die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                }
                waizLearnifyPointsHoldMigrateLocked($db, (int) $uid, (int) $user['points']);
                $freshPoints = $db->prepare('SELECT points FROM users WHERE id=?');
                $freshPoints->execute([(int) $uid]);
                $user['points'] = (int) $freshPoints->fetchColumn();
                $acc_number = trim((string) ($_POST['acc_number'] ?? ''));
                // 2026-10-21: no account withdraws without a balance (the primary admin used to be able to file
                // withdrawals that took no points).
                $isPrimaryAdminRedeem = false;
                if (!$acc_name || !$acc_number) {
                    $db->rollBack();
                    die(json_encode(['ok' => false, 'msg' => __('account_details_required')]));
                }
                $walletErr = $payoutQr ? '' : waizValidateWalletAccount($method, $acc_number);
                if ($walletErr !== '') {
                    $db->rollBack();
                    die(json_encode(['ok' => false, 'msg' => $walletErr]));
                }

                if (!$isPrimaryAdminRedeem && $user['points'] < $amount_pts) {
                    $db->rollBack();
                    die(json_encode(['ok' => false, 'msg' => __('insufficient_points')]));
                }
                $st = $db->prepare("SELECT id FROM users WHERE wallet_number = ? AND id != ? AND wallet_number IS NOT NULL");
                $st->execute([$acc_number, $uid]);
                if ($st->fetch()) {
                    $db->rollBack();
                    die(json_encode(['ok' => false, 'msg' => 'Wallet account already used by another user.']));
                }
                $st = $db->prepare("SELECT id FROM user_wallets WHERE acc_number = ? AND user_id != ?");
                $st->execute([$acc_number, $uid]);
                if ($st->fetch()) {
                    $db->rollBack();
                    die(json_encode(['ok' => false, 'msg' => 'Wallet account already used by another user.']));
                }

                // Store the payout in the region's own currency unit (points ÷
                // points_per_unit). Local: 1000 pts = ₱1. Kept region-aware so the
                // dashboard payout figures stay correct after the rate change.
                $grossPesos = waizRedeemGrossForPoints($region, (int) $amount_pts);
                $feePesos = waizRedeemFeeForGross($grossPesos);
                $pesos = waizRedeemNetForPoints($region, (int) $amount_pts);
                // Economy v4 (owner, 2026-12-08): the weekly allowance, under the same lock, with what this request sends.
                require_once dirname(__DIR__) . '/shared/weekly-allowance.php';
                $redeemCur = (string) ($region['currency'] ?? 'PHP');
                $allow = waizAllowanceFor($db, 'learnify', (int) $uid, waizAllowanceNormalize(getRewardSetting('weekly_allowance')),
                    waizAllowancePhp((float) $pesos, $redeemCur), $redeemCur, function_exists('lwcSettings') ? (int) (lwcSettings()['inv_min_ads'] ?? 5) : 5);
                if (!$allow['ok']) {
                    $db->rollBack();
                    die(json_encode(['ok' => false, 'weekly' => true, 'msg' => $allow['message']]));
                }
                try {
                    if (!$isPrimaryAdminRedeem) {
                        $db->prepare("UPDATE users SET points = points - ? WHERE id = ?")->execute([$amount_pts, $uid]);
                    }
                    insertRedeemTransactionRow($db, [
                        'user_id' => $uid,
                        'method' => $method,
                        'acc_name' => $acc_name,
                        'acc_number' => $acc_number,
                        'points' => $amount_pts,
                        'pesos' => $pesos,
                        // 'PHP' or 'USD' — tells the dashboard what unit the
                        // pesos column holds for this row (intl rows hold USD).
                        'currency' => (string) ($region['currency'] ?? 'PHP'),
                        'status' => 'pending',
                        'rules_version' => $rulesVersion,
                        'created_at' => date('Y-m-d H:i:s'),
                    ] + ($payoutQr ? ['payout_qr' => $payoutQr['path']] : []));
                    if (!$isPrimaryAdminRedeem) {
                        insertPointsHistory($db, [
                            'user_id' => $uid,
                            'source' => "Redeem ({$method})",
                            'points' => -$amount_pts,
                            'status' => 'pending',
                            'created_at' => date('Y-m-d H:i:s'),
                        ]);
                    }
                    if ($save_wallet) {
                        $db->prepare("UPDATE users SET wallet_method = ?, wallet_name = ?, wallet_number = ? WHERE id = ?")
                           ->execute([$method, $acc_name, $acc_number, $uid]);
                        if ($payoutQr) {
                            $db->prepare("INSERT INTO user_wallets (user_id, method, acc_name, acc_number, qr_path)
                                          VALUES (?, ?, ?, ?, ?)
                                          ON DUPLICATE KEY UPDATE acc_name = VALUES(acc_name), acc_number = VALUES(acc_number), qr_path = VALUES(qr_path), updated_at = NOW()")
                               ->execute([$uid, $method, $acc_name, $acc_number, $payoutQr['path']]);
                        } else {
                            $db->prepare("INSERT INTO user_wallets (user_id, method, acc_name, acc_number)
                                          VALUES (?, ?, ?, ?)
                                          ON DUPLICATE KEY UPDATE acc_name = VALUES(acc_name), acc_number = VALUES(acc_number)" . ($qrCols ? ", qr_path = NULL" : "") . ", updated_at = NOW()")
                               ->execute([$uid, $method, $acc_name, $acc_number]);
                        }
                    }
                    $db->commit();
                    if ($save_wallet && $prevQr !== '' && $prevQr !== ($payoutQr['path'] ?? '')) waizLearnifyWalletQrRelease($db, $prevQr);
                    // The ledger stores the row's own currency unit: PHP for
                    // local rows and USD for international rows.
                    // 2026-11-28: the net shown is the stored net (what is paid and what the confirm sheet and the email
                    // receipt say) — re-pricing 97% of the points rounded differently ($0.49 shown, $0.48 paid).
                    $rdCur = (string) ($region['currency'] ?? 'PHP');
                    $netDisplay = lrcMoney((float) $pesos, $rdCur);
                    $rdTxId = (int) $db->query('SELECT MAX(id) FROM redeem_transactions WHERE user_id = ' . (int) $uid)->fetchColumn();
                    $rdReceipt = lrcQueueReceipt((int) $uid, $rcptEmail, $rdTxId, [
                        'kind' => 'redeem', 'spent' => number_format((int) $amount_pts) . ' points',
                        'gross' => lrcMoney((float) $grossPesos, $rdCur), 'fee' => '−' . lrcMoney((float) $feePesos, $rdCur),
                    ]);
                    die(json_encode([
                        'ok' => true,
                        'msg' => __('redeem_submitted') . ' Net payout: ' . $netDisplay . ' after 3% fee.',
                        'new_points' => $user['points'] - $amount_pts,
                        'receipt' => $rdReceipt,
                        'support_ref' => 'W-' . $rdTxId,
                        'gross_pesos' => $grossPesos,
                        'fee_pesos' => $feePesos,
                        'net_pesos' => $pesos,
                        'currency' => (string) $region['currency'],
                        'net_display' => $netDisplay,
                    ]));
                } catch (Exception $e) {
                    if ($db->inTransaction()) {
                        $db->rollBack();
                    }
                    error_log('Redeem failed for user ' . $uid . ': ' . $e->getMessage());
                    die(json_encode(['ok' => false, 'msg' => __('redeem_failed')]));
                }
                break;

            case 'get_redeem_tx':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $db = getDB();
                $s = $db->prepare("SELECT * FROM redeem_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 50");
                $s->execute([$uid]);
                $transactions = $s->fetchAll();
                waizLocaleEngine();
                $viewerCurrency = waizUserRegionInfo((int) $uid)['currency'];
                foreach ($transactions as &$transaction) {
                    $currency = strtoupper(trim((string) ($transaction['currency'] ?? ''))) ?: 'PHP';
                    $display = waizMoneyDisplay((float) $transaction['pesos'], $currency, $viewerCurrency);
                    $transaction['amount_label'] = $display['label'];
                    $transaction['display_currency'] = $display['currency'];
                    $transaction['source_amount_label'] = $display['source_label'];
                    // One plain state + label (shared/payouts.php); a decline carries the reason sent to the player,
                    // and every request has a reference to quote to support. Staff-only fields stay on the server.
                    require_once dirname(__DIR__) . '/shared/payouts.php';
                    $state = waizRedeemState($transaction);
                    $transaction['state'] = $state['state'];
                    $transaction['state_label'] = $state['label'];
                    $transaction['reason'] = $state['state'] === 'rejected' ? (string) ($transaction['admin_comment'] ?? '') : '';
                    $transaction['support_ref'] = 'W-' . (int) $transaction['id'];
                    unset($transaction['paid_by'], $transaction['admin_comment'], $transaction['acc_number'], $transaction['row_key']);
                }
                unset($transaction);
                die(json_encode(['ok' => true, 'transactions' => $transactions]));
                break;

            case 'claim_telegram':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $db = getDB();
                $user = getUserById($uid);
                if ($user['telegram_claimed'])
                    die(json_encode(['ok' => false, 'msg' => __('already_claimed')]));
                $db->prepare("UPDATE users SET points = points + 50, telegram_claimed = 1 WHERE id = ?")->execute([$uid]);
                $db->prepare("INSERT INTO points_history (user_id, source, points, status, created_at)
                              VALUES (?, 'Telegram Chat Bonus', 50, 'success', NOW())")->execute([$uid]);
                $user = getUserById($uid);
                die(json_encode(['ok' => true, 'msg' => __('telegram_claimed'), 'new_points' => $user['points']]));
                break;

            case 'claim_fb_group':
                // One-time +30 points reward for joining the Facebook group. The
                // link is opened client-side; this only records the reward once.
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $db = getDB();
                $user = getUserById($uid);
                if (!empty($user['fb_group_claimed'])) {
                    die(json_encode(['ok' => false, 'claimed' => true, 'msg' => __('already_claimed'), 'new_points' => (int) $user['points']]));
                }
                $db->beginTransaction();
                try {
                    // FOR UPDATE guard so a double-tap can't award twice.
                    $lock = $db->prepare("SELECT fb_group_claimed FROM users WHERE id = ? FOR UPDATE");
                    $lock->execute([$uid]);
                    if ((int) $lock->fetchColumn() === 1) {
                        $db->rollBack();
                        $user = getUserById($uid);
                        die(json_encode(['ok' => false, 'claimed' => true, 'msg' => __('already_claimed'), 'new_points' => (int) $user['points']]));
                    }
                    $db->prepare("UPDATE users SET points = points + 30, fb_group_claimed = 1 WHERE id = ?")->execute([$uid]);
                    $db->prepare("INSERT INTO points_history (user_id, source, points, status, created_at)
                                  VALUES (?, 'Facebook Group Bonus', 30, 'success', NOW())")->execute([$uid]);
                    $db->commit();
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    die(json_encode(['ok' => false, 'msg' => 'Could not claim right now. Please try again.']));
                }
                $user = getUserById($uid);
                die(json_encode(['ok' => true, 'claimed' => true, 'msg' => __('fb_group_claimed'), 'new_points' => (int) $user['points']]));
                break;

            case 'enter_referral':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $code = normalizeReferralCodeInput((string) ($_POST['ref_code'] ?? ''));
                if (!$code) die(json_encode(['ok' => false, 'msg' => __('enter_referral_code')]));

                $db = getDB();
                $user = getUserById($uid);
                if ($user['ref_entered'])
                    die(json_encode(['ok' => false, 'msg' => __('ref_already_entered')]));
                // Invite guard (2026-11-13): a code is a NEW player's way in — an old account entering one is not a new friend.
                if (strtotime((string) ($user['created_at'] ?? '')) < time() - 7 * 86400)
                    die(json_encode(['ok' => false, 'msg' => 'An invite code can be entered only during your first 7 days.']));

                $s = $db->prepare("SELECT id FROM users WHERE UPPER(user_code) = ?");
                $s->execute([$code]);
                $referrer = $s->fetch();
                if (!$referrer) die(json_encode(['ok' => false, 'msg' => __('invalid_ref_code')]));
                if ((int) $referrer['id'] === (int) $uid)
                    die(json_encode(['ok' => false, 'msg' => __('self_referral')]));

                $s = $db->prepare("SELECT id FROM referrals WHERE referrer_id = ? AND referred_id = ?");
                $s->execute([$referrer['id'], $uid]);
                if ($s->fetch()) die(json_encode(['ok' => false, 'msg' => __('self_referral')]));

                $db->beginTransaction();
                try {
                    $db->prepare("UPDATE users SET points = points + 500, ref_entered = 1, referred_by = ? WHERE id = ?")
                       ->execute([$referrer['id'], $uid]);
                    $db->prepare("INSERT INTO points_history (user_id, source, points, status, created_at)
                                  VALUES (?, 'New User Bonus', 500, 'success', NOW())")->execute([$uid]);

                    $db->prepare("INSERT INTO referrals (referrer_id, referred_id, rewarded, bonus_500_granted, created_at)
                                  VALUES (?, ?, 0, 0, NOW())")->execute([$referrer['id'], $uid]);

                    $db->commit();
                    $user = getUserById($uid);
                    die(json_encode(['ok' => true, 'msg' => __('ref_code_applied'), 'new_points' => $user['points']]));
                } catch (Exception $e) {
                    $db->rollBack();
                    die(json_encode(['ok' => false, 'msg' => __('ref_code_failed')]));
                }
                break;

            case 'get_live_withdrawals':
                $lwLimit = max(1, min(20, (int)($_POST['limit'] ?? 8)));
                try {
                    $db = getDB();
                    // Real players' withdrawals only (2026-10-23): managed (dummy) accounts and seeded rows never appear.
                    $lwStmt = $db->prepare("SELECT COALESCE(u.username, 'Deleted User') AS username,
                                                   COALESCE(NULLIF(u.avatar, ''), 'default') AS avatar,
                                                   rt.status,
                                                   rt.pesos, rt.currency, rt.admin_comment, rt.method, COALESCE(rt.updated_at, rt.created_at) AS activity_at
                                            FROM redeem_transactions rt
                                            JOIN users u ON u.id = rt.user_id
                                            WHERE rt.status IN ('success', 'approved')
                                              AND COALESCE(u.is_admin, 0) = 0
                                              AND COALESCE(u.is_dummy, 0) = 0
                                              AND COALESCE(rt.acc_number, '') NOT LIKE 'Managed%'
                                              AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
                                            ORDER BY COALESCE(rt.updated_at, rt.created_at) DESC LIMIT ?");
                    $lwStmt->execute([$lwLimit * 5]);
                    $lwRows = $lwStmt->fetchAll(PDO::FETCH_ASSOC);
                    waizLocaleEngine();
                    $lwRows = array_values(array_filter($lwRows, static function (array $r): bool {
                        return waizMoneyDisplay((float) $r['pesos'], (string) ($r['currency'] ?? 'PHP'), 'PHP')['base_php'] >= 100;
                    }));
                    // Convert each receipt from its stored currency into the viewer's currency.
                    $lwRegion = ($uid && function_exists('waizUserRegionInfo')) ? waizUserRegionInfo((int) $uid) : waizResolveAppLocale('', waizDetectCountryShared());
                    $lwOut = array_map(function($r) use ($lwRegion) {
                        $pesos = (float)($r['pesos'] ?? 0);
                        $disp = waizMoneyDisplay($pesos, (string) ($r['currency'] ?? 'PHP'), $lwRegion['currency'])['label'];
                        return [
                            // Shown to every player, so no name and no photo (2026-10-21): amount, method and day only.
                            'username'       => 'Learnify player',
                            'avatar'         => 'default',
                            'amount_display' => $disp,
                            'state'          => $r['status'] === 'approved' ? 'approved' : 'paid',
                            'method'         => $r['method'] ?? '',
                            'day'            => substr((string) ($r['activity_at'] ?? ''), 0, 10),
                        ];
                    }, array_slice($lwRows, 0, $lwLimit));
                    die(json_encode(['ok' => true, 'withdrawals' => $lwOut]));
                } catch (Throwable $e) {
                    die(json_encode(['ok' => true, 'withdrawals' => []]));
                }
                break;

            case 'get_withdrawal_proofs':
                die(json_encode(['ok' => true, 'proofs' => getWithdrawalProofs(120)]));
                break;

            case 'get_withdrawal_proof_redeems':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(['ok' => true, 'transactions' => getUserAvailableWithdrawalProofRedeems((int) $uid)]));
                break;

            case 'create_withdrawal_proof':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $description = trim((string) ($_POST['description'] ?? ''));
                $redeemTxId = intval($_POST['redeem_transaction_id'] ?? 0);
                if ($redeemTxId <= 0) {
                    die(json_encode(['ok' => false, 'msg' => 'Please choose a successful withdrawal.']));
                }
                if (!isset($_FILES['images'])) {
                    die(json_encode(['ok' => false, 'msg' => 'Please upload exactly 2 proof images.']));
                }
                $proofFiles = normalizeUploadedFiles($_FILES['images']);
                if (count($proofFiles) !== 2) {
                    die(json_encode(['ok' => false, 'msg' => 'Please upload exactly 2 proof images.']));
                }
                $uploadRes = saveUploadedImages($proofFiles, 'uploads/withdrawal_proofs/', 'withdrawal_proof', 5 * 1024 * 1024, 2);
                if (!$uploadRes['ok']) {
                    die(json_encode(['ok' => false, 'msg' => $uploadRes['msg']]));
                }
                $result = createWithdrawalProof((int) $uid, $redeemTxId, $description, $uploadRes['items']);
                die(json_encode([
                    'ok' => (bool) ($result['success'] ?? false),
                    'msg' => $result['msg'] ?? 'Failed to post withdrawal proof.',
                    'new_points' => $result['new_points'] ?? null,
                ]));
                break;

            case 'get_wallet':
                if (!$uid) die(json_encode(['ok' => false]));
                $user = getUserById($uid);
                die(json_encode(['ok' => true,
                    'method' => trim((string) ($user['wallet_method'] ?? 'GCash')),
                    'name'   => trim((string) ($user['wallet_name'] ?? '')),
                    'number' => trim((string) ($user['wallet_number'] ?? '')),
                    'wallets' => getUserWallets((int) $uid),
                ]));
                break;

            case 'update_last_viewed':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $type = $_POST['type'] ?? '';
                $options = [];
                if ($type === 'guide_card') {
                    $options['card_id'] = intval($_POST['card_id'] ?? 0);
                }
                if (updateLastViewed($uid, $type, $options)) {
                    die(json_encode(['ok' => true]));
                } else {
                    die(json_encode(['ok' => false, 'msg' => __('invalid_type')]));
                }
                break;

            case 'spin_state_get':
                die(json_encode(['ok' => true, 'retired' => true, 'state' => ['phase' => 'retired', 'intro_used' => 1, 'coins' => 0, 'spins' => 0, 'can_withdraw' => 0, 'withdraw_pending' => 0], 'msg' => 'Spin Wheel is retired.']));
                break;

            case 'claim_spin_invite_reward':
                die(json_encode(['ok' => false, 'retired' => true, 'msg' => 'Spin rewards are retired.']));
                break;

            // ===== BRAINPASS =====
            case 'get_brainpass_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(getBrainPassState((int) $uid)));

            // ===== QUIZ ACTIONS =====
            case 'quiz_get_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizResumeState((int) $uid)));

            case 'quiz_claim_bundle':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizClaimBundle((int) $uid, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));

            case 'quiz_timed_ad_bonus':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizClaimTimedAdBonus((int)$uid, (string)($_POST['ad_token'] ?? ''), (string)($_POST['ad_proof'] ?? ''))));

            // ===== TAKE A QUIZ BONUS QUESTION (every 60 s, ad on answer) =====
            case 'quiz_bonus_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizBonusQuestionState((int) $uid)));

            case 'quiz_bonus_question':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizBonusQuestionIssue((int) $uid)));

            case 'quiz_bonus_answer':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizBonusQuestionAnswer((int) $uid, (string) ($_POST['answer'] ?? ''), (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));

            case 'quiz_timed_ad_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizTimedAdBonusState((int)$uid)));

            case 'quiz_start':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                // `tier` = the chosen question difficulty (easy/starter/challenger/hard);
                // legacy `banks` is still accepted and mapped for back-compat.
                die(json_encode(quizStartSession((int) $uid, trim((string) ($_POST['difficulty'] ?? '')), (string) ($_POST['tier'] ?? $_POST['banks'] ?? ''))));

            case 'quiz_abandon':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizAbandonActiveSession((int) $uid)));

            case 'quiz_answer':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizSubmitAnswer(
                    (int) $uid,
                    (string) ($_POST['answer'] ?? ''),
                    !empty($_POST['skip']),
                    (int) ($_POST['question_number'] ?? 0),
                    false,
                    trim((string) ($_POST['ad_token'] ?? '')),
                    (string) ($_POST['ad_proof'] ?? '')
                )));

            case 'quiz_skip':
                // Ad-gated skip: watch a rewarded ad → current question auto-correct + points.
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizSkipWithAd((int) $uid, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''), (int) ($_POST['question_number'] ?? 0))));

            case 'quiz_add_time':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizAddTimeWithAd((int) $uid, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));

            case 'claim_quiz_reward':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(claimQuizReward((int) $uid, (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));

            case 'quiz_correct_wrong_bonus':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(quizCorrectWrongBonus((int) $uid, (int) ($_POST['question_id'] ?? 0), (string) ($_POST['answer'] ?? ''), (string) ($_POST['ad_token'] ?? ''), (string) ($_POST['ad_proof'] ?? ''))));

            // ===== EXAM ACTIONS =====
            case 'exam_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examState((int) $uid)));

            case 'exam_join':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examJoinBatch((int) $uid, (int) ($_POST['batch'] ?? 0))));

            case 'exam_start':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examStartQuestions((int) $uid)));

            case 'exam_participants':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examParticipants((int) ($_POST['batch'] ?? 0))));

            case 'exam_hall_of_fame':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examHallOfFame((int) ($_POST['limit'] ?? 12))));

            case 'exam_resume':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examResume((int) $uid)));

            case 'exam_answer':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examSubmitAnswer((int) $uid, (string) ($_POST['answer'] ?? ''), (int) ($_POST['time_ms'] ?? 0))));

            case 'exam_skip':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examSkip((int) $uid)));

            case 'exam_chat_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examChatState((int) $uid)));

            case 'exam_chat_send':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(examSendChat((int) $uid, (string) ($_POST['message'] ?? ''))));

            case 'exam_admin_save_question':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminSaveQuestion($_POST)));

            case 'exam_admin_save_settings':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminSaveSettings((int) ($_POST['timer_minutes'] ?? 30), (string) ($_POST['filter_phrase'] ?? ''), (int) ($_POST['per_question_seconds'] ?? 0), array_key_exists('points_per_question', $_POST) ? (int) $_POST['points_per_question'] : -1, array_key_exists('topic', $_POST) ? (string) $_POST['topic'] : null, array_key_exists('top_rewards', $_POST) ? (string) $_POST['top_rewards'] : null, array_key_exists('composition', $_POST) ? (string) $_POST['composition'] : null)));

            case 'exam_admin_list_chat_filters':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminListChatFilters()));

            case 'exam_admin_add_chat_filter':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminAddChatFilter((string) ($_POST['phrase'] ?? ''))));

            case 'exam_admin_delete_chat_filter':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminDeleteChatFilter((int) ($_POST['filter_id'] ?? 0))));

            case 'exam_admin_list_questions':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminListQuestions()));

            case 'exam_admin_delete_question':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminDeleteQuestion((int) ($_POST['question_id'] ?? 0))));

            case 'exam_admin_save_reward_tier':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminSaveRewardTier($_POST)));

            case 'exam_admin_delete_reward_tier':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminDeleteRewardTier((int) ($_POST['tier_id'] ?? 0))));

            case 'exam_admin_list_reward_tiers':
                if (!$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Admin only.']));
                die(json_encode(examAdminListRewardTiers()));

            case 'exam_demo_reset':
                // DEMO TEST MODE only: wipe today's attempts so the exam can be
                // re-taken. Hard-gated to local requests — a live user can never
                // reach this (waizIsLocalRequest is false on the live host).
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                if (!waizIsLocalRequest()) die(json_encode(['ok' => false, 'msg' => 'Not available.']));
                $wDemo = examWindowState();
                getDB()->prepare("DELETE FROM waiz_exam_attempts WHERE user_id = ? AND exam_date = ?")
                       ->execute([(int) $uid, (string) $wDemo['exam_date']]);
                die(json_encode(['ok' => true, 'msg' => 'Demo attempt reset — you can take the exam again.']));

            case 'exam_claim_rewards':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $examDate = trim((string) ($_POST['exam_date'] ?? ''));
                if ($examDate === '') $examDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
                $batchNo = (int) ($_POST['batch_no'] ?? 0);
                die(json_encode(examClaimTierRewards((int) $uid, $examDate, $batchNo)));

            case 'exam_results':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $examDate = trim((string) ($_POST['exam_date'] ?? ''));
                if ($examDate === '') {
                    $examDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
                }
                $batchNo = (int) ($_POST['batch_no'] ?? 0);
                die(json_encode(examGetResults((int) $uid, $examDate, $batchNo)));

            case 'exam_leaderboard':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $examDate = trim((string) ($_POST['exam_date'] ?? ''));
                if ($examDate === '') {
                    $examDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
                }
                die(json_encode(examGetLeaderboard($examDate, 20, (int) ($_POST['batch_no'] ?? 0))));

            case 'exam_question_result':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                $w = examWindowState();
                $st = getDB()->prepare("SELECT id FROM waiz_exam_attempts WHERE user_id = ? AND exam_date = ? LIMIT 1");
                $st->execute([(int) $uid, $w['exam_date']]);
                $att = $st->fetch(PDO::FETCH_ASSOC);
                if (!$att) die(json_encode(['ok' => false]));
                die(json_encode(examGetQuestionResult((int) $att['id'], (int) ($_POST['question_id'] ?? 0))));

            case 'spin_wheel_spin':
                die(json_encode(['ok' => false, 'retired' => true, 'msg' => 'Spin Wheel is retired.']));
                break;

            case 'spin_wheel_claim':
                // Deprecated: the old client posted a prize amount that the server credited
                // blindly. Awards are now decided server-side in spin_wheel_spin, so this is
                // a safe no-op kept only for backward compatibility with cached clients.
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(['ok' => true]));
                break;

            case 'spin_withdraw_submit':
                die(json_encode(['ok' => false, 'retired' => true, 'msg' => 'Spin withdrawal is retired. Waiz Cash now converts to points.']));
                break;

            case 'get_guide_cards':
                try {
                    $cards = getGuideCards(true, $uid ?: null);
                    die(json_encode(['ok' => true, 'cards' => $cards]));
                } catch (Throwable $e) {
                    die(json_encode(['ok' => true, 'cards' => []]));
                }
                break;

            case 'get_top_earners':
                // Weekly leaderboard: only earnings from Monday 00:00 (Asia/Manila)
                // up to now count. The window resets automatically every Monday.
                try {
                    $weekWindow = getCurrentWeekWindow();
                    die(json_encode([
                        'ok' => true,
                        'earners' => getWeeklyTopEarners(10),
                        'week_start' => $weekWindow['start']->format('M j'),
                        'week_end' => $weekWindow['end']->format('M j'),
                    ]));
                } catch (Throwable $e) {
                    die(json_encode(['ok' => true, 'earners' => []]));
                }
                break;

            case 'get_notification_counts':
                if (!$uid) die(json_encode(['ok' => false]));
                try {
                    $db = getDB();
                    $user = getUserById($uid);
                    $unreadNotif = getUnreadNotificationCount($uid);
                    $lastViewedHistory = $user['last_viewed_points_history'] ?? null;
                    $historyCount = 0;
                    if ($lastViewedHistory) {
                        $stmt = $db->prepare("SELECT COUNT(*) FROM points_history WHERE user_id = ? AND created_at > ?");
                        $stmt->execute([$uid, $lastViewedHistory]);
                        $historyCount = (int)$stmt->fetchColumn();
                    }
                    $lastViewedRedeem = $user['last_viewed_redeem_tx'] ?? null;
                    $redeemCount = 0;
                    if ($lastViewedRedeem) {
                        $stmt = $db->prepare("SELECT COUNT(*) FROM redeem_transactions WHERE user_id = ? AND COALESCE(updated_at, created_at) > ?");
                        $stmt->execute([$uid, $lastViewedRedeem]);
                        $redeemCount = (int)$stmt->fetchColumn();
                    }
                    $taskUpdates = getTaskSubmissionUpdateCount($uid, $user['last_viewed_task_updates'] ?? null);
                    $walletNotif = '';
                    if (empty($user['wallet_name']) || empty($user['wallet_number'])) {
                        $walletNotif = 'set_wallet';
                    }
                    $dailyCheckin = 0;
                    try {
                        $dailyState = getDailyCheckinState((int) $uid);
                        $dailyCheckin = !empty($dailyState['can_claim']) ? 1 : 0;
                    } catch (Throwable $e) {
                        $dailyCheckin = 0;
                    }
                    $dailyMissionReady = 0;
                    try {
                        $missionState = getDailyMissionState((int) $uid);
                        foreach (($missionState['rewards'] ?? []) as $missionReward) {
                            if (!empty($missionReward['available'])) {
                                $dailyMissionReady++;
                            }
                        }
                    } catch (Throwable $e) {
                        $dailyMissionReady = 0;
                    }
                    $rankReady = 0;
                    try {
                        $rankClaims = array_flip(getUserRankClaims((int) $uid));
                        $userXp = (int) ($user['xp'] ?? 0);
                        foreach (getRankTiers() as $tier) {
                            $hasReward = ((float) ($tier['cash'] ?? 0) > 0) || ((int) ($tier['points'] ?? 0) > 0);
                            if ($hasReward && $userXp >= (int) ($tier['xp'] ?? 0) && !isset($rankClaims[(string) $tier['key']])) {
                                $rankReady++;
                            }
                        }
                    } catch (Throwable $e) {
                        $rankReady = 0;
                    }
                    $waizCodeReady = 0;
                    try {
                        $codeSummary = getUserWaizCodeSummary((int) $uid);
                        $waizCodeReady = !empty($codeSummary['token_ready']) ? 1 : 0;
                    } catch (Throwable $e) {
                        $waizCodeReady = 0;
                    }
                    $activeQuiz = 0;
                    try {
                        $quizState = quizResumeState((int) $uid);
                        $activeQuiz = !empty($quizState['active']) ? 1 : 0;
                    } catch (Throwable $e) {
                        $activeQuiz = 0;
                    }
                    $pointsReady = (int)($user['points'] ?? 0) >= 3000;
                    $notifPromoDot = 0;
                    try {
                        $notifPromoDot = getNotifPromoAttention((int) $uid);
                    } catch (Throwable $e) {
                        $notifPromoDot = 0;
                    }
                    // Per-user unread admin Bonus Cards. Opening Bonus acknowledges
                    // their current notice versions.
                    $customBonusDot = 0;
                    try {
                        $customBonusDot = customBonusAttention((int) $uid);
                    } catch (Throwable $e) {
                        $customBonusDot = 0;
                    }
                    $quizCashBonusDot = 0;
                    try {
                        $quizCashBonusDot = quizCashBonusNewCardAttention((int) $uid);
                    } catch (Throwable $e) {
                        $quizCashBonusDot = 0;
                    }
                    $friendRequests = 0;
                    try {
                        $friendRequests = friendsPendingIncomingCount((int) $uid);
                    } catch (Throwable $e) {
                        $friendRequests = 0;
                    }
                    die(json_encode(['ok' => true, 'counts' => [
                        'history' => $historyCount,
                        'redeem' => $redeemCount,
                        'bonus' => $unreadNotif,
                        'notif_promo' => $notifPromoDot,
                        'custom_bonus' => $customBonusDot,
                        'quiz_cash_bonus' => $quizCashBonusDot,
                        'task_updates' => $taskUpdates,
                        'daily_checkin' => $dailyCheckin,
                        'daily_mission' => $dailyMissionReady,
                        'rank_rewards' => $rankReady,
                        'waiz_code_token' => $waizCodeReady,
                        'active_quiz' => $activeQuiz,
                        'points_ready' => $pointsReady,
                        'wallet_notif' => $walletNotif,
                        'friend_requests' => $friendRequests,
                    ]]));
                } catch (Throwable $e) {
                    die(json_encode(['ok' => false]));
                }
                break;

            case 'app_install_reward_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(waizGetAppInstallRewardState((int) $uid)));
                break;

            // ===== RICHGEMS LEVEL-40 BONUS (5,000 points; screenshot or video proof) =====
            case 'richgems_reward_state':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(waizGetRichgemsRewardState((int) $uid)));
                break;

            case 'richgems_reward_submit':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                if (!isset($_FILES['proof']) || (int) ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    die(json_encode(['ok' => false, 'msg' => 'Please choose a screenshot or screen-recording proof first.']));
                }
                die(json_encode(waizSubmitRichgemsRewardProof((int) $uid, $_FILES['proof'])));
                break;

            case 'richgems_reward_claim':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(waizClaimRichgemsReward((int) $uid)));
                break;

            case 'app_install_reward_submit':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                if (!isset($_FILES['proof']) || (int) ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    die(json_encode(['ok' => false, 'msg' => 'Please choose a screenshot proof first.']));
                }
                die(json_encode(waizSubmitAppInstallRewardProof((int) $uid, $_FILES['proof'])));
                break;

            case 'app_install_reward_claim':
                if (!$uid) die(json_encode(['ok' => false, 'msg' => __('login_first')]));
                die(json_encode(waizClaimAppInstallReward((int) $uid)));
                break;

            case 'get_browser_alert_state':
                if (!$uid) die(json_encode(['ok' => false]));
                try {
                    $db = getDB();
                    $notifStmt = $db->prepare("SELECT id, title, message, CONCAT(title, '-', message) AS fingerprint FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1");
                    $notifStmt->execute([$uid]);
                    $latestNotif = $notifStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    $taskStmt = $db->prepare("SELECT COUNT(*) AS cnt, COALESCE(MAX(id), 0) AS latest_id FROM tasks WHERE active = 1");
                    $taskStmt->execute();
                    $taskRow = $taskStmt->fetch(PDO::FETCH_ASSOC);
                    die(json_encode(['ok' => true, 'snapshot' => [
                        'latest_notification' => $latestNotif,
                        'latest_task' => ['id' => (int)($taskRow['latest_id'] ?? 0), 'count' => (int)($taskRow['cnt'] ?? 0)],
                    ]]));
                } catch (Throwable $e) {
                    die(json_encode(['ok' => false]));
                }
                break;

            case 'save_guide_card':
                if (!$uid || !$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Unauthorized']));
                $cardId = intval($_POST['card_id'] ?? 0);
                $title = trim($_POST['title'] ?? '');
                $subtitle = trim($_POST['subtitle'] ?? '');
                $icon = trim($_POST['icon'] ?? ($_POST['badge'] ?? ''));
                $active = intval($_POST['active'] ?? 1);
                try {
                    $res = saveGuideCard($cardId > 0 ? $cardId : null, $title, $subtitle, $icon, '', $active, 0, $uid);
                    die(json_encode(['ok' => !empty($res['success']), 'msg' => $res['message'] ?? '']));
                } catch (Throwable $e) {
                    die(json_encode(['ok' => false, 'msg' => $e->getMessage()]));
                }
                break;

            case 'delete_guide_card':
                if (!$uid || !$isAdminUserAction) die(json_encode(['ok' => false, 'msg' => 'Unauthorized']));
                $cardId = intval($_POST['card_id'] ?? 0);
                try {
                    $res = deleteGuideCard($cardId);
                    die(json_encode(['ok' => !empty($res['success']), 'msg' => $res['message'] ?? '']));
                } catch (Throwable $e) {
                    die(json_encode(['ok' => false, 'msg' => $e->getMessage()]));
                }
                break;

            default:
                die(json_encode(['ok' => false, 'msg' => __('unknown_action')]));
        }
        exit;
    } catch (Throwable $e) {
        // Players saw raw database errors here ("Server error: SQLSTATE[HY000]…").
        // They get a plain sentence; the log keeps the action and the real error,
        // and an admin still sees it on screen.
        error_log('learnify legacy ' . (string) ($action ?? '?') . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        $detail = !empty($isAdminUserAction) ? ' (' . $e->getMessage() . ')' : '';
        die(json_encode(['ok' => false, 'msg' => 'Something went wrong on our side. Please try again in a moment.' . $detail], JSON_INVALID_UTF8_SUBSTITUTE));
    }
}

// The old full-page app that followed here was retired: GET requests go to ./ (line 6) and every action above exits.
// Archived in waiz-data/cash-v2/retired/learnify-legacy-old-page-template.php.txt.

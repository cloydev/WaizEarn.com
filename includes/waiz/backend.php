<?php
/**
 * Waiz Earn — public site backend (extracted from the pre-2026-09-08 index.php).
 *
 * Moved here VERBATIM during the Waiz Earn main-index rebuild. The POST action
 * contract (login / google_login / create_transfer / merge_to_telegram_username /
 * logout) is byte-for-byte what it was, because live accounts and the
 * account-merge flow depend on it. Redesign the page, never that contract.
 * The review endpoints changed on 2026-10-21 (shared/reviews.php): reviews now
 * come only from signed-in accounts with activity — see below.
*/

// The public site's document root. This file used to BE the root index.
if (!defined('WAIZ_ROOT')) define('WAIZ_ROOT', dirname(__DIR__, 2));
/*
 * Learnify — MAIN SITE landing (index.php).  "Cosmic Reward Core 2026" redesign.
 * ----------------------------------------------------------------------------
 * The whole earning platform lives in the Telegram Mini App (app/). This public
 * website does exactly four things and nothing else:
 *
 *   1. Welcomes visitors with a flagship, premium landing page.
 *   2. Sends new users into the Telegram Mini App (the bot).
 *   3. Lets returning users sign in with Google and MERGE their old web account
 *      into their Telegram Mini App account (balances + history combine there).
 *   4. Shows reviews, and lets a signed-in player with real activity write,
 *      edit or delete ONE review of their own (shared/reviews.php).
 *
 * IMPORTANT — backend is preserved verbatim:
 *   - functions.php / lang.php and every Mini App page are untouched.
 *   - The POST action contract (login / google_login / create_transfer /
 *     merge_to_telegram_username / logout) is byte-for-byte the same as before.
 *   - Google sign-in still uses the exact same Firebase project + signInWithPopup.
 *   - The review endpoints (get_ratings / submit_rating / delete_review) use
 *     shared/reviews.php through the shared getDB() PDO handle; its tables
 *     self-create on first use. No device fingerprint or IP is stored.
 *
 * Single self-contained file: PHP + inline CSS + inline JS. No build step.
 */
date_default_timezone_set('Asia/Manila');
ini_set('default_charset', 'UTF-8');

if (!headers_sent() && extension_loaded('zlib') && !ini_get('zlib.output_compression')) {
    ob_start('ob_gzhandler');
}

/**
 * Whether this request actually needs a session.
 *
 * A session file costs an inode and lives for thirty days. An anonymous GET of
 * the public page reads nothing from the session and writes nothing to it, so
 * creating one is pure waste — and at scale it is what fills the quota.
 */
require_once WAIZ_ROOT . '/shared/session-policy.php';

function waizPublicSessionWanted(): bool
{
    // One rule for the whole platform, so the public site and the hub can never
    // drift apart on this. `true` because the public site's writes (sign in,
    // account merge, rating) are protected by a session-backed CSRF token, so a
    // POST here genuinely does need a session.
    return waizSessionWanted(true);
}

// functions.php starts a session of its own further down. Tell it not to
// when this request does not need one, or the guard below is pointless.
if (!waizPublicSessionWanted()) define('WAIZ_SKIP_AUTO_SESSION', true);

if (session_status() === PHP_SESSION_NONE && waizPublicSessionWanted()) {
    $sessionPath = WAIZ_ROOT . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessionPath)) { @mkdir($sessionPath, 0775, true); }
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
    session_set_cookie_params([
        'lifetime'  => $sessionLifetime,
        'path'      => '/',
        'domain'    => '',
        'secure'    => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
        'httponly'  => true,
        'samesite'  => 'Lax',
    ]);
    @session_start();

    // A custom save path gets NO garbage collection from PHP, so files
    // accumulate until the inode quota fills. This was wired into
    // functions.php and learnify/functions.php but never here — the
    // busiest entry point of the lot.
    $waizGc = WAIZ_ROOT . '/shared/session-gc.php';
    if (is_file($waizGc)) {
        require_once $waizGc;
        if (function_exists('waizMaybeSweepSessions')) waizMaybeSweepSessions();
    }
}

require_once WAIZ_ROOT . '/functions.php';
require_once WAIZ_ROOT . '/telegram_scheduler_pulse.php';
require_once WAIZ_ROOT . '/lang.php';

const WAIZ_BOT_USERNAME = 'waizearn_bot';
// Bare ?startapp (no value) opens the bot's Main Mini App reliably. A dummy
// start_param like "=waiz" could fail to resolve on some clients ("server can't
// be found"); referral links still append their own ?startapp=<code>.
const WAIZ_BOT_APP_URL  = 'https://t.me/waizearn_bot?startapp';
// The hub opens on its own bot once it has moved (2026-12-19, shared/hub-bot.php): replies below use waizHubLink(), which is
// @waizearn_bot until then. The two constants stay for older code.
require_once WAIZ_ROOT . '/shared/hub-bot.php';
// PaldEarn (paldearn/) — the second Learnify mini app, on its own bot.
// The ?startapp deep link auto-starts the Mini App straight from the tap.
const WAIZ_PALDEARN_APP_URL = 'https://t.me/paldearn_bot?startapp=home';
// Learnify runs on its own bot. Players who still open the original bot land on
// the app hub and can jump here; either route resolves to the same account
// because the Telegram user id is what identifies them.
if (!defined('LEARNIFY_BOT_USERNAME')) define('LEARNIFY_BOT_USERNAME', 'learnifyapp_bot');
if (!defined('LEARNIFY_APP_URL'))      define('LEARNIFY_APP_URL', 'https://t.me/' . LEARNIFY_BOT_USERNAME . '?startapp');
if (!defined('LEARNIFY_CHAT_URL'))     define('LEARNIFY_CHAT_URL', 'https://t.me/' . LEARNIFY_BOT_USERNAME);
// The public Telegram CHANNEL (announcements/community) — NOT the bot. Keep the
// two apart: *_APP_URL links open the Mini App, this one opens the channel.
// Same handle the Mini App already links to (app/index.php: Join-Telegram task
// + the Tricks channel card).
const WAIZ_TG_CHANNEL_URL = 'https://t.me/waizearn';
// Public Telegram group chat for the Earn Pera Online community.
const WAIZ_EARN_PERA_GROUP_URL = 'https://t.me/earnperaonline2026';

// ── Agent invite links ───────────────────────────────────────────────────────
// waizearn.com/free50pesos=agent<ID> (rewritten to ?aref=<ID>) lands here; the
// agent id rides a 30-day cookie, and every app deep link on this page then
// carries startapp=agref<ID>. When the clicked user successfully logs in inside
// Telegram, the app records them as that agent's invite and credits +₱1.
$waizAgentRef = isset($_GET['aref']) && is_numeric($_GET['aref']) ? (int) $_GET['aref'] : 0;
if ($waizAgentRef > 0) {
    @setcookie('waiz_aref', (string) $waizAgentRef, [
        'expires' => time() + 60 * 60 * 24 * 30,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE['waiz_aref'] = (string) $waizAgentRef;
} elseif (isset($_COOKIE['waiz_aref']) && is_numeric($_COOKIE['waiz_aref'])) {
    $waizAgentRef = (int) $_COOKIE['waiz_aref'];
}

/* ----------------------------------------------------------------------------
 *  Reviews (2026-10-21) — shared/reviews.php is the one store for the website and the apps.
 *  Only signed-in accounts with real activity can review: one review per account, editable and deletable by its
 *  author; moderation can hide (with a reason) but never edit. No device fingerprint, no device cookie, no IP hash.
 *  The old device-locked app_ratings table is no longer read or written (its account-linked rows were imported once).
 * ------------------------------------------------------------------------- */
require_once dirname(__DIR__, 2) . '/shared/reviews.php';

/** Summary + newest published reviews for the page and the AJAX refresh. $filter: all | critical | mixed | positive | 1..5. */
function waizRatingsSnapshot(PDO $db, int $limit = 8, string $filter = 'all', int $offset = 0): array {
    $sum = waizReviewsSummary($db);
    return [
        'count'   => $sum['count'],
        'average' => $sum['average'],
        'dist'    => $sum['dist'],
        'reviews' => waizReviewsList($db, $filter, $limit, $offset),
        'filter'  => $filter,
        'labels'  => waizReviewLabelsLegend(),
    ];
}

/** The signed-in visitor's own review and whether they may write one. */
function waizReviewStateFor(PDO $db, ?int $uid): array {
    if (!$uid) return ['signed_in' => false, 'eligible' => false, 'reason' => 'Sign in to write a review.', 'mine' => null];
    $el = waizReviewEligibility($db, $uid);
    return ['signed_in' => true, 'eligible' => $el['ok'], 'reason' => $el['reason'], 'mine' => waizReviewMine($db, $uid)];
}
function waizLandingIsAdmin(?array $user): bool {
    return $user
        && (int) ($user['is_admin'] ?? 0) === 1
        && strtolower((string) ($user['dashboard_role'] ?? 'user')) === 'admin';
}

function waizLandingMaskName(string $name): string {
    $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
    if ($name === '') { return 'Waiz member'; }
    // The same public-name rule as every app (juandela → j******a).
    require_once dirname(__DIR__, 2) . '/shared/public-names.php';
    return waizMaskPublicName($name);
}

function waizLandingMaskTail(?string $raw): string {
    $digits = preg_replace('/\D+/', '', (string) $raw) ?? '';
    return $digits !== '' ? '•••• ' . substr($digits, -4) : 'Masked';
}

function waizLandingAgo(string $dt): string {
    $ts = strtotime($dt);
    if (!$ts) { return ''; }
    $d = max(0, time() - $ts);
    if ($d < 60) { return $d . 's ago'; }
    if ($d < 3600) { return floor($d / 60) . 'm ago'; }
    if ($d < 86400) { return floor($d / 3600) . 'h ago'; }
    return floor($d / 86400) . 'd ago';
}

/** Resolve a stored avatar to a usable src, or '' to signal an initial-avatar fallback. */
function waizLandingAvatar(?string $raw): string {
    $raw = trim((string) $raw);
    if ($raw === '' || strtolower($raw) === 'default') { return ''; }
    return $raw; // full Google URL or relative path; client carries an onerror fallback
}

/** Map XP to a rank tier name/key using the shared rank engine (degrades gracefully). */
function waizLandingRank(int $xp): array {
    if (function_exists('getRankIndexForXp') && function_exists('getRankTiers')) {
        $tiers = getRankTiers();
        if ($tiers) {
            $idx = max(0, min(count($tiers) - 1, (int) getRankIndexForXp($xp)));
            return [
                'name' => (string) ($tiers[$idx]['name'] ?? 'Beginner'),
                'key'  => (string) ($tiers[$idx]['key'] ?? 'beginner'),
                'idx'  => $idx,
            ];
        }
    }
    return ['name' => 'Beginner', 'key' => 'beginner', 'idx' => 0];
}

/** First visible letter of a real name, for the masked initial avatar. */
function waizLandingInitial(string $name): string {
    $name = trim($name);
    $first = function_exists('mb_substr') ? mb_substr($name, 0, 1) : substr($name, 0, 1);
    $first = preg_replace('/[^\p{L}\p{N}]/u', '', (string) $first) ?? '';
    return $first !== '' ? strtoupper($first) : 'W';
}

function waizLandingTableExists(PDO $db, string $table): bool {
    try {
        return function_exists('tableExists')
            ? tableExists($db, $table)
            : (bool) $db->query("SHOW TABLES LIKE " . $db->quote($table))->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Recent payouts across every app, newest first.
 *
 * Each app keeps its own redemption table in its own database, so this reads
 * four of them and normalises the result. One app being unreachable costs that
 * app's rows and nothing else — a payout feed must never take the page down.
 *
 * Only settled payouts appear. A pending request is somebody's money in flight
 * and is nobody else's business; showing it would also let the feed contradict
 * itself when a request is later declined.
 *
 * Everything is masked before it is returned. No account number, no user id and
 * no Telegram id leaves this function.
 */
function waizCrossAppPayouts(int $limit = 20): array {
    // 2026-10-21: the public list is anonymous and counts real players' sent withdrawals only — the same rules
    // as the published figures (shared/payout-transparency.php). It used to show partial names, profile photos
    // and the last digits of payout numbers, counted Hearnify approvals as paid, and included rows seeded for
    // managed (dummy) accounts.
    require_once WAIZ_ROOT . '/shared/payout-transparency.php';
    $names = ['learnify' => 'Learnify', 'hearnify' => 'Hearnify', 'paldearn' => 'Pald Earn'];
    $tz = new DateTimeZone('Asia/Manila');
    $today = new DateTimeImmutable('today', $tz);
    $out = [];
    foreach (waizPayoutRecentItems($limit) as $i => $it) {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $it['day'], $tz) ?: $today;
        $d = (int) $today->diff($day)->days;
        $app = (string) $it['app'];
        $out[] = [
            'id'      => $i + 1,
            'app'     => $app,
            'name'    => ($names[$app] ?? 'Waiz') . ' player',
            'initial' => strtoupper(substr($names[$app] ?? 'W', 0, 1)),
            'avatar'  => '',
            'rank'    => '',
            'method'  => (string) $it['method'],
            'account' => '',
            'points'  => 0,
            'amount'  => (float) $it['amount'],
            'date'    => (string) $it['day'],
            'ago'     => $d === 0 ? 'today' : ($d === 1 ? 'yesterday' : $d . ' days ago'),
        ];
    }
    return $out;
}

/**
 * Kept for callers that still pass a connection. The connection is ignored:
 * payouts now come from four databases, not one.
 */
function waizLandingWithdrawals(PDO $db, int $limit = 20): array {
    return waizCrossAppPayouts($limit);
}

function waizLandingLeaderboard(PDO $db, int $limit = 20, ?int $uid = null): array {
    $start = (new DateTimeImmutable('monday this week 00:00:00', new DateTimeZone('Asia/Manila')))->format('Y-m-d H:i:s');
    $label = 'Current week, Mon 00:00 Asia/Manila';
    if (!waizLandingTableExists($db, 'points_history')) { return ['label' => $label, 'rows' => [], 'mine' => null]; }
    $limit = max(1, min(30, $limit));
    try {
        // REAL activity earnings only — same whitelist as the app's weekly
        // Top Earners (app/functions.php getWeeklyTopEarners): admin-granted /
        // manual points (Balance Manager, Auto Bot, bonuses, prizes) never
        // rank anyone here.
        $stmt = $db->prepare("
            SELECT u.id, u.username, COALESCE(u.avatar, '') AS avatar, COALESCE(u.xp, 0) AS xp,
                   SUM(GREATEST(ph.points, 0)) AS pts
            FROM points_history ph
            JOIN users u ON u.id = ph.user_id
            WHERE ph.created_at >= ?
              AND LOWER(COALESCE(ph.status, 'success')) IN ('success', 'approved')
              AND (
                  ph.source LIKE 'Get Code%'
                  OR ph.source LIKE 'Waiz Code%'
                  OR ph.source LIKE 'Quiz%'
                  OR ph.source LIKE 'Invite%'
                  OR ph.source = 'Referral Bonus'
                  OR ph.source LIKE 'Daily Mission%'
              )
              AND COALESCE(u.is_admin, 0) = 0
              AND COALESCE(u.is_dummy, 0) = 0
              AND LOWER(COALESCE(u.dashboard_role, 'user')) NOT IN ('admin', 'manager')
            GROUP BY u.id, u.username, u.avatar, u.xp
            HAVING pts > 0
            ORDER BY pts DESC, u.id ASC
            LIMIT {$limit}
        ");
        $stmt->execute([$start]);
        $rows = [];
        $rank = 1;
        $mine = null;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $uname = (string) $r['username'];
            $row = [
                'rank'    => $rank,
                'user_id' => (int) $r['id'],
                'name'    => waizLandingMaskName($uname),
                'initial' => waizLandingInitial($uname),
                'avatar'  => waizLandingAvatar($r['avatar'] ?? ''),
                'rank_name' => waizLandingRank((int) ($r['xp'] ?? 0))['name'],
                'points'  => (int) $r['pts'],
            ];
            if ($uid !== null && (int) $r['id'] === $uid) { $mine = $row; }
            $rows[] = $row;
            $rank++;
        }
        return ['label' => $label, 'rows' => $rows, 'mine' => $mine];
    } catch (Throwable $e) {
        error_log('waizLandingLeaderboard error: ' . $e->getMessage());
        return ['label' => $label, 'rows' => [], 'mine' => null];
    }
}

$uid = $_SESSION['user_id'] ?? null;
$uid = is_numeric($uid) ? (int) $uid : null;
$uid = ($uid !== null && $uid > 0) ? $uid : null;

/* ----------------------------------------------------------------------------
 *  AJAX endpoint — server contract UNCHANGED for auth/transfer/merge/logout.
 *  Ratings actions (submit_rating / get_ratings) are NEW and self-contained.
 * ------------------------------------------------------------------------- */
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    $action = (string) $_POST['action'];
    try {
        switch ($action) {
            case 'login': {
                $identity = trim((string) ($_POST['username'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');
                if ($identity === '' || $password === '') {
                    echo json_encode(['ok' => false, 'msg' => 'Please enter your login and password.']); break;
                }
                $user = getUserByLoginIdentity($identity);
                if (!$user || !password_verify($password, (string) ($user['password'] ?? ''))) {
                    echo json_encode(['ok' => false, 'msg' => 'Invalid login or password.']); break;
                }
                if (!empty($user['merged_into']) || ($user['status'] ?? 'active') === 'merged') {
                    echo json_encode(['ok' => false, 'msg' => 'This old account is already merged. Open the Telegram Mini App to continue.']); break;
                }
                if (($user['status'] ?? 'active') === 'suspended') {
                    echo json_encode(['ok' => false, 'msg' => 'This account is suspended. Contact support.']); break;
                }
                regenerateSessionForLogin();
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['waiz_auth_verified'] = 1;
                getDB()->prepare("UPDATE users SET last_seen = NOW() WHERE id = ?")->execute([(int) $user['id']]);
                echo json_encode(['ok' => true]);
                break;
            }

            case 'google_login': {
                $credential  = trim((string) ($_POST['credential'] ?? ''));
                $googlePhoto = (string) ($_POST['photo'] ?? '');
                $result = loginWithGoogleIdToken($credential, '', $googlePhoto);
                if (empty($result['success'])) {
                    echo json_encode(['ok' => false, 'msg' => $result['msg'] ?? 'Google sign-in failed.']); break;
                }
                $user = $result['user'];
                if (!empty($user['merged_into']) || ($user['status'] ?? 'active') === 'merged') {
                    echo json_encode(['ok' => false, 'msg' => 'This old account is already merged. Open the Telegram Mini App to continue.']); break;
                }
                if (($user['status'] ?? 'active') === 'suspended') {
                    echo json_encode(['ok' => false, 'msg' => 'This account is suspended. Contact support.']); break;
                }
                regenerateSessionForLogin();
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['waiz_auth_verified'] = 1;
                echo json_encode(['ok' => true]);
                break;
            }

            case 'create_transfer': {
                if (!$uid) { echo json_encode(['ok' => false, 'msg' => 'Please log in first.']); break; }
                $u = getUserById($uid);
                if (!$u) { echo json_encode(['ok' => false, 'msg' => 'Account not found.']); break; }
                if (!empty($u['merged_into'])) {
                    echo json_encode(['ok' => true, 'already' => true, 'url' => waizHubLink()]); break;
                }
                $token = waizCreateTransferToken((int) $uid);
                // Learnify reads the merge token when it signs in (waizApplyTransferFromInitData), so the link opens Learnify. It named
                // @waizearn_bot, whose app became the hub after the Learnify split — the hub never reads xfer (fixed 2026-12-19).
                echo json_encode(['ok' => true, 'url' => 'https://t.me/' . LEARNIFY_BOT_USERNAME . '?startapp=xfer' . $token]);
                break;
            }

            case 'merge_to_telegram_username': {
                if (!$uid) { echo json_encode(['ok' => false, 'msg' => 'Please log in first.']); break; }
                $source = getUserById($uid);
                if (!$source) { echo json_encode(['ok' => false, 'msg' => 'Account not found.']); break; }
                if (!empty($source['merged_into'])) {
                    echo json_encode(['ok' => true, 'already' => true, 'msg' => 'This account is already merged.', 'url' => waizHubLink()]); break;
                }
                $telegramUsername = trim((string) ($_POST['telegram_username'] ?? ''));
                $telegramUsername = ltrim($telegramUsername, '@');
                if ($telegramUsername === '' || !preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $telegramUsername)) {
                    echo json_encode(['ok' => false, 'msg' => 'Enter the username of your Telegram Mini App account.']); break;
                }
                $db = getDB();
                $tgClauses = [];
                if (tableHasColumn($db, 'users', 'telegram_id')) $tgClauses[] = 'COALESCE(telegram_id, 0) <> 0';
                if (tableHasColumn($db, 'users', 'tg_user_id')) $tgClauses[] = 'COALESCE(tg_user_id, 0) <> 0';
                if (tableHasColumn($db, 'users', 'auth_provider')) $tgClauses[] = "auth_provider = 'telegram'";
                $tgWhere = $tgClauses ? '(' . implode(' OR ', $tgClauses) . ')' : '1=0';
                $statusWhere = tableHasColumn($db, 'users', 'status') ? "AND COALESCE(status, 'active') <> 'merged'" : '';
                $stmt = $db->prepare("
                    SELECT *
                    FROM users
                    WHERE (username = ? OR LOWER(username) = LOWER(?))
                      AND id <> ?
                      {$statusWhere}
                      AND {$tgWhere}
                    ORDER BY id DESC
                    LIMIT 1
                ");
                $stmt->execute([$telegramUsername, $telegramUsername, (int) $uid]);
                $target = $stmt->fetch(PDO::FETCH_ASSOC);
                $targetDb = $db;
                $targetIsMiniDb = false;
                if (!$target && function_exists('getMiniAppDB')) {
                    $miniDb = getMiniAppDB();
                    if ($miniDb) {
                        try {
                            $miniTgClauses = [];
                            if (tableHasColumn($miniDb, 'users', 'telegram_id')) $miniTgClauses[] = 'COALESCE(telegram_id, 0) <> 0';
                            if (tableHasColumn($miniDb, 'users', 'tg_user_id')) $miniTgClauses[] = 'COALESCE(tg_user_id, 0) <> 0';
                            if (tableHasColumn($miniDb, 'users', 'auth_provider')) $miniTgClauses[] = "auth_provider = 'telegram'";
                            $miniTgWhere = $miniTgClauses ? '(' . implode(' OR ', $miniTgClauses) . ')' : '1=0';
                            $miniStatusWhere = tableHasColumn($miniDb, 'users', 'status') ? "AND COALESCE(status, 'active') <> 'merged'" : '';
                            $miniStmt = $miniDb->prepare("
                                SELECT *
                                FROM users
                                WHERE (username = ? OR LOWER(username) = LOWER(?))
                                  {$miniStatusWhere}
                                  AND {$miniTgWhere}
                                ORDER BY id DESC
                                LIMIT 1
                            ");
                            $miniStmt->execute([$telegramUsername, $telegramUsername]);
                            $target = $miniStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                            if ($target) {
                                $targetDb = $miniDb;
                                $targetIsMiniDb = true;
                            }
                        } catch (Throwable $e) {
                            error_log('merge_to_telegram_username mini lookup failed: ' . $e->getMessage());
                        }
                    }
                }
                if (!$target) {
                    echo json_encode(['ok' => false, 'msg' => 'No Telegram Mini App account found with that username. Open the Mini App once, then try again.']); break;
                }
                if ((int) $target['id'] === (int) $uid) {
                    echo json_encode(['ok' => false, 'msg' => 'That is already this account. Enter your Telegram Mini App account username.']); break;
                }
                if (!empty($target['merged_into'])) {
                    echo json_encode(['ok' => false, 'msg' => 'That Telegram account is already merged into another account.']); break;
                }
                $res = ($targetIsMiniDb && function_exists('waizMergeLegacyAccountIntoMiniApp'))
                    ? waizMergeLegacyAccountIntoMiniApp((int) $uid, (int) $target['id'])
                    : waizMergeUserAccounts($targetDb, (int) $uid, (int) $target['id']);
                if (empty($res['success'])) {
                    echo json_encode(['ok' => false, 'msg' => $res['msg'] ?? 'Could not merge the account.']); break;
                }
                $mergedEmail = trim((string) ($source['email'] ?? ''));
                echo json_encode([
                    'ok' => true,
                    'already' => !empty($res['already']),
                    'msg' => $res['msg'] ?? 'Account merged successfully.',
                    'url' => waizHubLink(),
                    'target_username' => (string) ($target['username'] ?? $telegramUsername),
                    'merged_email' => $mergedEmail,
                    'merged_points' => $res['merged_points'] ?? 0,
                    'merged_waiz_cash' => $res['merged_waiz_cash'] ?? 0,
                ]);
                break;
            }

            case 'logout': {
                $_SESSION = [];
                if (ini_get('session.use_cookies')) {
                    $p = session_get_cookie_params();
                    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
                }
                session_destroy();
                echo json_encode(['ok' => true]);
                break;
            }

            /* ---- Reviews: read (public). Filter + paging; the visitor's own review when signed in. ---- */
            case 'get_ratings': {
                $db = getDB();
                $filter = (string) ($_POST['filter'] ?? 'all');
                if (!in_array($filter, ['all', 'critical', 'mixed', 'positive', '1', '2', '3', '4', '5'], true)) $filter = 'all';
                $snap = waizRatingsSnapshot($db, 12, $filter, max(0, (int) ($_POST['offset'] ?? 0)));
                echo json_encode(['ok' => true, 'data' => $snap, 'me' => waizReviewStateFor($db, $uid),
                    'csrf' => ($uid && function_exists('waizCsrfToken')) ? waizCsrfToken() : '']);
                break;
            }
            case 'get_withdrawals': {
                echo json_encode(['ok' => true, 'items' => waizLandingWithdrawals(getDB(), (int) ($_POST['limit'] ?? 20))]);
                break;
            }

            case 'get_leaderboard': {
                echo json_encode(['ok' => true, 'data' => waizLandingLeaderboard(getDB(), min(5, max(1, (int) ($_POST['limit'] ?? 5))), $uid)]);
                break;
            }

            case 'get_home_feeds': {
                $db = getDB();
                echo json_encode([
                    'ok' => true,
                    'ratings' => waizRatingsSnapshot($db, 3),
                    'withdrawals' => waizLandingWithdrawals($db, 5),
                    'leaderboard' => waizLandingLeaderboard($db, 5, $uid),
                ]);
                break;
            }

            /* ---- Reviews: write / edit / delete — the signed-in author only (moderation lives in the dashboard). ---- */
            case 'submit_rating':
            case 'delete_review': {
                $token = (string) ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_WAIZ_CSRF'] ?? ''));
                if (function_exists('waizCsrfValid') && !waizCsrfValid($token)) {
                    echo json_encode(['ok' => false, 'msg' => 'Your session expired. Refresh the page and try again.']); break;
                }
                if (!$uid) { echo json_encode(['ok' => false, 'msg' => 'Sign in to write a review.']); break; }
                $db = getDB();
                $res = $action === 'delete_review'
                    ? waizReviewDelete($db, (int) $uid)
                    : waizReviewSave($db, (int) $uid, (int) ($_POST['stars'] ?? 0), (string) ($_POST['title'] ?? ''), (string) ($_POST['body'] ?? ''),
                        (string) ($_POST['display'] ?? 'masked'), 'web');
                echo json_encode(['ok' => (bool) $res['ok'], 'msg' => (string) ($res['msg'] ?? ''), 'me' => waizReviewStateFor($db, (int) $uid),
                    'data' => waizRatingsSnapshot($db, 12)]);
                break;
            }
            default:
                echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
        }
    } catch (Throwable $e) {
        error_log('main landing action [' . $action . '] error: ' . $e->getMessage());
        $isDbDown = ($e instanceof PDOException)
            || stripos($e->getMessage(), 'SQLSTATE') !== false
            || stripos($e->getMessage(), 'connection') !== false
            || stripos($e->getMessage(), 'refused') !== false;
        $msg = $isDbDown
            ? 'We can’t reach our servers right now. Please try again in a moment.'
            : 'Something went wrong. Please try again.';
        if ($action === 'google_login' && !$isDbDown) {
            $msg = 'Google sign-in failed: ' . ($e->getMessage() ?: 'server error');
        }
        echo json_encode(['ok' => false, 'msg' => $msg]);
    }
    exit;
}

/* ----------------------------------------------------------------------------
 *  Page render — view data (auth/merge logic unchanged).
 * ------------------------------------------------------------------------- */
// Never let browsers/Telegram WebView cache the landing HTML — the weekly
// Top Earners list is baked into it, and a cached copy showed LAST week's
// leaderboard until the cache expired (the "stuck leaderboard" bug).
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
$currentUser = $uid ? getUserById($uid) : null;
if ($currentUser && ($currentUser['status'] ?? 'active') === 'suspended') { $currentUser = null; }
$isLandingAdmin = waizLandingIsAdmin($currentUser);
$isMerged   = $currentUser && !empty($currentUser['merged_into']);
$username   = $currentUser ? (string) ($currentUser['username'] ?? 'there') : '';
$userCode   = $currentUser ? (string) ($currentUser['user_code'] ?? '') : '';
$points     = $currentUser ? (int) ($currentUser['points'] ?? 0) : 0;
$waizCash   = $currentUser ? (float) ($currentUser['waiz_cash'] ?? 0) : 0.0;
$avatarRaw  = $currentUser ? trim((string) ($currentUser['avatar'] ?? '')) : '';
$avatarUrl  = ($avatarRaw === '' || $avatarRaw === 'default') ? 'favicon_io/icon-192.png' : $avatarRaw;
$email      = $currentUser ? trim((string) ($currentUser['email'] ?? '')) : '';
$view       = !$currentUser ? 'guest' : ($isMerged ? 'merged' : 'transfer');
$mergedIntoUser = ($isMerged && !empty($currentUser['merged_into'])) ? getUserById((int) $currentUser['merged_into']) : null;
$mergedIntoName = $mergedIntoUser ? (string) ($mergedIntoUser['username'] ?? '') : '';

/* Ratings snapshot for the initial paint (defensive: never breaks the page). */
try {
    $ratingsDb = getDB();
    // Not rendered by the current index — the activity panel replaced the
    // payouts section. Fetched on demand through the 'withdrawals' action
    // instead of on every request.
    $landingLeaderboard = waizLandingLeaderboard($ratingsDb, 5, $uid);
} catch (Throwable $e) {
    error_log('ratings initial render error: ' . $e->getMessage());
}
$landingWithdrawals = $landingWithdrawals ?? [];
$landingLeaderboard = $landingLeaderboard ?? ['label' => 'Current week, Mon 00:00 Asia/Manila', 'rows' => [], 'mine' => null];

/* CSRF token for the rating submit (auth actions keep their own handling). */
$csrfToken = function_exists('waizCsrfToken') ? waizCsrfToken() : '';

/* Tiny escape helper for this template only. */
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
if (!function_exists('waizStarRow')) {
    function waizStarRow(float $value, string $cls = ''): string {
        $out = '<span class="stars ' . $cls . '" role="img" aria-label="' . e(number_format($value, 1)) . ' out of 5">';
        for ($i = 1; $i <= 5; $i++) {
            $fill = $value >= $i ? 100 : ($value > ($i - 1) ? (int) round(($value - ($i - 1)) * 100) : 0);
            $out .= '<span class="star"><span class="star-fill" style="width:' . $fill . '%"></span></span>';
        }
        return $out . '</span>';
    }
}
// Agent-referred visitors get deep links that carry the agent id into the app.
$botUrl = e($waizAgentRef > 0 ? 'https://t.me/' . LEARNIFY_BOT_USERNAME . '?startapp=agref' . $waizAgentRef : LEARNIFY_APP_URL);
$paldearnUrl = e($waizAgentRef > 0 ? 'https://t.me/paldearn_bot?startapp=agref' . $waizAgentRef : WAIZ_PALDEARN_APP_URL);
// App-picker choices open the bot chat first. Telegram only launches the Mini App
// after the user deliberately taps the bot's action button; referrals are carried
// as /start payloads so attribution is preserved without an automatic app launch.
$botChatUrl = e($waizAgentRef > 0 ? 'https://t.me/' . LEARNIFY_BOT_USERNAME . '?start=agref' . $waizAgentRef : LEARNIFY_CHAT_URL);
$paldearnChatUrl = e($waizAgentRef > 0 ? 'https://t.me/paldearn_bot?start=agref' . $waizAgentRef : 'https://t.me/paldearn_bot');
$requestScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$requestHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
$requestPath = strtok((string) ($_SERVER['REQUEST_URI'] ?? '/index.php'), '?') ?: '/index.php';
$publicBase = $requestScheme . '://' . $requestHost . rtrim(str_replace('\\', '/', dirname($requestPath)), '/');

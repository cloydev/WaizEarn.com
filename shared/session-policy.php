<?php
declare(strict_types=1);
/**
 * One rule for "does this request actually need a PHP session?".
 *
 * WHY
 * ---
 * A session file costs an inode and lives for thirty days. Inodes are a hard
 * hosting quota: when they fill, the account cannot create files at all — no
 * uploads, no logs, no new sessions, no database export. It fails as a total
 * outage, not a slowdown.
 *
 * Two entry points were creating one file per visit for people who never read
 * anything out of the session:
 *
 *   includes/waiz/backend.php   the public marketing site — every crawler,
 *                               uptime pinger and link preview got a file
 *   app/bootstrap.php           the Waiz Prism hub — EVERY Telegram open, and
 *                               every 45-second leaderboard poll
 *
 * The hub is the expensive one. It identifies people from Telegram initData on
 * each request (whVerifyInitData) and never reads identity out of $_SESSION, so
 * the session it was starting held nothing but a cached country code — and that
 * two-letter string was enough to make the file non-empty, which meant the
 * sweeper kept it for the full thirty days instead of one.
 *
 * THE RULE
 * --------
 * Start a session only when one is genuinely in play:
 *   - the page declares it needs one (WAIZ_NEEDS_SESSION) — sign-in, CSRF forms
 *   - the visitor already carries a session cookie — possibly signed in already
 *   - a state-changing method, for entry points whose writes are CSRF-protected
 *
 * That last clause is a parameter, not a constant, because it is not true
 * everywhere: the hub's POST endpoints authenticate with a signed Telegram
 * payload rather than a session CSRF token, so forcing a session on them would
 * put the per-visit file straight back.
 */

if (!function_exists('waizSessionWanted')) {

/**
 * @param bool $writesNeedSession true when this entry point's non-GET requests
 *                                are protected by a session-backed CSRF token.
 */
function waizSessionWanted(bool $writesNeedSession = true): bool
{
    // An explicit declaration always wins: the page knows something we do not.
    if (defined('WAIZ_NEEDS_SESSION') && WAIZ_NEEDS_SESSION) return true;

    // Somebody who already holds one — honour it, they may be signed in.
    if (!empty($_COOKIE[session_name()])) return true;

    // CLI has no request method; a cron must never mint a session file.
    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? ''));
    if ($writesNeedSession && $method !== '' && $method !== 'GET' && $method !== 'HEAD') {
        return true;
    }

    return false;
}

/**
 * Start a session now, with the platform's save path and cookie settings.
 *
 * Call this from a code path that has just discovered it needs one after the
 * bootstrap already decided it did not. Safe to call repeatedly, and safe to
 * call after output has begun — it simply reports failure rather than emitting
 * a "headers already sent" warning onto the page.
 */
function waizSessionEnsure(): bool
{
    if (session_status() === PHP_SESSION_ACTIVE) return true;
    if (session_status() === PHP_SESSION_DISABLED) return false;
    if (headers_sent()) return false;

    $root = dirname(__DIR__);
    $dir  = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);

    // is_writable() alone is not enough: a full disk or a stale ACL still makes
    // session_start() fail. Probe a real write, exactly as functions.php does,
    // so both paths agree on where sessions live.
    $usable = false;
    if (is_dir($dir) && is_writable($dir)) {
        $probe = $dir . DIRECTORY_SEPARATOR . '.probe';
        if (@file_put_contents($probe, '1') !== false) { @unlink($probe); $usable = true; }
    }
    if ($usable) {
        session_save_path($dir);
    } elseif (is_writable(sys_get_temp_dir())) {
        session_save_path(sys_get_temp_dir());
    }

    $lifetime = 60 * 60 * 24 * 30;
    ini_set('session.gc_maxlifetime', (string) $lifetime);
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path'     => '/',
        'domain'   => '',
        'secure'   => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        // 'None' so the cookie survives Telegram's WebView, which loads the app
        // cross-site. It requires Secure, which live is and local is not — hence
        // the pairing above rather than a hard-coded value.
        'samesite' => (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'None' : 'Lax',
    ]);

    if (!@session_start()) return false;

    // A custom save path gets NO garbage collection from PHP. Without this the
    // directory grows forever, which is the whole reason this file exists.
    $gc = __DIR__ . DIRECTORY_SEPARATOR . 'session-gc.php';
    if (is_file($gc)) {
        require_once $gc;
        if (function_exists('waizMaybeSweepSessions')) waizMaybeSweepSessions();
        if (function_exists('waizDiscardEmptySessionAtShutdown')) waizDiscardEmptySessionAtShutdown();
    }
    return true;
}

/** True when there is a live session to read from or write to. */
function waizSessionLive(): bool
{
    return session_status() === PHP_SESSION_ACTIVE;
}

}

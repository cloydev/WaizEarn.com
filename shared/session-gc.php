<?php
declare(strict_types=1);
/**
 * Session garbage collection for the app's OWN session directories.
 *
 * WHY THIS FILE HAS TO EXIST
 * --------------------------
 * Every app here calls `session_save_path(<app>/uploads/sessions)` so that
 * session files live inside the account rather than a shared /tmp. That is the
 * right call for isolation, and it has one consequence nobody accounted for:
 *
 *   **PHP's session garbage collector never runs on a custom save path.**
 *
 * Debian/Ubuntu-family PHP — which is what Hostinger runs — ships with
 * `session.gc_probability = 0` and delegates cleanup to a system cron that only
 * ever sweeps the DEFAULT save path (/var/lib/php/sessions). The moment
 * session_save_path() is overridden, that cron stops applying and nothing else
 * takes over. Session files then accumulate for the life of the account.
 *
 * Measured on the development copy alone, from testing traffic only:
 *
 *   uploads/sessions           937 files   51% of them ZERO BYTES   98% older than 7 days
 *   learnify/uploads/sessions  230 files
 *
 * On a live account with real traffic this is the single largest consumer of
 * inodes, and inodes are a hard hosting quota — when it fills, the account stops
 * being able to create files at all: no uploads, no logs, no new sessions, and
 * a database export cannot be written. It fails as a total outage, not as a
 * slowdown.
 *
 * The zero-byte half matters most. Every crawler, uptime pinger and preview bot
 * that touches a PHP page gets `session_start()` called on it, which creates a
 * file, and stores nothing. Those are pure waste and can be dropped within a day
 * with nothing at risk.
 *
 * WHY NOT JUST SHORTEN gc_maxlifetime
 * -----------------------------------
 * Because it is deliberately 30 days and it is load-bearing. The session cookie
 * has the same lifetime, and Telegram's WebView drops cookies aggressively — a
 * shorter server-side lifetime would log real players out mid-grind. Real
 * sessions keep the full 30 days here. Only genuinely dead ones go early.
 */

if (!function_exists('waizSweepSessionDir')) {

// define(), not const: this block is inside a function_exists() guard, and a
// `const` declaration is only legal at the top level of a file.
/** Empty sessions are bots. Nothing is stored in them, so a day is generous. */
define('WAIZ_SESSION_EMPTY_TTL', 86400);          // 1 day
/** Real sessions keep the full cookie lifetime so nobody is logged out early. */
define('WAIZ_SESSION_TTL',       86400 * 30);     // 30 days
/** Work cap per pass, so a sweep can never stall a player's request. */
define('WAIZ_SESSION_SCAN_CAP',  4000);

/**
 * Sessions that carry no identity are litter, whatever their size.
 *
 * Measured on the real directories, the overwhelming majority of NON-empty
 * session files hold exactly one thing and it is not a person:
 *
 *   186  waiz_csrf   a CSRF token minted for a form that was never submitted
 *    79  hf_csrf     the same, from Hearnify
 *    39  wh_geo_cc   the hub's two-letter country cache
 *
 * Those were being kept for thirty days because "non-empty" was read as "in
 * use". They are dead the moment the request that made them ends, and it is
 * that misclassification — not the empty files — that filled the quota.
 *
 * Anything holding a real identity keeps the full thirty days, so no player and
 * no administrator is ever signed out early by this.
 */
define('WAIZ_SESSION_ANON_TTL', 86400 * 2);       // 2 days

/**
 * Keys that mean "somebody is signed in". A file containing any of these is
 * protected. Kept deliberately broad: the cost of keeping one extra file is an
 * inode, the cost of dropping one is a person losing their place.
 */
define('WAIZ_SESSION_IDENTITY_KEYS', 'user_id|telegram_id|tg_user_id|dashboard_auth|dashboard_gate|dashboard_username|admin_username|admin_id|admin_logged_in|agent_id|agent_username|hf_user|hf_user_id|hf_telegram_id|pd_user_id|tr_user_id|logged_in|is_admin|waiz_auth_verified');

/**
 * Read just enough of a session file to know whether it belongs to somebody.
 *
 * PHP's session serialiser writes `key|<value>` at the top level, so a prefix
 * read is enough — there is no need to pull a whole file into memory to decide,
 * and on a directory of hundreds of thousands of files that difference matters.
 */
function waizSessionHasIdentity(string $path): bool
{
    $fh = @fopen($path, 'rb');
    if (!$fh) return true;                    // unreadable: assume it matters
    $head = (string) @fread($fh, 4096);
    @fclose($fh);
    if ($head === '') return false;
    return (bool) preg_match('/(?:^|;|\})(' . WAIZ_SESSION_IDENTITY_KEYS . ')\|/', $head);
}

/**
 * Delete expired session files from one directory.
 *
 * @param string $dir      the session save path
 * @param int    $cap      most files to examine in this pass (0 = no limit, for CLI/cron)
 * @return array{scanned:int,deleted:int,freed:int,capped:bool}
 */
function waizSweepSessionDir(string $dir, int $cap = WAIZ_SESSION_SCAN_CAP): array
{
    $out = ['scanned' => 0, 'deleted' => 0, 'freed' => 0, 'capped' => false];
    if ($dir === '' || !is_dir($dir)) return $out;

    // opendir(), not glob(): glob() builds the entire filename list in memory
    // first, which on a directory holding hundreds of thousands of entries is
    // itself an out-of-memory risk — the exact situation this cleans up after.
    $handle = @opendir($dir);
    if (!$handle) return $out;

    $now = time();
    while (($entry = readdir($handle)) !== false) {
        if (strncmp($entry, 'sess_', 5) !== 0) continue;   // never touch anything else
        if ($cap > 0 && $out['scanned'] >= $cap) { $out['capped'] = true; break; }
        $out['scanned']++;

        $path = $dir . DIRECTORY_SEPARATOR . $entry;
        $size = @filesize($path);
        $age  = $now - (int) @filemtime($path);
        if ($size === false) continue;

        // Cheapest test first: an empty file needs no read at all. Then the
        // identity check, which only runs for files already past the short TTL,
        // so a busy directory is not re-read on every pass.
        if ($size === 0) {
            $ttl = WAIZ_SESSION_EMPTY_TTL;
        } elseif ($age > WAIZ_SESSION_ANON_TTL) {
            $ttl = waizSessionHasIdentity($path) ? WAIZ_SESSION_TTL : WAIZ_SESSION_ANON_TTL;
        } else {
            $ttl = WAIZ_SESSION_TTL;
        }
        if ($age <= $ttl) continue;

        if (@unlink($path)) { $out['deleted']++; $out['freed'] += (int) $size; }
    }
    closedir($handle);
    return $out;
}

/**
 * Sweep the current session path occasionally, from inside a normal request.
 *
 * A cron is the better home for this (see tools/session-cleanup.php) but it
 * cannot be relied on: this app is deployed by manual upload, so a cron may
 * simply never be configured. A 1-in-$odds inline pass guarantees the directory
 * is bounded even with no cron at all, and the stamp file keeps concurrent
 * requests from all sweeping at once.
 */
function waizMaybeSweepSessions(int $odds = 200, int $minIntervalSeconds = 900): void
{
    try {
        $dir = session_save_path();
        if ($dir === '' || !is_dir($dir) || !is_writable($dir)) return;
        if (random_int(1, max(1, $odds)) !== 1) return;

        // One sweeper at a time. A stamp older than the interval wins the slot.
        $stamp = $dir . DIRECTORY_SEPARATOR . '.gc-stamp';
        $last  = is_file($stamp) ? (int) @filemtime($stamp) : 0;
        if (time() - $last < $minIntervalSeconds) return;
        if (@touch($stamp) === false) return;

        waizSweepSessionDir($dir);
    } catch (Throwable $e) {
        // Cleanup must never take a page down with it.
    }
}

/**
 * Remove a session file at shutdown when the request stored absolutely
 * nothing. PHP creates the file at session_start(), even if no value is ever
 * written; keeping that zero-byte file provides no continuity and costs one
 * inode. Non-empty sessions are untouched and retain the normal TTL policy.
 */
function waizDiscardEmptySessionAtShutdown(): void
{
    static $registered = false;
    if ($registered || session_status() !== PHP_SESSION_ACTIVE) return;
    $registered = true;
    $dir = session_save_path();
    $id = session_id();
    if ($dir === '' || $id === '' || !preg_match('/^[A-Za-z0-9,-]+$/', $id)) return;

    register_shutdown_function(static function () use ($dir, $id): void {
        // Most reads release the session lock early (session_write_close) so
        // parallel calls do not queue. The file is already written by then, so
        // this used to return here and keep it: 4,616 of Learnify's 7,149
        // session files were these empty leftovers. $_SESSION stays readable
        // after an early close, so "stored nothing" is still knowable.
        if (!empty($_SESSION)) return;
        if (session_status() === PHP_SESSION_ACTIVE) @session_write_close();
        $current = (string) session_id();
        foreach (array_unique([$id, $current]) as $sid) {
            if ($sid === '' || !preg_match('/^[A-Za-z0-9,-]+$/', $sid)) continue;
            $path = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . 'sess_' . $sid;
            clearstatcache(true, $path);
            if (is_file($path) && @filesize($path) === 0) @unlink($path);
        }
    });
}

}

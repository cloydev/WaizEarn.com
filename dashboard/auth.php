<?php
declare(strict_types=1);
// The sign-in pages sit at the site root. "../" was right for dashboard/index.php only: from dashboard/api/* it pointed
// at /dashboard/admin… (404), so an expired session showed "Not Found" inside Linktree previews (2026-11-18).
$dashSiteRoot = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
if (!dashAuthenticated() || (getDashboardAuthRole() === 'admin' && empty($_SESSION['waiz_admin_entry_v2']))) {
    http_response_code(404);
    exit;
}
if (getDashboardAuthRole() !== 'admin') { header('Location: ' . $dashSiteRoot . '/agent91480273655092'); exit; }
/*
 * Release the session lock here.
 *
 * PHP locks the session file for the whole request, so every dashboard request
 * from one browser runs ONE AT A TIME. On localhost every database and Telegram
 * call is instant and nobody notices. On the live host one slow call — a
 * webhook check that waits on api.telegram.org, a PaldEarn connection that
 * times out, a heavy report — held the lock, every click queued behind it, and
 * the shell gave up after 15 seconds with "Dashboard took too long to respond".
 *
 * From this line on the dashboard only READS the session: the CSRF token is
 * created first so it is stored, and $_SESSION stays readable after the close.
 * An endpoint that must still write (Audius sign-in) defines DASH_KEEP_SESSION.
 */
if (function_exists('hfCsrfToken')) hfCsrfToken();
if (!defined('DASH_KEEP_SESSION') && session_status() === PHP_SESSION_ACTIVE) session_write_close();

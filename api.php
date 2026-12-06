<?php
/*
 * api.php — small dashboard entry points.
 *
 * Currently exposes a developer shortcut:
 *   http://localhost/waiz/api.php?action=dev_login
 * which signs the current browser straight into the admin dashboard (no PIN
 * prompt) and redirects to dashboard.php. For safety this works ONLY from
 * localhost — remote requests get a 404 — so it can never be a production
 * backdoor.
 */

date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/functions.php'; // starts the shared dashboard session

header('X-Robots-Tag: noindex, nofollow, noarchive', true);

$action = (string) ($_GET['action'] ?? $_POST['action'] ?? '');

function apiRequestIsLocal(): bool {
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (in_array($remote, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
        return true;
    }
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $host = preg_replace('/:\d+$/', '', $host); // strip port
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true);
}

switch ($action) {
    case 'dev_login':
        if (!apiRequestIsLocal()) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            exit('404 Not Found');
        }
        // Authenticate as admin using the configured admin PIN, then bounce to
        // the dashboard. verifyAdminPin() sets the session and writes it out.
        verifyAdminPin(ADMIN_PIN);
        header('Location: dashboard.php');
        exit;

    default:
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('404 Not Found');
}

<?php
declare(strict_types=1);
require_once __DIR__ . '/dashboard/legacy-redirect.php';

header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');
$entryBase = dashboardLegacyBasePath();
$entryPath = rtrim(rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '', 2)[0]), '/');
$entryMethod = $_SERVER['REQUEST_METHOD'] ?? '';
require_once __DIR__ . '/functions.php';
$entering = $entryPath === $entryBase . WAIZ_ADMIN_URL_KEY;
$masked = $entryPath === rawurldecode(dashboardMaskedPath());
if (!(($entering && in_array($entryMethod, ['GET','HEAD'], true))
    || ($masked && in_array($entryMethod, ['GET','HEAD','POST'], true)))) {
    http_response_code(404);
    exit;
}

header('Cache-Control: private, no-store');
if (session_status() !== PHP_SESSION_ACTIVE) {
    http_response_code(503);
    exit('Session unavailable. Please try again.');
}
if ($entering) {
    // This only opens the PIN form. The existing administrator login owns authentication.
    $_SESSION['waiz_admin_entry_v2'] = time();
    unset($_SESSION['waiz_admin_entry'], $_SESSION['waiz_admin_page']);
    header('Location: ' . dashboardMaskedPath(), true, 303);
    exit;
}
$entered = (int) ($_SESSION['waiz_admin_entry_v2'] ?? 0);
$signedIn = ($_SESSION['dashboard_auth'] ?? false) === true;
if (!$entered || (!$signedIn && $entered < time() - 900) || ($signedIn && getDashboardAuthRole() !== 'admin')) {
    http_response_code(404);
    exit;
}
if ($entryMethod === 'POST' && isset($_POST['waiz_sign_out'])) {
    $expected = $_SESSION['waiz_admin_sign_out'] ?? '';
    if (!$signedIn || !$expected || !is_string($_POST['waiz_sign_out']) || !hash_equals($expected, $_POST['waiz_sign_out'])) {
        http_response_code(403);
        exit;
    }
    logoutAdmin();
    header('Location: ' . $entryBase, true, 303);
    exit;
}
if (!$signedIn) {
    define('WAIZ_ENTRY_FORM', true);
    require __DIR__ . '/dashboard/legacy.php';
    exit;
}
$_SESSION['waiz_admin_sign_out'] ??= bin2hex(random_bytes(24));
session_write_close();
$frameUrl = $entryBase . 'dashboard/panel';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Waiz Earn · Dashboard</title>
<style>html,body,iframe{display:block;width:100%;height:100%;margin:0;border:0;background:#090e1b}body{overflow:hidden}</style>
</head>
<body><iframe title="Waiz Earn dashboard" allow="clipboard-write; fullscreen" src="<?= htmlspecialchars($frameUrl, ENT_QUOTES, 'UTF-8') ?>"></iframe></body>
</html>

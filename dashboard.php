<?php
declare(strict_types=1);

// Compatibility entry for old bookmarks, rewrites, agent.php, and legacy AJAX.
//
// The old console is NO LONGER a management surface. It survives only as
//   1. the admin/agent PIN login screen, and
//   2. the `admin_action` AJAX backend the modular dashboard posts to.
// Every authenticated admin page view — including the old ?legacy=1 and
// ?menu=… deep links — is redirected into dashboard/, so the retired console
// can never render on top of the new one again.
require_once __DIR__ . '/functions.php';

$isManagerDoor = defined('DASHBOARD_PORTAL') && DASHBOARD_PORTAL === 'manager';
$isAdminSession = (($_SESSION['dashboard_auth'] ?? null) === true)
    && function_exists('getDashboardAuthRole')
    && getDashboardAuthRole() === 'admin';
// Only two things still belong to the old file: signing out, and the AJAX
// backend (admin_action posts, and the login form POST itself).
$isLegacyRequest = isset($_GET['logout'])
    || isset($_POST['admin_action']) || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET';

if (!$isManagerDoor && $isAdminSession && !$isLegacyRequest) {
    require_once __DIR__ . '/dashboard/legacy-redirect.php';
    header('Location: ' . dashboardLegacyMenuTarget((string) ($_GET['menu'] ?? 'dashboard')), true, 302);
    exit;
}

require __DIR__ . '/dashboard/legacy.php';

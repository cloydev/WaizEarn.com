<?php
declare(strict_types=1);

// The agent portal is separate. Only authorized legacy action posts remain
// here for administrators. Login and logout live on the masked controller.
require_once __DIR__ . '/functions.php';

$isManagerDoor = defined('DASHBOARD_PORTAL') && DASHBOARD_PORTAL === 'manager';
if (!$isManagerDoor) {
    $role = getDashboardAuthRole();
    $allowed = ($_SESSION['dashboard_auth'] ?? false) === true
        && ($role === 'manager' || ($role === 'admin' && !empty($_SESSION['waiz_admin_entry_v2'])));
    if (!$allowed || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || !isset($_POST['admin_action']) || isset($_GET['logout'])) {
        http_response_code(404);
        exit;
    }
}

require __DIR__ . '/dashboard/legacy.php';

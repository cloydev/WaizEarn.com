<?php
declare(strict_types=1);
// Sidebar counters only. Pages that resolve a queue item in place (approve a
// payout, review a proof) call this instead of re-rendering the whole route,
// so the navigation numbers stay honest without a page reload.
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/services/DashboardNavigationService.php';
if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

try {
    $badges = DashboardNavigationService::badges();
    $labels = [];
    foreach ($badges as $page => $count) $labels[$page] = DashboardNavigationService::label((int) $count);
    dashJson(['success' => true, 'badges' => $labels, 'counts' => $badges]);
} catch (Throwable $e) {
    error_log('Dashboard nav badges: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'Could not read the queue counters.'], 500);
}

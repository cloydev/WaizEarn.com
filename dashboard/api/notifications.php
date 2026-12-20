<?php
declare(strict_types=1);
// Polled by the dashboard shell (~45s). Source ID cursors power browser alerts
// for feedback, reviews, requests and activity across the company. Keep the
// previously configured Telegram redeem alerts on their existing snapshot.
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/services/CloudConnectService.php';
require_once dirname(__DIR__) . '/services/DashboardNotificationService.php';
if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
$scope = getDashboardAuthRole() . ':' . (int) ($_SESSION['dashboard_agent_id'] ?? $_SESSION['user_id'] ?? 0);
// Network/database probes below may take a few seconds. PHP sessions are
// locked per browser; release the lock so navigating the dashboard never has
// to wait behind this background poll.
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

try {
    $after = json_decode((string) ($_GET['after'] ?? '{}'), true);
    $seen = json_decode((string) ($_GET['seen'] ?? '{}'), true);
    $activity = DashboardNotificationService::snapshot(is_array($after) ? $after : [], is_array($seen) ? $seen : []);
    $counts = [];
    $new = [];
    try {
        $counts = CloudConnectService::pendingCounts();
        $settings = CloudConnectService::notifySettings();
        $last = $settings['last_counts'];
        foreach (['waizearn' => 'Learnify', 'paldearn' => 'PaldEarn', 'hearnify' => 'Hearnify'] as $key => $label) {
            $delta = $counts[$key] - (int) ($last[$key] ?? 0);
            if ($delta > 0) $new[] = ['app' => $label, 'delta' => $delta, 'pending' => $counts[$key]];
        }
        if ($counts !== $last) CloudConnectService::storeNotifyCounts($counts);
        if ($new && $settings['enabled']) {
            $lines = array_map(fn($n) => "• {$n['app']}: +{$n['delta']} new (now {$n['pending']} pending)", $new);
            CloudConnectService::telegramNotify("🔔 <b>New redeem request</b>\n" . implode("\n", $lines) . "\nTotal pending: {$counts['total']}");
        }
    } catch (Throwable $e) {
        // A legacy alert-settings/cloud failure must not hide working sources.
        error_log('Dashboard legacy redeem alerts: ' . $e->getMessage());
    }
    dashJson(['success' => true, 'counts' => $counts, 'new' => $new, 'scope' => $scope] + $activity);
} catch (Throwable $e) {
    error_log('Dashboard notifications: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'Notification check failed.'], 500);
}

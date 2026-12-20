<?php
declare(strict_types=1);
/**
 * Dashboard › Promoters — the manager's single endpoint (rebuilt programme, 2026-11-19).
 *
 * GET  ?action=<read>              → {success, data}
 * GET  ?action=payouts_csv&status= → a CSV file for paying a cycle in bulk
 * POST {action, …, csrf_token}     → {success, data}
 *
 * Dashboard administrators only (auth.php). Every change is POST + the dashboard CSRF token and is written to
 * pm_events with the signed-in dashboard account as the actor. The logic lives in promoters/src/Admin.php.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/promoters/bootstrap.php';

use Waiz\Promoters\App\Admin;
use Waiz\Promoters\App\Worker;
use Waiz\Promoters\Lib\ApiError;

header('X-Content-Type-Options: nosniff');
$pmMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$pmIn = $pmMethod === 'POST' ? dashInput() + $_GET : $_GET;
$pmAction = preg_replace('/[^a-z_]/', '', (string) ($pmIn['action'] ?? 'overview'));
try {
    if ($pmMethod === 'POST') dashRequireCsrf($pmIn);
    elseif ($pmMethod !== 'GET') dashJson(['success' => false, 'message' => 'Use GET or POST.'], 405);
    $pmWho = (string) ($_SESSION['dashboard_user_id'] ?? $_SESSION['admin_id'] ?? '');
    $pmActor = 'admin:' . ($pmWho !== '' ? $pmWho : (getDashboardAuthRole() ?: 'dashboard'));
    if ($pmAction === 'payouts_csv' && $pmMethod === 'GET') {
        $csv = Admin::csv(preg_replace('/[^a-z]/', '', (string) ($pmIn['status'] ?? 'open')) ?: 'open');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="promoter-payouts-' . gmdate('Ymd-His') . '.csv"');
        echo "\xEF\xBB\xBF" . $csv; // BOM so spreadsheet apps read the names as UTF-8
        exit;
    }
    $pmData = Admin::handle($pmAction, $pmIn, $pmActor, $pmMethod === 'POST');
    if ($pmMethod === 'POST' && $pmAction !== 'worker_run') Worker::kickAfterResponse();
    dashJson(['success' => true, 'data' => $pmData]);
} catch (ApiError $e) {
    dashJson(['success' => false, 'message' => $e->getMessage(), 'error' => $e->toArray()], $e->status);
} catch (Throwable $e) {
    error_log('Dashboard Promoters: ' . get_class($e) . ' ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    dashJson(['success' => false, 'message' => 'The server could not complete this action.'], 500);
}

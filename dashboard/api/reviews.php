<?php
/**
 * Reviews moderation (2026-10-21) — shared/reviews.php.
 *
 *   list     {status}                -> rows (with author username), counts
 *   history  {id}                    -> every author/moderation action on one review
 *   hide     {id, reason}            -> hidden, reason shown to the author; logged
 *   restore  {id, reason?}           -> published again; logged
 *
 * Moderators can hide or restore. Nobody here can change a review's stars or words.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/shared/reviews.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);
$action = (string) ($input['action'] ?? 'list');
$actor = (string) ($_SESSION['dashboard_user'] ?? $_SESSION['admin_username'] ?? getDashboardAuthRole());

try {
    $db = getDB();
    switch ($action) {
        case 'list':
            dashJson(['success' => true, 'data' => waizReviewsAdminList($db, (string) ($input['status'] ?? 'all'), 100, max(0, (int) ($input['offset'] ?? 0)))]);
        case 'history':
            dashJson(['success' => true, 'data' => waizReviewHistory($db, (int) ($input['id'] ?? 0))]);
        case 'hide':
        case 'restore':
            $res = waizReviewModerate($db, (int) ($input['id'] ?? 0), $action, (string) ($input['reason'] ?? ''), $actor);
            dashJson(['success' => (bool) $res['ok'], 'message' => (string) $res['msg']], $res['ok'] ? 200 : 422);
        // Points back for payout reviews (2026-11-04, shared/payout-reviews.php).
        case 'points_back': {
            require_once dirname(__DIR__, 2) . '/shared/payout-reviews.php';
            waizPayoutReviewEnsure($db);
            $out = [];
            foreach (waizPayoutReviewApps() as $app => $meta) {
                $q = $db->prepare('SELECT state, COUNT(*) c, COALESCE(SUM(points), 0) p FROM waiz_review_points_back WHERE app = ? GROUP BY state');
                $q->execute([$app]);
                $claims = ['pending' => ['c' => 0, 'p' => 0], 'credited' => ['c' => 0, 'p' => 0], 'failed' => ['c' => 0, 'p' => 0]];
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $claims[(string) $r['state']] = ['c' => (int) $r['c'], 'p' => (int) $r['p']];
                $inv = $db->prepare('SELECT delivery_bot, COUNT(*) AS n FROM waiz_review_invites WHERE app = ? GROUP BY delivery_bot');
                $inv->execute([$app]);
                $invited = ['app' => 0, 'company' => 0];
                foreach ($inv->fetchAll(PDO::FETCH_ASSOC) ?: [] as $route) {
                    $routeBot = (string) ($route['delivery_bot'] ?? '');
                    if (array_key_exists($routeBot, $invited)) $invited[$routeBot] = (int) $route['n'];
                }
                $out[] = ['app' => $app, 'name' => $meta['name'], 'claims' => $claims,
                          'invited_app' => $invited[$app], 'invited_company' => $invited['company'],
                          'ready' => count(waizPayoutReviewPastRecipients($db, $app, 2000))];
            }
            dashJson(['success' => true, 'data' => ['apps' => $out, 'pct' => WAIZ_REVIEW_POINTS_BACK_PCT]]);
        }
        case 'invites_send': {
            // Operator-triggered only: one private message per past payout recipient who has neither claimed nor been
            // invited, through the durable receipt outbox (the same delivery path and bot as payout receipts).
            require_once dirname(__DIR__, 2) . '/shared/payout-reviews.php';
            $app = waizPayoutReviewAppKey((string) ($input['app'] ?? ''));
            if ($app === '') dashJson(['success' => false, 'message' => 'Choose Learnify, Hearnify or Pald Earn.'], 422);
            $limit = max(1, min(100, (int) ($input['limit'] ?? 50)));
            $result = waizPayoutReviewQueueInvites($db, $app, $limit);
            if ($result['queued']) waizScheduleReceiptOutbox($db);
            $queued = (int) $result['queued']; $skipped = (int) $result['skipped'];
            dashJson(['success' => true, 'message' => $queued . ' invite' . ($queued === 1 ? '' : 's') . ' queued' . ($skipped ? ', ' . $skipped . ' skipped (no Telegram chat or no value)' : '') . '. They go out through the receipt queue within a few minutes.', 'data' => ['queued' => $queued, 'skipped' => $skipped]]);
        }        default:
            dashJson(['success' => false, 'message' => 'Unknown action.'], 422);
    }
} catch (Throwable $e) {
    error_log('dashboard reviews: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'Reviews could not be loaded. Check the database connection.'], 500);
}

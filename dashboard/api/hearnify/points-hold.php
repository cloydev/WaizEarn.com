<?php
declare(strict_types=1);
/**
 * Hearnify points hold (owner, 2026-11-27): preview | run | release. Main admin only, CSRF-checked.
 * Logic: services/HearnifyPointsHoldService.php — cut every balance of 200,000+ points in half; the half waits on hold
 * until the team releases it.
 */
require dirname(__DIR__, 2) . '/bootstrap.php';
require dirname(__DIR__, 2) . '/auth.php';
require_once dirname(__DIR__, 2) . '/services/HearnifyPointsHoldService.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);
if (!isMainAdmin()) dashJson(['success' => false, 'message' => 'Only the admin can hold or release points.'], 403);
if (!function_exists('hfHasDatabase') || !hfHasDatabase()) dashJson(['success' => false, 'message' => 'Hearnify database is not connected.'], 503);

$action = (string) ($input['action'] ?? 'preview');
$actor = 'admin:' . (string) ($_SESSION['admin_id'] ?? $_SESSION['dashboard_user_id'] ?? 'dashboard');
try {
    $db = getHearnifyDB();
    if ($action === 'preview') dashJson(['success' => true] + HearnifyPointsHoldService::preview($db));
    if ($action === 'run') {
        if (trim((string) ($input['confirm'] ?? '')) !== 'HOLD') dashJson(['success' => false, 'message' => 'Type HOLD to confirm.'], 422);
        $r = HearnifyPointsHoldService::run($db, $actor);
        if (function_exists('logDashboardActivity')) logDashboardActivity('hearnify_points_hold', 'hearnify_points_hold', (int) $r['batch'],
            'Held half of every Hearnify balance of 200,000+ points: ' . number_format($r['points_held']) . ' points from ' . number_format($r['listeners']) . ' listeners', $r);
        dashJson(['success' => $r['error'] === '', 'message' => $r['error']] + $r + ['preview' => HearnifyPointsHoldService::preview($db)]);
    }
    if ($action === 'amounts') {
        // Reward amounts (owner, 2026-11-30: "the default still admin can edit"): what the daily mission and one completed ad /
        // task release from points on hold, and the Hearn Coin of the five invite-ladder rungs.
        $mission = (int) ($input['hold_release_mission'] ?? 0); $ad = (int) ($input['hold_release_ad'] ?? 0);
        if ($mission < 1 || $mission > 100000 || $ad < 1 || $ad > 100000) dashJson(['success' => false, 'message' => 'Each release must be 1–100,000 points.'], 422);
        $coins = array_values(array_filter(array_map('trim', explode(',', (string) ($input['invite_ladder_coins'] ?? ''))), static fn($v) => $v !== ''));
        if (count($coins) !== 5 || array_filter($coins, static fn($v) => !preg_match('/^\d{1,7}$/', $v))) dashJson(['success' => false, 'message' => 'Enter five whole numbers for the invite ladder, e.g. 100, 250, 500, 1000, 3000.'], 422);
        $set = $db->prepare('INSERT INTO hf_reward_settings (setting_key, setting_value, value_type, updated_at) VALUES (?, ?, ?, NOW())
                             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), value_type = VALUES(value_type), updated_at = NOW()');
        $set->execute(['hold_release_mission', (string) $mission, 'int']);
        $set->execute(['hold_release_ad', (string) $ad, 'int']);
        $set->execute(['invite_ladder_coins', implode(',', array_map('intval', $coins)), 'string']);
        if (function_exists('logDashboardActivity')) logDashboardActivity('hearnify_reward_amounts', 'hf_reward_settings', null,
            'Hearnify reward amounts: mission release ' . $mission . ', ad release ' . $ad . ', invite ladder ' . implode('/', $coins));
        dashJson(['success' => true, 'message' => 'Saved. New releases and invite rungs pay these amounts.']);
    }
    if ($action === 'release') {
        if (trim((string) ($input['confirm'] ?? '')) !== 'RELEASE') dashJson(['success' => false, 'message' => 'Type RELEASE to confirm.'], 422);
        $r = HearnifyPointsHoldService::release($db, (int) ($input['batch'] ?? 0), $actor);
        if (function_exists('logDashboardActivity')) logDashboardActivity('hearnify_points_release', 'hearnify_points_hold', (int) $r['batch'],
            'Released ' . number_format($r['points_released']) . ' held Hearnify points to ' . number_format($r['listeners']) . ' listeners', $r);
        dashJson(['success' => true] + $r + ['preview' => HearnifyPointsHoldService::preview($db)]);
    }
    dashJson(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 409);
} catch (Throwable $e) {
    error_log('Hearnify points hold: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'The points hold failed safely. Nothing more was changed.'], 500);
}

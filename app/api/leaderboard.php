<?php
declare(strict_types=1);
/** GET -> the aggregated top earners, refreshed by the rail every 45s. */
require dirname(__DIR__) . '/bootstrap.php';

header("Content-Security-Policy: default-src 'self'; script-src 'self' https://telegram.org; img-src 'self' data: https:;");

try {
    whEnsureSchema();
    $rows = max(1, min(6, whSettingInt('rail_rows', 3)));
    $period = whRailPeriod();
    whJson([
        'earners' => whTopEarners($rows, $period),
        'label'   => whRailDefaultLabel($period),
        'week'    => waizEarnWeekLabel(),
        'period'  => $period,
    ]);
} catch (Throwable $e) {
    error_log('Hub leaderboard API: ' . $e->getMessage());
    whJson(['earners' => [], 'error' => 'The leaderboard could not be loaded.'], 500);
}

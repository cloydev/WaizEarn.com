<?php
declare(strict_types=1);
/**
 * Promoters background worker (rebuilt 2026-11-19). Optional cron entry (every minute):
 *
 *   * * * * *  /usr/bin/php /home/<user>/public_html/promoters/bin/worker.php >/dev/null 2>&1
 *
 * Without cron the app runs short passes after its own responses (Worker::kickAfterResponse). A pass is bounded and
 * holds a database lock, so overlapping runs never do the same work twice.
 *
 *   --seconds=N   run for N seconds (default 50)
 *   --all         run every task now, ignoring their intervals
 *   --once        a single short pass (tests)
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';

$seconds = 50.0;
$all = false;
foreach ($argv as $a) {
    if (preg_match('/^--seconds=(\d+)$/', $a, $m)) $seconds = (float) $m[1];
    if ($a === '--once') $seconds = 5.0;
    if ($a === '--all') $all = true;
}
try {
    echo json_encode(\Waiz\Promoters\App\Worker::tick($seconds, $all), JSON_UNESCAPED_SLASHES), PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Worker failed: ' . get_class($e) . ' ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

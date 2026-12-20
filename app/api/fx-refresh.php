<?php
declare(strict_types=1);
/**
 * Refresh the FX table. Callable from cron or from the dashboard.
 *
 * A failed fetch keeps the last good rows — the table is never blanked, because
 * an empty table would drop every visitor onto the hard-coded fallback.
 */
require dirname(__DIR__) . '/bootstrap.php';
require_once __DIR__ . '/../lib/fx.php';

$result = whRefreshFxRates();
whJson($result, $result['ok'] ? 200 : 502);

<?php
declare(strict_types=1);
/** Refresh the privacy-safe public cross-app balance snapshot. Run every 15 minutes. */
require dirname(__DIR__) . '/bootstrap.php';
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$report = whSyncLiveEarnings(10000);
echo json_encode($report, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;

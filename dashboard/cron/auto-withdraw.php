<?php
declare(strict_types=1);

// CLI-only exact scheduler. Configure Windows Task Scheduler or cron to run
// this once per minute; it cannot be invoked over HTTP.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/services/CompanyUserAdminService.php';

try {
    $result = CompanyUserAdminService::runDueSchedules(100);
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES) . PHP_EOL);
} catch (Throwable $e) {
    error_log('Auto withdrawal cron: ' . $e->getMessage());
    fwrite(STDERR, "Auto withdrawal worker failed safely.\n");
    exit(1);
}

<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('HEARNIFY_DASHBOARD_READ_ONLY', true);
require dirname(__DIR__) . '/bootstrap.php';
RankingService::settleDue();
echo "Hearnify closed rankings processed.\n";

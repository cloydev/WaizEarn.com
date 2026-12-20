<?php
declare(strict_types=1);
// Run every minute. Only closed periods settle; payout references are unique.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('WAIZ_SKIP_AUTO_SESSION', true);
require dirname(__DIR__) . '/functions.php';
wlrSettleDue();
echo "Learnify closed rankings processed.\n";

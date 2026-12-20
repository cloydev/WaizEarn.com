<?php
declare(strict_types=1);
/**
 * Daily FX refresh.
 *
 *   0 4 * * *  /usr/bin/php /home/USER/public_html/waiz/waizearn_hub/cron/refresh_fx.php
 *
 * CLI only: served over HTTP it would let anyone spend the upstream quota.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit('Not Found'); }

require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/lib/fx.php';

$result = whRefreshFxRates();
fwrite($result['ok'] ? STDOUT : STDERR, date('c') . '  ' . $result['message'] . PHP_EOL);
exit($result['ok'] ? 0 : 1);

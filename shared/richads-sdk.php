<?php
declare(strict_types=1);
/**
 * Refreshes the local RichAds SDK copy (shared/vendor/tg-ob.js) when it is
 * missing or older than 6 h — see richads-sdk-cache.php. Called in the
 * background by shared/waiz-richads.js after a page has loaded; a fresh copy
 * makes this a no-op, and a lock keeps it to one download at a time.
 */
require __DIR__ . '/richads-sdk-cache.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

ignore_user_abort(true);        // finish the download even if the WebView moves on
@set_time_limit(120);
echo json_encode(waizRichAdsSdkRefresh(false), JSON_UNESCAPED_SLASHES);

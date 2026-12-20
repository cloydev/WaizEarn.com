<?php
declare(strict_types=1);
/**
 * Waiz Earn Promoters — the member API (rebuilt 2026-11-19). Routes: ?r=<route> (or /promoters/api/<route> through
 * the module's rewrite). Code: promoters/src/Api.php.
 */
require dirname(__DIR__) . '/bootstrap.php';
\Waiz\Promoters\App\Api::run();

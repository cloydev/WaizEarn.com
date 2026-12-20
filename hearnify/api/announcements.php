<?php
/**
 * Hearnify in-app announcements — the Inbox feed.
 * Thin entry point; every action lives in api/_dispatch.php.
 */
declare(strict_types=1);
$hfApiAction = 'announcements';
require __DIR__ . '/_dispatch.php';

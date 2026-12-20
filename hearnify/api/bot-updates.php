<?php
/**
 * Hearnify Settings › Notifications (2026-11-26): @hearnify_bot's automatic updates on/off.
 * Thin entry point; the action lives in api/_dispatch.php.
 */
declare(strict_types=1);
$hfApiAction = 'bot-updates';
require __DIR__ . '/_dispatch.php';

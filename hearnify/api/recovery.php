<?php
/**
 * Hearnify Settings › About › Recover my old account, and the receipt-email sheet (2026-11-28).
 * Thin entry point; the action lives in api/_dispatch.php (services/AccountRecoveryService.php).
 */
declare(strict_types=1);
$hfApiAction = 'recovery';
require __DIR__ . '/_dispatch.php';

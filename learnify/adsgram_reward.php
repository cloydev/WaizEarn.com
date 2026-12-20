<?php
declare(strict_types=1);
require_once __DIR__ . '/functions.php';
require_once dirname(__DIR__) . '/shared/adsgram-rewards.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo json_encode(['ok' => false]);
    exit;
}
try {
    ensureMonetagAppSchema(getDB());
    $result = waizAdsgramRecordCallback(getDB(), $_GET);
    http_response_code($result['status']);
    unset($result['status']);
    echo json_encode($result);
} catch (Throwable $e) {
    error_log('Adsgram reward callback: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false]);
}

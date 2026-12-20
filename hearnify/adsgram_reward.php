<?php
declare(strict_types=1);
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
    require_once __DIR__ . '/bootstrap.php';
    require_once __DIR__ . '/services/AdGateService.php';
    AdGateService::ensureSchema(getHearnifyDB());
    $result = waizAdsgramRecordHearnifyCallback($_GET);
    http_response_code((int) $result['status']);
    unset($result['status']);
    echo json_encode($result);
} catch (Throwable $e) {
    error_log('Hearnify AdsGram reward callback: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false]);
}

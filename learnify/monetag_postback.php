<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once dirname(__DIR__) . '/shared/rewarded-providers.php';
if (waizMonetagPostbackRefused('learnify', $_GET)) {
    http_response_code(403); exit;
}

header('Content-Type: application/json; charset=utf-8');
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

function monetagJson(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $db = getDB();
    waizStoreProtectedMonetagEvent($db, 'learnify', $_GET);
    $db->exec("
        CREATE TABLE IF NOT EXISTS monetag_postbacks (
            id INT(11) NOT NULL AUTO_INCREMENT,
            ymid VARCHAR(120) NOT NULL,
            telegram_id BIGINT DEFAULT NULL,
            app_id BIGINT DEFAULT NULL,
            zone_id BIGINT DEFAULT NULL,
            sub_zone_id BIGINT DEFAULT NULL,
            event_type VARCHAR(30) DEFAULT NULL,
            reward_event_type VARCHAR(30) DEFAULT NULL,
            estimated_price DECIMAL(16,8) DEFAULT NULL,
            request_var VARCHAR(120) DEFAULT NULL,
            raw_query TEXT DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_monetag_postback_ymid_event (ymid, event_type, reward_event_type),
            KEY idx_monetag_postback_created (created_at),
            KEY idx_monetag_postback_telegram (telegram_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $ymid = trim((string) ($_GET['ymid'] ?? $_GET['YMID'] ?? ''));
    if ($ymid === '' || strlen($ymid) > 120) {
        monetagJson(['success' => false, 'message' => 'Missing ymid'], 400);
    }

    $telegramId = isset($_GET['telegram_id']) && is_numeric($_GET['telegram_id']) ? (int) $_GET['telegram_id'] : null;
    $appId = isset($_GET['app_id']) && is_numeric($_GET['app_id']) ? (int) $_GET['app_id'] : null;
    $zoneId = isset($_GET['zone_id']) && is_numeric($_GET['zone_id']) ? (int) $_GET['zone_id'] : null;
    $subZoneId = isset($_GET['sub_zone_id']) && is_numeric($_GET['sub_zone_id']) ? (int) $_GET['sub_zone_id'] : null;
    $eventType = substr(trim((string) ($_GET['event_type'] ?? $_GET['event'] ?? '')), 0, 30) ?: null;
    $rewardEventType = substr(trim((string) ($_GET['reward_event_type'] ?? $_GET['reward'] ?? '')), 0, 30) ?: null;
    $requestVar = substr(trim((string) ($_GET['request_var'] ?? $_GET['requestVar'] ?? '')), 0, 120) ?: null;
    $estimatedPrice = isset($_GET['estimated_price']) && is_numeric($_GET['estimated_price'])
        ? number_format((float) $_GET['estimated_price'], 8, '.', '')
        : null;
    $rawQuery = substr((string) ($_SERVER['QUERY_STRING'] ?? ''), 0, 4000);
    $rawQuery = (string) preg_replace('/(^|&)secret=[^&]*/i', '$1secret=REDACTED', $rawQuery);

    $stmt = $db->prepare("
        INSERT IGNORE INTO monetag_postbacks
            (ymid, telegram_id, app_id, zone_id, sub_zone_id, event_type, reward_event_type, estimated_price, request_var, raw_query, created_at)
        VALUES
            (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([
        $ymid,
        $telegramId,
        $appId,
        $zoneId,
        $subZoneId,
        $eventType,
        $rewardEventType,
        $estimatedPrice,
        $requestVar,
        $rawQuery,
    ]);

    monetagJson(['success' => true, 'duplicate' => $stmt->rowCount() === 0]);
} catch (Throwable $e) {
    error_log('Monetag postback error: ' . $e->getMessage());
    monetagJson(['success' => false, 'message' => 'Server error'], 500);
}

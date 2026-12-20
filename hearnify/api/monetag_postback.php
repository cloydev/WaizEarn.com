<?php
declare(strict_types=1);
/**
 * Monetag server-to-server postback for hearnify_bot.
 *
 * Configure this URL in the Monetag zone (Postback → "Your backend URL"):
 *   https://<host>/hearnify/api/monetag_postback.php?ymid={ymid}&telegram_id={telegram_id}
 *     &app_id={app_id}&zone_id={zone_id}&sub_zone_id={sub_zone_id}&event_type={event_type}
 *     &reward_event_type={reward_event_type}&estimated_price={estimated_price}&request_var={request_var}
 *
 * Stored events are idempotent. Failed storage returns 503 so Monetag retries.
 */
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/shared/rewarded-providers.php';
if (waizMonetagPostbackRefused('hearnify', $_GET)) {
    http_response_code(403); exit;
}
header('Content-Type: text/plain; charset=utf-8');
// A sponsor callback never needs a player session, and must not wait behind its lock.
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

$q = static fn(string $k): string => trim((string) ($_GET[$k] ?? $_POST[$k] ?? ''));
$ymid = mb_substr($q('ymid'), 0, 100);
$telegramId = preg_replace('/\D+/', '', $q('telegram_id')) ?: '0';
$eventType = mb_substr(strtolower($q('event_type')), 0, 20);
$rewardType = strtolower($q('reward_event_type'));
$rewardEvent = in_array($rewardType, ['valued', 'yes', '1', 'true'], true) ? 1 : 0;
$price = (float) $q('estimated_price');

try {
    if (hfHasDatabase()) {
        $db = getHearnifyDB();
        waizStoreProtectedMonetagEvent($db, 'hearnify', array_merge($_GET, $_POST));
        $db->exec("CREATE TABLE IF NOT EXISTS hf_ad_postbacks (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ymid VARCHAR(100) NOT NULL,
            telegram_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            app_id VARCHAR(40) NOT NULL DEFAULT '',
            zone_id VARCHAR(40) NOT NULL DEFAULT '',
            sub_zone_id VARCHAR(40) NOT NULL DEFAULT '',
            event_type VARCHAR(20) NOT NULL DEFAULT '',
            reward_event TINYINT(1) NOT NULL DEFAULT 0,
            estimated_price DECIMAL(12,5) NOT NULL DEFAULT 0,
            request_var VARCHAR(100) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_hfap_ymid_event (ymid, event_type),
            INDEX idx_hfap_tg (telegram_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->prepare('INSERT IGNORE INTO hf_ad_postbacks
            (ymid,telegram_id,app_id,zone_id,sub_zone_id,event_type,reward_event,estimated_price,request_var)
            VALUES (?,?,?,?,?,?,?,?,?)')
           ->execute([$ymid, (int) $telegramId, mb_substr($q('app_id'), 0, 40), mb_substr($q('zone_id'), 0, 40),
                      mb_substr($q('sub_zone_id'), 0, 40), $eventType, $rewardEvent, $price, mb_substr($q('request_var'), 0, 100)]);
        // Reconcile a valued impression to the exact server-issued claim. The
        // reward action still consumes the claim atomically; this stamp is the
        // durable S2S audit signal and never creates money on its own.
        if ($ymid !== '' && $rewardEvent === 1 && $eventType === 'impression') {
            $db->prepare("UPDATE hf_ad_claims SET provider_event_id = COALESCE(NULLIF(provider_event_id,''), ?)
                           WHERE token = ? AND provider = 'monetag'")
               ->execute([$ymid, $ymid]);
        }
    } else { http_response_code(503); echo 'retry'; exit; }
} catch (Throwable $e) {
    error_log('Monetag postback: ' . $e->getMessage());
    http_response_code(503); echo 'retry'; exit;
}
echo 'ok';

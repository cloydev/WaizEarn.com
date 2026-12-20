<?php
declare(strict_types=1);
/**
 * @waizearnpromoters_bot webhook (rebuilt 2026-11-19).
 *
 * Telegram echoes the secret we registered in X-Telegram-Bot-Api-Secret-Token; anything without it gets a plain 404.
 * Updates are deduplicated by update_id (pm_webhook_events) and handed to the shared bot engine (start card, commands,
 * replies, groups, subscribers). Always acknowledges quickly: a 500 would make Telegram redeliver the update in a loop.
 */
require dirname(__DIR__) . '/bootstrap.php';

use Waiz\Promoters\Lib\Config;

$secret = (string) Config::get('webhook_secret', '');
$sent = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || strlen($secret) < 24 || !hash_equals($secret, $sent)) {
    http_response_code(404);
    exit;
}
$raw = (string) file_get_contents('php://input', false, null, 0, 262144);
$update = json_decode($raw, true);
header('Content-Type: application/json');
if (is_array($update)) {
    try {
        \Waiz\Promoters\App\Schema::ensure();
        \Waiz\Promoters\App\Bot::handle($update);
        \Waiz\Promoters\App\Worker::kickAfterResponse();
    } catch (\Throwable $e) { error_log('Promoters bot webhook: ' . get_class($e) . ' ' . $e->getMessage()); }
}
echo '{"ok":true}';

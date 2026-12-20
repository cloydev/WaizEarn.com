<?php
declare(strict_types=1);

namespace Waiz\Promoters\Providers\Telegram;

use Waiz\Promoters\Lib\Config;
use Waiz\Promoters\Lib\HttpClient;

/** Bot API calls for @waizearnpromoters_bot only. The token never leaves this class. */
final class TelegramClient
{
    public static function call(string $method, array $payload = [], int $timeout = 8): array
    {
        $token = (string) Config::get('bot_token', '');
        if ($token === '') return ['ok' => false, 'status' => 0, 'error' => 'no_token', 'error_code' => 0, 'result' => null, 'description' => 'Bot token not configured'];
        $base = defined('WPR_TELEGRAM_API_BASE') ? rtrim((string) WPR_TELEGRAM_API_BASE, '/') : 'https://api.telegram.org';
        // Bot pictures (owner, 2026-11-30, shared/bot-art.php): a text message goes out as a picture card with the words as
        // its caption; whatever fails, the text below goes as before.
        if ($method === 'sendMessage') {
            require_once dirname(__DIR__, 3) . '/shared/bot-art.php';
            $art = \waizBotArtSendVia('promoters', $base . '/bot' . $token, $token, $payload, 20);
            if ($art !== null) {
                if ((int) ($payload['chat_id'] ?? 0) > 0) {
                    try { require_once dirname(__DIR__, 3) . '/shared/bot-dm-tools.php'; \waizDmLogApi('promoters', 'sendPhoto', $payload, $art['result'] ?? null); } catch (\Throwable $e) {}
                }
                return ['ok' => true, 'status' => 200, 'error' => '', 'result' => $art['result'] ?? null, 'description' => '', 'error_code' => 0];
            }
        }
        $res = HttpClient::json('POST', $base . '/bot' . $token . '/' . $method, [], $payload, ['timeout' => $timeout]);
        $j = is_array($res['json']) ? $res['json'] : [];
        // Bot pictures: the text that follows this media to the same chat is its own words (no second picture).
        if (!empty($j['ok']) && $method !== 'sendMessage') { require_once dirname(__DIR__, 3) . '/shared/bot-art.php'; \waizBotArtNoteSend($method, $payload); }
        // Chat cleanup (2026-11-29): a private message this bot sent or deleted is remembered / forgotten (shared/bot-dm-tools.php).
        if (!empty($j['ok']) && (int) ($payload['chat_id'] ?? 0) > 0) {
            try { require_once dirname(__DIR__, 3) . '/shared/bot-dm-tools.php'; \waizDmLogApi('promoters', $method, $payload, $j['result'] ?? null); } catch (\Throwable $e) {}
        }
        return ['ok' => !empty($j['ok']), 'status' => $res['status'], 'error' => $res['error'], 'result' => $j['result'] ?? null,
            'description' => (string) ($j['description'] ?? ''), 'error_code' => (int) ($j['error_code'] ?? 0)];
    }
}

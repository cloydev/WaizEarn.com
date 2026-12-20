<?php
declare(strict_types=1);

/**
 * Telegram webhook safety net (2026-10-20). The webhook entries (app/telegram_bot.php, learnify/telegram_bot.php)
 * call waizBotWebhookFatalGuard() before anything else; the dashboard only reads waizBotWebhookLastFatal().
 *
 * Exceptions in the handler were already acknowledged, but a FATAL error (time limit, memory, a file caught
 * half-uploaded during a whole-folder copy) still reached Telegram as HTTP 500. The dashboard then showed
 * "Wrong response from the webhook: 500 Internal Server Error" and Telegram redelivered the same update again
 * and again. Now a fatal is acknowledged like everything else, and what broke is kept per bot in
 * protected/bot-webhook-fatal.json, which the dashboard's webhook rows show with its time.
 */
if (!function_exists('waizBotWebhookFatalGuard')) {
    function waizBotWebhookFatalGuard(): void
    {
        static $on = false;
        if ($on) return;
        $on = true;
        register_shutdown_function(static function (): void {
            $err = error_get_last();
            if (!$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) return;
            $bot = preg_replace('/[^a-z0-9_-]/i', '', (string) ($_GET['bot'] ?? 'learnify')) ?: 'learnify';
            $place = basename((string) $err['file']) . ':' . (int) $err['line'];
            error_log('telegram_bot fatal (' . $bot . '): ' . $err['message'] . ' @' . $place);
            try {
                $file = dirname(__DIR__) . '/protected/bot-webhook-fatal.json';
                $all = is_file($file) ? json_decode((string) @file_get_contents($file), true) : [];
                $all = is_array($all) ? $all : [];
                $all[$bot] = ['at' => time(), 'message' => substr((string) $err['message'], 0, 300), 'place' => $place];
                @file_put_contents($file, json_encode($all, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX);
            } catch (Throwable) {}
            if (!headers_sent()) {
                // PHP has already set a "500" status LINE for the fatal; http_response_code() alone leaves it in place.
                header((string) ($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' 200 OK', true, 200);
                http_response_code(200);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo '{"ok":true}';
        });
    }

    /** The last fatal recorded for one bot's webhook: ['at' => unix time, 'message' => …, 'place' => file:line] or null. */
    function waizBotWebhookLastFatal(string $bot): ?array
    {
        $file = dirname(__DIR__) . '/protected/bot-webhook-fatal.json';
        $all = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        $row = is_array($all) ? ($all[$bot] ?? null) : null;
        return is_array($row) && !empty($row['at']) ? $row : null;
    }
}

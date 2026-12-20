<?php
declare(strict_types=1);

/**
 * Telegram webhook endpoint for @learnifyapp_bot.
 *
 * Telegram POSTs every /start here and the bot replies with the "Start Earning"
 * button (see bot_functions.php). Also exposes a tiny key-gated admin surface to
 * install/inspect/remove the webhook, so setup needs no shell access:
 *
 *   https://<host>/app/telegram_bot.php?action=setup&key=<WAIZ_TG_WEBHOOK_SECRET>
 *   https://<host>/app/telegram_bot.php?action=info&key=<WAIZ_TG_WEBHOOK_SECRET>
 *   https://<host>/app/telegram_bot.php?action=delete&key=<WAIZ_TG_WEBHOOK_SECRET>
 *
 * Auth: Telegram signs each POST with the secret we registered, echoed back in
 * X-Telegram-Bot-Api-Secret-Token. Anything without it gets a 404 — the endpoint
 * is unlisted to anyone who does not already hold the secret (same stealth-404
 * posture as dashboard.php).
 */

// A fatal error anywhere below is acknowledged too (shared/bot-webhook-guard.php) — Telegram never sees HTTP 500.
require_once dirname(__DIR__) . '/shared/bot-webhook-guard.php';
waizBotWebhookFatalGuard();
require_once __DIR__ . '/protected/config.local.php';
require_once dirname(__DIR__) . '/shared/waizearn-help-center.php';
waizHelpEarlyDispatch((string) ($_GET['bot'] ?? 'learnify'));
require_once __DIR__ . '/functions.php';
// functions.php only pulls the config in lazily (inside the initData/avatar
// helpers), so the bot token + webhook secret are NOT defined by the include
// above — load it explicitly before anything reads those constants.
require_once __DIR__ . '/protected/config.local.php';
require_once dirname(__DIR__) . '/telegram_scheduler_pulse.php';
require_once __DIR__ . '/bot_functions.php';

// Stealth 404 — identical body to a real missing page, so probes learn nothing.
function botDeny(): never {
    http_response_code(404);
    echo '<!DOCTYPE html><html><head><title>404 Not Found</title></head><body><h1>Not Found</h1></body></html>';
    exit;
}

function botJson(array $payload, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

if (!defined('WAIZ_TG_WEBHOOK_SECRET') || WAIZ_TG_WEBHOOK_SECRET === '') {
    error_log('telegram_bot.php: WAIZ_TG_WEBHOOK_SECRET is not configured');
    botDeny();
}

// Telegram keeps the query string that was supplied to setWebhook. It lets one
// secure endpoint serve each registered bot while keeping updates, audiences and
// group-moderation policies tied to the bot that actually received the update.
$webhookBot = (string) ($_GET['bot'] ?? waizBotDefaultSlug());
if (!isset(waizBotRegistry()[$webhookBot]) || waizBotToken($webhookBot) === '') botDeny();

// ---------------------------------------------------------------------------
//  Admin surface (GET ?action=... &key=<secret>)
// ---------------------------------------------------------------------------
$action = (string) ($_GET['action'] ?? '');
if ($action !== '') {
    $key = (string) ($_GET['key'] ?? '');
    // hash_equals: constant-time, so the secret can't be recovered by timing.
    if (!hash_equals(WAIZ_TG_WEBHOOK_SECRET, $key)) botDeny();

    $webhookUrl = waizBotWebhookUrl($webhookBot);
    if ($action === 'setup') {
        botJson(['ok' => true, 'webhook_url' => $webhookUrl,
                 'results' => waizBotInstallWebhook($webhookUrl, WAIZ_TG_WEBHOOK_SECRET, $webhookBot)]);
    }
    if ($action === 'info') {
        botJson(['ok' => true, 'bot' => waizBotApiFor($webhookBot, 'getMe'), 'webhook' => waizBotApiFor($webhookBot, 'getWebhookInfo')]);
    }
    if ($action === 'delete') {
        botJson(['ok' => waizBotApiFor($webhookBot, 'deleteWebhook', ['drop_pending_updates' => false]) !== null]);
    }
    botDeny();
}

// ---------------------------------------------------------------------------
//  Webhook (POST from Telegram)
// ---------------------------------------------------------------------------
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') botDeny();

$sentSecret = (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '');
if (!hash_equals(WAIZ_TG_WEBHOOK_SECRET, $sentSecret)) botDeny();

$update = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($update)) botJson(['ok' => true]); // malformed — ack so Telegram stops retrying

try {
    waizBotHandleUpdate($update, $webhookBot);
} catch (Throwable $e) {
    // Always ACK. A 500 makes Telegram redeliver the same update in a loop,
    // which would spam the user with duplicate welcomes.
    error_log('telegram_bot webhook error: ' . $e->getMessage());
}

botJson(['ok' => true]);

<?php
declare(strict_types=1);
/**
 * POST -> logs one app launch and returns the deep link.
 *
 * The link is rebuilt server-side from the verified Telegram ID rather than
 * trusted from the body, so a forged payload cannot make the hub hand out a
 * referral for someone else.
 */
require dirname(__DIR__) . '/bootstrap.php';

header("Content-Security-Policy: default-src 'self'; script-src 'self' https://telegram.org; img-src 'self' data: https:;");

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    whJson(['ok' => false, 'message' => 'POST required.'], 405);
}

$raw = file_get_contents('php://input') ?: '';
$body = json_decode($raw, true);
if (!is_array($body)) $body = $_POST;

$slug = trim((string) ($body['slug'] ?? ''));
if ($slug === '') whJson(['ok' => false, 'message' => 'Choose an app.'], 422);

if (!whRateLimit('launch_' . whClientIp(), WH_LAUNCH_RATE_LIMIT)) {
    whJson(['ok' => false, 'message' => 'Too many launches. Wait a moment.'], 429);
}

try {
    whEnsureSchema();
    $app = whRow('SELECT id, slug, bot_username, startapp, status, status_until FROM wh_apps WHERE slug = ? AND is_active = 1', [$slug]);
    if (!$app) whJson(['ok' => false, 'message' => 'That app is not available.'], 404);
    // A Coming soon card is shown, never opened (2026-12-19: the upcoming games are listed with is_active 1) — unless its
    // scheduled opening time has already passed (the hub flips that row to active on its next read).
    $opensAt = (int) ($app['status_until'] ?? 0);
    if (($app['status'] ?? '') === 'coming_soon' && !($opensAt > 0 && $opensAt <= time())) {
        whJson(['ok' => false, 'message' => 'That app is coming soon.'], 409);
    }

    $verified = whVerifyInitData((string) ($body['initData'] ?? ''));
    $telegramId = (int) ($verified['telegram_id'] ?? 0);
    $country = whDetectCountry((string) ($verified['language_code'] ?? ''));
    // Promoters agent link (the hub opened with startapp=wpa_<code>, 2026-11-19): recorded for the agent (first link wins).
    if ($telegramId > 0 && stripos((string) ($verified['start_param'] ?? ''), 'wpa_') !== false) {
        require_once dirname(__DIR__, 2) . '/shared/promoter-agents.php';
        waizAgentTouch('hub', $telegramId, (string) $verified['start_param'], (string) ($verified['user']['first_name'] ?? ''));
    }

    whDb()->prepare('INSERT INTO wh_launch_log(app_id, telegram_id, country) VALUES(?,?,?)')
          ->execute([(int) $app['id'], $telegramId > 0 ? $telegramId : null, $country]);

    whJson(['ok' => true, 'deeplink' => whDeepLink($app, $telegramId)]);
} catch (Throwable $e) {
    error_log('Hub launch API: ' . $e->getMessage());
    whJson(['ok' => false, 'message' => 'That launch could not be logged.'], 500);
}

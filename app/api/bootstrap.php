<?php
declare(strict_types=1);
/** GET -> the whole screen: apps, buttons, ticker, earners, currency, settings. */
require dirname(__DIR__) . '/bootstrap.php';

header("Content-Security-Policy: default-src 'self'; script-src 'self' https://telegram.org; img-src 'self' data: https:;");

$initData = (string) ($_GET['initData'] ?? $_POST['initData'] ?? '');
$verified = $initData !== '' ? whVerifyInitData($initData) : null;
$telegramId = (int) ($verified['telegram_id'] ?? 0);
$language = (string) ($verified['language_code'] ?? ($_GET['lang'] ?? ''));
// Promoters agent link (t.me/waizearn_bot?startapp=wpa_<code>, 2026-11-19): recorded for the agent (first link wins).
if ($telegramId > 0 && stripos((string) ($verified['start_param'] ?? ''), 'wpa_') !== false) {
    require_once dirname(__DIR__, 2) . '/shared/promoter-agents.php';
    waizAgentTouch('hub', $telegramId, (string) $verified['start_param'], (string) ($verified['user']['first_name'] ?? ''));
}

try {
    whJson(whHubPayload($telegramId, $language !== '' ? $language : null));
} catch (Throwable $e) {
    error_log('Hub bootstrap API: ' . $e->getMessage());
    whJson(['error' => 'The hub could not be loaded.'], 500);
}

<?php
declare(strict_types=1);
/**
 * POST initData -> records a Promoters agent invite the moment the hub opens with startapp=wpa_<code> (2026-11-27).
 *
 * Before, the hub recorded it only when an app card was tapped (api/launch.php), so a friend who looked around and left,
 * or left through any other button, was never counted. assets/js/agent-link.js calls this once per open, only when the
 * signed start parameter carries an agent code. The first link a person opens wins (Promoters Invites::touch), so a
 * repeat call changes nothing.
 */
require dirname(__DIR__) . '/bootstrap.php';

header("Content-Security-Policy: default-src 'none'");

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    whJson(['ok' => false, 'message' => 'POST required.'], 405);
}

$body = json_decode((string) (file_get_contents('php://input') ?: ''), true);
if (!is_array($body)) $body = $_POST;

$verified = whVerifyInitData((string) ($body['initData'] ?? ''));
$telegramId = (int) ($verified['telegram_id'] ?? 0);
$startParam = (string) ($verified['start_param'] ?? '');
$recorded = false;
if ($telegramId > 0 && stripos($startParam, 'wpa_') !== false) {
    require_once dirname(__DIR__, 2) . '/shared/promoter-agents.php';
    $recorded = waizAgentTouch('hub', $telegramId, $startParam, (string) ($verified['user']['first_name'] ?? ''));
}
whJson(['ok' => $telegramId > 0, 'recorded' => $recorded]);

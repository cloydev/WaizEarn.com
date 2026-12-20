<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/shared/activity-notices.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') whJson(['error' => 'POST required.'], 405);
$verified = whVerifyInitData((string) ($_POST['initData'] ?? ''));
$telegramId = (int) ($verified['telegram_id'] ?? 0);
if ($telegramId <= 0) whJson(['error' => 'Open Waiz Earn from Telegram.'], 401);
try {
    $member = whRow('SELECT id FROM users WHERE COALESCE(NULLIF(telegram_id,0),NULLIF(tg_user_id,0)) = ? ORDER BY id DESC LIMIT 1', [$telegramId]);
    $uid = (int) ($member['id'] ?? 0);
    whJson(waizNoticeFeed('waizearn', $telegramId, $uid > 0
        ? waizLearnifyNotices(whDb(), $uid, whCurrencyFor(whDetectCountry())) : []));
} catch (Throwable $e) {
    error_log('Hub activity notices: ' . $e->getMessage());
    whJson(['error' => 'Activity updates are temporarily unavailable.'], 503);
}

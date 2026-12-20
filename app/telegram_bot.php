<?php
/**
 * Telegram webhook address for every Waiz bot: /app/telegram_bot.php?bot=<slug>
 * (waizBotWebhookUrl). The handler lives in learnify/telegram_bot.php.
 *
 * 2026-10-08: the live server still had an old copy of the handler at this
 * address (Learnify used to be deployed at /app), and whole-folder uploads never
 * replaced it because this file did not exist in the project — so every bot
 * answered with frozen code. This file is the address; the handler is one file.
 */
declare(strict_types=1);
// First, so even a fatal error while loading the handler is acknowledged (never HTTP 500 to Telegram).
require_once dirname(__DIR__) . '/shared/bot-webhook-guard.php';
waizBotWebhookFatalGuard();
require dirname(__DIR__) . '/learnify/telegram_bot.php';

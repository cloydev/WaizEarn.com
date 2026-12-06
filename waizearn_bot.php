<?php
declare(strict_types=1);
// A company-only address avoids the legacy /app rewrite and missing bot parameters.
$_GET['bot'] = 'company';
require __DIR__ . '/learnify/telegram_bot.php';

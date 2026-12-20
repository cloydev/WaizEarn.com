<?php
/**
 * Bot subscribers — who pressed Start on WHICH bot. Shared by both runtimes.
 *
 * Found 2026-09-22 while testing the Commands manager:
 *  - The Telegram webhook runs on learnify/functions.php, which never defined
 *    these functions. Every /start and command called
 *    upsertTelegramBotSubscriber(), threw "undefined function", and the catch
 *    in waizBotHandleUpdate() swallowed it — so no bot-only subscriber
 *    (Hearnify, PaldEarn, Tracearn) was ever recorded for broadcasts.
 *  - The root copy named 11 columns but bound 10 values (the `bot` placeholder
 *    was missing), so it failed even where it was defined.
 *  - PRIMARY KEY(telegram_id) kept ONE row per person, so starting a second bot
 *    overwrote the first bot's subscription. Every reader already filters by
 *    bot; the key is now (telegram_id, bot).
 * Required by functions.php (dashboard) and learnify/bot_functions.php (webhook).
 */

if (!function_exists('ensureTelegramBotSubscribersSchema')) {
    function ensureTelegramBotSubscribersSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        $db = $db ?: getDB();
        $key = '2026_09_22_bot_subscribers_per_bot';
        try {
            $s = $db->prepare('SELECT 1 FROM waiz_code_migrations WHERE migration_key = ? LIMIT 1');
            $s->execute([$key]);
            if ($s->fetchColumn()) return;
        } catch (Throwable $e) {
            // first run on this database
        }
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_telegram_bot_subscribers (
            telegram_id  BIGINT NOT NULL,
            chat_id      BIGINT NOT NULL,
            username     VARCHAR(255) NOT NULL DEFAULT '',
            first_name   VARCHAR(255) NOT NULL DEFAULT '',
            last_name    VARCHAR(255) NOT NULL DEFAULT '',
            active       TINYINT(1) NOT NULL DEFAULT 1,
            bot_status   VARCHAR(32) NOT NULL DEFAULT 'member',
            bot          VARCHAR(32) NOT NULL DEFAULT 'learnify',
            started_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            blocked_at   DATETIME DEFAULT NULL,
            PRIMARY KEY (telegram_id, bot),
            KEY idx_tg_subscriber_active (active, last_seen_at),
            KEY idx_tg_subscriber_bot (bot, active)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        try {
            $col = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_telegram_bot_subscribers' AND COLUMN_NAME = 'bot'")->fetchColumn();
            // Rows that predate the multi-bot split all came from the app bot.
            if (!(int) $col) $db->exec("ALTER TABLE waiz_telegram_bot_subscribers ADD COLUMN bot VARCHAR(32) NOT NULL DEFAULT 'learnify' AFTER bot_status");
            $pk = $db->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_telegram_bot_subscribers' AND CONSTRAINT_NAME = 'PRIMARY'")->fetchColumn();
            if ((string) $pk !== 'telegram_id,bot') $db->exec('ALTER TABLE waiz_telegram_bot_subscribers DROP PRIMARY KEY, ADD PRIMARY KEY (telegram_id, bot)');
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_code_migrations (migration_key VARCHAR(120) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->prepare('INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES (?)')->execute([$key]);
        } catch (Throwable $e) {
            error_log('Bot subscribers schema: ' . $e->getMessage());
        }
    }
}

if (!function_exists('upsertTelegramBotSubscriber')) {
    function upsertTelegramBotSubscriber(array $from, array $chat, string $status = 'member', string $bot = 'learnify'): void
    {
        $telegramId = (int) ($from['id'] ?? $chat['id'] ?? 0);
        $chatId = (int) ($chat['id'] ?? $telegramId);
        if ($telegramId <= 0 || $chatId <= 0) return;
        $bot = preg_match('~^[a-z0-9_]{1,32}$~', $bot) ? $bot : 'learnify';
        $active = in_array($status, ['member', 'administrator', 'creator'], true) ? 1 : 0;
        $db = getDB();
        ensureTelegramBotSubscribersSchema($db);
        $db->prepare("INSERT INTO waiz_telegram_bot_subscribers
                (telegram_id, chat_id, username, first_name, last_name, active, bot_status, bot, started_at, last_seen_at, blocked_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), ?)
                ON DUPLICATE KEY UPDATE chat_id = VALUES(chat_id), username = VALUES(username), first_name = VALUES(first_name),
                    last_name = VALUES(last_name), active = VALUES(active), bot_status = VALUES(bot_status),
                    last_seen_at = NOW(), blocked_at = VALUES(blocked_at)")
           ->execute([
               $telegramId, $chatId,
               mb_substr((string) ($from['username'] ?? ''), 0, 255),
               mb_substr((string) ($from['first_name'] ?? ''), 0, 255),
               mb_substr((string) ($from['last_name'] ?? ''), 0, 255),
               $active, substr($status, 0, 32), $bot,
               $active ? null : date('Y-m-d H:i:s'),
           ]);
    }
}

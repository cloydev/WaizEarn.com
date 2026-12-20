<?php
declare(strict_types=1);
/**
 * Bot updates on/off, per member and app (owner, 2026-11-26: "each bot send auto update user if user allowed in settings
 * Notification but the default of that is on. update the user from our specific app").
 *
 * Every app's Settings has a Notifications switch for ITS own bot: Learnify → @learnifyapp_bot, Hearnify → @hearnify_bot,
 * Pald Earn → @paldearn_bot. It is ON by default — a member without a row gets updates. When it is off, that bot's
 * AUTOMATIC updates skip the member, both when they are queued and again when they are sent:
 *   - the scheduled updates (keys auto_ / autorun_ / rem_ / brainpass_full_ — shared/bot-autopilot.php, reminders),
 *   - the private copies of Pald Earn's channel updates (keys pald_… — PaldEarn\BotService::fanout),
 *   - Pald Earn's raffle reminders to entrants (raffle_live_dm, raffle_reminder_dm, raffle_replay_dm, raffle_update_*).
 * Receipts, winner notices, answers to the member's own commands and the dashboard's manual broadcasts always go out.
 * Group and channel posts are not personal and are not affected.
 */
require_once __DIR__ . '/app-dbs.php';

if (!function_exists('waizBotUpdatesSchema')) {

    /** The apps whose Settings carry the switch, and the bot each one controls. */
    function waizBotUpdatesApps(): array
    {
        return ['learnify' => 'learnify', 'hearnify' => 'hearnify', 'paldearn' => 'paldearn'];
    }

    function waizBotUpdatesSchema(PDO $db): void
    {
        static $done = [];
        $key = spl_object_id($db);
        if (isset($done[$key])) return;
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_update_prefs (
            bot VARCHAR(32) NOT NULL, telegram_id BIGINT NOT NULL, updates TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (bot, telegram_id), KEY idx_bot_updates_off (bot, updates)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $done[$key] = true;
    }

    function waizBotUpdatesPdo(?PDO $db = null): ?PDO
    {
        if ($db instanceof PDO) return $db;
        return function_exists('waizMainPdo') ? waizMainPdo() : null;
    }

    /** Does this member get the bot's automatic updates? Yes unless they switched them off (and yes when unreadable). */
    function waizBotUpdatesOn(string $bot, int $telegramId, ?PDO $db = null): bool
    {
        if ($telegramId <= 0) return true;
        try {
            $db = waizBotUpdatesPdo($db);
            if (!$db) return true;
            waizBotUpdatesSchema($db);
            $q = $db->prepare('SELECT updates FROM waiz_bot_update_prefs WHERE bot = ? AND telegram_id = ? LIMIT 1');
            $q->execute([$bot, $telegramId]);
            $v = $q->fetchColumn();
            return $v === false || (int) $v === 1;
        } catch (Throwable $e) {
            error_log('Bot updates switch read (' . $bot . '): ' . $e->getMessage());
            return true;
        }
    }

    /** Save the member's choice. Returns the state now stored. */
    function waizBotUpdatesSet(string $bot, int $telegramId, bool $on, ?PDO $db = null): bool
    {
        if ($telegramId <= 0 || !in_array($bot, waizBotUpdatesApps(), true)) throw new DomainException('Open the app from Telegram to change notifications.');
        $db = waizBotUpdatesPdo($db);
        if (!$db) throw new RuntimeException('Notifications could not be saved. Try again.');
        waizBotUpdatesSchema($db);
        $db->prepare('INSERT INTO waiz_bot_update_prefs (bot, telegram_id, updates, updated_at) VALUES (?, ?, ?, NOW())
                      ON DUPLICATE KEY UPDATE updates = VALUES(updates), updated_at = NOW()')->execute([$bot, $telegramId, $on ? 1 : 0]);
        return $on;
    }

    /** Every member who switched this bot's updates off: [telegram_id => true]. Empty when unreadable (updates go out). */
    function waizBotUpdatesOff(PDO $db, string $bot): array
    {
        try {
            waizBotUpdatesSchema($db);
            $q = $db->prepare('SELECT telegram_id FROM waiz_bot_update_prefs WHERE bot = ? AND updates = 0');
            $q->execute([$bot]);
            return array_fill_keys(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []), true);
        } catch (Throwable $e) {
            error_log('Bot updates switch list (' . $bot . '): ' . $e->getMessage());
            return [];
        }
    }

    /** A queue key that is an automatic update the switch controls (not a receipt, a reply or a manual broadcast). */
    function waizBotUpdatesKey(string $eventKey): bool
    {
        return (bool) preg_match('/^(auto_|autorun_|rem_|brainpass_full_|pald_)/', $eventKey);
    }
}

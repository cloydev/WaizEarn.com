<?php
declare(strict_types=1);
/**
 * Only /tutorial (owner, 2026-11-25): "remove all commands like help … it only /tutorial for each bot … off all the
 * existing on commands from /help including /help."
 *
 * Once, every bot's command cards and every group's commands are switched OFF (a snapshot of what was on is kept in
 * waiz_bot_command_snapshots, so it can be restored), and each bot and group gets /tutorial:
 *   @waizearn_bot (and bots without their own tutorials)  → "Choose App Tutorial" (t.me/waizearn_bot?startapp=tutorials)
 *   @learnifyapp_bot / @paldearn_bot / @hearnify_bot      → "<App> Tutorial Page" + "Choose App Tutorial"
 *   groups                                                → "Which app?" with PaldEarn · Hearnify · Learnify + chooser
 * From then on the command menus show exactly the commands that are switched on — no built-in /start, /help, /rules,
 * /id or Pald Earn's /raffle /balance /rank are added on top (waizCommandsTutorialOnly). Anything an admin switches on
 * again in Announcements › Bots or Group Tools works and shows again.
 */

const WAIZ_TUTORIAL_ONLY_MARKER = 'bots_tutorial_only_v1';

/** True once the switch above has run (checked once per request; the switch itself sets it for the rest of its request). */
function waizCommandsTutorialOnly(?bool $set = null): bool
{
    static $on = null;
    if ($set !== null) return $on = $set;
    if ($on !== null) return $on;
    try {
        $q = getDB()->prepare('SELECT 1 FROM waiz_code_migrations WHERE migration_key = ?');
        $q->execute([WAIZ_TUTORIAL_ONLY_MARKER]);
        $on = (bool) $q->fetchColumn();
    } catch (Throwable $e) { $on = false; }
    return $on;
}

/** The buttons every "how to earn" answer and the group /tutorial use: one row of apps, then the chooser. */
function waizTutorialAppButtons(): array
{
    return [['type' => 'tutorial', 'text' => 'PaldEarn', 'url' => '', 'target_app' => 'paldearn'],
            ['type' => 'tutorial', 'text' => 'Hearnify', 'url' => '', 'target_app' => 'hearnify'],
            ['type' => 'tutorial', 'text' => 'Learnify', 'url' => '', 'target_app' => 'learnify'],
            ['type' => 'tutorial', 'text' => '📚 Choose App Tutorial', 'url' => '', 'target_app' => 'company']];
}

/**
 * "How to Earn" trigger phrases (group and private automatic replies). Owner's examples, 2026-11-25: "paano kumita?",
 * "how to earn?", "how to join raffle", "paano mag join sa raffle", "paano mag umpisa", "paano kumita dito". A phrase
 * also matches inside a longer message ("paano kumita dito?"). Joining phrases are raffle-only, so "how to join the
 * channel" still gets the Joining answer. At most 40 (the editors' limit).
 */
function waizHowToEarnPhrases(): array
{
    return ['how to earn', 'how can i earn', 'how do i earn', 'how to make money', 'how to start', 'how do i start', 'how can i start',
            'how to get started', 'how to begin', 'where to start', 'how to join raffle', 'how to join the raffle', 'how do i join the raffle',
            'how can i join the raffle', 'how to play',
            'paano kumita', 'pano kumita', 'paano po kumita', 'pano po kumita', 'paano ba kumita', 'paano mag earn', 'pano mag earn',
            'paano kikita', 'pano kikita', 'paano mag umpisa', 'pano mag umpisa', 'paano po mag umpisa', 'paano magumpisa', 'paano magsimula',
            'pano magsimula', 'saan magsisimula', 'paano mag start', 'pano mag start', 'paano mag join sa raffle', 'pano mag join sa raffle',
            'paano sumali sa raffle', 'pano sumali sa raffle', 'paano maglaro', 'paano mag laro', 'paano gamitin'];
}

/**
 * v1 → v2 for a saved "How to Earn" reply (2026-11-25): the first version's 12 phrases become the phrases above, and its
 * three app buttons gain "📚 Choose App Tutorial". A part an admin already changed is kept. Null when nothing changes.
 */
function waizHowToEarnUpgrade(array $keywords, array $buttons): ?array
{
    $v1 = ['how to earn', 'how can i earn', 'how do i earn', 'how to earn money', 'how to make money', 'how to start earning',
           'paano kumita', 'pano kumita', 'paano mag earn', 'pano mag earn', 'paano kikita', 'pano kikita'];
    $words = array_values(array_filter(array_map(static fn($w): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $w))), $keywords), 'strlen'));
    $kinds = array_map(static fn($b): string => (is_array($b) ? ($b['type'] ?? '') . ':' . ($b['target_app'] ?? '') : ''), array_values($buttons));
    $changed = false;
    if ($words === $v1) { $keywords = waizHowToEarnPhrases(); $changed = true; }
    if ($kinds === ['tutorial:paldearn', 'tutorial:hearnify', 'tutorial:learnify']) { $buttons = array_values($buttons); $buttons[] = waizTutorialAppButtons()[3]; $changed = true; }
    return $changed ? ['keywords' => $keywords, 'buttons' => $buttons] : null;
}

/** /tutorial for one bot (command card). */
function waizTutorialCommandCard(string $bot): array
{
    $apps = ['learnify' => ['Learnify', 'How to Earn, the Weekly Task, Waiz Cash and rankings'],
             'paldearn' => ['Pald Earn', 'How to Earn, the Pald Raffle, daily goals and rankings'],
             'hearnify' => ['Hearnify', 'How to Earn, the daily mission, the Weekly Task and rankings']];
    $chooser = ['type' => 'tutorial', 'text' => '📚 Choose App Tutorial', 'url' => '', 'target_app' => 'company'];
    if (isset($apps[$bot])) {
        [$name, $what] = $apps[$bot];
        return ['title' => '📚 ' . $name . ' Tutorials', 'body' => "Short videos: {$what}.\n\nTap below — the app opens and shows you where the tutorials are.",
                'buttons' => [['type' => 'tutorial', 'text' => '🎬 ' . $name . ' Tutorial Page', 'url' => '', 'target_app' => $bot], $chooser]];
    }
    return ['title' => '📚 Tutorials', 'body' => "Learn how to earn in our apps — Learnify, Pald Earn and Hearnify.\n\nTap below and choose an app.", 'buttons' => [$chooser]];
}

/** A bot added after the switch (SlumberLoot, 2026-11-27) gets the same /tutorial card as the others — once; a card that
 *  already exists (edited or switched off by an admin) is never touched. Runs from the scheduler's pass below. */
function waizTutorialSeedNewBots(): void
{
    static $done = false;
    if ($done || !function_exists('waizBotRegistry')) return;
    $done = true;
    try {
        $db = getDB();
        $have = array_flip($db->query("SELECT DISTINCT bot FROM waiz_bot_command_cards WHERE command_name = 'tutorial'")->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $ins = $db->prepare("INSERT IGNORE INTO waiz_bot_command_cards (bot, command_name, command_description, title, body, buttons_json, button_columns, sort_order, is_enabled)
                             VALUES (?, 'tutorial', 'Tutorials: how to earn', ?, ?, ?, 1, 0, 1)");
        foreach (array_keys(waizBotRegistry()) as $bot) {
            if (isset($have[$bot])) continue;
            $c = waizTutorialCommandCard((string) $bot);
            $ins->execute([(string) $bot, $c['title'], $c['body'], json_encode($c['buttons'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
    } catch (Throwable $e) { error_log('Tutorial card for new bots: ' . $e->getMessage()); }
}

/** The one-time switch. Returns what it did; safe to call on every scheduler pass (it runs once). */
function waizBotsTutorialOnlyMigrate(bool $publish = true): array
{
    if (waizCommandsTutorialOnly()) { waizTutorialSeedNewBots(); return ['skipped' => 'done']; }
    $db = getDB();
    require_once dirname(__DIR__) . '/dashboard/services/StartCardService.php';
    require_once __DIR__ . '/bot-group-commands.php';
    StartCardService::ensureSchema();
    waizGroupCommandsSchema($db);
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_command_snapshots (id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, label VARCHAR(80) NOT NULL,
        data_json MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Only one process makes the switch.
    if ((int) $db->query("SELECT GET_LOCK('waiz_tutorial_only', 0)")->fetchColumn() !== 1) return ['skipped' => 'busy'];
    try {
        // Another process may have made the switch since this request first looked.
        $done = $db->prepare('SELECT 1 FROM waiz_code_migrations WHERE migration_key = ?');
        $done->execute([WAIZ_TUTORIAL_ONLY_MARKER]);
        if ($done->fetchColumn()) {
            $db->query("SELECT RELEASE_LOCK('waiz_tutorial_only')");
            waizCommandsTutorialOnly(true);
            return ['skipped' => 'done'];
        }
        $mark = $db->prepare('INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES (?)');
        $snapshot = ['cards' => $db->query('SELECT bot, command_name, is_enabled FROM waiz_bot_command_cards')->fetchAll(PDO::FETCH_ASSOC),
                     'groups' => $db->query('SELECT bot, chat_id, command, enabled FROM waiz_bot_group_commands')->fetchAll(PDO::FETCH_ASSOC)];
        $db->beginTransaction();
        $db->prepare('INSERT INTO waiz_bot_command_snapshots (label, data_json) VALUES (?, ?)')
           ->execute(['Before only /tutorial (2026-11-25)', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $db->exec("UPDATE waiz_bot_command_cards SET is_enabled = 0 WHERE command_name <> 'tutorial'");
        $bots = function_exists('waizBotRegistry') ? array_keys(waizBotRegistry()) : ['company', 'learnify', 'paldearn', 'hearnify', 'promoters', 'tracearn'];
        // A /tutorial an admin already wrote keeps its words; it is only switched on.
        $up = $db->prepare("INSERT INTO waiz_bot_command_cards (bot, command_name, command_description, title, body, buttons_json, button_columns, sort_order, is_enabled)
                            VALUES (?, 'tutorial', 'Tutorials: how to earn', ?, ?, ?, 1, 0, 1)
                            ON DUPLICATE KEY UPDATE is_enabled = 1");
        foreach ($bots as $bot) {
            $c = waizTutorialCommandCard((string) $bot);
            $up->execute([(string) $bot, $c['title'], $c['body'], json_encode($c['buttons'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
        // Groups: every saved command off, /tutorial on — also in connected groups that had no saved commands yet.
        $db->exec("UPDATE waiz_bot_group_commands SET enabled = 0 WHERE command <> 'tutorial'");
        $chats = [];
        foreach ($db->query("SELECT DISTINCT bot, chat_id FROM waiz_bot_group_commands")->fetchAll(PDO::FETCH_ASSOC) as $c) $chats[$c['bot'] . ':' . $c['chat_id']] = $c;
        foreach ($db->query("SELECT bot, chat_id FROM waiz_bot_broadcast_chats WHERE chat_type IN ('group', 'supergroup')")->fetchAll(PDO::FETCH_ASSOC) as $c) $chats[$c['bot'] . ':' . $c['chat_id']] = $c;
        $g = $db->prepare("INSERT INTO waiz_bot_group_commands (bot, chat_id, command, description, reply_text, enabled, sort_order, title, media_path, media_type, media_json, forward_link, buttons_json, button_columns)
                           VALUES (?, ?, 'tutorial', 'Tutorials: how to earn', ?, 1, 0, ?, '', 'none', '[]', '', ?, 1)
                           ON DUPLICATE KEY UPDATE enabled = 1");
        foreach ($chats as $c) {
            $card = waizTutorialCommandCard((string) $c['bot']);
            $g->execute([(string) $c['bot'], (int) $c['chat_id'], $card['body'], $card['title'], json_encode($card['buttons'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
        $mark->execute([WAIZ_TUTORIAL_ONLY_MARKER]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $db->query("SELECT RELEASE_LOCK('waiz_tutorial_only')");
        throw $e;
    }
    $db->query("SELECT RELEASE_LOCK('waiz_tutorial_only')");
    waizCommandsTutorialOnly(true);   // the menus below are built for the new state
    $out = ['bots' => [], 'groups' => []];
    if (!$publish) return $out;
    // Telegram's menus now list only /tutorial (bots: everyone; groups: that chat).
    foreach ($bots as $bot) {
        try { $out['bots'][$bot] = !empty(StartCardService::publish((string) $bot)['published']); } catch (Throwable $e) { $out['bots'][$bot] = false; }
    }
    // Groups the bot is still in; a group's own on/off switch for commands is kept.
    $state = $db->prepare("SELECT commands_enabled FROM waiz_bot_broadcast_chats WHERE chat_id = ? AND bot = ? AND active = 1 AND chat_type IN ('group', 'supergroup')");
    foreach ($chats as $key => $c) {
        try {
            $state->execute([(int) $c['chat_id'], (string) $c['bot']]);
            $on = $state->fetchColumn();
            if ($on === false) continue;
            $out['groups'][$key] = !empty(waizGroupPublishCommands((int) $c['chat_id'], (string) $c['bot'], (int) $on === 1)['ok']);
        } catch (Throwable $e) { $out['groups'][$key] = false; }
    }
    return $out;
}

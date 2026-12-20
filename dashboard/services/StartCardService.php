<?php
declare(strict_types=1);

/**
 * Bot replies: the /start welcome card and every dashboard-created command.
 *
 * Two stores, one owner each:
 *   waiz_bot_start_cards    one row per bot — the /start reply
 *   waiz_bot_command_cards  one row per bot + command — every other reply
 *   waiz_bot_menu_state     per bot — menu-button mode and the last Telegram sync
 *
 * SAVING NEVER WAITS FOR TELEGRAM (2026-09-22). A save writes the row and
 * answers in milliseconds; publishing the command menu is a separate call
 * (publish()) the dashboard makes right after, with its own status chip and a
 * Retry. Before this, every save blocked on three Telegram calls (8 s timeout
 * each) and the live panel sat on "Saving…" until the browser gave up.
 *
 * NOTHING IS EVER DELETED BY TEXT MATCH. ensureSchema() used to run
 * `DELETE … WHERE title/body LIKE '%Learnify Bot Commands%'` on EVERY request,
 * so a help/commands card the operator saved was erased by the very next list
 * reload — "I input everything and it doesn't save".
 */
final class StartCardService
{
    /** Bump when the schema below changes; the fast path is one indexed lookup. */
    private const SCHEMA_KEY = '2026_11_15_bot_cards_v4';
    /** Up to five images / videos per reply (one Telegram album) — 2026-11-15, owner: "Media 0/1 should be Media 0/5". */
    public const MEDIA_MAX = 5;
    private const MENU_MODES = ['commands', 'keep', 'app'];
    private const MEDIA_DIR  = 'uploads/start-cards/';

    // ------------------------------------------------------------------ schema

    public static function ensureSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        $conn = $db ?: getDB();
        try {
            $s = $conn->prepare('SELECT 1 FROM waiz_code_migrations WHERE migration_key = ? LIMIT 1');
            $s->execute([self::SCHEMA_KEY]);
            if ($s->fetchColumn()) return;
        } catch (Throwable $e) {
            // The migrations table does not exist yet: first run on this database.
        }
        self::migrate($conn);
    }

    private static function migrate(PDO $conn): void
    {
        $step = static function (string $label, callable $fn): void {
            try { $fn(); } catch (Throwable $e) { error_log('Bot cards schema (' . $label . '): ' . $e->getMessage()); }
        };
        $hasColumn = static function (string $table, string $column) use ($conn): bool {
            $s = $conn->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $s->execute([$table, $column]);
            return (int) $s->fetchColumn() > 0;
        };

        $step('start cards', static function () use ($conn, $hasColumn): void {
            $conn->exec("CREATE TABLE IF NOT EXISTS waiz_bot_start_cards (
                bot            VARCHAR(32) NOT NULL PRIMARY KEY,
                title          VARCHAR(160) NOT NULL DEFAULT '',
                body           TEXT NULL,
                image_path     VARCHAR(255) NULL,
                media_type     VARCHAR(12) NOT NULL DEFAULT 'image',
                buttons_json   TEXT NULL,
                button_columns TINYINT UNSIGNED NOT NULL DEFAULT 1,
                is_enabled     TINYINT(1) NOT NULL DEFAULT 1,
                updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if (!$hasColumn('waiz_bot_start_cards', 'media_type')) $conn->exec("ALTER TABLE waiz_bot_start_cards ADD media_type VARCHAR(12) NOT NULL DEFAULT 'image' AFTER image_path");
            if (!$hasColumn('waiz_bot_start_cards', 'button_columns')) $conn->exec("ALTER TABLE waiz_bot_start_cards ADD button_columns TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER buttons_json");
        });

        $step('command cards', static function () use ($conn, $hasColumn): void {
            $conn->exec("CREATE TABLE IF NOT EXISTS waiz_bot_command_cards (
                bot                 VARCHAR(32) NOT NULL,
                command_name        VARCHAR(32) NOT NULL,
                command_description VARCHAR(256) NOT NULL DEFAULT '',
                title               VARCHAR(160) NOT NULL DEFAULT '',
                body                TEXT NULL,
                media_path          VARCHAR(255) NULL,
                media_type          ENUM('none','image','video') NOT NULL DEFAULT 'none',
                buttons_json        TEXT NULL,
                button_columns      TINYINT UNSIGNED NOT NULL DEFAULT 1,
                sort_order          SMALLINT NOT NULL DEFAULT 0,
                is_enabled          TINYINT(1) NOT NULL DEFAULT 1,
                updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (bot, command_name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if (!$hasColumn('waiz_bot_command_cards', 'command_description')) $conn->exec("ALTER TABLE waiz_bot_command_cards ADD command_description VARCHAR(256) NOT NULL DEFAULT '' AFTER command_name");
            if (!$hasColumn('waiz_bot_command_cards', 'button_columns')) $conn->exec("ALTER TABLE waiz_bot_command_cards ADD button_columns TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER buttons_json");
            if (!$hasColumn('waiz_bot_command_cards', 'sort_order')) $conn->exec("ALTER TABLE waiz_bot_command_cards ADD sort_order SMALLINT NOT NULL DEFAULT 0 AFTER button_columns");
            // An old build created title without a default; strict mode then refused
            // any insert path that omitted it.
            $conn->exec("ALTER TABLE waiz_bot_command_cards MODIFY title VARCHAR(160) NOT NULL DEFAULT ''");
        });

        // 2026-11-15: up to five images / videos per reply (media_json; the single columns keep the first for older
        // readers) and a channel post the reply forwards first (forward_link, e.g. https://t.me/waizearn/123).
        $step('media lists', static function () use ($conn, $hasColumn): void {
            foreach (['waiz_bot_start_cards' => 'media_type', 'waiz_bot_command_cards' => 'media_type'] as $table => $after) {
                if (!$hasColumn($table, 'media_json')) $conn->exec("ALTER TABLE `$table` ADD media_json TEXT NULL AFTER `$after`");
                if (!$hasColumn($table, 'forward_link')) $conn->exec("ALTER TABLE `$table` ADD forward_link VARCHAR(300) NOT NULL DEFAULT '' AFTER media_json");
            }
        });

        $step('menu state', static function () use ($conn): void {
            $conn->exec("CREATE TABLE IF NOT EXISTS waiz_bot_menu_state (
                bot          VARCHAR(32) NOT NULL PRIMARY KEY,
                menu_mode    VARCHAR(12) NOT NULL DEFAULT 'commands',
                app_text     VARCHAR(64) NOT NULL DEFAULT '',
                app_url      VARCHAR(255) NOT NULL DEFAULT '',
                synced_hash  CHAR(40) NULL,
                synced_at    DATETIME NULL,
                sync_ok      TINYINT(1) NULL,
                sync_message VARCHAR(255) NOT NULL DEFAULT '',
                updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        });

        // Emoji in a title ("🔥 PLAY NOW 🔥") needs 4-byte UTF-8. A table that was
        // created before utf8mb4 refused those saves with "Incorrect string value".
        $step('utf8mb4', static function () use ($conn): void {
            $s = $conn->query("SELECT TABLE_NAME, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
                               AND TABLE_NAME IN ('waiz_bot_start_cards','waiz_bot_command_cards','waiz_bot_menu_state')");
            foreach ($s ? $s->fetchAll(PDO::FETCH_ASSOC) : [] as $t) {
                if (!str_starts_with((string) $t['TABLE_COLLATION'], 'utf8mb4')) {
                    $conn->exec('ALTER TABLE `' . $t['TABLE_NAME'] . '` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                }
            }
        });

        // A /start row that an old build stored among the commands is MOVED to
        // the welcome store (never discarded), then removed from the commands.
        $step('start row', static function () use ($conn): void {
            $conn->exec("INSERT IGNORE INTO waiz_bot_start_cards (bot,title,body,image_path,media_type,buttons_json,button_columns,is_enabled)
                         SELECT bot,title,body,media_path,IF(media_type='video','video','image'),buttons_json,button_columns,is_enabled
                         FROM waiz_bot_command_cards WHERE command_name='start'");
            $conn->exec("DELETE FROM waiz_bot_command_cards WHERE command_name='start'");
        });

        try {
            $conn->exec("CREATE TABLE IF NOT EXISTS waiz_code_migrations (migration_key VARCHAR(120) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            // Mark done only when the three tables really answer.
            $conn->query('SELECT 1 FROM waiz_bot_start_cards LIMIT 0');
            $conn->query('SELECT 1 FROM waiz_bot_command_cards LIMIT 0');
            $conn->query('SELECT 1 FROM waiz_bot_menu_state LIMIT 0');
            $conn->prepare('INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES (?)')->execute([self::SCHEMA_KEY]);
        } catch (Throwable $e) {
            error_log('Bot cards schema (mark): ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ reads

    private static function requireBot(string $bot): string
    {
        $bot = trim($bot);
        if ($bot === '' || !function_exists('waizBotRegistry') || !isset(waizBotRegistry()[$bot])) {
            throw new DomainException('Choose a configured bot.');
        }
        return $bot;
    }

    private static function normalizeCommand(mixed $value): string
    {
        return strtolower(ltrim(trim((string) $value), '/'));
    }

    private static function decodeRow(array $row): array
    {
        $buttons = json_decode((string) ($row['buttons_json'] ?? '[]'), true);
        $row['buttons'] = is_array($buttons) ? $buttons : [];
        $row['media'] = self::mediaList($row);
        $row['forward_link'] = (string) ($row['forward_link'] ?? '');
        return $row;
    }

    /**
     * A card's images / videos as [{path, type}] (at most five): the saved list, or — for a card saved before lists
     * existed — its single image_path (/start) or media_path (commands).
     */
    public static function mediaList(array $row): array
    {
        $decoded = json_decode((string) ($row['media_json'] ?? ''), true);
        if (!is_array($decoded)) {
            $path = trim((string) ($row['image_path'] ?? $row['media_path'] ?? ''));
            $type = (string) ($row['media_type'] ?? 'none');
            $decoded = $path !== '' ? [['path' => $path, 'type' => $type === 'video' ? 'video' : 'image']] : [];
        }
        $out = [];
        foreach ($decoded as $m) {
            if (!is_array($m)) continue;
            $path = trim((string) ($m['path'] ?? ''));
            if ($path === '') continue;
            $out[] = ['path' => $path, 'type' => ($m['type'] ?? '') === 'video' ? 'video' : 'image'];
            if (count($out) >= self::MEDIA_MAX) break;
        }
        return $out;
    }

    /**
     * The editor's media list, checked: our own uploads (or an https:// address), at most five. An older client that
     * sends only the single $legacyKey field still works.
     */
    private static function cleanMediaList(array $input, string $legacyKey): array
    {
        $given = $input['media'] ?? null;
        if (is_string($given)) $given = json_decode($given, true);
        if (!is_array($given)) {
            $path = (string) ($input[$legacyKey] ?? ($input['media_path'] ?? ''));
            $given = trim($path) !== '' ? [['path' => $path, 'type' => (string) ($input['media_type'] ?? 'image')]] : [];
        }
        if (count($given) > self::MEDIA_MAX) throw new DomainException('Add at most ' . self::MEDIA_MAX . ' images or videos.');
        $out = [];
        foreach ($given as $m) {
            if (!is_array($m)) continue;
            $path = self::cleanMediaPath((string) ($m['path'] ?? ''));
            if ($path === '' || in_array($path, array_column($out, 'path'), true)) continue;
            $out[] = ['path' => $path, 'type' => self::mediaKind($path, (string) ($m['type'] ?? 'image'))];
        }
        return $out;
    }

    /** A channel post link the reply forwards first ('' = none). */
    private static function cleanForward(mixed $link): string
    {
        require_once dirname(__DIR__, 2) . '/shared/bot-cards.php';
        return waizCardCleanForward($link);
    }

    /** One bot's commands in Telegram-menu order (never /start). */
    public static function commands(string $bot): array
    {
        self::ensureSchema();
        $s = getDB()->prepare('SELECT * FROM waiz_bot_command_cards WHERE bot = ? ORDER BY sort_order, command_name');
        $s->execute([$bot]);
        return array_map([self::class, 'decodeRow'], $s->fetchAll(PDO::FETCH_ASSOC) ?: []);
    }

    /** One bot's /start card, or null when it has never been saved. */
    public static function get(string $bot): ?array
    {
        $bot = trim($bot);
        if ($bot === '') return null;
        try {
            self::ensureSchema();
            $st = getDB()->prepare('SELECT * FROM waiz_bot_start_cards WHERE bot = ?');
            $st->execute([$bot]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            return $row ? self::decodeRow($row) : null;
        } catch (Throwable $e) {
            error_log('Start card get: ' . $e->getMessage());
            return null;
        }
    }

    private static function menuStateRow(string $bot): array
    {
        $s = getDB()->prepare('SELECT * FROM waiz_bot_menu_state WHERE bot = ?');
        $s->execute([$bot]);
        return $s->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Every bot with its /start card, its commands and its menu state — three
     * queries for the whole panel, whatever the number of bots.
     */
    public static function overview(): array
    {
        self::ensureSchema();
        require_once dirname(__DIR__, 2) . '/promoters/bootstrap.php';
        try { \Waiz\Promoters\App\Bot::cards(); } catch (Throwable $e) { error_log('Promoters bot cards: ' . $e->getMessage()); }
        $db = getDB();
        $starts = $cmds = $states = [];
        foreach ($db->query('SELECT * FROM waiz_bot_start_cards')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $starts[$r['bot']] = self::decodeRow($r);
        foreach ($db->query('SELECT * FROM waiz_bot_command_cards ORDER BY sort_order, command_name')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $cmds[$r['bot']][] = self::decodeRow($r);
        foreach ($db->query('SELECT * FROM waiz_bot_menu_state')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $states[$r['bot']] = $r;

        $out = [];
        foreach (waizBotRegistry() as $slug => $meta) {
            $slug = (string) $slug;
            $card = $starts[$slug] ?? null;
            $list = $cmds[$slug] ?? [];
            $state = $states[$slug] ?? [];
            $out[] = [
                'bot'            => $slug,
                'label'          => (string) ($meta['label'] ?? ucfirst($slug)),
                'username'       => (string) ($meta['username'] ?? ''),
                'ready'          => function_exists('waizBotToken') && waizBotToken($slug) !== '',
                'configured'     => $card !== null,
                'enabled'        => $card !== null && (bool) $card['is_enabled'],
                'title'          => (string) ($card['title'] ?? ''),
                'body'           => (string) ($card['body'] ?? ''),
                'image_path'     => (string) ($card['image_path'] ?? ''),
                'media_type'     => (string) ($card['media_type'] ?? 'image'),
                'media'          => $card['media'] ?? [],
                'forward_link'   => (string) ($card['forward_link'] ?? ''),
                'buttons'        => $card['buttons'] ?? [],
                'button_columns' => (int) ($card['button_columns'] ?? 1),
                'updated_at'     => (string) ($card['updated_at'] ?? ''),
                'commands'       => $list,
                'menu'           => self::menuSummary($slug, $card, $list, $state),
            ];
        }
        return $out;
    }

    /** Kept for older callers: the overview without the command lists. */
    public static function all(): array
    {
        return self::overview();
    }

    // ------------------------------------------------------------------ menu

    /**
     * The exact list Telegram should show: /start first (when its card is on),
     * then every enabled command in the operator's order.
     */
    public static function menuCommands(string $bot, ?array $start = null, ?array $commands = null, bool $loaded = false): array
    {
        if (!$loaded) { $start = self::get($bot); $commands = self::commands($bot); }
        $map = [];
        if (function_exists('waizBotCommands')) {
            foreach (waizBotCommands() as $name => $description) $map[$name] = ['command' => $name, 'description' => mb_substr((string) $description, 0, 256)];
        }
        // Only /tutorial (2026-11-25): after that switch the menu lists exactly the switched-on command cards.
        require_once dirname(__DIR__, 2) . '/shared/bot-tutorial-commands.php';
        $tutorialOnly = waizCommandsTutorialOnly();
        // @paldearn_bot answers these with the player's live data (paldearn/services/BotService::command).
        if ($bot === 'paldearn' && !$tutorialOnly) {
            $map += ['raffle' => ['command' => 'raffle', 'description' => 'Weekly raffle: prizes, draw time and your entry'],
                     'balance' => ['command' => 'balance', 'description' => 'Your Points, Gold and Blue'],
                     'rank' => ['command' => 'rank', 'description' => "Your place in this week's global ranking"]];
        }
        // @waizearnpromoters_bot's /editinvite and /myinvite are agents-only: approved agents get them in their own chat's
        // menu (promoters/src/InviteCard::syncMenus), so they are not part of this everyone-menu.
        if (!$tutorialOnly && $start && !empty($start['is_enabled']) && trim((string) ($start['title'] ?? '')) !== '') {
            $map = ['start' => ['command' => 'start', 'description' => 'Open the app']] + $map;
        }
        foreach ((array) $commands as $r) {
            $name = (string) ($r['command_name'] ?? '');
            if ($name === '' || $name === 'start') continue;
            if (empty($r['is_enabled'])) { unset($map[$name]); continue; }
            $desc = trim((string) ($r['command_description'] ?? '')) ?: trim((string) ($r['title'] ?? '')) ?: '/' . $name;
            $map[$name] = ['command' => $name, 'description' => mb_substr($desc, 0, 256)];
        }
        if ($bot === 'company') {
            require_once dirname(__DIR__, 2) . '/shared/waizearn-help-center.php';
            return waizHelpMenu(array_values($map));
        }
        return array_slice(array_values($map), 0, 100);
    }

    private static function menuHash(array $commands, array $state): string
    {
        return sha1(json_encode([
            $commands,
            (string) ($state['menu_mode'] ?? 'commands'),
            (string) ($state['app_text'] ?? ''),
            (string) ($state['app_url'] ?? ''),
        ], JSON_UNESCAPED_UNICODE));
    }

    private static function menuSummary(string $bot, ?array $start, array $commands, array $state): array
    {
        $menu = self::menuCommands($bot, $start, $commands, true);
        $hash = self::menuHash($menu, $state);
        $syncedHash = (string) ($state['synced_hash'] ?? '');
        return [
            'mode'      => in_array($state['menu_mode'] ?? '', self::MENU_MODES, true) ? $state['menu_mode'] : 'commands',
            'app_text'  => (string) ($state['app_text'] ?? ''),
            'app_url'   => (string) ($state['app_url'] ?? '') ?: self::defaultAppUrl($bot),
            'commands'  => $menu,
            // in_sync: what Telegram last confirmed equals what is saved now.
            'in_sync'   => $syncedHash !== '' && hash_equals($syncedHash, $hash) && (int) ($state['sync_ok'] ?? 0) === 1,
            'synced_at' => (string) ($state['synced_at'] ?? ''),
            'ok'        => isset($state['sync_ok']) ? (int) $state['sync_ok'] === 1 : null,
            'message'   => (string) ($state['sync_message'] ?? ''),
        ];
    }

    private static function defaultAppUrl(string $bot): string
    {
        if ($bot === 'promoters') return \Waiz\Promoters\Lib\Config::promotersUrl('app/');
        $origin = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? (string) WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/');
        $path = ['learnify' => '/learnify/', 'company' => '/app/', 'hub' => '/app/', 'hearnify' => '/hearnify/', 'paldearn' => '/paldearn', 'tracearn' => '/tracearn/', 'promoters' => '/promoters/app/'][$bot] ?? '/';
        return $origin . $path;
    }

    /** Menu-button mode for one bot: the commands list, an app button, or BotFather's own. */
    public static function saveMenuSettings(string $bot, array $input): array
    {
        self::ensureSchema();
        $bot = self::requireBot($bot);
        $mode = (string) ($input['mode'] ?? 'commands');
        if (!in_array($mode, self::MENU_MODES, true)) throw new DomainException('Choose a menu button type.');
        $text = mb_substr(trim((string) ($input['app_text'] ?? '')), 0, 64);
        $url = trim((string) ($input['app_url'] ?? ''));
        if ($mode === 'app') {
            if ($text === '') throw new DomainException('Give the app button a label, e.g. "Open".');
            if (!filter_var($url, FILTER_VALIDATE_URL) || !str_starts_with(strtolower($url), 'https://')) throw new DomainException('The app button needs an HTTPS address.');
        }
        getDB()->prepare('INSERT INTO waiz_bot_menu_state (bot, menu_mode, app_text, app_url) VALUES (?,?,?,?)
                          ON DUPLICATE KEY UPDATE menu_mode=VALUES(menu_mode), app_text=VALUES(app_text), app_url=VALUES(app_url)')
              ->execute([$bot, $mode, $text, $url]);
        return ['success' => true, 'message' => 'Menu button saved.', 'sync' => 'pending'];
    }

    /**
     * Push the saved menu to Telegram WITHOUT touching the saved rows.
     * Reported separately from saving; the dashboard shows it as a chip with a
     * Retry. The outcome is remembered so the panel can say "in sync" without
     * asking Telegram again.
     */
    public static function publish(string $bot): array
    {
        self::ensureSchema();
        $bot = self::requireBot($bot);
        $started = microtime(true);
        try {
            if (!function_exists('waizBotToken') || waizBotToken($bot) === '') {
                throw new DomainException('No bot token yet — saved replies publish once a token is added');
            }
            $commands = self::syncCommands($bot, false);
            self::rememberSync($bot, true, count($commands) . ' command' . (count($commands) === 1 ? '' : 's') . ' in the menu');
            return ['published' => true, 'warning' => '', 'count' => count($commands), 'ms' => (int) round((microtime(true) - $started) * 1000)];
        } catch (Throwable $e) {
            error_log('StartCardService::publish (' . $bot . '): ' . $e->getMessage());
            $reason = rtrim($e->getMessage(), '. ');
            self::rememberSync($bot, false, $reason);
            return ['published' => false, 'count' => 0, 'warning' => 'Telegram did not confirm the menu update (' . $reason . ').', 'ms' => (int) round((microtime(true) - $started) * 1000)];
        }
    }

    private static function rememberSync(string $bot, bool $ok, string $message): void
    {
        try {
            $state = self::menuStateRow($bot);
            $hash = $ok ? self::menuHash(self::menuCommands($bot), $state) : null;
            getDB()->prepare('INSERT INTO waiz_bot_menu_state (bot, synced_hash, synced_at, sync_ok, sync_message) VALUES (?,?,NOW(),?,?)
                              ON DUPLICATE KEY UPDATE synced_hash=VALUES(synced_hash), synced_at=VALUES(synced_at), sync_ok=VALUES(sync_ok), sync_message=VALUES(sync_message)')
                  ->execute([$bot, $hash, $ok ? 1 : 0, mb_substr($message, 0, 255)]);
        } catch (Throwable $e) {
            error_log('StartCardService::rememberSync: ' . $e->getMessage());
        }
    }

    /**
     * Telegram's command menu (+ menu button). $withWebhook re-installs the
     * reply webhook too — only the Repair control needs that; a save does not.
     */
    public static function syncCommands(string $bot, bool $withWebhook = true): array
    {
        if (!function_exists('waizBotApiFor')) throw new DomainException('Telegram bot functions are unavailable.');
        self::ensureSchema();
        $commands = self::menuCommands($bot);
        $state = [];
        try { $state = self::menuStateRow($bot); } catch (Throwable $e) {}
        $mode = in_array($state['menu_mode'] ?? '', self::MENU_MODES, true) ? $state['menu_mode'] : 'commands';

        $set = $commands === []
            ? waizBotApiFor($bot, 'deleteMyCommands', [], 6)
            : waizBotApiFor($bot, 'setMyCommands', ['commands' => $commands], 6);
        if ($set === null) throw new DomainException(self::lastTelegramError('Telegram rejected the command menu'));

        if ($mode === 'commands') {
            $button = ['type' => $commands === [] ? 'default' : 'commands'];
        } elseif ($mode === 'app') {
            $button = ['type' => 'web_app', 'text' => (string) ($state['app_text'] ?? 'Open') ?: 'Open', 'web_app' => ['url' => (string) ($state['app_url'] ?? '') ?: self::defaultAppUrl($bot)]];
        } else {
            $button = null; // keep whatever BotFather set
        }
        if ($button !== null && waizBotApiFor($bot, 'setChatMenuButton', ['menu_button' => $button], 6) === null) {
            throw new DomainException(self::lastTelegramError('Telegram rejected the menu button'));
        }

        $secret = $bot === 'promoters' ? (string) \Waiz\Promoters\Lib\Config::get('webhook_secret', '') : (defined('WAIZ_TG_WEBHOOK_SECRET') ? WAIZ_TG_WEBHOOK_SECRET : '');
        if ($withWebhook && $secret !== '' && function_exists('waizBotWebhookUrl')) {
            $hook = ['url' => waizBotWebhookUrl($bot), 'secret_token' => $secret,
                     'allowed_updates' => ['message', 'edited_message', 'channel_post', 'edited_channel_post', 'my_chat_member', 'chat_member', 'callback_query', 'inline_query', 'chat_join_request', 'poll'],
                     'drop_pending_updates' => false];
            if (waizBotApiFor($bot, 'setWebhook', $hook) === null) throw new DomainException(self::lastTelegramError('Telegram rejected the reply webhook'));
        }
        return $commands;
    }

    private static function lastTelegramError(string $fallback): string
    {
        $last = (string) ($GLOBALS['waizBotLastError'] ?? '');
        return $last !== '' ? $fallback . ': ' . $last : $fallback;
    }

    // ------------------------------------------------------------------ writes

    public static function buttonColumns(mixed $value): int
    {
        $columns = (int) $value;
        if ($columns < 1 || $columns > 4) throw new DomainException('Choose 1 to 4 buttons per row.');
        return $columns;
    }

    public static function validateButtons(array $input): array
    {
        $buttons = [];
        foreach ($input as $i => $button) {
            if (!is_array($button)) continue;
            $text = trim((string) ($button['text'] ?? ''));
            if ($text === '') continue;
            $n = count($buttons) + 1;
            $type = (string) ($button['type'] ?? 'link');
            if ($type === 'share') $type = 'share_invite'; // Old saved cards.
            if (!in_array($type, ['link', 'open_app', 'share_invite', 'forward', 'tutorial'], true)) {
                throw new DomainException('Button ' . $n . ': choose a valid action.');
            }
            $url = trim((string) ($button['url'] ?? ''));
            if ($type === 'link') {
                $probe = strtr($url, ['{start}' => 'https://example.com', '{share}' => 'https://example.com']);
                if ($url === '' || !filter_var($probe, FILTER_VALIDATE_URL) || !str_starts_with(strtolower($probe), 'https://')) {
                    throw new DomainException('Button ' . $n . ' ("' . mb_substr($text, 0, 24) . '") needs an HTTPS link, {start} or {share}.');
                }
            }
            $target = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', (string) ($button['target_app'] ?? '')));
            // Tutorial (2026-11-25): opens Pald Earn, Learnify or Hearnify on its Tutorials page (waizTutorialLink).
            if ($type === 'tutorial' && !in_array($target, ['paldearn', 'learnify', 'hearnify', 'company'], true)) {
                throw new DomainException('Button ' . $n . ': choose Pald Earn, Learnify or Hearnify for a Tutorial button.');
            }
            $buttons[] = ['text' => mb_substr($text, 0, 64), 'type' => $type, 'url' => $type === 'link' ? $url : '', 'target_app' => in_array($type, ['open_app', 'tutorial'], true) ? $target : ''];
            if (count($buttons) > 16) throw new DomainException('A reply supports at most 16 buttons (4 × 4).');
        }
        return $buttons;
    }

    /** Only our own start-card uploads or an HTTPS URL may be stored as media. */
    /** {date} — "Aug 17, 2026", the day the card is sent (owner, 2026-11-29). */
    private static function dateWord(): string
    {
        require_once dirname(__DIR__, 2) . '/shared/live-media.php';
        return waizTokenDate();
    }

    private static function cleanMediaPath(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path));
        if ($path === '') return '';
        if (preg_match('#^https://#i', $path)) return mb_substr($path, 0, 255);
        // A live ranking picture (2026-11-29): drawn when the card is sent (waizBotDeliverCard → shared/live-media.php).
        require_once dirname(__DIR__, 2) . '/shared/live-media.php';
        if (waizLiveMediaIs($path)) return $path;
        // Older rows and previews carried "../uploads/…" or "/uploads/…".
        $path = ltrim((string) preg_replace('#^(\./|\.\./)+#', '', $path), '/');
        if (str_contains($path, '..') || !str_starts_with($path, self::MEDIA_DIR)) throw new DomainException('That media file is not one of this panel\'s uploads. Upload it again.');
        return mb_substr($path, 0, 255);
    }

    private static function mediaKind(string $path, string $declared): string
    {
        if ($path === '') return 'none';
        if (preg_match('/\.(mp4|mov|m4v)$/i', $path)) return 'video';
        if (preg_match('/\.(jpe?g|png|webp|gif)$/i', $path)) return 'image';
        return in_array($declared, ['image', 'video'], true) ? $declared : 'image';
    }

    /**
     * Telegram caps a media caption at 1024 characters and a text message at 4096. With a channel post to forward the
     * title (and message) may be left empty: the bot then sends just that post.
     */
    private static function checkLength(string $title, string $body, bool $hasMedia, bool $forwards = false): void
    {
        if ($title === '' && $forwards && $body === '') return;
        if ($title === '') throw new DomainException($forwards ? 'Add a title for the message, or clear the message to send only the channel post.' : 'Add a title — it is the bold first line of the reply.');
        if (mb_strlen($title) > 160) throw new DomainException('Titles are at most 160 characters.');
        $limit = $hasMedia ? 1024 : 4096;
        $total = mb_strlen($title) + 2 + mb_strlen($body);
        if ($total > $limit) {
            throw new DomainException($hasMedia
                ? 'With media, Telegram allows 1024 characters in total (title + message). This reply has ' . $total . '.'
                : 'Telegram allows 4096 characters per message. This reply has ' . $total . '.');
        }
    }

    /**
     * Save one dashboard command. DB only — publish() is called separately.
     * Input: command, original (rename), is_new, command_description, title,
     * body, media_path, media_type, buttons, button_columns, is_enabled.
     */
    public static function saveCommand(string $bot, array $input): array
    {
        self::ensureSchema();
        $bot = self::requireBot($bot);
        $command = self::normalizeCommand($input['command'] ?? '');
        if (!preg_match('/^[a-z0-9_]{1,32}$/', $command)) throw new DomainException('Command names use 1–32 lowercase letters, numbers or underscores.');
        if ($command === 'start') throw new DomainException('/start has its own welcome card. Edit /start in the list instead.');
        $original = self::normalizeCommand($input['original'] ?? '');
        if ($original !== '' && !preg_match('/^[a-z0-9_]{1,32}$/', $original)) $original = '';

        $title = trim((string) ($input['title'] ?? ''));
        $body = trim((string) ($input['body'] ?? ''));
        $list = self::cleanMediaList($input, 'media_path');
        $media = $list[0]['path'] ?? '';
        $type = $list[0]['type'] ?? 'none';
        $forward = self::cleanForward($input['forward_link'] ?? '');
        self::checkLength($title, $body, $list !== [], $forward !== '');
        // The menu description is optional: the title stands in for it (then the command name).
        $description = mb_substr(trim((string) ($input['command_description'] ?? '')) ?: ($title !== '' ? $title : '/' . $command), 0, 256);
        $buttons = self::validateButtons((array) ($input['buttons'] ?? []));
        $columns = self::buttonColumns($input['button_columns'] ?? 1);
        $enabled = !empty($input['is_enabled']) ? 1 : 0;

        $db = getDB();
        $find = $db->prepare('SELECT * FROM waiz_bot_command_cards WHERE bot = ? AND command_name = ?');
        $find->execute([$bot, $command]);
        $existing = $find->fetch(PDO::FETCH_ASSOC) ?: null;
        $renaming = $original !== '' && $original !== $command;
        if ($existing && (!empty($input['is_new']) || $renaming)) {
            throw new DomainException('/' . $command . ' already exists for this bot. Open it from the list to edit it.');
        }
        $before = null;
        if ($renaming) {
            $find->execute([$bot, $original]);
            $before = $find->fetch(PDO::FETCH_ASSOC) ?: null;
        } else {
            $before = $existing;
        }
        $order = $before ? (int) $before['sort_order'] : (int) $db->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM waiz_bot_command_cards WHERE bot = ' . $db->quote($bot))->fetchColumn();

        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO waiz_bot_command_cards (bot,command_name,command_description,title,body,media_path,media_type,media_json,forward_link,buttons_json,button_columns,sort_order,is_enabled)
                          VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
                          ON DUPLICATE KEY UPDATE command_description=VALUES(command_description), title=VALUES(title), body=VALUES(body),
                             media_path=VALUES(media_path), media_type=VALUES(media_type), media_json=VALUES(media_json), forward_link=VALUES(forward_link),
                             buttons_json=VALUES(buttons_json), button_columns=VALUES(button_columns), is_enabled=VALUES(is_enabled)')
               ->execute([$bot, $command, $description, $title, $body, $media !== '' ? $media : null, $type,
                          json_encode($list, JSON_UNESCAPED_SLASHES), $forward,
                          json_encode($buttons, JSON_UNESCAPED_UNICODE), $columns, $order, $enabled]);
            if ($renaming && $before) {
                $db->prepare('DELETE FROM waiz_bot_command_cards WHERE bot = ? AND command_name = ?')->execute([$bot, $original]);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        if ($before) self::discardRemoved(self::mediaList($before), $list);
        self::log('bot_command_save', $bot . ': /' . $command . ($renaming ? ' (was /' . $original . ')' : ''));

        return ['success' => true, 'message' => '/' . $command . ' saved.', 'command' => $command, 'sync' => 'pending', 'commands' => self::commands($bot)];
    }

    /**
     * Save one bot's /start card. DB only — publish() is called separately.
     */
    public static function save(string $bot, array $input): array
    {
        self::ensureSchema();
        $bot = self::requireBot($bot);
        $title = trim((string) ($input['title'] ?? ''));
        $body = trim((string) ($input['body'] ?? ''));
        $list = self::cleanMediaList($input, 'image_path');
        $media = $list[0]['path'] ?? '';
        $type = $list[0]['type'] ?? 'image';
        $forward = self::cleanForward($input['forward_link'] ?? '');
        // The welcome always says something: a /start that only forwarded a post would greet nobody by name.
        self::checkLength($title, $body, $list !== []);
        $buttons = self::validateButtons((array) ($input['buttons'] ?? []));
        $columns = self::buttonColumns($input['button_columns'] ?? 1);
        $before = self::get($bot);

        getDB()->prepare('INSERT INTO waiz_bot_start_cards (bot,title,body,image_path,media_type,media_json,forward_link,buttons_json,button_columns,is_enabled)
                          VALUES (?,?,?,?,?,?,?,?,?,?)
                          ON DUPLICATE KEY UPDATE title=VALUES(title), body=VALUES(body), image_path=VALUES(image_path),
                             media_type=VALUES(media_type), media_json=VALUES(media_json), forward_link=VALUES(forward_link),
                             buttons_json=VALUES(buttons_json), button_columns=VALUES(button_columns), is_enabled=VALUES(is_enabled)')
              ->execute([$bot, $title, $body, $media !== '' ? $media : null, $type === 'video' ? 'video' : 'image',
                         json_encode($list, JSON_UNESCAPED_SLASHES), $forward,
                         json_encode($buttons, JSON_UNESCAPED_UNICODE), $columns, !empty($input['is_enabled']) ? 1 : 0]);
        if ($before) self::discardRemoved(self::mediaList($before), $list);
        self::log('start_card_save', $bot . ': ' . $title);
        return ['success' => true, 'message' => '/start saved.', 'command' => 'start', 'sync' => 'pending'];
    }

    /** Remove a command (or the /start card). DB only. */
    public static function deleteCommand(string $bot, string $command): array
    {
        self::ensureSchema();
        $bot = self::requireBot($bot);
        $command = self::normalizeCommand($command);
        if (!preg_match('/^[a-z0-9_]{1,32}$/', $command)) throw new DomainException('Choose a command to delete.');
        $db = getDB();
        if ($command === 'start') {
            $old = self::get($bot);
            $db->prepare('DELETE FROM waiz_bot_start_cards WHERE bot = ?')->execute([$bot]);
            if ($old) self::discardRemoved(self::mediaList($old), []);
        } else {
            $s = $db->prepare('SELECT * FROM waiz_bot_command_cards WHERE bot = ? AND command_name = ?');
            $s->execute([$bot, $command]);
            $old = $s->fetch(PDO::FETCH_ASSOC) ?: null;
            $db->prepare('DELETE FROM waiz_bot_command_cards WHERE bot = ? AND command_name = ?')->execute([$bot, $command]);
            if ($old) self::discardRemoved(self::mediaList($old), []);
        }
        self::log('start_card_delete', $bot . ': /' . $command . ' removed');
        return ['success' => true, 'message' => '/' . $command . ' deleted.', 'sync' => 'pending', 'commands' => self::commands($bot)];
    }

    /** Switch one reply on or off without opening its editor. */
    public static function toggle(string $bot, string $command, bool $enabled): array
    {
        self::ensureSchema();
        $bot = self::requireBot($bot);
        $command = self::normalizeCommand($command);
        $q = $command === 'start'
            ? getDB()->prepare('UPDATE waiz_bot_start_cards SET is_enabled = ? WHERE bot = ?')
            : getDB()->prepare('UPDATE waiz_bot_command_cards SET is_enabled = ? WHERE bot = ? AND command_name = ?');
        $q->execute($command === 'start' ? [$enabled ? 1 : 0, $bot] : [$enabled ? 1 : 0, $bot, $command]);
        if ($q->rowCount() === 0) {
            // rowCount is 0 both for "missing" and "already that value": check which.
            $exists = $command === 'start' ? self::get($bot) !== null : in_array($command, array_column(self::commands($bot), 'command_name'), true);
            if (!$exists) throw new DomainException('/' . $command . ' no longer exists. Reload the list.');
        }
        return ['success' => true, 'message' => '/' . $command . ($enabled ? ' is on.' : ' is off.'), 'sync' => 'pending'];
    }

    /** Store the Telegram-menu order of one bot's commands. */
    public static function reorder(string $bot, array $names): array
    {
        self::ensureSchema();
        $bot = self::requireBot($bot);
        $db = getDB();
        $upd = $db->prepare('UPDATE waiz_bot_command_cards SET sort_order = ? WHERE bot = ? AND command_name = ?');
        $db->beginTransaction();
        try {
            $i = 0;
            foreach ($names as $name) {
                $name = self::normalizeCommand($name);
                if ($name === 'start' || !preg_match('/^[a-z0-9_]{1,32}$/', $name)) continue;
                $upd->execute([++$i, $bot, $name]);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['success' => true, 'message' => 'Menu order saved.', 'sync' => 'pending', 'commands' => self::commands($bot)];
    }

    /**
     * Send one saved reply to a Telegram chat through the real reply path —
     * exactly what a member receives, buttons and all.
     */
    public static function testSend(string $bot, string $command, int $chatId): array
    {
        self::ensureSchema();
        $bot = self::requireBot($bot);
        $command = self::normalizeCommand($command);
        if ($chatId === 0) throw new DomainException('Enter the Telegram user ID that should receive the test.');
        if (waizBotToken($bot) === '') throw new DomainException('This bot has no token yet, so it cannot send anything.');
        $card = $command === 'start' ? self::get($bot) : (array_values(array_filter(self::commands($bot), static fn($r) => $r['command_name'] === $command))[0] ?? null);
        if (!$card) throw new DomainException('Save /' . $command . ' first — the test sends the saved reply.');
        if (empty($card['is_enabled'])) throw new DomainException('/' . $command . ' is switched off. Turn it on to test it.');
        if (!function_exists('waizBotSendReply')) throw new DomainException('Telegram bot functions are unavailable.');
        $GLOBALS['waizBotLastError'] = '';
        $sent = waizBotSendReply($chatId, $command, '', '', $chatId, $bot);
        if (!$sent) {
            $why = (string) ($GLOBALS['waizBotLastError'] ?? '');
            if (stripos($why, 'chat not found') !== false || stripos($why, 'bot was blocked') !== false || stripos($why, "can't initiate") !== false) {
                $why .= ' — that account must open @' . waizBotUsername($bot) . ' and press Start first.';
            }
            throw new DomainException('Telegram did not deliver the test' . ($why !== '' ? ': ' . $why : '.'));
        }
        return ['success' => true, 'message' => 'Test /' . $command . ' sent to ' . $chatId . '.'];
    }

    // ------------------------------------------------------------------ profile

    /** What a person sees before pressing Start: name, short bio and intro text. */
    public static function profile(string $bot): array
    {
        $bot = self::requireBot($bot);
        if (waizBotToken($bot) === '') throw new DomainException('This bot has no token yet.');
        $name = waizBotApiFor($bot, 'getMyName', [], 6);
        $desc = waizBotApiFor($bot, 'getMyDescription', [], 6);
        $short = waizBotApiFor($bot, 'getMyShortDescription', [], 6);
        if ($name === null && $desc === null && $short === null) throw new DomainException(self::lastTelegramError('Telegram could not be reached'));
        return ['success' => true, 'profile' => [
            'name'              => (string) ($name['name'] ?? ''),
            'description'       => (string) ($desc['description'] ?? ''),
            'short_description' => (string) ($short['short_description'] ?? ''),
        ]];
    }

    public static function saveProfile(string $bot, array $input): array
    {
        $bot = self::requireBot($bot);
        if (waizBotToken($bot) === '') throw new DomainException('This bot has no token yet.');
        $name = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $short = trim((string) ($input['short_description'] ?? ''));
        if (mb_strlen($name) > 64) throw new DomainException('The bot name is at most 64 characters.');
        if (mb_strlen($description) > 512) throw new DomainException('The intro text is at most 512 characters.');
        if (mb_strlen($short) > 120) throw new DomainException('The short bio is at most 120 characters.');
        $done = [];
        // Telegram rate-limits renames hard, so the name is only sent when it changed.
        if (!empty($input['name_changed']) && $name !== '') {
            if (waizBotApiFor($bot, 'setMyName', ['name' => $name], 8) === null) throw new DomainException(self::lastTelegramError('Telegram refused the new name'));
            $done[] = 'name';
        }
        if (waizBotApiFor($bot, 'setMyDescription', ['description' => $description], 8) === null) throw new DomainException(self::lastTelegramError('Telegram refused the intro text'));
        $done[] = 'intro';
        if (waizBotApiFor($bot, 'setMyShortDescription', ['short_description' => $short], 8) === null) throw new DomainException(self::lastTelegramError('Telegram refused the short bio'));
        $done[] = 'bio';
        self::log('bot_profile_save', $bot . ': ' . implode(', ', $done));
        return ['success' => true, 'message' => 'Profile updated on Telegram (' . implode(', ', $done) . ').'];
    }

    // ------------------------------------------------------------------ media

    /** The files a card no longer uses once it is saved with $now (or deleted: $now = []). */
    private static function discardRemoved(array $before, array $now): void
    {
        $keep = array_column($now, 'path');
        foreach ($before as $m) if (!in_array($m['path'], $keep, true)) self::discardMedia($m['path']);
    }

    /**
     * Is this stored path used by any saved card? Since 2026-11-15 a card may hold up to five files (the *_json lists),
     * so every list is searched, not only the first-file columns. LOCATE matches the exact text (no LIKE wildcards).
     */
    public static function mediaInUse(string $path): bool
    {
        $path = trim($path);
        if ($path === '') return false;
        try {
            self::ensureSchema();
            $db = getDB();
            $any = static function (string $sql) use ($db, $path): bool {
                $q = $db->prepare($sql);
                $q->execute(array_fill(0, substr_count($sql, '?'), $path));
                return (bool) $q->fetchColumn();
            };
            if ($any('SELECT 1 FROM waiz_bot_start_cards WHERE image_path = ? OR LOCATE(?, COALESCE(media_json, \'\')) > 0 LIMIT 1')) return true;
            if ($any('SELECT 1 FROM waiz_bot_command_cards WHERE media_path = ? OR LOCATE(?, COALESCE(media_json, \'\')) > 0 LIMIT 1')) return true;
            require_once dirname(__DIR__, 2) . '/shared/bot-group-commands.php';
            waizGroupCommandsSchema($db);
            if ($any('SELECT 1 FROM waiz_bot_group_commands WHERE media_path = ? OR LOCATE(?, COALESCE(media_json, \'\')) > 0 LIMIT 1')) return true;
            require_once dirname(__DIR__, 2) . '/shared/bot-group-auto-replies.php';
            waizGroupAutoSchema($db);
            if ($any('SELECT 1 FROM waiz_bot_group_auto_replies WHERE LOCATE(?, replies_json) > 0 LIMIT 1')) return true;
            require_once dirname(__DIR__, 2) . '/shared/bot-replies.php';
            waizReplyEnsureSchema($db);
            if ($any('SELECT 1 FROM waiz_bot_auto_replies WHERE media_path = ? OR LOCATE(?, COALESCE(media_json, \'\')) > 0 LIMIT 1')) return true;
            // The group welcome and the private approval message (Group Tools) use the same uploads.
            return $any('SELECT 1 FROM waiz_bot_broadcast_chats WHERE welcome_media_path = ? OR approve_dm_media_path = ?
                         OR LOCATE(?, COALESCE(welcome_media_json, \'\')) > 0 OR LOCATE(?, COALESCE(approve_dm_media_json, \'\')) > 0 LIMIT 1');
        } catch (Throwable $e) {
            return true; // unsure → keep the file
        }
    }

    /** Delete an upload nothing references any more (confined to uploads/start-cards). */
    public static function discardMedia(string $path): void
    {
        $path = ltrim(trim(str_replace('\\', '/', $path)), '/');
        if ($path === '' || !str_starts_with($path, self::MEDIA_DIR) || str_contains($path, '..')) return;
        if (self::mediaInUse($path)) return;
        $root = realpath(dirname(__DIR__, 2) . '/' . rtrim(self::MEDIA_DIR, '/'));
        $real = realpath(dirname(__DIR__, 2) . '/' . $path);
        if ($root && $real && str_starts_with($real, $root . DIRECTORY_SEPARATOR) && is_file($real)) @unlink($real);
    }

    private static function log(string $action, string $detail): void
    {
        if (!function_exists('logDashboardActivity')) return;
        try { logDashboardActivity($action, 'telegram', null, $detail); } catch (Throwable $e) {}
    }

    // ------------------------------------------------------------------ rendering (used by the bot)

    /**
     * Preserve editor order, grouping adjacent buttons into Telegram rows.
     * Share buttons open Telegram's Share Message dialog through
     * share-launch.php (shared/bot-share.php): "Share invite" hands over the
     * app's invite card, "Share this" hands over this reply — both carry the
     * member's own invite link and reach people only.
     */
    public static function keyboard(array $buttons, int $columns, string $command, string $startUrl, int $telegramId = 0, string $currentBot = ''): array
    {
        $flat = [];
        $share = self::shareUrl('', $startUrl);
        $bot = $currentBot !== '' ? $currentBot : 'learnify';
        if (!function_exists('waizBotShareButton')) require_once dirname(__DIR__, 2) . '/shared/bot-share.php';
        foreach (array_slice($buttons, 0, 16) as $button) {
            if (!is_array($button) || trim((string) ($button['text'] ?? '')) === '') continue;
            $type = (string) ($button['type'] ?? 'link');
            $entry = ['text' => (string) $button['text']];
            if ($type === 'share' || $type === 'share_invite') {
                $entry = waizBotShareButton((string) $button['text'], $bot, 'invite');
            } elseif ($type === 'forward') {
                $entry = waizBotShareButton((string) $button['text'], $bot, 'cmd', $command);
            } elseif ($type === 'tutorial') {
                $entry['url'] = function_exists('waizTutorialLink') ? waizTutorialLink((string) ($button['target_app'] ?? '')) : $startUrl;
            } elseif ($type === 'open_app') {
                $target = (string) ($button['target_app'] ?? '');
                $entry['url'] = $target !== '' && $target !== $currentBot && function_exists('waizBotUserInviteLink')
                    ? waizBotUserInviteLink($telegramId, $target) : $startUrl;
            } else {
                $entry['url'] = strtr((string) (($button['url'] ?? '') ?: $startUrl), ['{start}' => $startUrl, '{share}' => $share]);
            }
            $flat[] = $entry;
        }
        return array_chunk($flat, max(1, min(4, $columns)));
    }

    public static function commandPayload(string $bot, string $command, string $firstName, string $startUrl, int $telegramId = 0): ?array
    {
        self::ensureSchema();
        $s = getDB()->prepare('SELECT * FROM waiz_bot_command_cards WHERE bot = ? AND command_name = ? AND is_enabled = 1');
        $s->execute([$bot, $command]);
        $r = $s->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        $esc = static fn($v) => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], (string) $v);
        $tokens = ['{name}' => $esc($firstName ?: 'there'), '{start}' => $startUrl, '{share}' => self::shareUrl($bot, $startUrl), '{date}' => self::dateWord()];
        $keys = self::keyboard(json_decode((string) $r['buttons_json'], true) ?: [], (int) ($r['button_columns'] ?? 1), $command, $startUrl, $telegramId, $bot);
        $title = trim((string) $r['title']);
        $body = trim((string) $r['body']);
        // A command that only forwards a channel post has no words of its own (2026-11-15).
        $text = ($title !== '' ? '<b>' . strtr($esc($title), $tokens) . '</b>' : '')
              . ($title !== '' && $body !== '' ? "\n\n" : '') . ($body !== '' ? strtr($esc($body), $tokens) : '');
        return [
            'text'         => $text,
            'media'        => (string) ($r['media_path'] ?? ''),
            'media_type'   => (string) $r['media_type'],
            'media_list'   => self::mediaList($r),
            'forward_link' => (string) ($r['forward_link'] ?? ''),
            'keyboard'     => $keys,
        ];
    }

    private static function shareUrl(string $bot, string $startUrl): string
    {
        return 'https://t.me/share/url?url=' . rawurlencode($startUrl) . '&text=' . rawurlencode('Join me and start earning rewards.');
    }

    /** Telegram's actual state, used by the dashboard health card. */
    public static function webhookStatus(string $bot): array
    {
        $bot = self::requireBot($bot);
        $label = (string) (waizBotRegistry()[$bot]['label'] ?? $bot);
        $username = waizBotUsername($bot);
        $expected = function_exists('waizBotWebhookUrl') ? waizBotWebhookUrl($bot) : '';
        if (waizBotToken($bot) === '') {
            return ['bot' => $bot, 'username' => $username, 'active' => false, 'reason' => 'No API token configured.', 'expected' => $expected, 'url' => '', 'pending' => 0, 'commands' => 0, 'menu' => 'default', 'last_error' => '', 'connected' => false, 'state' => 'not_connected', 'last_error_at' => 0, 'label' => $label];
        }
        $info = waizBotApiFor($bot, 'getWebhookInfo', [], 6);
        if (!is_array($info)) {
            return ['bot' => $bot, 'username' => $username, 'active' => false, 'reason' => 'Telegram could not be reached.', 'expected' => $expected, 'url' => '', 'pending' => 0, 'commands' => 0, 'menu' => 'default', 'last_error' => (string) ($GLOBALS['waizBotLastError'] ?? ''), 'connected' => false, 'state' => 'not_connected', 'last_error_at' => 0, 'label' => $label];
        }
        $commands = waizBotApiFor($bot, 'getMyCommands', [], 6);
        $menu = waizBotApiFor($bot, 'getChatMenuButton', [], 6);
        $mode = 'commands';
        try { self::ensureSchema(); $mode = (string) (self::menuStateRow($bot)['menu_mode'] ?? 'commands'); } catch (Throwable $e) {}
        $url = (string) ($info['url'] ?? '');
        $count = is_array($commands) ? count($commands) : 0;
        $menuType = (string) ($menu['type'] ?? 'default');
        $hookOurs = $url !== '' && $expected !== '' && hash_equals($expected, $url);
        $menuOk = $mode === 'keep' ? true : ($mode === 'app' ? $menuType === 'web_app' : ($count === 0 ? $menuType === 'default' : $menuType === 'commands'));
        $active = $hookOurs && $menuOk;
        $reason = $active
            ? ($count === 0 ? 'Webhook active; no commands in the menu yet.' : 'Webhook and command menu are active.')
            : ($url === '' ? 'No webhook installed.' : (!$hookOurs ? 'Webhook points to another address.' : 'Telegram menu is out of sync — Repair pushes it again.'));
        $errAt = (int) ($info['last_error_date'] ?? 0);
        $state = !$hookOurs ? 'inactive' : ($errAt > time() - 3600 ? 'failing' : 'active');
        // A fatal the webhook answered with 200 anyway (shared/bot-webhook-guard.php): Telegram never reports it, so show it here.
        require_once dirname(__DIR__, 2) . '/shared/bot-webhook-guard.php';
        $crash = waizBotWebhookLastFatal($bot);
        if ($crash && (int) $crash['at'] < time() - 7 * 86400) $crash = null;
        return ['bot' => $bot, 'username' => $username, 'active' => $active, 'reason' => $reason, 'expected' => $expected, 'url' => $url,
                'pending' => (int) ($info['pending_update_count'] ?? 0), 'commands' => $count, 'menu' => $menuType,
                'last_error' => (string) ($info['last_error_message'] ?? ''), 'connected' => true, 'state' => $state,
                'last_error_at' => $errAt, 'crash' => $crash, 'label' => $label];
    }

    /**
     * Render one bot's /start card as Telegram send parameters, or null when
     * there is no usable card. $from: read another bot's card, its buttons still
     * built for $bot (the hub's own bot greets with @waizearn_bot's card until it
     * has one of its own, 2026-12-19).
     */
    public static function payload(string $bot, string $firstName, string $startUrl, int $telegramId = 0, ?string $from = null): ?array
    {
        $card = self::get($from !== null && $from !== '' ? $from : $bot);
        if (!$card || empty($card['is_enabled']) || trim((string) $card['title']) === '') return null;
        $esc = static fn(string $v): string => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $v);
        $name = trim($firstName);
        $tokens = ['{name}' => $name !== '' ? $esc($name) : 'there', '{start}' => $startUrl, '{share}' => self::shareUrl($bot, $startUrl), '{date}' => self::dateWord()];
        $text = '<b>' . $esc((string) $card['title']) . '</b>';
        $body = trim((string) ($card['body'] ?? ''));
        if ($body !== '') $text .= "\n\n" . strtr($esc($body), $tokens);
        $text = strtr($text, $tokens);
        return [
            'text'       => $text,
            'image'        => trim((string) ($card['image_path'] ?? '')),
            'media_type'   => (string) ($card['media_type'] ?? 'image'),
            'media_list'   => $card['media'] ?? self::mediaList($card),
            'forward_link' => (string) ($card['forward_link'] ?? ''),
            'keyboard'     => self::keyboard($card['buttons'], (int) ($card['button_columns'] ?? 1), 'start', $startUrl, $telegramId, $bot),
        ];
    }
}

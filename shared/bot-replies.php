<?php
/**
 * Auto-replies — what a bot answers when a member writes in their own words
 * (2026-09-23).
 *
 * Until now a bot answered only /commands, so "how do I withdraw?" was met
 * with silence. An auto-reply is the same card a command sends — title, text,
 * image, buttons — but it is triggered by words:
 *
 *   contains   any of the words appears anywhere      withdraw, cash out
 *   exact      the whole message is one of the words  hi
 *   starts     the message begins with one of them    how do i
 *   anything   the catch-all, always tried last       (no keywords)
 *
 * Order decides: the first rule that matches answers, and a rule set to
 * "anything" is only reached when nothing else matched — so the bot never
 * ignores a member, and never answers twice.
 */
require_once __DIR__ . '/../dashboard/services/StartCardService.php';
require_once __DIR__ . '/bot-cards.php';   // up to five media per reply + forwarding a channel post (2026-11-15)

if (!function_exists('waizReplyEnsureSchema')) {

    function waizReplyEnsureSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        ($db ?: getDB())->exec("CREATE TABLE IF NOT EXISTS waiz_bot_auto_replies (
            id             INT(11) NOT NULL AUTO_INCREMENT,
            bot            VARCHAR(32) NOT NULL,
            label          VARCHAR(120) NOT NULL DEFAULT '',
            match_mode     VARCHAR(16) NOT NULL DEFAULT 'contains',
            keywords       TEXT NULL,
            title          VARCHAR(160) NOT NULL DEFAULT '',
            body           TEXT NULL,
            media_path     VARCHAR(255) NOT NULL DEFAULT '',
            media_type     VARCHAR(8) NOT NULL DEFAULT 'none',
            buttons_json   TEXT NULL,
            button_columns TINYINT UNSIGNED NOT NULL DEFAULT 1,
            sort_order     SMALLINT NOT NULL DEFAULT 0,
            is_enabled     TINYINT(1) NOT NULL DEFAULT 1,
            hits           INT(11) NOT NULL DEFAULT 0,
            last_hit_at    DATETIME NULL,
            last_text      VARCHAR(190) NOT NULL DEFAULT '',
            updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_bot_order (bot, is_enabled, sort_order)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // 2026-11-15: up to five images / videos per reply (media_json; media_path keeps the first) and a channel post
        // the reply forwards first. DDL commits an open transaction, so this never runs inside one (waizReplySave
        // calls it before beginTransaction).
        $db = $db ?: getDB();
        $has = static function (string $column) use ($db): bool {
            $q = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $q->execute(['waiz_bot_auto_replies', $column]);
            return (int) $q->fetchColumn() > 0;
        };
        if (!$has('media_json')) $db->exec('ALTER TABLE waiz_bot_auto_replies ADD media_json TEXT NULL AFTER media_type');
        if (!$has('forward_link')) $db->exec("ALTER TABLE waiz_bot_auto_replies ADD forward_link VARCHAR(300) NOT NULL DEFAULT '' AFTER media_json");
    }

    function waizReplyModes(): array
    {
        return [
            'contains' => 'Contains any of these words',
            'exact'    => 'Is exactly one of these',
            'starts'   => 'Starts with one of these',
            'any'      => 'Anything else (catch-all)',
        ];
    }

    /** One bot's rules, in the order the bot tries them. */
    function waizReplyList(string $bot): array
    {
        waizReplyEnsureSchema();
        $q = getDB()->prepare('SELECT * FROM waiz_bot_auto_replies WHERE bot = ? ORDER BY (match_mode = \'any\'), sort_order, id');
        $q->execute([$bot]);
        $out = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $out[] = [
                'id' => (int) $r['id'], 'label' => (string) $r['label'], 'match_mode' => (string) $r['match_mode'],
                'keywords' => array_values(array_filter(array_map('trim', explode("\n", (string) ($r['keywords'] ?? ''))), static fn($k) => $k !== '')),
                'title' => (string) $r['title'], 'body' => (string) ($r['body'] ?? ''),
                'media_path' => (string) $r['media_path'], 'media_type' => (string) $r['media_type'],
                'media' => StartCardService::mediaList($r), 'forward_link' => (string) ($r['forward_link'] ?? ''),
                'buttons' => json_decode((string) ($r['buttons_json'] ?? '[]'), true) ?: [],
                'button_columns' => (int) $r['button_columns'], 'enabled' => (int) $r['is_enabled'] === 1,
                'hits' => (int) $r['hits'], 'last_hit_at' => (string) ($r['last_hit_at'] ?? ''), 'last_text' => (string) $r['last_text'],
            ];
        }
        return $out;
    }

    /** Save one bot's whole list in a single transaction (one Save button). */
    function waizReplySave(string $bot, array $rows): array
    {
        waizReplyEnsureSchema();
        if (!function_exists('waizBotRegistry') || !isset(waizBotRegistry()[$bot])) throw new DomainException('Choose a configured bot.');
        $modes = waizReplyModes();
        $db = getDB();
        $keep = [];
        $seenCatchAll = false;
        $db->beginTransaction();
        try {
            $ins = $db->prepare('INSERT INTO waiz_bot_auto_replies (bot, label, match_mode, keywords, title, body, media_path, media_type, media_json, forward_link, buttons_json, button_columns, sort_order, is_enabled) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $up  = $db->prepare('UPDATE waiz_bot_auto_replies SET label=?, match_mode=?, keywords=?, title=?, body=?, media_path=?, media_type=?, media_json=?, forward_link=?, buttons_json=?, button_columns=?, sort_order=?, is_enabled=? WHERE id=? AND bot=?');
            foreach (array_values($rows) as $i => $row) {
                $label = mb_substr(trim((string) ($row['label'] ?? '')), 0, 120) ?: 'Reply ' . ($i + 1);
                $mode = (string) ($row['match_mode'] ?? 'contains');
                if (!isset($modes[$mode])) $mode = 'contains';
                $words = [];
                foreach ((array) ($row['keywords'] ?? []) as $w) {
                    $w = trim(preg_replace('/\s+/u', ' ', (string) $w));
                    if ($w !== '' && mb_strlen($w) <= 80) $words[] = mb_strtolower($w);
                    if (count($words) >= 40) break;
                }
                $words = array_values(array_unique($words));
                $enabled = !empty($row['enabled']);
                if ($mode === 'any') {
                    if ($seenCatchAll) throw new DomainException('Only one reply can answer “anything else”. ' . $label . ' is the second.');
                    $seenCatchAll = true;
                    $words = [];
                } elseif ($enabled && !$words) {
                    throw new DomainException($label . ' needs at least one word to listen for.');
                }
                $title = trim((string) ($row['title'] ?? ''));
                // A channel post to forward first (2026-11-15) — with one, the reply's own words are optional.
                $forward = waizCardCleanForward($row['forward_link'] ?? '');
                if ($enabled && $title === '' && ($forward === '' || trim((string) ($row['body'] ?? '')) !== '')) {
                    throw new DomainException($label . ($forward === '' ? ' needs a title (or a channel post to forward) before it can be switched on.' : ' needs a title for its message, or clear the message to send only the channel post.'));
                }
                if (mb_strlen($title) > 160) throw new DomainException('Titles are at most 160 characters.');
                $body = trim((string) ($row['body'] ?? ''));
                if (mb_strlen($body) > 3000) throw new DomainException('Messages are at most 3000 characters.');
                $buttons = [];
                foreach ((array) ($row['buttons'] ?? []) as $b) {
                    $text = trim((string) ($b['text'] ?? ''));
                    if ($text === '') continue;
                    $type = (string) ($b['type'] ?? 'link');
                    if (!in_array($type, ['link', 'open_app', 'share_invite', 'forward', 'tutorial'], true)) $type = 'link';
                    if ($type === 'link' && !preg_match('~^https://~i', (string) ($b['url'] ?? ''))) throw new DomainException('A link button on ' . $label . ' needs an https:// address.');
                    $buttons[] = ['type' => $type, 'text' => mb_substr($text, 0, 64), 'url' => $type === 'link' ? (string) $b['url'] : '', 'target_app' => in_array($type, ['open_app', 'tutorial'], true) ? (string) ($b['target_app'] ?? '') : ''];
                    if (count($buttons) >= 8) break;
                }
                // Up to five images / videos — our own uploads only (2026-11-15). An older client sends just media_path.
                $given = $row['media'] ?? null;
                if (!is_array($given)) $given = trim((string) ($row['media_path'] ?? '')) !== '' ? [['path' => (string) $row['media_path'], 'type' => (string) ($row['media_type'] ?? 'image')]] : [];
                if (count($given) > StartCardService::MEDIA_MAX) throw new DomainException($label . ': add at most ' . StartCardService::MEDIA_MAX . ' images or videos.');
                $list = [];
                foreach ($given as $m) {
                    $path = ltrim((string) preg_replace('#^(\./|\.\./)+#', '', trim(str_replace('\\', '/', (string) ($m['path'] ?? '')))), '/');
                    if ($path === '' || in_array($path, array_column($list, 'path'), true)) continue;
                    // A live ranking picture (2026-11-29): drawn when the reply is sent (waizBotDeliverCard).
                    if (waizLiveMediaIs($path)) { $list[] = ['path' => $path, 'type' => 'image']; continue; }
                    if (str_contains($path, '..') || !preg_match('~^uploads/start-cards/[A-Za-z0-9_-]+\.(jpe?g|png|webp|gif|mp4|mov)$~iD', $path)) throw new DomainException($label . ': that media file is not one of this panel\'s uploads. Upload it again.');
                    $list[] = ['path' => $path, 'type' => preg_match('/\.(mp4|mov)$/i', $path) ? 'video' : 'image'];
                }
                $media = $list[0]['path'] ?? '';
                $mediaType = $list[0]['type'] ?? 'none';
                $args = [$label, $mode, implode("\n", $words), $title, $body, $media, $mediaType,
                         json_encode($list, JSON_UNESCAPED_SLASHES), $forward,
                         json_encode($buttons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), max(1, min(4, (int) ($row['button_columns'] ?? 1))), $i, $enabled ? 1 : 0];
                $id = (int) ($row['id'] ?? 0);
                if ($id > 0) {
                    $up->execute(array_merge($args, [$id, $bot]));
                } else {
                    $ins->execute(array_merge([$bot], $args));
                    $id = (int) $db->lastInsertId();
                }
                $keep[] = $id;
            }
            // A rule the operator removed on screen is removed here.
            $sql = 'DELETE FROM waiz_bot_auto_replies WHERE bot = ?' . ($keep ? ' AND id NOT IN (' . implode(',', array_fill(0, count($keep), '?')) . ')' : '');
            $db->prepare($sql)->execute(array_merge([$bot], $keep));
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['success' => true, 'message' => 'Auto-replies saved.', 'replies' => waizReplyList($bot)];
    }

    /** Normalised for matching: lower case, single spaces, no edge punctuation. */
    function waizReplyNormalize(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', trim(mb_strtolower($text)));
        return trim((string) preg_replace('/^[\p{P}\p{S}]+|[\p{P}\p{S}]+$/u', '', (string) $text));
    }

    /**
     * The first rule that answers this message, or null for silence.
     *
     * A single word must START a word in the message, never sit inside one:
     * "hi" does not fire on "this". A word of four letters or more may carry a
     * suffix, so "withdraw" also answers "withdrawal" and "withdrawing" — the
     * two mistakes that make an auto-responder feel broken, from both ends.
     */
    function waizReplyMatch(string $bot, string $text): ?array
    {
        $needle = waizReplyNormalize($text);
        if ($needle === '') return null;
        foreach (waizReplyList($bot) as $rule) {
            if (!$rule['enabled']) continue;
            if ($rule['match_mode'] === 'any') return $rule;
            foreach ($rule['keywords'] as $word) {
                $word = waizReplyNormalize($word);
                if ($word === '') continue;
                $hit = match ($rule['match_mode']) {
                    'exact'  => $needle === $word,
                    'starts' => str_starts_with($needle, $word),
                    default  => str_contains($word, ' ')
                        ? str_contains($needle, $word)
                        : preg_match('/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . (mb_strlen($word) >= 4 ? '[\p{L}]*' : '') . '(?![\p{L}\p{N}])/u', $needle) === 1,
                };
                if ($hit) return $rule;
            }
        }
        return null;
    }

    /** Telegram-ready card for one rule, with the member's own invite link. */
    function waizReplyPayload(array $rule, string $bot, string $firstName, string $startUrl, int $telegramId = 0): array
    {
        $esc = static fn($v) => str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], (string) $v);
        $tokens = ['{name}' => $esc($firstName ?: 'there'), '{start}' => $startUrl, '{date}' => waizTokenDate()];   // {date} "Aug 17, 2026" (2026-11-29)
        $title = trim((string) $rule['title']);
        $body = trim((string) $rule['body']);
        return [
            'text' => ($title !== '' ? '<b>' . strtr($esc($title), $tokens) . '</b>' : '')
                    . ($title !== '' && $body !== '' ? "\n\n" : '') . ($body !== '' ? strtr($esc($body), $tokens) : ''),
            'media' => (string) $rule['media_path'],
            'media_type' => (string) $rule['media_type'],
            'media_list' => $rule['media'] ?? [],
            'forward_link' => (string) ($rule['forward_link'] ?? ''),
            'keyboard' => StartCardService::keyboard($rule['buttons'], (int) $rule['button_columns'], 'reply', $startUrl, $telegramId, $bot),
        ];
    }

    /**
     * The webhook's entry point: answer a member's own words.
     * Returns true when something was sent.
     */
    /**
     * Once (owner, 2026-11-25): @waizearn_bot answers "how to earn" in private the way WAIZEARN CHAT does — "Which app?"
     * with PaldEarn, Hearnify and Learnify Tutorial buttons — ahead of its other replies. Later edits in Announcements ›
     * Auto-replies are kept (the reply is added once, never re-added).
     */
    function waizReplySeedHowToEarn(): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            StartCardService::ensureSchema();
            require_once __DIR__ . '/bot-tutorial-commands.php';
            $db = getDB();
            $have = $db->query("SELECT migration_key FROM waiz_code_migrations WHERE migration_key IN ('company_how_to_earn_v1', 'company_how_to_earn_v2')")->fetchAll(PDO::FETCH_COLUMN);
            if (count($have) === 2) return;
            waizReplyEnsureSchema($db);
            $mark = $db->prepare('INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES (?)');
            if (!in_array('company_how_to_earn_v1', $have, true)) {
                $mark->execute(['company_how_to_earn_v1']);
                if ($mark->rowCount() === 1) {
                    // v2 content (2026-11-25): more phrases, and "📚 Choose App Tutorial" under PaldEarn · Hearnify · Learnify.
                    $first = (int) $db->query("SELECT COALESCE(MIN(sort_order), 0) FROM waiz_bot_auto_replies WHERE bot = 'company'")->fetchColumn();
                    $db->prepare("INSERT INTO waiz_bot_auto_replies (bot, label, match_mode, keywords, title, body, media_path, media_type, media_json, forward_link, buttons_json, button_columns, sort_order, is_enabled)
                                  VALUES ('company', 'How to Earn', 'contains', ?, 'How to Earn', ?, '', 'none', NULL, '', ?, 3, ?, 1)")
                       ->execute([implode("\n", waizHowToEarnPhrases()), 'Which app? 👇', json_encode(waizTutorialAppButtons(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), max(-32000, $first - 1)]);
                }
            }
            // v2 (2026-11-25): a reply saved with the first version's phrases or buttons gets the new ones (an admin's own
            // changes are kept — waizHowToEarnUpgrade).
            if (!in_array('company_how_to_earn_v2', $have, true)) {
                $rules = $db->query("SELECT id, keywords, buttons_json FROM waiz_bot_auto_replies WHERE bot = 'company' AND label = 'How to Earn'")->fetchAll(PDO::FETCH_ASSOC);
                $save = $db->prepare('UPDATE waiz_bot_auto_replies SET keywords = ?, buttons_json = ? WHERE id = ?');
                foreach ($rules as $r) {
                    $buttons = json_decode((string) ($r['buttons_json'] ?? ''), true);
                    $up = waizHowToEarnUpgrade(explode("\n", (string) ($r['keywords'] ?? '')), is_array($buttons) ? $buttons : []);
                    if ($up) $save->execute([implode("\n", $up['keywords']), json_encode($up['buttons'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $r['id']]);
                }
                $mark->execute(['company_how_to_earn_v2']);
            }
        } catch (Throwable $e) { error_log('How to Earn auto-reply seed: ' . $e->getMessage()); }
    }

    function waizBotSendAutoReply(string $bot, int $chatId, string $text, string $firstName = '', int $telegramId = 0): bool
    {
        if ($bot === 'company') waizReplySeedHowToEarn();
        $rule = waizReplyMatch($bot, $text);
        if (!$rule) return false;
        $startUrl = function_exists('waizBotUserInviteLink') ? waizBotUserInviteLink($telegramId, $bot) : '';
        $card = waizReplyPayload($rule, $bot, $firstName, $startUrl, $telegramId);
        $sent = waizBotDeliverCard($bot, $chatId, $card['text'], $card['media'], $card['media_type'], $card['keyboard'], $card['media_list'], $card['forward_link']);
        if ($sent) {
            try {
                getDB()->prepare('UPDATE waiz_bot_auto_replies SET hits = hits + 1, last_hit_at = NOW(), last_text = ? WHERE id = ?')
                       ->execute([mb_substr(trim($text), 0, 190), (int) $rule['id']]);
            } catch (Throwable $e) { error_log('auto-reply hit: ' . $e->getMessage()); }
        }
        return $sent;
    }
}

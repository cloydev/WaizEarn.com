<?php
declare(strict_types=1);
/**
 * Group message log (owner, 2026-11-26: "admin can select whether it's General or a specific topic, like
 * https://t.me/waizearnchat/3866, https://t.me/waizearnchat/1").
 *
 * Telegram never tells a bot which topic an older message ID belongs to, so every supergroup message our bots see is
 * logged with its topic and time (waiz_bot_group_messages): members' posts as they arrive (learnify/bot_functions.php,
 * group branch) and the bots' own posts as they are sent (waizBotApiWithToken). A successful delete forgets the row.
 * "Wipe all messages" › General / one topic deletes exactly the logged IDs of that topic. Only 3 days are kept — a bot
 * cannot delete anything older than 48 hours anyway. Topic names come from Telegram's "topic created / edited" notices
 * (waiz_bot_group_topics). Nothing here throws into the caller.
 */
const WAIZ_GROUP_LOG_KEEP = 259200;      // 3 days
const WAIZ_GROUP_LOG_DELETABLE = 172200; // 48 hours less 10 minutes of slack: what a bot may still delete

function waizGroupLogSchema(): void
{
    static $done = false;
    if ($done) return;
    $db = getDB();
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_messages (
        chat_id BIGINT NOT NULL, message_id BIGINT NOT NULL, thread_id BIGINT NOT NULL DEFAULT 0, sent_at BIGINT NOT NULL,
        from_bot TINYINT(1) NOT NULL DEFAULT 0, PRIMARY KEY (chat_id, message_id), KEY idx_gm_thread (chat_id, thread_id, sent_at), KEY idx_gm_time (sent_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_topics (
        chat_id BIGINT NOT NULL, thread_id BIGINT NOT NULL, name VARCHAR(128) NOT NULL DEFAULT '', seen_at BIGINT NOT NULL,
        PRIMARY KEY (chat_id, thread_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // A topic's icon too (2026-11-26), so a reset ("Everything, any age") creates it again looking the same.
    $have = array_flip(array_map('strtolower', $db->query('SHOW COLUMNS FROM waiz_bot_group_topics')->fetchAll(PDO::FETCH_COLUMN)));
    if (!isset($have['icon_color'])) $db->exec('ALTER TABLE waiz_bot_group_topics ADD COLUMN icon_color INT NOT NULL DEFAULT 0');
    if (!isset($have['icon_emoji'])) $db->exec("ALTER TABLE waiz_bot_group_topics ADD COLUMN icon_emoji VARCHAR(64) NOT NULL DEFAULT ''");
    $done = true;
}

/** The topic a message belongs to: its topic id, or 0 for General (and for groups without topics). */
function waizGroupLogThread(array $message): int
{
    return !empty($message['is_topic_message']) ? max(0, (int) ($message['message_thread_id'] ?? 0)) : 0;
}

/** A member's (or a channel's, an admin's, another bot's) message arriving in a supergroup. */
function waizGroupLogIncoming(array $message, bool $edited = false): void
{
    $chat = (int) ($message['chat']['id'] ?? 0);
    $id = (int) ($message['message_id'] ?? 0);
    if ($edited || $id <= 0 || $chat > -1000000000000 || ($message['chat']['type'] ?? '') !== 'supergroup' || !function_exists('getDB')) return;
    try {
        waizGroupLogSchema();
        $db = getDB();
        $db->prepare('INSERT IGNORE INTO waiz_bot_group_messages (chat_id, message_id, thread_id, sent_at, from_bot) VALUES (?, ?, ?, ?, ?)')
           ->execute([$chat, $id, waizGroupLogThread($message), (int) ($message['date'] ?? 0) ?: time(), !empty($message['from']['is_bot']) ? 1 : 0]);
        // Topic names: a "topic created" notice is the topic's first message (its ID is the topic's); every message in a
        // topic replies to it, so names are learnt from ordinary traffic too. A rename ("topic edited") replaces the name.
        // $icon: [colour, custom emoji id] from a "created" notice; null keeps what is known.
        $topic = static function (int $thread, string $name, bool $rename, ?array $icon = null) use ($db, $chat): void {
            if ($thread <= 1 || $name === '') return;
            $db->prepare('INSERT INTO waiz_bot_group_topics (chat_id, thread_id, name, icon_color, icon_emoji, seen_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE '
                . ($rename ? 'name = VALUES(name), ' : '') . ($icon !== null ? 'icon_color = VALUES(icon_color), icon_emoji = VALUES(icon_emoji), ' : '') . 'seen_at = VALUES(seen_at)')
               ->execute([$chat, $thread, mb_substr($name, 0, 128), (int) ($icon[0] ?? 0), mb_substr((string) ($icon[1] ?? ''), 0, 64), time()]);
        };
        $made = (array) ($message['forum_topic_created'] ?? []);
        if (!empty($made['name'])) $topic((int) ($message['message_thread_id'] ?? $id), (string) $made['name'], true, [(int) ($made['icon_color'] ?? 0), (string) ($made['icon_custom_emoji_id'] ?? '')]);
        $edit = (array) ($message['forum_topic_edited'] ?? []);
        if (!empty($edit['name'])) $topic(waizGroupLogThread($message), (string) $edit['name'], true);
        if (array_key_exists('icon_custom_emoji_id', $edit) && waizGroupLogThread($message) > 1) {   // '' = icon removed
            $db->prepare('UPDATE waiz_bot_group_topics SET icon_emoji = ? WHERE chat_id = ? AND thread_id = ?')->execute([mb_substr((string) $edit['icon_custom_emoji_id'], 0, 64), $chat, waizGroupLogThread($message)]);
        }
        $root = (array) ($message['reply_to_message'] ?? []);
        $rootMade = (array) ($root['forum_topic_created'] ?? []);
        if (!empty($rootMade['name'])) $topic((int) ($root['message_id'] ?? 0), (string) $rootMade['name'], false, [(int) ($rootMade['icon_color'] ?? 0), (string) ($rootMade['icon_custom_emoji_id'] ?? '')]);
    } catch (Throwable $e) { error_log('Group message log: ' . $e->getMessage()); }
}

/**
 * After a successful Bot API call (waizBotApiWithToken): log what one of our bots posted in a supergroup, forget what it
 * deleted. Runs no DDL (a caller may be inside a transaction): before the table exists nothing is logged.
 */
function waizGroupLogApi(string $method, array $payload, mixed $result): void
{
    $chat = (int) ($payload['chat_id'] ?? 0);
    if ($chat > -1000000000000 || !function_exists('getDB')) return;
    try {
        $db = getDB();
        if ($method === 'deleteMessage' || $method === 'deleteMessages') {
            $ids = $method === 'deleteMessage' ? [(int) ($payload['message_id'] ?? 0)] : array_map('intval', (array) ($payload['message_ids'] ?? []));
            $ids = array_values(array_filter($ids, static fn(int $i): bool => $i > 0));
            if ($ids) $db->prepare('DELETE FROM waiz_bot_group_messages WHERE chat_id = ? AND message_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')')->execute(array_merge([$chat], $ids));
            return;
        }
        $rows = [];
        $messages = is_array($result) && array_is_list($result) ? $result : [$result];   // albums / copyMessages: a list
        foreach ($messages as $m) {
            if (!is_array($m) || empty($m['message_id'])) continue;
            // A Message says its own topic; a bare MessageId (copyMessage) takes the topic it was sent to.
            $thread = isset($m['chat']) ? waizGroupLogThread($m) : max(0, (int) ($payload['message_thread_id'] ?? 0));
            $rows[] = [$chat, (int) $m['message_id'], $thread, (int) ($m['date'] ?? 0) ?: time()];
        }
        if (!$rows) return;
        $q = $db->prepare('INSERT IGNORE INTO waiz_bot_group_messages (chat_id, message_id, thread_id, sent_at, from_bot) VALUES (?, ?, ?, ?, 1)');
        foreach ($rows as $r) $q->execute($r);
    } catch (Throwable $e) {}   // no table yet: the whole-group wipe still covers these messages
}

/** Forget rows older than 3 days (the scheduler). */
function waizGroupLogPrune(int $limit = 5000): int
{
    try {
        waizGroupLogSchema();
        $q = getDB()->prepare('DELETE FROM waiz_bot_group_messages WHERE sent_at < ? LIMIT ' . max(1, min(50000, $limit)));
        $q->execute([time() - WAIZ_GROUP_LOG_KEEP]);
        return $q->rowCount();
    } catch (Throwable $e) { error_log('Group message log prune: ' . $e->getMessage()); return 0; }
}

/**
 * A topic link of THIS chat → its topic (0 = General): https://t.me/<username>/<topic>, t.me/c/<internal id>/<topic>, or a
 * message inside a topic (…/<topic>/<message>). /1 is General. null when the link is not a topic of this chat.
 */
function waizGroupTopicFromLink(string $link, int $chat, string $username): ?int
{
    $link = trim($link);
    if (preg_match('#^(?:https?://)?t\.me/c/(\d{5,15})/(\d{1,10})(?:/\d{1,10})?/?$#iD', $link, $m)) {
        if ('-100' . $m[1] !== (string) $chat) return null;
    } elseif (preg_match('#^(?:https?://)?t\.me/([A-Za-z][A-Za-z0-9_]{4,31})/(\d{1,10})(?:/\d{1,10})?/?$#iD', $link, $m)) {
        if ($username === '' || strcasecmp($m[1], ltrim($username, '@')) !== 0) return null;
    } else return null;
    $t = (int) $m[2];
    return $t <= 1 ? 0 : $t;
}

/**
 * What can be wiped in one chat: General and every topic we know — logged topics, named topics, and the language-chat
 * links saved in Dashboard › Destinations that point into this chat — each with how many logged messages a bot may still
 * delete (recent) and how many are older (Telegram keeps those). since = the oldest logged message (coverage).
 */
function waizGroupLogTargets(int $chat, string $username = ''): array
{
    waizGroupLogSchema();
    $db = getDB();
    $cut = time() - WAIZ_GROUP_LOG_DELETABLE;
    $q = $db->prepare('SELECT thread_id, SUM(sent_at >= ?) AS recent, SUM(sent_at < ?) AS older, MIN(sent_at) AS first FROM waiz_bot_group_messages WHERE chat_id = ? GROUP BY thread_id');
    $q->execute([$cut, $cut, $chat]);
    $counts = []; $since = 0;
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $counts[(int) $r['thread_id']] = ['recent' => (int) $r['recent'], 'older' => (int) $r['older']];
        $since = $since === 0 ? (int) $r['first'] : min($since, (int) $r['first']);
    }
    $q = $db->prepare('SELECT thread_id, name, icon_color, icon_emoji FROM waiz_bot_group_topics WHERE chat_id = ?');
    $q->execute([$chat]);
    $names = []; $icons = [];
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $names[(int) $r['thread_id']] = (string) $r['name']; $icons[(int) $r['thread_id']] = [(int) $r['icon_color'], (string) $r['icon_emoji']]; }
    $labels = [];
    try {
        require_once __DIR__ . '/social-membership.php';
        foreach (WaizSocial::chatLanguages() as $c) {
            $t = waizGroupTopicFromLink((string) $c['url'], $chat, $username);
            if ($t !== null && $t > 0) $labels[$t] = trim((string) $c['flag'] . ' ' . (string) $c['name']);
        }
    } catch (Throwable $e) {}
    $topics = [];
    foreach (array_unique(array_merge(array_keys($counts), array_map('intval', array_keys($names)), array_keys($labels))) as $t) {
        $t = (int) $t;
        if ($t <= 0) continue;
        // topic_name = the name Telegram showed us (needed to create the topic again after a reset); '' = not seen yet.
        $topics[] = ['thread_id' => $t, 'name' => $labels[$t] ?? ($names[$t] ?? 'Topic ' . $t), 'topic_name' => $names[$t] ?? '',
            'icon_color' => $icons[$t][0] ?? 0, 'icon_emoji' => $icons[$t][1] ?? '',
            'link' => $username !== '' ? 'https://t.me/' . ltrim($username, '@') . '/' . $t : '',
            'recent' => $counts[$t]['recent'] ?? 0, 'older' => $counts[$t]['older'] ?? 0];
    }
    usort($topics, static fn(array $a, array $b): int => [$b['recent'], $a['thread_id']] <=> [$a['recent'], $b['thread_id']]);
    return ['general' => ['recent' => $counts[0]['recent'] ?? 0, 'older' => $counts[0]['older'] ?? 0], 'topics' => $topics, 'since' => $since,
        'complete' => $since > 0 && $since <= $cut, 'username' => ltrim($username, '@')];
}

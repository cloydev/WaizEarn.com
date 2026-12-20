<?php
declare(strict_types=1);
/**
 * Waiz Chat — the WaizEarn Chat rooms, live inside Learnify, Hearnify and Pald Earn (owner, 2026-11-27: "a Chat button
 * inside learnify, hearnify, paldearn app … user can choose language then it open lively inside the app group chat
 * waizearnchat/1 or what topic is their local language … user can send a message while inside the app … when user choose
 * a language it will be the default chat … open other chat … it will be default").
 *
 * Rooms: the language chats of Dashboard › Announcements › Destinations › "Join a Chat · language chats"
 * (WaizSocial::chatLanguages). A link into the WaizEarn Chat (@waizearnchat) is a live room: its General (t.me/waizearnchat
 * or …/1 — announcements, read-only as in Telegram) or a language topic (t.me/waizearnchat/3866). A link to any other
 * chat is listed and opens in Telegram.
 *
 * Live: @waizearn_bot, an admin there, sees every message. Each person's message (text, or a short label for a photo,
 * sticker, voice …) is kept in waiz_chat_feed — the last WAIZ_CHAT_KEEP of a room, WAIZ_CHAT_MAX_AGE at most — and a small
 * snapshot file per room is rewritten on every change, so the apps' polling never opens the database. A message one of our
 * bots deletes (moderation, wipes, a topic reset) leaves the feed at once (waizChatApiForget, from waizBotApiWithToken).
 *
 * Send: Telegram lets no app post AS a person, so @waizearn_bot posts the member's words under their name ("💬 Name ·
 * Learnify") in their room — only after the group's own rules: members only (never banned or muted), no links or outside
 * @usernames, no commands, the group's blocked words, one message per WAIZ_CHAT_USER_GAP seconds and WAIZ_CHAT_USER_MINUTE
 * a minute, and WAIZ_CHAT_ROOM_MINUTE a minute for all rooms together (Telegram lets a bot post about 20 messages a minute
 * in one group, and its other answers need room too).
 *
 * Default room: waiz_chat_prefs, one per Telegram account — the same in all three apps.
 */
require_once __DIR__ . '/social-membership.php';

if (!defined('WAIZ_CHAT_ID')) define('WAIZ_CHAT_ID', -1004416172735);         // @waizearnchat (WaizSocial::MAIN_CHAT)
if (!defined('WAIZ_CHAT_USERNAME')) define('WAIZ_CHAT_USERNAME', 'waizearnchat');
if (!defined('WAIZ_CHAT_KEEP')) define('WAIZ_CHAT_KEEP', 200);                 // messages kept per room
if (!defined('WAIZ_CHAT_SHOW')) define('WAIZ_CHAT_SHOW', 60);                  // messages a room shows
if (!defined('WAIZ_CHAT_MAX_AGE')) define('WAIZ_CHAT_MAX_AGE', 7 * 86400);
if (!defined('WAIZ_CHAT_TEXT_MAX')) define('WAIZ_CHAT_TEXT_MAX', 500);         // what one message from the app may hold
if (!defined('WAIZ_CHAT_USER_GAP')) define('WAIZ_CHAT_USER_GAP', 8);           // seconds between one person's messages
if (!defined('WAIZ_CHAT_USER_MINUTE')) define('WAIZ_CHAT_USER_MINUTE', 5);     // one person's messages a minute
if (!defined('WAIZ_CHAT_ROOM_MINUTE')) define('WAIZ_CHAT_ROOM_MINUTE', 12);    // app messages a minute, all rooms together
if (!defined('WAIZ_CHAT_APPS')) define('WAIZ_CHAT_APPS', ['learnify' => 'Learnify', 'hearnify' => 'Hearnify', 'paldearn' => 'Pald Earn']);

/** Tables (CREATE … IF NOT EXISTS, once per install: a marker file). Never call inside a transaction. */
function waizChatSchema(): void
{
    static $done = false;
    if ($done) return;
    $marker = waizChatFile('schema-v1', 'ok');
    if (is_file($marker)) { $done = true; return; }
    $db = getDB();
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_chat_feed (
        chat_id BIGINT NOT NULL, message_id BIGINT NOT NULL, thread_id BIGINT NOT NULL DEFAULT 0,
        from_id BIGINT NOT NULL DEFAULT 0, from_name VARCHAR(80) NOT NULL DEFAULT '',
        origin_tg BIGINT NOT NULL DEFAULT 0, via_app VARCHAR(16) NOT NULL DEFAULT '',
        kind VARCHAR(12) NOT NULL DEFAULT 'text', body VARCHAR(1200) NOT NULL DEFAULT '',
        reply_to BIGINT NOT NULL DEFAULT 0, reply_name VARCHAR(80) NOT NULL DEFAULT '', reply_kind VARCHAR(12) NOT NULL DEFAULT '',
        reply_text VARCHAR(160) NOT NULL DEFAULT '', sent_at INT UNSIGNED NOT NULL, edited_at INT UNSIGNED NOT NULL DEFAULT 0,
        PRIMARY KEY (chat_id, message_id), KEY idx_chat_room (chat_id, thread_id, message_id),
        KEY idx_chat_origin (origin_tg, sent_at), KEY idx_chat_sent (chat_id, sent_at)) $t");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_chat_prefs (
        telegram_id BIGINT NOT NULL PRIMARY KEY, thread_id BIGINT NULL, member_status VARCHAR(12) NOT NULL DEFAULT '',
        member_checked INT UNSIGNED NOT NULL DEFAULT 0, updated_at INT UNSIGNED NOT NULL DEFAULT 0) $t");
    @file_put_contents($marker, (string) time());
    $done = true;
}

/** Snapshots, the room index and the schema marker: one folder that the website and the scheduler (command line) both see —
    a system temp folder can differ between the two, and a wipe run by the scheduler must update what the apps read. On the
    host: protected/chat-cache. On a development computer: htdocs/waiz-data/chat-cache (beside the site, never uploaded).
    One set of files per installation. */
function waizChatFile(string $name, string $ext = 'json'): string
{
    static $dir = null, $key = null;
    if ($dir === null) {
        $outside = dirname(__DIR__, 2) . '/waiz-data';
        $dir = (@is_dir($outside) ? $outside : dirname(__DIR__) . '/protected') . '/chat-cache';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $key = substr(hash('sha256', __DIR__), 0, 12);
    }
    return $dir . '/waiz-chat-' . $key . '-' . preg_replace('/[^a-z0-9-]/i', '', $name) . '.' . $ext;
}

function waizChatWriteJson(string $file, array $data): bool
{
    $tmp = $file . '.' . getmypid() . '.' . bin2hex(random_bytes(3)) . '.tmp';
    if (@file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === false) return false;
    if (@rename($tmp, $file)) return true;
    @unlink($tmp);
    return false;
}

/** A person, as the apps tell them apart (mine / not mine, the avatar colour) without seeing anyone's Telegram id. */
function waizChatHash(int $id): string
{
    $salt = defined('WAIZ_TG_WEBHOOK_SECRET') ? (string) WAIZ_TG_WEBHOOK_SECRET : '';
    return substr(hash_hmac('sha256', (string) $id, 'waiz-chat|' . $salt . '|' . __DIR__), 0, 12);
}

/** Plain text: no control characters or direction overrides (emoji joiners stay), at most two empty lines in a row,
    trimmed, at most $max characters. */
function waizChatClean(string $s, int $max): string
{
    $s = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $s);
    $s = (string) preg_replace('/(?!\n)[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $s);
    $s = trim((string) preg_replace("/\n{3,}/", "\n\n", $s));
    return mb_substr($s, 0, $max);
}

/** Who wrote it: a person's name, or the channel / anonymous admin's title. */
function waizChatName(array $message): string
{
    if (!empty($message['sender_chat'])) return mb_substr(trim((string) ($message['sender_chat']['title'] ?? '')), 0, 60) ?: 'Admin';
    $f = (array) ($message['from'] ?? []);
    $n = trim(trim((string) ($f['first_name'] ?? '')) . ' ' . trim((string) ($f['last_name'] ?? '')));
    if ($n === '' && !empty($f['username'])) $n = '@' . $f['username'];
    return mb_substr($n !== '' ? $n : 'Member', 0, 60);
}

/** [kind, text] of a message, or null for what is not conversation (joins, leaves, topic notices, pins …). */
function waizChatContent(array $m): ?array
{
    if (isset($m['text'])) return ['text', (string) $m['text']];
    $caption = (string) ($m['caption'] ?? '');
    // animation before document: a GIF carries both fields.
    foreach (['photo' => 'photo', 'animation' => 'gif', 'video' => 'video', 'video_note' => 'round', 'voice' => 'voice', 'audio' => 'audio',
              'sticker' => 'sticker', 'document' => 'file', 'poll' => 'poll', 'venue' => 'location', 'location' => 'location',
              'contact' => 'contact', 'dice' => 'dice', 'story' => 'story', 'game' => 'game'] as $field => $kind) {
        if (!isset($m[$field])) continue;
        $text = match ($field) {
            'sticker' => (string) ($m['sticker']['emoji'] ?? ''),
            'poll' => (string) ($m['poll']['question'] ?? ''),
            'dice' => (string) ($m['dice']['emoji'] ?? '🎲'),
            'venue' => (string) ($m['venue']['title'] ?? ''),
            'contact' => trim((string) ($m['contact']['first_name'] ?? '')),
            'game' => (string) ($m['game']['title'] ?? ''),
            default => $caption,
        };
        return [$kind, $text];
    }
    return null;
}

/** [reply_to, name, kind, text] of the message this one answers (none for the topic's own first message). */
function waizChatReply(array $message, int $thread): array
{
    $r = is_array($message['reply_to_message'] ?? null) ? $message['reply_to_message'] : [];
    $rid = (int) ($r['message_id'] ?? 0);
    if ($rid <= 0 || $rid === $thread || isset($r['forum_topic_created'])) return [0, '', '', ''];
    try {
        $q = getDB()->prepare('SELECT from_name, kind, body FROM waiz_chat_feed WHERE chat_id = ? AND message_id = ?');
        $q->execute([WAIZ_CHAT_ID, $rid]);
        // A message the app sent is the bot's in Telegram; the feed knows whose words they were.
        if ($row = $q->fetch(PDO::FETCH_ASSOC)) return [$rid, (string) $row['from_name'], (string) $row['kind'], mb_substr((string) $row['body'], 0, 150)];
    } catch (Throwable $e) {}
    $c = waizChatContent($r);
    return [$rid, waizChatName($r), $c[0] ?? 'text', $c ? mb_substr(waizChatClean($c[1], 150), 0, 150) : ''];
}

/** The group branch of the webhook (learnify/bot_functions.php): one message of the WaizEarn Chat, new or edited. Never
    throws, so moderation always runs after it. */
function waizChatRecordIncoming(array $message, bool $edited = false): void
{
    try {
        $id = (int) ($message['message_id'] ?? 0);
        if ((int) ($message['chat']['id'] ?? 0) !== WAIZ_CHAT_ID || $id <= 0 || !function_exists('getDB')) return;
        $from = is_array($message['from'] ?? null) ? $message['from'] : [];
        // Bots are not people: what the app sends through @waizearn_bot is kept when it is sent.
        if (!empty($from['is_bot']) && empty($message['sender_chat'])) return;
        $content = waizChatContent($message);
        if ($content === null) return;
        [$kind, $text] = $content;
        $text = waizChatClean($text, 1000);
        if ($kind === 'text' && ($text === '' || $text[0] === '/')) return;   // commands are not conversation
        waizChatSchema();
        $db = getDB();
        $thread = !empty($message['is_topic_message']) ? max(0, (int) ($message['message_thread_id'] ?? 0)) : 0;
        if ($edited) {
            $q = $db->prepare('UPDATE waiz_chat_feed SET kind = ?, body = ?, edited_at = ? WHERE chat_id = ? AND message_id = ? AND origin_tg = 0');
            $q->execute([$kind, $text, time(), WAIZ_CHAT_ID, $id]);
            if ($q->rowCount() > 0) waizChatSnapshotWrite($thread);
            return;
        }
        [$replyTo, $replyName, $replyKind, $replyText] = waizChatReply($message, $thread);
        $sender = !empty($message['sender_chat']) ? (int) ($message['sender_chat']['id'] ?? 0) : (int) ($from['id'] ?? 0);
        $ins = $db->prepare('INSERT IGNORE INTO waiz_chat_feed (chat_id, message_id, thread_id, from_id, from_name, kind, body, reply_to, reply_name, reply_kind, reply_text, sent_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $ins->execute([WAIZ_CHAT_ID, $id, $thread, $sender, waizChatName($message), $kind, $text, $replyTo, $replyName, $replyKind, $replyText, (int) ($message['date'] ?? time())]);
        if ($ins->rowCount() < 1) return;   // Telegram sent the same update twice
        waizChatPrune($thread);
        waizChatSnapshotWrite($thread);
    } catch (Throwable $e) { error_log('Waiz Chat record: ' . $e->getMessage()); }
}

/** Now and then: drop what is older than WAIZ_CHAT_MAX_AGE, and what is beyond WAIZ_CHAT_KEEP in this room. */
function waizChatPrune(int $thread, bool $always = false): void
{
    if (!$always && random_int(1, 25) !== 1) return;
    $db = getDB();
    $db->prepare('DELETE FROM waiz_chat_feed WHERE chat_id = ? AND sent_at < ? LIMIT 500')->execute([WAIZ_CHAT_ID, time() - WAIZ_CHAT_MAX_AGE]);
    $q = $db->prepare('SELECT message_id FROM waiz_chat_feed WHERE chat_id = ? AND thread_id = ? ORDER BY message_id DESC LIMIT 1 OFFSET ' . (int) WAIZ_CHAT_KEEP);
    $q->execute([WAIZ_CHAT_ID, $thread]);
    $cut = (int) $q->fetchColumn();
    if ($cut > 0) $db->prepare('DELETE FROM waiz_chat_feed WHERE chat_id = ? AND thread_id = ? AND message_id <= ? LIMIT 1000')->execute([WAIZ_CHAT_ID, $thread, $cut]);
}

/** One stored message as the apps receive it (no Telegram ids). */
function waizChatPublic(array $r): array
{
    $origin = (int) $r['origin_tg'];
    return ['id' => (int) $r['message_id'], 'h' => waizChatHash($origin > 0 ? $origin : (int) $r['from_id']), 'n' => (string) $r['from_name'],
        'a' => (string) $r['via_app'], 'k' => (string) $r['kind'], 't' => (string) $r['body'], 'at' => (int) $r['sent_at'], 'e' => (int) $r['edited_at'] > 0 ? 1 : 0,
        'r' => (int) $r['reply_to'] > 0 ? ['id' => (int) $r['reply_to'], 'n' => (string) $r['reply_name'], 'k' => (string) $r['reply_kind'], 't' => (string) $r['reply_text']] : null];
}

/** Rewrite a room's snapshot (its last WAIZ_CHAT_SHOW messages) and the room index. One writer per room at a time, so a
    slower writer can never put back an older list; the version only grows. */
function waizChatSnapshotWrite(int $thread): array
{
    $lock = @fopen(waizChatFile('room-' . $thread, 'lock'), 'c');
    if ($lock) @flock($lock, LOCK_EX);
    try {
        $q = getDB()->prepare('SELECT * FROM waiz_chat_feed WHERE chat_id = ? AND thread_id = ? AND sent_at >= ? ORDER BY message_id DESC LIMIT ' . (int) WAIZ_CHAT_SHOW);
        $q->execute([WAIZ_CHAT_ID, $thread, time() - WAIZ_CHAT_MAX_AGE]);
        $rows = array_reverse($q->fetchAll(PDO::FETCH_ASSOC));
        $last = $rows ? $rows[count($rows) - 1] : null;
        $v = max((int) round(microtime(true) * 1000), (int) (waizChatIndex()[(string) $thread]['v'] ?? 0) + 1);
        $snap = ['v' => $v, 'thread' => $thread, 'messages' => array_map('waizChatPublic', $rows),
                 'last' => $last ? ['id' => (int) $last['message_id'], 'at' => (int) $last['sent_at']] : null];
        waizChatWriteJson(waizChatFile('room-' . $thread), $snap);
        waizChatIndexSet($thread, $snap['last'], $v);
        return $snap;
    } finally {
        if ($lock) { @flock($lock, LOCK_UN); @fclose($lock); }
    }
}

/** A room's snapshot: the file, or rebuilt from the database when the temp folder was cleared. */
function waizChatSnapshot(int $thread): array
{
    $raw = @file_get_contents(waizChatFile('room-' . $thread));
    $snap = is_string($raw) ? json_decode($raw, true) : null;
    if (is_array($snap) && isset($snap['v'], $snap['messages'])) return $snap;
    try { waizChatSchema(); return waizChatSnapshotWrite($thread); }
    catch (Throwable $e) { error_log('Waiz Chat snapshot: ' . $e->getMessage()); return ['v' => 0, 'thread' => $thread, 'messages' => [], 'last' => null]; }
}

/** Every room's last message, in one small file (the chat button's "new messages" dot reads it). */
function waizChatIndexSet(int $thread, ?array $last, int $v): void
{
    $h = @fopen(waizChatFile('index'), 'c+');
    if (!$h) return;
    if (@flock($h, LOCK_EX)) {
        $idx = json_decode((string) stream_get_contents($h), true);
        $idx = is_array($idx) ? $idx : [];
        $idx[(string) $thread] = ['id' => (int) ($last['id'] ?? 0), 'at' => (int) ($last['at'] ?? 0), 'v' => $v];
        rewind($h); ftruncate($h, 0); fwrite($h, (string) json_encode($idx)); fflush($h);
        flock($h, LOCK_UN);
    }
    fclose($h);
}

function waizChatIndex(): array
{
    $idx = json_decode((string) @file_get_contents(waizChatFile('index')), true);
    return is_array($idx) ? $idx : [];
}

/** From waizBotApiWithToken, after Telegram said yes: a deleted message (or a whole deleted topic) leaves the feed. No DDL
    (the caller may be inside a transaction); never throws. */
function waizChatApiForget(string $method, array $payload): void
{
    try {
        if ((int) ($payload['chat_id'] ?? 0) !== WAIZ_CHAT_ID || !function_exists('getDB')) return;
        if ($method === 'deleteForumTopic') { waizChatForgetThread((int) ($payload['message_thread_id'] ?? 0)); return; }
        waizChatForget($method === 'deleteMessages' ? (array) ($payload['message_ids'] ?? []) : [(int) ($payload['message_id'] ?? 0)]);
    } catch (Throwable $e) { error_log('Waiz Chat forget: ' . $e->getMessage()); }
}

function waizChatForget(array $ids): void
{
    $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), static fn(int $i): bool => $i > 0));
    if (!$ids) return;
    $db = getDB();
    $in = implode(',', $ids);
    $threads = $db->query('SELECT DISTINCT thread_id FROM waiz_chat_feed WHERE chat_id = ' . (int) WAIZ_CHAT_ID . " AND message_id IN ($in)")->fetchAll(PDO::FETCH_COLUMN);
    if (!$threads) return;
    $db->exec('DELETE FROM waiz_chat_feed WHERE chat_id = ' . (int) WAIZ_CHAT_ID . " AND message_id IN ($in)");
    foreach ($threads as $thread) waizChatSnapshotWrite((int) $thread);
}

/** A topic that was deleted (Wipe all messages › Everything): all of its messages go. General is never deleted. */
function waizChatForgetThread(int $thread): void
{
    if ($thread <= 1) return;
    getDB()->prepare('DELETE FROM waiz_chat_feed WHERE chat_id = ? AND thread_id = ?')->execute([WAIZ_CHAT_ID, $thread]);
    waizChatSnapshotWrite($thread);
}

/** The room of a link: 0 = General of the WaizEarn Chat, a topic number, or null (another chat). */
function waizChatThreadOfLink(string $url): ?int
{
    $url = trim($url);
    if (preg_match('#^https?://t\.me/' . WAIZ_CHAT_USERNAME . '/?$#iD', $url)) return 0;
    if (!function_exists('waizGroupTopicFromLink')) require_once __DIR__ . '/bot-group-messages.php';
    return waizGroupTopicFromLink($url, WAIZ_CHAT_ID, WAIZ_CHAT_USERNAME);
}

/** The rooms, in the dashboard's order: [key, flag, name, sub, url, thread (-1 = another chat), live, readonly]. */
function waizChatRooms(): array
{
    $out = [];
    $seen = [];
    foreach (WaizSocial::chatLanguages() as $c) {
        $url = (string) ($c['url'] ?? '');
        if (!preg_match('#^https://t\.me/#', $url)) continue;
        $thread = waizChatThreadOfLink($url);
        // Two languages on one topic: the first names it.
        if ($thread !== null) { if (isset($seen[$thread])) continue; $seen[$thread] = true; }
        $out[] = ['key' => (string) $c['key'], 'flag' => (string) $c['flag'], 'name' => (string) $c['name'], 'sub' => (string) $c['sub'], 'url' => $url,
                  'thread' => $thread ?? -1, 'live' => $thread !== null, 'readonly' => $thread === 0];
    }
    return $out;
}

function waizChatPref(int $tg): ?int
{
    $q = getDB()->prepare('SELECT thread_id FROM waiz_chat_prefs WHERE telegram_id = ?');
    $q->execute([$tg]);
    $v = $q->fetchColumn();
    return $v === false || $v === null ? null : (int) $v;
}

function waizChatSetPref(int $tg, int $thread): void
{
    getDB()->prepare('INSERT INTO waiz_chat_prefs (telegram_id, thread_id, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE thread_id = VALUES(thread_id), updated_at = VALUES(updated_at)')
        ->execute([$tg, $thread, time()]);
}

/** The room this person opens: the one they chose last; else the language they picked in Join to continue ($hint, a
    language key), else the first room people can write in. */
function waizChatDefault(int $tg, array $rooms, string $hint = ''): int
{
    $live = array_values(array_filter($rooms, static fn(array $r): bool => $r['live']));
    if (!$live) return -1;
    $pref = $tg > 0 ? waizChatPref($tg) : null;
    foreach ($live as $r) if ($pref !== null && $r['thread'] === $pref) return $pref;
    foreach ($live as $r) if ($hint !== '' && $r['key'] === $hint) return $r['thread'];
    foreach ($live as $r) if (!$r['readonly']) return $r['thread'];
    return $live[0]['thread'];
}

/** May this person write in the WaizEarn Chat? member | left | banned | muted | unknown (Telegram did not answer).
    Asked again after a minute, so a ban or a mute counts at once. */
function waizChatMember(int $tg, bool $fresh = false): string
{
    $db = getDB();
    $q = $db->prepare('SELECT member_status, member_checked FROM waiz_chat_prefs WHERE telegram_id = ?');
    $q->execute([$tg]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    if (!$fresh && $row && $row['member_status'] !== '' && (int) $row['member_checked'] > time() - 60) return (string) $row['member_status'];
    $m = waizBotApiFor('company', 'getChatMember', ['chat_id' => WAIZ_CHAT_ID, 'user_id' => $tg], 5);
    if (!is_array($m) || !isset($m['status'])) return 'unknown';
    $status = match ((string) $m['status']) {
        'creator', 'administrator', 'member' => 'member',
        'restricted' => empty($m['is_member']) ? 'left' : (!empty($m['can_send_messages']) ? 'member' : 'muted'),
        'kicked' => 'banned',
        default => 'left',
    };
    $db->prepare('INSERT INTO waiz_chat_prefs (telegram_id, member_status, member_checked, updated_at) VALUES (?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE member_status = VALUES(member_status), member_checked = VALUES(member_checked)')
        ->execute([$tg, $status, time(), time()]);
    return $status;
}

/**
 * Send from the app: @waizearn_bot posts "💬 Name · App" and the words in the room, as a reply when one was chosen.
 * $user = the verified Telegram user (launch data). Returns ['ok' => true, 'message' => …] or ['ok' => false, 'code', 'msg'
 * (+ 'retry' seconds, + 'url' to join)]. $simulate (the local demo player only — chat-room.php): every rule is checked,
 * but nothing is sent to Telegram; the message is kept in the local feed so the screen can be tried and recorded.
 */
function waizChatSend(array $user, int $thread, string $text, int $replyTo, string $app, bool $simulate = false): array
{
    $tg = (int) ($user['id'] ?? 0);
    $fail = static fn(string $code, string $msg, array $more = []): array => ['ok' => false, 'code' => $code, 'msg' => $msg] + $more;
    if ($tg <= 0) return $fail('auth', 'Open the app from Telegram to chat.');
    $room = null;
    foreach (waizChatRooms() as $r) if ($r['live'] && $r['thread'] === $thread) $room = $r;
    if (!$room) return $fail('room', 'This chat room is not available. Choose another one.');
    if ($room['readonly']) return $fail('readonly', 'Only admins post here. Choose a language room to chat.');
    $text = waizChatClean($text, WAIZ_CHAT_TEXT_MAX + 1);
    if ($text === '') return $fail('empty', 'Write a message first.');
    if (mb_strlen($text) > WAIZ_CHAT_TEXT_MAX) return $fail('long', 'Keep it under ' . WAIZ_CHAT_TEXT_MAX . ' characters.');
    if ($text[0] === '/') return $fail('command', 'Commands do not work from here.');
    require_once __DIR__ . '/bot-moderation.php';
    // The group's rules for members: no links or outside @usernames (our own bots and chats are fine), its blocked words.
    if (waizModerationHasOutsideLink(['text' => $text])) return $fail('link', 'Links and @usernames cannot be sent from the app.');
    try {
        require_once __DIR__ . '/bot-groups.php';
        $settings = waizGroupSettings(WAIZ_CHAT_ID, 'company');
        if (!empty($settings['auto_delete_words']) && waizModerationHasWord(['text' => $text], (string) ($settings['blocked_words'] ?? waizModerationDefaultWords())))
            return $fail('words', 'This chat does not allow some words in that message.');
    } catch (Throwable $e) { error_log('Waiz Chat rules: ' . $e->getMessage()); }
    waizChatSchema();
    $db = getDB();
    $now = time();
    $q = $db->prepare('SELECT COUNT(*) AS n, COALESCE(MAX(sent_at), 0) AS last FROM waiz_chat_feed WHERE origin_tg = ? AND sent_at >= ?');
    $q->execute([$tg, $now - 60]);
    $mine = $q->fetch(PDO::FETCH_ASSOC);
    $wait = (int) $mine['last'] + WAIZ_CHAT_USER_GAP - $now;
    if ($wait > 0) return $fail('slow', 'Wait a moment before your next message.', ['retry' => $wait]);
    if ((int) $mine['n'] >= WAIZ_CHAT_USER_MINUTE) return $fail('slow', 'Wait a moment before your next message.', ['retry' => 30]);
    $q = $db->prepare('SELECT body FROM waiz_chat_feed WHERE origin_tg = ? AND sent_at >= ? ORDER BY sent_at DESC LIMIT 1');
    $q->execute([$tg, $now - 120]);
    $previous = $q->fetchColumn();
    if ($previous !== false && mb_strtolower(trim((string) $previous)) === mb_strtolower($text)) return $fail('same', 'You just sent that.');
    $q = $db->prepare('SELECT COUNT(*) FROM waiz_chat_feed WHERE chat_id = ? AND origin_tg > 0 AND sent_at >= ?');
    $q->execute([WAIZ_CHAT_ID, $now - 60]);
    if ((int) $q->fetchColumn() >= WAIZ_CHAT_ROOM_MINUTE) return $fail('busy', 'The chat is busy. Try again in a few seconds, or open it in Telegram.', ['retry' => 10]);
    if (!$simulate) {
        $member = waizChatMember($tg);
        if ($member === 'left') return $fail('join', 'Join the Waiz Earn Chat first — then you can send from here.', ['url' => $room['url']]);
        if ($member === 'banned' || $member === 'muted') return $fail('blocked', 'You cannot send messages in this chat.');
        if ($member === 'unknown') return $fail('later', 'Telegram did not answer. Try again in a moment.');
    }

    $name = waizChatName(['from' => $user]);
    $appName = (string) (WAIZ_CHAT_APPS[$app] ?? '');
    $esc = static fn(string $s): string => htmlspecialchars($s, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $payload = ['chat_id' => WAIZ_CHAT_ID, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true],
        'text' => '💬 <b>' . $esc($name) . '</b>' . ($appName !== '' ? ' · <i>' . $esc($appName) . '</i>' : '') . "\n" . $esc($text)];
    if ($thread > 0) $payload['message_thread_id'] = $thread;
    if ($replyTo > 0) $payload['reply_parameters'] = ['message_id' => $replyTo, 'allow_sending_without_reply' => true];
    // A simulated message takes the chat's next id, as Telegram would give it (its order and the "new messages" dot stay
    // true on the demo screen); Telegram never sees it.
    $sent = $simulate ? ['message_id' => (int) $db->query('SELECT COALESCE(MAX(message_id), 0) FROM waiz_chat_feed WHERE chat_id = ' . (int) WAIZ_CHAT_ID)->fetchColumn() + 1,
                         'date' => $now, 'from' => ['id' => 0]]
        : waizBotApiFor('company', 'sendMessage', $payload);
    if (!is_array($sent) || (int) ($sent['message_id'] ?? 0) <= 0) {
        $why = strtolower((string) ($GLOBALS['waizBotLastError'] ?? ''));
        if (str_contains($why, 'too many requests') || str_contains($why, 'retry after')) return $fail('busy', 'The chat is busy. Try again in a few seconds, or open it in Telegram.', ['retry' => 10]);
        if (str_contains($why, 'topic_closed') || str_contains($why, 'topic closed')) return $fail('closed', 'This room is closed right now.');
        if (str_contains($why, 'thread not found') || str_contains($why, 'topic_deleted')) return $fail('room', 'This chat room is not available. Choose another one.');
        return $fail('later', 'The message could not be sent. Try again.');
    }
    $mid = (int) $sent['message_id'];
    [$rTo, $rName, $rKind, $rText] = $replyTo > 0 ? waizChatReply(['reply_to_message' => ['message_id' => $replyTo]], $thread) : [0, '', '', ''];
    $row = ['chat_id' => WAIZ_CHAT_ID, 'message_id' => $mid, 'thread_id' => $thread, 'from_id' => (int) ($sent['from']['id'] ?? 0), 'from_name' => $name,
            'origin_tg' => $tg, 'via_app' => isset(WAIZ_CHAT_APPS[$app]) ? $app : '', 'kind' => 'text', 'body' => $text,
            'reply_to' => $rTo, 'reply_name' => $rName, 'reply_kind' => $rKind, 'reply_text' => $rText, 'sent_at' => (int) ($sent['date'] ?? $now), 'edited_at' => 0];
    $db->prepare('INSERT IGNORE INTO waiz_chat_feed (chat_id, message_id, thread_id, from_id, from_name, origin_tg, via_app, kind, body, reply_to, reply_name, reply_kind, reply_text, sent_at)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
       ->execute([$row['chat_id'], $mid, $thread, $row['from_id'], $name, $tg, $row['via_app'], 'text', $text, $rTo, $rName, $rKind, $rText, $row['sent_at']]);
    waizChatSnapshotWrite($thread);
    return ['ok' => true, 'message' => waizChatPublic($row)];
}

/** Delete one's own message sent from the app (Telegram allows it for 48 hours). $simulate: the local demo player. */
function waizChatDelete(array $user, int $messageId, bool $simulate = false): array
{
    $tg = (int) ($user['id'] ?? 0);
    waizChatSchema();
    $q = getDB()->prepare('SELECT thread_id FROM waiz_chat_feed WHERE chat_id = ? AND message_id = ? AND origin_tg = ? AND origin_tg > 0');
    $q->execute([WAIZ_CHAT_ID, $messageId, $tg]);
    if ($q->fetchColumn() === false) return ['ok' => false, 'code' => 'mine', 'msg' => 'You can delete only your own messages.'];
    if ($simulate) { waizChatForget([$messageId]); return ['ok' => true]; }
    $done = waizBotApiFor('company', 'deleteMessage', ['chat_id' => WAIZ_CHAT_ID, 'message_id' => $messageId]);
    if ($done === null || $done === false) {
        $why = strtolower((string) ($GLOBALS['waizBotLastError'] ?? ''));
        if (!str_contains($why, 'not found')) return ['ok' => false, 'code' => 'old', 'msg' => 'Telegram no longer lets this message be deleted.'];
        waizChatForget([$messageId]);   // already gone in Telegram
    }
    return ['ok' => true];
}

/* ======================================================================================================================
   The Chat button since 2026-11-29 (owner: "change the announcement to @waizearn channel which is the Waiz Earn Updates
   add accurate functions that it show count of the channel update or message, then the announcement turn to WaizEarn Chat
   because i already off the topic in group and fix the notification count on that card"): two cards —
     Waiz Earn Updates  the @waizearn channel; its number = posts newer than the newest one the person opened here (an
                        album is one post; the first time, the posts of the last 2 days)
     WaizEarn Chat      the @waizearnchat group, topics off = one chat; its number = messages of others newer than the
                        newest one the person saw (all of the group, every room file; nothing before a first visit)
   plus any language chat that is a group of its own. Both numbers come from small files (no database on the poll); the
   newest one seen is kept on the phone and, for a new phone, in waiz_chat_prefs. ======================================== */

if (!defined('WAIZ_UPDATES_CHANNEL')) define('WAIZ_UPDATES_CHANNEL', 'waizearn');   // Waiz Earn Updates (t.me/waizearn)

/* PAYOUTS (owner, 2026-11-29: "search the payout telegram channel then add a notification count, also add that payout
   channel … in our chat button each app, add a notification count too"): the private proof-of-payouts channel
   (t.me/+WrL7WGJPEqdhM2U1). Its chat id is the one Join to Continue already checks (WaizSocial::channels(), entry
   "cashouts": protected/social-channels.php, waiz_social_config or the bot chat titled CASHOUTS); its posts are the
   ones our bots see there as channel_post updates (waiz_bot_channel_posts), like Waiz Earn Updates. */
function waizChatPayouts(): array
{
    static $p = null;
    if ($p !== null) return $p;
    $p = ['chat' => '', 'url' => 'https://t.me/+WrL7WGJPEqdhM2U1'];
    try {
        require_once __DIR__ . '/social-membership.php';
        foreach (WaizSocial::channels() as $c) {
            if (($c['key'] ?? '') !== 'cashouts') continue;
            $p = ['chat' => preg_match('/^-100\d{6,}$/D', (string) ($c['chat'] ?? '')) ? (string) $c['chat'] : '',
                  'url' => (string) ($c['url'] ?? '') ?: $p['url']];
        }
    } catch (Throwable $e) { error_log('Waiz Chat payouts channel: ' . $e->getMessage()); }
    return $p;
}

/** A channel's newest posts — one per album, newest first, at most 60 — as a small file; rebuilt from the posts our bots
    have seen there (waiz_bot_channel_posts, shared/bot-cards.php) when missing or when a new post arrives.
    $feed: 'updates' = Waiz Earn Updates (@waizearn, file "channel") · 'payouts' = PAYOUTS (by chat id, file "payouts"). */
function waizChatFeedSnapshot(string $feed, bool $rebuild = false): array
{
    $file = waizChatFile($feed === 'payouts' ? 'payouts' : 'channel');
    if (!$rebuild) {
        $raw = @file_get_contents($file);
        $snap = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($snap) && isset($snap['posts'])) return $snap;
    }
    $posts = [];
    try {
        require_once __DIR__ . '/bot-cards.php';
        $db = getDB();
        waizChannelPostsSchema($db);
        if ($feed === 'payouts') {
            $chat = waizChatPayouts()['chat'];
            $q = $db->prepare('SELECT message_id, media_group_id, MAX(posted_at) AS posted FROM waiz_bot_channel_posts WHERE chat_id = ? GROUP BY message_id, media_group_id ORDER BY message_id DESC LIMIT 400');
            $q->execute([$chat !== '' ? $chat : '0']);
        } else {
            $q = $db->prepare('SELECT message_id, media_group_id, MAX(posted_at) AS posted FROM waiz_bot_channel_posts WHERE username = ? GROUP BY message_id, media_group_id ORDER BY message_id DESC LIMIT 400');
            $q->execute([WAIZ_UPDATES_CHANNEL]);
        }
        $albums = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $g = (string) $r['media_group_id'];
            if ($g !== '' && isset($albums[$g])) continue;   // an album is one post
            if ($g !== '') $albums[$g] = true;
            $posts[] = ['id' => (int) $r['message_id'], 'at' => (int) (strtotime((string) $r['posted']) ?: 0)];
            if (count($posts) >= 60) break;
        }
    } catch (Throwable $e) { error_log('Waiz Chat ' . $feed . ' channel: ' . $e->getMessage()); }
    $snap = ['v' => (int) round(microtime(true) * 1000), 'posts' => $posts, 'last' => (int) ($posts[0]['id'] ?? 0)];
    waizChatWriteJson($file, $snap);
    return $snap;
}

/** Waiz Earn Updates' snapshot (the first feed, 2026-11-29). */
function waizChatChannelSnapshot(bool $rebuild = false): array
{
    return waizChatFeedSnapshot('updates', $rebuild);
}

/** From waizChannelPostRemember (shared/bot-cards.php), for every channel post: a post in Waiz Earn Updates or in PAYOUTS
    refreshes that channel's file. Never throws. */
function waizChatChannelNoted(array $post): void
{
    try {
        if (strtolower((string) ($post['chat']['username'] ?? '')) === WAIZ_UPDATES_CHANNEL) { waizChatFeedSnapshot('updates', true); return; }
        $pay = waizChatPayouts()['chat'];
        if ($pay !== '' && (string) (int) ($post['chat']['id'] ?? 0) === $pay) waizChatFeedSnapshot('payouts', true);
    } catch (Throwable $e) { error_log('Waiz Chat channel (new post): ' . $e->getMessage()); }
}

/** The newest message id of the WaizEarn Chat, all of it (its rooms' files). */
function waizChatGroupLast(): int
{
    $last = 0;
    foreach (waizChatIndex() as $x) $last = max($last, (int) ($x['id'] ?? 0));
    return $last;
}

/** The newest ids this person saw (columns added once; a marker file says so). */
function waizChatSeenSchema(): void
{
    static $done = false;
    if ($done) return;
    $marker = waizChatFile('schema-seen-v2', 'ok');   // v2 (2026-11-29): + seen_payouts — a host that ran v1 adds it once
    if (is_file($marker)) { $done = true; return; }
    waizChatSchema();
    $db = getDB();
    $has = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_chat_prefs' AND COLUMN_NAME = 'seen_chat'")->fetchColumn();
    if ((int) $has === 0) $db->exec('ALTER TABLE waiz_chat_prefs ADD seen_chat BIGINT NOT NULL DEFAULT 0, ADD seen_updates BIGINT NOT NULL DEFAULT 0');
    // PAYOUTS (2026-11-29): the newest post the person opened there.
    $has = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_chat_prefs' AND COLUMN_NAME = 'seen_payouts'")->fetchColumn();
    if ((int) $has === 0) $db->exec('ALTER TABLE waiz_chat_prefs ADD seen_payouts BIGINT NOT NULL DEFAULT 0');
    @file_put_contents($marker, (string) time());
    $done = true;
}

function waizChatSeenGet(int $tg): array
{
    if ($tg <= 0) return ['chat' => 0, 'updates' => 0, 'payouts' => 0];
    try {
        waizChatSeenSchema();
        $q = getDB()->prepare('SELECT seen_chat, seen_updates, seen_payouts FROM waiz_chat_prefs WHERE telegram_id = ?');
        $q->execute([$tg]);
        $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
        return ['chat' => (int) ($r['seen_chat'] ?? 0), 'updates' => (int) ($r['seen_updates'] ?? 0), 'payouts' => (int) ($r['seen_payouts'] ?? 0)];
    } catch (Throwable $e) { error_log('Waiz Chat seen: ' . $e->getMessage()); return ['chat' => 0, 'updates' => 0, 'payouts' => 0]; }
}

/** Remember the newest id seen ('chat' | 'updates' | 'payouts'); never goes back. */
function waizChatSeenSet(int $tg, string $which, int $id): void
{
    if ($tg <= 0 || $id <= 0 || !in_array($which, ['chat', 'updates', 'payouts'], true)) return;
    waizChatSeenSchema();
    $col = ['chat' => 'seen_chat', 'updates' => 'seen_updates', 'payouts' => 'seen_payouts'][$which];
    getDB()->prepare("INSERT INTO waiz_chat_prefs (telegram_id, $col, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE $col = GREATEST($col, VALUES($col)), updated_at = VALUES(updated_at)")
        ->execute([$tg, $id, time()]);
}

/** The sheet: Waiz Earn Updates, PAYOUTS, the WaizEarn Chat, any language chat that is a group of its own, and what this
    person saw. */
function waizChatHub(int $tg): array
{
    $ch = waizChatChannelSnapshot();
    $pay = waizChatFeedSnapshot('payouts');
    $more = array_values(array_filter(waizChatRooms(), static fn(array $r): bool => !$r['live']));
    return ['updates' => ['url' => 'https://t.me/' . WAIZ_UPDATES_CHANNEL, 'last' => (int) $ch['last']],
            'payouts' => ['url' => waizChatPayouts()['url'], 'last' => (int) $pay['last']],
            'chat' => ['url' => 'https://t.me/' . WAIZ_CHAT_USERNAME, 'last' => waizChatGroupLast()],
            'more' => $more, 'seen' => waizChatSeenGet($tg)];
}

/** Posts of a channel snapshot newer than $after (0 = never opened here: the last 2 days' posts). */
function waizChatFeedNew(array $snap, int $after): int
{
    $since = time() - 2 * 86400;
    $n = 0;
    foreach ((array) ($snap['posts'] ?? []) as $p) if ($after > 0 ? (int) $p['id'] > $after : (int) $p['at'] >= $since) $n++;
    return $n;
}

/** The numbers: Updates and PAYOUTS posts newer than $updatesAfter / $payoutsAfter (0 = never opened here: the last 2 days'
    posts) and messages of others in the WaizEarn Chat newer than $chatAfter (0 = never opened: none). Files only. */
function waizChatCounts(int $tg, int $updatesAfter, int $chatAfter, int $payoutsAfter = 0): array
{
    $u = waizChatFeedNew(waizChatChannelSnapshot(), $updatesAfter);
    $pc = waizChatFeedNew(waizChatFeedSnapshot('payouts'), $payoutsAfter);
    $c = 0; $full = false;
    if ($chatAfter > 0) {
        $self = waizChatHash($tg);
        foreach (waizChatIndex() as $thread => $x) {
            if ((int) ($x['id'] ?? 0) <= $chatAfter) continue;
            $snap = waizChatSnapshot((int) $thread);
            $msgs = (array) $snap['messages'];
            $k = 0;
            foreach ($msgs as $m) if ((int) $m['id'] > $chatAfter && (string) $m['h'] !== $self) $k++;
            if ($k > 0 && $k >= count($msgs) && count($msgs) >= WAIZ_CHAT_SHOW) $full = true;
            $c += $k;
        }
    }
    return ['updates' => $u, 'updates_full' => $u >= 60, 'chat' => $c, 'chat_full' => $full, 'payouts' => $pc, 'payouts_full' => $pc >= 60];
}

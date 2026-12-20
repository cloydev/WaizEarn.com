<?php
/** Per-chat moderation. Receive-posts is a delivery switch, not a moderation switch. */
require_once __DIR__ . '/bot-chat-schema.php';

function waizModerationSchema(?PDO $db = null): void
{
    $db = $db ?: getDB();
    static $done = [];
    $key = spl_object_id($db);
    if (isset($done[$key])) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_moderation_members (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
        violations INT NOT NULL DEFAULT 0, window_start BIGINT NOT NULL DEFAULT 0,
        recent_messages TEXT NULL, muted_until BIGINT NOT NULL DEFAULT 0,
        last_mute_attempt BIGINT NOT NULL DEFAULT 0,
        PRIMARY KEY (bot,chat_id,user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_moderation_events (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, message_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL, violation TINYINT NOT NULL DEFAULT 0,
        reason VARCHAR(32) NOT NULL DEFAULT '', created_at BIGINT NOT NULL,
        PRIMARY KEY (bot,chat_id,message_id), KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Plain @username mentions carry no Telegram user id. Keep a per-chat
    // username → user-id map from messages and membership updates so the bot
    // can ask Telegram whether an ordinary @mention is actually a member.
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_mention_members (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
        username VARCHAR(32) NOT NULL DEFAULT '', is_bot TINYINT(1) NOT NULL DEFAULT 0,
        member_status VARCHAR(20) NOT NULL DEFAULT 'member', updated_at BIGINT NOT NULL DEFAULT 0,
        PRIMARY KEY (bot,chat_id,user_id), KEY idx_mention_username (bot,chat_id,username)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $columns = $db->query('SHOW COLUMNS FROM waiz_bot_moderation_events')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('message_date', $columns, true)) {
        try { $db->exec('ALTER TABLE waiz_bot_moderation_events ADD message_date BIGINT NOT NULL DEFAULT 0'); }
        catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
    }
    // One "outside forward" warning per member per 10 minutes (2026-11-06).
    $memberColumns = $db->query('SHOW COLUMNS FROM waiz_bot_moderation_members')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('last_warn_at', $memberColumns, true)) {
        try { $db->exec('ALTER TABLE waiz_bot_moderation_members ADD last_warn_at BIGINT NOT NULL DEFAULT 0'); }
        catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
    }
    $done[$key] = true;
}

/**
 * Waiz Earn's own Telegram places (2026-11-06): every chat connected to one of
 * our bots, every bot of ours, and their public usernames. A member forwarding
 * from any of them is sharing OUR posts — never a violation.
 */
function waizModerationSystemIdentity(): array
{
    static $identity = null;
    if ($identity !== null) return $identity;
    $identity = ['chats' => [], 'usernames' => [], 'bots' => []];
    try {
        $rows = getDB()->query("SELECT chat_id, username FROM waiz_bot_broadcast_chats WHERE active = 1")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows ?: [] as $row) {
            $identity['chats'][(string) (int) $row['chat_id']] = true;
            $handle = strtolower(ltrim(trim((string) ($row['username'] ?? '')), '@'));
            if ($handle !== '') $identity['usernames'][$handle] = true;
        }
    } catch (Throwable $e) { error_log('Moderation system chats: ' . $e->getMessage()); }
    if (function_exists('waizBotRegistry')) {
        try {
            foreach (waizBotRegistry() as $bot) {
                if (preg_match('/^([1-9][0-9]*):/', (string) ($bot['token'] ?? ''), $m)) $identity['bots'][$m[1]] = true;
                $handle = strtolower(ltrim((string) ($bot['username'] ?? ''), '@'));
                if ($handle !== '') $identity['usernames'][$handle] = true;
            }
        } catch (Throwable $e) { error_log('Moderation system bots: ' . $e->getMessage()); }
    }
    // The official public handles count even before their chat is connected.
    foreach (['waizearn', 'waizearnchat', 'waizearn_tagalog', 'paldearn', 'waizearn_bot', 'learnifyapp_bot', 'hearnify_bot', 'paldearn_bot', 'tracearn_bot', 'waizearnpromoters_bot', 'choosewaizearn_bot'] as $handle) {
        $identity['usernames'][$handle] = true;
    }
    // The "Join a Chat" language chats saved in the dashboard are ours too (2026-11-24).
    try {
        require_once __DIR__ . '/social-membership.php';
        foreach (WaizSocial::chatLanguages() as $c) {
            if (preg_match('/^@([A-Za-z0-9_]{5,32})$/D', (string) $c['chat'], $m)) $identity['usernames'][strtolower($m[1])] = true;
        }
    } catch (Throwable $e) { error_log('Moderation language chats: ' . $e->getMessage()); }
    return $identity;
}

/**
 * Links that count for the link rules (owner, 2026-11-24): members may mention Waiz Earn's own bots and chats
 * (@waizearn_bot, @learnifyapp_bot, @waizearnpromoters_bot, @paldearn_bot, @hearnify_bot, @waizearnchat …).
 * Those mentions are ignored; any other @handle, URL or hidden link still counts.
 */
function waizModerationHasOutsideLink(array $message): bool
{
    if (!waizModerationHasLink($message)) return false;
    $ours = waizModerationSystemIdentity()['usernames'];
    $copy = $message;
    foreach (['text', 'caption'] as $key) {
        if (!isset($copy[$key])) continue;
        $copy[$key] = preg_replace_callback('~(?<![\pL\pN_])@([a-z0-9_]{5,32})\b~iu',
            static fn(array $m): string => isset($ours[strtolower($m[1])]) ? '' : $m[0], (string) $copy[$key]) ?? (string) $copy[$key];
    }
    // Every remaining @handle is still found in the text itself, so the mention entities can go.
    foreach (['entities', 'caption_entities'] as $key) {
        if (isset($copy[$key])) $copy[$key] = array_values(array_filter((array) $copy[$key], static fn($e): bool => !is_array($e) || ($e['type'] ?? '') !== 'mention'));
    }
    return waizModerationHasLink($copy);
}

/** Remember a Telegram user observed in a connected moderated chat. */
function waizMentionRememberMember(string $bot, int $chat, array $user, string $status = 'member'): void
{
    $id = (int) ($user['id'] ?? 0);
    if ($id <= 0 || $chat === 0) return;
    $status = in_array($status, ['creator','administrator','member','restricted','left','kicked'], true) ? $status : 'member';
    waizModerationSchema();
    getDB()->prepare('INSERT INTO waiz_bot_mention_members (bot,chat_id,user_id,username,is_bot,member_status,updated_at) VALUES (?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE username=VALUES(username),is_bot=VALUES(is_bot),member_status=VALUES(member_status),updated_at=VALUES(updated_at)')
        ->execute([$bot, $chat, $id, strtolower(ltrim(trim((string) ($user['username'] ?? '')), '@')), !empty($user['is_bot']) ? 1 : 0, $status, time()]);
}

/** Return a current membership record, using a recent cache only if Telegram cannot be reached. */
function waizMentionVerifyMember(string $bot, int $chat, int $userId): ?array
{
    if ($userId <= 0) return null;
    $db = getDB();
    $q = $db->prepare('SELECT user_id,username,is_bot,member_status,updated_at FROM waiz_bot_mention_members WHERE bot=? AND chat_id=? AND user_id=? LIMIT 1');
    $q->execute([$bot, $chat, $userId]);
    $cached = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    $live = waizBotApiFor($bot, 'getChatMember', ['chat_id' => $chat, 'user_id' => $userId]);
    if (is_array($live) && is_array($live['user'] ?? null)) {
        waizMentionRememberMember($bot, $chat, $live['user'], (string) ($live['status'] ?? 'left'));
        $status = (string) ($live['status'] ?? 'left');
        $member = in_array($status, ['creator','administrator','member'], true)
            || ($status === 'restricted' && !empty($live['is_member']));
        return ['member' => $member, 'is_bot' => !empty($live['user']['is_bot']),
            'username' => strtolower(ltrim((string) ($live['user']['username'] ?? ''), '@'))];
    }
    if (!$cached || time() - (int) $cached['updated_at'] > 604800) return null;
    return ['member' => in_array((string) $cached['member_status'], ['creator','administrator','member'], true),
        'is_bot' => !empty($cached['is_bot']), 'username' => (string) $cached['username']];
}

/** Delete mentions of non-members and unapproved bots in connected chats moderated by @waizearn_bot.
 *  Telegram exposes plain @handles as UTF-16 offsets but omits their user ids; cached ids are verified live. */
function waizDeleteDisallowedBotMentions(array $message, string $botSlug): bool
{
    if ($botSlug !== 'company') return false;
    $text = (string) ($message['text'] ?? $message['caption'] ?? '');
    if ($text === '') return false;
    $entities = array_merge((array) ($message['entities'] ?? []), (array) ($message['caption_entities'] ?? []));
    if (!$entities) return false;
    $chatId = (int) ($message['chat']['id'] ?? 0);
    // Never our own posts (2026-11-24): channel posts, the chat's anonymous admins, the linked channel's copies, and
    // posts forwarded from Waiz Earn's channels, groups and bots — those keep their mentions, links and buttons.
    if (($message['chat']['type'] ?? '') === 'channel' || !empty($message['is_automatic_forward'])
        || (int) ($message['sender_chat']['id'] ?? 0) === $chatId
        || ((waizModerationIsForward($message) || !empty($message['via_bot'])) && waizModerationFromSystem($message, $chatId))) return false;

    // Our bots, plus our own channels and chats (@waizearn, @waizearnchat, the language chats …).
    $allowed = array_merge(['waizearn_bot', 'learnifyapp_bot', 'hearnify_bot', 'paldearn_bot', 'waizearnpromoters_bot', 'choosewaizearn_bot'],
        array_map('strval', array_keys(waizModerationSystemIdentity()['usernames'])));
    $messageId = (int) ($message['message_id'] ?? 0);
    if ($chatId === 0 || $messageId <= 0 || !function_exists('ensureBotBroadcastChatsSchema') || !function_exists('waizBotApiFor')) return true;
    try {
        $db = getDB(); ensureBotBroadcastChatsSchema($db);
        $q = $db->prepare("SELECT active,bot_status,can_delete_messages FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot='company' LIMIT 1");
        $q->execute([$chatId]); $chat = $q->fetch(PDO::FETCH_ASSOC);
        if (!$chat || (int) $chat['active'] !== 1 || (int) $chat['can_delete_messages'] !== 1
            || !in_array((string) $chat['bot_status'], ['administrator', 'creator'], true)) return false;
        waizModerationSchema($db);
        $from = (array) ($message['from'] ?? []);
        if ($from) waizMentionRememberMember('company', $chatId, $from, 'member');
        foreach ((array) ($message['new_chat_members'] ?? []) as $joined) if (is_array($joined)) waizMentionRememberMember('company', $chatId, $joined, 'member');
        if (is_array($message['left_chat_member'] ?? null)) waizMentionRememberMember('company', $chatId, $message['left_chat_member'], 'left');
    } catch (Throwable $e) {
        error_log('Bot mention membership cache failed: ' . $e->getMessage());
        return false;
    }
    $parts = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
    if (!is_array($parts)) return false;
    $disallowed = false;
    foreach ($entities as $entity) {
        if (!is_array($entity)) continue;
        $type = (string) ($entity['type'] ?? '');
        $start = (int) ($entity['offset'] ?? -1); $length = (int) ($entity['length'] ?? 0);
        if ($start < 0 || $length < 1) continue;
        $slice = ''; $units = 0;
        foreach ($parts as $char) {
            $width = strlen(mb_convert_encoding($char, 'UTF-16LE', 'UTF-8')) / 2;
            if ($units >= $start && $units < $start + $length) $slice .= $char;
            $units += $width;
            if ($units >= $start + $length) break;
        }
        if ($type === 'text_mention') {
            $target = (array) ($entity['user'] ?? []);
            $handle = strtolower(ltrim((string) ($target['username'] ?? ''), '@'));
            if (!empty($target['is_bot']) && !in_array($handle, $allowed, true)) { $disallowed = true; break; }
            $verified = waizMentionVerifyMember('company', $chatId, (int) ($target['id'] ?? 0));
            if (!$verified || empty($verified['member']) || (!empty($verified['is_bot']) && !in_array((string) ($verified['username'] ?? $handle), $allowed, true))) { $disallowed = true; break; }
            continue;
        }
        if ($type !== 'mention' || !preg_match('/^@([A-Za-z0-9_]{5,32})$/D', $slice, $m)) continue;
        $handle = strtolower($m[1]);
        if (in_array($handle, $allowed, true)) continue;
        $db = getDB();
        $q = $db->prepare('SELECT user_id FROM waiz_bot_mention_members WHERE bot=? AND chat_id=? AND username=? ORDER BY updated_at DESC LIMIT 1');
        $q->execute(['company', $chatId, $handle]);
        $targetId = (int) ($q->fetchColumn() ?: 0);
        $verified = $targetId > 0 ? waizMentionVerifyMember('company', $chatId, $targetId) : null;
        // A cached id lets Telegram distinguish a human whose username happens
        // to end in "bot" from an actual bot. Unknown bot-like handles still
        // fail closed because their membership and identity cannot be verified.
        if (!$verified && str_ends_with($handle, 'bot')) { $disallowed = true; break; }
        if (!$verified || empty($verified['member']) || !empty($verified['is_bot']) || (string) ($verified['username'] ?? '') !== $handle) { $disallowed = true; break; }
    }
    if (!$disallowed) return false;
    try {
        $deleted = waizBotApiFor('company', 'deleteMessage', ['chat_id' => $chatId, 'message_id' => $messageId]);
        if ($deleted === null || $deleted === false) error_log('Bot mention moderation: could not delete message in chat ' . $chatId);
    } catch (Throwable $e) {
        error_log('Bot mention moderation failed (' . get_class($e) . '): ' . $e->getMessage());
    }
    return true;
}

/** Where a forwarded message came from: type user|hidden_user|chat|channel, its id, username and bot flag. */
function waizModerationForwardOrigin(array $message): array
{
    $origin = (array) ($message['forward_origin'] ?? []);
    if ($origin) {
        $type = (string) ($origin['type'] ?? '');
        if ($type === 'channel' || $type === 'chat') {
            $c = (array) ($origin['chat'] ?? $origin['sender_chat'] ?? []);
            return ['type' => $type, 'id' => (int) ($c['id'] ?? 0), 'username' => strtolower((string) ($c['username'] ?? '')), 'is_bot' => false];
        }
        if ($type === 'user') {
            $u = (array) ($origin['sender_user'] ?? []);
            return ['type' => 'user', 'id' => (int) ($u['id'] ?? 0), 'username' => strtolower((string) ($u['username'] ?? '')), 'is_bot' => !empty($u['is_bot'])];
        }
        return ['type' => $type !== '' ? $type : 'hidden_user', 'id' => 0, 'username' => '', 'is_bot' => false];
    }
    if (!empty($message['forward_from_chat'])) {
        $c = (array) $message['forward_from_chat'];
        return ['type' => 'channel', 'id' => (int) ($c['id'] ?? 0), 'username' => strtolower((string) ($c['username'] ?? '')), 'is_bot' => false];
    }
    if (!empty($message['forward_from'])) {
        $u = (array) $message['forward_from'];
        return ['type' => 'user', 'id' => (int) ($u['id'] ?? 0), 'username' => strtolower((string) ($u['username'] ?? '')), 'is_bot' => !empty($u['is_bot'])];
    }
    return ['type' => 'hidden_user', 'id' => 0, 'username' => '', 'is_bot' => false];
}

/**
 * A forward, or a post sent through an inline bot (the invite card), that comes
 * from Waiz Earn itself: one of our connected channels or groups, the chat it
 * is posted in, or one of our bots. Allowed with its buttons and links.
 */
function waizModerationFromSystem(array $message, int $chat): bool
{
    $system = waizModerationSystemIdentity();
    // A post of one of our bots' Share windows forwarded on from another group (Telegram keeps via_bot on it) is still
    // our own post, whoever first shared it (2026-11-26: "forward or share a post with button from our connected group
    // channel to other connected group channel"). Invite cards have their own rule (shared/bot-main-chat.php).
    if (!empty($message['via_bot'])) {
        $via = (array) $message['via_bot'];
        if (isset($system['bots'][(string) (int) ($via['id'] ?? 0)]) || isset($system['usernames'][strtolower((string) ($via['username'] ?? ''))])) return true;
    }
    if (waizModerationIsForward($message)) {
        $o = waizModerationForwardOrigin($message);
        if ($o['type'] === 'channel' || $o['type'] === 'chat') {
            if ($o['id'] !== 0 && ($o['id'] === $chat || isset($system['chats'][(string) $o['id']]))) return true;
            return $o['username'] !== '' && isset($system['usernames'][$o['username']]);
        }
        if ($o['type'] === 'user' && $o['is_bot']) {
            return isset($system['bots'][(string) $o['id']]) || ($o['username'] !== '' && isset($system['usernames'][$o['username']]));
        }
        return false;
    }
    if (!empty($message['via_bot'])) {
        $via = (array) $message['via_bot'];
        return isset($system['bots'][(string) (int) ($via['id'] ?? 0)])
            || isset($system['usernames'][strtolower((string) ($via['username'] ?? ''))]);
    }
    return false;
}

/**
 * The only response to an outside forward or button post (2026-11-06): the post
 * is already deleted; the member gets one short notice — at most one per 10
 * minutes — which itself is cleared two minutes later. No strike, no mute, no ban.
 */
function waizModerationOutsideWarning(array $message, string $bot, int $chat, array $from, string $reason): void
{
    $user = (int) ($from['id'] ?? 0);
    if ($user <= 0) return;
    try {
        waizModerationSchema();
        $db = getDB();
        $db->prepare('INSERT IGNORE INTO waiz_bot_moderation_members (bot,chat_id,user_id) VALUES (?,?,?)')->execute([$bot, $chat, $user]);
        $q = $db->prepare('UPDATE waiz_bot_moderation_members SET last_warn_at=? WHERE bot=? AND chat_id=? AND user_id=? AND last_warn_at < ?');
        $q->execute([time(), $bot, $chat, $user, time() - 600]);
        if ($q->rowCount() !== 1) return;
    } catch (Throwable $e) { error_log('Group forward warning skipped: ' . $e->getMessage()); return; }
    $what = $reason === 'forwarded spam' ? 'forwarded posts from outside Waiz Earn' : 'posts with buttons from outside Waiz Earn';
    $payload = ['chat_id' => $chat, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true],
        'text' => waizModerationMention($from) . ', ' . $what . ' are removed here. Sharing posts from our official Waiz Earn channels and groups is always welcome.'];
    if (!empty($message['message_thread_id'])) $payload['message_thread_id'] = (int) $message['message_thread_id'];
    $sent = waizBotApiFor($bot, 'sendMessage', $payload);
    if (is_array($sent) && !empty($sent['message_id']) && function_exists('waizGroupSweepLater')) {
        waizGroupSweepLater($bot, $chat, (int) $sent['message_id'], 2);
    }
}

/**
 * Undo the retired forward ban (2026-11-06), once per chat, in one step:
 * remember every member the rule recorded in a chat that had "Delete and ban
 * forwarders" on, then switch that ban off (outside forwards keep being
 * removed, now with a warning). The restore itself is done in small batches by
 * waizModerationRestoreBatch() from the minute scheduler.
 */
function waizModerationRetireForwardBans(): int
{
    $db = getDB();
    waizModerationSchema($db);
    waizModerationRestoreSchema($db);
    if (!function_exists('waizBotChatPolicySchema')) require_once __DIR__ . '/bot-chat-schema.php';
    waizBotChatPolicySchema($db);
    // Exactly once: later mutes (links, words, flood) keep working as before.
    if ($db->query("SELECT 1 FROM waiz_bot_moderation_restores WHERE bot = '_retired' AND kind = 'seed' LIMIT 1")->fetchColumn()) return 0;
    $chats = $db->query('SELECT bot, chat_id FROM waiz_bot_broadcast_chats WHERE ban_forwarders = 1 OR suspend_forward_spam = 1')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $queued = 0;
    $now = time();
    foreach ($chats as $c) {
        $db->beginTransaction();
        try {
            $q = $db->prepare("INSERT IGNORE INTO waiz_bot_moderation_restores (bot,chat_id,user_id,kind,status,attempts,updated_at)
                               SELECT DISTINCT bot, chat_id, user_id, 'ban', 'pending', 0, ? FROM waiz_bot_moderation_events
                                WHERE bot = ? AND chat_id = ? AND violation = 1 AND reason = 'forwarded spam' AND user_id > 0");
            $q->execute([$now, $c['bot'], (int) $c['chat_id']]);
            $queued += $q->rowCount();
            $db->prepare('UPDATE waiz_bot_broadcast_chats SET ban_forwarders = 0, suspend_forward_spam = 0, auto_delete_forwards = 1 WHERE bot = ? AND chat_id = ?')
               ->execute([$c['bot'], (int) $c['chat_id']]);
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('Forward ban retirement: ' . $e->getMessage()); }
    }
    // Every member the bot muted that is still muted gets the chat back too.
    $q = $db->prepare("INSERT IGNORE INTO waiz_bot_moderation_restores (bot,chat_id,user_id,kind,status,attempts,updated_at)
                       SELECT bot, chat_id, user_id, 'mute', 'pending', 0, ? FROM waiz_bot_moderation_members WHERE muted_until > ?");
    $q->execute([$now, $now]);
    $queued += $q->rowCount();
    $db->prepare("INSERT IGNORE INTO waiz_bot_moderation_restores (bot,chat_id,user_id,kind,status,attempts,updated_at) VALUES ('_retired',0,0,'seed','done',0,?)")
       ->execute([$now]);
    if ($queued > 0) error_log('Forward ban retired: ' . $queued . ' member(s) queued to be restored');
    return $queued;
}

function waizModerationRestoreSchema(PDO $db): void
{
    static $done = [];
    $key = spl_object_id($db);
    if (isset($done[$key])) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_moderation_restores (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
        kind VARCHAR(8) NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'pending',
        attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, last_error VARCHAR(190) NOT NULL DEFAULT '',
        updated_at BIGINT NOT NULL DEFAULT 0,
        PRIMARY KEY (bot, chat_id, user_id, kind), KEY idx_status (status, updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done[$key] = true;
}

/**
 * Lift what the retired rules imposed, a few members per run: unbanChatMember
 * with only_if_banned (a member who is not banned is left exactly as they are,
 * never kicked) and, for a moderation mute, every permission back. A member
 * that Telegram refuses is retried twice, then left marked failed.
 * $dryRun returns the calls that would be made without making them.
 */
function waizModerationRestoreBatch(int $limit = 25, bool $dryRun = false): array
{
    $out = ['queued' => 0, 'unbanned' => 0, 'unmuted' => 0, 'failed' => 0, 'left' => 0, 'calls' => []];
    try {
        $db = getDB();
        $out['queued'] = $dryRun ? 0 : waizModerationRetireForwardBans();
        $q = $db->prepare("SELECT * FROM waiz_bot_moderation_restores WHERE status IN ('pending','retry') ORDER BY updated_at, user_id LIMIT " . max(1, min(100, $limit)));
        $q->execute();
        $all = array_fill_keys(['can_send_messages','can_send_audios','can_send_documents','can_send_photos','can_send_videos','can_send_video_notes','can_send_voice_notes','can_send_polls','can_send_other_messages','can_add_web_page_previews','can_change_info','can_invite_users','can_pin_messages','can_manage_topics'], true);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $bot = (string) $row['bot']; $chat = (int) $row['chat_id']; $user = (int) $row['user_id'];
            $call = $row['kind'] === 'mute'
                ? ['restrictChatMember', ['chat_id' => $chat, 'user_id' => $user, 'permissions' => $all]]
                : ['unbanChatMember', ['chat_id' => $chat, 'user_id' => $user, 'only_if_banned' => true]];
            if ($dryRun) { $out['calls'][] = [$bot, $call[0], $call[1]]; continue; }
            $ok = waizBotApiFor($bot, $call[0], $call[1], 6);
            $attempts = (int) $row['attempts'] + 1;
            if ($ok !== null && $ok !== false) {
                $status = 'done';
                if ($row['kind'] === 'mute') {
                    $out['unmuted']++;
                    $db->prepare('UPDATE waiz_bot_moderation_members SET muted_until = 0, violations = 0 WHERE bot = ? AND chat_id = ? AND user_id = ?')->execute([$bot, $chat, $user]);
                } else $out['unbanned']++;
            } else {
                $status = $attempts >= 3 ? 'failed' : 'retry';
                $out['failed']++;
            }
            $db->prepare('UPDATE waiz_bot_moderation_restores SET status = ?, attempts = ?, last_error = ?, updated_at = ? WHERE bot = ? AND chat_id = ? AND user_id = ? AND kind = ?')
               ->execute([$status, $attempts, mb_substr($status === 'done' ? '' : (string) ($GLOBALS['waizBotLastError'] ?? 'Telegram refused'), 0, 190), time(), $bot, $chat, $user, (string) $row['kind']]);
        }
        $out['left'] = (int) $db->query("SELECT COUNT(*) FROM waiz_bot_moderation_restores WHERE status IN ('pending','retry')")->fetchColumn();
    } catch (Throwable $e) { error_log('Moderation restore: ' . $e->getMessage()); }
    return $out;
}

function waizModerationPrune(): void
{
    waizModerationSchema();
    $db = getDB();
    $db->prepare('DELETE FROM waiz_bot_moderation_events WHERE created_at < ? LIMIT 1000')->execute([time() - 7 * 86400]);
    $db->prepare('DELETE FROM waiz_bot_moderation_members WHERE window_start < ? AND muted_until < ? LIMIT 500')->execute([time() - 30 * 86400, time()]);
}

function waizModerationDefaultWords(): string
{
    return "wtf\nfuck\nfucking\nshit\nbullshit\nbitch\nasshole\nputangina\nputang ina\nputa\ngago\nulol\ntangina";
}

function waizModerationHasLink(array $message): bool
{
    foreach (['entities', 'caption_entities'] as $key) {
        foreach ((array) ($message[$key] ?? []) as $entity) {
            if (in_array($entity['type'] ?? '', ['url', 'text_link', 'mention'], true)) return true;
        }
    }
    $text = (string) ($message['text'] ?? '') . "\n" . (string) ($message['caption'] ?? '');
    $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $text);
    // Include bare domains, any scheme, Telegram handles, and numeric host URLs.
    return preg_match('~(?:[a-z][a-z0-9+.-]*://\S+|www\.\S+|(?<![\pL\pN_])@[a-z0-9_]{5,32}\b|(?<![\pL\pN_])(?:[\pL\pN](?:[\pL\pN-]{0,62}[\pL\pN])?\.)+(?:[\pL]{2,63}|xn--[a-z0-9-]+)(?=[:/\s?#.,!;)]|$))~iu', $text) === 1;
}

/** Telegram Bot API fields that identify a user-forwarded message. */
function waizModerationIsForward(array $message): bool
{
    if (!empty($message['is_automatic_forward'])) return false;
    return !empty($message['forward_origin']) || !empty($message['forward_from'])
        || !empty($message['forward_from_chat']) || !empty($message['forward_sender_name']);
}

function waizModerationHasButtons(array $message): bool
{
    return !empty($message['reply_markup']['inline_keyboard']) || !empty($message['via_bot']);
}

/** Compare immutable IDs. The token's numeric prefix is the configured bot ID. */
function waizModerationIsOwnBot(array $from, string $bot): bool
{
    if (empty($from['is_bot']) || !function_exists('waizBotToken')) return false;
    $token = waizBotToken($bot);
    return preg_match('/^([1-9][0-9]*):/', $token, $m) === 1 && (string) ($from['id'] ?? '') === $m[1];
}

/** Keep exact message IDs for cleanup, even when immediate bans bypass strike tracking. */
function waizModerationRecordViolation(array $message, string $bot, string $reason): void
{
    if (empty($message['from']['id']) || !empty($message['from']['is_bot']) || !empty($message['sender_chat'])) return;
    try {
        waizModerationSchema();
        getDB()->prepare('INSERT INTO waiz_bot_moderation_events (bot,chat_id,message_id,user_id,violation,reason,created_at,message_date) VALUES (?,?,?,?,1,?,?,?) ON DUPLICATE KEY UPDATE violation=1,reason=VALUES(reason),message_date=VALUES(message_date)')
            ->execute([$bot, (int) $message['chat']['id'], (int) $message['message_id'], (int) $message['from']['id'], $reason, time(), (int) ($message['date'] ?? time())]);
    } catch (Throwable $e) { error_log('Group spam record failed: ' . $e->getMessage()); }
}

function waizModerationDefaultAllowedLinkTargets(): string
{
    return "waizearn.com\nt.me/waizearn\nt.me/waizearn_bot\nt.me/learnifyapp_bot\nt.me/hearnify_bot\nt.me/paldearn_bot\nt.me/choosewaizearn_bot";
}

/** Normalize positive Telegram IDs; usernames are deliberately not trusted as identities. */
function waizModerationNormalizeAllowedUsers(string $raw): string
{
    $items = preg_split('/[\s,;]+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($items) > 50) throw new DomainException('Add at most 50 approved link senders.');
    $ids = [];
    foreach ($items as $item) {
        $item = trim($item);
        if (!preg_match('/^[1-9][0-9]{0,19}$/', $item)) throw new DomainException('Approved link senders must be numeric Telegram user IDs.');
        $ids[$item] = true;
    }
    return implode("\n", array_keys($ids));
}

/** Store approved hosts, or exact Telegram paths such as t.me/waizearn. */
function waizModerationNormalizeAllowedLinkTargets(string $raw): string
{
    $items = preg_split('/[\r\n,;]+/u', trim($raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (count($items) > 50) throw new DomainException('Add at most 50 approved link targets.');
    $targets = [];
    foreach ($items as $item) {
        $item = trim($item);
        $candidate = preg_match('~^[a-z][a-z0-9+.-]*://~i', $item) ? $item : 'https://' . ltrim($item, '/');
        $parts = parse_url($candidate);
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if ($host === '' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || !preg_match('~^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$~', $host)) {
            throw new DomainException('Use approved hosts or HTTPS links such as waizearn.com or t.me/waizearn.');
        }
        $path = '/' . trim(rawurldecode((string) ($parts['path'] ?? '')), '/');
        if (preg_match('~(?:^|/)\.{1,2}(?:/|$)~', trim($path, '/'))) throw new DomainException('Approved link paths cannot contain dot segments.');
        $targets[$host . ($path === '/' ? '' : $path)] = true;
    }
    return implode("\n", array_keys($targets));
}

/** Extract every visible URL and Telegram @handle; hidden text links are included. */
function waizModerationLinks(array $message): array
{
    $found = [];
    foreach (['entities', 'caption_entities'] as $key) {
        foreach ((array) ($message[$key] ?? []) as $entity) {
            if (($entity['type'] ?? '') === 'text_link' && !empty($entity['url'])) $found[] = trim((string) $entity['url']);
        }
    }
    $text = (string) ($message['text'] ?? '') . "\n" . (string) ($message['caption'] ?? '');
    $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $text);
    preg_match_all("~(?:(?:https?://|tg://|www\\.)[^\\s<>\\\"]+|(?<![\\pL\\pN_])(?:[\\pL\\pN](?:[\\pL\\pN-]{0,62}[\\pL\\pN])?\\.)+(?:[\\pL]{2,63}|xn--[a-z0-9-]+)(?::[0-9]+)?(?:/[^\\s<>\\\"]*)?)~iu", $text, $matches);
    foreach ($matches[0] ?? [] as $url) $found[] = rtrim((string) $url, '.,!?:;)]}');
    preg_match_all('~(?<![\pL\pN_])@([a-z0-9_]{5,32})\b~iu', $text, $handles);
    foreach ($handles[1] ?? [] as $handle) $found[] = 'https://t.me/' . $handle;
    return array_values(array_unique(array_filter($found, static fn($v) => $v !== '')));
}

/** A link message is allowed only when every link matches a configured target. */
function waizModerationLinksAllowed(array $message, string $targetsRaw): bool
{
    $links = waizModerationLinks($message);
    if (!$links) return false;
    $targets = [];
    foreach (preg_split('/[\r\n,;]+/u', $targetsRaw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $item) {
        $item = trim($item);
        if ($item === '') continue;
        $parts = parse_url(str_contains($item, '://') ? $item : 'https://' . $item);
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        if ($host !== '') $targets[] = [$host, '/' . trim(rawurldecode((string) ($parts['path'] ?? '')), '/')];
    }
    if (!$targets) return false;
    foreach ($links as $link) {
        $parts = parse_url(preg_match('~^[a-z][a-z0-9+.-]*://~i', $link) ? $link : 'https://' . $link);
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        $path = '/' . trim(rawurldecode((string) ($parts['path'] ?? '')), '/');
        if ($host === '' || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', trim($path, '/'))) return false;
        $allowed = false;
        foreach ($targets as [$targetHost, $targetPath]) {
            $hostOk = $host === $targetHost || str_ends_with($host, '.' . $targetHost);
            $pathOk = $targetPath === '/' || $path === $targetPath || str_starts_with($path, rtrim($targetPath, '/') . '/');
            if ($hostOk && $pathOk) { $allowed = true; break; }
        }
        if (!$allowed) return false;
    }
    return true;
}

function waizModerationHasWord(array $message, string $words): bool
{
    $text = mb_strtolower((string) ($message['text'] ?? '') . ' ' . (string) ($message['caption'] ?? ''));
    $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $text);
    $text = preg_replace('/\s+/u', ' ', $text);
    foreach (preg_split('/[\r\n,]+/u', mb_strtolower($words), -1, PREG_SPLIT_NO_EMPTY) as $word) {
        $word = trim(preg_replace('/\s+/u', ' ', $word));
        if ($word !== '' && preg_match('~(?<![\pL\pN_])' . preg_quote($word, '~') . '(?![\pL\pN_])~u', $text)) return true;
    }
    return false;
}

/** Pure decision helper; thresholds are shown in the group management screen. */
function waizModerationDecision(int $violations, int $burst, bool $enabled, bool $flood): string
{
    if (($enabled && $violations >= 6) || ($flood && $burst >= 8)) return 'mute';
    return $enabled && $violations === 3 ? 'warn' : '';
}

function waizModerationMention(array $from): string
{
    $name = !empty($from['username']) ? '@' . $from['username'] : trim((string) ($from['first_name'] ?? 'Member'));
    return '<a href="tg://user?id=' . (int) $from['id'] . '">' . waizBotEscape($name) . '</a>';
}

/** Process a distinct message once; edited violations can upgrade a clean message once. */
function waizModerationTrack(array $message, string $bot, array $settings, bool $violation, string $reason, bool $edited, bool $mayRestrict): array
{
    $db = getDB();
    waizModerationSchema($db);
    $chat = (int) $message['chat']['id'];
    $user = (int) $message['from']['id'];
    $mid = (int) $message['message_id'];
    $now = time();
    $db->beginTransaction();
    try {
        $db->prepare('INSERT IGNORE INTO waiz_bot_moderation_members (bot,chat_id,user_id) VALUES (?,?,?)')->execute([$bot, $chat, $user]);
        $q = $db->prepare('SELECT * FROM waiz_bot_moderation_members WHERE bot=? AND chat_id=? AND user_id=? FOR UPDATE');
        $q->execute([$bot, $chat, $user]);
        $state = $q->fetch(PDO::FETCH_ASSOC);
        $q = $db->prepare('SELECT violation FROM waiz_bot_moderation_events WHERE bot=? AND chat_id=? AND message_id=?');
        $q->execute([$bot, $chat, $mid]);
        $old = $q->fetch(PDO::FETCH_ASSOC);
        $fresh = !$old;
        $newViolation = $violation && ($fresh || !(int) $old['violation']);
        if ($fresh) {
            $db->prepare('INSERT INTO waiz_bot_moderation_events (bot,chat_id,message_id,user_id,violation,reason,created_at,message_date) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$bot, $chat, $mid, $user, $violation ? 1 : 0, $reason, $now, (int) ($message['date'] ?? $now)]);
        } elseif ($newViolation) {
            $db->prepare('UPDATE waiz_bot_moderation_events SET violation=1,reason=? WHERE bot=? AND chat_id=? AND message_id=?')->execute([$reason, $bot, $chat, $mid]);
        }
        $count = (int) $state['violations'];
        $window = (int) $state['window_start'];
        if ($window <= $now - 86400) { $count = 0; $window = $now; }
        $muted = (int) $state['muted_until'] > $now;
        if ($newViolation && !$muted) $count++;
        $recent = array_values(array_filter((array) json_decode((string) ($state['recent_messages'] ?? '[]'), true), static fn($t) => (int) $t > $now - 10));
        $sentAt = (int) ($message['date'] ?? $now);
        if ($fresh && !$edited && $sentAt > $now - 10 && $sentAt <= $now + 5) $recent[] = $sentAt;
        $decision = ($newViolation || ($fresh && !$edited)) && !$muted
            ? waizModerationDecision($count, count($recent), $newViolation && !empty($settings['moderation_enabled']), !empty($settings['anti_flood'])) : '';
        $notice = '';
        $muteUntil = (int) $state['muted_until'];
        $attempt = (int) $state['last_mute_attempt'];
        if ($decision === 'mute' && $mayRestrict && $attempt < $now - 60) {
            $attempt = $now;
            $until = $now + 43200;
            $ok = waizBotApiFor($bot, 'restrictChatMember', [
                'chat_id' => $chat, 'user_id' => $user, 'until_date' => $until,
                'use_independent_chat_permissions' => true,
                'permissions' => array_fill_keys(['can_send_messages','can_send_audios','can_send_documents','can_send_photos','can_send_videos','can_send_video_notes','can_send_voice_notes','can_send_polls','can_send_other_messages','can_add_web_page_previews','can_change_info','can_invite_users','can_pin_messages','can_manage_topics'], false),
            ]);
            if ($ok !== null && $ok !== false) { $muteUntil = $until; $count = 0; $window = $now; $notice = 'mute'; }
            else error_log('Group mute failed for ' . $bot . '/' . $chat . ': ' . ($GLOBALS['waizBotLastError'] ?? 'Telegram refused'));
        } elseif ($decision === 'warn') $notice = 'warn';
        $db->prepare('UPDATE waiz_bot_moderation_members SET violations=?,window_start=?,recent_messages=?,muted_until=?,last_mute_attempt=? WHERE bot=? AND chat_id=? AND user_id=?')
            ->execute([$count, $window, json_encode(array_slice($recent, -8)), $muteUntil, $attempt, $bot, $chat, $user]);
        $db->commit();
        return ['notice' => $notice, 'muted' => $muted || $notice === 'mute', 'flood' => !empty($settings['anti_flood']) && count($recent) >= 8];
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

/** Returns true when a message is consumed by moderation (never run commands after it). */
function waizModerateGroupMessage(array $message, string $bot, array $s, bool $edited = false, bool $commandSpam = false): bool
{
    $chat = (int) ($message['chat']['id'] ?? 0);
    $mid = (int) ($message['message_id'] ?? 0);
    if (!$chat || !$mid) return false;
    if (!empty($message['new_chat_members']) || !empty($message['left_chat_member'])) {
        $clear = !empty($message['new_chat_members']) ? !empty($s['auto_delete_join']) : !empty($s['auto_delete_left']);
        if ($clear && !empty($s['can_delete_messages'])) waizBotApiFor($bot, 'deleteMessage', ['chat_id' => $chat, 'message_id' => $mid]);
        return true;
    }
    // Telegram marks posts copied from the linked announcement channel itself.
    if (!empty($message['is_automatic_forward'])) return true;
    $forwarded = waizModerationIsForward($message);
    /* 2026-11-06: a forward never costs a member their place in the group. Any
       of the three forward switches now means one thing: posts forwarded from
       OUTSIDE Waiz Earn are removed with a warning. Posts from our own
       channels, groups and bots — including the invite card — are welcome,
       buttons and links included. */
    $forwardRule = !empty($s['auto_delete_forwards']) || !empty($s['ban_forwarders']) || !empty($s['suspend_forward_spam']);
    if (($forwarded || !empty($message['via_bot'])) && empty($s['bot_only']) && waizModerationFromSystem($message, $chat)) return false;
    $from = (array) ($message['from'] ?? []);
    if (!empty($message['sender_chat'])) {
        // Preserve anonymous group administrators and original channel posts;
        // messages sent on behalf of an unrelated channel still meet link rules.
        if ((int) $message['sender_chat']['id'] === $chat || ($message['chat']['type'] ?? '') === 'channel') return true;
        if (!empty($s['can_delete_messages']) && (!empty($s['bot_only'])
            || ($forwardRule && $forwarded)
            || (!empty($s['auto_delete_links']) && waizModerationHasOutsideLink($message))
            || (!empty($s['auto_delete_buttons']) && waizModerationHasButtons($message))
            || (!empty($s['auto_delete_words']) && waizModerationHasWord($message, (string) ($s['blocked_words'] ?? waizModerationDefaultWords()))))) {
            waizBotApiFor($bot, 'deleteMessage', ['chat_id' => $chat, 'message_id' => $mid]);
            return true;
        }
        return false;
    }
    if (empty($from['id']) || waizModerationIsOwnBot($from, $bot)) return true;
    if (!empty($from['is_bot']) && empty($s['admin_only_links']) && empty($s['auto_delete_buttons'])) return true;
    if (empty($s['can_delete_messages'])) return false;
    if (!$commandSpam && empty($s['bot_only']) && !$forwardRule && empty($s['auto_delete_links']) && empty($s['admin_only_links']) && empty($s['auto_delete_buttons']) && empty($s['auto_delete_words']) && empty($s['anti_flood'])) return false;
    // Clean commands already have an atomic per-user cooldown. A role-lookup
    // outage must not suppress ordinary /help or /start replies.
    if (!$commandSpam && !empty($s['commands_enabled']) && empty($s['bot_only'])
        && function_exists('waizGroupCommandName') && waizGroupCommandName($message, $bot) !== null
        && !$forwarded && !waizModerationHasButtons($message) && !waizModerationHasOutsideLink($message)
        && (empty($s['auto_delete_words']) || !waizModerationHasWord($message, (string) ($s['blocked_words'] ?? waizModerationDefaultWords())))) return false;
    $member = waizBotApiFor($bot, 'getChatMember', ['chat_id' => $chat, 'user_id' => (int) $from['id']]);
    if (!is_array($member) || !in_array($member['status'] ?? '', ['administrator','creator','member','restricted','left','kicked'], true)) {
        // Do not risk deleting or banning an administrator during an API outage.
        if ($forwarded && $forwardRule) waizModerationRecordViolation($message, $bot, 'forwarded spam');
        elseif (!empty($s['auto_delete_buttons']) && waizModerationHasButtons($message)) waizModerationRecordViolation($message, $bot, 'interactive promotion');
        elseif (!empty($s['auto_delete_links']) && waizModerationHasOutsideLink($message)) waizModerationRecordViolation($message, $bot, 'links or promotions');
        error_log('Group moderation skipped: sender role could not be verified for ' . $bot . '/' . $chat . '/' . (int) $from['id']);
        return true;
    }
    if (in_array($member['status'] ?? '', ['administrator', 'creator'], true)) return false;
    $reason = '';
    if ($forwardRule && $forwarded) {
        $reason = 'forwarded spam';
    } elseif (!empty($s['auto_delete_buttons']) && waizModerationHasButtons($message)) {
        $reason = 'interactive promotion';
    } elseif (!empty($s['auto_delete_links']) && waizModerationHasOutsideLink($message)) {
        $allowedUsers = preg_split('/[\s,;]+/u', trim((string) ($s['link_allowed_users'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $approvedSender = in_array((string) $from['id'], $allowedUsers, true);
        $approvedLinks = empty($s['admin_only_links']) && $approvedSender && waizModerationLinksAllowed($message, (string) ($s['link_allowed_domains'] ?? ''));
        if (!$approvedLinks) $reason = 'links or promotions';
    }
    if ($reason === '' && !empty($s['auto_delete_words']) && waizModerationHasWord($message, (string) ($s['blocked_words'] ?? waizModerationDefaultWords()))) $reason = 'inappropriate language';
    if ($reason === '' && $commandSpam) $reason = 'command spam';
    $violation = $reason !== '';
    $deleted = $violation || !empty($s['bot_only']);
    // Delete first: a statistics failure must never leave an unwanted link visible.
    if ($deleted && !empty($s['can_delete_messages'])) waizBotApiFor($bot, 'deleteMessage', ['chat_id' => $chat, 'message_id' => $mid]);
    // Outside forwards and button posts: removed above, one short warning, and
    // nothing else — never a strike, a restriction or a ban (2026-11-06).
    if ($reason === 'forwarded spam' || $reason === 'interactive promotion') {
        waizModerationRecordViolation($message, $bot, $reason);
        waizModerationOutsideWarning($message, $bot, $chat, $from, $reason);
        return true;
    }
    if (empty($s['moderation_enabled']) && empty($s['anti_flood'])) {
        if ($violation) waizModerationRecordViolation($message, $bot, $reason);
        return $deleted;
    }
    $mayRestrict = ($message['chat']['type'] ?? '') === 'supergroup' && !empty($s['can_restrict_members']) && is_array($member) && in_array($member['status'] ?? '', ['member', 'restricted'], true);
    $result = waizModerationTrack($message, $bot, $s, $violation, $reason, $edited, $mayRestrict);
    if (!$deleted && ($result['muted'] || $result['flood']) && !empty($s['can_delete_messages'])) waizBotApiFor($bot, 'deleteMessage', ['chat_id' => $chat, 'message_id' => $mid]);
    if ($result['notice'] !== '') {
        $body = waizModerationMention($from) . ($result['notice'] === 'mute'
            ? ', you are restricted for 12 hours for repeated spam.'
            : ', warning 3/6: stop posting links, inappropriate words and command spam. Continued spam means a 12-hour restriction.');
        waizBotApiFor($bot, 'sendMessage', ['chat_id' => $chat, 'text' => $body, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]]);
    }
    return $deleted || $result['muted'] || $result['flood'];
}

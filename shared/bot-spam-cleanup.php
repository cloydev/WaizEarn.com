<?php
/** Cleanup uses received message IDs or an administrator's explicit reply; never guessed IDs. */
require_once __DIR__ . '/bot-moderation.php';

function waizSpamCleanupTarget(int $chat, string $bot): bool
{
    return $bot === 'company' && $chat === -1004416172735;
}

/** Bot API member revocation works with the existing token on PHP-only hosts. */
function waizMemberCleanupRights(array $settings): void
{
    if (!waizSpamCleanupTarget((int) ($settings['chat_id'] ?? 0), (string) ($settings['bot'] ?? '')) || ($settings['chat_type'] ?? '') !== 'supergroup') throw new DomainException('Choose WAIZEARN CHAT through @waizearn_bot.');
    if (empty($settings['can_delete_messages']) || empty($settings['can_restrict_members'])) throw new DomainException('Give @waizearn_bot Delete messages and Restrict members rights, then check permissions.');
    $me = waizBotApiFor('company', 'getMe');
    if (!is_array($me) || empty($me['is_bot']) || strcasecmp((string) ($me['username'] ?? ''), 'waizearn_bot') !== 0 || !waizModerationIsOwnBot($me, 'company')) throw new DomainException('The company token must belong to @waizearn_bot.');
    $member = waizBotApiFor('company', 'getChatMember', ['chat_id' => -1004416172735, 'user_id' => (int) $me['id']]);
    if (!is_array($member) || ($member['status'] ?? '') !== 'administrator' || empty($member['can_delete_messages']) || empty($member['can_restrict_members'])) throw new DomainException('Telegram could not verify the bot’s Delete messages and Restrict members rights.');
}

function waizMemberCleanupSchema(): void
{
    getDB()->exec("CREATE TABLE IF NOT EXISTS waiz_bot_member_cleanup_requests (
        token_hash CHAR(64) NOT NULL PRIMARY KEY, user_id BIGINT NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'preview', expires_at BIGINT NOT NULL,
        created_at BIGINT NOT NULL, completed_at BIGINT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Never resolve a destructive target by display name or a guessed username. */
function waizMemberCleanupVerify(int $userId): array
{
    if ($userId <= 0 || waizModerationIsOwnBot(['id' => $userId, 'is_bot' => true], 'company')) throw new DomainException('Choose a regular member’s numeric Telegram user ID.');
    $member = waizBotApiFor('company', 'getChatMember', ['chat_id' => -1004416172735, 'user_id' => $userId]);
    if (!is_array($member) || (int) ($member['user']['id'] ?? 0) !== $userId || !in_array($member['status'] ?? '', ['member','restricted','left','kicked'], true) || !empty($member['user']['is_bot'])) throw new DomainException('This member could not be verified, or is a protected admin or bot. Nothing was deleted.');
    return ['id' => $userId, 'name' => trim((string) ($member['user']['first_name'] ?? '') . ' ' . (string) ($member['user']['last_name'] ?? '')) ?: 'Member',
        'username' => (string) ($member['user']['username'] ?? ''), 'status' => (string) $member['status']];
}

function waizMemberCleanupPreview(string $rawId, array $settings): array
{
    if (!preg_match('/^[1-9][0-9]{0,15}$/D', $rawId) || (float) $rawId > 4503599627370495) throw new DomainException('Enter the member’s numeric Telegram user ID, not a username. A group admin can use /ban_spam in reply to a spam post when its sender ID is unknown.');
    waizMemberCleanupRights($settings);
    $member = waizMemberCleanupVerify((int) $rawId);
    waizMemberCleanupSchema();
    $token = bin2hex(random_bytes(32));
    getDB()->prepare('INSERT INTO waiz_bot_member_cleanup_requests(token_hash,user_id,expires_at,created_at) VALUES(?,?,?,?)')->execute([hash('sha256', $token), $member['id'], time() + 600, time()]);
    getDB()->prepare('DELETE FROM waiz_bot_member_cleanup_requests WHERE expires_at < ? LIMIT 100')->execute([time() - 86400]);
    return ['success' => true, 'member' => $member, 'confirmation' => $token];
}

function waizMemberCleanupExecute(string $token, int $userId, array $settings): array
{
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) throw new DomainException('Look up the member again before deleting messages.');
    waizMemberCleanupRights($settings);
    waizMemberCleanupSchema();
    $db = getDB();
    $db->beginTransaction();
    try {
        $q = $db->prepare('SELECT * FROM waiz_bot_member_cleanup_requests WHERE token_hash=? FOR UPDATE');
        $q->execute([hash('sha256', $token)]); $request = $q->fetch(PDO::FETCH_ASSOC);
        if (!$request || (int) $request['user_id'] !== $userId) throw new DomainException('This confirmation does not match that member. Look them up again.');
        if ($request['status'] === 'complete') { $db->commit(); return ['success' => true, 'message' => 'Telegram already accepted this member cleanup. No second request was sent.']; }
        if ($request['status'] !== 'preview' || (int) $request['expires_at'] < time()) throw new DomainException('This confirmation expired. Look up the member again.');
        waizMemberCleanupVerify($userId); // Recheck after the operator confirms.
        $ok = waizBotApiFor('company', 'banChatMember', ['chat_id' => -1004416172735, 'user_id' => $userId, 'revoke_messages' => true]);
        if ($ok === null || $ok === false) throw new DomainException('Telegram did not accept this member cleanup. Check permissions and retry.');
        $db->prepare("UPDATE waiz_bot_member_cleanup_requests SET status='complete',completed_at=? WHERE token_hash=?")->execute([time(), hash('sha256', $token)]);
        $db->commit();
        return ['success' => true, 'user_id' => $userId, 'message' => 'Telegram accepted a permanent ban and deletion of this member’s messages in WAIZEARN CHAT. Other members’ messages were not targeted.'];
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

/** A bounded snapshot lets the dashboard continue safely without chasing new incoming posts. */
function waizSpamCleanupBatch(int $chat, string $bot, array $settings, int $after = 0, int $through = 0): array
{
    if (!waizSpamCleanupTarget($chat, $bot)) throw new DomainException('Spam cleanup is available only for WAIZEARN CHAT through @waizearn_bot.');
    if (($settings['chat_type'] ?? '') !== 'supergroup' || empty($settings['can_delete_messages'])) throw new DomainException('Check this supergroup’s Delete messages permission first.');
    // Forwarders are never banned any more (2026-11-06); cleanup only deletes the recorded posts.
    waizModerationSchema();
    $db = getDB();
    $after = max(0, $after);
    $where = "bot=? AND chat_id=? AND violation=1 AND reason IN ('forwarded spam','links or promotions','interactive promotion') AND CASE WHEN message_date>0 THEN message_date ELSE created_at END > ?";
    // Leave a minute before Telegram's 48-hour delete limit for API transit.
    $params = [$bot, $chat, time() - 48 * 3600 + 60];
    if ($through <= 0) {
        $q = $db->prepare('SELECT COALESCE(MAX(message_id),0) FROM waiz_bot_moderation_events WHERE ' . $where);
        $q->execute($params);
        $through = (int) $q->fetchColumn();
    }
    $q = $db->prepare('SELECT message_id,user_id,reason FROM waiz_bot_moderation_events WHERE ' . $where . ' AND message_id>? AND message_id<=? ORDER BY message_id LIMIT 11');
    $q->execute(array_merge($params, [$after, $through]));
    $rows = $q->fetchAll(PDO::FETCH_ASSOC);
    $done = count($rows) <= 10;
    $rows = array_slice($rows, 0, 10);
    $members = []; $ids = []; $banUsers = []; $protected = 0; $failed = 0; $banned = 0;
    foreach ($rows as $row) {
        $after = (int) $row['message_id'];
        $user = (int) $row['user_id'];
        if ($user <= 0 || waizModerationIsOwnBot(['id' => $user, 'is_bot' => true], $bot)) { $protected++; continue; }
        if (!array_key_exists($user, $members)) $members[$user] = waizBotApiFor($bot, 'getChatMember', ['chat_id' => $chat, 'user_id' => $user], 5);
        $member = $members[$user];
        if (!is_array($member) || !in_array($member['status'] ?? '', ['creator','administrator','member','restricted','left','kicked'], true)) { $failed++; continue; }
        if (!empty($member['user']['is_bot']) || in_array($member['status'], ['administrator','creator'], true)) { $protected++; continue; }
        $ids[] = (int) $row['message_id'];
    }
    if ($ids) {
        $ok = waizBotApiFor($bot, 'deleteMessages', ['chat_id' => $chat, 'message_ids' => $ids]);
        if ($ok === null || $ok === false) throw new DomainException('Telegram did not accept this cleanup batch. Check permissions and retry.');
    }

    // deleteMessages skips absent IDs and has no per-message counts. Do not claim exact deletions.
    return ['success' => true, 'accepted' => count($ids), 'banned' => $banned, 'protected' => $protected, 'failed' => $failed,
        'next_after' => $after, 'through_id' => $through, 'done' => $done];
}

/** An admin can reply to an old spam post that was never observed by this installation. */
function waizSpamHandleAdminReply(array $message, string $bot, array $settings): bool
{
    $chat = (int) ($message['chat']['id'] ?? 0);
    if (!waizSpamCleanupTarget($chat, $bot) || waizGroupCommandName($message, $bot) !== 'ban_spam'
        || ($message['chat']['type'] ?? '') !== 'supergroup' || waizModerationIsForward($message) || !empty($message['via_bot'])) return false;
    $sentAt = (int) ($message['date'] ?? 0);
    if ($sentAt < time() - 300 || $sentAt > time() + 5) return true;
    $actor = (array) ($message['from'] ?? []);
    $anonymousAdmin = (int) ($message['sender_chat']['id'] ?? 0) === $chat;
    if (!$anonymousAdmin) {
        if (!empty($message['sender_chat']) || empty($actor['id']) || !empty($actor['is_bot'])) return false;
        $admin = waizBotApiFor($bot, 'getChatMember', ['chat_id' => $chat, 'user_id' => (int) $actor['id']]);
        if (!is_array($admin) || !in_array($admin['status'] ?? '', ['administrator','creator'], true)) return false;
    }
    waizGroupCommandGuardSchema();
    $q = getDB()->prepare('INSERT IGNORE INTO waiz_bot_group_command_events (bot,chat_id,message_id,user_id,decision,created_at) VALUES (?,?,?,?,?,?)');
    $q->execute([$bot, $chat, (int) $message['message_id'], (int) ($actor['id'] ?? 0), 'admin_spam', time()]);
    if ($q->rowCount() === 0) return true;
    $reply = (array) ($message['reply_to_message'] ?? []);
    $target = (array) ($reply['from'] ?? []);
    $text = '';
    if (empty($settings['can_delete_messages']) || empty($settings['can_restrict_members'])) {
        $text = 'The bot needs Delete messages and Restrict members rights. Check permissions in the dashboard.';
    } elseif (empty($reply['message_id']) || (int) ($reply['chat']['id'] ?? $chat) !== $chat) {
        $text = 'Reply to the original spam post with /ban_spam. This bans its sender and revokes that sender’s messages.';
    } elseif (!empty($reply['sender_chat']) || !empty($reply['is_automatic_forward']) || empty($target['id']) || !empty($target['is_bot']) || waizModerationIsOwnBot($target, $bot)) {
        $text = 'That post is protected or does not identify a regular member. No member was banned.';
    } elseif (!waizModerationIsForward($reply) && !waizModerationHasButtons($reply) && !waizModerationHasLink($reply)) {
        $text = 'Reply to a forwarded post, link promotion, or post with buttons.';
    } else {
        $member = waizBotApiFor($bot, 'getChatMember', ['chat_id' => $chat, 'user_id' => (int) $target['id']]);
        if (!is_array($member) || !in_array($member['status'] ?? '', ['member','restricted','left','kicked'], true) || !empty($member['user']['is_bot'])) {
            $text = 'The sender is an administrator or their member status could not be verified. No member was banned.';
        } else {
            $reason = waizModerationIsForward($reply) ? 'forwarded spam' : (waizModerationHasButtons($reply) ? 'interactive promotion' : 'links or promotions');
            waizModerationRecordViolation($reply + ['chat' => ['id' => $chat]], $bot, $reason);
            waizBotApiFor($bot, 'deleteMessage', ['chat_id' => $chat, 'message_id' => (int) $reply['message_id']]);
            $ok = waizBotApiFor($bot, 'banChatMember', ['chat_id' => $chat, 'user_id' => (int) $target['id'], 'revoke_messages' => true]);
            $text = $ok !== null && $ok !== false ? 'Spam sender permanently banned. Telegram accepted revocation of their messages.' : 'Telegram did not accept the ban. Check the bot’s permissions and retry with a new reply.';
        }
    }
    $payload = ['chat_id' => $chat, 'text' => $text];
    if (!empty($message['message_thread_id'])) $payload['message_thread_id'] = (int) $message['message_thread_id'];
    waizBotApiFor($bot, 'sendMessage', $payload);
    return true;
}

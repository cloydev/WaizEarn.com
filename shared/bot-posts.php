<?php
/**
 * Manage a post AFTER it is published (2026-09-23).
 *
 * A Telegram post used to be out of reach the moment it left: a typo stayed a
 * typo, an old post stayed at the top of nobody's screen, and a good post could
 * not be sent to a second channel without writing it again. Telegram allows all
 * of it — the dashboard simply never kept the message ids.
 *
 *   pin / unpin   pinChatMessage · unpinChatMessage
 *   edit          editMessageText, or editMessageCaption when the post is media
 *   delete        deleteMessage (Telegram allows it for 48 hours)
 *   copy          copyMessage into other destinations, as a fresh post
 *
 * Every action is per destination, because a post usually lives in several
 * chats and the bot's rights differ in each one.
 */
if (!function_exists('waizPostDeliveries')) {

    /** Where one announcement landed, and what can still be done there. */
    function waizPostDeliveries(int $announcementId): array
    {
        $db = getDB();
        ensureTelegramAnnouncementsSchema($db);
        $q = $db->prepare('SELECT d.*, c.title, c.username, c.chat_type, c.can_post, c.can_delete_messages, c.bot
                             FROM waiz_telegram_announcement_deliveries d
                             LEFT JOIN waiz_bot_broadcast_chats c ON c.chat_id = d.chat_id
                            WHERE d.announcement_id = ? ORDER BY d.chat_id');
        $q->execute([$announcementId]);
        $out = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $mid = (int) $r['message_id'];
            $deleted = trim((string) ($r['deleted_at'] ?? '')) !== '';
            $out[] = [
                'chat_id' => (int) $r['chat_id'],
                'message_id' => $mid,
                'title' => (string) ($r['title'] ?: ('Chat ' . $r['chat_id'])),
                'username' => (string) ($r['username'] ?? ''),
                'chat_type' => (string) ($r['chat_type'] ?? 'group'),
                'status' => $deleted ? 'deleted' : (string) $r['status'],
                'pinned' => (int) $r['is_pinned'] === 1,
                'sent_at' => (string) ($r['sent_at'] ?? ''),
                'error_text' => (string) ($r['error_text'] ?? ''),
                'can_manage' => $mid > 0 && !$deleted,
                'link' => $mid > 0 && !$deleted && trim((string) ($r['username'] ?? '')) !== ''
                    ? 'https://t.me/' . ltrim((string) $r['username'], '@') . '/' . $mid : '',
                // A post older than 48 hours can no longer be deleted by a bot.
                'delete_expired' => $mid > 0 && !$deleted && strtotime((string) ($r['sent_at'] ?? '')) > 0 && strtotime((string) $r['sent_at']) < time() - 172800,
            ];
        }
        return $out;
    }

    function waizPostAnnouncement(int $id): array
    {
        $q = getDB()->prepare('SELECT * FROM waiz_telegram_announcements WHERE id = ? LIMIT 1');
        $q->execute([$id]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new DomainException('That post no longer exists.');
        return $row;
    }

    /**
     * One action on one published post. Returns what happened per chat, never
     * throwing for a single chat's refusal — one channel where the bot lost its
     * rights must not hide the result for the others.
     */
    function waizPostAct(int $announcementId, string $action, array $opts = []): array
    {
        $row = waizPostAnnouncement($announcementId);
        $bot = (string) ($row['bot'] ?? '');
        if ($bot === '' || !isset(waizBotRegistry()[$bot])) $bot = waizBotDefaultSlug();
        if (waizBotToken($bot) === '') throw new DomainException('That bot has no API token.');
        $db = getDB();
        $deliveries = waizPostDeliveries($announcementId);
        $only = array_values(array_filter(array_map('intval', (array) ($opts['chat_ids'] ?? []))));
        $targets = array_values(array_filter($deliveries, static fn(array $d): bool => $d['can_manage'] && (!$only || in_array($d['chat_id'], $only, true))));
        if ($action !== 'copy' && !$targets) throw new DomainException('There is no live message to act on — the post may have been deleted in Telegram already.');

        $done = 0;
        $problems = [];
        $byChat = [];
        foreach ($deliveries as $d) $byChat[$d['chat_id']] = $d;
        /* Telegram answers `true` for pin/unpin/delete, and an object for the
           rest; waizBotApiFor hands both back as non-null, and only a refusal
           as null. */
        $note = static function (string $title, mixed $res) use (&$problems, &$done): bool {
            if ($res === null) { $problems[] = $title . ': ' . (string) ($GLOBALS['waizBotLastError'] ?? 'Telegram refused.'); return false; }
            $done++;
            return true;
        };

        switch ($action) {
            case 'pin':
            case 'unpin':
                $method = $action === 'pin' ? 'pinChatMessage' : 'unpinChatMessage';
                $mark = $db->prepare('UPDATE waiz_telegram_announcement_deliveries SET is_pinned = ?, updated_at = NOW() WHERE announcement_id = ? AND chat_id = ?');
                foreach ($targets as $d) {
                    $params = ['chat_id' => $d['chat_id'], 'message_id' => $d['message_id']];
                    if ($action === 'pin') $params['disable_notification'] = !empty($opts['silent']);
                    if ($note($d['title'], waizBotApiFor($bot, $method, $params))) $mark->execute([$action === 'pin' ? 1 : 0, $announcementId, $d['chat_id']]);
                }
                $message = $done . ($action === 'pin' ? ' pinned.' : ' unpinned.');
                break;

            case 'delete':
                $mark = $db->prepare('UPDATE waiz_telegram_announcement_deliveries SET deleted_at = NOW(), is_pinned = 0, updated_at = NOW() WHERE announcement_id = ? AND chat_id = ?');
                foreach ($targets as $d) {
                    $res = waizBotApiFor($bot, 'deleteMessage', ['chat_id' => $d['chat_id'], 'message_id' => $d['message_id']]);
                    /* Telegram answers `true`, which waizBotApiFor hands back as
                       true — not an array. Treat anything non-null as done, and
                       a message that is already gone as done too. */
                    if ($res !== null || stripos((string) ($GLOBALS['waizBotLastError'] ?? ''), 'not found') !== false) { $done++; $mark->execute([$announcementId, $d['chat_id']]); }
                    else $problems[] = $d['title'] . ': ' . (string) ($GLOBALS['waizBotLastError'] ?? 'Telegram refused. A bot can only delete its own post for 48 hours.');
                }
                $message = $done . ' removed from Telegram.';
                break;

            case 'edit':
                $title = mb_substr(trim((string) ($opts['title'] ?? '')), 0, 160);
                $body = mb_substr(trim((string) ($opts['body'] ?? '')), 0, 3000);
                if ($title === '') throw new DomainException('The post still needs a title.');
                $hasMedia = (json_decode((string) ($row['media_json'] ?? '[]'), true) ?: []) !== [] || trim((string) ($row['media_url'] ?? '')) !== '';
                $caption = '<b>' . waizBotEscape($title) . '</b>' . ($body !== '' ? "\n\n" . waizBotEscape($hasMedia ? mb_substr($body, 0, 800) : $body) : '');
                $reply = telegramAnnouncementReplyMarkup(json_decode((string) ($row['buttons_json'] ?? '[]'), true) ?: []);
                foreach ($targets as $d) {
                    $params = ['chat_id' => $d['chat_id'], 'message_id' => $d['message_id'], 'parse_mode' => 'HTML'];
                    if ($reply !== null) $params['reply_markup'] = $reply;
                    if ($hasMedia) $params['caption'] = $caption;
                    else { $params['text'] = $caption; $params['link_preview_options'] = ['is_disabled' => true]; }
                    $res = waizBotApiFor($bot, $hasMedia ? 'editMessageCaption' : 'editMessageText', $params);
                    // "message is not modified" means the text already matches.
                    if ($res !== null || stripos((string) ($GLOBALS['waizBotLastError'] ?? ''), 'not modified') !== false) $done++;
                    else $problems[] = $d['title'] . ': ' . (string) ($GLOBALS['waizBotLastError'] ?? 'Telegram refused the edit.');
                }
                if ($done > 0) {
                    $db->prepare('UPDATE waiz_telegram_announcements SET title = ?, description = ?, updated_at = NOW() WHERE id = ?')->execute([$title, $body, $announcementId]);
                }
                $message = $done . ' updated in Telegram.';
                break;

            case 'copy':
                // Send the SAME message again, into chats it never reached.
                $source = $targets[0] ?? null;
                foreach ($deliveries as $d) if (!$source && $d['can_manage']) $source = $d;
                if (!$source) throw new DomainException('This post has no live message to copy.');
                $into = array_values(array_filter(array_map('intval', (array) ($opts['into'] ?? []))));
                if (!$into) throw new DomainException('Choose where to send it.');
                $allowed = [];
                foreach (getBotBroadcastChats($bot) as $c) if (!empty($c['active']) && !empty($c['can_post'])) $allowed[(int) $c['chat_id']] = $c;
                $seed = $db->prepare("INSERT IGNORE INTO waiz_telegram_announcement_deliveries (announcement_id, chat_id, status, updated_at) VALUES (?,?, 'pending', NOW())");
                $mark = $db->prepare("UPDATE waiz_telegram_announcement_deliveries SET status='sent', message_id=?, sent_at=NOW(), deleted_at=NULL, error_text=NULL, updated_at=NOW() WHERE announcement_id=? AND chat_id=?");
                foreach ($into as $chatId) {
                    if (!empty($byChat[$chatId]['can_manage'])) {
                        $problems[] = (string) ($allowed[$chatId]['title'] ?? $chatId) . ': it already has this post.';
                        continue;
                    }
                    if (!isset($allowed[$chatId])) { $problems[] = 'A destination is not one this bot can post to.'; continue; }
                    $res = waizBotApiFor($bot, 'copyMessage', ['chat_id' => $chatId, 'from_chat_id' => $source['chat_id'], 'message_id' => $source['message_id']]);
                    if ($res === null) { $problems[] = (string) $allowed[$chatId]['title'] . ': ' . (string) ($GLOBALS['waizBotLastError'] ?? 'Telegram refused.'); continue; }
                    $seed->execute([$announcementId, $chatId]);
                    $mark->execute([(int) ($res['message_id'] ?? 0), $announcementId, $chatId]);
                    $done++;
                    // Keep the post's own destination list truthful.
                    $ids = array_values(array_unique(array_merge(array_map('intval', json_decode((string) ($row['target_ids_json'] ?? '[]'), true) ?: []), [$chatId])));
                    $db->prepare('UPDATE waiz_telegram_announcements SET target_ids_json = ? WHERE id = ?')->execute([json_encode($ids), $announcementId]);
                    $row['target_ids_json'] = json_encode($ids);
                }
                $message = $done . ' new ' . ($done === 1 ? 'destination has' : 'destinations have') . ' the post.';
                break;

            default:
                throw new DomainException('Unknown post action.');
        }

        return [
            'success' => $done > 0 || !$problems,
            'done' => $done,
            'message' => $message . ($problems ? ' ' . count($problems) . ' could not: ' . implode(' · ', array_slice($problems, 0, 3)) : ''),
            'problems' => $problems,
            'deliveries' => waizPostDeliveries($announcementId),
        ];
    }
}

<?php
declare(strict_types=1);
/**
 * Wipe all messages (owner, 2026-11-26): "when admin click in specific group chat the Wipe all Messages it should delete
 * all messages like the general or other topics in group chat … like it was fresh new group created" — and, the same day,
 * "admin can select whether it's General or a specific topic, like https://t.me/waizearnchat/3866, https://t.me/waizearnchat/1".
 *
 * Targets:
 *   all      the whole group, General and every topic. Telegram gives bots no way to read a chat's history, so the wipe walks
 *            the chat's message IDs from the newest one down (a supergroup has ONE ID sequence — General and every topic
 *            share it) and asks deleteMessages for 100 IDs at a time. This also reaches messages from before the group log.
 *   general  General only, and
 *   topic    one topic: exactly the message IDs the group log (shared/bot-group-messages.php) saw there in the last 48 hours
 *            — members', admins', channels', other bots' and our bots' own posts.
 * Nobody is banned or removed, and the topics themselves stay.
 *
 * What Telegram keeps (Bot API, deleteMessage limitations): messages older than 48 hours, and the "topic created" notices.
 * A batch Telegram refuses (it may refuse all 100 when one of them is such a message) is split 100 → 25 → 5 → 1, so every
 * deletable message around it still goes. In a whole-group walk, when every piece is refused only the newest piece is split
 * further (the older ones lie past the 48-hour line) and two fully refused batches in a row end the walk; the newest logged
 * or recorded message older than 48 hours marks that line in advance (else at most WAIZ_WIPE_DEPTH IDs are walked).
 * "Not found" (already deleted) counts as done — never as kept, so a long run of deleted IDs cannot end a walk early.
 *
 * A wipe is a job (waiz_bot_group_wipes): the dashboard drives it while the page is open and the minute scheduler finishes it
 * when the page is closed (one GET_LOCK per chat, so they never overlap). One running wipe per chat.
 */
require_once __DIR__ . '/bot-groups.php';
require_once __DIR__ . '/bot-group-messages.php';

const WAIZ_WIPE_BATCH = 100;      // deleteMessages takes 1–100 IDs
const WAIZ_WIPE_DEPTH = 50000;    // how far below the newest message an unrecorded history is walked
const WAIZ_WIPE_AGE = 172800;     // Telegram: bots delete only messages younger than 48 hours

function waizGroupWipeSchema(): void
{
    static $done = false;
    if ($done) return;
    $db = getDB();
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_wipes (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL,
        title VARCHAR(255) NOT NULL DEFAULT '', status VARCHAR(12) NOT NULL DEFAULT 'running',
        top_id BIGINT NOT NULL DEFAULT 0, floor_id BIGINT NOT NULL DEFAULT 0, cursor_id BIGINT NOT NULL DEFAULT 0,
        batches INT UNSIGNED NOT NULL DEFAULT 0, kept INT UNSIGNED NOT NULL DEFAULT 0, old_streak TINYINT UNSIGNED NOT NULL DEFAULT 0,
        reached_old TINYINT(1) NOT NULL DEFAULT 0, calls INT UNSIGNED NOT NULL DEFAULT 0, last_error VARCHAR(255) NOT NULL DEFAULT '',
        actor VARCHAR(64) NOT NULL DEFAULT '', created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, finished_at BIGINT NOT NULL DEFAULT 0,
        KEY idx_wipe_chat (bot, chat_id, id), KEY idx_wipe_status (status, updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Targets (second request, 2026-11-26): the table may already exist without these columns.
    $have = array_flip(array_map('strtolower', $db->query('SHOW COLUMNS FROM waiz_bot_group_wipes')->fetchAll(PDO::FETCH_COLUMN)));
    foreach (['scope' => "VARCHAR(8) NOT NULL DEFAULT 'all'", 'thread_id' => 'BIGINT NOT NULL DEFAULT 0', 'target' => "VARCHAR(128) NOT NULL DEFAULT ''",
              'total' => 'INT UNSIGNED NOT NULL DEFAULT 0', 'done_count' => 'INT UNSIGNED NOT NULL DEFAULT 0'] as $column => $definition) {
        if (!isset($have[$column])) $db->exec("ALTER TABLE waiz_bot_group_wipes ADD COLUMN `$column` $definition");
    }
    waizGroupLogSchema();
    $done = true;
}

function waizGroupWipeRow(int $id): ?array
{
    $q = getDB()->prepare('SELECT * FROM waiz_bot_group_wipes WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** The chat's latest wipe (any status), for the dashboard. */
function waizGroupWipeStatus(string $bot, int $chat): ?array
{
    waizGroupWipeSchema();
    $q = getDB()->prepare('SELECT * FROM waiz_bot_group_wipes WHERE bot = ? AND chat_id = ? ORDER BY id DESC LIMIT 1');
    $q->execute([$bot, $chat]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    return $row ? waizGroupWipeView($row) : null;
}

function waizGroupWipeView(array $w): array
{
    $scope = (string) ($w['scope'] ?? 'all');
    if ($scope === 'all') {
        $total = max(1, (int) $w['top_id'] - (int) $w['floor_id']);
        $checked = max(0, min($total, (int) $w['top_id'] - (int) $w['cursor_id']));
    } else {
        $total = max(1, (int) ($w['total'] ?? 0));
        $checked = max(0, min($total, (int) ($w['done_count'] ?? 0)));
    }
    if ($w['status'] === 'done') $checked = $total;
    return ['id' => (int) $w['id'], 'bot' => (string) $w['bot'], 'chat_id' => (string) $w['chat_id'], 'title' => (string) $w['title'],
        'scope' => $scope, 'thread_id' => (int) ($w['thread_id'] ?? 0), 'target' => (string) ($w['target'] ?? '') ?: 'General and every topic',
        'messages' => $scope === 'all' ? null : (int) ($w['total'] ?? 0),
        'status' => (string) $w['status'], 'checked' => $checked, 'total' => $total, 'percent' => (int) floor($checked * 100 / $total),
        'batches' => (int) $w['batches'], 'kept' => (int) $w['kept'], 'reached_old' => (bool) (int) $w['reached_old'],
        'last_error' => (string) $w['last_error'], 'started_at' => (int) $w['created_at'], 'finished_at' => (int) $w['finished_at']];
}

/** The chat as the dashboard registered it, and Telegram's live answer that the bot may delete messages there. */
function waizGroupWipeChat(string $bot, int $chat): array
{
    if ($chat >= 0 || $bot === '' || waizBotToken($bot) === '') throw new DomainException('Choose a connected group and its bot.');
    $settings = waizGroupSettings($chat, $bot);
    if (($settings['chat_type'] ?? '') !== 'supergroup') throw new DomainException('Wipe all messages works in supergroups (every group with topics is one). Channels and basic groups are not wiped.');
    $me = waizBotApiFor($bot, 'getMe');
    $member = is_array($me) ? waizBotApiFor($bot, 'getChatMember', ['chat_id' => $chat, 'user_id' => (int) ($me['id'] ?? 0)]) : null;
    if (!is_array($member) || ($member['status'] ?? '') !== 'administrator' || empty($member['can_delete_messages'])) {
        throw new DomainException('Make the bot an administrator with the Delete messages right in this chat, then try again. Nothing was deleted.');
    }
    return $settings;
}

/** "What to wipe" for the dashboard: General and every topic we know, with counts (shared/bot-group-messages.php). */
function waizGroupWipeTargets(string $bot, int $chat): array
{
    waizGroupWipeSchema();
    $settings = waizGroupSettings($chat, $bot);
    $t = waizGroupLogTargets($chat, (string) ($settings['username'] ?? ''));
    $info = waizBotApiFor($bot, 'getChat', ['chat_id' => $chat], 5);   // Telegram's own answer: a group with topics?
    $t['forum'] = is_array($info) ? !empty($info['is_forum']) : $t['topics'] !== [];
    $t['title'] = (string) ($settings['title'] ?? '');
    // "Everything, any age" (topic reset) needs Delete messages AND Manage topics; a reset whose topic was deleted but not
    // created again is offered to finish.
    $t['rights'] = $t['forum'] ? waizGroupTopicRights($bot, $chat) : ['delete' => false, 'topics' => false];
    $t['pending'] = waizGroupTopicPending($bot, $chat);
    return $t;
}

/** 'all' | 'general' | 'topic:<id>' | a topic link of this chat (…/1 = General) → [scope, topic id, label]. */
function waizGroupWipeTarget(string $target, int $chat, array $settings): array
{
    $target = trim($target);
    if ($target === '' || $target === 'all') return ['all', 0, 'General and every topic'];
    if ($target === 'general') return ['general', 0, 'General'];
    $username = (string) ($settings['username'] ?? '');
    if (preg_match('/^topic:(\d{1,10})$/D', $target, $m)) $thread = (int) $m[1];
    else {
        $thread = waizGroupTopicFromLink($target, $chat, $username);
        if ($thread === null) throw new DomainException('That is not a topic link of this group. Use a link like https://t.me/' . ($username !== '' ? $username : '<group>') . '/3866 (…/1 is General). Nothing was deleted.');
    }
    if ($thread <= 1) return ['general', 0, 'General'];
    $name = 'Topic ' . $thread;
    foreach (waizGroupLogTargets($chat, $username)['topics'] as $topic) if ((int) $topic['thread_id'] === $thread) { $name = (string) $topic['name']; break; }
    return ['topic', $thread, mb_substr($name, 0, 128)];
}

/** The newest message we know is older than 48 hours (every lower ID is older still), else a bounded depth. */
function waizGroupWipeFloor(string $bot, int $chat, int $top): int
{
    $cut = time() - WAIZ_WIPE_AGE - 600;   // 10 minutes of slack for clocks and the time the wipe itself takes
    $best = 0;
    foreach ([
        ['SELECT MAX(message_id) FROM waiz_bot_group_messages WHERE chat_id = ? AND sent_at < ?', [$chat, $cut]],
        ['SELECT MAX(message_id) FROM waiz_bot_moderation_events WHERE bot = ? AND chat_id = ? AND (CASE WHEN message_date > 0 THEN message_date ELSE created_at END) < ?', [$bot, $chat, $cut]],
        ['SELECT MAX(message_id) FROM waiz_bot_group_command_events WHERE bot = ? AND chat_id = ? AND created_at < ?', [$bot, $chat, $cut]],
        ['SELECT MAX(message_id) FROM waiz_bot_group_faq_events WHERE bot = ? AND chat_id = ? AND created_at < ?', [$bot, $chat, $cut]],
        ['SELECT MAX(message_id) FROM waiz_bot_command_reminders WHERE bot = ? AND chat_id = ? AND sent_at > 0 AND sent_at < ?', [$bot, $chat, $cut]],
    ] as [$sql, $args]) {
        try { $q = getDB()->prepare($sql); $q->execute($args); $best = max($best, (int) $q->fetchColumn()); } catch (Throwable $e) {}
    }
    if ($best <= 0 || $best >= $top) $best = max(0, $top - WAIZ_WIPE_DEPTH);
    return $best;
}

/** Start (or continue) a wipe of one chat. $confirm must be the typed word WIPE; $target as waizGroupWipeTarget(). */
function waizGroupWipeStart(string $bot, int $chat, string $confirm, string $actor = 'admin', string $target = 'all'): array
{
    if (strtoupper(trim($confirm)) !== 'WIPE') throw new DomainException('Type WIPE to confirm. Nothing was deleted.');
    waizGroupWipeSchema();
    $settings = waizGroupWipeChat($bot, $chat);
    [$scope, $thread, $label] = waizGroupWipeTarget($target, $chat, $settings);
    $db = getDB();
    $lock = 'waiz_wipe_start_' . substr(hash('sha256', $bot . ':' . $chat), 0, 40);
    $l = $db->prepare('SELECT GET_LOCK(?, 5)'); $l->execute([$lock]);
    if ((int) $l->fetchColumn() !== 1) throw new DomainException('A wipe of this chat is being started. Wait a moment.');
    try {
        $q = $db->prepare("SELECT * FROM waiz_bot_group_wipes WHERE bot = ? AND chat_id = ? AND status = 'running' ORDER BY id DESC LIMIT 1");
        $q->execute([$bot, $chat]);
        if ($run = $q->fetch(PDO::FETCH_ASSOC)) return waizGroupWipeView($run);   // one wipe per chat: just carry on
        $title = mb_substr((string) ($settings['title'] ?? ''), 0, 255);
        if ($scope !== 'all') {
            // General / one topic: exactly the IDs the group log saw there that a bot may still delete.
            $q = $db->prepare('SELECT COUNT(*) AS n, COALESCE(MAX(message_id), 0) AS top FROM waiz_bot_group_messages WHERE chat_id = ? AND thread_id = ? AND sent_at >= ?');
            $q->execute([$chat, $thread, time() - WAIZ_GROUP_LOG_DELETABLE]);
            $r = $q->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'top' => 0];
            if ((int) $r['n'] === 0) throw new DomainException($label . ' has no messages from the last 48 hours that the bot has seen, so there is nothing it may delete there (Telegram keeps older messages). Nothing was deleted.');
            $db->prepare("INSERT INTO waiz_bot_group_wipes (bot, chat_id, title, status, scope, thread_id, target, total, top_id, floor_id, cursor_id, actor, created_at, updated_at)
                          VALUES (?, ?, ?, 'running', ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)")
               ->execute([$bot, $chat, $title, $scope, $thread, $label, (int) $r['n'], (int) $r['top'], (int) $r['top'], mb_substr($actor, 0, 64), time(), time()]);
            return waizGroupWipeView(waizGroupWipeRow((int) $db->lastInsertId()));
        }
        // The whole group: the newest message ID from one silent note by the bot (General in a group with topics); it goes first.
        $probe = waizBotApiFor($bot, 'sendMessage', ['chat_id' => $chat, 'text' => '🧹', 'disable_notification' => true]);
        $top = is_array($probe) ? (int) ($probe['message_id'] ?? 0) : 0;
        if ($top <= 0) {
            $why = trim((string) ($GLOBALS['waizBotLastError'] ?? ''));
            throw new DomainException('The bot could not post in this chat to find its newest message' . ($why !== '' ? ' (' . $why . ')' : '') . '. Allow it to send messages, then try again. Nothing was deleted.');
        }
        $floor = waizGroupWipeFloor($bot, $chat, $top);
        $db->prepare("INSERT INTO waiz_bot_group_wipes (bot, chat_id, title, status, scope, thread_id, target, top_id, floor_id, cursor_id, actor, created_at, updated_at)
                      VALUES (?, ?, ?, 'running', 'all', 0, ?, ?, ?, ?, ?, ?, ?)")
           ->execute([$bot, $chat, $title, $label, $top, $floor, $top, mb_substr($actor, 0, 64), time(), time()]);
        return waizGroupWipeView(waizGroupWipeRow((int) $db->lastInsertId()));
    } finally {
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

/** One deleteMessages call: ok | refused | wait:<seconds> | fatal:<why> | error:<why>. */
function waizGroupWipeTry(string $bot, int $chat, array $ids): string
{
    $ok = waizBotApiFor($bot, 'deleteMessages', ['chat_id' => $chat, 'message_ids' => array_values($ids)], 15);
    if ($ok !== null) return 'ok';
    $why = (string) ($GLOBALS['waizBotLastError'] ?? '');
    if (preg_match('/retry after (\d+)/i', $why, $m)) return 'wait:' . max(1, (int) $m[1]);
    // Already gone: nothing to delete there (never "kept" — a long run of deleted IDs must not look like the 48-hour line).
    if (preg_match('/message to delete not found|MESSAGE_ID_INVALID|message identifier/i', $why)) return 'ok';
    // Checked before the fatal words: "MESSAGE_DELETE_FORBIDDEN" is a kept message, not a lost permission.
    if (preg_match('/can.?t be deleted|MESSAGE_DELETE_FORBIDDEN/i', $why)) return 'refused';
    if (preg_match('/not enough rights|have no rights|need administrator|CHAT_ADMIN_REQUIRED|was kicked|not a member|chat not found|Forbidden/i', $why)) return 'fatal:' . $why;
    return 'error:' . $why;
}

/**
 * One batch of up to 100 IDs (newest first). Where Telegram refuses, the batch is split 100 → 25 → 5 → 1 so every deletable
 * message around a kept one still goes. In a whole-group walk ($exhaustive false), when EVERY piece of a refused part is
 * refused only its newest piece is split further: the older pieces lie past the 48-hour line, the newest may straddle it.
 * Returns done (false = out of time / asked to wait / fatal), all_kept (nothing in the batch could be deleted), kept and
 * kept_ids (single messages Telegram refused), calls, wait, fatal, error.
 */
function waizGroupWipeBatch(string $bot, int $chat, array $ids, float $deadline, bool $exhaustive = false): array
{
    $out = ['done' => false, 'all_kept' => false, 'kept' => 0, 'kept_ids' => [], 'calls' => 0, 'wait' => 0, 'fatal' => '', 'error' => ''];
    $call = static function (array $part) use (&$out, $bot, $chat, $deadline): ?string {
        if (microtime(true) > $deadline) return null;
        $out['calls']++;
        $r = waizGroupWipeTry($bot, $chat, $part);
        if (str_starts_with($r, 'wait:')) { $out['wait'] = (int) substr($r, 5); return null; }
        if (str_starts_with($r, 'fatal:')) { $out['fatal'] = substr($r, 6); return null; }
        if (str_starts_with($r, 'error:')) { $out['error'] = substr($r, 6); return null; }
        return $r;
    };
    // $part was refused as a whole. true = something in it was deleted, false = all of it kept, null = interrupted.
    $split = static function (array $part, int $level) use (&$split, &$out, $call, $exhaustive): ?bool {
        if (count($part) === 1) { $out['kept']++; $out['kept_ids'][] = (int) $part[0]; return false; }
        $refused = []; $deleted = false;
        foreach (array_chunk($part, [25, 5, 1][$level] ?? 1) as $piece) {
            $r = $call($piece);
            if ($r === null) return null;
            if ($r === 'ok') $deleted = true; else $refused[] = $piece;
        }
        if (!$refused) return true;
        if (!$deleted && !$exhaustive) return $split($refused[0], $level + 1);
        $any = $deleted;
        foreach ($refused as $piece) {
            $r = $split($piece, $level + 1);
            if ($r === null) return null;
            $any = $any || $r;
        }
        return $any;
    };
    $r = $call($ids);
    if ($r === null) return $out;
    if ($r !== 'ok') {
        $res = $split($ids, 0);
        if ($res === null) return $out;
        $out['all_kept'] = $res === false;
    }
    $out['done'] = true;
    return $out;
}

/** Work on one wipe for up to $seconds; safe to call from the dashboard and the scheduler at the same time. */
function waizGroupWipeStep(int $id, float $seconds = 20.0): array
{
    waizGroupWipeSchema();
    $db = getDB();
    $w = waizGroupWipeRow($id);
    if (!$w) throw new DomainException('That wipe was not found.');
    if ($w['status'] !== 'running') return waizGroupWipeView($w);
    $lock = 'waiz_wipe_' . substr(hash('sha256', $w['bot'] . ':' . $w['chat_id']), 0, 40);
    $l = $db->prepare('SELECT GET_LOCK(?, 0)'); $l->execute([$lock]);
    if ((int) $l->fetchColumn() !== 1) return waizGroupWipeView($w) + ['busy' => true];
    try {
        $deadline = microtime(true) + max(2.0, $seconds);
        [$status, $error] = ($w['scope'] ?? 'all') === 'all' ? waizGroupWipeWalk($w, $deadline) : waizGroupWipeListed($w, $deadline);
        if ($status !== 'running' && $status !== '') {
            $db->prepare("UPDATE waiz_bot_group_wipes SET status = ?, last_error = ?, finished_at = ?, updated_at = ? WHERE id = ? AND status = 'running'")
               ->execute([$status, mb_substr($error, 0, 255), time(), time(), $id]);
        }
    } finally {
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
    return waizGroupWipeView(waizGroupWipeRow($id));
}

/** The whole group: walk the IDs down from the newest. Returns [status, error] ('' status = stopped meanwhile). */
function waizGroupWipeWalk(array $w, float $deadline): array
{
    $db = getDB();
    $id = (int) $w['id']; $bot = (string) $w['bot']; $chat = (int) $w['chat_id'];
    $cursor = (int) $w['cursor_id']; $floor = (int) $w['floor_id'];
    $errors = 0; $streak = (int) $w['old_streak'];
    $save = $db->prepare("UPDATE waiz_bot_group_wipes SET cursor_id = ?, batches = batches + 1, kept = kept + ?, old_streak = ?, calls = calls + ?, updated_at = ? WHERE id = ? AND status = 'running'");
    while ($cursor > $floor && microtime(true) < $deadline) {
        $low = max($floor + 1, $cursor - WAIZ_WIPE_BATCH + 1);
        $b = waizGroupWipeBatch($bot, $chat, range($cursor, $low), $deadline);
        if ($b['fatal'] !== '') return ['failed', $b['fatal']];
        if ($b['wait'] > 0) {                       // Telegram asked to slow down: wait, then the same batch again
            if (microtime(true) + $b['wait'] >= $deadline) return ['running', ''];
            sleep(min(30, $b['wait'])); continue;
        }
        if ($b['error'] !== '') {                   // a network hiccup: the same batch again, three times at most
            if (++$errors >= 3) return ['failed', $b['error']];
            usleep(500000); continue;
        }
        if (!$b['done']) return ['running', ''];    // out of time mid-batch: the next step redoes it (deleting twice is harmless)
        $errors = 0;
        $streak = $b['all_kept'] ? $streak + 1 : 0;
        $cursor = $low - 1;
        $save->execute([$cursor, $b['kept'], min(255, $streak), $b['calls'], time(), $id]);
        if ($save->rowCount() !== 1) return ['', ''];          // stopped from the dashboard meanwhile
        if ($streak >= 2) {                         // two whole batches older than 48 hours: everything below is older too
            $db->prepare('UPDATE waiz_bot_group_wipes SET reached_old = 1 WHERE id = ?')->execute([$id]);
            return ['done', ''];
        }
        usleep(150000);
    }
    return $cursor <= $floor ? ['done', ''] : ['running', ''];
}

/** General / one topic: the logged IDs of the last 48 hours, newest first, 100 at a time. Returns [status, error]. */
function waizGroupWipeListed(array $w, float $deadline): array
{
    $db = getDB();
    $id = (int) $w['id']; $bot = (string) $w['bot']; $chat = (int) $w['chat_id']; $thread = (int) $w['thread_id'];
    $cursor = (int) $w['cursor_id']; $errors = 0;
    $pick = $db->prepare('SELECT message_id FROM waiz_bot_group_messages WHERE chat_id = ? AND thread_id = ? AND message_id <= ? AND sent_at >= ? ORDER BY message_id DESC LIMIT ' . WAIZ_WIPE_BATCH);
    $save = $db->prepare("UPDATE waiz_bot_group_wipes SET cursor_id = ?, batches = batches + 1, kept = kept + ?, calls = calls + ?, done_count = done_count + ?, updated_at = ? WHERE id = ? AND status = 'running'");
    while (microtime(true) < $deadline) {
        $pick->execute([$chat, $thread, $cursor, time() - WAIZ_GROUP_LOG_DELETABLE]);
        $ids = array_map('intval', $pick->fetchAll(PDO::FETCH_COLUMN));
        if (!$ids) return ['done', ''];
        $b = waizGroupWipeBatch($bot, $chat, $ids, $deadline, true);
        if ($b['fatal'] !== '') return ['failed', $b['fatal']];
        if ($b['wait'] > 0) {
            if (microtime(true) + $b['wait'] >= $deadline) return ['running', ''];
            sleep(min(30, $b['wait'])); continue;
        }
        if ($b['error'] !== '') {
            if (++$errors >= 3) return ['failed', $b['error']];
            usleep(500000); continue;
        }
        if (!$b['done']) return ['running', ''];
        $errors = 0;
        // Gone or never there any more: forget them (a successful delete already did; "not found" ones too). Kept ones stay.
        $gone = array_values(array_diff($ids, $b['kept_ids']));
        if ($gone) $db->prepare('DELETE FROM waiz_bot_group_messages WHERE chat_id = ? AND message_id IN (' . implode(',', array_fill(0, count($gone), '?')) . ')')->execute(array_merge([$chat], $gone));
        $cursor = min($ids) - 1;
        $save->execute([$cursor, $b['kept'], $b['calls'], count($ids), time(), $id]);
        if ($save->rowCount() !== 1) return ['', ''];
        usleep(150000);
    }
    return ['running', ''];
}

function waizGroupWipeStop(int $id): array
{
    waizGroupWipeSchema();
    getDB()->prepare("UPDATE waiz_bot_group_wipes SET status = 'stopped', finished_at = ?, updated_at = ? WHERE id = ? AND status = 'running'")->execute([time(), time(), $id]);
    $w = waizGroupWipeRow($id);
    if (!$w) throw new DomainException('That wipe was not found.');
    return waizGroupWipeView($w);
}

/** The minute scheduler: finish wipes the dashboard is no longer driving (bounded by $seconds in total), prune the log. */
function waizGroupWipeWorker(float $seconds): array
{
    waizGroupWipeSchema();
    $out = ['log_pruned' => waizGroupLogPrune(5000)];
    $end = microtime(true) + $seconds;
    $rows = getDB()->query("SELECT id FROM waiz_bot_group_wipes WHERE status = 'running' AND updated_at < UNIX_TIMESTAMP() - 20 ORDER BY id LIMIT 3")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($rows as $id) {
        $left = $end - microtime(true);
        if ($left < 3.0) break;
        try { $v = waizGroupWipeStep((int) $id, $left - 1.0); $out[(int) $id] = $v['status'] . ' ' . $v['percent'] . '%'; }
        catch (Throwable $e) { error_log('Group wipe ' . $id . ': ' . $e->getMessage()); $out[(int) $id] = 'error'; }
    }
    return $out;
}

/* ------------------------------------------------------------------------------------------------------------------------
 * "Everything, any age" — topic reset (owner, 2026-11-26: "why only 48 hours, it should have an option to wipe all … the
 * bot deleting all members' chat"). Telegram refuses any bot's delete of a message older than 48 hours, but it deletes a
 * whole TOPIC with all its messages, any age (deleteForumTopic). Members of WAIZEARN CHAT chat only in topics (General is
 * announcements-only), so the bot deletes the topic and at once creates it again with the same name and icon
 * (createForumTopic). The topic's number changes (t.me/<group>/<number>): the language-chat links saved in Dashboard ›
 * Destinations, the group log and the bot's own reminders follow the new topic. General can never be deleted by anyone.
 * ---------------------------------------------------------------------------------------------------------------------- */
const WAIZ_TOPIC_COLORS = [7322096, 16766590, 13338331, 9367192, 16749490, 16478047];   // the only icon colours Telegram takes

function waizGroupTopicResetSchema(): void
{
    static $done = false;
    if ($done) return;
    getDB()->exec("CREATE TABLE IF NOT EXISTS waiz_bot_topic_resets (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL,
        old_thread BIGINT NOT NULL, new_thread BIGINT NOT NULL DEFAULT 0, name VARCHAR(128) NOT NULL DEFAULT '',
        icon_color INT NOT NULL DEFAULT 0, icon_emoji VARCHAR(64) NOT NULL DEFAULT '', status VARCHAR(10) NOT NULL DEFAULT 'deleting',
        links_updated INT NOT NULL DEFAULT 0, last_error VARCHAR(255) NOT NULL DEFAULT '', actor VARCHAR(64) NOT NULL DEFAULT '',
        created_at BIGINT NOT NULL, updated_at BIGINT NOT NULL, KEY idx_reset_chat (bot, chat_id, status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/** The bot's live rights in the chat: delete = Delete messages, topics = Manage topics. */
function waizGroupTopicRights(string $bot, int $chat): array
{
    $me = waizBotApiFor($bot, 'getMe');
    $m = is_array($me) ? waizBotApiFor($bot, 'getChatMember', ['chat_id' => $chat, 'user_id' => (int) ($me['id'] ?? 0)], 5) : null;
    $admin = is_array($m) && ($m['status'] ?? '') === 'administrator';
    return ['delete' => $admin && !empty($m['can_delete_messages']), 'topics' => $admin && !empty($m['can_manage_topics'])];
}

/** Resets whose topic was deleted but not created again (Telegram refused): the dashboard offers "Create it again". */
function waizGroupTopicPending(string $bot, int $chat): array
{
    waizGroupTopicResetSchema();
    $q = getDB()->prepare("SELECT id, old_thread, name, last_error, updated_at FROM waiz_bot_topic_resets WHERE bot = ? AND chat_id = ? AND status = 'deleted' ORDER BY id");
    $q->execute([$bot, $chat]);
    return array_map(static fn(array $r): array => ['id' => (int) $r['id'], 'old_thread' => (int) $r['old_thread'], 'name' => (string) $r['name'],
        'last_error' => (string) $r['last_error'], 'at' => (int) $r['updated_at']], $q->fetchAll(PDO::FETCH_ASSOC));
}

/** Create a topic, falling back to a plainer icon when Telegram refuses one (a custom emoji only some bots may use). */
function waizGroupTopicCreate(string $bot, int $chat, string $name, int $color, string $emoji): int
{
    $base = ['chat_id' => $chat, 'name' => $name];
    $colour = in_array($color, WAIZ_TOPIC_COLORS, true) ? ['icon_color' => $color] : [];
    $tries = [];
    if ($emoji !== '') $tries[] = $base + $colour + ['icon_custom_emoji_id' => $emoji];
    $tries[] = $base + $colour;
    if ($colour) $tries[] = $base;
    foreach ($tries as $payload) {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $r = waizBotApiFor($bot, 'createForumTopic', $payload, 10);
            if (is_array($r) && (int) ($r['message_thread_id'] ?? 0) > 1) return (int) $r['message_thread_id'];
            if (!preg_match('/retry after (\d+)/i', (string) ($GLOBALS['waizBotLastError'] ?? ''), $m)) break;
            sleep(min(5, max(1, (int) $m[1])));
        }
        if (preg_match('/not enough rights|CHAT_ADMIN_REQUIRED|Forbidden/i', (string) ($GLOBALS['waizBotLastError'] ?? ''))) break;
    }
    return 0;
}

/** After a reset: everything that pointed at the old topic points at the new one. Returns the saved links it moved. */
function waizGroupTopicRelink(int $chat, string $username, int $old, int $new, string $name, int $color, string $emoji): int
{
    $db = getDB();
    $moved = 0;
    try {   // the language-chat links saved in Dashboard › Destinations (Join to continue, /groupchats, the General reply)
        $rows = $db->query('SELECT lang, url FROM waiz_social_chats')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        foreach ($rows as $lang => $url) {
            if (waizGroupTopicFromLink((string) $url, $chat, $username) !== $old) continue;
            $fresh = preg_replace('~/' . $old . '(?:/\d{1,10})?/?$~', '/' . $new, (string) $url);
            if ($fresh === null || $fresh === $url) continue;
            $db->prepare('UPDATE waiz_social_chats SET url = ?, updated_at = NOW() WHERE lang = ?')->execute([$fresh, $lang]);
            $moved++;
        }
    } catch (Throwable $e) { error_log('Topic reset links: ' . $e->getMessage()); }
    $db->prepare('DELETE FROM waiz_bot_group_messages WHERE chat_id = ? AND thread_id = ?')->execute([$chat, $old]);
    $db->prepare('DELETE FROM waiz_bot_group_topics WHERE chat_id = ? AND thread_id = ?')->execute([$chat, $old]);
    $db->prepare('INSERT INTO waiz_bot_group_topics (chat_id, thread_id, name, icon_color, icon_emoji, seen_at) VALUES (?, ?, ?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE name = VALUES(name), icon_color = VALUES(icon_color), icon_emoji = VALUES(icon_emoji), seen_at = VALUES(seen_at)')
       ->execute([$chat, $new, $name, $color, $emoji, time()]);
    try { $db->prepare('UPDATE waiz_bot_command_reminders SET thread_id = ?, message_id = 0 WHERE chat_id = ? AND thread_id = ?')->execute([$new, $chat, $old]); }
    catch (Throwable $e) {}   // older installs without reminders
    // Waiz Chat (2026-11-27): whoever had this room as their room in the apps keeps it under its new number.
    if ($chat === -1004416172735) {
        try { $db->prepare('UPDATE waiz_chat_prefs SET thread_id = ? WHERE thread_id = ?')->execute([$new, $old]); }
        catch (Throwable $e) {}   // before the first chat use the table does not exist yet
    }
    return $moved;
}

/**
 * Reset one topic: every message in it, any age, is gone and the topic is new (same name and icon, new number).
 * $name: the topic's name — needed when the bot has not seen it yet. $confirm must be the typed word WIPE.
 */
function waizGroupTopicReset(string $bot, int $chat, int $thread, string $name, string $confirm, string $actor = 'admin'): array
{
    if (strtoupper(trim($confirm)) !== 'WIPE') throw new DomainException('Type WIPE to confirm. Nothing was deleted.');
    if ($thread <= 1) throw new DomainException('General cannot be reset — Telegram never lets anyone delete General. Use "Last 48 hours" for General. Nothing was deleted.');
    waizGroupWipeSchema();
    waizGroupTopicResetSchema();
    $settings = waizGroupWipeChat($bot, $chat);
    $rights = waizGroupTopicRights($bot, $chat);
    if (!$rights['topics']) throw new DomainException('Give the bot the "Manage topics" admin right in this group first, so it can create the topic again. Nothing was deleted.');
    $db = getDB();
    $q = $db->prepare('SELECT name, icon_color, icon_emoji FROM waiz_bot_group_topics WHERE chat_id = ? AND thread_id = ?');
    $q->execute([$chat, $thread]);
    $known = $q->fetch(PDO::FETCH_ASSOC) ?: ['name' => '', 'icon_color' => 0, 'icon_emoji' => ''];
    $name = mb_substr(trim(preg_replace('/\s+/u', ' ', $name) ?? '') ?: (string) $known['name'], 0, 128);
    if ($name === '') throw new DomainException('Type the topic\'s name so the bot can create it again. Nothing was deleted.');
    $color = (int) $known['icon_color']; $emoji = (string) $known['icon_emoji'];
    // The same lock as a wipe of this chat: never while a wipe is working on it.
    $lock = 'waiz_wipe_' . substr(hash('sha256', $bot . ':' . $chat), 0, 40);
    $l = $db->prepare('SELECT GET_LOCK(?, 5)'); $l->execute([$lock]);
    if ((int) $l->fetchColumn() !== 1) throw new DomainException('A wipe of this group is running. Wait for it to finish. Nothing was deleted.');
    try {
        $db->prepare("INSERT INTO waiz_bot_topic_resets (bot, chat_id, old_thread, name, icon_color, icon_emoji, status, actor, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 'deleting', ?, ?, ?)")
           ->execute([$bot, $chat, $thread, $name, $color, $emoji, mb_substr($actor, 0, 64), time(), time()]);
        $id = (int) $db->lastInsertId();
        $ok = waizBotApiFor($bot, 'deleteForumTopic', ['chat_id' => $chat, 'message_thread_id' => $thread], 20);
        if ($ok === null) {
            $why = (string) ($GLOBALS['waizBotLastError'] ?? '');
            // A topic that is already gone just gets created again; anything else changed nothing.
            if (!preg_match('/TOPIC_ID_INVALID|topic not found|thread not found|MESSAGE_THREAD_INVALID/i', $why)) {
                $db->prepare("UPDATE waiz_bot_topic_resets SET status = 'failed', last_error = ?, updated_at = ? WHERE id = ?")->execute([mb_substr($why, 0, 255), time(), $id]);
                throw new DomainException('Telegram did not delete the topic (' . ($why !== '' ? $why : 'no answer') . '). Nothing changed.');
            }
        }
        $db->prepare("UPDATE waiz_bot_topic_resets SET status = 'deleted', updated_at = ? WHERE id = ?")->execute([time(), $id]);
        return waizGroupTopicFinish($id, (string) ($settings['username'] ?? ''));
    } finally {
        $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

/** Create the topic of a reset again (also "Create it again" when Telegram refused the first time). */
function waizGroupTopicFinish(int $id, string $username = ''): array
{
    waizGroupTopicResetSchema();
    $db = getDB();
    $q = $db->prepare('SELECT * FROM waiz_bot_topic_resets WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    if (!$r) throw new DomainException('That topic reset was not found.');
    $chat = (int) $r['chat_id'];
    if ($r['status'] === 'created') return ['old' => (int) $r['old_thread'], 'new' => (int) $r['new_thread'], 'name' => (string) $r['name'], 'links_updated' => (int) $r['links_updated'],
        'link' => $username !== '' ? 'https://t.me/' . ltrim($username, '@') . '/' . (int) $r['new_thread'] : ''];
    if ($r['status'] !== 'deleted') throw new DomainException('That topic was not deleted, so there is nothing to create again.');
    $new = waizGroupTopicCreate((string) $r['bot'], $chat, (string) $r['name'], (int) $r['icon_color'], (string) $r['icon_emoji']);
    if ($new <= 1) {
        $why = (string) ($GLOBALS['waizBotLastError'] ?? '');
        $db->prepare('UPDATE waiz_bot_topic_resets SET last_error = ?, updated_at = ? WHERE id = ?')->execute([mb_substr($why, 0, 255), time(), $id]);
        throw new DomainException('The topic "' . $r['name'] . '" and all its messages were deleted, but Telegram did not create it again (' . ($why !== '' ? $why : 'no answer') . '). Press "Create it again".');
    }
    $moved = waizGroupTopicRelink($chat, $username, (int) $r['old_thread'], $new, (string) $r['name'], (int) $r['icon_color'], (string) $r['icon_emoji']);
    $db->prepare("UPDATE waiz_bot_topic_resets SET status = 'created', new_thread = ?, links_updated = ?, last_error = '', updated_at = ? WHERE id = ?")->execute([$new, $moved, time(), $id]);
    return ['old' => (int) $r['old_thread'], 'new' => $new, 'name' => (string) $r['name'], 'links_updated' => $moved,
        'link' => $username !== '' ? 'https://t.me/' . ltrim($username, '@') . '/' . $new : ''];
}

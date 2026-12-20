<?php
declare(strict_types=1);
/**
 * Chat cleanup for every bot (owner, 2026-11-29): "in every bot in dashboard a button delete all message of bot in subscriber
 * like all bot sended message like auto update, the user commands and bot replies to user will delete all, then a button
 * which when admin click it send our bots a message from commands /start".
 *
 * Telegram gives a bot no way to read a chat's history, so every private message is remembered by its id the moment it
 * passes (waiz_bot_dm_log): what our bots send — waizBotApiWithToken and the apps' own senders (Pald Earn, its broadcasts,
 * Tracearn, Promoters, the help guides) — and what people send them (waizBotHandleUpdate, the webhook of every bot).
 * Telegram lets a bot delete a message only while it is less than 48 hours old — its own, and in a private chat the
 * person's too — so the log keeps 3 days and anything older counts as "Telegram keeps it".
 *
 *   wipe   Delete all messages: every remembered message of the bot, chat by chat, 100 per deleteMessages call; a refused
 *          batch is split (100 → 25 → 5 → 1) down to the message Telegram keeps.
 *   start  Send the /start message: the bot's own /start card (Dashboard › Bot Broadcast › Commands), to every subscriber,
 *          exactly as they would get it after pressing Start (their own invite link in its buttons).
 *
 * Jobs (waiz_bot_dm_jobs): one running per bot and kind. The open dashboard drives steps and the minute scheduler
 * (telegram_schedule.php 'dm_jobs') finishes them when the page is closed — one runner per job at a time (GET_LOCK).
 * Logging never throws and runs no DDL (a sender may be inside a transaction); the tables are made by waizDmSchema().
 */

if (!function_exists('waizDmLog')) {

define('WAIZ_DM_KEEP', 3 * 86400);          // log rows kept
define('WAIZ_DM_DELETABLE', 47 * 3600 + 1800); // Telegram's 48-hour line, with half an hour of margin

/** The main database (the one the bots' subscriber lists live in), from any app. */
function waizDmDb(): ?PDO
{
    if (function_exists('getDB')) { try { $db = getDB(); if ($db instanceof PDO) return $db; } catch (Throwable $e) {} }
    require_once __DIR__ . '/app-dbs.php';
    return function_exists('waizMainPdo') ? waizMainPdo() : null;
}

/** Tables. Never inside a transaction (DDL would commit it). */
function waizDmSchema(PDO $db): void
{
    static $done = false;
    if ($done || $db->inTransaction()) return;
    $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_dm_log (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, message_id BIGINT NOT NULL,
        incoming TINYINT(1) NOT NULL DEFAULT 0, sent_at INT UNSIGNED NOT NULL,
        PRIMARY KEY (bot, chat_id, message_id), KEY idx_dm_sent (sent_at)) $t");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_dm_jobs (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        bot VARCHAR(32) NOT NULL, kind VARCHAR(8) NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'running',
        actor VARCHAR(80) NOT NULL DEFAULT '', cursor_id BIGINT NOT NULL DEFAULT 0, total INT NOT NULL DEFAULT 0,
        chats_done INT NOT NULL DEFAULT 0, deleted INT NOT NULL DEFAULT 0, kept INT NOT NULL DEFAULT 0,
        sent INT NOT NULL DEFAULT 0, failed INT NOT NULL DEFAULT 0, next_at INT UNSIGNED NOT NULL DEFAULT 0,
        note VARCHAR(255) NOT NULL DEFAULT '', created_at INT UNSIGNED NOT NULL, updated_at INT UNSIGNED NOT NULL,
        finished_at INT UNSIGNED NOT NULL DEFAULT 0, KEY idx_dm_jobs (bot, kind, status)) $t");
    $done = true;
}

/* ============================================================================================================== the log */

/** The bot a token belongs to (waizBotRegistry), '' when unknown. */
function waizDmBotOfToken(string $token): string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        if (function_exists('waizBotRegistry')) foreach (waizBotRegistry() as $slug => $row) { $tk = (string) ($row['token'] ?? ''); if ($tk !== '') $map[hash('sha256', $tk)] = (string) $slug; }
    }
    return $map[hash('sha256', $token)] ?? '';
}

/** Message ids in a Bot API result: one Message, a list (an album), or MessageId objects (copyMessages). */
function waizDmIdsOf(mixed $result): array
{
    if (!is_array($result)) return [];
    if (isset($result['message_id'])) return [(int) $result['message_id']];
    $ids = [];
    foreach ($result as $m) if (is_array($m) && isset($m['message_id'])) $ids[] = (int) $m['message_id'];
    return $ids;
}

/** Remember messages of one private chat ($incoming: the person sent them). Never throws. */
function waizDmLog(string $bot, int $chatId, array $ids, bool $incoming = false): void
{
    if ($bot === '' || $chatId <= 0) return;
    $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), static fn(int $i): bool => $i > 0));
    if (!$ids) return;
    try {
        $db = waizDmDb();
        if (!$db) return;
        $rows = []; $args = []; $now = time();
        foreach (array_slice($ids, 0, 20) as $id) { $rows[] = '(?,?,?,?,?)'; array_push($args, $bot, $chatId, $id, $incoming ? 1 : 0, $now); }
        $db->prepare('INSERT IGNORE INTO waiz_bot_dm_log (bot, chat_id, message_id, incoming, sent_at) VALUES ' . implode(',', $rows))->execute($args);
    } catch (Throwable $e) { /* a missing table (first minutes after the upload) or a busy database never blocks a send */ }
}

/** Forget messages that are gone (deleted by one of our bots). Never throws. */
function waizDmForget(string $bot, int $chatId, array $ids): void
{
    $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $i): bool => $i > 0));
    if ($bot === '' || $chatId <= 0 || !$ids) return;
    try {
        $db = waizDmDb();
        if ($db) $db->prepare('DELETE FROM waiz_bot_dm_log WHERE bot = ? AND chat_id = ? AND message_id IN (' . implode(',', $ids) . ')')->execute([$bot, $chatId]);
    } catch (Throwable $e) {}
}

/** One Bot API call that succeeded, from any of our senders: a private message sent → remembered, deleted → forgotten. */
function waizDmLogApi(string $bot, string $method, array $payload, mixed $result): void
{
    $chat = (int) ($payload['chat_id'] ?? 0);
    if ($bot === '' || $chat <= 0) return;
    if ($method === 'deleteMessage') { waizDmForget($bot, $chat, [(int) ($payload['message_id'] ?? 0)]); return; }
    if ($method === 'deleteMessages') { waizDmForget($bot, $chat, (array) ($payload['message_ids'] ?? [])); return; }
    if (preg_match('/^(send[A-Z]|copyMessages?$|forwardMessages?$)/', $method)) waizDmLog($bot, $chat, waizDmIdsOf($result));
}

/* ============================================================================================================== jobs */

/** Can its messages be deleted now: [chats, messages] younger than 48 hours, and how many older ones Telegram keeps. */
function waizDmStats(PDO $db, string $bot): array
{
    $cut = time() - WAIZ_DM_DELETABLE;
    $q = $db->prepare('SELECT COUNT(DISTINCT chat_id) chats, COUNT(*) n, COALESCE(SUM(sent_at < ?), 0) older, COALESCE(SUM(incoming = 1 AND sent_at >= ?), 0) theirs FROM waiz_bot_dm_log WHERE bot = ?');
    $q->execute([$cut, $cut, $bot]);
    $r = $q->fetch(PDO::FETCH_ASSOC) ?: [];
    $older = (int) ($r['older'] ?? 0);
    return ['chats' => (int) ($r['chats'] ?? 0), 'messages' => (int) ($r['n'] ?? 0) - $older, 'older' => $older, 'theirs' => (int) ($r['theirs'] ?? 0)];
}

/** The bot's /start card (Commands), or null when it has none switched on. */
function waizDmStartCard(string $bot): ?array
{
    try {
        $svc = dirname(__DIR__) . '/dashboard/services/StartCardService.php';
        if (!is_file($svc)) return null;
        require_once $svc;
        $card = StartCardService::get($bot);
        if (!$card || empty($card['is_enabled']) || trim((string) ($card['title'] ?? '')) === '') return null;
        return ['title' => (string) $card['title'], 'body' => mb_substr(trim((string) ($card['body'] ?? '')), 0, 160)];
    } catch (Throwable $e) { error_log('Chat cleanup start card (' . $bot . '): ' . $e->getMessage()); return null; }
}

/** People who started the bot and still can be reached. */
function waizDmAudience(PDO $db, string $bot): int
{
    if (function_exists('ensureTelegramBotSubscribersSchema')) ensureTelegramBotSubscribersSchema($db);
    $q = $db->prepare('SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE bot = ? AND active = 1 AND telegram_id > 0');
    $q->execute([$bot]);
    return (int) $q->fetchColumn();
}

function waizDmJob(PDO $db, int $id): ?array
{
    $q = $db->prepare('SELECT * FROM waiz_bot_dm_jobs WHERE id = ?');
    $q->execute([$id]);
    $r = $q->fetch(PDO::FETCH_ASSOC);
    return $r ?: null;
}

/** What the dashboard shows for one bot: what can be deleted, who gets /start, the latest job of each kind. */
function waizDmStatus(string $bot): array
{
    $db = waizDmDb();
    if (!$db) throw new RuntimeException('The database is not reachable.');
    waizDmSchema($db);
    $jobs = [];
    foreach (['wipe', 'start'] as $kind) {
        $q = $db->prepare('SELECT * FROM waiz_bot_dm_jobs WHERE bot = ? AND kind = ? ORDER BY id DESC LIMIT 1');
        $q->execute([$bot, $kind]);
        $jobs[$kind] = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    $since = (int) ($db->query('SELECT COALESCE(MIN(sent_at), 0) FROM waiz_bot_dm_log')->fetchColumn() ?: 0);
    return ['bot' => $bot, 'stats' => waizDmStats($db, $bot), 'audience' => waizDmAudience($db, $bot), 'start_card' => waizDmStartCard($bot),
            'jobs' => $jobs, 'log_since' => $since, 'ready' => function_exists('waizBotToken') && waizBotToken($bot) !== ''];
}

/** Start a job ('wipe' | 'start') for one bot; a job of that kind already running is returned instead. */
function waizDmJobStart(string $bot, string $kind, string $actor): array
{
    if (!in_array($kind, ['wipe', 'start'], true)) throw new InvalidArgumentException('Unknown job.');
    if (!function_exists('waizBotRegistry') || !isset(waizBotRegistry()[$bot])) throw new InvalidArgumentException('Choose a configured bot.');
    if (!function_exists('waizBotToken') || waizBotToken($bot) === '') throw new DomainException('This bot has no API token yet.');
    $db = waizDmDb();
    if (!$db) throw new RuntimeException('The database is not reachable.');
    waizDmSchema($db);
    $q = $db->prepare("SELECT * FROM waiz_bot_dm_jobs WHERE bot = ? AND kind = ? AND status = 'running' ORDER BY id DESC LIMIT 1");
    $q->execute([$bot, $kind]);
    if ($running = $q->fetch(PDO::FETCH_ASSOC)) return $running;
    if ($kind === 'start' && !waizDmStartCard($bot)) throw new DomainException('This bot has no /start message switched on — set it in Commands first.');
    $total = $kind === 'wipe' ? waizDmStats($db, $bot)['chats'] : waizDmAudience($db, $bot);
    if ($total <= 0) throw new DomainException($kind === 'wipe' ? 'There is nothing to delete — no message from the last 48 hours is remembered for this bot.' : 'This bot has no subscribers to send it to.');
    $now = time();
    $db->prepare('INSERT INTO waiz_bot_dm_jobs (bot, kind, status, actor, total, created_at, updated_at) VALUES (?, ?, \'running\', ?, ?, ?, ?)')
       ->execute([$bot, $kind, mb_substr($actor, 0, 80), $total, $now, $now]);
    return waizDmJob($db, (int) $db->lastInsertId()) ?? [];
}

function waizDmJobStop(int $id): array
{
    $db = waizDmDb();
    if (!$db) throw new RuntimeException('The database is not reachable.');
    waizDmSchema($db);
    $db->prepare("UPDATE waiz_bot_dm_jobs SET status = 'stopped', note = 'Stopped from the dashboard.', updated_at = ?, finished_at = ? WHERE id = ? AND status = 'running'")->execute([time(), time(), $id]);
    return waizDmJob($db, $id) ?? [];
}

/** Telegram's "retry after N" in the last error, else 0. */
function waizDmRetryAfter(string $error): int
{
    return preg_match('/retry after (\d+)/i', $error, $m) ? max(1, min(3600, (int) $m[1])) : 0;
}

/**
 * Delete ids in one private chat. Returns ['deleted' => n, 'kept' => n, 'gone' => chat unreachable, 'retry' => seconds].
 * A refused batch is split 100 → 25 → 5 → 1: what Telegram still refuses alone, it keeps.
 */
function waizDmDeleteBatch(string $bot, int $chat, array $ids): array
{
    $out = ['deleted' => 0, 'kept' => 0, 'gone' => false, 'retry' => 0];
    if (!$ids) return $out;
    $ok = waizBotApiFor($bot, 'deleteMessages', ['chat_id' => $chat, 'message_ids' => array_values($ids)]);
    if ($ok !== null && $ok !== false) { $out['deleted'] = count($ids); return $out; }
    $err = (string) ($GLOBALS['waizBotLastError'] ?? '');
    if ($retry = waizDmRetryAfter($err)) { $out['retry'] = $retry; return $out; }
    if (preg_match('/forbidden|blocked|chat not found|deactivated|kicked|user not found/i', $err)) { $out['gone'] = true; $out['kept'] = count($ids); return $out; }
    if (count($ids) === 1) { $out['kept'] = 1; return $out; }
    $size = count($ids) > 25 ? 25 : (count($ids) > 5 ? 5 : 1);
    foreach (array_chunk(array_values($ids), $size) as $part) {
        $r = waizDmDeleteBatch($bot, $chat, $part);
        $out['deleted'] += $r['deleted']; $out['kept'] += $r['kept'];
        if ($r['retry'] || $r['gone']) { $out['retry'] = $r['retry']; $out['gone'] = $r['gone']; break; }
    }
    return $out;
}

/** One step of a job, for at most $budget seconds. Returns the job as it stands after the step. */
function waizDmJobStep(int $id, float $budget = 12.0): array
{
    $db = waizDmDb();
    if (!$db) throw new RuntimeException('The database is not reachable.');
    waizDmSchema($db);
    $job = waizDmJob($db, $id);
    if (!$job || $job['status'] !== 'running' || (int) $job['next_at'] > time()) return $job ?? [];
    if ((int) $db->query("SELECT GET_LOCK('waiz_dm_job_" . (int) $id . "', 0)")->fetchColumn() !== 1) return $job;   // another runner has it
    @set_time_limit((int) max(30, ceil($budget) + 30));
    $until = microtime(true) + $budget;
    $bot = (string) $job['bot'];
    $save = $db->prepare('UPDATE waiz_bot_dm_jobs SET cursor_id = ?, chats_done = ?, deleted = ?, kept = ?, sent = ?, failed = ?, next_at = ?, note = ?, status = ?, updated_at = ?, finished_at = ? WHERE id = ?');
    $state = ['cursor' => (int) $job['cursor_id'], 'chats' => (int) $job['chats_done'], 'deleted' => (int) $job['deleted'], 'kept' => (int) $job['kept'],
              'sent' => (int) $job['sent'], 'failed' => (int) $job['failed'], 'next_at' => 0, 'note' => (string) $job['note'], 'status' => 'running'];
    $persist = static function () use ($save, &$state, $id): void {
        $now = time();
        $save->execute([$state['cursor'], $state['chats'], $state['deleted'], $state['kept'], $state['sent'], $state['failed'], $state['next_at'],
                        mb_substr($state['note'], 0, 255), $state['status'], $now, $state['status'] === 'running' ? 0 : $now, $id]);
    };
    try {
        if ($job['kind'] === 'wipe') {
            $cut = time() - WAIZ_DM_DELETABLE;
            $chatsQ = $db->prepare('SELECT DISTINCT chat_id FROM waiz_bot_dm_log WHERE bot = ? AND chat_id > ? ORDER BY chat_id LIMIT 40');
            $idsQ = $db->prepare('SELECT message_id, sent_at FROM waiz_bot_dm_log WHERE bot = ? AND chat_id = ? ORDER BY message_id DESC');
            while (microtime(true) < $until) {
                $chatsQ->execute([$bot, $state['cursor']]);
                $chats = array_map('intval', $chatsQ->fetchAll(PDO::FETCH_COLUMN));
                if (!$chats) { $state['status'] = 'done'; break; }
                foreach ($chats as $chat) {
                    if (microtime(true) >= $until) break 2;
                    $idsQ->execute([$bot, $chat]);
                    $fresh = []; $old = 0;
                    foreach ($idsQ->fetchAll(PDO::FETCH_ASSOC) as $m) { if ((int) $m['sent_at'] < $cut) $old++; else $fresh[] = (int) $m['message_id']; }
                    $stop = false;
                    foreach (array_chunk($fresh, 100) as $batch) {
                        $r = waizDmDeleteBatch($bot, $chat, $batch);
                        if ($r['retry']) { $state['next_at'] = time() + $r['retry']; $state['note'] = 'Telegram asked to slow down; continuing in ' . $r['retry'] . ' s.'; $stop = true; break; }
                        $state['deleted'] += $r['deleted']; $state['kept'] += $r['kept'];
                        if ($r['gone']) { $state['failed']++; break; }
                    }
                    if ($stop) break 2;
                    // This chat is finished: its remembered messages are gone or kept by Telegram.
                    $state['kept'] += $old;
                    $db->prepare('DELETE FROM waiz_bot_dm_log WHERE bot = ? AND chat_id = ?')->execute([$bot, $chat]);
                    $state['cursor'] = $chat; $state['chats']++;
                }
                $persist();
            }
        } else {
            $card = waizDmStartCard($bot);
            if (!$card) { $state['status'] = 'failed'; $state['note'] = 'The /start message was switched off.'; }
            else {
                if (function_exists('ensureTelegramBotSubscribersSchema')) ensureTelegramBotSubscribersSchema($db);
                $peopleQ = $db->prepare('SELECT telegram_id, first_name, username FROM waiz_telegram_bot_subscribers WHERE bot = ? AND active = 1 AND telegram_id > ? ORDER BY telegram_id LIMIT 50');
                $gone = $db->prepare("UPDATE waiz_telegram_bot_subscribers SET active = 0, bot_status = 'unreachable', blocked_at = NOW() WHERE telegram_id = ? AND bot = ?");
                while (microtime(true) < $until && $state['status'] === 'running') {
                    $peopleQ->execute([$bot, $state['cursor']]);
                    $people = $peopleQ->fetchAll(PDO::FETCH_ASSOC);
                    if (!$people) { $state['status'] = 'done'; break; }
                    foreach ($people as $p) {
                        if (microtime(true) >= $until) break 2;
                        $tg = (int) $p['telegram_id'];
                        $name = trim((string) ($p['first_name'] ?? '')) ?: trim((string) ($p['username'] ?? ''));
                        $GLOBALS['waizBotLastError'] = '';
                        $ok = function_exists('waizBotSendReply') && waizBotSendReply($tg, 'start', $name, '', $tg, $bot);
                        if ($ok) $state['sent']++;
                        else {
                            $err = (string) ($GLOBALS['waizBotLastError'] ?? '');
                            if ($retry = waizDmRetryAfter($err)) { $state['next_at'] = time() + $retry; $state['note'] = 'Telegram asked to slow down; continuing in ' . $retry . ' s.'; break 2; }
                            $state['failed']++;
                            if (preg_match('/forbidden|blocked|chat not found|deactivated|kicked/i', $err)) $gone->execute([$tg, $bot]);
                        }
                        $state['cursor'] = $tg; $state['chats']++;
                        usleep(80000);   // ≈ 12 people a second: a card with a picture is two messages, under Telegram's ~30/s
                    }
                    $persist();
                }
            }
        }
        if ($state['status'] === 'done') $state['note'] = $job['kind'] === 'wipe'
            ? 'Finished: ' . number_format($state['deleted']) . ' deleted' . ($state['kept'] ? ', ' . number_format($state['kept']) . ' kept by Telegram (older than 48 hours or not deletable)' : '') . '.'
            : 'Finished: sent to ' . number_format($state['sent']) . ($state['failed'] ? ', ' . number_format($state['failed']) . ' could not be reached' : '') . '.';
        $persist();
    } catch (Throwable $e) {
        error_log('Chat cleanup job ' . $id . ': ' . $e->getMessage());
        $state['status'] = 'failed'; $state['note'] = 'Stopped by an error: ' . mb_substr($e->getMessage(), 0, 180);
        try { $persist(); } catch (Throwable $e2) {}
    } finally {
        try { $db->query("SELECT RELEASE_LOCK('waiz_dm_job_" . (int) $id . "')"); } catch (Throwable $e) {}
    }
    return waizDmJob($db, $id) ?? [];
}

/** The minute scheduler: forget what Telegram no longer lets anyone delete, and carry on every running job. */
function waizDmWorker(float $budget = 12.0): array
{
    $db = waizDmDb();
    if (!$db) return ['error' => 'no database'];
    waizDmSchema($db);
    $pruned = $db->prepare('DELETE FROM waiz_bot_dm_log WHERE sent_at < ? LIMIT 5000');
    $pruned->execute([time() - WAIZ_DM_KEEP]);
    $out = ['pruned' => $pruned->rowCount(), 'jobs' => []];
    $until = microtime(true) + $budget;
    foreach ($db->query("SELECT id FROM waiz_bot_dm_jobs WHERE status = 'running' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        $left = $until - microtime(true);
        if ($left < 2.0) break;
        $job = waizDmJobStep((int) $id, $left);
        $out['jobs'][] = ['id' => (int) $id, 'status' => (string) ($job['status'] ?? ''), 'deleted' => (int) ($job['deleted'] ?? 0), 'sent' => (int) ($job['sent'] ?? 0)];
    }
    return $out;
}

}

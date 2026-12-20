<?php
declare(strict_types=1);

/**
 * Bot Broadcast API (Announcements › Bot Broadcast), 2026-09-22.
 *
 *   overview           every bot with its reachable audience (counted in SQL)
 *   list               the last 40 broadcasts with live delivery counts
 *   save   (multipart) create a broadcast — everyone or one person, now or later
 *   process            push the next delivery batch (Telegram is rate limited)
 *   search             find one person to message (all apps + bare subscribers)
 *   stop               cancel a scheduled broadcast / stop one that is sending
 *   retry              send the failed deliveries of one broadcast again
 *   delete             remove a broadcast and anything still queued for it
 *
 * The same business functions as the legacy admin_action handlers
 * (telegram_user_notifications.php), so both surfaces behave identically.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__, 2) . '/telegram_user_notifications.php';

$started = microtime(true);
$reply = static function (array $payload, int $status = 200) use ($started): never {
    $payload['ms'] = (int) round((microtime(true) - $started) * 1000);
    dashJson($payload, $status);
};
if (!dashAuthenticated()) $reply(['success' => false, 'message' => 'Your dashboard session ended. Sign in again.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $reply(['success' => false, 'message' => 'POST required.'], 405);

$isUpload = !empty($_FILES);
$input = $isUpload ? $_POST : dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');
$db = getDB();

/** A configured bot slug, or the default. */
$botOf = static function (string $slug): string {
    $slug = trim($slug);
    return $slug !== '' && isset(waizBotRegistry()[$slug]) ? $slug : waizBotDefaultSlug();
};

try {
    waizEnsureTelegramUserBroadcastSchema($db);
    waizEnsureTelegramUserNotificationSchema($db);
    ensureTelegramBotSubscribersSchema($db);

    switch ($op) {
        case 'overview': {
            $bots = [];
            $known = 0;
            try { $known = (int) $db->query('SELECT COUNT(DISTINCT COALESCE(NULLIF(telegram_id,0),NULLIF(tg_user_id,0))) FROM users WHERE COALESCE(telegram_id,tg_user_id,0) > 0')->fetchColumn(); } catch (Throwable $e) {}
            $sub = $db->prepare('SELECT COUNT(*) total, COALESCE(SUM(active=1),0) active, COALESCE(SUM(active=0),0) inactive FROM waiz_telegram_bot_subscribers WHERE bot = ?');
            foreach (waizBotRegistry() as $slug => $meta) {
                $slug = (string) $slug;
                $sub->execute([$slug]);
                $c = $sub->fetch(PDO::FETCH_ASSOC) ?: [];
                $eligible = (int) ($c['active'] ?? 0);
                $appPlayers = 0;
                if (empty($meta['app_users']) && in_array($slug, ['hearnify', 'paldearn', 'tracearn'], true)) {
                    // A broadcast also reaches the app's own players (waizBotAppPlayers, 2026-11-14).
                    try { $all = count(waizTelegramBroadcastRecipients($db, $slug, true)); $appPlayers = max(0, $all - $eligible); $eligible = $all; } catch (Throwable $e) {}
                }
                if (!empty($meta['app_users'])) {
                    try {
                        $q = $db->prepare('SELECT COUNT(*) FROM (SELECT COALESCE(telegram_id,tg_user_id,0) t FROM users WHERE COALESCE(telegram_id,tg_user_id,0) > 0
                                           UNION SELECT telegram_id FROM waiz_telegram_bot_subscribers WHERE active = 1 AND bot = ?) x');
                        $q->execute([$slug]);
                        $eligible = (int) $q->fetchColumn();
                    } catch (Throwable $e) {}
                }
                $bots[] = ['slug' => $slug, 'label' => (string) ($meta['label'] ?? $slug), 'username' => (string) ($meta['username'] ?? ''),
                           'ready' => waizBotToken($slug) !== '', 'app_users' => !empty($meta['app_users']),
                           'eligible' => $eligible, 'active' => (int) ($c['active'] ?? 0), 'inactive' => (int) ($c['inactive'] ?? 0), 'tracked' => (int) ($c['total'] ?? 0),
                           'known_users' => !empty($meta['app_users']) ? $known : 0, 'app_players' => $appPlayers];
            }
            $pending = (int) $db->query("SELECT COUNT(*) FROM waiz_telegram_user_notifications WHERE status = 'pending' OR (status = 'failed' AND attempts < 5)")->fetchColumn();
            $reply(['success' => true, 'bots' => $bots, 'queue' => $pending, 'default_bot' => waizBotDefaultSlug()]);
        }

        case 'list': {
            $rows = $db->query('SELECT id,title,message,bot,target_telegram_id,target_label,buttons_json,button_columns,media_json,status,scheduled_at,sent_count,failed_count,error_text,created_at,updated_at
                                FROM waiz_telegram_user_broadcasts ORDER BY id DESC LIMIT 40')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $stats = $db->prepare("SELECT COALESCE(SUM(status='sent'),0) sent, COALESCE(SUM(status='failed'),0) failed, COALESCE(SUM(status='pending'),0) pending FROM waiz_telegram_user_notifications WHERE event_key = ?");
            foreach ($rows as &$r) {
                $stats->execute(['broadcast_' . (int) $r['id']]);
                $s = $stats->fetch(PDO::FETCH_ASSOC) ?: [];
                $r['sent_count'] = (int) ($s['sent'] ?? $r['sent_count']);
                $r['failed_count'] = (int) ($s['failed'] ?? $r['failed_count']);
                $r['pending_count'] = (int) ($s['pending'] ?? 0);
                if ($r['status'] === 'sending' && $r['pending_count'] === 0) $r['status'] = $r['failed_count'] > 0 ? 'sent_with_errors' : 'sent';
                $r['buttons'] = json_decode((string) ($r['buttons_json'] ?? '[]'), true) ?: [];
                $r['media'] = json_decode((string) ($r['media_json'] ?? '[]'), true) ?: [];
                unset($r['buttons_json'], $r['media_json']);
            }
            unset($r);
            $reply(['success' => true, 'broadcasts' => $rows]);
        }

        case 'save': {
            $bot = $botOf((string) ($input['bot'] ?? ''));
            $media = [];
            // Live ranking pictures first, as the composer lists them (2026-11-29): each is drawn when the broadcast goes
            // out (waizTgDeliver → shared/live-media.php), so a scheduled one shows the board of its own day.
            require_once dirname(__DIR__, 2) . '/shared/live-media.php';
            $live = json_decode((string) ($input['media_live'] ?? '[]'), true);
            foreach (is_array($live) ? $live : [] as $marker) {
                $marker = trim((string) $marker);
                if (!waizLiveMediaIs($marker) || in_array($marker, array_column($media, 'url'), true)) continue;
                $media[] = ['url' => $marker, 'kind' => 'image', 'mime' => 'image/jpeg'];
                if (count($media) >= 5) break;
            }
            if (count($media) < 5 && !empty($_FILES['media']) && is_array($_FILES['media'])) {
                $set = $_FILES['media'];
                $names = is_array($set['name'] ?? null) ? $set['name'] : [($set['name'] ?? '')];
                foreach ($names as $i => $name) {
                    $file = is_array($set['name'] ?? null)
                        ? ['name' => $name, 'type' => $set['type'][$i] ?? '', 'tmp_name' => $set['tmp_name'][$i] ?? '', 'error' => $set['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $set['size'][$i] ?? 0]
                        : $set;
                    if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
                    $up = saveAnnouncementMediaUpload($file);
                    if (empty($up['success'])) throw new DomainException((string) ($up['message'] ?? 'A media file could not be uploaded.'));
                    $media[] = ['url' => rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/') . '/' . ltrim((string) $up['url'], '/'),
                                'kind' => (string) ($up['kind'] ?? ''), 'mime' => (string) ($up['mime'] ?? '')];
                    if (count($media) >= 5) break;
                }
            }
            try { $buttons = waizTelegramSubscriberButtonsFromInput(['buttons_json' => (string) ($input['buttons_json'] ?? '[]')]); }
            catch (InvalidArgumentException $e) { throw new DomainException($e->getMessage()); }
            $when = trim((string) ($input['scheduled_at'] ?? ''));
            $out = waizCreateTelegramUserBroadcast([
                'bot' => $bot, 'title' => (string) ($input['title'] ?? ''), 'message' => (string) ($input['message'] ?? ''),
                'scheduled_at' => $when, 'target_telegram_id' => (int) ($input['target_telegram_id'] ?? 0),
                'target_label' => (string) ($input['target_label'] ?? ''), 'buttons' => $buttons,
                'button_columns' => max(1, min(4, (int) ($input['button_columns'] ?? 1))), 'media_items' => $media,
                // Telegram's own delivery options: arrive without a sound, and
                // stop the message being forwarded or saved.
                'silent' => !empty($input['silent']), 'protect' => !empty($input['protect']),
            ]);
            if (empty($out['success'])) throw new DomainException((string) ($out['message'] ?? 'The broadcast could not be saved.'));
            if ($when === '') {
                @set_time_limit(120);
                waizProcessTelegramUserBroadcasts(1, (int) $out['id']);
                $batch = waizProcessTelegramUserNotifications($media ? 20 : 100, 'broadcast_' . (int) $out['id']);
                $out['delivered_now'] = (int) ($batch['sent'] ?? 0);
                // The rest goes out right after this answer (PHP-FPM / LiteSpeed), then with the minute worker (2026-11-14).
                if ((int) ($input['target_telegram_id'] ?? 0) <= 0) waizDrainAfterResponse('broadcast_' . (int) $out['id']);
                $out['message'] = (int) ($input['target_telegram_id'] ?? 0) > 0
                    ? ($out['delivered_now'] > 0 ? 'Delivered.' : 'Queued — Telegram has not confirmed delivery yet.')
                    : 'Sending through @' . waizBotUsername($bot) . ' · ' . $out['delivered_now'] . ' delivered in the first batch; the rest follow automatically.';
            }
            if (function_exists('logDashboardActivity')) { try { logDashboardActivity('bot_broadcast_save', 'telegram', (int) $out['id'], $bot . ': ' . mb_substr((string) ($input['title'] ?? ''), 0, 80)); } catch (Throwable $e) {} }
            $reply($out);
        }

        case 'process': {
            @set_time_limit(120);
            waizProcessTelegramUserBroadcasts(3);
            $batch = waizDrainTelegramUserNotifications(25.0);   // keep sending for up to 25 s, every bot in turn
            require_once dirname(__DIR__, 2) . '/shared/payout-reviews.php';
            require_once dirname(__DIR__, 2) . '/shared/payout-receipt-outbox.php';
            $reviewQueued = 0; $reviewSkipped = 0; $receiptSent = 0; $reviewByApp = [];
            foreach (['learnify', 'hearnify', 'paldearn'] as $reviewApp) {
                foreach ([$reviewApp, 'company'] as $deliveryBot) {
                    try {
                        $result = waizPayoutReviewQueueInvites($db, $reviewApp, 20, $deliveryBot);
                        $queued = (int) ($result['queued'] ?? 0); $skipped = (int) ($result['skipped'] ?? 0);
                        $reviewByApp[$reviewApp][$deliveryBot] = ['queued' => $queued, 'skipped' => $skipped];
                        $reviewQueued += $queued;
                        $reviewSkipped += $skipped;
                    } catch (Throwable $e) { error_log('Keep sending review invites (' . $reviewApp . ' via ' . $deliveryBot . '): ' . $e->getMessage()); }
                }
            }
            try {
                $receiptBatch = waizFlushReceiptOutbox($db, 30, null, null, 20.0);
                $receiptSent = (int) ($receiptBatch['sent'] ?? 0);
            } catch (Throwable $e) { error_log('Keep sending payout receipt queue: ' . $e->getMessage()); }
            $broadcastLeft = (int) $db->query("SELECT COUNT(*) FROM waiz_telegram_user_notifications WHERE status = 'pending' OR (status = 'failed' AND attempts < 5)")->fetchColumn();
            $receiptLeft = 0;
            try { $receiptLeft = (int) $db->query("SELECT COUNT(*) FROM waiz_payout_receipt_outbox WHERE status IN ('pending','retry','sending')")->fetchColumn(); } catch (Throwable $e) {}
            $left = $broadcastLeft + $receiptLeft;
            $sent = (int) ($batch['sent'] ?? 0) + $receiptSent;
            $message = $sent . ' delivered';
            if ($reviewQueued) $message .= ' · ' . $reviewQueued . ' new Learnify/Hearnify/Pald Earn review invite' . ($reviewQueued === 1 ? '' : 's') . ' queued across app bots and @waizearn_bot';
            if ($reviewSkipped) $message .= ' · ' . $reviewSkipped . ' skipped (no reachable bot chat or no approved payout value)';
            $paldQueued = (int) ($reviewByApp['paldearn']['paldearn']['queued'] ?? 0) + (int) ($reviewByApp['paldearn']['company']['queued'] ?? 0);
            $paldSkipped = (int) ($reviewByApp['paldearn']['paldearn']['skipped'] ?? 0) + (int) ($reviewByApp['paldearn']['company']['skipped'] ?? 0);
            $message .= ' · Pald Earn review invites: ' . $paldQueued . ' queued via @paldearn_bot / @waizearn_bot; ' . $paldSkipped . ' not queued (already invited, no eligible payout or no reachable bot chat)';
            $message .= ' · ' . $left . ' still queued.';
            $reply(['success' => true, 'sent' => $sent, 'queue' => $left, 'review_invites' => $reviewQueued, 'review_invites_by_app' => $reviewByApp, 'message' => $message]);
        }

        case 'search': {
            $term = trim((string) ($input['term'] ?? ''));
            $bot = $botOf((string) ($input['bot'] ?? ''));
            if (mb_strlen($term) < 2) $reply(['success' => true, 'results' => []]);
            $like = '%' . $term . '%';
            $out = [];
            $push = static function (array $row) use (&$out): void {
                $tg = (int) $row['telegram_id'];
                if ($tg <= 0 || isset($out[$tg])) return;
                $out[$tg] = $row;
            };
            try {
                $q = $db->prepare("SELECT id, username, user_code, COALESCE(telegram_id, tg_user_id, 0) AS telegram_id, created_at FROM users
                                   WHERE username LIKE ? OR user_code LIKE ? OR CAST(id AS CHAR) = ? OR CAST(COALESCE(telegram_id, tg_user_id, 0) AS CHAR) = ?
                                   ORDER BY (COALESCE(telegram_id, tg_user_id, 0) > 0) DESC, username LIMIT 12");
                $q->execute([$like, $like, $term, $term]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $push(['telegram_id' => (int) $r['telegram_id'], 'app' => 'learnify', 'label' => (string) ($r['username'] ?: 'user'),
                           'ref' => '#' . (int) $r['id'] . ($r['user_code'] ? ' · ' . $r['user_code'] : ''), 'joined' => (string) ($r['created_at'] ?? '')]);
                }
            } catch (Throwable $e) {}
            try {
                if (function_exists('getPaldearnDashboardDB') && ($pe = getPaldearnDashboardDB())) {
                    $q = $pe->prepare('SELECT id, username, COALESCE(tg_id,0) AS telegram_id, created_at FROM pe_users WHERE username LIKE ? OR CAST(id AS CHAR) = ? OR CAST(COALESCE(tg_id,0) AS CHAR) = ? ORDER BY username LIMIT 8');
                    $q->execute([$like, $term, $term]);
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $push(['telegram_id' => (int) $r['telegram_id'], 'app' => 'paldearn', 'label' => (string) ($r['username'] ?: 'player'), 'ref' => '#' . (int) $r['id'], 'joined' => (string) ($r['created_at'] ?? '')]);
                }
            } catch (Throwable $e) {}
            try {
                if (function_exists('hfHasDatabase') && hfHasDatabase()) {
                    $q = getHearnifyDB()->prepare('SELECT id, username, first_name, telegram_id, created_at FROM hf_users WHERE username LIKE ? OR first_name LIKE ? OR CAST(id AS CHAR) = ? OR CAST(telegram_id AS CHAR) = ? ORDER BY username LIMIT 8');
                    $q->execute([$like, $like, $term, $term]);
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $push(['telegram_id' => (int) $r['telegram_id'], 'app' => 'hearnify', 'label' => (string) ($r['username'] ?: $r['first_name'] ?: 'listener'), 'ref' => '#' . (int) $r['id'], 'joined' => (string) ($r['created_at'] ?? '')]);
                }
            } catch (Throwable $e) {}
            try {
                // started_at — this table has no created_at (the legacy search asked
                // for one, threw, and never found a bare subscriber).
                $q = $db->prepare('SELECT telegram_id, username, first_name, started_at FROM waiz_telegram_bot_subscribers
                                   WHERE active = 1 AND bot = ? AND (username LIKE ? OR first_name LIKE ? OR CAST(telegram_id AS CHAR) = ?) ORDER BY username LIMIT 8');
                $q->execute([$bot, $like, $like, $term]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $push(['telegram_id' => (int) $r['telegram_id'], 'app' => 'subscriber', 'label' => (string) ($r['username'] ?: $r['first_name'] ?: 'subscriber'), 'ref' => (string) $r['telegram_id'], 'joined' => (string) ($r['started_at'] ?? '')]);
            } catch (Throwable $e) {}
            // Who has pressed Start on THIS bot — only they can receive it.
            $ids = array_keys($out);
            $started = [];
            if ($ids) {
                $marks = implode(',', array_fill(0, count($ids), '?'));
                $q = $db->prepare("SELECT telegram_id FROM waiz_telegram_bot_subscribers WHERE active = 1 AND bot = ? AND telegram_id IN ($marks)");
                $q->execute(array_merge([$bot], $ids));
                $started = array_flip(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []));
            }
            $appUsers = !empty(waizBotRegistry()[$bot]['app_users']);
            foreach ($out as $tg => &$r) {
                $r['started'] = isset($started[$tg]);
                // A bot the players log in through can reach every linked account.
                $r['reachable'] = $r['started'] || ($appUsers && $r['app'] === 'learnify');
            }
            unset($r);
            $rows = array_values($out);
            usort($rows, static fn(array $a, array $b): int => [$b['reachable'], $b['started']] <=> [$a['reachable'], $a['started']]);
            $reply(['success' => true, 'results' => array_slice($rows, 0, 20)]);
        }

        case 'stop': {
            $id = (int) ($input['id'] ?? 0);
            $row = $db->prepare('SELECT status FROM waiz_telegram_user_broadcasts WHERE id = ?');
            $row->execute([$id]);
            $status = (string) ($row->fetchColumn() ?: '');
            if ($status === '') throw new DomainException('That broadcast no longer exists.');
            if (!in_array($status, ['scheduled', 'sending'], true)) throw new DomainException('Only a scheduled or sending broadcast can be stopped.');
            $removed = $db->prepare("DELETE FROM waiz_telegram_user_notifications WHERE event_key = ? AND status IN ('pending','failed')");
            $removed->execute(['broadcast_' . $id]);
            $db->prepare("UPDATE waiz_telegram_user_broadcasts SET status = 'cancelled', updated_at = NOW() WHERE id = ?")->execute([$id]);
            $reply(['success' => true, 'message' => $status === 'scheduled' ? 'Scheduled broadcast cancelled.' : 'Stopped · ' . $removed->rowCount() . ' queued message(s) will not be sent.']);
        }

        case 'retry': {
            $id = (int) ($input['id'] ?? 0);
            $q = $db->prepare("UPDATE waiz_telegram_user_notifications SET status = 'pending', attempts = 0, error_text = NULL, updated_at = NOW() WHERE event_key = ? AND status = 'failed'");
            $q->execute(['broadcast_' . $id]);
            $n = $q->rowCount();
            if ($n === 0) throw new DomainException('Nothing failed in that broadcast.');
            $db->prepare("UPDATE waiz_telegram_user_broadcasts SET status = 'sending', updated_at = NOW() WHERE id = ? AND status <> 'cancelled'")->execute([$id]);
            @set_time_limit(120);
            $batch = waizProcessTelegramUserNotifications(100, 'broadcast_' . $id);
            $reply(['success' => true, 'message' => $n . ' failed message(s) sent again · ' . (int) ($batch['sent'] ?? 0) . ' delivered now.']);
        }

        case 'delete': {
            $id = (int) ($input['id'] ?? 0);
            $db->prepare("DELETE FROM waiz_telegram_user_notifications WHERE event_key = ? AND status IN ('pending','failed')")->execute(['broadcast_' . $id]);
            $db->prepare('DELETE FROM waiz_telegram_user_broadcasts WHERE id = ?')->execute([$id]);
            $reply(['success' => true, 'message' => 'Broadcast removed from history.']);
        }
    }
    $reply(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    $reply(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Broadcasts API (' . $op . '): ' . $e->getMessage());
    $why = (string) preg_replace('/\d{6,}:[A-Za-z0-9_-]{25,}/', '[token]', $e->getMessage());
    $reply(['success' => false, 'message' => ($e instanceof PDOException ? 'Database error: ' : 'Server error: ') . mb_substr($why, 0, 220)], 500);
}

<?php
declare(strict_types=1);
/**
 * Automatic updates — every bot's own event board (2026-09-23).
 *
 *   GET  ?bot=hearnify   the bot's events, tokens and reach
 *   POST action=save     the whole board in one transaction
 *   POST action=test     one event to one Telegram id, right now
 *   POST action=run      one event to the bot's whole audience, right now
 *
 * A save may carry one image per event: multipart, file field image[<event>].
 * Backend: shared/bot-autopilot.php.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/telegram_user_notifications.php';
// The bot registry lives in bot_functions.php; without it every bot answers
// "not configured" and nothing can be saved (the same miss that broke
// api/reminders.php and api/destinations.php).
require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__, 2) . '/shared/bot-autopilot.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);

/** Only bots that actually have a token can send anything. */
function autoBotList(): array
{
    $out = [];
    foreach (waizBotRegistry() as $slug => $row) {
        $out[] = [
            'slug' => $slug,
            'label' => (string) ($row['label'] ?? ucfirst($slug)),
            'username' => function_exists('waizBotUsername') ? (string) waizBotUsername($slug) : '',
            'ready' => function_exists('waizBotToken') && waizBotToken($slug) !== '',
            'events' => count(waizAutoCatalog()[$slug] ?? []),
            'launch_buttons' => waizBotUpdateLinks($slug),
        ];
    }
    return $out;
}

function autoBotPayload(string $bot): array
{
    $rows = waizAutoRows($bot);
    $on = 0;
    foreach ($rows as $r) if (!empty($r['enabled'])) $on++;
    $reach = 0;
    try { $reach = count(waizTelegramBroadcastRecipients(getDB(), $bot)); } catch (Throwable $e) {}
    $chats = [];
    try { $chats = array_map(static fn(array $c): array => ['chat_id' => (string) (int) $c['chat_id'], 'title' => (string) ($c['title'] ?: $c['chat_id'])], waizAutoGroupChats(getDB(), $bot)); } catch (Throwable $e) {}
    // An update that makes its own pictures (the Sunday ranking pictures): can this server draw them?
    $pictures = null;
    foreach ($rows as $r) if (($r['images'] ?? '') !== '') {
        require_once dirname(__DIR__, 2) . '/shared/rank-images.php';
        $pictures = wzriEngine();
        break;
    }
    return [
        'bot' => $bot,
        'events' => $rows,
        // The groups & channels an update can be sent to (Who receives it › Selected).
        'chats' => $chats,
        'tokens' => waizAutoTokens($bot),
        'enabled_count' => $on,
        'reach' => $reach,
        'ready' => function_exists('waizBotToken') && waizBotToken($bot) !== '',
        'pictures' => $pictures,
    ];
}

/** Draw an update's own pictures now (Make pictures now · Send test · Send now). Throws with the reason when none could be made. */
function autoPictures(string $bot, array $row, bool $fresh): array
{
    if (($row['images'] ?? '') === '') return $row;
    $row = waizAutoPictures($bot, $row, $fresh);
    if (!empty($row['images_busy'])) throw new DomainException('The pictures are being made right now — try again in a few seconds.');
    if (!empty($row['images_error']) && count(waizAutoMediaList($row)) < 1) throw new DomainException('The pictures could not be made: ' . $row['images_error']);
    return $row;
}

$fallback = static function (): string {
    foreach (array_keys(waizBotRegistry()) as $slug) if (waizBotToken($slug) !== '') return $slug;
    return 'learnify';
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $bot = (string) ($_GET['bot'] ?? '');
    if (!isset(waizBotRegistry()[$bot])) $bot = $fallback();
    try {
        dashJson(['success' => true, 'bots' => autoBotList()] + autoBotPayload($bot));
    } catch (Throwable $e) {
        error_log('Automatic updates (read): ' . $e->getMessage());
        dashJson(['success' => false, 'message' => 'The automatic updates could not be loaded.'], 500);
    }
}

$in = dashInput();
dashRequireCsrf($in);
$bot = (string) ($in['bot'] ?? '');
$action = (string) ($in['action'] ?? 'save');
try {
    if (!isset(waizBotRegistry()[$bot])) throw new InvalidArgumentException('Choose a configured bot.');
    $events = $in['events'] ?? [];
    if (is_string($events)) $events = json_decode($events, true) ?: [];
    if (!is_array($events)) $events = [];

    /* One image or video for an update's media list (up to five, 2026-11-15): stored like every announcement upload,
       answered with its public https:// address; the board's Save then keeps it in that update's list. */
    if ($action === 'upload_media') {
        $file = $_FILES['media'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new InvalidArgumentException('Choose an image or video.');
        $up = saveAnnouncementMediaUpload($file);
        if (empty($up['success'])) throw new InvalidArgumentException((string) ($up['message'] ?? 'The file could not be uploaded.'));
        $kind = (string) ($up['kind'] ?? '');
        if (!in_array($kind, ['image', 'video'], true)) throw new InvalidArgumentException('An automatic update can carry images and videos only.');
        $url = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/') . '/' . ltrim((string) $up['url'], '/');
        dashJson(['success' => true, 'message' => 'Uploaded.', 'url' => $url, 'kind' => $kind, 'preview' => '../' . ltrim((string) $up['url'], '/')]);
    }

    if ($action === 'save') {
        /* One image per event: the file arrives as image[<event key>], is stored
           the same way every announcement image is, and is written onto that
           event's row before the board is saved — so a failed save never leaves
           an orphan reference behind. */
        if (!empty($_FILES['image']['name']) && is_array($_FILES['image']['name'])) {
            foreach (array_keys($_FILES['image']['name']) as $key) {
                $err = (int) ($_FILES['image']['error'][$key] ?? UPLOAD_ERR_NO_FILE);
                if ($err === UPLOAD_ERR_NO_FILE) continue;
                $one = ['name' => $_FILES['image']['name'][$key], 'type' => $_FILES['image']['type'][$key], 'tmp_name' => $_FILES['image']['tmp_name'][$key], 'error' => $err, 'size' => $_FILES['image']['size'][$key]];
                $up = saveAnnouncementMediaUpload($one);
                if (empty($up['success'])) throw new InvalidArgumentException((string) ($up['message'] ?? 'The image could not be uploaded.'));
                if (($up['kind'] ?? '') !== 'image') throw new InvalidArgumentException('An automatic update can only carry an image.');
                $url = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/') . '/' . ltrim((string) $up['url'], '/');
                foreach ($events as &$row) if ((string) ($row['event_key'] ?? '') === (string) $key) $row['image_url'] = $url;
                unset($row);
            }
        }
        $out = waizAutoSave($bot, $events);
        dashJson(['success' => true, 'message' => $out['message']] + autoBotPayload($bot));
    }

    // Make pictures now (2026-11-29): the Sunday ranking pictures drawn this minute and kept as the update's media.
    if ($action === 'pictures') {
        $key = (string) ($in['event_key'] ?? '');
        $row = null;
        foreach (waizAutoRows($bot) as $r) if ($r['event_key'] === $key) $row = $r;
        if (!$row || ($row['images'] ?? '') === '') throw new InvalidArgumentException('This update does not make its own pictures.');
        // An update never saved has no row to keep them in yet.
        waizAutoEnsureSchema();
        getDB()->prepare("INSERT IGNORE INTO waiz_bot_auto_events (bot, event_key, label, schedule_kind, weekdays, send_time, title, body, buttons_json, to_groups, to_subscribers, is_enabled, is_custom)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 0, 0, 0)")
            ->execute([$bot, $key, (string) $row['label'], (string) $row['schedule_kind'], (string) $row['weekdays'], (string) $row['send_time'], (string) $row['title'], (string) $row['body'], json_encode($row['buttons'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        $row = autoPictures($bot, $row, true);
        $n = count(waizAutoMediaList($row));
        dashJson(['success' => true, 'message' => $n . ' ' . ($n === 1 ? 'picture' : 'pictures') . ' made from this week’s rankings' . (!empty($row['images_error']) ? ' (' . $row['images_error'] . ')' : '') . '.',
                  'pictures_error' => (string) ($row['images_error'] ?? '')] + autoBotPayload($bot));
    }

    if ($action === 'test' || $action === 'run') {
        if (waizBotToken($bot) === '') throw new InvalidArgumentException('That bot has no API token yet.');
        $key = (string) ($in['event_key'] ?? '');
        $row = null;
        foreach (waizAutoRows($bot) as $r) if ($r['event_key'] === $key) $row = $r;
        if (!$row) throw new InvalidArgumentException('That update no longer exists — save the board first.');
        if (trim((string) $row['title']) === '') throw new InvalidArgumentException('Give the update a title before sending it.');
        // The Sunday ranking pictures: drawn now, from the rankings as they stand (owner, 2026-11-29).
        $row = autoPictures($bot, $row, true);
        $db = getDB();
        waizEnsureTelegramUserNotificationSchema($db);
        $ctx = waizAutoContextFor($bot, $row);
        $recipients = waizTelegramBroadcastRecipients($db, $bot);
        if ($action === 'test') {
            /* A test is ONE message to ONE chat, delivered right now — never
               through the shared queue (2026-10-07). It used to be queued and
               sent only when no other delivery run held the queue's lock, so
               behind a big send it waited in line while the dashboard already
               said "Test sent", and a Telegram refusal ("chat not found") was
               reported as sent too. It is now the scheduled message exactly —
               same text, image and buttons — and the answer is Telegram's own. */
            $target = (int) ($in['telegram_id'] ?? 0);
            if ($target <= 0) throw new InvalidArgumentException('Enter the Telegram id this test should go to.');
            $one = null;
            foreach ($recipients as $u) if ((int) $u['telegram_id'] === $target) $one = $u;
            $one = $one ?: ['user_id' => 0, 'telegram_id' => $target, 'name' => 'Ka-Waiz', 'user_code' => '', 'language' => '', 'country' => ''];
            $message = waizAutoNoticeMessage([['title' => waizAutoRender($bot, (string) $row['title'], $one, $ctx),
                                               'body' => waizAutoRender($bot, (string) $row['body'], $one, $ctx)]]);
            // The member's own buttons, as the schedule builds them (Auto Start opens THEIR invite, Share is their card).
            // Using the saved url left Auto Start and Share with no address (2026-11-25).
            $buttons = waizAutoButtonsFor((array) $row['buttons'], $bot, $target);
            $media = waizAutoMediaItems($row);
            $out = waizTgDeliver($bot, $target, $message, $buttons, (int) $row['button_columns'], $media, !empty($row['silent']) ? ['disable_notification' => true] : [], true);
            // Kept in the delivery history like every other message (Bot insights).
            $db->prepare("INSERT IGNORE INTO waiz_telegram_user_notifications (event_key,user_id,telegram_id,message,buttons_json,button_columns,media_json,bot,status,attempts,error_text,sent_at,created_at,updated_at)
                          VALUES (?,?,?,?,?,?,?,?,?,1,?,?,NOW(),NOW())")
               ->execute(['autotest_' . $bot . '_' . $key . '_' . date('YmdHis'), (int) $one['user_id'], $target, $message,
                          json_encode($buttons, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), max(1, min(4, (int) $row['button_columns'])),
                          json_encode($media, JSON_UNESCAPED_SLASHES), $bot, $out['ok'] ? 'sent' : 'failed',
                          $out['ok'] ? null : mb_substr($out['error'], 0, 500), $out['ok'] ? date('Y-m-d H:i:s') : null]);
            if (!$out['ok']) {
                $err = $out['error'] !== '' ? $out['error'] : 'Telegram did not answer';
                $username = '@' . (waizBotUsername($bot) ?: $bot);
                $hint = match (true) {
                    (bool) preg_match('/chat not found|user not found/i', $err) => ' Telegram does not know this chat yet: open ' . $username . ' with that account and press Start, then send the test again.',
                    (bool) preg_match('/blocked|deactivated/i', $err) => ' That account has blocked ' . $username . ' — unblock it, then send the test again.',
                    (bool) preg_match('/url|button/i', $err) => ' Check the update\'s button links (each must be a full https:// address).',
                    default => '',
                };
                throw new DomainException('Not delivered — Telegram said: ' . $err . '.' . $hint);
            }
            dashJson(['success' => true, 'queued' => 0, 'sent' => 1, 'buttons' => $out['buttons'],
                'message' => 'Delivered to ' . $target . ' with ' . $out['buttons'] . ' button' . ($out['buttons'] === 1 ? '' : 's') . ' — exactly what members receive.'] + autoBotPayload($bot));
        }
        // Who receives it (2026-11-25): subscribers when switched on, and all or only the selected groups & channels.
        $toPeople = !empty($row['subscribers']) ? $recipients : [];
        $groupChats = !empty($row['groups']) ? waizAutoGroupChats($db, $bot, (array) ($row['group_ids'] ?? [])) : [];
        if (!$toPeople && !$groupChats) {
            throw new InvalidArgumentException(!empty($row['subscribers']) || !empty($row['groups'])
                ? 'Nobody to send to yet — no subscriber has started this bot and it posts in none of the chosen groups or channels.'
                : 'Choose who receives this update (subscribers, groups & channels, or both), then save.');
        }
        // A manual send carries its own key, so it never blocks — or is blocked
        // by — the scheduled copy of the same event.
        $eventKey = 'autorun_' . $bot . '_' . $key . '_' . date('YmdHis');
        $media = json_encode(waizAutoMediaItems($row), JSON_UNESCAPED_SLASHES);
        $templates = (array) $row['buttons'];
        // Only plain links: one keyboard for everyone; Auto Start / Share are each member's own (as the schedule does).
        $personal = (bool) array_filter($templates, static fn(array $b): bool => ($b['type'] ?? 'link') !== 'link');
        $buttons = json_encode(waizAutoButtonsFor($templates, $bot, 0), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $ins = $db->prepare("INSERT IGNORE INTO waiz_telegram_user_notifications (event_key,user_id,telegram_id,message,buttons_json,button_columns,media_json,bot,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?, 'pending', NOW(), NOW())");
        $n = 0;
        foreach ($toPeople as $u) {
            // The same text the scheduled send and the test use (waizAutoNoticeMessage).
            $message = waizAutoNoticeMessage([['title' => waizAutoRender($bot, (string) $row['title'], $u, $ctx),
                                               'body' => waizAutoRender($bot, (string) $row['body'], $u, $ctx)]]);
            $mine = $personal ? json_encode(waizAutoButtonsFor($templates, $bot, (int) $u['telegram_id']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $buttons;
            $ins->execute([$eventKey, (int) $u['user_id'], (int) $u['telegram_id'], $message, $mine, max(1, min(4, (int) $row['button_columns'])), $media, $bot]);
            $n += $ins->rowCount();
        }
        // The bot's groups & channels too, when the update says so (2026-11-15). Their own keys, delivered by the queue.
        $groups = 0;
        if ($groupChats) {
            $groupButtons = json_encode(array_values(array_filter(waizAutoButtonsFor($templates, $bot, 0, true), static fn(array $b): bool => filter_var($b['url'] ?? '', FILTER_VALIDATE_URL) !== false)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            foreach ($groupChats as $chat) {
                $cid = (int) $chat['chat_id'];
                $everyone = ['user_id' => 0, 'telegram_id' => $cid, 'name' => 'everyone', 'user_code' => '', 'language' => '', 'country' => ''];
                $message = waizAutoNoticeMessage([['title' => waizAutoRender($bot, (string) $row['title'], $everyone, $ctx), 'body' => waizAutoRender($bot, (string) $row['body'], $everyone, $ctx)]]);
                $ins->execute(['grpnow_' . $bot . '_' . substr($key, 0, 40) . '_' . date('YmdHis') . '_' . $cid, 0, $cid, $message, $groupButtons, max(1, min(4, (int) $row['button_columns'])), $media, $bot]);
                $groups += $ins->rowCount();
            }
        }
        $sent = waizProcessTelegramUserNotifications(max(1, min(200, $n)), $eventKey);
        // A manual send is an automatic update too: the sender's spam guards apply (at most 3 automatic messages per
        // member a day, never the same text twice within 20 hours). Said here, so a smaller count is not mistaken for a fault.
        dashJson(['success' => true, 'queued' => $n, 'groups' => $groups, 'sent' => (int) ($sent['sent'] ?? 0),
            'message' => 'Queued for ' . implode(' and ', array_filter([$n ? number_format($n) . ' ' . ($n === 1 ? 'member' : 'members') : '',
                    $groups ? $groups . ' ' . ($groups === 1 ? 'group/channel' : 'groups/channels') : ''])) . '.'
                . ($n ? ' Delivery continues in the background; a member who already received 3 automatic messages today is skipped for this one.' : ' Delivery continues in the background.')] + autoBotPayload($bot));
    }

    dashJson(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (InvalidArgumentException | DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Automatic updates: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'The automatic updates could not be saved.'], 500);
}

<?php
declare(strict_types=1);
/**
 * Waiz Chat endpoint (2026-11-27) — the WaizEarn Chat rooms inside Learnify, Hearnify and Pald Earn
 * (shared/chat-room.js is the screen, shared/chat-room.php does the work).
 *
 * POST JSON {op, init_data, …}:
 *   boot   {hint}                    the rooms, this person's room (their last choice) and its messages
 *   feed   {thread, v}               a room's latest messages — {same: true} when nothing changed (no database)
 *   peek                             every room's last message, for the chat button's dot (no database)
 *   pick   {thread, light}           this person's room from now on (all three apps); light = no messages back
 *   rooms  {hint}                    the language sheet: every room with its newest message id, and this person's room
 *   unread {thread, after}           how many messages of others are newer than {after} in a room (the button's number)
 *   hub                              (2026-11-29) the sheet: Waiz Earn Updates (@waizearn), PAYOUTS, the WaizEarn Chat, other chats, seen ids
 *   counts {updates_after, chat_after, payouts_after}  (2026-11-29) new Updates and PAYOUTS posts and new chat messages of
 *                                    others — the button's number (and the number on the apps' PAYOUTS links)
 *   seen {which, id}                 (2026-11-29) the person opened Updates / PAYOUTS / the chat: its newest id, for their other phones
 *   send   {thread, text, reply_to, app}  @waizearn_bot posts it under the person's name, after the group's rules
 *   delete {message_id}              one's own message sent from the app
 *
 * The person is identified by Telegram's signature on the launch data of any of our bots (each app signs with its own), so
 * there is no session and no cookie. On this computer only, {demo: 1} plays as the demo player (Demo Center).
 */
if (!defined('WAIZ_SKIP_AUTO_SESSION')) define('WAIZ_SKIP_AUTO_SESSION', true);
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/learnify/protected/config.local.php';
require_once __DIR__ . '/learnify/bot_functions.php';
require_once __DIR__ . '/shared/chat-room.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');

$reply = static function (array $data, int $status = 200): never {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $reply(['ok' => false, 'msg' => 'POST required.'], 405);
$raw = (string) file_get_contents('php://input');
$in = strlen($raw) <= 16384 ? json_decode($raw, true) : null;
if (!is_array($in)) $reply(['ok' => false, 'msg' => 'Bad request.'], 400);

// Who: Telegram launch data signed by one of our bots (Learnify, Hearnify, Pald Earn … each signs with its own).
$user = null;
$initData = (string) ($in['init_data'] ?? '');
if ($initData !== '' && strlen($initData) <= 4096) {
    foreach (array_keys(waizBotRegistry()) as $slug) {
        $token = waizBotToken((string) $slug);
        $verified = $token !== '' ? waizVerifyTelegramInitData($initData, $token) : null;
        if ($verified) { $user = $verified['user']; break; }
    }
}
// The local demo player (this computer and its own database only): sending is simulated — nothing reaches Telegram.
$simulate = false;
if (!$user && !empty($in['demo'])) {
    require_once __DIR__ . '/shared/local-demo.php';
    if (waizLocalDemoRequest() && waizLocalDemoDatabase(getDB())) { $user = ['id' => 777000111, 'first_name' => 'Demo', 'last_name' => 'Player']; $simulate = true; }
}
if (!$user) $reply(['ok' => false, 'code' => 'auth', 'msg' => 'Open the app from Telegram to chat.'], 401);
$tg = (int) $user['id'];
$thread = max(-1, min(2147483647, (int) ($in['thread'] ?? -1)));

try {
    switch ((string) ($in['op'] ?? '')) {
        case 'feed':
            if ($thread < 0) $reply(['ok' => false, 'msg' => 'Choose a room.'], 400);
            $snap = waizChatSnapshot($thread);
            if ((int) ($in['v'] ?? 0) === (int) $snap['v'] && (int) $snap['v'] > 0) $reply(['ok' => true, 'same' => true, 'v' => (int) $snap['v']]);
            $reply(['ok' => true] + $snap);

        case 'peek':
            $reply(['ok' => true, 'rooms' => waizChatIndex()]);

        case 'boot':
            waizChatSchema();
            $rooms = waizChatRooms();
            $index = waizChatIndex();
            foreach ($rooms as &$r) $r['last'] = $r['live'] ? ($index[(string) $r['thread']] ?? null) : null;
            unset($r);
            $hint = preg_match('/^[a-z]{2,16}$/', (string) ($in['hint'] ?? '')) ? (string) $in['hint'] : '';
            $room = waizChatDefault($tg, $rooms, $hint);
            $reply(['ok' => true, 'me' => ['h' => waizChatHash($tg), 'name' => waizChatName(['from' => $user])], 'rooms' => $rooms, 'room' => $room,
                'feed' => $room >= 0 ? waizChatSnapshot($room) : null, 'limits' => ['text' => WAIZ_CHAT_TEXT_MAX, 'gap' => WAIZ_CHAT_USER_GAP],
                'chat' => ['url' => 'https://t.me/' . WAIZ_CHAT_USERNAME]]);

        case 'pick':
            waizChatSchema();
            $ok = false;
            foreach (waizChatRooms() as $r) if ($r['live'] && $r['thread'] === $thread) $ok = true;
            if (!$ok) $reply(['ok' => false, 'code' => 'room', 'msg' => 'This chat room is not available. Choose another one.'], 404);
            waizChatSetPref($tg, $thread);
            // {light: 1} (the language sheet, 2026-11-27): only remember the choice.
            if (!empty($in['light'])) $reply(['ok' => true, 'room' => $thread]);
            $reply(['ok' => true, 'room' => $thread, 'feed' => waizChatSnapshot($thread)]);

        // The Chat button since 2026-11-27 (owner: "user can choose a language … it will go to actual chat which is in telegram
        // specific topic"): the language sheet and the number on the button. Both read the cached room files only.
        case 'rooms':
            waizChatSchema();
            $rooms = waizChatRooms();
            $index = waizChatIndex();
            foreach ($rooms as &$r) $r['last'] = $r['live'] ? (int) ($index[(string) $r['thread']]['id'] ?? 0) : 0;
            unset($r);
            $hint = preg_match('/^[a-z]{2,16}$/', (string) ($in['hint'] ?? '')) ? (string) $in['hint'] : '';
            $reply(['ok' => true, 'rooms' => $rooms, 'room' => waizChatDefault($tg, $rooms, $hint)]);

        case 'unread':
            // Messages of others in this room newer than {after} (the newest the person saw). The room file holds the last
            // WAIZ_CHAT_SHOW messages, so "full" means at least that many.
            if ($thread < 0) $reply(['ok' => true, 'n' => 0, 'full' => false]);
            $after = max(0, (int) ($in['after'] ?? 0));
            $snap = waizChatSnapshot($thread);
            $self = waizChatHash($tg);
            $n = 0;
            foreach ((array) $snap['messages'] as $m) if ($after > 0 && (int) $m['id'] > $after && (string) $m['h'] !== $self) $n++;
            $reply(['ok' => true, 'n' => $n, 'full' => $n > 0 && $n >= count((array) $snap['messages']) && count((array) $snap['messages']) >= WAIZ_CHAT_SHOW]);

        // The Chat button since 2026-11-29: Waiz Earn Updates (@waizearn) + the WaizEarn Chat (topics off = one chat).
        case 'hub':
            waizChatSchema();
            $reply(['ok' => true] + waizChatHub($tg));

        case 'counts':
            // {updates_after, chat_after, payouts_after}: the newest ids the person saw (0 = never opened here). Files only.
            $reply(['ok' => true] + waizChatCounts($tg, max(0, (int) ($in['updates_after'] ?? 0)), max(0, (int) ($in['chat_after'] ?? 0)),
                max(0, (int) ($in['payouts_after'] ?? 0))));

        case 'seen':
            // {which: updates | payouts | chat, id}: the person opened it — the newest id is remembered for their other phones too.
            waizChatSeenSet($tg, (string) ($in['which'] ?? ''), max(0, (int) ($in['id'] ?? 0)));
            $reply(['ok' => true]);

        case 'send':
            $r = waizChatSend($user, $thread, (string) ($in['text'] ?? ''), max(0, (int) ($in['reply_to'] ?? 0)), (string) ($in['app'] ?? ''), $simulate);
            $reply($r, $r['ok'] ? 200 : 422);

        case 'delete':
            $r = waizChatDelete($user, max(0, (int) ($in['message_id'] ?? 0)), $simulate);
            $reply($r, $r['ok'] ? 200 : 422);
    }
} catch (Throwable $e) {
    error_log('Waiz Chat endpoint: ' . $e->getMessage());
    $reply(['ok' => false, 'msg' => 'The chat could not be loaded. Try again.'], 500);
}
$reply(['ok' => false, 'msg' => 'Unknown request.'], 400);

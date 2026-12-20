<?php
declare(strict_types=1);
/**
 * Bot reply cards with up to five images or videos, and channel posts a card can forward (owner, 2026-11-14:
 * "Media 0/1 should be Media 0/5" · "when a member sends 'how to earn' the bot forwards the post I pasted from the
 * WaizEarn channel").
 *
 *  · Media — group commands, automatic group replies, the group welcome and the private approval message hold up to
 *    five images or videos. Two or more go out as ONE Telegram album. A card saved before keeps its single
 *    media_path / media_type and reads as a one-item list, so nothing old changes.
 *  · Channel posts — the bot remembers every post it sees in a channel it is a member of (channel_post updates,
 *    learnify/bot_functions.php). A card names a post by its link (https://t.me/waizearn/123, https://t.me/s/waizearn/123
 *    or https://t.me/c/1234567890/123). When the command or automatic reply fires, the bot FORWARDS that post — the
 *    whole album when the post is one — into the group, then sends the card's own words (if any).
 *
 * Telegram's limits shape this: an album carries no buttons and a caption of at most 1,024 characters, so a card with
 * buttons sends its words and buttons as a message right after the album. A bot can forward a post only from a channel
 * it can read: a public channel, or one it belongs to.
 *
 * Request building (waizCardRequests) is separate from sending (waizCardSend), so it can be checked without Telegram.
 */

const WAIZ_CARD_MEDIA_MAX = 5;

require_once __DIR__ . '/live-media.php';   // live ranking pictures "live:rank:<app>" (2026-11-29)

/* ───────────────────────────── media ───────────────────────────── */

/**
 * A card's media as a list [{path, type}] (at most five). $prefix is '' for command / reply cards, 'welcome_' or
 * 'approve_dm_' for the group-tool messages. A given list ($prefix.'media', or the stored $prefix.'media_json') is
 * authoritative, even when empty; only a card that has neither falls back to its single legacy media_path.
 */
function waizCardMedia(array $row, string $prefix = ''): array
{
    $list = $row[$prefix . 'media'] ?? null;
    if (!is_array($list)) {
        $json = $row[$prefix . 'media_json'] ?? null;
        $decoded = is_string($json) && $json !== '' ? json_decode($json, true) : null;
        $list = is_array($decoded) ? $decoded : null;
    }
    if (!is_array($list)) {
        $path = trim((string) ($row[$prefix . 'media_path'] ?? ''));
        $type = (string) ($row[$prefix . 'media_type'] ?? 'none');
        $list = $path !== '' && in_array($type, ['image', 'video'], true) ? [['path' => $path, 'type' => $type]] : [];
    }
    $out = [];
    foreach ($list as $m) {
        if (!is_array($m)) continue;
        $path = trim((string) ($m['path'] ?? ''));
        $type = (string) ($m['type'] ?? '');
        if ($path === '' || !in_array($type, ['image', 'video'], true)) continue;
        $out[] = ['path' => $path, 'type' => $type];
        if (count($out) >= WAIZ_CARD_MEDIA_MAX) break;
    }
    return $out;
}

/** An editor's media list, checked: uploaded through the reply editor, still on disk, at most five. */
function waizCardCleanMedia(array $row, string $prefix = ''): array
{
    $given = $row[$prefix . 'media'] ?? null;
    if (is_array($given) && count($given) > WAIZ_CARD_MEDIA_MAX) throw new DomainException('Add at most ' . WAIZ_CARD_MEDIA_MAX . ' images or videos.');
    $out = [];
    foreach (waizCardMedia($row, $prefix) as $m) {
        [$path, $type] = waizGroupCleanMedia($m['path'], $m['type']);
        if ($path !== '') $out[] = ['path' => $path, 'type' => $type];
    }
    return $out;
}

/** Only the files still on disk (a deleted upload must not break the reply). A live ranking picture stays: it is drawn
 *  when the card is sent (waizCardDeliver). */
function waizCardMediaOnDisk(array $media): array
{
    $root = dirname(__DIR__);
    return array_values(array_filter($media, static fn(array $m): bool => waizLiveMediaIs((string) $m['path'])
        || ((bool) preg_match('~^uploads/start-cards/[A-Za-z0-9_-]+\.(jpe?g|png|webp|mp4)$~iD', $m['path']) && is_file($root . '/' . $m['path']))));
}

/** The legacy single-media columns for a list: [media_path, media_type] of its first item. */
function waizCardFirstMedia(array $media): array
{
    return $media ? [$media[0]['path'], $media[0]['type']] : ['', 'none'];
}

/* ─────────────────────────── requests ──────────────────────────── */

/**
 * The Telegram requests for one card, in send order: [[method, payload], …].
 *   $common   chat_id, parse_mode, reply_parameters, message_thread_id, disable_notification …
 *   $parts    the card's HTML pieces (each at most 4,000 characters); $plain the same pieces as plain text (fallback)
 *   $captionFits  whether the whole card fits a 1,024-character caption
 * Each request carries '_plain' (sendMessage) so waizCardSend can resend it without formatting, and '_caption' when
 * it is the one carrying the card's words — if it fails, the words go out as text.
 */
function waizCardRequests(array $common, array $parts, array $plain, bool $captionFits, array $media, array $keyboard): array
{
    $markup = $keyboard ? ['reply_markup' => ['inline_keyboard' => $keyboard]] : [];
    $texts = [];
    foreach ($parts as $i => $part) {
        $texts[] = ['sendMessage', $common + ['text' => $part, 'link_preview_options' => ['is_disabled' => true]]
            + ($i === count($parts) - 1 ? $markup : []) + ['_plain' => (string) ($plain[$i] ?? strip_tags($part))]];
    }
    if (!$media) return $texts;
    if (count($media) === 1) {
        $m = $media[0];
        $url = waizBotCardMediaUrl($m['path']);
        $withCaption = $captionFits && $parts;
        $params = $common + ($withCaption ? $markup + ['caption' => $parts[0]] : []);
        $request = $m['type'] === 'video' ? ['sendVideo', waizBotVideoPayload($url, $params)] : ['sendPhoto', waizBotPhotoPayload($url, $params)];
        if ($withCaption) { $request[1]['_caption'] = true; return [$request]; }
        return array_merge([$request], $texts);
    }
    // Two to five: one album. It cannot carry buttons, so with buttons (or long words) the words follow as a message.
    $captionOnAlbum = $captionFits && !$markup && $parts;
    $album = waizCardAlbumRequest($common, $media, $captionOnAlbum ? (string) $parts[0] : '');
    if ($captionOnAlbum) { $album[1]['_caption'] = true; return [$album]; }
    return array_merge([$album], $texts);
}

/** One sendMediaGroup request: our own uploads go as files (attach://), anything else by URL. */
function waizCardAlbumRequest(array $common, array $media, string $captionHtml): array
{
    $payload = array_intersect_key($common, array_flip(['chat_id', 'message_thread_id', 'disable_notification', 'protect_content', 'reply_parameters']));
    $items = [];
    foreach (array_values($media) as $i => $m) {
        $url = waizBotCardMediaUrl($m['path']);
        $video = $m['type'] === 'video';
        $item = ['type' => $video ? 'video' : 'photo'];
        $local = function_exists('waizBotLocalUpload') ? waizBotLocalUpload($url) : null;
        if ($local !== null && ($video || (int) @filesize($local) <= 10 * 1024 * 1024)) {
            $key = 'file' . $i;
            $ext = strtolower(pathinfo($local, PATHINFO_EXTENSION));
            $mime = $video ? 'video/mp4' : (['png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'image/jpeg');
            $name = $video ? preg_replace('/\.[a-z0-9]+$/i', '', basename($local)) . '.mp4' : basename($local);
            $payload[$key] = new CURLFile($local, $mime, $name);
            $item['media'] = 'attach://' . $key;
        } else {
            $item['media'] = $url;
        }
        if ($video) $item['supports_streaming'] = true;
        if ($i === 0 && $captionHtml !== '') { $item['caption'] = $captionHtml; $item['parse_mode'] = 'HTML'; }
        $items[] = $item;
    }
    $payload['media'] = $items;
    return ['sendMediaGroup', $payload];
}

/**
 * Send a card's requests. A refused image / video / album never means "the bot did not answer": when the request that
 * carried the words fails, they go out as text; a refused formatted message is resent as plain text.
 * Returns the message ids Telegram created, in order ([] = nothing arrived).
 */
function waizCardSend(string $bot, array $requests, array $fallback = []): array
{
    $ids = [];
    $queue = $requests;
    $fallbackDone = false;
    while ($queue) {
        [$method, $payload] = array_shift($queue);
        $plain = (string) ($payload['_plain'] ?? '');
        $carriesWords = !empty($payload['_caption']);
        unset($payload['_plain'], $payload['_caption']);
        $res = waizBotApiFor($bot, $method, $payload);
        if ($res !== null && $res !== false) {
            if ($method === 'sendMediaGroup' && is_array($res)) foreach ($res as $m) $ids[] = (int) ($m['message_id'] ?? 0);
            elseif (is_array($res)) $ids[] = (int) ($res['message_id'] ?? 0);
            continue;
        }
        if ($method === 'sendMessage' && $plain !== '') {
            // Formatting refused: the same words as plain text; if the buttons were the problem, without them.
            $retry = $payload; unset($retry['parse_mode']); $retry['text'] = $plain;
            $res = waizBotApiFor($bot, 'sendMessage', $retry);
            if (($res === null || $res === false) && isset($retry['reply_markup'])) { unset($retry['reply_markup']); $res = waizBotApiFor($bot, 'sendMessage', $retry); }
            if (is_array($res)) $ids[] = (int) ($res['message_id'] ?? 0);
            continue;
        }
        // An attachment Telegram refused: if it carried the words (and buttons), send them as text instead.
        if ($carriesWords && !$fallbackDone && $fallback) {
            $fallbackDone = true;
            $queue = array_merge($fallback, $queue);
        }
    }
    return array_values(array_filter($ids));
}

/**
 * Build and send one card in a chat: words (title + body, HTML pieces), media and keyboard. The text-only requests are
 * the fallback for an attachment Telegram refuses.
 */
function waizCardDeliver(string $bot, array $common, array $parts, array $plain, bool $captionFits, array $media, array $keyboard): array
{
    // A live ranking picture is drawn now (or the one from the last 10 minutes is used again) and goes as our own file;
    // when it cannot be drawn the card goes without it (2026-11-29).
    $media = waizLiveMediaApply($media, 'path', false);
    $fallback = $media ? waizCardRequests($common, $parts, $plain, $captionFits, [], $keyboard) : [];
    return waizCardSend($bot, waizCardRequests($common, $parts, $plain, $captionFits, $media, $keyboard), $fallback);
}

/** Media a private card can send: our uploads still on disk, or an https:// address an older editor saved. */
function waizCardMediaSendable(array $media): array
{
    $root = dirname(__DIR__);
    $out = [];
    foreach ($media as $m) {
        if (!is_array($m) || !in_array($m['type'] ?? '', ['image', 'video'], true)) continue;
        $path = ltrim((string) preg_replace('#^(\./|\.\./)+#', '', trim(str_replace('\\', '/', (string) ($m['path'] ?? '')))), '/');
        $ok = preg_match('~^https://~i', $path) || waizLiveMediaIs($path)   // a live ranking picture: drawn by waizCardDeliver
            || (preg_match('~^uploads/start-cards/[A-Za-z0-9_-]+\.(jpe?g|png|webp|mp4)$~iD', $path) && is_file($root . '/' . $path));
        if ($ok) $out[] = ['path' => $path, 'type' => $m['type']];
        if (count($out) >= WAIZ_CARD_MEDIA_MAX) break;
    }
    return $out;
}

/**
 * A private card — a bot command, the /start welcome or a private automatic reply — in one chat (2026-11-15): the
 * linked channel post first (the whole album when it is one), then the card's words with up to five images / videos
 * (one album) and its buttons. $html is the card's words as Telegram HTML; empty when the card only forwards a post.
 * True when anything arrived.
 */
function waizCardDeliverPrivate(string $bot, int $chatId, string $html, array $media, array $keyboard, string $forwardLink = ''): bool
{
    $forwarded = trim($forwardLink) !== '' ? waizChannelForward($bot, $chatId, $forwardLink) : [];
    $plain = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($plain === '') return (bool) $forwarded;
    $sent = waizCardDeliver($bot, ['chat_id' => $chatId, 'parse_mode' => 'HTML'], [$html], [$plain],
        mb_strlen($plain) <= 1024, waizCardMediaSendable($media), $keyboard);
    return (bool) $sent || (bool) $forwarded;
}

/* ───────────────────────── channel posts ───────────────────────── */

function waizChannelPostsSchema(?PDO $db = null): void
{
    $db = $db ?: getDB();
    static $done = [];
    if (isset($done[spl_object_id($db)])) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_channel_posts (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, message_id BIGINT NOT NULL,
        username VARCHAR(64) NOT NULL DEFAULT '', title VARCHAR(160) NOT NULL DEFAULT '',
        media_group_id VARCHAR(64) NOT NULL DEFAULT '', kind VARCHAR(16) NOT NULL DEFAULT 'text',
        excerpt VARCHAR(200) NOT NULL DEFAULT '', posted_at DATETIME NULL,
        seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (bot, chat_id, message_id),
        KEY idx_wbcp_user (username, message_id),
        KEY idx_wbcp_album (chat_id, media_group_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done[spl_object_id($db)] = true;
}

/** The webhook saw a post in a channel this bot belongs to: remember where it is (and which album it belongs to). */
function waizChannelPostRemember(array $post, string $bot): void
{
    $chat = is_array($post['chat'] ?? null) ? $post['chat'] : [];
    if (($chat['type'] ?? '') !== 'channel') return;
    $chatId = (int) ($chat['id'] ?? 0);
    $messageId = (int) ($post['message_id'] ?? 0);
    if ($chatId === 0 || $messageId <= 0) return;
    $kind = 'text';
    foreach (['photo', 'video', 'animation', 'document', 'audio', 'voice', 'poll', 'sticker'] as $k) if (isset($post[$k])) { $kind = $k; break; }
    $words = trim((string) preg_replace('/\s+/u', ' ', (string) ($post['text'] ?? $post['caption'] ?? '')));
    waizChannelPostsSchema();
    getDB()->prepare('INSERT INTO waiz_bot_channel_posts (bot, chat_id, message_id, username, title, media_group_id, kind, excerpt, posted_at)
                      VALUES (?,?,?,?,?,?,?,?,?)
                      ON DUPLICATE KEY UPDATE username = VALUES(username), title = VALUES(title), media_group_id = VALUES(media_group_id),
                                              kind = VALUES(kind), excerpt = VALUES(excerpt)')
        ->execute([$bot, $chatId, $messageId, strtolower((string) ($chat['username'] ?? '')), mb_substr((string) ($chat['title'] ?? ''), 0, 160),
                   (string) ($post['media_group_id'] ?? ''), $kind, mb_substr($words, 0, 200), date('Y-m-d H:i:s', (int) ($post['date'] ?? time()))]);
    // Waiz Earn Updates and PAYOUTS (2026-11-29): the apps' Chat button counts these channels' new posts — chat-room.php
    // decides whether this post is one of them.
    require_once __DIR__ . '/chat-room.php';
    waizChatChannelNoted($post);
}

/**
 * A pasted post link → ['chat' => '@name' | -100…, 'chat_id' => int (0 = only the username is known),
 * 'username' => 'name' | '', 'message_id' => n]. Null when it is not a post link.
 * Accepts t.me/name/123, t.me/s/name/123, t.me/name/thread/123, t.me/c/1234567890/123 (private), telegram.me, ?single.
 */
function waizChannelLinkParse(string $link): ?array
{
    $link = trim($link);
    if ($link === '' || strlen($link) > 300) return null;
    if (!preg_match('~^(?:https?://)?(?:www\.)?(?:t|telegram)\.me/([^?#\s]+)~i', $link, $m)) return null;
    $seg = array_values(array_filter(explode('/', $m[1]), 'strlen'));
    if (($seg[0] ?? '') === 'c') {
        if (count($seg) < 3 || !ctype_digit($seg[1]) || !ctype_digit((string) end($seg))) return null;
        $chatId = (int) ('-100' . $seg[1]);
        return ['chat' => $chatId, 'chat_id' => $chatId, 'username' => '', 'message_id' => (int) end($seg)];
    }
    if (($seg[0] ?? '') === 's') array_shift($seg);   // the web preview form: t.me/s/name/123
    if (count($seg) < 2 || !ctype_digit((string) end($seg)) || (int) end($seg) <= 0) return null;
    $name = $seg[0];
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{3,31}$/D', $name)) return null;
    if (in_array(strtolower($name), ['joinchat', 'addstickers', 'share', 'proxy', 'socks', 'addlist', 'boost', 'iv', 'setlanguage', 'addemoji'], true)) return null;
    return ['chat' => '@' . $name, 'chat_id' => 0, 'username' => strtolower($name), 'message_id' => (int) end($seg)];
}

/**
 * Where a linked post is and what it holds: the message ids to forward (all of an album the bot has seen), whether the
 * bot has seen it, its kind and first words. Null when the link is not a post link.
 */
function waizChannelLinkResolve(string $link): ?array
{
    $p = waizChannelLinkParse($link);
    if (!$p) return null;
    waizChannelPostsSchema();
    $db = getDB();
    if ($p['username'] !== '') {
        $q = $db->prepare('SELECT chat_id, title, media_group_id, kind, excerpt, posted_at FROM waiz_bot_channel_posts WHERE username = ? AND message_id = ? ORDER BY seen_at DESC LIMIT 1');
        $q->execute([$p['username'], $p['message_id']]);
    } else {
        $q = $db->prepare('SELECT chat_id, title, media_group_id, kind, excerpt, posted_at FROM waiz_bot_channel_posts WHERE chat_id = ? AND message_id = ? ORDER BY seen_at DESC LIMIT 1');
        $q->execute([$p['chat_id'], $p['message_id']]);
    }
    $row = $q->fetch(PDO::FETCH_ASSOC) ?: null;
    $ids = [$p['message_id']];
    if ($row && $row['media_group_id'] !== '') {
        $g = $db->prepare('SELECT DISTINCT message_id FROM waiz_bot_channel_posts WHERE chat_id = ? AND media_group_id = ? ORDER BY message_id LIMIT 10');
        $g->execute([(int) $row['chat_id'], (string) $row['media_group_id']]);
        $album = array_map('intval', $g->fetchAll(PDO::FETCH_COLUMN) ?: []);
        if ($album) $ids = $album;
    }
    return $p + [
        'from_chat_id' => $row ? (int) $row['chat_id'] : $p['chat'],
        'ids' => $ids, 'seen' => (bool) $row, 'album' => count($ids) > 1,
        'kind' => (string) ($row['kind'] ?? ''), 'excerpt' => (string) ($row['excerpt'] ?? ''),
        'channel' => (string) ($row['title'] ?? ''), 'posted_at' => $row['posted_at'] ?? null,
    ];
}

/** A card's forward link, checked ('' = none). */
function waizCardCleanForward(mixed $link): string
{
    $link = trim((string) $link);
    if ($link === '') return '';
    if (!waizChannelLinkParse($link)) throw new DomainException('Paste the link of a channel post, like https://t.me/waizearn/123 (open the post in Telegram › Copy link).');
    return $link;
}

/**
 * Forward a linked channel post — the whole album when it is one — into a chat. $extra may carry message_thread_id,
 * disable_notification and protect_content. Returns the forwarded message ids ([] = Telegram refused it).
 */
function waizChannelForward(string $bot, int $chatId, string $link, array $extra = []): array
{
    $r = waizChannelLinkResolve($link);
    if (!$r) return [];
    $base = ['chat_id' => $chatId, 'from_chat_id' => $r['from_chat_id']]
        + array_intersect_key($extra, array_flip(['message_thread_id', 'disable_notification', 'protect_content']));
    if (count($r['ids']) > 1) {
        $res = waizBotApiFor($bot, 'forwardMessages', $base + ['message_ids' => $r['ids']]);
        if (is_array($res) && $res) return array_values(array_filter(array_map(static fn($m) => (int) (is_array($m) ? ($m['message_id'] ?? 0) : 0), $res)));
    }
    $res = waizBotApiFor($bot, 'forwardMessage', $base + ['message_id' => $r['message_id']]);
    return is_array($res) && !empty($res['message_id']) ? [(int) $res['message_id']] : [];
}

/** What the dashboard shows for a pasted link: found / album size / not seen yet. */
function waizChannelLinkCheck(string $link): array
{
    $r = waizChannelLinkResolve($link);
    if (!$r) return ['ok' => false, 'message' => 'That is not a channel post link. In Telegram open the post › Copy link, then paste it here.'];
    if (!$r['seen']) {
        return ['ok' => true, 'seen' => false, 'album' => false, 'count' => 1,
                'message' => 'The bot has not seen this post yet, so it forwards just this one message. For an album, make the bot an admin of the channel before posting (it remembers every post from then on).'];
    }
    $what = $r['album'] ? 'Album of ' . count($r['ids']) . ' items' : ucfirst($r['kind'] ?: 'post');
    return ['ok' => true, 'seen' => true, 'album' => $r['album'], 'count' => count($r['ids']), 'channel' => $r['channel'],
            'excerpt' => $r['excerpt'], 'message' => $what . ($r['channel'] !== '' ? ' from ' . $r['channel'] : '') . ($r['excerpt'] !== '' ? ' — “' . mb_substr($r['excerpt'], 0, 80) . '”' : '')];
}

<?php
/**
 * ============================================================================
 *  WAIZ TELEGRAM BOT (@learnifyapp_bot) — /start AUTO-REPLY
 * ============================================================================
 * Self-contained module (own file, required from telegram_bot.php) covering the
 * chat side of the bot — the Mini App itself is unchanged.
 *
 * Flow: a user opens the bot chat and sends /start (or taps the blue START
 * button, which sends the same thing). Telegram POSTs the update to
 * app/telegram_bot.php, and the bot answers with a short Tagalog+English
 * welcome text. Buttons are optional and only come from the dashboard card.
 *
 * WHY A url BUTTON AND NOT A web_app BUTTON
 * -----------------------------------------
 * Both launch the Mini App, but only a t.me/<bot>?startapp=<payload> link makes
 * Telegram deliver a SIGNED start_param inside initData. The whole referral
 * economy reads that value (telegramLoginOrRegister → applyReferralToNewUser),
 * plus agent links (agref<ID>) and account-merge tokens (xfer<token>). A
 * web_app button drops start_param, which would silently break attribution for
 * every friend who arrives through an invite link. So the payload from
 * "/start <payload>" is forwarded verbatim into ?startapp=<payload> — the exact
 * URL shape the app already builds everywhere else (WAIZ_BOT_START_URL).
 *
 * The bot records private subscribers so the admin can send opted-in service
 * broadcasts. Rewards/referrals are still applied only when the Mini App opens
 * and Telegram's signed initData can be verified.
 */

// Subscriber tracking is shared with the dashboard runtime; the webhook's own
// functions.php never defined it (every /start threw "undefined function").
require_once dirname(__DIR__) . '/shared/bot-subscribers.php';
// Share buttons (web_app → share-launch.php) and the cards they share.
require_once dirname(__DIR__) . '/shared/bot-share.php';
require_once dirname(__DIR__) . '/shared/bot-tutorial-commands.php';
// The Mini App hub's own bot, @ChooseWaizEarn_Bot (2026-12-19): which bot opens the hub (registry 'hub' or 'company').
require_once dirname(__DIR__) . '/shared/hub-bot.php';

if (!defined('WAIZ_BOT_USERNAME')) {
    // Learnify's own bot. The company bot is a SEPARATE registry entry below.
    define('WAIZ_BOT_USERNAME', defined('LEARNIFY_BOT_USERNAME') ? LEARNIFY_BOT_USERNAME : 'learnifyapp_bot');
}
if (!defined('WAIZ_EARN_GROUP_URL')) {
    define('WAIZ_EARN_GROUP_URL', 'https://t.me/waizearn');
}
if (!defined('WAIZ_EARN_COMMUNITY_URL')) {
    define('WAIZ_EARN_COMMUNITY_URL', 'https://t.me/earnperaonline2026');
}

// ============================================================================
//  BOT API TRANSPORT
// ============================================================================

/**
 * POST a Bot API method as JSON. Returns the decoded `result` on success, or
 * null on any transport/API error (logged, never thrown — a failed reply must
 * never turn into a 500, or Telegram will retry the same update forever).
 */
/**
 * Every bot this system can send through, keyed by a stable slug.
 *
 * Each app owns exactly ONE bot. A broadcast must therefore name the bot it is
 * for and send through that token alone — sending the same message through a
 * second bot would double-deliver it to anyone subscribed to both.
 */
function waizBotRegistry(): array {
    static $registry = null;
    if ($registry !== null) return $registry;
    $configPath = __DIR__ . '/protected/config.local.php';
    if (is_file($configPath)) require_once $configPath;
    $registry = [
        'learnify' => [
            'label'    => 'Learnify',
            'app_users'=> true,   // players authenticate through this bot
            'username' => defined('LEARNIFY_BOT_USERNAME') ? LEARNIFY_BOT_USERNAME : 'learnifyapp_bot',
            'token'    => defined('LEARNIFY_BOT_TOKEN') ? (string) LEARNIFY_BOT_TOKEN : '',
        ],
        'company' => [
            'label'    => 'Company announcements',
            'app_users'=> true,   // was the app bot before the Learnify split
            'username' => 'waizearn_bot',
            'token'    => defined('TELEGRAM_BOT_TOKEN') ? (string) TELEGRAM_BOT_TOKEN : '',
        ],
    ];
    // Hearnify keeps its credentials in its own protected config rather than as
    // constants, so read them from there when no constant is defined.
    $hearnifyToken = defined('HEARNIFY_BOT_TOKEN') ? (string) HEARNIFY_BOT_TOKEN : '';
    $hearnifyUser  = 'hearnify_bot';
    if ($hearnifyToken === '') {
        $hearnifyConfig = dirname(__DIR__) . '/protected/hearnify.local.php';
        if (is_file($hearnifyConfig)) {
            $hearnifyLocal = @include $hearnifyConfig;
            if (is_array($hearnifyLocal)) {
                $hearnifyToken = (string) ($hearnifyLocal['telegram_bot_token'] ?? '');
                $hearnifyUser  = (string) ($hearnifyLocal['telegram_bot_username'] ?? $hearnifyUser);
            }
        }
    }
    if ($hearnifyToken !== '') {
        $registry['hearnify'] = ['label' => 'Hearnify', 'username' => $hearnifyUser, 'app_users' => false, 'token' => $hearnifyToken];
    }
    // PaldEarn defines its token as PE_BOT_TOKEN (paldearn/functions.php and
    // learnify/protected/config.local.php). This looked for PALDEARN_BOT_TOKEN,
    // which nothing ever defines, so @paldearn_bot never appeared in the bot
    // chooser at all. PALDEARN_BOT_TOKEN is still honoured as an alias.
    $paldToken = defined('PE_BOT_TOKEN') ? (string) PE_BOT_TOKEN
        : (defined('PALDEARN_BOT_TOKEN') ? (string) PALDEARN_BOT_TOKEN : '');
    if ($paldToken === '') {
        // Not loaded yet in this request? Pull in PaldEarn's own defaults.
        $peFunctions = dirname(__DIR__) . '/paldearn/functions.php';
        if (is_file($peFunctions)) { try { require_once $peFunctions; } catch (Throwable $e) {} }
        if (defined('PE_BOT_TOKEN')) $paldToken = (string) PE_BOT_TOKEN;
    }
    if ($paldToken !== '') {
        $registry['paldearn'] = ['label' => 'PaldEarn',
            'username' => defined('PE_BOT_USERNAME') ? (string) PE_BOT_USERNAME : 'paldearn_bot',
            'app_users' => false, 'token' => $paldToken];
    }
    $traceConfig=dirname(__DIR__).'/tracearn/config/app.php';$traceToken='';$traceUser='tracearn_bot';
    if(is_file($traceConfig)){try{$tc=include $traceConfig;if(is_array($tc)){$traceToken=(string)($tc['bot_token']??'');$traceUser=(string)($tc['bot_username']??$traceUser);}}catch(Throwable $e){}}
    // Keep every product visible in the editor even before BotFather credentials
    // are entered. `ready=false` clearly marks it as not deliverable yet.
    $registry['tracearn']=['label'=>'Tracearn','username'=>$traceUser,'app_users'=>false,'token'=>$traceToken];
    // SlumberLoot (owner, 2026-11-27): @slumberloot_bot, its credentials in protected/slumberloot.local.php — managed in
    // Dashboard › Bots like the other bots (start card, commands, broadcasts; Synchronize connects its webhook).
    $slConfig = dirname(__DIR__) . '/protected/slumberloot.local.php';
    $slToken = ''; $slUser = 'slumberloot_bot';
    if (is_file($slConfig)) { try { $sl = include $slConfig; if (is_array($sl)) { $slToken = (string) ($sl['telegram_bot_token'] ?? ''); $slUser = (string) ($sl['telegram_bot_username'] ?? $slUser); } } catch (Throwable $e) {} }
    $registry['slumberloot'] = ['label' => 'SlumberLoot', 'username' => $slUser, 'app_users' => false, 'token' => $slToken];
    // The Mini App hub's own bot (owner, 2026-12-19): @ChooseWaizEarn_Bot, saved in Dashboard › Mini App Hub › Hub bot
    // (protected/hub-bot.local.php, shared/hub-bot.php). Listed once its token is saved, so Dashboard › Bots manages its
    // /start card and menu like any bot; it opens the hub only after "Move the hub".
    $hubBot = waizHubBotConfig();
    if ($hubBot['token'] !== '') {
        $registry['hub'] = ['label' => 'Mini App Hub', 'username' => $hubBot['username'], 'app_users' => false, 'token' => $hubBot['token']];
    }
    require_once dirname(__DIR__) . '/promoters/bootstrap.php';
    $registry['promoters'] = ['label' => 'Promoters', 'username' => \Waiz\Promoters\Lib\Config::botUsername(),
        'app_users' => false, 'token' => (string) \Waiz\Promoters\Lib\Config::get('bot_token', '')];
    return $registry;
}

/** Slug of the bot used when a caller does not name one (this app's own bot). */
function waizBotDefaultSlug(): string { return 'learnify'; }

function waizBotToken(?string $slug = null): string {
    $registry = waizBotRegistry();
    $slug = $slug !== null && $slug !== '' ? $slug : waizBotDefaultSlug();
    if (isset($registry[$slug]) && $registry[$slug]['token'] !== '') return $registry[$slug]['token'];
    // Never silently fall through to a different bot: an unknown slug sends nothing.
    return '';
}

function waizBotUsername(?string $slug = null): string {
    $registry = waizBotRegistry();
    $slug = $slug !== null && $slug !== '' ? $slug : waizBotDefaultSlug();
    return (string) ($registry[$slug]['username'] ?? '');
}

/**
 * Send through ONE named bot. $botSlug is explicit so a broadcast can never leak
 * into another app's bot.
 */
function waizBotApiFor(string $botSlug, string $method, array $payload = [], int $timeoutSeconds = 8): mixed {
    $multipart = false;
    foreach ($payload as $item) if ($item instanceof CURLFile) { $multipart = true; break; }
    if ($botSlug === 'promoters' && !$multipart) {
        // Promoters' own client skips waizBotApiWithToken: a saved hub button follows the hub's move here (shared/hub-bot.php).
        if (isset($payload['reply_markup'])) $payload['reply_markup'] = waizHubRewriteMarkup($payload['reply_markup']);
        require_once dirname(__DIR__) . '/promoters/bootstrap.php';
        $result = \Waiz\Promoters\Providers\Telegram\TelegramClient::call($method, $payload, $timeoutSeconds);
        $GLOBALS['waizBotLastError'] = $result['ok'] ? '' : (string) ($result['description'] ?: ($result['error'] ?? 'Telegram refused the request'));
        return $result['ok'] ? ($result['result'] ?? true) : null;
    }
    $token = waizBotToken($botSlug);
    if ($token === '') { error_log('waizBotApiFor: no token for bot "' . $botSlug . '"'); return null; }
    return waizBotArtCall($botSlug, $token, $method, $payload, $timeoutSeconds);
}

function waizBotApi(string $method, array $payload = [], int $timeoutSeconds = 8): mixed {
    $token = waizBotToken(null);
    if ($token === '') {
        error_log('waizBotApi: no token configured for the default bot');
        return null;
    }
    return waizBotArtCall(waizBotDefaultSlug(), $token, $method, $payload, $timeoutSeconds);
}

/**
 * Bot pictures (owner, 2026-11-30, shared/bot-art.php): every text message a shared bot sends goes out as a picture card
 * with the words as its caption and the same buttons (a text longer than a caption: the words, with the card as their
 * large link preview). An editMessageText that Telegram refuses because the message is a card becomes editMessageMedia
 * (a fresh card for the new words) or editMessageCaption. Whatever fails, the text goes exactly as it did before.
 */
function waizBotArtCall(string $slug, string $token, string $method, array $payload, int $timeoutSeconds): mixed {
    if ($method !== 'sendMessage' && $method !== 'editMessageText') {
        $res = waizBotApiWithToken($token, $method, $payload, $timeoutSeconds);
        // Media just sent: the text that follows it to the same chat is its own words — no second picture (bot-art.php).
        if ($res !== null && preg_match('~^(?:sendPhoto|sendVideo|sendAnimation|sendDocument|sendAudio|sendMediaGroup|copyMessages?|forwardMessages?)$~', $method)) {
            require_once dirname(__DIR__) . '/shared/bot-art.php';
            waizBotArtNoteSend($method, $payload);
        }
        return $res;
    }
    $artOn = !array_key_exists('_art', $payload) || $payload['_art'];
    unset($payload['_art']);
    if ($method === 'sendMessage') {
        if ($artOn) {
            try {
                require_once dirname(__DIR__) . '/shared/bot-art.php';
                $key = waizBotArtTokenKey($token);
                $art = waizBotArtPayload(waizBotArtBrandOf($slug), $key, $payload);
                if ($art) {
                    $res = waizBotApiWithToken($token, $art['method'], $art['payload'], $timeoutSeconds);
                    if ($res === null && $art['method'] === 'sendPhoto' && !waizBotArtChatError((string) ($GLOBALS['waizBotLastError'] ?? ''))
                        && (is_string($art['payload']['photo'] ?? null) || stripos((string) ($GLOBALS['waizBotLastError'] ?? ''), 'file identifier') !== false)) {
                        // A file id Telegram no longer knows (remembered, or swapped in by this request's upload cache):
                        // forget it and upload a fresh copy of the card under a new name.
                        waizBotArtForget($key, $art['hash']);
                        $copy = $art['file'] . '.' . getmypid() . mt_rand(100, 999) . '.jpg';
                        if (@copy($art['file'], $copy)) {
                            $art['payload']['photo'] = new CURLFile($copy, 'image/jpeg', 'card.jpg');
                            $res = waizBotApiWithToken($token, 'sendPhoto', $art['payload'], $timeoutSeconds);
                            @unlink($copy);
                        }
                    }
                    if ($res !== null) {
                        if ($art['method'] === 'sendPhoto') waizBotArtRemember($key, $art['hash'], $res);
                        return $res;
                    }
                    if (waizBotArtChatError((string) ($GLOBALS['waizBotLastError'] ?? ''))) return null;   // the chat itself refuses
                }
            } catch (Throwable $e) {
                error_log('waizBotArt send: ' . $e->getMessage());
            }
        }
        return waizBotApiWithToken($token, 'sendMessage', $payload, $timeoutSeconds);
    }
    $res = waizBotApiWithToken($token, 'editMessageText', $payload, $timeoutSeconds);
    if ($res !== null) return $res;
    require_once dirname(__DIR__) . '/shared/bot-art.php';
    if (!waizBotArtNoText((string) ($GLOBALS['waizBotLastError'] ?? ''))) return $res;
    try {
        $edits = waizBotArtEditPayloads(waizBotArtBrandOf($slug), $payload);
        if (!$edits) return null;
        foreach ([['editMessageMedia', $edits['media']], ['editMessageCaption', $edits['caption']]] as [$m, $p]) {
            if (!$p) continue;
            $r = waizBotApiWithToken($token, $m, $p, $timeoutSeconds);
            if ($r !== null) return $r;
            if (stripos((string) ($GLOBALS['waizBotLastError'] ?? ''), 'message is not modified') !== false) return true;
        }
    } catch (Throwable $e) {
        error_log('waizBotArt edit: ' . $e->getMessage());
    }
    return null;
}

function waizBotApiWithToken(string $botToken, string $method, array $payload = [], int $timeoutSeconds = 8): mixed {
    if ($botToken === '') {
        error_log('waizBotApiWithToken: empty token');
        return null;
    }
    if (!function_exists('curl_init')) {
        error_log('waizBotApi: curl is unavailable');
        return null;
    }
    // WAIZ_TELEGRAM_API_BASE exists only for the local test double.
    $url = (defined('WAIZ_TELEGRAM_API_BASE') ? rtrim((string) WAIZ_TELEGRAM_API_BASE, '/') : 'https://api.telegram.org') . '/bot' . $botToken . '/' . $method;
    // After the hub's move (shared/hub-bot.php): a saved button that still opens the hub through t.me/waizearn_bot?startapp
    // goes out with the hub bot's link. Before the move, and for every other button, nothing changes.
    if (isset($payload['reply_markup'])) $payload['reply_markup'] = waizHubRewriteMarkup($payload['reply_markup']);
    /* A payload carrying a CURLFile is an UPLOAD, and Telegram accepts uploads
       only as multipart/form-data. JSON stays the body for everything else;
       multipart is used only when a local file rides along. This is what lets a
       video arrive as a real, playable Telegram video instead of a document the
       member has to download. Nested values (reply_markup, link previews) travel
       as JSON strings inside the multipart body, which is how Telegram reads them. */
    /* One upload per bot, per clip. A broadcast to 40 chats used to push the same
       video 40 times; after the first upload Telegram returns a file_id that is
       reused for the rest of this request. File ids belong to ONE bot, so the key
       carries the token's hash. */
    static $uploadedIds = [];
    $tokenKey = substr(hash('sha256', $botToken), 0, 16);
    foreach ($payload as $key => $value) {
        if ($value instanceof CURLFile && isset($uploadedIds[$tokenKey . '|' . $key . '|' . $value->getFilename()])) {
            $payload[$key] = $uploadedIds[$tokenKey . '|' . $key . '|' . $value->getFilename()];
        }
    }
    $hasFile = false;
    foreach ($payload as $value) { if ($value instanceof CURLFile) { $hasFile = true; break; } }
    if ($hasFile) {
        $body = [];
        foreach ($payload as $key => $value) {
            if ($value instanceof CURLFile)              $body[$key] = $value;
            elseif (is_bool($value))                     $body[$key] = $value ? 'true' : 'false';
            elseif (is_array($value) || is_object($value)) $body[$key] = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            else                                         $body[$key] = (string) $value;
        }
        $headers = [];
        // An upload takes longer than a text call; a 30 MB clip on a slow link
        // would otherwise be cut off mid-transfer.
        $timeoutSeconds = max($timeoutSeconds, 120);
    } else {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = ['Content-Type: application/json'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $body,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_TIMEOUT        => $timeoutSeconds,
        CURLOPT_CONNECTTIMEOUT => min($timeoutSeconds, 15),
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $response = curl_exec($ch);
    $err = curl_error($ch);
    curl_close($ch);
    /* The last failure, readable by the caller (dashboard test sends and the
       Commands sync chip show Telegram's own words, e.g. "chat not found").
       Never contains the token: curl errors and API descriptions do not echo
       the URL. */
    $GLOBALS['waizBotLastError'] = '';
    if ($response === false) {
        error_log('waizBotApi ' . $method . ' transport error: ' . $err);
        $GLOBALS['waizBotLastError'] = $method . ': ' . ($err !== '' ? $err : 'no response');
        return null;
    }
    $decoded = json_decode((string) $response, true);
    if (!is_array($decoded) || empty($decoded['ok'])) {
        error_log('waizBotApi ' . $method . ' API error: ' . substr((string) $response, 0, 300));
        $GLOBALS['waizBotLastError'] = $method . ': ' . (is_array($decoded) ? (string) ($decoded['description'] ?? 'refused') : 'unreadable reply');
        return null;
    }
    if ($hasFile && is_array($decoded['result'] ?? null)) {
        foreach ($payload as $key => $value) {
            if (!$value instanceof CURLFile) continue;
            $stored = $decoded['result'][$key] ?? null;   // result.video / result.photo[] …
            if (is_array($stored) && array_is_list($stored)) $stored = end($stored);
            if (is_array($stored) && !empty($stored['file_id'])) {
                $uploadedIds[$tokenKey . '|' . $key . '|' . $value->getFilename()] = (string) $stored['file_id'];
            }
        }
    }
    // Group message log (2026-11-26, shared/bot-group-messages.php): what our bots post in a supergroup — and what they
    // delete — so "Wipe all messages" can clear General or one topic exactly. Never throws and runs no DDL.
    if ((int) ($payload['chat_id'] ?? 0) <= -1000000000000 && preg_match('/^(send|copyMessage|forwardMessage|deleteMessage)/', $method)) {
        require_once dirname(__DIR__) . '/shared/bot-group-messages.php';
        waizGroupLogApi($method, $payload, $decoded['result'] ?? null);
    }
    // Waiz Chat (2026-11-27, shared/chat-room.php): a message our bots delete in the WaizEarn Chat — or a whole topic — leaves
    // the in-app chat at once. Never throws and runs no DDL.
    if ((int) ($payload['chat_id'] ?? 0) === -1004416172735 && preg_match('/^(?:deleteMessages?|deleteForumTopic)$/', $method)) {
        require_once dirname(__DIR__) . '/shared/chat-room.php';
        waizChatApiForget($method, $payload);
    }
    // Chat cleanup (2026-11-29, shared/bot-dm-tools.php): every private message our bots send — or delete — is remembered by
    // its id, so Bot Broadcast › Chat cleanup can delete them later (Telegram has no history to read). Never throws, no DDL.
    if ((int) ($payload['chat_id'] ?? 0) > 0 && preg_match('/^(send[A-Z]|copyMessages?$|forwardMessages?$|deleteMessages?$)/', $method)) {
        require_once dirname(__DIR__) . '/shared/bot-dm-tools.php';
        waizDmLogApi(waizDmBotOfToken($botToken), $method, $payload, $decoded['result'] ?? null);
    }
    return $decoded['result'] ?? null;
}

/**
 * A Telegram VIDEO the member can play in the chat — never a file to download.
 *
 * Why videos used to arrive as files: the broadcast code sent anything that was
 * not video/mp4 with sendDocument, and Telegram can only fetch an MP4 BY URL as
 * a streamable video. Dashboard uploads are often .mov (a phone screen
 * recording). Uploading the file itself with sendVideo lets Telegram process it
 * into a playable video; supports_streaming lets it start before it has fully
 * downloaded.
 *
 * $media may be a full URL, a site path ("/uploads/…") or a stored path
 * ("uploads/…"). When it points at one of OUR uploads that exists on disk the
 * file is uploaded; otherwise the URL is handed to Telegram as before.
 */
function waizBotVideoPayload(string $media, array $params = []): array {
    $params['supports_streaming'] = true;
    $local = waizBotLocalUpload($media);
    if ($local !== null) {
        // A phone's .mov is the same ISO media container as .mp4. Posting it as an
        // .mp4 named video/mp4 is what makes Telegram treat it as a playable video.
        $ext = strtolower(pathinfo($local, PATHINFO_EXTENSION));
        $mp4Family = in_array($ext, ['mp4', 'mov', 'm4v', 'qt'], true);
        $mime = $mp4Family ? 'video/mp4' : ((function_exists('mime_content_type') ? (string) @mime_content_type($local) : '') ?: 'video/mp4');
        $name = $mp4Family ? preg_replace('/\.[a-z0-9]+$/i', '', basename($local)) . '.mp4' : basename($local);
        $params['video'] = new CURLFile($local, $mime, $name);
    } else {
        $params['video'] = $media;
    }
    return $params;
}

/**
 * A Telegram PHOTO. One of our own uploads (up to Telegram's 10 MB photo
 * upload limit) is sent as the file itself, so Telegram never has to fetch our
 * URL — which fails on localhost, behind a WAF, or for a WebP it will not
 * recompress by URL. Anything else is handed over as a URL, as before.
 */
function waizBotPhotoPayload(string $media, array $params = []): array {
    $local = waizBotLocalUpload($media);
    if ($local !== null && (int) @filesize($local) <= 10 * 1024 * 1024) {
        $mime = (function_exists('mime_content_type') ? (string) @mime_content_type($local) : '') ?: 'image/jpeg';
        $params['photo'] = new CURLFile($local, $mime, basename($local));
    } else {
        $params['photo'] = $media;
    }
    return $params;
}

/**
 * ABSOLUTE public URL of a stored card media path ("uploads/…" or a full URL).
 * ⚠ This used waizSiteRootUrl(), which returns a PATH ("" live, "/waiz"
 * locally), so every photo went to Telegram as "/uploads/…" — not a URL — and
 * a command with an image never replied. Our own files are uploaded as files
 * (waizBotPhotoPayload / waizBotVideoPayload find them on disk from this URL);
 * the URL is only the fallback Telegram fetches itself.
 */
function waizBotCardMediaUrl(string $path): string {
    $path = trim($path);
    if ($path === '') return '';
    if (preg_match('#^https?://#i', $path)) return $path;
    $origin = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? (string) WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/');
    return $origin . '/' . ltrim((string) preg_replace('#^(\./|\.\./)+#', '', $path), '/');
}

/**
 * Deliver one rendered card (text + optional media + keyboard). When Telegram
 * refuses the media (unreachable URL, caption too long, wrong type) the words
 * and buttons still go out as a text message — a broken image must never mean
 * "the bot did not answer".
 */
function waizBotDeliverCard(string $botSlug, int $chatId, string $text, string $media, string $mediaType, array $keyboard, ?array $mediaList = null, string $forwardLink = ''): bool {
    // Two to five images / videos (one album) or a channel post to forward first (2026-11-15): shared/bot-cards.php.
    // A card with one image or video and no post keeps the original path below.
    if (($mediaList !== null && count($mediaList) > 1) || trim($forwardLink) !== '') {
        require_once dirname(__DIR__) . '/shared/bot-cards.php';
        $list = $mediaList ?? (trim($media) !== '' ? [['path' => $media, 'type' => $mediaType === 'video' ? 'video' : 'image']] : []);
        return waizCardDeliverPrivate($botSlug, $chatId, $text, $list, $keyboard, $forwardLink);
    }
    if ($mediaList !== null && count($mediaList) === 1) { $media = (string) $mediaList[0]['path']; $mediaType = (string) $mediaList[0]['type']; }
    // A live ranking picture ("live:rank:<app>", 2026-11-29): drawn now, or the one from the last 10 minutes; when it
    // cannot be drawn the words and buttons go alone. (Two or more media go through waizCardDeliver, which does the same.)
    require_once dirname(__DIR__) . '/shared/live-media.php';
    if (waizLiveMediaIs($media)) { $media = (string) (waizLiveMediaPath($media) ?? ''); $mediaType = $media !== '' ? 'image' : 'none'; }
    $common = ['chat_id' => $chatId, 'parse_mode' => 'HTML'];
    if ($keyboard) $common['reply_markup'] = ['inline_keyboard' => $keyboard];
    $url = waizBotCardMediaUrl($media);
    if ($url !== '' && in_array($mediaType, ['image', 'video'], true)) {
        $sent = $mediaType === 'video'
            ? waizBotApiFor($botSlug, 'sendVideo', waizBotVideoPayload($url, $common + ['caption' => $text]))
            : waizBotApiFor($botSlug, 'sendPhoto', waizBotPhotoPayload($url, $common + ['caption' => $text]));
        if ($sent !== null) return true;
        $mediaError = (string) ($GLOBALS['waizBotLastError'] ?? '');
    }
    $sent = waizBotApiFor($botSlug, 'sendMessage', $common + ['text' => $text, 'link_preview_options' => ['is_disabled' => true]]);
    if ($sent === null && !empty($mediaError) && ($GLOBALS['waizBotLastError'] ?? '') === '') $GLOBALS['waizBotLastError'] = $mediaError;
    return $sent !== null;
}

/**
 * The on-disk path of one of our own uploads, or null. Confined to an uploads/
 * folder, refuses "..", and skips anything over Telegram's 50 MB bot upload
 * ceiling (a larger file falls back to the URL, which is the old behaviour).
 */
function waizBotLocalUpload(string $media): ?string {
    $media = trim($media);
    if ($media === '') return null;
    $path = preg_match('#^https?://#i', $media) ? (string) parse_url($media, PHP_URL_PATH) : $media;
    $path = rawurldecode(str_replace('\\', '/', $path));
    $at = strpos($path, 'uploads/');
    if ($at === false) return null;
    $rel = substr($path, $at);
    if (str_contains($rel, '..')) return null;
    $webRoot = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');
    foreach ([$webRoot . '/' . $rel, rtrim(str_replace('\\', '/', __DIR__), '/') . '/' . $rel] as $file) {
        if (!is_file($file)) continue;
        $real = str_replace('\\', '/', (string) realpath($file));
        if ($real === '' || !str_contains($real, '/uploads/')) continue;
        if ((int) @filesize($real) > 50 * 1024 * 1024) return null;
        return $real;
    }
    return null;
}

// ============================================================================
//  /start REPLY
// ============================================================================

/**
 * A bot-specific Mini App deep link. Dashboard command buttons may use it.
 */
function waizBotStartAppUrl(string $payload = '', string $botSlug = 'learnify'): string {
    // @waizearn_bot's Mini App IS the hub: once the hub has moved to its own bot (shared/hub-bot.php), every hub link —
    // Choose App, tutorials, rankings, agent links, the /start card's {start} — names that bot instead.
    if ($botSlug === 'company') $botSlug = waizHubSlug();
    $username = function_exists('waizBotUsername') ? waizBotUsername($botSlug) : WAIZ_BOT_USERNAME;
    // Bot commands use the Main Mini App URL: this is the invitation format
    // members already share. Named-app links remain available separately via
    // waizAppDeepLink(), but must not replace a member's invite URL.
    $base = 'https://t.me/' . ($username !== '' ? $username : WAIZ_BOT_USERNAME) . '?startapp';
    return $payload === '' ? $base : $base . '=' . rawurlencode($payload);
}

/* The apps with a Tutorials page (shared/tutorials, 2026-11-25). A "Tutorial" button opens the app's Main Mini App with
   start parameter "tutorial" (or tutorial_<id>), and the app opens its Tutorials page — "How to Earn" first. */
if (!defined('WAIZ_TUTORIAL_APPS')) define('WAIZ_TUTORIAL_APPS', ['paldearn', 'learnify', 'hearnify']);
// A Tutorial button targets one of those apps, or "company": @waizearn_bot's Choose App Tutorial page (startapp=tutorials).
if (!defined('WAIZ_TUTORIAL_TARGETS')) define('WAIZ_TUTORIAL_TARGETS', ['paldearn', 'learnify', 'hearnify', 'company']);
function waizTutorialLink(string $app, string $id = ''): string {
    if ($app === 'company') return waizBotStartAppUrl('tutorials', 'company');
    if (!in_array($app, WAIZ_TUTORIAL_APPS, true)) $app = 'learnify';
    $id = (string) preg_replace('/[^a-z0-9]/', '', strtolower($id));
    return waizBotStartAppUrl('tutorial' . ($id !== '' ? '_' . $id : ''), $app);
}
/* Ranking Page (2026-11-29, the Sunday ranking pictures' "Open Rank"): opens an app on its ranking page with start parameter
   "rankings" (Pald Earn's own; Learnify and Hearnify read it too), or @waizearn_bot's Choose App Ranking page. */
function waizRankingLink(string $app): string {
    if ($app === 'company') return waizBotStartAppUrl('rankings', 'company');
    if (!in_array($app, WAIZ_TUTORIAL_APPS, true)) $app = 'paldearn';
    return waizBotStartAppUrl('rankings', $app);
}

/** One canonical public webhook URL. Production still deploys Learnify at /app. */
function waizBotWebhookUrl(string $botSlug): string {
    if ($botSlug === 'promoters') return \Waiz\Promoters\Lib\Config::promotersUrl('bot/webhook.php');
    $configured = trim((string) (getenv('WAIZ_TELEGRAM_WEBHOOK_URL') ?: ''));
    if ($botSlug === 'company' && $configured === '' && is_file(dirname(__DIR__) . '/waizearn_bot.php')) return rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/') . '/waizearn_bot.php';
    $base = $configured !== ''
        ? $configured
        : rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/') . '/app/telegram_bot.php';
    return $base . (str_contains($base, '?') ? '&' : '?') . 'bot=' . rawurlencode($botSlug);
}


/** Resolve the sender's real Mini App referral link without changing rewards. */
function waizBotUserInviteLink(int $telegramId, string $botSlug = 'learnify'): string {
    if ($botSlug === 'promoters') {
        // Promoters (rebuilt 2026-11-19): a member's invite link is their agent link into the Waiz apps.
        require_once dirname(__DIR__) . '/promoters/bootstrap.php';
        try {
            $member = $telegramId > 0 ? \Waiz\Promoters\App\Members::byTelegram((string) $telegramId) : null;
            if ($member) return \Waiz\Promoters\App\Agents::links($member)['bot'];
        } catch (Throwable $e) { error_log('Promoters invite link: ' . $e->getMessage()); }
        return \Waiz\Promoters\Lib\Config::miniAppLink();
    }
    if ($telegramId <= 0) return waizBotStartAppUrl('', $botSlug);
    if ($botSlug === 'hearnify' || $botSlug === 'tracearn') return waizBotStartAppUrl('ref_' . $telegramId, $botSlug);
    try {
        if ($botSlug === 'paldearn') {
            $fn = dirname(__DIR__) . '/paldearn/functions.php';
            if (is_file($fn)) require_once $fn;
            if (function_exists('peDB') && function_exists('peRefCodeFor')) {
                $st = peDB()->prepare('SELECT id FROM pe_users WHERE tg_id = ? LIMIT 1');
                $st->execute([$telegramId]);
                $uid = (int) ($st->fetchColumn() ?: 0);
                return $uid > 0 ? waizBotStartAppUrl(peRefCodeFor($uid), $botSlug) : waizBotStartAppUrl('', $botSlug);
            }
        }
        if (!function_exists('getDB')) return waizBotStartAppUrl('', $botSlug);
        $db = getDB();
        $st = $db->prepare("SELECT user_code FROM users WHERE telegram_id = ? OR tg_user_id = ? ORDER BY id DESC LIMIT 1");
        $st->execute([$telegramId, $telegramId]);
        $code = trim((string) ($st->fetchColumn() ?: ''));
        return $code !== '' ? waizBotStartAppUrl($code, $botSlug) : waizBotStartAppUrl('', $botSlug);
    } catch (Throwable $e) {
        error_log('waizBotUserInviteLink: ' . $e->getMessage());
        return waizBotStartAppUrl('', $botSlug);
    }
}

/** Escape user-supplied text for Telegram HTML parse mode. */
function waizBotEscape(string $text): string {
    return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
}

/**
 * Built-in commands intentionally empty. Every visible command, including
 * /start, is an administrator-managed dashboard card.
 */
function waizBotCommands(): array {
    return [];
}



/** Send a command response with useful app and community actions. */
function waizBotSendReply(
    int $chatId,
    string $command,
    string $firstName = '',
    string $payload = '',
    int $telegramId = 0,
    string $botSlug = 'learnify'
): bool {
    $svc = dirname(__DIR__) . '/dashboard/services/StartCardService.php';
    if (!is_file($svc)) return false;
    require_once $svc;
    // Cards always represent the current sender. A /start payload belongs to
    // whoever invited them; reusing it made the new member share the
    // inviter's link instead of their own.
    $inviteLink = waizBotUserInviteLink($telegramId, $botSlug);
    // /start has exactly one owner (waiz_bot_start_cards); every other command
    // is a dashboard command card. Neither has a built-in fallback: a card that
    // is off or missing means no automatic reply.
    if ($command === 'start') {
        $launchLink = $botSlug === 'promoters' && $payload !== '' ? waizBotStartAppUrl($payload, $botSlug) : $inviteLink;
        $card = StartCardService::payload($botSlug, $firstName, $launchLink, $telegramId);
        // The hub's own bot (2026-12-19) is never silent: until it has a /start card of its own (Dashboard › Bots) it
        // greets with @waizearn_bot's — its buttons built for this bot — or, with none, the built-in Choose App welcome.
        if ($card === null && $botSlug === 'hub') {
            $card = StartCardService::payload($botSlug, $firstName, $launchLink, $telegramId, 'company');
            if ($card === null) return waizHubWelcome($chatId, $firstName, $launchLink);
        }
        if ($card === null) return false;
        return waizBotDeliverCard($botSlug, $chatId, (string) $card['text'], (string) $card['image'], (string) ($card['media_type'] ?? 'image'), (array) $card['keyboard'],
            (array) ($card['media_list'] ?? []), (string) ($card['forward_link'] ?? ''));
    }
    $custom = StartCardService::commandPayload($botSlug, $command, $firstName, $inviteLink, $telegramId);
    if ($custom === null) return false;
    return waizBotDeliverCard($botSlug, $chatId, (string) $custom['text'], (string) $custom['media'], (string) $custom['media_type'], (array) $custom['keyboard'],
        (array) ($custom['media_list'] ?? []), (string) ($custom['forward_link'] ?? ''));
}

/** The hub bot's built-in /start (2026-12-19): used only while neither it nor @waizearn_bot has a /start card switched on. */
function waizHubWelcome(int $chatId, string $firstName, string $launchLink): bool {
    if ($chatId === 0) return false;
    require_once dirname(__DIR__) . '/shared/promoter-agents.php';
    $name = trim($firstName) !== '' ? waizBotEscape(trim($firstName)) : 'there';
    return waizBotApiFor('hub', 'sendMessage', ['chat_id' => $chatId, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true],
        'text' => '👋 <b>Welcome to Waiz Earn, ' . $name . "!</b>\n"
            . "Tap <b>Choose App</b> and pick Learnify, Pald Earn or Hearnify — play, learn or listen, and earn real cash. 💸\n\n"
            . 'Pumili ng app sa ibaba at magsimulang kumita.',
        'reply_markup' => ['inline_keyboard' => [[['text' => '🚀 Choose App', 'url' => $launchLink !== '' ? $launchLink : waizHubLink()]],
            [['text' => '📢 Waiz Earn Community', 'url' => waizAgentCommunityUrl()]]]]]) !== null;
}

// ============================================================================
//  UPDATE ROUTER
// ============================================================================


/**
 * Handle one Telegram update. Private chats receive bot guidance. In connected
 * groups/channels, enabled moderation policies delete service events or member
 * links without sending a reply, so only the company bot may publish links.
 */
function waizBotHandleUpdate(array $update, string $botSlug = 'learnify'): void {
    if (isset($update['inline_query']) && is_array($update['inline_query'])) {
        waizBotHandleInlineQuery($update['inline_query'], $botSlug);
        return;
    }
    // The webhook URL names its bot. Never fall back from an invalid slug to a
    // different bot, otherwise an update could alter another bot's audience or
    // moderation settings.
    if (!isset(waizBotRegistry()[$botSlug]) || waizBotToken($botSlug) === '') return;
    // Telegram sends the whole poll back whenever a vote lands, so the
    // dashboard's live counts cost nothing (shared/bot-polls.php).
    if (isset($update['poll']) && is_array($update['poll'])) {
        try {
            require_once dirname(__DIR__) . '/shared/bot-polls.php';
            waizPollUpdate($update['poll']);
        } catch (Throwable $e) { error_log('bot poll update: ' . $e->getMessage()); }
        return;
    }
    // Someone asked to join a private group: let them in if the operator said
    // so (Announcements › Groups & channels › Group tools).
    if (isset($update['chat_join_request']) && is_array($update['chat_join_request'])) {
        try {
            require_once dirname(__DIR__) . '/shared/bot-groups.php';
            waizGroupJoinRequest($update['chat_join_request'], $botSlug);
        } catch (Throwable $e) { error_log('bot join request: ' . $e->getMessage()); }
        return;
    }
    $membership = $update['my_chat_member'] ?? null;
    if (is_array($membership)) {
        $chat = is_array($membership['chat'] ?? null) ? $membership['chat'] : [];
        $newMembership = is_array($membership['new_chat_member'] ?? null) ? $membership['new_chat_member'] : [];
        $status = (string) ($newMembership['status'] ?? '');
        try {
            if (($chat['type']??'')==='private') upsertTelegramBotSubscriber($chat,$chat,$status,$botSlug);
            else upsertBotBroadcastChat($chat, $status, $newMembership, $botSlug);
        } catch (Throwable $e) { error_log('bot chat registration: '.$e->getMessage()); }
        return;
    }
    // Cache username → Telegram id as members join, leave or change roles.
    // Telegram's ordinary @username MessageEntity contains no user id, so
    // member-only mentions need this map before they can be checked live.
    $memberChange = $update['chat_member'] ?? null;
    if (is_array($memberChange)) {
        if ($botSlug === 'company') {
            try {
                $chat = (array) ($memberChange['chat'] ?? []);
                $new = (array) ($memberChange['new_chat_member'] ?? []);
                $user = (array) ($new['user'] ?? []);
                $chatId = (int) ($chat['id'] ?? 0);
                require_once dirname(__DIR__) . '/shared/bot-groups.php';
                ensureBotBroadcastChatsSchema();
                $q = getDB()->prepare("SELECT active,bot_status,can_delete_messages FROM waiz_bot_broadcast_chats WHERE bot='company' AND chat_id=? LIMIT 1");
                $q->execute([$chatId]); $connected = $q->fetch(PDO::FETCH_ASSOC);
                if ($connected && (int) $connected['active'] === 1 && (int) $connected['can_delete_messages'] === 1
                    && in_array((string) $connected['bot_status'], ['administrator','creator'], true)) {
                    require_once dirname(__DIR__) . '/shared/bot-moderation.php';
                    waizMentionRememberMember('company', $chatId, $user, (string) ($new['status'] ?? 'left'));
                }
            } catch (Throwable $e) { error_log('Bot mention membership update: ' . $e->getMessage()); }
        }
        return;
    }
    $message = $update['message'] ?? $update['edited_message'] ?? $update['channel_post'] ?? $update['edited_channel_post'] ?? null;
    if (!is_array($message)) return;

    $chat = $message['chat'] ?? [];
    // Every post the bot sees in a channel is remembered (where it is, which album it belongs to), so a post link pasted
    // into a group command or automatic reply can be forwarded — the whole album (shared/bot-cards.php, 2026-11-14).
    if (($chat['type'] ?? '') === 'channel' && (isset($update['channel_post']) || isset($update['edited_channel_post']))) {
        try { require_once dirname(__DIR__) . '/shared/bot-cards.php'; waizChannelPostRemember($message, $botSlug); }
        catch (Throwable $e) { error_log('channel post memory: ' . $e->getMessage()); }
    }
    if (($chat['type'] ?? '') !== 'private') {
        try {
            $chatId = (int) ($chat['id'] ?? 0);
            $messageId = (int) ($message['message_id'] ?? 0);
            require_once dirname(__DIR__) . '/shared/bot-groups.php';
            ensureBotBroadcastChatsSchema();
            try { $settings = waizGroupSettings($chatId, $botSlug); }
            catch (DomainException $e) {
                $me = waizBotApiFor($botSlug, 'getMe');
                $member = $me ? waizBotApiFor($botSlug, 'getChatMember', ['chat_id' => $chatId, 'user_id' => $me['id']]) : null;
                if (!$member) return;
                upsertBotBroadcastChat($chat, (string) $member['status'], $member, $botSlug);
                $settings = waizGroupSettings($chatId, $botSlug);
            }
            if ((int) ($settings['moderation_profile_version'] ?? 0) < 6 && $botSlug === 'company' && $chatId === -1004416172735) {
                waizGroupProvisionDiscussion($chatId, $botSlug);
                $settings = waizGroupSettings($chatId, $botSlug);
            }
            if (!in_array($settings['bot_status'], ['member', 'administrator', 'creator', 'restricted'], true)) return;
            require_once dirname(__DIR__) . '/shared/bot-moderation.php';
            $edited = isset($update['edited_message']) || isset($update['edited_channel_post']);
            // Group message log (2026-11-26): each message's topic and time, for "Wipe all messages" › General / one topic.
            if (($chat['type'] ?? '') === 'supergroup') { require_once dirname(__DIR__) . '/shared/bot-group-messages.php'; waizGroupLogIncoming($message, $edited); }
            // Waiz Chat (2026-11-27): the WaizEarn Chat rooms are shown live inside Learnify, Hearnify and Pald Earn — each
            // person's message is kept for them (shared/chat-room.php; never throws, so moderation below always runs).
            if ($botSlug === 'company' && $chatId === -1004416172735) { require_once dirname(__DIR__) . '/shared/chat-room.php'; waizChatRecordIncoming($message, $edited); }
            // WAIZEARN CHAT topics (2026-11-26): General is for announcements, agents' invite cards only in the language
            // topics, and /groupchats answers with the language chats (shared/bot-main-chat.php).
            if ($botSlug === 'company') {
                require_once dirname(__DIR__) . '/shared/bot-main-chat.php';
                if (waizMainChatHandle($message, $settings, $edited)) return;
            }
            if (waizDeleteDisallowedBotMentions($message, $botSlug)) return;
            if (!$edited && !empty($message['new_chat_members'])) waizGroupWelcome($message, $botSlug);
            require_once dirname(__DIR__) . '/shared/bot-spam-cleanup.php';
            if (!$edited && waizSpamHandleAdminReply($message, $botSlug, $settings)) return;
            $commandGuard = !$edited ? waizGroupCommandGuard($message, $botSlug, $settings) : 'none';
            if (in_array($commandGuard, ['duplicate','stale','throttled','ignore'], true)) return;
            if (waizModerateGroupMessage($message, $botSlug, $settings, $edited, $commandGuard === 'blocked')) return;
            if ($commandGuard === 'cooldown') {
                if ($botSlug === 'company' && $chatId === -1004416172735) {
                    require_once dirname(__DIR__) . '/shared/bot-private-group-commands.php';
                    waizDiscussionCommandReminder($message, $settings);
                } else waizGroupCommandCooldownReply($message, $botSlug);
                return;
            }
            if (!$edited && $commandGuard !== 'blocked') {
                if (waizGroupHandleCommand($message, $botSlug, $settings)) return;
                // Automatic replies (custom phrases such as "how to earn", then common questions) in any group whose
                // admin switched them on — a reply may forward a channel post first (2026-11-15).
                if (!empty($settings['faq_enabled'])) {
                    require_once dirname(__DIR__) . '/shared/bot-group-faq.php';
                    waizGroupFaqHandleMessage($message, $botSlug, $settings);
                }
            }
        } catch (Throwable $e) { error_log('bot activity registration: '.$e->getMessage()); }
        return;
    }

    $chatId = (int) ($chat['id'] ?? 0);
    if ($chatId === 0) return;
    // Chat cleanup (2026-11-29): what people send a bot in private (their /start, commands, anything) is remembered by its id
    // too, so Bot Broadcast › Chat cleanup can delete it with the bot's own messages (shared/bot-dm-tools.php).
    if ($chatId > 0 && (int) ($message['message_id'] ?? 0) > 0) {
        try { require_once dirname(__DIR__) . '/shared/bot-dm-tools.php'; waizDmLog($botSlug, $chatId, [(int) $message['message_id']], true); }
        catch (Throwable $e) { error_log('Chat cleanup log: ' . $e->getMessage()); }
    }

    $text = trim((string) ($message['text'] ?? ''));
    if ($text === '') return;

    $from = is_array($message['from'] ?? null) ? $message['from'] : [];
    $firstName = trim((string) ($from['username'] ?? ''));
    if ($firstName === '') $firstName = trim((string) ($from['first_name'] ?? ''));
    $telegramId = (int) ($from['id'] ?? 0);
    try { upsertTelegramBotSubscriber($from,$chat,'member',$botSlug); } catch(Throwable $e) { error_log('bot subscriber registration: '.$e->getMessage()); }

    if ($botSlug === 'company') {
        try {
            require_once dirname(__DIR__) . '/shared/bot-group-commands.php';
            require_once dirname(__DIR__) . '/shared/bot-private-group-commands.php';
            // /groupchats (2026-11-26): the WaizEarn Chat language topics as flag buttons.
            require_once dirname(__DIR__) . '/shared/bot-main-chat.php';
            if (waizGroupChatsCommand($message, isset($update['edited_message']))) return;
            if (waizDiscussionPrivateHandle($message, isset($update['edited_message']))) return;
        } catch (Throwable $e) {
            error_log('WAIZEARN private group command failed (' . get_class($e) . ')');
            if (function_exists('waizHelpRequest') && ($helpRequest = waizHelpRequest($message))) {
                $GLOBALS['waizHelpRequestSource'] = $helpRequest['source'];
                waizHelpStatus($helpRequest['command'], 'failed', get_class($e));
                waizHelpDeliver($message, 'The /' . $helpRequest['command'] . ' guide could not be loaded. Please try again shortly, or send /help for the available WaizEarn guides.',
                    [[['text' => 'Try /' . $helpRequest['command'] . ' again', 'url' => waizHelpCommandLink($helpRequest['command'])]]]);
                return;
            }
        }
    }

    // Promoters agent links (owner, 2026-11-27): "/start wpa_<code>" from t.me/waizearn_bot?start=wpa_<code> (or the code
    // typed on its own) is recorded for the agent here and answered with "🚀 Choose App" + "📢 Waiz Earn Community"
    // (shared/promoter-agents.php). Before, /start dropped the code and the friend was never counted.
    // Since 2026-12-19 the hub's own bot (@ChooseWaizEarn_Bot, slug 'hub') records them too: after the move, agents share
    // t.me/<hub bot>?start=wpa_<code>; links already shared with @waizearn_bot keep counting here.
    if (($botSlug === 'company' || $botSlug === 'hub') && !isset($update['edited_message'])) {
        try {
            require_once dirname(__DIR__) . '/shared/promoter-agents.php';
            if (waizAgentBotStart($message, $firstName, $botSlug)) return;
        } catch (Throwable $e) { error_log('Promoters agent link start: ' . $e->getMessage()); }
    }

    // @tracearn_bot: /start creates the Tracearn player with their inviter, and
    // the first ever /start seeds an editable welcome card (dashboard ›
    // Announcements › Bots) — without one, /start would answer nothing.
    if ($botSlug === 'tracearn' && preg_match('/^\/start(?:@\w+)?(?:\s|$)/i', $text)) {
        waizTracearnBotStart($from, $text);
    }

    // "Share" under a group or channel post opens t.me/<bot>?start=share: the
    // reader gets their own invite card with a Share button (people only).
    if (preg_match('/^\/start(?:@\w+)?\s+share$/i', $text)) {
        try { waizBotSendShareCard($chatId, $botSlug, $telegramId); } catch (Throwable $e) { error_log('bot share card: ' . $e->getMessage()); }
        return;
    }
    // @paldearn_bot live commands: /raffle, /balance and /rank answer with the player's own data (paldearn/services/BotService.php).
    // Only /tutorial (2026-11-25): after that switch they answer only while an admin has a command card of that name on.
    if ($botSlug === 'paldearn' && preg_match('/^\/(raffle|balance|rank)(?:@\w+)?\s*$/i', $text, $paldCommand)
        && (!waizCommandsTutorialOnly() || waizBotParseCommand($text, 'paldearn') !== 'unknown')) {
        try {
            require_once dirname(__DIR__) . '/paldearn/bootstrap.php';
            if (\PaldEarn\BotService::command(strtolower($paldCommand[1]), $telegramId, $chatId)) return;
        } catch (Throwable $e) { error_log('paldearn bot command: ' . $e->getMessage()); }
    }
    // @waizearnpromoters_bot: /editinvite opens the member's invite card editor, /myinvite sends the card with a Forward
    // button (promoters/src/InviteCard.php, 2026-11-25).
    if ($botSlug === 'promoters' && preg_match('/^\/(editinvite|myinvite)(?:@\w+)?\s*$/i', $text, $inviteCommand)) {
        try {
            require_once dirname(__DIR__) . '/promoters/bootstrap.php';
            if (\Waiz\Promoters\App\InviteCard::command(strtolower($inviteCommand[1]), $telegramId, $chatId)) return;
        } catch (Throwable $e) { error_log('promoters invite command: ' . $e->getMessage()); }
    }
    $command = waizBotParseCommand($text, $botSlug);
    if ($command === 'unknown') {
        /* Not a command the dashboard knows — so try the member's own words
           against the auto-replies (Announcements › Auto-replies). A bot that
           stays silent when someone asks it a question reads as broken. */
        try {
            require_once dirname(__DIR__) . '/shared/bot-replies.php';
            waizBotSendAutoReply($botSlug, $chatId, $text, $firstName, $telegramId);
        } catch (Throwable $e) { error_log('bot auto-reply: ' . $e->getMessage()); }
        return;
    }
    $payload = $command === 'start' ? waizBotParseStartPayload($text) : '';
    waizBotSendReply($chatId, $command, $firstName, $payload, $telegramId, $botSlug);
}

function waizBotInlineMediaPublicUrl(string $media): string {
    if($media==='')return '';
    $path=(string)(parse_url($media,PHP_URL_PATH)?:$media);
    $path=ltrim($path,'/');
    if(filter_var($media,FILTER_VALIDATE_URL))return $media;
    // pm-invite: a Promoters manager's invite card image, shared through @waizearn_bot (2026-11-26).
    return preg_match('~^uploads/(?:start-cards|announcements|pm-invite)/[A-Za-z0-9._-]+\.(?:jpe?g|png|webp|mp4)$~i',$path)
        ?rtrim(defined('WAIZ_PUBLIC_ORIGIN')?WAIZ_PUBLIC_ORIGIN:'https://waizearn.com','/').'/'.$path:'';
}

/** Telegram's inline photo URL must be a fetchable JPEG. */
function waizBotInlinePhotoUrl(string $media): string {
    $public=waizBotInlineMediaPublicUrl($media);
    if($public==='')return '';
    $path=ltrim((string)parse_url($public,PHP_URL_PATH),'/');
    $local=preg_match('~^uploads/(?:start-cards|announcements|pm-invite)/[A-Za-z0-9._-]+\.(?:jpe?g|png|webp)$~i',$path)?dirname(__DIR__).'/'.$path:'';
    if(preg_match('~\.jpe?g$~i',$path)&&($local===''||!is_file($local)||filesize($local)<=5*1024*1024))return $public;
    if(function_exists('imagecreatefromstring')&&$local!==''){
        return rtrim(defined('WAIZ_PUBLIC_ORIGIN')?WAIZ_PUBLIC_ORIGIN:'https://waizearn.com','/').'/app/telegram_inline_photo.php?path='.rawurlencode($path);
    }
    return '';
}

/**
 * Keep the source card's layout, minus every Share button: a shared copy lands
 * in someone else's chat, where a web_app button is not allowed and a share
 * button would share the sharer's card again.
 */
function waizBotSharedKeyboard(array $rows,string $invite,string $label): array {
    $flat=[];$hasInvite=false;
    foreach($rows as $row)foreach((array)$row as $button){
        if(!is_array($button)||trim((string)($button['text']??''))==='')continue;
        if(waizBotShareIsButton($button)||isset($button['web_app']))continue;
        if(($button['url']??'')===$invite)$hasInvite=true;
        $flat[]=$button;
    }
    if(!$hasInvite)$flat[]=['text'=>'Open '.$label,'url'=>$invite];
    $columns=count($rows[0]??[])?:1;
    return array_chunk(array_slice($flat,0,16),max(1,min(4,$columns)));
}

/** One inline result carries a full card; photos have a 1024-character caption cap. */
function waizBotInlineCardResult(string $botSlug,string $requested,int $telegramId,string $title,string $body,array $keyboard,string $media='',string $mediaType='image'): array {
    $id=substr(hash('sha256',$botSlug.'|'.$requested.'|'.$telegramId),0,32);
    $base=['id'=>$id,'title'=>$title,'description'=>'Share this card with your personal invitation','reply_markup'=>['inline_keyboard'=>$keyboard]];
    $photo=$mediaType==='image'?waizBotInlinePhotoUrl($media):'';
    if($photo!==''&&mb_strlen(strip_tags($body))<=1024){
        return $base+['type'=>'photo','photo_url'=>$photo,'thumbnail_url'=>$photo,'caption'=>$body,'parse_mode'=>'HTML'];
    }
    $preview=$photo!==''?$photo:waizBotInlineMediaPublicUrl($media);
    $content=['message_text'=>$body,'parse_mode'=>'HTML','link_preview_options'=>$preview!==''?['url'=>$preview,'prefer_large_media'=>true,'show_above_text'=>true]:['is_disabled'=>true]];
    return $base+['type'=>'article','input_message_content'=>$content];
}

/**
 * LEGACY inline-mode sharing. New Share buttons are web_app buttons that open
 * share-launch.php (Telegram's Share Message dialog). Messages delivered before
 * that still carry switch_inline_query_chosen_chat buttons, and this keeps them
 * working — with the same card builder the new path uses.
 */
function waizBotHandleInlineQuery(array $query, string $botSlug): void {
    $queryId = (string) ($query['id'] ?? '');
    if ($queryId === '') return;
    $from = is_array($query['from'] ?? null) ? $query['from'] : [];
    $telegramId = (int) ($from['id'] ?? 0);
    $requested = trim((string) ($query['query'] ?? ''));
    $results = [];
    $route = null;
    if ($requested === 'waiz_invite') $route = ['cmd', 'start'];
    elseif (preg_match('/^waiz_(?:share_command|forward)_([a-z0-9_]{1,32})$/', $requested, $m)) $route = ['cmd', $m[1]];
    elseif (preg_match('/^waiz_(?:share_)?broadcast_([1-9][0-9]{0,10})$/', $requested, $m)) $route = ['bc', $m[1]];
    elseif ($botSlug === 'paldearn' && preg_match('/^waiz_(?:share_)?pald_broadcast_([1-9][0-9]{0,10})$/', $requested, $m)) $route = ['pald', $m[1]];
    if ($telegramId > 0 && $route !== null) {
        $label = (string) (waizBotRegistry()[$botSlug]['label'] ?? ucfirst($botSlug));
        $name = trim((string) ($from['first_name'] ?? $from['username'] ?? '')) ?: 'friend';
        $card = null;
        try { $card = waizBotShareCard($botSlug, $route[0], $route[1], $telegramId, $name); }
        catch (Throwable $e) { error_log('Bot inline card: ' . $e->getMessage()); }
        if (!$card && $requested === 'waiz_invite') {
            $card = ['title' => 'Share your invitation', 'body' => '<b>Join me on ' . waizBotEscape($label) . "!</b>\n\nOpen my invitation to get started.",
                     'media' => '', 'media_type' => 'image', 'keyboard' => waizBotSharedKeyboard([], waizBotUserInviteLink($telegramId, $botSlug), $label)];
        }
        if ($card) $results[] = waizBotInlineCardResult($botSlug, $requested, $telegramId, $card['title'], $card['body'], $card['keyboard'], $card['media'], $card['media_type']);
    }
    waizBotApiFor($botSlug, 'answerInlineQuery', ['inline_query_id'=>$queryId, 'results'=>$results, 'cache_time'=>0, 'is_personal'=>true]);
}

/**
 * Return a supported command name, "unknown" for unsupported slash commands,
 * or "unknown" for anything that is not an enabled bot command.
 */
function waizBotParseCommand(string $text, string $botSlug = 'learnify'): string {
    $text = trim($text);
    if (!preg_match('/^\/([A-Za-z0-9_]{1,32})(?:@([A-Za-z0-9_]{5,32}))?(?:\s|$)/', $text, $m)) {
        return 'unknown';
    }
    if (isset($m[2]) && $m[2] !== '' && strcasecmp($m[2], waizBotUsername($botSlug)) !== 0) {
        return 'unknown';
    }
    $command = strtolower($m[1]);
    // The hub's own bot (2026-12-19) always answers /start: waizBotSendReply() picks its card, else @waizearn_bot's, else
    // the built-in Choose App welcome (waizHubWelcome).
    if ($command === 'start' && $botSlug === 'hub') return 'start';
    $svc=dirname(__DIR__).'/dashboard/services/StartCardService.php';if(is_file($svc)){try{require_once $svc;
        // /start belongs to the dashboard Welcome card, not to a default
        // response and not to a duplicate command-card row.
        if($command==='start'){$card=StartCardService::get($botSlug);if($card&&!empty($card['is_enabled'])&&trim((string)$card['title'])!=='')return 'start';}
        foreach(StartCardService::commands($botSlug) as $row)if($row['command_name']===$command&&!empty($row['is_enabled']))return $command;
    }catch(Throwable $e){error_log('Bot command lookup: '.$e->getMessage());}}
    return 'unknown';
}

/**
 * Pull the deep-link payload out of "/start", "/start PAYLOAD" or
 * "/start@learnifyapp_bot PAYLOAD". Returns '' for a bare /start, any other
 * command, or a payload that isn't shaped like one Telegram would have sent
 * (A-Z a-z 0-9 _ -, max 64 chars) — that value is echoed into a URL, so a
 * strict allowlist keeps anything injectable out of the button.
 */
function waizBotParseStartPayload(string $text): string {
    if (!preg_match('/^\/start(?:@\w+)?(?:\s+(\S+))?\s*$/i', trim($text), $m)) return '';
    $payload = isset($m[1]) ? trim($m[1]) : '';
    return preg_match('/^[A-Za-z0-9_-]{1,64}$/', $payload) ? $payload : '';
}

// ============================================================================
//  SETUP (run once per deploy — see telegram_bot.php?action=setup&key=...)
// ============================================================================

/** Point Telegram at this webhook and register all supported commands. */
function waizBotInstallWebhook(string $webhookUrl, string $secret, string $botSlug = 'learnify'): array {
    // The repair control must restore the same menu managed in the dashboard.
    // Earlier it sent waizBotCommands() alone, silently removing custom cards.
    // One source of truth for the menu (order included): StartCardService.
    $published = waizBotCommands();
    $svc = dirname(__DIR__) . '/dashboard/services/StartCardService.php';
    if (is_file($svc)) {
        try {
            require_once $svc;
            $published = [];
            foreach (StartCardService::menuCommands($botSlug) as $row) $published[$row['command']] = $row['description'];
        } catch (Throwable $e) {
            error_log('Bot command menu repair: ' . $e->getMessage());
        }
    }
    $out = [];
    $out['setWebhook'] = waizBotApiFor($botSlug, 'setWebhook', [
        'url' => $webhookUrl,
        'secret_token' => $secret,
        // chat_join_request arrives only when it is asked for, so a bot that
        // was installed before Group tools existed needs its webhook repaired
        // once before it can approve anybody.
        'allowed_updates' => ['message', 'edited_message', 'channel_post', 'edited_channel_post', 'my_chat_member', 'chat_member', 'inline_query', 'chat_join_request', 'poll'],
        // Preserve membership updates so newly-added channels are registered.
        'drop_pending_updates' => false,
    ]) !== null;
    $commands = array_map(
        static fn(string $description, string $command): array => [
            'command' => $command,
            'description' => mb_substr($description, 0, 256),
        ],
        $published,
        array_keys($published)
    );
    // Telegram's delete method is the honest empty state. An empty Commands
    // menu looks like a broken configuration to members.
    $out['setMyCommands'] = ($commands === []
        ? waizBotApiFor($botSlug, 'deleteMyCommands', [])
        : waizBotApiFor($botSlug, 'setMyCommands', ['commands' => $commands])) !== null;
    $out['setChatMenuButton'] = waizBotApiFor($botSlug, 'setChatMenuButton', [
        'menu_button' => ['type' => $commands === [] ? 'default' : 'commands'],
    ]) !== null;
    return $out;
}


/* ── @tracearn_bot hooks (2026-09-25) ──────────────────────────────────────
   Tracearn's own side lives in tracearn/services/BotService.php; this only
   calls into it from the shared webhook. Never throws: a bot reply must not
   fail because Tracearn's database is briefly unreachable. */
function waizTracearnBotStart(array $from, string $text): void {
    try {
        if (!is_file(dirname(__DIR__) . '/tracearn/bootstrap.php')) throw new RuntimeException('Tracearn is not installed on this server.'); /* a catchable error, not a fatal require */
        require_once dirname(__DIR__) . '/tracearn/bootstrap.php';
        \Tracearn\BotService::startFromChat($from, waizBotParseStartPayload($text));
    } catch (Throwable $e) { error_log('tracearn bot start: ' . $e->getMessage()); }
    try { waizTracearnEnsureStartCard(); } catch (Throwable $e) { error_log('tracearn start card: ' . $e->getMessage()); }
}

/** One default welcome card for @tracearn_bot — seeded once, then the operator's to edit. */
function waizTracearnEnsureStartCard(): void {
    $svc = dirname(__DIR__) . '/dashboard/services/StartCardService.php';
    if (!is_file($svc)) return;
    require_once $svc;
    if (StartCardService::get('tracearn') !== null) return;
    StartCardService::save('tracearn', [
        'title' => 'Welcome to Tracearn, {name}! ●➜★',
        'body'  => "✍️ Trace the route · earn Trace Points\n🔑 Collect keys · enter Rooms · win the top 3\n👥 Invite friends · they carry your cash home",
        'buttons' => [
            ['text' => '▶ Play Tracearn', 'type' => 'open_app'],
            ['text' => '👥 Invite friends', 'type' => 'share_invite'],
        ],
        'button_columns' => 1,
        'is_enabled' => 1,
    ]);
}

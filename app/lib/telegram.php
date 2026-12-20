<?php
declare(strict_types=1);

/**
 * Telegram initData verification and deep-link construction.
 *
 * No user identity is trusted before the HMAC passes. The signature proves the
 * payload came from Telegram; auth_date proves it is not a replay of an old one.
 */

/**
 * Every token that may legitimately have signed initData reaching this hub.
 *
 * The hub is opened from @waizearn_bot, but a person who joined before the
 * Learnify rename may arrive through the original bot — and Telegram signs with
 * whichever bot opened the Mini App. Accepting every configured token is what
 * keeps those accounts recognised; the account itself is keyed on the Telegram
 * user id, which is the same person on every bot.
 */
function whBotTokens(): array
{
    $tokens = [];
    // @waizearn_bot's own token (TELEGRAM_BOT_TOKEN) lives in Learnify's protected config, which the bot registry loads
    // but this hub never did: Telegram signs the hub's launch data with @waizearn_bot, so every visitor stayed anonymous
    // and an agent's link (startapp=wpa_<code>) opened here was never recorded (found 2026-11-27). Every constant in that
    // file is defined only when it is not defined yet, so loading it adds the missing token and changes nothing else.
    if (!defined('TELEGRAM_BOT_TOKEN') && !function_exists('waizBotRegistry')) {
        $config = dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
        if (is_file($config)) require_once $config;
    }
    if (function_exists('waizBotRegistry') && function_exists('waizBotToken')) {
        foreach (array_keys(waizBotRegistry()) as $slug) {
            try { $t = (string) waizBotToken((string) $slug); if ($t !== '') $tokens[] = $t; }
            catch (Throwable $e) { /* a bot without a token simply cannot sign */ }
        }
    }
    foreach (['WAIZ_BOT_TOKEN', 'TELEGRAM_BOT_TOKEN', 'LEARNIFY_BOT_TOKEN', 'BOT_TOKEN'] as $const) {
        if (defined($const) && (string) constant($const) !== '') $tokens[] = (string) constant($const);
    }
    return array_values(array_unique($tokens));
}

/** The bot token for this hub, taken from the platform's registry. */
function whBotToken(): string
{
    if (function_exists('waizBotToken')) {
        foreach (['waizearn', 'waiz', 'default'] as $slug) {
            try {
                $token = (string) waizBotToken($slug);
                if ($token !== '') return $token;
            } catch (Throwable $e) { /* try the next slug */ }
        }
    }
    foreach (['WAIZ_BOT_TOKEN', 'BOT_TOKEN', 'TELEGRAM_BOT_TOKEN'] as $const) {
        if (defined($const) && (string) constant($const) !== '') return (string) constant($const);
    }
    return '';
}

/**
 * The member's Telegram profile photo, as a URL this page may show.
 *
 * Telegram puts photo_url in initData only sometimes, so the hero avatar was
 * usually just a letter. When it is missing the bot is asked once
 * (getUserProfilePhotos → getFile) and the file is SAVED LOCALLY: a Telegram
 * file URL embeds the bot token, so it must never reach a page. A hit is
 * remembered for a week and a miss for a day, so an account without a photo is
 * not looked up on every open.
 */
function whMemberPhoto(int $telegramId, string $fromInitData = ''): string
{
    $direct = trim($fromInitData);
    $isUrl = (bool) preg_match('#^https://#i', $direct);
    if ($telegramId <= 0) return $isUrl ? $direct : '';

    $root = dirname(__DIR__, 2);
    $key = 'tg_photo_' . $telegramId;
    $cached = function_exists('whSetting') ? (string) whSetting($key, '') : '';
    if ($cached !== '') {
        [$at, $path] = array_pad(explode('|', $cached, 2), 2, '');
        if ((int) $at > time() - ($path === '' ? 86400 : 7 * 86400)) {
            if ($path !== '' && is_file($root . $path)) return $path;
            if ($path === '') return $isUrl ? $direct : '';
        }
    }
    if ($isUrl) return $direct;   // already public; nothing to fetch or store

    $token = whBotToken();
    if ($token === '' || !function_exists('curl_init')) return '';
    $call = static function (string $method, array $params) use ($token) {
        $ch = curl_init('https://api.telegram.org/bot' . $token . '/' . $method . '?' . http_build_query($params));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $json = json_decode((string) $raw, true);
        return is_array($json) && !empty($json['ok']) ? ($json['result'] ?? null) : null;
    };

    $path = '';
    try {
        $photos = $call('getUserProfilePhotos', ['user_id' => $telegramId, 'limit' => 1]);
        $sizes = is_array($photos['photos'][0] ?? null) ? $photos['photos'][0] : [];
        $largest = $sizes ? (array) end($sizes) : [];
        $fileId = (string) ($largest['file_id'] ?? '');
        if ($fileId !== '') {
            $file = $call('getFile', ['file_id' => $fileId]);
            $remote = (string) ($file['file_path'] ?? '');
            if ($remote !== '' && !str_contains($remote, '..')) {
                $bytes = @file_get_contents('https://api.telegram.org/file/bot' . $token . '/' . ltrim($remote, '/'));
                if (is_string($bytes) && strlen($bytes) > 256) {
                    $name = 'tg_' . $telegramId . '_' . substr(sha1($remote), 0, 10) . '.jpg';
                    $dir = function_exists('waizUploadFsPath') ? waizUploadFsPath('uploads/avatars/') : $root . '/uploads/avatars/';
                    if (!is_dir($dir)) @mkdir($dir, 0775, true);
                    if (@file_put_contents(rtrim($dir, '/\\') . '/' . $name, $bytes) !== false) {
                        $path = '/uploads/avatars/' . $name;
                    }
                }
            }
        }
    } catch (Throwable $e) {
        error_log('whMemberPhoto: ' . $e->getMessage());
    }
    if (function_exists('whSaveSetting')) {
        try { whSaveSetting($key, time() . '|' . $path); } catch (Throwable $e) { }
    }
    return $path;
}

/**
 * Verify a Telegram initData query string.
 *
 * Returns the parsed payload on success, or null. A missing bot token returns
 * null too: an unverifiable payload must never be treated as verified.
 */
function whVerifyInitData(string $initData, ?string $token = null): ?array
{
    $initData = trim($initData);
    if ($initData === '') return null;

    $tokens = $token !== null && $token !== '' ? [$token] : whBotTokens();
    if (!$tokens) return null;

    parse_str($initData, $fields);
    if (!is_array($fields) || empty($fields['hash']) || !is_string($fields['hash'])) return null;

    $hash = (string) $fields['hash'];
    unset($fields['hash']);

    // The check string is every remaining field as key=value, sorted by key,
    // joined with newlines. Order matters; anything else fails the compare.
    ksort($fields);
    $pairs = [];
    foreach ($fields as $key => $value) {
        if (is_array($value)) continue;
        $pairs[] = $key . '=' . $value;
    }
    $checkString = implode("\n", $pairs);

    // Valid if ANY configured bot signed it.
    $signed = false;
    foreach ($tokens as $candidate) {
        $secret = hash_hmac('sha256', $candidate, 'WebAppData', true);
        if (hash_equals(hash_hmac('sha256', $checkString, $secret), $hash)) { $signed = true; break; }
    }
    if (!$signed) return null;

    $authDate = (int) ($fields['auth_date'] ?? 0);
    if ($authDate <= 0 || (time() - $authDate) > WH_INITDATA_MAX_AGE) return null;

    $user = [];
    if (!empty($fields['user'])) {
        $decoded = json_decode((string) $fields['user'], true);
        if (is_array($decoded)) $user = $decoded;
    }

    return [
        'user'          => $user,
        'telegram_id'   => isset($user['id']) ? (int) $user['id'] : 0,
        'username'      => (string) ($user['username'] ?? ''),
        'language_code' => (string) ($user['language_code'] ?? ''),
        'auth_date'     => $authDate,
        'start_param'   => is_string($fields['start_param'] ?? null) ? (string) $fields['start_param'] : '',
    ];
}

/**
 * The deep link for one app, carrying the hub user's Telegram ID as a referral
 * so the destination app can attribute the visit.
 */
function whDeepLink(array $app, int $telegramId = 0): string
{
    $bot = ltrim(trim((string) ($app['bot_username'] ?? '')), '@');
    if ($bot === '') return '';
    if (array_key_exists('startapp_enabled', $app) && (int)$app['startapp_enabled'] !== 1) {
        return 'https://t.me/' . $bot;
    }
    $payload = trim((string) ($app['startapp'] ?? '')) ?: 'hub';
    if ($telegramId > 0) $payload .= '_ref' . $telegramId;
    // Telegram accepts only [A-Za-z0-9_-] in a startapp payload; anything else
    // silently drops the parameter and the referral is lost.
    $payload = preg_replace('/[^A-Za-z0-9_-]/', '', $payload) ?: 'hub';
    // With a Mini App short name this opens the APP; without one, the bot chat.
    require_once dirname(__DIR__, 2) . '/shared/app-links.php';
    return waizAppDeepLink((string) ($app['slug'] ?? ''), $bot, $payload);
}

/**
 * Per-IP rate limit for the launch endpoint (§14).
 *
 * The counter used to live in $_SESSION, which meant it was defeated by
 * deleting a cookie and it minted a session file — one inode, thirty days — for
 * every anonymous launch. It now shares the platform store, which is keyed on
 * the bucket alone and costs nothing per visitor.
 */
function whRateLimit(string $bucket, int $perMinute): bool
{
    require_once dirname(__DIR__, 2) . '/shared/ratelimit.php';
    return waizRateLimitHit($bucket, $perMinute, 60);
}

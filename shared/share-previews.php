<?php
declare(strict_types=1);
/**
 * Share previews — Announcements › Share previews.
 *
 * A member's invite goes out as a real Telegram message laid out like a channel
 * post: a bold headline and text, the operator's image, and one clickable button
 * that opens the app's bot with the referral code kept. It is a
 * PreparedInlineMessage sent through Telegram.WebApp.shareMessage(), so no
 * waizearn.com link preview appears. share.php stays only for crawlers outside
 * Telegram.
 *
 * Stored in waiz_reward_settings under `share_previews` and mirrored to
 * protected/share-previews.json on every save. Hearnify, PaldEarn and Tracearn
 * cannot read the main settings table; before the mirror they silently shared
 * the built-in design whatever the operator saved.
 *   { slug: {enabled, title, description, image, button_text, caption_above,
 *            copy_button, share_text, audience (people|everyone), updated_at} }
 *
 * Telegram's rules, kept in this one file:
 *  - an inline photo result must be a JPEG (waizShareJpeg makes the copy);
 *  - a caption holds 1024 characters; *bold* and _italic_ become HTML;
 *  - the image itself cannot carry a link — the inline button is the link.
 */
if (!function_exists('waizSharePreviewApps')) {
    /** slug => [label, bot]. Every bot in the registry, plus the four apps. */
    function waizSharePreviewApps(): array
    {
        $apps = [
            'learnify' => ['label' => 'Learnify', 'bot' => 'learnifyapp_bot'],
            'hearnify' => ['label' => 'Hearnify', 'bot' => 'hearnify_bot'],
            'paldearn' => ['label' => 'PaldEarn', 'bot' => 'paldearn_bot'],
            'tracearn' => ['label' => 'Tracearn', 'bot' => 'tracearn_bot'],
            'company'  => ['label' => 'Waiz Earn (company bot)', 'bot' => 'waizearn_bot'],
            'promoters' => ['label' => 'Promoters', 'bot' => class_exists(\Waiz\Promoters\Lib\Config::class) ? \Waiz\Promoters\Lib\Config::botUsername() : 'waizearnpromoters_bot'],
        ];
        if (function_exists('waizBotRegistry')) {
            try {
                foreach (waizBotRegistry() as $slug => $meta) {
                    $apps[$slug] = [
                        'label' => (string) ($apps[$slug]['label'] ?? ($meta['label'] ?? ucfirst((string) $slug))),
                        'bot'   => preg_replace('/[^A-Za-z0-9_]/', '', (string) ($meta['username'] ?? ($apps[$slug]['bot'] ?? ''))),
                    ];
                }
            } catch (Throwable $e) {}
        }
        return $apps;
    }

    function waizSharePreviewsFile(): string
    {
        return dirname(__DIR__) . '/protected/share-previews.json';
    }

    /** Every saved design: the main settings table when this app can read it, otherwise the mirror. */
    function waizSharePreviews(): array
    {
        if (function_exists('getRewardSetting')) {
            $all = getRewardSetting('share_previews');
            if (is_array($all)) return $all;
        }
        $file = waizSharePreviewsFile();
        $raw = is_file($file) ? @file_get_contents($file) : false;
        $all = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($all) ? $all : [];
    }

    /** Write the mirror the apps without the settings table read. False when protected/ is not writable. */
    function waizSharePreviewsMirror(array $all): bool
    {
        $file = waizSharePreviewsFile();
        $json = (string) json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (is_file($file) && @file_get_contents($file) === $json) return true;
        return is_dir(dirname($file)) && @file_put_contents($file, $json, LOCK_EX) !== false;
    }

    function waizSharePreviewFor(string $slug): array
    {
        $all = waizSharePreviews();
        $row = is_array($all[$slug] ?? null) ? $all[$slug] : [];
        $saved = $row !== [];
        return [
            'saved'         => $saved,
            // Nothing saved yet: on, so the built-in text applies until it is edited.
            'enabled'       => $saved ? !empty($row['enabled']) : true,
            'title'         => (string) ($row['title'] ?? ''),
            'description'   => (string) ($row['description'] ?? ''),
            'image'         => (string) ($row['image'] ?? ''),
            'button_text'   => (string) ($row['button_text'] ?? ''),
            'caption_above' => array_key_exists('caption_above', $row) ? !empty($row['caption_above']) : true,
            'copy_button'   => !empty($row['copy_button']),
            'share_text'    => (string) ($row['share_text'] ?? ''),
            // Who may receive a share: people only unless groups and channels are allowed.
            'audience'      => (($row['audience'] ?? 'people') === 'everyone') ? 'everyone' : 'people',
            'updated_at'    => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * Where the share button sends people.
     *
     * A MEMBER'S share ($ref given) opens with that member's own referral link,
     * the exact link their invite sheet shows and copies:
     * https://t.me/<bot>?startapp=<code>. That is the bot's Main Mini App, which
     * opens the app itself and hands the code over as start_param, so the friend
     * is credited to the inviter (2026-09-25; the card used to carry the
     * named-app link t.me/<bot>/<app>?startapp=…, a different link from every
     * other invite in the system: waizBotStartAppUrl() / waizBotUserInviteLink()).
     * Without a ref (the dashboard's preview and test) the short-name link
     * applies. A /start payload always means the chat.
     */
    function waizShareBotUrl(string $slug, string $ref = '', string $start = ''): string
    {
        require_once __DIR__ . '/app-links.php';
        $apps = waizSharePreviewApps();
        $meta = $apps[$slug] ?? $apps['learnify'];
        $bot = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($meta['bot'] ?? 'learnifyapp_bot')) ?: 'learnifyapp_bot';
        $code = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $ref);
        if ($code !== '' && trim($start) === '') return 'https://t.me/' . $bot . '?startapp=' . rawurlencode($code);
        return waizAppDeepLink($slug, $bot, $ref, $start);
    }

    /** Telegram HTML from the operator's text: escaped first, then *bold* and _italic_. */
    function waizShareFormat(string $text): string
    {
        $html = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = (string) preg_replace('/\*(?=\S)([^*\n<>]+?)(?<=\S)\*/u', '<b>$1</b>', $html);
        return (string) preg_replace('/(?<![\p{L}\p{N}_])_(?=\S)([^_\n<>]+?)(?<=\S)_(?![\p{L}\p{N}_])/u', '<i>$1</i>', $html);
    }

    /** The same text without the markers, for the plain link share of older Telegram apps. */
    function waizSharePlain(string $text): string
    {
        $text = (string) preg_replace('/\*(?=\S)([^*\n]+?)(?<=\S)\*/u', '$1', $text);
        return (string) preg_replace('/(?<![\p{L}\p{N}_])_(?=\S)([^_\n]+?)(?<=\S)_(?![\p{L}\p{N}_])/u', '$1', $text);
    }

    /**
     * A JPEG copy of a site image — Telegram inline photos must be JPEG — made
     * once and kept under uploads/share/jpg/ by content hash. $card turns a
     * square app logo into a 1200×630 card on the brand's night-sky gradient.
     * Without GD the original path comes back unchanged.
     */
    function waizShareJpeg(string $sitePath, bool $card = false): string
    {
        $sitePath = '/' . ltrim($sitePath, '/');
        $root = dirname(__DIR__);
        $file = $root . $sitePath;
        if (!is_file($file)) return $sitePath;
        if (!$card && preg_match('/\.jpe?g$/i', $file)) return $sitePath;
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) return $sitePath;
        $rel = '/uploads/share/jpg/' . substr(sha1((string) sha1_file($file) . ($card ? '|card' : '')), 0, 24) . '.jpg';
        if (is_file($root . $rel)) return $rel;
        $src = @imagecreatefromstring((string) file_get_contents($file));
        if (!$src) return $sitePath;
        $w = max(1, imagesx($src));
        $h = max(1, imagesy($src));
        if ($card) {
            [$cw, $ch] = [1200, 630];
            $dst = imagecreatetruecolor($cw, $ch);
            for ($y = 0; $y < $ch; $y++) {
                $t = $y / ($ch - 1);
                imageline($dst, 0, $y, $cw, $y, imagecolorallocate($dst, (int) round(24 - 17 * $t), (int) round(30 - 21 * $t), (int) round(72 - 46 * $t)));
            }
            $scale = min(380 / $w, 380 / $h);
        } else {
            $scale = min(1, 1600 / $w, 1600 / $h);
            [$cw, $ch] = [max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))];
            $dst = imagecreatetruecolor($cw, $ch);
            // Transparent areas land on the dark theme, not on black.
            imagefill($dst, 0, 0, imagecolorallocate($dst, 11, 16, 32));
        }
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, (int) (($cw - $nw) / 2), (int) (($ch - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
        if (!is_dir(dirname($root . $rel))) @mkdir(dirname($root . $rel), 0775, true);
        return @imagejpeg($dst, $root . $rel, 88) ? $rel : $sitePath;
    }

    /** The built-in text, used for any field left blank and whenever a design is switched off. */
    function waizShareDefaults(string $label): array
    {
        return ['title' => 'Join me on ' . $label, 'body' => 'Open the app and start earning rewards.', 'button' => '🚀 Open ' . $label];
    }

    /** The app's logo as a 1200×630 share card — the image when none is uploaded. */
    function waizShareLogoCard(string $slug): string
    {
        if ($slug === 'promoters') {
            $card = '/promoters/assets/img/share/promoters.jpg';
            return is_file(dirname(__DIR__) . $card) ? $card : waizShareJpeg('/promoters/promoters_logo.png', true);
        }
        // These JPEG cards ship with the application. They keep native sharing
        // valid even on shared hosts where the GD extension is unavailable.
        $cards = ['learnify' => 'learnify.jpg', 'hearnify' => 'hearnify.jpg', 'paldearn' => 'paldearn.jpg',
                  'tracearn' => 'tracearn.jpg', 'company' => 'prism.jpg'];
        $path = '/app/assets/img/share/' . ($cards[$slug] ?? 'prism.jpg');
        if (is_file(dirname(__DIR__) . $path)) return $path;
        $logos = ['learnify' => 'learnify.png', 'hearnify' => 'hearnify.png', 'paldearn' => 'paldearn.png', 'tracearn' => 'tracearn.png', 'company' => 'prism.png'];
        return waizShareJpeg('/app/assets/img/apps/' . ($logos[$slug] ?? 'prism.png'), true);
    }

    /**
     * The one message every surface uses: the member's share, the dashboard's
     * preview and its test send all come from here.
     */
    function waizShareMessage(string $slug, string $target): array
    {
        $apps = waizSharePreviewApps();
        $meta = $apps[$slug] ?? ['label' => ucfirst($slug), 'bot' => ''];
        $label = (string) $meta['label'];
        $p = waizSharePreviewFor($slug);
        $own = static fn(string $key): string => $p['enabled'] ? trim((string) $p[$key]) : '';
        $defaults = waizShareDefaults($label);
        $title = $own('title') ?: $defaults['title'];
        $body = $own('description') ?: $defaults['body'];
        $button = mb_substr($own('button_text') ?: $defaults['button'], 0, 64);
        $body = mb_substr($body, 0, max(0, 1020 - mb_strlen($title)));
        $caption = '<b>' . htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</b>'
                 . ($body !== '' ? "\n\n" . waizShareFormat($body) : '');

        // Bot API photo results need a raster JPEG; without an upload the app logo becomes a card.
        $upload = $own('image');
        $image = $upload !== '' ? waizShareJpeg($upload) : waizShareLogoCard($slug);
        // InlineQueryResultPhoto accepts JPEG only. Old settings may contain a
        // PNG saved on a server without GD; use the app's shipped JPEG instead
        // of handing Telegram a request it will certainly reject.
        $imageFallback = false;
        if (!preg_match('/\.jpe?g$/i', $image)) {
            $image = waizShareLogoCard($slug);
            $imageFallback = true;
        }
        $file = dirname(__DIR__) . '/' . ltrim($image, '/');
        $origin = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/');

        $keyboard = [[['text' => $button, 'url' => $target]]];
        if ($p['enabled'] && $p['copy_button']) $keyboard[] = [['text' => 'Copy invite link', 'copy_text' => ['text' => $target]]];
        $plain = $own('share_text');
        return [
            'slug' => $slug, 'label' => $label, 'bot' => (string) $meta['bot'], 'enabled' => $p['enabled'],
            'title' => $title, 'body' => $body, 'caption' => $caption,
            'caption_above' => $p['enabled'] ? $p['caption_above'] : true,
            'button_text' => $button, 'keyboard' => $keyboard, 'target' => $target,
            'image' => $image, 'image_file' => is_file($file) ? $file : '',
            // Telegram caches a photo by its URL: the file's change time makes a replaced card a new URL.
            'photo_url' => $origin . '/' . ltrim($image, '/') . (is_file($file) ? '?v=' . filemtime($file) : ''),
            'jpeg' => (bool) preg_match('/\.jpe?g$/i', $image),
            'image_fallback' => $imageFallback,
            'share_text' => $plain !== '' ? $plain : waizSharePlain($title . "\n\n" . $body),
        ];
    }

    /** One Bot API call through the app's own bot, keeping Telegram's reason when it refuses. */
    function waizShareTelegramCall(string $slug, string $method, array $payload): array
    {
        $token = function_exists('waizBotToken') ? waizBotToken($slug) : '';
        if ($token === '') return ['ok' => false, 'result' => null, 'description' => 'no bot token is configured for this app'];
        if (!function_exists('curl_init')) return ['ok' => false, 'result' => null, 'description' => 'curl is unavailable on this server'];
        $upload = false;
        foreach ($payload as $value) if ($value instanceof CURLFile) { $upload = true; break; }
        if ($upload) {
            $body = [];
            foreach ($payload as $key => $value) {
                $body[$key] = $value instanceof CURLFile ? $value
                    : (is_bool($value) ? ($value ? 'true' : 'false')
                    : (is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $value));
            }
            $headers = [];
        } else {
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers = ['Content-Type: application/json'];
        }
        // WAIZ_TELEGRAM_API_BASE exists only for the local test double.
        $base = defined('WAIZ_TELEGRAM_API_BASE') ? rtrim((string) WAIZ_TELEGRAM_API_BASE, '/') : 'https://api.telegram.org';
        $ch = curl_init($base . '/bot' . $token . '/' . $method);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => $upload ? 60 : 15,
        ]);
        $raw = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) return ['ok' => false, 'result' => null, 'description' => 'Telegram could not be reached (' . $error . ')'];
        $json = json_decode((string) $raw, true);
        return ['ok' => !empty($json['ok']), 'result' => $json['result'] ?? null, 'description' => (string) ($json['description'] ?? 'unexpected answer')];
    }

    /** savePreparedInlineMessage recipients for an app: people only unless the operator allows groups and channels. Bots never. */
    function waizShareAudienceFlags(string $slug): array
    {
        $everyone = waizSharePreviewFor($slug)['audience'] === 'everyone';
        return ['allow_user_chats' => true, 'allow_bot_chats' => false, 'allow_group_chats' => $everyone, 'allow_channel_chats' => $everyone];
    }

    /**
     * Build and store the image message consumed by Telegram.WebApp.shareMessage().
     *
     * $via is the bot that OPENED the Mini App the member is sharing from.
     * Telegram only lets a Mini App share a message its own bot prepared, and
     * Learnify can be opened through @learnifyapp_bot or the original company
     * bot. The card itself (text, image, referral button) is always $slug's.
     */
    function waizPrepareTelegramShare(string $slug, int $telegramId, string $ref = '', string $start = '', string $via = ''): array
    {
        if ($telegramId <= 0) throw new DomainException('A verified Telegram user is required.');
        if (!isset(waizSharePreviewApps()[$slug])) throw new DomainException('Unknown application.');
        $via = $via !== '' && isset(waizSharePreviewApps()[$via]) ? $via : $slug;
        $target = waizShareBotUrl($slug, $ref, $start);
        $m = waizShareMessage($slug, $target);
        $id = substr(hash('sha256', $slug . '|' . $telegramId . '|' . $ref . '|' . $start . '|' . microtime(true)), 0, 32);
        $saved = waizShareTelegramCall($via, 'savePreparedInlineMessage', [
            'user_id' => $telegramId,
            'result' => [
                'type' => 'photo', 'id' => 'share_' . $id, 'photo_url' => $m['photo_url'], 'thumbnail_url' => $m['photo_url'],
                'caption' => $m['caption'], 'parse_mode' => 'HTML', 'show_caption_above_media' => $m['caption_above'],
                'reply_markup' => ['inline_keyboard' => $m['keyboard']],
            ],
        ] + waizShareAudienceFlags($slug));
        if (!$saved['ok'] || empty($saved['result']['id'])) {
            error_log('Share preview (' . $slug . '): savePreparedInlineMessage refused: ' . $saved['description']);
            throw new RuntimeException('Telegram could not prepare the share message.');
        }
        return ['prepared_message_id' => (string) $saved['result']['id'], 'expires_at' => (int) ($saved['result']['expiration_date'] ?? 0),
                'invite_url' => $target, 'share_text' => $m['share_text']];
    }

    /** Send the member's share, exactly as built, to one Telegram user (the dashboard's test). */
    function waizShareTestSend(string $slug, int $chatId): array
    {
        $apps = waizSharePreviewApps();
        if (!isset($apps[$slug])) return ['ok' => false, 'message' => 'Unknown application.'];
        if ($chatId <= 0) return ['ok' => false, 'message' => 'Enter the Telegram user ID that should receive the test.'];
        $bot = '@' . $apps[$slug]['bot'];
        if (!function_exists('waizBotToken') || waizBotToken($slug) === '') {
            return ['ok' => false, 'message' => $bot . ' has no bot token on this server, so it cannot send.'];
        }
        $m = waizShareMessage($slug, waizShareBotUrl($slug));
        $payload = [
            'chat_id' => $chatId, 'caption' => $m['caption'], 'parse_mode' => 'HTML',
            'show_caption_above_media' => $m['caption_above'], 'reply_markup' => ['inline_keyboard' => $m['keyboard']],
        ];
        // The file itself goes up, so a test works before the image reaches the live server.
        $mime = $m['image_file'] !== '' && function_exists('mime_content_type') ? (string) (@mime_content_type($m['image_file']) ?: 'image/jpeg') : 'image/jpeg';
        $payload['photo'] = $m['image_file'] !== '' ? new CURLFile($m['image_file'], $mime, basename($m['image_file'])) : $m['photo_url'];
        $sent = waizShareTelegramCall($slug, 'sendPhoto', $payload);
        if ($sent['ok']) return ['ok' => true, 'message' => 'Sent. Open ' . $bot . ' in Telegram — this is exactly what members share.'];
        $why = rtrim($sent['description'], '.');
        $hint = preg_match('/chat not found|bot was blocked|user is deactivated|can\'t initiate|have no rights/i', $why)
            ? ' That person must open ' . $bot . ' and press Start first.' : '';
        return ['ok' => false, 'message' => 'Telegram refused the test: ' . $why . '.' . $hint];
    }

    /** Can Telegram load the share image from its public address? */
    function waizShareImageCheck(string $slug): array
    {
        $m = waizShareMessage($slug, waizShareBotUrl($slug));
        $out = ['url' => $m['photo_url'], 'status' => 0, 'type' => '', 'ok' => false, 'jpeg' => $m['jpeg']];
        if (!function_exists('curl_init')) return $out + ['message' => 'This server cannot run the check (curl is off).'];
        $ch = curl_init($m['photo_url']);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true,
                                CURLOPT_MAXREDIRS => 3, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 10]);
        curl_exec($ch);
        $out['status'] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $out['type'] = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        curl_close($ch);
        $out['ok'] = $out['status'] === 200 && str_starts_with($out['type'], 'image/jpeg');
        $out['message'] = $out['ok'] ? 'Telegram can load this image.'
            : ($out['status'] === 200 && str_starts_with($out['type'], 'image/')
                ? 'The image loads, but it is ' . $out['type'] . ' — Telegram needs a JPEG. Save the design again on a server with the GD extension to convert it.'
                : ($out['status'] === 0 ? 'The address could not be reached.'
                    : 'Telegram cannot load the image (HTTP ' . $out['status'] . '). Upload ' . ltrim($m['image'], '/') . ' to the live server.'));
        return $out;
    }
}

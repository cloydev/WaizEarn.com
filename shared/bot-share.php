<?php
/**
 * Bot Share buttons — Telegram's own "Share Message" dialog, people only.
 *
 * Every Share button our bots put under a subscriber's message (/start and
 * command replies, subscriber broadcasts, PaldEarn broadcasts) is a `web_app`
 * button that opens share-launch.php. That page proves who tapped it (signed
 * Telegram launch data), prepares the card for THAT member with their own
 * invite link (savePreparedInlineMessage) and hands it to
 * Telegram.WebApp.shareMessage(): the member sees the card and "Share With…",
 * exactly like the in-app invite share.
 *
 * It replaced switch_inline_query_chosen_chat buttons, which typed
 * "@hearnify_bot waiz_share_command_start" into the chat box and made the
 * member pick a result by hand. Those old messages keep working through the
 * inline-query handler in learnify/bot_functions.php.
 *
 * Two kinds of share:
 *   invite  the app's invite card (Announcements › Share previews)
 *   cmd     this /start or command reply   (ref = command name)
 *   bc      this subscriber broadcast      (ref = broadcast id)
 *   pald    this PaldEarn broadcast        (ref = broadcast id)
 *
 * Who may receive it follows the app's Share preview "Recipients" setting —
 * people only unless the operator allows groups and channels. Bots never.
 */
if (!function_exists('waizBotShareLaunchUrl')) {

    function waizBotShareKinds(): array
    {
        // pinv: a Promoters member's own invite card (/myinvite), sent to a group, channel or chat (2026-11-25).
        return ['invite', 'cmd', 'bc', 'pald', 'pinv'];
    }

    /** The web_app address a Share button opens. */
    function waizBotShareLaunchUrl(string $bot, string $kind = 'invite', string $ref = ''): string
    {
        $origin = rtrim(defined('WAIZ_PUBLIC_ORIGIN') ? (string) WAIZ_PUBLIC_ORIGIN : 'https://waizearn.com', '/');
        $query = ['b' => $bot !== '' ? $bot : 'learnify', 'k' => in_array($kind, waizBotShareKinds(), true) ? $kind : 'invite'];
        if ($ref !== '') $query['r'] = $ref;
        return $origin . '/share-launch.php?' . http_build_query($query);
    }

    /** One Share button. web_app buttons work in the member's private chat with the bot. */
    function waizBotShareButton(string $text, string $bot, string $kind = 'invite', string $ref = ''): array
    {
        return ['text' => mb_substr(trim($text) !== '' ? $text : '📤 Share', 0, 64), 'web_app' => ['url' => waizBotShareLaunchUrl($bot, $kind, $ref)]];
    }

    /** Is this keyboard button a share button (new or legacy)? Shared copies drop them all. */
    function waizBotShareIsButton(array $button): bool
    {
        $query = (string) ($button['switch_inline_query_chosen_chat']['query'] ?? '');
        if ($query !== '' && preg_match('/^waiz_(invite|share_|forward_|broadcast_|pald_broadcast_)/', $query)) return true;
        return str_contains((string) ($button['web_app']['url'] ?? ''), '/share-launch.php');
    }

    /**
     * Telegram Mini App launch data, verified with the bot's own token.
     * Returns the fields with `user` decoded, or null when anything is off.
     */
    function waizVerifyTelegramInitData(string $initData, string $token, int $maxAge = 86400): ?array
    {
        if ($initData === '' || $token === '') return null;
        parse_str($initData, $fields);
        $hash = (string) ($fields['hash'] ?? '');
        if ($hash === '' || !preg_match('/^[a-f0-9]{64}$/', $hash)) return null;
        unset($fields['hash']);
        ksort($fields);
        $pairs = [];
        foreach ($fields as $key => $value) {
            if (!is_string($value)) return null;
            $pairs[] = $key . '=' . $value;
        }
        $secret = hash_hmac('sha256', $token, 'WebAppData', true);
        if (!hash_equals(hash_hmac('sha256', implode("\n", $pairs), $secret), $hash)) return null;
        $age = time() - (int) ($fields['auth_date'] ?? 0);
        if ($age > $maxAge || $age < -300) return null;
        $user = json_decode((string) ($fields['user'] ?? ''), true);
        if (!is_array($user) || (int) ($user['id'] ?? 0) <= 0) return null;
        $fields['user'] = $user;
        return $fields;
    }

    /** Recipient flags for savePreparedInlineMessage, from the app's Share preview. */
    function waizBotShareFlags(string $slug): array
    {
        if (!function_exists('waizShareAudienceFlags')) require_once __DIR__ . '/share-previews.php';
        return waizShareAudienceFlags($slug);
    }

    /** The member's own referral code, as their invite link carries it. */
    function waizBotShareRef(int $telegramId, string $bot): string
    {
        if (!function_exists('waizBotUserInviteLink')) return '';
        $query = (string) parse_url(waizBotUserInviteLink($telegramId, $bot), PHP_URL_QUERY);
        parse_str($query, $params);
        $ref = (string) ($params['startapp'] ?? $params['start'] ?? '');
        return preg_match('/^[A-Za-z0-9_-]{1,64}$/', $ref) ? $ref : '';
    }

    /**
     * The card a "share this" button hands over: the source message with the
     * sharer's own invite on its Open button, and no Share buttons of its own.
     * Also serves the legacy inline-query path in bot_functions.php.
     * @return array{title:string,body:string,media:string,media_type:string,keyboard:array,invite:string}|null
     */
    function waizBotShareCard(string $bot, string $kind, string $ref, int $telegramId, string $name): ?array
    {
        // The member's invite card: its own buttons only — every one opens their invite — and no Forward button. Shared
        // through @waizearn_bot ("company") since 2026-11-26 so it reads "via @waizearn_bot"; "promoters" keeps old
        // Forward buttons that are still in members' chats working.
        if ($kind === 'pinv') {
            if (!in_array($bot, ['company', 'promoters'], true)) return null;
            require_once dirname(__DIR__) . '/promoters/bootstrap.php';
            return \Waiz\Promoters\App\InviteCard::shareCard($telegramId);
        }
        $invite = waizBotUserInviteLink($telegramId, $bot);
        $label = (string) (waizBotRegistry()[$bot]['label'] ?? ucfirst($bot));
        $name = trim($name) !== '' ? trim($name) : 'friend';
        $out = null;
        if ($kind === 'cmd') {
            require_once dirname(__DIR__) . '/dashboard/services/StartCardService.php';
            $command = strtolower($ref) ?: 'start';
            if (!preg_match('/^[a-z0-9_]{1,32}$/', $command)) return null;
            $card = $command === 'start'
                ? StartCardService::payload($bot, $name, $invite, $telegramId)
                : StartCardService::commandPayload($bot, $command, $name, $invite, $telegramId);
            if (!$card) return null;
            $out = ['title' => 'Share /' . $command, 'body' => (string) $card['text'], 'media' => (string) ($card['image'] ?? $card['media'] ?? ''),
                    'media_type' => (string) ($card['media_type'] ?? 'image'), 'keyboard' => (array) ($card['keyboard'] ?? [])];
        } elseif ($kind === 'bc') {
            require_once dirname(__DIR__) . '/telegram_user_notifications.php';
            $db = getDB();
            waizEnsureTelegramUserBroadcastSchema($db);
            $st = $db->prepare("SELECT * FROM waiz_telegram_user_broadcasts WHERE id = ? AND bot = ? AND status IN ('sending','sent','failed') LIMIT 1");
            $st->execute([(int) $ref, $bot]);
            $cast = $st->fetch(PDO::FETCH_ASSOC);
            if (!$cast) return null;
            $render = static fn(string $v): string => str_replace(['{username}', '{invite_link}'], [$name, $invite], $v);
            $items = json_decode((string) ($cast['media_json'] ?? '[]'), true) ?: [];
            $first = is_array($items[0] ?? null) ? $items[0] : [];
            $flat = [];
            foreach (array_slice(json_decode((string) ($cast['buttons_json'] ?? '[]'), true) ?: [], 0, 16) as $button) {
                $type = (string) ($button['type'] ?? 'link');
                if (in_array($type, ['share_invite', 'invite_share', 'share', 'forward'], true)) continue;
                $text = mb_substr(trim($render((string) ($button['text'] ?? ''))), 0, 64);
                if ($text === '') continue;
                if ($type === 'tutorial' && function_exists('waizTutorialLink')) {
                    $flat[] = ['text' => $text, 'url' => waizTutorialLink((string) ($button['target_app'] ?? ''))];
                } elseif ($type === 'open_app') {
                    $target = trim((string) ($button['target_app'] ?? '')) ?: $bot;
                    $flat[] = ['text' => $text, 'url' => waizBotUserInviteLink($telegramId, $target)];
                } else {
                    $url = trim((string) ($button['url'] ?? ''));
                    if (filter_var($url, FILTER_VALIDATE_URL)) $flat[] = ['text' => $text, 'url' => $url];
                }
            }
            $out = ['title' => 'Share this update',
                    'body' => '<b>' . waizBotEscape($render((string) $cast['title'])) . "</b>\n\n" . waizBotEscape($render((string) $cast['message'])),
                    'media' => (string) ($first['url'] ?? ''), 'media_type' => (string) ($first['kind'] ?? 'image'),
                    'keyboard' => array_chunk($flat, max(1, min(4, (int) ($cast['button_columns'] ?? 1))))];
        } elseif ($kind === 'pald' && $bot === 'paldearn') {
            require_once dirname(__DIR__) . '/shared/app-paths.php';
            require_once waizAppPath('paldearn') . '/functions.php';
            require_once dirname(__DIR__) . '/dashboard/services/BotManagementService.php';
            $db = peDB();
            $st = $db->prepare("SELECT * FROM pe_bot_broadcasts WHERE id = ? AND status IN ('sending','sent','failed') LIMIT 1");
            $st->execute([(int) $ref]);
            $cast = $st->fetch(PDO::FETCH_ASSOC);
            if (!$cast) return null;
            $user = $db->prepare('SELECT id FROM pe_users WHERE tg_id = ? LIMIT 1');
            $user->execute([$telegramId]);
            $out = ['title' => 'Share this update',
                    'body' => '<b>' . waizBotEscape((string) $cast['title']) . "</b>\n\n" . waizBotEscape((string) $cast['message']),
                    'media' => '', 'media_type' => 'image',
                    'keyboard' => BotManagementService::paldKeyboard($cast, $telegramId, (int) $user->fetchColumn())];
        }
        if ($out === null) return null;
        $out['keyboard'] = waizBotSharedKeyboard($out['keyboard'], $invite, $label);
        $out['invite'] = $invite;
        return $out;
    }

    /**
     * Prepare the message for Telegram.WebApp.shareMessage().
     * @return array{prepared_message_id:string,invite_url:string,share_text:string,kind:string}
     */
    function waizBotSharePrepare(string $bot, string $kind, string $ref, array $user): array
    {
        $telegramId = (int) ($user['id'] ?? 0);
        if ($telegramId <= 0) throw new DomainException('Open this from Telegram.');
        if (!in_array($kind, waizBotShareKinds(), true)) $kind = 'invite';
        $name = trim((string) ($user['username'] ?? '')) ?: trim((string) ($user['first_name'] ?? '')) ?: 'friend';
        if (!function_exists('waizPrepareTelegramShare')) require_once __DIR__ . '/share-previews.php';

        if ($kind === 'invite') {
            $prepared = waizPrepareTelegramShare($bot, $telegramId, waizBotShareRef($telegramId, $bot));
            return $prepared + ['kind' => 'invite'];
        }
        $card = waizBotShareCard($bot, $kind, $ref, $telegramId, $name);
        if (!$card && $kind === 'pinv') throw new DomainException('The invite card is only for managers the Waiz Earn team selects. Nothing was shared.');
        if (!$card) throw new DomainException('This message can no longer be shared — it was removed or switched off.');
        // The invite card's image is already on Telegram (sent by /myinvite) — but a file id belongs to the bot that got it,
        // so only the Promoters bot reuses it; @waizearn_bot hands Telegram the image's public address (JPEG, converted if
        // needed by app/telegram_inline_photo.php).
        $result = $kind === 'pinv' && $bot === 'promoters' && (string) ($card['file_id'] ?? '') !== ''
            ? ['type' => 'photo', 'photo_file_id' => (string) $card['file_id'], 'title' => $card['title'], 'caption' => $card['body'], 'parse_mode' => 'HTML',
               'reply_markup' => ['inline_keyboard' => $card['keyboard']]]
            : waizBotInlineCardResult($bot, 'share_' . $kind . '_' . $ref, $telegramId, $card['title'], $card['body'], $card['keyboard'],
                $kind === 'pinv' ? (string) ($card['image'] ?? '') : $card['media'], $card['media_type']);
        $result['id'] = substr(hash('sha256', $bot . '|' . $kind . '|' . $ref . '|' . $telegramId . '|' . microtime(true)), 0, 32);
        // The invite card goes where the member promotes: groups and channels as well as people (owner, 2026-11-25).
        $flags = $kind === 'pinv' ? ['allow_user_chats' => true, 'allow_group_chats' => true, 'allow_channel_chats' => true] : waizBotShareFlags($bot);
        $saved = waizBotApiFor($bot, 'savePreparedInlineMessage', ['user_id' => $telegramId, 'result' => $result] + $flags, 10);
        if (!is_array($saved) || empty($saved['id'])) {
            throw new RuntimeException('Telegram could not prepare the message' . (!empty($GLOBALS['waizBotLastError']) ? ' (' . $GLOBALS['waizBotLastError'] . ')' : '') . '.');
        }
        $plain = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>'], "\n", $card['body'])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        return ['prepared_message_id' => (string) $saved['id'], 'invite_url' => $card['invite'], 'share_text' => mb_substr($plain, 0, 300), 'kind' => $kind];
    }

    /**
     * The app's invite card as a private message with a Share button — what a
     * reader gets after tapping Share under a channel or group post
     * (https://t.me/<bot>?start=share). Groups cannot hold web_app buttons, so
     * the post sends people to the bot, which hands them their own card.
     */
    function waizBotSendShareCard(int $chatId, string $bot, int $telegramId): bool
    {
        if (!function_exists('waizShareMessage')) require_once __DIR__ . '/share-previews.php';
        $target = waizShareBotUrl($bot, waizBotShareRef($telegramId, $bot));
        $m = waizShareMessage($bot, $target);
        $keyboard = [[waizBotShareButton('📤 Share with friends', $bot, 'invite')], [['text' => $m['button_text'], 'url' => $target]]];
        $common = ['chat_id' => $chatId, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $keyboard]];
        $photo = $m['image_file'] !== '' && (int) @filesize($m['image_file']) <= 10 * 1024 * 1024
            ? new CURLFile($m['image_file'], 'image/jpeg', basename($m['image_file'])) : $m['photo_url'];
        $sent = waizBotApiFor($bot, 'sendPhoto', $common + ['photo' => $photo, 'caption' => $m['caption'], 'show_caption_above_media' => (bool) $m['caption_above']]);
        if ($sent !== null) return true;
        return waizBotApiFor($bot, 'sendMessage', $common + ['text' => $m['caption'], 'link_preview_options' => ['is_disabled' => true]]) !== null;
    }

    /** The deep link a group or channel post's Share button opens. */
    function waizBotShareDeepLink(string $bot): string
    {
        $username = function_exists('waizBotUsername') ? waizBotUsername($bot) : '';
        return 'https://t.me/' . ($username !== '' ? $username : 'learnifyapp_bot') . '?start=share';
    }
}

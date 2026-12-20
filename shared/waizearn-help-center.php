<?php
/** Company help replies run before app bootstraps, subscriber writes or schema migrations. */
const WAIZ_HELP_REVISION = '20261107-restored-guides-r7';

/** The Group Tools source is sufficient even when Bots has no command cards. */
function waizHelpMenu(array $app = []): array
{
    $center = waizHelpRead('center'); $menu = [];
    require_once __DIR__ . '/bot-tutorial-commands.php';
    $tutorialOnly = waizCommandsTutorialOnly();   // 2026-11-25: then only the switched-on commands are listed
    if ($center && !empty($center['enabled'])) {
        if (!$tutorialOnly) $menu['help'] = ['command' => 'help', 'description' => 'Help with WaizEarn, earning and withdrawals'];
        foreach ((array) ($center['commands'] ?? []) as $row) {
            $name = (string) ($row['command'] ?? '');
            if (empty($row['enabled']) || $name === 'ban_spam' || !preg_match('/^[a-z0-9_]{1,32}$/D', $name)) continue;
            $menu[$name] = ['command' => $name, 'description' => trim((string) ($row['description'] ?? '')) ?: '/' . $name];
        }
        if (!$tutorialOnly) foreach (['rules' => 'Community rules', 'id' => 'Your Telegram user ID'] as $name => $description) {
            if (!isset($menu[$name])) $menu[$name] = ['command' => $name, 'description' => $description];
        }
    }
    foreach ($app as $row) {
        $name = (string) ($row['command'] ?? '');
        if ($name !== '' && $name !== 'ban_spam' && !isset($menu[$name])) $menu[$name] = $row;
    }
    // /groupchats (owner, 2026-11-26): the WaizEarn Chat language topics as flag buttons (shared/bot-main-chat.php).
    if (!isset($menu['groupchats'])) $menu['groupchats'] = ['command' => 'groupchats', 'description' => 'Language chats: pick your WaizEarn Chat topic'];
    return array_slice(array_values($menu), 0, 100);
}

/** Telegram delivers these links as /start group_<command>, not /<command>. */
function waizHelpCommandLink(string $command = 'help'): string
{
    $command = strtolower(ltrim(trim($command), '/'));
    if (!preg_match('/^[a-z0-9_]{1,32}$/D', $command) || $command === 'ban_spam') $command = 'help';
    return 'https://t.me/waizearn_bot?start=group_' . $command;
}

/** Recover only this member's own recent group request when a plain Start arrives. */
function waizHelpPending(int $user, string $action = 'peek', string $command = '', int $mid = 0): ?array
{
    if ($user <= 0) return null;
    $file = waizHelpFile('pending'); $handle = @fopen($file, 'c+');
    if (!$handle) return null;
    @chmod($file, 0600);
    if (!@flock($handle, LOCK_EX)) { fclose($handle); return null; }
    try {
        $state = json_decode((string) stream_get_contents($handle), true); $state = is_array($state) ? $state : [];
        $now = time();
        foreach ($state as $key => $row) if (!is_array($row) || (int) ($row['expires'] ?? 0) <= $now) unset($state[$key]);
        $key = (string) $user; $row = $state[$key] ?? null;
        if ($action === 'remember' && $mid > 0 && preg_match('/^[a-z0-9_]{1,32}$/D', $command) && $command !== 'ban_spam'
            && $mid > (int) ($row['mid'] ?? 0)) {
            $row = ['command' => $command, 'mid' => $mid, 'expires' => $now + 600]; $state[$key] = $row;
        } elseif ($action === 'forget' && $row && $row['command'] === $command && (int) $row['mid'] === $mid) {
            unset($state[$key]); $row = null;
        }
        if (count($state) > 1024) { uasort($state, static fn($a, $b) => $b['expires'] <=> $a['expires']); $state = array_slice($state, 0, 1024, true); }
        rewind($handle); ftruncate($handle, 0); fwrite($handle, json_encode($state)); fflush($handle);
        return $row;
    } finally { flock($handle, LOCK_UN); fclose($handle); }
}

/** Shared by the early endpoint and the full handler, including personalized cards. */
function waizHelpRequest(array $message): ?array
{
    $text = trim((string) ($message['text'] ?? ''));
    if (preg_match('/^\/start(?:@waizearn_bot)?\s+group_([a-z0-9_]{1,32})\s*$/iD', $text, $parts)) {
        return ['command' => strtolower($parts[1]), 'source' => 'deep_link', 'pending' => waizHelpPending((int) ($message['from']['id'] ?? 0))];
    }
    if (preg_match('/^\/start(?:@waizearn_bot)?\s*$/iD', $text)) {
        $pending = waizHelpPending((int) ($message['from']['id'] ?? 0));
        return $pending ? ['command' => $pending['command'], 'source' => 'group_request', 'pending' => $pending]
            : ['command' => 'start', 'source' => 'command', 'pending' => null];
    }
    if (preg_match('/^\/([a-z0-9_]{1,32})(?:@waizearn_bot)?(?:\s|$)/i', $text, $parts)) {
        if (strtolower($parts[1]) === 'start') return null; // App referrals and /start share retain their handler.
        return ['command' => strtolower($parts[1]), 'source' => 'command', 'pending' => waizHelpPending((int) ($message['from']['id'] ?? 0))];
    }
    if (preg_match('/^(?:help|group commands|commands)[.!?]*$/iD', $text)) return ['command' => 'help', 'source' => 'text', 'pending' => waizHelpPending((int) ($message['from']['id'] ?? 0))];
    return null;
}

function waizHelpComplete(array $message, array $request): void
{
    $pending = $request['pending'] ?? null;
    if ($pending) waizHelpPending((int) $message['from']['id'], 'forget', $pending['command'], (int) $pending['mid']);
}

/** Files written on a development computer end in "-local", so an upload can never replace what live published
    (2026-11-07: a snapshot published on a development copy was uploaded and replaced the live /help guides). */
function waizHelpIsLocal(): bool
{
    static $local = null;
    if ($local === null) $local = PHP_OS_FAMILY === 'Windows' || preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', (string) ($_SERVER['HTTP_HOST'] ?? '')) === 1;
    return $local;
}
function waizHelpFile(string $name): string { return dirname(__DIR__) . '/protected/waizearn-help-' . $name . (waizHelpIsLocal() ? '-local' : '') . '.json'; }
/** **Bold** in a saved guide is shown bold. Runs on text that is already HTML-escaped. */
function waizHelpBold(string $html): string
{
    return (string) preg_replace('/\*\*(?=\S)([^*\n]{1,200}?)(?<=\S)\*\*/u', '<b>$1</b>', $html);
}
function waizHelpRead(string $name): array
{
    $file = waizHelpFile($name);
    $value = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
    return is_array($value) ? $value : [];
}
function waizHelpWrite(string $name, array $value): bool
{
    $file = waizHelpFile($name); $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    @chmod($tmp, 0600);
    if (!@rename($tmp, $file)) { @unlink($tmp); return false; }
    return true;
}
function waizHelpStatus(string $command, string $result, string $reason = ''): void
{
    $reason = preg_replace('~https?://\S+|[0-9]{6,}:[A-Za-z0-9_-]{20,}~', '[redacted]', $reason);
    waizHelpWrite('status', ['revision' => WAIZ_HELP_REVISION, 'at' => time(), 'command' => substr($command, 0, 32),
        'source' => (string) ($GLOBALS['waizHelpRequestSource'] ?? 'command'), 'reply_source' => (string) ($GLOBALS['waizHelpContentSource'] ?? 'full_handler'),
        'result' => $result, 'reason' => substr((string) $reason, 0, 240)]);
}
function waizHelpAcknowledge(): void
{
    if (!empty($GLOBALS['waizHelpAcknowledged']) || PHP_SAPI === 'cli') return;
    if (!function_exists('litespeed_finish_request') && !function_exists('fastcgi_finish_request')) return;
    header('Content-Type: application/json'); echo '{"ok":true}';
    $GLOBALS['waizHelpAcknowledged'] = true;
    if (function_exists('litespeed_finish_request')) litespeed_finish_request(); else fastcgi_finish_request();
}
function waizHelpApi(string $method, array $payload = []): mixed
{
    if (!in_array($method, ['getMe','getWebhookInfo','sendMessage','sendPhoto','sendVideo'], true)) return null;
    $token = defined('TELEGRAM_BOT_TOKEN') ? (string) TELEGRAM_BOT_TOKEN : '';
    $GLOBALS['waizHelpApiError'] = '';
    if ($token === '' || !function_exists('curl_init')) { $GLOBALS['waizHelpApiError'] = 'Company token or PHP curl is unavailable.'; return null; }
    // Bot pictures (owner, 2026-11-30, shared/bot-art.php): each part of a guide goes out as one picture with its words drawn in it.
    $art = !empty($payload['_art']); unset($payload['_art']);
    if ($art && $method === 'sendMessage') {
        require_once __DIR__ . '/bot-art.php';
        $sent = waizBotArtSendVia('company', (defined('WAIZ_TELEGRAM_API_BASE') ? rtrim((string) WAIZ_TELEGRAM_API_BASE, '/') : 'https://api.telegram.org') . '/bot' . $token, $token, $payload, 20);
        if ($sent !== null) {
            if ((int) ($payload['chat_id'] ?? 0) > 0) { try { require_once __DIR__ . '/bot-dm-tools.php'; waizDmLogApi('company', 'sendPhoto', $payload, $sent['result'] ?? null); } catch (Throwable $e) {} }
            return $sent['result'] ?? true;
        }
    }
    $multipart = false; foreach ($payload as $value) if ($value instanceof CURLFile) $multipart = true;
    $body = $payload;
    if ($multipart) foreach ($body as $key => $value) { if (is_array($value)) $body[$key] = json_encode($value); elseif (is_bool($value)) $body[$key] = $value ? 'true' : 'false'; }
    else $body = json_encode($payload ?: new stdClass, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    // WAIZ_TELEGRAM_API_BASE exists only for the local test double.
    $ch = curl_init((defined('WAIZ_TELEGRAM_API_BASE') ? rtrim((string) WAIZ_TELEGRAM_API_BASE, '/') : 'https://api.telegram.org') . '/bot' . $token . '/' . $method);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => $multipart ? [] : ['Content-Type: application/json'], CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => in_array($method, ['sendPhoto','sendVideo'], true) ? 15 : 8, CURLOPT_SSL_VERIFYPEER => true]);
    $raw = curl_exec($ch); $error = curl_errno($ch); curl_close($ch);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data) || empty($data['ok'])) {
        $GLOBALS['waizHelpApiError'] = $error ? 'Telegram connection failed (curl ' . $error . ').' : (string) ($data['description'] ?? 'Telegram returned an unreadable response.');
        return null;
    }
    // Bot pictures: the guide's words that follow its own picture or video stay text (shared/bot-art.php).
    if ($method === 'sendPhoto' || $method === 'sendVideo') { require_once __DIR__ . '/bot-art.php'; waizBotArtNoteSend($method, $payload); }
    // Chat cleanup (2026-11-29): a private guide @waizearn_bot sent is remembered by its id (shared/bot-dm-tools.php).
    if ((int) ($payload['chat_id'] ?? 0) > 0) { try { require_once __DIR__ . '/bot-dm-tools.php'; waizDmLogApi('company', $method, $payload, $data['result'] ?? null); } catch (Throwable $e) {} }
    return $data['result'] ?? true;
}

/** This snapshot is published from the same database/editor that the operator sees. */
function waizHelpExport(array $settings): bool
{
    if (($settings['bot'] ?? '') !== 'company' || (int) ($settings['chat_id'] ?? 0) !== -1004416172735) return false;
    $previous = waizHelpRead('center');
    if ($previous && ($previous['revision'] ?? '') !== WAIZ_HELP_REVISION && !is_file(waizHelpFile('before-r5-center'))
        && !waizHelpWrite('before-r5-center', $previous)) return false;
    $commands = array_values(array_filter((array) ($settings['commands'] ?? []), static fn($row) => !empty($row['enabled']) && ($row['command'] ?? '') !== 'ban_spam'));
    $links = [];
    foreach (waizBotRegistry() as $slug => $_) $links[$slug] = waizBotStartAppUrl('', $slug);
    // Only /tutorial (2026-11-25): the early handler runs before the database and the bot helpers load, so the switch
    // and the Tutorial buttons' links travel in the snapshot.
    require_once __DIR__ . '/bot-tutorial-commands.php';
    $tutorials = [];
    if (function_exists('waizTutorialLink')) foreach (['paldearn', 'learnify', 'hearnify', 'company'] as $app) $tutorials[$app] = waizTutorialLink($app);
    return waizHelpWrite('center', ['revision' => WAIZ_HELP_REVISION, 'published_at' => time(), 'enabled' => !empty($settings['commands_enabled']),
        'title' => (string) ($settings['title'] ?? 'WAIZEARN CHAT'), 'commands' => $commands,
        'rules' => implode("\n", waizGroupHelpRuleLines($settings)), 'links' => $links,
        'tutorial_only' => waizCommandsTutorialOnly(), 'tutorial_links' => $tutorials]);
}

/** One bounded state file; no database guard can silently reject private /help. */
function waizHelpReserve(array $message): string
{
    $file = waizHelpFile('limits'); $handle = @fopen($file, 'c+');
    if (!$handle) return 'allow';
    @chmod($file, 0600);
    if (!@flock($handle, LOCK_EX)) { fclose($handle); return 'allow'; }
    try {
        $state = json_decode((string) stream_get_contents($handle), true); $state = is_array($state) ? $state : [];
        $user = (string) $message['from']['id']; $mid = (int) $message['message_id']; $now = time();
        $row = $state[$user] ?? ['mid' => 0, 'reply' => 0, 'notice' => 0, 'seen' => 0];
        if ($mid <= (int) $row['mid']) return 'duplicate';
        $row['mid'] = $mid; $row['seen'] = $now;
        if ((int) $row['reply'] > $now - 5) {
            $decision = (int) $row['notice'] < (int) $row['reply'] ? 'cooldown' : 'quiet';
            if ($decision === 'cooldown') $row['notice'] = $now;
        } else { $decision = 'allow'; $row['reply'] = $now; }
        $state[$user] = $row;
        if (count($state) > 512) { uasort($state, static fn($a,$b) => $b['seen'] <=> $a['seen']); $state = array_slice($state, 0, 512, true); }
        rewind($handle); ftruncate($handle, 0); fwrite($handle, json_encode($state)); fflush($handle);
        return $decision;
    } finally { flock($handle, LOCK_UN); fclose($handle); }
}
function waizHelpChunks(string $text): array
{
    $chunks = []; $chunk = ''; $units = 0;
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
        $size = strlen($char) === 4 ? 2 : 1;
        if ($units + $size > 3900) { $chunks[] = $chunk; $chunk = ''; $units = 0; }
        $chunk .= $char; $units += $size;
    }
    if ($chunk !== '') $chunks[] = $chunk;
    return $chunks;
}
function waizHelpDeliver(array $message, string $text, array $keyboard, array $card = []): bool
{
    $chat = (int) $message['chat']['id']; $parts = waizHelpChunks($text);
    if (!$parts) $parts = ['For help with earning, withdrawals, conversions or referrals, open WaizEarn or contact a WAIZEARN CHAT administrator.'];
    $common = ['chat_id' => $chat, 'disable_notification' => true];
    $formatted = $parts;
    if ($card) {
        $escape = static fn(string $part): string => htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $formatted = array_map(static fn(string $part): string => waizHelpBold($escape($part)), $parts); $common['parse_mode'] = 'HTML';
        $title = (string) ($card['_rendered_title'] ?? '');
        if ($title !== '' && str_starts_with($parts[0], $title)) $formatted[0] = '<b>' . $escape($title) . '</b>' . waizHelpBold($escape(substr($parts[0], strlen($title))));
    }
    $markup = $keyboard ? ['reply_markup' => ['inline_keyboard' => $keyboard]] : [];
    $media = (string) ($card['media_path'] ?? ''); $type = (string) ($card['media_type'] ?? 'none');
    if ($media !== '' && in_array($type, ['image','video'], true) && preg_match('~^uploads/start-cards/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp|mp4)$~iD', $media)) {
        $local = dirname(__DIR__) . '/' . $media;
        if (is_file($local) && filesize($local) <= 45 * 1024 * 1024) {
            $field = $type === 'video' ? 'video' : 'photo'; $params = $common;
            $captionUnits = 0;
            foreach (preg_split('//u', $parts[0], -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) $captionUnits += strlen($char) === 4 ? 2 : 1;
            $caption = count($parts) === 1 && $captionUnits <= 1024;
            if ($caption) $params += ['caption' => $formatted[0]] + $markup;
            $mime = $type === 'video' ? 'video/mp4' : (function_exists('mime_content_type') ? (mime_content_type($local) ?: 'image/jpeg') : 'image/jpeg');
            $params[$field] = new CURLFile($local, $mime, basename($local));
            $result = waizHelpApi($type === 'video' ? 'sendVideo' : 'sendPhoto', $params);
            if ($result !== null && $caption) return true;
        }
    }
    foreach ($parts as $index => $part) {
        $result = waizHelpApi('sendMessage', $common + ['text' => $formatted[$index], 'link_preview_options' => ['is_disabled' => true], '_art' => true] + ($index === count($parts) - 1 ? $markup : []));
        if ($result === null) {
            // Invalid saved buttons, formatting or reply targets must not suppress the words.
            $result = waizHelpApi('sendMessage', ['chat_id' => $chat, 'text' => $part]);
            if ($result === null) return false;
        }
    }
    return true;
}

function waizHelpHandlePrivate(array $message, bool $edited = false): bool
{
    if (($message['chat']['type'] ?? '') !== 'private' || !empty($message['from']['is_bot']) || (int) ($message['from']['id'] ?? 0) <= 0 || (int) ($message['message_id'] ?? 0) <= 0) return false;
    if ($edited || !empty($message['forward_origin']) || !empty($message['forward_from']) || !empty($message['forward_from_chat']) || !empty($message['forward_sender_name']) || !empty($message['via_bot'])) return false;
    $request = waizHelpRequest($message);
    if (!$request) return false;
    $command = $request['command']; $deep = in_array($request['source'], ['deep_link', 'group_request'], true);
    $GLOBALS['waizHelpRequestSource'] = $request['source'];
    $center = waizHelpRead('center');
    // No snapshot from this update yet (an upload replaced it, or it was never published here): the full handler
    // answers from the Group Tools editor and publishes a fresh snapshot for the next request.
    if (($center['revision'] ?? '') !== WAIZ_HELP_REVISION) return false;
    $rows = (array) ($center['commands'] ?? []); $card = null;
    foreach ($rows as $row) if (($row['command'] ?? '') === $command) { $card = $row; break; }
    $savedCard = $card !== null;
    // Only /tutorial (2026-11-25): a command that is switched off is not answered here (the full handler decides).
    if (!empty($center['tutorial_only']) && !$savedCard) return false;
    $GLOBALS['waizHelpContentSource'] = $savedCard ? 'saved_group_reply' : 'fallback';
    if (!$deep && $card === null && !in_array($command, ['help','rules','id'], true)) return false;
    if ($command === 'ban_spam') return false;
    // Personalized cards use the same saved data through the full private renderer.
    if ($card && preg_match('/\{(?:start|invite_link)\}/', json_encode($card))) {
        waizHelpStatus($command, 'personalized'); return false;
    }
    waizHelpStatus($command, 'received');
    waizHelpAcknowledge();
    $guard = waizHelpReserve($message);
    if ($guard === 'duplicate' || $guard === 'quiet') { waizHelpStatus($command, $guard); return true; }
    if ($guard === 'cooldown') {
        $ok = waizHelpDeliver($message, 'Please wait 5 seconds, then tap the button below to open /' . $command . '.',
            [[['text' => 'Open /' . $command, 'url' => waizHelpCommandLink($command)]]]);
        waizHelpStatus($command, $ok ? 'cooldown' : 'failed', (string) ($GLOBALS['waizHelpApiError'] ?? '')); return true;
    }
    $name = trim((string) ($message['from']['first_name'] ?? '')) ?: 'there';
    $helpDescription = 'WaizEarn help center';
    foreach ($rows as $row) if (($row['command'] ?? '') === 'help') $helpDescription = (string) ($row['description'] ?? $helpDescription);
    $list = ['/help — ' . $helpDescription];
    foreach ($rows as $row) if (($row['command'] ?? '') !== 'help') $list[] = '/' . $row['command'] . ' — ' . $row['description'];
    foreach (['rules' => 'Community rules', 'id' => 'Your Telegram user ID'] as $key => $description) if (!in_array($key, array_column($rows, 'command'), true)) $list[] = '/' . $key . ' — ' . $description;
    if ($command === 'help' || ($deep && !$card && !in_array($command, ['rules','id'], true))) {
        $card = $command === 'help' && $card ? $card : ['title' => 'WAIZ EARN | HELP CENTER', 'reply_text' => ($command !== 'help' ? '/' . $command . " is unavailable or has not been published yet.\n\n" : '') . "Hi {name}! Find help with earning, withdrawals, conversions, rewards and referrals.\n\n{commands}"];
        if (!$center) $card['reply_text'] .= "\n\nThe saved guides are waiting to be published by your administrator. You can still open WaizEarn to check the current app requirements.";
    } elseif (!$card && $command === 'rules') $card = ['title' => 'WAIZEARN CHAT rules', 'reply_text' => $center['rules'] ?? 'Keep the discussion respectful. Only admins may share promotions or forwards.'];
    elseif (!$card && $command === 'id') $card = ['title' => 'Your Telegram user ID', 'reply_text' => (string) $message['from']['id']];
    if ($center && empty($center['enabled'])) { $card = ['title' => 'WaizEarn help', 'reply_text' => 'Saved help guides are currently switched off by the administrator. You can open WaizEarn or ask an admin for assistance.']; }
    // The hub link follows the hub to its own bot (2026-12-19, shared/hub-bot.php), also when the published guides saved the old one.
    require_once __DIR__ . '/hub-bot.php';
    $app = waizHubRewriteUrl((string) ($center['links']['company'] ?? waizHubLink()));
    $tokens = ['{name}' => $name, '{username}' => !empty($message['from']['username']) ? '@' . $message['from']['username'] : $name,
        '{chat}' => (string) ($center['title'] ?? 'WAIZEARN CHAT'), '{commands}' => implode("\n", $list), '{rules}' => (string) ($center['rules'] ?? ''),
        '{start}' => $app, '{invite_link}' => $app, '{share}' => 'https://t.me/waizearn_bot?start=share'];
    $body = strtr(trim((string) ($card['title'] ?? '') . "\n\n" . (string) ($card['reply_text'] ?? '')), $tokens);
    $buttons = [];
    foreach ((array) ($card['buttons'] ?? []) as $button) {
        $type = $button['type'] ?? 'link';
        $target = (string) ($button['target_app'] ?? '') ?: 'company';
        // Tutorial (2026-11-25): opens that app on its Tutorials page; before the bot helpers load, the link saved with the snapshot.
        $url = $type === 'share_invite' ? $tokens['{share}'] : ($type === 'tutorial' ? (function_exists('waizTutorialLink') ? waizTutorialLink($target) : (string) ($center['tutorial_links'][$target] ?? ''))
            : ($type === 'open_app' ? (string) ($center['links'][$target] ?? $app) : strtr((string) ($button['url'] ?? ''), $tokens)));
        $label = trim((string) ($button['text'] ?? ''));
        if ($label !== '' && strlen($label) <= 128 && filter_var($url, FILTER_VALIDATE_URL) && str_starts_with(strtolower($url), 'https://')) $buttons[] = ['text' => $label, 'url' => $url];
    }
    if (!$buttons && !$savedCard) $buttons[] = ['text' => 'Open WaizEarn', 'url' => $app];
    $keyboard = array_chunk(array_slice($buttons, 0, 16), max(1, min(4, (int) ($card['button_columns'] ?? 1))));
    $card['_rendered_title'] = strtr((string) ($card['title'] ?? ''), $tokens);
    $ok = waizHelpDeliver($message, $body, $keyboard, $card);
    if ($ok) waizHelpComplete($message, $request);
    waizHelpStatus($command, $ok ? 'delivered' : 'failed', (string) ($GLOBALS['waizHelpApiError'] ?? ''));
    return true;
}

function waizHelpEarlyDispatch(string $bot): void
{
    if ($bot !== 'company') return;
    $secret = defined('WAIZ_TG_WEBHOOK_SECRET') ? (string) WAIZ_TG_WEBHOOK_SECRET : '';
    if ($secret === '') return;
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['action'] ?? '') === 'info' && hash_equals($secret, (string) ($_GET['key'] ?? ''))) {
        header('Content-Type: application/json'); header('Cache-Control: no-store');
        $center = waizHelpRead('center');
        echo json_encode(['ok' => true, 'revision' => WAIZ_HELP_REVISION, 'bot' => waizHelpApi('getMe'), 'webhook' => waizHelpApi('getWebhookInfo'),
            'private_help' => waizHelpRead('status'), 'published_guides' => count((array) ($center['commands'] ?? [])), 'published_at' => (int) ($center['published_at'] ?? 0)]); exit;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !hash_equals($secret, (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) return;
    $update = json_decode((string) file_get_contents('php://input'), true);
    $message = is_array($update) ? ($update['message'] ?? $update['edited_message'] ?? null) : null;
    if (!is_array($message)) return;
    try { $handled = waizHelpHandlePrivate($message, isset($update['edited_message'])); }
    catch (Throwable $e) {
        waizHelpStatus('help', 'failed', get_class($e));
        $ok = waizHelpDeliver($message, 'Need help with WaizEarn, earning or withdrawals? Open @waizearn_bot and try /help again. A group administrator can check the help delivery status in the dashboard.', []);
        if ($ok) waizHelpStatus('help', 'fallback', get_class($e));
        $handled = true;
    }
    if ($handled) { if (empty($GLOBALS['waizHelpAcknowledged'])) { header('Content-Type: application/json'); echo '{"ok":true}'; } exit; }
}

/** Read-only live inspection; reports the deployed handler, never sends a message. */
function waizHelpInspect(): array
{
    $center = waizHelpRead('center'); $last = waizHelpRead('status');
    $hook = waizBotApiFor('company', 'getWebhookInfo');
    $url = waizBotWebhookUrl('company'); $remote = null; $http = 0;
    $secret = defined('WAIZ_TG_WEBHOOK_SECRET') ? (string) WAIZ_TG_WEBHOOK_SECRET : '';
    if ($secret !== '' && function_exists('curl_init')) {
        $ch = curl_init($url . (str_contains($url, '?') ? '&' : '?') . 'action=info&key=' . rawurlencode($secret));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 12, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_FOLLOWLOCATION => false]);
        $raw = curl_exec($ch); $http = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        if (is_string($raw)) $remote = json_decode($raw, true);
    }
    $revision = is_array($remote) ? (string) ($remote['revision'] ?? '') : '';
    $configured = is_array($hook) && (string) ($hook['url'] ?? '') === $url;
    $published = count((array) ($center['commands'] ?? []));
    $savedNames = array_column((array) ($center['commands'] ?? []), 'command');
    $editable = ['help' => in_array('help', $savedNames, true), 'rules' => in_array('rules', $savedNames, true)];
    $ready = $revision === WAIZ_HELP_REVISION && $configured && $published > 0 && ($last['result'] ?? '') !== 'failed';
    if ($revision !== WAIZ_HELP_REVISION) $message = 'The live webhook did not confirm the latest help update (HTTP ' . $http . '). Upload the complete update into the live website root, then click Repair group commands.';
    elseif (!$configured) $message = 'The help update is uploaded, but Telegram points to another webhook. Click Repair group commands.';
    elseif (!$published) $message = 'No saved help guides have been published. Open Group tools, save the help replies, then click Publish saved menu.';
    else $message = 'Saved help replies are live. ' . $published . ' saved guides are published from Group Tools.';
    if ($revision === WAIZ_HELP_REVISION && !$editable['help'] && empty($center['tutorial_only'])) $message .= ' No saved /help reply is present in the published guides. Check the /help editor in Group Tools before replacing any text.';
    if ($last) $message .= ' Last private /' . (string) ($last['command'] ?? 'help') . ': ' . (string) ($last['result'] ?? 'unknown')
        . (!empty($last['source']) ? ' (' . $last['source'] . ')' : '') . (!empty($last['reply_source']) ? ' using ' . $last['reply_source'] : '') . (!empty($last['reason']) ? ' — ' . $last['reason'] : '') . '.';
    return ['ready' => $ready, 'revision' => WAIZ_HELP_REVISION, 'live_revision' => $revision, 'published_guides' => $published,
        'editable_replies' => $editable, 'published_at' => (int) ($center['published_at'] ?? 0), 'pending' => (int) ($hook['pending_update_count'] ?? 0), 'private_help' => $last, 'message' => $message];
}

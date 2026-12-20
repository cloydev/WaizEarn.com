<?php
/** Commands belonging to exactly one (bot, group). Private command cards stay separate. */
require_once __DIR__ . '/bot-tutorial-commands.php';
require_once __DIR__ . '/live-media.php';   // {date} · live ranking pictures (2026-11-29)
function waizGroupCommandsSchema(?PDO $db = null): void
{
    $db = $db ?: getDB();
    static $done = [];
    $key = spl_object_id($db);
    if (isset($done[$key])) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_commands (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, command VARCHAR(32) NOT NULL,
        description VARCHAR(100) NOT NULL, reply_text TEXT NOT NULL,
        enabled TINYINT(1) NOT NULL DEFAULT 1, sort_order INT NOT NULL DEFAULT 0,
        PRIMARY KEY (bot,chat_id,command)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $columns = $db->query('SHOW COLUMNS FROM waiz_bot_group_commands')->fetchAll(PDO::FETCH_COLUMN);
    // media_json: up to five images / videos; forward_link: a channel post forwarded first (2026-11-14, shared/bot-cards.php).
    foreach (['title' => "VARCHAR(160) NOT NULL DEFAULT ''", 'media_path' => "VARCHAR(255) NOT NULL DEFAULT ''", 'media_type' => "VARCHAR(12) NOT NULL DEFAULT 'none'", 'buttons_json' => 'TEXT NULL', 'button_columns' => 'TINYINT UNSIGNED NOT NULL DEFAULT 1',
              'media_json' => 'TEXT NULL', 'forward_link' => "VARCHAR(300) NOT NULL DEFAULT ''"] as $column => $type) {
        if (in_array($column, $columns, true)) continue;
        try { $db->exec("ALTER TABLE waiz_bot_group_commands ADD `$column` $type"); }
        catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
    }
    $done[$key] = true;
}

function waizGroupCommands(int $chat, string $bot): array
{
    waizGroupCommandsSchema();
    require_once __DIR__ . '/bot-cards.php';
    $q = getDB()->prepare('SELECT command,description,reply_text,enabled,title,media_path,media_type,media_json,forward_link,buttons_json,button_columns FROM waiz_bot_group_commands WHERE bot=? AND chat_id=? ORDER BY sort_order,command');
    $q->execute([$bot, $chat]);
    return array_map(static function ($row) {
        $row['buttons'] = json_decode((string) ($row['buttons_json'] ?? '[]'), true) ?: [];
        $row['media'] = waizCardMedia($row);
        unset($row['buttons_json'], $row['media_json']);
        return $row;
    }, $q->fetchAll(PDO::FETCH_ASSOC) ?: []);
}

function waizGroupValidateCommands(array $rows): array
{
    if (count($rows) > 32) throw new DomainException('Add at most 30 group commands, plus /help and /rules.');
    $out = []; $regularCount = 0;
    foreach ($rows as $row) {
        if (!is_array($row)) throw new DomainException('Each command needs a name, description and reply.');
        $name = strtolower(ltrim(trim((string) ($row['command'] ?? '')), '/'));
        if (!preg_match('/^[a-z][a-z0-9_]{0,31}$/', $name)) throw new DomainException('Use a command name starting with a letter, up to 32 lowercase letters, numbers or underscores.');
        if (isset($out[$name])) throw new DomainException('Duplicate command: /' . $name);
        if (!in_array($name, ['help','rules'], true) && $regularCount >= 30) throw new DomainException('Add at most 30 group commands.');
        $description = trim((string) ($row['description'] ?? ''));
        $reply = trim((string) ($row['reply_text'] ?? ''));
        if ($description === '' || mb_strlen($description) > 100 || preg_match('/[\r\n]/', $description)) throw new DomainException('/' . $name . ' needs a one-line description of 1–100 characters.');
        $title = trim((string) ($row['title'] ?? ''));
        if (mb_strlen($title) > 160) throw new DomainException('A reply title is at most 160 characters.');
        require_once __DIR__ . '/bot-cards.php';
        // A channel post to forward (2026-11-14): with one, the card's own title and message are optional.
        $forward = waizCardCleanForward($row['forward_link'] ?? '');
        if (($reply === '' && $title === '' && $forward === '') || waizGroupTextLength($title . "\n\n" . $reply) > 4000) throw new DomainException('/' . $name . ' needs a title, a message or a channel post to forward — up to 4000 characters of words.');
        // Up to five images / videos; the first also fills the old single-media columns.
        $mediaList = waizCardCleanMedia($row);
        [$media, $kind] = waizCardFirstMedia($mediaList);
        $clean = waizGroupCleanButtons($row['buttons'] ?? []);
        $out[$name] = ['command' => $name, 'description' => $description, 'reply_text' => $reply, 'enabled' => ($name === 'help' || !empty($row['enabled'])) ? 1 : 0,
            'title'=>$title, 'media_path'=>$media, 'media_type'=>$kind, 'media'=>$mediaList, 'forward_link'=>$forward, 'buttons'=>$clean, 'button_columns'=>max(1,min(4,(int)($row['button_columns'] ?? 1)))];
        if (!in_array($name, ['help','rules'], true)) $regularCount++;
    }
    return array_values($out);
}

/** One image or video from the reply editor's upload, or none. Returns [path, 'image'|'video'|'none']. */
function waizGroupCleanMedia(string $media, string $kind): array
{
    $media = trim($media);
    if ($media === '') return ['', 'none'];
    // A live ranking picture (2026-11-29): nothing on disk yet — it is drawn when the reply is sent.
    if (waizLiveMediaIs($media)) return [$media, 'image'];
    if (!preg_match('~^uploads/start-cards/[A-Za-z0-9_-]+\.(jpe?g|png|webp|mp4)$~iD', $media, $ext)) throw new DomainException('Choose media uploaded through the reply editor.');
    $expected = strtolower($ext[1]) === 'mp4' ? 'video' : 'image';
    if ($kind !== $expected) throw new DomainException('The media type does not match the uploaded file.');
    if (!is_file(dirname(__DIR__) . '/' . $media)) throw new DomainException('That media file is missing. Upload it again.');
    return [$media, $kind];
}

/** Group buttons: Open app, Share invite or an https:// link, 1–64 character labels, at most 16. */
function waizGroupCleanButtons(mixed $buttons, string $owner = 'A reply'): array
{
    if (!is_array($buttons) || count($buttons) > 16) throw new DomainException($owner . ' holds at most 16 buttons.');
    $clean = [];
    foreach ($buttons as $button) {
        if (!is_array($button)) throw new DomainException('Each button needs a label and action.');
        $type = (string) ($button['type'] ?? 'link');
        $label = trim((string) ($button['text'] ?? ''));
        $url = trim((string) ($button['url'] ?? ''));
        $target = (string) ($button['target_app'] ?? '');
        if (!in_array($type, ['link','open_app','share_invite','tutorial'], true)) throw new DomainException('Choose Open app, Tutorial, Share invite or Link for group buttons.');
        if ($label === '' || mb_strlen($label) > 64) throw new DomainException('Button labels must be 1–64 characters.');
        if ($type === 'link' && (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL) || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https' || preg_match('/[\s\x00-\x1f]/', $url))) throw new DomainException('Link buttons need a valid https:// address.');
        if ($type === 'open_app' && $target !== '' && !isset(waizBotRegistry()[$target])) throw new DomainException('Choose a configured app for the button.');
        // Tutorial (2026-11-25): opens that app on its Tutorials page ("How to Earn" first) — t.me/<app bot>?startapp=tutorial.
        if ($type === 'tutorial' && !in_array($target, WAIZ_TUTORIAL_TARGETS, true)) throw new DomainException('Choose a Tutorial Page (Pald Earn, Learnify, Hearnify) or Choose App Tutorial.');
        $clean[] = ['type'=>$type,'text'=>$label,'url'=>$type === 'link' ? $url : '', 'target_app'=>in_array($type, ['open_app','tutorial'], true) ? $target : ''];
    }
    return $clean;
}

/** Called in the settings transaction, after all inputs were validated. */
function waizGroupWriteCommands(PDO $db, int $chat, string $bot, array $rows): void
{
    $db->prepare('DELETE FROM waiz_bot_group_commands WHERE bot=? AND chat_id=?')->execute([$bot, $chat]);
    // The columns exist already: waizGroupSettings() ran waizGroupCommandsSchema() before this transaction began
    // (an ALTER in here would commit it early).
    require_once __DIR__ . '/bot-cards.php';
    $q = $db->prepare('INSERT INTO waiz_bot_group_commands (bot,chat_id,command,description,reply_text,enabled,sort_order,title,media_path,media_type,media_json,forward_link,buttons_json,button_columns) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ($rows as $i => $row) $q->execute([$bot, $chat, $row['command'], $row['description'], $row['reply_text'], $row['enabled'], $i, $row['title'] ?? '', $row['media_path'] ?? '', $row['media_type'] ?? 'none',
        json_encode(waizCardMedia($row), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) ($row['forward_link'] ?? ''),
        json_encode($row['buttons'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $row['button_columns'] ?? 1]);
}

function waizGroupPublishCommands(int $chat, string $bot, bool $enabled): array
{
    $saved = $enabled ? waizGroupCommands($chat, $bot) : [];
    if ($bot === 'company' && $chat === -1004416172735) {
        require_once __DIR__ . '/waizearn-help-center.php';
        $helpQuery = getDB()->prepare('SELECT * FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=?');
        $helpQuery->execute([$chat, $bot]); $helpSettings = $helpQuery->fetch(PDO::FETCH_ASSOC);
        if (!$helpSettings) throw new DomainException('The WAIZEARN CHAT help settings were not found in this database.');
        $helpSettings['commands'] = $saved; $helpSettings['commands_enabled'] = $enabled;
        if (!waizHelpExport($helpSettings)) throw new DomainException('PHP could not publish the private help guides. Allow PHP to write to the protected folder, then publish again.');
    }
    $helpDescription = 'Show this group’s commands and rules';
    foreach ($saved as $row) if ($row['command'] === 'help') { $helpDescription = $row['description']; break; }
    // Only /tutorial (2026-11-25): after that switch the menu is exactly the switched-on commands (no /help on top).
    $tutorialOnly = waizCommandsTutorialOnly();
    $commands = $enabled && !$tutorialOnly ? [['command' => 'help', 'description' => $helpDescription]] : [];
    if ($enabled) foreach ($saved as $row) {
        if (($tutorialOnly || $row['command'] !== 'help') && !empty($row['enabled'])) $commands[] = ['command' => $row['command'], 'description' => $row['description']];
    }
    if ($enabled && !$tutorialOnly && $bot === 'company' && $chat === -1004416172735) {
        foreach (['start' => 'Open group help privately', 'rules' => 'Read the group rules privately', 'id' => 'Show your Telegram user ID privately'] as $name => $description) {
            if (!in_array($name, array_column($commands, 'command'), true)) $commands[] = ['command' => $name, 'description' => $description];
        }
    }
    // /groupchats (owner, 2026-11-26): WAIZEARN CHAT's language topics as flag buttons (shared/bot-main-chat.php).
    if ($enabled && $bot === 'company' && $chat === -1004416172735 && !in_array('groupchats', array_column($commands, 'command'), true)) {
        $commands[] = ['command' => 'groupchats', 'description' => 'Language chats: pick your topic'];
    }
    $ok = waizBotApiFor($bot, 'setMyCommands', ['scope' => ['type' => 'chat', 'chat_id' => $chat], 'commands' => $commands]);
    if ($bot === 'company' && $chat === -1004416172735) {
        $adminOk = waizBotApiFor($bot, 'setMyCommands', ['scope' => ['type' => 'chat_administrators', 'chat_id' => $chat],
            'commands' => array_merge(array_values(array_filter($commands, static fn($row) => $row['command'] !== 'ban_spam')), [['command' => 'ban_spam', 'description' => 'Reply to spam to ban its sender and revoke their posts']])]);
        if ($adminOk === null || $adminOk === false) $ok = false;
        // Keep the group menu visible and expose the same saved commands privately.
        require_once __DIR__ . '/bot-private-group-commands.php';
        if (!waizDiscussionPublishPrivateMenu()) $ok = false;
    }
    $successMessage = $bot === 'company' && $chat === -1004416172735 ? 'Command menus published. WAIZEARN CHAT replies open privately in @waizearn_bot.' : 'Group command menu published.';
    return ['ok' => $ok !== null && $ok !== false, 'message' => $ok !== null && $ok !== false ? $successMessage : (trim((string) ($GLOBALS['waizBotLastError'] ?? '')) ?: 'Telegram could not publish the command menus. Retry publishing.')];
}

function waizGroupCommandName(array $message, string $bot): ?string
{
    if (!preg_match('/^\/([a-z0-9_]{1,32})(?:@([a-z0-9_]{5,32}))?(?:\s|$)/i', trim((string) ($message['text'] ?? '')), $m)) return null;
    if (!empty($m[2]) && strcasecmp($m[2], waizBotUsername($bot)) !== 0) return null;
    return strtolower($m[1]);
}

function waizGroupCommandGuardSchema(?PDO $db = null): void
{
    $db = $db ?: getDB();
    static $done = [];
    $key = spl_object_id($db);
    if (isset($done[$key])) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_command_limits (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, user_id BIGINT NOT NULL,
        last_reply_at BIGINT NOT NULL DEFAULT 0, last_message_at BIGINT NOT NULL DEFAULT 0,
        updated_at BIGINT NOT NULL DEFAULT 0,
        PRIMARY KEY (bot,chat_id,user_id), KEY idx_updated (updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $columns = $db->query('SHOW COLUMNS FROM waiz_bot_group_command_limits')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('last_notice_at', $columns, true)) {
        try { $db->exec('ALTER TABLE waiz_bot_group_command_limits ADD last_notice_at BIGINT NOT NULL DEFAULT 0'); }
        catch (PDOException $e) { if ((int) ($e->errorInfo[1] ?? 0) !== 1060) throw $e; }
    }
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_command_events (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, message_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL, decision VARCHAR(16) NOT NULL, created_at BIGINT NOT NULL,
        PRIMARY KEY (bot,chat_id,message_id), KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done[$key] = true;
}

/** Reserve once, before moderation/reply delivery. All commands share one user cooldown. */
function waizGroupCommandGuard(array $message, string $bot, array $settings, bool $privateContext = false): string
{
    $privateDiscussion = $privateContext && $bot === 'company' && ($message['chat']['type'] ?? '') === 'private' && (int) ($settings['chat_id'] ?? 0) === -1004416172735;
    if (empty($settings['commands_enabled']) || (!$privateDiscussion && !in_array($message['chat']['type'] ?? '', ['group','supergroup'], true))
        || waizGroupCommandName($message, $bot) === null || !empty($message['sender_chat']) || !empty($message['from']['is_bot'])) return 'none';
    $chat = (int) ($message['chat']['id'] ?? 0);
    $mid = (int) ($message['message_id'] ?? 0);
    $user = (int) ($message['from']['id'] ?? 0);
    if (!$chat || !$mid || $user <= 0) return 'ignore';
    $db = getDB();
    waizGroupCommandGuardSchema($db);
    $now = time();
    $sentAt = (int) ($message['date'] ?? $now);
    $db->beginTransaction();
    try {
        $db->prepare('INSERT IGNORE INTO waiz_bot_group_command_limits (bot,chat_id,user_id) VALUES (?,?,?)')->execute([$bot,$chat,$user]);
        $q = $db->prepare('SELECT * FROM waiz_bot_group_command_limits WHERE bot=? AND chat_id=? AND user_id=? FOR UPDATE');
        $q->execute([$bot,$chat,$user]);
        $limit = $q->fetch(PDO::FETCH_ASSOC);
        $q = $db->prepare('SELECT 1 FROM waiz_bot_group_command_events WHERE bot=? AND chat_id=? AND message_id=?');
        $q->execute([$bot,$chat,$mid]);
        if ($q->fetchColumn()) { $db->commit(); return 'duplicate'; }
        $lastReply = (int) $limit['last_reply_at'];
        $lastMessage = (int) $limit['last_message_at'];
        $lastNotice = (int) ($limit['last_notice_at'] ?? 0);
        // Delayed/out-of-order updates are silently ignored, never punished as a new burst.
        if ($sentAt < $now - 300 || $sentAt > $now + 5 || $sentAt < $lastMessage) $decision = 'stale';
        elseif ($lastReply > $now - 5) {
            $decision = $lastNotice < $lastReply ? 'cooldown' : 'blocked';
            if ($decision === 'cooldown') $lastNotice = $now;
        }
        else { $decision = 'allow'; $lastReply = $now; $lastMessage = $sentAt; }
        $db->prepare('INSERT INTO waiz_bot_group_command_events (bot,chat_id,message_id,user_id,decision,created_at) VALUES (?,?,?,?,?,?)')
            ->execute([$bot,$chat,$mid,$user,$decision,$now]);
        $db->prepare('UPDATE waiz_bot_group_command_limits SET last_reply_at=?,last_message_at=?,last_notice_at=?,updated_at=? WHERE bot=? AND chat_id=? AND user_id=?')
            ->execute([$lastReply,$lastMessage,$lastNotice,$now,$bot,$chat,$user]);
        $db->commit();
        return $decision;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

/** One notice per cooldown window, using the same row reserved by the guard. */
function waizGroupCommandCooldownReply(array $message, string $bot): void
{
    $q = getDB()->prepare('SELECT last_reply_at FROM waiz_bot_group_command_limits WHERE bot=? AND chat_id=? AND user_id=?');
    $q->execute([$bot, (int) $message['chat']['id'], (int) $message['from']['id']]);
    $seconds = max(1, min(5, (int) $q->fetchColumn() + 5 - time()));
    $payload = ['chat_id' => (int) $message['chat']['id'], 'text' => "Please wait {$seconds} second" . ($seconds === 1 ? '' : 's') . ' before using another command.',
        'reply_parameters' => ['message_id' => (int) $message['message_id'], 'allow_sending_without_reply' => true], 'disable_notification' => true];
    if (!empty($message['message_thread_id'])) $payload['message_thread_id'] = (int) $message['message_thread_id'];
    waizBotApiFor($bot, 'sendMessage', $payload);
}

function waizGroupCommandPrune(): void
{
    waizGroupCommandGuardSchema();
    $db = getDB();
    $db->prepare('DELETE FROM waiz_bot_group_command_events WHERE created_at < ? LIMIT 1000')->execute([time() - 7 * 86400]);
    $db->prepare('DELETE FROM waiz_bot_group_command_limits WHERE updated_at < ? LIMIT 500')->execute([time() - 30 * 86400]);
}

function waizGroupHelpCommandLines(array $settings): string
{
    $helpDescription = 'Show commands and rules';
    foreach ((array) ($settings['commands'] ?? []) as $row) {
        if (($row['command'] ?? '') === 'help' && trim((string) ($row['description'] ?? '')) !== '') {
            $helpDescription = trim((string) $row['description']);
            break;
        }
    }
    $lines = ['/help — ' . $helpDescription];
    if (($settings['bot'] ?? '') === 'company' && (int) ($settings['chat_id'] ?? 0) === -1004416172735) {
        foreach (['start' => 'Show group help', 'rules' => 'Read the group rules', 'id' => 'Show a Telegram user ID'] as $name => $description) {
            if (!in_array($name, array_column(array_filter((array) ($settings['commands'] ?? []), static fn($row) => !empty($row['enabled'])), 'command'), true)) $lines[] = '/' . $name . ' — ' . $description;
        }
    }
    foreach ((array) ($settings['commands'] ?? []) as $row) {
        if (($row['command'] ?? '') === 'help' || empty($row['enabled'])) continue;
        $lines[] = '/' . $row['command'] . ' — ' . $row['description'];
    }
    return implode("\n", $lines);
}

function waizGroupHelpRuleLines(array $settings): array
{
    $rules = ['Use one command every 5 seconds. Repeated command spam is removed.'];
    if (($settings['bot'] ?? '') === 'company' && (int) ($settings['chat_id'] ?? 0) === -1004416172735) $rules[0] = 'Send /help privately to @waizearn_bot for Group commands. Group command messages show one replaceable reminder.';
    if (!empty($settings['bot_only'])) $rules[] = 'Only administrators and the bot may post.';
    if (!empty($settings['auto_delete_forwards']) || !empty($settings['ban_forwarders']) || !empty($settings['suspend_forward_spam'])) {
        $rules[] = 'Posts forwarded from outside Waiz Earn are removed with a warning. Sharing from our official channels and groups is always welcome.';
    }
    if (!empty($settings['auto_delete_links']) && !empty($settings['admin_only_links'])) $rules[] = 'Only administrators and the company bot may post links or promotional handles.';
    elseif (!empty($settings['auto_delete_links'])) $rules[] = 'Member links are removed unless the sender and every link are approved.';
    if (!empty($settings['auto_delete_buttons'])) $rules[] = 'Posts with buttons from outside Waiz Earn are removed with a warning; our own invite cards are welcome.';
    if (!empty($settings['auto_delete_words'])) $rules[] = 'Inappropriate words are removed.';
    if (!empty($settings['moderation_enabled'])) $rules[] = '3 violations in 24 hours: warning. 6 violations: 12-hour mute.';
    if (!empty($settings['anti_flood'])) $rules[] = '8 messages in 10 seconds: 12-hour mute.';
    return $rules;
}

function waizGroupCommandText(array $message, string $bot, array $settings): ?string
{
    $privateDiscussion = $bot === 'company' && ($message['chat']['type'] ?? '') === 'private' && (int) ($settings['chat_id'] ?? 0) === -1004416172735;
    if (empty($settings['commands_enabled']) || (!$privateDiscussion && !in_array($message['chat']['type'] ?? '', ['group', 'supergroup'], true))) return null;
    $name = waizGroupCommandName($message, $bot);
    if ($name === null) return null;
    $rows = array_values(array_filter((array) ($settings['commands'] ?? []), static fn($r) => !empty($r['enabled'])));
    if ($name === 'help' && !waizCommandsTutorialOnly()) {
        $rules = waizGroupHelpRuleLines($settings);
        return "Group commands\n" . waizGroupHelpCommandLines($settings) . "\n\nGroup rules\n" . implode("\n", $rules);
    }
    foreach ($rows as $row) {
        if ($row['command'] !== $name) continue;
        return strtr($row['reply_text'], waizGroupCommandTokens($message, $bot, $settings));
    }
    return null;
}

/** Telegram limits count UTF-16 code units, including emoji. */
function waizGroupTextLength(string $text): int
{
    return (int) (strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')) / 2);
}

function waizGroupCommandTokens(array $message, string $bot, array $settings): array
{
    $from = (array) ($message['from'] ?? []);
    $invite = waizBotUserInviteLink((int) ($from['id'] ?? 0), $bot);
    return ['{name}' => (string) ($from['first_name'] ?? 'friend'),
        '{username}' => !empty($from['username']) ? '@' . $from['username'] : (string) ($from['first_name'] ?? 'friend'),
        '{chat}' => (string) ($message['chat']['title'] ?? $settings['title'] ?? 'the group'),
        '{invite_link}' => $invite, '{start}' => $invite,
        '{share}' => 'https://t.me/' . waizBotUsername($bot) . '?start=share',
        '{date}' => waizTokenDate()];   // "Aug 17, 2026" — the day the reply is sent (2026-11-29)
}

/** Group keyboards use ordinary URLs; web_app buttons only work in private chats. */
function waizGroupCommandKeyboard(array $row, string $bot, array $tokens): array
{
    $flat = [];
    foreach ((array) ($row['buttons'] ?? []) as $button) {
        $type = $button['type'] ?? 'link';
        if ($type === 'share_invite') $url = $tokens['{share}'];
        elseif ($type === 'tutorial') $url = waizTutorialLink((string) ($button['target_app'] ?? ''));
        elseif ($type === 'open_app') {
            $target = (string) ($button['target_app'] ?? '') ?: $bot;
            // Every clicker launches their own app session; no other member's referral is embedded.
            $url = waizBotUserInviteLink(0, $target);
        } else $url = (string) ($button['url'] ?? '');
        $flat[] = ['text' => (string) $button['text'], 'url' => $url];
    }
    return array_chunk($flat, max(1, min(4, (int) ($row['button_columns'] ?? 1))));
}

/** Split before HTML escaping so neither Unicode characters nor entities are cut. */
function waizGroupCommandChunks(string $text): array
{
    $chunks = []; $chunk = ''; $length = 0;
    foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
        $units = waizGroupTextLength($char);
        if ($length + $units > 4000) { $chunks[] = $chunk; $chunk = ''; $length = 0; }
        $chunk .= $char; $length += $units;
    }
    if ($chunk !== '') $chunks[] = $chunk;
    return $chunks;
}

/** $sentIds receives the ids of every message posted (forwarded post first), e.g. for a "replace" answer to delete later. */
function waizGroupDeliverCommand(array $row, array $message, string $bot, array $settings, bool $quiet = false, ?array &$sentIds = null): bool
{
    $tokens = waizGroupCommandTokens($message, $bot, $settings);
    if (in_array($row['command'] ?? '', ['help','rules'], true)) {
        $tokens['{commands}'] = waizGroupHelpCommandLines($settings);
        $tokens['{rules}'] = implode("\n", waizGroupHelpRuleLines($settings));
    }
    $title = strtr((string) ($row['title'] ?? ''), $tokens);
    $body = strtr((string) ($row['reply_text'] ?? ''), $tokens);
    $text = $title . ($title !== '' && $body !== '' ? "\n\n" : '') . $body;
    $escape = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $chunks = waizGroupCommandChunks($text);
    require_once __DIR__ . '/bot-cards.php';
    // The channel post this card names goes first, as it is — the whole album when the post is one (2026-11-14).
    $forwarded = [];
    $link = trim((string) ($row['forward_link'] ?? ''));
    if ($link !== '') {
        $forwarded = waizChannelForward($bot, (int) $message['chat']['id'], $link,
            array_filter(['message_thread_id' => (int) ($message['message_thread_id'] ?? 0), 'disable_notification' => $quiet]));
    }
    $sentIds = $forwarded;
    if (!$chunks) return (bool) $forwarded;
    require_once __DIR__ . '/waizearn-help-center.php';   // waizHelpBold: **bold** in a saved reply is shown bold
    $html = array_map(static fn(string $s): string => waizHelpBold($escape($s)), $chunks);
    if ($title !== '' && str_starts_with($chunks[0], $title)) $html[0] = '<b>' . $escape($title) . '</b>' . waizHelpBold($escape(substr($chunks[0], strlen($title))));
    $keyboard = waizGroupCommandKeyboard($row, $bot, $tokens);
    $common = ['chat_id' => (int) $message['chat']['id'], 'parse_mode' => 'HTML'];
    if ($quiet) $common['disable_notification'] = true;
    $common['reply_parameters'] = ['message_id' => (int) ($message['message_id'] ?? 0), 'allow_sending_without_reply' => true];
    if (!empty($message['message_thread_id'])) $common['message_thread_id'] = (int) $message['message_thread_id'];
    // Words, up to five images / videos (one album) and buttons. A refused attachment still delivers the words
    // (shared/bot-cards.php); long words follow the media in their own messages.
    $sent = waizCardDeliver($bot, $common, $html, $chunks, waizGroupTextLength($text) <= 1024, waizCardMediaOnDisk(waizCardMedia($row)), $keyboard);
    $sentIds = array_merge($forwarded, $sent);
    return (bool) $sent || (bool) $forwarded;
}

function waizGroupHandleCommand(array $message, string $bot, array $settings): bool
{
    $name = waizGroupCommandName($message, $bot);
    $privateDiscussion = $bot === 'company' && ($message['chat']['type'] ?? '') === 'private' && (int) ($settings['chat_id'] ?? 0) === -1004416172735;
    if ($name === null || empty($settings['commands_enabled']) || (!$privateDiscussion && !in_array($message['chat']['type'] ?? '', ['group','supergroup'], true))) return false;
    if (!$privateDiscussion && $bot === 'company' && (int) ($message['chat']['id'] ?? 0) === -1004416172735) {
        require_once __DIR__ . '/bot-private-group-commands.php';
        return waizDiscussionCommandReminder($message, $settings);
    }
    if ($name === 'help') {
        foreach ($settings['commands'] ?? [] as $row) {
            if (($row['command'] ?? '') === 'help' && !empty($row['enabled'])) return waizGroupDeliverCommand($row, $message, $bot, $settings);
        }
    }
    if ($name !== 'help') {
        foreach ($settings['commands'] ?? [] as $row) if ($row['command'] === $name && !empty($row['enabled'])) return waizGroupDeliverCommand($row, $message, $bot, $settings);
    }
    $text = waizGroupCommandText($message, $bot, $settings);
    if ($text === null && !waizCommandsTutorialOnly() && $bot === 'company' && ($privateDiscussion || (int) $message['chat']['id'] === -1004416172735)) {
        if ($name === 'start') $text = "Welcome to WAIZEARN CHAT!\n\n" . waizGroupHelpCommandLines($settings) . "\n\nUse one command every 5 seconds.";
        elseif ($name === 'rules') $text = "WAIZEARN CHAT rules\n\n" . implode("\n", waizGroupHelpRuleLines($settings));
        elseif ($name === 'id') {
            $target = !$privateDiscussion && !empty($message['reply_to_message']['from']['id']) && empty($message['reply_to_message']['sender_chat'])
                ? $message['reply_to_message']['from'] : (array) ($message['from'] ?? []);
            $text = (string) ($target['first_name'] ?? 'Member') . "\nTelegram user ID: " . (int) ($target['id'] ?? 0);
        } else $text = $privateDiscussion ? 'This group command is unavailable or disabled. Send /help to see the current Group commands.' : 'Send /help to @waizearn_bot in a private message to see Group commands.';
    }
    if ($text === null) return false;
    $payload = ['chat_id' => (int) $message['chat']['id'], 'link_preview_options' => ['is_disabled' => true]];
    $payload['reply_parameters'] = ['message_id' => (int) $message['message_id'], 'allow_sending_without_reply' => true];
    if (!empty($message['message_thread_id'])) $payload['message_thread_id'] = (int) $message['message_thread_id'];
    foreach (waizGroupCommandChunks($text) as $body) {
        $sent = waizBotApiFor($bot, 'sendMessage', $payload + ['text' => $body]);
        if ($sent === null || $sent === false) return false;
    }
    return true;
}

/** Apply the requested discussion defaults once, including on a live bot promotion. */
function waizGroupProvisionDiscussion(int $chat, string $bot): void
{
    if ($bot !== 'company' || $chat !== -1004416172735) return;
    require_once __DIR__ . '/bot-moderation.php';
    waizGroupCommandsSchema();
    $db = getDB();
    $existing = $db->prepare('SELECT protected_connection,moderation_profile_version FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=?');
    $existing->execute([$chat, $bot]);
    $current = $existing->fetch(PDO::FETCH_ASSOC);
    if (!$current || (int) ($current['moderation_profile_version'] ?? 0) >= 6) return;
    /* Version 6 (2026-11-06): forwards never ban. A chat already on version 5
       keeps every other choice; only the forward ban is retired — through the
       one step that first remembers who it banned, so they are restored. */
    if ((int) ($current['moderation_profile_version'] ?? 0) === 5) {
        waizModerationRetireForwardBans();
        $db->prepare('UPDATE waiz_bot_broadcast_chats SET ban_forwarders=0,suspend_forward_spam=0,auto_delete_forwards=1,moderation_profile_version=6 WHERE chat_id=? AND bot=?')->execute([$chat, $bot]);
        return;
    }
    $db->beginTransaction();
    try {
        if (empty($current['protected_connection'])) {
            $q = $db->prepare('UPDATE waiz_bot_broadcast_chats SET protected_connection=1,welcome_enabled=1,welcome_replace=1,auto_delete_links=1,admin_only_links=1,auto_delete_buttons=1,auto_delete_forwards=1,ban_forwarders=0,suspend_forward_spam=0,link_allowed_users=\'\',link_allowed_domains=COALESCE(link_allowed_domains,?),moderation_enabled=1,auto_delete_words=1,anti_flood=1,commands_enabled=1,bot_only=0,auto_delete_join=1,auto_delete_left=1,auto_clean_members=0,blocked_words=COALESCE(blocked_words,?),moderation_profile_version=6 WHERE chat_id=? AND bot=?');
            $q->execute([waizModerationDefaultAllowedLinkTargets(), waizModerationDefaultWords(), $chat, $bot]);
        } else {
            // One-time repair of group replies, alongside the requested guard
            // rules. Later dashboard choices are preserved by this version.
            $q = $db->prepare('UPDATE waiz_bot_broadcast_chats SET auto_delete_links=1,admin_only_links=1,auto_delete_buttons=1,auto_delete_forwards=1,ban_forwarders=0,suspend_forward_spam=0,link_allowed_users=\'\',link_allowed_domains=COALESCE(link_allowed_domains,?),commands_enabled=1,bot_only=0,moderation_profile_version=6 WHERE chat_id=? AND bot=?');
            $q->execute([waizModerationDefaultAllowedLinkTargets(), $chat, $bot]);
        }
        $changed = $q->rowCount() > 0;
        if ($changed) $db->prepare('INSERT IGNORE INTO waiz_bot_group_commands (bot,chat_id,command,description,reply_text,enabled,sort_order) VALUES (?,?,?,?,?,1,0)')
            ->execute([$bot, $chat, 'invite', 'How to invite friends', 'Open @waizearn_bot, launch the app, then use its Invite page to copy your personal referral link. Share it privately with friends; promotional links are removed from this discussion.']);
        $db->commit();
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    if ($changed) waizGroupPublishCommands($chat, $bot, true);
}

function waizGroupConnectionProtected(int $chat, string $bot): bool
{
    // The requested company discussion must never expose an unlink action.
    if ($bot === 'company' && in_array($chat, [-1004416172735, -4416172735], true)) return true;
    $q = getDB()->prepare('SELECT protected_connection FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=?');
    $q->execute([$chat, $bot]);
    return (bool) $q->fetchColumn();
}

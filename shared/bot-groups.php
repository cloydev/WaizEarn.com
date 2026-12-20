<?php
/**
 * Group tools — what a bot does inside a group or channel (2026-09-23).
 *
 * Three things Telegram allows that the dashboard never used:
 *
 *   Welcome     greet each new member by name, and clear the greeting again
 *               after a few minutes so the chat does not fill with them
 *   Join queue  approve (or leave) requests to join a private group, instead
 *               of the operator tapping every one by hand
 *   Invite link a fresh link with its own name, expiry and member limit, so a
 *               campaign can be measured and a leaked link can be revoked
 *
 * Settings live on the destination row (waiz_bot_broadcast_chats), so they are
 * per chat AND per bot — the same group can be run by two bots with different
 * rights. Backend of Announcements › Groups & channels.
 */
require_once __DIR__ . '/bot-moderation.php';
require_once __DIR__ . '/bot-group-commands.php';
require_once __DIR__ . '/bot-group-auto-replies.php';

if (!function_exists('waizGroupSettings')) {

    function waizGroupSweepSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        ($db ?: getDB())->exec("CREATE TABLE IF NOT EXISTS waiz_bot_message_sweeps (
            id INT(11) NOT NULL AUTO_INCREMENT,
            bot VARCHAR(32) NOT NULL,
            chat_id BIGINT NOT NULL,
            message_id BIGINT NOT NULL,
            delete_at DATETIME NOT NULL,
            reason VARCHAR(32) NOT NULL DEFAULT 'welcome',
            PRIMARY KEY (id), KEY idx_due (delete_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    function waizGroupDefaultWelcome(): string
    {
        return "Welcome {name}! 👋\n\nThanks for joining {chat}. Read the pinned post first, and keep the discussion respectful.";
    }

    /** The approval message's button before buttons were editable: open the app with the member's own link. */
    function waizGroupDefaultDmButtons(): array
    {
        return [['type' => 'open_app', 'text' => 'Open the app', 'url' => '', 'target_app' => '']];
    }

    /** Stored button JSON as a list; NULL (never saved) gives $default. */
    function waizGroupDecodeButtons(mixed $json, array $default): array
    {
        if ($json === null) return $default;
        $list = json_decode((string) $json, true);
        return is_array($list) ? array_values(array_filter($list, 'is_array')) : [];
    }

    /** A one-line title: whitespace collapsed, at most 160 characters. */
    function waizGroupCleanTitle(mixed $value): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', (string) $value));
        if (mb_strlen($title) > 160) throw new DomainException('A title is at most 160 characters.');
        return $title;
    }

    /** The longest start of $text within $units UTF-16 code units, which is how Telegram counts. */
    function waizGroupCutUnits(string $text, int $units): string
    {
        if (waizGroupTextLength($text) <= $units) return $text;
        $out = ''; $n = 0;
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            $w = waizGroupTextLength($char);
            if ($n + $w > $units) break;
            $out .= $char; $n += $w;
        }
        return $out;
    }

    /** A saved image or video that is still on disk; otherwise none, so the words still go out. */
    function waizGroupMediaOnDisk(string $path, string $kind): array
    {
        $path = trim($path);
        if ($path === '' || !in_array($kind, ['image', 'video'], true)) return ['', 'none'];
        // A live ranking picture (2026-11-29): drawn now, or the one from the last 10 minutes; none when it cannot be.
        if (waizLiveMediaIs($path)) { $drawn = waizLiveMediaPath($path); return $drawn !== null ? [$drawn, 'image'] : ['', 'none']; }
        if (!preg_match('~^uploads/start-cards/[A-Za-z0-9_-]+\.(jpe?g|png|webp|mp4)$~iD', $path) || !is_file(dirname(__DIR__) . '/' . $path)) return ['', 'none'];
        return [$path, $kind];
    }

    /**
     * One Telegram request for a welcome or an approval message: [method, payload]. With an image or video the
     * title and text are its caption (Telegram allows 1,024 units there), otherwise a text message (4,000). The
     * title is bold. This only builds the request; the caller sends it.
     */
    function waizGroupRichMessage(int $chatId, string $title, string $body, string $media, string $kind, array $keyboard, array $extra = []): array
    {
        $title = trim($title); $body = trim($body);
        $hasMedia = $media !== '' && in_array($kind, ['image', 'video'], true);
        $join = $title !== '' && $body !== '' ? "\n\n" : '';
        $room = ($hasMedia ? 1024 : 4000) - waizGroupTextLength($title . $join);
        if (waizGroupTextLength($body) > $room) $body = rtrim(waizGroupCutUnits($body, max(0, $room - 1))) . '…';
        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = ($title !== '' ? '<b>' . $esc($title) . '</b>' : '') . ($body !== '' ? $join . $esc($body) : '');
        $payload = ['chat_id' => $chatId, 'parse_mode' => 'HTML'] + $extra;
        if ($keyboard) $payload['reply_markup'] = ['inline_keyboard' => $keyboard];
        if ($hasMedia) {
            if ($html !== '') $payload['caption'] = $html;
            $url = waizBotCardMediaUrl($media);
            return $kind === 'video' ? ['sendVideo', waizBotVideoPayload($url, $payload)] : ['sendPhoto', waizBotPhotoPayload($url, $payload)];
        }
        return ['sendMessage', $payload + ['text' => $html !== '' ? $html : '👋', 'link_preview_options' => ['is_disabled' => true]]];
    }

    /** Buttons of the private approval message: Open app is the member's own link, Share invite the bot's card. */
    function waizGroupDmKeyboard(array $buttons, int $columns, string $bot, int $userId): array
    {
        $flat = [];
        foreach ($buttons as $button) {
            $type = (string) ($button['type'] ?? 'link');
            if ($type === 'share_invite') $url = 'https://t.me/' . waizBotUsername($bot) . '?start=share';
            elseif ($type === 'tutorial') $url = function_exists('waizTutorialLink') ? waizTutorialLink((string) ($button['target_app'] ?? '')) : '';
            elseif ($type === 'open_app') $url = function_exists('waizBotUserInviteLink') ? waizBotUserInviteLink($userId, (string) ($button['target_app'] ?? '') ?: $bot) : '';
            else $url = (string) ($button['url'] ?? '');
            if ($url === '' || trim((string) ($button['text'] ?? '')) === '') continue;
            $flat[] = ['text' => (string) $button['text'], 'url' => $url];
        }
        return array_chunk($flat, max(1, min(4, $columns)));
    }

    /** One destination's group tools, with the rights that gate them. */
    /* The WAIZEARN CHAT help guides (29 commands and the /help card) were replaced by a one-command list on
       2026-11-05: a snapshot published on a development copy was uploaded, and the live editor ended up holding
       only /invite. protected/waizearn-help-restore.json keeps the guides as published on 2026-11-03. They are
       written back ONCE, and only while the editor still holds that broken state (no /help card and at most one
       command), so nothing an administrator saved since is ever replaced. The old list is kept in the marker. */
    function waizGroupRestoreHelpGuides(): bool
    {
        static $checked = false;
        if ($checked) return false;
        require_once __DIR__ . '/waizearn-help-center.php';
        $source = dirname(__DIR__) . '/protected/waizearn-help-restore.json';
        if (!is_file($source) || is_file(waizHelpFile('restored'))) { $checked = true; return false; }
        $db = getDB();
        if ($db->inTransaction()) return false;   // try again outside the caller's transaction
        $checked = true;
        $rows = json_decode((string) @file_get_contents($source), true)['commands'] ?? [];
        if (!is_array($rows) || count($rows) < 2) return false;
        try {
            waizGroupCommandsSchema($db);
            $clean = waizGroupValidateCommands($rows);
            $db->beginTransaction();
            $lock = $db->prepare("SELECT commands_enabled FROM waiz_bot_broadcast_chats WHERE chat_id = -1004416172735 AND bot = 'company' FOR UPDATE");
            $lock->execute(); $enabled = $lock->fetchColumn();
            if ($enabled === false) { $db->rollBack(); return false; }
            $current = waizGroupCommands(-1004416172735, 'company');
            if (count($current) > 1 || in_array('help', array_column($current, 'command'), true)) {
                $db->rollBack();
                waizHelpWrite('restored', ['at' => time(), 'result' => 'kept the saved guides', 'guides' => count($current)]);
                return false;
            }
            waizGroupWriteCommands($db, -1004416172735, 'company', $clean);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('WAIZEARN help guide restore: ' . $e->getMessage());
            return false;
        }
        waizHelpWrite('restored', ['at' => time(), 'result' => 'restored ' . count($clean) . ' guides', 'previous' => $current]);
        // The group and private command menus list the restored guides (the private snapshot follows on its own).
        if ((int) $enabled === 1) {
            try { waizGroupPublishCommands(-1004416172735, 'company', true); }
            catch (Throwable $e) { error_log('WAIZEARN help menus after restore: ' . $e->getMessage()); }
        }
        return true;
    }

    /* 2026-11-07, operator: the /help reply also offers "Choose Earning App", which opens the WaizEarn Mini App
       (t.me/waizearn_bot?startapp) where the member picks an earning app. The restored guides already carry it;
       a /help card saved another way gets it added ONCE. Removing it in Group Tools afterwards keeps it removed. */
    function waizGroupAddHelpAppButton(): void
    {
        static $checked = false;
        if ($checked) return;
        require_once __DIR__ . '/waizearn-help-center.php';
        if (is_file(waizHelpFile('help-app-button'))) { $checked = true; return; }
        $db = getDB();
        if ($db->inTransaction()) return;   // try again outside the caller's transaction
        $checked = true;
        try {
            waizGroupCommandsSchema($db);
            $q = $db->prepare("SELECT buttons_json FROM waiz_bot_group_commands WHERE bot = 'company' AND chat_id = -1004416172735 AND command = 'help'");
            $q->execute(); $json = $q->fetchColumn();
            if ($json === false) return;   // no saved /help card yet: check again on a later request
            $buttons = json_decode((string) $json, true); $buttons = is_array($buttons) ? $buttons : [];
            foreach ($buttons as $b) if ((($b['type'] ?? '') === 'open_app' && ($b['target_app'] ?? '') === 'company') || stripos((string) ($b['text'] ?? ''), 'earning app') !== false) {
                waizHelpWrite('help-app-button', ['at' => time(), 'result' => 'already on the /help card']); return;
            }
            if (count($buttons) >= 16) { waizHelpWrite('help-app-button', ['at' => time(), 'result' => 'no room: the /help card has 16 buttons']); return; }
            $buttons[] = ['type' => 'open_app', 'text' => 'Choose Earning App', 'url' => '', 'target_app' => 'company'];
            $db->prepare("UPDATE waiz_bot_group_commands SET buttons_json = ? WHERE bot = 'company' AND chat_id = -1004416172735 AND command = 'help'")
               ->execute([json_encode($buttons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            waizHelpWrite('help-app-button', ['at' => time(), 'result' => 'added to the /help card']);
        } catch (Throwable $e) { error_log('WAIZEARN /help app button: ' . $e->getMessage()); }
    }

    function waizGroupSettings(int $chatId, string $bot): array
    {
        if ($bot === 'company' && $chatId === -1004416172735) { waizGroupRestoreHelpGuides(); waizGroupAddHelpAppButton(); }
        $q = getDB()->prepare('SELECT * FROM waiz_bot_broadcast_chats WHERE chat_id = ? AND bot = ? LIMIT 1');
        $q->execute([$chatId, $bot]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r) throw new DomainException('That destination is not registered for this bot.');
        // Enable the requested natural-message FAQs once, then preserve the switch.
        if ($bot === 'company' && $chatId === -1004416172735 && (int) ($r['faq_profile_version'] ?? 0) < 1) {
            getDB()->prepare('UPDATE waiz_bot_broadcast_chats SET faq_enabled=1,faq_profile_version=1 WHERE chat_id=? AND bot=? AND faq_profile_version=0')->execute([$chatId, $bot]);
            $q->execute([$chatId, $bot]);
            $r = $q->fetch(PDO::FETCH_ASSOC);
        }
        $commands = waizGroupCommands($chatId, $bot);
        // Automatic replies: every group and discussion (2026-11-15), not channels.
        $auto = waizGroupAutoAllowed((string) ($r['chat_type'] ?? '')) ? waizGroupAutoList($chatId, $bot, $r) : [];
        require_once __DIR__ . '/bot-cards.php';
        return array_merge($r, [
            // Up to five images / videos each (2026-11-14); the *_media_path columns keep the first for older readers.
            'welcome_media' => waizCardMedia($r, 'welcome_'),
            'approve_dm_media' => waizCardMedia($r, 'approve_dm_'),
            'chat_id' => $chatId, 'bot' => $bot,
            'title' => (string) ($r['title'] ?? ''), 'username' => (string) ($r['username'] ?? ''), 'chat_type' => (string) ($r['chat_type'] ?? 'group'),
            'welcome_enabled' => (int) $r['welcome_enabled'] === 1,
            'welcome_replace' => !empty($r['welcome_replace']),
            'welcome_text' => (string) ($r['welcome_text'] ?? '') ?: waizGroupDefaultWelcome(),
            'welcome_delete_min' => (int) $r['welcome_delete_min'],
            'welcome_title' => (string) ($r['welcome_title'] ?? ''),
            'welcome_media_path' => (string) ($r['welcome_media_path'] ?? ''),
            'welcome_media_type' => (string) ($r['welcome_media_type'] ?? '') ?: 'none',
            'welcome_buttons' => waizGroupDecodeButtons($r['welcome_buttons'] ?? null, []),
            'welcome_button_columns' => max(1, min(4, (int) ($r['welcome_button_columns'] ?? 1))),
            'approve_requests' => (int) $r['approve_requests'] === 1,
            'approve_dm' => (int) $r['approve_dm'] === 1,
            'approve_dm_text' => (string) ($r['approve_dm_text'] ?? '') ?: "You are in, {name}! Tap below to open the app.",
            'approve_dm_title' => (string) ($r['approve_dm_title'] ?? ''),
            'approve_dm_media_path' => (string) ($r['approve_dm_media_path'] ?? ''),
            'approve_dm_media_type' => (string) ($r['approve_dm_media_type'] ?? '') ?: 'none',
            'approve_dm_buttons' => waizGroupDecodeButtons($r['approve_dm_buttons'] ?? null, waizGroupDefaultDmButtons()),
            'approve_dm_button_columns' => max(1, min(4, (int) ($r['approve_dm_button_columns'] ?? 1))),
            'joined_count' => (int) $r['joined_count'], 'approved_count' => (int) $r['approved_count'],
            'can_post' => (int) $r['can_post'] === 1, 'can_delete_messages' => (int) $r['can_delete_messages'] === 1,
            'auto_delete_forwards' => !empty($r['auto_delete_forwards']),
            'ban_forwarders' => !empty($r['ban_forwarders']),
            'admin_only_links' => !empty($r['admin_only_links']),
            'auto_delete_buttons' => !empty($r['auto_delete_buttons']),
            'member_count' => (int) $r['member_count'],
            'can_restrict_members' => !empty($r['can_restrict_members']),
            'moderation_enabled' => !empty($r['moderation_enabled']),
            'auto_delete_words' => !empty($r['auto_delete_words']),
            'anti_flood' => !empty($r['anti_flood']),
            'suspend_forward_spam' => !empty($r['suspend_forward_spam']),
            'link_allowed_users' => (string) ($r['link_allowed_users'] ?? ''),
            'link_allowed_domains' => (string) (($r['link_allowed_domains'] ?? null) === null ? waizModerationDefaultAllowedLinkTargets() : $r['link_allowed_domains']),
            'blocked_words' => $r['blocked_words'] ?? waizModerationDefaultWords(),
            'commands_enabled' => !empty($r['commands_enabled']),
            'faq_enabled' => !empty($r['faq_enabled']),
            'faq_replies' => $auto,
            'faq_revision' => waizGroupAutoRevision($auto, !empty($r['faq_enabled'])),
            'commands' => $commands,
            'commands_revision' => hash('sha256', json_encode($commands, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
        ]);
    }

    function waizGroupSaveSettings(int $chatId, string $bot, array $in): array
    {
        // Before any transaction: adding a column commits implicitly in MySQL.
        require_once __DIR__ . '/bot-chat-schema.php';
        waizBotChatPolicySchema(getDB());
        $current = waizGroupSettings($chatId, $bot);
        $welcome = !empty($in['welcome_enabled']);
        $text = trim((string) ($in['welcome_text'] ?? ''));
        $welcomeTitle = waizGroupCleanTitle($in['welcome_title'] ?? $current['welcome_title']);
        if ($welcome && $text === '' && $welcomeTitle === '') throw new DomainException('Write the welcome message first.');
        if (mb_strlen($text) > 1500) throw new DomainException('A welcome message is at most 1500 characters.');
        require_once __DIR__ . '/bot-cards.php';
        // Up to five images / videos (2026-11-14). One rides with the words as its caption, so Telegram's 1,024-character
        // caption limit applies; two or more go as an album and the words follow it as a message.
        $welcomeList = waizCardCleanMedia(isset($in['welcome_media']) || isset($in['welcome_media_path']) ? $in : $current, 'welcome_');
        [$welcomeMedia, $welcomeKind] = waizCardFirstMedia($welcomeList);
        if (count($welcomeList) === 1 && waizGroupTextLength($welcomeTitle . "\n\n" . $text) > 1024) throw new DomainException('With an image or video, keep the welcome title and greeting within 1,024 characters — Telegram’s caption limit.');
        $welcomeButtons = waizGroupCleanButtons($in['welcome_buttons'] ?? $current['welcome_buttons'], 'A welcome');
        $welcomeColumns = max(1, min(4, (int) ($in['welcome_button_columns'] ?? $current['welcome_button_columns'])));
        if ($welcome && !$current['can_post']) throw new DomainException('The bot cannot post in that chat yet. Check the connection first.');
        $replace = !empty($in['welcome_replace'] ?? $current['welcome_replace']);
        if ($welcome && $replace && !$current['can_delete_messages']) throw new DomainException('Keeping only the latest welcome needs the Delete messages admin right.');
        $minutes = max(0, min(120, (int) ($in['welcome_delete_min'] ?? 0)));
        if ($minutes > 0 && !$current['can_delete_messages']) throw new DomainException('To clear its own greeting the bot needs the “Delete messages” admin right.');
        $dmText = trim((string) ($in['approve_dm_text'] ?? ''));
        if (mb_strlen($dmText) > 1500) throw new DomainException('That message is at most 1500 characters.');
        $dmTitle = waizGroupCleanTitle($in['approve_dm_title'] ?? $current['approve_dm_title']);
        $dmList = waizCardCleanMedia(isset($in['approve_dm_media']) || isset($in['approve_dm_media_path']) ? $in : $current, 'approve_dm_');
        [$dmMedia, $dmKind] = waizCardFirstMedia($dmList);
        if (count($dmList) === 1 && waizGroupTextLength($dmTitle . "\n\n" . $dmText) > 1024) throw new DomainException('With an image or video, keep the private message’s title and text within 1,024 characters — Telegram’s caption limit.');
        $dmButtons = waizGroupCleanButtons($in['approve_dm_buttons'] ?? $current['approve_dm_buttons'], 'The private message');
        $dmColumns = max(1, min(4, (int) ($in['approve_dm_button_columns'] ?? $current['approve_dm_button_columns'])));
        $words = trim((string) ($in['blocked_words'] ?? $current['blocked_words']));
        if (mb_strlen($words) > 4000) throw new DomainException('The blocked-word list is at most 4000 characters.');
        if (count(preg_split('/[\r\n,]+/u', $words, -1, PREG_SPLIT_NO_EMPTY)) > 150) throw new DomainException('Add at most 150 blocked words or phrases.');
        $linkUsers = waizModerationNormalizeAllowedUsers((string) ($in['link_allowed_users'] ?? $current['link_allowed_users']));
        if ($current['admin_only_links']) $linkUsers = '';
        $linkTargets = waizModerationNormalizeAllowedLinkTargets((string) ($in['link_allowed_domains'] ?? $current['link_allowed_domains']));
        $policies = [];
        foreach (['moderation_enabled', 'auto_delete_words', 'anti_flood', 'commands_enabled', 'faq_enabled'] as $key) $policies[$key] = !empty($in[$key] ?? $current[$key]) ? 1 : 0;
        if ($policies['faq_enabled'] && !waizGroupAutoAllowed((string) $current['chat_type'])) throw new DomainException('Automatic replies belong to a group or discussion, not a channel.');
        if ($policies['faq_enabled'] && !$current['can_post']) throw new DomainException('The bot needs permission to send automatic question replies.');
        // Forwarding never restricts a member any more (2026-11-06): always off.
        $suspendForward = 0;
        if ($suspendForward && !$current['auto_delete_forwards'] && !$current['ban_forwarders']) throw new DomainException('Turn on forwarded-post cleanup before suspending repeat forward spammers.');
        if ($suspendForward && (!$current['can_delete_messages'] || !$current['can_restrict_members'] || $current['chat_type'] !== 'supergroup')) throw new DomainException('Forward-spam suspension needs a supergroup and the bot’s Delete messages and Restrict members admin rights.');
        if ((($policies['moderation_enabled'] && !$current['moderation_enabled']) || ($policies['auto_delete_words'] && !$current['auto_delete_words']) || ($policies['anti_flood'] && !$current['anti_flood'])) && !$current['can_delete_messages']) throw new DomainException('Moderation needs the Delete messages admin right. Check permissions first.');
        if ((($policies['moderation_enabled'] && !$current['moderation_enabled']) || ($policies['anti_flood'] && !$current['anti_flood'])) && (!$current['can_restrict_members'] || $current['chat_type'] !== 'supergroup')) throw new DomainException('12-hour mutes need a supergroup and the Restrict members admin right.');
        if ($policies['commands_enabled'] && !in_array($current['chat_type'], ['group', 'supergroup'], true)) throw new DomainException('Group commands belong to a group or discussion, not a channel.');
        if ($policies['commands_enabled'] && !$current['can_post']) throw new DomainException('The bot needs permission to send command replies.');
        if (isset($in['commands']) && !is_array($in['commands'])) throw new DomainException('Commands must be a list.');
        $submitted = $in['commands'] ?? $current['commands'];
        // Partial or older clients must not remove the saved editable built-ins.
        foreach ($current['commands'] as $row) {
            if (in_array($row['command'], ['help','rules'], true) && !in_array($row['command'], array_column($submitted, 'command'), true)) $submitted[] = $row;
        }
        $commands = isset($in['commands']) ? waizGroupValidateCommands($submitted) : $current['commands'];
        $auto = null;
        if (array_key_exists('faq_replies', $in)) {
            if (!waizGroupAutoAllowed((string) $current['chat_type'])) throw new DomainException('Automatic replies belong to a group or discussion, not a channel.');
            if (!is_array($in['faq_replies'])) throw new DomainException('Automatic replies must be a list.');
            $auto = waizGroupAutoValidate($in['faq_replies']);
        }
        if ($bot === 'company' && $chatId === -1004416172735) {
            foreach ($commands as $row) if ($row['command'] === 'ban_spam') throw new DomainException('/ban_spam is reserved for administrator moderation in WAIZEARN CHAT.');
        }
        $db = getDB();
        waizGroupCommandsSchema($db);
        $db->beginTransaction();
        try {
            if ($auto !== null) {
                waizGroupAutoWrite($db, $chatId, $bot, $auto, (string) ($in['faq_revision'] ?? ''));
            }
            if ($bot === 'company' && $chatId === -1004416172735 && isset($in['commands'])) {
                $lock = $db->prepare('SELECT chat_id FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? FOR UPDATE');
                $lock->execute([$chatId, $bot]);
                $latest = waizGroupCommands($chatId, $bot);
                $revision = hash('sha256', json_encode($latest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                if (!hash_equals($revision, (string) ($in['commands_revision'] ?? ''))) throw new DomainException('The saved replies changed or this panel is outdated. Close and reopen Group Tools before saving. Your saved replies were not changed.');
                if ($commands != $latest) {
                    require_once __DIR__ . '/waizearn-help-center.php';
                    $backup = ['at' => time(), 'bot' => $bot, 'chat_id' => $chatId, 'commands' => $latest];
                    if ((!is_file(waizHelpFile('before-r5')) && !waizHelpWrite('before-r5', $backup)) || !waizHelpWrite('before-edit', $backup)) {
                        throw new DomainException('PHP could not back up the saved replies. Allow PHP to write to the protected folder, then save again. Your replies were not changed.');
                    }
                }
            }
            $db->prepare('UPDATE waiz_bot_broadcast_chats SET welcome_enabled=?, welcome_replace=?, welcome_text=?, welcome_delete_min=?, approve_requests=?, approve_dm=?, approve_dm_text=?, moderation_enabled=?, auto_delete_words=?, anti_flood=?, blocked_words=?, suspend_forward_spam=?, link_allowed_users=?, link_allowed_domains=?, commands_enabled=?, faq_enabled=?, updated_at=NOW() WHERE chat_id=? AND bot=?')
               ->execute([$welcome ? 1 : 0, $replace ? 1 : 0, $text, $minutes, !empty($in['approve_requests']) ? 1 : 0, !empty($in['approve_dm']) ? 1 : 0, $dmText, $policies['moderation_enabled'], $policies['auto_delete_words'], $policies['anti_flood'], $words, $suspendForward, $linkUsers, $linkTargets, $policies['commands_enabled'], $policies['faq_enabled'], $chatId, $bot]);
            $json = static fn(array $b): string => (string) json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $db->prepare('UPDATE waiz_bot_broadcast_chats SET welcome_title=?, welcome_media_path=?, welcome_media_type=?, welcome_media_json=?, welcome_buttons=?, welcome_button_columns=?, approve_dm_title=?, approve_dm_media_path=?, approve_dm_media_type=?, approve_dm_media_json=?, approve_dm_buttons=?, approve_dm_button_columns=? WHERE chat_id=? AND bot=?')
               ->execute([$welcomeTitle, $welcomeMedia, $welcomeKind, $json($welcomeList), $json($welcomeButtons), $welcomeColumns, $dmTitle, $dmMedia, $dmKind, $json($dmList), $json($dmButtons), $dmColumns, $chatId, $bot]);
            waizGroupWriteCommands($db, $chatId, $bot, $commands);
            $db->commit();
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
        $settings = waizGroupSettings($chatId, $bot);
        if ($bot === 'company' && $chatId === -1004416172735) {
            require_once __DIR__ . '/waizearn-help-center.php';
            if (!waizHelpExport($settings)) throw new DomainException('Group tools were saved, but PHP could not update the private replies. Allow PHP to write to the protected folder, then save again.');
        }
        return ['success' => true, 'message' => 'Group tools saved.', 'settings' => $settings];
    }

    /** {name}, {chat} and {count} — the three a greeting actually needs. */
    function waizGroupRender(string $text, array $member, string $chatTitle, int $memberCount): string
    {
        $name = trim((string) ($member['first_name'] ?? '')) ?: trim((string) ($member['username'] ?? '')) ?: 'friend';
        return strtr($text, [
            '{name}' => $name,
            '{username}' => trim((string) ($member['username'] ?? '')) !== '' ? '@' . $member['username'] : $name,
            '{chat}' => $chatTitle !== '' ? $chatTitle : 'the group',
            '{count}' => $memberCount > 0 ? number_format($memberCount) : 'the newest',
            '{date}' => waizTokenDate(),   // "Aug 17, 2026" — the day it is sent (2026-11-29)
        ]);
    }

    /** One welcome for a join event; serialize replacements for this bot and chat. */
    function waizGroupWelcome(array $message, string $bot): int
    {
        $chat = is_array($message['chat'] ?? null) ? $message['chat'] : [];
        $chatId = (int) ($chat['id'] ?? 0);
        $joinId = (int) ($message['message_id'] ?? 0);
        $members = array_values(array_filter((array) ($message['new_chat_members'] ?? []), static fn($m) => is_array($m) && empty($m['is_bot'])));
        if ($chatId === 0 || $joinId <= 0 || !$members) return 0;
        try { $s = waizGroupSettings($chatId, $bot); } catch (Throwable $e) { return 0; }
        if (!$s['welcome_enabled'] || !$s['can_post']) return 0;
        if ($s['welcome_replace'] && !$s['can_delete_messages']) return 0;
        // Initialize before the transaction: CREATE TABLE can implicitly commit in MySQL.
        waizGroupSweepSchema();
        require_once __DIR__ . '/bot-chat-schema.php';
        waizBotChatPolicySchema(getDB());
        $db = getDB();
        $db->beginTransaction();
        try {
            $q = $db->prepare('SELECT * FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=? FOR UPDATE');
            $q->execute([$chatId, $bot]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row || empty($row['welcome_enabled']) || $joinId <= (int) $row['last_welcome_join_id']) { $db->commit(); return 0; }
            $previous = (int) $row['last_welcome_message_id'];
            $sentAt = (int) $row['last_welcome_sent_at'];
            $replace = !empty($row['welcome_replace']);
            if (empty($row['can_post']) || ($replace && empty($row['can_delete_messages']))) { $db->commit(); return 0; }
            $count = (int) $row['member_count'];
            $count = $count > 0 ? $count + count($members) : 0;
            $names = []; $usernames = [];
            foreach ($members as $member) {
                $name = trim((string) ($member['first_name'] ?? '')) ?: trim((string) ($member['username'] ?? '')) ?: 'friend';
                $names[] = $name;
                $usernames[] = !empty($member['username']) ? '@' . $member['username'] : $name;
            }
            $template = trim((string) ($row['welcome_text'] ?? '')) ?: waizGroupDefaultWelcome();
            $tokens = [
                '{name}' => implode(', ', $names), '{username}' => implode(', ', $usernames),
                '{chat}' => (string) ($chat['title'] ?? $row['title']),
                '{count}' => $count > 0 ? number_format($count) : 'the newest',
                '{date}' => waizTokenDate(),   // 2026-11-29
            ];
            $body = mb_substr(strtr($template, $tokens), 0, 4000);
            $title = mb_substr(strtr(trim((string) ($row['welcome_title'] ?? '')), $tokens), 0, 160);
            [$media, $kind] = waizGroupMediaOnDisk((string) ($row['welcome_media_path'] ?? ''), (string) ($row['welcome_media_type'] ?? 'none'));
            $keyboard = waizGroupCommandKeyboard(['buttons' => waizGroupDecodeButtons($row['welcome_buttons'] ?? null, []), 'button_columns' => (int) ($row['welcome_button_columns'] ?? 1)],
                $bot, ['{share}' => 'https://t.me/' . waizBotUsername($bot) . '?start=share']);
            $thread = !empty($message['message_thread_id']) ? ['message_thread_id' => (int) $message['message_thread_id']] : [];
            [$method, $payload] = waizGroupRichMessage($chatId, $title, $body, $media, $kind, $keyboard, $thread);
            // Two to five images / videos (2026-11-14): one album, then the words and buttons as a message. The album's
            // messages are remembered (last_welcome_extra) so the next welcome removes them too.
            require_once __DIR__ . '/bot-cards.php';
            $album = waizCardMediaOnDisk(waizCardMedia($row, 'welcome_'));
            if (count($album) < 2) $album = [];
            $kindNow = $album ? 'album' : ($method === 'sendMessage' ? 'text' : 'media');
            $albumExtra = [];
            $edit = false;
            if ($replace && $previous > 0) {
                $before = array_values(array_filter(array_map('intval', (array) (json_decode((string) ($row['last_welcome_extra'] ?? ''), true) ?: []))));
                if ($before) waizBotApiFor($bot, 'deleteMessages', ['chat_id' => $chatId, 'message_ids' => $before]);
                $deleted = waizBotApiFor($bot, 'deleteMessage', ['chat_id' => $chatId, 'message_id' => $previous]);
                $why = strtolower((string) ($GLOBALS['waizBotLastError'] ?? ''));
                $gone = str_contains($why, 'message to delete not found') || str_contains($why, 'message not found');
                if ($deleted === null || $deleted === false) {
                    // Telegram forbids deletion after 48 hours. Updating that same bot
                    // welcome keeps one greeting without permanently freezing welcomes.
                    // An edit cannot turn text into media or back: then the old one stays and a new one is sent.
                    $old = !$gone && $sentAt > 0 && $sentAt <= time() - 48 * 3600;
                    // An album cannot be edited into another one: the old greeting stays and a new one is sent.
                    if ($old && $kindNow !== 'album' && (string) ($row['last_welcome_kind'] ?? 'text') === $kindNow) $edit = true;
                    elseif (!$gone && !$old) { error_log('Welcome replacement delete failed: ' . $why); $db->commit(); return 0; }
                }
                if (!$edit) {
                    $db->prepare('UPDATE waiz_bot_broadcast_chats SET last_welcome_message_id=0,last_welcome_sent_at=0 WHERE chat_id=? AND bot=?')->execute([$chatId,$bot]);
                    $db->prepare('DELETE FROM waiz_bot_message_sweeps WHERE bot=? AND chat_id=? AND message_id=?')->execute([$bot,$chatId,$previous]);
                }
            }
            if ($edit) {
                $change = ['chat_id' => $chatId, 'message_id' => $previous, 'parse_mode' => 'HTML'] + (isset($payload['reply_markup']) ? ['reply_markup' => $payload['reply_markup']] : []);
                $res = $kindNow === 'text'
                    ? waizBotApiFor($bot, 'editMessageText', $change + ['text' => (string) $payload['text'], 'link_preview_options' => ['is_disabled' => true]])
                    : waizBotApiFor($bot, 'editMessageCaption', $change + ['caption' => (string) ($payload['caption'] ?? '')]);
                if (($res === null || $res === false) && str_contains(strtolower((string) ($GLOBALS['waizBotLastError'] ?? '')), 'message is not modified')) $res = ['message_id' => $previous];
            } elseif ($album) {
                $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $t = trim($title); $b = trim($body); $join = $t !== '' && $b !== '' ? "\n\n" : '';
                $plain = $t . $join . $b;
                $html = ($t !== '' ? '<b>' . $esc($t) . '</b>' : '') . ($b !== '' ? $join . $esc($b) : '');
                $ids = waizCardDeliver($bot, ['chat_id' => $chatId, 'parse_mode' => 'HTML'] + $thread, $html !== '' ? [$html] : [], $plain !== '' ? [$plain] : [],
                    waizGroupTextLength($plain) <= 1024, $album, $keyboard);
                // The last message (the words and buttons) is the welcome the rest of this code tracks; the album's
                // photos and videos ride along in last_welcome_extra.
                $res = $ids ? ['message_id' => (int) end($ids)] : null;
                $albumExtra = array_slice($ids, 0, -1);
            } else {
                $res = waizBotApiFor($bot, $method, $payload);
                // An image or video Telegram refuses still lets the greeting through, as text.
                if ((!is_array($res) || (int) ($res['message_id'] ?? 0) <= 0) && $method !== 'sendMessage') {
                    [$method, $payload] = waizGroupRichMessage($chatId, $title, $body, '', 'none', $keyboard, $thread);
                    $kindNow = 'text';
                    $res = waizBotApiFor($bot, $method, $payload);
                }
            }
            if (!is_array($res) || (int) ($res['message_id'] ?? 0) <= 0) { $db->commit(); return 0; }
            $mid = (int) $res['message_id'];
            $db->prepare('UPDATE waiz_bot_broadcast_chats SET last_welcome_message_id=?,last_welcome_sent_at=?,last_welcome_join_id=?,joined_count=joined_count+?,member_count=?,last_welcome_kind=?,last_welcome_extra=? WHERE chat_id=? AND bot=?')
                ->execute([$mid,$edit ? $sentAt : time(),$joinId,count($members),$count,$kindNow,$albumExtra ? json_encode(array_values($albumExtra)) : '',$chatId,$bot]);
            if ($edit) $db->prepare('DELETE FROM waiz_bot_message_sweeps WHERE bot=? AND chat_id=? AND message_id=?')->execute([$bot,$chatId,$mid]);
            if ((int) $row['welcome_delete_min'] > 0) foreach (array_merge($albumExtra, [$mid]) as $sweepId) waizGroupSweepLater($bot,$chatId,(int) $sweepId,(int) $row['welcome_delete_min']);
            $db->commit();
            return 1;
        } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
    }

    /** Remember a message to remove later (the chat stays clean by itself). */
    function waizGroupSweepLater(string $bot, int $chatId, int $messageId, int $minutes): void
    {
        try {
            waizGroupSweepSchema();
            getDB()->prepare('INSERT INTO waiz_bot_message_sweeps (bot, chat_id, message_id, delete_at, reason) VALUES (?,?,?, DATE_ADD(NOW(), INTERVAL ? MINUTE), ?)')
                   ->execute([$bot, $chatId, $messageId, max(1, $minutes), 'welcome']);
        } catch (Throwable $e) { error_log('group sweep queue: ' . $e->getMessage()); }
    }

    /** The cron side: remove what is due. */
    function waizGroupSweep(int $limit = 50): int
    {
        try {
            ensureBotBroadcastChatsSchema();
            waizModerationPrune();
            waizGroupCommandPrune();
            waizGroupSweepSchema();
            $db = getDB();
            $q = $db->prepare('SELECT * FROM waiz_bot_message_sweeps WHERE delete_at <= NOW() ORDER BY delete_at LIMIT ?');
            $q->bindValue(1, max(1, min(200, $limit)), PDO::PARAM_INT);
            $q->execute();
            $rows = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (!$rows) return 0;
            $del = $db->prepare('DELETE FROM waiz_bot_message_sweeps WHERE id = ?');
            $n = 0;
            foreach ($rows as $r) {
                $removed = waizBotApiFor((string) $r['bot'], 'deleteMessage', ['chat_id' => (int) $r['chat_id'], 'message_id' => (int) $r['message_id']]);
                $why = strtolower((string) ($GLOBALS['waizBotLastError'] ?? ''));
                if (($removed !== null && $removed !== false) || str_contains($why, 'message to delete not found')) {
                    $db->prepare('UPDATE waiz_bot_broadcast_chats SET last_welcome_message_id=0,last_welcome_sent_at=0 WHERE bot=? AND chat_id=? AND last_welcome_message_id=?')
                        ->execute([$r['bot'],$r['chat_id'],$r['message_id']]);
                }
                // Either it is gone or Telegram refused for good (too old, no
                // rights); retrying every minute forever would help nobody.
                $del->execute([(int) $r['id']]);
                $n++;
            }
            return $n;
        } catch (Throwable $e) {
            error_log('group sweep: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Someone asked to join a private group. With the switch on, the bot lets
     * them in immediately and (optionally) says hello privately — a request
     * queue nobody watches is the reason people give up joining.
     */
    function waizGroupJoinRequest(array $request, string $bot): bool
    {
        $chat = is_array($request['chat'] ?? null) ? $request['chat'] : [];
        $from = is_array($request['from'] ?? null) ? $request['from'] : [];
        $chatId = (int) ($chat['id'] ?? 0);
        $userId = (int) ($from['id'] ?? 0);
        if ($chatId === 0 || $userId === 0) return false;
        try { $s = waizGroupSettings($chatId, $bot); } catch (Throwable $e) { return false; }
        if (!$s['approve_requests']) return false;
        $ok = waizBotApiFor($bot, 'approveChatJoinRequest', ['chat_id' => $chatId, 'user_id' => $userId]) !== null;
        if (!$ok) return false;
        try { getDB()->prepare('UPDATE waiz_bot_broadcast_chats SET approved_count = approved_count + 1 WHERE chat_id = ? AND bot = ?')->execute([$chatId, $bot]); }
        catch (Throwable $e) {}
        if ($s['approve_dm']) {
            $chatTitle = (string) ($chat['title'] ?? $s['title']);
            $title = waizGroupRender((string) $s['approve_dm_title'], $from, $chatTitle, 0);
            $text = waizGroupRender((string) $s['approve_dm_text'], $from, $chatTitle, 0);
            if (trim($title) !== '' || trim($text) !== '') {
                $keyboard = waizGroupDmKeyboard((array) $s['approve_dm_buttons'], (int) $s['approve_dm_button_columns'], $bot, $userId);
                // Two to five images / videos (2026-11-14): one album, then the words and buttons.
                require_once __DIR__ . '/bot-cards.php';
                $album = waizCardMediaOnDisk(waizCardMedia($s, 'approve_dm_'));
                if (count($album) >= 2) {
                    $esc = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $t = trim($title); $b = trim($text); $join = $t !== '' && $b !== '' ? "\n\n" : '';
                    $plain = $t . $join . $b;
                    $html = ($t !== '' ? '<b>' . $esc($t) . '</b>' : '') . ($b !== '' ? $join . $esc($b) : '');
                    waizCardDeliver($bot, ['chat_id' => $userId, 'parse_mode' => 'HTML'], [$html], [$plain], waizGroupTextLength($plain) <= 1024, $album, $keyboard);
                    return true;
                }
                [$media, $kind] = waizGroupMediaOnDisk((string) $s['approve_dm_media_path'], (string) $s['approve_dm_media_type']);
                // A private message is only allowed if they have started the bot;
                // a refusal here must not undo the approval.
                [$method, $payload] = waizGroupRichMessage($userId, $title, $text, $media, $kind, $keyboard);
                $sent = waizBotApiFor($bot, $method, $payload);
                $why = strtolower((string) ($GLOBALS['waizBotLastError'] ?? ''));
                if (($sent === null || $sent === false) && $method !== 'sendMessage' && !preg_match('/initiate|blocked|deactivated|chat not found/', $why)) {
                    [$method, $payload] = waizGroupRichMessage($userId, $title, $text, '', 'none', $keyboard);
                    waizBotApiFor($bot, $method, $payload);
                }
            }
        }
        return true;
    }

    /**
     * A fresh invite link for one chat. Named links are how a campaign is
     * measured; a limit or an expiry is how a leaked one stops working.
     */
    function waizGroupInviteLink(int $chatId, string $bot, array $opts = []): array
    {
        $params = ['chat_id' => $chatId];
        $name = mb_substr(trim((string) ($opts['name'] ?? '')), 0, 32);
        if ($name !== '') $params['name'] = $name;
        $hours = max(0, min(8760, (int) ($opts['hours'] ?? 0)));
        if ($hours > 0) $params['expire_date'] = time() + $hours * 3600;
        $limit = max(0, min(99999, (int) ($opts['member_limit'] ?? 0)));
        if (!empty($opts['request_approval'])) $params['creates_join_request'] = true;
        elseif ($limit > 0) $params['member_limit'] = $limit;   // Telegram forbids both together
        $res = waizBotApiFor($bot, 'createChatInviteLink', $params);
        if ($res === null) throw new DomainException('Telegram refused to create the link: ' . ((string) ($GLOBALS['waizBotLastError'] ?? 'the bot needs the “Invite users via link” admin right.')));
        return [
            'success' => true,
            'link' => (string) ($res['invite_link'] ?? ''),
            'name' => (string) ($res['name'] ?? $name),
            'expires' => (int) ($res['expire_date'] ?? 0),
            'member_limit' => (int) ($res['member_limit'] ?? 0),
            'request_approval' => !empty($res['creates_join_request']),
            'message' => 'Invite link created.',
        ];
    }

    function waizGroupRevokeLink(int $chatId, string $bot, string $link): array
    {
        if (!preg_match('~^https://t\.me/~i', $link)) throw new DomainException('That is not a Telegram invite link.');
        $res = waizBotApiFor($bot, 'revokeChatInviteLink', ['chat_id' => $chatId, 'invite_link' => $link]);
        if ($res === null) throw new DomainException('Telegram refused to revoke that link.');
        return ['success' => true, 'message' => 'That link no longer works.'];
    }
}

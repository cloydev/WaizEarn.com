<?php
/** Keep public command hints to one bot message; serve saved replies privately. */
require_once __DIR__ . '/waizearn-help-center.php';
require_once __DIR__ . '/bot-tutorial-commands.php';

function waizDiscussionCommandLink(string $command = 'help'): string
{
    return waizHelpCommandLink($command);
}

function waizDiscussionPublishPrivateMenu(): bool
{
    $service = dirname(__DIR__) . '/dashboard/services/StartCardService.php';
    $app = [];
    if (is_file($service)) {
        try { require_once $service; $app = StartCardService::menuCommands('company'); }
        catch (Throwable $e) { error_log('Optional company app menu unavailable (' . get_class($e) . '); publishing Group Tools commands.'); }
    }
    $private = waizHelpMenu($app);
    $payload = ['scope' => ['type' => 'all_private_chats']];
    if ($private) $payload['commands'] = array_values($private);
    $ok = waizBotApiFor('company', $private ? 'setMyCommands' : 'deleteMyCommands', $payload);
    return $ok !== null && $ok !== false;
}

function waizDiscussionReminderSchema(): void
{
    $db = getDB();
    static $done = [];
    if (isset($done[spl_object_id($db)])) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_command_reminders (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL,
        message_id BIGINT NOT NULL DEFAULT 0, sent_at BIGINT NOT NULL DEFAULT 0,
        last_command_id BIGINT NOT NULL DEFAULT 0, thread_id BIGINT NOT NULL DEFAULT 0,
        last_updated_at BIGINT NOT NULL DEFAULT 0,
        PRIMARY KEY(bot,chat_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done[spl_object_id($db)] = true;
}

/** Serialize replacement across all members; only delete this feature's saved bot ID. */
function waizDiscussionCommandReminder(array $message, array $settings): bool
{
    if ((int) ($message['chat']['id'] ?? 0) !== -1004416172735 || ($message['chat']['type'] ?? '') !== 'supergroup'
        || empty($settings['commands_enabled']) || empty($settings['can_post'])
        || !empty($message['sender_chat']) || !empty($message['from']['is_bot'])
        || waizModerationIsForward($message) || waizModerationHasButtons($message)) return false;
    $command = waizGroupCommandName($message, 'company');
    $mid = (int) ($message['message_id'] ?? 0);
    if ($command === null || $mid <= 0) return false;
    // Only /tutorial (2026-11-25): a command that is switched off gets no hint, and the hint has no /help button.
    $tutorialOnly = waizCommandsTutorialOnly();
    if ($tutorialOnly) {
        $on = false;
        foreach ((array) ($settings['commands'] ?? []) as $row) if (($row['command'] ?? '') === $command && !empty($row['enabled'])) $on = true;
        if (!$on) return false;
    }
    // An upload can refresh the early handler's guide snapshot on the next group request.
    $center = waizHelpRead('center');
    if (($center['revision'] ?? '') !== WAIZ_HELP_REVISION && !waizHelpExport($settings)) error_log('WAIZEARN help snapshot could not be published; check protected directory permissions.');
    waizDiscussionReminderSchema();
    $db = getDB(); $now = time(); $chat = -1004416172735;
    $name = mb_substr(trim((string) ($message['from']['first_name'] ?? '')) ?: 'there', 0, 80);
    // /tutorial (owner, 2026-11-26): the button opens @waizearn_bot's "Choose App Tutorial" at once
    // (t.me/waizearn_bot?startapp=tutorials) — no private chat to Start first.
    $tutorial = $command === 'tutorial';
    $keyboard = $tutorial
        ? [[['text' => '📚 Choose App Tutorial', 'url' => function_exists('waizTutorialLink') ? waizTutorialLink('company') : 'https://t.me/waizearn_bot?startapp=tutorials']]]
        : [[['text' => 'Open /' . $command . ' in private', 'url' => waizDiscussionCommandLink($command)]]];
    if ($command !== 'help' && !$tutorialOnly) $keyboard[] = [['text' => 'WaizEarn help & guides', 'url' => waizDiscussionCommandLink()]];
    $payload = ['chat_id' => $chat,
        'text' => $tutorial ? "Hi {$name}! 👋 Tutorials open in WaizEarn to keep this group clean. Tap the button below and choose an app."
            : "Hi {$name}! 👋 Help opens in private to keep this group clean. Tap the button below.",
        'disable_notification' => true, 'link_preview_options' => ['is_disabled' => true],
        'reply_markup' => ['inline_keyboard' => $keyboard]];
    $thread = (int) ($message['message_thread_id'] ?? 0);
    $db->beginTransaction();
    try {
        $db->prepare("INSERT IGNORE INTO waiz_bot_command_reminders(bot,chat_id) VALUES('company',?)")->execute([$chat]);
        $q = $db->prepare("SELECT * FROM waiz_bot_command_reminders WHERE bot='company' AND chat_id=? FOR UPDATE");
        $q->execute([$chat]); $row = $q->fetch(PDO::FETCH_ASSOC);
        if ($mid <= (int) $row['last_command_id']) { $db->commit(); return true; }
        // A remembered request answers the member's next plain /start in private; /tutorial no longer goes there.
        if (!$tutorial) waizHelpPending((int) ($message['from']['id'] ?? 0), 'remember', $command, $mid);
        $previous = (int) $row['message_id']; $edit = false;
        // During a burst, update the one existing hint instead of sending more.
        if ($previous > 0 && (int) $row['last_updated_at'] > $now - 3 && (int) $row['thread_id'] === $thread) $edit = true;
        if ($previous > 0 && !$edit) {
            $deleted = waizBotApiFor('company', 'deleteMessage', ['chat_id' => $chat, 'message_id' => $previous]);
            $why = strtolower((string) ($GLOBALS['waizBotLastError'] ?? ''));
            $missing = str_contains($why, 'message to delete not found') || str_contains($why, 'message not found');
            if (($deleted === null || $deleted === false) && !$missing) $edit = true;
            else $db->prepare("UPDATE waiz_bot_command_reminders SET message_id=0,sent_at=0,thread_id=0 WHERE bot='company' AND chat_id=?")->execute([$chat]);
        }
        $editResult = null;
        if ($edit) {
            $editPayload = $payload; unset($editPayload['disable_notification']);
            $editResult = waizBotApiFor('company', 'editMessageText', $editPayload + ['message_id' => $previous]);
            $why = strtolower((string) ($GLOBALS['waizBotLastError'] ?? ''));
            if (($editResult === null || $editResult === false) && str_contains($why, 'message is not modified')) $editResult = ['message_id' => $previous];
            if (($editResult === null || $editResult === false) && (str_contains($why, 'message to edit not found') || str_contains($why, 'message not found'))) {
                $edit = false;
                $db->prepare("UPDATE waiz_bot_command_reminders SET message_id=0,sent_at=0,thread_id=0 WHERE bot='company' AND chat_id=?")->execute([$chat]);
            }
        }
        if (!$edit && $thread > 0) $payload['message_thread_id'] = $thread;
        $sent = $edit ? $editResult : waizBotApiFor('company', 'sendMessage', $payload);
        if (!is_array($sent) || (int) ($sent['message_id'] ?? 0) <= 0) { $db->commit(); error_log('WAIZEARN CHAT private-command hint could not be updated.'); return true; }
        $db->prepare("UPDATE waiz_bot_command_reminders SET message_id=?,sent_at=?,last_command_id=?,thread_id=?,last_updated_at=? WHERE bot='company' AND chat_id=?")
            ->execute([(int) $sent['message_id'], $edit ? (int) $row['sent_at'] : $now, $mid, $edit ? (int) $row['thread_id'] : $thread, $now, $chat]);
        $db->commit();
        // The command before this one goes too (owner, 2026-11-27: "the old … /tutorial@waizearn_bot will automatically
        // delete … to avoid messy group chat"): the chat keeps one command and its one hint. After the commit, so the row
        // lock is not held during the call; a command that is already gone (or older than 48 h) is simply left.
        $before = (int) $row['last_command_id'];
        if ($before > 0 && $before !== $mid) waizBotApiFor('company', 'deleteMessage', ['chat_id' => $chat, 'message_id' => $before]);
        return true;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

/** One settings source for the group's menu and its private command answers. */
function waizDiscussionPrivateHandle(array $message, bool $edited = false): bool
{
    if (($message['chat']['type'] ?? '') !== 'private' || !empty($message['from']['is_bot'])
        || !empty($message['sender_chat']) || (int) ($message['from']['id'] ?? 0) <= 0) return false;
    $intent = waizHelpRequest($message);
    if (!$intent || $intent['command'] === 'ban_spam') return false;
    $name = $intent['command']; $deep = in_array($intent['source'], ['deep_link', 'group_request'], true);
    $GLOBALS['waizHelpRequestSource'] = $intent['source'];
    require_once __DIR__ . '/bot-groups.php';
    ensureBotBroadcastChatsSchema();
    try { $settings = waizGroupSettings(-1004416172735, 'company'); }
    catch (DomainException $e) {
        if ($name !== 'help' && !$deep) return false;
        if (!$edited) waizBotApiFor('company', 'sendMessage', ['chat_id' => (int) $message['chat']['id'], 'text' => 'WAIZEARN CHAT commands are not configured yet. Please contact a group admin.']);
        return true;
    }
    // An upload can leave the early handler without a current snapshot: publish one from the editor.
    $center = waizHelpRead('center');
    if (($center['revision'] ?? '') !== WAIZ_HELP_REVISION && !waizHelpExport($settings)) error_log('WAIZEARN help snapshot could not be published; check protected directory permissions.');
    $tutorialOnly = waizCommandsTutorialOnly();   // 2026-11-25: only switched-on commands answer
    $known = !$tutorialOnly && in_array($name, ['help','rules','id'], true);
    foreach ($settings['commands'] as $row) if ($row['command'] === $name && !empty($row['enabled']) && $name !== 'ban_spam') $known = true;
    // An older "Open /help in private" button (or another switched-off command's link) opens /tutorial instead.
    if (!$known && $deep && $tutorialOnly) foreach ($settings['commands'] as $row) if ($row['command'] === 'tutorial' && !empty($row['enabled'])) { $name = 'tutorial'; $known = true; }
    if (!$known && (!$deep || $tutorialOnly)) return false;
    if ($edited || waizModerationIsForward($message) || waizModerationHasButtons($message)) return true;
    $request = $message; $request['text'] = '/' . ($known ? $name : 'help');
    // Private chat IDs keep these cooldowns separate from group activity.
    $guardSettings = $settings; $guardSettings['commands_enabled'] = true;
    $guard = waizGroupCommandGuard($request, 'company', $guardSettings, true);
    if ($guard === 'cooldown') { waizGroupCommandCooldownReply($request, 'company'); return true; }
    if ($guard !== 'allow') return true;
    waizHelpStatus($name, 'received');
    if (empty($settings['commands_enabled'])) {
        waizBotApiFor('company', 'sendMessage', ['chat_id' => (int) $request['chat']['id'], 'text' => 'Group commands are currently switched off by the administrator. Please try again later.']);
        return true;
    }
    // Saved /help is delivered verbatim; dynamic lists are explicit editor tokens.
    if ($name === 'help' || !$known) {
        $help = ['command' => 'help', 'title' => 'WAIZEARN CHAT · Group commands',
            'reply_text' => "Hi {name}! Find step-by-step help with WaizEarn, earning rewards, withdrawals, conversions and referrals.\n\n{commands}",
            'buttons' => [['type' => 'link', 'text' => 'Open WaizEarn', 'url' => 'https://t.me/waizearn_bot']], 'button_columns' => 1];
        foreach ($settings['commands'] as $row) if ($row['command'] === 'help' && !empty($row['enabled'])) {
            $help = $row;
            break;
        }
        $delivered = waizGroupDeliverCommand($help, $request, 'company', $settings);
    } else $delivered = waizGroupHandleCommand($request, 'company', $settings);
    if ($delivered) waizHelpComplete($message, $intent);
    waizHelpStatus($name, $delivered ? 'delivered' : 'failed', (string) ($GLOBALS['waizBotLastError'] ?? ''));
    return true;
}

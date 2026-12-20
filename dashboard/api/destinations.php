<?php
declare(strict_types=1);

/**
 * Groups & channels manager.
 *
 * One verified destination is a (chat_id, bot) pair — the same chat can be
 * registered under more than one bot, and each registration carries its own
 * switches. That pairing is what stops a post going out twice: a broadcast
 * names one bot, and only that bot's registrations are offered as targets.
 *
 * The switches here replace the global "post to the group" toggle that used to
 * live in the redeem-requests modal. Payout receipts now go to the specific
 * destinations an operator picked, not to whatever chat happened to be first.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
// The bot registry: without it `bots` came back empty and every destination
// said "no token" (found 2026-09-22 by the Groups & channels UI test).
require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);

$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

/** Only these switches may be written, and only ever as 0 or 1. */
const DEST_SWITCHES = [
    'active'             => 'Delivery',
    'receipt_enabled'    => 'Payout receipts',
    'auto_delete_join'   => 'Clear join notices',
    'auto_delete_left'   => 'Clear leave notices',
    'auto_delete_forwards' => 'Remove outside forwards',
    'auto_delete_buttons' => 'Clear member button posts',
    'bot_only'           => 'Bot-only chat',
    'auto_delete_links'  => 'Clear link posts',
    // Groups with topics (2026-11-26): @waizearn_bot removes member posts in General (shared/bot-main-chat.php).
    'general_admin_only' => 'General: admins only',
];

$repairStage = '';
try {
    $db = getDB();
    ensureBotBroadcastChatsSchema($db);
    // A channel post link pasted into a group reply (2026-11-14): is it a post link, has the bot seen the post, and is it
    // an album? (shared/bot-cards.php — the bot remembers every post of the channels it belongs to.)
    if ($op === 'channel_link_check') {
        require_once dirname(__DIR__, 2) . '/shared/bot-group-commands.php';
        require_once dirname(__DIR__, 2) . '/shared/bot-cards.php';
        dashJson(['success' => true] + waizChannelLinkCheck((string) ($input['link'] ?? '')));
    }
    if($op==='social_cashouts_save'){
        if(!function_exists('isMainAdmin')||!isMainAdmin())throw new DomainException('Only the admin can configure required join channels.');
        require_once dirname(__DIR__,2).'/shared/social-membership.php';
        WaizSocial::configureCashouts($db,(string)($input['chat_id']??''));
        dashJson(['success'=>true,'message'=>'PAYOUTS channel saved for all three apps.']);
    }
    // "Join a Chat" (2026-11-24): the language chats the apps' bots offer (Global, Tagalog, English, Indo, Russian).
    if($op==='social_chats_save'){
        if(!function_exists('isMainAdmin')||!isMainAdmin())throw new DomainException('Only the admin can configure the chat links.');
        require_once dirname(__DIR__,2).'/shared/social-membership.php';
        $links=WaizSocial::saveChatLanguages($db,is_array($input['links']??null)?$input['links']:[]);
        dashJson(['success'=>true,'links'=>$links,'message'=>'Chat links saved for Learnify, Hearnify and PaldEarn.']);
    }

    if ($op === 'list') {
        require_once dirname(__DIR__, 2) . '/shared/bot-group-commands.php';
        // Uploads upgrade this one requested chat without resetting later choices.
        waizGroupProvisionDiscussion(-1004416172735, 'company');
        $bot = trim((string) ($input['bot'] ?? ''));
        $rows = getBotBroadcastChats($bot !== '' ? $bot : null);

        // Name each bot so a row says which bot it is verified through, rather
        // than showing a bare slug the operator has to decode.
        $registry = function_exists('waizBotRegistry') ? waizBotRegistry() : [];
        foreach ($rows as &$r) {
            $r['protected_connection'] = !empty($r['protected_connection']) || ($r['bot'] === 'company' && in_array((int) $r['chat_id'], [-1004416172735, -4416172735], true)) ? 1 : 0;
            $slug = (string) ($r['bot'] ?? '');
            $r['bot_label'] = (string) ($registry[$slug]['label'] ?? ucfirst($slug ?: 'Bot'));
            $r['bot_username'] = (string) ($registry[$slug]['username'] ?? '');
            $r['bot_ready'] = function_exists('waizBotToken') && waizBotToken($slug) !== '';
        }
        unset($r);

        $bots = [];
        foreach ($registry as $slug => $meta) {
            $bots[] = [
                'slug'     => $slug,
                'label'    => (string) $meta['label'],
                'username' => (string) $meta['username'],
                'ready'    => function_exists('waizBotToken') && waizBotToken($slug) !== '',
            ];
        }
        require_once dirname(__DIR__,2).'/shared/social-membership.php';
        dashJson(['success' => true, 'rows' => $rows, 'bots' => $bots, 'social_cashouts'=>(string)(array_column(WaizSocial::channels(),'chat','key')['cashouts']??''), 'social_chats'=>WaizSocial::chatLinks()]);
    }

    if ($op === 'set_switch') {
        $chatId = (int) ($input['chat_id'] ?? 0);
        $bot    = trim((string) ($input['bot'] ?? ''));
        $key    = (string) ($input['key'] ?? '');
        $value  = !empty($input['value']) ? 1 : 0;

        if ($chatId === 0 || $bot === '') throw new DomainException('Choose a destination.');
        if (!isset(DEST_SWITCHES[$key])) throw new DomainException('That switch does not exist.');

        $row = $db->prepare('SELECT can_delete_messages, can_restrict_members, chat_type, can_post FROM waiz_bot_broadcast_chats WHERE chat_id = ? AND bot = ?');
        $row->execute([$chatId, $bot]);
        $current = $row->fetch(PDO::FETCH_ASSOC);
        if (!$current) throw new DomainException('That destination is not registered for this bot.');

        // Deleting anything needs the delete permission. Turning the switch on
        // without it would look enabled and silently do nothing.
        $needsDelete = in_array($key, ['auto_delete_join', 'auto_delete_left', 'auto_delete_forwards', 'ban_forwarders', 'auto_delete_buttons', 'bot_only', 'auto_delete_links', 'general_admin_only'], true);
        if ($key === 'general_admin_only' && ($bot !== 'company' || (string) $current['chat_type'] !== 'supergroup')) {
            throw new DomainException('This switch is for groups with topics run by @waizearn_bot.');
        }
        if ($value === 1 && $needsDelete && empty($current['can_delete_messages'])) {
            throw new DomainException('The bot cannot delete messages in that chat. Give it the "Delete messages" admin right, then check the connection again.');
        }
        if ($key === 'ban_forwarders' && $value === 1 && ((string) $current['chat_type'] !== 'supergroup' || empty($current['can_restrict_members']))) {
            throw new DomainException('Permanent forward bans need a supergroup and the bot’s Restrict members admin right.');
        }
        if ($key === 'auto_delete_forwards' && $value === 0) {
            $q = $db->prepare('SELECT suspend_forward_spam,ban_forwarders FROM waiz_bot_broadcast_chats WHERE chat_id=? AND bot=?');
            $q->execute([$chatId, $bot]);
            $forwardPolicy = $q->fetch(PDO::FETCH_ASSOC);
            // Forward bans and forward suspensions were retired on 2026-11-06; clear any leftover flag with it.
            $db->prepare('UPDATE waiz_bot_broadcast_chats SET ban_forwarders=0,suspend_forward_spam=0 WHERE chat_id=? AND bot=?')->execute([$chatId, $bot]);
        }
        if ($value === 1 && $key === 'receipt_enabled' && empty($current['can_post'])) {
            throw new DomainException('The bot cannot post in that chat yet. Check the connection first.');
        }

        $db->prepare("UPDATE waiz_bot_broadcast_chats SET {$key} = ?, updated_at = NOW() WHERE chat_id = ? AND bot = ?")
           ->execute([$value, $chatId, $bot]);
        if (in_array($key, ['auto_delete_join', 'auto_delete_left'], true)) {
            $db->prepare('UPDATE waiz_bot_broadcast_chats SET auto_clean_members=0 WHERE chat_id=? AND bot=?')->execute([$chatId, $bot]);
        }

        if (function_exists('logDashboardActivity')) {
            try {
                logDashboardActivity('destination_switch', 'telegram', $chatId,
                    DEST_SWITCHES[$key] . ' ' . ($value ? 'on' : 'off') . ' for ' . $bot);
            } catch (Throwable $e) {}
        }
        dashJson(['success' => true, 'message' => DEST_SWITCHES[$key] . ($value ? ' enabled.' : ' disabled.')]);
    }

    if ($op === 'cleanup_spam') {
        if (function_exists('isMainAdmin') && !isMainAdmin()) throw new DomainException('Only the admin can clean member spam.');
        $chatId = (int) ($input['chat_id'] ?? 0);
        $bot = trim((string) ($input['bot'] ?? ''));
        require_once dirname(__DIR__, 2) . '/shared/bot-groups.php';
        require_once dirname(__DIR__, 2) . '/shared/bot-spam-cleanup.php';
        if (!waizSpamCleanupTarget($chatId, $bot) || waizBotToken($bot) === '') throw new DomainException('Choose WAIZEARN CHAT through @waizearn_bot.');
        $result = waizSpamCleanupBatch($chatId, $bot, waizGroupSettings($chatId, $bot), max(0, (int) ($input['after'] ?? 0)), max(0, (int) ($input['through_id'] ?? 0)));
        if (function_exists('logDashboardActivity')) {
            try { logDashboardActivity('destination_spam_cleanup', 'telegram', $chatId, json_encode($result)); } catch (Throwable $e) {}
        }
        dashJson($result);
    }

    // Wipe all messages (owner, 2026-11-26): every message Telegram still lets the bot delete in one group — General and
    // every topic, everyone's posts; nobody is banned (shared/bot-group-wipe.php). Main admin only; WIPE typed to start.
    if (in_array($op, ['group_wipe_status', 'group_wipe_start', 'group_wipe_step', 'group_wipe_stop', 'group_topic_reset', 'group_topic_recreate'], true)) {
        if (!function_exists('isMainAdmin') || !isMainAdmin()) throw new DomainException('Only the main admin can wipe a group.');
        require_once dirname(__DIR__, 2) . '/shared/bot-group-wipe.php';
        $wipeChat = (int) ($input['chat_id'] ?? 0); $wipeBot = (string) ($input['bot'] ?? '');
        // "Everything, any age" (owner, 2026-11-26): the bot deletes a topic with ALL its messages and creates it again.
        if ($op === 'group_topic_reset' || $op === 'group_topic_recreate') {
            $wipeSettings = waizGroupSettings($wipeChat, $wipeBot);
            if ($op === 'group_topic_recreate') {
                $resetId = (int) ($input['reset_id'] ?? 0);
                $own = array_filter(waizGroupTopicPending($wipeBot, $wipeChat), static fn(array $p): bool => $p['id'] === $resetId);
                if (!$own) throw new DomainException('That topic reset does not belong to this group, or it is already done.');
                $reset = waizGroupTopicFinish($resetId, (string) ($wipeSettings['username'] ?? ''));
            } else {
                // A pasted link is resolved HERE, against this group (a link of another group never picks a topic of this one).
                $resetThread = (int) ($input['thread'] ?? 0);
                if (trim((string) ($input['link'] ?? '')) !== '') {
                    $resetThread = waizGroupTopicFromLink((string) $input['link'], $wipeChat, (string) ($wipeSettings['username'] ?? ''));
                    if ($resetThread === null) throw new DomainException('That is not a topic link of this group. Nothing was deleted.');
                }
                $reset = waizGroupTopicReset($wipeBot, $wipeChat, (int) $resetThread, (string) ($input['name'] ?? ''), (string) ($input['confirm'] ?? ''), 'admin');
            }
            if (function_exists('logDashboardActivity')) {
                try { logDashboardActivity('destination_topic_reset', 'telegram', $wipeChat, 'Topic "' . $reset['name'] . '" reset: ' . $reset['old'] . ' → ' . $reset['new']); } catch (Throwable $e) {}
            }
            dashJson(['success' => true, 'reset' => $reset]);
        }
        if ($op === 'group_wipe_status') {
            // "What to wipe": the whole group, General, or one topic (with what a bot may still delete in each).
            $targets = null;
            try { $targets = waizGroupWipeTargets($wipeBot, $wipeChat); } catch (Throwable $e) { error_log('Wipe targets: ' . $e->getMessage()); }
            dashJson(['success' => true, 'wipe' => waizGroupWipeStatus($wipeBot, $wipeChat), 'targets' => $targets]);
        }
        if ($op === 'group_wipe_start') {
            $wipe = waizGroupWipeStart($wipeBot, $wipeChat, (string) ($input['confirm'] ?? ''), 'admin', (string) ($input['target'] ?? 'all'));
            if (function_exists('logDashboardActivity')) {
                try { logDashboardActivity('destination_group_wipe', 'telegram', $wipeChat, 'Wipe started through ' . $wipeBot . ': ' . $wipe['target'] . ' (job ' . $wipe['id'] . ')'); } catch (Throwable $e) {}
            }
            dashJson(['success' => true, 'wipe' => $wipe]);
        }
        $wipeRow = waizGroupWipeRow((int) ($input['id'] ?? 0));
        if (!$wipeRow || (int) $wipeRow['chat_id'] !== $wipeChat || (string) $wipeRow['bot'] !== $wipeBot) throw new DomainException('That wipe does not belong to this chat.');
        dashJson(['success' => true, 'wipe' => $op === 'group_wipe_stop' ? waizGroupWipeStop((int) $wipeRow['id']) : waizGroupWipeStep((int) $wipeRow['id'], 20.0)]);
    }

    if (in_array($op, ['member_cleanup_preview','member_cleanup','repair_group_commands','command_health'], true)) {
        if (!function_exists('isMainAdmin') || !isMainAdmin()) throw new DomainException('Only the main admin can manage this group.');
        if ((int) ($input['chat_id'] ?? 0) !== -1004416172735 || (string) ($input['bot'] ?? '') !== 'company') throw new DomainException('Choose WAIZEARN CHAT through @waizearn_bot.');
        require_once dirname(__DIR__, 2) . '/shared/bot-groups.php';
        require_once dirname(__DIR__, 2) . '/shared/bot-spam-cleanup.php';
        require_once dirname(__DIR__, 2) . '/shared/waizearn-help-center.php';
        if ($op === 'command_health') {
            $health = waizHelpInspect();
            dashJson(['success' => true, 'health' => $health, 'message' => $health['message']]);
        }
        if ($op === 'repair_group_commands') $repairStage = 'loading the saved Group Tools replies';
        $settings = waizGroupSettings(-1004416172735, 'company');
        if ($op === 'member_cleanup_preview') dashJson(waizMemberCleanupPreview(trim((string) ($input['user_id'] ?? '')), $settings));
        if ($op === 'member_cleanup') {
            $result = waizMemberCleanupExecute((string) ($input['confirmation'] ?? ''), (int) ($input['user_id'] ?? 0), $settings);
            if (function_exists('logDashboardActivity')) {
                try { logDashboardActivity('destination_member_cleanup', 'telegram', -1004416172735, 'Selected member ' . (int) ($input['user_id'] ?? 0)); } catch (Throwable $e) {}
            }
            dashJson($result);
        }
        // Explicit operator repair; no application API ID/hash is needed.
        $repairStage = 'checking the bot permissions';
        require_once dirname(__DIR__) . '/services/AnnouncementManagementService.php';
        $checked = AnnouncementManagementService::checkDestination(-1004416172735, 'company');
        if (empty($checked['target']['can_post'])) throw new DomainException('@waizearn_bot cannot send replies in WAIZEARN CHAT. Allow it to send messages, then repair again.');
        if (!defined('WAIZ_TG_WEBHOOK_SECRET') || WAIZ_TG_WEBHOOK_SECRET === '') throw new DomainException('The website’s existing Telegram webhook secret is missing. Restore its bot configuration before repairing.');
        $db->exec("UPDATE waiz_bot_broadcast_chats SET commands_enabled=1,bot_only=0 WHERE chat_id=-1004416172735 AND bot='company'");
        $repairStage = 'publishing your existing saved replies';
        $settings['commands_enabled'] = true;
        if (!waizHelpExport($settings)) throw new DomainException('PHP could not publish the saved replies. Allow PHP to write to the protected folder, then repair again.');
        $repairStage = 'connecting the incoming bot handler';
        $sync = AnnouncementManagementService::syncBot('company');
        $repairStage = 'publishing the Telegram command menus';
        $menu = waizGroupPublishCommands(-1004416172735, 'company', true);
        if (!$menu['ok']) throw new DomainException($menu['message']);
        $repairStage = 'checking the deployed handler';
        $health = waizHelpInspect();
        dashJson(['success' => true, 'pending' => $sync['pending'] ?? 0, 'health' => $health, 'message' => $health['message'] . ' Send /help privately to @waizearn_bot for help with earning, withdrawals and other WaizEarn questions.']);
    }

    /* One sample receipt to this chat through this bot (2026-10-23): the operator sees at once whether payout
       receipts can reach it — and Telegram's own reason when they cannot. */
    if ($op === 'test_receipt') {
        if (function_exists('isMainAdmin') && !isMainAdmin()) throw new DomainException('Only the admin can send a test receipt.');
        $chatId = (int) ($input['chat_id'] ?? 0);
        $bot    = trim((string) ($input['bot'] ?? ''));
        if ($chatId === 0 || $bot === '') throw new DomainException('Choose a destination.');
        if (waizBotToken($bot) === '') throw new DomainException('That bot has no API token on this server.');
        $known = $db->prepare('SELECT 1 FROM waiz_bot_broadcast_chats WHERE chat_id = ? AND bot = ?');
        $known->execute([$chatId, $bot]);
        if (!$known->fetchColumn()) throw new DomainException('That destination is not registered for this bot.');
        $GLOBALS['waizBotLastError'] = '';
        $sent = waizBotApiFor($bot, 'sendMessage', [
            'chat_id' => (string) $chatId, 'parse_mode' => 'HTML', 'disable_notification' => true,
            'text' => "<b>🧾 Test receipt</b>\n\nThis is a test from the Waiz dashboard. Payout receipts appear here like this: "
                    . "the app, the member's masked name, the amount, the method and the status (Approved or Paid).",
        ]);
        if (is_array($sent) && isset($sent['message_id'])) {
            try { $db->prepare('UPDATE waiz_bot_broadcast_chats SET can_post = 1, checked_at = NOW() WHERE chat_id = ? AND bot = ?')->execute([$chatId, $bot]); } catch (Throwable $e) {}
            if (function_exists('logDashboardActivity')) {
                try { logDashboardActivity('destination_test_receipt', 'telegram', $chatId, 'Test receipt posted through ' . $bot); } catch (Throwable $e) {}
            }
            dashJson(['success' => true, 'message' => 'Test receipt posted — payout receipts can reach this chat.']);
        }
        $why = trim((string) ($GLOBALS['waizBotLastError'] ?? '')) ?: 'Telegram did not accept it.';
        throw new DomainException('Telegram refused the test receipt (' . $why . '). Make the bot an administrator who can post messages there, then check the connection again.');
    }

    /* Group tools: greet new members, approve join requests, hand out invite
       links (shared/bot-groups.php). Each one is per (chat, bot), like every
       other destination switch. */
    if (in_array($op, ['group_get', 'group_save', 'group_publish', 'group_test_command', 'group_try_faq', 'invite_create', 'invite_revoke'], true)) {
        require_once dirname(__DIR__, 2) . '/shared/bot-groups.php';
        $chatId = (int) ($input['chat_id'] ?? 0);
        $bot = trim((string) ($input['bot'] ?? ''));
        if ($chatId === 0 || $bot === '') throw new DomainException('Choose a destination.');
        if (waizBotToken($bot) === '') throw new DomainException('That bot has no API token.');
        if ($op === 'group_get') {
            $settings = waizGroupSettings($chatId, $bot);
            if ($bot === 'company' && $chatId === -1004416172735) {
                require_once dirname(__DIR__, 2) . '/shared/waizearn-help-center.php';
                if (!waizHelpExport($settings)) throw new DomainException('PHP could not refresh the private Group Tools replies. Allow PHP to write to the protected folder.');
            }
            dashJson(['success' => true, 'settings' => $settings]);
        }
        if ($op === 'group_save') dashJson(waizGroupSaveSettings($chatId, $bot, $input));
        if ($op === 'group_try_faq') {
            $settings = waizGroupSettings($chatId, $bot);
            if (!waizGroupAutoAllowed((string) $settings['chat_type'])) throw new DomainException('Automatic replies belong to a group or discussion, not a channel.');
            $rule = $settings['faq_enabled'] && $settings['can_post']
                ? waizGroupAutoMatch((string) ($input['text'] ?? ''), $settings['faq_replies']) : null;
            $reason = !$settings['faq_enabled'] ? 'Automatic replies are switched off.' : (!$settings['can_post'] ? 'The bot cannot post here.' : 'No enabled reply matches this message.');
            dashJson(['success'=>true, 'matched'=>$rule['id'] ?? '', 'label'=>$rule['label'] ?? '',
                'message'=>$rule ? 'The bot would reply with “' . $rule['label'] . '”. Moderation and cooldowns still apply in the group.' : $reason]);
        }
        if ($op === 'group_test_command') {
            if ($bot === 'company' && $chatId === -1004416172735) throw new DomainException('Open @waizearn_bot privately and send this command to see its saved reply.');
            $settings = waizGroupSettings($chatId, $bot);
            if (!in_array($settings['chat_type'], ['group','supergroup'], true) || !$settings['can_post']) throw new DomainException('Choose a group where this bot can post.');
            $name = (string) ($input['command'] ?? '');
            foreach ($settings['commands'] as $row) {
                if ($row['command'] !== $name) continue;
                $message = ['chat'=>['id'=>$chatId, 'title'=>$settings['title']], 'from'=>['id'=>0, 'first_name'=>'Admin']];
                if (!waizGroupDeliverCommand($row, $message, $bot, $settings)) throw new DomainException('Telegram could not deliver the test reply. Check the bot permissions and try again.');
                dashJson(['success'=>true, 'message'=>'Saved reply sent to this group.']);
            }
            throw new DomainException('Save this command before testing it.');
        }
        if ($op === 'group_publish') {
            $settings = waizGroupSettings($chatId, $bot);
            $sync = waizGroupPublishCommands($chatId, $bot, $settings['commands_enabled']);
            dashJson(['success' => $sync['ok'], 'message' => $sync['message']]);
        }
        if ($op === 'invite_create') dashJson(waizGroupInviteLink($chatId, $bot, [
            'name' => (string) ($input['name'] ?? ''), 'hours' => (int) ($input['hours'] ?? 0),
            'member_limit' => (int) ($input['member_limit'] ?? 0), 'request_approval' => !empty($input['request_approval']),
        ]));
        if ($op === 'invite_revoke') dashJson(waizGroupRevokeLink($chatId, $bot, (string) ($input['link'] ?? '')));
    }

    if ($op === 'remove') {
        $chatId = (int) ($input['chat_id'] ?? 0);
        $bot    = trim((string) ($input['bot'] ?? ''));
        if ($chatId === 0 || $bot === '') throw new DomainException('Choose a destination.');
        require_once dirname(__DIR__, 2) . '/shared/bot-group-commands.php';
        if (waizGroupConnectionProtected($chatId, $bot)) throw new DomainException('This discussion connection is protected and cannot be unlinked.');
        $db->prepare('DELETE FROM waiz_bot_broadcast_chats WHERE chat_id = ? AND bot = ?')->execute([$chatId, $bot]);
        if (function_exists('logDashboardActivity')) {
            try { logDashboardActivity('destination_remove', 'telegram', $chatId, 'Unlinked from ' . $bot); } catch (Throwable $e) {}
        }
        dashJson(['success' => true, 'message' => 'Destination unlinked from that bot.']);
    }

    dashJson(['success' => false, 'message' => 'Unknown operation.'], 400);
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Destinations API: ' . $e->getMessage());
    if ($op === 'repair_group_commands') {
        $detail = $e instanceof PDOException ? 'A database operation failed.' : 'A required bot component failed (' . get_class($e) . ').';
        dashJson(['success' => false, 'message' => 'Repair stopped while ' . ($repairStage ?: 'preparing the group') . '. ' . $detail . ' Your saved reply text was not reset. Check the PHP error log for Destinations API and upload the complete update.'], 500);
    }
    dashJson(['success' => false, 'message' => 'That destination change could not be completed.'], 500);
}

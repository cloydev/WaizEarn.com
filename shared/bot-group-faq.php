<?php
/**
 * Automatic replies to members' own words, in any group or discussion whose admin switched them on (2026-11-15; until
 * then only WAIZEARN CHAT had them). Moderation runs first. Custom phrases ("how to earn" → forward a channel post) run
 * before the common-question topics.
 */
require_once __DIR__ . '/bot-group-auto-replies.php';

function waizGroupFaqNormalize(string $text): string
{
    $text = mb_strtolower($text, 'UTF-8');
    $text = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $text);
    $text = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $text);
    return trim((string) preg_replace('/\s+/u', ' ', (string) $text));
}

/** Match question phrases, not a catch-all or isolated words in normal discussion. */
function waizGroupFaqTopic(string $text): ?string
{
    if (mb_strlen($text, 'UTF-8') > 600 || preg_match('/^\s*\//u', $text)) return null;
    $text = waizGroupFaqNormalize($text);
    if ($text === '') return null;
    if (preg_match('/^(?:i need help|need help|help me|patulong|pa help)(?:\s+(?:please|pls|po))?$/u', $text)) return 'support';
    // A greeting such as "Hi admin" must not turn an earning question into an admin-support question.
    $text = (string) preg_replace('/^(?:(?:good morning|good afternoon|good evening|i want to know|can someone tell me|can anyone tell me|ask ko lang|ask lang|tanong lang|new here|i am new|i m new|im new|bago lang|hi|hello|hey|guys|everyone|anyone|admin|admins|boss|sir|maam|po|please|pls|help|sorry)\s+){1,8}/u', '', $text);
    $withdraw = preg_match('/\b(?:(?:mag\s*)?withdraw(?:al|als|ing)?|cash\s*out|cashout|payout|payment|bayad)\b/u', $text) === 1;
    // Explicit reports of pending/missing payments also deserve guidance without a question mark.
    if ($withdraw && preg_match('/\b(?:pending|not received|not receiving|haven t received|have not received|did not receive|didn t receive|still waiting|not paid|unpaid|delayed|wala pa|di pa|hindi pa|hindi pumasok|di pumasok)\b/u', $text)) return 'pending';
    $question = preg_match('/^(?:how\b|where\b|what\b|who\b|when\b|why\b|can\b|could\b|do\b|does\b|is\b|are\b|paano\b|pano\b|saan\b|san\b|ano\b|anong\b|bakit\b|kailan\b|kelan\b|magkano\b|may\b|pwede\b|pede\b|minimum\b|any tips\b)/u', $text) === 1;
    if (!$question) return null;
    if ($withdraw) return 'withdraw';
    if (preg_match('/\b(?:(?:mag\s*)?convert|conversion|exchange|palit|ipapalit|iconvert)\b/u', $text)) return 'convert';
    if (preg_match('/\b(?:(?:mag\s*)?invite|invitation|referral|refer|friends|kaibigan)\b/u', $text)) return 'invite';
    if (preg_match('/\b(?:points?|rewards?|balance|diamonds?|gold|keys?|tickets?)\b/u', $text)) return 'rewards';
    if (preg_match('/\b(?:join|joined|joining|membership|sumali|nakasali|channel)\b/u', $text)
        || (preg_match('/\b(?:verify|verification|verified)\b/u', $text) && preg_match('/\b(?:task|group|channel)\b/u', $text))) return 'verify';
    if (preg_match('/\b(?:rules?|allowed|forward|links?|banned|ban|spamming|spam)\b/u', $text)) return 'rules';
    if (preg_match('/\b(?:support|contact|admin|admins|scam|scammer|report|password|otp|login|log in|sign in|account|verify|verification|help)\b/u', $text)) return 'support';
    if (preg_match('/\b(?:earn|earning|earnings|money|kumita|kikita|kita|mag earn|start|started|begin|beginner|play|gamitin|magsimula|laruin|tasks?|activities)\b/u', $text)) return 'earn';
    if (preg_match('/\b(?:waizearn|waiz earn|waiz)\b/u', $text)) return 'about';
    return null;
}

function waizGroupFaqAnswer(string $topic, array $settings): ?array
{
    $answers = [
        'earn' => ['How to start earning', "Open @waizearn_bot, launch the app and choose a WaizEarn app. Complete the activities or tasks available there, then check its rewards and balance pages. Each app has its own rules and requirements; use the current details shown inside that app.\n\nPaano kumita: buksan ang bot, piliin ang app at sundin ang available activities at requirements nito."],
        'withdraw' => ['How to withdraw / cash out', "Open the app where you earned the balance and find its Wallet or Withdraw page. Review the displayed minimum, available payout methods and account requirements before submitting. Check the app’s withdrawal history for your request’s status.\n\nPaano mag-withdraw: tingnan muna ang minimum at requirements sa mismong app. Amounts and requirements can differ between apps."],
        'pending' => ['Pending or missing withdrawal', "Open the same app’s withdrawal history and check the request status and payout details. Pending does not mean the payment has already been sent. If you need an update, contact a group admin with the app name and request/reference ID. Do not post passwords, OTPs or full private payout details in this group."],
        'invite' => ['How to invite friends', "Open the app’s Invite or Friends page and copy your own referral link. Share it privately with friends, and ask them to open that link when joining. Check referral progress inside the same app.\n\nPaano mag-invite: gamitin ang personal link mo sa Invite page. Promotional links are not allowed from members in this group."],
        'rewards' => ['Points, rewards and balance', "Check the app where you completed the activity. Its balance and rewards pages show what you received and what the reward can be used for. Points and other rewards can follow different rules in each app; a displayed reward is not automatically a completed cash payout. If something is missing, tell an admin the app name and activity details without posting private account information."],
        'convert' => ['How to convert rewards', "Open the app holding your rewards and look for its conversion options. Review the current rate, required balance and any requirements shown before confirming. If that app does not offer a conversion option for the reward, ask an admin; do not send rewards or money to a member offering an unofficial conversion."],
        'verify' => ['Joining and verification', "For a join task, open the exact channel or group linked inside the app, join it, then return to the same app and use its Check or Verify button. Use the same Telegram account. If verification still fails, give an admin the app name and task/channel name without sharing your login code."],
        'support' => ['Account help and support', "Ask a group admin about your WaizEarn issue and include the app name and a short description. For a withdrawal issue, include its request/reference ID privately. Never share a password or Telegram login code, and never pay a member who promises to unlock your account or withdrawal."],
        'about' => ['About WaizEarn', "WaizEarn connects our apps and community. Open @waizearn_bot to see the available apps and their current activities. For earning, rewards or withdrawals, follow the instructions inside the specific app you are using."],
        'rules' => [waizGroupIsMainChat((string) ($settings['bot'] ?? ''), (int) ($settings['chat_id'] ?? 0)) ? 'WAIZEARN CHAT rules' : 'Group rules', implode("\n", waizGroupHelpRuleLines($settings))],
    ];
    if (!isset($answers[$topic])) return null;
    return ['title' => $answers[$topic][0], 'body' => $answers[$topic][1]];
}

function waizGroupFaqSchema(): void
{
    $db = getDB();
    static $done = [];
    if (isset($done[spl_object_id($db)])) return;
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_faq_limits (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, scope_key VARCHAR(80) NOT NULL,
        last_reply_at BIGINT NOT NULL DEFAULT 0,
        PRIMARY KEY(bot,chat_id,scope_key), KEY idx_faq_time(last_reply_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_faq_events (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, message_id BIGINT NOT NULL,
        user_id BIGINT NOT NULL, topic VARCHAR(32) NOT NULL, status VARCHAR(16) NOT NULL,
        created_at BIGINT NOT NULL,
        PRIMARY KEY(bot,chat_id,message_id), KEY idx_faq_created(created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // The messages of the latest copy of each "replace" answer, per chat (2026-11-25).
    $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_group_faq_last (
        bot VARCHAR(32) NOT NULL, chat_id BIGINT NOT NULL, reply_id VARCHAR(32) NOT NULL,
        message_ids VARCHAR(600) NOT NULL DEFAULT '', sent_at BIGINT NOT NULL,
        PRIMARY KEY(bot,chat_id,reply_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done[spl_object_id($db)] = true;
}

/** Delete the bot's previous copy of a "replace" answer (Telegram lets a bot delete its own messages for 48 hours). */
function waizGroupFaqDropPrevious(string $bot, int $chat, string $replyId): void
{
    try {
        $q = getDB()->prepare('SELECT message_ids, sent_at FROM waiz_bot_group_faq_last WHERE bot=? AND chat_id=? AND reply_id=?');
        $q->execute([$bot, $chat, $replyId]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row) return;
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $row['message_ids']))));
        if ($ids && (int) $row['sent_at'] > time() - 47 * 3600) {
            if (waizBotApiFor($bot, 'deleteMessages', ['chat_id' => $chat, 'message_ids' => array_slice($ids, 0, 100)]) === null) {
                foreach ($ids as $id) waizBotApiFor($bot, 'deleteMessage', ['chat_id' => $chat, 'message_id' => $id]);
            }
        }
        getDB()->prepare('DELETE FROM waiz_bot_group_faq_last WHERE bot=? AND chat_id=? AND reply_id=?')->execute([$bot, $chat, $replyId]);
    } catch (Throwable $e) { error_log('Automatic reply cleanup: ' . $e->getMessage()); }
}

function waizGroupFaqRememberSent(string $bot, int $chat, string $replyId, array $ids): void
{
    $ids = array_slice(array_values(array_filter(array_map('intval', $ids))), 0, 60);
    if (!$ids) return;
    try {
        getDB()->prepare('INSERT INTO waiz_bot_group_faq_last (bot, chat_id, reply_id, message_ids, sent_at) VALUES (?,?,?,?,?)
                          ON DUPLICATE KEY UPDATE message_ids=VALUES(message_ids), sent_at=VALUES(sent_at)')
            ->execute([$bot, $chat, $replyId, implode(',', $ids), time()]);
    } catch (Throwable $e) { error_log('Automatic reply memory: ' . $e->getMessage()); }
}

/** Reserve the message and all three cooldowns atomically across webhook workers (per bot and group). A "replace"
 *  answer has no per-topic cooldown: its previous copy is deleted, so each member who asks gets a fresh answer. */
function waizGroupFaqReserve(array $message, string $topic, string $bot = 'company', bool $replace = false): bool
{
    waizGroupFaqSchema();
    $db = getDB(); $now = time(); $chat = (int) ($message['chat']['id'] ?? 0);
    if ($chat === 0) return false;
    $mid = (int) $message['message_id']; $user = (int) $message['from']['id'];
    $limits = ['chat' => 8, 'topic:' . $topic => 60, 'user:' . $user => 45];
    if ($replace) unset($limits['topic:' . $topic]);
    ksort($limits, SORT_STRING);
    $db->beginTransaction();
    try {
        $q = $db->prepare('INSERT IGNORE INTO waiz_bot_group_faq_events(bot,chat_id,message_id,user_id,topic,status,created_at) VALUES(?,?,?,?,?,?,?)');
        $q->execute([$bot, $chat, $mid, $user, $topic, 'reserved', $now]);
        if ($q->rowCount() === 0) { $db->commit(); return false; }
        foreach ($limits as $key => $seconds) {
            $db->prepare('INSERT IGNORE INTO waiz_bot_group_faq_limits(bot,chat_id,scope_key) VALUES(?,?,?)')->execute([$bot, $chat, $key]);
            $q = $db->prepare('SELECT last_reply_at FROM waiz_bot_group_faq_limits WHERE bot=? AND chat_id=? AND scope_key=? FOR UPDATE');
            $q->execute([$bot, $chat, $key]);
            if ((int) $q->fetchColumn() > $now - $seconds) {
                $db->prepare("UPDATE waiz_bot_group_faq_events SET status='cooldown' WHERE bot=? AND chat_id=? AND message_id=?")->execute([$bot, $chat, $mid]);
                $db->commit(); return false;
            }
        }
        foreach ($limits as $key => $_) $db->prepare('UPDATE waiz_bot_group_faq_limits SET last_reply_at=? WHERE bot=? AND chat_id=? AND scope_key=?')->execute([$now, $bot, $chat, $key]);
        $db->commit();
        return true;
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}

function waizGroupFaqHandleMessage(array $message, string $bot, array $settings): bool
{
    $chat = (int) ($message['chat']['id'] ?? 0);
    if ($chat === 0 || (int) ($settings['chat_id'] ?? 0) !== $chat
        || !in_array($message['chat']['type'] ?? '', ['group', 'supergroup'], true) || empty($settings['faq_enabled'])
        || empty($settings['can_post']) || !empty($message['sender_chat']) || !empty($message['from']['is_bot'])
        || waizModerationIsForward($message) || waizModerationHasButtons($message)
        || empty($message['message_id']) || (int) ($message['from']['id'] ?? 0) <= 0) return false;
    $sentAt = (int) ($message['date'] ?? 0);
    if ($sentAt < time() - 300 || $sentAt > time() + 5) return false;
    $rows = $settings['faq_replies'] ?? waizGroupAutoList($chat, $bot, $settings);
    $answer = waizGroupAutoMatch((string) ($message['text'] ?? $message['caption'] ?? ''), $rows);
    $replace = $answer && !empty($answer['replace']);
    if (!$answer || !waizGroupFaqReserve($message, $answer['id'], $bot, $replace)) return false;
    // "Replace" answers (How to Earn, owner 2026-11-25): delete the bot's previous copy, then post the new one.
    if ($replace) waizGroupFaqDropPrevious($bot, $chat, (string) $answer['id']);
    $sentIds = [];
    $ok = waizGroupDeliverCommand($answer, $message, $bot, $settings, true, $sentIds);
    if ($ok && $replace && $sentIds) waizGroupFaqRememberSent($bot, $chat, (string) $answer['id'], $sentIds);
    getDB()->prepare('UPDATE waiz_bot_group_faq_events SET status=? WHERE bot=? AND chat_id=? AND message_id=?')->execute([$ok ? 'sent' : 'failed', $bot, $chat, (int) $message['message_id']]);
    if (!$ok) error_log('Automatic group reply could not be sent (' . $bot . ' ' . $chat . ').');
    if (random_int(1, 100) === 1) {
        getDB()->prepare('DELETE FROM waiz_bot_group_faq_events WHERE created_at < ? LIMIT 500')->execute([time() - 7 * 86400]);
        getDB()->prepare('DELETE FROM waiz_bot_group_faq_limits WHERE last_reply_at < ? LIMIT 200')->execute([time() - 30 * 86400]);
    }
    return $ok;
}

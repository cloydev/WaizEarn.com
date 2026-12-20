<?php
declare(strict_types=1);
/**
 * Auto-replies — what each bot answers when a member writes in their own words.
 *
 *   GET  ?bot=learnify    the bot's rules, the match modes and the bot list
 *   POST action=save      the whole list in one transaction
 *   POST action=try       "what would the bot answer to this?" — no send
 *
 * Media is uploaded through the Commands API (start-cards.php, upload_media),
 * so a reply card and a command card share one upload folder and one set of
 * limits. Backend: shared/bot-replies.php.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__, 2) . '/shared/bot-replies.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);

function replyBots(): array
{
    $out = [];
    foreach (waizBotRegistry() as $slug => $row) {
        $out[] = ['slug' => $slug, 'label' => (string) ($row['label'] ?? ucfirst($slug)),
                  'username' => function_exists('waizBotUsername') ? (string) waizBotUsername($slug) : '',
                  'ready' => waizBotToken($slug) !== ''];
    }
    return $out;
}

function replyPayload(string $bot): array
{
    $rows = waizReplyList($bot);
    $on = 0;
    $hits = 0;
    foreach ($rows as $r) { if ($r['enabled']) $on++; $hits += (int) $r['hits']; }
    return ['bot' => $bot, 'replies' => $rows, 'modes' => waizReplyModes(), 'enabled_count' => $on, 'hits' => $hits,
            'ready' => waizBotToken($bot) !== '', 'webhook_hint' => 'Repair the webhook in Webhook health if replies never fire.'];
}

$fallback = static function (): string {
    foreach (array_keys(waizBotRegistry()) as $slug) if (waizBotToken($slug) !== '') return $slug;
    return 'learnify';
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $bot = (string) ($_GET['bot'] ?? '');
    if (!isset(waizBotRegistry()[$bot])) $bot = $fallback();
    try { dashJson(['success' => true, 'bots' => replyBots()] + replyPayload($bot)); }
    catch (Throwable $e) { error_log('Auto-replies (read): ' . $e->getMessage()); dashJson(['success' => false, 'message' => 'The auto-replies could not be loaded.'], 500); }
}

$in = dashInput();
dashRequireCsrf($in);
$bot = (string) ($in['bot'] ?? '');
$action = (string) ($in['action'] ?? 'save');
try {
    if (!isset(waizBotRegistry()[$bot])) throw new InvalidArgumentException('Choose a configured bot.');

    if ($action === 'try') {
        // The operator types what a member would type and sees which rule wins,
        // before a single message goes out.
        $text = (string) ($in['text'] ?? '');
        $rule = waizReplyMatch($bot, $text);
        dashJson(['success' => true, 'matched' => $rule ? (int) $rule['id'] : 0,
                  'label' => $rule['label'] ?? '', 'title' => $rule['title'] ?? '', 'body' => $rule['body'] ?? '',
                  'message' => $rule ? 'The bot answers with “' . $rule['label'] . '”.' : 'The bot stays silent — nothing matches that message.']);
    }

    if ($action === 'save') {
        $rows = $in['replies'] ?? [];
        if (is_string($rows)) $rows = json_decode($rows, true) ?: [];
        if (!is_array($rows)) $rows = [];
        if (count($rows) > 40) throw new InvalidArgumentException('Up to 40 auto-replies per bot.');
        $out = waizReplySave($bot, $rows);
        dashJson(['success' => true, 'message' => $out['message']] + replyPayload($bot));
    }

    dashJson(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (InvalidArgumentException | DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Auto-replies: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'The auto-replies could not be saved.'], 500);
}

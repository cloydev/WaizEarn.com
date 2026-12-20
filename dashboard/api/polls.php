<?php
declare(strict_types=1);
/**
 * Polls and quizzes — Telegram's native vote, from the dashboard.
 *
 *   GET                 every poll, with live results and the destinations
 *   POST action=save    create or rewrite a draft
 *   POST action=send    publish it
 *   POST action=close   stop it and keep the final numbers
 *   POST action=delete  remove it (and the message, where Telegram allows)
 *
 * Backend: shared/bot-polls.php.
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__, 2) . '/telegram_user_notifications.php';
require_once dirname(__DIR__, 2) . '/shared/bot-polls.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);

function pollSnapshot(string $bot): array
{
    $bots = [];
    foreach (waizBotRegistry() as $slug => $meta) {
        $bots[] = ['slug' => $slug, 'label' => (string) $meta['label'], 'username' => (string) $meta['username'], 'ready' => waizBotToken($slug) !== ''];
    }
    $destinations = [];
    foreach (getBotBroadcastChats($bot) as $c) {
        if (empty($c['active']) || empty($c['can_post'])) continue;
        $destinations[] = ['chat_id' => (int) $c['chat_id'], 'title' => (string) ($c['title'] ?: $c['chat_id']),
                           'username' => (string) ($c['username'] ?? ''), 'chat_type' => (string) ($c['chat_type'] ?? 'group')];
    }
    $reach = 0;
    try { $reach = count(waizTelegramBroadcastRecipients(getDB(), $bot)); } catch (Throwable $e) {}
    return ['bot' => $bot, 'bots' => $bots, 'destinations' => $destinations, 'reach' => $reach, 'polls' => waizPollList($bot)];
}

$fallback = static function (): string {
    foreach (array_keys(waizBotRegistry()) as $slug) if (waizBotToken($slug) !== '') return $slug;
    return 'learnify';
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    $bot = (string) ($_GET['bot'] ?? '');
    if (!isset(waizBotRegistry()[$bot])) $bot = $fallback();
    try { dashJson(['success' => true] + pollSnapshot($bot)); }
    catch (Throwable $e) { error_log('Polls (read): ' . $e->getMessage()); dashJson(['success' => false, 'message' => 'The polls could not be loaded.'], 500); }
}

$in = dashInput();
dashRequireCsrf($in);
$action = (string) ($in['action'] ?? '');
$bot = (string) ($in['bot'] ?? '');
try {
    if (in_array($action, ['save'], true) && !isset(waizBotRegistry()[$bot])) throw new InvalidArgumentException('Choose a configured bot.');
    $id = (int) ($in['id'] ?? 0);
    $decode = static fn(mixed $v): array => is_array($v) ? $v : (json_decode((string) $v, true) ?: []);

    if ($action === 'save') {
        $out = waizPollSave($bot, [
            'id' => $id, 'question' => (string) ($in['question'] ?? ''), 'options' => $decode($in['options'] ?? []),
            'kind' => (string) ($in['kind'] ?? 'regular'), 'correct_option' => (int) ($in['correct_option'] ?? 0),
            'explanation' => (string) ($in['explanation'] ?? ''), 'is_anonymous' => !empty($in['is_anonymous']),
            'allows_multiple' => !empty($in['allows_multiple']), 'open_minutes' => (int) ($in['open_minutes'] ?? 0),
            'target_ids' => $decode($in['target_ids'] ?? []), 'to_subscribers' => !empty($in['to_subscribers']),
        ]);
        dashJson(['success' => true, 'message' => $out['message'], 'id' => $out['id']] + pollSnapshot($out['poll']['bot']));
    }
    if ($action === 'send') {
        $out = waizPollSend($id);
        dashJson(['success' => $out['success'], 'message' => $out['message']] + pollSnapshot($out['poll']['bot']));
    }
    if ($action === 'close') {
        $out = waizPollClose($id);
        dashJson(['success' => true, 'message' => $out['message']] + pollSnapshot($out['poll']['bot']));
    }
    if ($action === 'delete') {
        $row = waizPollGet($id);
        $out = waizPollDelete($id);
        dashJson(['success' => true, 'message' => $out['message']] + pollSnapshot($row['bot']));
    }
    dashJson(['success' => false, 'message' => 'Unknown poll action.'], 400);
} catch (InvalidArgumentException | DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Polls: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'That poll action could not be completed.'], 500);
}

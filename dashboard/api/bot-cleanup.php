<?php
declare(strict_types=1);
/**
 * Bot Broadcast › Chat cleanup (owner, 2026-11-29): for every bot — delete all of its messages in its subscribers' private
 * chats (its updates and replies, and the commands people sent it), and send its /start message to every subscriber.
 * Backend: shared/bot-dm-tools.php.
 *
 *   GET  ?bot=…                   what can be deleted, who gets /start, the latest job of each kind
 *   POST action=start {bot, kind} start a job — kind wipe | start (main admin; the screen asks to type DELETE / confirm)
 *   POST action=step  {job}       carry a running job on while the page is open (the minute scheduler does it otherwise)
 *   POST action=stop  {job}
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/telegram_user_notifications.php';
require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__, 2) . '/shared/bot-subscribers.php';
require_once dirname(__DIR__, 2) . '/shared/bot-dm-tools.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);

/** Every bot of the registry, and whether it has a token (only those can do anything). */
function bcBots(): array
{
    $out = [];
    foreach (waizBotRegistry() as $slug => $row) $out[] = ['slug' => (string) $slug, 'label' => (string) ($row['label'] ?? ucfirst((string) $slug)),
        'username' => function_exists('waizBotUsername') ? (string) waizBotUsername((string) $slug) : '', 'ready' => waizBotToken((string) $slug) !== ''];
    return $out;
}

$fallback = static function (): string { foreach (bcBots() as $b) if ($b['ready']) return $b['slug']; return 'learnify'; };

try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $bot = (string) ($_GET['bot'] ?? '');
        if (!isset(waizBotRegistry()[$bot])) $bot = $fallback();
        dashJson(['success' => true, 'bots' => bcBots(), 'status' => waizDmStatus($bot), 'admin' => function_exists('isMainAdmin') && isMainAdmin()]);
    }
    $in = dashInput();
    dashRequireCsrf($in);
    $action = (string) ($in['action'] ?? '');
    $actor = 'admin:' . (string) ($_SESSION['admin_id'] ?? $_SESSION['user_id'] ?? (function_exists('getDashboardAuthRole') ? getDashboardAuthRole() : 'dashboard'));
    if ($action === 'start' || $action === 'stop') {
        if (!function_exists('isMainAdmin') || !isMainAdmin()) throw new DomainException('Only the main admin can clean the bots’ chats or send /start to everyone.');
    }
    if ($action === 'start') {
        $bot = (string) ($in['bot'] ?? '');
        $kind = (string) ($in['kind'] ?? '');
        if ($kind === 'wipe' && strtoupper(trim((string) ($in['confirm'] ?? ''))) !== 'DELETE') throw new DomainException('Type DELETE to confirm.');
        $job = waizDmJobStart($bot, $kind, $actor);
        // The first part goes at once, so the page shows real progress right away.
        $job = waizDmJobStep((int) $job['id'], 8.0);
        dashJson(['success' => true, 'job' => $job, 'status' => waizDmStatus($bot),
            'message' => $kind === 'wipe' ? 'Deleting the messages — it carries on even if you close this page.' : 'Sending the /start message — it carries on even if you close this page.']);
    }
    if ($action === 'step' || $action === 'stop') {
        $id = (int) ($in['job'] ?? 0);
        if ($id <= 0) throw new InvalidArgumentException('Choose a job.');
        $job = $action === 'stop' ? waizDmJobStop($id) : waizDmJobStep($id, 10.0);
        if (!$job) throw new InvalidArgumentException('That job no longer exists.');
        dashJson(['success' => true, 'job' => $job, 'status' => waizDmStatus((string) $job['bot'])]);
    }
    dashJson(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (InvalidArgumentException | DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Chat cleanup (dashboard): ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'Chat cleanup could not be loaded — ' . mb_substr($e->getMessage(), 0, 160)], 500);
}

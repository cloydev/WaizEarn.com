<?php
declare(strict_types=1);
/**
 * Bot insights — what the bots actually did (2026-09-23).
 *
 * Every number here is read from what the bots already record: who pressed
 * Start and when, what was delivered or refused, which auto-reply answered how
 * often, which automatic update reached how many. Nothing is estimated, and
 * nothing new is written, so opening this page cannot change anything.
 *
 *   GET ?bot=learnify&days=14
 */
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
require_once dirname(__DIR__, 2) . '/telegram_user_notifications.php';
require_once dirname(__DIR__, 2) . '/shared/bot-replies.php';
require_once dirname(__DIR__, 2) . '/shared/bot-autopilot.php';

if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);

$bot = (string) ($_GET['bot'] ?? '');
if (!isset(waizBotRegistry()[$bot])) {
    $bot = 'learnify';
    foreach (array_keys(waizBotRegistry()) as $slug) if (waizBotToken($slug) !== '') { $bot = $slug; break; }
}
$days = max(7, min(60, (int) ($_GET['days'] ?? 14)));

try {
    $db = getDB();
    ensureTelegramBotSubscribersSchema($db);
    waizEnsureTelegramUserNotificationSchema($db);

    $one = static function (string $sql, array $args) use ($db): int {
        try { $q = $db->prepare($sql); $q->execute($args); return (int) $q->fetchColumn(); }
        catch (Throwable $e) { error_log('Bot insights: ' . $e->getMessage()); return 0; }
    };

    $subs = [
        'total'   => $one('SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE bot = ?', [$bot]),
        'active'  => $one('SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE bot = ? AND active = 1', [$bot]),
        'blocked' => $one('SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE bot = ? AND active = 0', [$bot]),
        'new_7'   => $one('SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE bot = ? AND started_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)', [$bot]),
        'lost_7'  => $one('SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE bot = ? AND blocked_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)', [$bot]),
    ];
    // Everyone this bot may message privately, which is more than its
    // subscribers for a bot the players sign in through.
    $reach = 0;
    try { $reach = count(waizTelegramBroadcastRecipients($db, $bot)); } catch (Throwable $e) {}

    /* One row per day, zero-filled, so the chart has no gaps where nothing
       happened — a missing day reads as missing data, not as a quiet day. */
    $series = [];
    for ($i = $days - 1; $i >= 0; $i--) $series[date('Y-m-d', strtotime("-$i day"))] = ['joined' => 0, 'left' => 0, 'sent' => 0, 'failed' => 0];
    $fill = static function (string $sql, string $key) use ($db, $bot, $days, &$series): void {
        try {
            $q = $db->prepare($sql);
            $q->execute([$bot, $days]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $d = (string) $r['d'];
                if (isset($series[$d])) $series[$d][$key] = (int) $r['n'];
            }
        } catch (Throwable $e) { error_log('Bot insights (' . $key . '): ' . $e->getMessage()); }
    };
    $fill('SELECT DATE(started_at) d, COUNT(*) n FROM waiz_telegram_bot_subscribers WHERE bot = ? AND started_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY) GROUP BY d', 'joined');
    $fill('SELECT DATE(blocked_at) d, COUNT(*) n FROM waiz_telegram_bot_subscribers WHERE bot = ? AND blocked_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY) GROUP BY d', 'left');
    $fill("SELECT DATE(sent_at) d, COUNT(*) n FROM waiz_telegram_user_notifications WHERE bot = ? AND status='sent' AND sent_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY) GROUP BY d", 'sent');
    $fill("SELECT DATE(updated_at) d, COUNT(*) n FROM waiz_telegram_user_notifications WHERE bot = ? AND status='failed' AND updated_at >= DATE_SUB(CURDATE(), INTERVAL ? DAY) GROUP BY d", 'failed');
    $chart = [];
    foreach ($series as $d => $row) $chart[] = ['date' => $d] + $row;

    $messages = [
        'sent_7'    => $one("SELECT COUNT(*) FROM waiz_telegram_user_notifications WHERE bot = ? AND status='sent' AND sent_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$bot]),
        'failed_7'  => $one("SELECT COUNT(*) FROM waiz_telegram_user_notifications WHERE bot = ? AND status='failed' AND updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$bot]),
        'waiting'   => $one("SELECT COUNT(*) FROM waiz_telegram_user_notifications WHERE bot = ? AND status='pending'", [$bot]),
    ];

    // What answered, and what went out by itself.
    $replies = [];
    foreach (waizReplyList($bot) as $r) {
        if (!$r['hits']) continue;
        $replies[] = ['label' => $r['label'], 'hits' => $r['hits'], 'last_hit_at' => $r['last_hit_at'], 'last_text' => $r['last_text'], 'enabled' => $r['enabled']];
    }
    usort($replies, static fn(array $a, array $b): int => $b['hits'] <=> $a['hits']);
    $auto = [];
    foreach (waizAutoRows($bot) as $r) {
        if (!$r['enabled'] && !$r['last_count']) continue;
        $auto[] = ['label' => $r['label'], 'enabled' => $r['enabled'], 'when' => $r['when'], 'last_count' => $r['last_count'], 'last_fired_at' => $r['last_fired_at']];
    }

    $bots = [];
    foreach (waizBotRegistry() as $slug => $meta) {
        $bots[] = ['slug' => $slug, 'label' => (string) $meta['label'], 'username' => (string) $meta['username'], 'ready' => waizBotToken($slug) !== ''];
    }

    dashJson([
        'success' => true, 'bot' => $bot, 'bots' => $bots, 'days' => $days,
        'subscribers' => $subs, 'reach' => $reach, 'messages' => $messages,
        'chart' => $chart, 'replies' => array_slice($replies, 0, 8), 'auto' => $auto,
    ]);
} catch (Throwable $e) {
    error_log('Bot insights: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'The insights could not be loaded.'], 500);
}

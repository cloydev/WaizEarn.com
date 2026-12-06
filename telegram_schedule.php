<?php
declare(strict_types=1);

// Cron-safe Telegram announcement worker. Schedule this URL every minute:
// https://your-domain/telegram_schedule.php?key=YOUR_WEBHOOK_SECRET
// It is deliberately separate from the dashboard so announcements still send
// when nobody is logged in to the admin panel.
date_default_timezone_set('Asia/Manila');
ignore_user_abort(true);
@set_time_limit(55);
$scheduleStart = microtime(true);
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/learnify/protected/config.local.php';
require_once __DIR__ . '/learnify/bot_functions.php';

$key = (string)($_GET['key'] ?? '');
if (PHP_SAPI !== 'cli' && (!defined('WAIZ_TG_WEBHOOK_SECRET') || $key === '' || !hash_equals((string)WAIZ_TG_WEBHOOK_SECRET, $key))) {
    http_response_code(404); exit;
}
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
require_once __DIR__ . '/telegram_user_notifications.php';
$siblingFeedback=['paldearn'=>0,'hearnify'=>0];
$paldReceipts=[];
try{require_once __DIR__.'/paldearn/bootstrap.php';\PaldEarn\Schema::ensure();$paldReceipts=\PaldEarn\BotService::flush(10);}catch(Throwable $e){error_log('PaldEarn receipt worker: '.$e->getMessage());}
$hearnifyStreak=['warnings_queued'=>0,'balances_reset'=>0];
try{require_once __DIR__.'/paldearn/functions.php';$siblingFeedback['paldearn']=companyFeedbackSweep(peDB(),'pe','PaldEarn');}catch(Throwable $e){error_log('PaldEarn feedback sweep: '.$e->getMessage());}
try{
    require_once __DIR__.'/hearnify/bootstrap.php';
    if(hfHasDatabase()){
        $siblingFeedback['hearnify']=companyFeedbackSweep(getHearnifyDB(),'hf','Hearnify');
        // Per-user absence lifecycle. Both operations are idempotent, so the
        // minute pulse can safely retry after a timeout without duplicate DMs
        // or a second debit of the same streak balance.
        $hearnifyStreak['warnings_queued']=StreakService::absenceWarnDue(200);
        $hearnifyStreak['balances_reset']=StreakService::absenceResetDue(500);
        // Payout line: move every request the payout fund now covers to review, first come first served.
        $hearnifyStreak['queue_released']=QueueService::sweep(100);
    }
}catch(Throwable $e){error_log('Hearnify scheduled maintenance: '.$e->getMessage());}
echo json_encode([
    'support_closed' => supportAutoCloseInactive(getDB()),
    'app_feedback_closed' => $siblingFeedback,
    'paldearn_receipts' => $paldReceipts,
    'hearnify_streak' => $hearnifyStreak,
    'payout_receipts' => (static function():array{try{require_once __DIR__.'/shared/payout-receipt-outbox.php';return waizFlushReceiptOutbox(getDB(),10);}catch(Throwable $e){error_log('Payout receipt worker: '.$e->getMessage());return ['sent'=>0,'retry'=>0];}})(),
    // Waiz Link Studio (2026-11-15): link pages scheduled to publish at a set time (lease-locked, idempotent).
    'link_pages_scheduled' => (static function (): array {
        try { if (!is_file(__DIR__ . '/apps/lib/store.php')) return []; require_once __DIR__ . '/apps/lib/store.php'; return wlRunScheduled(5); }
        catch (Throwable $e) { error_log('Link Studio scheduled publish: ' . $e->getMessage()); return []; }
    })(),
    // TON payouts the system wallet sends (2026-11-13): one sender pass (Live wallet only; Pald Earn's lock keeps it to one
    // runner), then every app settles — Learnify paid / returned, Hearnify synced, Pald Earn settled.
    'ton_payouts' => (static function (): array {
        try { require_once __DIR__ . '/shared/ton-payouts.php'; return waizTonWorker(); }
        catch (Throwable $e) { error_log('TON payouts worker: ' . $e->getMessage()); return []; }
    })(),
    // Economy v3 (owner, 2026-11-30: rewards and ad value that fit "3,000 ads ≈ $1"): the one-time safe amounts and the
    // stored ad value, applied even before anyone opens an app. Each step runs once per database and is a cheap read after.
    'economy_v3' => (static function (): array {
        $done = [];
        try { require_once __DIR__ . '/shared/reward-defaults.php'; waizRewardDefaultsLearnify(); require_once __DIR__ . '/shared/learnify-rankings.php'; wlrWatchValue(true); $done[] = 'learnify'; }
        catch (Throwable $e) { error_log('Economy v3 Learnify: ' . $e->getMessage()); }
        try { if (function_exists('hfHasDatabase') && hfHasDatabase() && class_exists('PulseService')) { hfSettings(); PulseService::watchValue(); $done[] = 'hearnify'; } }
        catch (Throwable $e) { error_log('Economy v3 Hearnify: ' . $e->getMessage()); }
        try { if (class_exists('\PaldEarn\BudgetService')) { \PaldEarn\BudgetService::watchValue(); $done[] = 'paldearn'; } }
        catch (Throwable $e) { error_log('Economy v3 Pald Earn: ' . $e->getMessage()); }
        return $done;
    })(),
    'announcements' => processTelegramScheduledAnnouncements(20),
    'user_broadcasts' => waizProcessTelegramUserBroadcasts(5),
    // PaldEarn uses a separate app database from the shared subscriber queue.
    // Drain its due bot broadcasts here even when nobody has the dashboard open.
    'pald_bot_broadcasts' => (static function (): array {
        try {
            require_once __DIR__ . '/dashboard/services/BotManagementService.php';
            return BotManagementService::drainPaldBroadcasts(max(5.0, min(25.0, 35.0 - (microtime(true) - $GLOBALS['scheduleStart']))));
        } catch (Throwable $e) { error_log('PaldEarn bot broadcasts worker: ' . $e->getMessage()); return ['sent'=>0,'pending'=>0,'error'=>$e->getMessage()]; }
    })(),
    'automatic_reminders' => waizProcessAutomaticReminders(),
    // Only /tutorial (owner, 2026-11-25): switches every bot and group to /tutorial once, then publishes the menus.
    'tutorial_only' => (static function (): array {
        try { require_once __DIR__ . '/shared/bot-tutorial-commands.php'; return waizBotsTutorialOnlyMigrate(); }
        catch (Throwable $e) { error_log('Only /tutorial switch: ' . $e->getMessage()); return ['error' => 'failed']; }
    })(),
    // WAIZEARN CHAT topics (owner, 2026-11-26): close General for members once and publish /groupchats in the menus
    // (shared/bot-main-chat.php; each step retried hourly until Telegram confirms, then never again).
    'main_chat_topics' => (static function (): array {
        try { require_once __DIR__ . '/shared/bot-main-chat.php'; return waizMainChatSetup(); }
        catch (Throwable $e) { error_log('WAIZEARN CHAT topics setup: ' . $e->getMessage()); return ['error' => 'failed']; }
    })(),
    // Join to continue (2026-11-26): SlumberLoot's card shows the channel's own Telegram picture (saved once).
    'partner_logos' => (static function (): array {
        try { require_once __DIR__ . '/shared/social-membership.php'; return WaizSocial::refreshPartnerLogos(); }
        catch (Throwable $e) { error_log('Partner logos: ' . $e->getMessage()); return ['error' => 'failed']; }
    })(),
    // Promoters (owner, 2026-11-24: friends who open an app from an agent link must be recorded and their watched ads
    // must earn for the agent). Its worker only ran after Promoters-app requests, so with little Promoters traffic the
    // invites, friends' ad counts and the daily agent settlement waited. One bounded pass a minute here (it holds its own
    // GET_LOCK, so a pass already running elsewhere is skipped).
    // Receipts + account-recovery codes (owner, 2026-11-28): the transactional outbox (shared/account-mail.php). The apps
    // ask /mail-tx.php to send at once; this sends whatever is still waiting (its own GET_LOCK, before the campaigns).
    'email_tx' => (static function (): array {
        try {
            $left = 36.0 - (microtime(true) - $GLOBALS['scheduleStart']);
            if ($left < 3.0) return ['skipped' => 'no time left'];
            require_once __DIR__ . '/shared/account-mail.php';
            return wzrMailFlush(10, min(10.0, $left));
        } catch (Throwable $e) { error_log('Email tx worker: ' . $e->getMessage()); return ['error' => 'failed']; }
    })(),
    // Email Broadcast (owner, 2026-11-26): Announcements › Email campaigns go out a few at a time within the dashboard's
    // per-minute and per-day limits (shared/email-broadcast.php; GET_LOCK, so this and the open dashboard never overlap).
    'email_broadcast' => (static function (): array {
        try {
            $left = 38.0 - (microtime(true) - $GLOBALS['scheduleStart']);
            if ($left < 4.0) return ['skipped' => 'no time left'];
            require_once __DIR__ . '/shared/email-broadcast.php';
            return waizEmailWorkerTick(min(18.0, $left));
        } catch (Throwable $e) { error_log('Email broadcast worker: ' . $e->getMessage()); return ['error' => 'failed']; }
    })(),
    'promoters_worker' => (static function (): array {
        try {
            if (!is_file(__DIR__ . '/promoters/bootstrap.php')) return [];
            require_once __DIR__ . '/promoters/bootstrap.php';
            $left = 40.0 - (microtime(true) - $GLOBALS['scheduleStart']);
            return $left < 6.0 ? ['skipped' => 'no time left'] : (array) \Waiz\Promoters\App\Worker::tick(min(12.0, $left - 4.0));
        } catch (Throwable $e) { error_log('Promoters worker (scheduler): ' . $e->getMessage()); return ['error' => 'failed']; }
    })(),
    // Members the retired forward ban removed (or the bot muted) get the group
    // back, 20 a minute until every one is done (2026-11-06).
    'moderation_restore' => (static function (): array {
        try { require_once __DIR__ . '/shared/bot-moderation.php'; return waizModerationRestoreBatch(20); }
        catch (Throwable $e) { error_log('moderation restore: ' . $e->getMessage()); return []; }
    })(),
    // Wipe all messages (owner, 2026-11-26): a wipe started in Dashboard › Groups & channels finishes here when the page
    // was closed (shared/bot-group-wipe.php; one GET_LOCK per chat, so this and the open dashboard never overlap).
    'group_wipes' => (static function (): array {
        try {
            $left = 42.0 - (microtime(true) - $GLOBALS['scheduleStart']);
            if ($left < 5.0) return ['skipped' => 'no time left'];
            require_once __DIR__ . '/shared/bot-group-wipe.php';
            return waizGroupWipeWorker(min(15.0, $left - 2.0));
        } catch (Throwable $e) { error_log('Group wipe worker: ' . $e->getMessage()); return ['error' => 'failed']; }
    })(),
    // Chat cleanup (owner, 2026-11-29): "Delete all messages" / "Send the /start message" started in Bot Broadcast › Chat
    // cleanup carry on here when the page was closed (shared/bot-dm-tools.php; one runner per job). The private-message
    // log forgets what Telegram no longer lets a bot delete (older than 48 hours, kept 3 days).
    'dm_jobs' => (static function (): array {
        try {
            require_once __DIR__ . '/shared/bot-dm-tools.php';
            $left = 40.0 - (microtime(true) - $GLOBALS['scheduleStart']);
            if ($left < 4.0) { $db = waizDmDb(); if ($db) waizDmSchema($db); return ['skipped' => 'no time left']; }
            return waizDmWorker(min(12.0, $left - 2.0));
        } catch (Throwable $e) { error_log('Chat cleanup worker: ' . $e->getMessage()); return ['error' => 'failed']; }
    })(),
    // Welcome greetings the operator asked to be cleared again after a while.
    'group_sweeps' => (static function (): int {
        try { require_once __DIR__ . '/shared/bot-groups.php'; return waizGroupSweep(50); }
        catch (Throwable $e) { error_log('group sweep: ' . $e->getMessage()); return 0; }
    })(),
    // Subscriber messages: keep delivering for the time this run has left (every bot in turn) instead of a fixed 50 a
    // minute, which left big broadcasts waiting for hours (2026-11-14).
    'user_notifications' => waizDrainTelegramUserNotifications(max(8.0, 45.0 - (microtime(true) - $scheduleStart))),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

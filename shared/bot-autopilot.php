<?php
/**
 * Bot Autopilot — automatic updates for EVERY bot (2026-09-23).
 *
 * Until now only @learnifyapp_bot could send automatic event messages, from a
 * flat key/value table. Every bot now has its own events:
 *
 *   learnify  Weekly Ranking start / last day / ended, Weekly Invite Ranking start /
 *             last day / ended, Wednesday Exam, BrainPass full
 *   hearnify  Pulse week start / final hour / ended, inactivity reminder (the
 *             Listening Chart and Invite League were retired; their updates
 *             stop by themselves — see waizAutoRows)
 *   paldearn  Weekly ranking start / last day / ended
 *   tracearn  Weekly ranking start / last day / ended
 *   any bot   custom updates the operator adds (daily, chosen weekdays, or a
 *             day of the month)
 *
 * An "ended · results" event (2026-09-24) quotes the period that just closed:
 * {period}, {top3} (names masked — everyone reads it) and {final_line}, the
 * member's own final place (waizAutoResults / waizAutoContextFor).
 *
 * One row per (bot, event): switch, time, title, message, image, buttons.
 * The worker queues them into the normal notification queue, so delivery,
 * retries and the "blocked" handling are the ones already proven.
 *
 * Firing is a DUE WINDOW, not an exact minute (a late cron still sends), and
 * the queue key carries the period, so an event goes out once per period:
 *   auto_<bot>_<event>_<period>
 */
require_once __DIR__ . '/public-names.php';
require_once __DIR__ . '/bot-notification-policy.php';
require_once __DIR__ . '/live-media.php';   // {date} · {week} · live ranking pictures (2026-11-29)

/* The Sunday ranking pictures' message. The first wording (2026-11-29 morning) had no week; a saved update still holding
   exactly that wording takes this one once (waizAutoMigrateGroupsOnly). */
if (!defined('WAIZ_AUTO_TRAFFIC_BODY')) define('WAIZ_AUTO_TRAFFIC_BODY', "📊 How busy were our apps last week? Every ranking pool and reward is paid from the ads watched in Learnify, Hearnify and Pald Earn — a busy week fills the pools, a quiet week makes them smaller.\n\n💜 Invite your friends: new players make this week bigger for everyone.");
if (!defined('WAIZ_AUTO_RANK_BODY')) define('WAIZ_AUTO_RANK_BODY',"📅 Ranking week: {week}\n\nToday is the last day of this week’s rankings in Pald Earn, Learnify and Hearnify. Climb to #1 before 11:59 PM tonight (Manila) — play now!");
if (!defined('WAIZ_AUTO_RANK_BODY_V1')) define('WAIZ_AUTO_RANK_BODY_V1', "Today is the last day of this week’s rankings in Pald Earn, Learnify and Hearnify. Climb to #1 before 11:59 PM tonight (Manila) — play now!");

if (!function_exists('waizAutoCatalog')) {

    /** Every app event a bot can send by itself, with its fixed schedule. */
    function waizAutoCatalog(): array
    {
        return [
            'learnify' => [
                'weekly_start'  => ['label' => 'Weekly Ranking starts', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '07:00', 'when' => 'Monday',
                    'title' => 'Weekly Ranking starts today', 'body' => "Participate by answering quizzes correctly. Your own correct answers from Monday through Sunday decide your rank.\n\n{season}"],
                'weekly_last'   => ['label' => 'Weekly Ranking · final hour', 'icon' => 'clock', 'kind' => 'weekly', 'weekdays' => '7', 'time' => '23:00', 'when' => 'Sunday · final hour',
                    'title' => 'Weekly Ranking · last day', 'body' => 'The Weekly Ranking closes tonight. Open Learnify now and add your final correct answers before the board freezes.'],
                'monthly_start' => ['label' => 'Weekly Invite Ranking starts', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '07:00', 'when' => 'Monday',
                    'title' => 'Weekly Invite Ranking starts today', 'body' => "Hi {username}! Invite new friends this week. Their correct answers build your Weekly Invite Ranking score.\n\nTop rewards in your currency:\n{rewards}"],
                'monthly_last'  => ['label' => 'Weekly Invite Ranking · final hour', 'icon' => 'clock', 'kind' => 'weekly', 'weekdays' => '7', 'time' => '23:00', 'when' => 'Sunday · final hour',
                    'title' => 'Weekly Invite Ranking · last day', 'body' => "{username}, the Weekly Invite Ranking closes tonight. Last chance to climb.\n\nTop rewards in your currency:\n{rewards}"],
                'exam'          => ['label' => 'Wednesday Exam', 'icon' => 'exam', 'kind' => 'weekly', 'weekdays' => '3', 'time' => '07:00', 'when' => 'Wednesday',
                    'title' => 'Wednesday Exam', 'body' => "Today's exam has two batches: Batch 1 starts at 12:00 PM; Batch 2 joins from 1:00 PM and starts at 7:30 PM (Philippine time).\n\n{season}"],
                'brainpass'     => ['label' => 'BrainPass full', 'icon' => 'bolt', 'kind' => 'condition', 'when' => 'Once per recharge',
                    'title' => 'BrainPass is full', 'body' => '{username}, your BrainPass energy is full. Open Learnify now and use it before the next recharge is wasted.'],
                'weekly_results'  => ['label' => 'Weekly Ranking ended · results', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '06:30', 'when' => 'Monday, after the close', 'results' => 'weekly',
                    'title' => '🏁 Weekly Ranking results', 'body' => "The Weekly Ranking of {period} has closed.\n\nTop 3:\n{top3}\n\n{final_line}"],
                'monthly_results' => ['label' => 'Weekly Invite Ranking ended · results', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '06:30', 'when' => 'Monday, after the close', 'results' => 'monthly',
                    'title' => '🏁 Weekly Invite Ranking results', 'body' => "The Weekly Invite Ranking of {period} has closed.\n\nTop 3:\n{top3}\n\n{final_line}"],
            ],
            'hearnify' => [
                'pulse_start'   => ['label' => 'Pulse week opens', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '08:00', 'when' => 'Monday',
                    'title' => '🎵 A new Pulse week starts now', 'body' => "Hi {username}! 60 seconds, tap the beat — your best runs this week decide the board.\n\nTop prizes:\n{prizes}"],
                'pulse_last'    => ['label' => 'Pulse week · final hour', 'icon' => 'clock', 'kind' => 'weekly', 'weekdays' => '7', 'time' => '23:00', 'when' => 'Sunday · final hour',
                    'title' => '⌛ The Pulse board closes tonight', 'body' => "{username}, you are #{rank} with {score} points. A few more runs can still move you up."],
                'daily_listen'  => ['label' => 'Inactive listener reminder', 'icon' => 'bell', 'kind' => 'daily', 'time' => '18:00', 'when' => 'After 3 days away · once until they return',
                    'title' => '🎵 Your daily rewards are waiting', 'body' => "{username}, open Hearnify and claim today's listening rewards — your Listening Tour chests are waiting too."],
                'pulse_results' => ['label' => 'Pulse week ended · results', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '07:30', 'when' => 'Monday, after the close', 'results' => 'weekly',
                    'title' => '🏁 Pulse week results', 'body' => "The Pulse week of {period} has closed.\n\nTop 3:\n{top3}\n\n{final_line}"],
            ],
            'paldearn' => [
                'week_start'    => ['label' => 'Weekly ranking starts', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '08:00', 'when' => 'Monday',
                    'title' => 'New weekly ranking starts today', 'body' => "Hi {username}! A fresh week, a fresh board. Play today and take an early lead.\n\nTop prizes:\n{prizes}"],
                'week_last'     => ['label' => 'Weekly ranking · final hour', 'icon' => 'clock', 'kind' => 'weekly', 'weekdays' => '7', 'time' => '23:00', 'when' => 'Sunday · final hour',
                    'title' => 'Weekly ranking closes tonight', 'body' => '{username}, the week ends tonight. Your place right now is #{rank} with {score} points.'],
                'week_results'  => ['label' => 'Weekly ranking ended · results', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '07:30', 'when' => 'Monday, after the close', 'results' => 'weekly',
                    'title' => '🏁 Last week’s winners', 'body' => "The weekly ranking of {period} has closed.\n\nTop 3:\n{top3}\n\n{final_line}"],
            ],
            'tracearn' => [
                'week_start'    => ['label' => 'Weekly ranking starts', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '08:00', 'when' => 'Monday',
                    'title' => 'A new week of routes begins', 'body' => "Hi {username}! The weekly board resets today. Trace your first route and start climbing."],
                'week_last'     => ['label' => 'Weekly ranking · final hour', 'icon' => 'clock', 'kind' => 'weekly', 'weekdays' => '7', 'time' => '23:00', 'when' => 'Sunday · final hour',
                    'title' => 'Last day of the weekly board', 'body' => '{username}, the board freezes tonight. You are #{rank} with {routes} routes.'],
                'week_results'  => ['label' => 'Weekly ranking ended · results', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '07:30', 'when' => 'Monday, after the close', 'results' => 'weekly',
                    'title' => '🏁 The weekly board is final', 'body' => "The weekly board of {period} has closed.\n\nTop 3:\n{top3}\n\n{final_line}"],
            ],
            'promoters' => [
                'creator_reminder' => ['label' => 'Weekly promoter reminder', 'icon' => 'bell', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '08:00', 'when' => 'Monday',
                    'title' => 'Clips + invites = income', 'body' => "{username}, post a TikTok clip about Waiz Earn and share your invite link this week.\n🎬 \$1 per 5,000 views\n👥 Agents earn from every 1,000 ads their friends watch — even while asleep."],
            ],
            // Sunday ranking pictures (owner, 2026-11-29): three 4:3 pictures — Pald Earn (Global), Learnify, Hearnify, each
            // the face of its ranking page (top 3, places 4–30, photos, masked names, scores, prizes) — drawn the moment the
            // update goes out (shared/rank-images.php) and kept as its media; in the groups & channels only, not subscribers.
            'company' => [
                'rank_pictures' => ['label' => 'Sunday ranking pictures', 'icon' => 'trophy', 'kind' => 'weekly', 'weekdays' => '7', 'time' => '09:00', 'when' => 'Sunday morning · 3 pictures made automatically',
                    'images' => 'rankings', 'subscribers' => false,
                    // {week} = "Nov 23 to Nov 29" (owner, 2026-11-29: "it should show in description 'Aug 20 to Aug 27'").
                    'title' => 'Hurry up, Get the top 1', 'body' => WAIZ_AUTO_RANK_BODY,
                    'buttons' => [['type' => 'ranking', 'text' => '🏆 Open Rank', 'url' => '', 'target_app' => 'company']]],
                // Weekly traffic report (owner, 2026-12-08: "every week, post a image of traffic … so that user can see why
                // the earning too low or sometime big"): one picture of LAST week (shared/traffic-report.php) every Monday,
                // drawn when it goes out; in the company bot's groups & channels only.
                'traffic_report' => ['label' => 'Weekly traffic report', 'icon' => 'chart', 'kind' => 'weekly', 'weekdays' => '1', 'time' => '10:00', 'when' => 'Monday morning · 1 picture made automatically',
                    'images' => 'traffic', 'subscribers' => false,
                    'title' => '📊 Last week on Waiz Earn', 'body' => WAIZ_AUTO_TRAFFIC_BODY,
                    'buttons' => [['type' => 'ranking', 'text' => '🏆 Open Rank', 'url' => '', 'target_app' => 'company']]],
            ],
        ];
    }

    /** Tokens this bot understands, for the dashboard palette and the preview. */
    function waizAutoTokens(string $bot): array
    {
        $common = [
            '{username}'  => "The member's name",
            '{app}'       => 'The app label (Learnify, Hearnify…)',
            '{date}'      => 'The day it goes out — e.g. Aug 17, 2026',
            '{week}'      => 'This week, Monday to Sunday — e.g. Nov 23 to Nov 29',
            '{days_left}' => 'Days left in the current period',
        ];
        $extra = [
            'learnify' => ['{season}' => "This week's Season Task requirements", '{rewards}' => 'Top 1–3 Weekly Invite prizes in their currency',
                           '{prize1}' => 'Top 1 Weekly Invite prize', '{prize2}' => 'Top 2 Weekly Invite prize', '{prize3}' => 'Top 3 Weekly Invite prize'],
            'hearnify' => ['{prizes}' => 'Top 3 Solo prizes this week', '{rank}' => 'Their Pulse place right now', '{score}' => 'Their Pulse score this week', '{participants}' => 'How many are on the board'],
            'paldearn' => ['{prizes}' => 'Top 3 weekly prizes', '{rank}' => 'Their place right now', '{score}' => 'Their score this week'],
            'tracearn' => ['{rank}' => 'Their place right now', '{routes}' => 'Their routes this week'],
        ];
        // "Ended · results" events: the period that just closed.
        $results = $bot === 'company' ? [] : [
            '{period}'     => 'The period that just closed (results events)',
            '{top3}'       => 'Top 3 of that period, names masked (results events)',
            '{final_line}' => 'Their own final place, or a fresh-start line (results events)',
        ];
        return $common + ($extra[$bot] ?? []) + $results;
    }

    /**
     * The period that just CLOSED, for an "ended · results" event: its label,
     * the top three (names masked — this goes to everyone) and every member's
     * own final place keyed by Telegram id. Read from the frozen standings where
     * the app freezes them, so the message matches the board members saw.
     *
     * @return array{period:string, top:list<array{name:string,value:int}>, finals:array<int,array{rank:int,value:int}>, unit:string}
     */
    function waizAutoResults(string $bot, string $board, DateTimeImmutable $now): array
    {
        $out = ['period' => '', 'top' => [], 'finals' => [], 'unit' => 'points'];
        $weekAgo = $now->modify('-7 days');
        $lastMonth = $now->modify('first day of last month');
        /** @var array<int,array{uid:int,name:string,value:int}> $rows ordered best first */
        $rows = [];
        try {
            if ($bot === 'learnify' && function_exists('wlrWeek')) {
                $db = getDB();
                $p = $board === 'monthly' ? wlrMonth($weekAgo) : wlrWeek($weekAgo);
                $entries = wlrFrozenEntries($db, $p['board'], $p['key']) ?: wlrEntries($db, $p);
                foreach ($entries as $e) $rows[] = ['uid' => (int) $e['user_id'], 'name' => (string) $e['username'], 'value' => (int) $e['score']];
                $out['period'] = $p['label'];
                $out['unit'] = $board === 'monthly' ? 'friends’ correct answers' : 'correct answers';
                $ids = array_values(array_filter(array_column($rows, 'uid')));
                $tg = [];
                if ($ids) {
                    $q = $db->prepare('SELECT id, COALESCE(NULLIF(telegram_id,0), tg_user_id, 0) FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
                    $q->execute($ids);
                    $tg = $q->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
                }
                foreach ($rows as &$r) $r['tg'] = (int) ($tg[$r['uid']] ?? 0);
                unset($r);
            } elseif ($bot === 'hearnify' && function_exists('hfHasDatabase') && hfHasDatabase() && class_exists('PulseService')) {
                // The Pulse Solo week, frozen when it settled (bots included,
                // names already masked) — the same list the app showed.
                $db = getHearnifyDB();
                $p = PulseService::period('weekly', $weekAgo);
                if (class_exists('RankingService')) RankingService::settleDue();
                $q = $db->prepare("SELECT standings_json FROM hf_rank_periods WHERE board = ? AND period_key = ? AND status = 'settled'");
                $q->execute([$p['board'], $p['key']]);
                $frozen = json_decode((string) ($q->fetchColumn() ?: '[]'), true) ?: [];
                if (!$frozen) foreach (PulseService::standings($db, $p['start_at'], $p['end_at'], 'weekly') as $e) $frozen[] = ['uid' => $e['bot'] ? 0 : $e['user_id'], 'name' => $e['name'], 'score' => $e['score']];
                foreach ($frozen as $e) $rows[] = ['uid' => (int) ($e['uid'] ?? 0), 'name' => (string) ($e['name'] ?? ''), 'value' => (int) ($e['score'] ?? 0)];
                $out['unit'] = 'points';
                $out['period'] = $p['label'];
                $ids = array_values(array_filter(array_column($rows, 'uid'), static fn($x) => $x > 0));
                $tg = [];
                if ($ids) {
                    $q = $db->prepare('SELECT id, telegram_id FROM hf_users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
                    $q->execute($ids);
                    $tg = $q->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
                }
                foreach ($rows as &$r) $r['tg'] = (int) ($tg[$r['uid']] ?? 0);
                unset($r);
            } elseif ($bot === 'paldearn' && function_exists('peDB')) {
                $db = peDB();
                $week = peWeekMonday($weekAgo);
                /* Settlement copies the top 30 into pe_season_winners — the only
                   record of last week a new week's play cannot overwrite. It is
                   lazy and idempotent, so settle first: an update sent before the
                   first player opened the app would otherwise report nobody. */
                // settleDue() is Pald Earn's own lock-guarded, idempotent settlement (its worker runs it every minute).
                // This called finalizeLastWeek(), which does not exist, so the results update never settled first (2026-11-25).
                if (class_exists('\\PaldEarn\\RankingService')) { try { \PaldEarn\RankingService::settleDue(); } catch (Throwable $e) { error_log('Bot autopilot: PaldEarn settle — ' . $e->getMessage()); } }
                $q = $db->prepare('SELECT w.user_id, w.username, w.score, u.tg_id FROM pe_season_winners w LEFT JOIN pe_users u ON u.id = w.user_id WHERE w.week = ? ORDER BY w.rank_pos');
                $q->execute([$week]);
                foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $e) $rows[] = ['uid' => (int) $e['user_id'], 'name' => (string) $e['username'], 'value' => (int) $e['score'], 'tg' => (int) ($e['tg_id'] ?? 0)];
                $start = new DateTimeImmutable($week, new DateTimeZone('Asia/Manila'));
                $out['period'] = $start->format('M j') . ' – ' . $start->modify('+6 days')->format('M j');
                $out['unit'] = 'points';
            } elseif ($bot === 'tracearn') {
                if (!is_file(dirname(__DIR__) . '/tracearn/bootstrap.php')) throw new RuntimeException('Tracearn is not installed on this server.'); /* removed folder: a catchable error, not a fatal require */
                require_once dirname(__DIR__) . '/tracearn/bootstrap.php';
                $week = $weekAgo->modify('monday this week')->format('Y-m-d');
                foreach (\Tracearn\RankingService::board($week) as $e) $rows[] = ['uid' => (int) $e['user_id'], 'name' => (string) ($e['name'] ?? $e['username'] ?? ''), 'value' => (int) $e['routes']];
                $ids = array_values(array_filter(array_column($rows, 'uid')));
                $tg = [];
                if ($ids) foreach (\Tracearn\DB::all('SELECT id, telegram_id FROM tr_users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $u) $tg[(int) $u['id']] = (int) $u['telegram_id'];
                foreach ($rows as &$r) $r['tg'] = (int) ($tg[$r['uid']] ?? 0);
                unset($r);
                $start = new DateTimeImmutable($week, new DateTimeZone('Asia/Manila'));
                $out['period'] = $start->format('M j') . ' – ' . $start->modify('+6 days')->format('M j');
                $out['unit'] = 'routes';
            }
        } catch (Throwable $e) {
            error_log('Bot autopilot results (' . $bot . '/' . $board . '): ' . $e->getMessage());
        }
        foreach ($rows as $i => $r) {
            // Everyone reads the top three, so the names are masked — always.
            if ($i < 3) $out['top'][] = ['name' => waizMaskPublicName($r['name'] ?: 'player'), 'value' => (int) $r['value']];
            if (!empty($r['tg']) && (int) $r['tg'] > 0 && !isset($out['finals'][(int) $r['tg']])) $out['finals'][(int) $r['tg']] = ['rank' => $i + 1, 'value' => (int) $r['value']];
        }
        return $out;
    }

    /**
     * The context one row renders with: the running period's numbers, plus —
     * for an "ended · results" event — the period that just closed.
     */
    function waizAutoContextFor(string $bot, array $row, ?DateTimeImmutable $at = null, ?array $base = null): array
    {
        $ctx = $base ?? waizAutoContext($bot, $at);
        $board = (string) (waizAutoCatalog()[$bot][(string) ($row['event_key'] ?? '')]['results'] ?? '');
        if ($board !== '') {
            $now = ($ctx['now'] ?? null) instanceof DateTimeImmutable ? $ctx['now'] : new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
            $ctx['results'] = waizAutoResults($bot, $board, $now);
        }
        return $ctx;
    }

    function waizAutoEnsureSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        $db = $db ?: getDB();
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_auto_events (
            bot            VARCHAR(32)  NOT NULL,
            event_key      VARCHAR(48)  NOT NULL,
            label          VARCHAR(120) NOT NULL DEFAULT '',
            schedule_kind  VARCHAR(16)  NOT NULL DEFAULT 'weekly',
            weekdays       VARCHAR(16)  NOT NULL DEFAULT '',
            month_day      TINYINT UNSIGNED NOT NULL DEFAULT 1,
            send_time      VARCHAR(5)   NOT NULL DEFAULT '08:00',
            title          VARCHAR(160) NOT NULL DEFAULT '',
            body           TEXT NULL,
            image_url      VARCHAR(255) NOT NULL DEFAULT '',
            buttons_json   TEXT NULL,
            button_columns TINYINT UNSIGNED NOT NULL DEFAULT 1,
            silent         TINYINT(1) NOT NULL DEFAULT 0,
            is_enabled     TINYINT(1) NOT NULL DEFAULT 0,
            is_custom      TINYINT(1) NOT NULL DEFAULT 0,
            last_fired_at  DATETIME NULL,
            last_period    VARCHAR(32) NOT NULL DEFAULT '',
            last_count     INT NOT NULL DEFAULT 0,
            updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (bot, event_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // 2026-11-15: up to five images / videos per update (media_json; image_url keeps the first for older readers).
        $col = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_bot_auto_events' AND COLUMN_NAME = 'media_json'");
        $col->execute();
        if ((int) $col->fetchColumn() === 0) $db->exec('ALTER TABLE waiz_bot_auto_events ADD media_json TEXT NULL AFTER image_url');
        // 2026-11-15: an update also goes to the bot's groups & channels (owner: "send for group and for subscriber").
        $col = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_bot_auto_events' AND COLUMN_NAME = 'to_groups'");
        $col->execute();
        if ((int) $col->fetchColumn() === 0) $db->exec('ALTER TABLE waiz_bot_auto_events ADD to_groups TINYINT(1) NOT NULL DEFAULT 1 AFTER silent');
        // 2026-11-25: who receives it — subscribers on/off, and all groups & channels or only the selected ones
        // (group_ids: JSON list of chat ids; empty = every group & channel the bot may post to).
        $col = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'waiz_bot_auto_events' AND COLUMN_NAME = 'to_subscribers'");
        $col->execute();
        if ((int) $col->fetchColumn() === 0) $db->exec('ALTER TABLE waiz_bot_auto_events ADD to_subscribers TINYINT(1) NOT NULL DEFAULT 1 AFTER to_groups, ADD group_ids TEXT NULL AFTER to_subscribers');
        waizAutoMigrateLearnify($db);
        waizAutoMigrateInviteWeekly($db);
        waizAutoMigrateGroupsOnly($db);
        waizAutoSeedTrafficReport($db);
    }

    /** Owner, 2026-12-08: the weekly traffic report goes out by itself — its update is added once, switched on, to the
     *  company bot's groups & channels only (never subscribers). A later switch-off on the dashboard is kept. */
    function waizAutoSeedTrafficReport(PDO $db): void
    {
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_code_migrations (migration_key VARCHAR(120) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $mark = $db->prepare("INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES ('2026_12_08_traffic_report')");
            $mark->execute();
            if ($mark->rowCount() !== 1) return;
            $c = waizAutoCatalog()['company']['traffic_report'];
            $db->prepare("INSERT IGNORE INTO waiz_bot_auto_events (bot, event_key, label, schedule_kind, weekdays, month_day, send_time, title, body, image_url, media_json, buttons_json, button_columns, silent, to_groups, to_subscribers, group_ids, is_enabled, is_custom)
                          VALUES ('company', 'traffic_report', ?, 'weekly', ?, 1, ?, ?, ?, '', '[]', ?, 1, 0, 1, 0, NULL, 1, 0)")
               ->execute([$c['label'], $c['weekdays'], $c['time'], $c['title'], $c['body'], json_encode($c['buttons'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        } catch (Throwable $e) {
            error_log('Bot autopilot traffic report: ' . $e->getMessage());
        }
    }

    /**
     * Owner, 2026-11-29: "off all auto update user subscribers … all apps learnify, hearnify, paldearn … when i upload this
     * updated whole system files will automatically taggle off all auto update to users" — and the Sunday ranking pictures
     * go to "specific group/channel only to minimize bugging". Once, on the first run after the upload:
     *   · every saved automatic update of every bot stops going to subscribers (Who receives it › Subscribers off);
     *   · updates that exist only for one member — "BrainPass full", the inactive-listener reminder — are switched off;
     *   · the Sunday ranking pictures of @waizearn_bot start, in its groups & channels.
     * Updates never saved already default to Subscribers off (waizAutoRows). Afterwards every switch is the operator's again.
     * Pald Earn's own raffle updates are switched in Pald Earn (BotService::groupsOnly).
     *
     * Owner, later the same day: "please minimal only auto update for subscriber because it frustrate the users by the
     * auto update individually. update only users when its user redeem request approve or not like only the reciept will
     * on" — a second one-time pass (2026_11_29_dm_receipts_only) does the same again, so it holds even where the first
     * pass already ran and a switch was turned back on since, and gives the Sunday pictures' message its week
     * ("📅 Ranking week: Nov 23 to Nov 29") when it still holds the first wording. Payment receipts are not automatic
     * updates and are untouched.
     */
    function waizAutoMigrateGroupsOnly(PDO $db): void
    {
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_code_migrations (migration_key VARCHAR(120) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $mark = $db->prepare("INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES ('2026_11_29_auto_updates_groups_only')");
            $mark->execute();
            $first = $mark->rowCount() === 1;
            $mark = $db->prepare("INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES ('2026_11_29_dm_receipts_only')");
            $mark->execute();
            $second = $mark->rowCount() === 1;
            if (!$first && !$second) return;
            $db->exec('UPDATE waiz_bot_auto_events SET to_subscribers = 0');
            $db->exec("UPDATE waiz_bot_auto_events SET is_enabled = 0 WHERE schedule_kind = 'condition' OR (bot = 'hearnify' AND event_key = 'daily_listen')");
            $c = waizAutoCatalog()['company']['rank_pictures'];
            if ($first) {
                $db->prepare("INSERT IGNORE INTO waiz_bot_auto_events (bot, event_key, label, schedule_kind, weekdays, month_day, send_time, title, body, image_url, media_json, buttons_json, button_columns, silent, to_groups, to_subscribers, group_ids, is_enabled, is_custom)
                              VALUES ('company', 'rank_pictures', ?, 'weekly', ?, 1, ?, ?, ?, '', '[]', ?, 1, 0, 1, 0, NULL, 1, 0)")
                   ->execute([$c['label'], $c['weekdays'], $c['time'], $c['title'], $c['body'], json_encode($c['buttons'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
            }
            $db->prepare("UPDATE waiz_bot_auto_events SET body = ? WHERE bot = 'company' AND event_key = 'rank_pictures' AND body = ?")
               ->execute([WAIZ_AUTO_RANK_BODY, WAIZ_AUTO_RANK_BODY_V1]);
        } catch (Throwable $e) {
            error_log('Bot autopilot groups-only switch: ' . $e->getMessage());
        }
    }

    /** Up to five images / videos per automatic update (owner, 2026-11-15: "Media 0/1 should be Media 0/5"). */
    if (!defined('WAIZ_AUTO_MEDIA_MAX')) define('WAIZ_AUTO_MEDIA_MAX', 5);

    /** An update's media as [{url, kind}]: the saved list, or the single image_url of an update saved before lists. */
    function waizAutoMediaList(array $r): array
    {
        $list = $r['media'] ?? null;
        if (!is_array($list)) {
            $decoded = json_decode((string) ($r['media_json'] ?? ''), true);
            $list = is_array($decoded) ? $decoded : (trim((string) ($r['image_url'] ?? '')) !== '' ? [['url' => (string) $r['image_url'], 'kind' => 'image']] : []);
        }
        $out = [];
        foreach ($list as $m) {
            $url = is_array($m) ? trim((string) ($m['url'] ?? '')) : '';
            if ($url === '' || in_array($url, array_column($out, 'url'), true)) continue;
            $video = ($m['kind'] ?? '') === 'video' || preg_match('/\.(mp4|mov|m4v|webm)(\?|$)/i', $url);
            $out[] = ['url' => $url, 'kind' => $video ? 'video' : 'image'];
            if (count($out) >= WAIZ_AUTO_MEDIA_MAX) break;
        }
        return $out;
    }

    /** The queue's media items ([{url, kind, mime}]) for an update; two or more go out as one album (waizTgDeliver). */
    function waizAutoMediaItems(array $row): array
    {
        $mime = static function (string $url, string $kind): string {
            $ext = strtolower((string) pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
            if ($kind === 'video') return 'video/mp4';
            return ['png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][$ext] ?? 'image/jpeg';
        };
        return array_map(static fn(array $m): array => ['url' => $m['url'], 'kind' => $m['kind'], 'mime' => $mime($m['url'], $m['kind'])], waizAutoMediaList($row));
    }

    /**
     * 2026-10-05: Learnify's invite ranking became WEEKLY (Monday → Monday).
     * Its three built-in updates keep their event keys (monthly_start /
     * monthly_last / monthly_results) but now fire weekly — a saved title or
     * message still saying "Monthly …" / "this month" would be sent every
     * Monday, so those are reset ONCE to the weekly wording. Anything the
     * operator wrote without the word month is kept as written.
     */
    function waizAutoMigrateInviteWeekly(PDO $db): void
    {
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_code_migrations (migration_key VARCHAR(120) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $mark = $db->prepare("INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES ('2026_10_05_invite_ranking_weekly')");
            $mark->execute();
            if ($mark->rowCount() !== 1) return;
            $catalog = waizAutoCatalog()['learnify'];
            $up = $db->prepare("UPDATE waiz_bot_auto_events SET label = ?, schedule_kind = ?, weekdays = ?, title = ?, body = ?
                                 WHERE bot = 'learnify' AND event_key = ? AND (LOWER(title) LIKE '%month%' OR LOWER(body) LIKE '%month%')");
            $sched = $db->prepare("UPDATE waiz_bot_auto_events SET label = ?, schedule_kind = ?, weekdays = ? WHERE bot = 'learnify' AND event_key = ?");
            foreach (['monthly_start', 'monthly_last', 'monthly_results'] as $key) {
                $c = $catalog[$key];
                $up->execute([$c['label'], $c['kind'], (string) ($c['weekdays'] ?? ''), $c['title'], $c['body'], $key]);
                $sched->execute([$c['label'], $c['kind'], (string) ($c['weekdays'] ?? ''), $key]);
            }
        } catch (Throwable $e) {
            error_log('Bot autopilot invite-weekly migration: ' . $e->getMessage());
        }
    }

    /**
     * Carry the old single-bot settings (waiz_bot_reminder_settings) into the
     * new table once, so nothing the operator wrote is lost and nothing is sent
     * twice — the old worker stops as soon as this marker exists.
     */
    function waizAutoMigrateLearnify(PDO $db): void
    {
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_code_migrations (migration_key VARCHAR(120) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $mark = $db->prepare("INSERT IGNORE INTO waiz_code_migrations (migration_key) VALUES ('2026_09_23_bot_autopilot')");
            $mark->execute();
            if ($mark->rowCount() !== 1) return;   // already migrated
            $old = [];
            try { $old = $db->query('SELECT setting_key, setting_value FROM waiz_bot_reminder_settings')->fetchAll(PDO::FETCH_KEY_PAIR) ?: []; }
            catch (Throwable $e) { $old = []; }
            if (!$old) return;
            $map = [
                'weekly_start'  => ['weekly_enabled', 'weekly_start_time', 'weekly_start_title', 'weekly_start_body'],
                'weekly_last'   => ['weekly_enabled', 'weekly_last_time', 'weekly_last_title', 'weekly_last_body'],
                'monthly_start' => ['monthly_enabled', 'monthly_start_time', 'monthly_title', 'monthly_body'],
                'monthly_last'  => ['monthly_enabled', 'monthly_last_time', 'monthly_last_title', 'monthly_last_body'],
                'exam'          => ['exam_enabled', 'exam_time', 'exam_title', 'exam_body'],
                'brainpass'     => ['brainpass_enabled', '', 'brainpass_title', 'brainpass_body'],
            ];
            $buttons = (string) ($old['auto_buttons_json'] ?? '[]');
            $columns = max(1, min(4, (int) ($old['auto_button_columns'] ?? 1)));
            $image = (string) ($old['auto_image_url'] ?? '');
            $catalog = waizAutoCatalog()['learnify'];
            $ins = $db->prepare('INSERT IGNORE INTO waiz_bot_auto_events (bot, event_key, label, schedule_kind, weekdays, month_day, send_time, title, body, image_url, buttons_json, button_columns, is_enabled, is_custom)
                                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,0)');
            foreach ($map as $key => [$onKey, $timeKey, $titleKey, $bodyKey]) {
                $c = $catalog[$key];
                $ins->execute(['learnify', $key, $c['label'], $c['kind'], (string) ($c['weekdays'] ?? ''), (int) ($c['month_day'] ?? 1),
                    $timeKey !== '' ? (string) ($old[$timeKey] ?? $c['time']) : (string) ($c['time'] ?? '08:00'),
                    (string) ($old[$titleKey] ?? $c['title']), (string) ($old[$bodyKey] ?? $c['body']),
                    $image, $buttons, $columns, ((string) ($old[$onKey] ?? '0')) === '1' ? 1 : 0]);
            }
        } catch (Throwable $e) {
            error_log('Bot autopilot migration: ' . $e->getMessage());
        }
    }

    /** Catalog + saved rows for one bot, ready for the dashboard. */
    function waizAutoRows(string $bot): array
    {
        waizAutoEnsureSchema();
        $saved = [];
        $q = getDB()->prepare('SELECT * FROM waiz_bot_auto_events WHERE bot = ? ORDER BY is_custom, event_key');
        $q->execute([$bot]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $saved[(string) $r['event_key']] = $r;
        $out = [];
        foreach (waizAutoCatalog()[$bot] ?? [] as $key => $c) {
            $r = $saved[$key] ?? [];
            unset($saved[$key]);
            $notice = waizBotWeeklyNotice($bot,'auto_'.$bot.'_'.$key.'_')[0];
            $out[] = [
                'event_key' => $key, 'label' => $c['label'], 'icon' => $c['icon'], 'custom' => false,
                'schedule_kind' => $c['kind'], 'weekdays' => (string) ($c['weekdays'] ?? ''), 'month_day' => (int) ($c['month_day'] ?? 1),
                'when' => $c['when'], 'fixed_schedule' => true,
                'send_time' => $notice === 'last' ? '23:00' : (string) ($r['send_time'] ?? $c['time'] ?? '08:00'),
                'weekly_notice' => $notice, 'fixed_time' => $notice === 'last',
                'title' => (string) ($r['title'] ?? $c['title']), 'body' => (string) ($r['body'] ?? $c['body']),
                'image_url' => (string) ($r['image_url'] ?? ''), 'media' => waizAutoMediaList($r),
                // An update never saved shows its catalog buttons (the Sunday pictures' "Open Rank").
                'buttons' => array_key_exists('buttons_json', $r) ? (json_decode((string) $r['buttons_json'], true) ?: []) : (array) ($c['buttons'] ?? []),
                'button_columns' => (int) ($r['button_columns'] ?? 1), 'silent' => (int) ($r['silent'] ?? 0) === 1,
                // A personal reminder (a condition such as "BrainPass full") is never posted in a group.
                'groups' => $c['kind'] !== 'condition' && (int) ($r['to_groups'] ?? 1) === 1,
                // Subscribers: off unless switched on (owner, 2026-11-29: automatic updates go to groups & channels).
                'subscribers' => $c['kind'] === 'condition' || (int) ($r['to_subscribers'] ?? 0) === 1,
                'group_ids' => waizAutoGroupIds((string) ($r['group_ids'] ?? '')),
                'enabled' => (int) ($r['is_enabled'] ?? 0) === 1,
                // 'rankings' = pictures made when it goes out (waizAutoPictures).
                'images' => (string) ($c['images'] ?? ''),
                'last_fired_at' => (string) ($r['last_fired_at'] ?? ''), 'last_count' => (int) ($r['last_count'] ?? 0), 'last_period' => (string) ($r['last_period'] ?? ''),
            ];
        }
        foreach ($saved as $key => $r) {   // operator's own events
            // A built-in update its app no longer has (Hearnify's chart and league,
            // 2026-10-03) is retired: never listed, never sent again.
            if ((int) ($r['is_custom'] ?? 0) !== 1) continue;
            $out[] = [
                'event_key' => $key, 'label' => (string) ($r['label'] ?: 'Custom update'), 'icon' => 'bell', 'custom' => true,
                'schedule_kind' => (string) $r['schedule_kind'], 'weekdays' => (string) $r['weekdays'], 'month_day' => (int) $r['month_day'],
                'when' => waizAutoWhenText((string) $r['schedule_kind'], (string) $r['weekdays'], (int) $r['month_day']), 'fixed_schedule' => false,
                'send_time' => (string) $r['send_time'], 'title' => (string) $r['title'], 'body' => (string) $r['body'],
                'image_url' => (string) $r['image_url'], 'media' => waizAutoMediaList($r),
                'buttons' => json_decode((string) ($r['buttons_json'] ?? '[]'), true) ?: [],
                'button_columns' => (int) $r['button_columns'], 'silent' => (int) $r['silent'] === 1,
                'groups' => (string) $r['schedule_kind'] !== 'condition' && (int) ($r['to_groups'] ?? 1) === 1,
                'subscribers' => (string) $r['schedule_kind'] === 'condition' || (int) ($r['to_subscribers'] ?? 1) === 1,
                'group_ids' => waizAutoGroupIds((string) ($r['group_ids'] ?? '')),
                'enabled' => (int) $r['is_enabled'] === 1, 'images' => '',
                'last_fired_at' => (string) ($r['last_fired_at'] ?? ''), 'last_count' => (int) ($r['last_count'] ?? 0), 'last_period' => (string) ($r['last_period'] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * The pictures of an update that makes its own — the Sunday ranking pictures (shared/rank-images.php): drawn now, kept
     * as the update's media (waiz_bot_auto_events.media_json), the older ones removed by the picture folder's own rule.
     * $fresh (every send, test and "Make pictures now" since 2026-11-29): always drawn now; without it, pictures drawn in
     * the last 30 minutes are used again. Returns the row with 'media' set; 'images_error' says why one or all could not
     * be drawn (with none drawn the update goes as text — never with an earlier week's pictures).
     */
    function waizAutoPictures(string $bot, array $row, bool $fresh = false): array
    {
        $kind = (string) ($row['images'] ?? '');
        if ($kind !== 'rankings' && $kind !== 'traffic') return $row;
        $media = waizAutoMediaList($row);
        if ($kind === 'rankings' && !$fresh && count($media) >= 3 && function_exists('waizBotLocalUpload')) {
            $recent = true;
            foreach ($media as $m) { $f = waizBotLocalUpload((string) $m['url']); if ($f === null || !preg_match('#/rank-[a-z]+-#', $f) || (int) @filemtime($f) < time() - 1800) $recent = false; }
            if ($recent) return $row;
        }
        // One drawing at a time: a minute worker that overlaps the one still drawing waits for it ('images_busy').
        $db = getDB();
        if ((int) $db->query("SELECT GET_LOCK('waiz_auto_pictures', 0)")->fetchColumn() !== 1) { $row['images_busy'] = true; return $row; }
        try {
            require_once __DIR__ . '/rank-images.php';
            if ($kind === 'traffic') { require_once __DIR__ . '/traffic-report.php'; $made = wzriMakeTraffic(); }
            else $made = wzriMakeRankings();
        } catch (Throwable $e) {
            $made = ['ok' => false, 'images' => [], 'errors' => ['engine' => $e->getMessage()]];
        } finally {
            try { $db->query("SELECT RELEASE_LOCK('waiz_auto_pictures')"); } catch (Throwable $e) {}
        }
        if (!$made['ok']) {
            $row['images_error'] = implode(' ', array_map('strval', $made['errors'])) ?: 'The pictures could not be made.';
            // Never the pictures of an earlier week instead: without fresh ones the update goes as text (2026-11-29).
            if ($fresh) { $row['media'] = []; $row['image_url'] = ''; }
            return $row;
        }
        if ($made['errors']) $row['images_error'] = 'Not made: ' . implode(', ', array_keys($made['errors'])) . ' — ' . implode(' ', $made['errors']);
        $list = array_map(static fn(array $i): array => ['url' => (string) $i['url'], 'kind' => 'image'], $made['images']);
        $row['media'] = $list; $row['image_url'] = $list[0]['url'];
        try {
            waizAutoEnsureSchema();
            getDB()->prepare('UPDATE waiz_bot_auto_events SET media_json = ?, image_url = ? WHERE bot = ? AND event_key = ?')
                ->execute([json_encode($list, JSON_UNESCAPED_SLASHES), $list[0]['url'], $bot, (string) $row['event_key']]);
        } catch (Throwable $e) { error_log('Bot autopilot pictures (save): ' . $e->getMessage()); }
        return $row;
    }

    /** The selected group / channel ids of an update (saved JSON or a posted list); empty = all of the bot's. */
    function waizAutoGroupIds(mixed $raw): array
    {
        $list = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $out = [];
        foreach ((array) $list as $id) {
            $id = trim((string) $id);
            if (preg_match('/^-[1-9][0-9]{0,19}$/D', $id)) $out[$id] = true;
            if (count($out) >= 200) break;
        }
        // Array keys like "-1002" turn into integers; the ids stay strings so every comparison is like for like.
        return array_map('strval', array_keys($out));
    }

    function waizAutoWhenText(string $kind, string $weekdays, int $monthDay): string
    {
        $names = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        if ($kind === 'daily') return 'Every day';
        if ($kind === 'monthly') return 'Day ' . max(1, min(28, $monthDay)) . ' of the month';
        if ($kind === 'monthly_last') return 'Last day of the month';
        if ($kind === 'condition') return 'When it happens';
        $days = array_filter(array_map('intval', explode(',', $weekdays)));
        if (!$days) return 'Weekly';
        return 'Every ' . implode(', ', array_map(static fn(int $d): string => $names[$d % 7], $days));
    }

    /** Save one bot's whole board in a single transaction (one Save button). */
    function waizAutoSave(string $bot, array $rows): array
    {
        waizAutoEnsureSchema();
        if (!function_exists('waizBotRegistry') || !isset(waizBotRegistry()[$bot])) throw new DomainException('Choose a configured bot.');
        $catalog = waizAutoCatalog()[$bot] ?? [];
        $db = getDB();
        $up = $db->prepare('INSERT INTO waiz_bot_auto_events (bot, event_key, label, schedule_kind, weekdays, month_day, send_time, title, body, image_url, media_json, buttons_json, button_columns, silent, to_groups, to_subscribers, group_ids, is_enabled, is_custom)
                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
                            ON DUPLICATE KEY UPDATE label=VALUES(label), schedule_kind=VALUES(schedule_kind), weekdays=VALUES(weekdays), month_day=VALUES(month_day),
                              send_time=VALUES(send_time), title=VALUES(title), body=VALUES(body), image_url=VALUES(image_url), media_json=VALUES(media_json), buttons_json=VALUES(buttons_json),
                              button_columns=VALUES(button_columns), silent=VALUES(silent), to_groups=VALUES(to_groups), to_subscribers=VALUES(to_subscribers), group_ids=VALUES(group_ids), is_enabled=VALUES(is_enabled)');
        $keep = [];
        $db->beginTransaction();
        try {
            foreach ($rows as $row) {
                $key = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string) ($row['event_key'] ?? '')) ?: '');
                if ($key === '' || mb_strlen($key) > 48) throw new DomainException('An update is missing its name.');
                $isCustom = !isset($catalog[$key]);
                $title = trim((string) ($row['title'] ?? ''));
                $body = trim((string) ($row['body'] ?? ''));
                $enabled = !empty($row['enabled']);
                if ($enabled && $title === '') throw new DomainException(($row['label'] ?? $key) . ' needs a title before it can be switched on.');
                if (mb_strlen($title) > 160) throw new DomainException('Titles are at most 160 characters.');
                if (mb_strlen($body) > 3000) throw new DomainException('Messages are at most 3000 characters.');
                $time = (string) ($row['send_time'] ?? '08:00');
                $kind = $isCustom ? (string) ($row['schedule_kind'] ?? 'weekly') : (string) ($catalog[$key]['kind'] ?? 'weekly');
                if (waizBotWeeklyNotice($bot,'auto_'.$bot.'_'.$key.'_')[0]==='last') $time='23:00';
                if (!in_array($kind, ['daily', 'weekly', 'monthly', 'monthly_last', 'condition'], true)) $kind = 'weekly';
                if ($kind !== 'condition' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) throw new DomainException(($row['label'] ?? $key) . ' needs a valid time (HH:MM).');
                // 1–7 = Monday–Sunday, as the editor's day chips send them (0 is read as Sunday). Sunday (7) used to be
                // dropped here, so an update set for Sunday never went out (2026-11-25).
                $days = array_map(static fn(int $d): int => $d === 0 ? 7 : $d, array_map('intval', (array) ($row['weekdays'] ?? [])));
                $days = array_values(array_unique(array_filter($days, static fn(int $d): bool => $d >= 1 && $d <= 7)));
                sort($days);
                $weekdays = $isCustom ? implode(',', $days) : (string) ($catalog[$key]['weekdays'] ?? '');
                if ($isCustom && $kind === 'weekly' && $weekdays === '') throw new DomainException(($row['label'] ?? $key) . ' needs at least one weekday.');
                // Open app · Share · Link (2026-11-14). Open app and Share become each person's own button when the update
                // is queued (waizAutoButtonsFor); a Link keeps its https:// address.
                $buttons = [];
                foreach ((array) ($row['buttons'] ?? []) as $b) {
                    $text = trim((string) ($b['text'] ?? ''));
                    $url = trim((string) ($b['url'] ?? ''));
                    $type = (string) ($b['type'] ?? 'link');
                    if ($text === '') continue;
                    if ($type === 'open_app') {
                        $target = (string) ($b['target_app'] ?? '');
                        if ($target !== '' && !isset(waizBotRegistry()[$target])) throw new DomainException('Choose a configured app for the Open app button.');
                        $buttons[] = ['type' => 'open_app', 'text' => mb_substr($text, 0, 64), 'url' => '', 'target_app' => $target];
                    } elseif ($type === 'tutorial' || $type === 'ranking') {
                        // Tutorial Page / Choose App Tutorial (2026-11-25): opens that app on its Tutorials page.
                        // Ranking Page / Choose App Ranking (2026-11-29): opens that app on its ranking page.
                        $target = (string) ($b['target_app'] ?? '');
                        if (!defined('WAIZ_TUTORIAL_TARGETS') || !in_array($target, WAIZ_TUTORIAL_TARGETS, true)) throw new DomainException($type === 'ranking' ? 'Choose which Ranking Page the button opens.' : 'Choose which Tutorial Page the button opens.');
                        $buttons[] = ['type' => $type, 'text' => mb_substr($text, 0, 64), 'url' => '', 'target_app' => $target];
                    } elseif ($type === 'share_invite') {
                        $buttons[] = ['type' => 'share_invite', 'text' => mb_substr($text, 0, 64), 'url' => ''];
                    } else {
                        if (!preg_match('~^https://~i', $url)) throw new DomainException('Each link button needs an https:// address.');
                        $buttons[] = ['type' => 'link', 'text' => mb_substr($text, 0, 64), 'url' => $url];
                    }
                    if (count($buttons) >= 8) break;
                }
                // Up to five images / videos (2026-11-15); an older client sends only image_url.
                if (is_array($row['media'] ?? null) && count($row['media']) > WAIZ_AUTO_MEDIA_MAX) throw new DomainException(($row['label'] ?? $key) . ': add at most ' . WAIZ_AUTO_MEDIA_MAX . ' images or videos.');
                $mediaList = waizAutoMediaList(is_array($row['media'] ?? null) ? ['media' => $row['media']] : ['image_url' => (string) ($row['image_url'] ?? '')]);
                // A live ranking picture ("live:rank:<app>", 2026-11-29) is drawn when the update goes out (shared/live-media.php).
                foreach ($mediaList as $m) if (!preg_match('~^https://~i', $m['url']) && !waizLiveMediaIs($m['url'])) throw new DomainException('Each image or video needs an https:// address.');
                $image = $mediaList[0]['url'] ?? '';
                // Who receives it (2026-11-25): subscribers, and all or only the selected groups & channels.
                $toGroups = array_key_exists('groups', $row) ? !empty($row['groups']) : true;
                $toSubscribers = $kind === 'condition' || (array_key_exists('subscribers', $row) ? !empty($row['subscribers']) : true);
                if ($enabled && $kind !== 'condition' && !$toGroups && !$toSubscribers) throw new DomainException(($row['label'] ?? $key) . ': choose who receives it — subscribers, groups & channels, or both.');
                $groupIds = $toGroups ? waizAutoGroupIds($row['group_ids'] ?? []) : [];
                $up->execute([$bot, $key, mb_substr((string) ($row['label'] ?? ($catalog[$key]['label'] ?? 'Custom update')), 0, 120), $kind, $weekdays,
                    max(1, min(28, (int) ($row['month_day'] ?? 1))), $kind === 'condition' ? '00:00' : $time, $title, $body, $image,
                    json_encode($mediaList, JSON_UNESCAPED_SLASHES),
                    json_encode($buttons, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), max(1, min(4, (int) ($row['button_columns'] ?? 1))),
                    !empty($row['silent']) ? 1 : 0, $toGroups ? 1 : 0, $toSubscribers ? 1 : 0, $groupIds ? json_encode($groupIds) : null, $enabled ? 1 : 0, $isCustom ? 1 : 0]);
                $keep[] = $key;
            }
            // A custom update the operator removed on screen is removed here.
            if ($keep) {
                $marks = implode(',', array_fill(0, count($keep), '?'));
                $db->prepare("DELETE FROM waiz_bot_auto_events WHERE bot = ? AND is_custom = 1 AND event_key NOT IN ($marks)")->execute(array_merge([$bot], $keep));
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['success' => true, 'message' => 'Automatic updates saved for @' . (function_exists('waizBotUsername') ? waizBotUsername($bot) : $bot) . '.', 'events' => waizAutoRows($bot)];
    }

    /** Is this event due right now (the time has passed today, on its day)? */
    function waizAutoDue(array $row, DateTimeImmutable $now): bool
    {
        if (empty($row['enabled'])) return false;
        $now=$now->setTimezone(new DateTimeZone('Asia/Manila'));
        if (($row['weekly_notice'] ?? '')==='last') return $now->format('N')==='7' && $now->format('H')==='23';
        $kind = (string) $row['schedule_kind'];
        if ($kind === 'condition') return false;           // fired by the app, not the clock
        $time = (string) $row['send_time'];
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) return false;
        if ($now->format('H:i') < $time) return false;
        if ($kind === 'daily') return true;
        if ($kind === 'monthly') return (int) $now->format('j') === max(1, min(28, (int) $row['month_day']));
        if ($kind === 'monthly_last') return $now->format('j') === $now->format('t');
        $days = array_filter(array_map('intval', explode(',', (string) $row['weekdays'])), static fn($d) => $d >= 0 && $d <= 7);
        // 1..7 = Mon..Sun (ISO), and 0 is accepted as Sunday.
        $today = (int) $now->format('N');
        foreach ($days as $d) if ($d === $today || ($d === 0 && $today === 7)) return true;
        return false;
    }

    /** The period an event belongs to, so it is queued once per period. */
    function waizAutoPeriodKey(array $row, DateTimeImmutable $now): string
    {
        return match ((string) $row['schedule_kind']) {
            'daily' => $now->format('Y-m-d'),
            'monthly', 'monthly_last' => $now->format('Y-m'),
            default => $now->format('o-\WW') . '-' . $now->format('N'),
        };
    }

    /**
     * App numbers an event may quote, fetched ONCE per run and shared by every
     * recipient: prizes, how many are on the board, and each member's own place.
     * Nothing here is per-request state — the worker has no session.
     */
    function waizAutoContext(string $bot, ?DateTimeImmutable $at = null): array
    {
        $now = $at ? $at->setTimezone(new DateTimeZone('Asia/Manila')) : new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
        $ctx = ['prizes' => '', 'participants' => 0, 'ranks' => [], 'days_left' => 0, 'now' => $now];
        $ctx['days_left'] = max(0, (int) $now->format('t') - (int) $now->format('j'));
        /* The dashboard loads none of the sibling apps, so an update sent from
           there would quote an empty prize list. Each app is pulled in only
           when its own bot needs it, read-only — Hearnify must not start its
           session inside the dashboard. The cron (telegram_schedule.php) has
           already loaded both apps, and a bootstrap that sends headers has no
           business running inside another command-line tool, so this is the
           web's fallback only. */
        if (PHP_SAPI !== 'cli') {
            // The dashboard has Hearnify's helpers (hfHasDatabase) but not its services: PulseService decides (2026-11-29).
            if ($bot === 'hearnify' && !class_exists('PulseService')) {
                try {
                    if (function_exists('dashLoadHearnifyRuntime')) dashLoadHearnifyRuntime();
                    else {
                        if (!defined('HEARNIFY_DASHBOARD_READ_ONLY')) define('HEARNIFY_DASHBOARD_READ_ONLY', true);
                        require_once dirname(__DIR__) . '/hearnify/bootstrap.php';
                    }
                } catch (Throwable $e) { error_log('Bot autopilot: Hearnify unavailable — ' . $e->getMessage()); }
            }
            if ($bot === 'paldearn' && !function_exists('peDB')) {
                try { require_once dirname(__DIR__) . '/paldearn/bootstrap.php'; } catch (Throwable $e) { error_log('Bot autopilot: PaldEarn unavailable — ' . $e->getMessage()); }
            }
        }
        try {
            if ($bot === 'hearnify' && function_exists('hfHasDatabase') && hfHasDatabase() && class_exists('PulseService')) {
                $db = getHearnifyDB();
                $lines = [];
                foreach (PulseService::rewards('weekly') as $r) {
                    if (!$r['active'] || count($lines) >= 3 || ($r['amount'] <= 0 && $r['cash'] <= 0)) continue;
                    $parts = [];
                    if ($r['amount'] > 0) $parts[] = number_format($r['amount']) . ' ' . ($r['type'] === 'cash' ? 'Hearn Cash' : 'points');
                    if ($r['cash'] > 0) $parts[] = '₱' . number_format($r['cash'], 2);
                    $lines[] = '#' . $r['place'] . ' — ' . implode(' + ', $parts);
                }
                $ctx['prizes'] = implode("\n", $lines);
                $week = PulseService::period('weekly');
                $rows = PulseService::standings($db, $week['start_at'], $week['end_at'], 'weekly');
                $ctx['participants'] = count($rows);
                $ids = [];
                foreach ($rows as $i => $r) if (!$r['bot']) $ids[(int) $r['user_id']] = ['rank' => $i + 1, 'score' => (int) $r['score']];
                if ($ids) {
                    $marks = implode(',', array_fill(0, count($ids), '?'));
                    $q = $db->prepare("SELECT id, telegram_id FROM hf_users WHERE id IN ($marks)");
                    $q->execute(array_keys($ids));
                    foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $u) {
                        $tg = (int) $u['telegram_id'];
                        if ($tg > 0) $ctx['ranks'][$tg] = $ids[(int) $u['id']];
                    }
                }
                $end = new DateTimeImmutable($week['end_at'], new DateTimeZone('Asia/Manila'));
                $ctx['days_left'] = max(0, (int) $now->diff($end)->days);
            } elseif ($bot === 'paldearn' && function_exists('peDB')) {
                $db = peDB();
                $week = peWeekMonday();
                $rows = $db->prepare('SELECT p.user_id, p.week_score, u.tg_id FROM pe_player_progress p JOIN pe_users u ON u.id = p.user_id WHERE p.score_week = ? AND p.week_score > 0 ORDER BY p.week_score DESC, p.user_id ASC LIMIT 200');
                $rows->execute([$week]);
                $i = 0;
                foreach ($rows->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                    $i++;
                    $tg = (int) ($r['tg_id'] ?? 0);
                    if ($tg > 0) $ctx['ranks'][$tg] = ['rank' => $i, 'score' => (int) $r['week_score']];
                }
                $ctx['participants'] = $i;
                $ctx['days_left'] = max(0, 7 - (int) $now->format('N'));
                // Pald Earn has no flat points table (its prizes are funded per board), so {prizes} stays empty rather
                // than throwing — the old call to a missing RankingService::prizes() dropped {days_left} too (2026-11-15).
                $prizes = [];
                if (method_exists('\PaldEarn\RankingService', 'prizes'))
                    foreach (array_slice((array) \PaldEarn\RankingService::prizes(), 0, 3) as $k => $points)
                        if ($points > 0) $prizes[] = '#' . ($k + 1) . ' ' . number_format((int) $points) . ' points';
                $ctx['prizes'] = implode("\n", $prizes);
            } elseif ($bot === 'tracearn') {
                if (!is_file(dirname(__DIR__) . '/tracearn/bootstrap.php')) throw new RuntimeException('Tracearn is not installed on this server.'); /* removed folder: a catchable error, not a fatal require */
                require_once dirname(__DIR__) . '/tracearn/bootstrap.php';
                $board = \Tracearn\RankingService::board();
                $ctx['participants'] = count($board);
                $prizes = [];
                foreach (array_slice(\Tracearn\RankingService::prizes(), 0, 3) as $k => $points)
                    if ($points > 0) $prizes[] = '#' . ($k + 1) . ' ' . number_format((int) $points) . ' points';
                $ctx['prizes'] = implode("\n", $prizes);
                $ids = [];
                foreach ($board as $r) $ids[(int) $r['user_id']] = ['rank' => (int) $r['rank'], 'routes' => (int) $r['routes']];
                if ($ids) {
                    $marks = implode(',', array_fill(0, count($ids), '?'));
                    foreach (\Tracearn\DB::all("SELECT id, telegram_id FROM tr_users WHERE id IN ($marks)", array_keys($ids)) as $u) {
                        $tg = (int) $u['telegram_id'];
                        if ($tg > 0) $ctx['ranks'][$tg] = $ids[(int) $u['id']];
                    }
                }
                $ctx['days_left'] = max(0, 7 - (int) $now->format('N'));
            }
        } catch (Throwable $e) {
            error_log('Bot autopilot context (' . $bot . '): ' . $e->getMessage());
        }
        return $ctx;
    }

    /** One message, rendered for one recipient. */
    function waizAutoRender(string $bot, string $text, array $recipient, array $ctx): string
    {
        if ($text === '') return '';
        // Learnify keeps its own renderer: {season}/{rewards} are its own.
        if ($bot === 'learnify' && function_exists('waizRenderReminderMessage')) $text = waizRenderReminderMessage($text, $recipient, $bot);
        $tg = (int) ($recipient['telegram_id'] ?? 0);
        $mine = $ctx['ranks'][$tg] ?? [];
        $label = function_exists('waizBotRegistry') ? (string) (waizBotRegistry()[$bot]['label'] ?? ucfirst($bot)) : ucfirst($bot);
        $now = ($ctx['now'] ?? null) instanceof DateTimeImmutable ? $ctx['now'] : new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
        $res = $ctx['results'] ?? null;
        $top3 = $finalLine = '';
        if (is_array($res)) {
            $medals = ['🥇', '🥈', '🥉'];
            foreach ($res['top'] as $i => $t) $top3 .= ($top3 === '' ? '' : "\n") . $medals[$i] . ' ' . $t['name'] . ' · ' . number_format($t['value']) . ' ' . $res['unit'];
            if ($top3 === '') $top3 = 'Nobody made the board this time.';
            $mineFinal = $res['finals'][$tg] ?? null;
            $finalLine = $mineFinal
                ? 'You finished #' . $mineFinal['rank'] . ' with ' . number_format($mineFinal['value']) . ' ' . $res['unit'] . '.' . ($mineFinal['rank'] <= 3 ? ' 🎉 Congratulations!' : '')
                // Never claim they were not on the board — only that a new one is open.
                : 'A new board is open now — every step from today counts.';
        }
        return strtr($text, [
            '{period}'       => is_array($res) ? (string) $res['period'] : '',
            '{top3}'         => $top3,
            '{final_line}'   => $finalLine,
            '{username}'     => (string) ($recipient['name'] ?? 'friend'),
            '{app}'          => $label,
            '{date}'         => waizTokenDate($now),   // "Aug 17, 2026" (2026-11-29; was "17 August 2026")
            '{week}'         => waizTokenWeek($now),   // "Nov 23 to Nov 29"
            '{days_left}'    => (string) (int) ($ctx['days_left'] ?? 0),
            '{prizes}'       => (string) ($ctx['prizes'] ?? ''),
            '{participants}' => number_format((int) ($ctx['participants'] ?? 0)),
            '{rank}'         => (string) ($mine['rank'] ?? '—'),
            '{minutes}'      => number_format((int) ($mine['minutes'] ?? 0)),
            '{score}'        => number_format((int) ($mine['score'] ?? 0)),
            '{routes}'       => number_format((int) ($mine['routes'] ?? 0)),
        ]);
    }

    /** Keep a combined update within Telegram's text limit, including HTML
     * headings. Shorten plain text before escaping so entities remain valid. */
    function waizAutoNoticeMessage(array $sections): string
    {
        if (!$sections) return '';
        foreach ($sections as &$section) $section['title']=mb_substr($section['title'],0,200);
        unset($section);
        $budget=max(0,4000-array_sum(array_map(static fn(array $s):int => mb_strlen($s['title']),$sections))-4*count($sections)-3);
        $share=(int)floor($budget/count($sections)); $parts=[];
        foreach ($sections as $s) {
            $body=(string)$s['body'];
            if (mb_strlen($body)>$share) $body=mb_substr($body,0,max(0,$share-1)).'…';
            $parts[]='<b>'.htmlspecialchars($s['title'],ENT_QUOTES,'UTF-8').'</b>'
                .($body!==''?"\n\n".htmlspecialchars($body,ENT_QUOTES,'UTF-8'):'');
        }
        return '🔔 '.implode("\n\n",$parts);
    }

    /**
     * An event the app fires, not the clock. Each one owns its dedupe key, so
     * the minute pulse can retry it without a second copy reaching anybody.
     */
    /**
     * One person's buttons for an automatic update (2026-11-14): Open app is their own app link (with their referral),
     * Share opens Telegram's share dialog with their invite card, a Link stays as typed. Older rows are plain links.
     */
    /**
     * An update's buttons for one reader. $group: a group or channel post, which cannot hold Mini App (web_app)
     * buttons — there Share opens the bot (t.me/<bot>?start=share), which hands each reader their own invite card,
     * exactly as the Compose screen does (telegramAnnouncementTypedButtons). It used to be dropped from group posts.
     */
    function waizAutoButtonsFor(array $templates, string $bot, int $telegramId, bool $group = false): array
    {
        $out = [];
        foreach (array_slice($templates, 0, 16) as $b) {
            $text = trim((string) ($b['text'] ?? ''));
            if ($text === '') continue;
            $type = (string) ($b['type'] ?? 'link');
            if ($type === 'share_invite') {
                require_once __DIR__ . '/bot-share.php';
                $out[] = !$group && function_exists('waizBotShareButton') ? waizBotShareButton($text, $bot, 'invite') : ['text' => $text, 'url' => waizBotShareDeepLink($bot)];
                continue;
            }
            $url = $type === 'tutorial' ? (function_exists('waizTutorialLink') ? waizTutorialLink((string) ($b['target_app'] ?? '')) : '')
                : ($type === 'ranking' ? (function_exists('waizRankingLink') ? waizRankingLink((string) ($b['target_app'] ?? '')) : '')
                : ($type === 'open_app'
                ? (function_exists('waizBotUserInviteLink') ? waizBotUserInviteLink($telegramId, (string) ($b['target_app'] ?? '') ?: $bot) : '')
                : trim((string) ($b['url'] ?? ''))));
            if (filter_var($url, FILTER_VALIDATE_URL)) $out[] = ['text' => $text, 'url' => $url];
        }
        return $out;
    }

    function waizAutoCondition(string $bot, array $row): int
    {
        try {
            if ($bot === 'learnify' && $row['event_key'] === 'brainpass' && function_exists('waizQueueBrainpassFullReminders')) {
                return waizQueueBrainpassFullReminders(
                    ['brainpass_enabled' => '1', 'brainpass_title' => (string) $row['title'], 'brainpass_body' => (string) $row['body']],
                    'learnify',
                    ['buttons' => waizAutoButtonsFor((array) $row['buttons'], 'learnify', 0), 'columns' => max(1, min(4, (int) $row['button_columns'])),
                     'media' => waizAutoMediaItems($row)]
                );
            }
        } catch (Throwable $e) {
            error_log('Bot autopilot condition (' . $bot . '/' . $row['event_key'] . '): ' . $e->getMessage());
        }
        return 0;
    }


    /**
     * The bot's groups & channels that take automatic updates: still a member (active) and allowed to post.
     * $only: the update's selected chat ids (empty = all of them).
     */
    function waizAutoGroupChats(PDO $db, string $bot, array $only = []): array
    {
        try {
            if (function_exists('ensureBotBroadcastChatsSchema')) ensureBotBroadcastChatsSchema($db);
            $q = $db->prepare('SELECT chat_id, title FROM waiz_bot_broadcast_chats WHERE bot = ? AND active = 1 AND can_post = 1 AND chat_id < 0 ORDER BY chat_id');
            $q->execute([$bot]);
            $rows = $q->fetchAll(PDO::FETCH_ASSOC) ?: [];
            if (!$only) return $rows;
            $pick = array_flip(array_map('strval', $only));
            return array_values(array_filter($rows, static fn(array $r): bool => isset($pick[(string) (int) $r['chat_id']])));
        } catch (Throwable $e) {
            error_log('Bot autopilot groups (' . $bot . '): ' . $e->getMessage());
            return [];
        }
    }

    /**
     * The worker: queue every due event of every bot. Safe to run every minute —
     * the queue key carries the period and every insert is INSERT IGNORE.
     */
    function waizAutoRun(?DateTimeImmutable $now = null): array
    {
        waizAutoEnsureSchema();
        $db = getDB();
        // $now is injectable so a test can watch a Monday event fire on a
        // Wednesday; the cron always passes nothing and gets the real clock.
        $now = $now ? $now->setTimezone(new DateTimeZone('Asia/Manila')) : new DateTimeImmutable('now', new DateTimeZone('Asia/Manila'));
        $out = ['queued' => 0, 'events' => []];
        $bots = function_exists('waizBotRegistry') ? array_keys(waizBotRegistry()) : [];
        foreach ($bots as $bot) {
            if (function_exists('waizBotToken') && waizBotToken($bot) === '') continue;
            if ($bot === 'tracearn' && !is_file(dirname(__DIR__) . '/tracearn/bootstrap.php')) continue; // app folder removed: its events wait, the other bots run
            $due = $conditional = [];
            $configured=waizAutoRows($bot);
            foreach ($configured as $row) {
                if ((string) $row['schedule_kind'] === 'condition') { if (!empty($row['enabled'])) $conditional[] = $row; continue; }
                if (waizAutoDue($row, $now)) $due[] = $row;
            }
            foreach ($conditional as $row) {
                $n = waizAutoCondition($bot, $row);
                $out['queued'] += $n;
                if ($n > 0) $out['events'][] = $bot . '/' . $row['event_key'] . ' × ' . $n;
            }
            if (!$due) continue;
            $ctx = waizAutoContext($bot, $now);
            $recipients = waizTelegramBroadcastRecipients($db, $bot);
            // The bot's groups & channels get the update too (owner, 2026-11-15: "send for group and for subscriber").
            $chats = waizAutoGroupChats($db, $bot);
            if (!$recipients && !$chats) continue;
            $activity=waizBotNotificationActivity($db,$bot);
            $history=waizBotNotificationHistory($db,$bot);
            $ins = $db->prepare("INSERT IGNORE INTO waiz_telegram_user_notifications (event_key,user_id,telegram_id,message,buttons_json,button_columns,media_json,bot,silent,status,created_at,updated_at)
                                 VALUES (?,?,?,?,?,?,?,?,?,'pending',NOW(),NOW())");
            $queuedNotices=[];
            foreach ($due as $row) {
                $notice=(string)($row['weekly_notice']??'');
                if ($notice!=='' && isset($queuedNotices[$notice])) continue;
                if ($notice!=='') $queuedNotices[$notice]=true;
                // Learnify has two weekly boards. Include both enabled notices
                // in one message so suppressing duplicate DMs loses no ranking.
                $sections=$notice===''?[$row]:array_values(array_filter($configured,
                    static fn(array $r):bool => !empty($r['enabled']) && ($r['weekly_notice']??'')===$notice));
                $rctx = waizAutoContextFor($bot, $row, $now, $ctx);   // + the closed period for a results event
                $key = 'auto_' . $bot . '_' . $row['event_key'] . '_' . waizAutoPeriodKey($row, $now);
                // Pictures made when it goes out (the Sunday ranking pictures): once per period, and only when someone
                // receives it — the minute worker passes here all day after the send time.
                if (($row['images'] ?? '') !== '' && ($row['last_period'] ?? '') !== waizAutoPeriodKey($row, $now)
                    && ((!empty($row['subscribers']) && $recipients) || (!empty($row['groups']) && $chats))) {
                    // Drawn NOW, from the rankings as they stand when it goes out (owner, 2026-11-29: "when the auto update
                    // of bot is sending it should the current image created by the system").
                    $row = waizAutoPictures($bot, $row, true);
                    if (!empty($row['images_busy'])) continue;   // another run is drawing them; it queues this update
                    if (!empty($row['images_error'])) error_log('Bot autopilot ' . $bot . '/' . $row['event_key'] . ' pictures: ' . $row['images_error']);
                }
                $media = json_encode(waizAutoMediaItems($row), JSON_UNESCAPED_SLASHES);
                $allButtons=[];
                foreach ($sections as $section) foreach ($section['buttons'] as $b) {
                    $button=['type'=>(string)($b['type']??'link'),'text'=>(string)$b['text'],'url'=>(string)($b['url']??''),'target_app'=>(string)($b['target_app']??'')];
                    $allButtons[json_encode($button)]=$button;
                }
                $templates=array_slice(array_values($allButtons),0,16);
                // Only plain links: one JSON for everyone. Open app / Share: built per person below.
                $personal=(bool)array_filter($templates,static fn(array $b):bool=>$b['type']!=='link');
                $buttons=json_encode(waizAutoButtonsFor($templates,$bot,0),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                $n = 0;
                // Who receives it (2026-11-25): subscribers only when that switch is on.
                foreach (!empty($row['subscribers']) ? $recipients : [] as $u) {
                    if (waizBotNotificationSkipReason($bot,$key,(int)$u['telegram_id'],$now,$activity,$history)!=='') continue;
                    $parts=[];
                    foreach ($sections as $section) {
                        $title=waizAutoRender($bot,(string)$section['title'],$u,$rctx);
                        $body=waizAutoRender($bot,(string)$section['body'],$u,$rctx);
                        if ($title==='') continue;
                        $parts[]=['title'=>$title,'body'=>$body];
                    }
                    if (!$parts) continue;
                    $message=waizAutoNoticeMessage($parts);
                    // The Silent switch is carried to the send itself, not just stored.
                    $mine = $personal ? json_encode(waizAutoButtonsFor($templates, $bot, (int) $u['telegram_id']), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : $buttons;
                    $ins->execute([$key, (int) $u['user_id'], (int) $u['telegram_id'], $message, $mine, max(1, min(4, (int) $row['button_columns'])), $media, $bot, !empty($row['silent']) ? 1 : 0]);
                    $n += $ins->rowCount();
                }
                // One post per group / channel, once per period ("autogrp_…" keys are not personal reminders, so the
                // per-member daily cap does not apply) — every one of the bot's, or only the selected ones. Groups take
                // link buttons only: Share there opens the bot (waizAutoButtonsFor $group).
                $rowChats = !empty($row['group_ids']) ? array_values(array_filter($chats, static fn(array $c): bool => in_array((string) (int) $c['chat_id'], $row['group_ids'], true))) : $chats;
                if (!empty($row['groups']) && $rowChats) {
                    $groupButtons = json_encode(array_values(array_filter(waizAutoButtonsFor($templates, $bot, 0, true), static fn(array $b): bool => isset($b['url']))), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    $period = waizAutoPeriodKey($row, $now);
                    foreach ($rowChats as $chat) {
                        $cid = (int) $chat['chat_id'];
                        $everyone = ['user_id' => 0, 'telegram_id' => $cid, 'name' => 'everyone', 'user_code' => '', 'language' => '', 'country' => ''];
                        $parts = [];
                        foreach ($sections as $section) {
                            $title = waizAutoRender($bot, (string) $section['title'], $everyone, $rctx);
                            if ($title !== '') $parts[] = ['title' => $title, 'body' => waizAutoRender($bot, (string) $section['body'], $everyone, $rctx)];
                        }
                        if (!$parts) continue;
                        $gkey = 'autogrp_' . $bot . '_' . $row['event_key'] . '_' . $period . '_' . $cid;
                        if (strlen($gkey) > 120) $gkey = 'autogrp_' . substr(sha1($gkey), 0, 24) . '_' . $cid;
                        $ins->execute([$gkey, 0, $cid, waizAutoNoticeMessage($parts), $groupButtons, max(1, min(4, (int) $row['button_columns'])), $media, $bot, !empty($row['silent']) ? 1 : 0]);
                        $n += $ins->rowCount();
                    }
                }
                if ($n > 0) {
                    $db->prepare('UPDATE waiz_bot_auto_events SET last_fired_at = NOW(), last_period = ?, last_count = ? WHERE bot = ? AND event_key = ?')
                       ->execute([waizAutoPeriodKey($row, $now), $n, $bot, $row['event_key']]);
                }
                $out['queued'] += $n;
                if ($n > 0) $out['events'][] = $bot . '/' . $row['event_key'] . ' × ' . $n;
            }
        }
        return $out;
    }
}

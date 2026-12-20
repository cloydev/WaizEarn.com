<?php
declare(strict_types=1);

/**
 * Sidebar counters.
 *
 * These are NOTIFICATIONS, not totals. They used to be plain counts — every
 * pending payout, every active quiz question — so they never moved no matter
 * how much work you did, and opening the page changed nothing. A badge that is
 * permanently lit is the same as no badge at all.
 *
 * Each counter is now "what arrived since you last opened that page". Opening
 * a page stamps `dashboard_menu_seen`, so its badge drops to nothing and only
 * lights up again for genuinely new items. Same table the legacy console uses,
 * so the two consoles agree about what has been seen.
 */
final class DashboardNavigationService
{
    /** How far back a CONTENT counter looks before you have ever opened it. */
    private const FLOOR_DAYS = 7;

    /**
     * page route => [table, extra WHERE, timestamp column, isQueue]
     *
     * `isQueue` is the important distinction. A QUEUE counts outstanding work —
     * a payout nobody has paid is still owed whether it arrived today or six
     * weeks ago, so it gets no age floor and everything unresolved is counted
     * until you open the page. A CONTENT counter (how many quiz questions
     * exist) would otherwise badge thousands on a first run, so it keeps the
     * floor and only ever means "added recently".
     */
    private const SOURCES = [
        'announcements'            => ['waiz_telegram_announcements', "status IN ('scheduled','failed')", 'created_at', true],
        'waizearn-quizbank'        => ['quiz_questions',              'active=1',                        'created_at', false],
        'waizearn-rankings'        => ['waiz_rank_payouts',           "status='held'",                   'created_at', true],
        'waizearn-task-requests'   => ['task_submissions',            "status='pending'",                'created_at', true],
        'waizearn-redeem-requests' => ['redeem_transactions',         "status='pending'",                'created_at', true],
    ];

    public static function badges(): array
    {
        // The shell and its navigation AJAX refresh can arrive together.  Do
        // not fan one page load out to four application databases twice.  A
        // tiny session cache keeps badges responsive without delaying actual
        // dashboard actions or changing their source of truth.
        $cached = $_SESSION['dashboard_nav_badges'] ?? null;
        if (is_array($cached) && (int) ($cached['at'] ?? 0) >= time() - 15 && is_array($cached['data'] ?? null)) {
            return $cached['data'];
        }
        try {
            $db   = getDB();
            $seen = self::seen($db);
            $out  = [];
            foreach (self::SOURCES as $route => [$table, $where, $column, $isQueue]) {
                $out[$route] = self::countSince($db, $table, $where, $column, self::since($seen, $route, $isQueue));
            }
            // Support is already a genuine unread counter, so it needs no floor.
            $out['waizearn-support'] = function_exists('getAdminUnreadSupportCount') ? (int) getAdminUnreadSupportCount() : 0;
            // Money owed across every app. Deliberately NOT a "since you last
            // looked" counter and deliberately not cleared by opening the page:
            // an unapproved payout is still unapproved after you have seen it,
            // and this badge is the answer to "how much is not approved yet".
            // Cross-app payout counts are intentionally loaded by their own
            // queue pages. Opening remote databases here blocked every route.
            // Hearn Cash requests still standing in the queue. Same kind of
            // counter as the payout badge above — money somebody is waiting
            // for is still waiting after you have looked at it — so opening
            // the page does not clear it.
            $out += self::promotersBadges();
            $out = array_filter($out, static fn($v) => (int) $v > 0);
            $_SESSION['dashboard_nav_badges'] = ['at' => time(), 'data' => $out];
            return $out;
        } catch (Throwable $e) {
            error_log('Dashboard navigation badges: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Record that the admin has opened a page, which clears its badge.
     * Called on real page views only — an AJAX action must never mark a queue
     * as read, or resolving one item would silently hide the rest.
     */
    public static function markSeen(string $route): void
    {
        $route = trim($route);
        if ($route === '' || !isset(self::SOURCES[$route])) return;
        // Do not let the short request cache resurrect the badge just cleared
        // by this very navigation.
        unset($_SESSION['dashboard_nav_badges']);
        try {
            $db = getDB();
            self::ensureTable($db);
            $db->prepare('INSERT INTO dashboard_menu_seen (menu, seen_at) VALUES (?, NOW())
                          ON DUPLICATE KEY UPDATE seen_at = NOW()')->execute([$route]);
        } catch (Throwable $e) {
            /* Badges are cosmetic — never let one block a page load. */
        }
    }

    /**
     * Requests that have NOT been approved yet, in all four apps.
     *
     * The four queues live in four databases that never join, so this is four
     * counts added up — each guarded on its own, because one unreachable app
     * must degrade the badge, never blank the whole sidebar. "Not approved"
     * means still awaiting a decision: pending or under review. Anything
     * already approved, paid, declined or cancelled is settled work.
     */
    private static function openPayoutsAcrossApps(): int
    {
        $total = 0;
        try {
            $db = getDB();
            // function_exists: dashTableExists() comes from dashboard/bootstrap.php.
            // This service is always loaded after it in the dashboard, but an
            // unguarded call would throw an Error rather than a catchable
            // Exception, and badges() would then return NOTHING — one missing
            // helper silently blanking every counter in the sidebar.
            if (!function_exists('dashTableExists') || dashTableExists($db, 'redeem_transactions')) {
                $total += (int) $db->query("SELECT COUNT(*) FROM redeem_transactions WHERE status='pending'")->fetchColumn();
            }
        } catch (Throwable $e) { error_log('Open payouts (learnify): ' . $e->getMessage()); }
        try {
            if (function_exists('hfHasDatabase') && hfHasDatabase()) {
                $total += (int) getHearnifyDB()->query("SELECT COUNT(*) FROM hf_redemptions WHERE status IN ('pending','reviewing')")->fetchColumn();
            }
        } catch (Throwable $e) { error_log('Open payouts (hearnify): ' . $e->getMessage()); }
        try {
            require_once __DIR__ . '/BotManagementService.php';
            $total += (int) BotManagementService::paldDb()->query("SELECT COUNT(*) FROM pe_redeem WHERE status='pending'")->fetchColumn();
        } catch (Throwable $e) { error_log('Open payouts (paldearn): ' . $e->getMessage()); }
        try {
            require_once __DIR__ . '/TracearnAdminService.php';
            if (TracearnAdminService::available()) {
                $total += (int) (\Tracearn\DB::one("SELECT COUNT(*) c FROM tr_redemptions WHERE status='pending'")['c'] ?? 0);
            }
        } catch (Throwable $e) { error_log('Open payouts (tracearn): ' . $e->getMessage()); }
        return $total;
    }

    /**
     * Hearn Cash requests still in the payout queue.
     *
     * Its own guarded query rather than a SOURCES row, because hf_cash_queue
     * lives in the Hearnify database and SOURCES counts against the Learnify
     * one. A Hearnify outage must cost this badge and nothing else.
     */
    private static function hearnifyQueueOpen(): int
    {
        try {
            if (!function_exists('hfHasDatabase') || !hfHasDatabase()) return 0;
            $db = getHearnifyDB();
            if (!dashTableExists($db, 'hf_cash_queue')) return 0;
            return (int) $db->query("SELECT COUNT(*) FROM hf_cash_queue WHERE status='queued'")->fetchColumn();
        } catch (Throwable $e) {
            error_log('Hearn Cash queue badge: ' . $e->getMessage());
            return 0;
        }
    }

    public static function label(int $count): string
    {
        return $count > 99 ? '99+' : (string) $count;
    }

    private static function ensureTable(PDO $db): void
    {
        $db->exec('CREATE TABLE IF NOT EXISTS dashboard_menu_seen (
            menu VARCHAR(40) NOT NULL PRIMARY KEY,
            seen_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    private static function seen(PDO $db): array
    {
        try {
            self::ensureTable($db);
            return $db->query('SELECT menu, seen_at FROM dashboard_menu_seen')->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    private static function since(array $seen, string $route, bool $isQueue): string
    {
        $at = (string) ($seen[$route] ?? '');
        // A queue you have never opened shows everything still outstanding;
        // there is no such thing as work that is too old to owe.
        if ($at === '') return $isQueue ? '1970-01-01 00:00:00' : date('Y-m-d H:i:s', strtotime('-' . self::FLOOR_DAYS . ' days'));
        if ($isQueue) return $at;
        $floor = date('Y-m-d H:i:s', strtotime('-' . self::FLOOR_DAYS . ' days'));
        return $at > $floor ? $at : $floor;
    }

    private static function countSince(PDO $db, string $table, string $where, string $column, string $since): int
    {
        if (!dashTableExists($db, $table)) return 0;
        try {
            // >= rather than >: an item created in the same second as the visit
            // errs toward showing a notification instead of losing one.
            $st = $db->prepare("SELECT COUNT(*) FROM {$table} WHERE ({$where}) AND {$column} >= ?");
            $st->execute([$since]);
            return (int) $st->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }
    /**
     * Promoters queues (rebuilt 2026-11-19): TikTok profiles and clips waiting for a reviewer, agent applications and
     * payouts still to send. Read-only counts; any failure (database not reachable, tables not created yet) shows no badge.
     */
    private static function promotersBadges(): array
    {
        try {
            require_once dirname(__DIR__, 2) . '/promoters/bootstrap.php';
            $b = \Waiz\Promoters\App\Admin::badges();
            return ['promoters-reviews' => $b['profiles'] + $b['clips'], 'promoters-agents' => $b['apps'], 'promoters-payouts' => $b['payouts'],
                'promoters-support' => $b['support']];
        } catch (\Throwable $e) {
            return [];
        }
    }
}

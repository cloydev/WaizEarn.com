<?php
declare(strict_types=1);

require_once __DIR__ . '/DashboardBalanceService.php';
require_once __DIR__ . '/DashboardIdentityService.php';
require_once __DIR__ . '/DashboardDummyUserService.php';

/**
 * ONE user directory for every app (2026-09-23, completed 2026-09-24).
 *
 * Each app grew its own user screen at a different time: Learnify had a real
 * directory (search, filter, pager, action panels), Hearnify a raw list of the
 * newest 100 with no search, PaldEarn and Tracearn a plain table with an inline
 * editor. Same job, four designs, four sets of bugs.
 *
 * This is the shared contract behind one screen:
 *
 *   list(app, …)        search · filter · sort · paginate, the app's own numbers,
 *                       and which OTHER apps the same person uses (one query per
 *                       app per page, never one per row)
 *   export(app, …)      the same selection as CSV
 *   detail(app, id)     identity, balances, every ledger as a tab, the same
 *                       person elsewhere, Auto Bot, and managed-account facts
 *   withdrawState(…)    balances with their live minimums, wallet methods and
 *                       the automatic-withdrawal schedule
 *   act(app, …)         every write — see act()
 *
 * IT OWNS NO MONEY PATH. Balances go through DashboardBalanceService, payouts
 * through CompanyUserAdminService (one audit table, one set of minimums, one
 * cron), managed accounts through DashboardDummyUserService, Learnify status and
 * passwords through toggleUserStatus()/adminResetPassword(), Auto Bots through
 * saveUserAutobot() and Hearnify's AutobotService, Tracearn status through
 * TracearnAdminService. Adding a second way to move a balance is exactly what
 * this file exists to prevent.
 *
 * The Waiz Company directory (CompanyDirectoryService) is untouched: it is a
 * cross-app search, not an app's own user table.
 */
final class AppUserDirectoryService
{
    /** Everything the UI needs to render one app's directory. */
    public const APPS = [
        'learnify' => [
            'label' => 'Learnify', 'kicker' => 'LEARNIFY DIRECTORY', 'logo' => '../learnify/images/learnify-logo-256.png',
            'activity' => ['key' => 'activity', 'label' => 'correct answers', 'short' => 'correct'],
            'auth' => 'password', 'bot' => 'learnify',
            'features' => ['status' => ['active', 'suspended'], 'password' => true, 'autobot' => false, 'withdraw' => true, 'handle' => false],
        ],
        'hearnify' => [
            'label' => 'Hearnify', 'kicker' => 'HEARNIFY DIRECTORY', 'logo' => '../hearnify/images/hearnify-logo-256.png',
            'activity' => ['key' => 'activity', 'label' => 'minutes listened', 'short' => 'min'],
            'auth' => 'telegram', 'bot' => 'hearnify',
            'features' => ['status' => ['active', 'restricted', 'suspended'], 'password' => false, 'autobot' => false, 'withdraw' => true, 'handle' => true],
        ],
        'paldearn' => [
            'label' => 'PaldEarn', 'kicker' => 'PALDEARN DIRECTORY', 'logo' => '../learnify/images/icons/paldearn.png?v=20261021',
            'activity' => ['key' => 'activity', 'label' => 'ads watched', 'short' => 'ads'],
            'auth' => 'telegram', 'bot' => 'paldearn',
            'features' => ['status' => ['active', 'suspended'], 'password' => false, 'autobot' => false, 'withdraw' => true, 'handle' => false],
        ],
        'tracearn' => [
            'label' => 'Tracearn', 'kicker' => 'TRACEARN DIRECTORY', 'logo' => '../tracearn/assets/logo.webp',
            'activity' => ['key' => 'activity', 'label' => 'cases solved', 'short' => 'cases'],
            'auth' => 'telegram', 'bot' => 'tracearn',
            'features' => ['status' => ['active', 'restricted', 'suspended'], 'password' => false, 'autobot' => false, 'withdraw' => false, 'handle' => true],
        ],
    ];

    /** Filters every app understands, in the order the UI shows them. */
    public const FILTERS = [
        'all' => 'All users', 'online' => 'Online now', 'offline' => 'Offline',
        'active_5d' => 'Active within 5 days', 'inactive_5d' => 'Inactive for 5+ days',
        'new_7d' => 'Joined this week', 'old_users' => 'Joined 30+ days ago', 'high_points' => 'Highest balance',
        'suspended' => 'Suspended', 'autobot' => 'Auto Bot running', 'managed' => 'Managed accounts',
    ];

    /** Sort orders. The filter "Highest balance" still forces its own order. */
    public const SORTS = [
        'new' => 'Newest first', 'old' => 'Oldest first', 'balance' => 'Highest balance',
        'seen' => 'Recently seen', 'name' => 'Name A–Z',
    ];

    public static function meta(string $app): array
    {
        $meta = self::APPS[$app] ?? null;
        if (!$meta) throw new DomainException('Unknown app.');
        $meta['slug'] = $app;
        $meta['currencies'] = DashboardBalanceService::currencies($app);
        $filters = self::FILTERS;
        if (!$meta['features']['autobot']) unset($filters['autobot']);
        unset($filters['managed']); // managed accounts were removed 2026-10-23 (shared/managed-cleanup.php)
        if (!$meta['features']['status']) unset($filters['suspended']);
        $meta['filters'] = $filters;
        $meta['sorts'] = self::SORTS;
        $meta['others'] = array_values(array_filter(array_keys(self::APPS), static fn(string $a): bool => $a !== $app));
        $meta['labels'] = array_map(static fn(array $m): string => $m['label'], self::APPS);
        return $meta;
    }

    /* ===================================================================== */
    /*  THE TABLE                                                             */
    /* ===================================================================== */

    /**
     * One page of one app's users, in a shape the shared table understands:
     *   id, name, handle, avatar, telegram, contact, status, online, joined,
     *   last_seen, balances[], activity, streak, managed, archived, autobot, apps[]
     */
    public static function list(string $app, array $in): array
    {
        self::meta($app);
        [$filter, $sort, $q] = self::selection($app, $in);
        $page  = max(1, (int) ($in['page'] ?? 1));
        $limit = max(5, min(100, (int) ($in['limit'] ?? 12)));

        $db = self::db($app);
        $t = self::tables($app, $db);
        $hasDummy = self::hasDummyFlag($db, $t['table']);

        [$where, $params] = self::conditions($app, $t, $q, $filter, $hasDummy, $db);
        $clause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $count = $db->prepare("SELECT COUNT(*) FROM `{$t['table']}` u {$t['join']} {$clause}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $pages = max(1, (int) ceil($total / $limit));
        $offset = ($page - 1) * $limit;
        $dummyCol = $hasDummy ? ', u.is_dummy AS is_dummy' : '';
        $stmt = $db->prepare("SELECT {$t['select']}{$dummyCol} FROM `{$t['table']}` u {$t['join']} {$clause}
                               ORDER BY " . self::order($t, $filter, $sort) . " LIMIT {$limit} OFFSET {$offset}");
        $stmt->execute($params);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $rows[] = self::shape($app, $r, $hasDummy);
        self::decorate($app, $rows, $db);
        self::linkedMarks($app, $rows);

        return [
            'rows' => $rows,
            'pagination' => ['page' => $page, 'pages' => $pages, 'total' => $total, 'limit' => $limit],
            'filter' => $filter, 'sort' => $sort, 'q' => $q,
            'stats' => self::stats($app, $t, $db, $hasDummy),
        ];
    }

    /**
     * The same selection as CSV rows (header first). Capped so an export can
     * never become the slow query that takes the dashboard down.
     */
    public static function export(string $app, array $in, int $cap = 5000): array
    {
        $meta = self::meta($app);
        [$filter, $sort, $q] = self::selection($app, $in);
        $db = self::db($app);
        $t = self::tables($app, $db);
        $hasDummy = self::hasDummyFlag($db, $t['table']);
        [$where, $params] = self::conditions($app, $t, $q, $filter, $hasDummy, $db);
        $clause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $dummyCol = $hasDummy ? ', u.is_dummy AS is_dummy' : '';
        $stmt = $db->prepare("SELECT {$t['select']}{$dummyCol} FROM `{$t['table']}` u {$t['join']} {$clause}
                               ORDER BY " . self::order($t, $filter, $sort) . ' LIMIT ' . max(1, min(20000, $cap)));
        $stmt->execute($params);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $rows[] = self::shape($app, $r, $hasDummy);
        // Activity for the whole export in chunks, so the CSV matches the table.
        foreach (array_chunk(array_keys($rows), 500) as $chunk) {
            $part = array_map(static fn(int $i): array => $rows[$i], $chunk);
            self::decorate($app, $part, $db);
            foreach ($chunk as $n => $i) $rows[$i] = $part[$n];
        }

        $head = ['ID', 'Name', 'Handle', 'Telegram ID', 'Contact', 'Status'];
        foreach ($meta['currencies'] as $c) $head[] = $c['label'];
        array_push($head, ucfirst($meta['activity']['label']), 'Streak', 'Managed', 'Auto Bot', 'Joined', 'Last seen');
        $out = [$head];
        foreach ($rows as $r) {
            $line = [$r['id'], $r['name'], $r['handle'], (int) $r['telegram'] > 0 ? $r['telegram'] : '', $r['contact'], $r['status']];
            $byKey = [];
            foreach ($r['balances'] as $b) $byKey[$b['key']] = $b['value'];
            foreach (array_keys($meta['currencies']) as $key) $line[] = $byKey[$key] ?? '';
            array_push($line, $r['activity'], $r['streak'], $r['managed'] ? 'yes' : '', $r['autobot'] ? 'on' : '', $r['created_at'], $r['last_seen']);
            $out[] = $line;
        }
        return $out;
    }

    /** filter, sort and search, validated against what this app supports. */
    private static function selection(string $app, array $in): array
    {
        $meta = self::meta($app);
        $filter = (string) ($in['filter'] ?? 'all');
        if (!isset($meta['filters'][$filter])) $filter = 'all';
        $sort = (string) ($in['sort'] ?? 'new');
        if (!isset(self::SORTS[$sort])) $sort = 'new';
        $q = mb_substr(trim((string) ($in['q'] ?? '')), 0, 120);
        return [$filter, $sort, $q];
    }

    private static function order(array $t, string $filter, string $sort): string
    {
        $seen = "u.`{$t['seen']}`";
        $points = $t['balance_order'] ?? "u.`{$t['points']}`";
        if ($filter === 'high_points') return "{$points} DESC, u.id DESC";
        if ($filter === 'inactive_5d') return "{$seen} IS NOT NULL, {$seen} ASC, u.id DESC";
        return match ($sort) {
            'old'     => 'u.id ASC',
            'balance' => "{$points} DESC, u.id DESC",
            'seen'    => "{$seen} IS NULL, {$seen} DESC, u.id DESC",
            // The name the table SHOWS — Hearnify falls back to first_name.
            'name'    => ($t['display'] ?? "u.`{$t['name']}`") . ' ASC, u.id ASC',
            default   => 'u.id DESC',
        };
    }

    /** The figures above the table — one query each, never a table scan per row. */
    private static function stats(string $app, array $t, PDO $db, bool $hasDummy): array
    {
        $num = static function (string $sql) use ($db): int {
            try { return (int) $db->query($sql)->fetchColumn(); } catch (Throwable $e) { error_log('Directory stat: ' . $e->getMessage()); return 0; }
        };
        $table = $t['table'];
        $seen = $t['seen'];
        $autobot = 0;
        if ($app === 'learnify' && self::tableExists($db, 'waiz_user_autobot')) $autobot = $num('SELECT COUNT(*) FROM waiz_user_autobot WHERE active = 1');
        if ($app === 'hearnify' && $hasDummy && self::tableExists($db, 'hf_user_autobot')) $autobot = $num('SELECT COUNT(*) FROM hf_user_autobot b JOIN hf_users u ON u.id=b.user_id AND u.is_dummy=1 WHERE b.active = 1');
        return [
            'total'     => $num("SELECT COUNT(*) FROM `{$table}`"),
            'online'    => $num("SELECT COUNT(*) FROM `{$table}` WHERE `{$seen}` >= NOW() - INTERVAL 10 MINUTE"),
            'active_5d' => $num("SELECT COUNT(*) FROM `{$table}` WHERE `{$seen}` >= NOW() - INTERVAL 5 DAY"),
            'new_7d'    => $num("SELECT COUNT(*) FROM `{$table}` WHERE `{$t['created']}` >= NOW() - INTERVAL 7 DAY"),
            'managed'   => $hasDummy ? $num("SELECT COUNT(*) FROM `{$table}` WHERE is_dummy = 1") : 0,
            'points'    => $app === 'paldearn' ? $num("SELECT COALESCE(SUM(balance),0) FROM pe_accounts WHERE asset='points' AND owner LIKE 'user:%'") : $num("SELECT COALESCE(SUM(`{$t['points']}`),0) FROM `{$table}`"),
            'autobot'   => $autobot,
        ];
    }

    /**
     * Per-app SQL: one place that knows what each schema calls things.
     *
     * The Auto Bot table is created the first time Auto Bot is used, so the
     * join is only added when it is really there — otherwise the whole
     * directory died with "table doesn't exist" on a fresh install.
     */
    private static function tables(string $app, ?PDO $db = null): array
    {
        $t = self::tableMap($app);
        if ($app === 'learnify' && $t['join'] !== '') {
            $db = $db ?: self::db($app);
            if (!self::tableExists($db, 'waiz_user_autobot')) {
                $t['join'] = '';
                $t['select'] = str_replace('COALESCE(ab.active,0) AS autobot', '0 AS autobot', $t['select']);
            }
        }
        return $t;
    }

    private static function tableMap(string $app): array
    {
        return match ($app) {
            'learnify' => [
                'table' => 'users', 'join' => 'LEFT JOIN waiz_user_autobot ab ON ab.user_id = u.id',
                'name' => 'username', 'tg' => 'COALESCE(NULLIF(u.telegram_id,0), u.tg_user_id, 0)', 'points' => 'points',
                'seen' => 'last_seen', 'created' => 'created_at', 'status' => 'status', 'avatar' => 'avatar',
                'select' => "u.id, u.username AS name, u.user_code AS handle, u.avatar AS avatar, COALESCE(NULLIF(u.telegram_id,0), u.tg_user_id, 0) AS telegram,
                             COALESCE(NULLIF(u.email,''), NULLIF(u.phone,''), '') AS contact,
                             u.points AS points, u.waiz_cash AS cash, u.status AS status, u.created_at AS created_at, u.last_seen AS last_seen,
                             u.is_admin AS is_admin, COALESCE(ab.active,0) AS autobot",
                'search' => ['u.username', 'CAST(u.id AS CHAR)', 'u.user_code', "COALESCE(u.email,'')", "COALESCE(u.phone,'')", 'CAST(COALESCE(u.telegram_id,u.tg_user_id,0) AS CHAR)'],
            ],
            'hearnify' => [
                'table' => 'hf_users', 'join' => '',
                'name' => 'username', 'display' => "COALESCE(NULLIF(u.username,''), u.first_name)", 'tg' => 'u.telegram_id', 'points' => 'points_balance',
                'seen' => 'last_seen_at', 'created' => 'created_at', 'status' => 'status', 'avatar' => 'photo_url',
                'select' => "u.id, COALESCE(NULLIF(u.username,''), u.first_name) AS name, u.username AS handle, u.first_name AS first_name, u.photo_url AS avatar, u.telegram_id AS telegram,
                             TRIM(CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,''))) AS contact,
                             u.points_balance AS points, u.cash_balance AS cash, u.tickets_balance AS tickets, u.status AS status,
                             u.created_at AS created_at, u.last_seen_at AS last_seen, u.risk_score AS risk",
                'search' => ['u.username', 'u.first_name', 'CAST(u.id AS CHAR)', 'CAST(u.telegram_id AS CHAR)'],
            ],
            'paldearn' => [
                'table' => 'pe_users', 'join' => "LEFT JOIN pe_profiles p ON p.user_id=u.id
                    LEFT JOIN pe_accounts ap ON ap.owner=CONCAT('user:',u.id) AND ap.asset='points'
                    LEFT JOIN pe_accounts ag ON ag.owner=CONCAT('user:',u.id) AND ag.asset='gold'
                    LEFT JOIN pe_accounts ab ON ab.owner=CONCAT('user:',u.id) AND ab.asset='blue'
                    LEFT JOIN pe_accounts ai ON ai.owner=CONCAT('user:',u.id) AND ai.asset='iron'",
                'balance_order' => 'COALESCE(ap.balance,0)',
                'name' => 'username', 'tg' => 'u.tg_id', 'points' => 'points',
                'seen' => 'last_seen', 'created' => 'created_at', 'status' => '', 'avatar' => 'avatar',
                'select' => "u.id, u.username AS name, u.geo_country AS handle, u.avatar AS avatar, u.tg_id AS telegram, '' AS contact,
                             COALESCE(ap.balance,0) AS points, COALESCE(ag.balance,0)/1000 AS gold,
                             CAST(COALESCE(ab.balance,0) AS DECIMAL(32,6))/1000000 AS blue, COALESCE(ai.balance,0) AS iron,
                             u.points AS legacy_points, COALESCE(p.status,'active') AS status,
                             COALESCE(p.stars,0) AS stars, u.ad_count AS activity, 0 AS streak,
                             COALESCE(p.level,1) AS pald_level, COALESCE(p.league,0) AS pald_league,
                             u.created_at AS created_at, u.last_seen AS last_seen",
                'search' => ['u.username', 'CAST(u.id AS CHAR)', 'CAST(u.tg_id AS CHAR)'],
            ],
            'tracearn' => [
                'table' => 'tr_users', 'join' => '',
                'name' => 'display_name', 'tg' => 'u.telegram_id', 'points' => 'points',
                'seen' => 'last_seen', 'created' => 'created_at', 'status' => 'status', 'avatar' => 'avatar_url',
                'select' => "u.id, COALESCE(NULLIF(u.display_name,''),u.username) AS name, u.username AS handle, u.avatar_url AS avatar, u.telegram_id AS telegram, '' AS contact,
                             u.points AS points, u.trace_cash AS cash, u.total_routes AS activity, u.perfect_routes AS perfects,
                             u.streak_days AS streak, u.status AS status, u.created_at AS created_at, u.last_seen AS last_seen",
                'search' => ['u.display_name','u.username', "CONCAT('@', u.username)", 'CAST(u.id AS CHAR)', 'CAST(u.telegram_id AS CHAR)'],
            ],
            default => throw new DomainException('Unknown app.'),
        };
    }

    private static function conditions(string $app, array $t, string $q, string $filter, bool $hasDummy, PDO $db): array
    {
        $where = [];
        $params = [];
        if ($q !== '') {
            $like = '%' . $q . '%';
            $parts = [];
            foreach ($t['search'] as $col) { $parts[] = "{$col} LIKE ?"; $params[] = $like; }
            $where[] = '(' . implode(' OR ', $parts) . ')';
        }
        $seen = 'u.`' . $t['seen'] . '`';
        switch ($filter) {
            case 'online':      $where[] = "{$seen} >= NOW() - INTERVAL 10 MINUTE"; break;
            case 'offline':     $where[] = "({$seen} < NOW() - INTERVAL 10 MINUTE OR {$seen} IS NULL)"; break;
            case 'active_5d':   $where[] = "{$seen} >= NOW() - INTERVAL 5 DAY"; break;
            case 'inactive_5d': $where[] = "({$seen} < NOW() - INTERVAL 5 DAY OR {$seen} IS NULL)"; break;
            case 'new_7d':      $where[] = "u.`{$t['created']}` >= NOW() - INTERVAL 7 DAY"; break;
            case 'old_users':   $where[] = "u.`{$t['created']}` < NOW() - INTERVAL 30 DAY"; break;
            case 'suspended':
                $where[] = $app === 'paldearn' ? "p.status <> 'active'" : ($t['status'] !== '' ? "u.`{$t['status']}` <> 'active'" : '1 = 0');
                break;
            case 'managed':     $where[] = $hasDummy ? 'u.is_dummy >= 1' : '1 = 0'; break;
            case 'autobot':
                if ($app === 'learnify') $where[] = $t['join'] !== '' ? 'COALESCE(ab.active,0) = 1' : '1 = 0';
                elseif ($app === 'hearnify') $where[] = self::tableExists($db, 'hf_user_autobot') ? 'u.id IN (SELECT user_id FROM hf_user_autobot WHERE active = 1)' : '1 = 0';
                else $where[] = '1 = 0';
                break;
        }
        return [$where, $params];
    }

    /** One row, in the shape every app's table renders. */
    private static function shape(string $app, array $r, bool $hasDummy): array
    {
        $seen = (string) ($r['last_seen'] ?? '');
        $joined = (string) ($r['created_at'] ?? '');
        if ($app === 'paldearn') {
            $seen = $seen !== '' ? str_replace(' ', 'T', $seen) . 'Z' : '';
            $joined = $joined !== '' ? str_replace(' ', 'T', $joined) . 'Z' : '';
        }
        $balances = [];
        foreach (DashboardBalanceService::currencies($app) as $key => $def) {
            $col = match ($key) {
                'points' => 'points', 'waiz_cash', 'cash', 'trace_cash' => 'cash', 'tickets' => 'tickets', 'stars' => 'stars', default => $key,
            };
            if (!array_key_exists($col, $r)) continue;
            $balances[] = ['key' => $key, 'label' => $def['label'], 'icon' => $def['icon'],
                           'value' => $def['decimals'] ? round((float) $r[$col], $def['decimals']) : (int) $r[$col], 'decimals' => $def['decimals']];
        }
        $dummy = $hasDummy ? (int) ($r['is_dummy'] ?? 0) : 0;
        return [
            'id' => (int) $r['id'],
            'name' => (string) ($r['name'] ?? '') ?: 'Unnamed',
            'handle' => (string) ($r['handle'] ?? ''),
            'first_name' => (string) ($r['first_name'] ?? ''),
            'avatar' => self::avatarUrl($app, (string) ($r['avatar'] ?? '')),
            'telegram' => (string) (int) ($r['telegram'] ?? 0),
            'contact' => trim((string) ($r['contact'] ?? '')),
            'status' => (string) ($r['status'] ?? 'active') ?: 'active',
            'online' => $seen !== '' && strtotime($seen) >= strtotime('-10 minutes'),
            'created_at' => $joined,
            'last_seen' => $seen,
            'balances' => $balances,
            'legacy_points' => (int) ($r['legacy_points'] ?? 0),
            'activity' => (int) ($r['activity'] ?? 0),
            'streak' => (int) ($r['streak'] ?? 0),
            'risk' => (int) ($r['risk'] ?? 0),
            'autobot' => (int) ($r['autobot'] ?? 0) === 1,
            'is_admin' => (int) ($r['is_admin'] ?? 0) === 1,
            // 1 = managed; 2 = a Hearnify managed account that was archived
            // (its payout history keeps the row alive). Both are operator-made.
            'managed' => $dummy >= 1,
            'archived' => $dummy === 2,
            'apps' => [],
        ];
    }

    /**
     * Numbers that need their own query for the whole page at once: Learnify's
     * correct answers, Hearnify's listening minutes and running Auto Bots.
     * One query per page, never one per row.
     */
    private static function decorate(string $app, array &$rows, ?PDO $db = null): void
    {
        if (!$rows) return;
        $ids = array_map(static fn(array $r): int => $r['id'], $rows);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        try {
            $db = $db ?: self::db($app);
            $map = [];
            if ($app === 'learnify' && self::tableExists($db, 'user_quiz_sessions')) {
                $s = $db->prepare("SELECT user_id, COALESCE(SUM(correct_count),0) t FROM user_quiz_sessions WHERE user_id IN ({$marks}) GROUP BY user_id");
                $s->execute($ids);
                foreach ($s->fetchAll(PDO::FETCH_ASSOC) ?: [] as $x) $map[(int) $x['user_id']] = (int) $x['t'];
                foreach ($rows as &$row) $row['activity'] = $map[$row['id']] ?? 0;
                unset($row);
            } elseif ($app === 'hearnify') {
                // The same source the app's own charts read: seconds per day.
                if (self::tableExists($db, 'hf_activity_daily')) {
                    $s = $db->prepare("SELECT user_id, COALESCE(SUM(listen_seconds),0) t FROM hf_activity_daily WHERE user_id IN ({$marks}) GROUP BY user_id");
                    $s->execute($ids);
                    foreach ($s->fetchAll(PDO::FETCH_ASSOC) ?: [] as $x) $map[(int) $x['user_id']] = intdiv((int) $x['t'], 60);
                }
                $streak = [];
                if (self::tableExists($db, 'hf_streaks')) {
                    try {
                        $s = $db->prepare("SELECT user_id, current_days FROM hf_streaks WHERE user_id IN ({$marks})");
                        $s->execute($ids);
                        foreach ($s->fetchAll(PDO::FETCH_ASSOC) ?: [] as $x) $streak[(int) $x['user_id']] = (int) $x['current_days'];
                    } catch (Throwable $e) { /* older column name — the streak cell just stays empty */ }
                }
                $bots = [];
                if (self::tableExists($db, 'hf_user_autobot')) {
                    $botIds = $app === 'hearnify'
                        ? array_values(array_map(static fn(array $r): int => (int) $r['id'], array_filter($rows, static fn(array $r): bool => !empty($r['managed']) && empty($r['archived']))))
                        : $ids;
                    if ($botIds) {
                        $botMarks = implode(',', array_fill(0, count($botIds), '?'));
                        $s = $db->prepare("SELECT user_id FROM hf_user_autobot WHERE user_id IN ({$botMarks}) AND active = 1");
                        $s->execute($botIds);
                        $bots = array_flip(array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN) ?: []));
                    }
                }
                foreach ($rows as &$row) {
                    $row['activity'] = $map[$row['id']] ?? 0;
                    $row['streak'] = $streak[$row['id']] ?? $row['streak'];
                    $row['autobot'] = isset($bots[$row['id']]);
                }
                unset($row);
            } elseif ($app === 'paldearn') {
                // A completed Monetag + AdsGram pair has two credited attempts but one ad_unit; show the canonical count.
                $adUnits = dashColumnExists($db, 'pe_ad_attempts_v2', 'ad_unit') ? 'COALESCE(SUM(ad_unit),0)' : 'COUNT(*)';
                $s = $db->prepare("SELECT user_id, {$adUnits} t FROM pe_ad_attempts_v2 WHERE status = 'credited' AND user_id IN ({$marks}) GROUP BY user_id");
                $s->execute($ids);
                foreach ($s->fetchAll(PDO::FETCH_ASSOC) ?: [] as $x) $map[(int) $x['user_id']] = (int) $x['t'];
                foreach ($rows as &$row) $row['activity'] += $map[$row['id']] ?? 0;
                unset($row);
            }
        } catch (Throwable $e) {
            error_log('Directory decorate (' . $app . '): ' . $e->getMessage());
        }
    }

    /**
     * Which OTHER apps each person on this page also uses — the "On which apps"
     * column of the Waiz Company directory, for one app's own table. Matched on
     * the Telegram id, one query per other app for the whole page.
     */
    private static function linkedMarks(string $app, array &$rows): void
    {
        $tg = [];
        foreach ($rows as $r) if ((int) $r['telegram'] > 0) $tg[(int) $r['telegram']] = true;
        if (!$tg) return;
        $ids = array_keys($tg);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $found = [];
        foreach (array_keys(self::APPS) as $other) {
            if ($other === $app) continue;
            try {
                $db = self::db($other);
                [$sql, $args] = match ($other) {
                    'learnify' => ["SELECT COALESCE(NULLIF(telegram_id,0), tg_user_id) FROM users WHERE telegram_id IN ({$marks}) OR tg_user_id IN ({$marks})", array_merge($ids, $ids)],
                    'hearnify' => ["SELECT telegram_id FROM hf_users WHERE telegram_id IN ({$marks})", $ids],
                    'paldearn' => ["SELECT tg_id FROM pe_users WHERE tg_id IN ({$marks})", $ids],
                    'tracearn' => ["SELECT telegram_id FROM tr_users WHERE telegram_id IN ({$marks})", $ids],
                };
                $s = $db->prepare($sql);
                $s->execute($args);
                foreach ($s->fetchAll(PDO::FETCH_COLUMN) ?: [] as $t) $found[(int) $t][$other] = true;
            } catch (Throwable $e) {
                // One app's database being unreachable must not blank the table.
            }
        }
        foreach ($rows as &$row) $row['apps'] = array_keys($found[(int) $row['telegram']] ?? []);
        unset($row);
    }

    /* ===================================================================== */
    /*  ONE ACCOUNT                                                           */
    /* ===================================================================== */

    public static function detail(string $app, int $id): array
    {
        $meta = self::meta($app);
        if ($id <= 0) throw new DomainException('Choose an account.');
        $db = self::db($app);
        $t = self::tables($app, $db);
        $hasDummy = self::hasDummyFlag($db, $t['table']);
        $sql = "SELECT {$t['select']}" . ($hasDummy ? ', u.is_dummy AS is_dummy' : '') . " FROM `{$t['table']}` u {$t['join']} WHERE u.id = ? LIMIT 1";
        $s = $db->prepare($sql);
        $s->execute([$id]);
        $raw = $s->fetch(PDO::FETCH_ASSOC);
        if (!$raw) throw new DomainException('That account does not exist.');
        $rows = [self::shape($app, $raw, $hasDummy)];
        self::decorate($app, $rows, $db);
        $user = $rows[0];

        /* The balance desk answers with `balance`; every row in this directory
           carries `value`. Normalising here is what stops the modal drawing a
           0 for a real balance and NaN for a decimal one. */
        $user['balances'] = array_map(static fn(array $b): array => [
            'key' => (string) $b['key'], 'label' => (string) $b['label'], 'icon' => (string) $b['icon'],
            'decimals' => (int) $b['decimals'], 'value' => $b['balance'],
        ], DashboardBalanceService::snapshot($app, $id));
        $user['linked'] = DashboardIdentityService::linked($user['telegram'], $app);
        $user['apps'] = array_values(array_map(static fn(array $l): string => (string) $l['app'], $user['linked']));
        $user['bot_subscriber'] = self::isSubscriber($user['telegram'], (string) ($meta['bot'] ?? ''));
        $user['ledgers'] = self::ledgers($app, $id);
        $user['autobot_cfg'] = $meta['features']['autobot'] ? self::autobotState($app, $id) : null;
        $user['facts'] = $app === 'paldearn' ? self::paldFacts($raw) : [];
        $user['app'] = $app;
        return ['user' => $user, 'meta' => $meta];
    }

    /**
     * Every ledger that account has, one tab each, newest first. Each row is
     * normalised to { label, detail, amount, decimals, status, created_at } so
     * the screen draws Learnify's points and Tracearn's cash the same way.
     */
    public static function ledgers(string $app, int $id, int $limit = 40): array
    {
        $specs = match ($app) {
            'learnify' => [
                ['points', 'Points', 'points_history', "SELECT COALESCE(source,'Activity') label, points amount, COALESCE(reason_detail,'') detail, COALESCE(status,'') status, created_at FROM points_history WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 0],
                ['cash', 'Waiz Cash', 'waiz_cash_transactions', "SELECT COALESCE(type,'Waiz Cash') label, amount, COALESCE(description,'') detail, '' status, created_at FROM waiz_cash_transactions WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 2],
                ['payouts', 'Withdrawals', 'redeem_transactions', "SELECT CONCAT(COALESCE(method,'Redeem'), ' · ', COALESCE(acc_number,'')) label, -pesos amount, CONCAT(FORMAT(points,0), ' pts · ', COALESCE(currency,'PHP')) detail, status, created_at FROM redeem_transactions WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 2],
            ],
            'hearnify' => [
                ['points', 'Hearn Coin', 'hf_point_ledger', "SELECT event_type label, IF(direction='debit',-1,1)*points amount, CONCAT('balance ', FORMAT(balance_after,0)) detail, '' status, created_at FROM hf_point_ledger WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 0],
                ['cash', 'Hearn Cash (₱)', 'hf_cash_ledger', "SELECT event_type label, IF(direction='debit',-1,1)*amount amount, CONCAT('= ', FORMAT(amount/0.06, IF(amount < 0.6, 2, 0)), ' Hearn Cash · balance ₱', FORMAT(balance_after,2), ' = ', FORMAT(balance_after/0.06,0), ' HC') detail, '' status, created_at FROM hf_cash_ledger WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 2],
                ['tickets', 'Tickets', 'hf_ticket_ledger', "SELECT event_type label, IF(direction='debit',-1,1)*tickets amount, CONCAT('balance ', FORMAT(balance_after,0)) detail, '' status, created_at FROM hf_ticket_ledger WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 0],
                ['payouts', 'Withdrawals', 'hf_redemptions', "SELECT CONCAT(method, ' · ', COALESCE(payout_masked,'')) label, -COALESCE(net_amount, cash_amount, 0) amount, IF(COALESCE(points,0) > 0, CONCAT(FORMAT(points,0), ' coin · ', COALESCE(currency_code,'PHP')), CONCAT('Hearn Cash · ', COALESCE(currency_code,'PHP'), IF(COALESCE(currency_code,'PHP') = 'PHP' AND COALESCE(cash_amount,0) > 0, CONCAT(' · ', FORMAT(cash_amount/0.06,0), ' HC'), ''))) detail, status, created_at FROM hf_redemptions WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 2],
            ],
            'paldearn' => [
                // One wallet asset each, with the balance after every movement: a running sum of the same entries,
                // so the newest row always ends at the wallet balance. The 6th element is the asset's units per whole.
                ...array_map(static fn(array $a): array => [$a[0], $a[1], 'pe_entries',
                    "SELECT x.kind label, CAST(x.delta AS DECIMAL(32,6))/{$a[2]} amount, x.data_json data, x.bal, '' detail, '' status, x.created_at
                       FROM (SELECT l.id, l.kind, l.data_json, l.created_at, e.delta, SUM(e.delta) OVER (ORDER BY l.id) bal
                               FROM pe_entries e JOIN pe_ledger l ON l.id=e.transaction_id
                              WHERE e.owner=CONCAT('user:',?) AND e.asset='{$a[0]}') x
                      WHERE x.delta<>0 ORDER BY x.id DESC LIMIT {$limit}", $a[3], $a[2]],
                    [['points','Points',1,0],['gold','Gold',1000,3],['blue','Blue',1000000,6],['iron','Irons',1,0]]),
                ['legacy_points', 'Legacy Points', 'pe_log', "SELECT type label, points amount, COALESCE(note,'') detail, '' status, created_at FROM pe_log WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 0],
                // A Blue withdrawal also keeps its pe_redeem row: show the Blue it holds and the request's own status.
                ['payouts', 'Withdrawals', 'pe_redeem', "SELECT CONCAT(r.method, ' · ', COALESCE(w.destination_masked, r.acc_number)) label, -r.pesos amount,
                     IF(w.id IS NULL, CONCAT(FORMAT(r.points,0), ' legacy pts'), CONCAT(FORMAT(w.blue_micro/1000000,2), ' Blue', IF(COALESCE(w.payment_ref,'')='', '', CONCAT(' · ref ', w.payment_ref)))) detail,
                     CASE COALESCE(w.status, r.status) WHEN 'requested' THEN 'pending' WHEN 'under_review' THEN 'reviewing' ELSE COALESCE(w.status, r.status) END status, r.created_at
                     FROM pe_redeem r LEFT JOIN pe_withdrawals_v2 w ON w.redeem_id = r.id WHERE r.user_id = ? ORDER BY r.id DESC LIMIT {$limit}", 2],
            ],
            'tracearn' => [
                ['points', 'Points', 'tr_point_ledger', "SELECT event_type label, amount, CONCAT('balance ', FORMAT(balance_after,0)) detail, '' status, created_at FROM tr_point_ledger WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 0],
                ['cash', 'Trace Cash', 'tr_cash_ledger', "SELECT event_type label, amount, CONCAT('balance ', FORMAT(balance_after,2)) detail, '' status, created_at FROM tr_cash_ledger WHERE user_id = ? ORDER BY id DESC LIMIT {$limit}", 2],
                ['payouts','Demo requests','tr_demo_orders',"SELECT CONCAT('Request #',id) label, -amount amount, note detail, status,created_at FROM tr_demo_orders WHERE user_id=? ORDER BY id DESC LIMIT {$limit}",0],
            ],
            default => [],
        };
        $out = [];
        try { $db = self::db($app); } catch (Throwable $e) { return []; }
        foreach ($specs as $spec) {
            [$key, $label, $table, $sql, $decimals] = $spec;
            $unit = $spec[5] ?? null;   // PaldEarn wallet assets: units per whole Point, Gold, Blue or Iron
            $rows = [];
            if (self::tableExists($db, $table)) {
                try {
                    // Hearnify ledgers written before net_amount existed.
                    if ($table === 'hf_redemptions' && !self::columnExists($db, 'hf_redemptions', 'net_amount')) $sql = str_replace('COALESCE(net_amount, cash_amount, 0)', 'COALESCE(cash_amount, 0)', $sql);
                    $s = $db->prepare($sql);
                    $s->execute([$id]);
                    foreach ($s->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                        $kind = (string) $r['label'];
                        $rows[] = ['label' => $unit !== null ? (self::PALD_KINDS[$kind] ?? self::humanize($kind)) : self::humanize($kind),
                                   'amount' => round((float) $r['amount'], $decimals),
                                   'detail' => $unit !== null ? self::paldDetail($r, (int) $unit, $decimals) : (string) $r['detail'], 'status' => (string) $r['status'],
                                   'created_at' => $app === 'paldearn' ? str_replace(' ', 'T', (string) $r['created_at']) . 'Z' : (string) $r['created_at']];
                    }
                } catch (Throwable $e) {
                    error_log('Directory ledger ' . $table . ': ' . $e->getMessage());
                }
            }
            $in = array_sum(array_map(static fn(array $r): float => max(0, $r['amount']), $rows));
            $outSum = array_sum(array_map(static fn(array $r): float => min(0, $r['amount']), $rows));
            $out[] = ['key' => $key, 'label' => $label, 'decimals' => $decimals, 'rows' => $rows,
                      'credit' => round($in, $decimals), 'debit' => round(abs($outSum), $decimals)];
        }
        return $out;
    }

    private static function humanize(string $s): string
    {
        $s = trim($s);
        if ($s === '') return 'Activity';
        // event keys like "admin_adjust" read as "Admin adjust"; real words stay.
        if (preg_match('/^[a-z0-9_]+$/', $s)) $s = ucfirst(str_replace('_', ' ', $s));
        return mb_substr($s, 0, 80);
    }

    /**
     * Balances with the live minimum a player faces, wallet methods and the
     * automatic-withdrawal schedule — straight from CompanyUserAdminService so
     * the numbers here can never disagree with what it enforces.
     */
    public static function withdrawState(string $app, int $id): array
    {
        self::meta($app);
        if ($app === 'paldearn') return self::paldWithdrawState($id);
        // Hearnify's cash minimum is HearnCashService::TIERS_PHP — its runtime.
        if ($app === 'hearnify') self::loadHearnifyRuntime();
        require_once __DIR__ . '/CompanyUserAdminService.php';
        $a = CompanyUserAdminService::account($app, $id);
        $history = [];
        foreach (self::ledgers($app, $id, 10) as $l) if ($l['key'] === 'payouts') $history = $l['rows'];
        return [
            'currencies' => array_map(static fn(array $c):array=>array_replace($c,['minimum'=>0]),$a['currencies'] ?? []),
            'wallet_methods' => $a['wallet_methods'] ?? [],
            'auto_withdrawal' => $a['auto_withdrawal'] ?? null,
            'history' => $history,
        ];
    }

    /** Auto Bot of one account, in whatever shape that app's service keeps it. */
    private static function autobotState(string $app, int $id): ?array
    {
        try {
            if ($app === 'learnify' && function_exists('getUserAutobot')) return getUserAutobot($id);
            if ($app === 'hearnify' && self::loadHearnifyRuntime()) return AutobotService::get($id);
        } catch (Throwable $e) {
            error_log('Directory Auto Bot (' . $app . '): ' . $e->getMessage());
        }
        return null;
    }

    private static function loadHearnifyRuntime(): bool
    {
        if (class_exists('AutobotService')) return true;
        // AutobotService needs RankingService, settings and the ledgers — the
        // whole Hearnify runtime, which the dashboard loads on demand only.
        try {
            if (function_exists('dashLoadHearnifyRuntime')) {
                dashLoadHearnifyRuntime();
            } else {
                if (!defined('HEARNIFY_DASHBOARD_READ_ONLY')) define('HEARNIFY_DASHBOARD_READ_ONLY', true);
                require_once dirname(__DIR__, 2) . '/hearnify/bootstrap.php';
            }
        } catch (Throwable $e) {
            error_log('Directory: Hearnify runtime did not load: ' . $e->getMessage());
        }
        return class_exists('AutobotService');
    }

    /** Whether this person pressed Start on THIS app's bot — the table keeps one row per (person, bot). */
    private static function isSubscriber(string $telegramId, string $bot = ''): bool
    {
        if ($telegramId === '' || (int) $telegramId <= 0) return false;
        try {
            $db = getDB();
            if (!self::tableExists($db, 'waiz_telegram_bot_subscribers')) return false;
            $s = $db->prepare('SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE telegram_id = ? AND active = 1' . ($bot !== '' && self::columnExists($db, 'waiz_telegram_bot_subscribers', 'bot') ? ' AND bot = ?' : ''));
            $s->execute($bot !== '' && self::columnExists($db, 'waiz_telegram_bot_subscribers', 'bot') ? [(int) $telegramId, $bot] : [(int) $telegramId]);
            return (int) $s->fetchColumn() > 0;
        } catch (Throwable $e) { return false; }
    }

    /* ===================================================================== */
    /*  ACTIONS                                                               */
    /* ===================================================================== */

    /**
     * Every write the directory can make. Each one delegates to the path that
     * already owns it — this class adds no second way to move a balance, pay
     * someone, end an account, or create a managed one.
     */
    public static function act(string $app, string $action, array $in): array
    {
        $meta = self::meta($app);
        $id = (int) ($in['id'] ?? 0);

        // Managed accounts: created here, so they can be made from inside the
        // app's own directory rather than a separate page.
        if ($action === 'managed_create') {
            throw new DomainException('Managed accounts were removed — the apps hold real players only.');
            $out = DashboardDummyUserService::create($app, $in);
            return ['success' => true, 'message' => (string) $out['message'], 'id' => (int) $out['id']];
        }
        if ($action === 'managed_payout') {
            $amount = trim((string) ($in['amount'] ?? ''));
            if (!preg_match('/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/', $amount)) throw new DomainException('Enter a valid amount with at most two decimals.');
            return DashboardDummyUserService::payout($app, $id, (float) $amount, (string) ($in['method'] ?? 'GCash'));
        }
        if ($action === 'managed_remove') {
            return DashboardDummyUserService::remove($app, $id);
        }

        if ($id <= 0) throw new DomainException('Choose an account.');

        if ($action === 'pald_quick_level10') {
            if ($app !== 'paldearn') throw new DomainException('This action is only available for PaldEarn players.');
            if (self::isManaged($app, $id)) throw new DomainException('Choose a real PaldEarn player.');
            require_once dirname(__DIR__, 2) . '/paldearn/bootstrap.php';
            \PaldEarn\Schema::ensure();
            $level = \PaldEarn\DB::tx(static function () use ($id): int {
                $p = \PaldEarn\DB::profile($id, true);
                \PaldEarn\DB::run('UPDATE pe_profiles SET level=GREATEST(level,10),xp=GREATEST(xp,?) WHERE user_id=?',
                    [\PaldEarn\ProgressionService::cumulative(10), $id]);
                return max(10, (int) $p['level']);
            });
            self::log($app, 'quick_level_10', $id, 'PaldEarn player level set to at least 10; XP advanced to the level 10 floor.');
            return ['success' => true, 'message' => 'PaldEarn level is now at least 10.', 'level' => $level];
        }

        switch ($action) {
            case 'adjust_balance': {
                $currency = (string) ($in['currency'] ?? '');
                $amount = (float) ($in['amount'] ?? 0);
                $reason = trim((string) ($in['reason'] ?? ''));
                $balances = DashboardBalanceService::adjust($app, $id, $currency, $amount, $reason, isset($in['request_id']) ? (string) $in['request_id'] : null);
                self::log($app, 'balance_adjust', $id, $currency . ' ' . ($amount > 0 ? '+' : '') . $amount . ' — ' . $reason);
                return ['success' => true, 'message' => 'Balance updated.', 'balances' => $balances];
            }

            case 'withdraw': {
                if ($app === 'tracearn') throw new DomainException('Use the local player wallet to simulate a request.');
                if (self::isManaged($app, $id)) throw new DomainException('This is a managed account — use “Ticker payout” instead; it never touches a real payout queue.');
                if ($app === 'paldearn' && (string) ($in['source'] ?? '') === 'blue') return self::paldWithdraw($id, $in);
                if ($app === 'hearnify') self::loadHearnifyRuntime();
                require_once __DIR__ . '/CompanyUserAdminService.php';
                $source = (string) ($in['source'] ?? 'points');
                $amount = (float) ($in['amount'] ?? 0);
                $method = (string) ($in['method'] ?? '');
                if (!is_finite($amount) || $amount <= 0) throw new DomainException('Enter an amount above zero.');
                $r = CompanyUserAdminService::approvedWithdrawal($app, $id, $source, $amount, $method);
                try{$state=self::withdrawState($app,$id);}
                catch(Throwable $e){error_log('Approved withdrawal preview refresh: '.$e->getMessage());$state=null;}
                return ['success' => true, 'message' => (string) ($r['message'] ?? 'Withdrawal approved.'), 'state' => $state];
            }

            case 'auto_withdraw': {
                if ($app === 'tracearn') throw new DomainException('Automatic withdrawals are disabled for demo players.');
                if (self::isManaged($app, $id)) throw new DomainException('Managed accounts cannot have automatic withdrawals.');
                if ($app === 'hearnify') self::loadHearnifyRuntime();
                require_once __DIR__ . '/CompanyUserAdminService.php';
                $r = CompanyUserAdminService::saveSchedule($app, $id, $in);
                return ['success' => true, 'message' => (string) $r['message'], 'state' => self::withdrawState($app, $id)];
            }

            case 'set_status': {
                $status = (string) ($in['status'] ?? '');
                $reason = mb_substr(trim((string) ($in['reason'] ?? '')), 0, 200);
                $out = self::setStatus($app, $id, $status, $reason);
                self::log($app, 'status_change', $id, $status . ($reason !== '' ? ' — ' . $reason : ''));
                return $out;
            }

            case 'reset_password': {
                if (!$meta['features']['password']) throw new DomainException($meta['label'] . ' signs people in through Telegram — there is no password to reset.');
                if (self::isManaged($app, $id)) throw new DomainException('Managed accounts never sign in, so they keep an unusable password on purpose.');
                $password = (string) ($in['password'] ?? '');
                if (strlen($password) < 6 || strlen($password) > 128) throw new DomainException('Use a password of 6 to 128 characters.');
                if (!function_exists('adminResetPassword')) throw new RuntimeException('The password service is unavailable.');
                $r = adminResetPassword($id, $password);
                if (empty($r['success'])) throw new DomainException((string) ($r['message'] ?? 'The password was not changed.'));
                self::log($app, 'password_reset', $id, 'Password replaced from the directory.');
                return ['success' => true, 'message' => 'Password replaced. It works from the next sign-in.'];
            }

            case 'autobot_save': {
                if (!$meta['features']['autobot']) throw new DomainException($meta['label'] . ' has no Auto Bot.');
                if ($app === 'learnify') {
                    if (!function_exists('saveUserAutobot')) throw new RuntimeException('The Auto Bot service is unavailable.');
                    $r = saveUserAutobot($id, $in);
                    if (empty($r['success'])) throw new DomainException((string) ($r['message'] ?? 'The Auto Bot was not saved.'));
                    try { waizAutobotTick(true); } catch (Throwable $e) { error_log('Auto Bot tick: ' . $e->getMessage()); }
                    return ['success' => true, 'message' => (string) $r['message'], 'autobot' => getUserAutobot($id)];
                }
                if (!self::loadHearnifyRuntime()) throw new RuntimeException('The Hearnify Auto Bot service is unavailable.');
                $cfg = AutobotService::save($id, $in);
                try { AutobotService::tick(true); $cfg = AutobotService::get($id); } catch (Throwable $e) { error_log('Hearnify Auto Bot tick: ' . $e->getMessage()); }
                $runs = array_filter([!empty($cfg['pulse_live']) ? 'Solo score until the week closes' : '',
                                      !empty($cfg['pf_live']) ? 'Friends (' . (int) $cfg['pf_invites'] . ((int) $cfg['pf_invites'] === 1 ? ' friend + ' : ' friends + ') . (int) $cfg['pf_score'] . ' score every ' . (int) $cfg['pf_hours'] . ' h)' : '',
                                      !empty($cfg['week_live']) ? 'listening until the retired Weekly Listening Chart closes' : '',
                                      !empty($cfg['month_live']) ? 'invited friends until the retired Monthly Invite League closes' : '']);
                self::log($app, 'autobot_saved', $id, ((int) ($cfg['active'] ?? 0) === 1 ? 'Enabled' : 'Disabled') . ' Auto Bot.');
                return ['success' => true, 'message' => (int) ($cfg['active'] ?? 0) === 1 ? 'Auto Bot on: ' . implode('; ', $runs) . '.' : 'Auto Bot saved (off).', 'autobot' => $cfg];
            }

            case 'delete_user': {
                $confirm = trim((string) ($in['confirmation'] ?? ''));
                $out = self::deleteUser($app, $id, $confirm);
                self::log($app, 'user_deleted', $id, 'Deleted from ' . $app . '.');
                return $out;
            }

            case 'save_profile': {
                if($app==='tracearn'){
                    self::db($app);
                    \Tracearn\District::manage((string)($_SESSION['dashboard_user']??'admin'),['action'=>'edit_player','id'=>$id,'name'=>$in['name']??'','username'=>$in['handle']??'']);
                    return ['success'=>true,'message'=>'Demo profile saved.'];
                }
                $name = trim((string) ($in['name'] ?? ''));
                if ($name === '' || mb_strlen($name) > 80) throw new DomainException('Use a name of 1 to 80 characters.');
                $db = self::db($app);
                $t = self::tables($app, $db);
                try {
                    if ($app === 'hearnify') {
                        $handle = ltrim(trim((string) ($in['handle'] ?? '')), '@');
                        if ($handle !== '' && !preg_match('/^[A-Za-z0-9_]{3,60}$/', $handle)) throw new DomainException('A username is 3–60 letters, numbers or underscores.');
                        $db->prepare('UPDATE hf_users SET first_name = ?, username = ? WHERE id = ?')->execute([$name, $handle !== '' ? $handle : null, $id]);
                    } else {
                        $dupe = $db->prepare("SELECT COUNT(*) FROM `{$t['table']}` WHERE `{$t['name']}` = ? AND id <> ?");
                        $dupe->execute([$name, $id]);
                        if ((int) $dupe->fetchColumn() > 0) throw new DomainException('That name is already used by another account.');
                        $db->prepare("UPDATE `{$t['table']}` SET `{$t['name']}` = ? WHERE id = ?")->execute([$name, $id]);
                    }
                } catch (PDOException $e) {
                    if ((string) $e->getCode() === '23000') throw new DomainException('That name is already used by another account.');
                    throw $e;
                }
                self::log($app, 'profile_saved', $id, 'Renamed to "' . $name . '".');
                return ['success' => true, 'message' => 'Profile saved.'];
            }

            case 'send_message': {
                if($app==='tracearn'){
                    self::db($app);
                    \Tracearn\District::manage((string)($_SESSION['dashboard_user']??'admin'),['action'=>'message','id'=>$id,'title'=>$in['title']??'','body'=>$in['body']??'']);
                    return ['success'=>true,'message'=>'Added to the demo inbox.'];
                }
                $title = trim((string) ($in['title'] ?? ''));
                $body = trim((string) ($in['body'] ?? ''));
                if ($title === '') throw new DomainException('Give the message a title.');
                if (mb_strlen($title) > 160 || mb_strlen($body) > 3000) throw new DomainException('That message is too long.');
                return self::sendMessage($app, $id, $title, $body);
            }
        }
        throw new DomainException('Unknown account action.');
    }

    /** Status, through each app's own rule about what a status even is. */
    private static function setStatus(string $app, int $id, string $status, string $reason): array
    {
        $allowed = self::APPS[$app]['features']['status'];
        if (!$allowed) {
            throw new DomainException('PaldEarn accounts have no status to change — adjust the balance or remove the account instead.');
        }
        if (!in_array($status, $allowed, true)) throw new DomainException('Choose one of: ' . implode(', ', $allowed) . '.');

        if ($app === 'paldearn') {
            self::db($app);
            $out = \PaldEarn\AdminService::mutate('account_status', ['user_id' => $id, 'status' => $status,
                'reason' => $reason ?: 'Account access updated from dashboard.'],
                'admin:' . (string) ($_SESSION['admin_id'] ?? $_SESSION['dashboard_user'] ?? 'admin'));
            return ['success' => true, 'message' => 'Player is now ' . $status . '.', 'status' => $out['status']];
        }

        if ($app === 'learnify') {
            // toggleUserStatus() is the audited path, and it TOGGLES — so it is
            // called only when the account is not already where it should be.
            $db = getDB();
            $s = $db->prepare('SELECT status FROM users WHERE id = ?');
            $s->execute([$id]);
            $current = (string) $s->fetchColumn();
            if ($current === $status) return ['success' => true, 'message' => 'Already ' . $status . '.', 'status' => $status];
            $r = toggleUserStatus($id, $reason);
            if (empty($r['success'])) throw new DomainException((string) ($r['message'] ?? 'Status update failed.'));
            return ['success' => true, 'message' => 'Account is now ' . $status . '.', 'status' => $status];
        }
        if ($app === 'tracearn') {
            require_once __DIR__ . '/TracearnAdminService.php';
            // Its own service logs the change under the signed-in operator, the
            // same name api/tracearn.php records.
            TracearnAdminService::setStatus($id, $status, (string) ($_SESSION['dashboard_user'] ?? $_SESSION['admin_username'] ?? 'admin'));
            return ['success' => true, 'message' => 'Player is now ' . $status . '.', 'status' => $status];
        }
        self::db($app)->prepare('UPDATE hf_users SET status = ? WHERE id = ?')->execute([$status, $id]);
        return ['success' => true, 'message' => 'Listener is now ' . $status . '.', 'status' => $status];
    }

    /**
     * Permanent removal, with the confirmation the operator has to type.
     *
     * Learnify has its own audited eraser. The other three are erased here, in
     * ONE transaction, children first: nine Hearnify tables reference hf_users
     * WITHOUT ON DELETE CASCADE (point and ticket ledgers, redemptions, listen
     * sessions and cycles, referrals, streaks, spins, daily progress, record
     * fragments), so a plain DELETE of the user failed for every listener who
     * had ever earned anything.
     */
    private static function deleteUser(string $app, int $id, string $confirmation): array
    {
        $db = self::db($app);
        $t = self::tables($app, $db);
        $s = $db->prepare("SELECT `{$t['name']}` FROM `{$t['table']}` WHERE id = ?");
        $s->execute([$id]);
        $name = (string) $s->fetchColumn();
        if ($name === '') {
            // Hearnify falls back to first_name when there is no username.
            if ($app === 'hearnify') {
                $s = $db->prepare("SELECT COALESCE(NULLIF(username,''), first_name) FROM hf_users WHERE id = ?");
                $s->execute([$id]);
                $name = (string) $s->fetchColumn();
            }
            if ($name === '') throw new DomainException('That account no longer exists.');
        }
        if ($confirmation !== $name) throw new DomainException('Type the exact name (' . $name . ') to confirm.');

        if ($app === 'learnify') {
            $target = getUserById($id);
            if ($target && (int) ($target['is_admin'] ?? 0) === 1) throw new DomainException('Admin accounts cannot be deleted.');
            $r = permanentlyDeleteUser($id);
            if (empty($r['success'])) throw new DomainException((string) ($r['message'] ?? 'Deletion failed.'));
        } else {
            if ($app === 'paldearn') self::paldClosable($id);
            if ($app === 'tracearn') {
                $player=\Tracearn\DB::user($id);
                if($player['demo_slot']==='default') throw new DomainException('The default Demo Center profile must remain available.');
                if(\Tracearn\DB::one("SELECT id FROM tr_demo_orders WHERE user_id=? AND status='pending'",[$id])) throw new DomainException('Resolve this player’s demo request first.');
                if(\Tracearn\DB::one('SELECT id FROM tr_users WHERE referrer_id=?',[$id])) throw new DomainException('This player has linked invitations. Suspend the account instead.');
                self::erase($db,'tr_users','tr_',$id);
                \Tracearn\AdminService::log((string)($_SESSION['dashboard_user']??'admin'),'remove_demo_player',['id'=>$id],[]);
                return ['success'=>true,'message'=>'Demo player removed.'];
            }
            $prefix = ['hearnify' => 'hf_', 'paldearn' => 'pe_', 'tracearn' => 'tr_'][$app];
            self::erase($db, $t['table'], $prefix, $id);
        }
        // Anything the dashboard itself kept about this account.
        try { getDB()->prepare('DELETE FROM waiz_user_auto_withdrawals WHERE app = ? AND user_id = ?')->execute([$app, $id]); } catch (Throwable $e) {}
        return ['success' => true, 'message' => $name . ' was permanently deleted.'];
    }

    /**
     * Delete one user and every row of theirs in that app's tables, in one
     * transaction. Order comes from the database's own foreign keys (children
     * before parents), plus a static list for installs whose tables were made
     * without constraints. Ranking-history tables that store the NAME rather
     * than point at the user (winners, snapshots) are kept: they are a public
     * record of a past result, not the account.
     */
    private static function erase(PDO $db, string $userTable, string $prefix, int $id): void
    {
        $keep = '/(winners|snapshots|_results_archive)$/';
        // Every table of this app with a user_id column.
        $s = $db->prepare("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'user_id' AND TABLE_NAME LIKE ?");
        $s->execute([str_replace('_', '\\_', $prefix) . '%']);
        $tables = array_values(array_filter(array_map('strval', $s->fetchAll(PDO::FETCH_COLUMN) ?: []), static fn(string $x): bool => $x !== $userTable && !preg_match($keep, $x)));

        // Foreign keys between those tables decide the order.
        $fk = $db->prepare("SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE
                             WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL AND TABLE_NAME LIKE ?");
        $fk->execute([str_replace('_', '\\_', $prefix) . '%']);
        $parents = [];
        foreach ($fk->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $parents[(string) $r['TABLE_NAME']][] = (string) $r['REFERENCED_TABLE_NAME'];
        // A table referenced by another in the list goes after it.
        $depth = static function (string $table, array $seen = []) use (&$depth, $parents): int {
            $d = 0;
            foreach ($parents as $child => $ps) {
                if (in_array($table, $ps, true) && $child !== $table && !isset($seen[$child])) $d = max($d, 1 + $depth($child, $seen + [$table => true]));
            }
            return $d;
        };
        // Deepest-referenced last: sort by how many layers point at the table.
        usort($tables, static fn(string $a, string $b): int => $depth($a) <=> $depth($b));

        $db->beginTransaction();
        try {
            foreach ($tables as $table) {
                $db->prepare("DELETE FROM `{$table}` WHERE user_id = ?")->execute([$id]);
            }
            // Relations that name the user in another column.
            $extra = [
                'hf_referrals' => ['inviter_user_id', 'invited_user_id'],
            ];
            foreach ($extra as $table => $cols) {
                if (!str_starts_with($table, $prefix) || !self::tableExists($db, $table)) continue;
                foreach ($cols as $col) {
                    if (self::columnExists($db, $table, $col)) $db->prepare("DELETE FROM `{$table}` WHERE `{$col}` = ?")->execute([$id]);
                }
            }
            $del = $db->prepare("DELETE FROM `{$userTable}` WHERE id = ?");
            $del->execute([$id]);
            if ($del->rowCount() !== 1) throw new DomainException('That account was already removed.');
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Directory erase ' . $userTable . '#' . $id . ': ' . $e->getMessage());
            if ($e instanceof DomainException) throw $e;
            throw new DomainException('The account could not be deleted: ' . self::shortError($e));
        }
    }

    /* ===================================================================== */
    /*  PALDEARN                                                              */
    /* ===================================================================== */

    /** PaldEarn ledger kinds, worded as the app's own history shows them (assets/js/views/progress.js KIND). */
    private const PALD_KINDS = [
        'game_chest' => 'Chest opened', 'game_irons' => 'Irons from a game', 'ad_bonus' => 'Ad bonus', 'welcome' => 'Welcome gift',
        'checkin' => 'Daily check-in', 'daily_mission' => 'Daily goals', 'weekly_mission' => 'Weekly goals',
        'ranking_award' => 'Ranking prize', 'league_award' => 'League prize', 'team_award' => 'Piggy Boink share', 'piggy_award' => 'Piggy Boink share',
        'raffle_prize' => 'Raffle prize', 'referral_commission' => 'Invite bonus', 'referral_level' => 'Irons from an invite',
        'convert' => 'Converted', 'shop' => 'Shopoints', 'withdrawal_hold' => 'Withdrawal requested', 'withdrawal_refund' => 'Withdrawal returned',
        'withdrawal_paid' => 'Withdrawal paid', 'admin_adjustment' => 'Admin adjustment',
    ];
    /** asset => [units per whole, decimals, name] — LedgerService keeps Gold in milli and Blue in micro units. */
    private const PALD_UNITS = ['points' => [1, 0, 'Points'], 'gold' => [1000, 3, 'Gold'], 'blue' => [1000000, 6, 'Blue'], 'iron' => [1, 0, 'Irons']];

    private static function paldNumber(float $v, int $decimals): string
    {
        $s = number_format($v, $decimals);
        return $decimals ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    private static function paldAmount(string $asset, int $units): string
    {
        [$unit, $decimals, $name] = self::PALD_UNITS[$asset] ?? [1, 0, ucfirst($asset)];
        return self::paldNumber($units / $unit, $decimals) . ' ' . $name;
    }

    /** "Compensation · balance 1,250" — the admin's reason or what an exchange moved, then the balance after it. */
    private static function paldDetail(array $r, int $unit, int $decimals): string
    {
        $d = json_decode((string) ($r['data'] ?? ''), true) ?: [];
        $parts = [];
        $reason = trim((string) ($d['reason'] ?? ''));
        if ($reason !== '') $parts[] = mb_substr($reason, 0, 120);
        elseif (isset($d['from'], $d['to'], $d['debit'], $d['credit'])) {
            $parts[] = self::paldAmount((string) $d['from'], (int) $d['debit']) . ' → ' . self::paldAmount((string) $d['to'], (int) $d['credit']);
        }
        $parts[] = 'balance ' . self::paldNumber((float) $r['bal'] / $unit, $decimals);
        return implode(' · ', $parts);
    }

    /** Level and league from the V2 profile, for the identity column. */
    private static function paldFacts(array $r): array
    {
        $leagues = class_exists('\PaldEarn\ProgressionService') ? \PaldEarn\ProgressionService::LEAGUES : [];
        $league = $leagues[(int) ($r['pald_league'] ?? 0)] ?? '';
        return [['icon' => 'trophy', 'label' => 'Level', 'value' => 'Lv ' . (int) ($r['pald_level'] ?? 1) . ($league !== '' ? ' · ' . $league . ' league' : '')]];
    }

    /**
     * Profile withdrawals expose Blue and Legacy Points using the app's balances and selected payout method.
     */
    private static function paldWithdrawState(int $id): array
    {
        self::db('paldearn');
        \PaldEarn\Schema::ensure();
        require_once __DIR__ . '/CompanyUserAdminService.php';
        $legacy = CompanyUserAdminService::account('paldearn', $id);
        $rules = \PaldEarn\WalletService::rules();
        $b = \PaldEarn\LedgerService::balances($id);
        $methods = \PaldEarn\WalletService::methods();
        $fx = null;
        try { $fx = \PaldEarn\ProductService::settlementFx('PHP'); } catch (Throwable $e) {}
        // 1 Blue = US$0.01; the displayed PHP amount shares the withdrawal rate.
        $perBlue = !empty($fx['usable']) && (int) ($fx['rate_million'] ?? 0) > 0 ? round((int) $fx['rate_million'] / 100000000, 6) : null;
        $dest = [];
        foreach (\PaldEarn\DB::all('SELECT id, method, account_name, masked FROM pe_wallets_v2 WHERE user_id = ? ORDER BY created_at DESC LIMIT 20', [$id]) as $w) {
            $dest[] = ['id' => (string) $w['id'], 'label' => $w['method'] . ' · ' . $w['masked'] . ' · ' . $w['account_name'], 'available' => !empty($methods[$w['method']])];
        }
        $history = [];
        foreach (self::ledgers('paldearn', $id, 10) as $l) if ($l['key'] === 'payouts') $history = $l['rows'];
        $currencies = [['key' => 'blue', 'label' => 'Blue', 'balance' => $b['blue'] / 1000000, 'minimum' => 0,
                        'maximum' => $rules['max_withdraw_micro'] / 1000000, 'decimals' => 2, 'php_per_unit' => $perBlue, 'saved_destinations' => $dest]];
        foreach ($legacy['currencies'] ?? [] as $c) if (($c['key'] ?? '') === 'points') $currencies[] = array_replace($c,['decimals' => 0,'minimum'=>0]);
        return ['currencies' => $currencies, 'wallet_methods' => array_keys(array_filter($methods)), 'auto_withdrawal' => null, 'no_schedule' => true, 'history' => $history];
    }

    /**
     * Profile approval uses the normal hold, history, live feed and receipt records.
     */
    private static function paldWithdraw(int $id, array $in): array
    {
        self::db('paldearn');
        \PaldEarn\Schema::ensure();
        $amount = (float) ($in['amount'] ?? 0);
        if (!is_finite($amount) || $amount <= 0 || round($amount, 2) !== $amount) throw new DomainException('Enter a Blue amount with at most two decimals.');
        $actor = 'admin:' . (string) ($_SESSION['admin_id'] ?? $_SESSION['dashboard_user'] ?? $_SESSION['admin_username'] ?? 'admin');
        $r = \PaldEarn\WalletService::operatorWithdrawal($id, (int) round($amount * 1000000), (string) ($in['wallet_id'] ?? ''), $actor, (string)($in['method']??''));
        self::log('paldearn', 'withdraw', $id, 'Blue ' . self::paldNumber($amount, 2) . ' approved to ' . ($r['method'] ?? 'the saved destination') . ' (' . ($r['withdrawal'] ?? '') . ').');
        \PaldEarn\BotService::kick();
        // A committed withdrawal remains successful if its read-only preview fails.
        try { $state = self::paldWithdrawState($id); }
        catch (Throwable $e) { error_log('PaldEarn withdrawal preview refresh: '.$e->getMessage()); $state = null; }
        return ['success' => true, 'message' => 'Withdrawal approved.', 'state' => $state];
    }

    /**
     * pe_entries points at pe_ledger, and both budgets and holds are part of the same books: a player with any wallet
     * history is suspended, never erased. A player who never moved a balance can be deleted; their open reward
     * reservations are released first so the budgets stop holding money for them.
     */
    private static function paldClosable(int $id): void
    {
        self::db('paldearn');
        $history = (int) \PaldEarn\DB::one('SELECT COUNT(*) n FROM pe_ledger WHERE user_id = ?', [$id])['n']
                 + (int) \PaldEarn\DB::one('SELECT COUNT(*) n FROM pe_entries WHERE owner = ?', ['user:' . $id])['n']
                 + (int) \PaldEarn\DB::one('SELECT COUNT(*) n FROM pe_withdrawals_v2 WHERE user_id = ?', [$id])['n'];
        if ($history > 0) throw new DomainException('This player has wallet history, and PaldEarn keeps every wallet record. Suspend the account in Access instead.');
        \PaldEarn\DB::tx(static function () use ($id): void {
            foreach (\PaldEarn\DB::all("SELECT id FROM pe_offers WHERE user_id = ? AND status = 'reserved'", [$id]) as $o) \PaldEarn\LedgerService::release((string) $o['id']);
        });
    }

    /** The Player tab: PaldEarn's own progress, team, friends, payout destinations and Blue withdrawals. Read only. */
    public static function paldPlayer(int $id): array
    {
        if ($id <= 0) throw new DomainException('Choose an account.');
        self::db('paldearn');
        $p = \PaldEarn\DB::one('SELECT * FROM pe_profiles WHERE user_id = ?', [$id]);
        if (!$p) throw new DomainException('This player has not opened the current PaldEarn yet.');
        $level = (int) $p['level'];
        $floor = \PaldEarn\ProgressionService::cumulative($level);
        $next = \PaldEarn\ProgressionService::cumulative(min(50, $level + 1));
        $energy = null;
        if ($e = \PaldEarn\DB::one('SELECT energy, UNIX_TIMESTAMP(cursor_at) cursor_ts FROM pe_energy_v2 WHERE user_id = ?', [$id])) {
            $R = \PaldEarn\EnergyService::rules();
            $energy = ['now' => \PaldEarn\EnergyService::project((int) $e['energy'], (int) $e['cursor_ts'], time(), (int) $R['cap'], (int) $R['refill_seconds'])['energy'], 'cap' => (int) $R['cap']];
        }
        $team = null;
        try { $t = \PaldEarn\TeamService::current($id); } catch (Throwable $e) { $t = null; }
        if ($t) {
            $team = ['name' => (string) $t['name'], 'owner' => (int) $t['owner_id'] === $id,
                     'members' => (int) \PaldEarn\DB::one('SELECT COUNT(*) n FROM pe_team_members_v2 WHERE team_id = ? AND start_week <= ? AND (end_week IS NULL OR end_week > ?)', [$t['id'], peWeekMonday(), peWeekMonday()])['n']];
        }
        $friends = \PaldEarn\DB::one('SELECT COUNT(*) total, COALESCE(SUM(qualified), 0) qualified FROM pe_referrals WHERE inviter_id = ?', [$id]);
        $games = \PaldEarn\DB::one('SELECT COUNT(*) total, COALESCE(SUM(week = ?), 0) week FROM pe_game_runs WHERE user_id = ? AND valid = 1', [peWeekMonday(), $id]);
        $iso = static fn($v): string => $v ? str_replace(' ', 'T', (string) $v) . 'Z' : '';
        $wallets = array_map(static fn(array $w): array => ['method' => (string) $w['method'], 'masked' => (string) $w['masked'], 'name' => (string) $w['account_name'], 'created_at' => $iso($w['created_at'])],
            \PaldEarn\DB::all('SELECT method, masked, account_name, created_at FROM pe_wallets_v2 WHERE user_id = ? ORDER BY created_at DESC LIMIT 10', [$id]));
        $withdrawals = array_map(static fn(array $w): array => ['id' => (string) $w['public_id'], 'blue' => round((int) $w['blue_micro'] / 1000000, 6), 'php' => round((int) $w['payout_minor'] / 100, 2),
                'method' => (string) $w['method'], 'masked' => (string) $w['destination_masked'], 'status' => (string) $w['status'], 'reference' => (string) ($w['payment_ref'] ?? ''), 'created_at' => $iso($w['created_at'])],
            \PaldEarn\DB::all('SELECT public_id, blue_micro, payout_minor, method, destination_masked, status, payment_ref, created_at FROM pe_withdrawals_v2 WHERE user_id = ? ORDER BY id DESC LIMIT 10', [$id]));
        $exclusion = \PaldEarn\DB::one('SELECT reason, created_at FROM pe_competition_exclusions_v2 WHERE user_id = ?', [$id]);
        return [
            'status' => (string) $p['status'],
            'level' => $level, 'xp' => (int) $p['xp'], 'xp_floor' => $floor, 'xp_next' => $next,
            'league' => \PaldEarn\ProgressionService::LEAGUES[(int) $p['league']] ?? '', 'stars' => (int) $p['stars'], 'lifetime_stars' => (int) $p['lifetime_stars'],
            'country' => (string) $p['country'], 'language' => (string) $p['language'],
            'energy' => $energy, 'team' => $team,
            'friends' => ['total' => (int) $friends['total'], 'qualified' => (int) $friends['qualified']],
            'games' => ['total' => (int) $games['total'], 'week' => (int) $games['week']],
            'wallets' => $wallets, 'withdrawals' => $withdrawals,
            'exclusion' => $exclusion ? ['reason' => (string) $exclusion['reason'], 'created_at' => $iso($exclusion['created_at'])] : null,
        ];
    }

    private static function shortError(Throwable $e): string
    {
        $m = $e->getMessage();
        if (preg_match('/a foreign key constraint fails \(`[^`]+`\.`([^`]+)`/', $m, $x)) return 'the table ' . $x[1] . ' still refers to it.';
        return mb_substr($m, 0, 140);
    }

    /**
     * A private Telegram message to one member, through the same queue every
     * other bot message uses — so it is retried, counted and blocked-handled
     * exactly like a broadcast. (The directory's rich composer posts to
     * api/broadcasts.php in one-person mode; this is the plain-text path.)
     */
    private static function sendMessage(string $app, int $id, string $title, string $body): array
    {
        $detail = self::detail($app, $id);
        $telegram = (int) $detail['user']['telegram'];
        if ($detail['user']['managed']) throw new DomainException('That is a managed account — there is no real person to message.');
        if ($telegram <= 0) throw new DomainException('That account has no Telegram id, so the bot cannot reach it.');

        $root = dirname(__DIR__, 2);
        require_once $root . '/telegram_user_notifications.php';
        if (!function_exists('waizBotApiFor')) {
            @require_once $root . '/learnify/protected/config.local.php';
            @require_once $root . '/learnify/bot_functions.php';
        }
        $bot = isset(waizBotRegistry()[self::APPS[$app]['bot']]) ? self::APPS[$app]['bot'] : 'learnify';
        if (waizBotToken($bot) === '') throw new DomainException('That bot has no API token yet.');

        $db = getDB();
        waizEnsureTelegramUserNotificationSchema($db);
        $event = 'admin_dm_' . $app . '_' . $id . '_' . date('YmdHis');
        $message = '🔔 <b>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</b>'
                 . ($body !== '' ? "\n\n" . htmlspecialchars($body, ENT_QUOTES, 'UTF-8') : '');
        $db->prepare("INSERT INTO waiz_telegram_user_notifications (event_key,user_id,telegram_id,message,buttons_json,button_columns,media_json,bot,status,created_at,updated_at)
                      VALUES (?,?,?,?, '[]', 1, '[]', ?, 'pending', NOW(), NOW())")
           ->execute([$event, $app === 'learnify' ? $id : 0, $telegram, $message, $bot]);
        $sent = waizProcessTelegramUserNotifications(1, $event);
        self::log($app, 'admin_dm', $id, 'Sent "' . $title . '".');
        return [
            'success' => true,
            'message' => (int) ($sent['sent'] ?? 0) > 0
                ? 'Message delivered.'
                : 'Message queued — Telegram did not accept it yet (the member may not have started @' . waizBotUsername($bot) . ').',
        ];
    }

    private static function isManaged(string $app, int $id): bool
    {
        try {
            $db = self::db($app);
            $table = self::tableMap($app)['table'];
            if (!self::hasDummyFlag($db, $table)) return false;
            $s = $db->prepare("SELECT is_dummy FROM `{$table}` WHERE id = ?");
            $s->execute([$id]);
            return (int) $s->fetchColumn() >= 1;
        } catch (Throwable $e) { return false; }
    }

    private static function log(string $app, string $action, int $id, string $detail): void
    {
        if (!function_exists('logDashboardActivity')) return;
        try { logDashboardActivity($action, $app, $id, $detail); } catch (Throwable $e) {}
    }

    /* ===================================================================== */
    /*  HELPERS                                                               */
    /* ===================================================================== */

    public static function db(string $app): PDO
    {
        return DashboardDummyUserService::db($app);
    }

    /**
     * The dashboard bootstrap has dashTableExists(), but this service is also
     * used from a CLI test that loads no dashboard, so it carries its own.
     */
    private static function tableExists(PDO $db, string $table): bool
    {
        static $seen = [];
        $key = spl_object_id($db) . ':' . $table;
        if (!empty($seen[$key])) return true;
        try {
            $s = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
            $s->execute([$table]);
            $has = (bool) $s->fetchColumn();
            // Only a YES is remembered: Auto Bot and ledger tables appear mid-request.
            if ($has) $seen[$key] = true;
            return $has;
        } catch (Throwable $e) { return false; }
    }

    private static function columnExists(PDO $db, string $table, string $column): bool
    {
        try {
            $s = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $s->execute([$table, $column]);
            return (bool) $s->fetchColumn();
        } catch (Throwable $e) { return false; }
    }

    private static function hasDummyFlag(PDO $db, string $table): bool
    {
        /* Only a YES is remembered. The column is added the first time a
           managed account is created, so caching a NO would hide every managed
           account for the rest of the request that created the first one. */
        static $cache = [];
        if (!empty($cache[$table])) return true;
        $has = self::columnExists($db, $table, 'is_dummy');
        if ($has) $cache[$table] = true;
        return $has;
    }

    public static function avatarUrl(string $app, string $avatar): string
    {
        $avatar = trim($avatar);
        $fallback = (string) (self::APPS[$app]['logo'] ?? '../images/waiz-logo-256.png');
        if ($avatar === '' || $avatar === 'default') return $fallback;
        if (preg_match('#^(?:https?:)?//#i', $avatar) || str_starts_with($avatar, '/')) return $avatar;
        return '../' . ltrim($avatar, './');
    }
}

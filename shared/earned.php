<?php
declare(strict_types=1);
/**
 * What people EARNED across every Waiz app inside a time window.
 *
 * The Mini App Hub rail and the public site's "Top earners" tab both rank people
 * by this. It lives in one place on purpose: each surface used to carry its own
 * copy of the arithmetic, and the two disagreed about the same person.
 *
 * WINDOWS (Asia/Manila)
 *   last_week   Monday 00:00 of LAST week -> this Monday 00:00, exclusive.
 *               Ranking prizes count when credited, including last Monday's
 *               payouts for the ranking that ended that Monday.
 *   last_month  the 1st of LAST month -> now. The same idea over a month.
 *   month       the 1st of THIS month -> now.
 *   week        Monday 00:00 of THIS week -> now (the {paid_week} ticker token).
 *
 * WHAT COUNTS AS EARNED
 * Credits a player earned: activity rewards, missions, rank rewards, competition
 * prizes, bonuses, Keys converted at the end of a season. Value that only MOVES
 * is left out, because counting it would count the same money twice or credit
 * money nobody earned:
 *   operator grants   excluded for ordinary players; positive managed-account
 *                     grants count as their recorded display earnings
 *   refunds           a rejected withdrawal or a released hold coming back
 *   conversions       Waiz Cash -> points (the cash was counted when it was earned)
 *   transfers         friend gifts, account merges
 *   debits, withdrawals, and anything still pending or declined
 * These lists come from the sources actually present in the production ledgers
 * (u450699559_waiz_ding, 2026-09-09) and from the event types each app's code
 * writes — not from guesses.
 *
 * VALUE
 * Each app's points and cash convert at that app's OWN rate (wh_apps) and add up
 * per person across apps, joined on Telegram ID. Learnify Waiz Cash stays at the
 * registry's 2 = PHP1 (operator's choice, 2026-10-07), earned or not withdrawn:
 *     peso = points / points_per_peso  +  cash / cash_per_peso
 * The raw point and cash sums are returned as well, for display beside the peso
 * value — never instead of it, since they add units of different worth.
 *
 * TIME ZONES
 * Each database stamps rows on its own session clock: the main database,
 * PaldEarn and Tracearn write at +08:00, Hearnify at the server default. The
 * window start is therefore written in each connection's own clock, so it is the
 * same instant in every database instead of drifting by a server's UTC offset.
 */

require_once __DIR__ . '/app-dbs.php';

/** Only positive Telegram identities join people across apps. Synthetic ids
 * are allocated independently per database and can be identical in two apps. */
function waizEarnerKey(string $app, int $id, int $tg): string
{
    return $tg > 0 ? 'tg:' . $tg : $app . ':' . $id;
}

/** Optional on older installations: never require schema writes on a read. */
function waizEarnHasManagedFlag(PDO $db, string $table): bool
{
    static $cache = [];
    $key = spl_object_id($db) . ':' . $table;
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $st = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $st->execute([$table, 'is_dummy']);
        return $cache[$key] = (bool) $st->fetchColumn();
    } catch (Throwable $e) {
        error_log('waizEarnHasManagedFlag: ' . $e->getMessage());
        return $cache[$key] = false;
    }
}

/**
 * Real players' earnings only (2026-10-21). This used to ADMIT operator credits — "Auto Bot", "Admin…",
 * "Dashboard demo balance", "Managed account opening" — as earnings for managed (dummy) accounts, which
 * put accounts that belong to nobody among the public top earners. Now managed accounts are left out
 * entirely and operator credits never count as earnings for anyone.
 */
function waizManagedEarnFilter(PDO $db, string $app, string $kind, string $normal): string
{
    $table = ['learnify' => 'users', 'hearnify' => 'hf_users',
        'paldearn' => 'pe_users', 'tracearn' => 'tr_users'][$app];
    if (!waizEarnHasManagedFlag($db, $table)) return $normal;
    $alias = $app === 'learnify' ? ($kind === 'points' ? 'ph' : 't') : 'l';
    return "(({$normal}) AND NOT EXISTS (SELECT 1 FROM {$table} managed
            WHERE managed.id = {$alias}.user_id AND managed.is_dummy = 1))";
}

if (!function_exists('waizEarnWindowStart')) {
    /** When a window starts, in Asia/Manila. Null means "no window" (lifetime). */
    function waizEarnWindowStart(string $window, ?DateTimeImmutable $now = null): ?DateTimeImmutable
    {
        $tz  = new DateTimeZone('Asia/Manila');
        $day = ($now ?? new DateTimeImmutable('now', $tz))->setTimezone($tz)->setTime(0, 0);
        switch ($window) {
            case 'last_week':
                // ISO weeks start on Monday. Counted by hand rather than with
                // "monday this week", whose meaning on a Sunday has differed
                // between PHP versions.
                $sinceMonday = (int) $day->format('N') - 1;
                return $day->modify("-{$sinceMonday} days")->modify('-7 days');
            case 'last_month':
                return $day->modify('first day of last month');
            case 'month':
                return $day->modify('first day of this month');
            case 'week':
                $sinceMonday = (int) $day->format('N') - 1;
                return $day->modify("-{$sinceMonday} days");
        }
        return null;
    }

    /** Exclusive upper boundary: last week never includes current-week activity. */
    function waizEarnWindowEnd(string $window, ?DateTimeImmutable $now = null): ?DateTimeImmutable
    {
        return $window === 'last_week' ? waizEarnWindowStart('week', $now) : null;
    }

    function waizEarnWeekLabel(?DateTimeImmutable $now = null): string
    {
        return waizEarnWindowStart('last_week', $now)->format('M j') . ' – '
            . waizEarnWindowEnd('last_week', $now)->modify('-1 day')->format('M j, Y');
    }

    /** The window start written in one connection's own clock. */
    function waizEarnBoundary(PDO $pdo, DateTimeImmutable $start): string
    {
        $offset = 8 * 3600;
        try {
            // Both functions read the same statement time, so this is exact.
            $offset = (int) $pdo->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())')->fetchColumn();
        } catch (Throwable $e) { /* assume Manila, like every writer but one */ }
        return gmdate('Y-m-d H:i:s', $start->getTimestamp() + $offset);
    }

    /** SQL that keeps only earned credits, per ledger. Constants, never input. */
    function waizEarnFilters(): array
    {
        return [
            // Learnify points: points_history.source
            'learnify_points' => "ph.status = 'success' AND ph.points > 0 AND ph.source <> ''
                AND ph.source NOT IN ('Auto Bot', 'Waiz Cash converted to points')
                AND ph.source NOT LIKE 'System Added%'   AND ph.source NOT LIKE 'System Deducted%'
                AND ph.source NOT LIKE 'Received from %' AND ph.source NOT LIKE 'Sent to %'
                AND ph.source NOT LIKE 'Merged from%'    AND ph.source NOT LIKE 'Waiz Bet%'
                AND ph.source NOT LIKE 'Redeem%'         AND ph.source NOT LIKE '%Refund%'
                AND ph.source NOT LIKE 'Admin%'",
            // Learnify Waiz Cash: waiz_cash_transactions.description
            'learnify_cash' => "t.type = 'credit' AND t.amount > 0
                AND COALESCE(t.description, '') NOT LIKE 'Merged from%'
                AND COALESCE(t.description, '') NOT LIKE 'System Added%'
                AND COALESCE(t.description, '') NOT LIKE 'Auto Bot%'
                AND COALESCE(t.description, '') NOT LIKE 'Received from %'
                AND COALESCE(t.description, '') NOT LIKE '%convert%'
                AND COALESCE(t.description, '') NOT LIKE '%transfer%'
                AND COALESCE(t.description, '') NOT LIKE '%refund%'
                AND COALESCE(t.description, '') NOT LIKE 'Admin%'",
            // Hearnify: hf_point_ledger / hf_cash_ledger. A debit is stored as a
            // POSITIVE number with direction = 'debit', so direction is the test.
            'hearnify' => "l.direction = 'credit'
                AND l.event_type NOT LIKE 'admin%' AND l.event_type NOT LIKE '%refund%'
                AND l.event_type NOT LIKE '%transfer%' AND l.event_type NOT LIKE 'demo%'",
            // PaldEarn: pe_log.type. A released or refunded hold is not earnings.
            'paldearn' => "l.points > 0
                AND l.type NOT LIKE 'clearance%' AND l.type NOT LIKE '%refund%'
                AND l.type NOT LIKE 'admin%'     AND l.type NOT LIKE 'adjust%'
                AND l.type NOT LIKE 'test%'      AND l.type NOT IN ('transfer', 'withdraw', 'redeem')",
            // Tracearn: tr_point_ledger / tr_cash_ledger. These tables have an
            // "amount" column and no "points" column.
            'tracearn' => "l.amount > 0
                AND l.event_type NOT LIKE 'admin%' AND l.event_type NOT LIKE '%refund%'
                AND l.event_type NOT LIKE '%transfer%'",
        ];
    }

    /**
     * Everyone who earned inside the window, highest value first.
     *
     * @param array<string,array{points:float,cash:float,live:bool}> $rates per app slug
     * @return list<array{key:string,tg:int,name:string,wallet_name:string,avatar:string,
     *                    method:string,country:string,points:int,cash:float,peso:float,
     *                    apps:array<string,array{points:int,cash:float,peso:float}>}>
     */
    function waizCrossAppEarned(DateTimeImmutable $since, array $rates, int $limit = 50, ?DateTimeImmutable $until = null): array
    {
        static $cache = [];
        $ck = $since->getTimestamp() . ':' . ($until?->getTimestamp() ?? 'now') . ':' . $limit . ':' . md5((string) json_encode($rates));
        if (isset($cache[$ck])) return $cache[$ck];

        $f       = waizEarnFilters();
        $people  = [];
        $blocked = [];

        $perPeso = static function (string $slug, string $unit) use ($rates): float {
            $v = (float) ($rates[$slug][$unit] ?? 0);
            if ($v > 0) return $v;
            if ($unit === 'points') return $slug === 'hearnify' ? 1500.0 : 1000.0;
            return $slug === 'learnify' ? 2.0 : 1.0;
        };
        $isLive = static function (string $slug) use ($rates): bool {
            // Tracearn has not launched: it only counts once the registry says so.
            return isset($rates[$slug]) ? !empty($rates[$slug]['live']) : $slug !== 'tracearn';
        };

        /* One app's credits, added to the person they belong to. */
        $add = static function (string $key, int $tg, string $slug, int $pts, float $cash, array $who, ?float $phpValue = null)
            use (&$people, $perPeso): void {
            if ($pts <= 0 && $cash <= 0 && ($phpValue ?? 0) <= 0) return;
            $peso = $phpValue ?? ($pts / $perPeso($slug, 'points') + $cash / $perPeso($slug, 'cash'));
            if (!isset($people[$key])) {
                $people[$key] = ['key' => $key, 'tg' => $tg, 'name' => '', 'wallet_name' => '',
                    'avatar' => '', 'method' => '', 'country' => '',
                    'points' => 0, 'cash' => 0.0, 'peso' => 0.0, 'apps' => []];
            }
            $p = &$people[$key];
            $p['points'] += $pts;
            $p['cash']   += $cash;
            $p['peso']   += $peso;
            $p['apps'][$slug] = ['points' => $pts, 'cash' => round($cash, 2), 'peso' => round($peso, 2)];
            // The first app to know a detail supplies it. Learnify runs first, so
            // its profile wins over a sibling app's.
            if (isset($who['avatar'])) $who['avatar'] = waizPublicAvatarUrl((string) $who['avatar']);
            foreach (['name', 'wallet_name', 'avatar', 'method', 'country'] as $k) {
                if ($p[$k] === '' && !empty($who[$k])) $p[$k] = (string) $who[$k];
            }
            unset($p);
        };

        /* One ledger summed per user id: [user id => total]. */
        $sum = static function (PDO $pdo, string $sql, string $bound) use ($until): array {
            if ($until) $sql = str_replace('created_at <= NOW()', 'created_at < ?', $sql);
            $st = $pdo->prepare($sql);
            $st->execute($until ? [$bound, waizEarnBoundary($pdo, $until)] : [$bound]);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) $out[(int) $r[0]] = $r[1];
            return $out;
        };

        /* ---- Learnify / the platform: the main database ------------------ */
        if ($isLive('learnify') && function_exists('getDB')) {
            try {
                $db   = getDB();
                $b    = waizEarnBoundary($db, $since);
                $f['learnify_points'] = waizManagedEarnFilter($db, 'learnify', 'points', $f['learnify_points']);
                $f['learnify_cash'] = waizManagedEarnFilter($db, 'learnify', 'cash', $f['learnify_cash']);
                $pts  = $sum($db, "SELECT ph.user_id, SUM(ph.points) FROM points_history ph
                                    WHERE ph.created_at >= ? AND ph.created_at <= NOW() AND {$f['learnify_points']}
                                    GROUP BY ph.user_id", $b);
                $cash = $sum($db, "SELECT t.user_id, SUM(t.amount) FROM waiz_cash_transactions t
                                    WHERE t.created_at >= ? AND t.created_at <= NOW() AND {$f['learnify_cash']}
                                    GROUP BY t.user_id", $b);
                foreach (array_chunk(array_keys($pts + $cash), 500) as $chunk) {
                    $in = implode(',', array_map('intval', $chunk));
                    $rows = $db->query("SELECT id, telegram_id, tg_user_id, username, wallet_name, avatar,
                                               wallet_method, geo_country, is_admin, dashboard_role, status
                                          FROM users WHERE id IN ({$in})")->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rows as $u) {
                        $id  = (int) $u['id'];
                        $tg  = (int) ($u['telegram_id'] ?: ($u['tg_user_id'] ?: 0));
                        $key = waizEarnerKey('learnify', $id, $tg);
                        // Staff and closed accounts never rank. A merged account's
                        // history belongs to the account it was merged into.
                        if ((int) ($u['is_admin'] ?? 0) === 1
                            || in_array(strtolower((string) ($u['dashboard_role'] ?? 'user')), ['admin', 'manager'], true)
                            || in_array(strtolower((string) ($u['status'] ?? 'active')), ['suspended', 'merged'], true)) {
                            $blocked[$key] = true;
                            continue;
                        }
                        $avatar = (string) ($u['avatar'] ?? '');
                        $add($key, $tg, 'learnify', (int) ($pts[$id] ?? 0), (float) ($cash[$id] ?? 0), [
                            'name'        => (string) ($u['username'] ?? ''),
                            'wallet_name' => (string) ($u['wallet_name'] ?? ''),
                            'avatar'      => $avatar === 'default' ? '' : $avatar,
                            'method'      => (string) ($u['wallet_method'] ?? ''),
                            'country'     => (string) ($u['geo_country'] ?? ''),
                        ]);
                    }
                }
            } catch (Throwable $e) { error_log('waizCrossAppEarned(learnify): ' . $e->getMessage()); }
        }

        /* ---- Hearnify: its own database ------------------------------------ */
        if ($isLive('hearnify')) {
            try {
                if ($h = waizHearnifyPdo()) {
                    $b    = waizEarnBoundary($h, $since);
                    $hfPoints = waizManagedEarnFilter($h, 'hearnify', 'points', $f['hearnify']);
                    $hfCash = waizManagedEarnFilter($h, 'hearnify', 'cash', $f['hearnify']);
                    $pts  = $sum($h, "SELECT l.user_id, SUM(l.points) FROM hf_point_ledger l
                                       WHERE l.created_at >= ? AND l.created_at <= NOW() AND l.points > 0 AND {$hfPoints}
                                       GROUP BY l.user_id", $b);
                    $cash = $sum($h, "SELECT l.user_id, SUM(l.amount) FROM hf_cash_ledger l
                                       WHERE l.created_at >= ? AND l.created_at <= NOW() AND l.amount > 0 AND {$hfCash}
                                       GROUP BY l.user_id", $b);
                    foreach (array_chunk(array_keys($pts + $cash), 500) as $chunk) {
                        $in = implode(',', array_map('intval', $chunk));
                        $rows = $h->query("SELECT id, telegram_id, username, first_name, country_code, status, photo_url
                                             FROM hf_users WHERE id IN ({$in})")->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($rows as $u) {
                            $id  = (int) $u['id'];
                            $tg  = (int) ($u['telegram_id'] ?? 0);
                            $key = waizEarnerKey('hearnify', $id, $tg);
                            if (in_array(strtolower((string) ($u['status'] ?? 'active')), ['banned', 'suspended', 'blocked'], true)) {
                                $blocked[$key] = true;
                                continue;
                            }
                            $add($key, $tg, 'hearnify', (int) ($pts[$id] ?? 0), (float) ($cash[$id] ?? 0), [
                                'name'    => (string) (($u['username'] ?? '') !== '' ? $u['username'] : ($u['first_name'] ?? '')),
                                'avatar'  => (string) ($u['photo_url'] ?? ''),
                                'country' => (string) ($u['country_code'] ?? ''),
                            ]);
                        }
                    }
                }
            } catch (Throwable $e) { error_log('waizCrossAppEarned(hearnify): ' . $e->getMessage()); }
        }

        /* ---- PaldEarn: its own database and its own Hostinger user ---------- */
        if ($isLive('paldearn')) {
            try {
                if ($pd = waizPaldearnPdo()) {
                    // PaldEarn writes on a +08:00 session; read on the same clock.
                    try { $pd->exec("SET time_zone = '+08:00'"); } catch (Throwable $e) {}
                    $b   = waizEarnBoundary($pd, $since);
                    $f['paldearn'] = waizManagedEarnFilter($pd, 'paldearn', 'points', $f['paldearn']);
                    $pts = $sum($pd, "SELECT l.user_id, SUM(l.points) FROM pe_log l
                                       WHERE l.created_at >= ? AND l.created_at <= NOW() AND {$f['paldearn']}
                                       GROUP BY l.user_id", $b);
                    require_once dirname(__DIR__).'/paldearn/bootstrap.php';
                    $newPald=[];
                    foreach(\PaldEarn\ValuationService::earnedSince($since->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'),$until?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s')) as $earned)$newPald[(int)$earned['user_id']]=(int)$earned['usd_nano'];
                    foreach (array_chunk(array_keys($pts+$newPald), 500) as $chunk) {
                        $in = implode(',', array_map('intval', $chunk));
                        $rows = $pd->query("SELECT id, tg_id, username, avatar, geo_country
                                              FROM pe_users WHERE id IN ({$in})")->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($rows as $u) {
                            $id  = (int) $u['id'];
                            $tg  = (int) ($u['tg_id'] ?? 0);
                            $key = waizEarnerKey('paldearn', $id, $tg);
                            $add($key, $tg, 'paldearn', (int) ($pts[$id] ?? 0), 0.0, [
                                'name'    => (string) ($u['username'] ?? ''),
                                'avatar'  => (string) ($u['avatar'] ?? ''),
                                'country' => (string) ($u['geo_country'] ?? ''),
                            ],(int)($pts[$id]??0)/1000+(\PaldEarn\ValuationService::phpValue($newPald[$id]??0)??0));
                        }
                    }
                }
            } catch (Throwable $e) { error_log('waizCrossAppEarned(paldearn): ' . $e->getMessage()); }
        }

        /* ---- Tracearn: gated on the registry, joins in by itself at launch -- */
        if ($isLive('tracearn')) {
            try {
                if ($tr = waizTracearnPdo()) {
                    try { $tr->exec("SET time_zone = '+08:00'"); } catch (Throwable $e) {}
                    $b    = waizEarnBoundary($tr, $since);
                    $trPoints = waizManagedEarnFilter($tr, 'tracearn', 'points', $f['tracearn']);
                    $trCash = waizManagedEarnFilter($tr, 'tracearn', 'cash', $f['tracearn']);
                    $pts  = $sum($tr, "SELECT l.user_id, SUM(l.amount) FROM tr_point_ledger l
                                        WHERE l.created_at >= ? AND l.created_at <= NOW() AND {$trPoints}
                                        GROUP BY l.user_id", $b);
                    $cash = $sum($tr, "SELECT l.user_id, SUM(l.amount) FROM tr_cash_ledger l
                                        WHERE l.created_at >= ? AND l.created_at <= NOW() AND {$trCash}
                                        GROUP BY l.user_id", $b);
                    foreach (array_chunk(array_keys($pts + $cash), 500) as $chunk) {
                        $in = implode(',', array_map('intval', $chunk));
                        $rows = $tr->query("SELECT id, telegram_id, username, avatar_url, country, status
                                              FROM tr_users WHERE id IN ({$in})")->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($rows as $u) {
                            $id  = (int) $u['id'];
                            $tg  = (int) ($u['telegram_id'] ?? 0);
                            $key = waizEarnerKey('tracearn', $id, $tg);
                            if (in_array(strtolower((string) ($u['status'] ?? 'active')), ['banned', 'suspended'], true)) {
                                $blocked[$key] = true;
                                continue;
                            }
                            $add($key, $tg, 'tracearn', (int) ($pts[$id] ?? 0), (float) ($cash[$id] ?? 0), [
                                'name'    => (string) ($u['username'] ?? ''),
                                'avatar'  => (string) ($u['avatar_url'] ?? ''),
                                'country' => (string) ($u['country'] ?? ''),
                            ]);
                        }
                    }
                }
            } catch (Throwable $e) { error_log('waizCrossAppEarned(tracearn): ' . $e->getMessage()); }
        }

        /* Promoters (rebuilt 2026-11-19) earns US micro-dollars: clip rewards, agent earnings from friends' ads and
         * missions. Carried-over balances, manual adjustments, payouts and voided credits are not earnings here. */
        if ($isLive('promoters')) {
            try {
                if ($db = waizPromotersPdo()) {
                    $endFilter = $until ? 'l.created_at < ?' : 'l.created_at <= NOW()';
                    $st = $db->prepare("SELECT m.id, m.telegram_id, m.tg_username, m.first_name, m.country, m.status, SUM(l.amount_micro) micro
                        FROM pm_ledger l JOIN pm_members m ON m.id = l.member_id
                        WHERE l.kind IN ('ads','clip','mission') AND l.state <> 'void' AND l.amount_micro > 0
                        AND l.created_at >= ? AND {$endFilter}
                        GROUP BY m.id, m.telegram_id, m.tg_username, m.first_name, m.country, m.status");
                    $st->execute($until ? [waizEarnBoundary($db, $since), waizEarnBoundary($db, $until)] : [waizEarnBoundary($db, $since)]);
                    $usdPerPhp = \Waiz\Promoters\App\Cash::usdPerPhp();
                    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $u) {
                        if (in_array(strtolower((string) $u['status']), ['banned','restricted'], true)) continue;
                        $tg = (int) $u['telegram_id'];
                        $add(waizEarnerKey('promoters', (int) $u['id'], $tg), $tg, 'promoters', 0, 0,
                            ['name' => (string) ($u['tg_username'] ?: $u['first_name']), 'country' => (string) $u['country']],
                            (int) $u['micro'] / 1000000 / $usdPerPhp);
                    }
                }
            } catch (Throwable $e) { error_log('waizCrossAppEarned(promoters): ' . $e->getMessage()); }
        }

        /* ---- rank ------------------------------------------------------------ */
        foreach (array_keys($blocked) as $k) unset($people[$k]);
        $out = array_values($people);
        usort($out, static fn(array $a, array $b): int => ($b['peso'] <=> $a['peso']) ?: strcmp($a['key'], $b['key']));
        if ($limit > 0) $out = array_slice($out, 0, $limit);
        foreach ($out as &$p) {
            $p['peso'] = round($p['peso'], 2);
            $p['cash'] = round($p['cash'], 2);
        }
        unset($p);
        return $cache[$ck] = $out;
    }
}

if (!function_exists('waizPublicAvatarUrl')) {
    /**
     * A stored avatar as a URL any page can show (2026-10-04), or ''.
     * Telegram (t.me/i/userpic) and Google photos are https already; an upload
     * stored as "uploads/avatars/x.jpg" lives at the site root; "default" and
     * anything else is no photo — the initial shows instead.
     */
    function waizPublicAvatarUrl(?string $raw): string
    {
        $v = trim((string) $raw);
        if ($v === '' || strtolower($v) === 'default') return '';
        if (preg_match('~^https://[^\s"\'<>]{4,500}$~i', $v)) return $v;
        if (preg_match('~^http://(t\.me|[a-z0-9-]+\.googleusercontent\.com)/[^\s"\'<>]{1,480}$~i', $v)) return 'https://' . substr($v, 7);
        $v = ltrim($v, '/');
        if (preg_match('~^(?:learnify/)?uploads/[A-Za-z0-9_./-]{1,200}\.(?:jpe?g|png|gif|webp)$~i', $v) && !str_contains($v, '..')) {
            return '/' . preg_replace('~^learnify/~', '', $v);
        }
        return '';
    }
}

if (!function_exists('waizCrossAppPaidOut')) {
    /**
     * Pesos sent to real players (2026-10-21: one rule for every public figure — shared/payout-transparency.php).
     * With $since, only what was sent from that moment on. Tracearn has not launched and is not counted.
     *
     * @param list<string>|null $slugs apps to include; null = every launched app
     */
    function waizCrossAppPaidOut(?DateTimeImmutable $since = null, ?array $slugs = null): float
    {
        require_once __DIR__ . '/payout-transparency.php';
        if ($since === null) return waizPayoutSentPhp($slugs);
        $days = max(1, (int) ceil((time() - $since->getTimestamp()) / 86400));
        $t = waizPayoutTransparency($days);
        $sum = 0.0;
        foreach ($t['apps'] as $slug => $a) if ($slugs === null || in_array($slug, $slugs, true)) $sum += (float) $a['recent_php'];
        return floor($sum * 100) / 100;
    }
}

if (!function_exists('waizRegistryRates')) {
    /**
     * Each app's economy from the registry (wh_apps): slug => points per peso,
     * cash per peso, and whether it is live. The same rows the rail and the
     * public page convert with. If the registry cannot be read, the rates the
     * apps actually run on — never invented numbers.
     *
     * @return array<string,array{points:float,cash:float,live:bool}>
     */
    function waizRegistryRates(): array
    {
        static $rates = null;
        if ($rates !== null) return $rates;
        $rates = [];
        try {
            if ($db = waizMainPdo()) {
                foreach ($db->query('SELECT slug, points_per_peso, cash_per_peso, is_active, status FROM wh_apps') as $r) {
                    $rates[(string) $r['slug']] = [
                        'points' => max(0.0001, (float) $r['points_per_peso']),
                        'cash'   => max(0.0001, (float) $r['cash_per_peso']),
                        'live'   => (int) $r['is_active'] === 1
                                    && in_array((string) $r['status'], ['active', 'maintenance'], true),
                    ];
                }
            }
        } catch (Throwable $e) { error_log('waizRegistryRates: ' . $e->getMessage()); }
        return $rates = $rates ?: [
            'learnify' => ['points' => 1000.0, 'cash' => 2.0, 'live' => true],
            'hearnify' => ['points' => 1500.0, 'cash' => 1.0, 'live' => true],
            'paldearn' => ['points' => 1000.0, 'cash' => 1.0, 'live' => true],
        ];
    }
}

if (!function_exists('waizBuiltinBalanceSources')) {
    /**
     * Where the apps that already exist keep their members' balances.
     *
     * Plain data, read by exactly the same generic reader as any app added later
     * (waizReadBalanceSource). An app created afterwards needs no code: its
     * source is set in Dashboard → Mini App Hub → Apps → Members' balances and
     * stored in wh_apps.balance_source. A source set there also replaces the
     * built-in one below, should an existing app's tables ever change.
     *
     *   db        'main' = the platform database; 'own' = the app's own database
     *   table     the users table
     *   points    the points balance column (optional when cash is set)
     *   cash      the cash balance column (optional)
     *   telegram  the Telegram ID column (optional; the key that joins apps)
     *   staff     a flag column; a row where it is 1 is staff and never counts
     *   exclude   column => values; a row whose value is listed never counts
     */
    function waizBuiltinBalanceSources(): array
    {
        return [
            'learnify' => ['db' => 'main', 'table' => 'users', 'points' => 'points', 'cash' => 'waiz_cash',
                'telegram' => 'telegram_id', 'staff' => 'is_admin',
                'exclude' => ['dashboard_role' => ['admin', 'manager'], 'status' => ['suspended', 'merged']]],
            'hearnify' => ['db' => 'own', 'table' => 'hf_users', 'points' => 'points_balance', 'cash' => 'cash_balance',
                'telegram' => 'telegram_id', 'exclude' => ['status' => ['banned', 'suspended', 'blocked']]],
            'paldearn' => ['db' => 'own', 'table' => 'pe_users', 'points' => 'points', 'cash' => null,
                'telegram' => 'tg_id'],
            'tracearn' => ['db' => 'own', 'table' => 'tr_users', 'points' => 'points', 'cash' => 'trace_cash',
                'telegram' => 'telegram_id', 'exclude' => ['status' => ['banned', 'suspended']]],
        ];
    }
}

if (!function_exists('waizNormalizeBalanceSource')) {
    /**
     * A balance source, cleaned. Every table and column must be a plain SQL
     * name; exclusion values become lower-case strings. Returns [source, ''] or
     * [null, the reason] — a bad name is refused, never quoted into SQL.
     *
     * @param array<string,mixed>|string|null $raw
     * @return array{0:?array, 1:string}
     */
    function waizNormalizeBalanceSource($raw): array
    {
        if (is_string($raw)) $raw = trim($raw) === '' ? null : json_decode($raw, true);
        if (!is_array($raw)) return [null, 'No balance source is set.'];

        $name = static function ($v): ?string {
            $v = trim((string) $v);
            return preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,63}$/', $v) ? $v : null;
        };
        $src = ['db' => ($raw['db'] ?? 'own') === 'main' ? 'main' : 'own', 'exclude' => []];
        foreach (['table', 'points', 'cash', 'telegram', 'staff'] as $k) {
            $given = trim((string) ($raw[$k] ?? ''));
            if ($given === '') { $src[$k] = null; continue; }
            $src[$k] = $name($given);
            if ($src[$k] === null) return [null, "\"{$given}\" is not a valid table or column name."];
        }
        foreach ((array) ($raw['exclude'] ?? []) as $col => $values) {
            $c = $name($col);
            if ($c === null) return [null, "\"{$col}\" is not a valid column name."];
            $list = is_array($values) ? $values : explode(',', (string) $values);
            $list = array_values(array_unique(array_filter(array_map(
                static fn($v): string => mb_strtolower(trim((string) $v)), $list), 'strlen')));
            if ($list) $src['exclude'][$c] = array_slice($list, 0, 20);
        }
        if ($src['table'] === null) return [null, 'Name the table that holds the users.'];
        if ($src['points'] === null && $src['cash'] === null) return [null, 'Name a points column, a cash column, or both.'];
        return [$src, ''];
    }
}

if (!function_exists('waizAppPdo')) {
    /**
     * One app's database. 'main' is the platform database. The four existing
     * apps have their own connectors; any other app is opened from
     * protected/<slug>.local.php, which returns either
     *     ['dsn' => 'mysql:host=…;dbname=…;charset=utf8mb4', 'user' => …, 'pass' => …]
     * or  ['db_host' => …, 'db_name' => …, 'db_user' => …, 'db_pass' => …]
     * — the two shapes Tracearn's and Hearnify's files already use. Null when it
     * cannot be opened; it never throws.
     */
    function waizAppPdo(string $slug, string $db = 'own'): ?PDO
    {
        if ($db === 'main') return waizMainPdo();
        switch ($slug) {
            case 'learnify': return waizMainPdo();
            case 'hearnify': return waizHearnifyPdo();
            case 'paldearn': return waizPaldearnPdo();
            case 'tracearn': return waizTracearnPdo();
        }
        static $pool = [];
        if (array_key_exists($slug, $pool)) return $pool[$slug];
        $pool[$slug] = null;
        if (!preg_match('/^[a-z0-9-]{2,40}$/', $slug)) return null;
        $file = WAIZ_ROOT . '/protected/' . $slug . '.local.php';
        if (!is_file($file)) return null;
        try {
            $c = require $file;
            if (!is_array($c)) return null;
            $dsn = (string) ($c['dsn'] ?? '');
            if ($dsn === '' && !empty($c['db_name'])) {
                $dsn = 'mysql:host=' . ($c['db_host'] ?? '127.0.0.1') . ';dbname=' . $c['db_name'] . ';charset=utf8mb4';
            }
            if ($dsn === '') return null;
            $pool[$slug] = new PDO($dsn,
                (string) ($c['user'] ?? $c['db_user'] ?? ''), (string) ($c['pass'] ?? $c['db_pass'] ?? ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
        } catch (Throwable $e) {
            error_log('waizAppPdo(' . $slug . '): ' . $e->getMessage());
            $pool[$slug] = null;
        }
        return $pool[$slug];
    }
}

if (!function_exists('waizReadBalanceSource')) {
    /**
     * Add up one app's balances from its source.
     *
     * Every name is checked against the live schema before it is used, so a
     * typo reports itself ("Column pts was not found") instead of quietly
     * counting nothing, and only a verified name ever reaches the SQL. Negative
     * balances count as zero; exclusion values are bound parameters.
     *
     * @return array{ok:bool, points:int, cash:float, holders:int, error:string}
     */
    function waizReadBalanceSource(?PDO $pdo, array $src): array
    {
        $fail = static fn(string $m): array => ['ok' => false, 'points' => 0, 'cash' => 0.0, 'holders' => 0, 'error' => $m];
        if (!$pdo) return $fail('Its database could not be opened.');
        try {
            $st = $pdo->prepare('SELECT LOWER(COLUMN_NAME) FROM information_schema.COLUMNS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
            $st->execute([(string) $src['table']]);
            $columns = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
            if (!$columns) return $fail("Table {$src['table']} was not found.");
            $needed = array_filter([$src['points'] ?? null, $src['cash'] ?? null, $src['staff'] ?? null]);
            foreach (array_merge($needed, array_keys($src['exclude'] ?? [])) as $col) {
                if (!isset($columns[strtolower($col)])) return $fail("Column {$col} was not found in {$src['table']}.");
            }

            $q     = static fn(string $n): string => '`' . $n . '`';
            $pts   = !empty($src['points']) ? 'GREATEST(COALESCE(' . $q($src['points']) . ',0),0)' : '0';
            $cash  = !empty($src['cash'])   ? 'GREATEST(COALESCE(' . $q($src['cash'])   . ',0),0)' : '0';
            $where = [];
            $args  = [];
            if (!empty($src['staff'])) $where[] = 'COALESCE(' . $q($src['staff']) . ',0) = 0';
            foreach (($src['exclude'] ?? []) as $col => $values) {
                $where[] = 'LOWER(COALESCE(' . $q($col) . ",'')) NOT IN (" . implode(',', array_fill(0, count($values), '?')) . ')';
                foreach ($values as $v) $args[] = $v;
            }
            $table = $q($src['table']);
            $sql = "SELECT COALESCE(SUM({$pts}),0), COALESCE(SUM({$cash}),0),
                           COALESCE(SUM(({$pts}) > 0 OR ({$cash}) > 0),0)
                      FROM {$table}" . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
            $st = $pdo->prepare($sql);
            $st->execute($args);
            $r = $st->fetch(PDO::FETCH_NUM) ?: [0, 0, 0];
            return ['ok' => true, 'points' => (int) $r[0], 'cash' => round((float) $r[1], 2),
                    'holders' => (int) $r[2], 'error' => ''];
        } catch (Throwable $e) {
            error_log('waizReadBalanceSource(' . ($src['table'] ?? '?') . '): ' . $e->getMessage());
            return $fail('The balances could not be read: ' . $e->getMessage());
        }
    }
}

if (!function_exists('waizBalanceSources')) {
    /**
     * Every registered app and where its members' balances are read from: the
     * source set in the dashboard (wh_apps.balance_source) when there is one,
     * otherwise the built-in one. An app with neither is listed with the reason
     * — it is never silently left out of a total.
     *
     * @return array<string,array{name:string, live:bool, source:?array, origin:string, error:string}>
     */
    function waizBalanceSources(): array
    {
        static $out = null;
        if ($out !== null) return $out;
        $out = [];
        $builtin = waizBuiltinBalanceSources();
        $rows = [];
        try {
            if ($db = waizMainPdo()) {
                $has = (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wh_apps'
                                            AND COLUMN_NAME = 'balance_source'")->fetchColumn() > 0;
                $rows = $db->query('SELECT slug, name, is_active, status, '
                                   . ($has ? 'balance_source' : 'NULL AS balance_source')
                                   . ' FROM wh_apps ORDER BY sort_order, id')->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (Throwable $e) { error_log('waizBalanceSources: ' . $e->getMessage()); }
        if (!$rows) {
            // No registry yet (a fresh install): the apps that exist, as launched.
            foreach (array_keys($builtin) as $slug) {
                $rows[] = ['slug' => $slug, 'name' => ucfirst($slug), 'is_active' => $slug === 'tracearn' ? 0 : 1,
                           'status' => $slug === 'tracearn' ? 'coming_soon' : 'active', 'balance_source' => null];
            }
        }
        foreach ($rows as $r) {
            $slug = (string) $r['slug'];
            $source = null;
            $origin = 'none';
            $error = '';
            if (trim((string) ($r['balance_source'] ?? '')) !== '') {
                [$source, $error] = waizNormalizeBalanceSource((string) $r['balance_source']);
                if ($source) $origin = 'dashboard';
            }
            if (!$source && isset($builtin[$slug])) {
                [$source] = waizNormalizeBalanceSource($builtin[$slug]);
                $origin = 'built-in';
                $error = '';
            }
            $out[$slug] = [
                'name'   => (string) ($r['name'] ?? $slug),
                'live'   => (int) $r['is_active'] === 1 && in_array((string) $r['status'], ['active', 'maintenance'], true),
                'source' => $source,
                'origin' => $origin,
                'error'  => $source ? '' : ($error !== '' ? $error : "Not counted yet: set where its members' balances are kept."),
            ];
        }
        return $out;
    }
}

if (!function_exists('waizCrossAppBalanceValue')) {
    /**
     * What every member holds right now, across EVERY registered app, in pesos
     * — the figure behind "… paid out to members so far".
     *
     * Each live app's point and cash balances are added up from its balance
     * source (waizBalanceSources: built in for the existing apps, set in the
     * dashboard for any app added later), converted at that app's registry
     * rate, then the apps are added together:
     *
     *     peso = Σ points / points_per_peso  +  Σ cash / cash_per_peso
     *
     * e.g. 54,000,000 points at 1,000 = ₱1 is ₱54,000. Staff and closed
     * accounts never count and a negative balance counts as zero. The total is
     * rounded DOWN to the centavo. A live app whose balances cannot be read is
     * listed under 'problems' with the reason — never silently dropped.
     *
     * @param array<string,array{points:float,cash:float,live:bool}>|null $rates
     * @return array{peso:float, points:int, cash:float, holders:int,
     *               apps:array<string,array{name:string,points:int,cash:float,peso:float,holders:int,origin:string}>,
     *               problems:array<string,string>}
     */
    function waizCrossAppBalanceValue(?array $rates = null): array
    {
        static $cache = [];
        $rates ??= waizRegistryRates();
        $ck = md5((string) json_encode($rates));
        if (isset($cache[$ck])) return $cache[$ck];

        $per = static function (string $slug, string $unit) use ($rates): float {
            $v = (float) ($rates[$slug][$unit] ?? 0);
            if ($v > 0) return $v;
            if ($unit === 'points') return $slug === 'hearnify' ? 1500.0 : 1000.0;
            return $slug === 'learnify' ? 2.0 : 1.0;
        };

        $apps = [];
        $problems = [];
        foreach (waizBalanceSources() as $slug => $app) {
            $live = isset($rates[$slug]) ? !empty($rates[$slug]['live']) : $app['live'];
            if (!$live) continue;                                   // not open to members yet
            if (!$app['source']) { $problems[$slug] = $app['error']; continue; }
            $read = waizReadBalanceSource(waizAppPdo($slug, $app['source']['db']), $app['source']);
            if (!$read['ok']) { $problems[$slug] = $read['error']; continue; }
            $apps[$slug] = [
                'name'    => $app['name'],
                'points'  => $read['points'],
                'cash'    => $read['cash'],
                'holders' => $read['holders'],
                'peso'    => $read['points'] / $per($slug, 'points') + $read['cash'] / $per($slug, 'cash'),
                'origin'  => $app['origin'],
            ];
        }

        $peso = 0.0; $points = 0; $cash = 0.0; $holders = 0;
        foreach ($apps as $slug => $a) {
            $peso += $a['peso'];
            $points += $a['points'];
            $cash += $a['cash'];
            $holders += $a['holders'];
            $apps[$slug]['peso'] = round($a['peso'], 2);
        }
        if ($problems) error_log('waizCrossAppBalanceValue: not counted — ' . json_encode($problems));
        return $cache[$ck] = [
            'peso'     => floor($peso * 100) / 100,
            'points'   => $points,
            'cash'     => round($cash, 2),
            'holders'  => $holders,
            'apps'     => $apps,
            'problems' => $problems,
        ];
    }
}

if (!function_exists('waizCrossAppCreditedValue')) {
    /**
     * The value credited to members inside a window, across every app: every
     * earner's figure from waizCrossAppEarned() added up. Rounded down.
     */
    function waizCrossAppCreditedValue(DateTimeImmutable $since, ?array $rates = null): float
    {
        $sum = 0.0;
        foreach (waizCrossAppEarned($since, $rates ?? waizRegistryRates(), 0) as $p) $sum += (float) $p['peso'];
        return floor($sum * 100) / 100;
    }
}

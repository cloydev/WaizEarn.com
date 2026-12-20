<?php
declare(strict_types=1);

/**
 * Money maths and the cross-app leaderboard.
 *
 * The conversion the user must never have to think about:
 *   1,000 points  = P1     -> 100,000 pts = P100
 *   2 Waiz Cash   = P1     -> 120 WC      = P60
 *   combined                              = P160
 *
 * Rates come from wh_settings, never hard-coded in JS.
 */

require_once dirname(__DIR__, 2) . '/shared/earned.php';

function whPointsToPeso(int $points, float $perPeso): float
{
    return $perPeso > 0 ? $points / $perPeso : 0.0;
}

function whCashToPeso(float $cash, float $perPeso): float
{
    return $perPeso > 0 ? $cash / $perPeso : 0.0;
}

/** A full handle is never exposed: juan_dela_cruz becomes @juan...uz. */
function whMaskHandle(string $handle): string
{
    $handle = ltrim(trim($handle), '@');
    if ($handle === '') return '@earner';
    // Short handles used to be shown in full ("@juan"). One rule everywhere now:
    // juandela → j******a (shared/public-names.php).
    require_once dirname(__DIR__, 2) . '/shared/public-names.php';
    return '@' . waizMaskPublicName($handle);
}

/**
 * The public rail always covers the completed Monday–Sunday week.
 */
function whRailPeriod(): string
{
    return 'last_week';
}

/** A label that honestly names what each period's figures cover. */
function whRailDefaultLabel(string $period): string
{
    return [
        'last_week'  => 'Top Earners · Last Week',
        'last_month' => 'Top earners since last month',
        'month'      => 'Top earners this month',
        'lifetime'   => 'All-time earned',
    ][$period] ?? 'Top earners';
}

/**
 * Each app's share of one person's total, as money in the viewer's currency,
 * largest first: [{slug, name, accent, peso_raw, money}].
 *
 * The rail used to print the raw sums ("26.6K pts · 451 cash"), which added
 * units of different worth across apps — Learnify cash is 2 to the peso,
 * Hearn Cash is 1 — so the line beside a total never added up to it. Every
 * part here is already converted at its own app's rate and the parts sum to
 * the total.
 *
 * @param array<string,mixed> $apps slug => ['peso' => float, ...]
 */
function whEarnParts(array $apps): array
{
    $parts = [];
    foreach ($apps as $slug => $a) {
        $peso = is_array($a) ? (float) ($a['peso'] ?? 0) : 0.0;
        if ($peso <= 0) continue;
        $meta = whAppMeta((string) $slug);
        $parts[] = ['slug' => (string) $slug, 'name' => $meta['name'], 'accent' => $meta['accent'],
                    'peso_raw' => round($peso, 2), 'money' => whMoneyPair($peso)['peso']];
    }
    usort($parts, static fn(array $x, array $y): int => $y['peso_raw'] <=> $x['peso_raw']);
    return $parts;
}

/** "Learnify ₱15,000 · Hearnify ₱5,310" — a row's tooltip and screen-reader text. */
function whEarnBreakdown(array $parts): string
{
    return implode(' · ', array_map(static fn(array $p): string => $p['name'] . ' ' . $p['money'], $parts));
}

/**
 * Aggregate every app's ledger rows into ONE peso total per earner.
 *
 * $period is 'lifetime' (period_start IS NULL), 'month' (rows dated inside the
 * current calendar month), or a window — 'last_week' / 'last_month' — which the
 * curated ledger cannot express and so always reads the apps directly. The rail
 * label and this filter are set together in the dashboard, so a label that names
 * a period always describes figures that actually cover it.
 */
function whTopEarners(int $limit = 5, string $period = 'lifetime'): array
{
    return whLiveEarners(max(1, min(50, $limit)), $period);
}

/**
 * The rail's numbers read straight from the apps, writing nothing.
 *
 * wh_earners / wh_earnings_ledger is a CURATED snapshot: it holds only what
 * whSyncLiveEarnings() last put there, and that runs from a cron. On a fresh
 * deployment the tables do not exist at all — the production dump contains no
 * wh_* table of any kind — so the rail had nothing to show and fell back to
 * whatever happened to be seeded. That is the money that looked random.
 *
 * A window ('last_week', 'last_month', 'month') is what people EARNED inside it,
 * from every app's ledger — shared/earned.php, the same function the public
 * site's Top earners tab uses, so the hub and the landing page can no longer
 * disagree. 'lifetime' is what every account holds now, from the balances.
 *
 * @return array<int,array{tg:int,name:string,points:int,cash:float,peso:float,apps:array<string,mixed>}>
 */
function whLiveEarnerRows(string $period = 'lifetime', int $limitPerApp = 2000): array
{
    require_once dirname(__DIR__, 2) . '/shared/app-dbs.php';

    // Per-app rates from the registry. An app's economy is its own, and applying
    // one global points_per_peso to all of them was the second way the rail lied.
    $rate = [];
    try {
        foreach (whRows('SELECT slug, points_per_peso, cash_per_peso, is_active, status FROM wh_apps') as $a) {
            $rate[(string) $a['slug']] = [
                'p'    => max(0.0001, (float) $a['points_per_peso']),
                'c'    => max(0.0001, (float) $a['cash_per_peso']),
                'live' => ((int) $a['is_active'] === 1
                           && in_array((string) $a['status'], ['active', 'maintenance'], true)),
            ];
        }
    } catch (Throwable $e) { error_log('whLiveEarnerRows rates: ' . $e->getMessage()); }
    $rate['learnify'] ??= ['p' => 1000, 'c' => 2, 'live' => true];
    $rate['hearnify'] ??= ['p' => 1500, 'c' => 1, 'live' => true];
    $rate['paldearn'] ??= ['p' => 1000, 'c' => 1, 'live' => true];

    /* A window: what people earned inside it. */
    $start = waizEarnWindowStart($period);
    if ($start !== null) {
        $rates = [];
        foreach ($rate as $slug => $r) {
            $rates[$slug] = ['points' => (float) $r['p'], 'cash' => (float) $r['c'], 'live' => !empty($r['live'])];
        }
        // Everyone, not only the top rows: "Your rank" is read off this same
        // list. The engine sums every earner either way; whLiveEarners() slices.
        return waizCrossAppEarned($start, $rates, 0, waizEarnWindowEnd($period));
    }

    /* Lifetime: what every account holds now. Real players only (2026-10-21): managed (is_dummy) accounts never
       appear — the windowed engine already leaves them out, and this branch read balances directly. */
    $people = [];
    $realOnly = static fn(?PDO $db, string $table, string $alias = ''): string =>
        ($db && waizEarnHasManagedFlag($db, $table)) ? ' AND COALESCE(' . ($alias !== '' ? $alias . '.' : '') . 'is_dummy,0) = 0' : '';
    // The main database through whichever connection this page has (the hub's whDb(), the site's getDB()).
    $mainDb = null;
    try { $mainDb = function_exists('whDb') ? whDb() : (function_exists('getDB') ? getDB() : waizMainPdo()); } catch (Throwable $e) { $mainDb = null; }
    $add = static function (array &$people, $tg, string $name, float $pts, float $cash, float $peso, string $slug, string $avatar = '', int $id = 0): void {
        $tg = (int) $tg;
        if ($peso <= 0) return;
        $key = waizEarnerKey($slug, $id, $tg);
        $people[$key] ??= ['key' => $key, 'tg' => $tg, 'name' => '', 'avatar' => '', 'points' => 0, 'cash' => 0.0, 'peso' => 0.0, 'apps' => []];
        $people[$key]['points'] += (int) $pts;
        $people[$key]['cash']   += $cash;
        $people[$key]['peso']   += $peso;
        if ($people[$key]['name'] === '' && $name !== '') $people[$key]['name'] = $name;
        if ($people[$key]['avatar'] === '') $people[$key]['avatar'] = waizPublicAvatarUrl($avatar);
        // Same shape as the windowed engine, so the rail can show each app's share.
        $people[$key]['apps'][$slug] = ['points' => (int) $pts, 'cash' => round($cash, 2), 'peso' => round($peso, 2)];
    };

    /* Learnify and the platform: the main database, u450699559_waiz_ding. */
    if (!empty($rate['learnify']['live'])) {
        try {
            $q = 'SELECT id, COALESCE(NULLIF(telegram_id,0), NULLIF(tg_user_id,0)) AS tg,
                         username AS name, COALESCE(points,0) AS points, COALESCE(waiz_cash,0) AS cash, avatar
                    FROM users
                   WHERE COALESCE(is_admin,0) = 0
                     AND LOWER(COALESCE(dashboard_role,"user")) NOT IN ("admin","manager")
                     AND LOWER(COALESCE(status,"active")) NOT IN ("suspended","merged")
                     AND (COALESCE(points,0) > 0 OR COALESCE(waiz_cash,0) > 0)' . $realOnly($mainDb, 'users') . '
                   ORDER BY id ASC';
            foreach (whRows($q) as $x) {
                $add($people, $x['tg'], (string) ($x['name'] ?? ''), (float) $x['points'], (float) $x['cash'],
                    (float) $x['points'] / $rate['learnify']['p'] + (float) $x['cash'] / $rate['learnify']['c'],
                    'learnify', (string) ($x['avatar'] ?? ''), (int) $x['id']);
            }
        } catch (Throwable $e) { error_log('whLiveEarnerRows(learnify): ' . $e->getMessage()); }
    }

    /* Hearnify: its own database. */
    if (!empty($rate['hearnify']['live'])) {
        try {
            if ($h = waizHearnifyPdo()) {
                $q = 'SELECT id, telegram_id AS tg, COALESCE(NULLIF(username,""),first_name,"Listener") AS name,
                             COALESCE(points_balance,0) AS points, COALESCE(cash_balance,0) AS cash, photo_url
                        FROM hf_users WHERE LOWER(COALESCE(status,"active")) NOT IN ("banned","suspended","blocked")' . $realOnly($h, 'hf_users') . '
                       ORDER BY id ASC';
                foreach ($h->query($q) as $x) {
                    $add($people, $x['tg'], (string) ($x['name'] ?? ''), (float) $x['points'], (float) $x['cash'],
                        (float) $x['points'] / $rate['hearnify']['p'] + (float) $x['cash'] / $rate['hearnify']['c'],
                        'hearnify', (string) ($x['photo_url'] ?? ''), (int) $x['id']);
                }
            }
        } catch (Throwable $e) { error_log('whLiveEarnerRows(hearnify): ' . $e->getMessage()); }
    }

    /* PaldEarn: its own database and its own Hostinger user. Points only. */
    if (!empty($rate['paldearn']['live'])) {
        try {
            if ($pd = waizPaldearnPdo()) {
                require_once dirname(__DIR__,2).'/paldearn/bootstrap.php';
                $paldFx=\PaldEarn\ProductService::fx('PHP');
                $paldRate=$paldFx['usable']?(int)$paldFx['rate_million']/1000000:0;
                $q = "SELECT u.id,u.tg_id tg,u.username name,COALESCE(u.points,0) points,u.avatar,
                    COALESCE(SUM(a.balance*CASE a.asset WHEN 'points' THEN 500 WHEN 'gold' THEN 100 WHEN 'blue' THEN 10 ELSE 0 END),0) new_nano
                    FROM pe_users u LEFT JOIN pe_accounts a ON a.owner=CONCAT('user:',u.id)
                    WHERE 1" . $realOnly($pd, 'pe_users', 'u') . "
                    GROUP BY u.id,u.tg_id,u.username,u.points,u.avatar HAVING points>0 OR new_nano>0 ORDER BY u.id";
                foreach ($pd->query($q) as $x) {
                    $add($people, $x['tg'], (string) ($x['name'] ?? ''), (float) $x['points'], 0.0,
                        (float) $x['points'] / $rate['paldearn']['p']+(float)$x['new_nano']/1000000000*$paldRate, 'paldearn', (string) ($x['avatar'] ?? ''), (int) $x['id']);
                }
            }
        } catch (Throwable $e) { error_log('whLiveEarnerRows(paldearn): ' . $e->getMessage()); }
    }

    /* Tracearn: gated on the registry, so it joins in by itself at launch. */
    if (!empty($rate['tracearn']['live'])) {
        try {
            if ($tr = waizTracearnPdo()) {
                $q = 'SELECT id, telegram_id AS tg, username AS name,
                             COALESCE(points,0) AS points, COALESCE(trace_cash,0) AS cash, avatar_url
                        FROM tr_users WHERE LOWER(COALESCE(status,"active")) NOT IN ("banned","suspended")' . $realOnly($tr, 'tr_users') . '
                       ORDER BY id ASC';
                foreach ($tr->query($q) as $x) {
                    $add($people, $x['tg'], (string) ($x['name'] ?? ''), (float) $x['points'], (float) $x['cash'],
                        (float) $x['points'] / $rate['tracearn']['p'] + (float) $x['cash'] / $rate['tracearn']['c'],
                        'tracearn', (string) ($x['avatar_url'] ?? ''), (int) $x['id']);
                }
            }
        } catch (Throwable $e) { error_log('whLiveEarnerRows(tracearn): ' . $e->getMessage()); }
    }

    uasort($people, static fn($a, $b) => ($b['peso'] <=> $a['peso']) ?: strcmp($a['key'], $b['key']));
    return array_values($people);
}

/** An app's display name and card accent from the registry. */
function whAppMeta(string $slug): array
{
    static $map = null;
    if ($map === null) {
        $map = [];
        try {
            foreach (whRows('SELECT slug, name, accent_hex FROM wh_apps') as $a) {
                $map[(string) $a['slug']] = ['name' => (string) $a['name'], 'accent' => (string) $a['accent_hex']];
            }
        } catch (Throwable $e) { $map = []; }
    }
    return [
        'name'   => ($map[$slug]['name'] ?? '') !== '' ? $map[$slug]['name'] : ucfirst($slug),
        'accent' => ($map[$slug]['accent'] ?? '') !== '' ? $map[$slug]['accent'] : '#5B8CFF',
    ];
}

/** An app's card accent, for the dots beside a rail row. */
function whAppAccent(string $slug): string
{
    return whAppMeta($slug)['accent'];
}

/**
 * The live rows shaped exactly like whTopEarners() returns them.
 *
 * Every figure is the full amount in the viewer's currency ("₱25,000",
 * "$416.66"): money on the rail is never abbreviated. `compact` is kept as an
 * alias of `peso` for any rail.js still cached from before 2026-10-07.
 */
function whLiveEarners(int $limit = 5, string $period = 'lifetime'): array
{
    $out = [];
    foreach (whLiveEarnerRows($period) as $i => $p) {
        if (count($out) >= $limit) break;
        $name   = (string) ($p['name'] !== '' ? $p['name'] : 'Waiz member');
        $money  = whMoneyPair((float) $p['peso']);
        $parts  = whEarnParts((array) $p['apps']);
        $out[] = [
            'rank'      => $i + 1,
            'name'      => whMaskHandle($name),
            // The member's own photo from whichever app has one (Telegram first).
            'avatar'    => waizPublicAvatarUrl((string) ($p['avatar'] ?? '')) ?: null,
            'initial'   => mb_strtoupper(mb_substr(ltrim($name, '@'), 0, 1)) ?: '?',
            'peso'      => $money['peso'],
            'compact'   => $money['peso'],
            'local'     => $money['local'],
            'currency'  => $money['currency'],
            'peso_raw'  => round((float) $p['peso'], 2),
            'points'    => (int) ($p['points'] ?? 0),
            'cash'      => round((float) ($p['cash'] ?? 0), 2),
            'parts'     => $parts,
            'breakdown' => whEarnBreakdown($parts),
            'app_count' => count($p['apps']),
            'apps'      => array_map(static fn(string $slug): string => whAppAccent($slug),
                                     array_keys($p['apps'])),
        ];
    }
    return $out;
}
/**
 * Pull real balances out of the three live apps into the hub ledger.
 *
 * This is what keeps the rail honest: instead of numbers typed by hand, each
 * earner's row is the balance their account actually holds. Matching is by
 * telegram_id, the only key the three databases share.
 *
 * Returns a per-app report; one app being unreachable never aborts the others.
 */
function whSyncLiveEarnings(int $limitPerApp = 1000): array
{
    $report = [];
    $apps = [];
    foreach (whRows('SELECT id, slug FROM wh_apps') as $a) {
        $apps[(string) $a['slug']] = (int) $a['id'];
    }

    /* Learnify: points and waiz_cash sit on the platform's own users table. */
    if (isset($apps['learnify'])) {
        $report['learnify'] = whSyncOneApp($apps['learnify'], static function () use ($limitPerApp) {
            return whRows('SELECT COALESCE(NULLIF(telegram_id,0), NULLIF(tg_user_id,0)) AS tg,
                                  username AS name, points, waiz_cash AS cash
                             FROM users
                            WHERE COALESCE(NULLIF(telegram_id,0), NULLIF(tg_user_id,0)) IS NOT NULL
                            ORDER BY id ASC');
        });
    }

    /* Hearnify: Hearn Coin is points, Hearn Cash converts like Waiz Cash. */
    if (isset($apps['hearnify'])) {
        $report['hearnify'] = whSyncOneApp($apps['hearnify'], static function () use ($limitPerApp) {
            if (!function_exists('getHearnifyDB')) return [];
            $st = getHearnifyDB()->query('SELECT telegram_id AS tg,
                                                 COALESCE(NULLIF(username,""), first_name, "Listener") AS name,
                                                 points_balance AS points, cash_balance AS cash
                                            FROM hf_users
                                           WHERE telegram_id > 0
                                           ORDER BY id ASC');
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        });
    }

    /* PaldEarn: points only. It has no cash currency, so cash stays zero. */
    if (isset($apps['paldearn'])) {
        $report['paldearn'] = whSyncOneApp($apps['paldearn'], static function () use ($limitPerApp) {
            $svc = dirname(__DIR__, 2) . '/dashboard/services/BotManagementService.php';
            if (!is_file($svc)) return [];
            require_once $svc;
            $st = BotManagementService::paldDb()->query('SELECT tg_id AS tg, username AS name, points, 0 AS cash
                                                           FROM pe_users
                                                          WHERE tg_id > 0
                                                          ORDER BY id ASC');
            return $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        });
    }

    return $report;
}

/**
 * Privacy-safe public totals from the latest cross-app balance snapshot.
 * This never reads withdrawals and never returns Telegram ids or avatars.
 */
function whPublicEarningRows(int $limit = 8, string $order = 'recent'): array
{
    $limit = max(1, min(50, $limit));
    $ordering = $order === 'total'
        ? 'peso_value DESC, e.id ASC'
        : 'last_update DESC, peso_value DESC';
    try {
        $sql = "SELECT e.id, e.display_name,
                       SUM(l.points / GREATEST(a.points_per_peso,0.0001)
                           + l.waiz_cash / GREATEST(a.cash_per_peso,0.0001)) AS peso_value,
                       SUM(l.points) AS points, MAX(l.updated_at) AS last_update,
                       COUNT(DISTINCT l.app_id) AS app_count,
                       GROUP_CONCAT(DISTINCT a.slug ORDER BY a.sort_order) AS app_slugs
                  FROM wh_earners e
                  JOIN wh_earnings_ledger l ON l.earner_id=e.id AND l.period_start IS NULL
                  JOIN wh_apps a ON a.id=l.app_id
                                 AND a.is_active=1 AND a.status IN ('active','maintenance')
                 WHERE e.is_visible=1
                 GROUP BY e.id,e.display_name
                HAVING peso_value > 0
                 ORDER BY {$ordering}
                 LIMIT {$limit}";
        $rows = whRows($sql);
    } catch (Throwable $e) {
        error_log('Public earning totals: ' . $e->getMessage());
        return [];
    }
    return array_map(static function (array $row): array {
        $name = (string) ($row['display_name'] ?? 'Member');
        return [
            'name' => whMaskHandle($name),
            'initial' => mb_strtoupper(mb_substr(ltrim($name, '@'), 0, 1)) ?: 'W',
            'peso' => round((float) $row['peso_value'], 2),
            'points' => (int) $row['points'],
            'apps' => (int) $row['app_count'],
            'app_slugs' => array_values(array_filter(explode(',', (string) ($row['app_slugs'] ?? '')))),
            'updated_at' => (string) $row['last_update'],
        ];
    }, $rows);
}

/** One app's sync, isolated so a failure is reported rather than thrown. */
function whSyncOneApp(int $appId, callable $fetch): array
{
    try {
        $rows = $fetch();
    } catch (Throwable $e) {
        error_log('Hub sync: ' . $e->getMessage());
        return ['ok' => false, 'matched' => 0, 'message' => 'That app could not be read.'];
    }

    $db = whDb();
    $findEarner = $db->prepare('SELECT id FROM wh_earners WHERE telegram_id = ?');
    $addEarner  = $db->prepare('INSERT INTO wh_earners(telegram_id, display_name) VALUES(?,?)');
    $upsert     = $db->prepare('INSERT INTO wh_earnings_ledger(earner_id, app_id, points, waiz_cash, period_start, source)
                                VALUES(?,?,?,?,NULL,"synced")
                                ON DUPLICATE KEY UPDATE points = VALUES(points),
                                                        waiz_cash = VALUES(waiz_cash),
                                                        source = "synced"');
    $matched = 0;
    foreach ($rows as $r) {
        $tg = (string) ($r['tg'] ?? '');
        if ($tg === '' || $tg === '0') continue;
        try {
            $findEarner->execute([$tg]);
            $earnerId = (int) ($findEarner->fetchColumn() ?: 0);
            if ($earnerId <= 0) {
                $addEarner->execute([$tg, mb_substr((string) ($r['name'] ?: 'earner'), 0, 48)]);
                $earnerId = (int) $db->lastInsertId();
            }
            $upsert->execute([$earnerId, $appId, (int) ($r['points'] ?? 0), (float) ($r['cash'] ?? 0)]);
            $matched++;
        } catch (Throwable $e) {
            error_log('Hub sync row: ' . $e->getMessage());
        }
    }
    return ['ok' => true, 'matched' => $matched, 'message' => $matched . ' account(s) synced.'];
}

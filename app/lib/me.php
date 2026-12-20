<?php
declare(strict_types=1);

/**
 * The signed-in person's own earnings, across every app.
 *
 * This reads LIVE balances out of each app's database rather than the curated
 * wh_earners ledger: the number a person sees about themselves has to be the
 * money they actually hold, not a figure an operator typed. The leaderboard
 * keeps using the ledger, because that is a showcase and this is a statement of
 * account.
 *
 * Everything is keyed on the Telegram id, which is the same person on every
 * bot — that is also what makes an account survive the Waiz Earn -> Learnify
 * rename.
 */

/**
 * One person's combined total plus a per-app breakdown.
 *
 * Returns null when there is no verified Telegram id: the hub then simply
 * shows nothing rather than a zero that looks like a lost balance.
 */
function whMyEarnings(int $telegramId): ?array
{
    if ($telegramId <= 0) return null;

    $ppp = whSettingFloat('points_per_peso', 1000);
    $cpp = whSettingFloat('waizcash_per_peso', 2);
    if ($ppp <= 0) $ppp = 1000;
    if ($cpp <= 0) $cpp = 2;

    $apps = [];
    foreach (whRows('SELECT id, slug, name, accent_hex FROM wh_apps WHERE is_active = 1 ORDER BY sort_order, id') as $a) {
        $apps[(string) $a['slug']] = [
            'slug'   => (string) $a['slug'],
            'name'   => (string) $a['name'],
            'accent' => (string) $a['accent_hex'],
            'points' => 0,
            'cash'   => 0.0,
            'peso'   => 0.0,
            'linked' => false,
        ];
    }

    /* --- Learnify: the platform's own users table ------------------------- */
    if (isset($apps['learnify'])) {
        try {
            $r = whRow('SELECT points, waiz_cash FROM users
                         WHERE COALESCE(NULLIF(telegram_id,0), NULLIF(tg_user_id,0)) = ?
                         ORDER BY id DESC LIMIT 1', [$telegramId]);
            if ($r) {
                $apps['learnify']['points'] = (int) $r['points'];
                $apps['learnify']['cash']   = (float) $r['waiz_cash'];
                $apps['learnify']['linked'] = true;
            }
        } catch (Throwable $e) { error_log('My earnings (learnify): ' . $e->getMessage()); }
    }

    /* --- Hearnify: Hearn Coin converts like points, Hearn Cash like cash -- */
    if (isset($apps['hearnify'])) {
        try {
            if (function_exists('hfHasDatabase') && hfHasDatabase()) {
                $st = getHearnifyDB()->prepare('SELECT points_balance, cash_balance FROM hf_users WHERE telegram_id = ? LIMIT 1');
                $st->execute([$telegramId]);
                $r = $st->fetch(PDO::FETCH_ASSOC);
                if ($r) {
                    $apps['hearnify']['points'] = (int) $r['points_balance'];
                    $apps['hearnify']['cash']   = (float) $r['cash_balance'];
                    $apps['hearnify']['linked'] = true;
                }
            }
        } catch (Throwable $e) { error_log('My earnings (hearnify): ' . $e->getMessage()); }
    }

    /* --- PaldEarn: points only ------------------------------------------- */
    if (isset($apps['paldearn'])) {
        try {
            $svc = dirname(__DIR__, 2) . '/dashboard/services/BotManagementService.php';
            if (is_file($svc)) {
                require_once $svc;
                $st = BotManagementService::paldDb()->prepare('SELECT id,points FROM pe_users WHERE tg_id = ? LIMIT 1');
                $st->execute([$telegramId]);
                $r = $st->fetch(PDO::FETCH_ASSOC);
                if ($r) {
                    $apps['paldearn']['points'] = (int) $r['points'];
                    $apps['paldearn']['linked'] = true;
                    require_once dirname(__DIR__,2).'/paldearn/bootstrap.php';
                    $apps['paldearn']['pald_balances']=\PaldEarn\ValuationService::account((int)$r['id']);
                }
            }
        } catch (Throwable $e) { error_log('My earnings (paldearn): ' . $e->getMessage()); }
    }

    $total = 0.0;
    foreach ($apps as $slug => $row) {
        $peso = whPointsToPeso($row['points'], $ppp) + whCashToPeso($row['cash'], $cpp);
        if($slug==='paldearn'&&isset($row['pald_balances'])){
            $value=$row['pald_balances'];
            $peso=$value['legacy_points']/1000+(\PaldEarn\ValuationService::phpValue($value['new_potential_usd_nano'])??0);
            $apps[$slug]['pald_new_value_included']=\PaldEarn\ValuationService::phpValue($value['new_potential_usd_nano'])!==null;
        }
        $apps[$slug]['peso'] = round($peso, 2);
        $apps[$slug]['money'] = whMoneyPair($peso);
        $total += $peso;
    }

    $money = whMoneyPair($total);
    $linked = array_values(array_filter($apps, static fn(array $a): bool => $a['linked']));
    $standing = whMyRailStanding($telegramId, $total);

    return [
        'total'      => round($total, 2),
        'peso'       => $money['peso'],
        'local'      => $money['local'],
        'apps'       => array_values($apps),
        'app_count'  => count($linked),
        'has_any'    => $linked !== [],
        'rank'       => $standing['rank'],
        // The figure that earned the rank — the same one the rail rows show.
        'rank_peso'  => $standing['peso'] !== '' ? $standing['peso'] : $money['peso'],
        'rank_local' => $standing['peso'] !== '' ? $standing['local'] : $money['local'],
    ];
}

/**
 * Does the rail read the operator's curated ledger for this period?
 *
 * Mirrors whTopEarners(): a window always reads the apps; lifetime and month
 * read the curated ledger only when it holds a row for that period.
 */
function whCuratedBoardInUse(string $period): bool
{
    if (!in_array($period, ['lifetime', 'month'], true)) return false;
    try {
        $params = [];
        $scope = 'l.period_start IS NULL';
        if ($period === 'month') {
            $scope = 'l.period_start >= ? AND l.period_start < ?';
            $params = [date('Y-m-01'), date('Y-m-01', strtotime('first day of next month'))];
        }
        return (bool) whRow("SELECT 1 FROM wh_earners e
                               JOIN wh_earnings_ledger l ON l.earner_id = e.id AND {$scope}
                              WHERE e.is_visible = 1 AND (l.points > 0 OR l.waiz_cash > 0)
                              LIMIT 1", $params);
    } catch (Throwable $e) {
        return false;   // no ledger tables yet: the rail reads the apps too
    }
}

/**
 * Where this person sits on the board the rail is showing right now.
 *
 * The rank and the figure beside it come from the SAME rows the rail draws:
 * what people earned in the window (shared/earned.php) for last_week and
 * last_month, the curated ledger when the operator keeps one, live balances
 * otherwise. This used to count the curated ledger for every period, so with
 * the ledger empty — every fresh deployment — anybody with a balance was "#1",
 * and with a window selected the rank and the rail disagreed about the same
 * people.
 *
 * @return array{rank:?int, peso_raw:float, peso:string, local:?string}
 */
function whMyRailStanding(int $telegramId, float $balancePeso): array
{
    $none = ['rank' => null, 'peso_raw' => 0.0, 'peso' => '', 'local' => null];
    if ($telegramId <= 0) return $none;
    $period = whRailPeriod();

    if (!whCuratedBoardInUse($period)) {
        foreach (whLiveEarnerRows($period) as $i => $row) {
            if ((int) ($row['tg'] ?? 0) !== $telegramId) continue;
            $money = whMoneyPair((float) $row['peso']);
            return ['rank' => $i + 1, 'peso_raw' => round((float) $row['peso'], 2),
                    'peso' => $money['peso'], 'local' => $money['local']];
        }
        return $none;   // not on the board: no rank is the honest answer
    }

    // The curated ledger: how many visible earners convert to more than this
    // person's balance. One indexed query, no full sort.
    if ($balancePeso <= 0) return $none;
    $ppp = whSettingFloat('points_per_peso', 1000);
    $cpp = whSettingFloat('waizcash_per_peso', 2);
    if ($ppp <= 0) $ppp = 1000;
    if ($cpp <= 0) $cpp = 2;
    $params = [];
    $scope = 'l.period_start IS NULL';
    if ($period === 'month') {
        $scope = 'l.period_start >= ? AND l.period_start < ?';
        $params = [date('Y-m-01'), date('Y-m-01', strtotime('first day of next month'))];
    }
    try {
        $sql = 'SELECT COUNT(*) FROM (
                    SELECT e.id,
                           (COALESCE(SUM(l.points),0) / ' . sprintf('%.6F', $ppp) . '
                          + COALESCE(SUM(l.waiz_cash),0) / ' . sprintf('%.6F', $cpp) . ') AS peso
                      FROM wh_earners e
                      LEFT JOIN wh_earnings_ledger l ON l.earner_id = e.id AND ' . $scope . '
                     WHERE e.is_visible = 1
                       AND (e.telegram_id IS NULL OR e.telegram_id <> ?)
                     GROUP BY e.id
                    HAVING peso > ?
                ) AS ahead';
        $st = whDb()->prepare($sql);
        $st->execute(array_merge($params, [$telegramId, $balancePeso]));
        $money = whMoneyPair($balancePeso);
        return ['rank' => ((int) $st->fetchColumn()) + 1, 'peso_raw' => round($balancePeso, 2),
                'peso' => $money['peso'], 'local' => $money['local']];
    } catch (Throwable $e) {
        error_log('My rank: ' . $e->getMessage());
        return $none;
    }
}

/** Kept for any caller outside this file: the rank alone. */
function whMyRank(int $telegramId, float $myPeso): ?int
{
    return whMyRailStanding($telegramId, $myPeso)['rank'];
}

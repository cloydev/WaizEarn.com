<?php
declare(strict_types=1);

/**
 * CASH V2 — Waiz Cash (Learnify) and Hearn Cash (Hearnify), owner 2026-11-19.
 *
 *   1,000 Waiz Cash = 1,000 Hearn Cash = US$1 = ₱60.   1,000 watched ads = US$1 (the Watch Value's nominal value).
 *
 * So one cash unit is exactly what one confirmed ad is worth. Players receive at most the users' share of it (30 % by
 * default) times the busy-day rate of the moment (the combined ads of every app today: ≤1,500 100 %, ≤3,000 70 %,
 * ≤5,000 50 %, above that 30 % — the Watch Value page), so no earning rule can pay out more than the ads behind it.
 *
 * Learnify keeps Waiz Cash in WC units. Hearnify keeps Hearn Cash in PESOS (every payout path already speaks pesos), and
 * shows it as HC: 1 HC = ₱0.06.
 *
 * Pure helpers plus one small cache. No app database is touched here except through waizGlobalAdCountToday().
 */

if (!function_exists('waizCashPhpPerUnit')) {

    if (!defined('WAIZ_CASH_UNITS_PER_USD')) define('WAIZ_CASH_UNITS_PER_USD', 1000);
    if (!defined('WAIZ_CASH_PHP_PER_USD')) define('WAIZ_CASH_PHP_PER_USD', 60);
    /** The money a player picks from, in pesos: ₱30 … ₱600 here, $0.50 … $10 abroad (₱60 = $1). */
    if (!defined('WAIZ_CASH_OPTIONS_PHP')) define('WAIZ_CASH_OPTIONS_PHP', [30, 60, 120, 300, 600]);
    if (!defined('WAIZ_CASH_MIN_PHP')) define('WAIZ_CASH_MIN_PHP', 30);

    /** ₱ one cash unit is worth (₱0.06). */
    function waizCashPhpPerUnit(): float
    {
        return WAIZ_CASH_PHP_PER_USD / WAIZ_CASH_UNITS_PER_USD;
    }

    /** Cash units a peso amount is worth (₱30 → 500). */
    function waizCashUnitsForPhp(float $php): float
    {
        return round(max(0.0, $php) / waizCashPhpPerUnit(), 4);
    }

    /** Pesos a number of cash units is worth (500 → ₱30). */
    function waizCashPhpForUnits(float $units): float
    {
        return round(max(0.0, $units) * waizCashPhpPerUnit(), 4);
    }

    /** US dollars a number of cash units is worth (500 → $0.50). */
    function waizCashUsdForUnits(float $units): float
    {
        return round(max(0.0, $units) / WAIZ_CASH_UNITS_PER_USD, 6);
    }

    /**
     * The withdrawal amounts in force: ascending whole pesos, at least the minimum, at most $maxPhp, never more than 8.
     * An unreadable list falls back to ₱30/60/120/300/600.
     */
    function waizCashOptionsNormalize($raw, float $minPhp = WAIZ_CASH_MIN_PHP, float $maxPhp = 0.0): array
    {
        if (is_string($raw)) $raw = preg_split('/[^0-9.]+/', $raw) ?: [];
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $v) {
            if (!is_numeric($v)) continue;
            $p = (int) round((float) $v);
            if ($p < (int) ceil($minPhp) || ($maxPhp > 0 && $p > $maxPhp)) continue;
            $out[$p] = $p;
        }
        if (!$out) {
            foreach (WAIZ_CASH_OPTIONS_PHP as $p) if ($p >= $minPhp && ($maxPhp <= 0 || $p <= $maxPhp)) $out[$p] = $p;
        }
        ksort($out);
        return array_slice(array_values($out), 0, 8);
    }

    /**
     * Cash units one confirmed ad is worth to a player before the busy-day rate:
     * 1,000 units per dollar × the nominal value of one ad × the users' share (1 × 0.70 = 0.7 by default).
     */
    function waizCashPerAd(array $watchValue): float
    {
        $nominal = (float) ($watchValue['nominal_usd_per_1000'] ?? 1.0);
        $share = (float) ($watchValue['user_share_pct'] ?? 30);
        return round(WAIZ_CASH_UNITS_PER_USD * max(0.0, $nominal) / 1000 * max(0.0, min(100.0, $share)) / 100, 6);
    }

    /**
     * Revenue assumptions and the per-player slowdown (owner, 2026-11-20: "sometimes 3,000 impressions is only $0.80";
     * "when a user watched 10 ads in a day, the rest decrease and decrease — only in the background").
     *   ad_usd   what 1,000 rewarded video ads really pay us (dashboard; default $0.30)
     *   task_usd what one completed bonus task ad pays us (default $0.005)
     *   share    the players' part of that (30 %, owner 2026-11-24)
     *   decay_*  the first `decay_free` ads of a player's day pay in full; after that every reward is
     *            × 0.5^((ads − free) / half), never below floor %.
     */
    function waizCashEconDefaults(): array
    {
        // share: owner, 2026-11-24 — "30% for users and 70% for the developers". share_rev 2 lowers older saved copies to 30%
        // once, automatically; a share saved on the dashboard after that is kept as the operator set it.
        // Economy v4 (owner, 2026-12-08: "1000 ads = $0.1 … auto run … make user spam the ads"): what ads really pay, and a
        // slowdown that starts after 5 ads of a player's day and halves every 15 (background only, like before). econ_rev 4
        // lowers older saved copies once — never raises them; values saved on the dashboard afterwards are kept as set.
        return ['ad_usd' => 0.10, 'task_usd' => 0.002, 'share' => 30, 'share_rev' => 2, 'econ_rev' => 4, 'decay_free' => 5, 'decay_half' => 15, 'decay_floor' => 5];
    }

    function waizCashEconNormalize(array $c): array
    {
        $d = waizCashEconDefaults();
        $n = static fn(string $k, float $lo, float $hi): float => is_numeric($c[$k] ?? null) ? max($lo, min($hi, (float) $c[$k])) : (float) $d[$k];
        $share = round($n('share', 0, 100), 2);
        if ((int) ($c['share_rev'] ?? 0) < 2) $share = min($share, (float) $d['share']);
        $out = ['ad_usd' => round($n('ad_usd', 0, 20), 4), 'task_usd' => round($n('task_usd', 0, 1), 5), 'share' => $share, 'share_rev' => 2, 'econ_rev' => 4,
                'decay_free' => (int) $n('decay_free', 0, 500), 'decay_half' => max(1, (int) $n('decay_half', 1, 1000)), 'decay_floor' => round($n('decay_floor', 0, 100), 2)];
        if ((int) ($c['econ_rev'] ?? 0) < 4) {
            foreach (['ad_usd', 'task_usd', 'decay_free', 'decay_half'] as $k) $out[$k] = min($out[$k], $d[$k]);
            $out['decay_half'] = max(1, (int) $out['decay_half']);
        }
        return $out;
    }

    /** Cash units (1,000 = $1) one rewarded video ad is worth to a player: $0.30 / 1,000 × 30 % = 0.09. */
    function waizCashAdUnits(array $econ): float
    {
        return round(max(0.0, (float) $econ['ad_usd']) * max(0.0, (float) $econ['share']) / 100, 6);
    }

    /** Cash units one completed bonus task ad is worth to a player: $0.005 × 1,000 × 70 % = 3.5. */
    function waizCashTaskUnits(array $econ): float
    {
        return round(max(0.0, (float) $econ['task_usd']) * WAIZ_CASH_UNITS_PER_USD * max(0.0, (float) $econ['share']) / 100, 6);
    }

    /**
     * The daily curve of ONE player (owner, 2026-12-08: "the earning is decreasing when user too many watch ads a day … a
     * professional solution"): the slowdown below, except that a player in the first 7 days of their account keeps the
     * full rate for the first 15 ads of each day instead of 5 — a new player's ads pay the networks the most, and the first
     * week is when a player decides to stay. $joinedAt = the account's creation time as the app stores it ('' = unknown,
     * the normal curve).
     */
    function waizCashPlayerDecay(int $adsToday, array $econ, string $joinedAt = ''): float
    {
        $t = $joinedAt !== '' ? strtotime($joinedAt) : false;
        if ($t !== false && $t > time() - 7 * 86400) $econ['decay_free'] = max((int) ($econ['decay_free'] ?? 0), 15);
        return waizCashUserDecay($adsToday, $econ);
    }

    /** The per-player slowdown for a reward earned after $adsToday ads of the player's day (1 = full). */
    function waizCashUserDecay(int $adsToday, array $econ): float
    {
        $over = max(0, $adsToday - max(0, (int) $econ['decay_free']));
        if ($over <= 0) return 1.0;
        $f = pow(0.5, $over / max(1, (int) $econ['decay_half']));
        return round(max(max(0.0, min(100.0, (float) $econ['decay_floor'])) / 100, $f), 4);
    }

    /**
     * When a player's bonus task ads were completed since $fromManila (Manila "Y-m-d H:i:s"), as Unix times, oldest first.
     * The same AdsGram Task tables and time conventions as waizBonusTaskCount() (shared/bonus-popup.php): task rows
     * carry UTC and are converted to Manila time for the caller.
     */
    function waizCashTaskTimes(PDO $db, string $app, int $uid, string $fromManila, string $scope = ''): array
    {
        require_once __DIR__ . '/bonus-popup.php';
        if ($app === 'hearnify') {
            require_once __DIR__ . '/adsgram-hearnify-tasks.php';
            if (!$db->inTransaction()) waizEnsureHearnifyAdsgramTaskSchema($db);
            if ($scope !== '') $scope = waizHearnifyAdsgramTaskScope($scope);
        }
        $tz = new DateTimeZone('Asia/Manila');
        $out = [];
        $tables = $app === 'hearnify'
            ? [['hf_adsgram_task_log', 'credited_at', true]]
            : [['adsgram_task_log', 'credited_at', true], ['adsgram_task_rewards', 'credited_at', true]];
        foreach ($tables as [$table, $col, $utc]) {
            try {
                $expr = $utc ? "DATE_ADD({$col}, INTERVAL 8 HOUR)" : $col;
                $bound = $utc ? 'DATE_SUB(?, INTERVAL 8 HOUR)' : '?';
                $scopeFilter = $app === 'hearnify' && $scope !== '' ? ' AND task_scope = ?' : '';
                $q = $db->prepare("SELECT {$expr} FROM {$table} WHERE user_id = ? AND {$col} >= {$bound}{$scopeFilter} ORDER BY {$col} LIMIT 60");
                $params = [$uid, $fromManila];
                if ($scopeFilter !== '') $params[] = $scope;
                $q->execute($params);
                foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $t) {
                    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', substr((string) $t, 0, 19), $tz);
                    if ($dt) $out[] = $dt->getTimestamp();
                }
            } catch (PDOException $e) { if ($e->getCode() !== '42S02') error_log('waizCashTaskTimes: ' . $e->getMessage()); }
        }
        sort($out);
        return $out;
    }

    /** Events at least $gap seconds apart, counted greedily: [count, time of the last counted one]. */
    function waizCashSpaced(array $times, int $gap): array
    {
        $n = 0; $last = null;
        foreach ($times as $t) {
            if ($last === null || $t - $last >= $gap) { $n++; $last = $t; }
        }
        return [$n, $last];
    }

    /**
     * The busy-day rate right now (0–1) for an app's Watch Value copy. The combined count of today's ads is read at
     * most once every two minutes per server; when it cannot be read the lowest tier applies (fail closed).
     */
    function waizCashBusyRate(array $watchValue, bool $fresh = false): array
    {
        require_once __DIR__ . '/watch-value.php';
        require_once __DIR__ . '/global-ad-funding.php';
        $tiers = $watchValue['global_tiers'] ?? null;
        static $memo = null;
        $file = rtrim(sys_get_temp_dir(), '/\\') . '/waiz-busy-' . substr(md5(__DIR__), 0, 12) . '.json';
        $count = null;
        if (!$fresh && $memo !== null && $memo['at'] > time() - 120) {
            $count = $memo['count'];
        } elseif (!$fresh && is_file($file) && @filemtime($file) > time() - 120) {
            $j = json_decode((string) @file_get_contents($file), true);
            if (is_array($j) && array_key_exists('count', $j)) $count = $j['count'] === null ? null : (int) $j['count'];
            $memo = ['at' => (int) @filemtime($file), 'count' => $count];
        } else {
            $count = function_exists('waizGlobalAdCountToday') ? waizGlobalAdCountToday() : null;
            $memo = ['at' => time(), 'count' => $count];
            @file_put_contents($file, json_encode(['count' => $count, 'at' => time()]), LOCK_EX);
        }
        $rate = $count === null ? waizGlobalFloor($tiers) : waizGlobalFundingShare(max(0, (int) $count), $tiers);
        return ['rate' => round($rate, 4), 'ads_today' => $count, 'percent' => (int) round($rate * 100)];
    }

    /** A random share between $loPct and $hiPct percent (cryptographic, two decimals). */
    function waizCashRandomShare(float $loPct, float $hiPct): float
    {
        $lo = max(0.0, min(100.0, $loPct));
        $hi = max($lo, min(100.0, $hiPct));
        if ($hi - $lo < 0.01) return round($lo / 100, 4);
        return round(random_int((int) round($lo * 100), (int) round($hi * 100)) / 10000, 4);
    }

    /** "1,234.5" — a cash amount for people: no trailing zeros, at most $dec decimals. */
    function waizCashFormat(float $units, int $dec = 2): string
    {
        $s = number_format($units, $dec, '.', ',');
        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /**
     * A money label for a peso amount in the player's currency, rounded DOWN for payouts ("₱30", "$0.50").
     * Falls back to pesos when the locale engine is not loaded.
     */
    /** "$0.50", "₱27", "36,000៛" — an amount ALREADY in $currency, to the cent (whole values without decimals). */
    function waizCashAmountLabel(float $amount, string $currency): string
    {
        $currency = strtoupper($currency ?: 'PHP');
        $cur = $currency === 'USD' ? ['symbol' => '$', 'pos' => 'before', 'space' => false] : ['symbol' => '₱', 'pos' => 'before', 'space' => false];
        if (function_exists('waizCurrencyExists') && function_exists('waizCurrency') && waizCurrencyExists($currency)) $cur = waizCurrency($currency) + $cur;
        $num = abs($amount - round($amount)) < 0.005 ? number_format($amount, 0) : number_format($amount, 2);
        $gap = !empty($cur['space']) ? ' ' : '';
        return ($cur['pos'] ?? 'before') === 'after' ? $num . $gap . $cur['symbol'] : $cur['symbol'] . $gap . $num;
    }

    function waizCashMoneyLabel(float $php, string $currency, string $direction = 'payout'): array
    {
        // To the cent, not the locale engine's display step: that rounds US dollars to whole dollars (₱30 would be $0),
        // and these amounts start at $0.50. 'payout' rounds DOWN (never promise more), 'require' rounds UP.
        $currency = strtoupper($currency ?: 'PHP');
        $cur = ['rate' => 1.0, 'symbol' => '₱', 'pos' => 'before', 'space' => false];
        if ($currency === 'USD') $cur = ['rate' => 1 / WAIZ_CASH_PHP_PER_USD, 'symbol' => '$', 'pos' => 'before', 'space' => false];
        if (function_exists('waizCurrencyExists') && function_exists('waizCurrency') && waizCurrencyExists($currency)) {
            $cur = waizCurrency($currency) + $cur;
        } elseif ($currency !== 'USD') {
            $currency = 'PHP';
        }
        $raw = max(0.0, $php) * (float) $cur['rate'];
        // 'payout' rounds down, 'require' up, 'nearest' (a balance on show) to the nearest cent.
        $amount = $direction === 'payout' ? floor(round($raw * 100, 6)) / 100 : ($direction === 'nearest' ? round($raw, 2) : ceil(round($raw * 100, 6)) / 100);
        $num = abs($amount - round($amount)) < 0.005 ? number_format($amount, 0) : number_format($amount, 2);
        $gap = !empty($cur['space']) ? ' ' : '';
        $label = ($cur['pos'] ?? 'before') === 'after' ? $num . $gap . $cur['symbol'] : $cur['symbol'] . $gap . $num;
        return ['amount' => round($amount, 2), 'label' => $label, 'currency' => $currency];
    }
}

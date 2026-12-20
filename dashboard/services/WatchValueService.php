<?php
declare(strict_types=1);

/**
 * Company → Watch Value & Funding (2026-11-12).
 *
 * One screen for what a confirmed rewarded video is worth in every app and how its funding behaves
 * (shared/watch-value.php). The apps do not share a database, so a save writes each app's own copy:
 *   Learnify   waiz_reward_settings 'watch_value'          (platform database)
 *   Hearnify   hf_reward_settings   'watch_value'          (+ pulse_adpool_usd_per_1000 kept in step)
 *   Pald Earn  pe_config_v2 scope   'watch_value'          (an audited configuration row)
 * plus the dashboard's own revenue ESTIMATE ('dash_revenue_estimate'), which only feeds analytics and the
 * manager share and is deliberately separate from what the apps fund.
 */
final class WatchValueService
{
    public const APPS = ['learnify' => 'Learnify', 'hearnify' => 'Hearnify', 'paldearn' => 'Pald Earn'];
    public const ANALYTICS_DEFAULT = 1.0;

    private static function boot(): void
    {
        require_once dirname(__DIR__, 2) . '/shared/watch-value.php';
        require_once dirname(__DIR__, 2) . '/shared/app-dbs.php';
    }

    /** The dashboard revenue estimate, US$ per confirmed ad (analytics and manager share only). */
    public static function analyticsUsdPerAd(): float
    {
        $c = function_exists('getRewardSetting') ? getRewardSetting('dash_revenue_estimate') : null;
        $v = is_array($c) && is_numeric($c['usd_per_1000'] ?? null) ? (float) $c['usd_per_1000'] : self::ANALYTICS_DEFAULT;
        // The old default ($1.426) still saved from before 2026-11-16 reads as the owner's "1,000 ads = $1".
        if (abs($v - 1.426) < 0.0001) $v = self::ANALYTICS_DEFAULT;
        return max(0.0, min(100.0, $v)) / 1000;
    }

    /** Hearnify's Watch Value copy: its own row since 2026-11-30 (the 255-character setting could not hold it on live). */
    private static function hfCopy(?PDO $db)
    {
        if (!$db) return null;
        try {
            $j = $db->query('SELECT data FROM hf_watch_value WHERE id = 1')->fetchColumn();
            if (is_string($j) && is_array($d = json_decode($j, true))) return $d;
        } catch (Throwable $e) { /* no table yet */ }
        return self::hfSetting($db, 'watch_value');
    }

    private static function hfSetting(?PDO $db, string $key): ?string
    {
        if (!$db) return null;
        try {
            $q = $db->prepare('SELECT setting_value FROM hf_reward_settings WHERE setting_key = ?');
            $q->execute([$key]);
            $v = $q->fetchColumn();
            return $v === false ? null : (string) $v;
        } catch (Throwable $e) { return null; }
    }

    private static function peSetting(?PDO $db, string $scope)
    {
        if (!$db) return null;
        try {
            $q = $db->prepare('SELECT payload FROM pe_config_v2 WHERE scope = ? ORDER BY id DESC LIMIT 1');
            $q->execute([$scope]);
            $v = $q->fetchColumn();
            return $v === false ? null : json_decode((string) $v, true);
        } catch (Throwable $e) { return null; }
    }

    /** Totals of the funding recorded on closed requests (the columns appear with the app's first request after the update). */
    private static function record(?PDO $db, string $table, string $start): array
    {
        $out = ['start' => $start, 'closed' => 0, 'payout_usd' => 0.0, 'funded_usd' => 0.0, 'contribution_usd' => 0.0];
        if (!$db) return $out;
        try {
            $r = $db->query("SELECT COUNT(*) n, COALESCE(SUM(payout_usd),0) p, COALESCE(SUM(funded_usd),0) f, COALESCE(SUM(contribution_usd),0) c
                               FROM {$table} WHERE funded_usd IS NOT NULL")->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['closed'] = (int) ($r['n'] ?? 0);
            $out['payout_usd'] = round((float) ($r['p'] ?? 0), 2);
            $out['funded_usd'] = round((float) ($r['f'] ?? 0), 2);
            $out['contribution_usd'] = round((float) ($r['c'] ?? 0), 2);
        } catch (Throwable $e) { /* not recorded yet */ }
        return $out;
    }

    /** Every app's copy, what one video funds there, and worked examples. */
    public static function state(): array
    {
        self::boot();
        $hf = waizHearnifyPdo();
        $pe = waizPaldearnPdo();
        $copies = [
            'learnify' => function_exists('getRewardSetting') ? getRewardSetting('watch_value', true) : null,
            'hearnify' => self::hfCopy($hf),
            'paldearn' => self::peSetting($pe, 'watch_value'),
        ];
        $master = waizWatchValueNormalize($copies['learnify']);
        // Earlier values still paid for counted ads (2026-11-30: 3,000 ads ≈ $1 from the day after the upload).
        $master['rate_today'] = waizWatchRateToday($master);
        $apps = [];
        foreach (self::APPS as $slug => $label) {
            $cfg = waizWatchValueNormalize($copies[$slug]);
            $usd = $cfg['usd_per_1000'];
            $reach = $slug === 'learnify' || ($slug === 'hearnify' ? (bool) $hf : (bool) $pe);
            if ($slug === 'learnify') {
                $pool = function_exists('wlrAdPoolSettings') ? wlrAdPoolSettings() : ['php_per_usd' => 60, 'points_per_php' => 1000];
                $unit = 'Points to the Weekly Ranking'; $each = $usd / 1000 * $pool['php_per_usd'] * $pool['points_per_php'];
            } elseif ($slug === 'hearnify') {
                $php = (float) (self::hfSetting($hf, 'pulse_adpool_php_per_usd') ?? 60);
                $ppp = (float) (self::hfSetting($hf, 'ph_points_per_php') ?? 1500);
                $unit = 'Points to the Pulse Solo weekly pool'; $each = $usd / 1000 * max(1, $php) * max(1, $ppp);
            } else {
                // 20% of an ad's value funds the weekly rankings: nano ÷ 100 = Gold milli; ÷ 1,000 = Gold.
                $unit = 'Gold to the weekly rankings (20% of the ad)'; $each = $usd * 1000000 * 0.20 / 100 / 1000;
            }
            $seed = waizWatchSeed($slug, 'preview', date('Y-m-d'));
            $steps = [];
            foreach ([1, $cfg['full'] + 1, $cfg['full'] + $cfg['step'] + 1, $cfg['full'] + 2 * $cfg['step'] + 1] as $i => $n) {
                $block = $i === 0 ? 0 : $i - 1;
                $lo = $i === 0 ? 1.0 : $cfg['low_pct'] / 100 / (2 ** $block);
                $hi = $i === 0 ? 1.0 : $cfg['high_pct'] / 100 / (2 ** $block);
                $steps[] = ['from' => $n, 'to' => $i === 0 ? $cfg['full'] : $n + $cfg['step'] - 1, 'low' => round($each * $lo, 3), 'high' => round($each * $hi, 3)];
            }
            $apps[$slug] = ['label' => $label, 'reachable' => $reach, 'stored' => $copies[$slug] !== null, 'config' => $cfg,
                            'per_ad' => round($each, 3), 'unit' => $unit, 'steps' => $steps,
                            'sample_day' => round(waizFundingUnits($cfg, 200, $seed), 2)];
        }
        // Worked examples at the master settings.
        $wc1000Usd = 500 / 60;   // 1,000 Waiz Cash = 500,000 Points = ₱500
        $ex = [
            'wc_1000'   => waizFundingMeter($apps['learnify']['config'], 0, $wc1000Usd) + ['invites' => waizInvitesForWc($apps['learnify']['config'], 1000)],
            'hearn_10'  => waizFundingMeter($apps['hearnify']['config'], 0, 10.0) + ['invites' => waizInvitesForUsd($apps['hearnify']['config'], 10.0)],
        ];
        $est = function_exists('getRewardSetting') ? getRewardSetting('dash_revenue_estimate') : null;
        // The funding record (2026-11-12): when counting began (the first request after the update) and what closed
        // conversions / withdrawals were funded with — their payout value and the system & charity contribution.
        $records = ['learnify' => self::record(function_exists('getDB') ? getDB() : null, 'waiz_conversion_journey', function_exists('getRewardSetting') ? (getRewardSetting('watch_funding_start')['at'] ?? '') : ''),
                    'hearnify' => self::record($hf, 'hf_cash_queue', (string) (self::hfSetting($hf, 'watch_funding_start') ?? ''))];
        require_once dirname(__DIR__, 2) . '/shared/global-ad-funding.php';
        $globalAds = waizGlobalAdCountToday();
        return ['success' => true, 'master' => $master, 'apps' => $apps, 'examples' => $ex, 'records' => $records,
                'global_rank_funding' => ['ads_today' => $globalAds, 'tiers' => $master['global_tiers'],
                    'rate_pct' => (int) round(($globalAds === null ? waizGlobalFloor($master['global_tiers']) : waizGlobalAdFundingRate($globalAds + 1, $master['global_tiers'])) * 100)],
                'analytics_usd_per_1000' => is_array($est) && is_numeric($est['usd_per_1000'] ?? null) ? (float) $est['usd_per_1000'] : self::ANALYTICS_DEFAULT];
    }

    /** Save the curve and every app's dollar value. $in: the form fields; per-app values as usd_learnify etc. */
    public static function save(array $in, string $actor): array
    {
        self::boot();
        $reason = trim((string) ($in['reason'] ?? ''));
        if (mb_strlen($reason) < 5) throw new DomainException('Enter a reason of at least five characters (it is kept with Pald Earn\'s audit trail).');
        $num = static function (string $k, float $lo, float $hi, string $label) use ($in): ?float {
            if (!array_key_exists($k, $in) || trim((string) $in[$k]) === '') return null;
            if (!is_numeric($in[$k])) throw new DomainException($label . ' must be a number.');
            $v = (float) $in[$k];
            if ($v < $lo || $v > $hi) throw new DomainException($label . ' must be ' . rtrim(rtrim(number_format($lo, 2), '0'), '.') . '–' . rtrim(rtrim(number_format($hi, 2), '0'), '.') . '.');
            return $v;
        };
        $base = waizWatchValueNormalize(function_exists('getRewardSetting') ? getRewardSetting('watch_value', true) : null);
        foreach ([['full', 0, 10000, 'Full-value ads a day'], ['step', 1, 10000, 'Ads per smaller step'], ['low_pct', 0, 100, 'Lowest share'],
                  ['high_pct', 0, 100, 'Highest share'], ['target_pct', 100, 1000, 'Funding target'], ['invites_per_1000wc', 0, 100000, 'Friends per 1,000 Waiz Cash'],
                  ['invites_per_10usd', 0, 100000, 'Friends per US$10'], ['confirm_seconds', 3, 120, 'Countdown seconds'],
                  ['release_pct', 0, 200, 'Funding needed for the full release'],
                  ['friend_min_ads', 1, 1000, 'Rewarded ads each fast-track friend must watch'],
                  ['now_max_php', 0, 100000, 'Withdraw now / Convert now step (pesos)'],
                  ['nominal_usd_per_1000', 0.01, 100, 'Nominal US$ per 1,000 ads'],
                  ['user_share_pct', 0, 100, 'Users\' share of an ad']] as [$k, $lo, $hi, $label]) {
            $v = $num($k, (float) $lo, (float) $hi, $label);
            if ($v !== null) $base[$k] = $v;
        }
        // Busy-day tiers (owner, 2026-11-18): up to three thresholds and a rate for every ad after the last one.
        if (array_key_exists('tier_pct_4', $in)) {
            $tiers = [];
            $prev = 0;
            for ($i = 1; $i <= 3; $i++) {
                $upTo = $num('tier_upto_' . $i, 1, 10000000, 'Busy-day tier ' . $i . ' — up to ads');
                $pct = $num('tier_pct_' . $i, 0, 100, 'Busy-day tier ' . $i . ' — funding %');
                if ($upTo === null || $pct === null) continue;
                if ((int) $upTo <= $prev) throw new DomainException('Busy-day tiers must go up: tier ' . $i . ' must be above ' . number_format($prev) . ' ads.');
                $tiers[] = [(int) $upTo, (int) round($pct)];
                $prev = (int) $upTo;
            }
            $last = $num('tier_pct_4', 0, 100, 'Busy-day rate after the last tier');
            if (!$tiers || $last === null) throw new DomainException('Enter at least one busy-day tier and the rate after it.');
            $tiers[] = [0, (int) round($last)];
            $base['global_tiers'] = waizGlobalTiersNormalize($tiers);
        }
        $base['redeem_now'] = !empty($in['redeem_now']) && $in['redeem_now'] !== '0' ? 1 : 0;
        if ((float) $base['high_pct'] < (float) $base['low_pct']) throw new DomainException('The highest share cannot be below the lowest share.');
        $all = $num('usd_all', 0, 100, 'US$ per 1,000 ads');
        $per = [];
        foreach (array_keys(self::APPS) as $slug) {
            $v = $num('usd_' . $slug, 0, 100, self::APPS[$slug] . ' US$ per 1,000 ads');
            $per[$slug] = $v ?? $all ?? null;
        }
        $hf = waizHearnifyPdo();
        $pe = waizPaldearnPdo();
        $done = [];
        // Learnify (the platform copy is also this screen's master for the curve).
        $l = waizWatchValueNormalize($base + ['usd_per_1000' => $per['learnify'] ?? $base['usd_per_1000']]);
        if ($per['learnify'] !== null) $l['usd_per_1000'] = round($per['learnify'], 4);
        if (!function_exists('saveRewardSetting') || !saveRewardSetting('watch_value', $l)) throw new RuntimeException('Learnify settings could not be saved.');
        $done[] = 'Learnify';
        if ($hf) {
            $h = waizWatchValueNormalize(self::hfCopy($hf));
            foreach ($base as $k => $v) if ($k !== 'usd_per_1000' && $k !== 'usd_per_1000_set' && $k !== 'rate_before' && $k !== 'rate_today') $h[$k] = $v;
            if ($per['hearnify'] !== null) $h['usd_per_1000'] = round($per['hearnify'], 4);
            // Its own row (2026-11-30): the whole copy is longer than hf_reward_settings' 255 characters, which the strict
            // live database refused — Hearnify then kept the built-in values whatever this page saved.
            $hf->exec('CREATE TABLE IF NOT EXISTS hf_watch_value (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, data TEXT NOT NULL,
                       updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
            $hf->prepare('INSERT INTO hf_watch_value (id, data, updated_at) VALUES (1, ?, NOW()) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = NOW()')
               ->execute([json_encode(waizWatchValueNormalize($h), JSON_UNESCAPED_SLASHES)]);
            $hf->prepare('INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,?,?,NOW())
                          ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_at=NOW()')
               ->execute(['pulse_adpool_usd_per_1000', (string) $h['usd_per_1000'], 'string']);
            $done[] = 'Hearnify';
        }
        if ($pe) {
            $p = waizWatchValueNormalize(self::peSetting($pe, 'watch_value'));
            foreach ($base as $k => $v) if ($k !== 'usd_per_1000' && $k !== 'usd_per_1000_set' && $k !== 'rate_before' && $k !== 'rate_today') $p[$k] = $v;
            if ($per['paldearn'] !== null) $p['usd_per_1000'] = round($per['paldearn'], 4);
            $pe->prepare('INSERT INTO pe_config_v2(scope,payload,actor,reason,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())')
               ->execute(['watch_value', json_encode(waizWatchValueNormalize($p)), mb_substr($actor, 0, 120), mb_substr($reason, 0, 500)]);
            $done[] = 'Pald Earn';
        }
        $est = $num('analytics_usd_per_1000', 0, 100, 'Revenue estimate');
        if ($est !== null && function_exists('saveRewardSetting')) saveRewardSetting('dash_revenue_estimate', ['usd_per_1000' => round($est, 4), 'by' => $actor, 'at' => date('c')]);
        $missing = array_values(array_diff(self::APPS, $done));
        return ['success' => true, 'message' => 'Saved for ' . implode(', ', $done) . '.' . ($missing ? ' Not reachable: ' . implode(', ', $missing) . ' — saved there next time.' : ''),
                'state' => self::state()];
    }
}

<?php
declare(strict_types=1);

/**
 * LEARNIFY WAIZ CASH v2 (owner, 2026-11-19 / 2026-11-20).
 *
 *   1,000 Waiz Cash = US$1 = ₱60. No conversion and no hidden progress: the player picks an amount (₱30 / $0.50 and up)
 *   and the withdrawal goes straight to the Redeem center, like a points withdrawal.
 *
 * Earning: every quiz / 1v1 ad pays its own value; the daily 5/5 (3 rewarded ads + 3 bonus task ads, one minute apart)
 * pays up to 10 Waiz Cash, five times a day; the optional daily invite ladder pays 50 Waiz Cash at 3, 5 and 10 qualified
 * friends; the other Waiz Cash rewards (missions, codes, ranks, bonuses, exams) keep their amounts.
 *
 * Money in = money out (shared/cash-v2.php): ads are valued at the dashboard's real revenue (default $0.30 per 1,000
 * videos, $0.005 per bonus task, 70 % to players). Every earned Waiz Cash passes lwcEarn(): × the busy-day rate of all
 * apps and × the player's own daily slowdown (after 10 ads of their day each reward pays less and less — background only,
 * never shown), then a daily cap. Invites, refunds and ranking prizes are fixed.
 *
 * Withdrawals open after the dashboard's first "Convert all" (old balances become points first) or by hand.
 *
 * Loaded by the Learnify app (learnify/functions.php) AND the dashboard (root functions.php): it only uses helpers both
 * define (getDB, getRewardSetting, saveRewardSetting, insertWaizCashTransaction, insertPointsHistory, addNotification,
 * insertRowWithLegacyIdReturningId, waizValidateWalletAccount, waizWalletMethods).
 */

require_once __DIR__ . '/cash-v2.php';
require_once __DIR__ . '/learnify-points-hold.php';

if (!function_exists('lwcDefaults')) {

    function lwcDefaults(): array
    {
        return [
            'withdraw_open' => 0,      // opened by the first Convert all (or by hand on the dashboard)
            'converted_at'  => '',
            'options_php'   => WAIZ_CASH_OPTIONS_PHP,
            'fee_percent'   => 0.0,
            'per_day'       => 1,      // withdrawals a player may make per Manila day
            'busy'          => 1,      // the busy-day rate applies to Waiz Cash rewards
            // Economy v3 (owner, 2026-11-30: 3,000 ads ≈ $1): 200 ads + 5 tasks a day are worth ≈ 25 WC to a player (was 150).
            'daily_cap'     => 25.0,   // most Waiz Cash a player earns from rewards per Manila day (0 = no cap)
            'ad_wc'         => 1,      // every quiz and 1v1 ad pays its own value in Waiz Cash
            'ad_lo'         => 60,     // … a random 60–100 % of it
            'ad_hi'         => 100,
            'daily_on'      => 1,      // the daily 5/5
            'daily_wc'      => 5.0,    // 3 ads + 3 tasks ≈ 5 WC to a player (was 10)
            'daily_max'     => 5,
            'daily_ads'     => 3,
            'daily_tasks'   => 3,
            'step_gap'      => 60,     // seconds between the ads (and between the tasks) of one daily set
            'inv_on'        => 1,      // the optional daily invite ladder
            'inv_min_ads'   => 5,      // a friend counts after this many rewarded ads of their own
            'inv_rungs'     => [[3, 3], [5, 3], [10, 4]],   // v3 (2026-11-30): 10 WC for 10 qualified friends (was 150)
        ] + waizCashEconDefaults();
    }

    /**
     * Invite milestones — qualified friends => Waiz Cash (owner, 2026-11-30: rewards that fit 3,000 ads ≈ $1). A tenth of
     * the old ladder (10 friends paid 100 WC = 20× what their first ads earn); Learnify › Rewards › Invite milestones edits
     * the amounts (reward setting invite_milestones), the thresholds stay fixed.
     */
    function lwcInviteMilestones(): array
    {
        $out = [10 => 10, 100 => 100, 500 => 350, 1000 => 500, 2000 => 1000, 4000 => 2700, 7000 => 2900, 10000 => 5000];
        $c = function_exists('getRewardSetting') ? getRewardSetting('invite_milestones') : null;
        if (is_array($c)) foreach ($out as $t => $wc) if (is_numeric($c[$t] ?? $c[(string) $t] ?? null)) $out[$t] = max(0, min(1000000, (int) ($c[$t] ?? $c[(string) $t])));
        return $out;
    }

    function lwcSettings(bool $fresh = false): array
    {
        static $memo = null;
        if ($memo !== null && !$fresh) return $memo;
        $raw = function_exists('getRewardSetting') ? getRewardSetting('wc_cash', $fresh) : null;
        return $memo = lwcNormalize(is_array($raw) ? $raw : []);
    }

    function lwcNormalize(array $c): array
    {
        $d = lwcDefaults();
        $num = static fn(string $k, float $lo, float $hi): float => is_numeric($c[$k] ?? null) ? max($lo, min($hi, (float) $c[$k])) : (float) $d[$k];
        $rungs = [];
        foreach (is_array($c['inv_rungs'] ?? null) ? $c['inv_rungs'] : $d['inv_rungs'] as $r) {
            if (!is_array($r) || count($r) < 2) continue;
            $cnt = max(1, min(1000, (int) $r[0]));
            $rungs[$cnt] = [$cnt, round(max(0.0, min(100000.0, (float) $r[1])), 2)];
        }
        ksort($rungs);
        $out = [
            'withdraw_open' => (int) $num('withdraw_open', 0, 1),
            'converted_at'  => is_string($c['converted_at'] ?? null) ? substr((string) $c['converted_at'], 0, 19) : '',
            'options_php'   => waizCashOptionsNormalize($c['options_php'] ?? null, WAIZ_CASH_MIN_PHP, 1000),
            'fee_percent'   => round($num('fee_percent', 0, 20), 2),
            'per_day'       => (int) $num('per_day', 1, 10),
            'busy'          => (int) $num('busy', 0, 1),
            'daily_cap'     => round($num('daily_cap', 0, 100000), 2),
            'ad_wc'         => (int) $num('ad_wc', 0, 1),
            'ad_lo'         => (int) $num('ad_lo', 0, 100),
            'ad_hi'         => (int) $num('ad_hi', 0, 100),
            'daily_on'      => (int) $num('daily_on', 0, 1),
            'daily_wc'      => round($num('daily_wc', 0, 10000), 2),
            'daily_max'     => (int) $num('daily_max', 1, 50),
            'daily_ads'     => (int) $num('daily_ads', 0, 20),
            'daily_tasks'   => (int) $num('daily_tasks', 0, 20),
            'step_gap'      => (int) $num('step_gap', 0, 3600),
            'inv_on'        => (int) $num('inv_on', 0, 1),
            'inv_min_ads'   => (int) $num('inv_min_ads', 0, 200),
            'inv_rungs'     => array_slice(array_values($rungs), 0, 8) ?: $d['inv_rungs'],
        ] + waizCashEconNormalize($c);
        if ($out['ad_hi'] < $out['ad_lo']) $out['ad_hi'] = $out['ad_lo'];
        if ($out['daily_ads'] + $out['daily_tasks'] < 1) $out['daily_ads'] = 1;
        return $out;
    }

    function lwcSaveSettings(array $in): array
    {
        $cur = lwcSettings(true);
        lwcSchema();
        $next = lwcNormalize(array_merge($cur, array_intersect_key($in, lwcDefaults())));
        if (!saveRewardSetting('wc_cash', $next)) return ['ok' => false, 'msg' => 'Could not save the Waiz Cash settings.'];
        lwcSettings(true);
        return ['ok' => true, 'msg' => 'Waiz Cash settings saved.', 'settings' => $next];
    }

    /**
     * Owner, 2026-11-19: "change all minimum withdrawals, points and cash, to $0.50 — ₱30 on the PH server". Applied ONCE
     * to the saved economy setting (30,000 points = ₱30, abroad $0.50); the old values are kept in the marker, and a
     * later dashboard edit is never overwritten.
     */
    function lwcApplyMinimumsOnce(): void
    {
        static $done = false;
        if ($done) return;
        $done = true;
        try {
            $mark = getRewardSetting('min_050_v1', true);
            if (is_array($mark) && !empty($mark['at'])) return;
            $e = getRewardSetting('economy', true);
            $e = is_array($e) ? $e : [];
            $old = ['min_redeem' => $e['min_redeem'] ?? null, 'intl_min_usd' => $e['intl_min_usd'] ?? null];
            $e['min_redeem'] = 30000;
            $e['intl_min_usd'] = 0.5;
            if (saveRewardSetting('economy', $e)) saveRewardSetting('min_050_v1', ['at' => date('Y-m-d H:i:s'), 'old' => $old]);
        } catch (Throwable $ex) { error_log('lwcApplyMinimumsOnce: ' . $ex->getMessage()); }
    }

    /** Waiz Cash v2 is the Waiz Cash (2026-11-20: the old conversion to points was removed). */
    function lwcOn(): bool
    {
        return true;
    }

    function lwcManilaDay(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d');
    }

    function lwcNow(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d H:i:s');
    }

    function lwcSecs(string $from, string $to): int
    {
        $tz = new DateTimeZone('Asia/Manila');
        return (new DateTimeImmutable($to, $tz))->getTimestamp() - (new DateTimeImmutable($from, $tz))->getTimestamp();
    }

    function lwcWatchValue(): array
    {
        require_once __DIR__ . '/watch-value.php';
        if (function_exists('wlrWatchValue')) return wlrWatchValue();
        return waizWatchValueNormalize(function_exists('getRewardSetting') ? getRewardSetting('watch_value') : null);
    }

    /** Tables (DDL — never inside a transaction). */
    function lwcSchema(?PDO $db = null): bool
    {
        static $done = false;
        if ($done) return true;
        $db = $db ?: getDB();
        if ($db->inTransaction()) return false;
        $done = true;
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        try {
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_wc_withdrawals (
                id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, redeem_tx_id INT NOT NULL, wc DECIMAL(12,2) NOT NULL,
                php DECIMAL(10,2) NOT NULL, amount DECIMAL(12,2) NOT NULL, currency VARCHAR(3) NOT NULL DEFAULT 'PHP', method VARCHAR(30) NOT NULL,
                day DATE NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'pending', created_at DATETIME NOT NULL, settled_at DATETIME NULL,
                UNIQUE KEY uq_wcw_tx (redeem_tx_id), KEY idx_wcw_user (user_id, day)) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_wc_daily (
                user_id INT NOT NULL, day DATE NOT NULL, earned DECIMAL(12,2) NOT NULL DEFAULT 0, ads INT NOT NULL DEFAULT 0,
                ad_wc DECIMAL(12,2) NOT NULL DEFAULT 0, PRIMARY KEY (user_id, day)) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_wc_ad_pay (
                claim_id BIGINT NOT NULL PRIMARY KEY, user_id INT NOT NULL, claim_type VARCHAR(40) NOT NULL, wc DECIMAL(10,2) NOT NULL,
                busy_pct TINYINT UNSIGNED NOT NULL DEFAULT 100, created_at DATETIME NOT NULL, KEY idx_wcap_user (user_id, created_at)) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_wc_sets (
                id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, day DATE NOT NULL, ads_done TINYINT UNSIGNED NOT NULL DEFAULT 0,
                last_ad_at DATETIME NULL, started_at DATETIME NOT NULL, status VARCHAR(8) NOT NULL DEFAULT 'open', wc DECIMAL(10,2) NULL,
                used_at DATETIME NULL, KEY idx_wcs_user (user_id, day, status)) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_wc_invite_claims (
                user_id INT NOT NULL, period VARCHAR(10) NOT NULL, rung SMALLINT UNSIGNED NOT NULL, wc DECIMAL(10,2) NOT NULL, created_at DATETIME NOT NULL,
                PRIMARY KEY (user_id, period, rung)) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_cash_convert_batches (
                id INT AUTO_INCREMENT PRIMARY KEY, rate_cash DECIMAL(14,4) NOT NULL, rate_points BIGINT NOT NULL,
                include_held TINYINT(1) NOT NULL DEFAULT 1, start_new TINYINT(1) NOT NULL DEFAULT 1, status VARCHAR(12) NOT NULL DEFAULT 'running',
                users INT NOT NULL DEFAULT 0, cash_total DECIMAL(16,2) NOT NULL DEFAULT 0, held_users INT NOT NULL DEFAULT 0,
                held_total DECIMAL(16,2) NOT NULL DEFAULT 0, points_total BIGINT NOT NULL DEFAULT 0, skipped_total DECIMAL(16,2) NOT NULL DEFAULT 0,
                last_user_id INT NOT NULL DEFAULT 0, actor VARCHAR(80) NOT NULL DEFAULT '', started_at DATETIME NOT NULL, finished_at DATETIME NULL) $t");
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_cash_convert_items (
                batch_id INT NOT NULL, user_id INT NOT NULL, cash DECIMAL(12,2) NOT NULL, held DECIMAL(12,2) NOT NULL DEFAULT 0,
                skipped DECIMAL(12,2) NOT NULL DEFAULT 0, points BIGINT NOT NULL, created_at DATETIME NOT NULL,
                PRIMARY KEY (batch_id, user_id), KEY idx_wcci_user (user_id)) $t");
            if (function_exists('tableHasColumn') && !tableHasColumn($db, 'users', 'wc_convert_notice')) {
                $db->exec("ALTER TABLE users ADD COLUMN wc_convert_notice INT(11) NOT NULL DEFAULT 0");
            }
        } catch (Throwable $e) {
            error_log('lwcSchema: ' . $e->getMessage());
            return false;
        }
        return true;
    }

    /* ================================================================== */
    /*  EARNING (every amount below is computed on the server)             */
    /* ================================================================== */

    /** Verified rewarded ads this player watched in Learnify today (the slowdown's input). */
    function lwcAdsToday(PDO $db, int $uid): int
    {
        try {
            $start = function_exists('waizAdDayStart') ? waizAdDayStart() : (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->getTimestamp();
            $q = $db->prepare("SELECT COUNT(*) FROM monetag_app_claims WHERE user_id = ? AND status = 'consumed' AND consumed_at >= FROM_UNIXTIME(?)
                                 AND claim_type NOT IN ('get_code_page', 'get_brainpass_page')");
            $q->execute([$uid, $start]);
            return (int) $q->fetchColumn();
        } catch (Throwable $e) { return 0; }
    }

    /** busy-day rate × the player's own daily slowdown (1 = full) — the background multiplier of earned Waiz Cash. */
    function lwcFactor(PDO $db, int $uid): array
    {
        $s = lwcSettings();
        $busy = $s['busy'] ? waizCashBusyRate(lwcWatchValue()) : ['rate' => 1.0, 'percent' => 100];
        static $joined = [];
        if (!array_key_exists($uid, $joined)) {
            try { $q = $db->prepare('SELECT created_at FROM users WHERE id = ?'); $q->execute([$uid]); $joined[$uid] = (string) ($q->fetchColumn() ?: ''); }
            catch (Throwable $e) { $joined[$uid] = ''; }
        }
        $decay = waizCashPlayerDecay(lwcAdsToday($db, $uid), $s, $joined[$uid]);   // the daily curve (a new player's first week: 15 full ads)
        return ['rate' => round((float) $busy['rate'] * $decay, 4), 'busy_pct' => (int) $busy['percent'], 'decay' => $decay];
    }

    /**
     * The Waiz Cash a reward really pays: × the busy-day rate × the player's slowdown, then clamped to what is left of the
     * daily cap. Call INSIDE the crediting transaction (the cap counter is read FOR UPDATE). Exempt sources (invites,
     * refunds, ranking prizes, corrections) are paid as they are.
     *
     * @return array{wc: float, asked: float, busy_pct: int, capped: bool}
     */
    function lwcEarn(PDO $db, int $uid, float $wc, string $source, bool $exempt = false): array
    {
        $wc = round(max(0.0, $wc), 2);
        $out = ['wc' => $wc, 'asked' => $wc, 'busy_pct' => 100, 'capped' => false];
        if ($wc <= 0 || $exempt) return $out;
        $s = lwcSettings();
        $f = lwcFactor($db, $uid);
        $out['busy_pct'] = $f['busy_pct'];
        $wc = round($wc * $f['rate'], 2);
        if ($s['daily_cap'] > 0 && $wc > 0) {
            $day = lwcManilaDay();
            try {
                $db->prepare('INSERT IGNORE INTO waiz_wc_daily (user_id, day) VALUES (?, ?)')->execute([$uid, $day]);
                $q = $db->prepare('SELECT earned FROM waiz_wc_daily WHERE user_id = ? AND day = ? FOR UPDATE');
                $q->execute([$uid, $day]);
                $left = max(0.0, round($s['daily_cap'] - (float) $q->fetchColumn(), 2));
                if ($wc > $left) { $wc = $left; $out['capped'] = true; }
                if ($wc > 0) $db->prepare('UPDATE waiz_wc_daily SET earned = earned + ? WHERE user_id = ? AND day = ?')->execute([$wc, $uid, $day]);
            } catch (Throwable $e) {
                // No counter table yet (first request after upload, inside a transaction): pay nothing rather than uncapped.
                error_log('lwcEarn cap: ' . $e->getMessage());
                $wc = 0.0; $out['capped'] = true;
            }
        }
        $out['wc'] = round(max(0.0, $wc), 2);
        return $out;
    }

    /** Claim types whose ad pays its own value in Waiz Cash (quiz and 1v1). */
    function lwcAdPays(string $claimType): bool
    {
        return (bool) preg_match('/^(quiz_|battle_)/', $claimType);
    }

    /**
     * A consumed quiz / 1v1 ad pays its value: $0.30 / 1,000 × 70 % = 0.21 Waiz Cash × a random 60–100 % × the busy-day
     * rate × the player's slowdown. Once per claim (claim_id is the key); runs inside whatever transaction consumed it.
     */
    function lwcAdEarn(PDO $db, int $uid, int $claimId, string $claimType): float
    {
        if ($uid <= 0 || $claimId <= 0 || !lwcAdPays($claimType)) return 0.0;
        $s = lwcSettings();
        if (!$s['ad_wc']) return 0.0;
        $f = lwcFactor($db, $uid);
        $wc = round(waizCashAdUnits($s) * waizCashRandomShare((float) $s['ad_lo'], (float) $s['ad_hi']) * $f['rate'], 2);
        if ($wc <= 0) return 0.0;
        try {
            $ins = $db->prepare('INSERT IGNORE INTO waiz_wc_ad_pay (claim_id, user_id, claim_type, wc, busy_pct, created_at) VALUES (?, ?, ?, ?, ?, NOW())');
            $ins->execute([$claimId, $uid, substr($claimType, 0, 40), $wc, (int) $f['busy_pct']]);
            if ($ins->rowCount() !== 1) return 0.0;
            $db->prepare('UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?')->execute([$wc, $uid]);
            insertWaizCashTransaction($db, $uid, $wc, 'credit', str_starts_with($claimType, 'battle_') ? '1v1 ad' : 'Quiz ad', $claimId);
            $db->prepare('INSERT INTO waiz_wc_daily (user_id, day, ads, ad_wc) VALUES (?, ?, 1, ?) ON DUPLICATE KEY UPDATE ads = ads + 1, ad_wc = ad_wc + VALUES(ad_wc)')
               ->execute([$uid, lwcManilaDay(), $wc]);
            $GLOBALS['LWC_AD_EARNED'] = round((float) ($GLOBALS['LWC_AD_EARNED'] ?? 0) + $wc, 2);
            return $wc;
        } catch (Throwable $e) {
            error_log('lwcAdEarn: ' . $e->getMessage());
            return 0.0;
        }
    }

    /* ================================================================== */
    /*  THE DAILY 5/5: 3 ads + 3 bonus task ads → up to 10 Waiz Cash       */
    /* ================================================================== */

    function lwcDailyInfo(PDO $db, int $uid): array
    {
        $s = lwcSettings();
        $day = lwcManilaDay();
        $c = $db->prepare("SELECT COUNT(*) FROM waiz_wc_sets WHERE user_id = ? AND day = ? AND status = 'used'");
        $c->execute([$uid, $day]);
        $used = (int) $c->fetchColumn();
        $o = $db->prepare("SELECT id, ads_done, last_ad_at, started_at FROM waiz_wc_sets WHERE user_id = ? AND status = 'open' ORDER BY id DESC LIMIT 1");
        $o->execute([$uid]);
        $open = $o->fetch(PDO::FETCH_ASSOC) ?: null;
        $now = lwcNow();
        $tasks = 0; $adWait = 0; $taskWait = 0;
        if ($open) {
            if (!empty($open['last_ad_at'])) $adWait = max(0, $s['step_gap'] - lwcSecs((string) $open['last_ad_at'], $now));
            if ($s['daily_tasks'] > 0) {
                [$tasks, $last] = waizCashSpaced(waizCashTaskTimes($db, 'learnify', $uid, (string) $open['started_at']), $s['step_gap']);
                if ($last !== null) $taskWait = max(0, $s['step_gap'] - (time() - $last));
            }
        }
        return ['on' => (bool) $s['daily_on'], 'used' => $used, 'max' => $s['daily_max'], 'left' => max(0, $s['daily_max'] - $used),
                'wc' => $s['daily_wc'], 'need_ads' => $s['daily_ads'], 'need_tasks' => $s['daily_tasks'], 'gap' => $s['step_gap'],
                'open' => $open ? ['id' => (int) $open['id'], 'ads' => min($s['daily_ads'], (int) $open['ads_done']), 'tasks' => min($s['daily_tasks'], $tasks),
                                   'ad_wait' => $adWait, 'task_wait' => $taskWait] : null];
    }

    /** Start (or resume) today's next set: from now on its ads and bonus tasks count. */
    function lwcDailyOpen(int $uid): array
    {
        $db = getDB();
        lwcSchema($db);
        $s = lwcSettings();
        if (!$s['daily_on']) return ['ok' => false, 'msg' => 'The daily Waiz Cash set is paused right now.'];
        $i = lwcDailyInfo($db, $uid);
        if (!$i['open']) {
            if ($i['left'] <= 0) return ['ok' => false, 'msg' => 'All ' . $i['max'] . ' sets are done for today. New ones open tomorrow.', 'state' => lwcState($uid)];
            $db->prepare("INSERT INTO waiz_wc_sets (user_id, day, ads_done, started_at, status) VALUES (?, ?, 0, ?, 'open')")->execute([$uid, lwcManilaDay(), lwcNow()]);
        }
        return ['ok' => true, 'state' => lwcState($uid)];
    }

    /** One rewarded ad of the open set (Learnify's ad gate: no token = an ad to watch; a token = the watched ad). */
    function lwcDailyAd(int $uid, string $adToken = '', string $adProof = ''): array
    {
        $db = getDB();
        $lock = 'learnify:wc_daily:' . $uid;
        $q = $db->prepare('SELECT GET_LOCK(?, 5)'); $q->execute([$lock]);
        if (!(int) $q->fetchColumn()) return ['ok' => false, 'msg' => 'Please try again.'];
        try {
            $i = lwcDailyInfo($db, $uid);
            if (!$i['open']) return ['ok' => false, 'msg' => 'Tap Start first.'];
            if ($i['open']['ads'] >= $i['need_ads']) return ['ok' => false, 'msg' => 'Ads done — finish the bonus tasks.'];
            if ($i['open']['ad_wait'] > 0) return ['ok' => false, 'cooldown' => true, 'cooldown_seconds' => $i['open']['ad_wait'], 'msg' => 'Next ad in ' . $i['open']['ad_wait'] . 's.'];
            if ($adToken === '') {
                if (function_exists('waizLearnifyAvailableRewardNetworks') && !waizLearnifyAvailableRewardNetworks('wc_daily')) {
                    return ['ok' => false, 'ads_unavailable' => true, 'msg' => 'Ads are unavailable right now. Try again in a moment.'];
                }
                if (function_exists('waizLearnifyAdDayLimit') && ($limit = waizLearnifyAdDayLimit($uid)) !== null) return $limit;
            }
            if (!monetagConsumePendingClaim($uid, 'wc_daily', $adToken, $adProof)) {
                if ($adToken !== '' && function_exists('monetagBlockedAdResponse') && ($blocked = monetagBlockedAdResponse())) return $blocked;
                return ['ok' => false, 'ads_required' => true] + waizIssueAdClaim($uid, 'wc_daily') + ['msg' => 'Watch an ad for your daily Waiz Cash.'];
            }
            $db->prepare("UPDATE waiz_wc_sets SET ads_done = ads_done + 1, last_ad_at = ? WHERE id = ? AND status = 'open' AND ads_done < ?")
               ->execute([lwcNow(), $i['open']['id'], $i['need_ads']]);
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
        }
        $i = lwcDailyInfo($db, $uid);
        if ($i['open'] && $i['open']['ads'] >= $i['need_ads'] && $i['open']['tasks'] >= $i['need_tasks']) return lwcDailyGo($uid);
        return ['ok' => true, 'msg' => 'Ad counted.', 'state' => lwcState($uid)];
    }

    /** Every ad and task of the set done: pay it (up to daily_wc, × busy-day rate × slowdown, inside the daily cap). */
    function lwcDailyGo(int $uid): array
    {
        $db = getDB();
        $s = lwcSettings();
        $i = lwcDailyInfo($db, $uid);
        if (!$i['open']) return ['ok' => false, 'msg' => 'Tap Start first.'];
        if ($i['open']['ads'] < $i['need_ads']) return ['ok' => false, 'msg' => 'Watch the ads first.'];
        if ($i['open']['tasks'] < $i['need_tasks']) return ['ok' => false, 'msg' => 'Finish the bonus tasks first.'];
        $paid = 0.0;
        try {
            $db->beginTransaction();
            $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$uid]);
            $c = $db->prepare("SELECT COUNT(*) FROM waiz_wc_sets WHERE user_id = ? AND day = ? AND status = 'used'");
            $c->execute([$uid, lwcManilaDay()]);
            if ((int) $c->fetchColumn() >= $s['daily_max']) { $db->rollBack(); return ['ok' => false, 'msg' => 'All sets are done for today.']; }
            $m = $db->prepare("UPDATE waiz_wc_sets SET status = 'used', used_at = ? WHERE id = ? AND status = 'open'");
            $m->execute([lwcNow(), $i['open']['id']]);
            if ($m->rowCount() !== 1) { $db->rollBack(); return ['ok' => false, 'msg' => 'Please try again.']; }
            $paid = lwcEarn($db, $uid, (float) $s['daily_wc'], 'Daily Waiz Cash')['wc'];
            if ($paid > 0) {
                $db->prepare('UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?')->execute([$paid, $uid]);
                insertWaizCashTransaction($db, $uid, $paid, 'credit', 'Daily Waiz Cash ' . ($i['used'] + 1) . '/' . $i['max'], (int) $i['open']['id']);
            }
            $db->prepare('UPDATE waiz_wc_sets SET wc = ? WHERE id = ?')->execute([$paid, $i['open']['id']]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('lwcDailyGo: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Could not finish the set. Please try again.'];
        }
        return ['ok' => true, 'paid' => $paid, 'msg' => '+' . waizCashFormat($paid) . ' Waiz Cash', 'state' => lwcState($uid)];
    }

    /* ================================================================== */
    /*  INVITES: optional daily ladder (3 / 5 / 10 → +50 Waiz Cash each)   */
    /* ================================================================== */

    /**
     * Friends who joined with this player's link today and count: the invite guard judged them a real new person on their
     * own device (users.ref_guard = 'ok') and they watched at least inv_min_ads rewarded ads in Learnify — an account
     * that only opened the app never counts.
     */
    function lwcInvitesToday(PDO $db, int $uid): int
    {
        $s = lwcSettings();
        try {
            $start = function_exists('waizAdDayStart') ? waizAdDayStart() : (new DateTimeImmutable('today', new DateTimeZone('Asia/Manila')))->getTimestamp();
            $sql = "SELECT COUNT(*) FROM referrals r JOIN users f ON f.id = r.referred_id
                     WHERE r.referrer_id = ? AND r.created_at >= FROM_UNIXTIME(?) AND f.ref_guard = 'ok'"
                 . ($s['inv_min_ads'] > 0 ? " AND (SELECT COUNT(*) FROM monetag_app_claims a WHERE a.user_id = f.id AND a.status = 'consumed') >= " . (int) $s['inv_min_ads'] : '');
            $q = $db->prepare($sql);
            $q->execute([$uid, $start]);
            return (int) $q->fetchColumn();
        } catch (Throwable $e) { error_log('lwcInvitesToday: ' . $e->getMessage()); return 0; }
    }

    function lwcInviteState(PDO $db, int $uid): array
    {
        $s = lwcSettings();
        $period = lwcManilaDay();
        $have = $s['inv_on'] ? lwcInvitesToday($db, $uid) : 0;
        $claimed = [];
        try {
            $q = $db->prepare('SELECT rung FROM waiz_wc_invite_claims WHERE user_id = ? AND period = ?');
            $q->execute([$uid, $period]);
            $claimed = array_flip(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []));
        } catch (Throwable $e) {}
        $rungs = [];
        foreach ($s['inv_rungs'] as [$cnt, $wc]) $rungs[] = ['count' => $cnt, 'wc' => $wc, 'claimed' => isset($claimed[$cnt]), 'ready' => $have >= $cnt && !isset($claimed[$cnt])];
        $next = null;
        foreach ($rungs as $r) if (!$r['claimed'] && $have < $r['count']) { $next = $r; break; }
        return ['on' => (bool) $s['inv_on'], 'today' => $have, 'min_ads' => $s['inv_min_ads'], 'rungs' => $rungs, 'next' => $next,
                'ready' => count(array_filter($rungs, static fn($r) => $r['ready']))];
    }

    /** Claim every reached rung of today's invite ladder (fixed Waiz Cash — invites keep their amounts). */
    function lwcClaimInvites(int $uid): array
    {
        $db = getDB();
        lwcSchema($db);
        $st = lwcInviteState($db, $uid);
        if (!$st['on']) return ['ok' => false, 'msg' => 'Invite rewards are paused right now.'];
        $paid = 0.0;
        try {
            $db->beginTransaction();
            $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$uid]);
            foreach ($st['rungs'] as $r) {
                if (!$r['ready'] || $r['wc'] <= 0) continue;
                $ins = $db->prepare('INSERT IGNORE INTO waiz_wc_invite_claims (user_id, period, rung, wc, created_at) VALUES (?, ?, ?, ?, ?)');
                $ins->execute([$uid, lwcManilaDay(), $r['count'], $r['wc'], lwcNow()]);
                if ($ins->rowCount() !== 1) continue;
                $db->prepare('UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?')->execute([$r['wc'], $uid]);
                insertWaizCashTransaction($db, $uid, (float) $r['wc'], 'credit', 'Invite reward: ' . $r['count'] . ' friends today');
                $paid += (float) $r['wc'];
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('lwcClaimInvites: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Could not claim right now. Please try again.'];
        }
        if ($paid <= 0) return ['ok' => false, 'msg' => 'Invite more friends to reach the next reward.', 'state' => lwcState($uid)];
        return ['ok' => true, 'paid' => $paid, 'msg' => '+' . waizCashFormat($paid) . ' Waiz Cash', 'state' => lwcState($uid)];
    }

    /* ================================================================== */
    /*  STATE (what the Waiz Cash page shows)                              */
    /* ================================================================== */

    function lwcLedgerSum(PDO $db, int $uid): float
    {
        $q = $db->prepare("SELECT COALESCE(SUM(IF(type = 'credit', amount, -amount)), 0) FROM waiz_cash_transactions WHERE user_id = ?");
        $q->execute([$uid]);
        return round((float) $q->fetchColumn(), 2);
    }

    /** The player's region (currency + payout methods); PH defaults when the app's region helper is not loaded. */
    function lwcRegion(int $uid): array
    {
        if (function_exists('waizUserRegionInfo')) {
            try { $r = waizUserRegionInfo($uid); return ['currency' => (string) ($r['currency'] ?? 'PHP'), 'methods' => (array) ($r['methods'] ?? ['GCash', 'Maya', 'PayPal', 'TON'])]; }
            catch (Throwable $e) {}
        }
        return ['currency' => 'PHP', 'methods' => ['GCash', 'Maya', 'PayPal', 'TON']];
    }

    function lwcMoney(float $php, string $currency, string $direction = 'payout'): array
    {
        if (function_exists('waizLocaleEngine')) waizLocaleEngine();
        return waizCashMoneyLabel($php, $currency, $direction);
    }

    function lwcMask(string $acc): string
    {
        $acc = trim($acc);
        if ($acc === '') return '';
        if (str_contains($acc, '@')) { [$a, $b] = explode('@', $acc, 2); return mb_substr($a, 0, 2) . '•••@' . $b; }
        return strlen($acc) <= 6 ? $acc : substr($acc, 0, 4) . '•••' . substr($acc, -3);
    }

    function lwcState(int $uid): array
    {
        $db = getDB();
        lwcSchema($db);
        $s = lwcSettings();
        $u = $db->prepare('SELECT waiz_cash, wallet_method, wallet_name, wallet_number FROM users WHERE id = ?');
        $u->execute([$uid]);
        $row = $u->fetch(PDO::FETCH_ASSOC) ?: [];
        $balance = round((float) ($row['waiz_cash'] ?? 0), 2);
        $region = lwcRegion($uid);
        $cur = $region['currency'];
        $options = [];
        foreach ($s['options_php'] as $php) {
            $need = waizCashUnitsForPhp((float) $php);
            $m = lwcMoney((float) $php, $cur);
            $options[] = ['php' => $php, 'wc' => $need, 'label' => $m['label'], 'affordable' => $balance + 0.00001 >= $need,
                          'short' => max(0, round($need - $balance, 2))];
        }
        $day = lwcManilaDay();
        $today = ['earned' => 0.0, 'ad_wc' => 0.0];
        try {
            $q = $db->prepare('SELECT earned, ad_wc FROM waiz_wc_daily WHERE user_id = ? AND day = ?');
            $q->execute([$uid, $day]);
            if ($r = $q->fetch(PDO::FETCH_ASSOC)) $today = ['earned' => (float) $r['earned'], 'ad_wc' => (float) $r['ad_wc']];
        } catch (Throwable $e) {}
        $withdrawals = [];
        $todayCount = 0;
        try {
            $q = $db->prepare("SELECT w.id, w.wc, w.amount, w.currency, w.method, w.status, w.day, w.created_at, w.settled_at, r.acc_number, r.admin_comment
                                 FROM waiz_wc_withdrawals w LEFT JOIN redeem_transactions r ON r.id = w.redeem_tx_id
                                WHERE w.user_id = ? ORDER BY w.id DESC LIMIT 6");
            $q->execute([$uid]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $w) {
                if ($w['day'] === $day && $w['status'] !== 'returned') $todayCount++;
                $withdrawals[] = ['id' => (int) $w['id'], 'wc' => (float) $w['wc'], 'label' => waizCashAmountLabel((float) $w['amount'], (string) $w['currency']),
                                  'method' => (string) $w['method'], 'account' => lwcMask((string) ($w['acc_number'] ?? '')),
                                  'status' => (string) $w['status'], 'note' => $w['status'] === 'returned' ? (string) ($w['admin_comment'] ?? '') : '',
                                  'at' => (string) ($w['settled_at'] ?: $w['created_at'])];
            }
        } catch (Throwable $e) {}
        $history = [];
        try {
            $q = $db->prepare('SELECT amount, type, description, created_at FROM waiz_cash_transactions WHERE user_id = ? ORDER BY id DESC LIMIT 12');
            $q->execute([$uid]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $h) {
                $history[] = ['wc' => ($h['type'] === 'debit' ? -1 : 1) * (float) $h['amount'], 'what' => (string) ($h['description'] ?: 'Waiz Cash'), 'at' => (string) $h['created_at']];
            }
        } catch (Throwable $e) {}
        $journey = null;
        try {
            $q = $db->prepare("SELECT id, wc_amount FROM waiz_conversion_journey WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1");
            $q->execute([$uid]);
            if ($j = $q->fetch(PDO::FETCH_ASSOC)) $journey = ['wc' => (float) $j['wc_amount']];
        } catch (Throwable $e) {}
        $notice = 0;
        try {
            $q = $db->prepare('SELECT wc_convert_notice FROM users WHERE id = ?');
            $q->execute([$uid]);
            $notice = (int) $q->fetchColumn();
            if ($notice > 0) $db->prepare('UPDATE users SET wc_convert_notice = 0 WHERE id = ?')->execute([$uid]);
        } catch (Throwable $e) {}
        $methods = [];
        $all = function_exists('waizWalletMethods') ? waizWalletMethods() : [];
        foreach ($region['methods'] as $m) {
            if (!isset($all[$m])) continue;
            $methods[] = ['key' => $m, 'label' => (string) $all[$m]['label'], 'type' => (string) $all[$m]['type'],
                          'placeholder' => (string) ($all[$m]['placeholder'] ?? ''), 'icon' => (string) ($all[$m]['icon_url'] ?? '')];
        }
        $savedMethod = (string) ($row['wallet_method'] ?? '');
        $perAd = waizCashAdUnits($s);
        return [
            'ok'        => true,
            'on'        => true,
            'open'      => $s['withdraw_open'] === 1,
            'balance'   => $balance,
            'money'     => lwcMoney(waizCashPhpForUnits($balance), $cur, 'nearest'),
            'currency'  => $cur,
            'unit'      => ['wc' => WAIZ_CASH_UNITS_PER_USD, 'label' => lwcMoney((float) WAIZ_CASH_PHP_PER_USD, $cur)['label']],
            'options'   => $options,
            'fee_percent' => $s['fee_percent'],
            'per_day'   => $s['per_day'],
            'left_today' => max(0, $s['per_day'] - $todayCount),
            'methods'   => $methods,
            'wallet'    => $savedMethod !== '' && trim((string) ($row['wallet_number'] ?? '')) !== ''
                ? ['method' => $savedMethod, 'name' => (string) ($row['wallet_name'] ?? ''), 'account' => lwcMask((string) $row['wallet_number'])] : null,
            'today'     => ['earned' => round($today['earned'] + $today['ad_wc'], 2)],
            'per_ad'    => ['hi' => round($perAd * $s['ad_hi'] / 100, 2), 'on' => (bool) $s['ad_wc']],
            'daily'     => lwcDailyInfo($db, $uid),
            'invites'   => lwcInviteState($db, $uid),
            'withdrawals' => $withdrawals,
            'history'   => $history,
            'journey'   => $journey,
            'notice'    => $notice,
        ];
    }

    function waizDisplayMoneySafe(float $amount, string $currency): string
    {
        return waizCashAmountLabel($amount, $currency ?: 'PHP');
    }

    /* ================================================================== */
    /*  WITHDRAW                                                           */
    /* ================================================================== */

    /**
     * Withdraw one of the amounts. $in: php, method, acc_name, acc_number, save_wallet (1), use_saved (1).
     * The Waiz Cash leaves the balance at once (ledger debit) and the request waits in the Redeem center.
     */
    function lwcWithdraw(int $uid, array $in): array
    {
        if ($uid <= 0) return ['ok' => false, 'msg' => 'Please log in first.'];
        $s = lwcSettings(true);
        if ($s['withdraw_open'] !== 1) return ['ok' => false, 'msg' => 'Waiz Cash withdrawals open soon. Keep earning — your Waiz Cash is safe.'];
        $php = (int) round((float) ($in['php'] ?? 0));
        if (!in_array($php, $s['options_php'], true)) return ['ok' => false, 'msg' => 'Choose one of the amounts shown.'];
        $db = getDB();
        lwcSchema($db);
        if (function_exists('waizEnsureWalletAddressSchema')) { try { waizEnsureWalletAddressSchema($db); } catch (Throwable $e) {} }
        try { ensureColumns($db, 'redeem_transactions', ['currency' => "ALTER TABLE redeem_transactions ADD COLUMN currency VARCHAR(3) DEFAULT NULL AFTER pesos"]); } catch (Throwable $e) {}
        $region = lwcRegion($uid);
        $cur = $region['currency'];
        $useSaved = !empty($in['use_saved']);
        $need = waizCashUnitsForPhp((float) $php);
        $day = lwcManilaDay();
        $guard = null;
        try {
            $db->beginTransaction();
            $q = $db->prepare('SELECT id, waiz_cash, wallet_method, wallet_name, wallet_number FROM users WHERE id = ? FOR UPDATE');
            $q->execute([$uid]);
            $user = $q->fetch(PDO::FETCH_ASSOC);
            if (!$user) { $db->rollBack(); return ['ok' => false, 'msg' => 'Please log in first.']; }
            // Exactly a listed method: the old normalizer turns any unknown name into GCash.
            $method = trim($useSaved ? (string) $user['wallet_method'] : (string) ($in['method'] ?? ''));
            $name = trim($useSaved ? (string) $user['wallet_name'] : (string) ($in['acc_name'] ?? ''));
            $acc = trim($useSaved ? (string) $user['wallet_number'] : (string) ($in['acc_number'] ?? ''));
            if (!in_array($method, $region['methods'], true) || !array_key_exists($method, waizWalletMethods())) {
                $db->rollBack(); return ['ok' => false, 'msg' => 'Choose a payout method available in your country.', 'field' => 'method'];
            }
            if ($name === '' || mb_strlen($name) > 100) { $db->rollBack(); return ['ok' => false, 'msg' => 'Enter the account name.', 'field' => 'acc_name']; }
            $err = waizValidateWalletAccount($method, $acc);
            if ($err !== '') { $db->rollBack(); return ['ok' => false, 'msg' => $err, 'field' => 'acc_number']; }
            foreach (["SELECT id FROM users WHERE wallet_number = ? AND id != ? AND wallet_number IS NOT NULL LIMIT 1",
                      "SELECT id FROM user_wallets WHERE acc_number = ? AND user_id != ? LIMIT 1"] as $sql) {
                try { $d = $db->prepare($sql); $d->execute([$acc, $uid]); if ($d->fetch()) { $db->rollBack(); return ['ok' => false, 'msg' => 'This account is already used by another player.', 'field' => 'acc_number']; } }
                catch (PDOException $e) { if ($e->getCode() !== '42S02') throw $e; }
            }
            $c = $db->prepare("SELECT COUNT(*) FROM waiz_wc_withdrawals WHERE user_id = ? AND day = ? AND status <> 'returned'");
            $c->execute([$uid, $day]);
            if ((int) $c->fetchColumn() >= $s['per_day']) {
                $db->rollBack();
                return ['ok' => false, 'msg' => $s['per_day'] === 1 ? 'You already withdrew today. You can withdraw again tomorrow.' : 'You reached today\'s withdrawals. Try again tomorrow.'];
            }
            $balance = round((float) $user['waiz_cash'], 2);
            if ($balance + 0.00001 < $need) {
                $db->rollBack();
                return ['ok' => false, 'msg' => 'You need ' . waizCashFormat($need) . ' Waiz Cash for this amount.'];
            }
            // Economy v4 (owner, 2026-12-08): the weekly allowance, checked under the lock with what this request sends.
            require_once __DIR__ . '/weekly-allowance.php';
            $gross0 = lwcMoney((float) $php, $cur);
            $net0 = max(0.0, round($gross0['amount'] - round($gross0['amount'] * $s['fee_percent'] / 100, 2), 2));
            $allow = waizAllowanceFor($db, 'learnify', $uid, waizAllowanceNormalize(getRewardSetting('weekly_allowance')),
                waizAllowancePhp($net0, $gross0['currency']), $cur, (int) $s['inv_min_ads']);
            if (!$allow['ok']) { $db->rollBack(); return ['ok' => false, 'weekly' => true, 'msg' => $allow['message']]; }
            // Money guard: a balance its own ledger does not explain is held for support (never withdrawn).
            $excess = round($balance - lwcLedgerSum($db, $uid), 2);
            if ($excess > 0.01) {
                $db->rollBack();
                $guard = ['balance' => $balance, 'excess' => $excess];
                lwcGuardEvent($uid, 'wc2_withdraw_held', $guard);
                return ['ok' => false, 'review' => true, 'msg' => 'Your Waiz Cash needs a quick check by support before it can be withdrawn. Please contact support.'];
            }
            $debit = $db->prepare('UPDATE users SET waiz_cash = waiz_cash - ? WHERE id = ? AND waiz_cash >= ?');
            $debit->execute([$need, $uid, $need]);
            if ($debit->rowCount() !== 1) { $db->rollBack(); return ['ok' => false, 'msg' => 'Your balance changed. Please try again.']; }
            $gross = lwcMoney((float) $php, $cur);
            $fee = round($gross['amount'] * $s['fee_percent'] / 100, 2);
            $net = max(0.0, round($gross['amount'] - $fee, 2));
            $txId = insertRowWithLegacyIdReturningId($db, 'redeem_transactions', [
                'user_id' => $uid, 'method' => $method, 'acc_name' => $name, 'acc_number' => $acc,
                'points' => 0, 'pesos' => $net, 'currency' => $gross['currency'], 'status' => 'pending',
                'rules_version' => 'wc2', 'created_at' => date('Y-m-d H:i:s'),
            ]);
            if ($txId <= 0) throw new RuntimeException('redeem row not created');
            insertWaizCashTransaction($db, $uid, $need, 'debit', 'Withdrawal ' . $gross['label'] . ' (' . $method . ')', $txId);
            $db->prepare("INSERT INTO waiz_wc_withdrawals (user_id, redeem_tx_id, wc, php, amount, currency, method, day, status, created_at)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())")
               ->execute([$uid, $txId, $need, $php, $net, $gross['currency'], $method, $day]);
            if (!empty($in['save_wallet']) && !$useSaved) {
                $db->prepare('UPDATE users SET wallet_method = ?, wallet_name = ?, wallet_number = ? WHERE id = ?')->execute([$method, $name, $acc, $uid]);
                try {
                    $db->prepare('INSERT INTO user_wallets (user_id, method, acc_name, acc_number) VALUES (?, ?, ?, ?)
                                  ON DUPLICATE KEY UPDATE acc_name = VALUES(acc_name), acc_number = VALUES(acc_number), updated_at = NOW()')
                       ->execute([$uid, $method, $name, $acc]);
                } catch (Throwable $e) { /* the users row is the wallet the app reads */ }
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('lwcWithdraw: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Could not send the withdrawal right now. Nothing was taken — please try again.'];
        }
        try { addNotification($uid, 'redeem', 'Withdrawal requested', 'Your Waiz Cash withdrawal of ' . $gross['label'] . ' via ' . $method . ' is in review.'); } catch (Throwable $e) {}
        return ['ok' => true, 'msg' => 'Withdrawal sent for ' . $gross['label'] . '. You will get it after review.', 'amount' => $gross['label'], 'net' => $net, 'tx' => $txId,
                'state' => lwcState($uid)];
    }

    function lwcGuardEvent(int $uid, string $event, array $details): void
    {
        try {
            $db = getDB();
            if ($db->inTransaction()) return;
            $db->exec("CREATE TABLE IF NOT EXISTS waiz_money_guard_events (
                id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, event VARCHAR(40) NOT NULL, details_json TEXT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY idx_mge_user (user_id, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $db->prepare('INSERT INTO waiz_money_guard_events (user_id, event, details_json) VALUES (?, ?, ?)')->execute([$uid, $event, json_encode($details)]);
        } catch (Throwable $e) { error_log('lwcGuardEvent: ' . $e->getMessage()); }
    }

    /**
     * A conversion from before v2 that still holds Waiz Cash ("Return it" on the page): the held amount goes back to the
     * balance in full, exactly once — the row leaves 'active' in the same locked transaction that credits it.
     * Convert all (include held) returns these as well.
     */
    function lwcReturnHeld(int $uid, bool $withState = true): array
    {
        if ($uid <= 0) return ['ok' => false, 'msg' => 'Please log in first.'];
        $db = getDB();
        $wc = 0.0;
        try {
            $db->beginTransaction();
            $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$uid]);
            $q = $db->prepare("SELECT id, wc_amount FROM waiz_conversion_journey WHERE user_id = ? AND status = 'active' ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $q->execute([$uid]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row) { $db->commit(); return ['ok' => false, 'msg' => 'Nothing is held for you.'] + ($withState ? ['state' => lwcState($uid)] : []); }
            $wc = round((float) $row['wc_amount'], 2);
            $m = $db->prepare("UPDATE waiz_conversion_journey SET status = 'cancelled', closed_via = 'returned', returned_wc = ?, updated_at = NOW() WHERE id = ? AND status = 'active'");
            $m->execute([$wc, (int) $row['id']]);
            if ($m->rowCount() !== 1) { $db->rollBack(); return ['ok' => false, 'msg' => 'This was already returned.']; }
            if ($wc > 0) {
                $db->prepare('UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?')->execute([$wc, $uid]);
                insertWaizCashTransaction($db, $uid, $wc, 'credit', 'Old conversion returned', (int) $row['id']);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('lwcReturnHeld: ' . $e->getMessage());
            return ['ok' => false, 'msg' => 'Could not return it right now. Please try again.'];
        }
        return ['ok' => true, 'returned' => $wc, 'msg' => number_format($wc, 2) . ' Waiz Cash is back in your balance.'] + ($withState ? ['state' => lwcState($uid)] : []);
    }

    /**
     * Redeem center hooks (root functions.php updateRedeemStatus). A declined Waiz Cash withdrawal returns its Waiz Cash
     * exactly once (the status guard on waiz_wc_withdrawals); a sent one is marked paid. Return whether the row was one.
     */
    function lwcOnRedeemSettled(PDO $db, array $tx, string $status, string $comment = ''): bool
    {
        $txId = (int) ($tx['id'] ?? 0);
        if ($txId <= 0 || (int) ($tx['points'] ?? 0) > 0) return false;
        try {
            $q = $db->prepare('SELECT id, user_id, wc, status FROM waiz_wc_withdrawals WHERE redeem_tx_id = ?');
            $q->execute([$txId]);
            $w = $q->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { return false; }
        if (!$w) return false;
        if ($status === 'success') {
            $db->prepare("UPDATE waiz_wc_withdrawals SET status = 'paid', settled_at = NOW() WHERE id = ? AND status = 'pending'")->execute([(int) $w['id']]);
            return true;
        }
        if ($status === 'declined') {
            $own = !$db->inTransaction();
            try {
                if ($own) $db->beginTransaction();
                $m = $db->prepare("UPDATE waiz_wc_withdrawals SET status = 'returned', settled_at = NOW() WHERE id = ? AND status = 'pending'");
                $m->execute([(int) $w['id']]);
                if ($m->rowCount() === 1) {
                    $db->prepare('UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?')->execute([(float) $w['wc'], (int) $w['user_id']]);
                    insertWaizCashTransaction($db, (int) $w['user_id'], (float) $w['wc'], 'credit', 'Withdrawal returned' . ($comment !== '' ? ': ' . mb_substr($comment, 0, 120) : ''), $txId);
                }
                if ($own) $db->commit();
            } catch (Throwable $e) {
                if ($own && $db->inTransaction()) $db->rollBack();
                error_log('lwcOnRedeemSettled: ' . $e->getMessage());
                throw $e;
            }
            return true;
        }
        return false;
    }

    /** Whether a redeem row is a Waiz Cash withdrawal (the Redeem center labels it). */
    function lwcRedeemWc(PDO $db, int $txId): ?float
    {
        try {
            $q = $db->prepare('SELECT wc FROM waiz_wc_withdrawals WHERE redeem_tx_id = ?');
            $q->execute([$txId]);
            $v = $q->fetchColumn();
            return $v === false ? null : (float) $v;
        } catch (Throwable $e) { return null; }
    }

    /* ================================================================== */
    /*  CONVERT ALL (dashboard)                                            */
    /* ================================================================== */

    /**
     * Dashboard step 1 before Convert all (owner, 2026-11-20): "Cancel all progress & refund". What it would touch now:
     * old conversions still holding Waiz Cash (returned in full), Daily 5/5 sets in progress (closed — a set holds no
     * Waiz Cash until it pays) and, only when the admin ticks it, withdrawals still waiting for review (declined in the
     * Redeem center, so their Waiz Cash returns exactly once through lwcOnRedeemSettled).
     */
    function lwcRefundPreview(bool $withdrawals): array
    {
        $db = getDB();
        lwcSchema($db);
        $one = static function (string $sql) use ($db): array { try { return $db->query($sql)->fetch(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) { return []; } };
        $held = $one("SELECT COUNT(*) n, COUNT(DISTINCT user_id) users, COALESCE(SUM(wc_amount), 0) wc FROM waiz_conversion_journey WHERE status = 'active'");
        $sets = $one("SELECT COUNT(*) n, COUNT(DISTINCT user_id) users FROM waiz_wc_sets WHERE status = 'open'");
        $wd = $one("SELECT COUNT(*) n, COALESCE(SUM(w.wc), 0) wc FROM waiz_wc_withdrawals w JOIN redeem_transactions t ON t.id = w.redeem_tx_id
                    WHERE w.status = 'pending' AND LOWER(t.status) = 'pending'");
        return [
            'held' => ['n' => (int) ($held['n'] ?? 0), 'users' => (int) ($held['users'] ?? 0), 'wc' => round((float) ($held['wc'] ?? 0), 2)],
            'sets' => ['n' => (int) ($sets['n'] ?? 0), 'users' => (int) ($sets['users'] ?? 0)],
            'withdrawals' => ['n' => (int) ($wd['n'] ?? 0), 'wc' => round((float) ($wd['wc'] ?? 0), 2), 'included' => $withdrawals],
        ];
    }

    /** One pass of "Cancel all progress & refund" (up to $limit players); the dashboard repeats it until done. */
    function lwcRefundStep(bool $withdrawals, string $actor, int $limit = 150): array
    {
        $db = getDB();
        lwcSchema($db);
        $limit = max(1, min(500, $limit));
        $did = ['held_users' => 0, 'held_wc' => 0.0, 'sets' => 0, 'withdrawals' => 0, 'withdrawn_wc' => 0.0];
        // 1. Old conversions: each player's held Waiz Cash back in the balance, once (lwcReturnHeld's own lock and guard).
        try { $users = $db->query("SELECT DISTINCT user_id FROM waiz_conversion_journey WHERE status = 'active' LIMIT {$limit}")->fetchAll(PDO::FETCH_COLUMN) ?: []; }
        catch (Throwable $e) { $users = []; }
        foreach ($users as $uid) {
            $any = false;
            for ($i = 0; $i < 5; $i++) {
                $r = lwcReturnHeld((int) $uid, false);
                if (empty($r['ok'])) break;
                $any = true; $did['held_wc'] += (float) $r['returned'];
            }
            if ($any) $did['held_users']++;
        }
        // 2. Daily 5/5 sets in progress hold nothing: closed.
        try { $did['sets'] = (int) $db->exec("UPDATE waiz_wc_sets SET status = 'closed' WHERE status = 'open'"); } catch (Throwable $e) {}
        // 3. Only when asked: withdrawals waiting for review are declined; the Redeem center hook returns their Waiz Cash once.
        if ($withdrawals && function_exists('updateRedeemStatus')) {
            try {
                $rows = $db->query("SELECT w.redeem_tx_id, w.wc FROM waiz_wc_withdrawals w JOIN redeem_transactions t ON t.id = w.redeem_tx_id
                                    WHERE w.status = 'pending' AND LOWER(t.status) = 'pending' ORDER BY w.id LIMIT {$limit}")->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) { $rows = []; }
            foreach ($rows as $row) {
                $r = updateRedeemStatus((int) $row['redeem_tx_id'], 'declined', 'Cancelled by Waiz Earn before Waiz Cash became points — your Waiz Cash was returned to your balance.');
                if (!empty($r['success'])) { $did['withdrawals']++; $did['withdrawn_wc'] += (float) $row['wc']; }
            }
        }
        $left = lwcRefundPreview($withdrawals);
        $done = $left['held']['n'] === 0 && $left['sets']['n'] === 0 && (!$withdrawals || $left['withdrawals']['n'] === 0);
        $stuck = !$done && $did['held_users'] === 0 && $did['sets'] === 0 && $did['withdrawals'] === 0;
        if (($did['held_users'] || $did['sets'] || $did['withdrawals']) && function_exists('logDashboardActivity')) {
            try { logDashboardActivity('wc2_refund_all', 'wc_cash', 1, 'Cancel all progress & refund: ' . $did['held_users'] . ' old conversions returned (' . number_format($did['held_wc'], 2) . ' WC), '
                . $did['sets'] . ' daily sets closed, ' . $did['withdrawals'] . ' withdrawals declined (' . number_format($did['withdrawn_wc'], 2) . ' WC).', $did + ['actor' => $actor]); } catch (Throwable $e) {}
        }
        return ['ok' => true, 'done' => $done || $stuck, 'stuck' => $stuck, 'did' => $did, 'left' => $left];
    }

    /** What Convert all would move at a rate: players, Waiz Cash (balance and held), points created. */
    function lwcConvertPreview(float $rateCash, int $ratePoints, bool $includeHeld): array
    {
        $db = getDB();
        lwcSchema($db);
        $rateCash = max(0.0001, $rateCash);
        $ratePoints = max(0, $ratePoints);
        $bal = $db->query('SELECT COUNT(*) n, COALESCE(SUM(waiz_cash), 0) wc FROM users WHERE waiz_cash > 0')->fetch(PDO::FETCH_ASSOC);
        $held = ['n' => 0, 'wc' => 0];
        try { $held = $db->query("SELECT COUNT(DISTINCT user_id) n, COALESCE(SUM(wc_amount), 0) wc FROM waiz_conversion_journey WHERE status = 'active'")->fetch(PDO::FETCH_ASSOC) ?: $held; }
        catch (Throwable $e) {}
        $cash = (float) $bal['wc'] + ($includeHeld ? (float) $held['wc'] : 0.0);
        $users = (int) $bal['n'];
        if ($includeHeld) {
            try { $users = (int) $db->query("SELECT COUNT(*) FROM users u WHERE u.waiz_cash > 0 OR EXISTS (SELECT 1 FROM waiz_conversion_journey j WHERE j.user_id = u.id AND j.status = 'active')")->fetchColumn(); }
            catch (Throwable $e) {}
        }
        $points = (int) floor($cash / $rateCash * $ratePoints);
        $running = $db->query("SELECT * FROM waiz_cash_convert_batches WHERE status = 'running' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
        return [
            'users' => $users, 'balance_wc' => round((float) $bal['wc'], 2), 'held_wc' => round((float) $held['wc'], 2), 'held_users' => (int) $held['n'],
            'cash_wc' => round($cash, 2), 'points' => $points, 'points_php' => round($points / 1000, 2),
            'cash_php_new' => round(waizCashPhpForUnits($cash), 2), 'running' => $running,
            'open' => lwcSettings(true)['withdraw_open'],
        ];
    }

    /** Start (or resume) a Convert all batch. One batch runs at a time. */
    function lwcConvertStart(float $rateCash, int $ratePoints, bool $includeHeld, bool $startNew, string $actor): array
    {
        if ($rateCash <= 0 || $ratePoints <= 0) return ['ok' => false, 'msg' => 'Enter how many points each Waiz Cash amount becomes.'];
        if ($rateCash > 1000000 || $ratePoints > 100000000) return ['ok' => false, 'msg' => 'That rate is too large.'];
        $db = getDB();
        lwcSchema($db);
        $running = $db->query("SELECT id FROM waiz_cash_convert_batches WHERE status = 'running' ORDER BY id DESC LIMIT 1")->fetchColumn();
        if ($running) return ['ok' => true, 'batch' => lwcBatch((int) $running), 'resumed' => true];
        $db->prepare("INSERT INTO waiz_cash_convert_batches (rate_cash, rate_points, include_held, start_new, status, actor, started_at)
                      VALUES (?, ?, ?, ?, 'running', ?, NOW())")
           ->execute([round($rateCash, 4), $ratePoints, $includeHeld ? 1 : 0, $startNew ? 1 : 0, mb_substr($actor, 0, 80)]);
        $id = (int) $db->lastInsertId();
        if (function_exists('logDashboardActivity')) {
            try { logDashboardActivity('wc_convert_all_started', 'waiz_cash_convert_batches', (int) $id, 'Convert all Waiz Cash started: ' . $rateCash . ' WC = ' . $ratePoints . ' points.'); } catch (Throwable $e) {}
        }
        return ['ok' => true, 'batch' => lwcBatch($id)];
    }

    function lwcBatch(int $id): ?array
    {
        $q = getDB()->prepare('SELECT * FROM waiz_cash_convert_batches WHERE id = ?');
        $q->execute([$id]);
        $b = $q->fetch(PDO::FETCH_ASSOC);
        return $b ?: null;
    }

    function lwcBatches(int $limit = 6): array
    {
        $db = getDB();
        lwcSchema($db);
        return $db->query('SELECT * FROM waiz_cash_convert_batches ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Convert the next players of a running batch (by user id). Each player in their own transaction under the row lock;
     * the (batch, user) key makes a repeated step a no-op. Ends the batch (and starts v2 when asked) after the last one.
     */
    function lwcConvertStep(int $batchId, int $limit = 120): array
    {
        $db = getDB();
        lwcSchema($db);
        $lock = $db->prepare('SELECT GET_LOCK(?, 2)');
        $lock->execute(['lwc_convert_all']);
        if (!(int) $lock->fetchColumn()) return ['ok' => true, 'busy' => true, 'batch' => lwcBatch($batchId)];
        try {
            $b = lwcBatch($batchId);
            if (!$b) return ['ok' => false, 'msg' => 'That conversion was not found.'];
            if ($b['status'] !== 'running') return ['ok' => true, 'batch' => $b, 'done' => true];
            $held = (int) $b['include_held'] === 1;
            $sql = $held
                ? "SELECT u.id FROM users u WHERE u.id > ? AND (u.waiz_cash > 0 OR EXISTS (SELECT 1 FROM waiz_conversion_journey j WHERE j.user_id = u.id AND j.status = 'active')) ORDER BY u.id LIMIT " . max(1, min(500, $limit))
                : "SELECT id FROM users WHERE id > ? AND waiz_cash > 0 ORDER BY id LIMIT " . max(1, min(500, $limit));
            $q = $db->prepare($sql);
            $q->execute([(int) $b['last_user_id']]);
            $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $sum = ['users' => 0, 'cash' => 0.0, 'held_users' => 0, 'held' => 0.0, 'points' => 0, 'skipped' => 0.0];
            $last = (int) $b['last_user_id'];
            foreach ($ids as $uid) {
                $r = lwcConvertUser($db, $b, $uid);
                $last = $uid;
                if (!$r) continue;
                $sum['users']++; $sum['cash'] += $r['cash']; $sum['points'] += $r['points']; $sum['skipped'] += $r['skipped'];
                if ($r['held'] > 0) { $sum['held_users']++; $sum['held'] += $r['held']; }
            }
            $db->prepare('UPDATE waiz_cash_convert_batches SET users = users + ?, cash_total = cash_total + ?, held_users = held_users + ?, held_total = held_total + ?,
                                 points_total = points_total + ?, skipped_total = skipped_total + ?, last_user_id = GREATEST(last_user_id, ?) WHERE id = ?')
               ->execute([$sum['users'], round($sum['cash'], 2), $sum['held_users'], round($sum['held'], 2), $sum['points'], round($sum['skipped'], 2), $last, $batchId]);
            $done = count($ids) < max(1, min(500, $limit));
            if ($done) {
                $db->prepare("UPDATE waiz_cash_convert_batches SET status = 'done', finished_at = NOW() WHERE id = ? AND status = 'running'")->execute([$batchId]);
                lwcSaveSettings(['converted_at' => lwcNow()] + ((int) $b['start_new'] === 1 ? ['withdraw_open' => 1] : []));
                if (function_exists('logDashboardActivity')) {
                    $f = lwcBatch($batchId);
                    try { logDashboardActivity('wc_convert_all_done', 'waiz_cash_convert_batches', (int) $batchId, 'Converted ' . number_format((float) $f['cash_total'], 2) . ' Waiz Cash of ' . (int) $f['users'] . ' players to ' . number_format((int) $f['points_total']) . ' points.'); } catch (Throwable $e) {}
                }
            }
            return ['ok' => true, 'batch' => lwcBatch($batchId), 'done' => $done, 'step' => $sum];
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute(['lwc_convert_all']);
        }
    }

    /** One player: return held conversions (when asked), then move the ledger-backed balance into points. */
    function lwcConvertUser(PDO $db, array $b, int $uid): ?array
    {
        $batchId = (int) $b['id'];
        try {
            waizLearnifyPointsHoldEnsure($db);
            $db->beginTransaction();
            $q = $db->prepare('SELECT waiz_cash, points FROM users WHERE id = ? FOR UPDATE');
            $q->execute([$uid]);
            $user = $q->fetch(PDO::FETCH_ASSOC);
            if (!$user) { $db->rollBack(); return null; }
            waizLearnifyPointsHoldMigrateLocked($db, $uid, (int) $user['points']);
            $seen = $db->prepare('SELECT 1 FROM waiz_cash_convert_items WHERE batch_id = ? AND user_id = ?');
            $seen->execute([$batchId, $uid]);
            if ($seen->fetchColumn()) { $db->rollBack(); return null; }
            $held = 0.0;
            if ((int) $b['include_held'] === 1) {
                $j = $db->prepare("SELECT id, wc_amount FROM waiz_conversion_journey WHERE user_id = ? AND status = 'active' FOR UPDATE");
                $j->execute([$uid]);
                foreach ($j->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $wc = round((float) $row['wc_amount'], 2);
                    $m = $db->prepare("UPDATE waiz_conversion_journey SET status = 'refunded', closed_via = 'convert_all', returned_wc = ?, updated_at = NOW() WHERE id = ? AND status = 'active'");
                    $m->execute([$wc, (int) $row['id']]);
                    if ($m->rowCount() !== 1 || $wc <= 0) continue;
                    $db->prepare('UPDATE users SET waiz_cash = waiz_cash + ? WHERE id = ?')->execute([$wc, $uid]);
                    insertWaizCashTransaction($db, $uid, $wc, 'credit', 'Conversion returned (Convert all #' . $batchId . ')', (int) $row['id']);
                    $held += $wc;
                }
            }
            $balance = round((float) $user['waiz_cash'] + $held, 2);
            // Only what the ledger explains is converted; an unexplained excess stays for support (money guard).
            $ledger = lwcLedgerSum($db, $uid);
            $convert = round(max(0.0, min($balance, $ledger)), 2);
            $skipped = round($balance - $convert, 2);
            $points = (int) floor(round($convert / (float) $b['rate_cash'] * (int) $b['rate_points'], 6));
            if ($convert > 0) {
                $d = $db->prepare('UPDATE users SET waiz_cash = waiz_cash - ?, wc_convert_notice = wc_convert_notice + ? WHERE id = ? AND waiz_cash >= ?');
                $d->execute([$convert, $points, $uid, $convert]);
                if ($d->rowCount() !== 1) throw new RuntimeException('balance moved');
                insertWaizCashTransaction($db, $uid, $convert, 'debit', 'Converted to ' . number_format($points) . ' points (Convert all #' . $batchId . ')', $batchId);
                if ($points > 0) insertPointsHistory($db, ['user_id' => $uid, 'source' => 'Waiz Cash converted to points', 'points' => $points, 'status' => 'success',
                    'reason_detail' => number_format($convert, 2) . ' Waiz Cash at ' . rtrim(rtrim(number_format((float) $b['rate_cash'], 4), '0'), '.') . ' WC = ' . number_format((int) $b['rate_points']) . ' points.',
                    'created_at' => date('Y-m-d H:i:s')]);
                waizLearnifyPointsHoldAddConversionLocked($db, $uid, $points, 'convert-all-' . $batchId . '-' . $uid);
            }
            $db->prepare('INSERT INTO waiz_cash_convert_items (batch_id, user_id, cash, held, skipped, points, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())')
               ->execute([$batchId, $uid, $convert, $held, $skipped, $points]);
            $db->commit();
            return ['cash' => $convert, 'held' => $held, 'skipped' => $skipped, 'points' => $points];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('lwcConvertUser ' . $uid . ': ' . $e->getMessage());
            return null;
        }
    }

    /** Dashboard summary: the switch, today's money flows and what players hold. */
    function lwcAdminSummary(): array
    {
        $db = getDB();
        lwcSchema($db);
        $s = lwcSettings(true);
        $day = lwcManilaDay();
        $one = static function (string $sql, array $p = []) use ($db) { try { $q = $db->prepare($sql); $q->execute($p); return $q->fetch(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) { return []; } };
        $hold = $one('SELECT COUNT(*) n, COALESCE(SUM(waiz_cash), 0) wc FROM users WHERE waiz_cash > 0');
        $today = $one('SELECT COALESCE(SUM(earned), 0) earned, COALESCE(SUM(ads), 0) ads, COALESCE(SUM(ad_wc), 0) ad_wc FROM waiz_wc_daily WHERE day = ?', [$day]);
        $wd = $one("SELECT COUNT(*) n, COALESCE(SUM(wc), 0) wc, COALESCE(SUM(php), 0) php, COALESCE(SUM(status = 'pending'), 0) pending FROM waiz_wc_withdrawals WHERE day = ?", [$day]);
        $pend = $one("SELECT COUNT(*) n, COALESCE(SUM(php), 0) php FROM waiz_wc_withdrawals WHERE status = 'pending'");
        $wv = lwcWatchValue();
        return [
            'settings' => $s, 'holders' => (int) ($hold['n'] ?? 0), 'held_wc' => round((float) ($hold['wc'] ?? 0), 2),
            'held_php' => round(waizCashPhpForUnits((float) ($hold['wc'] ?? 0)), 2),
            'today' => ['earned' => round((float) ($today['earned'] ?? 0), 2), 'ads' => (int) ($today['ads'] ?? 0), 'ad_wc' => round((float) ($today['ad_wc'] ?? 0), 2),
                        'withdrawals' => (int) ($wd['n'] ?? 0), 'withdrawn_php' => round((float) ($wd['php'] ?? 0), 2)],
            'pending' => ['n' => (int) ($pend['n'] ?? 0), 'php' => round((float) ($pend['php'] ?? 0), 2)],
            'busy' => waizCashBusyRate($wv), 'per_ad' => waizCashAdUnits($s),
            'econ' => ['ad_wc' => waizCashAdUnits($s), 'task_wc' => waizCashTaskUnits($s),
                         'set_funded' => round($s['daily_ads'] * waizCashAdUnits($s) + $s['daily_tasks'] * waizCashTaskUnits($s), 2), 'set_pays' => $s['daily_wc']],
            'batches' => lwcBatches(),
            'preview_default' => lwcConvertPreview(1000, 10000, true),
        ];
    }
}

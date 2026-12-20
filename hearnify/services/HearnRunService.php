<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/shared/cash-v2.php';

/**
 * HEARN CASH v2 — "automatically running" Hearn Cash (owner, 2026-11-19 / 2026-11-20).
 *
 *   1,000 Hearn Cash = US$1 = ₱60. The balance stays stored in PESOS (hf_users.cash_balance — every payout path speaks
 *   pesos); the app shows it as Hearn Cash: 1 Hearn Cash = ₱0.06. Withdraw a picked amount from ₱30 / $0.50 at once — no progress.
 *
 * Hearn Cash RUNS: while a run plays, Hearn Cash counts up at a per-minute rate.
 *   - Session: 3 rewarded ads + 3 bonus task ads (1 minute apart) start a 10-minute run; 5 a day.
 *   - Minute grants claimed on the player's record: a Pulse round "+1 min", gifts, other rewards; the daily invite ladder
 *     (5 / 10 / 20 qualified friends → +10 min each, the 20th rung at ×2).
 *   - Fixed: all weekly tasks = 500 Hearn Cash + a ×2 boost for 3 days; 5 streak = 100 Hearn Cash.
 *   - Boost ×5 for a week, paid with GCash (the admin uploads the QR and checks the reference), or earned with ads + bonus
 *     tasks when the admin switches it; off = no boost anywhere on the page.
 *
 * Money in = money out (shared/cash-v2.php): a run is funded by its own ads at the dashboard's revenue assumptions
 * ($0.30 per 1,000 videos, $0.005 per bonus task, 30 % to players); its per-minute rate is that ÷ the run length,
 * × a random 60–100 %, × the busy-day rate of all apps and × the player's own daily slowdown (after 10 ads of their day,
 * every run pays less and less — computed in the background, never shown). A boost only multiplies session runs and can
 * never pay more extra than its cap (a paid boost: 90 % of its price), so no boost can cost more than it brings.
 *
 * Times are Manila time computed in PHP — never the database clock — so a server time zone cannot move a run.
 */
final class HearnRunService
{
    private const UNITS = ['minutes' => 1, 'hours' => 60, 'days' => 1440, 'weeks' => 10080];
    private static ?array $memo = null;

    /* ================================================================== */
    /*  SETTINGS                                                           */
    /* ================================================================== */

    public static function defaults(): array
    {
        return [
            'withdraw_open' => 0, 'converted_at' => '', 'options_php' => WAIZ_CASH_OPTIONS_PHP, 'per_day' => 1,
            'run_minutes' => 10, 'runs_per_day' => 5, 'run_ads' => 3, 'run_tasks' => 3, 'step_gap' => 60, 'cooldown' => 0,
            'lo' => 60, 'hi' => 100, 'busy' => 1,
            'pulse_minutes' => 1, 'gift_minutes' => 2, 'other_minutes' => 5,
            // Economy v3 (owner, 2026-11-30: 3,000 ads ≈ $1): weekly tasks 50 Hearn Cash (was 500), its boost at most 15 (150),
            // 5 streak = 10 Hearn Cash (100), invite ladder 5 minutes a rung (10). shared/reward-defaults-v3.php lowers saved copies once.
            'weekly_hc' => 50, 'weekly_boost_mult' => 2, 'weekly_boost_days' => 3, 'weekly_boost_cap' => 15,
            'streak_cost' => 5, 'streak_hc' => 10,
            'inv_on' => 1, 'inv_min_ads' => 5, 'inv_rungs' => [[5, 5, 1], [10, 5, 1], [20, 5, 2]],
            'boost_on' => 1, 'boost_mode' => 'pay', 'boost_mult' => 5, 'boost_days' => 7, 'boost_price_php' => 60, 'boost_cap_pct' => 90,
            'gcash_name' => '', 'gcash_number' => '', 'gcash_qr' => '',
            'boost_task_ads' => 12, 'boost_task_tasks' => 3, 'boost_task_value' => 15, 'boost_task_unit' => 'minutes', 'boost_task_per_day' => 1,
        ] + waizCashEconDefaults();
    }

    public static function normalize(array $c): array
    {
        $d = self::defaults();
        $n = static fn(string $k, float $lo, float $hi): float => is_numeric($c[$k] ?? null) ? max($lo, min($hi, (float) $c[$k])) : (float) $d[$k];
        $str = static fn(string $k, int $max): string => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u', '', (string) ($c[$k] ?? $d[$k])) ?? ''), 0, $max);
        $rungs = [];
        foreach (is_array($c['inv_rungs'] ?? null) ? $c['inv_rungs'] : $d['inv_rungs'] as $r) {
            if (!is_array($r) || count($r) < 2) continue;
            $cnt = max(1, min(1000, (int) $r[0]));
            $rungs[$cnt] = [$cnt, max(1, min(120, (int) $r[1])), round(max(1.0, min(10.0, (float) ($r[2] ?? 1))), 2)];
        }
        ksort($rungs);
        $o = [
            'withdraw_open' => (int) $n('withdraw_open', 0, 1), 'converted_at' => is_string($c['converted_at'] ?? null) ? substr((string) $c['converted_at'], 0, 19) : '',
            'options_php' => waizCashOptionsNormalize($c['options_php'] ?? null, WAIZ_CASH_MIN_PHP, 1000), 'per_day' => (int) $n('per_day', 1, 10),
            'run_minutes' => (int) $n('run_minutes', 1, 120), 'runs_per_day' => (int) $n('runs_per_day', 1, 50),
            'run_ads' => (int) $n('run_ads', 0, 20), 'run_tasks' => (int) $n('run_tasks', 0, 20), 'step_gap' => (int) $n('step_gap', 0, 3600),
            'cooldown' => (int) $n('cooldown', 0, 240),
            'lo' => (int) $n('lo', 0, 100), 'hi' => (int) $n('hi', 0, 100), 'busy' => (int) $n('busy', 0, 1),
            'pulse_minutes' => (int) $n('pulse_minutes', 0, 60), 'gift_minutes' => (int) $n('gift_minutes', 0, 60), 'other_minutes' => (int) $n('other_minutes', 0, 120),
            'weekly_hc' => round($n('weekly_hc', 0, 100000), 2), 'weekly_boost_mult' => round($n('weekly_boost_mult', 1, 10), 2),
            'weekly_boost_days' => (int) $n('weekly_boost_days', 0, 30), 'weekly_boost_cap' => round($n('weekly_boost_cap', 0, 100000), 2),
            'streak_cost' => (int) $n('streak_cost', 1, 1000), 'streak_hc' => round($n('streak_hc', 0, 100000), 2),
            'inv_on' => (int) $n('inv_on', 0, 1), 'inv_min_ads' => (int) $n('inv_min_ads', 0, 200), 'inv_rungs' => array_slice(array_values($rungs), 0, 8),
            'boost_on' => (int) $n('boost_on', 0, 1),
            'boost_mode' => in_array(($c['boost_mode'] ?? ''), ['pay', 'task'], true) ? (string) $c['boost_mode'] : $d['boost_mode'],
            'boost_mult' => round($n('boost_mult', 1, 20), 2), 'boost_days' => (int) $n('boost_days', 1, 60),
            'boost_price_php' => round($n('boost_price_php', 1, 100000), 2), 'boost_cap_pct' => (int) $n('boost_cap_pct', 0, 100),
            'gcash_name' => $str('gcash_name', 80), 'gcash_number' => preg_replace('/[^0-9+ ]/', '', $str('gcash_number', 20)) ?? '',
            'gcash_qr' => preg_match('#^[a-z0-9/_.-]{1,190}$#i', (string) ($c['gcash_qr'] ?? '')) ? (string) $c['gcash_qr'] : '',
            'boost_task_ads' => (int) $n('boost_task_ads', 0, 100), 'boost_task_tasks' => (int) $n('boost_task_tasks', 0, 50),
            'boost_task_value' => (int) $n('boost_task_value', 1, 1000),
            'boost_task_unit' => isset(self::UNITS[$c['boost_task_unit'] ?? '']) ? (string) $c['boost_task_unit'] : $d['boost_task_unit'],
            'boost_task_per_day' => (int) $n('boost_task_per_day', 1, 20),
        ] + waizCashEconNormalize($c);
        if ($o['hi'] < $o['lo']) $o['hi'] = $o['lo'];
        if ($o['run_ads'] + $o['run_tasks'] < 1) $o['run_ads'] = 1;   // a run is always funded by something
        if (!$o['inv_rungs']) $o['inv_rungs'] = $d['inv_rungs'];
        return $o;
    }

    public static function settings(bool $fresh = false): array
    {
        if (self::$memo !== null && !$fresh) return self::$memo;
        $raw = [];
        if (function_exists('hfHasDatabase') && hfHasDatabase()) {
            try {
                // Its own one-row table: hf_reward_settings.setting_value is VARCHAR(255), too short for this config.
                $q = getHearnifyDB()->query('SELECT data FROM hf_hc_config WHERE id = 1');
                $j = json_decode((string) ($q->fetchColumn() ?: ''), true);
                if (is_array($j)) $raw = $j;
            } catch (Throwable $e) { /* no table yet: defaults */ }
        }
        return self::$memo = self::normalize($raw);
    }

    public static function save(array $in): array
    {
        $cur = self::settings(true);
        self::ensureSchema();
        $next = self::normalize(array_merge($cur, array_intersect_key($in, self::defaults())));
        getHearnifyDB()->prepare('INSERT INTO hf_hc_config (id, data, updated_at) VALUES (1, ?, NOW()) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = NOW()')
            ->execute([json_encode($next, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]);
        self::settings(true);
        return $next;
    }

    /** Hearn Cash v2 is the Hearn Cash (2026-11-20: the old progress / payout line was removed). */
    public static function on(): bool
    {
        return true;
    }

    public static function now(): string { return (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d H:i:s'); }
    public static function today(): string { return (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d'); }
    private static function plus(string $at, int $seconds): string
    {
        return (new DateTimeImmutable($at, new DateTimeZone('Asia/Manila')))->modify(($seconds >= 0 ? '+' : '') . $seconds . ' seconds')->format('Y-m-d H:i:s');
    }
    private static function secs(string $from, string $to): int
    {
        $tz = new DateTimeZone('Asia/Manila');
        return (new DateTimeImmutable($to, $tz))->getTimestamp() - (new DateTimeImmutable($from, $tz))->getTimestamp();
    }
    private static function ts(string $at): int { return (new DateTimeImmutable($at, new DateTimeZone('Asia/Manila')))->getTimestamp(); }

    /* ================================================================== */
    /*  SCHEMA                                                             */
    /* ================================================================== */

    public static function ensureSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done) return;
        $db = $db ?: getHearnifyDB();
        if ($db->inTransaction()) return;
        $done = true;
        $t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $db->exec("CREATE TABLE IF NOT EXISTS hf_hc_config (id TINYINT UNSIGNED PRIMARY KEY, data TEXT NOT NULL, updated_at DATETIME NOT NULL) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_hc_runs (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, kind VARCHAR(12) NOT NULL,
            ref VARCHAR(80) NOT NULL, day DATE NOT NULL, minutes SMALLINT UNSIGNED NOT NULL,
            rate DECIMAL(12,6) NOT NULL, mult DECIMAL(5,2) NOT NULL DEFAULT 1, boosted_min DECIMAL(8,2) NOT NULL DEFAULT 0,
            hc DECIMAL(14,4) NOT NULL, busy_pct TINYINT UNSIGNED NOT NULL DEFAULT 100,
            start_at DATETIME NOT NULL, end_at DATETIME NOT NULL, status VARCHAR(8) NOT NULL DEFAULT 'running',
            paid_php DECIMAL(14,4) NULL, created_at DATETIME NOT NULL, paid_at DATETIME NULL,
            UNIQUE KEY uq_hcrun_ref (ref), KEY idx_hcrun_user (user_id, status, end_at), KEY idx_hcrun_day (user_id, kind, day)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_hc_unlocks (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, kind VARCHAR(8) NOT NULL DEFAULT 'run',
            day DATE NOT NULL, ads_done TINYINT UNSIGNED NOT NULL DEFAULT 0, last_ad_at DATETIME NULL, started_at DATETIME NOT NULL,
            status VARCHAR(8) NOT NULL DEFAULT 'open', used_at DATETIME NULL, KEY idx_hcu_user (user_id, kind, status)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_hc_grants (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, source VARCHAR(12) NOT NULL,
            ref VARCHAR(80) NOT NULL, minutes SMALLINT UNSIGNED NOT NULL, mult DECIMAL(5,2) NOT NULL DEFAULT 1, status VARCHAR(8) NOT NULL DEFAULT 'ready',
            created_at DATETIME NOT NULL, claimed_at DATETIME NULL, run_id BIGINT UNSIGNED NULL,
            UNIQUE KEY uq_hcg_ref (ref), KEY idx_hcg_user (user_id, status)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_hc_boosts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, kind VARCHAR(8) NOT NULL,
            mult DECIMAL(5,2) NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, ref VARCHAR(80) NOT NULL,
            cap_hc DECIMAL(14,4) NOT NULL DEFAULT 0, extra_hc DECIMAL(14,4) NOT NULL DEFAULT 0,
            day DATE NOT NULL, created_at DATETIME NOT NULL, UNIQUE KEY uq_hcb_ref (ref), KEY idx_hcb_user (user_id, ends_at)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_hc_boost_orders (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, amount DECIMAL(10,2) NOT NULL,
            currency VARCHAR(3) NOT NULL, method VARCHAR(16) NOT NULL DEFAULT 'GCash', reference VARCHAR(40) NOT NULL,
            proof VARCHAR(190) NULL, status VARCHAR(10) NOT NULL DEFAULT 'pending', note VARCHAR(255) NULL,
            created_at DATETIME NOT NULL, decided_at DATETIME NULL, decided_by VARCHAR(80) NULL, boost_id BIGINT UNSIGNED NULL,
            UNIQUE KEY uq_hcbo_ref (method, reference), KEY idx_hcbo_status (status, id), KEY idx_hcbo_user (user_id)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_hc_invite_claims (
            user_id BIGINT UNSIGNED NOT NULL, period VARCHAR(10) NOT NULL, rung SMALLINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
            PRIMARY KEY (user_id, period, rung)) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_cash_convert_batches (
            id INT AUTO_INCREMENT PRIMARY KEY, rate_cash DECIMAL(14,4) NOT NULL, rate_points BIGINT NOT NULL,
            include_held TINYINT(1) NOT NULL DEFAULT 1, start_new TINYINT(1) NOT NULL DEFAULT 1, status VARCHAR(12) NOT NULL DEFAULT 'running',
            users INT NOT NULL DEFAULT 0, cash_total DECIMAL(16,4) NOT NULL DEFAULT 0, held_users INT NOT NULL DEFAULT 0,
            held_total DECIMAL(16,4) NOT NULL DEFAULT 0, points_total BIGINT NOT NULL DEFAULT 0, skipped_total DECIMAL(16,4) NOT NULL DEFAULT 0,
            last_user_id BIGINT UNSIGNED NOT NULL DEFAULT 0, actor VARCHAR(80) NOT NULL DEFAULT '', started_at DATETIME NOT NULL, finished_at DATETIME NULL) $t");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_cash_convert_items (
            batch_id INT NOT NULL, user_id BIGINT UNSIGNED NOT NULL, cash DECIMAL(14,4) NOT NULL, held DECIMAL(14,4) NOT NULL DEFAULT 0,
            skipped DECIMAL(14,4) NOT NULL DEFAULT 0, points BIGINT NOT NULL, created_at DATETIME NOT NULL,
            PRIMARY KEY (batch_id, user_id), KEY idx_hcci_user (user_id)) $t");
        // Columns added after the first version of these tables (2026-11-20).
        $have = static function (string $table, string $col) use ($db): bool {
            $q = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
            $q->execute([$table, $col]);
            return (int) $q->fetchColumn() > 0;
        };
        try {
            if (!$have('hf_hc_unlocks', 'last_ad_at')) $db->exec('ALTER TABLE hf_hc_unlocks ADD COLUMN last_ad_at DATETIME NULL AFTER ads_done');
            if (!$have('hf_hc_grants', 'mult')) $db->exec('ALTER TABLE hf_hc_grants ADD COLUMN mult DECIMAL(5,2) NOT NULL DEFAULT 1 AFTER minutes');
            if (!$have('hf_hc_boosts', 'cap_hc')) $db->exec('ALTER TABLE hf_hc_boosts ADD COLUMN cap_hc DECIMAL(14,4) NOT NULL DEFAULT 0 AFTER ref, ADD COLUMN extra_hc DECIMAL(14,4) NOT NULL DEFAULT 0 AFTER cap_hc');
        } catch (Throwable $e) { error_log('HearnRun columns: ' . $e->getMessage()); }
        self::applyMinimumsOnce($db);
        // Owner, 2026-11-20: the weekly task counts rise once, from Monday 2026-11-23 (shared/weekly-counts.php).
        require_once dirname(__DIR__, 2) . '/shared/weekly-counts.php';
        waizWeeklyCountsHearnify($db);
        // Hearn Cash to four decimals: a running minute is worth a fraction of a centavo. Widened once.
        try {
            $q = $db->query("SELECT TABLE_NAME, COLUMN_NAME, NUMERIC_SCALE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                               AND ((TABLE_NAME = 'hf_users' AND COLUMN_NAME = 'cash_balance') OR (TABLE_NAME = 'hf_cash_ledger' AND COLUMN_NAME IN ('amount','balance_after')))");
            $narrow = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) if ((int) $r['NUMERIC_SCALE'] < 4) $narrow[$r['TABLE_NAME']][] = $r['COLUMN_NAME'];
            if (!empty($narrow['hf_users'])) $db->exec('ALTER TABLE hf_users MODIFY cash_balance DECIMAL(16,4) UNSIGNED NOT NULL DEFAULT 0');
            if (!empty($narrow['hf_cash_ledger'])) {
                $parts = [];
                foreach ($narrow['hf_cash_ledger'] as $c) $parts[] = "MODIFY $c DECIMAL(16,4) UNSIGNED NOT NULL" . ($c === 'balance_after' ? ' DEFAULT 0' : '');
                $db->exec('ALTER TABLE hf_cash_ledger ' . implode(', ', $parts));
            }
        } catch (Throwable $e) { error_log('HearnRun widen: ' . $e->getMessage()); }
    }

    /**
     * Owner, 2026-11-19: every minimum withdrawal is $0.50 / ₱30 — Hearn Coin (points) cash-outs included. Applied ONCE to
     * the saved setting (₱30 at the current coin rate); a later dashboard edit is never overwritten.
     */
    private static function applyMinimumsOnce(PDO $db): void
    {
        try {
            $q = $db->prepare('SELECT setting_value FROM hf_reward_settings WHERE setting_key = ?');
            $q->execute(['min_050_v2']);
            if ($q->fetchColumn() !== false) return;
            $q->execute(['ph_points_per_php']);
            $perPhp = (float) ($q->fetchColumn() ?: 0);
            if ($perPhp <= 0) $perPhp = (float) (function_exists('hfSettings') ? (hfSettings()['ph_points_per_php'] ?? 1500) : 1500);
            $perPhp = max(1.0, $perPhp);
            // ₱30 in Hearn Coin, rounded to the coin first: 30 × 1666.6667 is 50,000.001 — that is 50,000, not 50,001.
            $min = (int) ceil(round(30 * $perPhp, 2));
            $q->execute(['min_050_v1']);
            $v1Done = $q->fetchColumn() !== false;
            $q->execute(['minimum_redeem_points']);
            $current = $q->fetchColumn();
            $put = $db->prepare('INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,?,?,NOW())
                                 ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_at=NOW()');
            // The first pass (min_050_v1) stored ceil(30 × rate) without that rounding. Only that exact value is corrected —
            // a minimum the admin chose afterwards is left alone.
            if (!$v1Done || (int) $current === (int) ceil(30 * $perPhp)) $put->execute(['minimum_redeem_points', (string) $min, 'int']);
            if (!$v1Done) $put->execute(['min_050_v1', date('Y-m-d H:i:s'), 'string']);
            $put->execute(['min_050_v2', date('Y-m-d H:i:s'), 'string']);
        } catch (Throwable $e) { error_log('HearnRun minimums: ' . $e->getMessage()); }
    }

    /* ================================================================== */
    /*  UNITS, RATE AND THE BACKGROUND SLOWDOWN                            */
    /* ================================================================== */

    public static function hcForPhp(float $php): float { return waizCashUnitsForPhp($php); }
    public static function phpForHc(float $hc): float { return waizCashPhpForUnits($hc); }

    public static function watchValue(): array
    {
        require_once dirname(__DIR__, 2) . '/shared/watch-value.php';
        if (class_exists('PulseService') && method_exists('PulseService', 'watchValue')) return PulseService::watchValue();
        return waizWatchValueNormalize(function_exists('hfSettings') ? (hfSettings()['watch_value'] ?? null) : null);
    }

    /** The busy-day rate of all apps right now (1 = full). */
    public static function busy(): array
    {
        if (!self::settings()['busy']) return ['rate' => 1.0, 'percent' => 100, 'ads_today' => null];
        return waizCashBusyRate(self::watchValue());
    }

    /** Verified rewarded ads this player watched in Hearnify today (the slowdown's input). */
    public static function adsToday(PDO $db, int $uid): int
    {
        try { return class_exists('AdGateService') ? AdGateService::usedToday($db, $uid) : 0; } catch (Throwable $e) { return 0; }
    }

    /** When the player joined (the daily curve gives a new player's first week more full-rate ads); '' when unknown. */
    public static function joined(PDO $db, int $uid): string
    {
        static $memo = [];
        if (array_key_exists($uid, $memo)) return $memo[$uid];
        try { $q = $db->prepare('SELECT created_at FROM hf_users WHERE id = ?'); $q->execute([$uid]); return $memo[$uid] = (string) ($q->fetchColumn() ?: ''); }
        catch (Throwable $e) { return $memo[$uid] = ''; }
    }

    /** The player's daily curve right now (1 = full): shared/cash-v2.php waizCashPlayerDecay. */
    public static function decay(PDO $db, int $uid): float
    {
        return waizCashPlayerDecay(self::adsToday($db, $uid), self::settings(), self::joined($db, $uid));
    }

    /** busy-day rate × the player's own slowdown — the background multiplier of every earned (not fixed) Hearn Cash. */
    public static function factor(PDO $db, int $uid): float
    {
        return round((float) self::busy()['rate'] * self::decay($db, $uid), 4);
    }

    /** Hearn Cash a session's own ads fund at full rate: 3 × 0.21 + 3 × 3.5 = 11.13 by default. */
    public static function sessionValue(?array $s = null): float
    {
        $s = $s ?: self::settings();
        return round($s['run_ads'] * waizCashAdUnits($s) + $s['run_tasks'] * waizCashTaskUnits($s), 6);
    }

    /** Hearn Cash per minute at full rate (before the random share, busy-day rate and slowdown). */
    public static function baseRate(?array $s = null): float
    {
        $s = $s ?: self::settings();
        return round(self::sessionValue($s) / max(1, $s['run_minutes']), 6);
    }

    /* ================================================================== */
    /*  RUNS                                                               */
    /* ================================================================== */

    /** Credit every finished run (each once, under the user's row lock). Returns Hearn Cash credited. */
    public static function settle(PDO $db, int $uid): float
    {
        if ($uid <= 0) return 0.0;
        $now = self::now();
        $q = $db->prepare("SELECT id FROM hf_hc_runs WHERE user_id = ? AND status = 'running' AND end_at <= ? ORDER BY end_at LIMIT 50");
        $q->execute([$uid, $now]);
        $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []);
        if (!$ids) return 0.0;
        $own = !$db->inTransaction();
        $total = 0.0;
        try {
            if ($own) $db->beginTransaction();
            $db->prepare('SELECT id FROM hf_users WHERE id = ? FOR UPDATE')->execute([$uid]);
            foreach ($ids as $id) {
                $r = $db->prepare("SELECT hc FROM hf_hc_runs WHERE id = ? AND status = 'running' FOR UPDATE");
                $r->execute([$id]);
                $hc = $r->fetchColumn();
                if ($hc === false) continue;
                $php = round(self::phpForHc((float) $hc), 4);
                $m = $db->prepare("UPDATE hf_hc_runs SET status = 'paid', paid_php = ?, paid_at = ? WHERE id = ? AND status = 'running'");
                $m->execute([$php, $now, $id]);
                if ($m->rowCount() !== 1) continue;
                if ($php > 0) self::creditPhp($db, $uid, $php, 'hc_run', 'hcrun-' . $id);
                $total += (float) $hc;
            }
            if ($own) $db->commit();
        } catch (Throwable $e) {
            if ($own && $db->inTransaction()) $db->rollBack();
            error_log('HearnRun settle: ' . $e->getMessage());
            return 0.0;
        }
        self::syncSession($db, $uid);
        return round($total, 4);
    }

    /** Hearn Cash (pesos) + its ledger row; the caller holds the transaction and the user row lock. */
    private static function creditPhp(PDO $db, int $uid, float $php, string $event, string $ref): void
    {
        $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$php, $uid]);
        $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
                      VALUES(?,'credit',?,(SELECT cash_balance FROM hf_users WHERE id=?),?,?,NOW())")
           ->execute([$uid, $php, $uid, $event, $ref]);
    }

    private static function syncSession(PDO $db, int $uid): void
    {
        if (!isset($_SESSION['hf_user']) || (int) ($_SESSION['hf_user']['id'] ?? 0) !== $uid) return;
        try { $_SESSION['hf_user']['cash_balance'] = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn(); } catch (Throwable $e) {}
    }

    /** The moment a new run can start: now, or when the last queued run ends. */
    private static function tail(PDO $db, int $uid): string
    {
        $now = self::now();
        $q = $db->prepare("SELECT MAX(end_at) FROM hf_hc_runs WHERE user_id = ? AND status = 'running'");
        $q->execute([$uid]);
        $end = (string) ($q->fetchColumn() ?: '');
        return ($end !== '' && $end > $now) ? $end : $now;
    }

    /**
     * Queue a run (inside the caller's transaction, user row locked). Its rate is fixed now: the base rate × a random
     * share × the busy-day rate × the player's slowdown. A session run inside a boost pays the boost's multiplier on the
     * boosted minutes, but never more extra than the boost has left of its cap. $mult is a fixed multiplier of a grant.
     */
    public static function createRun(PDO $db, int $uid, string $kind, int $minutes, string $ref, float $mult = 1.0): array
    {
        $s = self::settings();
        $minutes = max(1, min(600, $minutes));
        $factor = self::factor($db, $uid);
        $rate = round(self::baseRate($s) * waizCashRandomShare((float) $s['lo'], (float) $s['hi']) * $factor, 6);
        $start = self::tail($db, $uid);
        $end = self::plus($start, $minutes * 60);
        $base = round($rate * $minutes * max(1.0, $mult), 4);
        $extra = 0.0; $boosted = 0.0; $bm = max(1.0, $mult);
        if ($kind === 'session') {
            $w = $db->prepare('SELECT id, starts_at, ends_at, mult, cap_hc, extra_hc FROM hf_hc_boosts WHERE user_id = ? AND ends_at > ? AND starts_at < ? ORDER BY mult DESC, id LIMIT 1 FOR UPDATE');
            $w->execute([$uid, $start, $end]);
            if ($b = $w->fetch(PDO::FETCH_ASSOC)) {
                $a = max((string) $b['starts_at'], $start); $z = min((string) $b['ends_at'], $end);
                $boosted = min((float) $minutes, round(max(0, self::secs($a, $z)) / 60, 2));
                $want = $rate * $boosted * ((float) $b['mult'] - 1);
                $left = max(0.0, (float) $b['cap_hc'] - (float) $b['extra_hc']);
                $extra = round(min($want, $left), 4);
                if ($extra > 0) {
                    $db->prepare('UPDATE hf_hc_boosts SET extra_hc = extra_hc + ? WHERE id = ?')->execute([$extra, (int) $b['id']]);
                    $bm = (float) $b['mult'];
                } else { $boosted = 0.0; }
            }
        }
        $hc = round($base + $extra, 4);
        $db->prepare('INSERT INTO hf_hc_runs (user_id, kind, ref, day, minutes, rate, mult, boosted_min, hc, busy_pct, start_at, end_at, status, created_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'running\', ?)')
           ->execute([$uid, substr($kind, 0, 12), substr($ref, 0, 80), self::today(), $minutes, $rate, $bm, $boosted, $hc, (int) round(min(1.0, $factor) * 100), $start, $end, self::now()]);
        return ['id' => (int) $db->lastInsertId(), 'minutes' => $minutes, 'rate' => $rate, 'mult' => $bm, 'hc' => $hc, 'start_at' => $start, 'end_at' => $end];
    }

    /* ================================================================== */
    /*  MINUTE GRANTS ("+1 min" on the player's record)                    */
    /* ================================================================== */

    /** A claimable "+N min" (inside the caller's transaction is fine). Same ref twice = one grant. */
    public static function grant(PDO $db, int $uid, string $source, int $minutes, string $ref, float $mult = 1.0): bool
    {
        if ($uid <= 0 || $minutes <= 0) return false;
        try {
            $ins = $db->prepare("INSERT IGNORE INTO hf_hc_grants (user_id, source, ref, minutes, mult, status, created_at) VALUES (?, ?, ?, ?, ?, 'ready', ?)");
            $ins->execute([$uid, substr($source, 0, 12), substr($ref, 0, 80), min(600, $minutes), max(1.0, min(10.0, $mult)), self::now()]);
            return $ins->rowCount() === 1;
        } catch (Throwable $e) {
            error_log('HearnRun grant: ' . $e->getMessage());
            return false;
        }
    }

    /** Minutes a reward source gives (settings); 0 = that source pays nothing. */
    public static function minutesFor(string $source): int
    {
        $s = self::settings();
        return match ($source) { 'pulse' => $s['pulse_minutes'], 'gift' => $s['gift_minutes'], default => $s['other_minutes'] };
    }

    /**
     * Every Hearn Cash reward outside running — the spin wheel, Daily Mix and streak badges, bonus cards, Get Code and the
     * invite ladders — is paid as running minutes, never as pesos (owner, 2026-11-20: Hearn Cash is earned by running;
     * the system lives on ad income). What the minutes are worth then follows the ads that fund running: the busy-day rate
     * and the player's own daily slowdown. Exactly once per $ref; returns the minutes granted (0 = already granted / off).
     */
    public static function rewardMinutes(PDO $db, int $uid, string $ref, int $minutes = 0, string $source = 'other'): int
    {
        $minutes = $minutes > 0 ? $minutes : self::minutesFor($source);
        if ($uid <= 0 || $minutes <= 0) return 0;
        return self::grant($db, $uid, $source, $minutes, $ref) ? $minutes : 0;
    }

    /** Whether a reward reference was already granted as minutes (claimed-state checks of the reward screens). */
    public static function grantedRefs(PDO $db, int $uid, string $prefix): array
    {
        try {
            $q = $db->prepare('SELECT ref FROM hf_hc_grants WHERE user_id = ? AND ref LIKE ?');
            $q->execute([$uid, $prefix . '%']);
            return array_fill_keys($q->fetchAll(PDO::FETCH_COLUMN) ?: [], true);
        } catch (Throwable $e) { return []; }
    }

    public static function readyGrants(PDO $db, int $uid): array
    {
        $q = $db->prepare("SELECT source, COUNT(*) n, SUM(minutes) m FROM hf_hc_grants WHERE user_id = ? AND status = 'ready' GROUP BY source");
        $q->execute([$uid]);
        $out = ['minutes' => 0, 'count' => 0, 'sources' => []];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out['minutes'] += (int) $r['m']; $out['count'] += (int) $r['n'];
            $out['sources'][(string) $r['source']] = (int) $r['m'];
        }
        return $out;
    }

    /** Claim every ready grant: one run per grant, queued in order. */
    public static function claimGrants(array $user): array
    {
        $uid = (int) $user['id'];
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $made = []; $minutes = 0;
        $db->beginTransaction();
        try {
            $db->prepare('SELECT id FROM hf_users WHERE id = ? FOR UPDATE')->execute([$uid]);
            $q = $db->prepare("SELECT id, source, minutes, mult FROM hf_hc_grants WHERE user_id = ? AND status = 'ready' ORDER BY id LIMIT 30 FOR UPDATE");
            $q->execute([$uid]);
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $g) {
                $run = self::createRun($db, $uid, (string) $g['source'], (int) $g['minutes'], 'grant-' . (int) $g['id'], (float) $g['mult']);
                $db->prepare("UPDATE hf_hc_grants SET status = 'claimed', claimed_at = ?, run_id = ? WHERE id = ? AND status = 'ready'")
                   ->execute([self::now(), $run['id'], (int) $g['id']]);
                $made[] = $run; $minutes += (int) $g['minutes'];
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        if (!$made) throw new DomainException('HC_NOTHING_TO_CLAIM');
        return ['claimed_minutes' => $minutes, 'runs' => count($made), 'state' => self::state($user)];
    }

    /* ================================================================== */
    /*  FIXED REWARDS: weekly tasks, the streak converter                  */
    /* ================================================================== */

    /**
     * All weekly tasks done (ProgressionService::claimWeeklyProgress, inside its transaction): 500 Hearn Cash + a ×2 boost for 3
     * days on session runs. Returns what was given.
     */
    public static function weeklyReward(PDO $db, int $uid, string $ref): array
    {
        $s = self::settings();
        $hc = (float) $s['weekly_hc'];
        if ($hc > 0) self::creditPhp($db, $uid, round(self::phpForHc($hc), 4), 'weekly_progress', $ref);
        $boost = null;
        if ($s['weekly_boost_days'] > 0 && $s['weekly_boost_mult'] > 1) {
            $boost = self::addBoost($db, $uid, 'weekly', $s['weekly_boost_days'] * 1440, 'boost-' . $ref, (float) $s['weekly_boost_mult'], (float) $s['weekly_boost_cap']);
        }
        return ['hc' => $hc, 'boost_mult' => $s['weekly_boost_mult'], 'boost_days' => $s['weekly_boost_days'], 'boost' => $boost];
    }

    /** What the weekly prize looks like on the Weekly Task card. */
    public static function weeklyLabel(): string
    {
        $s = self::settings();
        return waizCashFormat((float) $s['weekly_hc'], 0) . ' Hearn Cash' . ($s['weekly_boost_days'] > 0 && $s['weekly_boost_mult'] > 1
            ? ' + ×' . waizCashFormat((float) $s['weekly_boost_mult'], 1) . ' boost for ' . $s['weekly_boost_days'] . ' day' . ($s['weekly_boost_days'] === 1 ? '' : 's') : '');
    }

    /* ================================================================== */
    /*  SESSIONS: 3 ads + 3 bonus task ads → a 10-minute run (5 a day)     */
    /* ================================================================== */

    /** Sessions used today, the waits and the open unlock (if any). */
    public static function sessionInfo(PDO $db, int $uid, string $kind = 'run'): array
    {
        $s = self::settings();
        $today = self::today();
        $now = self::now();
        $wait = 0;
        if ($kind === 'boost') {
            $c = $db->prepare("SELECT COUNT(*) FROM hf_hc_boosts WHERE user_id = ? AND kind = 'task' AND day = ?");
            $c->execute([$uid, $today]);
            $used = (int) $c->fetchColumn();
            $max = $s['boost_task_per_day'];
            $need = ['ads' => $s['boost_task_ads'], 'tasks' => $s['boost_task_tasks']];
        } else {
            $c = $db->prepare("SELECT COUNT(*) FROM hf_hc_runs WHERE user_id = ? AND kind = 'session' AND day = ?");
            $c->execute([$uid, $today]);
            $used = (int) $c->fetchColumn();
            if ($s['cooldown'] > 0) {
                $l = $db->prepare("SELECT MAX(end_at) FROM hf_hc_runs WHERE user_id = ? AND kind = 'session'");
                $l->execute([$uid]);
                $lastEnd = (string) ($l->fetchColumn() ?: '');
                $wait = $lastEnd !== '' ? max(0, self::secs($now, self::plus($lastEnd, $s['cooldown'] * 60))) : 0;
            }
            $max = $s['runs_per_day'];
            $need = ['ads' => $s['run_ads'], 'tasks' => $s['run_tasks']];
        }
        $u = $db->prepare("SELECT id, ads_done, last_ad_at, started_at FROM hf_hc_unlocks WHERE user_id = ? AND kind = ? AND status = 'open' ORDER BY id DESC LIMIT 1");
        $u->execute([$uid, $kind]);
        $open = $u->fetch(PDO::FETCH_ASSOC) ?: null;
        $tasks = 0; $adWait = 0; $taskWait = 0;
        if ($open) {
            $gap = $s['step_gap'];
            if (!empty($open['last_ad_at'])) $adWait = max(0, $gap - self::secs((string) $open['last_ad_at'], $now));
            if ($need['tasks'] > 0) {
                [$tasks, $last] = waizCashSpaced(waizCashTaskTimes($db, 'hearnify', $uid, (string) $open['started_at'], 'hc_' . $kind), $gap);
                if ($last !== null) $taskWait = max(0, $gap - (time() - $last));
            }
        }
        return [
            'used' => $used, 'max' => $max, 'left' => max(0, $max - $used), 'wait' => $wait, 'gap' => $s['step_gap'],
            'need_ads' => $need['ads'], 'need_tasks' => $need['tasks'],
            'open' => $open ? ['id' => (int) $open['id'], 'ads' => min($need['ads'], (int) $open['ads_done']), 'tasks' => min($need['tasks'], $tasks),
                               'ad_wait' => $adWait, 'task_wait' => $taskWait] : null,
        ];
    }

    /** Begin (or resume) the unlock: from now on the ads and bonus tasks count toward it. */
    public static function unlockOpen(array $user, string $kind = 'run'): array
    {
        $kind = $kind === 'boost' ? 'boost' : 'run';
        if ($kind === 'boost') self::requireTaskBoost();
        $uid = (int) $user['id'];
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $info = self::sessionInfo($db, $uid, $kind);
        if (!$info['open']) {
            if ($info['left'] <= 0) throw new DomainException($kind === 'boost' ? 'HC_BOOST_DAILY_DONE' : 'HC_DAILY_DONE');
            if ($info['wait'] > 0) throw new DomainException('HC_COOLDOWN');
            $db->prepare("INSERT INTO hf_hc_unlocks (user_id, kind, day, ads_done, started_at, status) VALUES (?, ?, ?, 0, ?, 'open')")
               ->execute([$uid, $kind, self::today(), self::now()]);
        }
        return self::state($user);
    }

    /**
     * Before an ad plays (the dispatcher calls this before AdGateService): the unlock must be open, still need ads and
     * be past the one-minute gap — so a watched ad is never refused afterwards.
     */
    public static function adReady(array $user, string $kind = 'run'): void
    {
        $kind = $kind === 'boost' ? 'boost' : 'run';
        $info = self::sessionInfo(getHearnifyDB(), (int) $user['id'], $kind);
        if (!$info['open']) throw new DomainException('HC_NO_UNLOCK');
        if ($info['open']['ads'] >= $info['need_ads']) throw new DomainException('HC_ADS_DONE');
        if ($info['open']['ad_wait'] > 0) throw new DomainException('HC_STEP_WAIT');
    }

    /** One rewarded ad counted toward the open unlock (called after AdGateService consumed the ad). */
    public static function unlockAd(array $user, string $kind = 'run'): array
    {
        $kind = $kind === 'boost' ? 'boost' : 'run';
        $uid = (int) $user['id'];
        $db = getHearnifyDB();
        $s = self::settings();
        $info = self::sessionInfo($db, $uid, $kind);
        if (!$info['open']) throw new DomainException('HC_NO_UNLOCK');
        if ($info['open']['ads'] >= $info['need_ads']) throw new DomainException('HC_ADS_DONE');
        $db->prepare("UPDATE hf_hc_unlocks SET ads_done = ads_done + 1, last_ad_at = ? WHERE id = ? AND status = 'open' AND ads_done < ?")
           ->execute([self::now(), $info['open']['id'], $info['need_ads']]);
        $info = self::sessionInfo($db, $uid, $kind);
        if ($info['open'] && $info['open']['ads'] >= $info['need_ads'] && $info['open']['tasks'] >= $info['need_tasks']) return self::unlockGo($user, $kind);
        return self::state($user);
    }

    /** All ads and tasks done: start the 10-minute run (or the task boost). */
    public static function unlockGo(array $user, string $kind = 'run'): array
    {
        $kind = $kind === 'boost' ? 'boost' : 'run';
        $uid = (int) $user['id'];
        $db = getHearnifyDB();
        $s = self::settings();
        $info = self::sessionInfo($db, $uid, $kind);
        if (!$info['open']) throw new DomainException('HC_NO_UNLOCK');
        if ($info['open']['ads'] < $info['need_ads']) throw new DomainException('HC_NEED_ADS');
        if ($info['open']['tasks'] < $info['need_tasks']) throw new DomainException('HC_NEED_TASKS');
        $started = null;
        $db->beginTransaction();
        try {
            $db->prepare('SELECT id FROM hf_users WHERE id = ? FOR UPDATE')->execute([$uid]);
            $m = $db->prepare("UPDATE hf_hc_unlocks SET status = 'used', used_at = ? WHERE id = ? AND status = 'open'");
            $m->execute([self::now(), $info['open']['id']]);
            if ($m->rowCount() !== 1) throw new DomainException('HC_NO_UNLOCK');
            if ($kind === 'boost') {
                self::requireTaskBoost();
                $minutes = $s['boost_task_value'] * self::UNITS[$s['boost_task_unit']];
                // A task boost can pay at most what its own ads and tasks bring.
                $cap = $s['boost_task_ads'] * waizCashAdUnits($s) + $s['boost_task_tasks'] * waizCashTaskUnits($s);
                $started = self::addBoost($db, $uid, 'task', $minutes, 'boost-task-' . $info['open']['id'], (float) $s['boost_mult'], $cap);
            } else {
                // Re-checked under the lock: a second tab cannot start a sixth run.
                $c = $db->prepare("SELECT COUNT(*) FROM hf_hc_runs WHERE user_id = ? AND kind = 'session' AND day = ?");
                $c->execute([$uid, self::today()]);
                if ((int) $c->fetchColumn() >= $s['runs_per_day']) throw new DomainException('HC_DAILY_DONE');
                $started = self::createRun($db, $uid, 'session', $s['run_minutes'], 'session-' . $info['open']['id']);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['started' => $kind, 'run' => $kind === 'run' ? $started : null, 'boost' => $kind === 'boost' ? $started : null, 'state' => self::state($user)];
    }

    /* ================================================================== */
    /*  INVITES: optional daily ladder (5 / 10 / 20 → +10 min each)        */
    /* ================================================================== */

    /**
     * Friends who joined with this player's link today and count: the invite guard judged them a real new person on
     * their own device, and they watched at least inv_min_ads rewarded ads in Hearnify (an account that only opened the
     * app never counts).
     */
    public static function invitesToday(PDO $db, int $uid): int
    {
        $s = self::settings();
        try {
            $from = self::today() . ' 00:00:00';
            $q = $db->prepare('SELECT * FROM hf_referrals WHERE inviter_user_id = ? AND created_at >= ? ORDER BY id LIMIT 300');
            $q->execute([$uid, $from]);
            $n = 0;
            $ads = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE user_id = ? AND status = 'consumed'");
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $ref) {
                if (class_exists('InviteGuardService') && InviteGuardService::check($db, $ref) !== '') continue;
                if ($s['inv_min_ads'] > 0) {
                    $ads->execute([(int) $ref['invited_user_id']]);
                    if ((int) $ads->fetchColumn() < $s['inv_min_ads']) continue;
                }
                $n++;
            }
            return $n;
        } catch (Throwable $e) { error_log('HearnRun invites: ' . $e->getMessage()); return 0; }
    }

    public static function inviteState(PDO $db, int $uid): array
    {
        $s = self::settings();
        $period = self::today();
        $have = $s['inv_on'] ? self::invitesToday($db, $uid) : 0;
        $q = $db->prepare('SELECT rung FROM hf_hc_invite_claims WHERE user_id = ? AND period = ?');
        $q->execute([$uid, $period]);
        $claimed = array_flip(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []));
        $rungs = [];
        foreach ($s['inv_rungs'] as [$cnt, $min, $mult]) {
            $rungs[] = ['count' => $cnt, 'minutes' => $min, 'mult' => $mult, 'claimed' => isset($claimed[$cnt]), 'ready' => $have >= $cnt && !isset($claimed[$cnt])];
        }
        $next = null;
        foreach ($rungs as $r) if (!$r['claimed'] && $have < $r['count']) { $next = $r; break; }
        return ['on' => (bool) $s['inv_on'], 'today' => $have, 'min_ads' => $s['inv_min_ads'], 'rungs' => $rungs, 'next' => $next,
                'ready' => count(array_filter($rungs, static fn($r) => $r['ready']))];
    }

    /** Claim every reached rung of today's invite ladder as running minutes. */
    public static function claimInvites(array $user): array
    {
        $uid = (int) $user['id'];
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $st = self::inviteState($db, $uid);
        if (!$st['on']) throw new DomainException('HC_INVITES_OFF');
        $given = 0;
        $db->beginTransaction();
        try {
            foreach ($st['rungs'] as $r) {
                if (!$r['ready']) continue;
                $ins = $db->prepare('INSERT IGNORE INTO hf_hc_invite_claims (user_id, period, rung, created_at) VALUES (?, ?, ?, ?)');
                $ins->execute([$uid, self::today(), $r['count'], self::now()]);
                if ($ins->rowCount() !== 1) continue;
                self::grant($db, $uid, 'invite', $r['minutes'], 'invite-' . $uid . '-' . self::today() . '-' . $r['count'], (float) $r['mult']);
                $given += $r['minutes'];
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        if ($given <= 0) throw new DomainException('HC_INVITES_NOT_READY');
        $out = self::claimGrants($user);
        return $out + ['invite_minutes' => $given];
    }

    /* ================================================================== */
    /*  BOOST                                                              */
    /* ================================================================== */

    private static function requireTaskBoost(): void
    {
        $s = self::settings();
        if (!$s['boost_on'] || $s['boost_mode'] !== 'task') throw new DomainException('HC_BOOST_UNAVAILABLE');
    }

    /** Add a boost window (stacks after an active one of the same kind's end). Inside the caller's transaction. */
    private static function addBoost(PDO $db, int $uid, string $kind, int $minutes, string $ref, float $mult, float $capHc): array
    {
        $now = self::now();
        $q = $db->prepare('SELECT MAX(ends_at) FROM hf_hc_boosts WHERE user_id = ? AND ends_at > ? AND mult >= ?');
        $q->execute([$uid, $now, $mult]);
        $from = (string) ($q->fetchColumn() ?: '') ?: $now;
        $to = self::plus($from, max(1, $minutes) * 60);
        $db->prepare('INSERT INTO hf_hc_boosts (user_id, kind, mult, starts_at, ends_at, ref, cap_hc, extra_hc, day, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, ?, ?)')
           ->execute([$uid, $kind, $mult, $from, $to, substr($ref, 0, 80), round(max(0.0, $capHc), 4), self::today(), $now]);
        return ['id' => (int) $db->lastInsertId(), 'mult' => $mult, 'starts_at' => $from, 'ends_at' => $to];
    }

    /** The strongest boost playing now (or starting later), for the page. */
    public static function boostActive(PDO $db, int $uid): ?array
    {
        $now = self::now();
        $q = $db->prepare('SELECT kind, mult, starts_at, ends_at FROM hf_hc_boosts WHERE user_id = ? AND ends_at > ? ORDER BY (starts_at <= ?) DESC, mult DESC, ends_at DESC LIMIT 1');
        $q->execute([$uid, $now, $now]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r) return null;
        if ($r['starts_at'] > $now) return ['active' => false, 'kind' => (string) $r['kind'], 'starts_in' => self::secs($now, (string) $r['starts_at']), 'left' => self::secs($now, (string) $r['ends_at']), 'mult' => (float) $r['mult']];
        return ['active' => true, 'kind' => (string) $r['kind'], 'left' => self::secs($now, (string) $r['ends_at']), 'mult' => (float) $r['mult']];
    }

    /** A GCash payment for the boost, waiting for the admin. The screenshot is optional (an upload or a data URL). */
    public static function orderBoost(array $user, string $reference, array $proof = [], string $proofData = ''): array
    {
        $s = self::settings();
        if (!$s['boost_on'] || $s['boost_mode'] !== 'pay') throw new DomainException('HC_BOOST_UNAVAILABLE');
        if ($s['gcash_number'] === '' && $s['gcash_qr'] === '') throw new DomainException('HC_BOOST_UNAVAILABLE');
        $ref = preg_replace('/\s+/', '', $reference) ?? '';
        if (!preg_match('/^[0-9]{8,20}$/', $ref)) throw new DomainException('HC_BOOST_REF');
        $uid = (int) $user['id'];
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $p = $db->prepare("SELECT COUNT(*) FROM hf_hc_boost_orders WHERE user_id = ? AND status = 'pending'");
        $p->execute([$uid]);
        if ((int) $p->fetchColumn() > 0) throw new DomainException('HC_BOOST_PENDING');
        $path = '';
        if (!empty($proof['tmp_name']) && is_uploaded_file((string) $proof['tmp_name'])) $path = self::storeImage((string) $proof['tmp_name'], 'proof', $uid);
        elseif ($proofData !== '') {
            if (strlen($proofData) > 3 * 1024 * 1024 || !preg_match('#^data:image/(png|jpe?g|webp);base64,([A-Za-z0-9+/=]+)$#', $proofData, $m)) throw new DomainException('HC_IMAGE_INVALID');
            $tmp = tempnam(sys_get_temp_dir(), 'hcp');
            file_put_contents($tmp, base64_decode($m[2], true) ?: '');
            try { $path = self::storeImage($tmp, 'proof', $uid); } finally { @unlink($tmp); }
        }
        $cur = self::currencyOf($user);
        $price = waizCashMoneyLabel($s['boost_price_php'], $cur, 'require');
        try {
            $db->prepare("INSERT INTO hf_hc_boost_orders (user_id, amount, currency, method, reference, proof, status, created_at) VALUES (?, ?, ?, 'GCash', ?, ?, 'pending', ?)")
               ->execute([$uid, $price['amount'], $price['currency'], $ref, $path ?: null, self::now()]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') throw new DomainException('HC_BOOST_REF_USED');
            throw $e;
        }
        return ['ordered' => true, 'state' => self::state($user)];
    }

    /** Store an image (a payment screenshot or the admin's QR) in protected storage; returns a storage-relative path. */
    public static function storeImage(string $tmp, string $kind, int $uid = 0): string
    {
        $info = @getimagesize($tmp);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) throw new DomainException('HC_IMAGE_INVALID');
        if (filesize($tmp) > 4 * 1024 * 1024) throw new DomainException('HC_IMAGE_TOO_BIG');
        $ext = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'][$info[2]];
        $dir = HEARNIFY_ROOT . '/storage/hc-boost';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        if (!is_file($dir . '/.htaccess')) @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        $name = $kind . '-' . ($uid ?: 'admin') . '-' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!@move_uploaded_file($tmp, $dir . '/' . $name) && !@copy($tmp, $dir . '/' . $name)) throw new DomainException('HC_IMAGE_INVALID');
        return 'hc-boost/' . $name;
    }

    /** Admin: approve (the paid boost starts now) or decline a GCash order. */
    public static function decideOrder(int $orderId, string $decision, string $note, string $actor): array
    {
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $s = self::settings();
        $db->beginTransaction();
        try {
            $q = $db->prepare('SELECT * FROM hf_hc_boost_orders WHERE id = ? FOR UPDATE');
            $q->execute([$orderId]);
            $o = $q->fetch(PDO::FETCH_ASSOC);
            if (!$o) throw new DomainException('Order not found.');
            if ($o['status'] !== 'pending') throw new DomainException('This order was already ' . $o['status'] . '.');
            $boostId = null;
            if ($decision === 'approve') {
                $db->prepare('SELECT id FROM hf_users WHERE id = ? FOR UPDATE')->execute([(int) $o['user_id']]);
                // The most extra Hearn Cash this boost may ever pay: boost_cap_pct of its own price, so it cannot lose money.
                $cap = self::hcForPhp($s['boost_price_php']) * $s['boost_cap_pct'] / 100;
                $b = self::addBoost($db, (int) $o['user_id'], 'paid', $s['boost_days'] * 1440, 'boost-order-' . $orderId, (float) $s['boost_mult'], $cap);
                $boostId = $b['id'];
            } elseif ($decision !== 'decline') {
                throw new DomainException('Unknown decision.');
            }
            $db->prepare('UPDATE hf_hc_boost_orders SET status = ?, note = ?, decided_at = ?, decided_by = ?, boost_id = ? WHERE id = ?')
               ->execute([$decision === 'approve' ? 'approved' : 'declined', mb_substr($note, 0, 255) ?: null, self::now(), mb_substr($actor, 0, 80), $boostId, $orderId]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['ok' => true];
    }

    /** The economics for the dashboard: what a run, a boost and the fixed rewards cost against what pays for them. */
    public static function economics(?array $s = null): array
    {
        $s = $s ?: self::settings();
        $ad = waizCashAdUnits($s); $task = waizCashTaskUnits($s);
        $session = self::sessionValue($s);
        $perMin = $s['run_minutes'] > 0 ? $session / $s['run_minutes'] : 0;
        $extra = max(0, $s['boost_mult'] - 1);
        $dayFull = $s['runs_per_day'] * $session * $s['hi'] / 100;
        $paidWant = $extra * $dayFull * $s['boost_days'];
        $priceHc = self::hcForPhp($s['boost_price_php']);
        $paidCap = $priceHc * $s['boost_cap_pct'] / 100;
        $taskMin = $s['boost_task_value'] * self::UNITS[$s['boost_task_unit']];
        $taskFund = $s['boost_task_ads'] * $ad + $s['boost_task_tasks'] * $task;
        return [
            'ad_hc' => round($ad, 4), 'task_hc' => round($task, 4), 'session_hc' => round($session, 3), 'per_min' => round($perMin, 4),
            'day_hc' => round($dayFull, 2),
            'pay' => ['want_hc' => round($paidWant, 1), 'cap_hc' => round($paidCap, 1), 'price_hc' => round($priceHc, 1), 'ok' => $paidCap <= $priceHc],
            'task' => ['minutes' => $taskMin, 'cap_hc' => round($taskFund, 1), 'ok' => true],
            'weekly' => ['hc' => $s['weekly_hc'], 'boost_cap_hc' => $s['weekly_boost_cap']],
            'streak' => ['hc' => $s['streak_hc'], 'cost' => $s['streak_cost']],
        ];
    }

    /* ================================================================== */
    /*  STATE (the Hearn Cash page)                                        */
    /* ================================================================== */

    public static function currencyOf(array $user): string
    {
        try { return (string) (hfLocalePayload($user)['currency'] ?? 'PHP'); } catch (Throwable $e) { return 'PHP'; }
    }

    public static function state(array $user): array
    {
        $uid = (int) ($user['id'] ?? 0);
        $s = self::settings();
        $db = getHearnifyDB();
        self::ensureSchema($db);
        if ($uid > 0) self::settle($db, $uid);
        $now = self::now();
        $q = $db->prepare('SELECT cash_balance FROM hf_users WHERE id = ?');
        $q->execute([$uid]);
        $php = (float) ($q->fetchColumn() ?: 0);
        $hc = round(self::hcForPhp($php), 2);
        $cur = self::currencyOf($user);
        $r = $db->prepare("SELECT id, kind, minutes, rate, mult, boosted_min, hc, start_at, end_at FROM hf_hc_runs WHERE user_id = ? AND status = 'running' ORDER BY start_at LIMIT 20");
        $r->execute([$uid]);
        $current = null; $queuedMin = 0;
        foreach ($r->fetchAll(PDO::FETCH_ASSOC) ?: [] as $run) {
            if ($current === null && $run['start_at'] <= $now) {
                $len = max(1, (int) $run['minutes'] * 60);
                $el = max(0, min($len, self::secs((string) $run['start_at'], $now)));
                $current = ['kind' => (string) $run['kind'], 'minutes' => (int) $run['minutes'], 'hc' => (float) $run['hc'],
                            'per_sec' => round((float) $run['hc'] / $len, 6), 'per_min' => round((float) $run['hc'] / max(1, (int) $run['minutes']), 4),
                            'elapsed' => $el, 'left' => $len - $el, 'accrued' => round((float) $run['hc'] * $el / $len, 4),
                            'boosted' => (float) $run['boosted_min'] > 0, 'mult' => (float) $run['mult']];
            } else {
                $queuedMin += (int) $run['minutes'];
            }
        }
        $order = null;
        $o = $db->prepare('SELECT id, reference, status, note, created_at FROM hf_hc_boost_orders WHERE user_id = ? ORDER BY id DESC LIMIT 1');
        $o->execute([$uid]);
        if ($row = $o->fetch(PDO::FETCH_ASSOC)) $order = ['status' => (string) $row['status'], 'reference' => (string) $row['reference'], 'note' => (string) ($row['note'] ?? ''), 'at' => (string) $row['created_at']];
        $options = [];
        foreach ($s['options_php'] as $p) {
            $need = self::hcForPhp((float) $p);
            $m = waizCashMoneyLabel((float) $p, $cur, 'payout');
            $fees = [];
            foreach (['GCash', 'Maya', 'PayPal', 'TON'] as $meth) {
                $fee = class_exists('HearnCashService') ? HearnCashService::feeFor($meth, $m['currency'], $m['amount']) : 0.0;
                $fees[$meth] = ['fee' => $fee, 'fee_label' => waizCashAmountLabel($fee, $m['currency']), 'net_label' => waizCashAmountLabel(max(0.0, $m['amount'] - $fee), $m['currency'])];
            }
            $options[] = ['php' => $p, 'hc' => $need, 'label' => $m['label'], 'affordable' => $php + 0.00001 >= $p, 'short' => max(0, round($need - $hc, 2)), 'fees' => $fees];
        }
        $history = [];
        $h = $db->prepare("SELECT kind, minutes, hc, boosted_min, status, start_at, end_at FROM hf_hc_runs WHERE user_id = ? ORDER BY id DESC LIMIT 10");
        $h->execute([$uid]);
        foreach ($h->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $history[] = ['kind' => (string) $row['kind'], 'minutes' => (int) $row['minutes'], 'hc' => round((float) $row['hc'], 2), 'boosted' => (float) $row['boosted_min'] > 0,
                          'status' => (string) $row['status'], 'at' => (string) ($row['status'] === 'paid' ? $row['end_at'] : $row['start_at'])];
        }
        $wd = [];
        try {
            $w = $db->prepare("SELECT request_uuid, status, net_amount, cash_amount, currency_code, method, payout_masked, created_at, paid_at, admin_note
                                 FROM hf_redemptions WHERE user_id = ? AND points = 0 ORDER BY id DESC LIMIT 6");
            $w->execute([$uid]);
            foreach ($w->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $net = (float) $row['net_amount'] > 0 ? (float) $row['net_amount'] : (float) $row['cash_amount'];
                $wd[] = ['id' => substr((string) $row['request_uuid'], 0, 8), 'status' => (string) $row['status'], 'label' => waizCashAmountLabel($net, (string) ($row['currency_code'] ?: 'PHP')),
                         'method' => (string) $row['method'], 'account' => (string) $row['payout_masked'], 'at' => (string) ($row['paid_at'] ?: $row['created_at']),
                         'note' => in_array($row['status'], ['rejected', 'cancelled'], true) ? (string) ($row['admin_note'] ?? '') : ''];
            }
        } catch (Throwable $e) {}
        $base = self::baseRate($s);
        $price = waizCashMoneyLabel($s['boost_price_php'], $cur, 'require');
        $streakBal = class_exists('StreakService') ? StreakService::balance($uid) : 0;
        return [
            'open' => $s['withdraw_open'] === 1, 'balance' => $hc, 'balance_php' => round($php, 4),
            'money' => waizCashMoneyLabel($php, $cur, 'nearest'), 'currency' => $cur,
            'unit' => ['hc' => WAIZ_CASH_UNITS_PER_USD, 'label' => waizCashMoneyLabel((float) WAIZ_CASH_PHP_PER_USD, $cur)['label']],
            'running' => $current, 'queued' => ['minutes' => $queuedMin],
            'rate' => ['max' => round($base * $s['hi'] / 100, 4)],
            'session' => self::sessionInfo($db, $uid, 'run') + ['minutes' => $s['run_minutes'], 'cooldown' => $s['cooldown']],
            'grants' => self::readyGrants($db, $uid),
            'invites' => self::inviteState($db, $uid),
            'streak' => ['balance' => $streakBal, 'cost' => $s['streak_cost'], 'hc' => $s['streak_hc'], 'available' => $streakBal >= $s['streak_cost'] && $s['streak_hc'] > 0],
            'weekly' => ['label' => self::weeklyLabel()],
            'boost' => [
                'on' => (bool) $s['boost_on'], 'mode' => $s['boost_mode'], 'mult' => $s['boost_mult'], 'days' => $s['boost_days'],
                'price' => $price['label'], 'gcash_name' => $s['gcash_name'], 'gcash_number' => $s['gcash_number'], 'qr' => $s['gcash_qr'] !== '',
                'active' => self::boostActive($db, $uid), 'order' => $order,
                'task' => ($s['boost_on'] && $s['boost_mode'] === 'task') ? self::sessionInfo($db, $uid, 'boost') + ['value' => $s['boost_task_value'], 'unit' => $s['boost_task_unit']] : null,
            ],
            'minutes' => ['pulse' => $s['pulse_minutes'], 'gift' => $s['gift_minutes']],
            'options' => $options, 'per_day' => $s['per_day'],
            'withdrawn_today' => class_exists('HearnCashService') ? HearnCashService::withdrawnToday($uid) : false,
            'history' => $history, 'withdrawals' => $wd,
            'notice' => self::popNotice($db, $uid),
        ];
    }

    /** The light part for every app open (bootstrap): grants to claim and the run playing now. */
    public static function brief(array $user): array
    {
        $uid = (int) ($user['id'] ?? 0);
        $db = getHearnifyDB();
        self::ensureSchema($db);
        if ($uid > 0) self::settle($db, $uid);
        $now = self::now();
        $q = $db->prepare("SELECT minutes, hc, mult, start_at, end_at FROM hf_hc_runs WHERE user_id = ? AND status = 'running' AND start_at <= ? ORDER BY start_at LIMIT 1");
        $q->execute([$uid, $now]);
        $run = null;
        if ($r = $q->fetch(PDO::FETCH_ASSOC)) {
            $len = max(1, (int) $r['minutes'] * 60);
            $el = max(0, min($len, self::secs((string) $r['start_at'], $now)));
            $run = ['left' => $len - $el, 'per_sec' => round((float) $r['hc'] / $len, 6), 'accrued' => round((float) $r['hc'] * $el / $len, 4), 'mult' => (float) $r['mult']];
        }
        $c = $db->prepare('SELECT cash_balance FROM hf_users WHERE id = ?');
        $c->execute([$uid]);
        return ['on' => true, 'grants' => self::readyGrants($db, $uid), 'running' => $run, 'balance' => round(self::hcForPhp((float) ($c->fetchColumn() ?: 0)), 2)];
    }

    /** The one-time "your old Hearn Cash became N Hearn Coin" line after Convert all. */
    private static function popNotice(PDO $db, int $uid): ?array
    {
        try {
            $q = $db->prepare('SELECT batch_id, cash, points FROM hf_cash_convert_items WHERE user_id = ? AND points > 0 ORDER BY batch_id DESC LIMIT 1');
            $q->execute([$uid]);
            $r = $q->fetch(PDO::FETCH_ASSOC);
            if (!$r) return null;
            $key = 'hc_notice_' . (int) $r['batch_id'];
            if (!empty($_SESSION[$key])) return null;
            $_SESSION[$key] = 1;
            return ['php' => round((float) $r['cash'], 2), 'points' => (int) $r['points']];
        } catch (Throwable $e) { return null; }
    }

    /* ================================================================== */
    /*  CONVERT ALL (dashboard)                                            */
    /* ================================================================== */

    /**
     * Dashboard step 1 before Convert all (owner, 2026-11-20): "Cancel all progress & refund". What it would touch now:
     * old payout-line / stage requests and old advances (cancelled — none of them held cash), runs (a run in progress is
     * paid for the minutes it ran and ends; one not started yet becomes claimable minutes again, so nothing is lost),
     * run unlocks in progress (closed — they hold nothing) and, only when the admin ticks it, Hearn Cash withdrawals still
     * waiting for review (rejected; their Hearn Cash returns exactly once). A payout the TON wallet is handling is never touched.
     */
    public static function refundPreview(bool $withdrawals): array
    {
        $db = getHearnifyDB();
        self::ensureSchema();
        $now = self::now();
        $one = static function (string $sql, array $a = []) use ($db): array {
            try { $q = $db->prepare($sql); $q->execute($a); return $q->fetch(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) { return []; }
        };
        $queue = $one("SELECT COUNT(*) n, COUNT(DISTINCT user_id) users FROM hf_cash_queue WHERE status = 'queued'");
        $adv = $one("SELECT COUNT(*) n FROM hf_recoupment WHERE status = 'open'");
        $live = $one("SELECT COUNT(*) n, COUNT(DISTINCT user_id) users FROM hf_hc_runs WHERE status = 'running' AND start_at <= ?", [$now]);
        $future = $one("SELECT COUNT(*) n, COALESCE(SUM(minutes), 0) m FROM hf_hc_runs WHERE status = 'running' AND start_at > ?", [$now]);
        $unl = $one("SELECT COUNT(*) n FROM hf_hc_unlocks WHERE status = 'open'");
        // cash_amount is in the listener's own currency; what left the balance (pesos) is the withdrawal's ledger debit.
        $wd = $one("SELECT COUNT(*) n, COALESCE(SUM(l.amount), 0) php FROM hf_redemptions r
                    LEFT JOIN hf_cash_ledger l ON l.user_id = r.user_id AND l.direction = 'debit' AND l.reference_id = CONCAT('hearn-wd-', LEFT(r.request_uuid, 16))
                    WHERE r.status IN ('pending','reviewing') AND r.points = 0");
        return [
            'queue' => ['n' => (int) ($queue['n'] ?? 0), 'users' => (int) ($queue['users'] ?? 0)],
            'advances' => ['n' => (int) ($adv['n'] ?? 0)],
            'runs_live' => ['n' => (int) ($live['n'] ?? 0), 'users' => (int) ($live['users'] ?? 0)],
            'runs_future' => ['n' => (int) ($future['n'] ?? 0), 'minutes' => (int) ($future['m'] ?? 0)],
            'unlocks' => ['n' => (int) ($unl['n'] ?? 0)],
            'withdrawals' => ['n' => (int) ($wd['n'] ?? 0), 'php' => round((float) ($wd['php'] ?? 0), 2), 'hc' => round(self::hcForPhp((float) ($wd['php'] ?? 0)), 2), 'included' => $withdrawals],
        ];
    }

    /** One pass of "Cancel all progress & refund" (up to $limit players per part); the dashboard repeats it until done. */
    public static function refundStep(bool $withdrawals, string $actor, int $limit = 150): array
    {
        $db = getHearnifyDB();
        self::ensureSchema();
        $limit = max(1, min(500, $limit));
        $now = self::now();
        $did = ['queue' => 0, 'advances' => 0, 'runs_paid' => 0, 'paid_hc' => 0.0, 'runs_returned' => 0, 'minutes_returned' => 0, 'unlocks' => 0, 'withdrawals' => 0, 'withdrawn_php' => 0.0];
        // 1. Old requests in the payout line / stages and old advances held no cash: closed.
        try { $did['queue'] = (int) $db->exec("UPDATE hf_cash_queue SET status = 'cancelled' WHERE status = 'queued'"); } catch (Throwable $e) {}
        try { $did['advances'] = (int) $db->exec("UPDATE hf_recoupment SET status = 'cancelled' WHERE status = 'open'"); } catch (Throwable $e) {}
        // 2. Runs, one player at a time under their own lock.
        try {
            $q = $db->prepare("SELECT DISTINCT user_id FROM hf_hc_runs WHERE status = 'running' LIMIT {$limit}");
            $q->execute();
            $users = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []);
        } catch (Throwable $e) { $users = []; }
        foreach ($users as $uid) {
            self::settle($db, $uid);   // runs already over: paid as usual
            try {
                $db->beginTransaction();
                $db->prepare('SELECT id FROM hf_users WHERE id = ? FOR UPDATE')->execute([$uid]);
                $r = $db->prepare("SELECT id, kind, minutes, mult, hc, start_at, end_at FROM hf_hc_runs WHERE user_id = ? AND status = 'running' FOR UPDATE");
                $r->execute([$uid]);
                foreach ($r->fetchAll(PDO::FETCH_ASSOC) ?: [] as $run) {
                    $id = (int) $run['id'];
                    if ((string) $run['start_at'] > $now) {
                        // Not started: the minutes go back to the player as a claimable grant (same kind, same multiplier).
                        $m = $db->prepare("UPDATE hf_hc_runs SET status = 'returned' WHERE id = ? AND status = 'running'");
                        $m->execute([$id]);
                        if ($m->rowCount() !== 1) continue;
                        if (self::grant($db, $uid, substr((string) $run['kind'], 0, 12), (int) $run['minutes'], 'refund-run-' . $id, (float) $run['mult'])) {
                            $did['runs_returned']++; $did['minutes_returned'] += (int) $run['minutes'];
                        }
                        continue;
                    }
                    // In progress: paid for the minutes it ran, then ended now.
                    $total = max(1, self::secs((string) $run['start_at'], (string) $run['end_at']));
                    $ran = max(0, min($total, self::secs((string) $run['start_at'], $now)));
                    $hc = round((float) $run['hc'] * $ran / $total, 4);
                    $php = round(self::phpForHc($hc), 4);
                    $m = $db->prepare("UPDATE hf_hc_runs SET status = 'paid', hc = ?, paid_php = ?, paid_at = ?, end_at = ? WHERE id = ? AND status = 'running'");
                    $m->execute([$hc, $php, $now, $now, $id]);
                    if ($m->rowCount() !== 1) continue;
                    if ($php > 0) self::creditPhp($db, $uid, $php, 'hc_run', 'hcrun-' . $id);
                    $did['runs_paid']++; $did['paid_hc'] += $hc;
                }
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                error_log('HearnRun refundStep runs ' . $uid . ': ' . $e->getMessage());
            }
        }
        // 3. Run unlocks in progress hold nothing: closed.
        try { $did['unlocks'] = (int) $db->exec("UPDATE hf_hc_unlocks SET status = 'closed' WHERE status = 'open'"); } catch (Throwable $e) {}
        // 4. Only when asked: Hearn Cash withdrawals waiting for review are rejected; the cash returns once (refundCashIn).
        if ($withdrawals) {
            try { $rows = $db->query("SELECT request_uuid FROM hf_redemptions WHERE status IN ('pending','reviewing') AND points = 0 ORDER BY id LIMIT {$limit}")->fetchAll(PDO::FETCH_COLUMN) ?: []; }
            catch (Throwable $e) { $rows = []; }
            foreach ($rows as $uuid) {
                $uuid = (string) $uuid;
                // A payout the system TON wallet already holds is never touched here: it settles by itself.
                if (class_exists('HearnTonPayout') && HearnTonPayout::job($uuid)) continue;
                try {
                    $db->beginTransaction();
                    $s = $db->prepare('SELECT * FROM hf_redemptions WHERE request_uuid = ? FOR UPDATE');
                    $s->execute([$uuid]);
                    $row = $s->fetch(PDO::FETCH_ASSOC);
                    if (!$row || !in_array((string) $row['status'], ['pending', 'reviewing'], true) || !empty($row['refund_reference']) || (int) $row['points'] > 0) { $db->rollBack(); continue; }
                    $ref = 'refund-' . $uuid;
                    $a = $db->prepare("SELECT amount FROM hf_cash_ledger WHERE user_id = ? AND direction = 'debit' AND reference_id = ? LIMIT 1");
                    $a->execute([(int) $row['user_id'], 'hearn-wd-' . substr($uuid, 0, 16)]);
                    $debited = (float) ($a->fetchColumn() ?: 0);
                    if (!HearnCashService::refundCashIn($db, $row, $ref)) { $db->rollBack(); continue; }
                    $db->prepare("UPDATE hf_redemptions SET status = 'rejected', refund_reference = ?, admin_note = ?, updated_at = NOW() WHERE id = ?")
                       ->execute([$ref, 'Cancelled before Hearn Cash became Hearn Coin — the Hearn Cash was returned.', (int) $row['id']]);
                    $db->commit();
                    $did['withdrawals']++; $did['withdrawn_php'] += $debited;
                } catch (Throwable $e) {
                    if ($db->inTransaction()) $db->rollBack();
                    error_log('HearnRun refundStep withdrawal ' . $uuid . ': ' . $e->getMessage());
                }
            }
        }
        $left = self::refundPreview($withdrawals);
        $done = $left['queue']['n'] === 0 && $left['advances']['n'] === 0 && $left['runs_live']['n'] === 0 && $left['runs_future']['n'] === 0
            && $left['unlocks']['n'] === 0 && (!$withdrawals || $left['withdrawals']['n'] === 0);
        $any = array_sum([$did['queue'], $did['advances'], $did['runs_paid'], $did['runs_returned'], $did['unlocks'], $did['withdrawals']]) > 0;
        // Runs that start while this runs, or a payout the TON wallet holds, can keep a count above zero: never loop forever.
        $stuck = !$done && !$any;
        if ($any && function_exists('logDashboardActivity')) {
            try { logDashboardActivity('hc2_refund_all', 'hf_hc_config', 1, 'Cancel all progress & refund: ' . $did['queue'] . ' old requests, ' . $did['advances'] . ' advances, '
                . $did['runs_paid'] . ' runs paid so far (' . number_format($did['paid_hc'], 2) . ' Hearn Cash), ' . $did['runs_returned'] . ' runs returned as ' . $did['minutes_returned'] . ' min, '
                . $did['unlocks'] . ' unlocks, ' . $did['withdrawals'] . ' withdrawals (₱' . number_format($did['withdrawn_php'], 2) . ').', $did + ['actor' => $actor]); } catch (Throwable $e) {}
        }
        return ['ok' => true, 'done' => $done || $stuck, 'stuck' => $stuck, 'did' => $did, 'left' => $left];
    }

    public static function convertPreview(float $ratePhp, int $ratePoints): array
    {
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $ratePhp = max(0.0001, $ratePhp);
        $bal = $db->query('SELECT COUNT(*) n, COALESCE(SUM(cash_balance), 0) php FROM hf_users WHERE cash_balance > 0')->fetch(PDO::FETCH_ASSOC);
        $running = $db->query("SELECT * FROM hf_cash_convert_batches WHERE status = 'running' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
        $points = (int) floor((float) $bal['php'] / $ratePhp * $ratePoints);
        $perPhp = max(1.0, (float) (hfSettings()['ph_points_per_php'] ?? 1500));
        return ['users' => (int) $bal['n'], 'cash_php' => round((float) $bal['php'], 2), 'cash_hc_new' => round(self::hcForPhp((float) $bal['php']), 0),
                'points' => $points, 'points_php' => round($points / $perPhp, 2), 'running' => $running, 'open' => self::settings(true)['withdraw_open']];
    }

    public static function convertStart(float $ratePhp, int $ratePoints, bool $openAfter, string $actor): array
    {
        if ($ratePhp <= 0 || $ratePoints <= 0) return ['ok' => false, 'msg' => 'Enter how many points each peso of Hearn Cash becomes.'];
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $running = $db->query("SELECT id FROM hf_cash_convert_batches WHERE status = 'running' ORDER BY id DESC LIMIT 1")->fetchColumn();
        if ($running) return ['ok' => true, 'batch' => self::batch((int) $running), 'resumed' => true];
        $db->prepare("INSERT INTO hf_cash_convert_batches (rate_cash, rate_points, include_held, start_new, status, actor, started_at) VALUES (?, ?, 0, ?, 'running', ?, NOW())")
           ->execute([round($ratePhp, 4), $ratePoints, $openAfter ? 1 : 0, mb_substr($actor, 0, 80)]);
        return ['ok' => true, 'batch' => self::batch((int) $db->lastInsertId())];
    }

    public static function batch(int $id): ?array
    {
        $q = getHearnifyDB()->prepare('SELECT * FROM hf_cash_convert_batches WHERE id = ?');
        $q->execute([$id]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function batches(int $limit = 6): array
    {
        $db = getHearnifyDB();
        self::ensureSchema($db);
        return $db->query('SELECT * FROM hf_cash_convert_batches ORDER BY id DESC LIMIT ' . max(1, min(50, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function convertStep(int $batchId, int $limit = 120): array
    {
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $lock = $db->prepare('SELECT GET_LOCK(?, 2)');
        $lock->execute(['hf_convert_all']);
        if (!(int) $lock->fetchColumn()) return ['ok' => true, 'busy' => true, 'batch' => self::batch($batchId)];
        try {
            $b = self::batch($batchId);
            if (!$b) return ['ok' => false, 'msg' => 'That conversion was not found.'];
            if ($b['status'] !== 'running') return ['ok' => true, 'batch' => $b, 'done' => true];
            $lim = max(1, min(500, $limit));
            $q = $db->prepare("SELECT id FROM hf_users WHERE id > ? AND cash_balance > 0 ORDER BY id LIMIT $lim");
            $q->execute([(int) $b['last_user_id']]);
            $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $sum = ['users' => 0, 'cash' => 0.0, 'points' => 0, 'skipped' => 0.0];
            $last = (int) $b['last_user_id'];
            foreach ($ids as $uid) {
                $r = self::convertUser($db, $b, $uid);
                $last = $uid;
                if (!$r) continue;
                $sum['users']++; $sum['cash'] += $r['cash']; $sum['points'] += $r['points']; $sum['skipped'] += $r['skipped'];
            }
            $db->prepare('UPDATE hf_cash_convert_batches SET users = users + ?, cash_total = cash_total + ?, points_total = points_total + ?, skipped_total = skipped_total + ?,
                                 last_user_id = GREATEST(last_user_id, ?) WHERE id = ?')
               ->execute([$sum['users'], round($sum['cash'], 4), $sum['points'], round($sum['skipped'], 4), $last, $batchId]);
            $done = count($ids) < $lim;
            if ($done) {
                $db->prepare("UPDATE hf_cash_convert_batches SET status = 'done', finished_at = NOW() WHERE id = ? AND status = 'running'")->execute([$batchId]);
                $patch = ['converted_at' => self::now()];
                if ((int) $b['start_new'] === 1) $patch['withdraw_open'] = 1;
                self::save($patch);
            }
            return ['ok' => true, 'batch' => self::batch($batchId), 'done' => $done, 'step' => $sum];
        } finally {
            $db->prepare('SELECT RELEASE_LOCK(?)')->execute(['hf_convert_all']);
        }
    }

    /** One listener: the ledger-backed Hearn Cash (pesos) → Hearn Coin at the batch rate; balance to 0. */
    public static function convertUser(PDO $db, array $b, int $uid): ?array
    {
        $batchId = (int) $b['id'];
        try {
            PointHoldService::ensureSchema($db);
            $db->beginTransaction();
            $q = $db->prepare('SELECT cash_balance,points_balance FROM hf_users WHERE id = ? FOR UPDATE');
            $q->execute([$uid]);
            $user = $q->fetch(PDO::FETCH_ASSOC);
            if (!$user) { $db->rollBack(); return null; }
            PointHoldService::migrateLocked($db, $uid, (int) $user['points_balance']);
            $seen = $db->prepare('SELECT 1 FROM hf_cash_convert_items WHERE batch_id = ? AND user_id = ?');
            $seen->execute([$batchId, $uid]);
            if ($seen->fetchColumn()) { $db->rollBack(); return null; }
            $balance = round((float) $user['cash_balance'], 4);
            $l = $db->prepare("SELECT COALESCE(SUM(IF(direction = 'credit', amount, -amount)), 0) FROM hf_cash_ledger WHERE user_id = ?");
            $l->execute([$uid]);
            $ledger = round((float) $l->fetchColumn(), 4);
            $convert = round(max(0.0, min($balance, $ledger)), 4);
            $skipped = round($balance - $convert, 4);
            $points = (int) floor(round($convert / (float) $b['rate_cash'] * (int) $b['rate_points'], 6));
            if ($convert > 0) {
                $d = $db->prepare('UPDATE hf_users SET cash_balance = cash_balance - ? WHERE id = ? AND cash_balance >= ?');
                $d->execute([$convert, $uid, $convert]);
                if ($d->rowCount() !== 1) throw new RuntimeException('balance moved');
                $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at)
                              VALUES(?,'debit',?,(SELECT cash_balance FROM hf_users WHERE id=?),'convert_all',?,NOW())")
                   ->execute([$uid, $convert, $uid, 'convert-all-' . $batchId . '-' . $uid]);
                PointHoldService::addConversionLocked($db, $uid, $points, 'convert-all-' . $batchId . '-' . $uid);
            }
            // An old request in the payout line or task progress holds no cash (it was debited at review); with the
            // balance converted it could never be paid, so it is closed instead of being left stuck.
            try { $db->prepare("UPDATE hf_cash_queue SET status = 'cancelled' WHERE user_id = ? AND status = 'queued'")->execute([$uid]); } catch (Throwable $e) {}
            $db->prepare('INSERT INTO hf_cash_convert_items (batch_id, user_id, cash, held, skipped, points, created_at) VALUES (?, ?, ?, 0, ?, ?, NOW())')
               ->execute([$batchId, $uid, $convert, $skipped, $points]);
            $db->commit();
            return ['cash' => $convert, 'skipped' => $skipped, 'points' => $points];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('HearnRun convertUser ' . $uid . ': ' . $e->getMessage());
            return null;
        }
    }

    /** Dashboard summary. */
    public static function adminSummary(): array
    {
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $s = self::settings(true);
        $today = self::today();
        $one = static function (string $sql, array $p = []) use ($db) { try { $q = $db->prepare($sql); $q->execute($p); return $q->fetch(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $e) { return []; } };
        $hold = $one('SELECT COUNT(*) n, COALESCE(SUM(cash_balance), 0) php FROM hf_users WHERE cash_balance > 0');
        $runs = $one("SELECT COUNT(*) n, COALESCE(SUM(hc), 0) hc, COALESCE(SUM(kind = 'session'), 0) sessions FROM hf_hc_runs WHERE day = ?", [$today]);
        $live = $one("SELECT COUNT(DISTINCT user_id) n FROM hf_hc_runs WHERE status = 'running' AND start_at <= ? AND end_at > ?", [self::now(), self::now()]);
        $orders = $db->query("SELECT o.*, u.username, u.first_name, u.telegram_id FROM hf_hc_boost_orders o LEFT JOIN hf_users u ON u.id = o.user_id
                               ORDER BY (o.status = 'pending') DESC, o.id DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $pend = $one("SELECT COUNT(*) n FROM hf_hc_boost_orders WHERE status = 'pending'");
        $boosts = $one('SELECT COUNT(DISTINCT user_id) n FROM hf_hc_boosts WHERE ends_at > ?', [self::now()]);
        $wd = $one("SELECT COUNT(*) n, COALESCE(SUM(cash_amount), 0) amt FROM hf_redemptions WHERE points = 0 AND status IN ('pending','reviewing','approved')");
        return [
            'settings' => $s, 'holders' => (int) ($hold['n'] ?? 0), 'held_php' => round((float) ($hold['php'] ?? 0), 2),
            'held_hc' => round(self::hcForPhp((float) ($hold['php'] ?? 0)), 0),
            'today' => ['runs' => (int) ($runs['n'] ?? 0), 'sessions' => (int) ($runs['sessions'] ?? 0), 'hc' => round((float) ($runs['hc'] ?? 0), 2),
                        'php' => round(self::phpForHc((float) ($runs['hc'] ?? 0)), 2), 'running_now' => (int) ($live['n'] ?? 0)],
            'pending_withdrawals' => ['n' => (int) ($wd['n'] ?? 0)],
            'busy' => waizCashBusyRate(self::watchValue()), 'base_rate' => self::baseRate($s), 'econ' => self::economics($s),
            'orders' => $orders, 'orders_pending' => (int) ($pend['n'] ?? 0), 'boosted_now' => (int) ($boosts['n'] ?? 0),
            'batches' => self::batches(), 'preview_default' => self::convertPreview(1, 100),
        ];
    }
}

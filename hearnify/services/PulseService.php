<?php
declare(strict_types=1);

/**
 * Pulse: four pads, a full-beat chart and a fresh synth melody per 60-second run.
 * The server regenerates each chart and calculates score from unique, valid
 * note timings. Perfect contributes 100 units and Good 65; all-perfect charts
 * normalize to BASE_SCORE regardless of tempo or the number of notes.
 * Base points scale continuously with that unboosted score. Boost multiplies
 * score and reward once; Shield (v2) scores its misses as GOOD and keeps the combo.
 * Grade determines XP. Only ad-gated claimed runs credit points or enter ranks.
 * New runs freeze their power settings. chart_version preserves existing runs;
 * version 1 uses the original three-lane chart, windows and grade reward table —
 * for runs started before the update and for app copies still running the old
 * pulse.js (they do not send chart=2), so their screen and the server agree.
 */
final class PulseService
{
    public const LANES = 4;
    public const CHART_VERSION = 2;
    public const BASE_SCORE = 3000;
    private const SCHEMA_VERSION = '9';
    public const GRADES = ['S', 'A', 'B', 'C', 'D'];
    /** Timing windows, milliseconds either side of the note. */
    public const WINDOW = ['perfect' => 90, 'good' => 220];
    private const LEGACY_WINDOW = ['perfect' => 60, 'great' => 120, 'good' => 190];
    private const MOD = 2147483647;

    /* ===================================================================== */
    /*  SCHEMA                                                                */
    /* ===================================================================== */

    public static function ensureSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done || !hfHasDatabase()) return;
        $db = $db ?: getHearnifyDB();
        if ($db->inTransaction()) return;
        $done = true;
        try {
            $v = $db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'pulse_schema_version'")->fetchColumn();
            if ((string) $v === self::SCHEMA_VERSION) return;
        } catch (Throwable $e) {}
        $ok = true;
        $run = static function (string $sql, bool $required = false) use ($db, &$ok): void {
            try { $db->exec($sql); }
            catch (Throwable $e) {
                $code = (int) (($e instanceof PDOException) ? ($e->errorInfo[1] ?? 0) : 0);
                if (in_array($code, [1050, 1060, 1061, 1062, 1091], true)) return;
                if ($required) { $ok = false; error_log('PulseService schema: ' . $e->getMessage()); }
            }
        };
        foreach (self::schemaStatements() as [$sql, $required]) $run($sql, $required);
        $hasCash = (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                      AND TABLE_NAME = 'hf_rank_payouts' AND COLUMN_NAME = 'cash_amount'")->fetchColumn();
        if (!$hasCash) $run("ALTER TABLE hf_rank_payouts ADD COLUMN cash_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0 AFTER reward_amount");
        /* v6 (2026-10-19): the Ad Bonus Pool — bonus_points on a prize, the week's pool on its period — and the
           retired Pulse Friends board (weeks that ended before pulse_friends_retired_at still settle and pay). */
        $col = static fn(string $t, string $c): bool => (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                      AND TABLE_NAME = " . $db->quote($t) . " AND COLUMN_NAME = " . $db->quote($c))->fetchColumn() === 1;
        if (!$col('hf_rank_payouts', 'bonus_points')) $run("ALTER TABLE hf_rank_payouts ADD COLUMN bonus_points BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER cash_amount", true);
        if (!$col('hf_rank_periods', 'ad_ads')) $run("ALTER TABLE hf_rank_periods ADD COLUMN ad_ads INT UNSIGNED NOT NULL DEFAULT 0 AFTER participants", true);
        if (!$col('hf_rank_periods', 'ad_points')) $run("ALTER TABLE hf_rank_periods ADD COLUMN ad_points BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER ad_ads", true);
        if (!$col('hf_rank_periods', 'ad_cash_php')) $run("ALTER TABLE hf_rank_periods ADD COLUMN ad_cash_php DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0 AFTER ad_points", true);
        $run("INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('pulse_friends_retired_at',NOW(),'string',NOW())");
        $run("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('pulse_friends_enabled','0','string',NOW())
              ON DUPLICATE KEY UPDATE setting_value = '0', updated_at = NOW()");
        foreach (['pulse_adpool_enabled' => '1', 'pulse_adpool_usd_per_1000' => '1', 'pulse_adpool_php_per_usd' => '60', 'pulse_adpool_places' => '50'] as $k => $v) {
            $run("INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('{$k}','{$v}','string',NOW())");
        }
        /* v7 (2026-10-23, operator: "1,000 ads = $1"): the 0.30 seed becomes 1, once. A value the operator set stays. */
        $run("UPDATE hf_reward_settings SET setting_value = '1', updated_at = NOW()
               WHERE setting_key = 'pulse_adpool_usd_per_1000' AND setting_value IN ('0.30', '0.3')");
        /* Auto Bot (2026-10-03): Solo and Friends are separate drips, so a bot's
           numbers carry their board, and Friends rows carry friends invited. */
        $hasBoard = (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                       AND TABLE_NAME = 'hf_pulse_bot_counts' AND COLUMN_NAME = 'board'")->fetchColumn();
        if (!$hasBoard) {
            $run("ALTER TABLE hf_pulse_bot_counts ADD COLUMN board VARCHAR(8) NOT NULL DEFAULT 'solo' AFTER day,
                      ADD COLUMN invites INT UNSIGNED NOT NULL DEFAULT 0 AFTER runs,
                      DROP PRIMARY KEY, ADD PRIMARY KEY (user_id, day, board)", true);
            try {
                $hasPb = (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                            AND TABLE_NAME = 'hf_user_autobot' AND COLUMN_NAME = 'pulse_board'")->fetchColumn();
                if ($hasPb) {
                    $need = max(1, (int) (self::settings()['friends_min_invites'] ?? 2));
                    // 'friends' bots move over; 'both' bots get a Friends copy (with the friends they need, once).
                    $db->exec("UPDATE hf_pulse_bot_counts b JOIN hf_user_autobot a ON a.user_id = b.user_id SET b.board = 'friends' WHERE a.pulse_board = 'friends'");
                    $db->exec("INSERT IGNORE INTO hf_pulse_bot_counts (user_id, day, board, score, runs, invites, updated_at)
                               SELECT b.user_id, b.day, 'friends', b.score, b.runs, 0, b.updated_at FROM hf_pulse_bot_counts b
                                 JOIN hf_user_autobot a ON a.user_id = b.user_id WHERE a.pulse_board = 'both' AND b.board = 'solo'");
                    $db->prepare("UPDATE hf_pulse_bot_counts b JOIN (SELECT user_id, MAX(day) d FROM hf_pulse_bot_counts WHERE board = 'friends' GROUP BY user_id) m
                                     ON m.user_id = b.user_id AND m.d = b.day SET b.invites = ? WHERE b.board = 'friends' AND b.invites = 0")->execute([$need]);
                }
            } catch (Throwable $e) { error_log('PulseService bot board move: ' . $e->getMessage()); }
        }
        // Pulse boards pay from a recorded moment, never for a week before it.
        $run("INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('pulse_launch_at',NOW(),'string',NOW())");
        /* The Weekly Listening Chart and the Monthly Invite League are retired
           from this moment: a period already running pays out at its normal
           close, counted up to here, and no new one starts (RankingService). */
        $run("INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('legacy_ranks_until',NOW(),'string',NOW())");
        if ($ok) {
            $run("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('pulse_schema_version','" . self::SCHEMA_VERSION . "','string',NOW())
                  ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()");
        }
    }

    /** Every table and seed of Pulse and the Gift drop (also in sql/2026_10_03_pulse_v2_tour.sql). */
    public static function schemaStatements(): array
    {
        return [
            ["CREATE TABLE IF NOT EXISTS hf_pulse_runs (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                run_uuid CHAR(32) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                seed INT UNSIGNED NOT NULL,
                bpm SMALLINT UNSIGNED NOT NULL,
                duration_sec SMALLINT UNSIGNED NOT NULL DEFAULT 60,
                notes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                status ENUM('playing','finished','claimed','expired','void') NOT NULL DEFAULT 'playing',
                hits SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                perfect SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                great SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                good SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                max_combo SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                accuracy DECIMAL(5,2) NOT NULL DEFAULT 0,
                score INT UNSIGNED NOT NULL DEFAULT 0,
                rank_score INT UNSIGNED NOT NULL DEFAULT 0,
                grade CHAR(1) NOT NULL DEFAULT '',
                reward_points INT UNSIGNED NOT NULL DEFAULT 0,
                xp INT UNSIGNED NOT NULL DEFAULT 0,
                flags VARCHAR(120) NOT NULL DEFAULT '',
                start_key CHAR(32) NULL,
                energy_charged TINYINT(1) NOT NULL DEFAULT 0,
                started_at DATETIME(3) NOT NULL,
                finished_at DATETIME(3) NULL,
                claimed_at DATETIME NULL,
                UNIQUE KEY uq_hfpr_uuid (run_uuid),
                UNIQUE KEY uq_hfpr_start (user_id, start_key),
                KEY idx_hfpr_user (user_id, status, claimed_at),
                KEY idx_hfpr_claimed (status, claimed_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            ["ALTER TABLE hf_pulse_runs ADD COLUMN chart_version TINYINT UNSIGNED NOT NULL DEFAULT 1", true],
            ["ALTER TABLE hf_pulse_runs ADD COLUMN rules_json TEXT NULL", true],
            ["ALTER TABLE hf_pulse_runs ADD COLUMN start_key CHAR(32) NULL AFTER flags", true],
            ["ALTER TABLE hf_pulse_runs ADD COLUMN energy_charged TINYINT(1) NOT NULL DEFAULT 0 AFTER start_key", true],
            ["ALTER TABLE hf_pulse_runs ADD UNIQUE KEY uq_hfpr_start (user_id, start_key)", true],
            ["CREATE TABLE IF NOT EXISTS hf_pulse_score_gifts (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                run_uuid CHAR(32) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                points TINYINT UNSIGNED NOT NULL,
                status ENUM('offered','claimed','declined') NOT NULL DEFAULT 'offered',
                created_at DATETIME(3) NOT NULL,
                resolved_at DATETIME(3) NULL,
                UNIQUE KEY uq_hfpsg_run (run_uuid),
                KEY idx_hfpsg_user (user_id, status, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            ["CREATE TABLE IF NOT EXISTS hf_pulse_profile (
                user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                xp INT UNSIGNED NOT NULL DEFAULT 0,
                level SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                runs INT UNSIGNED NOT NULL DEFAULT 0,
                best_score INT UNSIGNED NOT NULL DEFAULT 0,
                best_combo SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            ["CREATE TABLE IF NOT EXISTS hf_pulse_levels (
                level SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
                xp_required INT UNSIGNED NOT NULL DEFAULT 0,
                title VARCHAR(40) NOT NULL DEFAULT '',
                reward_points INT UNSIGNED NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            ["INSERT IGNORE INTO hf_pulse_levels(level,xp_required,title,reward_points) VALUES
                (1,0,'Listener',0),(2,100,'Tapper',50),(3,250,'Groover',100),(4,450,'Rhythm',150),(5,700,'Beatmaker',250),
                (6,1000,'Mixer',300),(7,1400,'Producer',400),(8,1900,'Headliner',500),(9,2500,'Legend',700),(10,3200,'Pulse Master',1000),
                (11,4000,'Encore',1000),(12,5000,'Platinum',1200),(13,6200,'Diamond',1400),(14,7600,'Icon',1700),(15,9200,'Hall of Fame',2000)", false],
            ["CREATE TABLE IF NOT EXISTS hf_pulse_invite_ladder (
                level SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
                reward_points INT UNSIGNED NOT NULL DEFAULT 0,
                reward_cash DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0,
                active TINYINT(1) NOT NULL DEFAULT 1
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            ["INSERT IGNORE INTO hf_pulse_invite_ladder(level,reward_points,reward_cash,active) VALUES (3,500,0,1),(5,1000,0,1),(10,3000,0,1)", false],
            ["CREATE TABLE IF NOT EXISTS hf_pulse_invite_rewards (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                inviter_user_id BIGINT UNSIGNED NOT NULL,
                friend_user_id BIGINT UNSIGNED NOT NULL,
                level SMALLINT UNSIGNED NOT NULL,
                reward_points INT UNSIGNED NOT NULL DEFAULT 0,
                reward_cash DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                seen_at DATETIME NULL,
                UNIQUE KEY uq_hfpir (inviter_user_id, friend_user_id, level),
                KEY idx_hfpir_inviter (inviter_user_id, seen_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            ["CREATE TABLE IF NOT EXISTS hf_pulse_rewards (
                board ENUM('weekly','monthly') NOT NULL,
                place TINYINT UNSIGNED NOT NULL,
                reward_type ENUM('points','cash','streak') NOT NULL DEFAULT 'points',
                reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
                cash_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
                min_score INT UNSIGNED NOT NULL DEFAULT 0,
                min_invites SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                active TINYINT(1) NOT NULL DEFAULT 1,
                PRIMARY KEY (board, place)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            ["INSERT IGNORE INTO hf_pulse_rewards(board,place,reward_type,reward_amount,cash_amount,min_score,min_invites,active) VALUES
                ('weekly',1,'points',6000,0,40000,0,1),('weekly',2,'points',4000,0,30000,0,1),('weekly',3,'points',2500,0,20000,0,1),
                ('weekly',4,'points',1000,0,10000,0,1),('weekly',5,'points',1000,0,10000,0,1),('weekly',6,'points',1000,0,10000,0,1),
                ('weekly',7,'points',1000,0,10000,0,1),('weekly',8,'points',1000,0,10000,0,1),('weekly',9,'points',1000,0,10000,0,1),
                ('weekly',10,'points',1000,0,10000,0,1),
                ('monthly',1,'points',15000,50,150000,3,1),('monthly',2,'points',10000,0,100000,2,1),('monthly',3,'points',6000,0,60000,1,1),
                ('monthly',4,'points',2000,0,30000,1,1),('monthly',5,'points',2000,0,30000,1,1),('monthly',6,'points',2000,0,30000,1,1),
                ('monthly',7,'points',2000,0,30000,1,1),('monthly',8,'points',2000,0,30000,1,1),('monthly',9,'points',2000,0,30000,1,1),
                ('monthly',10,'points',2000,0,30000,1,1)", false],
            ["CREATE TABLE IF NOT EXISTS hf_pulse_bot_counts (
                user_id BIGINT UNSIGNED NOT NULL,
                day DATE NOT NULL,
                board VARCHAR(8) NOT NULL DEFAULT 'solo',
                score INT UNSIGNED NOT NULL DEFAULT 0,
                runs INT UNSIGNED NOT NULL DEFAULT 0,
                invites INT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, day, board),
                KEY idx_hfpbc_day (day, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            ["CREATE TABLE IF NOT EXISTS hf_gift_offers (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                offer_uuid CHAR(32) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                points INT UNSIGNED NOT NULL DEFAULT 0,
                cash DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0,
                status ENUM('offered','claimed','declined','expired') NOT NULL DEFAULT 'offered',
                created_at DATETIME NOT NULL,
                resolved_at DATETIME NULL,
                UNIQUE KEY uq_hfgo_uuid (offer_uuid),
                KEY idx_hfgo_user (user_id, created_at),
                KEY idx_hfgo_status (status, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            /* v2 (2026-10-03): power-ups on a run, the weekly Friends board,
               and extra runs bought with an ad. */
            ["ALTER TABLE hf_pulse_runs ADD COLUMN boost TINYINT(1) NOT NULL DEFAULT 0 AFTER flags", false],
            ["ALTER TABLE hf_pulse_runs ADD COLUMN shield_ms INT NULL DEFAULT NULL AFTER boost", false],
            ["ALTER TABLE hf_pulse_runs ADD COLUMN base_points INT UNSIGNED NOT NULL DEFAULT 0 AFTER reward_points", false],
            /* v5 (2026-10-06): every collected run also pays Hearn Cash, frozen at finish. */
            ["ALTER TABLE hf_pulse_runs ADD COLUMN reward_cash DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0 AFTER base_points", false],
            ["ALTER TABLE hf_pulse_rewards MODIFY board ENUM('weekly','monthly','friends') NOT NULL", false],
            ["INSERT IGNORE INTO hf_pulse_rewards(board,place,reward_type,reward_amount,cash_amount,min_score,min_invites,active) VALUES
                ('friends',1,'points',20000,50,40000,0,1),('friends',2,'points',12000,25,30000,0,1),('friends',3,'points',8000,10,20000,0,1),
                ('friends',4,'points',3000,0,10000,0,1),('friends',5,'points',3000,0,10000,0,1),('friends',6,'points',3000,0,10000,0,1),
                ('friends',7,'points',3000,0,10000,0,1),('friends',8,'points',3000,0,10000,0,1),('friends',9,'points',3000,0,10000,0,1),
                ('friends',10,'points',3000,0,10000,0,1)", false],
            ["CREATE TABLE IF NOT EXISTS hf_pulse_extra (
                user_id BIGINT UNSIGNED NOT NULL,
                day DATE NOT NULL,
                granted SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, day)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],

            ["INSERT IGNORE INTO hf_beat_missions(mission_key,title,subtitle,metric,target,beats,award_mode,is_bonus,icon_key,goto_key,sort_order,active)
                VALUES('pulse_3','Play Pulse 3 times','Collect 3 finished 60-second runs','pulse',3,30,'per_unit',0,'pulse','pulse',5,0)", false],
            ["UPDATE hf_beat_missions SET active=0 WHERE mission_key='pulse_3'", false],
            ["INSERT INTO hf_task_definitions(scope,task_key,title,metric,target_value,reward_type,reward_amount,icon_key,sort_order,active)
                VALUES('season','pulse_20','Play Pulse 30x','pulse_runs',30,'points',0,'pulse',25,1)
                ON DUPLICATE KEY UPDATE title=VALUES(title),metric=VALUES(metric),target_value=VALUES(target_value),active=1", false],
        ];
    }

    /* ===================================================================== */
    /*  SETTINGS                                                              */
    /* ===================================================================== */

    public static function settings(): array
    {
        $s = hfSettings();
        $i = static fn(string $k, int $d, int $lo, int $hi): int => max($lo, min($hi, (int) ($s[$k] ?? $d)));
        $bpmMin = $i('pulse_bpm_min', 84, 72, 100);
        if ((int) ($s['pulse_bpm_min'] ?? 84) === 92 && (int) ($s['pulse_bpm_max'] ?? 100) === 124) $bpmMin = 84;
        // The reward a GRADE pays (points). S ≥ A ≥ B ≥ C ≥ D, always.
        $rw = [];
        $floor = 0;
        foreach (array_reverse(self::GRADES) as $g) {
            $def = ['S' => 45, 'A' => 35, 'B' => 26, 'C' => 18, 'D' => 10][$g];
            $rw[$g] = $floor = max($floor, $i('pulse_reward_' . strtolower($g), $def, 0, 100000));
        }
        $rw = array_reverse($rw, true);
        // Hearn Cash per collected run (2026-10-06): the lowest score earns the
        // minimum, a perfect run the maximum, in pesos (real, withdrawable money).
        $peso = static fn(string $k, float $d): float => round(max(0.0, min(1000.0, (float) ($s[$k] ?? $d))), 2);
        $cashMin = $peso('pulse_cash_min', 5.0);
        $cashMax = max($cashMin, $peso('pulse_cash_max', 10.0));
        return [
            'enabled'         => (int) ($s['pulse_enabled'] ?? 1) === 1,
            'duration'        => 60,
            'daily_runs'      => $i('pulse_daily_runs', 10, 0, 100),
            'rewards'         => $rw,
            'points_min'      => 20,
            'points_max'      => 50,
            // Hearn Cash v2 (2026-11-19): a round no longer pays pesos — it gives "+1 min" of running (claim()).
            'cash_enabled'    => (int) ($s['pulse_cash_enabled'] ?? 1) === 1 && !(class_exists('HearnRunService') && HearnRunService::on()),
            'cash_min'        => $cashMin,
            'cash_max'        => $cashMax,
            'bpm_min'         => $bpmMin,
            'bpm_max'         => max($bpmMin, $i('pulse_bpm_max', 100, 72, 100)),
            'xp'              => ['S' => $i('pulse_xp_s', 30, 0, 1000), 'A' => $i('pulse_xp_a', 24, 0, 1000), 'B' => $i('pulse_xp_b', 18, 0, 1000),
                                  'C' => $i('pulse_xp_c', 12, 0, 1000), 'D' => $i('pulse_xp_d', 8, 0, 1000)],
            // Power-ups (one rewarded ad each, once per run).
            'boost_enabled'   => (int) ($s['pulse_boost_enabled'] ?? 1) === 1,
            'boost_mult'      => $i('pulse_boost_mult', 2, 1, 5),
            'shield_enabled'  => (int) ($s['pulse_shield_enabled'] ?? 1) === 1,
            'shield_misses'   => $i('pulse_shield_misses', 5, 1, 50),
            // One more run per ad once today's runs are used.
            // Five extra ad-granted runs let the daily Play Pulse 15x mission
            // be completed with the standard ten runs plus this existing flow.
            'extra_runs'      => $i('pulse_extra_runs', 5, 0, 20),
            'weekly_enabled'  => (int) ($s['pulse_weekly_enabled'] ?? 1) === 1,
            'weekly_autopay'  => (int) ($s['pulse_weekly_autopay'] ?? 1) === 1,
            'friends_enabled' => (int) ($s['pulse_friends_enabled'] ?? 1) === 1,
            'friends_autopay' => (int) ($s['pulse_friends_autopay'] ?? 1) === 1,
            'friends_min_invites' => $i('pulse_friends_min_invites', 2, 1, 100),
            'invites_enabled' => (int) ($s['pulse_invites_enabled'] ?? 1) === 1,
        ];
    }

    /* ===================================================================== */
    /*  THE CHART — identical integer algorithm in pulse.js (pulseChart)        */
    /* ===================================================================== */

    /** Park–Miller "minimal standard": exact in PHP ints and in JS doubles. */
    private static function rng(int $seed): Closure
    {
        $state = $seed % self::MOD;
        if ($state <= 0) $state += self::MOD - 1;
        return static function () use (&$state): int {
            $state = ($state * 48271) % self::MOD;
            return $state;
        };
    }

    /**
     * Every note of one run: [time_ms, lane], time-ordered. New runs use
     * full beats and four lanes, with occasional rests. Version 1 retains
     * its original eighth-note grid and three-lane chords for in-flight runs.
     *
     * @return list<array{0:int,1:int}>
     */
    public static function chart(int $seed, int $bpm, int $durationMs, int $version = self::CHART_VERSION): array
    {
        $next = self::rng($seed);
        if ($version >= 2) {
            $bpm = max(72, min(100, $bpm));
            $notes = []; $last = -1; $previous = -1;
            for ($i = 0; ; $i++) {
                $t = 2800 + intdiv($i * 60000, $bpm);
                if ($t > $durationMs - 1500) break;
                // A full beat per note, with breathing space every eight beats.
                if ($i % 8 === 7 && $next() % 1000 < 350) continue;
                $lane = $next() % 4;
                if ($lane === $last && $last === $previous) $lane = ($lane + 1 + $next() % 3) % 4;
                $notes[] = [$t, $lane]; $previous = $last; $last = $lane;
            }
            return $notes;
        }
        $bpm = max(60, min(200, $bpm));
        $start = 2000;
        $end = max($start + 4000, $durationMs - 2000);
        $notes = [];
        $last = -1; $prev = -1;
        for ($i = 0; ; $i++) {
            $t = $start + intdiv($i * 30000, $bpm);
            if ($t > $end) break;
            $onBeat = $i % 2 === 0;
            if ($t < 12000)      { $p = $onBeat ? 700 : 0;    $chord = 0; }
            elseif ($t < 30000)  { $p = $onBeat ? 900 : 300;  $chord = 0; }
            elseif ($t < 45000)  { $p = $onBeat ? 1000 : 500; $chord = 0; }
            else                 { $p = $onBeat ? 1000 : 700; $chord = 150; }
            if ($p <= 0) continue;
            if ($next() % 1000 >= $p) continue;
            $lane = $next() % 3;
            if ($lane === $last && $last === $prev) $lane = ($lane + 1 + $next() % 2) % 3;
            $notes[] = [$t, $lane];
            if ($chord > 0 && $next() % 1000 < $chord) {
                $lane2 = ($lane + 1 + $next() % 2) % 3;
                $notes[] = [$t, $lane2];
            }
            $prev = $last; $last = $lane;
        }
        return $notes;
    }

    /** 3 perfect · 2 great · 1 good · 0 outside the window. */
    public static function judge(int $absDelta, int $version = self::CHART_VERSION): int
    {
        $window = $version >= 2 ? self::WINDOW : self::LEGACY_WINDOW;
        if ($absDelta <= $window['perfect']) return 3;
        if (isset($window['great']) && $absDelta <= $window['great']) return 2;
        if ($absDelta <= $window['good']) return 1;
        return 0;
    }

    /**
     * Score a run from its chart and the client's hit list [[note_index, delta_ms], …].
     * Everything the client could get wrong — or lie about — is dropped here.
     *
     * SHIELD: from $shieldMs on the song clock, the first $shieldMisses misses
     * do not break the combo — and on chart v2 each still scores as a GOOD (the
     * score has no combo factor, so a combo-only shield would buy nothing).
     * They still count as misses in the tally. pulse.js applies the same rule live.
     */
    public static function score(array $notes, array $hits, ?int $shieldMs = null, int $shieldMisses = 0, int $version = self::CHART_VERSION): array
    {
        $count = count($notes);
        $window = $version >= 2 ? self::WINDOW : self::LEGACY_WINDOW;
        $hitBy = [];
        foreach ($hits as $h) {
            if (!is_array($h) || count($h) < 2) continue;
            $idx = (int) $h[0];
            $delta = (int) round((float) $h[1]);
            if ($idx < 0 || $idx >= $count || isset($hitBy[$idx])) continue;
            if (abs($delta) > $window['good']) continue;
            $hitBy[$idx] = $delta;
            if (count($hitBy) >= $count) break;
        }
        $points = $version >= 2 ? [0, 65, 0, 100] : [0, 40, 70, 100];
        $units = 0;
        $combo = 0; $maxCombo = 0; $score = 0;
        $judged = [0, 0, 0, 0];
        $deltas = [];
        $shieldLeft = $shieldMs !== null ? max(0, $shieldMisses) : 0;
        $shielded = 0;
        $miss = static function (int $i) use (&$combo, &$shieldLeft, &$shielded, &$units, $shieldMs, $notes, $version, $points): void {
            if ($shieldLeft > 0 && $shieldMs !== null && (int) $notes[$i][0] >= $shieldMs) { $shieldLeft--; $shielded++; if ($version >= 2) $units += $points[1]; return; }
            $combo = 0;
        };
        for ($i = 0; $i < $count; $i++) {
            if (!array_key_exists($i, $hitBy)) { $miss($i); continue; }
            $j = self::judge(abs($hitBy[$i]), $version);
            if ($j === 0) { $miss($i); continue; }
            $judged[$j]++;
            $deltas[] = $hitBy[$i];
            $combo++;
            $maxCombo = max($maxCombo, $combo);
            $units += $points[$j];
            if ($version < 2) $score += intdiv($points[$j] * (100 + min($combo, 50)), 100);
        }
        $perfect = $judged[3]; $great = $judged[2]; $good = $judged[1];
        $hitCount = $perfect + $great + $good;
        if ($version >= 2) $score = $count > 0 ? intdiv(self::BASE_SCORE * $units, $count * 100) : 0;
        $accuracy = $count > 0 ? round($units / $count, 2) : 0.0;
        $grade = $accuracy >= 92 ? 'S' : ($accuracy >= 80 ? 'A' : ($accuracy >= 65 ? 'B' : ($accuracy >= 45 ? 'C' : 'D')));
        // Human timing has spread. A run that is nearly all PERFECT with almost
        // none is not a person; it keeps its points but never ranks.
        $flags = [];
        if ($version < 2 && $count >= 50 && $hitCount >= (int) floor($count * 0.97) && $perfect >= (int) floor($hitCount * 0.985)) $flags[] = 'flawless';
        if (count($deltas) >= 40) {
            $mean = array_sum($deltas) / count($deltas);
            $var = 0.0;
            foreach ($deltas as $d) $var += ($d - $mean) ** 2;
            $sd = sqrt($var / count($deltas));
            if ($sd < 7.0) $flags[] = 'robotic';
        }
        return [
            'notes' => $count, 'hits' => $hitCount, 'perfect' => $perfect, 'great' => $great, 'good' => $good,
            'miss' => $count - $hitCount, 'max_combo' => $maxCombo, 'score' => $score,
            'accuracy' => $accuracy, 'grade' => $grade, 'flags' => $flags, 'shielded' => $shielded,
        ];
    }

    /** The grade an accuracy earns (the same cut-offs score() uses). */
    public static function gradeFor(float $accuracy): string
    {
        return $accuracy >= 92 ? 'S' : ($accuracy >= 80 ? 'A' : ($accuracy >= 65 ? 'B' : ($accuracy >= 45 ? 'C' : 'D')));
    }

    /** Base points track the unboosted score; boost is applied once afterwards. */
    public static function rewardForScore(int $score): int
    {
        return 20 + (int) round(30 * max(0, min(self::BASE_SCORE, $score)) / self::BASE_SCORE);
    }

    /**
     * Hearn Cash for a run: the lowest score earns $min, a perfect run $max,
     * in a straight line between — the same curve the points follow, rounded
     * the same way. Whole-peso settings (the ₱5–₱10 default) pay WHOLE pesos,
     * because the app shows peso rewards in whole pesos and what a player sees
     * must be exactly what lands in the wallet; centavo settings keep centavos.
     * Boost doubles score and points, never this: a run pays at most $max
     * Hearn Cash (real, withdrawable money).
     */
    public static function cashForScore(int $score, float $min, float $max): float
    {
        if ($max <= 0) return 0.0;
        $min = max(0.0, min($min, $max));
        $exact = $min + ($max - $min) * max(0, min(self::BASE_SCORE, $score)) / self::BASE_SCORE;
        $whole = abs($min - round($min)) < 0.001 && abs($max - round($max)) < 0.001;
        return round($exact, $whole ? 0 : 2);
    }

    /** Legacy grade reward metadata, retained for existing version-1 clients. */
    public static function rewardLadder(?array $cfg = null): array
    {
        $cfg = $cfg ?? self::settings();
        $cut = ['S' => 92, 'A' => 80, 'B' => 65, 'C' => 45, 'D' => 0];
        $out = [];
        foreach (self::GRADES as $g) $out[] = ['grade' => $g, 'accuracy' => $cut[$g], 'points' => (int) $cfg['rewards'][$g], 'xp' => (int) $cfg['xp'][$g]];
        return $out;
    }

    /* ===================================================================== */
    /*  LEVELS                                                                */
    /* ===================================================================== */

    public static function levels(?PDO $db = null): array
    {
        static $cache = null;
        if ($cache !== null && PHP_SAPI !== 'cli') return $cache;
        $rows = [];
        if (hfHasDatabase()) {
            try {
                self::ensureSchema($db);
                $rows = ($db ?: getHearnifyDB())->query('SELECT level, xp_required, title, reward_points FROM hf_pulse_levels ORDER BY level')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) { $rows = []; }
        }
        if (!$rows) {
            foreach ([[1,0,'Listener',0],[2,100,'Tapper',50],[3,250,'Groover',100],[4,450,'Rhythm',150],[5,700,'Beatmaker',250],[6,1000,'Mixer',300],[7,1400,'Producer',400],[8,1900,'Headliner',500],[9,2500,'Legend',700],[10,3200,'Pulse Master',1000]] as [$l, $x, $t, $p]) {
                $rows[] = ['level' => $l, 'xp_required' => $x, 'title' => $t, 'reward_points' => $p];
            }
        }
        return $cache = array_map(static fn(array $r) => ['level' => (int) $r['level'], 'xp' => (int) $r['xp_required'],
            'title' => (string) $r['title'], 'reward_points' => (int) $r['reward_points']], $rows);
    }

    public static function levelFor(int $xp): array
    {
        $levels = self::levels();
        $cur = $levels[0] ?? ['level' => 1, 'xp' => 0, 'title' => 'Listener', 'reward_points' => 0];
        $next = null;
        foreach ($levels as $l) {
            if ($xp >= $l['xp']) $cur = $l;
            elseif ($next === null) $next = $l;
        }
        return ['level' => $cur['level'], 'title' => $cur['title'], 'xp' => $xp, 'floor' => $cur['xp'],
                'next' => $next ? $next['xp'] : null, 'next_title' => $next['title'] ?? null,
                'percent' => $next ? (int) floor(($xp - $cur['xp']) / max(1, $next['xp'] - $cur['xp']) * 100) : 100];
    }

    public static function profile(int $uid): array
    {
        $p = ['xp' => 0, 'runs' => 0, 'best_score' => 0, 'best_combo' => 0];
        if ($uid > 0 && hfHasDatabase()) {
            try {
                self::ensureSchema();
                $q = getHearnifyDB()->prepare('SELECT xp, runs, best_score, best_combo FROM hf_pulse_profile WHERE user_id = ?');
                $q->execute([$uid]);
                $p = array_map('intval', $q->fetch(PDO::FETCH_ASSOC) ?: $p);
            } catch (Throwable $e) {}
        }
        return $p + ['level' => self::levelFor((int) $p['xp'])];
    }

    /** A listener's Pulse level (rooms and the invite ladder ask). */
    public static function levelOf(int $uid): int
    {
        return (int) (self::profile($uid)['level']['level'] ?? 1);
    }

    /* ===================================================================== */
    /*  RUNS                                                                  */
    /* ===================================================================== */

    /** Completed Pulse runs today, whether their result was collected or skipped. */
    public static function completedToday(PDO $db, int $uid): int
    {
        $q = $db->prepare("SELECT COUNT(*) FROM hf_pulse_runs
                            WHERE user_id = ? AND (finished_at >= CURDATE()
                              OR (finished_at IS NULL AND status = 'claimed' AND claimed_at >= CURDATE()))");
        $q->execute([$uid]);
        return (int) $q->fetchColumn();
    }

    /** Extra runs bought with an ad today. */
    public static function extraToday(PDO $db, int $uid): int
    {
        try {
            $q = $db->prepare('SELECT granted FROM hf_pulse_extra WHERE user_id = ? AND day = CURDATE()');
            $q->execute([$uid]);
            return (int) ($q->fetchColumn() ?: 0);
        } catch (Throwable $e) { return 0; }
    }

    /** Today's run allowance: the daily runs plus the extra ones bought with ads. */
    public static function dailyMax(PDO $db, int $uid, ?array $cfg = null): int
    {
        $cfg = $cfg ?? self::settings();
        return $cfg['daily_runs'] + min($cfg['extra_runs'], self::extraToday($db, $uid));
    }

    public static function state(array $user): array
    {
        $cfg = self::settings();
        $uid = (int) ($user['id'] ?? 0);
        $out = ['enabled' => $cfg['enabled'] && hfHasDatabase(), 'duration' => $cfg['duration'], 'lanes' => self::LANES,
                'window' => self::WINDOW, 'daily' => ['used' => 0, 'max' => $cfg['daily_runs'], 'left' => $cfg['daily_runs']],
                // No reward range or ladder: the reward follows the score, and its caps are not shown to players.
                'xp' => $cfg['xp'],
                'powers' => ['boost' => $cfg['boost_enabled'], 'boost_mult' => $cfg['boost_mult'], 'shield' => $cfg['shield_enabled'], 'shield_misses' => $cfg['shield_misses']],
                'extra' => ['granted' => 0, 'max' => $cfg['extra_runs'], 'left' => $cfg['extra_runs']],
                'profile' => self::profile($uid), 'open_run' => null, 'levels' => self::levels(),
                'invite_ladder' => self::inviteLadder(), 'invite_rewards' => [],
                'energy' => ['energy' => 0, 'max' => EnergyService::max()]];
        if (!$out['enabled']) return $out;
        try {
            self::ensureSchema();
            $db = getHearnifyDB();
            $used = self::completedToday($db, $uid);
            $granted = min($cfg['extra_runs'], self::extraToday($db, $uid));
            $max = $cfg['daily_runs'] + $granted;
            $out['daily'] = ['used' => $used, 'max' => $max, 'left' => max(0, $max - $used), 'base' => $cfg['daily_runs']];
            $out['extra'] = ['granted' => $granted, 'max' => $cfg['extra_runs'], 'left' => max(0, $cfg['extra_runs'] - $granted)];
            // A finished run that was never collected (the app closed on the
            // results screen) can still be collected for 30 minutes.
            $q = $db->prepare("SELECT * FROM hf_pulse_runs WHERE user_id = ? AND status = 'finished'
                                 AND finished_at >= NOW() - INTERVAL 30 MINUTE ORDER BY id DESC LIMIT 1");
            $q->execute([$uid]);
            if ($r = $q->fetch(PDO::FETCH_ASSOC)) $out['open_run'] = self::present($r);
            $out['invite_rewards'] = self::inviteRewardsFor($uid);
            $out['energy'] = EnergyService::state($user);
        } catch (Throwable $e) {
            error_log('PulseService::state ' . $e->getMessage());
        }
        return $out;
    }

    /** The small slice the app's bootstrap carries (the home button, task cards). */
    public static function summary(array $user): array
    {
        $s = self::state($user);
        return ['enabled' => $s['enabled'], 'left' => $s['daily']['left'], 'max' => $s['daily']['max'],
                'extra_left' => $s['extra']['left'],
                'level' => $s['profile']['level']['level'] ?? 1, 'open_run' => (bool) $s['open_run']];
    }

    public static function start(array $user, int $clientChart = 1, string $requestId = ''): array
    {
        $version = $clientChart >= self::CHART_VERSION ? self::CHART_VERSION : 1;
        $cfg = self::settings();
        if (!$cfg['enabled']) throw new DomainException('PULSE_DISABLED');
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        self::ensureSchema();
        $db = getHearnifyDB();
        $uid = (int) $user['id'];
        $startKey = strtolower(trim($requestId));
        if (!preg_match('/^[a-f0-9]{32}$/', $startKey)) $startKey = bin2hex(random_bytes(16));
        $seed = random_int(1, self::MOD - 2);
        $bpm = random_int($cfg['bpm_min'], $cfg['bpm_max']);
        $uuid = bin2hex(random_bytes(16));
        $notes = count(self::chart($seed, $bpm, $cfg['duration'] * 1000, $version));
        // Frozen with the run: a settings change mid-run never changes what it pays.
        $rules = ['boost_mult' => $cfg['boost_mult'], 'shield_misses' => $cfg['shield_misses'],
                  'cash_min' => $cfg['cash_enabled'] ? $cfg['cash_min'] : 0.0, 'cash_max' => $cfg['cash_enabled'] ? $cfg['cash_max'] : 0.0];
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT id FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([$uid]);
            if (!$lock->fetchColumn()) throw new DomainException('PULSE_NO_RUN');

            // An exact retry of a start request reuses its run and its one energy charge.
            $retry = $db->prepare("SELECT * FROM hf_pulse_runs WHERE user_id = ? AND start_key = ? FOR UPDATE");
            $retry->execute([$uid, $startKey]);
            if ($existing = $retry->fetch(PDO::FETCH_ASSOC)) {
                if ((string) $existing['status'] !== 'playing') throw new DomainException('PULSE_START_USED');
                $db->commit();
                return self::startPayload($existing, $cfg) + ['energy' => EnergyService::state($user)];
            }

            // Keep one live run per listener. A second tab cannot silently
            // replace a paid run or charge energy a second time.
            $live = $db->prepare("SELECT id FROM hf_pulse_runs WHERE user_id = ? AND status = 'playing'
                                    AND started_at >= NOW(3) - INTERVAL 15 MINUTE LIMIT 1 FOR UPDATE");
            $live->execute([$uid]);
            if ($live->fetchColumn()) throw new DomainException('PULSE_RUN_IN_PROGRESS');
            $db->prepare("UPDATE hf_pulse_runs SET status = 'expired' WHERE user_id = ? AND status = 'playing'")->execute([$uid]);
            if (self::completedToday($db, $uid) >= self::dailyMax($db, $uid, $cfg)) throw new DomainException('PULSE_DAILY_LIMIT');

            // The energy charge and run row commit together. A failed insert
            // cannot take energy; an ad retry cannot spend it twice.
            EnergyService::spend($db, $uid, 1);
            $db->prepare("INSERT INTO hf_pulse_runs(run_uuid,user_id,seed,bpm,duration_sec,notes,chart_version,rules_json,status,start_key,energy_charged,started_at)
                          VALUES(?,?,?,?,?,?,?,?,'playing',?,1,NOW(3))")
               ->execute([$uuid, $uid, $seed, $bpm, $cfg['duration'], $notes, $version, json_encode($rules), $startKey]);
            $db->commit();
            $row = ['run_uuid' => $uuid, 'seed' => $seed, 'bpm' => $bpm, 'duration_sec' => $cfg['duration'],
                    'notes' => $notes, 'chart_version' => $version, 'rules_json' => json_encode($rules)];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $out = self::startPayload($row, $cfg);
        return $out + ['energy' => EnergyService::state($user)];
    }

    private static function startPayload(array $run, array $cfg): array
    {
        $version = (int) ($run['chart_version'] ?? self::CHART_VERSION);
        $rules = json_decode((string) ($run['rules_json'] ?? ''), true) ?: [];
        $seed = (int) $run['seed'];
        $bpm = (int) $run['bpm'];
        $duration = (int) ($run['duration_sec'] ?? $cfg['duration']);
        $notes = (int) ($run['notes'] ?? count(self::chart($seed, $bpm, $duration * 1000, $version)));
        $uuid = (string) $run['run_uuid'];
        $out = ['run_id' => $uuid, 'seed' => $seed, 'bpm' => $bpm, 'duration' => $duration, 'notes' => $notes,
                'lanes' => $version >= 2 ? self::LANES : 3, 'window' => $version >= 2 ? self::WINDOW : self::LEGACY_WINDOW, 'chart_version' => $version,
                'powers' => ['boost' => $cfg['boost_enabled'], 'boost_mult' => (int) ($rules['boost_mult'] ?? $cfg['boost_mult']), 'shield' => $cfg['shield_enabled'], 'shield_misses' => (int) ($rules['shield_misses'] ?? $cfg['shield_misses'])]];
        // The live score needs the scale; the old app needs its grade table. Neither is shown as a cap.
        return $out + ($version >= 2 ? ['score_unit' => self::BASE_SCORE, 'good_weight' => 65] : ['ladder' => self::rewardLadder($cfg)]);
    }

    public static function finish(array $user, string $runId, array $hits): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        if (!preg_match('/^[a-f0-9]{32}$/', $runId)) throw new DomainException('PULSE_NO_RUN');
        self::ensureSchema();
        $db = getHearnifyDB();
        $uid = (int) $user['id'];
        $q = $db->prepare("SELECT *, TIMESTAMPDIFF(MICROSECOND, started_at, NOW(3)) / 1000000 AS age FROM hf_pulse_runs WHERE run_uuid = ? AND user_id = ?");
        $q->execute([$runId, $uid]);
        $run = $q->fetch(PDO::FETCH_ASSOC);
        if (!$run) throw new DomainException('PULSE_NO_RUN');
        if ((string) $run['status'] === 'finished') return self::present($run) + ['state' => self::state($user), 'ladder' => self::rewardLadder()];
        if ((string) $run['status'] !== 'playing') throw new DomainException('PULSE_NO_RUN');
        $age = (float) $run['age'];
        $duration = (int) $run['duration_sec'];
        if ($age < $duration - 3) throw new DomainException('PULSE_TOO_EARLY');
        if ($age > 900) {
            $db->prepare("UPDATE hf_pulse_runs SET status = 'expired' WHERE id = ?")->execute([(int) $run['id']]);
            throw new DomainException('PULSE_EXPIRED');
        }
        $cfg = self::settings();
        $version = (int) ($run['chart_version'] ?? 1);
        $rules = json_decode((string) ($run['rules_json'] ?? ''), true) ?: [];
        $notes = self::chart((int) $run['seed'], (int) $run['bpm'], $duration * 1000, $version);
        $shieldMs = isset($run['shield_ms']) && $run['shield_ms'] !== null ? (int) $run['shield_ms'] : null;
        $r = self::score($notes, array_slice($hits, 0, 600), $shieldMs, (int) ($rules['shield_misses'] ?? $cfg['shield_misses']), $version);
        // New base rewards use normalized score; legacy rewards use their grade.
        $base = $version >= 2 ? self::rewardForScore($r['score']) : (int) ($cfg['rewards'][$r['grade']] ?? 0);
        $multiplier = (int) ($run['boost'] ?? 0) === 1 ? (int) ($rules['boost_mult'] ?? $cfg['boost_mult']) : 1;
        $points = $base * $multiplier;
        // Hearn Cash from the UNBOOSTED score (a v1 run: its accuracy on the same scale).
        // A run started before this existed carries no cash rules: today's settings apply.
        $cashMin = array_key_exists('cash_min', $rules) ? (float) $rules['cash_min'] : ($cfg['cash_enabled'] ? $cfg['cash_min'] : 0.0);
        $cashMax = array_key_exists('cash_max', $rules) ? (float) $rules['cash_max'] : ($cfg['cash_enabled'] ? $cfg['cash_max'] : 0.0);
        $cash = self::cashForScore($version >= 2 ? (int) $r['score'] : (int) round(self::BASE_SCORE * min(100.0, (float) $r['accuracy']) / 100), $cashMin, $cashMax);
        if ($version >= 2) $r['score'] *= $multiplier;
        $xp = (int) ($cfg['xp'][$r['grade']] ?? 0);
        $rankScore = $r['flags'] ? 0 : $r['score'];
        $u = $db->prepare("UPDATE hf_pulse_runs SET status = 'finished', finished_at = NOW(3), notes = ?, hits = ?, perfect = ?, great = ?, good = ?,
                               max_combo = ?, accuracy = ?, score = ?, rank_score = ?, grade = ?, reward_points = ?, base_points = ?, reward_cash = ?, xp = ?, flags = ?
                             WHERE id = ? AND status = 'playing'");
        $u->execute([$r['notes'], $r['hits'], $r['perfect'], $r['great'], $r['good'], $r['max_combo'], $r['accuracy'], $r['score'],
                     $rankScore, $r['grade'], $points, $base, $cash, $xp, implode(',', $r['flags']), (int) $run['id']]);
        $q->execute([$runId, $uid]);
        return self::present($q->fetch(PDO::FETCH_ASSOC) ?: $run) + ['state' => self::state($user), 'ladder' => self::rewardLadder($cfg)];
    }

    /** Open the once-per-run 1,000-score gift after the server verifies the live score. */
    public static function offerScoreGift(array $user, string $runId, array $hits): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        if (!preg_match('/^[a-f0-9]{32}$/', $runId)) throw new DomainException('PULSE_NO_RUN');
        self::ensureSchema();
        $db = getHearnifyDB();
        $uid = (int) $user['id'];
        $cfg = self::settings();
        $db->beginTransaction();
        try {
            $q = $db->prepare("SELECT *, TIMESTAMPDIFF(MICROSECOND, started_at, NOW(3)) / 1000000 AS age
                                 FROM hf_pulse_runs WHERE run_uuid = ? AND user_id = ? FOR UPDATE");
            $q->execute([$runId, $uid]);
            $run = $q->fetch(PDO::FETCH_ASSOC);
            if (!$run || $run['status'] !== 'playing' || (float) $run['age'] > 900) throw new DomainException('PULSE_NO_RUN');

            $q = $db->prepare('SELECT points, status FROM hf_pulse_score_gifts WHERE run_uuid = ? AND user_id = ? FOR UPDATE');
            $q->execute([$runId, $uid]);
            if ($gift = $q->fetch(PDO::FETCH_ASSOC)) {
                $db->commit();
                return ['offered' => $gift['status'] === 'offered', 'status' => (string) $gift['status'], 'points' => (int) $gift['points']];
            }

            $version = (int) ($run['chart_version'] ?? 1);
            $notes = self::chart((int) $run['seed'], (int) $run['bpm'], (int) $run['duration_sec'] * 1000, $version);
            $window = $version >= 2 ? self::WINDOW : self::LEGACY_WINDOW;
            $validHits = [];
            foreach (array_slice($hits, 0, 600) as $hit) {
                if (!is_array($hit) || count($hit) < 2) continue;
                $idx = (int) $hit[0];
                $delta = (int) round((float) $hit[1]);
                if (!isset($notes[$idx]) || abs($delta) > $window['good']) continue;
                // A note cannot count before its real timing window has reached the server.
                if ((int) $notes[$idx][0] + $delta > (float) $run['age'] * 1000 + 1000) continue;
                $validHits[] = [$idx, $delta];
            }
            $rules = json_decode((string) ($run['rules_json'] ?? ''), true) ?: [];
            // Match finish() exactly. Shielded misses score as GOOD on v2, so
            // omitting the server-recorded shield here could reject a valid
            // 1,000-score gift after the client had already reached the mark.
            $shieldMs = isset($run['shield_ms']) && $run['shield_ms'] !== null ? (int) $run['shield_ms'] : null;
            $live = self::score($notes, $validHits, $shieldMs,
                (int) ($rules['shield_misses'] ?? $cfg['shield_misses']), $version);
            $score = (int) $live['score'] * ((int) $run['boost'] === 1 ? (int) ($rules['boost_mult'] ?? 2) : 1);
            if ($score < 1000) throw new DomainException('PULSE_GIFT_LOCKED');

            $points = random_int(25, 40);
            $db->prepare("INSERT INTO hf_pulse_score_gifts(run_uuid,user_id,points,status,created_at) VALUES(?,?,?,'offered',NOW(3))")
               ->execute([$runId, $uid, $points]);
            $db->commit();
            return ['offered' => true, 'status' => 'offered', 'points' => $points];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public static function scoreGiftStatus(array $user, string $runId): ?array
    {
        if (!hfHasDatabase() || !preg_match('/^[a-f0-9]{32}$/', $runId)) return null;
        self::ensureSchema();
        $q = getHearnifyDB()->prepare('SELECT points, status FROM hf_pulse_score_gifts WHERE run_uuid = ? AND user_id = ?');
        $q->execute([$runId, (int) $user['id']]);
        $gift = $q->fetch(PDO::FETCH_ASSOC);
        return $gift ? ['points' => (int) $gift['points'], 'status' => (string) $gift['status']] : null;
    }

    /** Permanently decline this run's gift so it cannot be reopened or rerolled. */
    public static function declineScoreGift(array $user, string $runId): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        self::ensureSchema();
        $q = getHearnifyDB()->prepare("UPDATE hf_pulse_score_gifts SET status = 'declined', resolved_at = NOW(3)
                                        WHERE run_uuid = ? AND user_id = ? AND status = 'offered'");
        $q->execute([$runId, (int) $user['id']]);
        return ['declined' => true];
    }

    /** Claim the offered score gift after the ad gate has been consumed. */
    public static function claimScoreGift(array $user, string $runId): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        self::ensureSchema();
        $db = getHearnifyDB();
        $uid = (int) $user['id'];
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT id FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([$uid]);
            if (!$lock->fetchColumn()) throw new DomainException('PULSE_NO_RUN');
            $q = $db->prepare('SELECT * FROM hf_pulse_score_gifts WHERE run_uuid = ? AND user_id = ? FOR UPDATE');
            $q->execute([$runId, $uid]);
            $gift = $q->fetch(PDO::FETCH_ASSOC);
            if (!$gift) throw new DomainException('PULSE_GIFT_LOCKED');
            if ($gift['status'] === 'claimed') {
                throw new DomainException('PULSE_GIFT_ALREADY_CLAIMED');
            }
            if ($gift['status'] !== 'offered') throw new DomainException('PULSE_GIFT_LOCKED');
            $points = (int) $gift['points'];
            self::creditPoints($db, $uid, $points, 'pulse_milestone_gift', 'pulse-gift-' . $runId);
            $db->prepare("UPDATE hf_pulse_score_gifts SET status = 'claimed', resolved_at = NOW(3) WHERE id = ?")
               ->execute([(int) $gift['id']]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        $bal = $db->query('SELECT points_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
        $_SESSION['hf_user']['points'] = (int) $bal;
        return ['already_claimed' => false, 'points_awarded' => $points, 'balance' => (int) $bal];
    }

    /* ---- Power-ups: Boost (×reward) and Shield (combo keeper) ------------- */

    /** Checked BEFORE the ad: a power-up that cannot be used never costs one. */
    public static function assertPowerable(array $user, string $runId, string $power): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        if (!preg_match('/^[a-f0-9]{32}$/', $runId)) throw new DomainException('PULSE_NO_RUN');
        if (!in_array($power, ['boost', 'shield'], true)) throw new DomainException('PULSE_POWER_OFF');
        $cfg = self::settings();
        if (!$cfg[$power . '_enabled']) throw new DomainException('PULSE_POWER_OFF');
        self::ensureSchema();
        $q = getHearnifyDB()->prepare("SELECT *, TIMESTAMPDIFF(MICROSECOND, started_at, NOW(3)) / 1000 AS age_ms FROM hf_pulse_runs WHERE run_uuid = ? AND user_id = ?");
        $q->execute([$runId, (int) $user['id']]);
        $run = $q->fetch(PDO::FETCH_ASSOC);
        if (!$run || (string) $run['status'] !== 'playing' || (float) $run['age_ms'] > 900000) throw new DomainException('PULSE_NO_RUN');
        if ($power === 'boost' && (int) $run['boost'] === 1) throw new DomainException('PULSE_POWER_USED');
        if ($power === 'shield' && $run['shield_ms'] !== null) throw new DomainException('PULSE_POWER_USED');
        return $run;
    }

    /** Switch a power-up on for a live run. The caller has cleared the ad gate. */
    public static function power(array $user, string $runId, string $power, int $atMs): array
    {
        $run = self::assertPowerable($user, $runId, $power);
        $cfg = self::settings();
        $rules = json_decode((string) ($run['rules_json'] ?? ''), true) ?: [];
        $db = getHearnifyDB();
        if ($power === 'boost') {
            $db->prepare("UPDATE hf_pulse_runs SET boost = 1 WHERE id = ? AND status = 'playing' AND boost = 0")->execute([(int) $run['id']]);
        } else {
            // The song time the shield starts at. The client was paused for the
            // ad, so the server's clock is always at or past it.
            $at = max(0, min((int) $run['duration_sec'] * 1000, $atMs, (int) $run['age_ms']));
            $db->prepare("UPDATE hf_pulse_runs SET shield_ms = ? WHERE id = ? AND status = 'playing' AND shield_ms IS NULL")->execute([$at, (int) $run['id']]);
        }
        return ['power' => $power, 'active' => true, 'boost_mult' => (int) ($rules['boost_mult'] ?? $cfg['boost_mult']), 'shield_misses' => (int) ($rules['shield_misses'] ?? $cfg['shield_misses']),
                'shield_ms' => $power === 'shield' ? max(0, min((int) $run['duration_sec'] * 1000, $atMs, (int) $run['age_ms'])) : null];
    }

    /* ---- One more run, for one ad ------------------------------------------ */

    public static function assertExtra(array $user): void
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        $cfg = self::settings();
        if (!$cfg['enabled']) throw new DomainException('PULSE_DISABLED');
        self::ensureSchema();
        $db = getHearnifyDB();
        $uid = (int) $user['id'];
        if (self::completedToday($db, $uid) < self::dailyMax($db, $uid, $cfg)) throw new DomainException('PULSE_RUNS_LEFT');
        if (self::extraToday($db, $uid) >= $cfg['extra_runs']) throw new DomainException('PULSE_EXTRA_LIMIT');
    }

    public static function extraRun(array $user): array
    {
        self::assertExtra($user);
        $db = getHearnifyDB();
        $db->beginTransaction();
        try {
            $lock = $db->prepare('SELECT id FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([(int)$user['id']]);
            if (!$lock->fetchColumn()) throw new DomainException('PULSE_NO_RUN');
            self::assertExtra($user);
            $db->prepare('INSERT INTO hf_pulse_extra(user_id, day, granted, updated_at) VALUES(?, CURDATE(), 1, NOW())
                          ON DUPLICATE KEY UPDATE granted = granted + 1, updated_at = NOW()')->execute([(int) $user['id']]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['granted' => true, 'state' => self::state($user)];
    }

    /** Throws before the ad when a run could not be collected anyway. */
    public static function assertClaimable(array $user, string $runId): void
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        self::ensureSchema();
        $db = getHearnifyDB();
        $uid = (int) $user['id'];
        $q = $db->prepare("SELECT status FROM hf_pulse_runs WHERE run_uuid = ? AND user_id = ? AND finished_at >= NOW() - INTERVAL 30 MINUTE");
        $q->execute([$runId, $uid]);
        $st = (string) ($q->fetchColumn() ?: '');
        if ($st === 'claimed') throw new DomainException('PULSE_ALREADY_CLAIMED');
        if ($st !== 'finished') throw new DomainException('PULSE_NO_RUN');
        // A run already used its daily slot when it started. Never make a
        // finished reward unclaimable because its completion filled that slot.
    }

    /** Collect a finished run. The caller has cleared the ad gate. */
    public static function claim(array $user, string $runId): array
    {
        self::assertClaimable($user, $runId);
        $db = getHearnifyDB();
        $uid = (int) $user['id'];
        $levelUps = []; $inviteNotes = [];
        $db->beginTransaction();
        try {
            // Serialize balance/profile updates for multiple runs in separate tabs.
            $lock = $db->prepare('SELECT id FROM hf_users WHERE id = ? FOR UPDATE');
            $lock->execute([$uid]);
            if (!$lock->fetchColumn()) throw new DomainException('PULSE_NO_RUN');
            $q = $db->prepare("SELECT * FROM hf_pulse_runs WHERE run_uuid = ? AND user_id = ? AND status = 'finished' FOR UPDATE");
            $q->execute([$runId, $uid]);
            $run = $q->fetch(PDO::FETCH_ASSOC);
            if (!$run) throw new DomainException('PULSE_NO_RUN');
            $points = (int) $run['reward_points'];
            // Player's own slowdown (owner, 2026-11-20): after 10 ads of their day each round pays less — background only.
            if ($points > 0 && class_exists('HearnRunService')) {
                $points = max(1, (int) floor($points * HearnRunService::decay($db, $uid)));
            }
            if ($points > 0) self::creditPoints($db, $uid, $points, 'pulse_run', 'pulse-' . $runId);
            // Hearn Cash in the same transaction; the ledger reference is unique, so it pays once.
            $cash = round((float) ($run['reward_cash'] ?? 0), 2);
            $hcMinutes = 0;
            if (class_exists('HearnRunService') && HearnRunService::on()) {
                // Hearn Cash v2: the round becomes a claimable "+1 min" on the player's record (same ref = once).
                $hcMinutes = HearnRunService::minutesFor('pulse');
                if ($hcMinutes > 0 && !HearnRunService::grant($db, $uid, 'pulse', $hcMinutes, 'pulse-' . $runId)) $hcMinutes = 0;
                $cash = 0.0;
            } elseif ($cash > 0) self::creditCash($db, $uid, $cash, 'pulse_run', 'pulse-cash-' . $runId);
            $db->prepare("UPDATE hf_pulse_runs SET status = 'claimed', claimed_at = NOW() WHERE id = ?")->execute([(int) $run['id']]);

            // XP, level, bests.
            $db->prepare('INSERT INTO hf_pulse_profile(user_id, xp, level, runs, best_score, best_combo, updated_at) VALUES(?,0,1,0,0,0,NOW())
                          ON DUPLICATE KEY UPDATE user_id = user_id')->execute([$uid]);
            $p = $db->prepare('SELECT xp, level FROM hf_pulse_profile WHERE user_id = ? FOR UPDATE');
            $p->execute([$uid]);
            $prof = $p->fetch(PDO::FETCH_ASSOC) ?: ['xp' => 0, 'level' => 1];
            $oldLevel = self::levelFor((int) $prof['xp'])['level'];
            $newXp = (int) $prof['xp'] + (int) $run['xp'];
            $new = self::levelFor($newXp);
            $db->prepare('UPDATE hf_pulse_profile SET xp = ?, level = ?, runs = runs + 1, best_score = GREATEST(best_score, ?),
                              best_combo = GREATEST(best_combo, ?), updated_at = NOW() WHERE user_id = ?')
               ->execute([$newXp, $new['level'], (int) $run['score'], (int) $run['max_combo'], $uid]);
            if ($new['level'] > $oldLevel) {
                foreach (self::levels() as $l) {
                    if ($l['level'] <= $oldLevel || $l['level'] > $new['level']) continue;
                    if ($l['reward_points'] > 0) self::creditPoints($db, $uid, $l['reward_points'], 'pulse_level', 'pulse-level-' . $uid . '-' . $l['level']);
                    $levelUps[] = ['level' => $l['level'], 'title' => $l['title'], 'points' => $l['reward_points']];
                }
                $inviteNotes = self::payInviteLadder($db, $uid, $oldLevel, $new['level']);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($e instanceof PDOException && $e->getCode() === '23000') throw new DomainException('PULSE_ALREADY_CLAIMED');
            throw $e;
        }
        // A Pulse round can finish a stage of the listener's Hearn Cash request.
        if (class_exists('PayoutTaskService', false)) PayoutTaskService::touch($uid);
        $bal = $db->query('SELECT points_balance, cash_balance FROM hf_users WHERE id = ' . $uid)->fetch(PDO::FETCH_ASSOC) ?: [];
        $_SESSION['hf_user']['points'] = (int) ($bal['points_balance'] ?? 0);
        $_SESSION['hf_user']['cash_balance'] = (float) ($bal['cash_balance'] ?? 0);
        return ['points_awarded' => $points, 'cash_awarded' => $hcMinutes > 0 ? 0.0 : round((float) ($run['reward_cash'] ?? 0), 2), 'hc_minutes' => $hcMinutes, 'xp' => (int) $run['xp'], 'level_ups' => $levelUps,
                'boosted' => (int) ($run['boost'] ?? 0) === 1, 'grade' => (string) $run['grade'],
                'invite_paid' => count($inviteNotes), 'state' => self::state($user)];
    }

    /** Give up a finished run's reward (no ad); the completed run still counts for missions. */
    public static function skip(array $user, string $runId): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        self::ensureSchema();
        $db = getHearnifyDB();
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE hf_pulse_runs SET status = 'void' WHERE run_uuid = ? AND user_id = ? AND status IN ('finished','playing')")
               ->execute([$runId, (int) $user['id']]);
            $db->prepare("UPDATE hf_pulse_score_gifts SET status = 'declined', resolved_at = NOW(3)
                            WHERE run_uuid = ? AND user_id = ? AND status = 'offered'")
               ->execute([$runId, (int) $user['id']]);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['skipped' => true, 'state' => self::state($user)];
    }

    private static function present(array $r): array
    {
        $rules = json_decode((string) ($r['rules_json'] ?? ''), true) ?: [];
        return [
            'run_id' => (string) $r['run_uuid'], 'status' => (string) $r['status'],
            'notes' => (int) $r['notes'], 'hits' => (int) $r['hits'], 'perfect' => (int) $r['perfect'], 'great' => (int) $r['great'],
            'good' => (int) $r['good'], 'miss' => max(0, (int) $r['notes'] - (int) $r['hits']), 'max_combo' => (int) $r['max_combo'],
            'accuracy' => (float) $r['accuracy'], 'score' => (int) $r['score'], 'ranked' => (int) $r['rank_score'] > 0 || (int) $r['score'] === 0,
            'grade' => (string) $r['grade'], 'reward_points' => (int) $r['reward_points'],
            'base_points' => (int) ($r['base_points'] ?? 0) ?: (int) $r['reward_points'],
            'reward_cash' => round((float) ($r['reward_cash'] ?? 0), 2),
            'boost' => (int) ($r['boost'] ?? 0) === 1, 'shield' => isset($r['shield_ms']) && $r['shield_ms'] !== null,
            'boost_mult' => (int) ($rules['boost_mult'] ?? ((int) ($r['base_points'] ?? 0) > 0 ? intdiv((int) $r['reward_points'], (int) $r['base_points']) : 2)),
            'xp' => (int) $r['xp'],
        ];
    }

    /** Hearn Cash (pesos) with its ledger row; caller holds the transaction. */
    private static function creditCash(PDO $db, int $uid, float $amount, string $event, string $ref): void
    {
        $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$amount, $uid]);
        $q = $db->prepare('SELECT cash_balance FROM hf_users WHERE id = ?');
        $q->execute([$uid]);
        $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,?,?,NOW())")
           ->execute([$uid, $amount, (float) $q->fetchColumn(), $event, $ref]);
    }

    private static function creditPoints(PDO $db, int $uid, int $pts, string $event, string $ref): void
    {
        $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?')->execute([$pts, $uid]);
        $bal = (int) $db->query('SELECT points_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
        $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,?,?,NOW())")
           ->execute([$uid, $pts, $bal, $event, $ref]);
    }

    /* ===================================================================== */
    /*  INVITES — a friend reaches a Pulse level, the inviter is paid         */
    /* ===================================================================== */

    public static function inviteLadder(): array
    {
        if (!hfHasDatabase()) return [['level' => 3, 'points' => 500, 'cash' => 0.0]];
        try {
            self::ensureSchema();
            return array_map(static fn(array $r) => ['level' => (int) $r['level'], 'points' => (int) $r['reward_points'], 'cash' => (float) $r['reward_cash']],
                getHearnifyDB()->query('SELECT * FROM hf_pulse_invite_ladder WHERE active = 1 ORDER BY level')->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable $e) { return []; }
    }

    /** Pays the inviter of $uid for every ladder level crossed; inside the caller's transaction. */
    private static function payInviteLadder(PDO $db, int $uid, int $fromLevel, int $toLevel): array
    {
        if (!self::settings()['invites_enabled']) return [];
        $q = $db->prepare('SELECT inviter_user_id FROM hf_referrals WHERE invited_user_id = ? LIMIT 1');
        $q->execute([$uid]);
        $inviter = (int) ($q->fetchColumn() ?: 0);
        if ($inviter <= 0 || $inviter === $uid) return [];
        $paid = [];
        foreach (self::inviteLadder() as $rung) {
            if ($rung['level'] <= $fromLevel || $rung['level'] > $toLevel) continue;
            $ins = $db->prepare('INSERT IGNORE INTO hf_pulse_invite_rewards(inviter_user_id, friend_user_id, level, reward_points, reward_cash, created_at) VALUES(?,?,?,?,?,NOW())');
            $ins->execute([$inviter, $uid, $rung['level'], $rung['points'], $rung['cash']]);
            if ($ins->rowCount() !== 1) continue;
            $ref = 'pulse-invite-' . $inviter . '-' . $uid . '-' . $rung['level'];
            if ($rung['points'] > 0) self::creditPoints($db, $inviter, $rung['points'], 'pulse_invite', $ref);
            if ($rung['cash'] > 0 && class_exists('HearnRunService') && HearnRunService::on()) {
                // Hearn Cash v2 (owner, 2026-11-20): the inviter's cash prize is running minutes, never pesos.
                HearnRunService::rewardMinutes($db, $inviter, $ref . '-hc');
            } elseif ($rung['cash'] > 0) {
                $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$rung['cash'], $inviter]);
                $bal = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id = ' . $inviter)->fetchColumn();
                $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id) VALUES(?,'credit',?,?,'pulse_invite',?)")
                   ->execute([$inviter, $rung['cash'], $bal, $ref . '-cash']);
            }
            $paid[] = $rung;
        }
        return $paid;
    }

    /** Ladder rewards this inviter has earned: friends and the level each reached. */
    public static function inviteRewardsFor(int $inviter): array
    {
        if ($inviter <= 0 || !hfHasDatabase()) return [];
        try {
            $q = getHearnifyDB()->prepare('SELECT r.level, r.reward_points, r.reward_cash, r.created_at, r.seen_at, u.username, u.first_name
                                             FROM hf_pulse_invite_rewards r LEFT JOIN hf_users u ON u.id = r.friend_user_id
                                            WHERE r.inviter_user_id = ? ORDER BY r.id DESC LIMIT 20');
            $q->execute([$inviter]);
            require_once dirname(__DIR__, 2) . '/shared/public-names.php';
            return array_map(static fn(array $r) => ['level' => (int) $r['level'], 'points' => (int) $r['reward_points'], 'cash' => (float) $r['reward_cash'],
                'friend' => waizPublicRowName($r, false, 'Friend'), 'at' => (string) $r['created_at'], 'new' => $r['seen_at'] === null],
                $q->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable $e) { return []; }
    }

    /** The invite screen's Pulse row: friends who play Pulse and their levels. */
    public static function friendLevels(int $inviter): array
    {
        if ($inviter <= 0 || !hfHasDatabase()) return [];
        try {
            self::ensureSchema();
            $q = getHearnifyDB()->prepare('SELECT u.username, u.first_name, u.photo_url, COALESCE(p.xp,0) xp
                                             FROM hf_referrals r JOIN hf_users u ON u.id = r.invited_user_id
                                             LEFT JOIN hf_pulse_profile p ON p.user_id = r.invited_user_id
                                            WHERE r.inviter_user_id = ? ORDER BY COALESCE(p.xp,0) DESC LIMIT 30');
            $q->execute([$inviter]);
            require_once dirname(__DIR__, 2) . '/shared/public-names.php';
            return array_map(static fn(array $r) => ['name' => waizPublicRowName($r, false, 'Friend'), 'avatar' => $r['photo_url'] ?: null,
                'level' => self::levelFor((int) $r['xp'])['level']], $q->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable $e) { return []; }
    }

    /* ===================================================================== */
    /*  TASK METRICS                                                          */
    /* ===================================================================== */

    /** Finished runs in [start, end), including runs whose reward was skipped. */
    public static function runsBetween(PDO $db, int $uid, string $start, string $end): int
    {
        try {
            self::ensureSchema($db);
            $q = $db->prepare("SELECT COUNT(*) FROM hf_pulse_runs WHERE user_id = ?
                                AND ((finished_at >= ? AND finished_at < ?)
                                  OR (finished_at IS NULL AND status = 'claimed' AND claimed_at >= ? AND claimed_at < ?))");
            $q->execute([$uid, $start, $end, $start, $end]);
            return (int) $q->fetchColumn();
        } catch (Throwable $e) { return 0; }
    }

    public static function runsToday(PDO $db, int $uid): int
    {
        try { self::ensureSchema($db); return self::completedToday($db, $uid); } catch (Throwable $e) { return 0; }
    }

    /* ===================================================================== */
    /*  PULSE RANKINGS — weekly SOLO (open to all) and weekly FRIENDS         */
    /*  (needs friends invited this week). Both rank the weekly SCORE.        */
    /* ===================================================================== */

    /** 'weekly' = Solo, 'friends' = Friends. 'monthly' is retired (old results only). */
    public const BOARD_KEY = ['weekly' => 'pulsew', 'friends' => 'pulsef', 'monthly' => 'pulsem'];

    private static function boardOf(string $board): string
    {
        return in_array($board, ['friends', 'monthly'], true) ? $board : 'weekly';
    }

    public static function period(string $board, ?DateTimeImmutable $at = null): array
    {
        $board = self::boardOf($board);
        $p = $board === 'monthly' ? RankingService::month($at) : RankingService::week($at);
        $p['board'] = self::BOARD_KEY[$board];
        return $p;
    }

    /** Does hf_user_autobot carry the per-bot board choice yet? */
    private static function botBoardColumn(PDO $db): bool
    {
        static $has = null;
        if ($has !== null) return $has;
        try {
            $has = (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()
                                      AND TABLE_NAME = 'hf_user_autobot' AND COLUMN_NAME = 'pulse_board'")->fetchColumn() === 1;
        } catch (Throwable $e) { $has = false; }
        return $has;
    }

    /** Qualified friends each player invited inside [start, end): [user_id => count]. */
    public static function invitesMap(PDO $db, string $start, string $end): array
    {
        $q = $db->prepare('SELECT inviter_user_id, COUNT(*) FROM hf_referrals
                            WHERE qualified_at IS NOT NULL AND created_at >= ? AND created_at < ? AND qualified_at < ?
                            GROUP BY inviter_user_id');
        $to = RankingService::toDb($end);
        $q->execute([RankingService::toDb($start), $to, $to]);
        return array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
    }

    /**
     * Everyone with Pulse score in [start, end), best first — real players' claimed runs only.
     * Managed (dummy) accounts and Auto Bot drips were removed from the boards on 2026-10-21, so
     * every displayed position, and every prize, belongs to a real player. On the FRIENDS board a
     * player appears only with enough qualified friends invited this week.
     */
    public static function standings(PDO $db, string $start, string $end, string $board = 'weekly'): array
    {
        self::ensureSchema($db);
        $board = self::boardOf($board);
        $from = RankingService::toDb($start); $to = RankingService::toDb($end);
        $botBoard = $board === 'friends' ? 'friends' : 'solo';
        $st = $db->prepare("SELECT x.user_id, SUM(x.score) score, SUM(x.runs) runs, MAX(x.last_at) last_at, MAX(x.bot) bot, SUM(x.invites) bot_invites,
                                   u.username, u.first_name, u.photo_url, u.is_dummy
                              FROM (SELECT user_id, SUM(rank_score) score, COUNT(*) runs, MAX(claimed_at) last_at, 0 bot, 0 invites
                                      FROM hf_pulse_runs WHERE status = 'claimed' AND claimed_at >= ? AND claimed_at < ? GROUP BY user_id) x
                              JOIN hf_users u ON u.id = x.user_id AND u.status = 'active' AND COALESCE(u.is_dummy, 0) = 0
                             GROUP BY x.user_id, u.username, u.first_name, u.photo_url, u.is_dummy
                            HAVING score > 0
                             ORDER BY score DESC, last_at ASC, x.user_id ASC");
        // Bot day keys are Manila dates, not ledger wall time. Converting a
        // Monday midnight to UTC would incorrectly select Sunday through Saturday.
        unset($botBoard);
        $st->execute([$from, $to]);
        require_once dirname(__DIR__, 2) . '/shared/public-names.php';
        $rows = array_map(static fn(array $r) => ['user_id' => (int) $r['user_id'], 'name' => waizPublicRowName($r, false, 'Player'),
            'avatar' => $r['photo_url'] ?: null, 'score' => (int) $r['score'], 'runs' => (int) $r['runs'], 'last_at' => (string) $r['last_at'],
            'bot' => (int) $r['bot'] === 1 || (int) $r['is_dummy'] >= 1, 'invites' => (int) $r['bot_invites']], $st->fetchAll(PDO::FETCH_ASSOC) ?: []);
        if ($board !== 'friends') return $rows;
        $need = self::settings()['friends_min_invites'];
        $inv = self::invitesMap($db, $start, $end);
        $out = [];
        foreach ($rows as $r) {
            // A bot shows its dripped friends; it qualifies by the same rule as a person.
            $r['invites'] = ($r['bot'] ? $r['invites'] : 0) + (int) ($inv[$r['user_id']] ?? 0);
            if ($r['invites'] >= $need) $out[] = $r;
        }
        return $out;
    }

    public static function rewards(string $board,bool $calculated=true): array
    {
        if (!hfHasDatabase()) return [];
        try {
            self::ensureSchema();
            // Safe default rewards, applied once on upload (owner, 2026-11-24): shared/reward-defaults.php.
            require_once dirname(__DIR__, 2) . '/shared/reward-defaults.php';
            waizRewardDefaultsHearnify(getHearnifyDB());
            $q = getHearnifyDB()->prepare('SELECT * FROM hf_pulse_rewards WHERE board = ? ORDER BY place');
            $q->execute([self::boardOf($board)]);
            $rows=array_map(static fn(array $r) => ['place' => (int) $r['place'], 'type' => (string) $r['reward_type'],
                'amount' => (float) $r['reward_amount'], 'cash' => (float) $r['cash_amount'], 'min_score' => (int) $r['min_score'],
                'min_invites' => (int) $r['min_invites'], 'active' => (int) $r['active']], $q->fetchAll(PDO::FETCH_ASSOC) ?: []);
            return $calculated?self::prizeSchedule($rows):$rows;
        } catch (Throwable $e) { return []; }
    }

    /** Only Points decrease by rank; cash, streak and other configured rewards stay exact. */
    public static function prizeSchedule(array $rows): array
    {
        require_once dirname(__DIR__,2).'/shared/rank-split.php';
        $points=[];
        foreach($rows as $row)if($row['active']&&$row['type']==='points'&&($row['amount']>0||$row['cash']>0))$points[(int)$row['place']]=$row;
        $points=waizRankPrizeLadder($points,['amount'=>1]);
        foreach($rows as &$row)if(isset($points[(int)$row['place']]))$row['amount']=$points[(int)$row['place']]['amount'];unset($row);
        return $rows;
    }

    public static function validatePrizeSchedule(array $rows): void
    {
        require_once dirname(__DIR__,2).'/shared/rank-split.php';
        $points=[];$calculated=array_column(self::prizeSchedule($rows),null,'place');
        foreach($rows as $row)if($row['active']&&$row['type']==='points'&&($row['amount']>0||$row['cash']>0))$points[]=$calculated[(int)$row['place']];
        if(array_sum(array_column($points,'amount'))>0)waizRankAssertDistinct($points,['amount'=>1]);
    }

    /** Qualified friends a player invited inside [start, end) — the Friends requirement. */
    public static function invitesBetween(PDO $db, int $uid, string $start, string $end): int
    {
        $to = RankingService::toDb($end);
        $q = $db->prepare('SELECT COUNT(*) FROM hf_referrals WHERE inviter_user_id = ? AND qualified_at IS NOT NULL AND created_at >= ? AND created_at < ? AND qualified_at < ?');
        $q->execute([$uid, RankingService::toDb($start), $to, $to]);
        return (int) $q->fetchColumn();
    }

    /** A player's own Pulse score in [start, end) (ranked runs only). */
    private static function myScore(PDO $db, int $uid, string $start, string $end): array
    {
        $q = $db->prepare("SELECT COALESCE(SUM(rank_score),0), COUNT(*) FROM hf_pulse_runs WHERE user_id = ? AND status = 'claimed' AND claimed_at >= ? AND claimed_at < ?");
        $q->execute([$uid, RankingService::toDb($start), RankingService::toDb($end)]);
        [$s, $n] = $q->fetch(PDO::FETCH_NUM) ?: [0, 0];
        return ['score' => (int) $s, 'runs' => (int) $n];
    }

    /** First-place prize of a board (the tab chips). */
    private static function firstPrize(string $board): ?array
    {
        foreach (self::rewards($board) as $r) {
            if ($r['place'] === 1 && $r['active'] && ($r['amount'] > 0 || $r['cash'] > 0)) return ['type' => $r['type'], 'amount' => $r['amount'], 'cash' => $r['cash']];
        }
        return null;
    }

    /** One board as the app draws it. $which: 'solo' | 'friends'. */
    public static function board(array $user, string $which): array
    {
        $b = $which === 'friends' ? 'friends' : 'weekly';
        $cfg = self::settings();
        $p = self::period($b);
        $uid = (int) ($user['id'] ?? 0);
        $out = ['board' => $b === 'friends' ? 'pulse_friends' : 'pulse_solo', 'kind' => $b === 'friends' ? 'friends' : 'solo',
                'enabled' => $cfg['enabled'] && ($b === 'friends' ? $cfg['friends_enabled'] : $cfg['weekly_enabled']),
                'period' => $p, 'rows' => [], 'participants' => 0,
                'me' => ['rank' => 0, 'name' => hfDisplayName($user), 'avatar' => $user['photo_url'] ?? null, 'score' => 0, 'runs' => 0, 'you' => true],
                'rewards' => array_values(array_filter(self::rewards($b), static fn($r) => $r['active'] && ($r['amount'] > 0 || $r['cash'] > 0))),
                'min_invites' => $b === 'friends' ? $cfg['friends_min_invites'] : 0, 'invites' => 0, 'qualified' => $b !== 'friends',
                'tabs' => ['solo' => ['first' => self::firstPrize('weekly'), 'enabled' => $cfg['weekly_enabled']],
                           'friends' => ['first' => self::firstPrize('friends'), 'enabled' => $cfg['friends_enabled'], 'min_invites' => $cfg['friends_min_invites']]],
                'champions' => [], 'prizes' => []];
        if (!hfHasDatabase()) return $out;
        RankingService::settleDue();
        $db = getHearnifyDB();
        $entries = self::standings($db, $p['start_at'], $p['end_at'], $b);
        $pool = $b === 'weekly' ? self::adPool($db, $p) : null;
        require_once dirname(__DIR__, 2) . '/shared/rank-split.php';
        $shares = $pool && $pool['enabled'] ? waizRankShares((int) $pool['points'], count($entries), (int) $pool['places']) : [];
        $cashShares = $pool && $pool['enabled']
            ? waizRankShares(max(0, (int) round((float) ($pool['cash_pool_php'] ?? 0) * 100)), count($entries), (int) $pool['places'])
            : [];
        $cashShares = array_map(static fn($v) => round($v / 100, 2), $cashShares);
        $out['ad_pool'] = $pool ? $pool + ['first' => (int) ($shares[0] ?? 0), 'cash_first_php' => (float) ($cashShares[0] ?? 0),
            'cash_shares_php' => array_slice($cashShares, 0, RankingService::CUTOFF)] : null;
        if ($out['ad_pool']) {
            require_once dirname(__DIR__, 2) . '/shared/ranking-ad-cooldown.php';
            $out['ad_pool'] += waizRankingAdState($db, 'hearnify', $uid);
            if (!empty($out['ad_pool']['enabled']) && $uid > 0) $out['ad_pool']['next_each'] = self::adPointsForNext($db, $uid);
        }
        $out['friends_retired'] = self::friendsRetiredAt() > 0;
        $above = null;
        $rewardMap = array_column($out['rewards'], null, 'place');
        foreach ($entries as $i => $e) {
            $rank = $i + 1;
            $mine = $e['user_id'] === $uid;
            $row = ['rank' => $rank, 'name' => $mine ? hfDisplayName($user) : $e['name'], 'avatar' => $e['avatar'], 'score' => $e['score'], 'runs' => $e['runs'], 'you' => $mine,
                    'prize_rank' => $rank, 'reward_rank' => $rank, 'invites' => (int)($e['invites'] ?? 0), 'bonus' => (int) ($shares[$i] ?? 0),
                    'cash_bonus_php' => (float) ($cashShares[$i] ?? 0)];
            $row['display_reward'] = $rewardMap[$rank] ?? null;
            if ($rank <= RankingService::CUTOFF) $out['rows'][] = $row;
            if ($mine) {
                if ($above) { $row['gap'] = $above['score'] - $e['score'] + 1; $row['next_name'] = $above['name']; }
                $out['me'] = $row;
            }
            $above = $e;
        }
        $out['participants'] = count($entries);
        if ($b === 'friends') {
            $out['invites'] = $out['me']['rank'] ? $out['me']['invites'] : self::invitesBetween($db, $uid, $p['start_at'], $p['end_at']);
            $out['qualified'] = $out['invites'] >= $cfg['friends_min_invites'];
        }
        // Not on this board yet (no runs, or not enough friends): still show
        // their own score, and where it WOULD place them.
        if (!$out['me']['rank']) {
            $mine = self::myScore($db, $uid, $p['start_at'], $p['end_at']);
            $out['me']['score'] = $mine['score']; $out['me']['runs'] = $mine['runs'];
            $would = 1;
            foreach ($entries as $e) if ($e['score'] >= $mine['score'] && $e['user_id'] !== $uid) $would++;
            $out['me']['would_rank'] = $mine['score'] > 0 ? $would : 0;
        }
        $prev = self::period($b, (new DateTimeImmutable($p['start_at'], new DateTimeZone('Asia/Manila')))->modify('-1 day'));
        $out['champions'] = self::champions($db, $prev['board'], $prev['key']);
        $out['last_week_winners'] = self::lastWeekWinners($db, $prev['board'], $prev['key'], (string) ($prev['label'] ?? $prev['key']));
        $out['prizes'] = RankingService::unseenPrizes($uid);
        return $out;
    }

    /** Every actual prize recipient from the previous settled Pulse period. */
    private static function lastWeekWinners(PDO $db, string $board, string $key, string $label): array
    {
        $out = ['period' => $label, 'available' => false, 'rows' => []];
        try {
            $q = $db->prepare("SELECT standings_json FROM hf_rank_periods WHERE board = ? AND period_key = ? AND status = 'settled'");
            $q->execute([$board, $key]);
            $snapshot = $q->fetchColumn();
            if (!is_string($snapshot) || $snapshot === '') return $out;
            $standings = json_decode($snapshot, true);
            if (!is_array($standings)) return $out;
            $out['available'] = true;

            $q = $db->prepare('SELECT user_id, rank_position, score_a, score_b, reward_type, reward_amount, cash_amount, bonus_points, status
                                  FROM hf_rank_payouts WHERE board = ? AND period_key = ?');
            $q->execute([$board, $key]);
            $payouts = array_column($q->fetchAll(PDO::FETCH_ASSOC) ?: [], null, 'user_id');
            require_once dirname(__DIR__, 2) . '/shared/public-names.php';
            foreach ($standings as $entry) {
                $uid = (int) ($entry['uid'] ?? 0);
                $payout = $payouts[$uid] ?? null;
                $saved = (array) ($entry['prize'] ?? []);
                $prize = $payout ? [
                    'type' => (string) $payout['reward_type'], 'amount' => (float) $payout['reward_amount'],
                    'cash' => (float) $payout['cash_amount'], 'bonus' => (int) $payout['bonus_points'],
                ] : [
                    'type' => (string) ($saved['type'] ?? 'points'), 'amount' => (float) ($saved['amount'] ?? 0),
                    'cash' => (float) ($saved['cash'] ?? 0), 'bonus' => (int) ($entry['bonus'] ?? 0),
                ];
                if ((float) $prize['amount'] <= 0 && (float) $prize['cash'] <= 0 && (int) $prize['bonus'] <= 0) continue;
                $out['rows'][] = [
                    'rank' => (int) ($entry['rank'] ?? $payout['rank_position'] ?? 0),
                    'name' => waizMaskPublicName((string) ($entry['name'] ?? '')),
                    'avatar' => $entry['avatar'] ?? null,
                    'score' => (int) ($entry['score'] ?? 0),
                    'prize' => $prize,
                    // Frozen payout_status is intent only; a missing payout row
                    // must never be shown as an already credited reward.
                    'status' => (string) ($payout['status'] ?? 'pending'),
                ];
            }
        } catch (Throwable $e) {
            return ['period' => $label, 'available' => false, 'rows' => []];
        }
        return $out;
    }

    private static function champions(PDO $db, string $board, string $key): array
    {
        try {
            $q = $db->prepare("SELECT standings_json FROM hf_rank_periods WHERE board = ? AND period_key = ? AND status = 'settled'");
            $q->execute([$board, $key]);
            $rows = json_decode((string) ($q->fetchColumn() ?: '[]'), true) ?: [];
            require_once dirname(__DIR__, 2) . '/shared/public-names.php';
            $pay = $db->prepare('SELECT user_id,reward_type,reward_amount,cash_amount,bonus_points FROM hf_rank_payouts WHERE board=? AND period_key=?');
            $pay->execute([$board, $key]);
            $paid = [];
            foreach ($pay->fetchAll(PDO::FETCH_ASSOC) ?: [] as $p) $paid[(int) $p['user_id']] = ['type'=>(string)$p['reward_type'],'amount'=>(float)$p['reward_amount'],'cash'=>(float)$p['cash_amount'],'bonus'=>(int)$p['bonus_points']];
            $rewards = array_column(self::rewards($board === 'pulsef' ? 'friends' : 'weekly'), null, 'place');
            return array_map(static function($r) use ($paid, $rewards): array {
                // New snapshots retain the exact prize at settlement. Older
                // snapshots use their recorded payout before current settings.
                $prize = $paid[(int)($r['uid']??0)] ?? (array_key_exists('prize', $r) ? $r['prize'] : ($rewards[(int)$r['rank']] ?? null));
                if ($prize && isset($prize['active']) && !$prize['active']) $prize = null;
                if($prize&&!array_key_exists('bonus',$prize))$prize['bonus']=(int)($r['bonus']??0);
                return ['rank'=>(int)$r['rank'],'name'=>waizMaskPublicName((string)$r['name']),
                    'avatar'=>$r['avatar']??null,'score'=>(int)($r['score']??0),'prize'=>$prize];
            }, array_slice($rows, 0, 3));
        } catch (Throwable $e) { return []; }
    }

    /** Settle every closed Pulse week since launch (called from RankingService::settleDue). */
    public static function settleDue(PDO $db): void
    {
        self::ensureSchema($db);
        $cfg = self::settings();
        if (!$cfg['enabled']) return;
        // A missing launch mark must never stop every week from settling (it used to fall back to "now").
        $launch = strtotime((string) (hfSettings()['pulse_launch_at'] ?? '')) ?: 0;
        $retired = self::friendsRetiredAt();
        $tz = new DateTimeZone('Asia/Manila');
        foreach (['weekly', 'friends'] as $board) {
            // The Friends board is retired: weeks that ended before the retirement still settle and pay.
            if ($board === 'friends' ? (!$cfg['friends_enabled'] && !$retired) : !$cfg['weekly_enabled']) continue;
            $cur = self::period($board);
            $due = [];
            for ($i = 1; $i <= 8; $i++) {
                $at = (new DateTimeImmutable($cur['start_at'], $tz))->modify("-{$i} weeks")->modify('+1 day');
                $p = self::period($board, $at);
                $endTs = (new DateTimeImmutable($p['end_at'], $tz))->getTimestamp();
                if ($endTs <= $launch) break;
                if ($board === 'friends' && $retired && $endTs > $retired) continue;
                $due[$p['key']] = $p;
            }
            if (!$due) continue;
            $marks = implode(',', array_fill(0, count($due), '?'));
            $q = $db->prepare("SELECT period_key FROM hf_rank_periods WHERE board = ? AND status = 'settled' AND period_key IN ({$marks})");
            $q->execute(array_merge([self::BOARD_KEY[$board]], array_keys($due)));
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $k) unset($due[$k]);
            foreach (array_reverse($due) as $p) {
                // One broken week never blocks the others.
                try { self::settle($db, $board, $p); }
                catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log("Pulse settle {$board} {$p['key']}: " . $e->getMessage()); }
            }
        }
    }

    public static function settle(PDO $db, string $board, array $p): void
    {
        $board = self::boardOf($board);
        if (new DateTimeImmutable($p['end_at'], new DateTimeZone('Asia/Manila')) > new DateTimeImmutable('now')) {
            throw new DomainException('This ranking period has not closed.');
        }
        // Pulse standings exclude dummy accounts, so pending automation cannot
        // delay real listener payouts beyond the Monday Manila boundary.
        if (!RankingService::claimPeriod($db, $p)) return;
        $q = $db->prepare('SELECT standings_json,participants FROM hf_rank_periods WHERE board=? AND period_key=?');
        $q->execute([$p['board'], $p['key']]);
        $period = $q->fetch(PDO::FETCH_ASSOC);
        $standings = json_decode((string)($period['standings_json'] ?? ''), true);
        $participants = (int)($period['participants'] ?? 0);
        if (!is_array($standings)) {
            $entries = self::standings($db, $p['start_at'], $p['end_at'], $board);
            $participants = count($entries);
            // Split the existing ad-funded budget evenly between Points and Hearn Cash.
            // Both portions use the same confirmed ads and descending 30% / 70% rank shares.
            $pool = $board === 'weekly' ? self::adPool($db, $p) : ['ads' => 0, 'points' => 0, 'cash_pool_php' => 0.0, 'places' => 0];
            require_once dirname(__DIR__, 2) . '/shared/rank-split.php';
            $shares = waizRankShares((int) $pool['points'], $participants, (int) $pool['places']);
            $cashShares = waizRankShares(max(0, (int) round((float) ($pool['cash_pool_php'] ?? 0) * 100)), $participants, (int) $pool['places']);
            $rewards = [];
            foreach (self::rewards($board) as $r) if ($r['active']) $rewards[$r['place']] = $r;
            $cfg = self::settings();
            $autopay = $board === 'friends' ? $cfg['friends_autopay'] : $cfg['weekly_autopay'];
            $standings = [];
            foreach ($entries as $i => $e) {
                $rank = $i + 1;
                $r = $rewards[$rank] ?? null;
                if ($r && $r['amount'] <= 0 && $r['cash'] <= 0) $r = null;
                $bonus = (int) ($shares[$i] ?? 0);
                $cashBonus = round((float) ($cashShares[$i] ?? 0) / 100, 2);
                if ($cashBonus > 0) {
                    $r = $r ?: ['type' => 'points', 'amount' => 0, 'cash' => 0];
                    $r['cash'] = round((float) ($r['cash'] ?? 0) + $cashBonus, 2);
                }
                $standings[] = ['rank' => $rank, 'uid' => $e['user_id'], 'name' => $e['name'], 'avatar' => $e['avatar'], 'score' => $e['score'],
                                'runs' => $e['runs'], 'invites' => $e['invites'] ?? 0, 'bot' => $e['bot'], 'prize' => $r, 'bonus' => $bonus,
                                'cash_bonus_php' => $cashBonus,
                                'payout_status' => ($r || $bonus > 0 || $cashBonus > 0) ? ($autopay ? 'paid' : 'held') : 'unmet'];
            }
            // Freeze recipients, positions and prizes before any credit. A retry
            // must finish the same awards even if future prize settings change.
            $db->prepare('UPDATE hf_rank_periods SET standings_json=?,participants=?,ad_ads=?,ad_points=?,ad_cash_php=? WHERE board=? AND period_key=?')
                ->execute([json_encode($standings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $participants,
                           (int) $pool['ads'], (int) $pool['points'], (float) ($pool['cash_pool_php'] ?? 0), $p['board'], $p['key']]);
        }
        foreach ($standings as $e) {
            $r = $e['prize'] ?? null;
            $r = $r ?: ['type' => 'points', 'amount' => 0, 'cash' => 0];
            RankingService::award($db, $p['board'], $p['key'], $e['uid'], $e['rank'], $e['score'], $e['runs'],
                $r['type'], $r['amount'], $r['cash'], $e['payout_status'], $e['payout_status'] === 'unmet' ? 'Thank you for participating. This position has no configured prize.' : '',
                null, (int) ($e['bonus'] ?? 0));
        }
        RankingService::closePeriod($db, $p, $standings, $participants);
    }

    /* ===================================================================== */
    /*  AD BONUS POOL (2026-10-19) — ads grow the weekly Solo prizes           */
    /* ===================================================================== */

    /**
     * Every confirmed ad in Hearnify during the week — a valued Monetag impression, or (2026-10-23) a served
     * RichAds / AdsGram rewarded ad, which send no postback — funds the configured Watch Value. Half of its peso
     * equivalent becomes Points (ph_points_per_php, 1,500 = ₱1) and half Hearn Cash, each split over the final
     * standings with 30% / 70% descending rank shares (shared/rank-split.php), on top of configured place prizes.
     */
    /** Hearnify's copy of the platform Watch Value (shared/watch-value.php): $ per 1,000 videos and the daily funding curve. */
    public static function watchValue(): array
    {
        require_once dirname(__DIR__, 2) . '/shared/watch-value.php';
        static $memo = null;
        if ($memo !== null && PHP_SAPI !== 'cli') return $memo;
        // The copy lives in its own row (2026-11-30): hf_reward_settings.setting_value is VARCHAR(255) and the whole Watch
        // Value is longer, so saving it there failed on the strict live database and Hearnify kept the built-in values.
        $raw = self::watchValueStored();
        // Ad value revision 3 (owner, 2026-11-30: 3,000 ads ≈ $1): stored once outside a transaction, which fixes the day of
        // the change — the ads this week already counted keep their value (shared/watch-value.php).
        $up = waizWatchValueUpgrade($raw);
        if ($up !== null && function_exists('hfHasDatabase') && hfHasDatabase()) {
            try { $db = getHearnifyDB(); if (!$db->inTransaction()) { self::watchValueSave($db, $up); $raw = $up; } }
            catch (Throwable $e) { error_log('Pulse watchValue upgrade: ' . $e->getMessage()); }
        }
        return $memo = waizWatchValueNormalize($raw);
    }

    /** Hearnify's stored Watch Value copy (its own row; the short legacy setting only when that row does not exist yet). */
    public static function watchValueStored(): ?array
    {
        if (function_exists('hfHasDatabase') && hfHasDatabase()) {
            try {
                $j = getHearnifyDB()->query('SELECT data FROM hf_watch_value WHERE id = 1')->fetchColumn();
                if (is_string($j) && is_array($d = json_decode($j, true))) return $d;
            } catch (Throwable $e) { /* no table yet */ }
        }
        $legacy = hfSettings()['watch_value'] ?? null;
        if (is_string($legacy)) $legacy = json_decode($legacy, true);
        return is_array($legacy) ? $legacy : null;
    }

    /** Store Hearnify's Watch Value copy (DDL first: never inside a transaction). */
    public static function watchValueSave(PDO $db, array $copy): void
    {
        $db->exec('CREATE TABLE IF NOT EXISTS hf_watch_value (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, data TEXT NOT NULL,
                   updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $db->prepare('INSERT INTO hf_watch_value (id, data, updated_at) VALUES (1, ?, NOW()) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = NOW()')
           ->execute([json_encode($copy, JSON_UNESCAPED_SLASHES)]);
    }

    public static function adPoolSettings(): array
    {
        $s = hfSettings();
        // Hotfix 2026-11-30: load the Watch Value first, in its own statement — nested as waizWatchRateToday(self::watchValue())
        // PHP looked the function up before watchValue() had loaded shared/watch-value.php ("undefined function").
        $wv = self::watchValue();
        $rateToday = waizWatchRateToday($wv);
        return [
            'enabled'        => (int) ($s['pulse_adpool_enabled'] ?? 1) === 1,
            // 2026-11-12 (operator): every app values 1,000 ads at $0.60 — the Watch Value, edited here and in Company → Watch Value.
            // Today's value (2026-11-30): on the day of a change ads still fund at the earlier value, like the pool counts them.
            'usd_per_1000'   => max(0.0, min(100.0, round($rateToday, 4))),
            'php_per_usd'    => max(1.0, min(1000.0, round((float) ($s['pulse_adpool_php_per_usd'] ?? 60), 4))),
            'points_per_php' => max(1.0, (float) ($s['ph_points_per_php'] ?? 1500)),
            'places'         => max(3, min(100, (int) ($s['pulse_adpool_places'] ?? 50))),
        ];
    }

    /** Confirmed (valued) Hearnify ad impressions inside a period (Manila window, read on the database clock). */
    public static function adCount(PDO $db, array $p): int
    {
        return (int) self::adFunding($db, $p)['ads'];
    }

    /**
     * The period's confirmed ads and what they FUND (2026-11-12): the same ads adCount always counted, grouped per
     * listener and Manila day and run through the Watch Value curve — the first 50 ads of a listener's day fund in
     * full, later ones less and less. Scores never change; only the pool does.
     */
    public static function adFunding(PDO $db, array $p): array
    {
        static $memo = [];
        $none = ['ads' => 0, 'units' => 0.0, 'reduced_ads' => 0];
        try {
            require_once dirname(__DIR__, 2) . '/shared/autobot-clock.php';
            require_once dirname(__DIR__, 2) . '/shared/watch-value.php';
            $off = WaizAutobotClock::offset($db);
            $tz = new DateTimeZone('Asia/Manila');
            // A live week counts through the current second (+1 s), so an ad served just now already shows.
            $end = min($p['end_at'], (new DateTimeImmutable('now +1 second', $tz))->format('Y-m-d H:i:s'));
            $from = WaizAutobotClock::toDb(new DateTimeImmutable($p['start_at'], $tz), $off);
            $to = WaizAutobotClock::toDb(new DateTimeImmutable($end, $tz), $off);
            if (isset($memo[$from . '|' . $to])) return $memo[$from . '|' . $to];
            // Performance (2026-11-30): while the week is open its funding is shared for 45 seconds — every Pulse view, prize
            // widget and "+N" read scanned hf_ad_postbacks (no index on its time column) again. A closed week is counted fresh.
            $open = (new DateTimeImmutable($p['end_at'], $tz))->getTimestamp() > time();
            $cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'waiz_fund_hearnify_' . md5(__DIR__ . '|' . ($p['board'] ?? 'weekly') . '|' . ($p['key'] ?? $p['start_at'])) . '.json';
            if ($open) {
                $cached = json_decode((string) @file_get_contents($cacheFile), true);
                if (is_array($cached) && time() - (int) ($cached['at'] ?? 0) < 45 && is_array($cached['r'] ?? null)) return $memo[$from . '|' . $to] = $cached['r'];
            }
            $shift = 28800 - $off;   // database clock → Manila (+08:00) for the per-day grouping
            $q = $db->prepare("SELECT COALESCE(telegram_id, 0) who, DATE(created_at + INTERVAL {$shift} SECOND) d, COUNT(*) n
                                 FROM hf_ad_postbacks WHERE event_type = 'impression' AND reward_event = 1 AND created_at >= ? AND created_at < ?
                             GROUP BY who, d");
            $q->execute([$from, $to]);
            $rows = $q->fetchAll(PDO::FETCH_NUM) ?: [];
            // RichAds and AdsGram send no postback (2026-10-23): their served rewarded ads count from the claims
            // (created_at narrows the scan on its index; a claim is consumed within its 20-minute life).
            try {
                $c = $db->prepare("SELECT COALESCE(u.telegram_id, 0) who, DATE(c.consumed_at + INTERVAL {$shift} SECOND) d, COUNT(*) n
                                     FROM hf_ad_claims c LEFT JOIN hf_users u ON u.id = c.user_id
                                    WHERE c.created_at >= ? - INTERVAL 20 MINUTE AND c.created_at < ?
                                      AND c.status = 'consumed' AND c.consumed_at >= ? AND c.consumed_at < ? AND c.provider IN ('richads','adsgram')
                                 GROUP BY who, d");
                $c->execute([$from, $to, $from, $to]);
                $rows = array_merge($rows, $c->fetchAll(PDO::FETCH_NUM) ?: []);
            } catch (Throwable $e) {}
            require_once dirname(__DIR__, 2) . '/shared/global-ad-funding.php';
            $fundStartDay = (new DateTimeImmutable($p['start_at'], $tz))->format('Y-m-d');
            $fundEndDay = (new DateTimeImmutable($end, $tz))->modify('-1 second')->format('Y-m-d');
            $globalDaily = waizGlobalAdDailyCounts($fundStartDay, $fundEndDay);
            $wv = self::watchValue();
            $result = waizFundingFromCounts($wv, 'hearnify', $rows, $globalDaily);
            if ($open) {
                $tmp = $cacheFile . '.' . getmypid() . '.tmp';
                if (@file_put_contents($tmp, json_encode(['at' => time(), 'r' => $result])) !== false) @rename($tmp, $cacheFile); else @unlink($tmp);
            }
            return $memo[$from . '|' . $to] = $result;
        } catch (Throwable $e) {
            error_log('Pulse adFunding: ' . $e->getMessage());
            return $none;
        }
    }

    /** The week's Watch Value budget, split equally between Points and Hearn Cash. */
    public static function adPool(PDO $db, array $p): array
    {
        $s = self::adPoolSettings();
        if (!$s['enabled']) return ['enabled' => false, 'ads' => 0, 'points' => 0, 'peso' => 0.0, 'budget_peso' => 0.0,
            'cash_pool_php' => 0.0, 'cash_per_1000_php' => 0.0, 'per_1000' => 0, 'places' => $s['places']];
        $f = self::adFunding($db, $p);
        // Funded ads, not raw ads: past a listener's first 50 ads of a day each ad adds less (shared/watch-value.php). Each
        // day's ads at that day's value (2026-11-30): a lower value never re-prices the ads the week already counted.
        $budgetPeso = (isset($f['usd']) ? (float) $f['usd'] : $f['units'] * $s['usd_per_1000'] / 1000) * $s['php_per_usd'];
        $cashPeso = floor($budgetPeso * 50) / 100;
        $points = (int) floor($budgetPeso * 0.5 * $s['points_per_php']);
        return ['enabled' => true, 'ads' => (int) $f['ads'], 'funded_ads' => (float) $f['units'], 'reduced_ads' => (int) $f['reduced_ads'],
                'points' => $points, 'peso' => round($points / $s['points_per_php'], 2), 'budget_peso' => round($budgetPeso, 2),
                'cash_pool_php' => $cashPeso, 'cash_per_1000_php' => floor($s['usd_per_1000'] * $s['php_per_usd'] * 50) / 100,
                'per_1000' => (int) floor($s['usd_per_1000'] * $s['php_per_usd'] * $s['points_per_php'] * 0.5), 'places' => $s['places']];
    }

    /** What a listener's latest ad added to the weekly Points pool (one half of the funded value). */
    public static function adPointsForLatest(PDO $db, int $uid): int
    {
        return self::adPointsAt($db, $uid, 0);
    }

    /**
     * What a listener's NEXT ad would add (2026-11-13) — the number on the "Watch ad = +N" button, so it never
     * promises the full value once the listener is past 50 ads today.
     */
    public static function adPointsForNext(PDO $db, int $uid): int
    {
        return self::adPointsAt($db, $uid, 1);
    }

    /** $ahead = 0: the ad just watched (it is already counted); 1: the one after it. */
    private static function adPointsAt(PDO $db, int $uid, int $ahead): int
    {
        require_once dirname(__DIR__, 2) . '/shared/autobot-clock.php';
        require_once dirname(__DIR__, 2) . '/shared/watch-value.php';
        require_once dirname(__DIR__, 2) . '/shared/global-ad-funding.php';
        $s = self::adPoolSettings();
        $each = $s['usd_per_1000'] / 1000 * $s['php_per_usd'] * $s['points_per_php'] * 0.5;
        $tz = new DateTimeZone('Asia/Manila');
        $day = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
        $n = 1; $who = (string) $uid;
        try {
            $from = WaizAutobotClock::toDb(new DateTimeImmutable($day . ' 00:00:00', $tz), WaizAutobotClock::offset($db));
            $t = $db->prepare('SELECT telegram_id FROM hf_users WHERE id = ?');
            $t->execute([$uid]);
            $tg = (string) ($t->fetchColumn() ?: '');
            $pb = 0;
            if ($tg !== '' && $tg !== '0') {
                $who = $tg;
                $q = $db->prepare("SELECT COUNT(*) FROM hf_ad_postbacks WHERE telegram_id = ? AND created_at >= ? AND event_type = 'impression' AND reward_event = 1");
                $q->execute([$tg, $from]);
                $pb = (int) $q->fetchColumn();
            }
            $q = $db->prepare("SELECT COUNT(*) n, COALESCE(SUM(provider IN ('richads','adsgram')), 0) other FROM hf_ad_claims
                                WHERE user_id = ? AND created_at >= ? - INTERVAL 20 MINUTE AND status = 'consumed' AND consumed_at >= ?");
            $q->execute([$uid, $from, $from]);
            $r = $q->fetch(PDO::FETCH_ASSOC) ?: ['n' => 0, 'other' => 0];
            // The valued postback lands a moment after the claim, so the larger count is this ad's position.
            $n = max(1, max($pb + (int) $r['other'], (int) $r['n']) + $ahead);
        } catch (Throwable $e) { error_log('Pulse adPointsAt: ' . $e->getMessage()); }
        $global = waizGlobalAdCountToday();
        if ($global !== null) $global += $ahead + ($ahead === 0 && $db->inTransaction() ? 1 : 0);
        return (int) round($each * waizFundingShare(self::watchValue(), $n, waizWatchSeed('hearnify', $who, $day))
            * waizGlobalAdFundingRate($global, self::watchValue()['global_tiers'] ?? null));
    }

    /** Grow this week's prizes (2026-10-23): only while Pulse and its Ad Bonus Pool are on. */
    public static function assertBoostable(): void
    {
        if (!self::adPoolSettings()['enabled'] || !self::settings()['enabled']) throw new DomainException('RANK_BOOST_OFF');
    }

    /** The answer after a ranking-boost ad. The ad itself is already one more in this week's pool (adCount). */
    public static function boosted(array $user): array
    {
        // The ad funds both weekly prize pools; this is its Points half after the daily and global funding curves.
        $each = self::adPointsForLatest(getHearnifyDB(), (int) $user['id']);
        require_once dirname(__DIR__, 2) . '/shared/ranking-ad-cooldown.php';
        return ['boosted' => true, 'added' => $each, 'next_each' => self::adPointsForNext(getHearnifyDB(), (int) $user['id']),
                'msg' => 'This ad grew the Points and Hearn Cash prize pools (+' . number_format($each) . ' Points).']
            + waizRankingAdState(getHearnifyDB(), 'hearnify', (int) $user['id']);
    }

    /** When the Pulse Friends (invite) board was retired (0 = never). */
    public static function friendsRetiredAt(): int
    {
        $v = (string) (hfSettings()['pulse_friends_retired_at'] ?? '');
        return $v !== '' ? (strtotime($v) ?: 0) : 0;
    }

    /** The top first prize across both Pulse boards (the Rank pad chip). */
    public static function topPrize(): array
    {
        $best = ['cash' => 0.0, 'points' => 0];
        $cfg = self::settings();
        foreach (['weekly' => $cfg['weekly_enabled'], 'friends' => $cfg['friends_enabled']] as $b => $on) {
            if (!$on || !$cfg['enabled']) continue;
            $cash = 0.0;
            $points = 0;
            foreach (self::rewards($b) as $r) {
                if (!$r['active'] || $r['place'] !== 1) continue;
                $cash = max($cash, $r['cash'] + ($r['type'] === 'cash' ? $r['amount'] : 0));
                if ($r['type'] === 'points') $points = max($points, (int) $r['amount']);
            }
            // Owner, 2026-11-26: the home chip shows the Solo prize that grows with ads — #1's place prize plus #1's share
            // of the Ad Bonus Pool, the same numbers the Solo board shows.
            if ($b === 'weekly') { $live = self::topPoolShare(); $cash += $live['cash']; $points += $live['points']; }
            $best['cash'] = max($best['cash'], round($cash, 2));
            $best['points'] = max($best['points'], $points);
        }
        return $best;
    }

    /** #1's share of this week's Solo Ad Bonus Pool. Cached 60 s in the system temp folder (it needs the standings). */
    private static function topPoolShare(): array
    {
        $file = rtrim(sys_get_temp_dir(), '/\\') . '/waiz-pulse-top-' . md5(__DIR__) . '.json';
        $c = @json_decode((string) @file_get_contents($file), true);
        if (is_array($c) && (int) ($c['at'] ?? 0) > time() - 60) return ['cash' => (float) ($c['cash'] ?? 0), 'points' => (int) ($c['points'] ?? 0)];
        $out = ['cash' => 0.0, 'points' => 0];
        try {
            $db = getHearnifyDB();
            $p = self::period('weekly');
            $pool = self::adPool($db, $p);
            if (!empty($pool['enabled'])) {
                require_once dirname(__DIR__, 2) . '/shared/rank-split.php';
                $n = count(self::standings($db, $p['start_at'], $p['end_at'], 'weekly'));
                $out['points'] = (int) (waizRankShares((int) $pool['points'], $n, (int) $pool['places'])[0] ?? 0);
                $out['cash'] = round((float) (waizRankShares(max(0, (int) round((float) ($pool['cash_pool_php'] ?? 0) * 100)), $n, (int) $pool['places'])[0] ?? 0) / 100, 2);
            }
        } catch (Throwable $e) { error_log('Pulse home prize: ' . $e->getMessage()); }
        @file_put_contents($file, json_encode(['at' => time()] + $out), LOCK_EX);
        return $out;
    }
}

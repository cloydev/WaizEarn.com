<?php
declare(strict_types=1);

/**
 * HEARNIFY RANKINGS — two boards, two different games.
 *
 *   WEEKLY LISTENING CHART  (board 'weekly')
 *     Monday 00:00 → next Monday 00:00, Asia/Manila. Score = the listener's
 *     OWN verified listening: seconds of claimed listen cycles inside the week.
 *     No invites and no league bots. Ties go to whoever reached the score
 *     first (earliest last claim). Prizes by tier — 1st, 2nd, 3rd, 4–10,
 *     11–30 — each with a minimum listening time (hf_chart_rewards).
 *
 *   MONTHLY INVITE LEAGUE  (board 'monthly')
 *     The 1st → the next 1st, Asia/Manila. Score = qualified friends INVITED
 *     this month, then those friends' verified listening this month. The
 *     engine lives in ProgressionService (leagueEntries, leagueSeason,
 *     retention, league bots); prizes per place in hf_ranking_rewards, each
 *     with its own invite and friend-minute requirement.
 *
 * SETTLEMENT. The first request after a period closes settles it exactly once:
 * hf_rank_periods is claimed with an INSERT, standings are frozen into it, and
 * every prized place is written to hf_rank_payouts in the SAME transaction as
 * its ledger credit — a crash can never pay without a record or record without
 * paying. Ledger reference_id columns are UNIQUE, a second guard against paying
 * twice. A settlement that died half way is resumed after ten minutes (payout
 * rows are unique per user, so resuming never pays anyone twice). Periods that
 * closed before the feature launched (rank_launch_at) are never settled.
 *
 * Payout status: 'paid' (credited), 'held' (autopay off — released from the
 * dashboard), 'unmet' (the place was reached, its requirement was not).
 */
final class RankingService
{
    public const CUTOFF = 30;
    private const TZ = 'Asia/Manila';
    private const SCHEMA_VERSION = '1';

    /* ===================================================================== */
    /*  SCHEMA                                                                */
    /* ===================================================================== */

    public static function ensureSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done || !hfHasDatabase()) return;
        $db = $db ?: getHearnifyDB();
        // DDL implicit-commits: never inside a caller's transaction, and only
        // latch once the work has actually been looked at.
        if ($db->inTransaction()) return;
        $done = true;
        try {
            $v = $db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'rank_schema_version'")->fetchColumn();
            if ((string) $v === self::SCHEMA_VERSION) return;
        } catch (Throwable $e) { /* settings table missing: fall through */ }

        $ok = true;
        $run = static function (string $sql, bool $required = false) use ($db, &$ok): void {
            try { $db->exec($sql); }
            catch (Throwable $e) { if ($required) { $ok = false; error_log('RankingService schema: ' . $e->getMessage()); } }
        };
        $run("CREATE TABLE IF NOT EXISTS hf_rank_periods (
            board VARCHAR(10) NOT NULL, period_key VARCHAR(16) NOT NULL,
            starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL,
            status ENUM('settling','settled') NOT NULL DEFAULT 'settling',
            standings_json MEDIUMTEXT NULL, participants INT UNSIGNED NOT NULL DEFAULT 0,
            settled_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (board, period_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true);
        $run("CREATE TABLE IF NOT EXISTS hf_rank_payouts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            board VARCHAR(10) NOT NULL, period_key VARCHAR(16) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL, rank_position SMALLINT UNSIGNED NOT NULL,
            score_a BIGINT NOT NULL DEFAULT 0, score_b BIGINT NOT NULL DEFAULT 0,
            reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points',
            reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
            status ENUM('paid','held','unmet') NOT NULL,
            note VARCHAR(160) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            paid_at DATETIME NULL, seen_at DATETIME NULL,
            UNIQUE KEY uq_hfrp_once (board, period_key, user_id),
            KEY idx_hfrp_user (user_id, seen_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true);
        $run("CREATE TABLE IF NOT EXISTS hf_chart_rewards (
            tier_key VARCHAR(12) NOT NULL PRIMARY KEY,
            rank_from TINYINT UNSIGNED NOT NULL, rank_to TINYINT UNSIGNED NOT NULL,
            label VARCHAR(40) NOT NULL DEFAULT '',
            reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points',
            reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,
            min_minutes INT UNSIGNED NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true);
        // Fixed tier keys: the dashboard edits and switches them, never deletes.
        $run("INSERT IGNORE INTO hf_chart_rewards(tier_key,rank_from,rank_to,label,reward_type,reward_amount,min_minutes) VALUES
            ('r1',1,1,'Champion','points',20000,120),('r2',2,2,'Runner-up','points',12000,90),
            ('r3',3,3,'Third place','points',8000,60),('r4_10',4,10,'Top 10','points',3000,30),
            ('r11_30',11,30,'Top 30','points',1000,15)", true);
        // The chart reads claimed cycles by date; this keeps that a range scan.
        $run("ALTER TABLE hf_listen_cycles ADD INDEX idx_hflc_claimed (status, claimed_at)");
        // Upload tasks can never move again (uploads removed 2026-09-11).
        $run("UPDATE hf_task_definitions SET active = 0 WHERE metric = 'uploads'");
        $run("UPDATE hf_task_definitions SET active = 0 WHERE secondary_metric = 'uploads'");
        // Bundles claimed into THIS week of the old weekly league now belong
        // to this month's league, so nobody loses a claimed carry-over.
        $run("UPDATE hf_ranking_retained SET applied_week = DATE_FORMAT(applied_week, '%Y-%m-01')
               WHERE applied_week IS NOT NULL AND DAY(applied_week) <> 1
                 AND applied_week >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
        $run("INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('rank_launch_at',NOW(),'string',NOW())");
        if ($ok) {
            $run("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at)
                  VALUES('rank_schema_version','" . self::SCHEMA_VERSION . "','string',NOW())
                  ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()");
        }
    }

    /* ===================================================================== */
    /*  PERIODS                                                               */
    /* ===================================================================== */

    /** The Monday–Sunday week containing $at (default now), Asia/Manila. */
    public static function week(?DateTimeImmutable $at = null): array
    {
        $tz = new DateTimeZone(self::TZ);
        $at = $at ? $at->setTimezone($tz) : new DateTimeImmutable('now', $tz);
        $start = $at->modify('monday this week')->setTime(0, 0);
        $end = $start->modify('+7 days');
        return self::period('weekly', 'W' . $start->format('o-W'), $start, $end,
            $start->format('M j') . ' – ' . $end->modify('-1 day')->format('M j'));
    }

    /** The calendar month containing $at (default now), Asia/Manila. */
    public static function month(?DateTimeImmutable $at = null): array
    {
        $tz = new DateTimeZone(self::TZ);
        $at = $at ? $at->setTimezone($tz) : new DateTimeImmutable('now', $tz);
        $start = $at->modify('first day of this month')->setTime(0, 0);
        $end = $start->modify('first day of next month');
        return self::period('monthly', 'M' . $start->format('Y-m'), $start, $end, $start->format('F Y'));
    }

    private static function period(string $board, string $key, DateTimeImmutable $s, DateTimeImmutable $e, string $label): array
    {
        return [
            'board' => $board, 'key' => $key, 'label' => $label,
            'start_at' => $s->format('Y-m-d H:i:s'), 'end_at' => $e->format('Y-m-d H:i:s'),
            'start_iso' => $s->format(DATE_ATOM), 'end_iso' => $e->format(DATE_ATOM),
            'ends_in' => max(0, $e->getTimestamp() - time()),
        ];
    }

    /**
     * A Manila wall-clock time, expressed on the DATABASE's clock.
     *
     * Cycles and referrals are stamped with MySQL NOW(), which follows the
     * server's time zone — Asia/Manila here, often UTC on shared hosting.
     * Converting the boundary (rather than the column) keeps the date indexes
     * usable and makes a week close at Monday 00:00 Manila on any server.
     */
    public static function toDb(string $manila): string
    {
        static $offset = null;
        if ($offset === null) {
            try { $offset = (int) getHearnifyDB()->query('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())')->fetchColumn(); }
            catch (Throwable $e) { $offset = 8 * 3600; }
            $offset = (int) (round($offset / 900) * 900);   // whole quarter hours
        }
        $ts = (new DateTimeImmutable($manila, new DateTimeZone(self::TZ)))->getTimestamp();
        return gmdate('Y-m-d H:i:s', $ts + $offset);
    }

    private static function launchTs(PDO $db): int
    {
        try {
            $v = $db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'rank_launch_at'")->fetchColumn();
            $ts = $v ? strtotime((string) $v) : false;
            return $ts ?: time();
        } catch (Throwable $e) {
            return time();
        }
    }

    /* ===================================================================== */
    /*  WEEKLY LISTENING CHART                                                */
    /* ===================================================================== */

    /**
     * Everyone who listened in [start, end), best first. Restricted and
     * suspended accounts are left out — they can neither rank nor be paid.
     *
     * @return list<array{user_id:int,name:string,avatar:?string,seconds:int,minutes:int,last_at:string}>
     */
    public static function chartEntries(PDO $db, string $start, string $end): array
    {
        // Verified listening: every minute that reached 'ready' counts, claimed
        // or not — the chart ranks listening, not reward breaks watched.
        $source = "SELECT user_id, SUM(cycle_seconds) AS secs, MAX(COALESCE(ready_at, claimed_at)) AS last_at
                     FROM hf_listen_cycles
                    WHERE status IN ('ready','claimed')
                      AND COALESCE(ready_at, claimed_at) >= ? AND COALESCE(ready_at, claimed_at) < ?
                    GROUP BY user_id";
        // Real listening by real listeners only (2026-10-21): Auto Bot seconds for managed accounts no longer
        // enter the chart, and managed (dummy) accounts cannot hold a place or a prize.
        $params = [self::toDb($start), self::toDb($end)];
        $st = $db->prepare(
            "SELECT x.user_id, SUM(x.secs) AS secs, MAX(x.last_at) AS last_at, u.username, u.first_name, u.photo_url
               FROM ({$source}) x
               JOIN hf_users u ON u.id = x.user_id AND u.status = 'active' AND COALESCE(u.is_dummy, 0) = 0
              GROUP BY x.user_id, u.username, u.first_name, u.photo_url
              ORDER BY secs DESC, last_at ASC, x.user_id ASC");
        $st->execute($params);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $secs = (int) $r['secs'];
            $out[] = [
                'user_id' => (int) $r['user_id'], 'name' => self::displayName($r),
                'avatar' => $r['photo_url'] ?: null, 'seconds' => $secs,
                'minutes' => intdiv($secs, 60), 'last_at' => (string) $r['last_at'],
            ];
        }
        return $out;
    }

    /**
     * Public rows are masked (juandela -> j******a). Only the viewer's own
     * row is restored to their real name, by the board builders below.
     */
    private static function displayName(array $r): string
    {
        require_once dirname(__DIR__, 2) . '/shared/public-names.php';
        return waizPublicRowName($r, false, 'Listener');
    }

    /** The weekly prize tiers, normalised; the built-in ladder if the table is unreadable. */
    public static function chartTiers(?PDO $db = null): array
    {
        $rows = [];
        if (hfHasDatabase()) {
            try {
                self::ensureSchema($db);
                $rows = ($db ?: getHearnifyDB())->query('SELECT * FROM hf_chart_rewards ORDER BY rank_from')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) { $rows = []; }
        }
        if (!$rows) {
            $rows = [
                ['tier_key' => 'r1', 'rank_from' => 1, 'rank_to' => 1, 'label' => 'Champion', 'reward_type' => 'points', 'reward_amount' => 20000, 'min_minutes' => 120, 'active' => 1],
                ['tier_key' => 'r2', 'rank_from' => 2, 'rank_to' => 2, 'label' => 'Runner-up', 'reward_type' => 'points', 'reward_amount' => 12000, 'min_minutes' => 90, 'active' => 1],
                ['tier_key' => 'r3', 'rank_from' => 3, 'rank_to' => 3, 'label' => 'Third place', 'reward_type' => 'points', 'reward_amount' => 8000, 'min_minutes' => 60, 'active' => 1],
                ['tier_key' => 'r4_10', 'rank_from' => 4, 'rank_to' => 10, 'label' => 'Top 10', 'reward_type' => 'points', 'reward_amount' => 3000, 'min_minutes' => 30, 'active' => 1],
                ['tier_key' => 'r11_30', 'rank_from' => 11, 'rank_to' => 30, 'label' => 'Top 30', 'reward_type' => 'points', 'reward_amount' => 1000, 'min_minutes' => 15, 'active' => 1],
            ];
        }
        return array_map(static fn(array $t) => [
            'tier_key' => (string) $t['tier_key'], 'rank_from' => (int) $t['rank_from'], 'rank_to' => (int) $t['rank_to'],
            'label' => (string) $t['label'], 'reward_type' => (string) $t['reward_type'],
            'reward_amount' => (float) $t['reward_amount'], 'cash_amount' => (float) ($t['cash_amount'] ?? 0),
            'min_minutes' => (int) $t['min_minutes'], 'active' => (int) $t['active'],
        ], $rows);
    }

    /** The highest active Monthly Invite League prize (Ranking button chip). */
    public static function topPrize(): array
    {
        $best = ['cash' => 0.0, 'points' => 0];
        if (!hfHasDatabase()) return $best;
        try {
            $r = getHearnifyDB()->query('SELECT * FROM hf_ranking_rewards WHERE active = 1 ORDER BY (COALESCE(cash_amount,0) + CASE WHEN reward_type = \'cash\' THEN reward_amount ELSE 0 END) DESC, CASE WHEN reward_type = \'points\' THEN reward_amount ELSE 0 END DESC, rank_position ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($r) {
                $best['cash'] = max($best['cash'], (float) ($r['cash_amount'] ?? 0) + ((string) $r['reward_type'] === 'cash' ? (float) $r['reward_amount'] : 0));
                if ((string) $r['reward_type'] === 'points') $best['points'] = max($best['points'], (int) $r['reward_amount']);
            }
        } catch (Throwable $e) { error_log('RankingService::topPrize: ' . $e->getMessage()); }
        return $best;
    }

    public static function tierFor(array $tiers, int $rank): ?array
    {
        foreach ($tiers as $t) {
            if ($t['active'] && $rank >= $t['rank_from'] && $rank <= $t['rank_to'] && $t['reward_amount'] > 0) return $t;
        }
        return null;
    }

    /* ===================================================================== */
    /*  WHAT THE APP DRAWS                                                    */
    /* ===================================================================== */

    public static function board(array $user, string $board): array
    {
        self::settleDue();
        return $board === 'monthly' ? self::monthlyBoard($user) : self::weeklyBoard($user);
    }

    private static function weeklyBoard(array $user): array
    {
        $p = self::week();
        $uid = (int) ($user['id'] ?? 0);
        $tiers = self::chartTiers();
        $me = ['rank' => 0, 'name' => hfDisplayName($user), 'avatar' => $user['photo_url'] ?? null, 'minutes' => 0, 'you' => true];
        $out = [
            'board' => 'weekly', 'enabled' => (int) (hfSettings()['chart_weekly_enabled'] ?? 1) === 1,
            'period' => $p, 'rows' => [], 'me' => $me, 'participants' => 0, 'leader_minutes' => 0,
            'to_top30' => 1, 'tiers' => $tiers, 'champions' => [], 'prizes' => [],
        ];
        if (!hfHasDatabase()) return $out;
        $db = getHearnifyDB();
        $entries = self::chartEntries($db, $p['start_at'], $p['end_at']);
        $above = null;
        foreach ($entries as $i => $e) {
            $rank = $i + 1;
            $mine = $e['user_id'] === $uid;
            $row = ['rank' => $rank, 'name' => $mine ? hfDisplayName($user) : $e['name'], 'avatar' => $e['avatar'], 'minutes' => $e['minutes'], 'you' => $mine];
            if ($rank <= self::CUTOFF) $out['rows'][] = $row;
            if ($row['you']) {
                if ($above) {
                    // Cycles are whole minutes; one more than the gap passes them.
                    $row['gap_minutes'] = intdiv($above['seconds'] - $e['seconds'], 60) + 1;
                    $row['next_name'] = $above['name'];
                }
                $out['me'] = $row;
            }
            $above = $e;
        }
        $out['participants'] = count($entries);
        $out['leader_minutes'] = (int) ($entries[0]['minutes'] ?? 0);
        // What it takes to break into the paid Top 30 from outside it.
        if (count($entries) >= self::CUTOFF) $out['to_top30'] = intdiv($entries[self::CUTOFF - 1]['seconds'], 60) + 1;
        $out['champions'] = self::champions($db, 'weekly', self::week((new DateTimeImmutable($p['start_at'], new DateTimeZone(self::TZ)))->modify('-1 day'))['key']);
        $out['prizes'] = self::unseenPrizes($uid);
        return $out;
    }

    private static function monthlyBoard(array $user): array
    {
        $data = ProgressionService::ranking($user);
        $p = self::month();
        $out = [
            'board' => 'monthly', 'period' => $p, 'rows' => $data['rows'] ?? [], 'me' => $data['me'] ?? [],
            'participants' => (int) ($data['total'] ?? 0), 'rewards' => $data['rewards'] ?? [],
            'retained' => $data['retained'] ?? ['has' => false], 'champions' => [], 'prizes' => [],
        ];
        if (!hfHasDatabase()) return $out;
        $db = getHearnifyDB();
        $out['champions'] = self::champions($db, 'monthly', self::month((new DateTimeImmutable($p['start_at'], new DateTimeZone(self::TZ)))->modify('-1 day'))['key']);
        $out['prizes'] = self::unseenPrizes((int) ($user['id'] ?? 0));
        return $out;
    }

    /** The top three of a settled period, as the app may show them. */
    private static function champions(PDO $db, string $board, string $key): array
    {
        try {
            self::ensureSchema($db);
            $q = $db->prepare("SELECT standings_json FROM hf_rank_periods WHERE board = ? AND period_key = ? AND status = 'settled'");
            $q->execute([$board, $key]);
            $rows = json_decode((string) ($q->fetchColumn() ?: '[]'), true) ?: [];
            require_once dirname(__DIR__, 2) . '/shared/public-names.php';
            return array_map(static fn($r) => [
                'rank' => (int) $r['rank'], 'name' => waizMaskPublicName((string) $r['name']), 'avatar' => $r['avatar'] ?? null,
                'minutes' => (int) ($r['minutes'] ?? 0), 'invites' => (int) ($r['invites'] ?? 0),
            ], array_slice($rows, 0, 3));
        } catch (Throwable $e) {
            return [];
        }
    }

    /* ===================================================================== */
    /*  SETTLEMENT                                                            */
    /* ===================================================================== */

    /**
     * Settle every closed period that has not been settled yet. Cheap on the
     * common path: one lookup of the periods table. Safe to call on every
     * request — the app's bootstrap and the ranking screen both do.
     */
    public static function settleDue(): void
    {
        static $ran = false;
        if ($ran || !hfHasDatabase()) return;
        $ran = true;
        // Every step runs on its own (2026-10-19): a failing bot tick, chart or league rollover used to abort
        // this whole function, so closed Pulse weeks never settled and listeners never received their prizes.
        try {
            $db = getHearnifyDB();
            if ($db->inTransaction()) return;
            self::ensureSchema($db);
        } catch (Throwable $e) {
            error_log('RankingService::settleDue: ' . $e->getMessage());
            return;
        }
        // The managed-account and Auto Bot cleanup (2026-10-23) runs once after the upload, then costs one lookup.
        try { require_once dirname(__DIR__, 2) . '/shared/managed-cleanup.php'; waizManagedCleanupRun('hearnify', $db, 3.0); }
        catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('Hearnify settleDue cleanup: ' . $e->getMessage()); }
        try {
            $launch = self::launchTs($db);
            $until = self::legacyUntil();
            if ((int) (hfSettings()['chart_weekly_enabled'] ?? 1) === 1) {
                $tz = new DateTimeZone(self::TZ);
                $thisWeek = new DateTimeImmutable(self::week()['start_at'], $tz);
                $due = [];
                for ($i = 1; $i <= 6; $i++) {
                    $p = self::week($thisWeek->modify("-{$i} weeks"));
                    if ((new DateTimeImmutable($p['end_at'], $tz))->getTimestamp() <= $launch) break;
                    // Retired (Pulse v2): only weeks that began before the
                    // cut-over are still settled.
                    if ((new DateTimeImmutable($p['start_at'], $tz))->getTimestamp() >= $until) continue;
                    $due[$p['key']] = $p;
                }
                if ($due) {
                    $marks = implode(',', array_fill(0, count($due), '?'));
                    $q = $db->prepare("SELECT period_key FROM hf_rank_periods WHERE board = 'weekly' AND status = 'settled' AND period_key IN ({$marks})");
                    $q->execute(array_keys($due));
                    foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $k) unset($due[$k]);
                    foreach (array_reverse($due) as $p) self::settleWeekly($db, $p);
                }
            }
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Hearnify settleDue chart: ' . $e->getMessage());
        }
        // The month settles inside the league rollover, which has to read
        // the league bots BEFORE it resets them for the new month.
        try { ProgressionService::leagueSeason($db); }
        catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('Hearnify settleDue league: ' . $e->getMessage()); }
        // Pulse Solo (+ the retired Friends board's last weeks) guard themselves.
        if (class_exists('PulseService')) {
            try { PulseService::settleDue($db); }
            catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); error_log('Hearnify pulse settle: ' . $e->getMessage()); }
        }
        try { self::recoverNovemberPrizes(); }
        catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('Hearnify November 1 prize recovery: '.$e->getMessage());
        }
    }

    /**
     * When the Weekly Listening Chart and the Monthly Invite League were
     * retired (Pulse v2, written once at install). A period that began
     * before it still pays at its normal close, counted up to this moment;
     * none begins after it. Unknown = never retired.
     */
    public static function legacyUntil(): int
    {
        $v = (string) (hfSettings()['legacy_ranks_until'] ?? '');
        if ($v === '') return PHP_INT_MAX;
        try { return (new DateTimeImmutable($v, new DateTimeZone(self::TZ)))->getTimestamp(); }
        catch (Throwable $e) { return PHP_INT_MAX; }
    }

    /** A retired board's period end, cut at the retirement moment. */
    private static function legacyEnd(string $endAt): string
    {
        $until = self::legacyUntil();
        $tz = new DateTimeZone(self::TZ);
        if ($until === PHP_INT_MAX || (new DateTimeImmutable($endAt, $tz))->getTimestamp() <= $until) return $endAt;
        return (new DateTimeImmutable('@' . $until))->setTimezone($tz)->format('Y-m-d H:i:s');
    }

    private static function settleWeekly(PDO $db, array $p): void
    {
        if (!self::claimPeriod($db, $p)) return;
        $entries = self::chartEntries($db, $p['start_at'], self::legacyEnd($p['end_at']));
        $tiers = self::chartTiers($db);
        $autopay = (int) (hfSettings()['chart_weekly_autopay'] ?? 1) === 1;
        $standings = [];
        foreach (array_slice($entries, 0, self::CUTOFF) as $i => $e) {
            $rank = $i + 1;
            $standings[] = ['rank' => $rank, 'uid' => $e['user_id'], 'name' => $e['name'], 'avatar' => $e['avatar'], 'minutes' => $e['minutes']];
            $tier = self::tierFor($tiers, $rank);
            if (!$tier) continue;
            $met = $e['minutes'] >= $tier['min_minutes'];
            self::award($db, 'weekly', $p['key'], $e['user_id'], $rank, $e['minutes'], 0,
                $tier['reward_type'], $tier['reward_amount'], (float) ($tier['cash_amount'] ?? 0),
                !$met ? 'unmet' : ($autopay ? 'paid' : 'held'),
                $met ? '' : 'This place needed ' . number_format($tier['min_minutes']) . ' min of listening; you had ' . number_format($e['minutes']) . '.');
        }
        self::closePeriod($db, $p, $standings, count($entries));
    }

    /**
     * Settle one closed month of the invite league. Called by
     * ProgressionService::leagueSeason() during the monthly rollover, before
     * the league bots are reset, so the standings are the ones people saw.
     */
    public static function settleMonthly(PDO $db, DateTimeImmutable $monthStart): void
    {
        self::ensureSchema($db);
        $p = self::month($monthStart);
        if ((new DateTimeImmutable($p['end_at'], new DateTimeZone(self::TZ)))->getTimestamp() <= self::launchTs($db)) return;
        // Retired: a month that began after the cut-over has no league.
        if ((new DateTimeImmutable($p['start_at'], new DateTimeZone(self::TZ)))->getTimestamp() >= self::legacyUntil()) return;
        if (!self::claimPeriod($db, $p)) return;

        $entries = ProgressionService::leagueEntries($db, $p['start_at'], self::legacyEnd($p['end_at']), 0);
        foreach (ProgressionService::rankingBots(false) as $bot) $entries[] = $bot + ['you' => false, 'user_id' => 0];
        ProgressionService::sortLeague($entries);
        $rewards = [];
        foreach ($db->query('SELECT * FROM hf_ranking_rewards WHERE active = 1')->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
            $rewards[(int) $r['rank_position']] = $r;
        }
        $autopay = (int) (hfSettings()['league_monthly_autopay'] ?? 1) === 1;
        $standings = [];
        foreach (array_slice($entries, 0, self::CUTOFF) as $i => $e) {
            $rank = $i + 1;
            $uid = (int) ($e['user_id'] ?? 0);
            $standings[] = ['rank' => $rank, 'uid' => $uid, 'name' => (string) $e['name'], 'avatar' => $e['avatar'] ?? null,
                            'invites' => (int) $e['invites'], 'minutes' => (int) $e['minutes']];
            $reward = $rewards[$rank] ?? null;
            $cash = (float) ($reward['cash_amount'] ?? 0);
            if ($uid <= 0 || !$reward || ((float) $reward['reward_amount'] <= 0 && $cash <= 0)) continue;
            // No per-place requirement any more (2026-09-22): one qualified friend
            // puts a listener in the league, and every place 1-30 pays.
            self::award($db, 'monthly', $p['key'], $uid, $rank, (int) $e['invites'], (int) $e['minutes'],
                (string) $reward['reward_type'], (float) $reward['reward_amount'], $cash,
                $autopay ? 'paid' : 'held', '');
        }
        self::closePeriod($db, $p, $standings, count($entries));
    }

    /**
     * Win the right to settle a period. The INSERT is the lock: exactly one
     * request gets rowCount 1. A settlement stuck in 'settling' for ten minutes
     * (the process died) can be taken over and resumed.
     */
    public static function claimPeriod(PDO $db, array $p): bool
    {
        $ins = $db->prepare("INSERT IGNORE INTO hf_rank_periods(board,period_key,starts_at,ends_at,status) VALUES(?,?,?,?,'settling')");
        $ins->execute([$p['board'], $p['key'], $p['start_at'], $p['end_at']]);
        if ($ins->rowCount() === 1) return true;
        $take = $db->prepare("UPDATE hf_rank_periods SET created_at = NOW()
                               WHERE board = ? AND period_key = ? AND status = 'settling' AND created_at < NOW() - INTERVAL 10 MINUTE");
        $take->execute([$p['board'], $p['key']]);
        return $take->rowCount() === 1;
    }

    public static function closePeriod(PDO $db, array $p, array $standings, int $participants): void
    {
        $db->prepare("UPDATE hf_rank_periods SET status = 'settled', standings_json = ?, participants = ?, settled_at = NOW()
                       WHERE board = ? AND period_key = ?")
           ->execute([json_encode($standings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $participants, $p['board'], $p['key']]);
    }

    /** Record one prized place, crediting it in the same transaction when it is paid. */
    public static function award(PDO $db, string $board, string $key, int $uid, int $rank, int $scoreA, int $scoreB,
                                  string $type, float $amount, float $cash, string $status, string $note, ?string $room = null, int $bonus = 0): void
    {
        $db->beginTransaction();
        try {
            $roomCol = ($room !== null ? ',room_slug' : '') . ($bonus > 0 ? ',bonus_points' : '');
            $roomVal = ($room !== null ? ',?' : '') . ($bonus > 0 ? ',?' : '');
            $ins = $db->prepare("INSERT IGNORE INTO hf_rank_payouts
                (board,period_key,user_id,rank_position,score_a,score_b,reward_type,reward_amount,cash_amount,status,note,paid_at{$roomCol})
                VALUES (?,?,?,?,?,?,?,?,?,?,?,IF(? = 1, NOW(), NULL){$roomVal})");
            // Compare a numeric flag, not the bound status string to a SQL
            // literal: production's mixed utf8mb4 collations made that string
            // comparison fail while inserting the frozen weekly prizes.
            $args = [$board, $key, $uid, $rank, $scoreA, $scoreB, $type, $amount, max(0, $cash), $status, mb_substr($note, 0, 160), $status === 'paid' ? 1 : 0];
            if ($room !== null) $args[] = mb_substr($room, 0, 24);
            if ($bonus > 0) $args[] = $bonus;
            $ins->execute($args);
            if ($ins->rowCount() === 1 && $status === 'paid') {
                if ($amount > 0) self::credit($db, $uid, $type, $amount, 'rank_' . $board, "rank-{$board}-{$key}-{$uid}");
                // The Hearn Cash half of a prize, under its own ledger reference.
                if ($cash > 0) self::credit($db, $uid, 'cash', $cash, 'rank_' . $board, "rank-{$board}-{$key}-{$uid}-cash");
                // The Ad Bonus Pool share (Points), under its own reference too.
                if ($bonus > 0) self::credit($db, $uid, 'points', $bonus, 'rank_' . $board, "rank-{$board}-{$key}-{$uid}-bonus");
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log("RankingService award {$board} {$key} #{$rank}: " . $e->getMessage());
            // Leave the period resumable. Closing it after a failed credit
            // permanently lost that player's prize; unique references make
            // previously successful awards safe to retry.
            throw $e;
        }
    }

    /**
     * Credit one prize. The caller holds the transaction. Mirrors
     * EngagementService::pay(): cash runs through the Hearn Cash stack, streak
     * days land on the listener's streak, and every type leaves a ledger row
     * whose UNIQUE reference makes a second credit impossible.
     */
    public static function credit(PDO $db, int $uid, string $type, float $amount, string $event, string $ref): void
    {
        if ($type === 'points') {
            $pts = (int) round($amount);
            $db->prepare('UPDATE hf_users SET points_balance = points_balance + ? WHERE id = ?')->execute([$pts, $uid]);
            $bal = (int) $db->query('SELECT points_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
            $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,?,?,NOW())")
               ->execute([$uid, $pts, $bal, $event, $ref]);
        } elseif ($type === 'tickets') {
            $n = (int) round($amount);
            $db->prepare('UPDATE hf_users SET tickets_balance = tickets_balance + ? WHERE id = ?')->execute([$n, $uid]);
            $bal = (int) $db->query('SELECT tickets_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
            $db->prepare("INSERT INTO hf_ticket_ledger(user_id,direction,tickets,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,?,?,NOW())")
               ->execute([$uid, $n, $bal, $event, $ref]);
        } elseif ($type === 'streak') {
            $db->prepare('UPDATE hf_users SET login_streak = login_streak + ? WHERE id = ?')->execute([(int) round($amount), $uid]);
            $db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',0,0,?,?,NOW())")
               ->execute([$uid, $event . '_streak', $ref]);
        } else {
            $held = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
            $amount = class_exists('HearnCashService') ? HearnCashService::configuredAmount($amount) : $amount;
            $db->prepare('UPDATE hf_users SET cash_balance = cash_balance + ? WHERE id = ?')->execute([$amount, $uid]);
            $bal = (float) $db->query('SELECT cash_balance FROM hf_users WHERE id = ' . $uid)->fetchColumn();
            $db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id) VALUES(?,'credit',?,?,?,?)")
               ->execute([$uid, $amount, $bal, $event, $ref]);
        }
    }

    /* ===================================================================== */
    /*  PRIZE NOTICES                                                         */
    /* ===================================================================== */

    /** Results this listener has not seen yet — paid, held or just missed. */
    public static function unseenPrizes(int $uid): array
    {
        if ($uid <= 0 || !hfHasDatabase()) return [];
        try {
            $db = getHearnifyDB();
            self::ensureSchema($db);
            $q = $db->prepare(
                "SELECT p.*, r.starts_at
                   FROM hf_rank_payouts p
                   JOIN hf_rank_periods r ON r.board = p.board AND r.period_key = p.period_key
                  WHERE p.user_id = ? AND p.seen_at IS NULL AND r.status = 'settled'
                  ORDER BY p.id DESC LIMIT 4");
            $q->execute([$uid]);
            $tz = new DateTimeZone(self::TZ);
            return array_map(static function (array $r) use ($tz): array {
                $start = new DateTimeImmutable((string) $r['starts_at'], $tz);
                $label = in_array((string) $r['board'], ['weekly', 'roomw', 'pulsew', 'pulsef'], true) ? self::week($start)['label'] : self::month($start)['label'];
                return ['id' => (int) $r['id'], 'board' => (string) $r['board'], 'label' => $label, 'rank' => (int) $r['rank_position'],
                        'room' => (string) ($r['room_slug'] ?? ''),
                        'reward_type' => (string) $r['reward_type'], 'reward_amount' => (float) $r['reward_amount'],
                        'cash_amount' => (float) ($r['cash_amount'] ?? 0),
                        'bonus_points' => (int) ($r['bonus_points'] ?? 0),
                        'status' => (string) $r['status'], 'note' => (string) $r['note']];
            }, $q->fetchAll(PDO::FETCH_ASSOC) ?: []);
        } catch (Throwable $e) {
            error_log('RankingService::unseenPrizes: ' . $e->getMessage());
            return [];
        }
    }

    public static function markSeen(int $uid, array $ids): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn($v) => $v > 0));
        if ($uid <= 0 || !$ids || !hfHasDatabase()) return 0;
        $ids = array_slice($ids, 0, 20);
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $q = getHearnifyDB()->prepare("UPDATE hf_rank_payouts SET seen_at = NOW() WHERE user_id = ? AND seen_at IS NULL AND id IN ({$marks})");
        $q->execute(array_merge([$uid], $ids));
        return $q->rowCount();
    }

    /* ===================================================================== */
    /*  THE OPERATOR'S SIDE                                                   */
    /* ===================================================================== */

    /* ===================================================================== */
    /*  MAKE-GOOD (2026-10-19) — prizes listeners were shown but never got     */
    /* ===================================================================== */

    /** Is this prize part already in its ledger (by its unique reference)? Makes a make-good safe to repeat. */
    private static function credited(PDO $db, string $type, string $ref): bool
    {
        $table = $type === 'points' || $type === 'streak' ? 'hf_point_ledger' : ($type === 'tickets' ? 'hf_ticket_ledger' : 'hf_cash_ledger');
        try {
            $q = $db->prepare("SELECT 1 FROM {$table} WHERE reference_id = ? LIMIT 1");
            $q->execute([$ref]);
            return (bool) $q->fetchColumn();
        } catch (Throwable $e) { return false; }
    }

    /**
     * Places real listeners finished with a configured prize that was never paid: 'unmet' under the old per-place
     * minimums (Pulse min_score, chart min_minutes) and 'held' (autopay was off). Managed (dummy) accounts are left
     * out. Read-only; grouped by board so the operator sees exactly what will be paid.
     */
    public static function makeGoodScan(int $limit = 200): array
    {
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $where = "COALESCE(u.is_dummy,0) = 0 AND p.status IN ('unmet','held') AND (p.reward_amount > 0 OR p.cash_amount > 0)";
        $sum = $db->query("SELECT p.board, p.status, COUNT(*) n, COUNT(DISTINCT p.user_id) players,
                                  SUM(IF(p.reward_type='points', p.reward_amount, 0)) pts, SUM(IF(p.reward_type='cash', p.reward_amount, 0) + p.cash_amount) cash,
                                  SUM(IF(p.reward_type='tickets', p.reward_amount, 0)) tickets
                             FROM hf_rank_payouts p JOIN hf_users u ON u.id = p.user_id WHERE {$where} GROUP BY p.board, p.status")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $rows = $db->query("SELECT p.id, p.board, p.period_key, p.rank_position, p.score_a, p.reward_type, p.reward_amount, p.cash_amount, p.status, p.note,
                                   COALESCE(NULLIF(u.username,''), u.first_name, 'Listener') who
                              FROM hf_rank_payouts p JOIN hf_users u ON u.id = p.user_id WHERE {$where}
                             ORDER BY p.period_key DESC, p.board, p.rank_position LIMIT " . max(1, min(500, $limit)))->fetchAll(PDO::FETCH_ASSOC) ?: [];
        require_once dirname(__DIR__, 2) . '/shared/public-names.php';
        $players = (int) $db->query("SELECT COUNT(DISTINCT p.user_id) FROM hf_rank_payouts p JOIN hf_users u ON u.id = p.user_id WHERE {$where}")->fetchColumn();
        $out = ['groups' => [], 'rows' => [], 'count' => 0, 'points' => 0, 'cash' => 0.0, 'tickets' => 0, 'players' => $players];
        foreach ($sum as $g) {
            $out['groups'][] = ['board' => (string) $g['board'], 'status' => (string) $g['status'], 'count' => (int) $g['n'], 'players' => (int) $g['players'],
                                'points' => (int) $g['pts'], 'cash' => round((float) $g['cash'], 2), 'tickets' => (int) $g['tickets']];
            $out['count'] += (int) $g['n']; $out['points'] += (int) $g['pts']; $out['cash'] += (float) $g['cash']; $out['tickets'] += (int) $g['tickets'];
        }
        $out['cash'] = round($out['cash'], 2);
        foreach ($rows as $r) $out['rows'][] = ['id' => (int) $r['id'], 'board' => (string) $r['board'], 'period_key' => (string) $r['period_key'], 'rank' => (int) $r['rank_position'],
            'score' => (int) $r['score_a'], 'type' => (string) $r['reward_type'], 'amount' => (float) $r['reward_amount'], 'cash' => (float) $r['cash_amount'],
            'status' => (string) $r['status'], 'note' => (string) $r['note'], 'player' => waizMaskPublicName((string) $r['who'])];
        return $out;
    }

    /** Pay every make-good found by makeGoodScan, each exactly once (unique ledger references), one transaction per prize. */
    public static function makeGoodPay(): array
    {
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $ids = $db->query("SELECT p.id FROM hf_rank_payouts p JOIN hf_users u ON u.id = p.user_id
                            WHERE COALESCE(u.is_dummy,0) = 0 AND p.status IN ('unmet','held') AND (p.reward_amount > 0 OR p.cash_amount > 0)
                            ORDER BY p.id")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $paid = 0; $failed = 0;
        foreach ($ids as $id) {
            $db->beginTransaction();
            try {
                $q = $db->prepare("SELECT * FROM hf_rank_payouts WHERE id = ? AND status IN ('unmet','held') FOR UPDATE");
                $q->execute([(int) $id]);
                $r = $q->fetch(PDO::FETCH_ASSOC);
                if ($r) {
                    $uid = (int) $r['user_id']; $base = 'rank-' . $r['board'] . '-' . $r['period_key'] . '-' . $uid;
                    $parts = [[(string) $r['reward_type'], (float) $r['reward_amount'], $base], ['cash', (float) ($r['cash_amount'] ?? 0), $base . '-cash'], ['points', (float) ($r['bonus_points'] ?? 0), $base . '-bonus']];
                    foreach ($parts as [$type, $amount, $ref]) {
                        if ($amount > 0 && !self::credited($db, $type, $ref)) self::credit($db, $uid, $type, $amount, 'rank_' . $r['board'], $ref);
                    }
                    $db->prepare("UPDATE hf_rank_payouts SET status = 'paid', paid_at = NOW(), seen_at = NULL, note = 'Paid in full' WHERE id = ?")->execute([(int) $id]);
                    $paid++;
                }
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                $failed++;
                error_log('RankingService::makeGoodPay: ' . $e->getMessage());
            }
        }
        return ['paid' => $paid, 'failed' => $failed];
    }

    /** Finish the saved November 1 results even when the old settlement is stuck. */
    public static function recoverNovemberPrizes(): array
    {
        $db=getHearnifyDB();
        $out=['repaired'=>0,'already_complete'=>0,'failed'=>0];
        if ($db->inTransaction()) return $out;
        $q=$db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key='ranking_prizes_20261101_recovered'");
        $marked=$q->fetchColumn()==='1';
        $q=$db->query("SELECT board,period_key,ends_at,status,participants,standings_json FROM hf_rank_periods
                        WHERE period_key='W2026-44' AND status IN ('settling','settled')");
        $periods=array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),static fn(array $p):bool=>self::periodEndedAtManila((string)$p['ends_at'])));
        if (!$periods) return $out;
        foreach ($periods as $p) {
            $snapshot=json_decode((string)$p['standings_json'],true);
            if (!is_array($snapshot) || !$snapshot || count($snapshot)!==(int)$p['participants']) { $out['failed']++; return $out; }
        }
        // The marker is only a fast path while the frozen snapshot and every
        // durable payout still agree. A stale marker can never hide missing rows.
        if ($marked && self::frozenPeriodPayoutsComplete($db,$periods,true)) return $out;
        self::restoreFrozenPeriodPrizes('W2026-44');
        $out=self::payRecordedPeriod('W2026-44');
        if (self::frozenPeriodPayoutsComplete($db,$periods,false)) {
            foreach ($periods as $p) {
                $db->prepare("UPDATE hf_rank_periods SET status='settled',settled_at=COALESCE(settled_at,NOW()) WHERE board=? AND period_key=?")
                    ->execute([$p['board'],$p['period_key']]);
            }
            if (!$out['failed'] && self::frozenPeriodPayoutsComplete($db,$periods,true)) {
                $db->exec("INSERT INTO hf_reward_settings(setting_key,setting_value) VALUES('ranking_prizes_20261101_recovered','1') ON DUPLICATE KEY UPDATE setting_value='1'");
            } elseif (!$out['failed']) {
                $out['failed']++;
            }
        } else {
            $out['failed']++;
        }
        return $out;
    }

    /** Ranking period DATETIME values are Manila wall time, independent of MySQL NOW(). */
    private static function periodEndedAtManila(string $endsAt): bool
    {
        try {
            $tz=new DateTimeZone(self::TZ);
            return new DateTimeImmutable($endsAt,$tz)<=new DateTimeImmutable('now',$tz);
        } catch (Throwable $e) { return false; }
    }

    /** True only when every real participant has the exact frozen payout row. */
    private static function frozenPeriodPayoutsComplete(PDO $db,array $periods,bool $requirePaid): bool
    {
        $expected=[];$uids=[];
        foreach ($periods as $period) {
            $snapshot=json_decode((string)($period['standings_json']??''),true);
            if (!is_array($snapshot) || !$snapshot || count($snapshot)!==(int)($period['participants']??-1)) return false;
            foreach ($snapshot as $entry) {
                $uid=(int)($entry['uid']??0);
                if ($uid<=0) continue;
                $prize=$entry['prize']??[];
                if ($prize!==null && !is_array($prize)) return false;
                $prize=is_array($prize)?$prize:[];
                $type=(string)($prize['type']??'points');
                if (!in_array($type,['points','cash','tickets','streak'],true)) return false;
                $amount=max(0.0,(float)($prize['amount']??0));
                $cash=max(0.0,(float)($prize['cash']??0));
                $bonus=max(0,(int)($entry['bonus']??$prize['bonus']??0));
                $key=(string)$period['board'].'|'.$uid;
                if (isset($expected[$key])) return false;
                $expected[$key]=[
                    'board'=>(string)$period['board'],'key'=>(string)$period['period_key'],'uid'=>$uid,
                    'rank'=>(int)($entry['rank']??0),'score'=>(int)($entry['score']??0),
                    'score_b'=>(int)($entry['runs']??0),'type'=>$type,'amount'=>$amount,'cash'=>$cash,'bonus'=>$bonus,
                    'rewarded'=>($amount>0||$cash>0||$bonus>0)&&((string)($entry['payout_status']??'')!=='unmet'),
                ];
                $uids[$uid]=$uid;
            }
        }
        if ($uids) {
            $marks=implode(',',array_fill(0,count($uids),'?'));
            $q=$db->prepare("SELECT id FROM hf_users WHERE COALESCE(is_dummy,0)=0 AND id IN ({$marks})");
            $q->execute(array_values($uids));
            $real=array_fill_keys(array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)?:[]),true);
            $expected=array_filter($expected,static fn(array $e):bool=>isset($real[$e['uid']]));
        }
        foreach ($periods as $period) {
            $q=$db->prepare('SELECT user_id,rank_position,score_a,score_b,reward_type,reward_amount,cash_amount,bonus_points,status FROM hf_rank_payouts WHERE board=? AND period_key=?');
            $q->execute([$period['board'],$period['period_key']]);
            $rows=[];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC)?:[] as $row) $rows[(int)$row['user_id']]=$row;
            foreach ($expected as $key=>$want) {
                if ($want['board']!==(string)$period['board']) continue;
                $row=$rows[$want['uid']]??null;
                if (!$row || (int)$row['rank_position']!==$want['rank'] || (int)$row['score_a']!==$want['score'] ||
                    (int)$row['score_b']!==$want['score_b'] || (string)$row['reward_type']!==$want['type'] ||
                    abs((float)$row['reward_amount']-$want['amount'])>=0.005 || abs((float)$row['cash_amount']-$want['cash'])>=0.005 ||
                    (int)$row['bonus_points']!==$want['bonus']) return false;
                if ($requirePaid && ($want['rewarded'] ? (string)$row['status']!=='paid' : (string)$row['status']!=='unmet')) return false;
            }
            $realForPeriod=0;
            foreach ($expected as $want) if ($want['board']===(string)$period['board']) $realForPeriod++;
            if (count($rows)<$realForPeriod) return false;
        }
        return $expected!==[];
    }

    /** Restore missing payout rows only when the frozen result contains the exact prize. */
    public static function restoreFrozenPeriodPrizes(string $key): void
    {
        if (!preg_match('/^W\d{4}-\d{2}$/D',$key)) throw new DomainException('Invalid weekly period.');
        $db=getHearnifyDB();
        $q=$db->prepare("SELECT board,period_key,ends_at,participants,standings_json FROM hf_rank_periods WHERE period_key=? AND status IN ('settling','settled')");
        $q->execute([$key]);
        $real=$db->prepare('SELECT id FROM hf_users WHERE id=? AND COALESCE(is_dummy,0)=0');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $period) {
            if (!self::periodEndedAtManila((string)$period['ends_at'])) continue;
            $snapshot=json_decode((string)$period['standings_json'],true);
            if (!is_array($snapshot) || !$snapshot || count($snapshot)!==(int)$period['participants']) throw new RuntimeException('Frozen ranking snapshot is incomplete.');
            foreach ($snapshot as $entry) {
                $uid=(int)($entry['uid']??0);
                if ($uid<=0) continue;
                $real->execute([$uid]);
                if (!$real->fetchColumn()) continue;
                $saved=$entry['prize']??[];
                if ($saved!==null && !is_array($saved)) throw new RuntimeException('Frozen ranking prize is invalid.');
                $prize=is_array($saved)?$saved:[];
                $type=(string)($prize['type']??'points');
                if (!in_array($type,['points','cash','tickets','streak'],true)) throw new RuntimeException('Frozen ranking prize type is invalid.');
                $amount=max(0.0,(float)($prize['amount']??0));
                $cash=max(0.0,(float)($prize['cash']??0));
                $bonus=max(0,(int)($entry['bonus']??$prize['bonus']??0));
                $hasPrize=$amount>0||$cash>0||$bonus>0;
                $unmet=(string)($entry['payout_status']??'')==='unmet';
                $status=$hasPrize&&!$unmet?'held':'unmet';
                $note=$status==='unmet'? 'Thank you for participating. This position has no configured prize.' : 'Recovering saved November 1 prize';
                // Save a result for every real participant, including non-prize ranks.
                // Held rows are credited below only after all frozen rows are restored.
                self::award($db,(string)$period['board'],$key,$uid,(int)($entry['rank']??0),(int)($entry['score']??0),
                    (int)($entry['runs']??0),$type,$amount,$cash,$status,$note,null,$bonus);
                if($status==='held'){
                    // A prior interrupted pass may have recorded the right amount
                    // under 'unmet'. Promote only an exact frozen-row match; the
                    // unique ledger references still prevent a duplicate credit.
                    $db->prepare("UPDATE hf_rank_payouts SET status='held',note=? WHERE board=? AND period_key=? AND user_id=?
                        AND rank_position=? AND reward_type=? AND reward_amount=? AND cash_amount=? AND bonus_points=? AND status IN ('unmet','pending')")
                        ->execute([$note,$period['board'],$key,$uid,(int)($entry['rank']??0),$type,$amount,$cash,$bonus]);
                }
            }
        }
    }

    /** Repair one closed week's recorded prizes, checking every ledger part before crediting. */
    public static function payRecordedPeriod(string $key): array
    {
        if (!preg_match('/^W\d{4}-\d{2}$/D', $key)) throw new DomainException('Invalid weekly period.');
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $periods=$db->prepare("SELECT ends_at FROM hf_rank_periods WHERE period_key=? AND status IN ('settling','settled')");
        $periods->execute([$key]);
        $closed=false;
        foreach ($periods->fetchAll(PDO::FETCH_COLUMN)?:[] as $end) if (self::periodEndedAtManila((string)$end)) { $closed=true; break; }
        if (!$closed) throw new DomainException('This ranking period has not closed in Manila time.');
        $q = $db->prepare("SELECT p.id FROM hf_rank_payouts p
            JOIN hf_users u ON u.id=p.user_id
            JOIN hf_rank_periods r ON r.board=p.board AND r.period_key=p.period_key
            WHERE p.period_key=? AND p.status IN ('paid','held') AND COALESCE(u.is_dummy,0)=0
            AND (p.reward_amount>0 OR p.cash_amount>0 OR p.bonus_points>0) ORDER BY p.id");
        $q->execute([$key]);
        $result = ['repaired'=>0,'already_complete'=>0,'failed'=>0];
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
            try {
                $db->beginTransaction();
                $q=$db->prepare('SELECT * FROM hf_rank_payouts WHERE id=? FOR UPDATE');
                $q->execute([(int)$id]); $row=$q->fetch(PDO::FETCH_ASSOC);
                $uid=(int)$row['user_id'];
                $base='rank-'.$row['board'].'-'.$row['period_key'].'-'.$uid;
                $changed=false;
                foreach ([[$row['reward_type'],(float)$row['reward_amount'],$base],
                    ['cash',(float)$row['cash_amount'],$base.'-cash'],
                    ['points',(float)$row['bonus_points'],$base.'-bonus']] as [$type,$amount,$ref]) {
                    if ($amount<=0 || self::credited($db,(string)$type,$ref)) continue;
                    self::credit($db,$uid,(string)$type,$amount,'rank_'.$row['board'],$ref);
                    $changed=true;
                }
                $q=$db->prepare("UPDATE hf_rank_payouts SET status='paid',paid_at=COALESCE(paid_at,NOW()),seen_at=IF(?=1,NULL,seen_at),note='Paid in full' WHERE id=?");
                $q->execute([$changed?1:0,(int)$id]);
                $db->commit();
                $result[$changed?'repaired':'already_complete']++;
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                $result['failed']++;
                error_log('RankingService::payRecordedPeriod payout '.(int)$id.': '.$e->getMessage());
            }
        }
        return $result;
    }

    /** Recent settled periods of one board, with every prized place and who holds it. */
    public static function results(string $board, int $limit = 6): array
    {
        if (!hfHasDatabase()) return [];
        $db = getHearnifyDB();
        self::ensureSchema($db);
        $q = $db->prepare('SELECT * FROM hf_rank_periods WHERE board = ? ORDER BY starts_at DESC LIMIT ?');
        $q->bindValue(1, in_array($board, ['weekly', 'monthly', 'pulsew', 'pulsef', 'pulsem', 'roomw', 'roomm'], true) ? $board : 'pulsew');
        $q->bindValue(2, max(1, min(24, $limit)), PDO::PARAM_INT);
        $q->execute();
        require_once dirname(__DIR__, 2) . '/shared/public-names.php';
        $pay = $db->prepare("SELECT p.*, COALESCE(NULLIF(u.username,''), u.first_name, 'Listener') AS who
                               FROM hf_rank_payouts p LEFT JOIN hf_users u ON u.id = p.user_id
                              WHERE p.board = ? AND p.period_key = ? ORDER BY p.rank_position");
        $out = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $period) {
            $pay->execute([$period['board'], $period['period_key']]);
            $standings = json_decode((string) ($period['standings_json'] ?? '[]'), true) ?: [];
            $out[] = [
                'key' => (string) $period['period_key'], 'status' => (string) $period['status'],
                'starts_at' => (string) $period['starts_at'], 'ends_at' => (string) $period['ends_at'],
                'settled_at' => $period['settled_at'], 'participants' => (int) $period['participants'],
                // The operator may see which places the league bots held.
                'standings' => array_map(static fn($s) => $s + ['bot' => (int) ($s['uid'] ?? 0) <= 0], $standings),
                'payouts' => array_map(static function (array $r): array {
                    $r['who'] = waizMaskPublicName((string) ($r['who'] ?? ''));
                    return $r;
                }, $pay->fetchAll(PDO::FETCH_ASSOC) ?: []),
            ];
        }
        return $out;
    }

    /** Pay every held prize of one period (autopay was off when it settled). */
    public static function releaseHeld(string $board, string $key): int
    {
        if (!hfHasDatabase()) return 0;
        $db = getHearnifyDB();
        $q = $db->prepare("SELECT id FROM hf_rank_payouts WHERE board = ? AND period_key = ? AND status = 'held'");
        $q->execute([$board, $key]);
        $paid = 0;
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $id) {
            $db->beginTransaction();
            try {
                $row = $db->prepare("SELECT * FROM hf_rank_payouts WHERE id = ? AND status = 'held' FOR UPDATE");
                $row->execute([(int) $id]);
                $r = $row->fetch(PDO::FETCH_ASSOC);
                if ($r) {
                    if ((float) $r['reward_amount'] > 0) self::credit($db, (int) $r['user_id'], (string) $r['reward_type'], (float) $r['reward_amount'],
                        'rank_' . $r['board'], 'rank-' . $r['board'] . '-' . $r['period_key'] . '-' . (int) $r['user_id']);
                    if ((float) ($r['cash_amount'] ?? 0) > 0) self::credit($db, (int) $r['user_id'], 'cash', (float) $r['cash_amount'],
                        'rank_' . $r['board'], 'rank-' . $r['board'] . '-' . $r['period_key'] . '-' . (int) $r['user_id'] . '-cash');
                    if ((int) ($r['bonus_points'] ?? 0) > 0) self::credit($db, (int) $r['user_id'], 'points', (int) $r['bonus_points'],
                        'rank_' . $r['board'], 'rank-' . $r['board'] . '-' . $r['period_key'] . '-' . (int) $r['user_id'] . '-bonus');
                    $db->prepare("UPDATE hf_rank_payouts SET status = 'paid', paid_at = NOW(), seen_at = NULL WHERE id = ?")->execute([(int) $id]);
                    $paid++;
                }
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                error_log('RankingService::releaseHeld: ' . $e->getMessage());
            }
        }
        return $paid;
    }
}

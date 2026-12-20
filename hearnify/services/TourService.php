<?php
declare(strict_types=1);

/**
 * LISTENING TOUR — Hearnify's weekly listening event (2026-10-03).
 *
 * It replaces the Weekly Listening Chart. A chart pays a few people and asks
 * everyone else to lose; the Tour pays EVERY listener who travels far enough,
 * so listening is worth grinding at any level — and its cost is fixed per
 * listener, so it can never run away:
 *
 *   Monday → Sunday (Asia/Manila). Five stops, each a number of VERIFIED,
 *   CLAIMED listening minutes this week (every one of them already behind a
 *   reward ad). Reaching a stop unlocks its chest; a chest opens behind one
 *   rewarded ad (AdGateService 'tour_chest') and pays points rolled between
 *   the stop's min and max, weighted toward the low end (the app shows
 *   "up to max"). Unopened chests close with the week.
 *
 *   LUCKY STOP (hidden): every listener has one stop each week, picked from a
 *   secret salt, whose chest pays × tour_lucky_mult. It is never shown in
 *   advance — the chest simply turns gold when it opens. The worst case is
 *   bounded: one chest a week, at most max × mult.
 *
 * Every number lives in Dashboard › Hearnify › Pulse & Tour.
 */
final class TourService
{
    private const TZ = 'Asia/Manila';
    private const SCHEMA_VERSION = '1';

    public static function ensureSchema(?PDO $db = null): void
    {
        static $done = false;
        if ($done || !hfHasDatabase()) return;
        $db = $db ?: getHearnifyDB();
        if ($db->inTransaction()) return;
        $done = true;
        try {
            $v = $db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'tour_schema_version'")->fetchColumn();
            if ((string) $v === self::SCHEMA_VERSION) return;
        } catch (Throwable $e) {}
        $ok = true;
        foreach (self::schemaStatements() as [$sql, $required]) {
            try { $db->exec($sql); }
            catch (Throwable $e) {
                $code = (int) (($e instanceof PDOException) ? ($e->errorInfo[1] ?? 0) : 0);
                if (in_array($code, [1050, 1060, 1061, 1062], true)) continue;
                if ($required) { $ok = false; error_log('TourService schema: ' . $e->getMessage()); }
            }
        }
        // The lucky-stop salt: random, written once, never sent to a client.
        try { $db->prepare("INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('tour_salt',?,'string',NOW())")->execute(['s' . bin2hex(random_bytes(16))]); }
        catch (Throwable $e) {}
        if ($ok) {
            try {
                $db->exec("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('tour_schema_version','" . self::SCHEMA_VERSION . "','string',NOW())
                           ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()");
            } catch (Throwable $e) {}
        }
    }

    /** Also in sql/2026_10_03_pulse_v2_tour.sql. */
    public static function schemaStatements(): array
    {
        return [
            ["CREATE TABLE IF NOT EXISTS hf_tour_stops (
                stop_no TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                name VARCHAR(40) NOT NULL DEFAULT '',
                minutes INT UNSIGNED NOT NULL DEFAULT 0,
                reward_min INT UNSIGNED NOT NULL DEFAULT 0,
                reward_max INT UNSIGNED NOT NULL DEFAULT 0,
                active TINYINT(1) NOT NULL DEFAULT 1
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
            ["INSERT IGNORE INTO hf_tour_stops(stop_no,name,minutes,reward_min,reward_max,active) VALUES
                (1,'Opening Act',20,60,120,1),(2,'Main Stage',60,150,300,1),(3,'Encore',120,300,600,1),
                (4,'Arena',240,600,1200,1),(5,'World Tour',420,1200,2500,1)", false],
            ["CREATE TABLE IF NOT EXISTS hf_tour_chests (
                user_id BIGINT UNSIGNED NOT NULL,
                week_key VARCHAR(16) NOT NULL,
                stop_no TINYINT UNSIGNED NOT NULL,
                points INT UNSIGNED NOT NULL DEFAULT 0,
                lucky TINYINT(1) NOT NULL DEFAULT 0,
                opened_at DATETIME NOT NULL,
                PRIMARY KEY (user_id, week_key, stop_no),
                KEY idx_hftc_week (week_key, opened_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci", true],
        ];
    }

    public static function settings(): array
    {
        $s = hfSettings();
        return [
            'enabled'    => (int) ($s['tour_enabled'] ?? 1) === 1,
            'lucky'      => (int) ($s['tour_lucky_enabled'] ?? 1) === 1,
            'lucky_mult' => max(1, min(5, (int) ($s['tour_lucky_mult'] ?? 2))),
        ];
    }

    /** @return list<array{no:int,name:string,minutes:int,min:int,max:int}> */
    public static function stops(?PDO $db = null): array
    {
        $rows = [];
        if (hfHasDatabase()) {
            try {
                self::ensureSchema($db);
                $rows = ($db ?: getHearnifyDB())->query('SELECT * FROM hf_tour_stops WHERE active = 1 ORDER BY minutes, stop_no')->fetchAll(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) { $rows = []; }
        }
        return array_map(static fn(array $r) => ['no' => (int) $r['stop_no'], 'name' => (string) $r['name'], 'minutes' => (int) $r['minutes'],
            'min' => (int) $r['reward_min'], 'max' => max((int) $r['reward_min'], (int) $r['reward_max'])], $rows);
    }

    /** Verified, claimed listening minutes in this Monday–Sunday week. */
    public static function minutes(PDO $db, int $uid, array $week): int
    {
        $q = $db->prepare("SELECT COALESCE(SUM(cycle_seconds),0) FROM hf_listen_cycles WHERE user_id = ? AND status = 'claimed' AND claimed_at >= ? AND claimed_at < ?");
        $q->execute([$uid, RankingService::toDb($week['start_at']), RankingService::toDb($week['end_at'])]);
        return intdiv((int) $q->fetchColumn(), 60);
    }

    /** This listener's hidden lucky stop for one week (0 = none). Server-side only. */
    private static function luckyStop(int $uid, string $weekKey, array $stops): int
    {
        if (!$stops || !self::settings()['lucky']) return 0;
        $salt = (string) (hfSettings()['tour_salt'] ?? 'hearnify');
        $n = hexdec(substr(hash('sha256', $salt . '|' . $uid . '|' . $weekKey), 0, 8));
        return $stops[$n % count($stops)]['no'];
    }

    public static function state(array $user): array
    {
        $cfg = self::settings();
        $uid = (int) ($user['id'] ?? 0);
        $week = RankingService::week();
        $out = ['enabled' => $cfg['enabled'] && hfHasDatabase(), 'week' => ['label' => $week['label'], 'end_iso' => $week['end_iso'], 'ends_in' => $week['ends_in']],
                'minutes' => 0, 'stops' => [], 'reached' => 0, 'opened' => 0, 'ready' => 0, 'next' => null, 'lucky_mult' => $cfg['lucky'] ? $cfg['lucky_mult'] : 1,
                'earned' => 0];
        if (!$out['enabled']) return $out;
        try {
            self::ensureSchema();
            $db = getHearnifyDB();
            $stops = self::stops($db);
            $minutes = self::minutes($db, $uid, $week);
            $q = $db->prepare('SELECT stop_no, points, lucky FROM hf_tour_chests WHERE user_id = ? AND week_key = ?');
            $q->execute([$uid, $week['key']]);
            $opened = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) $opened[(int) $r['stop_no']] = $r;
            $out['minutes'] = $minutes;
            foreach ($stops as $s) {
                $o = $opened[$s['no']] ?? null;
                $state = $o ? 'opened' : ($minutes >= $s['minutes'] ? 'ready' : 'locked');
                $out['stops'][] = ['no' => $s['no'], 'name' => $s['name'], 'minutes' => $s['minutes'], 'max' => $s['max'], 'state' => $state,
                                   'points' => $o ? (int) $o['points'] : 0, 'lucky' => $o ? (int) $o['lucky'] === 1 : false];
                if ($state !== 'locked') $out['reached']++;
                if ($state === 'opened') { $out['opened']++; $out['earned'] += (int) $o['points']; }
                if ($state === 'ready') $out['ready']++;
                if ($state === 'locked' && $out['next'] === null) $out['next'] = ['no' => $s['no'], 'name' => $s['name'], 'minutes' => $s['minutes'], 'left' => $s['minutes'] - $minutes];
            }
        } catch (Throwable $e) {
            error_log('TourService::state ' . $e->getMessage());
        }
        return $out;
    }

    /** The slice the bootstrap carries (home deck + player strip). */
    public static function summary(array $user): array
    {
        $s = self::state($user);
        return ['enabled' => $s['enabled'], 'minutes' => $s['minutes'], 'stops' => count($s['stops']), 'reached' => $s['reached'],
                'ready' => $s['ready'], 'next' => $s['next']];
    }

    /** Checked BEFORE the ad. */
    public static function assertOpenable(array $user, int $stopNo): array
    {
        if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
        if (!self::settings()['enabled']) throw new DomainException('TOUR_OFF');
        self::ensureSchema();
        $db = getHearnifyDB();
        $stop = null;
        foreach (self::stops($db) as $s) if ($s['no'] === $stopNo) $stop = $s;
        if (!$stop) throw new DomainException('TOUR_NO_STOP');
        $week = RankingService::week();
        $uid = (int) $user['id'];
        $q = $db->prepare('SELECT 1 FROM hf_tour_chests WHERE user_id = ? AND week_key = ? AND stop_no = ?');
        $q->execute([$uid, $week['key'], $stopNo]);
        if ($q->fetchColumn()) throw new DomainException('TOUR_OPENED');
        if (self::minutes($db, $uid, $week) < $stop['minutes']) throw new DomainException('TOUR_LOCKED');
        return $stop;
    }

    /** Open one reached chest. The caller has cleared the ad gate. */
    public static function open(array $user, int $stopNo): array
    {
        $stop = self::assertOpenable($user, $stopNo);
        $db = getHearnifyDB();
        $uid = (int) $user['id'];
        $week = RankingService::week();
        $cfg = self::settings();
        // Weighted toward the low end: most chests land near min, a few near max.
        $r = random_int(0, 1000) / 1000;
        $points = $stop['min'] + (int) floor(($stop['max'] - $stop['min']) * $r * $r);
        $lucky = self::luckyStop($uid, $week['key'], self::stops($db)) === $stopNo;
        if ($lucky) $points *= $cfg['lucky_mult'];
        $db->beginTransaction();
        try {
            $ins = $db->prepare('INSERT IGNORE INTO hf_tour_chests(user_id, week_key, stop_no, points, lucky, opened_at) VALUES(?,?,?,?,?,NOW())');
            $ins->execute([$uid, $week['key'], $stopNo, $points, $lucky ? 1 : 0]);
            if ($ins->rowCount() !== 1) throw new DomainException('TOUR_OPENED');
            if ($points > 0) RankingService::credit($db, $uid, 'points', $points, 'tour_chest', 'tour-' . $uid . '-' . $week['key'] . '-' . $stopNo);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return ['points_awarded' => $points, 'lucky' => $lucky, 'lucky_mult' => $cfg['lucky_mult'], 'stop' => $stop['name'], 'state' => self::state($user)];
    }

    /** Dashboard: last 7 days. */
    public static function stats(): array
    {
        if (!hfHasDatabase()) return [];
        try {
            self::ensureSchema();
            $r = getHearnifyDB()->query("SELECT COUNT(*) chests, COUNT(DISTINCT user_id) players, COALESCE(SUM(points),0) points, COALESCE(SUM(lucky),0) lucky
                                           FROM hf_tour_chests WHERE opened_at >= NOW() - INTERVAL 7 DAY")->fetch(PDO::FETCH_ASSOC) ?: [];
            return array_map('intval', $r);
        } catch (Throwable $e) { return []; }
    }
}

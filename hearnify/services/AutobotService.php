<?php
declare(strict_types=1);

/**
 * HEARNIFY AUTO BOT — ranking drips for one managed account
 * (dashboard › Company › Managed accounts › Hearnify account › Auto Bot).
 *
 *   MY LISTENING      +N minutes every H hours on the listener's OWN Weekly
 *                     Listening Chart. Never reaches an inviter's league.
 *   INVITED FRIENDS   +N friends and +N friend-minutes every H hours on the
 *                     listener's Monthly Invite League standing only. The league
 *                     ranks by friends first, then their listening, so both move.
 *
 *   PULSE · SOLO      +N Pulse score (and runs) every H hours on the weekly
 *                     Solo board (pulse_*).
 *   PULSE · FRIENDS   +N friends invited and +N Pulse score every H hours on
 *                     the weekly Friends board (pf_*, 2026-10-03). The bot
 *                     needs the same number of friends this week as a real
 *                     player before it appears there.
 *                     Both use the same displayed ranks and configured weekly
 *                     prizes as every other account on the Pulse boards.
 *
 *   The listening and invite drips feed the Weekly Listening Chart and the
 *   Monthly Invite League, both retired on 2026-10-03 (RankingService::
 *   legacyUntil): they still count for a period already running, nothing after.
 *
 * Bot numbers live in hf_rank_bot_counts per Manila day, apart from real
 * listening: balances, streaks, energy, tasks, Hearn Cash and fraud checks never
 * see them. RankingService::chartEntries() and ProgressionService::leagueEntries()
 * add them in, so the app, the dashboard and settlement all read one number.
 * Retention banks only real numbers (own_invites / own_seconds).
 *
 * Each group lasts the ranking period it was switched on in — the listening drip
 * that week, the friends drip that month. When that ranking closes the drip stops
 * by itself, and an Auto Bot with nothing left running switches off. The tick is
 * lazy (RankingService::settleDue on app requests, the dashboard on save): one
 * pass a minute, one process at a time, catching up complete elapsed intervals
 * while preserving any remainder. Every due check
 * runs on the database clock, which may differ from PHP's.
 */
final class AutobotService
{
    private const TZ = 'Asia/Manila';
    private static ?bool $ready = null;

    public static function ensureSchema(PDO $db): bool
    {
        static $schemaEnsured = false;
        if ($schemaEnsured) return true;
        // DDL implicit-commits: never inside a caller's transaction.
        if ($db->inTransaction()) return false;
        try {
            $hasDummyFlag = $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS
                WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hf_users' AND COLUMN_NAME='is_dummy'")->fetchColumn();
            if (!(int) $hasDummyFlag) {
                $db->exec('ALTER TABLE hf_users ADD COLUMN is_dummy TINYINT(1) NOT NULL DEFAULT 0');
            }
            $ready = (int) $db->query("SELECT
                (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('hf_user_autobot','hf_rank_bot_counts'))=2
                AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hf_user_autobot' AND COLUMN_NAME IN ('weekly_enabled','monthly_enabled'))=2")->fetchColumn();
            if ($ready === 1) {
                self::ensurePulseColumns($db);
                $schemaEnsured = true;
                return self::$ready = true;
            }
            $db->exec("CREATE TABLE IF NOT EXISTS hf_user_autobot (
                user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                active TINYINT(1) NOT NULL DEFAULT 0,
                weekly_enabled TINYINT(1) NOT NULL DEFAULT 1,
                monthly_enabled TINYINT(1) NOT NULL DEFAULT 1,
                listen_minutes INT UNSIGNED NOT NULL DEFAULT 0,
                listen_hours SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                listen_last_at DATETIME NULL,
                week_period VARCHAR(16) NOT NULL DEFAULT '',
                friend_invites INT UNSIGNED NOT NULL DEFAULT 0,
                friend_minutes INT UNSIGNED NOT NULL DEFAULT 0,
                friend_hours SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                friend_last_at DATETIME NULL,
                month_period VARCHAR(16) NOT NULL DEFAULT '',
                ended_note VARCHAR(190) NOT NULL DEFAULT '',
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            foreach (['weekly_enabled', 'monthly_enabled'] as $column) {
                try { $db->exec("ALTER TABLE hf_user_autobot ADD COLUMN {$column} TINYINT(1) NOT NULL DEFAULT 1"); }
                catch (Throwable $e) { if (stripos($e->getMessage(), 'Duplicate column') === false) throw $e; }
            }
            $db->exec("CREATE TABLE IF NOT EXISTS hf_rank_bot_counts (
                user_id BIGINT UNSIGNED NOT NULL,
                day DATE NOT NULL,
                own_seconds INT UNSIGNED NOT NULL DEFAULT 0,
                friend_invites INT UNSIGNED NOT NULL DEFAULT 0,
                friend_seconds INT UNSIGNED NOT NULL DEFAULT 0,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (user_id, day),
                KEY idx_hfrbc_day (day, user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::ensurePulseColumns($db);
            $schemaEnsured = true;
            return self::$ready = true;
        } catch (Throwable $e) {
            error_log('Hearnify AutobotService schema: ' . $e->getMessage());
            return false;
        }
    }

    /** The Pulse drip (2026-10-02) and which Pulse board it shows on (2026-10-03). */
    private static function ensurePulseColumns(PDO $db): void
    {
        // The bot-count table first: its board column is filled from pulse_board,
        // which the move below retires.
        if (class_exists('PulseService')) PulseService::ensureSchema($db);
        $have = $db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hf_user_autobot'")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $hadFriends = in_array('pf_enabled', $have, true);
        foreach ([
            'pulse_enabled' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'pulse_score'   => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'pulse_runs'    => 'SMALLINT UNSIGNED NOT NULL DEFAULT 1',
            'pulse_hours'   => 'SMALLINT UNSIGNED NOT NULL DEFAULT 0',
            'pulse_last_at' => 'DATETIME NULL',
            'pulse_period'  => "VARCHAR(16) NOT NULL DEFAULT ''",
            // Retired 2026-10-03 (one drip for both boards); read once by the move below.
            'pulse_board'   => "VARCHAR(8) NOT NULL DEFAULT 'solo'",
            // PULSE · FRIENDS — its own drip: friends invited + score every pf_hours.
            'pf_enabled'    => 'TINYINT(1) NOT NULL DEFAULT 0',
            'pf_invites'    => 'SMALLINT UNSIGNED NOT NULL DEFAULT 0',
            'pf_score'      => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'pf_runs'       => 'SMALLINT UNSIGNED NOT NULL DEFAULT 1',
            'pf_hours'      => 'SMALLINT UNSIGNED NOT NULL DEFAULT 0',
            'pf_last_at'    => 'DATETIME NULL',
            'pf_period'     => "VARCHAR(16) NOT NULL DEFAULT ''",
        ] as $col => $type) {
            if (in_array($col, $have, true)) continue;
            try { $db->exec("ALTER TABLE hf_user_autobot ADD COLUMN {$col} {$type}"); }
            catch (Throwable $e) { if (stripos($e->getMessage(), 'Duplicate column') === false) throw $e; }
        }
        if (!$hadFriends) {
            /* One-time move: a bot that showed on Friends (or both) keeps doing so
               through the new Friends drip, with the friends it needs to qualify. */
            try {
                $need = class_exists('PulseService') ? max(1, (int) (PulseService::settings()['friends_min_invites'] ?? 2)) : 2;
                $db->prepare("UPDATE hf_user_autobot SET pf_enabled = pulse_enabled, pf_score = pulse_score, pf_runs = pulse_runs, pf_hours = pulse_hours,
                                     pf_period = pulse_period, pf_last_at = pulse_last_at, pf_invites = ?
                               WHERE user_id > 0 AND pulse_board IN ('both','friends')")->execute([$need]);
                $db->exec("UPDATE hf_user_autobot SET pulse_enabled = 0, pulse_period = '' WHERE user_id > 0 AND pulse_board = 'friends'");
                $db->exec("UPDATE hf_user_autobot SET pulse_board = 'solo' WHERE user_id > 0");
            } catch (Throwable $e) { error_log('Autobot friends move: ' . $e->getMessage()); }
        }
    }

    /** Whether the Auto Bot tables exist. Read paths never create tables. */
    public static function ready(PDO $db): bool
    {
        if (self::$ready !== null) return self::$ready;
        try {
            $db->query('SELECT 1 FROM hf_rank_bot_counts LIMIT 0');
            // …and that hf_user_autobot has the switches tick() selects.
            // An older install has the table without them, and 'the table
            // exists' was never the question tick() needed answered.
            $db->query('SELECT weekly_enabled, monthly_enabled FROM hf_user_autobot LIMIT 0');
            return self::$ready = true;
        } catch (Throwable $e) {
            return self::$ready = false;
        }
    }

    /** One listener's Auto Bot, with what is running now and what it has added. */
    public static function get(int $uid): array
    {
        self::tick();
        if($uid>0&&hfHasDatabase()) {
            require_once dirname(__DIR__,2).'/shared/managed-ranking-autobot.php';
            ManagedRankingAutobot::tick(getHearnifyDB(),'hearnify');
        }
        $week = RankingService::week();
        $month = RankingService::month();
        $out = [
            'user_id' => $uid, 'active' => 0, 'weekly_enabled' => 0, 'monthly_enabled' => 0,
            'listen_minutes' => 0, 'listen_hours' => 0, 'listen_last_at' => null, 'week_period' => '',
            'friend_invites' => 0, 'friend_minutes' => 0, 'friend_hours' => 0, 'friend_last_at' => null, 'month_period' => '',
            'ended_note' => '',
            'week_label' => $week['label'], 'month_label' => $month['label'],
            'week_live' => false, 'month_live' => false,
            'week_bot_minutes' => 0, 'month_bot_invites' => 0, 'month_bot_minutes' => 0,
            'pulse_enabled' => 0, 'pulse_score' => 0, 'pulse_runs' => 1, 'pulse_hours' => 0, 'pulse_last_at' => null, 'pulse_period' => '',
            'pulse_live' => false, 'week_bot_pulse' => 0,
            'pf_enabled' => 0, 'pf_invites' => 0, 'pf_score' => 0, 'pf_runs' => 1, 'pf_hours' => 0, 'pf_last_at' => null, 'pf_period' => '',
            'pf_live' => false, 'week_bot_pf_score' => 0, 'week_bot_pf_invites' => 0,
            'friends_min_invites' => class_exists('PulseService') ? (int) (PulseService::settings()['friends_min_invites'] ?? 2) : 2,
        ];
        if ($uid <= 0 || !hfHasDatabase()) return $out;
        try {
            $db = getHearnifyDB();
            if (!self::ready($db)) return $out;
            require_once dirname(__DIR__,2).'/shared/managed-ranking-autobot.php';
            $out['bulk']=ManagedRankingAutobot::accountState($db,'hearnify',$uid);
            $q = $db->prepare('SELECT * FROM hf_user_autobot WHERE user_id = ?');
            $q->execute([$uid]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                foreach ($row as $k => $v) $out[$k] = $v;
                if (!array_key_exists('weekly_enabled', $row)) $out['weekly_enabled'] = (int) $out['active'];
                if (!array_key_exists('monthly_enabled', $row)) $out['monthly_enabled'] = (int) $out['active'];
                foreach (['active', 'listen_minutes', 'listen_hours', 'friend_invites', 'friend_minutes', 'friend_hours', 'pulse_enabled', 'pulse_score', 'pulse_runs', 'pulse_hours',
                          'pf_enabled', 'pf_invites', 'pf_score', 'pf_runs', 'pf_hours'] as $k) $out[$k] = (int) ($out[$k] ?? 0);
            }
            $on = $out['active'] === 1;
            $out['week_live'] = $on && (int) $out['weekly_enabled'] === 1 && (string) $out['week_period'] === $week['key'];
            $out['month_live'] = $on && (int) $out['monthly_enabled'] === 1 && (string) $out['month_period'] === $month['key'];
            $out['pulse_live'] = $on && (int) $out['pulse_enabled'] === 1 && (string) $out['pulse_period'] === $week['key'];
            $out['pf_live'] = $on && (int) $out['pf_enabled'] === 1 && (string) $out['pf_period'] === $week['key'];
            try {
                $ps = $db->prepare("SELECT COALESCE(SUM(CASE WHEN board = 'solo' THEN score END),0), COALESCE(SUM(CASE WHEN board = 'friends' THEN score END),0),
                                           COALESCE(SUM(CASE WHEN board = 'friends' THEN invites END),0)
                                      FROM hf_pulse_bot_counts WHERE user_id = ? AND day >= ? AND day < ?");
                $ps->execute([$uid, substr($week['start_at'], 0, 10), substr($week['end_at'], 0, 10)]);
                [$solo, $fScore, $fInv] = $ps->fetch(PDO::FETCH_NUM) ?: [0, 0, 0];
                $out['week_bot_pulse'] = (int) $solo; $out['week_bot_pf_score'] = (int) $fScore; $out['week_bot_pf_invites'] = (int) $fInv;
            } catch (Throwable $e) {}
            $s = $db->prepare('SELECT COALESCE(SUM(own_seconds),0) FROM hf_rank_bot_counts WHERE user_id = ? AND day >= ? AND day < ?');
            $s->execute([$uid, substr($week['start_at'], 0, 10), substr($week['end_at'], 0, 10)]);
            $out['week_bot_minutes'] = intdiv((int) $s->fetchColumn(), 60);
            $m = $db->prepare('SELECT COALESCE(SUM(friend_invites),0) AS invites, COALESCE(SUM(friend_seconds),0) AS seconds
                                 FROM hf_rank_bot_counts WHERE user_id = ? AND day >= ? AND day < ?');
            $m->execute([$uid, substr($month['start_at'], 0, 10), substr($month['end_at'], 0, 10)]);
            $sum = $m->fetch(PDO::FETCH_ASSOC) ?: [];
            $out['month_bot_invites'] = (int) ($sum['invites'] ?? 0);
            $out['month_bot_minutes'] = intdiv((int) ($sum['seconds'] ?? 0), 60);
        } catch (Throwable $e) {
            error_log('Hearnify AutobotService::get: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Save one listener's Auto Bot. A group that is switched on is stamped with
     * the ranking period it runs in; saving again re-arms it for the current one.
     */
    public static function save(int $uid, array $in): array
    {
        if ($uid <= 0) throw new DomainException('Choose a listener.');
        $db = getHearnifyDB();
        if (!self::ensureSchema($db)) throw new RuntimeException('The Auto Bot tables could not be prepared.');
        $u = $db->prepare('SELECT id,is_dummy,status FROM hf_users WHERE id = ?');
        $u->execute([$uid]);
        $listener = $u->fetch(PDO::FETCH_ASSOC);
        if (!$listener) throw new DomainException('That listener does not exist.');
        if ((int) $listener['is_dummy'] !== 1) throw new DomainException('Auto Bot is only available for managed accounts.');
        if ((string) $listener['status'] !== 'active') throw new DomainException('Activate this managed account before starting its Auto Bot.');
        require_once dirname(__DIR__,2).'/shared/managed-ranking-autobot.php';
        ManagedRankingAutobot::assertManualAvailable($db,'hearnify',$uid);

        $int = static fn(string $k, int $max): int => max(0, min($max, (int) ($in[$k] ?? 0)));
        $v = [
            'listen_minutes' => $int('listen_minutes', 10000), 'listen_hours' => $int('listen_hours', 720),
            'friend_invites' => $int('friend_invites', 1000), 'friend_minutes' => $int('friend_minutes', 100000),
            'friend_hours' => $int('friend_hours', 720),
        ];
        $v['pulse_score'] = $int('pulse_score', 1000000);
        $v['pulse_runs'] = max(1, $int('pulse_runs', 50));
        $v['pulse_hours'] = $int('pulse_hours', 720);
        $pulse = $v['pulse_score'] > 0 && $v['pulse_hours'] > 0;
        $pulseOn = !empty($in['pulse_enabled']) ? 1 : 0;
        if ($pulseOn && !$pulse) throw new DomainException('Set a Pulse score and its hours before switching the Pulse drip on.');
        $v['pf_invites'] = $int('pf_invites', 500);
        $v['pf_score'] = $int('pf_score', 1000000);
        $v['pf_runs'] = max(1, $int('pf_runs', 50));
        $v['pf_hours'] = $int('pf_hours', 720);
        $friends = $v['pf_score'] > 0 && $v['pf_invites'] > 0 && $v['pf_hours'] > 0;
        $pfOn = !empty($in['pf_enabled']) ? 1 : 0;
        if ($pfOn && !$friends) throw new DomainException('Set friends, a Pulse score and their hours before switching the Friends drip on.');
        $weekly = $v['listen_minutes'] > 0 && $v['listen_hours'] > 0;
        $monthly = ($v['friend_invites'] > 0 || $v['friend_minutes'] > 0) && $v['friend_hours'] > 0;
        $weekOn = !empty($in['weekly_enabled']) ? 1 : 0;
        $monthOn = !empty($in['monthly_enabled']) ? 1 : 0;
        $active = ($weekOn && $weekly) || ($monthOn && $monthly) || ($pulseOn && $pulse) || ($pfOn && $friends) ? 1 : 0;
        if ($weekOn && !$weekly || $monthOn && !$monthly) {
            throw new DomainException('Set an amount and its hours for at least one ranking before switching the Auto Bot on.');
        }
        self::ensurePulseColumns($db);
        $db->beginTransaction();
        try {
        $db->prepare("INSERT INTO hf_user_autobot
                (user_id, active, weekly_enabled, monthly_enabled, listen_minutes, listen_hours, week_period, friend_invites, friend_minutes, friend_hours, month_period, ended_note, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', NOW())
                ON DUPLICATE KEY UPDATE active = VALUES(active),
                    weekly_enabled = VALUES(weekly_enabled), monthly_enabled = VALUES(monthly_enabled),
                    listen_minutes = VALUES(listen_minutes), listen_hours = VALUES(listen_hours), week_period = VALUES(week_period),
                    friend_invites = VALUES(friend_invites), friend_minutes = VALUES(friend_minutes), friend_hours = VALUES(friend_hours),
                    month_period = VALUES(month_period), ended_note = '', updated_at = NOW()")
           ->execute([$uid, $active, $weekOn, $monthOn, $v['listen_minutes'], $v['listen_hours'], $weekOn && $weekly ? RankingService::week()['key'] : '',
                      $v['friend_invites'], $v['friend_minutes'], $v['friend_hours'], $monthOn && $monthly ? RankingService::month()['key'] : '']);
        $week = RankingService::week()['key'];
        $db->prepare("UPDATE hf_user_autobot SET
                             pulse_last_at = IF(pulse_period <> ? OR pulse_enabled <> ?, NULL, pulse_last_at),
                             pf_last_at = IF(pf_period <> ? OR pf_enabled <> ?, NULL, pf_last_at),
                             pulse_enabled = ?, pulse_score = ?, pulse_runs = ?, pulse_hours = ?, pulse_period = ?, pulse_board = 'solo',
                             pf_enabled = ?, pf_invites = ?, pf_score = ?, pf_runs = ?, pf_hours = ?, pf_period = ? WHERE user_id = ?")
           ->execute([$pulseOn ? $week : '', $pulseOn, $pfOn ? $week : '', $pfOn,
                      $pulseOn, $v['pulse_score'], $v['pulse_runs'], $v['pulse_hours'], $pulseOn && $pulse ? $week : '',
                      $pfOn, $v['pf_invites'], $v['pf_score'], $v['pf_runs'], $v['pf_hours'], $pfOn && $friends ? $week : '', $uid]);
        $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        return self::get($uid);
    }

    /** Deliver every due drip. $force skips the once-a-minute gate (the dashboard, right after a save). */
    public static function tick(bool $force = false): void
    {
        // Retired 2026-10-21: Auto Bot activity for managed accounts is simulated, and simulated activity is
        // no longer written to any board. Saved settings stay for the record; nothing runs.
        return;
        static $running=false;
        if($running || !hfHasDatabase()) return;
        $running=true;
        try {
            require_once dirname(__DIR__,2).'/shared/autobot-clock.php';
            $db=getHearnifyDB();
            if($db->inTransaction() || !self::ensureSchema($db)) return;
            $age=$db->query('SELECT TIMESTAMPDIFF(SECOND,updated_at,NOW()) FROM hf_user_autobot WHERE user_id=0')->fetchColumn();
            if(!$force && $age!==false && (int)$age<60) return;
            if((int)$db->query("SELECT GET_LOCK('hf_autobot_tick',0)")->fetchColumn()!==1) return;
            try {
                $now=WaizAutobotClock::now();$offset=WaizAutobotClock::offset($db);
                $ids=$db->query("SELECT b.user_id FROM hf_user_autobot b JOIN hf_users u ON u.id=b.user_id
                    WHERE b.user_id>0 AND b.active=1 AND u.is_dummy=1 AND u.status='active' ORDER BY b.user_id")->fetchAll(PDO::FETCH_COLUMN);
                foreach($ids as $uid) {
                    $db->beginTransaction();
                    $q=$db->prepare('SELECT * FROM hf_user_autobot WHERE user_id=? AND active=1 FOR UPDATE');$q->execute([$uid]);
                    $r=$q->fetch(PDO::FETCH_ASSOC);
                    if(!$r) {$db->commit();continue;}
                    foreach([
                        ['pulse','pulse_enabled','pulse_period','pulse_score','pulse_hours','pulse_last_at','pulsew','solo'],
                        ['pf','pf_enabled','pf_period','pf_score','pf_hours','pf_last_at','pulsef','friends'],
                        ['listen','weekly_enabled','week_period','listen_minutes','listen_hours','listen_last_at','weekly',''],
                        ['friend','monthly_enabled','month_period','friend_minutes','friend_hours','friend_last_at','monthly','']
                    ] as [$g,$flag,$key,$amount,$hours,$last,$board,$pulseBoard]) {
                        $p=WaizAutobotClock::period((string)$r[$key]);
                        if(!$p || empty($r[$flag]) || ((int)$r[$amount]<=0 && ($g!=='friend' || (int)$r['friend_invites']<=0))) continue;
                        $closed=$db->prepare("SELECT 1 FROM hf_rank_periods WHERE board=? AND period_key=? AND status='settled'");
                        $closed->execute([$board,$r[$key]]);if($closed->fetchColumn())continue;
                        $drops=WaizAutobotClock::due($r[$last],(int)$r[$hours],$p,$now,$offset);
                        $days=[];foreach($drops as $drop){$d=$drop->format('Y-m-d');$days[$d]=['n'=>($days[$d]['n']??0)+1,'at'=>$drop];}
                        foreach($days as $day=>$v) {
                            $stamp=WaizAutobotClock::toDb($v['at'],$offset);$n=$v['n'];
                            if($pulseBoard!=='') $db->prepare('INSERT INTO hf_pulse_bot_counts(user_id,day,board,score,runs,invites,updated_at) VALUES(?,?,?,?,?,?,?)
                                ON DUPLICATE KEY UPDATE score=score+VALUES(score),runs=runs+VALUES(runs),invites=invites+VALUES(invites),updated_at=GREATEST(updated_at,VALUES(updated_at))')
                                ->execute([$uid,$day,$pulseBoard,(int)$r[$amount]*$n,max(1,(int)$r[$g.'_runs'])*$n,$g==='pf'?(int)$r['pf_invites']*$n:0,$stamp]);
                            else $db->prepare('INSERT INTO hf_rank_bot_counts(user_id,day,own_seconds,friend_invites,friend_seconds,updated_at) VALUES(?,?,?,?,?,?)
                                ON DUPLICATE KEY UPDATE own_seconds=own_seconds+VALUES(own_seconds),friend_invites=friend_invites+VALUES(friend_invites),friend_seconds=friend_seconds+VALUES(friend_seconds),updated_at=GREATEST(updated_at,VALUES(updated_at))')
                                ->execute([$uid,$day,$g==='listen'?(int)$r[$amount]*60*$n:0,$g==='friend'?(int)$r['friend_invites']*$n:0,$g==='friend'?(int)$r[$amount]*60*$n:0,$stamp]);
                        }
                        if($drops) $db->prepare("UPDATE hf_user_autobot SET {$last}=? WHERE user_id=?")
                            ->execute([WaizAutobotClock::toDb(end($drops),$offset),$uid]);
                    }
                    $db->commit();
                }
                self::expire($db);
                $db->exec('INSERT INTO hf_user_autobot(user_id,active,updated_at) VALUES(0,0,NOW()) ON DUPLICATE KEY UPDATE updated_at=NOW()');
            } finally {
                if($db->inTransaction())$db->rollBack();
                $db->query("SELECT RELEASE_LOCK('hf_autobot_tick')");
            }
        } catch(Throwable $e) {error_log('Hearnify Auto Bot: '.$e->getMessage());}
        finally {$running=false;}
    }

    /**
     * Stop every drip whose ranking has closed, with a note saying which one.
     * An Auto Bot with no group left running is switched off. Returns how many
     * drips ended.
     */
    public static function expire(PDO $db): int
    {
        $groups = [
            ['week_period', RankingService::week()['key'], 'Weekly Listening Chart', 'listening drip'],
            ['month_period', RankingService::month()['key'], 'Monthly Invite League', 'invited-friends drip'],
        ];
        $hasPulse = false;
        try {
            $hasPulse = (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hf_user_autobot' AND COLUMN_NAME = 'pulse_period'")->fetchColumn() === 1;
            if ($hasPulse) $groups[] = ['pulse_period', RankingService::week()['key'], 'Pulse week', 'Solo drip'];
            $hasFriends = (int) $db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hf_user_autobot' AND COLUMN_NAME = 'pf_period'")->fetchColumn() === 1;
            if ($hasFriends) $groups[] = ['pf_period', RankingService::week()['key'], 'Pulse week', 'Friends drip'];
        } catch (Throwable $e) {}
        $ended = 0;
        foreach ($groups as [$col, $current, $board, $what]) {
            $q = $db->prepare("SELECT DISTINCT {$col} FROM hf_user_autobot WHERE user_id > 0 AND {$col} <> '' AND {$col} <> ?");
            $q->execute([$current]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) ?: [] as $old) {
                $note = "The {$board} (" . self::labelFor((string) $old) . ") closed, so its {$what} stopped.";
                $flag = ['week_period' => 'weekly_enabled', 'pulse_period' => 'pulse_enabled', 'pf_period' => 'pf_enabled'][$col] ?? 'monthly_enabled';
                $u = $db->prepare("UPDATE hf_user_autobot SET {$col} = '', {$flag} = 0, ended_note = LEFT(CONCAT_WS(' ', NULLIF(ended_note, ''), ?), 190), updated_at = NOW()
                                    WHERE user_id > 0 AND {$col} = ?");
                $u->execute([$note, $old]);
                $ended += $u->rowCount();
            }
        }
        $pulseClause = ($hasPulse ? " AND pulse_period = ''" : '') . (!empty($hasFriends) ? " AND pf_period = ''" : '');
        $db->exec("UPDATE hf_user_autobot SET active = 0, updated_at = NOW()
                    WHERE user_id > 0 AND active = 1 AND week_period = '' AND month_period = ''{$pulseClause}");
        return $ended;
    }

    /** The label of the period a stored key names: "Sep 8 – Sep 14" or "September 2026". */
    private static function labelFor(string $key): string
    {
        $tz = new DateTimeZone(self::TZ);
        if (preg_match('/^W(\d{4})-(\d{1,2})$/', $key, $m)) {
            return RankingService::week((new DateTimeImmutable('now', $tz))->setISODate((int) $m[1], (int) $m[2])->setTime(12, 0))['label'];
        }
        if (preg_match('/^M(\d{4})-(\d{2})$/', $key, $m)) {
            return RankingService::month(new DateTimeImmutable("{$m[1]}-{$m[2]}-15 12:00:00", $tz))['label'];
        }
        return $key;
    }

    /** Auto Bot friends and friend-seconds per listener inside one league period. */
    public static function leagueNumbers(PDO $db, string $start, string $end): array
    {
        return []; // retired 2026-10-21 — no simulated friends or minutes in the league
        // A ranking read is the reliable clock for ranking automation. Before
        // this, an enabled bot stayed at zero until an admin reopened its user.
        self::tick();
        if (!self::ready($db)) return [];
        try {
            $q = $db->prepare('SELECT b.user_id, SUM(b.friend_invites) AS invites, SUM(b.friend_seconds) AS seconds
                                 FROM hf_rank_bot_counts b
                                 JOIN hf_users u ON u.id=b.user_id AND u.is_dummy=1
                                WHERE b.day >= ? AND b.day < ? AND (b.friend_invites > 0 OR b.friend_seconds > 0)
                                GROUP BY b.user_id');
            $q->execute([substr($start, 0, 10), substr($end, 0, 10)]);
            $out = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) ?: [] as $r) {
                $out[(int) $r['user_id']] = ['invites' => (int) $r['invites'], 'seconds' => (int) $r['seconds']];
            }
            return $out;
        } catch (Throwable $e) {
            error_log('Hearnify AutobotService::leagueNumbers: ' . $e->getMessage());
            return [];
        }
    }

    /** Ids of listeners whose Auto Bot is switched on (the dashboard list marks them). */
    public static function activeIds(): array
    {
        if (!hfHasDatabase()) return [];
        try {
            self::tick();
            $db = getHearnifyDB();
            if (!self::ready($db)) return [];
            return array_map('intval', $db->query("SELECT b.user_id FROM hf_user_autobot b
                JOIN hf_users u ON u.id=b.user_id AND u.is_dummy=1
                WHERE b.user_id > 0 AND b.active = 1")->fetchAll(PDO::FETCH_COLUMN) ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }
}

<?php
declare(strict_types=1);

/** Holds converted Hearn Cash points separately from the spendable Hearn Coin balance. */
final class PointHoldService
{
    /** Economy v3 (owner, 2026-11-30: "adjust … the release on hold amount per complete ads and daily mission"): what one
     *  completed ad or task, and the daily mission, release — dashboard settings hold_release_ad / hold_release_mission
     *  (Economy › Points hold); defaults fit the ad income (3,000 ads ≈ $1; it was 500 each). */
    public const RELEASE_AD_DEFAULT = 20;
    public const RELEASE_MISSION_DEFAULT = 50;
    private const DAILY_LIMIT = 5;
    private const AD_LIMIT = 3;
    private const TASK_LIMIT = 3;
    private const GAP_SECONDS = 120;

    public static function ensureSchema(PDO $db): void
    {
        static $ready = [];
        $key = spl_object_id($db);
        if (isset($ready[$key])) return;
        if ($db->inTransaction()) throw new RuntimeException('Points hold schema must be prepared before a transaction.');
        $db->exec("CREATE TABLE IF NOT EXISTS hf_points_hold (
            user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
            held_points BIGINT UNSIGNED NOT NULL DEFAULT 0,
            migrated_at DATETIME NULL,
            action_day DATE NULL,
            ads_today TINYINT UNSIGNED NOT NULL DEFAULT 0,
            tasks_today TINYINT UNSIGNED NOT NULL DEFAULT 0,
            mission_day DATE NULL,
            last_ad_at DATETIME NULL,
            last_task_at DATETIME NULL,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS hf_points_hold_events (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            user_id BIGINT UNSIGNED NOT NULL,
            event_type VARCHAR(24) NOT NULL,
            amount BIGINT UNSIGNED NOT NULL,
            reference_id VARCHAR(100) NOT NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_hfph_reference (user_id, reference_id),
            KEY idx_hfph_user_day (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $ready[$key] = true;
    }

    public static function today(): string { return date('Y-m-d'); }

    /** Points one release pays: 'mission' once a day, 'ad' / 'task' per completed ad or task (dashboard, 1–100,000). */
    public static function releaseFor(string $action): int
    {
        $s = function_exists('hfSettings') ? hfSettings() : [];
        $v = $action === 'mission' ? ($s['hold_release_mission'] ?? self::RELEASE_MISSION_DEFAULT) : ($s['hold_release_ad'] ?? self::RELEASE_AD_DEFAULT);
        return max(1, min(100000, is_numeric($v) ? (int) $v : ($action === 'mission' ? self::RELEASE_MISSION_DEFAULT : self::RELEASE_AD_DEFAULT)));
    }

    /** Replay the point ledger oldest-first so historic spending reduces only the converted-credit pool. */
    private static function convertedRemaining(PDO $db, int $uid): int
    {
        $q = $db->prepare('SELECT direction,points,event_type FROM hf_point_ledger WHERE user_id=? ORDER BY id ASC');
        $q->execute([$uid]);
        $pools = []; $cursor = 0; $converted = 0;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $points = max(0, (int) $row['points']);
            if ($points === 0) continue;
            if ((string) $row['direction'] === 'credit') {
                $isConversion = (string) $row['event_type'] === 'convert_all';
                $pools[] = ['remaining'=>$points,'converted'=>$isConversion];
                if ($isConversion) $converted += $points;
                continue;
            }
            $spent = $points;
            while ($spent > 0 && isset($pools[$cursor])) {
                $take = min($spent, $pools[$cursor]['remaining']);
                $pools[$cursor]['remaining'] -= $take;
                if ($pools[$cursor]['converted']) $converted -= $take;
                $spent -= $take;
                if ($pools[$cursor]['remaining'] <= 0) $cursor++;
            }
        }
        return max(0, $converted);
    }

    /** Caller holds hf_users.id FOR UPDATE. */
    public static function migrateLocked(PDO $db, int $uid, int $available): array
    {
        $db->prepare('INSERT IGNORE INTO hf_points_hold(user_id) VALUES(?)')->execute([$uid]);
        $q = $db->prepare('SELECT * FROM hf_points_hold WHERE user_id=? FOR UPDATE');
        $q->execute([$uid]); $hold = $q->fetch(PDO::FETCH_ASSOC) ?: [];
        if ($hold && $hold['migrated_at'] === null) {
            $amount = min(max(0, $available), self::convertedRemaining($db, $uid));
            if ($amount > 0) {
                $move = $db->prepare('UPDATE hf_users SET points_balance=points_balance-? WHERE id=? AND points_balance>=?');
                $move->execute([$amount, $uid, $amount]);
                if ($move->rowCount() !== 1) throw new RuntimeException('Available Hearn Coin changed during the hold migration.');
                $db->prepare('UPDATE hf_points_hold SET held_points=held_points+?,migrated_at=NOW() WHERE user_id=?')->execute([$amount, $uid]);
                $balance = (int) $db->query('SELECT points_balance FROM hf_users WHERE id=' . $uid)->fetchColumn();
                self::ledger($db, $uid, 'debit', $amount, $balance, 'conversion_hold_migration', 'legacy-conversions-' . $uid);
                $db->prepare("INSERT INTO hf_points_hold_events(user_id,event_type,amount,reference_id,created_at)
                              VALUES(?,'migration',?,'legacy-conversions',NOW()) ON DUPLICATE KEY UPDATE reference_id=VALUES(reference_id)")
                   ->execute([$uid, $amount]);
            } else {
                $db->prepare('UPDATE hf_points_hold SET migrated_at=NOW() WHERE user_id=?')->execute([$uid]);
            }
            $q->execute([$uid]); $hold = $q->fetch(PDO::FETCH_ASSOC) ?: $hold;
        }
        return $hold;
    }

    /** New cash conversions stay out of available points from the moment they are created. */
    public static function addConversionLocked(PDO $db, int $uid, int $points, string $reference): void
    {
        if ($points <= 0) return;
        $u = $db->prepare('SELECT points_balance FROM hf_users WHERE id=? FOR UPDATE');
        $u->execute([$uid]); $available = (int) $u->fetchColumn();
        self::migrateLocked($db, $uid, $available);
        $check = $db->prepare('SELECT 1 FROM hf_points_hold_events WHERE user_id=? AND reference_id=?');
        $check->execute([$uid, $reference]);
        if ($check->fetchColumn()) return;
        $db->prepare('UPDATE hf_points_hold SET held_points=held_points+? WHERE user_id=?')->execute([$points, $uid]);
        $db->prepare("INSERT INTO hf_points_hold_events(user_id,event_type,amount,reference_id,created_at)
                      VALUES(?,'conversion',?,?,NOW())")->execute([$uid, $points, $reference]);
        // A credit/debit pair preserves the established point-ledger invariant while the available balance stays put.
        $balance = (int) $db->query('SELECT points_balance FROM hf_users WHERE id=' . $uid)->fetchColumn();
        self::ledger($db, $uid, 'credit', $points, $balance + $points, 'convert_all', $reference . ':credit');
        self::ledger($db, $uid, 'debit', $points, $balance, 'conversion_hold', $reference . ':hold');
    }

    private static function ledger(PDO $db, int $uid, string $direction, int $points, int $balance, string $type, string $reference): void
    {
        $db->prepare('INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at)
                      VALUES(?,?,?,?,?,?,NOW())')->execute([$uid, $direction, $points, $balance, $type, $reference]);
    }

    private static function cooldown(PDO $db, int $uid, string $column): int
    {
        if (!in_array($column, ['last_ad_at','last_task_at'], true)) return 0;
        $q = $db->prepare('SELECT GREATEST(0,?-TIMESTAMPDIFF(SECOND,' . $column . ',UTC_TIMESTAMP())) FROM hf_points_hold WHERE user_id=?');
        $q->execute([self::GAP_SECONDS, $uid]); return (int) ($q->fetchColumn() ?: 0);
    }

    private static function formatStateLocked(PDO $db, int $uid, array $hold): array
    {
        $today = self::today();
        $sameDay = (string) ($hold['action_day'] ?? '') === $today;
        $ads = $sameDay ? (int) $hold['ads_today'] : 0;
        $tasks = $sameDay ? (int) $hold['tasks_today'] : 0;
        $total = $ads + $tasks;
        $held = (int) ($hold['held_points'] ?? 0);
        $adWait = self::cooldown($db, $uid, 'last_ad_at');
        $taskWait = self::cooldown($db, $uid, 'last_task_at');
        return [
            'held_points'=>$held, 'release_amount'=>min(self::releaseFor('ad'),$held),
            'release_ad'=>min(self::releaseFor('ad'),$held), 'release_mission'=>min(self::releaseFor('mission'),$held),
            'mission_done'=>(string)($hold['mission_day']??'')===$today,
            'ads_today'=>$ads,'ads_limit'=>self::AD_LIMIT,'ad_cooldown_seconds'=>$adWait,
            'tasks_today'=>$tasks,'tasks_limit'=>self::TASK_LIMIT,'task_cooldown_seconds'=>$taskWait,
            'total_today'=>$total,'total_limit'=>self::DAILY_LIMIT,
            'ad_available'=>$held>0&&$ads<self::AD_LIMIT&&$total<self::DAILY_LIMIT&&$adWait===0,
            'task_available'=>$held>0&&$tasks<self::TASK_LIMIT&&$total<self::DAILY_LIMIT&&$taskWait===0,
        ];
    }

    public static function state(int $uid): array
    {
        $db = getHearnifyDB(); self::ensureSchema($db);
        // Fast path (2026-11-24): the app start reads this for every player. After the one-time transfer, reading needs no
        // row lock and no write — a new Manila day reads as 0 releases; releaseLocked() resets and enforces the limits.
        $fast = $db->prepare('SELECT * FROM hf_points_hold WHERE user_id=?'); $fast->execute([$uid]); $hold = $fast->fetch(PDO::FETCH_ASSOC);
        if ($hold && $hold['migrated_at'] !== null) {
            if ((string) ($hold['action_day'] ?? '') !== self::today()) { $hold['ads_today'] = 0; $hold['tasks_today'] = 0; }
            return self::formatStateLocked($db, $uid, $hold);
        }
        $db->beginTransaction();
        try {
            $u=$db->prepare('SELECT points_balance FROM hf_users WHERE id=? FOR UPDATE');$u->execute([$uid]);$points=$u->fetchColumn();
            if($points===false)throw new DomainException('Sign in again to view your points.');
            $hold=self::migrateLocked($db,$uid,(int)$points);$today=self::today();
            if((string)($hold['action_day']??'')!==$today){$db->prepare('UPDATE hf_points_hold SET action_day=?,ads_today=0,tasks_today=0 WHERE user_id=?')->execute([$today,$uid]);$q=$db->prepare('SELECT * FROM hf_points_hold WHERE user_id=?');$q->execute([$uid]);$hold=$q->fetch(PDO::FETCH_ASSOC)?:$hold;}
            $state=self::formatStateLocked($db,$uid,$hold);$db->commit();return $state;
        } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    /** Read and migrate hold state while the caller's transaction owns the user row lock. */
    public static function stateLocked(PDO $db, int $uid): array
    {
        $u=$db->prepare('SELECT points_balance FROM hf_users WHERE id=? FOR UPDATE');$u->execute([$uid]);$points=$u->fetchColumn();
        if($points===false)throw new DomainException('Sign in again to view your points.');
        $hold=self::migrateLocked($db,$uid,(int)$points);$today=self::today();
        if((string)($hold['action_day']??'')!==$today){
            $db->prepare('UPDATE hf_points_hold SET action_day=?,ads_today=0,tasks_today=0 WHERE user_id=?')->execute([$today,$uid]);
            $q=$db->prepare('SELECT * FROM hf_points_hold WHERE user_id=?');$q->execute([$uid]);$hold=$q->fetch(PDO::FETCH_ASSOC)?:$hold;
        }
        return self::formatStateLocked($db,$uid,$hold);
    }

    /** Call only after the existing transaction has acquired the hf_users row lock. */
    public static function releaseLocked(PDO $db, int $uid, string $action): array
    {
        if(!in_array($action,['mission','ad','task'],true))throw new DomainException('Unknown hold release action.');
        $u=$db->prepare('SELECT points_balance FROM hf_users WHERE id=? FOR UPDATE');$u->execute([$uid]);$points=$u->fetchColumn();
        if($points===false)throw new DomainException('Sign in again to release points.');
        $hold=self::migrateLocked($db,$uid,(int)$points);$today=self::today();
        if((string)($hold['action_day']??'')!==$today){$db->prepare('UPDATE hf_points_hold SET action_day=?,ads_today=0,tasks_today=0 WHERE user_id=?')->execute([$today,$uid]);$q=$db->prepare('SELECT * FROM hf_points_hold WHERE user_id=?');$q->execute([$uid]);$hold=$q->fetch(PDO::FETCH_ASSOC)?:$hold;}
        $state=self::formatStateLocked($db,$uid,$hold);
        if((int)$state['held_points']<=0)return ['ok'=>false,'msg'=>'There are no converted points on hold.','state'=>$state];
        if($action==='mission'&&$state['mission_done'])return ['ok'=>true,'released'=>0,'duplicate'=>true,'state'=>$state];
        if($action==='ad'&&empty($state['ad_available']))return ['ok'=>false,'msg'=>'The watch-ad release is cooling down or has reached today’s limit.','state'=>$state];
        if($action==='task'&&empty($state['task_available']))return ['ok'=>false,'msg'=>'The AdsGram task release is cooling down or has reached today’s limit.','state'=>$state];
        $amount=min(self::releaseFor($action),(int)$state['held_points']);
        $db->prepare('UPDATE hf_users SET points_balance=points_balance+? WHERE id=?')->execute([$amount,$uid]);
        $balance=(int)$db->query('SELECT points_balance FROM hf_users WHERE id='.$uid)->fetchColumn();
        $db->prepare('UPDATE hf_points_hold SET held_points=held_points-? WHERE user_id=? AND held_points>=?')->execute([$amount,$uid,$amount]);
        if($action==='mission')$db->prepare('UPDATE hf_points_hold SET mission_day=? WHERE user_id=?')->execute([$today,$uid]);
        elseif($action==='ad')$db->prepare('UPDATE hf_points_hold SET action_day=?,ads_today=?,last_ad_at=UTC_TIMESTAMP() WHERE user_id=?')->execute([$today,(int)$state['ads_today']+1,$uid]);
        else $db->prepare('UPDATE hf_points_hold SET action_day=?,tasks_today=?,last_task_at=UTC_TIMESTAMP() WHERE user_id=?')->execute([$today,(int)$state['tasks_today']+1,$uid]);
        $seq=$action==='ad'?(int)$state['ads_today']+1:($action==='task'?(int)$state['tasks_today']+1:'once');
        $ref='hold-release:'.$action.':'.$today.':'.$seq;
        $db->prepare('INSERT INTO hf_points_hold_events(user_id,event_type,amount,reference_id,created_at) VALUES(?,?,?,?,NOW())')->execute([$uid,$action,$amount,$ref]);
        self::ledger($db,$uid,'credit',$amount,$balance,'conversion_hold_release',$ref);
        $q=$db->prepare('SELECT * FROM hf_points_hold WHERE user_id=?');$q->execute([$uid]);$hold=$q->fetch(PDO::FETCH_ASSOC)?:$hold;
        return ['ok'=>true,'released'=>$amount,'state'=>self::formatStateLocked($db,$uid,$hold)];
    }

    /** Run a verified watch-ad release atomically when no reward transaction is already open. */
    public static function release(int $uid, string $action): array
    {
        $db=getHearnifyDB();self::ensureSchema($db);$db->beginTransaction();
        try{$result=self::releaseLocked($db,$uid,$action);$db->commit();return $result;}
        catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
    }

    /** Release mission credit outside a reward claim; idempotent by Manila day. */
    public static function releaseMissionIfComplete(int $uid, int $percent): void
    {
        if($uid<=0||$percent<100||!hfHasDatabase())return;
        try{self::release($uid,'mission');}
        catch(Throwable $e){error_log('Hearnify point-hold mission release: '.$e->getMessage());}
    }
}

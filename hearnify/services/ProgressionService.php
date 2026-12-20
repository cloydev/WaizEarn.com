<?php
declare(strict_types=1);

final class ProgressionService
{
    private static ?bool $weeklySchemaReady = null;

    /**
     * ── The weekly friend window ──────────────────────────────────────────
     * A friend belongs to the Monday–Sunday week they were INVITED in
     * (hf_referrals.created_at), and still has to qualify (3 claimed listen
     * cycles) before they count at all. Their listening only counts while it
     * happens inside that same week. Friends invited in earlier weeks never
     * feed a later week — the only thing that crosses a Monday is a retained
     * bundle the user claims explicitly (see retention below).
     *
     * These two statements are the single definition of that window; the
     * leaderboard, the weekly tasks and the retention snapshot all use them,
     * so they can never drift apart again.
     */
    private const WEEK_INVITE_COUNT_SQL = 'SELECT COUNT(*) FROM hf_referrals
        WHERE inviter_user_id=? AND qualified_at IS NOT NULL AND created_at>=? AND created_at<? AND qualified_at<?';

    private const WEEK_FRIEND_SECONDS_SQL = "SELECT COALESCE(SUM(s.valid_seconds),0)
        FROM hf_referrals r
        JOIN hf_listen_sessions s ON s.user_id=r.invited_user_id AND s.status<>'rejected'
             AND s.started_at>=? AND s.started_at<?
        WHERE r.inviter_user_id=? AND r.qualified_at IS NOT NULL AND r.created_at>=? AND r.created_at<? AND r.qualified_at<?";

    /** Ranks 1..RANKED_CUTOFF are paid; everyone below retains instead. */
    public const RANKED_CUTOFF = 30;

    /** A retained bundle unlocks this long after its week closed. */
    public const RETAIN_UNLOCK_DAYS = 3;

    public static function login(array $user): void
    {
        if (!hfHasDatabase()) return;
        $db=getHearnifyDB();$uid=(int)$user['id'];
        $db->prepare("INSERT INTO hf_activity_daily(user_id,activity_date,logins) VALUES(?,CURDATE(),1) ON DUPLICATE KEY UPDATE logins=GREATEST(logins,1)")->execute([$uid]);
        // Visiting records activity, but only a claimed five-song check-in earns a day.
        $db->prepare("UPDATE hf_users u LEFT JOIN hf_streaks s ON s.user_id=u.id
                         SET u.login_streak=CASE WHEN s.last_stamp_date>=CURDATE()-INTERVAL 1 DAY
                                                THEN s.current_days ELSE 0 END,
                             u.last_login_date=CURDATE()
                       WHERE u.id=?")->execute([$uid]);
    }

    public static function activity(int $userId,string $metric,int $amount=1): void
    {
        if(!hfHasDatabase()||$userId<=0||$amount<=0)return;
        $columns=['listen_seconds','ads_watched','invites','daily_tasks_completed'];
        if(!in_array($metric,$columns,true))return;
        getHearnifyDB()->prepare("INSERT INTO hf_activity_daily(user_id,activity_date,{$metric}) VALUES(?,CURDATE(),?) ON DUPLICATE KEY UPDATE {$metric}={$metric}+VALUES({$metric})")->execute([$userId,$amount]);
    }

    /**
     * Sum server-verified listening seconds in a time window.
     *
     * Heartbeats persist valid_seconds on the session row, so a real but
     * unfinished minute (or a track change before the ring fills) still counts
     * toward listening missions. Completed cycle rows remain a recovery source
     * for older sessions and interrupted aggregate writes; both ledgers describe
     * the same playback, so use the larger total instead of adding them.
     */
    public static function listenSecondsBetween(PDO $db, int $uid, string $start, string $end): ?int
    {
        if ($uid <= 0) return 0;
        $sessionSeconds = null;
        try {
            $q = $db->prepare("SELECT COALESCE(SUM(s.valid_seconds),0) FROM hf_listen_sessions s
                WHERE s.user_id=? AND s.started_at>=? AND s.started_at<? AND s.status<>'rejected'");
            $q->execute([$uid, $start, $end]);
            $sessionSeconds = max(0, (int) floor((float) $q->fetchColumn()));
        } catch (Throwable $e) {
            // Older installations can still use the completed-cycle ledger.
        }
        try {
            $q = $db->prepare("SELECT COALESCE(SUM(cycle_seconds),0) FROM hf_listen_cycles
                WHERE user_id=? AND status IN ('ready','claimed')
                  AND COALESCE(ready_at,claimed_at)>=? AND COALESCE(ready_at,claimed_at)<?");
            $q->execute([$uid, $start, $end]);
            $cycleSeconds = max(0, (int) $q->fetchColumn());
            return $sessionSeconds === null ? $cycleSeconds : max($sessionSeconds, $cycleSeconds);
        } catch (Throwable $e) {
            return $sessionSeconds;
        }
    }

    public static function qualifyReferral(int $invitedUserId): void
    {
        if(!hfHasDatabase())return;$db=getHearnifyDB();$ref=$db->prepare('SELECT * FROM hf_referrals WHERE invited_user_id=? FOR UPDATE');$ref->execute([$invitedUserId]);$row=$ref->fetch();if(!$row)return;$count=$db->prepare("SELECT COUNT(*) FROM hf_listen_cycles WHERE user_id=? AND status IN ('ready','claimed')");$count->execute([$invitedUserId]);$cycles=(int)$count->fetchColumn();$newly=$cycles>=3&&empty($row['qualified_at']);
        // Invite guard (2026-11-13): a friend on the inviter's phone, a second account on a phone or an emulator never
        // qualifies, so it counts nowhere; 'wait' (no device on record yet) is decided on a later listen.
        if($newly&&class_exists('InviteGuardService')&&InviteGuardService::check($db,$row)!=='')$newly=false;
        $db->prepare('UPDATE hf_referrals SET qualified_cycles=?,qualified_at=IF(?=1,COALESCE(qualified_at,NOW()),qualified_at) WHERE id=?')->execute([$cycles,$newly?1:0,(int)$row['id']]);if($newly)self::activity((int)$row['inviter_user_id'],'invites',1);
    }

    private static function period(array $task,?array $season): string
    { return $task['scope']==='daily'?date('Y-m-d'):('week-'.(string)($season['week_key']??date('o-W'))); }

    /** Weekly season-task board: Monday 00:00 through the next Monday. */
    private static function weeklySeason(PDO $db): array
    {
        $tz=new DateTimeZone('Asia/Manila');$start=(new DateTimeImmutable('now',$tz))->modify('monday this week')->setTime(0,0);$end=$start->modify('+7 days');
        // The week boundaries need no database, so compute them first and skip
        // only the self-healing DDL when a caller already has a transaction
        // open — DDL implicit-commits and would end it underneath them.
        if($db->inTransaction()){
            return ['id'=>0,'week_key'=>$start->format('o-W'),'name'=>'Weekly Tasks','starts_at'=>$start->format('Y-m-d H:i:s'),'ends_at'=>$end->format('Y-m-d H:i:s')];
        }
        try{
            // This method runs for every bootstrap. Replaying ALTER/CREATE on
            // every app open takes metadata locks and was the largest source
            // of the long Telegram loading screen. Probe once per request and
            // only run the installer for an incomplete/older database.
            if (self::$weeklySchemaReady === null) {
                $q=$db->query("SELECT
                    (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hf_task_definitions' AND COLUMN_NAME IN ('secondary_metric','secondary_target'))=2
                    AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('hf_weekly_progress_rewards','hf_weekly_progress_claims'))=2");
                self::$weeklySchemaReady=(bool)$q->fetchColumn();
            }
            if(self::$weeklySchemaReady){
                return ['id'=>0,'week_key'=>$start->format('o-W'),'name'=>'Weekly Tasks','starts_at'=>$start->format('Y-m-d H:i:s'),'ends_at'=>$end->format('Y-m-d H:i:s')];
            }
            $db->exec("ALTER TABLE hf_task_definitions ADD COLUMN IF NOT EXISTS secondary_metric VARCHAR(40) NULL AFTER target_value, ADD COLUMN IF NOT EXISTS secondary_target INT UNSIGNED NOT NULL DEFAULT 0 AFTER secondary_metric");
            $db->exec("ALTER TABLE hf_task_definitions MODIFY reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points'");
            $db->exec("ALTER TABLE hf_task_claims MODIFY reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points'");
            $db->exec("INSERT INTO hf_task_definitions
                (scope,task_key,title,metric,target_value,reward_type,reward_amount,icon_key,sort_order,active)
                VALUES ('season','get_codes_20','Collect 10 Get Codes','get_codes',10,'points',5000,'record',5,1)
                ON DUPLICATE KEY UPDATE title=VALUES(title),metric=VALUES(metric),target_value=VALUES(target_value),active=1");
            $db->exec("CREATE TABLE IF NOT EXISTS hf_weekly_progress_rewards (percent TINYINT UNSIGNED PRIMARY KEY,reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points',reward_amount DECIMAL(14,2) UNSIGNED NOT NULL DEFAULT 0,label VARCHAR(60) NOT NULL DEFAULT '',active TINYINT(1) NOT NULL DEFAULT 1) ENGINE=InnoDB");
            $db->exec("ALTER TABLE hf_weekly_progress_rewards MODIFY reward_type ENUM('points','cash','tickets','streak') NOT NULL DEFAULT 'points'");
            $db->exec("CREATE TABLE IF NOT EXISTS hf_weekly_progress_claims (user_id BIGINT UNSIGNED NOT NULL,week_key VARCHAR(20) NOT NULL,percent TINYINT UNSIGNED NOT NULL,claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(user_id,week_key,percent)) ENGINE=InnoDB");
            $db->exec("INSERT IGNORE INTO hf_weekly_progress_rewards(percent,reward_type,reward_amount,label,active) VALUES (100,'cash',250,'Finish every weekly task',1)");
            $db->exec("UPDATE hf_weekly_progress_rewards SET reward_amount=250,label='Finish every weekly task' WHERE percent=100 AND reward_type='cash' AND reward_amount=5 AND label='Weekly complete'");
            self::$weeklySchemaReady=true;
        }catch(Throwable $e){}
        return ['id'=>0,'week_key'=>$start->format('o-W'),'name'=>'Weekly Tasks','starts_at'=>$start->format('Y-m-d H:i:s'),'ends_at'=>$end->format('Y-m-d H:i:s')];
    }

    private static function weeklyMetric(PDO $db,int $uid,string $metric,array $season,array $stats): int
    {
        // Both friend metrics are scoped to friends INVITED inside this
        // Monday–Sunday week (hf_referrals.created_at), never to the whole
        // referral history. friends_listen_minutes used to filter only the
        // listening date, so a friend invited weeks ago still fed this week's
        // total — the leaderboard and this task disagreed with each other.
        if($metric==='bonus_tasks'){require_once dirname(__DIR__,2).'/shared/bonus-popup.php';return waizBonusTaskCount($db,$uid,$season['starts_at'],$season['ends_at'],false,'hearnify');}
        if($metric==='invites'){$q=$db->prepare(self::WEEK_INVITE_COUNT_SQL);$q->execute([$uid,$season['starts_at'],$season['ends_at'],$season['ends_at']]);return(int)$q->fetchColumn();}
        if($metric==='friends_listen_minutes'){$q=$db->prepare(self::WEEK_FRIEND_SECONDS_SQL);$q->execute([$season['starts_at'],$season['ends_at'],$uid,$season['starts_at'],$season['ends_at'],$season['ends_at']]);return(int)floor((int)$q->fetchColumn()/60);}
        if($metric==='checkins'){
            $q=$db->prepare('SELECT COUNT(*) FROM hf_daily_progress
                                WHERE user_id=? AND checkin_at IS NOT NULL
                                  AND progress_date>=DATE(?) AND progress_date<DATE(?)');
            $q->execute([$uid,$season['starts_at'],$season['ends_at']]);
            return(int)$q->fetchColumn();
        }
        // Finished Pulse runs count even when the player skips the result reward.
        if($metric==='pulse_runs'||$metric==='pulse'){
            return class_exists('PulseService')?PulseService::runsBetween($db,$uid,$season['starts_at'],$season['ends_at']):0;
        }
        if($metric==='get_codes'){
            try {
                GetCodeService::ensureSchema($db);
                $q=$db->prepare("SELECT COUNT(*) FROM hf_code_runs
                                  WHERE user_id=? AND status='claimed'
                                    AND claimed_at>=? AND claimed_at<?");
                $q->execute([$uid,$season['starts_at'],$season['ends_at']]);
                return (int)$q->fetchColumn();
            } catch (Throwable $e) { return 0; }
        }
        if($metric==='listen_minutes'){
            $seconds=self::listenSecondsBetween($db,$uid,$season['starts_at'],$season['ends_at']);
            return(int)floor(($seconds??(int)($stats['listen_seconds']??0))/60);
        }
        // Reward breaks and Boosts are counted from consumed server-issued
        // claims, so the weekly cards cannot be advanced by client counters.
        if(in_array($metric,['reward_breaks','ads','ads_watched','ad_watched','ad_views','rewarded_ads'],true)){
            try{$q=$db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE user_id=? AND status='consumed' AND consumed_at>=? AND consumed_at<?");
                $q->execute([$uid,$season['starts_at'],$season['ends_at']]);return(int)$q->fetchColumn();}catch(Throwable $e){return 0;}
        }
        if(in_array($metric,['boost','boosts','listen_boost','listen_boosts'],true)){
            try{$q=$db->prepare("SELECT COUNT(*) FROM hf_ad_claims WHERE user_id=? AND placement='listen_boost' AND status='consumed' AND consumed_at>=? AND consumed_at<?");
                $q->execute([$uid,$season['starts_at'],$season['ends_at']]);return(int)$q->fetchColumn();}catch(Throwable $e){return 0;}
        }
        return(int)($stats[$metric]??0);
    }

    /**
     * Progress toward the single weekly completion reward.
     *
     * Progress is the AVERAGE of the core tasks' own progress (each capped at
     * 100, a claimed or claimable task counts as 100) — so a listener halfway
     * through every task is at 50%, not at 0 of 3. The invite card pays its own
     * reward and stays out of the average, exactly as before.
     *
     * Both objectives of a card must be met. Invite cards pay separately and
     * stay outside the core-task average.
     */
    public static function weeklyPercent(array $tasks): int
    {
        $core = array_values(array_filter($tasks, fn($t) => (string) ($t['metric'] ?? '') !== 'invites'));
        if (!$core) return 0;
        $sum = 0;
        foreach ($core as $t) {
            $p = (!empty($t['claimed']) || !empty($t['claimable'])) ? 100 : (int) ($t['percent'] ?? 0);
            $sum += max(0, min(100, $p));
        }
        return (int) floor($sum / count($core));
    }

    private static function weeklyRewards(PDO $db,int $uid,array $season,array $tasks): array
    {
        $core = array_values(array_filter($tasks, fn($t) => (string) ($t['metric'] ?? '') !== 'invites'));
        $done = count(array_filter($core, fn($t) => !empty($t['claimed']) || !empty($t['claimable'])));
        $pct  = self::weeklyPercent($tasks);
        // ONE prize (operator, 2026-09-22): the 100% row, paid when every core
        // task is done. The invite card pays its own bonus outside it.
        $rows = $db->query('SELECT * FROM hf_weekly_progress_rewards WHERE active=1 AND percent=100')->fetchAll() ?: [];
        $q = $db->prepare('SELECT percent FROM hf_weekly_progress_claims WHERE user_id=? AND week_key=?');
        $q->execute([$uid, $season['week_key']]);
        $claimed = array_flip(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN) ?: []));
        $out = [];
        foreach ($rows as $row) {
            $p = (int) $row['percent'];
            // Hearn Cash v2 (2026-11-20): the cash prize is shown as what it pays now — 500 Hearn Cash + a ×2 boost for 3 days.
            $hcWeekly = $row['reward_type'] === 'cash' && class_exists('HearnRunService') && HearnRunService::on();
            $out[] = [
                'percent' => $p, 'label' => $hcWeekly ? 'Finish every weekly task: ' . HearnRunService::weeklyLabel() : (string) $row['label'],
                'reward' => $hcWeekly ? ['type' => 'hc', 'amount' => (float) HearnRunService::settings()['weekly_hc'], 'note' => HearnRunService::weeklyLabel()] : ['type' => $row['reward_type'], 'amount' => (float) $row['reward_amount']],
                'progress' => $pct, 'required_tasks' => max(1, count($core)), 'completed_tasks' => $done,
                'claimed' => isset($claimed[$p]), 'claimable' => $done >= max(1, count($core)) && !isset($claimed[$p]),
            ];
        }
        return $out;
    }
    /** Development/demo missions so the Daily task screen is testable without a DB. */
    private static function demoState(): array
    {
        $d=$_SESSION['hf_demo'] ?? [];
        $listened=(int)($d['daily_done'] ?? 3);
        $mk=static function(int $id,string $title,string $metric,int $progress,int $target,string $icon,string $type,float $amount,bool $paysReward=true,bool $optional=false,?array $secondary=null): array {
            $progress=min($progress,$target);
            $percent=(int)floor($progress/max(1,$target)*100);
            if($secondary){$secondary['progress']=min((int)($secondary['progress']??0),(int)$secondary['target']);$percent=min($percent,(int)floor($secondary['progress']/max(1,(int)$secondary['target'])*100));}
            $met=$progress>=$target&&(!$secondary||(int)$secondary['progress']>=(int)$secondary['target']);
            return ['id'=>$id,'metric'=>$metric,'title'=>$title,'icon'=>$icon,
                'progress'=>$progress,'target'=>$target,
                'percent'=>$percent,'optional'=>$optional,'secondary'=>$secondary,
                'claimable'=>$met,'claimed'=>false,
                'reward'=>$paysReward?['type'=>$type,'amount'=>$amount]:null];
        };
        $daily=[
            $mk(9101,'Listen to 15 songs','listen_songs',$listened,15,'record','points',1500),
            $mk(9102,'Finish 5 Listen Rings','listen_cycles',$listened,5,'daily','points',800),
            $mk(9104,'Invite 1 friend','invites',0,1,'invite','points',5000),
        ];
        $season=['id'=>1,'name'=>'This Week','ends_at'=>date('Y-m-d H:i:s',strtotime('+21 days')),'tasks'=>[
            $mk(9200,'Collect 10 Get Codes','get_codes',7,10,'record','points',5000,false),
            $mk(9203,'Complete 30 bonus tasks or view tasks','bonus_tasks',4,30,'golden','points',0,false),
            $mk(9201,'Season listener','listen_minutes',82,300,'record','points',10000,false),
            $mk(9202,'Invite 50 friends · crew listens 300 min','invites',0,50,'invite','points',100000,true,true,['metric'=>'friends_listen_minutes','progress'=>0,'target'=>300]),
            $mk(9204,'Play Pulse 30x','pulse_runs',0,30,'pulse','points',0,false),
            $mk(9205,'Watch 20 reward breaks','reward_breaks',3,20,'gift','points',0,false),
            $mk(9206,'Collect 6 streaks','checkins',0,6,'streak','points',0,false),
        ]];
        return ['daily'=>$daily,'season'=>$season];
    }

    /** Score ad and Boost tasks from completed server records, never client input. */
    private static function dailyMetric(PDO $db, int $uid, string $metric, array $day): int
    {
        if ($metric === 'bonus_tasks') {
            require_once dirname(__DIR__, 2) . '/shared/bonus-popup.php';
            return waizBonusTaskCount($db, $uid, date('Y-m-d') . ' 00:00:00', date('Y-m-d', strtotime('tomorrow')) . ' 00:00:00', false, 'hearnify');
        }
        if ($metric === 'listen_minutes') {
            $start=date('Y-m-d 00:00:00');
            $end=date('Y-m-d',strtotime('tomorrow')).' 00:00:00';
            $seconds=self::listenSecondsBetween($db,$uid,$start,$end);
            return (int) floor(($seconds??(int)($day['listen_seconds']??0))/60);
        }
        if ($metric === 'pulse' || $metric === 'pulse_runs') return class_exists('PulseService') ? PulseService::runsToday($db, $uid) : 0;

        if (in_array($metric, ['boost', 'boosts', 'listen_boost', 'listen_boosts'], true)) {
            try {
                $q = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims
                    WHERE user_id=? AND placement='listen_boost' AND status='consumed' AND consumed_at>=CURDATE()");
                $q->execute([$uid]);
                return (int) $q->fetchColumn();
            } catch (Throwable $e) { return 0; }
        }

        if (in_array($metric, ['ads', 'ads_watched', 'ad_watched', 'ad_views', 'rewarded_ads', 'reward_breaks'], true)) {
            // Consumed claims survive a crash before activity_daily is updated.
            try {
                $q = $db->prepare("SELECT COUNT(*) FROM hf_ad_claims
                    WHERE user_id=? AND status='consumed' AND consumed_at>=CURDATE()");
                $q->execute([$uid]);
                return (int) $q->fetchColumn();
            } catch (Throwable $e) { return 0; }
        }

        return (int) ($day[$metric] ?? 0);
    }

    public static function state(array $user): array
    {
        if(!hfHasDatabase())return self::demoState();
        $db=getHearnifyDB();$uid=(int)$user['id'];
        $season=self::weeklySeason($db);
        $db->exec("INSERT IGNORE INTO hf_task_definitions(scope,task_key,title,metric,target_value,reward_type,reward_amount,icon_key,sort_order,active) VALUES('season','bonus_tasks_30','Complete 30 bonus tasks or view tasks','bonus_tasks',30,'points',0,'golden',6,1)");
        $today=$db->prepare('SELECT * FROM hf_activity_daily WHERE user_id=? AND activity_date=CURDATE()');$today->execute([$uid]);$day=$today->fetch()?:[];
        $seasonStats=['listen_seconds'=>0,'ads_watched'=>0,'invites'=>0,'logins'=>0,'daily_tasks_completed'=>0,'get_codes'=>0];
        $s=$db->prepare('SELECT COALESCE(SUM(listen_seconds),0) listen_seconds,COALESCE(SUM(ads_watched),0) ads_watched,COALESCE(SUM(invites),0) invites,COALESCE(SUM(logins),0) logins,COALESCE(SUM(daily_tasks_completed),0) daily_tasks_completed FROM hf_activity_daily WHERE user_id=? AND activity_date>=DATE(?) AND activity_date<DATE(?)');$s->execute([$uid,$season['starts_at'],$season['ends_at']]);$seasonStats=$s->fetch()?:$seasonStats;
        $tasks=$db->query("SELECT * FROM hf_task_definitions WHERE active=1 ORDER BY scope,sort_order,id")->fetchAll()?:[];
        // Upload tasks died with the upload feature; rewarded-ad objectives
        // work again through AdGateService and remain visible on both boards.
        $tasks=array_values(array_filter($tasks,fn($t)=>($t['metric']??'')!=='uploads'
            &&($t['secondary_metric']??'')!=='uploads'));
        $claims=$db->prepare('SELECT task_id,period_key FROM hf_task_claims WHERE user_id=?');$claims->execute([$uid]);$claimed=[];foreach($claims->fetchAll()?:[] as $c)$claimed[$c['task_id'].'|'.$c['period_key']]=true;
        $out=['daily'=>[],'season'=>['id'=>0,'week_key'=>$season['week_key'],'name'=>$season['name'],'starts_at'=>$season['starts_at'],'ends_at'=>$season['ends_at'],'tasks'=>[]]];
        foreach ($tasks as $task) {
            $daily = $task['scope'] === 'daily';
            $metric = (string) $task['metric'];
            $progress = $daily ? self::dailyMetric($db,$uid,$metric,$day) : self::weeklyMetric($db,$uid,$metric,$season,$seasonStats);
            $target = max(1,(int)$task['target_value']);
            $period = self::period($task,$season);
            $secondaryMetric = (string)($task['secondary_metric']??'');
            $secondaryTarget = (int)($task['secondary_target']??0);
            $secondaryProgress = $secondaryTarget > 0
                ? ($daily ? self::dailyMetric($db,$uid,$secondaryMetric,$day) : self::weeklyMetric($db,$uid,$secondaryMetric,$season,$seasonStats)) : 0;
            $met = $progress >= $target && ($secondaryTarget < 1 || $secondaryProgress >= $secondaryTarget);
            $percent = min(100,(int)floor($progress/$target*100));
            if ($secondaryTarget > 0) $percent = min($percent,(int)floor($secondaryProgress/$secondaryTarget*100));
            $reward = !$daily && $metric !== 'invites' ? null : ['type'=>$task['reward_type'],'amount'=>(float)$task['reward_amount']];
            $row = ['id'=>(int)$task['id'],'metric'=>$metric,'title'=>$task['title'],'icon'=>$task['icon_key'],
                'progress'=>$progress,'target'=>$target,'percent'=>$percent,
                'optional'=>$metric==='invites',
                'secondary'=>$secondaryTarget>0?['metric'=>$secondaryMetric,'progress'=>$secondaryProgress,'target'=>$secondaryTarget]:null,
                'claimable'=>$met&&!isset($claimed[$task['id'].'|'.$period]),'claimed'=>isset($claimed[$task['id'].'|'.$period]),'reward'=>$reward];
            if ($daily) $out['daily'][]=$row; else $out['season']['tasks'][]=$row;
        }
        $out['season']['progress_rewards']=self::weeklyRewards($db,$uid,$season,$out['season']['tasks']);
        $out['season']['percent']=self::weeklyPercent($out['season']['tasks']);
        return $out;
    }

    public static function claim(array $user,int $taskId): array
    {
        if(!hfHasDatabase())throw new DomainException('DATABASE_REQUIRED');$state=self::state($user);$all=array_merge($state['daily']??[],$state['season']['tasks']??[]);$found=null;foreach($all as $task)if($task['id']===$taskId)$found=$task;
        if(!$found||!$found['claimable'])throw new DomainException('TASK_NOT_READY');
        $db=getHearnifyDB();$uid=(int)$user['id'];$row=$db->prepare('SELECT * FROM hf_task_definitions WHERE id=? AND active=1');$row->execute([$taskId]);$def=$row->fetch();if(!$def)throw new DomainException('TASK_NOT_FOUND');
        $season=$state['season'];$period=self::period($def,$season);
        $paysReward=($def['scope']!=='season'||(string)$def['metric']==='invites');
        $claimType=$paysReward?(string)$def['reward_type']:'points';
        $claimAmount=$paysReward?(float)$def['reward_amount']:0.0;
        $db->beginTransaction();try{$db->prepare('INSERT INTO hf_task_claims(user_id,task_id,period_key,reward_type,reward_amount) VALUES(?,?,?,?,?)')->execute([$uid,$taskId,$period,$claimType,$claimAmount]);
            $ref='task-'.$uid.'-'.$taskId.'-'.$period;$type=(string)$def['reward_type'];$amount=(float)$def['reward_amount'];
            if($paysReward){
                if($type==='points'){$db->prepare('UPDATE hf_users SET points_balance=points_balance+? WHERE id=?')->execute([(int)$amount,$uid]);$balance=(int)$db->query('SELECT points_balance FROM hf_users WHERE id='.$uid)->fetchColumn();$db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,'task_claim',?,NOW())")->execute([$uid,(int)$amount,$balance,$ref]);$_SESSION['hf_user']['points']=$balance;}
                elseif($type==='tickets'){$db->prepare('UPDATE hf_users SET tickets_balance=tickets_balance+? WHERE id=?')->execute([(int)$amount,$uid]);$balance=(int)$db->query('SELECT tickets_balance FROM hf_users WHERE id='.$uid)->fetchColumn();$db->prepare("INSERT INTO hf_ticket_ledger(user_id,direction,tickets,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,'task_claim',?,NOW())")->execute([$uid,(int)$amount,$balance,$ref]);}
                elseif($type==='streak'){StreakService::creditIn($db,$uid,(int)$amount,'task_claim',$ref);}
                // Hearn Cash v2 (2026-11-19): a task's cash reward becomes minutes of running, claimed on the player.
                elseif(class_exists('HearnRunService')&&HearnRunService::on()){HearnRunService::grant($db,$uid,'other',HearnRunService::minutesFor('other'),$ref);}
                else{$db->prepare('UPDATE hf_users SET cash_balance=cash_balance+? WHERE id=?')->execute([$amount,$uid]);$cash=(float)$db->query('SELECT cash_balance FROM hf_users WHERE id='.$uid)->fetchColumn();$db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id) VALUES(?,'credit',?,?,'task_claim',?)")->execute([$uid,$amount,$cash,$ref]);}
            }
            if($def['scope']==='daily')self::activity($uid,'daily_tasks_completed',1);$db->commit();return ['reward_type'=>$paysReward?$def['reward_type']:'none','reward_amount'=>$paysReward?(float)$def['reward_amount']:0,'progress_only'=>!$paysReward];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')throw new DomainException('TASK_ALREADY_CLAIMED');throw$e;}
    }

    /** Claim the weekly completion reward after all active core cards are met. */
    public static function claimWeeklyProgress(array $user,int $percent): array
    {
        if(!hfHasDatabase())throw new DomainException('DATABASE_REQUIRED');$state=self::state($user);$season=$state['season']??null;if(!$season)throw new DomainException('NO_WEEKLY_BOARD');$reward=null;foreach($season['progress_rewards']??[] as $r)if((int)$r['percent']===$percent)$reward=$r;if(!$reward||empty($reward['claimable']))throw new DomainException('WEEKLY_REWARD_NOT_READY');
        $db=getHearnifyDB();$uid=(int)$user['id'];$type=(string)$reward['reward']['type'];$amount=(float)$reward['reward']['amount'];$db->beginTransaction();try{
            $db->prepare('INSERT INTO hf_weekly_progress_claims(user_id,week_key,percent) VALUES(?,?,?)')->execute([$uid,$season['week_key'],$percent]);
            $ref='weekly-progress-'.$uid.'-'.$season['week_key'].'-'.$percent;
            if($type==='points'){$db->prepare('UPDATE hf_users SET points_balance=points_balance+? WHERE id=?')->execute([(int)$amount,$uid]);$bal=(int)$db->query('SELECT points_balance FROM hf_users WHERE id='.$uid)->fetchColumn();$db->prepare("INSERT INTO hf_point_ledger(user_id,direction,points,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,'weekly_progress',?,NOW())")->execute([$uid,(int)$amount,$bal,$ref]);}
            elseif($type==='tickets'){$db->prepare('UPDATE hf_users SET tickets_balance=tickets_balance+? WHERE id=?')->execute([(int)$amount,$uid]);$bal=(int)$db->query('SELECT tickets_balance FROM hf_users WHERE id='.$uid)->fetchColumn();$db->prepare("INSERT INTO hf_ticket_ledger(user_id,direction,tickets,balance_after,event_type,reference_id,created_at) VALUES(?,'credit',?,?,'weekly_progress',?)")->execute([$uid,(int)$amount,$bal,$ref]);}
            elseif($type==='streak'){StreakService::creditIn($db,$uid,(int)$amount,'weekly_progress',$ref);}
            // Hearn Cash v2 (owner, 2026-11-19): "weekly task complete is = 1 hour running hearncash".
            // Hearn Cash v2 (owner, 2026-11-20): all weekly tasks = 500 Hearn Cash + a ×2 boost of running for 3 days.
            elseif(class_exists('HearnRunService')&&HearnRunService::on()){$hcGot=HearnRunService::weeklyReward($db,$uid,$ref);$type='hc';$amount=(float)$hcGot['hc'];}
            else{$db->prepare('UPDATE hf_users SET cash_balance=cash_balance+? WHERE id=?')->execute([$amount,$uid]);$bal=(float)$db->query('SELECT cash_balance FROM hf_users WHERE id='.$uid)->fetchColumn();$db->prepare("INSERT INTO hf_cash_ledger(user_id,direction,amount,balance_after,event_type,reference_id) VALUES(?,'credit',?,?,'weekly_progress',?)")->execute([$uid,$amount,$bal,$ref]);}
            $db->commit();
            // A finished Weekly Tasks board can finish a stage of the listener's Hearn Cash request.
            if(class_exists('PayoutTaskService',false))PayoutTaskService::touch($uid);
            return['reward_type'=>$type,'reward_amount'=>$amount];
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();if($e instanceof PDOException&&$e->getCode()==='23000')throw new DomainException('WEEKLY_REWARD_CLAIMED');throw$e;}
    }

    /**
     * THE MONTHLY INVITE LEAGUE — standings as the ranking screen draws them.
     * (It was a Monday–Sunday league until 2026-09-11.)
     *
     * Score: qualified friends INVITED this calendar month (Asia/Manila), then
     * those friends' verified listening inside the same month, plus any
     * retained bundle claimed into this month. A friend's contribution expires
     * when their month closes: friends invited in earlier months never count
     * again. League bots (dashboard-managed) take part like anyone else and are
     * indistinguishable in the payload. Places 1–30 carry the prizes in
     * hf_ranking_rewards; RankingService settles and pays them at month end.
     */
    public static function ranking(array $user): array
    {
        $meBlank=['rank'=>0,'name'=>hfDisplayName($user),'avatar'=>$user['photo_url']??null,'invites'=>0,'minutes'=>0,'carry_invites'=>0,'carry_minutes'=>0,'you'=>true];
        if(!hfHasDatabase())return ['rows'=>[],'me'=>$meBlank,'total'=>0,'total_ranked'=>self::RANKED_CUTOFF,'rewards'=>[],'season'=>self::leagueSeason(),
            'retained'=>['has'=>false,'invites'=>0,'minutes'=>0,'claimable'=>false,'claimed_this_week'=>['invites'=>0,'minutes'=>0],'seasons'=>0]];
        $db=getHearnifyDB();
        $season=self::leagueSeason($db);
        $entries=self::leagueEntries($db,$season['start_at'],$season['end_at'],(int)$user['id']);
        foreach(self::rankingBots() as $bot)$entries[]=$bot+['you'=>false,'user_id'=>0];
        self::sortLeague($entries);
        $rows=[];$me=null;$rank=0;$above=null;
        foreach($entries as $entry){
            $rank++;$entry['rank']=$rank;
            if(!empty($entry['you'])){
                // What it takes to pass the place above: more friends, or — on
                // equal friends — more of their listening.
                if($above){
                    $entry['next_name']=$above['name'];
                    $entry['gap_invites']=max(0,(int)$above['invites']-(int)$entry['invites']);
                    $entry['gap_minutes']=$entry['gap_invites']>0?0:max(1,(int)$above['minutes']-(int)$entry['minutes']+1);
                }
                $me=$entry;
            }
            if($rank<=self::RANKED_CUTOFF)$rows[]=self::leagueRow($entry,$user);
            $above=$entry;
        }
        // Every place 1-30 with its prize, points and Hearn Cash. No per-place
        // requirement is sent: the league no longer has one (2026-09-22).
        $rewards=array_map(static fn(array $r):array=>['rank_position'=>(int)$r['rank_position'],'reward_type'=>(string)$r['reward_type'],'reward_amount'=>(float)$r['reward_amount'],'cash_amount'=>(float)($r['cash_amount']??0),'icon_key'=>(string)($r['icon_key']??'')],$db->query('SELECT * FROM hf_ranking_rewards WHERE active=1 ORDER BY rank_position')->fetchAll(PDO::FETCH_ASSOC)?:[]);
        return['rows'=>$rows,'me'=>$me?self::leagueRow($me,$user):$meBlank,'total'=>$rank,'total_ranked'=>self::RANKED_CUTOFF,'rewards'=>$rewards,'season'=>$season,
               'retained'=>self::retainedState($db,(int)$user['id'],$season)];
    }

    /** What the app may show of one league entry — never whether it is a bot. */
    private static function leagueRow(array $e, ?array $self = null): array
    {
        $row=['rank'=>(int)($e['rank']??0),'name'=>!empty($e['you'])&&$self?hfDisplayName($self):(string)$e['name'],'avatar'=>$e['avatar']??null,
              'invites'=>(int)$e['invites'],'minutes'=>(int)$e['minutes'],
              'carry_invites'=>(int)($e['carry_invites']??0),'carry_minutes'=>(int)($e['carry_minutes']??0),'you'=>!empty($e['you'])];
        foreach(['next_name','gap_invites','gap_minutes'] as $k)if(array_key_exists($k,$e))$row[$k]=$e[$k];
        return $row;
    }

    /** The league's one ordering, used live, at retention and at settlement: friends, then their minutes. */
    public static function sortLeague(array &$entries): void
    {
        usort($entries,static fn($a,$b)=>[(int)$b['invites'],(int)$b['minutes']]<=>[(int)$a['invites'],(int)$a['minutes']]);
    }

    /**
     * Every real listener's standing for one league period.
     *
     * `invites` / `invited_seconds` come only from friends invited inside the
     * period, and only their listening inside it. `carry_*` is a bundle an
     * unranked user retained from an earlier period and has already claimed
     * INTO this one — a frozen number, not the old friends themselves, so those
     * friends can never score twice or keep earning after their period closed.
     * Restricted and suspended accounts neither rank nor get paid.
     */
    public static function leagueEntries(PDO $db,string $start,string $end,int $meId): array
    {
        $sql="SELECT u.id,u.username,u.first_name,u.photo_url,
                COUNT(DISTINCT r.invited_user_id) invites,
                COALESCE(SUM(c.cycle_seconds),0) invited_seconds
              FROM hf_users u
              JOIN hf_referrals r ON r.inviter_user_id=u.id AND r.qualified_at IS NOT NULL
                   AND r.created_at>=? AND r.created_at<?
              LEFT JOIN hf_listen_cycles c ON c.user_id=r.invited_user_id AND c.status IN ('ready','claimed')
                   AND COALESCE(c.ready_at,c.claimed_at)>=? AND COALESCE(c.ready_at,c.claimed_at)<?
              WHERE u.status='active' AND COALESCE(u.is_dummy,0)=0
              GROUP BY u.id";
        // Boundaries on the database's clock (see RankingService::toDb).
        $from=RankingService::toDb($start);$to=RankingService::toDb($end);
        $st=$db->prepare($sql);$st->execute([$from,$to,$from,$to]);
        $rows=[];
        require_once dirname(__DIR__, 2) . '/shared/public-names.php';
        foreach($st->fetchAll()?:[] as $r)$rows[(int)$r['id']]=[
            'id'=>(int)$r['id'],
            'name'=>waizPublicRowName($r, false, 'Listener'),
            'avatar'=>$r['photo_url'],
            'invites'=>(int)$r['invites'],'seconds'=>(int)$r['invited_seconds'],
            'carry_invites'=>0,'carry_seconds'=>0,'bot_invites'=>0,'bot_seconds'=>0,
        ];
        foreach(self::claimedCarry($db,$start) as $uid=>$carry){
            if(!isset($rows[$uid])){
                $u=$db->prepare("SELECT id,username,first_name,photo_url FROM hf_users WHERE id=? AND status='active' AND COALESCE(is_dummy,0)=0");$u->execute([$uid]);
                $row=$u->fetch();if(!$row)continue;
                $rows[$uid]=['id'=>$uid,'name'=>waizPublicRowName($row, false, 'Listener'),
                    'avatar'=>$row['photo_url'],'invites'=>0,'seconds'=>0,'carry_invites'=>0,'carry_seconds'=>0,'bot_invites'=>0,'bot_seconds'=>0];
            }
            $rows[$uid]['carry_invites']=(int)$carry['invites'];
            $rows[$uid]['carry_seconds']=(int)$carry['seconds'];
        }
        // (Managed-account Auto Bot friends and minutes were removed from the league on 2026-10-21: only real
        // invited friends and their real listening count.)
        $out=[];
        foreach($rows as $r)$out[]=[
            'name'=>$r['name'],'avatar'=>$r['avatar'],
            'invites'=>$r['invites']+$r['carry_invites']+$r['bot_invites'],
            'minutes'=>(int)floor(($r['seconds']+$r['carry_seconds']+$r['bot_seconds'])/60),
            'own_invites'=>$r['invites'],'own_seconds'=>$r['seconds'],
            'carry_invites'=>$r['carry_invites'],'carry_minutes'=>(int)floor($r['carry_seconds']/60),
            'you'=>$r['id']===$meId,'user_id'=>$r['id'],
        ];
        return $out;
    }

    /** Retained bundles already claimed INTO the period starting $start. */
    private static function claimedCarry(PDO $db,string $start): array
    {
        self::retentionSchema($db);
        $q=$db->prepare('SELECT user_id,COALESCE(SUM(carry_invites),0) invites,COALESCE(SUM(carry_seconds),0) seconds
                         FROM hf_ranking_retained WHERE applied_week=DATE(?) GROUP BY user_id');
        $q->execute([$start]);
        $out=[];foreach($q->fetchAll()?:[] as $r)$out[(int)$r['user_id']]=['invites'=>(int)$r['invites'],'seconds'=>(int)$r['seconds']];
        return $out;
    }

    private static function retentionSchema(PDO $db): void
    {
        static $done=false; if($done) return;
        // DDL implicit-commits in MySQL — never let this run inside a caller's
        // transaction, and latch only once the work actually ran.
        if($db->inTransaction())return;
        $done=true;
        try{
            $db->exec("CREATE TABLE IF NOT EXISTS hf_ranking_retained (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT UNSIGNED NOT NULL,
                season_start DATE NOT NULL,
                final_rank SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                carry_invites INT UNSIGNED NOT NULL DEFAULT 0,
                carry_seconds BIGINT UNSIGNED NOT NULL DEFAULT 0,
                unlock_at DATETIME NOT NULL,
                claimed_at DATETIME NULL,
                applied_week DATE NULL,
                created_at DATETIME NOT NULL,
                UNIQUE KEY uniq_hf_retained (user_id, season_start),
                KEY idx_hf_retained_claim (user_id, claimed_at),
                KEY idx_hf_retained_week (applied_week)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }catch(Throwable $e){error_log('hf_ranking_retained schema: '.$e->getMessage());}
    }

    /**
     * Bank a closing period for everyone who finished outside the paid ranks.
     *
     * Called from the rollover in leagueSeason(). The stored amount is the
     * user's OWN earnings for that period — a previously claimed carry-over is
     * deliberately excluded, so a bundle cannot roll forward forever and compound.
     */
    private static function snapshotRetention(PDO $db,string $prevStart,string $prevEnd): void
    {
        self::retentionSchema($db);
        $entries=self::leagueEntries($db,$prevStart,$prevEnd,0);
        foreach(self::rankingBots(false) as $bot)$entries[]=$bot+['you'=>false,'user_id'=>0,'own_invites'=>0,'own_seconds'=>0];
        self::sortLeague($entries);
        $unlock=(new DateTimeImmutable($prevEnd,new DateTimeZone('Asia/Manila')))
            ->modify('+'.self::RETAIN_UNLOCK_DAYS.' days')->format('Y-m-d H:i:s');
        $ins=$db->prepare('INSERT INTO hf_ranking_retained
            (user_id,season_start,final_rank,carry_invites,carry_seconds,unlock_at,created_at)
            VALUES (?,?,?,?,?,?,NOW())
            ON DUPLICATE KEY UPDATE final_rank=VALUES(final_rank),
                carry_invites=IF(claimed_at IS NULL,VALUES(carry_invites),carry_invites),
                carry_seconds=IF(claimed_at IS NULL,VALUES(carry_seconds),carry_seconds),
                unlock_at=IF(claimed_at IS NULL,VALUES(unlock_at),unlock_at)');
        $rank=0;
        foreach($entries as $entry){
            $rank++;
            $uid=(int)($entry['user_id']??0);
            if($uid<=0)continue;                                   // league bot
            if($rank<=self::RANKED_CUTOFF)continue;                // prized places, nothing to retain
            $invites=(int)($entry['own_invites']??0);$seconds=(int)($entry['own_seconds']??0);
            if($invites<=0&&$seconds<=0)continue;                  // nothing earned
            $ins->execute([$uid,(new DateTimeImmutable($prevStart))->format('Y-m-d'),$rank,$invites,$seconds,$unlock]);
        }
    }

    /** What the ranking screen shows about this user's retained bundles. */
    public static function retainedState(PDO $db,int $uid,array $season): array
    {
        self::retentionSchema($db);
        $empty=['has'=>false,'invites'=>0,'minutes'=>0,'unlock_at'=>null,'unlock_in'=>0,'claimable'=>false,
                'claimed_this_week'=>['invites'=>0,'minutes'=>0],'seasons'=>0];
        if($uid<=0)return $empty;
        try{
            $q=$db->prepare('SELECT COUNT(*) seasons,COALESCE(SUM(carry_invites),0) invites,COALESCE(SUM(carry_seconds),0) seconds,MIN(unlock_at) unlock_at
                             FROM hf_ranking_retained WHERE user_id=? AND claimed_at IS NULL');
            $q->execute([$uid]);$row=$q->fetch()?:[];
            $c=$db->prepare('SELECT COALESCE(SUM(carry_invites),0) invites,COALESCE(SUM(carry_seconds),0) seconds
                             FROM hf_ranking_retained WHERE user_id=? AND applied_week=DATE(?)');
            $c->execute([$uid,$season['start_at']]);$claimed=$c->fetch()?:[];
            $seasons=(int)($row['seasons']??0);
            $unlockAt=(string)($row['unlock_at']??'');
            $ready=$seasons>0&&$unlockAt!==''&&strtotime($unlockAt)<=time();
            return [
                'has'=>$seasons>0,
                'invites'=>(int)($row['invites']??0),
                'minutes'=>(int)floor((int)($row['seconds']??0)/60),
                'unlock_at'=>$unlockAt?:null,
                'unlock_in'=>$unlockAt?max(0,strtotime($unlockAt)-time()):0,
                'claimable'=>$ready,
                // Key name kept for the app; it now means "claimed into this month".
                'claimed_this_week'=>['invites'=>(int)($claimed['invites']??0),'minutes'=>(int)floor((int)($claimed['seconds']??0)/60)],
                'seasons'=>$seasons,
            ];
        }catch(Throwable $e){error_log('hf retainedState: '.$e->getMessage());return $empty;}
    }

    /**
     * Claim every unlocked bundle into the CURRENT month.
     *
     * The amounts join this month's standing from the moment they are claimed;
     * the friends behind them stay in their own closed period for good.
     */
    public static function claimRetained(array $user): array
    {
        if(!hfHasDatabase())throw new DomainException('DATABASE_REQUIRED');
        $db=getHearnifyDB();$uid=(int)$user['id'];
        self::retentionSchema($db);
        $season=self::leagueSeason($db);
        $period=(new DateTimeImmutable($season['start_at']))->format('Y-m-d');
        $db->beginTransaction();
        try{
            $sel=$db->prepare('SELECT id,carry_invites,carry_seconds FROM hf_ranking_retained
                               WHERE user_id=? AND claimed_at IS NULL AND unlock_at<=NOW() FOR UPDATE');
            $sel->execute([$uid]);$rows=$sel->fetchAll()?:[];
            if(!$rows){$db->rollBack();throw new DomainException('RETAIN_NOT_READY');}
            $invites=0;$seconds=0;$ids=[];
            foreach($rows as $r){$invites+=(int)$r['carry_invites'];$seconds+=(int)$r['carry_seconds'];$ids[]=(int)$r['id'];}
            $marks=implode(',',array_fill(0,count($ids),'?'));
            $db->prepare("UPDATE hf_ranking_retained SET claimed_at=NOW(),applied_week=? WHERE id IN ({$marks})")
               ->execute(array_merge([$period],$ids));
            $db->commit();
            return ['invites'=>$invites,'minutes'=>(int)floor($seconds/60),'seasons'=>count($ids)];
        }catch(Throwable $e){
            if($db->inTransaction())$db->rollBack();
            throw $e;
        }
    }

    /**
     * The current league month, and the one-time monthly rollover.
     *
     * When the stored season is an older month, exactly one request (named
     * lock) banks retention for it, settles its prizes (RankingService) while
     * the league bots still hold their end-of-month numbers, and only then
     * resets the bots for the new month. A season stored by the old weekly
     * league (a Monday) is re-keyed to the month without touching the bots,
     * after banking that week if it had already closed.
     */
    public static function leagueSeason(?PDO $db=null): array
    {
        $tz=new DateTimeZone('Asia/Manila');$now=new DateTimeImmutable('now',$tz);
        $start=$now->modify('first day of this month')->setTime(0,0);$end=$start->modify('first day of next month');
        $out=['key'=>'M'.$start->format('Y-m'),'name'=>$start->format('F Y').' Invite League',
              'start_at'=>$start->format('Y-m-d H:i:s'),'end_at'=>$end->format('Y-m-d H:i:s'),
              'start_iso'=>$start->format(DateTimeInterface::ATOM),'end_iso'=>$end->format(DateTimeInterface::ATOM)];
        if(!$db&&hfHasDatabase())$db=getHearnifyDB(); if(!$db)return$out;
        // The boundaries above need no database; the rollover does DDL and its
        // own transaction, so it never runs inside somebody else's.
        if($db->inTransaction())return$out;
        static $checked=false; if($checked)return$out; $checked=true;
        $month=$start->format('Y-m-d');
        try{
            try{$stored=$db->query('SELECT season_start FROM hf_ranking_bot_season WHERE id=1')->fetchColumn();}
            catch(Throwable $e){
                $db->exec("CREATE TABLE IF NOT EXISTS hf_ranking_bot_season (id TINYINT UNSIGNED NOT NULL PRIMARY KEY, season_start DATE NOT NULL, season_end DATE NOT NULL, reset_at DATETIME NULL) ENGINE=InnoDB");
                $stored=false;
            }
            if($stored===false){
                $db->prepare('INSERT IGNORE INTO hf_ranking_bot_season(id,season_start,season_end,reset_at) VALUES(1,?,?,NOW())')->execute([$month,$end->format('Y-m-d')]);
                return$out;
            }
            if((string)$stored===$month)return$out;
            if((int)$db->query("SELECT GET_LOCK('hf_league_rollover',5)")->fetchColumn()!==1)return$out;
            try{
                $stored=(string)$db->query('SELECT season_start FROM hf_ranking_bot_season WHERE id=1')->fetchColumn();
                if($stored===$month)return$out;
                $prev=(new DateTimeImmutable($stored,$tz))->setTime(0,0);
                if((int)$prev->format('j')===1){
                    // Every month that closed since the last rollover (normally one).
                    for($m=$prev,$n=0;$m<$start&&$n<3;$m=$m->modify('first day of next month'),$n++){
                        $mEnd=$m->modify('first day of next month');
                        try{self::snapshotRetention($db,$m->format('Y-m-d H:i:s'),$mEnd->format('Y-m-d H:i:s'));}
                        catch(Throwable $e){error_log('Hearnify retention snapshot: '.$e->getMessage());}
                        try{if(class_exists('RankingService'))RankingService::settleMonthly($db,$m);}
                        catch(Throwable $e){error_log('Hearnify monthly settlement: '.$e->getMessage());}
                    }
                    // A new month cannot carry bot progress forward.
                    $db->beginTransaction();
                    $db->exec('UPDATE hf_ranking_bots SET invites=0,listen_minutes=0,active=0,last_tick_at=NOW()');
                    $db->prepare("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES('ranking_bots_enabled','0','int',NOW()) ON DUPLICATE KEY UPDATE setting_value='0',updated_at=NOW()")->execute();
                    $db->prepare('UPDATE hf_ranking_bot_season SET season_start=?,season_end=?,reset_at=NOW() WHERE id=1')->execute([$month,$end->format('Y-m-d')]);
                    $db->commit();
                } else {
                    // Legacy weekly season: bank it only if that week has closed.
                    $prevEnd=$prev->modify('+7 days');
                    if($prevEnd<=$now){
                        try{self::snapshotRetention($db,$prev->format('Y-m-d H:i:s'),$prevEnd->format('Y-m-d H:i:s'));}
                        catch(Throwable $e){error_log('Hearnify retention snapshot: '.$e->getMessage());}
                    }
                    $db->prepare('UPDATE hf_ranking_bot_season SET season_start=?,season_end=? WHERE id=1')->execute([$month,$end->format('Y-m-d')]);
                }
            }finally{
                $db->query("SELECT RELEASE_LOCK('hf_league_rollover')");
            }
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('Hearnify league rollover: '.$e->getMessage());}
        return$out;
    }

    /**
     * Admin-managed league bots. Hourly growth is applied lazily on read.
     *
     * @param bool $tick Advance hourly growth and ensure the season first.
     *                   The rollover passes false: it runs from inside
     *                   leagueSeason() (so re-entering would recurse) and must
     *                   read the bots as they stood before they are reset.
     */
    public static function rankingBots(bool $tick=true): array
    {
        return [];
    }
}

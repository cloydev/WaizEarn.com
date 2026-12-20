<?php
declare(strict_types=1);
require_once __DIR__.'/autobot-clock.php';

/** Persistent weekly campaigns. Only dummy ranking counts are written here. */
final class ManagedRankingAutobot
{
    private const LIMIT=5000;
    private static function app(string $app): string
    {
        if(!in_array($app,['learnify','hearnify'],true)) throw new DomainException('Choose Learnify or Hearnify.');
        return $app==='learnify'?'users':'hf_users';
    }
    public static function installed(PDO $db): bool
    {
        $q=$db->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='waiz_bot_campaigns'");$q->execute();return (bool)$q->fetchColumn();
    }
    public static function ensureSchema(PDO $db): void
    {
        if($db->inTransaction()) throw new LogicException('Prepare campaign schema outside a transaction.');
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_campaigns(
            app VARCHAR(12) PRIMARY KEY,enabled TINYINT NOT NULL DEFAULT 0,config_json TEXT NOT NULL,
            created_at DATETIME NOT NULL,updated_at DATETIME NOT NULL,last_tick DATETIME NULL,last_error VARCHAR(250) NOT NULL DEFAULT ''
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_campaign_weeks(
            app VARCHAR(12) NOT NULL,week_key VARCHAR(16) NOT NULL,starts_at DATETIME NOT NULL,ends_at DATETIME NOT NULL,
            config_json TEXT NOT NULL,requested INT NOT NULL,selected INT NOT NULL,late_count INT NOT NULL,created_at DATETIME NOT NULL,
            PRIMARY KEY(app,week_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_campaign_accounts(
            app VARCHAR(12) NOT NULL,week_key VARCHAR(16) NOT NULL,user_id BIGINT NOT NULL,board VARCHAR(8) NOT NULL,
            late_runner TINYINT NOT NULL,start_at DATETIME NOT NULL,next_at DATETIME NOT NULL,ends_at DATETIME NOT NULL,
            ranges_json TEXT NOT NULL,seed CHAR(32) NOT NULL,sequence INT NOT NULL DEFAULT 0,
            score BIGINT NOT NULL DEFAULT 0,runs BIGINT NOT NULL DEFAULT 0,invites BIGINT NOT NULL DEFAULT 0,
            status VARCHAR(12) NOT NULL DEFAULT 'active',note VARCHAR(160) NOT NULL DEFAULT '',
            PRIMARY KEY(app,week_key,user_id,board),KEY due(app,status,next_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS waiz_bot_campaign_drops(
            app VARCHAR(12) NOT NULL,week_key VARCHAR(16) NOT NULL,user_id BIGINT NOT NULL,board VARCHAR(8) NOT NULL,
            sequence INT NOT NULL,due_at DATETIME NOT NULL,score INT NOT NULL,runs INT NOT NULL,invites INT NOT NULL,
            PRIMARY KEY(app,week_key,user_id,board,sequence),KEY recorded(app,due_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    public static function defaults(string $app): array
    {
        self::app($app);$hf=$app==='hearnify';
        $group=['enabled'=>1,'min'=>$hf?500:20,'max'=>$hf?1500:60,'late_min'=>$hf?1800:80,'late_max'=>$hf?3500:160,
            'hours_min'=>1,'hours_max'=>3,'runs_min'=>1,'runs_max'=>3,'invites_min'=>1,'invites_max'=>3];
        return ['enabled'=>0,'count'=>10,'late_count'=>3,'late_day_min'=>2,'late_day_max'=>3,'solo'=>$group,'friends'=>$group];
    }
    public static function validate(string $app,array $in): array
    {
        $d=self::defaults($app);
        $int=static function(array $a,string $k,int $min,int $max,int $default): int {
            $v=$a[$k]??$default;
            if(!is_scalar($v)||!preg_match('/^\d+$/',(string)$v)||(int)$v<$min||(int)$v>$max) throw new DomainException(str_replace('_',' ',$k)." must be {$min}–{$max}.");
            return (int)$v;
        };
        $out=['enabled'=>empty($in['enabled'])?0:1,'count'=>$int($in,'count',1,500,$d['count']),
            'late_count'=>$int($in,'late_count',0,500,$d['late_count']),
            'late_day_min'=>$int($in,'late_day_min',2,6,2),'late_day_max'=>$int($in,'late_day_max',2,6,3)];
        if($out['late_count']>$out['count'])throw new DomainException('Late starters must fit inside the total selected count.');
        if($out['late_day_min']>$out['late_day_max'])throw new DomainException('The last start day must follow the first start day.');
        foreach(['solo','friends'] as $board) {
            if(isset($in[$board])&&!is_array($in[$board]))throw new DomainException('Invalid ranking ranges.');
            $v=$in[$board]??[];$g=['enabled'=>empty($v['enabled'])?0:1];
            foreach(['min','max','late_min','late_max','hours_min','hours_max','runs_min','runs_max','invites_min','invites_max'] as $k) {
                $max=str_starts_with($k,'hours')?24:(str_starts_with($k,'runs')?50:(str_starts_with($k,'invites')?500:($app==='learnify'?10000:1000000)));
                $g[$k]=$int($v,$k,1,$max,$d[$board][$k]);
            }
            foreach([['min','max'],['late_min','late_max'],['hours_min','hours_max'],['runs_min','runs_max'],['invites_min','invites_max']] as [$lo,$hi])
                if($g[$lo]>$g[$hi])throw new DomainException(ucfirst($board).': every From value must be no higher than its To value.');
            if($out['late_count'] && $g['enabled'] && $g['late_min']<$g['max'])throw new DomainException(ucfirst($board).': set the late starter minimum at least as high as the normal maximum.');
            $out[$board]=$g;
        }
        if($out['enabled']&&!$out['solo']['enabled']&&!$out['friends']['enabled'])throw new DomainException('Enable at least one ranking.');
        return $out;
    }
    private static function hasTable(PDO $db,string $table): bool
    {
        $q=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$table]);return (bool)$q->fetchColumn();
    }
    private static function eligible(PDO $db,string $app,array $week): array
    {
        $table=self::app($app);$manual=$app==='learnify'?'waiz_user_autobot':'hf_user_autobot';
        $extra=$app==='learnify'?" AND COALESCE(u.is_admin,0)=0 AND LOWER(COALESCE(u.dashboard_role,'user')) NOT IN('admin','manager')":'';
        $params=[];
        if(self::hasTable($db,$manual)) {
            $periods=$app==='learnify'?'(m.week_period=? OR m.month_period=?)':'(m.pulse_period=? OR m.pf_period=? OR m.week_period=?)';
            $extra.=" AND NOT EXISTS(SELECT 1 FROM {$manual} m WHERE m.user_id=u.id AND m.active=1 AND {$periods})";
            $params=$app==='learnify'?[$week['key'],'I'.substr($week['key'],1)]:[$week['key'],$week['key'],$week['key']];
        }
        $q=$db->prepare("SELECT u.id,u.created_at FROM {$table} u WHERE u.is_dummy=1 AND u.status='active' {$extra} ORDER BY u.id");$q->execute($params);return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    private static function lockName(PDO $db,string $app): string {return 'bulk_bot_'.$app.'_'.substr(hash('sha256',(string)$db->query('SELECT DATABASE()')->fetchColumn()),0,16);}
    public static function save(PDO $db,string $app,array $in,?DateTimeImmutable $at=null): array
    {
        if(function_exists('isMainAdmin')&&!isMainAdmin())throw new DomainException('Only an admin can manage automation.');
        $cfg=self::validate($app,$in);self::ensureSchema($db);$now=$at??WaizAutobotClock::now();
        // Finish accrued drops under the previous settings before pausing/changing.
        try { self::tick($db,$app,true,$now); }
        catch(Throwable $e) { if($cfg['enabled'])throw $e; }
        $lock=self::lockName($db,$app);$q=$db->prepare('SELECT GET_LOCK(?,5)');$q->execute([$lock]);
        if((int)$q->fetchColumn()!==1)throw new RuntimeException('Automation is processing. Try again shortly.');
        try {
            $q=$db->prepare('SELECT enabled FROM waiz_bot_campaigns WHERE app=?');$q->execute([$app]);$was=(bool)$q->fetchColumn();
            $pool=self::eligible($db,$app,WaizAutobotClock::week($now));
            if($cfg['enabled']&&!$was&&$cfg['count']>count($pool))throw new DomainException('Only '.count($pool).' active dummy accounts are available without individual Auto Bots. Reduce the count or add accounts.');
            $db->beginTransaction();
            $stamp=$now->format('Y-m-d H:i:s');
            $db->prepare("INSERT INTO waiz_bot_campaigns(app,enabled,config_json,created_at,updated_at) VALUES(?,?,?,?,?)
                ON DUPLICATE KEY UPDATE created_at=IF(enabled=0 AND VALUES(enabled)=1,VALUES(created_at),created_at),enabled=VALUES(enabled),config_json=VALUES(config_json),updated_at=VALUES(updated_at),last_tick=NULL,last_error=''")
                ->execute([$app,$cfg['enabled'],json_encode($cfg,JSON_THROW_ON_ERROR),$stamp,$stamp]);
            if(!$cfg['enabled'])$db->prepare("UPDATE waiz_bot_campaign_accounts SET status='paused',note='Campaign paused by admin' WHERE app=? AND status='active'")->execute([$app]);
            elseif(!$was)$db->prepare("UPDATE waiz_bot_campaign_accounts SET status='active',note='',next_at=GREATEST(next_at,?) WHERE app=? AND status='paused' AND ends_at>?")->execute([$stamp,$app,$stamp]);
            $db->commit();
        } finally {if($db->inTransaction())$db->rollBack();$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
        self::tick($db,$app,true,$now);
        return self::state($db,$app,$now);
    }
    private static function draw(string $seed,int $sequence,string $field,int $min,int $max): int
    {
        return $min+(int)(hexdec(substr(hash('sha256',$seed.':'.$sequence.':'.$field),0,8))%($max-$min+1));
    }
    private static function createWeek(PDO $db,string $app,array $campaign,array $week,DateTimeImmutable $now): void
    {
        $q=$db->prepare('SELECT 1 FROM waiz_bot_campaign_weeks WHERE app=? AND week_key=?');$q->execute([$app,$week['key']]);if($q->fetchColumn())return;
        $cfg=json_decode($campaign['config_json'],true,512,JSON_THROW_ON_ERROR);$pool=self::eligible($db,$app,$week);
        for($i=count($pool)-1;$i>0;$i--){$j=random_int(0,$i);[$pool[$i],$pool[$j]]=[$pool[$j],$pool[$i]];}
        $offset=WaizAutobotClock::offset($db);
        $pool=array_values(array_filter($pool,static fn($u)=>empty($u['created_at'])||WaizAutobotClock::fromDb($u['created_at'],$offset)<$week['end']));
        $pool=array_slice($pool,0,$cfg['count']);$late=min($cfg['late_count'],count($pool));
        $db->prepare('INSERT INTO waiz_bot_campaign_weeks(app,week_key,starts_at,ends_at,config_json,requested,selected,late_count,created_at) VALUES(?,?,?,?,?,?,?,?,?)')
            ->execute([$app,$week['key'],$week['start']->format('Y-m-d H:i:s'),$week['end']->format('Y-m-d H:i:s'),$campaign['config_json'],$cfg['count'],count($pool),$late,$now->format('Y-m-d H:i:s')]);
        foreach($pool as $i=>$u) {
            $isLate=$i<$late;
            $day=$isLate?random_int($cfg['late_day_min'],$cfg['late_day_max']):1;
            $start=$week['start']->modify('+'.($day-1).' days')->modify('+'.random_int(0,6*3600).' seconds');
            $earliest=new DateTimeImmutable($campaign['created_at'],new DateTimeZone('Asia/Manila'));
            if(!empty($u['created_at']))$earliest=max($earliest,WaizAutobotClock::fromDb($u['created_at'],$offset));
            $start=max($start,$earliest);
            // First launch never backdates activity into the earlier days of this week.
            if($week['key']===WaizAutobotClock::week($now)['key']&&$now>$start && $earliest>$week['start'])$start=$now;
            foreach(['solo','friends'] as $board) {
                $g=$cfg[$board];if(!$g['enabled'])continue;
                if($isLate){$g['min']=$g['late_min'];$g['max']=$g['late_max'];}
                $db->prepare('INSERT INTO waiz_bot_campaign_accounts(app,week_key,user_id,board,late_runner,start_at,next_at,ends_at,ranges_json,seed) VALUES(?,?,?,?,?,?,?,?,?,?)')
                    ->execute([$app,$week['key'],$u['id'],$board,(int)$isLate,$start->format('Y-m-d H:i:s'),$start->format('Y-m-d H:i:s'),$week['end']->format('Y-m-d H:i:s'),json_encode($g,JSON_THROW_ON_ERROR),bin2hex(random_bytes(16))]);
            }
        }
    }
    public static function tick(PDO $db,string $app,bool $force=false,?DateTimeImmutable $at=null): void
    {
        // Retired 2026-10-21: managed-account ranking campaigns no longer write scores, so no
        // operator-owned account can hold a ranking place or take a prize.
        return;
        self::app($app);if($db->inTransaction()||!self::installed($db))return;
        $q=$db->prepare('SELECT * FROM waiz_bot_campaigns WHERE app=? AND enabled=1');$q->execute([$app]);$campaign=$q->fetch(PDO::FETCH_ASSOC);if(!$campaign)return;
        $now=$at??WaizAutobotClock::now();$tz=new DateTimeZone('Asia/Manila');
        if(!$force&&!empty($campaign['last_tick'])&&$now->getTimestamp()-(new DateTimeImmutable($campaign['last_tick'],$tz))->getTimestamp()<60)return;
        $lock=self::lockName($db,$app);$q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);if((int)$q->fetchColumn()!==1)return;
        try {
            // Re-read after acquiring the lock; a pause must not race a tick.
            $q=$db->prepare('SELECT * FROM waiz_bot_campaigns WHERE app=? AND enabled=1');$q->execute([$app]);$campaign=$q->fetch(PDO::FETCH_ASSOC);if(!$campaign)return;
            $created=new DateTimeImmutable($campaign['created_at'],$tz);$first=WaizAutobotClock::week(max($created,$now->modify('-6 weeks')));
            for($start=$first['start'];$start<=$now;$start=$start->modify('+7 days')) {
                $db->beginTransaction();self::createWeek($db,$app,$campaign,WaizAutobotClock::week($start),$now);$db->commit();
            }
            $q=$db->prepare("SELECT * FROM waiz_bot_campaign_accounts WHERE app=? AND status='active' AND next_at<=? ORDER BY next_at,user_id,board");$q->execute([$app,$now->format('Y-m-d H:i:s')]);
            $remaining=self::LIMIT;$offset=WaizAutobotClock::offset($db);$table=self::app($app);
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if($remaining<=0)break;
                $db->beginTransaction();
                $staff=$app==='learnify'?',is_admin,dashboard_role':'';
                $u=$db->prepare("SELECT is_dummy,status{$staff} FROM {$table} WHERE id=? FOR UPDATE");$u->execute([$r['user_id']]);$user=$u->fetch(PDO::FETCH_ASSOC);
                $status='active';$note='';
                if(!$user||(int)$user['is_dummy']!==1||$user['status']!=='active'){$status='cancelled';$note='Account removed, archived or inactive';}
                if($app==='learnify'&&$user&&(!empty($user['is_admin'])||in_array(strtolower((string)$user['dashboard_role']),['admin','manager'],true))){$status='cancelled';$note='Account has dashboard access';}
                $periodTable=$app==='learnify'?'waiz_rank_periods':'hf_rank_periods';
                $board=$app==='learnify'?($r['board']==='solo'?'weekly':'monthly'):($r['board']==='solo'?'pulsew':'pulsef');
                $key=$app==='learnify'&&$r['board']==='friends'?'I'.substr($r['week_key'],1):$r['week_key'];
                $f=$db->prepare("SELECT 1 FROM {$periodTable} WHERE board=? AND period_key=? AND status='settled'");$f->execute([$board,$key]);
                if($f->fetchColumn()){$status='complete';$note='Ranking already frozen';}
                // Manual schedules take priority if an old admin client enabled one.
                $manual=$app==='learnify'?'waiz_user_autobot':'hf_user_autobot';
                if(self::hasTable($db,$manual)) {
                    $scope=$app==='learnify'?'(week_period=? OR month_period=?)':'(pulse_period=? OR pf_period=? OR week_period=?)';
                    $params=$app==='learnify'?[$r['user_id'],$r['week_key'],'I'.substr($r['week_key'],1)]:[$r['user_id'],$r['week_key'],$r['week_key'],$r['week_key']];
                    $m=$db->prepare("SELECT active FROM {$manual} WHERE user_id=? AND active=1 AND {$scope} FOR UPDATE");$m->execute($params);
                    if((int)$m->fetchColumn()===1){$status='cancelled';$note='Individual Auto Bot takes priority';}
                }
                $next=new DateTimeImmutable($r['next_at'],$tz);$end=new DateTimeImmutable($r['ends_at'],$tz);$g=json_decode($r['ranges_json'],true,512,JSON_THROW_ON_ERROR);
                while($status==='active'&&$next<=$now&&$next<$end&&$remaining>0) {
                    $seq=(int)$r['sequence'];$score=self::draw($r['seed'],$seq,'score',$g['min'],$g['max']);
                    $runs=$app==='hearnify'?self::draw($r['seed'],$seq,'runs',$g['runs_min'],$g['runs_max']):0;
                    $invites=$r['board']==='friends'?self::draw($r['seed'],$seq,'invites',$g['invites_min'],$g['invites_max']):0;
                    $db->prepare('INSERT INTO waiz_bot_campaign_drops(app,week_key,user_id,board,sequence,due_at,score,runs,invites) VALUES(?,?,?,?,?,?,?,?,?)')
                        ->execute([$app,$r['week_key'],$r['user_id'],$r['board'],$seq,$next->format('Y-m-d H:i:s'),$score,$runs,$invites]);
                    $stamp=WaizAutobotClock::toDb($next,$offset);
                    if($app==='learnify') {
                        $solo=$r['board']==='solo';
                        $db->prepare('INSERT INTO waiz_rank_counts(user_id,day,bot_correct,bot_friend_correct,bot_friends,updated_at) VALUES(?,?,?,?,?,?)
                            ON DUPLICATE KEY UPDATE bot_correct=bot_correct+VALUES(bot_correct),bot_friend_correct=bot_friend_correct+VALUES(bot_friend_correct),bot_friends=bot_friends+VALUES(bot_friends),updated_at=GREATEST(updated_at,VALUES(updated_at))')
                            ->execute([$r['user_id'],$next->format('Y-m-d'),$solo?$score:0,$solo?0:$score,$invites,$stamp]);
                    } else $db->prepare('INSERT INTO hf_pulse_bot_counts(user_id,day,board,score,runs,invites,updated_at) VALUES(?,?,?,?,?,?,?)
                        ON DUPLICATE KEY UPDATE score=score+VALUES(score),runs=runs+VALUES(runs),invites=invites+VALUES(invites),updated_at=GREATEST(updated_at,VALUES(updated_at))')
                        ->execute([$r['user_id'],$next->format('Y-m-d'),$r['board'],$score,$runs,$invites,$stamp]);
                    $r['score']+=$score;$r['runs']+=$runs;$r['invites']+=$invites;$r['sequence']++;$remaining--;
                    $next=$next->modify('+'.self::draw($r['seed'],$seq,'hours',$g['hours_min'],$g['hours_max']).' hours');
                }
                if($status==='active'&&$next>=$end)$status='complete';
                $db->prepare('UPDATE waiz_bot_campaign_accounts SET next_at=?,sequence=?,score=?,runs=?,invites=?,status=?,note=? WHERE app=? AND week_key=? AND user_id=? AND board=?')
                    ->execute([$next->format('Y-m-d H:i:s'),$r['sequence'],$r['score'],$r['runs'],$r['invites'],$status,$note,$app,$r['week_key'],$r['user_id'],$r['board']]);
                $db->commit();
            }
            $db->prepare("UPDATE waiz_bot_campaigns SET last_tick=?,last_error='' WHERE app=?")->execute([$now->format('Y-m-d H:i:s'),$app]);
        } catch(Throwable $e) {
            if($db->inTransaction())$db->rollBack();
            $db->prepare('UPDATE waiz_bot_campaigns SET last_error=?,last_tick=NULL WHERE app=?')->execute([mb_substr($e->getMessage(),0,250),$app]);
            throw $e;
        } finally {if($db->inTransaction())$db->rollBack();$db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    }
    public static function pending(PDO $db,string $app,string $week): bool
    {
        return false; // campaigns retired 2026-10-21 — a week never waits for them
        if(!self::installed($db))return false;
        $key='W'.substr($week,1);
        $q=$db->prepare("SELECT 1 FROM waiz_bot_campaign_accounts a JOIN waiz_bot_campaigns c ON c.app=a.app
            WHERE a.app=? AND a.week_key=? AND c.enabled=1 AND a.status='active' AND a.next_at<a.ends_at LIMIT 1");$q->execute([$app,$key]);return (bool)$q->fetchColumn();
    }
    public static function accountState(PDO $db,string $app,int $uid,?DateTimeImmutable $at=null): ?array
    {
        if(!self::installed($db))return null;
        $now=$at??WaizAutobotClock::now();$q=$db->prepare("SELECT a.* FROM waiz_bot_campaign_accounts a JOIN waiz_bot_campaigns c ON c.app=a.app AND c.enabled=1
            WHERE a.app=? AND a.week_key=? AND a.user_id=? AND a.status IN('active','complete') AND a.ends_at>?");$q->execute([$app,WaizAutobotClock::week($now)['key'],$uid,$now->format('Y-m-d H:i:s')]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
        return $rows?['selected'=>true,'rows'=>$rows]:null;
    }
    public static function selectedIds(PDO $db,string $app): array
    {
        if(!self::installed($db))return [];
        $now=WaizAutobotClock::now();$q=$db->prepare("SELECT DISTINCT a.user_id FROM waiz_bot_campaign_accounts a JOIN waiz_bot_campaigns c ON c.app=a.app AND c.enabled=1
            WHERE a.app=? AND a.week_key=? AND a.status IN('active','complete') AND a.ends_at>?");
        $q->execute([$app,WaizAutobotClock::week($now)['key'],$now->format('Y-m-d H:i:s')]);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
    }
    public static function assertManualAvailable(PDO $db,string $app,int $uid): void
    {
        if(self::accountState($db,$app,$uid))throw new DomainException('This account belongs to the recurring weekly campaign. Pause that campaign before enabling an individual Auto Bot.');
    }
    public static function state(PDO $db,string $app,?DateTimeImmutable $at=null): array
    {
        $table=self::app($app);$now=$at??WaizAutobotClock::now();$week=WaizAutobotClock::week($now);
        $out=['app'=>$app,'server_ts'=>$now->getTimestamp(),'config'=>self::defaults($app),'week_key'=>$week['key'],'week_label'=>$week['start']->format('M j').' – '.$week['end']->modify('-1 day')->format('M j'),
            'eligible'=>count(self::eligible($db,$app,$week)),'last_tick'=>null,'last_error'=>'','week'=>null,'rows'=>[]];
        if(!self::installed($db))return $out;
        $q=$db->prepare('SELECT * FROM waiz_bot_campaigns WHERE app=?');$q->execute([$app]);$c=$q->fetch(PDO::FETCH_ASSOC);
        if($c){$out['config']=json_decode($c['config_json'],true);$out['config']['enabled']=(int)$c['enabled'];$out['last_tick']=$c['last_tick'];$out['last_error']=$c['last_error'];}
        $q=$db->prepare('SELECT * FROM waiz_bot_campaign_weeks WHERE app=? AND week_key=?');$q->execute([$app,$week['key']]);$out['week']=$q->fetch(PDO::FETCH_ASSOC)?:null;
        $q=$db->prepare("SELECT a.*,u.username FROM waiz_bot_campaign_accounts a LEFT JOIN {$table} u ON u.id=a.user_id WHERE a.app=? AND a.week_key=? ORDER BY a.start_at,a.user_id,a.board");$q->execute([$app,$week['key']]);$out['rows']=$q->fetchAll(PDO::FETCH_ASSOC);
        // Seeds and raw JSON are internal scheduling state, not UI data.
        foreach($out['rows'] as &$r){unset($r['seed']);$r['ranges']=json_decode($r['ranges_json'],true);unset($r['ranges_json']);}unset($r);
        return $out;
    }
}

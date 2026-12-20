<?php
declare(strict_types=1);

require_once __DIR__ . '/BotManagementService.php';

final class DashboardAnalyticsService
{
    private static bool $chartsHearnify = false;

    private const POINTS_PER_PESO = 1000.0;
    /** Revenue ESTIMATE per ad (Company → Watch Value), for analytics only — not what the apps fund. */
    private static function usdPerAd(): float { require_once __DIR__ . '/WatchValueService.php'; return WatchValueService::analyticsUsdPerAd(); }
    private const USD_TO_PHP = 60.0;

    /**
     * The overview aggregates several unindexed scans over six-figure tables
     * (points_history, monetag_app_claims, ...). Computed on every render that
     * cost 1-3 s locally and far more on live data, which is what made the
     * dashboard answer "took too long to respond". The numbers are totals and
     * rolling windows, so a 45 second snapshot shared by every viewer is
     * indistinguishable to an operator — and ?fresh=1 forces a recompute.
     */
    public static function overview(): array
    {
        $file = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'waiz_dash_overview_' . md5(__DIR__) . '.json';
        $fresh = isset($_GET['fresh']);
        $age = is_file($file) ? time() - (int) @filemtime($file) : PHP_INT_MAX;
        $hit = null;
        if (!$fresh && $age < 900) {
            $hit = json_decode((string) @file_get_contents($file), true);
            if (!is_array($hit) || !isset($hit['waiz'])) $hit = null;
        }
        if ($hit !== null && $age < 45) return $hit;
        /*
         * Stale-while-revalidate. Where the server can end the response early
         * (LiteSpeed on Hostinger, PHP-FPM), a snapshot under 15 minutes old is
         * answered at once and refreshed AFTER the operator already has the
         * page, so nobody waits on the scans. The snapshot's mtime is bumped
         * first so concurrent viewers do not all start a refresh.
         */
        $canDetach = function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request');
        if ($hit !== null && $canDetach) {
            @touch($file);
            register_shutdown_function(static function () use ($file): void {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                if (function_exists('litespeed_finish_request')) litespeed_finish_request();
                elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                try { self::overviewStore($file, self::overviewCompute()); }
                catch (Throwable $e) { error_log('Overview refresh: ' . $e->getMessage()); }
            });
            return $hit;
        }
        $data = self::overviewCompute();
        self::overviewStore($file, $data);
        return $data;
    }

    private static function overviewStore(string $file, array $data): void
    {
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, json_encode($data)) !== false) @rename($tmp, $file);
    }

    private static function overviewCompute(): array
    {
        $waiz=getDB();
        // PaldEarn unreachable: its figures read 0 (every query below is caught)
        // instead of the whole overview failing.
        try { $pald=BotManagementService::paldDb(); } catch (Throwable $e) { $pald=$waiz; error_log('Overview without PaldEarn: '.$e->getMessage()); }
        // This overview only displays subscriber totals. Calling the broader
        // bot metric helpers here also ran several schema ensure routines on
        // every render, even though none of their other values were used.
        $wm=['subscribers'=>(int)self::number($waiz,'SELECT COUNT(*) FROM waiz_telegram_bot_subscribers WHERE active=1')];
        $pm=['subscribers'=>(int)self::number($pald,'SELECT COUNT(*) FROM pe_users WHERE tg_id>0')];
        $earn="points>0 AND status='success' AND (source LIKE 'Get Code%' OR source LIKE 'Waiz Code%' OR source LIKE 'Quiz%' OR source LIKE 'Invite%' OR source='Referral Bonus' OR source LIKE 'Daily Mission%')";
        $week="created_at>=DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY) AND created_at<DATE_ADD(DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY),INTERVAL 7 DAY)";
        $waizWeekly=self::number($waiz,"SELECT COALESCE(SUM(points),0) FROM points_history WHERE {$earn} AND {$week}");$waizTotal=self::number($waiz,"SELECT COALESCE(SUM(points),0) FROM points_history WHERE {$earn}");
        $paldWeekly=self::number($pald,"SELECT COALESCE(SUM(points),0) FROM pe_log WHERE points>0 AND type NOT IN ('referral','bonus','welcome_bonus','new_user_bonus') AND COALESCE(note,'') NOT LIKE '%bonus%' AND {$week}");
        [$cycleStart,$cycleEnd]=self::adCycle();$waizToday=self::waizAds($waiz,'today');$waizTotalAds=self::waizAds($waiz,'cycle',$cycleStart,$cycleEnd);$waizWeek=self::waizAds($waiz,'week');$paldToday=self::paldAds($pald,'today');$paldTotal=self::paldAds($pald,'cycle',$cycleStart,$cycleEnd);$paldWeek=self::paldAds($pald,'week');
        $hfToday=0;$hfTotal=0;$hfWeek=0;if(hfHasDatabase()){$hf=getHearnifyDB();if(dashTableExists($hf,'hf_ad_events')){
            require_once dirname(__DIR__,2).'/shared/autobot-clock.php';
            $tz=new DateTimeZone('Asia/Manila');$offset=WaizAutobotClock::offset($hf);
            $hfDay=WaizAutobotClock::toDb(new DateTimeImmutable('today',$tz),$offset);
            $hfWeekStart=WaizAutobotClock::toDb(new DateTimeImmutable('monday this week',$tz),$offset);
            $hfCycleStart=WaizAutobotClock::toDb(new DateTimeImmutable($cycleStart,$tz),$offset);
            $hfCycleEnd=WaizAutobotClock::toDb(new DateTimeImmutable($cycleEnd,$tz),$offset);
            $hfToday=(int)self::number($hf,"SELECT COUNT(*) FROM hf_ad_events WHERE verified=1 AND created_at>=".$hf->quote($hfDay));
            $hfTotal=(int)self::number($hf,"SELECT COUNT(*) FROM hf_ad_events WHERE verified=1 AND created_at>=".$hf->quote($hfCycleStart).' AND created_at<'.$hf->quote($hfCycleEnd));
            $hfWeek=(int)self::number($hf,"SELECT COUNT(*) FROM hf_ad_events WHERE verified=1 AND created_at>=".$hf->quote($hfWeekStart));
        }}else{
            try{
                require_once __DIR__.'/CloudConnectService.php';
                if(CloudConnectService::isConnected('hearnify','database')){
                    $day=self::utc('today');$weekStart=self::utc('monday this week');$cycleFrom=self::utc($cycleStart);$cycleTo=self::utc($cycleEnd);
                    $q=CloudConnectService::remoteQuery('hearnify',"SELECT COUNT(*) AS n FROM hf_ad_events WHERE verified=1 AND created_at>='{$day}'");$hfToday=(int)($q[0]['n']??0);
                    $q=CloudConnectService::remoteQuery('hearnify',"SELECT COUNT(*) AS n FROM hf_ad_events WHERE verified=1 AND created_at>='{$cycleFrom}' AND created_at<'{$cycleTo}'");$hfTotal=(int)($q[0]['n']??0);
                    $q=CloudConnectService::remoteQuery('hearnify',"SELECT COUNT(*) AS n FROM hf_ad_events WHERE verified=1 AND created_at>='{$weekStart}'");$hfWeek=(int)($q[0]['n']??0);
                }
            }catch(Throwable $e){error_log('Hearnify cloud ads: '.$e->getMessage());}
        }
        $trToday=0;$trTotal=0;$trWeek=0;
        try {
            require_once __DIR__.'/TracearnAdminService.php';
            if(TracearnAdminService::available()){
                $tr=\Tracearn\DB::connection();
                if(dashTableExists($tr,'tr_ad_claims')){
                    $trToday=(int)self::number($tr,"SELECT COUNT(*) FROM tr_ad_claims WHERE status='consumed' AND consumed_at>=CURDATE()");
                    $trTotal=(int)self::number($tr,"SELECT COUNT(*) FROM tr_ad_claims WHERE status='consumed' AND consumed_at>=".$tr->quote($cycleStart).' AND consumed_at<'.$tr->quote($cycleEnd));
                    $trWeek=(int)self::number($tr,"SELECT COUNT(*) FROM tr_ad_claims WHERE status='consumed' AND consumed_at>=DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY)");
                }
            }
        } catch(Throwable $e){error_log('Tracearn ad metrics: '.$e->getMessage());}
        $adsToday=$waizToday+$paldToday+$hfToday+$trToday;$adsTotal=$waizTotalAds+$paldTotal+$hfTotal+$trTotal;$adsWeek=$waizWeek+$paldWeek+$hfWeek+$trWeek;$weekPhp=self::phpForAds($adsWeek);
        $waizReal=dashColumnExists($waiz,'users','is_dummy')?'is_dummy=0':'1=1';
        $paldReal=dashColumnExists($pald,'pe_users','is_dummy')?'is_dummy=0':'1=1';
        $wu=(int)self::number($waiz,"SELECT COUNT(*) FROM users WHERE {$waizReal}");
        $wo=(int)self::number($waiz,"SELECT COUNT(*) FROM users WHERE last_seen>=NOW()-INTERVAL 10 MINUTE AND {$waizReal}");
        $wa=(int)self::number($waiz,"SELECT COUNT(*) FROM users WHERE last_seen>=NOW()-INTERVAL 5 DAY AND {$waizReal}");
        $pu=(int)self::number($pald,"SELECT COUNT(*) FROM pe_users WHERE {$paldReal}");
        $po=(int)self::number($pald,"SELECT COUNT(*) FROM pe_users WHERE COALESCE(last_seen,ad_last_at)>=NOW()-INTERVAL 10 MINUTE AND {$paldReal}");
        // Online today (2026-11-12): players seen since midnight, per app (each app counts its own accounts).
        $wt=(int)self::number($waiz,"SELECT COUNT(*) FROM users WHERE last_seen>=CURDATE() AND {$waizReal}");
        $pt=(int)self::number($pald,"SELECT COUNT(*) FROM pe_users WHERE GREATEST(COALESCE(last_seen,'1970-01-01'),COALESCE(ad_last_at,'1970-01-01'))>=CURDATE() AND {$paldReal}");
        return ['waiz'=>['users'=>$wu,'online'=>$wo,'today'=>$wt,'offline'=>max(0,$wu-$wo),'active_5d'=>$wa,'inactive_5d'=>max(0,$wu-$wa),'active_pct'=>$wu?round($wa/$wu*100,1):0,'weekly_points'=>(int)$waizWeekly,'total_points'=>(int)$waizTotal,'subscribers'=>(int)($wm['subscribers']??0)],'pald'=>['users'=>$pu,'online'=>$po,'today'=>$pt,'offline'=>max(0,$pu-$po),'weekly_points'=>(int)$paldWeekly,'subscribers'=>(int)($pm['subscribers']??0)],'hearnify'=>dashHearnifyMetrics(),'tracearn'=>self::tracearn(),'ads'=>['today'=>$adsToday,'total'=>$adsTotal,'today_usd'=>round($adsToday*self::usdPerAd(),6),'today_php'=>self::phpForAds($adsToday),'total_usd'=>round($adsTotal*self::usdPerAd(),6),'total_php'=>self::phpForAds($adsTotal),'week'=>$adsWeek,'week_php'=>$weekPhp,'by_app'=>['learnify'=>$waizToday,'paldearn'=>$paldToday,'hearnify'=>$hfToday,'tracearn'=>$trToday],'by_app_php'=>['learnify'=>self::phpForAds($waizToday),'paldearn'=>self::phpForAds($paldToday),'hearnify'=>self::phpForAds($hfToday),'tracearn'=>self::phpForAds($trToday)],'agent_pool_php'=>round($weekPhp*.30,2),'cycle_start'=>$cycleStart,'cycle_end'=>date('Y-m-d',strtotime($cycleEnd.' -1 day'))],'charts'=>self::charts($waiz,$pald),'charts_hearnify'=>self::$chartsHearnify,'generated_at'=>date('M j, Y · g:i A')];
    }

    /**
     * Tracearn's slice of the company overview.
     *
     * Wrapped whole: Tracearn is the newest app and may not be installed on
     * every environment, and a missing app must never take the company
     * dashboard down with it — a zeroed card is the correct degraded state.
     */
    private static function tracearn():array{
        try{
            require_once __DIR__.'/TracearnAdminService.php';
            if(!TracearnAdminService::available())return['users'=>0,'online'=>0,'offline'=>0,'routes_today'=>0,'points_today'=>0,'liability_php'=>0,'available'=>false];
            $o=TracearnAdminService::overview();
            $db=\Tracearn\DB::connection();
            if(dashColumnExists($db,'tr_users','is_dummy')){
                $o['users']=(int)self::number($db,'SELECT COUNT(*) FROM tr_users WHERE is_dummy=0');
                $o['active_now']=(int)self::number($db,'SELECT COUNT(*) FROM tr_users WHERE is_dummy=0 AND last_seen>=NOW()-INTERVAL 10 MINUTE');
                // This local practice ledger has no cash exchange rate.
                $o['liability_php']=0;
            }
            $today=dashColumnExists($db,'tr_users','last_seen')?(int)self::number($db,'SELECT COUNT(*) FROM tr_users WHERE last_seen>=CURDATE()'.(dashColumnExists($db,'tr_users','is_dummy')?' AND is_dummy=0':'')):0;
            return['users'=>(int)$o['users'],'online'=>(int)$o['active_now'],'today'=>$today,'offline'=>max(0,(int)$o['users']-(int)$o['active_now']),
                   'routes_today'=>(int)$o['routes_today'],'points_today'=>(int)$o['points_today'],
                   'liability_php'=>(float)$o['liability_php'],'available'=>true];
        }catch(Throwable $e){
            error_log('Company overview (tracearn): '.$e->getMessage());
            return['users'=>0,'online'=>0,'offline'=>0,'routes_today'=>0,'points_today'=>0,'liability_php'=>0,'available'=>false];
        }
    }

    private static function number(PDO $db,string $sql):float{try{$v=$db->query($sql)->fetchColumn();return is_numeric($v)?(float)$v:0.0;}catch(Throwable $e){error_log('Dashboard analytics: '.$e->getMessage());return 0.0;}}
    private static function waizAds(PDO $db,string $period,string $start='',string $end=''):int{$where=match($period){'today'=>" AND COALESCE(consumed_at,created_at)>=CURDATE()",'week'=>" AND COALESCE(consumed_at,created_at)>=DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY)",'cycle'=>' AND COALESCE(consumed_at,created_at)>='.$db->quote($start).' AND COALESCE(consumed_at,created_at)<'.$db->quote($end),default=>''};$pw=match($period){'today'=>" AND p.created_at>=CURDATE()",'week'=>" AND p.created_at>=DATE_SUB(CURDATE(),INTERVAL WEEKDAY(CURDATE()) DAY)",'cycle'=>' AND p.created_at>='.$db->quote($start).' AND p.created_at<'.$db->quote($end),default=>''};return(int)self::number($db,"SELECT COUNT(*) FROM monetag_app_claims WHERE status='consumed'{$where}")+(int)self::number($db,"SELECT COUNT(DISTINCT p.ymid) FROM monetag_postbacks p WHERE p.event_type='impression' AND p.reward_event_type='valued' AND NOT EXISTS(SELECT 1 FROM monetag_app_claims c WHERE c.token=p.ymid AND c.status='consumed' LIMIT 1){$pw}");}
    /**
     * Pald Earn ads. The rebuilt app (2026-10-18) records each rewarded video in pe_ad_attempts_v2 and marks the
     * video that completes a Monetag + AdsGram pair with ad_unit = 1, so a pair counts once (Learnify's "1 tap =
     * 1 ad"). Counting only the old pe_ad_claims table showed Pald as 0 ads; its rows still count for history.
     * The Pald connection runs in UTC, so the Manila day, week and cycle boundaries are converted first.
     */
    private static function paldAds(PDO $db,string $period,string $start='',string $end=''):int{
        // Both Pald tables use UTC timestamps; period boundaries are Manila wall time.
        [$from,$to]=match($period){'today'=>[self::utc('today'),self::utc('tomorrow')],'week'=>[self::utc('monday this week'),self::utc('monday next week')],'cycle'=>[self::utc($start),self::utc($end)],default=>['','']};
        $legacy=($from!==''?' AND COALESCE(consumed_at,created_at)>='.$db->quote($from):'').($to!==''?' AND COALESCE(consumed_at,created_at)<'.$db->quote($to):'');
        $legacy=(int)self::number($db,"SELECT COUNT(*) FROM pe_ad_claims WHERE status='consumed'{$legacy}");
        $v2=($from!==''?' AND valued_at>='.$db->quote($from):'').($to!==''?' AND valued_at<'.$db->quote($to):'');
        return $legacy+(int)self::number($db,'SELECT '.self::paldUnit($db)." FROM pe_ad_attempts_v2 WHERE status='credited'{$v2}");}
    /** A Manila wall-clock time as the UTC string the Pald tables store. */
    private static function utc(string $manila):string{return(new DateTimeImmutable($manila,new DateTimeZone('Asia/Manila')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
    /** Paired videos count once where the column exists (migration 033); every credited video before that. */
    private static function paldUnit(PDO $db):string{static $u=null;return $u??=(dashColumnExists($db,'pe_ad_attempts_v2','ad_unit')?'COALESCE(SUM(ad_unit),0)':'COUNT(*)');}
    private static function adCycle():array{$tz=new DateTimeZone('Asia/Manila');$anchor=new DateTimeImmutable('2026-08-17 00:00:00',$tz);$now=new DateTimeImmutable('today',$tz);if($now<$anchor)$start=$now->modify('monday this week');else{$days=(int)$anchor->diff($now)->format('%a');$start=$anchor->modify('+'.(intdiv($days,14)*14).' days');}$end=$start->modify('+14 days');return[$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')];}
    private static function phpForAds(int $ads):float{return round($ads*self::usdPerAd()*self::USD_TO_PHP,2);}
    private static function charts(PDO $waiz,PDO $pald):array{$days=[];for($i=29;$i>=0;$i--){$date=date('Y-m-d',strtotime("-{$i} days"));$days[$date]=['date'=>$date,'label'=>date('M j',strtotime($date)),'waiz_users'=>0,'pald_users'=>0,'waiz_ads'=>0,'pald_ads'=>0];}$wr=dashColumnExists($waiz,'users','is_dummy')?' AND is_dummy=0':'';$pr=dashColumnExists($pald,'pe_users','is_dummy')?' AND is_dummy=0':'';self::merge($days,self::rows($waiz,"SELECT DATE(created_at) day,COUNT(*) value FROM users WHERE created_at>=CURDATE()-INTERVAL 29 DAY{$wr} GROUP BY DATE(created_at)"),'waiz_users');$pFrom=$pald->quote(self::utc('today -29 days'));self::merge($days,self::rows($pald,"SELECT DATE(DATE_ADD(created_at,INTERVAL 8 HOUR)) day,COUNT(*) value FROM pe_users WHERE created_at>={$pFrom}{$pr} GROUP BY DATE(DATE_ADD(created_at,INTERVAL 8 HOUR))"),'pald_users');self::merge($days,self::rows($waiz,"SELECT day,SUM(value) value FROM (SELECT DATE(COALESCE(consumed_at,created_at)) day,COUNT(*) value FROM monetag_app_claims WHERE status='consumed' AND COALESCE(consumed_at,created_at)>=CURDATE()-INTERVAL 29 DAY GROUP BY DATE(COALESCE(consumed_at,created_at)) UNION ALL SELECT DATE(p.created_at),COUNT(DISTINCT p.ymid) FROM monetag_postbacks p WHERE p.event_type='impression' AND p.reward_event_type='valued' AND p.created_at>=CURDATE()-INTERVAL 29 DAY AND NOT EXISTS(SELECT 1 FROM monetag_app_claims c WHERE c.token=p.ymid AND c.status='consumed' LIMIT 1) GROUP BY DATE(p.created_at)) d GROUP BY day"),'waiz_ads');self::merge($days,self::rows($pald,"SELECT DATE(DATE_ADD(COALESCE(consumed_at,created_at),INTERVAL 8 HOUR)) day,COUNT(*) value FROM pe_ad_claims WHERE status='consumed' AND COALESCE(consumed_at,created_at)>={$pFrom} GROUP BY DATE(DATE_ADD(COALESCE(consumed_at,created_at),INTERVAL 8 HOUR))"),'pald_ads');self::add($days,self::rows($pald,'SELECT DATE(DATE_ADD(valued_at,INTERVAL 8 HOUR)) day,'.str_replace('COALESCE(SUM(ad_unit),0)','SUM(ad_unit)',self::paldUnit($pald))." value FROM pe_ad_attempts_v2 WHERE status='credited' AND valued_at>={$pFrom} GROUP BY DATE(DATE_ADD(valued_at,INTERVAL 8 HOUR))"),'pald_ads');foreach($days as &$d){$d['hearnify_users']=0;$d['hearnify_ads']=0;}unset($d);self::hearnifyCharts($days);return array_values($days);}
    /** Hearnify daily series: local DB when present, else the connected cloud database (D1/Worker = SQLite syntax). */
    private static function hearnifyCharts(array &$days):void{
        try{
            if(function_exists('hfHasDatabase')&&hfHasDatabase()){
                $hf=getHearnifyDB();self::$chartsHearnify=true;
                $real=dashColumnExists($hf,'hf_users','is_dummy')?' AND is_dummy=0':'';
                require_once dirname(__DIR__,2).'/shared/autobot-clock.php';
                $tz=new DateTimeZone('Asia/Manila');$off=WaizAutobotClock::offset($hf);$from=WaizAutobotClock::toDb(new DateTimeImmutable('today -29 days',$tz),$off);$shift=28800-$off;
                self::merge($days,self::rows($hf,"SELECT DATE(created_at + INTERVAL {$shift} SECOND) day,COUNT(*) value FROM hf_users WHERE created_at>=".$hf->quote($from)."{$real} GROUP BY DATE(created_at + INTERVAL {$shift} SECOND)"),'hearnify_users');
                if(dashTableExists($hf,'hf_ad_events'))self::merge($days,self::rows($hf,"SELECT DATE(created_at + INTERVAL {$shift} SECOND) day,COUNT(*) value FROM hf_ad_events WHERE verified=1 AND created_at>=".$hf->quote($from)." GROUP BY DATE(created_at + INTERVAL {$shift} SECOND)"),'hearnify_ads');
                return;
            }
            require_once __DIR__.'/CloudConnectService.php';
            if(!CloudConnectService::isConnected('hearnify','database'))return;
            $from=self::utc('today -29 days');
            $users=CloudConnectService::remoteQuery('hearnify',"SELECT substr(datetime(created_at,'+8 hours'),1,10) AS day, COUNT(*) AS value FROM hf_users WHERE telegram_id>0 AND created_at>='{$from}' GROUP BY substr(datetime(created_at,'+8 hours'),1,10)");
            if($users===null)return;
            self::$chartsHearnify=true;self::merge($days,$users,'hearnify_users');
            $ads=CloudConnectService::remoteQuery('hearnify',"SELECT substr(datetime(created_at,'+8 hours'),1,10) AS day, COUNT(*) AS value FROM hf_ad_events WHERE verified=1 AND created_at>='{$from}' GROUP BY substr(datetime(created_at,'+8 hours'),1,10)");
            if($ads!==null)self::merge($days,$ads,'hearnify_ads');
        }catch(Throwable $e){error_log('Hearnify chart series: '.$e->getMessage());}
    }
    private static function rows(PDO $db,string $sql):array{try{return$db->query($sql)->fetchAll(PDO::FETCH_ASSOC)?:[];}catch(Throwable $e){error_log('Dashboard chart: '.$e->getMessage());return[];}}
    private static function merge(array &$days,array $rows,string $field):void{foreach($rows as $r){$d=(string)($r['day']??'');if(isset($days[$d]))$days[$d][$field]=(int)($r['value']??0);}}
    private static function add(array &$days,array $rows,string $field):void{foreach($rows as $r){$d=(string)($r['day']??'');if(isset($days[$d]))$days[$d][$field]+=(int)($r['value']??0);}}
}

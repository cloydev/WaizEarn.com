<?php
declare(strict_types=1);

require_once __DIR__.'/DashboardBalanceService.php';
require_once __DIR__.'/DashboardIdentityService.php';

final class DashboardUserService
{
    public static function list(array $input): array
    {
        $db=getDB();ensureUserAutobotTable($db);try{waizAutobotTick();}catch(Throwable $e){error_log('Dashboard Auto Bot tick: '.$e->getMessage());}$q=mb_substr(trim((string)($input['q']??'')),0,120);$filter=(string)($input['filter']??'all');$allowed=['all','online','offline','active_5d','inactive_5d','old_users','suspended','high_points','bot_users'];if(!in_array($filter,$allowed,true))$filter='all';/* 10 rows a page by default. The floor used to be 20 with a default of 40,
           which meant the directory ALWAYS painted 40 rows — 40 avatars, 40 status
           chips and 40 click handlers rebound on every filter keystroke. That is
           what made the admin view drop frames; the query was never the slow part. */
        $page=max(1,(int)($input['page']??1));$limit=max(5,min(100,(int)($input['limit']??10)));$where=['1=1'];$params=[];
        if($q!==''){$like='%'.$q.'%';$where[]='(u.username LIKE ? OR CAST(u.id AS CHAR) LIKE ? OR u.user_code LIKE ? OR COALESCE(u.email,\'\') LIKE ? OR COALESCE(u.phone,\'\') LIKE ? OR COALESCE(u.telegram_id,u.tg_user_id,0) LIKE ?)';$params=array_fill(0,6,$like);}
        if($filter==='online')$where[]='u.last_seen>=NOW()-INTERVAL 10 MINUTE';elseif($filter==='offline')$where[]='(u.last_seen<NOW()-INTERVAL 10 MINUTE OR u.last_seen IS NULL)';elseif($filter==='active_5d')$where[]='u.last_seen>=NOW()-INTERVAL 5 DAY';elseif($filter==='inactive_5d')$where[]='(u.last_seen<NOW()-INTERVAL 5 DAY OR u.last_seen IS NULL)';elseif($filter==='old_users')$where[]='u.created_at < NOW()-INTERVAL 30 DAY';elseif($filter==='suspended')$where[]="u.status='suspended'";elseif($filter==='bot_users')$where[]='COALESCE(ab.active,0)=1';
        $clause=implode(' AND ',$where);$count=$db->prepare("SELECT COUNT(*) FROM users u LEFT JOIN waiz_user_autobot ab ON ab.user_id=u.id WHERE {$clause}");$count->execute($params);$total=(int)$count->fetchColumn();$order=$filter==='high_points'?'u.points DESC,u.id DESC':($filter==='inactive_5d'?'u.last_seen IS NOT NULL,u.last_seen ASC,u.id DESC':($filter==='old_users'?'u.created_at ASC,u.id ASC':'u.id DESC'));$offset=($page-1)*$limit;
        $stmt=$db->prepare("SELECT u.id,u.user_code,u.username,u.email,u.phone,u.telegram_id,u.tg_user_id,u.avatar,u.points,u.waiz_cash,u.status,u.created_at,u.last_seen,u.total_ads_watched,u.is_admin,COALESCE(ab.active,0) autobot_active FROM users u LEFT JOIN waiz_user_autobot ab ON ab.user_id=u.id WHERE {$clause} ORDER BY {$order} LIMIT {$limit} OFFSET {$offset}");$stmt->execute($params);$rows=$stmt->fetchAll(PDO::FETCH_ASSOC)?:[];$ids=array_map(fn($r)=>(int)$r['id'],$rows);$quiz=self::quizCounts($db,$ids);
        foreach($rows as &$row){$id=(int)$row['id'];$row['quiz_correct']=$quiz[$id]??0;$row['online']=!empty($row['last_seen'])&&strtotime((string)$row['last_seen'])>=strtotime('-10 minutes');$row['avatar_url']=self::avatarUrl((string)($row['avatar']??''));$row['telegram_user_id']=(string)($row['telegram_id']?:$row['tg_user_id']?:'');}
        return ['users'=>$rows,'pagination'=>['page'=>$page,'pages'=>max(1,(int)ceil($total/$limit)),'total'=>$total,'limit'=>$limit],'filter'=>$filter];
    }

    public static function detail(int $id): array
    {
        $db=getDB();ensureUserAutobotTable($db);$stmt=$db->prepare('SELECT id,user_code,username,email,phone,telegram_id,tg_user_id,avatar,points,waiz_cash,status,created_at,last_seen,total_ads_watched,is_admin FROM users WHERE id=?');$stmt->execute([$id]);$u=$stmt->fetch(PDO::FETCH_ASSOC);if(!$u)throw new DomainException('User not found.');$q=$db->prepare('SELECT COALESCE(SUM(correct_count),0) FROM user_quiz_sessions WHERE user_id=?');$q->execute([$id]);$u['quiz_correct']=(int)$q->fetchColumn();$u['online']=!empty($u['last_seen'])&&strtotime((string)$u['last_seen'])>=strtotime('-10 minutes');$u['avatar_url']=self::avatarUrl((string)($u['avatar']??''));$u['telegram_user_id']=(string)($u['telegram_id']?:$u['tg_user_id']?:'');$u['autobot']=getUserAutobot($id);$u['bot_subscriber']=false;if(dashTableExists($db,'waiz_telegram_bot_subscribers')&&$u['telegram_user_id']!==''){$s=$db->prepare('SELECT active FROM waiz_telegram_bot_subscribers WHERE telegram_id=?');$s->execute([$u['telegram_user_id']]);$u['bot_subscriber']=(int)$s->fetchColumn()===1;}
        $activities=[];if(dashTableExists($db,'points_history')){$a=$db->prepare("SELECT COALESCE(source,'Activity') source,points,status,COALESCE(reason_detail,'') detail,created_at FROM points_history WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT 30");$a->execute([$id]);$activities=$a->fetchAll(PDO::FETCH_ASSOC)?:[];}
        // The Activities modal shows each ledger on its own tab instead of one
        // endless scroll, so every tab is fetched here rather than lazily.
        $redeems=[];if(dashTableExists($db,'redeem_transactions')){$r=$db->prepare("SELECT id,points,pesos,currency,method,status,acc_number,created_at FROM redeem_transactions WHERE user_id=? ORDER BY id DESC LIMIT 25");$r->execute([$id]);$redeems=$r->fetchAll(PDO::FETCH_ASSOC)?:[];}
        $cash=[];if(dashTableExists($db,'waiz_cash_transactions')){$c=$db->prepare("SELECT amount,type,description,created_at FROM waiz_cash_transactions WHERE user_id=? ORDER BY id DESC LIMIT 25");$c->execute([$id]);$cash=$c->fetchAll(PDO::FETCH_ASSOC)?:[];}
        $u['balances']=DashboardBalanceService::snapshot('learnify',$id);
        // The same person in the other two apps, matched on Telegram id.
        $u['linked']=DashboardIdentityService::linked((string)$u['telegram_user_id'],'learnify');
        $summary=[
            'earned'=>array_sum(array_map(fn($r)=>max(0,(int)$r['points']),$activities)),
            'spent'=>abs(array_sum(array_map(fn($r)=>min(0,(int)$r['points']),$activities))),
            'redeems'=>count($redeems),
            'pending'=>count(array_filter($redeems,fn($r)=>(string)$r['status']==='pending')),
        ];
        return ['user'=>$u,'activities'=>$activities,'redeems'=>$redeems,'cash'=>$cash,'summary'=>$summary];
    }

    private static function quizCounts(PDO $db,array $ids):array{if(!$ids||!dashTableExists($db,'user_quiz_sessions'))return[];$marks=implode(',',array_fill(0,count($ids),'?'));$s=$db->prepare("SELECT user_id,COALESCE(SUM(correct_count),0) total FROM user_quiz_sessions WHERE user_id IN ({$marks}) GROUP BY user_id");$s->execute($ids);$out=[];foreach($s->fetchAll(PDO::FETCH_ASSOC) as $r)$out[(int)$r['user_id']]=(int)$r['total'];return$out;}
    public static function avatarUrl(string $avatar):string{$avatar=trim($avatar);if($avatar===''||$avatar==='default')return'../learnify/images/learnify-logo-256.png';if(preg_match('#^(?:https?:)?//#i',$avatar)||str_starts_with($avatar,'/'))return$avatar;return'../'.ltrim($avatar,'./');}
}

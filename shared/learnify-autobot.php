<?php
declare(strict_types=1);
require_once __DIR__.'/autobot-clock.php';

/** Same transactional writer in the dashboard and Learnify runtime. */
function waizLearnifyAutobotTick(PDO $db,bool $force=false,?DateTimeImmutable $at=null): void
{
    // Retired 2026-10-21: the Auto Bot generated activity for accounts that belong to nobody
    // (answers, XP and ranking counts). Simulated activity is not shown to players any more.
    return;
    if($db->inTransaction()) return;
    if(function_exists('ensureUserAutobotTable')) ensureUserAutobotTable($db);
    if(!wlrAutobotSchema($db)) return;
    wlrEnsureSchema($db);
    if((int)$db->query('SELECT COUNT(*) FROM waiz_user_autobot WHERE active=1 AND xp_amount>0')->fetchColumn()>0) {
        if(function_exists('ensureXpKeyHistorySchema'))ensureXpKeyHistorySchema($db);
        else $db->exec("CREATE TABLE IF NOT EXISTS waiz_xp_history(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NOT NULL,amount INT NOT NULL,source VARCHAR(160),created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,KEY idx_xp_history_user(user_id,id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    $age=$db->query('SELECT TIMESTAMPDIFF(SECOND,updated_at,NOW()) FROM waiz_user_autobot WHERE user_id=0')->fetchColumn();
    if(!$force && $age!==false && (int)$age<60) return;
    if((int)$db->query("SELECT GET_LOCK('waiz_autobot_tick',0)")->fetchColumn()!==1) return;
    try {
        $now=$at??WaizAutobotClock::now();$offset=WaizAutobotClock::offset($db);
        $ids=$db->query("SELECT b.user_id FROM waiz_user_autobot b JOIN users u ON u.id=b.user_id
            WHERE b.active=1 AND b.user_id>0 AND COALESCE(u.status,'active')='active' ORDER BY b.user_id")->fetchAll(PDO::FETCH_COLUMN);
        $failure=null;
        foreach($ids as $uid) {
            $db->beginTransaction();
            try {
                $q=$db->prepare('SELECT * FROM waiz_user_autobot WHERE user_id=? AND active=1 FOR UPDATE');$q->execute([$uid]);
                $r=$q->fetch(PDO::FETCH_ASSOC);
                if(!$r) {$db->commit();continue;}
                $xpChanged=false;
                foreach(['keys','friends','invites','points','xp','wc'] as $group) {
                    $flag=match($group){'keys'=>'weekly_enabled','friends'=>'monthly_enabled','invites'=>'invites_enabled',default=>'other_enabled'};
                    $period=WaizAutobotClock::period((string)$r[$group==='friends'?'month_period':'week_period']);
                    if(!$period || empty($r[$flag]) || (float)$r[$group.'_amount']<=0) continue;
                    // A manual close is already frozen and must not gain new score.
                    $closed=$db->prepare("SELECT 1 FROM waiz_rank_periods WHERE board=? AND period_key=? AND status='settled'");
                    $closed->execute([$group==='friends'?'monthly':'weekly',$r[$group==='friends'?'month_period':'week_period']]);
                    if($closed->fetchColumn()) continue;
                    $drops=WaizAutobotClock::due($r[$group.'_last_at'],(int)$r[$group.'_hours'],$period,$now,$offset);
                    if(!$drops) continue;
                    $amount=(float)$r[$group.'_amount'];$total=$amount*count($drops);
                    if(in_array($group,['keys','friends','invites'],true)) {
                        $col=match($group){'keys'=>'bot_correct','friends'=>'bot_friend_correct',default=>'bot_friends'};
                        $days=[];foreach($drops as $drop) {$d=$drop->format('Y-m-d');$days[$d]=['count'=>($days[$d]['count']??0)+(int)$amount,'at'=>$drop];}
                        foreach($days as $day=>$v) $db->prepare("INSERT INTO waiz_rank_counts(user_id,day,{$col},updated_at) VALUES(?,?,?,?)
                            ON DUPLICATE KEY UPDATE {$col}={$col}+VALUES({$col}),updated_at=GREATEST(updated_at,VALUES(updated_at))")
                            ->execute([$uid,$day,$v['count'],WaizAutobotClock::toDb($v['at'],$offset)]);
                        if($group==='invites') $db->prepare('UPDATE users SET successful_invites=COALESCE(successful_invites,0)+? WHERE id=?')->execute([(int)$total,$uid]);
                    } elseif($group==='points') {
                        $db->prepare('UPDATE users SET points=points+? WHERE id=?')->execute([(int)$total,$uid]);
                        if(insertPointsHistory($db,['user_id'=>(int)$uid,'source'=>'Auto Bot','points'=>(int)$total,'status'=>'success','created_at'=>WaizAutobotClock::toDb($now,$offset)])===false)throw new RuntimeException('Auto Bot points history was not recorded.');
                    } elseif($group==='xp') {
                        $db->prepare('UPDATE users SET xp=xp+? WHERE id=?')->execute([(int)$total,$uid]);
                        $db->prepare("INSERT INTO waiz_xp_history(user_id,amount,source,created_at) VALUES(?,?,'Auto Bot',NOW())")->execute([$uid,(int)$total]);
                        $xpChanged=true;
                    } else {
                        $db->prepare('UPDATE users SET waiz_cash=waiz_cash+? WHERE id=?')->execute([$total,$uid]);
                        if(insertWaizCashTransaction($db,(int)$uid,$total,'credit','Auto Bot')===false)throw new RuntimeException('Auto Bot cash history was not recorded.');
                    }
                    $db->prepare("UPDATE waiz_user_autobot SET {$group}_last_at=? WHERE user_id=?")
                        ->execute([WaizAutobotClock::toDb(end($drops),$offset),$uid]);
                }
                $db->commit();
                if($xpChanged&&function_exists('updateUserLevel')){try{updateUserLevel((int)$uid);}catch(Throwable $e){error_log('Auto Bot level refresh: '.$e->getMessage());}}
            } catch(Throwable $e) {if($db->inTransaction())$db->rollBack();$failure??=$e;}
        }
        if($failure)throw $failure;
        // Expire only after the final due drops were recorded, before settlement.
        if(!$at) wlrAutobotExpire($db);
        $db->exec("INSERT INTO waiz_user_autobot(user_id,active,updated_at) VALUES(0,0,NOW()) ON DUPLICATE KEY UPDATE updated_at=NOW()");
    } finally {if($db->inTransaction())$db->rollBack();$db->query("SELECT RELEASE_LOCK('waiz_autobot_tick')");}
}

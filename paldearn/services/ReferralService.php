<?php
declare(strict_types=1);
namespace PaldEarn;
final class ReferralService {
 public const POINTS_PERCENT=3,IRONS_PER_LEVEL=4,QUALIFY_GAMES=5,QUALIFY_DAYS=2;
 public static function qualify(int $uid): void {$r=DB::one('SELECT * FROM pe_referrals WHERE invitee_id=? FOR UPDATE',[$uid]);if(!$r||$r['qualified'])return;$n=DB::one('SELECT COUNT(*) runs,COUNT(DISTINCT day) days FROM pe_game_runs WHERE user_id=? AND valid=1',[$uid]);if($n['runs']<self::QUALIFY_GAMES||$n['days']<self::QUALIFY_DAYS)return;/* invite guard (2026-11-13): a friend on the inviter's phone, a second account on a phone or an emulator never qualifies; 'wait' = decided on a later game */if(InviteGuardService::check($r)!=='')return;DB::run('UPDATE pe_referrals SET qualified=1,qualified_at=UTC_TIMESTAMP() WHERE invitee_id=?',[$uid]);$inv=(int)$r['inviter_id'];DB::profile($inv,true);$count=(int)DB::one('SELECT COUNT(*) n FROM pe_referrals WHERE inviter_id=? AND qualified=1',[$inv])['n'];$week=peWeekMonday();$xp=(int)DB::one("SELECT COALESCE(SUM(amount),0) n FROM pe_progress_events WHERE user_id=? AND kind='xp' AND business_key LIKE 'ref-xp:%' AND period>=?",[$inv,$week])['n'];if($xp<2000)ProgressionService::event($inv,'ref-xp:'.$uid,'xp',200);foreach([5,10,20,50,100] as $t)if($count>=$t)ProgressionService::event($inv,'ref-star:'.$inv.':'.$t,'star',1);self::levelBonus($uid,(int)DB::profile($uid)['level']);ProgressionService::advance($inv);ProductService::notify($inv,'A friend qualified','Your friend’s future game rewards now earn you a 3% share.');}
 public static function commission(int $uid,int $points,string $source): void {$r=DB::one('SELECT * FROM pe_referrals WHERE invitee_id=? AND qualified=1',[$uid]);if(!$r)return;$inv=(int)$r['inviter_id'];$key='ref-commission:'.$source;if(DB::one('SELECT id FROM pe_ledger WHERE business_key=?',[$key]))return;$p=DB::profile($inv,true);$budget=DB::one("SELECT available FROM pe_budgets WHERE bucket='activity' FOR UPDATE");$cost=intdiv($points*self::POINTS_PERCENT*LedgerService::VALUE['points'],100);
  /* Owner, 2026-11-20: the inviter's 3% must never block the friend's own reward. Throwing here rolled back the whole
     chest claim (and the chest's ad bonus), so every invited player saw "This action could not finish" and could not
     open chests or level up while the activity budget was short. When the budget cannot back the share it is skipped —
     never paid unbacked — and the friend's reward goes through. */
  if(!$budget||(int)$budget['available']<$cost){error_log('Pald referral share skipped (activity budget cannot back '.$cost.'): '.$source.' inviter '.$inv);return;}$sum=(int)$p['referral_remainder']+$points*self::POINTS_PERCENT;$whole=intdiv($sum,100);DB::run("UPDATE pe_budgets SET available=available-?,awarded=awarded+? WHERE bucket='activity'",[$cost,$cost]);DB::run('UPDATE pe_profiles SET referral_remainder=? WHERE user_id=?',[$sum%100,$inv]);LedgerService::post($key,$inv,'referral_commission',[['system:issuance','points',-$whole],['user:'.$inv,'points',$whole]],['points'=>$whole,'invitee'=>$uid]);}
 public static function levelBonus(int $uid,int $level): void {$r=DB::one('SELECT inviter_id FROM pe_referrals WHERE invitee_id=? AND qualified=1',[$uid]);if(!$r)return;for($l=2;$l<=$level;$l++){try{LedgerService::reward((int)$r['inviter_id'],'ref-level:'.$uid.':'.$l,'referral_level',['iron'=>self::IRONS_PER_LEVEL]);}catch(\DomainException){break;}}}
 public static function state(int $uid): array {
  $p=DB::profile($uid);$earned=['points'=>0,'iron'=>0];$byFriend=[];
  foreach(DB::all("SELECT e.asset,SUM(e.delta) amount,
    CASE WHEN l.kind='referral_commission' THEN CAST(JSON_UNQUOTE(JSON_EXTRACT(l.data_json,'$.invitee')) AS UNSIGNED)
         ELSE CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(l.business_key,':',2),':',-1) AS UNSIGNED) END invitee
    FROM pe_entries e JOIN pe_ledger l ON l.id=e.transaction_id
    WHERE e.owner=? AND ((e.asset='points' AND l.kind='referral_commission') OR (e.asset='iron' AND l.kind='referral_level'))
    GROUP BY e.asset,invitee",['user:'.$uid]) as $r){$asset=$r['asset'];$earned[$asset]+=(int)$r['amount'];$byFriend[(int)$r['invitee']][$asset]=(int)$r['amount'];}
  $friends=DB::all('SELECT r.invitee_id id,u.username,p.level,r.qualified,r.created_at,
    (SELECT COUNT(*) FROM pe_game_runs g WHERE g.user_id=r.invitee_id AND g.valid=1) games,
    (SELECT COUNT(DISTINCT day) FROM pe_game_runs g WHERE g.user_id=r.invitee_id AND g.valid=1) days
    FROM pe_referrals r JOIN pe_users u ON u.id=r.invitee_id JOIN pe_profiles p ON p.user_id=r.invitee_id
    WHERE r.inviter_id=? ORDER BY r.created_at DESC,r.invitee_id DESC LIMIT 30',[$uid]);
  foreach($friends as &$friend){$friend['earned_points']=$byFriend[(int)$friend['id']]['points']??0;$friend['earned_irons']=$byFriend[(int)$friend['id']]['iron']??0;}unset($friend);
  $daily=ProgressionService::inviteLadder($uid,DB::one('SELECT invite_stars FROM pe_daily_v2 WHERE user_id=? AND day=?',[$uid,peToday()]));
  return ['link'=>'https://t.me/'.$GLOBALS['pald_config']['bot_username'].'?startapp=ref_'.$p['ref_code'],
   'qualified'=>(int)DB::one('SELECT COUNT(*) n FROM pe_referrals WHERE inviter_id=? AND qualified=1',[$uid])['n'],
   'pending'=>(int)DB::one('SELECT COUNT(*) n FROM pe_referrals WHERE inviter_id=? AND qualified=0',[$uid])['n'],
   'earned'=>$earned['points'],'earned_irons'=>$earned['iron'],'friends'=>$friends,
   'rewards'=>['points_percent'=>self::POINTS_PERCENT,'irons_per_level'=>self::IRONS_PER_LEVEL,'qualifying_games'=>self::QUALIFY_GAMES,'qualifying_days'=>self::QUALIFY_DAYS,'first_reward_level'=>2],
   'daily_invites'=>$daily+['stars_per_claim'=>1,'resets_at'=>peNow()->modify('tomorrow')->setTime(0,0)->format(DATE_ATOM)]];
 }
}

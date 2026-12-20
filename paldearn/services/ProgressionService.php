<?php
declare(strict_types=1);
namespace PaldEarn;
final class ProgressionService {
 public const LEAGUES=['D5','D4','D3','D2','D1','C5','C4','C3','C2','C1','B5','B4','B3','B2','B1','A5','A4','A3','A2','A1'];
 public const STARS=[5,6,7,8,10,12,14,16,18,20,24,28,32,36,40,45,50,55,60];
 public static function threshold(int $l): int {return 500+20*($l-1)+8*($l-1)**2;}
 public static function cumulative(int $level): int {$n=0;for($l=1;$l<$level;$l++)$n+=self::threshold($l);return $n;}
 public static function multiplier(int $level): int {return 100+intdiv($level,10)*5;}
 public static function qualifyingWins(int $uid): int {return (int)(DB::one("SELECT COUNT(DISTINCT period_id) n FROM pe_board_winners_v2 WHERE user_id=? AND eligible_count>=10 AND period_id LIKE 'weekly:%'",[$uid])['n']??0);}
 public static function roman(int $level): string {return ['I','II','III','IV','V','VI'][min(5,intdiv($level,10))];}
 public static function offer(int $uid,string $kind,string $period,int $nano,int $expires): ?string {return DB::tx(function()use($uid,$kind,$period,$nano,$expires){$p=DB::profile($uid,true);$r=DB::one('SELECT m.offer_id,o.status FROM pe_mission_offers_v2 m JOIN pe_offers o ON o.id=m.offer_id WHERE m.user_id=? AND m.kind=? AND m.period=? FOR UPDATE',[$uid,$kind,$period]);if($r&&in_array($r['status'],['reserved','consumed'],true))return $r['offer_id'];if($p['status']!=='active')return null;$id=LedgerService::reserve($uid,'mission:'.$kind,$nano,'activity',max(1,$expires+1800-time()));if($id)DB::run('INSERT INTO pe_mission_offers_v2(user_id,kind,period,offer_id) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE offer_id=VALUES(offer_id)',[$uid,$kind,$period,$id]);return $id;});}
 public static function offeredGrant(int $uid,string $kind,string $period,string $key,array $amounts,string $ledgerKind): array {$old=DB::one('SELECT data_json FROM pe_ledger WHERE business_key=?',[$key]);if($old)return json_decode($old['data_json'],true);$o=DB::one('SELECT offer_id FROM pe_mission_offers_v2 WHERE user_id=? AND kind=? AND period=?',[$uid,$kind,$period]);if(!$o)throw new \DomainException('Refresh your goals and try claiming this reward again.');return LedgerService::grant($o['offer_id'],$uid,$key,$ledgerKind,$amounts);}
 /** True while the activity fund can still back a new chest (used to pick the daily chest task's route). */
 public static function chestFunding(): bool {return true;}
 /** Daily goal "Finish the Bonus task 5×" (operator, 2026-10-31): AdsGram task slot 1 credits today (pe_daily_v2.bonus_tasks). */
 public const DAILY_BONUS_TASKS=5;
 /** True while the AdsGram tasks can pay (or a local demo stands in). When they are switched off, the task goals keep
  *  their earlier routes — daily: watch 5 ads or play 5 more games; weekly: 4 different games, 5 rounds each — so a goal
  *  never asks for something the app cannot offer. $slot null = any task slot. */
 public static function taskRoute(?int $slot=1): bool {
  if(IdentityService::demoContext())return true;
  foreach($slot===null?array_keys(PartnerTaskService::SLOTS):[$slot] as $n)if(PartnerTaskService::ready($n))return true;
  return false;
 }
 /** The four daily tasks, evaluated once for display, auto-completion and claims. When chests are unfunded the chest task uses its nonmonetary activity route: ten more valid games. */
 public static function dailyTasks(array $d,?bool $funded=null,?bool $tasks=null): array {$funded??=self::chestFunding();$tasks??=self::taskRoute(1);$runs=(int)($d['runs']??0);$chests=(int)($d['chests']??0);$ads=(int)($d['ads']??0);$active=(int)($d['active_seconds']??0);$bonus=(int)($d['bonus_tasks']??0);$need=self::DAILY_BONUS_TASKS;
  $chestAlt=!$funded&&$chests<10;$t=[
   ['key'=>'active','have'=>min(1800,$active),'need'=>1800,'done'=>$active>=1800],
   ['key'=>'games','have'=>min(10,$runs),'need'=>10,'done'=>$runs>=10],
   $chestAlt?['key'=>'chests_alt','have'=>min(10,max(0,$runs-10)),'need'=>10,'done'=>$runs>=20,'alt'=>true]:['key'=>'chests','have'=>min(10,$chests),'need'=>10,'done'=>$chests>=10],
   // Bonus tasks already finished still count on the fallback route, so switching the tasks off never undoes progress.
   $tasks?['key'=>'bonus_tasks','have'=>min($need,$bonus),'need'=>$need,'done'=>$bonus>=$need]
    :['key'=>'ads_or_games','have'=>max(min(5,$ads),min(5,max(0,$runs-10)),min(5,$bonus)),'need'=>5,'done'=>$ads>=5||$runs>=15||$bonus>=$need,'ads'=>min(5,$ads),'extra_games'=>min(5,max(0,$runs-10))],
  ];return ['tasks'=>$t,'done'=>!in_array(false,array_column($t,'done'),true),'done_count'=>count(array_filter(array_column($t,'done'))),'chest_route'=>$chestAlt?'games':'chests','task_route'=>$tasks];}
 /** Completion makes goals ready; the player claims them after a rewarded video. The event keeps the route the goals
  *  were finished on: chest route 1 (games) or 2 (chests), plus 10 when the fourth task was the Bonus task. */
 public static function autoDaily(int $uid): bool {$d=DB::one('SELECT * FROM pe_daily_v2 WHERE user_id=? AND day=?',[$uid,peToday()]);if(!$d||$d['mission_claimed'])return false;$tasks=self::dailyTasks($d);if(!$tasks['done'])return false;if(!self::event($uid,'daily-ready:'.$uid.':'.peToday(),'daily_ready',($tasks['chest_route']==='games'?1:2)+($tasks['task_route']?10:0)))return false;ProductService::notify($uid,'Daily goals ready','Watch a reward video in Goals to claim your Points, XP and league star.');return true;}
 /** Once ready, later pool funding cannot replace a task the player already finished. */
 public static function dailyState(int $uid,array $daily): array {
  $ready=DB::one('SELECT amount FROM pe_progress_events WHERE business_key=?',['daily-ready:'.$uid.':'.peToday()]);
  $funded=null;$tasks=null;
  // A day finished (or claimed) before the Bonus task goal existed keeps its earlier fourth task.
  if($ready||!empty($daily['mission_claimed'])){$code=(int)($ready['amount']??0);$route=$code%10;$funded=$route===2||($route===0&&!((int)($daily['runs']??0)>=20&&(int)($daily['chests']??0)<10));$tasks=$code>=10;}
  return self::dailyTasks($daily,$funded,$tasks);
 }
 public static function claim(int $uid,string $kind): array {return DB::tx(function()use($uid,$kind){DB::profile($uid,true);$m=self::missions($uid);$day=peToday();
  if($kind==='invite_star'){$l=$m['invites'];if(!$l['ready'])throw new \DomainException($l['complete']?'All invite stars are claimed today.':'Invite '.($l['target']-$l['count']).' more friends who play today.');DB::run('INSERT INTO pe_daily_v2(user_id,day,invite_stars) VALUES(?,?,1) ON DUPLICATE KEY UPDATE invite_stars=invite_stars+1',[$uid,$day]);self::event($uid,'invite-star:'.$uid.':'.$day.':'.$l['claimed'],'star',1);self::advance($uid);return ['star'=>1,'next'=>self::INVITE_LADDER[$l['claimed']+1]??null];}
  if($kind==='checkin'){if($m['checked_in'])throw new \DomainException('You have checked in today.');$n=$m['checkin_day'];$asset=$n===7?'gold':'points';$amount=$n===7?10000:$m['rewards'][$n-1];
   $r=self::offeredGrant($uid,'checkin',$day,'checkin:'.$uid.':'.$day,[$asset=>$amount],'checkin');
   DB::run('INSERT INTO pe_daily_v2(user_id,day,checkin_day) VALUES(?,?,?) ON DUPLICATE KEY UPDATE checkin_day=VALUES(checkin_day)',[$uid,$day,$n]);self::syncWeeklyRaffle($uid);return $r;}
  if($kind==='daily'){$d=$m['daily'];if((int)$d['mission_claimed'])throw new \DomainException('Today’s goals are already complete.');if(!$m['daily_tasks']['done'])throw new \DomainException('Complete every daily task first.');
   $r=self::offeredGrant($uid,'daily2',$day,'daily:'.$uid.':'.$day,['points'=>self::DAILY_POINTS],'daily_mission');
   DB::run('INSERT INTO pe_daily_v2(user_id,day,mission_claimed) VALUES(?,?,1) ON DUPLICATE KEY UPDATE mission_claimed=1',[$uid,$day]);self::event($uid,'daily-xp:'.$uid.':'.$day,'xp',100);self::event($uid,'daily-star:'.$uid.':'.$day,'star',1);
   // Spin Wheel (2026-10-29): every claimed daily goal also gives wheel tickets (+1 by default).
   $r['tickets']=WheelService::goalTickets($uid,'daily',$day);}
  elseif($kind==='weekly'){$w=$m['weekly'];if($m['weekly_claimed'])throw new \DomainException('This week’s goals are already complete.');if(!self::weeklyDone($m))throw new \DomainException('Complete the weekly tasks first.');
   $r=self::offeredGrant($uid,'weekly2',peWeekMonday(),'weekly-mission:'.$uid.':'.peWeekMonday(),['points'=>self::WEEKLY_POINTS,'iron'=>self::WEEKLY_IRONS],'weekly_mission');
   self::event($uid,'weekly-done:'.$uid.':'.peWeekMonday(),'weekly',1);self::event($uid,'weekly-star:'.$uid.':'.peWeekMonday(),'star',2);
   $r['tickets']=WheelService::goalTickets($uid,'weekly',peWeekMonday());}
  else throw new \DomainException('Unknown mission.');self::advance($uid);self::syncWeeklyRaffle($uid);return $r;});}

 public static function event(int $uid,string $key,string $kind,int $amount): bool {if(DB::one('SELECT id FROM pe_progress_events WHERE business_key=?',[$key]))return false;DB::run('INSERT INTO pe_progress_events(user_id,business_key,kind,amount,period,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$uid,$key,$kind,$amount,peToday()]);if($kind==='xp')DB::run('UPDATE pe_profiles SET xp=xp+? WHERE user_id=?',[$amount,$uid]);if($kind==='star')DB::run('UPDATE pe_profiles SET stars=stars+?,lifetime_stars=lifetime_stars+? WHERE user_id=?',[$amount,$amount,$uid]);return true;}
 public static function runCompleted(int $uid,string $day,string $game): void {DB::run('INSERT INTO pe_daily_v2(user_id,day,runs) VALUES(?,?,1) ON DUPLICATE KEY UPDATE runs=runs+1',[$uid,$day]);$d=DB::one('SELECT * FROM pe_daily_v2 WHERE user_id=? AND day=?',[$uid,$day]);if((int)$d['xp_runs']<40){self::event($uid,'run-xp:'.$uid.':'.$day.':'.$d['runs'],'xp',25);DB::run('UPDATE pe_daily_v2 SET xp_runs=xp_runs+1 WHERE user_id=? AND day=?',[$uid,$day]);}
  if((int)$d['runs']>=20&&(int)DB::one('SELECT COUNT(DISTINCT game) n FROM pe_game_runs WHERE user_id=? AND day=? AND valid=1',[$uid,$day])['n']>=2)self::event($uid,'activity-star:'.$uid.':'.$day,'star',1);
  ReferralService::qualify($uid);self::advance($uid);self::autoDaily($uid);self::syncWeeklyRaffle($uid);
 }
 /** Days with claimed daily goals a level needs (the gates advance() applies; Level 10 = 7 days). */
 public static function requiredDays(int $n): int {return $n>=50?120:($n>=40?75:($n>=30?45:($n>=20?21:($n>=10?7:1))));}
 public static function advance(int $uid): void {$p=DB::profile($uid,true);$level=(int)$p['level'];$runs=(int)DB::one('SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND valid=1',[$uid])['n'];$days=(int)DB::one('SELECT COUNT(*) n FROM pe_daily_v2 WHERE user_id=? AND mission_claimed=1',[$uid])['n'];
  while($level<50){$n=$level+1;$requiredDays=self::requiredDays($n);if((int)$p['xp']<self::cumulative($n)||$runs<20*($n-1)||$days<$requiredDays)break;if($n===50){$wins=self::qualifyingWins($uid);$mastery=(int)DB::one('SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND mastery=1',[$uid])['n'];$games=count(DB::all('SELECT game FROM pe_game_runs WHERE user_id=? AND mastery=1 GROUP BY game HAVING COUNT(*)>=50',[$uid]));if($wins<5&&($mastery<500||$games<4))break;}$level++;ProductService::notify($uid,'Level '.$level.' unlocked','Your base chest bonus is now '.(self::multiplier($level)-100).'%.');}
  $stars=(int)$p['stars'];$league=(int)$p['league'];while($league<19&&$stars>=self::STARS[$league]){$stars-=self::STARS[$league];$league++;self::event($uid,'league:'.$uid.':'.$league,'promotion',$league);ProductService::notify($uid,'Welcome to '.self::LEAGUES[$league],'Your league title is yours to keep.');}DB::run('UPDATE pe_profiles SET level=?,league=?,stars=? WHERE user_id=?',[$level,$league,$stars,$uid]);if($level>(int)$p['level'])ReferralService::levelBonus($uid,$level);
 }
 const DAILY_POINTS=500,WEEKLY_POINTS=5000,WEEKLY_IRONS=8;
 /** Weekly checklist (operator, 2026-10-31): 'tasks' = AdsGram tasks of any slot (Bonus, Quick and Sponsor tasks) and
  *  30 spins. 'games' (4 different games, 5 rounds each) is the second task only while the tasks are switched off. */
 public const WEEKLY_TARGETS=['runs'=>50,'tasks'=>30,'missions'=>5,'checkins'=>5,'spins'=>30,'games'=>4,'games_rounds'=>5];
 /* Owner, 2026-11-20: more weekly counts so the weekly prize stays funded — from the week of Monday 2026-11-23 (a week
    already running keeps its counts). Each stays doable in a day's limits: 10 runs (15 energy + refills), 6 partner
    tasks (25 a day), 6 spins (about 11 tickets a day), 5 of the 8 games. */
 public const WEEKLY_TARGETS_V2=['runs'=>70,'tasks'=>40,'missions'=>6,'checkins'=>6,'spins'=>40,'games'=>5,'games_rounds'=>5];
 public static function weeklyTargets(): array {return peWeekMonday()>='2026-11-23'?self::WEEKLY_TARGETS_V2:self::WEEKLY_TARGETS;}
 /** Finished energy rounds, committed wheel spins and credited AdsGram tasks in this Manila Monday–Sunday window. */
 public static function weeklyProgress(int $uid): array {
  $week=peWeekMonday();$end=peNow()->modify('monday next week')->format('Y-m-d');
  $where="user_id=? AND day>=? AND day<? AND valid=1 AND status='finished' AND mode IN ('ranked','boosted')";
  $args=[$uid,$week,$end];
  $w=['runs'=>(int)DB::one('SELECT COUNT(*) n FROM pe_game_runs WHERE '.$where,$args)['n']];
  $w['games']=(int)DB::one('SELECT COUNT(*) n FROM (SELECT game FROM pe_game_runs WHERE '.$where.' GROUP BY game HAVING COUNT(*)>=?) x',[...$args,self::weeklyTargets()['games_rounds']])['n'];
  $utc=new \DateTimeZone('UTC');$zone=new \DateTimeZone('Asia/Manila');
  $from=(new \DateTimeImmutable($week.' 00:00:00',$zone))->setTimezone($utc)->format('Y-m-d H:i:s');
  $until=(new \DateTimeImmutable($end.' 00:00:00',$zone))->setTimezone($utc)->format('Y-m-d H:i:s');
  $w['spins']=(int)DB::one('SELECT COUNT(*) n FROM pe_wheel_spins WHERE user_id=? AND created_at>=? AND created_at<?',[$uid,$from,$until])['n'];
  $days=DB::one('SELECT COALESCE(SUM(mission_claimed>0),0) missions,COALESCE(SUM(checkin_day>0),0) checkins,COALESCE(SUM(partner_tasks),0) tasks FROM pe_daily_v2 WHERE user_id=? AND day>=? AND day<?',$args);
  $w+=['missions'=>(int)$days['missions'],'checkins'=>(int)$days['checkins'],'tasks'=>(int)$days['tasks']];
  // Local demo only (Demo tools › Finish this week's goals, 2026-11-14): the week's goals count as reached.
  if(IdentityService::demoContext())foreach(DemoService::weeklyGoals($uid,$week) as $k=>$v)$w[$k]=max((int)($w[$k]??0),(int)$v);
  return $w;
 }
 /** Shared by the goals screen, claim checks and raffle: no separately maintained checklist. */
 public static function weeklyTasks(array $missions): array {
  $w=$missions['weekly']??[];$tasks=[];$route=$missions['task_route']??self::taskRoute(null);
  foreach(['runs',$route?'tasks':'games','missions','checkins','spins'] as $key){$need=self::weeklyTargets()[$key];$have=max(0,(int)($w[$key]??0));
   // Bonus tasks already finished still count while the tasks are switched off.
   $done=$have>=$need||($key==='games'&&(int)($w['tasks']??0)>=self::weeklyTargets()['tasks']);
   $tasks[]=['key'=>$key,'have'=>min($need,$have),'need'=>$need,'done'=>$done];}
  return $tasks;
 }
 public static function missions(int $uid): array {
  $daily=DB::one('SELECT * FROM pe_daily_v2 WHERE user_id=? AND day=?',[$uid,peToday()]);
  $w=self::weeklyProgress($uid);
  $last=DB::one('SELECT day,checkin_day FROM pe_daily_v2 WHERE user_id=? AND checkin_day>0 ORDER BY day DESC LIMIT 1',[$uid]);
  $next=1;
  if($last&&$last['day']===peNow()->modify('-1 day')->format('Y-m-d'))$next=(int)$last['checkin_day']%7+1;
  if($last&&$last['day']===peToday())$next=(int)$last['checkin_day'];
  $dayEnd=peNow()->modify('tomorrow')->setTime(0,0)->getTimestamp();$weekEnd=peNow()->modify('monday next week')->setTime(0,0)->getTimestamp();
  $dailyOffer=self::offer($uid,'daily2',peToday(),self::DAILY_POINTS*LedgerService::VALUE['points'],$dayEnd);
  $weeklyOffer=self::offer($uid,'weekly2',peWeekMonday(),self::WEEKLY_POINTS*LedgerService::VALUE['points']+self::WEEKLY_IRONS*LedgerService::VALUE['iron'],$weekEnd);
  $checkinCost=$next===7?1000000:[100,150,200,250,300,400][$next-1]*LedgerService::VALUE['points'];
  $checkinOffer=self::offer($uid,'checkin',peToday(),$checkinCost,$dayEnd);
  $m=['daily'=>($daily?:[])+['active_seconds'=>0,'runs'=>0,'chests'=>0,'ads'=>0,'mission_claimed'=>0,'bonus_tasks'=>0,'partner_tasks'=>0],
   'weekly'=>$w,'task_route'=>self::taskRoute(null),'checkin_day'=>$next,'checked_in'=>(bool)($last&&$last['day']===peToday()),'rewards'=>[100,150,200,250,300,400,10],
   'funded'=>$dailyOffer!==null,'weekly_funded'=>$weeklyOffer!==null,
   'weekly_claimed'=>self::weeklyClaimed($uid),
   'daily_tasks'=>self::dailyState($uid,$daily?:[]),'chest_funded'=>self::chestFunding(),'checkin_funded'=>$checkinOffer!==null,'invites'=>self::inviteLadder($uid,$daily?:[]),
   'goal_rewards'=>['daily'=>['points'=>self::DAILY_POINTS,'xp'=>100,'stars'=>1,'tickets'=>WheelService::config()['enabled']?WheelService::config()['daily_goal_tickets']:0],'weekly'=>['points'=>self::WEEKLY_POINTS,'iron'=>self::WEEKLY_IRONS,'stars'=>2,'tickets'=>WheelService::config()['enabled']?WheelService::config()['weekly_goal_tickets']:0,'raffle'=>RaffleService::entriesOpen()?1:0],'weekly_targets'=>self::weeklyTargets()],
   'day'=>peToday(),'week'=>peWeekMonday(),'now'=>peNow()->format(DATE_ATOM),
   'daily_resets_at'=>peNow()->modify('tomorrow')->setTime(0,0)->format(DATE_ATOM),
   'resets_at'=>peNow()->modify('monday next week')->setTime(0,0)->format(DATE_ATOM)];
  // The goal guides draw example task cards with the real amounts; the flow card shows goal days toward Room Ranking.
  $m['task_cards']=array_values(array_map(fn($c)=>['slot'=>$c['slot'],'points'=>$c['points'],'daily'=>$c['daily'],'enabled'=>$c['enabled']],PartnerTaskService::configs()));
  $roomLevel=(int)(RoomService::config()['min_level']??10);
  $m['flow']=['goal_days'=>(int)(DB::one('SELECT COUNT(*) n FROM pe_daily_v2 WHERE user_id=? AND mission_claimed=1',[$uid])['n']??0),'room_level'=>$roomLevel,'level_days'=>self::requiredDays($roomLevel)];
  $m['weekly_tasks']=self::weeklyTasks($m);$m['raffle_entry']=self::syncWeeklyRaffle($uid,$m);return $m;
 }
 private static function weeklyClaimed(int $uid): bool {
  return (bool)DB::one('SELECT id FROM pe_ledger WHERE business_key=?',['weekly-mission:'.$uid.':'.peWeekMonday()])||(bool)DB::one('SELECT id FROM pe_progress_events WHERE business_key=?',['weekly-done:'.$uid.':'.peWeekMonday()]);
 }
 /** Every task write and the goals read repair the same free entry, without claiming reward currency. */
 public static function syncWeeklyRaffle(int $uid,?array $missions=null): array {
  if(!RaffleService::config()['enabled'])return ['joined'=>false];
  $missions??=['week'=>peWeekMonday(),'weekly'=>self::weeklyProgress($uid),'weekly_claimed'=>self::weeklyClaimed($uid)];
  return RaffleService::autoJoin($uid,$missions);
 }
 /** Every weekly task is complete, or this week's completion was already recorded. */
 public static function weeklyDone(array $m): bool {return !empty($m['weekly_claimed'])||!in_array(false,array_column(self::weeklyTasks($m),'done'),true);}
 /** Daily invite stars: friends who joined with your link and finished a valid game today. 5 = 1 star, then 10, 20, 50, 100, 200; resets every day. */
 const INVITE_LADDER=[5,10,20,50,100,200];
 public static function inviteLadder(int $uid,array $d=[]): array {$claimed=(int)($d['invite_stars']??0);$max=count(self::INVITE_LADDER);$count=(int)DB::one('SELECT COUNT(*) n FROM pe_referrals r WHERE r.inviter_id=? AND r.created_at>=? AND EXISTS(SELECT 1 FROM pe_game_runs g WHERE g.user_id=r.invitee_id AND g.day=? AND g.valid=1)',[$uid,ProductService::dayStart(),peToday()])['n'];$target=self::INVITE_LADDER[min($claimed,$max-1)];return ['count'=>$count,'target'=>$target,'claimed'=>$claimed,'max'=>$max,'complete'=>$claimed>=$max,'ready'=>$claimed<$max&&$count>=$target,'ladder'=>self::INVITE_LADDER];}

 public static function heartbeat(int $uid,bool $interaction,bool $includeMissions=false): array {$out=DB::tx(function()use($uid,$interaction,$includeMissions){$p=DB::profile($uid,true);$last=$p['last_heartbeat']?strtotime($p['last_heartbeat'].' UTC'):time();$active=$interaction&&$p['last_action_at']&&time()-strtotime($p['last_action_at'].' UTC')<90;$credit=$active?min(30,max(0,time()-$last)):0;DB::run('INSERT INTO pe_daily_v2(user_id,day,active_seconds) VALUES(?,?,?) ON DUPLICATE KEY UPDATE active_seconds=active_seconds+VALUES(active_seconds)',[$uid,peToday(),$credit]);DB::run('UPDATE pe_profiles SET last_heartbeat=UTC_TIMESTAMP(),last_action_at=IF(?,UTC_TIMESTAMP(),last_action_at) WHERE user_id=?',[$interaction?1:0,$uid]);DB::run('UPDATE pe_users SET last_seen=UTC_TIMESTAMP() WHERE id=?',[$uid]);$completed=self::autoDaily($uid);return ['credited_seconds'=>$credit,'mission_completed'=>$completed]+($includeMissions?['missions'=>self::missions($uid)]:[]);});
  // After the heartbeat commits: today's raffle ticket for a finished daily goal (operator 2026-11-06).
  try{RaffleService::dailyGoalTicket($uid);}catch(\Throwable $e){error_log('Raffle daily ticket: '.$e->getMessage());}
  return $out;}
 public static function summary(int $uid): array {$p=DB::profile($uid);$runs=DB::one('SELECT COUNT(*) n,COALESCE(SUM(mastery),0) mastery FROM pe_game_runs WHERE user_id=? AND valid=1',[$uid]);$days=(int)DB::one('SELECT COUNT(*) n FROM pe_daily_v2 WHERE user_id=? AND mission_claimed=1',[$uid])['n'];return ['lifetime_rounds'=>(int)$runs['n'],'mastery'=>(int)$runs['mastery'],'mastery_by_game'=>DB::all('SELECT game,COUNT(*) rounds FROM pe_game_runs WHERE user_id=? AND valid=1 AND mastery=1 GROUP BY game',[$uid]),'mission_days'=>$days,'first_weeks'=>self::qualifyingWins($uid),'level'=>$p['level'],'level_gates'=>[2=>1,10=>7,20=>21,30=>45,40=>75,50=>120],'league_titles'=>self::LEAGUES,'league_costs'=>self::STARS,'xp_per_round'=>25,'xp_per_daily'=>100,'xp_referral'=>200,'referral_xp_week_cap'=>2000];}

}

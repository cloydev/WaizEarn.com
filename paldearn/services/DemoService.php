<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Local Demo Center test tools. Hard-gated: only a demo session on a local request against a local database
 * (IdentityService::demoContext) can call these, so they can never touch a live player or live money.
 * Every change goes through the same services the app uses (deposit split, ledger entries, progression).
 */
final class DemoService {
 public static function tool(int $uid,string $op,array $in): array {
  if(!IdentityService::demoContext())throw new \DomainException('Demo tools are only available in the local Demo Center.');
  switch($op){
   case 'fund':
    // One cleared local deposit, split by the published funding rule (40/30/20/5/5) — prizes, chests and goals become funded.
    $usd=max(1,min(500,(int)($in['usd']??50)));LedgerService::deposit($usd*1000000000,'demo-'.substr(DB::id(),0,16),'demo:'.$uid,'Local demo funding (Demo Center)','operator');
    $team=DB::one('SELECT team_id FROM pe_team_members_v2 WHERE user_id=? AND end_week IS NULL ORDER BY start_week DESC LIMIT 1',[$uid]);
    if($team){$bucket='team:'.$team['team_id'].':'.peWeekMonday();BudgetService::add($bucket,$usd*50000000);}
    \PaldEarn\DB::run("DELETE FROM pe_cache_v2 WHERE k LIKE 'prize:%'");
    return ['done'=>true,'message'=>"Added a local US\${$usd} test deposit to the reward pools."];
   case 'wheel':
    // Spin Wheel rehearsal (local only): 10 tickets, a funded wheel (items drawable) and a live jackpot.
    WheelService::adminTickets($uid,10,'demo:'.$uid,'Local demo wheel tickets');
    if((int)(DB::one("SELECT available FROM pe_budgets WHERE bucket='wheel'")['available']??0)<5000000000)WheelService::fund(5000000000,'demo:'.$uid,'Local demo wheel fund');
    BudgetService::add('wheel-jackpot',120000000);
    return ['done'=>true,'message'=>'+10 wheel tickets, a funded wheel and a 12 Blue jackpot (local only).'];
   case 'energy':
    DB::run('UPDATE pe_energy_v2 SET energy=15,owed=0,cursor_at=UTC_TIMESTAMP() WHERE user_id=?',[$uid]);
    return ['done'=>true,'message'=>'Energy refilled to 15.'];
   case 'balances':
    return DB::tx(function()use($uid){DB::profile($uid,true);$grant=['points'=>50000,'gold'=>25000000,'blue'=>600000000,'iron'=>5000];$entries=[];
     foreach($grant as $asset=>$amount){$entries[]=['system:issuance',$asset,-$amount];$entries[]=['user:'.$uid,$asset,$amount];}
     LedgerService::post('demo-grant:'.DB::id(),$uid,'admin_adjustment',$entries,['reason'=>'Local demo test balances','amounts'=>$grant]);
     return ['done'=>true,'message'=>'Added 50,000 Points, 25,000 Gold, 600 Blue and 5,000 Irons (local only).'];});
   case 'level':
    // Set any supported level, including unlock boundaries. Keep XP consistent with it.
    $level=filter_var($in['level']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>50]]);
    if($level===false)throw new \DomainException('Choose a whole level from 1 to 50.');
    DB::run('UPDATE pe_profiles SET level=?,xp=? WHERE user_id=?',[$level,ProgressionService::cumulative($level),$uid]);
    return ['done'=>true,'message'=>"Level set to {$level} for this local demo player."];
   case 'league':
    $index=max(0,min(19,(int)($in['index']??0)));DB::run('UPDATE pe_profiles SET league=?,stars=0 WHERE user_id=?',[$index,$uid]);
    return ['done'=>true,'message'=>'League set to '.ProgressionService::LEAGUES[$index].'.'];
   case 'day':
    DB::run('DELETE FROM pe_daily_v2 WHERE user_id=? AND day=?',[$uid,peToday()]);
    return ['done'=>true,'message'=>'Today’s goals and check-in were reset for this demo player.'];
   case 'maintenance':
    MaintenanceService::run();
    return ['done'=>true,'message'=>'Maintenance ran: stale rounds closed and finished periods settled.'];
   /* ── One-click demo for recordings (owner, 2026-11-14) ── every step goes through the app's own goals, ledger and
      ranking view; the player still claims each reward in the app, so the real popups appear in the video. */
   case 'goals_daily':
    // Today's four tasks reach their targets (30 min active, 20 games, 10 chests, 5 ads, the Bonus tasks); then claim.
    return DB::tx(function()use($uid){DB::profile($uid,true);$n=ProgressionService::DAILY_BONUS_TASKS;
     DB::run('INSERT INTO pe_daily_v2(user_id,day,active_seconds,runs,chests,ads,bonus_tasks) VALUES(?,?,1800,20,10,5,?)
              ON DUPLICATE KEY UPDATE active_seconds=GREATEST(active_seconds,1800),runs=GREATEST(runs,20),chests=GREATEST(chests,10),ads=GREATEST(ads,5),bonus_tasks=GREATEST(bonus_tasks,?)',[$uid,peToday(),$n,$n]);
     ProgressionService::autoDaily($uid);
     return ['done'=>true,'message'=>'Today’s goals are done — open Goals and claim the reward.'];});
   case 'goals_weekly':
    // This week's five goals count as reached (ProgressionService::weeklyProgress reads it in demo only); then claim.
    self::stateTable();self::setState('weekly:'.$uid.':'.peWeekMonday(),ProgressionService::weeklyTargets());
    return ['done'=>true,'message'=>'This week’s goals are done — open Goals and claim the weekly reward.'];
   case 'goals_reset':
    // Another take: today's tasks back to zero and today's / this week's claims open again. Rewards already paid stay
    // paid (their ledger rows are kept under a renamed key); a new claim pays again from the local test funds.
    self::stateTable();
    return DB::tx(function()use($uid){DB::profile($uid,true);$day=peToday();$week=peWeekMonday();
     DB::run('DELETE FROM pe_daily_v2 WHERE user_id=? AND day=?',[$uid,$day]);
     foreach(['daily:'.$uid.':'.$day,'weekly-mission:'.$uid.':'.$week] as $key)DB::run("UPDATE pe_ledger SET business_key=CONCAT(business_key,':take-',id) WHERE business_key=?",[$key]);
     DB::run('DELETE FROM pe_progress_events WHERE business_key IN (?,?,?,?,?)',['daily-ready:'.$uid.':'.$day,'daily-xp:'.$uid.':'.$day,'daily-star:'.$uid.':'.$day,'weekly-done:'.$uid.':'.$week,'weekly-star:'.$uid.':'.$week]);
     DB::run("DELETE FROM pe_mission_offers_v2 WHERE user_id=? AND ((kind='daily2' AND period=?) OR (kind='weekly2' AND period=?))",[$uid,$day,$week]);
     self::setState('weekly:'.$uid.':'.$week,null);
     return ['done'=>true,'message'=>'Today’s and this week’s goals are reset — ready for another take.'];});
   case 'rank_fill':
    // Demo players on every weekly board, with you at #2; the prize pool gets a local test deposit when it is empty.
    self::stateTable();self::setState('ranking',['on'=>1,'place'=>max(1,min(10,(int)($in['place']??2)))]);
    if(BudgetService::available('weekly',peWeekMonday())<=0)self::tool($uid,'fund',['usd'=>50]);
    DB::run("DELETE FROM pe_cache_v2 WHERE k LIKE 'prize:%'");
    return ['done'=>true,'message'=>'Demo players added to this week’s rankings — you are #'.max(1,min(10,(int)($in['place']??2))).'.'];
   case 'rank_clear':
    self::stateTable();self::setState('ranking',null);DB::run("DELETE FROM pe_cache_v2 WHERE k LIKE 'prize:%'");
    return ['done'=>true,'message'=>'Demo players removed from the rankings.'];
   case 'rank_end':
    return self::rankEnd($uid,(string)($in['board']??'global'));
   case 'raffle':
    return self::raffleStep($uid,(string)($in['step']??''),'demo:'.$uid);
  }
  throw new \DomainException('Unknown demo tool.');
 }
 /**
  * Rehearse the weekly Pald Raffle locally: open it, finish the weekly goals and join, start the live draw in 30 seconds
  * (prizes funded, local players entered so the reel has names), reset this week's draw, or close it again.
  * Shared by the in-app Demo tools and the dashboard Demo Center.
  */
 private static function raffleStep(int $uid,string $step,string $actor): array {
    $cfg=RaffleService::config();
    if($step==='enable'){ProductService::set('raffle',['enabled'=>true]+$cfg,$actor,'Local Demo Center');RaffleService::reload();RaffleService::current();return ['done'=>true,'message'=>'Pald Raffle is open: players see the raffle button and page.'];}
    if($step==='close'){ProductService::set('raffle',['enabled'=>false]+$cfg,$actor,'Local Demo Center');RaffleService::reload();return ['done'=>true,'message'=>'Pald Raffle closed: the button, page and bot command are hidden.'];}
    if(!$cfg['enabled'])throw new \DomainException('Open the raffle first.');
    if($step==='ready'){ProgressionService::event($uid,'weekly-done:'.$uid.':'.peWeekMonday(),'weekly',1);$j=RaffleService::join($uid);return ['done'=>true,'message'=>'Weekly goals marked done · entry #'.$j['entry_no'].'.'];}
    if($step==='live'){
     $r=RaffleService::current();if(!$r)throw new \DomainException('No raffle this week.');
     if($r['status']!=='open'){DB::run('DELETE FROM pe_raffle_winners WHERE raffle_id=?',[$r['id']]);foreach(DB::all("SELECT id FROM pe_offers WHERE source LIKE ? AND status='reserved'",['raffle:'.$r['week'].':%']) as $o)LedgerService::release($o['id']);}
     $lobby=time()+30;$draw=$lobby+(int)$r['winners']*(int)$r['gap_seconds'];
     DB::run("UPDATE pe_raffles SET status='open',note=NULL,drawn=0,done_at=NULL,locked_at=NULL,events='open,reminder,',lobby_at=?,draw_at=? WHERE id=?",[gmdate('Y-m-d H:i:s',$lobby),gmdate('Y-m-d H:i:s',$draw),$r['id']]);
     RaffleService::recommit((int)$r['id'],$lobby); // a fresh fingerprint and beacon round for the rehearsal
     $n=(int)$r['entries'];foreach(DB::all('SELECT id FROM pe_users WHERE id<>? ORDER BY id LIMIT 14',[$uid]) as $u){if(DB::one('SELECT user_id FROM pe_raffle_entries WHERE raffle_id=? AND user_id=?',[$r['id'],$u['id']]))continue;$n++;DB::run('INSERT INTO pe_raffle_entries(raffle_id,user_id,entry_no,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$r['id'],$u['id'],$n]);}
     DB::run('UPDATE pe_raffles SET entries=? WHERE id=?',[$n,$r['id']]);
     $need=(int)$r['winners']*RaffleService::prizeNano($r);DB::run("INSERT INTO pe_budgets(bucket) VALUES('raffle') ON DUPLICATE KEY UPDATE bucket=bucket");$have=(int)DB::one("SELECT available FROM pe_budgets WHERE bucket='raffle'")['available'];if($have<$need)BudgetService::add('raffle',$need-$have);
     return ['done'=>true,'message'=>'The live draw opens in 30 seconds with '.$n.' entries (local).'];}
    if($step==='reset'){$r=DB::one('SELECT * FROM pe_raffles WHERE week=?',[peWeekMonday()]);if($r){foreach(DB::all("SELECT id FROM pe_offers WHERE source LIKE ? AND status='reserved'",['raffle:'.$r['week'].':%']) as $o)LedgerService::release($o['id']);DB::run('DELETE FROM pe_raffle_winners WHERE raffle_id=?',[$r['id']]);DB::run('DELETE FROM pe_raffle_entries WHERE raffle_id=?',[$r['id']]);DB::run('DELETE FROM pe_raffles WHERE id=?',[$r['id']]);}RaffleService::current();return ['done'=>true,'message'=>'This week’s raffle was reset.'];}
    throw new \DomainException('Choose a raffle step.');
 }
 /** Dashboard Demo Center: the same raffle steps for any local player (default: the demo player). Local address + local database only. */
 public static function dashboardRaffle(string $step,string $as,string $actor): array {
  if(!IdentityService::demoAllowed())throw new \RuntimeException('Not found.',404);
  IdentityService::asLocalDemo();$uid=self::localPlayer($as);$out=$step==='status'?['done'=>true]:self::raffleStep($uid,$step,$actor);
  RaffleService::reload();$u=DB::one('SELECT id,username FROM pe_users WHERE id=?',[$uid]);$cfg=RaffleService::config();
  return $out+['player'=>['id'=>$uid,'name'=>(string)($u['username']??'')],'config'=>['enabled'=>$cfg['enabled'],'weekday'=>$cfg['weekday'],'time'=>$cfg['time'],'winners'=>$cfg['winners'],'prize_blue'=>$cfg['prize_blue']],'raffle'=>RaffleService::state($uid)];
 }
 /** The Demo Center uses the same level setter and local guards as the app. */
 public static function dashboardLevel(string $as,array $in): array {
  if(!IdentityService::demoAllowed())throw new \DomainException('Demo levels are available on localhost with a local database only.');
  IdentityService::asLocalDemo();$uid=self::localPlayer($as);
  $out=array_key_exists('level',$in)?self::tool($uid,'level',$in):['done'=>true];
  $p=DB::one('SELECT u.id,u.username AS name,p.level,p.xp FROM pe_users u JOIN pe_profiles p ON p.user_id=u.id WHERE u.id=?',[$uid]);
  return $out+['player'=>$p,'min_level'=>RoomService::config()['min_level']];
 }
 private static function localPlayer(string $as): int {
  $as=trim($as);
  if($as===''||strtolower($as)==='off'){$row=DB::one('SELECT id FROM pe_users WHERE tg_id=?',[777000111]);if(!$row){IdentityService::demo('');$row=DB::one('SELECT id FROM pe_users WHERE tg_id=?',[777000111]);}return (int)$row['id'];}
  $row=preg_match('/^#(\d{1,10})$/D',$as,$m)?DB::one('SELECT id FROM pe_users WHERE id=?',[(int)$m[1]]):(preg_match('/^\d{1,19}$/D',$as)?DB::one('SELECT id FROM pe_users WHERE tg_id=?',[$as]):DB::one('SELECT id FROM pe_users WHERE username=? ORDER BY id LIMIT 1',[ltrim($as,'@')]));
  if(!$row)throw new \DomainException('No local Pald Earn player matches “'.mb_substr($as,0,40).'”.');return (int)$row['id'];
 }

 /* ── demo state (local only) ─────────────────────────────────────────────────────────────────────────────────────── */
 private static function stateTable(): void {
  static $ok=false;if($ok)return;
  DB::run('CREATE TABLE IF NOT EXISTS pe_demo_state (k VARCHAR(80) NOT NULL PRIMARY KEY, v TEXT NOT NULL, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
  $ok=true;
 }
 private static function state(string $k): ?array {
  try{$r=DB::one('SELECT v FROM pe_demo_state WHERE k=?',[$k]);}catch(\Throwable $e){return null;}   // no table yet = nothing set
  $v=$r?json_decode((string)$r['v'],true):null;return is_array($v)?$v:null;
 }
 private static function setState(string $k,?array $v): void {
  if($v===null){DB::run('DELETE FROM pe_demo_state WHERE k=?',[$k]);return;}
  DB::run('INSERT INTO pe_demo_state(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)',[$k,DB::json($v)]);
 }

 /** ProgressionService::weeklyProgress, demo only: the week's goals the demo marked as reached. */
 public static function weeklyGoals(int $uid,string $week): array {
  return IdentityService::demoContext()?(self::state('weekly:'.$uid.':'.$week)??[]):[];
 }

 /**
  * RankingService::view, demo only: twelve demo players fill this week's board and the demo player sits at the chosen
  * place. Deterministic per board and week (the same names and scores on every refresh); never stored, never settled.
  */
 public static function rankingRows(int $uid,string $board,string $period,array $rows): array {
  if(!IdentityService::demoContext())return $rows;
  $cfg=self::state('ranking');if(!$cfg||empty($cfg['on']))return $rows;
  $names=['Mika_Reyes','JunPlays','Aiko','Rafa_TV','Bea.Santos','Kenji_09','Lia','Marco_GG','Nina','Paolo_Q','Sam_Rivera','Tala'];
  $seed=crc32($board.'|'.$period);$top=$board==='global'?48000:9200;$out=[];
  foreach($names as $i=>$name){
   $score=(int)round($top*(1-$i*0.072))-(($seed>>($i%16))&63);
   $out[]=['user_id'=>-1-$i,'username'=>$name,'photo_url'=>null,'level'=>max(10,40-$i*2),'score'=>$score,'play_score'=>$score,'ad_score'=>0,'ads'=>0,'quality'=>0,'quality2'=>0,
           'rounds'=>40-$i,'reached'=>gmdate('Y-m-d H:i:s',strtotime($period.' 09:00:00')+$i*3600),'demo'=>true];
  }
  // The demo player: their real row when they have one, else a row at the chosen place.
  $self=null;foreach($rows as $r)if((int)$r['user_id']===$uid)$self=$r;
  if($uid>0){
   $p=DB::one('SELECT u.username,p.telegram_photo_url,p.level FROM pe_users u JOIN pe_profiles p ON p.user_id=u.id WHERE u.id=?',[$uid]);
   $place=max(1,min(count($out),(int)($cfg['place']??2)));
   $above=$out[$place-2]['score']??($out[0]['score']+400);$below=$out[$place-1]['score']??0;
   $want=$place===1?$out[0]['score']+400:intdiv($above+$below,2);
   $self=($self??['user_id'=>$uid,'username'=>(string)($p['username']??'You'),'photo_url'=>$p['telegram_photo_url']??null,'level'=>(int)($p['level']??1),'play_score'=>0,'ad_score'=>0,'ads'=>0,'quality'=>0,'quality2'=>0,'rounds'=>36,'reached'=>gmdate('Y-m-d H:i:s')])
    +['score'=>$want];
   $self['score']=$want;$self['play_score']=max((int)($self['play_score']??0),$want-(int)($self['ad_score']??0));
   $out[]=$self;
  }
  usort($out,static fn($a,$b)=>[$b['score'],$a['reached']]<=>[$a['score'],$b['reached']]);
  return $out;
 }

 /**
  * End this week's ranking for the recording: the demo player's place and prize on the board as the app shows it now,
  * paid to their balance (a demo-only ledger key) with the usual "ranking reward" notice. Returns the popup's facts.
  */
 private static function rankEnd(int $uid,string $board): array {
  if($board!=='global'&&!isset($GLOBALS['pald_config']['games'][$board]))$board='global';
  $view=RankingService::view($uid,$board);
  $me=null;foreach($view['rows'] as $r)if(!empty($r['self']))$me=$r;
  if(!$me)throw new \DomainException('You are not on this board yet — tap “Show demo players” first.');
  $gold=max(1000,(int)$me['gold_milli']);   // at least 1 Gold, so the popup always shows a reward
  $name=$board==='global'?'Global':(string)($GLOBALS['pald_config']['games'][$board]['name']??$board);
  return DB::tx(function()use($uid,$board,$name,$me,$gold,$view){
   DB::profile($uid,true);
   LedgerService::post('demo-rank:'.DB::id(),$uid,'ranking_award',[['system:issuance','gold',-$gold],['user:'.$uid,'gold',$gold]],
    ['period_id'=>'weekly:'.$view['period'],'board'=>$board,'rank'=>(int)$me['rank'],'demo'=>true,'amounts'=>['gold'=>$gold]]);
   ProductService::notify($uid,'Your ranking reward arrived','You placed #'.(int)$me['rank'].' in '.$name.'. Your reward is in your balance.');
   return ['done'=>true,'message'=>'Ranking ended — you placed #'.(int)$me['rank'].' in '.$name.'.',
           'popup'=>['kind'=>'rank','rank'=>(int)$me['rank'],'board'=>$board,'board_name'=>$name,'gold_milli'=>$gold,'players'=>count($view['rows'])]];
  });
 }
}

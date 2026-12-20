<?php
declare(strict_types=1);
namespace PaldEarn;

/** A completed watch authorizes exactly one action, reward and accounting period. */
final class RewardClaimService {
 public static function guarded(string $action,array $in): bool {
  // The 5,000-Point welcome gift is claimed directly, no video (owner, 2026-11-14) — it stays one per account (BonusService).
  return in_array($action,['chest.claim','energy.claim','game.reward'],true)
   || ($action==='mission.claim'&&($in['kind']??'')!=='checkin')
   || ($action==='game.finish'&&empty($in['abandon']));
 }

 private static function target(int $uid,string $action,array $in): array {
  $p=DB::profile($uid,true);
  if($p['status']!=='active')throw new \DomainException('New rewards are paused for this account.');
  if($action==='chest.claim'){
   $c=DB::one('SELECT c.*,r.game FROM pe_chests c JOIN pe_game_runs r ON r.id=c.run_id WHERE c.id=? AND c.user_id=? FOR UPDATE',[(string)($in['id']??''),$uid]);
   if(!$c)throw new \DomainException('Chest not found.');
   if($c['claimed_at'])return ['required'=>false];
   if(ProductService::gameResting((string)$c['game']))throw new \DomainException('This game is paused right now, so its chests cannot be opened.');
   if(ArcadeRunService::chestQuota($uid)['left']===0)throw new \DomainException('You have claimed all 30 chests today.');
   if(strtotime($c['expires_at'].' UTC')<=time())throw new \DomainException('This chest is no longer available.');
   if(!empty($c['unlock_at'])&&strtotime($c['unlock_at'].' UTC')>time())throw new \DomainException('Wait until this chest unlocks before watching its reward video.');
   return ['required'=>true,'target'=>$c['id'],'game'=>$c['game']];
  }
  if($action==='mission.claim'){
   $kind=(string)($in['kind']??'');$m=ProgressionService::missions($uid);
   if($kind==='daily'){
    if(!empty($m['daily']['mission_claimed']))return ['required'=>false];
    if(!$m['daily_tasks']['done'])throw new \DomainException('Complete every daily task first.');
    $period=peToday();
   }elseif($kind==='weekly'){
    if($m['weekly_claimed'])return ['required'=>false];
    if(!ProgressionService::weeklyDone($m))throw new \DomainException('Complete the weekly tasks first.');
    $period=peWeekMonday();
   }elseif($kind==='invite_star'){
    if(!$m['invites']['ready'])throw new \DomainException('Complete the next invite goal first.');
    $period=peToday().':'.$m['invites']['claimed'];
   }else throw new \DomainException('Unknown mission.');
   return ['required'=>true,'target'=>$kind.':'.$period];
  }
  if($action==='energy.claim'){
   $s=EnergyService::state($uid);
   // This refill was already earned by a confirmed energy video. Do not charge a second watch.
   if(!$s['owed'])throw new \DomainException('No saved refill is waiting.');
   return ['required'=>false];
  }
  if($action==='welcome.claim'){
   if(DB::one('SELECT id FROM pe_ledger WHERE business_key=?',['welcome:'.$uid]))return ['required'=>false];
   if(!BonusService::eligible($uid,$p))throw new \DomainException('This welcome reward was already paid or is unavailable.');
   return ['required'=>false,'target'=>'welcome:'.$uid];   // no video since 2026-11-14
  }
  if($action==='game.reward'){
   $r=DB::one('SELECT * FROM pe_game_runs WHERE id=? AND user_id=? FOR UPDATE',[(string)($in['id']??''),$uid]);
   $result=$r?json_decode($r['result_json']??'null',true):null;
   if(!$r||!$result||$r['status']!=='finished'||(!$result['valid']&&empty($result['score_reward']))||$r['mode']==='practice')throw new \DomainException('Finish a qualifying ranked round first.');
   if(!empty($result['reward_claimed'])||!empty($result['iron']))return ['required'=>false];
   if(empty($result['reward_ready'])||!$r['offer_id'])throw new \DomainException('This round has no reward claim remaining.');
   if(ProductService::gameResting((string)$r['game']))throw new \DomainException('This game is paused right now, so its round reward cannot be claimed.');
   return ['required'=>true,'target'=>$r['id'],'game'=>$r['game']];
  }
  if($action==='game.finish'){
   $r=DB::one('SELECT *,TIMESTAMPDIFF(MICROSECOND,started_at,UTC_TIMESTAMP(3)) DIV 1000 wall_ms FROM pe_game_runs WHERE id=? AND user_id=? FOR UPDATE',[(string)($in['id']??''),$uid]);
   if(!$r)throw new \DomainException('Round not found.');
   if((int)$r['version']===2)return ['required'=>false];
   if($r['result_json']||$r['mode']==='practice')return ['required'=>false];
   if($r['status']!=='playing')throw new \DomainException('This round has ended.');
   $s=json_decode($r['state_json'],true);$engine=\PaldEarn\Games\Game::for($r['game'],(int)$r['version']);
   if(($s['pause_reason']??'')==='chest')throw new \DomainException('Keep or give up the chest before finishing.');
   $elapsed=(int)$r['version']===2?ArcadeRunService::elapsed($r,$s):(int)$r['wall_ms'];
   $end=(int)($s['deadline_ms']??($s['rules']['duration_s']??60)*1000);
   if(!$engine->exhausted($s)&&$elapsed<$end)throw new \DomainException('Finish this round first.');
   // Match the finishing engine's last tick before deciding whether the round earns anything.
   if((int)$r['version']===2&&!$engine->exhausted($s)){
    $out=$engine->action($s,['tick'=>true],$elapsed,['actions'=>(int)$r['actions'],'last_action_ms'=>(int)$r['last_action_ms'],'mode'=>$r['mode']]);$s=$out['state'];
   }
   $score=$engine->score($s,(int)$r['actions']);
   if(!$score['valid']||(int)$r['wall_ms']>600000)return ['required'=>false];
   return ['required'=>true,'target'=>$r['id'],'game'=>$r['game']];
  }
  throw new \DomainException('Choose a reward claim.');
 }

 public static function prepare(int $uid,string $action,array $in): array {
  if(!self::guarded($action,$in))return ['required'=>false];
  return DB::tx(function()use($uid,$action,$in){
   $t=self::target($uid,$action,$in);if(!$t['required'])return $t;
   $old=DB::one("SELECT a.* FROM pe_reward_claims c JOIN pe_ad_attempts_v2 a ON a.id=c.attempt_id WHERE c.user_id=? AND c.action=? AND c.target=? AND c.consumed_at IS NULL AND (a.status='credited' OR (a.status='pending' AND a.created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 20 MINUTE))) ORDER BY c.created_at DESC LIMIT 1",[$uid,$action,$t['target']]);
   if($old)return self::offer($old);
   AdService::beforeAttempt($uid);
   if(!AdService::ready()&&!IdentityService::demoContext())throw new \DomainException('Reward videos are unavailable. Your reward stays ready to claim.');
   // Required claims have their own eligibility limits. Optional lounge/tool caps cannot lock earned claims.
   $offer=LedgerService::reserve($uid,'reward-claim',0);if(!$offer)throw new \DomainException('This reward video is unavailable.');
   $id=DB::id();$team=TeamService::current($uid);
   DB::run('INSERT INTO pe_ad_attempts_v2(id,user_id,placement,team_id,week,offer_id,ranking_game,created_at) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$id,$uid,'claim',$team['id']??null,peWeekMonday(),$offer,$t['game']??null]);
   if($team)DB::run('INSERT INTO pe_ad_rosters_v2(attempt_id,roster_json) VALUES(?,?)',[$id,DB::json(TeamService::roster((int)$team['id'],peWeekMonday()))]);
   DB::run('INSERT INTO pe_reward_claims(attempt_id,user_id,action,target,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$id,$uid,$action,$t['target']]);
   self::pauseGame($uid,$id,$action,$in);
   // The round reward plays Adsgram (operator, 2026-10-23); Monetag covers an Adsgram no-fill (AdService::rebind).
   return ['required'=>true,'status'=>'pending']+AdService::bindAttempt($uid,$id);
  });
 }

 private static function offer(array $a): array {
  return ['required'=>true,'ymid'=>$a['id'],'status'=>$a['status'],'provider'=>$a['provider'],'block_id'=>$a['block_id'],'completed'=>!empty($a['client_completed_at'])]+AdService::publicConfig();
 }

 public static function execute(int $uid,string $action,array $in,callable $claim): array {
  return DB::tx(function()use($uid,$action,$in,$claim){
   DB::profile($uid,true);
   $id=(string)($in['ad_id']??'');$a=null;
   if($id!==''){
    $a=DB::one('SELECT c.*,a.status FROM pe_reward_claims c JOIN pe_ad_attempts_v2 a ON a.id=c.attempt_id WHERE c.attempt_id=? AND c.user_id=? AND c.action=? FOR UPDATE',[$id,$uid,$action]);
    if(!$a)throw new \DomainException('This video belongs to another reward.');
    if(!self::sameRequest($action,$in,$a['target']))throw new \DomainException('This video belongs to another reward.');
    if($a['consumed_at']){
     if($action==='welcome.claim')return (BonusService::receipt($uid)??[])+json_decode($a['result_json'],true);
     return json_decode($a['result_json'],true);
    }
   }
   $t=self::target($uid,$action,$in);
   if($t['required']){
    if(!$a||$a['status']!=='credited'||$a['target']!==$t['target'])throw new \DomainException('Watch the reward video to the end before claiming.');
   }
   $result=$claim();
   if($a)self::resumeGame($uid,$id);
   if($a)DB::run('UPDATE pe_reward_claims SET consumed_at=UTC_TIMESTAMP(),result_json=? WHERE attempt_id=?',[DB::json($result),$id]);
   return $result;
  });
 }

 private static function sameRequest(string $action,array $in,string $target): bool {
  if(in_array($action,['chest.claim','game.finish','game.reward'],true))return hash_equals($target,(string)($in['id']??''));
  if($action==='mission.claim')return str_starts_with($target,(string)($in['kind']??'').':');
  return $action==='welcome.claim';
 }

 public static function welcome(int $uid): array {
  return BonusService::grant($uid);
 }

 private static function pauseGame(int $uid,string $id,string $action,array $in): void {
  if($action!=='chest.claim')return;
  $c=DB::one('SELECT run_id FROM pe_chests WHERE id=? AND user_id=?',[$in['id'],$uid]);
  if(!$c)return;
  $r=DB::one("SELECT *,TIMESTAMPDIFF(MICROSECOND,started_at,UTC_TIMESTAMP(3)) DIV 1000 wall_ms FROM pe_game_runs WHERE id=? AND user_id=? AND status='playing' AND version=2 FOR UPDATE",[$c['run_id'],$uid]);
  if(!$r)return;$s=json_decode($r['state_json'],true);
  if(isset($s['pause_started_ms'])){if(($s['pause_reason']??'')!=='chest')throw new \DomainException('Finish the current chest or tool interaction first.');$s['reward_attempt']=$id;DB::run('UPDATE pe_game_runs SET state_json=? WHERE id=?',[DB::json($s),$r['id']]);return;}
  $s['pause_active_ms']=ArcadeRunService::elapsed($r,$s);$s['pause_started_ms']=(int)$r['wall_ms'];$s['pause_reason']='reward';$s['reward_attempt']=$id;
  DB::run('UPDATE pe_game_runs SET state_json=? WHERE id=?',[DB::json($s),$r['id']]);
 }

 public static function resumeGame(int $uid,string $id): void {
  $c=DB::one('SELECT c.target FROM pe_reward_claims c WHERE c.attempt_id=? AND c.user_id=? AND c.action=\'chest.claim\'',[$id,$uid]);
  if(!$c)return;$chest=DB::one('SELECT run_id FROM pe_chests WHERE id=? AND user_id=?',[$c['target'],$uid]);if(!$chest)return;
  $r=DB::one("SELECT *,TIMESTAMPDIFF(MICROSECOND,started_at,UTC_TIMESTAMP(3)) DIV 1000 wall_ms FROM pe_game_runs WHERE id=? AND user_id=? AND status='playing' FOR UPDATE",[$chest['run_id'],$uid]);
  if(!$r)return;$s=json_decode($r['state_json'],true);if(($s['reward_attempt']??'')!==$id||!isset($s['pause_started_ms']))return;
  if(($s['pause_reason']??'')==='chest'){unset($s['reward_attempt']);DB::run('UPDATE pe_game_runs SET state_json=? WHERE id=?',[DB::json($s),$r['id']]);return;}
  $s['paused_total_ms']=(int)($s['paused_total_ms']??0)+max(0,(int)$r['wall_ms']-(int)$s['pause_started_ms']);
  unset($s['pause_started_ms'],$s['pause_active_ms'],$s['pause_reason'],$s['reward_attempt']);
  DB::run('UPDATE pe_game_runs SET state_json=? WHERE id=?',[DB::json($s),$r['id']]);
 }

 /** The watch funds and unlocks the bound reward; it never also grants the lounge's +25 Points. */
 public static function confirm(array $a,int $estimate): array {
  LedgerService::release($a['offer_id']);
  DB::run("UPDATE pe_ad_attempts_v2 SET status='credited',estimate_nano=?,valued_at=UTC_TIMESTAMP() WHERE id=?",[$estimate,$a['id']]);
  BudgetService::allocateAd($a['id']);RankingService::creditAd($a['id']);
  DB::run('INSERT INTO pe_daily_v2(user_id,day,ads) VALUES(?,?,1) ON DUPLICATE KEY UPDATE ads=ads+1',[$a['user_id'],peToday()]);
  ProgressionService::autoDaily((int)$a['user_id']);
  try{BonusService::settle($a['id']);}catch(\DomainException){/* Keep the confirmed watch available for funded recovery. */}
  return ['credited'=>true,'claim_ready'=>true];
 }
}

<?php
declare(strict_types=1);
namespace PaldEarn;
use PaldEarn\Games\Game;
final class ArcadeRunService {
 // Optional runtime override (tests pin the boundary): $GLOBALS['pald_config']['arcade'] is merged over config/arcade.php.
 public static function config(): array {static $base=null;$base??=require dirname(__DIR__).'/config/arcade.php';$c=array_replace_recursive($base,(array)($GLOBALS['pald_config']['arcade']??[]));$l=self::limits();return $l?array_replace_recursive($c,$l):$c;}
 /** Operational limits the dashboard can change (Settings › Limits). Score rules (durations, normalizers, chest rules)
  *  stay versioned in config/arcade.php. Each entry: [section, key, min, max, label]. */
 public const LIMITS=[
  'energy_cap'=>['energy','cap',3,100,'Energy capacity'],
  'energy_refill_minutes'=>['energy','refill_seconds',1,240,'Minutes per natural refill'],
  'energy_ad_grants'=>['energy','ad_grants',0,50,'Energy from ads per day'],
  'ad_attempts'=>['ads','attempts',0,100,'Rewarded ads per player per day'],
  'tools_per_day'=>['ads','tools_per_day',0,20,'Game tools from ads per day'],
  'ranked_per_game'=>['caps','ranked_per_game',3,100,'Ranked rounds per game per day'],
  'rewarded_per_game'=>['caps','rewarded_per_game',0,50,'Rewarded rounds per game per day'],
  'rewarded_total'=>['caps','rewarded_total',0,200,'Rewarded rounds per day (all games)'],
  'xp_runs'=>['caps','xp_runs',0,200,'Rounds that earn XP per day'],
  'practice_tools_per_day'=>['caps','practice_tools_per_day',0,20,'Practice tools per day'],
 ];
 private static ?array $limitCache=null;
 /** The saved overrides as a config fragment ([] when none, or when the database cannot be read yet). */
 private static function limits(): array {
  if(self::$limitCache!==null)return self::$limitCache;
  try{$saved=ProductService::setting('arcade_limits',[]);}catch(\Throwable){return [];}
  $out=[];foreach(is_array($saved)?$saved:[] as $k=>$v){if(!isset(self::LIMITS[$k])||!is_int($v))continue;[$section,$key,$min,$max]=self::LIMITS[$k];if($k==='energy_refill_minutes')$v*=60;
   if($section==='caps')$out['common']['caps'][$key]=$v;else $out[$section][$key]=$v;}
  // The Watch Value (Company → Watch Value, shared/watch-value.php) sets what one confirmed ad is worth.
  // Through the shared normalizer, so the users' share (Watch Value, 2026-11-18) caps what one ad may fund. Since
  // 2026-11-30 (owner: 3,000 ads ≈ $1) it applies with or without a saved copy — the built-in 600000 of config/arcade.php
  // was never capped — at TODAY's value, so ads counted before the change keep theirs (BudgetService::watchValue()).
  try{$wv=BudgetService::watchValue();$out['ads']['value_per_ad_nano']=max(0,min(100000000,(int)round(\waizWatchRateToday($wv)*1000000)));}catch(\Throwable){}
  return self::$limitCache=$out;
 }
 /** Current value of each managed limit, in the units the dashboard shows (refill in minutes). */
 public static function limitValues(): array {
  $c=self::config();$out=[];
  foreach(self::LIMITS as $k=>[$section,$key,$min,$max,$label]){$v=(int)($section==='caps'?$c['common']['caps'][$key]:$c[$section][$key]);if($k==='energy_refill_minutes')$v=intdiv($v,60);$out[$k]=['value'=>$v,'min'=>$min,'max'=>$max,'label'=>$label];}
  return $out;
 }
 /** Saves every managed limit at once (whole numbers within bounds), audited; applies to new actions immediately. */
 public static function saveLimits(array $in,string $actor,string $reason): array {
  $clean=[];
  foreach(self::LIMITS as $k=>[$section,$key,$min,$max,$label]){
   if(!array_key_exists($k,$in)||trim((string)$in[$k])==='')continue;
   $raw=trim((string)$in[$k]);if(!preg_match('/^\d{1,4}$/D',$raw)||(int)$raw<$min||(int)$raw>$max)throw new \DomainException($label.' must be a whole number from '.$min.' to '.$max.'.');
   $clean[$k]=(int)$raw;
  }
  if(isset($clean['rewarded_per_game'],$clean['rewarded_total'])&&$clean['rewarded_per_game']>$clean['rewarded_total'])throw new \DomainException('Rewarded rounds per game cannot exceed the daily total.');
  $saved=ProductService::setting('arcade_limits',[]);$merged=array_replace(is_array($saved)?$saved:[],$clean);
  ProductService::set('arcade_limits',$merged,$actor,$reason);self::$limitCache=null;
  return ['saved'=>true,'limits'=>self::limitValues()];
 }
 public static function active(): bool {return IdentityService::demoContext()||peWeekMonday()>=self::config()['effective_week'];}
 public static function rules(string $game): array {$c=self::config();if(!isset($c['games'][$game]))throw new \DomainException('Choose a game.');return array_replace($c['common'],$c['games'][$game],['game'=>$game,'version'=>2]);}
 public static function isRun(string $id,int $uid): bool {return (int)(DB::one('SELECT version FROM pe_game_runs WHERE id=? AND user_id=?',[$id,$uid])['version']??0)===2;}
 public static function prepare(int $uid,string $game,string $mode): array {return DB::tx(function()use($uid,$game,$mode){$p=DB::profile($uid,true);if(!self::active())throw new \DomainException('The new arcade rules open next competition week.');if($p['status']!=='active')throw new \DomainException('New games are paused for this account.');if(!in_array($mode,['ranked','practice'],true)||!isset($GLOBALS['pald_config']['games'][$game]))throw new \DomainException('Choose a game and mode.');if(in_array($game,ProductService::setting('disabled_games',[]),true))throw new \DomainException('This game is resting. Choose another game.');$rules=self::rules($game);$state=array_replace(['score'=>0,'correct'=>0,'wrong'=>0,'secondary'=>0,'review'=>[]],Game::for($game,2)->initial($rules,$mode==='practice'));$state['rules']=$rules;$state['paused_total_ms']=0;$state['tools_used']=[];$state['multiplier']=ProgressionService::multiplier((int)$p['level']);$state['max_points']=intdiv(50*$state['multiplier'],100);$id=DB::id();DB::run('INSERT INTO pe_arcade_preparations(id,user_id,game,mode,state_json,expires_at) VALUES(?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 MINUTE))',[$id,$uid,$game,$mode,DB::json($state)]);return ['preparation'=>$id,'game'=>$game,'mode'=>$mode,'expires_in'=>120,'energy_cost'=>$mode==='practice'?0:1,'rules'=>$rules];});}
 public static function start(int $uid,string $preparation): array {return DB::tx(function()use($uid,$preparation){DB::profile($uid,true);$p=DB::one('SELECT * FROM pe_arcade_preparations WHERE id=? AND user_id=? FOR UPDATE',[$preparation,$uid]);if(!$p)throw new \DomainException('Prepare this game again.');if($p['started_run'])return self::payload(DB::one('SELECT * FROM pe_game_runs WHERE id=?',[$p['started_run']]));if(strtotime($p['expires_at'].' UTC')<time())throw new \DomainException('The prepared game expired. Prepare again.');foreach(DB::all("SELECT id,offer_id FROM pe_game_runs WHERE user_id=? AND status='playing' AND deadline<UTC_TIMESTAMP()",[$uid]) as $old){if($old['offer_id'])LedgerService::release($old['offer_id']);DB::run("UPDATE pe_game_runs SET status='expired' WHERE id=?",[$old['id']]);}if(DB::one("SELECT id FROM pe_game_runs WHERE user_id=? AND status='playing'",[$uid]))throw new \DomainException('Finish or leave your current game first.');if((int)DB::one('SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND started_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)',[$uid])['n']>=3)throw new \DomainException('Take a short break before starting again.');$s=json_decode($p['state_json'],true);$caps=$s['rules']['caps'];$counts=DB::one("SELECT COUNT(*) total,COALESCE(SUM(game=?),0) per_game FROM pe_game_runs WHERE user_id=? AND day=? AND offer_id IS NOT NULL AND status<>'refunded'",[$p['game'],$uid,peToday()]);$ranked=(int)DB::one("SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND game=? AND day=? AND mode IN ('ranked','boosted') AND status<>'refunded'",[$uid,$p['game'],peToday()])['n'];$offer=null;
  if($p['mode']!=='practice'){if($ranked>=$caps['ranked_per_game'])throw new \DomainException('Today’s ranked slots are complete. Practice is free.');EnergyService::spend($uid);if((int)$counts['total']<$caps['rewarded_total']&&(int)$counts['per_game']<$caps['rewarded_per_game']){$offer=LedgerService::reservePromotion($uid,'arcade:'.$p['game'],4*LedgerService::VALUE['iron']);}}
  $id=DB::id();DB::run("INSERT INTO pe_game_runs(id,user_id,game,mode,version,day,week,status,state_json,offer_id,started_at,deadline) VALUES(?,?,?,?,2,?,?,'playing',?,?,UTC_TIMESTAMP(3),DATE_ADD(UTC_TIMESTAMP(3),INTERVAL 10 MINUTE))",[$id,$uid,$p['game'],$p['mode'],peToday(),peWeekMonday(),DB::json($s),$offer]);DB::run('INSERT INTO pe_arcade_receipts VALUES(?,?,?,0,UTC_TIMESTAMP())',[$id,$uid,$p['mode']==='practice'?0:1]);DB::run('UPDATE pe_arcade_preparations SET started_run=? WHERE id=?',[$id,$preparation]);return self::payload(DB::one('SELECT * FROM pe_game_runs WHERE id=?',[$id]));});}
 public static function payload(array $r): array {$s=json_decode($r['state_json'],true);return ['id'=>$r['id'],'version'=>2,'game'=>$r['game'],'mode'=>$r['mode'],'duration'=>$s['rules']['duration_s'],'reward_available'=>$r['offer_id']!==null,'reward_range'=>[intdiv(25*$s['multiplier'],100),$s['max_points']],'challenge'=>Game::for($r['game'],2)->publicState($s),'rules'=>$s['rules'],'started_at'=>$r['started_at'].'Z','chest_id'=>$s['chest_id']??null,'chest'=>self::chestView($s['chest_id']??null),'energy'=>EnergyService::state((int)$r['user_id']),'chest_pause'=>($s['pause_reason']??'')==='chest'];}
 public static function locked(int $uid,string $id): array {$r=DB::one('SELECT *,TIMESTAMPDIFF(MICROSECOND,started_at,UTC_TIMESTAMP(3)) DIV 1000 wall_ms FROM pe_game_runs WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);if(!$r||(int)$r['version']!==2)throw new \DomainException('Game not found.');return $r;}
 public static function elapsed(array $r,array $s): int {return isset($s['pause_started_ms'])?(int)$s['pause_active_ms']:max(0,(int)$r['wall_ms']-(int)($s['paused_total_ms']??0));}
 public static function action(int $uid,string $id,array $input): array {return DB::tx(function()use($uid,$id,$input){$r=self::locked($uid,$id);if($r['status']!=='playing'||$r['wall_ms']>600000)throw new \DomainException('This game has ended. View results.');$s=json_decode($r['state_json'],true);$requestId=(string)($input['request_id']??'');if($requestId!==''&&!preg_match('/^[a-f0-9]{32}$/D',$requestId))throw new \DomainException('Invalid game request.');if($requestId!==''&&($s['last_request_id']??'')===$requestId)return ['challenge'=>Game::for($r['game'],2)->publicState($s),'feedback'=>$s['last_request_feedback']??[],'elapsed'=>$s['last_elapsed_ms']??self::elapsed($r,$s),'correct'=>$s['correct'],'chest_id'=>$s['chest_id']??null,'chest_ready'=>($s['pause_reason']??'')==='chest','chest'=>self::chestView($s['chest_id']??null),'replayed'=>true];if(isset($s['pause_started_ms']))throw new \DomainException('This round is paused. Finish the chest or tool interaction before playing.');if((int)$r['actions']>=$s['rules']['max_actions'])throw new \DomainException('Action limit reached.');$engine=Game::for($r['game'],2);$elapsed=self::elapsed($r,$s);if(isset($input['client_ms'])&&!in_array($r['game'],['piano-rush','trace-trail'],true)){$captured=DB::integer($input['client_ms'],0,600000);if($captured>$elapsed+1000||$captured<max(0,$elapsed-15000)||$captured<(int)($s['client_last_ms']??0))throw new \DomainException('Game input timing could not be verified.');$elapsed=$captured;$s['client_last_ms']=$captured;}$out=$engine->action($s,$input,$elapsed,['last_action_ms'=>(int)$r['last_action_ms'],'actions'=>(int)$r['actions'],'mode'=>$r['mode']]);$s=$out['state'];if($requestId!==''){$s['last_request_id']=$requestId;$s['last_request_feedback']=$out['feedback'];}$s['last_elapsed_ms']=$elapsed;$chest=self::milestone($r,$s,$engine);$isTick=!empty($input['tick']);DB::run('UPDATE pe_game_runs SET state_json=?,actions=actions+?,last_action_ms=? WHERE id=?',[DB::json($s),$isTick?0:1,$elapsed,$id]);return ['challenge'=>$engine->publicState($s),'feedback'=>$out['feedback'],'elapsed'=>$elapsed,'correct'=>$s['correct'],'chest_id'=>$s['chest_id']??null,'chest_ready'=>$chest,'chest'=>$chest?self::chestView($s['chest_id']??null):null];});}
 public static function chestQuota(int $uid): array {
  $claimed=(int)(DB::one('SELECT COUNT(*) n FROM pe_chests WHERE user_id=? AND claimed_at>=?',[$uid,ProductService::dayStart()])['n']??0);
  return ['claimed'=>$claimed,'limit'=>30,'left'=>max(0,30-$claimed)];
 }
 /** A raw game-score target, independent of ranking normalization. Older run snapshots use the current target. */
 public static function chestTarget(array $rules): int {return max(1,(int)($rules['chest_score_target']??self::config()['common']['chest_score_target']));}
 public static function milestone(array $r,array &$s,Game $engine): bool {
  if(!in_array($r['mode'],['ranked','boosted'],true)||isset($s['chest_id']))return false;
  $score=$engine->score($s,(int)$r['actions']+1);if($score['metric']<self::chestTarget($s['rules']??[]))return false;
  if(self::chestQuota((int)$r['user_id'])['left']===0)return false;
  $old=DB::one('SELECT id FROM pe_chests WHERE run_id=?',[$r['id']]);if($old){$s['chest_id']=$old['id'];return false;}
  $points=intdiv(random_int(25,50)*(int)($s['multiplier']??100),100);
  $cost=$points*LedgerService::VALUE['points']+intdiv($points*3*LedgerService::VALUE['points']+99,100);$child=LedgerService::reservePromotion((int)$r['user_id'],'milestone:'.$r['id'],$cost);
  $id=DB::id();DB::run('INSERT INTO pe_chests(id,user_id,run_id,points,offer_id,ad_eligible,expires_at,unlock_at) VALUES(?,?,?,?,?,0,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE),UTC_TIMESTAMP())',[$id,$r['user_id'],$r['id'],$points,$child]);
  $s['chest_id']=$id;$s['inline_chest']=true;$active=self::elapsed($r,$s);$captured=$r['game']==='piano-rush'?($s['last_input_ms']??$active):($r['game']==='trace-trail'?($s['last_t']??$active):($s['last_elapsed_ms']??$active));$s['pause_active_ms']=min($active,max(0,(int)$captured));$s['paused_total_ms']=(int)($s['paused_total_ms']??0)+max(0,$active-$s['pause_active_ms']);$s['pause_started_ms']=(int)$r['wall_ms'];$s['pause_reason']='chest';return true;
 }
 /** Only an earned chest can pause a round. The decision and unpause commit atomically. */
 public static function resolveChest(int $uid,string $id,string $chestId,string $decision): array {return DB::tx(function()use($uid,$id,$chestId,$decision){
  if(!in_array($decision,['keep','give_up'],true))throw new \DomainException('Choose whether to keep this chest.');
  DB::profile($uid,true);$r=self::locked($uid,$id);$s=json_decode($r['state_json'],true);
  if(empty($s['chest_id'])||!hash_equals((string)$s['chest_id'],$chestId))throw new \DomainException('This chest does not belong to this round.');
  $paused=($s['pause_reason']??'')==='chest';
  if($paused){
   if($r['status']!=='playing')throw new \DomainException('This round has ended. Your chest remains available separately.');
   if($decision==='keep'&&!empty($s['inline_chest'])&&!DB::one('SELECT claimed_at FROM pe_chests WHERE id=?',[$chestId])['claimed_at'])throw new \DomainException('Watch the chest video and claim it first.');
   if($decision==='give_up')GameService::forfeit($uid,$chestId);
   $s['paused_total_ms']=(int)($s['paused_total_ms']??0)+max(0,(int)$r['wall_ms']-(int)$s['pause_started_ms']);
   unset($s['pause_started_ms'],$s['pause_active_ms'],$s['pause_reason']);$s['chest_decision']=$decision;
   DB::run('UPDATE pe_game_runs SET state_json=? WHERE id=?',[DB::json($s),$id]);
  }elseif(!isset($s['chest_decision']))throw new \DomainException('There is no chest decision waiting in this round.');
  return ['challenge'=>Game::for($r['game'],2)->publicState($s),'elapsed'=>self::elapsed($r,$s),'mode'=>$r['mode'],'chest'=>self::chestView($chestId),'decision'=>$s['chest_decision'],'resumed'=>!isset($s['pause_started_ms'])];
 });}
 public static function finish(int $uid,string $id,bool $abandon=false): array {return DB::tx(function()use($uid,$id,$abandon){DB::profile($uid,true);$r=self::locked($uid,$id);if($r['result_json'])return self::withChest(json_decode($r['result_json'],true));if($r['status']!=='playing')throw new \DomainException('This game has ended.');$paused=ProductService::gameResting((string)$r['game']);$s=json_decode($r['state_json'],true);$engine=Game::for($r['game'],2);if(!$abandon&&!$paused&&($s['pause_reason']??'')==='chest')throw new \DomainException('Choose whether to keep the chest before finishing this round.');$elapsed=self::elapsed($r,$s);$end=($r['game']==='piano-rush'||$r['game']==='pair-peek')?($s['deadline_ms']??$s['rules']['duration_s']*1000):$s['rules']['duration_s']*1000;if(!$abandon&&!$paused&&!$engine->exhausted($s)&&$elapsed<$end)throw new \DomainException('Keep playing until the round ends, or choose Leave.');if(!$abandon&&!$paused&&!$engine->exhausted($s)){$out=$engine->action($s,['tick'=>true],$elapsed,['actions'=>(int)$r['actions'],'last_action_ms'=>(int)$r['last_action_ms'],'mode'=>$r['mode']]);$s=$out['state'];DB::run('UPDATE pe_game_runs SET state_json=? WHERE id=?',[DB::json($s),$id]);}$score=$engine->score($s,(int)$r['actions']);$valid=!$paused&&!$abandon&&$score['valid']&&$r['wall_ms']<=600000;$iron=0;/* 2026-10-23 (operator): a round that reached the chest score (1,000) keeps its +4 Irons even when it failed — the player earned them. Leaving still forfeits. */$target=self::chestTarget($s['rules']??[]);$scoreReward=!$paused&&!$valid&&!$abandon&&$r['mode']!=='practice'&&$r['offer_id']!==null&&$r['wall_ms']<=600000&&(int)$score['metric']>=$target;if($r['offer_id']&&!$valid&&!$scoreReward)LedgerService::release($r['offer_id']);if(($abandon||$paused)&&!empty($s['inline_chest'])&&!empty($s['chest_id'])){$chest=DB::one('SELECT * FROM pe_chests WHERE id=? AND user_id=? FOR UPDATE',[$s['chest_id'],$uid]);if($chest&&!$chest['claimed_at']){LedgerService::release($chest['offer_id']);DB::run('UPDATE pe_chests SET expires_at=UTC_TIMESTAMP(),unlock_at=NULL WHERE id=?',[$s['chest_id']]);}}// V3.1: a round that used ad tools still counts for rankings (ads should help, never cost the round). It is stored as
  // 'ranked' and flagged boosted in the result; a round that crossed into a new day/week stays unranked.
  $boosted=$r['mode']==='boosted';$competitive=$valid&&peWeekMonday()>=self::config()['effective_week']&&in_array($r['mode'],['ranked','boosted'],true)&&$r['week']===peWeekMonday()&&$r['day']===peToday();$mode=$competitive?'ranked':($r['mode']==='practice'?'practice':'boosted');$progress=$valid&&$mode!=='practice';$before=DB::profile($uid);$result=['id'=>$id,'version'=>2,'game'=>$r['game'],'mode'=>$mode,'boosted'=>$boosted,'valid'=>$valid,'ranked'=>$competitive,'metric'=>$score['metric'],'normalized'=>$score['normalized'],'mastery'=>$competitive&&$score['mastery'],'chest_id'=>$s['chest_id']??null,'iron'=>$iron,'reward_ready'=>!$paused&&($valid||$scoreReward)&&$r['mode']!=='practice'&&$r['offer_id']!==null,'score_reward'=>$scoreReward,'reward_target'=>$target,'reward_claimed'=>false,'reward_iron'=>4,'xp'=>0,'review'=>$s['review'],'correct'=>$s['correct'],'wrong'=>$s['wrong'],'summary'=>$score['summary'],'reason'=>$paused?'This game was paused before the round finished. No round reward or ranking credit was awarded.':($s['reason']??($abandon?'You left this round.':'Round complete')),'energy'=>EnergyService::state($uid)];DB::run('UPDATE pe_game_runs SET mode=?,status=?,valid=?,mastery=?,metric=?,normalized=?,finished_at=UTC_TIMESTAMP(3),result_json=? WHERE id=?',[$mode,$abandon?'abandoned':'finished',$progress?1:0,$result['mastery']?1:0,$score['metric'],$score['normalized'],DB::json($result),$id]);if($progress){ProgressionService::runCompleted($uid,peToday(),$r['game']);$after=DB::profile($uid);$result['xp']=(int)$after['xp']-(int)$before['xp'];$result['promotion']=['level_from'=>(int)$before['level'],'level_to'=>(int)$after['level'],'league_from'=>(int)$before['league'],'league_to'=>(int)$after['league']];if($competitive){foreach(['global',$r['game']] as $board){$extra=$board==='global'?'':' AND game=?';$args=[$uid,$r['week']];if($extra)$args[]=$board;$n=(int)DB::one("SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND week=? AND valid=1 AND mode='ranked'".$extra,$args)['n'];if($n>=10&&!DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid])&&ProgressionService::event($uid,'qualified:'.$uid.':'.$r['week'].':'.$board,'qualification',1))ProductService::notify($uid,'Your scores are saved','You joined the '.$board.' weekly ranking.');}}}DB::run('UPDATE pe_game_runs SET result_json=? WHERE id=?',[DB::json($result),$id]);return self::withChest($result);});}
 public static function result(int $uid,string $id): array {$r=DB::one('SELECT result_json FROM pe_game_runs WHERE id=? AND user_id=?',[$id,$uid]);if(!$r||!$r['result_json'])throw new \DomainException('Saved round result not found.');return self::withChest(json_decode($r['result_json'],true));}
 /** Claim the saved round reward once; the API binds this operation to a confirmed video. */
 public static function claimReward(int $uid,string $id): array {return DB::tx(function()use($uid,$id){
  DB::profile($uid,true);$r=self::locked($uid,$id);$result=json_decode($r['result_json']??'null',true);
  if(!$result||$r['status']!=='finished'||(!$result['valid']&&empty($result['score_reward']))||$r['mode']==='practice')throw new \DomainException('Finish a qualifying ranked round first.');
  if(!empty($result['reward_claimed'])||!empty($result['iron']))return self::withChest($result);
  if(empty($result['reward_ready'])||!$r['offer_id'])throw new \DomainException('This round has no reward claim remaining.');
  if(ProductService::gameResting((string)$r['game']))throw new \DomainException('This game is paused right now, so its round reward cannot be claimed.');
  $proof=DB::one("SELECT c.attempt_id FROM pe_reward_claims c JOIN pe_ad_attempts_v2 a ON a.id=c.attempt_id WHERE c.user_id=? AND c.action='game.reward' AND c.target=? AND a.status='credited' LIMIT 1",[$uid,$id]);
  if(!$proof)throw new \DomainException('Watch the round reward video to the end first.');
  LedgerService::grant($r['offer_id'],$uid,'run-iron:'.$id,'game_irons',['iron'=>4]);$result['iron']=4;$result['reward_ready']=false;$result['reward_claimed']=true;
  DB::run('UPDATE pe_game_runs SET result_json=? WHERE id=?',[DB::json($result),$id]);return self::withChest($result);
 });}
 /** A run's chest as the player sees it: waiting (with seconds to unlock), ready, opened (with Points) or gone. Never stored. */
 public static function chestView(?string $id): ?array {if(!$id)return null;$c=DB::one('SELECT claimed_at,expires_at,unlock_at,points FROM pe_chests WHERE id=?',[$id]);if(!$c)return null;$now=time();if($c['claimed_at'])return ['id'=>$id,'state'=>'opened','unlock_in'=>0,'points'=>(int)$c['points']];if(strtotime($c['expires_at'].' UTC')<=$now)return ['id'=>$id,'state'=>'gone','unlock_in'=>0,'points'=>null];$wait=$c['unlock_at']?max(0,strtotime($c['unlock_at'].' UTC')-$now):0;return ['id'=>$id,'state'=>$wait>0?'waiting':'ready','unlock_in'=>$wait,'points'=>(int)$c['points']];}
 private static function withChest(array $result): array {if(!empty($result['chest_id']))$result['chest']=self::chestView($result['chest_id']);return $result;}
 /** Overview data before a run (read-only): remaining slots today, funding and weekly entry progress. */
 public static function slots(int $uid,string $game): array {
  $R=self::rules($game);$caps=$R['caps'];$day=peToday();
  $counts=DB::one("SELECT COUNT(*) total,COALESCE(SUM(game=?),0) per_game FROM pe_game_runs WHERE user_id=? AND day=? AND offer_id IS NOT NULL AND status<>'refunded'",[$game,$uid,$day]);
  $ranked=(int)DB::one("SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND game=? AND day=? AND mode IN ('ranked','boosted') AND status<>'refunded'",[$uid,$game,$day])['n'];
  $xp=(int)(DB::one('SELECT xp_runs FROM pe_daily_v2 WHERE user_id=? AND day=?',[$uid,$day])['xp_runs']??0);
  $p=DB::profile($uid);$mult=ProgressionService::multiplier((int)$p['level']);$max=intdiv(50*$mult,100);$need=$max*LedgerService::VALUE['points']+4*LedgerService::VALUE['iron']+intdiv($max*3*LedgerService::VALUE['points']+99,100);
  $avail=(int)(DB::one("SELECT available FROM pe_budgets WHERE bucket='activity'")['available']??0);
  $week=(int)DB::one("SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND game=? AND week=? AND valid=1 AND mode='ranked'",[$uid,$game,peWeekMonday()])['n'];
  $rewardLeft=max(0,min($caps['rewarded_per_game']-(int)$counts['per_game'],$caps['rewarded_total']-(int)$counts['total']));
  return ['game'=>$game,'ranked_left'=>max(0,$caps['ranked_per_game']-$ranked),'ranked_cap'=>$caps['ranked_per_game'],'rewarded_left'=>$rewardLeft,'rewarded_cap'=>$caps['rewarded_per_game'],'rewarded_total_left'=>max(0,$caps['rewarded_total']-(int)$counts['total']),'xp_left'=>max(0,$caps['xp_runs']-$xp),'funded'=>true,'chest_range'=>[intdiv(25*$mult,100),$max],'chest_quota'=>self::chestQuota($uid),'chest_score_target'=>self::chestTarget($R),'multiplier'=>$mult,'week_ranked'=>$week,'week_needed'=>10,'active'=>self::active(),'energy'=>EnergyService::state($uid)];
 }
 /** Personal stats for one game (read-only): bests, this week's ranked count and the last rounds. */
 public static function stats(int $uid,string $game): array {
  self::rules($game);$week=peWeekMonday();
  $best=DB::one("SELECT MAX(metric) best,COUNT(*) runs FROM pe_game_runs WHERE user_id=? AND game=? AND valid=1 AND version=2",[$uid,$game]);
  $wk=DB::one("SELECT MAX(metric) best,COALESCE(SUM(mode='ranked'),0) ranked,COUNT(*) runs FROM pe_game_runs WHERE user_id=? AND game=? AND week=? AND valid=1 AND version=2",[$uid,$game,$week]);
  $last=DB::all("SELECT metric,normalized,mode,valid,finished_at FROM pe_game_runs WHERE user_id=? AND game=? AND version=2 AND finished_at IS NOT NULL ORDER BY finished_at DESC LIMIT 6",[$uid,$game]);
  return ['game'=>$game,'best'=>(int)($best['best']??0),'runs'=>(int)($best['runs']??0),'week_best'=>(int)($wk['best']??0),'week_ranked'=>(int)($wk['ranked']??0),'week_runs'=>(int)($wk['runs']??0),'last'=>array_map(fn($r)=>['metric'=>(int)$r['metric'],'normalized'=>(int)$r['normalized'],'mode'=>$r['mode'],'valid'=>(bool)$r['valid'],'at'=>$r['finished_at'].'Z'],$last)];
 }
 /** The player's unfinished V2 run (reload/reconnect inside its 10-minute limit), unpaused, or null. */
 public static function current(int $uid): ?array {
  $r=DB::one("SELECT id,TIMESTAMPDIFF(MICROSECOND,started_at,UTC_TIMESTAMP(3)) DIV 1000 wall_ms FROM pe_game_runs WHERE user_id=? AND status='playing' AND version=2 ORDER BY started_at DESC LIMIT 1",[$uid]);
  if(!$r||(int)$r['wall_ms']>600000)return null;
  $full=DB::one('SELECT * FROM pe_game_runs WHERE id=?',[$r['id']]);$s=json_decode($full['state_json'],true);
  if(($s['pause_reason']??'')==='chest'){
   $chest=self::chestView($s['chest_id']??null);
   // A reload between payment and resolution must not strand a paid/expired chest over a paused round.
   if(in_array($chest['state']??'',['opened','gone'],true)){
    $resolved=self::resolveChest($uid,$r['id'],$s['chest_id'],$chest['state']==='opened'?'keep':'give_up');
    return self::payload(DB::one('SELECT * FROM pe_game_runs WHERE id=?',[$r['id']]))+['elapsed'=>$resolved['elapsed']];
   }
   return self::payload($full)+['elapsed'=>(int)$s['pause_active_ms']];
  }
  $resumed=ArcadeAdService::resume($uid,$r['id']);
  return self::payload(DB::one('SELECT * FROM pe_game_runs WHERE id=?',[$r['id']]))+['elapsed'=>$resumed['elapsed']];
 }
 public static function refund(int $uid,string $id): array {return DB::tx(function()use($uid,$id){DB::profile($uid,true);$r=self::locked($uid,$id);$receipt=DB::one('SELECT * FROM pe_arcade_receipts WHERE run_id=? FOR UPDATE',[$id]);if(!empty($receipt['refunded']))return ['refunded'=>true];if($r['status']!=='playing'||$r['actions']>0||$r['wall_ms']>30000)throw new \DomainException('A technical refund is available only before playable input.');if($receipt['energy_spent'])EnergyService::grant($uid);if($r['offer_id'])LedgerService::release($r['offer_id']);DB::run('UPDATE pe_arcade_receipts SET refunded=1 WHERE run_id=?',[$id]);DB::run("UPDATE pe_game_runs SET status='refunded' WHERE id=?",[$id]);return ['refunded'=>true,'energy'=>EnergyService::state($uid)];});}
}

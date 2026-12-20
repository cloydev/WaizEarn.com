<?php
declare(strict_types=1);
namespace PaldEarn;
use PaldEarn\Games\Game;

/**
 * Round engine: start/action/finish/boost, reservations, caps and timing. All per-game logic lives in
 * services/Games/<Name>.php behind Game::for($key); this class contains no per-game branches.
 */
final class GameService {
 public static function start(int $uid,string $game,string $mode): array {if(ArcadeRunService::active()){$p=ArcadeRunService::prepare($uid,$game,$mode);return ArcadeRunService::start($uid,$p['preparation']);}return DB::tx(function()use($uid,$game,$mode){
  $p=DB::profile($uid,true);
  if($p['status']!=='active')throw new \DomainException('Earning activity is paused for this account. Your wallet and support remain available.');
  $catalog=$GLOBALS['pald_config']['games'];
  if(!isset($catalog[$game])||!in_array($mode,['ranked','practice'],true))throw new \DomainException('Choose a game and play mode.');
  $disabled=ProductService::setting('disabled_games',[]);
  if(in_array($game,$disabled,true))throw new \DomainException('This game is resting. Choose another game.');
  $engine=Game::for($game);$rules=Game::rules($game);$caps=$rules['caps'];
  foreach(DB::all("SELECT id,offer_id FROM pe_game_runs WHERE user_id=? AND status='playing' AND deadline<UTC_TIMESTAMP(3)",[$uid]) as $r){if($r['offer_id'])LedgerService::release($r['offer_id']);DB::run("UPDATE pe_game_runs SET status='expired' WHERE id=?",[$r['id']]);}
  if(DB::one("SELECT id FROM pe_game_runs WHERE user_id=? AND status='playing'",[$uid]))throw new \DomainException('Finish or leave your current round first.');
  $starts=DB::one('SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND started_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 MINUTE)',[$uid]);
  if((int)$starts['n']>=$rules['starts_per_minute'])throw new \DomainException('Take a short break before starting again.');
  $day=peToday();$week=peWeekMonday();
  $counts=DB::one("SELECT COUNT(*) total,SUM(game=?) per_game FROM pe_game_runs WHERE user_id=? AND day=? AND offer_id IS NOT NULL",[$game,$uid,$day]);
  $ranked=(int)DB::one("SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND game=? AND day=? AND mode='ranked'",[$uid,$game,$day])['n'];
  if($mode==='ranked'&&$ranked>=$caps['ranked_per_game'])throw new \DomainException('Today’s ranked rounds are complete. Practice is available.');
  $maxPoints=intdiv(50*ProgressionService::multiplier((int)$p['level']),100);$offer=null;
  if((int)$counts['total']<$caps['rewarded_total']&&(int)$counts['per_game']<$caps['rewarded_per_game'])$offer=LedgerService::reserve($uid,'run:'.$game,$maxPoints*LedgerService::VALUE['points']+4*LedgerService::VALUE['iron']+intdiv($maxPoints*3*LedgerService::VALUE['points']+99,100), 'activity',604800);
  $id=DB::id();
  $state=$engine->initial($rules,$mode==='practice');
  $state['max_points']=$maxPoints;$state['multiplier']=ProgressionService::multiplier((int)$p['level']);
  $state['score']=0;$state['correct']=0;$state['wrong']=0;$state['secondary']=0;$state['review']=[];
  $state['rules']=$rules;
  $duration=(int)$rules['duration_s'];
  DB::run("INSERT INTO pe_game_runs(id,user_id,game,mode,version,day,week,status,state_json,offer_id,started_at,deadline) VALUES(?,?,?,?,?,?,?,'playing',?,?,UTC_TIMESTAMP(3),DATE_ADD(UTC_TIMESTAMP(3),INTERVAL ? SECOND))",[$id,$uid,$game,$mode,(int)$rules['version'],$day,$week,DB::json($state),$offer,$duration]);
  return ['id'=>$id,'game'=>$game,'mode'=>$mode,'duration'=>$duration,'reward_available'=>$offer!==null,'reward_range'=>[intdiv(25*ProgressionService::multiplier((int)$p['level']),100),$maxPoints],'challenge'=>$engine->publicState($state),'started_at'=>gmdate('c'),'remaining'=>['rewarded'=>max(0,$caps['rewarded_total']-(int)$counts['total']),'ranked'=>max(0,$caps['ranked_per_game']-$ranked)]];
 });}

 public static function action(int $uid,string $id,array $a): array {if(ArcadeRunService::isRun($id,$uid))return ArcadeRunService::action($uid,$id,$a);return DB::tx(function()use($uid,$id,$a){
  $r=DB::one("SELECT *,TIMESTAMPDIFF(MICROSECOND,started_at,UTC_TIMESTAMP(3)) DIV 1000 elapsed FROM pe_game_runs WHERE id=? AND user_id=? FOR UPDATE",[$id,$uid]);
  if(!$r||$r['status']!=='playing')throw new \DomainException('Round is no longer active.');
  $s=json_decode($r['state_json'],true);$engine=Game::for($r['game']);$rules=$engine->r($s);
  $elapsed=(int)$r['elapsed'];
  if($elapsed>$rules['duration_s']*1000+$rules['deadline_grace_ms'])throw new \DomainException('Round time is over. See your results.');
  if((int)$r['actions']>=$rules['max_actions'])throw new \DomainException('Action limit reached.');
  if(!empty($rules['throttle'])&&$elapsed-(int)$r['last_action_ms']<$rules['min_action_gap_ms'])throw new \DomainException('Please wait for the previous move.');
  $out=$engine->action($s,$a,$elapsed,['last_action_ms'=>(int)$r['last_action_ms'],'actions'=>(int)$r['actions'],'mode'=>$r['mode']]);
  $s=$out['state'];$feedback=$out['feedback'];
  DB::run('UPDATE pe_game_runs SET state_json=?,actions=actions+1,last_action_ms=? WHERE id=?',[DB::json($s),$elapsed,$id]);
  return ['challenge'=>$engine->publicState($s),'feedback'=>$feedback,'elapsed'=>$elapsed,'correct'=>$s['correct']];
 });}

 public static function finish(int $uid,string $id,bool $abandon=false): array {if(ArcadeRunService::isRun($id,$uid))return ArcadeRunService::finish($uid,$id,$abandon);return DB::tx(function()use($uid,$id,$abandon){
  DB::profile($uid,true);
  $r=DB::one('SELECT *,TIMESTAMPDIFF(SECOND,started_at,UTC_TIMESTAMP()) elapsed FROM pe_game_runs WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);
  if(!$r)throw new \DomainException('Round not found.');
  if($r['result_json'])return json_decode($r['result_json'],true);
  if($r['status']!=='playing')throw new \DomainException('Round expired.');
  if(peWeekMonday()!==$r['week']||peToday()!==$r['day'])$r['mode']='practice';
  $s=json_decode($r['state_json'],true);$engine=Game::for($r['game']);$rules=$engine->r($s);
  $score=$engine->score($s,(int)$r['actions']);
  $valid=!$abandon&&$r['mode']!=='practice'&&$score['valid']&&(int)$r['elapsed']>=$rules['min_rewarded_s']&&(int)$r['elapsed']<=$rules['max_finish_s'];$score['valid']=$valid;$chest=null;$iron=0;
  if($r['offer_id']){if(!$valid)LedgerService::release($r['offer_id']);else{$offer=$r['offer_id'];$iron=4;$amounts=['iron'=>4];if($score['chest']){$points=random_int(25,50);$p=DB::profile($uid);$points=intdiv($points*(int)($s['multiplier']??100),100);$chest=DB::id();$chestOffer=LedgerService::reserve($uid,'chest:'.$id,0); // split the original backed offer, without requesting more funding
    $base=DB::one('SELECT amount_nano FROM pe_offers WHERE id=? FOR UPDATE',[$offer]);$chestNano=$points*LedgerService::VALUE['points']+intdiv($points*3*LedgerService::VALUE['points']+99,100);DB::run('UPDATE pe_offers SET amount_nano=amount_nano-? WHERE id=?',[$chestNano,$offer]);DB::run('UPDATE pe_offers SET amount_nano=? WHERE id=?',[$chestNano,$chestOffer]);$eligible=((int)DB::one('SELECT COUNT(*) n FROM pe_chests WHERE user_id=?',[$uid])['n']+1)%2===0;
    DB::run('INSERT INTO pe_chests(id,user_id,run_id,points,offer_id,ad_eligible,expires_at) VALUES(?,?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 7 DAY))',[$chest,$uid,$id,$points,$chestOffer,$eligible?1:0]);}LedgerService::grant($offer,$uid,'run-iron:'.$id,'game_irons',$amounts);}}
  $result=['id'=>$id,'game'=>$r['game'],'mode'=>$r['mode'],'valid'=>$valid,'metric'=>$score['metric'],'normalized'=>$score['normalized'],'mastery'=>$valid&&$score['mastery'],'chest_id'=>$chest,'iron'=>$iron,'review'=>$s['review'],'correct'=>$s['correct'],'wrong'=>$s['wrong'],'ranked'=>$valid&&$r['mode']==='ranked','summary'=>$score['summary']];
  DB::run('UPDATE pe_game_runs SET mode=?,status=?,valid=?,mastery=?,metric=?,normalized=?,finished_at=UTC_TIMESTAMP(3),result_json=? WHERE id=?',[$r['mode'],$abandon?'abandoned':'finished',$valid?1:0,$valid&&$score['mastery']&&$r['mode']==='ranked'?1:0,$score['metric'],$score['normalized'],DB::json($result),$id]);
  if($valid){ProgressionService::runCompleted($uid,peToday(),$r['game']);if($r['mode']==='ranked'&&!DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid]))foreach(['global',$r['game']] as $board){$args=[$uid,$r['week']];$extra='';if($board!=='global'){$extra=' AND game=?';$args[]=$board;}$rounds=(int)DB::one("SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND week=? AND valid=1 AND mode='ranked'".$extra,$args)['n'];if($rounds>=10&&ProgressionService::event($uid,'qualified:'.$uid.':'.$r['week'].':'.$board,'qualification',1))ProductService::notify($uid,'Ranking entry unlocked',$board==='global'?'You qualified for the global weekly board.':$GLOBALS['pald_config']['games'][$board]['name'].' weekly scores now qualify for prizes.');}}
  return $result;
 });}

 /** Give up an earned chest: nothing is paid and its reserved Points go back to the reward pool. */
 public static function forfeit(int $uid,string $id): array {return DB::tx(function()use($uid,$id){DB::profile($uid,true);$c=DB::one('SELECT * FROM pe_chests WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);if(!$c)throw new \DomainException('Chest not found.');if($c['claimed_at'])throw new \DomainException('This chest is already open.');LedgerService::release($c['offer_id']);DB::run('UPDATE pe_chests SET expires_at=UTC_TIMESTAMP(),unlock_at=NULL WHERE id=?',[$id]);return ['forfeited'=>true];});}
 public static function claim(int $uid,string $id): array {return DB::tx(function()use($uid,$id){DB::profile($uid,true);$c=DB::one('SELECT * FROM pe_chests WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);if(!$c)throw new \DomainException('Chest not found.');if($c['claimed_at'])return ['points'=>(int)$c['points'],'already_claimed'=>true];if(ProductService::gameResting((string)(DB::one('SELECT game FROM pe_game_runs WHERE id=?',[$c['run_id']])['game']??'')))throw new \DomainException('This game is paused right now, so its chests cannot be opened.');if(ArcadeRunService::chestQuota($uid)['left']===0)throw new \DomainException('You have claimed all 30 chests today. More are available tomorrow.');if(strtotime($c['expires_at'].' UTC')<=time())throw new \DomainException('This chest is no longer available.');if(!empty($c['unlock_at'])&&strtotime($c['unlock_at'].' UTC')>time())throw new \DomainException('This chest opens in '.gmdate('i:s',strtotime($c['unlock_at'].' UTC')-time()).'.');$r=LedgerService::grant($c['offer_id'],$uid,'chest:'.$id,'game_chest',['points'=>(int)$c['points']]);DB::run('UPDATE pe_chests SET claimed_at=UTC_TIMESTAMP() WHERE id=?',[$id]);DB::run('INSERT INTO pe_daily_v2(user_id,day,chests) VALUES(?,?,1) ON DUPLICATE KEY UPDATE chests=chests+1',[$uid,peToday()]);ReferralService::commission($uid,(int)$c['points'],'chest:'.$id);ProgressionService::autoDaily($uid);return ['points'=>(int)$c['points'],'ad_eligible'=>(bool)$c['ad_eligible']];});}

 public static function boost(int $uid,string $id): array {if(ArcadeRunService::isRun($id,$uid))throw new \DomainException('This round uses its own game tools.');return DB::tx(function()use($uid,$id){
  DB::profile($uid,true);
  $r=DB::one("SELECT *,TIMESTAMPDIFF(MICROSECOND,started_at,UTC_TIMESTAMP(3)) DIV 1000 elapsed FROM pe_game_runs WHERE id=? AND user_id=? AND status='playing' AND deadline>UTC_TIMESTAMP(3) FOR UPDATE",[$id,$uid]);
  if(!$r||$r['mode']!=='practice')throw new \DomainException('Practice tools are available only in an active assisted round.');
  $s=json_decode($r['state_json'],true);$engine=Game::for($r['game']);$tools=(int)$engine->r($s)['caps']['practice_tools_per_day'];
  $count=(int)DB::one("SELECT COUNT(*) n FROM pe_progress_events WHERE user_id=? AND kind='practice_tool' AND period=?",[$uid,peToday()])['n'];
  if($count>=$tools)throw new \DomainException('Your daily practice tools are used. More tomorrow.');
  $hint=$engine->hint($s,(int)$r['elapsed']);
  if(!$hint)throw new \DomainException('No hint is needed at this moment.');
  ProgressionService::event($uid,'practice:'.$uid.':'.peToday().':'.$count,'practice_tool',1);
  return ['hint'=>$hint,'remaining'=>$tools-1-$count];
 });}
}

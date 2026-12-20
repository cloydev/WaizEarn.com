<?php
declare(strict_types=1);
namespace PaldEarn;
final class RankingService {
 /** Ranking payouts run independently of cleanup, chest recovery and the general worker lease. */
 public static function settleDue(): array {
  $db=DB::get();if($db->inTransaction())return ['skipped'=>'transaction'];
  $lock='pald:ranking-settlement';
  if(!(int)DB::run('SELECT GET_LOCK(?,0)',[$lock])->fetchColumn())return ['skipped'=>'running'];
  $report=['settled'=>[],'errors'=>[]];
  try{
   $last=DB::one("SELECT v FROM pe_settings WHERE k='ranking_settlement_tick'");
   if(time()-(int)($last['v']??0)<60)return ['skipped'=>'recent'];
   foreach(MaintenanceService::duePeriods() as [$kind,$period]){
    try{$report['settled'][$kind.':'.$period]=self::settle($kind,$period);}
    catch(\Throwable $e){$report['errors'][$kind.':'.$period]=$e->getMessage();error_log('Pald ranking settlement '.$kind.':'.$period.': '.$e->getMessage());}
   }
   // Blue/Iron team prizes and room prizes cannot block global or game rewards.
   foreach(['teams'=>static fn()=>TeamRankService::settle(),'rooms'=>static fn()=>RoomService::tick()] as $name=>$work){
    try{$report[$name]=$work();}catch(\Throwable $e){$report['errors'][$name]=$e->getMessage();error_log('Pald '.$name.' settlement: '.$e->getMessage());}
   }
   DB::run("INSERT INTO pe_settings(k,v) VALUES('ranking_settlement_tick',?) ON DUPLICATE KEY UPDATE v=VALUES(v)",[(string)time()]);
   return $report;
  }finally{DB::run('SELECT RELEASE_LOCK(?)',[$lock]);}
 }
 /** Shared descending rule used by every app's live prizes and final payouts. */
 public static function shares(int $pool,int $players): array {
  require_once dirname(__DIR__,2).'/shared/rank-split.php';
  return \waizRankAllocate($pool,$players);
 }
 /* Gold boards pay half in Gold and half in Iron (owner, 2026-11-25), like Learnify's Points + Waiz Cash and Hearnify's
  * Points + Hearn Cash. Value for value (LedgerService::VALUE: 1 Iron = 560 milli-Gold): half a place's prize value
  * becomes whole Iron, the rest stays Gold, so the total is exactly the frozen prize and Iron is never more than half.
  * Global and every game board from the week of IRON_SPLIT_FROM; the League keeps paying Blue. A period frozen before
  * carries no iron_split flag and keeps paying Gold only. */
 public const IRON_SPLIT_FROM='2026-11-23';
 public static function ironSplitApplies(string $board,string $period): bool {return $board!=='league'&&preg_match('/^20[0-9]{2}-[01][0-9]-[0-3][0-9]$/D',$period)===1&&$period>=self::IRON_SPLIT_FROM;}
 /** One prize (milli-Gold) as paid: ['gold_milli'=>…, 'iron'=>…]. */
 public static function splitPrize(int $goldMilli): array {$goldMilli=max(0,$goldMilli);$iron=intdiv(intdiv($goldMilli*LedgerService::VALUE['gold'],2),LedgerService::VALUE['iron']);return ['gold_milli'=>intdiv($goldMilli*LedgerService::VALUE['gold']-$iron*LedgerService::VALUE['iron'],LedgerService::VALUE['gold']),'iron'=>$iron];}
 /** Ledger amounts of a split prize (no zero Iron entry for a prize too small for one whole Iron). */
 public static function splitAmounts(int $goldMilli): array {$s=self::splitPrize($goldMilli);return ['gold'=>$s['gold_milli']]+($s['iron']>0?['iron'=>$s['iron']]:[]);}
 /** Legacy helper for older callers; current previews and payouts use shares(). */
 public static function weights(int $n): array {$w=[];for($i=1;$i<=$n;$i++)$w[]=$i===1?3000:($i===2?2000:($i===3?1500:($i<=10?500:($i<=30?100:40))));return $w;}
 public static function divide(int $pool,array $weights): array {if(!$weights)return [];$total=array_sum($weights);$out=[];$remainders=[];foreach($weights as $i=>$w){$whole=intdiv($pool,$total)*$w+intdiv(($pool%$total)*$w,$total);$out[$i]=$whole;$remainders[$i]=(($pool%$total)*$w)%$total;}$left=$pool-array_sum($out);uksort($remainders,fn($a,$b)=>($remainders[$b]<=>$remainders[$a])?:($a<=>$b));foreach(array_keys($remainders) as $i)if($left-->0)$out[$i]++;ksort($out);return $out;}
 public static function rows(string $board,string $period,bool $all=false): array {
  $limit50=$all?'':' LIMIT 50';$limit30=$all?'':' LIMIT 30';
  $eligible="p.status='active' AND COALESCE(u.is_dummy,0)=0 AND NOT EXISTS(SELECT 1 FROM pe_competition_exclusions_v2 ex WHERE ex.user_id=p.user_id)"; /* real players only: managed accounts never rank (migration 016) */
  if($board==='league'){
   $start=$period.'-01';$end=(new \DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
   return DB::all("SELECT p.user_id,u.username,MAX(p.telegram_photo_url) photo_url,MAX(p.level) level,COALESCE(l.league,0) score,COALESCE(s.stars,0) stars,COUNT(*) rounds,COUNT(DISTINCT r.day) days,COALESCE(s.reached,MIN(r.finished_at)) reached
    FROM pe_game_runs r JOIN pe_profiles p ON p.user_id=r.user_id JOIN pe_users u ON u.id=p.user_id
    LEFT JOIN (SELECT user_id,MAX(amount) league FROM pe_progress_events WHERE kind='promotion' AND period<? GROUP BY user_id) l ON l.user_id=p.user_id
    LEFT JOIN (SELECT user_id,SUM(amount) stars,MAX(created_at) reached FROM pe_progress_events WHERE kind='star' AND period>=? AND period<? GROUP BY user_id) s ON s.user_id=p.user_id
    WHERE r.valid=1 AND r.mode='ranked' AND r.day>=? AND r.day<? AND {$eligible}
    GROUP BY p.user_id,u.username,l.league,s.stars,s.reached HAVING COUNT(*)>=50 AND COUNT(DISTINCT r.day)>=7
    ORDER BY score DESC,stars DESC,reached,p.user_id{$limit50}",[$end,$start,$end,$start,$end]);
  }
  // Global = best 5 normalized rounds per game/day + confirmed ad boosts + completed Obsidian mining scores.
  if($board==='global')return DB::all("SELECT ranked.user_id,u.username,MAX(p.telegram_photo_url) photo_url,MAX(p.level) level,SUM(IF(ranked.day_rank<=5,ranked.normalized,0))+COALESCE(MAX(a.pts),0)+COALESCE(MAX(m.pts),0) score,SUM(IF(ranked.day_rank<=5,ranked.normalized,0)) play_score,COALESCE(MAX(a.pts),0) ad_score,COALESCE(MAX(m.pts),0) mining_score,COALESCE(MAX(a.n),0) ads,COUNT(*) rounds,COALESCE(MAX(IF(ranked.day_rank<=5 AND ranked.normalized>0,ranked.finished_at,NULL)),MIN(ranked.finished_at)) reached
   FROM (SELECT r.*,ROW_NUMBER() OVER(PARTITION BY user_id,game,day ORDER BY normalized DESC,finished_at,id) day_rank FROM pe_game_runs r WHERE week=? AND valid=1 AND mode='ranked') ranked
   JOIN pe_users u ON u.id=ranked.user_id JOIN pe_profiles p ON p.user_id=u.id LEFT JOIN (SELECT user_id,SUM(global_score) pts,COUNT(*) n FROM pe_ad_scores WHERE week=? GROUP BY user_id) a ON a.user_id=ranked.user_id LEFT JOIN (SELECT user_id,SUM(global_score) pts FROM pe_obs_sessions WHERE global_score_week=? AND settled_ms IS NOT NULL GROUP BY user_id) m ON m.user_id=ranked.user_id WHERE {$eligible}
   GROUP BY ranked.user_id,u.username HAVING COUNT(*)>=10 ORDER BY score DESC,reached,ranked.user_id{$limit50}",[$period,$period,$period]);
  if(!isset($GLOBALS['pald_config']['games'][$board]))throw new \DomainException('Ranking not found.');
  $wrong="COALESCE(SUM(JSON_VALUE(r.state_json,'$.wrong')),0)";
  $quality=match($board){
   'pop-quiz'=>"FLOOR(SUM(COALESCE(JSON_VALUE(r.state_json,'$.manual_correct'),JSON_VALUE(r.state_json,'$.correct'),0))*1000000/GREATEST(1,SUM(COALESCE(JSON_VALUE(r.state_json,'$.manual_attempts'),JSON_VALUE(r.state_json,'$.index'),0))))",
   'hue-hunt'=>"-FLOOR({$wrong}*1000000/GREATEST(1,SUM(COALESCE(JSON_VALUE(r.state_json,'$.index'),0))))",
   'pair-peek'=>"-FLOOR({$wrong}*1000000/GREATEST(1,COALESCE(SUM(JSON_VALUE(r.state_json,'$.moves')),0)))",
   'piano-rush','stack-snap','orbit-tap'=>"COALESCE(SUM(JSON_VALUE(r.state_json,'$.perfect')),0)",
   'slide-path'=>"COALESCE(SUM(JSON_VALUE(r.state_json,'$.secondary')),0)",default=>'SUM(r.normalized)'};
  $quality2='0';
  if($period>=ArcadeRunService::config()['effective_week']){
   if($board==='trace-trail'){
    $inside="COALESCE(JSON_VALUE(r.state_json,'$.path_inside[0]'),0)+COALESCE(JSON_VALUE(r.state_json,'$.path_inside[1]'),0)+COALESCE(JSON_VALUE(r.state_json,'$.path_inside[2]'),0)";
    $distance="COALESCE(JSON_VALUE(r.state_json,'$.path_length[0]'),0)+COALESCE(JSON_VALUE(r.state_json,'$.path_length[1]'),0)+COALESCE(JSON_VALUE(r.state_json,'$.path_length[2]'),0)";
    $quality="FLOOR(SUM({$inside})*1000000/GREATEST(1,SUM({$distance})))";
   }elseif($board==='stack-snap'){$quality="COALESCE(MAX(JSON_VALUE(r.state_json,'$.best_height')),0)";$quality2="COALESCE(SUM(JSON_VALUE(r.state_json,'$.perfect')),0)";}
   elseif($board==='slide-path'){$quality="COALESCE(SUM(JSON_VALUE(r.state_json,'$.solved')),0)";$quality2="-FLOOR(SUM(GREATEST(0,COALESCE(JSON_VALUE(r.state_json,'$.solved_moves'),0)-COALESCE(JSON_VALUE(r.state_json,'$.solved_reference'),0)))*1000000/GREATEST(1,{$quality}))";}
  }
  // Game board = every ranked round's score in this game + the game's ad boost for each confirmed ad watched for it.
  return DB::all("SELECT r.user_id,u.username,MAX(p.telegram_photo_url) photo_url,MAX(p.level) level,SUM(r.metric)+COALESCE(MAX(a.pts),0) score,SUM(r.metric) play_score,COALESCE(MAX(a.pts),0) ad_score,COALESCE(MAX(a.n),0) ads,{$quality} quality,{$quality2} quality2,COUNT(*) rounds,COALESCE(MAX(IF(r.metric>0,r.finished_at,NULL)),MIN(r.finished_at)) reached
   FROM pe_game_runs r JOIN pe_users u ON u.id=r.user_id JOIN pe_profiles p ON p.user_id=u.id LEFT JOIN (SELECT user_id,SUM(board_score) pts,COUNT(*) n FROM pe_ad_scores WHERE week=? AND game=? GROUP BY user_id) a ON a.user_id=r.user_id
   WHERE r.week=? AND r.game=? AND r.valid=1 AND r.mode='ranked' AND {$eligible}
   GROUP BY r.user_id,u.username HAVING COUNT(*)>=10 ORDER BY score DESC,quality DESC,quality2 DESC,reached,r.user_id{$limit30}",[$period,$board,$period,$board]);
 }
 public static function personal(int $uid,string $board,string $period,array $rows): array {
  foreach($rows as $i=>$r)if((int)$r['user_id']===$uid)return $r+['rank'=>$i+1,'eligible'=>true];
  // Preserve the paid cutoff while still showing a qualified player's exact ordinal outside it.
  foreach(self::rows($board,$period,true) as $i=>$r)if((int)$r['user_id']===$uid)return $r+['rank'=>$i+1,'eligible'=>true,'gold_milli'=>0];
  if($board==='global'){$s=DB::one("SELECT COUNT(*) rounds,COALESCE(SUM(IF(day_rank<=5,normalized,0)),0) score FROM (SELECT normalized,ROW_NUMBER() OVER(PARTITION BY game,day ORDER BY normalized DESC,finished_at,id) day_rank FROM pe_game_runs WHERE user_id=? AND week=? AND valid=1 AND mode='ranked') x",[$uid,$period]);$ad=DB::one('SELECT COALESCE(SUM(global_score),0) pts,COUNT(*) n FROM pe_ad_scores WHERE user_id=? AND week=?',[$uid,$period]);$mine=DB::one('SELECT COALESCE(SUM(global_score),0) pts FROM pe_obs_sessions WHERE user_id=? AND global_score_week=? AND settled_ms IS NOT NULL',[$uid,$period]);$s=['play_score'=>(int)$s['score'],'ad_score'=>(int)$ad['pts'],'mining_score'=>(int)$mine['pts'],'ads'=>(int)$ad['n'],'score'=>(int)$s['score']+(int)$ad['pts']+(int)$mine['pts'],'rounds'=>(int)$s['rounds']];}
  elseif($board==='league'){
   // Compare DATE values, not DATE_FORMAT text against a native parameter:
   // MariaDB can assign those strings different connection collations.
   $start=$period.'-01';$end=(new \DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d');
   $s=DB::one("SELECT COUNT(*) rounds,COUNT(DISTINCT r.day) days,COALESCE(MAX(p.league),0) score FROM pe_game_runs r JOIN pe_profiles p ON p.user_id=r.user_id WHERE r.user_id=? AND r.day>=? AND r.day<? AND r.valid=1 AND r.mode='ranked'",[$uid,$start,$end]);
  }
  else{$s=DB::one("SELECT COUNT(*) rounds,COALESCE(SUM(metric),0) score FROM pe_game_runs WHERE user_id=? AND week=? AND game=? AND valid=1 AND mode='ranked'",[$uid,$period,$board]);$ad=DB::one('SELECT COALESCE(SUM(board_score),0) pts,COUNT(*) n FROM pe_ad_scores WHERE user_id=? AND week=? AND game=?',[$uid,$period,$board]);$s=['play_score'=>(int)$s['score'],'ad_score'=>(int)$ad['pts'],'ads'=>(int)$ad['n'],'score'=>(int)$s['score']+(int)$ad['pts'],'rounds'=>(int)$s['rounds']];}
  return $s+['rank'=>null,'user_id'=>$uid,'eligible'=>(int)$s['rounds']>=($board==='league'?50:10)&&($board!=='league'||(int)($s['days']??0)>=7)&&!DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid]),'gold_milli'=>0];
 }
 public static function view(int $uid,string $board='global',bool $previous=false): array {
  try{self::settleDue();}catch(\Throwable $e){error_log('Pald ranking refresh: '.$e->getMessage());}
  $monthly=$board==='league';$at=peNow();if($previous)$at=$at->modify($monthly?'first day of last month':'-7 days');
  $period=$monthly?$at->format('Y-m'):$at->modify('monday this week')->format('Y-m-d');$kind=$monthly?'monthly':'weekly';
  $stored=DB::one('SELECT state,snapshot FROM pe_periods_v2 WHERE id=?',[$kind.':'.$period]);$settled=($stored['state']??'')==='settled';
  $frozen=$settled?(json_decode($stored['snapshot'],true)[$board]??[]):[];
  $rows=$settled?($frozen['rows']??[]):self::rows($board,$period);
  // Local demo only (Demo tools › Show demo players, 2026-11-14): demo players fill this week's board for a recording.
  // They exist in this view only — never stored, never in a settlement.
  if(!$settled&&!$monthly&&IdentityService::demoContext())$rows=DemoService::rankingRows($uid,$board,$period,$rows);
  $plan=$settled?[]:RankPrizeService::plan($board,$period);
  $hasFixed=$settled?array_key_exists('fixed_prizes',$frozen):(bool)$plan;
  $fixed=$settled?($frozen['fixed_prizes']??[0,0,0]):RankPrizeService::fixed($plan);
  $fixedFunded=$plan&&$plan['status']==='funded'&&RankPrizeService::balance($plan['bucket'])===(int)$plan['funded_nano'];
  if(!$settled&&!$fixedFunded)$fixed=[0,0,0];
  if($settled){$budget=(int)($frozen['pool']??0);$base=(int)($frozen['base']??0);$bonus=$hasFixed?$budget-$base:$budget;}
  else {
   $budget=BudgetService::available($monthly?'league':'weekly',$period);
   if($board==='global')$budget=intdiv($budget*40,100);
   elseif(!$monthly&&$budget>0){$eligible=[];foreach(array_keys($GLOBALS['pald_config']['games']) as $g)if(self::rows($g,$period))$eligible[]=$g;$shares=self::divide($budget-intdiv($budget*40,100),array_fill(0,count($eligible),1));$index=array_search($board,$eligible,true);$budget=$index===false?0:$shares[$index];}
   if(!$monthly){$adNano=RankPrizeService::balance(RankPrizeService::adBucket($period,$board));$budget+=$adNano;}
   $base=$hasFixed?($fixedFunded?(int)$plan['funded_nano']:0):($rows?self::baseEstimate($board):0);
   $budget+=$base;$bonus=$hasFixed?$budget-$base:$budget;
  }
  $prizes=$settled?[]:self::shares(intdiv($bonus,100),count($rows));
  foreach($rows as $i=>&$r){
   $r['rank']=$i+1;
   $award=$settled?DB::one('SELECT gold_milli FROM pe_awards_v2 WHERE period_id=? AND board=? AND user_id=?',[$kind.':'.$period,$board,$r['user_id']]):[];
   $r['gold_milli']=$settled?(int)($award['gold_milli']??0):($prizes[$i]??0)+($fixed[$i]??0);
   $r['base_gold_milli']=$fixed[$i]??0;$r['bonus_gold_milli']=$settled?max(0,$r['gold_milli']-$r['base_gold_milli']):($prizes[$i]??0);
   $r['self']=(int)$r['user_id']===$uid;$r['username']=$r['self']?$r['username']:BotService::mask((string)$r['username']);
  }unset($r);
  // Each place as it is paid on a Gold board with the Iron split: pay_gold_milli + iron (gold_milli stays the full value).
  $ironSplit=$settled?!empty($frozen['iron_split']):self::ironSplitApplies($board,$period);
  if($ironSplit)foreach($rows as &$r){$s=self::splitPrize((int)$r['gold_milli']);$r['pay_gold_milli']=$s['gold_milli'];$r['iron']=$s['iron'];}unset($r);
  $personal=self::personal($uid,$board,$period,$rows);
  $end=(new \DateTimeImmutable($monthly?$period.'-01':$period,new \DateTimeZone('Asia/Manila')))->modify($monthly?'+1 month':'+7 days');
  $ads=$monthly?0:(int)(DB::one('SELECT COUNT(*) n FROM pe_rank_ad_funding_v2 WHERE period=? AND board=?',[$period,$board])['n']??0);
  $schedule=$settled?($frozen['prize_schedule']??array_map(static fn($r)=>['rank'=>$r['rank'],'base_gold_milli'=>$r['base_gold_milli'],'bonus_gold_milli'=>$r['bonus_gold_milli'],'total_gold_milli'=>$r['gold_milli']],$rows)):RankPrizeService::schedule($fixed,$bonus,count($rows));
  if($ironSplit)foreach($schedule as &$p){$s=self::splitPrize((int)($p['total_gold_milli']??0));$p['pay_gold_milli']=$s['gold_milli'];$p['iron']=$s['iron'];}unset($p);
  return ['board'=>$board,'period'=>$period,'rows'=>$rows,'personal'=>$personal,'qualifying_rounds'=>(int)$personal['rounds'],'required'=>$monthly?50:10,
   'pool_nano'=>$budget,'base_nano'=>$base,'bonus_nano'=>$bonus,'fixed_prizes'=>$hasFixed?$fixed:[],'fixed_funded'=>$settled?$hasFixed:(bool)$fixedFunded,'prize_schedule'=>$schedule,'confirmed_ads'=>$ads,'ad_nano'=>$adNano??0,'ad_rates'=>$monthly?null:RankPrizeService::adRates(),'iron_split'=>$ironSplit,
   'status'=>$settled?'settled':($end->getTimestamp()<=time()?'closing':'estimate'),'ends_at'=>$end->format(DATE_ATOM),'timezone'=>'Asia/Manila','previous'=>$previous,'version'=>$period>=ArcadeRunService::config()['effective_week']?2:1,
   'ranking_ads'=>$monthly?null:AdService::rankingState($uid)+['pair'=>AdService::pairState($uid,'lounge','ranking:'.$board)]];
 }
 /** Board attribution belongs to the server-issued attempt, including direct ranking watches. */
 public static function attemptGame(string $id): ?string {
  $a=DB::one('SELECT a.ranking_game,a.chest_id,m.game FROM pe_ad_attempts_v2 a LEFT JOIN pe_arcade_ads m ON m.attempt_id=a.id WHERE a.id=?',[$id]);
  $game=$a['game']??$a['ranking_game']??null;
  if(!$game&&!empty($a['chest_id']))$game=DB::one('SELECT r.game FROM pe_chests c JOIN pe_game_runs r ON r.id=c.run_id WHERE c.id=?',[$a['chest_id']])['game']??null;
  return $game&&isset($GLOBALS['pald_config']['games'][$game])?$game:null;
 }
 /** Ad boost rules: each game's ad_score (≈ one top round of that game) and the global boost, from config/arcade.php. */
 public static function adRules(): array {$c=ArcadeRunService::config();$g=[];foreach($c['games'] as $k=>$x)$g[$k]=(int)($x['ad_score']??0);return ['global'=>(int)($c['ads']['global_score']??1000),'games'=>$g,'star_ads'=>(int)($c['ads']['star_ads']??10)];}
 /** A confirmed ad adds ranking score exactly once (keyed by the ad attempt): the game it was watched for gets that game's
  *  ad_score on its weekly board, and the global board gets the global boost. Tool ads take the run's game, chest bonus ads
  *  the chest's game, energy ads the game page they were started from; Watch Lounge ads boost global only. */
 public static function creditAd(string $attemptId): ?array {
  $a=DB::one('SELECT a.id,a.user_id,a.placement,a.chest_id,a.status,m.game FROM pe_ad_attempts_v2 a LEFT JOIN pe_arcade_ads m ON m.attempt_id=a.id WHERE a.id=?',[$attemptId]);
  if(!$a||$a['status']!=='credited')return null;
  $game=self::attemptGame($attemptId);
  $rules=self::adRules();if($game!==null&&!isset($rules['games'][$game]))$game=null;
  $new=DB::run('INSERT IGNORE INTO pe_ad_scores(attempt_id,user_id,week,game,placement,board_score,global_score,created_at) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$a['id'],(int)$a['user_id'],peWeekMonday(),$game,(string)$a['placement'],$game!==null?$rules['games'][$game]:0,$rules['global']]);
  if($new->rowCount()===1&&self::adStar((int)$a['user_id']))DB::run('UPDATE pe_ad_scores SET star=1 WHERE attempt_id=?',[$a['id']]);
  return self::adCredit($attemptId);
 }
 /** The credit view of one ad; 'star' marks the ad that completed the day's league star. */
 public static function adCredit(string $attemptId): ?array {$r=DB::one('SELECT game,board_score,global_score,star FROM pe_ad_scores WHERE attempt_id=?',[$attemptId]);return $r?['game'=>$r['game'],'score'=>(int)$r['board_score'],'global'=>(int)$r['global_score'],'star'=>(bool)$r['star']]:null;}
 /** League edge for ad watchers: the star_ads-th confirmed ad of a Manila day adds +1 league star (once per day, idempotent). */
 public static function adStar(int $uid): bool {$need=self::adRules()['star_ads'];if($need<1)return false;
  $n=(int)DB::one('SELECT COUNT(*) n FROM pe_ad_scores WHERE user_id=? AND created_at>=?',[$uid,self::manilaDayStart(gmdate('Y-m-d H:i:s'))])['n'];
  if($n<$need||!ProgressionService::event($uid,'ad-star:'.$uid.':'.peToday(),'star',1))return false;
  ProgressionService::advance($uid);ProductService::notify($uid,'+1 league star from ads',$need.' ads today added a league star.');return true;}
 /** UTC start of the Manila day that contains a UTC timestamp. */
 private static function manilaDayStart(string $utc): string {$m=(new \DateTimeImmutable($utc,new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Asia/Manila'));return $m->setTime(0,0)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');}
 /** This week's ad boosts for one player (game pages, results and rankings show them). */
 public static function adBoost(int $uid,?string $week=null): array {$week??=peWeekMonday();$games=[];$global=0;$ads=0;foreach(DB::all('SELECT game,SUM(board_score) pts,SUM(global_score) g,COUNT(*) n FROM pe_ad_scores WHERE user_id=? AND week=? GROUP BY game',[$uid,$week]) as $r){$global+=(int)$r['g'];$ads+=(int)$r['n'];if($r['game']!==null)$games[$r['game']]=(int)$r['pts'];}return ['week'=>$week,'ads'=>$ads,'global'=>$global,'games'=>$games,'rules'=>self::adRules()];}
 /* ---------- operator base prizes (2026-10-19) — one management for every board ----------
  * Gold per board per period (each game and Global weekly, League monthly), set in Dashboard › Pald Earn › Rankings ›
  * Prize pools. At settlement it is moved from cleared operating funds into that period's prize bucket, added to the
  * board's ad-funded pool and split 30% for the top three / 70% for remaining paid ranks.
  * Sparse boards raise the top share to keep each top-three reward above later ranks. Boards without players use nothing; short funds scale bases down. */
 public static function baseConfig(): array {$c=(array)(ProductService::setting('rank_base',[])?:[]);$games=[];foreach(array_keys($GLOBALS['pald_config']['games']) as $g)$games[$g]=max(0,(int)($c['games'][$g]??0));return ['global'=>max(0,(int)($c['global']??0)),'league'=>max(0,(int)($c['league']??0)),'games'=>$games];}
 private static function baseOf(array $c,string $board): int {return $board==='global'?$c['global']:($board==='league'?$c['league']:(int)($c['games'][$board]??0));}
 private static function operating(): int {return max(0,(int)(DB::one("SELECT available FROM pe_budgets WHERE bucket='operating'")['available']??0));}
 /** Nano per paying board; every base scaled down evenly when operating funds cannot cover them all. */
 public static function basePools(array $boards): array {$c=self::baseConfig();$want=[];foreach($boards as $b){$g=self::baseOf($c,(string)$b);if($g>0)$want[$b]=$g*LedgerService::VALUE['gold'];}$need=array_sum($want);if(!$need)return [];$have=self::operating();if($have>=$need)return $want;$out=[];foreach($want as $b=>$n)$out[$b]=$have>0?DB::mulDiv($n,$have,$need):0;return $out;}
 /** The live estimate for one board: shown only as far as operating funds cover every configured base of its kind. */
 public static function baseEstimate(string $board): int {$c=self::baseConfig();$g=self::baseOf($c,$board);if($g<=0)return 0;$need=($board==='league'?$c['league']:$c['global']+array_sum($c['games']))*LedgerService::VALUE['gold'];$n=$g*LedgerService::VALUE['gold'];$have=self::operating();return $have>=$need?$n:($have>0?DB::mulDiv($n,$have,$need):0);}
 public static function saveBase(array $in,string $actor,string $reason): array {
  $milli=static function($v):int{if($v===null||trim((string)$v)==='')return -1;if(!is_numeric($v)||(float)$v<0||(float)$v>1000000000)throw new \DomainException('Enter Gold from 0 to 1,000,000,000.');return (int)round((float)$v*1000);};
  $c=self::baseConfig();$all=$milli($in['all_games']??null);
  foreach(array_keys($c['games']) as $g){$v=$milli($in['game_'.$g]??null);$c['games'][$g]=$all>=0?$all:($v>=0?$v:$c['games'][$g]);}
  foreach(['global','league'] as $b){$v=$milli($in[$b]??null);if($v>=0)$c[$b]=$v;}
  ProductService::set('rank_base',$c,$actor,$reason);DB::run("DELETE FROM pe_cache_v2 WHERE k LIKE 'prize:%'");return ['saved'=>true]+$c;}
 /** Dashboard preview: every board now — players, its base, what is funded, the pool and #1's prize if it closed now. */
 public static function basePreview(): array {$c=self::baseConfig();$out=[];
  foreach(array_merge(['global'],array_keys($GLOBALS['pald_config']['games']),['league']) as $b){$v=self::view(0,$b);$n=count($v['rows']);$first=$v['fixed_funded']?(int)($v['prize_schedule'][0]['total_gold_milli']??0):(self::shares(intdiv((int)$v['pool_nano'],100),$n)[0]??0);
   $out[]=['board'=>$b,'name'=>$b==='global'?'Global':($b==='league'?'League (monthly)':(string)($GLOBALS['pald_config']['games'][$b]['name']??$b)),'players'=>$n,'base_gold_milli'=>self::baseOf($c,$b),'base_funded_nano'=>(int)$v['base_nano'],'pool_nano'=>(int)$v['pool_nano'],'first_gold_milli'=>$first];}
  $weekly=($c['global']+array_sum($c['games']))*LedgerService::VALUE['gold'];$monthly=$c['league']*LedgerService::VALUE['gold'];
  return ['boards'=>$out,'operating_nano'=>self::operating(),'weekly_need_nano'=>$weekly,'monthly_need_nano'=>$monthly,'config'=>$c];}
 public static function settle(string $kind,string $period): array {
  if($kind==='weekly'&&preg_match('/^20[0-9]{2}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/D',$period)){
   $week=new \DateTimeImmutable($period,new \DateTimeZone('Asia/Manila'));
   if($week->format('Y-m-d')===$period&&$week->format('N')==='1'&&time()>=$week->modify('+7 days')->getTimestamp())ObsidianService::settleRankingPeriod($period);
  }
  $result=DB::tx(function()use($kind,$period){
   if(!in_array($kind,['weekly','monthly'],true)||!preg_match($kind==='monthly'?'/^20[0-9]{2}-(0[1-9]|1[0-2])$/D':'/^20[0-9]{2}-(0[1-9]|1[0-2])-(0[1-9]|[12][0-9]|3[01])$/D',$period))throw new \DomainException('Enter a valid competition period.');
   $monthly=$kind==='monthly';$start=new \DateTimeImmutable($monthly?$period.'-01':$period,new \DateTimeZone('Asia/Manila'));
   if($start->format($monthly?'Y-m':'Y-m-d')!==$period||(!$monthly&&$start->format('N')!=='1'))throw new \DomainException('Weekly periods start on Monday; enter a real calendar date.');
   $end=$start->modify($monthly?'+1 month':'+7 days');
   if(time()<$end->getTimestamp())throw new \DomainException('Period is still open.');
   $id=$kind.':'.$period;$utc=new \DateTimeZone('UTC');
   DB::run('INSERT INTO pe_periods_v2(id,kind,starts_at,ends_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$id,$kind,$start->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s')]);
   $p=DB::one('SELECT * FROM pe_periods_v2 WHERE id=? FOR UPDATE',[$id]);
   if($p['state']==='settled')return ['already_settled'=>true];
   $kindBucket=$monthly?'league':'weekly';
   if($p['state']==='frozen'){
    $boards=json_decode((string)$p['snapshot'],true);
    if(!is_array($boards))throw new \LogicException('The frozen ranking result is invalid.');
    $bucket=BudgetService::bucket($kindBucket,$period);
   }else{
$fund=BudgetService::freeze($kindBucket,$period);$bucket=$fund['bucket'];$total=(int)$fund['available'];$boards=[];
  // A paused game's board pays nothing (owner, 2026-11-14): it takes no share of the pool, gets no base prize, and a
  // pre-funded plan of its board goes back to operating funds unused (no rows → nothing used).
  $paused=(array)ProductService::setting('disabled_games',[]);
  if($monthly)$boards['league']=['pool'=>$total,'rows'=>self::rows('league',$period)];else{$boards['global']=['pool'=>intdiv($total*40,100),'rows'=>self::rows('global',$period)];$games=[];foreach(array_keys($GLOBALS['pald_config']['games']) as $g){if(in_array($g,$paused,true))continue;$rows=self::rows($g,$period);if($rows)$games[$g]=$rows;}$shares=self::divide($total-intdiv($total*40,100),array_fill(0,count($games),1));foreach(array_keys($games) as $i=>$g)$boards[$g]=['pool'=>$shares[$i],'rows'=>$games[$g]];}
  // Operator base prizes (Dashboard › Rankings › Prize pools): only boards with players use theirs; short operating funds
  // scale every base down evenly. Locked first, so two settlements can never spend the same operating funds.
  DB::run("INSERT INTO pe_budgets(bucket) VALUES('operating') ON DUPLICATE KEY UPDATE bucket=bucket");DB::one("SELECT available FROM pe_budgets WHERE bucket='operating' FOR UPDATE");
  $base=self::basePools(array_keys(array_filter($boards,fn($b,$name)=>count($b['rows'])>0&&!RankPrizeService::plan((string)$name,$period),ARRAY_FILTER_USE_BOTH)));$baseTotal=array_sum($base);
  if($baseTotal>0){DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='operating'",[$baseTotal]);DB::run('UPDATE pe_budgets SET available=available+? WHERE bucket=?',[$baseTotal,$bucket]);foreach($base as $b=>$n){$boards[$b]['pool']+=$n;$boards[$b]['base']=$n;}}
  foreach(DB::all('SELECT board FROM pe_rank_prizes_v2 WHERE kind=? AND period=?',[$kind,$period]) as $plan)if(!isset($boards[$plan['board']]))$boards[$plan['board']]=['pool'=>0,'rows'=>in_array($plan['board'],$paused,true)?[]:self::rows($plan['board'],$period)];
  if(!$monthly)foreach(array_merge(['global'],array_keys($GLOBALS['pald_config']['games'])) as $name)if(!isset($boards[$name])&&RankPrizeService::balance(RankPrizeService::adBucket($period,$name)))$boards[$name]=['pool'=>0,'rows'=>in_array($name,$paused,true)?[]:self::rows($name,$period)];
  RankPrizeService::settle($kind,$period,$boards,$bucket);
  // Freeze each user's final rank and exact reward before crediting any balances — and whether the board pays half in
  // Iron, so a resumed payment always pays exactly what was frozen.
  foreach($boards as $boardName=>&$b){
   $b['iron_split']=$kind==='weekly'&&self::ironSplitApplies((string)$boardName,$period);
   foreach($b['rows'] as $i=>&$row){
    $prize=$b['prize_schedule'][$i];$row['rank']=$i+1;
    $row['gold_milli']=(int)$prize['total_gold_milli'];$row['base_gold_milli']=(int)$prize['base_gold_milli'];$row['bonus_gold_milli']=(int)$prize['bonus_gold_milli'];
   }unset($row);
   if($b['rows']&&array_sum(array_column($b['rows'],'gold_milli'))!==intdiv((int)$b['pool'],100))throw new \LogicException('The final ranking rewards do not match their funded pool.');
  }unset($b);
  
    DB::run("UPDATE pe_periods_v2 SET state='frozen',snapshot=? WHERE id=?",[DB::json($boards),$id]);
   }
   if(!$monthly)foreach($boards as $board=>$boardRows)if(count($boardRows['rows'])>=10)DB::run('INSERT IGNORE INTO pe_board_winners_v2(period_id,board,user_id,eligible_count,frozen_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$id,$board,(int)$boardRows['rows'][0]['user_id'],count($boardRows['rows'])]);
   $paid=self::payFrozenBoards($id,$boards,$bucket);
   BudgetService::carry($kindBucket,$period);
   DB::run("UPDATE pe_periods_v2 SET state='settled',settled_at=UTC_TIMESTAMP() WHERE id=?",[$id]);
   return ['awards'=>$paid['awards'],'settled'=>true,'notices'=>$paid['notices'],'boards'=>$boards];
  });
  // A failed notification or team side task must never roll back global/game prize credits.
  foreach($result['notices']??[] as $n){try{ProductService::notify($n['uid'],'Your ranking reward arrived','You placed #'.$n['rank'].' in '.$n['board'].'. Your reward is in your balance.');}catch(\Throwable $e){error_log('Pald ranking notice: '.$e->getMessage());}}
  if($kind==='weekly'){
   try{DB::tx(fn()=>self::settleTeams($period,$kind.':'.$period));}catch(\Throwable $e){$result['team_error']=$e->getMessage();error_log('Pald weekly team pool: '.$e->getMessage());}
   if(isset($result['boards'])){try{BotService::rankingResults($period,$result['boards']);}catch(\Throwable $e){error_log('Pald ranking results notice: '.$e->getMessage());}}
  }
  unset($result['notices'],$result['boards']);return $result;
 }

 /** Pay the saved schedule only; ledger business keys make interrupted retries safe. */
 public static function payFrozenBoards(string $id,array $boards,string $bucket): array {
  if(!DB::get()->inTransaction())throw new \LogicException('Ranking rewards require a transaction.');
  $out=['awards'=>0,'notices'=>[]];
  foreach($boards as $board=>$b)foreach($b['rows'] as $i=>$row){
   if(!array_key_exists('gold_milli',$row))throw new \LogicException('The frozen ranking reward is missing.');
   $gold=(int)$row['gold_milli'];if($gold<=0)continue;
   $uid=(int)$row['user_id'];$rank=(int)($row['rank']??$i+1);$key='award:'.$id.':'.$board.':'.$uid;
   // League: Blue. A Gold board frozen with the Iron split: half the value in Iron (splitAmounts); older periods: Gold only.
   $amounts=$board==='league'?['blue'=>$gold*10]:(!empty($b['iron_split'])?self::splitAmounts($gold):['gold'=>$gold]);
   $old=DB::one('SELECT user_id,data_json FROM pe_ledger WHERE business_key=?',[$key]);
   if($old){
    $saved=json_decode((string)$old['data_json'],true)['amounts']??[];
    if((int)$old['user_id']!==$uid||$saved!=$amounts)throw new \LogicException('The recorded ranking payment does not match its frozen prize.');
   }else{
    $offer=LedgerService::reserve($uid,'prize:'.$id,$gold*100,$bucket);
    if(!$offer)throw new \LogicException('Frozen prize fund unavailable');
    LedgerService::grant($offer,$uid,$key,'ranking_award',$amounts,['period_id'=>$id,'board'=>$board,'rank'=>$rank]);
    $out['awards']++;$out['notices'][]=['uid'=>$uid,'rank'=>$rank,'board'=>$board];
   }
   DB::run('INSERT INTO pe_awards_v2(period_id,board,user_id,rank_no,gold_milli) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE rank_no=VALUES(rank_no),gold_milli=VALUES(gold_milli)',[$id,$board,$uid,$rank,$gold]);
  }
  return $out;
 }
 public static function settleTeams(string $week,string $periodId): void {foreach(DB::all('SELECT team_id,roster_json FROM pe_team_locks WHERE week=?',[$week]) as $lock){$team=(int)$lock['team_id'];$bucket='team:'.$team.':'.$week;$b=DB::one('SELECT available FROM pe_budgets WHERE bucket=? FOR UPDATE',[$bucket]);if(!$b)continue;$eligible=[];foreach(json_decode($lock['roster_json'],true) as $uid){$runs=(int)DB::one('SELECT COUNT(*) n FROM pe_game_runs WHERE user_id=? AND week=? AND valid=1',[$uid,$week])['n'];$ads=(int)DB::one("SELECT COUNT(*) n FROM pe_ad_attempts_v2 WHERE user_id=? AND team_id=? AND week=? AND status='credited'",[$uid,$team,$week])['n'];if($runs>=10||$ads)$eligible[]=(int)$uid;}if(!$eligible)continue;$shares=self::divide(intdiv((int)$b['available'],100),array_fill(0,count($eligible),1));foreach($eligible as $i=>$uid){if(!$shares[$i]||DB::one('SELECT id FROM pe_ledger WHERE business_key=?',['team:'.$team.':'.$week.':'.$uid]))continue;$offer=LedgerService::reserve($uid,'team-award',$shares[$i]*100,$bucket);LedgerService::grant($offer,$uid,'team:'.$team.':'.$week.':'.$uid,'team_award',['gold'=>$shares[$i]]);ProductService::notify($uid,'Piggy Boink week settled','Your equal share is in your Gold balance.');}}}
}

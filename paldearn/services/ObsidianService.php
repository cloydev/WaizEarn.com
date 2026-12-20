<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * OBSIDIAN MINING (operator brief, 2026-11-12) — docs/OBSIDIAN_MINING.md has the full rules and the runbook.
 *
 * Units: 1 OBS = 10,000,000 units and 1 unit = 1 nano-USD (LedgerService::VALUE['obsidian'] = 1), so 100 OBS = US$1,
 * 1 Point → 800 units, 1 Gold (1,000 milli) → 80,000 units, 1 USDT micro-unit = 1,000 units. Integers everywhere.
 *
 * A base activation = one canonical watched ad (Monetag + AdsGram pair = ONE) → 300 s of mining. Completing a dedicated
 * AdsGram task is an additional activation requirement only when its block and callback secret are configured.
 * Its reward is reserved against the 'obs-mining' ledger before any ad is shown, frozen in its quote (ordinal, factor,
 * policy version) and paid when the session ends, along with one random 5–10 XP. No operator seed is required; the
 * base-mining master switch is retired. Earnings accrue on a server-owned
 * weighted curve: 300 per-second weights 700…1300 that sum to exactly 300,000 (150 complementary pairs, shuffled), so
 * the pace varies while the total is exact. Times are epoch ms on the database clock.
 *
 * Boost (×5 for 180 s, 3 a day): three canonical ads + three AdsGram tasks, prepared ONLY while mining runs. Its extra
 * is (multiplier − 1) × the exact base increments of its 180-second window, reserved from 'obs-boost' at activation;
 * that reservation may make the ad-funded bucket negative and never waits for an operator deposit.
 * The prospective reward is never sent to the client: the page shows real balances, real earnings and timers.
 */
final class ObsidianService {
 public const UNITS=10000000;            // per OBS
 public const SESSION_MS=300000;
 public const WEIGHT_TOTAL=300000;
 public const MICRO_UNITS=1000;          // units per USDT micro-unit
 public const QUOTE_MS=1800000;          // a fresh quote lives as long as an ad pair (30 min) …
 public const VERIFIED_MS=86400000;      // … and a day once any requirement is verified
 public const TASK_GRACE_MS=600000;      // a step's previous task block stays armed this long after "Open task" again
 public const CONVERT_SECONDS=300;
 /** Economy v4 (2026-12-08): one session's base — the players' 30 % of one canonical ad at 10,000 ads ≈ US$1. */
 public const V4_BASE_UNITS=30000;
 public const DEFAULTS=[
  'version'=>1,'enabled'=>1,'enabled_boost'=>1,'enabled_convert'=>1,'enabled_withdraw'=>1,
  'min_level'=>10,'daily_sessions'=>20,'full_sessions'=>10,'high_ads'=>30,'factor_bp'=>5000,
  'base_units'=>30000,'cooldown_seconds'=>180,'xp_min'=>5,'xp_max'=>10,
  'boost_multiplier'=>5,'boost_seconds'=>180,'boost_daily'=>3,'boost_ads'=>3,'boost_tasks'=>3,'boost_gap_seconds'=>60,
  'task_block_id'=>'task-60123','task_block_ids'=>['task-60123'],'task_gap_seconds'=>20,'ad_share_pct'=>100,
  'points_per_obs'=>12500,'gold_per_obs'=>125,'min_withdraw_units'=>100000000,
  'fee_mode'=>'unset','fee_value'=>0,'max_request_micro'=>20000000,'max_daily_micro'=>100000000,
  'card_up_to'=>100, // the home card's "UP TO" headline in whole OBS (owner, 2026-11-12; 100 = US$1 since Economy v4) — display only, never a promise per session
  // Auto-payout safety (owner, 2026-11-13: "avoid … bankrupt — we have autosend payment now"). Points/Gold → OBS →
  // USDT can run without a human, so: per-player limits, conversion speed limits, and a review gate that HOLDS a
  // payout for an operator instead of auto-sending it (first payout, large payout, new account).
  'user_daily_requests'=>1,'user_daily_micro'=>5000000,                      // 1 withdrawal and ≤ 5 USDT per player per day
  'convert_user_daily_units'=>500000000,'convert_all_daily_units'=>100000000000, // ≤ 50 OBS per player and ≤ 10,000 OBS for everyone per day
  // Owner, 2026-11-13 (second message): "Obsidian redeem should be approved automatically when the system sends the payout"
  // — no human review of normal payouts. These three operator-review switches start OFF (review_rev 2); the automatic
  // anomaly holds below (ledger integrity, shared or just-changed address, unusual hourly volume) stay on.
  'review_first_payout'=>0,'review_above_micro'=>0,'review_new_account_days'=>0,'review_rev'=>2,
  // Payout guard (owner, 2026-11-13: "protect our system wallet from hackers, bypassers and bugged balances"):
  // a new or changed payout address waits for review; an address already used by another account waits for review;
  // more than this much requested by everyone within an hour waits for review; auto_send=0 holds every payout.
  'address_cooldown_hours'=>24,'hold_shared_address'=>1,'hourly_all_micro'=>30000000,'auto_send'=>1,
  // Pay-by-hand methods (owner, 2026-11-14): GCash, Maya and PayPal for players on the PH server, at least ₱20 each.
  // An operator sends them by hand; the system wallet never does. Off = USDT on TON only.
  'enabled_ewallet'=>1,'ewallet_min_php'=>20,
  // After the daily sessions (owner, 2026-11-18: "after the 20 sessions of user the random obsidian mining is decrease"):
  // extra_sessions more a day, each a random extra_low…extra_high % of the base that halves every extra_step sessions
  // (0 = stop at daily_sessions). busy_guard scales every session by the busy-day rate of the combined ads of all apps
  // (Watch Value); value_cap keeps a session at most what its own ad (+ task) is worth to players.
  'extra_sessions'=>20,'extra_step'=>10,'extra_low_pct'=>20,'extra_high_pct'=>35,'busy_guard'=>1,'value_cap'=>1,
  // Player's own slowdown (owner, 2026-11-20: "when a user's watched ads in a day reach 10, the rest decrease and decrease —
  // only in the background"): after decay_free ads of the player's day each session is × 0.5^((ads − free) / half),
  // never below decay_floor %. Shown nowhere; the card still reads "up to".
  'user_decay'=>1,'decay_free'=>5,'decay_half'=>15,'decay_floor'=>5,
 ];
 /** Methods an operator pays by hand, offered to players on the PH server (2026-11-14). */
 public const EWALLETS=['GCash','Maya','PayPal'];

 // ------------------------------------------------------------------------------------------------ policy & clock
 private static ?array $policy=null;
 public static function policy(bool $fresh=false): array {
  if(self::$policy!==null&&!$fresh)return self::$policy;
  $raw=ProductService::setting('obsidian_mining',[]);$c=array_replace(self::DEFAULTS,is_array($raw)?$raw:[]);
  $int=static fn(string $k,int $lo,int $hi):int=>max($lo,min($hi,(int)$c[$k]));
  $p=['version'=>max(1,(int)$c['version'])];
  // Base mining is always open. The retired master switch left deployed users
  // staring at "Mining is getting ready" even though their own confirmed ads
  // fund their sessions. Keep reading the other feature switches as saved.
  $p['enabled']=1;
  foreach(['enabled_boost','enabled_convert','enabled_withdraw','enabled_ewallet'] as $k)$p[$k]=(int)!empty($c[$k]);
  $p+=['min_level'=>$int('min_level',1,50),'daily_sessions'=>$int('daily_sessions',1,200),'full_sessions'=>$int('full_sessions',0,200),
   'high_ads'=>$int('high_ads',1,10000),'factor_bp'=>$int('factor_bp',0,10000),'base_units'=>$int('base_units',0,100000000),
   'cooldown_seconds'=>$int('cooldown_seconds',0,3600),'xp_min'=>$int('xp_min',0,1000),'xp_max'=>$int('xp_max',0,1000),
   'boost_multiplier'=>$int('boost_multiplier',1,20),'boost_seconds'=>$int('boost_seconds',30,3600),'boost_daily'=>$int('boost_daily',0,20),
   'boost_ads'=>$int('boost_ads',1,10),'boost_tasks'=>$int('boost_tasks',1,10),'boost_gap_seconds'=>$int('boost_gap_seconds',0,3600),'task_gap_seconds'=>$int('task_gap_seconds',0,3600),
   'ad_share_pct'=>$int('ad_share_pct',0,100),'points_per_obs'=>$int('points_per_obs',1,100000000),'gold_per_obs'=>$int('gold_per_obs',1,100000000),
   'min_withdraw_units'=>$int('min_withdraw_units',self::MICRO_UNITS,PHP_INT_MAX),'fee_value'=>max(0,(int)$c['fee_value']),
   'max_request_micro'=>$int('max_request_micro',0,PHP_INT_MAX),'max_daily_micro'=>$int('max_daily_micro',0,PHP_INT_MAX),'card_up_to'=>$int('card_up_to',0,100000000),
   'user_daily_requests'=>$int('user_daily_requests',1,20),'user_daily_micro'=>$int('user_daily_micro',0,PHP_INT_MAX),
   'convert_user_daily_units'=>$int('convert_user_daily_units',0,PHP_INT_MAX),'convert_all_daily_units'=>$int('convert_all_daily_units',0,PHP_INT_MAX),
   'review_first_payout'=>(int)!empty($c['review_first_payout']),'review_above_micro'=>$int('review_above_micro',0,PHP_INT_MAX),'review_new_account_days'=>$int('review_new_account_days',0,365),
   'address_cooldown_hours'=>$int('address_cooldown_hours',0,720),'hold_shared_address'=>(int)!empty($c['hold_shared_address']),
   'hourly_all_micro'=>$int('hourly_all_micro',0,PHP_INT_MAX),'auto_send'=>(int)!empty($c['auto_send']),
   'ewallet_min_php'=>$int('ewallet_min_php',1,1000000),
   'extra_sessions'=>$int('extra_sessions',0,200),'extra_step'=>$int('extra_step',1,200),'extra_low_pct'=>$int('extra_low_pct',0,100),'extra_high_pct'=>$int('extra_high_pct',0,100),
   'busy_guard'=>(int)!empty($c['busy_guard']),'value_cap'=>(int)!empty($c['value_cap']),
   'user_decay'=>(int)!empty($c['user_decay']),'decay_free'=>$int('decay_free',0,500),'decay_half'=>$int('decay_half',1,1000),'decay_floor'=>$int('decay_floor',0,100)];
  if($p['extra_high_pct']<$p['extra_low_pct'])$p['extra_high_pct']=$p['extra_low_pct'];
  if($p['xp_max']<$p['xp_min'])$p['xp_max']=$p['xp_min'];
  // A policy saved before review_rev 2 kept the old human-review holds: they switch off once (owner, 2026-11-13); a
  // later save from the dashboard stores review_rev 2, so the operator can turn any of them back on.
  if(is_array($raw)&&$raw&&!array_key_exists('review_rev',$raw)){$p['review_first_payout']=0;$p['review_above_micro']=0;$p['review_new_account_days']=0;}
  $p['review_rev']=2;
  // Economy v4 (owner, 2026-12-08: "adjust aggressively … the mining … 1000 ads = $0.1"): a session is one canonical ad, so
  // its base is what players get of one ad — 10,000 ads ≈ $1 × 30 % = 30,000 units (US$0.00003; it was 1,000,000) — and
  // the value cap stays on. Applied once to a policy saved before econ_rev 4; a later dashboard save stores econ_rev 4 and
  // is kept as set.
  // The home card's "UP TO" headline follows (100 OBS = US$1, a week's base withdrawal limit) so it never shows a figure
  // nobody can reach.
  // The player's daily slowdown follows the apps' curve too: full rate for 5 ads, then half every 15 (it was 10 and 20).
  if(!is_array($raw)||!$raw||(int)($raw['econ_rev']??0)<4){$p['base_units']=min($p['base_units'],self::V4_BASE_UNITS);$p['value_cap']=1;$p['card_up_to']=min($p['card_up_to'],100);
   $p['user_decay']=1;$p['decay_free']=min($p['decay_free'],5);$p['decay_half']=max(1,min($p['decay_half'],15));}
  $p['econ_rev']=4;
  // AdsGram allows one Task block per app. Mining shares PaldEarn's active
  // block with partner tasks and Room Ranking; old settings still validate
  // their already-armed callbacks through the task log.
  $block=PartnerTaskService::activeBlock();
  $p['task_block_ids']=[$block];$p['task_block_id']=$block;
  $p['fee_mode']=in_array($c['fee_mode'],['unset','operator','fixed','percent'],true)?(string)$c['fee_mode']:'unset';
  return self::$policy=$p;
 }
 /** Operator settings: every save is a new policy version and applies to future quotes only. */
 public static function savePolicy(array $in,string $actor,string $reason): array {
  $old=self::policy(true);$new=$old;
  foreach(self::DEFAULTS as $k=>$d){if(in_array($k,['version','task_block_id','task_block_ids'],true)||!array_key_exists($k,$in)||$in[$k]==='')continue;$new[$k]=is_int($d)?(int)$in[$k]:(string)$in[$k];}
  $canonical=PartnerTaskService::activeBlock();
  $rawBlocks=$in['task_block_ids']??$in['task_block_id']??[$canonical];
  if(is_string($rawBlocks))$rawBlocks=preg_split('/[\s,]+/',trim($rawBlocks),-1,PREG_SPLIT_NO_EMPTY);
  $blocks=array_values(array_unique(array_filter(array_map('trim',(array)$rawBlocks),fn($b)=>$b!=='')));
  if(count($blocks)>1||($blocks&&$blocks[0]!==$canonical))throw new \DomainException('PaldEarn shares one AdsGram Task block across all features. Set the active block in Partner Task 1 settings: '.$canonical.'.');
  $new['task_block_ids']=[$canonical];$new['task_block_id']=$canonical;$new['version']=$old['version']+1;
  ProductService::set('obsidian_mining',$new,$actor,$reason);self::$policy=null;return self::policy(true);
 }
 /** Database-clock epoch milliseconds (never PHP's clock, never a session time zone). */
 public static function nowMs(): int {return (int)round((float)DB::one('SELECT UNIX_TIMESTAMP(NOW(3)) t')['t']*1000);}
 /** The Asia/Manila business day of an epoch-ms instant (UTC+8, no daylight saving). */
 public static function dayKey(int $ms): string {return gmdate('Y-m-d',intdiv($ms,1000)+28800);}
 public static function dayStartMs(string $day): int {return (strtotime($day.' 00:00:00 UTC')-28800)*1000;}

 // ------------------------------------------------------------------------------------------------ the earning curve
 private static array $wcache=[];
 /** 300 per-second weights (700…1300, Σ = 300,000) derived from a session's stored seed — never rerolled. */
 public static function weights(string $seed): array {
  if(isset(self::$wcache[$seed]))return self::$wcache[$seed];
  $ctr=0;$pool=[];
  $rand=static function(int $n)use($seed,&$ctr,&$pool):int{$lim=intdiv(0x100000000,$n)*$n;
   while(true){if(!$pool)$pool=array_values(unpack('N*',hash_hmac('sha256','w'.($ctr++),$seed,true)));$x=array_shift($pool);if($x<$lim)return $x%$n;}};
  $w=[];for($i=0;$i<150;$i++){$a=700+$rand(601);$w[]=$a;$w[]=2000-$a;}
  for($i=299;$i>0;$i--){$j=$rand($i+1);[$w[$i],$w[$j]]=[$w[$j],$w[$i]];}
  $prefix=[0];foreach($w as $i=>$v)$prefix[$i+1]=$prefix[$i]+$v;
  if(count(self::$wcache)>64)self::$wcache=[];
  return self::$wcache[$seed]=['w'=>$w,'p'=>$prefix];
 }
 /** Base units a session has earned by $ms: floor(base × weighted elapsed fraction); exact at the end. */
 public static function creditedAt(array $s,int $ms): int {
  $start=(int)$s['starts_ms'];$end=(int)$s['ends_ms'];$base=(int)$s['base_units'];
  if($ms<=$start)return 0;if($ms>=$end)return $base;
  $e=$ms-$start;$sec=intdiv($e,1000);$part=$e%1000;$c=self::weights((string)$s['seed']);
  $scaled=$c['p'][$sec]*1000+$c['w'][$sec]*$part;
  return intdiv($base*$scaled,self::WEIGHT_TOTAL*1000);
 }
 /** The base units earned across a player's sessions inside [$from,$to). */
 private static function baseWindow(array $sessions,int $from,int $to): int {
  $sum=0;foreach($sessions as $s){if((int)$s['ends_ms']<=$from||(int)$s['starts_ms']>=$to)continue;$sum+=self::creditedAt($s,$to)-self::creditedAt($s,$from);}return $sum;
 }
 private static function sessions(int $uid,int $since=0): array {return DB::all('SELECT * FROM pe_obs_sessions WHERE user_id=? AND ends_ms>? ORDER BY starts_ms',[$uid,$since]);}
 /** Extra units a boost has added by $ms: (multiplier − 1) × base increments in its window (exact at the end). */
 private static function boostExtraAt(array $b,array $sessions,int $ms): int {
  $to=min((int)$b['ends_ms'],$ms);if($to<=(int)$b['starts_ms'])return 0;
  if($to>=(int)$b['ends_ms'])return (int)$b['extra_units'];
  return min((int)$b['extra_units'],((int)$b['multiplier']-1)*self::baseWindow($sessions,(int)$b['starts_ms'],$to));
 }
 /** The running session (or null) and where the contiguous funded timeline ends. */
 private static function timeline(array $sessions,int $now): array {
  $running=null;$end=0;foreach($sessions as $s){if((int)$s['starts_ms']<=$now&&$now<(int)$s['ends_ms'])$running=$s;}
  if($running){$end=(int)$running['ends_ms'];foreach($sessions as $s)if((int)$s['starts_ms']===$end)$end=(int)$s['ends_ms'];
   // A queue is always contiguous (each session starts where the previous ends); follow the chain to its end.
   $more=true;while($more){$more=false;foreach($sessions as $s)if((int)$s['starts_ms']===$end){$end=(int)$s['ends_ms'];$more=true;}}}
  $last=0;foreach($sessions as $s)$last=max($last,(int)$s['ends_ms']);
  return ['running'=>$running,'chain_end'=>$end,'last_end'=>$last];
 }

 // ------------------------------------------------------------------------------------------------ counting
 /** Account-wide canonical watched ads today: a completed Monetag + AdsGram pair is ONE, a single game video is one. */
 public static function watchedToday(int $uid): int {
  $start=ProductService::dayStart();
  $single=(int)(DB::one("SELECT COUNT(*) n FROM pe_ad_attempts_v2 WHERE user_id=? AND status='credited' AND pair_id IS NULL AND created_at>=?",[$uid,$start])['n']??0);
  $pairs=(int)(DB::one("SELECT COUNT(*) n FROM pe_ad_pairs WHERE user_id=? AND status='complete' AND created_at>=?",[$uid,$start])['n']??0);
  return $single+$pairs;
 }
 private static function dayRow(int $uid,string $day,bool $lock=false): array {
  DB::run('INSERT INTO pe_obs_days(user_id,day,updated_at) VALUES(?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE user_id=user_id',[$uid,$day]);
  return DB::one('SELECT * FROM pe_obs_days WHERE user_id=? AND day=?'.($lock?' FOR UPDATE':''),[$uid,$day]);
 }
 private static function pendingQuote(int $uid,bool $lock=false): ?array {
  $q=DB::one("SELECT * FROM pe_obs_quotes WHERE user_id=? AND status='reserved' ORDER BY created_ms DESC LIMIT 1".($lock?' FOR UPDATE':''),[$uid]);return $q?:null;
 }
 private static function openTicket(int $uid,bool $lock=false): ?array {
  $t=DB::one("SELECT * FROM pe_obs_tickets WHERE user_id=? AND status IN ('preparing','ready') ORDER BY created_ms DESC LIMIT 1".($lock?' FOR UPDATE':''),[$uid]);return $t?:null;
 }
 private static function used(int $uid,string $day): int {return (int)(DB::one('SELECT COUNT(*) n FROM pe_obs_sessions WHERE user_id=? AND day=?',[$uid,$day])['n']??0);}
 /** Sessions a player may start in one Manila day: the daily sessions plus the decreasing extra ones (2026-11-18). */
 public static function maxSessions(array $p): int {return $p['daily_sessions']+$p['extra_sessions'];}
 /**
  * A session's share of base_units, in basis points (frozen in its quote).
  *  · sessions 1…daily_sessions: full, or factor_bp past full_sessions / past high_ads watched ads — as before;
  *  · after that (owner, 2026-11-18): a random extra_low…extra_high % of the base that halves every extra_step sessions,
  *    deterministic per player, day and session (a retried quote lands on the same number);
  *  · busy_guard: every session × the busy-day rate of the combined canonical ads of every app today (Watch Value tiers).
  */
 public static function sessionFactor(int $uid,string $day,int $ordinal,array $p): int {
  if($ordinal<=$p['daily_sessions']){$half=$ordinal>$p['full_sessions']||self::watchedToday($uid)+1>=$p['high_ads'];$f=$half?$p['factor_bp']:10000;}
  else{
   $block=intdiv($ordinal-$p['daily_sessions']-1,max(1,$p['extra_step']));$div=2**min($block,20);
   $lo=$p['extra_low_pct']/$div;$hi=$p['extra_high_pct']/$div;$h=(crc32('obs|'.$uid.'|'.$day.'|'.$ordinal)%10001)/10000;
   $f=(int)round(($lo+($hi-$lo)*$h)*100);
  }
  if($p['user_decay']){
   require_once dirname(__DIR__,2).'/shared/cash-v2.php';
   // The daily curve (owner, 2026-12-08): shared/cash-v2.php waizCashPlayerDecay — a new player's first week keeps more full-rate ads.
   $joined=(string)(DB::one('SELECT created_at FROM pe_users WHERE id=?',[$uid])['created_at']??'');
   $f=(int)floor($f*\waizCashPlayerDecay(self::watchedToday($uid),['decay_free'=>$p['decay_free'],'decay_half'=>$p['decay_half'],'decay_floor'=>$p['decay_floor']],$joined));
  }
  if($p['busy_guard']){
   require_once dirname(__DIR__,2).'/shared/global-ad-funding.php';
   $daily=\waizGlobalAdCountToday();if($daily!==null)$daily++;
   $f=(int)floor($f*\waizGlobalAdFundingRate($daily,BudgetService::watchValue()['global_tiers']??null));
  }
  return max(0,min(10000,$f));
 }
 /** The most one session may pay: what its own canonical ad is worth to players (Watch Value, users' share) — and its
  *  required AdsGram task counted as one more ad. Base 1,000,000 units stays inside it at $0.60–0.70 per 1,000 ads. */
 /** Economy v4 (owner, 2026-12-08): a session may pay at most what players get of its one ad — the Watch Value's player
  *  value (US$0.03 per 1,000 at 10,000 ads ≈ $1 × 30 % = 30,000 nano), never more than the arcade's old fixed value; a
  *  ready bonus task (its own paid ad) doubles it. */
 public static function sessionCap(): int {
  $cfg=max(0,(int)(ArcadeRunService::config()['ads']['value_per_ad_nano']??600000));
  $wv=(int)round(max(0.0,(float)(BudgetService::watchValue()['usd_per_1000']??0.03))*1000000);
  return min($cfg,$wv)*(self::taskReady()?2:1);
 }
 private static function eligible(array $profile,array $p): void {
  if(($profile['status']??'')!=='active')throw new \DomainException('Mining is paused for this account. Your balances stay available.');
  if((int)$profile['level']<$p['min_level'])throw new \DomainException('Mining unlocks at level '.$p['min_level'].'.');
 }
 private static function taskBlocks(): array {return self::policy()['task_block_ids']?:[];}
 private static function readyTaskBlocks(): array {return array_values(array_filter(self::taskBlocks(),fn($b)=>PartnerTaskService::secret($b)!==''));}
 private static function taskReady(): bool {return (bool)self::readyTaskBlocks()||IdentityService::demoContext();}
 /** A mining task is optional until its own AdsGram block and signed callback secret are ready. */
 private static function usableQuote(array $q): array {
  if(!self::taskReady()&&empty($q['task_done'])){
   // Do not strand a reserved activation if an operator removes or loses the task setup after the quote was made.
   DB::run("UPDATE pe_obs_quotes SET task_done=1 WHERE id=? AND status='reserved' AND task_done=0",[$q['id']]);
   $q['task_done']=1;
  }
  return $q;
 }

 // ------------------------------------------------------------------------------------------------ settlement
 /** Pay every finished session and boost of a player (inside the player's transaction). Idempotent. */
 private static function settle(int $uid,int $now): void {
  foreach(DB::all('SELECT * FROM pe_obs_sessions WHERE user_id=? AND settled_ms IS NULL AND ends_ms<=? ORDER BY starts_ms FOR UPDATE',[$uid,$now]) as $s){
   LedgerService::grant((string)$s['offer_id'],$uid,'obs-base:'.$s['id'],'obs_mining',['obsidian'=>(int)$s['base_units']],['session'=>$s['id']]);
   $p=self::policy();$xp=random_int($p['xp_min'],$p['xp_max']);
   if(ProgressionService::event($uid,'obs-xp:'.$s['id'],'xp',$xp))ProgressionService::advance($uid);
   else $xp=(int)(DB::one('SELECT amount FROM pe_progress_events WHERE business_key=?',['obs-xp:'.$s['id']])['amount']??$xp);
   $score=(int)($s['global_score']??0);if($score<3000||$score>5000)$score=random_int(3000,5000);
   $week=peWeekMonday(new \DateTimeImmutable(self::dayKey((int)$s['ends_ms']),new \DateTimeZone('Asia/Manila')));
   DB::run('UPDATE pe_obs_sessions SET credited_units=base_units,xp=?,global_score=?,global_score_week=?,settled_ms=? WHERE id=? AND settled_ms IS NULL',[$xp,$score,$week,$now,$s['id']]);
  }
  foreach(DB::all('SELECT * FROM pe_obs_boosts WHERE user_id=? AND settled_ms IS NULL AND ends_ms<=? FOR UPDATE',[$uid,$now]) as $b){
   LedgerService::grant((string)$b['offer_id'],$uid,'obs-boost:'.$b['id'],'obs_boost',['obsidian'=>(int)$b['extra_units']],['boost'=>$b['id']]);
   DB::run('UPDATE pe_obs_boosts SET settled_ms=? WHERE id=? AND settled_ms IS NULL',[$now,$b['id']]);
  }
  // An unverified quote past its life frees its slot and funding (verified work is honoured: it starts mining).
  foreach(DB::all("SELECT * FROM pe_obs_quotes WHERE user_id=? AND status='reserved' AND expires_ms<=? FOR UPDATE",[$uid,$now]) as $q){
   $q=self::usableQuote($q);
   if((int)$q['ad_done']&&(int)$q['task_done'])self::startSession($uid,$q,$now,true);
   else{LedgerService::release((string)$q['offer_id']);DB::run("UPDATE pe_obs_quotes SET status='expired' WHERE id=?",[$q['id']]);}
  }
 }
 /** Maintenance: settle everyone with something due, and move payouts. */
 public static function sweep(int $limit=200): array {
  $now=self::nowMs();$users=[];
  foreach(DB::all('SELECT DISTINCT user_id FROM pe_obs_sessions WHERE settled_ms IS NULL AND ends_ms<=? LIMIT '.(int)$limit,[$now]) as $r)$users[(int)$r['user_id']]=1;
  foreach(DB::all('SELECT DISTINCT user_id FROM pe_obs_boosts WHERE settled_ms IS NULL AND ends_ms<=? LIMIT '.(int)$limit,[$now]) as $r)$users[(int)$r['user_id']]=1;
  foreach(DB::all("SELECT DISTINCT user_id FROM pe_obs_quotes WHERE status='reserved' AND expires_ms<=? LIMIT ".(int)$limit,[$now]) as $r)$users[(int)$r['user_id']]=1;
  $n=0;foreach(array_keys($users) as $uid){try{DB::tx(function()use($uid){DB::profile($uid,true);self::settle($uid,self::nowMs());});$n++;}catch(\Throwable $e){error_log('Obsidian settle '.$uid.': '.$e->getMessage());}}
  DB::run("INSERT INTO pe_settings(k,v) VALUES('obs_sweep',?) ON DUPLICATE KEY UPDATE v=VALUES(v)",[(string)$now]);
  $payouts=[];try{$payouts=self::payoutWork();}catch(\Throwable $e){$payouts=['error'=>$e->getMessage()];}
  return ['settled_users'=>$n,'payouts'=>$payouts];
 }
 /** Finish overdue mining rows before a weekly ranking snapshot is frozen, so the final session scores are counted. */
 public static function settleRankingPeriod(string $week): void {
  $start=new \DateTimeImmutable($week.' 00:00:00',new \DateTimeZone('Asia/Manila'));
  if($start->format('Y-m-d')!==$week||$start->format('N')!=='1')throw new \DomainException('Weekly periods start on Monday.');
  $end=$start->modify('+7 days')->getTimestamp()*1000;$now=self::nowMs();if($now<$end)return;
  $users=DB::all('SELECT DISTINCT user_id FROM pe_obs_sessions WHERE settled_ms IS NULL AND ends_ms<=?',[$end]);
  foreach($users as $row){$uid=(int)$row['user_id'];DB::tx(function()use($uid){DB::profile($uid,true);self::settle($uid,self::nowMs());});}
 }

 // ------------------------------------------------------------------------------------------------ the page
 public static function state(int $uid): array {
  return DB::tx(function()use($uid){
   $profile=DB::profile($uid,true);$p=self::policy();$now=self::nowMs();self::settle($uid,$now);
   $day=self::dayKey($now);$d=self::dayRow($uid,$day);
   $sessions=self::sessions($uid,$now-3600000);$tl=self::timeline($sessions,$now);$running=$tl['running'];
   $boosts=DB::all('SELECT * FROM pe_obs_boosts WHERE user_id=? AND ends_ms>? ORDER BY starts_ms',[$uid,$now-3600000]);
   // Earned in the current run: base so far + boost extra so far (credited and still accruing), never a forecast.
   $runStart=0;if($running){$runStart=(int)$running['starts_ms'];$more=true;while($more){$more=false;foreach($sessions as $s)if((int)$s['ends_ms']===$runStart){$runStart=(int)$s['starts_ms'];$more=true;}}}
   $earnedAt=function(int $ms)use($sessions,$boosts,$runStart):int{if(!$runStart)return 0;$sum=0;
    foreach($sessions as $s)if((int)$s['starts_ms']>=$runStart)$sum+=self::creditedAt($s,$ms);
    foreach($boosts as $b)if((int)$b['starts_ms']>=$runStart)$sum+=self::boostExtraAt($b,$sessions,$ms);return $sum;};
   $earned=$running?$earnedAt($now):0;
   $pace=[];if($running){for($i=23;$i>=0;$i--){$t=$now-$i*5000;if($t<$runStart)continue;$pace[]=max(0,intdiv(($earnedAt($t)-$earnedAt(max($runStart,$t-5000)))*1000,5000));}}
   $pending=0;foreach($sessions as $s)if($s['settled_ms']===null)$pending+=self::creditedAt($s,$now);foreach($boosts as $b)if($b['settled_ms']===null)$pending+=self::boostExtraAt($b,$sessions,$now);
   $bal=LedgerService::balances($uid);$held=(int)(DB::one("SELECT COALESCE(SUM(units),0) n FROM pe_obs_payouts WHERE user_id=? AND status NOT IN ('paid','refunded','rejected')",[$uid])['n']??0);
   $q=self::pendingQuote($uid);if($q)$q=self::usableQuote($q);$t=self::openTicket($uid);$active=null;foreach($boosts as $b)if((int)$b['starts_ms']<=$now&&$now<(int)$b['ends_ms'])$active=$b;
   $cool=max(0,(int)$d['last_commit_ms']+$p['cooldown_seconds']*1000-$now);$used=self::used($uid,$day);
   $levelOk=(int)$profile['level']>=$p['min_level'];
   $tomorrow=self::dayStartMs(gmdate('Y-m-d',strtotime($day.' UTC')+86400));
   $view=[
    'now_ms'=>$now,'enabled'=>(bool)$p['enabled'],'level'=>(int)$profile['level'],'min_level'=>$p['min_level'],'level_ok'=>$levelOk,
    'balance'=>['available'=>(string)$bal['obsidian'],'pending'=>(string)$pending,'held'=>(string)$held],
    'mining'=>['running'=>(bool)$running,'ends_ms'=>$running?$tl['chain_end']:0,'earned'=>(string)$earned,'pace'=>$pace,
     'session_seconds'=>intdiv(self::SESSION_MS,1000),'xp_min'=>$p['xp_min'],'xp_max'=>$p['xp_max'],
     'global_score_target'=>$running?(int)$running['global_score']:0,'score_started_ms'=>$running?(int)$running['starts_ms']:0,
     'can_add'=>$levelOk&&$used+($q?1:0)<self::maxSessions($p),'day_complete'=>$used>=self::maxSessions($p),'reset_ms'=>$tomorrow,
     // Base sessions never wait for an operator seed. Verified mining-ad value is recorded as it arrives.
     'cooldown_ms'=>$cool,'funded'=>true,
     'task_ready'=>self::taskReady(),'task_required'=>self::taskReady(),'ads_ready'=>AdService::ready()||IdentityService::demoContext()],
    'quote'=>$q?self::quoteView($uid,$q):null,
    'boost'=>['enabled'=>(bool)$p['enabled_boost'],'multiplier'=>$p['boost_multiplier'],'seconds'=>$p['boost_seconds'],'daily'=>$p['boost_daily'],
     'remaining'=>max(0,$p['boost_daily']-(int)$d['boosts_used']),'need_ads'=>$p['boost_ads'],'need_tasks'=>$p['boost_tasks'],'gap_s'=>$p['boost_gap_seconds'],
     'unlocked'=>(bool)$running&&$levelOk&&$p['enabled_boost']&&self::taskReady(),'active'=>$active?['starts_ms'=>(int)$active['starts_ms'],'ends_ms'=>(int)$active['ends_ms']]:null,
     'ticket'=>$t?self::ticketView($uid,$t):null,'coverage_ms'=>$running?max(0,$tl['chain_end']-$now):0],
    'mining_now'=>(int)(DB::one('SELECT COUNT(DISTINCT user_id) n FROM pe_obs_sessions WHERE starts_ms<=? AND ends_ms>?',[$now,$now])['n']??0),
    'rates'=>['points_per_obs'=>$p['points_per_obs'],'gold_per_obs'=>$p['gold_per_obs'],'units'=>self::UNITS,'usd_per_100'=>1],
    // Earning terms for "How it works" only — the page and its action sheets never render a prospective Obsidian amount.
    'terms'=>['base_units'=>(string)$p['base_units'],'daily_minutes'=>intdiv($p['daily_sessions']*self::SESSION_MS,60000),'full_minutes'=>intdiv($p['full_sessions']*self::SESSION_MS,60000),
     'high_ads'=>$p['high_ads'],'factor_pct'=>intdiv($p['factor_bp'],100),'max_minutes'=>intdiv(self::maxSessions($p)*self::SESSION_MS,60000),
     'extra_low_pct'=>$p['extra_low_pct'],'extra_high_pct'=>$p['extra_high_pct'],'busy_guard'=>(bool)$p['busy_guard']],
   ];
   return $view;
  });
 }
 private static function quoteView(int $uid,array $q): array {
  $pair=AdService::pairState($uid,'obsidian','obs-base:'.$q['id']);
  $q=self::usableQuote($q);$required=self::taskReady();
  return ['id'=>$q['id'],'ad_done'=>(bool)$q['ad_done'],'task_done'=>(bool)$q['task_done'],'task_required'=>$required,'ready'=>(bool)($q['ad_done']&&(!$required||$q['task_done'])),
   'expires_ms'=>(int)$q['expires_ms'],'pair_half'=>$pair?['first_done'=>$pair['first_done'],'next'=>$pair['next_provider']]:null,
   'task_armed'=>(bool)DB::one('SELECT id FROM pe_obs_tasks WHERE ref_id=? AND credited_ms IS NULL LIMIT 1',[$q['id']])];
 }
 private static function ticketView(int $uid,array $t): array {
  $pair=AdService::pairState($uid,'obsidian','obs-boost:'.$t['id']);$p=self::policy();
  $gap=$p['boost_gap_seconds']*1000;$last=$gap>0?self::boostLast((string)$t['id']):['ad'=>0,'task'=>0];
  return ['id'=>$t['id'],'ads'=>(int)$t['ads_done'],'tasks'=>(int)$t['tasks_done'],
   // When the next boost video / task may start (server ms; 0 = now). The second video of an open pair never waits.
   'next_ad_ms'=>$last['ad']&&!$pair?$last['ad']+$gap:0,'next_task_ms'=>$last['task']?$last['task']+$gap:0,'prepared'=>min((int)$t['ads_done'],(int)$t['tasks_done'],intdiv($p['boost_seconds'],60)),
   'ready'=>$t['status']==='ready','pair_half'=>$pair?['first_done'=>$pair['first_done'],'next'=>$pair['next_provider']]:null];
 }

 // ------------------------------------------------------------------------------------------------ base activation
 /** Create (or resume) the player's activation: slot, ordinal, factor and the exact reward are reserved before any ad. */
 public static function quote(int $uid): array {
  return DB::tx(function()use($uid){
   $profile=DB::profile($uid,true);$p=self::policy();$now=self::nowMs();self::settle($uid,$now);
   self::eligible($profile,$p);
   if($q=self::pendingQuote($uid,true))return ['quote'=>self::quoteView($uid,self::usableQuote($q))];
   if(!AdService::ready()&&!IdentityService::demoContext())throw new \DomainException('Videos are not available right now. Please try again later.');
   $day=self::dayKey($now);$d=self::dayRow($uid,$day,true);
   $wait=(int)$d['last_commit_ms']+$p['cooldown_seconds']*1000-$now;
   if($wait>0)throw new \DomainException('You can add mining time in '.(int)ceil($wait/1000).' seconds.');
   $used=self::used($uid,$day);if($used>=self::maxSessions($p))throw new \DomainException('Mining time used for today. It resets at midnight (Manila).');
   $ordinal=$used+1;$factor=self::sessionFactor($uid,$day,$ordinal,$p);$units=intdiv($p['base_units']*$factor,10000);
   if($p['value_cap']&&$units>($cap=self::sessionCap())){$units=$cap;$factor=$p['base_units']>0?(int)floor($units*10000/$p['base_units']):0;}
   // Keep the published reward and its exact ledger reservation, but do not require an operator seed balance.
   // Confirmed mining-ad value accrues to this budget and pays down any temporary negative balance.
   $offer=LedgerService::reserve($uid,'obs-base',$units,'obs-mining',604800,true);
   if(!$offer)throw new \DomainException('Your mining activation could not be saved. Please try again.');
   $id=DB::id();
   $taskDone=self::taskReady()?0:1;
   DB::run("INSERT INTO pe_obs_quotes(id,user_id,day,ordinal,factor_bp,base_units,policy_version,offer_id,task_done,status,created_ms,expires_ms) VALUES(?,?,?,?,?,?,?,?,?,'reserved',?,?)",
    [$id,$uid,$day,$ordinal,$factor,$units,$p['version'],$offer,$taskDone,$now,$now+self::QUOTE_MS]);
   return ['quote'=>self::quoteView($uid,self::pendingQuote($uid))];
  });
 }
 /** The next video of a requirement (base quote or boost ticket): Monetag first, then AdsGram — one canonical ad. */
 public static function adAttempt(int $uid,string $purpose): array {
  if(!in_array($purpose,['base','boost'],true))throw new \DomainException('Unknown mining requirement.');
  return DB::tx(function()use($uid,$purpose){
   $profile=DB::profile($uid,true);$p=self::policy();$now=self::nowMs();self::settle($uid,$now);self::eligible($profile,$p);
   if($purpose==='boost'&&!self::taskReady())throw new \DomainException('Boost tasks are being set up. Please check back soon.');
   if(!AdService::ready()&&!IdentityService::demoContext())throw new \DomainException('Videos are not available right now.');
   if($purpose==='base'){$q=self::pendingQuote($uid,true);if(!$q)throw new \DomainException('Start a new activation first.');if((int)$q['ad_done'])throw new \DomainException('The watched ad for this activation is done.');$ref=(string)$q['id'];}
   else{$t=self::openTicket($uid,true);if(!$t||$t['status']!=='preparing')throw new \DomainException('Prepare a boost first.');self::requireRunning($uid,$now);
    if((int)$t['ads_done']>=$p['boost_ads'])throw new \DomainException('The boost ads are done.');$ref=(string)$t['id'];}
   $checkNew=$purpose==='boost'?function()use($t,$p,$now){self::boostGap($t,'ad',$p,$now);}:function(){};
   return AdService::pairAttempt($uid,'obsidian','obs-'.$purpose.':'.$ref,$checkNew,function(int $seq,string $pair)use($uid,$purpose,$ref){
    $offer=LedgerService::reserve($uid,'obs-ad',0);if(!$offer)throw new \DomainException('This video is unavailable. Please try again.');
    $id=DB::id();
    DB::run('INSERT INTO pe_ad_attempts_v2(id,user_id,placement,team_id,week,offer_id,created_at) VALUES(?,?,?,NULL,?,?,UTC_TIMESTAMP())',[$id,$uid,'obsidian',peWeekMonday(),$offer]);
    DB::run('INSERT INTO pe_obs_ads(attempt_id,user_id,purpose,ref_id,pair_id) VALUES(?,?,?,?,?)',[$id,$uid,$purpose,$ref,$pair]);
    return $id;});
  });
 }
 /** AdService::credit hands a confirmed mining video here (player's transaction). Value → the mining/boost fund;
  *  a completed pair counts once toward its requirement — even if it arrives after mining ended (no new claim). */
 public static function grantAd(array $a,int $estimate,bool $unit=true): array {
  $link=DB::one('SELECT * FROM pe_obs_ads WHERE attempt_id=? FOR UPDATE',[$a['id']]);if(!$link)return ['credited'=>false];
  if($link['credited_ms']!==null)return ['credited'=>true,'duplicate'=>true];
  $uid=(int)$a['user_id'];$now=self::nowMs();
  LedgerService::release((string)$a['offer_id']);
  DB::run("UPDATE pe_ad_attempts_v2 SET status='credited',estimate_nano=?,valued_at=UTC_TIMESTAMP() WHERE id=?",[$estimate,$a['id']]);
  $value=AdService::adValue($a);
  if((int)$a['recognized_nano']===0&&$value>0){
   // The video's value funds mining (base) or the boost reserve, past 50 ads a day less and less (Watch Value).
   $share=(int)floor(intdiv($value*self::policy()['ad_share_pct'],100)*BudgetService::fundingShare($a));
   BudgetService::add($link['purpose']==='boost'?'obs-boost':'obs-mining',$share);BudgetService::add('operating',$value-$share);BudgetService::add('receivable',$value);
   DB::run('UPDATE pe_ad_attempts_v2 SET recognized_nano=? WHERE id=?',[$value,$a['id']]);
  }
  DB::run('UPDATE pe_obs_ads SET credited_ms=? WHERE attempt_id=?',[$now,$a['id']]);
  if(!$unit)return ['credited'=>true,'pair'=>'half'];
  if(($link['requirement_kind']??'ad')==='task'){
   $pairKey=(string)($a['pair_id']?:$a['id']);
   if(DB::run('INSERT IGNORE INTO pe_obs_claims(claim_key,user_id,purpose,ref_id,kind,created_ms) VALUES(?,?,?,?,?,?)',['task-video:'.$pairKey,$uid,$link['purpose'],$link['ref_id'],'ad',$now])->rowCount())
    DB::run('INSERT INTO pe_daily_v2(user_id,day,ads) VALUES(?,?,1) ON DUPLICATE KEY UPDATE ads=ads+1',[$uid,peToday()]);
   $task=DB::one('SELECT * FROM pe_obs_tasks WHERE id=? AND user_id=? FOR UPDATE',[(int)$link['fallback_task_id'],$uid]);
   if(!$task||$task['credited_ms']!==null||$task['purpose']!==$link['purpose']||$task['ref_id']!==$link['ref_id'])return ['credited'=>true,'task_credited'=>false];
   $taskClaim='task-ad:'.$pairKey;
   if(DB::run('INSERT IGNORE INTO pe_obs_claims(claim_key,user_id,purpose,ref_id,kind,created_ms) VALUES(?,?,?,?,?,?)',[$taskClaim,$uid,$task['purpose'],$task['ref_id'],'task',$now])->rowCount()){
    DB::run('UPDATE pe_obs_tasks SET credited_ms=? WHERE id=? AND credited_ms IS NULL',[$now,$task['id']]);
    DB::run('INSERT INTO pe_daily_v2(user_id,day,partner_tasks) VALUES(?,?,1) ON DUPLICATE KEY UPDATE partner_tasks=partner_tasks+1',[$uid,peToday()]);
    if($task['purpose']==='base')DB::run("UPDATE pe_obs_quotes SET task_done=1,expires_ms=GREATEST(expires_ms,?) WHERE id=? AND status='reserved'",[$now+self::VERIFIED_MS,$task['ref_id']]);
    else self::ticketProgress((string)$task['ref_id'],'tasks_done',$now);
   }
   return ['credited'=>true,'task_credited'=>true];
  }
  $key='ad:'.((string)($a['pair_id']?:$a['id']));
  if(DB::run('INSERT IGNORE INTO pe_obs_claims(claim_key,user_id,purpose,ref_id,kind,created_ms) VALUES(?,?,?,?,?,?)',[$key,$uid,$link['purpose'],$link['ref_id'],'ad',$now])->rowCount()){
   DB::run('INSERT INTO pe_daily_v2(user_id,day,ads) VALUES(?,?,1) ON DUPLICATE KEY UPDATE ads=ads+1',[$uid,peToday()]);
   if($link['purpose']==='base'){DB::run("UPDATE pe_obs_quotes SET ad_done=1,expires_ms=GREATEST(expires_ms,?) WHERE id=? AND status='reserved'",[$now+self::VERIFIED_MS,$link['ref_id']]);}
   else self::ticketProgress((string)$link['ref_id'],'ads_done',$now);
  }
  return ['credited'=>true];
 }
 /** When a boost ticket's last video and last task were counted (server ms; 0 = none yet). */
 private static function boostLast(string $ticket): array {
  $o=['ad'=>0,'task'=>0];
  foreach(DB::all("SELECT kind,MAX(created_ms) m FROM pe_obs_claims WHERE ref_id=? AND purpose='boost' GROUP BY kind",[$ticket]) as $r)if(isset($o[$r['kind']]))$o[$r['kind']]=(int)$r['m'];
  return $o;
 }
 /** The boost's break between its steps (owner, 2026-11-14: "each watched ad has a 1-minute cooldown, also each task"):
  *  the next boost video — and the next boost task — starts only boost_gap_seconds after the previous one was counted. */
 private static function boostGap(array $t,string $kind,array $p,int $now): void {
  $gap=$p['boost_gap_seconds']*1000;if($gap<=0)return;
  $last=self::boostLast((string)$t['id'])[$kind];$wait=$last>0?$last+$gap-$now:0;
  if($wait>0)throw new \DomainException('BOOST_WAIT: '.($kind==='ad'?'The next boost video':'The next boost task').' unlocks in '.(int)ceil($wait/1000).' seconds.');
 }
 private static function ticketProgress(string $ticket,string $col,int $now): void {
  $p=self::policy();$cap=$col==='ads_done'?$p['boost_ads']:$p['boost_tasks'];
  DB::run("UPDATE pe_obs_tickets SET {$col}=LEAST(?,{$col}+1) WHERE id=? AND status='preparing'",[$cap,$ticket]);
  DB::run("UPDATE pe_obs_tickets SET status='ready',ready_ms=? WHERE id=? AND status='preparing' AND ads_done>=? AND tasks_done>=?",[$now,$ticket,$p['boost_ads'],$p['boost_tasks']]);
 }

 // ------------------------------------------------------------------------------------------------ AdsGram tasks
 public static function isTaskBlock(string $block): bool {
  if($block==='' )return false;if(in_array($block,self::taskBlocks(),true))return true;
  // Historical IDs stay callback-valid for idempotent AdsGram retries after the task was credited.
  return (bool)DB::one('SELECT id FROM pe_obs_tasks WHERE block_id=? LIMIT 1',[$block]);
 }
 /** Arm one mining task for the current quote or boost ticket before the <adsgram-task> card is shown. */
 public static function taskArm(int $uid,string $purpose,array $avoid=[]): array {
  if(!in_array($purpose,['base','boost'],true))throw new \DomainException('Unknown mining requirement.');
  $avoid=PartnerTaskService::cleanBlocks($avoid);
  return DB::tx(function()use($uid,$purpose,$avoid){
   $profile=DB::profile($uid,true);$p=self::policy();$now=self::nowMs();self::settle($uid,$now);self::eligible($profile,$p);
   if($purpose==='boost'&&!self::taskReady())throw new \DomainException('Boost tasks are being set up. Please check back soon.');
   if($purpose==='base'){$q=self::pendingQuote($uid,true);if(!$q)throw new \DomainException('Start a new activation first.');$q=self::usableQuote($q);if((int)$q['task_done'])throw new \DomainException('The task for this activation is done.');$ref=(string)$q['id'];}
   else{$t=self::openTicket($uid,true);if(!$t||$t['status']!=='preparing')throw new \DomainException('Prepare a boost first.');self::requireRunning($uid,$now);
    if((int)$t['tasks_done']>=$p['boost_tasks'])throw new \DomainException('The boost tasks are done.');self::boostGap($t,'task',$p,$now);$ref=(string)$t['id'];}
   $pool=self::readyTaskBlocks();if(!$pool&&IdentityService::demoContext())$pool=['task-demo'];
   if(!$pool)throw new \DomainException('Mining AdsGram tasks are not configured yet.');
   // AdsGram refreshes a block at most every 2 minutes and may return its cached "done" (2026-11-18). The page names
   // blocks it would see as done ($avoid); use another ready block when possible. If none is fresh, the card offers a
   // rewarded-video fallback instead of showing a provider-wide countdown on this task button.
   $own=$pool;$lend=IdentityService::demoContext()?[]:PartnerTaskService::readyBlocks();
   if($avoid){$pick=array_values(array_diff($own,$avoid));if(!$pick)$pick=array_values(array_diff($lend,$avoid));if($pick)$pool=$pick;}
   // AdsGram's Reward URL identifies the Telegram user and block, but not this
   // mining step. The most recently requested step must own the selected block;
   // otherwise a click on the base task can silently open an older boost task.
   $active=DB::all("SELECT x.id,x.block_id,x.purpose,x.ref_id,x.armed_ms
     FROM pe_obs_tasks x
     LEFT JOIN pe_obs_quotes q ON x.purpose='base' AND q.id=x.ref_id AND q.user_id=x.user_id
     LEFT JOIN pe_obs_tickets t ON x.purpose='boost' AND t.id=x.ref_id AND t.user_id=x.user_id
     WHERE x.user_id=? AND x.credited_ms IS NULL AND x.armed_ms>=?
       AND ((x.purpose='base' AND q.status='reserved' AND q.expires_ms>? AND q.task_done=0)
         OR (x.purpose='boost' AND t.status='preparing' AND t.tasks_done<?))
     ORDER BY x.armed_ms ASC,x.id ASC FOR UPDATE",[$uid,$now-86400000,$now,$p['boost_tasks']]);
   $openAny=DB::one('SELECT id,block_id FROM pe_obs_tasks WHERE user_id=? AND purpose=? AND ref_id=? AND credited_ms IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE',[$uid,$purpose,$ref]);
   $openId=(int)($openAny['id']??0);$openBlock=(string)($openAny['block_id']??'');
   // Reuse this exact task when possible. Otherwise use a free block; if all
   // blocks are occupied, take the block with the oldest open reservation.
   // In either case this click becomes the block's sole armed owner, so a task
   // abandoned by the player cannot block the task they chose now.
   $block='';$same=0;
   if($openId&&in_array($openBlock,$pool,true)){$block=$openBlock;$same=$openId;}
   else{
    $busy=[];foreach($active as $row){$b=(string)$row['block_id'];if($b!=='')$busy[$b]=true;}
    $free=array_values(array_filter($pool,fn($b)=>!isset($busy[$b])));
    if($free){$cursor=(int)(DB::one('SELECT COUNT(*) n FROM pe_obs_tasks WHERE user_id=?',[$uid])['n']??0);$block=$free[$cursor%count($free)];}
    else{
     foreach($active as $row)if(in_array((string)$row['block_id'],$pool,true)){$block=(string)$row['block_id'];break;}
     if($block===''){$cursor=(int)(DB::one('SELECT COUNT(*) n FROM pe_obs_tasks WHERE user_id=?',[$uid])['n']??0);$block=$pool[$cursor%count($pool)];}
    }
    if($openId&&$openBlock===$block)$same=$openId;
   }
   // The callback has no task/ref token, so disarm any older owner before the
   // client opens AdsGram. Unfinished work is not credited; the selected step
   // is the only one a callback for this user/block can now complete.
   DB::run('UPDATE pe_obs_tasks SET armed_ms=0 WHERE user_id=? AND block_id=? AND credited_ms IS NULL AND id<>?',[$uid,$block,$same]);
   // 2026-11-18: tapping "Open task" again while AdsGram is still confirming must never lose that work. This step's
   // other blocks armed in the last TASK_GRACE_MS stay armed — a late callback for them can only credit THIS same step
   // (once per task); older arms of the step are released as before.
   DB::run('UPDATE pe_obs_tasks SET armed_ms=0 WHERE user_id=? AND purpose=? AND ref_id=? AND credited_ms IS NULL AND id<>? AND armed_ms<?',[$uid,$purpose,$ref,$same,$now-self::TASK_GRACE_MS]);
   if($same)DB::run('UPDATE pe_obs_tasks SET armed_ms=?,day=? WHERE id=?',[$now,self::dayKey($now),$same]);
   else DB::run('INSERT INTO pe_obs_tasks(user_id,block_id,purpose,ref_id,day,armed_ms) VALUES(?,?,?,?,?,?)',[$uid,$block,$purpose,$ref,self::dayKey($now),$now]);
   return ['block_id'=>$block,'sdk_url'=>'https://'.'sad.adsgram.ai/js/sad.min.js','demo'=>IdentityService::demoContext(),
    'ref'=>$ref,'purpose'=>$purpose,'resumed'=>(bool)$same,'pool'=>array_values(array_unique(array_merge($own,$lend)))];
  });
 }
 /** Issue a verified rewarded-ad attempt tied to the exact mining task currently armed for this quote or boost. */
 public static function taskAdAttempt(int $uid,string $purpose): array {
  if(!in_array($purpose,['base','boost'],true))throw new \DomainException('Unknown mining requirement.');
  return DB::tx(function()use($uid,$purpose){
   $profile=DB::profile($uid,true);$p=self::policy();$now=self::nowMs();self::settle($uid,$now);self::eligible($profile,$p);
   if(!self::taskReady())throw new \DomainException('Mining tasks are unavailable right now.');
   if(!AdService::ready()&&!IdentityService::demoContext())throw new \DomainException('Rewarded ads are unavailable right now.');
   if($purpose==='base'){$q=self::pendingQuote($uid,true);if(!$q)throw new \DomainException('Start a new activation first.');$q=self::usableQuote($q);if((int)$q['task_done'])throw new \DomainException('The task for this activation is done.');$ref=(string)$q['id'];}
   else{$t=self::openTicket($uid,true);if(!$t||$t['status']!=='preparing')throw new \DomainException('Prepare a boost first.');self::requireRunning($uid,$now);
    if((int)$t['tasks_done']>=$p['boost_tasks'])throw new \DomainException('The boost tasks are done.');self::boostGap($t,'task',$p,$now);$ref=(string)$t['id'];}
   $task=DB::one('SELECT id FROM pe_obs_tasks WHERE user_id=? AND purpose=? AND ref_id=? AND credited_ms IS NULL AND armed_ms>=? ORDER BY armed_ms DESC,id DESC LIMIT 1 FOR UPDATE',[$uid,$purpose,$ref,$now-86400000]);
   if(!$task)throw new \DomainException('Open the AdsGram task again before watching a rewarded ad.');
   $taskId=(int)$task['id'];
   return AdService::pairAttempt($uid,'obsidian','obs-task:'.$purpose.':'.$ref,static function(){},function(int $seq,string $pair)use($uid,$purpose,$ref,$taskId){
    $offer=LedgerService::reserve($uid,'obs-ad',0);if(!$offer)throw new \DomainException('This video is unavailable. Please try again.');
    $id=DB::id();
    DB::run('INSERT INTO pe_ad_attempts_v2(id,user_id,placement,team_id,week,offer_id,created_at) VALUES(?,?,?,NULL,?,?,UTC_TIMESTAMP())',[$id,$uid,'obsidian',peWeekMonday(),$offer]);
    DB::run('INSERT INTO pe_obs_ads(attempt_id,user_id,purpose,ref_id,pair_id,requirement_kind,fallback_task_id) VALUES(?,?,?,?,?,?,?)',[$id,$uid,$purpose,$ref,$pair,'task',$taskId]);
    return $id;
   });
  });
 }
 /** The mining block's signed Reward URL: credit its currently armed mining step (no Points — it is mining work). */
 public static function taskCallback(int $uid,string $block): array {
  if(!self::isTaskBlock($block)&&!($block==='task-demo'&&IdentityService::demoContext()))return ['status'=>200,'ok'=>true,'matched'=>false];
  return DB::tx(function()use($uid,$block){
   DB::profile($uid,true);$now=self::nowMs();$p=self::policy();
   // Ignore tasks tied to an expired quote or closed ticket. Otherwise a late
   // Reward URL for an abandoned activation can consume the next task's proof.
   $task=DB::one("SELECT x.* FROM pe_obs_tasks x
     LEFT JOIN pe_obs_quotes q ON x.purpose='base' AND q.id=x.ref_id AND q.user_id=x.user_id
     LEFT JOIN pe_obs_tickets t ON x.purpose='boost' AND t.id=x.ref_id AND t.user_id=x.user_id
     WHERE x.user_id=? AND x.block_id=? AND x.credited_ms IS NULL AND x.armed_ms>=?
       AND ((x.purpose='base' AND q.status='reserved' AND q.expires_ms>? AND q.task_done=0)
         OR (x.purpose='boost' AND t.status='preparing' AND t.tasks_done<?))
     ORDER BY x.armed_ms DESC,x.id DESC LIMIT 1 FOR UPDATE",[$uid,$block,$now-86400000,$now,$p['boost_tasks']]);
   if(!$task)return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'not_armed'];
   // The same AdsGram block can serve base activation and boost. Keep a separate gap for each of those two buttons,
   // not on every mining/partner/room task that happens to use the block.
   if(DB::one('SELECT id FROM pe_obs_tasks WHERE user_id=? AND purpose=? AND credited_ms>=? LIMIT 1',[$uid,$task['purpose'],$now-$p['task_gap_seconds']*1000]))return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'duplicate'];
   DB::run('UPDATE pe_obs_tasks SET credited_ms=? WHERE id=?',[$now,$task['id']]);
   if(DB::run('INSERT IGNORE INTO pe_obs_claims(claim_key,user_id,purpose,ref_id,kind,created_ms) VALUES(?,?,?,?,?,?)',['task:'.$task['id'],$uid,$task['purpose'],$task['ref_id'],'task',$now])->rowCount()){
    DB::run('INSERT INTO pe_daily_v2(user_id,day,partner_tasks) VALUES(?,?,1) ON DUPLICATE KEY UPDATE partner_tasks=partner_tasks+1',[$uid,peToday()]);
    if($task['purpose']==='base')DB::run("UPDATE pe_obs_quotes SET task_done=1,expires_ms=GREATEST(expires_ms,?) WHERE id=? AND status='reserved'",[$now+self::VERIFIED_MS,$task['ref_id']]);
    else self::ticketProgress((string)$task['ref_id'],'tasks_done',$now);
   }
   return ['status'=>200,'ok'=>true,'matched'=>true];
  });
 }
 /** The mining block's Reward URL (api/partner-task.php, signature already checked): Telegram ID → player → task. */
 public static function rewardCallback(array $q): array {
  $tg=(string)($q['userid']??'');if(!preg_match('/^[1-9][0-9]{0,18}$/D',$tg))return ['status'=>400,'ok'=>false];
  $user=DB::one('SELECT id FROM pe_users WHERE tg_id=?',[$tg]);if(!$user)return ['status'=>200,'ok'=>true,'matched'=>false];
  return self::taskCallback((int)$user['id'],(string)($q['block_id']??''));
 }
 /** Local demo only: stand in for AdsGram's Reward URL. */
 public static function taskDemo(int $uid,string $block=''): array {
  if(!IdentityService::demoContext())throw new \RuntimeException('Not found.',404);
  if($block===''){$now=self::nowMs();$p=self::policy();$task=DB::one("SELECT x.block_id FROM pe_obs_tasks x
    LEFT JOIN pe_obs_quotes q ON x.purpose='base' AND q.id=x.ref_id AND q.user_id=x.user_id
    LEFT JOIN pe_obs_tickets t ON x.purpose='boost' AND t.id=x.ref_id AND t.user_id=x.user_id
    WHERE x.user_id=? AND x.credited_ms IS NULL AND x.armed_ms>=?
      AND ((x.purpose='base' AND q.status='reserved' AND q.expires_ms>? AND q.task_done=0)
        OR (x.purpose='boost' AND t.status='preparing' AND t.tasks_done<?))
    ORDER BY x.id ASC LIMIT 1",[$uid,$now-86400000,$now,$p['boost_tasks']]);
   $block=(string)($task['block_id']??'task-demo');}
  return self::taskCallback($uid,$block);
 }

 // ------------------------------------------------------------------------------------------------ start mining
 public static function commit(int $uid,string $quoteId): array {
  return DB::tx(function()use($uid,$quoteId){
   $profile=DB::profile($uid,true);$p=self::policy();$now=self::nowMs();self::settle($uid,$now);self::eligible($profile,$p);
   $q=DB::one('SELECT * FROM pe_obs_quotes WHERE id=? AND user_id=? FOR UPDATE',[$quoteId,$uid]);
   if(!$q)throw new \DomainException('This activation was not found.');
   if($q['status']==='committed')return ['started'=>true,'duplicate'=>true,'session'=>$q['session_id']];
   if($q['status']!=='reserved')throw new \DomainException('This activation expired. Start a new one.');
   $q=self::usableQuote($q);
   if(!(int)$q['ad_done']||(self::taskReady()&&!(int)$q['task_done']))throw new \DomainException(self::taskReady()?'Finish the ad and the task first.':'Watch the ad first.');
   $sid=self::startSession($uid,$q,$now,false);
   return ['started'=>true,'session'=>$sid];
  });
 }
 /** Put a verified quote on the timeline: right away when idle, otherwise right after the last queued session. */
 private static function startSession(int $uid,array $q,int $now,bool $auto): string {
  $last=(int)(DB::one('SELECT COALESCE(MAX(ends_ms),0) e FROM pe_obs_sessions WHERE user_id=? FOR UPDATE',[$uid])['e']??0);
  $start=max($now,$last);$sid=DB::id();
  DB::run('INSERT INTO pe_obs_sessions(id,user_id,day,quote_id,ordinal,policy_version,factor_bp,base_units,starts_ms,ends_ms,seed,schedule_version,offer_id,global_score) VALUES(?,?,?,?,?,?,?,?,?,?,?,1,?,?)',
   [$sid,$uid,$q['day'],$q['id'],$q['ordinal'],$q['policy_version'],$q['factor_bp'],$q['base_units'],$start,$start+self::SESSION_MS,bin2hex(random_bytes(32)),$q['offer_id'],random_int(3000,5000)]);
  DB::run("UPDATE pe_obs_quotes SET status='committed',committed_ms=?,session_id=? WHERE id=?",[$now,$sid,$q['id']]);
  self::dayRow($uid,self::dayKey($now),true);
  // The cooldown starts with a player's own Start; a verified activation started for them (expiry) leaves it alone.
  if(!$auto)DB::run('UPDATE pe_obs_days SET last_commit_ms=?,updated_at=UTC_TIMESTAMP() WHERE user_id=? AND day=?',[$now,$uid,self::dayKey($now)]);
  return $sid;
 }

 // ------------------------------------------------------------------------------------------------ boost
 private static function requireRunning(int $uid,int $now): array {
  $tl=self::timeline(self::sessions($uid,$now-1),$now);
  if(!$tl['running'])throw new \DomainException('MINING_NOT_ACTIVE: Start mining to unlock the boost.');
  return $tl;
 }
 /** The most a boost could add (multiplier − 1) × the heaviest possible window — reserved while it is prepared. */
 private static function boostCeiling(array $p): int {
  $sec=$p['boost_seconds'];return ($p['boost_multiplier']-1)*intdiv($p['base_units']*min(300,$sec)*1300,self::WEIGHT_TOTAL);
 }
 public static function boostPrepare(int $uid): array {
  return DB::tx(function()use($uid){
   $profile=DB::profile($uid,true);$p=self::policy();$now=self::nowMs();self::settle($uid,$now);self::eligible($profile,$p);
   if(!$p['enabled_boost'])throw new \DomainException('The boost is resting right now.');
   self::requireRunning($uid,$now);
   if($t=self::openTicket($uid,true))return ['ticket'=>self::ticketView($uid,$t)];
   $d=self::dayRow($uid,self::dayKey($now),true);
   if((int)$d['boosts_used']>=$p['boost_daily'])throw new \DomainException('All boosts are used for today. They reset at midnight (Manila).');
   // Preserve the exact maximum reservation and liability tracking, but never
   // make a player's boost depend on an operator pre-funding obs-boost.
   $offer=LedgerService::reserve($uid,'obs-boost-prep',self::boostCeiling($p),'obs-boost',604800,true);
   $id=DB::id();DB::run("INSERT INTO pe_obs_tickets(id,user_id,created_day,status,offer_id,created_ms) VALUES(?,?,?,'preparing',?,?)",[$id,$uid,self::dayKey($now),$offer,$now]);
   return ['ticket'=>self::ticketView($uid,self::openTicket($uid))];
  });
 }
 public static function boostActivate(int $uid,string $ticketId): array {
  return DB::tx(function()use($uid,$ticketId){
   $profile=DB::profile($uid,true);$p=self::policy();$now=self::nowMs();self::settle($uid,$now);self::eligible($profile,$p);
   $t=DB::one('SELECT * FROM pe_obs_tickets WHERE id=? AND user_id=? FOR UPDATE',[$ticketId,$uid]);
   if(!$t)throw new \DomainException('Boost not found.');
   if($t['status']==='used'){$b=DB::one('SELECT starts_ms,ends_ms FROM pe_obs_boosts WHERE ticket_id=?',[$ticketId]);return ['active'=>true,'duplicate'=>true]+($b?['starts_ms'=>(int)$b['starts_ms'],'ends_ms'=>(int)$b['ends_ms']]:[]);}
   if($t['status']!=='ready')throw new \DomainException('Finish all boost ads and tasks first.');
   $tl=self::requireRunning($uid,$now);$len=$p['boost_seconds']*1000;
   if(DB::one('SELECT id FROM pe_obs_boosts WHERE user_id=? AND ends_ms>? LIMIT 1',[$uid,$now]))throw new \DomainException('A boost is already running.');
   if($tl['chain_end']-$now<$len)throw new \DomainException('NEEDS_TIME: Add mining time to use your boost.');
   $day=self::dayKey($now);$d=self::dayRow($uid,$day,true);
   if((int)$d['boosts_used']>=$p['boost_daily'])throw new \DomainException('All boosts are used for today. Your prepared boost stays ready for tomorrow.');
   $sessions=self::sessions($uid,$now-1);$extra=($p['boost_multiplier']-1)*self::baseWindow($sessions,$now,$now+$len);
   if($t['offer_id'])LedgerService::release((string)$t['offer_id']);
   $offer=LedgerService::reserve($uid,'obs-boost',$extra,'obs-boost',604800,true);
   $bid=DB::id();
   DB::run('INSERT INTO pe_obs_boosts(id,user_id,ticket_id,day,starts_ms,ends_ms,multiplier,extra_units,offer_id) VALUES(?,?,?,?,?,?,?,?,?)',[$bid,$uid,$ticketId,$day,$now,$now+$len,$p['boost_multiplier'],$extra,$offer]);
   DB::run("UPDATE pe_obs_tickets SET status='used',used_ms=?,offer_id=NULL WHERE id=?",[$now,$ticketId]);
   DB::run('UPDATE pe_obs_days SET boosts_used=boosts_used+1,updated_at=UTC_TIMESTAMP() WHERE user_id=? AND day=?',[$uid,$day]);
   return ['active'=>true,'starts_ms'=>$now,'ends_ms'=>$now+$len,'multiplier'=>$p['boost_multiplier']];
  });
 }

 // ------------------------------------------------------------------------------------------------ receipts
 public static function history(int $uid): array {
  $rows=DB::all('SELECT s.id,s.starts_ms,s.ends_ms,s.credited_units,s.xp,s.global_score,s.settled_ms,(SELECT COALESCE(SUM(b.extra_units),0) FROM pe_obs_boosts b WHERE b.user_id=s.user_id AND b.settled_ms IS NOT NULL AND b.starts_ms>=s.starts_ms AND b.starts_ms<s.ends_ms) boost_units
   FROM pe_obs_sessions s WHERE s.user_id=? AND s.settled_ms IS NOT NULL ORDER BY s.starts_ms DESC LIMIT 40',[$uid]);
  $out=[];foreach($rows as $r)$out[]=['at_ms'=>(int)$r['ends_ms'],'earned'=>(string)$r['credited_units'],'boost'=>(string)$r['boost_units'],'xp'=>(int)$r['xp'],'global_score'=>(int)$r['global_score']];
  $conv=DB::all("SELECT id,payload,result_json,used_at FROM pe_quotes WHERE user_id=? AND kind='obs-convert' AND used_at IS NOT NULL ORDER BY used_at DESC LIMIT 20",[$uid]);
  $c=[];foreach($conv as $r){$x=json_decode((string)$r['payload'],true)?:[];$c[]=['at'=>$r['used_at'],'from'=>$x['from']??'','debit'=>(string)($x['debit']??0),'credit'=>(string)($x['credit']??0)];}
  $pay=DB::all('SELECT public_id,units,gross_micro,fee_micro,net_micro,method,currency,payout_minor,status,address_masked,tx_hash,created_at,paid_at FROM pe_obs_payouts WHERE user_id=? ORDER BY id DESC LIMIT 20',[$uid]);
  foreach($pay as &$r){foreach(['units','gross_micro','fee_micro','net_micro'] as $k)$r[$k]=(string)$r[$k];$r['payout_minor']=$r['payout_minor']===null?null:(string)$r['payout_minor'];}unset($r);
  return ['mining'=>$out,'conversions'=>$c,'withdrawals'=>$pay];
 }

 // ------------------------------------------------------------------------------------------------ conversion
 /** Points or Gold → Obsidian (12,500 Points = 1 OBS · 1,000 Gold = 8 OBS). $amount: Points, or Gold in milli. */
 public static function convertQuote(int $uid,string $asset,mixed $amount): array {
  $p=self::policy();if(!$p['enabled_convert'])throw new \DomainException('Converting to Obsidian is paused right now.');
  return DB::tx(function()use($uid,$asset,$amount,$p){
   DB::profile($uid,true);
   if($asset==='points'){$min=intdiv($p['points_per_obs'],10);$n=DB::integer($amount,max(1,$min),1000000000000);$credit=intdiv($n*self::UNITS,$p['points_per_obs']);$exact=$n*self::UNITS%$p['points_per_obs']===0;}
   elseif($asset==='gold'){$min=intdiv($p['gold_per_obs']*1000,10);$n=DB::integer($amount,max(1,$min),1000000000000000);$credit=intdiv($n*self::UNITS,$p['gold_per_obs']*1000);$exact=$n*self::UNITS%($p['gold_per_obs']*1000)===0;}
   else throw new \DomainException('Choose Points or Gold.');
   if(!$exact)throw new \DomainException('Enter an amount that converts exactly (whole Points, Gold to 3 decimals).');
   if($credit<=0)throw new \DomainException('Enter a larger amount.');
   if(LedgerService::balances($uid)[$asset]<$n)throw new \DomainException('Insufficient balance.');
   self::convertRoom($uid,$p,$credit);
   $data=['version'=>$p['version'],'from'=>$asset,'debit'=>$n,'to'=>'obsidian','credit'=>$credit];
   $id=DB::id();DB::run("INSERT INTO pe_quotes(id,user_id,kind,payload,expires_at) VALUES(?,?,'obs-convert',?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND))",[$id,$uid,DB::json($data),self::CONVERT_SECONDS]);
   return ['id'=>$id,'expires_in'=>self::CONVERT_SECONDS,'from'=>$asset,'debit'=>(string)$n,'credit'=>(string)$credit,'policy_version'=>$p['version']];
  });
 }
 public static function convertConfirm(int $uid,string $id): array {
  return DB::tx(function()use($uid,$id){
   DB::profile($uid,true);$q=DB::one("SELECT * FROM pe_quotes WHERE id=? AND user_id=? AND kind='obs-convert' FOR UPDATE",[$id,$uid]);
   if(!$q)throw new \DomainException('Quote not found.');if($q['used_at'])return json_decode((string)$q['result_json'],true);
   if(strtotime($q['expires_at'].' UTC')<time())throw new \DomainException('This quote expired. Review the amount again.');
   $x=json_decode((string)$q['payload'],true);$owner='user:'.$uid;
   self::convertRoom($uid,self::policy(),(int)$x['credit']); // re-checked under the player's lock: a stale quote cannot skip the daily limit
   LedgerService::post('obs-convert:'.$id,$uid,'obs_convert',[[$owner,$x['from'],-(int)$x['debit']],['system:exchange',$x['from'],(int)$x['debit']],['system:exchange','obsidian',-(int)$x['credit']],[$owner,'obsidian',(int)$x['credit']]],['quote'=>$id]);
   $out=['converted'=>true,'from'=>$x['from'],'debit'=>(string)$x['debit'],'credit'=>(string)$x['credit']];
   DB::run('UPDATE pe_quotes SET used_at=UTC_TIMESTAMP(),result_json=? WHERE id=?',[DB::json($out),$id]);return $out;
  });
 }
 /** Conversion speed limits (2026-11-13): OBS is withdrawable USDT, so Points/Gold → OBS is capped per player and for
  *  everyone per business day. A bug that inflates Points or Gold can then never turn into a fast cash-out. */
 private static function convertRoom(int $uid,array $p,int $credit): void {
  $since=ProductService::dayStart();
  $sum=static function(string $where,array $args)use($since):int{
   return (int)(DB::one('SELECT COALESCE(SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(payload,'."'$.credit'".')) AS UNSIGNED)),0) n FROM pe_quotes WHERE kind='."'obs-convert'".' AND used_at>=? '.$where,array_merge([$since],$args))['n']??0);
  };
  if($p['convert_user_daily_units']>0&&$sum('AND user_id=?',[$uid])+$credit>$p['convert_user_daily_units'])
   throw new \DomainException('You can convert up to '.number_format($p['convert_user_daily_units']/self::UNITS).' OBS a day. Please try again tomorrow.');
  if($p['convert_all_daily_units']>0&&$sum('',[])+$credit>$p['convert_all_daily_units'])
   throw new \DomainException('Today’s Obsidian conversions are full. Please try again tomorrow.');
 }

 // ------------------------------------------------------------------------------------------------ wallet & withdrawal
 /** USDT on TON only. A user-friendly (EQ…/UQ…) or raw (0:…) address, checksummed, MAINNET only. */
 public static function validateAddress(string $v): string {
  $v=trim($v);if(preg_match('/^0:[a-fA-F0-9]{64}$/D',$v))return strtolower($v);
  $raw=base64_decode(strtr($v,'-_','+/'),true);
  if(!$raw||strlen($raw)!==36)throw new \DomainException('Enter a valid TON address.');
  // The address must be for the network payouts run on (testnet only while the operator tests the signer).
  $isTest=(bool)(ord($raw[0])&0x80);$wantTest=self::payoutConfig()['network']==='testnet';
  if($isTest&&!$wantTest)throw new \DomainException('That is a TESTNET address. Use your mainnet USDT-on-TON address.');
  if(!$isTest&&$wantTest)throw new \DomainException('Payouts run on the TON testnet right now. Use a testnet address.');
  if(!in_array(ord($raw[0])&0x7f,[0x11,0x51],true)||ord($raw[1])!==0)throw new \DomainException('Use a TON wallet address on the basechain.');
  $crc=0;for($i=0;$i<34;$i++){$crc^=ord($raw[$i])<<8;for($j=0;$j<8;$j++)$crc=($crc&0x8000)?(($crc<<1)^0x1021)&0xffff:($crc<<1)&0xffff;}
  if(substr($raw,34)!==pack('n',$crc))throw new \DomainException('That TON address has a checksum error.');
  return $v;
 }
 /** One wallet, whatever form it was typed in (EQ…/UQ…, url-safe or not, raw 0:…): its raw form, for comparing. */
 public static function rawAddress(string $v): string {
  $v=trim($v);if(preg_match('/^0:[a-fA-F0-9]{64}$/D',$v))return strtolower($v);
  $raw=base64_decode(strtr($v,'-_','+/'),true);if(!$raw||strlen($raw)!==36)return '';
  return '0:'.bin2hex(substr($raw,2,32));
 }
 /** A keyed fingerprint of the raw address (never the address itself): finds one wallet used by several accounts. */
 public static function addressHash(string $address): string {
  $raw=self::rawAddress($address);if($raw==='')return '';
  return hash_hmac('sha256',$raw,'obs-address|'.(string)($GLOBALS['pald_config']['encryption_key']??'pald'));
 }
 public static function wallet(int $uid): array {
  $p=self::policy();$w=DB::one('SELECT address_masked,memo_cipher IS NOT NULL has_memo,updated_at FROM pe_obs_wallets WHERE user_id=?',[$uid]);
  $bal=LedgerService::balances($uid);$profile=DB::profile($uid);$methods=self::methods($p,$profile);
  $out=['address'=>$w?['masked'=>$w['address_masked'],'memo'=>(bool)$w['has_memo']]:null,'available'=>(string)$bal['obsidian'],
   'min_units'=>(string)$p['min_withdraw_units'],'method'=>'USDT on TON','fee_ready'=>$p['fee_mode']!=='unset','enabled'=>(bool)$p['enabled_withdraw'],
   'sending'=>self::sendsByItself(),'methods'=>$methods,'ewallets'=>[],'ewallet'=>null,'withdrawals'=>self::history($uid)['withdrawals']];
  // GCash, Maya and PayPal for players on the PH server (2026-11-14): their saved destinations (the same ones the Blue
  // Redeem uses) and the peso minimum in OBS at today's payout rate.
  if(count($methods)>1){
   $fx=ProductService::settlementFx('PHP');
   foreach(WalletService::wallets($uid) as $d)if($d['method']!=='TON'&&in_array($d['method'],$methods,true))
    $out['ewallets'][]=['id'=>(string)$d['id'],'method'=>(string)$d['method'],'name'=>(string)$d['account_name'],'masked'=>(string)$d['masked'],'mode'=>(string)$d['mode']];
   $out['ewallet']=['min_php'=>$p['ewallet_min_php'],'min_units'=>(string)self::ewalletMinUnits($p,$fx),'rate_million'=>(int)$fx['rate_million']];
  }
  return $out;
 }
 /** A player on the PH server: located in the Philippines, or paying in pesos — the same rule as the Blue Redeem page. */
 private static function phPlayer(array $profile): bool {
  return (($profile['country_source']??'geo')!=='default'&&strtoupper((string)($profile['country']??''))==='PH')||strtoupper((string)($profile['currency']??''))==='PHP';
 }
 /** How this player may withdraw Obsidian: USDT on TON for everyone; GCash, Maya and PayPal on the PH server (paid by hand). */
 private static function methods(array $p,array $profile): array {
  $out=['TON'];
  if($p['enabled_ewallet']&&$p['enabled_withdraw']&&self::phPlayer($profile)){$on=WalletService::methods();foreach(self::EWALLETS as $m)if(!empty($on[$m]))$out[]=$m;}
  return $out;
 }
 /** Peso centavos for a USDT micro amount at the payout rate — the conversion Pald Earn's own GCash/Maya cash-outs use. */
 private static function phpMinor(int $micro,array $fx): int {return DB::mulDiv(max(0,$micro),max(1,(int)$fx['rate_million']),10000000000);}
 /** The fewest OBS units worth the peso minimum at that rate (whole USDT micro-units, rounded up), never below the TON minimum. */
 private static function ewalletMinUnits(array $p,array $fx): int {
  $rate=max(1,(int)$fx['rate_million']);$minor=$p['ewallet_min_php']*100;
  $micro=intdiv($minor*10000000000+$rate-1,$rate);
  return max($p['min_withdraw_units'],$micro*self::MICRO_UNITS);
 }
 /** Whether a TON payout leaves by itself right now: the system wallet is Live and chosen (or the legacy signer is live). */
 private static function sendsByItself(): bool {
  if(Ton\TonPayout::source()==='manual')return false;
  if(Ton\TonPayout::connected())return Ton\TonPayout::automatic();
  $c=self::payoutConfig();return $c['enabled']&&!$c['dry_run'];
 }
 public static function walletSave(int $uid,array $in): array {
  $addr=self::validateAddress((string)($in['address']??''));$memo=trim((string)($in['memo']??''));
  if($memo!==''&&(mb_strlen($memo)>120||!preg_match('/^[\x20-\x7E]+$/D',$memo)))throw new \DomainException('Use up to 120 plain characters for the memo.');
  return DB::tx(function()use($uid,$addr,$memo){
   DB::profile($uid,true);$masked=substr($addr,0,4).'…'.substr($addr,-6);$hash=self::addressHash($addr);
   // address_changed_at moves only when the WALLET changes (not on a memo edit): a fresh address waits for review.
   $old=DB::one('SELECT address_hash,address_cipher FROM pe_obs_wallets WHERE user_id=? FOR UPDATE',[$uid]);
   // A wallet saved before the guard has no fingerprint yet: compare with its decrypted address instead.
   $oldHash=$old?((string)($old['address_hash']??'')!==''?(string)$old['address_hash']:self::addressHash((string)(WalletService::decrypt((string)$old['address_cipher'])['address']??''))):'';
   $changed=!$old||$oldHash!==$hash;
   DB::run('INSERT INTO pe_obs_wallets(user_id,address_cipher,address_masked,memo_cipher,address_hash,address_changed_at,updated_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE address_cipher=VALUES(address_cipher),address_masked=VALUES(address_masked),memo_cipher=VALUES(memo_cipher),address_hash=VALUES(address_hash),'
    .($changed?'address_changed_at=UTC_TIMESTAMP(),':'').'updated_at=UTC_TIMESTAMP()',
    [$uid,WalletService::encrypt(['address'=>$addr]),$masked,$memo===''?null:WalletService::encrypt(['memo'=>$memo]),$hash]);
   return ['saved'=>true,'masked'=>$masked,'review_hours'=>$changed?self::policy()['address_cooldown_hours']:0];
  });
 }
 /** Per-player withdrawal limits per business day (2026-11-13): one exploited account cannot use the whole day. */
 private static function withdrawRoom(int $uid,array $p,int $gross): void {
  $r=DB::one("SELECT COUNT(*) c,COALESCE(SUM(gross_micro),0) s FROM pe_obs_payouts WHERE user_id=? AND status NOT IN ('refunded','rejected') AND created_at>=?",[$uid,ProductService::dayStart()]);
  if((int)$r['c']>=$p['user_daily_requests'])throw new \DomainException($p['user_daily_requests']===1?'You can withdraw once a day. Please try again tomorrow.':'You can withdraw '.$p['user_daily_requests'].' times a day. Please try again tomorrow.');
  if($p['user_daily_micro']>0&&(int)$r['s']+$gross>$p['user_daily_micro'])throw new \DomainException('You can withdraw up to '.number_format($p['user_daily_micro']/1e6,2).' USDT a day.');
  WalletService::weeklyRoom($uid,$gross/1e6);   // Economy v4 (owner, 2026-12-08): the weekly allowance, all Pald Earn payouts together
 }
 /** The review gate: why a payout must wait for an operator instead of the automatic sender ('' = send automatically).
  *  A player's first payout, any payout above the threshold, and young accounts are held. */
 private static function needsReview(int $uid,array $p,int $gross): string {
  if($p['review_first_payout']&&!DB::one("SELECT id FROM pe_obs_payouts WHERE user_id=? AND status='paid' LIMIT 1",[$uid]))return 'first payout';
  if($p['review_above_micro']>0&&$gross>$p['review_above_micro'])return 'above the review amount';
  if($p['review_new_account_days']>0){$u=DB::one('SELECT created_at FROM pe_users WHERE id=?',[$uid]);if($u&&strtotime((string)$u['created_at'].' UTC')>time()-$p['review_new_account_days']*86400)return 'new account';}
  if(!$p['auto_send'])return 'automatic sending is paused';
  // The operator pays TON payouts from their own wallet right now (2026-11-14): every payout waits for them.
  if(Ton\TonPayout::source()==='manual')return 'paid by hand — payouts are set to your own wallet';
  if($p['hourly_all_micro']>0){$h=(int)(DB::one("SELECT COALESCE(SUM(gross_micro),0) n FROM pe_obs_payouts WHERE status NOT IN ('refunded','rejected') AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 HOUR)")['n']??0);if($h+$gross>$p['hourly_all_micro'])return 'unusual withdrawal volume this hour';}
  $w=self::walletGuard($uid);
  if($p['address_cooldown_hours']>0&&$w['changed_at']>time()-$p['address_cooldown_hours']*3600)return 'payout address changed recently';
  if($p['hold_shared_address']&&$w['shared'])return 'payout address used by another account';
  return self::integrity($uid,$p);
 }
 /** The saved payout wallet's guard facts: when it last changed and whether another account uses the same wallet. */
 private static function walletGuard(int $uid): array {
  $w=DB::one('SELECT address_cipher,address_hash,address_changed_at,updated_at FROM pe_obs_wallets WHERE user_id=?',[$uid]);if(!$w)return ['changed_at'=>time(),'shared'=>false];
  $hash=(string)($w['address_hash']??'');
  if($hash===''){ // saved before the guard existed (2026-11-13): fingerprint it now
   $hash=self::addressHash((string)(WalletService::decrypt((string)$w['address_cipher'])['address']??''));
   if($hash!=='')DB::run('UPDATE pe_obs_wallets SET address_hash=? WHERE user_id=? AND address_hash IS NULL',[$hash,$uid]);
  }
  $at=(string)($w['address_changed_at']??'')!==''?(string)$w['address_changed_at']:(string)$w['updated_at'];
  $shared=$hash!==''&&(bool)DB::one('SELECT user_id FROM pe_obs_wallets WHERE address_hash=? AND user_id<>? LIMIT 1',[$hash,$uid]);
  return ['changed_at'=>(int)strtotime($at.' UTC'),'shared'=>$shared];
 }
 /**
  * Anti-exploit check (owner, 2026-11-13: "users … that bug a redeem on TON with huge amounts from bugged points or
  * balances"). Before the automatic sender pays, the player's Obsidian must be explainable by the ledger:
  *   1. the stored balance equals the sum of its ledger entries (nothing changed it outside the ledger);
  *   2. every Obsidian credit came from mining, a boost, a capped Points/Gold conversion or a refund;
  *   3. mining + boost credits in the last 24 h fit what the rules can pay in a day (twice, for a 24-h window);
  *   4. conversions in the last 24 h fit the per-player conversion cap (twice, for a 24-h window).
  * Any failure HOLDS the payout for an operator; it never auto-sends. '' = consistent.
  */
 private static function integrity(int $uid,array $p): string {
  $owner='user:'.$uid;
  $acc=(int)(DB::one("SELECT balance FROM pe_accounts WHERE owner=? AND asset='obsidian'",[$owner])['balance']??0);
  $sum=(int)(DB::one("SELECT COALESCE(SUM(delta),0) s FROM pe_entries WHERE owner=? AND asset='obsidian'",[$owner])['s']??0);
  if($acc!==$sum)return 'balance does not match its ledger';
  $odd=DB::one("SELECT l.kind FROM pe_entries e JOIN pe_ledger l ON l.id=e.transaction_id WHERE e.owner=? AND e.asset='obsidian' AND e.delta>0
                 AND l.kind NOT IN ('obs_mining','obs_boost','obs_convert','obs_withdrawal_refund') LIMIT 1",[$owner]);
  if($odd)return 'Obsidian credited by '.$odd['kind'];
  $since=fn(string $kinds)=>(int)(DB::one("SELECT COALESCE(SUM(e.delta),0) s FROM pe_entries e JOIN pe_ledger l ON l.id=e.transaction_id
                 WHERE e.owner=? AND e.asset='obsidian' AND e.delta>0 AND l.kind IN ({$kinds}) AND l.created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 24 HOUR)",[$owner])['s']??0);
  // A day's mining at most: every session at the full reward, plus every boost's extra (×(multiplier−1) of the boost
  // window), with 30 % headroom for the uneven per-second schedule. Two days fit in any 24-hour window.
  $day=$p['daily_sessions']*$p['base_units']+$p['boost_daily']*($p['boost_multiplier']-1)*intdiv($p['base_units']*$p['boost_seconds'],300);
  if($since("'obs_mining','obs_boost'")>intdiv($day*13,10)*2)return 'mining credits above what the rules can pay';
  if($p['convert_user_daily_units']>0&&$since("'obs_convert'")>$p['convert_user_daily_units']*2)return 'conversions above the daily cap';
  return '';
 }
 /** Exact fee under the configured policy (USDT micro-units). Unset = no payable withdrawal. */
 private static function fee(array $p,int $gross): int {
  return match($p['fee_mode']){'operator'=>0,'fixed'=>$p['fee_value'],'percent'=>intdiv($gross*$p['fee_value']+9999,10000),default=>throw new \DomainException('Obsidian withdrawals open once their fee policy is published.')};
 }
 public static function withdrawQuote(int $uid,mixed $units,array $in=[]): array {
  $p=self::policy();if(!$p['enabled_withdraw'])throw new \DomainException('Obsidian withdrawals are paused right now.');
  $method=(string)($in['method']??'TON');
  if($method!=='TON'){
   if(!in_array($method,self::EWALLETS,true))throw new \DomainException('Choose an available payout method.');
   return self::ewalletQuote($uid,$units,$method,(string)($in['wallet_id']??''),$p);
  }
  return DB::tx(function()use($uid,$units,$p){
   $profile=DB::profile($uid,true);if($profile['status']!=='active')throw new \DomainException('This account cannot withdraw.');
   $w=DB::one('SELECT * FROM pe_obs_wallets WHERE user_id=?',[$uid]);if(!$w)throw new \DomainException('Save your USDT-on-TON address first.');
   $n=DB::integer($units,$p['min_withdraw_units'],PHP_INT_MAX);
   if(LedgerService::balances($uid)['obsidian']<$n)throw new \DomainException('Insufficient Obsidian.');
   $gross=intdiv($n,self::MICRO_UNITS);$used=$gross*self::MICRO_UNITS;$fee=self::fee($p,$gross);$net=$gross-$fee;
   if($net<=0)throw new \DomainException('This amount does not cover the withdrawal fee.');
   if($p['max_request_micro']>0&&$gross>$p['max_request_micro'])throw new \DomainException('The most you can withdraw at once is '.number_format($p['max_request_micro']/1e6,2).' USDT.');
   $today=(int)(DB::one("SELECT COALESCE(SUM(gross_micro),0) n FROM pe_obs_payouts WHERE status NOT IN ('refunded','rejected') AND created_at>=?",[ProductService::dayStart()])['n']??0);
   if($p['max_daily_micro']>0&&$today+$gross>$p['max_daily_micro'])throw new \DomainException('Today’s withdrawal capacity is used. Please try again tomorrow.');
   self::withdrawRoom($uid,$p,$gross);
   $data=['version'=>$p['version'],'units'=>$used,'requested'=>$n,'gross'=>$gross,'fee'=>$fee,'net'=>$net,'fee_policy'=>$p['fee_mode'].':'.$p['fee_value'],'masked'=>$w['address_masked']];
   $id=DB::id();DB::run("INSERT INTO pe_quotes(id,user_id,kind,payload,expires_at) VALUES(?,?,'obs-withdraw',?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 180 SECOND))",[$id,$uid,DB::json($data)]);
   return ['id'=>$id,'expires_in'=>180,'units'=>(string)$used,'remainder_units'=>(string)($n-$used),'gross_micro'=>(string)$gross,'fee_micro'=>(string)$fee,'net_micro'=>(string)$net,'destination'=>$w['address_masked'],'method'=>'USDT on TON'];
  });
 }
 public static function withdrawConfirm(int $uid,string $id): array {
  return DB::tx(function()use($uid,$id){
   DB::profile($uid,true);$q=DB::one("SELECT * FROM pe_quotes WHERE id=? AND user_id=? AND kind='obs-withdraw' FOR UPDATE",[$id,$uid]);
   if(!$q)throw new \DomainException('Quote not found.');if($q['used_at'])return json_decode((string)$q['result_json'],true);
   if(strtotime($q['expires_at'].' UTC')<time())throw new \DomainException('This review expired. Review the withdrawal again.');
   $x=json_decode((string)$q['payload'],true);
   if(($x['method']??'TON')!=='TON')return self::ewalletConfirm($uid,$id,$x);
   $w=DB::one('SELECT * FROM pe_obs_wallets WHERE user_id=?',[$uid]);if(!$w)throw new \DomainException('Save your USDT-on-TON address first.');
   // Limits again under the player's lock (a stale review cannot skip them), then the review gate decides between
   // the automatic sender ('queued') and an operator ('held').
   $p=self::policy();self::withdrawRoom($uid,$p,(int)$x['gross']);
   $today=(int)(DB::one("SELECT COALESCE(SUM(gross_micro),0) n FROM pe_obs_payouts WHERE status NOT IN ('refunded','rejected') AND created_at>=?",[ProductService::dayStart()])['n']??0);
   if($p['max_daily_micro']>0&&$today+(int)$x['gross']>$p['max_daily_micro'])throw new \DomainException('Today’s withdrawal capacity is used. Please try again tomorrow.');
   $review=self::needsReview($uid,$p,(int)$x['gross']);$status=$review!==''?'held':'queued';
   $public=DB::id();
   LedgerService::post('obs-withdraw:'.$id,$uid,'obs_withdrawal_hold',[['user:'.$uid,'obsidian',-(int)$x['units']],['hold:obs-'.$public,'obsidian',(int)$x['units']]],['payout'=>$public]);
   DB::run("INSERT INTO pe_obs_payouts(public_id,user_id,quote_id,units,gross_micro,fee_micro,net_micro,fee_policy,policy_version,address_cipher,address_masked,memo_cipher,status,query_id,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())",
    [$public,$uid,$id,$x['units'],$x['gross'],$x['fee'],$x['net'],$x['fee_policy'],$x['version'],$w['address_cipher'],$w['address_masked'],$w['memo_cipher'],$status,(string)random_int(1000000000,PHP_INT_MAX)]);
   $pid=(int)DB::get()->lastInsertId();self::event($pid,'held',$status,['quote'=>$id,'review'=>$review],'user:'.$uid);
   // Approved automatically (owner, 2026-11-13); only an anomaly waits for a safety check. While payouts are set to the
   // operator's own wallet (2026-11-14) the team sends it by hand instead.
   $byHand=str_starts_with($review,'paid by hand');
   ProductService::notify($uid,'Obsidian withdrawal '.($byHand?'approved':($status==='held'?'safety check':'approved')),number_format($x['net']/1e6,2).' USDT to '.$w['address_masked']
    .($byHand?' is approved — the Pald Earn team sends it to your wallet.':($status==='held'?' needs a quick safety check before it is sent.':' is approved and on its way — usually within minutes.')).' You will see each step in your Obsidian wallet.');
   $out=['queued'=>true,'withdrawal'=>$public,'status'=>$status,'by_hand'=>$byHand];DB::run('UPDATE pe_quotes SET used_at=UTC_TIMESTAMP(),result_json=? WHERE id=?',[DB::json($out),$id]);return $out;
  });
 }

 /** The saved GCash / Maya / PayPal destination for a hand payout: the one picked, or the newest of that method. */
 private static function ewalletDestination(int $uid,string $method,string $walletId): array {
  $d=$walletId!==''?DB::one('SELECT * FROM pe_wallets_v2 WHERE id=? AND user_id=? AND method=?',[$walletId,$uid,$method])
   :DB::one('SELECT * FROM pe_wallets_v2 WHERE user_id=? AND method=? ORDER BY created_at DESC LIMIT 1',[$uid,$method]);
  if(!$d)throw new \DomainException('Add your '.$method.' account first.');
  return $d;
 }

 /**
  * GCash / Maya / PayPal (owner, 2026-11-14: "add in Obsidian redeem a minimum for PayPal, GCash, Maya of 20 pesos when the
  * user is from the PH server"). Players on the PH server only; at least ewallet_min_php (₱20) at the payout rate the
  * Blue Redeem uses; the same per-player and daily limits as USDT. No network fee: the team sends it by hand.
  */
 private static function ewalletQuote(int $uid,mixed $units,string $method,string $walletId,array $p): array {
  return DB::tx(function()use($uid,$units,$method,$walletId,$p){
   $profile=DB::profile($uid,true);if($profile['status']!=='active')throw new \DomainException('This account cannot withdraw.');
   if(!in_array($method,self::methods($p,$profile),true))throw new \DomainException($method.' is for players on the Philippine server. Use USDT on TON.');
   $d=self::ewalletDestination($uid,$method,$walletId);
   $fx=ProductService::settlementFx('PHP');$min=self::ewalletMinUnits($p,$fx);
   $n=DB::integer($units,1,PHP_INT_MAX);
   if($n<$min)throw new \DomainException('The minimum for '.$method.' is ₱'.number_format($p['ewallet_min_php'],2).'.');
   if(LedgerService::balances($uid)['obsidian']<$n)throw new \DomainException('Insufficient Obsidian.');
   $gross=intdiv($n,self::MICRO_UNITS);$used=$gross*self::MICRO_UNITS;$minor=self::phpMinor($gross,$fx);
   if($minor<$p['ewallet_min_php']*100)throw new \DomainException('The minimum for '.$method.' is ₱'.number_format($p['ewallet_min_php'],2).'.');
   if($p['max_request_micro']>0&&$gross>$p['max_request_micro'])throw new \DomainException('The most you can withdraw at once is '.number_format($p['max_request_micro']/1e6,2).' USDT (₱'.number_format(self::phpMinor($p['max_request_micro'],$fx)/100,2).').');
   $today=(int)(DB::one("SELECT COALESCE(SUM(gross_micro),0) n FROM pe_obs_payouts WHERE status NOT IN ('refunded','rejected') AND created_at>=?",[ProductService::dayStart()])['n']??0);
   if($p['max_daily_micro']>0&&$today+$gross>$p['max_daily_micro'])throw new \DomainException('Today’s withdrawal capacity is used. Please try again tomorrow.');
   self::withdrawRoom($uid,$p,$gross);
   $data=['version'=>$p['version'],'units'=>$used,'requested'=>$n,'gross'=>$gross,'fee'=>0,'net'=>$gross,'fee_policy'=>'by-hand:0','method'=>$method,'wallet_id'=>(string)$d['id'],
    'currency'=>'PHP','payout_minor'=>$minor,'fx'=>['rate_million'=>(int)$fx['rate_million'],'source'=>(string)($fx['source']??''),'as_of'=>(string)($fx['as_of']??'')],'masked'=>(string)$d['masked'],'name'=>(string)$d['account_name']];
   $id=DB::id();DB::run("INSERT INTO pe_quotes(id,user_id,kind,payload,expires_at) VALUES(?,?,'obs-withdraw',?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 180 SECOND))",[$id,$uid,DB::json($data)]);
   return ['id'=>$id,'expires_in'=>180,'units'=>(string)$used,'remainder_units'=>(string)($n-$used),'gross_micro'=>(string)$gross,'fee_micro'=>'0','net_micro'=>(string)$gross,
    'destination'=>(string)$d['masked'],'name'=>(string)$d['account_name'],'method'=>$method,'currency'=>'PHP','payout_minor'=>(string)$minor];
  });
 }

 /** Step 2 for GCash / Maya / PayPal (inside withdrawConfirm's transaction): the OBS go on hold and the team pays it by hand. */
 private static function ewalletConfirm(int $uid,string $quoteId,array $x): array {
  $p=self::policy();$method=(string)$x['method'];
  if(!in_array($method,self::methods($p,DB::profile($uid)),true))throw new \DomainException($method.' is for players on the Philippine server. Use USDT on TON.');
  $d=DB::one('SELECT * FROM pe_wallets_v2 WHERE id=? AND user_id=? AND method=?',[(string)$x['wallet_id'],$uid,$method]);
  if(!$d)throw new \DomainException('That '.$method.' account was removed. Review the withdrawal again.');
  self::withdrawRoom($uid,$p,(int)$x['gross']);
  $today=(int)(DB::one("SELECT COALESCE(SUM(gross_micro),0) n FROM pe_obs_payouts WHERE status NOT IN ('refunded','rejected') AND created_at>=?",[ProductService::dayStart()])['n']??0);
  if($p['max_daily_micro']>0&&$today+(int)$x['gross']>$p['max_daily_micro'])throw new \DomainException('Today’s withdrawal capacity is used. Please try again tomorrow.');
  // Every hand payout waits for the team; an anomaly is written on it so they check before paying.
  $check=self::integrity($uid,$p);$note='paid by hand ('.$method.')'.($check!==''?' — CHECK FIRST: '.$check:'');
  $public=DB::id();
  LedgerService::post('obs-withdraw:'.$quoteId,$uid,'obs_withdrawal_hold',[['user:'.$uid,'obsidian',-(int)$x['units']],['hold:obs-'.$public,'obsidian',(int)$x['units']]],['payout'=>$public,'method'=>$method]);
  DB::run("INSERT INTO pe_obs_payouts(public_id,user_id,quote_id,units,gross_micro,fee_micro,net_micro,method,currency,payout_minor,fee_policy,policy_version,address_cipher,address_masked,account_name,memo_cipher,status,query_id,last_error,created_at,updated_at)
           VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NULL,'held',?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())",
   [$public,$uid,$quoteId,$x['units'],$x['gross'],0,$x['net'],$method,'PHP',(int)$x['payout_minor'],$x['fee_policy'],$x['version'],(string)$d['ciphertext'],mb_substr((string)$d['masked'],0,40),mb_substr((string)$d['account_name'],0,120),(string)random_int(1000000000,PHP_INT_MAX),mb_substr($note,0,250)]);
  $pid=(int)DB::get()->lastInsertId();self::event($pid,'held','held',['quote'=>$quoteId,'review'=>$note,'method'=>$method],'user:'.$uid);
  $amount='₱'.number_format((int)$x['payout_minor']/100,2);
  ProductService::notify($uid,'Obsidian withdrawal received',$amount.' to '.$method.' '.$d['masked'].' is with the Pald Earn team, who send it by hand. You will see it in your Obsidian wallet when it is paid.');
  $out=['queued'=>true,'withdrawal'=>$public,'status'=>'held','by_hand'=>true,'method'=>$method];
  DB::run('UPDATE pe_quotes SET used_at=UTC_TIMESTAMP(),result_json=? WHERE id=?',[DB::json($out),$quoteId]);return $out;
 }
 private static function event(int $pid,string $from,string $to,array $detail,string $actor): void {
  DB::run('INSERT INTO pe_obs_payout_events(payout_id,from_status,to_status,detail_json,actor,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$pid,$from,$to,DB::json($detail),$actor]);
 }

 // ------------------------------------------------------------------------------------------------ payouts (signer boundary)
 /** config/obsidian-payout.local.php (never committed; see config/obsidian-payout.example.php). Disabled by default. */
 public static function payoutConfig(): array {
  static $c=null;if($c!==null)return $c;$file=dirname(__DIR__).'/config/obsidian-payout.local.php';$raw=is_file($file)?(require $file):[];
  $raw=is_array($raw)?$raw:[];
  return $c=['enabled'=>!empty($raw['enabled']),'dry_run'=>!array_key_exists('dry_run',$raw)||!empty($raw['dry_run']),'network'=>($raw['network']??'mainnet')==='testnet'?'testnet':'mainnet',
   'signer_url'=>(string)($raw['signer_url']??''),'signer_secret'=>(string)($raw['signer_secret']??''),
   'jetton_master'=>(string)($raw['jetton_master']??'EQCxE6mUtQJKFnGfaROTKOt1lZbDiiX1kCixRv7Nw2Id_sDs'),'batch'=>max(1,min(20,(int)($raw['batch']??5)))];
 }
 private static function signer(string $path,array $body): array {
  $c=self::payoutConfig();$ts=(string)time();$json=DB::json($body);
  $sig=hash_hmac('sha256',$ts.'.'.$json,$c['signer_secret']);
  $url=rtrim($c['signer_url'],'/').$path;$headers=['Content-Type: application/json','X-Waiz-Timestamp: '.$ts,'X-Waiz-Signature: '.$sig];
  // cURL first: shared hosting often disables allow_url_fopen.
  if(function_exists('curl_init')){$h=curl_init($url);curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$json,CURLOPT_HTTPHEADER=>$headers,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>5]);$raw=curl_exec($h);}
  else $raw=@file_get_contents($url,false,stream_context_create(['http'=>['method'=>'POST','timeout'=>15,'ignore_errors'=>true,'header'=>implode("\r\n",$headers)."\r\n",'content'=>$json]]));
  if($raw===false)throw new \RuntimeException('signer unreachable');
  $out=json_decode($raw,true);if(!is_array($out))throw new \RuntimeException('signer reply unreadable');return $out;
 }
 private static function move(array $po,string $to,array $detail,string $actor='worker',array $set=[]): void {
  $cols='status=?,updated_at=UTC_TIMESTAMP()';$args=[$to];foreach($set as $k=>$v){$cols.=",{$k}=?";$args[]=$v;}$args[]=$po['id'];$args[]=$po['status'];
  if(DB::run("UPDATE pe_obs_payouts SET {$cols} WHERE id=? AND status=?",$args)->rowCount())self::event((int)$po['id'],(string)$po['status'],$to,$detail,$actor);
 }
 /** Paid only after the signer reports the jetton transfer CONFIRMED on chain (amount, destination, not bounced). */
 private static function markPaid(array $po,string $tx,string $actor): void {
  DB::tx(function()use($po,$tx,$actor){
   $row=DB::one('SELECT * FROM pe_obs_payouts WHERE id=? FOR UPDATE',[$po['id']]);if(!$row||$row['status']==='paid')return;
   self::settlePaid($row,$tx,$actor,$actor==='worker'?'system:ton':'operator:'.mb_substr($actor,0,40),['tx'=>$tx]);
  });
 }
 /** The one way a payout becomes paid (inside a transaction, the row locked): the hold leaves, the cash budget follows. */
 private static function settlePaid(array $row,string $ref,string $actor,string $paidBy,array $detail): void {
  LedgerService::post('obs-paid:'.$row['public_id'],(int)$row['user_id'],'obs_withdrawal_paid',[['hold:obs-'.$row['public_id'],'obsidian',-(int)$row['units']],['system:paid','obsidian',(int)$row['units']]],['tx'=>$ref]);
  DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='cash'",[(int)$row['net_micro']*1000]);
  if(DB::run('UPDATE pe_obs_payouts SET status=?,tx_hash=?,paid_at=UTC_TIMESTAMP(),paid_by=?,updated_at=UTC_TIMESTAMP() WHERE id=? AND status=?',['paid',$ref,$paidBy,$row['id'],$row['status']])->rowCount()!==1)
   throw new \DomainException('The payout changed meanwhile — reload and check again.');
  self::event((int)$row['id'],(string)$row['status'],'paid',$detail,$actor);
  $method=(string)($row['method']??'TON');
  $what=$method!=='TON'&&$row['payout_minor']!==null?'₱'.number_format((int)$row['payout_minor']/100,2).' via '.$method:number_format((int)$row['net_micro']/1e6,2).' USDT';
  ProductService::notify((int)$row['user_id'],'Obsidian withdrawal paid',$what.' arrived at '.$row['address_masked'].'.');
 }
 /**
  * Paid by an operator by hand (owner, 2026-11-14): a GCash / Maya / PayPal payout (with its payment reference), or a TON
  * payout the operator sent from their own wallet instead of the system wallet (with that transfer's hash). Only a payout
  * the system wallet has not sent: held, queued, waiting for funds, or proven never sent. The row is locked, so the
  * automatic sender cannot take it at the same moment — and once it is paid the sender never records a message for it.
  */
 private static function manualPay(int $id,string $ref,string $actor,string $reason): void {
  DB::tx(function()use($id,$ref,$actor,$reason){
   $row=DB::one('SELECT * FROM pe_obs_payouts WHERE id=? FOR UPDATE',[$id]);if(!$row)throw new \DomainException('Payout not found.');
   if($row['status']==='paid')throw new \DomainException('This payout is already paid.');
   if(!in_array($row['status'],['held','queued','needs_funding','rejected_before_send'],true))
    throw new \DomainException('The system wallet may be sending this payout right now ('.$row['status'].'). Check the wallet history, then use "Mark paid" or "Refund".');
   $method=(string)($row['method']??'TON');
   if($method==='TON'){$tx=TonJobService::txHash($ref);if($tx==='')throw new \DomainException('Enter the transaction hash of the USDT you sent (64 characters, or the Tonviewer link).');$ref=$tx;}
   else{$ref=trim($ref);if(mb_strlen($ref)<4||mb_strlen($ref)>100)throw new \DomainException('Enter the '.$method.' reference number of the payment you sent.');}
   self::settlePaid($row,$ref,$actor,'operator:'.mb_substr($actor,0,40),['ref'=>$ref,'by_hand'=>true,'method'=>$method,'reason'=>$reason]);
  });
 }
 /** The full destination of a payout, for the operator who pays it by hand. Audited. */
 public static function revealPayout(int $id,string $actor,string $reason): array {
  if(mb_strlen(trim($reason))<5)throw new \DomainException('Enter an audit reason.');
  $row=DB::one('SELECT * FROM pe_obs_payouts WHERE id=?',[$id]);if(!$row)throw new \DomainException('Payout not found.');
  $d=WalletService::decrypt((string)$row['address_cipher']);$method=(string)($row['method']??'TON');
  $memo=$row['memo_cipher']?(string)(WalletService::decrypt((string)$row['memo_cipher'])['memo']??''):'';
  $qr='';if(!empty($d['qr'])){require_once dirname(__DIR__,2).'/shared/payout-qr.php';$qr=\waizPayoutQrPublicUrl((string)$d['qr']);}
  ProductService::audit($actor,'obs_destination_reveal',$reason,['payout'=>$id]);
  return ['id'=>$id,'method'=>$method,'account'=>(string)($method==='TON'?($d['address']??''):($d['account']??'')),'name'=>(string)($d['name']??$row['account_name']??''),'memo'=>$memo,'qr'=>$qr,
   'amount'=>$method==='TON'?number_format((int)$row['net_micro']/1e6,6,'.','').' USDT':'₱'.number_format((int)$row['payout_minor']/100,2),'status'=>(string)$row['status']];
 }
 /** Refund once, only after a failure is PROVEN (never on a timeout or an uncertain broadcast). */
 public static function refund(int $payoutId,string $actor,string $why): void {
  DB::tx(function()use($payoutId,$actor,$why){
   $row=DB::one('SELECT * FROM pe_obs_payouts WHERE id=? FOR UPDATE',[$payoutId]);if(!$row)throw new \DomainException('Payout not found.');
   if($row['status']==='refunded')return;if(!in_array($row['status'],['queued','held','failed_confirmed','needs_funding','rejected_before_send'],true))throw new \DomainException('Only a payout that was never sent, or a proven failure, can be refunded.');
   LedgerService::post('obs-refund:'.$row['public_id'],(int)$row['user_id'],'obs_withdrawal_refund',[['hold:obs-'.$row['public_id'],'obsidian',-(int)$row['units']],['user:'.$row['user_id'],'obsidian',(int)$row['units']]],['why'=>$why]);
   self::move($row,'refunded',['why'=>$why],$actor);
   ProductService::notify((int)$row['user_id'],'Obsidian withdrawal returned','Your '.number_format((int)$row['units']/self::UNITS,4).' OBS are back in your balance. '.$why);
  });
 }
 /** The worker: queued → signing → submitted → confirming → paid, through the private signer. */
 public static function payoutWork(): array {
  Schema::ensure();   // outside any transaction: the scheduler may be the first caller after an upload (044 adds method)
  if(Ton\TonPayout::connected())return self::walletWork();   // a payout wallet connected in the dashboard (2026-11-13)
  $c=self::payoutConfig();$out=['sent'=>0,'checked'=>0,'mode'=>$c['enabled']?($c['dry_run']?'dry-run':'live'):'disabled'];
  if(!$c['enabled']||$c['signer_url']===''||strlen($c['signer_secret'])<32)return $out;
  $p=self::policy();
  // Payouts set to the operator's own wallet (2026-11-14) send nothing new; GCash/Maya/PayPal are never sent here.
  $send=Ton\TonPayout::source()==='manual'?[]:DB::all("SELECT * FROM pe_obs_payouts WHERE status='queued' AND method='TON' AND (next_try_at IS NULL OR next_try_at<=UTC_TIMESTAMP()) ORDER BY id LIMIT ".$c['batch']);
  foreach($send as $po){
   // The last check right before money moves (2026-11-13): if the player's Obsidian no longer adds up — a bug, a
   // tampered balance, an odd credit — the payout goes back to review instead of to the signer.
   $why=self::integrity((int)$po['user_id'],$p);
   if($why!==''){self::move($po,'held',['reason'=>$why,'stage'=>'before send'],'worker',['last_error'=>substr('held: '.$why,0,250)]);$out['held']=($out['held']??0)+1;continue;}
   $dest=WalletService::decrypt((string)$po['address_cipher'])['address']??'';$memo=$po['memo_cipher']?(WalletService::decrypt((string)$po['memo_cipher'])['memo']??''):'';
   self::move($po,'signing',['dry_run'=>$c['dry_run']]);$po['status']='signing';
   try{$r=self::signer('/v1/transfer',['job'=>$po['public_id'],'query_id'=>$po['query_id'],'network'=>$c['network'],'jetton_master'=>$c['jetton_master'],'destination'=>$dest,'memo'=>$memo,'amount_micro'=>(string)$po['net_micro'],'dry_run'=>$c['dry_run']]);}
   catch(\Throwable $e){self::move($po,'uncertain',['error'=>$e->getMessage()],'worker',['last_error'=>substr($e->getMessage(),0,250),'attempts'=>(int)$po['attempts']+1]);continue;}
   $state=(string)($r['state']??'');
   if($state==='submitted'){self::move($po,'confirming',['message_hash'=>$r['message_hash']??''],'worker',['message_hash'=>substr((string)($r['message_hash']??''),0,100),'attempts'=>(int)$po['attempts']+1]);$out['sent']++;}
   elseif($state==='dry_run'){self::move($po,'queued',['dry_run'=>true,'built'=>$r['summary']??null],'worker',['last_error'=>'dry-run: built, not sent','next_try_at'=>gmdate('Y-m-d H:i:s',time()+3600)]);}
   elseif($state==='rejected_before_send'){self::move($po,'rejected_before_send',['reason'=>$r['reason']??''],'worker',['last_error'=>substr((string)($r['reason']??''),0,250)]);}
   elseif($state==='needs_funding'){self::move($po,'needs_funding',['reason'=>$r['reason']??''],'worker',['next_try_at'=>gmdate('Y-m-d H:i:s',time()+900)]);}
   else self::move($po,'uncertain',['reply'=>$r],'worker',['last_error'=>'unexpected signer reply']);
  }
  // Confirmation: the signer checks the whole transfer path (jetton, amount, recipient, not bounced, final).
  foreach(DB::all("SELECT * FROM pe_obs_payouts WHERE status IN ('confirming','uncertain') AND updated_at<=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 20 SECOND) ORDER BY id LIMIT 20") as $po){
   try{$r=self::signer('/v1/status',['job'=>$po['public_id'],'query_id'=>$po['query_id']]);}catch(\Throwable $e){continue;}
   $out['checked']++;$state=(string)($r['state']??'');
   if($state==='confirmed'&&!empty($r['tx_hash'])&&(string)($r['amount_micro']??'')===(string)$po['net_micro'])self::markPaid($po,(string)$r['tx_hash'],'worker');
   elseif($state==='failed_confirmed')self::move($po,'failed_confirmed',['reply'=>$r]);
   // The signer PROVED the message was never processed (its valid-until passed and it is not in the wallet's history):
   // nothing left the wallet, so an operator may retry it or return the OBS.
   elseif($state==='expired')self::move($po,'rejected_before_send',['reason'=>'expired before the network processed it — never sent','reply'=>$r],'worker',['last_error'=>'expired, never sent']);
   elseif($state==='not_found'&&$po['status']==='uncertain'&&empty($po['message_hash']))self::move($po,'queued',['reason'=>'signer never received it'],'worker',['next_try_at'=>gmdate('Y-m-d H:i:s',time()+120)]);
  }
  return $out;
 }
 /**
  * The built-in sender (2026-11-13): PHP signs with the dashboard-connected wallet. One message in flight at a time
  * (one seqno), confirmations first, at most one new payout per run. Every payout is emulated by the wallet contract
  * before it is broadcast; Test mode stops there. The row records the message hash, seqno and lifetime BEFORE the
  * broadcast, so a crash or timeout is settled by the chain (trace or proven expiry) — never by a second send.
  */
 private static function walletWork(): array {
  $wallet=Ton\TonPayout::stored();$live=($wallet['mode']??'test')==='live';
  $out=['sent'=>0,'tested'=>0,'checked'=>0,'held'=>0,'mode'=>$live?'live':'test','driver'=>'wallet'];
  if((int)(DB::one("SELECT GET_LOCK('pald_obs_sender',0) l")['l']??0)!==1)return $out;
  try{
   // A payout left in 'signing' with no message recorded was never broadcast (broadcast only follows that record, and
   // this lock means no other run is between the two): it goes back to the queue instead of waiting forever.
   foreach(DB::all("SELECT * FROM pe_obs_payouts WHERE status='signing' AND COALESCE(message_hash,'')='' AND updated_at<=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE) LIMIT 10") as $po)
    self::move($po,'queued',['reason'=>'interrupted before broadcast — never sent'],'worker',['last_error'=>'interrupted before broadcast — never sent; retrying','next_try_at'=>null]);
   try{TonJobService::recoverInterrupted();}catch(\Throwable $e){error_log('TON jobs recover: '.$e->getMessage());}
   foreach(DB::all("SELECT * FROM pe_obs_payouts WHERE status IN ('signing','confirming','uncertain') AND COALESCE(message_hash,'')<>'' AND valid_until IS NOT NULL AND updated_at<=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 SECOND) ORDER BY id LIMIT 10") as $po){
    try{$r=Ton\TonPayout::confirm($po);}catch(\Throwable $e){continue;}
    $out['checked']++;
    if($r['state']==='confirmed')self::markPaid($po,(string)$r['tx_hash'],'worker');
    elseif($r['state']==='failed_confirmed')self::move($po,'failed_confirmed',['reason'=>$r['reason']??'','tx'=>$r['tx_hash']??''],'worker',['last_error'=>substr((string)($r['reason']??''),0,250)]);
    elseif($r['state']==='expired')self::move($po,'rejected_before_send',['reason'=>'expired before the network processed it — never sent'],'worker',['last_error'=>'expired, never sent']);
    elseif($r['state']==='mismatch')DB::run('UPDATE pe_obs_payouts SET last_error=? WHERE id=?',['CHECK BY HAND: '.substr((string)$r['reason'],0,200),$po['id']]);
   }
   // Other apps' payouts (Hearnify's Withdraw now, 2026-11-13) share this wallet and this one-message-in-flight rule.
   try{$out['checked']+=TonJobService::confirmInFlight();}catch(\Throwable $e){error_log('TON jobs confirm: '.$e->getMessage());}
   // Pald Earn's own TON withdrawals an operator approved settle right here (paid, or the Blue returned once).
   try{$out['settled']=TonJobService::settlePald();}catch(\Throwable $e){error_log('TON jobs settle: '.$e->getMessage());}
   // Payouts set to the operator's own wallet (owner, 2026-11-14: "if the system wallet has no balance, the admin uses his
   // own wallet"): what is already on its way settles above; nothing new leaves the system wallet.
   if(Ton\TonPayout::source()==='manual'){$out['source']='manual';return $out;}
   if($live&&(DB::one("SELECT id FROM pe_obs_payouts WHERE status IN ('signing','confirming','uncertain') AND COALESCE(message_hash,'')<>'' LIMIT 1")||TonJobService::inFlight()))return $out;
   $p=self::policy();$broadcast=false;
   // GCash / Maya / PayPal payouts are paid by hand and never queued; the method check is a second lock on that door.
   foreach(DB::all("SELECT * FROM pe_obs_payouts WHERE status='queued' AND method='TON' AND (next_try_at IS NULL OR next_try_at<=UTC_TIMESTAMP()) ORDER BY id LIMIT 1") as $po){
    $why=self::integrity((int)$po['user_id'],$p);
    if($why!==''){self::move($po,'held',['reason'=>$why,'stage'=>'before send'],'worker',['last_error'=>substr('held: '.$why,0,250)]);$out['held']++;continue;}
    $dest=WalletService::decrypt((string)$po['address_cipher'])['address']??'';$memo=$po['memo_cipher']?(WalletService::decrypt((string)$po['memo_cipher'])['memo']??''):'';
    self::move($po,'signing',['mode'=>$out['mode']]);$po['status']='signing';
    try{$r=Ton\TonPayout::prepare($po,(string)$dest,(string)$memo,$p);}
    catch(\Throwable $e){self::move($po,'queued',['error'=>$e->getMessage()],'worker',['last_error'=>substr('not sent: '.$e->getMessage(),0,250),'next_try_at'=>gmdate('Y-m-d H:i:s',time()+900)]);continue;}
    if($r['state']==='rejected_before_send'){self::move($po,'rejected_before_send',['reason'=>$r['reason']],'worker',['last_error'=>substr($r['reason'],0,250)]);continue;}
    if($r['state']==='needs_funding'){self::move($po,'needs_funding',['reason'=>$r['reason']],'worker',['last_error'=>substr($r['reason'],0,250),'next_try_at'=>gmdate('Y-m-d H:i:s',time()+900)]);continue;}
    if(!$r['live']){self::move($po,'queued',['test'=>true,'hash'=>$r['hash']],'worker',['last_error'=>'test mode: the wallet contract accepted it — not sent','next_try_at'=>gmdate('Y-m-d H:i:s',time()+3600)]);$out['tested']++;continue;}
    // Not recorded (an operator changed the payout while it was being signed) = never broadcast: no second payment.
    if(DB::run('UPDATE pe_obs_payouts SET message_hash=?,seqno=?,valid_until=?,from_jw=?,attempts=attempts+1,updated_at=UTC_TIMESTAMP() WHERE id=? AND status=?',[$r['hash'],$r['seqno'],$r['valid_until'],$r['from_jw'],$po['id'],'signing'])->rowCount()!==1)continue;
    $broadcast=true;
    try{Ton\TonPayout::broadcast($r['message']);self::move($po,'confirming',['message_hash'=>$r['hash'],'seqno'=>$r['seqno']],'worker');$out['sent']++;}
    catch(\Throwable $e){self::move($po,'uncertain',['error'=>$e->getMessage(),'message_hash'=>$r['hash']],'worker',['last_error'=>substr('broadcast unclear: '.$e->getMessage(),0,250)]);}
   }
   // No Obsidian message went out in this run: one queued job from another app may (same seqno rule).
   if(!$broadcast){
    try{$j=TonJobService::sendOne();$out['job']=$j;if($j==='sent')$out['sent']++;elseif($j==='tested')$out['tested']++;}
    catch(\Throwable $e){$out['job']='error';error_log('TON jobs send: '.$e->getMessage());}
    // A Pald Earn job refused before sending (a bad address) is settled at once: the held Blue returns.
    if(in_array($out['job']??'',['rejected','cancelled'],true)){try{$out['settled']=($out['settled']??0)+TonJobService::settlePald();}catch(\Throwable $e){error_log('TON jobs settle: '.$e->getMessage());}}
   }
  }finally{DB::one("SELECT RELEASE_LOCK('pald_obs_sender') r");}
  return $out;
 }

 // ------------------------------------------------------------------------------------------------ home & admin
 public static function homeCard(int $uid): array {
  $p=self::policy();$now=self::nowMs();$profile=DB::profile($uid);
  $s=DB::one('SELECT MAX(ends_ms) e FROM pe_obs_sessions WHERE user_id=? AND starts_ms<=? AND ends_ms>?',[$uid,$now,$now]);
  $chainEnd=0;if(!empty($s['e'])){$sessions=self::sessions($uid,$now-1);$chainEnd=self::timeline($sessions,$now)['chain_end'];}
  $boost=DB::one('SELECT ends_ms FROM pe_obs_boosts WHERE user_id=? AND starts_ms<=? AND ends_ms>? LIMIT 1',[$uid,$now,$now]);
  return ['enabled'=>true,'convert'=>(bool)$p['enabled_convert'],'min_level'=>$p['min_level'],'level_ok'=>(int)$profile['level']>=$p['min_level'],'running'=>$chainEnd>0,'ends_ms'=>$chainEnd,'boost_ends_ms'=>(int)($boost['ends_ms']??0),'now_ms'=>$now,'up_to'=>$p['card_up_to']];
 }
 /** Move cleared operating funds into (or back out of) the mining or boost fund — the operator decides what is promised. */
 public static function fund(array $in,string $actor,string $reason): array {
  $requested=(string)($in['bucket']??'');
  if($requested==='obs-mining')throw new \DomainException('Base mining is funded by confirmed mining-ad value. An admin top-up is not required.');
  $bucket=$requested==='obs-boost'?'obs-boost':'';if($bucket==='')throw new \DomainException('Choose the boost reserve.');$dir=($in['direction']??'add')==='deduct'?'deduct':'add';
  $nano=AdService::decimalNano((string)($in['usd']??''));if($nano<=0)throw new \DomainException('Enter a positive US$ amount.');
  DB::run("INSERT IGNORE INTO pe_budgets(bucket) VALUES('operating')");DB::run('INSERT IGNORE INTO pe_budgets(bucket) VALUES(?)',[$bucket]);
  RankPrizeService::balance('operating',true);$have=RankPrizeService::balance($bucket,true);
  if($dir==='add')throw new \DomainException('Obsidian boosts are ad-funded and no longer require an admin deposit.');
  else{if($nano>$have)throw new \DomainException('That fund only holds '.number_format($have/1e9,6).' US$ that is not already promised.');
   DB::run('UPDATE pe_budgets SET available=available-? WHERE bucket=?',[$nano,$bucket]);BudgetService::add('operating',$nano);}
  ProductService::audit($actor,'obs_fund',$reason,['bucket'=>$bucket,'direction'=>$dir,'nano'=>$nano]);
  return ['bucket'=>$bucket,'available_nano'=>RankPrizeService::balance($bucket)];
 }
 /** Operator resolution of a payout: 'paid' with a reconciled transaction hash, or 'refund' after a proven failure. */
 public static function resolvePayout(array $in,string $actor,string $reason): array {
  $id=(int)($in['id']??0);$op=(string)($in['op']??'');$row=DB::one('SELECT * FROM pe_obs_payouts WHERE id=?',[$id]);if(!$row)throw new \DomainException('Payout not found.');
  if($op==='paid'){$tx=trim((string)($in['tx_hash']??''));if(strlen($tx)<16)throw new \DomainException('Enter the reconciled transaction hash.');if(!in_array($row['status'],['uncertain','confirming','signing'],true))throw new \DomainException('Only an in-flight or uncertain payout can be marked paid.');self::markPaid($row,$tx,$actor);}
  elseif($op==='refund'){
   $handPayout=($row['method']??'TON')!=='TON'||Ton\TonPayout::source()==='manual';
   $safeToReturn=$row['status']==='held'||in_array($row['status'],['needs_funding','failed_confirmed','rejected_before_send'],true)||($row['status']==='queued'&&$handPayout);
   if(!$safeToReturn&&empty($in['reconciled']))throw new \DomainException('Confirm that reconciliation ruled out a completed transfer.');
   if(in_array($row['status'],['uncertain','confirming','signing','submitted'],true))DB::tx(fn()=>self::move($row,'failed_confirmed',['reason'=>$reason],$actor));self::refund($id,$actor,$reason);
  }
  elseif($op==='requeue'){self::systemOnly($row);if(!in_array($row['status'],['needs_funding','rejected_before_send'],true))throw new \DomainException('Only a payout waiting for funds, or one that was never sent, can be retried.');DB::tx(fn()=>self::move($row,'queued',['reason'=>$reason],$actor,['next_try_at'=>null]));}
  elseif($op==='approve'){
   if($row['status']!=='held')throw new \DomainException('Only a payout waiting for review can be approved.');
   if(($row['method']??'TON')==='TON'&&Ton\TonPayout::source()!=='manual')throw new \DomainException('Use Release for a TON payout assigned to the system wallet.');
   DB::tx(fn()=>self::move($row,'queued',['reason'=>$reason,'reviewed'=>true,'manual_payment'=>true],$actor,['next_try_at'=>null]));
  }
  // Review gate: an operator approves a held payout (it joins the automatic sender) — or refunds it instead.
  elseif($op==='release'){self::systemOnly($row);if($row['status']!=='held')throw new \DomainException('Only a payout held for review can be released.');DB::tx(fn()=>self::move($row,'queued',['reason'=>$reason,'reviewed'=>true],$actor,['next_try_at'=>null]));}
  // Paid by hand (2026-11-14): GCash / Maya / PayPal with the payment reference, or TON from the operator's own wallet.
  elseif($op==='manual')self::manualPay($id,(string)($in['tx_hash']??$in['reference']??''),$actor,$reason);
  else throw new \DomainException('Choose approve, release, manual, paid, refund or requeue.');
  ProductService::audit($actor,'obs_payout_'.$op,$reason,['id'=>$id]);return ['ok'=>true];
 }
 /** Release and retry hand a payout to the automatic sender: never a hand-paid method, never while payouts are set to the
  *  operator's own wallet (the sender would not pick it up). */
 private static function systemOnly(array $row): void {
  if(($row['method']??'TON')!=='TON')throw new \DomainException(($row['method']??'This').' payouts are paid by hand: send it, then use "Paid by hand" with the reference — or refund it.');
  if(Ton\TonPayout::source()==='manual')throw new \DomainException('Payouts are set to your own wallet: send it from your wallet and use "Paid by hand" — or switch back to the system wallet first.');
 }
 public static function admin(): array {
  $now=self::nowMs();$day=self::dayKey($now);$p=self::policy();$c=self::payoutConfig();
  $b=fn(string $k)=>DB::one('SELECT available,reserved,awarded FROM pe_budgets WHERE bucket=?',[$k])?:['available'=>0,'reserved'=>0,'awarded'=>0];
  $t=fn(string $sql,array $a=[])=>(int)(DB::one($sql,$a)['n']??0);
  $urls=[];foreach($p['task_block_ids'] as $block){$secret=PartnerTaskService::secret($block);$urls[]=['block_id'=>$block,'url'=>$secret!==''?'https://waizearn.com/paldearn/api/partner-task.php?userid=[userId]&block_id='.$block.'&secret='.$secret:''];}
  $first=$urls[0]['url']??'';
  return ['policy'=>$p,'defaults'=>self::DEFAULTS,'task_reward_url'=>$first,'task_reward_urls'=>$urls,
   'funds'=>['obs-mining'=>$b('obs-mining'),'obs-boost'=>$b('obs-boost')],'cleared_available_nano'=>RankPrizeService::funding()['cleared_available_nano'],
   'today'=>['sessions'=>$t('SELECT COUNT(*) n FROM pe_obs_sessions WHERE day=?',[$day]),'miners_now'=>$t('SELECT COUNT(DISTINCT user_id) n FROM pe_obs_sessions WHERE starts_ms<=? AND ends_ms>?',[$now,$now]),
    'boosts'=>$t('SELECT COUNT(*) n FROM pe_obs_boosts WHERE day=?',[$day]),'ads'=>$t("SELECT COUNT(*) n FROM pe_obs_claims WHERE kind='ad' AND created_ms>=?",[self::dayStartMs($day)]),
    'tasks'=>$t("SELECT COUNT(*) n FROM pe_obs_claims WHERE kind='task' AND created_ms>=?",[self::dayStartMs($day)]),'half_rate'=>$t('SELECT COUNT(*) n FROM pe_obs_sessions WHERE day=? AND factor_bp<10000',[$day])],
   'liability_units'=>(string)$t("SELECT COALESCE(SUM(balance),0) n FROM pe_accounts WHERE asset='obsidian' AND owner LIKE 'user:%'"),
   'held_units'=>(string)$t("SELECT COALESCE(SUM(balance),0) n FROM pe_accounts WHERE asset='obsidian' AND owner LIKE 'hold:obs-%'"),
   'payout'=>Ton\TonPayout::connected()
     ?['mode'=>(Ton\TonPayout::stored()['mode']??'test')==='live'?'live':'test','network'=>Ton\TonPayout::stored()['network'],'signer'=>'payout wallet (dashboard)','jetton_master'=>Ton\TonPayout::stored()['jetton_master']]
     :['mode'=>$c['enabled']?($c['dry_run']?'dry-run':'live'):'disabled','network'=>$c['network'],'signer'=>$c['signer_url']!==''?'configured':'not configured','jetton_master'=>$c['jetton_master']],
   'wallet'=>Ton\TonPayout::view(),
   'payouts'=>DB::all('SELECT id,public_id,user_id,units,gross_micro,fee_micro,net_micro,method,currency,payout_minor,status,address_masked,account_name,tx_hash,paid_by,last_error,attempts,created_at,updated_at FROM pe_obs_payouts ORDER BY id DESC LIMIT 40'),
   // GCash / Maya / PayPal and TON payouts waiting for a hand payout (2026-11-14) — shown first in the admin.
   'by_hand'=>$t("SELECT COUNT(*) n FROM pe_obs_payouts WHERE status='held'"),
   // Hearnify's Withdraw now on the same wallet (2026-11-13).
   'jobs'=>(static function(){try{return TonJobService::recent(30);}catch(\Throwable $e){return [];}})(),
   'sessions'=>DB::all('SELECT s.id,s.user_id,u.username,s.day,s.ordinal,s.factor_bp,s.base_units,s.starts_ms,s.ends_ms,s.xp,s.settled_ms FROM pe_obs_sessions s JOIN pe_users u ON u.id=s.user_id ORDER BY s.starts_ms DESC LIMIT 30'),
   'worker'=>['last_sweep_ms'=>(int)(DB::one("SELECT v FROM pe_settings WHERE k='obs_sweep'")['v']??0),'now_ms'=>$now]];
 }
}

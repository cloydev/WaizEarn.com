<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * AdsGram Tasks share one app-level Task block (currently task-56534). The official
 * <adsgram-task> component shows a sponsor task (join a channel, start a bot…). AdsGram's Reward URL calls our server
 * with the player's Telegram ID ([userId]) when the task is done; that signed callback is the only thing that pays. A
 * browser 'reward' event only refreshes the card. AdsGram documents no completion ID, so each payment consumes one
 * "armed" task (armed after the player taps Open task and before the provider component is shown), with a daily limit
 * and a short per-placement gap between payments — a callback retry
 * can never pay twice. The slot is stored with each arm, so every screen uses the same AdsGram block and Reward URL
 * while retaining its existing Points amount, daily limit and goal rules. Retired block IDs remain callback-valid for
 * their existing records.
 * Goals (2026-10-31): each credit also counts toward the daily goal (slot 1 only, "Bonus task ×5"), the weekly goal
 * (every slot, "bonus task ×30") and the Pald Raffle's bonus tickets (every slot, after joining).
 */
final class PartnerTaskService {
 public const BLOCK='task-56534';
 public const SLOTS=[
  1=>['block_id'=>'task-56534','points'=>1000,'daily'=>5,'gap_seconds'=>45],
  2=>['block_id'=>'task-56795','points'=>100,'daily'=>10,'gap_seconds'=>20],
  3=>['block_id'=>'task-56796','points'=>100,'daily'=>10,'gap_seconds'=>20],
 ];
 public const PLACES=[1=>'Watch Lounge · Goals · Spin Wheel',2=>'Rankings',3=>'Pald Raffle · Piggy Boink'];
 private static ?array $cfg=null;

 /** Saved per-slot settings, including old IDs needed to accept already-issued Reward URLs. */
 private static function rawConfigs(): array {
  if(self::$cfg!==null)return self::$cfg;
  $saved=(array)(ProductService::setting('partner_tasks',[])?:[]);$old=(array)(ProductService::setting('partner_task',[])?:[]);$out=[];
  foreach(self::SLOTS as $n=>$d){
   $c=array_replace(['enabled'=>true]+$d,$n===1?$old:[],(array)($saved[$n]??[]));
   if(!preg_match('/^task-[1-9][0-9]{0,11}$/D',(string)$c['block_id']))$c['block_id']=$d['block_id'];
   $out[$n]=['slot'=>$n,'enabled'=>!empty($c['enabled']),'points'=>max(1,min(1000000,(int)$c['points'])),'daily'=>max(1,min(50,(int)$c['daily'])),'gap_seconds'=>max(0,min(3600,(int)$c['gap_seconds'])),'block_id'=>(string)$c['block_id']];
  }
  return self::$cfg=$out;
 }
 /** Current player-facing configuration: all three reward slots use slot 1's single Task block. */
 public static function configs(): array {
  $raw=self::rawConfigs();$block=(string)$raw[1]['block_id'];
  foreach($raw as $n=>$c)$raw[$n]['block_id']=$block;
  return $raw;
 }
 public static function reload(): void {self::$cfg=null;}
 public static function config(int $slot=1): array {$all=self::configs();return $all[$slot]??$all[1];}
 public static function activeBlock(): string {return (string)self::config(1)['block_id'];}
 /** Resolve current and retired configured IDs. New callback routing uses the slot saved on the armed row. */
 public static function slotOf(string $block): ?int {foreach(self::rawConfigs() as $n=>$c)if($c['block_id']===$block)return $n;return null;}
 /** Current or historical task block, used to validate signed callback retries. */
 public static function isBlock(string $block): bool {
  if(self::slotOf($block)!==null)return true;
  return (bool)DB::one('SELECT id FROM pe_partner_tasks WHERE block_id=? LIMIT 1',[$block]);
 }
 /** AdsGram sends no completion ID. Its task block can return a new task at most every 120 seconds, so this protects
  * callback attribution from a replay; it is not returned as a button cooldown. Placement cooldowns use task_scope. */
 public static function claimCallback(int $uid,string $block): bool {
  if($uid<=0||!preg_match('/^task-[1-9][0-9]{0,11}$/D',$block))return false;
  return DB::tx(function()use($uid,$block){
   DB::run("INSERT IGNORE INTO pe_task_callback_dedupe(user_id,block_id,callback_at) VALUES(?,?,'2000-01-01 00:00:00')",[$uid,$block]);
   $row=DB::one('SELECT callback_at FROM pe_task_callback_dedupe WHERE user_id=? AND block_id=? FOR UPDATE',[$uid,$block]);
   if(!$row||strtotime((string)$row['callback_at'].' UTC')>time()-120)return false;
   DB::run('UPDATE pe_task_callback_dedupe SET callback_at=UTC_TIMESTAMP() WHERE user_id=? AND block_id=?',[$uid,$block]);
   return true;
  });
 }
 public static function releaseCallback(int $uid,string $block): void {
  if($uid>0&&preg_match('/^task-[1-9][0-9]{0,11}$/D',$block))DB::run("UPDATE pe_task_callback_dedupe SET callback_at='2000-01-01 00:00:00' WHERE user_id=? AND block_id=?",[$uid,$block]);
 }
 public static function secret(?string $block=null): string {
  $s=(string)$GLOBALS['pald_config']['postback_secret'];
  return strlen($s)>=32?hash_hmac('sha256','paldearn:task:'.($block??self::config(1)['block_id']),$s):'';
 }
 /** The URL to paste into AdsGram › Task block › Reward URL (dashboard only — it carries the private key). */
 public static function rewardUrl(int $slot=1): string {
  $c=self::config($slot);$k=self::secret($c['block_id']);
  return $k===''?'':'https://waizearn.com/paldearn/api/partner-task.php?userid=[userId]&block_id='.$c['block_id'].'&secret='.$k;
 }
 public static function ready(int $slot=1): bool {$c=self::config($slot);return $c['enabled']&&self::secret($c['block_id'])!==''&&AdService::liveSwitch();}
 /** The app's one active Task block, shared across partner tasks, mining and Room Ranking. */
 public static function readyBlocks(): array {
  $block=self::activeBlock();
  return AdService::liveSwitch()&&self::secret($block)!==''?[$block]:[];
 }
 /**
  * Which area gets this player's completion of $block: 'mining' | 'room' | 'partner' | '' (api/partner-task.php).
  * The area where THIS player armed THIS block most recently wins (every area re-arms when its card opens), so a block
  * lent to mining or Room Ranking for one step never takes another area's completion, and nobody else's. With nothing
  * armed it is the block's own area, exactly as before lending existed.
  */
 public static function owner(string $block,string $tg): string {
  if(!preg_match('/^task-[1-9][0-9]{0,11}$/D',$block))return '';
  $user=preg_match('/^[1-9][0-9]{0,18}$/D',$tg)?DB::one('SELECT id FROM pe_users WHERE tg_id=?',[$tg]):null;
  if($user){
   $uid=(int)$user['id'];$best='';$age=PHP_INT_MAX;
   // Ages in milliseconds on the database clock (mining stores epoch ms; the others store UTC datetimes).
   $m=DB::one('SELECT armed_ms FROM pe_obs_tasks WHERE user_id=? AND block_id=? AND credited_ms IS NULL AND armed_ms>0 ORDER BY armed_ms DESC LIMIT 1',[$uid,$block]);
   if($m){$a=ObsidianService::nowMs()-(int)$m['armed_ms'];if($a<86400000&&$a<$age){$age=$a;$best='mining';}}
   $r=DB::one('SELECT TIMESTAMPDIFF(MICROSECOND,armed_at,UTC_TIMESTAMP(3)) a FROM pe_room_key_tasks WHERE user_id=? AND block_id=? AND credited_at IS NULL AND armed_at IS NOT NULL ORDER BY armed_at DESC LIMIT 1',[$uid,$block]);
   if($r){$a=intdiv((int)$r['a'],1000);if($a<86400000&&$a<$age){$age=$a;$best='room';}}
    $p=DB::one('SELECT TIMESTAMPDIFF(MICROSECOND,armed_at,UTC_TIMESTAMP(3)) a FROM pe_partner_tasks WHERE user_id=? AND block_id=? AND credited_at IS NULL ORDER BY armed_at DESC LIMIT 1',[$uid,$block]);
    if($p){$a=intdiv((int)$p['a'],1000);if($a<86400000&&$a<$age){$age=$a;$best='partner';}}
   if($best!=='')return $best;
  }
  if(in_array($block,ObsidianService::policy()['task_block_ids']??[],true))return 'mining';
  if(in_array($block,RoomService::config()['key_task_blocks']??[],true))return 'room';
   if(self::isBlock($block))return 'partner';
  if(ObsidianService::isTaskBlock($block))return 'mining';
  if(RoomService::isKeyTaskBlock($block))return 'room';
  return '';
 }
 /** A client's "these blocks would show done" list, reduced to well-formed block IDs. */
 public static function cleanBlocks(mixed $list): array {
  $out=[];foreach(is_array($list)?$list:[] as $b){$b=(string)$b;if(preg_match('/^task-[1-9][0-9]{0,11}$/D',$b))$out[]=$b;if(count($out)>=20)break;}
  return array_values(array_unique($out));
 }
 private static function legacyBlock(int $slot): string {return (string)(self::rawConfigs()[$slot]['block_id']??'');}
 private static function taskScope(string $scope): string {
  return in_array($scope,['watch_lounge','goals','wheel','rankings','room_ranking_bonus','raffle','piggy_boink','bonus_bubble'],true)?$scope:'watch_lounge';
 }
 private static function today(int $uid,int $slot): int {
  $legacy=self::legacyBlock($slot);return (int)(DB::one('SELECT COUNT(*) n FROM pe_partner_tasks WHERE user_id=? AND day=? AND credited_at IS NOT NULL AND (task_slot=? OR (task_slot IS NULL AND block_id=?))',[$uid,peToday(),$slot,$legacy])['n']??0);
 }
 /** Card state; arm=true prepares one payable task after an explicit open action and before the component is shown. */
 public static function state(int $uid,bool $arm=false,int $slot=1,string $scope='watch_lounge'): array {
  $slot=isset(self::SLOTS[$slot])?$slot:1;$scope=self::taskScope($scope);$c=self::config($slot);$demo=IdentityService::demoContext();
  if($arm)DB::tx(function()use($uid,$slot,$scope,$c,$demo){
   DB::profile($uid,true);
   $done=self::today($uid,$slot);
   $last=DB::one('SELECT MAX(credited_at) credited_at FROM pe_partner_tasks WHERE user_id=? AND task_scope=?',[$uid,$scope]);
   $elapsed=$last['credited_at']?time()-strtotime((string)$last['credited_at'].' UTC'):$c['gap_seconds'];
   if((!self::ready($slot)&&!$demo)||$done>=$c['daily']||$elapsed<$c['gap_seconds'])return;
   $open=DB::one('SELECT id,task_scope FROM pe_partner_tasks WHERE user_id=? AND block_id=? AND credited_at IS NULL AND armed_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) ORDER BY armed_at DESC,id DESC LIMIT 1 FOR UPDATE',[$uid,$c['block_id']]);
   // AdsGram's Reward URL has no task ID, so only one provider task may be pending — and the latest tap owns it
   // (owner, 2026-11-24): a task left open on another card moves to the card just opened, never blocks it.
   if($open)DB::run('UPDATE pe_partner_tasks SET task_slot=?,task_scope=?,day=?,armed_at=UTC_TIMESTAMP() WHERE id=?',[$slot,$scope,peToday(),$open['id']]);
   else DB::run('INSERT INTO pe_partner_tasks(user_id,block_id,task_slot,task_scope,day,armed_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$uid,$c['block_id'],$slot,$scope,peToday()]);
  });
  $done=self::today($uid,$slot);$last=DB::one('SELECT MAX(credited_at) credited_at FROM pe_partner_tasks WHERE user_id=? AND task_scope=?',[$uid,$scope]);
  $elapsed=$last['credited_at']?time()-strtotime((string)$last['credited_at'].' UTC'):$c['gap_seconds'];$wait=max(0,$c['gap_seconds']-$elapsed);
  $open=DB::one('SELECT task_scope FROM pe_partner_tasks WHERE user_id=? AND block_id=? AND credited_at IS NULL AND armed_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) ORDER BY armed_at DESC,id DESC LIMIT 1',[$uid,$c['block_id']]);
  $pendingScope=$open?self::taskScope((string)$open['task_scope']):'';$armed=$pendingScope===$scope;
  $available=(self::ready($slot)||$demo)&&$done<$c['daily']&&$wait===0;
  $msg='';
  return ['slot'=>$slot,'scope'=>$scope,'available'=>$available,'enabled'=>$c['enabled'],'block_id'=>$c['block_id'],'points'=>$c['points'],'done_today'=>$done,'daily'=>$c['daily'],
   'last_credited_at'=>$last['credited_at']??null,'cooldown_seconds'=>$wait,'pending_scope'=>$pendingScope,'armed'=>$armed,'msg'=>$msg,
   'demo'=>$demo,'sdk_url'=>'https://'.'sad.adsgram.ai/js/sad.min.js'];
 }
 /** Start the normal rewarded-ad rotation as a substitute for this exact armed partner task. */
 public static function fallbackAdAttempt(int $uid,int $slot=1,string $scope='watch_lounge'): array {
  $slot=isset(self::SLOTS[$slot])?$slot:1;$scope=self::taskScope($scope);
  return DB::tx(function()use($uid,$slot,$scope){
   $profile=DB::profile($uid,true);$c=self::config($slot);
   if(($profile['status']??'active')!=='active')throw new \DomainException('This account cannot collect task rewards right now.');
   if(!self::ready($slot))throw new \DomainException('Sponsored tasks are unavailable right now.');
   if(self::today($uid,$slot)>=$c['daily'])throw new \DomainException('You completed today’s sponsored tasks.');
   $last=DB::one('SELECT MAX(credited_at) credited_at FROM pe_partner_tasks WHERE user_id=? AND credited_at IS NOT NULL AND task_scope=?',[$uid,$scope]);
   $elapsed=$last['credited_at']?time()-strtotime((string)$last['credited_at'].' UTC'):$c['gap_seconds'];
   if($elapsed<$c['gap_seconds'])throw new \DomainException('Your next sponsored task unlocks in '.max(1,$c['gap_seconds']-$elapsed).' seconds.');
   if(!AdService::ready()&&!IdentityService::demoContext())throw new \DomainException('Rewarded ads are unavailable right now.');
   $task=DB::one('SELECT * FROM pe_partner_tasks WHERE user_id=? AND block_id=? AND credited_at IS NULL
      AND armed_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) AND task_slot=? AND task_scope=?
      ORDER BY armed_at DESC,id DESC LIMIT 1 FOR UPDATE',[$uid,$c['block_id'],$slot,$scope]);
   if(!$task)throw new \DomainException('Open the sponsored task again before watching a rewarded ad.');
   $taskId=(int)$task['id'];
   return AdService::pairAttempt($uid,'task','partner-task:'.$taskId,static function(){},function(int $seq,string $pair)use($uid,$taskId){
    $offer=LedgerService::reserve($uid,'partner-task-ad',0);if(!$offer)throw new \DomainException('This video is unavailable. Please try again.');
    $id=DB::id();
    DB::run('INSERT INTO pe_ad_attempts_v2(id,user_id,placement,team_id,week,offer_id,created_at) VALUES(?,?,?,NULL,?,?,UTC_TIMESTAMP())',[$id,$uid,'task',peWeekMonday(),$offer]);
    DB::run('INSERT INTO pe_partner_task_ads(attempt_id,user_id,task_id,pair_id,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$id,$uid,$taskId,$pair]);
    return $id;
   });
  });
 }
 /** A verified video settles the same Points, daily and weekly progress as AdsGram's signed task callback. */
 public static function grantFallbackAd(array $a,int $estimate,bool $unit=true): array {
  $link=DB::one('SELECT * FROM pe_partner_task_ads WHERE attempt_id=? FOR UPDATE',[$a['id']]);if(!$link)return ['credited'=>false];
  if($link['credited_at']!==null)return ['credited'=>true,'duplicate'=>true];
  LedgerService::release((string)$a['offer_id']);
  DB::run("UPDATE pe_ad_attempts_v2 SET status='credited',estimate_nano=?,valued_at=UTC_TIMESTAMP() WHERE id=?",[$estimate,$a['id']]);
  BudgetService::allocateAd((string)$a['id']);
  if(!$unit)return ['credited'=>true,'pair'=>'half'];
  $uid=(int)$a['user_id'];
  DB::run('UPDATE pe_partner_task_ads SET credited_at=UTC_TIMESTAMP() WHERE attempt_id=? AND credited_at IS NULL',[$a['id']]);
  DB::run('INSERT INTO pe_daily_v2(user_id,day,ads) VALUES(?,?,1) ON DUPLICATE KEY UPDATE ads=ads+1',[$uid,peToday()]);
  $task=DB::one('SELECT * FROM pe_partner_tasks WHERE id=? AND user_id=? FOR UPDATE',[(int)$link['task_id'],$uid]);
  if(!$task)return ['credited'=>true,'task_credited'=>false];
  $result=self::creditTaskLocked($task,$uid);
  return ['credited'=>true,'task_credited'=>!empty($result['matched'])]+$result;
 }
 /** Settle one task row while its user's profile and the task row are locked by the caller. */
 private static function creditTaskLocked(array $task,int $uid): array {
  if($task['credited_at']!==null)return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'duplicate'];
  $slot=(int)($task['task_slot']??0);if(!isset(self::SLOTS[$slot]))$slot=self::slotOf((string)$task['block_id'])??1;
  $c=self::config($slot);
  if(!$c['enabled'])return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'disabled'];
  if(self::today($uid,$slot)>=$c['daily'])return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'daily_limit'];
  $scope=self::taskScope((string)($task['task_scope']??'legacy'));
  $recent=DB::one('SELECT id FROM pe_partner_tasks WHERE user_id=? AND task_scope=? AND credited_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL ? SECOND) LIMIT 1',[$uid,$scope,$c['gap_seconds']]);
  if($recent)return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'duplicate'];
  if(empty($task['task_slot']))DB::run('UPDATE pe_partner_tasks SET task_slot=? WHERE id=?',[$slot,$task['id']]);
  LedgerService::reward($uid,'partner-task:'.$task['id'],'partner_task',['points'=>$c['points']],['block'=>$c['block_id']]);
  DB::run('UPDATE pe_partner_tasks SET credited_at=UTC_TIMESTAMP(),points=? WHERE id=? AND credited_at IS NULL',[$c['points'],$task['id']]);
  ProductService::notify($uid,'Partner task complete','+'.number_format($c['points']).' Points were added for your completed task.');
  DB::run('INSERT INTO pe_daily_v2(user_id,day,partner_tasks,bonus_tasks) VALUES(?,?,1,?) ON DUPLICATE KEY UPDATE partner_tasks=partner_tasks+1,bonus_tasks=bonus_tasks+VALUES(bonus_tasks)',[$uid,peToday(),$slot===1?1:0]);
  $raffle=RaffleService::taskCredited($uid);ProgressionService::autoDaily($uid);ProgressionService::syncWeeklyRaffle($uid);
  return ['status'=>200,'ok'=>true,'matched'=>true,'raffle_ticket'=>(bool)($raffle['ticket']??false)];
 }
 /** AdsGram Reward URL (GET). Always answers 200 for a well-formed, signed call so AdsGram does not retry forever. */
 public static function callback(array $q): array {
  $block=(string)($q['block_id']??'');$slot=self::slotOf($block);if($slot===null&&!self::isBlock($block))return ['status'=>400,'ok'=>false];
  $secret=self::secret($block);
  if($secret===''||!is_string($q['secret']??null)||!hash_equals($secret,$q['secret']))return ['status'=>403,'ok'=>false];
  $tg=(string)($q['userid']??'');
  if(!preg_match('/^[1-9][0-9]{0,18}$/D',$tg))return ['status'=>400,'ok'=>false];
  $user=DB::one('SELECT id FROM pe_users WHERE tg_id=?',[$tg]);
  if(!$user)return ['status'=>200,'ok'=>true,'matched'=>false];
  $uid=(int)$user['id'];
  return DB::tx(function()use($uid,$block,$slot){
   DB::profile($uid,true);
   $task=DB::one('SELECT * FROM pe_partner_tasks WHERE user_id=? AND block_id=? AND credited_at IS NULL AND armed_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY) ORDER BY armed_at DESC,id DESC LIMIT 1 FOR UPDATE',[$uid,$block]);
   if(!$task)return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'not_armed'];
   return self::creditTaskLocked($task,$uid);
  });
 }
 /** Local demo only: the stand-in for AdsGram's callback, so the card can be tried without the real network. */
 public static function demoComplete(int $uid,int $slot=1): array {
  if(!IdentityService::demoContext())throw new \RuntimeException('Not found.',404);
  $tg=(string)DB::one('SELECT tg_id FROM pe_users WHERE id=?',[$uid])['tg_id'];$c=self::config($slot);
  $secret=self::secret($c['block_id']);if($secret==='')throw new \DomainException('The local postback secret is missing.');
  return self::callback(['userid'=>$tg,'block_id'=>$c['block_id'],'secret'=>$secret]);
 }
 /** Dashboard: every slot with its masked Reward URL (the full URL only for Show / Copy) and today's numbers. */
 public static function admin(): array {
  $tasks=[];
  foreach(self::configs() as $n=>$c){$k=self::secret($c['block_id']);$legacy=self::legacyBlock($n);
    $stats=DB::one('SELECT COUNT(*) armed,COALESCE(SUM(credited_at IS NOT NULL),0) credited,COALESCE(SUM(points),0) points FROM pe_partner_tasks WHERE day=? AND (task_slot=? OR (task_slot IS NULL AND block_id=?))',[peToday(),$n,$legacy]);
    $all=DB::one('SELECT COUNT(*) credited,COALESCE(SUM(points),0) points,MAX(credited_at) last FROM pe_partner_tasks WHERE credited_at IS NOT NULL AND (task_slot=? OR (task_slot IS NULL AND block_id=?))',[$n,$legacy]);
   $tasks[]=['slot'=>$n,'config'=>$c,'places'=>self::PLACES[$n]??'','ready'=>self::ready($n),'secret_ok'=>$k!=='','reward_url'=>self::rewardUrl($n),
    'reward_mask'=>$k===''?'Postback secret missing':'https://waizearn.com/paldearn/api/partner-task.php?userid=[userId]&block_id='.$c['block_id'].'&secret=••••••••••••',
    'today'=>['armed'=>(int)($stats['armed']??0),'credited'=>(int)($stats['credited']??0),'points'=>(int)($stats['points']??0)],
    'total'=>['credited'=>(int)($all['credited']??0),'points'=>(int)($all['points']??0),'last'=>$all['last']??null]];}
  // 'config' … 'total' of slot 1 stay at the top level for older dashboard code.
  return $tasks[0]+['tasks'=>$tasks];
 }
 public static function save(array $in,string $actor,string $reason): array {
   $slot=(int)($in['slot']??1);if(!isset(self::SLOTS[$slot]))throw new \DomainException('Choose task 1, 2 or 3.');$c=self::rawConfigs()[$slot];
  foreach(['points'=>[1,1000000],'daily'=>[1,50],'gap_seconds'=>[0,3600]] as $k=>[$min,$max])if(array_key_exists($k,$in)){$v=(int)$in[$k];if($v<$min||$v>$max)throw new \DomainException(ucfirst(str_replace('_',' ',$k)).' must be '.$min.'–'.$max.'.');$c[$k]=$v;}
  if(array_key_exists('enabled',$in))$c['enabled']=!empty($in['enabled']);
   if(array_key_exists('block_id',$in)){
    if($slot!==1)throw new \DomainException('PaldEarn uses one shared AdsGram Task block. Change its ID in Task 1 settings only.');
    $b=trim((string)$in['block_id']);if(!preg_match('/^task-[1-9][0-9]{0,11}$/D',$b))throw new \DomainException('Enter the AdsGram Task block ID, like task-56534.');
    foreach(self::rawConfigs() as $n=>$o)if($n!==1&&$o['block_id']===$b)throw new \DomainException('That ID is still configured as a retired Task '.$n.' block. Choose a different Task block ID.');
    if($b!==self::activeBlock())DB::run('UPDATE pe_partner_tasks SET task_slot=1 WHERE task_slot IS NULL AND block_id=?',[self::activeBlock()]);
    $c['block_id']=$b;}
  if($slot===1&&$c['block_id']!==self::activeBlock()&&(ObsidianService::isTaskBlock($c['block_id'])||RoomService::isKeyTaskBlock($c['block_id'])))throw new \DomainException('That ID has historical Mining or Room task records. Choose a fresh AdsGram Task block ID.');
  $all=(array)(ProductService::setting('partner_tasks',[])?:[]);unset($c['slot']);$all[$slot]=$c;
  ProductService::set('partner_tasks',$all,$actor,$reason);self::reload();return self::admin();
 }
}

<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Key Rooms (2026-10-29). Eight rooms a day in Asia/Manila time: Room 1 opens 12:00 AM, then one every 3 hours, each
 * open for 3 hours.
 * Play:    one room a day: the player JOINS the room that is open (2026-10-30: an explicit Join — before it there is no
 *          video button and no key). Room videos (Monetag ↔ AdsGram on the shared turn, one every ad_cooldown seconds)
 *          then collect keys at a rising cost: key_costs, then key_cycle repeating. The first two keys need ads only;
 *          every later key needs one signed AdsGram task as well. min_keys put the player in the room's ranking.
 * Level:   Room Ranking is for Level 10+ players (the Level II crest, operator 2026-10-30); it is a daily ranking of its
 *          own, separate from the Global ranking tabs.
 * Prizes:  when a room closes, the top `winners` by keys (the earlier key wins a tie) get
 *          · their place's base prize (default 5, 4, 3, 2, 1, 0.5, 0.4, 0.3, 0.2, 0.1 Blue + Iron, operator
 *            2026-10-30), reserved when the room OPENS from the 'rooms' fund, then (base_fallback) from operating funds —
 *            only what they hold, scaled down evenly when short, so a room never shows a prize it cannot pay;
 *          · an equal share of the room's growth: growth_pct of every confirmed room video's value (1,000 videos = $1 at
 *            the default $0.001 a video). Only this room's videos grow it — games and other ad buttons never do.
 *          Unfilled base goes back to the fund; growth without winners (and rounding dust) carries to the next room.
 */
final class RoomService {
 public const KEY_TASK_BLOCK='task-60125';
 public const DEFAULTS=['version'=>3,'enabled'=>true,'min_keys'=>3,'min_level'=>10,'winners'=>10,'base_blue'=>[5,4,3,2,1,0.5,0.4,0.3,0.2,0.1],'iron'=>[50,45,40,35,30,25,20,15,10,5],
  'base_fallback'=>true,'key_costs'=>[1,2,3,4,4,3,4,3,4,5,4,5,6,5,4,5,4,3],'key_cycle'=>[4,5,6,5,4,3],'ad_cooldown'=>80,'growth_pct'=>100,'key_task_blocks'=>[self::KEY_TASK_BLOCK]];
 public const SLOTS=8,HOURS=3,OFFSET=28800; // Asia/Manila = UTC+8 all year (no daylight saving)
 /** Joining closes this many seconds before a room ends (too late to collect a key). */
 public const JOIN_CLOSE=60;
 private static ?array $cfg=null;

 public static function config(): array {
  if(self::$cfg!==null)return self::$cfg;
  try{return self::$cfg=self::normalize(array_replace(self::DEFAULTS,self::upgrade((array)ProductService::setting('rooms',[]))));}
  catch(\DomainException){return self::$cfg=self::normalize(self::DEFAULTS);}
 }
 /** Upgrade old room settings and enforce the requested first-three-key ad thresholds. */
 private static function upgrade(array $s): array {
  if(!$s)return $s;
  if((int)($s['version']??1)<2){$s['base_blue']=self::DEFAULTS['base_blue'];$s['min_level']=self::DEFAULTS['min_level'];$s['base_fallback']=true;}
  if(!isset($s['key_task_blocks']))$s['key_task_blocks']=[self::KEY_TASK_BLOCK];
  $s['version']=3;return $s;
 }
 public static function reload(): void {self::$cfg=null;}
 /** Validated settings; throws a DomainException naming the field that is wrong. */
 public static function normalize(array $c): array {
  $ints=static function($v,int $min,int $max,int $maxLen,string $what): array {
   if(is_string($v))$v=preg_split('/[\s,]+/',trim($v),-1,PREG_SPLIT_NO_EMPTY);$out=[];
   foreach(array_values((array)$v) as $x){if(!is_numeric($x)||(int)$x!=$x||(int)$x<$min||(int)$x>$max)throw new \DomainException($what.': each number must be '.$min.'–'.$max.'.');$out[]=(int)$x;}
   if(!$out||count($out)>$maxLen)throw new \DomainException($what.' needs 1–'.$maxLen.' numbers.');return $out;};
  // Blue per place may have cents (0.5, 0.4 …): up to 2 decimals.
  $dec=static function($v,string $what): array {
   if(is_string($v))$v=preg_split('/[\s,]+/',trim($v),-1,PREG_SPLIT_NO_EMPTY);$out=[];
   foreach(array_values((array)$v) as $x){if(!is_numeric($x)||(float)$x<0||(float)$x>100000||abs(round((float)$x*100)-(float)$x*100)>1e-6)throw new \DomainException($what.': each amount must be 0–100,000 Blue with at most 2 decimals.');$out[]=round((float)$x,2);}
   if(!$out||count($out)>20)throw new \DomainException($what.' needs 1–20 amounts.');return array_map(fn($b)=>floor($b)==$b?(int)$b:$b,$out);};
  $winners=max(1,min(20,(int)$c['winners']));
  $blue=array_slice(array_pad($dec($c['base_blue'],'Base Blue per place'),$winners,0),0,$winners);
  $iron=array_slice(array_pad($ints($c['iron'],0,1000000,20,'Iron per place'),$winners,0),0,$winners);
  $costs=$ints($c['key_costs'],1,50,60,'Videos per key');$costs[0]=1;$costs[1]=2;$costs[2]=3;$costs=array_slice(array_values($costs),0,60);
  // AdsGram permits one Task block per app. Key tasks share the PaldEarn
  // block, while pe_room_key_tasks keeps the owning room/key for callbacks.
  $blocks=[PartnerTaskService::activeBlock()];
  return ['version'=>3,'enabled'=>!empty($c['enabled']),'min_keys'=>max(1,min(50,(int)$c['min_keys'])),'min_level'=>max(1,min(50,(int)($c['min_level']??10))),'winners'=>$winners,'base_blue'=>$blue,'iron'=>$iron,'base_fallback'=>!empty($c['base_fallback']),
   'key_costs'=>$costs,'key_cycle'=>$ints($c['key_cycle'],1,50,24,'Repeating key cycle'),'key_task_blocks'=>$blocks,
   'ad_cooldown'=>max(0,min(3600,(int)$c['ad_cooldown'])),'growth_pct'=>max(0,min(100,(int)$c['growth_pct']))];
 }
 private static function iso(int $t): string {return gmdate('Y-m-d\TH:i:s\Z',$t);}
 private static function ts(?string $utc): int {return $utc?(int)strtotime($utc.' UTC'):0;}

 // ---------------------------------------------------------------- time & keys
 /** The slot at a moment: Manila day, slot 0–7, start and end as UTC timestamps. */
 public static function slotAt(int $ts): array {$local=$ts+self::OFFSET;$day=gmdate('Y-m-d',$local);$slot=intdiv((int)gmdate('G',$local),self::HOURS);[$s,$e]=self::slotTimes($day,$slot);return ['day'=>$day,'slot'=>$slot,'starts'=>$s,'ends'=>$e];}
 public static function slotTimes(string $day,int $slot): array {$s=(int)strtotime($day.' 00:00:00 UTC')-self::OFFSET+$slot*self::HOURS*3600;return [$s,$s+self::HOURS*3600];}
 /** Videos needed for key number $n (1-based): the list first, then the cycle repeating. */
 public static function keyCost(int $n,?array $c=null): int {$c??=self::config();$k=$c['key_costs'];if($n<=count($k))return $k[max(1,$n)-1];$cy=$c['key_cycle'];return $cy[($n-count($k)-1)%count($cy)];}
 /** Keys, progress toward the next key and its cost, from a player's confirmed videos in a room. */
 public static function keysFor(int $videos,?array $c=null): array {
  $c??=self::config();$keys=0;$left=max(0,$videos);
  while($keys<10000){$cost=self::keyCost($keys+1,$c);if($left<$cost)break;$left-=$cost;$keys++;}
  return ['keys'=>$keys,'progress'=>$left,'next'=>self::keyCost($keys+1,$c)];
 }
 /** First two keys are ad-only. Later keys wait for their own signed AdsGram task after their ad threshold. */
 private static function keyProgress(int $videos,int $keys,?array $c=null): array {
  $c??=self::config();$used=0;for($i=1;$i<=$keys;$i++)$used+=self::keyCost($i,$c);
  $next=self::keyCost($keys+1,$c);$progress=min($next,max(0,$videos-$used));
  return ['progress'=>$progress,'next'=>$next,'ad_ready'=>$progress>=$next,'task_required'=>$keys+1>=3];
 }
 private static function keyTaskBlocks(): array {return self::config()['key_task_blocks']?:[self::KEY_TASK_BLOCK];}
 private static function readyKeyTaskBlocks(): array {return array_values(array_filter(self::keyTaskBlocks(),fn($b)=>PartnerTaskService::secret($b)!==''));}
 public static function isKeyTaskBlock(string $block): bool {
  if($block==='' )return false;if(in_array($block,self::keyTaskBlocks(),true))return true;
  return (bool)DB::one('SELECT room_id FROM pe_room_key_tasks WHERE block_id=? LIMIT 1',[$block]);
 }
 private static function keyTaskReady(?string $block=null): bool {return AdService::liveSwitch()&&($block!==null?(self::isKeyTaskBlock($block)&&PartnerTaskService::secret($block)!==''):(bool)self::readyKeyTaskBlocks());}
 private static function keyTaskBlockFor(int $keyNo): string {$pool=self::readyKeyTaskBlocks();return $pool?($pool[max(0,$keyNo-3)%count($pool)]):self::keyTaskBlocks()[max(0,$keyNo-3)%count(self::keyTaskBlocks())];}
 /** AdsGram Reward URL callback for one currently armed Room Ranking key; callback retries are idempotent. */
 public static function keyTaskCallback(array $q): array {
  $block=(string)($q['block_id']??'');$secret=self::isKeyTaskBlock($block)?PartnerTaskService::secret($block):'';
  if($secret==='')return ['status'=>400,'ok'=>false];
  if($secret===''||!is_string($q['secret']??null)||!hash_equals($secret,$q['secret']))return ['status'=>403,'ok'=>false];
  $tg=(string)($q['userid']??'');if(!preg_match('/^[1-9][0-9]{0,18}$/D',$tg))return ['status'=>400,'ok'=>false];
  $user=DB::one('SELECT id FROM pe_users WHERE tg_id=?',[$tg]);if(!$user)return ['status'=>200,'ok'=>true,'matched'=>false];$uid=(int)$user['id'];
  return DB::tx(function()use($uid,$block){
   DB::profile($uid,true);$room=DB::one("SELECT p.*,r.id live_room_id,r.ends_at FROM pe_room_players p JOIN pe_rooms r ON r.id=p.room_id WHERE p.user_id=? AND r.day=? AND r.status='live' AND r.ends_at>UTC_TIMESTAMP() FOR UPDATE",[$uid,peToday()]);
   if(!$room)return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'no_live_room'];
   $c=self::config();$progress=self::keyProgress((int)$room['videos'],(int)$room['key_count'],$c);
   if(!$progress['ad_ready']||!$progress['task_required'])return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'ads_not_ready'];
   $keyNo=(int)$room['key_count']+1;
   $task=DB::one('SELECT * FROM pe_room_key_tasks WHERE room_id=? AND user_id=? AND key_no=? FOR UPDATE',[$room['live_room_id'],$uid,$keyNo]);
   if(!$task||empty($task['armed_at'])||!empty($task['block_id'])&&!hash_equals((string)$task['block_id'],$block)){
    $previous=DB::one('SELECT key_no FROM pe_room_key_tasks WHERE room_id=? AND user_id=? AND block_id=? AND credited_at IS NOT NULL AND key_no<=? ORDER BY key_no DESC LIMIT 1',[$room['live_room_id'],$uid,$block,$room['key_count']]);
    if($previous)return ['status'=>200,'ok'=>true,'matched'=>true,'duplicate'=>true,'key_no'=>(int)$previous['key_no'],'keys'=>(int)$room['key_count']];
    return ['status'=>200,'ok'=>true,'matched'=>false,'reason'=>'not_armed'];
   }
   if(empty($task['block_id']))DB::run('UPDATE pe_room_key_tasks SET block_id=? WHERE room_id=? AND user_id=? AND key_no=?',[$block,$room['live_room_id'],$uid,$keyNo]);
   if(!empty($task['credited_at']))return ['status'=>200,'ok'=>true,'matched'=>true,'duplicate'=>true,'key_no'=>$keyNo,'keys'=>(int)$room['key_count']];
   DB::run('UPDATE pe_room_key_tasks SET credited_at=UTC_TIMESTAMP() WHERE room_id=? AND user_id=? AND key_no=? AND credited_at IS NULL',[$room['live_room_id'],$uid,$keyNo]);
   DB::run('UPDATE pe_room_players SET key_count=?,key_at=UTC_TIMESTAMP() WHERE room_id=? AND user_id=?',[$keyNo,$room['live_room_id'],$uid]);
   return ['status'=>200,'ok'=>true,'matched'=>true,'key_no'=>$keyNo,'keys'=>$keyNo];
  });
 }
 /** Arm exactly the next uncollected key before AdsGram can call its Reward URL. */
 public static function armKeyTask(int $uid,array $avoid=[]): array {
  self::tick();$room=self::ensure();if(!$room)throw new \DomainException('There is no live Room Ranking right now.');
  $avoid=PartnerTaskService::cleanBlocks($avoid);
  return DB::tx(function()use($uid,$room,$avoid){
   $profile=DB::profile($uid,true);if(($profile['status']??'active')!=='active')throw new \DomainException('This account cannot collect room keys right now.');
   if(DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid])&&!IdentityService::demoContext())throw new \DomainException('This account cannot enter prize rooms.');
   $p=DB::one("SELECT p.*,r.status,r.ends_at FROM pe_room_players p JOIN pe_rooms r ON r.id=p.room_id WHERE p.room_id=? AND p.user_id=? FOR UPDATE",[$room['id'],$uid]);
   if(!$p||$p['status']!=='live'||self::ts($p['ends_at'])<=time())throw new \DomainException('Join the live room before collecting its keys.');
   $progress=self::keyProgress((int)$p['videos'],(int)$p['key_count']);if(!$progress['ad_ready']||!$progress['task_required'])throw new \DomainException('Watch the required room ads before starting this bonus task.');
   $keyNo=(int)$p['key_count']+1;$task=DB::one('SELECT * FROM pe_room_key_tasks WHERE room_id=? AND user_id=? AND key_no=? FOR UPDATE',[$room['id'],$uid,$keyNo]);
   if($task&&$task['credited_at'])throw new \DomainException('This key has already been collected. Refresh Room Ranking.');
   $demo=IdentityService::demoContext();$lend=$demo?[]:PartnerTaskService::readyBlocks();
   $block=(string)($task['block_id']??'');if($block===''||!self::isKeyTaskBlock($block)||(!$demo&&!self::keyTaskReady($block)))$block=self::keyTaskBlockFor($keyNo);
   // AdsGram may show a block's cached "done" for up to 2 minutes after its last task (2026-11-18): when the page names
   // this block as such, use another room block, else lend another area's ready block. If neither is fresh, this key
   // offers its rewarded-video fallback instead of inheriting a provider-wide countdown. The callback routes by latest arm.
   if(in_array($block,$avoid,true)){
    $pick=array_values(array_diff(self::readyKeyTaskBlocks(),$avoid));if(!$pick)$pick=array_values(array_diff($lend,$avoid));
    if($pick)$block=$pick[max(0,$keyNo-3)%count($pick)];
   }
   $lent=!self::isKeyTaskBlock($block)&&in_array($block,$lend,true);
   if(!$demo&&!$lent&&!self::keyTaskReady($block))throw new \DomainException('The room bonus task is not available yet. Please try again shortly.');
   if(!$task)DB::run('INSERT INTO pe_room_key_tasks(room_id,user_id,key_no,block_id,armed_at,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$room['id'],$uid,$keyNo,$block]);
   else DB::run('UPDATE pe_room_key_tasks SET block_id=?,armed_at=UTC_TIMESTAMP() WHERE room_id=? AND user_id=? AND key_no=?',[$block,$room['id'],$uid,$keyNo]);
   return ['armed'=>true,'key_no'=>$keyNo,'block_id'=>$block,'demo'=>$demo,'sdk_url'=>'https://'.'sad.adsgram.ai/js/sad.min.js',
    'pool'=>array_values(array_unique(array_merge(self::readyKeyTaskBlocks(),$lend)))];
  });
 }
 public static function demoKeyTask(int $uid,string $block=''): array {
  if(!IdentityService::demoContext())throw new \RuntimeException('Not found.',404);
  $tg=(string)(DB::one('SELECT tg_id FROM pe_users WHERE id=?',[$uid])['tg_id']??'');
  $player=DB::one('SELECT p.room_id,p.key_count FROM pe_room_players p JOIN pe_rooms r ON r.id=p.room_id WHERE p.user_id=? AND r.day=? AND r.status=\'live\' LIMIT 1',[$uid,peToday()]);
  $keyNo=(int)($player['key_count']??0)+1;
  if($block==='')$block=(string)(DB::one('SELECT block_id FROM pe_room_key_tasks WHERE room_id=? AND user_id=? AND key_no=?',[$player['room_id']??0,$uid,$keyNo])['block_id']??'');
  if($block==='')$block=self::keyTaskBlockFor($keyNo);
  return self::keyTaskCallback(['userid'=>$tg,'block_id'=>$block,'secret'=>PartnerTaskService::secret($block)]);
 }
 /** The base prize table (Blue micro + Iron per place) at a funding ratio, and its value in nano. */
 public static function baseTable(array $c,float $ratio=1.0): array {
  $out=[];$nano=0;foreach($c['base_blue'] as $i=>$b){$blue=(int)floor((int)round($b*1000000)*$ratio);$iron=(int)floor(($c['iron'][$i]??0)*$ratio);$out[]=['blue_micro'=>$blue,'iron'=>$iron];$nano+=$blue*LedgerService::VALUE['blue']+$iron*LedgerService::VALUE['iron'];}
  return [$out,$nano];
 }
 private static function move(string $from,string $to,int $nano): void {
  if($nano<=0)return;DB::run('INSERT INTO pe_budgets(bucket) VALUES(?) ON DUPLICATE KEY UPDATE bucket=bucket',[$to]);
  DB::run('UPDATE pe_budgets SET available=available-? WHERE bucket=?',[$nano,$from]);DB::run('UPDATE pe_budgets SET available=available+? WHERE bucket=?',[$nano,$to]);
 }
 private static function bucket(string $b,bool $lock=false): int {return (int)(DB::one('SELECT available FROM pe_budgets WHERE bucket=?'.($lock?' FOR UPDATE':''),[$b])['available']??0);}

 // ---------------------------------------------------------------- rooms
 /** The room open now (created on first use: its base prizes are reserved from the fund at that moment). */
 public static function ensure(?int $ts=null): ?array {
  $c=self::config();if(!$c['enabled'])return null;$s=self::slotAt($ts??time());
  $row=DB::one('SELECT * FROM pe_rooms WHERE day=? AND slot=?',[$s['day'],$s['slot']]);if($row)return $row;
  return DB::tx(function()use($c,$s){
   foreach(['rooms','rooms-carry'] as $b)DB::run('INSERT INTO pe_budgets(bucket) VALUES(?) ON DUPLICATE KEY UPDATE bucket=bucket',[$b]);
   $fund=max(0,self::bucket('rooms',true)); // the fund row lock serializes room creation
   $row=DB::one('SELECT * FROM pe_rooms WHERE day=? AND slot=?',[$s['day'],$s['slot']]);if($row)return $row;
   // The default prizes come from the rooms fund first, then (base_fallback) from operating funds.
   [,$need]=self::baseTable($c);$op=$c['base_fallback']&&$fund<$need?max(0,self::bucket('operating',true)):0;
   $ratio=$need>0?min(1.0,($fund+$op)/$need):0.0;[$table,$nano]=self::baseTable($c,$ratio);$fromRooms=min($fund,$nano);
   $carry=max(0,self::bucket('rooms-carry',true));
   DB::run('INSERT INTO pe_rooms(day,slot,starts_at,ends_at,status,base_json,base_nano,growth_nano,carry_nano,created_at) VALUES(?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',
    [$s['day'],$s['slot'],gmdate('Y-m-d H:i:s',$s['starts']),gmdate('Y-m-d H:i:s',$s['ends']),'live',DB::json($table),$nano,$carry,$carry]);
   $id=(int)DB::get()->lastInsertId();self::move('rooms','room:'.$id,$fromRooms);self::move('operating','room:'.$id,$nano-$fromRooms);self::move('rooms-carry','room:'.$id,$carry);
   return DB::one('SELECT * FROM pe_rooms WHERE id=?',[$id]);
  });
 }
 /** Settle closed rooms, then open the current one. Cheap on every call and safe from any request or the worker. */
 public static function tick(): void {
  try{$due=DB::all("SELECT id FROM pe_rooms WHERE status='live' AND ends_at<=UTC_TIMESTAMP() ORDER BY id LIMIT 24");}
  catch(\Throwable $e){error_log('Pald rooms due: '.$e->getMessage());return;}
  foreach($due as $r){try{DB::tx(fn()=>self::settle((int)$r['id']));}catch(\Throwable $e){error_log('Pald room '.(int)$r['id'].' settlement: '.$e->getMessage());}}
  try{self::ensure();}catch(\Throwable $e){error_log('Pald rooms open: '.$e->getMessage());}
 }
 /** Qualified players in board order: most keys, then who reached that count first. Excluded accounts never rank. */
 private static function board(int $room,int $min,int $limit,bool $details=false): array {
  return DB::all('SELECT p.user_id,p.key_count,p.key_at,p.videos'.($details?',u.username,pr.level,pr.telegram_photo_url photo':'').' FROM pe_room_players p'.($details?' JOIN pe_users u ON u.id=p.user_id JOIN pe_profiles pr ON pr.user_id=p.user_id':'').'
   WHERE p.room_id=? AND p.key_count>=? AND NOT EXISTS(SELECT 1 FROM pe_competition_exclusions_v2 x WHERE x.user_id=p.user_id) ORDER BY p.key_count DESC,p.key_at ASC,p.user_id ASC LIMIT '.max(1,min(200,$limit)),[$room,$min]);
 }
 private static function settle(int $id): void {
  $r=DB::one('SELECT * FROM pe_rooms WHERE id=? FOR UPDATE',[$id]);if(!$r||$r['status']!=='live'||self::ts($r['ends_at'])>time())return;
  $c=self::config();$table=json_decode((string)$r['base_json'],true)?:[];$bucket='room:'.$id;
  $winners=self::board($id,$c['min_keys'],max(1,count($table)));$n=count($winners);
  $share=$n?intdiv(intdiv(max(0,(int)$r['growth_nano']),$n),LedgerService::VALUE['blue']):0; // Blue micro each
  $basePaid=0;
  foreach($winners as $i=>$p){$base=$table[$i]??['blue_micro'=>0,'iron'=>0];$blue=(int)$base['blue_micro']+$share;$iron=(int)$base['iron'];
   $nano=$blue*LedgerService::VALUE['blue']+$iron*LedgerService::VALUE['iron'];if($nano<=0)continue;$uid=(int)$p['user_id'];
   $offer=LedgerService::reserve($uid,'room:'.$id.':'.($i+1),$nano,$bucket,7*86400);if(!$offer)throw new \LogicException('The room prize fund does not cover place '.($i+1).'.');
   LedgerService::grant($offer,$uid,'room-prize:'.$id.':'.($i+1),'room_prize',array_filter(['blue'=>$blue,'iron'=>$iron]),['room'=>$id,'day'=>$r['day'],'slot'=>(int)$r['slot'],'rank'=>$i+1,'keys'=>(int)$p['key_count']]);
   DB::run('INSERT INTO pe_room_awards(room_id,rank_no,user_id,key_count,blue_micro,iron,paid_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP())',[$id,$i+1,$uid,(int)$p['key_count'],$blue,$iron]);
   ProductService::notify($uid,'Room Ranking prize!','#'.($i+1).' in Room '.((int)$r['slot']+1).': '.rtrim(rtrim(number_format($blue/1e6,2,'.',''),'0'),'.').' Blue'.($iron?' + '.$iron.' Iron':'').' is in your wallet.');
   $basePaid+=(int)$base['blue_micro']*LedgerService::VALUE['blue']+(int)$base['iron']*LedgerService::VALUE['iron'];}
  // Leftovers: unused base back to the fund, the rest (growth without winners, rounding) on to the next room.
  $left=max(0,self::bucket($bucket,true));$back=min($left,max(0,(int)$r['base_nano']-$basePaid));
  self::move($bucket,'rooms',$back);self::move($bucket,'rooms-carry',$left-$back);
  DB::run("UPDATE pe_rooms SET status='settled',settled_at=UTC_TIMESTAMP(),players=? WHERE id=?",[(int)(DB::one('SELECT COUNT(*) n FROM pe_room_players WHERE room_id=?',[$id])['n']??0),$id]);
 }

 // ---------------------------------------------------------------- videos → keys
 /** Seconds until the next room ad, from the last completed one (the second video of a pair never waits). */
 private static function adWait(int $uid,array $c): int {
  if($c['ad_cooldown']<1)return 0;$t=DB::one("SELECT MAX(valued_at) t FROM pe_ad_attempts_v2 WHERE user_id=? AND placement='room' AND status='credited' AND ad_unit=1",[$uid])['t']??null;
  return $t?max(0,$c['ad_cooldown']-(time()-self::ts((string)$t))):0;
 }
 /** Join the room open now — once a day. Keys start at zero; joining again the same room is harmless. */
 public static function join(int $uid): array {
  self::tick();
  DB::tx(function()use($uid){
   $p=DB::profile($uid,true);$c=self::config();
   if($p['status']!=='active')throw new \DomainException('This account cannot join prize rooms right now. Your balances stay available.');
   if(!$c['enabled'])throw new \DomainException('Key Rooms are closed right now.');
   if(DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid])&&!IdentityService::demoContext())throw new \DomainException('This account cannot enter prize rooms.');
   $room=self::ensure();if(!$room)throw new \DomainException('Key Rooms are closed right now.');
   $mine=DB::one('SELECT p.room_id,r.slot FROM pe_room_players p JOIN pe_rooms r ON r.id=p.room_id WHERE p.user_id=? AND p.day=? FOR UPDATE',[$uid,$room['day']]);
   if($mine&&(int)$mine['room_id']===(int)$room['id'])return;
   if((int)($p['level']??1)<$c['min_level'])throw new \DomainException('Room Ranking opens at Level '.$c['min_level'].'. You are Level '.max(1,(int)($p['level']??1)).' — play games to level up.');
   if($mine)throw new \DomainException('You played Room '.((int)$mine['slot']+1).' today. A new room opens for you tomorrow.');
   if(self::ts($room['ends_at'])-time()<self::JOIN_CLOSE)throw new \DomainException('This room is closing. Join the next room when it opens.');
   DB::run('INSERT INTO pe_room_players(room_id,user_id,day,joined_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$room['id'],$uid,$room['day']]);
  });
  return self::state($uid);
 }
 public static function adAttempt(int $uid): array {
  self::tick();
  return DB::tx(function()use($uid){
   $p=DB::profile($uid,true);$c=self::config();
   if($p['status']!=='active')throw new \DomainException('New ad rewards are paused for this account. Your balances stay available.');
   if(!$c['enabled'])throw new \DomainException('Key Rooms are closed right now.');
   if(DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid])&&!IdentityService::demoContext())throw new \DomainException('This account cannot enter prize rooms.');
   $room=self::ensure();if(!$room)throw new \DomainException('Key Rooms are closed right now.');
   if(self::ts($room['ends_at'])-time()<20)throw new \DomainException('This room is closing. The next room opens in a moment.');
   $mine=DB::one('SELECT p.room_id,r.slot FROM pe_room_players p JOIN pe_rooms r ON r.id=p.room_id WHERE p.user_id=? AND p.day=?',[$uid,$room['day']]);
   if($mine&&(int)$mine['room_id']!==(int)$room['id'])throw new \DomainException('You played Room '.((int)$mine['slot']+1).' today. A new room opens for you tomorrow.');
   if(!$mine)throw new \DomainException('Join the room first — then every video counts toward your keys.');
   if(!AdService::ready()&&!IdentityService::demoContext())throw new \DomainException('Videos are not available right now. Please try again later.');
   // One tap = a Monetag + AdsGram pair = one room ad (2026-10-30); keys are counted in ads.
   $out=AdService::pairAttempt($uid,'room','room:'.$room['id'],function()use($uid,$c){
    $wait=self::adWait($uid,$c);if($wait>0)throw new \DomainException('Your next room video is ready in '.$wait.' seconds.');
   },function(int $seq,string $pair)use($uid,$room){
    $offer=LedgerService::reserve($uid,'room-ad',0);if(!$offer)throw new \DomainException('This video is unavailable. Please try again.');
    $id=DB::id();
    DB::run('INSERT INTO pe_ad_attempts_v2(id,user_id,placement,team_id,week,offer_id,created_at) VALUES(?,?,?,NULL,?,?,UTC_TIMESTAMP())',[$id,$uid,'room',peWeekMonday(),$offer]);
    DB::run('INSERT INTO pe_room_ads(attempt_id,room_id,user_id,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$id,$room['id'],$uid]);
    return $id;});
   return $out+['placement'=>'room','demo'=>IdentityService::demoContext()];
  });
 }
 /** Rewarded-video substitute for the exact Room key task that was just armed. */
 public static function fallbackKeyTaskAdAttempt(int $uid): array {
  self::tick();$room=self::ensure();if(!$room)throw new \DomainException('Key Rooms are closed right now.');
  return DB::tx(function()use($uid,$room){
   $profile=DB::profile($uid,true);$c=self::config();
   if(($profile['status']??'active')!=='active')throw new \DomainException('This account cannot collect room keys right now.');
   if(DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid])&&!IdentityService::demoContext())throw new \DomainException('This account cannot enter prize rooms.');
   $player=DB::one("SELECT p.*,r.status,r.ends_at FROM pe_room_players p JOIN pe_rooms r ON r.id=p.room_id WHERE p.room_id=? AND p.user_id=? FOR UPDATE",[$room['id'],$uid]);
   if(!$player||$player['status']!=='live'||self::ts($player['ends_at'])<=time())throw new \DomainException('Join the live room before collecting its keys.');
   $progress=self::keyProgress((int)$player['videos'],(int)$player['key_count'],$c);
   if(!$progress['ad_ready']||!$progress['task_required'])throw new \DomainException('Complete the room ad requirement before watching a task fallback ad.');
   $keyNo=(int)$player['key_count']+1;
   $task=DB::one('SELECT * FROM pe_room_key_tasks WHERE room_id=? AND user_id=? AND key_no=? FOR UPDATE',[$room['id'],$uid,$keyNo]);
   if(!$task||empty($task['armed_at'])||$task['credited_at'])throw new \DomainException('Open the room sponsor task again before watching a rewarded ad.');
   if(!AdService::ready()&&!IdentityService::demoContext())throw new \DomainException('Rewarded ads are unavailable right now.');
   return AdService::pairAttempt($uid,'room_task','room-task:'.$room['id'].':'.$keyNo,static function(){},function(int $seq,string $pair)use($uid,$room,$keyNo){
    $offer=LedgerService::reserve($uid,'room-task-ad',0);if(!$offer)throw new \DomainException('This video is unavailable. Please try again.');
    $id=DB::id();
    DB::run('INSERT INTO pe_ad_attempts_v2(id,user_id,placement,team_id,week,offer_id,created_at) VALUES(?,?,?,NULL,?,?,UTC_TIMESTAMP())',[$id,$uid,'room_task',peWeekMonday(),$offer]);
    DB::run('INSERT INTO pe_room_task_ads(attempt_id,user_id,room_id,key_no,pair_id,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$id,$uid,$room['id'],$keyNo,$pair]);
    return $id;
   });
  });
 }
 /** A completed fallback video pays its normal room ad value and completes the already-armed key task once. */
 public static function grantTaskFallbackAd(array $a,int $estimate,bool $unit=true): array {
  $uid=(int)$a['user_id'];$row=DB::one('SELECT * FROM pe_room_task_ads WHERE attempt_id=? FOR UPDATE',[$a['id']]);
  if(!$row)throw new \DomainException('Unknown room task video.');
  if($row['credited_at'])return ['credited'=>true,'duplicate'=>true];
  LedgerService::release($a['offer_id']);
  DB::run("UPDATE pe_ad_attempts_v2 SET status='credited',estimate_nano=?,valued_at=UTC_TIMESTAMP() WHERE id=?",[$estimate,$a['id']]);
  $c=self::config();$room=DB::one('SELECT * FROM pe_rooms WHERE id=? FOR UPDATE',[$row['room_id']]);
  $live=$room&&$room['status']==='live'&&self::ts($room['ends_at'])>time();
  $value=AdService::adValue($a);
  if((int)$a['recognized_nano']===0&&$value>0){$grow=$live?(int)floor(intdiv($value*$c['growth_pct'],100)*BudgetService::fundingShare($a)):0;
   if($grow>0){BudgetService::add('room:'.$room['id'],$grow);DB::run('UPDATE pe_rooms SET growth_nano=growth_nano+? WHERE id=?',[$grow,$room['id']]);}
   BudgetService::add('operating',$value-$grow);BudgetService::add('receivable',$value);DB::run('UPDATE pe_ad_attempts_v2 SET recognized_nano=? WHERE id=?',[$value,$a['id']]);}
  if(!$unit)return ['credited'=>true,'pair'=>'half'];
  DB::run('UPDATE pe_room_task_ads SET credited_at=UTC_TIMESTAMP() WHERE attempt_id=? AND credited_at IS NULL',[$a['id']]);
  DB::run('INSERT INTO pe_daily_v2(user_id,day,ads) VALUES(?,?,1) ON DUPLICATE KEY UPDATE ads=ads+1',[$uid,peToday()]);
  if(!$live)return ['credited'=>true,'task_credited'=>false];
  $player=DB::one('SELECT * FROM pe_room_players WHERE room_id=? AND user_id=? FOR UPDATE',[$row['room_id'],$uid]);
  $task=DB::one('SELECT * FROM pe_room_key_tasks WHERE room_id=? AND user_id=? AND key_no=? FOR UPDATE',[$row['room_id'],$uid,$row['key_no']]);
  if(!$player||!$task||$task['credited_at']||((int)$player['key_count']+1)!==(int)$row['key_no'])return ['credited'=>true,'task_credited'=>false];
  $progress=self::keyProgress((int)$player['videos'],(int)$player['key_count'],$c);
  if(!$progress['ad_ready']||!$progress['task_required'])return ['credited'=>true,'task_credited'=>false];
  DB::run('UPDATE pe_room_key_tasks SET credited_at=UTC_TIMESTAMP() WHERE room_id=? AND user_id=? AND key_no=? AND credited_at IS NULL',[$row['room_id'],$uid,$row['key_no']]);
  DB::run('UPDATE pe_room_players SET key_count=?,key_at=UTC_TIMESTAMP() WHERE room_id=? AND user_id=? AND key_count<?',[$row['key_no'],$row['room_id'],$uid,$row['key_no']]);
  return ['credited'=>true,'task_credited'=>true,'key_no'=>(int)$row['key_no'],'keys'=>(int)$row['key_no']];
 }
 /** Called by AdService::credit (inside its transaction, profile locked) for a confirmed room video. $unit = it
  *  completes an ad (both videos of its pair confirmed): only then does the player's key progress move. */
 public static function grantAd(array $a,int $estimate,bool $unit=true): array {
  $uid=(int)$a['user_id'];$row=DB::one('SELECT * FROM pe_room_ads WHERE attempt_id=? FOR UPDATE',[$a['id']]);
  if(!$row)throw new \DomainException('Unknown room video.');
  if($row['credited_at'])return ['credited'=>true,'duplicate'=>true];
  LedgerService::release($a['offer_id']);
  DB::run("UPDATE pe_ad_attempts_v2 SET status='credited',estimate_nano=?,valued_at=UTC_TIMESTAMP() WHERE id=?",[$estimate,$a['id']]);
  $c=self::config();$room=DB::one('SELECT * FROM pe_rooms WHERE id=? FOR UPDATE',[$row['room_id']]);
  $live=$room&&$room['status']==='live'&&self::ts($room['ends_at'])>time();
  // The video's value: growth_pct grows THIS room (only while it is open), the rest is operating income.
  $value=AdService::adValue($a); // a paired video is half an ad
  if((int)$a['recognized_nano']===0&&$value>0){$grow=$live?(int)floor(intdiv($value*$c['growth_pct'],100)*BudgetService::fundingShare($a)):0; // past 50 ads a day a video grows the room less
   if($grow>0){BudgetService::add('room:'.$room['id'],$grow);DB::run('UPDATE pe_rooms SET growth_nano=growth_nano+? WHERE id=?',[$grow,$room['id']]);}
   BudgetService::add('operating',$value-$grow);BudgetService::add('receivable',$value);DB::run('UPDATE pe_ad_attempts_v2 SET recognized_nano=? WHERE id=?',[$value,$a['id']]);}
  $counted=false;$key=false;$keys=0;
  if($live&&$unit){
   // Only a player who joined this room collects keys in it (the video was issued after the Join).
   $mine=DB::one('SELECT room_id FROM pe_room_players WHERE user_id=? AND day=? FOR UPDATE',[$uid,$room['day']]);
   if($mine&&(int)$mine['room_id']===(int)$room['id']){
    $p=DB::one('SELECT * FROM pe_room_players WHERE room_id=? AND user_id=? FOR UPDATE',[$room['id'],$uid]);
    $videos=(int)$p['videos']+1;$keys=(int)$p['key_count'];$key=false;
    // Keep legacy players' already-confirmed ads eligible: the first two keys are ad-only.
    $adKeys=min(2,self::keysFor($videos,$c)['keys']);$newKeys=max($keys,$adKeys);$key=$newKeys>$keys;
    DB::run('UPDATE pe_room_players SET key_at=IF(? > key_count,UTC_TIMESTAMP(),key_at),videos=?,key_count=? WHERE room_id=? AND user_id=?',[$newKeys,$videos,$newKeys,$room['id'],$uid]);$keys=$newKeys;
    DB::run('UPDATE pe_rooms SET videos=videos+1 WHERE id=?',[$room['id']]);$counted=true;}
  }
  DB::run('UPDATE pe_room_ads SET credited_at=UTC_TIMESTAMP(),provider=?,counted=? WHERE attempt_id=?',[$a['provider'],$counted?1:0,$a['id']]);
  if(!$unit)return ['credited'=>true,'pair'=>'half','counted'=>false];
  DB::run('INSERT INTO pe_daily_v2(user_id,day,ads) VALUES(?,?,1) ON DUPLICATE KEY UPDATE ads=ads+1',[$uid,peToday()]);
  ProgressionService::autoDaily($uid);
  return ['credited'=>true,'room_key'=>$key,'keys'=>$keys,'counted'=>$counted];
 }

 // ---------------------------------------------------------------- what the page shows
 private static function person(array $x,int $uid): array {
  $self=(int)$x['user_id']===$uid;$photo=trim((string)($x['photo']??''));
  return ['user_id'=>(int)$x['user_id'],'name'=>$self?(string)$x['username']:BotService::mask((string)$x['username']),'self'=>$self,'level'=>max(1,(int)($x['level']??1)),'photo'=>$photo!==''&&strlen($photo)<=2048&&preg_match('~^https://~i',$photo)?$photo:null];
 }
 /** Prize per place for a room right now: its base table plus an equal share of its growth among the qualified. */
 private static function prizeTable(array $base,int $growth,int $qualified,int $winners): array {
  $n=max(1,min($winners,$qualified));$share=intdiv(intdiv(max(0,$growth),$n),LedgerService::VALUE['blue']);
  return array_map(fn($b,$i)=>['place'=>$i+1,'blue_micro'=>(int)$b['blue_micro']+($i<$n?$share:0),'base_micro'=>(int)$b['blue_micro'],'share_micro'=>$i<$n?$share:0,'iron'=>(int)$b['iron']],$base,array_keys($base));
 }
 public static function state(int $uid): array {
  $c=self::config();if(!$c['enabled'])return ['enabled'=>false];
  $level=max(1,(int)(DB::one('SELECT level FROM pe_profiles WHERE user_id=?',[$uid])['level']??1));
  if($level<$c['min_level'])return ['enabled'=>true,'locked'=>true,'now'=>self::iso(time()),'me'=>['level'=>$level,'level_ok'=>false,'can_join'=>false,'can_play'=>false,'joined'=>false],'rules'=>['min_level'=>$c['min_level']]];
  self::tick();
  $now=time();$cur=self::slotAt($now);$day=$cur['day'];
  $rows=[];foreach(DB::all('SELECT * FROM pe_rooms WHERE day=?',[$day]) as $r)$rows[(int)$r['slot']]=$r;
  $mine=DB::one('SELECT p.*,r.slot FROM pe_room_players p JOIN pe_rooms r ON r.id=p.room_id WHERE p.user_id=? AND p.day=?',[$uid,$day]);
  [$cfgTable,$need]=self::baseTable($c);$fund=self::bucket('rooms');
  $rooms=[];
  for($s=0;$s<self::SLOTS;$s++){
   [$st,$en]=self::slotTimes($day,$s);$r=$rows[$s]??null;$status=$en<=$now?'ended':($st<=$now?'live':'upcoming');
   $x=['slot'=>$s,'no'=>$s+1,'starts_at'=>self::iso($st),'ends_at'=>self::iso($en),'status'=>$status,'id'=>$r?(int)$r['id']:null,'players'=>0,'qualified'=>0,'videos'=>$r?(int)$r['videos']:0,'mine'=>$mine&&(int)$mine['slot']===$s,'winners'=>[]];
   if($r){$cnt=DB::one('SELECT COUNT(*) n,COALESCE(SUM(key_count>=?),0) q FROM pe_room_players WHERE room_id=?',[$c['min_keys'],$r['id']]);$x['players']=(int)$cnt['n'];$x['qualified']=(int)$cnt['q'];
    $x['prizes']=self::prizeTable(json_decode((string)$r['base_json'],true)?:[],(int)$r['growth_nano'],$x['qualified'],$c['winners']);$x['growth_nano']=(int)$r['growth_nano'];$x['funded']=(int)$r['base_nano']>=$need;
    if($r['status']==='settled')foreach(DB::all('SELECT a.rank_no,a.user_id,a.key_count,a.blue_micro,a.iron,u.username,pr.level,pr.telegram_photo_url photo FROM pe_room_awards a JOIN pe_users u ON u.id=a.user_id JOIN pe_profiles pr ON pr.user_id=a.user_id WHERE a.room_id=? ORDER BY a.rank_no LIMIT 3',[$r['id']]) as $w)
     $x['winners'][]=self::person($w,$uid)+['rank'=>(int)$w['rank_no'],'keys'=>(int)$w['key_count'],'blue_micro'=>(int)$w['blue_micro'],'iron'=>(int)$w['iron']];
   }else{$x['prizes']=self::prizeTable($cfgTable,0,0,$c['winners']);$x['growth_nano']=0;$x['funded']=$status!=='ended'&&$fund>=$need;}
   $rooms[]=$x;}
  // The room open now, in detail: the board (top winners + me) and my keys.
  $live=$rows[$cur['slot']]??null;$board=[];$me=null;
  if($live){
   $q=(int)($rooms[$cur['slot']]['qualified']??0);$prizes=$rooms[$cur['slot']]['prizes'];
   foreach(self::board((int)$live['id'],$c['min_keys'],$c['winners'],true) as $i=>$x)$board[]=self::person($x,$uid)+['rank'=>$i+1,'keys'=>(int)$x['key_count'],'blue_micro'=>(int)($prizes[$i]['blue_micro']??0),'iron'=>(int)($prizes[$i]['iron']??0)];
   $p=DB::one('SELECT * FROM pe_room_players WHERE room_id=? AND user_id=?',[$live['id'],$uid]);
   if($p){$adKeys=min(2,self::keysFor((int)$p['videos'],$c)['keys']);if($adKeys>(int)$p['key_count']){DB::run('UPDATE pe_room_players SET key_at=UTC_TIMESTAMP(),key_count=? WHERE room_id=? AND user_id=? AND key_count<?',[$adKeys,$live['id'],$uid,$adKeys]);$p=DB::one('SELECT * FROM pe_room_players WHERE room_id=? AND user_id=?',[$live['id'],$uid]);}
    $k=self::keyProgress((int)$p['videos'],(int)$p['key_count'],$c);$rank=null;
    if((int)$p['key_count']>=$c['min_keys'])$rank=1+(int)DB::one('SELECT COUNT(*) n FROM pe_room_players q WHERE q.room_id=? AND q.key_count>=? AND NOT EXISTS(SELECT 1 FROM pe_competition_exclusions_v2 x WHERE x.user_id=q.user_id) AND (q.key_count>? OR (q.key_count=? AND (q.key_at<? OR (q.key_at=? AND q.user_id<?))))',[$live['id'],$c['min_keys'],$p['key_count'],$p['key_count'],$p['key_at'],$p['key_at'],$uid])['n'];
    $taskKey=(int)$p['key_count']+1;$taskRequired=$k['task_required'];$taskRow=$taskRequired?DB::one('SELECT block_id,armed_at FROM pe_room_key_tasks WHERE room_id=? AND user_id=? AND key_no=?',[$live['id'],$uid,$taskKey]):null;
    $savedBlock=(string)($taskRow['block_id']??'');$taskBlock=$taskRequired&&$savedBlock!==''&&self::isKeyTaskBlock($savedBlock)&&self::keyTaskReady($savedBlock)?$savedBlock:($taskRequired?self::keyTaskBlockFor($taskKey):'');
    $taskConfigured=$taskRequired&&(IdentityService::demoContext()||self::keyTaskReady($taskBlock));
    $taskUnlocked=$taskRequired&&$k['ad_ready'];
    $me=['keys'=>(int)$p['key_count'],'videos'=>(int)$p['videos'],'progress'=>$k['progress'],'next'=>$k['next'],'rank'=>$rank,'qualified'=>(int)$p['key_count']>=$c['min_keys'],
     'key_task'=>['key_no'=>$taskKey,'progress'=>0,'required'=>$taskRequired?1:0,'done'=>false,'unlocked'=>$taskUnlocked,'available'=>$taskUnlocked&&$taskConfigured,'configured'=>$taskConfigured,'armed'=>(bool)($taskRow['armed_at']??false),'block_id'=>$taskBlock,'demo'=>IdentityService::demoContext()],
     'prize'=>$rank&&$rank<=$c['winners']?$prizes[$rank-1]:null];}
  }
  $blocked=(bool)DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid])&&!IdentityService::demoContext();
  $level=max(1,(int)(DB::one('SELECT level FROM pe_profiles WHERE user_id=?',[$uid])['level']??1));$levelOk=$level>=$c['min_level']||$me!==null;
  // My record: every room I joined (newest first), my places and what they paid.
  $sum=DB::one('SELECT COUNT(*) n,COALESCE(SUM(blue_micro),0) blue,COALESCE(SUM(iron),0) iron,MIN(rank_no) best FROM pe_room_awards WHERE user_id=?',[$uid]);
  $recent=array_map(fn($x)=>['day'=>$x['day'],'no'=>(int)$x['slot']+1,'status'=>$x['status'],'keys'=>(int)$x['key_count'],'rank'=>$x['rank_no']!==null?(int)$x['rank_no']:null,'blue_micro'=>(int)($x['blue_micro']??0),'iron'=>(int)($x['iron']??0)],
   DB::all('SELECT r.day,r.slot,r.status,p.key_count,a.rank_no,a.blue_micro,a.iron FROM pe_room_players p JOIN pe_rooms r ON r.id=p.room_id LEFT JOIN pe_room_awards a ON a.room_id=p.room_id AND a.user_id=p.user_id WHERE p.user_id=? ORDER BY r.day DESC,r.slot DESC LIMIT 12',[$uid]));
  $record=['rooms'=>(int)(DB::one('SELECT COUNT(*) n FROM pe_room_players WHERE user_id=?',[$uid])['n']??0),'prizes'=>(int)$sum['n'],'blue_micro'=>(int)$sum['blue'],'iron'=>(int)$sum['iron'],'best'=>$sum['best']!==null?(int)$sum['best']:null,'recent'=>$recent];
  $other=$mine&&(int)$mine['slot']!==$cur['slot']?(int)$mine['slot']+1:null;
  $first=['keys'=>0,'progress'=>0,'next'=>self::keyCost(1,$c)];
  // Joined = this player is in the room open now. Before the Join there is no video button and no key progress.
  $joined=$live!==null&&$me!==null;$closing=$live===null||self::ts($live['ends_at'])-$now<self::JOIN_CLOSE;
  // Who is in the room (newest first, up to 12 faces): the live room's lobby.
  $lobby=[];if($live)foreach(DB::all('SELECT p.user_id,u.username,pr.level,pr.telegram_photo_url photo FROM pe_room_players p JOIN pe_users u ON u.id=p.user_id JOIN pe_profiles pr ON pr.user_id=p.user_id WHERE p.room_id=? AND NOT EXISTS(SELECT 1 FROM pe_competition_exclusions_v2 x WHERE x.user_id=p.user_id) ORDER BY p.joined_at DESC,p.user_id DESC LIMIT 12',[$live['id']]) as $x)$lobby[]=self::person($x,$uid);
  // A pair that stopped halfway: the next tap plays its second video at once.
  $pair=$joined&&$live?AdService::pairState($uid,'room','room:'.$live['id']):null;
  return ['enabled'=>true,'now'=>self::iso($now),'day'=>$day,'current'=>$cur['slot'],'rooms'=>$rooms,'board'=>$board,'lobby'=>$lobby,'join_close'=>self::JOIN_CLOSE,'record'=>$record,
   'me'=>($me??$first+['videos'=>0,'rank'=>null,'qualified'=>false,'prize'=>null])+['wait'=>$pair?0:self::adWait($uid,$c),'pair'=>$pair,'blocked'=>$blocked,'played_room'=>$other,'joined'=>$joined,
    'level'=>$level,'level_ok'=>$levelOk,'can_join'=>!$blocked&&!$other&&!$joined&&!$closing&&$levelOk,'can_play'=>!$blocked&&!$other&&$joined,'ready'=>AdService::ready()||IdentityService::demoContext()],
   'rules'=>['min_keys'=>$c['min_keys'],'min_level'=>$c['min_level'],'winners'=>$c['winners'],'cooldown'=>$c['ad_cooldown'],'growth_pct'=>$c['growth_pct'],'per_video_nano'=>(int)(ArcadeRunService::config()['ads']['value_per_ad_nano']??600000),
    'costs'=>array_map(fn($n)=>self::keyCost($n,$c),range(1,max(25,count($c['key_costs'])+count($c['key_cycle'])))),'base'=>$cfgTable,'slots'=>self::SLOTS,'hours'=>self::HOURS]];
 }

 /** The home card (2026-10-30): the room open now, what its #1 place pays now, who joined and this player's status. */
 public static function summary(int $uid): array {
  $c=self::config();if(!$c['enabled'])return ['enabled'=>false];
  $room=self::ensure();if(!$room)return ['enabled'=>false];
  $cnt=DB::one('SELECT COUNT(*) n,COALESCE(SUM(key_count>=?),0) q FROM pe_room_players WHERE room_id=?',[$c['min_keys'],$room['id']]);
  $top=self::prizeTable(json_decode((string)$room['base_json'],true)?:[],(int)$room['growth_nano'],(int)$cnt['q'],$c['winners'])[0]??['blue_micro'=>0,'iron'=>0];
  $mine=DB::one('SELECT room_id FROM pe_room_players WHERE user_id=? AND day=?',[$uid,$room['day']]);
  $mineSlot=$mine?(int)(DB::one('SELECT slot FROM pe_rooms WHERE id=?',[$mine['room_id']])['slot']??0):null;
  return ['enabled'=>true,'no'=>(int)$room['slot']+1,'ends_at'=>self::iso(self::ts($room['ends_at'])),'players'=>(int)$cnt['n'],'top_blue_micro'=>(int)$top['blue_micro'],'top_iron'=>(int)$top['iron'],
   'min_level'=>$c['min_level'],'hours'=>self::HOURS,'joined'=>$mine&&(int)$mine['room_id']===(int)$room['id'],'played'=>$mine&&(int)$mine['room_id']!==(int)$room['id']?$mineSlot+1:null];
 }

 // ---------------------------------------------------------------- operator
 public static function saveConfig(array $in,string $actor,string $reason): array {
  $next=self::normalize(array_replace(self::config(),array_intersect_key($in,self::DEFAULTS)));
  ProductService::set('rooms',$next,$actor,$reason);self::reload();return ['saved'=>true,'config'=>self::config()];
 }
 /** Move operator money into the rooms fund (from 'operating'; whole cents). */
 public static function fund(int $nano,string $actor,string $reason): array {
  if($nano<10000000||$nano>100000000000000)throw new \DomainException('Enter an amount from $0.01.');
  $op=self::bucket('operating',true);if($op<$nano)throw new \DomainException('Operating funds are lower than that amount. Add a cleared deposit first.');
  DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='operating'",[$nano]);BudgetService::add('rooms',$nano);
  ProductService::audit($actor,'rooms_fund',$reason,['nano'=>$nano]);return ['funded'=>$nano];
 }
 public static function admin(): array {
  self::tick();$c=self::config();[,$need]=self::baseTable($c);$day=self::slotAt(time())['day'];
  $rooms=DB::all('SELECT r.id,r.day,r.slot,r.status,r.base_nano,r.growth_nano,r.carry_nano,r.videos,r.starts_at,r.ends_at,(SELECT COUNT(*) FROM pe_room_players p WHERE p.room_id=r.id) players,(SELECT COUNT(*) FROM pe_room_players p WHERE p.room_id=r.id AND p.key_count>=?) qualified,(SELECT COALESCE(SUM(a.blue_micro),0) FROM pe_room_awards a WHERE a.room_id=r.id) paid_blue_micro,(SELECT COALESCE(SUM(a.iron),0) FROM pe_room_awards a WHERE a.room_id=r.id) paid_iron FROM pe_rooms r ORDER BY r.day DESC,r.slot DESC LIMIT 24',[$c['min_keys']]);
  $urls=[];foreach($c['key_task_blocks'] as $block){$secret=PartnerTaskService::secret($block);$urls[]=['block_id'=>$block,'url'=>$secret!==''?'https://waizearn.com/paldearn/api/partner-task.php?userid=[userId]&block_id='.$block.'&secret='.$secret:''];}
  return ['config'=>$c,'key_task_reward_urls'=>$urls,'day'=>$day,'funds'=>['rooms'=>self::bucket('rooms'),'carry'=>self::bucket('rooms-carry'),'operating'=>self::bucket('operating'),'per_room'=>$need,'per_day'=>$need*self::SLOTS,'per_video'=>(int)(ArcadeRunService::config()['ads']['value_per_ad_nano']??600000)],'rooms'=>$rooms];
 }
}

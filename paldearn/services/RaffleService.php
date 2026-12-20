<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Pald Raffle — one live draw a week, Sunday 7:30 PM Asia/Manila by default.
 *
 * Who:    players who finished this week's goals (ProgressionService::weeklyDone) with an active account join free with
 *         one ticket. After joining, one more ticket needs `ads_per_ticket` confirmed raffle videos (one tap = Monetag +
 *         AdsGram = one ad) AND `tasks_per_ticket` AdsGram tasks credited after joining (operator 2026-10-31: 20 ads + 5
 *         bonus tasks; the task part is waived while no task block can pay). Each raffle ad waits its own 5–10 minutes
 *         (ad_cooldown_min…max, a fixed draw per ad) — the player's capsule appears twice, three times… — up to
 *         `max_bonus` extra tickets. New raffle videos stop `bonus_close` seconds before entries close.
 * Solo:   when only one player is in the box at the lock, that player wins `solo_prize_blue` (200 Blue) once,
 *         whatever their ticket count (operator 2026-10-31).
 * When:   the configured time is the START: entries close and the live room opens at 7:30 PM.
 *         With three winners one minute apart, reveals are at 7:31, 7:32 and 7:33 PM.
 * Fair:   algo 2 (2026-10-29). When the raffle OPENS the server draws a 32-byte secret seed (random_bytes, a CSPRNG) and
 *         publishes only its SHA-256 — before any entry exists — together with the public drand "quicknet" round that
 *         will be the first one at or after entries close. At the lock: pool = "entry:tickets,…" in entry order,
 *         pool_hash = SHA-256(pool), beacon = that round's public randomness (nobody knows it before entries close, the
 *         operator included). Winner i: n = first 13 hex digits of HMAC-SHA256(seed, "draw:i|pool_hash|beacon") mod the
 *         tickets still in the pool, walked through the entries in order. The winning entry leaves the pool (one prize
 *         per player). The seed is published after the last winner, so anyone can recompute every step.
 *         algo 1 rows (V3.1 draws, seed made at the lock) stay verifiable with pick().
 * Money:  admin-sponsored Blue prizes are reserved and granted exactly once through the ledger.
 *         An empty raffle/operating budget never blocks or reduces the configured prizes. The raffle
 *         budget records the operator's outstanding cost; cash deposits and ad revenue are not fabricated.
 * Life:   open → locked (live) → done; or void (no entries), skipped (opened after entry close),
 *         cancelled (operator closed before the lock). A locked draw always finishes.
 */
final class RaffleService {
 public const DEFAULTS=['enabled'=>false,'weekday'=>7,'time'=>'19:30','prize_blue'=>200,'winners'=>3,'gap_seconds'=>60,'auto_fund'=>false,
  'ads_enabled'=>true,'ads_per_ticket'=>20,'tasks_per_ticket'=>5,'max_bonus'=>5,'ad_cooldown_min'=>300,'ad_cooldown_max'=>600,'bonus_close'=>300,
  'daily_enabled'=>true,'daily_ads'=>10,'daily_tasks'=>5,
  'solo_prize_blue'=>200,'beacon'=>true,'permit'=>'','award_policy_version'=>2,'schedule_policy_version'=>2,'funding_mode'=>'admin'];
 /** drand quicknet (League of Entropy): public, unpredictable randomness every 3 seconds, signed by independent nodes. */
 public const BEACON=['chain'=>'52db9ba70e0cc0f6eaf7803dd07447a1f5477735fd3f661792ba94600c84e971','genesis'=>1692803367,'period'=>3,
  'urls'=>['https://api.drand.sh','https://api2.drand.sh','https://api3.drand.sh','https://drand.cloudflare.com']];
 /** Seconds after entries close to wait for the beacon before drawing without it (the page then says so). */
 public const BEACON_GRACE=40;
 /** At most this many entries travel to the app for the crystal box (a stable sample when there are more). */
 public const BOX_LIMIT=240;

 private static ?array $cfg=null;
 public static function config(): array {
  if(self::$cfg!==null)return self::$cfg;
  $stored=(array)ProductService::setting('raffle',[]);
  if((int)($stored['award_policy_version']??0)<2||(int)($stored['schedule_policy_version']??0)<2)$stored=self::upgradeAdminAwards();
  $c=array_replace(self::DEFAULTS,$stored);
  $c['auto_fund']=false;$c['funding_mode']='admin';$c['award_policy_version']=2;$c['schedule_policy_version']=2;
  foreach(['enabled','auto_fund','ads_enabled','beacon','daily_enabled'] as $k)$c[$k]=(bool)$c[$k];
  $c['daily_ads']=max(1,min(100,(int)$c['daily_ads']));$c['daily_tasks']=max(0,min(50,(int)$c['daily_tasks']));
  $c['weekday']=max(1,min(7,(int)$c['weekday']));$c['winners']=max(1,min(10,(int)$c['winners']));
  $c['prize_blue']=max(1,min(100000,(int)$c['prize_blue']));$c['gap_seconds']=max(30,min(300,(int)$c['gap_seconds']));
  $c['ads_per_ticket']=max(1,min(200,(int)$c['ads_per_ticket']));$c['max_bonus']=max(0,min(50,(int)$c['max_bonus']));
  $c['tasks_per_ticket']=max(0,min(50,(int)$c['tasks_per_ticket']));$c['solo_prize_blue']=max(0,min(100000,(int)$c['solo_prize_blue']));
  $c['ad_cooldown_min']=max(0,min(3600,(int)$c['ad_cooldown_min']));$c['ad_cooldown_max']=max($c['ad_cooldown_min'],min(3600,(int)$c['ad_cooldown_max']));
  unset($c['ad_cooldown']);$c['bonus_close']=max(0,min(86400,(int)$c['bonus_close']));
  $c['permit']=mb_substr(trim(preg_replace('/\s+/u',' ',(string)$c['permit'])),0,120);
  if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',(string)$c['time']))$c['time']='19:30';
  return self::$cfg=$c;
 }
 /** One-time repair on first use: preserve entries and any committed seed; never alter selected winners. */
 private static function upgradeAdminAwards(): array {
  return DB::tx(function(){
   $record=DB::one("SELECT payload FROM pe_config_v2 WHERE scope='raffle' ORDER BY id DESC LIMIT 1 FOR UPDATE");
   $stored=$record?(json_decode((string)$record['payload'],true)?:[]):[];
   if((int)($stored['award_policy_version']??0)>=2&&(int)($stored['schedule_policy_version']??0)>=2)return $stored;
   $c=array_replace(self::DEFAULTS,$stored,['time'=>'19:30','solo_prize_blue'=>200,'auto_fund'=>false,'funding_mode'=>'admin','award_policy_version'=>2,'schedule_policy_version'=>2]);
   $r=DB::one('SELECT * FROM pe_raffles WHERE week=? FOR UPDATE',[peWeekMonday()]);
   $start=self::drawTime(peWeekMonday(),$c);
   $recover=$r&&$r['status']==='void'&&(int)$r['drawn']===0&&self::isRecoverableVoidNote((string)($r['note']??''));
   if($r&&!empty($c['enabled'])&&time()<$start&&($r['status']==='open'||$recover||in_array($r['status'],['cancelled','skipped'],true))
     &&!DB::one('SELECT draw_no FROM pe_raffle_winners WHERE raffle_id=? LIMIT 1',[$r['id']])){
    // A void draw exposed its seed: publish a new commitment before accepting entries again.
    $seed=$recover||empty($r['seed'])?bin2hex(random_bytes(32)):(string)$r['seed'];
    $round=!empty($c['beacon'])?self::beaconRound($start):null;
    DB::run("UPDATE pe_raffles SET status='open',note=NULL,done_at=NULL,locked_at=NULL,lobby_at=?,draw_at=?,gap_seconds=?,prize_blue_micro=?,winners=?,seed=?,committed_at=IF(seed_hash=?,COALESCE(committed_at,UTC_TIMESTAMP()),UTC_TIMESTAMP()),seed_hash=?,algo=2,beacon_round=?,beacon=NULL,beacon_tried_at=NULL,pool=NULL,pool_hash=NULL,tickets=0,events='open,' WHERE id=?",
     [self::utc($start),self::utc($start+(int)$c['winners']*(int)$c['gap_seconds']),(int)$c['gap_seconds'],(int)$c['prize_blue']*1000000,(int)$c['winners'],$seed,hash('sha256',$seed),hash('sha256',$seed),$round,$r['id']]);
   }
   ProductService::set('raffle',$c,'system:raffle-update','Admin-sponsored prizes without prefunding; live draw starts at 7:30 PM Asia/Manila. Existing winners remain unchanged.');
   return $c;
  });
 }
 /** Old releases voided the draw when the raffle pool was empty. Keep the entry list, but replace its exposed seed. */
 private static function isRecoverableVoidNote(string $note): bool {
  return in_array($note,['No funded prizes this week.','No funding prizes this week.','No prizes were funded this week.','No entries this week.'],true);
 }
 /** Repair a stale funding-voided row even when the settings upgrade already ran on an earlier request. */
 private static function recoverFundingVoid(array $row,string $week,array $cfg): array {
  if(!$cfg['enabled']||$row['status']!=='void'||(int)$row['drawn']!==0||!self::isRecoverableVoidNote((string)($row['note']??'')))return $row;
  $lobby=self::drawTime($week,$cfg);if(time()>=$lobby)return $row;
  return DB::tx(function()use($row,$week,$cfg,$lobby){
   $r=DB::one('SELECT * FROM pe_raffles WHERE id=? FOR UPDATE',[$row['id']]);
   if(!$r||$r['week']!==$week||$r['status']!=='void'||(int)$r['drawn']!==0||!self::isRecoverableVoidNote((string)($r['note']??''))
    ||DB::one('SELECT draw_no FROM pe_raffle_winners WHERE raffle_id=? LIMIT 1',[$r['id']]))return $r?:$row;
   $lobby=self::drawTime($week,$cfg);if(time()>=$lobby)return $r;
   $seed=bin2hex(random_bytes(32));$hash=hash('sha256',$seed);$round=$cfg['beacon']?self::beaconRound($lobby):null;
   DB::run("UPDATE pe_raffles SET status='open',note=NULL,done_at=NULL,locked_at=NULL,lobby_at=?,draw_at=?,gap_seconds=?,prize_blue_micro=?,winners=?,seed=?,committed_at=UTC_TIMESTAMP(),seed_hash=?,algo=2,beacon_round=?,beacon=NULL,beacon_tried_at=NULL,pool=NULL,pool_hash=NULL,tickets=0,drawn=0,events='open,' WHERE id=?",
    [self::utc($lobby),self::utc($lobby+(int)$cfg['winners']*(int)$cfg['gap_seconds']),(int)$cfg['gap_seconds'],(int)$cfg['prize_blue']*1000000,(int)$cfg['winners'],$seed,$hash,$round,$r['id']]);
   ProductService::audit('system:raffle-recovery','raffle_reopened','Restored the admin-sponsored raffle before its scheduled start; the existing entry list and tickets were preserved.',['week'=>$week,'raffle_id'=>(int)$r['id'],'entries'=>(int)$r['entries'],'old_seed_hash'=>$r['seed_hash'],'seed_hash'=>$hash,'lobby_at'=>self::utc($lobby)]);
   return DB::one('SELECT * FROM pe_raffles WHERE id=?',[$r['id']]);
  });
 }
 /** Forget the per-request copy (after the operator saves, and between test steps). */
 public static function reload(): void {self::$cfg=null;}
 /** The live start (entries close) of the week that starts on $monday, as a UTC timestamp. */
 public static function drawTime(string $monday,array $cfg): int {[$h,$m]=array_map('intval',explode(':',$cfg['time']));return (new \DateTimeImmutable($monday.' 00:00:00',new \DateTimeZone('Asia/Manila')))->modify('+'.($cfg['weekday']-1).' days')->setTime($h,$m)->getTimestamp();}
 public static function prizeNano(array $row): int {return (int)$row['prize_blue_micro']*LedgerService::VALUE['blue'];}
 private static function utc(int $t): string {return gmdate('Y-m-d H:i:s',$t);}
 private static function ts(?string $utc): int {return $utc?(int)strtotime($utc.' UTC'):0;}
 /** Strict ISO-8601 UTC for the app (Safari rejects the SQL "Y-m-d H:i:s" form). */
 private static function iso(string|int|null $t): ?string {if($t===null||$t==='')return null;return gmdate('Y-m-d\TH:i:s\Z',is_int($t)?$t:self::ts($t));}

 // ---------------------------------------------------------------- public beacon (drand quicknet)
 /** The first quicknet round published at or after $ts. */
 public static function beaconRound(int $ts): int {$b=self::BEACON;return intdiv(max(0,$ts-$b['genesis'])+$b['period']-1,$b['period'])+1;}
 public static function beaconTime(int $round): int {$b=self::BEACON;return $b['genesis']+($round-1)*$b['period'];}
 /** Public randomness of one round (64 hex) or null when it is not out yet / unreachable. Never inside a transaction. */
 public static function fetchBeacon(int $round): ?string {
  if(isset($GLOBALS['pald_beacon_fetch'])&&is_callable($GLOBALS['pald_beacon_fetch'])){$v=($GLOBALS['pald_beacon_fetch'])($round);return is_string($v)&&preg_match('/^[0-9a-f]{64}$/D',$v)?$v:null;}
  if($round<1||time()<self::beaconTime($round))return null;
  foreach(array_slice(self::BEACON['urls'],0,2) as $base){
   $url=$base.'/'.self::BEACON['chain'].'/public/'.$round;$body=null;
   if(function_exists('curl_init')){$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>2,CURLOPT_TIMEOUT=>3,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>['Accept: application/json']]);$out=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if(is_string($out)&&$code===200)$body=$out;}
   else{$out=@file_get_contents($url,false,stream_context_create(['http'=>['timeout'=>3,'ignore_errors'=>true]]));if(is_string($out))$body=$out;}
   $j=$body?json_decode($body,true):null;
   // quicknet randomness = SHA-256(signature): the same check the app repeats, so a garbled answer is never used.
   if(is_array($j)&&(int)($j['round']??0)===$round&&preg_match('/^[0-9a-f]{64}$/D',(string)($j['randomness']??''))&&preg_match('/^[0-9a-f]+$/D',(string)($j['signature']??''))
    &&hash('sha256',(string)hex2bin((string)$j['signature']))===$j['randomness'])return (string)$j['randomness'];
  }
  return null;
 }
 /** True when the lock may run: no beacon is needed, it is stored, or its grace time passed (drawn without it). */
 private static function beaconReady(array $r): bool {
  if((int)$r['algo']<2||$r['beacon_round']===null||$r['beacon']!==null)return true;
  $lobby=self::ts($r['lobby_at']);
  // One request at a time asks drand (others keep serving the room) — every 4 seconds at most.
  $claim=DB::run('UPDATE pe_raffles SET beacon_tried_at=UTC_TIMESTAMP() WHERE id=? AND beacon IS NULL AND (beacon_tried_at IS NULL OR beacon_tried_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 4 SECOND))',[$r['id']]);
  if(!$claim->rowCount())return false;
  $v=self::fetchBeacon((int)$r['beacon_round']);
  if($v!==null){DB::run('UPDATE pe_raffles SET beacon=? WHERE id=? AND beacon IS NULL',[$v,$r['id']]);return true;}
  if(time()>=max($lobby,self::beaconTime((int)$r['beacon_round']))+self::BEACON_GRACE){DB::run("UPDATE pe_raffles SET beacon='',note=COALESCE(note,'The public beacon could not be reached; drawn with the committed seed and entry list.') WHERE id=? AND beacon IS NULL",[$r['id']]);return true;}
  return false;
 }
 /** Commit the secret seed (only its hash is public) and name the beacon round. Once per raffle, before entries close. */
 private static function commit(int $id): void {
  $r=DB::one('SELECT id,status,lobby_at,seed FROM pe_raffles WHERE id=?',[$id]);if(!$r||$r['status']!=='open'||$r['seed']!==null||time()>=self::ts($r['lobby_at']))return;
  $seed=bin2hex(random_bytes(32));$round=self::config()['beacon']?self::beaconRound(self::ts($r['lobby_at'])):null;
  DB::run('UPDATE pe_raffles SET seed=?,seed_hash=?,committed_at=UTC_TIMESTAMP(),algo=2,beacon_round=?,beacon=NULL,beacon_tried_at=NULL WHERE id=? AND seed IS NULL',[$seed,hash('sha256',$seed),$round,$id]);
 }
 /** Local Demo Center rehearsal only: a fresh commitment for a re-scheduled draw. */
 public static function recommit(int $id,int $lobby): void {
  $seed=bin2hex(random_bytes(32));$round=self::config()['beacon']?self::beaconRound($lobby):null;
  DB::run("UPDATE pe_raffles SET seed=?,seed_hash=?,committed_at=UTC_TIMESTAMP(),algo=2,beacon_round=?,beacon=NULL,beacon_tried_at=NULL,pool=NULL,pool_hash=NULL,tickets=0 WHERE id=?",[$seed,hash('sha256',$seed),$round,$id]);
 }

 /** This week's raffle (created on first use while the raffle is enabled; its fingerprint is public from that moment). */
 public static function current(): ?array {
  $week=peWeekMonday();$cfg=self::config();$row=DB::one('SELECT * FROM pe_raffles WHERE week=?',[$week]);if($row)return self::recoverFundingVoid($row,$week,$cfg);if(!$cfg['enabled'])return null;
  $lobby=self::drawTime($week,$cfg);$draw=$lobby+$cfg['winners']*$cfg['gap_seconds'];$late=time()>=$lobby;
  $seed=$late?null:bin2hex(random_bytes(32));$round=!$late&&$cfg['beacon']?self::beaconRound($lobby):null;
  DB::run('INSERT IGNORE INTO pe_raffles(week,lobby_at,draw_at,gap_seconds,prize_blue_micro,winners,status,note,created_at,algo,seed,seed_hash,committed_at,beacon_round) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),2,?,?,?,?)',
   [$week,self::utc($lobby),self::utc($draw),$cfg['gap_seconds'],$cfg['prize_blue']*1000000,$cfg['winners'],$late?'skipped':'open',$late?'Opened after this week’s entries closed.':null,$seed,$seed?hash('sha256',$seed):null,$seed?gmdate('Y-m-d H:i:s'):null,$round]);
  $row=DB::one('SELECT * FROM pe_raffles WHERE week=?',[$week]);
  if($row&&$row['status']==='open'){DB::run("UPDATE pe_raffles SET events=CONCAT(events,'open,') WHERE id=? AND FIND_IN_SET('open',events)=0",[$row['id']]);BotService::queue('raffle_open',BotService::raffleVars($row),'raffle_open:'.$week,self::ts($row['lobby_at']));}
  return $row;
 }

 /** Cheap on every call and safe from any request; only does work when something is due. */
 public static function tick(): void {
  try{
   $cfg=self::config();if($cfg['enabled'])self::current();
   foreach(DB::all("SELECT id,status,lobby_at,events,algo,seed,beacon_round,beacon FROM pe_raffles WHERE status IN ('open','locked') ORDER BY id") as $r){
    $id=(int)$r['id'];
    if($r['status']==='open'){
     if(!$cfg['enabled']){DB::tx(fn()=>self::cancel($id,'The operator closed the raffle before the draw.'));continue;}
     $lobby=self::ts($r['lobby_at']);
     // A raffle opened before 2026-10-29 gets its fingerprint now, while entries are still open.
     if($r['seed']===null&&time()<$lobby-60){self::commit($id);$r=DB::one('SELECT id,status,lobby_at,events,algo,seed,beacon_round,beacon FROM pe_raffles WHERE id=?',[$id]);}
     if(time()>=$lobby){if(!self::beaconReady($r))continue;DB::tx(fn()=>self::lock($id));self::revealDue($id);continue;}
     if(time()>=$lobby-3600&&!str_contains((string)$r['events'],'reminder'))DB::tx(fn()=>self::remind($id));
     // Saturday's reminder with the picture of the box (owner, 2026-11-29), once a week while entries are open.
     elseif(!str_contains((string)$r['events'],'saturday')&&self::saturdayDue($lobby))self::saturday($id);
    }else self::revealDue($id);
   }
  }catch(\Throwable $e){error_log('Pald raffle tick: '.$e->getMessage());}
 }
 /** Saturday from 10:00 AM Manila (the "Reminder: Finish your Weekly Task to Join Pald Raffle" picture), while at least an
  *  hour of entries is left. */
 public const SATURDAY_AT='10:00';
 private static function saturdayDue(int $lobby): bool {
  $now=new \DateTimeImmutable('now',new \DateTimeZone('Asia/Manila'));
  return $now->format('N')==='6'&&$now->format('H:i')>=self::SATURDAY_AT&&time()<$lobby-3600;
 }
 /** Queue the Saturday update once: the picture is drawn while it is queued (BotService::render, outside any transaction),
  *  the dedupe key keeps one post per chat, and a second runner waits for the first (lock). */
 private static function saturday(int $id): void {
  if(empty(DB::one("SELECT GET_LOCK('pald_raffle_saturday',0) ok")['ok']))return;
  try{
   $r=DB::one('SELECT * FROM pe_raffles WHERE id=?',[$id]);if(!$r||$r['status']!=='open'||str_contains((string)$r['events'],'saturday'))return;
   BotService::queue('raffle_saturday',BotService::raffleVars($r),'raffle_saturday:'.$r['week'],self::ts($r['lobby_at']));
   DB::run("UPDATE pe_raffles SET events=CONCAT(events,'saturday,') WHERE id=? AND FIND_IN_SET('saturday',events)=0",[$id]);
  }finally{DB::one("SELECT RELEASE_LOCK('pald_raffle_saturday') r");}
 }
 /** The crystal box as the raffle page shows it to someone who is not in it (names masked) — the Saturday picture
  *  (shared/rank-images.php wzriRenderRaffle). This week's raffle, or — when it is not open yet — the next one's numbers. */
 public static function picture(): array {
  $c=self::config();$r=DB::one('SELECT * FROM pe_raffles WHERE week=?',[peWeekMonday()]);
  if($r&&in_array($r['status'],['open','locked'],true)){$box=self::box($r,0);$lobby=self::ts($r['lobby_at']);$winners=(int)$r['winners'];$blue=(int)$r['prize_blue_micro'];}
  else{$week=$r?(new \DateTimeImmutable(peWeekMonday()))->modify('+7 days')->format('Y-m-d'):peWeekMonday();$lobby=self::drawTime($week,$c);$box=['entries'=>[],'players'=>0,'tickets'=>0];$winners=(int)$c['winners'];$blue=(int)$c['prize_blue']*1000000;}
  $at=(new \DateTimeImmutable('@'.$lobby))->setTimezone(new \DateTimeZone('Asia/Manila'));
  return ['entries'=>array_values($box['entries']),'players'=>(int)$box['players'],'tickets'=>(int)$box['tickets'],'winners'=>$winners,'prize_blue'=>intdiv($blue,1000000),
   'prize'=>BotService::money($blue*LedgerService::VALUE['blue'])['clean'],'draw_short'=>$at->format('D g:i A'),'draw_long'=>$at->format('l g:i A').' (Manila)',
   'kicker'=>'REMINDER','title'=>'Finish your Weekly Task to Join Pald Raffle','ads_per_ticket'=>$c['ads_enabled']?(int)$c['ads_per_ticket']:0,'max_bonus'=>$c['ads_enabled']?(int)$c['max_bonus']:0,'bot'=>BotService::username()];
 }
 private static function cancel(int $id,string $note): void {$r=DB::one('SELECT status FROM pe_raffles WHERE id=? FOR UPDATE',[$id]);if(($r['status']??'')!=='open')return;DB::run("UPDATE pe_raffles SET status='cancelled',note=?,done_at=UTC_TIMESTAMP() WHERE id=?",[$note,$id]);}
 private static function remind(int $id): void {
  $r=DB::one('SELECT * FROM pe_raffles WHERE id=? FOR UPDATE',[$id]);if(!$r||$r['status']!=='open'||str_contains((string)$r['events'],'reminder'))return;
  DB::run("UPDATE pe_raffles SET events=CONCAT(events,'reminder,') WHERE id=?",[$id]);$vars=BotService::raffleVars($r);$lobby=self::ts($r['lobby_at']);
  BotService::queue('raffle_reminder',$vars,'raffle_reminder:'.$r['week'],$lobby);
  // Everyone already in the box gets a personal reminder with their ticket count (2026-10-29).
  $close=(new \DateTimeImmutable('@'.($lobby-self::config()['bonus_close'])))->setTimezone(new \DateTimeZone('Asia/Manila'))->format('g:i A');
  foreach(DB::all('SELECT user_id,tickets FROM pe_raffle_entries WHERE raffle_id=?',[$id]) as $e)BotService::queueDm('raffle_reminder_dm',(int)$e['user_id'],$vars+['tickets'=>(string)max(1,(int)$e['tickets']),'bonus_close_time'=>$close],'raffle_reminder_dm:'.$r['week'].':'.$e['user_id'],$lobby);
 }

 // ---------------------------------------------------------------- the draw itself
 /** algo 1 (V3.1): winners from a 64-hex seed, deterministic, without replacement, one ticket per entry. */
 public static function pick(string $seedHex,array $entryNos,int $count): array {
  $pool=array_values(array_map('intval',$entryNos));sort($pool);$out=[];$key=hex2bin($seedHex);
  for($i=1;$i<=$count&&$pool;$i++){$n=hexdec(substr(hash_hmac('sha256','draw:'.$i,$key),0,13));$idx=(int)($n%count($pool));$out[]=$pool[$idx];array_splice($pool,$idx,1);}
  return $out;
 }
 /** "no:tickets,…" in entry order — the exact text whose SHA-256 is the published entry-list fingerprint. */
 public static function poolString(array $pool): string {usort($pool,fn($a,$b)=>(int)$a[0]<=>(int)$b[0]);return implode(',',array_map(fn($p)=>(int)$p[0].':'.max(1,(int)$p[1]),$pool));}
 /** @return list<array{0:int,1:int}> */
 public static function parsePool(?string $s): array {$out=[];foreach(array_filter(explode(',',(string)$s),'strlen') as $p){[$no,$t]=array_pad(explode(':',$p,2),2,'1');$out[]=[(int)$no,max(1,(int)$t)];}return $out;}
 /**
  * algo 2: weighted draw without replacement. Returns [[entry_no, ticket], …] — ticket is the 1-based ticket of that
  * entry the number landed on (the capsule the claw takes). One prize per entry: a winner's tickets all leave the pool.
  */
 public static function pickWeighted(string $seedHex,array $pool,int $count,string $poolHash,string $beacon=''): array {
  $left=array_map(fn($p)=>[(int)$p[0],max(1,(int)$p[1])],$pool);usort($left,fn($a,$b)=>$a[0]<=>$b[0]);$key=hex2bin($seedHex);$out=[];
  for($i=1;$i<=$count&&$left;$i++){
   $total=array_sum(array_column($left,1));$x=(int)(hexdec(substr(hash_hmac('sha256','draw:'.$i.'|'.$poolHash.'|'.$beacon,$key),0,13))%$total);
   foreach($left as $j=>[$no,$t]){if($x<$t){$out[]=[$no,$x+1];array_splice($left,$j,1);break;}$x-=$t;}
  }
  return $out;
 }
 /** Close entries, freeze the pool, pick and reserve the winners. Runs once, at or after lobby_at (beacon fetched before). */
 private static function lock(int $id): void {
  $r=DB::one('SELECT * FROM pe_raffles WHERE id=? FOR UPDATE',[$id]);if(!$r||$r['status']!=='open'||time()<self::ts($r['lobby_at']))return;
  $entries=DB::all("SELECT e.user_id,e.entry_no,e.tickets FROM pe_raffle_entries e JOIN pe_profiles p ON p.user_id=e.user_id WHERE e.raffle_id=? AND p.status='active'
   AND NOT EXISTS(SELECT 1 FROM pe_competition_exclusions_v2 x WHERE x.user_id=e.user_id) ORDER BY e.entry_no",[$id]);
  // One player in the box (operator 2026-10-31): they win the solo prize once, whatever their ticket count.
  $solo=count($entries)===1&&self::config()['solo_prize_blue']>0;$micro=$solo?self::config()['solo_prize_blue']*1000000:(int)$r['prize_blue_micro'];
  $nano=$micro*LedgerService::VALUE['blue'];$want=$solo?1:min((int)$r['winners'],count($entries));$payable=$want;
  $v2=(int)$r['algo']>=2&&is_string($r['seed'])&&strlen($r['seed'])===64;$byNo=array_column($entries,'user_id','entry_no');
  if($v2){
   $seed=(string)$r['seed'];$pool=array_map(fn($e)=>[(int)$e['entry_no'],max(1,(int)$e['tickets'])],$entries);$poolStr=self::poolString($pool);$poolHash=hash('sha256',$poolStr);
   $picks=self::pickWeighted($seed,$pool,$payable,$poolHash,(string)($r['beacon']??''));$tickets=array_sum(array_column($pool,1));
  }else{
   $seed=bin2hex(random_bytes(32));$poolStr=implode(',',array_map('intval',array_column($entries,'entry_no')));$poolHash=null;
   $picks=array_map(fn($no)=>[(int)$no,1],self::pick($seed,array_column($entries,'entry_no'),$payable));$tickets=count($entries);
  }
  $lobby=self::ts($r['lobby_at']);$gap=(int)$r['gap_seconds'];
  foreach($picks as $i=>[$no,$ticket]){$uid=(int)$byNo[$no];$offer=LedgerService::reserve($uid,'raffle:'.$r['week'].':'.($i+1),$nano,'raffle',30*86400,true);if(!$offer)throw new \LogicException('Raffle prize reservation failed.');
   DB::run('INSERT INTO pe_raffle_winners(raffle_id,draw_no,user_id,entry_no,ticket,reveal_at,prize_blue_micro,offer_id) VALUES(?,?,?,?,?,?,?,?)',[$id,$i+1,$uid,$no,$ticket,self::utc($lobby+($i+1)*$gap),$micro,$offer]);}
  $status=$picks?'locked':'void';$note=$picks?($solo?trim(($r['note']??'').' Only one player joined, so they win automatically.'):null):'No entries this week.';
  DB::run("UPDATE pe_raffles SET status=?,seed=?,seed_hash=?,pool=?,pool_hash=?,tickets=?,beacon=COALESCE(beacon,IF(beacon_round IS NULL,NULL,'')),drawn=?,note=COALESCE(?,note),locked_at=UTC_TIMESTAMP(),done_at=IF(?='void',UTC_TIMESTAMP(),NULL),events=CONCAT(events,'live,') WHERE id=?",
   [$status,$seed,hash('sha256',$seed),$poolStr,$poolHash,$tickets,count($picks),$note,$status,$id]);
  if($picks){$row=DB::one('SELECT * FROM pe_raffles WHERE id=?',[$id]);$vars=BotService::raffleVars($row);$until=self::ts($row['draw_at']);
   BotService::queue('raffle_live',$vars,'raffle_live:'.$r['week'],$until);foreach($entries as $e)BotService::queueDm('raffle_live_dm',(int)$e['user_id'],$vars+['entry_no'=>(string)$e['entry_no']],'raffle_live_dm:'.$r['week'].':'.$e['user_id'],$until);}
 }
 /** Pay every winner whose reveal time has passed, then close the draw. */
 private static function revealDue(int $id): void {
  foreach(DB::all('SELECT draw_no FROM pe_raffle_winners WHERE raffle_id=? AND paid_at IS NULL AND reveal_at<=UTC_TIMESTAMP() ORDER BY draw_no',[$id]) as $d)DB::tx(fn()=>self::pay($id,(int)$d['draw_no']));
  DB::tx(function()use($id){$r=DB::one('SELECT * FROM pe_raffles WHERE id=? FOR UPDATE',[$id]);if(!$r||$r['status']!=='locked')return;
   if((int)DB::one('SELECT COUNT(*) n FROM pe_raffle_winners WHERE raffle_id=? AND paid_at IS NULL',[$id])['n']>0)return;
   DB::run("UPDATE pe_raffles SET status='done',done_at=UTC_TIMESTAMP(),events=CONCAT(events,'winners,') WHERE id=?",[$id]);
   $r=DB::one('SELECT * FROM pe_raffles WHERE id=?',[$id]);$vars=BotService::raffleVars($r);BotService::queue('raffle_winners',$vars,'raffle_winners:'.$r['week']);
   // Players who were in the box but did not win get the results and the rewatch link (winners already got theirs).
   foreach(DB::all('SELECT e.user_id FROM pe_raffle_entries e LEFT JOIN pe_raffle_winners w ON w.raffle_id=e.raffle_id AND w.user_id=e.user_id WHERE e.raffle_id=? AND w.user_id IS NULL',[$id]) as $e)
    BotService::queueDm('raffle_replay_dm',(int)$e['user_id'],$vars,'raffle_replay_dm:'.$r['week'].':'.$e['user_id']);});
 }
 private static function pay(int $id,int $no): void {
  $r=DB::one('SELECT * FROM pe_raffles WHERE id=? FOR UPDATE',[$id]);$w=DB::one('SELECT * FROM pe_raffle_winners WHERE raffle_id=? AND draw_no=? FOR UPDATE',[$id,$no]);
  if(!$r||!$w||$w['paid_at']||self::ts($w['reveal_at'])>time())return;
  LedgerService::grant((string)$w['offer_id'],(int)$w['user_id'],'raffle-prize:'.$r['week'].':'.$no,'raffle_prize',['blue'=>(int)$w['prize_blue_micro']],['week'=>$r['week'],'draw'=>$no,'seed_hash'=>$r['seed_hash']]);
  DB::run('UPDATE pe_raffle_winners SET paid_at=UTC_TIMESTAMP() WHERE raffle_id=? AND draw_no=?',[$id,$no]);
  ProductService::notify((int)$w['user_id'],'You won the Pald Raffle!',number_format((int)$w['prize_blue_micro']/1000000).' Blue is in your wallet.');
  BotService::queueDm('raffle_winner_dm',(int)$w['user_id'],BotService::raffleVars($r)+['draw_no'=>(string)$no],'raffle_winner_dm:'.$r['week'].':'.$no);
 }

 // ---------------------------------------------------------------- players
 /** Join this week's raffle: free, one ticket, only after the weekly goals are done and before entries close. */
 public static function join(int $uid): array {
  self::tick();
  return self::enter($uid,ProgressionService::missions($uid),false);
 }
 /** Completing the shared weekly checklist enters once; expected closed/ineligible states do not fail a task claim. */
 public static function autoJoin(int $uid,array $missions): array {
  if(($missions['week']??'')!==peWeekMonday()||!ProgressionService::weeklyDone($missions)||!self::config()['enabled'])return ['joined'=>false];
  return self::enter($uid,$missions,true);
 }
 private static function unavailable(bool $automatic,string $message): array {
  if(!$automatic)throw new \DomainException($message);
  return ['joined'=>false];
 }
 /** Manual and automatic entry share the profile and draw locks and the unique entry row. No tick/network work here. */
 private static function enter(int $uid,array $missions,bool $automatic): array {
  return DB::tx(function()use($uid,$missions,$automatic){
   $p=DB::profile($uid,true);if($p['status']!=='active')return self::unavailable($automatic,'This account cannot join the raffle.');
   if(!self::config()['enabled'])return self::unavailable($automatic,'The raffle is closed right now.');
   $cur=self::current();if(!$cur)return self::unavailable($automatic,'The raffle is closed right now.');
   $r=DB::one('SELECT * FROM pe_raffles WHERE id=? FOR UPDATE',[$cur['id']]);
   if($r['status']!=='open'||time()>=self::ts($r['lobby_at']))return self::unavailable($automatic,'Entries for this week are closed. A new raffle opens on Monday.');
   if(DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid])&&!IdentityService::demoContext())return self::unavailable($automatic,'This account cannot join prize draws.');
   $mine=DB::one('SELECT entry_no FROM pe_raffle_entries WHERE raffle_id=? AND user_id=?',[$r['id'],$uid]);if($mine)return ['joined'=>true,'entry_no'=>(int)$mine['entry_no'],'already'=>true];
   if(($missions['week']??'')!==$r['week']||!ProgressionService::weeklyDone($missions))return self::unavailable($automatic,'Finish this week’s goals to enter automatically.');
   $no=(int)$r['entries']+1;DB::run('INSERT INTO pe_raffle_entries(raffle_id,user_id,entry_no,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$r['id'],$uid,$no]);DB::run('UPDATE pe_raffles SET entries=? WHERE id=?',[$no,$r['id']]);
   ProductService::notify($uid,'Pald Raffle entry confirmed','Your weekly goals are complete. You are automatically entered for free as entry #'.$no.'.');
   return ['joined'=>true,'entry_no'=>$no];
  });
 }
 /** True while this week's raffle takes entries (the weekly goal shows "+1 Pald Raffle ticket" only then). */
 public static function entriesOpen(): bool {
  $c=self::config();if(!$c['enabled'])return false;
  $r=DB::one('SELECT status,lobby_at FROM pe_raffles WHERE week=?',[peWeekMonday()]);
  if(!$r)return time()<self::drawTime(peWeekMonday(),$c);
  return $r['status']==='open'&&time()<self::ts($r['lobby_at']);
 }
 /** AdsGram tasks each bonus ticket needs: none while no task block can pay (the ads alone then earn it). */
 public static function tasksPerTicket(array $c): int {return $c['tasks_per_ticket']>0&&ProgressionService::taskRoute(null)?$c['tasks_per_ticket']:0;}
 /** Bonus tickets an entry has earned: one per `ads_per_ticket` raffle ads AND `tasks_per_ticket` tasks, up to max_bonus. */
 public static function bonusFor(int $ads,int $tasks,array $c): int {
  $need=self::tasksPerTicket($c);
  return max(0,min($c['max_bonus'],intdiv($ads,max(1,$c['ads_per_ticket'])),$need?intdiv($tasks,$need):PHP_INT_MAX));
 }
 /** The wait after the n-th raffle ad (operator 2026-10-31: 5–10 minutes): a fixed draw per ad between
  *  ad_cooldown_min and ad_cooldown_max, so every refresh shows the same countdown. */
 public static function cooldownFor(int $raffleId,int $uid,int $ads,array $c): int {
  $lo=$c['ad_cooldown_min'];$hi=$c['ad_cooldown_max'];if($hi<=$lo)return $lo;
  return $lo+(int)(hexdec(substr(hash('sha256','raffle-wait:'.$raffleId.':'.$uid.':'.$ads),0,8))%($hi-$lo+1));
 }
 /** Seconds until this entry may start its next raffle video. */
 private static function adWait(?array $e,array $c): int {return $e&&$e['ad_at']?max(0,self::cooldownFor((int)$e['raffle_id'],(int)$e['user_id'],(int)$e['ads'],$c)-(time()-self::ts((string)$e['ad_at']))):0;}
 /** Ads + tasks → tickets, never fewer than the entry already holds (a settings change cannot take a ticket away). */
 private static function syncTickets(array $e,int $ads,int $tasks,array $c): int {return max((int)$e['tickets'],1+self::bonusFor($ads,$tasks,$c)+self::dailyEarned((int)$e['raffle_id'],(int)$e['user_id']));}
 /* ── Daily goal ticket (operator 2026-11-06) ──────────────────────────────────────────────────────────────────────
    Like the free ticket for joining: once in this week's raffle, finishing TODAY's goal — `daily_ads` rewarded ads and
    `daily_tasks` bonus tasks anywhere in Pald Earn (pe_daily_v2, the same counters the daily goals use) — adds +1
    ticket, once per Manila day while entries are open. The task part is waived while no task block can pay. */
 public static function dailyNeed(array $c): array {return ['ads'=>$c['daily_ads'],'tasks'=>$c['daily_tasks']>0&&ProgressionService::taskRoute(null)?$c['daily_tasks']:0];}
 private static function dailyKey(int $raffleId,int $uid,string $day): string {return 'raffle-daily:'.$raffleId.':'.$uid.':'.$day;}
 private static function dailyEarned(int $raffleId,int $uid): int {
  if($raffleId<=0||$uid<=0)return 0;
  return (int)(DB::one("SELECT COUNT(*) n FROM pe_progress_events WHERE user_id=? AND kind='raffle_daily' AND business_key LIKE ?",[$uid,'raffle-daily:'.$raffleId.':'.$uid.':%'])['n']??0);
 }
 /** Award today's daily-goal ticket when it is due. Cheap when it is not (it runs on every heartbeat): the raffle row is
  *  locked only for a joined player who has just reached today's goal and has not been given today's ticket yet. */
 public static function dailyGoalTicket(int $uid): ?array {
  $c=self::config();if(!$c['enabled']||!$c['daily_enabled']||$uid<=0)return null;
  $day=peToday();$need=self::dailyNeed($c);
  $d=DB::one('SELECT ads,bonus_tasks FROM pe_daily_v2 WHERE user_id=? AND day=?',[$uid,$day]);
  if(!$d||(int)$d['ads']<$need['ads']||(int)$d['bonus_tasks']<$need['tasks'])return null;
  $r=DB::one('SELECT id,status,lobby_at FROM pe_raffles WHERE week=?',[peWeekMonday()]);
  if(!$r||$r['status']!=='open'||time()>=self::ts($r['lobby_at']))return null;
  if(DB::one('SELECT id FROM pe_progress_events WHERE business_key=?',[self::dailyKey((int)$r['id'],$uid,$day)]))return null;
  if(!DB::one('SELECT user_id FROM pe_raffle_entries WHERE raffle_id=? AND user_id=?',[$r['id'],$uid]))return null;
  return DB::tx(function()use($uid,$c,$day){
   $r=DB::one('SELECT id,status,lobby_at FROM pe_raffles WHERE week=? FOR UPDATE',[peWeekMonday()]);
   if(!$r||$r['status']!=='open'||time()>=self::ts($r['lobby_at']))return null;
   $e=DB::one('SELECT * FROM pe_raffle_entries WHERE raffle_id=? AND user_id=? FOR UPDATE',[$r['id'],$uid]);if(!$e)return null;
   if(!ProgressionService::event($uid,self::dailyKey((int)$r['id'],$uid,$day),'raffle_daily',1))return null;
   $tickets=self::syncTickets($e,(int)$e['ads'],(int)$e['tasks'],$c);
   DB::run('UPDATE pe_raffle_entries SET tickets=? WHERE raffle_id=? AND user_id=?',[$tickets,$r['id'],$uid]);
   ProductService::notify($uid,'+1 Pald Raffle ticket','You finished today’s ads and bonus tasks — one more ticket is in the box.');
   return ['tickets'=>$tickets,'ticket'=>true];
  });
 }
 /** Today's goal as the raffle card shows it. */
 private static function dailyState(array $r,?array $me,int $uid,array $c): array {
  $need=self::dailyNeed($c);$d=DB::one('SELECT ads,bonus_tasks FROM pe_daily_v2 WHERE user_id=? AND day=?',[$uid,peToday()])?:['ads'=>0,'bonus_tasks'=>0];
  return ['enabled'=>$c['daily_enabled'],'open'=>$r['status']==='open'&&time()<self::ts($r['lobby_at']),
   'ads'=>min($need['ads'],(int)$d['ads']),'ads_need'=>$need['ads'],'tasks'=>min($need['tasks'],(int)$d['bonus_tasks']),'tasks_need'=>$need['tasks'],
   'earned_today'=>$me?(bool)DB::one('SELECT id FROM pe_progress_events WHERE business_key=?',[self::dailyKey((int)$r['id'],$uid,peToday())]):false,
   'earned'=>$me?self::dailyEarned((int)$r['id'],$uid):0];
 }
 /** An AdsGram task was credited (PartnerTaskService, inside its transaction): it counts toward the next bonus ticket
  *  when the player is already in this week's raffle and bonus entries are still open. */
 public static function taskCredited(int $uid): ?array {
  $c=self::config();if(!$c['enabled']||!$c['ads_enabled']||$c['max_bonus']<1)return null;
  $r=DB::one('SELECT id,status,lobby_at FROM pe_raffles WHERE week=? FOR UPDATE',[peWeekMonday()]);
  if(!$r||$r['status']!=='open'||time()>=self::ts($r['lobby_at'])-$c['bonus_close'])return null;
  $e=DB::one('SELECT * FROM pe_raffle_entries WHERE raffle_id=? AND user_id=? FOR UPDATE',[$r['id'],$uid]);if(!$e)return null;
  $tasks=(int)$e['tasks']+1;$tickets=self::syncTickets($e,(int)$e['ads'],$tasks,$c);
  DB::run('UPDATE pe_raffle_entries SET tasks=?,tickets=? WHERE raffle_id=? AND user_id=?',[$tasks,$tickets,$r['id'],$uid]);
  return ['tasks'=>$tasks,'tickets'=>$tickets,'ticket'=>$tickets>(int)$e['tickets']];
 }
 /** Start one raffle video (bonus entries). The provider alternates Monetag ↔ AdsGram like every other video. */
 public static function adAttempt(int $uid): array {
  self::tick();
  return DB::tx(function()use($uid){
   $p=DB::profile($uid,true);$c=self::config();
   if($p['status']!=='active')throw new \DomainException('New ad rewards are paused for this account. Your balances stay available.');
   if(!$c['enabled'])throw new \DomainException('The raffle is closed right now.');
   if(!$c['ads_enabled']||$c['max_bonus']<1)throw new \DomainException('Bonus entries are off for this draw.');
   $cur=self::current();if(!$cur)throw new \DomainException('The raffle is closed right now.');
   $r=DB::one('SELECT * FROM pe_raffles WHERE id=?',[$cur['id']]);
   if($r['status']!=='open'||time()>=self::ts($r['lobby_at'])-$c['bonus_close'])throw new \DomainException('Bonus videos are closed for this draw. Your tickets are saved.');
   $e=DB::one('SELECT * FROM pe_raffle_entries WHERE raffle_id=? AND user_id=? FOR UPDATE',[$r['id'],$uid]);
   if(!$e)throw new \DomainException('Join the raffle first, then watch videos for bonus entries.');
   if((int)$e['tickets']-1>=$c['max_bonus'])throw new \DomainException('You already have the most bonus entries for this draw.');
   // Every video the bonus tickets can use is watched: the rest is bonus tasks.
   if((int)$e['ads']>=$c['max_bonus']*$c['ads_per_ticket'])throw new \DomainException('Your raffle videos are complete. Finish bonus tasks for your next tickets.');
   if(!AdService::ready()&&!IdentityService::demoContext())throw new \DomainException('Videos are not available right now. Please try again later.');
   // One tap = a Monetag + AdsGram pair = one raffle ad (2026-10-30).
   $out=AdService::pairAttempt($uid,'raffle','raffle:'.$r['id'],function()use($e,$c){
    $wait=self::adWait($e,$c);if($wait>0)throw new \DomainException('Your next raffle video is ready in '.($wait>=60?intdiv($wait,60).':'.str_pad((string)($wait%60),2,'0',STR_PAD_LEFT).' minutes':$wait.' seconds').'.');
   },function(int $seq,string $pair)use($uid,$r){
    $offer=LedgerService::reserve($uid,'raffle-ad',0);if(!$offer)throw new \DomainException('This video is unavailable. Please try again.');
    $id=DB::id();
    DB::run('INSERT INTO pe_ad_attempts_v2(id,user_id,placement,team_id,week,offer_id,created_at) VALUES(?,?,?,NULL,?,?,UTC_TIMESTAMP())',[$id,$uid,'raffle',peWeekMonday(),$offer]);
    DB::run('INSERT INTO pe_raffle_ads(attempt_id,raffle_id,user_id,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$id,$r['id'],$uid]);
    return $id;});
   return $out+['placement'=>'raffle','demo'=>IdentityService::demoContext()];
  });
 }
 /** Called by AdService::credit (inside its transaction, profile locked) for a confirmed raffle video. */
 /** $unit = this video completes an ad (both videos of its pair confirmed): only then does the bonus progress move. */
 public static function grantAd(array $a,int $estimate,bool $unit=true): array {
  $uid=(int)$a['user_id'];$row=DB::one('SELECT * FROM pe_raffle_ads WHERE attempt_id=? FOR UPDATE',[$a['id']]);
  if(!$row)throw new \DomainException('Unknown raffle video.');
  if($row['credited_at'])return ['credited'=>true,'duplicate'=>true];
  LedgerService::release($a['offer_id']);
  DB::run("UPDATE pe_ad_attempts_v2 SET status='credited',estimate_nano=?,valued_at=UTC_TIMESTAMP() WHERE id=?",[$estimate,$a['id']]);
  BudgetService::allocateAd($a['id']);
  // The raffle row lock orders this with the lock(): a video confirmed after entries closed is valued but counts nothing.
  $c=self::config();$r=DB::one('SELECT id,status,lobby_at FROM pe_raffles WHERE id=? FOR UPDATE',[$row['raffle_id']]);
  $e=DB::one('SELECT * FROM pe_raffle_entries WHERE raffle_id=? AND user_id=? FOR UPDATE',[$row['raffle_id'],$uid]);$counted=false;$ticket=false;
  if($unit&&$r&&$e&&$r['status']==='open'&&time()<self::ts($r['lobby_at'])){
   $ads=(int)$e['ads']+1;$tickets=self::syncTickets($e,$ads,(int)$e['tasks'],$c);$ticket=$tickets>(int)$e['tickets'];
   DB::run('UPDATE pe_raffle_entries SET ads=?,tickets=?,ad_at=UTC_TIMESTAMP() WHERE raffle_id=? AND user_id=?',[$ads,$tickets,$row['raffle_id'],$uid]);$counted=true;
  }
  DB::run('UPDATE pe_raffle_ads SET credited_at=UTC_TIMESTAMP(),provider=?,counted=? WHERE attempt_id=?',[$a['provider'],$counted?1:0,$a['id']]);
  if(!$unit)return ['credited'=>true,'pair'=>'half','counted'=>false];
  DB::run('INSERT INTO pe_daily_v2(user_id,day,ads) VALUES(?,?,1) ON DUPLICATE KEY UPDATE ads=ads+1',[$uid,peToday()]);
  ProgressionService::autoDaily($uid);
  return ['credited'=>true,'raffle_ticket'=>$ticket,'counted'=>$counted];
 }

 /** Small summary for the app bootstrap (home button and the automatic live room). Null when the raffle is closed. */
 public static function summary(int $uid): ?array {
  self::tick();$cfg=self::config();if(!$cfg['enabled'])return null;$r=self::current();if(!$r)return null;
  $me=DB::one('SELECT entry_no,tickets FROM pe_raffle_entries WHERE raffle_id=? AND user_id=?',[$r['id'],$uid]);
  $next=in_array($r['status'],['open','locked'],true)?null:self::drawTime((new \DateTimeImmutable((string)$r['week']))->modify('+7 days')->format('Y-m-d'),$cfg);
  return ['id'=>(int)$r['id'],'status'=>$r['status'],'lobby_at'=>self::iso($r['lobby_at']),'draw_at'=>self::iso($r['draw_at']),'gap'=>(int)$r['gap_seconds'],'prize_blue_micro'=>(int)$r['prize_blue_micro'],'winners'=>(int)$r['winners'],'entries'=>(int)$r['entries'],'joined'=>(bool)$me,'entry_no'=>$me?(int)$me['entry_no']:null,'tickets'=>$me?max(1,(int)$me['tickets']):0,'next_draw_at'=>$next?self::iso($next):null,'now'=>self::iso(time())];
 }
 private static function photo(?string $url): ?string {$u=trim((string)$url);return $u!==''&&strlen($u)<=2048&&preg_match('~^https://~i',$u)?$u:null;}
 /** Revealed winners only (never one before its reveal time), with the ticket the draw landed on and the payment time. */
 private static function revealed(array $r,int $uid): array {
  $out=[];foreach(DB::all('SELECT w.draw_no,w.user_id,w.entry_no,w.ticket,w.reveal_at,w.paid_at,w.prize_blue_micro,u.username,p.telegram_photo_url photo,p.level FROM pe_raffle_winners w JOIN pe_users u ON u.id=w.user_id LEFT JOIN pe_profiles p ON p.user_id=w.user_id WHERE w.raffle_id=? AND w.reveal_at<=UTC_TIMESTAMP() ORDER BY w.draw_no',[$r['id']]) as $x){
   $self=(int)$x['user_id']===$uid;$out[]=['draw_no'=>(int)$x['draw_no'],'no'=>(int)$x['entry_no'],'ticket'=>$x['ticket']!==null?(int)$x['ticket']:null,'name'=>$self?(string)$x['username']:BotService::mask((string)$x['username']),'self'=>$self,'photo'=>self::photo($x['photo']),'level'=>max(1,(int)($x['level']??1)),
    'reveal_at'=>self::iso($x['reveal_at']),'paid_at'=>self::iso($x['paid_at']),'prize_blue_micro'=>(int)$x['prize_blue_micro']];}
  return $out;
 }
 /** The crystal box: entries (≤ BOX_LIMIT, a stable sample when there are more — the viewer and winners always in) with their tickets. */
 private static function box(array $r,int $uid): array {
  $locked=in_array($r['status'],['locked','done','void'],true);$frozen=[];
  if($locked){if((int)$r['algo']>=2)foreach(self::parsePool($r['pool']) as [$no,$t])$frozen[$no]=$t;else foreach(array_filter(explode(',',(string)$r['pool']),'strlen') as $no)$frozen[(int)$no]=1;}
  $rows=DB::all('SELECT e.entry_no,e.user_id,e.tickets,u.username,p.telegram_photo_url photo,p.level FROM pe_raffle_entries e JOIN pe_users u ON u.id=e.user_id LEFT JOIN pe_profiles p ON p.user_id=e.user_id
   LEFT JOIN pe_raffle_winners w ON w.raffle_id=e.raffle_id AND w.user_id=e.user_id AND w.reveal_at<=UTC_TIMESTAMP()
   WHERE e.raffle_id=? ORDER BY (e.user_id=?) DESC,(w.user_id IS NOT NULL) DESC,SHA2(CONCAT(e.raffle_id,\':\',e.entry_no),256) LIMIT '.self::BOX_LIMIT,[$r['id'],$uid]);
  $out=[];foreach($rows as $x){$no=(int)$x['entry_no'];if($locked&&!isset($frozen[$no]))continue;$self=(int)$x['user_id']===$uid;
   $out[]=['no'=>$no,'name'=>$self?(string)$x['username']:BotService::mask((string)$x['username']),'self'=>$self,'tickets'=>$locked?$frozen[$no]:max(1,(int)$x['tickets']),'photo'=>self::photo($x['photo']),'level'=>max(1,(int)($x['level']??1))];}
  usort($out,fn($a,$b)=>$a['no']<=>$b['no']);
  $players=$locked?count($frozen):(int)$r['entries'];$tickets=$locked?array_sum($frozen):(int)(DB::one('SELECT COALESCE(SUM(tickets),0) n FROM pe_raffle_entries WHERE raffle_id=?',[$r['id']])['n']??0);
  return ['entries'=>$out,'players'=>$players,'tickets'=>$tickets,'shown'=>count($out)];
 }
 /** Everything a player needs to check a draw. The seed only once the draw is finished; the pool once it is frozen. */
 private static function fair(array $r): array {
  $finished=in_array($r['status'],['done','void'],true);$locked=$finished||$r['status']==='locked';$v2=(int)$r['algo']>=2;$round=$r['beacon_round']!==null?(int)$r['beacon_round']:null;
  return ['algo'=>$v2?2:1,'seed_hash'=>$r['seed_hash'],'committed_at'=>self::iso($r['committed_at']??null),'locked_at'=>self::iso($r['locked_at']??null),
   'beacon_round'=>$round,'beacon_at'=>$round?self::iso(self::beaconTime($round)):null,'beacon_chain'=>self::BEACON['chain'],'beacon'=>$locked?($r['beacon']??null):null,
   'pool_hash'=>$locked?$r['pool_hash']:null,'tickets'=>(int)($r['tickets']??0),'seed'=>$finished?$r['seed']:null,
   'pool'=>$finished&&$r['pool']!==null&&$r['pool']!==''?($v2?self::parsePool($r['pool']):array_map('intval',explode(',',(string)$r['pool']))):null];
 }
 private static function adState(array $r,?array $me,array $c): array {
  // A Monetag + AdsGram pair that stopped halfway: the next tap plays its second video at once.
  $pair=$me?AdService::pairState((int)$me['user_id'],'raffle','raffle:'.$r['id']):null;
  $close=self::ts($r['lobby_at'])-$c['bonus_close'];$bonus=$me?max(0,(int)$me['tickets']-1):0;$ads=$me?(int)$me['ads']:0;$tasks=$me?(int)($me['tasks']??0):0;$capped=$bonus>=$c['max_bonus'];
  // Progress toward the next ticket: what is left after the tickets already earned (extra ads or tasks carry over).
  $per=$c['ads_per_ticket'];$tNeed=self::tasksPerTicket($c);
  return ['enabled'=>$c['ads_enabled']&&$c['max_bonus']>0,'per_ticket'=>$per,'tasks_per_ticket'=>$tNeed,'max_bonus'=>$c['max_bonus'],'cooldown_min'=>$c['ad_cooldown_min'],'cooldown_max'=>$c['ad_cooldown_max'],
   'close_at'=>self::iso($close),'open'=>$r['status']==='open'&&time()<$close,'ads'=>$ads,'tasks'=>$tasks,
   'progress'=>$capped?$per:min($per,max(0,$ads-$bonus*$per)),'task_progress'=>$capped?$tNeed:min($tNeed,max(0,$tasks-$bonus*$tNeed)),'bonus'=>$bonus,'capped'=>$capped,
   'ads_full'=>!$capped&&$ads>=$c['max_bonus']*$per,'wait'=>$pair?0:self::adWait($me,$c),'pair'=>$pair,'ready'=>AdService::ready()||IdentityService::demoContext()];
 }
 /** Everything the raffle page shows. Only revealed winners are ever sent; the seed only once the draw is done. */
 public static function state(int $uid): array {
  // missions() may create the free entry, so read the draw summary afterwards.
  $m=ProgressionService::missions($uid);
  try{self::dailyGoalTicket($uid);}catch(\Throwable $e){error_log('Raffle daily ticket: '.$e->getMessage());}
  $sum=self::summary($uid);if(!$sum)return ['enabled'=>false];
  $r=DB::one('SELECT * FROM pe_raffles WHERE id=?',[$sum['id']]);$cfg=self::config();
  $tasks=ProgressionService::weeklyTasks($m);
  $done=ProgressionService::weeklyDone($m);$doneCount=$done?count($tasks):count(array_filter($tasks,fn($x)=>$x['have']>=$x['need']));
  $profile=DB::profile($uid);$blocked=$profile['status']!=='active'||(!IdentityService::demoContext()&&(bool)DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid]));
  $me=DB::one('SELECT raffle_id,user_id,entry_no,tickets,ads,tasks,ad_at FROM pe_raffle_entries WHERE raffle_id=? AND user_id=?',[$r['id'],$uid]);
  $reveals=[];$lobby=self::ts($r['lobby_at']);for($i=1;$i<=(int)$r['winners'];$i++)$reveals[]=self::iso($lobby+$i*(int)$r['gap_seconds']);
  // Compatibility field names retained for older clients; these are award slots, never a wallet-funding check.
  $availablePrizes=$r['status']==='open'?(int)$r['winners']:(int)$r['drawn'];
  $box=self::box($r,$uid);$fair=self::fair($r);
  $last=DB::one("SELECT * FROM pe_raffles WHERE week<? AND status='done' ORDER BY week DESC LIMIT 1",[$r['week']]);
  $history=[];foreach(DB::all("SELECT r.week,r.status,r.entries,r.tickets,r.drawn,r.prize_blue_micro,r.algo,r.seed_hash,r.draw_at,(SELECT GROUP_CONCAT(u.username ORDER BY w.draw_no SEPARATOR '\n') FROM pe_raffle_winners w JOIN pe_users u ON u.id=w.user_id WHERE w.raffle_id=r.id) names,(SELECT GROUP_CONCAT(w.user_id ORDER BY w.draw_no) FROM pe_raffle_winners w WHERE w.raffle_id=r.id) ids FROM pe_raffles r WHERE r.week<? AND r.status IN ('done','void') ORDER BY r.week DESC LIMIT 6",[$r['week']]) as $h){
   $names=array_filter(explode("\n",(string)$h['names']),'strlen');$ids=array_map('intval',array_filter(explode(',',(string)$h['ids']),'strlen'));
   $history[]=['week'=>$h['week'],'status'=>$h['status'],'entries'=>(int)$h['entries'],'tickets'=>(int)$h['tickets'],'drawn'=>(int)$h['drawn'],'prize_blue_micro'=>(int)$h['prize_blue_micro'],'algo'=>(int)$h['algo'],'seed_hash'=>$h['seed_hash'],'draw_at'=>self::iso($h['draw_at']),
    'winners'=>array_map(fn($n,$id)=>['name'=>$id===$uid?$n:BotService::mask($n),'self'=>$id===$uid],array_values($names),array_slice($ids,0,count($names)))];}
  return $sum+['enabled'=>true,'week'=>$r['week'],'eligible'=>$done&&!$blocked,'entry_blocked'=>$blocked,'weekly'=>['done'=>$doneCount,'total'=>count($tasks),'tasks'=>$tasks],
   'box'=>$box,'my_tickets'=>$me?max(1,(int)$me['tickets']):0,'ads'=>self::adState($r,$me,$cfg),'daily'=>self::dailyState($r,$me,$uid,$cfg),'winners_revealed'=>self::revealed($r,$uid),'reveals'=>$reveals,'drawn'=>(int)$r['drawn'],
   'funded_prizes'=>$availablePrizes,'available_prizes'=>$availablePrizes,'funding_mode'=>'admin','note'=>$r['note'],'fair'=>$fair,'permit'=>$cfg['permit'],
   // One player in the box wins the solo prize automatically (operator 2026-10-31).
   'solo_prize_blue_micro'=>$cfg['solo_prize_blue']*1000000,'solo'=>in_array($r['status'],['locked','done'],true)&&(int)$r['drawn']===1&&$box['players']===1,
   // V3.1 keys kept for any cached copy of the old page.
   'seed_hash'=>$r['seed_hash'],'seed'=>$fair['seed'],'pool'=>$fair['algo']===1?$fair['pool']:null,
   'last'=>$last?['week'=>$last['week'],'winners'=>self::revealed($last,$uid),'entries'=>(int)$last['entries'],'tickets'=>(int)$last['tickets'],'drawn'=>(int)$last['drawn'],'fair'=>self::fair($last)]:null,
   'history'=>$history];
 }
 /** The public record of one finished draw (any player can check it). */
 public static function draw(string $week,int $uid): array {
  if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$week))throw new \DomainException('Choose a finished draw.');
  $r=DB::one("SELECT * FROM pe_raffles WHERE week=? AND status IN ('done','void')",[$week]);if(!$r)throw new \DomainException('This draw has not finished yet.');
  return ['week'=>$r['week'],'status'=>$r['status'],'entries'=>(int)$r['entries'],'tickets'=>(int)$r['tickets'],'drawn'=>(int)$r['drawn'],'draw_at'=>self::iso($r['draw_at']),'note'=>$r['note'],'winners'=>self::revealed($r,$uid),'fair'=>self::fair($r)];
 }

 // ---------- operator ----------
 /** Save the operator's settings; an open raffle that has not locked yet follows the new schedule and prize. */
 public static function saveConfig(array $in,string $actor,string $reason): array {
  $c=self::config();foreach(['enabled','ads_enabled','beacon','daily_enabled'] as $k)if(array_key_exists($k,$in))$c[$k]=!empty($in[$k]);
  foreach(['weekday','winners','prize_blue','gap_seconds','ads_per_ticket','tasks_per_ticket','max_bonus','ad_cooldown_min','ad_cooldown_max','bonus_close','solo_prize_blue','daily_ads','daily_tasks'] as $k)if(isset($in[$k])&&$in[$k]!=='')$c[$k]=(int)$in[$k];
  if(isset($in['time']))$c['time']=(string)$in['time'];if(array_key_exists('permit',$in))$c['permit']=(string)$in['permit'];
  ProductService::set('raffle',$c,$actor,$reason);self::reload();$c=self::config();
  $r=DB::one("SELECT * FROM pe_raffles WHERE week=? FOR UPDATE",[peWeekMonday()]);
  if($r&&in_array($r['status'],['open','cancelled','skipped'],true)){
   $lobby=self::drawTime((string)$r['week'],$c);$draw=$lobby+$c['winners']*$c['gap_seconds'];
   if(time()<$lobby&&$c['enabled']){
    // The seed stays committed. The beacon round follows the new closing time (always later than now, so still unknown).
    $round=(int)$r['algo']>=2&&$r['seed']!==null&&$c['beacon']?self::beaconRound($lobby):null;
    DB::run("UPDATE pe_raffles SET status='open',note=NULL,done_at=NULL,lobby_at=?,draw_at=?,gap_seconds=?,prize_blue_micro=?,winners=?,beacon_round=IF(algo>=2,?,beacon_round),beacon=NULL,beacon_tried_at=NULL WHERE id=?",[self::utc($lobby),self::utc($draw),$c['gap_seconds'],$c['prize_blue']*1000000,$c['winners'],$round,$r['id']]);
    if($r['seed']===null)self::commit((int)$r['id']);
    // This week's raffle posts already in the channels follow the new values — corrected in place.
    BotService::refreshRafflePosts(DB::one('SELECT * FROM pe_raffles WHERE id=?',[$r['id']]));
   }
   elseif(!$c['enabled']&&$r['status']==='open')self::cancel((int)$r['id'],'The operator closed the raffle before the draw.');
  }
  if($c['enabled'])self::current();
  return ['saved'=>true,'config'=>$c]; // the dashboard re-reads admin() outside this transaction
 }
 /** Who the one-time upgrade announcement reaches: the channels, players who joined a raffle before, everyone else. */
 public static function announceCounts(): array {
  $past=(int)(DB::one('SELECT COUNT(DISTINCT e.user_id) n FROM pe_raffle_entries e JOIN pe_users u ON u.id=e.user_id WHERE u.tg_id>0')['n']??0);
  $all=(int)(DB::one("SELECT COUNT(*) n FROM pe_users u JOIN pe_profiles p ON p.user_id=u.id WHERE p.status='active' AND u.tg_id>0 AND COALESCE(u.is_dummy,0)=0 AND NOT EXISTS(SELECT 1 FROM pe_raffle_entries e WHERE e.user_id=u.id)")['n']??0);
  $sent=(int)(DB::one("SELECT COUNT(*) n FROM pe_bot_outbox WHERE dedupe LIKE 'raffle_update:crystal-box%'")['n']??0);
  return ['channels'=>count(BotService::settings()['destinations']),'participants'=>$past,'players'=>$all,'queued'=>$sent];
 }
 /** Queue the upgrade announcement once (dedupe per person): channel post, a personal note to past participants, a DM to everyone else. */
 public static function announce(string $actor,string $reason): array {
  $c=self::config();if(!$c['enabled'])throw new \DomainException('Open the raffle first, then announce it.');
  $r=self::current();if(!$r)throw new \DomainException('Open the raffle first, then announce it.');
  $vars=BotService::raffleVars($r);$tag='raffle_update:crystal-box';$posts=BotService::queue('raffle_update',$vars,$tag);$you=0;$all=0;$past=[];
  foreach(DB::all('SELECT DISTINCT user_id FROM pe_raffle_entries') as $e){$uid=(int)$e['user_id'];$past[$uid]=true;if(BotService::queueDm('raffle_update_you',$uid,$vars,$tag.':'.$uid))$you++;}
  foreach(DB::all("SELECT u.id FROM pe_users u JOIN pe_profiles p ON p.user_id=u.id WHERE p.status='active' AND u.tg_id>0 AND COALESCE(u.is_dummy,0)=0") as $u){$uid=(int)$u['id'];if(isset($past[$uid]))continue;if(BotService::queueDm('raffle_update_dm',$uid,$vars,$tag.':'.$uid))$all++;}
  ProductService::audit($actor,'raffle_announce',$reason,['posts'=>$posts,'participants'=>$you,'players'=>$all]);
  return ['posts'=>$posts,'participants'=>$you,'players'=>$all,'counts'=>self::announceCounts()];
 }
 /** Dashboard view: settings, this week's draw with entries, and history with seeds for verification. */
 public static function admin(): array {
  self::tick();$c=self::config();$r=$c['enabled']?self::current():DB::one('SELECT * FROM pe_raffles WHERE week=?',[peWeekMonday()]);
  $week=$r?['row'=>array_diff_key($r,['seed'=>1])+['seed'=>in_array($r['status'],['done','void'],true)?$r['seed']:null],'fair'=>self::fair($r),
   'entries'=>DB::all('SELECT e.entry_no,e.user_id,u.username,u.tg_id,e.tickets,e.ads,e.created_at FROM pe_raffle_entries e JOIN pe_users u ON u.id=e.user_id WHERE e.raffle_id=? ORDER BY e.entry_no',[$r['id']]),
   'videos'=>(int)(DB::one('SELECT COUNT(*) n FROM pe_raffle_ads WHERE raffle_id=? AND credited_at IS NOT NULL',[$r['id']])['n']??0),
   'winners'=>DB::all('SELECT w.draw_no,w.user_id,u.username,w.entry_no,w.ticket,w.reveal_at,w.paid_at,w.prize_blue_micro FROM pe_raffle_winners w JOIN pe_users u ON u.id=w.user_id WHERE w.raffle_id=? AND w.reveal_at<=UTC_TIMESTAMP() ORDER BY w.draw_no',[$r['id']])]:null;
  $history=DB::all("SELECT r.id,r.week,r.status,r.entries,r.tickets,r.drawn,r.algo,r.prize_blue_micro,r.seed_hash,IF(r.status IN ('done','void'),r.seed,NULL) seed,r.beacon_round,r.beacon,r.pool_hash,r.note,r.draw_at,(SELECT GROUP_CONCAT(CONCAT(w.draw_no,'. ',u.username,' #',w.entry_no) ORDER BY w.draw_no SEPARATOR ' · ') FROM pe_raffle_winners w JOIN pe_users u ON u.id=w.user_id WHERE w.raffle_id=r.id AND w.reveal_at<=UTC_TIMESTAMP()) winners FROM pe_raffles r ORDER BY r.week DESC LIMIT 12");
  return ['config'=>$c,'week'=>$week,'history'=>$history,'funding_mode'=>'admin','announce'=>self::announceCounts(),'now'=>self::iso(time())];
 }
}

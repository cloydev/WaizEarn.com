<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Spin Wheel (operator request, 2026-10-29).
 *
 *  Tickets  — one ticket = one spin. Tickets come from rewarded videos on the wheel page (one "ad" = a Monetag video
 *             plus an AdsGram video, the provider cycle alternates them), +1 for each claimed daily goal and +5 for the
 *             weekly goal. Video tickets follow a 10-ticket cycle: 1, 2, 2, 4, 2 ads, then the last five in a shuffled
 *             order — exactly 30 ads (60 videos) for every 10 tickets. The next ticket's need is always shown.
 *  Prizes   — a prize is only drawable while its fund can pay it (the 250-Point floor and the guarantee always pay).
 *             An unfunded slice's chance moves to the floor. The wheel itself shows no locks; the Odds tab shows
 *             fixed default display percentages (operator 2026-10-31), independent of these server draw weights.
 *             A big reward (3 Blue or more) is guaranteed within every 10 spins.
 *  Funding  — each confirmed wheel ad is valued like every other ad (ads.value_per_ad_nano, 1,000 ads = $0.60 — the Watch Value). Prize
 *             slices (Gold, Iron, Starlight, …) are paid from the wheel fund: operator deposits ("fund the spin page
 *             first"), goal-ticket backing from the activity pool and prize_share_pct of each wheel ad (0 by default).
 *  Jackpot  — rounds of round_target ads (1,300): the first 1,000 build the round's jackpot (= 100 Blue) and it goes
 *             live when the 1,000th ad completes; the last round_system_ads (300) are the system's share (operator
 *             2026-10-30). A spin that lands on the jackpot takes the whole live pool; whatever is still live when a
 *             3-day window closes is drawn among that window's spinners, one chance per spin (seed recorded).
 */
final class WheelService {
 /** A "big" reward resets the guarantee: 3 Blue or more (3 Blue = 30,000,000 nano). */
 public const BIG_NANO=30000000;
 public const ANCHOR='2026-01-01';
 private static ?array $cfg=null;

 public static function defaults(): array {
  return [
   'version'=>2,
   'enabled'=>true,
   // Weights are out of 100,000 (0.001% steps). Amounts use ledger units: Points whole, Iron whole, Gold milli, Blue micro.
   'slices'=>[
    ['key'=>'gold25a','kind'=>'gold','amount'=>25000,'weight'=>5000,'label'=>'25 Gold','icon'=>'gold'],
    ['key'=>'wdp','kind'=>'item','amount'=>200000000,'weight'=>10,'label'=>'Weekly Diamond Pass','icon'=>'mlbb-wdp','item'=>'mlbb-wdp1'],
    ['key'=>'pts250a','kind'=>'points','amount'=>250,'weight'=>43593,'label'=>'250 Points','icon'=>'points','floor'=>true],
    ['key'=>'starlight','kind'=>'item','amount'=>500000000,'weight'=>4,'label'=>'Starlight','icon'=>'mlbb-starlight','item'=>'mlbb-starlight'],
    ['key'=>'iron100','kind'=>'iron','amount'=>100,'weight'=>2000,'label'=>'100 Iron','icon'=>'iron'],
    ['key'=>'gold25b','kind'=>'gold','amount'=>25000,'weight'=>5000,'label'=>'25 Gold','icon'=>'gold'],
    ['key'=>'jackpot','kind'=>'jackpot','amount'=>0,'weight'=>300,'label'=>'Blue Jackpot','icon'=>'blue'],
    ['key'=>'pts250b','kind'=>'points','amount'=>250,'weight'=>43593,'label'=>'250 Points','icon'=>'points','floor'=>true],
    ['key'=>'blue3','kind'=>'blue','amount'=>3000000,'weight'=>500,'label'=>'3 Blue','icon'=>'blue'],
   ],
   'guarantee'=>['every'=>10,'slice'=>'blue3'],
   'ticket_pairs'=>[1,2,2,4,2],
   'ticket_shuffle'=>[3,3,4,4,5],
   'ad_tickets_per_day'=>10,
   'ad_cooldown_seconds'=>120,
   'daily_goal_tickets'=>1,
   'weekly_goal_tickets'=>5,
   'prize_share_pct'=>0,
   'round_target'=>1300,
   'round_system_ads'=>300,
   'ticket_backing_nano'=>4000000,
   'window_days'=>3,
   'jackpot_min_blue_micro'=>1000000,
  ];
 }

 public static function config(): array {
  if(self::$cfg!==null)return self::$cfg;
  $saved=self::upgrade((array)(ProductService::setting('wheel',[])?:[]));
  return self::$cfg=self::normalize(array_replace(self::defaults(),$saved));
 }
 /** Settings saved before 2026-10-30 (version 1) take the new rules: the 100 Iron slice (its chance taken from the
  *  floor slices) and the 1,300-ad jackpot round (1,000 jackpot + 300 system ads, no prize share). */
 private static function upgrade(array $s): array {
  if(!$s||(int)($s['version']??1)>=2)return $s;
  $slices=array_values((array)($s['slices']??[]));
  if($slices&&count($slices)<12&&!array_filter($slices,fn($x)=>($x['kind']??'')==='iron')){
   $floors=array_keys(array_filter($slices,fn($x)=>!empty($x['floor'])));$need=2000;
   if($floors&&array_sum(array_map(fn($i)=>(int)($slices[$i]['weight']??0),$floors))>$need*2){
    $each=intdiv($need,count($floors));foreach($floors as $n=>$i)$slices[$i]['weight']=(int)$slices[$i]['weight']-($n===count($floors)-1?$need-$each*(count($floors)-1):$each);
    $iron=['key'=>'iron100','kind'=>'iron','amount'=>100,'weight'=>$need,'label'=>'100 Iron','icon'=>'iron'];
    $at=array_search('starlight',array_column($slices,'key'),true);array_splice($slices,$at===false?count($slices):$at+1,0,[$iron]);
    $s['slices']=$slices;
   }
  }
  unset($s['jackpot_share_pct']);$s['prize_share_pct']=0;$s['round_target']=1300;$s['round_system_ads']=300;$s['version']=2;
  return $s;
 }
 public static function reload(): void {self::$cfg=null;}

 /** Validated configuration; throws DomainException with the field that is wrong. */
 public static function normalize(array $c): array {
  $d=self::defaults();
  $slices=[];$keys=[];$jackpots=0;$floors=0;
  foreach(array_values((array)($c['slices']??[])) as $i=>$s){
   $key=strtolower(trim((string)($s['key']??'')));
   if(!preg_match('/^[a-z0-9_-]{2,24}$/D',$key)||isset($keys[$key]))throw new \DomainException('Slice '.($i+1).': use a unique key of 2–24 letters or digits.');
   $keys[$key]=true;
   $kind=(string)($s['kind']??'');
   if(!in_array($kind,['points','iron','gold','blue','item','jackpot','ticket'],true))throw new \DomainException('Slice '.($i+1).': choose Points, Iron, Gold, Blue, item, jackpot or ticket.');
   $amount=(int)($s['amount']??0);$weight=(int)($s['weight']??0);
   $max=['points'=>10000000,'iron'=>100000,'gold'=>1000000000,'blue'=>1000000000000,'item'=>1000000000000,'jackpot'=>0,'ticket'=>20][$kind];
   if($kind!=='jackpot'&&($amount<1||$amount>$max))throw new \DomainException('Slice '.($i+1).': enter an amount from 1 to '.number_format($max).'.');
   if($weight<0||$weight>100000)throw new \DomainException('Slice '.($i+1).': chance weight must be 0–100,000.');
   if($kind==='jackpot')$jackpots++;
   $floor=$kind==='points'&&!empty($s['floor']);if($floor)$floors++;
   $label=mb_substr(trim((string)($s['label']??'')),0,40);if($label==='')throw new \DomainException('Slice '.($i+1).': enter a label.');
   $slices[]=['key'=>$key,'kind'=>$kind,'amount'=>$kind==='jackpot'?0:$amount,'weight'=>$weight,'label'=>$label,
    'icon'=>preg_replace('/[^a-z0-9:_-]/i','',(string)($s['icon']??'')),'item'=>preg_replace('/[^a-z0-9_-]/i','',(string)($s['item']??'')),'floor'=>$floor];
  }
  if(count($slices)<4||count($slices)>12)throw new \DomainException('The wheel needs 4 to 12 slices.');
  if($jackpots>1)throw new \DomainException('Use at most one jackpot slice.');
  if(!$floors)throw new \DomainException('Mark at least one Points slice as the floor prize (it always pays).');
  if(array_sum(array_column($slices,'weight'))<1)throw new \DomainException('At least one slice needs a chance above zero.');
  $g=(array)($c['guarantee']??$d['guarantee']);$every=(int)($g['every']??10);$gs=(string)($g['slice']??'');
  if($every<2||$every>100)throw new \DomainException('The guarantee must come within 2 to 100 spins.');
  if(!isset($keys[$gs]))throw new \DomainException('Choose the guarantee slice from the wheel.');
  foreach($slices as $s)if($s['key']===$gs&&!in_array($s['kind'],['blue','item','gold','iron','points'],true))throw new \DomainException('The guarantee slice must be a Blue, item, Gold, Iron or Points prize.');
  $pairs=array_map('intval',(array)($c['ticket_pairs']??[]));$shuffle=array_map('intval',(array)($c['ticket_shuffle']??[]));
  if(count($pairs)+count($shuffle)!==10)throw new \DomainException('The ticket cycle has exactly 10 tickets.');
  foreach(array_merge($pairs,$shuffle) as $n)if($n<1||$n>10)throw new \DomainException('Each ticket needs 1 to 10 ads.');
  $int=static function(string $k,int $min,int $max)use($c,$d):int{$v=(int)($c[$k]??$d[$k]);if($v<$min||$v>$max)throw new \DomainException(str_replace('_',' ',$k).' must be '.$min.'–'.$max.'.');return $v;};
  $round=$int('round_target',10,1000000);$system=$int('round_system_ads',0,1000000);
  if($system>=$round)throw new \DomainException('The system ads must be fewer than the round size, so the jackpot gets ads too.');
  return ['version'=>2,'enabled'=>!empty($c['enabled']),'slices'=>$slices,'guarantee'=>['every'=>$every,'slice'=>$gs],'ticket_pairs'=>$pairs,'ticket_shuffle'=>$shuffle,
   'ad_tickets_per_day'=>$int('ad_tickets_per_day',0,100),'ad_cooldown_seconds'=>$int('ad_cooldown_seconds',0,3600),'daily_goal_tickets'=>$int('daily_goal_tickets',0,20),'weekly_goal_tickets'=>$int('weekly_goal_tickets',0,50),
   'prize_share_pct'=>$int('prize_share_pct',0,100),'round_target'=>$round,'round_system_ads'=>$system,'ticket_backing_nano'=>$int('ticket_backing_nano',0,1000000000),
   'window_days'=>$int('window_days',1,14),'jackpot_min_blue_micro'=>$int('jackpot_min_blue_micro',10000,1000000000000)];
 }

 // ---------------------------------------------------------------- accounts & tickets
 private static function row(int $uid,bool $lock=false): array {
  DB::run('INSERT INTO pe_wheel_users(user_id,updated_at) VALUES(?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE user_id=user_id',[$uid]);
  $w=DB::one('SELECT * FROM pe_wheel_users WHERE user_id=?'.($lock?' FOR UPDATE':''),[$uid]);
  if(($w['ads_day']??null)!==peToday()){
   if($lock)DB::run('UPDATE pe_wheel_users SET ads_day=?,ad_tickets_today=0 WHERE user_id=?',[peToday(),$uid]);
   $w['ads_day']=peToday();$w['ad_tickets_today']=0;
  }
  return $w;
 }
 /** The 10 ad counts of one ticket cycle: the first five are fixed, the last five shuffled per player and cycle. */
 public static function cycleCosts(int $uid,int $cycle): array {
  $c=self::config();$rest=$c['ticket_shuffle'];$seed=hash('sha256','pald-wheel-cycle:'.$uid.':'.$cycle,true);
  for($i=count($rest)-1;$i>0;$i--){$j=ord($seed[$i])%($i+1);[$rest[$i],$rest[$j]]=[$rest[$j],$rest[$i]];}
  return array_merge($c['ticket_pairs'],$rest);
 }
 /** Idempotent ticket movement (business key), with optional backing moved from the activity pool into the wheel fund. */
 public static function addTickets(int $uid,int $delta,string $source,string $key,int $backingNano=0): bool {
  if(!DB::get()->inTransaction())throw new \LogicException('Ticket changes require a transaction.');
  if(DB::one('SELECT id FROM pe_wheel_tickets WHERE business_key=?',[$key]))return false;
  self::row($uid,true);
  if($delta<0&&(int)DB::one('SELECT tickets FROM pe_wheel_users WHERE user_id=?',[$uid])['tickets']+$delta<0)throw new \DomainException('You need a ticket to spin.');
  DB::run('INSERT INTO pe_wheel_tickets(user_id,business_key,source,delta,backing_nano,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$uid,$key,$source,$delta,$backingNano]);
  DB::run('UPDATE pe_wheel_users SET tickets=tickets+?,updated_at=UTC_TIMESTAMP() WHERE user_id=?',[$delta,$uid]);
  if($backingNano>0){BudgetService::add('activity',-$backingNano);BudgetService::add('wheel',$backingNano);}
  return true;
 }
 /** Daily (+1) and weekly (+5) goal tickets, granted inside the goal claim's transaction. */
 public static function goalTickets(int $uid,string $kind,string $period): int {
  $c=self::config();$n=$kind==='weekly'?$c['weekly_goal_tickets']:$c['daily_goal_tickets'];
  if($n<1||!$c['enabled'])return 0;
  return self::addTickets($uid,$n,$kind,'wheel-ticket:'.$kind.':'.$uid.':'.$period,$n*$c['ticket_backing_nano'])?$n:0;
 }

 // ---------------------------------------------------------------- funds
 private static function bucket(string $name,bool $lock=false): int {
  if($lock)DB::run('INSERT INTO pe_budgets(bucket) VALUES(?) ON DUPLICATE KEY UPDATE bucket=bucket',[$name]);
  return (int)(DB::one('SELECT available FROM pe_budgets WHERE bucket=?'.($lock?' FOR UPDATE':''),[$name])['available']??0);
 }
 private static function move(string $from,string $to,int $nano): void {if($nano>0){BudgetService::add($from,-$nano);BudgetService::add($to,$nano);}}
 /** One wheel video's value into the wheel funds; $count = it completes an ad (a Monetag + AdsGram pair counts once).
  *  After prize_share_pct (wheel fund), a video in the round's first jackpot_ads ads builds the round's jackpot and a
  *  later one is the system's share. The jackpot goes live as soon as the round's 1,000th ad completes. */
 private static function allocate(array $a,bool $count=true): int {
  $c=self::config();$value=AdService::adValue($a);$r=self::openRound($c);
  // Past the player's first 50 ads of the day a video funds the wheel less (Watch Value curve); the difference is operating.
  $fund=(int)$a['recognized_nano']===0&&$value>0?BudgetService::fundingShare($a):1.0;
  $prize=(int)floor(intdiv($value*$c['prize_share_pct'],100)*$fund);$rest=$value-$prize;
  $jack=(int)$r['ads']<(int)$r['jackpot_ads']?(int)floor(($value-intdiv($value*$c['prize_share_pct'],100))*$fund):0;$new=(int)$a['recognized_nano']===0&&$value>0;
  if($new){
   BudgetService::add('wheel',$prize);BudgetService::add('wheel-jackpot-next',$jack);BudgetService::add('operating',$rest-$jack);BudgetService::add('receivable',$value);
   DB::run('UPDATE pe_ad_attempts_v2 SET recognized_nano=? WHERE id=?',[$value,$a['id']]);
  }else{$jack=0;$rest=0;}
  $ads=(int)$r['ads']+($count?1:0);$pot=(int)$r['jackpot_nano']+$jack;
  $release=$r['released_at']===null&&$ads>=(int)$r['jackpot_ads'];$filled=$ads>=(int)$r['target'];
  DB::run('UPDATE pe_wheel_rounds SET ads=?,jackpot_nano=?,system_nano=system_nano+?'.($release?',released_at=UTC_TIMESTAMP()':'').($filled?',filled_at=UTC_TIMESTAMP()':'').' WHERE id=?',[$ads,$pot,$rest-$jack,$r['id']]);
  // The round's jackpot (this video included) goes live, never more than the pending bucket holds.
  if($release)self::move('wheel-jackpot-next','wheel-jackpot',min($pot,max(0,self::bucket('wheel-jackpot-next',true))));
  if($filled)self::newRound($c);
  return (int)$r['id'];
 }
 /** The open jackpot round, locked. A round opened before 2026-10-30 (jackpot_ads 0) takes the 1,000 + 300 rule. */
 private static function openRound(array $c): array {
  $r=DB::one('SELECT * FROM pe_wheel_rounds WHERE filled_at IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE');
  if(!$r){self::newRound($c);$r=DB::one('SELECT * FROM pe_wheel_rounds WHERE id=? FOR UPDATE',[(int)DB::get()->lastInsertId()]);}
  if((int)$r['jackpot_ads']<1){
   $r['target']=$c['round_target'];$r['jackpot_ads']=$c['round_target']-$c['round_system_ads'];
   DB::run('UPDATE pe_wheel_rounds SET target=?,jackpot_ads=? WHERE id=?',[$r['target'],$r['jackpot_ads'],$r['id']]);
  }
  return $r;
 }
 private static function newRound(array $c): void {DB::run('INSERT INTO pe_wheel_rounds(target,jackpot_ads,opened_at) VALUES(?,?,UTC_TIMESTAMP())',[$c['round_target'],$c['round_target']-$c['round_system_ads']]);}
 /** The jackpot a full round builds: its jackpot ads × the ad value after the prize share (1,000 × $0.001 = 100 Blue). */
 public static function roundJackpotNano(?array $c=null): int {
  $c??=self::config();$value=(int)(ArcadeRunService::config()['ads']['value_per_ad_nano']??600000);
  $n=($c['round_target']-$c['round_system_ads'])*($value-intdiv($value*$c['prize_share_pct'],100));
  return $n-$n%LedgerService::VALUE['blue'];
 }
 /** Operator funding for the wheel prize fund: a cleared deposit recorded in Funding and placed in the wheel fund. */
 public static function fund(int $nano,string $actor,string $reason): array {
  if($nano<=0||$nano>100000000000000)throw new \DomainException('Enter a positive US$ amount.');
  if(mb_strlen(trim($reason))<5)throw new \DomainException('Enter an audit reason.');
  return DB::tx(function()use($nano,$actor,$reason){
   $ref='wheel-fund-'.substr(DB::id(),0,20);
   DB::run('INSERT INTO pe_deposits(reference,amount_nano,reason,actor,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$ref,$nano,$reason,$actor]);
   DB::run('INSERT INTO pe_funding_sources_v2(reference,source,created_at) VALUES(?,?,UTC_TIMESTAMP())',[$ref,'operator']);
   DB::run("UPDATE pe_budgets SET available=available+? WHERE bucket='cash'",[$nano]);
   BudgetService::add('wheel',$nano);
   ProductService::audit($actor,'wheel_fund',$reason,['reference'=>$ref,'nano'=>$nano]);
   return ['funded'=>true,'reference'=>$ref,'wheel_nano'=>self::bucket('wheel')];
  });
 }

 // ---------------------------------------------------------------- slices & odds
 public static function valueOf(array $s,int $jackpotNano=0): int {
  return match($s['kind']){'points'=>$s['amount']*LedgerService::VALUE['points'],'iron'=>$s['amount']*LedgerService::VALUE['iron'],'gold'=>$s['amount']*LedgerService::VALUE['gold'],
   'blue','item'=>$s['amount']*LedgerService::VALUE['blue'],'jackpot'=>$jackpotNano-$jackpotNano%LedgerService::VALUE['blue'],default=>0};
 }
 /** Slices with their live state and effective weight. A locked slice's weight moves to the floor prize(s). */
 public static function slices(bool $lock=false): array {
  $c=self::config();$wheel=self::bucket('wheel',$lock);$jack=self::bucket('wheel-jackpot',$lock);
  $minJack=$c['jackpot_min_blue_micro']*LedgerService::VALUE['blue'];$out=[];$moved=0;$floorWeight=0;
  foreach($c['slices'] as $i=>$s){
   $value=self::valueOf($s,$jack);$live=true;$why='';
   if($s['kind']==='jackpot'){$live=$jack>=$minJack;if(!$live)$why='round';}
   elseif(!$s['floor']&&$s['kind']!=='ticket'&&$wheel<$value){$live=false;$why='fund';}
   $eff=$live?$s['weight']:0;if(!$live)$moved+=$s['weight'];if($s['floor'])$floorWeight+=$s['weight'];
   $out[]=$s+['slot'=>$i,'value_nano'=>$value,'live'=>$live,'locked'=>$why,'effective'=>$eff];
  }
  if($moved>0){
   $floors=array_keys(array_filter($out,fn($s)=>$s['floor']));$left=$moved;
   foreach($floors as $n=>$i){$share=$n===count($floors)-1?$left:($floorWeight>0?intdiv($moved*$out[$i]['weight'],$floorWeight):intdiv($moved,count($floors)));$out[$i]['effective']+=$share;$left-=$share;}
  }
  $total=max(1,array_sum(array_column($out,'effective')));
  foreach($out as &$s)$s['odds_ppm']=(int)round($s['effective']*1000000/$total);unset($s);
  return $out;
 }
 private static function seedInt(string $seed): int {return (int)hexdec(substr(hash('sha256',$seed),0,12));}

 // ---------------------------------------------------------------- windows (3 days, Asia/Manila)
 public static function windowId(?\DateTimeImmutable $at=null): int {
  $tz=new \DateTimeZone('Asia/Manila');$at=($at??peNow())->setTimezone($tz);$anchor=new \DateTimeImmutable(self::ANCHOR.' 00:00:00',$tz);
  $days=intdiv((int)$anchor->diff($at->setTime(0,0))->format('%r%a'),1);return intdiv(max(0,$days),self::config()['window_days']);
 }
 public static function windowBounds(int $id): array {
  $tz=new \DateTimeZone('Asia/Manila');$d=self::config()['window_days'];$start=(new \DateTimeImmutable(self::ANCHOR.' 00:00:00',$tz))->modify('+'.($id*$d).' days');$end=$start->modify('+'.$d.' days');
  return [$start,$end];
 }
 private static function eligible(): string {return "NOT EXISTS(SELECT 1 FROM pe_competition_exclusions_v2 x WHERE x.user_id=s.user_id) AND COALESCE(u.is_dummy,0)=0";}
 public static function leaders(int $window,int $limit=10): array {
  return DB::all('SELECT s.user_id,u.username,COUNT(*) spins,MIN(s.id) first_id FROM pe_wheel_spins s JOIN pe_users u ON u.id=s.user_id WHERE s.window_id=? AND '.self::eligible().' GROUP BY s.user_id,u.username ORDER BY spins DESC,first_id ASC LIMIT '.max(1,min(50,$limit)),[$window]);
 }

 // ---------------------------------------------------------------- videos for tickets
 /** One tap = a Monetag + AdsGram pair = one wheel ad (2026-10-30); a ticket takes the cycle's number of ads. */
 public static function adAttempt(int $uid): array {
  return DB::tx(function()use($uid){
   $p=DB::profile($uid,true);$c=self::config();
   if($p['status']!=='active')throw new \DomainException('New ad rewards are paused for this account. Your balances stay available.');
   if(!$c['enabled'])throw new \DomainException('The wheel is resting. Please check back soon.');
   if(!AdService::ready()&&!IdentityService::demoContext())throw new \DomainException('Videos are not available right now. Goals still give tickets.');
   $out=AdService::pairAttempt($uid,'wheel','wheel',function()use($uid,$c){
    $w=self::row($uid,true);
    if($c['ad_tickets_per_day']<1||(int)$w['ad_tickets_today']>=$c['ad_tickets_per_day'])throw new \DomainException('Today’s '.$c['ad_tickets_per_day'].' video tickets are done. New ones at midnight — daily and weekly goals still give tickets.');
    // One wheel ad every ad_cooldown_seconds (operator 2026-10-29: 2 minutes), counted from the last completed ad.
    $wait=self::adWait($uid,$c);if($wait>0)throw new \DomainException('Your next wheel video is ready in '.$wait.' seconds.');
   },function(int $seq,string $pair)use($uid){
    $offer=LedgerService::reserve($uid,'wheel-ad',0);if(!$offer)throw new \DomainException('This video is unavailable. Please try again.');
    $id=DB::id();
    DB::run('INSERT INTO pe_ad_attempts_v2(id,user_id,placement,team_id,week,offer_id,created_at) VALUES(?,?,?,NULL,?,?,UTC_TIMESTAMP())',[$id,$uid,'wheel',peWeekMonday(),$offer]);
    DB::run('INSERT INTO pe_wheel_ads(attempt_id,user_id,created_at) VALUES(?,?,UTC_TIMESTAMP())',[$id,$uid]);
    return $id;});
   return $out+['placement'=>'wheel','demo'=>IdentityService::demoContext()];
  });
 }
 /** Seconds until this player's next wheel ad (0 = ready), from the last completed ad. */
 public static function adWait(int $uid,?array $c=null): int {
  $c??=self::config();$cool=(int)($c['ad_cooldown_seconds']??0);if($cool<1)return 0;
  $last=DB::one("SELECT MAX(valued_at) t FROM pe_ad_attempts_v2 WHERE user_id=? AND placement='wheel' AND status='credited' AND ad_unit=1",[$uid])['t']??null;
  return $last?max(0,$cool-(time()-(int)strtotime($last.' UTC'))):0;
 }
 /** Called by AdService::credit (inside its transaction, profile locked) for a confirmed wheel video. $unit = it
  *  completes an ad (the second confirmed video of its pair): only then does the ticket progress move. */
 public static function grantAd(array $a,int $estimate,bool $unit=true): array {
  $uid=(int)$a['user_id'];
  if(DB::one('SELECT credited_at FROM pe_wheel_ads WHERE attempt_id=? AND credited_at IS NOT NULL',[$a['id']]))return ['credited'=>true,'duplicate'=>true];
  LedgerService::release($a['offer_id']);
  DB::run("UPDATE pe_ad_attempts_v2 SET status='credited',estimate_nano=?,valued_at=UTC_TIMESTAMP() WHERE id=?",[$estimate,$a['id']]);
  $round=self::allocate($a,$unit);
  DB::run('UPDATE pe_wheel_ads SET credited_at=UTC_TIMESTAMP(),provider=?,round_id=? WHERE attempt_id=?',[$a['provider'],$round,$a['id']]);
  if(!$unit)return ['credited'=>true,'pair'=>'half'];
  $w=self::row($uid,true);$costs=self::cycleCosts($uid,(int)$w['cycle_no']);$need=$costs[min(9,(int)$w['cycle_pos'])];$progress=(int)$w['ad_progress']+1;$ticket=false;
  if($progress>=$need){
   $ticket=true;$pos=(int)$w['cycle_pos']+1;$cycle=(int)$w['cycle_no'];if($pos>=count($costs)){$pos=0;$cycle++;}
   self::addTickets($uid,1,'ads','wheel-ticket:ads:'.$a['id']);
   DB::run('UPDATE pe_wheel_users SET ad_progress=0,cycle_pos=?,cycle_no=?,ad_tickets_today=ad_tickets_today+1,updated_at=UTC_TIMESTAMP() WHERE user_id=?',[$pos,$cycle,$uid]);
  }else DB::run('UPDATE pe_wheel_users SET ad_progress=?,updated_at=UTC_TIMESTAMP() WHERE user_id=?',[$progress,$uid]);
  DB::run('INSERT INTO pe_daily_v2(user_id,day,ads) VALUES(?,?,1) ON DUPLICATE KEY UPDATE ads=ads+1',[$uid,peToday()]);
  ProgressionService::autoDaily($uid);
  return ['credited'=>true,'wheel_ticket'=>$ticket];
 }

 // ---------------------------------------------------------------- spin
 public static function spin(int $uid,string $requestId): array {
  if(!preg_match('/^[a-f0-9]{32}$/D',$requestId))throw new \DomainException('Refresh the wheel and try again.');
  return DB::tx(function()use($uid,$requestId){
   $p=DB::profile($uid,true);
   $old=DB::one('SELECT * FROM pe_wheel_spins WHERE public_id=?',[$requestId]);
   if($old){if((int)$old['user_id']!==$uid)throw new \DomainException('Refresh the wheel and try again.');return self::result($old,$uid,true);}
   $c=self::config();
   if($p['status']!=='active')throw new \DomainException('Spins are paused for this account.');
   if(!$c['enabled'])throw new \DomainException('The wheel is resting. Please check back soon.');
   $w=self::row($uid,true);
   if((int)$w['tickets']<1)throw new \DomainException('You need a ticket to spin. Watch videos or finish goals to get one.');
   $slices=self::slices(true);$seed=bin2hex(random_bytes(32));
   $forced=(int)$w['pity']+1>=$c['guarantee']['every'];$slot=null;$outcome='drawn';
   if($forced){foreach($slices as $i=>$s)if($s['key']===$c['guarantee']['slice']){$slot=$i;$outcome='guarantee';break;}}
   if($slot===null){$total=array_sum(array_column($slices,'effective'));$r=self::seedInt($seed)%max(1,$total);$acc=0;foreach($slices as $i=>$s){$acc+=$s['effective'];if($s['effective']>0&&$r<$acc){$slot=$i;break;}}}
   if($slot===null)$slot=(int)array_key_first(array_filter($slices,fn($s)=>$s['floor']));
   self::addTickets($uid,-1,'spin','wheel-spin:'.$requestId);
   [$slot,$kind,$asset,$amount,$value]=self::pay($uid,$slices,$slot,$requestId,$outcome);
   $big=$value>=self::BIG_NANO?1:0;
   DB::run('UPDATE pe_wheel_users SET spins=spins+1,pity=?,updated_at=UTC_TIMESTAMP() WHERE user_id=?',[$big?0:(int)$w['pity']+1,$uid]);
   DB::run('INSERT INTO pe_wheel_spins(public_id,user_id,slot,slice_key,prize_kind,asset,amount,value_nano,outcome,big,window_id,seed,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',
    [$requestId,$uid,$slot,$slices[$slot]['key'],$kind,$asset,$amount,$value,$kind==='jackpot'?'jackpot':$outcome,$big,self::windowId(),$seed]);
   if($big)ProductService::notify($uid,'Wheel win','You won '.self::prizeText($kind,$asset,$amount,$slices[$slot]).' on the Spin Wheel.');
   ProgressionService::syncWeeklyRaffle($uid);
   return self::result(DB::one('SELECT * FROM pe_wheel_spins WHERE public_id=?',[$requestId]),$uid,false);
  });
 }
 /** Pays one slice; a slice that can no longer be funded falls back to the floor prize. Returns [slot, kind, asset, amount, value]. */
 private static function pay(int $uid,array $slices,int $slot,string $id,string $outcome): array {
  $s=$slices[$slot];$key='wheel:'.$id;
  if($s['kind']==='jackpot'){
   $pool=self::bucket('wheel-jackpot',true);$micro=intdiv($pool,LedgerService::VALUE['blue']);
   if($micro>=self::config()['jackpot_min_blue_micro']){
    $nano=$micro*LedgerService::VALUE['blue'];$offer=LedgerService::reserve($uid,'wheel-jackpot',$nano,'wheel-jackpot',3600);
    if($offer){LedgerService::grant($offer,$uid,$key,'wheel_jackpot',['blue'=>$micro],['slice'=>$s['key']]);return [$slot,'jackpot','blue',$micro,$nano];}
   }
   return self::pay($uid,$slices,self::floorSlot($slices),$id,'fallback');
  }
  if($s['kind']==='ticket'){self::addTickets($uid,$s['amount'],'wheel','wheel-ticket:spin:'.$id);return [$slot,'ticket','ticket',$s['amount'],0];}
  $asset=$s['kind']==='item'?'blue':$s['kind'];$value=self::valueOf($s);
  $deficit=$s['floor']||$outcome==='guarantee';
  $offer=LedgerService::reserve($uid,'wheel-prize',$value,'wheel',3600,$deficit);
  if(!$offer)return self::pay($uid,$slices,self::floorSlot($slices),$id,'fallback');
  LedgerService::grant($offer,$uid,$key,'wheel_prize',[$asset=>$s['amount']],['slice'=>$s['key'],'item'=>$s['item']??'']);
  return [$slot,$s['kind'],$asset,$s['amount'],$value];
 }
 private static function floorSlot(array $slices): int {foreach($slices as $i=>$s)if($s['floor'])return $i;return 0;}
 public static function prizeText(string $kind,?string $asset,int $amount,array $s=[]): string {
  if($kind==='item')return ($s['label']??'an item').' ('.number_format($amount/1000000).' Blue)';
  return match($kind){'points'=>number_format($amount).' Points','iron'=>number_format($amount).' Iron','gold'=>rtrim(rtrim(number_format($amount/1000,3),'0'),'.').' Gold','blue','jackpot'=>rtrim(rtrim(number_format($amount/1000000,2),'0'),'.').' Blue','ticket'=>$amount.' ticket'.($amount===1?'':'s'),default=>'a prize'};
 }
 private static function result(array $spin,int $uid,bool $replay): array {
  $w=self::row($uid);$c=self::config();
  return ['spin'=>['id'=>$spin['public_id'],'slot'=>(int)$spin['slot'],'key'=>$spin['slice_key'],'kind'=>$spin['prize_kind'],'asset'=>$spin['asset'],'amount'=>(string)$spin['amount'],
    'value_nano'=>(int)$spin['value_nano'],'outcome'=>$spin['outcome'],'big'=>(bool)$spin['big'],'seed_hash'=>hash('sha256',(string)$spin['seed'])],
   'replay'=>$replay,'tickets'=>(int)$w['tickets'],'spins'=>(int)$w['spins'],'pity'=>(int)$w['pity'],'pity_target'=>$c['guarantee']['every'],'balances'=>LedgerService::balances($uid)];
 }

 // ---------------------------------------------------------------- what the page shows
 public static function summary(int $uid): array {
  $w=self::row($uid);$c=self::config();$jack=self::bucket('wheel-jackpot');
  $live=$jack>=$c['jackpot_min_blue_micro']*LedgerService::VALUE['blue'];
  return ['enabled'=>$c['enabled'],'tickets'=>(int)$w['tickets'],'jackpot_live'=>$live,'jackpot_blue_micro'=>intdiv($live?$jack:self::roundJackpotNano($c),LedgerService::VALUE['blue'])];
 }
 public static function state(int $uid): array {
  $c=self::config();$w=self::row($uid);$slices=self::slices();
  $costs=self::cycleCosts($uid,(int)$w['cycle_no']);$pos=min(9,(int)$w['cycle_pos']);
  $round=DB::one('SELECT id,ads,target,jackpot_ads,jackpot_nano FROM pe_wheel_rounds WHERE filled_at IS NULL ORDER BY id DESC LIMIT 1')?:['id'=>0,'ads'=>0,'target'=>$c['round_target'],'jackpot_ads'=>0,'jackpot_nano'=>0];
  if((int)$round['jackpot_ads']<1){$round['target']=$c['round_target'];$round['jackpot_ads']=$c['round_target']-$c['round_system_ads'];}
  $livePool=self::bucket('wheel-jackpot');$roundJack=self::roundJackpotNano($c);
  $rounds=(int)(DB::one('SELECT COUNT(*) n FROM pe_wheel_rounds')['n']??0);
  $window=self::windowId();[$ws,$we]=self::windowBounds($window);
  $top=self::leaders($window,10);$tot=DB::one('SELECT COUNT(*) spins,COUNT(DISTINCT s.user_id) players FROM pe_wheel_spins s JOIN pe_users u ON u.id=s.user_id WHERE s.window_id=? AND '.self::eligible(),[$window]);
  $totalSpins=max(0,(int)($tot['spins']??0));
  $mine=(int)(DB::one('SELECT COUNT(*) n FROM pe_wheel_spins WHERE window_id=? AND user_id=?',[$window,$uid])['n']??0);
  $myRank=null;foreach($top as $i=>$r)if((int)$r['user_id']===$uid)$myRank=$i+1;
  $last=DB::one('SELECT d.*,u.username FROM pe_wheel_draws d LEFT JOIN pe_users u ON u.id=d.winner_id WHERE d.winner_id IS NOT NULL ORDER BY d.window_id DESC LIMIT 1');
  $recent=DB::all("SELECT s.public_id,s.user_id,s.slice_key,s.prize_kind,s.asset,s.amount,s.big,s.outcome,s.created_at,u.username FROM pe_wheel_spins s JOIN pe_users u ON u.id=s.user_id WHERE s.prize_kind<>'points' AND COALESCE(u.is_dummy,0)=0 ORDER BY s.id DESC LIMIT 14");
  $history=DB::all('SELECT public_id,slice_key,prize_kind,asset,amount,big,outcome,created_at FROM pe_wheel_spins WHERE user_id=? ORDER BY id DESC LIMIT 12',[$uid]);
  $by=[];foreach($c['slices'] as $s)$by[$s['key']]=$s;
  $feed=array_map(fn($r)=>['id'=>$r['public_id'],'name'=>BotService::mask((string)$r['username']),'self'=>(int)$r['user_id']===$uid,'key'=>$r['slice_key'],'kind'=>$r['prize_kind'],'asset'=>$r['asset'],'amount'=>(string)$r['amount'],'big'=>(bool)$r['big'],'outcome'=>$r['outcome'],'icon'=>$by[$r['slice_key']]['icon']??'','label'=>$by[$r['slice_key']]['label']??'','at'=>$r['created_at']],$recent);
  $today=DB::one("SELECT COALESCE(SUM(CASE WHEN delta>0 AND source='ads' THEN delta ELSE 0 END),0) ads,COALESCE(SUM(CASE WHEN delta<0 THEN -delta ELSE 0 END),0) spent FROM pe_wheel_tickets WHERE user_id=? AND created_at>=?",[$uid,ProductService::dayStart()]);
  $m=ProgressionService::missions($uid);$pair=AdService::pairState($uid,'wheel','wheel');
  return [
   'enabled'=>$c['enabled'],'tickets'=>(int)$w['tickets'],'spins'=>(int)$w['spins'],'pity'=>(int)$w['pity'],'pity_target'=>$c['guarantee']['every'],'guarantee_slice'=>$c['guarantee']['slice'],
   // watched counts videos for the pair dots: every finished ad is 2, a pair that stopped halfway is 1 more.
   'next_ticket'=>['ads'=>$costs[$pos],'videos'=>$costs[$pos]*2,'watched'=>(int)$w['ad_progress']*2+($pair&&$pair['first_done']?1:0),'ads_done'=>(int)$w['ad_progress'],'cycle_pos'=>$pos,'cycle'=>$costs,'tickets_today'=>(int)$w['ad_tickets_today'],'cap'=>$c['ad_tickets_per_day'],'spent_today'=>(int)($today['spent']??0)],
   'ads_ready'=>(bool)AdService::ready()||IdentityService::demoContext(),'ad_wait'=>$pair?0:self::adWait($uid,$c),'ad_cooldown'=>$c['ad_cooldown_seconds'],'pair'=>$pair,
   'goal_tickets'=>['daily'=>$c['daily_goal_tickets'],'weekly'=>$c['weekly_goal_tickets'],'daily_claimed'=>!empty($m['daily']['mission_claimed']),'daily_ready'=>!empty($m['daily_tasks']['done']),'weekly_claimed'=>!empty($m['weekly_claimed']),'weekly_ready'=>ProgressionService::weeklyDone($m)],
   'slices'=>array_map(fn($s)=>['slot'=>$s['slot'],'key'=>$s['key'],'kind'=>$s['kind'],'amount'=>(string)$s['amount'],'label'=>$s['label'],'icon'=>$s['icon'],'item'=>$s['item'],'floor'=>$s['floor'],'live'=>$s['live'],'locked'=>$s['locked'],'odds_ppm'=>$s['odds_ppm'],'value_nano'=>$s['value_nano']],$slices),
   // show_blue_micro is what the jackpot slice shows: the live pool, or the 100 Blue the current round builds.
   'jackpot'=>(function()use($slices,$livePool,$roundJack,$c,$rounds,$round){$live=(bool)array_filter($slices,fn($s)=>$s['kind']==='jackpot'&&$s['live']);
    return ['blue_micro'=>intdiv($livePool,LedgerService::VALUE['blue']),'live'=>$live,'show_blue_micro'=>intdiv($live?$livePool:$roundJack,LedgerService::VALUE['blue']),'round_blue_micro'=>intdiv($roundJack,LedgerService::VALUE['blue']),
     'has_slice'=>(bool)array_filter($slices,fn($s)=>$s['kind']==='jackpot'),'min_blue_micro'=>$c['jackpot_min_blue_micro'],
     'round'=>['no'=>max(1,$rounds),'ads'=>(int)$round['ads'],'target'=>(int)$round['target'],'jackpot_ads'=>(int)$round['jackpot_ads'],'system_ads'=>(int)$round['target']-(int)$round['jackpot_ads'],'next_blue_micro'=>intdiv((int)$round['jackpot_nano'],LedgerService::VALUE['blue'])]];})(),
   'window'=>['id'=>$window,'starts_at'=>$ws->format(DATE_ATOM),'ends_at'=>$we->format(DATE_ATOM),'spins'=>$totalSpins,'players'=>(int)($tot['players']??0),'my_spins'=>$mine,'my_rank'=>$myRank,
    'excluded'=>(bool)DB::one('SELECT user_id FROM pe_competition_exclusions_v2 WHERE user_id=?',[$uid])||(bool)(DB::one('SELECT is_dummy FROM pe_users WHERE id=?',[$uid])['is_dummy']??0),
    'top'=>array_map(fn($r,$i)=>['rank'=>$i+1,'name'=>BotService::mask((string)$r['username']),'spins'=>(int)$r['spins'],'chance_ppm'=>$totalSpins?(int)round((int)$r['spins']*1000000/$totalSpins):0,'self'=>(int)$r['user_id']===$uid],$top,array_keys($top))],
   'last_draw'=>$last?['window'=>(int)$last['window_id'],'name'=>BotService::mask((string)$last['username']),'self'=>(int)$last['winner_id']===$uid,'blue_micro'=>(int)$last['pool_blue_micro'],'spins'=>(int)$last['spins_total'],'players'=>(int)$last['entrants'],'winner_spins'=>(int)$last['winner_spins'],'at'=>$last['settled_at']]:null,
   'recent'=>$feed,
   'history'=>array_map(fn($r)=>['id'=>$r['public_id'],'key'=>$r['slice_key'],'kind'=>$r['prize_kind'],'asset'=>$r['asset'],'amount'=>(string)$r['amount'],'big'=>(bool)$r['big'],'outcome'=>$r['outcome'],'icon'=>$by[$r['slice_key']]['icon']??'','label'=>$by[$r['slice_key']]['label']??'','at'=>$r['created_at']],$history),
   'server_time'=>gmdate('c'),
  ];
 }

 // ---------------------------------------------------------------- 3-day draws (maintenance)
 public static function settle(int $limit=3): array {
  $done=[];$current=self::windowId();
  $due=DB::all('SELECT DISTINCT s.window_id FROM pe_wheel_spins s LEFT JOIN pe_wheel_draws d ON d.window_id=s.window_id WHERE s.window_id<? AND d.window_id IS NULL ORDER BY s.window_id LIMIT '.max(1,min(10,$limit)),[$current]);
  foreach($due as $row){
   $window=(int)$row['window_id'];[$ws,$we]=self::windowBounds($window);
   if($we->getTimestamp()>time()-300)continue;
   $done[]=DB::tx(function()use($window,$ws,$we){
    if(DB::one('SELECT window_id FROM pe_wheel_draws WHERE window_id=? FOR UPDATE',[$window]))return ['window'=>$window,'already'=>true];
    $c=self::config();$pool=self::bucket('wheel-jackpot',true);$micro=intdiv($pool,LedgerService::VALUE['blue']);
    $entries=DB::all('SELECT s.user_id,COUNT(*) spins FROM pe_wheel_spins s JOIN pe_users u ON u.id=s.user_id WHERE s.window_id=? AND '.self::eligible().' GROUP BY s.user_id ORDER BY s.user_id',[$window]);
    $total=array_sum(array_map(fn($e)=>(int)$e['spins'],$entries));$winner=null;$winnerSpins=0;$seed=null;$paid=0;
    $utc=new \DateTimeZone('UTC');
    if($entries&&$micro>=$c['jackpot_min_blue_micro']){
     $seed=bin2hex(random_bytes(32));$r=self::seedInt($seed)%$total;$acc=0;
     foreach($entries as $e){$acc+=(int)$e['spins'];if($r<$acc){$winner=(int)$e['user_id'];$winnerSpins=(int)$e['spins'];break;}}
     $nano=$micro*LedgerService::VALUE['blue'];$offer=LedgerService::reserve($winner,'wheel-draw',$nano,'wheel-jackpot',3600);
     if($offer){LedgerService::grant($offer,$winner,'wheel-draw:'.$window,'wheel_jackpot',['blue'=>$micro],['window'=>$window,'spins'=>$winnerSpins,'entries'=>$total]);$paid=$micro;
      ProductService::notify($winner,'You won the wheel draw','Your '.$winnerSpins.' spins won the 3-day Blue Jackpot: '.rtrim(rtrim(number_format($micro/1000000,2),'0'),'.').' Blue.');}
     else{$winner=null;$seed=null;}
    }
    DB::run('INSERT INTO pe_wheel_draws(window_id,starts_at,ends_at,pool_blue_micro,winner_id,winner_spins,spins_total,entrants,seed,status,settled_at) VALUES(?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',
     [$window,$ws->setTimezone($utc)->format('Y-m-d H:i:s'),$we->setTimezone($utc)->format('Y-m-d H:i:s'),$paid,$winner,$winnerSpins,$total,count($entries),$seed,$winner?'paid':'carried']);
    return ['window'=>$window,'winner'=>$winner,'blue_micro'=>$paid,'entries'=>$total];
   });
  }
  return $done;
 }

 // ---------------------------------------------------------------- operator dashboard
 public static function admin(): array {
  $c=self::config();$slices=self::slices();$value=(int)(ArcadeRunService::config()['ads']['value_per_ad_nano']??600000);
  $since=gmdate('Y-m-d H:i:s',time()-7*86400);
  $count=DB::all('SELECT slice_key,COUNT(*) n,COALESCE(SUM(value_nano),0) v FROM pe_wheel_spins WHERE created_at>=? GROUP BY slice_key',[$since]);$byKey=[];foreach($count as $r)$byKey[$r['slice_key']]=$r;
  $spins7=array_sum(array_map(fn($r)=>(int)$r['n'],$count));$paid7=array_sum(array_map(fn($r)=>(int)$r['v'],$count));
  $ads7=(int)(DB::one('SELECT COUNT(*) n FROM pe_wheel_ads WHERE credited_at>=?',[$since])['n']??0);
  $tickets=DB::all('SELECT source,COALESCE(SUM(delta),0) n,COUNT(*) rows_n FROM pe_wheel_tickets WHERE created_at>=? GROUP BY source',[$since]);
  $today=DB::one('SELECT COUNT(*) spins,COUNT(DISTINCT user_id) players FROM pe_wheel_spins WHERE created_at>=?',[ProductService::dayStart()]);
  $window=self::windowId();[$ws,$we]=self::windowBounds($window);
  return ['config'=>$c,'defaults'=>self::defaults(),
   'funds'=>['wheel_nano'=>self::bucket('wheel'),'jackpot_nano'=>self::bucket('wheel-jackpot'),'jackpot_next_nano'=>self::bucket('wheel-jackpot-next'),'round_jackpot_nano'=>self::roundJackpotNano($c)],
   'slices'=>array_map(fn($s)=>$s+['spins_7d'=>(int)($byKey[$s['key']]['n']??0),'paid_7d_nano'=>(int)($byKey[$s['key']]['v']??0)],$slices),
   'stats'=>['spins_today'=>(int)($today['spins']??0),'players_today'=>(int)($today['players']??0),'spins_7d'=>$spins7,'paid_7d_nano'=>$paid7,'ads_7d'=>$ads7,'income_7d_nano'=>intdiv($ads7*$value*$c['prize_share_pct'],100),
    'tickets_7d'=>$tickets,'outstanding_tickets'=>(int)(DB::one('SELECT COALESCE(SUM(tickets),0) n FROM pe_wheel_users')['n']??0),'value_per_ad_nano'=>$value],
   'rounds'=>DB::all('SELECT id,target,jackpot_ads,ads,jackpot_nano,system_nano,opened_at,released_at,filled_at FROM pe_wheel_rounds ORDER BY id DESC LIMIT 8'),
   'draws'=>DB::all('SELECT d.window_id,d.starts_at,d.ends_at,d.pool_blue_micro,d.winner_spins,d.spins_total,d.entrants,d.status,d.settled_at,u.username winner FROM pe_wheel_draws d LEFT JOIN pe_users u ON u.id=d.winner_id ORDER BY d.window_id DESC LIMIT 10'),
   'window'=>['id'=>$window,'starts_at'=>$ws->format(DATE_ATOM),'ends_at'=>$we->format(DATE_ATOM),'top'=>array_map(fn($r)=>['user_id'=>(int)$r['user_id'],'name'=>(string)$r['username'],'spins'=>(int)$r['spins']],self::leaders($window,10))],
   'recent'=>DB::all('SELECT s.id,s.user_id,u.username,s.slice_key,s.prize_kind,s.asset,s.amount,s.value_nano,s.outcome,s.created_at FROM pe_wheel_spins s JOIN pe_users u ON u.id=s.user_id ORDER BY s.id DESC LIMIT 30')];
 }
 public static function saveConfig(array $in,string $actor,string $reason): array {
  $next=self::normalize(array_replace(self::config(),array_intersect_key($in,self::defaults())));
  ProductService::set('wheel',$next,$actor,$reason);self::reload();
  return ['saved'=>true,'config'=>self::config()];
 }
 public static function adminTickets(int $uid,int $n,string $actor,string $reason): array {
  if($n===0||abs($n)>1000)throw new \DomainException('Enter a ticket change from −1,000 to 1,000.');
  return DB::tx(function()use($uid,$n,$actor,$reason){
   // Operator gifts carry the same backing as goal tickets, from operating funds, so the wheel fund stays whole.
   DB::profile($uid,true);$backing=$n>0?$n*self::config()['ticket_backing_nano']:0;self::addTickets($uid,$n,'admin','wheel-ticket:admin:'.DB::id());
   if($backing>0){BudgetService::add('operating',-$backing);BudgetService::add('wheel',$backing);}
   ProductService::audit($actor,'wheel_tickets',$reason,['user_id'=>$uid,'tickets'=>$n]);
   return ['tickets'=>(int)self::row($uid)['tickets']];
  });
 }
}

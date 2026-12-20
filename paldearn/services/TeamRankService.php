<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Piggy Boink team ranking (2026-10-29) — weekly, Monday 00:00 Asia/Manila.
 * Points:  every member's week across the whole app: points_round per valid ranked round + points_video per confirmed
 *          video (any button), counted up to cap_rounds / cap_videos per member per day so one grinder cannot carry a
 *          team. Excluded and test accounts never count.
 * Pool:    the 'piggy' bucket — 5% of every video watched outside a team and 5% of every cleared operator deposit
 *          already flow into it, and the operator can top it up ("Fund team prizes"). Its whole balance is the week's
 *          pool; places that stay empty keep their share in the pool for next week.
 * Prizes:  the configured Top N (maximum 30) by tiers (#1, #2, #3, #4–10, #11–20, #21–30), each a % of the pool in Blue. Iron rewards the
 *          activity itself: iron_per_200 Iron for every 200 team points (capped per team). Iron is paid first, from at
 *          most iron_max_pct of the pool, so the Blue split never runs short. A team's prize is shared equally by all
 *          its members (operator 2026-10-30: a 5-player team shows and is paid × 5, e.g. 100 Blue = 20 × 5).
 * Nothing is ever paid beyond the pool, so the ranking cannot overdraw Pald Earn.
 */
final class TeamRankService {
 public const DEFAULTS=['enabled'=>true,'top_n'=>30,'tiers'=>[[1,1,20],[2,2,14],[3,3,10],[4,10,4],[11,20,1.6],[21,30,1.2]],
  'points_round'=>10,'points_video'=>15,'cap_rounds'=>40,'cap_videos'=>40,'iron_per_200'=>4,'iron_cap'=>2000,'iron_max_pct'=>25];
 public const BUCKET='piggy';
 private static ?array $cfg=null;

 public static function config(): array {
  if(self::$cfg!==null)return self::$cfg;
  try{return self::$cfg=self::normalize(array_replace(self::DEFAULTS,(array)ProductService::setting('team_rank',[])));}
  catch(\DomainException){return self::$cfg=self::normalize(self::DEFAULTS);}
 }
 public static function reload(): void {self::$cfg=null;}
 public static function normalize(array $c): array {
  $tiers=[];$next=1;$sum=0.0;$raw=$c['tiers'];
  // The dashboard writes tiers as text: "1:20, 2:14, 3:10, 4-10:4, 11-20:1.6, 21-30:1.2" (place or range : % per place).
  if(is_string($raw))$raw=array_map(static function(string $p){if(!preg_match('/^(\d+)\s*(?:-\s*(\d+))?\s*:\s*(\d+(?:\.\d+)?)\s*%?$/D',$p,$m))throw new \DomainException('Write places like 1:20, 4-10:4, 11-20:1.6 (place or range : % of the pool each).');return [(int)$m[1],(int)($m[2]!==''?$m[2]:$m[1]),(float)$m[3]];},array_values(array_filter(array_map('trim',explode(',',$raw)),'strlen')));
  foreach(array_values((array)$raw) as $t){$t=array_values((array)$t);$from=(int)($t[0]??0);$to=(int)($t[1]??0);$pct=round((float)($t[2]??0),3);
   if($from!==$next||$to<$from||$to>50)throw new \DomainException('Tiers must run in order from place 1 with no gaps (up to place 50).');
   if($pct<0||$pct>100)throw new \DomainException('Each place takes 0–100% of the pool.');$tiers[]=[$from,$to,$pct];$sum+=($to-$from+1)*$pct;$next=$to+1;}
  if(!$tiers)throw new \DomainException('Add at least one tier.');if($sum>100.0001)throw new \DomainException('The places add up to '.round($sum,2).'% — keep it at 100% or less.');
  $int=static fn(string $k,int $min,int $max):int=>max($min,min($max,(int)($c[$k]??self::DEFAULTS[$k])));
  return ['enabled'=>!empty($c['enabled']),'top_n'=>$int('top_n',1,30),'tiers'=>$tiers,'points_round'=>$int('points_round',0,1000),'points_video'=>$int('points_video',0,1000),'cap_rounds'=>$int('cap_rounds',1,500),'cap_videos'=>$int('cap_videos',1,500),
   'iron_per_200'=>$int('iron_per_200',0,1000),'iron_cap'=>$int('iron_cap',0,1000000),'iron_max_pct'=>$int('iron_max_pct',0,100)];
 }
 public static function places(array $c): int {return min((int)($c['top_n']??30),(int)end($c['tiers'])[1]);}
 public static function activeTiers(array $c): array {$places=self::places($c);$out=[];foreach($c['tiers'] as [$from,$to,$pct]){if($from>$places)break;$out[]=[$from,min($to,$places),(float)$pct];}return $out;}
 public static function pctAt(int $rank,array $c): float {foreach($c['tiers'] as [$f,$t,$p])if($rank>=$f&&$rank<=$t)return (float)$p;return 0.0;}
 private static function iso(int $t): string {return gmdate('Y-m-d\TH:i:s\Z',$t);}

 /** Members on each team for a week (the week's roster), team names. */
 private static function rosters(string $week): array {
  $teams=[];foreach(DB::all('SELECT m.team_id,m.user_id,t.name FROM pe_team_members_v2 m JOIN pe_teams_v2 t ON t.id=m.team_id WHERE m.start_week<=? AND (m.end_week IS NULL OR m.end_week>?) ORDER BY m.joined_at,m.user_id',[$week,$week]) as $r){
   $id=(int)$r['team_id'];$teams[$id]['name']=(string)$r['name'];$uid=(int)$r['user_id'];if(!in_array($uid,$teams[$id]['members']??[],true))$teams[$id]['members'][]=$uid;}
  return $teams;
 }
 /** Week standings: points per team (member days capped), qualified members, ranked. */
 public static function standings(string $week,?array $c=null): array {
  $c??=self::config();$teams=self::rosters($week);if(!$teams)return [];
  $out=array_fill_keys(['rounds','videos'],[]);
  foreach(DB::all('SELECT user_id,SUM(LEAST(n,?)) n,SUM(n) raw FROM (SELECT user_id,day,COUNT(*) n FROM pe_game_runs WHERE week=? AND valid=1 GROUP BY user_id,day) x GROUP BY user_id',[$c['cap_rounds'],$week]) as $r)$out['rounds'][(int)$r['user_id']]=[(int)$r['n'],(int)$r['raw']];
  foreach(DB::all("SELECT user_id,SUM(LEAST(n,?)) n FROM (SELECT user_id,DATE(DATE_ADD(created_at,INTERVAL 8 HOUR)) d,COUNT(*) n FROM pe_ad_attempts_v2 WHERE week=? AND status='credited' GROUP BY user_id,d) x GROUP BY user_id",[$c['cap_videos'],$week]) as $r)$out['videos'][(int)$r['user_id']]=(int)$r['n'];
  $teamAds=[];foreach(DB::all("SELECT team_id,user_id,COUNT(*) n FROM pe_ad_attempts_v2 WHERE week=? AND status='credited' AND team_id IS NOT NULL GROUP BY team_id,user_id",[$week]) as $r)$teamAds[(int)$r['team_id']][(int)$r['user_id']]=(int)$r['n'];
  $skip=[];foreach(DB::all('SELECT x.user_id FROM pe_competition_exclusions_v2 x UNION SELECT u.id FROM pe_users u WHERE COALESCE(u.is_dummy,0)=1') as $r)$skip[(int)$r['user_id']]=true;
  $rows=[];
  foreach($teams as $id=>$t){$pts=0;$q=[];$rounds=0;$videos=0;
   foreach($t['members'] as $uid){if(isset($skip[$uid]))continue;[$rc,$raw]=$out['rounds'][$uid]??[0,0];$vc=$out['videos'][$uid]??0;
    // Every member shares the prize (2026-10-30); before, only members with 10 rounds or a team video did.
    $rounds+=$rc;$videos+=$vc;$pts+=$rc*$c['points_round']+$vc*$c['points_video'];$q[]=$uid;}
   if($pts>0)$rows[]=['team_id'=>$id,'name'=>$t['name'],'points'=>$pts,'rounds'=>$rounds,'videos'=>$videos,'members'=>$t['members'],'qualified'=>$q];}
  usort($rows,fn($a,$b)=>[$b['points'],$a['team_id']]<=>[$a['points'],$b['team_id']]);
  foreach($rows as $i=>&$r)$r['rank']=$i+1;unset($r);
  return $rows;
 }
 /** Prizes for standings from a pool (nano): Iron by activity first (≤ iron_max_pct of the pool), then Blue by tier %. */
 public static function prizes(int $pool,array $rows,array $c): array {
  $places=self::places($c);$pool=max(0,$pool);$iron=[];$ironNano=0;
  foreach($rows as $r){if($r['rank']>$places)break;$n=min($c['iron_cap'],intdiv($r['points']*$c['iron_per_200'],200));$iron[$r['team_id']]=$n;$ironNano+=$n*LedgerService::VALUE['iron'];}
  $cap=intdiv($pool*$c['iron_max_pct'],100);
  if($ironNano>$cap&&$ironNano>0){$ratio=$cap/$ironNano;$ironNano=0;foreach($iron as $k=>$n){$iron[$k]=(int)floor($n*$ratio);$ironNano+=$iron[$k]*LedgerService::VALUE['iron'];}}
  $bluePool=$pool-$ironNano;$out=[];
  foreach($rows as $r){if($r['rank']>$places)break;$blue=intdiv((int)floor($bluePool*self::pctAt($r['rank'],$c)/100),LedgerService::VALUE['blue']);$out[$r['team_id']]=['blue_micro'=>$blue,'iron'=>$iron[$r['team_id']]??0];}
  return $out;
 }
 /** Split an amount equally (the remainder to the first shares) — what each member receives. */
 public static function split(int $amount,int $n): array {if($n<1)return [];$base=intdiv($amount,$n);$out=array_fill(0,$n,$base);for($i=0;$i<$amount-$base*$n;$i++)$out[$i]++;return $out;}

 /** Settle every finished week since the ranking started (once each). The worker and requests call it. */
 public static function settle(): array {
  $c=self::config();if(!$c['enabled'])return ['enabled'=>false];
  $start=(string)(ProductService::setting('team_rank_started',null)??'');$cur=peWeekMonday();
  if($start===''){ProductService::set('team_rank_started',$cur,'system:team-rank','The team ranking started this week');return ['started'=>$cur];}
  // Oldest first: each week takes the pool as it stands, so an older week never loses its prizes to a newer one.
  $due=[];$w=(new \DateTimeImmutable($cur))->modify('-7 days')->format('Y-m-d');
  for($i=0;$i<8&&$w>=$start;$i++){if(!DB::one('SELECT week FROM pe_team_rank_weeks WHERE week=?',[$w]))$due[]=$w;$w=(new \DateTimeImmutable($w))->modify('-7 days')->format('Y-m-d');}
  $done=[];foreach(array_reverse($due) as $week){try{$done[]=DB::tx(fn()=>self::settleWeek($week));}catch(\Throwable $e){$done[]=['week'=>$week,'error'=>$e->getMessage()];error_log('Pald team ranking '.$week.': '.$e->getMessage());}}
  return ['settled'=>$done];
 }
 /** One week, once (public for the tests and a manual re-run). */
 public static function settleWeek(string $week): array {
  if(DB::one('SELECT week FROM pe_team_rank_weeks WHERE week=? FOR UPDATE',[$week]))return ['week'=>$week,'already'=>true];
  $c=self::config();DB::run('INSERT INTO pe_budgets(bucket) VALUES(?) ON DUPLICATE KEY UPDATE bucket=bucket',[self::BUCKET]);
  $pool=max(0,(int)DB::one('SELECT available FROM pe_budgets WHERE bucket=? FOR UPDATE',[self::BUCKET])['available']);
  $rows=self::standings($week,$c);$prizes=self::prizes($pool,$rows,$c);$paid=0;$snap=[];
  $rankRules=['tiers'=>self::activeTiers($c),'places'=>self::places($c),'points_round'=>$c['points_round'],'points_video'=>$c['points_video'],'cap_rounds'=>$c['cap_rounds'],'cap_videos'=>$c['cap_videos'],'iron_per_200'=>$c['iron_per_200'],'iron_cap'=>$c['iron_cap']];
  foreach($rows as $r){$p=$prizes[$r['team_id']]??null;$entry=$r+['eligible'=>$r['rank']<=self::places($c),'rank_rules'=>$rankRules,'blue_micro'=>$p['blue_micro']??0,'iron'=>$p['iron']??0,'paid'=>[]];
   if($p&&($p['blue_micro']>0||$p['iron']>0)&&$r['qualified']){$k=count($r['qualified']);$blue=self::split($p['blue_micro'],$k);$iron=self::split($p['iron'],$k);
    foreach($r['qualified'] as $i=>$uid){$nano=$blue[$i]*LedgerService::VALUE['blue']+$iron[$i]*LedgerService::VALUE['iron'];if($nano<=0)continue;
     $offer=LedgerService::reserve($uid,'team-rank:'.$week,$nano,self::BUCKET,7*86400);if(!$offer)throw new \LogicException('The team prize pool does not cover place '.$r['rank'].'.');
     LedgerService::grant($offer,$uid,'team-rank:'.$week.':'.$r['team_id'].':'.$uid,'team_rank_prize',array_filter(['blue'=>$blue[$i],'iron'=>$iron[$i]]),['week'=>$week,'team'=>$r['team_id'],'rank'=>$r['rank']]);
     ProductService::notify($uid,'Piggy Boink ranking: #'.$r['rank'],'Your team placed #'.$r['rank'].'. Your share: '.rtrim(rtrim(number_format($blue[$i]/1e6,2,'.',''),'0'),'.').' Blue'.($iron[$i]?' + '.$iron[$i].' Iron':'').'.');
     $paid+=$nano;$entry['paid'][]=['user_id'=>$uid,'blue_micro'=>$blue[$i],'iron'=>$iron[$i]];}
    DB::run('INSERT INTO pe_team_rank_awards(week,rank_no,team_id,points,blue_micro,iron,members,members_json,paid_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$week,$r['rank'],$r['team_id'],$r['points'],$p['blue_micro'],$p['iron'],$k,DB::json($r['qualified'])]);}
   if($r['rank']<=50)$snap[]=$entry;}
  DB::run('INSERT INTO pe_team_rank_weeks(week,pool_nano,paid_nano,teams,snapshot,settled_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$week,$pool,$paid,count($rows),DB::json($snap)]);
  return ['week'=>$week,'pool'=>$pool,'paid'=>$paid,'teams'=>count($rows)];
 }

 /** The ranking page: live standings with live prizes (this week) or the frozen result (last week). */
 public static function state(int $uid,bool $previous=false): array {
  $c=self::config();if(!$c['enabled'])return ['enabled'=>false];self::settle();
  $cur=peWeekMonday();$week=$previous?(new \DateTimeImmutable($cur))->modify('-7 days')->format('Y-m-d'):$cur;
  $myTeam=TeamService::current($uid,$week);$myId=$myTeam?(int)$myTeam['id']:0;
  if($previous){$w=DB::one('SELECT * FROM pe_team_rank_weeks WHERE week=?',[$week]);$rows=$w?(json_decode((string)$w['snapshot'],true)?:[]):[];$pool=$w?(int)$w['pool_nano']:0;$status=$w?'settled':'none';}
  else{$rows=self::standings($week,$c);$pool=max(0,(int)(DB::one('SELECT available FROM pe_budgets WHERE bucket=?',[self::BUCKET])['available']??0));$prizes=self::prizes($pool,$rows,$c);
   foreach($rows as &$r){$r+=($prizes[$r['team_id']]??['blue_micro'=>0,'iron'=>0]);}unset($r);$status='live';}
  $viewRules=['tiers'=>self::activeTiers($c),'places'=>self::places($c),'points_round'=>$c['points_round'],'points_video'=>$c['points_video'],'cap_rounds'=>$c['cap_rounds'],'cap_videos'=>$c['cap_videos'],'iron_per_200'=>$c['iron_per_200'],'iron_cap'=>$c['iron_cap']];
  if($previous)foreach($rows as $r)if(is_array($r['rank_rules']??null)){$viewRules=$r['rank_rules'];break;}
  $places=(int)($viewRules['places']??self::places($c));$eligible=function(array $r)use($previous,$places):bool{return $previous?(!empty($r['eligible'])||( !array_key_exists('eligible',$r)&&((int)$r['rank']<=$places||!empty($r['paid'])))):(int)$r['rank']<=$places;};
  $ids=[];foreach($rows as $r)if($eligible($r))$ids=array_merge($ids,$r['members']);
  $ironNano=0;foreach($rows as $r)if($eligible($r))$ironNano+=(int)($r['iron']??0)*LedgerService::VALUE['iron']; // Iron is set aside first; places split the rest
  $people=[];if($ids){$ids=array_values(array_unique(array_map('intval',$ids)));foreach(DB::all('SELECT u.id,u.username,p.level,p.telegram_photo_url photo FROM pe_users u JOIN pe_profiles p ON p.user_id=u.id WHERE u.id IN ('.implode(',',$ids).')') as $x)$people[(int)$x['id']]=$x;}
  $face=function(int $id)use($people,$uid){$x=$people[$id]??['username'=>'Player','level'=>1,'photo'=>null];$ph=trim((string)($x['photo']??''));return ['id'=>$id,'name'=>$id===$uid?(string)$x['username']:BotService::mask((string)$x['username']),'self'=>$id===$uid,'level'=>max(1,(int)$x['level']),'photo'=>$ph!==''&&preg_match('~^https://~i',$ph)?$ph:null];};
  $list=[];$mine=null;
  foreach($rows as $r){if(!$eligible($r))continue;$members=count($r['members']);
   $x=['rank'=>$r['rank'],'team_id'=>$r['team_id'],'name'=>$r['name'],'points'=>$r['points'],'rounds'=>$r['rounds']??0,'videos'=>$r['videos']??0,'members'=>$members,'qualified'=>count($r['qualified']??[]),
    'faces'=>array_map($face,array_slice($r['members'],0,5)),'blue_micro'=>$r['rank']<=$places?(int)($r['blue_micro']??0):0,'iron'=>$r['rank']<=$places?(int)($r['iron']??0):0,'mine'=>$r['team_id']===$myId];
   // Divided by who shares it: members qualified now, or (a settled week) members actually paid — a team nobody
   // qualified in shows nothing for that week. With nobody qualified yet this week, the whole roster is shown.
   if($previous){$got=(array)($r['paid']??[]);$x['blue_micro']=(int)array_sum(array_column($got,'blue_micro'));$x['iron']=(int)array_sum(array_column($got,'iron'));$share=count($got);}
   else $share=count($r['qualified']??[]);
   $x['split']=max(1,$share?:$members);$x['each_blue_micro']=intdiv($x['blue_micro'],$x['split']);$x['each_iron']=intdiv($x['iron'],$x['split']);
   if($x['mine'])$mine=$x;$list[]=$x;}
  // Team pictures (2026-10-30): the picture each team has now.
  $imgs=[];$tids=array_values(array_unique(array_merge(array_column($list,'team_id'),$mine?[$mine['team_id']]:[],$myId?[$myId]:[])));
  if($tids)foreach(DB::all('SELECT id,image FROM pe_teams_v2 WHERE id IN ('.implode(',',array_map('intval',$tids)).')') as $t)$imgs[(int)$t['id']]=TeamService::imageUrl($t['image']??null);
  foreach($list as &$x)$x['image']=$imgs[$x['team_id']]??null;unset($x);if($mine)$mine['image']=$imgs[$mine['team_id']]??null;
  $next=(new \DateTimeImmutable($cur.' 00:00:00',new \DateTimeZone('Asia/Manila')))->modify('+7 days')->getTimestamp();
  return ['enabled'=>true,'week'=>$week,'previous'=>$previous,'status'=>$status,'ends_at'=>self::iso($next),'pool_nano'=>$pool,'iron_nano'=>min($pool,$ironNano),'rows'=>$list,'mine'=>$mine,'my_team'=>$myTeam?['id'=>$myId,'name'=>$myTeam['name'],'image'=>$imgs[$myId]??null]:null,
   'rules'=>$viewRules,
   'teams'=>count($list)];
 }

 /** For the Piggy Boink page: the pool, how many places pay, and my team's place this week. */
 public static function summary(int $uid): ?array {
  try{$c=self::config();if(!$c['enabled'])return null;$week=peWeekMonday();$team=TeamService::current($uid,$week);$mine=null;
   if($team)foreach(self::standings($week,$c) as $r)if($r['team_id']===(int)$team['id']){if($r['rank']<=self::places($c))$mine=['rank'=>$r['rank'],'points'=>$r['points']];break;}
   return ['pool_nano'=>max(0,(int)(DB::one('SELECT available FROM pe_budgets WHERE bucket=?',[self::BUCKET])['available']??0)),'places'=>self::places($c),'mine'=>$mine];}
  catch(\Throwable $e){error_log('Pald team rank summary: '.$e->getMessage());return null;}
 }
 // ---------------------------------------------------------------- operator
 public static function saveConfig(array $in,string $actor,string $reason): array {
  $next=self::normalize(array_replace(self::config(),array_intersect_key($in,self::DEFAULTS)));ProductService::set('team_rank',$next,$actor,$reason);self::reload();return ['saved'=>true,'config'=>self::config()];
 }
 /** Top up the team prize pool from operating funds. */
 public static function fund(int $nano,string $actor,string $reason): array {
  if($nano<10000000||$nano>100000000000000)throw new \DomainException('Enter an amount from $0.01.');
  $op=(int)(DB::one("SELECT available FROM pe_budgets WHERE bucket='operating' FOR UPDATE")['available']??0);if($op<$nano)throw new \DomainException('Operating funds are lower than that amount. Add a cleared deposit first.');
  DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='operating'",[$nano]);BudgetService::add(self::BUCKET,$nano);
  ProductService::audit($actor,'team_rank_fund',$reason,['nano'=>$nano]);return ['funded'=>$nano];
 }
 /**
  * Add Blue to, or deduct Blue from, the team prize pool (owner, 2026-11-15). The operator sets only the total: Monday's
  * settlement splits it automatically over the places by the tiers (Iron first, then Blue by place), exactly as before.
  * Add moves operating funds into the pool; deduct moves unspent pool back to operating funds — never below zero. While a
  * week that has ended is still unpaid the pool cannot change, so an adjustment never touches prizes a finished week
  * already earned. Locked and audited; one transaction.
  */
 public static function adjust(string $direction,string $blue,string $actor,string $reason): array {
  if(mb_strlen(trim($reason))<5||mb_strlen($reason)>500)throw new \DomainException('Enter an audit reason from 5 to 500 characters.');
  if(!in_array($direction,['add','deduct'],true))throw new \DomainException('Choose add or deduct.');
  $raw=trim($blue);if(!preg_match('/^\d{1,9}(?:\.\d{1,2})?$/D',$raw))throw new \DomainException('Enter an amount of Blue with at most 2 decimals, e.g. 250 or 12.50.');
  [$whole,$frac]=array_pad(explode('.',$raw,2),2,'');$micro=(int)$whole*1000000+(int)str_pad($frac,6,'0');
  if($micro<1000000)throw new \DomainException('Adjust by at least 1 Blue.');
  $nano=$micro*LedgerService::VALUE['blue'];
  // No settle() here: this runs inside the dashboard's own transaction, where a half-finished settlement could be
  // committed. Opening the dashboard settles ended weeks first (admin()), and the guard below refuses until it has.
  return DB::tx(function()use($direction,$nano,$micro,$actor,$reason){
   DB::run("INSERT INTO pe_budgets(bucket) VALUES('operating') ON DUPLICATE KEY UPDATE bucket=bucket");DB::run('INSERT INTO pe_budgets(bucket) VALUES(?) ON DUPLICATE KEY UPDATE bucket=bucket',[self::BUCKET]);
   $op=(int)DB::one("SELECT available FROM pe_budgets WHERE bucket='operating' FOR UPDATE")['available'];
   $pool=(int)DB::one('SELECT available FROM pe_budgets WHERE bucket=? FOR UPDATE',[self::BUCKET])['available'];
   // Never while an ended week is still unpaid (its settlement failed or is running): that pool belongs to its winners.
   $c=self::config();$start=(string)(ProductService::setting('team_rank_started',null)??'');$last=(new \DateTimeImmutable(peWeekMonday()))->modify('-7 days')->format('Y-m-d');
   if($c['enabled']&&$start!==''&&$last>=$start&&!DB::one('SELECT week FROM pe_team_rank_weeks WHERE week=?',[$last]))throw new \DomainException('Last week’s team prizes are still being paid from this pool. Try again in a minute.');
   $blue=static fn(int $n):string=>rtrim(rtrim(number_format($n/(1000000*LedgerService::VALUE['blue']),2,'.',','),'0'),'.');
   if($direction==='add'){
    if($op<$nano)throw new \DomainException('Operating funds hold '.$blue($op).' Blue ($'.number_format($op/1e9,2).'). Add a cleared deposit first.');
    DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='operating'",[$nano]);BudgetService::add(self::BUCKET,$nano);$signed=$nano;
   }else{
    if($pool<$nano)throw new \DomainException('The team prize pool holds only '.$blue($pool).' Blue.');
    DB::run('UPDATE pe_budgets SET available=available-? WHERE bucket=?',[$nano,self::BUCKET]);BudgetService::add('operating',$nano);$signed=-$nano;
   }
   ProductService::audit($actor,'team_rank_adjust',$reason,['direction'=>$direction,'blue_micro'=>$micro,'nano'=>$signed,'pool_before_nano'=>$pool,'pool_after_nano'=>$pool+$signed]);
   return ['adjusted'=>true,'direction'=>$direction,'blue_micro'=>$micro,'pool_nano'=>$pool+$signed];
  });
 }
 public static function admin(): array {
  $c=self::config();self::settle();$week=peWeekMonday();$rows=self::standings($week,$c);$pool=(int)(DB::one('SELECT available FROM pe_budgets WHERE bucket=?',[self::BUCKET])['available']??0);
  $prizes=self::prizes($pool,$rows,$c);foreach($rows as &$r)$r+=($prizes[$r['team_id']]??['blue_micro'=>0,'iron'=>0]);unset($r);
  return ['config'=>$c,'week'=>$week,'pool_nano'=>$pool,'operating'=>(int)(DB::one("SELECT available FROM pe_budgets WHERE bucket='operating'")['available']??0),'rows'=>array_slice($rows,0,self::places($c)),
   'history'=>DB::all('SELECT week,pool_nano,paid_nano,teams,settled_at FROM pe_team_rank_weeks ORDER BY week DESC LIMIT 8')];
 }
}

<?php
declare(strict_types=1);
namespace PaldEarn;

/** Exact published prizes are backed by a dedicated budget, not an estimate. */
final class RankPrizeService {
 /** Of an ad's weekly ranking share, the part that goes to Global when the ad was watched for a game (the game keeps the rest). */
 const AD_GLOBAL_PCT=40;
 /** What 1,000 confirmed ads add to the boards, in Gold milli, from the same constants allocateAd() uses. */
 public static function adRates(): array {
  $per=max(0,(int)(ArcadeRunService::config()['ads']['value_per_ad_nano']??600000));$rank=intdiv($per*BudgetService::AD_SHARES['weekly'],100);$toGlobal=intdiv($rank*self::AD_GLOBAL_PCT,100);
  require_once dirname(__DIR__,2).'/shared/global-ad-funding.php';
  $daily=\waizGlobalAdCountToday();if($daily!==null)$daily++;$rate=\waizGlobalAdFundingRate($daily,BudgetService::watchValue()['global_tiers']??null);
  // nano → Gold milli is ÷100; ×1,000 ads.
  return ['ranking_pct'=>BudgetService::AD_SHARES['weekly'],'global_pct'=>self::AD_GLOBAL_PCT,
   'daily_funding_pct'=>(int)round($rate*100),'daily_ads'=>$daily,
   'game_milli'=>(int)floor(($rank-$toGlobal)*10*$rate),'global_from_game_milli'=>(int)floor($toGlobal*10*$rate),'global_milli'=>(int)floor($rank*10*$rate)];
 }
 public static function kind(string $board): string {return $board==='league'?'monthly':'weekly';}
 public static function period(string $board): string {return $board==='league'?peNow()->format('Y-m'):peWeekMonday();}
 public static function bucket(string $kind,string $period,string $board): string {return 'rank-top3:'.$kind.':'.$period.':'.$board;}
 public static function adBucket(string $period,string $board): string {return 'rank-ad:weekly:'.$period.':'.$board;}
 public static function plan(string $board,string $period): array {
  return DB::one('SELECT * FROM pe_rank_prizes_v2 WHERE kind=? AND period=? AND board=?',[self::kind($board),$period,$board]);
 }
 /** Published per-place prizes, or a total split 30% top three / 70% other paid places. */
 public static function fixed(array $plan): array {
  if(($plan['mode']??'top3')==='split')return RankingService::shares((int)($plan['pool_milli']??0),max(1,(int)($plan['places']??30)));
  return [(int)($plan['first_milli']??0),(int)($plan['second_milli']??0),(int)($plan['third_milli']??0)];
 }
 /** The most places a split can cover: 30 on a game board, 50 on Global and the League. */
 public static function maxPlaces(string $board): int {return in_array($board,['global','league'],true)?50:30;}
 public static function balance(string $bucket,bool $lock=false): int {
  return (int)(DB::one('SELECT available FROM pe_budgets WHERE bucket=?'.($lock?' FOR UPDATE':''),[$bucket])['available']??0);
 }
 public static function funding(): array {
  $r=LedgerService::reconcile();
  return ['operating_nano'=>self::balance('operating'),'cleared_available_nano'=>max(0,min(self::balance('operating'),$r['coverage_nano']-$r['receivable_nano']))];
 }
 private static function units(string $raw,int $decimals): int {
  if(!preg_match('/^\d{1,10}(?:\.\d{1,'.$decimals.'})?$/D',$raw))throw new \DomainException('Enter a positive amount with at most '.$decimals.' decimal places.');
  [$whole,$fraction]=array_pad(explode('.',$raw,2),2,'');
  return DB::integer($whole.str_pad($fraction,$decimals,'0'),0,100000000000000000);
 }
 private static function amount(mixed $raw): int {
  $milli=self::units(trim((string)$raw),3);
  if($milli>1000000000000)throw new \DomainException('Each prize must be at most 1,000,000,000 Gold.');
  return $milli;
 }
 private static function dates(string $kind,string $period): array {
  if(!preg_match($kind==='monthly'?'/^20\d{2}-(?:0[1-9]|1[0-2])$/D':'/^20\d{2}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])$/D',$period))throw new \DomainException('Choose a valid competition period.');
  $start=new \DateTimeImmutable($period.($kind==='monthly'?'-01':''),new \DateTimeZone('Asia/Manila'));
  if($start->format($kind==='monthly'?'Y-m':'Y-m-d')!==$period||($kind==='weekly'&&$start->format('N')!=='1'))throw new \DomainException('Weekly periods start on Monday.');
  $end=$start->modify($kind==='monthly'?'+1 month':'+7 days');
  if($end->getTimestamp()<=time())throw new \DomainException('Closed periods cannot be edited.');
  if($start>peNow()->modify('+1 year'))throw new \DomainException('Choose a period within the next year.');
  return [$start,$end];
 }
 /** Atomic bulk publication: all selected boards are funded, or nothing changes. */
 public static function save(array $in,string $actor,string $reason): array {
  if(mb_strlen(trim($reason))<5||mb_strlen($reason)>500)throw new \DomainException('Enter an audit reason from 5 to 500 characters.');
  $board=(string)($in['board']??'');
  $boards=$board==='all_games'?array_keys($GLOBALS['pald_config']['games']):[$board];
  if($board!=='all_games'&&!in_array($board,['global','league'],true)&&!isset($GLOBALS['pald_config']['games'][$board]))throw new \DomainException('Choose a ranking board.');
  $kind=self::kind($board);$period=(string)($in['period']??self::period($board));[$start,$end]=self::dates($kind,$period);
  $unit='GOLD';
  // Two shapes (2026-10-23): exact #1/#2/#3, or one total split automatically over places 1–N. A weekly plan can repeat.
  $mode=(string)($in['mode']??'top3')==='split'?'split':'top3';$repeat=$kind==='weekly'&&!empty($in['repeat'])?1:0;
  if($mode==='split'){
   $pool=self::amount($in['pool']??'');$places=(string)($in['places']??'30');$cap=self::maxPlaces($board);
   if(!preg_match('/^\d{1,3}$/D',$places)||(int)$places<3||(int)$places>$cap)throw new \DomainException('Pay 3 to '.$cap.' places'.($cap===30?' on a game board (up to 50 on Global and the League).':'.'));
   $places=(int)$places;
   if($pool<=0)throw new \DomainException('Enter the total Gold to split.');
   $fixed=RankingService::shares($pool,$places);
   if(min($fixed)<1||count(array_unique($fixed))!==$places)throw new \DomainException('That total is too small to give every paid place a different positive Gold reward. Increase the total or reduce the paid places.');
  }else{
   $fixed=[self::amount($in['first']??''),self::amount($in['second']??''),self::amount($in['third']??'')];
   if($fixed[0]<=0||($fixed[1]>0&&$fixed[0]<=$fixed[1])||($fixed[2]>0&&$fixed[1]<=$fixed[2]))throw new \DomainException('First prize must be positive; paid prizes must follow first > second > third.');
   $pool=array_sum($fixed);$places=3;
  }
  $want=array_sum($fixed)*LedgerService::VALUE['gold'];sort($boards);
  $shape=['mode'=>$mode,'pool'=>$pool,'places'=>$places,'repeat'=>$repeat];
  return DB::tx(function()use($boards,$kind,$period,$start,$end,$fixed,$want,$unit,$in,$actor,$reason,$shape){
   // A ranking that has ended is frozen and paid from its snapshot: its prizes never change after that (2026-11-15).
   $state=DB::one('SELECT state FROM pe_periods_v2 WHERE id=? FOR UPDATE',[$kind.':'.$period]);
   if(in_array($state['state']??'',['frozen','settled'],true))throw new \DomainException('This ranking has ended and its prizes are being paid — they can no longer change.');
   DB::run("INSERT IGNORE INTO pe_budgets(bucket) VALUES('operating')");self::balance('operating',true);
   $changes=[];$delta=0;
   foreach($boards as $board){
    $old=DB::one('SELECT * FROM pe_rank_prizes_v2 WHERE kind=? AND period=? AND board=? FOR UPDATE',[$kind,$period,$board]);
    if($old&&$old['status']!=='funded')throw new \DomainException('This prize plan has already settled.');
    // Owner, 2026-11-15: the operator may raise OR lower the current period's prizes (e.g. a new "Total Gold to split")
    // while the ranking is still open. A lower plan returns the difference to operating funds in this same
    // transaction, and settlement pays exactly the plan in force when the period closes.
    $have=$old?(int)$old['funded_nano']:0;
    if($old&&self::balance($old['bucket'],true)!==$have)throw new \DomainException('The reserved prize fund requires reconciliation.');
    $changes[]=[$board,$want-$have];$delta+=$want-$have;
   }
   if($delta>0&&$delta>self::funding()['cleared_available_nano'])throw new \DomainException('Not enough cleared operating funds. Add funding in the Funding tab before publishing these prizes.');
   DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='operating'",[$delta]);
   foreach($changes as [$board,$add]){
    $bucket=self::bucket($kind,$period,$board);BudgetService::add($bucket,$add);
    DB::run("INSERT INTO pe_rank_prizes_v2(kind,period,board,first_milli,second_milli,third_milli,mode,pool_milli,places,repeat_weekly,funded_nano,bucket,input_unit,input_json,actor,reason,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE first_milli=VALUES(first_milli),second_milli=VALUES(second_milli),third_milli=VALUES(third_milli),mode=VALUES(mode),pool_milli=VALUES(pool_milli),places=VALUES(places),repeat_weekly=VALUES(repeat_weekly),funded_nano=VALUES(funded_nano),input_unit=VALUES(input_unit),input_json=VALUES(input_json),actor=VALUES(actor),reason=VALUES(reason),updated_at=UTC_TIMESTAMP()",
     [$kind,$period,$board,$fixed[0]??0,$fixed[1]??0,$fixed[2]??0,$shape['mode'],$shape['pool'],$shape['places'],$shape['repeat'],$want,$bucket,$unit,
      DB::json(['mode'=>$shape['mode'],'pool'=>$in['pool']??null,'places'=>$shape['places'],'first'=>$in['first']??null,'second'=>$in['second']??null,'third'=>$in['third']??null,'repeat'=>$shape['repeat']]),$actor,$reason]);
   }
   $utc=new \DateTimeZone('UTC');DB::run('INSERT INTO pe_periods_v2(id,kind,starts_at,ends_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$kind.':'.$period,$kind,$start->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s')]);
   ProductService::audit($actor,'ranking_top_three',$reason,['kind'=>$kind,'period'=>$period,'boards'=>$boards,'mode'=>$shape['mode'],'places'=>$shape['places'],'repeat'=>$shape['repeat'],'gold_milli'=>$fixed,'funded_change_nano'=>$delta]);
   DB::run("DELETE FROM pe_cache_v2 WHERE k LIKE 'prize:%'");
   return ['published'=>true,'boards'=>$boards,'period'=>$period,'mode'=>$shape['mode'],'places'=>$shape['places'],'repeat'=>$shape['repeat'],'fixed_gold_milli'=>$fixed,'funded_change_nano'=>$delta];
  });
 }
 /** Weekly plans marked "repeat" (2026-10-23) publish and reserve the same prizes for the following week, one week
  *  ahead, while cleared operating funds cover them. A plan already published for that week — by the operator or an
  *  earlier renewal — is never touched. Run by maintenance; returns what it did. */
 public static function renewWeekly(): array {
  $out=[];$week=peWeekMonday();$horizon=(new \DateTimeImmutable($week))->modify('+7 days')->format('Y-m-d');
  foreach(DB::all("SELECT * FROM pe_rank_prizes_v2 WHERE kind='weekly' AND repeat_weekly=1 AND period>=? ORDER BY period,board",[$week]) as $p){
   $next=(new \DateTimeImmutable($p['period']))->modify('+7 days')->format('Y-m-d');
   if($next>$horizon||DB::one("SELECT board FROM pe_rank_prizes_v2 WHERE kind='weekly' AND period=? AND board=?",[$next,$p['board']]))continue;
   $raw=json_decode((string)$p['input_json'],true)?:[];$g=static fn(int $milli):string=>intdiv($milli,1000).'.'.str_pad((string)($milli%1000),3,'0',STR_PAD_LEFT);
   $in=($p['mode']??'top3')==='split'?['mode'=>'split','pool'=>$g((int)$p['pool_milli']),'places'=>(string)(int)$p['places']]
     :['mode'=>'top3','first'=>$g((int)$p['first_milli']),'second'=>$g((int)$p['second_milli']),'third'=>$g((int)$p['third_milli'])];
   try{self::save($in+['board'=>$p['board'],'period'=>$next,'repeat'=>1],'system','Weekly repeat of the '.$p['period'].' prizes');$out[]=$p['board'].' '.$next;}
   catch(\DomainException $e){$out[]=$p['board'].' '.$next.' not renewed: '.$e->getMessage();}
  }
  return $out;
 }
 /** Existing ranking allocation: 40% Global, 60% the game that earned this ad. */
 public static function allocateAd(array $attempt,int $nano): void {
  if($nano<=0)return;$period=(string)$attempt['week'];
  $openPeriod=static function(string $week):array{$start=new \DateTimeImmutable($week,new \DateTimeZone('Asia/Manila'));$utc=new \DateTimeZone('UTC');DB::run('INSERT INTO pe_periods_v2(id,kind,starts_at,ends_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE id=id',['weekly:'.$week,'weekly',$start->setTimezone($utc)->format('Y-m-d H:i:s'),$start->modify('+7 days')->setTimezone($utc)->format('Y-m-d H:i:s')]);return DB::one('SELECT state FROM pe_periods_v2 WHERE id=? FOR UPDATE',['weekly:'.$week]);};
  if(in_array($openPeriod($period)['state']??'',['frozen','settled'],true)){$period=peWeekMonday();$openPeriod($period);}
  $game=RankingService::attemptGame($attempt['id']);$global=$game?intdiv($nano*self::AD_GLOBAL_PCT,100):$nano;
  $parts=['global'=>$global];if($game)$parts[$game]=$nano-$global;
  foreach($parts as $board=>$value){
   $insert=DB::run('INSERT IGNORE INTO pe_rank_ad_funding_v2(attempt_id,period,board,amount_nano,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$attempt['id'],$period,$board,$value]);
   if($insert->rowCount())BudgetService::add(self::adBucket($period,$board),$value);
  }
  DB::run("DELETE FROM pe_cache_v2 WHERE k LIKE 'prize:%'");
 }
 /** One row per funded place (3, or every place of a split) with its share of the ad bonus as things stand. */
 public static function schedule(array $fixed,int $bonusNano,int $players): array {
  $bonus=RankingService::shares(intdiv($bonusNano,100),$players?:3);$rows=[];
  for($i=0,$n=max(3,count($fixed),$players);$i<$n;$i++)$rows[]=['rank'=>$i+1,'base_gold_milli'=>$fixed[$i]??0,'bonus_gold_milli'=>$bonus[$i]??0,'total_gold_milli'=>($fixed[$i]??0)+($bonus[$i]??0)];
  return $rows;
 }
 /** Moves only occupied fixed places to settlement; unused guarantees return to operating. */
 public static function settle(string $kind,string $period,array &$boards,string $settlementBucket): void {
  foreach($boards as $board=>&$b){
   $players=count($b['rows']);$plan=self::plan($board,$period);$fixed=self::fixed($plan);
   if($plan){
    $available=self::balance($plan['bucket'],true);
    if($plan['status']!=='funded'||$available!==(int)$plan['funded_nano'])throw new \LogicException('Published ranking guarantee is not fully reserved.');
    $used=array_sum(array_slice($fixed,0,min(count($fixed),$players)))*100;$unused=$available-$used;
    DB::run('UPDATE pe_budgets SET available=0 WHERE bucket=?',[$plan['bucket']]);
    BudgetService::add($settlementBucket,$used);BudgetService::add('operating',$unused);
    DB::run("UPDATE pe_rank_prizes_v2 SET status='settled',updated_at=UTC_TIMESTAMP() WHERE kind=? AND period=? AND board=?",[$kind,$period,$board]);
    $b['fixed_prizes']=$fixed;$b['base']=$used;$b['unclaimed_base_nano']=$unused;$b['pool']+=$used;
   }
   if($kind==='weekly'){
    $adBucket=self::adBucket($period,$board);$extra=self::balance($adBucket,true);
    if($extra){
     DB::run('UPDATE pe_budgets SET available=0 WHERE bucket=?',[$adBucket]);
     if($players){BudgetService::add($settlementBucket,$extra);$b['pool']+=$extra;$b['ad_extra_nano']=$extra;}
     else {
      $next=max(peWeekMonday(),(new \DateTimeImmutable($period))->modify('+7 days')->format('Y-m-d'));
      BudgetService::add(self::adBucket($next,$board),$extra);
      $start=new \DateTimeImmutable($next,new \DateTimeZone('Asia/Manila'));$utc=new \DateTimeZone('UTC');
      DB::run('INSERT INTO pe_periods_v2(id,kind,starts_at,ends_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE id=id',['weekly:'.$next,'weekly',$start->setTimezone($utc)->format('Y-m-d H:i:s'),$start->modify('+7 days')->setTimezone($utc)->format('Y-m-d H:i:s')]);
     }
    }
   }
   $bonus=$b['pool']-(isset($b['fixed_prizes'])?(int)($b['base']??0):0);$b['prize_schedule']=self::schedule($fixed,$bonus,$players);
  }unset($b);
 }
 /** Operator top-up (2026-10-29): "Add Gold" to a board's prizes for the current period. The operator's money is recorded
  *  as a cleared deposit (Funding tab) and reserved straight into that board's plan, so a top-up never waits on other
  *  pools. A split plan grows its total over the same places, an exact #1/#2/#3 plan grows 50/30/20 — every place only
  *  increases. Unfilled places still return to operating funds at settlement. */
 public static function addGold(array $in,string $actor,string $reason): array {
  if(mb_strlen(trim($reason))<5||mb_strlen($reason)>500)throw new \DomainException('Enter an audit reason from 5 to 500 characters.');
  $board=(string)($in['board']??'');
  $boards=$board==='all_games'?array_keys($GLOBALS['pald_config']['games']):[$board];
  if($board!=='all_games'&&!in_array($board,['global','league'],true)&&!isset($GLOBALS['pald_config']['games'][$board]))throw new \DomainException('Choose a ranking board.');
  $milli=self::amount($in['gold']??'');
  if($milli<1000)throw new \DomainException('Add at least 1 Gold.');
  return DB::tx(function()use($boards,$milli,$actor,$reason){
   $done=[];$total=0;$utc=new \DateTimeZone('UTC');
   foreach($boards as $b){
    $kind=self::kind($b);$period=self::period($b);[$start,$end]=self::dates($kind,$period);
    $plan=DB::one('SELECT * FROM pe_rank_prizes_v2 WHERE kind=? AND period=? AND board=? FOR UPDATE',[$kind,$period,$b]);
    if($plan&&$plan['status']!=='funded')throw new \DomainException('This period’s prizes have already settled.');
    if($plan&&self::balance($plan['bucket'],true)!==(int)$plan['funded_nano'])throw new \DomainException('The reserved prize fund requires reconciliation.');
    $old=$plan?self::fixed($plan):[];$oldTotal=array_sum($old);
    if(!$plan||($plan['mode']??'top3')==='split'){
     $mode='split';$pool=($plan?(int)$plan['pool_milli']:0)+$milli;
     // A new plan pays as many places as the Gold can keep strictly descending (n·(n+1)/2 milli), up to the board's maximum.
     $places=$plan?max(3,(int)$plan['places']):min(self::maxPlaces($b),max(3,(int)floor((sqrt(8*$pool+1)-1)/2)));
     for($try=0;;$try++){$fixed=RankingService::shares($pool,$places);$ok=min($fixed)>=1&&count(array_unique($fixed))===$places;foreach($old as $i=>$v)if(($fixed[$i]??0)<$v)$ok=false;if($ok)break;if($try>200)throw new \DomainException('That amount cannot keep every place increasing. Add a little more Gold.');$pool++;}
    }else{
     $mode='top3';$places=3;$add=[intdiv($milli*50,100),intdiv($milli*30,100)];$add[]=$milli-$add[0]-$add[1];
     $fixed=[(int)$plan['first_milli']+$add[0],(int)$plan['second_milli']+$add[1],(int)$plan['third_milli']+$add[2]];$pool=array_sum($fixed);
    }
    $added=array_sum($fixed)-$oldTotal;$nano=$added*LedgerService::VALUE['gold'];$bucket=self::bucket($kind,$period,$b);
    $ref='rank-gold-'.substr(DB::id(),0,20);
    DB::run('INSERT INTO pe_deposits(reference,amount_nano,reason,actor,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$ref,$nano,mb_substr('Ranking prize top-up · '.$b.' · '.$reason,0,500),$actor]);
    DB::run('INSERT INTO pe_funding_sources_v2(reference,source,created_at) VALUES(?,?,UTC_TIMESTAMP())',[$ref,'operator']);
    DB::run("INSERT INTO pe_budgets(bucket) VALUES('cash') ON DUPLICATE KEY UPDATE bucket=bucket");
    DB::run("UPDATE pe_budgets SET available=available+? WHERE bucket='cash'",[$nano]);
    BudgetService::add($bucket,$nano);
    $want=($plan?(int)$plan['funded_nano']:0)+$nano;
    DB::run("INSERT INTO pe_rank_prizes_v2(kind,period,board,first_milli,second_milli,third_milli,mode,pool_milli,places,repeat_weekly,funded_nano,bucket,input_unit,input_json,actor,reason,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE first_milli=VALUES(first_milli),second_milli=VALUES(second_milli),third_milli=VALUES(third_milli),mode=VALUES(mode),pool_milli=VALUES(pool_milli),places=VALUES(places),funded_nano=VALUES(funded_nano),input_json=VALUES(input_json),actor=VALUES(actor),reason=VALUES(reason),updated_at=UTC_TIMESTAMP()",
     [$kind,$period,$b,$fixed[0]??0,$fixed[1]??0,$fixed[2]??0,$mode,$mode==='split'?$pool:0,$places,$plan?(int)$plan['repeat_weekly']:0,$want,$bucket,'GOLD',DB::json(['mode'=>$mode,'added_milli'=>$added,'reference'=>$ref]),$actor,$reason]);
    DB::run('INSERT INTO pe_periods_v2(id,kind,starts_at,ends_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE id=id',[$kind.':'.$period,$kind,$start->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s')]);
    $done[]=['board'=>$b,'period'=>$period,'added_gold_milli'=>$added,'total_gold_milli'=>array_sum($fixed),'reference'=>$ref];$total+=$added;
   }
   ProductService::audit($actor,'ranking_add_gold',$reason,['boards'=>$done]);
   DB::run("DELETE FROM pe_cache_v2 WHERE k LIKE 'prize:%'");
   return ['added'=>true,'boards'=>$done,'added_gold_milli'=>$total,'usd_nano'=>$total*LedgerService::VALUE['gold']];
  });
 }
 /** The board's adjustable funding: a weekly board's ad bonus pool, or this month's League pool. */
 private static function fundBucket(string $board): array {
  if($board==='league'){$period=peNow()->format('Y-m');return [BudgetService::bucket('league',$period),$period];}
  $period=peWeekMonday();return [self::adBucket($period,$board),$period];
 }
 /** Operator adjustment (2026-11-12): add Gold to, or deduct Gold from, ONE ranking's funding for the current period.
  *  Add moves cleared operating funds into the board's pool; deduct moves the board's unspent pool back to operating
  *  funds (never below zero, never touching published fixed prizes). Every change is recorded and audited. */
 public static function adjustFunding(array $in,string $actor,string $reason): array {
  if(mb_strlen(trim($reason))<5||mb_strlen($reason)>500)throw new \DomainException('Enter an audit reason from 5 to 500 characters.');
  $board=(string)($in['board']??'');
  if(!in_array($board,['global','league'],true)&&!isset($GLOBALS['pald_config']['games'][$board]))throw new \DomainException('Choose one ranking board.');
  $dir=(string)($in['direction']??'add');if(!in_array($dir,['add','deduct'],true))throw new \DomainException('Choose add or deduct.');
  $milli=self::amount($in['gold']??'');if($milli<1000)throw new \DomainException('Adjust by at least 1 Gold.');
  $nano=$milli*LedgerService::VALUE['gold'];
  // The log table comes from migration 037 (DDL never runs inside the management transaction).
  return DB::tx(function()use($board,$dir,$nano,$milli,$actor,$reason){
   [$bucket,$period]=self::fundBucket($board);
   DB::run("INSERT IGNORE INTO pe_budgets(bucket) VALUES('operating')");DB::run('INSERT IGNORE INTO pe_budgets(bucket) VALUES(?)',[$bucket]);
   self::balance('operating',true);$have=self::balance($bucket,true);
   if($dir==='add'){
    if($nano>self::funding()['cleared_available_nano'])throw new \DomainException('Not enough cleared operating funds. Add funding in the Funding tab first.');
    DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='operating'",[$nano]);BudgetService::add($bucket,$nano);$signed=$nano;
   }else{
    if($nano>$have)throw new \DomainException('This ranking only holds '.number_format($have/100000,3).' Gold of adjustable funding this period.');
    DB::run('UPDATE pe_budgets SET available=available-? WHERE bucket=?',[$nano,$bucket]);BudgetService::add('operating',$nano);$signed=-$nano;
   }
   if($board!=='league'){
    // Keep the weekly period row the settlement reads.
    $start=new \DateTimeImmutable($period,new \DateTimeZone('Asia/Manila'));$utc=new \DateTimeZone('UTC');
    DB::run('INSERT INTO pe_periods_v2(id,kind,starts_at,ends_at) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE id=id',['weekly:'.$period,'weekly',$start->setTimezone($utc)->format('Y-m-d H:i:s'),$start->modify('+7 days')->setTimezone($utc)->format('Y-m-d H:i:s')]);
   }
   DB::run('INSERT INTO pe_rank_fund_adjust_v2(period,board,amount_nano,actor,reason,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP())',[$period,$board,$signed,mb_substr($actor,0,120),mb_substr($reason,0,500)]);
   ProductService::audit($actor,'ranking_fund_adjust',$reason,['board'=>$board,'period'=>$period,'direction'=>$dir,'gold_milli'=>$milli,'amount_nano'=>$signed,'bucket'=>$bucket,'before_nano'=>$have]);
   DB::run("DELETE FROM pe_cache_v2 WHERE k LIKE 'prize:%'");
   return ['adjusted'=>true,'board'=>$board,'period'=>$period,'direction'=>$dir,'gold_milli'=>$milli,'funding_nano'=>self::balance($bucket)];
  });
 }
 /** Recent funding adjustments, newest first (the table appears with the first adjustment). */
 public static function adjustments(): array {
  try{return DB::all('SELECT period,board,amount_nano,actor,reason,created_at FROM pe_rank_fund_adjust_v2 ORDER BY id DESC LIMIT 20');}catch(\Throwable){return [];}
 }
 public static function admin(): array {
  $boards=[];
  foreach(array_merge(['global'],array_keys($GLOBALS['pald_config']['games']),['league']) as $board){
   $period=self::period($board);$plan=self::plan($board,$period);$view=RankingService::view(0,$board);
   $boards[]=['board'=>$board,'name'=>$GLOBALS['pald_config']['games'][$board]['name']??ucfirst($board),'period'=>$period,'kind'=>self::kind($board),'plan'=>$plan?:null,'fixed'=>self::fixed($plan),'mode'=>$plan['mode']??'top3','places'=>(int)($plan['places']??3),'pool_milli'=>(int)($plan['pool_milli']??0),'repeat'=>(int)($plan['repeat_weekly']??0),'max_places'=>self::maxPlaces($board),'reserved_nano'=>$plan?self::balance($plan['bucket']):0,'fund_nano'=>self::balance(self::fundBucket($board)[0]),'bonus_nano'=>$view['bonus_nano'],'confirmed_ads'=>$view['confirmed_ads'],'players'=>count($view['rows']),'schedule'=>$view['prize_schedule']];
  }
  return self::funding()+['boards'=>$boards,'adjustments'=>self::adjustments(),'history'=>DB::all('SELECT kind,period,board,mode,pool_milli,places,repeat_weekly,first_milli,second_milli,third_milli,funded_nano,status,input_unit,actor,reason,updated_at FROM pe_rank_prizes_v2 ORDER BY updated_at DESC LIMIT 30'),'this_week'=>peWeekMonday(),'next_week'=>peNow()->modify('monday next week')->format('Y-m-d'),'this_month'=>peNow()->format('Y-m'),'next_month'=>peNow()->modify('first day of next month')->format('Y-m')];
 }
}

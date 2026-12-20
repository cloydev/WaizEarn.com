<?php
declare(strict_types=1);
namespace PaldEarn;
final class BudgetService {
 /** How each confirmed ad's value is split (the rest is operating). RankPrizeService::adRates() reads the weekly share. */
 const AD_SHARES=['activity'=>30,'weekly'=>20,'league'=>5,'piggy'=>5];
 public static function bucket(string $kind,?string $period=null): string {return $kind.':'.($period??($kind==='weekly'?peWeekMonday():peNow()->format('Y-m')));}
 /** 1,000 confirmed ads = US$0.60 (config ads.value_per_ad_nano, overridden by the Watch Value setting). Each valued ad is accrued once as a receivable and split like a
  *  cleared deposit: 40% operating · 30% activities · 20% this week's rankings · 5% this month's league · 5% Piggy (the team's
  *  pool when it was a team ad; the roster locks at that first funded contribution). An ad_receipt deposit later settles the
  *  receivable, so money is never counted twice and a network shortfall stays visible in reconciliation. */
 public static function allocateAd(string $attemptId): void {
  $a=DB::one('SELECT * FROM pe_ad_attempts_v2 WHERE id=? FOR UPDATE',[$attemptId]);if(!$a||$a['status']!=='credited'||(int)$a['recognized_nano']>0)return;
  $value=AdService::adValue($a);if($value<=0)return;$given=0; // a paired video is half an ad
  // Past the player's first 50 ads of the Manila day the player-facing shares shrink (Watch Value curve); the rest is operating.
  $fund=self::fundingShare($a);
  // Busy-day guard (owner, 2026-11-18: "the funding is decreasing … in ranking pages and activities"): the combined
  // canonical ads of every app today set one rate for ALL player-facing shares — activities and Piggy as well as the
  // weekly and league rankings (it used to cover only those two). This credit is still inside PaldEarn's transaction,
  // so the shared counter cannot see its canonical ad_unit until commit.
  require_once dirname(__DIR__,2).'/shared/global-ad-funding.php';
  $daily=\waizGlobalAdCountToday();if($daily!==null)$daily+=(int)($a['ad_unit']??1);
  $busy=\waizGlobalAdFundingRate($daily,self::watchValue()['global_tiers']??null);
  foreach(self::AD_SHARES as $kind=>$pct){$share=intdiv($value*$pct,100);if($fund<1)$share=(int)floor($share*$fund);
   if($busy<1)$share=(int)floor($share*$busy);
   $given+=$share;
   if($kind==='weekly')RankPrizeService::allocateAd($a,$share);
   elseif($kind==='piggy'&&$a['team_id']){$bucket='team:'.$a['team_id'].':'.$a['week'];$snap=DB::one('SELECT roster_json FROM pe_ad_rosters_v2 WHERE attempt_id=?',[$a['id']]);$roster=$snap?json_decode($snap['roster_json'],true):TeamService::roster((int)$a['team_id'],(string)$a['week']);DB::run('INSERT IGNORE INTO pe_team_locks(team_id,week,roster_json) VALUES(?,?,?)',[$a['team_id'],$a['week'],DB::json($roster)]);self::add($bucket,$share);}
   else self::add($kind,$share);}
  self::add('operating',$value-$given);self::add('receivable',$value);DB::run('UPDATE pe_ad_attempts_v2 SET recognized_nano=? WHERE id=?',[$value,$attemptId]);
 }
 /** Pald Earn's copy of the platform Watch Value (shared/watch-value.php). */
 public static function watchValue(): array {
  static $c=null;if($c!==null&&PHP_SAPI!=='cli')return $c;
  require_once dirname(__DIR__,2).'/shared/watch-value.php';
  try{$raw=ProductService::setting('watch_value',null);}catch(\Throwable){$raw=null;}
  // Ad value revisions (3: owner, 2026-11-30, 3,000 ads ≈ $1; 4: 2026-12-08, 10,000 ads ≈ $1): stored once outside a
  // transaction (an audited row), which fixes the day of the change; until that day ends ads fund at the earlier value.
  $up=\waizWatchValueUpgrade($raw);
  if($up!==null){try{if(!DB::get()->inTransaction()){ProductService::set('watch_value',$up,'system','Ad value: 10,000 ads = US$1 (owner, 2026-12-08)');$raw=$up;}}catch(\Throwable $e){error_log('Pald watchValue upgrade: '.$e->getMessage());}}
  return $c=\waizWatchValueNormalize($raw);
 }
 /** What a valued ad may add to the player-facing pools: 1.0 within the player's first 50 ads of the Manila day (a paired
  *  video counts as half an ad), then a share that halves every 50 ads. Scores and player rewards never read this. */
 public static function fundingShare(array $a): float {
  $uid=(int)($a['user_id']??0);if($uid<1)return 1.0;
  $wv=self::watchValue();
  $r=DB::one("SELECT COALESCE(SUM(IF(pair_id IS NULL OR pair_seq=0,2,1)),0) halves FROM pe_ad_attempts_v2 WHERE user_id=? AND created_at>=? AND recognized_nano>0 AND id<>?",[$uid,ProductService::dayStart(),(string)($a['id']??'')]);
  $n=intdiv((int)($r['halves']??0),2)+1;
  return \waizFundingShare($wv,$n,\waizWatchSeed('paldearn',(string)$uid,peNow()->format('Y-m-d')));
 }
 public static function add(string $kind,int $amount): void {$bucket=in_array($kind,['weekly','league'],true)?self::bucket($kind):$kind;DB::run('INSERT INTO pe_budgets(bucket,available) VALUES(?,?) ON DUPLICATE KEY UPDATE available=available+VALUES(available)',[$bucket,$amount]);}
 public static function available(string $kind,string $period): int {$bucket=self::bucket($kind,$period);return (int)(DB::one('SELECT COALESCE(SUM(available),0) n FROM pe_budgets WHERE bucket IN (?,?)',[$bucket,$kind])['n']??0);}
 public static function freeze(string $kind,string $period): array {$bucket=self::bucket($kind,$period);DB::run('INSERT INTO pe_budgets(bucket) VALUES(?) ON DUPLICATE KEY UPDATE bucket=bucket',[$bucket]);$old=DB::one('SELECT available FROM pe_budgets WHERE bucket=? FOR UPDATE',[$kind]);DB::one('SELECT available FROM pe_budgets WHERE bucket=? FOR UPDATE',[$bucket]);$carry=(int)($old['available']??0);if($carry){DB::run('UPDATE pe_budgets SET available=available-? WHERE bucket=?',[$carry,$kind]);DB::run('UPDATE pe_budgets SET available=available+? WHERE bucket=?',[$carry,$bucket]);}return ['bucket'=>$bucket,'available'=>self::available($kind,$period)];}
 public static function carry(string $kind,string $period): void {$bucket=self::bucket($kind,$period);$b=DB::one('SELECT available FROM pe_budgets WHERE bucket=? FOR UPDATE',[$bucket]);$n=(int)($b['available']??0);if($n){DB::run('UPDATE pe_budgets SET available=0 WHERE bucket=?',[$bucket]);DB::run('UPDATE pe_budgets SET available=available+? WHERE bucket=?',[$n,$kind]);}}
}

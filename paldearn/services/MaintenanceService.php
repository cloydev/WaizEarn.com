<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Self-running maintenance. Competition results must pay out when a period ends even where the
 * host has no cron job, so ordinary app traffic triggers this at most once every five minutes
 * (shared lease with bin/worker.php). Each task is idempotent and resumable:
 *  - expire abandoned runs and release their reservations;
 *  - settle every closed weekly period (game/global boards + Piggy teams) and monthly league;
 *  - record each weekly board's first place (≥10 eligible players) for the level-50 route.
 */
final class MaintenanceService {
 public const INTERVAL=300;

 /** Cheap check on the request path; runs the tasks only when due and the lease is free. */
 public static function tick(): void {
  // Run prize delivery before optional maintenance, even when its five-minute timer/lease is busy.
  try{RankingService::settleDue();}catch(\Throwable $e){error_log('Pald priority rankings: '.$e->getMessage());}
  try{
   $last=(int)(DB::one("SELECT v FROM pe_settings WHERE k='maintenance_tick'")['v']??0);
   if(time()-$last<self::INTERVAL)return;
   DB::run("INSERT INTO pe_settings(k,v) VALUES('maintenance_tick',?) ON DUPLICATE KEY UPDATE v=VALUES(v)",[(string)time()]);
   self::run();
  }catch(\Throwable $e){error_log('Pald maintenance: '.$e->getMessage());}
 }

 /** Runs every task under the shared 'maintenance' lease. Returns a short report. */
 public static function run(): array {
  $owner=DB::id();
  $got=DB::tx(function()use($owner){
   DB::run("INSERT INTO pe_job_leases(name,owner,expires_at) VALUES('maintenance',?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE name=name",[$owner]);
   $row=DB::one("SELECT * FROM pe_job_leases WHERE name='maintenance' FOR UPDATE");
   if(strtotime($row['expires_at'].' UTC')>time())return false;
   DB::run("UPDATE pe_job_leases SET owner=?,expires_at=DATE_ADD(UTC_TIMESTAMP(),INTERVAL 10 MINUTE) WHERE name='maintenance'",[$owner]);
   return true;
  });
  if(!$got)return ['skipped'=>'lease held'];
  $report=['expired'=>0,'settled'=>[]];
  try{
   foreach(DB::all("SELECT id FROM pe_game_runs WHERE status='playing' AND deadline<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 3 MINUTE) LIMIT 500") as $r){
    DB::tx(function()use($r,&$report){$run=DB::one('SELECT status,offer_id FROM pe_game_runs WHERE id=? FOR UPDATE',[$r['id']]);if(($run['status']??'')!=='playing')return;if($run['offer_id'])LedgerService::release($run['offer_id']);DB::run("UPDATE pe_game_runs SET status='expired' WHERE id=?",[$r['id']]);$report['expired']++;});
   }
   $report['bonuses']=BonusService::recover(null,100);
   foreach(DB::all("SELECT id FROM pe_offers o WHERE status='reserved' AND expires_at<UTC_TIMESTAMP() AND NOT EXISTS(SELECT 1 FROM pe_ad_attempts_v2 a WHERE a.offer_id=o.id AND a.status='pending') LIMIT 500") as $o)DB::tx(fn()=>LedgerService::release($o['id']));
   foreach(self::duePeriods() as [$kind,$period]){
    try{$r=RankingService::settle($kind,$period);$report['settled'][]=$kind.':'.$period.(isset($r['already_settled'])?' (already)':'');}
    catch(\Throwable $e){$report['settlement_errors'][$kind.':'.$period]=$e->getMessage();error_log('Pald maintenance ranking '.$kind.':'.$period.': '.$e->getMessage());}
   }
   try{$report['obsidian']=ObsidianService::sweep();}catch(\Throwable $e){$report['obsidian']=['error'=>$e->getMessage()];}
   RaffleService::tick();
   // Key Rooms close every 3 hours; the Piggy Boink team ranking settles each Monday (2026-10-29).
   RoomService::tick();
   try{$report['team_rank']=TeamRankService::settle();}catch(\Throwable $e){$report['team_rank']=['error'=>$e->getMessage()];}
   // Spin Wheel 3-day windows (2026-10-29): draw any live jackpot among the closed window's spinners.
   try{$report['wheel']=WheelService::settle();}catch(\Throwable $e){$report['wheel']=['error'=>$e->getMessage()];}
   // Weekly prize plans that repeat publish next week's prizes one week ahead (2026-10-23).
   try{$report['prize_repeats']=RankPrizeService::renewWeekly();}catch(\Throwable $e){$report['prize_repeats']=['error'=>$e->getMessage()];}
   // The managed-account cleanup (2026-10-23) runs once after the upload, then costs one lookup.
   try{require_once dirname(__DIR__,2).'/shared/managed-cleanup.php';$report['cleanup']=\waizManagedCleanupRun('paldearn',DB::get(),4.0);}catch(\Throwable $e){$report['cleanup']=['error'=>$e->getMessage()];}
   $report['bot']=BotService::flush(30);
  }finally{DB::run("UPDATE pe_job_leases SET expires_at=UTC_TIMESTAMP() WHERE name='maintenance' AND owner=?",[$owner]);}
  return $report;
 }

 /** Closed periods that had ranked play but are not settled yet (oldest first, bounded). */
 public static function duePeriods(): array {
  $due=[];$thisWeek=peWeekMonday();$thisMonth=peNow()->format('Y-m-01');
  foreach(DB::all("SELECT DISTINCT r.week FROM pe_game_runs r LEFT JOIN pe_periods_v2 p ON p.id=CONCAT('weekly:',r.week) WHERE r.week<? AND (p.id IS NULL OR p.state<>'settled') ORDER BY r.week LIMIT 8",[$thisWeek]) as $w)$due[]=['weekly',$w['week']];
  foreach(DB::all("SELECT DISTINCT DATE_FORMAT(r.day,'%Y-%m') m FROM pe_game_runs r LEFT JOIN pe_periods_v2 p ON p.id=CONCAT('monthly:',DATE_FORMAT(r.day,'%Y-%m')) WHERE r.day<? AND (p.id IS NULL OR p.state<>'settled') ORDER BY m LIMIT 3",[$thisMonth]) as $m)$due[]=['monthly',$m['m']];
  foreach(DB::all("SELECT kind,SUBSTRING_INDEX(id,':',-1) period FROM pe_periods_v2 WHERE state<>'settled' AND ends_at<=UTC_TIMESTAMP() ORDER BY ends_at LIMIT 12") as $p)if(!in_array([$p['kind'],$p['period']],$due,true))$due[]=[$p['kind'],$p['period']];
  return $due;
 }
}

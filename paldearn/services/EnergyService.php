<?php
declare(strict_types=1);
namespace PaldEarn;
// V2 energy: server-owned, cap 15, +1 every 30 min, owed refill when an ad confirms at cap.
// Note: `cursor` is a reserved word in MariaDB, so the epoch alias is `cursor_ts`.
final class EnergyService {
 public static function rules(): array {return ArcadeRunService::config()['energy'];}
 public static function project(int $energy,int $cursor,int $now,int $cap=15,int $interval=1800): array {
  $energy=max(0,min($cap,$energy));$cursor=min($now,$cursor);
  if($energy===$cap)return ['energy'=>$cap,'cursor'=>$now];
  $ticks=intdiv(max(0,$now-$cursor),$interval);$energy=min($cap,$energy+$ticks);
  return ['energy'=>$energy,'cursor'=>$energy===$cap?$now:$cursor+$ticks*$interval];
 }
 /** Seconds until the next energy ad may start (3 minutes after the previous energy ad attempt). */
 public static function energyCooldown(int $uid): int {$cool=(int)(ArcadeRunService::config()['ads']['energy_cooldown_seconds']??90);$t=DB::one("SELECT MAX(p.created_at) t FROM pe_ad_attempts_v2 p JOIN pe_arcade_ads a ON a.attempt_id=p.id WHERE a.user_id=? AND a.placement='energy' AND p.status NOT IN ('failed','expired')",[$uid])['t']??null;return $t?max(0,$cool-(time()-strtotime($t.' UTC'))):0;}
 public static function state(int $uid): array {
  return DB::tx(function()use($uid){
   DB::profile($uid,true);$R=self::rules();
   DB::run('INSERT INTO pe_energy_v2(user_id,energy,cursor_at,initialized_at) VALUES(?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE user_id=user_id',[$uid,$R['cap']]);
   $row=DB::one('SELECT energy,owed,UNIX_TIMESTAMP(cursor_at) cursor_ts FROM pe_energy_v2 WHERE user_id=? FOR UPDATE',[$uid]);
   $now=time();$p=self::project((int)$row['energy'],(int)$row['cursor_ts'],$now,$R['cap'],$R['refill_seconds']);
   DB::run('UPDATE pe_energy_v2 SET energy=?,cursor_at=FROM_UNIXTIME(?) WHERE user_id=?',[$p['energy'],$p['cursor'],$uid]);
   $used=(int)DB::one("SELECT COUNT(*) n FROM pe_arcade_ads WHERE user_id=? AND placement='energy' AND grant_day=? AND delivered=1",[$uid,peToday()])['n'];
   $shared=DB::one("SELECT COUNT(DISTINCT COALESCE(pair_id,id)) n,MAX(created_at) last FROM pe_ad_attempts_v2 WHERE user_id=? AND placement NOT IN ('claim','wheel','raffle','room') AND COALESCE(ranking_game,'')='' AND status NOT IN ('failed','expired') AND created_at>=?",[$uid,ProductService::dayStart()]);$pending=(int)DB::one("SELECT COUNT(*) n FROM pe_arcade_ads a JOIN pe_ad_attempts_v2 p ON p.id=a.attempt_id WHERE a.user_id=? AND a.placement='energy' AND p.status='pending'",[$uid])['n'];
   return $R+['energy'=>$p['energy'],'next_in'=>$p['energy']<$R['cap']?max(0,$R['refill_seconds']-($now-$p['cursor'])):0,'server_time'=>$now,'owed'=>(int)$row['owed'],'ads_used'=>$used,'pending_ads'=>$pending,'attempts_used'=>(int)$shared['n'],'attempts_cap'=>(int)(ArcadeRunService::config()['ads']['attempts']??15),'cooldown_in'=>self::energyCooldown($uid),'energy_cooldown_seconds'=>(int)(ArcadeRunService::config()['ads']['energy_cooldown_seconds']??90)];
  });
 }
 public static function spend(int $uid): void {
  DB::tx(function()use($uid){
   $s=self::state($uid);
   if($s['energy']<1)throw new \DomainException('No energy right now. Use free Practice or get energy.');
   // MariaDB evaluates SET left to right: after energy-1, energy+1 is the pre-spend value.
   DB::run('UPDATE pe_energy_v2 SET energy=energy-1,cursor_at=IF(energy+1=?,UTC_TIMESTAMP(),cursor_at) WHERE user_id=?',[$s['cap'],$uid]);
  });
 }
 public static function grant(int $uid): array {
  return DB::tx(function()use($uid){$s=self::state($uid);if($s['energy']<$s['cap'])DB::run('UPDATE pe_energy_v2 SET energy=energy+1 WHERE user_id=?',[$uid]);else DB::run('UPDATE pe_energy_v2 SET owed=1 WHERE user_id=?',[$uid]);return self::state($uid);});
 }
 public static function claim(int $uid): array {
  return DB::tx(function()use($uid){$s=self::state($uid);if(!$s['owed'])return $s;if($s['energy']>=$s['cap'])throw new \DomainException('Your refill is saved. Use an energy first.');DB::run('UPDATE pe_energy_v2 SET energy=energy+1,owed=0 WHERE user_id=?',[$uid]);return self::state($uid);});
 }
}

<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * INVITE GUARD for Pald Earn (owner, 2026-11-13) — the rule is in shared/invite-guard.php.
 *  - every signed-in request records the player's device (pe_device_links; refreshed at most every six hours);
 *  - a referral is judged when the friend would qualify (ReferralService::qualify): a friend on the inviter's phone, a
 *    second account on a phone, or an emulator never qualifies, so it earns the inviter nothing (XP, stars, the 3%
 *    commission, level Irons). pe_referrals.guard keeps the reason ('ok' when it counts). Nothing is banned or announced.
 * Tables: database/migrations/041_invite_guard.sql.
 */
final class InviteGuardService {
 private const TABLE='pe_device_links';

 /** Record this request's device for the signed-in player (cheap when nothing changed). */
 public static function seen(int $uid): void {
  if($uid<=0)return;
  require_once dirname(__DIR__,2).'/shared/invite-guard.php';
  $dev=waizInviteDevice();if(!$dev)return;
  try{
   $q=DB::get()->prepare('SELECT net,last_seen>=NOW()-INTERVAL 6 HOUR fresh FROM pe_device_links WHERE device_key=? AND user_id=?');
   $q->execute([$dev['key'],$uid]);$row=$q->fetch(\PDO::FETCH_ASSOC);
   if($row&&(int)$row['fresh']===1&&($dev['net']===''||$dev['net']===(string)$row['net']))return;
   waizInviteRecord(DB::get(),self::TABLE,'device_key',$uid,$dev);
  }catch(\Throwable $e){error_log('Pald Earn invite guard seen: '.$e->getMessage());}
 }

 /** '' = the referral may qualify, 'wait' = not yet (no device on record for the friend), otherwise why not. Kept on the row. */
 public static function check(array $ref): string {
  $stored=(string)($ref['guard']??'');
  if($stored==='ok')return '';
  if($stored!=='')return $stored;
  require_once dirname(__DIR__,2).'/shared/invite-guard.php';
  try{$v=waizInviteVerdict(DB::get(),self::TABLE,'device_key',(int)$ref['invitee_id'],(int)$ref['inviter_id']);}
  catch(\Throwable $e){error_log('Pald Earn invite guard check: '.$e->getMessage());return 'wait';}
  if($v==='wait')return 'wait';
  try{DB::run('UPDATE pe_referrals SET guard=? WHERE invitee_id=?',[$v===''?'ok':$v,(int)$ref['invitee_id']]);}catch(\Throwable $e){error_log('Pald Earn invite guard store: '.$e->getMessage());}
  return $v;
 }
}

<?php
declare(strict_types=1);
namespace PaldEarn;

/** Welcome eligibility and recovery are based on payment records, never a popup or device flag. */
final class BonusService {
 public const WELCOME_POINTS=5000;

 public static function receipt(int $uid): ?array {
  $r=DB::one("SELECT l.id,l.created_at,COALESCE(SUM(e.delta),0) points FROM pe_ledger l LEFT JOIN pe_entries e ON e.transaction_id=l.id AND e.owner=? AND e.asset='points' WHERE l.business_key=? AND l.user_id=? GROUP BY l.id,l.created_at",['user:'.$uid,'welcome:'.$uid,$uid]);
  return $r&&(int)$r['points']>0?['paid'=>true,'points'=>(int)$r['points'],'receipt_id'=>(int)$r['id'],'at'=>gmdate('Y-m-d\TH:i:s\Z',strtotime($r['created_at'].' UTC'))]:null;
 }

 public static function eligible(int $uid,?array $profile=null): bool {
  $profile??=DB::profile($uid);
  if($profile['status']!=='active'||DB::one('SELECT id FROM pe_ledger WHERE business_key=?',['welcome:'.$uid]))return false;
  if(!empty(DB::one('SELECT is_dummy FROM pe_users WHERE id=?',[$uid])['is_dummy']))return false;
  // Existing/migrated accounts can collect an unpaid gift, but a recorded legacy gift must not pay again.
  return !DB::one("SELECT id FROM pe_log WHERE user_id=? AND points>0 AND (LOWER(REPLACE(type,' ','_')) IN ('welcome','welcome_bonus','new_user_bonus','signup_bonus','sign_up_bonus') OR (LOWER(type)='bonus' AND LOWER(COALESCE(note,'')) LIKE '%welcome%')) LIMIT 1",[$uid]);
 }

 public static function state(int $uid,?array $profile=null): ?array {
  $receipt=self::receipt($uid);
  if($receipt)return strtotime($receipt['at'])>time()-604800?$receipt+['claimable'=>false]:null;
  return self::eligible($uid,$profile)?['points'=>self::WELCOME_POINTS,'claimable'=>true,'paid'=>false]:null;
 }

 public static function offer(int $uid): ?string {
  return DB::tx(function()use($uid){
   $p=DB::profile($uid,true);if(!self::eligible($uid,$p))return null;
   $old=DB::one("SELECT m.offer_id,o.status,o.amount_nano FROM pe_mission_offers_v2 m JOIN pe_offers o ON o.id=m.offer_id WHERE m.user_id=? AND m.kind='welcome' AND m.period='once' FOR UPDATE",[$uid]);
   $cost=self::WELCOME_POINTS*LedgerService::VALUE['points'];
   if($old&&$old['status']==='reserved'&&(int)$old['amount_nano']>=$cost){
    DB::run('UPDATE pe_offers SET expires_at=GREATEST(expires_at,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 7 DAY)) WHERE id=?',[$old['offer_id']]);
    return $old['offer_id'];
   }
   if($old&&$old['status']==='consumed')throw new \DomainException('Your welcome reward needs a payment review. Contact support.');
   if($old&&$old['status']==='reserved')LedgerService::release($old['offer_id']);
   $offer=LedgerService::reservePromotion($uid,'mission:welcome',$cost);
   if(!$offer)return null;
   DB::run("INSERT INTO pe_mission_offers_v2(user_id,kind,period,offer_id) VALUES(?,'welcome','once',?) ON DUPLICATE KEY UPDATE offer_id=VALUES(offer_id)",[$uid,$offer]);
   return $offer;
  });
 }

 public static function grant(int $uid): array {
  return DB::tx(function()use($uid){
   DB::profile($uid,true);$receipt=self::receipt($uid);if($receipt)return $receipt+['already_claimed'=>true];
   $offer=self::offer($uid);
   if(!$offer)throw new \DomainException('This welcome reward is no longer eligible.');
   $r=LedgerService::grant($offer,$uid,'welcome:'.$uid,'welcome',['points'=>self::WELCOME_POINTS]);
   $receipt=self::receipt($uid);if(!$receipt)throw new \LogicException('Welcome payment has no balance entry.');
   return $receipt+$r;
  });
 }

 /** A confirmed welcome watch must finish paying even if the browser never sends welcome.claim. */
 public static function settle(string $attempt): bool {
  $row=DB::one("SELECT user_id FROM pe_reward_claims WHERE attempt_id=? AND action='welcome.claim' AND consumed_at IS NULL",[$attempt]);
  if(!$row)return false;$uid=(int)$row['user_id'];
  return DB::tx(function()use($attempt,$uid){
   DB::profile($uid,true);
   $c=DB::one("SELECT c.consumed_at,a.status FROM pe_reward_claims c JOIN pe_ad_attempts_v2 a ON a.id=c.attempt_id WHERE c.attempt_id=? AND c.user_id=? AND c.action='welcome.claim' FOR UPDATE",[$attempt,$uid]);
   if(!$c||$c['consumed_at']||$c['status']!=='credited')return false;
   $already=self::receipt($uid)!==null;
   $settlement=RewardClaimService::execute($uid,'welcome.claim',['ad_id'=>$attempt],fn()=>self::grant($uid));
   if(empty($settlement['paid']))return false;
   if(!$already)ProductService::notify($uid,'Welcome bonus received',self::WELCOME_POINTS.' Points were credited to your balance.');
   return !$already;
  });
 }

 public static function recover(?int $uid=null,int $limit=100): array {
  $limit=max(1,min(500,$limit));$args=[];$user='';if($uid!==null){$user=' AND c.user_id=?';$args[]=$uid;}
  $rows=DB::all("SELECT c.attempt_id FROM pe_reward_claims c JOIN pe_ad_attempts_v2 a ON a.id=c.attempt_id WHERE c.action='welcome.claim' AND c.consumed_at IS NULL AND a.status='credited'".$user.' ORDER BY c.created_at,c.attempt_id LIMIT '.$limit,$args);
  $out=['checked'=>count($rows),'paid'=>0,'waiting'=>0,'ad_paid'=>0,'ad_waiting'=>0];
  foreach($rows as $r){try{if(self::settle($r['attempt_id']))$out['paid']++;}catch(\DomainException){$out['waiting']++;}}
  $adArgs=$uid===null?[]:[$uid];$adUser=$uid===null?'':' AND a.user_id=?';
  $ads=DB::all("SELECT a.id FROM pe_ad_attempts_v2 a WHERE a.status='credited' AND a.ad_unit=1 AND a.placement IN ('lounge','chest') AND NOT EXISTS(SELECT 1 FROM pe_ledger l WHERE l.business_key=CONCAT('ad:',a.id))".$adUser.' ORDER BY a.created_at,a.id LIMIT '.$limit,$adArgs);
  foreach($ads as $a){try{if(self::repairAd($a['id']))$out['ad_paid']++;else $out['ad_waiting']++;}catch(\DomainException){$out['ad_waiting']++;}}
  return $out;
 }

 public static function repairAd(string $id): bool {
  $owner=DB::one('SELECT user_id FROM pe_ad_attempts_v2 WHERE id=?',[$id]);if(!$owner)return false;
  return DB::tx(function()use($id,$owner){
   $uid=(int)$owner['user_id'];DB::profile($uid,true);
   $a=DB::one('SELECT * FROM pe_ad_attempts_v2 WHERE id=? FOR UPDATE',[$id]);
   // The first half of a paired video carries no Points (the pair pays once): nothing to repair.
   if(!$a||$a['status']!=='credited'||(int)($a['ad_unit']??1)!==1||!in_array($a['placement'],['lounge','chest'],true)||DB::one('SELECT id FROM pe_ledger WHERE business_key=?',['ad:'.$id]))return false;
   if(!DB::one("SELECT fingerprint FROM pe_postbacks_v2 WHERE attempt_id=? AND reward_type='valued' LIMIT 1",[$id]))return false;
   if($a['provider']==='adsgram'&&empty($a['client_completed_at']))return false;
   $old=DB::one('SELECT status FROM pe_offers WHERE id=? FOR UPDATE',[$a['offer_id']]);
   if(($old['status']??'')==='consumed')throw new \DomainException('This ad bonus needs a payment review.');
   BudgetService::allocateAd($id);LedgerService::release($a['offer_id']);
   $offer=LedgerService::reservePromotion($uid,'recovered-ad',25*LedgerService::VALUE['points']+intdiv(25*3*LedgerService::VALUE['points']+99,100));
   LedgerService::grant($offer,$uid,'ad:'.$id,'ad_bonus',['points'=>25],['recovered'=>true]);
   DB::run('UPDATE pe_ad_attempts_v2 SET offer_id=? WHERE id=?',[$offer,$id]);
   RankingService::creditAd($id);
   if($a['chest_id'])ReferralService::commission($uid,25,'ad:'.$id);
   ProductService::notify($uid,'Ad bonus received','Your previously confirmed ad bonus of 25 Points was credited.');
   return true;
  });
 }

 public static function adReceipt(int $uid,string $id): ?array {
  $r=DB::one("SELECT l.id,COALESCE(SUM(e.delta),0) points FROM pe_ledger l LEFT JOIN pe_entries e ON e.transaction_id=l.id AND e.owner=? AND e.asset='points' WHERE l.business_key=? AND l.user_id=? GROUP BY l.id",['user:'.$uid,'ad:'.$id,$uid]);
  return $r&&(int)$r['points']>0?['paid'=>true,'points'=>(int)$r['points'],'receipt_id'=>(int)$r['id']]:null;
 }

 public static function audit(): array {
  return [
   'confirmed_unfinished_welcome'=>(int)DB::one("SELECT COUNT(*) n FROM pe_reward_claims c JOIN pe_ad_attempts_v2 a ON a.id=c.attempt_id WHERE c.action='welcome.claim' AND c.consumed_at IS NULL AND a.status='credited'")['n'],
   'welcome_payments'=>(int)DB::one("SELECT COUNT(*) n FROM pe_ledger WHERE kind='welcome'")['n'],
   'ad_payments'=>(int)DB::one("SELECT COUNT(*) n FROM pe_ledger WHERE kind='ad_bonus'")['n'],
   'credited_ads_without_bonus'=>(int)DB::one("SELECT COUNT(*) n FROM pe_ad_attempts_v2 a WHERE a.status='credited' AND a.ad_unit=1 AND a.placement IN ('lounge','chest') AND NOT EXISTS(SELECT 1 FROM pe_ledger l WHERE l.business_key=CONCAT('ad:',a.id))")['n'],
  ];
 }
}

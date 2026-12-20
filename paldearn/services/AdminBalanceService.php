<?php
declare(strict_types=1);
namespace PaldEarn;

/** All operator wallet changes use the same locked, balanced ledger as the app. */
final class AdminBalanceService {
 public static function adjust(int $uid,string $asset,int $amount,string $actor,string $reason,?string $requestId=null): array {
  if(!isset(LedgerService::VALUE[$asset]))throw new \DomainException('Choose Points, Gold, Blue or Irons.');
  if($uid<1||$amount===0||abs($amount)>1000000000000)throw new \DomainException('Enter a non-zero amount within the supported range.');
  $reason=trim($reason);
  if($reason===''||mb_strlen($reason)>500)throw new \DomainException('Enter a reason of up to 500 characters.');
  if($requestId!==null&&!preg_match('/^[a-f0-9]{32}$/D',$requestId))throw new \DomainException('Invalid balance request.');
  $key='admin-balance:'.($requestId??DB::id());
  return DB::tx(function()use($uid,$asset,$amount,$actor,$reason,$key){
   DB::profile($uid,true);
   $data=['actor'=>$actor,'reason'=>$reason,'amounts'=>[$asset=>$amount]];
   $old=DB::one('SELECT user_id,data_json FROM pe_ledger WHERE business_key=?',[$key]);
   if($old){if((int)$old['user_id']!==$uid||json_decode($old['data_json'],true)!==$data)throw new \DomainException('This balance request was already used for a different change.');return LedgerService::balances($uid);}
   if($amount>0){
    $offer=LedgerService::reservePromotion($uid,'admin_adjustment',$amount*LedgerService::VALUE[$asset]);
    LedgerService::grant($offer,$uid,$key,'admin_adjustment',[$asset=>$amount],$data);
   }else{
    LedgerService::post($key,$uid,'admin_adjustment',[
     ['user:'.$uid,$asset,$amount],['system:issuance',$asset,-$amount]
    ],$data);
   }
   ProductService::audit($actor,'balance_adjust',$reason,['user_id'=>$uid,'asset'=>$asset,'amount'=>$amount,'request'=>$key]);
   return LedgerService::balances($uid);
  });
 }
}

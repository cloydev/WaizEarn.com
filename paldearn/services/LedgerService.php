<?php
declare(strict_types=1);
namespace PaldEarn;
final class LedgerService {
 /** Nano-USD per stored unit. Obsidian (2026-11-12): 1 OBS = 10,000,000 units = US$0.01, so 1 unit = 1 nano-USD (ObsidianService). */
 public const VALUE=['points'=>1000,'iron'=>56000,'gold'=>100,'blue'=>10,'obsidian'=>1];
 public static function balances(int $uid): array {$out=['points'=>0,'iron'=>0,'gold'=>0,'blue'=>0,'obsidian'=>0];foreach(DB::all('SELECT asset,balance FROM pe_accounts WHERE owner=?',['user:'.$uid]) as $r)$out[$r['asset']]=(int)$r['balance'];return $out;}
 /** Balanced within each asset. Called inside the caller's database transaction. */
 public static function post(string $key,int $uid,string $kind,array $entries,array $data=[]): array {
  if(!DB::get()->inTransaction())throw new \LogicException('Ledger writes require a transaction.');
  $old=DB::one('SELECT id,data_json FROM pe_ledger WHERE business_key=?',[$key]);if($old)return json_decode($old['data_json'],true);
  $totals=[];$merged=[];foreach($entries as [$owner,$asset,$delta]){if(!isset(self::VALUE[$asset]))throw new \LogicException('Unknown asset');$totals[$asset]=($totals[$asset]??0)+$delta;$k=$owner.'|'.$asset;$merged[$k]=[$owner,$asset,($merged[$k][2]??0)+$delta];}
  foreach($totals as $sum)if($sum!==0)throw new \LogicException('Unbalanced ledger');ksort($merged);
  foreach($merged as [$owner,$asset,$delta]){DB::run('INSERT INTO pe_accounts(owner,asset,balance) VALUES(?,?,0) ON DUPLICATE KEY UPDATE balance=balance',[$owner,$asset]);$row=DB::one('SELECT balance FROM pe_accounts WHERE owner=? AND asset=? FOR UPDATE',[$owner,$asset]);if(!str_starts_with($owner,'system:')&&(int)$row['balance']+$delta<0)throw new \DomainException('Insufficient balance.');}
  DB::run('INSERT INTO pe_ledger(business_key,user_id,kind,data_json,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$key,$uid,$kind,DB::json($data)]);$tx=(int)DB::get()->lastInsertId();
  foreach($merged as [$owner,$asset,$delta]){DB::run('UPDATE pe_accounts SET balance=balance+? WHERE owner=? AND asset=?',[$delta,$owner,$asset]);DB::run('INSERT INTO pe_entries(transaction_id,owner,asset,delta) VALUES(?,?,?,?)',[$tx,$owner,$asset,$delta]);}return $data;
 }
 public static function reserve(int $uid,string $source,int $nano,string $bucket='activity',int $seconds=604800,bool $allowDeficit=false): ?string {
  if($nano<0)throw new \LogicException('Negative reservation');DB::run('INSERT IGNORE INTO pe_budgets(bucket) VALUES(?)',[$bucket]);$b=DB::one('SELECT * FROM pe_budgets WHERE bucket=? FOR UPDATE',[$bucket]);if(!$allowDeficit&&$bucket!=='activity'&&$nano>0&&(int)$b['available']<$nano)return null;
  DB::run('UPDATE pe_budgets SET available=available-?,reserved=reserved+? WHERE bucket=?',[$nano,$nano,$bucket]);$id=DB::id();DB::run('INSERT INTO pe_offers(id,user_id,source,bucket,amount_nano,expires_at,created_at) VALUES(?,?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND),UTC_TIMESTAMP())',[$id,$uid,$source,$bucket,$nano,$seconds]);return $id;
 }
 /** Operator-backed promotional credits may carry a visible budget deficit; no cash or ad income is invented. */
 public static function reservePromotion(int $uid,string $source,int $nano,int $seconds=604800): string {
  return self::reserve($uid,$source,$nano,'activity',$seconds,true);
 }
 public static function release(string $id): void {$o=DB::one('SELECT * FROM pe_offers WHERE id=? FOR UPDATE',[$id]);if(!$o||$o['status']!=='reserved')return;DB::run('UPDATE pe_budgets SET available=available+?,reserved=reserved-? WHERE bucket=?',[$o['amount_nano'],$o['amount_nano'],$o['bucket']]);DB::run("UPDATE pe_offers SET status='released' WHERE id=?",[$id]);}
 public static function grant(string $id,int $uid,string $key,string $kind,array $amounts,array $data=[]): array {
  $old=DB::one('SELECT data_json FROM pe_ledger WHERE business_key=?',[$key]);if($old)return json_decode($old['data_json'],true);
  $o=DB::one('SELECT * FROM pe_offers WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);if(!$o||$o['status']!=='reserved'||strtotime($o['expires_at'].' UTC')<time())throw new \DomainException('This reward offer expired.');
  $nano=0;$entries=[];foreach($amounts as $asset=>$amount){if($amount<0)throw new \LogicException('Negative reward');$nano+=$amount*self::VALUE[$asset];$entries[]=['system:issuance',$asset,-$amount];$entries[]=['user:'.$uid,$asset,$amount];}
  if($nano>(int)$o['amount_nano']&&(int)$o['valuation_version']===1){$extra=$nano-(int)$o['amount_nano'];DB::run('UPDATE pe_budgets SET available=available-?,reserved=reserved+? WHERE bucket=?',[$extra,$extra,$o['bucket']]);DB::run('UPDATE pe_offers SET amount_nano=?,valuation_version=2 WHERE id=?',[$nano,$id]);$o['amount_nano']=$nano;}
  if($nano>(int)$o['amount_nano'])throw new \LogicException('Reward exceeds reservation');
  DB::run('UPDATE pe_budgets SET reserved=reserved-?,available=available+?,awarded=awarded+? WHERE bucket=?',[$o['amount_nano'],(int)$o['amount_nano']-$nano,$nano,$o['bucket']]);DB::run("UPDATE pe_offers SET status='consumed' WHERE id=?",[$id]);return self::post($key,$uid,$kind,$entries,$data+['amounts'=>$amounts]);
 }
 public static function reward(int $uid,string $key,string $kind,array $amounts,array $data=[]): array {
  $old=DB::one('SELECT data_json FROM pe_ledger WHERE business_key=?',[$key]);if($old)return json_decode($old['data_json'],true);$nano=0;foreach($amounts as $a=>$n)$nano+=$n*self::VALUE[$a];$offer=self::reserve($uid,$kind,$nano);if(!$offer)throw new \DomainException('This reward is temporarily unavailable. Please retry.');return self::grant($offer,$uid,$key,$kind,$amounts,$data);
 }
 public static function deposit(int $nano,string $ref,string $actor,string $reason,string $source='operator'): array {return DB::tx(function()use($nano,$ref,$actor,$reason,$source){if(!in_array($source,['operator','ad_receipt'],true))throw new \DomainException('Choose a cleared funding source.');if($nano<=0||$nano>1000000000000000||mb_strlen($ref)<4||mb_strlen($reason)<5)throw new \DomainException('Enter a valid cleared deposit, reference and reason.');if(DB::one('SELECT id FROM pe_deposits WHERE reference=?',[$ref]))throw new \DomainException('Deposit reference already recorded.');DB::run('INSERT INTO pe_deposits(reference,amount_nano,reason,actor,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP())',[$ref,$nano,$reason,$actor]);DB::run("UPDATE pe_budgets SET available=available+? WHERE bucket='cash'",[$nano]);DB::run('INSERT INTO pe_funding_sources_v2(reference,source,created_at) VALUES(?,?,UTC_TIMESTAMP())',[$ref,$source]);if($source==='ad_receipt'){$rec=(int)(DB::one("SELECT available FROM pe_budgets WHERE bucket='receivable' FOR UPDATE")['available']??0);$settle=min($nano,max(0,$rec));if($settle>0)DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='receivable'",[$settle]);if($nano>$settle)BudgetService::add('operating',$nano-$settle);}else foreach(['operating'=>40,'activity'=>30,'weekly'=>20,'league'=>5,'piggy'=>5] as $b=>$pct)BudgetService::add($b,intdiv($nano,100)*$pct);ProductService::audit($actor,'deposit',$reason,['reference'=>$ref,'nano'=>$nano]);return ['recorded'=>true];});}
 public static function reconcile(): array {return DB::tx(fn()=>self::reconcileSnapshot());}
 private static function reconcileSnapshot(): array {
  $diff=DB::all('SELECT a.owner,a.asset,a.balance,COALESCE(SUM(e.delta),0) ledger FROM pe_accounts a LEFT JOIN pe_entries e ON e.owner=a.owner AND e.asset=a.asset GROUP BY a.owner,a.asset,a.balance HAVING a.balance<>ledger');
  $liability=0;foreach(DB::all("SELECT asset,SUM(balance) n FROM pe_accounts WHERE owner LIKE 'user:%' OR owner LIKE 'hold:%' GROUP BY asset") as $r)$liability+=(int)$r['n']*self::VALUE[$r['asset']];
  $fraction=(int)(DB::one('SELECT COALESCE(SUM(referral_remainder),0) n FROM pe_profiles')['n']??0)*intdiv(self::VALUE['points'],100);
  $budgets=DB::all('SELECT * FROM pe_budgets ORDER BY bucket');$reserved=0;$pools=0;$miningDeficit=0;$cash=0;$receivable=0;foreach($budgets as $b){if($b['bucket']==='cash')$cash=(int)$b['available'];elseif($b['bucket']==='receivable')$receivable=(int)$b['available'];else{$reserved+=(int)$b['reserved'];if($b['bucket']!=='operating'){if((int)$b['available']>0)$pools+=(int)$b['available'];elseif($b['bucket']==='obs-mining')$miningDeficit=-(int)$b['available'];}}}
  // A negative ad-funded mining balance is already represented by the session reservation or player liability above.
  // Do not count it as a positive pool (which would falsely make the system look fully covered).
  return ['cash_nano'=>$cash,'receivable_nano'=>$receivable,'liability_nano'=>$liability+$fraction,'reserved_nano'=>$reserved,'uncommitted_pools_nano'=>$pools,'ad_funding_deficit_nano'=>$miningDeficit,'coverage_nano'=>$cash+$receivable-$liability-$fraction-$reserved-$pools,'ledger_differences'=>$diff,'budgets'=>$budgets];
 }
}

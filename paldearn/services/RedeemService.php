<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Redeem with Blue (operator request, 2026-10-29) — the only spendable balance for payouts is Blue (1 Blue = US$0.01).
 *  Cash   → the existing payout flow (saved GCash / Maya / PayPal / TON destination, quote, Blue hold, Redeem Center).
 *  MLBB   → Diamonds, Weekly Diamond Pass, Starlight; the player enters their MLBB ID and server (no refunds for a wrong ID).
 *  CODM   → Garena Shells voucher delivered to the player's e-mail (price = base + 10 Blue for every 10 Shells).
 *  Roblox → Robux, paid as GCash or mobile load for Google Play / App Store top-up (peso amounts on the PH server).
 * Every item request holds its Blue exactly like a cash withdrawal (pe_withdrawals_v2 + pe_redeem), so approval,
 * decline-with-refund, payment references and receipts are the one existing money path.
 */
final class RedeemService {
 // $1 (100 Blue) is the smallest cash-out (owner, 2026-12-16). A saved catalog gets it from bin/payout-policy.php, never
 // by silently replacing the operator's catalog with these defaults.
 public const CASH_USD=[1,2,3,4,5,10,20,30,50,100,200,500,1000];
 /** The canonical $1 cash option the payout migration adds to a saved catalog. */
 public static function cashOne(): array {return ['id'=>'cash-1','cat'=>'cash','blue'=>100,'usd'=>1,'label'=>'$1','icon'=>'wallet','active'=>true];}
 public static function defaults(): array {
  $cash=[];foreach(self::CASH_USD as $usd)$cash[]=['id'=>'cash-'.$usd,'cat'=>'cash','blue'=>$usd*100,'usd'=>$usd,'label'=>'$'.$usd,'icon'=>'wallet','active'=>true];
  $o=static fn(string $id,string $cat,int $blue,string $label,string $icon,array $extra=[])=>['id'=>$id,'cat'=>$cat,'blue'=>$blue,'label'=>$label,'icon'=>$icon,'active'=>true]+$extra;
  return [
   'categories'=>[
    ['id'=>'cash','name'=>'Cash','icon'=>'wallet','delivery'=>'wallet','active'=>true],
    ['id'=>'mlbb','name'=>'MLBB','icon'=>'mlbb','delivery'=>'mlbb','active'=>true],
    ['id'=>'codm','name'=>'CODM','icon'=>'codm','delivery'=>'email','active'=>true],
    ['id'=>'roblox','name'=>'Roblox','icon'=>'roblox','delivery'=>'wallet_load','active'=>true],
   ],
   'options'=>array_merge($cash,[
    $o('mlbb-5','mlbb',10,'5 Diamonds','mlbb-dias',['qty'=>5]),
    $o('mlbb-11','mlbb',20,'11 Diamonds','mlbb-dias',['qty'=>11]),
    $o('mlbb-22','mlbb',40,'22 Diamonds','mlbb-dias',['qty'=>22]),
    $o('mlbb-56','mlbb',85,'56 Diamonds','mlbb-dias',['qty'=>56]),
    $o('mlbb-112','mlbb',190,'112 Diamonds','mlbb-more-dias',['qty'=>112]),
    $o('mlbb-wdp1','mlbb',200,'Weekly Diamond Pass','mlbb-wdp',['qty'=>1]),
    $o('mlbb-wdp2','mlbb',400,'Weekly Diamond Pass ×2','mlbb-wdp',['qty'=>2]),
    $o('mlbb-wdp4','mlbb',800,'Weekly Diamond Pass ×4','mlbb-wdp',['qty'=>4]),
    $o('mlbb-wdp5','mlbb',1000,'Weekly Diamond Pass ×5','mlbb-wdp',['qty'=>5]),
    $o('mlbb-starlight','mlbb',500,'Starlight Member','mlbb-starlight'),
    $o('mlbb-premium','mlbb',900,'Premium Starlight','mlbb-premium-starlight'),
    // CODM (operator 2026-10-29): each card shows the COD Points the Shells make, with the CP coin (cp.ico).
    $o('codm-10','codm',30,'10 Garena Shells','garena-shells',['qty'=>10,'cp'=>20]),
    $o('codm-20','codm',60,'20 Garena Shells','garena-shells',['qty'=>20,'cp'=>40]),
    $o('codm-50','codm',130,'50 Garena Shells','garena-shells',['qty'=>50,'cp'=>100]),
    $o('codm-100','codm',260,'100 Garena Shells','codm-cp-many',['qty'=>100,'cp'=>208]),
    $o('codm-200','codm',520,'200 Garena Shells','codm-cp-many',['qty'=>200,'cp'=>416]),
    $o('rbx-80','roblox',115,'80 Robux','robux',['qty'=>80,'php'=>70]),
    $o('rbx-500','roblox',570,'500 Robux','robux',['qty'=>500,'php'=>350]),
    $o('rbx-1000','roblox',1100,'1,000 Robux','robux',['qty'=>1000,'php'=>680]),
    $o('rbx-2000','roblox',2200,'2,000 Robux','robux',['qty'=>2000,'php'=>1360]),
   ]),
  ];
 }
 private static ?array $cat=null;
 /** Drop the per-request copy after the saved catalog changes (admin save, payout migration). */
 public static function forget(): void {self::$cat=null;}
 public static function catalog(): array {
  if(self::$cat!==null)return self::$cat;
  $saved=(array)(ProductService::setting('redeem_catalog',[])?:[]);
  try{return self::$cat=self::normalize($saved?:self::defaults());}catch(\DomainException){return self::$cat=self::normalize(self::defaults());}
 }
 public static function normalize(array $c): array {
  $cats=[];foreach((array)($c['categories']??[]) as $x){$id=(string)($x['id']??'');if(!in_array($id,['cash','mlbb','codm','roblox'],true))continue;
   $cats[$id]=['id'=>$id,'name'=>mb_substr(trim((string)($x['name']??$id)),0,24)?:$id,'icon'=>preg_replace('/[^a-z0-9_-]/i','',(string)($x['icon']??$id)),'delivery'=>['cash'=>'wallet','mlbb'=>'mlbb','codm'=>'email','roblox'=>'wallet_load'][$id],'active'=>!empty($x['active'])];}
  foreach(['cash','mlbb','codm','roblox'] as $id)if(!isset($cats[$id]))throw new \DomainException('The catalog needs the '.$id.' category.');
  $opts=[];$ids=[];
  foreach((array)($c['options']??[]) as $i=>$x){
   $id=strtolower(trim((string)($x['id']??'')));$cat=(string)($x['cat']??'');
   if(!preg_match('/^[a-z0-9-]{3,32}$/D',$id)||isset($ids[$id]))throw new \DomainException('Option '.($i+1).': use a unique id of 3–32 letters, digits or dashes.');
   if(!isset($cats[$cat]))throw new \DomainException('Option '.($i+1).': choose a category.');
   $blue=(int)($x['blue']??0);if($blue<1||$blue>200000)throw new \DomainException('Option '.($i+1).': Blue must be 1–200,000.');
   $label=mb_substr(trim((string)($x['label']??'')),0,48);if($label==='')throw new \DomainException('Option '.($i+1).': enter a label.');
   $ids[$id]=true;
   $row=['id'=>$id,'cat'=>$cat,'blue'=>$blue,'label'=>$label,'icon'=>preg_replace('/[^a-z0-9_-]/i','',(string)($x['icon']??'')),'active'=>!empty($x['active']),
    'qty'=>max(0,(int)($x['qty']??0)),'alt'=>mb_substr(trim((string)($x['alt']??'')),0,40),'php'=>max(0,(int)($x['php']??0)),'cp'=>max(0,(int)($x['cp']??0))];
   if($cat==='cash'){$usd=(int)($x['usd']??intdiv($blue,100));if($usd*100!==$blue)throw new \DomainException('Cash option '.$label.': Blue must be 100 × the US$ amount.');$row['usd']=$usd;}
   $opts[]=$row;
  }
  if(!$opts)throw new \DomainException('Add at least one option.');
  return ['categories'=>array_values($cats),'options'=>$opts];
 }
 public static function option(string $id): array {
  foreach(self::catalog()['options'] as $o)if($o['id']===$id)return $o;
  throw new \DomainException('Choose an available reward.');
 }
 /** Blue amounts (micro) a cash payout may use — the published cash options. */
 public static function cashAmounts(): array {
  $c=self::catalog();$on=[];foreach($c['categories'] as $cat)if($cat['id']==='cash'&&!$cat['active'])return [];
  foreach($c['options'] as $o)if($o['cat']==='cash'&&$o['active'])$on[]=$o['blue']*1000000;
  return $on;
 }

 // ---------------------------------------------------------------- details
 private static function mask(string $v,int $keep=2,int $tail=4): string {$l=mb_strlen($v);return $l<=$keep+$tail?str_repeat('•',max(4,$l)):mb_substr($v,0,$keep).'••••'.mb_substr($v,-$tail);}
 /** Validates what the player typed for one delivery type; returns [shown_to_admin, masked, secret details]. */
 public static function details(string $delivery,array $d): array {
  if($delivery==='mlbb'){
   $id=preg_replace('/\s+/','',(string)($d['game_id']??''));$zone=preg_replace('/\s+/','',(string)($d['zone']??''));
   if(!preg_match('/^\d{5,12}$/D',$id))throw new \DomainException('Enter your MLBB ID — 5 to 12 digits (Profile › the number before the brackets).');
   if(!preg_match('/^\d{3,6}$/D',$zone))throw new \DomainException('Enter your server (zone) ID — the 3 to 6 digits in the brackets.');
   if(preg_replace('/\s+/','',(string)($d['confirm_id']??''))!==$id)throw new \DomainException('The MLBB IDs do not match. Type your ID again.');
   if(empty($d['accept']))throw new \DomainException('Confirm that your ID is correct — wrong IDs cannot be refunded.');
   $shown=$id.' ('.$zone.')';return [$shown,$shown,['account'=>$shown,'game_id'=>$id,'zone'=>$zone]];
  }
  if($delivery==='email'){
   $email=strtolower(trim((string)($d['email']??'')));
   if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190)throw new \DomainException('Enter a valid e-mail address. We send your voucher code there.');
   if(strtolower(trim((string)($d['confirm_email']??'')))!==$email)throw new \DomainException('The e-mail addresses do not match.');
   [$user,$host]=explode('@',$email,2);$masked=mb_substr($user,0,2).'•••@'.$host;
   return [$masked,$masked,['account'=>$email,'email'=>$email]];
  }
  if($delivery==='wallet_load'){
   $channel=(string)($d['channel']??'');$number=preg_replace('/[\s-]+/','',(string)($d['number']??''));
   if(!in_array($channel,['gcash','load'],true))throw new \DomainException('Choose GCash or mobile load.');
   if(!preg_match('/^(?:\+63|0)9\d{9}$/D',$number))throw new \DomainException('Enter a Philippine mobile number, such as 09XXXXXXXXX.');
   $network='';if($channel==='load'){$network=(string)($d['network']??'');if(!in_array($network,['Globe/TM','Smart/TNT','DITO'],true))throw new \DomainException('Choose your SIM network.');}
   $name=mb_substr(trim((string)($d['name']??'')),0,120);if($channel==='gcash'&&mb_strlen($name)<2)throw new \DomainException('Enter the GCash account name.');
   $masked=self::mask($number).' · '.($channel==='gcash'?'GCash':'Load '.$network);
   return [$masked,$masked,['account'=>$number,'channel'=>$channel,'network'=>$network,'name'=>$name]];
  }
  throw new \DomainException('Choose a reward.');
 }

 // ---------------------------------------------------------------- request
 public static function request(int $uid,string $optionId,array $d): array {
  $o=self::option($optionId);$cat=null;foreach(self::catalog()['categories'] as $c)if($c['id']===$o['cat'])$cat=$c;
  if(!$o['active']||!$cat||!$cat['active'])throw new \DomainException('This reward is not available right now.');
  if($o['cat']==='cash')throw new \DomainException('Cash uses your saved payout details. Choose an amount in Cash.');
  [$shown,$masked,$secret]=self::details($cat['delivery'],$d);
  $micro=$o['blue']*1000000;$label=self::label($o);
  return DB::tx(function()use($uid,$o,$cat,$shown,$masked,$secret,$micro,$label){
   $p=DB::profile($uid,true);if($p['status']!=='active')throw new \DomainException('This account cannot redeem right now.');
   if(LedgerService::balances($uid)['blue']<$micro)throw new \DomainException('You need '.number_format($o['blue']).' Blue for '.$label.'.');
   WalletService::weeklyRoom($uid,$micro*WalletService::BLUE_MICRO_USD_NANO/1e9);   // Economy v4: the weekly allowance
   $public=DB::id();
   LedgerService::post('redeem:'.$public,$uid,'withdrawal_hold',[['user:'.$uid,'blue',-$micro],['hold:'.$public,'blue',$micro]],['withdrawal'=>$public,'item'=>$o['id']]);
   $fx=ProductService::settlementFx('PHP');$usd=$micro*WalletService::BLUE_MICRO_USD_NANO;
   $minor=$o['php']>0?$o['php']*100:DB::mulDiv($usd,max(1,(int)$fx['rate_million']),10000000000000);
   $method=['mlbb'=>'MLBB','codm'=>'CODM','roblox'=>'Roblox'][$o['cat']];
   $cipher=WalletService::encrypt($secret+['name'=>$label]);
   DB::run("INSERT INTO pe_redeem(user_id,points,pesos,method,acc_name,acc_number,item_label,status,created_at,updated_at) VALUES(?,0,?,?,?,?,?,'pending',UTC_TIMESTAMP(),UTC_TIMESTAMP())",[$uid,DB::minorDecimal($minor),$method,mb_substr($label,0,120),$shown,mb_substr($label,0,160)]);
   $redeem=(int)DB::get()->lastInsertId();
   $item=['option'=>$o['id'],'category'=>$o['cat'],'label'=>$label,'blue'=>$o['blue'],'qty'=>$o['qty'],'alt'=>$o['alt'],'cp'=>$o['cp'],'icon'=>$o['icon'],'php'=>$o['php'],'delivery'=>$cat['delivery'],'channel'=>$secret['channel']??'','network'=>$secret['network']??''];
   DB::run('INSERT INTO pe_withdrawals_v2(public_id,user_id,redeem_id,blue_micro,usd_nano,currency,payout_minor,fx_json,wallet_id,destination_cipher,destination_masked,method,kind,item_json,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',
    [$public,$uid,$redeem,$micro,$usd,'PHP',$minor,DB::json($fx),'',$cipher,$masked,$method,$o['cat'],DB::json($item)]);
   ProductService::notify($uid,'Redeem requested',$label.' is in the review queue.');
   return ['redeem'=>$public,'status'=>'requested','label'=>$label,'balances'=>LedgerService::balances($uid)];
  });
 }
 public static function label(array $o): string {return ['mlbb'=>'MLBB','codm'=>'CODM','roblox'=>'Roblox','cash'=>'Cash'][$o['cat']].' · '.$o['label'];}

 /** What the Redeem page needs in one call. */
 public static function state(int $uid): array {
  $p=DB::profile($uid);
  return ['catalog'=>self::catalog(),'balances'=>LedgerService::balances($uid),'fx'=>ProductService::fx((string)$p['currency']),'php_fx'=>ProductService::settlementFx('PHP'),
   // Pesos only for a player known to be in the Philippines (or who chose PHP) — never for a country not detected yet.
   'ph'=>(($p['country_source']??'geo')!=='default'&&strtoupper((string)$p['country'])==='PH')||strtoupper((string)$p['currency'])==='PHP',
   'held_blue'=>(int)(DB::one("SELECT COALESCE(SUM(blue_micro),0) n FROM pe_withdrawals_v2 WHERE user_id=? AND status NOT IN ('paid','rejected','cancelled','refunded')",[$uid])['n']??0),
   'wallets'=>WalletService::wallets($uid),'methods'=>WalletService::methods(),'selected'=>$p['selected_method'],'wallet_ready'=>strlen((string)$GLOBALS['pald_config']['encryption_key'])>0,
   'history'=>WalletService::history($uid),'money_rules'=>WalletService::rules(),'allowance'=>WalletService::allowanceState($uid)];
 }
 public static function saveCatalog(array $in,string $actor,string $reason): array {
  $next=self::normalize(['categories'=>$in['categories']??self::catalog()['categories'],'options'=>$in['options']??self::catalog()['options']]);
  ProductService::set('redeem_catalog',$next,$actor,$reason);self::$cat=null;return ['saved'=>true,'catalog'=>self::catalog()];
 }
}

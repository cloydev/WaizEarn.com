<?php
declare(strict_types=1);
namespace PaldEarn;
require_once dirname(__DIR__, 2) . '/shared/payout-limits.php';
require_once __DIR__ . '/PayoutRefusal.php';   // also when a test loads this file without the autoloader
final class WalletService {
 /** Recent real withdrawal approvals and payments, using the same records as each player's history. */
 public static function live(): array {
  $item=self::itemColumns()?'w.kind,w.item_json':"'cash' kind,NULL item_json";
  // usd_nano lets a viewer outside the Philippines see each payout in their own money (2026-10-31), never in pesos.
  $rows=DB::all("SELECT w.public_id,w.payout_minor,w.currency,w.usd_nano,w.method,w.status,w.updated_at at,u.username,$item
   FROM pe_withdrawals_v2 w JOIN pe_users u ON u.id=w.user_id WHERE w.status IN ('approved','processing','paid') AND COALESCE(u.is_dummy,0)=0
   UNION ALL SELECT CONCAT('P-',r.id),ROUND(r.pesos*100),'PHP',ROUND(r.pesos*1000000000/60),r.method,'approved',COALESCE(r.updated_at,r.created_at),u.username,'cash',NULL
   FROM pe_redeem r JOIN pe_users u ON u.id=r.user_id WHERE r.status='success' AND COALESCE(u.is_dummy,0)=0
   AND NOT EXISTS(SELECT 1 FROM pe_withdrawals_v2 w WHERE w.redeem_id=r.id) ORDER BY at DESC LIMIT 8");
  foreach($rows as &$row){$row['name']=BotService::mask((string)$row['username']);unset($row['username']);$item=json_decode((string)($row['item_json']??''),true);$row['item']=is_array($item)?['label'=>$item['label']??'','icon'=>$item['icon']??'','category'=>$item['category']??'']:null;unset($row['item_json']);}unset($row);return $rows;
 }
 /** Both native wallet withdrawals and earlier Points payouts, without duplicating their linked rows. */
 public static function history(int $uid): array {
  $item=self::itemColumns()?'kind,item_json':"'cash' kind,NULL item_json";
  $rows=DB::all("SELECT public_id,blue_micro,currency,payout_minor,destination_masked,method,status,reason,payment_ref,created_at,NULL AS legacy_points,$item
   FROM pe_withdrawals_v2 WHERE user_id=?
   UNION ALL
   SELECT CONCAT('P-',r.id),0,'PHP',ROUND(r.pesos*100),
    CASE WHEN CHAR_LENGTH(r.acc_number)>4 THEN CONCAT(LEFT(r.acc_number,2),'******',RIGHT(r.acc_number,2)) ELSE '****' END,
    r.method,CASE r.status WHEN 'success' THEN 'approved' WHEN 'pending' THEN 'requested' WHEN 'declined' THEN 'rejected' ELSE r.status END,
    '',NULL,r.created_at,r.points,'cash',NULL
   FROM pe_redeem r WHERE r.user_id=? AND NOT EXISTS(SELECT 1 FROM pe_withdrawals_v2 w WHERE w.redeem_id=r.id)
   ORDER BY created_at DESC LIMIT 30",[$uid,$uid]);
  foreach($rows as &$row){$item=json_decode((string)($row['item_json']??''),true);$row['item']=is_array($item)?$item:null;unset($row['item_json']);}unset($row);
  return $rows;
 }
 /** Game-item redeem columns (migration 029). A database still waiting for that migration keeps working as cash-only. */
 private static ?bool $itemCols=null;
 private static function itemColumns(): bool {if(self::$itemCols===null){try{self::$itemCols=(bool)DB::one("SHOW COLUMNS FROM pe_withdrawals_v2 LIKE 'item_json'");}catch(\Throwable){self::$itemCols=false;}}return self::$itemCols;}
 /** One source for conversion and payout rules: quotes use these and bootstrap publishes them for the UI and help. */
 const POINTS_TO_GOLD_MILLI=10, BASE_POINTS_PER_IRON=50, GOLD_MILLI_TO_BLUE_MICRO=10, MIN_POINTS=10000, MIN_GOLD_MILLI=1000000, MIN_WITHDRAW_MICRO=100000000, MAX_WITHDRAW_MICRO=\WaizWithdrawalLimits::USD*100000000, BLUE_MICRO_USD_NANO=10, QUOTE_SECONDS=300;
 public static function rules(): array {return ['points_to_gold_milli'=>self::POINTS_TO_GOLD_MILLI,'gold_milli_to_blue_micro'=>self::GOLD_MILLI_TO_BLUE_MICRO,'min_points'=>self::MIN_POINTS,'min_gold_milli'=>self::MIN_GOLD_MILLI,'min_withdraw_micro'=>self::MIN_WITHDRAW_MICRO,'max_withdraw_micro'=>self::maxWithdrawMicro(),'max_withdraw_php'=>\WaizWithdrawalLimits::PHP,'max_withdraw_usd'=>\WaizWithdrawalLimits::USD,'max_legacy_points'=>\WaizWithdrawalLimits::PHP*1000,'fee'=>0,'withdraw_fee_percent'=>self::feeConfig()['percent'],'withdraw_fee_min_php'=>self::feeConfig()['min_php'],'daily_conversion_limit'=>null,'quote_seconds'=>self::QUOTE_SECONDS,'payout_currency'=>'PHP','base_points_per_iron'=>self::BASE_POINTS_PER_IRON,'weekly_allowance'=>self::allowancePublic()];}
 /** Withdrawal fee (owner, 2026-11-30: "specially paldearn add in withdrawal a transaction fee"): a share of each cash
  *  withdrawal (at least min_php pesos) stays with the platform; the player is sent the rest. Admin: Redeem › Withdrawal fee
  *  (scope withdraw_fee). It is fixed in the quote, so the amount shown before Confirm is the amount sent. */
 const FEE_DEFAULT=['percent'=>10.0,'min_php'=>0.0];
 public static function feeConfig(): array {static $c=null;if($c!==null&&PHP_SAPI!=='cli')return $c;try{$raw=ProductService::setting('withdraw_fee',null);}catch(\Throwable){$raw=null;}$raw=is_array($raw)?$raw:[];
  return $c=['percent'=>round(max(0.0,min(50.0,is_numeric($raw['percent']??null)?(float)$raw['percent']:self::FEE_DEFAULT['percent'])),2),'min_php'=>round(max(0.0,min(1000.0,is_numeric($raw['min_php']??null)?(float)$raw['min_php']:self::FEE_DEFAULT['min_php'])),2)];}
 /** The fee on a payout of $minor centavos and what is sent: never the whole payout. */
 public static function feeFor(int $minor): array {$c=self::feeConfig();$fee=(int)ceil(round($minor*$c['percent']/100,6));$fee=max($fee,(int)round($c['min_php']*100));$fee=min($fee,max(0,$minor-1));return ['fee_minor'=>$fee,'net_minor'=>$minor-$fee,'percent'=>$c['percent'],'min_php'=>$c['min_php']];}
 public static function saveFee(array $in,string $actor,string $reason): array {$p=$in['percent']??null;$m=$in['min_php']??0;
  if(!is_numeric($p)||(float)$p<0||(float)$p>50)throw new \DomainException('The fee must be 0–50%.');if(!is_numeric($m)||(float)$m<0||(float)$m>1000)throw new \DomainException('The minimum fee must be PHP 0–1,000.');
  ProductService::set('withdraw_fee',['percent'=>round((float)$p,2),'min_php'=>round((float)$m,2)],$actor,$reason);return ['saved'=>true,'fee'=>['percent'=>round((float)$p,2),'min_php'=>round((float)$m,2)]];}
 /** Economy v4 (owner, 2026-12-08): the weekly allowance (shared/weekly-allowance.php) — every Pald Earn payout of the
  *  Manila week counts together (cash, Blue rewards, legacy points, Obsidian). $usd = what this request sends. Call it
  *  inside the request's transaction, after DB::profile($uid,true) has locked the player. */
 public static function weeklyRoom(int $uid,float $usd): array {
  require_once dirname(__DIR__,2).'/shared/weekly-allowance.php';   // before the call below resolves its functions
  $cur=strtoupper((string)(DB::profile($uid)['currency']??''))==='USD'?'USD':'PHP';
  $a=waizAllowanceFor(DB::get(),'paldearn',$uid,self::allowanceConfig(),waizAllowancePhp(max(0.0,$usd),'USD'),$cur);
  if(!$a['ok'])throw new PayoutRefusal('WEEKLY_LIMIT',$a['message'],self::allowanceView($a));
  return $a;
 }
 /** PaldEarn's weekly allowance (owner, 2026-12-16): ₱120 base for every player — enough for a $2 cash-out without
  *  invitations — plus ₱20 per qualified friend of the last 30 days, at most ₱600 a Manila week. It applies to Pald Earn
  *  only, on Telegram and on the web; shared/weekly-allowance.php keeps the ₱60 default of Learnify and Hearnify.
  *  A saved 'weekly_allowance' row still wins field by field; a missing row or a missing field takes these values. */
 const ALLOWANCE_DEFAULT=['base_php'=>120,'per_friend_php'=>20,'max_php'=>600,'friend_days'=>30];
 public static function allowanceConfig(): array {
  require_once dirname(__DIR__,2).'/shared/weekly-allowance.php';
  try{$raw=ProductService::setting('weekly_allowance',null);}catch(\Throwable){$raw=null;}
  if(is_string($raw))$raw=json_decode($raw,true);
  $c=is_array($raw)?$raw:[];
  foreach(self::ALLOWANCE_DEFAULT as $k=>$v)if(!is_numeric($c[$k]??null))$c[$k]=$v;
  return waizAllowanceNormalize($c);
 }
 /** The allowance as the screens and help show it: the same values every check uses, counted at the platform rate. */
 public static function allowancePublic(): array {
  $c=self::allowanceConfig();
  return $c+['php_per_usd'=>defined('WAIZ_CASH_PHP_PER_USD')?WAIZ_CASH_PHP_PER_USD:60,'timezone'=>'Asia/Manila','resets_at'=>self::allowanceResetsAt()];
 }
 /** Next Monday 00:00 in Manila, when the week's allowance opens again. */
 public static function allowanceResetsAt(?int $now=null): string {
  require_once dirname(__DIR__,2).'/shared/weekly-allowance.php';
  return (new \DateTimeImmutable('@'.(waizAllowanceWeekStart($now)+7*86400)))->setTimezone(new \DateTimeZone('Asia/Manila'))->format(DATE_ATOM);
 }
 /** A verdict of waizAllowanceCheck() for a screen: what is left before and after this request and when it resets. */
 public static function allowanceView(array $a): array {
  if((float)($a['limit_php']??0)<=0)return ['unlimited'=>true,'resets_at'=>self::allowanceResetsAt()];
  $left=(float)($a['left_php']??0);$req=(float)($a['request_php']??0);
  return ['unlimited'=>false,'limit_php'=>(float)$a['limit_php'],'used_php'=>(float)($a['used_php']??0),'left_php'=>$left,'request_php'=>$req,
   'after_php'=>max(0.0,round($left-$req,2)),'friends'=>(int)($a['friends']??0),'per_friend_php'=>(float)($a['per_friend_php']??0),
   'php_per_usd'=>defined('WAIZ_CASH_PHP_PER_USD')?WAIZ_CASH_PHP_PER_USD:60,'resets_at'=>self::allowanceResetsAt()];
 }
 /** This week's allowance for the wallet screen (read only, no lock: the request itself checks again under the lock). */
 public static function allowanceState(int $uid): array {
  try{
   $cfg=self::allowanceConfig();
   if((float)$cfg['base_php']<=0)return self::allowanceView(['limit_php'=>0]);
   $db=DB::get();
   $check=waizAllowanceCheck($cfg,waizAllowanceUsedPhp($db,'paldearn',$uid,waizAllowanceWeekStart()),waizAllowanceFriends($db,'paldearn',$uid,(int)$cfg['friend_days']),0.0);
   return self::allowanceView($check)+['base_php'=>(float)$cfg['base_php'],'max_php'=>(float)$cfg['max_php'],'friend_days'=>(int)$cfg['friend_days']];
  }catch(\Throwable $e){error_log('Pald Earn allowance view: '.$e->getMessage());return ['unavailable'=>true];}   // display only: the request checks again
 }
 /** A confirmation recheck under the lock: what the quote promised must still be what is offered. Changed economics or a
  *  changed destination need a new quote; nothing is held. */
 private static function stillQuotable(int $uid,array $p): void {
  $cash=RedeemService::cashAmounts();
  if(!$cash)throw new PayoutRefusal('CASH_PAUSED','Cash redeem is paused right now. Game rewards stay available.');
  if(!in_array((int)$p['debit'],$cash,true))throw new PayoutRefusal('QUOTE_STALE','This cash amount is no longer offered. Choose an amount again.');
  if(empty(self::methods()[(string)($p['method']??'')]))throw new PayoutRefusal('METHOD_UNAVAILABLE','This payout method is currently unavailable.');
  $w=DB::one('SELECT ciphertext FROM pe_wallets_v2 WHERE id=? AND user_id=?',[(string)($p['wallet_id']??''),$uid]);
  if(!$w||!hash_equals((string)$w['ciphertext'],(string)($p['cipher']??'')))throw new PayoutRefusal('QUOTE_STALE','Your payout destination changed. Review the request again.');
  if(isset($p['gross_minor'],$p['fee_minor'])&&self::feeFor((int)$p['gross_minor'])['fee_minor']!==(int)$p['fee_minor'])throw new PayoutRefusal('QUOTE_STALE','The withdrawal fee changed. Review the request again to see the new amount.');
  // Spent elsewhere since the quote (another tab, a second quote): a coded refusal. LedgerService::post() still checks
  // the locked account row and stays the final guard.
  if(LedgerService::balances($uid)['blue']<(int)$p['debit'])throw new PayoutRefusal('INSUFFICIENT_BALANCE','Insufficient balance.');
 }
 /** Blue is USD-valued; the PHP settlement must also fit the peso ceiling. */
 public static function maxWithdrawMicro(?array $fx=null): int {
  // The start screen reads this: a damaged or missing PHP rate must fall back to the US$ ceiling, never fail the app.
  if($fx===null){try{$fx=ProductService::settlementFx('PHP');}catch(\Throwable){return self::MAX_WITHDRAW_MICRO;}}
  $rate=(int)($fx['rate_million']??0);
  if(empty($fx['usable'])||$rate<=0)return self::MAX_WITHDRAW_MICRO;
  $minor=\WaizWithdrawalLimits::PHP*100;
  if(DB::mulDiv(self::MAX_WITHDRAW_MICRO,$rate,1000000000000)<=$minor)return self::MAX_WITHDRAW_MICRO;
  return DB::mulDiv($minor,1000000000000,$rate);
 }
 public static function key(): string {$key=base64_decode($GLOBALS['pald_config']['encryption_key'],true);if($key===false||strlen($key)!==32)throw new \DomainException('Wallet storage is awaiting secure server configuration.');return $key;}
 public static function encrypt(array $data): string {$nonce=random_bytes(12);$tag='';$cipher=openssl_encrypt(DB::json($data),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$nonce,$tag,'pald-wallet-v1',16);if($cipher===false)throw new \RuntimeException('Encryption failed');return 'v1:'.base64_encode($nonce.$tag.$cipher);}
 public static function decrypt(string $cipher): array {if(str_starts_with($cipher,'method:')&&in_array(substr($cipher,7),['GCash','Maya','PayPal','TON'],true))return ['account'=>substr($cipher,7).' withdrawal','name'=>''];if(!str_starts_with($cipher,'v1:'))throw new \DomainException('Unknown wallet key version.');$raw=base64_decode(substr($cipher,3),true);if(!$raw||strlen($raw)<29)throw new \DomainException('Invalid wallet record.');$plain=openssl_decrypt(substr($raw,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'pald-wallet-v1');if($plain===false)throw new \DomainException('Wallet could not be decrypted.');return json_decode($plain,true,512,JSON_THROW_ON_ERROR);}
 public static function validate(string $method,string $value): string {$v=trim($value);if(in_array($method,['GCash','Maya'],true)){if(!preg_match('/^(?:\+63|0)9\d{9}$/D',$v))throw new \DomainException('Enter a Philippine mobile number, such as 09XXXXXXXXX.');return $v;}
  if($method==='PayPal'){if(!filter_var($v,FILTER_VALIDATE_EMAIL)||strlen($v)>190)throw new \DomainException('Enter your PayPal email address.');return $v;}
  if($method==='TON'){if(preg_match('/^-?[01]:[a-fA-F0-9]{64}$/D',$v))return $v;$raw=base64_decode(strtr($v,'-_','+/'),true);if(!$raw||strlen($raw)!==36||!in_array(ord($raw[0])&0x7f,[0x11,0x51],true)||!in_array(ord($raw[1]),[0,255],true))throw new \DomainException('Enter a valid TON address.');$crc=0;for($i=0;$i<34;$i++){$crc^=ord($raw[$i])<<8;for($j=0;$j<8;$j++)$crc=($crc&0x8000)?(($crc<<1)^0x1021)&0xffff:($crc<<1)&0xffff;}if(substr($raw,34)!==pack('n',$crc))throw new \DomainException('TON address checksum is invalid.');return $v;}
  throw new \DomainException('Choose a supported payout method.');
 }
 public static function methods(): array {return ProductService::setting('payout_methods',['GCash'=>true,'Maya'=>true,'PayPal'=>true,'TON'=>true]);}
 /** A QR wallet (2026-10-22) is the holder name and an uploaded image instead of a typed account (shared/payout-qr.php).
  *  The image is written before the transaction and removed again when the save does not go through. */
 public static function save(int $uid,array $in): array {
  $qrMode=($in['mode']??'')==='qr';$stored=null;
  if($qrMode&&trim((string)($in['qr']??''))!==''){self::qrLib();$stored=\waizPayoutQrStore('paldearn',(string)$in['qr']);}
  try{$out=DB::tx(function()use($uid,$in,$qrMode,$stored){DB::profile($uid,true);$method=(string)($in['method']??'');$v='';
   if($qrMode){if(!in_array($method,['GCash','Maya','PayPal','TON'],true))throw new \DomainException('Choose a supported payout method.');}else $v=self::validate($method,(string)($in['account']??''));
   $name=trim((string)($in['name']??''));if(mb_strlen($name)<2||mb_strlen($name)>120)throw new \DomainException('Enter the account holder name.');
   $id=(string)($in['id']??'');$old=null;if($id){$old=DB::one('SELECT id,qr_path FROM pe_wallets_v2 WHERE id=? AND user_id=?',[$id,$uid]);if(!$old)throw new \DomainException('Saved destination not found.');DB::run('DELETE FROM pe_wallets_v2 WHERE id=? AND user_id=?',[$id,$uid]);}else $id=DB::id();
   if($qrMode){self::qrLib();$path=$stored['path']??(string)($old['qr_path']??'');if(!\waizPayoutQrExists($path))throw new \DomainException('Upload the QR code of your '.$method.' wallet.');$mask=\WAIZ_PAYOUT_QR_LABEL;$cipher=self::encrypt(['account'=>'','name'=>$name,'qr'=>$path]);}
   else{$path=null;$mask=mb_substr($v,0,2).'••••'.mb_substr($v,-4);$cipher=self::encrypt(['account'=>$v,'name'=>$name]);}
   DB::run('INSERT INTO pe_wallets_v2(id,user_id,method,account_name,masked,ciphertext,qr_path,created_at) VALUES(?,?,?,?,?,?,?,UTC_TIMESTAMP())',[$id,$uid,$method,$name,$mask,$cipher,$path]);
   DB::run('UPDATE pe_profiles SET selected_method=? WHERE user_id=?',[$method,$uid]);
   $was=(string)($old['qr_path']??'');return ['id'=>$id,'masked'=>$mask,'mode'=>$qrMode?'qr':'details','released'=>$was!==''&&$was!==$path?$was:''];});}
  catch(\Throwable $e){if($stored){self::qrLib();\waizPayoutQrDiscard($stored['path']);}throw $e;}
  self::qrRelease($out['released']);unset($out['released']);return $out;}
 public static function remove(int $uid,string $id): array {$path=(string)(DB::one('SELECT qr_path FROM pe_wallets_v2 WHERE id=? AND user_id=?',[$id,$uid])['qr_path']??'');$r=DB::tx(function()use($uid,$id){DB::profile($uid,true);DB::run('DELETE FROM pe_wallets_v2 WHERE id=? AND user_id=?',[$id,$uid]);return ['removed'=>true];});self::qrRelease($path);return $r;}
 /** Saved destinations for the wallet screen: a QR wallet carries its image URL, never its file path. */
 public static function wallets(int $uid): array {self::qrLib();$rows=DB::all('SELECT id,method,account_name,masked,qr_path,created_at FROM pe_wallets_v2 WHERE user_id=? ORDER BY created_at DESC LIMIT 30',[$uid]);foreach($rows as &$r){$r['qr']=\waizPayoutQrPublicUrl((string)($r['qr_path']??''));$r['mode']=$r['qr']!==''?'qr':'details';unset($r['qr_path']);}unset($r);return $rows;}
 private static function qrLib(): void {require_once dirname(__DIR__,2).'/shared/payout-qr.php';}
 /** A replaced or removed QR file goes once no wallet and no withdrawal points at it. */
 private static function qrRelease(string $path): void {if($path===''||DB::one('SELECT id FROM pe_withdrawals_v2 WHERE qr_path=? LIMIT 1',[$path])||DB::one('SELECT id FROM pe_wallets_v2 WHERE qr_path=? LIMIT 1',[$path]))return;self::qrLib();\waizPayoutQrDiscard($path);}
 /** Shopoints packs with this period's use and the exact reset moment (Asia/Manila), from the same limit keys the purchase checks. */
 public static function shopState(int $uid): array {$packs=[];foreach($GLOBALS['pald_config']['packs'] as $i=>[$iron,$points,$frequency]){$week=$frequency==='week';$period=$week?peWeekMonday():peToday();$used=(bool)DB::one('SELECT id FROM pe_ledger WHERE business_key=?',['shop:'.$uid.':'.$i.':'.$period]);$reset=$week?peNow()->modify('monday next week')->setTime(0,0):peNow()->modify('tomorrow')->setTime(0,0);$packs[]=['index'=>$i,'iron'=>$iron,'points'=>$points,'frequency'=>$frequency,'used'=>$used,'resets_at'=>$reset->format(DATE_ATOM)];}return ['packs'=>$packs,'base_points_per_iron'=>self::BASE_POINTS_PER_IRON];}
 public static function quote(int $uid,string $kind,array $in): array {return DB::tx(function()use($uid,$kind,$in){DB::profile($uid,true);$data=['version'=>1];
  if($kind==='convert'){$asset=$in['asset']??'';if($asset==='points'){$n=DB::integer($in['amount']??null,self::MIN_POINTS,1000000000000);$data+=['from'=>'points','debit'=>$n,'to'=>'gold','credit'=>$n*self::POINTS_TO_GOLD_MILLI];}elseif($asset==='gold'){$n=DB::integer($in['amount']??null,self::MIN_GOLD_MILLI,1000000000000);$data+=['from'=>'gold','debit'=>$n,'to'=>'blue','credit'=>$n*self::GOLD_MILLI_TO_BLUE_MICRO];}else throw new \DomainException('Choose Points or Gold.');}
  elseif($kind==='shop'){$index=DB::integer($in['pack']??null,0,6);[$iron,$points,$frequency]=$GLOBALS['pald_config']['packs'][$index];$period=$frequency==='week'?peWeekMonday():peToday();$data+=['pack'=>$index,'from'=>'iron','debit'=>$iron,'to'=>'points','credit'=>$points,'limit_key'=>'shop:'.$uid.':'.$index.':'.$period];if(DB::one('SELECT id FROM pe_ledger WHERE business_key=?',[$data['limit_key']]))throw new \DomainException('This pack has already been purchased for this period.');}
  elseif($kind==='withdraw'){$amount=DB::integer($in['amount']??null,0,self::MAX_WITHDRAW_MICRO);if($amount<self::MIN_WITHDRAW_MICRO)throw new PayoutRefusal('BELOW_MINIMUM','The smallest withdrawal is '.number_format(intdiv(self::MIN_WITHDRAW_MICRO,1000000)).' Blue (US$'.number_format(self::MIN_WITHDRAW_MICRO*self::BLUE_MICRO_USD_NANO/1e9,2).').');$cash=RedeemService::cashAmounts();if(!$cash)throw new PayoutRefusal('CASH_PAUSED','Cash redeem is paused right now. Game rewards stay available.');if(!in_array($amount,$cash,true))throw new PayoutRefusal('AMOUNT_UNAVAILABLE','Choose one of the cash amounts.');$wallet=DB::one('SELECT * FROM pe_wallets_v2 WHERE id=? AND user_id=?',[(string)($in['wallet_id']??''),$uid]);if(!$wallet)throw new PayoutRefusal('NO_DESTINATION','Save a payout destination first.');if(empty(self::methods()[$wallet['method']]))throw new PayoutRefusal('METHOD_UNAVAILABLE','This payout method is currently unavailable.');self::key();$fx=ProductService::settlementFx('PHP');if($amount>self::maxWithdrawMicro($fx))throw new PayoutRefusal('ABOVE_MAXIMUM','Maximum withdrawal is PHP 100,000, with Blue capped at USD 2,000.');$usd=$amount*self::BLUE_MICRO_USD_NANO;$gross=DB::mulDiv($usd,(int)$fx['rate_million'],10000000000000);$fee=self::feeFor($gross);if($fee['net_minor']<1)throw new PayoutRefusal('FEE_EXCEEDS','This amount does not cover the withdrawal fee.');$minor=$fee['net_minor'];$usd=DB::mulDiv($usd,$minor,max(1,$gross));$room=self::weeklyRoom($uid,$usd/1e9);$data+=['allowance'=>self::allowanceView($room),'from'=>'blue','debit'=>$amount,'usd_nano'=>$usd,'gross_minor'=>$gross,'fee_minor'=>$fee['fee_minor'],'fee_percent'=>$fee['percent'],'wallet_id'=>$wallet['id'],'method'=>$wallet['method'],'cipher'=>$wallet['ciphertext'],'masked'=>$wallet['masked'],'name'=>$wallet['account_name'],'qr_path'=>$wallet['qr_path']??null,'currency'=>'PHP','payout_minor'=>$minor,'fx'=>$fx,'fees'=>$fee['fee_minor']];}
  else throw new \DomainException('Unknown quote type.');$b=LedgerService::balances($uid);if($b[$data['from']]<$data['debit'])throw $kind==='withdraw'?new PayoutRefusal('INSUFFICIENT_BALANCE','Insufficient balance.'):new \DomainException('Insufficient balance.');$id=DB::id();DB::run('INSERT INTO pe_quotes(id,user_id,kind,payload,expires_at) VALUES(?,?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL ? SECOND))',[$id,$uid,$kind,DB::json($data),self::QUOTE_SECONDS]);$public=$data;unset($public['cipher']);return ['id'=>$id,'kind'=>$kind,'expires_in'=>self::QUOTE_SECONDS,'details'=>$public];});}
 public static function confirm(int $uid,string $id): array {return DB::tx(function()use($uid,$id){DB::profile($uid,true);$q=DB::one('SELECT * FROM pe_quotes WHERE id=? AND user_id=? FOR UPDATE',[$id,$uid]);if(!$q)throw new \DomainException('Quote not found.');if($q['used_at'])return json_decode($q['result_json'],true);if(strtotime($q['expires_at'].' UTC')<time())throw new PayoutRefusal('QUOTE_EXPIRED','Quote expired. Request a new quote.');$p=json_decode($q['payload'],true);$kind=$q['kind'];$result=['quote_id'=>$id,'kind'=>$kind];$owner='user:'.$uid;
  if($kind==='convert'||$kind==='shop'){$key=$kind==='shop'?$p['limit_key']:'convert:'.$id;if(DB::one('SELECT id FROM pe_ledger WHERE business_key=?',[$key]))throw new \DomainException('This offer has already been used.');$entries=[[$owner,$p['from'],-$p['debit']],['system:exchange',$p['from'],$p['debit']],['system:exchange',$p['to'],-$p['credit']],[$owner,$p['to'],$p['credit']]];LedgerService::post($key,$uid,$kind,$entries,$result+['debit'=>$p['debit'],'credit'=>$p['credit'],'from'=>$p['from'],'to'=>$p['to']]);$result+=['credit'=>$p['credit'],'asset'=>$p['to']];}
  elseif($kind==='withdraw'){self::stillQuotable($uid,$p);self::weeklyRoom($uid,(float)$p['usd_nano']/1e9);$public=DB::id();LedgerService::post('withdraw:'.$id,$uid,'withdrawal_hold',[[$owner,'blue',-$p['debit']],['hold:'.$public,'blue',$p['debit']]],['withdrawal'=>$public]);DB::run("INSERT INTO pe_redeem(user_id,points,pesos,method,acc_name,acc_number,qr_path,status,created_at,updated_at) VALUES(?,0,?,?,?,?,?, 'pending',UTC_TIMESTAMP(),UTC_TIMESTAMP())",[$uid,DB::minorDecimal((int)$p['payout_minor']),$p['method'],$p['name'],$p['masked'],$p['qr_path']??null]);$redeem=(int)DB::get()->lastInsertId();DB::run('INSERT INTO pe_withdrawals_v2(public_id,user_id,redeem_id,blue_micro,usd_nano,currency,payout_minor,fx_json,wallet_id,destination_cipher,destination_masked,method,qr_path,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$public,$uid,$redeem,$p['debit'],$p['usd_nano'],$p['currency'],$p['payout_minor'],DB::json($p['fx']+['gross_minor'=>(int)($p['gross_minor']??$p['payout_minor']),'fee_minor'=>(int)($p['fee_minor']??0),'fee_percent'=>$p['fee_percent']??0]),$p['wallet_id'],$p['cipher'],$p['masked'],$p['method'],$p['qr_path']??null]);$result+=['withdrawal'=>$public,'status'=>'requested'];ProductService::notify($uid,'Redeem requested','Your cash redeem is in the review queue.');}
  DB::run('UPDATE pe_quotes SET used_at=UTC_TIMESTAMP(),result_json=? WHERE id=?',[DB::json($result),$id]);return $result;});}
 /** Profile withdrawals snapshot a saved destination when supplied, or the selected method without creating a wallet. */
 public static function operatorWithdrawal(int $uid,int $micro,string $walletId,string $actor,string $method=''): array {
  return DB::tx(function()use($uid,$micro,$walletId,$actor,$method){
   $profile=DB::profile($uid,true);if($profile['status']!=='active')throw new \DomainException('This account cannot withdraw.');
   $micro=DB::integer($micro,1,self::maxWithdrawMicro());
   $wallet=$walletId!==''?DB::one('SELECT * FROM pe_wallets_v2 WHERE id=? AND user_id=?',[$walletId,$uid]):[];
   if($walletId!==''&&!$wallet)throw new \DomainException('Saved destination not found.');
   if($wallet)$method=$wallet['method'];
   if(empty(self::methods()[$method]))throw new \DomainException('Choose an available payout method.');
   if(!$wallet)$wallet=DB::one('SELECT * FROM pe_wallets_v2 WHERE user_id=? AND method=? ORDER BY created_at DESC LIMIT 1',[$uid,$method]);
   $name=$wallet['account_name']??$profile['username'];$mask=$wallet['masked']??($method.' withdrawal');
   $cipher=$wallet['ciphertext']??('method:'.$method);
   $fx=ProductService::settlementFx('PHP');$usd=$micro*self::BLUE_MICRO_USD_NANO;
   $minor=DB::mulDiv($usd,(int)$fx['rate_million'],10000000000000);
   if($minor<1)throw new \DomainException('Enter an amount worth at least one centavo.');
   $public=DB::id();
   LedgerService::post('withdraw:'.$public,$uid,'withdrawal_hold',[['user:'.$uid,'blue',-$micro],['hold:'.$public,'blue',$micro]],['withdrawal'=>$public]);
   DB::run("INSERT INTO pe_redeem(user_id,points,pesos,method,acc_name,acc_number,qr_path,status,created_at,updated_at) VALUES(?,0,?,?,?,?,?,'pending',UTC_TIMESTAMP(),UTC_TIMESTAMP())",[$uid,DB::minorDecimal($minor),$method,$name,$mask,$wallet['qr_path']??null]);
   $redeem=(int)DB::get()->lastInsertId();
   DB::run('INSERT INTO pe_withdrawals_v2(public_id,user_id,redeem_id,blue_micro,usd_nano,currency,payout_minor,fx_json,wallet_id,destination_cipher,destination_masked,method,qr_path,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$public,$uid,$redeem,$micro,$usd,'PHP',$minor,DB::json($fx),$wallet['id']??'',$cipher,$mask,$method,$wallet['qr_path']??null]);
   $id=(int)DB::get()->lastInsertId();
   ProductService::notify($uid,'Redeem requested','Your cash redeem request has been received.');
   self::transition($id,'under_review','','Your withdrawal is being checked.',$actor);
   self::transition($id,'approved','','Your withdrawal is approved and queued for payment.',$actor);
   return ['status'=>'approved','withdrawal'=>$public,'method'=>$method,'redeem_id'=>$redeem];
  });
 }
 public static function transition(int $id,string $next,string $ref,string $reason,string $actor,bool $reconciled=false): array {return DB::tx(function()use($id,$next,$ref,$reason,$actor,$reconciled){$w=DB::one('SELECT * FROM pe_withdrawals_v2 WHERE id=? FOR UPDATE',[$id]);if(!$w)throw new \DomainException('Withdrawal not found.');$allowed=['requested'=>['under_review','rejected','cancelled'],'under_review'=>['approved','rejected'],'approved'=>['processing'],'processing'=>['paid','failed'],'failed'=>['processing','refunded']];if(!in_array($next,$allowed[$w['status']]??[],true))throw new \DomainException('This withdrawal cannot move to that status.');if(mb_strlen($reason)<5)throw new \DomainException('Enter a reason for the audit record.');if($next==='refunded'&&!$reconciled)throw new \DomainException('Confirm external reconciliation ruled out a completed payment before refunding.');if($next==='paid'&&(strlen(trim($ref))<4||in_array(strtolower(trim($ref)),['not yet sent','pending','none','n/a','not paid'],true)))throw new \DomainException('An actual payment reference is required.');if(in_array($next,['rejected','cancelled','refunded'],true))LedgerService::post('withdraw-refund:'.$w['public_id'],(int)$w['user_id'],'withdrawal_refund',[['hold:'.$w['public_id'],'blue',-(int)$w['blue_micro']],['user:'.$w['user_id'],'blue',(int)$w['blue_micro']]],['reason'=>$reason]);
  if($next==='paid'){if(DB::one('SELECT reference FROM pe_payment_references_v2 WHERE reference=?',[$ref]))throw new \DomainException('This payment reference is already linked to a withdrawal.');DB::run('INSERT INTO pe_payment_references_v2(reference,withdrawal_id,created_at) VALUES(?,?,UTC_TIMESTAMP())',[$ref,$id]);LedgerService::post('withdraw-paid:'.$w['public_id'],(int)$w['user_id'],'withdrawal_paid',[['hold:'.$w['public_id'],'blue',-(int)$w['blue_micro']],['system:paid','blue',(int)$w['blue_micro']]],['reference'=>$ref]);DB::run("UPDATE pe_budgets SET available=available-? WHERE bucket='cash'",[$w['usd_nano']]);}
  DB::run('UPDATE pe_withdrawals_v2 SET status=?,payment_ref=COALESCE(?,payment_ref),reason=?,updated_at=UTC_TIMESTAMP() WHERE id=?',[$next,$ref===''?null:$ref,$reason,$id]);$legacy=match($next){'paid'=>'success','rejected','cancelled','refunded'=>'declined',default=>'pending'};DB::run('UPDATE pe_redeem SET status=?,updated_at=UTC_TIMESTAMP() WHERE id=?',[$legacy,$w['redeem_id']]);ProductService::audit($actor,'withdrawal:'.$next,$reason,['id'=>$id,'reference'=>$ref]);$item=json_decode((string)($w['item_json']??''),true);ProductService::notify((int)$w['user_id'],'Redeem '.(['under_review'=>'in review','paid'=>is_array($item)?'delivered':'paid','rejected'=>'declined · Blue returned','cancelled'=>'cancelled · Blue returned','refunded'=>'refunded · Blue returned'][$next]??str_replace('_',' ',$next)),is_array($item)?($item['label']??'').' · '.$reason:$reason);if($next==='approved')BotService::withdrawalApproved($w);if($next==='paid')BotService::withdrawalPaid($w,$ref);return ['status'=>$next];});}
 /**
  * A TON withdrawal an operator approves is sent by the system wallet (owner, 2026-11-13: "the admin approves and the
  * system wallet sends the payout automatically"). In ONE transaction the job is queued and the withdrawal moves to
  * 'processing' holding it, so the sender never sees one without the other. Returns ['ok'=>true,'usdt'=>…,'job'=>id] or
  * ['ok'=>false,'reason'=>…] — then nothing changed and the operator pays it by hand, as before.
  */
 public static function sendOnTon(int $id,string $actor): array {
  try{
   Schema::ensure();   // never inside the transaction below
   return DB::tx(function()use($id,$actor){
    $w=DB::one('SELECT * FROM pe_withdrawals_v2 WHERE id=? FOR UPDATE',[$id]);
    if(!$w)return ['ok'=>false,'reason'=>'Withdrawal not found.'];
    if($w['method']!=='TON')return ['ok'=>false,'reason'=>'Only a TON withdrawal is sent by the system wallet.'];
    if($w['status']!=='approved')return ['ok'=>false,'reason'=>'Only an approved withdrawal can be sent.'];
    if(is_array(json_decode((string)($w['item_json']??''),true)))return ['ok'=>false,'reason'=>'A game reward is delivered by hand.'];
    $address='';try{$address=trim((string)(self::decrypt((string)$w['destination_cipher'])['account']??''));}catch(\Throwable){}
    if($address==='')return ['ok'=>false,'reason'=>'This withdrawal has no typed TON address (a QR code is paid by hand).'];
    $micro=intdiv(max(0,(int)$w['usd_nano']),1000);
    $job=TonJobService::enqueue('paldearn','paldw-'.$id,(string)$w['user_id'],$address,$micro,'PaldEarn payout','approved');
    if(empty($job['ok']))return ['ok'=>false,'reason'=>(string)($job['reason']??'the sender refused it')];
    $jid=(int)$job['job']['id'];
    DB::run('UPDATE pe_withdrawals_v2 SET ton_job_id=? WHERE id=?',[$jid,$id]);
    self::transition($id,'processing','','Sending automatically on TON · job #'.$jid,$actor);
    return ['ok'=>true,'job'=>$jid,'usdt'=>number_format($micro/1e6,2,'.','')];
   });
  }catch(\Throwable $e){error_log('Pald Earn TON send #'.$id.': '.$e->getMessage());return ['ok'=>false,'reason'=>'the system wallet could not take it ('.$e->getMessage().')'];}
 }
 /**
  * Before an operator declines or hand-pays a withdrawal the system wallet holds: a job not sent yet is taken back from
  * the sender; one that may be on its way — or is paid — refuses the action. '' = the operator may go on.
  */
 public static function tonRelease(int $id): string {
  $w=DB::one('SELECT status,ton_job_id FROM pe_withdrawals_v2 WHERE id=?',[$id]);
  if(!$w||empty($w['ton_job_id']))return '';
  $j=DB::one('SELECT status,tx_hash FROM pe_ton_jobs WHERE id=?',[(int)$w['ton_job_id']]);
  if(!$j||in_array($j['status'],['cancelled','failed_confirmed','rejected_before_send'],true))return '';
  if($j['status']==='paid')return 'The system wallet already paid this on TON (transaction '.substr((string)$j['tx_hash'],0,16).'…). It settles as paid by itself.';
  if(in_array($j['status'],['queued','needs_funding'],true)&&TonJobService::cancel('paldearn','paldw-'.$id,'taken back by an operator'))return '';
  return 'The system wallet is sending this payout on TON right now. It settles by itself: paid, or returned if the network refuses it.';
 }
 public static function legacyRequest(int $uid,array $in): array {return DB::tx(function()use($uid,$in){$p=DB::profile($uid,true);$points=DB::integer($in['points']??null,100000,\WaizWithdrawalLimits::PHP*1000);if($points>(int)$p['legacy_points'])throw new \DomainException('Insufficient legacy balance.');$method=(string)($in['method']??'');$account=self::validate($method,(string)($in['account']??''));$name=mb_substr(trim((string)($in['name']??'')),0,120);if(strlen($name)<2)throw new \DomainException('Enter the account holder name.');self::weeklyRoom($uid,$points/1000/60);DB::run('UPDATE pe_users SET points=points-? WHERE id=?',[$points,$uid]);DB::run("INSERT INTO pe_redeem(user_id,points,pesos,method,acc_name,acc_number,status,created_at) VALUES(?,?,?,?,?,?,'pending',UTC_TIMESTAMP())",[$uid,$points,DB::minorDecimal(intdiv($points+5,10)),$method,$name,$account]);return ['id'=>(int)DB::get()->lastInsertId(),'status'=>'pending'];});}
}

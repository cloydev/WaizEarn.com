<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * ONE SYSTEM TON SENDER FOR EVERY APP (owner, 2026-11-13: "withdrawing is only on TON, so it auto-sends the payment to
 * the user — no review"). Another app — Hearnify's Withdraw now — hands a USDT-on-TON payout to the wallet connected in
 * this dashboard as a job (pe_ton_jobs). ObsidianService::walletWork() sends jobs through the SAME single-flight
 * sender as Obsidian: one seqno, one message in flight, every message emulated by the wallet contract before it is
 * broadcast, and paid only when the chain trace shows the exact amount arriving (Ton\TonPayout). The other app reads
 * the job's state back and settles its own records.
 *
 * What guards the system wallet (it holds the system's money):
 *  - jobs come only from server code of a known app (APPS), idempotent per (app, ref);
 *  - at most MAX_JOB_MICRO per payout and APP_DAILY_MICRO per app per day — a job over them is refused and the app
 *    falls back to its manual review;
 *  - right before signing, the app is asked whether it still wants that payout (a rejected or cancelled request is
 *    never sent — stillWanted());
 *  - Test mode builds, signs and emulates only; nothing is broadcast.
 */
final class TonJobService {
 /** Owner, 2026-11-13: "when a user redeems or withdraws to a TON wallet, the admin approves and the system wallet sends it". */
 public const APPS=['hearnify','learnify','paldearn'];
 /** source 'auto' — Hearnify Withdraw now, sent with no review. */
 public const MAX_JOB_MICRO=20000000;     // 20 USDT per payout
 public const APP_DAILY_MICRO=50000000;   // 50 USDT per app per day
 /** source 'approved' — an operator approved this TON payout in the dashboard. Bigger ones are paid by hand. */
 public const APPROVED_MAX_MICRO=100000000;    // 100 USDT per payout
 public const APPROVED_DAILY_MICRO=300000000;  // 300 USDT per app per day
 /** States in which a job may still go out (or is out): the app must not refund or re-pay it. */
 public const ACTIVE=['queued','signing','confirming','uncertain','needs_funding'];

 /** Automatic sending is possible: a payout wallet is connected, set to Live, and chosen as the payer — not "my own wallet"
  *  (2026-11-14). When it is not, no new job is queued and every app keeps the payout for a hand payment. */
 public static function live(): bool {
  return Ton\TonPayout::automatic();
 }

 /**
  * The transaction hash an operator enters, as 64 lowercase hex characters: accepts the hex form, the base64 form
  * Tonkeeper shows, or a Tonviewer / Tonscan link to the transaction. '' when it is none of these.
  */
 public static function txHash(string $in): string {
  $in=trim($in);
  if(preg_match('~/(?:transaction|tx)/([A-Za-z0-9_+/=-]{43,64})~',$in,$m))$in=$m[1];
  if(preg_match('/^[0-9a-fA-F]{64}$/D',$in))return strtolower($in);
  $b=base64_decode(strtr($in,'-_','+/'),true);
  return $b!==false&&strlen($b)===32?bin2hex($b):'';
 }

 private static function ready(): void {
  // The table arrives with migration 042; ensure it here too so a job is never lost to a missing table.
  static $done=false;if($done)return;$done=true;
  Schema::ensure();
 }

 /**
  * Queue one payout. Returns ['ok'=>true,'job'=>…] or ['ok'=>false,'reason'=>…] (the app then keeps its own review).
  * $netMicro = USDT micro-units the recipient receives. $source: 'auto' (no review) or 'approved' (an operator approved it).
  */
 public static function enqueue(string $app,string $ref,string $userRef,string $address,int $netMicro,string $memo='',string $source='auto'): array {
  $source=$source==='approved'?'approved':'auto';
  $max=$source==='approved'?self::APPROVED_MAX_MICRO:self::MAX_JOB_MICRO;
  if(!in_array($app,self::APPS,true))return ['ok'=>false,'reason'=>'unknown app'];
  if(!preg_match('/^[A-Za-z0-9_.:-]{6,64}$/D',$ref))return ['ok'=>false,'reason'=>'bad reference'];
  if($netMicro<=0||$netMicro>$max)return ['ok'=>false,'reason'=>'the amount is above the automatic limit ('.number_format($max/1e6).' USDT) — pay it by hand'];
  if(!self::live())return ['ok'=>false,'reason'=>'automatic sending is not live'];
  // Checksum, network and workchain checked here; TonPayout::prepare() checks them again before signing.
  try{$a=Ton\TonWallet::parseAddress($address);}catch(\Throwable){return ['ok'=>false,'reason'=>'invalid TON address'];}
  $testnet=(Ton\TonPayout::stored()['network']??'mainnet')==='testnet';
  if((bool)($a['testnet']??false)!==$testnet&&!preg_match('/^-?\d+:/',trim($address)))return ['ok'=>false,'reason'=>'address is for the other network'];
  if(!str_starts_with((string)$a['raw'],'0:'))return ['ok'=>false,'reason'=>'only basechain addresses'];
  if($memo!==''&&(strlen($memo)>120||!preg_match('/^[\x20-\x7E]+$/D',$memo)))$memo='';
  self::ready();
  return DB::tx(function()use($app,$ref,$userRef,$address,$netMicro,$memo,$source){
   $have=DB::one('SELECT * FROM pe_ton_jobs WHERE app=? AND ref=? FOR UPDATE',[$app,$ref]);
   // Idempotent: one request never makes two jobs. Only a job that was NEVER sent (dropped, or refused before sending)
   // can be handed over again — it becomes a fresh job with a new message identity.
   if($have&&!in_array($have['status'],['cancelled','rejected_before_send'],true))return ['ok'=>true,'job'=>self::view($have)];
   $cap=$source==='approved'?self::APPROVED_DAILY_MICRO:self::APP_DAILY_MICRO;
   $today=(int)(DB::one("SELECT COALESCE(SUM(net_micro),0) n FROM pe_ton_jobs WHERE app=? AND source=? AND status NOT IN ('cancelled','rejected_before_send') AND created_at>=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)",[$app,$source])['n']??0);
   if($today+$netMicro>$cap)return ['ok'=>false,'reason'=>'today’s automatic limit for this app is used ('.number_format($cap/1e6).' USDT) — pay it by hand'];
   $masked=strlen($address)>12?substr($address,0,6).'…'.substr($address,-4):$address;
   if($have){
    DB::run("UPDATE pe_ton_jobs SET user_ref=?,net_micro=?,address_cipher=?,address_masked=?,memo=?,source=?,status='queued',query_id=?,message_hash=NULL,seqno=NULL,valid_until=NULL,from_jw=NULL,tx_hash=NULL,
             next_try_at=NULL,last_error=?,created_at=UTC_TIMESTAMP(),updated_at=UTC_TIMESTAMP(),paid_at=NULL WHERE id=? AND status=?",
     [mb_substr($userRef,0,64),$netMicro,WalletService::encrypt(['address'=>$address]),mb_substr($masked,0,40),$memo,$source,(string)random_int(1000000000,PHP_INT_MAX),'handed over again (was '.$have['status'].')',$have['id'],$have['status']]);
   }else{
    DB::run("INSERT INTO pe_ton_jobs(app,ref,user_ref,net_micro,address_cipher,address_masked,memo,source,status,query_id,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,'queued',?,UTC_TIMESTAMP(),UTC_TIMESTAMP())",
     [$app,$ref,mb_substr($userRef,0,64),$netMicro,WalletService::encrypt(['address'=>$address]),mb_substr($masked,0,40),$memo,$source,(string)random_int(1000000000,PHP_INT_MAX)]);
   }
   $row=DB::one('SELECT * FROM pe_ton_jobs WHERE app=? AND ref=?',[$app,$ref]);
   return ['ok'=>true,'job'=>self::view($row?:[])];
  });
 }

 /** A job as the app may see it (never the address). */
 public static function view(array $j): array {
  return ['id'=>(int)($j['id']??0),'status'=>(string)($j['status']??''),'source'=>(string)($j['source']??'auto'),'net_micro'=>(int)($j['net_micro']??0),'tx_hash'=>(string)($j['tx_hash']??''),
   'last_error'=>(string)($j['last_error']??''),'paid_at'=>(string)($j['paid_at']??''),'masked'=>(string)($j['address_masked']??'')];
 }

 public static function get(string $app,string $ref): ?array {
  self::ready();
  $j=DB::one('SELECT * FROM pe_ton_jobs WHERE app=? AND ref=?',[$app,$ref]);
  return $j?self::view($j):null;
 }

 /** Withdraw a job that has not been sent (the app rejected or cancelled its request). False when it is already out. */
 public static function cancel(string $app,string $ref,string $why): bool {
  self::ready();
  return DB::run("UPDATE pe_ton_jobs SET status='cancelled',last_error=?,updated_at=UTC_TIMESTAMP() WHERE app=? AND ref=? AND status IN ('queued','needs_funding','rejected_before_send')",
   [mb_substr('cancelled: '.$why,0,250),$app,$ref])->rowCount()>0;
 }

 /** Is a job message on its way (the sender keeps one message in flight across Obsidian and jobs)? */
 public static function inFlight(): bool {
  self::ready();
  return (bool)DB::one("SELECT id FROM pe_ton_jobs WHERE status IN ('signing','confirming','uncertain') AND COALESCE(message_hash,'')<>'' LIMIT 1");
 }

 private static function move(array $j,string $to,array $set=[]): bool {
  $cols='status=?,updated_at=UTC_TIMESTAMP()';$args=[$to];foreach($set as $k=>$v){$cols.=",{$k}=?";$args[]=$v;}$args[]=$j['id'];$args[]=$j['status'];
  return DB::run("UPDATE pe_ton_jobs SET {$cols} WHERE id=? AND status=?",$args)->rowCount()>0;
 }

 /** Confirmations first (called by ObsidianService::walletWork inside its sender lock). */
 public static function confirmInFlight(): int {
  self::ready();$n=0;
  foreach(DB::all("SELECT * FROM pe_ton_jobs WHERE status IN ('signing','confirming','uncertain') AND COALESCE(message_hash,'')<>'' AND valid_until IS NOT NULL AND updated_at<=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 15 SECOND) ORDER BY id LIMIT 10") as $j){
   try{$r=Ton\TonPayout::confirm($j);}catch(\Throwable){continue;}
   $n++;
   if($r['state']==='confirmed')self::move($j,'paid',['tx_hash'=>(string)$r['tx_hash'],'paid_at'=>gmdate('Y-m-d H:i:s'),'last_error'=>null]);
   elseif($r['state']==='failed_confirmed')self::move($j,'failed_confirmed',['tx_hash'=>(string)($r['tx_hash']??''),'last_error'=>mb_substr((string)($r['reason']??''),0,250)]);
   elseif($r['state']==='expired')self::move($j,'rejected_before_send',['last_error'=>'expired before the network processed it — never sent']);
   elseif($r['state']==='mismatch')DB::run('UPDATE pe_ton_jobs SET last_error=? WHERE id=?',['CHECK BY HAND: '.mb_substr((string)$r['reason'],0,200),$j['id']]);
  }
  return $n;
 }

 /**
  * Whether the app still wants this payout sent (asked right before signing): true / false, or null when the app could
  * not be asked (its database is unreachable) — then the job simply waits; a passing outage must never cancel a payout.
  */
 private static function stillWanted(array $j): ?bool {
  try{
   if($j['app']==='hearnify'){
    // Approved AND still handed to this sender (an operator who switched it to a hand payout changed the note).
    require_once dirname(__DIR__,2).'/shared/app-dbs.php';
    $h=\waizHearnifyPdo();if(!$h)return null;
    $uuid=(string)preg_replace('/^hf-/','',(string)$j['ref']);
    $q=$h->prepare("SELECT status,admin_note FROM hf_redemptions WHERE request_uuid=? AND method='TON'");$q->execute([$uuid]);
    $r=$q->fetch(\PDO::FETCH_ASSOC);
    return $r&&(string)$r['status']==='approved'&&str_starts_with((string)$r['admin_note'],'Automatic TON payout');
   }
   if($j['app']==='learnify'){
    // A Learnify redeem stays 'pending' until it is paid; ton_job_id says this sender has it.
    require_once dirname(__DIR__,2).'/shared/app-dbs.php';
    $m=\waizMainPdo();if(!$m)return null;
    $q=$m->prepare("SELECT status,ton_job_id FROM redeem_transactions WHERE id=? AND method='TON'");$q->execute([(int)preg_replace('/^learn-/','',(string)$j['ref'])]);
    $r=$q->fetch(\PDO::FETCH_ASSOC);
    return $r&&strtolower((string)$r['status'])==='pending'&&$r['ton_job_id']!==null&&(int)$r['ton_job_id']!==0;
   }
   if($j['app']==='paldearn'){
    $w=DB::one('SELECT status,method,ton_job_id FROM pe_withdrawals_v2 WHERE id=?',[(int)preg_replace('/^paldw-/','',(string)$j['ref'])]);
    return $w&&$w['status']==='processing'&&$w['method']==='TON'&&(int)$w['ton_job_id']===(int)$j['id'];
   }
  }catch(\Throwable $e){error_log('TonJob stillWanted ('.$j['app'].'): '.$e->getMessage());return null;}
  return false;
 }

 /**
  * Pald Earn's own withdrawals sent by this wallet settle here, in the same database (2026-11-13): paid → the withdrawal
  * is PAID with the transaction hash (its receipts follow); proven never sent → failed, then refunded (the held Blue
  * returns, once); dropped while still processing → failed, for an operator to pay or refund. Idempotent; the sender runs
  * it on every pass.
  */
 public static function settlePald(): int {
  self::ready();$n=0;
  foreach(DB::all("SELECT j.id,j.status,j.tx_hash,j.last_error,j.source,w.id wid FROM pe_ton_jobs j JOIN pe_withdrawals_v2 w ON w.ton_job_id=j.id
                    WHERE j.app='paldearn' AND w.status='processing' AND j.status IN ('paid','failed_confirmed','rejected_before_send','cancelled') ORDER BY j.id LIMIT 20") as $j){
   try{
    // A job an operator paid from their own wallet (source 'manual', 2026-11-14) says so; the receipt is the same.
    if($j['status']==='paid'&&(string)$j['tx_hash']!=='')WalletService::transition((int)$j['wid'],'paid',(string)$j['tx_hash'],
     $j['source']==='manual'?'Paid on TON by the Pald Earn team':'Sent automatically on TON by the system wallet',$j['source']==='manual'?'operator:ton':'system:ton');
    elseif($j['status']==='cancelled')WalletService::transition((int)$j['wid'],'failed','','The automatic TON payout stopped before sending — pay it by hand or refund it','system:ton');
    elseif($j['status']!=='paid'){
     WalletService::transition((int)$j['wid'],'failed','','The TON network did not accept the payout — never sent','system:ton');
     WalletService::transition((int)$j['wid'],'refunded','',mb_substr('Returned: the TON payout was never sent ('.(string)$j['last_error'].')',0,480),'system:ton',true);
    }
    $n++;
   }catch(\Throwable $e){error_log('TON job settle (Pald Earn withdrawal #'.$j['wid'].'): '.$e->getMessage());}
  }
  return $n;
 }

 /**
  * A job left in 'signing' with no message recorded (the process stopped between taking it and recording the message
  * it signed) was never broadcast — broadcast() only ever runs after that record is written. Called inside the sender
  * lock, so no other run is between those two steps: such a job goes back to the queue instead of waiting forever.
  */
 public static function recoverInterrupted(): int {
  self::ready();$n=0;
  foreach(DB::all("SELECT * FROM pe_ton_jobs WHERE status='signing' AND COALESCE(message_hash,'')='' AND updated_at<=DATE_SUB(UTC_TIMESTAMP(),INTERVAL 10 MINUTE) LIMIT 10") as $j)
   if(self::move($j,'queued',['last_error'=>'interrupted before broadcast — never sent; retrying','next_try_at'=>null]))$n++;
  return $n;
 }

 /**
  * Send at most one queued job (called by walletWork when no Obsidian payout went out in this run and nothing is in
  * flight). Returns what happened: 'sent' | 'tested' | 'none' | 'cancelled' | 'rejected' | 'funding' | 'retry' | 'unclear'.
  */
 public static function sendOne(): string {
  self::ready();
  $j=DB::one("SELECT * FROM pe_ton_jobs WHERE status IN ('queued','needs_funding') AND (next_try_at IS NULL OR next_try_at<=UTC_TIMESTAMP()) ORDER BY id LIMIT 1");
  if(!$j)return 'none';
  $wanted=self::stillWanted($j);
  if($wanted===null){DB::run('UPDATE pe_ton_jobs SET next_try_at=?,last_error=? WHERE id=? AND status=?',[gmdate('Y-m-d H:i:s',time()+300),'waiting: the app could not be asked',$j['id'],$j['status']]);return 'retry';}
  if(!$wanted){self::move($j,'cancelled',['last_error'=>'the app no longer wants this payout']);return 'cancelled';}
  try{$dest=(string)(WalletService::decrypt((string)$j['address_cipher'])['address']??'');}catch(\Throwable){$dest='';}
  // An address that cannot be read can never be paid: never sent, so the app returns the amount to its player.
  if($dest===''){self::move($j,'rejected_before_send',['last_error'=>'the destination address could not be read — never sent']);return 'rejected';}
  if(!self::move($j,'signing'))return 'none';$j['status']='signing';
  $policy=['max_request_micro'=>self::MAX_JOB_MICRO];
  try{$r=Ton\TonPayout::prepare($j,$dest,(string)$j['memo'],$policy);}
  catch(\Throwable $e){self::move($j,'queued',['last_error'=>mb_substr('not sent: '.$e->getMessage(),0,250),'next_try_at'=>gmdate('Y-m-d H:i:s',time()+600)]);return 'retry';}
  if($r['state']==='rejected_before_send'){self::move($j,'rejected_before_send',['last_error'=>mb_substr((string)$r['reason'],0,250)]);return 'rejected';}
  if($r['state']==='needs_funding'){self::move($j,'needs_funding',['last_error'=>mb_substr((string)$r['reason'],0,250),'next_try_at'=>gmdate('Y-m-d H:i:s',time()+900)]);return 'funding';}
  if(!$r['live']){self::move($j,'queued',['last_error'=>'test mode: the wallet contract accepted it — not sent','next_try_at'=>gmdate('Y-m-d H:i:s',time()+3600)]);return 'tested';}
  // The message's identity is written BEFORE the broadcast, so a crash or timeout is settled by the chain — never a second
  // send. Not written (the job changed under us) = not broadcast.
  if(DB::run('UPDATE pe_ton_jobs SET message_hash=?,seqno=?,valid_until=?,from_jw=?,attempts=attempts+1,updated_at=UTC_TIMESTAMP() WHERE id=? AND status=?',[$r['hash'],$r['seqno'],$r['valid_until'],$r['from_jw'],$j['id'],'signing'])->rowCount()!==1)return 'none';
  try{Ton\TonPayout::broadcast($r['message']);self::move($j,'confirming');return 'sent';}
  catch(\Throwable $e){self::move($j,'uncertain',['last_error'=>mb_substr('broadcast unclear: '.$e->getMessage(),0,250)]);return 'unclear';}
 }

 /**
  * Operator resolution of a job that cannot settle by itself — after reconciling the wallet's history (2026-11-13):
  *  'paid'   the transfer is on chain: its transaction hash is recorded and the app marks its payout paid;
  *  'failed' reconciliation ruled out any transfer (never sent): the app returns the amount to its player;
  *  'retry'  a job waiting for funds, or one proven never sent, goes back to the queue;
  *  'manual' (2026-11-14, "the system wallet has no balance — the admin pays from his own wallet") a job the system
  *           wallet has NOT sent (queued, or waiting for funds) was paid by the operator from their own wallet: it is
  *           recorded as paid with that transaction's hash (source 'manual'), so the system wallet never sends it, and
  *           the app marks its payout paid as usual.
  * Each is one conditional move from the state the operator saw, so it can never race the sender.
  */
 public static function resolve(array $in,string $actor,string $reason): array {
  self::ready();
  $id=(int)($in['id']??0);$op=(string)($in['op']??'');
  $j=DB::one('SELECT * FROM pe_ton_jobs WHERE id=?',[$id]);if(!$j)throw new \DomainException('Job not found.');
  if($op==='paid'){
   $tx=self::txHash((string)($in['tx_hash']??''));
   if($tx==='')throw new \DomainException('Enter the reconciled transaction hash (64 hex characters, as Tonviewer shows it).');
   if(!in_array($j['status'],['signing','confirming','uncertain'],true))throw new \DomainException('Only a job on its way (signing, confirming or uncertain) can be marked paid.');
   if(!self::move($j,'paid',['tx_hash'=>$tx,'paid_at'=>gmdate('Y-m-d H:i:s'),'last_error'=>mb_substr('marked paid by '.$actor.': '.$reason,0,250)]))throw new \DomainException('The job changed meanwhile — reload and check again.');
  }elseif($op==='manual'){
   $tx=self::txHash((string)($in['tx_hash']??''));
   if($tx==='')throw new \DomainException('Enter the transaction hash of the USDT you sent (64 characters, or the Tonviewer link).');
   if(!in_array($j['status'],['queued','needs_funding'],true))throw new \DomainException($j['status']==='paid'?'This payout is already paid.':'Only a payout the system wallet has not sent (queued, or waiting for funds) can be paid from your own wallet.');
   if(!self::move($j,'paid',['tx_hash'=>$tx,'paid_at'=>gmdate('Y-m-d H:i:s'),'source'=>'manual','last_error'=>mb_substr('paid by hand from the operator wallet ('.$actor.'): '.$reason,0,250)]))throw new \DomainException('The system wallet took this payout meanwhile — reload and check again before paying it.');
  }elseif($op==='failed'){
   if(empty($in['reconciled']))throw new \DomainException('Confirm that reconciliation ruled out a completed transfer.');
   if(!in_array($j['status'],['queued','needs_funding','signing','confirming','uncertain'],true))throw new \DomainException('Only a job that has not settled can be marked never sent.');
   if(!self::move($j,'rejected_before_send',['last_error'=>mb_substr('never sent (reconciled by '.$actor.'): '.$reason,0,250)]))throw new \DomainException('The job changed meanwhile — reload and check again.');
  }elseif($op==='retry'){
   if(!in_array($j['status'],['needs_funding','rejected_before_send'],true))throw new \DomainException('Only a job waiting for funds, or one never sent, can be retried.');
   if(!self::move($j,'queued',['next_try_at'=>null,'last_error'=>mb_substr('retry by '.$actor.': '.$reason,0,250)]))throw new \DomainException('The job changed meanwhile — reload and check again.');
  }else throw new \DomainException('Choose paid, manual, failed or retry.');
  ProductService::audit($actor,'ton_job_'.$op,$reason,['id'=>$id,'app'=>(string)$j['app'],'ref'=>(string)$j['ref']]);
  if($j['app']==='paldearn')self::settlePald();   // the other apps settle in their own code (Hearnify sync, Learnify settle)
  return ['ok'=>true];
 }

 /** The full destination of a job, for an operator paying it by hand from their own wallet. Audited. */
 public static function reveal(int $id,string $actor,string $reason): array {
  self::ready();
  if(mb_strlen(trim($reason))<5)throw new \DomainException('Enter an audit reason.');
  $j=DB::one('SELECT * FROM pe_ton_jobs WHERE id=?',[$id]);if(!$j)throw new \DomainException('Job not found.');
  $address=(string)(WalletService::decrypt((string)$j['address_cipher'])['address']??'');
  ProductService::audit($actor,'ton_job_reveal',$reason,['id'=>$id,'app'=>(string)$j['app'],'ref'=>(string)$j['ref']]);
  return ['id'=>$id,'app'=>(string)$j['app'],'address'=>$address,'memo'=>(string)$j['memo'],'usdt'=>number_format((int)$j['net_micro']/1e6,6,'.',''),'status'=>(string)$j['status']];
 }

 /** The job of one app's payout, by its reference, for the dashboard (Redeem center "pay from my wallet"). */
 public static function byRef(string $app,string $ref): ?array {
  self::ready();
  $j=DB::one('SELECT * FROM pe_ton_jobs WHERE app=? AND ref=?',[$app,$ref]);
  return $j?:null;
 }

 /** For the dashboard: the latest jobs (no addresses). */
 public static function recent(int $limit=30): array {
  self::ready();
  return array_map(static fn($j)=>self::view($j)+['app'=>(string)$j['app'],'ref'=>(string)$j['ref'],'created_at'=>(string)$j['created_at']],
   DB::all('SELECT * FROM pe_ton_jobs ORDER BY id DESC LIMIT '.max(1,min(200,$limit))));
 }
}

<?php
declare(strict_types=1);
namespace PaldEarn;
final class IdentityService {
 private static bool $demoSession=false;
 public static function demoContext(): bool {return self::$demoSession&&self::demoAllowed();}
 /** Dashboard Demo Center actions act like a demo session (test accounts may join draws) — local address + local database only. */
 public static function asLocalDemo(): void {if(self::demoAllowed())self::$demoSession=true;}
 public static function verify(string $raw,?string $token=null,?int $now=null): array {
  $token??=$GLOBALS['pald_config']['bot_token'];
  if(!preg_match('/^[0-9]+:[A-Za-z0-9_-]{30,100}$/D',$token))throw new \RuntimeException('Telegram identity service is not configured.',503);
  if(strlen($raw)>16384)throw new \DomainException('Invalid Telegram launch.');parse_str($raw,$data);$hash=$data['hash']??'';unset($data['hash']);if(!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \DomainException('Open Pald Earn in Telegram.');
  $date=filter_var($data['auth_date']??0,FILTER_VALIDATE_INT);$now??=time();if(!$date||$date<$now-3600||$date>$now+30)throw new \DomainException('Telegram launch expired. Reopen the app.');ksort($data);$lines=[];foreach($data as $k=>$v){if(!is_string($v))throw new \DomainException('Invalid Telegram launch.');$lines[]=$k.'='.$v;}
  $secret=hash_hmac('sha256',$token,'WebAppData',true);if(!hash_equals(hash_hmac('sha256',implode("\n",$lines),$secret),$hash))throw new \DomainException('Telegram identity could not be verified.');$u=json_decode($data['user']??'',true);if(!is_array($u)||!is_int($u['id']??null)||$u['id']<1)throw new \DomainException('Invalid Telegram account.');return ['user'=>$u,'start_param'=>$data['start_param']??''];
 }
 public static function login(string $raw): array {return self::open(self::verify($raw));}
 /** Local demo only: Demo Center plays as the demo player (or a chosen local player) through the same session path, with no Telegram. */
 public static function demo(string $as=''): array {
  if(!self::demoAllowed())throw new \RuntimeException('Not found.',404);$as=trim($as);
  if($as===''||strtolower($as)==='off')return self::open(['user'=>['id'=>777000111,'first_name'=>'Demo','last_name'=>'Player'],'start_param'=>''],true,true);
  $row=preg_match('/^#(\d{1,10})$/D',$as,$m)?DB::one('SELECT tg_id FROM pe_users WHERE id=?',[(int)$m[1]]):(preg_match('/^\d{1,19}$/D',$as)?DB::one('SELECT tg_id FROM pe_users WHERE tg_id=?',[$as]):DB::one('SELECT tg_id FROM pe_users WHERE username=? ORDER BY id LIMIT 1',[ltrim($as,'@')]));
  if(!$row)throw new \DomainException('No local Pald Earn player matches “'.mb_substr($as,0,40).'”.');return self::open(['user'=>['id'=>(int)$row['tg_id']],'start_param'=>''],false,true);}
 public static function demoAllowed(): bool {if(!function_exists('waizLocalDemoRequest'))require_once dirname(__DIR__,2).'/shared/local-demo.php';return waizLocalDemoRequest()&&waizLocalDemoDatabase(DB::get());}
 private static function open(array $verified,bool $rename=true,bool $demo=false): array {return DB::tx(function()use($verified,$rename,$demo){$u=$verified['user'];$name=mb_substr(trim(($u['first_name']??'').' '.($u['last_name']??'')),0,80)?:'Player';$row=DB::one('SELECT id FROM pe_users WHERE tg_id=? FOR UPDATE',[$u['id']]);$fresh=!$row;
  if($fresh){DB::run('INSERT INTO pe_users(tg_id,username,points,total_earned,created_at,last_seen) VALUES(?,?,0,0,UTC_TIMESTAMP(),UTC_TIMESTAMP())',[$u['id'],$name]);$uid=(int)DB::get()->lastInsertId();}else{$uid=(int)$row['id'];if($rename)DB::run('UPDATE pe_users SET username=?,last_seen=UTC_TIMESTAMP() WHERE id=?',[$name,$uid]);else DB::run('UPDATE pe_users SET last_seen=UTC_TIMESTAMP() WHERE id=?',[$uid]);}
  DB::run('INSERT INTO pe_profiles(user_id,ref_code,new_account,created_at) VALUES(?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE user_id=user_id',[$uid,DB::id(),$fresh?1:0]);
  if(!$demo){$photo=trim((string)($u['photo_url']??''));if(strlen($photo)>2048||!filter_var($photo,FILTER_VALIDATE_URL)||strtolower((string)parse_url($photo,PHP_URL_SCHEME))!=='https')$photo='';DB::run('UPDATE pe_profiles SET telegram_photo_url=? WHERE user_id=?',[$photo?:null,$uid]);}
  // Country (CDN header) and language before the first screen (2026-10-31); a failure never blocks the sign-in.
  try{ProductService::initLocale($uid,is_string($u['language_code']??null)?$u['language_code']:'');}catch(\Throwable $e){ErrorLog::record($e,'login:locale','',null,'soft');}
  if($fresh&&preg_match('/^ref_([a-f0-9]{32})$/D',$verified['start_param'],$m)){$inv=DB::one('SELECT user_id FROM pe_profiles WHERE ref_code=?',[$m[1]]);if($inv&&(int)$inv['user_id']!==$uid)DB::run('INSERT IGNORE INTO pe_referrals(invitee_id,inviter_id,created_at) VALUES(?,?,UTC_TIMESTAMP())',[$uid,$inv['user_id']]);}
  InviteGuardService::seen($uid);   // invite guard (2026-11-13): the device of the sign-in, so a new friend is judged from their first open
  // Promoters agent link (startapp=wpa_<code>, 2026-11-19): recorded for the agent in the Promoters database; Pald Earn's own referral is untouched.
  if(!$demo&&stripos((string)$verified['start_param'],'wpa_')!==false){require_once dirname(__DIR__,2).'/shared/promoter-agents.php';\waizAgentTouch('paldearn',(int)$u['id'],(string)$verified['start_param'],(string)($u['first_name']??''));}
  $p=DB::profile($uid);if(!in_array($p['status'],['active','suspended'],true))throw new \DomainException('This account is restricted. Contact support.');
  // Welcome Points are now claimed through the same rewarded-video flow as other rewards.
  $token=bin2hex(random_bytes(32));DB::run('INSERT INTO pe_sessions(token_hash,user_id,expires_at,created_at) VALUES(?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 4 HOUR),UTC_TIMESTAMP())',[hash('sha256',$token),$uid]);if($demo){DB::run('INSERT INTO pe_demo_sessions VALUES(?,?,UTC_TIMESTAMP())',[hash('sha256',$token),$uid]);if($rename)DB::run('INSERT IGNORE INTO pe_competition_exclusions_v2(user_id,reason,actor,created_at) VALUES(?,?,?,UTC_TIMESTAMP())',[$uid,'Local demo account','local-demo']);self::$demoSession=true;}return ['token'=>$token,'expires_in'=>14400,'demo'=>$demo];});}
 /** Apache mod_php (XAMPP) leaves Authorization out of $_SERVER; the request headers still carry it. */
 public static function authorization(): string {$h=(string)($_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'');if($h===''&&function_exists('getallheaders'))foreach((array)getallheaders() as $k=>$v)if(strcasecmp((string)$k,'Authorization')===0){$h=(string)$v;break;}return $h;}
 public static function requireUser(): int {$h=self::authorization();if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$h,$m))throw new \RuntimeException('Authentication required.',401);$s=DB::one("SELECT s.user_id,p.status FROM pe_sessions s JOIN pe_profiles p ON p.user_id=s.user_id WHERE token_hash=? AND expires_at>UTC_TIMESTAMP()",[hash('sha256',$m[1])]);if(!$s||!in_array($s['status'],['active','suspended'],true))throw new \RuntimeException('Session expired. Reopen Pald Earn.',401);if(DB::one('SELECT user_id FROM pe_demo_sessions WHERE token_hash=?',[hash('sha256',$m[1])])){if(!self::demoAllowed())throw new \RuntimeException('Local demo sessions work only on this computer.',403);self::$demoSession=true;}return (int)$s['user_id'];}
}

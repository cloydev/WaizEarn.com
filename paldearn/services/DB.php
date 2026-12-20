<?php
declare(strict_types=1);
namespace PaldEarn;
use PDO;
final class DB {
 private static ?PDO $pdo=null;
 public static function get(): PDO {
  if(self::$pdo)return self::$pdo;$c=$GLOBALS['pald_config'];
  try{$p=new PDO($c['dsn'],$c['user'],$c['pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>3]);
   // charset=utf8mb4 alone inherits the server's default collation. Match the
   // app tables so native parameters and SQL text/date expressions agree too.
   // One round trip for both (every Pald Earn request opens a connection).
   $p->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone='+00:00'");}
  catch(\PDOException $e){error_log('Pald Earn database connection failed (SQLSTATE '.$e->getCode().').');throw new \RuntimeException('Pald Earn cannot connect to its database. Please check the hosting configuration.',503);}
  self::$pdo=$p;
  try{if(!empty($c['auto_migrate']))Schema::ensure($p);return $p;}
  catch(\Throwable $e){self::$pdo=null;error_log('Pald Earn database setup: '.$e->getMessage());throw new \RuntimeException('Pald Earn database setup could not finish. Please check database permissions and try again.',503);}
 }
 public static function run(string $sql,array $args=[]): \PDOStatement {$s=self::get()->prepare($sql);$s->execute($args);return $s;}
 public static function one(string $sql,array $args=[]): array {return self::run($sql,$args)->fetch()?:[];}
 public static function all(string $sql,array $args=[]): array {return self::run($sql,$args)->fetchAll();}
 /** Outermost transaction only (nested calls join it). A deadlock victim (1213) or lock-wait timeout (1205) is rolled back
  *  and the whole unit is run again — up to 3 attempts — so busy moments never surface as a player-facing error. */
 public static function tx(callable $fn): mixed {$db=self::get();if($db->inTransaction())return $fn();
  for($try=1;;$try++){$db->beginTransaction();try{$r=$fn();$db->commit();return $r;}catch(\Throwable $e){if($db->inTransaction())$db->rollBack();
   $code=$e instanceof \PDOException?(int)($e->errorInfo[1]??0):0;
   if($try<3&&($code===1213||$code===1205||($e instanceof \PDOException&&(string)$e->getCode()==='40001'))){usleep(random_int(15000,60000)*$try);continue;}
   throw $e;}}}
 public static function json(mixed $v): string {return json_encode(self::safeJson($v),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);}
 public static function safeJson(mixed $v): mixed {if(is_int($v)&&($v>9007199254740991||$v< -9007199254740991))return (string)$v;if(is_array($v)){foreach($v as $k=>$x)$v[$k]=self::safeJson($x);}return $v;}
 public static function id(): string {return bin2hex(random_bytes(16));}
 public static function mulDiv(int $a,int $b,int $d): int {if($a<0||$b<0||$d<1)throw new \LogicException('Invalid exact division');$q=intdiv($a,$d);$r=$a%$d;$out=0;$rem=0;while($b>0){if($b&1){$out+=$q;$rem+=$r;if($rem>=$d){$rem-=$d;$out++;}}$b=intdiv($b,2);if($b){$q*=2;$r*=2;if($r>=$d){$r-=$d;$q++;}}}return $out;}
 public static function minorDecimal(int $minor): string {if($minor<0)throw new \LogicException('Negative payout amount');return intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);}
 public static function profile(int $uid,bool $lock=false): array {$r=self::one('SELECT p.*,u.username,u.tg_id,u.points legacy_points FROM pe_profiles p JOIN pe_users u ON u.id=p.user_id WHERE p.user_id=?'.($lock?' FOR UPDATE':''),[$uid]);if(!$r)throw new \DomainException('Account not found.');return $r;}
 public static function integer(mixed $v,int $min=0,int $max=PHP_INT_MAX): int {if(!is_int($v)&&!(is_string($v)&&preg_match('/^\d{1,19}$/D',$v)))throw new \DomainException('Enter a whole number.');$digits=ltrim((string)$v,'0')?:'0';$ceiling=(string)PHP_INT_MAX;if(strlen($digits)>strlen($ceiling)||(strlen($digits)===strlen($ceiling)&&strcmp($digits,$ceiling)>0))throw new \DomainException('Amount is too large.');$n=(int)$v;if($n<$min||$n>$max)throw new \DomainException('Amount is outside the allowed range.');return $n;}
 public static function rate(string $key,int $limit): void {$bucket=hash('sha256',$key);$window=intdiv(time(),60);// One atomic upsert (exclusive lock straight away): the old INSERT IGNORE + SELECT … FOR UPDATE deadlocked two parallel requests of one player.
  self::run('INSERT INTO pe_rate_limits_v2(bucket,window_no,hits,updated_at) VALUES(?,?,1,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE hits=IF(window_no=VALUES(window_no),hits+1,1),window_no=VALUES(window_no),updated_at=VALUES(updated_at)',[$bucket,$window]);
  $hits=(int)(self::one('SELECT hits FROM pe_rate_limits_v2 WHERE bucket=?',[$bucket])['hits']??1);if($hits>$limit)throw new \RuntimeException('Please slow down and try again shortly.',429);}
}

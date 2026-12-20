<?php
declare(strict_types=1);
namespace PaldEarn;

/** Ordered, repeatable setup for both a fresh upload and an existing installation. */
final class Schema {
 public const REV=18;
 private static bool $checked=false;
 private static bool $running=false;
 public static function files(): array {$files=glob(dirname(__DIR__).'/database/migrations/*.sql')?:[];sort($files,SORT_STRING);return $files;}
 private static function versions(\PDO $db): array {
  try{return array_map('intval',$db->query('SELECT version FROM pe_migrations')->fetchAll(\PDO::FETCH_COLUMN));}
  catch(\PDOException $e){if((int)($e->errorInfo[1]??0)!==1146)throw $e;return [];}
 }
 public static function pending(\PDO $db): array {$done=self::versions($db);return array_values(array_filter(self::files(),fn($file)=>!in_array((int)basename($file),$done,true)));}
 public static function ensure(?\PDO $db=null): void {
  if(self::$checked||self::$running)return;
  self::$running=true;
  try{
   $db??=DB::get();
   if($db->inTransaction())throw new \LogicException('Database setup must run before transactions.');
   $pending=self::pending($db);$ready=false;
   if(!$pending)$ready=(int)$db->query("SELECT v FROM pe_settings WHERE k='install_rev'")->fetchColumn()>=self::REV;
   if(!$ready)self::apply($db);
   self::$checked=true;
  }finally{self::$running=false;}
 }
 /** Automatic initialization and the CLI runner share a database-scoped lock. */
 public static function apply(\PDO $db,?callable $onApplied=null): void {
  if($db->inTransaction())throw new \LogicException('Database setup must run before transactions.');
  $database=(string)$db->query('SELECT DATABASE()')->fetchColumn();
  $lock='pald_install_'.substr(hash('sha256',$database),0,40);
  $q=$db->prepare('SELECT GET_LOCK(?,15)');$q->execute([$lock]);
  if((int)$q->fetchColumn()!==1)throw new \RuntimeException('Pald Earn is finishing database setup. Please try again shortly.',503);
  try{
   $db->exec('CREATE TABLE IF NOT EXISTS pe_migrations(version INT PRIMARY KEY,applied_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
   foreach(self::pending($db) as $file){
    $source=file_get_contents($file);if($source===false)throw new \RuntimeException('A database setup file is missing.');
    // Repository migrations contain ordinary SQL, without procedures or custom delimiters.
    $source=preg_replace('~^\s*--[^\r\n]*~m','',$source);
    foreach(explode(';',$source) as $sql)if(trim($sql)!=='')$db->exec($sql);
    $q=$db->prepare('INSERT INTO pe_migrations(version,applied_at) VALUES(?,UTC_TIMESTAMP())');$q->execute([(int)basename($file)]);
    if($onApplied)$onApplied(basename($file));
   }
   $ready=(int)$db->query("SELECT v FROM pe_settings WHERE k='install_rev'")->fetchColumn();
   if($ready<self::REV){
    $db->exec("INSERT IGNORE INTO pe_profiles(user_id,ref_code,created_at) SELECT id,LOWER(REPLACE(UUID(),'-','')),UTC_TIMESTAMP() FROM pe_users");
    QuizCatalog::seed($db);
    $q=$db->prepare("INSERT INTO pe_settings(k,v) VALUES('schema_rev',?),('install_rev',?) ON DUPLICATE KEY UPDATE v=VALUES(v)");$q->execute([(string)self::REV,(string)self::REV]);
   }
  }finally{$q=$db->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);}
 }
}

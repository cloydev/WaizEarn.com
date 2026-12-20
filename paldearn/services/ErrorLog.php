<?php
declare(strict_types=1);
namespace PaldEarn;

/**
 * Server failures players only see as "This action could not finish. Retry safely in a moment.", recorded where the
 * operator can read them: dashboard › Pald Earn › Audit › Server health. The host's PHP error log is out of reach on
 * shared hosting, so without this a live-only failure can only be guessed at. The player's screen shows the first 8
 * characters of the request id ("Ref …"), which match a row here. Recording never throws and never runs inside an open
 * transaction (the failed unit has already been rolled back when the API reports it).
 */
final class ErrorLog {
 public static function record(\Throwable $e,string $route='',string $requestId='',?int $uid=null,string $severity='error'): void {
  $where=basename($e->getFile()).':'.$e->getLine();
  // A query fails inside DB.php's generic runner; the line that matters is the caller's.
  if(basename($e->getFile())==='DB.php')foreach($e->getTrace() as $f)if(!empty($f['file'])&&basename($f['file'])!=='DB.php'){$where=basename($f['file']).':'.(int)($f['line']??0).' via '.$where;break;}
  $message=$e->getMessage();
  // "Class … not found" means a file is missing on this server (an upload that did not finish, or a host scanner
  // removed it — 2026-10-20 live lost services/AdService.php): name the file to upload again.
  if(preg_match('/^Class "(PaldEarn\\\\[A-Za-z\\\\]+)" not found/',$message,$m)&&function_exists('peClassFile')&&!is_file(peClassFile($m[1])))
   $message.=' — missing file paldearn/'.self::relative(peClassFile($m[1])).' (upload it again)';
  error_log('Pald '.$severity.' '.$requestId.' '.$route.' '.get_class($e).': '.$message.' @'.$where);
  try{
   if(DB::get()->inTransaction())return;
   $code=$e instanceof \PDOException?(string)($e->errorInfo[1]??$e->getCode()):(string)$e->getCode();
   $kind=substr(strrchr('\\'.get_class($e),'\\'),1);
   DB::run('INSERT INTO pe_errors_v2(request_id,route,user_id,severity,kind,code,message,place,created_at) VALUES(?,?,?,?,?,?,?,?,UTC_TIMESTAMP())',
    [substr($requestId!==''?$requestId:DB::id(),0,32),mb_substr($route,0,48),$uid,$severity,mb_substr($kind,0,60),mb_substr($code,0,24),mb_substr($message,0,500),mb_substr($where,0,120)]);
   if(random_int(1,40)===1)DB::run('DELETE FROM pe_errors_v2 WHERE created_at<DATE_SUB(UTC_TIMESTAMP(),INTERVAL 14 DAY)');
  }catch(\Throwable){}
 }

 /** A path inside paldearn/, with forward slashes. */
 private static function relative(string $file): string {
  return substr(str_replace('\\','/',$file),strlen(str_replace('\\','/',dirname(__DIR__)))+1);
 }

 /**
  * Service classes the code calls (`Name::`) whose files are not on this server — an upload that did not finish, or a
  * file a host scanner removed. Found by reading the code with PHP's own tokenizer (comments and strings are ignored),
  * so no file list has to be kept up to date.
  */
 public static function missingFiles(): array {
  $root=dirname(__DIR__);$classes=[];
  foreach(array_merge(glob($root.'/services/*.php')?:[],glob($root.'/services/*/*.php')?:[],glob($root.'/api/*.php')?:[]) as $f){
   $src=(string)file_get_contents($f);
   // Resolve names the way PHP does: the file's namespace, then its `use` imports (plain and grouped).
   $ns=preg_match('/^\s*namespace\s+([A-Za-z\\\\]+)\s*;/m',$src,$m)?$m[1]:'';$alias=[];
   if(preg_match_all('/^use\s+([A-Za-z\\\\]+)\\\\\{([^}]+)\}\s*;/m',$src,$g,PREG_SET_ORDER))foreach($g as $u)foreach(explode(',',$u[2]) as $part){$p=preg_split('/\s+as\s+/i',trim($part));if($p[0]!=='')$alias[strtolower(trim($p[1]??basename(str_replace('\\','/',$p[0]))))]=$u[1].'\\'.$p[0];}
   if(preg_match_all('/^use\s+([A-Za-z\\\\]+)(?:\s+as\s+([A-Za-z]+))?\s*;/m',$src,$g,PREG_SET_ORDER))foreach($g as $u)$alias[strtolower($u[2]??basename(str_replace('\\','/',$u[1])))]=$u[1];
   $t=token_get_all($src);$n=count($t);
   for($i=0;$i<$n;$i++){
    if(!is_array($t[$i])||!in_array($t[$i][0],[T_STRING,T_NAME_QUALIFIED,T_NAME_FULLY_QUALIFIED],true))continue;
    $j=$i+1;while($j<$n&&is_array($t[$j])&&$t[$j][0]===T_WHITESPACE)$j++;
    if($j>=$n||!is_array($t[$j])||$t[$j][0]!==T_DOUBLE_COLON)continue;
    $name=$t[$i][1];if(in_array(strtolower($name),['self','static','parent'],true))continue;
    if($t[$i][0]===T_NAME_FULLY_QUALIFIED)$fq=substr($name,1);
    else{$head=strtolower(explode('\\',$name)[0]);$fq=isset($alias[$head])?$alias[$head].substr($name,strlen($head)):($ns!==''?$ns.'\\'.$name:$name);}
    if(stripos($fq,'PaldEarn\\')===0)$classes[$fq]=true;
   }
  }
  $missing=[];
  foreach(array_keys($classes) as $fq){$file=peClassFile($fq);if(!is_file($file)&&!class_exists($fq,false))$missing[]=self::relative($file);}
  $missing=array_values(array_unique($missing));sort($missing);return $missing;
 }

 /** Latest recorded failures, newest first. */
 public static function recent(int $limit=40): array {
  try{return DB::all('SELECT id,request_id,route,user_id,severity,kind,code,message,place,created_at FROM pe_errors_v2 ORDER BY id DESC LIMIT '.max(1,min(200,$limit)));}
  catch(\Throwable){return [];}
 }

 /** What the server runs on and whether database setup is complete — the first things to check when the app will not open. */
 public static function health(): array {
  $db=DB::get();$files=Schema::files();$pending=array_map('basename',Schema::pending($db));
  $count=function(string $sql)use($db):int{try{return (int)$db->query($sql)->fetchColumn();}catch(\Throwable){return 0;}};
  return ['php'=>PHP_VERSION,'database'=>(string)$db->query('SELECT VERSION()')->fetchColumn(),'sql_mode'=>(string)$db->query('SELECT @@SESSION.sql_mode')->fetchColumn(),
   'migrations'=>count($files)-count($pending),'migration_files'=>count($files),'pending'=>$pending,
   'install_rev'=>(int)($db->query("SELECT v FROM pe_settings WHERE k='install_rev'")->fetchColumn()?:0),'schema_rev'=>Schema::REV,
   'errors_24h'=>$count("SELECT COUNT(*) FROM pe_errors_v2 WHERE severity='error' AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)"),
   'degraded_24h'=>$count("SELECT COUNT(*) FROM pe_errors_v2 WHERE severity='soft' AND created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)"),
   'missing_files'=>self::missingFiles(),
   'players'=>$count('SELECT COUNT(*) FROM pe_profiles'),'signed_in_24h'=>$count('SELECT COUNT(DISTINCT user_id) FROM pe_sessions WHERE created_at>DATE_SUB(UTC_TIMESTAMP(),INTERVAL 1 DAY)'),
   'checked_at'=>gmdate('c')];
 }
}

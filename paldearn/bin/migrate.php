<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
use PaldEarn\{DB,Schema};
// A dry run must not trigger first-connection initialization.
$GLOBALS['pald_config']['auto_migrate']=false;
$db=DB::get();$dry=in_array('--dry-run',$argv,true);$identity=DB::one('SELECT DATABASE() db')['db'];
$users=$pending=['count'=>0,'points'=>0];
if(DB::one("SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pe_users'"))$users=DB::one('SELECT COUNT(*) count,COALESCE(SUM(points),0) legacy_points FROM pe_users');
if(DB::one("SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pe_redeem'"))$pending=DB::one("SELECT COUNT(*) count,COALESCE(SUM(points),0) points FROM pe_redeem WHERE status='pending'");
echo DB::json(['database'=>$identity,'legacy_users'=>$users,'pending'=>$pending,'mode'=>$dry?'preflight':'apply']).PHP_EOL;
if($dry){foreach(Schema::pending($db) as $file)echo basename($file).' planned'.PHP_EOL;}
else{Schema::apply($db,static fn($file)=>print($file.' applied'.PHP_EOL));echo 'Legacy balances untouched; profiles and quiz catalog ready.'.PHP_EOL;}

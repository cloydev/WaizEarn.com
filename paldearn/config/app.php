<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);
foreach ([$root.'/learnify/protected/config.local.php',$root.'/protected/paldearn-legacy.local.php'] as $f) if(is_file($f)) require_once $f;
// CLI on the hosting server is production too. A browser-supplied Host header
// must never select XAMPP's root account on a deployed site.
$local=getenv('PALD_ENV')==='local'||(getenv('PALD_ENV')!=='production'&&PHP_OS_FAMILY==='Windows'&&is_dir('C:/xampp'));
$config=[
 'dsn'=>getenv('PALD_DB_DSN')?:($local?'mysql:host=127.0.0.1;dbname=paldearn_db;charset=utf8mb4':'mysql:host='.(defined('PE_DB_HOST')?PE_DB_HOST:'localhost').';dbname='.(defined('PE_DB_NAME')?PE_DB_NAME:'u450699559_paldearn').';charset=utf8mb4'),
 'user'=>getenv('PALD_DB_USER')!==false?getenv('PALD_DB_USER'):($local?'root':(defined('PE_DB_USER')?PE_DB_USER:'')),
 'pass'=>getenv('PALD_DB_PASS')!==false?getenv('PALD_DB_PASS'):($local?'':(defined('PE_DB_PASS')?PE_DB_PASS:'')),
 'auto_migrate'=>!$local,
 'bot_token'=>getenv('PALD_BOT_TOKEN')?:(defined('PE_BOT_TOKEN')?PE_BOT_TOKEN:''),
 'bot_username'=>defined('PE_BOT_USERNAME')?PE_BOT_USERNAME:'paldearn_bot',
 'postback_secret'=>getenv('PALD_POSTBACK_SECRET')?:'', 'encryption_key'=>getenv('PALD_ENCRYPTION_KEY')?:'',
 'sdk_url'=>'https://'.'libtl.com/sdk.js', 'ads_enabled'=>getenv('PALD_ADS_ENABLED')===false||getenv('PALD_ADS_ENABLED')==='1', 'zone'=>'11249225', 'timezone'=>'Asia/Manila', 'version'=>1,
 'languages'=>['en'=>'English','fil'=>'Filipino','id'=>'Bahasa Indonesia','th'=>'ไทย','ms'=>'Bahasa Melayu'],
 'currencies'=>['USD','PHP','CAD','IDR','THB','MYR','KHR','VND','SGD','INR','JPY','KRW','CNY','HKD','AED','SAR','TRY','EUR','GBP','AUD'],
 'packs'=>[[100,5000,'day'],[1000,50000,'day'],[4900,250000,'day'],[10000,520000,'day'],[20000,1060000,'day'],[50000,2700000,'week'],[100000,5600000,'week']],
 'games'=>[
  'trace-trail'=>['name'=>'Trace Trail','tag'=>'Follow your own path','accent'=>'mint','metric'=>'checkpoints','threshold'=>40],
  'pop-quiz'=>['name'=>'Pop Quiz','tag'=>'A little more curious','accent'=>'coral','metric'=>'correct answers','threshold'=>5],
  'piano-rush'=>['name'=>'Piano Rush','tag'=>'Find your rhythm','accent'=>'violet','metric'=>'rhythm score','threshold'=>36],
  'pair-peek'=>['name'=>'Pair Peek','tag'=>'A moment of memory','accent'=>'sage','metric'=>'matched pairs','threshold'=>4],
  'hue-hunt'=>['name'=>'Hue Hunt','tag'=>'Spot the subtle difference','accent'=>'rose','metric'=>'correct grids','threshold'=>5],
  'stack-snap'=>['name'=>'Stack Snap','tag'=>'One perfectly timed tap','accent'=>'peach','metric'=>'overlap units','threshold'=>8],
  'orbit-tap'=>['name'=>'Orbit Tap','tag'=>'Get into your orbit','accent'=>'lilac','metric'=>'hit score','threshold'=>12],
  'slide-path'=>['name'=>'Slide Path','tag'=>'Make a connection','accent'=>'aqua','metric'=>'solved paths','threshold'=>1],
 ],
 'game_rules'=>require __DIR__.'/games.php',
];
$private=$root.'/protected/paldearn.local.php';
if(is_file($private)) $config=array_replace($config,(array)require $private);
// This protected, server-only file travels with the prepared hosting upload.
// The local XAMPP installation deliberately keeps its separate database.
$hosting=__DIR__.'/hosting.private.php';
if(!$local&&is_file($hosting)){
 foreach((array)require $hosting as $key=>$value){
  // Always select the requested database. Existing deployment keys take
  // precedence over bundled fallback secrets, so encrypted wallets stay readable.
  if(in_array($key,['dsn','user','pass','auto_migrate'],true)||!isset($config[$key])||$config[$key]==='')$config[$key]=$value;
 }
}
// Explicit server environment settings have final priority, including empty passwords.
foreach(['dsn'=>'PALD_DB_DSN','user'=>'PALD_DB_USER','pass'=>'PALD_DB_PASS','bot_token'=>'PALD_BOT_TOKEN','encryption_key'=>'PALD_ENCRYPTION_KEY','postback_secret'=>'PALD_POSTBACK_SECRET'] as $key=>$name){$value=getenv($name);if($value!==false)$config[$key]=$value;}
if(getenv('PALD_AUTO_MIGRATE')!==false)$config['auto_migrate']=getenv('PALD_AUTO_MIGRATE')==='1';
return $config;

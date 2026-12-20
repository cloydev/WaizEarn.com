<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/bootstrap.php';
\PaldEarn\Schema::ensure();
$out=['before'=>\PaldEarn\BonusService::audit()];
if(in_array('--apply',$argv,true))$out['recovered']=\PaldEarn\BonusService::recover(null,500);
$out['after']=\PaldEarn\BonusService::audit();
echo \PaldEarn\DB::json($out).PHP_EOL;

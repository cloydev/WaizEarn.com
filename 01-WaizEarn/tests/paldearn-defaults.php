<?php
// Run from a disposable copy of the WaizEarn root. CLI only. No database or network.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
foreach (['shared/weekly-allowance.php', 'paldearn/services/WalletService.php','paldearn/services/DB.php','paldearn/services/RedeemService.php'] as $f) require_once getcwd().'/'.$f;
use PaldEarn\WalletService as W;
use PaldEarn\RedeemService as R;
use PaldEarn\DB;
if (class_exists('PaldEarn\ProductService',false)) throw new RuntimeException('Run in a fresh CLI process without bootstrap.');
$cfg = waizAllowanceDefaults();
$opts = array_column(array_filter(R::defaults()['options'],fn($o)=>$o['cat']==='cash' && $o['active']), 'blue');
echo 'PHP CLI '.PHP_VERSION.' | Defaults only | minimum micro-Blue '.W::MIN_WITHDRAW_MICRO.PHP_EOL;
echo 'USD,qualified_friends,used_PHP,listed,minimum_ok,gross_PHP,fee_PHP,net_PHP,weekly_ok,meets_these_three_checks'.PHP_EOL;
foreach ([[1,0,0],[2,0,0],[2,2,0],[2,3,0],[1,0,10],[1,0,60]] as [$dollars,$friends,$used]) {
    $blue = $dollars*100;
    $micro = $blue*1000000;
    $listed = in_array($blue,$opts,true);
    $minOk = $micro >= W::MIN_WITHDRAW_MICRO;
    $nano = $micro*W::BLUE_MICRO_USD_NANO;
    $gross = DB::mulDiv($nano,60000000,10000000000000);
    $fee = W::feeFor($gross);
    $netNano = DB::mulDiv($nano,$fee['net_minor'],max(1,$gross));
    $check = waizAllowanceCheck($cfg,$used,$friends,waizAllowancePhp($netNano/1e9,'USD'));
    echo implode(',', [$dollars,$friends,$used,(int)$listed,(int)$minOk,$gross/100,$fee['fee_minor']/100,$fee['net_minor']/100,(int)$check['ok'],(int)($listed && $minOk && $check['ok'])]).PHP_EOL;
}

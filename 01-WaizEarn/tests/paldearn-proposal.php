<?php
// Run from a disposable copy of the WaizEarn root. CLI only. No database or network.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
foreach (['shared/weekly-allowance.php', 'paldearn/services/WalletService.php','paldearn/services/DB.php','paldearn/services/RedeemService.php'] as $f) require_once getcwd().'/'.$f;
use PaldEarn\WalletService as W;
use PaldEarn\RedeemService as R;
use PaldEarn\DB;
if (class_exists('PaldEarn\ProductService',false)) throw new RuntimeException('Run in a fresh CLI process without bootstrap.');
// Proposed policy simulation, independent of deployed configuration and DB.
// Uses original fee and allowance functions in the checkout. No mutation of source.
$shared = waizAllowanceDefaults();
$paldearn = waizAllowanceNormalize(array_replace($shared,['base_php'=>120]));
if ($shared['base_php'] != 60 || $paldearn['base_php'] != 120) throw new RuntimeException('Check base policy');
$minimum = 100000000;
$allowed = [100000000, 200000000]; // Only the two example amounts for this scenario.
echo 'micro_blue,prior_PHP,gross_PHP,fee_PHP,net_PHP,weekly_ok,decision'.PHP_EOL;
foreach ([
    [99999999,0,false], [100000000,0,true], [200000000,0,true],
    [100000000,66,true], [100000000,66.01,false],
    [200000000,12,true], [200000000,12.01,false]
] as [$micro, $used, $expected]) {
    $nano = $micro*W::BLUE_MICRO_USD_NANO;
    $gross = DB::mulDiv($nano,60000000,10000000000000);
    $fee = W::feeFor($gross);
    $netNano = DB::mulDiv($nano,$fee['net_minor'],max(1,$gross));
    $check = waizAllowanceCheck($paldearn,$used,0,waizAllowancePhp($netNano/1e9,'USD'));
    $ok = $micro >= $minimum && in_array($micro,$allowed,true) && $check['ok'];
    if ($ok !== $expected) throw new RuntimeException('Unexpected proposal result for '.$micro.' at '.$used);
    echo implode(',', [$micro,$used,$gross/100,$fee['fee_minor']/100,$fee['net_minor']/100,(int)$check['ok'],$ok?'allow':'deny']).PHP_EOL;
}

<?php
declare(strict_types=1);
/**
 * Waiz Earn Promoters — module bootstrap.
 *
 * Deliberately light: it does NOT load the platform monolith (functions.php),
 * does not start a PHP session and never runs schema changes. Public pages,
 * the member API, the bot webhook and the worker all start here.
 *
 * Classes live under the Waiz\Promoters\ namespace so they can never collide
 * with Hearnify, Tracearn or PaldEarn services loaded by the same Dashboard
 * process.
 */

if (defined('WPR_BOOTSTRAPPED')) return;
define('WPR_BOOTSTRAPPED', true);
define('WPR_ROOT', __DIR__);
if (!defined('WAIZ_ROOT')) define('WAIZ_ROOT', dirname(__DIR__));

spl_autoload_register(static function (string $class): void {
    // The rebuilt programme (2026-11-19): several small classes per file, so a class map (few files on the host).
    static $app = ['Schema' => 'Core', 'Cfg' => 'Core', 'Day' => 'Core', 'Cash' => 'Core', 'Log' => 'Core', 'Ledger' => 'Money', 'Payouts' => 'Money',
        'Members' => 'People', 'Auth' => 'People', 'TikTokReader' => 'Tiktok', 'Tiktok' => 'Tiktok', 'Campaigns' => 'Tiktok', 'Clips' => 'Tiktok',
        'Agents' => 'Growth', 'Invites' => 'Growth', 'Missions' => 'Growth', 'Settle' => 'Growth', 'Bot' => 'Ops', 'Worker' => 'Ops', 'Stats' => 'Ops',
        'Api' => 'Api', 'Me' => 'Api', 'Shell' => 'Api', 'Admin' => 'Admin', 'Site' => 'Site', 'Support' => 'Support', 'Purge' => 'Purge', 'Build' => 'Build', 'InviteCard' => 'InviteCard', 'Desk' => 'Desk', 'Promo' => 'Promo',
        'Anonymity' => 'Anonymity', 'AnonBot' => 'Anonymity'];
    if (strncmp($class, 'Waiz\\Promoters\\App\\', 19) === 0) {
        $file = $app[substr($class, 19)] ?? null;
        if ($file !== null) require_once WPR_ROOT . '/src/' . $file . '.php';
        return;
    }
    static $map = [
        'Waiz\\Promoters\\Lib\\'          => '/lib/',
        'Waiz\\Promoters\\Services\\'     => '/services/',
        'Waiz\\Promoters\\Repositories\\' => '/repositories/',
        'Waiz\\Promoters\\Providers\\'    => '/providers/',
        'Waiz\\Promoters\\Api\\'          => '/api/controllers/',
    ];
    foreach ($map as $prefix => $dir) {
        if (strncmp($class, $prefix, strlen($prefix)) !== 0) continue;
        $path = WPR_ROOT . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($path)) require_once $path;
        return;
    }
});

require_once WPR_ROOT . '/lib/functions.php';

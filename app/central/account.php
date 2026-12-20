<?php
declare(strict_types=1);
header('Cache-Control: no-store, private');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit('{"error":"POST required"}');
}
$init = $_POST['initData'] ?? '';
if (!is_string($init) || $init === '' || strlen($init)>16384) {
    http_response_code(401);
    exit('{"error":"Reopen in Telegram"}');
}
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__,2) . '/shared/maintenance.php';
require_once __DIR__ . '/MemberDesk.php';
try {
    if (!whRateLimit('desk_' . whClientIp(),60)) whJson(['error'=>'Please retry later'],429);
    $verified = whVerifyInitData($init);
    $telegram = (int)($verified['telegram_id'] ?? 0);
    if ($telegram<1 || (int)$verified['auth_date']>time()+60) whJson(['error'=>'Reopen in Telegram'],401);
    $rows = whRows("SELECT slug,bot_username,startapp,startapp_enabled,status,is_active FROM wh_apps
                    WHERE slug IN ('learnify','waizearn','hearnify','paldearn')");
    $data = MemberDesk::read($telegram,$rows,static function(string $key): PDO {
        if ($key==='learn') return whDb();
        if ($key==='hear' && hfHasDatabase()) return getHearnifyDB();
        if ($key==='pald') {
            require_once dirname(__DIR__,2) . '/dashboard/services/BotManagementService.php';
            return BotManagementService::paldDb();
        }
        throw new RuntimeException('No connection');
    },static fn(string $slug): bool => !empty(waizMaintenancePublic($slug)['active']));
    $promoters = whSetting('orbit_creators_url',whOrbitDefaults()['orbit_creators_url']);
    $moon=null;
    try {
        if ((string)whSetting('central_slumber_progress','0')==='1') {
            require_once __DIR__.'/SlumberRewards.php';
            $moon=SlumberRewards::forTelegram(whDb(),$telegram);
        }
    } catch (Throwable $e) {
        error_log('SlumberLoot progress unavailable');
    }
    whJson(['moon'=>$moon,'apps'=>(object)$data,'tutorials'=>($verified['start_param'] ?? '')==='tutorials',
            'promoters'=>preg_match('~^https://t\.me/[a-z0-9_]+(?:\?start(?:app)?=[a-z0-9_-]*)?$~iD',$promoters) ? $promoters : null]);
} catch (Throwable $e) {
    whJson(['error'=>'Could not read accounts'],503);
}


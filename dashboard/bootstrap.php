<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/functions.php';
// Read paths must never perform an application's full DDL/schema maintenance.
// The dashboard is an operator UI, not a migration runner.
if (!defined('WAIZ_DASHBOARD_READ_ONLY')) define('WAIZ_DASHBOARD_READ_ONLY', true);
/* Database & Storage is the dashboard's source of truth.  Hearnify used to be
 * booted before that saved connection was read, so a connection could verify
 * successfully while every Hearnify management screen still saw no database.
 * Pass a verified direct-MySQL connection into Hearnify before its config is
 * built. D1/Worker remain available for remote read panels, but cannot provide
 * the PDO/transactions required by Hearnify's management services. */
require_once __DIR__ . '/services/CloudConnectService.php';
try {
    $managedHearnifyDb = CloudConnectService::get('hearnify', 'database');
    if ($managedHearnifyDb
        && ($managedHearnifyDb['status'] ?? '') === 'connected'
        && ($managedHearnifyDb['provider'] ?? '') === 'mysql') {
        $GLOBALS['WAIZ_HEARNIFY_DB_OVERRIDE'] = (array) ($managedHearnifyDb['config'] ?? []);
    }
} catch (Throwable $e) {
    error_log('Hearnify dashboard database bridge: ' . $e->getMessage());
}
// The company shell only needs Hearnify's configuration and database helpers.
// Loading the full listener app here pulled in every music, reward, ranking and
// access service before *every* dashboard page and notification poll rendered.
// That was particularly costly on live hosts with a dedicated Hearnify DB.
define('HEARNIFY_DASHBOARD_READ_ONLY', true);
$GLOBALS['hearnify_config'] ??= require dirname(__DIR__) . '/hearnify/config/app.php';
require_once dirname(__DIR__) . '/hearnify/functions.php';
require_once dirname(__DIR__) . '/shared/app-feedback.php';

/** Load Hearnify's complete service runtime only for a Hearnify management API/page. */
function dashLoadHearnifyRuntime(): void {
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;
    require_once dirname(__DIR__) . '/hearnify/bootstrap.php';
}

// Hearnify management API endpoints use service classes. Keep generic shell
// endpoints (navigation badges and notification polling) lightweight.
if (str_contains(str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '')), '/dashboard/api/hearnify/')) {
    dashLoadHearnifyRuntime();
}
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

function dashAuthenticated(): bool { return (($_SESSION['dashboard_auth'] ?? null) === true) && in_array(getDashboardAuthRole(), ['admin','manager'], true); }
function dashEscape(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
/**
 * Web address of one dashboard API file ("broadcasts.php" → "/dashboard/api/broadcasts.php"),
 * independent of which entry script rendered the page. A loopback test harness
 * defines WAIZ_DASH_API_BASE to route every call through its pinned-database
 * wrapper (dashboard/tests/pinapi.php).
 */
function dashApiUrl(string $file): string {
    if (defined('WAIZ_DASH_API_BASE')) return WAIZ_DASH_API_BASE . rawurlencode($file);
    $root = rtrim((string) preg_replace('#/dashboard/.*$#', '', str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/dashboard/index.php'))), '/');
    return $root . '/dashboard/api/' . $file;
}
function dashJson(array $payload, int $status = 200): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit; }
function dashInput(): array { $raw=file_get_contents('php://input'); $json=json_decode((string)$raw,true); return is_array($json)?$json:$_POST; }
function dashCsrfToken(): string { return hfCsrfToken(); }
function dashRequireCsrf(array $input): void { hfRequireCsrf($input); }
function dashQueryInt(PDO $db, string $sql): int { try { return (int)$db->query($sql)->fetchColumn(); } catch(Throwable $e) { error_log('Dashboard metric: '.$e->getMessage()); return 0; } }
// SHOW TABLES LIKE ? cannot be prepared on MariaDB — it threw on every call,
// the catch swallowed it, and this returned false for EVERY table. That
// silently disabled every sidebar badge and several panels. information_schema
// takes a bound parameter, and the result is cached per table for the request.
function dashTableExists(PDO $db, string $table): bool {
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    try {
        $s = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
        $s->execute([$table]);
        return $cache[$table] = (bool) $s->fetchColumn();
    } catch (Throwable $e) { return $cache[$table] = false; }
}
function dashColumnExists(PDO $db, string $table, string $column): bool {
    static $cache = [];
    $key = spl_object_id($db) . ':' . $table . ':' . $column;
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $s = $db->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $s->execute([$table, $column]);
        return $cache[$key] = (bool) $s->fetchColumn();
    } catch (Throwable $e) { return $cache[$key] = false; }
}
function dashHearnifyMetrics(): array {
    $empty=['users'=>0,'online'=>0,'active_today'=>0,'cycles_today'=>0,'points_today'=>0,'pending'=>0,'liability_php'=>0.0,'points_per_php'=>1500.0,'status'=>'SETUP'];
    if (!hfHasDatabase()) {
        try {
            require_once __DIR__.'/services/CloudConnectService.php';
            if (!CloudConnectService::isConnected('hearnify','database')) return $empty;
            $day=date('Y-m-d');$recent=date('Y-m-d H:i:s',time()-600);
            // A cloud dashboard used to issue seven HTTP queries here. If the
            // endpoint stalled, the overview appeared to load forever. This is
            // one portable SQL snapshot for both D1 and Worker connections.
            $snapshot=CloudConnectService::remoteQuery('hearnify', "SELECT
                (SELECT COUNT(*) FROM hf_users WHERE telegram_id > 0) AS users,
                (SELECT COUNT(*) FROM hf_users WHERE telegram_id > 0 AND last_seen_at >= '{$recent}') AS online,
                (SELECT COUNT(*) FROM hf_users WHERE telegram_id > 0 AND last_seen_at >= '{$day}') AS active_today,
                (SELECT COUNT(*) FROM hf_listen_cycles WHERE claimed_at >= '{$day}') AS cycles_today,
                (SELECT COALESCE(SUM(points),0) FROM hf_point_ledger WHERE direction = 'credit' AND created_at >= '{$day}') AS points_today,
                (SELECT COUNT(*) FROM hf_redemptions WHERE status IN ('pending','reviewing')) AS pending,
                (SELECT setting_value FROM hf_reward_settings WHERE setting_key = 'ph_points_per_php' LIMIT 1) AS points_per_php,
                (SELECT COALESCE(SUM(points_balance),0) FROM hf_users WHERE telegram_id > 0) AS balance_points");
            if ($snapshot === null) return $empty;
            $row=$snapshot[0]??[];
            $empty['users']=(int)($row['users']??0);
            $empty['online']=(int)($row['online']??0);
            $empty['active_today']=(int)($row['active_today']??0);
            $empty['cycles_today']=(int)($row['cycles_today']??0);
            $empty['points_today']=(int)($row['points_today']??0);
            $empty['pending']=(int)($row['pending']??0);
            $empty['points_per_php']=max(1.0,(float)($row['points_per_php']??1500));
            $empty['liability_php']=round((float)($row['balance_points']??0)/$empty['points_per_php'],2);
            $empty['status']='CLOUD';
            return $empty;
        } catch(Throwable $e){error_log('Hearnify cloud metrics: '.$e->getMessage());return $empty;}
    }
    try {
        $db=getHearnifyDB();
        $real=dashColumnExists($db,'hf_users','is_dummy')?'is_dummy=0':'1=1';
        $empty['users']=(int)$db->query("SELECT COUNT(*) FROM hf_users WHERE {$real}")->fetchColumn();
        // Online = seen in the last 10 minutes, like the other apps (Hearnify refreshes last_seen_at once a minute while open).
        $empty['online']=(int)$db->query("SELECT COUNT(*) FROM hf_users WHERE last_seen_at>=NOW()-INTERVAL 10 MINUTE AND {$real}")->fetchColumn();
        $empty['active_today']=(int)$db->query("SELECT COUNT(*) FROM hf_users WHERE last_seen_at>=CURDATE() AND {$real}")->fetchColumn();
        $empty['cycles_today']=(int)$db->query('SELECT COUNT(*) FROM hf_listen_cycles WHERE claimed_at>=CURDATE()')->fetchColumn();
        $empty['points_today']=(int)$db->query("SELECT COALESCE(SUM(points),0) FROM hf_point_ledger WHERE direction='credit' AND created_at>=CURDATE()")->fetchColumn();
        $empty['pending']=(int)$db->query("SELECT COUNT(*) FROM hf_redemptions WHERE status IN ('pending','reviewing')")->fetchColumn();
        $rate=1500.0;
        try { $stored=$db->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key='ph_points_per_php'")->fetchColumn(); if (is_numeric($stored) && (float)$stored > 0) $rate=(float)$stored; } catch(Throwable $e){}
        $empty['points_per_php']=$rate;
        $empty['liability_php']=round((float)$db->query("SELECT COALESCE(SUM(points_balance),0) FROM hf_users WHERE {$real}")->fetchColumn()/$rate,2);
        $empty['status']='WATCH';
        return $empty;
    } catch(Throwable $e){error_log('Dashboard Hearnify metrics: '.$e->getMessage());return $empty;}
}

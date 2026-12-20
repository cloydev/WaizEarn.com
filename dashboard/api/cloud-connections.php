<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/services/CloudConnectService.php';
if (!dashAuthenticated()) dashJson(['success' => false, 'message' => 'Authentication required.'], 401);
if (getDashboardAuthRole() !== 'admin') dashJson(['success' => false, 'message' => 'Admin access required.'], 403);
// A connection test can take seconds; never hold the session lock through it.
if (function_exists('hfCsrfToken')) hfCsrfToken();
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') dashJson(['success' => false, 'message' => 'POST required.'], 405);
$input = dashInput();
dashRequireCsrf($input);
$op = (string) ($input['operation'] ?? '');

try {
    if ($op === 'get_all') {
        $connections = [];
        foreach (array_keys(CloudConnectService::APPS) as $app)
            foreach (['database', 'storage'] as $kind)
                $connections[$app][$kind] = CloudConnectService::masked(CloudConnectService::get($app, $kind));
        $notify = CloudConnectService::notifySettings();
        dashJson(['success' => true, 'connections' => $connections, 'notify' => [
            'enabled' => $notify['enabled'], 'tg_chat_id' => $notify['tg_chat_id'],
            'tg_bot_token' => $notify['tg_bot_token'] !== '' ? '__SET__' : '',
        ]]);
    }
    if ($op === 'save') {
        CloudConnectService::save((string) ($input['app'] ?? ''), (string) ($input['kind'] ?? ''), (string) ($input['provider'] ?? ''), (array) ($input['config'] ?? []));
        dashJson(['success' => true, 'message' => 'Connection details saved.']);
    }
    if ($op === 'test') {
        $result = CloudConnectService::test((string) ($input['app'] ?? ''), (string) ($input['kind'] ?? ''));
        dashJson(['success' => true, 'connected' => (bool) $result['connected'], 'message' => (string) $result['message'], 'latency_ms' => (int) ($result['latency_ms'] ?? 0)]);
    }
    /*
     * Speed check. On localhost every dependency answers instantly; on the live
     * host one slow or dead one makes the whole dashboard crawl. This times each
     * dependency the dashboard touches, on THIS server, so the slow one is named
     * instead of guessed. Read-only: nothing is written except a probe file.
     */
    if ($op === 'speed_check') {
        @set_time_limit(60);
        require_once dirname(__DIR__, 2) . '/shared/db-breaker.php';
        $rows = [];
        $row = static function (string $label, float $ms, string $state, string $note = '') use (&$rows): void {
            $rows[] = ['label' => $label, 'ms' => (int) round($ms), 'state' => $state, 'note' => mb_substr($note, 0, 180)];
        };
        $time = static function (callable $fn): array {
            $t = microtime(true);
            try { $out = $fn(); return [(microtime(true) - $t) * 1000, $out, null]; }
            catch (Throwable $e) { return [(microtime(true) - $t) * 1000, null, $e]; }
        };
        $grade = static fn(float $ms, int $ok, int $slow): string => $ms <= $ok ? 'ok' : ($ms <= $slow ? 'slow' : 'bad');

        // PHP itself.
        $opc = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $row('PHP ' . PHP_VERSION . ' · ' . PHP_SAPI, 0, 'ok', 'memory ' . ini_get('memory_limit') . ', max time ' . ini_get('max_execution_time') . 's');
        $row('OPcache', 0, (is_array($opc) && !empty($opc['opcache_enabled'])) ? 'ok' : 'bad',
            (is_array($opc) && !empty($opc['opcache_enabled'])) ? 'on' : 'OFF: every request re-parses ~2 MB of PHP. Enable it in hPanel › PHP configuration.');
        $detach = function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request');
        $row('Background refresh', 0, $detach ? 'ok' : 'slow', $detach ? 'reports refresh after the page is sent' : 'not available: the first viewer after a cache expiry waits for the report');

        // Folders that caches and sessions need.
        foreach (['Temp folder' => sys_get_temp_dir(), 'Hearnify cache' => dirname(__DIR__, 2) . '/hearnify/storage/cache', 'protected/' => dirname(__DIR__, 2) . '/protected'] as $label => $dir) {
            $probe = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . '.speed_probe_' . bin2hex(random_bytes(3));
            [$ms, $ok] = $time(static fn() => @file_put_contents($probe, '1') !== false);
            @unlink($probe);
            $row($label, $ms, $ok ? $grade($ms, 20, 200) : 'bad', $ok ? $dir : 'NOT writable: ' . $dir);
        }
        $sp = (string) session_save_path();
        if ($sp !== '' && is_dir($sp)) {
            $n = 0; $t0 = microtime(true);
            if ($h = @opendir($sp)) { while (($e = readdir($h)) !== false) { if (strncmp($e, 'sess_', 5) === 0) $n++; if (microtime(true) - $t0 > 0.8) { $n = -$n; break; } } closedir($h); }
            $row('Session files', (microtime(true) - $t0) * 1000, abs($n) > 20000 ? 'bad' : (abs($n) > 5000 ? 'slow' : 'ok'),
                ($n < 0 ? 'more than ' . abs($n) : $n) . ' in ' . $sp);
        }

        // Databases.
        [$ms, , $e] = $time(static fn() => getDB()->query('SELECT 1')->fetchColumn());
        $row('Company database (ping)', $ms, $e ? 'bad' : $grade($ms, 15, 80), $e ? $e->getMessage() : (defined('DB_NAME') ? DB_NAME : ''));
        [$ms, , $e] = $time(static fn() => getDB()->query("SELECT COUNT(*) FROM users WHERE last_seen >= NOW() - INTERVAL 10 MINUTE")->fetchColumn());
        $row('Company database (query)', $ms, $e ? 'bad' : $grade($ms, 60, 400), $e ? $e->getMessage() : 'users online count');

        $hfKey = 'hearnify|' . hfConfig('db_host', '') . '|' . hfConfig('db_name', '');
        waizDbBreakerReset($hfKey); unset($_SESSION['hf_db_retry_after']);
        [$ms, $tables, $e] = $time(static fn() => (int) getHearnifyDB()->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn());
        $row('Hearnify database', $ms, $e ? 'bad' : ($tables < 55 ? 'slow' : $grade($ms, 30, 300)),
            $e ? ($e->getMessage() . ' — check Hearnify › Database (host ' . hfConfig('db_host', '') . ', db ' . hfConfig('db_name', '') . ')')
               : (hfConfig('db_name', '') . ' · ' . $tables . ' tables' . ($tables < 55 ? ' — schema incomplete: press Save & Verify on Hearnify' : '')));

        waizDbBreakerReset('paldearn');
        require_once dirname(__DIR__) . '/services/BotManagementService.php';
        [$ms, , $e] = $time(static fn() => BotManagementService::paldDb()->query('SELECT 1')->fetchColumn());
        $row('PaldEarn database', $ms, $e ? 'bad' : $grade($ms, 30, 500), $e ? 'unreachable — the dashboard now skips it for a minute at a time' : 'ok');

        waizDbBreakerReset('tracearn');
        require_once dirname(__DIR__) . '/services/TracearnAdminService.php';
        [$ms, $ok] = $time(static fn() => TracearnAdminService::available());
        $row('Tracearn database', $ms, $ok ? $grade($ms, 30, 500) : 'bad', $ok ? 'ok' : 'unreachable — skipped for a minute at a time');

        // Telegram, as the bot pages and webhook checks see it.
        try {
            require_once dirname(__DIR__, 2) . '/learnify/protected/config.local.php';
            require_once dirname(__DIR__, 2) . '/learnify/bot_functions.php';
            [$ms, $me] = $time(static fn() => waizBotApiFor('hearnify', 'getMe', [], 6));
            $row('Telegram API', $ms, is_array($me) ? $grade($ms, 400, 2500) : 'bad', is_array($me) ? '@' . ($me['username'] ?? '') : 'no answer from api.telegram.org');
        } catch (Throwable $e) { $row('Telegram API', 0, 'bad', $e->getMessage()); }

        $bad = count(array_filter($rows, static fn($r) => $r['state'] === 'bad'));
        dashJson(['success' => true, 'rows' => $rows, 'bad' => $bad]);
    }

    if ($op === 'save_notify') {
        CloudConnectService::saveNotifySettings(!empty($input['enabled']), (string) ($input['tg_chat_id'] ?? ''), trim((string) ($input['tg_bot_token'] ?? '')));
        dashJson(['success' => true, 'message' => 'Notification settings saved.']);
    }
    if ($op === 'test_notify') {
        $result = CloudConnectService::telegramNotify('🔔 <b>Waiz Dashboard test</b> — admin notifications are working. You will be alerted here for new redeem/withdraw requests.');
        dashJson(['success' => (bool) $result['sent'], 'message' => (string) $result['message']]);
    }
    throw new DomainException('Unknown cloud connection operation.');
} catch (DomainException $e) {
    dashJson(['success' => false, 'message' => $e->getMessage()], 422);
} catch (Throwable $e) {
    error_log('Cloud connections admin: ' . $e->getMessage());
    dashJson(['success' => false, 'message' => 'The operation could not be completed safely.'], 500);
}

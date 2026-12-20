<?php
declare(strict_types=1);

/** Demo Center preflight: each app's selected database, required table and
 * local connection status. This does not claim to exercise every app workflow.
 */
final class DemoModeService
{
    /** Per-app connectivity, using each app's own connection path. */
    private static function probe(string $label, callable $connect, string $table): array
    {
        require_once dirname(__DIR__, 2) . '/shared/local-demo.php';
        $started = microtime(true);
        try {
            $db = $connect();
            if (!$db instanceof PDO) {
                return ['label' => $label, 'ok' => false, 'empty' => false, 'schema' => '', 'server' => '',
                        'rows' => null, 'table' => $table, 'detail' => 'No connection returned', 'ms' => 0];
            }
            // WHICH database did we actually land in? An app can have several
            // candidate connections (local → primary → fallback), so "Connected"
            // on its own does not say whether it reached the database holding the
            // real players or an empty shell next to it.
            $schema = '';
            $server = '';
            try {
                $meta = $db->query('SELECT DATABASE() AS db, @@hostname AS host')->fetch(PDO::FETCH_ASSOC) ?: [];
                $schema = (string) ($meta['db'] ?? '');
                $server = (string) ($meta['host'] ?? '');
            } catch (Throwable $e) { /* older grants may block @@hostname */ }

            // A real read against a real table. "Connected" is not the same as
            // "the schema this app needs is actually there".
            $db->query("SELECT 1 FROM {$table} LIMIT 1");

            // And the row count, because "connected to an EMPTY database" is the
            // failure that looks exactly like success. This is the state behind
            // "the database is not connecting, it shows 0 users": the connection
            // was fine, it was just pointed somewhere with nothing in it.
            $rows = null;
            try { $rows = (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn(); }
            catch (Throwable $e) { /* count is a nicety, never fail the probe on it */ }

            $empty  = ($rows !== null && $rows === 0);
            $isLocal = waizLocalDemoDatabase($db);
            $detail = $isLocal ? 'Local connection' : 'Hosted connection — local demos disabled';
            if ($schema !== '') $detail .= ' → ' . $schema;
            if ($rows !== null) $detail .= ' · ' . number_format($rows) . ' ' . $table;
            if ($empty) $detail .= ' · No players yet';

            return ['label' => $label, 'ok' => true, 'local' => $isLocal, 'empty' => $empty,
                    'schema' => $schema, 'server' => $server, 'rows' => $rows, 'table' => $table,
                    'detail' => $detail,
                    'ms' => (int) round((microtime(true) - $started) * 1000)];
        } catch (Throwable $e) {
            // Surface the driver's own words — "Access denied", "Unknown
            // database", "Connection refused" each point at a different fix,
            // and collapsing them into "Offline" throws that away.
            $msg = $e->getMessage();
            if (preg_match('/SQLSTATE\[[^\]]+\]\s*(?:\[\d+\])?\s*(.+)/', $msg, $m)) $msg = $m[1];
            return ['label' => $label, 'ok' => false, 'empty' => false, 'schema' => '', 'server' => '',
                    'rows' => null, 'table' => $table,
                    'detail' => mb_substr(trim($msg), 0, 120),
                    'ms' => (int) round((microtime(true) - $started) * 1000)];
        }
    }

    public static function diagnostics(): array
    {
        $apps = [
            'waizhub' => self::probe('Waiz Earn hub database', static fn() => getDB(), 'wh_apps'),
            'learnify' => self::probe('Learnify database', static fn() => getDB(), 'users'),
            'paldearn' => self::probe('PaldEarn database',
                static fn() => BotManagementService::paldDb(), 'pe_users'),
            'hearnify' => self::probe('Hearnify database',
                static fn() => function_exists('getHearnifyDB') ? getHearnifyDB() : null, 'hf_users'),
            'tracearn' => self::probe('Tracearn database', static function () {
                $boot = (require_once dirname(__DIR__, 2) . '/shared/app-paths.php') ? waizAppPath('tracearn') . '/bootstrap.php' : '';
                if (!is_file($boot)) return null;
                require_once $boot;
                return \Tracearn\DB::connection();
            }, 'tr_users'),
            'promoters' => self::probe('Promoters database', static function () {
                require_once dirname(__DIR__, 2) . '/promoters/bootstrap.php';
                return \Waiz\Promoters\Lib\Db::pdo();
            }, 'pm_members'),
        ];

        // Where PHP will actually put session files for the demo logins.
        $sessionPath = session_save_path() ?: sys_get_temp_dir();
        // is_writable() alone lies on a full disk or a stale ACL, so probe a
        // real write — the same thing learnify/index.php does at boot.
        $sessionOk = false;
        if ($sessionPath !== '' && is_dir($sessionPath) && is_writable($sessionPath)) {
            $probeFile = rtrim($sessionPath, '/\\') . DIRECTORY_SEPARATOR . '.dashprobe-' . bin2hex(random_bytes(6));
            if (@file_put_contents($probeFile, '1') !== false) { @unlink($probeFile); $sessionOk = true; }
        }

        // Maintenance mode is file-backed (see shared/maintenance.php). If this
        // folder is not writable, the toggle will fail at the worst moment.
        $maintFile = dirname(__DIR__, 2) . '/protected/maintenance.json';
        $maintDir  = dirname($maintFile);
        $maintOk   = is_dir($maintDir)
            ? (is_file($maintFile) ? is_writable($maintFile) : is_writable($maintDir))
            : false;

        return [
            'php'          => PHP_VERSION,
            'pdo_mysql'    => extension_loaded('pdo_mysql'),
            'apps'         => $apps,
            // True only when EVERY app answered — the old single "Local MySQL"
            // row is kept for any caller still reading it, but it now means
            // something real.
            'mysql_local' => !array_filter($apps, static fn($app) => empty($app['ok']) || empty($app['local'])),
            'session_path' => $sessionOk,
            'session_dir'  => $sessionPath,
            'maintenance_writable' => $maintOk,
            'maintenance_file'     => $maintFile,
        ];
    }
}

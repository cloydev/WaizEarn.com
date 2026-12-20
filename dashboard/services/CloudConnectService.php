<?php
declare(strict_types=1);

/**
 * Cloud database & storage connections per app (Learnify / PaldEarn / Hearnify).
 *
 * Providers:
 *  - cloudflare_d1: Cloudflare D1 HTTP API — POST
 *      https://api.cloudflare.com/client/v4/accounts/{account_id}/d1/database/{database_id}/query
 *      with "Authorization: Bearer {api_token}" and body {"sql": "...", "params": [...]}.
 *  - worker: a custom Cloudflare Worker REST proxy (e.g. https://…workers.dev/) that
 *      accepts GET {base}/health and POST {base}/query {"sql","params"} with
 *      "Authorization: Bearer {api_key}" and returns {"success":true,"results":[…]}.
 *  - cloudflare_r2: R2 S3-compatible storage — Account ID + Access Key ID + Secret
 *      Access Key, endpoint https://{account_id}.r2.cloudflarestorage.com, region "auto".
 *
 * Secrets are AES-256-GCM encrypted at rest inside config_json.
 */
final class CloudConnectService
{
    public const APPS = ['waizearn' => 'Learnify', 'paldearn' => 'PaldEarn', 'hearnify' => 'Hearnify', 'tracearn' => 'Tracearn'];
    public const SECRET_FIELDS = ['api_token', 'api_key', 'secret_access_key', 'tg_bot_token', 'db_pass'];
    /** A failed cloud request is enough evidence for this PHP request. */
    private static array $remoteUnavailable = [];

    private static function db(): PDO { return getDB(); }

    private static function key(): string
    {
        $material = (string) (getenv('WAIZ_DASH_ENCRYPTION_KEY') ?: (defined('MINI_DB_PASS') ? MINI_DB_PASS : 'waiz-dash-dev-key'));
        return hash('sha256', 'waiz-cloud-connect|' . $material, true);
    }

    public static function encrypt(string $value): string
    {
        if ($value === '') return '';
        $iv = random_bytes(12); $tag = '';
        $cipher = openssl_encrypt($value, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag, 'waiz-cloud-v1');
        if ($cipher === false) throw new RuntimeException('CLOUD_SECRET_ENCRYPT_FAILED');
        return 'enc:' . base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $payload): string
    {
        if ($payload === '' || !str_starts_with($payload, 'enc:')) return $payload;
        $raw = base64_decode(substr($payload, 4), true);
        if ($raw === false || strlen($raw) < 29) return '';
        $out = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'waiz-cloud-v1');
        return $out === false ? '' : $out;
    }

    public static function ensureSchema(): void
    {
        static $done = false; if ($done) return; $done = true;
        try {
            self::db()->exec("CREATE TABLE IF NOT EXISTS waiz_cloud_connections (
                id INT AUTO_INCREMENT PRIMARY KEY,
                app_key VARCHAR(20) NOT NULL,
                kind ENUM('database','storage') NOT NULL,
                provider VARCHAR(30) NOT NULL DEFAULT 'cloudflare_d1',
                config_json MEDIUMTEXT NOT NULL,
                status ENUM('disconnected','connected','failed') NOT NULL DEFAULT 'disconnected',
                last_error VARCHAR(500) NULL,
                last_checked_at DATETIME NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_wcc_app_kind (app_key, kind)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::db()->exec("CREATE TABLE IF NOT EXISTS waiz_dash_notify (
                id TINYINT UNSIGNED PRIMARY KEY DEFAULT 1,
                enabled TINYINT(1) NOT NULL DEFAULT 0,
                tg_chat_id VARCHAR(40) NOT NULL DEFAULT '',
                tg_bot_token TEXT NULL,
                last_counts_json TEXT NULL,
                updated_at DATETIME NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            self::db()->exec("INSERT IGNORE INTO waiz_dash_notify (id, enabled) VALUES (1, 0)");
        } catch (Throwable $e) { error_log('Cloud connect schema: ' . $e->getMessage()); }
    }

    /** Row with decrypted config. Null when nothing saved yet. */
    public static function get(string $app, string $kind): ?array
    {
        static $cache = [];
        $cacheKey = $app . ':' . $kind;
        if (array_key_exists($cacheKey, $cache)) return $cache[$cacheKey];
        // Normal dashboard reads must not request metadata locks. The Database
        // & Storage write/setup endpoint creates this schema when required.
        if (!defined('WAIZ_DASHBOARD_READ_ONLY') || !WAIZ_DASHBOARD_READ_ONLY) self::ensureSchema();
        try {
            $stmt = self::db()->prepare('SELECT * FROM waiz_cloud_connections WHERE app_key = ? AND kind = ?');
            $stmt->execute([$app, $kind]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return $cache[$cacheKey] = null;
        }
        if (!$row) return $cache[$cacheKey] = null;
        $config = json_decode((string) $row['config_json'], true) ?: [];
        foreach (self::SECRET_FIELDS as $field) if (isset($config[$field])) $config[$field] = self::decrypt((string) $config[$field]);
        $row['config'] = $config;
        return $cache[$cacheKey] = $row;
    }

    /** UI-safe view: secrets replaced with a set/unset marker. */
    public static function masked(?array $row): ?array
    {
        if (!$row) return null;
        $config = $row['config'];
        foreach (self::SECRET_FIELDS as $field) if (isset($config[$field])) $config[$field] = $config[$field] !== '' ? '__SET__' : '';
        return ['provider' => $row['provider'], 'status' => $row['status'], 'last_error' => $row['last_error'],
                'last_checked_at' => $row['last_checked_at'], 'config' => $config];
    }

    /** Save config. Blank secret fields keep the previously stored secret. */
    public static function save(string $app, string $kind, string $provider, array $config): void
    {
        self::ensureSchema();
        if (!isset(self::APPS[$app])) throw new DomainException('Unknown app.');
        if (!in_array($kind, ['database', 'storage'], true)) throw new DomainException('Unknown connection kind.');
        $allowedProviders = $kind === 'database' ? ['cloudflare_d1', 'worker', 'mysql'] : ['cloudflare_r2', 'local'];
        if (!in_array($provider, $allowedProviders, true)) throw new DomainException('Unknown provider for this kind.');
        $previous = self::get($app, $kind);
        $clean = [];
        foreach (['label','account_id','database_id','api_token','worker_url','api_key','storage_name','bucket_name','access_key_id','secret_access_key','endpoint_url','public_base_url','db_host','db_port','db_name','db_user','db_pass','local_path'] as $field) {
            $value = trim((string) ($config[$field] ?? ''));
            if (in_array($field, self::SECRET_FIELDS, true)) {
                if ($value === '' && $previous) $value = (string) ($previous['config'][$field] ?? '');
                $clean[$field] = $value === '' ? '' : self::encrypt($value);
            } else {
                $clean[$field] = mb_substr($value, 0, 500);
            }
        }
        $json = json_encode($clean, JSON_UNESCAPED_SLASHES);
        if ($app === 'hearnify' && $kind === 'database' && $provider !== 'mysql' && is_file(self::hearnifyMirrorPath())) @unlink(self::hearnifyMirrorPath());
        self::db()->prepare("INSERT INTO waiz_cloud_connections (app_key, kind, provider, config_json, status)
            VALUES (?, ?, ?, ?, 'disconnected')
            ON DUPLICATE KEY UPDATE provider = VALUES(provider), config_json = VALUES(config_json), status = 'disconnected', last_error = NULL")
            ->execute([$app, $kind, $provider, $json]);
    }

    private static function http(string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 12): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 2,
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        $start = microtime(true);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        return ['status' => $status, 'body' => (string) $response, 'error' => $error, 'ms' => (int) round((microtime(true) - $start) * 1000)];
    }

    /** Test the stored connection; persists status + last_error. */
    public static function test(string $app, string $kind): array
    {
        $row = self::get($app, $kind);
        if (!$row) return ['connected' => false, 'message' => 'Save the connection details first.'];
        $config = $row['config'];
        try {
            $result = match ($row['provider']) {
                'cloudflare_d1' => self::probeD1($config),
                'worker' => self::probeWorker($config),
                'cloudflare_r2' => self::probeR2($config),
                'mysql' => self::probeMysql($config),
                'local' => self::probeLocal($config),
                default => ['connected' => false, 'message' => 'Unknown provider.'],
            };
        } catch (Throwable $e) {
            $result = ['connected' => false, 'message' => 'Connection error: ' . mb_substr($e->getMessage(), 0, 300)];
        }
        // Hearnify: a connected MySQL is also handed to the MINI APP (it cannot
        // read this table) and its schema is brought up to date right here, so
        // "Connected" means the app works — not just that a socket opened.
        if ($app === 'hearnify' && $kind === 'database' && $result['connected'] && $row['provider'] === 'mysql') {
            $result = self::hearnifyActivate($config, $result);
        }
        self::db()->prepare('UPDATE waiz_cloud_connections SET status = ?, last_error = ?, last_checked_at = NOW() WHERE app_key = ? AND kind = ?')
            ->execute([$result['connected'] ? 'connected' : 'failed', $result['connected'] ? null : mb_substr((string) $result['message'], 0, 490), $app, $kind]);
        return $result;
    }

    /** Where the mini app reads the dashboard's Hearnify database from. */
    public static function hearnifyMirrorPath(): string
    {
        return dirname(__DIR__, 2) . '/protected/hearnify.db.php';
    }

    /**
     * The Hearnify mini app never read waiz_cloud_connections, so connecting a
     * Hostinger database here changed the DASHBOARD and left the app on its old
     * database — "connected" in one place, "no data" in the other. A verified
     * connection is now mirrored to protected/hearnify.db.php (web-refused, like
     * hearnify.local.php) and hearnify/config/app.php reads it.
     */
    private static function hearnifyActivate(array $config, array $result): array
    {
        $db = [
            'db_host' => trim((string) ($config['db_host'] ?? '')),
            'db_port' => (int) (($config['db_port'] ?? '') ?: 3306),
            'db_name' => trim((string) ($config['db_name'] ?? '')),
            'db_user' => trim((string) ($config['db_user'] ?? '')),
            'db_pass' => (string) ($config['db_pass'] ?? ''),
        ];
        $body = "<?php\n// Written by Dashboard > Database & Storage when the Hearnify database tested\n// connected. The mini app reads it through hearnify/config/app.php. Do not edit.\n"
            . "if (PHP_SAPI !== 'cli' && basename((string) (\$_SERVER['SCRIPT_FILENAME'] ?? '')) === basename(__FILE__)) { http_response_code(404); exit; }\n"
            . 'return ' . var_export($db, true) . ";\n";
        $path = self::hearnifyMirrorPath();
        $tmp = $path . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $body) === false || !@rename($tmp, $path)) {
            @unlink($tmp);
            $result['message'] .= ' ⚠ Could not write protected/hearnify.db.php, so the mini app is still on its old database. Make protected/ writable and test again.';
            return $result;
        }
        if (function_exists('opcache_invalidate')) @opcache_invalidate($path, true);
        $result['message'] .= ' The mini app now uses this database.';
        if (function_exists('hfMigrate')) {
            try {
                $pdo = new PDO('mysql:host=' . $db['db_host'] . ';port=' . $db['db_port'] . ';dbname=' . $db['db_name'] . ';charset=utf8mb4',
                    $db['db_user'], $db['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
                $m = hfMigrate($pdo, true);
                $result['schema'] = $m;
                $result['message'] .= ' Schema: ' . (int) ($m['tables'] ?? 0) . ' tables'
                    . ($m['ran'] ? ', installed ' . count($m['ran']) . ' update' . (count($m['ran']) === 1 ? '' : 's') : ', up to date')
                    . ($m['errors'] ? ' — ' . count($m['errors']) . ' file(s) reported errors (see server log).' : '.');
            } catch (Throwable $e) {
                $result['message'] .= ' Schema check failed: ' . mb_substr($e->getMessage(), 0, 160);
            }
        }
        return $result;
    }

    private static function probeD1(array $config): array
    {
        foreach (['account_id' => 'Account ID', 'database_id' => 'Database ID', 'api_token' => 'API token'] as $field => $label)
            if (($config[$field] ?? '') === '') return ['connected' => false, 'message' => "$label is required for Cloudflare D1."];
        $url = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode($config['account_id']) . '/d1/database/' . rawurlencode($config['database_id']) . '/query';
        $r = self::http('POST', $url, ['Authorization: Bearer ' . $config['api_token'], 'Content-Type: application/json'], json_encode(['sql' => 'SELECT 1 AS ok']));
        if ($r['error'] !== '') return ['connected' => false, 'message' => 'Network error: ' . $r['error']];
        $json = json_decode($r['body'], true);
        if ($r['status'] === 200 && !empty($json['success'])) return ['connected' => true, 'message' => 'Cloudflare D1 responded — database reachable.', 'latency_ms' => $r['ms']];
        $why = (string) ($json['errors'][0]['message'] ?? ('HTTP ' . $r['status']));
        return ['connected' => false, 'message' => 'Cloudflare D1 rejected the request: ' . $why];
    }

    private static function probeWorker(array $config): array
    {
        $base = rtrim((string) ($config['worker_url'] ?? ''), '/');
        if ($base === '' || !preg_match('~^https://~i', $base)) return ['connected' => false, 'message' => 'A valid https Worker API URL is required.'];
        $headers = [];
        if (($config['api_key'] ?? '') !== '') { $headers[] = 'Authorization: Bearer ' . $config['api_key']; $headers[] = 'X-Api-Key: ' . $config['api_key']; }
        foreach ([$base . '/health', $base] as $probe) {
            $r = self::http('GET', $probe, $headers);
            if ($r['error'] === '' && $r['status'] >= 200 && $r['status'] < 300)
                return ['connected' => true, 'message' => 'Worker API responded (' . $r['status'] . ') — endpoint reachable.', 'latency_ms' => $r['ms']];
        }
        $why = $r['error'] !== '' ? $r['error'] : 'HTTP ' . $r['status'];
        return ['connected' => false, 'message' => 'Worker API did not respond: ' . $why];
    }

    /** Direct MySQL/MariaDB (Hostinger, cPanel, any host). Creates the app schema on first connect. */
    private static function probeMysql(array $config): array
    {
        foreach (['db_host' => 'Host', 'db_name' => 'Database name', 'db_user' => 'Username'] as $field => $label)
            if (($config[$field] ?? '') === '') return ['connected' => false, 'message' => "$label is required."];
        $port = (int) ($config['db_port'] ?: 3306);
        $dsn = 'mysql:host=' . $config['db_host'] . ';port=' . $port . ';dbname=' . $config['db_name'] . ';charset=utf8mb4';
        $start = microtime(true);
        try {
            $pdo = new PDO($dsn, (string) $config['db_user'], (string) ($config['db_pass'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 8,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo->query('SELECT 1');
            $tables = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ' . $pdo->quote((string) $config['db_name']))->fetchColumn();
            return ['connected' => true, 'latency_ms' => (int) round((microtime(true) - $start) * 1000),
                'message' => 'Connected to ' . $config['db_name'] . ' (' . $tables . ' table' . ($tables === 1 ? '' : 's') . '). The app schema is created automatically on first use.'];
        } catch (Throwable $e) {
            $why = $e->getMessage();
            if (str_contains($why, 'Access denied')) $why = 'Access denied — check the username and password.';
            elseif (str_contains($why, 'Unknown database')) $why = 'That database name does not exist on the host.';
            elseif (str_contains($why, 'getaddrinfo') || str_contains($why, 'No such host')) $why = 'Host not found — check the hostname.';
            elseif (str_contains($why, 'timed out')) $why = 'Connection timed out — the host may block remote MySQL. Add this server IP to the remote-access allowlist.';
            return ['connected' => false, 'message' => mb_substr($why, 0, 300)];
        }
    }

    /** Local disk storage on this server. */
    private static function probeLocal(array $config): array
    {
        $path = (string) ($config['local_path'] ?: dirname(__DIR__, 2) . '/uploads');
        if (!is_dir($path) && !@mkdir($path, 0775, true)) return ['connected' => false, 'message' => 'Could not create ' . $path];
        if (!is_writable($path)) return ['connected' => false, 'message' => $path . ' is not writable.'];
        $probe = rtrim($path, '/\\') . DIRECTORY_SEPARATOR . '.probe';
        if (@file_put_contents($probe, '1') === false) return ['connected' => false, 'message' => 'Write test failed in ' . $path];
        @unlink($probe);
        return ['connected' => true, 'message' => 'Local storage ready at ' . $path];
    }

    /** Open a PDO handle to a connected MySQL connection (used by the apps). */
    public static function mysqlHandle(string $app): ?PDO
    {
        $row = self::get($app, 'database');
        if (!$row || $row['provider'] !== 'mysql' || $row['status'] !== 'connected') return null;
        $c = $row['config'];
        try {
            return new PDO('mysql:host=' . $c['db_host'] . ';port=' . (int) ($c['db_port'] ?: 3306) . ';dbname=' . $c['db_name'] . ';charset=utf8mb4',
                (string) $c['db_user'], (string) ($c['db_pass'] ?? ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        } catch (Throwable $e) { error_log('Cloud mysql handle: ' . $e->getMessage()); return null; }
    }

    /** Every saved storage connection, for the storages table. */
    public static function storageList(): array
    {
        self::ensureSchema();
        $out = [];
        foreach (array_keys(self::APPS) as $app) {
            $row = self::get($app, 'storage');
            if (!$row) continue;
            $c = $row['config'];
            $out[] = ['app' => $app, 'app_name' => self::APPS[$app], 'provider' => $row['provider'],
                'label' => $c['storage_name'] ?: ($row['provider'] === 'local' ? 'Local disk' : ($c['bucket_name'] ?: 'Cloud bucket')),
                'target' => $row['provider'] === 'local' ? ($c['local_path'] ?: 'uploads/') : ($c['bucket_name'] ?: '—'),
                'status' => $row['status'], 'checked' => $row['last_checked_at'], 'error' => $row['last_error']];
        }
        return $out;
    }

    private static function probeR2(array $config): array
    {
        foreach (['account_id' => 'Account ID', 'bucket_name' => 'Bucket name', 'access_key_id' => 'Access Key ID', 'secret_access_key' => 'Secret Access Key'] as $field => $label)
            if (($config[$field] ?? '') === '') return ['connected' => false, 'message' => "$label is required for Cloudflare R2."];
        $endpoint = rtrim((string) ($config['endpoint_url'] !== '' ? $config['endpoint_url'] : 'https://' . $config['account_id'] . '.r2.cloudflarestorage.com'), '/');
        $bucket = (string) $config['bucket_name'];
        $query = 'list-type=2&max-keys=1';
        $uri = '/' . rawurlencode($bucket) . '/';
        $host = (string) parse_url($endpoint, PHP_URL_HOST);
        $date = gmdate('Ymd'); $amz = gmdate('Ymd\THis\Z'); $hash = hash('sha256', '');
        $headers = "host:{$host}\nx-amz-content-sha256:{$hash}\nx-amz-date:{$amz}\n";
        $signed = 'host;x-amz-content-sha256;x-amz-date';
        $canonical = "GET\n{$uri}\n{$query}\n{$headers}\n{$signed}\n{$hash}";
        $scope = "{$date}/auto/s3/aws4_request";
        $toSign = "AWS4-HMAC-SHA256\n{$amz}\n{$scope}\n" . hash('sha256', $canonical);
        $kDate = hash_hmac('sha256', $date, 'AWS4' . $config['secret_access_key'], true);
        $kRegion = hash_hmac('sha256', 'auto', $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $sig = hash_hmac('sha256', $toSign, $kSigning);
        $auth = 'AWS4-HMAC-SHA256 Credential=' . $config['access_key_id'] . '/' . $scope . ', SignedHeaders=' . $signed . ', Signature=' . $sig;
        $r = self::http('GET', $endpoint . $uri . '?' . $query, ['Host: ' . $host, 'x-amz-content-sha256: ' . $hash, 'x-amz-date: ' . $amz, 'Authorization: ' . $auth]);
        if ($r['error'] !== '') return ['connected' => false, 'message' => 'Network error: ' . $r['error']];
        if ($r['status'] === 200) return ['connected' => true, 'message' => 'Bucket "' . $bucket . '" reachable — credentials verified.', 'latency_ms' => $r['ms']];
        if (in_array($r['status'], [401, 403], true)) return ['connected' => false, 'message' => 'R2 rejected the credentials (HTTP ' . $r['status'] . '). Check the Access Key ID / Secret Access Key and bucket permissions.'];
        if ($r['status'] === 404) return ['connected' => false, 'message' => 'Bucket "' . $bucket . '" was not found on this account.'];
        return ['connected' => false, 'message' => 'R2 returned HTTP ' . $r['status'] . '.'];
    }

    public static function isConnected(string $app, string $kind): bool
    {
        $row = self::get($app, $kind);
        return $row !== null && $row['status'] === 'connected';
    }

    /** Run a read query against an app's CONNECTED cloud database. Returns rows or null on any failure. */
    public static function remoteQuery(string $app, string $sql, array $params = []): ?array
    {
        // Do not make a page wait once per metric when a saved Worker/D1
        // endpoint is offline. One short failure degrades the cloud cards for
        // this response; the next page load gets a fresh chance.
        if (!empty(self::$remoteUnavailable[$app])) return null;
        $row = self::get($app, 'database');
        if (!$row || $row['status'] !== 'connected') return null;
        $config = $row['config'];
        try {
            if ($row['provider'] === 'cloudflare_d1') {
                $url = 'https://api.cloudflare.com/client/v4/accounts/' . rawurlencode($config['account_id']) . '/d1/database/' . rawurlencode($config['database_id']) . '/query';
                $r = self::http('POST', $url, ['Authorization: Bearer ' . $config['api_token'], 'Content-Type: application/json'], json_encode(['sql' => $sql, 'params' => $params]), 3);
                $json = json_decode($r['body'], true);
                if ($r['status'] !== 200 || empty($json['success'])) { self::$remoteUnavailable[$app] = true; return null; }
                return (array) ($json['result'][0]['results'] ?? []);
            }
            if ($row['provider'] === 'worker') {
                $base = rtrim((string) $config['worker_url'], '/');
                $headers = ['Content-Type: application/json'];
                if (($config['api_key'] ?? '') !== '') { $headers[] = 'Authorization: Bearer ' . $config['api_key']; $headers[] = 'X-Api-Key: ' . $config['api_key']; }
                $r = self::http('POST', $base . '/query', $headers, json_encode(['sql' => $sql, 'params' => $params]), 3);
                if ($r['status'] < 200 || $r['status'] >= 300) { self::$remoteUnavailable[$app] = true; return null; }
                $json = json_decode($r['body'], true);
                if (!is_array($json)) { self::$remoteUnavailable[$app] = true; return null; }
                if (isset($json['results']) && is_array($json['results'])) return $json['results'];
                if (isset($json['result'][0]['results'])) return (array) $json['result'][0]['results'];
                return array_is_list($json) ? $json : null;
            }
        } catch (Throwable $e) { error_log('Cloud remote query (' . $app . '): ' . $e->getMessage()); }
        return null;
    }

    // ── Admin notifications (redeem / withdraw requests) ────────────────────

    public static function notifySettings(): array
    {
        self::ensureSchema();
        $row = self::db()->query('SELECT * FROM waiz_dash_notify WHERE id = 1')->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'enabled' => (bool) ($row['enabled'] ?? false),
            'tg_chat_id' => (string) ($row['tg_chat_id'] ?? ''),
            'tg_bot_token' => self::decrypt((string) ($row['tg_bot_token'] ?? '')),
            'last_counts' => json_decode((string) ($row['last_counts_json'] ?? ''), true) ?: [],
        ];
    }

    public static function saveNotifySettings(bool $enabled, string $chatId, string $botToken): void
    {
        self::ensureSchema();
        $current = self::notifySettings();
        if ($botToken === '') $botToken = $current['tg_bot_token'];
        self::db()->prepare('UPDATE waiz_dash_notify SET enabled = ?, tg_chat_id = ?, tg_bot_token = ?, updated_at = NOW() WHERE id = 1')
            ->execute([$enabled ? 1 : 0, mb_substr(trim($chatId), 0, 40), $botToken === '' ? '' : self::encrypt($botToken)]);
    }

    public static function storeNotifyCounts(array $counts): void
    {
        self::db()->prepare('UPDATE waiz_dash_notify SET last_counts_json = ? WHERE id = 1')
            ->execute([json_encode($counts, JSON_UNESCAPED_SLASHES)]);
    }

    /** Send a Telegram message to the configured admin chat. Uses the saved token, falling back to the Waiz bot token. */
    public static function telegramNotify(string $text): array
    {
        $settings = self::notifySettings();
        $token = $settings['tg_bot_token'] !== '' ? $settings['tg_bot_token'] : (defined('TELEGRAM_BOT_TOKEN') ? (string) TELEGRAM_BOT_TOKEN : '');
        if ($token === '' || $settings['tg_chat_id'] === '') return ['sent' => false, 'message' => 'Set a Telegram chat ID (and bot token) first.'];
        $r = self::http('POST', 'https://api.telegram.org/bot' . $token . '/sendMessage', ['Content-Type: application/json'],
            json_encode(['chat_id' => $settings['tg_chat_id'], 'text' => $text, 'parse_mode' => 'HTML', 'disable_web_page_preview' => true]));
        $json = json_decode($r['body'], true);
        if (!empty($json['ok'])) return ['sent' => true, 'message' => 'Telegram notification delivered.'];
        return ['sent' => false, 'message' => 'Telegram error: ' . (string) ($json['description'] ?? ($r['error'] ?: 'HTTP ' . $r['status']))];
    }

    /** Pending redeem/withdraw counts across all apps — cloud-aware for Hearnify. */
    public static function pendingCounts(): array
    {
        $counts = ['waizearn' => 0, 'paldearn' => 0, 'hearnify' => 0, 'hearnify_source' => 'none'];
        try { $counts['waizearn'] = (int) getDB()->query("SELECT COUNT(*) FROM redeem_transactions WHERE status = 'pending'")->fetchColumn(); } catch (Throwable $e) {}
        try { require_once __DIR__ . '/BotManagementService.php'; $counts['paldearn'] = (int) BotManagementService::paldDb()->query("SELECT COUNT(*) FROM pe_redeem WHERE status = 'pending'")->fetchColumn(); } catch (Throwable $e) {}
        if (function_exists('hfHasDatabase') && hfHasDatabase()) {
            try { $counts['hearnify'] = (int) getHearnifyDB()->query("SELECT COUNT(*) FROM hf_redemptions WHERE status IN ('pending','reviewing')")->fetchColumn(); $counts['hearnify_source'] = 'local'; } catch (Throwable $e) {}
        } else {
            $remote = self::remoteQuery('hearnify', "SELECT COUNT(*) AS pending FROM hf_redemptions WHERE status IN ('pending','reviewing')");
            if ($remote !== null) { $counts['hearnify'] = (int) ($remote[0]['pending'] ?? 0); $counts['hearnify_source'] = 'cloud'; }
        }
        $counts['total'] = $counts['waizearn'] + $counts['paldearn'] + $counts['hearnify'];
        return $counts;
    }
}

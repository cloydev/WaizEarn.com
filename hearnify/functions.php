<?php
declare(strict_types=1);

function hfConfig(?string $key = null, mixed $default = null): mixed
{
    $config = $GLOBALS['hearnify_config'] ?? [];
    return $key === null ? $config : ($config[$key] ?? $default);
}

function hfIsDevelopment(): bool
{
    require_once dirname(__DIR__) . '/shared/local-demo.php';
    $local = waizLocalDemoRequest();
    if (!empty($_SESSION['hf_demo_forced'])) {
        // Keep the existing signed admin-ticket path; a stale demo cookie alone
        // must never enable a test identity on a public request.
        if ((int) ($_SESSION['hf_admin_view'] ?? 0) > time()) return true;
        if (!$local) return false;
        try { return waizLocalDemoDatabase(getHearnifyDB()); }
        catch (Throwable $e) { return false; }
    }
    return hfConfig('env', 'production') === 'development' && ($local || PHP_SAPI === 'cli');
}

function getHearnifyDB(): PDO
{
    static $pdo;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $host = trim((string) hfConfig('db_host', ''));
    $port = max(1, (int) hfConfig('db_port', 3306));
    $name = trim((string) hfConfig('db_name', ''));
    $user = trim((string) hfConfig('db_user', ''));
    $pass = (string) hfConfig('db_pass', '');
    $charset = trim((string) hfConfig('db_charset', 'utf8mb4'));
    if ($host === '' || $name === '' || $user === '') {
        throw new RuntimeException('HEARNIFY_SETUP_REQUIRED');
    }
    // A dead remote database should not make every dashboard poll pay another
    // operating-system connection timeout. Retry after a short cool-off.
    if ((int) ($_SESSION['hf_db_retry_after'] ?? 0) > time()) throw new RuntimeException('HEARNIFY_UNAVAILABLE');
    $cool = 8;   // seconds a failed connect keeps requests away (was 20; 2026-11-24, see the retry below)
    // Shared by every request (the session one above was per browser, and the
    // dashboard now releases its session before most work).
    require_once dirname(__DIR__) . '/shared/db-breaker.php';
    $breakerKey = 'hearnify|' . $host . '|' . $name;
    if (waizDbBreakerOpen($breakerKey, $cool)) throw new RuntimeException('HEARNIFY_UNAVAILABLE');
    try {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            // A disconnected remote Hearnify database used to leave every
            // dashboard request waiting on the operating system's TCP timeout.
            PDO::ATTR_TIMEOUT => 2,
        ];
        if (defined('PDO::MYSQL_ATTR_CONNECT_TIMEOUT')) $options[PDO::MYSQL_ATTR_CONNECT_TIMEOUT] = 2;
        /* One quick second try (2026-11-24, "Hearnify cannot reach its database"): on the live host a burst of players
           can briefly exceed the database user's connection limit (MySQL 1040 / 1203) or meet a dropped socket. Those
           answer instantly, so one retry after 0.25 s usually connects instead of showing the error to everyone. */
        try {
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset={$charset}", $user, $pass, $options);
        } catch (PDOException $first) {
            if (!preg_match('/\b(1040|1203|2006|2013)\b|Too many connections|max_user_connections/i', $first->getMessage())) throw $first;
            usleep(250000);
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset={$charset}", $user, $pass, $options);
        }
        /*
         * Manila time on the connection, like the main app, PaldEarn and
         * Tracearn. PHP runs on Asia/Manila (bootstrap), and code here compares
         * NOW()/CURDATE() values with PHP's clock — energy refills, Get Code
         * expiry, the daily reset, the absence window. On a host whose MySQL is
         * UTC the two clocks sat 8 hours apart: days rolled over at 8 AM and
         * refills were early or never. RankingService::toDb() measures the
         * offset itself, so it follows this setting.
         */
        // Same SET carries the collation fix (shared/db-session.php): on live
        // the bound parameters and the literals otherwise disagree and every
        // `? = 'x'` fails with "Illegal mix of collations" (ranking awards).
        require_once dirname(__DIR__) . '/shared/db-session.php';
        waizDbSessionInit($pdo);
        unset($_SESSION['hf_db_retry_after']);
        return $pdo;
    } catch (Throwable $e) {
        $_SESSION['hf_db_retry_after'] = time() + $cool;
        waizDbBreakerTrip($breakerKey, $e->getMessage());
        error_log('Hearnify database connection failed: ' . $e->getMessage());
        throw new RuntimeException('HEARNIFY_UNAVAILABLE');
    }
}

/**
 * Hearnify's schema, installed and upgraded by ONE runner.
 *
 * Before 2026-09-21 only schema.sql and one early migration ran on their own.
 * The nine later migrations and every sql/ upgrade had to be run by hand, so a
 * database connected from the dashboard (a fresh Hostinger database) got 44 of
 * 67 tables: settings could not load, the app had "no data", and every request
 * retried and failed again — the dashboard lag that appeared the moment the
 * database was connected.
 *
 * Rules:
 *  - every file runs at most once, recorded in hf_schema_migrations;
 *  - a file whose tables and columns already exist is recorded without running,
 *    so a database that was set up by hand is never re-seeded;
 *  - a file that only changes data runs on a new database, or when the tables it
 *    touches were created by this very run — never over an operator's settings;
 *  - "already exists / duplicate" errors are expected and ignored;
 *  - a marker file makes the normal request cost zero queries, and GET_LOCK
 *    keeps two requests from migrating at once.
 */
function hfMigrationFiles(): array
{
    $root = __DIR__;
    $files = array_merge(glob($root . '/database/migrations/*.sql') ?: [], glob($root . '/sql/*.sql') ?: []);
    usort($files, static fn($a, $b) => strcmp(basename($a), basename($b)));
    array_unshift($files, $root . '/database/schema.sql');
    return $files;
}

function hfMigrationStatements(string $sql): array
{
    $sql = preg_replace('/^\s*CREATE\s+DATABASE\b[^;]*;/mi', '', $sql) ?? $sql;
    $sql = preg_replace('/^\s*USE\s+[^;]+;/mi', '', $sql) ?? $sql;
    $sql = preg_replace('/\bCREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS)/i', 'CREATE TABLE IF NOT EXISTS ', $sql) ?? $sql;
    $out = [];
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $st) {
        $bare = trim(preg_replace('/^\s*--[^\n]*$/m', '', $st) ?? $st);
        if ($bare !== '') $out[] = trim($st);
    }
    return $out;
}

/** Tables a file creates, columns it adds, and tables it only writes data to. */
function hfMigrationShape(array $statements): array
{
    $creates = []; $columns = []; $writes = [];
    $skip = ['INDEX', 'KEY', 'UNIQUE', 'PRIMARY', 'CONSTRAINT', 'FOREIGN', 'FULLTEXT', 'SPATIAL', 'IF'];
    foreach ($statements as $st) {
        $s = preg_replace('/^\s*--[^\n]*$/m', '', $st) ?? $st;
        if (preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?(\w+)`?/i', $s, $m)) { $creates[] = strtolower($m[1]); continue; }
        if (preg_match('/^\s*ALTER\s+TABLE\s+`?(\w+)`?(.*)$/is', $s, $m)) {
            if (preg_match_all('/\bADD\s+(?:COLUMN\s+)?(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z_]\w*)`?/i', $m[2], $mm)) {
                foreach ($mm[1] as $col) if (!in_array(strtoupper($col), $skip, true)) $columns[] = [strtolower($m[1]), strtolower($col)];
            }
            continue;
        }
        if (preg_match('/^\s*(?:INSERT(?:\s+IGNORE)?\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+`?(\w+)`?/i', $s, $m)) $writes[] = strtolower($m[1]);
    }
    return ['creates' => array_values(array_unique($creates)), 'columns' => $columns, 'writes' => array_values(array_unique($writes))];
}

/**
 * Bring a Hearnify database up to date. $db defaults to the app's own
 * connection; the dashboard passes the connection it is testing. Returns a
 * report the dashboard shows. $force skips the marker file.
 */
function hfMigrate(?PDO $db = null, bool $force = false): array
{
    $report = ['ok' => true, 'ran' => [], 'recorded' => [], 'errors' => [], 'tables' => 0, 'skipped' => false];
    $files = hfMigrationFiles();
    $fingerprint = sha1(implode('|', array_map(static fn($f) => basename($f) . ':' . (int) @filesize($f), $files)));
    $explicit = $db !== null;
    try {
        $db = $db ?: getHearnifyDB();
    } catch (Throwable $e) {
        return ['ok' => false, 'errors' => ['connect' => $e->getMessage()]] + $report;
    }
    // The app's own connection is keyed from config (no query on the hot path);
    // a connection handed in by the dashboard asks the server who it is.
    $dbKey = hfConfig('db_host', '') . '|' . hfConfig('db_port', '') . '|' . hfConfig('db_name', '');
    if ($explicit) { try { $dbKey = (string) $db->query("SELECT CONCAT(@@hostname, '|', DATABASE())")->fetchColumn(); } catch (Throwable $e) {} }
    $cacheDir = __DIR__ . '/storage/cache';
    $markerDir = is_dir($cacheDir) && is_writable($cacheDir) ? $cacheDir : sys_get_temp_dir();
    $marker = $markerDir . DIRECTORY_SEPARATOR . 'hf-schema-' . md5($dbKey) . '.ok';
    if (!$force && is_file($marker) && @file_get_contents($marker) === $fingerprint) {
        $report['skipped'] = true;
        return $report;
    }
    if ($db->inTransaction()) { $report['skipped'] = true; return $report; }
    if ((int) $db->query("SELECT GET_LOCK('hf_schema_migrate', 0)")->fetchColumn() !== 1) { $report['skipped'] = true; return $report; }
    @set_time_limit(180);
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS hf_schema_migrations (
            file VARCHAR(120) NOT NULL PRIMARY KEY,
            mode ENUM('ran','recorded') NOT NULL DEFAULT 'ran',
            statements INT UNSIGNED NOT NULL DEFAULT 0,
            errors INT UNSIGNED NOT NULL DEFAULT 0,
            last_error VARCHAR(500) NULL,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $applied = array_flip($db->query('SELECT file FROM hf_schema_migrations')->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $tables = static function () use ($db): array {
            return array_flip(array_map('strtolower', $db->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN) ?: []));
        };
        $have = $tables();
        $fresh = !isset($have['hf_users']);
        if (!$fresh) { try { $fresh = (int) $db->query('SELECT COUNT(*) FROM hf_users')->fetchColumn() === 0; } catch (Throwable $e) { $fresh = true; } }
        $createdThisRun = [];
        $colCache = [];
        $hasColumn = static function (string $t, string $c) use ($db, &$colCache): bool {
            if (!isset($colCache[$t])) {
                $q = $db->prepare('SELECT LOWER(column_name) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?');
                $q->execute([$t]);
                $colCache[$t] = array_flip($q->fetchAll(PDO::FETCH_COLUMN) ?: []);
            }
            return isset($colCache[$t][$c]);
        };
        $record = $db->prepare('INSERT INTO hf_schema_migrations (file, mode, statements, errors, last_error) VALUES (?, ?, ?, ?, ?)
                                ON DUPLICATE KEY UPDATE mode = VALUES(mode), statements = VALUES(statements), errors = VALUES(errors), last_error = VALUES(last_error), applied_at = NOW()');
        $tolerated = [1050, 1060, 1061, 1062, 1065, 1091, 1022, 1826, 1068];
        foreach ($files as $file) {
            $name = basename(dirname($file)) . '/' . basename($file);
            if (isset($applied[$name]) || !is_file($file)) continue;
            $statements = hfMigrationStatements((string) file_get_contents($file));
            $shape = hfMigrationShape($statements);
            $structural = $shape['creates'] || $shape['columns'];
            $present = true;
            foreach ($shape['creates'] as $t) if (!isset($have[$t])) { $present = false; break; }
            if ($present) foreach ($shape['columns'] as [$t, $c]) if (isset($have[$t]) && !$hasColumn($t, $c)) { $present = false; break; }
            $touchesNew = (bool) array_intersect($shape['writes'], array_keys($createdThisRun));
            // A file marked "-- @run-on-existing" holds idempotent data changes the
            // operator asked for; it runs once on every database, not only new ones.
            $always = stripos(implode("\n", $statements), '@run-on-existing') !== false;
            $run = $structural ? (!$present || $always) : ($fresh || $touchesNew || $always);
            if (!$run) {
                $record->execute([$name, 'recorded', count($statements), 0, null]);
                $report['recorded'][] = $name;
                continue;
            }
            $errors = 0; $last = null;
            foreach ($statements as $st) {
                try { $db->exec($st); }
                catch (PDOException $e) {
                    $code = (int) ($e->errorInfo[1] ?? 0);
                    if (in_array($code, $tolerated, true)) continue;
                    $errors++; $last = mb_substr($e->getMessage(), 0, 480);
                    error_log('Hearnify migration ' . $name . ': ' . $e->getMessage());
                }
            }
            foreach ($shape['creates'] as $t) if (!isset($have[$t])) $createdThisRun[$t] = true;
            $have = $tables();
            $colCache = [];
            $record->execute([$name, 'ran', count($statements), $errors, $last]);
            $report['ran'][] = $name;
            if ($errors) $report['errors'][$name] = $last;
        }
        $report['tables'] = count($have);
        // Recorded even with errors: replaying a broken file on every request is
        // exactly the stall this runner exists to prevent. The dashboard shows
        // the error and can force a re-check.
        @file_put_contents($marker, $fingerprint);
    } catch (Throwable $e) {
        $report['ok'] = false;
        $report['errors']['runner'] = $e->getMessage();
        error_log('Hearnify migrate: ' . $e->getMessage());
    } finally {
        try { $db->query("SELECT RELEASE_LOCK('hf_schema_migrate')"); } catch (Throwable $e) {}
    }
    $report['ok'] = $report['ok'] && !$report['errors'];
    return $report;
}

/** Kept for callers: both now mean "bring the schema up to date". */
function hfEnsureBaseSchema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    hfMigrate();
}

function hfEnsureGameplaySchema(): void
{
    hfEnsureBaseSchema();
}


function hfHasDatabase(): bool
{
    // A local demo can lose and regain its database connection during one
    // request. Once hfDemoUser() has selected the offline fallback, keep that
    // request on the fallback path; otherwise services may see a placeholder
    // demo ID on one check and try a foreign-key write on the next.
    if (!empty($GLOBALS['hf_demo_database_offline'])) return false;
    try { getHearnifyDB(); return true; } catch (Throwable) { return false; }
}

function hfPopupAnnouncement(): array
{
    $empty = ['enabled'=>false,'title'=>'','layout_mobile'=>[],'layout_desktop'=>[],'version'=>'0'];
    if (!hfHasDatabase()) return $empty;
    try {
        $db = getHearnifyDB();
        $db->exec("CREATE TABLE IF NOT EXISTS hf_popup_announcement(id TINYINT NOT NULL DEFAULT 1,enabled TINYINT(1) NOT NULL DEFAULT 0,title VARCHAR(160) NOT NULL DEFAULT '',layout_mobile LONGTEXT NULL,layout_desktop LONGTEXT NULL,updated_at DATETIME NULL,PRIMARY KEY(id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("INSERT IGNORE INTO hf_popup_announcement(id,enabled,title,layout_mobile,layout_desktop,updated_at) VALUES(1,0,'','[]','[]',NOW())");
        $row = $db->query('SELECT * FROM hf_popup_announcement WHERE id=1')->fetch(PDO::FETCH_ASSOC) ?: [];
        $mobile = json_decode((string) ($row['layout_mobile'] ?? '[]'), true);
        $desktop = json_decode((string) ($row['layout_desktop'] ?? '[]'), true);
        require_once dirname(__DIR__) . '/shared/app-paths.php';
        require_once dirname(__DIR__) . '/shared/popup-fx.php';
        return [
            'enabled' => (int) ($row['enabled'] ?? 0) === 1,
            'title' => (string) ($row['title'] ?? ''),
            'layout_mobile' => is_array($mobile) ? $mobile : [],
            'layout_desktop' => is_array($desktop) ? $desktop : [],
            // Popup Studio effects (2026-11-26) — shared/popup-studio.js renders them.
            'fx' => waizSanitizePopupFx($row['fx'] ?? null),
            'base' => waizSiteUrlBase(),
            'version' => !empty($row['updated_at']) ? (string) strtotime((string) $row['updated_at']) : '0',
        ];
    } catch (Throwable $e) {
        error_log('Hearnify popup: ' . $e->getMessage());
        return $empty;
    }
}

function hfEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function hfJson(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function hfInput(): array
{
    $raw = file_get_contents('php://input');
    $json = json_decode($raw ?: '', true);
    return is_array($json) ? $json : $_POST;
}

function hfCsrfToken(): string
{
    if (empty($_SESSION['hf_csrf'])) {
        $_SESSION['hf_csrf'] = bin2hex(random_bytes(24));
    }
    return (string) $_SESSION['hf_csrf'];
}

function hfRequireCsrf(array $input): void
{
    // A request identified by a header the page set itself (signed token /
    // launch data) cannot be forged cross-site — a foreign page cannot add
    // custom headers without our consent — and it has no cookie session for a
    // CSRF token to live in. That is the whole reason this path exists.
    if (!empty($GLOBALS['hf_header_auth'])) return;
    $token = (string) ($input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (!hash_equals(hfCsrfToken(), $token)) {
        // 403 is understood consistently by Apache, PHP-FPM, proxies, and
        // monitoring. The non-standard 419 was being surfaced as HTTP 500.
        hfJson(['success' => false, 'error' => ['code' => 'INVALID_ACTION_TOKEN', 'message' => 'Please refresh and try again.']], 403);
    }
}

function hfRateLimit(string $key, int $limit, int $windowSeconds): void
{
    $now=time();$bucket=$_SESSION['hf_rate'][$key]??['start'=>$now,'count'=>0];
    if($now-(int)$bucket['start']>=$windowSeconds)$bucket=['start'=>$now,'count'=>0];
    $bucket['count']++;$_SESSION['hf_rate'][$key]=$bucket;
    if((int)$bucket['count']>$limit){$retry=max(1,$windowSeconds-($now-(int)$bucket['start']));header('Retry-After: '.$retry);hfJson(['success'=>false,'error'=>['code'=>'RATE_LIMITED','message'=>'Too many attempts on this action. Retry in '.$retry.' seconds.','retry_after'=>$retry]],429);}
}

function hfValidateTelegramInitData(string $initData): ?array
{
    $botToken = (string) hfConfig('telegram_bot_token', '');
    if ($botToken === '' || $initData === '') return null;
    parse_str($initData, $data);
    $receivedHash = (string) ($data['hash'] ?? '');
    unset($data['hash']);
    ksort($data);
    $pairs = [];
    foreach ($data as $key => $value) $pairs[] = $key . '=' . $value;
    $secret = hash_hmac('sha256', $botToken, 'WebAppData', true);
    $calculated = hash_hmac('sha256', implode("\n", $pairs), $secret);
    if ($receivedHash === '' || !hash_equals($calculated, $receivedHash)) return null;
    if (time() - (int) ($data['auth_date'] ?? 0) > (int) hfConfig('telegram_auth_max_age', 86400)) return null;
    $user = json_decode((string) ($data['user'] ?? ''), true);
    return is_array($user) && !empty($user['id']) ? $user : null;
}

/**
 * The demo listener.
 *
 * When a database is present this MUST be a real hf_users row. It used to claim
 * `id => 1` without inserting anything, so the first write that references a
 * user — hf_activity_daily has a foreign key — failed with a constraint
 * violation, auth.php answered 500, no session was ever established, and every
 * later POST was rejected as a bad CSRF token. The visible symptom was that
 * changing language did nothing.
 */
function hfDemoUser(): array
{
    $cached = $_SESSION['hf_demo'] ?? null;
    $databaseAvailable = hfHasDatabase();
    if (is_array($cached)) {
        // A demo user cached from a request where the database was not reachable
        // keeps the placeholder id 1 for the rest of the session. Every write
        // then fails the hf_users foreign key (hf_activity_daily, ledgers, …)
        // and the whole API 500s. Re-resolve whenever the cached id no longer
        // matches a real row so the session heals itself.
        if (!$databaseAvailable) {
            $GLOBALS['hf_demo_database_offline'] = true;
            return $cached;
        }
        try {
            // Match both keys. A stale placeholder ID must not accidentally
            // resolve to another listener's real row.
            $check = getHearnifyDB()->prepare('SELECT 1 FROM hf_users WHERE id = ? AND telegram_id = ? LIMIT 1');
            $check->execute([(int) ($cached['id'] ?? 0), (int) ($cached['telegram_id'] ?? 0)]);
            if ($check->fetchColumn()) return $cached;
        } catch (Throwable $e) {
            $GLOBALS['hf_demo_database_offline'] = true;
            return $cached;
        }
        unset($_SESSION['hf_demo']);
    }

    $demo = [
        'id' => 1, 'telegram_id' => 900000001, 'username' => 'musiclover',
        'first_name' => 'Alex', 'last_name' => '', 'photo_url' => '',
        'language' => '', 'country_code' => 'PH', 'currency_code' => 'PHP',
        'points' => 125000, 'cash_balance' => 0,
        'tickets' => 3, 'cycles_today' => 3, 'streak' => 4, 'fragments' => 1,
    ];

    if ($databaseAvailable) {
        try {
            $db = getHearnifyDB();
            $find = $db->prepare('SELECT id, language_code, points_balance, tickets_balance, cash_balance
                                    FROM hf_users WHERE telegram_id = ? LIMIT 1');
            $find->execute([$demo['telegram_id']]);
            $row = $find->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                $db->prepare('INSERT INTO hf_users(telegram_id,username,first_name,last_name,photo_url,country_code,currency_code,points_balance,tickets_balance,cash_balance)
                              VALUES(?,?,?,?,?,?,?,?,?,?)')
                   ->execute([$demo['telegram_id'], $demo['username'], $demo['first_name'], '', '',
                              $demo['country_code'], $demo['currency_code'],
                              $demo['points'], $demo['tickets'], 0]);
                $demo['id'] = (int) $db->lastInsertId();
            } else {
                $demo['id']           = (int) $row['id'];
                $demo['language']     = (string) ($row['language_code'] ?? '');
                $demo['points']       = (int) $row['points_balance'];
                $demo['tickets']      = (int) $row['tickets_balance'];
                $demo['cash_balance'] = (float) $row['cash_balance'];
            }
        } catch (Throwable $e) {
            // A demo listener is never worth breaking the app over; fall back to
            // the in-memory shape and keep DB-backed features quiet for this
            // entire request, even if a later connection check happens to pass.
            $GLOBALS['hf_demo_database_offline'] = true;
            error_log('hfDemoUser: ' . $e->getMessage());
        }
    } else {
        $GLOBALS['hf_demo_database_offline'] = true;
    }

    $_SESSION['hf_demo'] = $demo;
    return $demo;
}

/*
 * Cookie-independent identity.
 *
 * The PHP session cookie used to be the ONLY proof of who is playing. Inside
 * Telegram's embedded browsers (web.telegram.org iframes, Safari-based
 * webviews, privacy modes) that cookie is often dropped, so login "succeeded"
 * — the profile photo painted from Telegram's own data — and then every call
 * answered "Open Hearnify from Telegram": no songs, no audio, every modal
 * asking to log in.
 *
 * So a successful Telegram login also mints a SIGNED token (HMAC over the
 * user id, keyed from the bot token). The client keeps it and sends it on every
 * request as X-Hearnify-Token; the audio element, which cannot set headers,
 * carries it as ?ht=. It proves nothing a valid launch did not already prove,
 * expires, and is worthless without the bot token.
 */
function hfB64u(string $raw): string { return rtrim(strtr(base64_encode($raw), '+/', '-_'), '='); }
function hfB64uDecode(string $s): string { return (string) base64_decode(strtr($s, '-_', '+/'), true); }

function hfAuthTokenKey(): string
{
    $token = (string) hfConfig('telegram_bot_token', '');
    return $token === '' ? '' : hash_hmac('sha256', 'hearnify-auth-token-v1', $token, true);
}

function hfIssueAuthToken(array $user): string
{
    $key = hfAuthTokenKey();
    $uid = (int) ($user['id'] ?? 0);
    if ($key === '' || $uid <= 0) return '';
    $body = hfB64u(json_encode(['u' => $uid, 't' => (int) ($user['telegram_id'] ?? 0), 'e' => time() + 60 * 60 * 24 * 14]));
    return $body . '.' . hfB64u(hash_hmac('sha256', $body, $key, true));
}

function hfAuthTokenFromRequest(): string
{
    $t = (string) ($_SERVER['HTTP_X_HEARNIFY_TOKEN'] ?? '');
    if ($t === '' && preg_match('/^Bearer\s+(\S+)/i', (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ''), $m)) $t = $m[1];
    if ($t === '') $t = (string) ($_GET['ht'] ?? '');
    return strlen($t) > 600 ? '' : trim($t);
}

/** Verify a token and load the user it names, or null. */
function hfUserFromAuthToken(string $token): ?array
{
    $key = hfAuthTokenKey();
    if ($key === '' || substr_count($token, '.') !== 1) return null;
    [$body, $sig] = explode('.', $token, 2);
    if (!hash_equals(hfB64u(hash_hmac('sha256', $body, $key, true)), $sig)) return null;
    $claims = json_decode(hfB64uDecode($body), true);
    if (!is_array($claims) || (int) ($claims['e'] ?? 0) < time() || (int) ($claims['u'] ?? 0) <= 0) return null;
    if (!hfHasDatabase()) return null;
    try {
        $st = getHearnifyDB()->prepare('SELECT id,telegram_id,username,first_name,last_name,photo_url,language_code AS language,country_code,currency_code,points_balance AS points,tickets_balance AS tickets,cash_balance FROM hf_users WHERE id=? AND telegram_id=? LIMIT 1');
        $st->execute([(int) $claims['u'], (int) ($claims['t'] ?? 0)]);
        $user = $st->fetch(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { error_log('hfUserFromAuthToken: ' . $e->getMessage()); return null; }
    if (!$user) return null;
    return $user + ['cycles_today' => 0, 'streak' => 0, 'fragments' => 0];
}

/**
 * Presence (2026-11-12). The dashboard's "online now" and "online today" counts read hf_users.last_seen_at, which
 * used to change only at sign-in — a listener with the app open for an hour looked offline. Any authenticated request
 * now refreshes it, at most once a minute per listener (session throttle + a guarded UPDATE, so it never adds a write
 * per request).
 */
function hfTouchPresence(array $user): void
{
    $id = (int) ($user['id'] ?? 0);
    if ($id <= 0) return;
    $now = time();
    if (isset($_SESSION['hf_seen_touch']) && $now - (int) $_SESSION['hf_seen_touch'] < 60) return;
    $_SESSION['hf_seen_touch'] = $now;
    try {
        getHearnifyDB()->prepare('UPDATE hf_users SET last_seen_at = NOW() WHERE id = ? AND (last_seen_at IS NULL OR last_seen_at < NOW() - INTERVAL 60 SECOND)')->execute([$id]);
    } catch (Throwable $e) { error_log('hfTouchPresence: ' . $e->getMessage()); }
}

function hfCurrentUser(): ?array
{
    if (!empty($_SESSION['hf_user']) && is_array($_SESSION['hf_user'])) { hfTouchPresence($_SESSION['hf_user']); return $_SESSION['hf_user']; }
    // No usable cookie session: fall back to the signed token, then to a
    // freshly signed Telegram launch sent as a header. Either one re-creates
    // the session for this request (and any cookie that DOES stick).
    $token = hfAuthTokenFromRequest();
    $user = $token !== '' ? hfUserFromAuthToken($token) : null;
    if (!$user) {
        $init = trim((string) ($_SERVER['HTTP_X_TELEGRAM_INIT_DATA'] ?? ''));
        $tg = $init !== '' && strlen($init) < 4096 ? hfValidateTelegramInitData($init) : null;
        if ($tg) { try { $user = hfAuthenticateTelegramUser($tg); } catch (Throwable $e) { error_log('hfCurrentUser initData: ' . $e->getMessage()); } }
    }
    if ($user) {
        $_SESSION['hf_user'] = $user;
        $GLOBALS['hf_header_auth'] = true;
        return $user;
    }
    return hfIsDevelopment() ? hfDemoUser() : null;
}

function hfAuthenticateTelegramUser(array $telegram): array
{
    if (!hfHasDatabase()) {
        if (!hfIsDevelopment()) throw new RuntimeException('HEARNIFY_SETUP_REQUIRED');
        return hfDemoUser();
    }
    $telegramId = (int) $telegram['id'];
    $photo = filter_var((string) ($telegram['photo_url'] ?? ''), FILTER_VALIDATE_URL)
        ? (string) $telegram['photo_url'] : '';
    // photo_url is optional. Never make login wait for two Telegram Bot API
    // calls; the existing database photo is preserved by the upsert below and
    // the WebApp-provided photo is used immediately when available.
    $db = getHearnifyDB();
    // Telegram's language describes Telegram, not an explicit app choice.
    // New listeners start in English. Reauthentication preserves choices saved
    // by set-language (canonical names); old Telegram ISO values reset to English.
    $stmt = $db->prepare("INSERT INTO hf_users (telegram_id,username,first_name,last_name,photo_url,language_code,created_at,last_seen_at) VALUES (?,?,?,?,?,?,NOW(),NOW()) ON DUPLICATE KEY UPDATE username=VALUES(username),first_name=VALUES(first_name),last_name=VALUES(last_name),photo_url=IF(VALUES(photo_url) IS NULL OR VALUES(photo_url)='',photo_url,VALUES(photo_url)),language_code=IF(language_code IN ('english','tagalog','khmer','thai','vietnamese','indonesian','japanese','hindi','german','turkish'),language_code,'english'),last_seen_at=NOW()");
    $stmt->execute([$telegramId,$telegram['username']??null,(string)($telegram['first_name']??'Listener'),$telegram['last_name']??null,$photo!==''?$photo:null,'english']);
    $select=$db->prepare('SELECT id,telegram_id,username,first_name,last_name,photo_url,language_code AS language,country_code,currency_code,points_balance AS points,tickets_balance AS tickets,cash_balance FROM hf_users WHERE telegram_id=?');
    $select->execute([$telegramId]); $user=$select->fetch();
    if (!$user) throw new RuntimeException('AUTH_USER_FAILED');
    $user += ['cycles_today'=>0,'streak'=>0,'fragments'=>0];
    $progress=$db->prepare('SELECT valid_cycles FROM hf_daily_progress WHERE user_id=? AND progress_date=CURDATE()');$progress->execute([(int)$user['id']]);$user['cycles_today']=(int)($progress->fetchColumn()?:0);
    $streak=$db->prepare('SELECT current_days FROM hf_streaks WHERE user_id=?');$streak->execute([(int)$user['id']]);$user['streak']=(int)($streak->fetchColumn()?:0);
    $fragments=$db->prepare('SELECT fragment_count FROM hf_record_fragments WHERE user_id=?');$fragments->execute([(int)$user['id']]);$user['fragments']=(int)($fragments->fetchColumn()?:0);
    $_SESSION['hf_user']=$user;
    return $user;
}

/** Resolve the current public Telegram profile photo through Hearnify's bot. */
function hfTelegramProfilePhoto(int $telegramId): string
{
    if ($telegramId <= 0 || trim((string) hfConfig('telegram_bot_token', '')) === '') return '';
    try {
        $photos = hfTelegramBotApi('getUserProfilePhotos', ['user_id'=>$telegramId,'limit'=>1]);
        $sizes = $photos['photos'][0] ?? [];
        if (!$sizes) return '';
        $best = end($sizes);
        $fileId = (string) ($best['file_id'] ?? '');
        if ($fileId === '') return '';
        $file = hfTelegramBotApi('getFile', ['file_id'=>$fileId]);
        $path = ltrim((string) ($file['file_path'] ?? ''), '/');
        if ($path === '') return '';
        $remote = 'https://api.telegram.org/file/bot' . hfConfig('telegram_bot_token', '') . '/' . $path;
        $context = stream_context_create(['http'=>['timeout'=>5,'follow_location'=>1,'max_redirects'=>2]]);
        $bytes = @file_get_contents($remote, false, $context);
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > 5 * 1024 * 1024) return '';
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $ext = match ($mime) { 'image/png'=>'png', 'image/webp'=>'webp', default=>'jpg' };
        $dir = __DIR__ . '/uploads/avatars';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return '';
        $name = 'tg_' . substr(hash_hmac('sha256', (string) $telegramId, (string) hfConfig('telegram_bot_token', '')), 0, 24) . '.' . $ext;
        $target = $dir . '/' . $name;
        $temp = $target . '.tmp';
        if (@file_put_contents($temp, $bytes, LOCK_EX) === false || !@rename($temp, $target)) {
            @unlink($temp);
            return '';
        }
        return rtrim((string) hfConfig('base_path', '/hearnify'), '/') . '/uploads/avatars/' . rawurlencode($name);
    } catch (Throwable $e) {
        error_log('hfTelegramProfilePhoto: ' . $e->getMessage());
        return '';
    }
}

function hfAttachReferral(array $invited,string $startParam): void
{
    if(!hfHasDatabase()||!preg_match('/^ref_(\d{4,20})$/',$startParam,$m))return;$db=getHearnifyDB();$find=$db->prepare('SELECT id FROM hf_users WHERE telegram_id=? AND id<>?');$find->execute([(int)$m[1],(int)$invited['id']]);$inviter=(int)($find->fetchColumn()?:0);if(!$inviter)return;
    // Invite guard (2026-11-13): only a NEW account becomes someone's invited friend — an old account opening a link
    // (which then qualified at once on its old listens) was the cheapest "dummy invite".
    if(class_exists('InviteGuardService')&&!InviteGuardService::isNewAccount($db,(int)$invited['id']))return;
    try{$db->prepare('INSERT INTO hf_referrals(inviter_user_id,invited_user_id,created_at) VALUES(?,?,NOW())')->execute([$inviter,(int)$invited['id']]);}catch(PDOException $e){if($e->getCode()!=='23000')throw$e;}
}

function hfRequireUser(): array
{
    $user = hfCurrentUser();
    if (!$user) hfJson(['success' => false, 'error' => ['code' => 'AUTH_REQUIRED', 'message' => 'Open Hearnify from Telegram.']], 401);
    return $user;
}

function hfDisplayName(array $user): string
{
    if (!empty($user['username'])) return '@' . $user['username'];
    if (!empty($user['first_name'])) return $user['first_name'];
    return 'Listener ' . substr((string) ($user['telegram_id'] ?? '00000'), -5);
}

function hfTelegramBotApi(string $method, array $payload): array
{
    $token = trim((string) hfConfig('telegram_bot_token', ''));
    if ($token === '') throw new RuntimeException('HEARNIFY_BOT_NOT_CONFIGURED');
    $url = 'https://api.telegram.org/bot' . $token . '/' . rawurlencode($method);
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if (!is_string($body)) throw new RuntimeException('TELEGRAM_PAYLOAD_FAILED');
    if (function_exists('curl_init')) {
        $curl=curl_init($url);
        curl_setopt_array($curl,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10]);
        $raw=curl_exec($curl);$status=(int)curl_getinfo($curl,CURLINFO_HTTP_CODE);$error=curl_error($curl);curl_close($curl);
        if(!is_string($raw)||$raw===''||$status<200||$status>=300){error_log('Hearnify Telegram API transport: HTTP '.$status.' '.$error);throw new RuntimeException('TELEGRAM_SHARE_UNAVAILABLE');}
    } else {
        $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\n",'content'=>$body,'timeout'=>10,'ignore_errors'=>true]]);
        $raw=@file_get_contents($url,false,$context);
        if(!is_string($raw)||$raw==='')throw new RuntimeException('TELEGRAM_SHARE_UNAVAILABLE');
    }
    $decoded=json_decode($raw,true);
    if(!is_array($decoded)||empty($decoded['ok'])||!is_array($decoded['result']??null)){error_log('Hearnify Telegram API rejected '.$method.': '.(string)($decoded['description']??'unknown'));throw new RuntimeException('TELEGRAM_SHARE_UNAVAILABLE');}
    return $decoded['result'];
}

function hfPrepareInviteShare(array $user): array
{
    $telegramId=(int)($user['telegram_id']??0);
    if($telegramId<=0)throw new RuntimeException('TELEGRAM_USER_REQUIRED');
    /* One managed share design for every app. This returns a real photo message
       with a direct Hearnify bot button instead of a waizearn.com preview URL. */
    $shared=dirname(__DIR__).'/shared/share-previews.php';
    $bots=dirname(__DIR__).'/learnify/bot_functions.php';
    if(is_file($bots))require_once $bots;
    if(is_file($shared))require_once $shared;
    // ?startapp= opens the Mini App itself; hfAttachReferral reads the same
    // ref_<id> from start_param, so attribution is unchanged.
    if(function_exists('waizPrepareTelegramShare'))return waizPrepareTelegramShare('hearnify',$telegramId,'ref_'.$telegramId);
    $botUsername=preg_replace('/[^A-Za-z0-9_]/','',(string)hfConfig('telegram_bot_username','HearnifyBot'))?:'HearnifyBot';
    $inviteUrl='https://t.me/'.$botUsername.'?start=ref_'.$telegramId;
    $message="🎧 Listen and earn with me on Hearnify!\n\nDiscover music, save favorites and playlists, and earn free listening rewards.\n\nOpen my invite:\n{$inviteUrl}";
    $result=hfTelegramBotApi('savePreparedInlineMessage',[
        'user_id'=>$telegramId,
        'result'=>[
            'type'=>'article','id'=>'hf_invite_'.substr(hash('sha256',$telegramId.'|'.microtime(true)),0,24),'title'=>'Invite to Hearnify','description'=>'Share your personal Hearnify invite',
            'input_message_content'=>['message_text'=>$message,'link_preview_options'=>['is_disabled'=>false]],
            'reply_markup'=>['inline_keyboard'=>[
                [['text'=>'🎧 Open Hearnify','url'=>$inviteUrl]],
                [['text'=>'Copy invite link','copy_text'=>['text'=>$inviteUrl]]],
            ]],
        ],
        // People only, like every other share (Announcements › Share previews › Recipients).
        'allow_user_chats'=>true,'allow_bot_chats'=>false,'allow_group_chats'=>false,'allow_channel_chats'=>false,
    ]);
    return ['prepared_message_id'=>(string)$result['id'],'expires_at'=>(int)($result['expiration_date']??0),'invite_url'=>$inviteUrl,'share_text'=>$message];
}

/** Retired 2026-10-23: withdrawals have no invite or listening gate — they are paid in order from the payout fund
    (QueueService). This used to force the old gate values back on; it now does nothing. */
function hfRestoreWithdrawalRequirements(PDO $db): void
{
    return;
    if ($db->inTransaction()) return;
    $marker = 'payout_requirements_restored_v1';
    $q = $db->prepare('SELECT setting_value FROM hf_reward_settings WHERE setting_key=?');
    $q->execute([$marker]);
    if ($q->fetchColumn() !== false) return;
    $db->beginTransaction();
    try {
        $claim = $db->prepare("INSERT IGNORE INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,'1','int',NOW())");
        $claim->execute([$marker]);
        if ($claim->rowCount() !== 1) { $db->commit(); return; }
        $restore = ['queue_gate_base_php'=>600,'queue_gate_invites'=>300,'queue_gate_songs'=>20000,
            'queue_gate_qualified_only'=>1,'queue_song_seconds'=>180];
        $rows = $db->query("SELECT setting_key,setting_value FROM hf_reward_settings
            WHERE setting_key IN ('queue_gate_base_php','queue_gate_invites','queue_gate_songs','queue_gate_qualified_only','queue_song_seconds') FOR UPDATE")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (count($rows) === count($restore) && count(array_filter($rows, static fn($v) => is_numeric($v) && (float) $v === 0.0)) === count($restore)) {
            $save = $db->prepare("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,?,?,NOW())
                ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_at=NOW()");
            $save->execute(['payout_requirements_restore_backup_v1',json_encode($rows,JSON_THROW_ON_ERROR),'json']);
            foreach ($restore as $key=>$value) $save->execute([$key,(string) $value,'int']);
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function hfSettings(): array
{
    // A bootstrap uses settings in several services.  Re-querying the complete
    // settings table (and its one-time migration marker) for each service was
    // enough to make a slow shared database turn one app open into a timeout.
    // Settings are intentionally stable for one HTTP request; the next request
    // sees an operator's dashboard change immediately.
    static $resolved = null;
    // CLI regression/maintenance jobs commonly update a setting and read it
    // again in the same process. Keep request coalescing for the web app, but
    // do not make command-line maintenance observe stale configuration.
    if (PHP_SAPI !== 'cli' && is_array($resolved)) return $resolved;
    $defaults = [
        // Economy v3 (2026-11-30): a listening minute shows no ad, so it pays a token 5 (was 25); daily login 5 (was 25).
        'listen_cycle_seconds' => 60, 'points_per_listen_cycle' => 5,
        'daily_target_cycles' => 5, 'daily_max_reward_cycles' => 15,
        'ph_points_per_php' => 1500, 'intl_points_per_usd' => 100000,
        'minimum_redeem_points' => 450000, 'golden_minute_rate' => 0.01,
        'currency_display'=>'PHP','daily_login_points'=>5,
        // Cash Vault residue removed 2026-09-04. Thirteen keys — cash_to_points_rate,
        // cash_conversion_*, encore_boost_*, golden_hour_*, vault_*, streak_shield_*,
        // fragment_forge_* — survived the Vault's retirement as defaults that NO
        // service read and as dashboard dials that changed nothing. Verified by
        // searching every service, api and asset for each key: zero readers.
        // (`golden_minute_rate` above is a different thing and is still live —
        // it is the Golden cycle roll in ListeningService.)
        'ranking_bots_enabled'=>0,
        // Rewarded-ad governor (AdGateService). ad_daily_cap is an optional extra
        // Hearnify ceiling (0 = none); the per-player limit of 200 ads a day is
        // set in Ad Management (2026-11-06) and the lower of the two applies.
        'ad_gate_enabled'=>1,'ad_daily_cap'=>0,'ad_min_gap_seconds'=>0,'ad_min_watch_ms'=>2500,
        'ad_gap_daily_ads'=>120,'ad_gap_library_add'=>60,'library_ad_enabled'=>1,
        // Legacy ad-recoupment fields remain only for older records.
        'recoup_enabled'=>0,'recoup_ads_per_php'=>17,'recoup_roster_weight'=>100,
        'recoup_own_cap_percent'=>100,
        // ---- PAYOUT LINE (QueueService, 2026-10-23) ----
        // Requests are paid first come, first served from the payout fund: every confirmed
        // rewarded ad adds ₱1 / queue_fund_ads_per_php (20,000 ads = ₱600), plus the
        // operator's recorded top-ups. The old invite / listening gate keys below are unused.
        'queue_fund_ads_per_php'=>'33.3333','queue_fund_topup_php'=>'0',
        'hearn_tiers_php'=>'',
        'queue_jump_streak'=>0,
        'queue_auto_hours'=>0,
        'queue_auto_max_steps'=>0,
        'queue_bonus_php'=>0,'queue_bonus_every'=>0,'queue_bonus_max'=>0,
        'queue_gate_base_php'=>600,'queue_gate_invites'=>300,'queue_gate_songs'=>20000,
        'queue_gate_qualified_only'=>1,'queue_song_seconds'=>180,
        // ---- STREAK AS A CURRENCY (StreakService) ----
        // The converter under the Hearn Cash balance, and the absence rule that
        // wipes the balance. Warn on day 3, reset on day 5 — see
        // StreakService::absenceResetDays() for why those two days.
        'streak_convert_cost'=>5,'streak_convert_php'=>110,
        'streak_absence_warn_days'=>3,'streak_absence_reset_days'=>5,
        // What one daily check-in adds to the spendable balance.
        'checkin_streak'=>1,
        // ---- PAYOUT FEE ----
        // What the wallet provider costs, per method, in PESOS. Shown to the
        // player BEFORE they confirm and recorded on the row.
        'fee_gcash'=>10,'fee_maya'=>10,'fee_gotyme'=>10,'fee_paypal'=>25,'fee_default'=>10,
        // ---- AUDIUS CATALOGUE (listener uploads were removed 2026-09-11) ----
        // audius_featured: the operator's own music, first in every queue — one
        // handle, profile URL or playlist:ID per line. audius_account_*: the
        // account connected with "Log in with Audius" (dashboard → Music).
        'audius_enabled'=>1,'audius_featured'=>'','audius_account_id'=>'','audius_account_handle'=>'','audius_account_name'=>'',
        // ---- RANKINGS ----
        // Weekly Listening Chart (own verified minutes, Mon–Sun) and the Monthly
        // Invite League (qualified friends + their minutes). *_autopay pays the
        // prizes by itself the first time anyone opens the app after a period ends.
        'chart_weekly_enabled'=>1,'chart_weekly_autopay'=>1,'league_monthly_autopay'=>1,
        'withdraw_feed_enabled'=>1,'withdraw_feed_interval'=>30,
        'energy_max'=>15,'energy_regen_minutes'=>120,'energy_ad_reward'=>1,'energy_ad_daily_max'=>10,
        'boost_window_minutes'=>3,'boost_daily_limit'=>5,
        // ---- GET CODE / "Sound Code" (GetCodeService) ----
        // A code cut into fragments, each one buried in a DIFFERENT track and
        // surfaced by verified listening. Deliberately not
        // Learnify's shortener funnel: this one is paid for by listening that
        // was already happening, so it costs nothing to run and cannot be
        // farmed by a client timer.
        //
        // getcode_fragments × getcode_fragment_length is the printed code, so 4
        // × 3 reads as ABC-DEF-GHJ-KLM. Raising the fragment count is the dial
        // that makes a code more work; raising the reward is the one that makes
        // it worth more. getcode_reward_php is in PESOS and is converted to the
        // listener's currency on the way out, like every other amount here.
        'getcode_enabled'=>1,'getcode_fragments'=>4,'getcode_fragment_length'=>3,
        'getcode_reward_points'=>2500,'getcode_reward_php'=>0,
        // Optional spendable-streak bonus for a finished code; off by default.
        'getcode_reward_streak'=>0,
        'getcode_expiry_minutes'=>180,'getcode_cooldown_minutes'=>60,
        'getcode_daily_limit'=>3,'getcode_require_ad'=>1,
        // ---- ADMIN ACCESS ----
        // Read by AccessGuardService. admin_demo_ids is how the operator gets
        // into a CLOSED app from their own phone — the dashboard has written
        // these three for a while, and until now nothing read any of them.
        'admin_demo_bypass'=>1,'admin_demo_ids'=>'','admin_stage_badge_side'=>'right',
        // ---- TRICKS ----
        // The card list itself lives in hf_tricks; this only says whether the
        // button is on the home screen at all.
        'tricks_enabled'=>1,
        // ---- PULSE (PulseService, 2026-10-02) ----
        // The 60-second rhythm run. A completed run counts for missions even
        // when its optional reward is skipped; collection controls rank and XP.
        'pulse_enabled'=>1,'pulse_duration'=>60,'pulse_daily_runs'=>10,'pulse_bpm_min'=>84,'pulse_bpm_max'=>100,
        // The GRADE decides the points (2026-10-03); the SCORE decides the rank.
        'pulse_reward_s'=>45,'pulse_reward_a'=>35,'pulse_reward_b'=>26,'pulse_reward_c'=>18,'pulse_reward_d'=>10,
        'pulse_xp_s'=>30,'pulse_xp_a'=>24,'pulse_xp_b'=>18,'pulse_xp_c'=>12,'pulse_xp_d'=>8,
        // Power-ups and extra runs: one rewarded ad each.
        'pulse_boost_enabled'=>1,'pulse_boost_mult'=>2,'pulse_shield_enabled'=>1,'pulse_shield_misses'=>5,'pulse_extra_runs'=>5,
        // Weekly boards: Solo (everyone) and Friends (friends invited this week).
        'pulse_weekly_enabled'=>1,'pulse_weekly_autopay'=>1,
        'pulse_friends_enabled'=>1,'pulse_friends_autopay'=>1,'pulse_friends_min_invites'=>2,
        'pulse_invites_enabled'=>1,
        // Hearn Cash per collected run (pesos): lowest score → min, perfect run → max.
        'pulse_cash_enabled'=>1,'pulse_cash_min'=>5,'pulse_cash_max'=>10,
        // ---- LISTENING TOUR (TourService) — replaces the listening chart ----
        'tour_enabled'=>1,'tour_lucky_enabled'=>1,'tour_lucky_mult'=>2,
        // ---- GIFT DROP (GiftService) ----
        'gift_enabled'=>1,'gift_idle_seconds'=>120,'gift_interval_seconds'=>300,'gift_decline_cooldown'=>600,
        'gift_first_delay'=>90,'gift_daily_offers'=>8,'gift_daily_claims'=>6,
        'gift_points_min'=>25,'gift_points_max'=>50,'gift_cash_php'=>5,'gift_cash_chance'=>2,
        'gift_cash_daily_max'=>1,'gift_cash_budget_day'=>150,'gift_offer_ttl'=>600,
    ];
    if (!hfHasDatabase()) return $resolved = $defaults;
    try {
        $settingsDb = getHearnifyDB();
        if (!defined('HEARNIFY_DASHBOARD_READ_ONLY') || !HEARNIFY_DASHBOARD_READ_ONLY) hfRestoreWithdrawalRequirements($settingsDb);
        // One-time unit migration to listening minutes. The marker prevents
        // later operator choices being overwritten on every request.
        $minuteMarker = $settingsDb->query("SELECT setting_value FROM hf_reward_settings WHERE setting_key='minute_energy_v2'")->fetchColumn();
        if ($minuteMarker === false && (!defined('HEARNIFY_DASHBOARD_READ_ONLY') || !HEARNIFY_DASHBOARD_READ_ONLY)) {
            $saveMinute = $settingsDb->prepare("INSERT INTO hf_reward_settings(setting_key,setting_value,value_type,updated_at) VALUES(?,?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_at=NOW()");
            foreach ([['energy_max','15','int'],['energy_regen_minutes','120','int'],['energy_ad_reward','1','int']] as $setting) $saveMinute->execute($setting);
            $hasEnergy = (int) $settingsDb->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='hf_energy'")->fetchColumn();
            if ($hasEnergy) $settingsDb->exec('UPDATE hf_energy SET energy=LEAST(15,energy), last_regen_at=IF(energy>=15,NOW(),last_regen_at)');
            $saveMinute->execute(['minute_energy_v2','1','int']);
        }
        // Economy v3 (owner, 2026-11-30: rewards that fit "3,000 ads ≈ $1"), applied once on upload, before the settings
        // are read so this request already sees the safe amounts (shared/reward-defaults-v3.php; never raises a value).
        if ((!defined('HEARNIFY_DASHBOARD_READ_ONLY') || !HEARNIFY_DASHBOARD_READ_ONLY) && !$settingsDb->inTransaction()
            && $settingsDb->query("SELECT 1 FROM hf_reward_settings WHERE setting_key='reward_defaults_v3'")->fetchColumn() === false) {
            require_once dirname(__DIR__) . '/shared/reward-defaults.php';
            waizRewardDefaultsHearnify($settingsDb);
        }
        $rows = $settingsDb->query('SELECT setting_key, setting_value FROM hf_reward_settings')->fetchAll();
        foreach ($rows as $row) $defaults[$row['setting_key']] = is_numeric($row['setting_value']) ? (float) $row['setting_value'] : $row['setting_value'];
    } catch (Throwable $e) { error_log('Hearnify settings load: ' . $e->getMessage()); }
    return $resolved = $defaults;
}

/**
 * Is the Audius catalogue on? Both switches must allow it: the config one
 * (env HEARNIFY_MUSIC_PROVIDER_ENABLED, on by default) and the dashboard one
 * (hf_reward_settings.audius_enabled).
 */
function hfAudiusEnabled(): bool
{
    static $on = null;
    if ($on !== null) return $on;
    if (!hfConfig('music_provider_enabled', true)) return $on = false;
    return $on = (int) (hfSettings()['audius_enabled'] ?? 1) === 1;
}

/**
 * The Audius OAuth redirect URIs. Both `public` and `local` must be listed
 * under Redirect URIs in the Audius developer app; `current` is the one this
 * dashboard will actually send (it differs only on an unexpected host, e.g.
 * www.), and the Music Provider page prints it so it can be added too.
 */
function hfAudiusCallbackUrls(): array
{
    $path   = '/dashboard/api/hearnify/audius-callback.php';
    $public = 'https://waizearn.com' . $path;
    $local  = 'http://localhost/waiz' . $path;
    $host   = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '' || !preg_match('/^[a-z0-9.-]+(:\d+)?$/', $host)) return ['public' => $public, 'local' => $local, 'current' => $public];
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
           || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    // Live the dashboard sits at /dashboard/, locally at /waiz/dashboard/.
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $at     = strpos($script, '/dashboard/');
    $prefix = $at === false ? '' : substr($script, 0, $at);
    return ['public' => $public, 'local' => $local, 'current' => ($https ? 'https' : 'http') . '://' . $host . $prefix . $path];
}

/** Load the shared locale engine once; never fatal if the file is missing. */
function hfLocaleEngine(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $path = dirname(__DIR__) . '/waiz-locale.php';
    if (is_file($path)) require_once $path;
}

/**
 * The player's money view. Currency follows the detected country through the
 * shared engine; language affects translation independently.
 */
function hfPreferredLanguage(array $user): string
{
    hfLocaleEngine();
    $saved = strtolower(trim((string) ($user['language'] ?? $user['language_code'] ?? '')));
    return isset(waizLanguageTable()[$saved]) ? $saved : 'english';
}

/**
 * A listener's own choices (2026-11-26), added to hf_users on the first save: language_chosen — they picked their
 * language, so instructions and "How it works" follow it — and display_currency — the money sign on their balances
 * ('' = the country's). Display only: payouts keep hfLocalePayload()'s currency.
 */
function hfEnsurePrefColumns(): void
{
    static $done = false;
    if ($done || !hfHasDatabase()) return;
    $done = true;
    try {
        $db = getHearnifyDB();
        $cols = array_column($db->query('SHOW COLUMNS FROM hf_users')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        if (!in_array('language_chosen', $cols, true)) $db->exec('ALTER TABLE hf_users ADD COLUMN language_chosen TINYINT(1) NOT NULL DEFAULT 0');
        if (!in_array('display_currency', $cols, true)) $db->exec("ALTER TABLE hf_users ADD COLUMN display_currency VARCHAR(3) NOT NULL DEFAULT ''");
    } catch (Throwable $e) { error_log('Hearnify pref columns: ' . $e->getMessage()); }
}

/** The money sign the listener picked for their balances, or '' to follow the country. */
function hfDisplayCurrency(array $user): string
{
    hfLocaleEngine();
    return function_exists('waizValidDisplayCurrency') ? waizValidDisplayCurrency((string) ($user['display_currency'] ?? '')) : '';
}

/** The money the listener SEES on balances: their pick, else the country's (hfLocalePayload). Display only. */
function hfDisplayLocale(array $user): array
{
    $loc = hfLocalePayload($user);
    $pick = hfDisplayCurrency($user);
    $extra = ['payout_currency' => (string) $loc['currency'], 'picked' => $pick];
    if ($pick === '' || $pick === $loc['currency'] || !function_exists('waizCurrency')) return $loc + $extra;
    $c = waizCurrency($pick);
    return array_replace($loc, ['currency' => $pick, 'symbol' => (string) $c['symbol'], 'pos' => (string) $c['pos'], 'space' => (bool) $c['space'],
        'decimals' => (int) $c['dec'], 'rate' => (float) $c['rate'], 'step' => (float) $c['step'], 'flag_cc' => waizCurrencyFlagCode($pick)]) + $extra;
}

function hfCashEquivalent(array $user, array $settings, ?string $displayCurrency = null): array
{
    hfLocaleEngine();
    $country = hfUserCountry($user);
    // English by default, money by country. See the note above.
    $lang = hfPreferredLanguage($user);
    if (!function_exists('waizResolveAppLocale')) {
        $isPh = $country === 'PH';
        return ['currency' => $isPh ? 'PHP' : 'USD', 'symbol' => $isPh ? '₱' : '$', 'value' => (float) ($user['cash_balance'] ?? 0)];
    }
    $loc = waizResolveAppLocale($lang, $country);
    // The balances' money sign the listener picked (2026-11-26) — the same value in another currency.
    if ($displayCurrency !== null && $displayCurrency !== '' && waizCurrencyExists($displayCurrency)) {
        $loc = ['currency' => strtoupper($displayCurrency), 'symbol' => (string) waizCurrency($displayCurrency)['symbol']] + $loc;
    }
    $currency = (string) $loc['currency'];
    $phpValue = (float) ($user['cash_balance'] ?? 0);
    $display = waizMoneyDisplay($phpValue, 'PHP', $currency);
    // Hearn Cash v2 (2026-11-19): balances are cents now, and the shared display step shows US dollars whole ($0.25 → $0).
    if (class_exists('HearnRunService') && HearnRunService::on() && function_exists('waizCashMoneyLabel')) {
        $m = waizCashMoneyLabel($phpValue, $currency, 'nearest');
        $display = ['amount' => $m['amount'], 'label' => $m['label']];
    }
    return [
        'currency' => $currency,
        'symbol'   => $loc['symbol'],
        'value'    => $display['amount'],
        'label'    => $display['label'],
        'base_php' => $phpValue,
    ];
}

/**
 * The player's country, detected and cached on the row.
 *
 * Connection headers apply immediately; IP lookups retry every six hours,
 * using the same cadence as Learnify and PaldEarn. Apps agree about where
 * somebody is. Never guesses: an undetectable country stays empty and
 * waizResolveAppLocale() decides what that means, rather than this quietly
 * pretending everyone is in the Philippines.
 */
function hfUserCountry(array $user): string
{
    static $cache = [];
    $uid = (int) ($user['id'] ?? 0);
    if (isset($cache[$uid])) return $cache[$uid];

    hfLocaleEngine();
    $hint = function_exists('waizRequestCountryHint') ? waizRequestCountryHint() : '';
    if ($hint !== '') {
        // A current connection signal wins over signup/session data immediately.
        if ($uid > 0 && strtoupper((string) ($user['country_code'] ?? '')) !== $hint && hfHasDatabase()) {
            try {
                $db = getHearnifyDB();
                if (!$db->inTransaction()) $db->prepare('UPDATE hf_users SET country_code = ? WHERE id = ?')->execute([$hint, $uid]);
            } catch (Throwable $e) { error_log('hfUserCountry cache: ' . $e->getMessage()); }
        }
        if (isset($_SESSION['hf_user'])) $_SESSION['hf_user']['country_code'] = $hint;
        return $cache[$uid] = $hint;
    }

    $stored = strtoupper(trim((string) ($user['country_code'] ?? '')));
    $known  = (bool) preg_match('/^[A-Z]{2}$/', $stored);
    if ($uid <= 0 || !hfHasDatabase()) return $cache[$uid] = ($known ? $stored : '');

    // CLI has no request to geolocate, and a transaction must not be extended
    // by a network call.
    if (PHP_SAPI === 'cli') return $cache[$uid] = ($known ? $stored : '');

    try {
        $db = getHearnifyDB();
        if ($db->inTransaction()) return $cache[$uid] = ($known ? $stored : '');
        $column = $db->query("SHOW COLUMNS FROM hf_users LIKE 'geo_checked_at'")->fetch();
        if (!$column) {
            try { $db->exec('ALTER TABLE hf_users ADD COLUMN geo_checked_at DATETIME NULL'); }
            catch (Throwable $e) {
                if (!$db->query("SHOW COLUMNS FROM hf_users LIKE 'geo_checked_at'")->fetch()) throw $e;
            }
        }
        $st = $db->prepare('SELECT country_code, geo_checked_at FROM hf_users WHERE id = ? LIMIT 1');
        $st->execute([$uid]);
        $row = $st->fetch(PDO::FETCH_ASSOC) ?: [];
        $cc  = strtoupper(trim((string) ($row['country_code'] ?? '')));
        $known = (bool) preg_match('/^[A-Z]{2}$/', $cc);
        $checked = strtotime((string) ($row['geo_checked_at'] ?? '')) ?: 0;
        $ttl = 6 * 3600;
        if ($checked && (time() - $checked) < $ttl) return $cache[$uid] = ($known ? $cc : '');

        hfLocaleEngine();
        $fresh = function_exists('waizDetectCountryShared') ? waizDetectCountryShared() : '';
        $db->prepare('UPDATE hf_users SET country_code = ?, geo_checked_at = NOW() WHERE id = ?')
           ->execute([$fresh !== '' ? $fresh : ($known ? $cc : null), $uid]);
        return $cache[$uid] = ($fresh !== '' ? $fresh : ($known ? $cc : ''));
    } catch (Throwable $e) {
        error_log('hfUserCountry: ' . $e->getMessage());
        return $cache[$uid] = ($known ? $stored : '');
    }
}

/** Formatting rules the client needs so its chips match the server exactly. */
/**
 * Listening-minute energy: one unit funds one verified 60-second reward cycle.
 *
 * Counted with CURDATE() — the DATABASE's idea of today — because that is what
 * ListeningService::claim() enforces the limit against. Using PHP's date()
 * here would put the meter and the gate on two different clocks, and on this
 * host they genuinely disagree (the connection runs +08:00, PHP does not).
 */
function hfSongEnergy(array $user): array
{
    /*
     * ONE owner of the pool, so the meter, the claim gate and the top-up sheet
     * can never disagree about how many songs are left.
     *
     * EnergyService::state() THROWS when it cannot read the pool — correct on
     * the spend and top-up paths, where quietly assuming a full pool would give
     * away songs nobody paid for. Here it is only feeding a meter, and this
     * function is called while building the bootstrap payload: letting it throw
     * would turn one unreadable widget into an app that will not open at all.
     * So the meter degrades and says nothing, and the app still boots.
     */
    try {
        return EnergyService::state($user);
    } catch (Throwable $e) {
        error_log('Hearnify energy meter: ' . $e->getMessage());
        return ['energy' => 0, 'max' => EnergyService::max(), 'full' => false,
                'unavailable' => true, 'next_in' => 0, 'next_label' => '',
                'ad_ready' => false, 'ad_in' => 0, 'ad_in_label' => '',
                'ads_left' => 0, 'ads_cap' => 0,
                'points_each' => (int) (hfSettings()['points_per_listen_cycle'] ?? 25)];
    }
}

function hfLocalePayload(array $user): array
{
    hfLocaleEngine();
    $country = hfUserCountry($user);
    // English by default, money by country. See the note above.
    $lang = hfPreferredLanguage($user);
    if (!function_exists('waizResolveAppLocale')) {
        return ['currency' => 'PHP', 'symbol' => '₱', 'pos' => 'before', 'space' => false, 'decimals' => 2, 'language' => 'english', 'rtl' => false];
    }
    $loc = waizResolveAppLocale($lang, $country);
    $previews = [];
    foreach (waizLanguageTable() as $key => $_row) $previews[$key] = waizResolveAppLocale($key, $country);
    $currencies = waizCurrencyTable();
    return [
        'currency' => $loc['currency'],
        'symbol'   => $loc['symbol'],
        'pos'      => $loc['pos'],
        'space'    => $loc['space'],
        'decimals' => (int) $currencies[$loc['currency']]['dec'],
        'rate' => (float) $loc['rate'], 'step' => (float) $loc['step'],
        'minimum_php' => (int) hfSettings()['minimum_redeem_points'] / max(0.01, (float) hfSettings()['ph_points_per_php']),
        'country' => $loc['country'], 'detected_country' => $country, 'flag_cc' => $loc['flag_cc'],
        'currencies' => $currencies, 'language_previews' => $previews,
        'language' => $loc['language'],
        'code' => $loc['code'],
        'rtl'      => $loc['rtl'],
        'auto'     => $loc['auto'],
    ];
}

function hfMaskPayout(string $value): string
{
    $value=trim($value); $length=mb_strlen($value);
    if(str_contains($value,'@')){[$name,$domain]=explode('@',$value,2);return mb_substr($name,0,1).'***@'.$domain;}
    if($length<=4)return str_repeat('*',$length);
    return mb_substr($value,0,2).str_repeat('*',max(3,$length-5)).mb_substr($value,-3);
}

/**
 * Key material for payout encryption: HEARNIFY_ENCRYPTION_KEY from the environment, else the key the dashboard
 * created on this server (protected/hearnify.payout-key.php — never in the code or in the uploaded folder).
 * '' while neither exists.
 */
function hfPayoutKeyMaterial(): string
{
    static $material = null;
    if ($material !== null) return $material;
    $material = trim((string) getenv('HEARNIFY_ENCRYPTION_KEY'));
    if ($material === '') {
        $file = defined('HEARNIFY_PAYOUT_KEY_FILE') ? (string) HEARNIFY_PAYOUT_KEY_FILE : dirname(__DIR__) . '/protected/hearnify.payout-key.php';
        if (is_file($file)) { $v = require $file; $material = trim(is_string($v) ? $v : (string) ($v['key'] ?? '')); }
    }
    return $material;
}

function hfEncryptPayout(string $value): string
{
    $keyMaterial=hfPayoutKeyMaterial();
    // No key on this server yet (2026-10-22): the cash-out still goes through. Until now every Hearnify cash-out
    // failed here on the live site because nothing set the key. The destination is stored in the marked plain
    // form the dashboard reads ("plain:" + base64) — the rule Tracearn follows — and the Redeem center offers the
    // operator a one-click "Create payout key"; requests made after that are encrypted.
    if($keyMaterial==='' && !hfIsDevelopment()){error_log('Hearnify payout stored without encryption: no payout key on this server.');return 'plain:'.base64_encode($value);}
    $key=hash('sha256',$keyMaterial!==''?$keyMaterial:'development-only-key',true);$iv=random_bytes(12);$tag='';
    $cipher=openssl_encrypt($value,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'hearnify-payout-v1');
    if($cipher===false)throw new RuntimeException('PAYOUT_ENCRYPTION_FAILED');
    return base64_encode($iv.$tag.$cipher);
}

/** Payout QR codes (2026-10-22): shared/payout-qr.php, plus the column Hearnify's two payout tables need. */
function hfPayoutQrLib(): void
{
    require_once dirname(__DIR__) . '/shared/payout-qr.php';
}

function hfPayoutQrEnsure(PDO $db): bool
{
    hfPayoutQrLib();
    $a = waizPayoutQrEnsureColumn($db, 'hf_redemptions', 'payout_qr');
    $b = waizPayoutQrEnsureColumn($db, 'hf_cash_queue', 'payout_qr');
    return $a && $b;
}

/**
 * The QR a cash-out pays to, or '' for typed details. A newly uploaded image
 * wins; otherwise the player's latest QR for this method is used again. Call it
 * before a transaction opens — it can write the file and add the columns.
 */
function hfPayoutQrResolve(array $user, string $method, array $input): string
{
    if ((string) ($input['payout_mode'] ?? '') !== 'qr') return '';
    if (!hfHasDatabase()) throw new DomainException('DATABASE_REQUIRED');
    $db = getHearnifyDB();
    if (!hfPayoutQrEnsure($db)) throw new DomainException('QR_UNAVAILABLE');
    $image = trim((string) ($input['qr_image'] ?? ''));
    if ($image !== '') {
        try { return waizPayoutQrStore('hearnify', $image)['path']; }
        catch (DomainException $e) { throw new DomainException('QR_INVALID'); }
    }
    $saved = hfPayoutQrSaved((int) ($user['id'] ?? 0), false)[$method] ?? '';
    if ($saved === '') throw new DomainException('QR_REQUIRED');
    return $saved;
}

/** The player's latest QR per method: URLs for the app, or stored paths for the server. */
function hfPayoutQrSaved(int $uid, bool $urls = true): array
{
    if ($uid <= 0 || !hfHasDatabase()) return [];
    hfPayoutQrLib();
    $out = [];
    try {
        $db = getHearnifyDB();
        foreach (['hf_redemptions', 'hf_cash_queue'] as $table) {
            $q = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
            $q->execute([$table, 'payout_qr']);
            if (!$q->fetchColumn()) continue;
            $st = $db->prepare("SELECT method, payout_qr FROM {$table} WHERE user_id = ? AND payout_qr IS NOT NULL AND payout_qr <> '' ORDER BY id DESC LIMIT 20");
            $st->execute([$uid]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $m = (string) $r['method'];
                if (isset($out[$m]) || !waizPayoutQrExists((string) $r['payout_qr'])) continue;
                $out[$m] = $urls ? waizPayoutQrPublicUrl((string) $r['payout_qr']) : (string) $r['payout_qr'];
            }
        }
    } catch (Throwable $e) { error_log('hfPayoutQrSaved: ' . $e->getMessage()); }
    return $out;
}

/* Points back for a payout review (2026-11-04, shared/payout-reviews.php): the signed offer amount, once, for any
   honest rating written from the link in the payout receipt. The claim sits in the platform database; the
   credit goes through PointService with a unique ledger reference, so a retry after a failed "credited"
   mark finds DUPLICATE_REFERENCE and can never pay twice. */
function hfSettleReviewPointsBack(int $uid): array
{
    if ($uid <= 0 || !hfHasDatabase()) return [];
    try {
        require_once dirname(__DIR__) . '/shared/app-dbs.php';
        require_once dirname(__DIR__) . '/shared/payout-reviews.php';
        $main = waizMainPdo();
        if (!$main) return [];
        $out = [];
        foreach (waizPayoutReviewPending($main, 'hearnify', $uid) as $c) {
            $id = (int) $c['id'];
            try {
                (new PointService())->credit($uid, (int) $c['points'], 'review_points_back', 'review_points_back:' . $id);
                $out[] = ['points' => (int) $c['points'], 'redeem_id' => (int) $c['redeem_id']];
            } catch (DomainException $e) {
                if ($e->getMessage() !== 'DUPLICATE_REFERENCE') { waizPayoutReviewMarkFailed($main, $id, $e->getMessage()); continue; }
            } catch (Throwable $e) {
                waizPayoutReviewMarkFailed($main, $id, $e->getMessage());
                error_log('hearnify review points back: ' . $e->getMessage());
                continue;
            }
            waizPayoutReviewMarkCredited($main, $id);
        }
        return $out;
    } catch (Throwable $e) {
        error_log('hearnify review points back: ' . $e->getMessage());
        return [];
    }
}
/* The listener's own payout review (2026-11-04), shown in the profile; null when there is none. */
function hfMyPayoutReview(int $uid): ?array
{
    if ($uid <= 0) return null;
    try {
        require_once dirname(__DIR__) . '/shared/app-dbs.php';
        require_once dirname(__DIR__) . '/shared/payout-reviews.php';
        $main = waizMainPdo();
        if (!$main) return null;
        $r = waizPayoutReviewMine($main, 'hearnify', $uid);
        if (!$r) return null;
        $c = waizPayoutReviewClaim($main, 'hearnify', $uid);
        return ['stars' => (int) $r['stars'], 'title' => (string) $r['title'], 'body' => (string) $r['body'], 'status' => (string) $r['status'],
                'date' => substr((string) $r['created_at'], 0, 10), 'points_back' => $c ? (int) $c['points'] : 0, 'points_state' => $c ? (string) $c['state'] : ''];
    } catch (Throwable $e) {
        error_log('hearnify my review: ' . $e->getMessage());
        return null;
    }
}
function hfBootstrapState(array $user): array
{
    $settings = hfSettings();
    // Points back for a payout review written on the website (2026-11-04): credited before the balances are read.
    $reviewBack = hfSettleReviewPointsBack((int) ($user['id'] ?? 0));
    // Creates the streak_balance column on a host that has not seen this build.
    // Deliberately NOT folded into the SELECT below: that query is the one every
    // request depends on, and a column that an ALTER failed to add would take
    // the whole app down rather than one widget. StreakService::balance() reads
    // it behind its own try/catch instead.
    if(class_exists('StreakService'))StreakService::ensureSchema();
    $pointHold = [];
    if(hfHasDatabase()){
        ProgressionService::login($user);
        try {
            $pointHold=PointHoldService::state((int)($user['id']??0));
        } catch (Throwable $e) {
            // The hold ledger is an optional wallet panel. A schema/permission
            // issue there must not prevent the listener shell from booting;
            // reward and redemption endpoints still fail closed on the ledger.
            error_log('Hearnify point-hold bootstrap: '.$e->getMessage());
            $pointHold=['available'=>false];
        }
        $fresh=getHearnifyDB()->prepare('SELECT points_balance AS points,tickets_balance AS tickets,cash_balance,login_streak FROM hf_users WHERE id=?');$fresh->execute([(int)$user['id']]);$user=array_replace($user,$fresh->fetch()?:[]);$_SESSION['hf_user']=array_replace($_SESSION['hf_user']??[],$user);
    }
    $user['country_code'] = hfUserCountry($user);
    $user['currency_code'] = hfLocalePayload($user)['currency'];
    return [
        'auth_token' => hfIssueAuthToken($user),
        'review_points_back' => $reviewBack,
        'my_review' => hfMyPayoutReview((int) ($user['id'] ?? 0)),
        // The Rank pad chip: the best first prize of the Pulse boards (2026-10-03).
        'ranking_top' => class_exists('PulseService') ? (function(){try{return PulseService::topPrize();}catch(Throwable $e){return null;}})() : null,
        'user' => $user + ['display_name' => hfDisplayName($user)],
        // The first-run "How to earn" tour opens by itself for accounts younger than 14 days (shared/app-tour.js, 2026-11-14).
        'tour_new' => (strtotime((string) ($user['created_at'] ?? '')) ?: 0) > time() - 14 * 86400,
        // Settings › Money sign (2026-11-26): the balances' currency — the pick ('' = Auto, the country's) and the choices.
        'money' => (function () use ($user): array { $loc = hfLocalePayload($user); return ['pick' => hfDisplayCurrency($user), 'payout' => (string) $loc['currency'], 'country' => (string) ($loc['detected_country'] ?: $loc['country']), 'choices' => function_exists('waizDisplayCurrencyChoices') ? waizDisplayCurrencyChoices((string) ($loc['detected_country'] ?: $loc['country'])) : []]; })(),
        // Settings › Notifications (2026-11-26): @hearnify_bot's automatic updates, on unless the listener turned them off.
        'bot_updates' => (function () use ($user): bool {
            require_once dirname(__DIR__) . '/shared/bot-update-prefs.php';
            return waizBotUpdatesOn('hearnify', (int) ($user['telegram_id'] ?? 0));
        })(),
        'balances' => ['points' => (int) ($user['points'] ?? 0), 'point_hold'=>$pointHold, 'tickets' => (int) ($user['tickets'] ?? 0), 'cash_balance'=>(float)($user['cash_balance']??0), 'streak_balance'=>StreakService::balance((int)($user['id']??0)), 'cash' => hfCashEquivalent($user, $settings, hfDisplayCurrency($user)), 'locale' => hfDisplayLocale($user)],
        // Hearn Cash v2 (owner, 2026-11-19): the switch, the "+1 min" grants to claim in the player and the run playing now.
        'hc2'=>(function()use($user){try{return class_exists('HearnRunService')&&HearnRunService::on()?HearnRunService::brief($user):['on'=>false];}catch(Throwable $e){error_log('Hearnify hc2: '.$e->getMessage());return ['on'=>false];}})(),
        // The QR each payout method last paid to, so the wallet sheet can offer it again (2026-10-22).
        'payout_qr'=>hfPayoutQrSaved((int)($user['id']??0)),
        'daily' => ['completed' => (int) ($user['cycles_today'] ?? 0), 'target' => (int) $settings['daily_target_cycles'], 'streak' => (int) ($user['login_streak'] ?? $user['streak'] ?? 0), 'week' => [true, true, true, false, false, false, false]],
        'energy' => hfSongEnergy($user),
        'rewards' => ['cycle_seconds' => (int) $settings['listen_cycle_seconds'], 'cycle_points' => (int) $settings['points_per_listen_cycle'], 'fragments' => (int) ($user['fragments'] ?? 0)],
        'welcome'=>['points'=>InviteService::WELCOME_POINTS,'claimed'=>(function()use($user){try{return (bool)(InviteService::status($user)['welcome']['claimed']??true);}catch(Throwable $e){return true;}})()],'features' => ['ads' => hfHasDatabase() && (bool) hfConfig('ads_enabled', false), 'music' => (bool) hfConfig('music_provider_enabled', true), 'demo' => !hfHasDatabase()],
        'progression'=>ProgressionService::state($user),
        // The two home-screen buttons to the right of Weekly Task. Both fail
        // quiet: a guide list or a code funnel that cannot answer must never be
        // the reason the app does not open.
        'get_code'=>(function()use($user){try{return GetCodeService::state($user);}catch(Throwable $e){error_log('Hearnify get code: '.$e->getMessage());return ['enabled'=>false];}})(),
        'tricks'=>(function(){try{return ['enabled'=>(int)(hfSettings()['tricks_enabled']??1)===1,'stamp'=>TricksService::latestStamp()];}catch(Throwable $e){return ['enabled'=>false,'stamp'=>'0'];}})(),
        // Pulse button, Gift drop scheduler and which ranking boards are live.
        'pulse'=>(function()use($user){try{return PulseService::summary($user);}catch(Throwable $e){error_log('Hearnify pulse summary: '.$e->getMessage());return ['enabled'=>false];}})(),
        'gift'=>(function(){try{return GiftService::clientConfig();}catch(Throwable $e){return ['enabled'=>false];}})(),
        'tour'=>(function()use($user){try{return TourService::summary($user);}catch(Throwable $e){error_log('Hearnify tour summary: '.$e->getMessage());return ['enabled'=>false];}})(),
        // Only an admin in demo sees anything here; for everybody else
        // `active` is false and the edge indicator never renders.
        'admin_view'=>(function(){try{return AccessGuardService::adminBadge();}catch(Throwable $e){return ['admin'=>false,'active'=>false];}})(),
        // The ad/DNS guard's client contract. Config only — the verdict is the
        // server's, and it comes back from api/adguard.php.
        'ad_guard'=>['enabled'=>false,'bypass'=>true],
        // Settle any ranking period that just closed, then hand back results
        // this listener has not seen yet (the app celebrates them once).
        'rank_prizes'=>(function()use($user){try{RankingService::settleDue();return RankingService::unseenPrizes((int)($user['id']??0));}catch(Throwable $e){return [];}})(),
        'csrf_token' => hfCsrfToken(),
        // Interface strings for the language in force. Hearnify had no
        // translation layer at all, so switching language moved the currency
        // and left every word in English — which is what "switching does not
        // work" actually meant. Shipped with the state so a switch repaints
        // from the same payload that already refreshes the money.
        'strings' => (function () use ($user) {
            $path = __DIR__ . '/lang.php';
            if (!is_file($path)) return [];
            require_once $path;
            // Resolve the language exactly the way the MONEY does, through
            // hfLocalePayload, instead of reading the raw column. A blank or
            // unknown value settles to English there, and taking a different
            // route here is how text and currency would end up disagreeing.
            $lang = (string) (hfLocalePayload($user)['language'] ?? 'english');
            // The phrase dictionary rides only when the client lacks this
            // version (?ui=<stamp>); the bootstrap is re-read after most actions.
            $uiV = hfUiVersion($lang);
            $strings = ['lang' => $lang, 'coverage' => hfStringCoverage($lang), 't' => hfStrings($lang), 'ui_v' => $uiV];
            if ((string) ($_GET['ui'] ?? '') !== $uiV) $strings['ui'] = hfUiDictionary($lang);
            // 2026-11-12: with an English interface, instructions and "How it works" read in the country's language
            // (shared/help-language.php) — a small dictionary of whole sentences, sent with every bootstrap.
            require_once dirname(__DIR__) . '/shared/help-language.php';
            // 2026-11-26: a language the listener picked themselves carries the instructions too.
            $strings['help'] = waizHelpPayload((string) (hfLocalePayload($user)['country'] ?? ''), $lang, !empty($user['language_chosen']));
            return $strings;
        })(),
    ];
}
